<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🤖 เพิ่มชื่อแสดงของบอท (2026-12-25)
 *
 * ฟอร์มสร้าง/แก้ไขบอทบังคับกรอก display_name มาตั้งแต่แรก แต่ตารางไม่เคยมีคอลัมน์นี้ → บันทึกแล้ว 500 ทุกครั้ง
 * แถวเดิมปล่อยเป็น null ได้ — AiBotProfile::displayName() ใช้ name แทนให้
 *
 * ค่าเชื่อม LINE OA ไม่เพิ่มที่ตารางนี้ เพราะเก็บแบบเข้ารหัสอยู่แล้วใน chatbot_platform_integrations
 */
return new class extends Migration
{
    use SafeMigration;

    /**
     * เพิ่มคอลัมน์ display_name
     */
    public function up(): void
    {
        Schema::table('ai_bot_profiles', function (Blueprint $table) {
            $this->safeAddColumn($table, 'ai_bot_profiles', 'display_name', function (Blueprint $table) {
                $table->string('display_name')->nullable()->after('name');
            });
        });
    }

    /**
     * ลบคอลัมน์ display_name
     */
    public function down(): void
    {
        $this->safeDropColumn('ai_bot_profiles', 'display_name');
    }
};
