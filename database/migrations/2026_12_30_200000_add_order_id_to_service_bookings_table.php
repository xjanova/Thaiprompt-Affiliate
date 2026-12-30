<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 📦 ส่งของด่วน (เจ้าของสั่ง 2026-12-30): งาน "เรียกคนส่งของ" ที่ผู้ซื้อเรียกจากหน้าคำสั่งซื้อ ผูกกับออเดอร์นั้น
 *
 * ไม่ตั้ง foreign key: ออเดอร์เป็น soft delete และการจองต้องอยู่ต่อเป็นหลักฐานค่าธรรมเนียม
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            $this->safeAddColumn($table, 'service_bookings', 'order_id', function ($table) {
                $table->unsignedBigInteger('order_id')->nullable()->after('user_id');
            });
        });

        $this->safeAddIndex('service_bookings', ['order_id', 'status'], 'svc_bookings_order_status_idx');
    }

    public function down(): void
    {
        $this->safeDropIndex('service_bookings', 'svc_bookings_order_status_idx');
        $this->safeDropColumn('service_bookings', 'order_id');
    }
};
