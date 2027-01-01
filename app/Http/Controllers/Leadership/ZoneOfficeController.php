<?php

namespace App\Http\Controllers\Leadership;

use App\Http\Controllers\Controller;
use App\Models\LeadershipAnnouncement;
use App\Models\LeadershipTask;
use App\Models\User;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneMessage;
use App\Services\KeymanZoneReport;
use App\Services\Leadership\LeadershipMeetings;
use App\Services\Leadership\LeadershipTeam;
use App\Services\Leadership\ZoneSales;
use App\Services\NotificationService;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use App\Support\LeadershipPanel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * แผงผู้จัดการเขต (/user/zone-office): เขต ร้าน งาน ประกาศ และรายได้ของตัวเองเท่านั้น (เจ้าของสั่ง 2027-01-01)
 *
 * สิทธิ์: อนุมัติแล้ว หรือถือเขตอยู่ (middleware 'leadership:zone') · ผู้ดูแลระบบสูงสุดเลือกดูของใครก็ได้ แต่ดูอย่างเดียว · ไม่แสดงส่วนแบ่งของ CEO และยอดขายของร้าน
 */
class ZoneOfficeController extends Controller
{
    private const SHOP_FILTERS = ['all' => 'ทุกร้าน', 'active' => 'มีบิลใน 30 วัน', 'quiet' => 'ไม่มีบิล 30 วัน', 'new' => 'เปิดใหม่ 30 วัน'];

    private const TASK_TABS = ['open' => 'ต้องทำ', 'done' => 'เสร็จแล้ว'];

    public function __construct(private readonly LeadershipTeam $team) {}

    public function dashboard(Request $request, ZoneSales $sales, KeymanZoneReport $income, LeadershipMeetings $meetings, ZoneMapService $zones): View
    {
        $user = $this->subject($request);
        $id = (int) $user->id;
        $approved = $this->approved($request);
        $codes = $this->team->codes($id);
        $shops = $sales->shops($codes);
        $mine = LeadershipTask::query()->where('assigned_to', $id);

        return view('leadership.zone.dashboard', [
            'approved' => $approved,
            'name' => $this->team->names([$id])[$id] ?? $user->name,
            'codes' => $codes,
            'bills' => $sales->compare(30, $codes),
            'shops' => $shops,
            'quiet' => $shops->where('bills', 0)->count(),
            'income' => $income->forMonth(now(), $id),
            'check' => ! $approved && ZoneManagerQualification::enabled() ? app(ZoneManagerQualification::class)->for($id) : null,
            'deadline' => ! $approved && ($d = ZoneManagerQualification::upcomingDeadline()) ? ZoneManagerAppointment::thaiDate($d) : null,
            'letter' => ZoneManagerAppointment::query()->where('user_id', $id)->where('status', ZoneManagerAppointment::STATUS_ACTIVE)->latest('id')->get()->first(fn ($a) => $a->isValid()),
            'unread' => $zones->unreadCount($user),
            // เฉพาะเรื่องที่ผู้ร้องเรียนเลือกส่งถึงผู้จัดการเขตเอง (ZoneComplaintService::tellManager)
            'complaints' => ZoneMessage::query()->with('sender:id,name')->where('recipient_id', $id)->where('body', 'like', '📣 ร้องเรียน%')->latest('id')->limit(4)->get(),
            'tasks' => (clone $mine)->open()->byUrgency()->limit(5)->get(),
            'taskCount' => (clone $mine)->open()->count(),
            'lateCount' => (clone $mine)->overdue()->count(),
            'meetings' => $meetings->upcoming($user),
            'announcements' => LeadershipAnnouncement::query()->visibleTo($approved)->orderByDesc('pinned')->latest('id')->limit(3)->get(),
            'unreadNews' => LeadershipAnnouncement::query()->visibleTo($approved)->unreadBy($id)->count(),
        ]);
    }

    /** ผังเขตของฉัน: จังหวัด → อำเภอ */
    public function zones(Request $request): View
    {
        return view('leadership.zone.zones', ['territory' => $this->team->territory((int) $this->subject($request)->id), 'approved' => $this->approved($request)]);
    }

    public function shops(Request $request, ZoneSales $sales, ZoneMapService $zones): View
    {
        $codes = $this->team->codes((int) $this->subject($request)->id);
        $index = $zones->amphoeIndexOrFail();
        $districts = collect($codes)->mapWithKeys(fn ($c) => [$c => isset($index[$c]) ? $index[$c][0].' · '.$index[$c][2] : $c])->all();
        $filter = isset(self::SHOP_FILTERS[$request->query('filter')]) ? $request->query('filter') : 'all';
        $district = isset($districts[$request->query('district')]) ? (string) $request->query('district') : '';
        $q = is_string($request->query('q')) ? mb_strtolower(trim(mb_substr($request->query('q'), 0, 60))) : '';

        $all = $sales->shops($codes);
        $by = fn (string $f) => match ($f) {
            'active' => $all->where('bills', '>', 0),
            'quiet' => $all->where('bills', 0),
            'new' => $all->filter(fn ($s) => $s['since']?->gte(today()->subDays(29))),
            default => $all,
        };
        $rows = $by($filter)->filter(fn ($s) => ($district === '' || $s['code'] === $district) && ($q === '' || str_contains(mb_strtolower($s['name']), $q)))
            ->sortBy([['bills', 'desc'], ['name', 'asc']])->values();
        $page = max(1, $request->integer('page', 1));

        return view('leadership.zone.shops', [
            'filters' => self::SHOP_FILTERS, 'filter' => $filter, 'districts' => $districts, 'district' => $district, 'q' => $q,
            'counts' => collect(self::SHOP_FILTERS)->map(fn ($l, $f) => $by($f)->count())->all(),
            'shops' => (new LengthAwarePaginator($rows->forPage($page, 30)->values(), $rows->count(), 30, $page, ['path' => $request->url()]))->withQueryString(),
        ]);
    }

    public function tasks(Request $request): View
    {
        $tab = $request->query('tab') === 'done' ? 'done' : 'open';
        $mine = LeadershipTask::query()->where('assigned_to', $this->subject($request)->id);

        return view('leadership.zone.tasks', [
            'tab' => $tab,
            'tabs' => self::TASK_TABS,
            'counts' => ['open' => (clone $mine)->open()->count(), 'done' => (clone $mine)->where('status', LeadershipTask::DONE)->count()],
            'tasks' => ($tab === 'done' ? $mine->where('status', LeadershipTask::DONE)->latest('done_at') : $mine->open()->byUrgency())->with('creator:id,name')->paginate(20)->withQueryString(),
        ]);
    }

    /** เริ่มงาน หรือรายงานว่าเสร็จ */
    public function updateTask(Request $request, LeadershipTask $task, NotificationService $notifications): RedirectResponse
    {
        abort_unless((int) $task->assigned_to === (int) $request->user()->id, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in([LeadershipTask::DOING, LeadershipTask::DONE])],
            'report' => ['nullable', 'string', 'max:3000'],
        ]);
        $done = $data['status'] === LeadershipTask::DONE;

        $changed = DB::transaction(function () use ($task, $data, $done, $request, $notifications) {
            $n = LeadershipTask::query()->whereKey($task->id)->whereIn('status', $done ? LeadershipTask::OPEN : [LeadershipTask::TODO])
                ->update(['status' => $data['status'], 'done_at' => $done ? now() : null] + ($done ? ['report' => $data['report'] ?? null] : []));
            if ($n && $done && $task->creator && (int) $task->created_by !== (int) $request->user()->id) {
                $notifications->create($task->creator, 'leadership_task', 'งานเสร็จแล้ว: '.$task->title,
                    ($this->team->names([(int) $request->user()->id])[(int) $request->user()->id] ?? $request->user()->name).' รายงานผลแล้ว',
                    ['task_id' => $task->id], route('user.ceo.tasks', ['tab' => 'done']), 'ดูผลงาน');
            }

            return $n;
        });

        return back()->with($changed ? 'success' : 'error', match (true) {
            ! $changed => 'สถานะงานเปลี่ยนไปแล้ว กรุณาดูรายการล่าสุด',
            $done => 'ส่งผลงานแล้ว',
            default => 'เริ่มงานแล้ว',
        });
    }

    public function announcements(Request $request): View
    {
        $id = (int) $this->subject($request)->id;
        $items = LeadershipAnnouncement::query()->visibleTo($this->approved($request))->with('author:id,name')
            ->withCount(['readers as seen' => fn ($q) => $q->where('users.id', $id)])
            ->orderByDesc('pinned')->latest('id')->paginate(10);

        // เปิดหน้าแล้ว = อ่านแล้ว (ป้าย "ใหม่" ยังขึ้นในรอบนี้เพราะนับไว้ก่อนบันทึก)
        // ผู้ดูแลระบบสูงสุดเปิดดูแทน ไม่นับว่าเจ้าตัวอ่านแล้ว
        if ($id === (int) $request->user()->id) {
            DB::table('leadership_announcement_reads')->insertOrIgnore($items->getCollection()->where('seen', 0)
                ->map(fn ($a) => ['announcement_id' => $a->id, 'user_id' => $id, 'read_at' => now()])->values()->all());
        }

        return view('leadership.zone.announcements', ['items' => $items]);
    }

    /** เจ้าของแผงที่กำลังดู พร้อมส่งตัวเลือกผู้จัดการเขตให้ทุกหน้า */
    private function subject(Request $request): User
    {
        if ($known = $request->attributes->get('zone_subject')) {
            return $known;
        }

        $viewer = $request->user();
        $names = null;
        if ($viewer->isSuperAdmin()) {
            $names = $this->team->names($this->team->memberIds());
            asort($names);
        }
        $subject = LeadershipPanel::zoneSubject($request, array_keys($names ?? []));
        view()->share(['picker' => $names, 'subjectId' => (int) $subject->id, 'viewing' => ! $subject->is($viewer)]);

        $request->attributes->set('zone_subject', $subject);

        return $subject;
    }

    private function approved(Request $request): bool
    {
        return LeadershipPanel::zoneStage($this->subject($request)) === LeadershipPanel::APPROVED;
    }
}
