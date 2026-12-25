<?php

namespace Tests\Feature\User;

use App\Mail\AccountSecurityNoticeMail;
use App\Models\LineOaSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Security\OwnerConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ทำบัญชีให้พร้อมใช้ (เจ้าของสั่ง 2026-12-25)
 *
 *  1. สมัครผ่าน LINE ตั้งรหัสผ่านได้โดยไม่ต้องกรอกรหัสเดิม (ช่องรหัสเดิมปิดไว้)
 *  2. สมัครด้วยอีเมล มีปุ่มเชื่อมต่อ LINE ข้างการยืนยันตัวตนบนแดชบอร์ด
 *  3. ยังไม่เป็นนักธุรกิจ มีปุ่มอัปเกรดบนแดชบอร์ด อัปเกรดแล้วหายไป
 */
class AccountStepsTest extends TestCase
{
    use RefreshDatabase;

    private const LINE_ID = 'U00000000000000000000000000000009';

    private const NEW_PASSWORD = 'Fresh-pass-2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();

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
            'api.line.me/oauth2/v2.1/token' => Http::response(['access_token' => 'line-access-token', 'id_token' => 'x', 'expires_in' => 2592000]),
            'api.line.me/v2/profile' => Http::response(['userId' => self::LINE_ID, 'displayName' => 'ไลน์ใหม่', 'pictureUrl' => null]),
            '*' => Http::response([], 200),
        ]);
    }

    private function member(array $attrs = []): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->forceFill($attrs)->save();

        return $user->fresh();
    }

    /** บัญชีที่สมัครผ่าน LINE: อีเมลระบบตั้งให้ รหัสผ่านสุ่ม */
    private function lineUser(array $attrs = []): User
    {
        $user = User::factory()->create([
            'role' => 'user',
            'email' => 'lineoauth_'.self::LINE_ID.'@thaiprompt.local',
            'password' => Hash::make('random-nobody-knows'),
            'line_user_id' => self::LINE_ID,
        ]);
        $user->forceFill($attrs)->save();

        return $user->fresh();
    }

    private function join(User $user, string $type = MlmMember::TYPE_CONSUMER): MlmMember
    {
        $plan = MlmPlan::first() ?? MlmPlan::create(['name' => 'แผนทดสอบ', 'slug' => 'account-steps', 'type' => 'unilevel', 'is_active' => true]);

        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $plan->id,
            'member_code' => 'ACC'.$user->id,
            'status' => 'active',
            'member_type' => $type,
            'is_qualified' => true,
            'joined_at' => now(),
        ]);
    }

    private function setPassword(User $user, array $data = [])
    {
        return $this->actingAs($user)->from(route('user.profile'))->post(route('user.profile.update-password'), $data + [
            'new_password' => self::NEW_PASSWORD,
            'new_password_confirmation' => self::NEW_PASSWORD,
        ]);
    }

    // ── 1. รหัสผ่านของคนที่สมัครผ่าน LINE ────────────────────────

    public function test_line_signup_sets_a_password_without_the_old_one(): void
    {
        $user = $this->lineUser();
        $this->assertTrue($user->password_is_random);

        $this->actingAs($user)->get(route('user.profile'))->assertOk()
            ->assertSee('ตั้งรหัสผ่าน')
            ->assertSee('ไม่ต้องกรอก')
            ->assertSee('nvm-input--off', false)
            ->assertDontSee('name="current_password"', false);

        $this->setPassword($user)->assertRedirect(route('user.profile'))->assertSessionHasNoErrors()->assertSessionHas('success');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $fresh->password));
        $this->assertFalse($fresh->password_is_random);

        // ตั้งเองแล้ว = ครั้งต่อไปต้องกรอกรหัสเดิมเหมือนทุกคน
        $this->actingAs($fresh)->get(route('user.profile'))->assertSee('name="current_password"', false)->assertDontSee('nvm-input--off', false);
        $this->setPassword($fresh, ['new_password' => 'Other-pass-2026', 'new_password_confirmation' => 'Other-pass-2026'])
            ->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $fresh->fresh()->password));
    }

    public function test_weak_or_mismatched_first_password_is_rejected(): void
    {
        $user = $this->lineUser();

        $this->setPassword($user, ['new_password' => 'short', 'new_password_confirmation' => 'short'])->assertSessionHasErrors('new_password');
        $this->setPassword($user, ['new_password_confirmation' => 'Different-1'])->assertSessionHasErrors('new_password');
        $this->assertTrue($user->fresh()->password_is_random);
    }

    public function test_older_line_account_confirms_the_owner_once_for_both_email_and_password(): void
    {
        $user = $this->lineUser(['created_at' => now()->subMonth()]);

        // หน้าโปรไฟล์ยังไม่เปิดช่องให้พิมพ์ และยิงตรงก็ถูกพาไปยืนยันตัว
        $this->actingAs($user)->get(route('user.profile'))->assertSee('ยืนยันตัวเพื่อตั้งรหัสผ่าน')->assertDontSee('name="new_password"', false);
        $location = $this->setPassword($user)->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/account/confirm/'.OwnerConfirmationService::PASSWORD_SET, $location);
        $this->assertTrue($user->fresh()->password_is_random);

        $this->get($location)->assertOk()->assertSee('ตั้งรหัสผ่านของบัญชี')->assertDontSee('oc-panel-password', false);

        // ยืนยันผ่านแล้ว
        app(OwnerConfirmationService::class)->grantLoginSetup($user);
        $this->assertTrue(app(OwnerConfirmationService::class)->hasGrant($user, OwnerConfirmationService::EMAIL_ADD));
        $this->withSession(session()->all())->actingAs($user)->get(route('user.profile'))->assertSee('name="new_password"', false);

        $this->setPassword($user)->assertSessionHas('success');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertFalse(app(OwnerConfirmationService::class)->hasGrant($user, OwnerConfirmationService::PASSWORD_SET));
    }

    public function test_email_account_still_needs_the_current_password(): void
    {
        $user = $this->member(['password' => Hash::make('Known-pass-1'), 'line_user_id' => self::LINE_ID]);
        $this->assertFalse($user->password_is_random);

        $this->setPassword($user)->assertSessionHasErrors('current_password');
        $this->setPassword($user, ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('Known-pass-1', $user->fresh()->password));

        $this->setPassword($user, ['current_password' => 'Known-pass-1'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_password_changed_by_any_other_way_closes_the_shortcut(): void
    {
        $user = $this->lineUser();
        $user->forceFill(['password' => Hash::make('Reset-by-mail-1')])->save();

        $this->assertFalse($user->fresh()->password_is_random);
    }

    public function test_seller_page_and_app_point_line_signups_to_the_profile(): void
    {
        $user = $this->lineUser();
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/profile/change-password', ['current_password' => 'x', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertStatus(422)->assertJsonPath('code', 'PASSWORD_NOT_SET');
        $this->assertTrue($user->fresh()->password_is_random);
    }

    public function test_owner_is_told_when_the_first_password_is_set(): void
    {
        $user = $this->lineUser(['email' => 'real.person@gmail.com', 'password_is_random' => true]);

        $this->setPassword($user)->assertSessionHas('success');
        Mail::assertSent(AccountSecurityNoticeMail::class);
    }

    // ── 2. เชื่อมต่อ LINE จากแดชบอร์ด ─────────────────────────────

    public function test_email_member_links_line_from_the_dashboard_and_comes_back(): void
    {
        $user = $this->member(['created_at' => now(), 'kyc_status' => 'approved']);

        $page = $this->actingAs($user)->get(route('user.dashboard'))->assertOk()->assertSee('เชื่อมต่อ LINE');
        $page->assertSee(route('line.link', ['back' => '/user/dashboard']), false);

        $this->get(route('line.link', ['back' => '/user/dashboard']))->assertRedirectContains('access.line.me');
        $this->get(route('line.link.callback', ['code' => 'ok', 'state' => session('line_link_state')]))
            ->assertRedirect('/user/dashboard')->assertSessionHas('success');

        $this->assertSame(self::LINE_ID, $user->fresh()->line_user_id);
        $this->actingAs($user->fresh())->get(route('user.dashboard'))->assertOk()->assertDontSee('nvm-ready__card--line', false);
    }

    public function test_cancelled_line_link_returns_with_a_thai_message_and_ignores_foreign_urls(): void
    {
        $user = $this->member(['created_at' => now()]);

        $this->actingAs($user)->get(route('line.link', ['back' => '/user/dashboard']));
        $this->get(route('line.link.callback', ['state' => session('line_link_state'), 'error' => 'access_denied']))
            ->assertRedirect('/user/dashboard')->assertSessionHas('info');

        $this->get(route('line.link', ['back' => 'https://evil.example/x']));
        $this->get(route('line.link.callback', ['state' => 'wrong']))->assertRedirect(route('user.profile'))
            ->assertSessionHas('error', fn ($m) => ! preg_match('/[a-z]{6,}/i', str_replace('LINE', '', $m)));
    }

    public function test_line_button_stays_when_kyc_is_pending_or_missing(): void
    {
        foreach (['not_submitted', 'pending'] as $status) {
            $this->actingAs($this->member(['kyc_status' => $status]))->get(route('user.dashboard'))->assertOk()->assertSee('nvm-ready__card--line', false);
        }
    }

    // ── 3. ปุ่มอัปเกรดเป็นนักธุรกิจ ───────────────────────────────

    public function test_upgrade_button_shows_for_consumers_and_disappears_after_the_upgrade(): void
    {
        $user = $this->member();
        $member = $this->join($user);

        foreach (['user.dashboard', 'user.home'] as $page) {
            $this->actingAs($user)->get(route($page))->assertOk()->assertSee('data-upgrade-card', false)->assertSee('ยืนยันอัปเกรด');
        }

        $this->post(route('user.mlm.management.upgrade'), ['back' => '/user/dashboard'])->assertRedirect('/user/dashboard')->assertSessionHas('success');
        $this->assertTrue($member->fresh()->isBusiness());

        // กดซ้ำไม่พัง และปุ่มหายจากทั้งสองหน้า
        $this->post(route('user.mlm.management.upgrade'), ['back' => '/user/dashboard'])->assertRedirect('/user/dashboard')->assertSessionHas('info');
        foreach (['user.dashboard', 'user.home'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('data-upgrade-card', false);
        }
    }

    public function test_old_account_without_a_membership_is_enrolled_by_the_upgrade(): void
    {
        // ผู้แนะนำตั้งต้นของคนที่ไม่มีคนชวน
        $top = $this->join($this->member(), MlmMember::TYPE_BUSINESS);
        Setting::set('default_sponsor_member_code', $top->member_code, 'string', 'mlm');
        $user = $this->member();
        $this->actingAs($user)->get(route('user.dashboard'))->assertOk()->assertSee('data-upgrade-card', false);

        $this->post(route('user.mlm.management.upgrade'), ['back' => '/user/dashboard'])->assertRedirect('/user/dashboard')->assertSessionHas('success');
        $member = MlmMember::where('user_id', $user->id)->sole();
        $this->assertTrue($member->isBusiness());
        $this->assertSame($top->id, $member->management_sponsor_id);
    }

    public function test_suspended_member_sees_no_button_and_cannot_upgrade(): void
    {
        $user = $this->member();
        $member = $this->join($user);
        $member->forceFill(['status' => 'suspended'])->save();

        $this->actingAs($user)->get(route('user.dashboard'))->assertOk()->assertDontSee('data-upgrade-card', false);
        $this->from('/user/dashboard')->post(route('user.mlm.management.upgrade'))->assertRedirect('/user/dashboard')->assertSessionHasErrors('referral_code');
        $this->assertFalse($member->fresh()->isBusiness());
    }

    public function test_upgrade_never_redirects_outside_the_site(): void
    {
        $user = $this->member();
        $this->join($user);

        $this->actingAs($user)->post(route('user.mlm.management.upgrade'), ['back' => 'https://evil.example/x'])
            ->assertRedirect(route('user.mlm.management'));
    }

    public function test_nothing_is_shown_when_every_step_is_done(): void
    {
        $user = $this->member(['kyc_status' => 'approved', 'line_user_id' => self::LINE_ID]);
        $this->join($user, MlmMember::TYPE_BUSINESS);

        $this->actingAs($user)->get(route('user.dashboard'))->assertOk()->assertDontSee('nvm-ready', false);
    }
}
