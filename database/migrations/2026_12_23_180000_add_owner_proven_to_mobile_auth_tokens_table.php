<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🔒 จำว่าการเข้าแอปผ่านเว็บครั้งนี้พิสูจน์ตัวเจ้าของแล้วหรือยัง
 *
 * ใช้ช่วงสั้นๆ ระหว่างอนุญาตบนเว็บ (ออก auth_code) กับตอนแอปแลก token
 * ค่าเริ่มต้น false = PIN แรกที่ตั้งในแอปเครื่องนั้นต้องรอก่อนโอนเงิน (OwnerConfirmationService::provesOwner)
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('mobile_auth_tokens', function (Blueprint $table) {
            $this->safeAddColumn($table, 'mobile_auth_tokens', 'owner_proven', function (Blueprint $table) {
                $table->boolean('owner_proven')->default(false);
            });
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('mobile_auth_tokens', ['owner_proven']);
    }
};
