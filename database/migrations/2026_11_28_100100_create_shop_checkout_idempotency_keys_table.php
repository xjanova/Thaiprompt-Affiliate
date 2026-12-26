<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Idempotency-Key ของการสั่งซื้อ (แอป/เว็บ) — บันทึกใน transaction เดียวกับออเดอร์
     *
     * เดิมเก็บผลไว้ใน cache อย่างเดียว (เขียนหลัง commit) → cache หาย/หมดอายุ/เขียนไม่ทัน
     * แล้วแอปส่งซ้ำ = ได้ออเดอร์ซ้ำ ตัดเงินซ้ำ
     * ตอนนี้: unique (user_id, key_hash) — ส่งซ้ำได้ออเดอร์เดิมเสมอ
     */
    public function up(): void
    {
        if (Schema::hasTable('shop_checkout_idempotency_keys')) {
            return;
        }

        Schema::create('shop_checkout_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->char('key_hash', 64)->comment('sha256 ของ Idempotency-Key');
            $table->char('checkout_group', 36)->comment('orders.checkout_group ของการสั่งครั้งนี้');
            $table->longText('response')->nullable()->comment('ผลตอบกลับ (JSON) — null = ยังไม่บันทึก/สร้างใหม่จากออเดอร์');
            $table->timestamps();

            $table->unique(['user_id', 'key_hash'], 'shop_checkout_idem_unique');
            $table->index('checkout_group', 'shop_checkout_idem_group_idx');
        });
    }

    /**
     * ลบตาราง
     */
    public function down(): void
    {
        Schema::dropIfExists('shop_checkout_idempotency_keys');
    }
};
