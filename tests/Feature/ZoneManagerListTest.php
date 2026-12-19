<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpSplitService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🗺️ (เจ้าของตัดสิน 2026-12-19 ข้อ 5) รายชื่อผู้จัดการเขตแยกจากคีย์แมน GP
 *
 * - แผนที่เขตอ่านรายชื่อผู้จัดการเขตของตัวเอง ไม่ใช่รายชื่อคีย์แมน
 * - ตั้งผู้จัดการเขตเพิ่ม ไม่ทำให้คีย์แมนได้ GP น้อยลง
 * - แอดมินบันทึกรายชื่อผู้จัดการเขตได้จากหน้าแบ่งค่า GP · ฟอร์มที่ไม่มีช่องนี้ไม่ล้างรายชื่อเดิม
 */
class ZoneManagerListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutVite();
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
        $order = (new Order)->forceFill(['id' => 999501, 'user_id' => User::factory()->create()->id]);

        $keymanRows = array_values(array_filter($svc->plan($order, 100.0, $config), fn ($r) => $r['role'] === 'keyman'));

        // คีย์แมน 20% ของ 100 บาท หาร 2 คน = คนละ 10 บาท (ผู้จัดการเขตคนที่ 3 ไม่ได้หารด้วย)
        $this->assertCount(2, $keymanRows);
        $this->assertEqualsWithDelta(10.0, (float) $keymanRows[0]['amount'], 0.001);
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
            ->assertSee('ผู้จัดการเขต (แผนที่เขต)');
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
