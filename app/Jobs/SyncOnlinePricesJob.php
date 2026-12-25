<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\Pricing\OnlinePriceSync;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ซิงก์ราคาออนไลน์ (ราคาร้าน + GP) หลังแอดมินเปลี่ยนอัตรา GP — เจ้าของสั่ง 2026-12-19
 *
 * ใช้ผ่านตัวช่วย static เท่านั้น:
 *  - afterResponse(): ซิงก์ทั้งระบบ/หลายร้าน หลังตอบผู้ใช้แล้ว (ค่าตั้ง GP กลาง, แพ็กเกจ) — ไม่ต้องรอคิว
 *  - sellerAfterCommit() / freshSellerAfterCommit() / productAfterCommit(): ร้านเดียว/สินค้าเดียว ทำทันทีหลัง transaction commit
 *    (ทำงานได้ทั้งในเว็บ, artisan และ queue worker ที่ไม่มี "หลังตอบ")
 * ซิงก์ล้ม = log ไว้ ไม่ทำให้การบันทึกของแอดมินล้ม — คำสั่งรายวัน pricing:sync-online-prices ตามเก็บให้อีกชั้น
 */
class SyncOnlinePricesJob
{
    use Dispatchable;

    /**
     * @param  array<int, int>|null  $sellerIds  user_id ของร้าน (null = ทั้งระบบ)
     * @param  int|null  $freshSellerId  fresh_market_sellers.id (ร้านตลาดไทยพร้อมร้านเดียว)
     */
    public function __construct(
        public readonly ?array $sellerIds = null,
        public readonly ?int $productId = null,
        public readonly ?int $freshSellerId = null,
    ) {}

    /**
     * ซิงก์ตามขอบเขตที่ระบุ
     */
    public function handle(OnlinePriceSync $sync): void
    {
        try {
            if ($this->productId !== null) {
                $product = Product::find($this->productId);
                if ($product) {
                    $sync->syncProduct($product);
                }

                return;
            }

            if ($this->freshSellerId !== null) {
                $sync->syncFreshSeller($this->freshSellerId);

                return;
            }

            if ($this->sellerIds === null) {
                $sync->syncAll();

                return;
            }

            foreach (array_unique($this->sellerIds) as $sellerId) {
                if ((int) $sellerId > 0) {
                    $sync->syncAll((int) $sellerId);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('SyncOnlinePricesJob failed', [
                'seller_ids' => $this->sellerIds,
                'product_id' => $this->productId,
                'fresh_seller_id' => $this->freshSellerId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ซิงก์หลังตอบผู้ใช้แล้ว (งานใหญ่ เช่น ทั้งระบบ)
     *
     * @param  array<int, int>|null  $sellerIds  null = ทั้งระบบ
     */
    public static function afterResponse(?array $sellerIds = null): void
    {
        static::dispatchAfterResponse($sellerIds);
    }

    /**
     * ซิงก์สินค้าของร้านเดียวทันทีหลัง commit (ไม่อยู่ใน transaction = ทำเลย)
     */
    public static function sellerAfterCommit(int $sellerId): void
    {
        if ($sellerId <= 0) {
            return;
        }

        DB::afterCommit(fn () => app()->call([new static([$sellerId]), 'handle']));
    }

    /**
     * ซิงก์สินค้าตลาดไทยพร้อมของร้านเดียวทันทีหลัง commit
     *
     * @param  int  $freshSellerId  fresh_market_sellers.id
     */
    public static function freshSellerAfterCommit(int $freshSellerId): void
    {
        if ($freshSellerId <= 0) {
            return;
        }

        DB::afterCommit(fn () => app()->call([new static(null, null, $freshSellerId), 'handle']));
    }

    /**
     * ซิงก์สินค้าชิ้นเดียวทันทีหลัง commit
     */
    public static function productAfterCommit(int $productId): void
    {
        if ($productId <= 0) {
            return;
        }

        DB::afterCommit(fn () => app()->call([new static(null, $productId), 'handle']));
    }
}
