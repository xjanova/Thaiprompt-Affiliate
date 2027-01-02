<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 💵 ร้านเปิดรับเงินสดเมื่อลูกค้ามารับเองที่ร้าน (เจ้าของสั่ง 2027-01-02)
 *
 * ปิดไว้ก่อนทุกร้าน — ร้านต้องเปิดเองหลังเห็นคำเตือนว่าลูกค้าอาจไม่มารับของ
 * ไม่ใช้ enable_cod เดิม เพราะค่านั้นตั้งไว้ก่อนมีคำเตือนนี้
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        foreach (['vendor_stores', 'fresh_market_sellers'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $this->safeAddColumn($table, $name, 'pickup_cash_enabled', fn ($t) => $t->boolean('pickup_cash_enabled')->default(false));
            });
        }
    }

    public function down(): void
    {
        $this->safeDropColumn('vendor_stores', ['pickup_cash_enabled']);
        $this->safeDropColumn('fresh_market_sellers', ['pickup_cash_enabled']);
    }
};
