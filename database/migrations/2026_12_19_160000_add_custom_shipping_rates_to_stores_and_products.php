<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ร้านตั้งค่าส่งพัสดุเองได้
 *
 * vendor_stores:
 *   - weight_first_kg_fee  ค่าส่งกิโลแรก (บาท) — null = ใช้อัตรามาตรฐานของระบบ
 *   - weight_extra_kg_fee  กิโลถัดไปกิโลละ (บาท) — null = 0
 *
 * products:
 *   - shipping_fee_additional  ค่าส่งชิ้นถัดไปชิ้นละ (บาท) สำหรับ "ค่าส่งเหมา" — null/0 = คิดค่าส่งครั้งเดียวต่อรายการ
 *
 * ⚠️ ALTER TABLE: เช็คทีละคอลัมน์ ห้ามใช้ hasTable + return
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vendor_stores')) {
            Schema::table('vendor_stores', function (Blueprint $table) {
                if (! Schema::hasColumn('vendor_stores', 'weight_first_kg_fee')) {
                    $table->decimal('weight_first_kg_fee', 10, 2)->nullable()->after('free_shipping_threshold');
                }
                if (! Schema::hasColumn('vendor_stores', 'weight_extra_kg_fee')) {
                    $table->decimal('weight_extra_kg_fee', 10, 2)->nullable()->after('weight_first_kg_fee');
                }
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'shipping_fee_additional')) {
                    $table->decimal('shipping_fee_additional', 10, 2)->nullable()->after('shipping_fee');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('vendor_stores')) {
            Schema::table('vendor_stores', function (Blueprint $table) {
                foreach (['weight_extra_kg_fee', 'weight_first_kg_fee'] as $column) {
                    if (Schema::hasColumn('vendor_stores', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'shipping_fee_additional')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('shipping_fee_additional');
            });
        }
    }
};
