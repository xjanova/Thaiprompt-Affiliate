<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เก็บชื่อแบรนด์ที่ยังตกค้างในฐานข้อมูลเป็น "ไทยพร้อมท์" (ท์ เกิน) ให้เป็น "ไทยพร้อม"
 *
 * migration รอบก่อน (2026_12_24_200000) ไม่มีตัวสะกดนี้ และไม่ได้กวาดสองตารางนี้
 * text_hash ของคลิปเสียงคงเดิม — "ท์" เป็นตัวการันต์ ไฟล์เสียงเดิมจึงยังอ่านตรงกับข้อความ
 */
return new class extends Migration
{
    private const OLD_NAME = 'ไทยพร้อมท์';

    private const NEW_NAME = 'ไทยพร้อม';

    private const COLUMNS = [
        'fortune_response_templates' => 'body',
        'fortune_character_voice_clips' => 'text',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->where($column, 'like', '%'.self::OLD_NAME.'%')
                ->update([$column => DB::raw(sprintf(
                    'REPLACE(`%s`, %s, %s)',
                    $column,
                    DB::getPdo()->quote(self::OLD_NAME),
                    DB::getPdo()->quote(self::NEW_NAME)
                ))]);
        }
    }

    public function down(): void
    {
        // ไม่ย้อนกลับ — หลังแทนที่แล้วแยกไม่ได้ว่าแถวไหนเคยสะกดแบบเดิม
    }
};
