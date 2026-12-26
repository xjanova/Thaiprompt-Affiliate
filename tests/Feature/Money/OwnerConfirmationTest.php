<?php

namespace Tests\Feature\Money;

use App\Http\Middleware\RequireTwoFactor;
use App\Mail\AccountSecurityNoticeMail;
use App\Models\GiftSend;
use App\Models\LineOaSetting;
use App\Models\MobileAuthToken;
use App\Models\TwoFactorUserSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\Security\OwnerConfirmationService;
use App\Services\WalletService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\DrivesMobileAppLogin;

/**
 * 🔒 เรื่องที่กระทบสิทธิ์เข้าบัญชีหรือเงิน ต้องยืนยันตัวเจ้าของก่อน (2026-12-23)
 *
 *  1. PIN แรกที่ตั้งบนเว็บ โอนเงินออกได้หลังรอ 24 ชม. หรือยืนยันตัวเจ้าของแล้ว
 *  2. ผูก เปลี่ยน ยกเลิก LINE ที่ใช้เข้าสู่ระบบ ต้องยืนยันตัวเจ้าของ
 *  3. แอดมินเปลี่ยน PIN ของตัวเองต้องใส่ PIN เดิม และล้างตัวนับ PIN ผิดของตัวเองไม่ได้
 *
 *  4. ให้แอปเข้าบัญชีจากเว็บที่ล็อกอินอยู่ ต้องยืนยันตัวเจ้าของ และแอปที่ยังไม่พิสูจน์ตัวเจ้าของ ตั้ง PIN แรกแล้วต้องรอ
 *  5. บัญชีที่ระบบตั้งอีเมลให้ ต้องยืนยันตัวเจ้าของก่อนเพิ่มอีเมลแรก
 *  6. เปิด 2FA ครั้งแรกต้องยืนยันตัวเจ้าของ
 *
 * (สมัครใหม่ด้วย LINE ไม่ติดขั้นตอนเพิ่ม: Tests\Feature\Auth\LineOneTapSignupTest และเทสต์ท้ายไฟล์นี้)
 *
 * @group wallet
 */
class OwnerConfirmationTest extends MoneyTestCase
{
    use DrivesMobileAppLogin;

    private const PIN = '482913';

    private const PASSWORD = 'Owner-pass-123';

    private const OLD_LINE = 'U00000000000000000000000000000001';

    private const NEW_LINE = 'U00000000000000000000000000000002';

    /** สิ่งที่ LINE ปลอมตอบกลับ (แก้ต่อเทสต์ได้) */
    private string $lineProfileId = self::NEW_LINE;

    /** @var array<string, mixed> */
    private array $lineClaims = [];

    private string $lineIdToken = 'line-id-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();

        foreach (['transfer_fee_type' => 'fixed', 'transfer_fee_amount' => '0', 'transfer_min_amount' => '10'] as $key => $value) {
            WalletSetting::updateOrCreate(['key' => $key], ['group' => 'limits', 'value' => $value, 'type' => is_numeric($value) ? 'number' : 'string', 'label' => $key, 'is_active' => true]);
        }
        Cache::forget('wallet_settings');

        LineOaSetting::create([
            'login_channel_id' => '1650000000',
            'channel_secret' => 'secret',
            'redirect_uri' => 'https://example.test/auth/line/callback',
            'enable_line_messaging' => false,
            'require_line_registration' => false,
            'is_active' => true,
        ]);
        Cache::forget('line_oa_settings');

        Http::fake([
            'api.line.me/oauth2/v2.1/token' => fn () => Http::response(['access_token' => 'line-access-token', 'id_token' => $this->lineIdToken, 'expires_in' => 2592000]),
            'api.line.me/oauth2/v2.1/verify*' => fn (HttpRequest $request) => Http::response($this->lineClaims + [
                'sub' => self::OLD_LINE, 'nonce' => $request['nonce'] ?? '', 'amr' => ['pwd'], 'auth_time' => now()->getTimestamp(),
            ]),
            'api.line.me/v2/profile' => fn () => Http::response(['userId' => $this->lineProfileId, 'displayName' => 'ไลน์ใหม่', 'pictureUrl' => 'https://profile.line-scdn.net/x']),
            '*' => Http::response([], 200),
        ]);
    }

    // ───────────── ตัวช่วย ─────────────

    /** เจ้าของบัญชีที่สมัครมานานแล้ว มีอีเมลจริงและรหัสผ่าน */
    private function owner(array $attrs = [], float $balance = 1000): User
    {
        $user = $this->makeUser('เจ้าของ', $balance);
        $user->forceFill($attrs + [
            'email' => 'owner'.$user->id.'@gmail.com',
            'password' => Hash::make(self::PASSWORD),
            'created_at' => now()->subMonth(),
        ])->save();

        return $user->fresh();
    }

    private function admin(string $role = 'super_admin'): User
    {
        return $this->owner(['role' => $role, 'is_super_admin' => $role === 'super_admin']);
    }

    private function givePin(User $user, string $pin = self::PIN): Wallet
    {
        $user->wallet->forceFill(['pin_hash' => password_hash($pin, PASSWORD_DEFAULT)])->save();

        return $user->wallet->fresh();
    }

    private function setFirstWebPin(User $user): TestResponse
    {
        return $this->actingAs($user)->postJson(route('gifts.pin'), ['pin' => self::PIN, 'pin_confirmation' => self::PIN])->assertOk();
    }

    private function transfer(User $user, Wallet $to, string $pin = self::PIN): TestResponse
    {
        return $this->actingAs($user)->post(route('user.wallet.transfer.submit'), ['wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => $pin]);
    }

    private function confirm(User $user, string $purpose, string $method, string $secret): TestResponse
    {
        $field = ['pin' => 'pin', 'password' => 'password', 'email' => 'email_code'][$method];

        return $this->actingAs($user)->post(route('account.confirm.submit', $purpose), ['method' => $method, $field => $secret]);
    }

    /** กดยืนยันผ่าน LINE แล้ว LINE ส่งกลับมา */
    private function confirmWithLine(User $user, string $purpose): TestResponse
    {
        $url = $this->actingAs($user)->post(route('account.confirm.line', $purpose))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('login', $query['prompt']);
        $this->assertArrayHasKey('max_age', $query);

        return $this->get('/auth/line/callback?'.http_build_query(['code' => 'line-code', 'state' => $query['state']]));
    }

    /** เลือกบัญชี LINE แล้วกลับมาที่ callback (หลัง link() พาไป LINE) */
    private function finishLink(User $user): TestResponse
    {
        return $this->actingAs($user)->get('/auth/line/callback?'.http_build_query(['code' => 'line-code', 'state' => session('line_link_state')]));
    }

    private function assertBalance(float $expected, User $user): void
    {
        $this->assertEquals($expected, (float) Wallet::where('user_id', $user->id)->value('balance'));
    }

    // ───────────── 1. PIN แรกที่ตั้งบนเว็บ ─────────────

    public function test_first_web_pin_cannot_move_money_on_any_channel_until_the_wait_ends(): void
    {
        $owner = $this->owner();
        $to = $this->makeUser('ผู้รับ')->wallet;

        $this->setFirstWebPin($owner)->assertJsonPath('data.has_pin', true);
        $this->assertNotNull(app(WalletService::class)->webPinWaitMessage($owner->wallet->fresh()));
        Mail::assertSent(AccountSecurityNoticeMail::class, fn ($mail) => $mail->hasTo($owner->email));
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'security', 'title' => '🔐 ตั้ง PIN กระเป๋าเงินแล้ว']);

        $this->transfer($owner, $to)->assertRedirect(route('user.wallet.transfer'))->assertSessionHas('error');
        $this->actingAs($owner)->postJson(route('user.wallet.qr-transfer.process'), ['wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => self::PIN])
            ->assertStatus(422)->assertJsonPath('code', 'PIN_WAITING');
        foreach (['user.wallet.transfer', 'user.wallet.qr-transfer'] as $page) {
            $this->actingAs($owner)->get(route($page))->assertOk()
                ->assertSee('PIN ยังโอนเงินไม่ได้')->assertSee(route('account.confirm', 'wallet-pin'), false);
        }

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/wallet/transfer', ['wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => self::PIN])
            ->assertStatus(403)->assertJsonPath('code', 'PIN_WAITING');

        try {
            app(WalletService::class)->transferWithFee($owner->wallet->fresh(), $to, 100, self::PIN);
            $this->fail('ชั้นบริการต้องปฏิเสธด้วย');
        } catch (\Exception $e) {
            $this->assertStringContainsString('PIN ที่เพิ่งตั้ง', $e->getMessage());
        }
        $this->assertBalance(1000, $owner);

        // ครบเวลา = ใช้ได้เอง
        $this->travel(PosCurrentStaffService::WEB_PIN_WAIT_HOURS)->hours();
        $this->travel(1)->minutes();
        $this->transfer($owner, $to)->assertRedirect(route('user.wallet.index'));
        $this->assertBalance(900, $owner);
    }

    public function test_owner_password_or_email_code_lets_the_web_pin_work_at_once(): void
    {
        $to = $this->makeUser('ผู้รับ')->wallet;

        // รหัสผ่านผิด → ยังโอนไม่ได้ · ถูก → โอนได้ทันที
        $owner = $this->owner();
        $this->setFirstWebPin($owner);
        $this->actingAs($owner)->get(route('account.confirm', ['purpose' => 'wallet-pin', 'back' => '/user/wallet/qr-transfer']))
            ->assertOk()->assertSee('อย่ายืนยัน')->assertSee('รหัสทางอีเมล')->assertDontSee('id="oc-pin"', false);
        $this->confirm($owner, 'wallet-pin', 'password', 'wrong')->assertRedirect(route('account.confirm', 'wallet-pin'))->assertSessionHasErrors('confirm');
        $this->confirm($owner, 'wallet-pin', 'pin', self::PIN)->assertSessionHasErrors('confirm'); // PIN ใหม่ยืนยันตัวเองไม่ได้
        $this->transfer($owner, $to)->assertSessionHas('error');
        $this->assertBalance(1000, $owner);

        $this->confirm($owner, 'wallet-pin', 'password', self::PASSWORD)->assertRedirect('/user/wallet/qr-transfer')->assertSessionHas('success');
        $this->transfer($owner, $to)->assertRedirect(route('user.wallet.index'));
        $this->assertBalance(900, $owner);

        // รหัสจากอีเมลเดิมของบัญชี
        $other = $this->owner();
        $this->setFirstWebPin($other);
        $this->actingAs($other)->post(route('account.confirm.code', 'wallet-pin'))->assertSessionHas('confirm_code_sent');
        $this->confirm($other, 'wallet-pin', 'email', '000000')->assertSessionHasErrors('confirm');
        $this->confirm($other, 'wallet-pin', 'email', (string) Cache::get('otp:'.$other->email)['otp'])->assertSessionHas('success');
        $this->transfer($other, $to)->assertRedirect(route('user.wallet.index'));
        $this->assertBalance(900, $other);
    }

    public function test_line_only_member_confirms_the_web_pin_with_a_fresh_line_login(): void
    {
        $owner = $this->owner(['email' => 'uabc@line.user', 'line_user_id' => self::OLD_LINE]);
        $to = $this->makeUser('ผู้รับ')->wallet;
        $this->setFirstWebPin($owner);

        // เซสชัน LINE ที่ค้างในเครื่อง / LINE คนอื่น / ไม่บอกวิธีหรือเวลาล็อกอิน / ล็อกอินไว้ก่อนหน้า = ไม่ผ่าน
        foreach ([
            ['amr' => ['linesso']],
            ['amr' => ['pwd', 'lineautologin']],
            ['sub' => self::NEW_LINE],
            ['nonce' => 'other-login'],
            ['amr' => null],
            ['auth_time' => null],
            ['auth_time' => now()->subMinutes(5)->getTimestamp()],
        ] as $claims) {
            $this->lineClaims = $claims;
            $this->confirmWithLine($owner, 'wallet-pin')->assertRedirect(route('account.confirm', 'wallet-pin'))->assertSessionHasErrors('confirm');
        }
        $this->transfer($owner, $to)->assertSessionHas('error');
        $this->assertBalance(1000, $owner);

        $this->lineClaims = ['amr' => ['lineqr']];
        $this->confirmWithLine($owner, 'wallet-pin')->assertRedirect(route('user.wallet.transfer'))->assertSessionHas('success');
        $this->transfer($owner, $to)->assertRedirect(route('user.wallet.index'));
        $this->assertBalance(900, $owner);
    }

    public function test_email_added_moments_ago_does_not_prove_ownership(): void
    {
        $owner = $this->owner(['email_added_at' => now()]);
        $this->setFirstWebPin($owner);

        $this->actingAs($owner)->get(route('account.confirm', 'wallet-pin'))->assertOk()->assertSee('ยังไม่มีวิธียืนยันตัว');
        $this->confirm($owner, 'wallet-pin', 'password', self::PASSWORD)->assertSessionHasErrors('confirm');
        $this->actingAs($owner)->post(route('account.confirm.code', 'wallet-pin'))->assertSessionHasErrors('confirm');
        $this->assertNotNull(app(WalletService::class)->webPinWaitMessage($owner->wallet->fresh()));
    }

    public function test_line_linked_moments_ago_does_not_prove_ownership(): void
    {
        // บัญชีที่ไม่มีอะไรให้ตรวจเลย: ผูก LINE ครั้งแรกได้ แต่ LINE นั้นยังใช้ยืนยันอย่างอื่นต่อไม่ได้
        $owner = $this->owner(['email' => 'fb_123@facebook.local']);
        $this->actingAs($owner)->get(route('line.link'))->assertRedirectContains('access.line.me');
        $this->finishLink($owner);
        $this->assertSame(self::NEW_LINE, $owner->fresh()->line_user_id);

        $owner = $owner->fresh();
        $this->setFirstWebPin($owner);
        $this->actingAs($owner)->get(route('account.confirm', 'wallet-pin'))->assertOk()->assertSee('ยังไม่มีวิธียืนยันตัว');
        $this->actingAs($owner)->post(route('account.confirm.line', 'wallet-pin'))
            ->assertRedirect(route('account.confirm', 'wallet-pin'))->assertSessionHasErrors('confirm');
    }

    public function test_wrong_passwords_are_limited(): void
    {
        $owner = $this->owner();
        $this->setFirstWebPin($owner);

        for ($i = 0; $i < 5; $i++) {
            $this->confirm($owner, 'wallet-pin', 'password', 'wrong-'.$i)->assertSessionHasErrors('confirm');
        }
        $this->confirm($owner, 'wallet-pin', 'password', self::PASSWORD)->assertSessionHasErrors('confirm');
        $this->assertStringContainsString('หลายครั้งเกินไป', session('errors')->first('confirm'));
    }

    public function test_pin_set_in_the_app_works_at_once_as_before(): void
    {
        $owner = $this->owner();
        $wallet = $this->givePin($owner);
        app(WalletService::class)->logAction($wallet, 'pin_changed', 'ตั้ง PIN ในแอป', 'info');

        $this->transfer($owner, $this->makeUser('ผู้รับ')->wallet)->assertRedirect(route('user.wallet.index'));
        $this->assertBalance(900, $owner);
        $this->assertSame(0, GiftSend::count());
    }

    // ───────────── 2. LINE ที่ใช้เข้าสู่ระบบ ─────────────

    public function test_linking_line_asks_the_owner_to_confirm_first(): void
    {
        $cases = [
            'มี LINE อยู่แล้ว' => $this->owner(['line_user_id' => self::OLD_LINE]),
            'มี PIN' => tap($this->owner(), fn (User $user) => $this->givePin($user)),
            'มีแค่อีเมลกับรหัสผ่าน' => $this->owner(),
        ];

        foreach ($cases as $case => $owner) {
            $before = $owner->line_user_id;

            $this->actingAs($owner)->get(route('line.link'))->assertRedirect(route('account.confirm', 'line-link'));
            $this->get(route('account.confirm', 'line-link'))->assertOk();
            $this->confirm($owner, 'line-link', 'password', 'wrong')->assertSessionHasErrors('confirm');

            // ข้ามหน้ายืนยันแล้วยิง callback เอง = ยังไม่ผูก
            $this->withSession(['line_link_state' => 'forced', 'line_link_mode' => true])
                ->get('/auth/line/callback?code=line-code&state=forced')->assertRedirect(route('account.confirm', 'line-link'));
            $this->assertSame($before, $owner->fresh()->line_user_id, $case);
        }
        Mail::assertNotSent(AccountSecurityNoticeMail::class);
    }

    public function test_confirmed_owner_can_change_line_once_and_is_notified(): void
    {
        $owner = $this->owner(['line_user_id' => self::OLD_LINE]);
        $this->givePin($owner);

        $this->confirm($owner, 'line-link', 'pin', self::PIN)->assertRedirect(route('line.link'));
        $this->get(route('line.link'))->assertRedirectContains('access.line.me');
        $this->finishLink($owner);

        $this->assertSame(self::NEW_LINE, $owner->fresh()->line_user_id);
        Mail::assertSent(AccountSecurityNoticeMail::class, fn ($mail) => $mail->hasTo($owner->email) && str_contains($mail->notice, 'ไลน์ใหม่'));

        // ผลยืนยันใช้ได้ครั้งเดียว
        $this->actingAs($owner->fresh())->get(route('line.link'))->assertRedirect(route('account.confirm', 'line-link'));
    }

    public function test_confirmation_does_not_carry_over_to_another_account_or_after_it_expires(): void
    {
        $owner = $this->owner(['line_user_id' => self::OLD_LINE]);
        $other = $this->owner();

        $this->confirm($owner, 'line-link', 'password', self::PASSWORD)->assertRedirect(route('line.link'));
        $this->actingAs($other)->get(route('line.link'))->assertRedirect(route('account.confirm', 'line-link'));

        $this->confirm($owner, 'line-link', 'password', self::PASSWORD);
        $this->travel(11)->minutes();
        $this->actingAs($owner)->get(route('line.link'))->assertRedirect(route('account.confirm', 'line-link'));
    }

    public function test_unlinking_line_needs_confirmation(): void
    {
        $owner = $this->owner(['line_user_id' => self::OLD_LINE]);

        $this->actingAs($owner)->post(route('line.unlink'))->assertRedirect(route('account.confirm', 'line-unlink'));
        $this->confirm($owner, 'line-unlink', 'password', 'wrong')->assertSessionHasErrors('confirm');
        $this->assertSame(self::OLD_LINE, $owner->fresh()->line_user_id);

        $this->confirm($owner, 'line-unlink', 'password', self::PASSWORD)->assertRedirect(route('user.profile'))->assertSessionHas('success');
        $this->assertNull($owner->fresh()->line_user_id);
        Mail::assertSent(AccountSecurityNoticeMail::class, fn ($mail) => $mail->hasTo($owner->email));
    }

    // ───────────── 3. PIN บนหน้าแอดมิน ─────────────

    public function test_admin_must_enter_the_current_pin_to_change_it(): void
    {
        $admin = $this->admin();
        $wallet = $this->givePin($admin);
        $new = ['pin' => '739154', 'pin_confirmation' => '739154'];

        $this->actingAs($admin)->get(route('admin.wallet.settings'))->assertOk()->assertSee('PIN เดิม');
        $this->actingAs($admin)->post(route('admin.wallet.set-pin'), $new)->assertSessionHasErrors('current_pin');
        $this->actingAs($admin)->post(route('admin.wallet.set-pin'), $new + ['current_pin' => '000001'])->assertSessionHasErrors('current_pin');
        $this->assertTrue($wallet->fresh()->verifyPIN(self::PIN));
        $this->assertSame(1, (int) $wallet->fresh()->failed_attempts);

        $this->actingAs($admin)->post(route('admin.wallet.set-pin'), $new + ['current_pin' => self::PIN])->assertSessionHas('success');
        $this->assertTrue($wallet->fresh()->verifyPIN('739154'));
        Mail::assertSent(AccountSecurityNoticeMail::class, fn ($mail) => $mail->hasTo($admin->email));

        // เปลี่ยนด้วย PIN เดิม = ใช้ได้ทันที
        $this->assertNull(app(WalletService::class)->webPinWaitMessage($wallet->fresh()));
    }

    public function test_first_admin_pin_waits_and_changing_it_is_not_a_shortcut(): void
    {
        $admin = $this->admin();
        $to = $this->makeUser('ผู้รับ')->wallet;
        $transfer = fn (string $pin) => $this->actingAs($admin)->from('/admin/wallet')
            ->post(route('admin.wallet.transfer'), ['wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => $pin]);

        $this->actingAs($admin)->post(route('admin.wallet.set-pin'), ['pin' => self::PIN, 'pin_confirmation' => self::PIN])->assertSessionHas('success');
        $transfer(self::PIN)->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.wallet.set-pin'), ['current_pin' => self::PIN, 'pin' => '739154', 'pin_confirmation' => '739154'])->assertSessionHas('success');
        $transfer('739154')->assertSessionHas('error');
        $this->assertBalance(1000, $admin);
        $this->actingAs($admin)->get(route('admin.wallet.settings'))->assertOk()->assertSee('PIN ยังโอนเงินไม่ได้');

        $this->confirm($admin, 'wallet-pin', 'password', self::PASSWORD)->assertSessionHas('success');
        $transfer('739154')->assertSessionHas('success');
        $this->assertBalance(900, $admin);
    }

    public function test_admin_cannot_clear_the_wrong_pin_lock_of_their_own_wallet(): void
    {
        $admin = $this->admin();
        $wallet = $this->givePin($admin);
        $this->actingAs($admin);
        $toggles = [
            fn () => [$this->post(route('admin.wallet.lock')), $this->post(route('admin.wallet.unlock'))],
            fn () => [$this->post(route('admin.wallet.lock-user', $wallet->id)), $this->post(route('admin.wallet.unlock-user', $wallet->id))],
            fn () => [$this->post(route('admin.wallet.suspend-user', $wallet->id), ['reason' => 'ทดสอบ']), $this->post(route('admin.wallet.unsuspend-user', $wallet->id))],
        ];

        foreach ($toggles as $i => $toggle) {
            $wallet->forceFill(['failed_attempts' => 5, 'locked_until' => now()->addMinutes(30)])->save();
            $toggle();
            $this->assertSame('pin_locked', $wallet->fresh()->lockReason(), "ทางที่ {$i}");
            $this->assertSame(5, (int) $wallet->fresh()->failed_attempts, "ทางที่ {$i}");
        }

        // แอดมินคนอื่นปลดให้ได้
        $this->actingAs($this->admin())->post(route('admin.wallet.unlock-user', $wallet->id))->assertSessionHas('success');
        $this->assertNull($wallet->fresh()->lockReason());
        $this->assertSame(0, (int) $wallet->fresh()->failed_attempts);
    }

    // ───────────── 4. แอปเข้าบัญชีผ่านเว็บ ─────────────

    /** แลก code ที่หน้าพากลับแอปให้มา → token ที่แอปถือ */
    private function appToken(TestResponse $redirectPage): string
    {
        $link = $this->deepLinkFrom($redirectPage);

        return $this->exchangeCode($link['code'], $link['state'])->assertOk()->json('data.token');
    }

    /** เข้าแอปด้วย LINE ผ่านเบราว์เซอร์ ($amr = วิธีล็อกอินที่ LINE บอกมา) */
    private function lineAppToken(User $user, array $amr): string
    {
        $this->lineProfileId = $user->line_user_id;
        $this->lineIdToken = 'h.'.rtrim(strtr(base64_encode((string) json_encode(['amr' => $amr])), '+/', '-_'), '=').'.s';

        $init = $this->initMobileLogin('line');
        $jump = $this->get($this->relative($init['login_url']))->headers->get('Location');
        $lineState = $this->queryOf($this->get($this->relative($jump))->headers->get('Location'))['state'];

        return $this->appToken($this->get('/auth/line/callback?'.http_build_query(['code' => 'line-code', 'state' => $lineState])));
    }

    private function fromApp(string $token, string $uri, array $data): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $response = $this->postJson($uri, $data, ['Authorization' => 'Bearer '.$token]);
        $this->app['auth']->shouldUse('web'); // auth:sanctum สลับ guard ค้างไว้ให้คำขอถัดไปในเทสต์เดียวกัน

        return $response;
    }

    private function setAppPin(string $token, array $extra = []): TestResponse
    {
        return $this->fromApp($token, '/api/v1/wallet/pin', $extra + ['pin' => self::PIN, 'pin_confirmation' => self::PIN])->assertOk();
    }

    private function appTransfer(string $token, Wallet $to, string $pin = self::PIN): TestResponse
    {
        return $this->fromApp($token, '/api/v1/wallet/transfer', ['wallet_address' => $to->wallet_address, 'amount' => 100, 'pin' => $pin]);
    }

    public function test_app_cannot_be_approved_from_an_open_web_session_without_owner_confirmation(): void
    {
        $owner = $this->owner();
        $init = $this->initMobileLogin();
        $app = ['token' => $init['login_token'], 'state' => $init['state']];
        $page = route('mobile-login.show', $app, false);

        $this->actingAs($owner)->get($page)->assertOk()->assertSee('ยืนยันตัวเพื่ออนุญาต');
        $confirmUrl = $this->post(route('mobile-login.authorize'), $app)->assertRedirectContains('/account/confirm/app-login')->headers->get('Location');
        $this->assertNull(MobileAuthToken::firstOrFail()->auth_code);

        // ยืนยันผิด → ยังอนุญาตไม่ได้
        $this->get($confirmUrl)->assertOk()->assertSee('ให้แอปเข้าสู่ระบบบัญชีนี้')->assertSee('อย่ายืนยัน');
        $this->confirm($owner, 'app-login', 'password', 'wrong')->assertSessionHasErrors('confirm');
        $this->post(route('mobile-login.authorize'), $app)->assertRedirectContains('/account/confirm/app-login');
        $this->assertNull(MobileAuthToken::firstOrFail()->auth_code);

        // ยืนยันถูก → กลับมาหน้าเดิมให้กดอนุญาตเอง
        $this->confirm($owner, 'app-login', 'password', self::PASSWORD)->assertRedirect($page);
        $this->get($page)->assertOk()->assertDontSee('ยืนยันตัวเพื่ออนุญาต');
        $token = $this->appToken($this->post(route('mobile-login.authorize'), $app));

        $this->assertSame(['*'], PersonalAccessToken::findToken($token)->abilities);
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'security', 'title' => '🔐 แอปเข้าสู่ระบบบัญชีของคุณ']);

        // ยืนยันครั้งหนึ่ง อนุญาตได้ครั้งเดียว
        $again = $this->initMobileLogin();
        $this->actingAs($owner)->post(route('mobile-login.authorize'), ['token' => $again['login_token'], 'state' => $again['state']])
            ->assertRedirectContains('/account/confirm/app-login');
    }

    public function test_account_without_any_proof_must_sign_in_again_to_open_the_app(): void
    {
        $user = $this->owner(['email' => 'fboauth_1@thaiprompt.local']);
        $init = $this->initMobileLogin();
        $app = ['token' => $init['login_token'], 'state' => $init['state']];

        $this->actingAs($user)->get(route('mobile-login.show', $app))->assertOk()
            ->assertSee('เข้าสู่ระบบใหม่')->assertDontSee(route('mobile-login.authorize'), false);
        $this->post(route('mobile-login.authorize'), $app)->assertRedirect(route('mobile-login.show', $app));
        $this->assertNull(MobileAuthToken::firstOrFail()->auth_code);
    }

    public function test_new_account_opens_the_app_and_uses_its_first_pin_at_once(): void
    {
        $user = $this->owner(['created_at' => now()]);
        $to = $this->makeUser('ผู้รับ')->wallet;
        $init = $this->initMobileLogin();
        $app = ['token' => $init['login_token'], 'state' => $init['state']];

        $this->actingAs($user)->get(route('mobile-login.show', $app))->assertOk()->assertDontSee('ยืนยันตัวเพื่ออนุญาต');
        $token = $this->appToken($this->post(route('mobile-login.authorize'), $app));
        $this->app['auth']->guard('web')->logout();

        $this->setAppPin($token)->assertJsonMissingPath('data.wait_note');
        $this->appTransfer($token, $to)->assertOk();
        $this->assertBalance(900, $user);
    }

    public function test_first_pin_waits_when_the_app_signed_in_without_proving_the_owner(): void
    {
        $owner = $this->owner(['line_user_id' => self::OLD_LINE]);
        $to = $this->makeUser('ผู้รับ')->wallet;
        $token = $this->lineAppToken($owner, ['linesso']);

        $this->setAppPin($token)->assertJsonPath('data.has_pin', true)->assertJsonPath('data.wait_note', fn ($note) => str_contains((string) $note, 'PIN ที่เพิ่งตั้ง'));
        Mail::assertSent(AccountSecurityNoticeMail::class, fn ($mail) => $mail->hasTo($owner->email));
        $this->appTransfer($token, $to)->assertStatus(403)->assertJsonPath('code', 'PIN_WAITING');

        // เปลี่ยน PIN ซ้ำจากแอปเดิมไม่ช่วยให้พ้นช่วงรอ
        $this->setAppPin($token, ['current_pin' => self::PIN, 'pin' => '739201', 'pin_confirmation' => '739201']);
        $this->appTransfer($token, $to, '739201')->assertStatus(403)->assertJsonPath('code', 'PIN_WAITING');
        $this->assertBalance(1000, $owner);

        // ครบเวลา = ใช้ได้เอง และเปลี่ยน PIN ครั้งต่อไปไม่ต้องรออีก
        $this->travel(PosCurrentStaffService::WEB_PIN_WAIT_HOURS)->hours();
        $this->travel(1)->minutes();
        $this->setAppPin($token, ['current_pin' => '739201'])->assertJsonMissingPath('data.wait_note');
        $this->appTransfer($token, $to)->assertOk();
        $this->assertBalance(900, $owner);
    }

    public function test_first_pin_works_at_once_when_the_app_sign_in_proved_the_owner(): void
    {
        $to = $this->makeUser('ผู้รับ')->wallet;

        // LINE ที่ล็อกอินผ่านแอป LINE ของเครื่อง
        $lineOwner = $this->owner(['line_user_id' => self::OLD_LINE]);
        $token = $this->lineAppToken($lineOwner, ['lineautologin']);
        $this->setAppPin($token)->assertJsonMissingPath('data.wait_note');
        $this->appTransfer($token, $to)->assertOk();
        $this->assertBalance(900, $lineOwner);

        // อีเมลกับรหัสผ่านบนหน้าเข้าสู่ระบบของแอป
        $owner = $this->owner();
        $init = $this->initMobileLogin();
        $token = $this->appToken($this->post(route('mobile-login.login'), [
            'email' => $owner->email, 'password' => self::PASSWORD, 'token' => $init['login_token'], 'state' => $init['state'],
        ]));
        $this->app['auth']->guard('web')->logout();
        $this->setAppPin($token)->assertJsonMissingPath('data.wait_note');
        $this->appTransfer($token, $to)->assertOk();
        $this->assertBalance(900, $owner);
    }

    public function test_password_login_does_not_prove_the_owner_while_the_email_is_newly_added(): void
    {
        $abilities = fn (User $user) => PersonalAccessToken::findToken($this->postJson('/api/v1/login', [
            'email' => $user->email, 'password' => self::PASSWORD,
        ])->assertOk()->json('data.token'))->abilities;

        $this->assertSame(['*'], $abilities($this->owner()));
        $this->assertCount(2, $abilities($this->owner(['email_added_at' => now()])));
        $this->assertSame(['*'], $abilities($this->owner(['email_added_at' => now()->subDays(2)])));
    }

    // ───────────── 5. อีเมลแรกของบัญชีที่ระบบตั้งอีเมลให้ ─────────────

    /** สมาชิกที่สมัครผ่าน LINE/Facebook ยังไม่มีอีเมลจริง */
    private function memberWithoutEmail(array $attrs = []): User
    {
        $this->withoutMiddleware(RequireTwoFactor::class); // 2FA ของการแก้โปรไฟล์ไม่ใช่เรื่องที่เทสต์นี้ดู
        $user = $this->owner($attrs);
        $user->forceFill(['email' => 'lineoauth_'.$user->id.'@thaiprompt.local'])->save();

        return $user->fresh();
    }

    private function sendEmailCode(User $user, string $email): TestResponse
    {
        return $this->actingAs($user)->postJson(route('user.profile.email.send-code'), ['new_email' => $email]);
    }

    private function saveEmail(User $user, string $email): TestResponse
    {
        return $this->actingAs($user)->put(route('user.profile.update'), [
            'name' => $user->name, 'email' => $email, 'email_code' => Cache::get('otp:'.$email)['otp'] ?? '123456',
        ]);
    }

    public function test_first_email_needs_owner_confirmation(): void
    {
        $user = $this->memberWithoutEmail();
        $this->givePin($user);
        $new = 'first.email@gmail.com';
        $profile = route('user.profile', [], false);

        // ยังไม่ยืนยัน → ไม่ส่งรหัส ไม่บันทึก
        $this->actingAs($user)->get($profile)->assertOk()->assertSee('/account/confirm/email-add', false);
        $this->sendEmailCode($user, $new)->assertStatus(403)->assertJsonPath('code', 'OWNER_CONFIRM_REQUIRED');
        $this->assertNull(Cache::get('otp:'.$new));
        $this->saveEmail($user, $new)->assertSessionHasErrors('email_code');

        // ยืนยันผิด → เหมือนเดิม
        $this->get(route('account.confirm', ['purpose' => 'email-add', 'back' => $profile]))->assertOk()->assertSee('เพิ่มอีเมลของบัญชี')->assertDontSee('id="oc-password"', false);
        $this->confirm($user, 'email-add', 'pin', '000111')->assertSessionHasErrors('confirm');
        $this->sendEmailCode($user, $new)->assertStatus(403);
        $this->assertStringEndsWith('@thaiprompt.local', $user->fresh()->email);

        // ยืนยันถูก → เพิ่มได้ และอีเมลนี้ใช้ยืนยันตัวได้เลย
        $this->confirm($user, 'email-add', 'pin', self::PIN)->assertRedirect($profile)->assertSessionHas('success');
        $this->actingAs($user)->get($profile)->assertOk()->assertSee('needConfirm: false', false);
        $this->sendEmailCode($user, $new)->assertOk();
        $this->saveEmail($user, $new)->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame($new, $user->email);
        $this->assertNull($user->email_added_at);
        $this->assertContains('email', app(OwnerConfirmationService::class)->methods($user, 'app-login'));
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'type' => 'security', 'title' => '🔐 เพิ่มอีเมลของบัญชีแล้ว']);
        $this->assertFalse(session()->has('owner_confirm.grant.email-add'));
    }

    public function test_first_email_can_be_confirmed_with_the_linked_line(): void
    {
        $user = $this->memberWithoutEmail(['line_user_id' => self::OLD_LINE]);
        $this->sendEmailCode($user, 'line.first@gmail.com')->assertStatus(403);

        // กดต่อจาก LINE ที่ค้างอยู่ในเครื่อง ไม่นับ
        $this->lineClaims = ['amr' => ['linesso']];
        $this->confirmWithLine($user, 'email-add')->assertSessionHasErrors('confirm');
        $this->sendEmailCode($user, 'line.first@gmail.com')->assertStatus(403);

        $this->lineClaims = [];
        $this->confirmWithLine($user, 'email-add')->assertSessionHas('success');
        $this->sendEmailCode($user, 'line.first@gmail.com')->assertOk();
        $this->saveEmail($user, 'line.first@gmail.com')->assertSessionHasNoErrors();
        $this->assertSame('line.first@gmail.com', $user->fresh()->email);
    }

    public function test_confirmation_for_the_first_email_expires(): void
    {
        $user = $this->memberWithoutEmail();
        $this->givePin($user);
        $this->confirm($user, 'email-add', 'pin', self::PIN)->assertSessionHas('success');

        $this->travel(OwnerConfirmationService::LONG_GRANT_MINUTES + 1)->minutes();
        $this->sendEmailCode($user, 'late@gmail.com')->assertStatus(403)->assertJsonPath('code', 'OWNER_CONFIRM_REQUIRED');
    }

    public function test_first_email_is_not_blocked_for_new_accounts_or_accounts_with_nothing_to_confirm(): void
    {
        $new = $this->memberWithoutEmail(['created_at' => now(), 'line_user_id' => self::OLD_LINE]);
        $old = $this->memberWithoutEmail();

        foreach ([$new, $old] as $user) {
            $email = 'member'.$user->id.'@gmail.com';
            $this->actingAs($user)->get(route('user.profile'))->assertOk()->assertSee('needConfirm: false', false);
            $this->sendEmailCode($user, $email)->assertOk();
            $this->saveEmail($user, $email)->assertSessionHasNoErrors();

            // ยังไม่ได้ยืนยันตัวเจ้าของ → ช่วงแรกใช้อีเมลนี้ยืนยันเรื่องอื่นไม่ได้
            $this->assertSame($email, $user->fresh()->email);
            $this->assertNotContains('email', app(OwnerConfirmationService::class)->methods($user->fresh(), 'wallet-pin'));
            $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'title' => '🔐 เพิ่มอีเมลของบัญชีแล้ว']);
        }
    }

    // ───────────── เปิด 2FA ครั้งแรก ─────────────

    /** ส่งฟอร์มเปิด 2FA ด้วยรหัสที่ถูกต้องของ secret นี้ */
    private function enableTwoFactor(User $user, string $secret): TestResponse
    {
        return $this->actingAs($user->fresh())->post(route('user.two-factor.enable'), [
            'preferred_method' => 'authenticator', 'code' => (new Google2FA)->getCurrentOtp($secret),
        ]);
    }

    private function twoFactorOn(User $user): bool
    {
        return (bool) TwoFactorUserSetting::where('user_id', $user->id)->value('enabled');
    }

    public function test_first_two_factor_setup_needs_owner_confirmation(): void
    {
        $user = $this->owner();
        $confirmUrl = route('account.confirm', 'two-factor');
        // secret ที่มีอยู่ก่อน (สร้างไว้ก่อนมีกติกานี้) ก็ใช้ข้ามการยืนยันไม่ได้
        $oldSecret = TwoFactorUserSetting::getOrCreateForUser($user)->generateGoogle2FASecret();

        $this->actingAs($user)->get(route('user.two-factor.setup'))->assertOk()
            ->assertSee($confirmUrl, false)->assertDontSee('@click="generate()"', false);
        $this->getJson(route('user.two-factor.generate-authenticator'))
            ->assertForbidden()->assertJsonPath('confirm_url', $confirmUrl)->assertJsonMissingPath('secret');
        $this->postJson(route('user.two-factor.verify-authenticator-setup'), ['code' => (new Google2FA)->getCurrentOtp($oldSecret)])
            ->assertForbidden()->assertJsonPath('code', 'OWNER_CONFIRM_REQUIRED');
        $this->enableTwoFactor($user, $oldSecret)->assertRedirect($confirmUrl);
        $this->assertFalse($this->twoFactorOn($user));

        $this->get($confirmUrl)->assertOk()->assertSee('เปิดความปลอดภัย 2 ชั้น (2FA)');
        $this->confirm($user, 'two-factor', 'password', 'ผิดแน่นอน')->assertSessionHasErrors('confirm');
        $this->getJson(route('user.two-factor.generate-authenticator'))->assertForbidden();
    }

    public function test_confirmed_owner_turns_on_two_factor_once_and_is_notified(): void
    {
        $user = $this->owner();

        $this->confirm($user, 'two-factor', 'password', self::PASSWORD)
            ->assertRedirect(route('user.two-factor.setup'))->assertSessionHas('success');
        $this->get(route('user.two-factor.setup'))->assertOk()->assertSee('@click="generate()"', false);
        $secret = $this->getJson(route('user.two-factor.generate-authenticator'))->assertOk()->json('secret');

        // รหัสผิดไม่เสียสิทธิ์ที่ยืนยันไว้
        $wrong = sprintf('%06d', ((int) (new Google2FA)->getCurrentOtp($secret) + 1) % 1000000);
        $this->postJson(route('user.two-factor.verify-authenticator-setup'), ['code' => $wrong])->assertOk()->assertJsonPath('success', false);

        $this->enableTwoFactor($user, $secret)->assertRedirect(route('user.two-factor.recovery-codes'));
        $this->assertTrue($this->twoFactorOn($user));
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'title' => '🔐 เปิด 2FA แล้ว']);
        Mail::assertSent(AccountSecurityNoticeMail::class, fn ($mail) => $mail->hasTo($user->email));

        // ปิดแล้วเปิดใหม่ ต้องยืนยันตัวใหม่
        TwoFactorUserSetting::where('user_id', $user->id)->update(['enabled' => false]);
        $this->actingAs($user->fresh())->getJson(route('user.two-factor.generate-authenticator'))->assertForbidden();
    }

    public function test_two_factor_confirmation_expires_before_the_form_is_sent(): void
    {
        $user = $this->owner();
        $this->givePin($user);
        $this->confirm($user, 'two-factor', 'pin', self::PIN)->assertSessionHas('success');
        $secret = $this->getJson(route('user.two-factor.generate-authenticator'))->assertOk()->json('secret');

        $this->travel(OwnerConfirmationService::LONG_GRANT_MINUTES + 1)->minutes();
        $this->enableTwoFactor($user, $secret)->assertRedirect(route('account.confirm', 'two-factor'));
        $this->assertFalse($this->twoFactorOn($user));
    }

    public function test_line_only_member_can_confirm_before_turning_on_two_factor(): void
    {
        $user = $this->memberWithoutEmail(['line_user_id' => self::OLD_LINE]);

        $this->actingAs($user)->getJson(route('user.two-factor.generate-authenticator'))->assertForbidden();
        $this->confirmWithLine($user, 'two-factor')->assertRedirect(route('user.two-factor.setup'));
        $this->getJson(route('user.two-factor.generate-authenticator'))->assertOk()->assertJsonPath('success', true);
    }

    public function test_two_factor_setup_is_not_blocked_for_new_accounts_or_accounts_with_nothing_to_confirm(): void
    {
        foreach ([$this->owner(['created_at' => now()]), $this->memberWithoutEmail()] as $user) {
            $this->actingAs($user)->get(route('user.two-factor.setup'))->assertOk()->assertSee('@click="generate()"', false);
            $secret = $this->getJson(route('user.two-factor.generate-authenticator'))->assertOk()->json('secret');
            $this->enableTwoFactor($user, $secret)->assertRedirect(route('user.two-factor.recovery-codes'));
            $this->assertTrue($this->twoFactorOn($user));
        }
    }

    // ───────────── ผู้ใช้ใหม่ ─────────────

    public function test_new_account_links_its_first_line_without_extra_steps(): void
    {
        $user = $this->owner(['created_at' => now()]);

        $this->actingAs($user)->get(route('line.link'))->assertRedirectContains('access.line.me');
        $this->finishLink($user);

        $this->assertSame(self::NEW_LINE, $user->fresh()->line_user_id);
        Mail::assertSent(AccountSecurityNoticeMail::class, fn ($mail) => $mail->hasTo($user->email));
    }
}
