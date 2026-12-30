<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Services\ZoneMapService;
use App\Services\ZoneSuggestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ช่องเลือกจังหวัด/อำเภอ และปุ่ม "ให้น้อง Eve เลือกเขตให้" บนแผนที่ผู้จัดการเขต (เจ้าของสั่ง 2026-12-25)
 */
class ZoneMapSuggestTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->manager = User::factory()->create(['role' => 'user', 'name' => 'คนจองเขต']);
        $this->other = User::factory()->create(['role' => 'user', 'name' => 'อีกคน']);
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->manager->id, $this->other->id]), 'json', 'zone_map');
    }

    private function claim(User $user, string ...$codes): void
    {
        ZoneManagerProfile::firstOrCreate(['user_id' => $user->id], ['display_name' => $user->name, 'color' => '#A855F7']);
        foreach ($codes as $code) {
            ZoneClaim::create(['user_id' => $user->id, 'amp_code' => $code, 'pro_code' => substr($code, 0, 2)]);
        }
    }

    private function address(User $user, string $district, string $province): void
    {
        ShippingAddress::create([
            'user_id' => $user->id, 'recipient_name' => 'ผู้รับ', 'phone_number' => '0800000000', 'address_line_1' => '1 ม.1',
            'sub_district' => '-', 'district' => $district, 'province' => $province, 'postal_code' => '50180', 'country' => 'TH', 'is_default' => true,
        ]);
    }

    private function suggest(array $query = []): array
    {
        return $this->actingAs($this->manager)->getJson(route('user.zone-map.suggest', $query))->assertOk()->json('data');
    }

    public function test_people_who_cannot_book_get_nothing(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))->getJson(route('user.zone-map.suggest'))->assertForbidden();
        auth()->logout();
        $this->getJson(route('user.zone-map.suggest'))->assertUnauthorized();
    }

    public function test_it_starts_from_the_members_own_address_only(): void
    {
        $this->address($this->other, 'หาดใหญ่', 'สงขลา');
        $this->assertSame(ZoneSuggestionService::NEED_PROVINCE, $this->suggest()['status']);

        $this->address($this->manager, 'แม่ริม', 'เชียงใหม่');
        $data = $this->suggest();

        $this->assertSame('ok', $data['status']);
        $this->assertSame('5007', $data['zones'][0]['code']);
        $this->assertCount(5, $data['zones']);
        $this->assertSame(['code', 'name', 'province', 'pro_code', 'label', 'reason'], array_keys($data['zones'][0]));
    }

    public function test_taken_zones_are_skipped_and_the_nearest_free_one_comes_first(): void
    {
        $this->address($this->manager, 'แม่ริม', 'เชียงใหม่');
        $before = array_column($this->suggest()['zones'], 'code');
        $this->claim($this->other, $before[0]);
        $this->claim($this->manager, $before[1]);

        $after = array_column($this->suggest()['zones'], 'code');

        $this->assertSame($before[2], $after[0]);
        $this->assertNotContains($before[0], $after);
        $this->assertNotContains($before[1], $after);
    }

    public function test_a_chosen_province_wins_over_home(): void
    {
        $this->address($this->manager, 'แม่ริม', 'เชียงใหม่');

        $data = $this->suggest(['province' => '90']);

        $this->assertSame('ok', $data['status']);
        $this->assertSame(['90'], array_values(array_unique(array_column($data['zones'], 'pro_code'))));
        $this->assertSame('9001', $data['zones'][0]['code']); // ยังไม่มีร้าน → อำเภอเมืองก่อน
    }

    public function test_a_full_province_and_a_full_manager_are_told_apart(): void
    {
        $index = json_decode((string) file_get_contents(resource_path('data/zone-map/amphoe-index.json')), true);
        $phuket = array_map('strval', array_keys(array_filter($index, fn ($a) => $a[1] === '83')));
        $this->claim($this->other, ...$phuket);
        $this->assertSame(['status' => 'none_free', 'zones' => []], $this->suggest(['province' => '83']));

        $rest = array_slice(array_diff(array_map('strval', array_keys($index)), $phuket), 0, ZoneMapService::MAX_CLAIMS_PER_USER);
        $this->claim($this->manager, ...$rest);
        $this->assertSame(['status' => 'full', 'zones' => []], $this->suggest(['province' => '90']));
    }

    public function test_bad_province_is_refused_and_unknown_one_has_no_free_zone(): void
    {
        $this->actingAs($this->manager)->getJson(route('user.zone-map.suggest', ['province' => 'abc']))->assertUnprocessable();
        $this->assertSame('none_free', $this->suggest(['province' => '99'])['status']);
    }

    public function test_everyone_can_pick_a_district_but_only_managers_get_eve_and_booking(): void
    {
        $member = User::factory()->create(['role' => 'user']);
        $this->actingAs($member)->get(route('user.zone-map.index'))->assertOk()
            ->assertSee('เลือกอำเภอเอง')
            ->assertDontSee('ให้น้อง Eve เลือกเขตให้')->assertDontSee('จองพื้นที่นี้');

        $this->actingAs($this->manager)->get(route('user.zone-map.index'))->assertOk()
            ->assertSee('id="zm-province"', false)->assertSee('id="zm-amphoe"', false)
            ->assertSee('ให้น้อง Eve เลือกเขตให้')->assertSee('จองพื้นที่นี้');
    }

    public function test_opening_booking_to_everyone_opens_eve_too(): void
    {
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ
        $member = User::factory()->create(['role' => 'user']);
        $this->address($member, 'แม่ริม', 'เชียงใหม่');

        $this->actingAs($member)->getJson(route('user.zone-map.suggest'))->assertOk()->assertJsonPath('data.zones.0.code', '5007');
    }
}
