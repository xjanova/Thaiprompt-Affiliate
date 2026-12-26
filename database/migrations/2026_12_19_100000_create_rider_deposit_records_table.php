<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🛡️ สมุดบันทึกเงินประกันไรเดอร์ที่แอดมินทำ (2026-12-19)
 *
 * - lump_sum : แอดมินบันทึกเงินประกันที่ไรเดอร์จ่ายเป็นก้อนนอกระบบ (เงินสด/โอน) — ไม่ขยับเงินในกระเป๋า
 * - refund   : แอดมินคืนเงินประกันตอนไรเดอร์เลิก (เข้ากระเป๋า หรือ จ่ายนอกระบบแล้วบันทึกไว้)
 *
 * การหักเป็นงวด/เติมเองจากกระเป๋า อยู่ใน wallet_transactions อยู่แล้ว (rider_deposit / rider_deposit_topup)
 * ไม่ใส่ FK (ตามกฎ DATABASE_GUIDELINES) — ใช้ index อย่างเดียว
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rider_deposit_records')) {
            return;
        }

        Schema::create('rider_deposit_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rider_id')->index();
            $table->string('type', 20);           // lump_sum | refund
            $table->string('method', 20);         // cash | transfer | wallet
            $table->decimal('amount', 12, 2);
            $table->decimal('collected_before', 12, 2)->default(0);
            $table->decimal('collected_after', 12, 2)->default(0);
            $table->decimal('withheld', 12, 2)->default(0); // คืนไม่เต็ม: ส่วนที่ไม่ได้คืน
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('wallet_transaction_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['rider_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_deposit_records');
    }
};
