<?php

namespace App\Services;

use App\Models\GpSplitPayout;
use App\Models\MlmCommission;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPvTransaction;
use App\Models\PlatformWallet;
use App\Models\User;
use App\Models\Wallet;
use App\Models\ZoneClaim;
use App\Services\Pricing\PricingEngine;
use App\Support\BoardVisibility;
use App\Support\GpPayoutLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ภาพรวมระบบสายงานสำหรับแดชบอร์ดแอดมิน (admin.mlm.reports.dashboard) — อ่านอย่างเดียว ไม่แตะสูตรเงิน
 *
 * โครงสร้างตามที่เจ้าของสั่ง 2026-12-17 (สองผังแยกขาดกัน):
 *  1. ผังผู้บริโภค (PV) — สมาชิกทุกคน · คอมจากคะแนน PV ชั้น 1–5 ตาม unilevel_sponsor_id · เงินอยู่ตาราง mlm_commissions
 *  2. ผังผู้บริหาร (GP) — เฉพาะนักธุรกิจ (member_type = business) · ค่าบริหารสายงาน 20 ชั้นจากค่า GP · ตาราง gp_split_payouts
 *  CEO / คีย์แมน = ตำแหน่งที่แอดมินแต่งตั้งในหน้าแบ่งค่า GP (ค่าตั้ง gp_split.*) — ไม่อยู่ในผังไหน
 *
 * ทุกตัวเลขเป็น aggregate query (ไม่วนทีละคน) — สมาชิกหลักหมื่นยังเปิดหน้าได้เร็ว
 */
class MlmAdminOverviewService
{
    /** สถานะคอม PV ที่ไม่นับเป็นรายได้ (ชุดเดียวกับ ConsumerTreeReadService) */
    private const VOID_STATUSES = ['rejected', 'cancelled', 'clawback', MlmCommission::STATUS_POOLED];

    /** จำนวนนักธุรกิจต่อหน้าในตัวดูผังผู้บริหาร */
    public const TREE_PAGE_SIZE = 50;

    /** ผลค้นหาในผังผู้บริหารสูงสุดกี่คน */
    public const SEARCH_LIMIT = 20;

    /** breadcrumb ไล่สายบนได้ลึกสุดกี่แถว (กันข้อมูลเสียทำ query ไม่จบ) */
    private const PATH_WALK_LIMIT = 500;

    /** ชื่อประเภทคอม PV ที่ระบบเขียนจริง → ข้อความไทยบนแดชบอร์ด */
    public const COMMISSION_TYPE_LABELS = [
        'unilevel' => 'คอม PV รายชั้น',
        'unilevel_direct' => 'คอม PV ชั้นตรง',
        'unilevel_indirect' => 'คอม PV ชั้นลึก',
        'unilevel_rollup' => 'คอม PV โรลอัพ',
        'direct_referral' => 'โบนัสแนะนำตรง',
        'referral_bonus' => 'โบนัสแนะนำ',
        'sponsor_bonus' => 'โบนัสผู้แนะนำ',
        'rank_bonus' => 'โบนัสยศ',
        'leadership_bonus' => 'โบนัสผู้นำ',
        'matching_bonus' => 'โบนัสแมตชิ่ง',
        'pool_bonus' => 'โบนัสกองกลาง (Pool)',
        'binary' => 'Binary',
        'binary_pair' => 'Binary (จับคู่)',
        'binary_matching' => 'Binary (แมตชิ่ง)',
    ];

    public function __construct(
        private readonly GpSplitService $gp,
        private readonly ManagementTreeService $tree,
        private readonly ConsumerTreeReadService $consumer,
        private readonly PricingEngine $pricing,
    ) {}

    /**
     * ข้อมูลทั้งหน้าแดชบอร์ด
     *
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $config = $this->gp->config();
        $tiers = $this->tiers();
        $appointees = $this->appointees($config);
        $gp = $this->gpSummary($config);
        $management = $this->managementTree($config);

        return [
            'monthStart' => Carbon::now()->startOfMonth(),
            'config' => $config,
            'tiers' => $tiers,
            'appointees' => $appointees,
            'gp' => $gp,
            'consumer' => $this->consumerTree(),
            'management' => $management,
            'checklist' => $this->checklist($config, $tiers, $appointees, $gp, $management),
            'maxLevels' => GpSplitService::MAX_LEVELS,
        ];
    }

    // =====================================================================
    // ระดับสมาชิก (ผู้บริโภค → นักธุรกิจ) + สถานะ
    // =====================================================================

    /**
     * @return array{total: int, consumer: int, business: int, business_new_month: int, new_today: int, new_month: int, status: array<string, int>}
     */
    public function tiers(): array
    {
        $monthStart = Carbon::now()->startOfMonth();

        // แถวเก่าที่ member_type ว่าง = ผู้บริโภค (เหมือน MlmMember::isBusiness)
        $business = MlmMember::query()->where('member_type', MlmMember::TYPE_BUSINESS)->count();
        $total = MlmMember::query()->count();

        $status = MlmMember::query()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status')
            ->map(fn ($c) => (int) $c)
            ->all();

        return [
            'total' => $total,
            'consumer' => $total - $business,
            'business' => $business,
            'business_new_month' => MlmMember::query()
                ->where('member_type', MlmMember::TYPE_BUSINESS)
                ->where('business_since', '>=', $monthStart)
                ->count(),
            'new_today' => MlmMember::query()->where('created_at', '>=', Carbon::today())->count(),
            'new_month' => MlmMember::query()->where('created_at', '>=', $monthStart)->count(),
            'status' => [
                'active' => $status['active'] ?? 0,
                'inactive' => $status['inactive'] ?? 0,
                'suspended' => $status['suspended'] ?? 0,
            ],
        ];
    }

    // =====================================================================
    // CEO / คีย์แมน (แอดมินแต่งตั้ง — ไม่อยู่ในผัง)
    // =====================================================================

    /**
     * @param  array<string, mixed>  $config  GpSplitService::config()
     * @return array{ceo: ?array, keymen: array<int, array>, ceo_percent: float, keymen_percent: float, keymen_areas: int}
     */
    public function appointees(array $config): array
    {
        $ceoId = $config['ceo_user_id'];
        // กองคีย์แมนจ่ายให้ทั้งคีย์แมน GP และผู้จัดการเขตที่อนุมัติแล้ว ตามเขตของร้าน (2026-12-23 — OrderZoneService)
        $keymenIds = app(ZoneMapService::class)->approvedIds($config['keymen_user_ids']);
        $ids = array_values(array_unique(array_filter(array_merge([$ceoId], $keymenIds))));

        $users = $ids === [] ? collect() : User::withTrashed()
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'email', 'deleted_at', 'blocked_at'])
            ->keyBy('id');

        $codes = $ids === [] ? collect() : MlmMember::query()
            ->whereIn('user_id', $ids)
            ->pluck('member_code', 'user_id');

        // กระเป๋าที่ไม่ใช่ active = รับเงินไม่ได้ (กติกาเดียวกับ GpSplitService::canReceive ตอนแบ่งจริง)
        $walletStatus = $ids === [] ? collect() : Wallet::personal()
            ->whereIn('user_id', $ids)
            ->pluck('status', 'user_id');

        // ยอดที่ได้รับแล้ว (โอนแล้ว ไม่รวมที่ดึงคืน) แยกบทบาท + ผู้รับ
        $monthStart = Carbon::now()->startOfMonth();
        $received = [];
        if ($ids !== []) {
            // รวมออเดอร์ร้านค้า + ออเดอร์อาหาร (GpPayoutLedger) ทุกจุดในไฟล์นี้
            $rows = GpPayoutLedger::query(fn ($q) => $q
                ->whereIn('role', [GpSplitPayout::ROLE_CEO, GpSplitPayout::ROLE_KEYMAN])
                ->where('status', GpSplitPayout::STATUS_PAID)
                ->whereIn('user_id', $ids))
                ->selectRaw('role, user_id, SUM(amount) as total, SUM(CASE WHEN created_at >= ? THEN amount ELSE 0 END) as month', [$monthStart])
                ->groupBy('role', 'user_id')
                ->get();
            foreach ($rows as $r) {
                $received[$r->role.':'.$r->user_id] = ['all' => round((float) $r->total, 2), 'month' => round((float) $r->month, 2)];
            }
        }

        $person = function (int $id, string $role) use ($users, $codes, $received, $walletStatus): array {
            $u = $users->get($id);
            $missing = $u === null;
            $deleted = $u !== null && $u->trashed();
            $wallet = $walletStatus[$id] ?? null;
            $frozen = ! $missing && ! $deleted && $wallet !== null && $wallet !== 'active';
            // บัญชีถูกระงับ (blocked_at) = รับเงินไม่ได้ เหมือน GpSplitService::canReceive
            $blocked = ! $missing && ! $deleted && $u->blocked_at !== null;

            return [
                'id' => $id,
                'name' => $u?->name,
                'email' => $u?->email,
                'member_code' => $codes[$id] ?? null,
                'missing' => $missing,
                'deleted' => $deleted,
                'frozen' => $frozen,
                'blocked' => $blocked,
                // รับเงินได้จริงไหม + เหตุผลที่รับไม่ได้ (แสดงบนการ์ด/เช็คลิสต์)
                'usable' => ! $missing && ! $deleted && ! $frozen && ! $blocked,
                'problem' => $missing ? 'ไม่พบในระบบ' : ($deleted ? 'ถูกลบแล้ว' : ($blocked ? 'บัญชีถูกระงับ' : ($frozen ? 'กระเป๋าถูกระงับ' : null))),
                'received_all' => $received[$role.':'.$id]['all'] ?? 0.0,
                'received_month' => $received[$role.':'.$id]['month'] ?? 0.0,
            ];
        };

        return [
            'ceo' => $ceoId ? $person((int) $ceoId, GpSplitPayout::ROLE_CEO) : null,
            'keymen' => array_map(fn ($id) => $person((int) $id, GpSplitPayout::ROLE_KEYMAN), $keymenIds),
            'ceo_percent' => (float) $config['ceo_percent'],
            'keymen_percent' => (float) $config['keymen_percent'],
            // จำนวนอำเภอที่มีผู้ดูแลที่อนุมัติแล้ว
            'keymen_areas' => $keymenIds === [] ? 0 : ZoneClaim::query()->whereIn('user_id', $keymenIds)->count(),
        ];
    }

    // =====================================================================
    // การแบ่งค่า GP
    // =====================================================================

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function gpSummary(array $config): array
    {
        $monthStart = Carbon::now()->startOfMonth();

        $byRole = GpPayoutLedger::query(fn ($q) => $q->where('status', '!=', GpSplitPayout::STATUS_REVERSED))
            ->selectRaw('role, SUM(amount) as total, SUM(CASE WHEN created_at >= ? THEN amount ELSE 0 END) as month', [$monthStart])
            ->groupBy('role')
            ->get()
            ->keyBy('role');

        $role = fn (string $r) => [
            'all' => round((float) ($byRole[$r]->total ?? 0), 2),
            'month' => round((float) ($byRole[$r]->month ?? 0), 2),
        ];

        // อ่านยอดกระเป๋ากลางตรง ๆ (ไม่ใช้ GpSplitService::centralWallet() เพราะมันสร้างกระเป๋าถ้ายังไม่มี — หน้านี้อ่านอย่างเดียว)
        $central = (float) (PlatformWallet::query()->where('slug', GpSplitService::CENTRAL_WALLET_SLUG)->value('balance') ?? 0);

        $promoActive = $this->pricing->gpPromoActive();

        return [
            'enabled' => (bool) $config['enabled'],
            'errors' => GpSplitService::validateConfig($config),
            'gp_free' => $promoActive,
            'gp_free_until' => $promoActive ? $this->pricing->gpPromoEndsAt() : null,
            'orders_split' => (int) GpPayoutLedger::query()->selectRaw(GpPayoutLedger::DISTINCT_ORDER_SQL.' as n')->value('n'),
            'central_balance' => round($central, 2),
            'roles' => [
                GpSplitPayout::ROLE_PLATFORM => $role(GpSplitPayout::ROLE_PLATFORM),
                GpSplitPayout::ROLE_CEO => $role(GpSplitPayout::ROLE_CEO),
                GpSplitPayout::ROLE_KEYMAN => $role(GpSplitPayout::ROLE_KEYMAN),
                GpSplitPayout::ROLE_MANAGEMENT => $role(GpSplitPayout::ROLE_MANAGEMENT),
                GpSplitPayout::ROLE_CENTRAL => $role(GpSplitPayout::ROLE_CENTRAL),
            ],
        ];
    }

    // =====================================================================
    // ผังผู้บริโภค (PV)
    // =====================================================================

    /**
     * @return array<string, mixed>
     */
    public function consumerTree(): array
    {
        $monthStart = Carbon::now()->startOfMonth();
        $flag = fn (string $key, bool $default) => filter_var(MlmGlobalSetting::get($key, $default), FILTER_VALIDATE_BOOLEAN);

        // PV เดือนนี้ — เฉพาะรายการที่นับรักษายอด (ซื้อจริง ไม่ถูกคืนเงิน) เหมือนหน้าผังของสมาชิก
        $pvBase = fn () => MlmPvTransaction::query()
            ->where('mlm_pv_transactions.created_at', '>=', $monthStart)
            ->countsForRetention();
        $pvMonth = (float) $pvBase()->sum('pv_amount');

        $required = (float) MlmGlobalSetting::get('volume_retention_monthly_pv', 100);
        $perMember = $pvBase()
            ->selectRaw('mlm_pv_transactions.mlm_member_id as mid, SUM(pv_amount) as total')
            ->groupBy('mlm_pv_transactions.mlm_member_id');
        $buyers = (int) DB::query()->fromSub($perMember, 't')->count();
        $retained = (int) DB::query()->fromSub($perMember, 't')->where('total', '>=', $required)->count();

        // คอม PV ตามสถานะ (ไม่รวมแถวเงินกอง pooled ที่ไม่มีเจ้าของ)
        $status = MlmCommission::query()
            ->selectRaw('status, COUNT(*) as c, SUM(commission_amount) as s')
            ->groupBy('status')
            ->get()
            ->keyBy('status');
        $st = fn (string $s) => ['count' => (int) ($status[$s]->c ?? 0), 'amount' => round((float) ($status[$s]->s ?? 0), 2)];

        $paidMonth = (float) MlmCommission::query()
            ->where('status', 'paid')
            ->where('paid_at', '>=', $monthStart)
            ->sum('commission_amount');

        $byType = MlmCommission::query()
            ->whereNotIn('status', self::VOID_STATUSES)
            ->where('created_at', '>=', $monthStart)
            ->selectRaw('type, COUNT(*) as c, SUM(commission_amount) as s')
            ->groupBy('type')
            ->orderByDesc('s')
            ->get()
            ->map(fn ($r) => [
                'type' => (string) $r->type,
                'label' => self::COMMISSION_TYPE_LABELS[$r->type] ?? (string) $r->type,
                'count' => (int) $r->c,
                'amount' => round((float) $r->s, 2),
            ])
            ->all();

        // ผู้แนะนำที่มีลูกทีมตรง (ชั้น 1 ในผังผู้บริโภค) มากที่สุด
        $topCounts = BoardVisibility::excludeMembers(MlmMember::query(), 'unilevel_sponsor_id')
            ->whereNotNull('unilevel_sponsor_id')
            ->selectRaw('unilevel_sponsor_id as sid, COUNT(*) as c')
            ->groupBy('unilevel_sponsor_id')
            ->orderByDesc('c')
            ->limit(6)
            ->pluck('c', 'sid');
        $topMembers = $topCounts->isEmpty() ? collect() : MlmMember::with('user:id,name')
            ->whereIn('id', $topCounts->keys())
            ->get(['id', 'user_id', 'member_code', 'member_type', 'status'])
            ->keyBy('id');
        $top = [];
        foreach ($topCounts as $sid => $c) {
            $m = $topMembers->get($sid);
            if (! $m) {
                continue;
            }
            $top[] = [
                'id' => (int) $m->id,
                'name' => $m->user?->name ?? '-',
                'code' => $m->member_code,
                'business' => $m->isBusiness(),
                'children' => (int) $c,
            ];
        }

        return [
            'members' => MlmMember::query()->count(),
            'roots' => MlmMember::query()->whereNull('unilevel_sponsor_id')->count(),
            'pv_month' => round($pvMonth, 2),
            'buyers_month' => $buyers,
            'retained_month' => $retained,
            'retention' => [
                'enabled' => $flag('volume_retention_enabled', true),
                'required_pv' => $required,
                'grace_days' => (int) MlmGlobalSetting::get('volume_retention_grace_days', 7),
            ],
            'rates' => $this->consumer->rates(),
            'engines' => [
                'unilevel' => $flag('unilevel_enabled', true),
                'pool' => $flag('pool_bonus_enabled', false),
                'binary' => $flag('binary_enabled', false),
            ],
            'commission' => [
                'pending' => $st('pending'),
                'approved' => $st('approved'),
                'paid' => $st('paid'),
                'paid_month' => round($paidMonth, 2),
            ],
            'by_type_month' => $byType,
            'commission_month' => round(array_sum(array_column($byType, 'amount')), 2),
            'top_sponsors' => $top,
        ];
    }

    // =====================================================================
    // ผังผู้บริหาร (GP)
    // =====================================================================

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function managementTree(array $config): array
    {
        $monthStart = Carbon::now()->startOfMonth();

        // % ต่อชั้นเป็น "สัดส่วน" ของก้อนค่าบริหารสายงาน (ระบบหารด้วยผลรวม — เหมือนตอนแบ่งเงินจริง)
        $weights = collect($config['management_levels'])->keyBy('level')->map(fn ($r) => (float) $r['percentage']);
        $wSum = (float) $weights->sum();

        $managementThisMonth = fn () => GpPayoutLedger::query(fn ($q) => $q
            ->where('role', GpSplitPayout::ROLE_MANAGEMENT)
            ->where('status', GpSplitPayout::STATUS_PAID)
            ->where('created_at', '>=', $monthStart));
        $paid = $managementThisMonth()
            ->selectRaw('level, COUNT(*) as c, SUM(amount) as s')
            ->groupBy('level')
            ->get()
            ->keyBy('level');

        $levels = [];
        foreach (range(1, GpSplitService::MAX_LEVELS) as $lv) {
            $share = $wSum > 0 ? round(($weights[$lv] ?? 0) / $wSum * 100, 2) : 0.0;
            $levels[$lv] = [
                'level' => $lv,
                'share' => $share,
                // % ของ GP ทั้งออเดอร์ = สัดส่วนชั้น × ส่วนค่าบริหารสายงาน
                'gp_percent' => round($share * (float) $config['management_percent'] / 100, 2),
                'paid_month' => round((float) ($paid[$lv]->s ?? 0), 2),
                'payouts_month' => (int) ($paid[$lv]->c ?? 0),
            ];
        }

        $rootId = $this->tree->rootMemberId();
        $root = $rootId ? MlmMember::withTrashed()->with('user:id,name')->find($rootId) : null;

        $recent = MlmMember::query()
            ->where('member_type', MlmMember::TYPE_BUSINESS)
            ->with('user:id,name')
            ->orderByDesc('business_since')
            ->orderByDesc('id')
            ->limit(6)
            ->get(['id', 'user_id', 'member_code', 'status', 'business_since'])
            ->map(fn ($m) => [
                'id' => (int) $m->id,
                'name' => $m->user?->name ?? '-',
                'code' => $m->member_code,
                'status' => $m->status,
                'since' => $m->business_since,
            ])
            ->all();

        return [
            'business' => MlmMember::query()->where('member_type', MlmMember::TYPE_BUSINESS)->count(),
            'tops' => count($this->topIds()),
            'root' => $root ? [
                'id' => (int) $root->id,
                'name' => $root->user?->name ?? '-',
                'code' => $root->member_code,
                'usable' => ! $root->trashed() && $root->isBusiness(),
            ] : null,
            'levels' => $levels,
            'levels_set' => $weights->filter(fn ($w) => $w > 0)->count(),
            'paid_month' => round((float) $paid->sum('s'), 2),
            'earners_month' => (int) $managementThisMonth()
                ->distinct()
                ->count('user_id'),
            'recent' => $recent,
        ];
    }

    /**
     * นักธุรกิจบนสุดของผัง (หน้าแรกของตัวดูผัง) — แบ่งหน้า
     *
     * @return array{owner: null, path: array, page: int, last_page: int, total: int, items: array}
     */
    public function managementTops(int $page = 1): array
    {
        return $this->pageOf(null, [], $this->topIds(), $page);
    }

    /**
     * ลูกนักธุรกิจตรงของ $owner ในผังผู้บริหาร — แบ่งหน้า + สายบนของ $owner (บนสุด → แม่)
     *
     * @return array{owner: array, path: array, page: int, last_page: int, total: int, items: array}
     */
    public function managementChildren(MlmMember $owner, int $page = 1): array
    {
        $ids = $this->businessChildrenOf([(int) $owner->id])[(int) $owner->id] ?? [];

        return $this->pageOf($owner, $this->pathTo($owner), $ids, $page);
    }

    /**
     * ค้นหานักธุรกิจทั้งระบบจากชื่อ / อีเมล / เบอร์ / รหัสสมาชิก (สูงสุด SEARCH_LIMIT คน) พร้อมแม่ในผัง
     *
     * @return array<int, array<string, mixed>>
     */
    public function managementSearch(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $like = '%'.addcslashes($q, '%_\\').'%';
        $ids = MlmMember::query()
            ->leftJoin('users', 'users.id', '=', 'mlm_members.user_id')
            ->where('mlm_members.member_type', MlmMember::TYPE_BUSINESS)
            ->where(fn ($w) => $w->where('mlm_members.member_code', 'like', $like)
                ->orWhere('users.name', 'like', $like)
                ->orWhere('users.email', 'like', $like)
                ->orWhere('users.phone', 'like', $like))
            ->orderBy('mlm_members.id')
            ->limit(self::SEARCH_LIMIT)
            ->pluck('mlm_members.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $rows = $this->describeBusiness($ids);

        // แม่ในผัง (นักธุรกิจคนแรกเหนือขึ้นไป — ทะลุแถวที่ถูกลบเหมือนตอนจ่ายจริง)
        $members = MlmMember::query()->whereIn('id', $ids)->get()->keyBy('id');
        $parentIds = [];
        foreach ($ids as $id) {
            $m = $members->get($id);
            $p = $m ? ($this->tree->uplineChain($m, 1)[1] ?? null) : null;
            $parentIds[$id] = $p ? (int) $p->id : null;
        }
        // uplineChain คืนโมเดลที่โหลดแค่คอลัมน์ไล่สาย (ไม่มีรหัส/ชื่อ) → ดึงใหม่ตาม id
        $parents = MlmMember::with('user:id,name')
            ->whereIn('id', array_filter($parentIds))
            ->get(['id', 'user_id', 'member_code'])
            ->keyBy('id');

        foreach ($rows as &$row) {
            $p = $parentIds[$row['id']] ? $parents->get($parentIds[$row['id']]) : null;
            $row['parent'] = $p ? ['id' => (int) $p->id, 'name' => $p->user?->name ?? '-', 'code' => $p->member_code] : null;
        }
        unset($row);

        return $rows;
    }

    // =====================================================================
    // เช็คลิสต์ความพร้อม
    // =====================================================================

    /**
     * รายการที่แอดมินต้องตั้งให้ครบก่อนระบบแบ่งเงินทำงานเต็มที่ — state: ok | warn | bad
     *
     * @return array<int, array{state: string, title: string, detail: string, route: ?string}>
     */
    public function checklist(array $config, array $tiers, array $appointees, array $gp, array $management): array
    {
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
        $items = [];

        if ($gp['errors'] !== []) {
            $items[] = ['state' => 'bad', 'title' => 'ค่าตั้งการแบ่ง GP ไม่ถูกต้อง', 'detail' => $gp['errors'][0].' — ระบบจะยังไม่แบ่ง GP จนกว่าจะแก้', 'route' => 'admin.pricing.gp-split'];
        } elseif (! $gp['enabled']) {
            $items[] = ['state' => 'warn', 'title' => 'ปิดการแบ่งค่า GP อยู่', 'detail' => 'GP ค่าเที่ยว และค่าหิ้วจะไม่ถูกแบ่งให้ CEO · คีย์แมน · ผังผู้บริหาร', 'route' => 'admin.pricing.gp-split'];
        } else {
            $items[] = ['state' => 'ok', 'title' => 'เปิดการแบ่งค่า GP', 'detail' => 'แบ่งอัตโนมัติเมื่อออเดอร์ส่งสำเร็จ (แบ่งแล้ว '.number_format($gp['orders_split']).' รายการ รวมค่าเที่ยวและค่าหิ้ว)', 'route' => 'admin.pricing.gp-split'];
        }

        if ($gp['gp_free']) {
            $until = $gp['gp_free_until'] ? 'ถึง '.$gp['gp_free_until']->locale('th')->translatedFormat('j M Y') : 'ไม่มีวันสิ้นสุด';
            $items[] = ['state' => 'warn', 'title' => 'เปิดแคมเปญฟรีค่า GP ทุกร้านอยู่ ('.$until.')', 'detail' => 'ออเดอร์ใหม่ไม่มีค่า GP — CEO · คีย์แมน · ผังผู้บริหารได้เฉพาะส่วนจากค่าเที่ยวไรเดอร์และค่าหิ้ว', 'route' => 'admin.pricing.settings'];
        }

        $ceo = $appointees['ceo'];
        if (! $ceo) {
            $items[] = ['state' => 'warn', 'title' => 'ยังไม่ได้ตั้ง CEO', 'detail' => 'ส่วน CEO '.$pct($appointees['ceo_percent']).' ของยอดที่นำมาแบ่งเข้ากระเป๋ากลาง', 'route' => 'admin.pricing.gp-split'];
        } elseif (! $ceo['usable']) {
            $items[] = ['state' => 'bad', 'title' => 'บัญชี CEO รับเงินไม่ได้', 'detail' => 'ไอดี #'.$ceo['id'].' '.$ceo['problem'].' — ส่วน CEO เข้ากระเป๋ากลาง', 'route' => 'admin.pricing.gp-split'];
        } else {
            $items[] = ['state' => 'ok', 'title' => 'CEO: '.($ceo['name'] ?? '#'.$ceo['id']), 'detail' => 'รับ '.$pct($appointees['ceo_percent']).' ของยอดที่นำมาแบ่ง (GP ค่าเที่ยว ค่าหิ้ว)', 'route' => 'admin.pricing.gp-split'];
        }

        $keymen = $appointees['keymen'];
        $badKeymen = array_filter($keymen, fn ($k) => ! $k['usable']);
        if ($keymen === []) {
            $items[] = ['state' => 'warn', 'title' => 'ยังไม่ได้ตั้งคีย์แมน', 'detail' => 'ส่วนคีย์แมน '.$pct($appointees['keymen_percent']).' ของยอดที่นำมาแบ่งเข้ากระเป๋ากลาง', 'route' => 'admin.pricing.gp-split'];
        } elseif ($badKeymen !== []) {
            $who = implode(', ', array_map(fn ($k) => '#'.$k['id'].' '.$k['problem'], $badKeymen));
            $items[] = ['state' => 'bad', 'title' => 'มีคีย์แมนที่รับเงินไม่ได้ '.count($badKeymen).' คน', 'detail' => $who.' — ส่วนแบ่งของเขตที่คนนั้นดูแลเข้ากระเป๋ากลาง', 'route' => 'admin.pricing.gp-split'];
        } elseif ($appointees['keymen_areas'] === 0) {
            $items[] = ['state' => 'warn', 'title' => 'คีย์แมนยังไม่มีเขตที่ดูแล', 'detail' => 'ส่วนคีย์แมน '.$pct($appointees['keymen_percent']).' ของยอดที่นำมาแบ่ง จ่ายตามเขตของร้าน — ยังไม่มีใครจองเขต จึงเข้ากระเป๋ากลางทั้งหมด', 'route' => 'admin.pricing.gp-split'];
        } else {
            $items[] = ['state' => 'ok', 'title' => 'คีย์แมน '.count($keymen).' คน ดูแล '.$appointees['keymen_areas'].' อำเภอ', 'detail' => 'ได้ '.$pct($appointees['keymen_percent']).' ของยอดที่นำมาแบ่ง เฉพาะร้านและจุดรับของในเขตที่ตัวเองดูแล', 'route' => 'admin.pricing.gp-split'];
        }

        $root = $management['root'];
        if (! $root) {
            $items[] = ['state' => 'warn', 'title' => 'ยังไม่ได้ตั้งรากกลางผังผู้บริหาร', 'detail' => 'นักธุรกิจที่สายผู้แนะนำไม่มีนักธุรกิจเลยจะอยู่บนสุดของผังแยกกัน', 'route' => 'admin.pricing.gp-split'];
        } elseif (! $root['usable']) {
            $items[] = ['state' => 'bad', 'title' => 'รากกลางใช้ไม่ได้', 'detail' => 'รหัส '.$root['code'].' ไม่ใช่นักธุรกิจแล้ว หรือถูกลบ — ตั้งใหม่', 'route' => 'admin.pricing.gp-split'];
        } else {
            $items[] = ['state' => 'ok', 'title' => 'รากกลาง: '.$root['name'], 'detail' => 'รหัส '.$root['code'], 'route' => 'admin.pricing.gp-split'];
        }

        if ($tiers['business'] === 0) {
            $items[] = ['state' => 'warn', 'title' => 'ยังไม่มีนักธุรกิจในผังผู้บริหาร', 'detail' => 'ค่าบริหารสายงาน '.$pct($config['management_percent']).' ของยอดที่นำมาแบ่งเข้ากระเป๋ากลางทั้งก้อน — โปรโมตสมาชิกได้ที่หน้าสมาชิกรายคน', 'route' => 'admin.mlm.members.index'];
        } else {
            $items[] = ['state' => 'ok', 'title' => 'นักธุรกิจ '.number_format($tiers['business']).' คน', 'detail' => 'อยู่ในผังผู้บริหาร รับค่าบริหารสายงาน', 'route' => 'admin.mlm.members.index'];
        }

        return $items;
    }

    // =====================================================================
    // ภายใน — ตัวดูผังผู้บริหาร
    // =====================================================================

    /**
     * id นักธุรกิจที่อยู่บนสุดของผัง = ไล่แม่ขึ้นไปแล้วไม่เจอนักธุรกิจที่ใช้งานได้เลย
     * (ไม่มีแม่ · แม่หายไป · หรือทะลุแถวที่ถูกลบ/ไม่ใช่นักธุรกิจ กี่ชั้นก็ได้จนหมดสาย / วน / เกิน 20 แถว)
     *
     * กติกาเดียวกับ ManagementTreeService::nextBusinessViaManagement ตอนจ่ายจริง — คนที่จ่ายถือว่าไม่มีแม่
     * ต้องโผล่เป็นบนสุดในตัวดูผัง ไม่อย่างนั้นทั้งสายของเขาจะหายจากหน้าจอ
     *
     * @return array<int, int>
     */
    private function topIds(): array
    {
        // ผู้มีสิทธิ์เป็นบนสุด: แม่ไม่ใช่นักธุรกิจที่ใช้งานได้ (นักธุรกิจที่มีแม่ใช้งานได้ไม่มีทางเป็นบนสุด)
        $rows = DB::table('mlm_members as m')
            ->leftJoin('mlm_members as p', 'p.id', '=', 'm.management_sponsor_id')
            ->where('m.member_type', MlmMember::TYPE_BUSINESS)
            ->whereNull('m.deleted_at')
            ->where(function ($w) {
                $w->whereNull('m.management_sponsor_id')
                    ->orWhereNull('p.id')
                    ->orWhereNotNull('p.deleted_at')
                    ->orWhereNull('p.member_type')
                    ->orWhere('p.member_type', '!=', MlmMember::TYPE_BUSINESS);
            })
            ->orderBy('m.id')
            ->get(['m.id', 'p.id as pid', 'p.management_sponsor_id as pnext']);

        $tops = [];
        $walk = []; // id ผู้มีสิทธิ์ => id แถวถัดไปที่ต้องดู (เหนือแม่ที่ทะลุผ่าน)
        $visited = [];
        foreach ($rows as $r) {
            $id = (int) $r->id;
            if ($r->pid === null || $r->pnext === null) {
                $tops[$id] = true; // ไม่มีแม่ / แม่หายไป / แม่ทะลุผ่านแล้วหมดสาย
            } else {
                $walk[$id] = (int) $r->pnext;
                $visited[$id] = [$id => true, (int) $r->pid => true];
            }
        }

        // ไล่ขึ้นพร้อมกันทีละชั้น (1 query ต่อชั้น) — แม่ทะลุผ่านไปแล้ว 1 แถว จึงเหลือได้อีก MAX_LEVELS - 1 แถว
        for ($hop = 1; $walk !== [] && $hop < ManagementTreeService::MAX_LEVELS; $hop++) {
            $nodes = MlmMember::withTrashed()
                ->whereIn('id', array_values(array_unique($walk)))
                ->get(['id', 'member_type', 'management_sponsor_id', 'deleted_at'])
                ->keyBy('id');

            $next = [];
            foreach ($walk as $id => $nodeId) {
                $node = $nodes->get($nodeId);
                if (! $node || isset($visited[$id][$nodeId])) {
                    $tops[$id] = true; // แถวหายไป หรือสายวน → ตอนจ่ายถือว่าไม่มีแม่
                } elseif (! $node->trashed() && $node->member_type === MlmMember::TYPE_BUSINESS) {
                    // เจอนักธุรกิจใช้งานได้ → มีแม่ ไม่ใช่บนสุด
                } elseif (! $node->management_sponsor_id) {
                    $tops[$id] = true; // ทะลุผ่านจนหมดสาย
                } else {
                    $visited[$id][$nodeId] = true;
                    $next[$id] = (int) $node->management_sponsor_id;
                }
            }
            $walk = $next;
        }
        foreach (array_keys($walk) as $id) {
            $tops[$id] = true; // ทะลุเกิน 20 แถว → ตอนจ่ายหยุดไล่ = ไม่มีแม่
        }

        $ids = array_keys($tops);
        sort($ids);

        return $ids;
    }

    /**
     * ลูกนักธุรกิจตรงของแต่ละคน — ทะลุแถวที่ถูกลบ/ไม่ใช่นักธุรกิจโดยไม่นับชั้น
     * (กติกาเดียวกับ ManagementTreeService::levelIds และ nextBusinessViaManagement ตอนจ่ายจริง)
     *
     * @param  array<int, int>  $parentIds
     * @return array<int, array<int, int>> [id แม่ => [id ลูก, …]]
     */
    public function businessChildrenOf(array $parentIds): array
    {
        $out = array_fill_keys($parentIds, []);
        if ($parentIds === []) {
            return $out;
        }

        $origin = array_combine($parentIds, $parentIds); // id ที่กำลังสแกน => แม่ต้นทาง
        $seen = array_fill_keys($parentIds, true);
        $scan = $parentIds;

        for ($hop = 0; $scan !== [] && $hop < ManagementTreeService::MAX_LEVELS; $hop++) {
            $through = [];
            foreach (array_chunk($scan, 1000) as $chunk) {
                $rows = MlmMember::withTrashed()
                    ->whereIn('management_sponsor_id', $chunk)
                    ->orderBy('id')
                    ->get(['id', 'member_type', 'management_sponsor_id', 'deleted_at']);
                foreach ($rows as $row) {
                    $id = (int) $row->id;
                    $from = $origin[(int) $row->management_sponsor_id] ?? null;
                    if (isset($seen[$id]) || $from === null) {
                        continue;
                    }
                    $seen[$id] = true;
                    if (! $row->trashed() && $row->member_type === MlmMember::TYPE_BUSINESS) {
                        $out[$from][] = $id;
                    } else {
                        $origin[$id] = $from;
                        $through[] = $id;
                    }
                }
            }
            $scan = $through;
        }

        return $out;
    }

    /**
     * สายบนในผังผู้บริหารของ $m (บนสุด → แม่) — หน้าผังผู้บริหารของแอดมินใช้ทำ breadcrumb
     *
     * @return array<int, array{id: int, name: string, code: ?string}>
     */
    public function managementPath(MlmMember $m): array
    {
        return $m->isBusiness() ? $this->pathTo($m) : [];
    }

    /**
     * สายบนในผังผู้บริหารของ $m เรียงจากบนสุดลงมาถึงแม่ (ไม่รวมตัวเอง)
     *
     * @return array<int, array{id: int, name: string, code: ?string}>
     */
    private function pathTo(MlmMember $m): array
    {
        // ไม่ใช้ uplineChain เพราะตัดที่ 20 ชั้น (เพดานจ่ายเงิน) — ตัวดูผังเดินลึกได้ไม่จำกัด
        // breadcrumb จึงต้องไล่ถึงบนสุดจริง · ทะลุแถวที่ถูกลบ/ไม่ใช่นักธุรกิจด้วยกติกาเดียวกับตอนจ่าย
        $ids = [];
        $visited = [(int) $m->id => true];
        $nextId = $m->management_sponsor_id ? (int) $m->management_sponsor_id : null;
        $skipped = 0;
        for ($i = 0; $nextId && $i < self::PATH_WALK_LIMIT; $i++) {
            if (isset($visited[$nextId])) {
                break; // สายวน
            }
            $visited[$nextId] = true;
            $node = MlmMember::withTrashed()->find($nextId, ['id', 'member_type', 'management_sponsor_id', 'deleted_at']);
            if (! $node) {
                break;
            }
            if (! $node->trashed() && $node->member_type === MlmMember::TYPE_BUSINESS) {
                $ids[] = (int) $node->id;
                $skipped = 0;
            } elseif (++$skipped >= ManagementTreeService::MAX_LEVELS) {
                break; // ทะลุติดกันเกิน 20 แถว — ตอนจ่ายก็หยุดตรงนี้
            }
            $nextId = $node->management_sponsor_id ? (int) $node->management_sponsor_id : null;
        }
        $ids = array_reverse($ids);
        if ($ids === []) {
            return [];
        }

        $rows = MlmMember::with('user:id,name')->whereIn('id', $ids)->get(['id', 'user_id', 'member_code'])->keyBy('id');

        return array_values(array_filter(array_map(function ($id) use ($rows) {
            $r = $rows->get($id);

            return $r ? ['id' => $id, 'name' => $r->user?->name ?? '-', 'code' => $r->member_code] : null;
        }, $ids)));
    }

    /**
     * ตัดหน้า + แปลงเป็นแถวแสดงผล
     *
     * @param  array<int, int>  $ids
     */
    private function pageOf(?MlmMember $owner, array $path, array $ids, int $page): array
    {
        $total = count($ids);
        $last = max(1, (int) ceil($total / self::TREE_PAGE_SIZE));
        $page = max(1, min($page, $last));

        return [
            'owner' => $owner ? ($this->describeBusiness([(int) $owner->id])[0] ?? null) : null,
            'path' => $path,
            'page' => $page,
            'last_page' => $last,
            'total' => $total,
            'items' => $this->describeBusiness(array_slice($ids, ($page - 1) * self::TREE_PAGE_SIZE, self::TREE_PAGE_SIZE)),
        ];
    }

    /**
     * แถวแสดงผลของนักธุรกิจ (แอดมินเห็นอีเมลได้) + จำนวนลูกตรง + ค่าบริหารที่ได้เดือนนี้
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function describeBusiness(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = MlmMember::query()
            ->leftJoin('users', 'users.id', '=', 'mlm_members.user_id')
            ->whereIn('mlm_members.id', $ids)
            ->get([
                'mlm_members.id', 'mlm_members.user_id', 'mlm_members.member_code', 'mlm_members.member_type',
                'mlm_members.status', 'mlm_members.business_since', 'users.name as user_name', 'users.email as user_email',
            ])
            ->keyBy('id');

        $children = $this->businessChildrenOf($ids);

        $userIds = $rows->pluck('user_id')->filter()->unique()->values()->all();
        $paid = $userIds === [] ? collect() : GpPayoutLedger::query(fn ($q) => $q
            ->where('role', GpSplitPayout::ROLE_MANAGEMENT)
            ->where('status', GpSplitPayout::STATUS_PAID)
            ->where('created_at', '>=', Carbon::now()->startOfMonth())
            ->whereIn('user_id', $userIds))
            ->selectRaw('user_id, SUM(amount) as s')
            ->groupBy('user_id')
            ->pluck('s', 'user_id');

        $rootId = $this->tree->rootMemberId();
        $out = [];
        foreach ($ids as $id) {
            $r = $rows->get($id);
            if (! $r) {
                continue;
            }
            $out[] = [
                'id' => (int) $r->id,
                'name' => $r->user_name ?: '-',
                'email' => $r->user_email,
                'code' => $r->member_code,
                'business' => $r->member_type === MlmMember::TYPE_BUSINESS,
                'status' => $r->status,
                'since' => $r->business_since?->locale('th')->translatedFormat('j M y'),
                'children' => count($children[(int) $r->id] ?? []),
                'paid_month' => round((float) ($paid[$r->user_id] ?? 0), 2),
                'is_root' => $rootId !== null && $rootId === (int) $r->id,
                'url' => route('admin.mlm.members.show', (int) $r->id),
            ];
        }

        return $out;
    }
}
