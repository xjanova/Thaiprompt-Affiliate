<?php

namespace App\Services;

use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneClaimPeriod;
use App\Models\ZoneManagerProfile;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * รายงานการจองเขตทั้งประเทศ สำหรับ CEO และซูเปอร์แอดมิน (เจ้าของสั่ง 2026-12-25)
 *
 * หนึ่งแถว = หนึ่งอำเภอ ครบทุกอำเภอทั้งที่จองแล้วและยังว่าง · ใช้ชุดเดียวกันทั้งตาราง ใบพิมพ์ และไฟล์ CSV
 *
 * สถานะ: มีผู้ดูแล = ผู้จองได้รับอนุมัติแล้ว · รออนุมัติ = มีคนจองไว้แต่บริษัทยังไม่อนุมัติ · ว่าง = ไม่มีใครจอง
 */
class ZoneReportService
{
    public const BOOKED = 'booked';

    public const PENDING = 'pending';

    public const FREE = 'free';

    public const STATUSES = [self::BOOKED => 'มีผู้ดูแล', self::PENDING => 'รออนุมัติ', self::FREE => 'ว่าง'];

    /** เครื่องหมายบนกระดาษ (ดูออกโดยไม่ต้องใช้สี) */
    public const MARKS = [self::BOOKED => '●', self::PENDING => '◐', self::FREE => '○'];

    public const SORTS = ['province' => 'เรียงตามจังหวัด', 'latest' => 'จองล่าสุดก่อน', 'shops' => 'ร้านในระบบมากก่อน'];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $rows = null;

    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ZoneSuggestionService $places,
    ) {}

    /**
     * ทุกอำเภอ เรียงตามภาค → จังหวัด (ก-ฮ) → รหัสอำเภอ (อำเภอเมืองมาก่อน)
     *
     * @return array<int, array{code: string, name: string, title: string, pro_code: string, province: string, region: string, status: string, manager: array<string, mixed>|null, since: Carbon|null, shops: int}>
     */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $claims = ZoneClaim::query()->get(['user_id', 'amp_code', 'created_at'])->keyBy('amp_code');
        $managers = $this->managerCards($claims->pluck('user_id')->unique()->values()->all());
        $shops = $this->places->shopCounts();

        $rows = [];
        foreach ($this->zones->amphoeIndexOrFail() as $code => [$name, $pro, $province, $region]) {
            $claim = $claims->get($code);
            $manager = $claim ? $managers[(int) $claim->user_id] : null;
            $rows[] = [
                'code' => (string) $code,
                'name' => $name,
                'title' => ((string) $pro === '10' ? 'เขต' : 'อ.').$name,
                'pro_code' => (string) $pro,
                'province' => $province,
                'region' => $region,
                'status' => match (true) {
                    $manager === null => self::FREE,
                    $manager['approved'] => self::BOOKED,
                    default => self::PENDING,
                },
                'manager' => $manager,
                'since' => $claim?->created_at,
                'shops' => $shops[(string) $code] ?? 0,
            ];
        }

        $regions = array_flip(array_keys(ZoneMapService::REGIONS));
        $compare = class_exists(\Collator::class) ? (new \Collator('th_TH'))->compare(...) : strcmp(...);
        usort($rows, fn ($a, $b) => (($regions[$a['region']] ?? 99) <=> ($regions[$b['region']] ?? 99))
            ?: $compare($a['province'], $b['province'])
            ?: strcmp($a['code'], $b['code']));

        return $this->rows = $rows;
    }

    /**
     * เฉพาะแถวที่ตรงกับตัวกรอง (ค่าที่ไม่รู้จัก = ไม่กรอง)
     *
     * @param  array{status?: string|null, region?: string|null, province?: string|null, manager?: int|null, q?: string|null, sort?: string|null}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function filtered(array $filters): array
    {
        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        // พิมพ์ "อ.แม่ริม" หรือ "จังหวัดเชียงใหม่" ก็หาเจอ
        $place = preg_replace('/^(อำเภอ|จังหวัด|เขต|อ\.|จ\.)\s*/u', '', $q);

        $rows = array_values(array_filter($this->rows(), fn (array $r) => (empty($filters['status']) || $r['status'] === $filters['status'])
            && (empty($filters['region']) || $r['region'] === $filters['region'])
            && (empty($filters['province']) || $r['pro_code'] === $filters['province'])
            && (empty($filters['manager']) || ($r['manager']['id'] ?? null) === $filters['manager'])
            && ($q === '' || ($place !== '' && (str_contains($r['name'], $place) || str_contains($r['province'], $place))) || $this->managerMatches($r['manager'], $q))));

        match ($filters['sort'] ?? null) {
            'latest' => usort($rows, fn ($a, $b) => ($b['since']?->getTimestamp() ?? 0) <=> ($a['since']?->getTimestamp() ?? 0)),
            'shops' => usort($rows, fn ($a, $b) => $b['shops'] <=> $a['shops']),
            default => null,
        };

        return $rows;
    }

    /**
     * ยอดรวมของชุดแถว
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{total: int, booked: int, pending: int, free: int, managers: int, percent: float}
     */
    public function totals(array $rows): array
    {
        $by = array_count_values(array_column($rows, 'status'));
        $total = count($rows);
        $free = $by[self::FREE] ?? 0;

        return [
            'total' => $total,
            'booked' => $by[self::BOOKED] ?? 0,
            'pending' => $by[self::PENDING] ?? 0,
            'free' => $free,
            'managers' => count(array_unique(array_filter(array_map(fn ($r) => $r['manager']['id'] ?? null, $rows)))),
            // จองแล้วกี่ % (รวมที่รออนุมัติ)
            'percent' => $total > 0 ? round(($total - $free) / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * สรุปรายจังหวัด (ลำดับเดียวกับแถว)
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array{code: string, name: string, region: string, rows: array<int, array<string, mixed>>, totals: array<string, int|float>}>
     */
    public function provinces(array $rows): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['pro_code']][] = $r;
        }

        return array_map(fn (array $g) => [
            'code' => $g[0]['pro_code'],
            'name' => $g[0]['province'],
            'region' => $g[0]['region'],
            'rows' => $g,
            'totals' => $this->totals($g),
        ], array_values($groups));
    }

    /**
     * สรุปรายผู้จัดการเขต (คนที่ดูแลมากสุดก่อน)
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array{manager: array<string, mixed>, zones: int, shops: int, provinces: array<string, int>, since: Carbon|null}>
     */
    public function managers(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (! $r['manager']) {
                continue;
            }
            $m = &$out[$r['manager']['id']];
            $m ??= ['manager' => $r['manager'], 'zones' => 0, 'shops' => 0, 'provinces' => [], 'since' => null];
            $m['zones']++;
            $m['shops'] += $r['shops'];
            $m['provinces'][$r['province']] = ($m['provinces'][$r['province']] ?? 0) + 1;
            $m['since'] = $m['since'] && $r['since'] ? $m['since']->min($r['since']) : ($m['since'] ?? $r['since']);
            unset($m);
        }
        usort($out, fn ($a, $b) => [$b['zones'], $a['manager']['name']] <=> [$a['zones'], $b['manager']['name']]);

        return $out;
    }

    /**
     * ผู้ดูแลคนก่อน ๆ ของแต่ละอำเภอ (ล่าสุดก่อน · คนปัจจุบันอยู่ในแถวแล้ว)
     *
     * @param  array<int, string>  $codes
     * @return array<string, array<int, array{name: string, from: string, to: string}>>
     */
    public function history(array $codes): array
    {
        $periods = ZoneClaimPeriod::query()->with('user:id,name')->whereIn('amp_code', $codes)->whereNotNull('ended_at')->orderByDesc('started_at')->orderByDesc('id')->get();
        $names = ZoneManagerProfile::query()->whereIn('user_id', $periods->pluck('user_id')->unique())->pluck('display_name', 'user_id');

        return $periods->groupBy('amp_code')->map(fn ($rows) => $rows->map(fn (ZoneClaimPeriod $p) => [
            'name' => (string) ($names[$p->user_id] ?? $p->user?->name ?? 'สมาชิกที่ออกจากระบบแล้ว'),
            'from' => self::thaiDate($p->started_at),
            'to' => self::thaiDate($p->ended_at),
        ])->values()->all())->all();
    }

    /**
     * จังหวัดทั้งหมดแยกตามภาค สำหรับตัวกรอง
     *
     * @return array<string, array<string, string>> ภาค → [รหัสจังหวัด → ชื่อ]
     */
    public function provinceOptions(): array
    {
        $out = [];
        foreach ($this->rows() as $r) {
            $out[$r['region']][$r['pro_code']] = $r['province'];
        }

        return $out;
    }

    /**
     * วันที่ไทยแบบสั้น เช่น "25 ธ.ค. 69"
     */
    public static function thaiDate(?CarbonInterface $date): string
    {
        return $date ? $date->copy()->locale('th')->translatedFormat('j M').' '.sprintf('%02d', ($date->year + 543) % 100) : '';
    }

    /**
     * ข้อมูลติดต่อของผู้จอง (เฉพาะรายงานของ CEO/ซูเปอร์แอดมิน)
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{id: int, name: string, account: string, phone: string, code: string, photo: string, approved: bool, office: string}>
     */
    private function managerCards(array $ids): array
    {
        $approved = array_flip($this->zones->approvedIds());
        $profiles = ZoneManagerProfile::query()->with('user')->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $users = User::query()->whereIn('id', $ids)->get(['id', 'name', 'phone', 'referral_code'])->keyBy('id');

        $out = [];
        foreach ($ids as $id) {
            $profile = $profiles->get($id);
            $user = $users->get($id);
            $account = (string) ($user?->name ?? '');
            $out[(int) $id] = [
                'id' => (int) $id,
                'name' => (string) ($profile?->display_name ?: $account ?: 'สมาชิก #'.$id),
                'account' => $account,
                'phone' => $this->phone((string) ($user?->phone ?? '')),
                'code' => (string) ($user?->referral_code ?? ''),
                'photo' => (string) ($profile?->photoUrl() ?? ''),
                'approved' => isset($approved[$id]),
                'office' => $profile?->hasOffice() ? trim(implode(' · ', array_filter([$profile->office_name, $profile->office_address, $profile->office_hours]))) : '',
            ];
        }

        return $out;
    }

    /**
     * เบอร์มือถือไทยแบบมีขีด: อ่านง่าย พอดีช่องบนกระดาษ และ Excel ไม่ตัดเลข 0 ตัวหน้า (รูปแบบอื่นแสดงตามเดิม)
     */
    private function phone(string $phone): string
    {
        $digits = preg_replace('/^66(?=\d{9}$)/', '0', preg_replace('/\D+/', '', $phone));

        return preg_match('/^(0\d{2})(\d{3})(\d{4})$/', $digits, $m) ? "$m[1]-$m[2]-$m[3]" : trim($phone);
    }

    /**
     * คำค้นตรงกับชื่อ รหัสสมาชิก หรือเบอร์ของผู้จัดการเขตไหม
     *
     * @param  array<string, mixed>|null  $manager
     */
    private function managerMatches(?array $manager, string $q): bool
    {
        if (! $manager) {
            return false;
        }
        $digits = preg_replace('/\D+/', '', $q);

        return str_contains(mb_strtolower($manager['name'].' '.$manager['account'].' '.$manager['code']), $q)
            || (strlen($digits) >= 4 && str_contains(preg_replace('/\D+/', '', $manager['phone']), $digits));
    }
}
