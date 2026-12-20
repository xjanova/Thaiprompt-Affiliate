<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 💛 ลูกค้าล็อกไรเดอร์คนโปรดของตัวเอง + ไรเดอร์คนโปรดของลูกค้า (2026-12-20)
 *
 * เจ้าของ: ลูกค้าเลือกไรเดอร์คนโปรดล็อกไว้กับออเดอร์ได้ (เฉพาะคนที่ว่างตอนนี้) — สิทธิ์ลูกค้าเหนือกว่าร้าน
 *
 * - customer_favorite_riders : ไรเดอร์คนโปรดของลูกค้า (เพิ่มได้เฉพาะไรเดอร์ที่เคยส่งของให้ลูกค้าคนนั้นสำเร็จ)
 * - orders / fresh_market_orders :
 *     preferred_rider_locked_by     ผู้ล็อก (user_id ผู้ซื้อ)
 *     preferred_rider_locked_at     เวลาที่ล็อก (ตอนสั่ง)
 *     preferred_rider_lock_status   locked | offered | declined | expired | offline | unavailable | released
 *     preferred_rider_lock_status_at เวลาที่สถานะล่าสุดเปลี่ยน
 *   (preferred_rider_id มีอยู่แล้วตั้งแต่ไรเดอร์รอบ 2)
 * - rider_jobs.buyer_lock_fallback : วิธีเรียกของร้านที่พักไว้ระหว่างลูกค้าล็อก (ไรเดอร์ปฏิเสธ/หมดเวลา/ออฟไลน์ → ใช้ต่อ)
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        foreach (['orders', 'fresh_market_orders'] as $orders) {
            if (! Schema::hasTable($orders)) {
                continue;
            }

            Schema::table($orders, function (Blueprint $table) use ($orders) {
                $this->safeAddColumn($table, $orders, 'preferred_rider_locked_by', fn ($t) => $t->unsignedBigInteger('preferred_rider_locked_by')->nullable());
                $this->safeAddColumn($table, $orders, 'preferred_rider_locked_at', fn ($t) => $t->timestamp('preferred_rider_locked_at')->nullable());
                $this->safeAddColumn($table, $orders, 'preferred_rider_lock_status', fn ($t) => $t->string('preferred_rider_lock_status', 20)->nullable());
                $this->safeAddColumn($table, $orders, 'preferred_rider_lock_status_at', fn ($t) => $t->timestamp('preferred_rider_lock_status_at')->nullable());
            });
        }

        // วิธีเรียกที่ร้านเลือกไว้ระหว่างที่ลูกค้าล็อกไรเดอร์ (JSON {pick, rider_id, by_user_id}) — ล็อกตก = ใช้วิธีนี้ต่อ
        if (Schema::hasTable('rider_jobs')) {
            Schema::table('rider_jobs', function (Blueprint $table) {
                $this->safeAddColumn($table, 'rider_jobs', 'buyer_lock_fallback', fn ($t) => $t->string('buyer_lock_fallback', 120)->nullable());
            });
        }

        if (! Schema::hasTable('customer_favorite_riders')) {
            Schema::create('customer_favorite_riders', function (Blueprint $table) {
                $table->id();
                // ลูกค้า (ผู้ซื้อ)
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('rider_id')->constrained('riders')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'rider_id'], 'cust_fav_riders_unique');
                $table->index('rider_id', 'cust_fav_riders_rider_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_favorite_riders');

        $this->safeDropColumn('rider_jobs', ['buyer_lock_fallback']);

        foreach (['orders', 'fresh_market_orders'] as $orders) {
            $this->safeDropColumn($orders, [
                'preferred_rider_locked_by',
                'preferred_rider_locked_at',
                'preferred_rider_lock_status',
                'preferred_rider_lock_status_at',
            ]);
        }
    }
};
