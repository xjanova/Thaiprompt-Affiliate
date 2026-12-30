<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ⏰ ผู้จัดการเขตต้องผ่านก่อนวันที่ 18 มกราคม 2570 (เจ้าของสั่ง 2026-12-30)
     *
     * passed_at = เคยครบทุกข้อแล้ว ระบบไม่ปล่อยเขตคืน · รอบที่จับเวลาอยู่ → เลื่อนมาหมดเวลาที่กำหนดเดียวกัน
     */
    public function up(): void
    {
        if (! Schema::hasTable('zone_manager_candidates')) {
            return;
        }

        if (! Schema::hasColumn('zone_manager_candidates', 'passed_at')) {
            Schema::table('zone_manager_candidates', function (Blueprint $table) {
                $table->timestamp('passed_at')->nullable()->after('trial_ends_at');
            });
        }

        $end = '2027-01-17 23:59:59';
        if (now()->lt($end)) {
            DB::table('zone_manager_candidates')->whereNotNull('trial_started_at')->where('trial_ends_at', '>', now())
                ->update(['trial_ends_at' => $end, 'updated_at' => now()]);
        }
    }

    /**
     * ลบคอลัมน์ (วันหมดเวลาที่เลื่อนไปแล้วไม่ย้อน)
     */
    public function down(): void
    {
        if (Schema::hasColumn('zone_manager_candidates', 'passed_at')) {
            Schema::table('zone_manager_candidates', fn (Blueprint $table) => $table->dropColumn('passed_at'));
        }
    }
};
