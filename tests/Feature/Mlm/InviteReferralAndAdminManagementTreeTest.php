<?php

namespace Tests\Feature\Mlm;

use App\Models\LineOaSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Support\PendingReferral;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🐛 (2026-12-18 prod) ผู้สมัครเปิดลิงก์ชวน → ล็อกอิน LINE → กดล็อกอิน LINE ซ้ำจากปุ่มที่ไม่มี ?ref
 * → รหัสผู้ชวนหาย ไปอยู่ใต้ผู้แนะนำตั้งต้น · แก้ด้วย PendingReferral (จำรหัสจากลิงก์เชิญไว้ใน session)
 *
 * + หน้าผังผู้บริหารของแอดมิน (หน้าตาเดียวกับหน้าสมาชิก) เลือกดูผังของนักธุรกิจคนไหนก็ได้
 */
class InviteReferralAndAdminManagementTreeTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutVite();
        Http::fake(['*' => Http::response([], 200)]);

        LineOaSetting::create([
            'login_channel_id' => '1650000000',
            'channel_secret' => 'invite-test-secret',
            'redirect_uri' => 'https://example.test/auth/line/callback',
            'welcome_message' => 'ยินดีต้อนรับ',
            'enable_line_messaging' => false,
            'require_line_registration' => false,
            'is_active' => true,
        ]);
        Cache::forget('line_oa_settings');

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);
    }

    private function member(string $code, ?MlmMember $referrer = null, string $type = MlmMember::TYPE_CONSUMER, ?MlmMember $mgmtParent = null): MlmMember
    {
        $user = User::factory()->create(['name' => 'ผู้ใช้ '.$code]);

        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => $code,
            'original_sponsor_id' => $referrer?->id,
            'unilevel_sponsor_id' => $referrer?->id,
            'unilevel_level' => $referrer ? $referrer->unilevel_level + 1 : 1,
            'unilevel_path' => $referrer ? $referrer->unilevel_path.'/'.$referrer->id : '',
            'member_type' => $type,
            'management_sponsor_id' => $type === MlmMember::TYPE_BUSINESS ? $mgmtParent?->id : null,
            'business_since' => $type === MlmMember::TYPE_BUSINESS ? now()->subMonth() : null,
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['name' => 'แอดมินทดสอบ']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin;
    }

    // =====================================================================
    // รหัสผู้ชวนต้องไม่หาย
    // =====================================================================

    public function test_second_line_login_without_ref_keeps_the_invite_code(): void
    {
        $this->member('MLMINVITE01');

        $this->get('/line/registration?ref=MLMINVITE01')->assertOk();
        $this->assertSame('MLMINVITE01', session(PendingReferral::SESSION_KEY)['code'] ?? null);

        // ปุ่ม LINE ที่ไม่มี ?ref (เช่น หน้าเข้าสู่ระบบ) — เดิมล้างรหัสทิ้ง
        $this->get(route('line.login'))->assertRedirect();
        $this->assertSame('MLMINVITE01', session('line_login_referral'));
    }

    public function test_register_page_without_ref_prefills_the_invite_code(): void
    {
        $this->member('MLMINVITE02');

        $this->get('/line/registration?ref=MLMINVITE02')->assertOk();

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('value="MLMINVITE02"', false)
            ->assertSee('ผู้ใช้ MLMINVITE02');
    }

    public function test_a_newer_link_replaces_the_remembered_code(): void
    {
        $this->member('MLMOLD0001');
        $this->member('MLMNEW0001');

        $this->get('/line/registration?ref=MLMOLD0001')->assertOk();
        $this->get(route('line.login', ['ref' => 'MLMNEW0001']))->assertRedirect();
        $this->assertSame('MLMNEW0001', session('line_login_referral'));

        $this->get(route('line.login'))->assertRedirect();
        $this->assertSame('MLMNEW0001', session('line_login_referral'));
    }

    public function test_remembered_code_expires(): void
    {
        $this->member('MLMEXPIRE1');
        $this->get('/line/registration?ref=MLMEXPIRE1')->assertOk();

        $this->travel(PendingReferral::TTL_SECONDS + 60)->seconds();

        $this->get(route('line.login'))->assertRedirect();
        $this->assertNull(session('line_login_referral'));
    }

    public function test_unknown_invite_code_is_not_remembered(): void
    {
        $this->get('/line/registration?ref=NOPE-9999')->assertOk();
        $this->assertNull(session(PendingReferral::SESSION_KEY));
    }

    public function test_successful_signup_forgets_the_code_and_lands_under_the_inviter(): void
    {
        $inviter = $this->member('MLMINVITE03');

        $this->get('/line/registration?ref=MLMINVITE03')->assertOk();

        $this->post(route('register'), [
            'name' => 'ผู้สมัครใหม่',
            'email' => 'invitee@example.test',
            'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123',
            'referral_code' => 'MLMINVITE03',
        ])->assertRedirect();

        $new = MlmMember::whereHas('user', fn ($q) => $q->where('email', 'invitee@example.test'))->firstOrFail();
        $this->assertSame($inviter->id, (int) $new->original_sponsor_id);
        $this->assertNull(session(PendingReferral::SESSION_KEY), 'สมัครเสร็จแล้วต้องลืมรหัส ไม่ให้ติดคนถัดไป');
    }

    public function test_login_forgets_the_remembered_code(): void
    {
        $this->member('MLMINVITE04');
        $user = User::factory()->create(['email' => 'old@example.test', 'password' => bcrypt('Secret-pass-123')]);

        $this->get('/line/registration?ref=MLMINVITE04')->assertOk();
        $this->assertNotNull(session(PendingReferral::SESSION_KEY));

        $this->post(route('login'), ['email' => 'old@example.test', 'password' => 'Secret-pass-123']);

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session(PendingReferral::SESSION_KEY));
    }

    // =====================================================================
    // หน้าผังผู้บริหารของแอดมิน
    // =====================================================================

    public function test_admin_sees_the_member_style_pyramid_for_any_business(): void
    {
        $top = $this->member('MGTOP', null, MlmMember::TYPE_BUSINESS);
        $mid = $this->member('MGMID', $top, MlmMember::TYPE_BUSINESS, $top);
        $low = $this->member('MGLOW', $mid, MlmMember::TYPE_BUSINESS, $mid);

        $admin = $this->admin();

        // ไม่เลือกใคร → คนบนสุดคนแรก
        $this->actingAs($admin)->get(route('admin.mlm.reports.management'))
            ->assertOk()
            ->assertSee('nvt-pyr', false)
            ->assertSee('ผู้ใช้ MGTOP')
            ->assertSee('ชั้น 2');

        // เลือกคนกลาง → เห็นสายบน (MGTOP) และเลือกด้วยรหัสได้
        $this->actingAs($admin)->get(route('admin.mlm.reports.management', ['code' => 'MGMID']))
            ->assertOk()
            ->assertSee('ผู้ใช้ MGMID')
            ->assertSee('?member='.$top->id, false);

        $this->actingAs($admin)
            ->getJson(route('admin.mlm.reports.management.level', ['member' => $top->id, 'level' => 2]))
            ->assertOk()
            ->assertJsonPath('data.data.0.member_code', 'MGLOW');

        $this->actingAs($admin)
            ->getJson(route('admin.mlm.reports.management.search', ['member' => $top->id, 'q' => 'MGLOW']))
            ->assertOk()
            ->assertJsonPath('data.0.member_code', 'MGLOW');
    }

    public function test_admin_page_handles_unknown_member_and_empty_tree(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.mlm.reports.management'))
            ->assertOk()
            ->assertSee('ยังไม่มีนักธุรกิจในผังผู้บริหาร');

        $this->actingAs($admin)->get(route('admin.mlm.reports.management', ['code' => 'NOPE']))
            ->assertOk()
            ->assertSee('ไม่พบสมาชิกที่เลือก');
    }

    public function test_non_admin_cannot_open_the_admin_tree(): void
    {
        $m = $this->member('MGUSER', null, MlmMember::TYPE_BUSINESS);

        // middleware แอดมินส่งกลับหน้าอื่น (ไม่ใช่ 403) — ที่สำคัญคือไม่เห็นข้อมูลผัง
        $page = $this->actingAs($m->user)->get(route('admin.mlm.reports.management'));
        $this->assertFalse($page->isSuccessful());
        $page->assertDontSee('nvt-pyr', false);

        $json = $this->actingAs($m->user)
            ->getJson(route('admin.mlm.reports.management.level', ['member' => $m->id, 'level' => 1]));
        $this->assertFalse($json->isSuccessful());
        $json->assertDontSee('MGUSER');
    }

    public function test_member_page_still_renders_with_the_shared_partials(): void
    {
        $top = $this->member('MGME', null, MlmMember::TYPE_BUSINESS);
        $this->member('MGKID', $top, MlmMember::TYPE_BUSINESS, $top);

        $this->actingAs($top->user)->get(route('user.mlm.management'))
            ->assertOk()
            ->assertSee('nvt-pyr', false)
            ->assertSee('รายชื่อนักธุรกิจในสายงาน')
            ->assertSee('function nvtManagement', false);
    }
}
