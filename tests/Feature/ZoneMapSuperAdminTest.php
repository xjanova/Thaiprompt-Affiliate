<?php

namespace Tests\Feature;

use App\Models\AccountingActivityLog;
use App\Models\Notification;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * แผนที่เขต — ซูเปอร์แอดมินจองแทนสมาชิก / ยกเลิกการจองของใครก็ได้ (เจ้าของสั่ง 2026-12-23)
 */
class ZoneMapSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private const AMP = '1001'; // อ.พระนคร กรุงเทพฯ

    private const AMP2 = '1002';

    private User $super;

    private User $manager;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        // ไม่ยิง Expo push จริงระหว่างเทสต์
        Queue::fake();

        $this->super = User::factory()->create(['role' => 'admin', 'name' => 'ผู้ดูแลสูงสุด', 'is_super_admin' => true]);
        $this->manager = User::factory()->create(['role' => 'user', 'name' => 'ผู้จัดการ']);
        $this->member = User::factory()->create(['role' => 'user', 'name' => 'สมชาย ใจดี', 'phone' => '0812345678', 'email' => 'somchai@example.com']);

        // ซูเปอร์แอดมินไม่อยู่ในรายชื่อผู้จัดการเขต และไม่ได้เปิดให้ทุกคน — สิทธิ์แอดมินต้องใช้ได้เอง
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->manager->id, $this->member->id]), 'json', 'zone_map');
    }

    private function claimOf(User $user, string $amp): ZoneClaim
    {
        ZoneManagerProfile::firstOrCreate(['user_id' => $user->id], ['display_name' => $user->name, 'color' => '#A855F7']);

        return ZoneClaim::create(['user_id' => $user->id, 'amp_code' => $amp, 'pro_code' => '10']);
    }

    public function test_only_a_super_admin_may_use_the_admin_routes(): void
    {
        $this->claimOf($this->member, self::AMP);
        $plainAdmin = User::factory()->create(['role' => 'admin']);

        foreach ([$this->manager, $plainAdmin] as $user) {
            $this->actingAs($user);
            $this->getJson(route('user.zone-map.admin.members', ['q' => 'สมชาย']))->assertForbidden();
            $this->postJson(route('user.zone-map.admin.claim'), ['user_id' => $user->id, 'codes' => [self::AMP2]])->assertForbidden();
            $this->deleteJson(route('user.zone-map.admin.release'), ['items' => [self::AMP => $this->member->id]])->assertForbidden();
        }

        $this->assertDatabaseHas('zone_claims', ['amp_code' => self::AMP, 'user_id' => $this->member->id]);
        $this->assertSame(1, ZoneClaim::count());
    }

    public function test_super_admin_cancels_another_members_booking(): void
    {
        $this->claimOf($this->member, self::AMP);

        $this->actingAs($this->super)
            ->deleteJson(route('user.zone-map.admin.release'), ['items' => [self::AMP => $this->member->id]])
            ->assertOk()->assertJson(['success' => true, 'released' => [self::AMP], 'changed' => []]);

        $this->assertDatabaseMissing('zone_claims', ['amp_code' => self::AMP]);

        $note = Notification::where('user_id', $this->member->id)->where('type', 'zone_claim')->first();
        $this->assertNotNull($note, 'เจ้าของเขตต้องได้แจ้งเตือน');
        $this->assertStringContainsString('อ.พระนคร', $note->message);

        $log = AccountingActivityLog::where('action', 'zone.claims_released')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->super->id, $log->user_id);
        $this->assertSame($this->member->id, (int) $log->loggable_id);
        $this->assertSame([self::AMP], $log->old_values['amp_codes']);
    }

    public function test_a_stale_screen_does_not_cancel_the_new_owners_booking(): void
    {
        // แอดมินเห็นว่าเป็นของ member แต่ตอนกด อำเภอเป็นของ manager ไปแล้ว
        $this->claimOf($this->manager, self::AMP);
        $this->claimOf($this->member, self::AMP2);

        $this->actingAs($this->super)
            ->deleteJson(route('user.zone-map.admin.release'), ['items' => [self::AMP => $this->member->id, self::AMP2 => $this->member->id]])
            ->assertOk()->assertJson(['released' => [self::AMP2], 'changed' => [self::AMP]]);

        $this->assertDatabaseHas('zone_claims', ['amp_code' => self::AMP, 'user_id' => $this->manager->id]);
        $this->assertDatabaseMissing('zone_claims', ['amp_code' => self::AMP2]);
    }

    public function test_super_admin_books_for_a_member_who_never_signed_up(): void
    {
        $this->actingAs($this->super)
            ->postJson(route('user.zone-map.admin.claim'), ['user_id' => $this->member->id, 'codes' => [self::AMP, self::AMP2]])
            ->assertOk()->assertJson(['success' => true, 'claimed' => [self::AMP, self::AMP2]]);

        $this->assertDatabaseHas('zone_claims', ['amp_code' => self::AMP, 'user_id' => $this->member->id]);
        $this->assertDatabaseHas('zone_manager_profiles', ['user_id' => $this->member->id, 'display_name' => 'สมชาย ใจดี']);
        // ตัวแอดมินเองไม่ได้กลายเป็นผู้จัดการเขต
        $this->assertDatabaseMissing('zone_manager_profiles', ['user_id' => $this->super->id]);
        $this->assertSame(1, Notification::where('user_id', $this->member->id)->where('type', 'zone_claim')->count());
        $this->assertSame([self::AMP, self::AMP2], AccountingActivityLog::where('action', 'zone.claims_assigned')->first()->new_values['amp_codes']);

        // แผนที่ของทุกคนเห็นเป็นของสมาชิกคนนั้น
        $claims = $this->getJson(route('user.zone-map.data'))->json('data.claims');
        $this->assertSame($this->member->id, $claims[self::AMP]);
    }

    public function test_booking_a_taken_amphoe_changes_nothing_and_leaves_no_empty_profile(): void
    {
        $this->claimOf($this->manager, self::AMP);

        $this->actingAs($this->super)
            ->postJson(route('user.zone-map.admin.claim'), ['user_id' => $this->member->id, 'codes' => [self::AMP]])
            ->assertOk()->assertJson(['success' => false, 'claimed' => [], 'taken' => [self::AMP]]);

        $this->assertDatabaseHas('zone_claims', ['amp_code' => self::AMP, 'user_id' => $this->manager->id]);
        $this->assertDatabaseMissing('zone_manager_profiles', ['user_id' => $this->member->id]);
        $this->assertSame(0, Notification::where('type', 'zone_claim')->count());
        $this->assertSame(0, AccountingActivityLog::where('action', 'zone.claims_assigned')->count());
    }

    public function test_a_member_outside_the_manager_list_cannot_be_booked_for(): void
    {
        $outsider = User::factory()->create(['role' => 'user', 'name' => 'คนนอกรายชื่อ']);
        $this->actingAs($this->super);

        $res = $this->postJson(route('user.zone-map.admin.claim'), ['user_id' => $outsider->id, 'codes' => [self::AMP]])
            ->assertStatus(422);
        $this->assertStringContainsString('ต้องกดเข้ารับการสอบและสอบผ่านครบ', $res->json('message'));
        $this->postJson(route('user.zone-map.admin.claim'), ['user_id' => 999999, 'codes' => [self::AMP]])->assertStatus(422);
        $this->assertSame(0, ZoneClaim::count());

        // เปิดให้ทุกคนแล้ว → จองให้ได้
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ
        $this->postJson(route('user.zone-map.admin.claim'), ['user_id' => $outsider->id, 'codes' => [self::AMP]])
            ->assertOk()->assertJson(['claimed' => [self::AMP]]);
    }

    public function test_member_search_finds_people_and_hides_contact_details(): void
    {
        $this->actingAs($this->super);
        $find = fn (string $q) => $this->getJson(route('user.zone-map.admin.members', ['q' => $q]))->assertOk()->json('members');

        foreach (['สมชาย', '0812345678', 'somchai@', (string) $this->member->id] as $term) {
            $this->assertContains($this->member->id, array_column($find($term), 'id'), "ค้นด้วย {$term} ต้องเจอ");
        }

        $row = $find('สมชาย')[0];
        $this->assertTrue($row['eligible']);
        $this->assertStringContainsString('5678', $row['hint']);
        $this->assertStringNotContainsString('0812345678', $row['hint']);
        $this->assertStringNotContainsString('somchai@example.com', $row['hint']);

        // เครื่องหมาย % _ เป็นตัวอักษรธรรมดา ไม่ใช่ "ทุกคน" · คำสั้นเกินไม่ค้น
        $this->assertSame([], $find('%%'));
        $this->assertSame([], $find('__'));
        $this->assertSame([], $find('ส'));
    }

    public function test_admin_controls_are_shown_to_super_admins_only(): void
    {
        $this->actingAs($this->super)->get(route('user.zone-map.index'))
            ->assertOk()
            ->assertSee('จองให้สมาชิกคนอื่น')
            ->assertSee('ยกเลิกการจองของคนนี้');

        $this->actingAs($this->manager)->get(route('user.zone-map.index'))
            ->assertOk()
            ->assertDontSee('จองให้สมาชิกคนอื่น')
            ->assertDontSee('ยกเลิกการจองของคนนี้')
            ->assertDontSee('zone-map/admin', false);
    }
}
