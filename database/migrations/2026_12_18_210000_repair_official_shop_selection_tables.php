<?php

use Illuminate\Database\Migrations\Migration;

/**
 * ซ่อมตาราง Official Shop ที่ไม่ถูกสร้างบนเซิร์ฟเวอร์บางตัว (2026-12-18)
 *
 * migration 2025_12_20_100001 ล้มที่ official_shop_warnings.deadline_at (timestamp NOT NULL ไม่มีค่าเริ่มต้น
 * บน MySQL ที่ปิด explicit_defaults_for_timestamp) แต่ถูกบันทึกว่ารันแล้ว → official_shop_warnings,
 * new_product_promotions, best_seller_monthly, store_promotion_cooldowns ไม่มีบน prod
 * หน้า seller/marketing (หน้าหลัก / เลือกสินค้าโปรโมท / คำเตือน) จึง 500
 *
 * แก้ชนิดคอลัมน์ในไฟล์เดิมแล้ว ไฟล์นี้แค่เรียก up() เดิมซ้ำ — ทุกตารางเช็ค Schema::hasTable ก่อนสร้าง
 * และทุกคอลัมน์ใน products เช็ค hasColumn ก่อนเพิ่ม จึงสร้างเฉพาะที่ขาด ไม่แตะของที่มีอยู่
 */
return new class extends Migration
{
    /**
     * สร้างตาราง Official Shop ที่ยังขาด
     */
    public function up(): void
    {
        (require __DIR__.'/2025_12_20_100001_create_official_shop_selection_tables.php')->up();
    }

    /**
     * ไม่ลบอะไร — ตารางเป็นของ migration เดิม (rollback ของไฟล์นั้นเป็นคนลบ)
     */
    public function down(): void
    {
        //
    }
};
