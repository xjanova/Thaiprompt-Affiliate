<?php

namespace App\Services\ServiceTrades;

use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * รายได้ของผู้รับงานช่างและบริการ
 *
 * เงินมาสองทาง ต้องแยกให้เห็นเสมอ:
 * - direct  ค่างานที่ตกลงกันแล้วเก็บจากลูกค้าเองเต็มจำนวน (agreed_price — ไม่ผ่านระบบ)
 * - wallet  ค่างานรุ่นเดิมที่ลูกค้าจ่ายผ่านระบบ เข้ากระเป๋าเงินส่วนตัว (provider_earnings)
 */
class ProviderIncome
{
    public const PERIODS = ['today' => 'วันนี้', 'week' => 'สัปดาห์นี้', 'month' => 'เดือนนี้', 'all' => 'ทั้งหมด'];

    /**
     * @return array{from: ?string, jobs: int, direct: float, wallet: float, total: float, unpriced: int, daily: array<int, array{date: string, jobs: int, earnings: float}>}
     */
    public function summary(ServiceProvider $provider, string $period): array
    {
        $from = $this->start($period);

        $row = $this->completed($provider, $period)
            ->selectRaw('COUNT(*) as jobs, COALESCE(SUM(agreed_price), 0) as direct, COALESCE(SUM(provider_earnings), 0) as wallet')
            ->selectRaw('SUM(CASE WHEN fee_model = ? AND agreed_price IS NULL THEN 1 ELSE 0 END) as unpriced', ['call_fee'])
            ->toBase()->first();

        $daily = $from === null ? [] : $this->completed($provider, $period)
            ->selectRaw('DATE(completed_at) as date, COUNT(*) as jobs, COALESCE(SUM(agreed_price), 0) + COALESCE(SUM(provider_earnings), 0) as earnings')
            ->groupByRaw('DATE(completed_at)')
            ->toBase()->get()
            ->map(fn ($r) => ['date' => (string) $r->date, 'jobs' => (int) $r->jobs, 'earnings' => round((float) $r->earnings, 2)])
            ->all();

        $direct = round((float) $row->direct, 2);
        $wallet = round((float) $row->wallet, 2);

        return [
            'from' => $from?->toIso8601String(),
            'jobs' => (int) $row->jobs,
            'direct' => $direct,
            'wallet' => $wallet,
            'total' => round($direct + $wallet, 2),
            // งานที่จบแล้วแต่ไม่ได้ตกลงราคาในระบบ → ยอดรวมจะน้อยกว่าที่ได้จริง ต้องบอกบนหน้า
            'unpriced' => (int) $row->unpriced,
            'daily' => $daily,
        ];
    }

    /** งานที่จบแล้วในช่วงนี้ */
    public function completed(ServiceProvider $provider, string $period): Builder
    {
        $from = $this->start($period);

        return ServiceBooking::query()
            ->where('provider_id', $provider->id)
            ->where('status', 'completed')
            ->when($from, fn (Builder $q) => $q->where('completed_at', '>=', $from));
    }

    private function start(string $period): ?Carbon
    {
        return match ($period) {
            'today' => now()->startOfDay(),
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            default => null,
        };
    }
}
