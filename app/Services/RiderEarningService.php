<?php

namespace App\Services;

use App\Models\DeliveryHandover;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderFeeSplitPayout;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Rider\FailureReviewService;
use App\Services\Rider\RiderDepositService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * เคลียร์เงินของงานไรเดอร์ที่เสร็จแล้ว (เรียกซ้ำได้ ไม่จ่ายซ้ำ)
 *
 * งานจ่ายล่วงหน้า (cod_amount = 0):
 *   ผู้ซื้อจ่ายค่าส่งไว้กับแพลตฟอร์มแล้ว → เครดิต rider_earnings เข้าวอลเลตไรเดอร์ (deposit, ref 'rider_job')
 *   + บันทึก platform_fee เข้ากระเป๋าค่าธรรมเนียมแพลตฟอร์ม (sub_type 'rider_delivery_fee')
 *
 * งานเก็บเงินปลายทาง (cod_amount > 0):
 *   ไรเดอร์ถือเงินสด cod_amount (ค่าสินค้า + ค่าส่ง) ซึ่งรวมรายได้ของตัวเองแล้ว
 *   → หักวอลเลตไรเดอร์ (cod_amount − rider_earnings) ครั้งเดียว (fee, ref 'rider_job_cod')
 *   (ถ้าได้ติดลบ = แพลตฟอร์มต้องจ่ายเพิ่ม → deposit ส่วนต่าง ref 'rider_job')
 *   + บันทึก platform_fee เข้ากระเป๋าค่าธรรมเนียม หลังหักเงินไรเดอร์สำเร็จ
 *   ถ้ายอดวอลเลตไม่พอ (ไรเดอร์ถอนออกระหว่างวิ่ง) → ไม่หัก ไม่ปิด cod_settled_at
 *   แจ้งแอดมิน แล้ว rider:sweep-pending จะลองเคลียร์ซ้ำ
 *   หักสำเร็จ (cod_settled_at ถูกตั้ง) → เรียก onRiderCodSettled() ของออเดอร์ต้นทาง ให้ตั้งจ่ายแล้ว
 *   (ออเดอร์ COD จะไม่ถูกแบ่งเงินให้ร้าน/จ่าย cashback จนกว่าเงินจะเข้าระบบจริง)
 *   ระหว่างมีภาระ COD ค้าง: ถอน/โอนเงินออกเกินส่วนที่ไม่ติดภาระไม่ได้ (RiderJob::codReserveForUser)
 *
 * ทุกกรณี: นับ completed_jobs + total_earnings ของไรเดอร์ครั้งเดียว (earnings_settled_at)
 *
 * 🛡️ (2026-12-17) เปิดผ่อนเงินประกันจากค่าวิ่ง → หักงวดหนึ่งตอนนับรายได้ของงาน (ครั้งเดียวต่องาน)
 *    กติกาทั้งหมดอยู่ที่ RiderDepositService · ปิดอยู่เป็นค่าเริ่มต้น
 */
class RiderEarningService
{
    public const REF_EARNING = 'rider_job';

    public const REF_COD = 'rider_job_cod';

    public const PLATFORM_SUB_TYPE = 'rider_delivery_fee';

    /** 🛵 (2026-12-19 ข้อ 9) ค่าวิ่งครึ่งหนึ่งของงานที่ล้มหลังรับของ — รายการกระเป๋าไรเดอร์ */
    public const REF_FAILED_HALF = 'rider_job_failed_half';

    /** แพลตฟอร์มจ่ายค่าวิ่งครึ่งหนึ่งให้ไรเดอร์ (เงินออกจากกระเป๋า fee) */
    public const PLATFORM_FAILED_HALF = 'rider_failed_half_fee';

    /** ส่วนที่หักคืนจากเงินคืนลูกค้า (งานล้มฝั่งลูกค้า) กลับเข้ากระเป๋า fee */
    public const PLATFORM_FAILED_HALF_RECOVERED = 'rider_failed_half_recovered';

    /** จ่ายค่าวิ่งครึ่งหนึ่งเฉพาะงานที่ล้มตั้งแต่วันที่นี้ (migration ตั้งตอนเปิดใช้) — ไม่ย้อนจ่ายงานเก่า */
    public const SETTING_FAILED_HALF_SINCE = 'rider.failed_half_fee_since';

    /** ตำแหน่งที่ rider:sweep-pending ลองเคลียร์เงินถึงรอบที่แล้ว (วนรอบ ไม่ให้งานที่เคลียร์ไม่ได้ขวางคิว) */
    public const SWEEP_CURSOR_UNSETTLED = 'rider_settle_sweep_cursor:unsettled';

    public const SWEEP_CURSOR_FAILED_HALF = 'rider_settle_sweep_cursor:failed_half';

    public function __construct(
        private readonly WalletService $wallets,
        private readonly RiderNotificationService $notifier,
        private readonly RiderDepositService $deposits,
    ) {}

    /**
     * เคลียร์เงินของงาน (idempotent — เรียกกี่ครั้งก็ได้ผลเท่าเดิม)
     *
     * 🔔 (2026-10-16) เงินเข้าวอลเลตไรเดอร์จริงในรอบนี้ → แจ้งไรเดอร์ (push เข้าแอปผ่าน NotificationService) ครั้งเดียวต่องาน
     *
     * @param  bool  $notifyRider  false = ผู้เรียกแจ้งไรเดอร์เองแล้ว (สแกนส่งมอบ: "ส่งมอบสำเร็จ รายได้ ฿X เข้ากระเป๋าแล้ว")
     * @return bool true = รอบนี้เครดิตเงินเข้าวอลเลตไรเดอร์
     */
    public function settle(RiderJob $job, bool $notifyRider = true): bool
    {
        $codShortfall = null;
        $credited = null;
        $depositTaken = 0.0;

        DB::transaction(function () use ($job, &$codShortfall, &$credited, &$depositTaken) {
            // งาน COD เคลียร์แล้วเรียก onRiderCodSettled ที่ล็อกออเดอร์ → ล็อกออเดอร์ก่อนงาน กัน deadlock กับการยกเลิก/คืนเงิน
            if (round((float) $job->cod_amount, 2) > 0 && $job->cod_settled_at === null) {
                $job->lockSourceForUpdate();
            }

            /** @var RiderJob|null $locked */
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== 'completed' || ! $locked->rider_id) {
                return;
            }

            /** @var Rider|null $rider */
            $rider = Rider::withTrashed()->whereKey($locked->rider_id)->lockForUpdate()->first();
            // withTrashed: ไรเดอร์ที่ลบบัญชี (soft delete) ยังต้องเคลียร์เงิน COD ได้ ไม่งั้น sweep ล้มทุกนาทีและเงินหายถาวร
            $user = $rider ? User::withTrashed()->find($rider->user_id) : null;

            if (! $rider || ! $user) {
                Log::error('RiderEarning: job has no rider user, cannot settle', ['job_id' => $locked->id]);

                return;
            }

            $wallet = $this->wallets->getOrCreateRiderWallet($user);

            // ไรเดอร์รอบ 2: โบนัสที่ร้านเติม (หักจากรายได้ร้านตอนแบ่งเงินแล้ว) จ่ายไรเดอร์เต็มจำนวน ในรายการเดียวกับค่าส่ง
            $bonus = $this->bonusFor($locked);
            $earnings = round((float) $locked->rider_earnings + $bonus, 2);
            $cod = round((float) $locked->cod_amount, 2);
            $platformFee = round((float) $locked->platform_fee, 2);

            // 🛵 (2026-12-19 ข้อ 9) งานเคยล้มแล้วได้ค่าวิ่งครึ่งหนึ่ง ภายหลังแอดมินปล่อยเงินเป็นส่งสำเร็จ
            //    → จ่ายเพิ่มเฉพาะส่วนที่เหลือ (ไม่จ่ายซ้ำ) และคืนเงินครึ่งหนึ่งที่แพลตฟอร์มออกไว้กลับกระเป๋า fee
            $halfPaid = $this->failedHalfPaid($locked);
            if ($halfPaid > 0) {
                $this->recoverFailedHalfOnce($locked, $halfPaid);
            }

            $moneyDone = true;
            $codJustSettled = false;

            if ($cod > 0) {
                if ($locked->cod_settled_at === null) {
                    $net = round($cod - ($earnings - $halfPaid), 2);

                    if ($net > 0) {
                        $moneyDone = $this->debitCod($wallet, $locked, $net, $codShortfall);
                    } elseif ($net < 0) {
                        if ($this->creditOnce($wallet, $locked, round(-$net, 2), 'ค่าส่งไรเดอร์ (ส่วนต่าง COD) งาน #'.$locked->job_number)) {
                            $credited = ['amount' => round(-$net, 2), 'bonus' => 0.0, 'user_id' => (int) $user->id];
                        }
                    }

                    if ($moneyDone) {
                        $locked->cod_settled_at = now();
                        $codJustSettled = true;
                    }
                }
            } elseif (round($earnings - $halfPaid, 2) > 0) {
                $paid = $this->creditOnce(
                    $wallet,
                    $locked,
                    round($earnings - $halfPaid, 2),
                    'ค่าส่งไรเดอร์ งาน #'.$locked->job_number.($bonus > 0 ? ' (รวม'.($locked->job_type === \App\Models\BrandErrand::JOB_TYPE ? 'ทิปจากผู้ซื้อ' : 'โบนัสจากร้าน').' ฿'.number_format($bonus, 2).')' : ''),
                    $bonus
                );

                if ($paid) {
                    $credited = ['amount' => round($earnings - $halfPaid, 2), 'bonus' => $bonus, 'user_id' => (int) $user->id];
                }
            }

            // ค่าธรรมเนียมแพลตฟอร์ม: จ่ายล่วงหน้า = มีเงินแล้ว / COD = หลังหักเงินไรเดอร์สำเร็จ
            if ($platformFee > 0 && ($cod <= 0 || $locked->cod_settled_at !== null)) {
                $this->recordPlatformFeeOnce($locked, $platformFee);
            }

            // สถิติไรเดอร์ นับครั้งเดียวต่องาน
            // 🔒 COD ที่หักเงินไรเดอร์ยังไม่สำเร็จ ($moneyDone = false) ยังไม่นับรายได้ — เดิมบวกเต็มจำนวนทั้งที่ไม่ได้เครดิต
            //    sweep จะเรียกซ้ำเมื่อเคลียร์ COD สำเร็จ แล้วค่อยนับ (earnings_settled_at กันนับซ้ำ)
            if ($locked->earnings_settled_at === null && $moneyDone) {
                $rider->increment('completed_jobs');
                $rider->increment('total_earnings', round($earnings + (float) $locked->carry_fee, 2)); // ค่าหิ้วจ่ายแยกที่ BrandErrandService
                $locked->earnings_settled_at = now();

                // 🛡️ ผ่อนเงินประกันจากค่าวิ่ง (ปิด = ไม่ทำอะไร) — หักไม่ได้ก็ไม่ทำให้การจ่ายค่าส่งล้ม
                $depositTaken = $this->deposits->collectFromJob($rider, $wallet, $locked, $earnings);

                // โบนัสที่จ่ายจริงมาจากออเดอร์ (งานเก่าที่ไม่ได้คัดลอกค่าไว้) → บันทึกลงงาน
                // ให้หน้ารายได้ (summary) รวมยอดได้ตรงกับเงินที่เข้ากระเป๋า โดยไม่ต้องเปิดออเดอร์ทีละใบ
                if ($bonus > 0 && round((float) $locked->shop_bonus, 2) <= 0) {
                    $locked->shop_bonus = $bonus;
                }
            }

            $locked->save();

            // เงิน COD เข้าระบบแล้วจริง → แจ้งออเดอร์ต้นทางให้ตั้งจ่ายแล้ว (ใน transaction เดียวกัน)
            // ล้ม = rollback ทั้งการเคลียร์เงิน แล้ว sweep ลองใหม่ (ไม่มีทางที่เงินเข้าแต่ออเดอร์ไม่รู้)
            if ($codJustSettled) {
                $this->notifySourceCodSettled($locked);
            }
        });

        if ($codShortfall !== null) {
            $this->notifyCodShortfall($job, $codShortfall);
        }

        if ($credited !== null && $notifyRider) {
            $this->notifyEarningCredited($job, $credited['user_id'], $credited['amount'], $credited['bonus'], $depositTaken);
        }

        return $credited !== null;
    }

    /**
     * สรุปรายได้ไรเดอร์ตามช่วงเวลา (ใช้กับ GET /api/v1/rider/earnings)
     *
     * @param  string  $period  today|week|month|all
     * @return array{period: string, from: ?string, to: string, pending_release_amount: float, pending_release_jobs: int, completed_jobs: int, gross_earnings: float, delivery_earnings: float, shop_bonus_earnings: float, cod_jobs: int, cod_collected: float, cod_remitted: float, unsettled_jobs: int, wallet_balance: float, total_earnings_all_time: float, failed_half_total: float, failed_half_jobs: int, daily: array<int, array{date: string, jobs: int, earnings: float}>}
     */
    public function summary(Rider $rider, string $period = 'today'): array
    {
        $period = in_array($period, ['today', 'week', 'month', 'all'], true) ? $period : 'today';
        $from = match ($period) {
            'today' => now()->startOfDay(),
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            default => null,
        };

        $base = RiderJob::query()
            ->where('rider_id', $rider->id)
            ->where('status', 'completed')
            ->when($from, fn ($q) => $q->where('completed_at', '>=', $from));

        $rows = (clone $base)->get(['id', 'completed_at', 'rider_earnings', 'shop_bonus', 'carry_fee', 'cod_amount']);

        // รวมเป็นสตางค์ (จำนวนเต็ม) — บวกทศนิยมทีละงานแล้วเศษเพี้ยนสะสมได้
        $deliveryCents = 0;
        $bonusCents = 0;
        $carryCents = 0;
        $daily = [];
        foreach ($rows as $row) {
            $jobDelivery = self::cents($row->rider_earnings);
            $jobBonus = self::cents(self::storedBonus($row));
            $deliveryCents += $jobDelivery;
            $bonusCents += $jobBonus;
            $jobCarry = self::cents($row->carry_fee);
            $carryCents += $jobCarry;

            if ($period === 'all') {
                continue;
            }

            $date = $row->completed_at?->toDateString() ?? now()->toDateString();
            $daily[$date] ??= ['date' => $date, 'jobs' => 0, 'cents' => 0];
            $daily[$date]['jobs']++;
            // รายได้ต่อวัน = ส่วนแบ่งค่าส่ง + โบนัสจากร้าน + ค่าหิ้ว (ยอดเดียวกับที่เข้ากระเป๋า)
            $daily[$date]['cents'] += $jobDelivery + $jobBonus + $jobCarry;
        }
        ksort($daily);
        $daily = array_map(fn (array $day) => [
            'date' => $day['date'],
            'jobs' => $day['jobs'],
            'earnings' => round($day['cents'] / 100, 2),
        ], $daily);

        $codRemitted = 0.0;
        $user = User::find($rider->user_id);
        if ($user) {
            $walletIds = self::riderWalletIds((int) $user->id);
            if ($walletIds !== []) {
                $codRemitted = round((float) WalletTransaction::whereIn('wallet_id', $walletIds)
                    ->where('reference_type', self::REF_COD)
                    ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
                    ->sum('amount'), 2);
            }
        }

        $unsettled = RiderJob::query()
            ->where('rider_id', $rider->id)
            ->where('status', 'completed')
            ->where(function ($q) {
                $q->whereNull('earnings_settled_at')
                    ->orWhere(function ($q2) {
                        $q2->where('cod_amount', '>', 0)->whereNull('cod_settled_at');
                    });
            })
            ->count();

        // ไรเดอร์รอบ 2: งานที่วางของแล้วรอปลดเงิน (ยังไม่เข้ากระเป๋า — ไม่จำกัดช่วงเวลา)
        $awaiting = RiderJob::query()
            ->where('rider_id', $rider->id)
            ->where('status', RiderJob::STATUS_AWAITING_RELEASE)
            ->get(['id', 'rider_earnings', 'shop_bonus', 'carry_fee', 'source_type', 'source_id']);

        [$failedHalfTotal, $failedHalfJobs] = $this->failedHalfSummary($rider, $from);

        return [
            'period' => $period,
            'from' => $from?->toIso8601String(),
            'to' => now()->toIso8601String(),
            'pending_release_amount' => round((float) $awaiting->sum(fn (RiderJob $job) => (float) $job->rider_earnings + $this->bonusFor($job) + (float) $job->carry_fee), 2),
            'pending_release_jobs' => $awaiting->count(),
            'completed_jobs' => $rows->count(),
            // gross_earnings = ทุกบาทที่ไรเดอร์ได้ในช่วงนี้ (ส่วนแบ่งค่าส่ง + โบนัสจากร้าน + ค่าหิ้ว) — ตรงกับเงินเข้ากระเป๋าและ total_earnings
            // (เดิมนับเฉพาะส่วนแบ่งค่าส่ง → หน้ารายได้โชว์น้อยกว่าที่ได้จริงทุกงานที่ร้านเติมโบนัส)
            'gross_earnings' => round(($deliveryCents + $bonusCents + $carryCents) / 100, 2),
            'delivery_earnings' => round($deliveryCents / 100, 2),
            'shop_bonus_earnings' => round($bonusCents / 100, 2),
            'carry_fee_earnings' => round($carryCents / 100, 2),
            'cod_jobs' => $rows->filter(fn ($r) => (float) $r->cod_amount > 0)->count(),
            'cod_collected' => round((float) $rows->sum(fn ($r) => (float) $r->cod_amount), 2),
            'cod_remitted' => $codRemitted,
            'unsettled_jobs' => $unsettled,
            'wallet_balance' => $rider->walletBalance(),
            'total_earnings_all_time' => round((float) $rider->total_earnings, 2),
            // 🛵 (2026-12-23) ค่าวิ่งครึ่งหนึ่งจากงานที่ส่งไม่สำเร็จ — เข้ากระเป๋าแล้ว แยกบรรทัด ไม่รวมใน gross/total ด้านบน
            'failed_half_total' => $failedHalfTotal,
            'failed_half_jobs' => $failedHalfJobs,
            'daily' => array_values($daily),
        ];
    }

    /**
     * ค่าวิ่งครึ่งหนึ่งที่ไรเดอร์ได้รับในช่วงนี้ (อ่านจากรายการกระเป๋าจริง)
     *
     * งานที่ภายหลังปิดเป็นส่งสำเร็จไม่นับ — เงินครึ่งนั้นรวมอยู่ในรายได้เต็มของงาน (gross_earnings) แล้ว นับอีกจะซ้ำ
     *
     * @return array{0: float, 1: int} [ยอดรวม, จำนวนงาน]
     */
    private function failedHalfSummary(Rider $rider, ?\Illuminate\Support\Carbon $from): array
    {
        $walletIds = self::riderWalletIds((int) $rider->user_id);
        if ($walletIds === []) {
            return [0.0, 0];
        }

        $rows = WalletTransaction::query()
            ->whereIn('wallet_id', $walletIds)
            ->where('reference_type', self::REF_FAILED_HALF)
            ->where('type', 'deposit')
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->get(['reference_id', 'amount']);

        if ($rows->isEmpty()) {
            return [0.0, 0];
        }

        $completed = RiderJob::withTrashed()
            ->whereIn('id', $rows->pluck('reference_id')->unique()->all())
            ->where('status', 'completed')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $kept = $rows->reject(fn ($row) => in_array((int) $row->reference_id, $completed, true));

        return [
            round($kept->sum(fn ($row) => self::cents($row->amount)) / 100, 2),
            $kept->pluck('reference_id')->unique()->count(),
        ];
    }

    /**
     * งานที่เสร็จแล้วแต่ยังเคลียร์เงินไม่ครบ (ให้ sweep ลองใหม่)
     *
     * @return \Illuminate\Support\Collection<int, RiderJob>
     */
    public function unsettledJobs(int $limit = 50)
    {
        $query = RiderJob::query()
            ->where('status', 'completed')
            ->whereNotNull('rider_id')
            ->where(function ($q) {
                $q->whereNull('earnings_settled_at')
                    ->orWhere(function ($q2) {
                        $q2->where('cod_amount', '>', 0)->whereNull('cod_settled_at');
                    });
            });

        return $this->rotatingWindow($query, self::SWEEP_CURSOR_UNSETTLED, $limit);
    }

    /**
     * 🛵 (เจ้าของตัดสิน 2026-12-19 ข้อ 9) จ่ายค่าวิ่งครึ่งหนึ่งของงานที่ล้มหลังรับของแล้ว (ครั้งเดียวต่องาน)
     *
     * เงินออกจากกระเป๋า fee แพลตฟอร์มก่อน · งานล้มฝั่งลูกค้า → ตอนคืนเงินออเดอร์หักส่วนนี้จากเงินคืนลูกค้ากลับเข้ากระเป๋า fee
     * (withheldFromRefund) · กระเป๋า fee ไม่พอ → ยังไม่จ่าย รอ rider:sweep-pending ลองใหม่
     *
     * @return bool true = รอบนี้จ่ายเข้ากระเป๋าไรเดอร์
     */
    public function settleFailed(RiderJob $job): bool
    {
        $credited = null;

        DB::transaction(function () use ($job, &$credited) {
            $credited = null; // ลองใหม่หลังชนล็อก → เริ่มใหม่

            /** @var RiderJob|null $locked */
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->first();
            // 🛡️ (2026-12-27) จ่ายเฉพาะงานที่ตรวจหลักฐานแล้วอนุมัติ — รอตัดสิน/ไม่อนุมัติ/ไม่เคยตรวจ = ไม่จ่าย
            if (! $locked || ! self::failedHalfFeeApplies($locked)
                || $locked->failure_review_status !== FailureReviewService::APPROVED) {
                return;
            }

            $half = $locked->failedHalfFee();
            $rider = Rider::withTrashed()->find($locked->rider_id);
            $user = $rider ? User::withTrashed()->find($rider->user_id) : null;
            if ($half <= 0 || ! $user) {
                return;
            }

            if (WalletTransaction::where('reference_type', self::REF_FAILED_HALF)->where('reference_id', $locked->id)->exists()) {
                return;
            }

            $fee = PlatformWallet::getFeeWallet();
            if ((float) $fee->fresh()->balance < $half) {
                Log::warning('RiderEarning: fee wallet short for failed-job half fee, will retry', ['job_id' => $locked->id, 'amount' => $half]);

                return;
            }

            $fee->deductFunds($half, self::PLATFORM_FAILED_HALF, self::REF_EARNING, (int) $locked->id, [
                'job_number' => $locked->job_number,
                'failure_reason' => $locked->failure_reason,
                'customer_fault' => $locked->failedByCustomer(),
            ]);

            $this->wallets->deposit(
                $this->wallets->getOrCreateRiderWallet($user),
                $half,
                'ค่าวิ่งครึ่งหนึ่ง งานส่งไม่สำเร็จ #'.$locked->job_number,
                self::REF_FAILED_HALF,
                (int) $locked->id,
                [
                    'job_number' => $locked->job_number,
                    'kind' => 'rider_failed_half_fee',
                    'failure_reason' => $locked->failure_reason,
                    'source_type' => $locked->source_type,
                    'source_id' => $locked->source_id,
                ]
            );

            $credited = ['user_id' => (int) $user->id, 'amount' => $half];
        }, \App\Support\TransactionGuard::ATTEMPTS);

        if ($credited !== null) {
            try {
                $this->notifier->notifyUser(
                    $credited['user_id'],
                    'rider_earning',
                    '💰 ค่าวิ่งครึ่งหนึ่ง ฿'.number_format($credited['amount'], 2).' เข้ากระเป๋าไรเดอร์แล้ว',
                    'งาน #'.$job->job_number.' ส่งไม่สำเร็จหลังรับของแล้ว ได้ค่าวิ่งครึ่งหนึ่ง',
                    ['type' => 'rider_earning', 'event' => 'failed_half_fee', 'job_id' => (int) $job->id, 'amount' => $credited['amount'], 'screen' => 'rider'],
                );
            } catch (\Throwable $e) {
                Log::warning('RiderEarning: notify failed half fee failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
            }
        }

        return $credited !== null;
    }

    /**
     * ค่าวิ่งครึ่งหนึ่งที่จ่ายให้งานนี้ไปแล้ว (0 = ยังไม่เคยจ่าย)
     */
    public function failedHalfPaid(RiderJob $job): float
    {
        return round((float) WalletTransaction::where('reference_type', self::REF_FAILED_HALF)
            ->where('reference_id', $job->id)
            ->where('type', 'deposit')
            ->sum('amount'), 2);
    }

    /**
     * งานที่ได้ค่าวิ่งครึ่งหนึ่งแล้วกลายเป็นส่งสำเร็จ → เงินครึ่งหนึ่งที่แพลตฟอร์มออกไว้กลับเข้ากระเป๋า fee (ครั้งเดียว)
     * ถ้าเคยหักคืนจากเงินคืนลูกค้าไปแล้ว ไม่บันทึกซ้ำ
     */
    private function recoverFailedHalfOnce(RiderJob $job, float $amount): void
    {
        $exists = PlatformTransaction::where('source_type', self::REF_EARNING)
            ->where('source_id', $job->id)
            ->where('sub_type', self::PLATFORM_FAILED_HALF_RECOVERED)
            ->exists();
        if ($exists) {
            return;
        }

        PlatformWallet::getFeeWallet()->addFunds($amount, self::PLATFORM_FAILED_HALF_RECOVERED, self::REF_EARNING, (int) $job->id, [
            'job_number' => $job->job_number,
            'reason' => 'released_after_failed',
        ]);
    }

    /**
     * งานนี้เข้าเกณฑ์ค่าวิ่งครึ่งหนึ่งไหม (ล้มหลังรับของ + ล้มหลังวันเปิดใช้)
     */
    public static function failedHalfFeeApplies(RiderJob $job): bool
    {
        if ($job->failedHalfFee() <= 0 || $job->failed_at === null) {
            return false;
        }

        $since = self::failedHalfSince();

        return $since !== null && $job->failed_at->gte($since);
    }

    /**
     * ข้อความบอกไรเดอร์/แอดมินว่าค่าวิ่งครึ่งหนึ่งอยู่ขั้นไหน ตามผลตรวจหลักฐาน (null = งานนี้ไม่เข้าเกณฑ์)
     *
     * ใช้แทนข้อความเดิม "งานนี้ไม่มีรายได้ค่าส่ง" / "ทีมงานจะติดต่อเรื่องค่าวิ่ง" / "กรุณาตรวจสอบค่าวิ่งให้ไรเดอร์"
     * ที่ขัดกับการจ่ายอัตโนมัติ (rider:sweep-pending → settleFailed) และชวนแอดมินจ่ายซ้ำ
     */
    public static function failedHalfFeeNotice(RiderJob $job): ?string
    {
        if (! self::failedHalfFeeApplies($job)) {
            return null;
        }

        return FailureReviewService::riderNotice($job);
    }

    private static function failedHalfSince(): ?\Illuminate\Support\Carbon
    {
        $raw = \App\Models\Setting::get(self::SETTING_FAILED_HALF_SINCE);
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ค่าวิ่งครึ่งหนึ่งที่ต้องหักจากเงินคืนลูกค้าของออเดอร์ (เฉพาะงานล้มฝั่งลูกค้า) — ไม่เกิน $refundable
     *
     * บันทึกเงินกลับเข้ากระเป๋า fee ครั้งเดียวต่องาน · เรียกซ้ำได้ผลเท่าเดิม (คืนยอดที่หักเสมอ ให้ยอดคืนลูกค้าคงที่)
     * เรียกภายใต้ล็อกออเดอร์ของผู้เรียก (คืนเงินร้านค้า/ตลาดไทยพร้อม)
     *
     * 🛡️ (2026-12-22) คุ้มครองลูกค้า 2 ข้อ (ส่วนที่ไม่หักจากลูกค้า = แพลตฟอร์มออกเอง ไรเดอร์ได้เงินเท่าเดิม):
     *   - ส่งไม่สำเร็จกี่รอบก็หักรวมกันไม่เกินค่าส่งหนึ่งเที่ยว (เดิม 3 รอบหัก 25.20 ทั้งที่ค่าส่ง 21)
     *   - ไรเดอร์กดว่าเป็นความผิดลูกค้าทั้งที่ GPS บอกว่ายังไม่ได้ไปถึงแถวจุดส่ง และไม่มีรูปหลักฐาน → ไม่หัก
     */
    public function withheldFromRefund(\Illuminate\Database\Eloquent\Model $source, float $refundable): float
    {
        $left = round(max(0.0, $refundable), 2);
        $withheld = 0.0;

        $jobs = RiderJob::forSource($source)
            ->where('status', 'failed')
            ->whereIn('failure_reason', RiderJob::CUSTOMER_FAULT_REASONS)
            ->whereNotNull('picked_up_at')
            ->orderBy('id')
            ->get();

        // เพดานรวมทั้งออเดอร์ = ค่าส่งหนึ่งเที่ยว
        $left = round(min($left, max(0.0, (float) $jobs->max(fn (RiderJob $job) => (float) $job->total_fee))), 2);

        foreach ($jobs as $job) {
            if (! self::failedHalfFeeApplies($job) || $left <= 0) {
                continue;
            }
            // เคยหักไปแล้ว = คงยอดเดิม (ผลตรวจเปลี่ยนทีหลังต้องไม่ทำให้ยอดคืนลูกค้าขยับ)
            if (FailureReviewService::withheldFor($job) <= 0 && ! $this->mayWithhold($job)) {
                continue;
            }

            $take = round(min($job->failedHalfFee(), $left), 2);
            if ($take <= 0) {
                continue;
            }

            $recorded = PlatformTransaction::where('source_type', self::REF_EARNING)
                ->where('source_id', $job->id)
                ->where('sub_type', self::PLATFORM_FAILED_HALF_RECOVERED)
                ->exists();
            if (! $recorded) {
                PlatformWallet::getFeeWallet()->addFunds($take, self::PLATFORM_FAILED_HALF_RECOVERED, self::REF_EARNING, (int) $job->id, [
                    'job_number' => $job->job_number,
                    'source_type' => $job->source_type,
                    'source_id' => $job->source_id,
                ]);
            }

            $withheld += $take;
            $left = round($left - $take, 2);
        }

        return round($withheld, 2);
    }

    /**
     * 🛡️ (2026-12-27) หักจากลูกค้าได้เฉพาะเมื่อหลักฐานครบ หรือแอดมินตัดสินให้หัก — รอตัดสิน/ไม่อนุมัติ = ไม่หัก
     */
    private function mayWithhold(RiderJob $job): bool
    {
        if ($job->failure_customer_fault !== null) {
            return $job->failure_customer_fault
                && in_array($job->failure_review_status, [FailureReviewService::EVIDENCE_OK, FailureReviewService::APPROVED], true);
        }

        if (in_array($job->failure_review_status, [FailureReviewService::PENDING, FailureReviewService::REJECTED], true)) {
            return false;
        }

        // งานก่อนมีการตรวจหลักฐาน → กติกาเดิม (เทียบ GPS)
        return ! ($job->failure_gps_far ?? $this->customerFaultContradictedByGps($job));
    }

    /** ห่างจุดส่งเกินกี่เมตรถือว่า "ยังไม่ได้ไปถึงแถวจุดส่ง" (เผื่อหมุดคลาดเคลื่อน/ที่อยู่ผิด) */
    public const CUSTOMER_FAULT_MAX_DISTANCE_M = 1000;

    /** พิกัดต้องไม่เก่ากว่ากี่นาทีก่อนกดส่งไม่สำเร็จ จึงใช้เป็นหลักฐานได้ */
    public const CUSTOMER_FAULT_GPS_FRESH_MINUTES = 10;

    /**
     * 🛡️ (2026-12-22) ไรเดอร์แจ้งว่าส่งไม่สำเร็จเพราะลูกค้า แต่หลักฐานตำแหน่งขัดกันไหม
     *
     * true เฉพาะเมื่อครบทุกข้อ (ไม่ครบ = เชื่อตามที่แจ้ง ตามกติกาเจ้าของ 2026-12-19 ข้อ 9):
     *   - ไม่ได้แนบรูปหลักฐาน และไม่เคยถ่ายรูปที่จุดส่ง
     *   - มีพิกัดสดก่อนกด (GPS ไม่ได้ปิดอยู่)
     *   - ตลอดเที่ยวตั้งแต่รับของ ไม่มีพิกัดไหนเข้าใกล้จุดส่งเลย (ไปถึงแล้วขี่กลับร้านค่อยกด = ไปมาแล้วจริง)
     *
     * เรียกครั้งเดียวตอนงานล้ม แล้วเก็บผลไว้ที่ rider_jobs.failure_gps_far
     */
    public function customerFaultContradictedByGps(RiderJob $job): bool
    {
        if (filled($job->failure_proof_image) || $job->failed_at === null || $job->picked_up_at === null
            || $job->delivery_latitude === null || $job->delivery_longitude === null) {
            return false;
        }

        $wasAtDoor = DeliveryHandover::where('rider_job_id', $job->id)
            ->where(fn ($q) => $q->whereNotNull('arrival_photo_at')->orWhereNotNull('waited_photo_at'))
            ->exists();
        if ($wasAtDoor) {
            return false;
        }

        $freshSince = $job->failed_at->copy()->subMinutes(self::CUSTOMER_FAULT_GPS_FRESH_MINUTES);
        $hasFresh = false;
        $nearest = null;

        // พิกัดของคนขับเอง (ไม่กรองด้วย job_id — ไปถึงจุดส่งจริงนับทั้งนั้น) · เผื่อความคลาดเคลื่อนของ GPS ให้ไรเดอร์
        $points = RiderLocation::where('rider_id', $job->rider_id)
            ->whereBetween('recorded_at', [$job->picked_up_at->min($freshSince), $job->failed_at])
            ->toBase()
            ->get(['latitude', 'longitude', 'accuracy', 'recorded_at']);
        foreach ($points as $point) {
            $hasFresh = $hasFresh || $freshSince->lte($point->recorded_at);
            $meters = DeliveryFeeCalculator::haversineKm(
                (float) $point->latitude,
                (float) $point->longitude,
                (float) $job->delivery_latitude,
                (float) $job->delivery_longitude
            ) * 1000 - max(0.0, (float) $point->accuracy);
            $nearest = $nearest === null ? $meters : min($nearest, $meters);
        }

        if (! $hasFresh || $nearest === null || $nearest <= self::CUSTOMER_FAULT_MAX_DISTANCE_M) {
            return false;
        }

        Log::warning('RiderEarning: customer-fault failure contradicted by GPS, half fee not charged to customer', [
            'job_id' => $job->id,
            'rider_id' => $job->rider_id,
            'reason' => $job->failure_reason,
            'nearest_m' => (int) round($nearest),
        ]);

        return true;
    }

    /**
     * งานที่ล้มหลังรับของแต่ยังไม่ได้จ่ายค่าวิ่งครึ่งหนึ่ง (ให้ sweep ตามจ่าย)
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, RiderJob>
     */
    public function unpaidFailedJobs(int $limit = 50)
    {
        $since = self::failedHalfSince();
        if ($since === null) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        $query = RiderJob::query()
            ->where('status', 'failed')
            ->whereNotNull('rider_id')
            ->whereNotNull('picked_up_at')
            ->where('rider_earnings', '>', 0)
            ->where('failed_at', '>=', $since)
            ->where('failure_review_status', FailureReviewService::APPROVED)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('wallet_transactions')
                    ->where('wallet_transactions.reference_type', self::REF_FAILED_HALF)
                    ->whereColumn('wallet_transactions.reference_id', 'rider_jobs.id');
            });

        return $this->rotatingWindow($query, self::SWEEP_CURSOR_FAILED_HALF, $limit);
    }

    /**
     * ดึงงานทีละช่วงแบบวนรอบ (เรียงตาม id ต่อจากรอบก่อน แล้ววนกลับต้นคิว)
     *
     * เดิมเรียงงานเก่าสุดก่อนแล้วตัด limit · งานที่เคลียร์ไม่ได้ถาวร (COD ไม่พอแล้วไรเดอร์เลิกวิ่ง / กระเป๋าถูกระงับ /
     * บัญชีผู้ใช้หาย) ค้างหัวคิวตลอด → ครบ limit เมื่อไหร่ งานใหม่ที่เคลียร์ไม่ผ่านรอบแรกจะไม่ถูกลองใหม่อีกเลย
     * (ไรเดอร์ไม่ได้เงิน · COD ค้างจนรับงาน COD ไม่ได้ · ออเดอร์ COD ไม่ถูกทำเป็นจ่ายแล้ว ร้านไม่ได้เงิน)
     * วนรอบ = ทุกงานถูกลองใหม่ภายในไม่กี่รอบ sweep แม้หัวคิวจะมีงานที่ไม่มีวันเคลียร์ได้
     *
     * @param  \Illuminate\Database\Eloquent\Builder<RiderJob>  $query
     * @return \Illuminate\Database\Eloquent\Collection<int, RiderJob>
     */
    private function rotatingWindow($query, string $cursorKey, int $limit)
    {
        $limit = max(1, $limit);
        $cursor = (int) Cache::get($cursorKey, 0);

        $rows = (clone $query)->where('rider_jobs.id', '>', $cursor)->orderBy('rider_jobs.id')->limit($limit)->get();

        if ($rows->count() >= $limit) {
            // ช่วงนี้เต็ม → รอบหน้าต่อจาก id สุดท้าย
            Cache::forever($cursorKey, (int) $rows->last()->id);

            return $rows;
        }

        // ถึงท้ายคิวแล้ว → เติมจากต้นคิว และรอบหน้าเริ่มต้นคิวใหม่
        Cache::forever($cursorKey, 0);
        if ($cursor > 0) {
            $rows = $rows->concat(
                (clone $query)->where('rider_jobs.id', '<=', $cursor)->orderBy('rider_jobs.id')->limit($limit - $rows->count())->get()
            );
        }

        return $rows;
    }

    /**
     * เรียก hook เสริม onRiderCodSettled(RiderJob) ของออเดอร์ต้นทาง (ถ้ามี)
     *
     * ออเดอร์ร้านค้า/ตลาดไทยพร้อมใช้ตั้ง payment_status = paid หลังเงิน COD เข้าระบบจริงเท่านั้น
     */
    private function notifySourceCodSettled(RiderJob $job): void
    {
        $source = $job->deliverableSource();

        if ($source && method_exists($source, 'onRiderCodSettled')) {
            $source->onRiderCodSettled($job);
        }
    }

    /**
     * กระเป๋าที่มีประวัติเงินงานไรเดอร์: กระเป๋าไรเดอร์ + กระเป๋าส่วนตัว (รายการก่อนแยกกระเป๋า 2026-12-25)
     *
     * @return array<int, int>
     */
    public static function riderWalletIds(int $userId): array
    {
        return Wallet::where('user_id', $userId)
            ->whereIn('type', [Wallet::TYPE_RIDER, Wallet::TYPE_PERSONAL])
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * เครดิตวอลเลตไรเดอร์ครั้งเดียวต่องาน (เช็ครายการเดิมก่อนเสมอ)
     *
     * @return bool true = เครดิตเงินเข้ารอบนี้จริง (false = ไม่มีอะไรต้องจ่าย / เคยจ่ายไปแล้ว)
     */
    private function creditOnce(Wallet $wallet, RiderJob $job, float $amount, string $description, float $bonus = 0.0): bool
    {
        if ($amount <= 0) {
            return false;
        }

        $exists = WalletTransaction::whereIn('wallet_id', self::riderWalletIds((int) $wallet->user_id))
            ->where('reference_type', self::REF_EARNING)
            ->where('reference_id', $job->id)
            ->where('type', 'deposit')
            ->exists();

        if ($exists) {
            return false;
        }

        $this->wallets->deposit($wallet, $amount, $description, self::REF_EARNING, (int) $job->id, [
            'job_number' => $job->job_number,
            'kind' => 'rider_delivery_earning',
            'source_type' => $job->source_type,
            'source_id' => $job->source_id,
            'shop_bonus' => round($bonus, 2),
        ]);

        return true;
    }

    /**
     * แจ้งไรเดอร์ว่าค่าส่ง (+ โบนัสจากร้าน) เข้าวอลเลตแล้ว — เรียกหลัง transaction ของการเคลียร์เงินเท่านั้น
     * ผ่าน RiderNotificationService → NotificationService::create (สะพาน push เดียว) · ไม่มี LINE push
     */
    private function notifyEarningCredited(RiderJob $job, int $userId, float $amount, float $bonus, float $depositTaken = 0.0): void
    {
        try {
            $this->notifier->notifyUser(
                $userId,
                'rider_earning',
                '💰 ค่าส่ง ฿'.number_format($amount, 2).' เข้ากระเป๋าไรเดอร์แล้ว',
                'ส่งงาน #'.$job->job_number.' สำเร็จ'
                    .($bonus > 0 ? ' (รวมโบนัสจากร้าน ฿'.number_format($bonus, 2).')' : '')
                    .($depositTaken > 0 ? ' · หักเงินประกันงวดนี้ ฿'.number_format($depositTaken, 2) : '')
                    .' ถอนได้ที่หน้ารายได้ไรเดอร์',
                [
                    'type' => 'rider_earning',
                    'event' => 'earning_credited',
                    'job_id' => (int) $job->id,
                    'amount' => $amount,
                    'shop_bonus' => round($bonus, 2),
                    'deposit_deducted' => round($depositTaken, 2),
                    'screen' => 'rider',
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('RiderEarning: notify earning failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * โบนัสจากร้านที่บันทึกไว้บนงาน (rider_jobs.shop_bonus) — ไม่เปิดออเดอร์ต้นทาง ใช้รวมยอดหลายงานได้เร็ว
     *
     * งานที่เคลียร์เงินแล้วค่านี้ = โบนัสที่จ่ายจริงเสมอ (settle() บันทึกกลับเมื่อโบนัสมาจากออเดอร์)
     */
    public static function storedBonus(RiderJob $job): float
    {
        return round(max(0.0, (float) $job->shop_bonus), 2);
    }

    /**
     * จำนวนเงิน (บาท) → สตางค์จำนวนเต็ม
     */
    private static function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /**
     * โบนัสจากร้านของงานนี้ (ไรเดอร์รอบ 2)
     *
     * ใช้ rider_jobs.shop_bonus ที่คัดลอกจากออเดอร์ตอนสร้างงาน — ถ้างานไม่มีค่า (สร้างก่อนเลน pricing คัดลอก)
     * ใช้ rider_bonus_amount ที่ล็อกไว้บนออเดอร์แบบเงินพัก (ยอดเดียวกับที่หักจากรายได้ร้านตอนแบ่งเงิน)
     */
    public function bonusFor(RiderJob $job): float
    {
        // สูตรอยู่ที่โมเดลที่เดียว (ใช้ร่วมกับการตรวจวงเงิน COD — RiderJob::codCreditRequired)
        return $job->riderShopBonus();
    }

    /**
     * หักเงิน COD ครั้งเดียวต่องาน — คืน false ถ้ายอดไม่พอ (ยังไม่เคลียร์)
     */
    private function debitCod(Wallet $wallet, RiderJob $job, float $amount, ?float &$shortfall): bool
    {
        $exists = WalletTransaction::whereIn('wallet_id', self::riderWalletIds((int) $wallet->user_id))
            ->where('reference_type', self::REF_COD)
            ->where('reference_id', $job->id)
            ->where('type', 'fee')
            ->exists();

        if ($exists) {
            return true;
        }

        $balance = round((float) Wallet::whereKey($wallet->id)->lockForUpdate()->value('balance'), 2);
        if ($balance < $amount) {
            $shortfall = round($amount - $balance, 2);
            Log::warning('RiderEarning: COD remittance short', [
                'job_id' => $job->id,
                'required' => $amount,
                'balance' => $balance,
            ]);

            return false;
        }

        $this->wallets->deductForService(
            $wallet->fresh(),
            $amount,
            'นำส่งเงินเก็บปลายทาง (หักรายได้ค่าส่งแล้ว) งาน #'.$job->job_number,
            self::REF_COD,
            (int) $job->id,
            [
                'job_number' => $job->job_number,
                'cod_amount' => round((float) $job->cod_amount, 2),
                'rider_earnings' => round((float) $job->rider_earnings, 2),
                'kind' => 'rider_cod_remittance',
            ]
        );

        return true;
    }

    /**
     * บันทึกรายได้แพลตฟอร์มจากค่าส่งครั้งเดียวต่องาน
     */
    private function recordPlatformFeeOnce(RiderJob $job, float $amount): void
    {
        $exists = PlatformTransaction::where('source_type', self::REF_EARNING)
            ->where('source_id', $job->id)
            ->where('sub_type', self::PLATFORM_SUB_TYPE)
            ->exists();

        if ($exists) {
            return;
        }

        PlatformWallet::getFeeWallet()->addFunds($amount, self::PLATFORM_SUB_TYPE, self::REF_EARNING, (int) $job->id, [
            'job_number' => $job->job_number,
            'total_fee' => round((float) $job->total_fee, 2),
            'rider_earnings' => round((float) $job->rider_earnings, 2),
            'cod' => (float) $job->cod_amount > 0,
        ]);

        // 🛵 (2026-12-25) ครึ่งหนึ่งของส่วนนี้แบ่งต่อให้ CEO / คีย์แมน / ผัง 20 ชั้น หลังเงินงานนี้ลงฐานข้อมูลแล้ว
        GpSplitService::splitRiderFeeAfterCommit(RiderFeeSplitPayout::SOURCE_TRIP, (int) $job->id);
    }

    /**
     * แจ้งไรเดอร์ + แอดมินเมื่อยอดวอลเลตไม่พอหักเงิน COD
     */
    private function notifyCodShortfall(RiderJob $job, float $shortfall): void
    {
        // sweep ลองเคลียร์ทุกนาที → แจ้งซ้ำได้ไม่เกินชั่วโมงละครั้งต่องาน
        if (! Cache::add('rider_cod_shortfall_notified:'.$job->id, true, now()->addHour())) {
            return;
        }

        $job->loadMissing('rider');

        $this->notifier->notifyRider(
            $job->rider,
            $job,
            'ยอดวอลเลตไม่พอเคลียร์เงินปลายทาง',
            'กรุณาเติมเงิน ฿'.number_format($shortfall, 2).' เพื่อนำส่งเงินเก็บปลายทางของงาน #'.$job->job_number,
            'cod_shortfall'
        );

        $this->notifier->notifyAdmins(
            'ไรเดอร์ค้างนำส่งเงิน COD',
            'งาน #'.$job->job_number.' ขาดอีก ฿'.number_format($shortfall, 2).' (ไรเดอร์ #'.$job->rider_id.')',
            ['job_id' => (int) $job->id, 'shortfall' => $shortfall]
        );
    }
}
