<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🏪 รับสินค้าที่ร้าน (2026-12-17)
 *
 * ผู้ซื้อเลือก "รับที่ร้าน" ตอนสั่ง (orders.delivery_method = 'pickup') → ไม่มีค่าส่ง ไม่ต้องใช้ที่อยู่
 * ร้านเตรียมของ → กด "พร้อมให้รับ" → ผู้ซื้อมาที่ร้าน ยื่น QR/รหัส 6 หลักในแอป → ร้านสแกน/กรอก = ส่งมอบสำเร็จ
 * → ออเดอร์จบ ปล่อยเงินร้านทันที (ไม่ต้องพักเงิน เพราะผู้ซื้อยืนยันตัวที่ร้านแล้ว)
 *
 * vendor_stores.store_pickup_enabled : ร้านเปิดให้ลูกค้ามารับเองที่ร้าน (ต้องตั้งที่อยู่/พิกัดจุดรับของก่อน)
 * orders.pickup_code                 : รหัส 6 หลักของผู้ซื้อ (เห็นเฉพาะผู้ซื้อ — ห้ามส่งให้ร้านทาง API)
 * orders.pickup_code_attempts        : ร้านกรอกรหัสผิดติดกันกี่ครั้ง
 * orders.pickup_code_locked_until    : ผิดครบ 5 ครั้ง → ล็อกถึงเวลานี้
 * orders.pickup_ready_at             : ร้านกด "พร้อมให้รับ"
 * orders.store_picked_up_at          : ผู้ซื้อรับของที่ร้านแล้ว (ร้านยืนยันรหัสถูก)
 *
 * ⚠️ ใช้ dateTime ไม่ใช้ timestamp — MariaDB บน prod เติม ON UPDATE ให้ timestamp คอลัมน์แรกเอง
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('vendor_stores', function (Blueprint $table) {
            $this->safeAddColumn($table, 'vendor_stores', 'store_pickup_enabled', fn ($t) => $t->boolean('store_pickup_enabled')->default(false));
        });

        Schema::table('orders', function (Blueprint $table) {
            $this->safeAddColumn($table, 'orders', 'pickup_code', fn ($t) => $t->string('pickup_code', 10)->nullable());
            $this->safeAddColumn($table, 'orders', 'pickup_code_attempts', fn ($t) => $t->unsignedTinyInteger('pickup_code_attempts')->default(0));
            $this->safeAddColumn($table, 'orders', 'pickup_code_locked_until', fn ($t) => $t->dateTime('pickup_code_locked_until')->nullable());
            $this->safeAddColumn($table, 'orders', 'pickup_ready_at', fn ($t) => $t->dateTime('pickup_ready_at')->nullable());
            $this->safeAddColumn($table, 'orders', 'store_picked_up_at', fn ($t) => $t->dateTime('store_picked_up_at')->nullable());
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('orders', [
            'pickup_code',
            'pickup_code_attempts',
            'pickup_code_locked_until',
            'pickup_ready_at',
            'store_picked_up_at',
        ]);
        $this->safeDropColumn('vendor_stores', ['store_pickup_enabled']);
    }
};
