<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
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
        $rules = array_column(ClassroomSeeder::gate('seller')['module']['lessons'], 'title');

        // ย้อนให้เป็นแบบก่อนแก้: ไม่มีบทกติกา และคลังข้อสอบเป็นชุดเก่า
        $course->lessons()->whereIn('title', $rules)->delete();
        $this->lesson($course, 'บทเดิม', 1);
        $course->questions()->delete();
        $course->update(['rules_version' => '2026-10']);
        $old = $this->question($course, 'ถ้าไม่มีไรเดอร์รับงานครบ 60 นาที จะเกิดอะไรขึ้น');
        $kept = $this->question($course, 'ข้อใดเป็นสินค้าที่ห้ามขาย');
        $admin = $this->question($course, 'ข้อที่แอดมินเพิ่มเอง');

        $orders = ClassroomCourse::where('seed_key', 'seller-orders-money')->firstOrFail();
        $lesson = $orders->lessons()->where('title', 'ไม่กดรับนานเกินไป จะเกิดอะไรขึ้น')->firstOrFail();
        $content = $lesson->content;
        $lesson->update(['title' => 'กติกาเวลาเตรียมของ 45 และ 90 นาที', 'content' => '- **ครบ 90 นาที** ระบบยกเลิก']);
        $orders->questions()->where('question', 'ร้านกดรับแล้วแต่ยังไม่ได้ส่งของ ผู้ซื้อทำอะไรได้')->delete();
        $swapped = $this->question($orders, 'ร้านเตรียมของเกิน 45 นาที (นับจากกดรับ) ผู้ซื้อทำอะไรได้');

        $this->runDataMigration(self::FILE);
        $this->runDataMigration(self::FILE);

        $this->assertSame(['บทเดิม', ...$fresh], $course->lessons()->orderBy('sort_order')->pluck('title')->all());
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

        $rules = require database_path('seeders/data/classroom/seller-rules.php');
        $lessons = [...ClassroomSeeder::gate('seller')['module']['lessons'], ...ClassroomSeeder::gate('rider')['module']['lessons'], ...$rules['modules'][0]['lessons']];
        foreach ($lessons as $lesson) {
            $this->assertStringNotContainsString('[[', app(ClassroomLiveText::class)->fill($lesson['content']), $lesson['title']);
        }
        $titles = array_column($lessons, 'title');
        foreach ([...ClassroomSeeder::gate('seller')['questions'], ...ClassroomSeeder::gate('rider')['questions'], ...$rules['exam']] as $question) {
            $this->assertStringNotContainsString('[[', $question[0].implode('', $question[1]).$question[3], $question[0]);
            $this->assertContains($question[5], $titles, $question[0]);
        }
    }

    /**
     * เจ้าของสั่ง 2026-12-27 "ลดเหลือ 10 ข้อ": คอร์สบังคับเหลือ 2 บท สอบ 10 ข้อ โดยไม่แตะของที่แอดมินเพิ่มเอง
     */
    public function test_gate_courses_are_shortened_to_two_lessons_and_ten_questions(): void
    {
        ClassroomCourse::query()->delete();
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        ClassroomCourse::where('seed_key', 'seller-rules')->delete();

        foreach (['seller' => 'พักร้าน กับ ปิดขายบางสินค้า', 'rider' => 'เว็บใช้สมัคร แอปใช้ทำงาน'] as $role => $oldLesson) {
            $course = ClassroomCourse::activeForRole($role);
            $course->lessons()->delete();
            $course->questions()->delete();
            $course->update(['question_count' => 15, 'pass_score' => 13]);
            $this->lesson($course, $oldLesson, 1);
            $this->lesson($course, 'บทที่แอดมินเพิ่มเอง', 2);
            if ($role === 'seller') {
                $this->lesson($course, 'ข้อตกลงผู้ขาย (อ่านก่อนสอบ)', 3, '[[seller.agreement]]');
            }
        }
        $seller = ClassroomCourse::activeForRole('seller');
        $rider = ClassroomCourse::activeForRole('rider');
        $old = $this->question($rider, 'หลังถ่ายรูปมาถึงแล้ว ต้องรออย่างน้อยกี่นาทีก่อนถ่ายรูปรอบสอง');
        $admin = $this->question($seller, 'ข้อที่แอดมินเพิ่มเอง');

        $this->runDataMigration('2026_12_27_210000_shorten_gate_courses_to_ten_questions.php');
        $this->runDataMigration('2026_12_27_210000_shorten_gate_courses_to_ten_questions.php');

        foreach ([[$seller, 21], [$rider, 20]] as [$course, $bank]) {
            $course->refresh();
            $this->assertSame([10, 8], [$course->question_count, $course->pass_score]);
            $required = array_column(ClassroomSeeder::gate($course->role)['module']['lessons'], 'title');
            $this->assertEqualsCanonicalizing([...$required, 'บทที่แอดมินเพิ่มเอง'], $course->activeLessons()->pluck('title')->all());
            $this->assertSame($required[0], $course->activeLessons()->first()->title);
            $this->assertSame($bank, $course->questions()->where('is_active', true)->count());
        }
        $this->assertFalse($old->fresh()->is_active);
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertStringContainsString('ร้านตลาดไทยพร้อม', $seller->lessons()->where('title', 'ข้อตกลงผู้ขาย (อ่านก่อนสอบ)')->sole()->content);
        $this->assertSame(1, ClassroomCourse::where('seed_key', 'seller-rules')->count());
    }

    private function lesson(ClassroomCourse $course, string $title, int $sort, string $content = 'เดิม'): void
    {
        ClassroomLesson::create(['course_id' => $course->id, 'title' => $title, 'type' => 'article', 'content' => $content, 'youtube_id' => '', 'duration_seconds' => 0, 'sort_order' => $sort, 'is_active' => true]);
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
