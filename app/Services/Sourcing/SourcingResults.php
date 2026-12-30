<?php

namespace App\Services\Sourcing;

use App\Models\Product;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingKeyword;
use App\Models\Sourcing\SourcingPurchase;
use App\Services\Marketplace\LazadaDealFinds;
use App\Support\SourcingSettings;

/**
 * ทำต่อหลังส่วนขยายอ่านหน้าเสร็จ: ผลค้น → เลือกของแล้วสั่งเปิดหน้าสินค้า · หน้าสินค้า → ลงขาย/อัปเดตราคา
 */
class SourcingResults
{
    /** Eve เสนอไม่เกินกี่ชิ้นต่อการค้นหนึ่งครั้ง */
    public const EVE_PICKS = 3;

    public function __construct(
        private readonly SourcingQueue $queue,
        private readonly SourcingSelector $selector,
        private readonly SourcingPublisher $publisher,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> สรุปสั้น ๆ เก็บไว้กับงาน (ไม่เก็บข้อมูลดิบ)
     */
    public function handle(SourcingJob $job, array $data): array
    {
        return match ($job->type) {
            SourcingJob::SEARCH => $this->search($job, $data),
            SourcingJob::ORDER => app(SourcingBuyer::class)->finished($job, $data),
            SourcingJob::TRACK => app(SourcingTracking::class)->finished($job, $data),
            default => $this->product($job, $data),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function search(SourcingJob $job, array $data): array
    {
        if ($job->origin === SourcingJob::ORIGIN_DEAL) {
            return app(LazadaDealFinds::class)->keep($job, $data);
        }

        $items = SourcingPlatforms::get($job->platform)->listing($data);
        $eve = $job->origin === SourcingJob::ORIGIN_EVE;

        if ($eve) {
            $picked = $this->selector->pick($job->platform, $items, self::EVE_PICKS, [], $job->payload['budget'] ?? null);
        } else {
            $keyword = SourcingKeyword::find($job->keyword_id);
            $need = $keyword ? app(SourcingPlanner::class)->remaining($keyword) : 0;
            $recent = Product::where('category_id', $job->category_id)->officialShop()->whereNull('parent_product_id')
                ->where('external_platform', $job->platform)->latest('id')->limit(150)->pluck('name')->all();
            // เผื่ออีก 1 ใน 4 เพราะบางหน้าของหมดหรือเปิดไม่ได้
            $picked = $need > 0 ? $this->selector->pick($job->platform, $items, (int) ceil($need * 1.25), $recent) : [];
            $keyword?->update(['next_page' => $items === [] || $keyword->next_page >= 10 ? 1 : $keyword->next_page + 1]);
        }

        // ของที่เรามีอยู่แล้วในร้าน (หาเจอที่ Lazada แต่คำค้นในร้านไม่ตรง) ให้ Eve หยิบมาเสนอได้เลย
        $have = $eve ? SourcedProduct::where('platform', $job->platform)->where('status', SourcedProduct::ACTIVE)
            ->whereIn('item_id', array_column($items, 'item_id') ?: ['-'])->limit(self::EVE_PICKS)->pluck('product_id')->all() : [];

        foreach ($picked as $item) {
            if (SourcingJob::where('type', SourcingJob::PRODUCT)->where('query_key', $job->platform.':'.$item['item_id'])
                ->where('created_at', '>', now()->subDay())->whereIn('status', [...SourcingJob::OPEN, 'failed'])->exists()) {
                continue;
            }
            $this->queue->push($job->platform, SourcingJob::PRODUCT, $job->origin, [
                'url' => $item['url'], 'item_id' => $item['item_id'], 'sold' => $item['sold'],
            ], $job->priority, [
                'parent_id' => $job->id, 'keyword_id' => $job->keyword_id, 'category_id' => $job->category_id,
                'query_key' => $job->platform.':'.$item['item_id'],
            ]);
        }

        return ['seen' => count($items), 'picked' => count($picked), 'have' => $have];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function product(SourcingJob $job, array $data): array
    {
        $item = SourcingPlatforms::get($job->platform)->product($data);
        if ($item['item_id'] !== (string) ($job->payload['item_id'] ?? '')) {
            throw new SourcingException('หน้าที่เปิดได้เป็นสินค้าคนละชิ้นกับที่ขอ');
        }

        $source = SourcedProduct::where('platform', $job->platform)->where('item_id', $item['item_id'])->first();
        // แอดมินลบออกจากร้านแล้วเลือกเองอีกครั้ง = อยากได้กลับมา (ของที่ระบบหาเองไม่เอากลับมา)
        if ($source && ($source->product || $job->origin !== SourcingJob::ORIGIN_MANUAL)) {
            $this->publisher->refresh($source, $item);
        } else {
            if ($job->origin === SourcingJob::ORIGIN_REFRESH) {
                return ['skipped' => 'removed'];
            }
            $keyword = SourcingKeyword::find($job->keyword_id);
            if ($job->origin === SourcingJob::ORIGIN_AUTO && (! $keyword || app(SourcingPlanner::class)->remaining($keyword, false) <= 0)) {
                return ['skipped' => 'quota'];
            }
            $source = $this->publisher->publish($job->platform, $item, [
                'origin' => $job->origin,
                'category_id' => $job->category_id,
                'keyword_id' => $keyword?->id,
                'markup' => $keyword?->markup_percent,
                'sold' => (int) ($job->payload['sold'] ?? 0),
            ]);
        }
        app(SourcingPurchases::class)->priceChecked($source, $item);

        return ['product_id' => $source->product_id, 'cost' => $source->cost];
    }

    /** เปิดหน้าสินค้าไม่ได้แน่แล้ว — ของที่ขายอยู่ต้องหยุดขายหรือรอตรวจรอบหน้า */
    public function productFailed(SourcingJob $job, string $code): void
    {
        $source = SourcedProduct::where('platform', $job->platform)->where('item_id', (string) ($job->payload['item_id'] ?? ''))->first();
        if (! $source) {
            return;
        }
        if (in_array($code, ['not_found', 'app_only'], true)) {
            $this->publisher->stopSelling($source, SourcedProduct::UNAVAILABLE, $code === 'app_only' ? 'ย้ายไปขายเฉพาะในแอป Lazada' : 'ไม่พบหน้าสินค้าที่ต้นทางแล้ว');
            app(SourcingPurchases::class)->sourceGone($source);

            return;
        }
        $source->update([
            'fail_count' => min(250, $source->fail_count + 1),
            'next_check_at' => now()->addHours(min(24, 2 ** min(5, $source->fail_count))),
            'status_note' => mb_substr((string) $job->error_message, 0, 191),
        ]);
        SourcingPurchase::where('product_id', $source->product_id)->where('status', SourcingPurchase::WAITING)->whereNull('current_cost')
            ->update(['note' => 'ตรวจราคาล่าสุดไม่ได้ กรุณาเปิดดูที่ต้นทางก่อนสั่ง']);
        if ($source->status === SourcedProduct::ACTIVE && $source->checked_at?->lt(now()->subHours(SourcingSettings::get('stale_hours')))) {
            $this->publisher->stopSelling($source, SourcedProduct::STALE, 'ตรวจราคาไม่ได้นานเกินกำหนด');
        }
    }
}
