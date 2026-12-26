<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ร้านของผู้ใช้: เวลาเปิด-ปิด + สวิตช์พักรับออเดอร์
     *
     * - accepting_orders : ปิด = ร้านพักชั่วคราว ผู้ซื้อสั่งไม่ได้ (เดิมต้องไล่ปิดสินค้าทีละชิ้น)
     * - opening_hours    : {"mon":{"open":true,"from":"08:00","to":"20:00"}, ...} (null = เปิดตลอด)
     * - closed_message   : ข้อความแจ้งลูกค้าตอนร้านพัก
     *
     * ⚠️ เป็น ALTER TABLE → เช็คทีละคอลัมน์ (ห้าม hasTable()+return)
     */
    public function up(): void
    {
        if (! Schema::hasTable('vendor_stores')) {
            return;
        }

        Schema::table('vendor_stores', function (Blueprint $table) {
            if (! Schema::hasColumn('vendor_stores', 'accepting_orders')) {
                $table->boolean('accepting_orders')->default(true)->comment('เปิดรับออเดอร์อยู่ไหม (พักร้านชั่วคราว = false)');
            }
            if (! Schema::hasColumn('vendor_stores', 'opening_hours')) {
                $table->json('opening_hours')->nullable()->comment('เวลาเปิด-ปิดรายวัน (null = เปิดตลอด)');
            }
            if (! Schema::hasColumn('vendor_stores', 'closed_message')) {
                $table->string('closed_message', 255)->nullable()->comment('ข้อความแจ้งลูกค้าตอนร้านพัก');
            }
        });
    }

    /**
     * ลบคอลัมน์ที่เพิ่ม
     */
    public function down(): void
    {
        foreach (['accepting_orders', 'opening_hours', 'closed_message'] as $column) {
            if (Schema::hasColumn('vendor_stores', $column)) {
                Schema::table('vendor_stores', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
