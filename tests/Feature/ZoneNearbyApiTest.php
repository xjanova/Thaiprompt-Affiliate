<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\ThaiAmphoeLocator;
use App\Services\ZoneComplaintService;
use App\Services\ZoneMapService;
use App\Services\ZoneNearbyService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ผู้จัดการเขตใกล้คุณในแอป (/api/v1/zone-map/nearby และ /complaints) — ผลต้องตรงกับหน้าเว็บ (ZoneNearbyTest)
 */
class ZoneNearbyApiTest extends TestCase
{
    use RefreshDatabase;

    /** อ.แม่ริม จ.เชียงใหม่ */
    private const HERE = '5007';

    private User $near;

    private User $far;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        $this->near = User::factory()->create(['role' => 'user', 'name' => 'บัญชีคนใกล้']);
        $this->far = User::factory()->create(['role' => 'user', 'name' => 'บัญชีคนไกล']);
        $this->member = User::factory()->create(['role' => 'user', 'name' => 'สมาชิกทั่วไป']);
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->near->id, $this->far->id]), 'json', 'zone_map');
        foreach ([[$this->near, 'ผจก.แม่ริม', self::HERE], [$this->far, 'ผจก.พระนคร', '1001']] as [$user, $name, $code]) {
            ZoneManagerProfile::create(['user_id' => $user->id, 'display_name' => $name, 'color' => '#A855F7']);
            ZoneClaim::create(['user_id' => $user->id, 'amp_code' => $code, 'pro_code' => substr($code, 0, 2)]);
        }
    }

    private function nearby(array $body = [])
    {
        Sanctum::actingAs($this->member);

        return $this->postJson('/api/v1/zone-map/nearby', $body);
    }

    private function complain(array $body = [])
    {
        Sanctum::actingAs($this->member);

        return $this->postJson('/api/v1/zone-map/complaints', $body + [
            'amp_code' => self::HERE, 'topic' => 'shop', 'details' => 'ร้านปิดก่อนเวลาที่แจ้งไว้ทุกวัน',
        ]);
    }

    public function test_guests_are_refused(): void
    {
        $this->postJson('/api/v1/zone-map/nearby', ['amp_code' => self::HERE])->assertUnauthorized();
        $this->postJson('/api/v1/zone-map/complaints', ['amp_code' => self::HERE, 'topic' => 'shop', 'details' => 'ร้านปิดก่อนเวลาทุกวัน'])->assertUnauthorized();
        $this->assertSame(0, Ticket::count());
    }

    public function test_the_app_knows_who_gets_the_nearby_page(): void
    {
        Sanctum::actingAs($this->member);
        $this->getJson('/api/v1/zone-map')->assertOk()
            ->assertJsonPath('data.me.nearby_only', true)
            ->assertJsonPath('data.complaint_topics', array_map(
                fn ($key, $label) => ['key' => $key, 'label' => $label],
                array_keys(ZoneComplaintService::TOPICS),
                ZoneComplaintService::TOPICS,
            ));

        // ผู้จัดการเขตและทีมบริหารใช้แผนที่เต็มเหมือนเดิม
        foreach ([$this->near, User::factory()->create(['role' => 'super_admin', 'is_super_admin' => true])] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/zone-map')->assertOk()->assertJsonPath('data.me.nearby_only', false)->assertJsonMissingPath('data.complaint_topics');
        }

        // ช่วงเปิดให้ทุกคนจอง = สมาชิกจองได้ จึงได้แผนที่เต็ม
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ
        Sanctum::actingAs($this->member);
        $this->getJson('/api/v1/zone-map')->assertOk()->assertJsonPath('data.me.keyman', true)->assertJsonPath('data.me.nearby_only', false);
    }

    public function test_a_member_sees_the_zone_of_the_current_position_and_its_neighbours(): void
    {
        $data = $this->nearby(['lat' => 13.7563, 'lng' => 100.4930])->assertOk()->assertJsonPath('success', true)->json('data');

        $this->assertSame(['ok', 'gps', '1001'], [$data['status'], $data['from'], $data['here']]);
        $this->assertCount(ZoneNearbyService::NEIGHBOURS + 1, $data['zones']);
        $this->assertSame($this->far->id, $data['zones'][0]['manager']);
        $this->assertSame(['ผจก.พระนคร'], array_column($data['managers'], 'name'));
    }

    public function test_without_a_position_the_member_picks_a_district(): void
    {
        $this->nearby()->assertOk()->assertJsonPath('data.status', ZoneNearbyService::NEED_PLACE);
        $this->nearby(['amp_code' => self::HERE])->assertOk()->assertJsonPath('data.from', 'picked')->assertJsonPath('data.here', self::HERE);
        $this->nearby(['lat' => 35.68, 'lng' => 139.76])->assertOk()->assertJsonPath('data.status', ZoneNearbyService::OUTSIDE);
    }

    public function test_managers_of_far_zones_and_private_details_are_never_sent(): void
    {
        $this->near->forceFill(['phone' => '0812345678'])->save();
        $res = $this->nearby(['amp_code' => self::HERE])->assertOk();

        $this->assertSame([$this->near->id], array_column($res->json('data.managers'), 'id'));
        $this->assertNotContains('1001', array_column($res->json('data.zones'), 'code'));
        $sent = json_encode($res->json(), JSON_UNESCAPED_UNICODE);
        foreach (['ผจก.พระนคร', 'บัญชีคนไกล', 'บัญชีคนใกล้', '0812345678', $this->near->email] as $secret) {
            $this->assertStringNotContainsString($secret, $sent);
        }
    }

    public function test_bad_positions_are_explained_in_thai(): void
    {
        foreach ([['lat' => 999, 'lng' => 100], ['lat' => 13.75], ['amp_code' => 'x']] as $body) {
            $this->nearby($body)->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR')
                ->assertJsonPath('message', 'ตำแหน่งที่ส่งมาไม่ถูกต้อง กรุณาเลือกอำเภอเอง');
        }
    }

    public function test_a_failure_answers_in_thai_and_never_logs_the_position(): void
    {
        $this->mock(ThaiAmphoeLocator::class)->shouldReceive('fromPoint')->andThrow(new \RuntimeException('พัง 13.7563,100.493'));
        Log::spy();

        $this->nearby(['lat' => 13.7563, 'lng' => 100.4930])->assertStatus(500)
            ->assertJsonPath('code', 'ZONE_NEARBY_FAILED')->assertJsonPath('message', 'หาเขตของคุณไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            $line = $message.json_encode($context, JSON_UNESCAPED_UNICODE);

            return str_contains($line, 'ZoneNearby') && ! str_contains($line, '13.7') && ! str_contains($line, '100.49');
        });
    }

    public function test_a_complaint_reaches_the_team_and_the_manager_only_when_asked(): void
    {
        $res = $this->complain()->assertOk()->assertJsonPath('message', 'ส่งเรื่องถึงทีมงานแล้ว')->assertJsonPath('data.manager', null);
        $ticket = Ticket::sole();
        $this->assertSame([$ticket->id, $ticket->ticket_number], [$res->json('data.ticket_id'), $res->json('data.ticket_number')]);
        $this->assertSame($this->member->id, $ticket->user_id);
        $this->assertSame(0, ZoneMessage::count());

        $this->complain(['details' => 'ไรเดอร์มาช้ากว่าที่แจ้งทุกครั้ง', 'topic' => 'delivery', 'tell_manager' => true])
            ->assertOk()->assertJsonPath('data.manager', 'ผจก.แม่ริม');
        $message = ZoneMessage::sole();
        $this->assertSame([$this->member->id, $this->near->id], [$message->sender_id, $message->recipient_id]);
        // แจ้งผู้จัดการเขตด้วยกระดิ่งในระบบ ไม่เรียกบริการนอกระบบ (LINE push มีโควต้า)
        $this->assertSame(1, Notification::where('user_id', $this->near->id)->where('type', 'zone_chat')->count());
        Http::assertNothingSent();
    }

    public function test_a_complaint_about_the_manager_stays_with_the_team(): void
    {
        $this->complain(['topic' => ZoneComplaintService::ABOUT_MANAGER, 'details' => 'ผู้จัดการเขตขอเก็บเงินนอกระบบ', 'tell_manager' => true])
            ->assertOk()->assertJsonPath('data.manager', null);

        $this->assertStringContainsString('ผู้จัดการเขต', Ticket::sole()->subject);
        $this->assertSame(0, ZoneMessage::count());
        $this->assertSame(0, Notification::where('user_id', $this->near->id)->count());

        // ผู้จัดการเขตเปิดแอปดูแชท ก็ไม่เห็นร่องรอยของเรื่องนี้
        Sanctum::actingAs($this->near);
        $this->getJson('/api/v1/zone-map/chat')->assertOk()->assertJsonPath('data.threads', [])->assertJsonPath('data.unread', 0);
    }

    public function test_a_failed_complaint_answers_in_thai_and_never_logs_the_text(): void
    {
        $this->mock(ZoneComplaintService::class)->shouldReceive('submit')->andThrow(
            new QueryException('mysql', 'insert into tickets (description) values (?)', ['ร้านปิด เบอร์ผม 0891234567'], new \PDOException('gone away'))
        );
        Log::spy();

        $this->complain(['details' => 'ร้านปิด เบอร์ผม 0891234567'])->assertStatus(500)
            ->assertJsonPath('code', 'COMPLAINT_FAILED')->assertJsonPath('message', 'ส่งเรื่องไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            $line = $message.json_encode($context, JSON_UNESCAPED_UNICODE);

            return str_contains($line, 'insert into tickets') && ! str_contains($line, '0891234567') && ! str_contains($line, 'ร้านปิด');
        });
    }

    public function test_sending_twice_keeps_one_ticket(): void
    {
        $first = $this->complain(['tell_manager' => true])->json('data.ticket_id');
        $this->complain(['tell_manager' => true])->assertOk()->assertJsonPath('data.ticket_id', $first)->assertJsonPath('message', 'เรื่องนี้ส่งถึงทีมงานแล้ว');
        $this->assertSame([1, 1], [Ticket::count(), ZoneMessage::count()]);
    }

    public function test_bad_complaints_are_explained_and_repeats_are_throttled(): void
    {
        foreach ([
            [['details' => 'สั้น'], 'details', 'เล่ารายละเอียดเพิ่มอีกนิด (อย่างน้อย 10 ตัวอักษร)'],
            [['topic' => 'hack'], 'topic', 'กรุณาเลือกเรื่องที่ร้องเรียน'],
            [['amp_code' => '9999'], 'amp_code', 'กรุณาเลือกเขตที่ต้องการร้องเรียน'],
            [['tell_manager' => 'บอก'], 'tell_manager', 'ข้อมูลที่ส่งมาไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง'],
            [['details' => str_repeat('ก', 2001)], 'details', 'รายละเอียดยาวได้ไม่เกิน 2,000 ตัวอักษร'],
        ] as [$body, $field, $message]) {
            $this->complain($body)->assertStatus(422)->assertJsonPath('message', $message)->assertJsonStructure(['errors' => [$field]]);
        }

        // ครั้งที่ 6 ในนาทีเดียวกัน
        $this->complain()->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS');
        $this->assertSame(0, Ticket::count());
    }
}
