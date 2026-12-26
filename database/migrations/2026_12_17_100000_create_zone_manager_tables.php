<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตารางของ "แผนที่เขตผู้จัดการสายงาน" (เจ้าของสั่ง 2026-12-17)
     *
     * ผู้จัดการเขตคลิกเลือกอำเภอบนแผนที่ประเทศไทยแล้วจองไว้ดูแล ลงชื่อ/รูปตัวเอง ปักหมุดออฟฟิศจาก Google Maps
     * และแชทหากันเพื่อขอแบ่งพื้นที่ — 1 อำเภอมีเจ้าของได้คนเดียว (unique amp_code กันจองชนกัน)
     */
    public function up(): void
    {
        // โปรไฟล์ผู้จัดการเขต (ชื่อที่แสดง รูป สีประจำตัว หมุดออฟฟิศ)
        if (! Schema::hasTable('zone_manager_profiles')) {
            Schema::create('zone_manager_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('display_name', 80);
                $table->string('photo_path', 255)->nullable();
                $table->string('color', 7)->nullable();
                $table->string('office_name', 120)->nullable();
                $table->string('office_address', 255)->nullable();
                $table->string('office_hours', 120)->nullable();
                $table->decimal('office_lat', 10, 7)->nullable();
                $table->decimal('office_lng', 10, 7)->nullable();
                $table->timestamps();
            });
        }

        // อำเภอที่ถูกจอง — รหัสอำเภอ 4 หลักตามกรมการปกครอง (เช่น 4001 = เมืองขอนแก่น)
        if (! Schema::hasTable('zone_claims')) {
            Schema::create('zone_claims', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('amp_code', 6)->unique();
                $table->string('pro_code', 2)->index();
                $table->timestamps();

                $table->index(['user_id', 'pro_code'], 'zone_claims_user_pro_idx');
            });
        }

        // ข้อความแชทระหว่างผู้จัดการเขต (ฝากขอพื้นที่ ฯลฯ)
        if (! Schema::hasTable('zone_messages')) {
            Schema::create('zone_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
                $table->string('body', 1000);
                // อำเภอที่คุยถึง (ถ้ากดแชทจากการ์ดอำเภอ)
                $table->string('amp_code', 6)->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['recipient_id', 'read_at'], 'zone_msg_recipient_read_idx');
                $table->index(['sender_id', 'recipient_id', 'id'], 'zone_msg_pair_idx');
            });
        }
    }

    /**
     * ลบตารางของแผนที่เขตผู้จัดการสายงาน
     */
    public function down(): void
    {
        Schema::dropIfExists('zone_messages');
        Schema::dropIfExists('zone_claims');
        Schema::dropIfExists('zone_manager_profiles');
    }
};
