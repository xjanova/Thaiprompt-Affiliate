<?php

namespace Tests\Feature;

use App\Models\LineOaSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * 🔒 (2026-12-16) /api/v1/auth/line-native/verify ต้องรับเฉพาะ token ที่ออกให้ channel ของเรา
 *
 * ช่องโหว่เดิม: เช็ค token ด้วย /v2/profile อย่างเดียว ซึ่งตอบได้กับ token ของทุก LINE channel
 *   → คนที่ได้ access token ของเหยื่อจากแอป/เว็บอื่นที่ใช้ LINE Login เอามายิงแล้วได้บัญชีเหยื่อ
 *
 * ที่ต้องเป็น: ถาม /oauth2/v2.1/verify ก่อน → client_id ต้องตรง mobile_login_channel_id
 *              และ expires_in > 0 จึงค่อยดึง profile แล้วล็อกอิน/สมัคร
 *
 * LINE API ถูกแทนด้วย Http::fake ที่เหลือเป็นของจริง
 */
class LineNativeTokenChannelTest extends TestCase
{
    use RefreshDatabase;

    /** channel id ของ Mobile LINE Login ที่ตั้งไว้ในระบบ */
    private const OUR_CHANNEL = '1650000001';

    /** channel id ของแอปอื่น (ผู้โจมตีได้ token มาจากที่นี่) */
    private const OTHER_CHANNEL = '1999999999';

    /** LINE user id ของเหยื่อ */
    private const VICTIM_LINE_ID = 'U00000000000000000000000000victim';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        LineOaSetting::create([
            'login_channel_id' => '1650000000',
            'channel_secret' => 'web-secret',
            'mobile_login_channel_id' => self::OUR_CHANNEL,
            'mobile_login_channel_secret' => 'mobile-secret',
            'is_active' => true,
        ]);
        Cache::forget('line_oa_settings');
    }

    /**
     * จำลองคำตอบของ LINE API
     *
     * @param  int  $verifyStatus  HTTP status ของ /oauth2/v2.1/verify
     * @param  string  $clientId  channel ที่ LINE บอกว่าออก token ให้
     * @param  int  $expiresIn  อายุ token ที่เหลือ (วินาที)
     */
    private function fakeLine(int $verifyStatus, string $clientId, int $expiresIn = 2591000): void
    {
        Http::fake([
            'api.line.me/oauth2/v2.1/verify*' => Http::response(
                $verifyStatus === 200
                    ? ['scope' => 'profile openid', 'client_id' => $clientId, 'expires_in' => $expiresIn]
                    : ['error' => 'invalid_request', 'error_description' => 'access token expired'],
                $verifyStatus
            ),
            'api.line.me/v2/profile' => Http::response([
                'userId' => self::VICTIM_LINE_ID,
                'displayName' => 'เหยื่อ ทดสอบ',
                'pictureUrl' => 'https://profile.line-scdn.net/victim',
            ]),
            // อย่างอื่นที่ยิงออกนอก (observer ฯลฯ) ห้ามหลุดไปของจริง
            '*' => Http::response([], 200),
        ]);
    }

    /** เรียก endpoint แบบที่แอปเรียก */
    private function callVerify(): TestResponse
    {
        return $this->postJson('/api/v1/auth/line-native/verify', [
            'access_token' => 'some-line-access-token',
            'device_id' => 'device-test-1',
        ]);
    }

    /** จำนวนครั้งที่ยิงขอ profile */
    private function profileCalls(): int
    {
        return Http::recorded(fn (HttpRequest $request) => str_contains($request->url(), 'api.line.me/v2/profile'))->count();
    }

    public function test_token_from_another_channel_cannot_sign_in_to_existing_account(): void
    {
        // เหยื่อมีบัญชีผูก LINE อยู่แล้ว
        $victim = User::factory()->create(['line_user_id' => self::VICTIM_LINE_ID]);
        $this->fakeLine(200, self::OTHER_CHANNEL);

        $this->callVerify()
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonMissingPath('data.access_token');

        // ไม่ได้ออก Bearer token ให้บัญชีเหยื่อ และไม่ได้ไปดึง profile ด้วย token แปลกปลอม
        $this->assertSame(0, $victim->tokens()->count());
        $this->assertSame(0, $this->profileCalls());
    }

    public function test_token_from_another_channel_cannot_create_an_account(): void
    {
        $this->fakeLine(200, self::OTHER_CHANNEL);

        $this->callVerify()->assertStatus(401);

        $this->assertDatabaseMissing('users', ['line_user_id' => self::VICTIM_LINE_ID]);
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->fakeLine(200, self::OUR_CHANNEL, 0);

        $this->callVerify()->assertStatus(401);

        $this->assertDatabaseMissing('users', ['line_user_id' => self::VICTIM_LINE_ID]);
    }

    public function test_token_that_line_does_not_recognise_is_rejected(): void
    {
        $this->fakeLine(400, self::OUR_CHANNEL);

        $this->callVerify()->assertStatus(401);

        $this->assertSame(0, $this->profileCalls());
    }

    public function test_token_from_our_channel_signs_in_the_owner(): void
    {
        $owner = User::factory()->create(['line_user_id' => self::VICTIM_LINE_ID]);
        $this->fakeLine(200, self::OUR_CHANNEL);

        $this->callVerify()
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $owner->id)
            ->assertJsonPath('data.is_new_user', false);

        $this->assertSame(1, $owner->tokens()->count());
    }
}
