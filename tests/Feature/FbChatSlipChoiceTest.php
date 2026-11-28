<?php

namespace Tests\Feature;

use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\JuntraChatSlip;
use App\Models\SlipVerification;
use App\Services\FacebookWebhookService;
use App\Services\FortuneChannelManager;
use App\Services\FortuneConversationService;
use App\Services\Juntra\FbChatSlipChoice;
use App\Services\Juntra\JuntraChatSlipRelay;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\Concerns\BuildsJuntraServerSchema;
use Tests\TestCase;

/**
 * 🧾 (2026-11-24) สลิปในแชทเพจ → "เก็บสิทธิ์" ให้ลูกค้าเลือกใช้ที่ไลน์หรือเว็บ (ใช้ได้ที่เดียว)
 *
 * เจ้าของ: "บอกว่าเราไม่ดูในแชทเฟซบุ๊คแล้วเพราะเฟซบุ๊คแบน ให้ไปใช้บริการที่ไลน์หรือเว็บไซต์
 *          แต่บอทเช็คสลิปไว้ (ใช้ได้ครั้งเดียว ถ้าใช้ไลน์สลิปนั้นก็ถือว่าถูกใช้แล้ว ไปใช้ที่เว็บไม่ได้)"
 *
 * ล็อกกติกา:
 *  1. เก็บสิทธิ์ = จองเลขอ้างอิงไว้ใต้ตัวตนแชท + รหัสสิทธิ์ · ไม่กดกริ่ง · เว็บมองไม่เห็น (pending/claim)
 *  2. เลือกเว็บ = held → parked แล้วกดกริ่ง (เฉพาะเจ้าของสลิป) · กดซ้ำได้ผลเดิม
 *  3. ใช้ในไลน์ = held → used_line + ย้ายเจ้าของเลขอ้างอิงไปบิลไลน์ · ใช้ซ้ำ/ใช้ที่เว็บไม่ได้อีก
 *  4. สร้างบิลไลน์ไม่สำเร็จ = ย้อนทั้งหมด สิทธิ์ยังอยู่
 *  5. ข้อความ/ปุ่มฝั่ง Messenger ไม่โดนด่านเงินของ FB web-only (รหัสสุ่มก็ไม่โดน)
 */
class FbChatSlipChoiceTest extends TestCase
{
    use BuildsJuntraServerSchema;

    private const REF = '015328101010BTF07777';

    private const PSID = '61550000000777';

    private const LINE_UID = 'U1234567890abcdef1234567890abcdef';

    private const JUNTRA = 'https://jw.test';

    private const JUNTRA_REDIRECT = 'https://xn--82c4af5bzdj.online/auth/thaiprompt/callback';

    private static ?array $passportKeys = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildJuntraServerSchema();
        (require database_path('migrations/2026_11_10_000000_create_juntra_chat_slips_table.php'))->up();
        (require database_path('migrations/2026_11_24_000000_add_claim_columns_to_juntra_chat_slips_table.php'))->up();

        if (self::$passportKeys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            self::$passportKeys = [$private, openssl_pkey_get_details($key)['key']];
        }

        config([
            'passport.private_key' => self::$passportKeys[0],
            'passport.public_key' => self::$passportKeys[1],
            'services.juntra.server_client_ids' => [],
            'services.juntra.url' => self::JUNTRA,
            'services.juntra.chat_slip_relay' => true,
            'services.juntra.chat_slip_choice' => true,
            'services.juntra.chat_slip_ping_token' => str_repeat('t', 32),
        ]);

        Storage::fake('local');
        Storage::disk('local')->put('fortune/slips/fbweb_choice.jpg', 'fake-slip-bytes-'.uniqid());
        Cache::flush();

        Http::fake([
            'api.slipok.com/*' => Http::response([
                'success' => true,
                'message' => '✅',
                'data' => [
                    'success' => true,
                    'transRef' => self::REF,
                    'amount' => 99.00,
                    'sendingBank' => '014',
                    'receivingBank' => '004',
                    'transTimestamp' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
                    'sender' => ['displayName' => 'นาย ทดสอบ ผู้โอน', 'name' => 'MR. TEST'],
                    'receiver' => [
                        'displayName' => 'จันทรา พยากรณ์',
                        'name' => 'CHANTRA',
                        'account' => ['value' => 'xxx-x-x5514-x'],
                    ],
                ],
            ]),
            'jw.test/*' => Http::response(['ok' => true]),
        ]);
    }

    protected function tearDown(): void
    {
        FortuneTellingSetting::clearSettingsCache();

        parent::tearDown();
    }

    // ─── helpers ────────────────────────────────────────────────────────

    private function relay(): JuntraChatSlipRelay
    {
        return app(JuntraChatSlipRelay::class);
    }

    private function hold(): array
    {
        return $this->relay()->handle('facebook', self::PSID, 'fortune/slips/fbweb_choice.jpg', hold: true);
    }

    private function owner(): string
    {
        return JuntraChatSlip::ownerKey('facebook', self::PSID);
    }

    private function fakeReading(int $id = 555): FortuneReading
    {
        return (new FortuneReading)->forceFill(['id' => $id]);
    }

    private function pinged(): bool
    {
        return Http::recorded(fn (HttpRequest $r) => str_starts_with($r->url(), self::JUNTRA))->isNotEmpty();
    }

    private function actingAsJuntraServer(): void
    {
        $client = app(ClientRepository::class)->create(null, 'Juntra Chantra SSO', self::JUNTRA_REDIRECT, 'oauth_users');
        Passport::actingAsClient($client, [], 'api-oauth');
    }

    private function server(string $path, array $body)
    {
        return $this->withToken('server-token')->postJson('/api/v1/juntra/server/'.$path, $body);
    }

    // ─── 1. เก็บสิทธิ์ ──────────────────────────────────────────────────

    public function test_holding_reserves_the_ref_gives_a_code_and_does_not_ring_the_web(): void
    {
        $result = $this->hold();

        $this->assertSame(JuntraChatSlipRelay::HELD, $result['outcome']);
        $this->assertSame(99.0, $result['amount']);
        $this->assertMatchesRegularExpression('/^FB-[ABCDEFGHJKMNPRSTUVWXYZ2-9]{8}$/', $result['claim_code']);

        $row = JuntraChatSlip::where('trans_ref', self::REF)->firstOrFail();
        $this->assertSame(JuntraChatSlip::HELD, $row->status);
        $this->assertSame($result['claim_code'], $row->claim_code);
        $this->assertSame(0, (int) $row->ping_attempts);

        $sv = SlipVerification::where('trans_ref', self::REF)->firstOrFail();
        $this->assertSame('juntraweb', $sv->consumed_by_platform);
        $this->assertSame($this->owner(), $sv->consumed_by_user_id);

        $this->assertFalse($this->pinged(), 'ยังไม่เลือก = ห้ามกดกริ่งเว็บ');
        $this->assertNull(JuntraChatSlipRelay::customerMessage($result), 'held = ผู้เรียกส่งกล่องเลือกเอง');
    }

    public function test_sending_the_held_slip_again_gives_back_the_same_code(): void
    {
        $first = $this->hold();
        $again = $this->hold();

        $this->assertSame(JuntraChatSlipRelay::HELD, $again['outcome']);
        $this->assertSame($first['claim_code'], $again['claim_code']);
        $this->assertSame(1, JuntraChatSlip::count());
        $this->assertFalse($this->pinged());
    }

    public function test_the_web_cannot_see_or_bind_a_held_slip(): void
    {
        $this->hold();
        $this->actingAsJuntraServer();

        $this->travel(5)->minutes();
        $this->server('chat-slips/pending', [])->assertOk()->assertJsonCount(0, 'data');
        $this->server('chat-slips/fetch', ['trans_ref' => self::REF])
            ->assertOk()
            ->assertJsonPath('data.status', 'held')
            ->assertJsonMissingPath('data.account');

        $this->server('slips/claim', [
            'trans_ref' => self::REF,
            'amount' => 99,
            'user_ref' => '15',
            'topup_ref' => 'TUP-HELD0001',
            'chat_owner' => $this->owner(),
        ])->assertStatus(409);

        $this->assertSame($this->owner(), SlipVerification::where('trans_ref', self::REF)->value('consumed_by_user_id'));
        $this->server('chat-slips/resolve', ['trans_ref' => self::REF, 'outcome' => 'credited'])->assertStatus(409);
    }

    // ─── 2. เลือกเว็บ ───────────────────────────────────────────────────

    public function test_choosing_the_web_parks_the_slip_and_rings_once_for_the_owner_only(): void
    {
        $code = $this->hold()['claim_code'];

        $this->assertSame(JuntraChatSlipRelay::NOT_FOUND, $this->relay()->releaseToWeb('facebook', 'SOMEONE-ELSE', $code)['outcome']);
        $this->assertSame(JuntraChatSlipRelay::NOT_FOUND, $this->relay()->releaseToWeb('facebook', self::PSID, 'FB-AAAAAAAA')['outcome']);
        $this->assertSame(JuntraChatSlip::HELD, JuntraChatSlip::value('status'));

        $result = $this->relay()->releaseToWeb('facebook', self::PSID, FbChatSlipChoice::webPayload($code));

        $this->assertSame(JuntraChatSlipRelay::NOT_FOUND, $result['outcome'], 'payload ไม่ใช่รหัส — ผู้เรียกต้องแปลงก่อน');

        $result = $this->relay()->releaseToWeb('facebook', self::PSID, FbChatSlipChoice::codeFromPayload(FbChatSlipChoice::webPayload($code)));
        $this->assertSame(JuntraChatSlipRelay::PARKED, $result['outcome']);

        $row = JuntraChatSlip::firstOrFail();
        $this->assertSame(JuntraChatSlip::VIA_WEB, $row->claimed_via);
        $this->assertNotNull($row->claimed_at);
        $this->assertSame(1, (int) $row->ping_attempts);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::JUNTRA.'/api/server/chat-slips/ping'
            && $r->data() === ['trans_ref' => self::REF]);

        // กดซ้ำ = ทางเดิม (ยังพัก → กดกริ่งซ้ำได้ ไม่สร้างอะไรใหม่)
        $this->assertSame(JuntraChatSlipRelay::PARKED, $this->relay()->releaseToWeb('facebook', self::PSID, $code)['outcome']);
        $this->assertSame(1, JuntraChatSlip::count());
        $this->assertSame(1, SlipVerification::count());
    }

    public function test_the_web_sweeper_counts_age_from_the_choice_not_from_the_slip(): void
    {
        $code = $this->hold()['claim_code'];
        // ลูกค้าเก็บสิทธิ์ไว้ 5 วันแล้วค่อยกดใช้ที่เว็บ
        JuntraChatSlip::query()->update(['created_at' => now()->subDays(5)]);
        Http::fake(['jw.test/*' => Http::response([], 502)]); // กริ่งไม่ถึง → ต้องพึ่งตัวกวาด

        $this->relay()->releaseToWeb('facebook', self::PSID, $code);
        $this->actingAsJuntraServer();

        $this->server('chat-slips/pending', [])->assertOk()->assertJsonCount(0, 'data');
        $this->travel(2)->minutes();
        $this->server('chat-slips/pending', [])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.trans_ref', self::REF);
    }

    // ─── 3. ใช้ในไลน์ ───────────────────────────────────────────────────

    public function test_claiming_on_line_moves_the_ref_to_the_line_bill_and_is_single_use(): void
    {
        $code = $this->hold()['claim_code'];
        $made = 0;

        $claim = $this->relay()->claimForLine(strtolower($code), self::LINE_UID, function () use (&$made) {
            $made++;

            return $this->fakeReading(555);
        });

        $this->assertSame(JuntraChatSlipRelay::CLAIMED_LINE, $claim['outcome']);
        $this->assertSame(555, $claim['reading']->id);
        $this->assertSame(1, $made);

        $row = JuntraChatSlip::firstOrFail();
        $this->assertSame(JuntraChatSlip::USED_LINE, $row->status);
        $this->assertSame(JuntraChatSlip::VIA_LINE, $row->claimed_via);
        $this->assertSame(self::LINE_UID, $row->claimed_by);
        $this->assertSame(555, $row->claimed_reading_id);

        $sv = SlipVerification::where('trans_ref', self::REF)->firstOrFail();
        $this->assertSame('line', $sv->consumed_by_platform);
        $this->assertSame(self::LINE_UID, $sv->consumed_by_user_id);
        $this->assertSame(555, (int) $sv->fortune_reading_id);
        $this->assertSame($this->owner(), $sv->raw['claimed_from']);
        $this->assertSame($code, $sv->raw['claim_code']);

        // ใช้ซ้ำในไลน์ (คนเดิม/คนอื่น) ไม่ได้ · ไม่สร้างบิลใหม่
        $again = $this->relay()->claimForLine($code, 'U-OTHER', function () use (&$made) {
            $made++;

            return $this->fakeReading(556);
        });
        $this->assertSame(JuntraChatSlipRelay::USED_LINE, $again['outcome']);
        $this->assertSame(1, $made);

        // ใช้ที่เว็บไม่ได้ (เจ้าของสลิปกดปุ่มเว็บทีหลัง) · ไม่กดกริ่ง
        $web = $this->relay()->releaseToWeb('facebook', self::PSID, $code);
        $this->assertSame(JuntraChatSlipRelay::USED_LINE, $web['outcome']);
        $this->assertSame(FbChatSlipChoice::USED_ON_LINE_TEXT, JuntraChatSlipRelay::customerMessage($web));
        $this->assertFalse($this->pinged());
        $this->assertSame(JuntraChatSlip::USED_LINE, $row->fresh()->status);

        // เว็บผูกด้วยตัวตนแชทไม่ได้แล้ว
        $this->actingAsJuntraServer();
        $this->server('slips/claim', [
            'trans_ref' => self::REF, 'amount' => 99, 'user_ref' => '15', 'topup_ref' => 'TUP-LATE0001', 'chat_owner' => $this->owner(),
        ])->assertStatus(409);
        $this->assertSame(self::LINE_UID, SlipVerification::where('trans_ref', self::REF)->value('consumed_by_user_id'));
    }

    public function test_after_choosing_the_web_the_code_no_longer_works_on_line(): void
    {
        $code = $this->hold()['claim_code'];
        $this->relay()->releaseToWeb('facebook', self::PSID, $code);

        $claim = $this->relay()->claimForLine($code, self::LINE_UID, fn () => $this->fakeReading());

        $this->assertSame(JuntraChatSlipRelay::USED_WEB, $claim['outcome']);
        $this->assertSame(JuntraChatSlip::PARKED, JuntraChatSlip::value('status'));
        $this->assertSame('juntraweb', SlipVerification::where('trans_ref', self::REF)->value('consumed_by_platform'));
    }

    public function test_a_failed_line_bill_rolls_everything_back_and_keeps_the_right(): void
    {
        $code = $this->hold()['claim_code'];

        try {
            $this->relay()->claimForLine($code, self::LINE_UID, fn () => null);
            $this->fail('สร้างบิลไม่ได้ต้องโยน (ให้ transaction ย้อน)');
        } catch (\RuntimeException $e) {
            // คาดไว้
        }

        $row = JuntraChatSlip::firstOrFail();
        $this->assertSame(JuntraChatSlip::HELD, $row->status);
        $this->assertNull($row->claimed_by);
        $this->assertSame($this->owner(), SlipVerification::where('trans_ref', self::REF)->value('consumed_by_user_id'));

        // ลองใหม่ได้
        $this->assertSame(JuntraChatSlipRelay::CLAIMED_LINE, $this->relay()->claimForLine($code, self::LINE_UID, fn () => $this->fakeReading())['outcome']);
    }

    public function test_a_held_slip_whose_registry_row_changed_hands_cannot_be_claimed(): void
    {
        $code = $this->hold()['claim_code'];
        SlipVerification::where('trans_ref', self::REF)->update(['consumed_by_user_id' => '15']);

        $claim = $this->relay()->claimForLine($code, self::LINE_UID, fn () => $this->fakeReading());

        $this->assertSame(JuntraChatSlipRelay::DUPLICATE, $claim['outcome']);
        $this->assertSame(JuntraChatSlip::HELD, JuntraChatSlip::value('status'));
        $this->assertSame('15', SlipVerification::where('trans_ref', self::REF)->value('consumed_by_user_id'));
    }

    // ─── 3b. ท่อใช้สิทธิ์ในไลน์ (FortuneConversationService) ──────────────

    private function lineService(): FbChatSlipRedeemProbe
    {
        Schema::table('fortune_readings', function (Blueprint $table) {
            foreach (['facebook_user_id', 'facebook_user_name', 'response_type', 'ai_provider', 'platform', 'platform_user_id'] as $col) {
                $table->string($col)->nullable();
            }
            foreach (['user_profile', 'questions', 'ai_response', 'conversation_state'] as $col) {
                $table->text($col)->nullable();
            }
            $table->unsignedInteger('partial_rounds')->default(0);
            $table->decimal('amount_paid', 10, 2)->default(0);
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('paid_at')->nullable();
        });

        // ตัวสร้าง FortuneConversationService → FortuneAIService อ่านคีย์ AI จากตารางนี้ (ว่าง = ไม่มีคีย์)
        Schema::create('ai_content_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->nullable();
            $table->string('group')->nullable();
            $table->timestamps();
        });

        return new FbChatSlipRedeemProbe(FortuneTellingSetting::getSettings());
    }

    public function test_redeeming_on_line_opens_the_reading_from_the_checked_slip_without_calling_slipok_again(): void
    {
        $code = $this->hold()['claim_code'];
        $svc = $this->lineService();
        Http::fake(); // ห้ามยิงอะไรออกไปอีก

        $resp = $svc->redeemFbChatSlipOnLine(self::LINE_UID, FbChatSlipChoice::codeFromText('ขอใช้สิทธิ์จากเพจ '.$code));

        $this->assertSame('probe_opened', $resp['action']);
        $this->assertStringStartsWith('✅ รับสิทธิ์จากเพจเฟซบุ๊คเรียบร้อยค่ะ (ยอด 99.00 บาท)', $resp['message']);
        $this->assertCount(1, $svc->evaluated);
        $this->assertSame('approve', $svc->evaluated[0]['eval']['decision']);
        $this->assertSame(self::REF, $svc->evaluated[0]['verify']['transRef']);
        $this->assertSame('line', $svc->evaluated[0]['platform']);
        Http::assertNothingSent();

        $reading = FortuneReading::findOrFail($svc->evaluated[0]['reading_id']);
        $this->assertSame(self::LINE_UID, $reading->facebook_user_id);
        $this->assertSame('line', $reading->platform);
        $this->assertSame((int) $reading->id, (int) SlipVerification::where('trans_ref', self::REF)->value('fortune_reading_id'));
        $this->assertSame(JuntraChatSlip::USED_LINE, JuntraChatSlip::value('status'));

        // ส่งรหัสเดิมซ้ำ = "ใช้ที่นี่แล้ว" ไม่เปิดซ้ำ
        $again = $svc->redeemFbChatSlipOnLine(self::LINE_UID, $code);
        $this->assertSame('fb_chat_slip_already_here', $again['action']);
        $this->assertCount(1, $svc->evaluated);

        // คนอื่นเอารหัสไปใช้ = ใช้ไปแล้ว
        $this->assertSame('fb_chat_slip_used_elsewhere', $svc->redeemFbChatSlipOnLine('U-OTHER', $code)['action']);
    }

    public function test_a_small_amount_goes_down_the_underpaid_lane_not_approve(): void
    {
        $code = $this->hold()['claim_code'];
        JuntraChatSlip::query()->update(['amount' => 20]);
        $svc = $this->lineService();

        $svc->redeemFbChatSlipOnLine(self::LINE_UID, $code);

        $this->assertSame('reject_amount', $svc->evaluated[0]['eval']['decision']);
    }

    public function test_redeem_keeps_the_right_when_line_is_busy_or_a_bill_waits(): void
    {
        $code = $this->hold()['claim_code'];
        $svc = $this->lineService();

        $svc->paidActive = true;
        $this->assertSame('fb_chat_slip_busy', $svc->redeemFbChatSlipOnLine(self::LINE_UID, $code)['action']);
        $svc->paidActive = false;

        FortuneReading::create([
            'facebook_user_id' => self::LINE_UID,
            'platform_user_id' => self::LINE_UID,
            'platform' => 'line',
            'reading_type' => FortuneReading::READING_TYPE_DEEP,
            'conversation_status' => FortuneReading::STATUS_PENDING_PAYMENT,
            'bill_reference' => 'TEST-WAIT',
        ]);
        $this->assertSame('fb_chat_slip_bill_waiting', $svc->redeemFbChatSlipOnLine(self::LINE_UID, $code)['action']);

        $this->assertSame([], $svc->evaluated);
        $this->assertSame(JuntraChatSlip::HELD, JuntraChatSlip::value('status'));
        $this->assertSame($this->owner(), SlipVerification::where('trans_ref', self::REF)->value('consumed_by_user_id'));
    }

    public function test_redeem_tells_the_truth_for_unknown_and_web_used_codes(): void
    {
        $code = $this->hold()['claim_code'];
        $svc = $this->lineService();

        $unknown = $svc->redeemFbChatSlipOnLine(self::LINE_UID, 'FB-AAAAAAAA');
        $this->assertSame('fb_chat_slip_not_found', $unknown['action']);
        $this->assertTrue($unknown['not_found']);
        $this->assertStringContainsString('FB-AAAAAAAA', $unknown['message']);

        $this->relay()->releaseToWeb('facebook', self::PSID, $code);
        $this->assertSame('fb_chat_slip_used_on_web', $svc->redeemFbChatSlipOnLine(self::LINE_UID, $code)['action']);
        $this->assertSame([], $svc->evaluated);
    }

    // ─── 4. รหัส ────────────────────────────────────────────────────────

    public function test_claim_codes_parse_from_what_customers_really_send(): void
    {
        $this->assertSame('FB-7K3WX9PM', JuntraChatSlip::normalizeClaimCode('fb-7k3wx9pm'));
        $this->assertSame('FB-7K3WX9PM', JuntraChatSlip::normalizeClaimCode('FB 7K3W X9PM'));
        $this->assertNull(JuntraChatSlip::normalizeClaimCode('FB-7K3QX9PM'), 'Q ไม่อยู่ในชุดรหัส');
        $this->assertNull(JuntraChatSlip::normalizeClaimCode('FB-7K3WX9P'));
        $this->assertNull(JuntraChatSlip::normalizeClaimCode('XX-7K3WX9PM'));

        $this->assertSame('FB-7K3WX9PM', FbChatSlipChoice::codeFromText('ขอใช้สิทธิ์จากเพจ FB-7K3WX9PM'));
        $this->assertSame('FB-7K3WX9PM', FbChatSlipChoice::codeFromText('fb-7k3wx9pm'));
        $this->assertSame('FB-7K3WX9PM', FbChatSlipChoice::codeFromText('FB7K3WX9PM ค่ะ'));
        $this->assertNull(FbChatSlipChoice::codeFromText('ดูดวงความรักหน่อยค่ะ'));
        $this->assertNull(FbChatSlipChoice::codeFromText('FB12345678'), 'มี 1 = ไม่ใช่รหัสของเรา');
        $this->assertNull(FbChatSlipChoice::codeFromText(str_repeat('ยาว', 40).' FB-7K3WX9PM'), 'ข้อความยาว = ไม่จับ');

        $this->assertSame('FBSLIP_WEB_FB7K3WX9PM', FbChatSlipChoice::webPayload('FB-7K3WX9PM'));
        $this->assertSame('FB-7K3WX9PM', FbChatSlipChoice::codeFromPayload('FBSLIP_WEB_FB7K3WX9PM'));
        $this->assertNull(FbChatSlipChoice::codeFromPayload('FBSLIP_WEB_FB7K3QX9PM'), 'รหัสผิดรูป');
        $this->assertNull(FbChatSlipChoice::codeFromPayload('WEB_ROOM'));

        for ($i = 0; $i < 300; $i++) {
            $c = JuntraChatSlip::newClaimCode();
            $this->assertSame($c, JuntraChatSlip::normalizeClaimCode($c));
            $this->assertStringNotContainsString('QR', $c);
        }
    }

    // ─── 5. ข้อความ Messenger ───────────────────────────────────────────

    public function test_messenger_copy_never_trips_the_fb_web_only_gates(): void
    {
        foreach (FbChatSlipChoice::messengerLines() as $name => $text) {
            $this->assertFalse(FacebookWebhookService::containsMoneyText($text), $name.': '.$text);
        }

        foreach ([FbChatSlipChoice::LABEL_LINE, FbChatSlipChoice::LABEL_WEB] as $label) {
            $this->assertLessThanOrEqual(FbChatSlipChoice::LABEL_MAX, mb_strlen($label), $label);
            $this->assertFalse(FacebookWebhookService::containsPriceText($label), $label);
            $this->assertSame(0, preg_match(FortuneChannelManager::FB_WEB_ONLY_SALE_TITLE_PATTERN, $label), $label);
        }
        $this->assertSame(0, preg_match(FortuneChannelManager::FB_WEB_ONLY_SALE_PAYLOAD_PATTERN, FbChatSlipChoice::webPayload('FB-7K3WX9PM')));

        // รหัสสุ่มใด ๆ ในหัวกล่องต้องไม่ทำให้ทั้งข้อความโดนบล็อก (เช่น "QR")
        for ($i = 0; $i < 300; $i++) {
            $text = FbChatSlipChoice::choiceText(39.17, JuntraChatSlip::newClaimCode(), '@002dqcls');
            $this->assertFalse(FacebookWebhookService::containsMoneyText($text), $text);
            $this->assertLessThanOrEqual(FbChatSlipChoice::BOX_TEXT_MAX, mb_strlen($text));
        }

        $this->assertSame(FbChatSlipChoice::NOT_FOUND_TEXT, JuntraChatSlipRelay::customerMessage(['outcome' => JuntraChatSlipRelay::NOT_FOUND]));
    }

    public function test_the_choice_box_has_a_line_link_with_the_code_and_a_web_postback(): void
    {
        $box = FbChatSlipChoice::choiceBox(99.0, 'FB-7K3WX9PM', '002dqcls');

        $payload = $box['attachment']['payload'];
        $this->assertSame('button', $payload['template_type']);
        $this->assertStringContainsString('FB-7K3WX9PM', $payload['text']);
        $this->assertStringContainsString('@002dqcls', $payload['text']);
        $this->assertStringContainsString('99.00', $payload['text']);

        [$line, $web] = $payload['buttons'];
        $this->assertSame('web_url', $line['type']);
        $this->assertStringStartsWith('https://line.me/R/oaMessage/%40002dqcls/?', $line['url']);
        $this->assertSame('ขอใช้สิทธิ์จากเพจ FB-7K3WX9PM', rawurldecode(substr($line['url'], strpos($line['url'], '?') + 1)));
        $this->assertSame(0, preg_match(FacebookWebhookService::FB_WEB_ONLY_MONEY_URL_PATTERN, $line['url']));
        $this->assertSame('postback', $web['type']);
        $this->assertSame('FBSLIP_WEB_FB7K3WX9PM', $web['payload']);

        $this->assertNull(FbChatSlipChoice::choiceBox(99.0, 'FB-7K3WX9PM', null), 'ไม่มีไอดีไลน์ = ทำกล่องไม่ได้ (ผู้เรียกถอยไปเติมเว็บ)');
        $this->assertNull(FbChatSlipChoice::choiceBox(99.0, 'FB-7K3WX9PM', ''));
    }
}

/**
 * ตัวแทนท่อตัดบิล: จับผลตรวจที่ส่งเข้า respondWithEvaluatedSlip แล้วจำลองว่าเปิดดวงสำเร็จ
 * (ท่อจริงแตะตารางค่าคอม/แจ้งเตือนอีกมาก — ล็อกแยกในเทสต์ของท่อนั้นแล้ว)
 */
class FbChatSlipRedeemProbe extends FortuneConversationService
{
    public array $evaluated = [];

    public bool $paidActive = false;

    public function hasPaidActiveReading(string $userId): bool
    {
        return $this->paidActive;
    }

    protected function respondWithEvaluatedSlip(FortuneReading $recentCeltic, array $verify, array $eval, string $platform, string $userId): array
    {
        $this->evaluated[] = [
            'reading_id' => $recentCeltic->id,
            'verify' => $verify,
            'eval' => $eval,
            'platform' => $platform,
            'user_id' => $userId,
        ];
        $recentCeltic->forceFill(['is_paid' => true])->save();

        return ['action' => 'probe_opened', 'message' => 'เปิดไพ่ได้เลยค่ะ', 'reading' => $recentCeltic];
    }
}
