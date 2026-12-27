<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** สินค้าตัวอย่างของร้านทางการที่ seeder เคยใส่ไว้ (ไม่มีของขายจริง) */
    private const OFFICIAL_DEMO_SKUS = [
        'OFFICIAL-IP15PM-256', 'OFFICIAL-MBA-M3-15', 'OFFICIAL-AW9-45', 'OFFICIAL-APP-2GEN',
        'OFFICIAL-COURSE-AFF', 'OFFICIAL-COURSE-DM', 'OFFICIAL-LIC-PRO-1Y', 'OFFICIAL-AIBOT-PREMIUM',
        'OFFICIAL-HEALTH-VIT', 'OFFICIAL-HEALTH-BP',
    ];

    /**
     * ปิดขายสินค้าตัวอย่างที่ไม่มีของจริง — ปิดอย่างเดียว ไม่ลบแถว เพราะออเดอร์เก่ายังอ้างถึง
     */
    public function up(): void
    {
        if (! Schema::hasTable('products') || ! Schema::hasTable('users')) {
            return;
        }

        $hide = ['is_active' => false, 'is_featured' => false, 'updated_at' => now()];

        DB::table('products')->whereIn('sku', self::OFFICIAL_DEMO_SKUS)->update($hide);

        // สินค้าตัวอย่างจาก ProductSeeder: ของบัญชี superadmin ที่ถูกใส่พร้อมกันตอนติดตั้งระบบ (2025-12-03 14:23)
        $superAdminId = DB::table('users')->where('email', 'superadmin@thaiprompt.com')->value('id');
        if ($superAdminId !== null) {
            DB::table('products')
                ->where('seller_id', $superAdminId)
                ->where('sku', 'like', 'PRD-%')
                ->whereBetween('created_at', ['2025-12-03 14:20:00', '2025-12-03 14:30:00'])
                ->update($hide);
        }

        // สินค้าทดลองที่ไม่มีเจ้าของร้าน (สบู่น้ำนมไทยพร้อม 10 บาท)
        DB::table('products')->whereNull('seller_id')->where('sku', 'sdfdf33')->update($hide);
    }

    /**
     * ไม่เปิดขายกลับ — เป็นสินค้าที่ไม่มีของจริง (เปิดเองรายชิ้นได้จากหลังบ้าน)
     */
    public function down(): void
    {
        //
    }
};
