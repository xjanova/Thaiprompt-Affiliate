<?php

namespace App\Http\Controllers\Leadership;

use App\Http\Controllers\Controller;
use App\Models\FreshMarketSeller;
use App\Models\GpSplitPayout;
use App\Models\LeadershipAnnouncement;
use App\Models\LeadershipTask;
use App\Models\MeetingRoom;
use App\Models\MlmMember;
use App\Models\Rider;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\ZoneManagerAppointment;
use App\Services\KeymanZoneReport;
use App\Services\Leadership\LeadershipMeetings;
use App\Services\Leadership\LeadershipTeam;
use App\Services\Leadership\ZoneSales;
use App\Services\MlmAdminOverviewService;
use App\Services\NotificationService;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use App\Services\ZoneReportService;
use App\Support\BoardVisibility;
use App\Support\GpPayoutLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * แผง CEO (/user/ceo): ภาพรวมแพลตฟอร์ม ทีมผู้จัดการเขต ผังองค์กร มอบหมายงาน และประกาศ (เจ้าของสั่ง 2027-01-01)
 *
 * สิทธิ์: ไอดี CEO และผู้ดูแลระบบสูงสุด ตรวจที่ routes ด้วย middleware 'leadership:ceo' ทุกหน้า
 */
class CeoController extends Controller
{
    private const PERIODS = [7 => '7 วัน', 30 => '30 วัน', 90 => '90 วัน'];

    private const TEAM_FILTERS = ['all' => 'ทั้งหมด', 'approved' => 'อนุมัติแล้ว', 'waiting' => 'รออนุมัติ', 'quiet' => 'ยังไม่มีบิลเดือนนี้', 'late' => 'งานเลยกำหนด'];

    private const TASK_TABS = ['open' => 'ต้องติดตาม', 'late' => 'เลยกำหนด', 'done' => 'เสร็จแล้ว', 'cancelled' => 'ยกเลิก'];

    public function __construct(private readonly LeadershipTeam $team) {}

    public function dashboard(Request $request, ZoneSales $sales, ZoneReportService $report, KeymanZoneReport $income, LeadershipMeetings $meetings): View
    {
        $days = isset(self::PERIODS[$request->integer('days')]) ? $request->integer('days') : 30;
        $members = $this->team->rows();
        $zones = $report->rows();
        $complaints = Ticket::query()->whereJsonContains('tags', 'zone_complaint')->whereNotIn('status', ['resolved', 'closed']);

        return view('leadership.ceo.dashboard', [
            'days' => $days,
            'periods' => self::PERIODS,
            'sales' => $sales->compare($days),
            'growth' => $this->growth($days),
            'zoneTotals' => $report->totals($zones),
            'regions' => collect($zones)->groupBy('region')->map(fn ($rows) => $report->totals($rows->all()))->all(),
            'regionNames' => ZoneMapService::REGIONS,
            'pool' => $income->forMonth(now()),
            'ceoShare' => round((float) GpPayoutLedger::query(fn ($q) => $q->where('role', GpSplitPayout::ROLE_CEO)
                ->where('status', GpSplitPayout::STATUS_PAID)->where('created_at', '>=', now()->startOfMonth()))->sum('amount'), 2),
            'attention' => $this->attention($members, (clone $complaints)->count()),
            // กระดานอันดับ: บัญชี CEO และผู้ดูแลระบบสูงสุดไม่ขึ้นบอร์ด (เจ้าของสั่ง 2026-12-27)
            'leaders' => $members->where('bills', '>', 0)->whereNotIn('id', BoardVisibility::hiddenUserIds())->sortByDesc('bills')->take(5)->values(),
            'complaints' => $complaints->latest('id')->limit(5)->get(['id', 'ticket_number', 'subject', 'status', 'created_at']),
            'meetings' => $meetings->upcoming($request->user()),
            'tasks' => LeadershipTask::query()->open()->with('assignee:id,name')->byUrgency()->limit(5)->get(),
            'teamCount' => $members->count(),
            'names' => $members->pluck('name', 'id')->all(),
        ]);
    }

    public function team(Request $request): View
    {
        $filter = isset(self::TEAM_FILTERS[$request->query('filter')]) ? $request->query('filter') : 'all';
        $q = is_string($request->query('q')) ? mb_strtolower(trim(mb_substr($request->query('q'), 0, 60))) : '';
        $all = $this->team->rows();
        $by = fn (string $f) => match ($f) {
            'approved' => $all->where('approved', true),
            'waiting' => $all->where('approved', false),
            'quiet' => $all->where('zones', '>', 0)->where('bills', 0),
            'late' => $all->where('late', '>', 0),
            default => $all,
        };
        $digits = preg_replace('/\D+/', '', $q);

        return view('leadership.ceo.team', [
            'filters' => self::TEAM_FILTERS,
            'filter' => $filter,
            'q' => $q,
            'counts' => collect(self::TEAM_FILTERS)->map(fn ($label, $f) => $by($f)->count())->all(),
            'rows' => $by($filter)->filter(fn ($r) => $q === ''
                || str_contains(mb_strtolower($r['name'].' '.$r['account'].' '.$r['code'].' '.implode(' ', array_keys($r['provinces']))), $q)
                || (strlen($digits) >= 4 && str_contains(preg_replace('/\D+/', '', $r['phone']), $digits)))->values(),
        ]);
    }

    public function member(int $user): View
    {
        $row = $this->team->rows()->firstWhere('id', $user);
        abort_if($row === null, 404, 'ไม่พบคนนี้ในทีมผู้จัดการเขต');

        return view('leadership.ceo.member', [
            'm' => $row,
            'territory' => $this->team->territory($user),
            'tasks' => LeadershipTask::query()->where('assigned_to', $user)->orderByRaw("status IN ('todo','doing') DESC")->byUrgency()->limit(20)->get(),
        ]);
    }

    /** ผังองค์กร: ภาค → ผู้จัดการเขต และผังผู้บริหาร 20 ชั้นของทั้งระบบ */
    public function org(Request $request, ZoneReportService $report, MlmAdminOverviewService $mlm): View
    {
        $tab = $request->query('tab') === 'business' ? 'business' : 'zones';
        $regions = [];
        if ($tab === 'zones') {
            foreach (collect($report->rows())->groupBy('region') as $region => $rows) {
                $regions[] = [
                    'name' => ZoneMapService::REGIONS[$region] ?? $region,
                    'totals' => $report->totals($rows->all()),
                    'managers' => $report->managers($rows->all()),
                ];
            }
        }

        return view('leadership.ceo.org', [
            'tab' => $tab,
            'regions' => $regions,
            'tree' => $tab === 'business' ? $this->treePage($mlm->managementTops()) : null,
        ]);
    }

    /** JSON ของผังผู้บริหาร: ลูกตรงของ node หรือผลค้นหา */
    public function orgNodes(Request $request, MlmAdminOverviewService $mlm): JsonResponse
    {
        $data = $request->validate(['node' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1'], 'q' => ['nullable', 'string', 'max:60']]);
        if (($data['q'] ?? '') !== '') {
            return response()->json(['owner' => null, 'path' => [], 'page' => 1, 'last_page' => 1, 'items' => array_map($this->treeNode(...), $mlm->managementSearch($data['q']))]);
        }
        $page = (int) ($data['page'] ?? 1);

        return response()->json($this->treePage(isset($data['node'])
            ? $mlm->managementChildren(MlmMember::query()->findOrFail($data['node']), $page)
            : $mlm->managementTops($page)));
    }

    public function tasks(Request $request): View
    {
        $tab = isset(self::TASK_TABS[$request->query('tab')]) ? $request->query('tab') : 'open';
        $names = $this->team->names($this->team->memberIds());
        asort($names);
        $by = fn (string $t) => match ($t) {
            'late' => LeadershipTask::query()->overdue(),
            'done', 'cancelled' => LeadershipTask::query()->where('status', $t),
            default => LeadershipTask::query()->open(),
        };
        $query = $by($tab)->with('assignee:id,name');

        return view('leadership.ceo.tasks', [
            'tab' => $tab,
            'tabs' => self::TASK_TABS,
            'counts' => collect(self::TASK_TABS)->map(fn ($l, $t) => $by($t)->count())->all(),
            'tasks' => (in_array($tab, ['done', 'cancelled'], true) ? $query->latest('updated_at')->latest('id') : $query->byUrgency())->paginate(20)->withQueryString(),
            'names' => $names,
            'picked' => array_values(array_intersect([$request->integer('to')], array_keys($names))),
        ]);
    }

    public function storeTask(Request $request, NotificationService $notifications): RedirectResponse
    {
        $ids = $this->team->memberIds();
        $data = $request->validate([
            'batch' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:150'],
            'details' => ['nullable', 'string', 'max:3000'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:2038-01-01'],
            'to' => ['required', 'array', 'min:1', 'max:1000'],
            'to.*' => ['integer', 'distinct', Rule::in($ids)],
        ], [
            'title.required' => 'ใส่ชื่องานก่อน',
            'to.required' => 'เลือกผู้รับงานอย่างน้อย 1 คน',
            'to.*.in' => 'รายชื่อทีมเปลี่ยนไป กรุณาเลือกผู้รับใหม่',
            'due_date.after_or_equal' => 'กำหนดส่งต้องเป็นวันนี้หรือหลังจากนี้',
        ]);

        $count = DB::transaction(function () use ($data, $request, $notifications) {
            $n = 0;
            foreach (User::query()->whereIn('id', $data['to'])->get() as $user) {
                $task = LeadershipTask::query()->createOrFirst(['batch' => $data['batch'], 'assigned_to' => $user->id], [
                    'created_by' => $request->user()->id, 'title' => $data['title'], 'details' => $data['details'] ?? null,
                    'urgent' => $request->boolean('urgent'), 'due_date' => $data['due_date'] ?? null, 'status' => LeadershipTask::TODO,
                ]);
                if ($task->wasRecentlyCreated) {
                    $n++;
                    $notifications->create($user, 'leadership_task', ($task->urgent ? 'งานด่วน: ' : 'งานใหม่: ').$task->title,
                        $task->due_date ? 'กำหนดส่ง '.ZoneManagerAppointment::thaiDate($task->due_date) : 'ไม่มีกำหนดส่ง',
                        ['task_id' => $task->id], route('user.zone-office.tasks'), 'ดูงาน');
                }
            }

            return $n;
        });

        return redirect()->route('user.ceo.tasks')->with('success', $count > 0 ? "มอบงานให้ {$count} คนแล้ว" : 'งานนี้ส่งไปแล้ว ไม่ได้สร้างซ้ำ');
    }

    /** ยกเลิกงาน หรือส่งงานที่เสร็จแล้วกลับไปทำต่อ */
    public function updateTask(Request $request, LeadershipTask $task, NotificationService $notifications): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['cancel', 'reopen'])]])['action'];
        [$from, $to, $title] = $action === 'cancel'
            ? [LeadershipTask::OPEN, LeadershipTask::CANCELLED, 'ยกเลิกงาน: ']
            : [[LeadershipTask::DONE], LeadershipTask::DOING, 'ส่งกลับให้ทำต่อ: '];

        // เปลี่ยนเฉพาะเมื่อสถานะยังเป็นแบบที่เห็นบนจอ (ผู้รับอาจเพิ่งกดเสร็จพร้อมกัน)
        $changed = LeadershipTask::query()->whereKey($task->id)->whereIn('status', $from)->update(['status' => $to, 'done_at' => null]);
        if (! $changed) {
            return back()->with('error', 'สถานะงานเปลี่ยนไปแล้ว กรุณาดูรายการล่าสุด');
        }
        if ($task->assignee) {
            $notifications->create($task->assignee, 'leadership_task', $title.$task->title, 'เปิดดูรายละเอียดในหน้างานของคุณ', ['task_id' => $task->id], route('user.zone-office.tasks'), 'ดูงาน');
        }

        return back()->with('success', $action === 'cancel' ? 'ยกเลิกงานแล้ว' : 'ส่งงานกลับแล้ว');
    }

    public function announcements(): View
    {
        return view('leadership.ceo.announcements', [
            'items' => LeadershipAnnouncement::query()->with('author:id,name')->withCount('readers')->orderByDesc('pinned')->latest('id')->paginate(15),
            'audiences' => LeadershipAnnouncement::AUDIENCES,
            'sizes' => [
                LeadershipAnnouncement::APPROVED => count($this->team->memberIds(false)),
                LeadershipAnnouncement::ALL => count($this->team->memberIds()),
            ],
        ]);
    }

    public function storeAnnouncement(Request $request, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'batch' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', Rule::in(array_keys(LeadershipAnnouncement::AUDIENCES))],
        ], ['title.required' => 'ใส่หัวข้อประกาศก่อน', 'body.required' => 'ใส่เนื้อหาประกาศก่อน']);

        $count = DB::transaction(function () use ($data, $request, $notifications) {
            $item = LeadershipAnnouncement::query()->createOrFirst(['batch' => $data['batch']], [
                'user_id' => $request->user()->id, 'title' => $data['title'], 'body' => $data['body'],
                'audience' => $data['audience'], 'pinned' => $request->boolean('pinned'),
            ]);
            if (! $item->wasRecentlyCreated) {
                return 0;
            }
            $users = User::query()->whereIn('id', $this->team->memberIds($item->audience === LeadershipAnnouncement::ALL))->where('id', '!=', $request->user()->id)->get();
            foreach ($users as $user) {
                $notifications->create($user, 'leadership_announcement', 'ประกาศ: '.$item->title, mb_strimwidth(preg_replace('/\s+/u', ' ', $item->body), 0, 160, '…'),
                    ['announcement_id' => $item->id], route('user.zone-office.announcements'), 'อ่านประกาศ');
            }

            return $users->count();
        });

        return redirect()->route('user.ceo.announcements')->with('success', $count > 0 ? "ส่งประกาศถึง {$count} คนแล้ว" : 'บันทึกประกาศแล้ว');
    }

    public function destroyAnnouncement(LeadershipAnnouncement $announcement): RedirectResponse
    {
        $announcement->delete();

        return back()->with('success', 'ลบประกาศแล้ว');
    }

    /** เชิญผู้จัดการเขตทั้งทีมเข้าห้องที่ตัวเองจัด */
    public function inviteTeam(Request $request, MeetingRoom $room, LeadershipMeetings $meetings): RedirectResponse
    {
        abort_unless((int) $room->host_id === (int) $request->user()->id, 403, 'เชิญได้เฉพาะห้องที่คุณเป็นผู้จัด');
        if ($room->isEnded() || $room->isClosing() || $room->pastBookingDay()) {
            return back()->with('error', 'ห้องนี้ปิดแล้วหรือเลยวันนัด สร้างห้องใหม่ก่อนเชิญ');
        }
        $n = $meetings->inviteTeam($room, $request->user(), $request->boolean('waiting'));

        return back()->with($n > 0 ? 'success' : 'info', $n > 0 ? "ส่งลิงก์ห้องถึงผู้จัดการเขต {$n} คนแล้ว" : 'ทุกคนได้ลิงก์ห้องนี้แล้ว');
    }

    /**
     * สมาชิก ร้าน ไรเดอร์ และนักธุรกิจใหม่ในช่วงนี้เทียบช่วงก่อน
     *
     * @return array<string, array{total: int, now: int, before: int}>
     */
    private function growth(int $days): array
    {
        $from = today()->subDays($days - 1);
        $before = $from->copy()->subDays($days);
        $count = function (\Closure $query, string $column = 'created_at') use ($from, $before): array {
            return [
                'total' => $query()->count(),
                'now' => $query()->where($column, '>=', $from)->count(),
                'before' => $query()->where($column, '>=', $before)->where($column, '<', $from)->count(),
            ];
        };
        $sum = fn (array $a, array $b) => ['total' => $a['total'] + $b['total'], 'now' => $a['now'] + $b['now'], 'before' => $a['before'] + $b['before']];

        return [
            'members' => $count(fn () => User::query()),
            'business' => $count(fn () => MlmMember::query()->where('member_type', MlmMember::TYPE_BUSINESS), 'business_since'),
            'shops' => $sum($count(fn () => FreshMarketSeller::query()->active()), $count(fn () => VendorStore::query()->active())),
            'riders' => $count(fn () => Rider::query()->approved()),
        ];
    }

    /**
     * เรื่องที่ต้องตัดสินใจ เฉพาะข้อที่มีจริง
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $members
     * @return array<int, array{tone: string, icon: string, title: string, text: string, url: string|null, count: int}>
     */
    private function attention($members, int $complaints): array
    {
        $deadline = ZoneManagerQualification::enabled() ? ZoneManagerQualification::upcomingDeadline() : null;
        $waiting = $members->where('approved', false);
        $ready = $waiting->filter(fn ($m) => $m['check']['passed'] ?? false)->count();
        $late = LeadershipTask::query()->overdue()->count();
        $items = [
            [$ready, 'ok', 'award', 'ผ่านคุณสมบัติครบ รออนุมัติ', 'ตรวจแล้วแจ้งผู้ดูแลระบบให้เพิ่มชื่อเป็นผู้จัดการเขต', route('user.ceo.team', ['filter' => 'waiting'])],
            [$late, 'bad', 'clock', 'งานเลยกำหนด', 'ติดตามผู้รับงานหรือปรับกำหนดใหม่', route('user.ceo.tasks', ['tab' => 'late'])],
            [$complaints, 'bad', 'info', 'เรื่องร้องเรียนในพื้นที่ยังไม่ปิด', 'ดูรายการล่าสุดด้านล่าง', '#ceo-complaints'],
            [$waiting->count(), 'warn', 'users', 'ดูแลเขตอยู่แต่ยังไม่ได้รับอนุมัติ', $deadline ? 'ต้องผ่านคุณสมบัติก่อน '.ZoneManagerAppointment::thaiDate($deadline).' ไม่เช่นนั้นระบบปล่อยเขตคืน' : 'ดูว่าแต่ละคนขาดคุณสมบัติข้อไหน', route('user.ceo.team', ['filter' => 'waiting'])],
            [$members->where('zones', '>', 0)->where('bills', 0)->count(), 'warn', 'store', 'ยังไม่มีบิลในเขตเดือนนี้', 'ชวนคุยเรื่องเปิดร้านและกระตุ้นยอด', route('user.ceo.team', ['filter' => 'quiet'])],
            [$members->where('approved', true)->where('zones', '>', 0)->whereNull('letter')->count(), 'info', 'award', 'อนุมัติแล้วแต่ยังไม่มีหนังสือแต่งตั้ง', 'ออกหนังสือและใบประกาศได้ทันที', route('user.zone-appointments.index')],
        ];

        return array_values(array_map(
            fn ($i) => array_combine(['count', 'tone', 'icon', 'title', 'text', 'url'], $i),
            array_filter($items, fn ($i) => $i[0] > 0)
        ));
    }

    /** @param array<string, mixed> $page */
    private function treePage(array $page): array
    {
        return ['owner' => $page['owner'] ? $this->treeNode($page['owner']) : null, 'items' => array_map($this->treeNode(...), $page['items'])] + $page;
    }

    /** ส่งเท่าที่ผังใช้ (ไม่ส่งอีเมลและลิงก์หลังบ้าน) */
    private function treeNode(array $n): array
    {
        return array_intersect_key($n, array_flip(['id', 'name', 'code', 'status', 'since', 'children', 'paid_month', 'parent']));
    }
}
