<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🧾 จำนวนบิลขั้นต่ำตอนที่ผ่าน — บิลนับตั้งแต่ลูกค้าจ่ายสำเร็จ (เจ้าของสั่ง 2026-12-30)
     * คืนเงินจนเหลือต่ำกว่านี้ = ไม่ถือว่าผ่านแล้ว
     */
    public function up(): void
    {
        if (Schema::hasTable('zone_manager_candidates') && ! Schema::hasColumn('zone_manager_candidates', 'passed_bills')) {
            Schema::table('zone_manager_candidates', function (Blueprint $table) {
                $table->unsignedInteger('passed_bills')->nullable()->after('passed_at');
            });
        }
    }

    /**
     * ลบคอลัมน์
     */
    public function down(): void
    {
        if (Schema::hasColumn('zone_manager_candidates', 'passed_bills')) {
            Schema::table('zone_manager_candidates', fn (Blueprint $table) => $table->dropColumn('passed_bills'));
        }
    }
};
