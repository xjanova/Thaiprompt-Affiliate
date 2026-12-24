<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🕘 เวลาเปิด-ปิดรายวันของร้านอาหาร/ตลาดสด (2026-12-23)
 *
 * รูปแบบเดียวกับ vendor_stores.opening_hours: {"mon":{"open":true,"from":"08:00","to":"20:00"}, ...}
 * null = ไม่จำกัดเวลา (ร้านเดิมทุกร้านใช้งานเหมือนเดิม) — กติกาอยู่ที่ App\Support\Shop\StoreHours
 *
 * ⚠️ เป็น ALTER TABLE → เช็คคอลัมน์ก่อนเพิ่ม (ห้าม hasTable()+return แบบ CREATE TABLE)
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('fresh_market_sellers', function (Blueprint $table) {
            $this->safeAddColumn($table, 'fresh_market_sellers', 'opening_hours', function (Blueprint $t) {
                $t->json('opening_hours')->nullable()->comment('เวลาเปิด-ปิดรายวัน (null = ไม่จำกัดเวลา)');
            });
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('fresh_market_sellers', 'opening_hours');
    }
};
