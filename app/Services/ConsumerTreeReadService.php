<?php

namespace App\Services;

use App\Helpers\MlmRetentionHelper;
use App\Models\FortuneReading;
use App\Models\MlmCommission;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPvTransaction;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * อ่านข้อมูล "ผังผู้บริโภค (PV)" ของสมาชิกที่ล็อกอิน — อ่านอย่างเดียว ไม่แตะสูตรคำนวณ
 *
 * ผังผู้บริโภค = สาย unilevel (mlm_members.unilevel_sponsor_id) ที่ใช้จ่ายคอมจาก PV ชั้น 1–5
 * แยกขาดจากผังผู้บริหาร (ค่าบริหารสายงานจาก GP · ManagementTreeService) — ตัวเลขในนี้ไม่มีค่า GP เลย
 *
 * ข้อมูลของสมาชิกคนอื่นที่ส่งออกไป: ชื่อ รหัสสมาชิก ชั้น PV เดือนนี้ สถานะรักษายอด ประเภทสมาชิก เท่านั้น
 * (ไม่มีอีเมล/เบอร์/รายได้ของคนอื่น)
 *
 * ดึงข้อมูลเป็นชุดต่อชั้น (whereIn) ไม่ query ทีละคน — ทีมใหญ่หลักพันคนยังเร็ว
 */
class ConsumerTreeReadService
{
    /** ผังผู้บริโภคจ่ายคอม PV ลึก 5 ชั้น */
    public const MAX_LEVELS = 5;

    /** ขนาดชุดของ whereIn — กันชนเพดาน placeholder ของ MySQL เมื่อทีมใหญ่มาก */
    public const CHUNK = 1000;

    /** จำนวนจุดสูงสุดต่อวงในภาพวงแหวน (ที่เหลือแสดงเป็นตัวเลข "+N") */
    public const RING_SAMPLE = 36;

    /** สถานะที่ไม่นับเป็นรายได้ */
    private const VOID_STATUSES = ['rejected', 'cancelled', 'clawback', MlmCommission::STATUS_POOLED];

    /**
     * สรุปหน้าผังผู้บริโภค
     *
     * @return array{personal_pv: float, team_pv: float, commission_month: float, retention: array, level_counts: array<int,int>, team_total: int, rings: array<int, array{level:int,count:int,members:array}>, rates: array<int, array{level:int, percentage:float}>}
     */
    public function summary(MlmMember $me): array
    {
        $start = Carbon::now()->startOfMonth();
        $levels = $this->downlineLevels($me);
        $allIds = collect($levels)->flatten()->all();

        $personalPv = (float) MlmPvTransaction::query()
            ->where('mlm_member_id', $me->id)
            ->where('created_at', '>=', $start)
            ->countsForRetention()
            ->sum('pv_amount');

        $teamPv = 0.0;
        foreach (array_chunk($allIds, self::CHUNK) as $chunk) {
            $teamPv += (float) MlmPvTransaction::query()
                ->whereIn('mlm_member_id', $chunk)
                ->where('created_at', '>=', $start)
                ->countsForRetention()
                ->sum('pv_amount');
        }

        // คอมจากผัง PV เท่านั้น (unilevel/binary/pool) — ไม่มีค่าบริหารจาก GP ปนเพราะเก็บคนละตาราง (gp_split_payouts)
        $commissionMonth = (float) MlmCommission::query()
            ->where('mlm_member_id', $me->id)
            ->whereNotIn('status', self::VOID_STATUSES)
            ->where('created_at', '>=', $start)
            ->sum('commission_amount');

        $rings = [];
        $levelCounts = [];
        foreach (range(1, self::MAX_LEVELS) as $lv) {
            $ids = $levels[$lv] ?? [];
            $levelCounts[$lv] = count($ids);
            $rings[] = [
                'level' => $lv,
                'count' => count($ids),
                'members' => $this->describe(array_slice($ids, 0, self::RING_SAMPLE), $lv),
            ];
        }

        return [
            'personal_pv' => round($personalPv, 2),
            'team_pv' => round($teamPv, 2),
            'commission_month' => round($commissionMonth, 2),
            'retention' => MlmRetentionHelper::getRetentionStatus($me),
            'level_counts' => $levelCounts,
            'team_total' => array_sum($levelCounts),
            'rings' => $rings,
            'rates' => $this->rates(),
        ];
    }

    /**
     * ลูกทีมตรง (ชั้นถัดไป) ของสมาชิกในสายของฉัน — ใช้กับคอลัมน์ไล่ชั้น
     *
     * @param  string|null  $code  รหัสสมาชิกที่จะกาง (null = ตัวฉัน)
     * @return array{owner: array, level: int, members: array}|null null = ไม่อยู่ในสายของฉัน / ลึกเกิน 5 ชั้น
     */
    public function children(MlmMember $me, ?string $code): ?array
    {
        $owner = $code ? MlmMember::with('user:id,name')->where('member_code', $code)->first() : $me;
        if (! $owner) {
            return null;
        }

        $depth = $this->depthBelow($me, $owner);
        // กางได้ถึงคนชั้น 4 (ลูกของเขาคือชั้น 5 = ชั้นลึกสุดของผังผู้บริโภค)
        if ($depth === null || $depth >= self::MAX_LEVELS) {
            return null;
        }

        $ids = MlmMember::where('unilevel_sponsor_id', $owner->id)
            ->orderBy('created_at')
            ->limit(200)
            ->pluck('id')
            ->all();

        return [
            'owner' => ['code' => $owner->member_code, 'name' => $depth === 0 ? 'ฉัน' : ($owner->user?->name ?? '-')],
            'level' => $depth + 1,
            // จำนวนจริง — members ตัดที่ 200 คน หน้าเว็บบอกว่าแสดงไม่ครบ
            'total' => count($ids) < 200 ? count($ids) : MlmMember::where('unilevel_sponsor_id', $owner->id)->count(),
            'members' => $this->describe($ids, $depth + 1, true),
        ];
    }

    /**
     * ค้นหาชื่อ/รหัสสมาชิกในผังผู้บริโภค 5 ชั้นของฉัน
     *
     * @return array<int, array> สูงสุด 20 รายการ พร้อม path (รหัสจากชั้น 1 ลงไปถึงคนนั้น)
     */
    public function search(MlmMember $me, string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $levels = $this->downlineLevels($me);
        $levelOf = [];
        foreach ($levels as $lv => $ids) {
            foreach ($ids as $id) {
                $levelOf[$id] = $lv;
            }
        }
        if ($levelOf === []) {
            return [];
        }

        $like = '%'.addcslashes($q, '%_\\').'%';
        $hits = [];
        foreach (array_chunk(array_keys($levelOf), self::CHUNK) as $chunk) {
            $found = MlmMember::query()
                ->whereIn('id', $chunk)
                ->where(function ($w) use ($like) {
                    $w->where('member_code', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
                })
                ->limit(20 - count($hits))
                ->pluck('id')
                ->all();
            array_push($hits, ...$found);
            if (count($hits) >= 20) {
                break;
            }
        }

        $out = [];
        foreach ($hits as $id) {
            $row = $this->describe([$id], $levelOf[$id])[0] ?? null;
            if ($row) {
                $row['path'] = $this->pathCodes($me, (int) $id);
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * เส้นทางในผังผู้บริโภคจากฉันลงไปถึงสมาชิกคนหนึ่ง (ใช้กับหน้า "ทีมของฉัน")
     *
     * @return array<int, array{code:string,name:string,type:string,level:int}>|null null = ไม่อยู่ในสายของฉัน (ลึกไม่เกิน 20 ชั้น)
     */
    public function pathTo(MlmMember $me, MlmMember $target, int $maxHops = 20): ?array
    {
        $chain = [];
        $cur = $target;
        $seen = [];
        for ($i = 0; $i <= $maxHops && $cur; $i++) {
            if ($cur->id === $me->id) {
                $chain = array_reverse($chain);
                foreach ($chain as $n => &$node) {
                    $node['level'] = $n + 1;
                }

                return $chain;
            }
            if (isset($seen[$cur->id])) {
                return null;
            }
            $seen[$cur->id] = true;
            $chain[] = [
                'code' => $cur->member_code,
                'name' => $cur->user?->name ?? '-',
                'type' => $this->typeOf($cur),
            ];
            $cur = $cur->unilevel_sponsor_id ? MlmMember::with('user:id,name')->find($cur->unilevel_sponsor_id) : null;
        }

        return null;
    }

    /**
     * สถิติสมาชิกที่แนะนำโดยตรง (ชั้น 1) — นับทั้งหมด ไม่ใช่แค่หน้าปัจจุบัน (หน้าทีมบนเว็บ + หน้ารายชื่อในแอป)
     *
     * @return array{total: int, active: int, inactive: int, this_month: int}
     */
    public function directStats(MlmMember $me): array
    {
        $base = fn () => $me->unilevelChildren();

        return [
            'total' => $base()->count(),
            'active' => $base()->where('status', 'active')->count(),
            'inactive' => $base()->whereIn('status', ['inactive', 'suspended'])->count(),
            'this_month' => $base()->whereYear('created_at', now()->year)->whereMonth('created_at', now()->month)->count(),
        ];
    }

    /**
     * รายชื่อสมาชิกในผังผู้บริโภค 5 ชั้นแบบแบ่งหน้า + กรองประเภท/ค้นหา (หน้าทีมบนเว็บ + หน้ารายชื่อในแอป ใช้ตัวเดียวกัน)
     *
     * หน้าที่อ่านจาก query string ?page= (paginator ของ Laravel) · เรียงคนสมัครล่าสุดก่อน
     *
     * @param  string  $type  all|business|consumer (ค่าอื่น = all)
     * @param  string  $q  คำค้นชื่อ/รหัสสมาชิก (สั้นกว่า 2 ตัวอักษร = ไม่กรอง)
     * @return array{
     *     rows: LengthAwarePaginator,
     *     level_of: array<int, int>,
     *     referrers: Collection<int, MlmMember>,
     *     type_counts: array{business: int, consumer: int},
     *     total: int
     * }
     */
    public function teamPage(MlmMember $me, string $type, string $q, int $perPage = 20): array
    {
        $type = in_array($type, ['business', 'consumer'], true) ? $type : 'all';
        $q = trim(mb_substr($q, 0, 60));

        // ทีมทั้ง 5 ชั้นของผังผู้บริโภค + ชั้นของแต่ละคน
        $levelOf = [];
        foreach ($this->downlineLevels($me) as $lv => $ids) {
            foreach ($ids as $id) {
                $levelOf[$id] = $lv;
            }
        }
        $allIds = array_keys($levelOf);

        $typeCounts = ['business' => 0, 'consumer' => 0];
        if ($allIds !== []) {
            $biz = 0;
            foreach (array_chunk($allIds, self::CHUNK) as $chunk) {
                $biz += MlmMember::whereIn('id', $chunk)->where('member_type', MlmMember::TYPE_BUSINESS)->count();
            }
            $typeCounts = ['business' => $biz, 'consumer' => count($allIds) - $biz];
        }
        // รายชื่อในตาราง: จำกัด id ไม่เกิน 50,000 (ชั้นตื้นก่อน) — กันชนเพดาน placeholder ของ MySQL
        $listIds = array_slice($allIds, 0, 50000);

        $rows = MlmMember::query()
            ->with('user:id,name')
            ->whereIn('id', $listIds === [] ? [0] : $listIds)
            ->when($type === 'business', fn ($w) => $w->where('member_type', MlmMember::TYPE_BUSINESS))
            ->when($type === 'consumer', fn ($w) => $w->where(fn ($x) => $x->where('member_type', '!=', MlmMember::TYPE_BUSINESS)->orWhereNull('member_type')))
            ->when(mb_strlen($q) >= 2, function ($w) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $w->where(fn ($x) => $x->where('member_code', 'like', $like)->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id') // ตัวตัดสินเสมอ: created_at เท่ากันแล้วลำดับต้องนิ่ง ไม่งั้นแบ่งหน้าแล้วแถวซ้ำ/หาย
            ->paginate(max(1, min($perPage, 50)));

        // ผู้แนะนำตัวจริงของแต่ละแถว (ชื่อเท่านั้น)
        $refIds = $rows->getCollection()->map(fn ($m) => $m->original_sponsor_id ?: $m->unilevel_sponsor_id)->filter()->unique()->values()->all();
        $referrers = $refIds === [] ? collect() : MlmMember::with('user:id,name')->whereIn('id', $refIds)->get()->keyBy('id');

        return [
            'rows' => $rows,
            'level_of' => $levelOf,
            'referrers' => $referrers,
            'type_counts' => $typeCounts,
            'total' => count($allIds),
        ];
    }

    /**
     * id สมาชิกแยกตามชั้น 1..5 ของผังผู้บริโภค (BFS ตาม unilevel_sponsor_id ชั้นละ 1 query)
     *
     * @return array<int, array<int, int>>
     */
    public function downlineLevels(MlmMember $me, int $max = self::MAX_LEVELS): array
    {
        $levels = [];
        $frontier = [$me->id];
        $seen = [$me->id => true];
        for ($lv = 1; $lv <= $max && $frontier !== []; $lv++) {
            // แบ่งชุดละ CHUNK — ทีมใหญ่มากไม่ชนเพดาน placeholder ของ MySQL (65,535)
            $ids = [];
            foreach (array_chunk($frontier, self::CHUNK) as $chunk) {
                $found = MlmMember::whereIn('unilevel_sponsor_id', $chunk)
                    ->orderBy('created_at')
                    ->pluck('id');
                foreach ($found as $id) {
                    if (! isset($seen[$id])) {
                        $seen[$id] = true;
                        $ids[] = $id;
                    }
                }
            }
            $levels[$lv] = $ids;
            $frontier = $ids;
        }

        return $levels;
    }

    /**
     * อัตราคอม PV ต่อชั้น (ค่าตั้ง unilevel_levels) — แสดงอย่างเดียว
     *
     * @return array<int, array{level:int, percentage:float}>
     */
    public function rates(): array
    {
        $raw = MlmGlobalSetting::get('unilevel_levels', []);
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: [];
        }

        return collect(is_array($raw) ? $raw : [])
            ->filter(fn ($r) => is_array($r) && isset($r['level'], $r['percentage']))
            ->map(fn ($r) => ['level' => (int) $r['level'], 'percentage' => (float) $r['percentage']])
            ->filter(fn ($r) => $r['level'] >= 1 && $r['level'] <= self::MAX_LEVELS)
            ->sortBy('level')
            ->values()
            ->all();
    }

    /**
     * แปลง id สมาชิกเป็นแถวแสดงผล (ชื่อ รหัส ชั้น PV เดือนนี้ สถานะรักษายอด ประเภท)
     *
     * @param  array<int, int>  $ids
     * @return array<int, array>
     */
    private function describe(array $ids, int $level, bool $withChildCount = false): array
    {
        if ($ids === []) {
            return [];
        }

        $members = MlmMember::with('user:id,name')->whereIn('id', $ids)->get()->keyBy('id');
        $status = $this->retentionStatuses($members);
        $start = Carbon::now()->startOfMonth();
        $pv = MlmPvTransaction::query()
            ->whereIn('mlm_member_id', $ids)
            ->where('created_at', '>=', $start)
            ->countsForRetention()
            ->selectRaw('mlm_pv_transactions.mlm_member_id as mid, SUM(pv_amount) as total')
            ->groupBy('mlm_pv_transactions.mlm_member_id')
            ->pluck('total', 'mid');

        $childCounts = $withChildCount
            ? MlmMember::whereIn('unilevel_sponsor_id', $ids)
                ->selectRaw('unilevel_sponsor_id as sid, COUNT(*) as c')
                ->groupBy('unilevel_sponsor_id')
                ->pluck('c', 'sid')
            : collect();

        $out = [];
        foreach ($ids as $id) {
            $m = $members->get($id);
            if (! $m) {
                continue;
            }
            $row = [
                'code' => $m->member_code,
                'name' => $m->user?->name ?? '-',
                'level' => $level,
                'pv' => round((float) ($pv[$id] ?? 0), 2),
                'status' => $status[$id] ?? 'bad',
                'type' => $this->typeOf($m),
            ];
            if ($withChildCount) {
                $row['children'] = (int) ($childCounts[$id] ?? 0);
                $row['expandable'] = $level < self::MAX_LEVELS && $row['children'] > 0;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * สถานะรักษายอดแบบเป็นชุด: ok = รักษายอดแล้ว · warn = อยู่ในช่วงผ่อนผัน · bad = ยังไม่ถึงเกณฑ์
     *
     * เกณฑ์เดียวกับ MlmRetentionHelper::getRetentionStatus แต่ดึงทีเดียวทั้งชุด (ใช้แสดงผลเท่านั้น)
     *
     * @param  Collection<int, MlmMember>  $members
     * @return array<int, string>
     */
    private function retentionStatuses(Collection $members): array
    {
        if ($members->isEmpty()) {
            return [];
        }

        $ids = $members->keys()->all();
        $enabled = (bool) MlmGlobalSetting::get('volume_retention_enabled', true);
        $required = (float) MlmGlobalSetting::get('volume_retention_monthly_pv', 100);
        $graceDays = (int) MlmGlobalSetting::get('volume_retention_grace_days', 7);
        $start = Carbon::now()->startOfMonth();

        $monthPv = MlmPvTransaction::query()
            ->whereIn('mlm_member_id', $ids)
            ->where('created_at', '>=', $start)
            ->countsForRetention()
            ->selectRaw('mlm_pv_transactions.mlm_member_id as mid, SUM(pv_amount) as total')
            ->groupBy('mlm_pv_transactions.mlm_member_id')
            ->pluck('total', 'mid');

        $lastPv = MlmPvTransaction::query()
            ->whereIn('mlm_member_id', $ids)
            ->countsForRetention()
            ->selectRaw('mlm_pv_transactions.mlm_member_id as mid, MAX(mlm_pv_transactions.created_at) as last_at')
            ->groupBy('mlm_pv_transactions.mlm_member_id')
            ->pluck('last_at', 'mid');

        // บิลดูดวงที่จ่ายแล้วนับเป็นการเคลื่อนไหวด้วย (เหมือน MlmRetentionHelper)
        $userIds = $members->pluck('user_id')->filter()->unique()->all();
        $fortuneLast = $userIds === [] ? collect() : FortuneReading::query()
            ->whereIn('user_id', $userIds)
            ->where('is_paid', true)
            ->where('paid_at', '>=', Carbon::now()->subDays(max($graceDays, 31)))
            ->selectRaw('user_id, MAX(paid_at) as last_at')
            ->groupBy('user_id')
            ->pluck('last_at', 'user_id');

        $out = [];
        foreach ($members as $id => $m) {
            if (! $enabled) {
                $out[$id] = $m->status === 'active' ? 'ok' : 'bad';

                continue;
            }
            if ($m->status !== 'active' || ! $m->is_qualified) {
                $out[$id] = 'bad';

                continue;
            }
            $fortuneAt = isset($fortuneLast[$m->user_id]) ? Carbon::parse($fortuneLast[$m->user_id]) : null;
            if ((float) ($monthPv[$id] ?? 0) >= $required || ($fortuneAt && $fortuneAt->gte($start))) {
                $out[$id] = 'ok';

                continue;
            }
            $last = $m->last_purchase_at ?? ($lastPv[$id] ?? null);
            $inGrace = ($last && Carbon::parse($last)->diffInDays(now()) <= $graceDays)
                || ($fortuneAt && $fortuneAt->gte(Carbon::now()->subDays($graceDays)));
            $out[$id] = $inGrace ? 'warn' : 'bad';
        }

        return $out;
    }

    /**
     * ฉันอยู่เหนือ $target กี่ชั้นในผังผู้บริโภค (0 = คนเดียวกัน, null = ไม่อยู่ในสาย/ลึกเกิน 5)
     */
    private function depthBelow(MlmMember $me, MlmMember $target): ?int
    {
        $cur = $target;
        for ($d = 0; $d <= self::MAX_LEVELS && $cur; $d++) {
            if ($cur->id === $me->id) {
                return $d;
            }
            $cur = $cur->unilevel_sponsor_id ? MlmMember::find($cur->unilevel_sponsor_id) : null;
        }

        return null;
    }

    /**
     * รหัสสมาชิกตั้งแต่ชั้น 1 ลงไปถึงคนนั้น (ใช้กางคอลัมน์ไล่ชั้นไปหาคนที่ค้นเจอ)
     *
     * @return array<int, string>
     */
    private function pathCodes(MlmMember $me, int $targetId): array
    {
        $codes = [];
        $cur = MlmMember::find($targetId);
        for ($i = 0; $i <= self::MAX_LEVELS && $cur && $cur->id !== $me->id; $i++) {
            $codes[] = $cur->member_code;
            $cur = $cur->unilevel_sponsor_id ? MlmMember::find($cur->unilevel_sponsor_id) : null;
        }

        return array_reverse($codes);
    }

    /**
     * ประเภทสมาชิก (consumer|business) — คอลัมน์ member_type ยังไม่มีในฐานข้อมูลเก่า → ถือเป็นผู้บริโภค
     */
    private function typeOf(MlmMember $m): string
    {
        return ($m->getAttribute('member_type') ?? 'consumer') === 'business' ? 'business' : 'consumer';
    }
}
