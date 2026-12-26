<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ราคาร้าน (ราคารับที่ร้าน/ขายหน้าร้าน) + วิธีคิด GP ที่ล็อกบนบรรทัดออเดอร์ — เจ้าของสั่ง 2026-12-19
 *
 * - products.store_price / fresh_market_listings.store_price = ราคาที่ร้านตั้ง
 *   ส่วน price = ราคาออนไลน์ (ราคาร้าน + GP) ที่ทุกหน้าแสดง ซิงก์โดย OnlinePriceSync
 *   แถวเดิม: store_price = price (ตอนนี้ prod เปิดโปร GP ฟรี GP = 0 ราคาออนไลน์จึงเท่าราคาร้าน)
 * - order_items.gp_mode: markup (ออเดอร์ใหม่) | null = inclusive แบบเดิม — แบ่งเงินออเดอร์เก่าเหมือนเดิมทุกบาท
 * - fresh_market_order_items ไม่ต้องมี: ตลาดสดแบ่งเงินจากยอดรวมออเดอร์
 */
return new class extends Migration
{
    /**
     * เพิ่มคอลัมน์ store_price และ gp_mode
     */
    public function up(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'store_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('store_price', 10, 2)->nullable()->after('price')
                    ->comment('ราคาร้าน = ราคารับที่ร้าน/ขายหน้าร้าน · price = ราคาออนไลน์ (ราคาร้าน + GP)');
            });
            DB::table('products')->whereNull('store_price')->update(['store_price' => DB::raw('price')]);
        }

        if (Schema::hasTable('fresh_market_listings') && ! Schema::hasColumn('fresh_market_listings', 'store_price')) {
            Schema::table('fresh_market_listings', function (Blueprint $table) {
                $table->decimal('store_price', 10, 2)->nullable()->after('price')
                    ->comment('ราคาร้าน = ราคารับที่ร้าน/ขายหน้าร้าน · price = ราคาออนไลน์ (ราคาร้าน + GP)');
            });
            DB::table('fresh_market_listings')->whereNull('store_price')->update(['store_price' => DB::raw('price')]);
        }

        if (Schema::hasTable('order_items') && ! Schema::hasColumn('order_items', 'gp_mode')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->string('gp_mode', 12)->nullable()->after('commission_amount')
                    ->comment('markup = GP บวกบนราคาร้าน (ออเดอร์ตั้งแต่ 2026-12-19) · null = inclusive แบบเดิม');
            });
        }
    }

    /**
     * ลบคอลัมน์ที่เพิ่ม
     */
    public function down(): void
    {
        foreach ([['products', 'store_price'], ['fresh_market_listings', 'store_price'], ['order_items', 'gp_mode']] as [$tableName, $column]) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, $column)) {
                Schema::table($tableName, function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
