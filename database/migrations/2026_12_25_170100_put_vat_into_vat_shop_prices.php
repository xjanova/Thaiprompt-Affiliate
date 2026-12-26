<?php

use App\Models\Product;
use App\Models\Setting;
use App\Services\Pricing\OnlinePriceSync;
use App\Services\Pricing\PricingEngine;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ย้าย VAT จาก "บวกตอนชำระ" ไปอยู่ในราคาที่ลูกค้าเห็นของร้านที่จด VAT (เจ้าของสั่ง 2026-12-25) — ข้อมูลอย่างเดียว
 *
 * ลูกค้าจ่ายรวมเท่าเดิม ร้านได้เท่าเดิม เปลี่ยนแค่ป้ายราคา เช่น ราคาร้าน 105 GP 10%: ป้าย 115.50 (+VAT ตอนชำระ) → 123.59
 * - ร้านจด VAT: สินค้าที่ยังไม่มีราคาร้านใช้ราคาเดิมเป็นราคาร้าน แล้วคิดราคาออนไลน์ใหม่ทุกชิ้น · ราคาไลฟ์สดรวม VAT ด้วย
 * - ร้านทางการของแพลตฟอร์ม: ราคาที่แอดมินกรอก = ราคาที่ลูกค้าจ่าย → รวม VAT ลงในราคาแล้วล้างราคาร้านที่ค้าง
 * - ร้านไม่จด VAT / ตลาดสด / สินค้า affiliate: ไม่แตะราคา
 *
 * ทำใน transaction เดียวพร้อมปักธงใน settings → รันซ้ำไม่บวก VAT ซ้ำ
 */
return new class extends Migration
{
    private const DONE_KEY = 'pricing.vat_in_shop_prices_done';

    public function up(): void
    {
        if (! Schema::hasTable('settings') || ! Schema::hasColumn('products', 'store_price')
            || ! Schema::hasColumn('vendor_stores', 'vat_registered')) {
            return;
        }

        DB::transaction(function () {
            if (DB::table('settings')->where('key', self::DONE_KEY)->lockForUpdate()->exists()) {
                return;
            }

            $engine = new PricingEngine;
            $rate = $engine->buyerVatRate();
            if ($rate > 0) {
                $officialId = (int) Product::findOfficialSellerId();
                $this->moveVatShops($rate, $officialId, new OnlinePriceSync($engine));
                if ($officialId > 0 && $engine->officialShopVatRegistered()) {
                    $this->moveOfficialShop($rate, $officialId);
                }
            }

            Setting::set(self::DONE_KEY, '1', 'boolean', 'pricing');
        });
    }

    /**
     * ไม่ย้อนข้อมูล: หลังอัปเดตร้านอาจแก้ราคาเองแล้ว ถอด VAT ออกตรง ๆ จะทำให้ราคาที่ร้านตั้งใหม่ผิด
     */
    public function down(): void {}

    /**
     * ร้านจด VAT ทุกร้าน (ยกเว้นบัญชีร้านทางการ — ทำแยก)
     */
    private function moveVatShops(float $rate, int $officialId, OnlinePriceSync $sync): void
    {
        $owners = DB::table('vendor_stores')
            ->where('vat_registered', true)
            ->whereNull('deleted_at')
            ->where('user_id', '>', 0)
            ->where('user_id', '!=', $officialId)
            ->distinct()
            ->orderBy('user_id')
            ->pluck('user_id');

        foreach ($owners as $ownerId) {
            // แถวที่ยังไม่มีราคาร้าน: ราคาเดิมคือราคาก่อน VAT ที่ลูกค้าเห็น → ใช้เป็นราคาร้าน แล้วซิงก์ด้านล่างบวก GP/VAT ให้
            DB::table('products')
                ->where('seller_id', $ownerId)
                ->whereNull('store_price')
                ->where(fn ($q) => $q->where('is_affiliate', false)->orWhereNull('is_affiliate'))
                ->update(['store_price' => DB::raw('price')]);

            $sync->syncAll((int) $ownerId);
            $this->addVatToLivePrices((int) $ownerId, $rate);
        }
    }

    /**
     * ร้านทางการ: price = ราคาสุดท้ายที่ลูกค้าจ่าย (รวม VAT) ไม่มีราคาร้านแยก
     *
     * ตะกร้าเดิมคิดจาก store_price ก่อน (ถ้ามี) → ใช้ค่านั้นเป็นฐาน ลูกค้าจึงจ่ายเท่าที่จ่ายอยู่จริงวันนี้
     */
    private function moveOfficialShop(float $rate, int $officialId): void
    {
        $factor = 1 + $rate / 100;

        DB::table('products')
            ->where('seller_id', $officialId)
            ->where(fn ($q) => $q->where('is_affiliate', false)->orWhereNull('is_affiliate'))
            ->update([
                // MySQL คำนวณตามลำดับ → price อ่าน store_price ก่อนถูกล้าง
                'price' => DB::raw("ROUND(COALESCE(store_price, price) * {$factor}, 2)"),
                'compare_at_price' => DB::raw("ROUND(compare_at_price * {$factor}, 2)"),
                'store_price' => null,
            ]);

        $this->addVatToLivePrices($officialId, $rate);
    }

    /**
     * ราคาไลฟ์สดที่ตั้งไว้แล้ว = ราคาก่อน VAT → รวม VAT เหมือนราคาปกติ
     */
    private function addVatToLivePrices(int $ownerId, float $rate): void
    {
        if (! Schema::hasTable('live_session_products')) {
            return;
        }

        $factor = 1 + $rate / 100;

        DB::table('live_session_products')
            ->whereNotNull('live_price')
            ->whereIn('product_id', DB::table('products')->where('seller_id', $ownerId)->select('id'))
            ->update(['live_price' => DB::raw("ROUND(live_price * {$factor}, 2)")]);
    }
};
