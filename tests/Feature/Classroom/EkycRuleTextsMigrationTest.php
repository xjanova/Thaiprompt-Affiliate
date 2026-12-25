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
 * 🎓 ห้องเรียนต้องสอนกติกายืนยันตัวตนฉบับปัจจุบัน (ผู้ซื้อ/ร้านตลาดสดไม่ต้อง ยกเว้นตอนถอนเงิน — เจ้าของสั่ง 2026-12-23)
 */
class EkycRuleTextsMigrationTest extends TestCase
{
    use RefreshDatabase;
    use RunsDataMigrations;

    private const FILE = '2026_12_23_191100_update_ekyc_rule_texts.php';

    public function test_existing_lessons_and_questions_become_the_same_text_as_a_fresh_seed(): void
    {
        $course = ClassroomCourse::query()->firstOrCreate(
            ['role' => 'buyer'],
            ['title' => 'อบรมผู้ซื้อ', 'rules_version' => '2026-10', 'is_active' => true]
        );
        $lesson = $this->lesson($course, 'ยืนยันตัวตนครั้งเดียว สั่งได้ทุกช่องทาง', "## ทำไมผู้ซื้อต้องยืนยันตัวตน\n\nข้อความเดิม");
        $shopLesson = $this->lesson($course, 'ทำไมร้านต้องยืนยันตัวตนก่อน', "นำ\n\n## ทำไมร้านค้าต้องทำ\n\n- ร้านที่ยังไม่ผ่านการยืนยันตัวตน **ถอนเงินออกจากระบบไม่ได้**\n- ข้ออื่น");
        $rewritten = $this->lesson($course, 'ยืนยันตัวตนครั้งเดียว สั่งได้ทุกช่องทาง', 'แอดมินเขียนใหม่ทั้งบท');
        $single = $this->question($course, 'ผู้ซื้อต้องยืนยันตัวตน eKYC ที่ไหน กี่ครั้ง');
        $multiple = $this->question($course, 'หลังยืนยันตัวตนในแอปแล้ว สั่งของผ่านช่องทางใดได้บ้าง (เลือกได้หลายข้อ)', [0, 1, 2]);
        $other = $this->question($course, 'คำถามที่แอดมินเพิ่มเอง');

        $this->runDataMigration(self::FILE);
        $this->runDataMigration(self::FILE);
        // ชื่อตลาดเปลี่ยนทีหลัง ข้อความสุดท้ายบนเว็บจึงผ่าน migration นี้ด้วย
        $this->runDataMigration('2026_12_25_220000_rename_fresh_market_and_split_shop_lessons.php');

        $migrated = $lesson->fresh()->only(['summary', 'content']);
        $shopLesson->refresh();
        $this->assertStringContainsString('- **ร้านตลาดไทยพร้อม** สมัครแล้วขายได้เลย', $shopLesson->content);
        $this->assertStringContainsString('- ข้ออื่น', $shopLesson->content);
        $this->assertSame('แอดมินเขียนใหม่ทั้งบท', $rewritten->fresh()->content);

        $single->refresh();
        $this->assertSame('เรื่องใดต้องยืนยันตัวตน (eKYC) ก่อน', $single->question);
        $this->assertSame('ถอนเงินออกจากกระเป๋า', $single->choices[$single->correct_index]);
        $multiple->refresh();
        $this->assertSame(['แอป', 'เว็บ', 'LINE', 'ฝากไรเดอร์สั่งแทน'], $multiple->choices);
        $this->assertSame([0, 1, 2], array_map('intval', $multiple->correct_indexes));
        $this->assertSame('คำถามที่แอดมินเพิ่มเอง', $other->fresh()->question);

        // ข้อความที่ migration แก้ในฐานข้อมูลเดิม = ข้อความที่ติดตั้งใหม่ได้จาก seeder (กันสองที่ไม่ตรงกัน) — ล้างคอร์สทดสอบแล้วลงใหม่
        $questions = [$single->question, $multiple->question];
        $seeded = $this->freshSeedTexts();
        $this->assertSame($seeded['lessons']['สั่งได้ทันที ยืนยันตัวตนเฉพาะตอนถอนเงิน'], $migrated);
        $this->assertSame($seeded['lessons']['ร้านต้องยืนยันตัวตนตอนไหน']['summary'], $shopLesson->summary);
        foreach ($questions as $question) {
            $this->assertNotEmpty(array_filter($seeded['questions'], fn ($text) => str_starts_with($text, $question."\n")), $question);
        }
    }

    public function test_seeded_texts_no_longer_tell_buyers_to_verify_before_ordering(): void
    {
        $texts = $this->freshSeedTexts();
        $all = implode("\n", array_merge(
            array_map(fn ($l) => $l['summary']."\n".$l['content'], $texts['lessons']),
            $texts['questions']
        ));

        foreach (['ผู้ซื้อยืนยันตัวตนในแอป', 'หลังยืนยันตัวตนในแอปแล้ว สั่ง', 'ตอนกดสั่งซื้อครั้งแรก แอปจะพาไปหน้ายืนยันตัวตน', 'ทำ eKYC ในแอปครั้งเดียว จะสั่งของได้'] as $old) {
            $this->assertStringNotContainsString($old, $all);
        }
        // การถอนเงินและไรเดอร์ยังต้องยืนยันตัวตน
        $this->assertStringContainsString('ถอนเงินออกจากระบบไม่ได้', $all);
        $this->assertStringContainsString('ต้องผ่าน eKYC ก่อนจึงจะเปิดรับงาน', $all);
    }

    /**
     * @return array{lessons: array<string, array{summary: string|null, content: string|null}>, questions: array<int, string>}
     */
    private function freshSeedTexts(): array
    {
        ClassroomCourse::query()->delete();
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();

        $lessons = ClassroomLesson::query()->get()->keyBy('title')
            ->map(fn (ClassroomLesson $l) => $l->only(['summary', 'content']))->all();

        return ['lessons' => $lessons, 'questions' => ClassroomQuestion::query()->get()->map(fn ($q) => $q->question."\n".$q->explanation)->all()];
    }

    private function lesson(ClassroomCourse $course, string $title, string $content): ClassroomLesson
    {
        return ClassroomLesson::create([
            'course_id' => $course->id, 'title' => $title, 'type' => ClassroomLesson::TYPE_ARTICLE, 'summary' => 'เดิม',
            'content' => $content, 'youtube_id' => '', 'duration_seconds' => 0, 'sort_order' => 1, 'is_active' => true,
        ]);
    }

    private function question(ClassroomCourse $course, string $text, ?array $multiple = null): ClassroomQuestion
    {
        return ClassroomQuestion::create([
            'course_id' => $course->id, 'question' => $text, 'type' => $multiple ? 'multiple' : 'single',
            'choices' => ['ก', 'ข', 'ค', 'ง'], 'correct_index' => 0, 'correct_indexes' => $multiple, 'explanation' => 'เดิม', 'is_active' => true,
        ]);
    }
}
