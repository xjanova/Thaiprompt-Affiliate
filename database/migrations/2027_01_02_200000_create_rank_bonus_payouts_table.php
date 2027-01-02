<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * คำขอจ่ายโบนัสยศ — ทุกก้อนรอแอดมินอนุมัติ และจ่ายจากกองโบนัสยศเท่านั้น (เจ้าของสั่ง 2027-01-02)
     */
    public function up(): void
    {
        if (Schema::hasTable('rank_bonus_payouts')) {
            return;
        }

        Schema::create('rank_bonus_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // ลบโบนัส/ยศทีหลัง ประวัติการจ่ายต้องยังอยู่ (ชื่อและยอดเก็บไว้ในแถวนี้แล้ว)
            $table->foreignId('rank_bonus_id')->nullable()->constrained('rank_bonuses')->nullOnDelete();
            $table->foreignId('rank_id')->nullable()->constrained('ranks')->nullOnDelete();
            $table->string('bonus_name');
            $table->string('bonus_type', 30);
            $table->decimal('amount', 12, 2);
            $table->string('period', 7)->nullable(); // Y-m ของโบนัสรายเดือน
            $table->string('dedupe_key', 80)->unique('rank_bonus_payout_once');
            $table->string('status', 20)->default('pending'); // pending | paid | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->unsignedBigInteger('wallet_transaction_id')->nullable();
            $table->unsignedBigInteger('platform_transaction_id')->nullable();
            $table->timestamps();

            $table->index(['status', 'id'], 'rank_bonus_payout_status_idx');
        });
    }

    /**
     * ลบตารางคำขอจ่ายโบนัสยศ
     */
    public function down(): void
    {
        Schema::dropIfExists('rank_bonus_payouts');
    }
};
