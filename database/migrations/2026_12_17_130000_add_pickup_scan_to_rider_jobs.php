<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 📦 สแกนรับของที่ร้าน (2026-12-17)
 *
 * ไรเดอร์ต้องสแกน QR บนมือถือร้าน (หรือกรอกรหัส 6 หลักของร้าน) ที่ร้านเพื่อเปลี่ยนงานเป็น "รับของแล้ว"
 *
 * - pickup_secret            : กุญแจลับต่องาน (สุ่ม) ใช้เซ็น QR ของร้าน + คิดรหัส 6 หลัก — ห้ามส่งออกทาง API (hidden ในโมเดล)
 * - pickup_code_attempts     : จำนวนครั้งที่กรอกรหัสร้านผิดติดกัน
 * - pickup_code_locked_until : ผิดครบ 5 ครั้ง → ล็อกถึงเวลานี้ (10 นาที)
 * - pickup_method            : รับของด้วยวิธีไหน qr | code | button (ปิดการสแกน/งานไม่มีออเดอร์) | admin
 * - pickup_distance_m        : ระยะไรเดอร์ถึงจุดรับของตอนสแกน (เมตร) เก็บไว้ตรวจย้อนหลัง
 *
 * ⚠️ ใช้ dateTime ไม่ใช้ timestamp — MariaDB บน prod เติม ON UPDATE ให้ timestamp คอลัมน์แรกเอง
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('rider_jobs', function (Blueprint $table) {
            $this->safeAddColumn($table, 'rider_jobs', 'pickup_secret', fn ($t) => $t->string('pickup_secret', 64)->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'pickup_code_attempts', fn ($t) => $t->unsignedTinyInteger('pickup_code_attempts')->nullable()->default(0));
            $this->safeAddColumn($table, 'rider_jobs', 'pickup_code_locked_until', fn ($t) => $t->dateTime('pickup_code_locked_until')->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'pickup_method', fn ($t) => $t->string('pickup_method', 20)->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'pickup_distance_m', fn ($t) => $t->unsignedInteger('pickup_distance_m')->nullable());
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('rider_jobs', [
            'pickup_secret',
            'pickup_code_attempts',
            'pickup_code_locked_until',
            'pickup_method',
            'pickup_distance_m',
        ]);
    }
};
