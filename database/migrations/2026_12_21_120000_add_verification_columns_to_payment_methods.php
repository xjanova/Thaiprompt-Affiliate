<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /**
     * 🏦 (2026-12-21) ยืนยันบัญชีรับเงินก่อนถอน — กฎเจ้าของ: ถอนเงินได้เฉพาะเข้าบัญชีที่แอดมินตรวจหน้าสมุดบัญชีแล้ว
     *
     * - เพิ่มคอลัมน์สถานะการตรวจ + รูปหลักฐาน (หน้าสมุดบัญชี/ภาพหน้าจอแอปธนาคาร) + ผู้ตรวจ + เหตุผลที่ไม่ผ่าน
     * - แถวเดิมที่ is_verified = 1 (ในทางปฏิบัติไม่มี) → verified ที่เหลือ = pending (ต้องส่งรูปให้แอดมินตรวจ)
     * - เพิ่มสวิตช์ withdraw_require_verified_bank (ค่าเริ่มต้น = เปิด) ในหน้า Admin → ตั้งค่ากระเป๋าเงิน
     *   ใช้ migration (ไม่ใช่แค่ seeder) เพราะ prod ไม่ได้รัน seeder ตอน deploy · ถ้ามีแถวอยู่แล้วไม่แตะค่าเดิม
     *
     * ⚠️ ALTER TABLE — ห้ามใช้ Schema::hasTable() + return (คอลัมน์จะไม่ถูกสร้าง) ใช้ safeAddColumn ทีละคอลัมน์
     */
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $this->safeAddColumn($table, 'payment_methods', 'verification_status', function (Blueprint $table) {
                // pending = รอตรวจ (หรือยังไม่ส่งรูป) · verified = แอดมินยืนยันแล้ว · rejected = ไม่ผ่าน
                $table->string('verification_status', 20)->default('pending')->after('verified_at');
            });
            $this->safeAddColumn($table, 'payment_methods', 'verification_proof_path', function (Blueprint $table) {
                // พาธบน private disk (local) — kyc-private/{user_id}/bank-book/… เว็บเปิดตรงไม่ได้
                $table->string('verification_proof_path')->nullable()->after('verification_status');
            });
            $this->safeAddColumn($table, 'payment_methods', 'verification_submitted_at', function (Blueprint $table) {
                $table->timestamp('verification_submitted_at')->nullable()->after('verification_proof_path');
            });
            $this->safeAddColumn($table, 'payment_methods', 'verified_by', function (Blueprint $table) {
                // แอดมินที่ตรวจล่าสุด (ยืนยันหรือปฏิเสธ) — ไม่ผูก FK เพื่อไม่ให้ลบแอดมินแล้วบัญชีลูกค้าหายตาม
                $table->unsignedBigInteger('verified_by')->nullable()->after('verification_submitted_at');
            });
            $this->safeAddColumn($table, 'payment_methods', 'rejection_reason', function (Blueprint $table) {
                $table->string('rejection_reason', 500)->nullable()->after('verified_by');
            });
            $this->safeAddColumn($table, 'payment_methods', 'rejected_at', function (Blueprint $table) {
                $table->timestamp('rejected_at')->nullable()->after('rejection_reason');
            });
        });

        $this->safeAddIndex('payment_methods', ['verification_status'], 'pm_verification_status_idx');

        // ข้อมูลเดิม: is_verified = 1 → verified (สถานะสองช่องต้องตรงกัน)
        DB::table('payment_methods')
            ->where('is_verified', true)
            ->update(['verification_status' => 'verified']);

        if (Schema::hasTable('wallet_settings')
            && ! DB::table('wallet_settings')->where('key', 'withdraw_require_verified_bank')->exists()) {
            DB::table('wallet_settings')->insert([
                'key' => 'withdraw_require_verified_bank',
                'group' => 'general',
                'value' => '1',
                'type' => 'boolean',
                'label' => 'ถอนเงินได้เฉพาะบัญชีที่แอดมินยืนยันแล้ว',
                'description' => 'ผู้ใช้/ร้านค้า/ไรเดอร์ต้องส่งรูปหน้าสมุดบัญชีให้แอดมินยืนยันก่อน จึงจะถอนเงินเข้าบัญชีนั้นได้ (ปิด = ถอนได้ทุกบัญชีเหมือนเดิม)',
                'is_active' => true,
                'is_public' => true,
                'sort_order' => 18,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Cache::forget('wallet_settings');
    }

    /**
     * ลบคอลัมน์ + สวิตช์ที่เพิ่มเข้าไป
     */
    public function down(): void
    {
        $this->safeDropIndex('payment_methods', 'pm_verification_status_idx');
        $this->safeDropColumn('payment_methods', [
            'verification_status',
            'verification_proof_path',
            'verification_submitted_at',
            'verified_by',
            'rejection_reason',
            'rejected_at',
        ]);

        if (Schema::hasTable('wallet_settings')) {
            DB::table('wallet_settings')->where('key', 'withdraw_require_verified_bank')->delete();
        }

        Cache::forget('wallet_settings');
    }
};
