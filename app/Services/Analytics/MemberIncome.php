<?php

namespace App\Services\Analytics;

use App\Models\GpSplitPayout;
use App\Models\User;
use App\Support\Analytics\Period;
use App\Support\GpPayoutLedger;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * รายได้ของสมาชิกจากการแนะนำและดูแลทีม — นิยามเดียวที่หน้าแรก แดชบอร์ด หน้าคอมมิชชั่น และแอปใช้
 *
 *  - ได้แล้ว = อนุมัติแล้วหรือจ่ายแล้ว ลงวันที่ตามวันที่เกิดรายการ · รออนุมัติแยกไว้ต่างหาก ไม่ปนกัน
 *  - ถูกเรียกคืนบางส่วนเพราะลูกค้าขอคืนเงิน = นับเฉพาะส่วนที่เหลือ · ถูกเรียกคืนทั้งใบหรือยกเลิก = ไม่นับ
 *  - ไม่รวมเงินที่เติมเอง เงินรับโอน ยอดขายร้าน และรายได้ไรเดอร์ (มีหน้าของตัวเอง)
 */
class MemberIncome
{
    /** แหล่ง => ชื่อที่สมาชิกอ่านรู้เรื่อง */
    public const SOURCES = [
        'network' => 'คอมมิชชั่นสายงาน',
        'fortune' => 'ค่าแนะนำดูดวง',
        'management' => 'ค่าบริหารทีม',
        'marketplace' => 'ลิงก์สินค้าร้านอื่น',
    ];

    /** ส่วนที่ยังเป็นของสมาชิกหลังถูกเรียกคืนบางส่วน (จำนวนที่เรียกคืนจดไว้ใน calculation_details แถวยังเป็น paid) */
    private const NETWORK_NET = "GREATEST(commission_amount - COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(calculation_details, '$.clawback_amount')) AS DECIMAL(15,2)), 0), 0)";

    /**
     * ยอดในช่วงเวลา แยกตามแหล่ง (ไม่ใส่วันที่ = ตั้งแต่สมัคร)
     *
     * @return array{earned: float, pending: float, sources: array<string, array{label: string, earned: float, pending: float}>}
     */
    public function totals(User $user, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $out = ['earned' => 0.0, 'pending' => 0.0, 'sources' => array_map(fn ($label) => ['label' => $label, 'earned' => 0.0, 'pending' => 0.0], self::SOURCES)];

        $rows = DB::query()->fromSub($this->rows($user, $from, $to), 'i')
            ->selectRaw("source, SUM(CASE WHEN state = 'pending' THEN 0 ELSE amount END) as earned, SUM(CASE WHEN state = 'pending' THEN amount ELSE 0 END) as pending")
            ->groupBy('source')->get();

        foreach ($rows as $row) {
            foreach (['earned', 'pending'] as $key) {
                $out['sources'][$row->source][$key] = round((float) $row->{$key}, 2);
                $out[$key] = round($out[$key] + (float) $row->{$key}, 2);
            }
        }

        return $out;
    }

    /**
     * เดือนนี้ถึงตอนนี้ เทียบเดือนก่อนถึงวันและเวลาเดียวกัน (ไม่เอาไม่กี่วันไปเทียบเต็มเดือน)
     *
     * @return array{now: array<string, mixed>, before: float, change: float|null}
     */
    public function month(User $user): array
    {
        $period = Period::preset('this_month');
        $now = $this->totals($user, $period->from, $period->to);
        $before = $this->totals($user, $period->previousFrom, $period->previousTo)['earned'];

        return ['now' => $now, 'before' => $before, 'change' => Period::change($now['earned'], $before)];
    }

    /**
     * รายได้รายเดือนย้อนหลัง (เดือนที่ไม่มีรายได้ได้ 0 ไม่หายไป)
     *
     * @return array<string, float> 'Y-m' => ยอด
     */
    public function monthly(User $user, int $months = 12): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $sums = DB::query()->fromSub($this->rows($user, $start, now()), 'i')->where('state', '!=', 'pending')
            ->selectRaw("DATE_FORMAT(at, '%Y-%m') as month, SUM(amount) as total")->groupBy('month')->pluck('total', 'month');

        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $key = $start->copy()->addMonths($i)->format('Y-m');
            $out[$key] = round((float) ($sums[$key] ?? 0), 2);
        }

        return $out;
    }

    /** ทุกแหล่งในรูปเดียวกัน: source, at, state (pending | approved | paid), amount */
    private function rows(User $user, ?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        $states = ['pending', 'approved', 'paid'];
        $between = fn (Builder $q) => $q->when($from, fn ($w) => $w->where('created_at', '>=', $from))->when($to, fn ($w) => $w->where('created_at', '<=', $to));

        $management = GpPayoutLedger::query(fn ($q) => $between($q->where('user_id', $user->id)->where('status', GpSplitPayout::STATUS_PAID)))->toBase()
            ->selectRaw("'management' as source, created_at as at, 'paid' as state, amount");

        return $between(DB::table('mlm_commissions')->whereNull('deleted_at')->where('user_id', $user->id)->whereIn('status', $states))
            ->selectRaw("'network' as source, created_at as at, status as state, ".self::NETWORK_NET.' as amount')
            ->unionAll($between(DB::table('fortune_commissions')->whereNull('deleted_at')->where('user_id', $user->id)->whereIn('status', $states))
                ->selectRaw("'fortune' as source, created_at as at, status as state, amount"))
            ->unionAll($between(DB::table('marketplace_commissions')->where('user_id', $user->id)->whereIn('status', $states))
                ->selectRaw("'marketplace' as source, created_at as at, status as state, net_commission as amount"))
            ->unionAll($management);
    }
}
