<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตาราง zone_manager_appointments — หนังสือแต่งตั้งผู้จัดการเขต (เจ้าของสั่ง 2026-12-18)
     *
     * CEO (gp_split.ceo_user_id) หรือซูเปอร์แอดมินออกหนังสือแต่งตั้งให้คีย์แมนที่ลงทะเบียนผู้จัดการเขตแล้ว
     * เก็บ "ภาพถ่าย" ข้อมูล ณ วันออก (ชื่อ เขตรับผิดชอบ ขอบเขตงาน ผู้ลงนาม) ไว้ในแถวนี้
     * เพื่อให้เอกสารที่พิมพ์ออกไปแล้วกับใบประกาศออนไลน์ตรงกันเสมอ แม้ภายหลังจะจอง/ปล่อยอำเภอเพิ่ม
     */
    public function up(): void
    {
        if (Schema::hasTable('zone_manager_appointments')) {
            return;
        }

        Schema::create('zone_manager_appointments', function (Blueprint $table) {
            $table->id();
            // ผู้ได้รับแต่งตั้ง
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // เลขที่หนังสือ เช่น ZM-2569/0001 (ปี พ.ศ. + ลำดับในปี)
            $table->string('appointment_no', 20)->unique();
            // รหัสตรวจสอบสำหรับลิงก์ใบประกาศออนไลน์ (สุ่ม ไม่เรียงลำดับ เดาไม่ได้)
            $table->string('verify_code', 24)->unique();
            $table->string('appointee_name', 150);
            $table->string('position_title', 100);
            // เขตรับผิดชอบ ณ วันออก: [{pro_code, province, amphoes: [..]}]
            $table->json('territory');
            $table->unsignedInteger('amphoe_count')->default(0);
            // ขอบเขตความรับผิดชอบ: รายการข้อความ
            $table->json('responsibilities');
            $table->date('effective_date');
            $table->date('end_date')->nullable();
            // ผู้ออกหนังสือ (คนที่กดออก) และผู้ลงนามที่พิมพ์บนเอกสาร
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signer_name', 150);
            $table->string('signer_title', 150);
            // ลายเซ็น ณ วันออก (disk local ไม่เปิดสาธารณะ) — เปลี่ยนลายเซ็นภายหลังไม่กระทบใบที่ออกไปแล้ว
            $table->string('signature_path', 255)->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 255)->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'zma_user_status_idx');
        });
    }

    /**
     * ลบตาราง zone_manager_appointments
     */
    public function down(): void
    {
        Schema::dropIfExists('zone_manager_appointments');
    }
};
