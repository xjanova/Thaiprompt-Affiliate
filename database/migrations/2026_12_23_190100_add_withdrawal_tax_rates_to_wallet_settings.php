<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ภาษีหัก ณ ที่จ่ายตอนถอนเงิน: แยกอัตราตามที่มาของเงิน และเลิกยอดขั้นต่ำ
     *
     * ใช้ migration (ไม่ใช่แค่ seeder) เพราะ prod ไม่ได้รัน seeder ตอน deploy
     * - อัตราที่มีอยู่แล้วไม่แตะ (แอดมินอาจตั้งเองไปแล้ว)
     * - tax_threshold: ตั้งเป็น 0 และปิดใช้งาน — โค้ดใหม่ไม่อ่านค่านี้แล้ว
     *   แต่ระหว่าง deploy โค้ดเก่าที่ยังทำงานอยู่จะได้ไม่ใช้ยอดขั้นต่ำเดิม
     */
    public function up(): void
    {
        if (! Schema::hasTable('wallet_settings')) {
            return;
        }

        $rates = [
            [
                'key' => 'tax_rate_rider',
                'value' => '1.5',
                'label' => 'ภาษีรายได้ไรเดอร์ (ส่วนที่ไรเดอร์จ่าย)',
                'description' => 'หักจากไรเดอร์ตอนถอน (%) ส่วนที่เหลือจนครบอัตราหลัก แพลตฟอร์มออกให้ — ตั้งได้ไม่เกินอัตราหลัก',
                'sort_order' => 9,
            ],
            [
                'key' => 'tax_rate_shop',
                'value' => '0',
                'label' => 'ภาษียอดขายร้านค้าออนไลน์',
                'description' => 'หักจากยอดขายร้านค้าออนไลน์ตอนถอน (%) — 0 = ไม่หัก เพราะคิดค่า GP และ VAT ตอนขายแล้ว · ตั้งได้ไม่เกินอัตราหลัก',
                'sort_order' => 9,
            ],
            [
                'key' => 'tax_rate_own',
                'value' => '3',
                'label' => 'ภาษีเงินที่เติมเองหรือได้คืน',
                'description' => 'หักจากเงินที่สมาชิกเติมเข้ามาเองหรือได้รับคืนตอนถอน (%) — ตั้งได้ไม่เกินอัตราหลัก',
                'sort_order' => 9,
            ],
        ];

        foreach ($rates as $rate) {
            if (DB::table('wallet_settings')->where('key', $rate['key'])->exists()) {
                continue;
            }

            DB::table('wallet_settings')->insert($rate + [
                'group' => 'tax',
                'type' => 'percentage',
                'is_active' => true,
                'is_public' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('wallet_settings')->where('key', 'tax_threshold')->update([
            'value' => '0',
            'is_active' => false,
            'updated_at' => now(),
        ]);

        // คำอธิบายเดิมไม่บอกว่าเป็นอัตราหลักที่ใช้กับรายได้ทุกแบบที่ไม่มีอัตราแยก
        DB::table('wallet_settings')->where('key', 'tax_percentage')
            ->where('description', 'เปอร์เซ็นต์ภาษีหัก ณ ที่จ่าย (%)')
            ->update([
                'label' => 'ภาษีหัก ณ ที่จ่าย (อัตราหลัก)',
                'description' => 'หักจากเงินที่ถอนทุกครั้ง ไม่มียอดขั้นต่ำ (%) — ใช้กับรายได้ทุกแบบที่ไม่มีอัตราแยกด้านล่าง',
                'updated_at' => now(),
            ]);

        Cache::forget('wallet_settings');
    }

    /**
     * ลบอัตราที่เพิ่มเข้าไป (ไม่คืนยอดขั้นต่ำเดิม)
     */
    public function down(): void
    {
        if (! Schema::hasTable('wallet_settings')) {
            return;
        }

        DB::table('wallet_settings')->whereIn('key', ['tax_rate_rider', 'tax_rate_shop', 'tax_rate_own'])->delete();
        Cache::forget('wallet_settings');
    }
};
