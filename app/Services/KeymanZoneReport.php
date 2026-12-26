<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * ยอดกองคีย์แมนรายอำเภอ (เจ้าของสั่ง 2026-12-23)
 *
 * "ใช้ออเดอร์ที่เกิดในเขตที่ตัวเองรับผิดชอบจากแผนที่ผู้จัดการเขต ออเดอร์มากได้มาก ไม่ต้องหารจำนวนคนอีกต่อไป"
 *  - ทุกออเดอร์ที่แบ่ง GP แล้วมี 1 แถวหัว ที่จำอำเภอ ผู้ได้เงิน และก้อนคีย์แมนไว้ (GpSplitService::zoneLedger)
 *  - (2026-12-25) ค่าเที่ยวไรเดอร์/ค่าหิ้วของงานที่ไปรับของในอำเภอนั้นรวมด้วย — ยอดคีย์แมนรวมกัน แต่นับงานและยอดที่นำมาแบ่งแยกจาก GP
 *  - กองคีย์แมนทั้งหมด = ที่ผู้ดูแลเขตได้ + ที่เข้ากระเป๋ากลาง ลงตัวเป๊ะเพราะบวกจากแถวเดียวกัน
 *  - นับตามวันที่แบ่งเงิน (= วันที่เงินเข้ากระเป๋า) ไม่ใช่วันที่สั่ง · ออเดอร์ที่คืนเงินแล้วไม่นับ
 */
class KeymanZoneReport
{
    /** ตารางแถวหัว → [ช่องนับจำนวน, ช่องยอดที่นำมาแบ่ง] */
    private const TABLES = [
        'gp_split_orders' => ['orders', 'gp'],
        'fresh_market_gp_split_orders' => ['orders', 'gp'],
        'rider_fee_splits' => ['jobs', 'job_pool'],
    ];

    /** เดือนแรกที่มีกติกานี้ */
    private const FIRST_MONTH = '2026-12';

    public function __construct(private readonly ThaiAmphoeLocator $locator) {}

    /**
     * orders/gp = ออเดอร์ที่แบ่ง GP · jobs/job_pool = งานที่แบ่งค่าเที่ยว/ค่าหิ้ว · amount/pool/paid/central = ส่วนคีย์แมนจากทั้งสองอย่างรวมกัน
     *
     * @param  int|null  $userId  เฉพาะที่คนนี้ได้ (null = ทุกอำเภอ รวมที่เข้ากระเป๋ากลาง)
     * @return array{rows: list<array{amp_code: ?string, label: string, user_id: ?int, orders: int, gp: float, jobs: int, job_pool: float, amount: float}>, orders: int, gp: float, jobs: int, job_pool: float, pool: float, paid: float, central: float}
     */
    public function forMonth(CarbonInterface $month, ?int $userId = null): array
    {
        $from = CarbonImmutable::instance($month)->startOfMonth();
        $rows = [];

        foreach (self::TABLES as $table => [$countField, $baseField]) {
            $found = DB::table($table)
                ->where('created_at', '>=', $from)->where('created_at', '<', $from->addMonth())
                ->whereNotNull('zone_amount')
                ->whereNull('zone_reversed_at')
                ->when($userId !== null, fn ($q) => $q->where('zone_user_id', $userId))
                ->groupBy('zone_amp_code', 'zone_user_id')
                ->selectRaw('zone_amp_code, zone_user_id, COUNT(*) as orders_count, SUM(zone_gp) as gp, SUM(zone_amount) as amount')
                ->get();

            foreach ($found as $r) {
                $key = $r->zone_amp_code.'|'.$r->zone_user_id;
                $rows[$key] ??= [
                    'amp_code' => $r->zone_amp_code,
                    'label' => $r->zone_amp_code !== null
                        ? rescue(fn () => $this->locator->label($r->zone_amp_code), 'เขต '.$r->zone_amp_code)
                        : 'ไม่รู้เขตของร้าน',
                    'user_id' => $r->zone_user_id !== null ? (int) $r->zone_user_id : null,
                    'orders' => 0, 'gp' => 0.0, 'jobs' => 0, 'job_pool' => 0.0, 'amount' => 0.0,
                ];
                $rows[$key][$countField] += (int) $r->orders_count;
                $rows[$key][$baseField] = round($rows[$key][$baseField] + (float) $r->gp, 2);
                $rows[$key]['amount'] = round($rows[$key]['amount'] + (float) $r->amount, 2);
            }
        }

        usort($rows, fn ($a, $b) => [$b['amount'], $b['orders'], $a['label']] <=> [$a['amount'], $a['orders'], $b['label']]);
        $sum = fn (array $list, string $field) => round(array_sum(array_column($list, $field)), 2);
        $paid = array_filter($rows, fn ($r) => $r['user_id'] !== null);

        return [
            'rows' => $rows,
            'orders' => (int) $sum($rows, 'orders'),
            'gp' => $sum($rows, 'gp'),
            'jobs' => (int) $sum($rows, 'jobs'),
            'job_pool' => $sum($rows, 'job_pool'),
            'pool' => $sum($rows, 'amount'),
            'paid' => $sum($paid, 'amount'),
            'central' => $sum(array_filter($rows, fn ($r) => $r['user_id'] === null), 'amount'),
        ];
    }

    /**
     * เดือนจากช่องเลือกบนหน้าเว็บ (YYYY-MM) — ค่าเพี้ยนหรือเดือนหน้า = เดือนนี้
     */
    public static function month(mixed $value): CarbonImmutable
    {
        $now = CarbonImmutable::now()->startOfMonth();
        if (! is_string($value) || ! preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value)) {
            return $now;
        }

        $month = CarbonImmutable::createFromFormat('!Y-m', $value);

        return $month->greaterThan($now) ? $now : $month;
    }

    /**
     * เดือนที่เลือกดูได้ ใหม่สุดก่อน (ย้อนหลังไม่เกิน 12 เดือน และไม่ก่อนวันเริ่มกติกา)
     *
     * @return array<string, string> [YYYY-MM => 'ธันวาคม 2569']
     */
    public static function months(): array
    {
        $names = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
        $month = CarbonImmutable::now()->startOfMonth();
        $out = [];

        for ($i = 0; $i < 12; $i++, $month = $month->subMonth()) {
            if ($i > 0 && $month->format('Y-m') < self::FIRST_MONTH) {
                break;
            }
            $out[$month->format('Y-m')] = $names[$month->month - 1].' '.($month->year + 543);
        }

        return $out;
    }
}
