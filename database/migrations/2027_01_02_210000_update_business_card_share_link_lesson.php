<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD = '   - **ลิงก์แชร์** ส่งให้คนเปิดดู ปิดลิงก์ได้ทุกเมื่อ';

    private const NEW = "   - **ลิงก์สมัคร** เพื่อนกดแล้วเข้าหน้าสมัครในทีมคุณทันที\n"
        .'   - **ลิงก์บัตร** เพื่อนเห็นบัตรก่อน ถ้าจะสมัครต้องกดปุ่มใต้บัตร ปิดลิงก์ได้ทุกเมื่อ';

    /**
     * 🎓 (เจ้าของสั่ง 2027-01-02) หน้าบัตรแนะนำตัวแยกลิงก์สมัครกับลิงก์บัตร — แก้บทเรียนที่ลงเว็บแล้ว
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons')) {
            return;
        }

        DB::table('classroom_lessons')->where('content', 'like', '%'.self::OLD.'%')->get(['id', 'content'])
            ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)
                ->update(['content' => str_replace(self::OLD, self::NEW, (string) $lesson->content), 'updated_at' => now()]));
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับหน้าจอปัจจุบัน)
     */
    public function down(): void
    {
        //
    }
};
