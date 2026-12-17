<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🛡️ เงินประกันไรเดอร์แบบผ่อนหักจากค่าวิ่ง (2026-12-17)
 *
 * - deposit_target : ยอดเงินประกันที่ไรเดอร์คนนี้ต้องสะสมให้ครบ
 *                    ล็อกค่าไว้ตอนหักงวดแรก (แอดมินเปลี่ยนยอดในตั้งค่าทีหลัง ไม่กระทบคนที่เริ่มผ่อนไปแล้ว)
 *                    null = ยังไม่เริ่มผ่อน
 *
 * ยอดที่เก็บได้แล้วใช้คอลัมน์เดิม deposit_amount (จ่ายก้อนเดียว = ยอดเต็ม / ผ่อน = ยอดสะสมถึงตอนนี้)
 * ทั้งหมดปิดอยู่จนกว่าแอดมินเปิด rider.deposit_installment_enabled
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $this->safeAddColumn($table, 'riders', 'deposit_target', fn ($t) => $t->decimal('deposit_target', 10, 2)->nullable());
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('riders', ['deposit_target']);
    }
};
