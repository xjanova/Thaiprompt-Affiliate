<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🧾 บันทึก PV ต่อชิ้น ณ เวลาสั่งซื้อ (2026-12-18)
 *
 * order_items.pv_per_unit : PV ต่อชิ้นที่ PricingEngine::itemSnapshot() คิดได้ตอนสร้างออเดอร์
 *   - null  = ออเดอร์เก่า/ออเดอร์ที่ไม่ได้สร้างผ่าน itemSnapshot → ตอนแบ่งเงินใช้ค่า GP/PV ปัจจุบันเหมือนเดิม
 *   - มีค่า = ออเดอร์ที่บันทึก snapshot ครบ → ตอนแบ่งเงินใช้ commission_rate (GP) และ pv_per_unit ของบรรทัดนี้
 *             ร้านเปลี่ยนแพ็กเกจ / แอดมินแก้ GP / แก้ PV ภายหลัง ไม่กระทบออเดอร์ที่สั่งไปแล้ว
 *
 * คอลัมน์ nullable ไม่มี default → ไม่แตะข้อมูลเดิม ไม่ต้อง backfill
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $this->safeAddColumn($table, 'order_items', 'pv_per_unit', fn ($t) => $t->decimal('pv_per_unit', 10, 2)->nullable());
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('order_items', ['pv_per_unit']);
    }
};
