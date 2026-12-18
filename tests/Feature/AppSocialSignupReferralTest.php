<?php

namespace Tests\Feature;

use App\Models\FacebookOAuthSetting;
use App\Models\GoogleOAuthSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\DrivesMobileAppLogin;
use Tests\TestCase;

/**
 * 🎁 (2026-12-16) สมัครผ่านปุ่ม Facebook / Google ในแอป ต้องพารหัสชวนเพื่อนไปถึงตอนสร้างบัญชี
 *
 * เดิม: แอปไม่ส่งรหัส · /mobile-login ไม่ส่งต่อ · Facebook เก็บ ?ref= ลง session แต่ไม่เคยใช้
 *   → สมาชิกใหม่ทุกคนจากปุ่มเหล่านี้ไปอยู่ใต้ผู้แนะนำเริ่มต้น ผู้ชวนไม่ได้สายงาน
 * ตอนนี้: แอปส่ง referral_code มากับ /api/v1/auth/mobile/init → login_url มี ?ref=
 *   → /mobile-login ส่งต่อให้ /auth/{provider} → บัญชีใหม่ต่อสายใต้ผู้ชวน
 */
class AppSocialSignupReferralTest extends TestCase
{
    use DrivesMobileAppLogin;
    use RefreshDatabase;

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        // อะไรที่ยิงออกนอก (Graph API / observer) ห้ามหลุดไปของจริง
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);
    }

    /** สร้างสมาชิก MLM ที่ active พร้อม user */
    private function makeMember(string $code, array $userAttrs = []): MlmMember
    {
        $user = User::factory()->create($userAttrs);

        return MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $this->plan->id, 'member_code' => $code,
            'status' => 'active', 'is_qualified' => true, 'joined_at' => now()->subMonth(),
        ]);
    }

    private function configureFacebook(): void
    {
        FacebookOAuthSetting::create([
            'app_id' => '664172615253513',
            'app_secret' => 'test-app-secret',
            'redirect_uri' => 'https://main.thaiprompt.online/auth/facebook/callback',
            'is_enabled' => true,
        ]);
        FacebookOAuthSetting::clearCache();
    }

    private function configureGoogle(): void
    {
        GoogleOAuthSetting::create([
            'client_id' => '123456789012-testclient.apps.googleusercontent.com',
            'client_secret' => 'GOCSPX-test-secret-value',
            'is_active' => true,
        ]);
        GoogleOAuthSetting::clearCache();
    }

    /**
     * เดินเส้นแอปจนถึงหน้าอนุญาตของผู้ให้บริการ แล้วจำลองผู้ใช้กดอนุญาต
     */
    private function signUpFromApp(string $provider, array $extra, $socialUser): void
    {
        $init = $this->initMobileLogin($provider, $extra);
        $jump = $this->get($this->relative($init['login_url']))->assertRedirect()->headers->get('Location');
        $this->get($this->relative($jump))->assertRedirect();

        $this->fakeProviderUser($provider, $socialUser);
        $this->deepLinkFrom($this->get("/auth/{$provider}/callback?code=abc&state=x"));
    }

    public function test_init_puts_a_valid_referral_code_into_the_login_url(): void
    {
        $init = $this->initMobileLogin('facebook', ['referral_code' => 'TP-ABC_123']);

        $this->assertSame('TP-ABC_123', $this->queryOf($init['login_url'])['ref']);
    }

    public function test_init_drops_a_malformed_referral_code_without_failing_the_login(): void
    {
        foreach (['ab cd', '<script>', str_repeat('A', 65), ''] as $bad) {
            $init = $this->initMobileLogin('google', ['referral_code' => $bad]);
            $this->assertArrayNotHasKey('ref', $this->queryOf($init['login_url']), "ต้องตัดทิ้ง: {$bad}");
        }

        // แอปรุ่นเก่าไม่ส่งช่องนี้ = เหมือนเดิมทุกอย่าง
        $this->assertArrayNotHasKey('ref', $this->queryOf($this->initMobileLogin('google')['login_url']));
    }

    public function test_mobile_login_page_forwards_the_code_to_the_provider(): void
    {
        $this->configureFacebook();
        $init = $this->initMobileLogin('facebook', ['referral_code' => 'TP-0001']);

        $jump = $this->get($this->relative($init['login_url']))->assertRedirect()->headers->get('Location');

        $this->assertSame(route('facebook.login', [
            'mobile_token' => $init['login_token'],
            'state' => $init['state'],
            'ref' => 'TP-0001',
        ]), $jump);
    }

    public function test_new_facebook_user_from_the_app_is_placed_under_the_inviter(): void
    {
        $this->configureFacebook();
        $inviter = $this->makeMember('TP-FB01');

        $socialUser = $this->socialiteUser('fb-ref-1', 'fb.ref@example.com', 'เอฟบี ชวนมา');
        $this->signUpFromApp('facebook', ['referral_code' => 'TP-FB01'], $socialUser);

        $user = User::where('facebook_user_id', 'fb-ref-1')->firstOrFail();
        $this->assertSame($inviter->id, MlmMember::where('user_id', $user->id)->value('unilevel_sponsor_id'));
    }

    public function test_facebook_on_the_web_now_uses_the_invite_link_code_too(): void
    {
        $this->configureFacebook();
        $inviter = $this->makeMember('TP-FB02');

        $this->get('/auth/facebook?ref=TP-FB02')->assertRedirect();
        $this->fakeProviderUser('facebook', $this->socialiteUser('fb-ref-2', 'fb.web@example.com'));
        $this->get('/auth/facebook/callback?code=abc&state=x');

        $user = User::where('facebook_user_id', 'fb-ref-2')->firstOrFail();
        $this->assertSame($inviter->id, MlmMember::where('user_id', $user->id)->value('unilevel_sponsor_id'));
    }

    public function test_facebook_without_a_code_does_not_reuse_an_old_code_left_in_the_session(): void
    {
        $this->configureFacebook();
        $inviter = $this->makeMember('TP-FB03');

        // รอบแรกเปิดด้วยรหัสแล้วทิ้งกลางทาง · รอบสองไม่มีรหัส → ต้องไม่ไปอยู่ใต้ผู้ชวนรอบแรก
        // (2026-12-18) ภายใน PendingReferral::TTL_SECONDS ผู้สมัครคนเดิมกดซ้ำยังได้รหัสเดิม (เคส prod ผู้ชวนหาย)
        // → "รหัสเก่าที่ค้าง" คือเลยเวลานั้นแล้ว
        $this->get('/auth/facebook?ref=TP-FB03')->assertRedirect();
        $this->travel(\App\Support\PendingReferral::TTL_SECONDS + 60)->seconds();
        $this->get('/auth/facebook')->assertRedirect();
        $this->fakeProviderUser('facebook', $this->socialiteUser('fb-ref-3', 'fb.noref@example.com'));
        $this->get('/auth/facebook/callback?code=abc&state=x');

        $user = User::where('facebook_user_id', 'fb-ref-3')->firstOrFail();
        $this->assertNotSame($inviter->id, MlmMember::where('user_id', $user->id)->value('unilevel_sponsor_id'));
    }

    public function test_new_google_user_from_the_app_is_placed_under_the_inviter(): void
    {
        $this->configureGoogle();
        $inviter = $this->makeMember('TP-GG01');

        $socialUser = $this->socialiteUser('g-ref-1', 'g.ref@gmail.com', 'กูเกิล ชวนมา', ['email_verified' => true]);
        $this->signUpFromApp('google', ['referral_code' => 'TP-GG01'], $socialUser);

        $user = User::where('email', 'g.ref@gmail.com')->firstOrFail();
        $this->assertSame($inviter->id, MlmMember::where('user_id', $user->id)->value('unilevel_sponsor_id'));
    }

    public function test_google_accepts_the_users_personal_referral_code_like_email_signup_does(): void
    {
        $this->configureGoogle();
        $inviter = $this->makeMember('TP-GG02', ['referral_code' => 'FRIEND77']);

        $socialUser = $this->socialiteUser('g-ref-2', 'g.friend@gmail.com', 'กูเกิล เพื่อน', ['email_verified' => true]);
        $this->signUpFromApp('google', ['referral_code' => 'FRIEND77'], $socialUser);

        $user = User::where('email', 'g.friend@gmail.com')->firstOrFail();
        $this->assertSame($inviter->id, MlmMember::where('user_id', $user->id)->value('unilevel_sponsor_id'));
    }
}
