<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomBadge;
use App\Models\ClassroomCategory;
use App\Models\ClassroomCertificate;
use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\ClassroomQuestion;
use App\Models\ClassroomXpEvent;
use App\Models\User;
use App\Services\Classroom\ClassroomPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * 🎓 หลักสูตรครบชุดบนเว็บสมาชิก (/user/classroom/*) + หน้าตรวจสอบใบประกาศสาธารณะ (/classroom/verify/{code})
 *
 * - แคตตาล็อกหลักสูตรทั่วไป (role = general) + กรองหมวด/คำค้น
 * - กด "เริ่มเรียน" = ลงทะเบียน แล้วพาไปบทแรก
 * - บทความ: กดจบเร็วเกิน = 422 READ_TOO_FAST · ครบเวลาแล้วจบบท + ได้ XP (ไม่ใช่เงิน)
 * - แบบฝึกหัด: หน้าไม่มีเฉลยก่อนส่ง · ส่งผ่าน = จบบท + ได้เฉลยรายข้อ
 * - หลักสูตรไม่มีสอบ เรียนครบ = จบหลักสูตร + ใบประกาศ → ตรวจสอบได้ที่หน้าสาธารณะ · หน้าพิมพ์ของคนอื่น = 404
 * - ข้อสอบเลือกได้หลายคำตอบ / ถูก-ผิด บนหน้าเว็บ · หน้าความสำเร็จแสดงตรา + อันดับ XP
 */
#[Group('classroom')]
class ClassroomLmsWebTest extends TestCase
{
    use BuildsClassroomFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class);
        Http::fake();
        Cache::flush();
        $this->resetClassroom();
        $this->freezeClock('2026-12-20 10:00:00');
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function member(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => 'user', 'kyc_status' => 'approved'], $attributes));
    }

    /**
     * หลักสูตรทั่วไป (role = general) — ไม่มีข้อสอบท้ายคอร์สจนกว่าจะเพิ่มเอง
     */
    private function generalCourse(array $overrides = []): ClassroomCourse
    {
        return $this->makeCourse('general', array_merge([
            'title' => 'หลักสูตรทั่วไปทดสอบ',
            'level' => 'beginner',
            'xp_reward' => 50,
            'certificate_enabled' => true,
        ], $overrides));
    }

    private function articleLesson(ClassroomCourse $course, int $minRead = 30, array $overrides = []): ClassroomLesson
    {
        return $this->makeLesson($course, 0, array_merge([
            'type' => 'article',
            'youtube_id' => '',
            'content' => "## หัวข้อบทความทดสอบ\n\nเนื้อหาบทความสำหรับทดสอบ\n\n<script>alert(1)</script>",
            'min_read_seconds' => $minRead,
            'xp_reward' => 15,
        ], $overrides));
    }

    /**
     * แบบฝึกหัด 3 ข้อ: เลือกตอบ 1 ข้อ (ถูก = 1) · เลือกได้หลายข้อ (ถูก = 0,2) · ถูก/ผิด (ถูก = 0)
     *
     * @return array{0: ClassroomLesson, 1: array<int, ClassroomQuestion>}
     */
    private function exerciseLesson(ClassroomCourse $course): array
    {
        $lesson = $this->makeLesson($course, 0, [
            'type' => 'exercise',
            'youtube_id' => '',
            'pass_percent' => 60,
            'xp_reward' => 20,
        ]);

        $questions = [
            ClassroomQuestion::create([
                'course_id' => $course->id, 'lesson_id' => $lesson->id, 'type' => 'single',
                'question' => 'แบบฝึกหัดข้อเดี่ยว', 'choices' => ['ผิด ก', 'ถูก', 'ผิด ข'],
                'correct_index' => 1, 'explanation' => 'คำอธิบายแบบฝึกหัดข้อหนึ่ง', 'is_active' => true,
            ]),
            ClassroomQuestion::create([
                'course_id' => $course->id, 'lesson_id' => $lesson->id, 'type' => 'multiple',
                'question' => 'แบบฝึกหัดหลายคำตอบ', 'choices' => ['ถูก ก', 'ผิด ก', 'ถูก ข', 'ผิด ข'],
                'correct_index' => 0, 'correct_indexes' => [0, 2], 'explanation' => 'คำอธิบายแบบฝึกหัดข้อสอง', 'is_active' => true,
            ]),
            ClassroomQuestion::create([
                'course_id' => $course->id, 'lesson_id' => $lesson->id, 'type' => 'true_false',
                'question' => 'แบบฝึกหัดถูกผิด', 'choices' => ['ถูก', 'ผิด'],
                'correct_index' => 0, 'explanation' => 'คำอธิบายแบบฝึกหัดข้อสาม', 'is_active' => true,
            ]),
        ];

        return [$lesson, $questions];
    }

    private function assertNovaPage(string $html): void
    {
        $this->assertStringContainsString('nvm-body', $html);
        $this->assertStringContainsString('theme-nova/member/classroom-video.css', $html);
        $this->assertStringNotContainsString('tp-card', $html);
        $this->assertStringNotContainsString('fas fa-', $html);
    }

    public function test_index_lists_general_catalog_with_category_chips_and_search(): void
    {
        $category = ClassroomCategory::create(['name' => 'หมวดทดสอบหน้าเว็บ', 'slug' => 'web-test-category', 'icon' => '🧪', 'sort_order' => 99, 'is_active' => true]);
        $marketing = $this->generalCourse(['title' => 'หลักสูตรการตลาดออนไลน์ทดสอบ', 'category_id' => $category->id]);
        $this->articleLesson($marketing);
        $other = $this->generalCourse(['title' => 'หลักสูตรเรื่องอื่นทดสอบ']);
        $this->articleLesson($other);
        $user = $this->member();

        $page = $this->actingAs($user)->get(route('user.classroom.index'))->assertOk()
            ->assertSee('หลักสูตรการตลาดออนไลน์ทดสอบ')
            ->assertSee('หลักสูตรเรื่องอื่นทดสอบ')
            ->assertSee('หมวดทดสอบหน้าเว็บ')
            ->assertSee(route('user.classroom.course', $marketing->id), false)
            ->assertSee(route('user.classroom.achievements'), false)
            ->assertDontSee('ยังไม่มีคอร์สเปิดสอน');
        $this->assertNovaPage($page->getContent());

        $this->actingAs($user)->get(route('user.classroom.index', ['category' => 'web-test-category']))->assertOk()
            ->assertSee('หลักสูตรการตลาดออนไลน์ทดสอบ')
            ->assertDontSee('หลักสูตรเรื่องอื่นทดสอบ');

        $this->actingAs($user)->get(route('user.classroom.index', ['q' => 'การตลาด']))->assertOk()
            ->assertSee('หลักสูตรการตลาดออนไลน์ทดสอบ')
            ->assertDontSee('หลักสูตรเรื่องอื่นทดสอบ');

        $this->actingAs($user)->get(route('user.classroom.index', ['q' => 'ไม่มีคอร์สนี้แน่นอน']))->assertOk()
            ->assertSee('ไม่พบหลักสูตรที่ตรงกับการค้นหา');
    }

    public function test_enroll_redirects_to_first_lesson_and_course_shows_continue(): void
    {
        $course = $this->generalCourse(['title' => 'หลักสูตรลงทะเบียนทดสอบ']);
        $first = $this->articleLesson($course, 0, ['title' => 'บทความแรกของหลักสูตร']);
        $this->articleLesson($course, 0, ['title' => 'บทความที่สองของหลักสูตร']);
        $user = $this->member();

        $coursePage = $this->actingAs($user)->get(route('user.classroom.course', $course->id))->assertOk()
            ->assertSee('บทความแรกของหลักสูตร')
            ->assertSee('เริ่มเรียน')
            ->assertSee(route('user.classroom.enroll', $course->id), false);
        $this->assertNovaPage($coursePage->getContent());

        $this->actingAs($user)->post(route('user.classroom.enroll', $course->id))
            ->assertRedirect(route('user.classroom.lesson', $first->id));
        $this->assertTrue(ClassroomEnrollment::query()->where('user_id', $user->id)->where('course_id', $course->id)->exists());

        $this->actingAs($user)->get(route('user.classroom.course', $course->id))->assertOk()
            ->assertSee('เรียนต่อ')
            ->assertDontSee(route('user.classroom.enroll', $course->id), false);

        $this->actingAs($user)->get(route('user.classroom.my'))->assertOk()->assertSee('หลักสูตรลงทะเบียนทดสอบ');

        $closed = $this->generalCourse(['is_active' => false]);
        $this->actingAs($user)->post(route('user.classroom.enroll', $closed->id))->assertNotFound();
    }

    public function test_article_cannot_complete_too_fast_then_completes_and_grants_xp(): void
    {
        $course = $this->generalCourse();
        $lesson = $this->articleLesson($course, 30);
        $this->articleLesson($course, 0); // บทที่สอง — คอร์สยังไม่จบหลังบทแรก
        $user = $this->member();

        $page = $this->actingAs($user)->get(route('user.classroom.lesson', $lesson->id))->assertOk()
            ->assertSee('<h2>หัวข้อบทความทดสอบ</h2>', false)
            ->assertSee('อ่านจบแล้ว')
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->assertNovaPage($page->getContent());
        // URL ปุ่ม "อ่านจบแล้ว" อยู่ใน config ของหน้า (Js::from escape เครื่องหมาย /)
        $this->assertMatchesRegularExpression('#lessons\\\\*/'.$lesson->id.'\\\\*/complete#', $page->getContent());

        $this->actingAs($user)->postJson(route('user.classroom.lesson.complete', $lesson->id))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'READ_TOO_FAST')
            ->assertJsonPath('data.wait_seconds', 30);
        $this->assertNull(ClassroomLessonProgress::query()->where('user_id', $user->id)->where('lesson_id', $lesson->id)->value('completed_at'));

        $this->travel(31)->seconds();

        $this->actingAs($user)->postJson(route('user.classroom.lesson.complete', $lesson->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.course_completed', false);

        $this->assertNotNull(ClassroomLessonProgress::query()->where('user_id', $user->id)->where('lesson_id', $lesson->id)->value('completed_at'));
        $this->assertDatabaseHas('classroom_xp_events', [
            'user_id' => $user->id,
            'source' => ClassroomXpEvent::SOURCE_LESSON,
            'source_id' => $lesson->id,
            'xp' => 15,
        ]);

        // กดซ้ำไม่ได้ XP เพิ่ม
        $this->actingAs($user)->postJson(route('user.classroom.lesson.complete', $lesson->id))
            ->assertOk()->assertJsonPath('data.xp_awarded', 0);
        $this->assertSame(1, ClassroomXpEvent::query()->where('user_id', $user->id)->where('source', 'lesson')->where('source_id', $lesson->id)->count());
    }

    public function test_exercise_page_hides_answers_and_passing_submit_completes_lesson(): void
    {
        $course = $this->generalCourse();
        [$lesson, $questions] = $this->exerciseLesson($course);
        $this->articleLesson($course, 0); // อีกบท — คอร์สยังไม่จบ
        $user = $this->member();

        $page = $this->actingAs($user)->get(route('user.classroom.lesson', $lesson->id))->assertOk()
            ->assertSee('แบบฝึกหัดหลายคำตอบ')
            ->assertSee('name="answers['.$questions[1]->id.'][]"', false)
            ->assertSee('type="checkbox"', false)
            ->assertSee('name="answers['.$questions[2]->id.']"', false);
        $html = $page->getContent();
        $this->assertNovaPage($html);
        $this->assertStringNotContainsString('correct_index', $html);
        $this->assertStringNotContainsString('คำอธิบายแบบฝึกหัดข้อหนึ่ง', $html);

        // ตอบผิดทุกข้อ → ไม่ผ่าน ยังไม่จบบท
        $this->actingAs($user)->postJson(route('user.classroom.lesson.exercise', $lesson->id), ['answers' => [
            (string) $questions[0]->id => 0,
            (string) $questions[1]->id => [1],
            (string) $questions[2]->id => 1,
        ]])->assertOk()
            ->assertJsonPath('data.passed', false)
            ->assertJsonPath('data.lesson_completed', false);

        // ตอบถูกทุกข้อ → ผ่าน + จบบท + เฉลยรายข้อ (HTML จากเซิร์ฟเวอร์)
        $response = $this->actingAs($user)->postJson(route('user.classroom.lesson.exercise', $lesson->id), ['answers' => [
            (string) $questions[0]->id => 1,
            (string) $questions[1]->id => [0, 2],
            (string) $questions[2]->id => 0,
        ]])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.score', 3)
            ->assertJsonPath('data.lesson_completed', true);

        $this->assertStringContainsString('คำอธิบายแบบฝึกหัดข้อสอง', (string) $response->json('html'));
        $this->assertNotNull(ClassroomLessonProgress::query()->where('user_id', $user->id)->where('lesson_id', $lesson->id)->value('completed_at'));
        $this->assertDatabaseHas('classroom_xp_events', ['user_id' => $user->id, 'source' => 'lesson', 'source_id' => $lesson->id, 'xp' => 20]);

        // ส่งคำตอบผิดรูปแบบ
        $this->actingAs($user)->postJson(route('user.classroom.lesson.exercise', $lesson->id), ['answers' => 'x'])
            ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_course_without_exam_completes_issues_certificate_and_verifies_publicly(): void
    {
        $course = $this->generalCourse(['title' => 'หลักสูตรจบได้ไม่ต้องสอบ']);
        $lesson = $this->articleLesson($course, 0);
        $owner = $this->member(['name' => 'สมหญิง ทดสอบใบประกาศ']);

        $this->actingAs($owner)->get(route('user.classroom.lesson', $lesson->id))->assertOk();
        $this->actingAs($owner)->postJson(route('user.classroom.lesson.complete', $lesson->id))
            ->assertOk()
            ->assertJsonPath('data.course_completed', true);

        $cert = ClassroomCertificate::query()->where('user_id', $owner->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertSame('หลักสูตรจบได้ไม่ต้องสอบ', $cert->course_title);
        $this->assertNotNull(ClassroomEnrollment::query()->where('user_id', $owner->id)->where('course_id', $course->id)->value('completed_at'));

        // หน้าคอร์ส / ใบประกาศของฉัน / หน้าพิมพ์ของเจ้าของ
        $this->actingAs($owner)->get(route('user.classroom.course', $course->id))->assertOk()
            ->assertSee(route('user.classroom.certificate', $cert->code), false);
        $this->actingAs($owner)->get(route('user.classroom.certificates'))->assertOk()
            ->assertSee('หลักสูตรจบได้ไม่ต้องสอบ')
            ->assertSee($cert->code);
        $this->actingAs($owner)->get(route('user.classroom.certificate', $cert->code))->assertOk()
            ->assertSee('สมหญิง ทดสอบใบประกาศ')
            ->assertSee($cert->code)
            ->assertSee(route('classroom.verify', $cert->code), false)
            ->assertSee('theme-nova/member/classroom-certificate.css', false);

        // คนอื่นเปิดหน้าพิมพ์ไม่ได้
        $stranger = $this->member();
        $this->actingAs($stranger)->get(route('user.classroom.certificate', $cert->code))->assertNotFound();

        // หน้าตรวจสอบสาธารณะ (ไม่ล็อกอิน)
        $this->app['auth']->forgetGuards();
        $this->get(route('classroom.verify', $cert->code))->assertOk()
            ->assertSee('สมหญิง ทดสอบใบประกาศ')
            ->assertSee('หลักสูตรจบได้ไม่ต้องสอบ')
            ->assertSee($cert->code);
        $this->get(route('classroom.verify', strtolower($cert->code)))->assertOk()->assertSee('หลักสูตรจบได้ไม่ต้องสอบ');
        $this->get(route('classroom.verify', 'TPC-NONE-0000'))->assertNotFound()->assertSee('ไม่พบใบประกาศ');
        $this->get('/classroom/verify/'.urlencode('<x>'))->assertNotFound();
    }

    public function test_quiz_supports_multiple_and_true_false_and_result_shows_certificate(): void
    {
        $course = $this->generalCourse(['title' => 'หลักสูตรมีสอบหลายแบบ', 'question_count' => 2, 'pass_score' => 2, 'retry_cooldown_seconds' => 0]);
        $lesson = $this->articleLesson($course, 0);
        $multi = ClassroomQuestion::create([
            'course_id' => $course->id, 'type' => 'multiple', 'question' => 'ข้อสอบหลายคำตอบ',
            'choices' => ['ใช่ ก', 'ไม่ใช่ ก', 'ใช่ ข', 'ไม่ใช่ ข'], 'correct_index' => 0, 'correct_indexes' => [0, 2],
            'explanation' => 'คำอธิบายข้อสอบหลายคำตอบ', 'is_active' => true,
        ]);
        $trueFalse = ClassroomQuestion::create([
            'course_id' => $course->id, 'type' => 'true_false', 'question' => 'ข้อสอบถูกผิด',
            'choices' => ['ถูก', 'ผิด'], 'correct_index' => 0, 'explanation' => 'คำอธิบายข้อสอบถูกผิด', 'is_active' => true,
        ]);
        $user = $this->member();
        $this->completeLesson($user, $lesson);

        $this->actingAs($user)->post(route('user.classroom.quiz.start', $course->id))->assertRedirect();
        $attempt = ClassroomAttempt::query()->where('user_id', $user->id)->latest('id')->firstOrFail();

        $quizPage = $this->actingAs($user)->get(route('user.classroom.attempt', $attempt->id))->assertOk()
            ->assertSee('name="answers['.$multi->id.'][]"', false)
            ->assertSee('type="checkbox"', false)
            ->assertSee('name="answers['.$trueFalse->id.']"', false);
        $this->assertStringNotContainsString('correct_index', $quizPage->getContent());

        // หาตำแหน่งที่ถูกจากข้อความ (ตัวเลือกถูกสลับต่อชุด)
        $quiz = app(ClassroomPresenter::class)->attemptQuestions($attempt);
        $answers = [];
        foreach ($quiz['questions'] as $q) {
            if ((int) $q['id'] === (int) $multi->id) {
                $answers[(string) $q['id']] = array_values(array_map('strval', array_keys(array_filter($q['choices'], fn ($c) => str_starts_with($c, 'ใช่ ')))));
            } else {
                $answers[(string) $q['id']] = (string) array_search('ถูก', $q['choices'], true);
            }
        }

        $this->actingAs($user)->post(route('user.classroom.attempt.submit', $attempt->id), ['answers' => $answers])
            ->assertRedirect(route('user.classroom.result', $attempt->id));

        $attempt->refresh();
        $this->assertTrue((bool) $attempt->passed);
        $cert = ClassroomCertificate::query()->where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail();

        $result = $this->actingAs($user)->get(route('user.classroom.result', $attempt->id))->assertOk()
            ->assertSee('สอบผ่านแล้ว')
            ->assertSee('คำอธิบายข้อสอบหลายคำตอบ')
            ->assertSee('ข้อนี้มีคำตอบที่ถูกมากกว่า 1 ข้อ')
            ->assertSee(route('user.classroom.certificate', $cert->code), false)
            ->assertSee('ยินดีด้วย! คุณเรียนจบหลักสูตรนี้แล้ว');
        $this->assertNovaPage($result->getContent());
    }

    public function test_achievements_page_shows_badges_and_leaderboard(): void
    {
        ClassroomBadge::create([
            'key' => 'web-test-badge', 'name' => 'ตราทดสอบหน้าเว็บ', 'description' => 'ตราสำหรับเทสต์',
            'icon' => '🧪', 'color' => 'teal', 'rule' => 'lessons_completed', 'threshold' => 99,
            'xp_reward' => 0, 'is_active' => true, 'sort_order' => 999,
        ]);
        $user = $this->member(['name' => 'นักเรียน ทดสอบ']);
        ClassroomXpEvent::create(['user_id' => $user->id, 'source' => 'lesson', 'source_id' => 987654, 'xp' => 40, 'note' => 'ทดสอบ']);

        $page = $this->actingAs($user)->get(route('user.classroom.achievements'))->assertOk()
            ->assertSee('ตราทดสอบหน้าเว็บ')
            ->assertSee('0/99')
            ->assertSee('อันดับ XP 30 วันล่าสุด')
            ->assertSee('นักเรียน ท.')
            ->assertSee('is-me', false);
        $this->assertNovaPage($page->getContent());
    }

    public function test_new_pages_require_login(): void
    {
        foreach (['user.classroom.my', 'user.classroom.achievements', 'user.classroom.certificates'] as $name) {
            $this->get(route($name))->assertRedirect();
        }
        $this->get(route('user.classroom.certificate', 'TPC-AAAA-BBBB'))->assertRedirect();
    }
}
