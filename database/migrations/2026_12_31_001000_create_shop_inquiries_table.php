<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตารางสายสอบถามร้าน (ลูกค้า 1 คน + ร้าน 1 ร้าน = 1 แถว ใช้ซ้ำทุกครั้งที่โทร)
     *
     * ตัวสายเก็บใน order_calls เหมือนสายของออเดอร์ (order_conversations.order_type = 'inquiry', order_id = id ของแถวนี้)
     */
    public function up(): void
    {
        if (Schema::hasTable('shop_inquiries')) {
            return;
        }

        Schema::create('shop_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('shop_type', 20); // fresh-market = ตลาดไทยพร้อม · store = ร้าน e-commerce
            $table->unsignedBigInteger('shop_id');
            $table->foreignId('buyer_user_id')->constrained('users')->onDelete('cascade');
            $table->timestamp('last_called_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_type', 'shop_id', 'buyer_user_id'], 'shop_inquiry_unique');
        });
    }

    /**
     * ลบตารางสายสอบถามร้าน
     */
    public function down(): void
    {
        Schema::dropIfExists('shop_inquiries');
    }
};
