<?php

namespace App\Services\Leadership;

use App\Models\MeetingRoom;
use App\Models\Notification;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * ห้องประชุมในแผงผู้บริหาร: ห้องที่ฉันจัด ห้องที่ถูกเชิญ และการเชิญผู้จัดการเขตทั้งทีมในครั้งเดียว
 */
class LeadershipMeetings
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly LeadershipTeam $team,
    ) {}

    /**
     * ห้องที่ยังเข้าได้ เรียงตามเวลานัด
     *
     * @return Collection<int, MeetingRoom>
     */
    public function upcoming(User $user, int $limit = 4): Collection
    {
        $invited = Notification::query()->where('user_id', $user->id)->where('type', 'meeting_invite')
            ->where('created_at', '>=', now()->subDays(60))->latest('id')->limit(50)->get(['data'])
            ->map(fn ($n) => (int) ($n->data['meeting_room_id'] ?? 0))->filter()->unique()->all();

        return MeetingRoom::query()->with('host:id,name')
            ->where(fn ($q) => $q->where('host_id', $user->id)->orWhereIn('id', $invited))
            ->whereNotIn('status', [MeetingRoom::STATUS_ENDED, MeetingRoom::STATUS_CLOSING])
            ->where(fn ($q) => $q->where('starts_at', '>=', today())
                ->orWhere(fn ($w) => $w->whereNull('starts_at')->where('created_at', '>=', today())))
            ->orderByRaw('COALESCE(starts_at, created_at)')->limit($limit)->get();
    }

    /**
     * ส่งลิงก์ห้องเข้ากล่องแจ้งเตือนของผู้จัดการเขต คนที่เคยได้ลิงก์ห้องนี้แล้วไม่ส่งซ้ำ
     *
     * @return int จำนวนคนที่ส่งถึงในครั้งนี้
     */
    public function inviteTeam(MeetingRoom $room, User $host, bool $waiting): int
    {
        return Cache::lock('leadership_invite:'.$room->id, 60)->block(10, function () use ($room, $host, $waiting) {
            $sent = Notification::query()->where('type', 'meeting_invite')->where('data->meeting_room_id', $room->id)->pluck('user_id')->all();
            $users = User::query()->whereIn('id', array_diff($this->team->memberIds($waiting), $sent, [(int) $host->id]))->get();
            $message = $room->title.($room->starts_at ? ' • '.$room->starts_at->format('d/m/Y H:i').' น.' : '');
            foreach ($users as $user) {
                $this->notifications->create($user, 'meeting_invite', 'คำเชิญประชุมจาก CEO', $message, ['meeting_room_id' => $room->id], $room->inviteUrl(), 'เข้าห้องประชุม');
            }

            return $users->count();
        });
    }
}
