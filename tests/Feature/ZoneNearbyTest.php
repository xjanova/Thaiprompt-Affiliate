<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Setting;
use App\Models\ShippingAddress;
use App\Models\Ticket;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\ZoneMapService;
use App\Services\ZoneNearbyService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ผู้จัดการเขตใกล้คุณ: ผู้ใช้ทั่วไปเห็นเฉพาะเขตรอบตัว แชทและร้องเรียนได้ (เจ้าของสั่ง 2026-12-25)
 */
class ZoneNearbyTest extends TestCase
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
        $this->near = User::factory()->create(['role' => 'user', 'name' => 'บัญชีคนใกล้']);
        $this->far = User::factory()->create(['role' => 'user', 'name' => 'บัญชีคนไกล']);
        $this->member = User::factory()->create(['role' => 'user', 'name' => 'สมาชิกทั่วไป']);
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->near->id, $this->far->id]), 'json', 'zone_map');
        $this->claim($this->near, 'ผจก.แม่ริม', self::HERE);
        $this->claim($this->far, 'ผจก.พระนคร', '1001', '1002');
    }

    private function claim(User $user, string $name, string ...$codes): void
    {
        ZoneManagerProfile::firstOrCreate(['user_id' => $user->id], ['display_name' => $name, 'color' => '#A855F7']);
        foreach ($codes as $code) {
            ZoneClaim::create(['user_id' => $user->id, 'amp_code' => $code, 'pro_code' => substr($code, 0, 2)]);
        }
    }

    private function livesInMaeRim(): void
    {
        ShippingAddress::create([
            'user_id' => $this->member->id, 'recipient_name' => 'ผู้รับ', 'phone_number' => '0800000000', 'address_line_1' => '1 ม.1',
            'sub_district' => '-', 'district' => 'แม่ริม', 'province' => 'เชียงใหม่', 'postal_code' => '50180', 'country' => 'TH', 'is_default' => true,
        ]);
    }

    private function find(array $body = []): array
    {
        return $this->actingAs($this->member)->postJson(route('user.zone-map.nearby'), $body)->assertOk()->json('data');
    }

    private function complain(array $body = [])
    {
        return $this->actingAs($this->member)->postJson(route('user.zone-map.complaints'), $body + [
            'amp_code' => self::HERE, 'topic' => 'shop', 'details' => 'ร้านปิดก่อนเวลาที่แจ้งไว้ทุกวัน',
        ]);
    }

    public function test_members_get_the_nearby_page_and_managers_keep_the_full_map(): void
    {
        $this->actingAs($this->member)->get(route('user.zone-map.index'))->assertOk()
            ->assertSee('ผู้จัดการเขตใกล้คุณ')->assertSee('ใช้ตำแหน่งตอนนี้')->assertDontSee('เปิดแผนที่จองเขต')
            ->assertDontSee('ผจก.พระนคร');

        $this->actingAs($this->near)->get(route('user.zone-map.index'))->assertOk()
            ->assertSee('ผู้จัดการเขตทั่วประเทศ')->assertDontSee('รายงานเขต');
    }

    public function test_the_current_position_decides_the_zones(): void
    {
        $this->livesInMaeRim();
        // ยืนอยู่แถวสนามหลวง แม้ที่อยู่จะเป็นเชียงใหม่
        $data = $this->find(['lat' => 13.7563, 'lng' => 100.4930]);

        $this->assertSame(['ok', 'gps', '1001'], [$data['status'], $data['from'], $data['here']]);
        $this->assertCount(ZoneNearbyService::NEIGHBOURS + 1, $data['zones']);
        $this->assertSame('1001', $data['zones'][0]['code']);
        $this->assertSame($this->far->id, $data['zones'][0]['manager']);
        $this->assertSame(['ผจก.พระนคร'], array_column($data['managers'], 'name'));
    }

    public function test_without_a_position_it_uses_the_picked_district_then_the_own_address(): void
    {
        $this->assertSame('need_place', $this->find()['status']);

        $this->livesInMaeRim();
        $home = $this->find();
        $this->assertSame(['address', self::HERE], [$home['from'], $home['here']]);
        $this->assertSame(['ผจก.แม่ริม'], array_column($home['managers'], 'name'));

        $picked = $this->find(['amp_code' => '1002']);
        $this->assertSame(['picked', '1002'], [$picked['from'], $picked['here']]);
    }

    public function test_only_public_details_of_nearby_managers_are_sent(): void
    {
        $this->near->forceFill(['phone' => '0812345678'])->save();
        $body = $this->actingAs($this->member)->postJson(route('user.zone-map.nearby'), ['amp_code' => self::HERE])->assertOk()->getContent();

        foreach (['0812345678', $this->near->email, 'บัญชีคนไกล', 'ผจก.พระนคร'] as $secret) {
            $this->assertStringNotContainsString(json_encode($secret, JSON_UNESCAPED_UNICODE), json_encode(json_decode($body), JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_outside_thailand_and_bad_input(): void
    {
        $this->assertSame('outside', $this->find(['lat' => 35.68, 'lng' => 139.76])['status']);
        $this->actingAs($this->member)->postJson(route('user.zone-map.nearby'), ['lat' => 999, 'lng' => 100])->assertUnprocessable();
        $this->actingAs($this->member)->postJson(route('user.zone-map.nearby'), ['amp_code' => 'x'])->assertUnprocessable();
        auth()->logout();
        $this->postJson(route('user.zone-map.nearby'), ['amp_code' => self::HERE])->assertUnauthorized();
    }

    public function test_the_whole_country_is_closed_to_members_unless_booking_is_open_to_all(): void
    {
        $this->actingAs($this->member)->getJson(route('user.zone-map.data'))->assertForbidden();

        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ
        $this->livesInMaeRim();
        $this->get(route('user.zone-map.index'))->assertOk()->assertSee('เปิดแผนที่จองเขต');
        $this->get(route('user.zone-map.index', ['view' => 'book']))->assertOk()->assertSee('จองพื้นที่นี้');

        // เห็นว่าเขตไกล ๆ มีคนดูแลแล้ว แต่ไม่รู้ว่าใคร
        $res = $this->getJson(route('user.zone-map.data'))->assertOk();
        $this->assertSame($this->near->id, $res->json('data.claims.'.self::HERE));
        $this->assertSame(ZoneNearbyService::HIDDEN_ID, $res->json('data.claims.1001'));
        $this->assertSame(['ผจก.แม่ริม', 'มีผู้ดูแลแล้ว'], array_column($res->json('data.managers'), 'name'));
        $this->assertNotContains($this->far->id, array_column($res->json('data.managers'), 'id'));
        $this->assertSame(2, $res->json('data.managers.1.count'));
    }

    public function test_the_app_gets_the_same_limits(): void
    {
        $this->livesInMaeRim();
        Sanctum::actingAs($this->member);
        $data = $this->getJson('/api/v1/zone-map')->assertOk()->json('data');
        $this->assertSame(ZoneNearbyService::HIDDEN_ID, $data['claims']['1001']);
        $this->assertSame($this->near->id, $data['claims'][self::HERE]);

        Sanctum::actingAs($this->near);
        $this->assertSame($this->far->id, $this->getJson('/api/v1/zone-map')->json('data.claims.1001'));
    }

    public function test_a_member_who_booked_is_no_longer_a_visitor(): void
    {
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ
        $service = app(ZoneNearbyService::class);
        $this->assertTrue($service->isVisitor($this->member));

        $this->claim($this->member, 'คนใหม่', '5008');
        $this->assertFalse($service->isVisitor($this->member));
    }

    public function test_a_chat_link_opens_only_real_zone_managers(): void
    {
        $this->actingAs($this->member)->get(route('user.zone-map.index', ['chat' => $this->near->id]))->assertOk()->assertViewHas('chatPeer', fn ($p) => $p['id'] === $this->near->id && $p['name'] === 'ผจก.แม่ริม');
        $stranger = User::factory()->create(['role' => 'user']);
        $this->get(route('user.zone-map.index', ['chat' => $stranger->id]))->assertOk()->assertViewHas('chatPeer', null);
    }

    public function test_a_complaint_becomes_a_ticket_and_stays_with_the_team(): void
    {
        $res = $this->complain()->assertOk()->assertJson(['success' => true, 'manager' => null]);

        $ticket = Ticket::sole();
        $this->assertSame($this->member->id, $ticket->user_id);
        $this->assertSame($ticket->ticket_number, $res->json('ticket_number'));
        $this->assertStringContainsString('แม่ริม', $ticket->subject);
        $this->assertStringContainsString('ร้านปิดก่อนเวลา', $ticket->description);
        $this->assertSame(0, ZoneMessage::count());
        $this->get($res->json('ticket_url'))->assertOk()->assertSee('ร้านปิดก่อนเวลา');
    }

    public function test_the_manager_hears_about_it_only_when_the_member_asks(): void
    {
        $this->complain(['tell_manager' => true])->assertOk()->assertJson(['manager' => 'ผจก.แม่ริม']);
        $message = ZoneMessage::sole();
        $this->assertSame([$this->member->id, $this->near->id], [$message->sender_id, $message->recipient_id]);
        $this->assertStringContainsString('ร้านปิดก่อนเวลา', $message->body);
    }

    public function test_a_complaint_about_the_manager_never_reaches_the_manager(): void
    {
        $this->complain(['topic' => 'manager', 'tell_manager' => true])->assertOk()->assertJson(['manager' => null]);
        $this->assertSame(1, Ticket::count());
        $this->assertSame(0, ZoneMessage::count());
    }

    public function test_sending_twice_keeps_one_ticket(): void
    {
        $first = $this->complain(['tell_manager' => true])->json('ticket_number');
        $this->assertSame($first, $this->complain(['tell_manager' => true])->assertOk()->json('ticket_number'));
        $this->assertSame(1, Ticket::count());
        $this->assertSame(1, ZoneMessage::count());
    }

    public function test_an_unmanaged_zone_still_accepts_complaints_and_bad_input_is_explained(): void
    {
        $this->complain(['amp_code' => '5008', 'tell_manager' => true])->assertOk()->assertJson(['manager' => null]);
        $this->complain(['details' => 'สั้น'])->assertUnprocessable()->assertJsonValidationErrors('details');
        $this->complain(['topic' => 'hack'])->assertUnprocessable()->assertJsonValidationErrors('topic');
        $this->complain(['amp_code' => '9999'])->assertUnprocessable()->assertJsonValidationErrors('amp_code');
        $this->assertSame(1, Ticket::count());
    }

    /**
     * ฐานข้อมูลล้มตอนบันทึก: ข้อความของ QueryException มีค่าจริงทั้งคำสั่ง เรื่องที่ร้องเรียนต้องไม่ไปอยู่ใน log
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failingSteps')]
    public function test_a_database_failure_never_writes_the_complaint_to_the_log(string $model, int $status, string $marker): void
    {
        $secret = 'ร้านปิดก่อนเวลา เบอร์ผม 0891234567';
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $m) use (&$logged) {
            $logged[] = $m->message.' '.json_encode($m->context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        });
        $model::creating(function ($row) {
            $values = array_map(fn ($v) => is_scalar($v) ? $v : null, array_values($row->getAttributes()));
            throw new QueryException('mysql', 'insert into '.$row->getTable().' values ('.implode(', ', array_fill(0, count($values), '?')).')', $values, new \PDOException('gone away'));
        });

        $this->complain(['details' => $secret, 'tell_manager' => true])->assertStatus($status);

        $all = implode("\n", $logged);
        $this->assertStringContainsString($marker, $all, 'ยังต้องรู้ว่าล้มตรงไหน');
        $this->assertStringContainsString('insert into '.(new $model)->getTable(), $all);
        $this->assertStringNotContainsString('0891234567', $all);
        $this->assertStringNotContainsString('ร้านปิดก่อนเวลา', $all);
    }

    public static function failingSteps(): array
    {
        return [
            'บันทึกตั๋วไม่ได้' => [Ticket::class, 500, 'ZoneComplaint: submit failed'],
            'ส่งเข้าแชทไม่ได้ เรื่องยังถึงทีมงาน' => [ZoneMessage::class, 200, 'ZoneComplaint: tell manager failed'],
            'แจ้งเตือนไม่ได้ เรื่องยังถึงทีมงาน' => [Notification::class, 200, 'ZoneMap: notify new chat message failed'],
        ];
    }

    public function test_the_position_is_hidden_from_error_traces(): void
    {
        ini_set('zend.exception_ignore_args', '0');
        $this->mock(ZoneMapService::class)->shouldReceive('amphoeIndexOrFail', 'visibleClaims', 'isApproved', 'canManage')->andReturnUsing(fn () => throw new \RuntimeException('ล้ม'));

        try {
            app(ZoneNearbyService::class)->find($this->member, 18.912345, 98.945678);
            $this->fail('ต้องล้ม');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('ZoneNearbyService->find(', $e->getTraceAsString());
            $this->assertStringNotContainsString('18.912345', $e->getTraceAsString());
            $this->assertStringNotContainsString('98.945678', $e->getTraceAsString());
        } finally {
            ini_restore('zend.exception_ignore_args');
        }
    }
}
