<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ปิดสินค้าแบบเติมกระเป๋า (หมวด wallet-topup) — เจ้าของตัดสิน 2026-12-19 ข้อ 11
 *
 * สินค้ากลุ่มนี้เติมเงินเข้ากระเป๋าตามราคาสินค้า ไม่ใช่ยอดที่ลูกค้าจ่ายจริง → ปิดการขาย (is_active = false)
 * ให้ลูกค้าเติมเงินที่หน้ากระเป๋าเงินแทน · โค้ดกันซื้อซ้ำอีกชั้นที่ Product::purchaseBlockReason()
 * ไม่ลบสินค้า (ออเดอร์เก่ายังอ้างถึงได้) · down() ไม่เปิดกลับให้อัตโนมัติ — แอดมินเปิดเองได้ถ้าต้องการจริง
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products') || ! Schema::hasTable('product_categories')) {
            return;
        }

        $categoryId = DB::table('product_categories')->where('slug', 'wallet-topup')->value('id');
        if (! $categoryId) {
            return;
        }

        $closed = DB::table('products')
            ->where('category_id', $categoryId)
            ->where('is_active', true)
            ->update(['is_active' => false, 'updated_at' => now()]);

        if ($closed > 0) {
            Log::info('Closed wallet top-up products (owner decision 2026-12-19)', ['count' => $closed]);
        }
    }

    public function down(): void
    {
        // ไม่เปิดกลับอัตโนมัติ
    }
};
