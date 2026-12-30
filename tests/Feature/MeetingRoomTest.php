<?php

namespace Tests\Feature;

use App\Models\LineOaSetting;
use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Models\Setting;
use App\Models\User;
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
        $this->host = User::factory()->create(['role' => 'admin']);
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

    public function test_only_admin_ceo_and_keymen_see_the_menu_and_create_rooms(): void
    {
        $keyman = User::factory()->create(['role' => 'user']);
        $ceo = User::factory()->create(['role' => 'user']);
        Setting::set('gp_split.keymen_user_ids', json_encode([$keyman->id]), 'json');
        Setting::set('gp_split.ceo_user_id', $ceo->id);

        foreach ([$this->host, $keyman, $ceo] as $user) {
            $this->actingAs($user)->get('/meeting')->assertOk()->assertSee('สร้างห้องใหม่');
            $this->assertStringContainsString('meeting', json_encode(app(MenuService::class)->getMenuForRole($user->role === 'admin' ? 'admin' : 'user', $user)));
        }
        $this->actingAs($this->member)->get('/meeting')->assertForbidden();
        $this->actingAs($this->member)->post('/meeting', ['title' => 'x', 'theme' => 'royal'])->assertForbidden();
        $this->assertStringNotContainsString('meeting.index', json_encode(app(MenuService::class)->getMenuForRole('user', $this->member)));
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
        $room = $this->room();
        $this->actingAs($this->member)->get('/meeting/'.$room->code)->assertOk()->assertSee('data-theme="pavilion"', false);

        $pass = $this->postJson("/meeting/{$room->code}/join")->assertOk()->assertJson(['state' => 'admitted', 'role' => 'member'])->json();
        $grant = $this->grant($pass['token']);
        $this->assertSame($room->relayName(), $grant['room']);
        $this->assertSame(['microphone', 'camera'], $grant['canPublishSources']);

        $room->update(['allow_unmute' => false, 'allow_camera' => false]);
        $grant = $this->grant($this->postJson("/meeting/{$room->code}/join")->json('token'));
        $this->assertFalse($grant['canPublish']);

        $host = $this->grant($this->actingAs($this->host)->postJson("/meeting/{$room->code}/join")->json('token'));
        $this->assertContains('screen_share_audio', $host['canPublishSources']);
        $this->assertSame('live', $room->fresh()->status);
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
