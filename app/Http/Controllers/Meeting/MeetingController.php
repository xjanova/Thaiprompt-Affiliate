<?php

namespace App\Http\Controllers\Meeting;

use App\Http\Controllers\Controller;
use App\Models\MeetingLimit;
use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Services\Meeting\LiveKitClient;
use App\Services\Meeting\MeetingAccess;
use App\Services\Meeting\MeetingActivities;
use App\Services\Meeting\MeetingClips;
use App\Services\Meeting\MeetingReminders;
use App\Services\Meeting\MeetingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * ห้องประชุมไทยพร้อม: หน้าสร้างห้อง หน้าห้อง และคำสั่งของหัวห้อง
 */
class MeetingController extends Controller
{
    public function __construct(
        private readonly MeetingService $meetings,
        private readonly MeetingAccess $access,
        private readonly LiveKitClient $relay,
        private readonly MeetingActivities $activities,
    ) {}

    /** ห้องของฉัน + ฟอร์มสร้างห้อง (ผู้ดูแลระบบสูงสุด CEO ผู้จัดการเขต) */
    public function index(Request $request): View
    {
        abort_unless($this->access->canHost($request->user()), 403, 'เปิดห้องประชุมได้เฉพาะผู้ดูแลระบบสูงสุด CEO และผู้จัดการเขตที่อนุมัติแล้ว');

        $mine = MeetingRoom::where('host_id', $request->user()->id);
        // กำลังประชุมก่อน ตามด้วยนัดที่ใกล้ที่สุด ห้องที่เหลือแค่รอปิดอยู่ท้าย
        $open = (clone $mine)->where('status', '!=', MeetingRoom::STATUS_ENDED)
            ->orderByRaw("case when status = 'live' then 0 when status = 'closing' then 2 when coalesce(starts_at, created_at) < ? then 3 else 1 end", [today()])
            ->orderByRaw('coalesce(starts_at, created_at)')->orderBy('id')->paginate(20)->withQueryString();
        // ห้องข้ามวันอาจเหลือสถานะ live แม้ทุกคนออกไปแล้ว ตรวจพร้อมกันเฉพาะหน้าปัจจุบัน
        $overnight = $open->getCollection()
            ->filter(fn ($room) => $room->status === MeetingRoom::STATUS_LIVE && $room->pastBookingDay())
            ->map(fn ($room) => $room->relayName())->values()->all();
        $relayRooms = null;
        if ($overnight && $this->relay->configured()) {
            try {
                $relayRooms = $this->relay->roomStats($overnight);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $limit = MeetingLimit::current();
        $booked = MeetingRoom::scheduledBetween(today(), today()->addDays(14))->get(['starts_at', 'created_at'])
            ->countBy(fn ($room) => ($room->starts_at ?? $room->created_at)->toDateString());

        return view('meeting.index', [
            'limit' => $limit,
            // ที่ว่างของ 14 วันข้างหน้า ให้เลือกวันจองได้โดยไม่ต้องเปิดปฏิทิน
            'days' => collect(range(0, 13))->map(fn ($i) => ['date' => ($date = today()->addDays($i))->toDateString(),
                'left' => max(0, $limit->daily_rooms - $booked->get($date->toDateString(), 0))]),
            'created' => session('created') ? (clone $mine)->where('code', session('created'))->first() : null,
            'admin' => $request->user()->hasRole('super_admin'),
            'booking' => $request->validate(['day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']])['day'] ?? null,
            'open' => $open,
            'relayRooms' => $relayRooms,
            'ended' => (clone $mine)->where('status', MeetingRoom::STATUS_ENDED)->withCount([
                'participants as joined_count' => fn ($q) => $q->whereNotNull('joined_at'),
            ])->latest('ended_at')->limit(10)->get(),
            'ready' => $this->relay->configured(),
        ]);
    }

    /** สร้างห้องใหม่ */
    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canHost($request->user()), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:'.now()->startOfMinute()->toDateTimeString(), 'before:2038-01-01'],
            'duration_minutes' => ['nullable', 'integer', 'between:15,720'],
            'expected_people' => ['nullable', 'integer', 'between:1,10000'],
            'theme' => ['required', Rule::in(array_keys(MeetingRoom::THEMES))],
        ], [
            'title.required' => 'ใส่ชื่อห้องประชุมก่อน',
            'title.max' => 'ชื่อห้องยาวเกิน 120 ตัวอักษร',
            'starts_at.date_format' => 'วันเวลานัดไม่ถูกต้อง',
            'starts_at.after_or_equal' => 'เลือกเวลาตั้งแต่ตอนนี้เป็นต้นไป',
            'starts_at.before' => 'เลือกวันนัดก่อนปี 2038',
        ]);
        foreach (['waiting_room', 'mute_on_join', 'allow_unmute', 'allow_share', 'multi_device'] as $key) {
            $data[$key] = $request->boolean($key);
        }

        $data['duration_minutes'] ??= 60;
        $room = $this->meetings->create($request->user(), $data);

        return redirect()->route('meeting.index')->with('created', $room->code);
    }

    /** หน้าห้องประชุม (เริ่มที่หน้าเตรียมกล้องและไมค์) */
    public function show(Request $request, MeetingRoom $room, MeetingReminders $reminders): View
    {
        $participant = $this->meetings->participantFor($room, $request->user());

        return view('meeting.room', [
            'room' => $room,
            'boot' => [
                'code' => $room->code,
                'base' => route('meeting.show', $room, false),
                'invite' => $room->inviteUrl(),
                'back' => $this->access->canHost($request->user()) ? route('meeting.index', [], false) : '/',
                'state' => $room->sharedState(),
                'ended' => $room->isEnded(),
                'ready' => $this->relay->configured(),
                'moderator' => (bool) $participant?->isModerator(),
                'me' => [
                    'id' => $request->user()->id,
                    'name' => $this->meetings->displayName($request->user()),
                    'avatar' => $request->user()->profile_picture_url,
                ],
                'host' => $room->host ? $this->meetings->displayName($room->host) : '',
                'startsAt' => $room->starts_at?->locale('th')->translatedFormat('j M').($room->starts_at ? ' '.$room->starts_at->format('H:i').' น.' : ''),
                // เหลืออีกกี่วินาทีถึงเวลานัด (นับจากเวลาเซิร์ฟเวอร์ นาฬิกาเครื่องผู้ใช้เพี้ยนก็ไม่ผิด)
                'opensIn' => $room->starts_at ? max(0, $room->starts_at->timestamp - now()->timestamp) : 0,
                // ปุ่มเตือนก่อนเริ่ม: null = ไม่ต้องมีปุ่ม · true = ตั้งไว้แล้ว
                'remind' => $reminders->canKeep($room) ? $reminders->kept($room, $request->user()) : null,
                'slidesMaxMb' => (int) round(config('meeting.slides_max_kb') / 1024),
            ],
        ]);
    }

    /** ขอเข้าห้อง — เรียกซ้ำได้ระหว่างรออนุมัติ */
    public function join(Request $request, MeetingRoom $room): JsonResponse
    {
        if ($room->isEnded()) {
            return response()->json(['state' => 'ended']);
        }
        if (! $this->relay->configured()) {
            return response()->json(['state' => 'error', 'message' => 'ระบบประชุมยังไม่พร้อมใช้งาน'], 503);
        }

        // ถามสถานะอย่างเดียว ไม่ออกบัตร (หลุดออกมาเพราะหัวห้องเชิญออก หรือเพราะเปิดจากเครื่องอื่น)
        if ($request->boolean('check')) {
            return response()->json(['state' => $this->meetings->participantFor($room, $request->user())?->state ?? 'denied']);
        }

        if (MeetingLimit::current()->paused) {
            return response()->json(['state' => 'error', 'message' => 'ผู้ดูแลพักการเข้าห้องชั่วคราว'], 409);
        }
        if ($room->isClosing() || $room->bookingExpired()) {
            return response()->json(['state' => 'error', 'message' => $room->isClosing()
                ? 'กำลังปิดห้องนี้' : 'เลยวันจองแล้ว กรุณาจองห้องใหม่'], 409);
        }
        if ($room->starts_at?->isFuture()) {
            return response()->json(['state' => 'error', 'message' => 'ยังไม่ถึงเวลานัด '.$room->starts_at->format('d/m/Y H:i').' น.'], 409);
        }

        $participant = $request->boolean('poll')
            ? $this->meetings->participantFor($room, $request->user())
            : $this->meetings->ask($room, $request->user());
        if (! $participant) {
            return response()->json(['state' => 'denied']);
        }
        if ($participant->state !== MeetingParticipant::ADMITTED) {
            if ($participant->state === MeetingParticipant::WAITING && $room->pastBookingDay()) {
                $active = Cache::remember('meeting.overnight.'.$room->id, 5, fn () => $this->meetings->hasActiveParticipants($room));
                if (! $active) {
                    return response()->json(['state' => 'error', 'message' => $active === null
                        ? 'ตรวจสถานะห้องไม่ได้ ลองใหม่อีกครั้ง' : 'เลยวันจองแล้ว กรุณาจองห้องใหม่'], $active === null ? 503 : 409);
                }
            }

            return response()->json(['state' => $participant->state]);
        }

        try {
            $pass = $this->meetings->pass($room, $participant, $request->user(), $this->device($request));
        } catch (HttpExceptionInterface $e) {
            return response()->json(['state' => 'error', 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['state' => 'error', 'message' => 'ต่อเครื่องประชุมไม่ได้ ลองใหม่อีกครั้ง'], 503);
        }

        return response()->json(['state' => 'admitted', 'role' => $participant->role, 'room' => $room->fresh()->sharedState(), 'now' => MeetingClips::now(),
            'vote' => $this->activities->myVote($room, $participant)] + $pass);
    }

    /** เรียกหลังเชื่อมต่อสำเร็จ ตรวจเครื่องที่เข้ากับรีเลย์ก่อนลงเวลา */
    public function connected(Request $request, MeetingRoom $room): JsonResponse
    {
        $person = $this->meetings->participantFor($room, $request->user());
        abort_unless($person && $person->state === MeetingParticipant::ADMITTED && $person->seat_until, 403);

        return response()->json(['confirmed' => $this->meetings->confirmConnection($room, $person, $this->device($request))]);
    }

    /** ยกมือ / เอามือลง */
    public function hand(Request $request, MeetingRoom $room): JsonResponse
    {
        $participant = $this->meetings->participantFor($room, $request->user());
        abort_unless($participant && $participant->state === MeetingParticipant::ADMITTED && ! $room->isEnded(), 403);
        $this->meetings->hand($room, $participant, $request->boolean('up'));

        return response()->json(['ok' => true]);
    }

    /** ไฟล์สไลด์ — เฉพาะคนที่ได้เข้าห้องนี้ */
    public function slides(Request $request, MeetingRoom $room): Response
    {
        $participant = $this->meetings->participantFor($room, $request->user());
        abort_unless($participant && $participant->state === MeetingParticipant::ADMITTED, 403);
        abort_unless($room->slides_path && Storage::disk('local')->exists($room->slides_path), 404);

        return response()->file(Storage::disk('local')->path($room->slides_path), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // ── คำสั่งของหัวห้องและผู้ช่วย ──────────────────────────────

    /** สรุปคุณภาพจาก LiveKit ที่เครื่องผู้ดูแลห้องเห็น ไม่เก็บรายชื่อหรือค่ารายเครื่อง */
    public function quality(Request $request, MeetingRoom $room): JsonResponse
    {
        $this->moderatorOf($request, $room);
        $counts = $request->validate([
            'good' => ['required', 'integer', 'between:0,40000'],
            'poor' => ['required', 'integer', 'between:0,40000'],
        ]);
        Cache::put('meeting.quality.'.$room->code, $counts, 75);
        $this->meetings->reconcileAttendance($room);

        return response()->json(['ok' => true]);
    }

    /** คนที่รออนุมัติอยู่ */
    public function waiting(Request $request, MeetingRoom $room): JsonResponse
    {
        $this->moderatorOf($request, $room);
        $this->activities->flushVotes($room);
        $rows = $room->participants()->with('user')->where('state', MeetingParticipant::WAITING)
            ->where('asked_at', '>', now()->subHours(3))->oldest('asked_at')->limit(100)->get();

        return response()->json(['waiting' => $rows->map(fn (MeetingParticipant $p) => [
            'id' => $p->id,
            'name' => $p->user ? $this->meetings->displayName($p->user) : 'สมาชิก',
            'avatar' => $p->user?->profile_picture_url,
        ])->values()]);
    }

    /** ปรับธีม สวิตช์ หรือหน้าสไลด์ */
    public function update(Request $request, MeetingRoom $room): JsonResponse
    {
        $me = $this->moderatorOf($request, $room);
        $rules = [
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'theme' => ['sometimes', Rule::in(array_keys(MeetingRoom::THEMES))],
            'slides_page' => ['sometimes', 'integer', 'between:1,2000'],
            'slides_showing' => ['sometimes', 'boolean'],
        ];
        foreach (MeetingRoom::SWITCHES as $key) {
            $rules[$key] = ['sometimes', 'boolean'];
        }
        $changes = $request->validate($rules);
        if ($changes !== []) {
            $this->meetings->updateRoom($room, $changes, $me->identity($this->device($request)));
        }

        return response()->json(['room' => $room->sharedState()]);
    }

    /** เริ่ม พัก หรือหยุดบันทึกการประชุม (หัวห้องสั่งเครื่องของผู้ช่วยที่กำลังบันทึกได้ด้วย) */
    public function record(Request $request, MeetingRoom $room): JsonResponse
    {
        $me = $this->moderatorOf($request, $room);
        $data = $request->validate([
            'state' => ['required', Rule::in(['on', 'paused', 'off'])],
            'who' => ['nullable', 'string', 'max:40'],
        ]);
        $who = $data['who'] ?? $me->identity($this->device($request));
        if (MeetingParticipant::idFromIdentity($who) !== $me->id) {
            abort_unless($me->role === 'host' && $room->participants()->whereKey(MeetingParticipant::idFromIdentity($who))->exists(), 403, 'เฉพาะหัวห้องเท่านั้น');
        }

        try {
            $problem = $this->meetings->record($room, $who, $data['state']);
        } catch (Throwable $e) {
            report($e);
            $problem = 'แจ้งทุกคนในห้องไม่สำเร็จ ลองใหม่อีกครั้ง';
        }

        return $problem ? response()->json(['message' => $problem], 409) : response()->json(['ok' => true]);
    }

    /** ให้เข้า/ไม่ให้เข้า (ไม่ระบุคน = ทุกคนที่รออยู่) */
    public function admit(Request $request, MeetingRoom $room): JsonResponse
    {
        $this->moderatorOf($request, $room);
        $data = $request->validate(['id' => ['nullable', 'integer'], 'allow' => ['required', 'boolean']]);
        $count = $room->participants()->where('state', MeetingParticipant::WAITING)
            ->when($data['id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->update(['state' => $data['allow'] ? MeetingParticipant::ADMITTED : MeetingParticipant::DENIED]);

        return response()->json(['count' => $count]);
    }

    /** ปิดไมค์ทุกคนตอนนี้ */
    public function muteAll(Request $request, MeetingRoom $room): JsonResponse
    {
        $this->moderatorOf($request, $room);

        return response()->json(['count' => $this->meetings->muteAll($room)]);
    }

    /** คำสั่งกับคนเดียว: ปิดไมค์ · ให้/ยกเลิกสิทธิ์พูดหรือแชร์ · เอามือลง · ผู้ช่วย · เชิญออก */
    public function person(Request $request, MeetingRoom $room, int $participant): JsonResponse
    {
        $me = $this->moderatorOf($request, $room);
        $action = $request->validate(['action' => ['required', Rule::in([
            'mute', 'allow_mic', 'deny_mic', 'allow_share', 'deny_share', 'lower_hand', 'cohost', 'uncohost', 'remove',
        ])]])['action'];
        /** @var MeetingParticipant $target */
        $target = $room->participants()->findOrFail($participant);

        // หัวห้องถูกสั่งไม่ได้ และเรื่องผู้ช่วยตัดสินโดยหัวห้องเท่านั้น
        abort_if($target->role === 'host', 403, 'สั่งหัวห้องไม่ได้');
        abort_if($me->role !== 'host' && ($target->role === 'cohost' || in_array($action, ['cohost', 'uncohost'], true)), 403, 'เฉพาะหัวห้องเท่านั้น');

        match ($action) {
            'mute' => $this->meetings->mute($room, $target),
            'allow_mic' => $this->meetings->permit($room, $target, 'mic', true),
            'deny_mic' => $this->meetings->permit($room, $target, 'mic', false),
            'allow_share' => $this->meetings->permit($room, $target, 'share', true),
            'deny_share' => $this->meetings->permit($room, $target, 'share', false),
            'lower_hand' => $this->meetings->hand($room, $target, false),
            'cohost' => $this->meetings->setCohost($room, $target, true),
            'uncohost' => $this->meetings->setCohost($room, $target, false),
            'remove' => $this->meetings->remove($room, $target),
        };

        return response()->json(['ok' => true]);
    }

    /** เปิดสไลด์ PDF ขึ้นจอทุกคน */
    public function uploadSlides(Request $request, MeetingRoom $room): JsonResponse
    {
        $this->moderatorOf($request, $room);
        $request->validate(['file' => ['required', 'file', 'mimetypes:application/pdf', 'max:'.config('meeting.slides_max_kb')]], [
            'file.required' => 'เลือกไฟล์ PDF ก่อน',
            'file.uploaded' => 'ไฟล์ใหญ่เกินไป อัปโหลดไม่สำเร็จ',
            'file.mimetypes' => 'ใช้ไฟล์ PDF เท่านั้น (จาก PowerPoint เลือก บันทึกเป็น PDF)',
            'file.max' => 'ไฟล์ใหญ่เกินไป',
        ]);
        $this->meetings->storeSlides($room, $request->file('file'));

        return response()->json(['room' => $room->sharedState()]);
    }

    /** จบประชุม */
    public function end(Request $request, MeetingRoom $room): JsonResponse|RedirectResponse
    {
        abort_unless($this->moderatorOf($request, $room, true)->role === 'host', 403, 'เฉพาะหัวห้องจบประชุมได้');
        if (! $room->isEnded() && ! $this->meetings->end($room)) {
            $message = 'รีเลย์ยังไม่ยืนยันการปิดห้อง ระงับการเข้าใหม่แล้ว กรุณากดปิดห้องอีกครั้ง';

            return $request->expectsJson() ? response()->json(['message' => $message], 503)
                : back()->withErrors(['end' => $message]);
        }

        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect()->route('meeting.index');
    }

    /** รายชื่อผู้เข้าประชุมเป็นไฟล์ CSV (เปิดใน Excel หรือ Google Sheets ได้) เฉพาะหัวห้อง */
    public function attendance(Request $request, MeetingRoom $room): Response
    {
        abort_unless((int) $room->host_id === (int) $request->user()->id, 403, 'เฉพาะหัวห้องเท่านั้น');
        $roles = ['host' => 'หัวห้อง', 'cohost' => 'ผู้ช่วยหัวห้อง'];
        // ชื่อที่ขึ้นต้นด้วยเครื่องหมายสูตร Excel จะรันเป็นสูตร จึงนำหน้าด้วย '
        $cell = fn (string $text) => '"'.str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text).'"';
        $rows = $room->participants()->with('user')->whereNotNull('joined_at')->orderBy('joined_at')->get()
            ->map(fn (MeetingParticipant $p, int $i) => implode(',', [
                $i + 1, $cell($p->user ? $this->meetings->displayName($p->user) : 'สมาชิก'),
                $cell($roles[$p->role] ?? 'สมาชิก'), $cell($p->joined_at->format('d/m/Y H:i')),
            ]));

        return response("\u{FEFF}".$rows->prepend('ลำดับ,ชื่อ,หน้าที่,เข้าครั้งแรก')->implode("\r\n")."\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="meeting-'.$room->code.'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** รหัสของเครื่องที่เรียกมา (หน้าเว็บสุ่มเก็บไว้ในเครื่อง) — รูปแบบผิด = ถือว่าไม่ได้ส่ง */
    private function device(Request $request): ?string
    {
        $device = $request->input('device');

        return is_string($device) && preg_match('/^[a-z0-9]{6,16}$/D', $device) ? $device : null;
    }

    private function moderatorOf(Request $request, MeetingRoom $room, bool $evenEnded = false): MeetingParticipant
    {
        $participant = $this->meetings->participantFor($room, $request->user());
        abort_unless($participant?->isModerator() && $participant->state === MeetingParticipant::ADMITTED, 403, 'เฉพาะหัวห้องเท่านั้น');
        abort_if(! $evenEnded && $room->isEnded(), 409, 'ห้องนี้จบไปแล้ว');

        return $participant;
    }
}
