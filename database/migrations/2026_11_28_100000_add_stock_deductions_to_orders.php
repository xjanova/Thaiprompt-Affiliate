<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ออเดอร์: จดจำนวนที่ตัดสต็อกไปจริงต่อสินค้า (ใช้คืนสต็อกตอนยกเลิก/คืนเงิน)
     *
     * - stock_deductions : {"<product_id>": {"stock": ตัดจาก stock_quantity จริง, "sales": บวก sales_count}}
     *                      null = ยังไม่ตัด หรือออเดอร์ที่ตัดก่อนมีคอลัมน์นี้ (คืนแบบเดิม)
     *
     * เดิมคืนสต็อกตามจำนวนที่สั่ง → ขายเกินแล้วตัดเหลือ 0 / รายการที่ยกเลิกไปก่อน / สินค้าไม่นับสต็อก
     * ถูกบวกสต็อกกลับเกินของจริง
     *
     * ⚠️ เป็น ALTER TABLE → เช็คทีละคอลัมน์ (ห้าม hasTable()+return)
     */
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'stock_deductions')) {
                $table->json('stock_deductions')->nullable()->after('stock_deducted_at')
                    ->comment('จำนวนที่ตัดสต็อกจริงต่อสินค้า (คืนตามนี้)');
            }
        });
    }

    /**
     * ลบคอลัมน์ที่เพิ่ม
     */
    public function down(): void
    {
        if (Schema::hasColumn('orders', 'stock_deductions')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('stock_deductions'));
        }
    }
};
