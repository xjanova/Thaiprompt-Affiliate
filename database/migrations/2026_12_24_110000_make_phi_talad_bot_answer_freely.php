<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * พี่ตลาดใน LINE (เจ้าของสั่ง 2026-12-24): ตอบเป็นผู้ชาย และตอบได้ทุกเรื่องของธุรกิจ
 *
 * 1. เปิดให้ตอบข้อความที่ลูกค้าพิมพ์เองทันที (เดิมปิด = ถามอะไรก็ได้เมนูเดิมกลับมา) — แอดมินปิดได้ในหน้าตั้งค่าตลาดสด
 * 2. ข้อความต้อนรับที่เก็บไว้เป็นเสียงผู้หญิง → ครับ (ตอนส่งมีด่านแปลงซ้ำอีกชั้นอยู่แล้ว)
 */
return new class extends Migration
{
    private const TEXT_COLUMNS = ['welcome_message', 'greeting_message_template', 'ai_off_topic_message'];

    public function up(): void
    {
        if (! Schema::hasTable('fresh_market_settings')) {
            return;
        }

        foreach (DB::table('fresh_market_settings')->get() as $row) {
            $changes = [];

            if (property_exists($row, 'ai_enabled_in_idle') && ! $row->ai_enabled_in_idle) {
                $changes['ai_enabled_in_idle'] = true;
            }

            foreach (self::TEXT_COLUMNS as $column) {
                $old = (string) ($row->{$column} ?? '');
                $new = strtr($old, ['นะคะ' => 'นะครับ', 'ไหมคะ' => 'ไหมครับ', 'ค่ะ' => 'ครับ', 'ดิฉัน' => 'ผม']);
                if ($new !== $old) {
                    $changes[$column] = $new;
                }
            }

            if ($changes !== []) {
                DB::table('fresh_market_settings')->where('id', $row->id)->update($changes);
            }
        }
    }

    public function down(): void
    {
        // ไม่ย้อน: ไม่รู้ค่าที่แอดมินตั้งเองหลังจากนี้ ปิดได้ที่หน้าตั้งค่าตลาดสด
    }
};
