<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ข้อความที่ 2027_01_02_120000 เขียนไว้ → กติกาใหม่ */
    private const TEXTS = [
        'มีค่าธรรมเนียมเท่าการถอนเงินสด' => 'มีค่าธรรมเนียมทุกครั้งที่ย้าย ไม่ว่ายอดเท่าใด',
        'เสียค่าธรรมเนียมอัตราเดียวกับการถอน' => 'เสียค่าธรรมเนียมทุกครั้งที่ย้าย',
    ];

    /**
     * 🎓 (เจ้าของสั่ง 2027-01-02) ค่าย้ายเงินเข้ากระเป๋าส่วนตัวคิดทุกครั้ง ไม่มียอดฟรี — แก้บทเรียนและเฉลยที่ลงเว็บแล้ว · รันซ้ำได้
     */
    public function up(): void
    {
        foreach (['classroom_lessons' => 'content', 'classroom_questions' => 'explanation'] as $table => $column) {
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
