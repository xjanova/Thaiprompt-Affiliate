<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🌟 บทสรุปสุดท้าย (Grand Finale) ที่เว็บจันทราขอ — POST/GET /api/v1/juntra/server/fortune/finale
     *
     * ทำไมต้องมีตาราง:
     *   - AI เขียนบทสรุปนาน (~6000 token) เกิน timeout HTTP → สร้างในคิว เว็บมาถามผลทีหลัง
     *   - เว็บยิงซ้ำ (client, user_ref, reading_ref) เดิม ต้องได้ผลเดิม ไม่เรียก AI ซ้ำ (unique ด้านล่าง)
     *   - ไม่ใช้ fortune_readings — งานเว็บต้องไม่โผล่ในสถิติ/หน้าแอดมิน/cron ส่งซ้ำของบอท
     *   เก็บผลไว้ 30 วัน (JuntraFinale::prunable)
     */
    public function up(): void
    {
        if (Schema::hasTable('juntra_finales')) {
            return;
        }

        Schema::create('juntra_finales', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 32)->unique('juntra_finales_public_unique')->comment('finale_id ที่เว็บเห็น (สุ่ม 128 บิต)');
            $table->string('client_id', 64)->comment('Passport client ที่สร้าง — อ่านได้เฉพาะ client นี้');
            $table->string('user_ref', 64);
            $table->string('reading_ref', 128);
            $table->string('spread_key', 32);
            $table->string('reason', 32)->comment('customer_said_done | time_expired');
            $table->string('status', 16)->default('pending')->comment('pending | ready | failed');
            $table->longText('payload')->nullable()->comment('JSON ไพ่/ถามตอบ/วันเกิดที่เว็บส่งมา (ใช้ตอนสร้างในคิว)');
            $table->longText('summary')->nullable();
            $table->longText('message')->nullable()->comment('summary ครอบด้วย CelticFinaleMessage');
            $table->string('ai_provider', 64)->nullable();
            $table->string('ai_model', 128)->nullable();
            $table->unsignedInteger('tokens_used')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable()->comment('คิวหยิบไปทำแล้ว — กันสองตัวเรียก AI ซ้ำ');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'user_ref', 'reading_ref'], 'juntra_finales_ref_unique');
            $table->index(['status', 'created_at'], 'juntra_finales_status_idx');
        });
    }

    /**
     * ลบตาราง
     */
    public function down(): void
    {
        Schema::dropIfExists('juntra_finales');
    }
};
