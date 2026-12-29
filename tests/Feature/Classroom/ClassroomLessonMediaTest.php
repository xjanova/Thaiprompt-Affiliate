<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCategory;
use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\User;
use App\Services\Classroom\ClassroomCompletionService;
use App\Services\Classroom\ClassroomLessonMedia;
use App\Services\Classroom\ClassroomPresenter;
use App\Services\Classroom\CourseHonours;
use Database\Seeders\ClassroomCurriculumSeeder;
use Database\Seeders\ClassroomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * 🎬 (2026-12-29) คอร์ส Meta AI 3 ระดับ + ภาพประกอบและกล่องพรอมต์ในบทเรียน
 */
#[Group('classroom')]
class ClassroomLessonMediaTest extends TestCase
{
    use BuildsClassroomFixtures;
    use RefreshDatabase;

    private const KEYS = ['ai-video-basic', 'ai-video-pro', 'ai-video-advanced'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetClassroom();
    }

    private function html(string $content): string
    {
        return (new ClassroomLesson(['type' => 'article', 'content' => $content]))->contentHtml();
    }

    public function test_pictures_become_figures_and_missing_or_foreign_files_never_show(): void
    {
        $html = $this->html("ก่อน\n\n![หน้า \"หลัก\"](shot:ai-video/home)\n\nหลัง");
        $this->assertStringContainsString('<figure class="nvm-cr-shot', $html);
        $this->assertMatchesRegularExpression('~<img src="[^"]*/images/classroom/ai-video/home\.webp\?v=\d+" alt="หน้า &quot;หลัก&quot;" width="\d+" height="\d+" loading="lazy"~u', $html);
        $this->assertStringContainsString('<figcaption>หน้า &quot;หลัก&quot;</figcaption>', $html);

        // ไม่มีไฟล์ = ไม่มีภาพเสีย · ออกนอกโฟลเดอร์ไม่ได้ · ภาพจากเว็บอื่นไม่ถูกใส่กรอบ
        $this->assertStringNotContainsString('<img', $this->html('![x](shot:ai-video/no-such-picture)'));
        $this->assertStringNotContainsString('<figure', $this->html('![x](shot:../../.env)'));
        $this->assertStringNotContainsString('<figure', $this->html('![x](https://example.com/a.webp)'));
    }

    public function test_prompt_box_has_copy_button_and_escaped_slots(): void
    {
        $html = $this->html("```prompt\nใช้ @Image1 ถือ{สินค้า=กระปุก \"น้ำพริก\"} แล้วยื่น{สินค้า=กระปุก \"น้ำพริก\"}\n```");
        $this->assertStringContainsString('data-copy>คัดลอก</button>', $html);
        $this->assertSame(1, substr_count($html, 'data-slot-input="สินค้า"'), 'ช่องชื่อเดียวกันเติมครั้งเดียว');
        $this->assertSame(2, substr_count($html, 'data-slot="สินค้า"'));
        $this->assertStringContainsString('placeholder="กระปุก &quot;น้ำพริก&quot;"', $html);

        $html = $this->html("```prompt\n{a=\"><script>alert(1)</script>} {b\" onfocus=\"x=1}\n```");
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('" onfocus="x', $html);

        // กล่องโค้ดธรรมดาและบทเรียนเดิมไม่เปลี่ยน
        $this->assertStringContainsString('<pre><code>', $this->html("```\nabc\n```"));
        $plain = "## หัวข้อ\n\nเนื้อหา {ก=ข} ธรรมดา";
        $media = app(ClassroomLessonMedia::class);
        $this->assertSame($plain, $media->fill($plain));
        $this->assertSame('<p>ธรรมดา</p>', $media->dress('<p>ธรรมดา</p>'));
        $this->assertSame('<p>ธรรมดา</p>', $media->forApp('<p>ธรรมดา</p>'));
    }

    public function test_three_levels_are_seeded_in_their_own_category_and_in_order(): void
    {
        // ฐานที่ยังไม่มีหมวดนี้ (เครื่องใหม่ที่ใช้ schema dump) ตัว seed ต้องสร้างให้เอง และรันซ้ำไม่ได้หมวดเพิ่ม
        ClassroomCategory::query()->where('slug', 'ai-video')->delete();
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        $category = ClassroomCategory::query()->where('slug', 'ai-video')->sole();

        $courses = ClassroomCourse::query()->whereIn('seed_key', self::KEYS)->orderBy('sort_order')->get();
        $this->assertSame(self::KEYS, $courses->pluck('seed_key')->all());
        $this->assertSame(['beginner', 'intermediate', 'advanced'], $courses->pluck('level')->all());
        $this->assertSame([$category->id], $courses->pluck('category_id')->unique()->values()->all());
        foreach ($courses as $course) {
            $this->assertSame(ClassroomCourse::ROLE_GENERAL, $course->role, 'ไม่ใช่คอร์สบังคับ');
            $this->assertTrue($course->certificate_enabled);
            $this->assertGreaterThanOrEqual($course->question_count, $course->questions()->whereNull('lesson_id')->count());
        }

        // ทุกบทอ่านมีภาพจริงอย่างน้อยหนึ่งภาพ ยกเว้นบทที่เป็นตารางหรือกฎล้วน
        $without = ClassroomLesson::query()->whereIn('course_id', $courses->pluck('id'))->where('type', 'article')->get()
            ->reject(fn (ClassroomLesson $l): bool => str_contains($l->contentHtml(), 'nvm-cr-shot'))->pluck('title')->all();
        $this->assertSame(['ใช้ฟรีให้คุ้ม และคำถามที่เจอบ่อย', 'วัดผล แล้วทดสอบประโยคเปิด', 'สิทธิ์ ความซื่อสัตย์ และงานที่ระบบไม่รับ'], $without);

        $names = array_column(app(ClassroomPresenter::class)->catalog(User::factory()->create(['role' => 'user']))['courses'], 'title');
        foreach ($courses as $course) {
            $this->assertContains($course->title, $names);
        }
    }

    public function test_each_ai_level_has_its_own_certificate_and_other_courses_keep_theirs(): void
    {
        (new ClassroomSeeder)->run();
        (new ClassroomCurriculumSeeder)->run();
        $owner = User::factory()->create(['role' => 'user', 'name' => 'สมหญิง ใจดีงาม']);
        $issue = app(ClassroomCompletionService::class);
        $designs = ['ai-video-basic' => ['ai-basic', 'ระดับเบสิก'], 'ai-video-pro' => ['ai-pro', 'ระดับโปร'], 'ai-video-advanced' => ['ai-advanced', 'ระดับแอดวานซ์']];
        $this->assertSame(self::KEYS, array_keys(CourseHonours::SPECIAL_CERTIFICATES));

        foreach ($designs as $key => [$design, $level]) {
            $cert = $issue->issueCertificate($owner, ClassroomCourse::query()->where('seed_key', $key)->firstOrFail());
            $payload = ClassroomPresenter::certificatePayload($cert);
            $this->assertSame([$design, $level, 'all'], [$payload['design'], $payload['level_label'], $payload['field']]);
            $this->assertStringEndsWith("/certificates/{$design}.jpg", $payload['design_url']);
            [$width, $height] = getimagesize(public_path("images/classroom/certificates/{$design}.jpg"));
            $this->assertEqualsWithDelta(297 / 210, $width / $height, 0.01, 'สัดส่วน A4 แนวนอน');
            $this->assertFileExists(public_path("images/classroom/certificates/{$design}-thumb.webp"));

            // หน้าพิมพ์ของเจ้าของ + หน้าตรวจสอบสาธารณะ ใช้แบบเดียวกัน และบอกชัดว่าไม่ได้ออกโดย Meta
            foreach ([route('user.classroom.certificate', $cert->code), route('classroom.verify', $cert->code)] as $url) {
                $this->actingAs($owner)->get($url)->assertOk()
                    ->assertSee("crt-sheet--{$design} crt-sheet--ai", false)
                    ->assertSee($level.' · สร้างคอนเทนต์วิดีโอด้วย AI')
                    ->assertSee('ไม่ใช่ใบรับรองของ Meta')
                    ->assertSee('thaiprompt-logo-dark.png', false);
            }
        }

        $other = ClassroomCourse::query()->whereNotIn('seed_key', self::KEYS)->where('audience', 'all')->firstOrFail();
        $cert = $issue->issueCertificate($owner, $other);
        $payload = ClassroomPresenter::certificatePayload($cert);
        $this->assertSame([$payload['field'], null], [$payload['design'], $payload['level_label']]);
        $this->get(route('classroom.verify', $cert->code))->assertOk()
            ->assertDontSee('crt-sheet--ai', false)
            ->assertDontSee('ใบรับรองของ Meta')
            ->assertSee('thaiprompt-logo-light.png', false);
    }

    public function test_lesson_page_and_app_both_get_the_working_prompt_box(): void
    {
        $lesson = $this->makeLesson($this->makeCourse('general', ['title' => 'ทดสอบ', 'audience' => 'all']), 100, [
            'type' => 'article',
            'youtube_id' => '',
            'content' => "![หน้าหลัก](shot:ai-video/home)\n\n```prompt\nทำภาพ{สินค้า=น้ำพริก}\n```",
        ]);
        $plain = $this->makeLesson($lesson->course, 100, ['type' => 'article', 'youtube_id' => '', 'content' => 'เนื้อหาธรรมดา']);
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('user.classroom.lesson', $lesson->id))->assertOk()
            ->assertSee('classroom-lesson-media.js', false)
            ->assertSee('classroom-lesson-media.css', false)
            ->assertSee('data-slot-input="สินค้า"', false);

        // แอปแสดงเนื้อหาใน WebView เปล่า จึงต้องได้ CSS และสคริปต์ติดไปด้วย เฉพาะบทที่ใช้
        Sanctum::actingAs($user);
        $html = $this->getJson('/api/v1/classroom/lessons/'.$lesson->id)->assertOk()->json('data.content_html');
        $this->assertStringContainsString('data-slot-input="สินค้า"', $html);
        $this->assertStringContainsString('<style>', $html);
        $this->assertStringContainsString('crLessonMedia', $html);
        $html = $this->getJson('/api/v1/classroom/lessons/'.$plain->id)->assertOk()->json('data.content_html');
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<style', $html);
    }
}
