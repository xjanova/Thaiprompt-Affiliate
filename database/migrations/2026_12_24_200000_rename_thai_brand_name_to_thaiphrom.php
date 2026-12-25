<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เปลี่ยนชื่อแบรนด์ภาษาไทยในข้อมูลที่เก็บในฐานข้อมูลให้เป็น "ไทยพร้อม" (เจ้าของสั่ง 2026-12-24)
 *
 * แก้เฉพาะคอลัมน์ที่เป็นข้อความของระบบ — ข้อความที่ลูกค้าพิมพ์เอง (คอมเมนต์ แชต) ไม่แตะ
 */
return new class extends Migration
{
    /** การสะกดเดิม — ตัวที่ยาวกว่าต้องมาก่อน ไม่อย่างนั้นจะเหลือ "ท์" ค้าง */
    private const OLD_NAMES = ['ไทยพร๊อมท์', 'ไทยพร็อมท์', 'ไทยพรอมท์', 'ไทยพร๊อม'];

    private const NEW_NAME = 'ไทยพร้อม';

    private const COLUMNS = [
        'settings' => ['value'],
        'pages' => ['content'],
        'products' => ['name'],
        'order_items' => ['product_name'],
        'accounting_companies' => ['name'],
        'accounting_bank_accounts' => ['account_name'],
        'ai_bot_profiles' => ['system_prompt'],
        'app_releases' => ['release_notes_md'],
        'fresh_market_settings' => ['brand_name', 'welcome_message', 'ai_system_prompt'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                foreach (self::OLD_NAMES as $old) {
                    DB::table($table)
                        ->where($column, 'like', '%'.$old.'%')
                        ->update([$column => DB::raw(sprintf(
                            'REPLACE(`%s`, %s, %s)',
                            $column,
                            DB::getPdo()->quote($old),
                            DB::getPdo()->quote(self::NEW_NAME)
                        ))]);
                }
            }
        }

        // ค่าเริ่มต้นของคอลัมน์ยังเป็นชื่อเดิมบนฐานข้อมูลที่สร้างไปแล้ว
        if (Schema::hasColumn('fresh_market_settings', 'brand_name')) {
            Schema::table('fresh_market_settings', function (Blueprint $table) {
                $table->string('brand_name')->default('ตลาดสด'.self::NEW_NAME)->change();
            });
        }
    }

    public function down(): void
    {
        // ไม่ย้อนกลับ — หลังแทนที่แล้วแยกไม่ได้ว่าแถวไหนเคยสะกดแบบเดิม
    }
};
