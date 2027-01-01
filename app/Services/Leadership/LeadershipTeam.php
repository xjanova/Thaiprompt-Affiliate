<?php

namespace App\Services\Leadership;

use App\Models\LeadershipTask;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneManagerProfile;
use App\Services\KeymanZoneReport;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use App\Services\ZoneReportService;
use Illuminate\Support\Collection;

/**
 * ทีมผู้จัดการเขตในมุมของ CEO: ใครดูแลกี่เขต ผลงานเดือนนี้ คุณสมบัติ และงานค้าง
 */
class LeadershipTeam
{
    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ZoneReportService $report,
        private readonly KeymanZoneReport $income,
        private readonly ZoneManagerQualification $qualification,
        private readonly ZoneSales $sales,
    ) {}

    /**
     * ไอดีคนในทีม: อนุมัติแล้ว + (ถ้าขอ) คนที่ถือเขตแต่รออนุมัติ — ไม่รวมบัญชีที่ถูกระงับหรือลบ
     *
     * @return array<int, int>
     */
    public function memberIds(bool $waiting = true): array
    {
        $ids = $this->zones->approvedIds();
        if ($waiting) {
            // กติกาเดียวกับสิทธิ์เข้าแผง (ZoneMapService::canManage) — คนที่เปิดแผงไม่ได้ต้องไม่ได้รับงาน
            $ids = array_merge($ids, ZoneClaim::query()
                ->when(! $this->zones->openToAll(), fn ($q) => $q->whereIn('user_id', $this->zones->holderIds()))
                ->distinct()->pluck('user_id')->all());
        }

        return User::query()->whereIn('id', array_unique($ids))->whereNull('blocked_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * ชื่อที่ใช้เรียกในแผง (ชื่อบนแผนที่ก่อน)
     *
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    public function names(array $ids): array
    {
        $display = ZoneManagerProfile::query()->whereIn('user_id', $ids)->pluck('display_name', 'user_id');

        return User::query()->whereIn('id', $ids)->pluck('name', 'id')
            ->map(fn ($name, $id) => (string) ($display[$id] ?? $name ?: 'สมาชิก #'.$id))->all();
    }

    /**
     * ทุกคนในทีม (ดูแลหลายเขตก่อน)
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(): Collection
    {
        $ids = $this->memberIds();
        $zoneRows = $this->report->rows();
        $held = collect($this->report->managers($zoneRows))->keyBy(fn ($m) => $m['manager']['id']);
        $codes = ZoneClaim::query()->whereIn('user_id', $ids)->get(['user_id', 'amp_code'])->groupBy('user_id');
        $bills = $this->sales->billsByDistrict(now()->startOfMonth());
        $income = collect($this->income->forMonth(now())['rows'])->whereNotNull('user_id')->groupBy('user_id')->map->sum('amount');
        $checks = ZoneManagerQualification::enabled() ? $this->qualification->evaluate($ids) : [];
        $tasks = LeadershipTask::query()->open()->whereIn('assigned_to', $ids)->groupBy('assigned_to')
            ->selectRaw('assigned_to, COUNT(*) as n, SUM(CASE WHEN due_date < ? THEN 1 ELSE 0 END) as late', [today()->toDateString()])->get()->keyBy('assigned_to');
        $letters = ZoneManagerAppointment::query()->whereIn('user_id', $ids)->where('status', ZoneManagerAppointment::STATUS_ACTIVE)->get()
            ->filter(fn ($a) => $a->isValid())->keyBy('user_id');
        $approved = array_flip($this->zones->approvedIds());
        $users = User::query()->whereIn('id', $ids)->get()->keyBy('id');
        $profiles = ZoneManagerProfile::query()->with('user')->whereIn('user_id', $ids)->get()->keyBy('user_id');

        return collect($ids)->map(function (int $id) use ($held, $codes, $bills, $income, $checks, $tasks, $letters, $approved, $users, $profiles) {
            $user = $users[$id];
            $card = $held->get($id);
            $profile = $profiles->get($id);

            return [
                'id' => $id,
                'name' => (string) ($profile?->display_name ?: $user->name ?: 'สมาชิก #'.$id),
                'account' => (string) $user->name,
                'photo' => $profile?->photoUrl() ?: (string) $user->profile_picture_url,
                'phone' => $card['manager']['phone'] ?? (string) $user->phone,
                'code' => (string) $user->referral_code,
                'office' => $card['manager']['office'] ?? '',
                'registered' => $profile !== null,
                'approved' => isset($approved[$id]),
                'zones' => $card['zones'] ?? 0,
                'shops' => $card['shops'] ?? 0,
                'provinces' => $card['provinces'] ?? [],
                'since' => $card['since'] ?? null,
                'bills' => (int) $codes->get($id, collect())->sum(fn ($c) => $bills[$c->amp_code] ?? 0),
                'income' => round((float) ($income[$id] ?? 0), 2),
                'check' => $checks[$id] ?? null,
                'tasks' => (int) ($tasks[$id]->n ?? 0),
                'late' => (int) ($tasks[$id]->late ?? 0),
                'letter' => $letters->get($id),
            ];
        })->sortBy([['zones', 'desc'], ['name', 'asc']])->values();
    }

    /**
     * เขตของคนหนึ่ง: จังหวัด → อำเภอ พร้อมร้าน บิลเดือนนี้ และส่วนแบ่งเดือนนี้
     *
     * @return array<int, array{name: string, shops: int, bills: int, income: float, districts: array<int, array{code: string, name: string, shops: int, bills: int, income: float}>}>
     */
    public function territory(int $userId): array
    {
        $index = $this->zones->amphoeIndexOrFail();
        $codes = $this->codes($userId);
        $shops = app(\App\Services\ZoneSuggestionService::class)->shopCounts($codes);
        $bills = $this->sales->billsByDistrict(now()->startOfMonth(), $codes);
        $income = collect($this->income->forMonth(now(), $userId)['rows'])->groupBy('amp_code')->map->sum('amount');

        $out = [];
        foreach ($codes as $code) {
            [$name, $pro, $province] = $index[$code] ?? ['เขต '.$code, substr($code, 0, 2), 'ไม่ทราบจังหวัด'];
            $d = [
                'code' => $code, 'name' => ((string) $pro === '10' ? 'เขต' : 'อ.').$name,
                'shops' => $shops[$code] ?? 0, 'bills' => $bills[$code] ?? 0, 'income' => round((float) ($income[$code] ?? 0), 2),
            ];
            $out[$pro] ??= ['name' => $province, 'shops' => 0, 'bills' => 0, 'income' => 0.0, 'districts' => []];
            $out[$pro]['districts'][] = $d;
            foreach (['shops', 'bills', 'income'] as $k) {
                $out[$pro][$k] = round($out[$pro][$k] + $d[$k], 2);
            }
        }
        ksort($out);

        return array_values($out);
    }

    /**
     * รหัสอำเภอที่คนนี้ดูแล
     *
     * @return array<int, string>
     */
    public function codes(int $userId): array
    {
        return ZoneClaim::query()->where('user_id', $userId)->orderBy('amp_code')->pluck('amp_code')->map(fn ($c) => (string) $c)->all();
    }
}
