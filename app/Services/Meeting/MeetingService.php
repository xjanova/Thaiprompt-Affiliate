<?php

namespace App\Services\Meeting;

use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * กติกาห้องประชุม: ใครเข้าได้ ใครพูดได้ ใครแชร์ได้ และคำสั่งของหัวห้อง
 *
 * สิทธิ์เปิดไมค์ / กล้อง / แชร์หน้าจอ บังคับที่รีเลย์ (ไม่ใช่แค่ซ่อนปุ่ม)
 */
class MeetingService
{
    public function __construct(private readonly LiveKitClient $relay) {}

    /** @param array<string, mixed> $data */
    public function create(User $host, array $data): MeetingRoom
    {
        $room = MeetingRoom::create(array_merge($data, [
            'code' => $this->newCode(),
            'host_id' => $host->id,
            'status' => MeetingRoom::STATUS_OPEN,
        ]));
        $room->participants()->create(['user_id' => $host->id, 'role' => 'host', 'state' => MeetingParticipant::ADMITTED]);

        return $room;
    }

    public function participantFor(MeetingRoom $room, User $user): ?MeetingParticipant
    {
        return $room->participants()->where('user_id', $user->id)->first();
    }

    /** ขอเข้าห้อง: ได้สถานะเข้าได้เลย หรือรอหัวห้องอนุมัติ */
    public function ask(MeetingRoom $room, User $user): MeetingParticipant
    {
        $existing = $this->participantFor($room, $user);
        if ($existing && ($existing->state === MeetingParticipant::ADMITTED || $existing->isModerator())) {
            return $existing;
        }

        // ถูกเชิญออก/ถูกปฏิเสธแล้วขอใหม่ = ต้องรออนุมัติเสมอ
        $turnedAway = $existing && in_array($existing->state, [MeetingParticipant::DENIED, MeetingParticipant::REMOVED], true);
        $state = ($room->waiting_room || $room->locked || $turnedAway) ? MeetingParticipant::WAITING : MeetingParticipant::ADMITTED;

        return MeetingParticipant::updateOrCreate(
            ['meeting_room_id' => $room->id, 'user_id' => $user->id],
            ['state' => $state, 'asked_at' => now()]
        );
    }

    /**
     * บัตรเข้าห้องของผู้ที่ได้รับอนุญาตแล้ว
     *
     * @return array{url: string, token: string, identity: string}
     */
    public function pass(MeetingRoom $room, MeetingParticipant $participant, User $user): array
    {
        $this->ensureRelayRoom($room);

        if ($room->status === MeetingRoom::STATUS_OPEN && $participant->isModerator()) {
            $room->update(['status' => MeetingRoom::STATUS_LIVE, 'started_at' => $room->started_at ?? now()]);
        }
        $participant->forceFill(['joined_at' => $participant->joined_at ?? now()])->save();

        $grant = array_merge(['roomJoin' => true, 'room' => $room->relayName()], $this->permissions($room, $participant));

        return [
            'url' => $this->relay->url(),
            'identity' => $participant->identity(),
            'token' => $this->relay->token($participant->identity(), $grant, [
                'name' => $this->displayName($user),
                'metadata' => (string) json_encode([
                    'role' => $participant->role,
                    'avatar' => $user->profile_picture_url,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]),
        ];
    }

    /**
     * สิทธิ์จริงของคนหนึ่งคนตามกติกาห้องตอนนี้ (รูปแบบเดียวกับ video grant ของ LiveKit)
     *
     * @return array<string, mixed>
     */
    public function permissions(MeetingRoom $room, MeetingParticipant $participant): array
    {
        $moderator = $participant->isModerator();
        $sources = [];
        if ($moderator || ($participant->mic_allowed ?? $room->allow_unmute)) {
            $sources[] = 'microphone';
        }
        if ($moderator || $room->allow_camera) {
            $sources[] = 'camera';
        }
        if ($moderator || ($participant->share_allowed ?? $room->allow_share)) {
            array_push($sources, 'screen_share', 'screen_share_audio');
        }

        return [
            'canSubscribe' => true,
            'canPublish' => $sources !== [],
            'canPublishSources' => $sources,
            'canPublishData' => $moderator || $room->allow_chat,
            'canUpdateOwnMetadata' => false,
        ];
    }

    /**
     * ปรับธีม/สวิตช์ของห้อง แล้วให้ทุกคนในห้องได้ค่าใหม่ทันที
     *
     * @param  array<string, mixed>  $changes
     */
    public function updateRoom(MeetingRoom $room, array $changes): void
    {
        $room->update($changes);
        $this->publishState($room);

        if (array_intersect(array_keys($changes), ['allow_unmute', 'allow_camera', 'allow_share', 'allow_chat']) !== []) {
            // เปลี่ยนกติกาทั้งห้อง = ยกเลิกสิทธิ์รายคนของเรื่องนั้น ไม่ให้ค้างจากรอบก่อน
            if (array_key_exists('allow_unmute', $changes)) {
                $room->participants()->update(['mic_allowed' => null]);
            }
            if (array_key_exists('allow_share', $changes)) {
                $room->participants()->update(['share_allowed' => null]);
            }
            $this->refreshPermissions($room);
        }
    }

    /** ส่งสถานะห้องล่าสุดให้ทุกคน (รีเลย์ล่ม/ยังไม่มีใครเข้า = ข้าม คนเข้าใหม่ได้ค่าจากฐานข้อมูลอยู่แล้ว) */
    public function publishState(MeetingRoom $room): void
    {
        $this->quietly(fn () => $this->relay->call('UpdateRoomMetadata', $room->relayName(), [
            'room' => $room->relayName(),
            'metadata' => (string) json_encode($room->sharedState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]));
    }

    /** ตั้งสิทธิ์ใหม่ให้คนที่อยู่ในห้องตามกติกาล่าสุด (ทั้งห้อง หรือคนเดียว) */
    public function refreshPermissions(MeetingRoom $room, ?MeetingParticipant $only = null): void
    {
        $online = $only ? [$only->identity()] : array_column($this->online($room), 'identity');
        $bodies = $room->participants()
            ->when($only, fn ($q) => $q->whereKey($only->id))
            ->where('state', MeetingParticipant::ADMITTED)
            ->get()
            ->filter(fn (MeetingParticipant $p) => in_array($p->identity(), $online, true))
            ->map(fn (MeetingParticipant $p) => [
                'room' => $room->relayName(),
                'identity' => $p->identity(),
                'permission' => $this->relayPermission($this->permissions($room, $p)),
            ])->values()->all();

        $this->quietly(fn () => $this->relay->callMany('UpdateParticipant', $room->relayName(), $bodies));
    }

    /** ปิดไมค์ทุกคนตอนนี้ ยกเว้นหัวห้องและผู้ช่วย — คืนจำนวนไมค์ที่ปิด */
    public function muteAll(MeetingRoom $room): int
    {
        $moderators = $room->participants()->whereIn('role', ['host', 'cohost'])->get()
            ->map(fn (MeetingParticipant $p) => $p->identity())->all();
        $bodies = [];
        foreach ($this->online($room) as $person) {
            if (! in_array($person['identity'] ?? '', $moderators, true)) {
                array_push($bodies, ...$this->muteBodies($room, $person));
            }
        }

        return $bodies === [] ? 0 : $this->relay->callMany('MutePublishedTrack', $room->relayName(), $bodies);
    }

    /** ปิดไมค์คนเดียว */
    public function mute(MeetingRoom $room, MeetingParticipant $target): void
    {
        foreach ($this->online($room) as $person) {
            if (($person['identity'] ?? '') === $target->identity()) {
                $this->relay->callMany('MutePublishedTrack', $room->relayName(), $this->muteBodies($room, $person));
            }
        }
    }

    /** ให้/ยกเลิกสิทธิ์พูดหรือแชร์ของคนเดียว */
    public function permit(MeetingRoom $room, MeetingParticipant $target, string $what, bool $allowed): void
    {
        $target->update([$what === 'share' ? 'share_allowed' : 'mic_allowed' => $allowed]);
        $this->refreshPermissions($room, $target);
        if ($what === 'mic') {
            $this->hand($room, $target, false);
        }
    }

    /** ยกมือ/เอามือลง — เก็บเป็น attribute ของคนนั้น คนเข้าทีหลังจึงเห็นด้วย */
    public function hand(MeetingRoom $room, MeetingParticipant $participant, bool $up): void
    {
        $this->quietly(fn () => $this->relay->call('UpdateParticipant', $room->relayName(), [
            'room' => $room->relayName(),
            'identity' => $participant->identity(),
            'attributes' => ['hand' => $up ? (string) time() : ''],
        ]));
    }

    /** เชิญออกจากห้อง */
    public function remove(MeetingRoom $room, MeetingParticipant $target): void
    {
        $target->update(['state' => MeetingParticipant::REMOVED, 'mic_allowed' => null, 'share_allowed' => null]);
        $this->quietly(fn () => $this->relay->call('RemoveParticipant', $room->relayName(), [
            'room' => $room->relayName(),
            'identity' => $target->identity(),
        ]));
    }

    /** ตั้ง/ปลดผู้ช่วยหัวห้อง */
    public function setCohost(MeetingRoom $room, MeetingParticipant $target, bool $on): void
    {
        $target->update(['role' => $on ? 'cohost' : 'member', 'mic_allowed' => null, 'share_allowed' => null]);
        $target->loadMissing('user');
        $this->quietly(fn () => $this->relay->call('UpdateParticipant', $room->relayName(), [
            'room' => $room->relayName(),
            'identity' => $target->identity(),
            'metadata' => (string) json_encode([
                'role' => $target->role,
                'avatar' => $target->user?->profile_picture_url,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'permission' => $this->relayPermission($this->permissions($room, $target)),
        ]));
    }

    /** เก็บสไลด์ PDF ไว้ในที่ส่วนตัว แล้วเปิดให้ทั้งห้องเห็นหน้าแรก */
    public function storeSlides(MeetingRoom $room, UploadedFile $file): void
    {
        $old = $room->slides_path;
        $path = $file->storeAs('meetings/'.$room->id, bin2hex(random_bytes(12)).'.pdf', 'local');
        $this->updateRoom($room, [
            'slides_path' => $path,
            'slides_name' => mb_substr($file->getClientOriginalName(), 0, 150),
            'slides_page' => 1,
            'slides_showing' => true,
        ]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    /** จบประชุม: ปิดห้องบนรีเลย์ ทุกคนหลุดพร้อมกัน แล้วลบไฟล์สไลด์ */
    public function end(MeetingRoom $room): void
    {
        $slides = $room->slides_path;
        $room->update([
            'status' => MeetingRoom::STATUS_ENDED, 'ended_at' => now(),
            'slides_path' => null, 'slides_name' => null, 'slides_showing' => false,
        ]);
        $this->quietly(fn () => $this->relay->call('DeleteRoom', $room->relayName(), ['room' => $room->relayName()]));
        if ($slides) {
            Storage::disk('local')->delete($slides);
        }
    }

    /**
     * คนที่อยู่ในห้องบนรีเลย์ตอนนี้
     *
     * @return array<int, array<string, mixed>>
     */
    public function online(MeetingRoom $room): array
    {
        try {
            return $this->relay->call('ListParticipants', $room->relayName(), ['room' => $room->relayName()])['participants'] ?? [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public function displayName(User $user): string
    {
        $real = trim(($user->thai_first_name ?? '').' '.($user->thai_last_name ?? ''));

        return mb_substr($real !== '' ? $real : (string) $user->name, 0, 60) ?: 'สมาชิก';
    }

    private function ensureRelayRoom(MeetingRoom $room): void
    {
        $this->relay->call('CreateRoom', $room->relayName(), [
            'name' => $room->relayName(),
            'empty_timeout' => 600,
            'departure_timeout' => 60,
            'max_participants' => (int) config('meeting.max_participants'),
            'metadata' => (string) json_encode($room->sharedState(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array<int, array<string, mixed>>
     */
    private function muteBodies(MeetingRoom $room, array $person): array
    {
        $bodies = [];
        foreach ($person['tracks'] ?? [] as $track) {
            if (($track['source'] ?? '') === 'MICROPHONE' && empty($track['muted'])) {
                $bodies[] = [
                    'room' => $room->relayName(), 'identity' => $person['identity'], 'track_sid' => $track['sid'], 'muted' => true,
                ];
            }
        }

        return $bodies;
    }

    /**
     * แปลงสิทธิ์จากรูปแบบในบัตร เป็นรูปแบบของคำสั่ง UpdateParticipant
     *
     * @param  array<string, mixed>  $grant
     * @return array<string, mixed>
     */
    private function relayPermission(array $grant): array
    {
        return [
            'can_subscribe' => $grant['canSubscribe'],
            'can_publish' => $grant['canPublish'],
            'can_publish_data' => $grant['canPublishData'],
            'can_publish_sources' => array_map('strtoupper', $grant['canPublishSources']),
            'can_update_metadata' => false,
        ];
    }

    private function quietly(callable $do): void
    {
        try {
            $do();
        } catch (Throwable $e) {
            // ห้องยังไม่เปิดบนรีเลย์ (404) เป็นเรื่องปกติ
            if ($e->getCode() !== 404) {
                Log::warning('meeting relay: '.$e->getMessage());
            }
        }
    }

    private function newCode(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        do {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (MeetingRoom::where('code', $code)->exists());

        return $code;
    }
}
