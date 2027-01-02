<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ⏳ ถูกปลดเขตแล้ว คนเดิมจองอำเภอเดิมได้อีกครั้งหลังเวลานี้ (เจ้าของสั่ง 2027-01-02) · null = ไม่ติดเวลารอ
     */
    public function up(): void
    {
        if (! Schema::hasColumn('zone_claim_periods', 'rebook_after')) {
            Schema::table('zone_claim_periods', function (Blueprint $table) {
                $table->timestamp('rebook_after')->nullable()->after('ended_at');
                $table->index(['user_id', 'rebook_after'], 'zone_period_rebook_idx');
            });
        }
    }

    /**
     * ลบคอลัมน์
     */
    public function down(): void
    {
        if (Schema::hasColumn('zone_claim_periods', 'rebook_after')) {
            Schema::table('zone_claim_periods', function (Blueprint $table) {
                // คีย์นอก user_id อาจใช้ดัชนีนี้อยู่ → ลบคอลัมน์อย่างเดียว MySQL ตัดออกจากดัชนีให้เอง
                $table->dropColumn('rebook_after');
            });
        }
    }
};
