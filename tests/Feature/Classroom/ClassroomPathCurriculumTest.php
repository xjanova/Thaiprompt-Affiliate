<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomQuestion;
use App\Models\User;
use App\Services\Classroom\ClassroomLiveText;
use App\Services\Classroom\ClassroomPresenter;
use App\Services\IncomePlanRates;
use Database\Seeders\ClassroomCurriculumSeeder;
use Database\Seeders\ClassroomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * 🧭 (2026-12-25) หลักสูตรชุดเส้นทางเศรษฐี + เครื่องมือ: ตัวเลขดึงจากค่าจริง ลิงก์ไปหน้าที่มีจริง ไม่สัญญารายได้
 */
#[Group('classroom')]
class ClassroomPathCurriculumTest extends TestCase
{
    use BuildsClassroomFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetClassroom();
    }

    /**
     * บทความทุกบทของชุดใหม่ [คีย์หลักสูตร => [ชื่อบท => เนื้อหา]]
     *
     * @return array<string, array<string, string>>
     */
    private function articles(): array
    {
        $out = [];
        foreach (ClassroomCurriculumSeeder::curricula() as $course) {
            if (! in_array($course['seed_key'], ClassroomCurriculumSeeder::PATH_COURSES, true)) {
                continue;
            }
            foreach ($course['modules'] as $module) {
                foreach ($module['lessons'] as $lesson) {
                    if ($lesson['type'] === 'article') {
                        $out[$course['seed_key']][$lesson['title']] = $lesson['content'];
                    }
                }
            }
        }

        return $out;
    }

    public function test_every_live_figure_and_page_link_in_the_lessons_resolves(): void
    {
        $values = app(ClassroomLiveText::class)->values();
        $this->assertNotEmpty($values);
        $used = $links = 0;

        foreach ($this->articles() as $key => $articles) {
            foreach ($articles as $title => $content) {
                preg_match_all('/\[\[(.*?)\]\]/', $content, $m);
                foreach ($m[1] as $token) {
                    $this->assertArrayHasKey($token, $values, "{$key} · {$title} เรียกค่า [[{$token}]] ที่ไม่มี");
                    $this->assertNotSame('', trim($values[$token]), $token);
                    $used++;
                }

                preg_match_all('/\]\((.*?)\)/', $content, $m);
                foreach ($m[1] as $target) {
                    $this->assertMatchesRegularExpression('/^page:[a-z0-9._-]+(\?[a-z0-9=&_-]*)?$/', $target, "{$key} · {$title}");
                    $route = explode('?', substr($target, 5))[0];
                    $this->assertTrue(Route::has($route), "{$key} · {$title} ลิงก์ไปหน้าที่ไม่มี: {$route}");
                    $this->assertContains('GET', Route::getRoutes()->getByName($route)->methods(), $route);
                    $this->assertStringStartsWith('http', route($route));
                    $links++;
                }

                $html = (new ClassroomLesson(['type' => 'article', 'content' => $content]))->contentHtml();
                $this->assertStringNotContainsString('[[', $html, "{$key} · {$title}");
                $this->assertStringNotContainsString('page:', $html, "{$key} · {$title}");
                $this->assertStringNotContainsString('| ---', $html, "{$key} · {$title} ตารางไม่ขึ้น");
            }
        }

        $this->assertGreaterThan(40, $used);
        $this->assertGreaterThan(50, $links);
    }

    public function test_lessons_follow_the_money_and_tone_rules(): void
    {
        foreach (ClassroomCurriculumSeeder::curricula() as $course) {
            if (! in_array($course['seed_key'], ClassroomCurriculumSeeder::PATH_COURSES, true)) {
                continue;
            }
            $text = json_encode($course, JSON_UNESCAPED_UNICODE);

            // ไม่ใช้อีโมจิ ไม่เปิดเผยส่วนแบ่งภายใน ไม่พูดถึงบริการที่เลิกแล้ว
            $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $text, $course['seed_key']);
            $this->assertStringNotContainsString('CEO', $text, $course['seed_key']);
            $this->assertStringNotContainsString('ซอฟต์แวร์', $text, $course['seed_key']);

            // อัตราเงินห้ามพิมพ์ลงบทเรียนตรง ๆ (0% = คำว่าฟรี ไม่ใช่อัตราที่แอดมินตั้ง)
            foreach ($course['modules'] as $module) {
                foreach ($module['lessons'] as $lesson) {
                    preg_match_all('/(\d+(?:\.\d+)?)\s?%/u', $lesson['content'] ?? '', $m);
                    $this->assertSame([], array_values(array_diff($m[1], ['0'])), $lesson['title']);
                }
            }
            $this->assertGreaterThanOrEqual($course['exam_question_count'], count($course['exam']), $course['seed_key']);
        }
    }

    public function test_live_text_uses_current_rates_and_leaves_plain_content_alone(): void
    {
        $rates = app(IncomePlanRates::class)->all();
        $html = (new ClassroomLesson(['type' => 'article', 'content' => "ตลาดสด [[shop.fresh]]\n\n[[shop.packages]]\n\n[ลิงก์แนะนำ](page:user.mlm.referral) [จำลอง](page:user.mlm.income-simulator?role=shop)"]))->contentHtml();

        $this->assertStringContainsString('ตลาดสด '.rtrim(rtrim(number_format($rates['shop']['fresh_rate'], 2), '0'), '.').'%', $html);
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('href="'.route('user.mlm.referral').'"', $html);
        $this->assertStringContainsString('href="'.route('user.mlm.income-simulator').'?role=shop"', $html);

        // หน้าที่ไม่มีแล้ว / ต้องใส่พารามิเตอร์ = เหลือข้อความ · เครื่องหมายที่ไม่รู้จัก = ข้อความกลาง · ลิงก์อันตรายยังถูกตัด
        $html = (new ClassroomLesson(['type' => 'article', 'content' => '[ก](page:no.such.page) [ข](page:user.tickets.show) [[no.such.token]] [ค](javascript:alert(1))']))->contentHtml();
        $this->assertStringNotContainsString('href="http', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('ตามอัตราล่าสุดในหน้าจำลองรายได้', $html);

        // บทเรียนเดิมที่ไม่มีเครื่องหมาย ต้องได้ผลเหมือนเดิม
        $plain = "## หัวข้อ\n\nเนื้อหา [เว็บ](https://example.com) และ [วงเล็บ] ธรรมดา";
        $this->assertSame($plain, app(ClassroomLiveText::class)->fill($plain));
    }

    public function test_exercise_answers_are_not_all_the_first_choice_and_old_rows_are_spread_once(): void
    {
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();

        $single = ClassroomQuestion::query()->whereNotNull('lesson_id')->where('type', 'single')->get();
        $first = $single->where('correct_index', 0)->count();
        $this->assertLessThan($single->count() * 0.45, $first, 'คำตอบที่ถูกยังกองอยู่ข้อแรก');

        // จำลองข้อที่ใส่ไว้ก่อนวันนี้: ลำดับตามไฟล์ คำตอบข้อแรก
        [$text, $choices, $correct] = collect(ClassroomCurriculumSeeder::curricula()[0]['modules'])
            ->flatMap(fn ($m) => $m['lessons'])->flatMap(fn ($l) => $l['questions'] ?? [])
            ->first(fn ($q) => ($q[4] ?? 'single') === 'single' && ClassroomCurriculumSeeder::spreadChoices($q[0], $q[1], [$q[2]])[0] !== $q[1]);
        $row = ClassroomQuestion::query()->whereNotNull('lesson_id')->where('question', $text)->firstOrFail();
        $answer = $choices[$correct];
        $row->update(['choices' => $choices, 'correct_index' => $correct]);

        $this->assertSame(1, ClassroomCurriculumSeeder::spreadExistingExercises());
        $row->refresh();
        $this->assertNotSame($choices, $row->choices);
        $this->assertSame($answer, $row->choices[$row->correct_index], 'คำตอบที่ถูกต้องยังเป็นข้อเดิม');
        $this->assertSame(0, ClassroomCurriculumSeeder::spreadExistingExercises(), 'รันซ้ำไม่เปลี่ยนอะไร');

        // แอดมินแก้ตัวเลือกแล้ว = ไม่แตะ
        $row->update(['choices' => ['แอดมินแก้', ...array_slice($choices, 1)], 'correct_index' => 0]);
        $this->assertSame(0, ClassroomCurriculumSeeder::spreadExistingExercises());
    }

    public function test_seeded_courses_have_covers_and_the_path_course_leads_the_catalog(): void
    {
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        $user = User::factory()->create(['role' => 'user']);

        $courses = app(ClassroomPresenter::class)->catalog($user)['courses'];
        $this->assertSame('เส้นทางเศรษฐี: หัวใจธุรกิจไทยพร้อม', $courses[0]['title']);
        foreach ($courses as $course) {
            $this->assertStringContainsString('/images/classroom/covers/', (string) $course['cover_url'], $course['title']);
        }

        // รูปที่แอดมินใส่เองมาก่อนเสมอ
        $course = ClassroomCourse::query()->where('seed_key', 'path-heart')->firstOrFail();
        $course->update(['cover_url' => 'https://cdn.example.com/a.jpg']);
        $this->assertSame('https://cdn.example.com/a.jpg', $course->coverImageUrl());
        $this->assertNull((new ClassroomCourse(['seed_key' => '../../x']))->coverImageUrl());
    }
}
