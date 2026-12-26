<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 📣 ร้านที่ขึ้นก่อนในตลาดไทยพร้อม (2026-12-26)
 *
 * promo_type: ad = ร้านซื้อโฆษณา (แสดงป้าย "โฆษณา") · pick = แอดมินเลือก (ป้าย "ไทยพร้อมแนะนำ") · null = ไม่มี
 * แอดมินตั้งที่หน้ารายละเอียดร้านเท่านั้น ร้านตั้งเองไม่ได้ · กติกาลำดับอยู่ที่ FreshMarketSeller::promoTier()
 *
 * ⚠️ เป็น ALTER TABLE → เช็คคอลัมน์ก่อนเพิ่ม (ห้าม hasTable()+return แบบ CREATE TABLE)
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('fresh_market_sellers', function (Blueprint $table) {
            $this->safeAddColumn($table, 'fresh_market_sellers', 'promo_type', function (Blueprint $t) {
                $t->string('promo_type', 10)->nullable()->comment('ad=โฆษณา, pick=แอดมินเลือก, null=ไม่มี');
            });
            $this->safeAddColumn($table, 'fresh_market_sellers', 'promo_rank', function (Blueprint $t) {
                $t->unsignedSmallInteger('promo_rank')->default(100)->comment('ลำดับในกลุ่มเดียวกัน เลขน้อยขึ้นก่อน');
            });
            $this->safeAddColumn($table, 'fresh_market_sellers', 'promo_starts_at', function (Blueprint $t) {
                $t->timestamp('promo_starts_at')->nullable()->comment('เริ่มแสดงก่อน (null = เริ่มทันที)');
            });
            $this->safeAddColumn($table, 'fresh_market_sellers', 'promo_ends_at', function (Blueprint $t) {
                $t->timestamp('promo_ends_at')->nullable()->comment('หมดเวลา (null = ไม่มีวันหมด ใช้ได้เฉพาะร้านที่แอดมินเลือก)');
            });
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('fresh_market_sellers', ['promo_type', 'promo_rank', 'promo_starts_at', 'promo_ends_at']);
    }
};
