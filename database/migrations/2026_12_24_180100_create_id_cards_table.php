<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตาราง id_cards — รหัสสุ่มใน QR ของบัตรสมาชิก/บัตรไรเดอร์ (คนละหนึ่งใบต่อประเภท)
     *
     * เก็บเฉพาะรหัส · ชื่อ รูป ระดับ และสถานะ อ่านสดทุกครั้งที่สแกน · ออกรหัสใหม่ = บัตรใบเดิมใช้ไม่ได้ทันที
     */
    public function up(): void
    {
        if (Schema::hasTable('id_cards')) {
            return;
        }

        Schema::create('id_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('type', 20); // member | rider
            $table->string('token', 32)->unique('id_cards_token_unique');
            $table->timestamps();
            $table->unique(['user_id', 'type'], 'id_cards_user_type_unique');
        });
    }

    /**
     * ลบตาราง id_cards
     */
    public function down(): void
    {
        Schema::dropIfExists('id_cards');
    }
};
