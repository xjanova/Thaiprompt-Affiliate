<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerAppointment;
use App\Services\GpSplitService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\TestCase;

/**
 * 🗺️ (เจ้าของตัดสิน 2026-12-19 ข้อ 5) รายชื่อผู้จัดการเขตแยกจากคีย์แมน GP
 *
 * - แผนที่เขตอ่านรายชื่อผู้จัดการเขตของตัวเอง ไม่ใช่รายชื่อคีย์แมน
 * - ตั้งผู้จัดการเขตเพิ่ม ไม่ทำให้คีย์แมนได้ GP น้อยลง (2026-12-23: ได้ทั้งก้อนตามเขตของร้าน ไม่หารกัน)
 * - แอดมินบันทึกรายชื่อผู้จัดการเขตได้จากหน้าแบ่งค่า GP · ฟอร์มที่ไม่มีช่องนี้ไม่ล้างรายชื่อเดิม
 */
class ZoneManagerListTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutVite();
        // ชุดนี้ไม่ได้ทดสอบเกณฑ์คุณสมบัติผู้จัดการเขต
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map');
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['email' => 'zone-admin-'.Str::random(6).'@test.local']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'enabled' => 1,
            'platform_percent' => 20,
            'ceo_percent' => 10,
            'keymen_percent' => 20,
            'management_percent' => 50,
            'ceo_user_id' => '',
            'keymen_user_ids' => '',
            'management_root_code' => '',
            'levels' => array_column(GpSplitService::defaultLevels(), 'percentage'),
        ], $overrides);
    }

    public function test_zone_managers_come_from_their_own_list_not_the_gp_keymen(): void
    {
        $keyman = User::factory()->create();
        $zoneManager = User::factory()->create();

        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode([$keyman->id]), 'json', 'gp_split');
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$zoneManager->id]), 'json', 'zone_map');

        $zones = new ZoneMapService;
        $this->assertTrue($zones->isKeyman($zoneManager));
        $this->assertFalse($zones->isKeyman($keyman));
    }

    public function test_adding_zone_managers_does_not_dilute_the_keyman_gp_share(): void
    {
        $k1 = User::factory()->create();
        $k2 = User::factory()->create();
        $extraZone = User::factory()->create();

        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$k1->id, $k2->id, $extraZone->id]), 'json', 'zone_map');

        $svc = app(GpSplitService::class);
        $config = array_merge($svc->config(), ['keymen_user_ids' => [$k1->id, $k2->id]]);
        $this->claimZone($k1);
        $this->claimZone($extraZone, '5015');
        $order = (new Order)->forceFill(['id' => 999501, 'user_id' => User::factory()->create()->id, 'store_id' => 990001, 'created_at' => now()])
            ->setRelation('store', $this->storeInZone());

        $keymanRows = array_values(array_filter($svc->plan($order, 100.0, $config), fn ($r) => $r['role'] === 'keyman'));

        // คีย์แมน 20% ของ 100 บาท ให้ผู้ดูแลเขตของร้านคนเดียว = 20 บาท (มีคนอื่นในรายชื่อกี่คนก็ไม่หาร)
        $this->assertCount(1, $keymanRows);
        $this->assertSame($k1->id, $keymanRows[0]['user_id']);
        $this->assertEqualsWithDelta(20.0, (float) $keymanRows[0]['amount'], 0.001);
    }

    public function test_admin_saves_the_zone_manager_list_separately(): void
    {
        $keyman = User::factory()->create();
        $zoneManager = User::factory()->create();

        $this->actingAs($this->admin())
            ->post(route('admin.pricing.gp-split.update'), $this->form([
                'keymen_user_ids' => (string) $keyman->id,
                'zone_manager_user_ids' => (string) $zoneManager->id,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame([$keyman->id], app(GpSplitService::class)->config()['keymen_user_ids']);
        $this->assertSame([$zoneManager->id], ZoneMapService::configuredManagerIds());

        // ฟอร์มที่ไม่มีช่องผู้จัดการเขต → รายชื่อเดิมยังอยู่
        $this->actingAs($this->admin())
            ->post(route('admin.pricing.gp-split.update'), $this->form(['keymen_user_ids' => (string) $keyman->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame([$zoneManager->id], ZoneMapService::configuredManagerIds());
    }

    public function test_blocked_or_unknown_zone_managers_are_refused(): void
    {
        $blocked = User::factory()->create();
        $blocked->forceFill(['blocked_at' => now()])->save();

        $this->actingAs($this->admin())
            ->post(route('admin.pricing.gp-split.update'), $this->form(['zone_manager_user_ids' => (string) $blocked->id]))
            ->assertSessionHasErrors('zone_manager_user_ids');

        $this->actingAs($this->admin())
            ->post(route('admin.pricing.gp-split.update'), $this->form(['zone_manager_user_ids' => '99999999']))
            ->assertSessionHasErrors('zone_manager_user_ids');
    }

    public function test_settings_page_shows_the_zone_manager_card(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.pricing.gp-split'))
            ->assertOk()
            ->assertSee('name="zone_manager_user_ids"', false)
            ->assertSee('name="keymen_user_ids"', false)
            ->assertSee('name="ceo_user_id"', false)
            ->assertSee('ใครเป็นใคร · ได้อะไร');
    }

    /**
     * ตารางบทบาท (เจ้าของสั่ง 2026-12-20) — 1 คน = 1 แถว บอกบทบาทแยกกัน + สิ่งที่ได้ (เขตที่จอง หนังสือแต่งตั้ง ยอด GP)
     * คนที่จองเขตไว้แต่ไม่อยู่ในรายชื่อไหน (เช่น จองตอนเปิดให้ทุกคน) ขึ้นเป็นแถว "ไม่มีบทบาท"
     */
    public function test_role_table_lists_each_person_once_with_roles_and_what_they_get(): void
    {
        $ceo = User::factory()->create(['name' => 'ซีอีโอ']);
        $both = User::factory()->create(['name' => 'คีย์แมนและผู้จัดการเขต']);
        $zoneOnly = User::factory()->create(['name' => 'ผู้จัดการเขตอย่างเดียว']);
        $claimer = User::factory()->create(['name' => 'จองตอนเปิดให้ทุกคน']);

        Setting::set(GpSplitService::KEY_CEO_USER_ID, (string) $ceo->id, 'string', 'gp_split');
        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode([$both->id]), 'json', 'gp_split');
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$both->id, $zoneOnly->id]), 'json', 'zone_map');
        Cache::flush();

        ZoneClaim::create(['user_id' => $zoneOnly->id, 'amp_code' => '1001', 'pro_code' => '10']);
        ZoneClaim::create(['user_id' => $zoneOnly->id, 'amp_code' => '1002', 'pro_code' => '10']);
        ZoneClaim::create(['user_id' => $claimer->id, 'amp_code' => '1003', 'pro_code' => '10']);
        ZoneManagerAppointment::create([
            'user_id' => $zoneOnly->id,
            'appointment_no' => 'ZM-TEST-001',
            'verify_code' => Str::random(20),
            'appointee_name' => 'ผู้จัดการเขตอย่างเดียว',
            'position_title' => 'ผู้จัดการเขต',
            'territory' => [],
            'responsibilities' => [],
            'effective_date' => now()->toDateString(),
            'signer_name' => 'ผู้ลงนาม',
            'signer_title' => 'CEO',
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.pricing.gp-split'))->assertOk();
        $rows = collect($response->viewData('roleRows'))->keyBy('id');

        $this->assertSame([$ceo->id, $both->id, $zoneOnly->id, $claimer->id], $rows->keys()->all());
        $this->assertSame(['ceo' => true, 'keyman' => false, 'zone' => false], $rows[$ceo->id]['roles']);
        $this->assertSame(['ceo' => false, 'keyman' => true, 'zone' => true], $rows[$both->id]['roles']);
        $this->assertSame(['ceo' => false, 'keyman' => false, 'zone' => true], $rows[$zoneOnly->id]['roles']);
        $this->assertSame(['ceo' => false, 'keyman' => false, 'zone' => false], $rows[$claimer->id]['roles']);
        $this->assertSame($rows[$both->id]['roles'], $rows[$both->id]['saved']);

        $this->assertSame(2, $rows[$zoneOnly->id]['zone_claims']);
        $this->assertSame(['no' => 'ZM-TEST-001', 'active' => true], $rows[$zoneOnly->id]['appointment']);
        $this->assertNull($rows[$both->id]['appointment']);
        $this->assertSame(1, $rows[$claimer->id]['zone_claims']);

        // ไม่มีรูป = null (หน้าเว็บแสดงอักษรแรก ไม่เรียกรูปจากเว็บนอก)
        $this->assertNull($rows[$ceo->id]['avatar']);

        // ค่าที่ส่งไปบันทึกยังแยก 3 ชุดเหมือนเดิม
        $response->assertSee('name="keymen_user_ids" value="'.$both->id.'"', false)
            ->assertSee('name="zone_manager_user_ids" value="'.$both->id.', '.$zoneOnly->id.'"', false)
            ->assertSee('name="ceo_user_id" value="'.$ceo->id.'"', false);
    }

    public function test_user_search_returns_what_each_person_gets(): void
    {
        $user = User::factory()->create(['name' => 'คนค้นหาเจอ']);
        ZoneClaim::create(['user_id' => $user->id, 'amp_code' => '1001', 'pro_code' => '10']);

        $this->actingAs($this->admin())
            ->getJson(route('admin.pricing.gp-split.users', ['q' => (string) $user->id]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $user->id)
            ->assertJsonPath('data.0.zone_claims', 1)
            ->assertJsonPath('data.0.appointment', null)
            ->assertJsonPath('data.0.avatar', null);
    }

    public function test_admin_toggles_open_to_all_and_old_forms_keep_it(): void
    {
        $this->assertFalse(ZoneMapService::configuredOpenToAll());

        $this->actingAs($this->admin())
            ->post(route('admin.pricing.gp-split.update'), $this->form(['zone_open_to_all' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertTrue(ZoneMapService::configuredOpenToAll());

        // ฟอร์มที่ไม่มีช่องนี้ → คงค่าเดิม
        $this->actingAs($this->admin())
            ->post(route('admin.pricing.gp-split.update'), $this->form())
            ->assertSessionHasNoErrors();
        $this->assertTrue(ZoneMapService::configuredOpenToAll());

        $this->actingAs($this->admin())
            ->post(route('admin.pricing.gp-split.update'), $this->form(['zone_open_to_all' => '0']))
            ->assertSessionHasNoErrors();
        $this->assertFalse(ZoneMapService::configuredOpenToAll());

        $this->actingAs($this->admin())->get(route('admin.pricing.gp-split'))
            ->assertOk()
            ->assertSee('name="zone_open_to_all"', false)
            ->assertSee('เปิดให้สมาชิกทุกคนจองเขตได้');
    }
}
