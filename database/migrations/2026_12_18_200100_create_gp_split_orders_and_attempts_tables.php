<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ตารางกันแบ่ง GP ซ้ำ + บันทึกออเดอร์ที่แบ่งไม่สำเร็จ (2026-12-18)
 *
 * gp_split_orders   — 1 แถวต่อออเดอร์ที่แบ่งแล้ว (order_id unique) ใส่ก่อนแถวแบ่งใน transaction เดียวกัน
 *                     ชนกัน = แบ่งไปแล้ว (กันซ้ำระดับฐานข้อมูล เพราะ unique ของ gp_split_payouts มี user_id ที่เป็น NULL)
 * gp_split_attempts — ออเดอร์ที่ cron แบ่งไม่สำเร็จ: จำนวนครั้ง ข้อผิดพลาดล่าสุด และเวลาที่ลองได้อีก (หน่วงเมื่อล้มหลายครั้ง)
 *
 * gp_split_payouts.order_id: ลบออเดอร์แล้วประวัติการจ่ายยังอยู่ (cascade → set null) — ทำเฉพาะ MySQL
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gp_split_orders')) {
            Schema::create('gp_split_orders', function (Blueprint $table) {
                $table->id();
                // ไม่ผูก FK กับ orders — ลบออเดอร์แล้วยังรู้ว่าเคยแบ่ง
                $table->unsignedBigInteger('order_id')->unique();
                $table->timestamp('created_at')->nullable();
            });

            // ออเดอร์ที่แบ่งไปแล้วก่อนมีตารางนี้
            if (Schema::hasTable('gp_split_payouts')) {
                DB::table('gp_split_orders')->insertUsing(
                    ['order_id', 'created_at'],
                    DB::table('gp_split_payouts')
                        ->whereNotNull('order_id')
                        ->select('order_id', DB::raw('MIN(created_at)'))
                        ->groupBy('order_id')
                );
            }
        }

        if (! Schema::hasTable('gp_split_attempts')) {
            Schema::create('gp_split_attempts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id')->unique();
                $table->unsignedInteger('attempts')->default(0);
                $table->text('last_error')->nullable();
                $table->timestamp('last_attempt_at')->nullable();
                // ลองใหม่ได้ตั้งแต่เวลานี้ (null = ลองได้ทันที)
                $table->timestamp('next_attempt_at')->nullable();
                $table->timestamps();

                $table->index('next_attempt_at', 'gp_split_attempts_next_idx');
            });
        }

        $this->payoutOrderIdNullOnDelete();
    }

    public function down(): void
    {
        Schema::dropIfExists('gp_split_attempts');
        Schema::dropIfExists('gp_split_orders');
        // ไม่ย้อน FK ของ gp_split_payouts (แถวที่ order_id เป็น NULL แล้วกลับเป็น NOT NULL ไม่ได้)
    }

    /**
     * gp_split_payouts.order_id → nullable + ON DELETE SET NULL (MySQL เท่านั้น — driver อื่นคงเดิม)
     */
    private function payoutOrderIdNullOnDelete(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('gp_split_payouts')) {
            return;
        }

        $fk = 'gp_split_payouts_order_id_foreign';

        try {
            $exists = collect(Schema::getForeignKeys('gp_split_payouts'))->contains(fn ($f) => ($f['name'] ?? null) === $fk);
            if ($exists) {
                DB::statement("ALTER TABLE `gp_split_payouts` DROP FOREIGN KEY `{$fk}`");
            }
            DB::statement('ALTER TABLE `gp_split_payouts` MODIFY `order_id` BIGINT UNSIGNED NULL');
            DB::statement("ALTER TABLE `gp_split_payouts` ADD CONSTRAINT `{$fk}` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL");
        } catch (\Throwable $e) {
            Log::warning('GpSplit: could not change gp_split_payouts.order_id FK', ['error' => $e->getMessage()]);
        }
    }
};
