<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🔒 เวลาที่บัญชีซึ่งไม่เคยมีอีเมลจริง (สมัครผ่าน LINE/Facebook) เพิ่มอีเมลเข้ามา (2026-12-23)
 *
 * อีเมลที่เพิ่งเพิ่มยังใช้ยืนยันตัวเจ้าของไม่ได้ช่วงแรก (OwnerConfirmationService)
 * null = อีเมลเดิมของบัญชี ใช้ยืนยันได้ตามปกติ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $this->safeAddColumn($table, 'users', 'email_added_at', function (Blueprint $t) {
                $t->timestamp('email_added_at')->nullable()->comment('เวลาที่เพิ่มอีเมลจริงให้บัญชีที่ไม่เคยมี');
            });
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('users', 'email_added_at');
    }
};
