<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomQuestion;
use Database\Seeders\ClassroomCurriculumSeeder;
use Database\Seeders\ClassroomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RunsDataMigrations;
use Tests\TestCase;

/**
 * 🎓 ห้องเรียนต้องสอนเรื่องค่า GP ฉบับปัจจุบัน (บวกบนราคาร้าน · ร้านใหม่ฟรีเดือนแรก · ตลาดสด 10% — เจ้าของสั่ง 2026-12-23)
 */
class GpRuleTextsMigrationTest extends TestCase
{
    use RefreshDatabase;
    use RunsDataMigrations;

    private const FILE = '2026_12_23_191300_update_gp_rule_texts.php';

    /** (2026-12-25) ค่าเที่ยวไรเดอร์และค่าหิ้วแบ่งให้ผัง 20 ชั้นด้วย */
    private const RIDER_FEE_FILE = '2026_12_26_100100_update_rider_fee_split_texts.php';

    private const OLD_GP = '**GP** คือค่าธรรมเนียมการขายที่ **ร้านค้าจ่าย** ให้แพลตฟอร์ม อยู่ในราคาสินค้าอยู่แล้ว ลูกค้าไม่ต้องจ่ายเพิ่ม เมื่อออเดอร์ **ส่งถึงมือลูกค้าสำเร็จ** ระบบจะแบ่งค่า GP ส่วนหนึ่งเป็น **ค่าบริหารสายงาน** ให้ผังผู้บริหาร';

    public function test_existing_texts_become_the_same_as_a_fresh_seed_and_admin_texts_stay(): void
    {
        $course = ClassroomCourse::query()->firstOrCreate(
            ['role' => 'partner'],
            ['title' => 'อบรมพาร์ทเนอร์', 'rules_version' => '2026-10', 'is_active' => true]
        );
        $title = 'ผังผู้บริหาร (GP) 20 ชั้น สำหรับนักธุรกิจ';
        $lesson = $this->lesson($course, $title, "## GP มาจากไหน\n\n".self::OLD_GP."\n\nข้อความอื่น");
        $rewritten = $this->lesson($course, $title, 'แอดมินเขียนใหม่ทั้งบท');
        // แอดมินแก้ไปแล้วบางประโยค → ไม่แทนครึ่ง ๆ กลาง ๆ
        $partial = $this->lesson($course, 'ตั้งราคาให้มีกำไร: ค่า GP และตัวช่วยวางแผนราคา', 'สูตรที่ควรจำคือ **ขาย − GP = รับจริง** (แอดมินแก้)');

        $question = $this->question($course, 'GP ที่ใช้แบ่งเป็นค่าบริหารสายงาน มาจากใคร', 'GP คือค่าธรรมเนียมที่ร้านจ่าย อยู่ในราคาสินค้า');
        $edited = $this->question($course, 'ค่าบริหารสายงานในผังผู้บริหารมาจากไหน', 'แอดมินเขียนคำอธิบายเอง');

        $this->runDataMigration(self::FILE);
        $this->runDataMigration(self::FILE);
        // ชื่อตลาดเปลี่ยนทีหลัง ข้อความสุดท้ายบนเว็บจึงผ่าน migration นี้ด้วย
        $this->runDataMigration('2026_12_25_220000_rename_fresh_market_and_split_shop_lessons.php');

        $content = (string) $lesson->fresh()->content;
        $this->assertStringNotContainsString('ร้านค้าจ่าย', $content);
        $this->assertStringEndsWith('ข้อความอื่น', $content);
        $this->assertSame('แอดมินเขียนใหม่ทั้งบท', $rewritten->fresh()->content);
        $this->assertStringContainsString('ขาย − GP = รับจริง', $partial->fresh()->content);
        $this->assertSame(['ก', 'ข', 'ค', 'ง'], $edited->fresh()->choices);
        $question->refresh();

        // ข้อความที่แก้ในฐานข้อมูลเดิม = ข้อความที่ติดตั้งใหม่ได้จาก seeder (กันสองที่ไม่ตรงกัน)
        ClassroomCourse::query()->delete();
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();

        $newGp = explode("\n\n", $content)[1];
        $this->assertStringContainsString($newGp, (string) ClassroomLesson::where('title', $title)->value('content'));
        $seeded = ClassroomQuestion::where('question', $question->question)->firstOrFail();
        // ลำดับตัวเลือกต่างกันได้ (seeder กระจายตำแหน่งคำตอบ) แต่ตัวเลือกและคำตอบที่ถูกต้องเป็นชุดเดียวกัน
        $this->assertEqualsCanonicalizing($seeded->choices, $question->choices);
        $this->assertSame($seeded->explanation, $question->explanation);
        $this->assertSame($seeded->correctChoice(), $question->correctChoice());

        $all = ClassroomLesson::pluck('content')->implode("\n").ClassroomQuestion::pluck('explanation')->implode("\n");
        foreach (['แพลตฟอร์มหักจากยอดขาย', 'ขาย − GP = รับจริง', '**ร้านค้าจ่าย** ให้แพลตฟอร์ม'] as $old) {
            $this->assertStringNotContainsString($old, $all);
        }
    }

    public function test_rider_fee_texts_turn_the_old_lessons_into_the_seeded_ones_and_a_second_run_changes_nothing(): void
    {
        ClassroomCourse::query()->delete();
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        $texts = fn () => [
            ClassroomLesson::orderBy('id')->get(['id', 'summary', 'content'])->toArray(),
            // ลำดับตัวเลือกต่างกันได้ (seeder กระจายตำแหน่งคำตอบ) แต่ชุดตัวเลือกและคำตอบที่ถูกต้องเหมือนกัน
            ClassroomQuestion::orderBy('id')->get()->map(fn (ClassroomQuestion $q) => [
                $q->id, $q->question, collect($q->choices)->sort()->values()->all(), $q->explanation, $q->correctChoice(),
            ])->all(),
        ];
        $seeded = $texts();

        // รันบนฉบับใหม่แล้วต้องไม่เปลี่ยนอะไร (ติดตั้งใหม่: seeder มาหลัง migration)
        $this->runDataMigration(self::RIDER_FEE_FILE);
        $this->assertSame($seeded, $texts());

        // ย้อนเป็นข้อความเดิมก่อนอัปเดต → รัน migration → ต้องได้เท่ากับฉบับใหม่ทุกตัวอักษร
        $migration = require database_path('migrations/'.self::RIDER_FEE_FILE);
        $changes = fn (string $method) => (fn () => $this->{$method}())->call($migration);
        foreach ($changes('lessons') as $change) {
            $lesson = ClassroomLesson::where('title', $change['title'])->firstOrFail();
            foreach ($change['content'] as [$old, $new]) {
                $this->assertStringContainsString($new, $lesson->content);
                $lesson->content = str_replace($new, $old, $lesson->content);
            }
            if (isset($change['summary'])) {
                $this->assertSame($change['summary'][1], $lesson->summary);
                $lesson->summary = $change['summary'][0];
            }
            $lesson->save();
        }
        foreach ($changes('questions') as $change) {
            $question = ClassroomQuestion::where('question', $change['question'])->where('explanation', $change['explanation'])->firstOrFail();
            $this->assertEqualsCanonicalizing($change['choices'], $question->choices);
            $this->assertSame($change['choices'][$change['correct_index']], $question->correctChoice());
            $question->forceFill(['question' => $change['old_question'], 'explanation' => $change['old_explanation'], 'choices' => ['เดิม'], 'correct_index' => 3])->save();
        }
        $this->assertNotSame($seeded, $texts());

        $this->runDataMigration(self::RIDER_FEE_FILE);
        $this->runDataMigration(self::RIDER_FEE_FILE);
        $this->assertSame($seeded, $texts());
    }

    /** (2026-12-27) เว็บที่ลงหลักสูตรไรเดอร์ไปแล้วต้องได้บทเรียนส่งไม่สำเร็จเหมือนติดตั้งใหม่ และรันซ้ำแล้วไม่เพิ่มซ้ำ */
    public function test_failed_delivery_lessons_reach_an_existing_rider_course(): void
    {
        $file = '2026_12_27_200100_update_rider_failed_delivery_lessons.php';
        ClassroomCourse::query()->delete();
        (new ClassroomCurriculumSeeder)->run();
        $course = ClassroomCourse::where('seed_key', 'rider-delivery')->firstOrFail();
        $state = fn () => [
            $course->lessons()->orderBy('sort_order')->get()->map(fn (ClassroomLesson $l) => [$l->sort_order, $l->module_id, $l->title, $l->content])->all(),
            ClassroomQuestion::where('course_id', $course->id)->get()->map(fn (ClassroomQuestion $q) => [$q->lesson_id, $q->question, $q->choices, $q->correctIndexes()])->sortBy(1)->values()->all(),
        ];
        $seeded = $state();
        $this->runDataMigration($file);
        $this->assertSame($seeded, $state());

        // ย้อนเป็นฉบับก่อนอัปเดต
        $new = $course->lessons()->where('title', 'like', 'ส่งไม่สำเร็จ:%')->firstOrFail();
        $course->lessons()->where('sort_order', '>', $new->sort_order)->decrement('sort_order');
        $new->delete();
        $this->assertSame(4, ClassroomQuestion::where('course_id', $course->id)->where(fn ($q) => $q->where('question', 'like', '%ส่งไม่สำเร็จ%'))->delete());
        $migration = require database_path('migrations/'.$file);
        foreach ((fn () => $this->lessons())->call($migration) as $title => [$old, $text]) {
            $lesson = $course->lessons()->where('title', $title)->firstOrFail();
            $this->assertStringContainsString($text, $lesson->content);
            $this->assertStringNotContainsString($old, $text);
            $lesson->update(['content' => str_replace($text, $old, $lesson->content)]);
        }
        $this->assertNotSame($seeded, $state());

        $this->runDataMigration($file);
        $this->runDataMigration($file);
        $this->assertSame($seeded, $state());
    }

    private function lesson(ClassroomCourse $course, string $title, string $content): ClassroomLesson
    {
        return ClassroomLesson::create([
            'course_id' => $course->id, 'title' => $title, 'type' => ClassroomLesson::TYPE_ARTICLE, 'summary' => 'เดิม',
            'content' => $content, 'youtube_id' => '', 'duration_seconds' => 0, 'sort_order' => 1, 'is_active' => true,
        ]);
    }

    private function question(ClassroomCourse $course, string $text, string $explanation): ClassroomQuestion
    {
        return ClassroomQuestion::create([
            'course_id' => $course->id, 'question' => $text, 'type' => 'single',
            'choices' => ['ก', 'ข', 'ค', 'ง'], 'correct_index' => 0, 'explanation' => $explanation, 'is_active' => true,
        ]);
    }
}
