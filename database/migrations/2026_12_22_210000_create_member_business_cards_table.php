<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตาราง member_business_cards — บัตรแนะนำตัวอิเล็กทรอนิกส์ของสมาชิก (คนละหนึ่งใบ)
     *
     * เก็บเฉพาะแบบบัตรและค่าที่เลือกเปิดเผย · ชื่อ เบอร์ อีเมล จังหวัด อ่านสดจากโปรไฟล์ทุกครั้ง ไม่ทำสำเนา
     */
    public function up(): void
    {
        if (Schema::hasTable('member_business_cards')) {
            return;
        }

        Schema::create('member_business_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique('mbc_user_unique')->constrained('users')->onDelete('cascade');
            $table->string('token', 32)->unique('mbc_token_unique'); // รหัสสุ่มในลิงก์แชร์ เดาไล่เลขไม่ได้
            $table->string('design', 30);
            $table->string('title', 60)->nullable();
            $table->string('line_id', 40)->nullable();
            $table->json('visible');
            $table->json('layout')->nullable(); // ตำแหน่ง/ขนาดรูป การครอป และข้อความเพิ่มเติมที่ลากวางเอง
            $table->string('photo_path', 120)->nullable(); // รูปที่อัปโหลดเฉพาะบัตร (ว่าง = ใช้รูปโปรไฟล์)
            $table->boolean('is_shared')->default(false);
            $table->string('preview_hash', 64)->nullable(); // รูปพรีวิวลิงก์ตรงกับข้อมูลชุดไหน
            $table->timestamps();
        });
    }

    /**
     * ลบตาราง member_business_cards
     */
    public function down(): void
    {
        Schema::dropIfExists('member_business_cards');
    }
};
