<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตาราง juntra_app_links — ลูกค้ากด "อนุญาต" ในแอพ Thaiprompt ให้แอพจันทราเข้าสู่ระบบด้วยบัญชีนี้
     *
     * เก็บแค่ sha256 ของตั๋ว (ตัวตั๋วจริงอยู่ในแอพจันทรา/เว็บจันทราเท่านั้น) + ผู้ใช้ที่อนุญาต
     * เว็บจันทรามารับ (claim) ได้ครั้งเดียว ภายใน 5 นาที
     */
    public function up(): void
    {
        if (Schema::hasTable('juntra_app_links')) {
            return;
        }

        Schema::create('juntra_app_links', function (Blueprint $table) {
            $table->id();
            $table->char('ticket_hash', 64)->unique();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->timestamp('expires_at');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();

            $table->index('expires_at');
        });
    }

    /**
     * ลบตาราง juntra_app_links
     */
    public function down(): void
    {
        Schema::dropIfExists('juntra_app_links');
    }
};
