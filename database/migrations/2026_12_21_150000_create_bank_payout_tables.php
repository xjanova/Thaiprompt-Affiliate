<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🏦 (2026-12-21) โอนเงินถอนอัตโนมัติผ่าน API ธนาคาร (SCB API Credit Transfer)
     *
     * - bank_payout_settings: ค่าตั้งแถวเดียว (คีย์/ความลับเข้ารหัสใน model) — แอดมินกรอกเองในหน้า "โอนเงินถอนผ่าน SCB"
     * - withdrawal_payouts: ทุกครั้งที่สั่งโอน 1 แถว (initiate → confirm → inquiry) เก็บเลขอ้างอิงธนาคาร
     *   active_withdrawal_id = unique ⇒ คำขอถอน 1 รายการมีการโอนที่ "ยังไม่ล้ม" ได้ทีละรายการเท่านั้น (กันโอนซ้ำระดับฐานข้อมูล)
     *   ล้มแน่นอน (failed) → ตั้งเป็น null เพื่อให้สั่งโอนใหม่ได้ · สำเร็จ → คงค่าไว้ตลอด
     *
     * CREATE TABLE ทั้งคู่ — ใช้ Schema::hasTable() ข้ามได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('bank_payout_settings')) {
            Schema::create('bank_payout_settings', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 20)->default('scb');
                // สวิตช์หลัก — ปิด = ไม่มีการเรียกธนาคารเลย (แอดมินโอนเองแนบสลิปเหมือนเดิม)
                $table->boolean('is_enabled')->default(false);
                // โอนทันทีหลังอนุมัติ (รวมคำขอที่ระบบอนุมัติอัตโนมัติ) · ปิด = มีแค่ปุ่ม "โอนผ่าน SCB" ในหน้าคำขอ
                $table->boolean('auto_payout_on_approve')->default(false);
                // เพดานยอดโอนอัตโนมัติต่อรายการ (null = ไม่จำกัด) — เกินเพดานต้องกดปุ่มเอง
                $table->decimal('max_auto_amount', 15, 2)->nullable();
                $table->string('environment', 20)->default('sandbox');
                // ไม่กรอก = ใช้ URL มาตรฐานของ environment
                $table->string('base_url')->nullable();
                // ความลับ — เข้ารหัสด้วย cast encrypted (ยาวกว่าค่าจริงมาก จึงใช้ text)
                $table->text('api_key')->nullable();
                $table->text('api_secret')->nullable();
                $table->string('corporate_id', 35)->nullable();
                $table->string('payer_account_no', 34)->nullable();
                $table->string('payer_bank_code', 3)->default('014');
                $table->string('payer_tax_id', 13)->nullable();
                // ใบรับรอง Two-Way SSL (production บังคับ) — เก็บใน storage/app/private
                $table->string('cert_path')->nullable();
                $table->string('key_path')->nullable();
                $table->text('cert_password')->nullable();
                $table->timestamp('last_test_at')->nullable();
                $table->boolean('last_test_ok')->nullable();
                $table->string('last_test_message', 500)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('withdrawal_payouts')) {
            Schema::create('withdrawal_payouts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('withdrawal_request_id')
                    ->constrained('withdrawal_requests')
                    ->cascadeOnDelete();
                // ล็อกกันโอนซ้ำ — ดูคำอธิบายด้านบน
                $table->unsignedBigInteger('active_withdrawal_id')->nullable()->unique('wp_active_withdrawal_unique');
                $table->string('provider', 20)->default('scb');
                $table->string('environment', 20)->default('sandbox');
                // เลขอ้างอิงฝั่งเรา (SCB จำกัด 25 ตัว) — แสดงในรายงานธนาคาร
                $table->string('partner_transaction_id', 25)->unique('wp_partner_txn_unique');
                // เลขอ้างอิงฝั่งธนาคาร (ใช้ confirm/inquiry)
                $table->string('tokenizer_id', 64)->nullable();
                // initiating · initiated · processing · completed · failed
                $table->string('status', 20)->default('initiating');
                $table->decimal('amount', 15, 2);
                $table->string('currency', 3)->default('THB');
                $table->string('payee_bank_code', 3)->nullable();
                $table->string('payee_account_no', 34)->nullable();
                $table->string('payee_proxy_type', 10)->nullable();
                $table->string('payee_proxy_id', 20)->nullable();
                $table->string('error_code', 50)->nullable();
                $table->string('error_message', 500)->nullable();
                $table->unsignedSmallInteger('inquiry_attempts')->default(0);
                $table->timestamp('last_inquiry_at')->nullable();
                $table->timestamp('initiated_at')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                // auto = โอนหลังอนุมัติ · manual = แอดมินกดปุ่ม
                $table->string('trigger', 20)->default('auto');
                $table->unsignedBigInteger('triggered_by')->nullable();
                $table->unsignedBigInteger('resolved_by')->nullable();
                // ร่องรอยการคุยกับธนาคาร (ตัดความลับออกแล้ว)
                $table->json('log')->nullable();
                $table->timestamps();

                $table->index(['status', 'updated_at'], 'wp_status_updated_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawal_payouts');
        Schema::dropIfExists('bank_payout_settings');
    }
};
