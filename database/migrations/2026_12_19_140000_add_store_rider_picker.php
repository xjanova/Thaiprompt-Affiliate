<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🛵 ร้านเลือกไรเดอร์เอง + ไรเดอร์คนโปรดของร้าน + ระยะส่งไกลสุดที่ร้านกำหนด (2026-12-19)
 *
 * เจ้าของ: "ให้ร้านค้ากำหนดว่าส่งได้ไม่เกินกี่กิโล … เพิ่มระบบไรเดอร์คนโปรด การเรียกไรเดอร์ร้านต้องเลือกไรเดอร์ได้
 *           เห็นคะแนนไรเดอร์ หรือจะเลือกยิงไปหาไรเดอร์ที่ใกล้ฉันทั้งหมดก็ได้ ที่รับงานได้คือยังว่าง"
 *
 * - vendor_stores / fresh_market_sellers.rider_max_distance_km : ร้านส่งได้ไม่เกินกี่ กม. (null = ใช้เพดานระบบ rider.max_distance_km)
 * - rider_jobs.preferred_by_role : ใครล็อกเรียกไรเดอร์คนนั้น (buyer = ผู้ซื้อด้วยหัวใจ · store = ร้านเลือกเอง)
 * - store_favorite_riders : ไรเดอร์คนโปรดของร้าน (ร้าน = user_id เจ้าของร้าน)
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        foreach (['vendor_stores', 'fresh_market_sellers'] as $stores) {
            if (! Schema::hasTable($stores)) {
                continue;
            }
            Schema::table($stores, function (Blueprint $table) use ($stores) {
                $this->safeAddColumn($table, $stores, 'rider_max_distance_km', fn ($t) => $t->decimal('rider_max_distance_km', 5, 2)->nullable());
            });
        }

        if (Schema::hasTable('rider_jobs')) {
            Schema::table('rider_jobs', function (Blueprint $table) {
                $this->safeAddColumn($table, 'rider_jobs', 'preferred_by_role', fn ($t) => $t->string('preferred_by_role', 10)->nullable());
            });
        }

        if (! Schema::hasTable('store_favorite_riders')) {
            Schema::create('store_favorite_riders', function (Blueprint $table) {
                $table->id();
                // เจ้าของร้าน (ร้านค้าออนไลน์และร้านตลาดสดของคนเดียวกันใช้รายการเดียวกัน)
                $table->foreignId('store_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('rider_id')->constrained('riders')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['store_user_id', 'rider_id'], 'store_fav_riders_unique');
                $table->index('rider_id', 'store_fav_riders_rider_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_favorite_riders');
        $this->safeDropColumn('rider_jobs', ['preferred_by_role']);
        $this->safeDropColumn('vendor_stores', ['rider_max_distance_km']);
        $this->safeDropColumn('fresh_market_sellers', ['rider_max_distance_km']);
    }
};
