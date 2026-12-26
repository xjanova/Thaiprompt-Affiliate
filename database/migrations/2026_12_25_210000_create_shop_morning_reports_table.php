<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * รายงานเช้าของร้าน: เปิด/ปิดต่อเจ้าของร้าน และวันที่ส่งล่าสุด (กันส่งซ้ำในวันเดียวกัน)
     */
    public function up(): void
    {
        if (Schema::hasTable('shop_morning_reports')) {
            return;
        }

        Schema::create('shop_morning_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique('shop_morning_user_unique')->constrained('users')->onDelete('cascade');
            $table->boolean('enabled')->default(true)->comment('เจ้าของร้านปิดเองได้ที่แดชบอร์ดร้าน');
            $table->date('last_sent_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_morning_reports');
    }
};
