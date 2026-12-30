<?php

namespace App\Services\Escrow;

use App\Models\EscrowPayment;
use App\Models\RiderFeeSplitPayout;
use App\Models\Setting;
use App\Models\User;
use App\Services\DebtCollectionService;
use App\Services\GpSplitService;
use App\Services\PlatformRevenueService;
use App\Services\Wallet\WalletHoldService;
use App\Services\WalletService;
use App\Support\TransactionGuard;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🤝 พักเงินระหว่างสมาชิกสองฝ่ายจนกว่าเรื่องจะจบ แล้วจ่ายผู้รับหลังหัก GP หรือคืนผู้จ่าย
 *
 * ไม่รู้จักงานบริการ: เรื่องใหม่ (เช่น ซื้อขายของมือสอง) เพิ่มแถวใน KINDS แล้วเรียก open/scheduleRelease/freeze/settle ได้เลย
 * กติกาว่าใครกดอะไรได้เมื่อไรอยู่ที่ผู้เรียก (งานบริการ = App\Services\ServiceTrades\JobPayments)
 *
 * เส้นทางเงิน:
 * - open     ล็อกยอดเต็มไว้ในกระเป๋าผู้จ่าย (WalletHoldService) ยังไม่ถึงมือใคร
 * - settle   คืนผู้จ่ายตามยอดที่ตัดสิน ที่เหลือหัก GP แล้วเข้ากระเป๋าส่วนตัวของผู้รับ
 *            GP เข้ากระเป๋า fee แล้วแบ่งแบบเดียวกับ GP ร้านค้าหลังธุรกรรมจบ (GpSplitService::splitRiderFee)
 * ทำซ้ำได้ทุกขั้น: ล็อกแถวก่อน จบไปแล้ว = ไม่ทำอะไร
 */
class EscrowService
{
    public const SERVICE_JOB = 'service_job';

    /** source_type ของรายการในกระเป๋าแพลตฟอร์ม (source_id = escrow_payments.id) */
    public const PLATFORM_SOURCE = 'escrow_payment';

    /**
     * เรื่องที่พักเงินได้: ข้อความและชื่ออ้างอิงของรายการเงิน + ชนิดการแบ่ง GP
     */
    public const KINDS = [
        self::SERVICE_JOB => [
            'label' => 'ค่างาน',
            'pay_reference' => 'service_job_payment',
            'refund_reference' => 'service_job_refund',
            'income_reference' => 'service_job_income',
            'gp_sub_type' => 'service_job_gp',
            'gp_split' => RiderFeeSplitPayout::SOURCE_SERVICE,
            'gp_setting' => 'service_job.gp_percent',
        ],
    ];

    /** GP ที่หักจากผู้รับเมื่อจ่ายผ่านระบบ (%) — เจ้าของสั่ง 2026-12-29 */
    public const DEFAULT_GP_PERCENT = 10.0;

    public function __construct(private WalletHoldService $holds, private WalletService $wallets) {}

    public static function gpPercent(string $kind): float
    {
        return round(max(0.0, min(100.0, (float) Setting::get(self::KINDS[$kind]['gp_setting'], self::DEFAULT_GP_PERCENT))), 2);
    }

    /**
     * ผู้รับได้เท่าไรเมื่อผู้จ่ายจ่ายยอดนี้ — GP ปัดลงเป็นสตางค์ เศษเป็นของผู้รับ
     *
     * @return array{gp: float, payee: float}
     */
    public static function split(float $amount, float $gpPercent): array
    {
        $cents = (int) round($amount * 100);
        $gp = (int) floor($cents * $gpPercent / 100 + 1e-9);

        return ['gp' => $gp / 100, 'payee' => ($cents - $gp) / 100];
    }

    /**
     * พักเงินผู้จ่าย
     *
     * @throws \DomainException จ่ายไปแล้ว / ยอดไม่พอ / กระเป๋าใช้ไม่ได้
     */
    public function open(string $kind, int $referenceId, string $number, User $payer, User $payee, float $amount): EscrowPayment
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new \DomainException('ยังไม่ได้ตกลงราคา');
        }

        return DB::transaction(function () use ($kind, $referenceId, $number, $payer, $payee, $amount) {
            if ($this->find($kind, $referenceId, true)) {
                throw new \DomainException('จ่ายเข้าระบบไว้แล้ว');
            }

            $wallet = $this->wallets->getOrCreateWallet($payer);
            if ($message = $wallet->lockMessage()) {
                throw new \DomainException($message);
            }
            if ($wallet->availableAmount() < $amount) {
                throw new \DomainException('ยอดเงินในกระเป๋าไม่เพียงพอ (ต้องใช้ ฿'.number_format($amount, 2).' มี ฿'.number_format($wallet->availableAmount(), 2).')');
            }

            $config = self::KINDS[$kind];
            $hold = $this->holds->hold($wallet, $amount, $kind, $config['pay_reference'], $referenceId, "{$config['label']} #{$number}");

            return EscrowPayment::create([
                'kind' => $kind,
                'reference_id' => $referenceId,
                'open_key' => "{$kind}:{$referenceId}",
                'number' => $number,
                'payer_user_id' => $payer->id,
                'payee_user_id' => $payee->id,
                'amount' => $amount,
                'gp_percent' => self::gpPercent($kind),
                'status' => EscrowPayment::HELD,
                'wallet_hold_id' => $hold->id,
            ]);
        }, TransactionGuard::ATTEMPTS);
    }

    /** ก้อนปัจจุบันของเรื่องนี้ (พักอยู่หรือจ่ายผู้รับแล้ว · คืนเต็มแล้ว = null) */
    public function find(string $kind, int $referenceId, bool $lock = false): ?EscrowPayment
    {
        return EscrowPayment::where('open_key', "{$kind}:{$referenceId}")->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    /** ก้อนล่าสุดไม่ว่าจบแบบไหน (ไว้แสดงผล) */
    public function latest(string $kind, int $referenceId): ?EscrowPayment
    {
        return EscrowPayment::where('kind', $kind)->where('reference_id', $referenceId)->latest('id')->first();
    }

    /** ตั้งเวลาจ่ายผู้รับเอง (null = รอคนสั่ง) — มีเรื่องแจ้งปัญหาค้างอยู่ = ไม่ตั้ง */
    public function scheduleRelease(EscrowPayment $escrow, ?CarbonInterface $due): bool
    {
        return $this->change($escrow, [EscrowPayment::HELD], ['release_due_at' => $due]);
    }

    /** มีคนแจ้งปัญหา → พักต่อจนกว่าทีมงานตัดสิน */
    public function freeze(EscrowPayment $escrow): bool
    {
        return $this->change($escrow, [EscrowPayment::HELD], ['status' => EscrowPayment::DISPUTED, 'release_due_at' => null]);
    }

    public function unfreeze(EscrowPayment $escrow, ?CarbonInterface $due): bool
    {
        return $this->change($escrow, [EscrowPayment::DISPUTED], ['status' => EscrowPayment::HELD, 'release_due_at' => $due]);
    }

    public function refundAll(EscrowPayment $escrow, string $reason): bool
    {
        return $this->settle($escrow, (float) $escrow->amount, $reason);
    }

    /**
     * ปิดเรื่อง: คืนผู้จ่าย $refund ที่เหลือหัก GP แล้วจ่ายผู้รับ → true เฉพาะครั้งที่เงินเดินจริง
     *
     * @throws \DomainException กระเป๋าผู้จ่ายถูกระงับ รับเงินคืนไม่ได้
     */
    public function settle(EscrowPayment $escrow, float $refund, string $reason): bool
    {
        $done = DB::transaction(function () use ($escrow, $refund, $reason) {
            $locked = EscrowPayment::whereKey($escrow->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isOpen()) {
                return false;
            }

            $config = self::KINDS[$locked->kind];
            $amount = (float) $locked->amount;
            $refund = round(max(0.0, min($refund, $amount)), 2);
            $paid = round($amount - $refund, 2);
            $share = self::split($paid, (float) $locked->gp_percent);
            $hold = $locked->hold()->lockForUpdate()->firstOrFail();

            $moved = $paid <= 0
                ? $this->holds->release($hold, "คืน{$config['label']} #{$locked->number}", $config['refund_reference']) !== null
                : $this->holds->captureWithRefund($hold, $refund, "คืน{$config['label']}บางส่วน #{$locked->number}", $config['refund_reference']);
            if (! $moved) {
                // เงินที่ล็อกไว้เดินไปแล้วทางอื่น → ห้ามจ่ายผู้รับซ้ำ (ย้อนทั้งธุรกรรม ให้คนตรวจ)
                throw new \RuntimeException("Escrow {$locked->id}: wallet hold {$hold->id} is {$hold->status}");
            }

            $transaction = $share['payee'] > 0 ? $this->payPayee($locked, $share, $config) : null;
            if ($share['gp'] > 0) {
                app(PlatformRevenueService::class)->recordIncome('fee', $share['gp'], $config['gp_sub_type'], "GP {$config['label']} #{$locked->number}",
                    self::PLATFORM_SOURCE, (int) $locked->id, (int) $locked->payee_user_id, ['kind' => $locked->kind, 'reference_id' => $locked->reference_id]);
                GpSplitService::splitRiderFeeAfterCommit($config['gp_split'], (int) $locked->id);
            }

            $locked->update([
                'status' => $paid <= 0 ? EscrowPayment::REFUNDED : EscrowPayment::RELEASED,
                'open_key' => $paid <= 0 ? null : $locked->open_key,
                'gp_amount' => $share['gp'],
                'payee_amount' => $share['payee'],
                'refunded_amount' => $refund,
                'payee_transaction_id' => $transaction?->id,
                'release_due_at' => null,
                'settled_at' => now(),
                'settled_reason' => mb_substr($reason, 0, 60),
            ]);
            $escrow->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, TransactionGuard::ATTEMPTS);

        if ($done) {
            Log::info('Escrow settled', ['id' => $escrow->id, 'kind' => $escrow->kind, 'reference_id' => $escrow->reference_id, 'status' => $escrow->status, 'reason' => $reason]);
        }

        return $done;
    }

    /**
     * ก้อนที่ครบเวลาแล้วไม่มีใครแจ้งปัญหา → จ่ายผู้รับ (cron escrow:release-due)
     *
     * @return array<int, EscrowPayment> ก้อนที่จ่ายรอบนี้
     */
    public function releaseDue(int $limit = 200): array
    {
        $released = [];
        foreach (EscrowPayment::where('status', EscrowPayment::HELD)->whereNotNull('release_due_at')->where('release_due_at', '<=', now())
            ->orderBy('release_due_at')->limit($limit)->get() as $escrow) {
            try {
                // ตรวจซ้ำในธุรกรรม: ลูกค้าอาจเพิ่งแจ้งปัญหาระหว่างที่รอบนี้กำลังวน
                $paid = DB::transaction(function () use ($escrow) {
                    $locked = EscrowPayment::whereKey($escrow->id)->lockForUpdate()->first();

                    return $locked && $locked->status === EscrowPayment::HELD && $locked->release_due_at?->isPast() && $this->settle($escrow, 0, 'auto_release');
                });
                if ($paid) {
                    $released[] = $escrow;
                }
            } catch (\Throwable $e) {
                Log::error('Escrow: auto release failed', ['id' => $escrow->id, 'error' => $e->getMessage()]);
            }
        }

        return $released;
    }

    /** @param array{gp: float, payee: float} $share */
    private function payPayee(EscrowPayment $escrow, array $share, array $config): \App\Models\WalletTransaction
    {
        $payee = User::findOrFail($escrow->payee_user_id);
        $transaction = $this->wallets->deposit(
            $this->wallets->getOrCreateWallet($payee),
            $share['payee'],
            "{$config['label']} #{$escrow->number}".($share['gp'] > 0 ? ' (หัก GP แล้ว)' : ''),
            $config['income_reference'],
            (int) $escrow->reference_id,
            ['escrow_id' => $escrow->id, 'gp_amount' => $share['gp'], 'gp_percent' => (float) $escrow->gp_percent],
            'deposit',
            true // กระเป๋าผู้รับถูกล็อก PIN/ระงับ เงินต้องไม่ค้างกลางทาง (ถอนไม่ได้อยู่แล้วจนกว่าจะปลด)
        );

        try {
            (new DebtCollectionService)->collectFromWalletIncome((int) $payee->id, $share['payee'], $config['income_reference'], (int) $escrow->reference_id, "{$config['label']} #{$escrow->number}");
        } catch (\Throwable $e) {
            TransactionGuard::rethrowIfAborted($e);
            Log::warning('Escrow: debt collection failed', ['escrow_id' => $escrow->id, 'user_id' => $payee->id, 'error' => $e->getMessage()]);
        }

        return $transaction;
    }

    /** @param array<int, string> $from */
    private function change(EscrowPayment $escrow, array $from, array $fields): bool
    {
        return DB::transaction(function () use ($escrow, $from, $fields) {
            $locked = EscrowPayment::whereKey($escrow->id)->lockForUpdate()->first();
            if (! $locked || ! in_array($locked->status, $from, true)) {
                return false;
            }
            $locked->update($fields);
            $escrow->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, TransactionGuard::ATTEMPTS);
    }
}
