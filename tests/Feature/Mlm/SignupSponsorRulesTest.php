<?php

namespace Tests\Feature\Mlm;

use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Middleware\VerifyCloudfareTurnstile;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Setting;
use App\Models\User;
use App\Services\FortuneAffiliateService;
use App\Services\ReferralShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 📏 (2026-12-16) กติกาผู้แนะนำเดียวกันทุกช่องทาง — เจ้าของสั่ง "แก้ทั้งสองข้อ"
 *
 * 1. สมัครโดยไม่มีรหัส: ทุกช่องทาง (รวม LINE OA และ Facebook) ไปใต้ผู้แนะนำตั้งต้นในหน้าตั้งค่าก่อน แล้วค่อย Super Admin
 *    เดิม LINE OA / Facebook ไปใต้ Super Admin ตรงๆ ข้ามค่าตั้งค่า
 * 2. รหัสของสมาชิกที่ถูกระงับ (suspended) ใช้สมัครไม่ได้ทุกช่องทาง
 *    ฟอร์มที่กรอกเอง (เว็บ, แอปอีเมล) แจ้งว่าใช้ไม่ได้ · ช่องทางลิงก์/ปุ่ม (LINE, Google, Facebook, LINE OA) ไปใต้ผู้แนะนำตั้งต้น
 *    สมาชิกที่ไม่ active ในเดือนนั้น (inactive) ยังชวนได้ตามเดิม
 */
class SignupSponsorRulesTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    private MlmMember $superAdmin;

    private MlmMember $default;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutVite();
        Http::fake(['*' => Http::response([], 200)]);

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);

        $this->superAdmin = $this->makeMember('ROOT0001', null, ['id' => 1]);
        $this->default = $this->makeMember('MLMDEF0001', $this->superAdmin);
        Setting::set('default_sponsor_member_code', 'MLMDEF0001');
    }

    private function makeMember(string $code, ?MlmMember $sponsor = null, array $userAttrs = [], string $status = 'active'): MlmMember
    {
        $user = User::factory()->create($userAttrs);

        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => $code,
            'original_sponsor_id' => $sponsor?->id,
            'unilevel_sponsor_id' => $sponsor?->id,
            'unilevel_level' => $sponsor ? $sponsor->unilevel_level + 1 : 1,
            'unilevel_path' => $sponsor ? $sponsor->unilevel_path.'/'.$sponsor->id : '',
            'status' => $status,
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ]);
    }

    private function fortuneCreateMember(User $user): ?MlmMember
    {
        $service = app(FortuneAffiliateService::class);
        $method = new \ReflectionMethod($service, 'createMlmMember');
        $method->setAccessible(true);

        return $method->invoke($service, $user, 'U'.Str::random(32));
    }

    public function test_line_oa_and_facebook_signup_without_a_code_uses_the_default_sponsor_setting(): void
    {
        // LINE OA (ติดตามบอท) และ Facebook ที่ไม่มีรหัส ใช้ทางเดียวกันนี้
        $member = $this->fortuneCreateMember(User::factory()->create());

        $this->assertNotNull($member);
        $this->assertSame($this->default->id, (int) $member->original_sponsor_id, 'ต้องไม่ข้ามค่าตั้งค่าไปใต้ Super Admin');
    }

    public function test_line_oa_falls_back_to_super_admin_when_the_setting_is_empty(): void
    {
        Setting::set('default_sponsor_member_code', '');
        Cache::flush();

        $member = $this->fortuneCreateMember(User::factory()->create());

        $this->assertSame($this->superAdmin->id, (int) $member->original_sponsor_id);
    }

    public function test_web_form_refuses_a_suspended_members_code(): void
    {
        $this->makeMember('MLMSUSP0001', $this->default, [], 'suspended');

        $this->withoutMiddleware(VerifyCloudfareTurnstile::class)->post('/register', [
            'name' => 'สมาชิกใหม่',
            'email' => 'susp-web@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'referral_code' => 'MLMSUSP0001',
        ])->assertSessionHasErrors('referral_code');

        $this->assertDatabaseMissing('users', ['email' => 'susp-web@example.com']);
    }

    public function test_app_email_signup_refuses_a_suspended_members_code(): void
    {
        $this->makeMember('MLMSUSP0002', $this->default, [], 'suspended');

        $this->postJson('/api/v1/register', [
            'name' => 'สมาชิกแอป',
            'email' => 'susp-app@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'referral_code' => 'MLMSUSP0002',
        ])->assertStatus(422)->assertJsonValidationErrors('referral_code');

        $this->assertDatabaseMissing('users', ['email' => 'susp-app@example.com']);
    }

    public function test_suspended_code_on_link_channels_goes_under_the_default_sponsor(): void
    {
        $suspended = $this->makeMember('MLMSUSP0003', $this->default, ['referral_code' => 'OLDSUSP3'], 'suspended');
        $share = app(ReferralShareService::class);

        // ทั้ง member_code และรหัสเก่าใน users.referral_code
        $this->assertNull($share->sponsorFromCode('MLMSUSP0003'));
        $this->assertNull($share->sponsorFromCode('OLDSUSP3'));
        $this->assertTrue($share->isBlockedCode('MLMSUSP0003'));
        $this->assertNull($share->sponsorUserIdFromCode('OLDSUSP3'));

        // LINE ในแอป / Facebook: ไม่ได้ผู้แนะนำจากรหัส → ผู้แนะนำตั้งต้น
        $member = $share->enroll(User::factory()->create(), $share->sponsorFromCode('MLMSUSP0003'));
        $this->assertSame($this->default->id, (int) $member->original_sponsor_id);

        $this->assertSame(0, (int) $suspended->fresh()->total_direct_referrals);
    }

    public function test_enrol_never_places_under_a_suspended_sponsor_passed_in_directly(): void
    {
        $suspended = $this->makeMember('MLMSUSP0004', $this->default, [], 'suspended');

        // เช่น users.sponsor_id เดิม หรือลิงก์เชิญ LINE OA ของคนที่ถูกระงับภายหลัง
        $user = User::factory()->create(['sponsor_id' => $suspended->user_id]);
        $member = app(FortuneAffiliateService::class)->enrollUserUnderSponsor($user, $suspended);

        $this->assertNotNull($member);
        $this->assertSame($this->default->id, (int) $member->original_sponsor_id);
        $this->assertSame((int) $this->default->user_id, (int) $user->fresh()->sponsor_id, 'ผู้ชวนที่จดไว้ต้องตรงกับสายจริง');
        $this->assertSame(0, (int) $suspended->fresh()->total_direct_referrals);
    }

    public function test_google_link_with_a_suspended_code_uses_the_default_sponsor(): void
    {
        $this->makeMember('MLMSUSP0005', $this->default, [], 'suspended');
        Session::put('google_login_referral', 'MLMSUSP0005');

        $controller = app(GoogleLoginController::class);
        $method = new \ReflectionMethod($controller, 'resolveSponsor');
        $method->setAccessible(true);

        $this->assertSame($this->default->id, $method->invoke($controller)?->id);
    }

    public function test_an_inactive_but_not_suspended_member_can_still_invite(): void
    {
        $inactive = $this->makeMember('MLMINAC0001', $this->default, [], 'inactive');

        $this->assertSame($inactive->id, app(ReferralShareService::class)->sponsorFromCode('MLMINAC0001')?->id);
    }
}
