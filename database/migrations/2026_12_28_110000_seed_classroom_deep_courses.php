<?php

use App\Models\ClassroomCourse;
use App\Models\ClassroomQuestion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 📚 (2026-12-28) เพิ่มคอร์สเสริมเชิงลึก 3 คอร์ส: จริยธรรม เทคนิคการขาย และการใช้ระบบ (ไม่บังคับ ไม่ผูกกับการเปิดร้านหรือรับงาน)
 *
 * ⚠️ deploy.sh รัน migrate แต่ไม่รัน db:seed → ต้องมี migration นี้ · หลักสูตรที่มี seed_key แล้วถูกข้าม จึงไม่ทับของที่แอดมินแก้
 * + แก้บทเติมเงินเดิมที่สอนว่าพร้อมเพย์เข้าทันที (ระบบเปิดเฉพาะโอนแล้วแนบสลิป) เฉพาะข้อความที่ยังเหมือนต้นฉบับ
 */
return new class extends Migration
{
    private const OLD_SUMMARY = 'เติมด้วยพร้อมเพย์เข้าทันที โอนให้สมาชิกได้';

    private const NEW_SUMMARY = 'โอนแล้วแนบสลิปเพื่อเติมเงิน โอนให้สมาชิกได้';

    private const OLD_CONTENT = "- **พร้อมเพย์** สแกน QR แล้วเงินเข้าทันที\n- **โอนธนาคารและแนบสลิป** ระบบตรวจให้ ใช้เวลานานกว่าเล็กน้อย";

    private const NEW_CONTENT = "- ใช้ช่องทางที่หน้าเติมเงินแสดงอยู่ตอนนั้น\n- **โอนธนาคาร** ต้องโอนแล้วแนบสลิปในรายการเดิม ระบบตรวจแล้วเงินจึงเข้ากระเป๋า";

    public function up(): void
    {
        if (! Schema::hasTable('classroom_courses') || ! Schema::hasTable('classroom_modules')) {
            return;
        }

        try {
            DB::transaction(fn () => $this->fixTopupLesson());
            (new \Database\Seeders\ClassroomCurriculumSeeder)->run();
        } catch (\Throwable $e) {
            Log::warning('Seed คอร์สเสริมเชิงลึกใน migration ล้มเหลว (non-blocking) — รัน php artisan db:seed --class=ClassroomCurriculumSeeder เองได้', [
                'error' => class_basename($e),
                'message' => mb_substr($e->getMessage(), 0, 300),
            ]);
        }
    }

    public function down(): void
    {
        // ไม่ลบข้อมูล (กันลบหลักสูตรที่แอดมินแก้แล้วและผลการเรียนของสมาชิก)
    }

    /**
     * แก้บทและข้อสอบเรื่องเติมเงินให้ตรงกับช่องทางที่เปิดจริง
     */
    private function fixTopupLesson(): void
    {
        $course = ClassroomCourse::query()->where('seed_key', 'member-tools')->first();
        if ($course === null) {
            return;
        }

        $lesson = $course->lessons()->where('title', 'เติมเงิน โอน สแกนจ่าย และตั้ง PIN')->first();
        $lesson?->update([
            'summary' => str_replace(self::OLD_SUMMARY, self::NEW_SUMMARY, (string) $lesson->summary),
            'content' => str_replace(self::OLD_CONTENT, self::NEW_CONTENT, str_replace("\r\n", "\n", (string) $lesson->content)),
        ]);

        ClassroomQuestion::query()->where('course_id', $course->id)->where('question', 'เติมเงินวิธีใดเข้าทันที')->get()
            ->filter(fn (ClassroomQuestion $q): bool => $q->correctChoice() === 'สแกนพร้อมเพย์')
            ->each(fn (ClassroomQuestion $q) => $q->update([
                'question' => 'โอนเงินเข้าบัญชีบริษัทเพื่อเติมเงินแล้ว ต้องทำอะไรต่อ',
                'choices' => ['โอนซ้ำอีกครั้ง', 'ส่งสลิปลงกลุ่ม', 'แนบสลิปในรายการเติมเงินนั้น', 'แนบสลิปเก่าแทน'],
                'correct_index' => 2,
                'explanation' => 'ระบบตรวจสลิปแล้วเงินจึงเข้ากระเป๋า สลิปหนึ่งใบใช้ได้ครั้งเดียว',
            ]));
    }
};
