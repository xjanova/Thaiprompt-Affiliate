<?php

namespace Tests\Feature\AuditFixes;

use App\Http\Middleware\RequireTwoFactor;
use App\Models\OtpSetting;
use App\Models\OtpVerification;
use App\Models\User;
use App\Models\Wallet;
use App\Services\AccountDeletionService;
use App\Services\ImageUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\DrivesMobileAppLogin;
use Tests\TestCase;

/**
 * 🔒 ช่องโหว่ฝั่งบัญชีผู้ใช้ที่ปิดเมื่อ 18 ธ.ค. 2026 — แต่ละเทสต์ล็อกพฤติกรรมที่ถูกต้องไว้ไม่ให้ย้อนกลับ
 *
 *  1. ตัวช่วยของ setup wizard (ทดสอบ/บันทึกค่า DB, migrate, seed) ยังเปิดอยู่หลังติดตั้งเสร็จ
 *  2. PUT /api/v1/profile รับ avatar เป็น path อะไรก็ได้ → ลบรูปโปรไฟล์/ลบบัญชี = ลบไฟล์ของคนอื่น
 *  3. ตัวนับล็อกอินผิดไม่นับฟอร์มหน้าเว็บ (302) · /mobile-login/login ไม่มี throttle และตรวจรหัสผ่านก่อน token
 *  4. จำกัดจำนวน OTP ต่อเบอร์นับจากแถวที่ตัวเองเพิ่งลบทิ้ง → ขอ OTP ได้ไม่จำกัด
 *  5. เปลี่ยนเบอร์ผ่าน API แล้วสถานะ "ยืนยันเบอร์แล้ว" ยังค้าง
 *  6. ยกเลิกเชื่อมต่อ LINE ของบัญชีที่เข้าได้ทาง LINE ทางเดียว = เข้าบัญชีไม่ได้อีกเลย
 *  7. amount ที่ไม่ใช่ตัวเลข / token ที่เป็น array ทำให้ 500
 *
 * ใช้ DB (MySQL บน CI) · ไม่มีการยิง HTTP ออกจริง (Http::fake) และไฟล์อยู่บน disk ปลอม
 */
class UserAccountSecurityFixesTest extends TestCase
{
    use DrivesMobileAppLogin;
    use RefreshDatabase;

    private const PASSWORD = 'Secret-pass-123';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Storage::fake('local');
        Storage::fake('public');
        config(['turnstile.enabled' => false, 'ratelimit.enabled' => true]);
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge(['role' => 'user', 'is_super_admin' => false], $attrs));
    }

    private function memberWithPassword(array $attrs = []): User
    {
        return $this->member(array_merge(['password' => Hash::make(self::PASSWORD)], $attrs));
    }

    // ── 1. setup wizard ──────────────────────────────────────────

    public function test_setup_database_helpers_are_closed_once_setup_is_completed(): void
    {
        User::factory()->create(['role' => 'super_admin', 'is_super_admin' => true]);

        // body ว่าง — ถ้าด่านหายไป endpoint จะตอบ 422 จาก validation ก่อนแตะ .env เสมอ
        $this->postJson(route('setup.test-database'), [])->assertNotFound();
        $this->postJson(route('setup.save-database'), [])->assertNotFound();
    }

    public function test_setup_migrate_and_seed_helpers_are_closed_once_setup_is_completed(): void
    {
        User::factory()->create(['role' => 'super_admin', 'is_super_admin' => true]);

        // spy กันไม่ให้ migrate / db:seed รันจริง แม้ด่านจะหายไป
        Artisan::spy();

        $this->postJson(route('setup.run-migrations'))->assertNotFound();
        $this->postJson(route('setup.run-seeders'))->assertNotFound();

        Artisan::shouldNotHaveReceived('call', function ($command) {
            return str_contains((string) $command, 'migrate') || str_contains((string) $command, 'db:seed');
        });
    }

    public function test_setup_helpers_still_answer_while_setup_is_not_completed(): void
    {
        if (File::exists(storage_path('app/.setup_completed'))) {
            $this->markTestSkipped('เครื่องนี้มีไฟล์ธงติดตั้งเสร็จแล้ว');
        }

        // ยังไม่มี super admin = ยังติดตั้งไม่เสร็จ → wizard ยังใช้ตัวช่วยได้ (body ว่างจึงติด validation)
        $this->postJson(route('setup.test-database'), [])->assertStatus(422);
    }

    // ── 2. รูปโปรไฟล์ ────────────────────────────────────────────

    public function test_api_profile_update_ignores_an_avatar_path(): void
    {
        $user = $this->member(['profile_picture' => 'avatars/mine.webp']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', ['name' => 'ชื่อใหม่', 'avatar' => 'products/x.jpg'])->assertOk();

        $fresh = $user->fresh();
        $this->assertSame('avatars/mine.webp', $fresh->profile_picture, 'ต้องตั้ง path รูปโปรไฟล์เองผ่าน PUT /profile ไม่ได้');
        $this->assertSame('ชื่อใหม่', $fresh->name);
    }

    public function test_deleting_the_avatar_never_removes_a_file_outside_the_avatar_folder(): void
    {
        Storage::disk('public')->put('products/x.jpg', 'product-image');

        // ค่าเก่าที่ถูกตั้งไว้ก่อนปิดช่องโหว่
        $poisoned = $this->member(['profile_picture' => 'products/x.jpg']);
        Sanctum::actingAs($poisoned);
        $this->deleteJson('/api/v1/profile/avatar')->assertOk();

        Storage::disk('public')->assertExists('products/x.jpg');
        $this->assertNull($poisoned->fresh()->profile_picture);

        // รูปจาก LINE / Google (URL ภายนอก) ลบออกจากโปรไฟล์ได้ตามเดิม ไม่ error
        $social = $this->member(['profile_picture' => 'https://profile.line-scdn.net/abc']);
        Sanctum::actingAs($social);
        $this->deleteJson('/api/v1/profile/avatar')->assertOk();

        $this->assertNull($social->fresh()->profile_picture);
    }

    public function test_deleting_the_avatar_still_removes_an_uploaded_avatar(): void
    {
        Storage::disk('public')->put('avatars/mine.webp', 'avatar-image');
        $user = $this->member(['profile_picture' => 'avatars/mine.webp']);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/profile/avatar')->assertOk();

        Storage::disk('public')->assertMissing('avatars/mine.webp');
        $this->assertNull($user->fresh()->profile_picture);
    }

    public function test_uploading_a_new_avatar_does_not_delete_a_foreign_file(): void
    {
        Storage::disk('public')->put('products/x.jpg', 'product-image');
        $user = $this->member(['profile_picture' => 'products/x.jpg']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('cat.png', 400, 400)])->assertOk();

        Storage::disk('public')->assertExists('products/x.jpg');
        $this->assertStringStartsWith(ImageUploadService::AVATAR_DIRECTORY.'/', (string) $user->fresh()->profile_picture);
    }

    public function test_account_deletion_only_removes_the_members_own_avatar_file(): void
    {
        Storage::disk('public')->put('products/x.jpg', 'product-image');
        Storage::disk('local')->put('private-docs/other-member.jpg', 'private-document');
        Storage::disk('public')->put('avatars/mine.webp', 'avatar-image');

        $service = app(AccountDeletionService::class);

        $service->delete($this->member(['profile_picture' => 'products/x.jpg']));
        $service->delete($this->member(['profile_picture' => '/storage/private-docs/other-member.jpg']));
        Storage::disk('public')->assertExists('products/x.jpg');
        Storage::disk('local')->assertExists('private-docs/other-member.jpg');

        $service->delete($this->member(['profile_picture' => 'avatars/mine.webp']));
        Storage::disk('public')->assertMissing('avatars/mine.webp');
    }

    public function test_only_paths_inside_the_avatar_folder_count_as_avatars(): void
    {
        $this->assertTrue(ImageUploadService::isAvatarPath('avatars/abc.webp'));

        foreach ([null, '', 'products/x.jpg', 'avatars/../products/x.jpg', '/avatars/abc.webp', 'avatars', 'https://profile.line-scdn.net/abc'] as $path) {
            $this->assertFalse(ImageUploadService::isAvatarPath($path), 'ต้องไม่นับเป็นไฟล์อวาตาร์: '.var_export($path, true));
        }
    }

    // ── 3. ล็อกอินผิดซ้ำๆ ────────────────────────────────────────

    public function test_failed_web_logins_are_counted_and_lock_further_attempts(): void
    {
        $max = (int) config('ratelimit.login.max_attempts', 5);
        $user = $this->memberWithPassword(['email' => 'throttle.owner@gmail.com']);

        for ($i = 0; $i < $max; $i++) {
            $this->from('/login')
                ->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertRedirect('/login');
        }
        $this->assertGuest('web');

        // ครบจำนวนแล้ว — รหัสถูกก็เข้าไม่ได้จนกว่าจะพ้นเวลาล็อก
        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest('web');

        // ลูกค้า JSON ได้ 429 รูปแบบเดิม
        $this->postJson('/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertStatus(429)
            ->assertJsonPath('error', 'too_many_attempts');
        $this->assertGuest('web');
    }

    public function test_successful_web_login_clears_the_failed_attempt_counter(): void
    {
        $max = (int) config('ratelimit.login.max_attempts', 5);
        $user = $this->memberWithPassword(['email' => 'throttle.clear@gmail.com']);

        for ($i = 0; $i < $max - 1; $i++) {
            $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user, 'web');

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->assertGuest('web');

        // ถ้าล็อกอินสำเร็จไม่ล้างตัวนับ รอบนี้จะผิดสะสมเกินเพดานแล้วถูกล็อก
        for ($i = 0; $i < $max - 1; $i++) {
            $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_mobile_web_login_is_throttled_like_the_login_form(): void
    {
        $middleware = Route::getRoutes()->getByName('mobile-login.login')->gatherMiddleware();

        $this->assertContains('throttle.login', $middleware, 'ต้องผ่าน ThrottleLogin (ล็อกหลังผิดหลายครั้ง)');
        $this->assertContains('throttle:6,1,web-mobile-login', $middleware);
    }

    public function test_mobile_web_login_rejects_an_unknown_token_before_checking_the_password(): void
    {
        $user = $this->memberWithPassword();

        $this->post(route('mobile-login.login'), [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'token' => 'not-a-real-token',
            'state' => 'not-a-real-state',
        ])->assertOk()->assertViewIs('auth.mobile-login-error');

        $this->assertGuest('web');
    }

    public function test_mobile_web_login_still_works_with_a_valid_token(): void
    {
        $user = $this->memberWithPassword();
        $init = $this->initMobileLogin();

        // รหัสผิด → กลับหน้าเข้าสู่ระบบของแอปพร้อม token เดิม
        $this->post(route('mobile-login.login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
            'token' => $init['login_token'],
            'state' => $init['state'],
        ])->assertRedirect(route('mobile-login.show', ['token' => $init['login_token'], 'state' => $init['state']]));
        $this->assertGuest('web');

        // รหัสถูก → หน้าพากลับแอป
        $this->post(route('mobile-login.login'), [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'token' => $init['login_token'],
            'state' => $init['state'],
        ])->assertOk()->assertViewIs('auth.mobile-login-redirect');
        $this->assertAuthenticatedAs($user, 'web');
    }

    // ── 4. OTP ───────────────────────────────────────────────────

    private function enableOtp(int $limitPerPhone): void
    {
        OtpSetting::query()->delete();
        OtpSetting::unguarded(fn () => OtpSetting::create([
            'enabled' => true,
            'provider' => 'custom',
            'custom_api_url' => 'https://sms.example.test/send',
            'otp_length' => 6,
            'rate_limit_per_phone' => $limitPerPhone,
            'rate_limit_window' => 60,
        ]));
        OtpSetting::clearCache();
    }

    public function test_phone_otp_rate_limit_counts_sends_even_though_old_rows_are_deleted(): void
    {
        $this->enableOtp(3);

        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue(OtpVerification::checkRateLimit('0812345678'));
            OtpVerification::createForPhone('0812345678', 'phone_verification', 5);
        }

        // แถวเก่าที่ยังไม่ยืนยันถูกลบทุกครั้งที่ขอใหม่ — ตัวนับต้องไม่หายตาม
        $this->assertSame(1, OtpVerification::where('phone', '0812345678')->count());
        $this->assertFalse(OtpVerification::checkRateLimit('0812345678'));
        $this->assertFalse(OtpVerification::checkRateLimit('+66812345678'), '+66 คือเบอร์เดียวกัน');
        $this->assertFalse(OtpVerification::checkRateLimit('66812345678'), '66 คือเบอร์เดียวกัน');
        $this->assertTrue(OtpVerification::checkRateLimit('0899999999'), 'เบอร์อื่นไม่โดนไปด้วย');

        $this->travel(61)->minutes();
        $this->assertTrue(OtpVerification::checkRateLimit('0812345678'), 'พ้นช่วงเวลาแล้วขอใหม่ได้');
    }

    public function test_user_otp_rate_limit_counts_sends_even_though_old_rows_are_deleted(): void
    {
        $this->enableOtp(3);
        $user = $this->member();
        $other = $this->member();

        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue(OtpVerification::checkRateLimitForUser($user->id));
            OtpVerification::createForUser($user, '2fa_withdrawal', 5, 'sms');
        }

        $this->assertFalse(OtpVerification::checkRateLimitForUser($user->id));
        $this->assertTrue(OtpVerification::checkRateLimitForUser($other->id));
    }

    public function test_otp_send_endpoint_refuses_once_the_phone_limit_is_reached(): void
    {
        $this->enableOtp(2);

        $this->postJson(route('otp.send'), ['phone' => '0812345678'])->assertOk()->assertJsonPath('success', true);
        $this->postJson(route('otp.resend'), ['phone' => '0812345678'])->assertOk()->assertJsonPath('success', true);

        // 429 จากตัวนับต่อเบอร์ (ไม่ใช่ throttle ต่อ IP ของ route ซึ่งตอบพร้อม code TOO_MANY_REQUESTS)
        $this->postJson(route('otp.send'), ['phone' => '0812345678'])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonMissingPath('code');
        $this->postJson(route('otp.send'), ['phone' => '+66812345678'])
            ->assertStatus(429)
            ->assertJsonMissingPath('code');

        // SMS ออกไปแค่ 2 ครั้ง (ปลายทางปลอมของ Http::fake)
        $this->assertCount(2, Http::recorded(fn (ClientRequest $request) => str_contains($request->url(), 'sms.example.test')));
    }

    // ── 5. เปลี่ยนเบอร์ผ่าน API ──────────────────────────────────

    public function test_changing_the_phone_through_the_api_resets_phone_verification(): void
    {
        $user = $this->member(['phone' => '0812345678', 'phone_verified' => true, 'phone_verified_at' => now()]);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', ['phone' => '0899999999'])->assertOk();

        $fresh = $user->fresh();
        $this->assertSame('0899999999', $fresh->phone);
        $this->assertFalse((bool) $fresh->phone_verified);
        $this->assertNull($fresh->phone_verified_at);
    }

    public function test_keeping_the_same_phone_through_the_api_keeps_phone_verification(): void
    {
        $user = $this->member(['phone' => '0812345678', 'phone_verified' => true, 'phone_verified_at' => now()]);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', ['name' => 'ชื่อใหม่', 'phone' => '0812345678'])->assertOk();

        $fresh = $user->fresh();
        $this->assertTrue((bool) $fresh->phone_verified);
        $this->assertNotNull($fresh->phone_verified_at);
    }

    // ── 6. ยกเลิกเชื่อมต่อ LINE ──────────────────────────────────

    public function test_line_only_account_cannot_unlink_line(): void
    {
        foreach (['Uabcdef0123456789@line.user', 'line_abcdef0123@line.local'] as $i => $email) {
            $user = $this->member(['email' => $email, 'line_user_id' => 'U-line-only-'.$i, 'line_verified' => true]);

            $this->actingAs($user)->from('/user/profile')
                ->post(route('line.unlink'))
                ->assertRedirect('/user/profile')
                ->assertSessionHas('error');

            $this->assertSame('U-line-only-'.$i, $user->fresh()->line_user_id, 'บัญชีที่เข้าได้ทาง LINE ทางเดียวต้องยังผูก LINE อยู่');
        }
    }

    public function test_account_with_a_real_email_can_unlink_line(): void
    {
        $user = $this->member(['email' => 'real.member@gmail.com', 'line_user_id' => 'U-linked-real', 'line_verified' => true]);

        // ต้องยืนยันตัวเจ้าของก่อน (2026-12-23 — OwnerConfirmationTest)
        $this->actingAs($user)->from('/user/profile')
            ->post(route('line.unlink'))
            ->assertRedirect(route('account.confirm', 'line-unlink'));
        $this->assertSame('U-linked-real', $user->fresh()->line_user_id);

        $this->actingAs($user)->post(route('account.confirm.submit', 'line-unlink'), ['method' => 'password', 'password' => 'password'])
            ->assertRedirect(route('user.profile'))
            ->assertSessionHas('success');

        $this->assertNull($user->fresh()->line_user_id);
    }

    public function test_line_account_with_google_linked_can_unlink_line(): void
    {
        $user = $this->member(['email' => 'line_googlelinked@line.local', 'line_user_id' => 'U-linked-google', 'google_id' => 'g-still-linked']);

        Wallet::create(['user_id' => $user->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active'])->setPIN('482913');

        $this->actingAs($user)->from('/user/profile')
            ->post(route('line.unlink'))
            ->assertRedirect(route('account.confirm', 'line-unlink'));
        $this->actingAs($user)->post(route('account.confirm.submit', 'line-unlink'), ['method' => 'pin', 'pin' => '482913'])
            ->assertSessionHas('success');

        $this->assertNull($user->fresh()->line_user_id);
    }

    // ── 7. ค่าที่ทำให้ 500 ───────────────────────────────────────

    public function test_two_factor_gate_survives_a_non_numeric_amount(): void
    {
        $this->actingAs($this->member());

        foreach (['abc', ['1'], '100'] as $amount) {
            $request = Request::create('/user/wallet/transfer', 'POST', ['amount' => $amount]);

            $response = app(RequireTwoFactor::class)->handle($request, fn () => response('passed'), 'transfer');

            $this->assertSame('passed', $response->getContent());
        }
    }

    public function test_mobile_login_deny_survives_an_array_token(): void
    {
        $response = $this->post(route('mobile-login.deny'), ['token' => ['x'], 'state' => ['y']]);

        $response->assertRedirect();
        $this->assertStringStartsWith('thaiprompt://auth?error=access_denied', (string) $response->headers->get('Location'));
    }
}
