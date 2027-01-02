<?php

namespace App\Services\Meeting;

use App\Models\MeetingLimit;
use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Models\MeetingVote;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * กติกาห้องประชุม: ใครเข้าได้ ใครพูดได้ ใครแชร์ได้ และคำสั่งของหัวห้อง
 *
 * สิทธิ์เปิดไมค์ / กล้อง / แชร์หน้าจอ บังคับที่รีเลย์ (ไม่ใช่แค่ซ่อนปุ่ม)
 */
class MeetingService
{
    /** หนึ่งไอดีเปิดห้องพร้อมกันได้มากสุดกี่เครื่อง (กันคนเดียวกินที่ทั้งห้อง) */
    public const MAX_DEVICES = 4;

    // อายุบัตรครั้งแรกต้องเท่ากับช่วงที่กันเก้าอี้ให้เครื่องที่กำลังเชื่อมต่อ
    private const SEAT_SECONDS = 90;

    public function __construct(private readonly LiveKitClient $relay) {}

    /** @param array<string, mixed> $data */
    public function create(User $host, array $data): MeetingRoom
    {
        return DB::transaction(function () use ($host, $data) {
            // ทั้งการจองและการแก้โควตาใช้แถวเดียวกัน กันการจองช่องสุดท้ายพร้อมกัน
            $limit = MeetingLimit::current(true);
            $day = CarbonImmutable::parse($data['starts_at'] ?? null)->startOfDay();
            if (MeetingRoom::scheduledBetween($day, $day->addDay())->count() >= $limit->daily_rooms) {
                throw ValidationException::withMessages(['starts_at' => 'วันนี้เต็มแล้ว เลือกวันอื่นในปฏิทิน']);
            }
            if (($data['expected_people'] ?? 1) > $limit->people()) {
                throw ValidationException::withMessages(['expected_people' => 'รองรับได้สูงสุด '.$limit->people().' คนต่อห้อง']);
            }

            $room = MeetingRoom::create(array_merge($data, [
                'code' => $this->newCode(),
                'host_id' => $host->id,
                'status' => MeetingRoom::STATUS_OPEN,
            ]));
            $room->participants()->create(['user_id' => $host->id, 'role' => 'host', 'state' => MeetingParticipant::ADMITTED]);

            return $room;
        });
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
    public function pass(MeetingRoom $room, MeetingParticipant $participant, User $user, ?string $device = null): array
    {
        $limit = MeetingLimit::current();
        $check = function (MeetingRoom $current) use ($limit, $participant): void {
            abort_if($current->isEnded() || $current->isClosing() || $participant->state !== MeetingParticipant::ADMITTED, 409, 'เข้าห้องนี้ไม่ได้แล้ว');
            abort_if($current->starts_at?->isFuture(), 409, 'ยังไม่ถึงเวลานัด');
            abort_if($current->bookingExpired(), 409, 'เลยวันจองแล้ว กรุณาจองห้องใหม่');
            abort_if($limit->paused, 409, 'ผู้ดูแลพักการเข้าห้องชั่วคราว');
        };
        $check($room->refresh());

        // ถามรีเลย์ก่อนล็อกแถว: คนเข้าพร้อมกันหลายสิบคนจึงไม่ต้องต่อคิวรอเครือข่ายทีละคน
        // คนที่เข้ามาหลังรายชื่อนี้ยังถูกนับ เพราะ seat_until กันที่ไว้ให้แล้ว
        $online = $this->online($room, true);
        // ห้ามสร้างห้องเมื่อเลยวันจอง แม้ฐานข้อมูลจะค้างสถานะ live
        if ($online === [] && ! $room->pastBookingDay()) {
            $this->ensureRelayRoom($room, $limit->people());
        }

        [$room, $until, $kick] = DB::transaction(function () use ($room, $participant, $device, $limit, $check, $online) {
            $current = MeetingRoom::lockForUpdate()->findOrFail($room->id);
            $participant->refresh();
            $check($current);
            $kick = [];
            $active = $this->activeIds($online);
            abort_if($current->bookingExpired($active !== []), 409, 'เลยวันจองและไม่มีผู้ประชุมอยู่แล้ว กรุณาจองห้องใหม่');
            if ($active && ! $current->started_at) {
                $this->recordAttendance($current, $active);
            }
            $devices = collect(array_column($online, 'identity'))
                ->groupBy(fn (string $identity) => MeetingParticipant::idFromIdentity($identity))->forget(0);
            if (! $devices->has($participant->id)) {
                // กันที่ผู้จัดเมื่อรับแขก แต่ผู้จัดที่ยังไม่ได้เข้าต้องผ่านเพดานใหม่ด้วย
                $reserved = $current->participants()->whereKeyNot($participant->id)
                    ->where(fn ($q) => $q->where('seat_until', '>', now())->orWhere('role', 'host'))->pluck('id');
                abort_if($devices->keys()->merge($reserved)->unique()->count() >= $limit->people(), 409, 'ห้องเต็มแล้ว ลองเข้ามาใหม่เมื่อมีที่ว่าง');
            } else {
                $others = $devices->get($participant->id)->diff([$participant->identity($device)])->values()->all();
                if (! $current->multi_device) {
                    $kick = $others;
                } else {
                    abort_if(count($others) >= self::MAX_DEVICES, 409, 'ไอดีนี้เข้าห้องครบ '.self::MAX_DEVICES.' เครื่องแล้ว ออกจากเครื่องอื่นก่อน');
                }
            }

            $until = now()->addSeconds(self::SEAT_SECONDS);
            if (! $current->pastBookingDay()) {
                $until = $until->min(($current->starts_at ?? $current->created_at)->copy()->startOfDay()->addDay());
            }
            $participant->forceFill(['seat_until' => $until])->save();

            return [$current, $until, $kick];
        });
        if ($kick !== []) {
            $this->kick($room, $kick);
        }

        $ttl = $until->timestamp - now()->timestamp;
        abort_if($ttl <= 0, 409, 'หมดเวลาเข้าห้องแล้ว');
        $grant = array_merge(['roomJoin' => true, 'room' => $room->relayName()], $this->permissions($room, $participant));

        return [
            'url' => $this->relay->url(),
            'identity' => $participant->identity($device),
            'token' => $this->relay->token($participant->identity($device), $grant, [
                'name' => $this->displayName($user),
                'metadata' => (string) json_encode([
                    'role' => $participant->role,
                    'avatar' => $user->profile_picture_url,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ], $ttl),
        ];
    }

    public function confirmConnection(MeetingRoom $room, MeetingParticipant $person, ?string $device): bool
    {
        if ($room->isEnded()) {
            return false;
        }
        if ($person->joined_at && $room->started_at) {
            return true;
        }
        $identity = $person->identity($device);
        try {
            $peer = $this->relay->call('GetParticipant', $room->relayName(), [
                'room' => $room->relayName(), 'identity' => $identity,
            ]);
        } catch (Throwable $e) {
            if ($e->getCode() !== 404) {
                report($e);
            }

            return false;
        }
        if (($peer['identity'] ?? null) !== $identity || ! $this->isActive($peer)) {
            return false;
        }

        return DB::transaction(function () use ($room, $person) {
            $current = MeetingRoom::lockForUpdate()->findOrFail($room->id);
            if ($current->isEnded()) {
                return false;
            }
            $this->recordAttendance($current, [$person->id]);

            return true;
        });
    }

    /** LiveKit รายงานสถานะเป็นชื่อ enum หรือเลขตามรูปแบบ JSON ของรีเลย์ */
    private function isActive(array $peer): bool
    {
        return in_array($peer['state'] ?? null, ['ACTIVE', 2, '2'], true);
    }

    /** @return array<int, int> */
    private function activeIds(array $online): array
    {
        $active = array_filter($online, fn ($peer) => $this->isActive($peer));

        return array_filter(array_map([MeetingParticipant::class, 'idFromIdentity'], array_column($active, 'identity')));
    }

    /** null หมายถึงตรวจไม่ได้ แยกจากห้องว่างที่รีเลย์ยืนยันแล้ว */
    public function hasActiveParticipants(MeetingRoom $room): ?bool
    {
        if (! $this->relay->configured()) {
            return null;
        }
        try {
            return $this->activeIds($this->online($room, true)) !== [];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** สำรองกรณีเบราว์เซอร์ส่งคำยืนยันไม่สำเร็จ ใช้เฉพาะสถานะที่รีเลย์ยืนยัน */
    public function reconcileAttendance(MeetingRoom $room): void
    {
        if (! $room->participants()->whereNotNull('seat_until')->whereNull('joined_at')->exists()) {
            return;
        }
        $ids = $this->activeIds($this->online($room));
        if ($ids) {
            DB::transaction(function () use ($room, $ids) {
                $current = MeetingRoom::lockForUpdate()->findOrFail($room->id);
                if (! $current->isEnded()) {
                    $this->recordAttendance($current, $ids);
                }
            });
        }
    }

    /** @param array<int, int> $ids */
    private function recordAttendance(MeetingRoom $room, array $ids): void
    {
        $joined = $room->participants()->whereKey($ids)->whereNull('joined_at')->update(['joined_at' => now()]);
        if ($joined && ! $room->started_at) {
            $room->update(['started_at' => now(), 'status' => $room->isClosing() ? MeetingRoom::STATUS_CLOSING : MeetingRoom::STATUS_LIVE]);
        }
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
     * @param  string|null  $caller  ชื่อบนรีเลย์ของเครื่องที่กดสั่ง (เครื่องนี้ต้องไม่หลุดเมื่อปิดการเข้าหลายเครื่อง)
     */
    public function updateRoom(MeetingRoom $room, array $changes, ?string $caller = null): void
    {
        $room->update($changes);
        $this->publishState($room);
        if (($changes['multi_device'] ?? null) !== null && ! $room->multi_device) {
            $this->keepOneDevice($room, $caller);
        }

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
        $people = $room->participants()
            ->when($only, fn ($q) => $q->whereKey($only->id))
            ->where('state', MeetingParticipant::ADMITTED)
            ->get()->keyBy('id');
        $bodies = [];
        foreach (array_column($this->online($room), 'identity') as $identity) {
            if ($person = $people->get(MeetingParticipant::idFromIdentity($identity))) {
                $bodies[] = [
                    'room' => $room->relayName(),
                    'identity' => $identity,
                    'permission' => $this->relayPermission($this->permissions($room, $person)),
                ];
            }
        }

        $this->quietly(fn () => $this->relay->callMany('UpdateParticipant', $room->relayName(), $bodies));
    }

    /** ปิดไมค์ทุกคนตอนนี้ ยกเว้นหัวห้องและผู้ช่วย — คืนจำนวนไมค์ที่ปิด */
    public function muteAll(MeetingRoom $room, bool $strict = false): int
    {
        $moderators = $room->participants()->whereIn('role', ['host', 'cohost'])->pluck('id')->all();
        $bodies = [];
        foreach ($this->online($room, $strict) as $person) {
            if (! in_array(MeetingParticipant::idFromIdentity($person['identity'] ?? ''), $moderators, true)) {
                array_push($bodies, ...$this->muteBodies($room, $person));
            }
        }

        return $bodies === [] ? 0 : $this->relay->callMany('MutePublishedTrack', $room->relayName(), $bodies);
    }

    /** ปิดไมค์คนเดียว (ทุกเครื่องของคนนั้น) */
    public function mute(MeetingRoom $room, MeetingParticipant $target): void
    {
        foreach ($this->online($room) as $person) {
            if (MeetingParticipant::idFromIdentity($person['identity'] ?? '') === $target->id) {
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
        $this->updateDevices($room, $participant, ['attributes' => ['hand' => $up ? (string) time() : '']]);
    }

    /**
     * เริ่ม พัก หรือหยุดบันทึกการประชุม — ไฟล์อยู่ในเครื่องที่กดบันทึก ที่นี่มีหน้าที่ติดป้ายบอกทุกคนในห้อง
     *
     * ป้ายเก็บเป็น attribute ของเครื่องที่บันทึก: คนเข้าทีหลังเห็นด้วย และหายเองเมื่อเครื่องนั้นหลุดจากห้อง
     * ติดป้ายไม่สำเร็จต้องแจ้งกลับ (ห้ามบันทึกโดยที่คนอื่นไม่รู้) จึงไม่กลืนข้อผิดพลาดของรีเลย์
     *
     * @param  string  $state  on · paused · off
     * @return string|null เหตุผลที่ทำไม่ได้ (null = สำเร็จ)
     */
    public function record(MeetingRoom $room, string $identity, string $state): ?string
    {
        $people = $this->relay->call('ListParticipants', $room->relayName(), ['room' => $room->relayName()])['participants'] ?? [];
        $recorders = array_column(array_filter($people, fn (array $p) => ($p['attributes']['rec'] ?? '') !== ''), 'identity');
        if (! in_array($identity, array_column($people, 'identity'), true)) {
            // ออกจากห้องไปแล้ว ป้ายหายตามเครื่องไปเอง ไม่มีอะไรให้หยุด
            return $state === 'off' ? null : 'เครื่องนี้ยังไม่อยู่ในห้อง';
        }
        if ($state !== 'off' && array_diff($recorders, [$identity]) !== []) {
            return 'มีคนบันทึกการประชุมอยู่แล้ว';
        }
        $this->relay->call('UpdateParticipant', $room->relayName(), [
            'room' => $room->relayName(), 'identity' => $identity, 'attributes' => ['rec' => $state === 'off' ? '' : $state],
        ]);

        return null;
    }

    /** เชิญออกจากห้อง (ทุกเครื่องของคนนั้น) */
    public function remove(MeetingRoom $room, MeetingParticipant $target): void
    {
        $target->forceFill(['state' => MeetingParticipant::REMOVED, 'mic_allowed' => null, 'share_allowed' => null, 'seat_until' => null])->save();
        $this->kick($room, $this->devicesOf($room, $target));
    }

    /** ตั้ง/ปลดผู้ช่วยหัวห้อง */
    public function setCohost(MeetingRoom $room, MeetingParticipant $target, bool $on): void
    {
        $target->update(['role' => $on ? 'cohost' : 'member', 'mic_allowed' => null, 'share_allowed' => null]);
        $target->loadMissing('user');
        $this->updateDevices($room, $target, [
            'metadata' => (string) json_encode([
                'role' => $target->role,
                'avatar' => $target->user?->profile_picture_url,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'permission' => $this->relayPermission($this->permissions($room, $target)),
            // ปลดจากผู้ช่วยแล้วบันทึกต่อไม่ได้ (เครื่องนั้นเก็บไฟล์ที่บันทึกไว้แล้วให้เอง)
        ] + ($on ? [] : ['attributes' => ['rec' => '']]));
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
    public function end(MeetingRoom $room): bool
    {
        [$closed, $slides] = DB::transaction(function () use ($room) {
            $current = MeetingRoom::lockForUpdate()->findOrFail($room->id);
            if ($current->isEnded()) {
                return [true, null];
            }

            // เจ้าของอาจกดปิดทันที ก่อนเบราว์เซอร์ส่งคำยืนยันเข้าใช้งาน
            $issued = $current->status !== MeetingRoom::STATUS_OPEN || $current->started_at || $current->participants()
                ->where(fn ($q) => $q->whereNotNull('seat_until')->orWhereNotNull('joined_at'))->exists();
            if ($issued && ! $current->started_at) {
                $this->recordAttendance($current, $this->activeIds($this->online($current)));
            }
            if ($issued && ! $this->quietly(fn () => $this->relay->call('DeleteRoom', $current->relayName(), ['room' => $current->relayName()]))) {
                $current->update(['status' => MeetingRoom::STATUS_CLOSING]);

                return [false, null];
            }
            $slides = $current->slides_path;
            $current->update([
                'status' => MeetingRoom::STATUS_ENDED, 'ended_at' => now(),
                'slides_path' => null, 'slides_name' => null, 'slides_showing' => false, 'clip' => null, 'activities' => null,
            ]);
            MeetingVote::where('meeting_room_id', $current->id)->delete();

            return [true, $slides];
        });
        if ($slides) {
            Storage::disk('local')->delete($slides);
        }

        return $closed;
    }

    /**
     * คนที่อยู่ในห้องบนรีเลย์ตอนนี้
     *
     * @return array<int, array<string, mixed>>
     */
    public function online(MeetingRoom $room, bool $strict = false): array
    {
        try {
            return $this->relay->call('ListParticipants', $room->relayName(), ['room' => $room->relayName()])['participants'] ?? [];
        } catch (Throwable $e) {
            if ($strict) {
                throw $e;
            }

            return [];
        }
    }

    public function displayName(User $user): string
    {
        $real = trim(($user->thai_first_name ?? '').' '.($user->thai_last_name ?? ''));

        return mb_substr($real !== '' ? $real : (string) $user->name, 0, 60) ?: 'สมาชิก';
    }

    /**
     * ชื่อบนรีเลย์ของทุกเครื่องที่คนนี้เปิดห้องอยู่ตอนนี้
     *
     * @return array<int, string>
     */
    private function devicesOf(MeetingRoom $room, MeetingParticipant $participant): array
    {
        return array_values(array_filter(
            array_column($this->online($room), 'identity'),
            fn (string $identity) => MeetingParticipant::idFromIdentity($identity) === $participant->id
        ));
    }

    /**
     * ปิดการเข้าหลายเครื่อง: เหลือคนละเครื่อง — เครื่องที่กดสั่ง หรือเครื่องที่ใช้ไมค์ กล้อง แชร์จออยู่มากสุด
     */
    private function keepOneDevice(MeetingRoom $room, ?string $caller): void
    {
        $extra = collect($this->online($room))
            ->groupBy(fn (array $person) => MeetingParticipant::idFromIdentity($person['identity'] ?? ''))
            ->forget(0)
            ->flatMap(fn ($devices) => $devices->sortBy([
                fn (array $a, array $b) => (int) (($b['identity'] ?? '') === $caller) <=> (int) (($a['identity'] ?? '') === $caller),
                fn (array $a, array $b) => $this->liveTracks($b) <=> $this->liveTracks($a),
                fn (array $a, array $b) => (int) ($a['joined_at'] ?? 0) <=> (int) ($b['joined_at'] ?? 0),
            ])->slice(1)->pluck('identity'));

        $this->kick($room, $extra->values()->all());
    }

    /** @param array<string, mixed> $person */
    private function liveTracks(array $person): int
    {
        return count(array_filter($person['tracks'] ?? [], fn (array $track) => empty($track['muted'])));
    }

    /** @param array<int, string> $identities */
    private function kick(MeetingRoom $room, array $identities): void
    {
        $this->quietly(fn () => $this->relay->callMany('RemoveParticipant', $room->relayName(), array_map(
            fn (string $identity) => ['room' => $room->relayName(), 'identity' => $identity],
            $identities
        )));
    }

    /**
     * ปรับข้อมูลบนรีเลย์ให้ทุกเครื่องของคนนี้
     *
     * @param  array<string, mixed>  $changes
     */
    private function updateDevices(MeetingRoom $room, MeetingParticipant $participant, array $changes): void
    {
        $this->quietly(fn () => $this->relay->callMany('UpdateParticipant', $room->relayName(), array_map(
            fn (string $identity) => ['room' => $room->relayName(), 'identity' => $identity] + $changes,
            $this->devicesOf($room, $participant)
        )));
    }

    private function ensureRelayRoom(MeetingRoom $room, int $people): void
    {
        $this->relay->call('CreateRoom', $room->relayName(), [
            'name' => $room->relayName(),
            'empty_timeout' => 600,
            'departure_timeout' => 60,
            'max_participants' => $people * self::MAX_DEVICES,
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

    private function quietly(callable $do): bool
    {
        try {
            $do();
        } catch (Throwable $e) {
            Log::warning('meeting relay: '.$e->getMessage());

            return false;
        }

        return true;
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
