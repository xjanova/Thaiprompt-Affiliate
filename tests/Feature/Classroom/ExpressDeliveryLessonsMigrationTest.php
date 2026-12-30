<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomQuestion;
use App\Services\Classroom\ClassroomLiveText;
use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 🎓 บทเรียนที่ลงเว็บไปแล้วต้องได้ข้อความ "ส่งของด่วน" เท่ากับไฟล์ตั้งต้นทุกตัวอักษร (เจ้าของสั่ง 2026-12-30)
 */
class ExpressDeliveryLessonsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_courses_end_up_with_the_same_text_as_the_seed_files(): void
    {
        ClassroomCourse::query()->delete();
        (new ClassroomCurriculumSeeder)->run();
        $migration = require database_path('migrations/2026_12_30_201000_update_express_delivery_lessons.php');
        $wanted = $this->snapshot();

        // ย้อนทุกข้อความให้เป็นแบบก่อนแก้
        foreach ($this->part($migration, 'texts') as $key => $pairs) {
            $course = ClassroomCourse::where('seed_key', $key)->firstOrFail();
            foreach ($pairs as [$old, $new]) {
                $found = str_contains((string) $course->description, $new) ? 1 : 0;
                $course->update(['description' => str_replace($new, $old, (string) $course->description)]);
                foreach ($course->lessons()->get() as $lesson) {
                    foreach (['title', 'summary', 'content'] as $column) {
                        $found += str_contains((string) $lesson->{$column}, $new) ? 1 : 0;
                        $lesson->{$column} = str_replace($new, $old, (string) $lesson->{$column});
                    }
                    $lesson->save();
                }
                $this->assertGreaterThan(0, $found, "{$key}: ไม่พบข้อความใหม่ในไฟล์ตั้งต้น · {$new}");
            }
        }
        foreach ($this->part($migration, 'rewrites') as $key => $rows) {
            foreach ($rows as $row) {
                $this->lesson($key, $row['set']['title'])->update(['title' => $row['title'], 'summary' => 'เดิม', 'content' => 'ก่อน '.$row['marker'].' หลัง']);
            }
        }
        foreach ($this->part($migration, 'questions') as $key => $rows) {
            foreach ($rows as $question => $set) {
                $row = $this->question($key, $set['question'] ?? $question);
                $row->update([
                    'question' => $question,
                    'choices' => array_map(fn ($text) => array_flip($set['choices'] ?? [])[$text] ?? $text, $row->choices),
                    ...(isset($set['explanation']) ? ['explanation' => 'เดิม'] : []),
                ]);
            }
        }
        $this->assertNotEquals($wanted, $this->snapshot());

        $migration->up();
        $this->assertEquals($wanted, $this->snapshot());

        // รันซ้ำต้องไม่เติมข้อความซ้อน
        $migration->up();
        $this->assertEquals($wanted, $this->snapshot());
    }

    /** บทที่แอดมินเขียนใหม่เองไม่ถูกทับ · ค่าในบทเป็นค่าจริงของระบบ ไม่เหลือรหัสค้าง */
    public function test_admin_rewrite_stays_and_live_values_are_filled(): void
    {
        ClassroomCourse::query()->delete();
        (new ClassroomCurriculumSeeder)->run();
        $migration = require database_path('migrations/2026_12_30_201000_update_express_delivery_lessons.php');
        $lesson = $this->lesson('seller-orders-money', 'ส่งของด่วน: ผู้ซื้อเรียกคนส่งมารับที่ร้าน');

        $filled = app(ClassroomLiveText::class)->fill((string) $lesson->content);
        $this->assertStringNotContainsString('[[', $filled);
        $this->assertStringContainsString('30 บาท', $filled);
        $this->assertStringContainsString('24 ชั่วโมง', $filled);

        $lesson->update(['title' => 'เรียกไรเดอร์มารับของ', 'content' => 'แอดมินเขียนเอง']);
        $migration->up();
        $this->assertSame('แอดมินเขียนเอง', $lesson->fresh()->content);
    }

    /** @return array<string, mixed> */
    private function part(Migration $migration, string $method): array
    {
        return (new \ReflectionMethod($migration, $method))->invoke($migration);
    }

    private function lesson(string $seedKey, string $title): ClassroomLesson
    {
        return ClassroomCourse::where('seed_key', $seedKey)->firstOrFail()->lessons()->where('title', $title)->firstOrFail();
    }

    private function question(string $seedKey, string $question): ClassroomQuestion
    {
        $rows = ClassroomQuestion::whereIn('course_id', ClassroomCourse::where('seed_key', $seedKey)->pluck('id'))->where('question', $question)->get();
        $this->assertCount(1, $rows, $question);

        return $rows->first();
    }

    /** @return array<string, array<int, mixed>> */
    private function snapshot(): array
    {
        return [
            'courses' => ClassroomCourse::orderBy('id')->pluck('description', 'seed_key')->all(),
            'lessons' => ClassroomLesson::orderBy('id')->get(['id', 'title', 'summary', 'content'])->toArray(),
            'questions' => ClassroomQuestion::orderBy('id')->get(['id', 'question', 'choices', 'correct_index', 'explanation'])->toArray(),
        ];
    }
}
