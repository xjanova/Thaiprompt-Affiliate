<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ⏰ ข้อความเตือนผู้จัดการเขตที่ส่งไปแล้ว — กันส่งซ้ำ แม้สมาชิกลบแจ้งเตือนทิ้ง
     */
    public function up(): void
    {
        if (Schema::hasTable('zone_manager_reminders')) {
            return;
        }

        Schema::create('zone_manager_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reminder_key', 40);
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'reminder_key'], 'zone_reminder_once_unique');
        });
    }

    /**
     * ลบตาราง
     */
    public function down(): void
    {
        Schema::dropIfExists('zone_manager_reminders');
    }
};
