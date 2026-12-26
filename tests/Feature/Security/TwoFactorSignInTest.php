<?php

namespace Tests\Feature\Security;

use App\Models\LineOaSetting;
use App\Models\MobileAuthToken;
use App\Models\TwoFactorSetting;
use App\Models\TwoFactorUserSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\DrivesMobileAppLogin;
use Tests\TestCase;

/**
 * บัญชีที่ต้องใส่รหัส 2 ชั้นตอนเข้าสู่ระบบ: ทุกวิธีเข้า (เว็บ แอป LINE) ต้องผ่านรหัสก่อนใช้งานได้
 */
class TwoFactorSignInTest extends TestCase
{
    use DrivesMobileAppLogin;
    use RefreshDatabase;

    private const PASSWORD = 'Member-pass-123';

    private const LINE_ID = 'U00000000000000000000000000twofactor';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutVite();
        $this->requireAtLogin(true);

        LineOaSetting::create([
            'login_channel_id' => '1234567890',
            'channel_secret' => 'line-secret',
            'redirect_uri' => 'https://main.thaiprompt.online/auth/line/callback',
            'mobile_login_channel_id' => '1650000001',
            'mobile_login_channel_secret' => 'mobile-secret',
            'is_active' => true,
        ]);
        Cache::forget('line_oa_settings');

        Http::fake([
            'api.line.me/oauth2/v2.1/token' => Http::response(['access_token' => 'line-access-token', 'expires_in' => 2592000]),
            'api.line.me/oauth2/v2.1/verify*' => Http::response(['client_id' => '1650000001', 'expires_in' => 2591000]),
            'api.line.me/v2/profile' => Http::response(['userId' => self::LINE_ID, 'displayName' => 'ไลน์ ทดสอบ']),
            '*' => Http::response([], 200),
        ]);
    }

    private function requireAtLogin(bool $on): void
    {
        (TwoFactorSetting::query()->first() ?? new TwoFactorSetting)->fill([
            'enabled' => true,
            'require_on_login' => $on,
            'allow_remember_device' => true,
            'remember_device_days' => 30,
            'grace_period_minutes' => 15,
        ])->save();
        TwoFactorSetting::clearCache();
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['role' => 'user', 'password' => Hash::make(self::PASSWORD)]);
    }

    private function userWithTwoFactor(array $attrs = []): User
    {
        $user = $this->user($attrs);
        $settings = TwoFactorUserSetting::getOrCreateForUser($user);
        $settings->generateGoogle2FASecret();
        $settings->forceFill(['enabled' => true, 'preferred_method' => 'authenticator'])->save();

        return $user;
    }

    private function signIn(User $user, array $extra = []): TestResponse
    {
        return $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD] + $extra);
    }

    private function enterCode(User $user, array $extra = []): TestResponse
    {
        $secret = TwoFactorUserSetting::where('user_id', $user->id)->firstOrFail()->getGoogle2FASecret();

        return $this->postJson(route('user.two-factor.verify-code'), [
            'code' => (new Google2FA)->getCurrentOtp($secret),
            'action' => 'login',
        ] + $extra);
    }

    /** เบราว์เซอร์ใหม่ที่ไม่มี session เดิม */
    private function newBrowser(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
    }

    private function assertBlocked(string $url = '/user/two-factor/setup'): void
    {
        $response = $this->get($url)->assertRedirect();
        $this->assertStringStartsWith(route('user.two-factor.verify'), (string) $response->headers->get('Location'));
    }

    private function assertUsable(): void
    {
        $this->get(route('user.two-factor.setup'))->assertOk();
    }

    // ── เว็บ ─────────────────────────────────────────────────────

    public function test_password_alone_opens_no_page_until_the_code_is_entered(): void
    {
        $user = $this->userWithTwoFactor();

        $this->signIn($user)->assertRedirect(route('user.two-factor.verify', ['action' => 'login', 'redirect' => route('user.home')]));

        $this->assertBlocked();
        $this->assertBlocked('/user/wallet');
        $this->assertBlocked('/account/delete');
        $this->getJson('/user/two-factor/setup')->assertForbidden()->assertJsonPath('code', 'TWO_FACTOR_REQUIRED');
        $this->post(route('user.two-factor.disable'))->assertRedirect();
        $this->assertTrue(TwoFactorUserSetting::where('user_id', $user->id)->firstOrFail()->enabled);

        $this->postJson(route('user.two-factor.verify-code'), ['code' => '000000', 'action' => 'login'])->assertStatus(422);
        $this->assertBlocked();

        $this->enterCode($user, ['redirect' => route('user.home')])->assertOk()->assertJsonPath('redirect', route('user.home'));
        $this->assertUsable();

        // ผ่านแล้วใช้ได้ทั้ง session แม้พ้นช่วงผ่อนผัน
        $this->travel(60)->minutes();
        $this->assertUsable();
    }

    public function test_admin_pages_wait_for_the_code_too(): void
    {
        $admin = $this->userWithTwoFactor(['role' => 'admin']);

        $this->signIn($admin)->assertRedirect(route('user.two-factor.verify', ['action' => 'login', 'redirect' => route('admin.dashboard')]));
        $this->assertBlocked(route('admin.dashboard', [], false));
        $this->assertBlocked(route('admin.dashboard', [], false).'?x=1');
    }

    public function test_the_page_the_member_wanted_is_kept_for_after_the_code(): void
    {
        $user = $this->userWithTwoFactor();
        $this->get('/user/wallet')->assertRedirect(route('login'));

        parse_str((string) parse_url((string) $this->signIn($user)->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->assertStringEndsWith('/user/wallet', $query['redirect']);
    }

    public function test_a_recovery_code_also_finishes_the_sign_in(): void
    {
        $user = $this->userWithTwoFactor();
        $codes = TwoFactorUserSetting::where('user_id', $user->id)->firstOrFail()->generateRecoveryCodes(2);
        $this->signIn($user);

        $this->postJson(route('user.two-factor.verify-recovery-code'), ['recovery_code' => $codes[0], 'action' => 'login'])->assertOk();

        $this->assertUsable();
    }

    public function test_accounts_that_need_no_code_sign_in_as_before(): void
    {
        $this->signIn($this->user())->assertRedirect(route('user.home'));
        $this->assertUsable();

        $this->newBrowser();
        $this->requireAtLogin(false);
        $this->signIn($this->userWithTwoFactor())->assertRedirect(route('user.home'));
        $this->assertUsable();
    }

    public function test_a_remembered_sign_in_asks_again_in_a_new_session(): void
    {
        $user = $this->userWithTwoFactor();
        $remember = collect($this->signIn($user, ['remember' => '1'])->headers->getCookies())
            ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web'));
        $this->assertNotNull($remember);

        $this->newBrowser();
        $this->withUnencryptedCookie($remember->getName(), $remember->getValue());

        $this->assertBlocked();
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_a_remembered_device_is_the_browser_that_was_chosen_only(): void
    {
        $user = $this->userWithTwoFactor();
        $this->signIn($user);
        $cookie = collect($this->enterCode($user, ['remember_device' => true])->assertOk()->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === 'tp_2fa_device_'.$user->id);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());

        // อีกเบราว์เซอร์ที่ชื่อและเครือข่ายเหมือนกันทุกอย่าง ยังต้องใส่รหัส
        $this->newBrowser();
        $this->signIn($user);
        $this->assertBlocked();

        // เบราว์เซอร์ที่เลือกให้จำ ไม่ต้องใส่ซ้ำ จนกว่าจะเลิกเชื่อถือ
        $this->newBrowser();
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->signIn($user)->assertRedirect(route('user.home'));
        $this->assertUsable();

        TwoFactorUserSetting::where('user_id', $user->id)->firstOrFail()->removeAllTrustedDevices();
        $this->newBrowser();
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->signIn($user);
        $this->assertBlocked();
    }

    public function test_another_members_code_in_the_same_browser_does_not_count(): void
    {
        $first = $this->userWithTwoFactor();
        $this->signIn($first);
        $this->enterCode($first)->assertOk();

        Auth::guard('web')->login($this->userWithTwoFactor());

        $this->assertBlocked();
    }

    public function test_the_code_page_shows_nothing_of_the_account_and_lets_the_member_leave(): void
    {
        $user = $this->userWithTwoFactor(['name' => 'ชื่อเจ้าของบัญชี']);
        $this->signIn($user);

        // ลิงก์ระบุรายการอื่นมาก็ยังเป็นหน้าเข้าสู่ระบบ
        $this->get(route('user.two-factor.verify', ['action' => 'withdrawal']))
            ->assertOk()
            ->assertSee('รายการ: เข้าสู่ระบบ')
            ->assertSee(route('logout'), false)
            ->assertDontSee('ชื่อเจ้าของบัญชี')
            ->assertDontSee(route('user.tickets.create'), false);

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest('web');
    }

    public function test_members_who_get_the_code_by_message_can_ask_for_it(): void
    {
        $user = $this->userWithTwoFactor();
        TwoFactorUserSetting::where('user_id', $user->id)->update(['preferred_method' => 'sms']);
        $this->signIn($user);

        $this->get(route('user.two-factor.verify', ['action' => 'login']))->assertOk()->assertSee('ส่งรหัสทาง SMS');
        // ระบบ OTP ยังไม่ตั้งค่าในเทสต์ — แค่ต้องเรียกได้ระหว่างรอใส่รหัส
        $this->postJson(route('user.two-factor.send-code'), ['action' => 'login'])->assertOk()->assertJsonMissingPath('verify_url');
    }

    public function test_the_gate_covers_every_page_that_uses_a_web_session(): void
    {
        $this->assertContains(
            \App\Http\Middleware\EnsureTwoFactorLogin::class,
            app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web']
        );

        foreach (['mobile-login.show', 'mobile-login.authorize', 'mobile-web-session', 'admin.dashboard', 'user.home'] as $name) {
            $this->assertContains('web', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }

    // ── LINE บนเว็บ ──────────────────────────────────────────────

    /** เริ่มล็อกอิน LINE จาก $start แล้วกลับมาที่ callback ของเว็บ */
    private function lineReturn(string $start): TestResponse
    {
        $state = $this->queryOf((string) $this->get($start)->assertRedirect()->headers->get('Location'))['state'];

        return $this->get('/auth/line/callback?'.http_build_query(['code' => 'line-code', 'state' => $state]));
    }

    public function test_line_sign_in_on_the_web_waits_for_the_code(): void
    {
        $user = $this->userWithTwoFactor(['line_user_id' => self::LINE_ID]);

        $this->lineReturn('/auth/line')->assertRedirect();
        $this->assertBlocked();

        $this->enterCode($user)->assertOk();
        $this->assertUsable();
    }

    // ── แอปสมาชิก ────────────────────────────────────────────────

    public function test_app_sign_ins_without_a_code_page_are_refused(): void
    {
        $user = $this->userWithTwoFactor(['line_user_id' => self::LINE_ID]);
        $refused = fn (TestResponse $response) => $response->assertForbidden()->assertJsonPath('code', 'TWO_FACTOR_REQUIRED');

        $refused($this->postJson('/api/v1/login', ['email' => $user->email, 'password' => self::PASSWORD]));

        $state = $this->getJson('/api/v1/auth/line/mobile-url')->assertOk()->json('data.state');
        $refused($this->postJson('/api/v1/auth/line/mobile-callback', ['code' => 'line-code', 'state' => $state]));

        $refused($this->postJson('/api/v1/auth/line-native/verify', ['access_token' => 'line-access-token', 'device_id' => 'device-1']));

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_wrong_password_in_the_app_never_reveals_that_a_code_is_needed(): void
    {
        $this->postJson('/api/v1/login', ['email' => $this->userWithTwoFactor()->email, 'password' => 'wrong-password'])
            ->assertStatus(422)
            ->assertJsonMissingPath('code');
    }

    public function test_app_accounts_that_need_no_code_sign_in_as_before(): void
    {
        $this->postJson('/api/v1/login', ['email' => $this->user()->email, 'password' => self::PASSWORD])->assertOk()->assertJsonPath('success', true);
    }

    public function test_the_app_signs_in_through_the_web_page_with_the_code(): void
    {
        $user = $this->userWithTwoFactor();
        $init = $this->initMobileLogin();

        $this->post(route('mobile-login.login'), [
            'email' => $user->email, 'password' => self::PASSWORD, 'token' => $init['login_token'], 'state' => $init['state'],
        ])->assertRedirect();
        $this->assertNull(MobileAuthToken::firstOrFail()->auth_code, 'ยังไม่ใส่รหัส ต้องยังไม่ออก code ให้แอป');
        $this->assertBlocked($this->relative($init['login_url']));

        $back = $this->enterCode($user, ['redirect' => $this->relative($init['login_url'])])->assertOk()->json('redirect');
        $deepLink = $this->deepLinkFrom($this->get($this->relative($back)));
        $token = $this->exchangeCode($deepLink['code'], $deepLink['state'])->assertOk()->json('data.token');

        // เปิดหน้าเว็บจากแอปที่ใส่รหัสมาแล้ว ไม่ต้องใส่ซ้ำ
        $this->newBrowser();
        $this->openWebFromApp($token);
        $this->newBrowserKeepingSession();
        $this->assertUsable();
    }

    public function test_an_app_signed_in_before_the_code_was_required_enters_it_once_on_the_web(): void
    {
        $user = $this->userWithTwoFactor();

        $this->openWebFromApp($user->createToken('mobile-app')->plainTextToken);
        $this->newBrowserKeepingSession();
        $this->assertBlocked();
    }

    /** แอปขอลิงก์เปิดเว็บ แล้วเบราว์เซอร์ในแอปเปิดลิงก์นั้น */
    private function openWebFromApp(string $token): void
    {
        $url = $this->withToken($token)->postJson('/api/v1/web-session', ['redirect_path' => '/user/wallet'])->assertOk()->json('data.url');
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->post('/mobile-web-session', ['token' => $this->queryOf($url)['token']])->assertRedirect();
    }

    /** คำขอถัดไปอ่านผู้ใช้จาก session ใหม่ (ไม่ใช้ผู้ใช้ที่ guard จำไว้) */
    private function newBrowserKeepingSession(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_line_in_the_app_goes_through_the_code_and_leaves_no_web_session(): void
    {
        $user = $this->userWithTwoFactor(['line_user_id' => self::LINE_ID]);
        $init = $this->initMobileLogin('line');
        $jump = $this->relative((string) $this->get($this->relative($init['login_url']))->headers->get('Location'));

        $this->lineReturn($jump)->assertRedirect();
        $this->assertNull(MobileAuthToken::firstOrFail()->auth_code);

        $page = route('mobile-login.show', ['token' => $init['login_token'], 'state' => $init['state']], false);
        $this->enterCode($user, ['redirect' => $page])->assertOk();
        $deepLink = $this->deepLinkFrom($this->get($page));

        $this->assertGuest('web');
        $this->exchangeCode($deepLink['code'], $deepLink['state'])->assertOk()->assertJsonPath('data.user.id', $user->id);
    }
}
