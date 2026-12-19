<?php

namespace App\Services\Pricing;

use App\Models\FreshMarketListing;
use App\Models\Product;
use Illuminate\Support\Facades\Log;

/**
 * ซิงก์ราคาออนไลน์ (price) จากราคาร้าน (store_price) + GP ปัจจุบัน — เจ้าของสั่ง 2026-12-19
 *
 * ทุกหน้าที่แสดงราคา/ตะกร้า/เช็คเอาต์อ่าน price ตรง ๆ จึงต้องเก็บราคาออนไลน์ไว้ในคอลัมน์
 * เรียกเมื่อ: ร้านบันทึกสินค้า, แอดมินเปลี่ยน GP (ค่าตั้ง/แพ็กเกจ/อัตราร้าน/อัตราสินค้า),
 * และรายวันผ่าน `php artisan pricing:sync-online-prices` (จับโปร GP ฟรีหมดอายุ)
 *
 * ไม่แตะ: สินค้า affiliate (ราคามาจากร้านนอก) และแถวที่ยังไม่มี store_price
 */
class OnlinePriceSync
{
    public function __construct(private readonly PricingEngine $engine) {}

    /**
     * ซิงก์สินค้า 1 ชิ้น — คืน true เมื่อราคาเปลี่ยน
     */
    public function syncProduct(Product $product): bool
    {
        if ($product->getAttribute('is_affiliate') || ! is_numeric($product->getAttribute('store_price'))) {
            return false;
        }

        $online = $this->engine->onlinePriceForProduct($product);
        if (abs($online - (float) $product->getAttribute('price')) < 0.005) {
            return false;
        }

        // saveQuietly: ไม่ยิง observer ซ้ำ (observer ของสินค้าเรียกเมธอดนี้เอง)
        $product->forceFill(['price' => $online])->saveQuietly();

        return true;
    }

    /**
     * ซิงก์สินค้าตลาดสด 1 รายการ — คืน true เมื่อราคาเปลี่ยน
     */
    public function syncFreshListing(FreshMarketListing $listing): bool
    {
        if (! is_numeric($listing->getAttribute('store_price'))) {
            return false;
        }

        // อัตรา GP ชุดเดียวกับตอนสั่งซื้อ (FreshMarketService::gpRateFor — สมาชิกรายเดือนโหมด subscription = 0)
        // ถ้าใช้ PricingEngine ตรง ๆ รอบซิงก์รายวันจะบวก GP ให้ร้านสมาชิกทั้งที่ตอนสั่งซื้อไม่เก็บ
        return app(\App\Services\FreshMarketService::class)->syncListingPrice($listing);
    }

    /**
     * ซิงก์ทั้งระบบ (หรือเฉพาะร้าน) — คืนจำนวนแถวที่ราคาเปลี่ยน
     *
     * @return array{products: int, fresh_listings: int}
     */
    public function syncAll(?int $sellerId = null): array
    {
        $changed = ['products' => 0, 'fresh_listings' => 0];

        Product::query()
            ->whereNotNull('store_price')
            ->where(fn ($q) => $q->where('is_affiliate', false)->orWhereNull('is_affiliate'))
            ->when($sellerId !== null, fn ($q) => $q->where('seller_id', $sellerId))
            ->chunkById(200, function ($products) use (&$changed) {
                foreach ($products as $product) {
                    try {
                        $changed['products'] += $this->syncProduct($product) ? 1 : 0;
                    } catch (\Throwable $e) {
                        Log::warning('OnlinePriceSync: product failed', ['product_id' => $product->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        FreshMarketListing::query()
            ->whereNotNull('store_price')
            ->when($sellerId !== null, fn ($q) => $q->where('seller_id', $sellerId))
            ->chunkById(200, function ($listings) use (&$changed) {
                foreach ($listings as $listing) {
                    try {
                        $changed['fresh_listings'] += $this->syncFreshListing($listing) ? 1 : 0;
                    } catch (\Throwable $e) {
                        Log::warning('OnlinePriceSync: fresh listing failed', ['listing_id' => $listing->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        return $changed;
    }
}
