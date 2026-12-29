<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เลิกขายแพ็กเกจ SMS Gateway ทุกตัว (เจ้าของสั่ง 2026-12-29)
     *
     * ปิดขายอย่างเดียว ไม่ลบแถวและไม่ลบตาราง ร้านที่ใช้ระบบได้คือร้าน Enterprise, Premium และ Official
     */
    public function up(): void
    {
        if (! Schema::hasTable('sms_gateway_pricing')) {
            return;
        }

        DB::table('sms_gateway_pricing')
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('is_featured', true))
            ->update(['is_active' => false, 'is_featured' => false, 'updated_at' => now()]);
    }

    /**
     * ไม่เปิดขายกลับให้เอง — ช่องสมัครถูกเอาออกจากระบบแล้ว
     */
    public function down(): void {}
};
