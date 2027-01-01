<?php

namespace App\Http\Controllers\Meeting;

use App\Http\Controllers\Controller;
use App\Models\MeetingLimit;
use App\Models\MeetingRoom;
use App\Services\Meeting\LiveKitClient;
use App\Services\Meeting\MeetingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Throwable;

class MeetingControlController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(! $request->user()->blocked_at && $request->user()->hasRole('super_admin'), 403);
    }

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['show' => ['nullable', 'in:all,live,booked,stuck'], 'q' => ['nullable', 'string', 'max:60']]);
        $show = $data['show'] ?? 'all';
        $search = trim($data['q'] ?? '');
        $day = 'coalesce(starts_at, created_at)';
        $open = fn () => MeetingRoom::query()->where('status', '!=', MeetingRoom::STATUS_ENDED);
        $only = [
            'all' => fn ($q) => $q,
            'live' => fn ($q) => $q->where('status', MeetingRoom::STATUS_LIVE),
            'booked' => fn ($q) => $q->where('status', MeetingRoom::STATUS_OPEN)->whereRaw("$day >= ?", [today()]),
            // ปิดไม่สำเร็จ หรือเลยวันจองแล้วยังไม่มีใครปิด
            'stuck' => fn ($q) => $q->where(fn ($w) => $w->where('status', MeetingRoom::STATUS_CLOSING)
                ->orWhere(fn ($old) => $old->where('status', MeetingRoom::STATUS_OPEN)->whereRaw("$day < ?", [today()]))),
        ];
        $like = '%'.addcslashes($search, '%_\\').'%';

        return view('meeting.control', [
            'limit' => MeetingLimit::current(),
            'show' => $show,
            'search' => $search,
            'counts' => array_map(fn ($filter) => $filter($open())->count(), $only),
            'today' => MeetingRoom::scheduledBetween(today(), today()->addDay())->count(),
            'rooms' => $only[$show]($open())->with('host')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)
                    ->orWhereHas('host', fn ($host) => $host->where('name', 'like', $like))))
                ->orderByRaw("case status when 'closing' then 0 when 'live' then 1 else 2 end")
                ->orderByRaw($day)->orderBy('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'daily_rooms' => ['required', 'integer', 'between:1,1000'],
            'room_people' => ['required', 'integer', 'between:1,10000'],
            'relay_devices' => ['required', 'integer', 'between:1,100000'],
            'paused' => ['sometimes', 'boolean'],
        ]);
        MeetingLimit::current()->update($data + ['paused' => false]);

        return back()->with('notice', 'บันทึกแล้ว มีผลกับการจองและการเข้าห้องครั้งถัดไป');
    }

    public function manage(Request $request, MeetingRoom $room, MeetingService $meetings): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_if($room->isEnded(), 409, 'ห้องนี้ปิดแล้ว');
        $action = $request->validate(['action' => ['required', 'in:end,lock,unlock,mute']])['action'];
        if ($action === 'end') {
            $notice = $meetings->end($room) ? 'ปิดห้องแล้ว' : 'รีเลย์ยังไม่ยืนยันการปิดห้อง ระงับการเข้าใหม่แล้ว กรุณากดปิดห้องอีกครั้ง';
        } elseif ($action === 'mute') {
            try {
                $notice = 'ปิดไมค์แล้ว '.$meetings->muteAll($room, true).' เครื่อง';
            } catch (Throwable $e) {
                report($e);
                $notice = 'ติดต่อรีเลย์เพื่อปิดไมค์ไม่สำเร็จ';
            }
        } else {
            $meetings->updateRoom($room, ['locked' => $action === 'lock']);
            $notice = $room->locked ? 'คนใหม่ต้องรออนุมัติ' : 'ปลดล็อกห้องแล้ว';
        }

        return back()->with('notice', $room->title.' · '.$notice);
    }

    public function status(Request $request, LiveKitClient $relay): JsonResponse
    {
        $this->authorizeAdmin($request);
        $limit = MeetingLimit::current();
        $now = CarbonImmutable::now();
        $status = [
            'checked' => $now->format('H:i:s'), 'capacity' => $limit->relay_devices, 'paused' => $limit->paused,
            'rooms' => [], 'online' => false,
            'problem' => 'ยังไม่ได้ตั้งค่า LiveKit',
        ];

        if ($relay->configured()) {
            try {
                $start = microtime(true);
                $rows = $relay->roomStats();
                $byRoom = $quality = [];
                $devices = $publishers = 0;
                foreach ($rows as $name => $row) {
                    $devices += $count = $row['devices'];
                    $publishers += $row['publishers'];
                    if (preg_match('/^meet-([a-z0-9]{6,16})$/D', $name, $match)) {
                        $code = $match[1];
                        $byRoom[$code] = $count;
                        if ($count && ($report = Cache::get('meeting.quality.'.$code))) {
                            $quality[$code] = $report;
                        }
                    }
                }
                $status = array_merge($status, [
                    'online' => true, 'problem' => null, 'rooms' => $byRoom, 'quality' => $quality, 'devices' => $devices,
                    'publishers' => $publishers, 'ms' => (int) round(1000 * (microtime(true) - $start)),
                    'available' => max(0, $limit->relay_devices - $devices),
                    'load' => round(100 * $devices / $limit->relay_devices, 1),
                ]);
            } catch (Throwable $e) {
                report($e);
                $status['problem'] = 'อ่านข้อมูลจากรีเลย์ไม่ได้ ตรวจการเชื่อมต่อและการตั้งค่า';
            }
        }

        $status['forecast'] = $this->forecast($now, $limit, $status['online'] ? $status['rooms'] : null);

        return response()->json($status)->header('Cache-Control', 'private, no-store');
    }

    /** หาจุดสูงสุดของจำนวนคนที่คาดไว้ในช่วงนัดซ้อนกัน โดยไม่นับช่วงที่จบตรงกับเวลาเริ่ม */
    private function forecast(CarbonImmutable $now, MeetingLimit $limit, ?array $occupancy): array
    {
        $until = $now->addDay();
        $changes = [];
        $unknown = 0;
        $rooms = MeetingRoom::scheduledBetween($now->subHours(12), $until)
            ->whereIn('status', [MeetingRoom::STATUS_OPEN, MeetingRoom::STATUS_LIVE])
            ->get(['code', 'status', 'starts_at', 'created_at', 'duration_minutes', 'expected_people']);
        foreach ($rooms as $room) {
            if ($room->bookingExpired($occupancy === null ? null : ($occupancy[$room->code] ?? 0) > 0)) {
                continue;
            }
            $start = ($room->starts_at ?? $room->created_at)->toImmutable();
            $end = $start->addMinutes($room->duration_minutes ?? 60);
            if ($end <= $now) {
                continue;
            }
            $people = $room->expected_people ?? $limit->people();
            $unknown += (int) is_null($room->expected_people);
            $from = max($now, $start)->timestamp;
            $changes[$from] = ($changes[$from] ?? 0) + $people;
            $changes[$end->timestamp] = ($changes[$end->timestamp] ?? 0) - $people;
        }
        ksort($changes);
        $peak = $running = 0;
        $at = null;
        $steps = [];
        foreach ($changes as $time => $delta) {
            $running += $delta;
            // [นาทีนับจากตอนนี้, จำนวนคน] ใช้วาดกราฟ 24 ชั่วโมง
            if ($time < $until->timestamp) {
                $steps[] = [intdiv($time - $now->timestamp, 60), $running];
            }
            if ($running > $peak) {
                $peak = $running;
                $at = $now->setTimestamp($time)->format('d/m H:i');
            }
        }

        return compact('peak', 'at', 'unknown', 'steps');
    }
}
