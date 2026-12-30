<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เงินที่ล็อกไว้ในกระเป๋า (App\Services\Wallet\WalletHoldService) — ใช้ได้กับทุกเรื่องที่ต้องพักเงินไว้ก่อน
 *
 * open_key = purpose:reference_type:reference_id ระหว่างที่ยังไม่คืน → เรื่องเดียวกันล็อกซ้ำไม่ได้ · คืนแล้ว = null (ล็อกใหม่ได้)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wallet_holds')) {
            return;
        }

        Schema::create('wallet_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 20, 2);
            $table->string('purpose', 40)->comment('เรื่องที่ล็อก เช่น service_call_fee');
            $table->string('reference_type', 60);
            $table->unsignedBigInteger('reference_id');
            $table->string('open_key', 150)->nullable()->unique();
            $table->string('status', 20)->default('held')->comment('held | captured | released');
            $table->unsignedBigInteger('hold_transaction_id')->nullable();
            $table->unsignedBigInteger('release_transaction_id')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'status']);
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_holds');
    }
};
