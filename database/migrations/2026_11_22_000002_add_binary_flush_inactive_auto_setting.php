<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เพิ่มค่าตั้ง binary_flush_inactive_auto (ปิดเป็นค่าเริ่มต้น) — สวิตช์ของงานตั้งเวลา mlm:binary-flush-inactive
     *
     * ⚠️ เพิ่มแถวเฉพาะเมื่อยังไม่มีเท่านั้น ไม่เขียนทับค่าที่แอดมินตั้งไว้ · ค่า 0 = scheduler ไม่รันคำสั่งนี้
     */
    public function up(): void
    {
        if (! Schema::hasTable('mlm_global_settings')) {
            return;
        }

        // ฐานใหม่ (ตารางว่าง) → ให้ MlmGlobalSettingsSeeder ใส่พร้อมค่าตั้งอื่น (ดู 2026_11_03_120000)
        if (! DB::table('mlm_global_settings')->exists()) {
            return;
        }

        if (DB::table('mlm_global_settings')->where('key', 'binary_flush_inactive_auto')->exists()) {
            return;
        }

        $row = [
            'key' => 'binary_flush_inactive_auto',
            'value' => '0',
            'type' => 'boolean',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $optional = [
            'input_type' => 'toggle',
            'group' => 'flush',
            'description' => 'Daily auto flush of binary leg PV for inactive members (irreversible)',
            'description_th' => 'ล้าง PV ขา binary ของสมาชิกที่ไม่รักษายอดอัตโนมัติทุกวัน 03:30 (ย้อนไม่ได้)',
            'sort_order' => 41,
            'is_editable' => 1,
            'is_visible' => 1,
        ];
        foreach ($optional as $column => $value) {
            if (Schema::hasColumn('mlm_global_settings', $column)) {
                $row[$column] = $value;
            }
        }

        DB::table('mlm_global_settings')->insert($row);
    }

    /**
     * ไม่ลบแถวตอน rollback — ค่าตั้งอาจถูกแอดมินเปิดไว้แล้ว
     */
    public function down(): void
    {
        // ตั้งใจไม่ทำอะไร (ไม่ทำลายข้อมูล)
    }
};
