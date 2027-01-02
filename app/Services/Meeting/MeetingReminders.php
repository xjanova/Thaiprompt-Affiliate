<?php

namespace App\Services\Meeting;

use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Models\Notification;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * เตือนก่อนประชุม 15 นาที เข้ากล่องแจ้งเตือนและแอป (ไม่ส่ง LINE เพราะโควตาจำกัด)
 *
 * คนที่ได้รับ = หัวห้อง ผู้ช่วย คนที่เคยได้คำเชิญในกล่องแจ้งเตือน และคนที่กด "เตือนฉัน" ในหน้าก่อนเข้าห้อง
 */
final class MeetingReminders
{
    public const MINUTES = 15;

    public function __construct(private readonly NotificationService $notifications) {}

    /** ส่งของห้องที่ใกล้ถึงเวลา ห้องละครั้งเดียว · คืนจำนวนคนที่ส่ง */
    public function sendDue(): int
    {
        $sent = 0;
        $rooms = MeetingRoom::where('status', MeetingRoom::STATUS_OPEN)->whereNull('reminded_at')
            ->where('starts_at', '>', now())->where('starts_at', '<=', now()->addMinutes(self::MINUTES))->get();
        foreach ($rooms as $room) {
            // จองแล้วเริ่มในไม่กี่นาที คำเชิญเพิ่งถึงมือ ไม่ต้องเตือนซ้ำ
            $fresh = $room->created_at->copy()->addMinutes(self::MINUTES)->gte($room->starts_at);
            // จองสิทธิ์ส่งก่อน สองเครื่องรันพร้อมกันจึงไม่ส่งซ้ำ
            $mine = MeetingRoom::whereKey($room->id)->whereNull('reminded_at')->update(['reminded_at' => now()]);
            if (! $mine || $fresh) {
                continue;
            }
            foreach ($this->people($room) as $user) {
                try {
                    $this->notifications->create($user, 'meeting_reminder', 'ใกล้ถึงเวลาประชุมแล้ว',
                        $room->title.' • เริ่ม '.$room->starts_at->format('H:i').' น.',
                        ['meeting_room_id' => $room->id], $room->inviteUrl(), 'ไปหน้าห้องประชุม');
                    $sent++;
                } catch (Throwable $e) {
                    // คนหนึ่งส่งไม่ได้ คนอื่นต้องได้ต่อ
                    report($e);
                }
            }
        }

        return $sent;
    }

    /** เก็บลิงก์ห้องเข้ากล่องแจ้งเตือนของคนนี้ จึงได้รับการเตือนเหมือนคนที่ถูกเชิญ (กดซ้ำได้) */
    public function keep(MeetingRoom $room, User $user): void
    {
        Cache::lock("meeting.remind.{$room->id}.{$user->id}", 10)->block(5, function () use ($room, $user) {
            if ($this->kept($room, $user)) {
                return;
            }
            $this->notifications->create($user, 'meeting_invite', 'บันทึกนัดประชุมแล้ว',
                $room->title.' • '.$room->starts_at->format('d/m/Y H:i').' น.',
                ['meeting_room_id' => $room->id], $room->inviteUrl(), 'ไปหน้าห้องประชุม', 'low');
        });
    }

    public function kept(MeetingRoom $room, User $user): bool
    {
        return (int) $room->host_id === (int) $user->id
            || $this->invites($room)->where('user_id', $user->id)->exists();
    }

    /** ยังทันให้ตั้งเตือนหรือไม่ */
    public function canKeep(MeetingRoom $room): bool
    {
        return $room->status === MeetingRoom::STATUS_OPEN && ! $room->reminded_at
            && $room->starts_at?->gt(now()->addMinutes(self::MINUTES));
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function people(MeetingRoom $room): \Illuminate\Support\Collection
    {
        $away = $room->participants()->whereIn('state', [MeetingParticipant::DENIED, MeetingParticipant::REMOVED])->pluck('user_id');
        $ids = $room->participants()->pluck('user_id')->merge($this->invites($room)->pluck('user_id'))
            ->push($room->host_id)->unique()->diff($away);

        return User::whereKey($ids->all())->whereNull('blocked_at')->get();
    }

    private function invites(MeetingRoom $room): \Illuminate\Database\Eloquent\Builder
    {
        return Notification::query()->where('type', 'meeting_invite')
            ->where('created_at', '>=', $room->created_at)->where('data->meeting_room_id', $room->id);
    }
}
