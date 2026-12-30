<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * หน้าผู้จัดการเขต — เฉพาะคีย์แมนที่แอดมินกำหนดเป็นผู้จัดการเขตได้ (เจ้าของสั่ง 2026-12-18)
 *
 * - คนทั่วไป: เห็นรายละเอียดเขต + แชทหาผู้จัดการเขตได้ · สมัคร/จอง/ปักหมุดออฟฟิศถูกปฏิเสธที่ server
 * - คีย์แมน: ใช้ได้ครบเหมือนเดิม
 * - ข้อความแชทเด้งแจ้งเตือนผู้รับ (กล่องแจ้งเตือนเว็บ + แอป ผ่าน NotificationService)
 */
class ZoneMapKeymanTest extends TestCase
{
    use RefreshDatabase;

    private const AMP = '1001'; // อ.พระนคร กรุงเทพฯ

    private User $keyman;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        // ไม่ยิง Expo push จริงระหว่างเทสต์
        Queue::fake();

        $this->keyman = User::factory()->create(['role' => 'user', 'name' => 'คีย์แมน']);
        $this->member = User::factory()->create(['role' => 'user', 'name' => 'สมาชิกทั่วไป']);

        // (2026-12-19 ข้อ 5) ผู้จัดการเขตใช้รายชื่อของตัวเอง แยกจากคีย์แมน GP
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->keyman->id]), 'json', 'zone_map');
    }

    private function keymanProfile(?User $user = null): ZoneManagerProfile
    {
        return ZoneManagerProfile::create([
            'user_id' => ($user ?? $this->keyman)->id,
            'display_name' => 'ผู้จัดการเขตทดสอบ',
            'color' => '#A855F7',
        ]);
    }

    public function test_non_keyman_page_has_no_signup_or_claim_controls(): void
    {
        $this->keymanProfile();

        $res = $this->actingAs($this->member)->get(route('user.zone-map.index'));

        $res->assertOk()
            ->assertDontSee('สมัครเป็นผู้จัดการเขต')
            ->assertDontSee('จองพื้นที่นี้')
            ->assertDontSee('จองอำเภอที่ว่างทั้งจังหวัด')
            ->assertDontSee('ปักหมุดออฟฟิศ')
            ->assertDontSee('บันทึกข้อมูลผู้จัดการเขต')
            ->assertSee('ผู้จัดการเขตใกล้คุณ')
            ->assertSee('ร้องเรียน');
    }

    public function test_keyman_page_keeps_all_controls(): void
    {
        $this->actingAs($this->keyman)->get(route('user.zone-map.index'))
            ->assertOk()
            ->assertSee('สมัครเป็นผู้จัดการเขต')
            ->assertSee('จองพื้นที่นี้')
            ->assertSee('ปักหมุดออฟฟิศ')
            ->assertSee('บันทึกข้อมูลผู้จัดการเขต');
    }

    public function test_non_keyman_is_refused_on_every_write_route(): void
    {
        $this->actingAs($this->member);

        $this->postJson(route('user.zone-map.profile'), ['display_name' => 'ขอเป็นผู้จัดการ'])->assertForbidden()->assertJson(['not_keyman' => true]);
        $this->postJson(route('user.zone-map.claim'), ['codes' => [self::AMP]])->assertForbidden();
        $this->deleteJson(route('user.zone-map.release'), ['codes' => [self::AMP]])->assertForbidden();
        $this->postJson(route('user.zone-map.office'), ['lat' => 13.75, 'lng' => 100.5])->assertForbidden();
        $this->deleteJson(route('user.zone-map.office.remove'))->assertForbidden();

        $this->assertDatabaseMissing('zone_manager_profiles', ['user_id' => $this->member->id]);
        $this->assertSame(0, ZoneClaim::count());
    }

    public function test_former_manager_who_is_not_a_keyman_cannot_claim_even_with_an_old_profile(): void
    {
        // มีโปรไฟล์ค้างจากก่อนจำกัดสิทธิ์
        $this->keymanProfile($this->member);

        $this->actingAs($this->member)->postJson(route('user.zone-map.claim'), ['codes' => [self::AMP]])->assertForbidden();
        $this->assertSame(0, ZoneClaim::count());
    }

    public function test_keyman_can_register_claim_and_pin_office(): void
    {
        $this->actingAs($this->keyman);

        $this->postJson(route('user.zone-map.profile'), ['display_name' => 'ผู้จัดการกรุงเทพ'])->assertOk()->assertJson(['success' => true]);
        $this->postJson(route('user.zone-map.claim'), ['codes' => [self::AMP]])->assertOk()->assertJson(['success' => true, 'claimed' => [self::AMP]]);
        $this->postJson(route('user.zone-map.office'), ['lat' => 13.75, 'lng' => 100.5, 'name' => 'ออฟฟิศ'])->assertOk();
        $this->deleteJson(route('user.zone-map.release'), ['codes' => [self::AMP]])->assertOk()->assertJson(['released' => [self::AMP]]);
    }

    public function test_keyman_takes_over_an_amphoe_left_by_a_non_keyman(): void
    {
        $this->keymanProfile();
        ZoneClaim::create(['user_id' => $this->member->id, 'amp_code' => self::AMP, 'pro_code' => '10']);

        $this->actingAs($this->keyman)->postJson(route('user.zone-map.claim'), ['codes' => [self::AMP]])
            ->assertOk()->assertJson(['claimed' => [self::AMP]]);

        $this->assertDatabaseHas('zone_claims', ['amp_code' => self::AMP, 'user_id' => $this->keyman->id]);
    }

    public function test_map_shows_only_keymen_and_flags_the_viewer(): void
    {
        $this->keymanProfile();
        ZoneClaim::create(['user_id' => $this->keyman->id, 'amp_code' => self::AMP, 'pro_code' => '10']);
        // ผู้ใช้ที่ไม่ใช่คีย์แมนแต่มีข้อมูลค้าง ต้องไม่โผล่บนแผนที่
        $this->keymanProfile($this->member);
        ZoneClaim::create(['user_id' => $this->member->id, 'amp_code' => '1002', 'pro_code' => '10']);

        // (2026-12-25) ผู้ใช้ทั่วไปไม่ได้ข้อมูลทั้งประเทศแล้ว
        $this->actingAs($this->member)->getJson(route('user.zone-map.data'))->assertForbidden();

        $data = $this->actingAs($this->keyman)->getJson(route('user.zone-map.data'))->assertOk()->json('data');
        $this->assertSame([$this->keyman->id], array_column($data['managers'], 'id'));
        $this->assertSame([self::AMP => $this->keyman->id], $data['claims']);

        $this->assertTrue($data['me']['keyman']);
        $this->assertTrue($data['me']['profile']);
    }

    public function test_member_can_chat_a_zone_manager_and_the_manager_is_notified(): void
    {
        $this->keymanProfile();

        $this->actingAs($this->member)
            ->postJson(route('user.zone-map.chat.send', $this->keyman), ['body' => 'สนใจสมัครสมาชิกครับ', 'amp_code' => self::AMP])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('zone_messages', ['sender_id' => $this->member->id, 'recipient_id' => $this->keyman->id]);

        $note = Notification::where('user_id', $this->keyman->id)->where('type', 'zone_chat')->first();
        $this->assertNotNull($note, 'ผู้จัดการเขตต้องได้แจ้งเตือนข้อความใหม่');
        $this->assertStringContainsString('สมาชิกทั่วไป', $note->title);
        $this->assertSame('สนใจสมัครสมาชิกครับ', $note->message);
        $this->assertStringContainsString('chat='.$this->member->id, (string) $note->action_url);
        // ส่งต่อเข้าแอป (push) ผ่านคิวของ NotificationService
        Queue::assertPushed(\App\Jobs\SendNotificationPush::class);

        // คีย์แมนเห็นห้องแชท ชื่อจริงของสมาชิก และตอบกลับได้
        $threads = $this->actingAs($this->keyman)->getJson(route('user.zone-map.chat.threads'))->json('threads');
        $this->assertSame('สมาชิกทั่วไป', $threads[0]['name']);
        $this->assertFalse($threads[0]['manager']);

        $this->postJson(route('user.zone-map.chat.send', $this->member), ['body' => 'ยินดีครับ'])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $this->member->id, 'type' => 'zone_chat']);
    }

    public function test_a_burst_of_messages_notifies_once(): void
    {
        $this->keymanProfile();
        $this->actingAs($this->member);

        foreach (['1', '2', '3'] as $body) {
            $this->postJson(route('user.zone-map.chat.send', $this->keyman), ['body' => $body])->assertOk();
        }

        $this->assertSame(3, ZoneMessage::count());
        $this->assertSame(1, Notification::where('user_id', $this->keyman->id)->where('type', 'zone_chat')->count());
    }

    public function test_members_cannot_chat_each_other_or_unregistered_keymen(): void
    {
        $other = User::factory()->create(['role' => 'user']);

        $this->actingAs($this->member)->postJson(route('user.zone-map.chat.send', $other), ['body' => 'hi'])->assertStatus(422);
        // คีย์แมนที่ยังไม่ลงทะเบียนผู้จัดการเขต ยังไม่อยู่บนแผนที่
        $this->actingAs($this->member)->postJson(route('user.zone-map.chat.send', $this->keyman), ['body' => 'hi'])->assertStatus(422);
        // คีย์แมนทักสมาชิกที่ไม่เคยทักมาก่อนไม่ได้
        $this->keymanProfile();
        $this->actingAs($this->keyman)->postJson(route('user.zone-map.chat.send', $other), ['body' => 'hi'])->assertStatus(422);

        $this->assertSame(0, ZoneMessage::count());
        $this->assertSame(0, Notification::where('type', 'zone_chat')->count());
    }

    /**
     * เปิดให้ทุกคนจองเขต (เจ้าของสั่ง 2026-12-19) — สมาชิกทั่วไปใช้ได้ครบ แผนที่แสดงทุกคน ไม่ยึดอำเภอของใคร
     */
    public function test_open_to_all_lets_any_member_register_claim_and_pin_office(): void
    {
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ

        $this->actingAs($this->member)->get(route('user.zone-map.index', ['view' => 'book']))
            ->assertOk()
            ->assertSee('สมัครเป็นผู้จัดการเขต')
            ->assertSee('จองพื้นที่นี้');

        $this->postJson(route('user.zone-map.profile'), ['display_name' => 'สมาชิกจองเขต'])->assertOk();
        $this->postJson(route('user.zone-map.claim'), ['codes' => [self::AMP]])->assertOk()->assertJson(['claimed' => [self::AMP]]);
        $this->postJson(route('user.zone-map.office'), ['lat' => 13.75, 'lng' => 100.5])->assertOk();

        $data = $this->getJson(route('user.zone-map.data'))->json('data');
        $this->assertTrue($data['me']['keyman']);
        $this->assertSame([self::AMP => $this->member->id], $data['claims']);
        $this->assertContains($this->member->id, array_column($data['managers'], 'id'));

        // คนในรายชื่อจองทับอำเภอของสมาชิกไม่ได้ (ตอนเปิดให้ทุกคน ไม่ยึดของใคร)
        $this->keymanProfile();
        $this->actingAs($this->keyman)->postJson(route('user.zone-map.claim'), ['codes' => [self::AMP]])
            ->assertJson(['claimed' => [], 'taken' => [self::AMP]]);
        $this->assertDatabaseHas('zone_claims', ['amp_code' => self::AMP, 'user_id' => $this->member->id]);

        // คนอื่นแชทหาสมาชิกที่ลงทะเบียนผู้จัดการเขตแล้วได้
        $other = User::factory()->create(['role' => 'user']);
        $this->actingAs($other)->postJson(route('user.zone-map.chat.send', $this->member), ['body' => 'สวัสดี'])->assertOk();

        // ปิดกลับ → สมาชิกจองเพิ่มไม่ได้อีก
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '0', 'boolean', 'zone_map');
        $this->actingAs($this->member)->postJson(route('user.zone-map.claim'), ['codes' => ['1002']])->assertForbidden();
    }
}
