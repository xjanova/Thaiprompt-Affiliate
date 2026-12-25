<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\ZoneMapService;
use App\Services\ZoneNearbyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * API แผนที่เขตผู้จัดการสำหรับแอป (/api/v1/zone-map) — ต้องทำงานตรงกับหน้าเว็บ /user/zone-map
 *
 * - ผู้จัดการเขต: ลงทะเบียน จอง/ยกเลิก ปักหมุดออฟฟิศ
 * - คนอื่น: ดูแผนที่ + แชทหาผู้จัดการเขต · คำสั่งจัดการทุกตัว → 403 NOT_ZONE_MANAGER
 * - แชท: ไม่เปิดเผยชื่อบัญชีของคนที่ไม่เคยคุยกัน
 */
class ZoneMapApiTest extends TestCase
{
    use RefreshDatabase;

    private const AMP = '1001'; // อ.พระนคร กรุงเทพฯ

    private User $manager;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->manager = User::factory()->create(['role' => 'user', 'name' => 'ผู้จัดการตัวจริง']);
        $this->member = User::factory()->create(['role' => 'user', 'name' => 'สมาชิกทั่วไป']);

        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->manager->id]), 'json', 'zone_map');
    }

    private function profile(): ZoneManagerProfile
    {
        return ZoneManagerProfile::create([
            'user_id' => $this->manager->id,
            'display_name' => 'ผู้จัดการเขตทดสอบ',
            'color' => '#A855F7',
        ]);
    }

    public function test_requires_login(): void
    {
        $this->getJson('/api/v1/zone-map')->assertUnauthorized();
    }

    public function test_data_payload_has_map_file_and_my_rights(): void
    {
        $this->profile();
        ZoneClaim::create(['user_id' => $this->manager->id, 'amp_code' => self::AMP, 'pro_code' => '10']);

        Sanctum::actingAs($this->member);
        $res = $this->getJson('/api/v1/zone-map')->assertOk();

        $res->assertJsonPath('success', true)
            ->assertJsonPath('data.me.keyman', false)
            // (2026-12-25) ผู้ใช้ทั่วไปรู้ว่ามีผู้ดูแลแล้ว แต่ไม่เห็นว่าใคร ถ้าไม่ใช่เขตใกล้ที่อยู่ของตัวเอง (ZoneNearbyTest)
            ->assertJsonPath('data.claims.'.self::AMP, ZoneNearbyService::HIDDEN_ID)
            ->assertJsonPath('data.managers.0.name', 'มีผู้ดูแลแล้ว')
            ->assertJsonPath('data.regions.North', 'ภาคเหนือ');
        $this->assertStringEndsWith('/data/thailand-zones.topo.json', $res->json('data.topo_url'));
        $this->assertNotEmpty($res->json('data.topo_version'));
    }

    public function test_member_is_refused_on_every_write_route(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/v1/zone-map/profile', ['display_name' => 'ขอเป็น'])->assertForbidden()->assertJsonPath('code', 'NOT_ZONE_MANAGER');
        $this->postJson('/api/v1/zone-map/claims', ['codes' => [self::AMP]])->assertForbidden();
        $this->deleteJson('/api/v1/zone-map/claims', ['codes' => [self::AMP]])->assertForbidden();
        $this->postJson('/api/v1/zone-map/office', ['lat' => 13.75, 'lng' => 100.5])->assertForbidden();
        $this->deleteJson('/api/v1/zone-map/office')->assertForbidden();

        $this->assertDatabaseCount('zone_manager_profiles', 0);
        $this->assertDatabaseCount('zone_claims', 0);
    }

    public function test_manager_registers_claims_and_releases(): void
    {
        Sanctum::actingAs($this->manager);

        // ยังไม่ลงชื่อ → จองไม่ได้
        $this->postJson('/api/v1/zone-map/claims', ['codes' => [self::AMP]])
            ->assertStatus(422)->assertJsonPath('code', 'NEED_PROFILE');

        $this->postJson('/api/v1/zone-map/profile', ['display_name' => '<b>ทีมกรุงเทพ</b>', 'color' => '#3B82F6'])
            ->assertOk()->assertJsonPath('data.name', 'ทีมกรุงเทพ')->assertJsonPath('data.color', '#3B82F6');

        $this->postJson('/api/v1/zone-map/claims', ['codes' => [self::AMP, 'zzzz']])
            ->assertOk()->assertJsonPath('data.claimed', [self::AMP]);
        $this->assertDatabaseHas('zone_claims', ['user_id' => $this->manager->id, 'amp_code' => self::AMP]);

        $this->deleteJson('/api/v1/zone-map/claims', ['codes' => [self::AMP]])
            ->assertOk()->assertJsonPath('data.released', [self::AMP]);
        $this->assertDatabaseMissing('zone_claims', ['amp_code' => self::AMP]);

        // ยกเลิกซ้ำ = ไม่มีของตัวเองในรายการ
        $this->deleteJson('/api/v1/zone-map/claims', ['codes' => [self::AMP]])
            ->assertStatus(422)->assertJsonPath('code', 'NOTHING_RELEASED');
    }

    public function test_claim_taken_by_other_manager_is_rejected(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->manager->id, $other->id]), 'json', 'zone_map');
        $this->profile();
        ZoneManagerProfile::create(['user_id' => $other->id, 'display_name' => 'อีกคน', 'color' => '#22C55E']);
        ZoneClaim::create(['user_id' => $other->id, 'amp_code' => self::AMP, 'pro_code' => '10']);

        Sanctum::actingAs($this->manager);
        $this->postJson('/api/v1/zone-map/claims', ['codes' => [self::AMP]])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CLAIM_REJECTED')
            ->assertJsonPath('data.taken', [self::AMP]);
        $this->assertDatabaseHas('zone_claims', ['user_id' => $other->id, 'amp_code' => self::AMP]);
    }

    public function test_office_pin_must_be_in_thailand_and_can_be_removed(): void
    {
        $this->profile();
        Sanctum::actingAs($this->manager);

        $this->postJson('/api/v1/zone-map/office', ['lat' => 35.6, 'lng' => 139.7])
            ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->postJson('/api/v1/zone-map/office', ['lat' => 13.7563, 'lng' => 100.5018, 'name' => 'ออฟฟิศกลาง', 'hours' => '9:00-18:00'])
            ->assertOk()->assertJsonPath('data.office.name', 'ออฟฟิศกลาง');

        $this->deleteJson('/api/v1/zone-map/office')->assertOk();
        $this->assertNull(ZoneManagerProfile::where('user_id', $this->manager->id)->value('office_lat'));
    }

    public function test_member_chats_manager_and_manager_replies(): void
    {
        $this->profile();

        Sanctum::actingAs($this->member);
        $this->postJson('/api/v1/zone-map/chat/'.$this->manager->id, ['body' => 'สนใจเขตพระนครค่ะ', 'amp_code' => self::AMP])
            ->assertCreated();

        Sanctum::actingAs($this->manager);
        $threads = $this->getJson('/api/v1/zone-map/chat')->assertOk();
        $threads->assertJsonPath('data.unread', 1)->assertJsonPath('data.threads.0.user_id', $this->member->id);

        $conv = $this->getJson('/api/v1/zone-map/chat/'.$this->member->id)->assertOk();
        $conv->assertJsonPath('data.peer.name', 'สมาชิกทั่วไป')
            ->assertJsonPath('data.peer.can_send', true)
            ->assertJsonPath('data.messages.0.body', 'สนใจเขตพระนครค่ะ');
        $this->assertNotNull(ZoneMessage::first()->read_at);

        $this->postJson('/api/v1/zone-map/chat/'.$this->member->id, ['body' => 'ยินดีครับ'])->assertCreated();
    }

    public function test_members_cannot_chat_each_other_and_names_stay_hidden(): void
    {
        $stranger = User::factory()->create(['role' => 'user', 'name' => 'ชื่อจริงที่ต้องไม่หลุด']);

        Sanctum::actingAs($this->member);
        $this->postJson('/api/v1/zone-map/chat/'.$stranger->id, ['body' => 'สวัสดี'])
            ->assertStatus(422)->assertJsonPath('code', 'CHAT_NOT_ALLOWED');

        $res = $this->getJson('/api/v1/zone-map/chat/'.$stranger->id)
            ->assertOk()
            ->assertJsonPath('data.peer.name', 'สมาชิก')
            ->assertJsonPath('data.peer.can_send', false);
        $this->assertStringNotContainsString('ชื่อจริงที่ต้องไม่หลุด', json_encode($res->json(), JSON_UNESCAPED_UNICODE));
    }
}
