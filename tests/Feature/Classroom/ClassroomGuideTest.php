<?php

namespace Tests\Feature\Classroom;

use App\Models\User;
use App\Services\Classroom\ClassroomGuideCatalog;
use App\Services\Marketplace\MarketTimeouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * 📖 คู่มือใช้งานจากหน้าจอจริง (resources/classroom-guides) — หน้าเว็บ + API + ความครบของไฟล์
 *
 * - หน้า /user/classroom/guides/{slug} เปิดได้ มีบท/ขั้นตอน/ภาพหน้าจอ · slug ผิด/ไม่มี = 404
 * - หน้าห้องเรียนและหน้าคอร์สผู้ขายมีการ์ดคู่มือ
 * - API /api/v1/classroom/guides (รายการ + เล่มเต็ม) · ไม่พบ = GUIDE_NOT_FOUND
 * - ทุกขั้นมีภาพจริงและจุดชี้ครบทุกจุด (กันลืมรันสคริปต์ถ่ายภาพหลังแก้เนื้อหา)
 * - ปุ่ม "เปิดหน้านี้จริง" ชี้ route ที่มีอยู่จริงทุกขั้น · ตัวเลขกติกาแทนค่าจากค่าตั้งระบบ
 */
#[Group('classroom')]
class ClassroomGuideTest extends TestCase
{
    use BuildsClassroomFixtures;
    use RefreshDatabase;

    private const SLUG = 'seller-shop';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->resetClassroom();
    }

    private function member(): User
    {
        return User::factory()->create(['role' => 'user']);
    }

    public function test_guide_page_renders_chapters_steps_and_screens(): void
    {
        $guide = app(ClassroomGuideCatalog::class)->find(self::SLUG);
        $this->assertNotNull($guide);

        $res = $this->actingAs($this->member())
            ->get(route('user.classroom.guide', self::SLUG))
            ->assertOk()
            ->assertSee($guide['title'])
            ->assertSee('เปิดหน้านี้จริง')
            ->assertSee('images/classroom/guides/'.self::SLUG.'/', false);

        foreach ($guide['chapters'] as $chapter) {
            $res->assertSee($chapter['title']);
            foreach ($chapter['steps'] as $step) {
                $res->assertSee('cg-step-'.$step['id'], false);
            }
        }
    }

    public function test_unknown_or_invalid_guide_slug_is_404(): void
    {
        $member = $this->member();

        $this->actingAs($member)->get('/user/classroom/guides/no-such-guide')->assertNotFound();
        // slug ที่ไม่ผ่าน pattern ของ route (ตัวพิมพ์ใหญ่/จุด) ต้องไม่ไปอ่านไฟล์
        $this->actingAs($member)->get('/user/classroom/guides/Seller-Shop')->assertNotFound();
        $this->assertNull(app(ClassroomGuideCatalog::class)->find('../seller-shop'));
        $this->assertNull(app(ClassroomGuideCatalog::class)->find('seller-shop.shots'));
    }

    public function test_guide_page_requires_login(): void
    {
        $this->get(route('user.classroom.guide', self::SLUG))->assertRedirect();
    }

    public function test_classroom_index_and_seller_course_show_guide_card(): void
    {
        $member = $this->member();
        $link = route('user.classroom.guide', self::SLUG);

        $this->actingAs($member)->get(route('user.classroom.index'))
            ->assertOk()
            ->assertSee('คู่มือใช้งานจากหน้าจอจริง')
            ->assertSee($link, false);

        $course = $this->makeCourse('seller');
        $this->makeLesson($course);
        $this->actingAs($member)->get(route('user.classroom.course', $course))
            ->assertOk()
            ->assertSee($link, false);
    }

    public function test_api_lists_and_shows_guides(): void
    {
        Sanctum::actingAs($this->member());

        $this->getJson('/api/v1/classroom/guides')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['slug' => self::SLUG, 'role' => 'seller']);

        $data = $this->getJson('/api/v1/classroom/guides/'.self::SLUG)
            ->assertOk()
            ->json('data');
        $this->assertSame(self::SLUG, $data['slug']);
        $this->assertNotEmpty($data['chapters']);
        $this->assertNotNull($data['chapters'][0]['steps'][0]['image_url']);

        $this->getJson('/api/v1/classroom/guides/no-such-guide')
            ->assertNotFound()
            ->assertJsonPath('code', 'GUIDE_NOT_FOUND');
    }

    public function test_every_step_has_a_real_screen_every_mark_and_a_live_route(): void
    {
        $raw = json_decode((string) file_get_contents(resource_path('classroom-guides/'.self::SLUG.'.json')), true);
        $guide = app(ClassroomGuideCatalog::class)->find(self::SLUG);

        $ids = [];
        foreach ($raw['chapters'] as $chapter) {
            foreach ($chapter['steps'] as $step) {
                $this->assertArrayNotHasKey($step['id'], $ids, "step id ซ้ำ: {$step['id']}");
                $ids[$step['id']] = true;
                if (! empty($step['open'])) {
                    $this->assertTrue(Route::has($step['open']), "route ไม่มีอยู่: {$step['open']} ({$step['id']})");
                }
            }
        }

        foreach ($guide['chapters'] as $chapter) {
            foreach ($chapter['steps'] as $step) {
                $this->assertNotNull($step['image_url'], "ขั้น {$step['id']} ไม่มีภาพ — รัน capture.cjs");
                $this->assertGreaterThan(0, $step['image_width']);
                $this->assertNotEmpty($step['marks'], "ขั้น {$step['id']} ไม่มีจุดชี้");
                foreach ($step['marks'] as $mark) {
                    $this->assertNotNull($mark['box'], "ขั้น {$step['id']} จุดที่ {$mark['n']} หาไม่เจอตอนถ่ายภาพ");
                    $this->assertNotSame('', $mark['text']);
                }
            }
        }
    }

    public function test_rule_numbers_come_from_system_settings(): void
    {
        $guide = app(ClassroomGuideCatalog::class)->find(self::SLUG);
        $timeouts = app(MarketTimeouts::class);
        $text = json_encode($guide, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('{no_rider_', $text);
        $this->assertStringContainsString((string) $timeouts->noRiderBuyerCancelMinutes(), $text);
        $this->assertStringContainsString((string) $timeouts->noRiderAutoCancelMinutes(), $text);
    }
}
