<?php

namespace App\Services\Sourcing;

use App\Models\Product;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingWorker;
use App\Support\SourcingSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * สินค้าที่คนเลือกเอง: กดจากหน้าเว็บต้นทางผ่านส่วนขยาย หรือวางลิงก์ในหลังบ้าน
 *
 * - เปิดหน้าสินค้าอยู่แล้ว (add) = ใช้ราคาที่หน้านั้นคิดตอนกดสั่งซื้อ ลงขายทันที แล้วให้เครื่องหลักเปิดยืนยันราคาอีกรอบ
 * - ติ๊กจากหน้ารายการ (queue) = ราคาในหน้ารายการหักคูปองแล้ว ใช้ไม่ได้ จึงเข้าคิวให้เครื่องเปิดหน้าสินค้าทีละชิ้น
 */
class SourcingPicker
{
    public const MAX_ITEMS = 50;

    /** รอทำทันทีได้พร้อมกันกี่ชิ้น เกินจากนี้เว้นจังหวะเปิดหน้า ไม่งั้น Lazada ขอยืนยันตัวตนแล้วงานหยุดทั้งเครื่อง */
    private const AT_ONCE = 5;

    public function __construct(
        private readonly SourcingQueue $queue,
        private readonly SourcingPlanner $planner,
        private readonly SourcingPublisher $publisher,
        private readonly SourcingPricing $pricing,
        private readonly SourcingCategories $categories,
    ) {}

    /**
     * สินค้าเหล่านี้อยู่ในร้านแล้วหรือกำลังรอคิวไหม (ไม่มีในผลลัพธ์ = ยังไม่เคยเลือก)
     *
     * @param  array<int, string>  $itemIds
     * @return array<string, array{state: string, price: ?float, price_max?: float, note: ?string, url: ?string}>
     */
    public function status(string $platform, array $itemIds): array
    {
        $out = [];
        $jobs = SourcingJob::where('type', SourcingJob::PRODUCT)->where('origin', SourcingJob::ORIGIN_MANUAL)
            ->whereIn('query_key', array_map(fn ($id) => $platform.':'.$id, $itemIds))
            ->where('created_at', '>', now()->subDays(7))->orderBy('id')->get(['id', 'query_key', 'status', 'error_message']);
        foreach ($jobs as $job) {
            // งานล่าสุดของสินค้านั้นเป็นตัวตัดสิน
            $state = $job->isOpen() ? 'queued' : ($job->status === 'failed' ? 'failed' : null);
            $out[Str::after($job->query_key, ':')] = $state === null ? null
                : ['state' => $state, 'price' => null, 'note' => $state === 'failed' ? $job->error_message : null, 'url' => null];
        }

        $sources = SourcedProduct::with('product')->whereHas('product')
            ->where('platform', $platform)->whereIn('item_id', $itemIds)->get();
        $ranges = Product::optionPriceRanges($sources->pluck('product_id')->all());
        foreach ($sources as $source) {
            [$low, $high] = $ranges[$source->product_id] ?? [(float) $source->product->price, (float) $source->product->price];
            $out[$source->item_id] = [
                'state' => $source->status === SourcedProduct::ACTIVE ? 'selling' : 'stopped',
                'price' => $low,
                'price_max' => $high,
                'note' => $source->status_note,
                'url' => route('admin.official-shop.products.edit', $source->product_id),
            ];
        }

        return array_filter($out);
    }

    /**
     * คิดราคาให้ดูก่อนเพิ่ม ไม่บันทึกอะไร
     *
     * @param  array<string, mixed>  $data  หน้าสินค้าที่ส่วนขยายอ่านมา
     * @return array<string, mixed>
     *
     * @throws SourcingException
     */
    public function preview(string $platform, array $data): array
    {
        $item = SourcingPlatforms::get($platform)->product($data);
        $skus = array_filter($item['skus'], fn ($s) => $s['stock'] > 0) ?: $item['skus'];
        $quotes = array_map(fn ($s) => $this->pricing->quote($s['price'], $s['shipping']), $skus);
        $range = fn (array $values) => [min($values), max($values)];
        // ตัวเลือกที่หน้าต้นทางเปิดค้างอยู่ คนจะเทียบราคาของแบบนี้กับราคาใหญ่บนหน้านั้น
        $open = $data['fields']['primaryKey']['skuId'] ?? null;
        $sku = count($item['skus']) > 1 && is_scalar($open) ? collect($item['skus'])->firstWhere('sku_id', (string) $open) : null;

        return [
            'item_id' => $item['item_id'],
            'options' => count($skus),
            'cost' => $range(array_column($skus, 'price')),
            'shipping' => $range(array_column($skus, 'shipping')),
            'price' => $range(array_column($quotes, 'price')),
            'profit' => $range(array_column($quotes, 'profit')),
            'selected' => $sku ? [
                'name' => implode(' / ', array_filter($sku['values'], fn ($v) => $v !== '')),
                'cost' => $sku['price'],
                'shipping' => $sku['shipping'],
            ] + array_intersect_key($this->pricing->quote($sku['price'], $sku['shipping']), ['price' => 0, 'profit' => 0]) : null,
            'shipping_included' => $this->pricing->shippingIncluded(),
            'price_seconds' => $item['price_seconds'] ?? null,
            // null = ยังไม่มีหมวดที่เหมือน ตอนกดเพิ่มระบบสร้างหมวดตาม Lazada ให้
            'category_id' => $this->categories->match($item['name'], $item['category_ids']),
            'problem' => $this->publisher->refusal($item),
        ];
    }

    /**
     * ลงขายจากหน้าสินค้าที่คนเปิดดูอยู่ (มีในร้านแล้ว = อัปเดตราคาและสต็อก)
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SourcingException
     */
    public function add(SourcingWorker $by, string $platform, array $data, ?int $categoryId): SourcedProduct
    {
        $item = SourcingPlatforms::get($platform)->product($data);
        $key = $platform.':'.$item['item_id'];
        $lock = Cache::lock('sourcing:pick:'.$key, 60);
        if (! $lock->get()) {
            throw new SourcingException('กำลังเพิ่มสินค้านี้อยู่ รอสักครู่');
        }

        try {
            $job = $this->queue->push($platform, SourcingJob::PRODUCT, SourcingJob::ORIGIN_MANUAL,
                ['url' => $item['url'], 'item_id' => $item['item_id']], SourcingJob::PRIORITY_MANUAL, [
                    'status' => 'processing', 'worker_id' => $by->id, 'attempts' => 1, 'category_id' => $categoryId, 'query_key' => $key,
                    'leased_until' => now()->addSeconds(SourcingQueue::LEASE_SECONDS),
                ]);
            $this->queue->process($job, $data, false);
            if ($job->status !== 'done') {
                throw new SourcingException($job->error_message ?: 'เพิ่มสินค้าไม่สำเร็จ');
            }
        } finally {
            $lock->release();
        }

        $source = SourcedProduct::where('platform', $platform)->where('item_id', $item['item_id'])->firstOrFail();
        // คนที่เลือกอาจล็อกอินบัญชีที่ได้ราคาเฉพาะตัว ให้เครื่องที่ใช้ซื้อจริงเปิดดูราคาอีกรอบ
        $this->planner->refresh($source, SourcingJob::PRIORITY_PICK);

        return $source;
    }

    /**
     * @param  array<int, string>  $urls
     * @return array{added: int, skipped: int}
     */
    public function queue(array $urls, ?int $categoryId): array
    {
        $added = $skipped = 0;
        $fast = self::AT_ONCE - SourcingJob::where('status', 'queued')->where('priority', SourcingJob::PRIORITY_MANUAL)->count();
        foreach (array_slice(array_unique(array_filter($urls)), 0, self::MAX_ITEMS) as $url) {
            $found = SourcingPlatforms::fromUrl($url);
            $key = $found ? $found['platform'].':'.$found['item_id'] : null;
            if (! $found || SourcedProduct::where('platform', $found['platform'])->where('item_id', $found['item_id'])->whereHas('product')->exists()
                || SourcingJob::where('query_key', $key)->where('origin', SourcingJob::ORIGIN_MANUAL)->whereIn('status', SourcingJob::OPEN)->exists()) {
                $skipped++;

                continue;
            }
            $this->queue->push($found['platform'], SourcingJob::PRODUCT, SourcingJob::ORIGIN_MANUAL,
                ['url' => $found['url'], 'item_id' => $found['item_id']],
                $added < $fast ? SourcingJob::PRIORITY_MANUAL : SourcingJob::PRIORITY_PICK,
                ['category_id' => $categoryId, 'query_key' => $key]);
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    /** ของที่คนเลือกไว้ทั้งหมดจะเสร็จในราวกี่นาที */
    public function minutesLeft(): int
    {
        $queued = fn () => SourcingJob::where('status', 'queued');
        $fast = $queued()->where('priority', '<', SourcingJob::PRIORITY_SOON)->count();
        $spaced = $queued()->whereBetween('priority', [SourcingJob::PRIORITY_SOON, SourcingJob::PRIORITY_PICK])->count();
        $page = 15; // เปิดหน้า รอราคานิ่ง และส่งผล

        return (int) ceil(($fast * $page + $spaced * max($page, (int) SourcingSettings::get('page_gap_seconds'))) / 60);
    }
}
