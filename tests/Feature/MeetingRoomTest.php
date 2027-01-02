<?php

namespace Tests\Feature;

use App\Models\LineOaSetting;
use App\Models\MeetingLimit;
use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ห้องประชุมไทยพร้อม: ใครเปิดห้องได้ ใครเข้าได้ และหัวห้องคุมไมค์ได้จริงที่รีเลย์
 */
class MeetingRoomTest extends TestCase
{
    use RefreshDatabase;

    private User $host;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'meeting.livekit.url' => 'wss://relay.example:8443',
            'meeting.livekit.api_url' => 'https://relay.example:8443',
            'meeting.livekit.key' => 'test-key',
            'meeting.livekit.secret' => str_repeat('s', 40),
        ]);
        Http::fake(['relay.example:8443/*' => Http::response(['participants' => []])]);
        $this->host = User::factory()->create(['role' => 'super_admin']);
        $this->member = User::factory()->create(['role' => 'user']);
    }

    /** @param array<string, mixed> $extra */
    private function room(array $extra = []): MeetingRoom
    {
        $this->actingAs($this->host)->post('/meeting', $extra + ['title' => 'ประชุมทีม', 'theme' => 'pavilion', 'allow_unmute' => 1, 'mute_on_join' => 1])
            ->assertRedirect(route('meeting.index'));

        return MeetingRoom::latest('id')->firstOrFail();
    }

    /** @return array<string, mixed> สิทธิ์ในบัตรเข้าห้อง */
    private function grant(string $token): array
    {
        return json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true)['video'];
    }

    public function test_only_super_admin_ceo_and_approved_zone_managers_see_the_menu_and_create_rooms(): void
    {
        $manager = User::factory()->create(['role' => 'user']);
        $ceo = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);
        // จองเขตไว้แล้วแต่บริษัทยังไม่อนุมัติ = ยังไม่ใช่ผู้จัดการเขต
        $waiting = User::factory()->create(['role' => 'user']);
        ZoneClaim::create(['user_id' => $waiting->id, 'amp_code' => '1001', 'pro_code' => '10']);
        Setting::set('zone_map.manager_user_ids', json_encode([$manager->id]), 'json');
        Setting::set('gp_split.ceo_user_id', $ceo->id);
        $menu = fn (User $user) => json_encode(app(MenuService::class)->getMenuForRole(str_contains($user->role, 'admin') ? 'admin' : 'user', $user));

        foreach ([$this->host, $manager, $ceo] as $user) {
            $this->actingAs($user)->get('/meeting')->assertOk()->assertSee('สร้างห้องใหม่');
            $this->assertStringContainsString('meeting.index', $menu($user));
        }
        foreach ([$this->member, $admin, $waiting] as $user) {
            $this->actingAs($user)->get('/meeting')->assertForbidden();
            $this->actingAs($user)->post('/meeting', ['title' => 'x', 'theme' => 'royal'])->assertForbidden();
            $this->assertStringNotContainsString('meeting.index', $menu($user));
        }
        $this->assertSame(0, MeetingRoom::count());
    }

    public function test_guest_is_sent_to_login_and_every_login_button_returns_to_the_room(): void
    {
        LineOaSetting::create(['login_channel_id' => '1234567890', 'channel_secret' => 'test-secret', 'redirect_uri' => url('/auth/line/callback'), 'is_active' => true]);
        Cache::forget('line_oa_settings');
        $room = $this->room();
        auth()->logout();
        $path = '/meeting/'.$room->code.'?openExternalBrowser=1';

        $this->get($path)->assertRedirect(route('login'));
        $this->get('/auth/line');
        $this->assertSame($path, session('line_login_redirect'));

        // หน้าอื่นที่ไม่ใช่ห้องประชุมยังกลับไปที่เดิมของระบบ
        session(['url.intended' => url('/user/wallet')]);
        $this->get('/auth/line');
        $this->assertNull(session('line_login_redirect'));
    }

    public function test_member_joins_and_the_relay_pass_follows_the_room_rules(): void
    {
        // ฐานจาก schema:dump ของ CI เริ่มต้นโดยยังไม่มีแถวตั้งค่า
        MeetingLimit::query()->whereKey(1)->delete();
        $room = $this->room();
        $this->actingAs($this->member)->get('/meeting/'.$room->code)->assertOk()->assertSee('data-theme="pavilion"', false);

        $pass = $this->postJson("/meeting/{$room->code}/join")->assertOk()->assertJson(['state' => 'admitted', 'role' => 'member'])->json();
        $grant = $this->grant($pass['token']);
        $this->assertSame($room->relayName(), $grant['room']);
        $this->assertSame(['microphone', 'camera'], $grant['canPublishSources']);

        $room->update(['allow_unmute' => false, 'allow_camera' => false]);
        $grant = $this->grant($this->postJson("/meeting/{$room->code}/join")->json('token'));
        $this->assertFalse($grant['canPublish']);

        $pass = $this->actingAs($this->host)->postJson("/meeting/{$room->code}/join")->assertOk()->json();
        $host = $this->grant($pass['token']);
        $this->assertContains('screen_share_audio', $host['canPublishSources']);
        $this->assertSame('open', $room->fresh()->status);
        $this->assertNull($room->fresh()->started_at);
        $this->assertFalse($room->participants()->whereNotNull('joined_at')->exists());

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*GetParticipant' => Http::response(['identity' => $pass['identity'], 'state' => 'ACTIVE'])]);
        $this->postJson("/meeting/{$room->code}/connected")->assertOk()->assertJson(['confirmed' => true]);
        $this->assertSame('live', $room->fresh()->status);
        $this->assertNotNull($room->participants()->where('role', 'host')->first()->joined_at);
    }

    public function test_waiting_room_deny_and_removed_people_need_approval(): void
    {
        $room = $this->room(['waiting_room' => 1]);
        $join = fn () => $this->actingAs($this->member)->postJson("/meeting/{$room->code}/join")->json('state');
        $this->assertSame('waiting', $join());
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/admit", ['allow' => true])->assertForbidden();

        $this->actingAs($this->host)->getJson("/meeting/{$room->code}/waiting")->assertJsonCount(1, 'waiting');
        $this->postJson("/meeting/{$room->code}/admit", ['allow' => true])->assertJson(['count' => 1]);
        $this->assertSame('admitted', $join());

        $person = MeetingParticipant::where('user_id', $this->member->id)->firstOrFail();
        $this->actingAs($this->host)->postJson("/meeting/{$room->code}/person/{$person->id}", ['action' => 'remove'])->assertOk();
        $this->assertSame('waiting', $join());
    }

    public function test_host_locks_microphones_for_everyone_and_lets_one_person_speak(): void
    {
        $room = $this->room();
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/join");
        $person = MeetingParticipant::where('user_id', $this->member->id)->firstOrFail();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            '*ListParticipants' => Http::response(['participants' => [
                ['identity' => $person->identity(), 'tracks' => [['sid' => 'TR_1', 'source' => 'MICROPHONE', 'muted' => false]]],
            ]]),
            '*' => Http::response([]),
        ]);

        $this->actingAs($this->host)->postJson("/meeting/{$room->code}/mute-all")->assertJson(['count' => 1]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'MutePublishedTrack') && $r['track_sid'] === 'TR_1' && $r['muted'] === true);

        $this->postJson("/meeting/{$room->code}/update", ['allow_unmute' => false])->assertJsonPath('room.allow_unmute', false);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'UpdateParticipant')
            && ! in_array('MICROPHONE', $r['permission']['can_publish_sources'] ?? ['MICROPHONE'], true));

        $this->postJson("/meeting/{$room->code}/person/{$person->id}", ['action' => 'allow_mic'])->assertOk();
        $this->assertTrue($person->fresh()->mic_allowed);
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/update", ['allow_unmute' => true])->assertForbidden();
    }

    /** @param array<int, array<string, mixed>> $people คนที่รีเลย์บอกว่าอยู่ในห้องตอนนี้ */
    private function online(array $people): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*ListParticipants' => Http::response(['participants' => $people]), '*' => Http::response([])]);
    }

    /** @return array<int, string> ชื่อบนรีเลย์ที่ถูกเชิญออก */
    private function kicked(): array
    {
        return Http::recorded(fn ($r) => str_ends_with($r->url(), 'RemoveParticipant'))->map(fn ($pair) => $pair[0]['identity'])->values()->all();
    }

    public function test_one_account_joins_from_several_devices_until_the_host_turns_it_off(): void
    {
        $room = $this->room(['multi_device' => 1]);
        $join = fn (string $device) => $this->actingAs($this->member)->postJson("/meeting/{$room->code}/join", ['device' => $device]);
        $first = $join('aaaaaaaa')->assertOk()->json('identity');
        $me = MeetingParticipant::where('user_id', $this->member->id)->firstOrFail();
        $host = MeetingParticipant::where('user_id', $this->host->id)->firstOrFail();
        $this->assertSame("p{$me->id}-aaaaaaaa", $first);

        // เปิดให้เข้าหลายเครื่อง: เครื่องที่สองได้ชื่อของตัวเอง เครื่องแรกไม่หลุด
        $this->online([['identity' => $first, 'tracks' => []]]);
        $this->assertSame("p{$me->id}-bbbbbbbb", $join('bbbbbbbb')->assertOk()->json('identity'));
        $this->assertSame([], $this->kicked());
        // รหัสเครื่องผิดรูปแบบ = ไม่เอามาต่อชื่อ
        $this->assertSame("p{$me->id}", $join('../p1')->json('identity'));

        // ปิดสวิตช์: เหลือเครื่องที่กดสั่ง และเครื่องที่กำลังใช้ไมค์อยู่
        $mic = [['sid' => 'TR_1', 'source' => 'MICROPHONE', 'muted' => false]];
        $this->online([
            ['identity' => "p{$host->id}-hhhhhhh1", 'joined_at' => '10', 'tracks' => $mic],
            ['identity' => "p{$host->id}-hhhhhhh2", 'joined_at' => '20', 'tracks' => []],
            ['identity' => "p{$me->id}-aaaaaaaa", 'joined_at' => '10', 'tracks' => []],
            ['identity' => "p{$me->id}-bbbbbbbb", 'joined_at' => '20', 'tracks' => $mic],
        ]);
        $this->actingAs($this->host)->postJson("/meeting/{$room->code}/update", ['multi_device' => false, 'device' => 'hhhhhhh2'])
            ->assertOk()->assertJsonPath('room.multi_device', false);
        $this->assertEqualsCanonicalizing(["p{$host->id}-hhhhhhh1", "p{$me->id}-aaaaaaaa"], $this->kicked());

        // ปิดอยู่: เข้าจากเครื่องใหม่ เครื่องเก่าออก และถามสถานะเฉย ๆ ต้องไม่เตะใคร
        $this->online([['identity' => "p{$me->id}-bbbbbbbb", 'tracks' => []]]);
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/join", ['check' => true])->assertExactJson(['state' => 'admitted']);
        $this->assertSame([], $this->kicked());
        $join('cccccccc')->assertOk();
        $this->assertSame(["p{$me->id}-bbbbbbbb"], $this->kicked());
    }

    public function test_host_commands_reach_every_device_and_devices_are_limited(): void
    {
        $room = $this->room(['multi_device' => 1]);
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/join", ['device' => 'aaaaaaaa']);
        $me = MeetingParticipant::where('user_id', $this->member->id)->firstOrFail();
        $mic = fn (string $sid) => [['sid' => $sid, 'source' => 'MICROPHONE', 'muted' => false]];
        // p{id}9 = อีกคนที่เลขขึ้นต้นเหมือนกัน ต้องไม่โดนไปด้วย
        $this->online([
            ['identity' => "p{$me->id}-aaaaaaaa", 'tracks' => $mic('TR_1')],
            ['identity' => "p{$me->id}-bbbbbbbb", 'tracks' => $mic('TR_2')],
            ['identity' => "p{$me->id}-cccccccc", 'tracks' => []],
            ['identity' => "p{$me->id}-dddddddd", 'tracks' => []],
            ['identity' => "p{$me->id}9-aaaaaaaa", 'tracks' => $mic('TR_9')],
        ]);

        $this->postJson("/meeting/{$room->code}/join", ['device' => 'eeeeeeee'])->assertStatus(409)->assertJson(['state' => 'error']);
        $this->postJson("/meeting/{$room->code}/join", ['device' => 'aaaaaaaa'])->assertOk();

        $this->actingAs($this->host)->postJson("/meeting/{$room->code}/person/{$me->id}", ['action' => 'mute'])->assertOk();
        $muted = Http::recorded(fn ($r) => str_ends_with($r->url(), 'MutePublishedTrack'))->map(fn ($pair) => $pair[0]['track_sid'])->values()->all();
        $this->assertEqualsCanonicalizing(['TR_1', 'TR_2'], $muted);

        $this->postJson("/meeting/{$room->code}/person/{$me->id}", ['action' => 'remove'])->assertOk();
        $this->assertCount(4, $this->kicked());
        $this->assertNotContains("p{$me->id}9-aaaaaaaa", $this->kicked());
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/join", ['check' => true])->assertJson(['state' => 'removed']);
    }

    /** @return array<int, array{0: string, 1: string}> ป้ายบันทึกที่สั่งไปที่รีเลย์ [เครื่องไหน, สถานะ] */
    private function marks(): array
    {
        return Http::recorded(fn ($r) => str_ends_with($r->url(), 'UpdateParticipant') && isset($r['attributes']['rec']))
            ->map(fn ($pair) => [$pair[0]['identity'], $pair[0]['attributes']['rec']])->values()->all();
    }

    public function test_recording_is_announced_to_the_room_and_only_moderators_control_it(): void
    {
        $room = $this->room();
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/join", ['device' => 'aaaaaaaa'])->assertOk();
        $me = MeetingParticipant::where('user_id', $this->member->id)->firstOrFail();
        $host = MeetingParticipant::where('user_id', $this->host->id)->firstOrFail();
        $hostPc = "p{$host->id}-hhhhhhh1";
        $memberPc = "p{$me->id}-aaaaaaaa";
        $record = fn (User $who, array $data) => $this->actingAs($who)->postJson("/meeting/{$room->code}/record", $data);

        // สมาชิกบันทึกไม่ได้ · เครื่องที่ยังไม่อยู่ในห้องบันทึกไม่ได้
        $this->online([['identity' => $hostPc], ['identity' => $memberPc]]);
        $record($this->member, ['state' => 'on', 'device' => 'aaaaaaaa'])->assertForbidden();
        $record($this->host, ['state' => 'on', 'device' => 'hhhhhhh9'])->assertStatus(409);
        $record($this->host, ['state' => 'off', 'device' => 'hhhhhhh9'])->assertOk();
        $record($this->host, ['state' => 'nonsense', 'device' => 'hhhhhhh1'])->assertUnprocessable();
        $this->assertSame([], $this->marks());

        // เริ่ม พัก ต่อ หยุด = ป้ายของเครื่องที่บันทึกเปลี่ยนตาม
        foreach (['on', 'paused', 'on', 'off'] as $state) {
            $record($this->host, ['state' => $state, 'device' => 'hhhhhhh1'])->assertOk();
        }
        $this->assertSame([[$hostPc, 'on'], [$hostPc, 'paused'], [$hostPc, 'on'], [$hostPc, '']], $this->marks());

        // ผู้ช่วยกำลังบันทึกอยู่: หัวห้องเริ่มซ้อนไม่ได้ แต่สั่งพักหรือหยุดแทนได้ · ผู้ช่วยสั่งเครื่องหัวห้องไม่ได้
        $me->update(['role' => 'cohost']);
        $this->online([['identity' => $hostPc], ['identity' => $memberPc, 'attributes' => ['rec' => 'on']]]);
        $record($this->host, ['state' => 'on', 'device' => 'hhhhhhh1'])->assertStatus(409);
        $record($this->member, ['state' => 'off', 'device' => 'aaaaaaaa', 'who' => $hostPc])->assertForbidden();
        $record($this->host, ['state' => 'paused', 'who' => $memberPc])->assertOk();
        $record($this->host, ['state' => 'off', 'who' => 'p999999-aaaaaaaa'])->assertForbidden();
        $this->assertSame([[$memberPc, 'paused']], $this->marks());

        // ปลดจากผู้ช่วย = หยุดบันทึกทันที
        $this->actingAs($this->host)->postJson("/meeting/{$room->code}/person/{$me->id}", ['action' => 'uncohost'])->assertOk();
        $this->assertContains([$memberPc, ''], $this->marks());
        $record($this->member, ['state' => 'on', 'device' => 'aaaaaaaa'])->assertForbidden();
    }

    public function test_recording_does_not_start_when_the_room_cannot_be_told(): void
    {
        $room = $this->room();
        $host = MeetingParticipant::where('user_id', $this->host->id)->firstOrFail();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            '*ListParticipants' => Http::response(['participants' => [['identity' => "p{$host->id}-hhhhhhh1"]]]),
            '*' => Http::response(['msg' => 'down'], 503),
        ]);
        $this->actingAs($this->host)->postJson("/meeting/{$room->code}/record", ['state' => 'on', 'device' => 'hhhhhhh1'])
            ->assertStatus(409)->assertJsonStructure(['message']);
    }

    public function test_host_turns_the_spotlight_on_for_the_whole_room(): void
    {
        $room = $this->room();
        $this->assertFalse($room->fresh()->sharedState()['spotlight']);
        $this->postJson("/meeting/{$room->code}/update", ['spotlight' => true])->assertOk()->assertJsonPath('room.spotlight', true);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'UpdateRoomMetadata') && str_contains($r['metadata'], '"spotlight":true'));
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/update", ['spotlight' => false])->assertForbidden();
        $this->assertTrue($room->fresh()->spotlight);
    }

    public function test_host_shows_youtube_clips_and_shuffle_moves_on_once_per_round(): void
    {
        $feed = fn (string ...$ids) => Http::response('<feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
            .implode('', array_map(fn ($id) => "<entry><yt:videoId>$id</yt:videoId><title>คลิป $id</title></entry>", $ids)).'</feed>');
        Http::fake([
            '*playlist_id=*EfNuxMsSvg8OTUzo53yIYg' => $feed('metalx00001', 'metalx00002'),
            '*playlist_id=*' => $feed('thaipro0001'),
            '*oembed*' => Http::response('Unauthorized', 401),
        ]);
        $room = $this->room();
        $send = fn (array $data) => $this->actingAs($this->host)->postJson("/meeting/{$room->code}/clip", $data);

        $list = collect($this->actingAs($this->host)->getJson("/meeting/{$room->code}/clips")->assertOk()->json('clips'));
        $this->assertSame('metalx', $list->firstWhere('id', 'metalx00001')['channel']);
        $this->assertSame('thaiprompt', $list->firstWhere('id', 'thaipro0001')['channel']);

        // สุ่มเฉพาะช่องที่เลือก ไม่ซ้ำจนครบ และสองเครื่องแจ้งว่าจบพร้อมกัน เลื่อนแค่ครั้งเดียว
        $first = $send(['action' => 'shuffle', 'channel' => 'metalx'])->assertOk()->json('room.clip');
        $this->assertArrayNotHasKey('seen', $first);
        $second = $send(['action' => 'next', 'seq' => $first['seq']])->json('room.clip');
        $this->assertEqualsCanonicalizing(['metalx00001', 'metalx00002'], [$first['id'], $second['id']]);
        $this->assertSame($second['seq'], $send(['action' => 'next', 'seq' => $first['seq']])->json('room.clip.seq'));

        $this->travel(10)->seconds();
        $this->assertEqualsWithDelta(10, $send(['action' => 'pause'])->json('room.clip.pos'), 1.5);

        $send(['action' => 'play', 'link' => 'https://example.com/a'])->assertStatus(422);
        $send(['action' => 'play', 'link' => 'https://youtu.be/blocked0001'])->assertStatus(422);
        $this->assertSame('thaipro0001', $send(['action' => 'play', 'link' => 'https://youtu.be/thaipro0001?si=x'])->assertOk()->json('room.clip.id'));
        $this->assertNull($send(['action' => 'stop'])->assertOk()->json('room.clip'));

        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/clip", ['action' => 'shuffle'])->assertForbidden();
    }

    public function test_slides_are_private_to_the_room_and_deleted_when_it_ends(): void
    {
        Storage::fake('local');
        $room = $this->room();
        $pdf = UploadedFile::fake()->createWithContent('แผนงาน.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->actingAs($this->host)->post("/meeting/{$room->code}/slides", ['file' => $pdf], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('room.slides.showing', true);
        $path = $room->fresh()->slides_path;
        Storage::disk('local')->assertExists($path);

        $this->actingAs($this->member)->get("/meeting/{$room->code}/slides")->assertForbidden();
        $this->postJson("/meeting/{$room->code}/join");
        $this->get("/meeting/{$room->code}/slides")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->postJson("/meeting/{$room->code}/end")->assertForbidden();

        $this->actingAs($this->host)->postJson("/meeting/{$room->code}/end")->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->actingAs($this->member)->postJson("/meeting/{$room->code}/join")->assertJson(['state' => 'ended']);
    }
}
