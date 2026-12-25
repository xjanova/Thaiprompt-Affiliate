<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomQuestion;
use App\Models\ClassroomXpEvent;
use App\Models\User;
use App\Services\Classroom\ClassroomPresenter;
use App\Services\Classroom\ClassroomQuizService;
use App\Services\Classroom\ClassroomRewardService;
use App\Services\Classroom\QuestionGrader;
use App\Services\Classroom\TrainingBadge;
use Database\Seeders\ClassroomCurriculumSeeder;
use Database\Seeders\ClassroomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * 👥 (2026-12-20) หลักสูตรแยกกลุ่ม ร้านค้า / ไรเดอร์ / ผู้ซื้อ / พาร์ทเนอร์ + เนื้อหาตั้งต้น + ตรรกะหลัก (XP/ข้อหลายคำตอบ)
 */
#[Group('classroom')]
class ClassroomAudienceCurriculumTest extends TestCase
{
    use BuildsClassroomFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetClassroom();
    }

    public function test_curriculum_seeds_every_audience_idempotently_and_fills_empty_role_courses(): void
    {
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();

        $general = ClassroomCourse::query()->general()->get();
        $this->assertSame(15, $general->count());
        $this->assertSame(['all' => 2, 'buyer' => 2, 'market' => 1, 'partner' => 4, 'rider' => 2, 'seller' => 4], $general->countBy('audience')->sortKeys()->all());
        $this->assertSame(15, $general->pluck('seed_key')->unique()->count());

        foreach ($general as $course) {
            $this->assertGreaterThan(0, $course->modules()->count(), $course->seed_key);
            $this->assertTrue($course->lessons()->where('type', 'article')->exists(), $course->seed_key);
            foreach ($course->lessons()->where('type', 'exercise')->get() as $exercise) {
                $this->assertGreaterThan(0, $exercise->exerciseQuestions()->count(), $exercise->title);
            }
            foreach ($course->questions()->get() as $q) {
                $this->assertTrue($q->isUsable(), $q->question);
            }
        }

        // คอร์สอบรมตามบทบาททั้ง 4 มีบทความให้เรียนแล้ว (ไม่มีแบบฝึกหัด — ใช้สอบท้ายคอร์ส)
        foreach (ClassroomCourse::ROLES as $role) {
            $roleCourse = ClassroomCourse::activeForRole($role);
            $this->assertNotNull($roleCourse, $role);
            $this->assertSame($role, $roleCourse->audienceKey());
            $this->assertGreaterThan(0, $roleCourse->activeLessons()->count(), $role);
            $this->assertFalse($roleCourse->lessons()->where('type', 'exercise')->exists(), $role);
            $this->assertTrue($roleCourse->hasExam(), $role);
        }
    }

    public function test_role_course_with_existing_lessons_is_not_touched(): void
    {
        $seller = $this->makeCourse('seller', ['audience' => 'seller']);
        $this->makeLesson($seller, 120);

        (new ClassroomCurriculumSeeder)->run();

        $this->assertSame(1, $seller->lessons()->count());
    }

    public function test_catalog_filters_by_audience_and_includes_courses_for_everyone(): void
    {
        $user = User::factory()->create();
        $forRider = $this->makeCourse('general', ['title' => 'ไรเดอร์มือใหม่', 'audience' => 'rider']);
        $forPartner = $this->makeCourse('general', ['title' => 'พาร์ทเนอร์มือใหม่', 'audience' => 'partner']);
        $forAll = $this->makeCourse('general', ['title' => 'ทุกคนเรียนได้', 'audience' => 'all']);
        foreach ([$forRider, $forPartner, $forAll] as $course) {
            $this->makeLesson($course, 0, ['type' => 'article', 'youtube_id' => '', 'content' => 'เนื้อหา']);
        }

        $presenter = app(ClassroomPresenter::class);
        $titles = collect($presenter->catalog($user, ['audience' => 'partner'])['courses'])->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['พาร์ทเนอร์มือใหม่', 'ทุกคนเรียนได้'], $titles);

        $catalog = $presenter->catalog($user);
        $this->assertCount(3, $catalog['courses']);
        $this->assertSame(['market', 'seller', 'rider', 'buyer', 'partner'], array_column($catalog['audiences'], 'key'));
        $partner = collect($catalog['audiences'])->firstWhere('key', 'partner');
        $this->assertSame(2, $partner['course_count'], 'นับคอร์สของกลุ่ม + คอร์สทุกคน');

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/classroom/catalog?audience=rider')
            ->assertOk()
            ->assertJsonCount(2, 'data.courses')
            ->assertJsonPath('data.audiences.2.label', 'ไรเดอร์');
    }

    public function test_partner_is_a_training_role_with_its_own_badge(): void
    {
        $partner = $this->makeCourse('partner');
        $user = User::factory()->create();

        $this->assertTrue($partner->isRoleTraining());
        $this->assertSame('พาร์ทเนอร์', $partner->roleLabel());
        $this->assertSame('ผ่านการอบรมพาร์ทเนอร์', TrainingBadge::label('partner'));
        $this->assertArrayHasKey('partner', TrainingBadge::allFor($user));

        $roles = array_column(app(ClassroomPresenter::class)->courseList($user), 'role');
        $this->assertContains('partner', $roles);
    }

    public function test_multiple_answer_exam_question_needs_exact_set(): void
    {
        $this->assertTrue(QuestionGrader::isCorrect([0, 2], [2, 0]));
        $this->assertFalse(QuestionGrader::isCorrect([0], [0, 2]));
        $this->assertFalse(QuestionGrader::isCorrect([0, 1, 2], [0, 2]));
        $this->assertSame([1, 3], QuestionGrader::normalize(['3', 1, 9, 'x', 1], 4, true));
        $this->assertSame([2], QuestionGrader::normalize(2, 4, true), 'แอปรุ่นเก่าส่งตัวเลขตัวเดียว');
        $this->assertNull(QuestionGrader::normalize([], 4, true));

        [$course, $user] = $this->readyCourse('general', ['question_count' => 1, 'pass_score' => 1]);
        ClassroomQuestion::query()->where('course_id', $course->id)->delete();
        $question = ClassroomQuestion::create([
            'course_id' => $course->id,
            'question' => 'ข้อใดถูกบ้าง',
            'type' => 'multiple',
            'choices' => ['ก', 'ข', 'ค', 'ง'],
            'correct_index' => 0,
            'correct_indexes' => [0, 2],
            'is_active' => true,
        ]);

        $quiz = app(ClassroomQuizService::class);
        $attempt = $quiz->start($user, $course);
        $order = $attempt->choice_order[(string) $question->id];
        $shownCorrect = [array_search(0, $order, true), array_search(2, $order, true)];

        $result = $quiz->submit($user, $attempt->id, [(string) $question->id => $shownCorrect]);
        $this->assertTrue($result['attempt']->passed);
        $this->assertTrue($result['completion']['course_completed']);
        $this->assertNotNull($result['completion']['certificate']);
    }

    public function test_exercise_questions_never_appear_in_the_course_exam(): void
    {
        [$course, $user] = $this->readyCourse('general', ['question_count' => 10, 'pass_score' => 1]);
        $exercise = $this->makeLesson($course, 0, ['type' => 'exercise', 'youtube_id' => '']);
        $this->completeLesson($user, $exercise);
        $exQuestion = ClassroomQuestion::create([
            'course_id' => $course->id,
            'lesson_id' => $exercise->id,
            'question' => 'ข้อแบบฝึกหัด',
            'choices' => ['ใช่', 'ไม่ใช่'],
            'correct_index' => 0,
            'is_active' => true,
        ]);

        $attempt = app(ClassroomQuizService::class)->start($user, $course);
        $this->assertNotContains((int) $exQuestion->id, $attempt->questionIds());
    }

    public function test_xp_is_granted_once_per_source_and_level_math(): void
    {
        $user = User::factory()->create();
        $rewards = app(ClassroomRewardService::class);

        $this->assertTrue($rewards->grantXp($user, ClassroomXpEvent::SOURCE_LESSON, 77, 10));
        $this->assertFalse($rewards->grantXp($user, ClassroomXpEvent::SOURCE_LESSON, 77, 10));
        $this->assertSame(10, $rewards->totalXp($user));

        $this->assertSame(1, ClassroomRewardService::levelFor(99)['level']);
        $this->assertSame(2, ClassroomRewardService::levelFor(100)['level']);
        $this->assertSame(3, ClassroomRewardService::levelFor(300)['level']);
        $this->assertSame(3, ClassroomRewardService::longestRun(['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-05']));
        $this->assertSame('สมชาย ใ.', ClassroomRewardService::shortName('สมชาย ใจดี'));
    }

    public function test_passing_old_role_course_exam_still_certifies_and_counts_attempts(): void
    {
        [$course, $user] = $this->readyCourse('rider');
        $this->passQuiz($user, $course)->assertOk();

        $this->assertNotNull(TrainingBadge::for($user, 'rider'));
        $this->assertSame(1, ClassroomAttempt::query()->where('user_id', $user->id)->where('passed', true)->count());
        $this->assertSame(ClassroomLesson::TYPE_VIDEO, $course->activeLessons()->first()->lessonType());
    }
}
