<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ข้อความเดิมในบทเรียน "วิธีจ่ายเงิน" → กติกาใหม่ */
    private const TEXTS = [
        '- **เก็บเงินปลายทาง** จ่ายเงินสดกับไรเดอร์ตอนรับของ (ถ้าออเดอร์นั้นเปิดให้เลือก)' => '- **เงินสดที่ร้าน** เลือกได้เมื่อไปรับของเองที่ร้าน และร้านนั้นเปิดรับเงินสด ของที่ต้องจัดส่งต้องจ่ายก่อนเสมอ ถ้าไปรับไม่ได้ ให้ยกเลิกหรือแจ้งร้านก่อน',
    ];

    /**
     * 🎓 (เจ้าของสั่ง 2027-01-02) จ่ายเงินสดได้เฉพาะมารับเองที่ร้าน — แก้บทเรียนที่ลงเว็บแล้ว · รันซ้ำได้
     */
    public function up(): void
    {
        foreach (['classroom_lessons' => 'content'] as $table => $column) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (self::TEXTS as $old => $new) {
                DB::table($table)->where($column, 'like', '%'.$old.'%')->get(['id', $column])
                    ->each(fn ($row) => DB::table($table)->where('id', $row->id)
                        ->update([$column => str_replace($old, $new, (string) $row->{$column}), 'updated_at' => now()]));
            }
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับระบบปัจจุบัน)
     */
    public function down(): void
    {
        //
    }
};
