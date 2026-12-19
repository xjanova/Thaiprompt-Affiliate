<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เพิ่มสวิตช์ "เสียงน้องพร้อม" รายเครื่อง
     *
     * null = ไม่เคยตั้ง (ถือว่าเปิด) · false = ผู้ใช้ปิดในแอป → ส่งแจ้งเตือนแบบข้อความตามช่องเดิม
     * ⚠️ ห้ามใช้ Schema::hasTable() + return (เป็นการเพิ่มคอลัมน์)
     */
    public function up(): void
    {
        if (! Schema::hasTable('mobile_devices') || Schema::hasColumn('mobile_devices', 'voice_alerts')) {
            return;
        }

        Schema::table('mobile_devices', function (Blueprint $table) {
            $table->boolean('voice_alerts')->nullable()->after('app_version');
        });
    }

    /**
     * ลบคอลัมน์ voice_alerts
     */
    public function down(): void
    {
        if (Schema::hasTable('mobile_devices') && Schema::hasColumn('mobile_devices', 'voice_alerts')) {
            Schema::table('mobile_devices', function (Blueprint $table) {
                $table->dropColumn('voice_alerts');
            });
        }
    }
};
