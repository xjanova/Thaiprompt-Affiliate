<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RunsDataMigrations;
use Tests\TestCase;

/**
 * 🎓 บทเรียนไรเดอร์ที่ลงเว็บแล้วต้องตรงกับกติกาเปลี่ยนรถและต้นทุนเที่ยว (เจ้าของสั่ง 2026-12-28)
 */
class RiderVehicleLessonsMigrationTest extends TestCase
{
    use RefreshDatabase;
    use RunsDataMigrations;

    private const FILE = '2026_12_28_150100_update_rider_vehicle_lessons.php';

    /** 🚲 จักรยาน/เดินเท้าไม่ต้องอัปโหลดเอกสาร — แก้ต่อจาก FILE */
    private const NO_DOCUMENT_FILE = '2026_12_28_235000_update_rider_no_document_lessons.php';

    /** 📄 พ.ร.บ. และหน้าเล่มหรือป้ายภาษี — แก้ต่อจาก NO_DOCUMENT_FILE */
    private const DOCUMENT_FILE = '2027_01_01_100100_update_rider_document_lessons.php';

    /** ⏳ ผ่อนผัน พ.ร.บ. 7 วัน — แก้ต่อจาก DOCUMENT_FILE */
    private const GRACE_FILE = '2027_01_01_130000_add_documents_grace_to_riders.php';

    public function test_published_lessons_and_question_become_the_same_as_the_source_file(): void
    {
        ClassroomCourse::query()->delete();
        (new ClassroomCurriculumSeeder)->run();

        $start = ClassroomCourse::where('seed_key', 'rider-start')->firstOrFail();
        $money = ClassroomCourse::where('seed_key', 'rider-delivery')->firstOrFail();
        $settings = $start->lessons()->where('title', 'ตั้งค่าไรเดอร์ให้ได้งานที่ใช่')->firstOrFail();
        $earnings = $money->lessons()->where('title', 'ดูรายได้และถอนเงิน')->firstOrFail();
        $question = $start->questions()->where('question', 'เปลี่ยนรถคันใหม่ ต้องทำอะไร (เลือกได้หลายข้อ)')->firstOrFail();
        $fresh = [$settings->content, $earnings->content, $question->choices, $question->correctIndexes(), $question->explanation];

        $documentQuestion = $start->questions()->where('question', 'like', 'ไรเดอร์ที่ใช้มอเตอร์ไซค์หรือรถยนต์ ต้องอัปโหลด%')->firstOrFail();
        $freshDocument = [$documentQuestion->question, $documentQuestion->explanation];
        $freshLessons = $start->lessons()->orderBy('id')->pluck('content', 'title')->all();

        // ย้อนให้เป็นฉบับก่อนแก้ ด้วยข้อความเดิมจากตัว migration เอง (ตัวหลังสุดก่อน)
        [$old, $new] = (fn () => [self::LESSON_OLD, self::LESSON_NEW])->call(require database_path('migrations/'.self::GRACE_FILE));
        $lesson = $start->lessons()->where('title', 'เอกสารที่ต้องเตรียม และการตรวจใบสมัคร')->firstOrFail();
        $this->assertStringContainsString($new, $lesson->content);
        $lesson->update(['content' => str_replace($new, $old, $lesson->content)]);
        foreach ((fn () => $this->lessons())->call(require database_path('migrations/'.self::DOCUMENT_FILE)) as [$title, $old, $new]) {
            $lesson = $start->lessons()->where('title', $title)->firstOrFail();
            $this->assertStringContainsString($new, $lesson->content);
            $lesson->update(['content' => str_replace($new, $old, $lesson->content)]);
        }
        foreach ((fn () => $this->lessons())->call(require database_path('migrations/'.self::NO_DOCUMENT_FILE)) as [, $title, $old, $new]) {
            $lesson = $start->lessons()->where('title', $title)->firstOrFail();
            $this->assertStringContainsString($new, $lesson->content);
            $lesson->update(['content' => str_replace($new, $old, $lesson->content)]);
        }
        $documentQuestion->update(['question' => 'เอกสารใดต้องอัปโหลดตอนสมัครไรเดอร์ (เลือกได้หลายข้อ)', 'explanation' => 'เดิม']);
        $settings->refresh();

        $migration = require database_path('migrations/'.self::FILE);
        $lessons = (fn () => $this->lessons())->call($migration);
        foreach ($lessons as [, $title, $old, $new]) {
            $lesson = $title === $settings->title ? $settings : $earnings;
            $this->assertStringContainsString($new, $lesson->content);
            $lesson->update(['content' => str_replace($new, $old, $lesson->content)]);
        }
        $question->update([
            'choices' => ['อัปโหลดใบขับขี่และทะเบียนรถของคันใหม่', 'รอทีมงานตรวจเอกสารใหม่', 'ระหว่างรอตรวจรับงานได้ตามปกติ', 'เปลี่ยนได้หลังส่งงานปัจจุบันเสร็จ'],
            'explanation' => 'เดิม',
        ]);

        foreach ([self::FILE, self::NO_DOCUMENT_FILE, self::DOCUMENT_FILE, self::GRACE_FILE, self::FILE, self::NO_DOCUMENT_FILE, self::DOCUMENT_FILE, self::GRACE_FILE] as $file) {
            $this->runDataMigration($file);
        }

        $question->refresh();
        $this->assertSame($fresh, [$settings->fresh()->content, $earnings->fresh()->content, $question->choices, $question->correctIndexes(), $question->explanation]);
        $this->assertSame($freshDocument, [$documentQuestion->fresh()->question, $documentQuestion->fresh()->explanation]);
        $this->assertSame($freshLessons, $start->lessons()->orderBy('id')->pluck('content', 'title')->all());
    }

    public function test_lesson_rewritten_by_admin_is_left_alone(): void
    {
        ClassroomCourse::query()->delete();
        (new ClassroomCurriculumSeeder)->run();
        $lesson = ClassroomCourse::where('seed_key', 'rider-start')->firstOrFail()
            ->lessons()->where('title', 'ตั้งค่าไรเดอร์ให้ได้งานที่ใช่')->firstOrFail();
        $lesson->update(['content' => 'ฉบับของแอดมิน']);

        $this->runDataMigration(self::FILE);

        $this->assertSame('ฉบับของแอดมิน', $lesson->fresh()->content);
    }
}
