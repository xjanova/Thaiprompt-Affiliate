<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 💸 คำขอถอนรายได้ของเจ้าของบอท (2026-12-25)
 *
 * หนึ่งแถวต่อหนึ่งคำขอ เจ้าของบอทใส่ยอดเองได้
 * ยอดถอนได้ = รายได้สุทธิใน ai_owner_earnings หักคำขอที่ยังไม่ถูกยกเลิก (RentalService::getOwnerBalance)
 */
return new class extends Migration
{
    /**
     * สร้างตาราง ai_owner_payouts
     */
    public function up(): void
    {
        if (Schema::hasTable('ai_owner_payouts')) {
            return;
        }

        Schema::create('ai_owner_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            // รหัสประจำฟอร์มที่เปิด ส่งฟอร์มเดิมซ้ำจึงได้คำขอเดิม
            $table->uuid('request_key');
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('processing'); // processing | paid | cancelled

            // บัญชีปลายทาง ณ ตอนที่ขอ
            $table->string('payout_method', 20); // bank_transfer | promptpay
            $table->string('bank_name')->nullable();
            $table->string('account_number', 50);
            $table->string('account_name');

            $table->timestamps();

            $table->unique(['owner_id', 'request_key'], 'owner_payouts_request_unique');
            $table->index(['owner_id', 'status'], 'owner_payouts_status_idx');
        });
    }

    /**
     * ลบตาราง ai_owner_payouts
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_owner_payouts');
    }
};
