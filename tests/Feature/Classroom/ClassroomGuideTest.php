<?php

namespace Tests\Feature\Classroom;

use App\Models\User;
use App\Models\VendorPackage;
use App\Services\Classroom\ClassroomGuideCatalog;
use App\Services\SellerPayoutService;
use App\Services\Shop\ExpressDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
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
        // บทรับชำระเงินตรงซ่อนอยู่จนกว่าจะมีแพ็กเกจที่เปิดสิทธิ์ (DirectPayment) — เปิดไว้ในเทสต์เพื่อตรวจบทนั้นด้วย
        VendorPackage::create([
            'package_name' => 'ทดสอบ', 'package_slug' => 'direct-payment-test', 'display_name' => 'แพ็กเกจทดสอบ',
            'price' => 0, 'commission_rate' => 5, 'is_active' => true, 'allow_direct_payment' => true,
        ]);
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

    /** 🎥 คู่มือห้องประชุม: มีทั้งภาพจอคอม (เต็มความกว้าง) และภาพมือถือ อยู่ในหน้าห้องเรียนบนเว็บ แต่ไม่ส่งเข้าแอป */
    public function test_meeting_rooms_guide_shows_wide_and_phone_screens_on_the_web_only(): void
    {
        $member = $this->member();
        $this->actingAs($member)->get(route('user.classroom.index'))
            ->assertOk()
            ->assertSee(route('user.classroom.guide', 'meeting-rooms'), false);

        $html = $this->actingAs($member)->get(route('user.classroom.guide', 'meeting-rooms'))->assertOk()->getContent();
        $steps = substr_count($html, 'class="nvm-card nvm-cg-step ');
        $wide = substr_count($html, 'nvm-cg-step--wide');
        $this->assertGreaterThan(0, $wide);
        $this->assertGreaterThan($wide, $steps);

        // คู่มือเดิมถ่ายจากมือถือล้วน ต้องหน้าตาเหมือนเดิม
        $this->actingAs($member)->get(route('user.classroom.guide', self::SLUG))->assertOk()->assertDontSee('nvm-cg-step--wide', false);

        Sanctum::actingAs($member);
        $this->getJson('/api/v1/classroom/guides/meeting-rooms')->assertNotFound();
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

    /** คู่มือแบบเล่าเป็นขั้นตอน (ภาพจากมือถือหรือจอคอมพิวเตอร์) ทุกเล่ม */
    #[TestWith(['seller-shop'])]
    #[TestWith(['meeting-rooms'])]
    public function test_every_step_has_a_real_screen_every_mark_and_a_live_route(string $slug): void
    {
        $raw = json_decode((string) file_get_contents(resource_path("classroom-guides/{$slug}.json")), true);
        $guide = app(ClassroomGuideCatalog::class)->find($slug);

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
                $this->assertNotNull($step['image_url'], "ขั้น {$step['id']} ไม่มีภาพ — รัน capture.cjs (ห้องประชุม: capture-meeting.cjs)");
                $this->assertGreaterThan(0, $step['image_width']);
                $this->assertNotEmpty($step['marks'], "ขั้น {$step['id']} ไม่มีจุดชี้");
                foreach ($step['marks'] as $mark) {
                    $this->assertNotNull($mark['box'], "ขั้น {$step['id']} จุดที่ {$mark['n']} หาไม่เจอตอนถ่ายภาพ");
                    $this->assertNotSame('', $mark['text']);
                }
            }
        }
    }

    /**
     * คู่มือแบบ "1 หน้าจอ = 1 บท": ทุกบทต้องบอกครบ (คืออะไร/ใช้เพื่ออะไร/ใช้อย่างไร/ระวัง) มีภาพ และทุกภาพมีเลขกำกับ
     */
    public function test_every_topic_is_complete_and_every_screen_is_numbered(): void
    {
        $catalog = app(ClassroomGuideCatalog::class);
        $topics = 0;

        foreach ($catalog->all() as $summary) {
            $this->assertArrayHasKey($summary['category'], ClassroomGuideCatalog::CATEGORIES, $summary['slug']);
            foreach ($catalog->find($summary['slug'])['chapters'] as $chapter) {
                if ($chapter['why'] === '') {
                    continue;   // เล่มแบบเล่าเป็นขั้นตอน ตรวจในเทสต์ก่อนหน้า
                }
                $topics++;
                $at = $summary['slug'].'/'.$chapter['slug'];
                if ($chapter['screen'] !== '') {
                    $files = array_map(fn ($f) => base_path("thaiprompt/app/{$f}.tsx"), [$chapter['screen'], "(tabs)/{$chapter['screen']}", $chapter['screen'].'/index']);
                    $this->assertNotEmpty(array_filter($files, 'is_file'), "จอแอปไม่มีอยู่: {$chapter['screen']} ({$at})");
                } else {
                    $this->assertTrue(Route::has($chapter['page']), "route ไม่มีอยู่: {$chapter['page']} ({$at})");
                }
                $this->assertNotSame('', $chapter['what'], "{$at} ไม่มี คืออะไร");
                $this->assertNotEmpty($chapter['how'], "{$at} ไม่มี ใช้อย่างไร");
                $this->assertNotSame('', $chapter['warn'], "{$at} ไม่มี ข้อควรระวัง");
                $this->assertNotEmpty($chapter['steps'], "{$at} ไม่มีภาพ — รัน capture-topics.cjs");
                foreach ($chapter['steps'] as $step) {
                    $this->assertNotEmpty($step['marks'], "{$step['id']} ไม่มีเลขกำกับ");
                    $this->assertSame(range(1, count($step['marks'])), array_column($step['marks'], 'n'), $step['id']);
                    foreach ($step['marks'] as $mark) {
                        $this->assertNotSame('', $mark['text'], "{$step['id']} หมายเลข {$mark['n']} ไม่มีคำอธิบาย");
                    }
                }
            }
        }

        $this->assertGreaterThan(200, $topics);
    }

    public function test_app_never_receives_network_or_crypto_content(): void
    {
        Sanctum::actingAs($this->member());

        $list = $this->getJson('/api/v1/classroom/guides')->assertOk()->json('data');
        $slugs = array_column($list, 'slug');
        $this->assertContains('buy-online', $slugs);
        $this->assertNotContains('team-referral', $slugs);
        $this->getJson('/api/v1/classroom/guides/team-referral')->assertNotFound();

        foreach ($list as $summary) {
            $guide = $this->getJson('/api/v1/classroom/guides/'.$summary['slug'])->assertOk()->json('data');
            $this->assertCount($summary['chapter_count'], $guide['chapters'], $summary['slug']);
            $this->assertDoesNotMatchRegularExpression(
                '/คอมมิช|ค่าแนะนำ|สายงาน|ลงทุน|ปันผล|TPIX|Crypto|Blockchain/iu',
                json_encode($guide['chapters'], JSON_UNESCAPED_UNICODE),
                $summary['slug'],
            );
        }
    }

    public function test_lesson_about_a_screen_shows_the_numbered_pictures(): void
    {
        $title = array_search('shop-orders', (array) config('classroom_art.lesson_screens'), true);
        $lesson = $this->makeLesson($this->makeCourse('seller'), 100, ['title' => $title, 'type' => 'article', 'content' => 'เนื้อหาบทเรียน']);

        $this->actingAs($this->member())->get(route('user.classroom.lesson', $lesson))
            ->assertOk()
            ->assertSee('หน้าจอจริง:')
            ->assertSee('nvm-cg-mark', false)
            ->assertSee(route('user.classroom.guide', 'shop-products-orders'), false)
            ->assertDontSee('images/classroom/screens/shop-orders.webp', false);
    }

    public function test_rule_numbers_come_from_system_settings(): void
    {
        $guide = app(ClassroomGuideCatalog::class)->find(self::SLUG);
        $text = json_encode($guide, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('{express_', $text);
        $this->assertStringContainsString('ค่าเรียก '.(float) app(ExpressDeliveryService::class)->callFee().' บาท', $text);
        $this->assertStringContainsString('ครบ '.app(SellerPayoutService::class)->expressConfirmHours().' ชั่วโมงหลังของถึง', $text);
    }
}
