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

        // ย้อนให้เป็นฉบับก่อนแก้ ด้วยข้อความเดิมจากตัว migration เอง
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

        $this->runDataMigration(self::FILE);
        $this->runDataMigration(self::FILE);

        $question->refresh();
        $this->assertSame($fresh, [$settings->fresh()->content, $earnings->fresh()->content, $question->choices, $question->correctIndexes(), $question->explanation]);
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
