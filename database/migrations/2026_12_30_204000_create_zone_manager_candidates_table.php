<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🧭 ผู้สมัครเป็นผู้จัดการเขต (เจ้าของสั่ง 2026-12-30)
     *
     * กดเข้ารับการสอบ → สอบผ่านครบจึงจองเขตได้ → จองเขตแรกแล้วเริ่มจับเวลาทำผลงาน
     * และแก้บทเรียนผู้จัดการเขตที่ลงเว็บแล้วให้ตรงขั้นตอนใหม่ (seeder ข้ามหลักสูตรที่มีอยู่ · บทที่แอดมินเขียนใหม่ไม่แตะ)
     */
    public function up(): void
    {
        if (! Schema::hasTable('zone_manager_candidates')) {
            Schema::create('zone_manager_candidates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->timestamp('applied_at')->useCurrent();
                // null = ยังไม่เริ่มจับเวลา (ยังสอบไม่ครบ หรือยังไม่ได้จองเขต)
                $table->timestamp('trial_started_at')->nullable();
                $table->timestamp('trial_ends_at')->nullable();
                $table->unsignedInteger('round')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        $courseIds = DB::table('classroom_courses')->where('seed_key', 'business-pro')->pluck('id');
        foreach (DB::table('classroom_lessons')->whereIn('course_id', $courseIds)->get(['id', 'content']) as $lesson) {
            $text = str_replace(array_keys($this->texts()), array_values($this->texts()), (string) $lesson->content);
            if ($text !== (string) $lesson->content) {
                DB::table('classroom_lessons')->where('id', $lesson->id)->update(['content' => $text, 'updated_at' => now()]);
            }
        }
    }

    /**
     * ลบตารางผู้สมัคร (ข้อความบทเรียนไม่ย้อน)
     */
    public function down(): void
    {
        Schema::dropIfExists('zone_manager_candidates');
    }

    /**
     * @return array<string, string> ข้อความเดิม => ข้อความใหม่ (ข้อความใหม่ไม่มีข้อความเดิมอยู่ข้างใน จึงรันซ้ำได้)
     */
    private function texts(): array
    {
        return [
            'จองเขตไว้ก่อนแล้วเริ่มสะสมบิลได้เลย ครบทุกข้อแล้วแจ้งทีมงานให้อนุมัติ' => 'เริ่มที่ปุ่ม **เข้ารับการสอบเป็นผู้จัดการเขต** ระบบเริ่มบันทึกผลหลังจากกดปุ่มนี้ สอบผ่านครบจึงจองเขตได้ ครบทุกข้อแล้วทีมงานเป็นคนพิจารณาอนุมัติ',
            'แปลว่าบริษัทยังไม่ได้เปิดสิทธิ์ให้ แต่ยังดูแผนที่และแชทหาผู้จัดการเขตได้' => 'แปลว่ายังไม่มีสิทธิ์จอง ดูว่าขาดข้อไหนได้ที่หน้าคุณสมบัติผู้จัดการเขต ระหว่างนี้ยังดูเขตใกล้คุณและแชทหาผู้จัดการเขตได้',
        ];
    }
};
