<?php

namespace App\Services\Sourcing;

use App\Models\MarketplaceAccount;
use App\Models\Sourcing\SourcedProduct;
use App\Services\Marketplace\LazadaAffiliateService;

/**
 * เฝ้าราคาและสต็อกของที่ขายอยู่ผ่าน API ทางการของ Lazada (Affiliate) — ไม่เปิดหน้าเว็บ จึงไม่โดนขอยืนยันตัวตน
 *
 * API บอกแค่ราคาของตัวเลือกที่ถูกสุด และบางครั้งไม่รวม Flash Sale จึงไม่ใช้เป็นทุนโดยตรง
 * ใช้เป็นสัญญาณเท่านั้น: ตัวเลขขยับจากครั้งก่อน = ส่ง Chrome ไปอ่านราคาจริงที่หน้าสินค้าก่อนคิวปกติ
 */
class SourcingWatch
{
    private const BATCH = 100;

    public function __construct(private readonly SourcingPlanner $planner) {}

    /**
     * @return array{asked: int, seen: int, changed: int, error: ?string}
     */
    public function run(): array
    {
        $out = ['asked' => 0, 'seen' => 0, 'changed' => 0, 'error' => null];
        $account = MarketplaceAccount::where('status', 'active')->orderBy('id')->get()
            ->first(fn (MarketplaceAccount $a) => filled($a->cred('user_token', '')));
        if (! $account) {
            return ['error' => 'ไม่มีบัญชี Lazada Affiliate ที่มี User Token'] + $out;
        }
        $api = new LazadaAffiliateService($account);

        SourcedProduct::where('platform', 'lazada')->where('status', SourcedProduct::ACTIVE)->whereHas('product')
            ->chunkById(self::BATCH, function ($sources) use ($api, &$out) {
                $answer = $api->getProductFeed(limit: self::BATCH, productIds: $sources->pluck('item_id')->all());
                $out['asked'] += $sources->count();
                if (! $answer['ok']) {
                    $out['error'] = $answer['error'];

                    return false; // API มีปัญหา รอบหน้าค่อยถามใหม่
                }
                $items = collect($answer['items'])->keyBy('product_id');
                foreach ($sources as $source) {
                    // ไม่มีในคำตอบ = ออกจากโปรแกรม affiliate ไม่ได้แปลว่าของหมด ใช้รอบตรวจปกติ
                    if ($item = $items->get($source->item_id)) {
                        $out['seen']++;
                        $out['changed'] += $this->compare($source, $item) ? 1 : 0;
                    }
                }
            });

        return $out;
    }

    /** @param array<string, mixed> $item */
    private function compare(SourcedProduct $source, array $item): bool
    {
        $price = round((float) $item['price'], 2);
        $soldOut = $item['out_of_stock'] || $item['stock'] <= 0;
        $moved = $price > 0 && $source->feed_price !== null && abs($price - $source->feed_price) >= 0.01;
        $source->update(['feed_checked_at' => now()] + ($price > 0 ? ['feed_price' => $price] : []));
        // ของหมดที่ API บอกซ้ำทุกชั่วโมง ไม่ต้องเปิดหน้าซ้ำถ้าเพิ่งตรวจไป
        if (! $moved && ! ($soldOut && $source->checked_at?->lt(now()->subHours(6)))) {
            return false;
        }
        $this->planner->refresh($source, \App\Models\Sourcing\SourcingJob::PRIORITY_SOON);

        return true;
    }
}
