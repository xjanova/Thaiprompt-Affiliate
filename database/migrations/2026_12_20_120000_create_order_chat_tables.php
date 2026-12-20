<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (2026-12-20)
 *
 * - order_conversations          : ห้องแชท 1 ห้องต่อออเดอร์ (order_type + order_id) — ผู้ร่วมห้องคำนวณสดจากออเดอร์ + งานไรเดอร์
 * - order_conversation_messages  : ข้อความ (ข้อความ/รูป/เสียง/หมุด/ตอบเร็ว/บันทึกการโทร/ระบบ)
 * - order_conversation_reads     : ตัวชี้ "อ่านถึงข้อความไหน" ต่อผู้ใช้ (ป้ายยังไม่อ่าน + อ่านแล้ว)
 * - order_calls                  : สายโทร WebRTC (เก็บ SDP ไว้ส่งต่อเท่านั้น ไม่บันทึกเสียง)
 * - order_call_candidates        : ICE candidate ที่แลกกันระหว่างเรียกสาย
 *
 * ชื่อ order_messages ถูกใช้แล้วโดยแชทผู้ซื้อ↔ร้านแบบเดิม (OrderMessage) — ตารางชุดนี้จึงขึ้นต้น order_conversation_*
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_conversations')) {
            Schema::create('order_conversations', function (Blueprint $table) {
                $table->id();
                $table->string('order_type', 20); // shop | fresh-market
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('last_message_id')->nullable();
                $table->timestamp('last_message_at')->nullable();
                $table->unsignedInteger('message_count')->default(0);
                $table->timestamps();

                $table->unique(['order_type', 'order_id'], 'order_conv_order_unique');
            });
        }

        if (! Schema::hasTable('order_conversation_messages')) {
            Schema::create('order_conversation_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('order_conversations')->cascadeOnDelete();
                $table->unsignedBigInteger('sender_user_id')->nullable(); // null = ระบบ
                $table->string('sender_role', 10); // buyer | store | rider | system
                $table->string('type', 12); // text | image | voice | location | quick | call | system
                $table->text('body')->nullable();
                $table->string('media_disk', 10)->nullable(); // r2 | local
                $table->string('media_path', 255)->nullable();
                $table->string('media_mime', 60)->nullable();
                $table->unsignedInteger('media_size')->nullable();
                $table->unsignedInteger('media_duration_ms')->nullable();
                $table->timestamp('media_deleted_at')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->json('meta')->nullable();
                $table->string('client_uuid', 64)->nullable();
                $table->timestamp('hidden_at')->nullable(); // แอดมินซ่อน (ยังเก็บไว้เป็นหลักฐาน)
                $table->timestamps();

                $table->index(['conversation_id', 'id'], 'order_conv_msg_conv_idx');
                $table->unique(['conversation_id', 'sender_user_id', 'client_uuid'], 'order_conv_msg_client_unique');
                $table->index(['media_path', 'created_at'], 'order_conv_msg_media_idx');
            });
        }

        if (! Schema::hasTable('order_conversation_reads')) {
            Schema::create('order_conversation_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('order_conversations')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('last_read_message_id')->default(0);
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->unique(['conversation_id', 'user_id'], 'order_conv_read_unique');
            });
        }

        if (! Schema::hasTable('order_calls')) {
            Schema::create('order_calls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('order_conversations')->cascadeOnDelete();
                $table->foreignId('caller_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('caller_role', 10);
                $table->foreignId('callee_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('callee_role', 10);
                // ringing → accepted → ended · ringing → declined | cancelled | missed · ใดๆ → failed
                $table->string('status', 12)->default('ringing');
                $table->longText('offer_sdp')->nullable();
                $table->longText('answer_sdp')->nullable();
                $table->timestamp('ring_expires_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->string('end_reason', 30)->nullable();
                $table->unsignedInteger('duration_seconds')->default(0);
                $table->unsignedBigInteger('ended_by_user_id')->nullable();
                $table->timestamp('caller_seen_at')->nullable();
                $table->timestamp('callee_seen_at')->nullable();
                $table->unsignedBigInteger('log_message_id')->nullable();
                $table->timestamps();

                $table->index(['conversation_id', 'status'], 'order_calls_conv_status_idx');
                $table->index(['callee_user_id', 'status'], 'order_calls_callee_status_idx');
                $table->index(['caller_user_id', 'status'], 'order_calls_caller_status_idx');
            });
        }

        if (! Schema::hasTable('order_call_candidates')) {
            Schema::create('order_call_candidates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('call_id')->constrained('order_calls')->cascadeOnDelete();
                $table->unsignedBigInteger('from_user_id');
                $table->text('candidate');
                $table->timestamp('created_at')->nullable();

                $table->index(['call_id', 'id'], 'order_call_cand_call_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_call_candidates');
        Schema::dropIfExists('order_calls');
        Schema::dropIfExists('order_conversation_reads');
        Schema::dropIfExists('order_conversation_messages');
        Schema::dropIfExists('order_conversations');
    }
};
