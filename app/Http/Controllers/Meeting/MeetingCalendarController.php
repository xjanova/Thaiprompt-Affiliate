<?php

namespace App\Http\Controllers\Meeting;

use App\Http\Controllers\Controller;
use App\Models\MeetingLimit;
use App\Models\MeetingRoom;
use App\Models\MlmMember;
use App\Models\User;
use App\Services\ConsumerTreeReadService;
use App\Services\Meeting\MeetingAccess;
use App\Services\Meeting\MeetingService;
use App\Services\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MeetingCalendarController extends Controller
{
    public function calendar(Request $request, MeetingAccess $access, MeetingService $meetings): View
    {
        $data = $request->validate(['day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before:2038-01-01']]);
        $day = CarbonImmutable::parse($data['day'] ?? null)->startOfDay();
        $first = $day->startOfMonth();
        $limit = MeetingLimit::current();
        // ไม่ส่งรหัสเข้าห้อง ลิงก์ รายชื่อทีม หรือหัวข้อส่วนตัวให้ปฏิทินรวม
        $rooms = MeetingRoom::scheduledBetween($first, $first->addMonth())
            ->get(['host_id', 'starts_at', 'started_at', 'created_at', 'duration_minutes', 'status'])
            ->groupBy(fn ($room) => ($room->starts_at ?? $room->created_at)->toDateString());
        $agenda = $rooms->get($day->toDateString(), collect())->sortBy(fn ($room) => $room->starts_at ?? $room->created_at);
        $hosts = User::whereKey($agenda->pluck('host_id')->unique()->all())->get()->keyBy('id');
        $me = $request->user()->id;
        $agenda = $agenda->map(function ($room) use ($hosts, $meetings, $me) {
            $start = $room->starts_at ?? $room->created_at;
            $minute = $start->hour * 60 + $start->minute;

            return [
                'host' => ($host = $hosts->get($room->host_id)) ? $meetings->displayName($host) : 'สมาชิก',
                'time' => $start->format('H:i').' – '.$start->copy()->addMinutes($room->duration_minutes ?? 60)->format('H:i'),
                // ตำแหน่งบนแถบเวลา 24 ชั่วโมง (%) นัดที่เลยเที่ยงคืนตัดที่ปลายแถบ
                'left' => round($minute / 14.4, 2),
                'width' => round(min(1440 - $minute, $room->duration_minutes ?? 60) / 14.4, 2),
                'mine' => $room->host_id === $me,
                'state' => $room->status === MeetingRoom::STATUS_OPEN && $room->bookingExpired() ? 'expired' : $room->status,
                'status' => match ($room->status) {
                    MeetingRoom::STATUS_ENDED => 'จบแล้ว',
                    MeetingRoom::STATUS_CLOSING => 'กำลังปิดห้อง',
                    MeetingRoom::STATUS_LIVE => 'เปิดแล้ว',
                    default => $room->bookingExpired() ? 'เลยวันจอง' : 'จองแล้ว',
                },
            ];
        });

        return view('meeting.calendar', [
            'day' => $day, 'first' => $first, 'agenda' => $agenda, 'daily' => $limit->daily_rooms,
            'counts' => $rooms->map->count(), 'canHost' => $access->canHost($request->user()),
            'admin' => $request->user()->hasRole('super_admin'),
        ]);
    }

    /** ใช้ผังเดียวกับหน้าทีมของฉัน ตรวจผู้รับซ้ำฝั่งเซิร์ฟเวอร์ทุกครั้งที่ส่ง */
    private function team(Request $request, MeetingRoom $room, ConsumerTreeReadService $tree): Builder
    {
        $host = $request->user();
        abort_unless($host->id === $room->host_id && ! $host->blocked_at && ! $room->isEnded()
            && ! $room->isClosing() && ! $room->bookingExpired(), 403);
        $me = $host->mlmMembers()->first();
        $ids = $me ? array_merge(...array_values($tree->downlineLevels($me))) : [];

        return MlmMember::query()->whereIntegerInRaw('id', $ids)
            ->where('status', '!=', 'suspended')->where('user_id', '!=', $host->id)
            ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'));
    }

    public function teamList(Request $request, MeetingRoom $room, ConsumerTreeReadService $tree): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:60'], 'page' => ['nullable', 'integer', 'min:1']]);
        $like = '%'.addcslashes(trim($data['q'] ?? ''), '%_\\').'%';
        $rows = $this->team($request, $room, $tree)->with('user:id,name')
            ->where(fn ($q) => $q->where('member_code', 'like', $like)->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)))
            ->orderBy('id')->simplePaginate(20);

        return response()->json([
            'rows' => $rows->getCollection()->map(fn ($m) => ['id' => $m->id, 'name' => $m->user->name, 'code' => $m->member_code]),
            'more' => $rows->hasMorePages(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function invite(Request $request, MeetingRoom $room, ConsumerTreeReadService $tree, NotificationService $notifications, MeetingService $meetings): RedirectResponse
    {
        $team = $this->team($request, $room, $tree);
        $ids = $request->validate([
            'members' => ['required', 'array', 'min:1', 'max:100'],
            'members.*' => ['required', 'integer', 'distinct'],
        ])['members'];
        $recipients = $team->whereKey($ids)->with('user')->get();
        if ($recipients->count() !== count($ids)) {
            throw ValidationException::withMessages(['members' => 'รายชื่อทีมเปลี่ยนไป กรุณาเลือกผู้รับใหม่']);
        }

        $users = $recipients->pluck('user')->unique('id');
        $active = $room->pastBookingDay() ? $meetings->hasActiveParticipants($room) : null;
        DB::transaction(function () use ($room, $users, $notifications, $active) {
            $current = MeetingRoom::lockForUpdate()->findOrFail($room->id);
            abort_if($current->isEnded() || $current->isClosing() || $current->bookingExpired($active), 409, 'ลิงก์ห้องนี้ใช้ไม่ได้แล้ว');
            if ($current->pastBookingDay() && $active === null) {
                throw ValidationException::withMessages(['members' => 'ตรวจสถานะห้องไม่ได้ ยังไม่ได้ส่งคำเชิญ ลองใหม่อีกครั้ง']);
            }
            $message = $current->title.($current->starts_at ? ' • '.$current->starts_at->format('d/m/Y H:i').' น.' : '');
            foreach ($users as $user) {
                $notifications->create($user, 'meeting_invite', 'คำเชิญประชุม', $message, ['meeting_room_id' => $current->id], $current->inviteUrl(), 'เข้าห้องประชุม');
            }
        });

        return redirect()->route('meeting.index')->with('notice', 'ส่งลิงก์ในกล่องแจ้งเตือนให้ทีมแล้ว '.$users->count().' คน');
    }
}
