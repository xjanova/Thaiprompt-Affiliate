<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ซ่อนเทมเพลตฉลาก Food Passport ของระบบ (เลิกใช้ระบบนี้ตามคำสั่งเจ้าของ 2026-12-25)
     *
     * ใช้ soft delete เพื่อให้ย้อนกลับได้ และไม่แตะเทมเพลตที่ร้านสร้างเอง
     */
    public function up(): void
    {
        if (! Schema::hasTable('label_templates')) {
            return;
        }

        DB::table('label_templates')
            ->where('name', 'Food Passport Label')
            ->where('is_system', true)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now()]);
    }

    /**
     * แสดงเทมเพลตกลับมาเหมือนเดิม
     */
    public function down(): void
    {
        if (! Schema::hasTable('label_templates')) {
            return;
        }

        DB::table('label_templates')
            ->where('name', 'Food Passport Label')
            ->where('is_system', true)
            ->update(['deleted_at' => null]);
    }
};
