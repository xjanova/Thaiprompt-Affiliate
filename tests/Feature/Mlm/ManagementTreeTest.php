<?php

namespace Tests\Feature\Mlm;

use App\Http\Middleware\VerifyCloudfareTurnstile;
use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpSplitService;
use App\Services\ManagementTreeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 🧭 (2026-12-17) ผังผู้บริหาร — เฉพาะนักธุรกิจ แยกจากผังผู้บริโภค (PV)
 *
 * - ผู้ซื้อผู้บริโภค → ชั้น 1 = นักธุรกิจคนแรกบนสายผู้แนะนำจริง · ผู้บริโภคไม่นับชั้น
 * - สายที่ไม่มีนักธุรกิจเลย → ก้อนค่าบริหารสายงานเข้ากระเป๋ากลางทั้งหมด
 * - อัปเกรดเป็นนักธุรกิจ: มีรหัส / ไม่มีรหัส (→ ผู้แนะนำที่เป็นนักธุรกิจ → รากกลาง) / รหัสผิด / ผังวน
 * - แอดมินเปลี่ยนนักธุรกิจเป็นผู้บริโภค → ลูกย้ายไปใต้แม่เดิม
 * - สมัครเลือกนักธุรกิจ → ต่อใต้ผู้แนะนำจริง (ไม่ใช่ตำแหน่งที่ล้นผัง)
 */
class ManagementTreeTest extends TestCase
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

    /**
     * สร้างสมาชิก — $referrer = ผู้แนะนำจริง (ผังผู้บริโภค) · $mgmtParent = แม่ในผังผู้บริหาร (เฉพาะนักธุรกิจ)
     */
    private function member(string $code, ?MlmMember $referrer = null, string $type = MlmMember::TYPE_CONSUMER, ?MlmMember $mgmtParent = null, array $attrs = []): MlmMember
    {
        $user = User::factory()->create(['name' => 'ผู้ใช้ '.$code]);

        return MlmMember::create(array_merge([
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
        ], $attrs));
    }

    private function config(): array
    {
        return [
            'enabled' => true,
            'platform_percent' => 20.0,
            'ceo_percent' => 10.0,
            'ceo_user_id' => null,
            'keymen_percent' => 20.0,
            'keymen_user_ids' => [],
            'management_percent' => 50.0,
            'management_levels' => [['level' => 1, 'percentage' => 5.0], ['level' => 2, 'percentage' => 3.0]],
        ];
    }

    private function planFor(MlmMember $buyer): array
    {
        $order = (new Order)->forceFill(['id' => 999301, 'user_id' => $buyer->user_id]);

        return app(GpSplitService::class)->plan($order, 100.0, $this->config());
    }

    private function mgmtRows(array $rows): array
    {
        return array_values(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_MANAGEMENT));
    }

    private function cents(array $rows): int
    {
        return (int) round(array_sum(array_column($rows, 'amount')) * 100);
    }

    // =====================================================================
    // ไล่สายของออเดอร์
    // =====================================================================

    public function test_consumer_buyer_with_consumer_referrer_pays_the_first_business_above_as_level_one(): void
    {
        $b2 = $this->member('MGB2', null, MlmMember::TYPE_BUSINESS);
        $b1 = $this->member('MGB1', $b2, MlmMember::TYPE_BUSINESS, $b2);
        $c = $this->member('MGC1', $b1);              // ผู้แนะนำของผู้ซื้อเป็นผู้บริโภค
        $buyer = $this->member('MGBUY', $c);

        $this->assertSame($b1->id, (app(ManagementTreeService::class)->uplineChain($buyer, 1)[1] ?? null)?->id);

        $rows = $this->planFor($buyer);
        $mgmt = $this->mgmtRows($rows);

        $this->assertCount(2, $mgmt);
        $this->assertSame($b1->id, $mgmt[0]['mlm_member_id'], 'ชั้น 1 = นักธุรกิจคนแรกเหนือผู้ซื้อ ไม่ใช่ผู้แนะนำที่เป็นผู้บริโภค');
        $this->assertSame($b2->id, $mgmt[1]['mlm_member_id']);
        $this->assertNotContains($c->id, array_column($mgmt, 'mlm_member_id'));
        $this->assertSame(10000, $this->cents($rows));
    }

    public function test_consumer_only_chain_sends_the_whole_management_pot_to_central(): void
    {
        $c2 = $this->member('MGCC2');
        $c1 = $this->member('MGCC1', $c2);
        $buyer = $this->member('MGCBUY', $c1);

        $rows = $this->planFor($buyer);

        $this->assertSame([], $this->mgmtRows($rows));
        $central = array_values(array_filter($rows, fn ($r) => $r['role'] === GpSplitPayout::ROLE_CENTRAL));
        // ก้อนผังบริหาร 50 + CEO 10 + คีย์แมน 20 (ไม่ได้ตั้ง) = 80
        $this->assertSame(8000, $this->cents($central));
        $this->assertSame(10000, $this->cents($rows));
    }

    public function test_business_levels_skip_consumers_in_between(): void
    {
        $top = $this->member('MGTOP', null, MlmMember::TYPE_BUSINESS);
        $consumer = $this->member('MGMID', $top);
        // นักธุรกิจที่ผู้แนะนำเป็นผู้บริโภค → ต่อใต้นักธุรกิจคนแรกด้านบน (top)
        $x = app(ManagementTreeService::class)->linkAsBusiness($this->member('MGX', $consumer));
        $this->assertSame($top->id, (int) $x->management_sponsor_id);

        $buyer = app(ManagementTreeService::class)->linkAsBusiness($this->member('MGXBUY', $x));
        $this->assertSame($x->id, (int) $buyer->management_sponsor_id);

        $chain = app(ManagementTreeService::class)->uplineChain($buyer);
        $this->assertSame([1 => $x->id, 2 => $top->id], array_map(fn ($m) => $m->id, $chain));

        $mgmt = $this->mgmtRows($this->planFor($buyer));
        $this->assertSame([$x->id, $top->id], array_column($mgmt, 'mlm_member_id'));
    }

    public function test_inactive_business_still_occupies_its_level_and_its_share_goes_to_central(): void
    {
        $b2 = $this->member('MGI2', null, MlmMember::TYPE_BUSINESS);
        $b1 = $this->member('MGI1', $b2, MlmMember::TYPE_BUSINESS, $b2, ['status' => 'inactive']);
        $buyer = $this->member('MGIBUY', $b1);

        $mgmt = $this->mgmtRows($this->planFor($buyer));

        $this->assertCount(1, $mgmt);
        $this->assertSame(2, $mgmt[0]['level'], 'คนที่ไม่ active ยังนับชั้น ไม่เลื่อนคนถัดไปขึ้นมา');
        $this->assertSame($b2->id, $mgmt[0]['mlm_member_id']);
    }

    // =====================================================================
    // อัปเกรดเป็นนักธุรกิจ
    // =====================================================================

    public function test_upgrade_with_a_business_code_links_under_that_member(): void
    {
        $sponsor = $this->member('MGUPS', null, MlmMember::TYPE_BUSINESS);
        $me = $this->member('MGUPME');

        $result = app(ManagementTreeService::class)->upgradeToBusiness($me->user, 'MGUPS');

        $this->assertSame('upgraded', $result['status']);
        $me->refresh();
        $this->assertTrue($me->isBusiness());
        $this->assertSame($sponsor->id, (int) $me->management_sponsor_id);
        $this->assertNotNull($me->business_since);

        // กดซ้ำ = ไม่ทำอะไร
        $again = app(ManagementTreeService::class)->upgradeToBusiness($me->user, null);
        $this->assertSame('already_business', $again['status']);
        $this->assertSame($sponsor->id, (int) $me->fresh()->management_sponsor_id);
    }

    public function test_upgrade_without_a_code_links_under_the_business_referrer(): void
    {
        $root = $this->member('MGROOT', null, MlmMember::TYPE_BUSINESS);
        Setting::set(ManagementTreeService::KEY_ROOT_MEMBER_ID, (string) $root->id, 'string', 'gp_split');
        // 🧭 (เจ้าของสั่ง 2026-12-20) ผู้แนะนำจริงเป็นนักธุรกิจ อัปเกรดเองไม่กรอกรหัส → ต่อใต้ผู้แนะนำ (เหมือนเลือกตอนสมัคร)
        //    เดิมไปรากกลาง คนชวนเลยไม่ได้ค่าบริหารจากคนที่อัปเกรดทีหลัง
        $referrer = $this->member('MGREF', null, MlmMember::TYPE_BUSINESS);
        $consumerBetween = $this->member('MGREFC', $referrer);
        $me = $this->member('MGNOCODE', $consumerBetween);

        app(ManagementTreeService::class)->upgradeToBusiness($me->user, '');

        // ผ่านผู้บริโภคที่คั่นกลางขึ้นไปหานักธุรกิจคนแรก
        $this->assertSame($referrer->id, (int) $me->fresh()->management_sponsor_id);
    }

    public function test_upgrade_without_a_code_and_no_business_referrer_links_under_the_central_root(): void
    {
        $root = $this->member('MGROOT2', null, MlmMember::TYPE_BUSINESS);
        Setting::set(ManagementTreeService::KEY_ROOT_MEMBER_ID, (string) $root->id, 'string', 'gp_split');
        $consumerReferrer = $this->member('MGREF2');
        $me = $this->member('MGNOCODE2', $consumerReferrer);

        app(ManagementTreeService::class)->upgradeToBusiness($me->user, null);

        $this->assertSame($root->id, (int) $me->fresh()->management_sponsor_id);
    }

    public function test_upgrade_without_a_code_and_no_root_goes_to_the_top(): void
    {
        $me = $this->member('MGTOPME');

        app(ManagementTreeService::class)->upgradeToBusiness($me->user, null);

        $me->refresh();
        $this->assertTrue($me->isBusiness());
        $this->assertNull($me->management_sponsor_id);
    }

    public function test_upgrade_refuses_unknown_consumer_own_and_inactive_codes(): void
    {
        $consumer = $this->member('MGCONS');
        $inactive = $this->member('MGINACT', null, MlmMember::TYPE_BUSINESS, null, ['status' => 'suspended']);
        $me = $this->member('MGBADME');
        $tree = app(ManagementTreeService::class);

        foreach (['NOPE-CODE', $consumer->member_code, $me->member_code, $inactive->member_code] as $code) {
            try {
                $tree->upgradeToBusiness($me->user, $code);
                $this->fail('รหัส '.$code.' ต้องใช้ไม่ได้');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('referral_code', $e->errors());
                $this->assertMatchesRegularExpression('/\p{Thai}/u', $e->errors()['referral_code'][0], 'ข้อความต้องเป็นภาษาไทย');
            }
        }

        $this->assertFalse($me->fresh()->isBusiness(), 'รหัสใช้ไม่ได้ → ยังเป็นผู้บริโภค');
    }

    public function test_upgrade_refuses_a_code_from_below_in_the_management_tree(): void
    {
        $me = $this->member('MGCYC');
        // ข้อมูลเก่า: มีนักธุรกิจชี้แม่มาที่ผู้บริโภคคนนี้ → ใช้รหัสของคนที่อยู่ใต้ไม่ได้ (ผังจะวน)
        $below = $this->member('MGBELOW', $me, MlmMember::TYPE_BUSINESS, $me);
        $deeper = $this->member('MGDEEP', $below, MlmMember::TYPE_BUSINESS, $below);

        foreach ([$below, $deeper] as $candidate) {
            try {
                app(ManagementTreeService::class)->upgradeToBusiness($me->user, $candidate->member_code);
                $this->fail('ต้องกันผังวน');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('referral_code', $e->errors());
            }
        }
        $this->assertFalse($me->fresh()->isBusiness());
    }

    public function test_web_upgrade_route_and_mobile_api(): void
    {
        $sponsor = $this->member('MGWEB', null, MlmMember::TYPE_BUSINESS);
        $me = $this->member('MGWEBME');

        $this->actingAs($me->user)
            ->post(route('user.mlm.management.upgrade'), ['referral_code' => 'MGWEB'])
            ->assertRedirect(route('user.mlm.management'))
            ->assertSessionHas('success');
        $this->assertSame($sponsor->id, (int) $me->fresh()->management_sponsor_id);

        $this->actingAs($me->user)->get(route('user.mlm.management'))->assertOk();

        // แอป: อัปเกรดซ้ำ = ไม่ทำอะไร · ดูสรุป
        $other = $this->member('MGAPPME');
        $this->actingAs($other->user, 'sanctum')
            ->postJson('/api/v1/mobile/mlm/management/upgrade', ['referral_code' => 'NOPE'])
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->actingAs($other->user, 'sanctum')
            ->postJson('/api/v1/mobile/mlm/management/upgrade', ['referral_code' => 'MGWEB'])
            ->assertOk()->assertJsonPath('status', 'upgraded')->assertJsonPath('data.is_business', true);
        $this->actingAs($sponsor->user, 'sanctum')
            ->getJson('/api/v1/mobile/mlm/management?level=1')
            ->assertOk()
            ->assertJsonPath('data.levels.1', 2)
            ->assertJsonPath('data.total_downline', 2)
            ->assertJsonPath('data.level_members.total', 2)
            ->assertJsonMissingPath('data.level_members.data.0.email');
    }

    // =====================================================================
    // แอดมิน
    // =====================================================================

    public function test_admin_business_to_consumer_repoints_children_to_the_parent(): void
    {
        $a = $this->member('MGA', null, MlmMember::TYPE_BUSINESS);
        $b = $this->member('MGB', $a, MlmMember::TYPE_BUSINESS, $a);
        $c = $this->member('MGC', $b, MlmMember::TYPE_BUSINESS, $b);
        $d = $this->member('MGD', $b, MlmMember::TYPE_BUSINESS, $b);

        app(ManagementTreeService::class)->setType($b, MlmMember::TYPE_CONSUMER);

        $b->refresh();
        $this->assertFalse($b->isBusiness());
        $this->assertNull($b->management_sponsor_id);
        $this->assertSame($a->id, (int) $c->fresh()->management_sponsor_id);
        $this->assertSame($a->id, (int) $d->fresh()->management_sponsor_id);
        // ผังผู้บริโภคไม่เปลี่ยน
        $this->assertSame($b->id, (int) $c->fresh()->unilevel_sponsor_id);

        // ซื้อของจาก c → ชั้น 1 = a (b ถูกถอดออกแล้ว)
        $this->assertSame($a->id, (app(ManagementTreeService::class)->uplineChain($c->fresh(), 1)[1] ?? null)?->id);
    }

    public function test_admin_cannot_set_a_parent_from_below(): void
    {
        $a = $this->member('MGPA', null, MlmMember::TYPE_BUSINESS);
        $b = $this->member('MGPB', $a, MlmMember::TYPE_BUSINESS, $a);

        $this->expectException(ValidationException::class);
        app(ManagementTreeService::class)->setType($a, MlmMember::TYPE_BUSINESS, $b);
    }

    public function test_level_members_expose_only_public_fields(): void
    {
        $a = $this->member('MGLA', null, MlmMember::TYPE_BUSINESS);
        $this->member('MGLB', $a, MlmMember::TYPE_BUSINESS, $a);
        $this->member('MGLC', $a); // ผู้บริโภคไม่อยู่ในผังผู้บริหาร

        $page = app(ManagementTreeService::class)->levelMembers($a, 1, 1);

        $this->assertSame(1, $page['total']);
        $this->assertSame(['name', 'member_code', 'business_since', 'status'], array_keys($page['data'][0]));
        $this->assertSame('MGLB', $page['data'][0]['member_code']);

        $summary = app(ManagementTreeService::class)->summaryFor($a);
        $this->assertSame(1, $summary['levels'][1]);
        $this->assertSame(0, $summary['levels'][2]);
        $this->assertCount(20, $summary['levels']);
        $this->assertSame(1, $summary['total_downline']);
    }

    // =====================================================================
    // สมัคร
    // =====================================================================

    public function test_web_signup_as_business_links_under_the_true_referrer_not_the_spillover_parent(): void
    {
        \App\Models\MlmGlobalSetting::updateOrCreate(['key' => 'unilevel_max_width'], ['value' => '1', 'type' => 'integer', 'group' => 'tree']);
        \App\Models\MlmGlobalSetting::updateOrCreate(['key' => 'unilevel_auto_spillover'], ['value' => '1', 'type' => 'boolean', 'group' => 'tree']);
        Cache::flush();
        $referrer = $this->member('MGSIGN', null, MlmMember::TYPE_BUSINESS);
        $this->member('MGSIGNKID', $referrer); // ช่องตรงเต็ม → สมาชิกใหม่ล้นลงไปใต้คนนี้

        $this->withoutMiddleware(VerifyCloudfareTurnstile::class)->post('/register', [
            'name' => 'นักธุรกิจใหม่',
            'email' => 'biz@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'referral_code' => 'MGSIGN',
            'member_type' => 'business',
        ])->assertSessionHasNoErrors();

        $member = MlmMember::where('user_id', User::where('email', 'biz@example.com')->value('id'))->firstOrFail();
        $this->assertTrue($member->isBusiness());
        $this->assertSame($referrer->id, (int) $member->management_sponsor_id, 'ต่อใต้เจ้าของรหัส ไม่ใช่ตำแหน่งที่ล้นผัง');
        $this->assertNotSame($referrer->id, (int) $member->unilevel_sponsor_id);
    }

    public function test_signup_defaults_to_consumer_and_rejects_unknown_types(): void
    {
        $referrer = $this->member('MGDEF', null, MlmMember::TYPE_BUSINESS);

        $this->withoutMiddleware(VerifyCloudfareTurnstile::class)->post('/register', [
            'name' => 'ผู้บริโภค', 'email' => 'cons@example.com',
            'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd',
            'referral_code' => 'MGDEF',
        ])->assertSessionHasNoErrors();
        $this->assertFalse(MlmMember::where('user_id', User::where('email', 'cons@example.com')->value('id'))->firstOrFail()->isBusiness());
        auth()->logout(); // สมัครเสร็จระบบล็อกอินให้ → ออกก่อนสมัครคนถัดไป

        $this->withoutMiddleware(VerifyCloudfareTurnstile::class)->post('/register', [
            'name' => 'ผิด', 'email' => 'bad@example.com',
            'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd',
            'member_type' => 'vip',
        ])->assertSessionHasErrors('member_type');

        // แอป: ส่ง business → ต่อใต้ผู้แนะนำจริง
        $this->postJson('/api/v1/register', [
            'name' => 'นักธุรกิจแอป',
            'email' => 'biz-app@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'referral_code' => 'MGDEF',
            'member_type' => 'business',
        ])->assertStatus(201);
        $app = MlmMember::where('user_id', User::where('email', 'biz-app@example.com')->value('id'))->firstOrFail();
        $this->assertTrue($app->isBusiness());
        $this->assertSame($referrer->id, (int) $app->management_sponsor_id);
    }

    /** (2026-12-23) เลือกนักธุรกิจตอนสมัคร กับอัปเกรดทีหลัง ต้องได้แม่คนเดียวกัน — ข้ามคนที่ไม่ active / บัญชีปิด แล้วไล่ขึ้นต่อ */
    public function test_signup_and_later_upgrade_skip_unusable_businesses_and_get_the_same_parent(): void
    {
        $root = $this->member('MGROOT9', null, MlmMember::TYPE_BUSINESS);
        Setting::set(ManagementTreeService::KEY_ROOT_MEMBER_ID, (string) $root->id, 'string', 'gp_split');
        $active = $this->member('MGACT9', null, MlmMember::TYPE_BUSINESS, $root);
        $blocked = $this->member('MGBLK9', $active, MlmMember::TYPE_BUSINESS, $active);
        $blocked->user->forceFill(['blocked_at' => now()])->save();
        $inactive = $this->member('MGINA9', $blocked, MlmMember::TYPE_BUSINESS, $active, ['status' => 'inactive']);

        $tree = app(ManagementTreeService::class);
        $atSignup = $tree->applySignupChoice($this->member('MGNEW91', $inactive), 'business');
        $later = $this->member('MGNEW92', $inactive);
        $this->assertSame('MGACT9', $tree->suggestedSponsorCode($later), 'รหัสที่ฟอร์มเติมให้ต้องตรงกับแม่ที่ได้จริง');
        $tree->upgradeToBusiness($later->user, null);

        $this->assertSame($active->id, (int) $atSignup->management_sponsor_id);
        $this->assertSame($active->id, (int) $later->fresh()->management_sponsor_id);
    }

    public function test_signup_as_business_falls_back_to_the_root_when_nobody_above_is_usable(): void
    {
        $root = $this->member('MGROOT8', null, MlmMember::TYPE_BUSINESS);
        Setting::set(ManagementTreeService::KEY_ROOT_MEMBER_ID, (string) $root->id, 'string', 'gp_split');
        $inactive = $this->member('MGINA8', null, MlmMember::TYPE_BUSINESS, null, ['status' => 'inactive']);

        $new = app(ManagementTreeService::class)->applySignupChoice($this->member('MGNEW81', $inactive), 'business');

        $this->assertSame($root->id, (int) $new->management_sponsor_id);
    }

    public function test_business_signup_with_no_business_upline_goes_under_the_root(): void
    {
        $root = $this->member('MGR00T', null, MlmMember::TYPE_BUSINESS);
        Setting::set(ManagementTreeService::KEY_ROOT_MEMBER_ID, (string) $root->id, 'string', 'gp_split');
        $consumerRef = $this->member('MGCREF');

        $new = app(ManagementTreeService::class)->applySignupChoice($this->member('MGNEWB', $consumerRef), 'business');

        $this->assertTrue($new->isBusiness());
        $this->assertSame($root->id, (int) $new->management_sponsor_id);
    }
}
