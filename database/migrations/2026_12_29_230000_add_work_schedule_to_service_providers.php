<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เวลาทำงานรายวันของผู้รับงาน (App\Services\ServiceTrades\WorkHours)
     *
     * null = ยังไม่เคยตั้ง หรือรับได้ทุกเวลา ผู้รับงานเดิมจึงได้งานเหมือนเดิม
     * คอลัมน์ working_hours_start/end เดิมยังอยู่ (แอปรุ่นเก่าใช้)
     */
    public function up(): void
    {
        if (Schema::hasTable('service_providers') && ! Schema::hasColumn('service_providers', 'work_schedule')) {
            Schema::table('service_providers', fn (Blueprint $t) => $t->json('work_schedule')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('service_providers') && Schema::hasColumn('service_providers', 'work_schedule')) {
            Schema::table('service_providers', fn (Blueprint $t) => $t->dropColumn('work_schedule'));
        }
    }
};
