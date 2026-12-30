<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🎓 (เจ้าของสั่ง 2026-12-30) ผู้จัดการเขตต้องผ่านเกณฑ์คุณสมบัติก่อนได้รับอนุมัติ
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงแก้ในฐานข้อมูลตรงนี้ · บทที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        foreach ($this->texts() as $seedKey => [$old, $new]) {
            $courseIds = DB::table('classroom_courses')->where('seed_key', $seedKey)->pluck('id');
            foreach (DB::table('classroom_lessons')->whereIn('course_id', $courseIds)->get(['id', 'content']) as $lesson) {
                $text = (string) $lesson->content;
                if (str_contains($text, $old) && ! str_contains($text, $new)) {
                    DB::table('classroom_lessons')->where('id', $lesson->id)->update(['content' => str_replace($old, $new, $text), 'updated_at' => now()]);
                }
            }
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับกติกาปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    /**
     * @return array<string, array{0: string, 1: string}> หลักสูตร => [ข้อความเดิม, ข้อความใหม่]
     */
    private function texts(): array
    {
        return [
            'business-pro' => [
                "- ดูจาก **ที่อยู่ของร้าน** ไม่ใช่ที่อยู่ของลูกค้า\n\n## จองเขตอย่างไร",
                "- ดูจาก **ที่อยู่ของร้าน** ไม่ใช่ที่อยู่ของลูกค้า\n\n## คุณสมบัติที่ต้องครบก่อนได้รับอนุมัติ\n\n[[zone.rules]]\n\nจองเขตไว้ก่อนแล้วเริ่มสะสมบิลได้เลย ครบทุกข้อแล้วแจ้งทีมงานให้อนุมัติ\n\n[ดูว่าฉันขาดข้อไหน](page:user.zone-map.qualification)\n\n## จองเขตอย่างไร",
            ],
            'path-heart' => [
                'ดูแลร้านและลูกค้าในอำเภอ ต้องได้รับอนุมัติจากทีมงานก่อน',
                'ดูแลร้านและลูกค้าในอำเภอ ต้องเรียนจบและสอบผ่านหลักสูตรที่กำหนด มีบิลในเขตครบตามเกณฑ์ และได้รับอนุมัติจากทีมงานก่อน',
            ],
        ];
    }
};
