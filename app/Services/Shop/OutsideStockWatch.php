<?php

namespace App\Services\Shop;

use App\Models\MarketplaceProduct;
use App\Models\Product;
use App\Services\Marketplace\LazadaAffiliateService;
use App\Services\Seller\ProductVariantService;

/**
 * สต็อกของแต่ละสี/ขนาดในสินค้าลิงก์ Lazada ที่รวมหลายหน้าไว้ — ถามจาก API ทางการของ Lazada (ทุกชั่วโมง)
 *
 * แต่ละแบบคือคนละหน้าบน Lazada จึงมีสต็อกของตัวเอง ไม่ใช้เลขรวมหรือเลขสมมติ
 */
class OutsideStockWatch
{
    private const BATCH = 100;

    public function __construct(private readonly ProductVariantService $variants) {}

    /**
     * @return array{asked: int, seen: int, sold_out: int, error: ?string}
     */
    public function run(): array
    {
        $out = ['asked' => 0, 'seen' => 0, 'sold_out' => 0, 'error' => null];
        $parents = Product::where('is_affiliate', true)->where('sku', 'like', OutsideProductMerger::SKU_PREFIX.'%')->get();
        $ids = Product::whereIn('parent_product_id', $parents->pluck('id'))->pluck('external_product_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return $out;
        }

        $api = LazadaAffiliateService::forActiveAccount();
        if (! $api) {
            $out['error'] = 'ไม่มีบัญชี Lazada Affiliate ที่มี User Token';
        }

        foreach ($api ? $ids->chunk(self::BATCH) : [] as $batch) {
            $answer = $api->getProductFeed(limit: self::BATCH, productIds: $batch->values()->all());
            $out['asked'] += $batch->count();
            if (! $answer['ok']) {
                $out['error'] = $answer['error'];

                break; // API มีปัญหา รอบหน้าค่อยถามใหม่
            }
            // แบบที่ไม่มีในคำตอบ = ไม่รู้สต็อก (ออกจากโปรแกรม affiliate) ไม่ได้แปลว่าของหมด → ไม่แก้ของเดิม
            foreach (collect($answer['items'])->whereIn('product_id', $batch->all()) as $item) {
                $stock = $item['out_of_stock'] ? 0 : max(0, min((int) $item['stock'], OutsideProductMerger::MAX_STOCK));
                MarketplaceProduct::where('external_product_id', $item['product_id'])->update([
                    'stock_quantity' => $stock,
                    'is_available' => $stock > 0,
                    'stock_checked_at' => now(),
                ]);
                $out['seen']++;
                $out['sold_out'] += $stock > 0 ? 0 : 1;
            }
        }

        // ทำทุกครั้งแม้ API ล่ม: เลขที่เก่าเกินไปต้องเลิกโชว์
        $parents->each(fn (Product $parent) => $this->variants->refreshParent($parent));

        return $out;
    }
}
