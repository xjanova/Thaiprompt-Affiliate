<?php

namespace Tests\Feature\AdminApp;

use App\Models\TwoFactorUserSetting;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Group;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * 🔐 เข้าแอปแอดมินด้วยอีเมล + รหัสผ่าน + รหัส 2FA ที่ตั้งจากหน้าเว็บ
 */
#[Group('admin-app')]
class AdminAppTwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Admin-pass-123';

    /** แอดมินที่ตั้ง 2FA ผ่านบริการเดียวกับหน้าเว็บ (secret เก็บแบบเดียวกับของจริง) */
    private function adminWithTwoFactor(): TwoFactorUserSetting
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => Hash::make(self::PASSWORD)]);
        $service = app(TwoFactorService::class);
        $secret = $service->generateAuthenticatorSetup($admin)['secret'];
        $this->assertTrue($service->verifySetupCode($admin, (new Google2FA)->getCurrentOtp($secret))['success']);

        $settings = TwoFactorUserSetting::getOrCreateForUser($admin);
        $settings->forceFill(['enabled' => true])->save();

        return $settings;
    }

    /** ผ่านขั้นรหัสผ่านแล้ว รอรหัส 2FA */
    private function challengeFor(TwoFactorUserSetting $settings): string
    {
        return $this->postJson('/api/admin/auth/login', [
            'email' => $settings->user->email,
            'password' => self::PASSWORD,
            'device_id' => 'device-abcdef123456',
            'device_name' => 'samsung SM-S918B',
        ])->assertOk()->assertJsonPath('data.requires_2fa', true)->assertJsonMissingPath('data.token')->json('data.challenge_token');
    }

    private function verify(string $challenge, string $code): TestResponse
    {
        return $this->postJson('/api/admin/auth/verify-2fa', ['challenge_token' => $challenge, 'code' => $code]);
    }

    private function otp(TwoFactorUserSetting $settings): string
    {
        return (new Google2FA)->getCurrentOtp($settings->getGoogle2FASecret());
    }

    private function wrongCode(TwoFactorUserSetting $settings): string
    {
        return sprintf('%06d', ((int) $this->otp($settings) + 1) % 1000000);
    }

    public function test_correct_code_signs_in_and_the_challenge_works_once(): void
    {
        $settings = $this->adminWithTwoFactor();
        $challenge = $this->challengeFor($settings);

        $token = $this->verify($challenge, $this->otp($settings))->assertOk()->json('data.token');

        $this->assertTrue(PersonalAccessToken::findToken($token)->tokenable->is($settings->user));
        $this->assertNotNull($settings->fresh()->last_verified_at);
        $this->verify($challenge, $this->otp($settings))->assertUnauthorized()->assertJsonPath('error_code', 'CHALLENGE_INVALID');
    }

    public function test_wrong_codes_are_refused_and_limited_per_challenge(): void
    {
        $settings = $this->adminWithTwoFactor();
        $challenge = $this->challengeFor($settings);

        foreach (range(1, 5) as $attempt) {
            $this->verify($challenge, $this->wrongCode($settings))->assertUnauthorized()->assertJsonPath('error_code', '2FA_INVALID');
        }

        $this->verify($challenge, $this->otp($settings))->assertTooManyRequests()->assertJsonPath('error_code', 'TOO_MANY_2FA_ATTEMPTS');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_unreadable_secret_is_refused_and_counts_as_a_wrong_code(): void
    {
        $settings = $this->adminWithTwoFactor();
        $otp = $this->otp($settings);
        $challenge = $this->challengeFor($settings);
        $settings->forceFill(['google2fa_secret' => 'อ่านไม่ออก'])->save();

        foreach (range(1, 5) as $attempt) {
            $this->verify($challenge, $otp)->assertUnauthorized()->assertJsonPath('error_code', '2FA_INVALID');
        }

        $this->verify($challenge, $otp)->assertTooManyRequests();
        $this->assertSame(0, PersonalAccessToken::count());
    }

    /** เข้าด้วยรหัสผ่านขณะอีเมลเพิ่งเพิ่ม ยังไม่พิสูจน์ตัวเจ้าของ (PIN แรกที่ตั้งจากแอปต้องรอ) — ใช้ 2FA อยู่ก่อนแล้วไม่ต้องรอ */
    public function test_password_sign_in_marks_the_token_until_the_owner_is_proven(): void
    {
        $abilities = function (array $attrs): array {
            $admin = User::factory()->create(['role' => 'admin', 'password' => Hash::make(self::PASSWORD)]);
            $admin->forceFill($attrs + ['created_at' => now()->subMonth()])->save();
            $token = $this->postJson('/api/admin/auth/login', ['email' => $admin->email, 'password' => self::PASSWORD, 'device_id' => 'device-abcdef123456'])
                ->assertOk()->json('data.token');

            return PersonalAccessToken::findToken($token)->abilities;
        };

        $this->assertSame(['admin'], $abilities([]));
        $this->assertSame(['admin', 'first-pin-wait'], $abilities(['email_added_at' => now()->subHour()]));

        $settings = $this->adminWithTwoFactor();
        $settings->user->forceFill(['created_at' => now()->subMonth(), 'email_added_at' => now()->subHour()])->save();
        foreach ([[now()->subHour(), ['admin', 'first-pin-wait']], [now()->subWeek(), ['admin']]] as [$enabledAt, $expected]) {
            $settings->forceFill(['recovery_codes_generated_at' => $enabledAt])->save();
            $token = $this->verify($this->challengeFor($settings), $this->otp($settings))->assertOk()->json('data.token');
            $this->assertSame($expected, PersonalAccessToken::findToken($token)->abilities);
        }
    }
}
