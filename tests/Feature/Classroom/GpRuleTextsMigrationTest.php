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
