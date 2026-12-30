<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ขยาย tarot_celtic_position_meanings.emotional_tone จาก enum เป็นข้อความ
 *
 * ไฟล์คำทำนายใน database/data/tarot/celtic-cross เขียนโทนเป็นข้อความอิสระ
 * (เช่น challenging, transformative, "หวังและกลัว") ซึ่ง enum 4 ค่าเดิมรับไม่ได้
 * ทำให้ db:seed หยุดที่ไพ่ The Devil ด้วย "Data truncated for column 'emotional_tone'"
 *
 * แถวที่มีอยู่แล้วคงค่าเดิมทุกแถว
 */
return new class extends Migration
{
    private const TABLE = 'tarot_celtic_position_meanings';

    private const OLD_VALUES = ['positive', 'neutral', 'negative', 'mixed'];

    public function up(): void
    {
        if (! Schema::hasColumn(self::TABLE, 'emotional_tone')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('emotional_tone', 50)
                ->default('neutral')
                ->comment('โทนอารมณ์ของคำทำนาย (ข้อความสั้น เช่น positive, challenging, หวังและกลัว)')
                ->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn(self::TABLE, 'emotional_tone')) {
            return;
        }

        // ย้อนเป็น enum ได้ก็ต่อเมื่อทุกแถวยังอยู่ใน 4 ค่าเดิม ไม่เช่นนั้นคงเป็นข้อความไว้ ข้อมูลจะได้ไม่หาย
        if (DB::table(self::TABLE)->whereNotIn('emotional_tone', self::OLD_VALUES)->exists()) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->enum('emotional_tone', self::OLD_VALUES)
                ->default('neutral')
                ->comment('โทนอารมณ์ของคำทำนาย')
                ->change();
        });
    }
};
