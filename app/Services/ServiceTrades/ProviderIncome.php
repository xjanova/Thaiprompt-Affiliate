<?php

namespace App\Services\ServiceTrades;

use App\Models\EscrowPayment;
use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * รายได้ของผู้รับงานช่างและบริการ
 *
 * เงินมาได้สองทาง ต้องแยกให้เห็นเสมอ:
 * - direct  ค่างานที่ตกลงกันแล้วเก็บจากลูกค้าเองเต็มจำนวน (agreed_price — ไม่ผ่านระบบ)
 * - wallet  เข้ากระเป๋าเงินส่วนตัว: ค่างานที่ลูกค้าจ่ายผ่านแพลตฟอร์มหลังหัก GP (escrow_payments.payee_amount) และงานรุ่นเดิม (provider_earnings)
 * งานที่จ่ายผ่านแพลตฟอร์มไม่นับ agreed_price ซ้ำ · เงินยังพักอยู่ = held (ยังไม่ใช่รายได้)
 */
class ProviderIncome
{
    public const PERIODS = ['today' => 'วันนี้', 'week' => 'สัปดาห์นี้', 'month' => 'เดือนนี้', 'all' => 'ทั้งหมด'];

    private const DIRECT = 'CASE WHEN job_pay.id IS NULL THEN COALESCE(service_bookings.agreed_price, 0) ELSE 0 END';

    private const WALLET = '(COALESCE(service_bookings.provider_earnings, 0) + COALESCE(job_pay.payee_amount, 0))';

    /**
     * @return array{from: ?string, jobs: int, direct: float, wallet: float, held: float, total: float, unpriced: int, daily: array<int, array{date: string, jobs: int, earnings: float}>}
     */
    public function summary(ServiceProvider $provider, string $period): array
    {
        return $this->since($provider, $this->start($period));
    }

    /**
     * สรุปรายได้ตั้งแต่ $from (null = ตั้งแต่เริ่มรับงาน ไม่มีรายวัน)
     *
     * @return array{from: ?string, jobs: int, direct: float, wallet: float, held: float, total: float, unpriced: int, daily: array<int, array{date: string, jobs: int, earnings: float, wallet: float}>}
     */
    public function since(ServiceProvider $provider, ?Carbon $from): array
    {
        $row = $this->withPayments($provider, $from)
            ->selectRaw('COUNT(*) as jobs, COALESCE(SUM('.self::DIRECT.'), 0) as direct, COALESCE(SUM('.self::WALLET.'), 0) as wallet')
            ->selectRaw('COALESCE(SUM(CASE WHEN job_pay.status IN (?, ?) THEN job_pay.amount ELSE 0 END), 0) as held', EscrowPayment::OPEN)
            ->selectRaw('SUM(CASE WHEN service_bookings.fee_model = ? AND service_bookings.agreed_price IS NULL THEN 1 ELSE 0 END) as unpriced', ['call_fee'])
            ->toBase()->first();

        $daily = $from === null ? [] : $this->withPayments($provider, $from)
            ->selectRaw('DATE(service_bookings.completed_at) as date, COUNT(*) as jobs, COALESCE(SUM('.self::DIRECT.' + '.self::WALLET.'), 0) as earnings, COALESCE(SUM('.self::WALLET.'), 0) as wallet')
            ->groupByRaw('DATE(service_bookings.completed_at)')
            ->toBase()->get()
            ->map(fn ($r) => ['date' => (string) $r->date, 'jobs' => (int) $r->jobs, 'earnings' => round((float) $r->earnings, 2), 'wallet' => round((float) $r->wallet, 2)])
            ->all();

        $direct = round((float) $row->direct, 2);
        $wallet = round((float) $row->wallet, 2);

        return [
            'from' => $from?->toIso8601String(),
            'jobs' => (int) $row->jobs,
            'direct' => $direct,
            'wallet' => $wallet,
            // ค่างานของงานที่จบแล้วแต่ลูกค้ายังไม่ยืนยันหรือทีมงานกำลังตรวจ (ยอดก่อนหัก GP)
            'held' => round((float) $row->held, 2),
            'total' => round($direct + $wallet, 2),
            // งานที่จบแล้วแต่ไม่ได้ตกลงราคาในระบบ → ยอดรวมจะน้อยกว่าที่ได้จริง ต้องบอกบนหน้า
            'unpriced' => (int) $row->unpriced,
            'daily' => $daily,
        ];
    }

    /** งานที่จบแล้วในช่วงนี้ */
    public function completed(ServiceProvider $provider, string $period): Builder
    {
        return $this->completedSince($provider, $this->start($period));
    }

    private function completedSince(ServiceProvider $provider, ?Carbon $from): Builder
    {
        return ServiceBooking::query()
            ->where('service_bookings.provider_id', $provider->id)
            ->where('service_bookings.status', 'completed')
            ->when($from, fn (Builder $q) => $q->where('service_bookings.completed_at', '>=', $from));
    }

    /**
     * ได้จากงานเดียวเท่าไร และมาทางไหน (แถวงานในหน้ารายได้)
     *
     * @return array{direct: float, wallet: float, held: float}
     */
    public static function ofJob(ServiceBooking $booking): array
    {
        $payment = $booking->jobPayment;

        return [
            'direct' => $payment ? 0.0 : round((float) $booking->agreed_price, 2),
            'wallet' => round((float) $booking->provider_earnings + (float) $payment?->payee_amount, 2),
            'held' => $payment?->isOpen() ? round((float) $payment->amount, 2) : 0.0,
        ];
    }

    /** ต่อกับเงินค่างานที่ยังพักหรือจ่ายแล้ว (คืนลูกค้าเต็มจำนวน open_key = null → นับเป็นจ่ายกันเอง) — ไม่เกิน 1 แถวต่องาน */
    private function withPayments(ServiceProvider $provider, ?Carbon $from): Builder
    {
        return $this->completedSince($provider, $from)->leftJoin('escrow_payments as job_pay', fn ($join) => $join
            ->on('job_pay.reference_id', '=', 'service_bookings.id')
            ->where('job_pay.kind', JobPayments::KIND)
            ->whereNotNull('job_pay.open_key'));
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
