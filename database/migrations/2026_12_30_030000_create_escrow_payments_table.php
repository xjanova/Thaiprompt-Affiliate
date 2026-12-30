<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เงินที่พักไว้ระหว่างสมาชิกสองฝ่าย (App\Services\Escrow\EscrowService) — ค่างานบริการใช้เป็นเรื่องแรก
 *
 * kind = เรื่องที่พักเงิน (EscrowService::KINDS) · reference_id = แถวของเรื่องนั้น เช่น service_bookings.id
 * open_key = kind:reference_id ตั้งแต่พักเงินจนจบ → เรื่องเดียวกันจ่ายซ้ำไม่ได้ · คืนเต็มแล้ว = null (จ่ายใหม่ได้)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('escrow_payments')) {
            return;
        }

        Schema::create('escrow_payments', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->unsignedBigInteger('reference_id');
            $table->string('open_key', 80)->nullable()->unique();
            $table->string('number', 64)->comment('เลขที่ของเรื่องนั้น ใช้แสดงในประวัติเงิน');
            $table->foreignId('payer_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('payee_user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 20, 2)->comment('ยอดที่ผู้จ่ายพักไว้');
            $table->decimal('gp_percent', 5, 2)->comment('GP ที่หักจากผู้รับ จำค่าตอนจ่าย');
            $table->decimal('gp_amount', 20, 2)->nullable();
            $table->decimal('payee_amount', 20, 2)->nullable();
            $table->decimal('refunded_amount', 20, 2)->nullable();
            $table->string('status', 20)->default('held')->comment('held | disputed | released | refunded');
            $table->foreignId('wallet_hold_id')->nullable()->constrained('wallet_holds')->nullOnDelete();
            $table->unsignedBigInteger('payee_transaction_id')->nullable();
            $table->timestamp('release_due_at')->nullable()->comment('ถึงเวลานี้ไม่มีใครแจ้งปัญหา = จ่ายผู้รับเอง');
            $table->timestamp('settled_at')->nullable();
            $table->string('settled_reason', 60)->nullable();
            $table->timestamps();

            $table->index(['kind', 'reference_id']);
            $table->index(['status', 'release_due_at']);
            $table->index(['payee_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('escrow_payments');
    }
};
