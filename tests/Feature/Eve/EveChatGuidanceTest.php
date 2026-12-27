<?php

namespace Tests\Feature\Eve;

use App\Models\EveProductWish;
use App\Models\Rider;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\FortuneAIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * แชทของน้อง Eve ปลายทางจริง (/eve/chat): เมนูที่ตรงคำถาม ปุ่มแจ้งทีมงาน และไม่หลงไปค้นสินค้า
 */
class EveChatGuidanceTest extends TestCase
{
    use BuildsEveMembers;
    use RefreshDatabase;

    private string $prompt = '';

    private array $config = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** ถาม Eve โดยกำหนดคำตอบของโมเดลเอง (ไม่ยิง AI จริง) */
    private function chat(?User $user, string $message, string $modelReply = 'ได้ค่ะ', ?string $page = null): array
    {
        $this->mock(FortuneAIService::class, function (MockInterface $mock) use ($modelReply) {
            $mock->shouldReceive('chatWithCustomSystemPrompt')->andReturnUsing(function (...$args) use ($modelReply) {
                [$this->prompt, , $this->config] = array_values($args);

                return ['response' => $modelReply];
            });
        });

        if ($user) {
            $this->actingAs($user);
        }

        return $this->postJson('/eve/chat', array_filter(['message' => $message, 'page' => $page]))
            ->assertOk()->assertJsonPath('success', true)->json('data');
    }

    private function urls(array $data): array
    {
        return array_column($data['actions'], 'url');
    }

    public function test_eve_stays_quiet_while_the_member_is_taking_an_exam(): void
    {
        $me = $this->eveMember('คนสอบ ทดสอบ', 'MLMABAB0009');
        $course = \App\Models\ClassroomCourse::query()->create(['role' => 'buyer', 'title' => 'คอร์สสอบ', 'question_count' => 1, 'pass_score' => 1, 'is_active' => true]);
        $attempt = \App\Models\ClassroomAttempt::query()->create([
            'user_id' => $me->user->id, 'course_id' => $course->id, 'question_ids' => [1], 'choice_order' => [], 'answer_key' => [],
            'total' => 1, 'pass_score' => 1, 'passed' => false, 'started_at' => now(), 'expires_at' => now()->addMinutes(10),
        ]);

        $this->mock(FortuneAIService::class)->shouldNotReceive('chatWithCustomSystemPrompt');
        $this->actingAs($me->user)->postJson('/eve/chat', ['message' => 'ร้านต้องถอนเงินยังไง'])
            ->assertOk()->assertJsonPath('success', false)
            ->assertJsonPath('message', fn (string $text) => str_contains($text, 'กำลังทำข้อสอบอยู่'));

        $attempt->update(['submitted_at' => now()]);
        $this->assertSame('ได้ค่ะ', $this->chat($me->user, 'วันนี้อากาศดีไหม')['reply']);
    }

    public function test_tree_question_gets_data_knowledge_and_matching_buttons(): void
    {
        $me = $this->eveMember('ฉันเอง ทดสอบ', 'MLMABAB0001');
        $data = $this->chat($me->user, 'ผังผู้บริหารคืออะไร ฉันมีลูกทีมกี่คน');

        $this->assertStringContainsString('[ข้อมูลบัญชีของลูกค้า', $this->prompt);
        $this->assertStringContainsString('[📖 ความรู้เรื่องระบบ', $this->prompt);
        $this->assertStringContainsString('ทีมงาน > ผังผู้บริหาร', $this->prompt, 'ต้องบอกตำแหน่งในเมนูจริงได้');
        $this->assertSame(route('user.mlm.management'), $this->urls($data)[0]);
        $this->assertContains(route('user.mlm.team'), $this->urls($data));
        $this->assertGreaterThanOrEqual(700, $this->config['max_tokens']);
    }

    public function test_questions_about_the_system_never_become_product_searches(): void
    {
        $me = $this->eveMember('ฉันเอง ทดสอบ', 'MLMABAB0002');

        // คำตอบแบบ "เดี๋ยวเช็กให้" เคยทำให้ระบบไปค้นสินค้าและจดเป็นของที่ลูกค้าอยากได้
        foreach (['kyc ผ่านยัง', 'ดูผังที่ไหน', 'อยากเป็นไรเดอร์', 'แนะนำเมนูหน่อย', 'เข้าหน้าไหนถึงจะแก้ที่อยู่', 'คุยกับแอดมินได้ไหม'] as $message) {
            $data = $this->chat($me->user, $message, 'เดี๋ยวเช็กให้นะคะ');
            $this->assertNull($data['search'], $message);
            $this->assertStringNotContainsString('ชื่อสินค้า', $data['reply'], $message);
        }
        $this->assertSame(0, EveProductWish::count());
    }

    public function test_food_menu_talk_is_not_taken_as_a_site_menu_question(): void
    {
        $pages = app(\App\Services\Eve\EvePageContext::class);

        foreach (['แนะนำเมนูอาหารหน่อย', 'มีเมนูข้าวไหม', 'เมนูเด็ดของร้านนี้'] as $message) {
            $this->assertFalse($pages->isMenuQuestion($message), $message);
        }
        foreach (['มีเมนูอะไรบ้าง', 'เมนูถอนเงินอยู่ตรงไหน', 'แนะนำเมนูหน่อย'] as $message) {
            $this->assertTrue($pages->isMenuQuestion($message), $message);
        }
    }

    public function test_product_request_still_searches(): void
    {
        $data = $this->chat($this->eveUser(), 'หาหูฟังบลูทูธ งบ 500', 'หาให้ค่ะ [FIND: หูฟังบลูทูธ | 500]');

        $this->assertSame('หูฟังบลูทูธ', $data['search']['query']);
    }

    public function test_unknown_answer_always_hands_over_to_a_ticket(): void
    {
        $data = $this->chat($this->eveUser(), 'สำนักงานเปิดวันหยุดไหม', 'ไม่ทราบค่ะ');

        $this->assertStringContainsString('ทีมงานจะตอบกลับในตั๋วนั้น', $data['reply']);
        $this->assertContains(['label' => 'แจ้งทีมงาน (Ticket)', 'url' => route('user.tickets.create')], $data['actions']);
    }

    public function test_problem_report_gets_one_ticket_button_and_no_repeated_sentence(): void
    {
        $data = $this->chat($this->eveUser(), 'แจ้งปัญหา เงินไม่เข้า', 'เปิดตั๋วช่วยเหลือได้เลยค่ะ');

        $this->assertSame('เปิดตั๋วช่วยเหลือได้เลยค่ะ', $data['reply']);
        $this->assertCount(1, array_keys($this->urls($data), route('user.tickets.create'), true));
    }

    public function test_confident_answer_has_no_ticket_button(): void
    {
        $data = $this->chat($this->eveUser(), 'ขอบคุณนะ', 'ยินดีค่ะ ถ้าไม่แน่ใจรุ่นไหนถามได้ค่ะ');

        $this->assertNotContains(route('user.tickets.create'), $this->urls($data));
        $this->assertStringNotContainsString('ตั๋ว', $data['reply']);
    }

    public function test_guest_gets_knowledge_login_and_contact_but_no_member_pages(): void
    {
        $this->seedClassroomLessons();
        $data = $this->chat(null, 'ผังผู้บริโภคคืออะไร', 'ไม่ทราบค่ะ');

        $this->assertStringContainsString('[📖 ความรู้เรื่องระบบ', $this->prompt);
        $this->assertStringNotContainsString('[ข้อมูลบัญชีของลูกค้า', substr($this->prompt, strpos($this->prompt, '[📖')));
        $this->assertSame(route('login'), $this->urls($data)[0]);
        $this->assertContains(route('contact'), $this->urls($data));
        $this->assertStringContainsString('/user/classroom/', $this->urls($data)[1], 'ไม่รู้คำตอบ ต้องชวนไปบทเรียน (ล็อกอินแล้วเข้าได้ทันที)');
        $this->assertStringContainsString('หน้าติดต่อเรา', $data['reply']);
    }

    public function test_seller_sees_shop_pages_and_member_pages(): void
    {
        $seller = $this->eveUser(['role' => 'seller', 'kyc_status' => 'approved']);
        VendorStore::create(['user_id' => $seller->id, 'store_name' => 'ร้านทดสอบ', 'store_slug' => 's-'.uniqid(), 'status' => 'active', 'is_active' => true]);

        $urls = $this->urls($this->chat($seller, 'ถอนเงินยังไง'));
        $this->assertContains(route('seller.wallet.withdraw'), $urls);
        $this->assertContains(route('user.wallet.withdraw'), $urls);

        $this->assertContains(route('seller.coupons.create'), $this->urls($this->chat($seller, 'สร้างคูปองตรงไหน')));
    }

    public function test_member_never_gets_seller_or_rider_only_buttons(): void
    {
        $user = $this->eveUser();
        foreach (['สร้างคูปองตรงไหน', 'ดูรายได้ไรเดอร์ตรงไหน', 'พิมพ์ใบปะหน้าที่ไหน'] as $message) {
            foreach ($this->urls($this->chat($user, $message)) as $url) {
                $this->assertStringNotContainsString('/seller/', $url, $message);
                $this->assertNotSame(route('user.rider.earnings'), $url, $message);
            }
        }
    }

    public function test_rider_buttons_follow_application_status(): void
    {
        $user = $this->eveUser();
        $this->assertContains(route('user.rider.register'), $this->urls($this->chat($user, 'อยากเป็นไรเดอร์')));

        $rider = Rider::create(['user_id' => $user->id, 'full_name' => 'ทดสอบ', 'phone' => '0800000000', 'status' => 'pending', 'vehicle_type' => 'motorcycle']);
        $this->refreshApplicationState();
        $urls = $this->urls($this->chat($user, 'ไรเดอร์ของฉันถึงไหนแล้ว สถานะไรเดอร์'));
        $this->assertContains(route('user.rider.status'), $urls);
        $this->assertNotContains(route('user.rider.register'), $urls);

        $rider->forceFill(['status' => 'approved'])->save();
        $this->refreshApplicationState();
        $this->assertContains(route('user.rider.earnings'), $this->urls($this->chat($user, 'รายได้ไรเดอร์ดูตรงไหน')));
    }

    public function test_unopened_feature_is_explained_without_a_button(): void
    {
        $data = $this->chat($this->eveUser(), 'ฝากtpix ยังไง');

        $this->assertStringContainsString('ยังไม่เปิดให้ใช้งาน', $this->prompt);
        foreach ($this->urls($data) as $url) {
            $this->assertStringNotContainsString('/tpix', $url);
        }
    }

    public function test_menu_overview_is_grouped_and_fits_the_person(): void
    {
        $this->chat($this->eveUser(), 'มีเมนูอะไรบ้าง');

        $this->assertStringContainsString('สายงานและคอมมิชชั่น:', $this->prompt);
        $this->assertStringNotContainsString('ร้านค้า: สินค้าและออเดอร์', $this->prompt);
    }

    public function test_current_page_from_any_area_is_understood(): void
    {
        $this->chat($this->eveUser(), 'หน้านี้ทำอะไรได้', 'ได้ค่ะ', 'user.wallet.payment-methods');

        $this->assertStringContainsString('ลูกค้ากำลังอยู่หน้า: บัญชีรับเงิน', $this->prompt);
    }

    /** คำขอถัดไปต้องอ่านสถานะล่าสุด (ผลเช็คเงื่อนไขจำไว้แค่ภายในหนึ่งคำขอ) */
    private function refreshApplicationState(): void
    {
        Cache::flush();
        $this->app->forgetInstance(\App\Services\Eve\EvePageContext::class);
    }
}
