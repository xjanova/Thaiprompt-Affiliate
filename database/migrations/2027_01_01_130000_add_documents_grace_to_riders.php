<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LESSON_OLD = 'ไรเดอร์ที่อนุมัติแล้วก็ใช้กติกาเดียวกัน เมื่อ พ.ร.บ.';

    private const LESSON_NEW = 'ไรเดอร์ที่อนุมัติแล้วก็ใช้กติกาเดียวกัน (ผู้ที่อนุมัติก่อน 1 มกราคม 2570 ส่ง พ.ร.บ. ได้ถึง 8 มกราคม 2570 และรับงานได้ระหว่างนั้น) เมื่อ พ.ร.บ.';

    /**
     * ⏳ (เจ้าของสั่ง 2027-01-01) ผ่อนผัน 7 วันให้ไรเดอร์เดิมส่ง พ.ร.บ. — รับงานได้ถึงสิ้นวันที่ 8 มกราคม 2570
     *
     * ไรเดอร์ที่อนุมัติหลังจากนี้ต้องมีเอกสารครบก่อนอนุมัติอยู่แล้ว จึงไม่ได้สิทธิ์ผ่อนผัน
     */
    public function up(): void
    {
        if (! Schema::hasColumn('riders', 'documents_grace_until')) {
            Schema::table('riders', function (Blueprint $table) {
                $table->dateTime('documents_grace_until')->nullable();
            });

            DB::table('riders')
                ->whereIn('status', ['approved', 'suspended'])
                ->whereIn('vehicle_type', ['motorcycle', 'car'])
                ->whereNull('documents_changed_at')
                ->update(['documents_grace_until' => '2027-01-08 23:59:59']);
        }

        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        // ห้องเรียนไรเดอร์: ข้อความที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้ (ข้อความเดิมไม่เหลือหลังแทนที่)
        DB::table('classroom_lessons')
            ->whereIn('course_id', DB::table('classroom_courses')->where('seed_key', 'rider-start')->select('id'))
            ->get(['id', 'content'])
            ->filter(fn ($lesson) => str_contains((string) $lesson->content, self::LESSON_OLD))
            ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)->update([
                'content' => str_replace(self::LESSON_OLD, self::LESSON_NEW, (string) $lesson->content),
                'updated_at' => now(),
            ]));
    }

    public function down(): void
    {
        if (Schema::hasColumn('riders', 'documents_grace_until')) {
            Schema::table('riders', fn (Blueprint $table) => $table->dropColumn('documents_grace_until'));
        }
    }
};
