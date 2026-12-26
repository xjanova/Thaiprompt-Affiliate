<?php

namespace Tests\Feature\Mlm;

use App\Http\Middleware\VerifyCloudfareTurnstile;
use App\Models\LineOaSetting;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Setting;
use App\Models\User;
use App\Services\MlmBinaryService;
use App\Services\ReferralShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🌳 (2026-12-16) สมัครแล้วต้องต่อสายถูกคน ทุกช่องทาง — ผังบริโภค (PV) และผังบริหาร (GP) ไล่สายจาก unilevel_sponsor_id
 *
 * ปัญหาเดิมที่เทสต์นี้กันไว้:
 * 1. สมัครหน้าเว็บ (รวมสมัครผ่าน LINE) สร้าง user ก่อนเปิด transaction → สร้างสมาชิกล้มแล้วเหลือ user ไม่มีสมาชิก
 * 2. รหัสของสมาชิกที่ถูกลบผ่าน validation แต่หาไม่เจอ → สมาชิกใหม่กลายเป็นรากไม่มีสายบน
 * 3. ค่าความกว้าง "ไม่จำกัด" (null) ถูกอ่านเป็น 0 → ไล่ทั้งสายล่างทุกครั้งที่สมัคร
 * 4. ช่องทางแอป/LINE OA/Google/Facebook ไม่ใช้กติกาล้นผังเหมือนหน้าเว็บ
 * 5. รหัสชวนจากลิงก์ก่อนหน้าค้างใน session แล้วไปติดคนถัดไปที่กดปุ่ม LINE
 * 6. ผังไบนารี: สองคนสมัครพร้อมกันแย่ง slot เดียว แล้ว retry วนเจอ slot เดิม → หลุดผัง
 */
class SignupPlacementTest extends TestCase
{
    use RefreshDatabase;

    private MlmPlan $plan;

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
    }

    private function makeMember(string $code, ?MlmMember $sponsor = null, array $userAttrs = []): MlmMember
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
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ]);
    }

    private function setMlm(string $key, ?string $value, string $type = 'integer'): void
    {
        MlmGlobalSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'group' => 'tree']);
        Cache::flush();
    }

    private function register(array $overrides = [])
    {
        return $this->withoutMiddleware(VerifyCloudfareTurnstile::class)->post('/register', array_merge([
            'name' => 'สมาชิกใหม่',
            'email' => 'new-'.Str::random(6).'@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ], $overrides));
    }

    public function test_web_signup_places_under_the_code_owner_in_both_columns(): void
    {
        $sponsor = $this->makeMember('MLMSPON0001');

        $this->register(['email' => 'a@example.com', 'referral_code' => 'MLMSPON0001'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $user = User::where('email', 'a@example.com')->firstOrFail();
        $member = MlmMember::where('user_id', $user->id)->firstOrFail();

        $this->assertSame($sponsor->id, (int) $member->original_sponsor_id);
        $this->assertSame($sponsor->id, (int) $member->unilevel_sponsor_id);
        $this->assertSame($sponsor->unilevel_level + 1, (int) $member->unilevel_level);
        $this->assertSame($sponsor->id, (int) $member->sponsor?->id, 'ผังบริหาร/ผังบริโภคไล่สายจาก sponsor()');
        $this->assertSame((int) $sponsor->user_id, (int) $user->fresh()->sponsor_id);
        $this->assertSame(1, (int) $sponsor->fresh()->total_direct_referrals);
        $this->assertNotNull($member->fresh()->binary_parent_id, 'ต้องถูกวางในผังไบนารีด้วย');
    }

    public function test_web_signup_accepts_the_legacy_user_referral_code(): void
    {
        $sponsor = $this->makeMember('MLMSPON0002', null, ['referral_code' => 'OLDCODE77']);

        $this->register(['email' => 'legacy@example.com', 'referral_code' => 'OLDCODE77'])
            ->assertSessionHasNoErrors();

        $member = MlmMember::where('user_id', User::where('email', 'legacy@example.com')->value('id'))->firstOrFail();
        $this->assertSame($sponsor->id, (int) $member->original_sponsor_id);
    }

    public function test_code_of_a_deleted_member_is_refused_and_no_account_is_created(): void
    {
        $gone = $this->makeMember('MLMGONE0001');
        $gone->delete(); // soft delete

        $this->register(['email' => 'orphan@example.com', 'referral_code' => 'MLMGONE0001'])
            ->assertSessionHasErrors('referral_code');

        $this->assertDatabaseMissing('users', ['email' => 'orphan@example.com']);
    }

    public function test_signup_without_a_code_uses_the_default_sponsor_setting(): void
    {
        $this->makeMember('ROOT0001', null, ['id' => 1]);
        $default = $this->makeMember('MLMDEF0001');
        Setting::set('default_sponsor_member_code', 'MLMDEF0001');

        $this->register(['email' => 'nocode@example.com'])->assertSessionHasNoErrors();

        $member = MlmMember::where('user_id', User::where('email', 'nocode@example.com')->value('id'))->firstOrFail();
        $this->assertSame($default->id, (int) $member->unilevel_sponsor_id);
        $this->assertSame($default->id, (int) $member->original_sponsor_id);
    }

    public function test_broken_default_sponsor_setting_falls_back_to_super_admin_not_a_root(): void
    {
        $root = $this->makeMember('ROOT0001', null, ['id' => 1]);
        Setting::set('default_sponsor_member_code', 'DOES-NOT-EXIST');

        $this->register(['email' => 'fallback@example.com'])->assertSessionHasNoErrors();

        $member = MlmMember::where('user_id', User::where('email', 'fallback@example.com')->value('id'))->firstOrFail();
        $this->assertSame($root->id, (int) $member->unilevel_sponsor_id, 'ต้องไม่กลายเป็นรากไม่มีสายบน');
    }

    public function test_member_creation_failure_rolls_back_the_user_too(): void
    {
        $this->makeMember('MLMSPON0003');
        MlmMember::creating(function () {
            throw new \RuntimeException('simulated failure');
        });

        $this->register(['email' => 'rollback@example.com', 'referral_code' => 'MLMSPON0003'])
            ->assertSessionHas('error');

        // เดิมเหลือ user ไม่มีสมาชิก → อีเมลถูกจอง สมัครใหม่ไม่ได้ และผู้แนะนำหาย
        $this->assertDatabaseMissing('users', ['email' => 'rollback@example.com']);
    }

    public function test_unlimited_width_stored_as_null_places_directly_under_the_sponsor(): void
    {
        $this->setMlm('unilevel_max_width', null);
        $sponsor = $this->makeMember('MLMSPON0004');
        $this->makeMember('MLMKID00041', $sponsor);
        $this->makeMember('MLMKID00042', $sponsor);

        $this->register(['email' => 'wide@example.com', 'referral_code' => 'MLMSPON0004'])->assertSessionHasNoErrors();

        $member = MlmMember::where('user_id', User::where('email', 'wide@example.com')->value('id'))->firstOrFail();
        $this->assertSame($sponsor->id, (int) $member->unilevel_sponsor_id);
    }

    public function test_width_limit_spills_over_the_same_way_on_web_and_app_signup(): void
    {
        $this->setMlm('unilevel_max_width', '2');
        $this->setMlm('unilevel_auto_spillover', '1', 'boolean');
        $sponsor = $this->makeMember('MLMSPON0005');
        $kid1 = $this->makeMember('MLMKID00051', $sponsor);
        $this->makeMember('MLMKID00052', $sponsor);

        // หน้าเว็บ
        $this->register(['email' => 'web-spill@example.com', 'referral_code' => 'MLMSPON0005'])->assertSessionHasNoErrors();
        $web = MlmMember::where('user_id', User::where('email', 'web-spill@example.com')->value('id'))->firstOrFail();

        // แอป / LINE / Google / Facebook (ReferralShareService::enroll → enrollUserUnderSponsor)
        $appUser = User::factory()->create();
        $app = app(ReferralShareService::class)->enroll($appUser, $sponsor->fresh());

        foreach ([$web, $app] as $placed) {
            $this->assertNotNull($placed);
            $this->assertSame($sponsor->id, (int) $placed->original_sponsor_id, 'ค่าแนะนำตรงยังเป็นของเจ้าของรหัส');
            $this->assertNotSame($sponsor->id, (int) $placed->unilevel_sponsor_id, 'ผู้แนะนำเต็ม 2 คนแล้ว ต้องล้นลงชั้นล่าง');
            $this->assertSame($sponsor->id, (int) MlmMember::find($placed->unilevel_sponsor_id)->unilevel_sponsor_id);
            $this->assertSame($sponsor->unilevel_level + 2, (int) $placed->unilevel_level);
        }
        $this->assertSame($kid1->id, (int) $web->unilevel_sponsor_id, 'เติมคนแรกในชั้นก่อน (BFS)');
    }

    public function test_app_signup_enrolls_without_a_default_plan_flag_and_records_the_sponsor(): void
    {
        $this->plan->forceFill(['is_default' => false])->save();
        $sponsor = $this->makeMember('MLMSPON0006');

        $appUser = User::factory()->create(['sponsor_id' => null]);
        $member = app(ReferralShareService::class)->enroll($appUser, $sponsor->fresh());

        $this->assertNotNull($member, 'แผนที่เปิดอยู่ใช้แทนแผน default ได้ เหมือนหน้าเว็บ');
        $this->assertSame($this->plan->id, (int) $member->mlm_plan_id);
        $this->assertSame($sponsor->id, (int) $member->original_sponsor_id);
        $this->assertSame($sponsor->user_id, (int) $appUser->fresh()->sponsor_id);
    }

    public function test_line_login_drops_a_stale_referral_code_from_an_earlier_link(): void
    {
        LineOaSetting::create([
            'login_channel_id' => '1650000000',
            'channel_secret' => 'secret',
            'redirect_uri' => 'https://example.test/auth/line/callback',
            'enable_line_messaging' => false,
            'require_line_registration' => false,
            'is_active' => true,
        ]);
        Cache::forget('line_oa_settings');

        $this->get('/auth/line?ref=MLMSPON0009')->assertRedirect();
        $this->assertSame('MLMSPON0009', session('line_login_referral'));

        // (2026-12-18) ภายใน PendingReferral::TTL_SECONDS ปุ่ม LINE เปล่าๆ ยังใช้รหัสเดิม — ผู้สมัครคนเดิมกดล็อกอินซ้ำ
        // (เคส prod: กดรอบสองแล้วผู้ชวนหาย) · เลยเวลาแล้วคนถัดไปบนเครื่องเดียวกันต้องไม่ได้รหัสของคนก่อน
        $this->get('/auth/line')->assertRedirect();
        $this->assertSame('MLMSPON0009', session('line_login_referral'));

        $this->travel(\App\Support\PendingReferral::TTL_SECONDS + 60)->seconds();
        $this->get('/auth/line')->assertRedirect();
        $this->assertNull(session('line_login_referral'));
    }

    public function test_binary_fallback_skips_a_slot_known_to_be_taken(): void
    {
        $sponsor = $this->makeMember('MLMSPON0006');
        $service = app(MlmBinaryService::class);

        $this->assertSame(['parent_id' => $sponsor->id, 'position' => 'left'], $service->findFallbackPosition($sponsor));

        // slot ซ้ายถูกอีกคน commit ไปแล้ว แต่ snapshot ของ transaction ยังเห็นว่าว่าง → ต้องไปขวา ไม่วนกลับซ้าย
        $this->assertSame(
            ['parent_id' => $sponsor->id, 'position' => 'right'],
            $service->findFallbackPosition($sponsor, [$sponsor->id.':left' => true])
        );
    }
}
