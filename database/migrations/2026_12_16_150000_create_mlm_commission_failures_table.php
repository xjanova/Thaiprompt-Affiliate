<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ออเดอร์ที่คำนวณคอม MLM (unilevel/binary) ไม่สำเร็จตอนแบ่งเงิน
 *
 * การแบ่งเงินผู้ขายต้องไม่ล้มเพราะคอม MLM ล้ม จึงแบ่งเงินต่อไป แต่เดิมไม่มีที่จำ →
 * ออเดอร์ถูกนับว่าแบ่งแล้ว และคอมของสายงานหายถาวร
 * ตารางนี้เก็บ pv_data ณ ตอนแบ่งเงิน ให้ mlm:retry-order-commissions ลองใหม่ด้วยข้อมูลชุดเดิม
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mlm_commission_failures')) {
            return;
        }

        Schema::create('mlm_commission_failures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->json('pv_data')->comment('pv_data ตอนแบ่งเงิน (total_pv, pv_amount_thb, items)');
            $table->text('error')->nullable();
            $table->unsignedInteger('attempts')->default(0)->comment('จำนวนครั้งที่ลองใหม่แล้ว');
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->string('resolution', 64)->nullable()->comment('retried / order_cancelled');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mlm_commission_failures');
    }
};
