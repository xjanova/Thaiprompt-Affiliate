<?php

namespace Tests\Feature\Mlm;

use App\Models\AccountingActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneClaimPeriod;
use App\Models\ZoneManagerProfile;
use App\Services\GpSplitService;
use App\Services\OrderZoneService;
use App\Services\SettingAuditService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\Concerns\SplitsGpByZone;
use Tests\TestCase;

/**
 * 🗺️ (2026-12-23) ใครจองเขตได้ และแอดมินจัดการเขตที่คนยังไม่ได้รับอนุมัติถืออยู่
 *
 * - "อนุมัติแล้ว" = คีย์แมน GP หรือผู้จัดการเขต ใช้คำเดียวกันทุกจุด
 * - ไม่ยึดเขตของใครอัตโนมัติตอนเปิดให้ทุกคนจอง — แอดมินย้าย/ปล่อยเอง
 */
class ZoneClaimApprovalTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase, SplitsGpByZone;

    private const SARAPHI = '5019';

    private const HANGDONG = '5015';

    private const MAERIM = '5007';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpZoneSplit();
        // ชุดนี้ไม่ได้ทดสอบเกณฑ์คุณสมบัติผู้จัดการเขต
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map');
    }

    private function openToAll(bool $open): void
    {
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, $open ? '1' : '0', 'boolean', 'zone_map');
    }

    private function withProfile(?User $user = null): User
    {
        $user ??= User::factory()->create(['role' => 'user']);
        ZoneManagerProfile::create(['user_id' => $user->id, 'display_name' => 'ผู้ดูแล '.$user->id, 'color' => '#A855F7']);

        return $user;
    }

    private function holderOf(string $code): ?int
    {
        return ZoneClaim::where('amp_code', $code)->value('user_id');
    }

    /** ส่งฟอร์มย้าย/ปล่อยเขตจากหน้าแบ่ง GP */
    private function submit(User $admin, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($admin)->post(route('admin.pricing.gp-split.zones'), $data);
    }

    // ===== คีย์แมน GP = อนุมัติแล้ว =====

    public function test_a_gp_keyman_can_claim_keep_and_release_an_area_while_the_map_is_closed(): void
    {
        $keyman = $this->withProfile();
        $manager = $this->withProfile();
        $stranger = $this->withProfile();
        $this->approveKeymen([$keyman->id]);
        $this->approveManagers([$manager->id]);
        $this->openToAll(false);

        $zones = fn () => new ZoneMapService;
        $this->assertTrue($zones()->canManage($keyman));
        $this->assertFalse($zones()->canManage($stranger));
        $this->assertFalse($zones()->isKeyman($keyman), 'หนังสือแต่งตั้งยังออกให้เฉพาะรายชื่อผู้จัดการเขต');

        $this->actingAs($keyman)->postJson(route('user.zone-map.claim'), ['codes' => [self::SARAPHI]])->assertOk()->assertJson(['claimed' => [self::SARAPHI]]);
        $this->assertSame([self::SARAPHI => $keyman->id], $zones()->mapPayload($stranger)['claims'], 'เขตของคีย์แมนแสดงบนแผนที่');

        // ผู้จัดการเขตจองทับไม่ได้ — คีย์แมนไม่ใช่การจองค้าง
        $this->assertSame([self::SARAPHI], $zones()->claim($manager, [self::SARAPHI])['taken']);
        $this->assertSame($keyman->id, $this->holderOf(self::SARAPHI));

        $this->actingAs($keyman)->deleteJson(route('user.zone-map.release'), ['codes' => [self::SARAPHI]])->assertOk();
        $this->assertNull($this->holderOf(self::SARAPHI));
        $this->actingAs($stranger)->postJson(route('user.zone-map.claim'), ['codes' => [self::SARAPHI]])->assertForbidden()->assertJson(['not_keyman' => true]);
    }

    public function test_a_stale_claim_of_someone_no_longer_approved_can_be_taken_only_while_closed(): void
    {
        $manager = $this->withProfile();
        $old = $this->withProfile();
        $this->approveManagers([$manager->id]);
        $this->claimZone($old, self::SARAPHI);

        $this->openToAll(true);
        $this->assertSame([self::SARAPHI], (new ZoneMapService)->claim($manager, [self::SARAPHI])['taken'], 'เปิดให้ทุกคน = ไม่ยึดของใคร');

        $this->openToAll(false);
        $this->assertSame([self::SARAPHI], (new ZoneMapService)->claim($manager, [self::SARAPHI])['claimed']);
        $this->assertSame($manager->id, $this->holderOf(self::SARAPHI));
    }

    // ===== เวลาดูแลเขตเริ่มนับจากวันที่ได้รับอนุมัติ (เจ้าของสั่ง 2026-12-23) =====

    /** บันทึกรายชื่อคีย์แมน/ผู้จัดการเขตผ่านหน้าแอดมินจริง */
    private function saveLists(User $admin, array $keymen, array $managers = []): void
    {
        $this->actingAs($admin)->post(route('admin.pricing.gp-split.update'), [
            'enabled' => '1', 'platform_percent' => '20', 'ceo_percent' => '10', 'keymen_percent' => '20', 'management_percent' => '50',
            'keymen_user_ids' => implode(',', $keymen), 'zone_manager_user_ids' => implode(',', $managers),
            'levels' => array_column(GpSplitService::defaultLevels(), 'percentage'),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_orders_before_the_approval_day_never_reach_someone_who_only_booked_the_area(): void
    {
        $person = $this->withProfile();
        $admin = $this->admin();
        $store = $this->store();
        $this->openToAll(true);

        $this->travelTo(now()->subDays(60));
        $this->assertSame([self::SARAPHI], (new ZoneMapService)->claim($person, [self::SARAPHI])['claimed']);
        $this->travelBack();

        // จองไว้ 60 วันก่อน สั่งซื้อ 31 วันก่อน เพิ่งได้รับอนุมัติวันนี้ → ไม่ได้
        $early = $this->paidOrder($store, 100.0, now()->subDays(31));
        $this->saveLists($admin, [$person->id]);
        $got = $this->split($early);
        $this->assertSame([], $got['keyman']);
        $this->assertStringContainsString('ไม่มีผู้ดูแลเขตตอนสั่งซื้อ', $got['note']);
        $this->assertSame($person->id, $this->holderOf(self::SARAPHI), 'เขตที่จองไว้ยังเป็นของคนเดิม');

        // ออเดอร์หลังอนุมัติ → ได้
        $this->travel(1)->hours();
        $approvedOrder = $this->paidOrder($store, 100.0, now());

        // บันทึกหน้าเดิมซ้ำ / ย้ายจากคีย์แมนไปเป็นผู้จัดการเขต = ยังได้รับอนุมัติต่อเนื่อง ไม่เริ่มนับใหม่
        $this->travel(1)->hours();
        $this->saveLists($admin, [], [$person->id]);
        $this->assertSame(1, ZoneClaimPeriod::where('user_id', $person->id)->count());

        // ถูกถอด → ออเดอร์ช่วงนั้นไม่นับ แม้ได้รับอนุมัติกลับมาก่อนแบ่งเงิน · ออเดอร์ช่วงที่เคยอนุมัติยังได้
        $this->travel(1)->hours();
        $this->saveLists($admin, []);
        $this->travel(1)->hours();
        $removedOrder = $this->paidOrder($store, 100.0, now());
        $this->travel(1)->hours();
        $this->saveLists($admin, [$person->id]);

        $this->assertSame([$person->id => 20.0], $this->split($approvedOrder)['keyman']);
        $this->assertSame([], $this->split($removedOrder)['keyman']);
        $this->assertSame(20.0, $this->balance($person));
    }

    // ===== ซูเปอร์แอดมินจอง/ยกเลิกแทนสมาชิกจากหน้าแผนที่ =====

    public function test_an_area_cancelled_by_a_super_admin_stops_paying_from_that_moment(): void
    {
        Queue::fake(); // ไม่ยิงแจ้งเตือนจริง
        $person = User::factory()->create();
        $this->approveKeymen([$person->id]);
        $admin = $this->admin();
        $store = $this->store();

        $this->travelTo(now()->subDays(60));
        $this->assertSame([self::SARAPHI], (new ZoneMapService)->claimFor($admin, $person, [self::SARAPHI])['claimed']);
        $this->travelBack();
        $before = $this->paidOrder($store, 100.0, now()->subDays(31));

        $this->assertSame([self::SARAPHI], (new ZoneMapService)->releaseByAdmin($admin, [self::SARAPHI => $person->id])['released']);
        $this->assertNotNull(ZoneClaimPeriod::where('user_id', $person->id)->sole()->ended_at);

        $this->travel(1)->hours();
        $after = $this->paidOrder($store, 100.0, now());

        $this->assertSame([$person->id => 20.0], $this->split($before)['keyman'], 'ออเดอร์ตอนที่ยังดูแลเขตอยู่ยังเป็นของคนเดิม');
        $this->assertSame([], $this->split($after)['keyman'], 'ออเดอร์หลังถูกยกเลิกเขตต้องไม่ได้');
    }

    // ===== แอดมินย้าย/ปล่อยเขต =====

    public function test_admin_hands_the_areas_of_an_unapproved_holder_to_an_approved_person(): void
    {
        $squatter = $this->withProfile();
        $manager = User::factory()->create();
        $this->approveManagers([$manager->id]);
        $this->openToAll(true);
        $this->claimZone($squatter, self::SARAPHI);
        $this->claimZone($squatter, self::HANGDONG);
        $this->claimZone($squatter, self::MAERIM);
        $before = $this->paidOrder($this->store());

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.pricing.gp-split'))->assertOk()
            ->assertSee('id="zone-claims"', false)
            ->assertSee('ถืออยู่ 3 อำเภอ')
            ->assertSee('name="codes[]" value="'.self::SARAPHI.'"', false)
            ->assertSee('data-confirm-title="ย้ายเขต"', false)
            ->assertSee('data-confirm-title="ปล่อยเขต"', false);

        $form = ['mode' => 'transfer', 'from_user_id' => $squatter->id, 'to_user_id' => $manager->id, 'codes' => [self::SARAPHI, self::HANGDONG]];
        $this->submit($admin, $form)->assertRedirect(route('admin.pricing.gp-split').'#zone-claims')->assertSessionHas('success');

        $this->assertSame($manager->id, $this->holderOf(self::SARAPHI));
        $this->assertSame($manager->id, $this->holderOf(self::HANGDONG));
        $this->assertSame($squatter->id, $this->holderOf(self::MAERIM), 'อำเภอที่ไม่ได้เลือกไม่ถูกแตะ');
        $this->assertDatabaseHas('zone_manager_profiles', ['user_id' => $manager->id]);

        // ช่วงเดิมปิด ช่วงใหม่เปิด ณ เวลาเดียวกัน
        $old = ZoneClaimPeriod::where('amp_code', self::SARAPHI)->where('user_id', $squatter->id)->sole();
        $new = ZoneClaimPeriod::where('amp_code', self::SARAPHI)->where('user_id', $manager->id)->sole();
        $this->assertNull($new->ended_at);
        $this->assertTrue($old->ended_at->equalTo($new->started_at));

        // ออเดอร์ก่อนย้ายไม่ย้อนมาเป็นของคนใหม่ · ออเดอร์หลังย้ายเป็นของคนใหม่
        $zones = app(OrderZoneService::class);
        $this->assertNull($zones->forOrder($before, [])['user_id']);
        $this->assertSame([], $this->split($before)['keyman']);
        $this->travel(1)->minutes();
        $this->assertSame([$manager->id => 20.0], $this->split($this->paidOrder($this->store(), 100.0, now()))['keyman']);
        $this->travelBack();

        $log = AccountingActivityLog::where('action', SettingAuditService::ACTION_ZONES_MOVED)->sole();
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertSame($squatter->id, (int) $log->loggable_id);
        $this->assertSame($manager->id, (int) $log->new_values['user_id']);
        $this->assertEqualsCanonicalizing([self::SARAPHI, self::HANGDONG], $log->new_values['amp_codes']);

        // กดซ้ำ (ดับเบิลคลิก / แอดมินอีกคนเปิดหน้าเดิมค้างไว้) → ไม่มีอะไรเปลี่ยน ไม่มีประวัติซ้ำ
        $this->submit($admin, $form)->assertSessionHas('info');
        $this->assertSame(1, AccountingActivityLog::where('action', SettingAuditService::ACTION_ZONES_MOVED)->count());
        $this->assertSame(2, ZoneClaimPeriod::where('user_id', $manager->id)->count());
        $this->assertSame(1, ZoneClaimPeriod::where('user_id', $squatter->id)->where('amp_code', self::SARAPHI)->count());
    }

    public function test_admin_releases_the_areas_and_the_card_disappears(): void
    {
        $squatter = $this->withProfile();
        $this->openToAll(true);
        $this->claimZone($squatter, self::SARAPHI);
        $admin = $this->admin();

        $this->submit($admin, ['mode' => 'release', 'from_user_id' => $squatter->id, 'codes' => [self::SARAPHI, self::HANGDONG]])
            ->assertSessionHas('success', fn ($text) => str_contains($text, 'ปล่อย 1 อำเภอแล้ว') && str_contains($text, 'อีก 1 อำเภอ'));

        $this->assertNull($this->holderOf(self::SARAPHI));
        $this->assertNotNull(ZoneClaimPeriod::where('user_id', $squatter->id)->sole()->ended_at);
        $this->assertSame([self::SARAPHI], AccountingActivityLog::where('action', SettingAuditService::ACTION_ZONES_RELEASED)->sole()->old_values['amp_codes']);
        $this->actingAs($admin)->get(route('admin.pricing.gp-split'))->assertOk()->assertDontSee('id="zone-claims"', false);
    }

    public function test_wrong_people_and_wrong_input_change_nothing(): void
    {
        $squatter = $this->withProfile();
        $manager = $this->withProfile();
        $keyman = $this->withProfile();
        $blocked = $this->withProfile();
        $blocked->forceFill(['blocked_at' => now()])->save();
        $this->approveManagers([$manager->id, $blocked->id]);
        $this->approveKeymen([$keyman->id]);
        $this->openToAll(true);
        $this->claimZone($squatter, self::SARAPHI);
        $this->claimZone($keyman, self::HANGDONG);

        $admin = $this->admin();
        $base = ['mode' => 'transfer', 'from_user_id' => $squatter->id, 'to_user_id' => $manager->id, 'codes' => [self::SARAPHI]];

        foreach ([
            'คนรับยังไม่ได้รับอนุมัติ' => ['to_user_id' => $squatter->id],
            'คนรับถูกระงับ' => ['to_user_id' => $blocked->id],
            'คนรับไม่มีจริง' => ['to_user_id' => 99999999],
            'ไม่เลือกคนรับ' => ['to_user_id' => ''],
            'ไม่เลือกอำเภอ' => ['codes' => []],
            'รหัสอำเภอผิดรูปแบบ' => ['codes' => ['50 OR 1=1']],
            'โหมดไม่รู้จัก' => ['mode' => 'delete'],
            // เขตของคีย์แมนที่อนุมัติแล้ว แอดมินแตะจากการ์ดนี้ไม่ได้
            'คนเดิมอนุมัติแล้ว' => ['from_user_id' => $keyman->id, 'codes' => [self::HANGDONG]],
        ] as $case => $bad) {
            $res = $this->submit($admin, $bad + $base)->assertRedirect();
            $this->assertMatchesRegularExpression('/^[^a-z]*$/u', (string) session('error'), $case.': ข้อความต้องเป็นภาษาไทย');
            $res->assertSessionHas('error');
        }

        // อำเภอของคนอื่นที่แนบมาไม่ถูกย้าย
        $this->submit($admin, ['codes' => [self::HANGDONG]] + $base)->assertSessionHas('info');

        // ไม่ใช่แอดมิน (รวมถึงผู้จัดการเขตที่ได้ประโยชน์เอง) ทำไม่ได้
        $res = $this->submit($manager, $base);
        $this->assertContains($res->getStatusCode(), [302, 403]);
        $this->app['auth']->forgetGuards();
        $this->assertContains($this->post(route('admin.pricing.gp-split.zones'), $base)->getStatusCode(), [302, 401, 403, 419]);

        $this->assertSame($squatter->id, $this->holderOf(self::SARAPHI));
        $this->assertSame($keyman->id, $this->holderOf(self::HANGDONG));
        $this->assertSame(0, AccountingActivityLog::whereIn('action', [SettingAuditService::ACTION_ZONES_MOVED, SettingAuditService::ACTION_ZONES_RELEASED])->count());
        $this->assertSame(0, ZoneClaimPeriod::whereNotNull('ended_at')->count());
    }

    public function test_the_card_and_the_payout_share_one_meaning_of_approved(): void
    {
        $keyman = $this->withProfile();
        $manager = $this->withProfile();
        $member = $this->withProfile();
        $this->claimZone($keyman, self::SARAPHI);
        $this->claimZone($manager, self::HANGDONG);
        $this->claimZone($member, self::MAERIM);
        $this->approveKeymen([$keyman->id]);
        $this->approveManagers([$manager->id]);

        $zones = new ZoneMapService;
        $this->assertEqualsCanonicalizing([$keyman->id, $manager->id], $zones->approvedIds());
        $this->assertSame([$member->id], array_column($zones->unapprovedHoldings(), 'user_id'));

        $orders = app(OrderZoneService::class);
        $gpKeymen = app(GpSplitService::class)->config()['keymen_user_ids'];
        $this->assertSame($keyman->id, $orders->forOrder($this->paidOrder($this->store()), $gpKeymen)['user_id']);
        $this->assertSame($manager->id, $orders->forOrder($this->paidOrder($this->store(['store_city' => 'หางดง'])), $gpKeymen)['user_id']);
        $this->assertStringContainsString('ยังไม่ได้รับอนุมัติ', $orders->forOrder($this->paidOrder($this->store(['store_city' => 'แม่ริม'])), $gpKeymen)['problem']);
    }
}
