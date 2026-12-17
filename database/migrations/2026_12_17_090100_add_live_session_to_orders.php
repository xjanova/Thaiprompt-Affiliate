<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ผูกออเดอร์กับไลฟ์ที่สินค้าถูกขาย — ใช้นับยอดขายต่อไลฟ์ และคืนโควตาราคาไลฟ์เมื่อยกเลิก
     *
     * ไม่ใส่ foreign key: ลบไลฟ์แล้วออเดอร์ต้องอยู่ต่อ และตาราง orders มีขนาดใหญ่
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'live_session_id')) {
                $table->unsignedBigInteger('live_session_id')->nullable();
                $table->index('live_session_id', 'orders_live_session_idx');
            }
        });

        Schema::table('order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('order_items', 'live_session_product_id')) {
                $table->unsignedBigInteger('live_session_product_id')->nullable();
                $table->index('live_session_product_id', 'order_items_live_product_idx');
            }
        });
    }

    /**
     * ลบคอลัมน์ที่เพิ่ม
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            if (Schema::hasColumn('order_items', 'live_session_product_id')) {
                $table->dropIndex('order_items_live_product_idx');
                $table->dropColumn('live_session_product_id');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'live_session_id')) {
                $table->dropIndex('orders_live_session_idx');
                $table->dropColumn('live_session_id');
            }
        });
    }
};
