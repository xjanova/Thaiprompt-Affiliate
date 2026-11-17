<?php

namespace Tests\Feature;

use App\Services\FacebookWebhookService;
use App\Services\Fortune\WebHandoffCopy;
use App\Services\FortuneWebLinkService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Mockery;
use Tests\Concerns\BuildsJuntraServerSchema;
use Tests\TestCase;

/**
 * 🧾 /api/v1/juntra/server/bills/fb-nudge — แม่หมอทักตามบิลเว็บที่ยังไม่จ่าย ทาง Messenger
 *
 * สิ่งที่ล็อกไว้ (เจ้าของสั่ง 2026-11-17 "ควรให้แม่หมอตามในเฟซบุ๊ก … ทำแบบอัตโนมัติ"):
 *   - PSID มาจาก fortune_web_handoffs ที่ผูก thaiprompt_user_id (แถวล่าสุด) · ไม่มี = ไม่ส่ง
 *   - พ้นกรอบ 24 ชม. ของ Messenger = ไม่ส่ง · ปุ่มเว็บของ FB ปิด = ไม่ส่ง · บัญชีทีมงาน = ไม่ส่ง
 *   - บิล+จังหวะเดิมส่งครั้งเดียว · ส่งพลาด = ปลดล็อกให้ลองใหม่ได้
 *   - ข้อความไม่มีคำเรื่องเงิน (ด่าน FB web-only) · ปุ่มเดียวพาไป /chat/pay ของเว็บ
 */
class JuntraServerBillNudgeApiTest extends TestCase
{
    use BuildsJuntraServerSchema;

    private const URL = '/api/v1/juntra/server/bills/fb-nudge';

    private $fb;

    private $links;

    /** @var array<int, array> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-17 10:00:00');

        $this->buildJuntraServerSchema();
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('user');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->boolean('is_super_admin')->default(false);
            $table->boolean('is_hotel_admin')->default(false);
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });
        (require database_path('migrations/2026_11_03_120000_create_fortune_web_handoffs_table.php'))->up();
        config(['services.juntra.server_client_ids' => []]);
        Cache::flush();

        $client = app(ClientRepository::class)->create(
            null,
            'Juntra Chantra SSO',
            'https://xn--82c4af5bzdj.online/auth/thaiprompt/callback',
            'oauth_users'
        );
        Passport::actingAsClient($client, [], 'api-oauth');

        $this->links = Mockery::mock(FortuneWebLinkService::class);
        $this->links->shouldReceive('isEnabledFor')->with('facebook')->andReturn(true)->byDefault();
        $this->links->shouldReceive('generateChatLink')->andReturnUsing(
            fn ($p, $u, $to) => 'https://main.thaiprompt.online/web-fortune/go?tk='.$u.'|'.$to
        )->byDefault();
        $this->app->instance(FortuneWebLinkService::class, $this->links);

        $this->fb = Mockery::mock(FacebookWebhookService::class);
        $this->fb->shouldReceive('hasOpenMessagingWindow')->andReturn(true)->byDefault();
        $this->fb->shouldReceive('sendButtonTemplate')->andReturnUsing(function ($psid, $tpl) {
            $this->sent[] = ['psid' => $psid, 'tpl' => $tpl];

            return true;
        })->byDefault();
        $this->app->instance(FacebookWebhookService::class, $this->fb);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function customer(array $extra = []): int
    {
        return DB::table('users')->insertGetId(array_merge([
            'name' => 'ลูกค้า', 'email' => uniqid('u').'@example.test',
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function handoff(int $userId, string $psid, string $at = '2026-11-17 09:30:00'): void
    {
        DB::table('fortune_web_handoffs')->insert([
            'nonce' => (string) \Illuminate\Support\Str::uuid(),
            'platform' => 'facebook',
            'platform_user_id' => $psid,
            'fortune_page_id' => null,
            'thaiprompt_user_id' => $userId,
            'source' => 'button:WEB_ROOM',
            'expires_at' => Carbon::parse($at)->addHours(72),
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    private function nudge(int $userId, string $ref = 'TUP-ABC12345', int $stage = 1)
    {
        return $this->withToken('server-token')->postJson(self::URL, [
            'thaiprompt_user_id' => $userId, 'bill_ref' => $ref, 'stage' => $stage,
        ]);
    }

    public function test_sends_a_money_free_box_with_one_button_back_to_the_bill(): void
    {
        $id = $this->customer();
        $this->handoff($id, '1111111111', '2026-11-16 09:00:00');
        $this->handoff($id, '2222222222'); // แถวล่าสุดชนะ

        $this->nudge($id)->assertOk()->assertJsonPath('data.status', 'sent');

        $this->assertCount(1, $this->sent);
        $this->assertSame('2222222222', $this->sent[0]['psid']);
        $payload = $this->sent[0]['tpl']['attachment']['payload'];
        $this->assertSame(WebHandoffCopy::BILL_NUDGES[1], $payload['text']);
        $this->assertCount(1, $payload['buttons']);
        $this->assertStringContainsString('2222222222|/chat/pay', $payload['buttons'][0]['url']);
        $this->assertFalse(FacebookWebhookService::containsMoneyText($payload['text']));
    }

    public function test_the_same_bill_and_stage_is_sent_once_but_stage_two_still_goes(): void
    {
        $id = $this->customer();
        $this->handoff($id, '3333333333');

        $this->nudge($id)->assertJsonPath('data.status', 'sent');
        $this->nudge($id)->assertJsonPath('data.status', 'duplicate');
        $this->nudge($id, 'TUP-ABC12345', 2)->assertJsonPath('data.status', 'sent');

        $this->assertCount(2, $this->sent);
        $this->assertSame(WebHandoffCopy::BILL_NUDGES[2], $this->sent[1]['tpl']['attachment']['payload']['text']);
    }

    public function test_one_customer_gets_at_most_two_nudges_a_day_across_all_bills(): void
    {
        $id = $this->customer();
        $this->handoff($id, '8888888888');

        $this->nudge($id, 'TUP-AAAA0001', 1)->assertJsonPath('data.status', 'sent');
        $this->nudge($id, 'TUP-AAAA0002', 1)->assertJsonPath('data.status', 'sent');
        $this->nudge($id, 'TUP-AAAA0003', 1)->assertJsonPath('data.status', 'too_many');
        $this->assertCount(2, $this->sent);

        $this->travel(25)->hours();
        $this->nudge($id, 'TUP-AAAA0003', 1)->assertJsonPath('data.status', 'sent');
    }

    public function test_a_failed_send_can_be_retried(): void
    {
        $id = $this->customer();
        $this->handoff($id, '4444444444');
        $this->fb->shouldReceive('sendButtonTemplate')->once()->andReturn(false);

        $this->nudge($id)->assertJsonPath('data.status', 'failed');

        $this->assertTrue(Cache::add('fbweb:bill_nudge:TUP-ABC12345:1', 1, 60), 'ส่งพลาดต้องปลดล็อกกันซ้ำ');
    }

    public function test_no_messenger_window_means_no_message(): void
    {
        $id = $this->customer();
        $this->handoff($id, '5555555555');
        $this->fb->shouldReceive('hasOpenMessagingWindow')->andReturn(false);

        $this->nudge($id)->assertJsonPath('data.status', 'no_window');
        $this->assertSame([], $this->sent);
    }

    public function test_customer_without_a_page_link_or_staff_is_not_messaged(): void
    {
        $stranger = $this->customer();
        $this->nudge($stranger)->assertJsonPath('data.status', 'no_customer');

        $staff = $this->customer(['role' => 'admin']);
        $this->handoff($staff, '6666666666');
        $this->nudge($staff)->assertJsonPath('data.status', 'no_customer');

        $this->nudge(999999)->assertJsonPath('data.status', 'no_customer');
        $this->assertSame([], $this->sent);
    }

    public function test_web_room_switched_off_sends_nothing(): void
    {
        $id = $this->customer();
        $this->handoff($id, '7777777777');
        $this->links->shouldReceive('isEnabledFor')->with('facebook')->andReturn(false);

        $this->nudge($id)->assertJsonPath('data.status', 'disabled');
        $this->assertSame([], $this->sent);
    }

    public function test_bad_input_is_rejected(): void
    {
        $this->withToken('server-token')->postJson(self::URL, ['thaiprompt_user_id' => 1, 'bill_ref' => 'TUP 1', 'stage' => 3])
            ->assertStatus(422)->assertJsonValidationErrors(['bill_ref', 'stage']);
    }

    public function test_nudge_copy_never_mentions_money_or_payment_rails(): void
    {
        foreach (WebHandoffCopy::BILL_NUDGES as $stage => $text) {
            $this->assertDoesNotMatchRegularExpression(WebHandoffCopy::FORBIDDEN_REGEX, $text, "stage $stage");
            $this->assertFalse(FacebookWebhookService::containsMoneyText($text), "stage $stage");
            $this->assertFalse(FacebookWebhookService::containsPriceText($text), "stage $stage");
            $this->assertLessThanOrEqual(WebHandoffCopy::BOX_TEXT_MAX, mb_strlen($text));
        }
        $this->assertMatchesRegularExpression(FortuneWebLinkService::TO_PATH_REGEX, WebHandoffCopy::BILL_NUDGE_PATH);
    }
}
