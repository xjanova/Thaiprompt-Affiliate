<?php

namespace Tests\Feature\AdminApp;

use App\Mail\AccountSecurityNoticeMail;
use App\Models\MobileAuthToken;
use App\Models\TwoFactorUserSetting;
use App\Models\User;
use App\Services\Security\OwnerConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * หน้า "จับคู่แอปแอดมิน" — เห็นเครื่องที่จับคู่แล้วของทุกแอดมิน + ถอดเครื่องตามสิทธิ์
 * 🔒 ออก QR ได้เมื่อยืนยันตัวเจ้าของแล้ว หรือเป็นแอดมินที่ใช้ 2FA อยู่ (ใส่รหัส 2FA ในแอป)
 */
class MobilePairDevicesTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Admin-pass-123';

    /** แอดมินที่มีอีเมลจริงและรหัสผ่าน */
    private function adminWithPassword(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => Hash::make(self::PASSWORD)]);
        $admin->forceFill(['email' => 'admin'.$admin->id.'@gmail.com'])->save();

        return $admin->fresh();
    }

    private function enableTwoFactor(User $admin, \DateTimeInterface $enabledAt): TwoFactorUserSetting
    {
        $settings = TwoFactorUserSetting::getOrCreateForUser($admin);
        $settings->generateGoogle2FASecret();
        $settings->forceFill(['enabled' => true, 'preferred_method' => 'authenticator', 'recovery_codes_generated_at' => $enabledAt])->save();

        return $settings;
    }

    private function wrongCode(string $otp): string
    {
        return sprintf('%06d', ((int) $otp + 1) % 1000000);
    }

    private function confirmOwner(User $admin, string $password = self::PASSWORD, string $purpose = OwnerConfirmationService::ADMIN_PAIR): TestResponse
    {
        return $this->actingAs($admin)->post(route('account.confirm.submit', $purpose), ['method' => 'password', 'password' => $password]);
    }

    private function requestQr(User $admin): TestResponse
    {
        return $this->actingAs($admin)->postJson(route('admin.mobile-pair.init'));
    }

    private function claim(string $code, array $extra = []): TestResponse
    {
        return $this->postJson('/api/admin/auth/pair/claim', $extra + [
            'pair_code' => $code,
            'device_id' => 'device-abcdef123456',
            'device_name' => 'samsung SM-S918B',
        ]);
    }

    private function assertNeedsConfirmation(TestResponse $response): void
    {
        $response->assertForbidden()->assertJsonPath('error_code', 'OWNER_CONFIRM_REQUIRED')->assertJsonMissingPath('data');
    }

    private function pairDevice(User $admin, string $deviceId, string $deviceName, bool $newNameFormat = true): int
    {
        // แถวจับคู่ (ชื่อเครื่องที่แอปส่งมา)
        MobileAuthToken::create([
            'login_token' => hash('sha256', Str::random(64)),
            'login_token_expires_at' => now()->addMinutes(5),
            'code_challenge' => 'admin-pair-flow',
            'state' => Str::random(32),
            'device_id' => $deviceId,
            'device_name' => $deviceName,
            'is_admin' => true,
            'pair_code' => hash('sha256', Str::random(8)),
            'pair_code_expires_at' => now()->addMinutes(5),
            'generator_user_id' => $admin->id,
            'user_id' => $admin->id,
            'claimed_at' => now(),
            'used_at' => now(),
            'requires_2fa' => false,
            'two_factor_passed' => false,
        ]);

        $name = 'admin-pair-'.substr($deviceId, 0, 12).($newNameFormat ? ' ('.$deviceName.')' : '');

        return $admin->createToken($name, ['admin'])->accessToken->id;
    }

    public function test_page_renders_with_current_admin_layout(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.mobile-pair.index'))
            ->assertOk()
            ->assertSee('เครื่องที่จับคู่แล้ว');
    }

    public function test_web_qr_then_app_claim_pairs_and_device_shows_in_list(): void
    {
        $admin = $this->adminWithPassword();
        $this->confirmOwner($admin);

        // เดิม pair_code กว้าง 16 แต่เก็บ sha256 (64) → สร้าง QR พังทุกครั้ง
        $code = $this->requestQr($admin)->assertOk()->json('data.pair_code');
        $this->assertSame(8, strlen($code));

        $this->claim($code)->assertOk()->assertJsonStructure(['data' => ['token']]);

        $this->actingAs($admin)->getJson(route('admin.mobile-pair.status', ['pair_code' => $code]))
            ->assertJsonPath('data.status', 'claimed');

        $this->actingAs($admin)->getJson(route('admin.mobile-pair.devices'))
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.devices.0.device_name', 'samsung SM-S918B')
            ->assertJsonPath('data.devices.0.is_me', true);
    }

    // ───────────── ยืนยันตัวเจ้าของก่อนออก QR ─────────────

    public function test_qr_is_not_issued_until_the_owner_confirms(): void
    {
        $admin = $this->adminWithPassword();

        $this->actingAs($admin)->get(route('admin.mobile-pair.index'))->assertOk()
            ->assertSee('ยืนยันตัวก่อนสร้าง QR')
            ->assertSee(route('account.confirm', ['purpose' => 'admin-pair', 'back' => '/admin/mobile-pair']));
        $this->assertNeedsConfirmation($this->requestQr($admin));

        // รหัสผ่านผิด หรือยืนยันไว้สำหรับเรื่องอื่น ใช้ไม่ได้
        $this->confirmOwner($admin, 'wrong-password')->assertSessionHasErrors('confirm');
        $this->assertNeedsConfirmation($this->requestQr($admin));
        $this->confirmOwner($admin, purpose: OwnerConfirmationService::LINE_LINK)->assertSessionHasNoErrors();
        $this->assertNeedsConfirmation($this->requestQr($admin));

        $this->assertSame(0, MobileAuthToken::where('is_admin', true)->count());
    }

    public function test_confirmed_owner_gets_one_qr_and_is_notified_when_it_is_used(): void
    {
        Mail::fake();
        $admin = $this->adminWithPassword();

        $this->actingAs($admin)->get(route('account.confirm', ['purpose' => 'admin-pair', 'back' => '/admin/mobile-pair']))
            ->assertOk()->assertSee('จับคู่แอปแอดมินกับบัญชีนี้');
        $this->confirmOwner($admin)->assertRedirect('/admin/mobile-pair');
        $this->actingAs($admin)->get(route('admin.mobile-pair.index'))->assertOk()->assertSee("status: 'idle'", false);

        $code = $this->requestQr($admin)->assertOk()->json('data.pair_code');
        $this->assertNeedsConfirmation($this->requestQr($admin)); // ยืนยัน 1 ครั้ง ได้ 1 รหัส
        Mail::assertNothingOutgoing();

        $token = PersonalAccessToken::findToken($this->claim($code)->assertOk()->json('data.token'));
        $this->assertTrue($token->tokenable->is($admin));
        $this->assertSame(['admin'], $token->abilities);
        Mail::assertSent(AccountSecurityNoticeMail::class, fn ($mail) => $mail->hasTo($admin->email));
    }

    public function test_confirmation_expires_and_does_not_carry_over_to_another_admin(): void
    {
        $admin = $this->adminWithPassword();
        $this->confirmOwner($admin);
        $this->assertNeedsConfirmation($this->requestQr($this->adminWithPassword()));

        $this->confirmOwner($admin);
        $this->travel(OwnerConfirmationService::GRANT_MINUTES + 1)->minutes();
        $this->assertNeedsConfirmation($this->requestQr($admin));
    }

    public function test_admin_already_using_2fa_keeps_the_old_flow(): void
    {
        $admin = $this->adminWithPassword();
        $secret = $this->enableTwoFactor($admin, now()->subMonth())->getGoogle2FASecret();

        $this->actingAs($admin)->get(route('admin.mobile-pair.index'))->assertOk()->assertSee("status: 'idle'", false);
        $code = $this->requestQr($admin)->assertOk()->assertJsonPath('data.requires_2fa', true)->json('data.pair_code');

        $this->claim($code)->assertOk()->assertJsonPath('data.requires_2fa', true)->assertJsonMissingPath('data.token');
        $otp = (new Google2FA)->getCurrentOtp($secret);
        $this->claim($code, ['code' => $this->wrongCode($otp)])->assertUnauthorized();
        $this->assertSame(0, PersonalAccessToken::count());

        $this->claim($code, ['code' => $otp])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_pair_code_is_refused_when_the_2fa_secret_cannot_be_read(): void
    {
        $admin = $this->adminWithPassword();
        $settings = $this->enableTwoFactor($admin, now()->subMonth());
        $otp = (new Google2FA)->getCurrentOtp($settings->getGoogle2FASecret());
        $code = $this->requestQr($admin)->assertOk()->json('data.pair_code');

        $settings->forceFill(['google2fa_secret' => 'อ่านไม่ออก'])->save();

        $this->claim($code, ['code' => $otp])->assertUnauthorized()->assertJsonPath('error_code', '2FA_INVALID');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_wrong_2fa_codes_at_pairing_are_still_rate_limited(): void
    {
        $admin = $this->adminWithPassword();
        $otp = (new Google2FA)->getCurrentOtp($this->enableTwoFactor($admin, now()->subMonth())->getGoogle2FASecret());
        $code = $this->requestQr($admin)->assertOk()->json('data.pair_code');

        foreach (range(1, 10) as $attempt) {
            $this->claim($code, ['code' => $this->wrongCode($otp)])->assertUnauthorized();
        }

        $this->claim($code, ['code' => $otp])->assertTooManyRequests();
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_recently_enabled_2fa_does_not_replace_owner_confirmation(): void
    {
        $admin = $this->adminWithPassword();
        $this->enableTwoFactor($admin, now()->subHour());

        $this->assertNeedsConfirmation($this->requestQr($admin));

        $this->confirmOwner($admin);
        $this->requestQr($admin)->assertOk()->assertJsonPath('data.requires_2fa', true);
    }

    public function test_app_token_alone_cannot_issue_a_pair_code(): void
    {
        $admin = $this->adminWithPassword();
        $fromApp = fn (User $user) => $this->withToken($user->createToken('admin-mobile-test', ['admin'])->plainTextToken)
            ->postJson('/api/admin/auth/pair/init');

        $this->assertNeedsConfirmation($fromApp($admin));
        $this->assertSame(0, MobileAuthToken::where('is_admin', true)->count());

        $this->app['auth']->forgetGuards();
        $with2fa = $this->adminWithPassword();
        $this->enableTwoFactor($with2fa, now()->subMonth());
        $fromApp($with2fa)->assertOk()->assertJsonPath('data.requires_2fa', true);
    }

    public function test_pair_code_without_any_proof_cannot_be_claimed(): void
    {
        $admin = $this->adminWithPassword();
        $this->confirmOwner($admin);
        $code = $this->requestQr($admin)->assertOk()->json('data.pair_code');
        MobileAuthToken::where('is_admin', true)->update(['owner_proven' => false]); // รหัสที่ออกก่อนมีขั้นตอนนี้

        $this->assertNeedsConfirmation($this->claim($code));
        $this->assertSame(0, PersonalAccessToken::count());
    }

    // ───────────── รายการเครื่อง ─────────────

    public function test_lists_devices_of_every_admin_without_leaking_tokens(): void
    {
        $a = User::factory()->create(['role' => 'admin', 'name' => 'แอดมินเอ']);
        $b = User::factory()->create(['role' => 'admin', 'name' => 'แอดมินบี']);
        $this->pairDevice($a, 'aaaa1111bbbb2222', 'samsung SM-S918B');
        $this->pairDevice($a, 'cccc3333dddd4444', 'Xiaomi 13');
        // token รุ่นเก่า (ไม่มีชื่อเครื่องในชื่อ token) → หาชื่อจากแถวจับคู่
        $this->pairDevice($b, 'eeee5555ffff6666', 'OPPO Reno', false);
        // token ของระบบอื่น (เช่น Warroom) ต้องไม่ปน
        $b->createToken('warroom', ['admin']);

        $res = $this->actingAs($a)->getJson(route('admin.mobile-pair.devices'))->assertOk();

        $res->assertJsonPath('data.total', 3)->assertJsonPath('data.admins', 2);
        $names = collect($res->json('data.devices'))->pluck('device_name')->sort()->values()->all();
        $this->assertSame(['OPPO Reno', 'Xiaomi 13', 'samsung SM-S918B'], $names);
        $this->assertStringNotContainsString('token"', json_encode($res->json('data.devices')));

        $mine = collect($res->json('data.devices'))->where('is_me', true);
        $this->assertCount(2, $mine);
        $this->assertTrue($mine->every(fn ($d) => $d['can_revoke'] === true));
        $this->assertFalse(collect($res->json('data.devices'))->firstWhere('device_name', 'OPPO Reno')['can_revoke']);
    }

    public function test_admin_revokes_only_own_device_and_push_token_goes_with_it(): void
    {
        $a = User::factory()->create(['role' => 'admin']);
        $b = User::factory()->create(['role' => 'admin']);
        $own = $this->pairDevice($a, 'aaaa1111bbbb2222', 'samsung');
        $other = $this->pairDevice($b, 'eeee5555ffff6666', 'OPPO');
        DB::table('admin_push_tokens')->insert([
            'user_id' => $a->id, 'access_token_id' => $own, 'token' => 'fcm-'.Str::random(20),
            'platform' => 'android', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($a)->postJson(route('admin.mobile-pair.devices.revoke', $other))->assertForbidden();
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $other]);

        $this->actingAs($a)->postJson(route('admin.mobile-pair.devices.revoke', $own))->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $own]);
        $this->assertDatabaseMissing('admin_push_tokens', ['access_token_id' => $own]);
    }

    public function test_super_admin_can_revoke_any_admin_device(): void
    {
        $super = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $b = User::factory()->create(['role' => 'admin']);
        $other = $this->pairDevice($b, 'eeee5555ffff6666', 'OPPO');

        $this->actingAs($super)->postJson(route('admin.mobile-pair.devices.revoke', $other))->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $other]);
        // ถอดซ้ำ = ไม่พบ
        $this->actingAs($super)->postJson(route('admin.mobile-pair.devices.revoke', $other))->assertNotFound();
    }
}
