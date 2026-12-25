<?php

namespace App\Services\Pricing;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\Product;
use Illuminate\Support\Facades\Log;

/**
 * ซิงก์ราคาออนไลน์ (price) จากราคาร้าน (store_price) + GP ปัจจุบัน — เจ้าของสั่ง 2026-12-19
 *
 * ทุกหน้าที่แสดงราคา/ตะกร้า/เช็คเอาต์อ่าน price ตรง ๆ จึงต้องเก็บราคาออนไลน์ไว้ในคอลัมน์
 * เรียกเมื่อ: ร้านบันทึกสินค้า, แอดมินเปลี่ยน GP (ค่าตั้ง/แพ็กเกจ/อัตราร้าน/อัตราสินค้า),
 * และรายวันผ่าน `php artisan pricing:sync-online-prices` (จับเดือนฟรีของร้านใหม่/แคมเปญที่หมดเมื่อสิ้นวัน)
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
     * ซิงก์สินค้าตลาดไทยพร้อม 1 รายการ — คืน true เมื่อราคาเปลี่ยน
     */
    public function syncFreshListing(FreshMarketListing $listing): bool
    {
        if (! is_numeric($listing->getAttribute('store_price'))) {
            return false;
        }

        // อัตรา GP ชุดเดียวกับตอนสั่งซื้อ (FreshMarketService::gpRateFor)
        return app(\App\Services\FreshMarketService::class)->syncListingPrice($listing);
    }

    /**
     * ซิงก์ทั้งระบบ (หรือเฉพาะร้านของผู้ขายคนเดียว ทั้งร้าน e-commerce และร้านตลาดไทยพร้อม) — คืนจำนวนแถวที่ราคาเปลี่ยน
     *
     * @param  int|null  $sellerId  user_id ของเจ้าของร้าน (products.seller_id) — ไม่ใช่ fresh_market_sellers.id
     * @return array{products: int, fresh_listings: int}
     */
    public function syncAll(?int $sellerId = null): array
    {
        $changed = ['products' => 0, 'fresh_listings' => 0];

        // listing ตลาดไทยพร้อมเก็บ fresh_market_sellers.id → แปลงจาก user_id ก่อน (รวมร้านที่ปิดไว้ เปิดใหม่แล้วราคายังถูก)
        $freshSellerIds = $sellerId !== null
            ? FreshMarketSeller::withTrashed()->where('user_id', $sellerId)->pluck('id')->all()
            : null;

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

        $changed['fresh_listings'] = $this->syncFreshListings($freshSellerIds);

        return $changed;
    }

    /**
     * ซิงก์สินค้าตลาดไทยพร้อมของร้านเดียว — คืนจำนวนรายการที่ราคาเปลี่ยน
     *
     * @param  int  $freshSellerId  fresh_market_sellers.id
     */
    public function syncFreshSeller(int $freshSellerId): int
    {
        return $this->syncFreshListings([$freshSellerId]);
    }

    /**
     * @param  array<int, int>|null  $freshSellerIds  fresh_market_sellers.id (null = ทั้งตลาด)
     */
    private function syncFreshListings(?array $freshSellerIds): int
    {
        if ($freshSellerIds === []) {
            return 0;
        }

        $changed = 0;

        FreshMarketListing::query()
            ->whereNotNull('store_price')
            ->when($freshSellerIds !== null, fn ($q) => $q->whereIn('seller_id', $freshSellerIds))
            // โหลดร้านมาเป็นชุด (รวมร้านที่ปิดไว้) — เดือนฟรีอยู่ที่ร้าน ไม่ query ทีละรายการ
            ->with(['seller' => fn ($q) => $q->withTrashed()])
            ->chunkById(200, function ($listings) use (&$changed) {
                foreach ($listings as $listing) {
                    try {
                        $changed += $this->syncFreshListing($listing) ? 1 : 0;
                    } catch (\Throwable $e) {
                        Log::warning('OnlinePriceSync: fresh listing failed', ['listing_id' => $listing->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        return $changed;
    }
}
