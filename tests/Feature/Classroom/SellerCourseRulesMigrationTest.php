<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomQuestion;
use App\Services\Classroom\ClassroomLiveText;
use App\Support\Seller\SellerAgreement;
use Database\Seeders\ClassroomCurriculumSeeder;
use Database\Seeders\ClassroomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RunsDataMigrations;
use Tests\TestCase;

/**
 * 🎓 คอร์สอบรมผู้ขาย: บทเรียน ข้อสอบ และข้อตกลงผู้ขายต้องพูดเรื่องเดียวกัน (เจ้าของสั่ง 2026-12-27)
 */
class SellerCourseRulesMigrationTest extends TestCase
{
    use RefreshDatabase;
    use RunsDataMigrations;

    private const FILE = '2026_12_27_190100_align_seller_course_with_store_rules.php';

    public function test_existing_course_gets_rules_and_new_bank_and_admin_question_stays(): void
    {
        ClassroomCourse::query()->delete();
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();

        $course = ClassroomCourse::activeForRole(ClassroomCourse::ROLE_SELLER);
        $fresh = $course->lessons()->orderBy('sort_order')->pluck('title')->all();
        $bank = array_column(ClassroomSeeder::courses()['seller']['questions'], 0);
        $rules = array_column((require database_path('seeders/data/ClassroomSellerTraining.php'))['module']['lessons'], 'title');

        // ย้อนให้เป็นแบบก่อนแก้: ไม่มีบทกติกา และคลังข้อสอบเป็นชุดเก่า
        $course->lessons()->whereIn('title', $rules)->delete();
        $course->questions()->delete();
        $course->update(['rules_version' => '2026-10']);
        $old = $this->question($course, 'ถ้าไม่มีไรเดอร์รับงานครบ 60 นาที จะเกิดอะไรขึ้น');
        $kept = $this->question($course, 'ทำไมระบบจึงพักเงินไว้จนกว่าจะส่งมอบของสำเร็จ');
        $admin = $this->question($course, 'ข้อที่แอดมินเพิ่มเอง');

        $orders = ClassroomCourse::where('seed_key', 'seller-orders-money')->firstOrFail();
        $lesson = $orders->lessons()->where('title', 'ไม่กดรับนานเกินไป จะเกิดอะไรขึ้น')->firstOrFail();
        $content = $lesson->content;
        $lesson->update(['title' => 'กติกาเวลาเตรียมของ 45 และ 90 นาที', 'content' => '- **ครบ 90 นาที** ระบบยกเลิก']);
        $orders->questions()->where('question', 'ร้านกดรับแล้วแต่ยังไม่ได้ส่งของ ผู้ซื้อทำอะไรได้')->delete();
        $swapped = $this->question($orders, 'ร้านเตรียมของเกิน 45 นาที (นับจากกดรับ) ผู้ซื้อทำอะไรได้');

        $this->runDataMigration(self::FILE);
        $this->runDataMigration(self::FILE);

        $this->assertSame($fresh, $course->lessons()->orderBy('sort_order')->pluck('title')->all());
        $this->assertEqualsCanonicalizing(
            [...$bank, $admin->question],
            $course->questions()->where('is_active', true)->pluck('question')->all()
        );
        $this->assertFalse($old->fresh()->is_active);
        $this->assertTrue($kept->fresh()->is_active);
        $this->assertSame(ClassroomSeeder::SELLER_RULES_VERSION, $course->fresh()->rules_version);

        $this->assertSame($content, $lesson->fresh()->content);
        $this->assertFalse($swapped->fresh()->is_active);
        $this->assertSame(1, $orders->questions()->where('question', 'ร้านกดรับแล้วแต่ยังไม่ได้ส่งของ ผู้ซื้อทำอะไรได้')->count());
    }

    public function test_agreement_page_and_lessons_show_real_values_without_leftover_tokens(): void
    {
        $this->get(route('seller-agreement'))->assertOk()->assertSee('ข้อตกลงผู้ขาย');
        $this->assertStringNotContainsString('[[', SellerAgreement::html());
        $this->get(route('terms-of-service'))->assertOk()->assertSee('/seller-agreement"', false);

        $data = require database_path('seeders/data/ClassroomSellerTraining.php');
        foreach ($data['module']['lessons'] as $lesson) {
            $this->assertStringNotContainsString('[[', app(ClassroomLiveText::class)->fill($lesson['content']), $lesson['title']);
        }
        foreach ($data['questions'] as $question) {
            $this->assertStringNotContainsString('[[', app(ClassroomLiveText::class)->fill($question[0].implode('', $question[1]).$question[3]), $question[0]);
        }
    }

    private function question(ClassroomCourse $course, string $text): ClassroomQuestion
    {
        return ClassroomQuestion::create([
            'course_id' => $course->id,
            'question' => $text,
            'choices' => ['ก', 'ข', 'ค', 'ง'],
            'correct_index' => 0,
            'explanation' => 'เดิม',
            'is_active' => true,
        ]);
    }
}
