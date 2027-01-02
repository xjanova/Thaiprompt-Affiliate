<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\PlatformWallet;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneManagerCandidate;
use App\Models\ZoneManagerProfile;
use App\Services\GpSplitService;
use App\Services\KeymanZoneReport;
use App\Services\ManagementTreeService;
use App\Services\SettingAuditService;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use App\Support\GpPayoutLedger;
use App\Support\TransactionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * หน้าแอดมิน "แบ่งค่า GP" (admin.pricing.gp-split)
 *
 * ตั้ง % ของ แพลตฟอร์ม / CEO / ฝ่ายบริหาร / ค่าบริหารสายงาน (รวม 100%),
 * ไอดี CEO, ไอดีคีย์แมน (ได้เฉพาะออเดอร์ในเขตที่ดูแล), % ต่อชั้นของผังบริหารสายงาน (ไม่เกิน 20 ชั้น เป็นสัดส่วน ระบบหารด้วยผลรวม)
 * ทุกการแก้บันทึกประวัติผ่าน SettingAuditService
 *
 * (2026-12-18) เลือก CEO / ฝ่ายบริหารด้วยช่องค้นหา (searchUsers) แทนการพิมพ์ไอดีเอง
 * ฟอร์มยังส่ง ceo_user_id (ไอดีเดียวหรือว่าง) และ keymen_user_ids (ไอดีคั่นจุลภาค) ผ่าน hidden input เหมือนเดิม
 */
class GpSplitSettingsController extends Controller
{
    /**
     * คอลัมน์ users ที่ตัวเลือกผู้รับใช้ (ห้ามเพิ่มรหัสผ่าน/โทเคน)
     */
    private const PICKER_COLUMNS = ['id', 'name', 'email', 'phone', 'blocked_at', 'profile_picture', 'line_picture_url'];

    /**
     * จำนวนแถว "จองเขตอยู่แต่ไม่มีบทบาท" สูงสุดที่แสดงในตารางบทบาท (ตอนเปิดให้ทุกคนจองเขต อาจมีหลายคน)
     */
    private const EXTRA_ZONE_ROWS = 100;

    /**
     * จำนวนผลค้นหาสูงสุดต่อครั้ง
     */
    private const SEARCH_LIMIT = 10;

    public function __construct(
        private readonly GpSplitService $service,
        private readonly SettingAuditService $audit,
        private readonly ManagementTreeService $tree,
        private readonly ZoneManagerQualification $qualification,
    ) {}

    /**
     * หน้าตั้งค่า + สรุปยอดที่แบ่งแล้ว + ยอดกระเป๋ากลาง
     */
    public function index(Request $request)
    {
        $config = $this->service->config();

        // ค่าเริ่มของตัวเลือก CEO / ฝ่ายบริหาร: เพิ่งบันทึกไม่ผ่าน → ใช้ค่าที่เลือกค้างไว้ (old input) ไม่งั้นใช้ค่าตั้งปัจจุบัน
        $ceoRaw = $request->old('ceo_user_id', $config['ceo_user_id']);
        $ceoId = is_numeric($ceoRaw) && (int) $ceoRaw > 0 ? (int) $ceoRaw : null;
        // ไม่ cast เป็น string — old input อาจเป็น array (ฟอร์มถูกแก้) normalizeUserIds รับได้ทั้งสองแบบ
        $keymenIds = GpSplitService::normalizeUserIds($request->old('keymen_user_ids', implode(', ', $config['keymen_user_ids'])));
        // ผู้จัดการเขต (ข้อ 5, 2026-12-19) — รายชื่อแยกจากคีย์แมน
        $zoneIds = GpSplitService::normalizeUserIds($request->old('zone_manager_user_ids', implode(', ', ZoneMapService::configuredManagerIds())));

        // ตารางบทบาท (เจ้าของสั่ง 2026-12-20 "เห็นชัดว่าใครเป็นใคร ใครได้อะไร เป็นตารางแก้ไข")
        // 1 คน = 1 แถว · ติ๊กบทบาท CEO / คีย์แมน GP / ผู้จัดการเขต แยกกัน · รายชื่อยังเก็บในค่าตั้งเดิมแยกกันเหมือนเดิม
        // + คนที่จองเขต/ลงทะเบียนผู้จัดการเขตไว้แต่ไม่อยู่ในรายชื่อไหน (เช่น จองตอนเปิดให้ทุกคน) แสดงเป็นแถว "ไม่มีบทบาท"
        $listed = array_values(array_unique(array_filter(array_merge([$ceoId], $keymenIds, $zoneIds))));
        $extraIds = ZoneManagerProfile::query()->whereNotIn('user_id', $listed ?: [0])->pluck('user_id')
            ->merge(ZoneClaim::query()->whereNotIn('user_id', $listed ?: [0])->distinct()->pluck('user_id'))
            ->map(fn ($id) => (int) $id)->unique()->sort()->take(self::EXTRA_ZONE_ROWS)->values()->all();

        $allIds = array_values(array_unique(array_merge($listed, $extraIds)));
        $rows = $allIds === [] ? [] : $this->pickerRows(User::whereIn('id', $allIds)->get(self::PICKER_COLUMNS));

        // ไอดีที่หาผู้ใช้ไม่เจอ (ลบไปแล้ว/พิมพ์ผิดในค่าเก่า) → แถว "ไม่พบผู้ใช้" ให้แอดมินลบแถวเอง
        $toRow = fn (int $id): array => $rows[$id] ?? $this->missingRow($id);
        $savedCeo = $config['ceo_user_id'] ? (int) $config['ceo_user_id'] : null;
        $savedZone = ZoneMapService::configuredManagerIds();
        $roleRows = [];
        foreach ($allIds as $id) {
            $roleRows[] = $toRow($id) + [
                'roles' => [
                    'ceo' => $id === $ceoId,
                    'keyman' => in_array($id, $keymenIds, true),
                    'zone' => in_array($id, $zoneIds, true),
                ],
                // บทบาทตามค่าที่บันทึกอยู่ (ไว้เทียบว่าแก้อะไรไปแล้วแต่ยังไม่กดบันทึก)
                'saved' => [
                    'ceo' => $id === $savedCeo,
                    'keyman' => in_array($id, $config['keymen_user_ids'], true),
                    'zone' => in_array($id, $savedZone, true),
                ],
            ];
        }

        // รวมทุกแหล่ง: ออเดอร์ร้านค้า อาหาร ค่าเที่ยวไรเดอร์ ค่าหิ้ว (GpPayoutLedger)
        $totals = GpPayoutLedger::query(fn ($q) => $q->where('status', '!=', GpSplitPayout::STATUS_REVERSED))
            ->select('role', DB::raw('SUM(amount) as total'), DB::raw(GpPayoutLedger::DISTINCT_ORDER_SQL.' as orders'))
            ->groupBy('role')
            ->get()
            ->keyBy('role');

        // รากกลางผังผู้บริหาร (สมาชิกใหม่/อัปเกรดที่หานักธุรกิจด้านบนไม่เจอ ต่อใต้คนนี้)
        $rootId = $this->tree->rootMemberId();
        $rootMember = $rootId ? MlmMember::with('user:id,name')->find($rootId) : null;

        $zoneMap = app(ZoneMapService::class);
        $unapprovedZones = $zoneMap->unapprovedHoldings();

        // ไฟล์แผนที่อำเภออ่านไม่ได้ → หน้านี้ต้องยังเปิดได้ (เป็นที่ปิดระบบแบ่งเงินและดูออเดอร์ที่ค้าง)
        try {
            $shopsWithoutZone = app(\App\Services\OrderZoneService::class)->shopsWithoutZone();
        } catch (\RuntimeException $e) {
            report($e);
            $shopsWithoutZone = null;
        }

        return view('admin.pricing.gp-split', [
            'config' => $config,
            'rootMember' => $rootMember,
            'roleRows' => $roleRows,
            'zoneOpenToAll' => (bool) $request->old('zone_open_to_all', ZoneMapService::configuredOpenToAll()),
            'totals' => $totals,
            // อ่านตาม slug ตรง ๆ — ไม่ใช้ GpSplitService::centralWallet() ที่สร้างกระเป๋าเมื่อยังไม่มี (หน้านี้เป็น GET)
            'centralBalance' => round((float) (PlatformWallet::query()->where('slug', GpSplitService::CENTRAL_WALLET_SLUG)->value('balance') ?? 0), 2),
            'recent' => self::newestFirst(GpPayoutLedger::query())
                ->with(['order:id,order_number', 'foodOrder:id,order_number', 'user:id,name'])
                ->paginate(30),
            'sourceLabels' => GpPayoutLedger::sourceLabels(),
            // ออเดอร์ที่ cron แบ่งไม่สำเร็จ (gp_split_attempts) — ให้แอดมินเห็นว่าค้างตรงไหน
            'stuckOrders' => $this->service->stuckOrders(),
            'configErrors' => GpSplitService::validateConfig($config),
            // ร้านที่ยังไม่รู้ว่าอยู่อำเภอไหน — ส่วนแบ่งกองคีย์แมนของร้านพวกนี้ไม่มีผู้ดูแลเขตได้รับ
            // null = อ่านไฟล์แผนที่อำเภอไม่ได้
            'shopsWithoutZone' => $shopsWithoutZone,
            // เขตที่คนยังไม่ได้รับอนุมัติถืออยู่ + คนที่รับเขตต่อได้ (อนุมัติแล้วและบัญชีไม่ถูกระงับ)
            'unapprovedZones' => $unapprovedZones,
            'zoneRecipients' => $unapprovedZones === [] ? collect()
                : User::query()->whereIn('id', $zoneMap->approvedIds())->whereNull('blocked_at')->orderBy('name')->get(['id', 'name']),
            // เกณฑ์คุณสมบัติผู้จัดการเขต (2026-12-30)
            'zoneRules' => [
                'enabled' => ZoneManagerQualification::enabled(),
                'min_bills' => ZoneManagerQualification::minBills(),
                'trial_days' => ZoneManagerQualification::trialDays(),
                'deadline' => ZoneManagerQualification::deadline()?->format('Y-m-d') ?? '',
                'reminders' => filter_var(Setting::get(ZoneManagerQualification::KEY_REMINDERS, false), FILTER_VALIDATE_BOOLEAN),
                'candidates' => $this->zoneCandidates($zoneMap),
                'course_ids' => $this->qualification->requiredCourses()->modelKeys(),
                'courses' => $this->qualification->selectableCourses(),
            ],
            'maxLevels' => GpSplitService::MAX_LEVELS,
            // % ของค่าเที่ยว/ค่าหิ้วเต็มจำนวนที่นำมาแบ่งด้วยสัดส่วนเดียวกัน (ไรเดอร์ได้ 80% → 10%)
            'riderFeePool' => GpSplitService::riderFeePercent(),
            'pageTitle' => 'แบ่งค่า GP',
        ]);
    }

    /**
     * คนที่กดเข้ารับการสอบและยังไม่ได้รับอนุมัติ พร้อมผลล่าสุด — ครบแล้วขึ้นก่อน (100 คนล่าสุด)
     *
     * @return array<int, array<string, mixed>>
     */
    private function zoneCandidates(ZoneMapService $zoneMap): array
    {
        $people = ZoneManagerCandidate::query()->with('user:id,name')->whereNotIn('user_id', $zoneMap->keymanIds())
            ->latest('applied_at')->limit(100)->get();
        $checks = $this->qualification->evaluate($people->pluck('user_id')->all());

        return $people->map(fn (ZoneManagerCandidate $c) => ['id' => $c->user_id, 'name' => (string) $c->user?->name] + $checks[$c->user_id])
            ->sortByDesc('passed')->values()->all();
    }

    /**
     * บันทึกเกณฑ์คุณสมบัติผู้จัดการเขต (admin.pricing.gp-split.zone-rules)
     *
     * มีผลกับคนที่จะเพิ่มและหนังสือแต่งตั้งที่จะออกหลังจากนี้ — คนที่อยู่ในรายชื่อแล้วไม่ถูกถอด
     */
    public function saveZoneRules(Request $request): RedirectResponse
    {
        $back = redirect()->to(route('admin.pricing.gp-split').'#zone-rules');

        $deadline = ZoneManagerQualification::deadline()?->format('Y-m-d') ?? '';
        $validator = Validator::make($request->all(), [
            'enabled' => ['nullable', 'boolean'],
            'reminders' => ['nullable', 'boolean'],
            'min_bills' => ['required', 'integer', 'between:0,100000'],
            'trial_days' => ['required', 'integer', 'between:1,3650'],
            // ค่าเดิมที่พ้นไปแล้วส่งกลับมาได้ (แก้ช่องอื่นอยู่) แต่วันใหม่ต้องเป็นอนาคต ไม่งั้นเขตถูกปล่อยทันที
            'deadline' => ['nullable', 'date_format:Y-m-d', $request->input('deadline') === $deadline ? 'string' : 'after:today'],
            'course_ids' => ['required_if:enabled,1', 'nullable', 'array', 'max:50'],
            'course_ids.*' => ['integer', Rule::in($this->qualification->selectableCourses()->modelKeys())],
        ], [
            'min_bills.*' => 'จำนวนบิลขั้นต่ำต้องเป็นตัวเลข 0 ถึง 100,000',
            'trial_days.*' => 'เวลาทำผลงานต้องเป็นตัวเลข 1 ถึง 3,650 วัน',
            'deadline.*' => 'วันกำหนดต้องเป็นวันหลังจากวันนี้ หรือเว้นว่าง',
            'course_ids.required_if' => 'กรุณาเลือกหลักสูตรที่ต้องรู้อย่างน้อย 1 หลักสูตร',
            '*' => 'มีหลักสูตรที่ปิดไปแล้วหรือไม่มีข้อสอบ กรุณารีเฟรชหน้าแล้วเลือกใหม่',
        ]);
        if ($validator->fails()) {
            return $back->with('error', $validator->errors()->first());
        }

        $courseIds = array_values(array_unique(array_map('intval', (array) $request->input('course_ids', []))));
        sort($courseIds);
        $current = $this->qualification->requiredCourses()->modelKeys();
        sort($current);

        $reminders = filter_var(Setting::get(ZoneManagerQualification::KEY_REMINDERS, false), FILTER_VALIDATE_BOOLEAN) ? '1' : '0';

        $changes = array_filter([
            // ฟอร์มเก่าที่เปิดค้างไว้ไม่มีช่องนี้ → คงค่าเดิม
            [ZoneManagerQualification::KEY_REMINDERS, 'boolean', 'เตือนผู้ถือเขตก่อนหมดเวลา', $reminders, $request->exists('reminders') ? ($request->boolean('reminders') ? '1' : '0') : $reminders],
            [ZoneManagerQualification::KEY_ENABLED, 'boolean', 'ใช้เกณฑ์คุณสมบัติผู้จัดการเขต', ZoneManagerQualification::enabled() ? '1' : '0', $request->boolean('enabled') ? '1' : '0'],
            [ZoneManagerQualification::KEY_MIN_BILLS, 'integer', 'บิลขั้นต่ำของผู้จัดการเขต', (string) ZoneManagerQualification::minBills(), (string) (int) $request->input('min_bills')],
            [ZoneManagerQualification::KEY_TRIAL_DAYS, 'integer', 'เวลาทำผลงานของผู้จัดการเขต (วัน)', (string) ZoneManagerQualification::trialDays(), (string) (int) $request->input('trial_days')],
            // ฟอร์มเก่าที่เปิดค้างไว้ไม่มีช่องนี้ → คงค่าเดิม
            [ZoneManagerQualification::KEY_DEADLINE, 'string', 'ผู้จัดการเขตต้องผ่านก่อนวันที่', $deadline, $request->exists('deadline') ? (string) $request->input('deadline') : $deadline],
            [ZoneManagerQualification::KEY_COURSE_IDS, 'json', 'หลักสูตรที่ผู้จัดการเขตต้องผ่าน', json_encode($current), json_encode($courseIds)],
        ], fn (array $c) => $c[3] !== $c[4]);

        DB::transaction(function () use ($changes, $request) {
            foreach ($changes as [$key, $type, $label, $old, $new]) {
                $this->audit->record($request->user(), Setting::set($key, $new, $type, 'zone_map'), $old, $new, $label, $request->ip());
            }
            if (in_array(ZoneManagerQualification::KEY_DEADLINE, array_column($changes, 0), true)) {
                $this->qualification->applyDeadlineToRunningTrials();
            }
        });

        return $back->with('success', $changes === [] ? 'ไม่มีค่าที่เปลี่ยนแปลง' : 'บันทึกเกณฑ์ผู้จัดการเขตแล้ว');
    }

    /**
     * ย้ายเขตจากคนที่ยังไม่ได้รับอนุมัติให้คนที่อนุมัติแล้ว หรือปล่อยเขตให้ว่าง (admin.pricing.gp-split.zones)
     *
     * กดซ้ำ/สองแอดมินทำพร้อมกัน: รอบหลังไม่เจอเขตที่คนเดิมถืออยู่แล้ว → ไม่ทำอะไร ไม่บันทึกประวัติซ้ำ
     */
    public function reassignZones(Request $request, ZoneMapService $zones): RedirectResponse
    {
        $back = redirect()->to(route('admin.pricing.gp-split').'#zone-claims');

        $validator = Validator::make($request->all(), [
            'mode' => ['required', Rule::in(['transfer', 'release'])],
            'from_user_id' => ['required', 'integer', 'min:1'],
            'codes' => ['required', 'array', 'min:1', 'max:1000'],
            'codes.*' => ['string', 'regex:/^\d{4}$/'],
            'to_user_id' => ['required_if:mode,transfer', 'nullable', 'integer', 'min:1'],
        ], [
            'codes.required' => 'กรุณาเลือกอย่างน้อย 1 อำเภอ',
            'to_user_id.required_if' => 'กรุณาเลือกคนที่จะรับเขตต่อ',
            '*' => 'ข้อมูลที่ส่งมาไม่ถูกต้อง กรุณารีเฟรชหน้าแล้วลองใหม่',
        ]);
        if ($validator->fails()) {
            return $back->with('error', $validator->errors()->first());
        }

        $data = $validator->validated();
        $fromId = (int) $data['from_user_id'];
        $to = null;
        if ($data['mode'] === 'transfer') {
            $to = User::query()->whereKey((int) $data['to_user_id'])->whereNull('blocked_at')->first();
            if (! $to) {
                return $back->with('error', 'ไม่พบคนที่จะรับเขต หรือบัญชีถูกระงับอยู่');
            }
        }

        try {
            $moved = DB::transaction(function () use ($request, $zones, $fromId, $to, $data) {
                $moved = $zones->reassign($fromId, $data['codes'], $to);
                if ($moved !== []) {
                    $this->audit->recordZoneTransfer($request->user(), $fromId, $to, $moved, $request->ip());
                }

                return $moved;
            }, TransactionGuard::ATTEMPTS);
        } catch (\InvalidArgumentException $e) {
            // ข้อความไทยจาก ZoneMapService::reassign (คนเดิมได้รับอนุมัติแล้ว / คนรับยังไม่ได้รับอนุมัติ)
            return $back->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('GpSplitSettings: zone reassign failed', ['admin_id' => $request->user()?->id, 'from_user_id' => $fromId, 'error' => $e->getMessage()]);

            return $back->with('error', 'ย้ายเขตไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        if ($moved === []) {
            return $back->with('info', 'ไม่มีอะไรต้องทำ — เขตที่เลือกไม่ได้อยู่กับคนนี้แล้ว');
        }

        $left = count(array_unique($data['codes'])) - count($moved);

        return $back->with('success', ($to
            ? 'ย้าย '.count($moved).' อำเภอให้ '.$to->name.' แล้ว'
            : 'ปล่อย '.count($moved).' อำเภอแล้ว')
            .($left > 0 ? " (อีก {$left} อำเภอไม่ได้อยู่กับคนนี้แล้ว)" : ''));
    }

    /**
     * กองคีย์แมนรายอำเภอ — ออเดอร์ในเขตมาก ผู้ดูแลเขตได้มาก ไม่หารจำนวนคน (?month=YYYY-MM)
     */
    public function zoneTotals(Request $request, KeymanZoneReport $report)
    {
        $month = KeymanZoneReport::month($request->query('month'));
        $data = $report->forMonth($month);

        return view('admin.pricing.gp-split-zone-totals', [
            'report' => $data,
            'month' => $month->format('Y-m'),
            'months' => KeymanZoneReport::months(),
            'percent' => $percent = (float) $this->service->config()['keymen_percent'],
            'feePercent' => GpSplitService::riderFeePercent($percent),
            'people' => User::withTrashed()->whereIn('id', array_filter(array_column($data['rows'], 'user_id')))->get(['id', 'name', 'deleted_at'])->keyBy('id'),
            'pageTitle' => 'กองคีย์แมนรายอำเภอ',
        ]);
    }

    /**
     * ประวัติส่วนแบ่ง GP ทั้งหมด (admin.pricing.gp-split.payouts) — กรอง + แบ่งหน้า + ส่งออก CSV (?export=csv)
     *
     * รวมออเดอร์ร้านค้า ออเดอร์อาหาร ค่าเที่ยวไรเดอร์ และค่าหิ้ว (GpPayoutLedger)
     * ตัวกรอง: source (GpPayoutLedger::sourceLabels) · order (ไอดีหรือเลขออเดอร์) · user (ไอดี/ชื่อ/อีเมล/เบอร์) · role · status · from / to (วันที่สร้าง Y-m-d)
     */
    public function payouts(Request $request)
    {
        $filters = $this->payoutFilters($request);

        if ($request->query('export') === 'csv') {
            return $this->payoutsCsv($filters);
        }

        $query = $this->payoutQuery($filters);
        $sum = (clone $query)->where('status', '!=', GpSplitPayout::STATUS_REVERSED)->sum('amount');

        return view('admin.pricing.gp-split-payouts', [
            'filters' => $filters,
            'payouts' => self::newestFirst($query)
                ->with(['order:id,order_number', 'foodOrder:id,order_number', 'user' => fn ($q) => $q->withTrashed()->select('id', 'name', 'email')])
                ->paginate(50)
                ->withQueryString(),
            'sum' => round((float) $sum, 2),
            'roleLabels' => self::roleLabels(),
            'statusLabels' => self::statusLabels(),
            'sourceLabels' => GpPayoutLedger::sourceLabels(),
            'pageTitle' => 'ประวัติส่วนแบ่ง GP',
        ]);
    }

    /**
     * ใหม่สุดก่อน — id ซ้ำข้ามแหล่งได้ (สองตาราง) จึงเรียงตามเวลาก่อน แล้วค่อยแหล่ง + id ให้ลำดับคงที่ตอนแบ่งหน้า
     */
    private static function newestFirst(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->orderByDesc('created_at')->orderBy('source')->orderByDesc('id');
    }

    /**
     * ชื่อบทบาทภาษาไทย (ตัวกรอง/CSV)
     *
     * @return array<string, string>
     */
    public static function roleLabels(): array
    {
        return [
            GpSplitPayout::ROLE_PLATFORM => 'แพลตฟอร์ม',
            GpSplitPayout::ROLE_CEO => 'CEO',
            GpSplitPayout::ROLE_KEYMAN => 'คีย์แมน / ผู้จัดการเขต',
            GpSplitPayout::ROLE_MANAGEMENT => 'ค่าบริหารสายงาน',
            GpSplitPayout::ROLE_CENTRAL => 'กระเป๋ากลาง',
        ];
    }

    /**
     * ชื่อสถานะภาษาไทย
     *
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            GpSplitPayout::STATUS_PAID => 'โอนแล้ว',
            GpSplitPayout::STATUS_RETAINED => 'แพลตฟอร์มเก็บ',
            GpSplitPayout::STATUS_CENTRAL => 'กระเป๋ากลาง',
            GpSplitPayout::STATUS_REVERSED => 'ดึงคืนแล้ว',
        ];
    }

    /**
     * อ่านตัวกรองจาก query string (รับเฉพาะสตริง · ค่าผิดรูป = ไม่กรอง)
     *
     * @return array{source: string, order: string, user: string, role: string, status: string, from: string, to: string}
     */
    private function payoutFilters(Request $request): array
    {
        $str = fn (string $key, int $max = 100): string => is_string($v = $request->query($key)) ? mb_substr(trim($v), 0, $max) : '';
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d = $str($key, 10)) && strtotime($d) !== false ? $d : '';

        $role = $str('role', 20);
        $status = $str('status', 20);
        $source = $str('source', 10);

        return [
            'source' => array_key_exists($source, GpPayoutLedger::sourceLabels()) ? $source : '',
            'order' => $str('order', 64),
            'user' => $str('user'),
            'role' => array_key_exists($role, self::roleLabels()) ? $role : '',
            'status' => array_key_exists($status, self::statusLabels()) ? $status : '',
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    /**
     * query ของประวัติส่วนแบ่งตามตัวกรอง (ทุกแหล่ง หรือแหล่งเดียวเมื่อเลือก source / ส่ง $only)
     *
     * @param  array{source: string, order: string, user: string, role: string, status: string, from: string, to: string}  $f
     */
    private function payoutQuery(array $f, ?string $only = null): \Illuminate\Database\Eloquent\Builder
    {
        return GpPayoutLedger::query(
            fn ($q, string $source) => $this->applyPayoutFilters($q, $source, $f),
            $only ?? ($f['source'] ?: null)
        );
    }

    /**
     * ใส่ตัวกรองในตารางของแต่ละแหล่งก่อนรวม
     *
     * @param  array{source: string, order: string, user: string, role: string, status: string, from: string, to: string}  $f
     */
    private function applyPayoutFilters(\Illuminate\Database\Query\Builder $query, string $source, array $f): void
    {
        if ($f['order'] !== '') {
            $order = $f['order'];
            // ค่าเที่ยว/ค่าหิ้วจำเลขออเดอร์ไว้ในแถวเลย · ไอดี = ไอดีงานไรเดอร์/ใบฝากซื้อ
            [$column, $orders] = match ($source) {
                GpPayoutLedger::SOURCE_SHOP => ['order_id', 'orders'],
                GpPayoutLedger::SOURCE_FOOD => ['fresh_market_order_id', 'fresh_market_orders'],
                default => ['source_id', null],
            };
            $query->where(function ($w) use ($order, $column, $orders) {
                $orders === null
                    ? $w->where('order_number', $order)
                    : $w->whereIn($column, DB::table($orders)->select('id')->where('order_number', $order));
                if (ctype_digit($order) && strlen($order) <= 18) {
                    $w->orWhere($column, (int) $order);
                }
            });
        }

        if ($f['user'] !== '') {
            $u = $f['user'];
            $like = '%'.addcslashes($u, '%_\\').'%';
            $query->whereIn('user_id', User::withTrashed()->select('id')->where(function ($w) use ($u, $like) {
                $w->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like);
                if (ctype_digit($u) && strlen($u) <= 18) {
                    $w->orWhere('id', (int) $u);
                }
            }));
        }

        if ($f['role'] !== '') {
            $query->where('role', $f['role']);
        }
        if ($f['status'] !== '') {
            $query->where('status', $f['status']);
        }
        if ($f['from'] !== '') {
            $query->where('created_at', '>=', $f['from'].' 00:00:00');
        }
        if ($f['to'] !== '') {
            $query->where('created_at', '<=', $f['to'].' 23:59:59');
        }
    }

    /**
     * ส่งออก CSV แบบ stream (อ่านทีละ 500 แถว ไม่โหลดทั้งตารางเข้าหน่วยความจำ)
     *
     * อ่านทีละแหล่งตามลำดับ GpPayoutLedger::sourceLabels — chunkById ใช้ id ซึ่งซ้ำข้ามตารางได้ อ่านรวมกันแล้วแถวจะหาย
     *
     * @param  array{source: string, order: string, user: string, role: string, status: string, from: string, to: string}  $filters
     */
    private function payoutsCsv(array $filters): StreamedResponse
    {
        $sources = GpPayoutLedger::sourceLabels();
        $roles = self::roleLabels();
        $statuses = self::statusLabels();
        $filename = 'gp-split-payouts-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($filters, $sources, $roles, $statuses) {
            $out = fopen('php://output', 'w');
            // BOM ให้ Excel อ่านภาษาไทยถูก
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ไอดี', 'วันที่', 'ไอดีออเดอร์', 'เลขออเดอร์', 'ส่วน', 'ชั้น', 'ไอดีผู้รับ', 'ชื่อผู้รับ', '% ', 'ยอดที่นำมาแบ่ง', 'จำนวนเงิน', 'สถานะ', 'ดึงคืนเมื่อ', 'หมายเหตุ', 'ที่มา']);

            foreach ($filters['source'] !== '' ? [$filters['source']] : array_keys($sources) as $source) {
                $this->payoutQuery($filters, $source)
                    ->with(['order:id,order_number', 'foodOrder:id,order_number', 'user' => fn ($q) => $q->withTrashed()->select('id', 'name')])
                    ->chunkById(500, function ($rows) use ($out, $sources, $roles, $statuses) {
                        foreach ($rows as $row) {
                            fputcsv($out, [
                                $row->id,
                                $row->created_at?->format('Y-m-d H:i:s'),
                                $row->order_id ?? $row->food_order_id ?? $row->fee_source_id,
                                $row->order?->order_number ?? $row->foodOrder?->order_number ?? $row->fee_order_number,
                                $roles[$row->role] ?? $row->role,
                                $row->level ?: '',
                                $row->user_id,
                                $row->user?->name,
                                (string) $row->percentage,
                                number_format((float) $row->gp_amount, 2, '.', ''),
                                number_format((float) $row->amount, 2, '.', ''),
                                $statuses[$row->status] ?? $row->status,
                                $row->reversed_at?->format('Y-m-d H:i:s'),
                                $row->note,
                                $sources[$row->source] ?? $row->source,
                            ]);
                        }
                    });
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * ค้นหาผู้ใช้สำหรับตัวเลือก CEO / ฝ่ายบริหาร (AJAX · admin.pricing.gp-split.users)
     *
     * GET /admin/pricing/gp-split/users?q=คำค้น
     * ค้นจาก ชื่อ / อีเมล / เบอร์โทร (LIKE), ไอดีผู้ใช้ (ตรงตัว), รหัสสมาชิก mlm_members.member_code (LIKE)
     * และรหัสแนะนำเก่า users.referral_code (ตรงตัว) · คำค้นสั้นกว่า 2 ตัวอักษร → รายการว่าง
     *
     * @return JsonResponse {success: true, data: [{id, name, email, phone, member_code, member_type, blocked}]}
     *                      สูงสุด 10 คน ไอดีตรงตัว/อีเมล/เบอร์/รหัสแนะนำตรงตัวขึ้นก่อน · ไม่คืนรหัสผ่าน/โทเคน
     */
    public function searchUsers(Request $request): JsonResponse
    {
        // q ต้องเป็นสตริงเท่านั้น (กัน ?q[]=x ทำให้ 500)
        $raw = $request->query('q');
        $q = is_string($raw) ? trim($raw) : '';
        if (mb_strlen($q) < 2) {
            return response()->json(['success' => true, 'data' => []]);
        }
        $q = mb_substr($q, 0, 100);

        // escape ตัวพิเศษของ LIKE เพื่อให้ % _ \ ที่แอดมินพิมพ์เป็นตัวอักษรธรรมดา
        $like = '%'.addcslashes($q, '%_\\').'%';
        $exactId = ctype_digit($q) && strlen($q) <= 18 ? (int) $q : 0;
        // เบอร์ที่พิมพ์มีขีด/เว้นวรรค (081-234-5678) → ค้นแบบตัวเลขล้วนด้วย
        $digits = preg_replace('/\D+/', '', $q) ?? '';
        $phoneDigits = strlen($digits) >= 3 && $digits !== $q ? '%'.$digits.'%' : null;

        $users = User::query()
            ->where(function ($w) use ($q, $like, $exactId, $phoneDigits) {
                $w->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('referral_code', $q)
                    ->orWhereIn('id', MlmMember::query()->select('user_id')->where('member_code', 'like', $like));
                if ($exactId > 0) {
                    $w->orWhere('id', $exactId);
                }
                if ($phoneDigits !== null) {
                    $w->orWhere('phone', 'like', $phoneDigits);
                }
            })
            // ตรงตัวขึ้นก่อน (ไอดี → อีเมล/เบอร์/รหัสแนะนำ) กันคนที่ตั้งใจหาโดนตัดทิ้งเพราะเกิน 10 แถว
            ->orderByRaw('CASE WHEN id = ? THEN 0 WHEN email = ? OR phone = ? OR referral_code = ? THEN 1 ELSE 2 END', [$exactId, $q, $q, $q])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::SEARCH_LIMIT)
            ->get(self::PICKER_COLUMNS);

        return response()->json([
            'success' => true,
            'data' => array_values($this->pickerRows($users)),
        ]);
    }

    /**
     * แปลงผู้ใช้เป็นแถวของตัวเลือก [id => {id, name, email, phone, member_code, member_type, blocked}]
     * (เรียงตามลำดับที่ส่งเข้ามา) · รหัสสมาชิกใช้แถว mlm_members ล่าสุดของคนนั้น เหมือน User::mlmMember()
     *
     * @param  Collection<int, User>  $users  ผู้ใช้ที่ดึงด้วย PICKER_COLUMNS
     * @return array<int, array<string, mixed>>
     */
    private function pickerRows(Collection $users): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        $members = MlmMember::query()
            ->whereIn('user_id', $users->pluck('id')->all())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'user_id', 'member_code', 'member_type'])
            ->unique('user_id')
            ->keyBy('user_id');

        $ids = $users->pluck('id')->map(fn ($id) => (int) $id)->all();
        // สิ่งที่แต่ละคนได้อยู่ตอนนี้: จำนวนอำเภอที่จอง · ลงทะเบียนผู้จัดการเขตแล้วหรือยัง · หนังสือแต่งตั้ง · ยอด GP ที่ได้รับแล้ว
        $claims = ZoneClaim::query()->whereIn('user_id', $ids)->select('user_id', DB::raw('COUNT(*) as n'))->groupBy('user_id')->pluck('n', 'user_id');
        $profiles = ZoneManagerProfile::query()->whereIn('user_id', $ids)->pluck('user_id')->map(fn ($id) => (int) $id)->flip();
        $letters = ZoneManagerAppointment::query()->whereIn('user_id', $ids)
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ZoneManagerAppointment::STATUS_ACTIVE])
            ->orderByDesc('id')
            ->get(['user_id', 'appointment_no', 'status'])
            ->unique('user_id')
            ->keyBy('user_id');
        $paid = GpPayoutLedger::query(fn ($q) => $q->whereIn('user_id', $ids)
            ->where('status', '!=', GpSplitPayout::STATUS_REVERSED))
            ->select('user_id', DB::raw('SUM(amount) as total'))
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $checks = ZoneManagerQualification::enabled() ? $this->qualification->evaluate($ids) : [];

        $rows = [];
        foreach ($users as $user) {
            $member = $members->get($user->id);
            $type = $member?->member_type;
            $letter = $letters->get($user->id);

            $rows[(int) $user->id] = [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'member_code' => $member?->member_code,
                'member_type' => in_array($type, MlmMember::TYPES, true) ? $type : null,
                'blocked' => $user->isSuspended(),
                // รูปจริงเท่านั้น (ไม่มีรูป = null → หน้าเว็บแสดงอักษรแรกของชื่อแทน ไม่เรียกรูปจากเว็บนอก)
                'avatar' => ($user->profile_picture || $user->line_picture_url) ? $user->profile_picture_url : null,
                'zone_claims' => (int) ($claims[$user->id] ?? 0),
                'zone_profile' => $profiles->has((int) $user->id),
                'appointment' => $letter ? ['no' => $letter->appointment_no, 'active' => $letter->status === ZoneManagerAppointment::STATUS_ACTIVE] : null,
                'paid_total' => round((float) ($paid[$user->id] ?? 0), 2),
                // ขาดคุณสมบัติผู้จัดการเขตข้อไหน (ว่าง = ครบ · null = ไม่ได้เปิดใช้เกณฑ์)
                'zone_missing' => $checks[(int) $user->id]['missing'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * แถวของไอดีที่หาผู้ใช้ไม่เจอ (ถูกลบ/พิมพ์ผิดในค่าเก่า)
     *
     * @return array<string, mixed>
     */
    private function missingRow(int $id): array
    {
        return [
            'id' => $id,
            'name' => null,
            'email' => null,
            'phone' => null,
            'member_code' => null,
            'member_type' => null,
            'blocked' => false,
            'found' => false,
            'avatar' => null,
            'zone_claims' => 0,
            'zone_profile' => false,
            'appointment' => null,
            'paid_total' => 0.0,
            'zone_missing' => null,
        ];
    }

    /**
     * บันทึกค่าตั้ง
     */
    public function update(Request $request): RedirectResponse
    {
        // ล้างตารางชั้นได้เฉพาะเมื่อติ๊ก "ล้างตาราง" ชัดเจน (clear_levels=1) — กันฟอร์มที่ JS พังส่งมาไม่มีช่องชั้น
        //    แล้วเงินค่าบริหารสายงานทั้งก้อนเข้ากระเป๋ากลางเงียบๆ
        $clearLevels = $request->boolean('clear_levels');

        $validator = Validator::make($request->all(), [
            'enabled' => ['nullable', 'boolean'],
            'platform_percent' => ['required', 'numeric', 'between:0,100'],
            'ceo_percent' => ['required', 'numeric', 'between:0,100'],
            'keymen_percent' => ['required', 'numeric', 'between:0,100'],
            'management_percent' => ['required', 'numeric', 'between:0,100'],
            // ผู้ใช้ที่ถูกลบรับเงินไม่ได้ (ตอนแบ่งใช้ User::find → ส่วน CEO ตกกระเป๋ากลางเงียบๆ) — กติกาเดียวกับคีย์แมนด้านล่าง
            'ceo_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'keymen_user_ids' => ['nullable', 'string', 'max:2000'],
            'zone_manager_user_ids' => ['nullable', 'string', 'max:2000'],
            'zone_open_to_all' => ['nullable', 'boolean'],
            'clear_levels' => ['nullable', 'boolean'],
            'levels' => $clearLevels
                ? ['nullable', 'array', 'max:'.GpSplitService::MAX_LEVELS]
                : ['required', 'array', 'min:1', 'max:'.GpSplitService::MAX_LEVELS],
            'levels.*' => ['nullable', 'numeric', 'between:0,100'],
            'management_root_code' => ['nullable', 'string', 'max:64'],
        ], [
            '*.required' => 'กรุณากรอก % ให้ครบทุกส่วน',
            '*.numeric' => 'ต้องเป็นตัวเลข',
            '*.between' => '% ต้องอยู่ระหว่าง 0 ถึง 100',
            'ceo_user_id.exists' => 'ไม่พบผู้ใช้ไอดีนี้ (CEO)',
            'ceo_user_id.integer' => 'ไอดี CEO ต้องเป็นตัวเลข',
            'levels.max' => 'ผังบริหารสายงานตั้งได้ไม่เกิน '.GpSplitService::MAX_LEVELS.' ชั้น',
            'levels.required' => 'ไม่พบตาราง % ต่อชั้นของผังบริหารสายงานในฟอร์ม — รีเฟรชหน้าแล้วลองใหม่ (ถ้าต้องการล้างตาราง ให้ติ๊ก "ล้างตารางชั้น")',
            'levels.min' => 'ไม่พบตาราง % ต่อชั้นของผังบริหารสายงานในฟอร์ม — รีเฟรชหน้าแล้วลองใหม่ (ถ้าต้องการล้างตาราง ให้ติ๊ก "ล้างตารางชั้น")',
            'levels.array' => 'ตาราง % ต่อชั้นไม่ถูกต้อง',
            'levels.*.between' => '% ต่อชั้นต้องอยู่ระหว่าง 0 ถึง 100',
            'management_root_code.max' => 'รหัสสมาชิกรากกลางยาวเกินไป',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // CEO ที่ถูกระงับบัญชี (blocked_at) รับเงินไม่ได้ — ตอนแบ่งส่วนนี้จะเข้ากระเป๋ากลาง จึงไม่ให้ตั้ง
        if ($request->filled('ceo_user_id') && User::whereKey((int) $request->input('ceo_user_id'))->whereNotNull('blocked_at')->exists()) {
            return back()->withErrors(['ceo_user_id' => 'ผู้ใช้ไอดี '.(int) $request->input('ceo_user_id').' ถูกระงับบัญชี ตั้งเป็น CEO ไม่ได้'])->withInput();
        }

        $keymen = GpSplitService::normalizeUserIds((string) $request->input('keymen_user_ids', ''));
        $found = $keymen === [] ? collect() : User::whereIn('id', $keymen)->get(['id', 'blocked_at']);
        $missing = array_values(array_diff($keymen, $found->pluck('id')->map(fn ($id) => (int) $id)->all()));
        if ($missing !== []) {
            return back()->withErrors(['keymen_user_ids' => 'ไม่พบผู้ใช้ไอดี '.implode(', ', $missing)])->withInput();
        }
        $blockedKeymen = $found->filter(fn (User $u) => $u->blocked_at !== null)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        if ($blockedKeymen !== []) {
            return back()->withErrors(['keymen_user_ids' => 'ผู้ใช้ไอดี '.implode(', ', $blockedKeymen).' ถูกระงับบัญชี ตั้งเป็นคีย์แมนไม่ได้ — กด × เอาออกก่อนบันทึก'])->withInput();
        }

        // ผู้จัดการเขต (ข้อ 5, 2026-12-19): ไม่พบ = ไม่ให้บันทึก · ถูกระงับบัญชี = ไม่ให้ตั้ง (กติกาเดียวกับคีย์แมน)
        $zoneManagers = GpSplitService::normalizeUserIds((string) $request->input('zone_manager_user_ids', ''));
        $zoneFound = $zoneManagers === [] ? collect() : User::whereIn('id', $zoneManagers)->get(['id', 'blocked_at']);
        $zoneMissing = array_values(array_diff($zoneManagers, $zoneFound->pluck('id')->map(fn ($id) => (int) $id)->all()));
        if ($zoneMissing !== []) {
            return back()->withErrors(['zone_manager_user_ids' => 'ไม่พบผู้ใช้ไอดี '.implode(', ', $zoneMissing).' (ผู้จัดการเขต)'])->withInput();
        }
        $zoneBlocked = $zoneFound->filter(fn (User $u) => $u->blocked_at !== null)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        if ($zoneBlocked !== []) {
            return back()->withErrors(['zone_manager_user_ids' => 'ผู้ใช้ไอดี '.implode(', ', $zoneBlocked).' ถูกระงับบัญชี ตั้งเป็นผู้จัดการเขตไม่ได้ — กด × เอาออกก่อนบันทึก'])->withInput();
        }

        // ✅ (2026-12-30) คนที่เพิ่มใหม่ต้องผ่านเกณฑ์คุณสมบัติ · คนที่อยู่ในรายชื่ออยู่แล้วไม่ตรวจซ้ำ
        $added = array_values(array_diff($zoneManagers, ZoneMapService::configuredManagerIds()));
        if ($added !== [] && ZoneManagerQualification::enabled()) {
            $failed = array_filter($this->qualification->evaluate($added), fn (array $c) => ! $c['passed']);
            if ($failed !== []) {
                $text = implode(' / ', array_map(fn (int $id, array $c) => 'ไอดี '.$id.' — '.implode(' · ', $c['missing']), array_keys($failed), $failed));

                return back()->withErrors(['zone_manager_user_ids' => 'คุณสมบัติผู้จัดการเขตยังไม่ครบ: '.$text])->withInput();
            }
        }

        // ตารางชั้น: ตัดชั้นท้ายที่เป็น 0/ว่างออก (ชั้นกลางที่เป็น 0 = ข้ามชั้นนั้น เงินเข้ากระเป๋ากลาง)
        $levels = [];
        if (! $clearLevels) {
            foreach (array_values((array) $request->input('levels', [])) as $i => $pct) {
                $levels[] = ['level' => $i + 1, 'percentage' => is_numeric($pct) ? round((float) $pct, 4) : 0.0];
            }
            while ($levels !== [] && end($levels)['percentage'] <= 0) {
                array_pop($levels);
            }
            // ทุกชั้นเป็น 0 = ล้างตารางโดยไม่ตั้งใจ → ต้องติ๊กล้างตารางเอง
            if ($levels === []) {
                return back()->withErrors(['levels' => 'ผังบริหารสายงานต้องมีอย่างน้อย 1 ชั้นที่มากกว่า 0 (ถ้าต้องการให้ค่าบริหารสายงานทั้งก้อนเข้ากระเป๋ากลาง ให้ติ๊ก "ล้างตารางชั้น")'])->withInput();
            }
        }

        // รากกลางผังผู้บริหาร: รหัสสมาชิก (member_code / รหัสเก่า) · ว่าง = ไม่ตั้ง (หาไม่เจอ = บนสุดของผัง)
        $rootCode = trim((string) $request->input('management_root_code', ''));
        $rootMember = null;
        if ($rootCode !== '') {
            $rootMember = $this->tree->memberFromCode($rootCode);
            if (! $rootMember) {
                return back()->withErrors(['management_root_code' => 'ไม่พบสมาชิกรหัส '.$rootCode])->withInput();
            }
            if ($rootMember->status === 'suspended') {
                return back()->withErrors(['management_root_code' => 'สมาชิกรหัสนี้ถูกระงับ ตั้งเป็นรากกลางไม่ได้'])->withInput();
            }
        }

        $new = [
            'enabled' => $request->boolean('enabled'),
            'platform_percent' => round((float) $request->input('platform_percent'), 4),
            'ceo_percent' => round((float) $request->input('ceo_percent'), 4),
            'ceo_user_id' => $request->filled('ceo_user_id') ? (int) $request->input('ceo_user_id') : null,
            'keymen_percent' => round((float) $request->input('keymen_percent'), 4),
            'keymen_user_ids' => $keymen,
            'management_percent' => round((float) $request->input('management_percent'), 4),
            'management_levels' => GpSplitService::normalizeLevels($levels),
        ];

        $errors = GpSplitService::validateConfig($new);
        if ($errors !== []) {
            return back()->withErrors(['split' => $errors[0]])->withInput();
        }

        $current = $this->service->config();
        $current['management_root_member_id'] = $this->tree->rootMemberId();
        $new['management_root_member_id'] = $rootMember ? (int) $rootMember->id : null;
        $current['zone_manager_user_ids'] = ZoneMapService::configuredManagerIds();
        // ฟอร์มเก่าที่ไม่มีช่องผู้จัดการเขต → คงรายชื่อเดิม (ไม่ล้างทิ้ง)
        $new['zone_manager_user_ids'] = $request->has('zone_manager_user_ids') ? $zoneManagers : $current['zone_manager_user_ids'];
        // เปิดให้ทุกคนจองเขต (2026-12-19) — ฟอร์มเก่าที่ไม่มีช่องนี้ → คงค่าเดิม
        $current['zone_open_to_all'] = ZoneMapService::configuredOpenToAll();
        $new['zone_open_to_all'] = $request->has('zone_open_to_all') ? $request->boolean('zone_open_to_all') : $current['zone_open_to_all'];
        $specs = [
            'enabled' => [GpSplitService::KEY_ENABLED, 'boolean', 'เปิดการแบ่งค่า GP'],
            'platform_percent' => [GpSplitService::KEY_PLATFORM_PERCENT, 'float', 'ส่วนแบ่ง GP/ค่าเที่ยว แพลตฟอร์ม'],
            'ceo_percent' => [GpSplitService::KEY_CEO_PERCENT, 'float', 'ส่วนแบ่ง GP/ค่าเที่ยว CEO'],
            'ceo_user_id' => [GpSplitService::KEY_CEO_USER_ID, 'integer', 'ไอดี CEO'],
            'keymen_percent' => [GpSplitService::KEY_KEYMEN_PERCENT, 'float', 'ส่วนแบ่ง GP/ค่าเที่ยว คีย์แมน/ผู้จัดการเขต'],
            'keymen_user_ids' => [GpSplitService::KEY_KEYMEN_USER_IDS, 'json', 'ไอดีคีย์แมน GP'],
            'management_percent' => [GpSplitService::KEY_MANAGEMENT_PERCENT, 'float', 'ส่วนแบ่ง GP/ค่าเที่ยว ค่าบริหารสายงาน'],
            'management_levels' => [GpSplitService::KEY_MANAGEMENT_LEVELS, 'json', '% ต่อชั้นผังบริหารสายงาน'],
            'management_root_member_id' => [ManagementTreeService::KEY_ROOT_MEMBER_ID, 'integer', 'รากกลางผังผู้บริหาร'],
            'zone_manager_user_ids' => [ZoneMapService::KEY_MANAGER_USER_IDS, 'json', 'ไอดีผู้จัดการเขต', 'zone_map'],
            'zone_open_to_all' => [ZoneMapService::KEY_OPEN_TO_ALL, 'boolean', 'เปิดให้ทุกคนจองเขต', 'zone_map'],
        ];

        $changed = 0;
        try {
            DB::transaction(function () use ($specs, $new, $current, $request, $rootMember, &$changed) {
                // รากกลางต้องเป็นนักธุรกิจ — ยังเป็นผู้บริโภค → ตั้งเป็นนักธุรกิจบนสุดของผัง (ไม่มีแม่) ให้เลย
                if ($rootMember && ! $rootMember->isBusiness()) {
                    $this->tree->setType($rootMember, MlmMember::TYPE_BUSINESS, null, true);
                }

                foreach ($specs as $field => $spec) {
                    [$key, $type, $label] = $spec;
                    $group = $spec[3] ?? 'gp_split';
                    if ($new[$field] == $current[$field]) {
                        continue;
                    }

                    $stored = match ($type) {
                        'boolean' => $new[$field] ? '1' : '0',
                        'json' => json_encode($new[$field]),
                        'integer' => $new[$field] === null ? '' : (string) $new[$field],
                        default => (string) $new[$field],
                    };
                    $setting = Setting::set($key, $stored, $type === 'integer' ? 'string' : $type, $group);
                    $this->audit->record(
                        $request->user(),
                        $setting,
                        is_array($current[$field]) ? json_encode($current[$field]) : $current[$field],
                        is_array($new[$field]) ? json_encode($new[$field]) : $new[$field],
                        $label,
                        $request->ip()
                    );
                    $changed++;
                }

                // เวลาดูแลเขตเริ่มนับจากวันที่ได้รับอนุมัติ ไม่ใช่วันที่จอง
                app(ZoneMapService::class)->approvalChanged(
                    array_merge($current['keymen_user_ids'], $current['zone_manager_user_ids']),
                    array_merge($new['keymen_user_ids'], $new['zone_manager_user_ids']),
                );
            });
        } catch (\Throwable $e) {
            Log::error('GpSplitSettings: save failed', ['admin_id' => $request->user()?->id, 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'บันทึกค่าตั้งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return redirect()->route('admin.pricing.gp-split')
            ->with('success', $changed === 0 ? 'ไม่มีค่าที่เปลี่ยนแปลง' : "บันทึกการแบ่งค่า GP แล้ว ({$changed} รายการ)");
    }
}
