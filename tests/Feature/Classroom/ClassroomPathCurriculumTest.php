<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomQuestion;
use App\Models\User;
use App\Services\Classroom\ClassroomLiveText;
use App\Services\Classroom\ClassroomPaths;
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
                    // ภาพประกอบต้องมีไฟล์จริง (ไม่มีไฟล์ = ภาพหายเงียบ ๆ) · เว็บภายนอกมีได้เฉพาะเครื่องมือที่สอน
                    if (str_starts_with($target, 'shot:')) {
                        $this->assertFileExists(public_path('images/classroom/'.substr($target, 5).'.webp'), "{$key} · {$title}");

                        continue;
                    }
                    if ($target === 'https://www.meta.ai/') {
                        continue;
                    }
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
                $this->assertStringNotContainsString('shot:', $html, "{$key} · {$title}");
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
        $html = (new ClassroomLesson(['type' => 'article', 'content' => "ตลาดไทยพร้อม [[shop.fresh]]\n\n[[shop.packages]]\n\n[ลิงก์แนะนำ](page:user.mlm.referral) [จำลอง](page:user.mlm.income-simulator?role=shop)"]))->contentHtml();

        $this->assertStringContainsString('ตลาดไทยพร้อม '.rtrim(rtrim(number_format($rates['shop']['fresh_rate'], 2), '0'), '.').'%', $html);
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

    public function test_learning_map_orders_courses_by_goal_and_follows_progress(): void
    {
        $seeds = array_column(ClassroomCurriculumSeeder::curricula(), 'seed_key');
        foreach (ClassroomPaths::PATHS as $key => $path) {
            $this->assertSame([], array_diff($path['courses'], $seeds), $key.' มีหลักสูตรที่ไม่ได้อยู่ในชุดตั้งต้น');
            $this->assertFileExists(public_path('images/classroom/icons/'.$path['icon'].'.webp'));
        }

        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        $user = User::factory()->create(['role' => 'user']);
        $service = app(ClassroomPaths::class);
        $courses = fn () => app(ClassroomPresenter::class)->catalog($user)['courses'];

        $paths = $service->build($courses());
        $this->assertSame(['partner', 'market', 'seller', 'rider', 'buyer'], array_keys($paths));
        $this->assertSame('เส้นทางเศรษฐี: หัวใจธุรกิจไทยพร้อม', $paths['seller']['steps'][0]['title']);
        $this->assertSame('เปิดร้านตลาดไทยพร้อม ตั้งแต่สมัครถึงรับเงิน', $paths['market']['steps'][0]['title']);
        $this->assertNotContains('เปิดร้านตลาดไทยพร้อม ตั้งแต่สมัครถึงรับเงิน', array_column($paths['seller']['steps'], 'title'), 'สองเส้นทางต้องไม่ปนกัน');
        $this->assertSame(0, $paths['seller']['progress_pct']);
        $this->assertSame($paths['seller']['steps'][0]['id'], $paths['seller']['next']['id']);

        // ปิดหลักสูตรแรก → หายจากเส้นทาง ขั้นถัดไปขึ้นมาแทน · หลักสูตรที่แอดมินเพิ่มให้ร้านค้าต่อท้าย
        ClassroomCourse::query()->where('seed_key', 'path-heart')->update(['is_active' => false]);
        $extra = $this->makeCourse('general', ['title' => 'หลักสูตรเสริมร้านค้า', 'audience' => 'seller']);
        $this->makeLesson($extra);
        $paths = $service->build($courses());
        $this->assertSame('เริ่มต้นเปิดร้าน e-commerce', $paths['seller']['steps'][0]['title']);
        $this->assertSame('หลักสูตรเสริมร้านค้า', end($paths['seller']['steps'])['title']);
        $this->assertNotContains('หลักสูตรเสริมร้านค้า', array_column($paths['rider']['steps'], 'title'));

        // เปิดเส้นทางตามสิ่งที่ผู้ใช้ทำอยู่
        $this->assertSame('partner', $service->suggest($user));
        $this->assertSame('seller', $service->suggest(User::factory()->create(['role' => 'seller'])));
        $this->assertSame('rider', $service->suggest(User::factory()->create(['role' => 'rider'])));
        $this->assertSame([], $service->build([]));
    }

    public function test_classroom_home_shows_shelves_by_level_and_group(): void
    {
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        $user = User::factory()->create(['role' => 'user']);
        $first = ClassroomCourse::query()->where('seed_key', 'path-heart')->firstOrFail();

        $this->actingAs($user)->get(route('user.classroom.index'))->assertOk()
            ->assertSee(['ขั้นต้น', 'ขั้นกลาง', 'ขั้นสูง', 'เสริมความรู้'])
            ->assertSee(['ไรเดอร์', 'คนซื้อ', 'คนขาย', 'นักธุรกิจ', 'ผู้จัดการเขต'])
            ->assertSee('เริ่มเรียนบทแรก')
            ->assertSee('images/classroom/eve-teacher.webp', false)
            ->assertDontSee('สำหรับพาร์ทเนอร์');

        // ค้นไม่เจอบอกตรงๆ · ลิงก์เดิมที่ส่ง audience มาเปิดกลุ่มให้ถูก · ค่ามั่วไม่พัง
        $this->actingAs($user)->get(route('user.classroom.index', ['q' => 'ไม่มีหลักสูตรนี้แน่นอน']))->assertOk()
            ->assertSee('ไม่พบหลักสูตรที่ตรงกับการค้นหา');
        $this->actingAs($user)->get(route('user.classroom.index', ['audience' => 'market']))->assertOk()
            ->assertSee("group: 'seller'", false);
        $this->actingAs($user)->get(route('user.classroom.index').'?audience[]=x&q[]=y&category[]=z&level[]=a&group[]=b')->assertOk();

        // เปิดบทแรกแล้วปุ่มหลักเปลี่ยนเป็นเรียนต่อ
        $lesson = $first->activeLessons()->firstOrFail();
        $this->actingAs($user)->get(route('user.classroom.lesson', $lesson->id))->assertOk()
            ->assertSee('หัวข้อในบทนี้')
            ->assertDontSee('page:user', false);
        $this->actingAs($user)->get(route('user.classroom.index'))->assertOk()
            ->assertSee('ค้างไว้ที่')
            ->assertSee(route('user.classroom.lesson', $lesson->id), false);
    }

    public function test_shelves_place_every_course_once_and_match_the_app_api(): void
    {
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        $user = User::factory()->create(['role' => 'user']);

        $data = $this->actingAs($user, 'sanctum')->getJson('/api/v1/classroom/shelves')->assertOk()->json('data');
        $this->assertSame(['beginner', 'intermediate', 'advanced', 'extra'], array_column($data['levels'], 'key'));
        $this->assertNull($data['results']);

        $home = [];
        foreach ($data['levels'] as $level) {
            $this->assertFileExists(public_path('images/classroom/levels/'.$level['key'].'.webp'));
            foreach ($level['groups'] as $group) {
                $this->assertNotEmpty($group['course_ids']);
                $this->assertSame([], array_diff($group['home_ids'], $group['course_ids']));
                $this->assertStringNotContainsString('icons/book.webp', $group['image'], $group['key'].' ต้องมีภาพของตัวเอง');
                $home = [...$home, ...$group['home_ids']];
            }
        }
        sort($home);
        $all = ClassroomCourse::query()->active()->orderBy('id')->pluck('id')->all();
        $this->assertSame($all, $home, 'ทุกหลักสูตรต้องหาเจอ และเห็นครั้งเดียวในมุมมองทั้งหมด');

        // ผู้จัดการเขตเห็นครบทุกหลักสูตรที่เกณฑ์เขตบังคับ
        $zone = collect($data['levels'])->flatMap(fn ($l) => $l['groups'])->where('key', 'zone')->pluck('course_ids')->flatten()->sort()->values()->all();
        $this->assertSame(app(\App\Services\ZoneManagerQualification::class)->requiredCourses()->pluck('id')->sort()->values()->all(), $zone);

        $found = $this->actingAs($user, 'sanctum')->getJson('/api/v1/classroom/shelves?q='.urlencode('ไรเดอร์ ขั้นต้น'))->assertOk()->json('data.results');
        $this->assertNotEmpty($found);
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
