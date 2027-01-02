<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🎙️ บันทึกเสียงสายโทรในระบบ (เจ้าของ 2027-01-01) — หลักฐานกันโกง เก็บที่ R2 ไม่เกิน 7 วัน
 *
 * - order_calls.recording_notice   : สายนี้ขึ้นป้าย "บันทึกเสียง" ให้ทั้งสองฝั่งแล้ว (ไม่ขึ้นป้าย = เซิร์ฟเวอร์ไม่รับเสียง)
 * - order_call_recordings          : ไฟล์เสียง (ฝั่งละไฟล์ — ฝั่งหนึ่งหลุดหรือไม่ส่ง ยังมีของอีกฝั่ง)
 * - order_call_recording_listens   : ใครเปิดฟังเมื่อไร
 *
 * ไม่ผูก foreign key แบบลบตาม: แถวหายก่อนไฟล์ = ไฟล์ค้างบน R2 โดยไม่มีใครรู้ว่าต้องลบ
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_calls', function (Blueprint $table) {
            if (! Schema::hasColumn('order_calls', 'recording_notice')) {
                $table->boolean('recording_notice')->default(false);
            }
        });

        if (! Schema::hasTable('order_call_recordings')) {
            Schema::create('order_call_recordings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('call_id')->index('ocr_call_idx');
                $table->unsignedBigInteger('user_id');
                $table->string('nonce', 40)->unique('ocr_nonce_unique');
                $table->string('status', 16)->default('recording');
                $table->string('extension', 8);
                $table->string('mime', 40);
                $table->string('path', 191)->nullable();
                $table->unsignedInteger('next_seq')->default(0);
                $table->unsignedInteger('bytes')->default(0);
                $table->timestamp('finished_at')->nullable();
                $table->timestamp('stored_at')->nullable();
                $table->timestamp('deleted_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at'], 'ocr_status_created_idx');
            });
        }

        if (! Schema::hasTable('order_call_recording_listens')) {
            Schema::create('order_call_recording_listens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('recording_id')->index('ocrl_recording_idx');
                $table->unsignedBigInteger('user_id');
                $table->string('ip', 45)->nullable();
                $table->timestamp('listened_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_call_recording_listens');
        Schema::dropIfExists('order_call_recordings');
        Schema::table('order_calls', function (Blueprint $table) {
            if (Schema::hasColumn('order_calls', 'recording_notice')) {
                $table->dropColumn('recording_notice');
            }
        });
    }
};
