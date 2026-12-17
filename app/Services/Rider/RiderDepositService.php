<?php

namespace App\Services\Rider;

use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\DeliveryFeeCalculator;
use App\Services\WalletService;
use Illuminate\Support\Facades\Log;

/**
 * 🛡️ เงินประกันไรเดอร์แบบผ่อนหักจากค่าวิ่ง (2026-12-17)
 *
 * แอดมินตั้งที่ หลังบ้าน > ไรเดอร์ > ตั้งค่า (กลุ่ม "เงินประกันไรเดอร์"):
 *   rider.deposit_installment_enabled : เปิด/ปิดการหักเป็นงวด (ค่าเริ่มต้น ปิด)
 *   rider.deposit_target_amount       : ยอดเงินประกันทั้งหมดที่ต้องสะสม (ค่าเริ่มต้น 0 = ไม่หัก)
 *   rider.deposit_installment_mode    : fixed = หักงานละกี่บาท · percent = หักกี่ % ของรายได้งานนั้น
 *   rider.deposit_installment_value   : ตัวเลขของโหมดด้านบน (ค่าเริ่มต้น 0 = ไม่หัก)
 *
 * กติกาการหัก (ต่องานที่เคลียร์เงินแล้ว ครั้งเดียวต่องาน):
 *   ยอดหัก = น้อยที่สุดของ { ยอดต่องานตามโหมด, ยอดที่ยังขาด, รายได้ของงานนั้น, เงินในกระเป๋าที่ไม่ติดภาระ COD }
 *   → ไม่มีทางหักเกินรายได้ของงาน และไม่ทำให้กระเป๋าติดลบ
 *   หักไม่ได้ (เงินไม่พอ/ปิดระบบ) = ข้ามงานนั้น ไม่ย้อนหักทีหลัง
 *
 * ยอดสะสมเก็บที่ riders.deposit_amount · ยอดเป้าหมายล็อกที่ riders.deposit_target ตอนหักงวดแรก
 * สถานะ: pending → collecting (กำลังผ่อน) → paid (ครบ)
 *
 * ⚠️ ยังไม่ทำ: คืนเงินประกันเป็นเงินจริงตอนเลิกเป็นไรเดอร์ (Rider::refundDeposit เปลี่ยนแค่สถานะ) — รอเจ้าของตัดสินใจกติกา
 */
class RiderDepositService
{
    /** reference_type ของรายการหักเงินประกันในกระเป๋าไรเดอร์ */
    public const REF = 'rider_deposit';

    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    /**
     * ค่าตั้งที่ใช้อยู่ตอนนี้
     *
     * @return array{enabled: bool, target: float, mode: string, value: float}
     */
    public function config(): array
    {
        $calc = app(DeliveryFeeCalculator::class);
        $mode = (string) $calc->setting('rider.deposit_installment_mode');

        return [
            'enabled' => $calc->boolSetting('rider.deposit_installment_enabled'),
            'target' => round(max(0.0, $calc->floatSetting('rider.deposit_target_amount')), 2),
            'mode' => in_array($mode, ['fixed', 'percent'], true) ? $mode : 'fixed',
            'value' => round(max(0.0, $calc->floatSetting('rider.deposit_installment_value')), 2),
        ];
    }

    /**
     * ยอดเป้าหมายของไรเดอร์คนนี้ (ล็อกไว้แล้วใช้ค่าที่ล็อก ไม่งั้นใช้ค่าตั้งปัจจุบัน)
     */
    public function targetFor(Rider $rider, ?array $config = null): float
    {
        $locked = round((float) $rider->deposit_target, 2);
        if ($locked > 0) {
            return $locked;
        }

        return ($config ?? $this->config())['target'];
    }

    /**
     * หักเงินประกันงวดหนึ่งจากรายได้ของงานที่เพิ่งเคลียร์ — เรียกใน transaction ของ RiderEarningService::settle()
     * หลังเงินค่าส่งเข้ากระเป๋าแล้ว ($rider ต้องถูก lockForUpdate มาแล้ว)
     *
     * ไม่ throw: หักไม่สำเร็จ = บันทึก log แล้วคืน 0 (ห้ามทำให้การจ่ายค่าส่งล้ม)
     *
     * @return float ยอดที่หักรอบนี้ (0 = ไม่ได้หัก)
     */
    public function collectFromJob(Rider $rider, Wallet $wallet, RiderJob $job, float $jobEarnings): float
    {
        $config = $this->config();

        if (! $config['enabled'] || $config['value'] <= 0 || $jobEarnings <= 0) {
            return 0.0;
        }

        // ครบแล้ว / คืนเงินประกันไปแล้ว → ไม่หัก
        if (in_array($rider->deposit_status, ['paid', 'refunded'], true)) {
            return 0.0;
        }

        $target = $this->targetFor($rider, $config);
        $collected = round((float) $rider->deposit_amount, 2);
        $remaining = round($target - $collected, 2);

        if ($target <= 0 || $remaining <= 0) {
            return 0.0;
        }

        // ครั้งเดียวต่องาน (settle ถูกเรียกซ้ำได้จาก sweep)
        $exists = WalletTransaction::where('wallet_id', $wallet->id)
            ->where('reference_type', self::REF)
            ->where('reference_id', $job->id)
            ->exists();

        if ($exists) {
            return 0.0;
        }

        $perJob = $config['mode'] === 'percent'
            ? $jobEarnings * min(100.0, $config['value']) / 100
            : $config['value'];

        // เงินที่ใช้ได้จริง = ยอดกระเป๋า − ส่วนที่ต้องกันไว้นำส่ง COD
        $balance = round((float) Wallet::whereKey($wallet->id)->lockForUpdate()->value('balance'), 2);
        $free = $balance - RiderJob::codReserveForUser((int) $rider->user_id);

        // ปัดลงเป็นสตางค์ (ไม่หักเกินแม้เศษสตางค์)
        $amount = floor(min($perJob, $remaining, $jobEarnings, $free) * 100) / 100;

        if ($amount < 0.01) {
            return 0.0;
        }

        try {
            $this->wallets->deductForService(
                $wallet->fresh(),
                $amount,
                'หักเงินประกันไรเดอร์ (ผ่อนจากค่าวิ่ง) งาน #'.$job->job_number,
                self::REF,
                (int) $job->id,
                [
                    'kind' => 'rider_deposit_installment',
                    'job_number' => $job->job_number,
                    'rider_id' => (int) $rider->id,
                    'target' => $target,
                    'collected_before' => $collected,
                    'mode' => $config['mode'],
                    'value' => $config['value'],
                ],
                'fee'
            );
        } catch (\Throwable $e) {
            Log::warning('RiderDeposit: installment deduction failed', [
                'rider_id' => $rider->id,
                'job_id' => $job->id,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);

            return 0.0;
        }

        $newCollected = round($collected + $amount, 2);
        $done = $newCollected >= $target;

        $rider->forceFill([
            'deposit_target' => $target,
            'deposit_amount' => $newCollected,
            'deposit_status' => $done ? 'paid' : 'collecting',
            'deposit_paid_at' => $done ? now() : $rider->deposit_paid_at,
        ])->save();

        return $amount;
    }

    /**
     * สรุปเงินประกันของไรเดอร์ (ใช้ใน API สถานะไรเดอร์ + หน้าแอดมิน)
     *
     * @return array{target: float, collected: float, remaining: float, installment: array{enabled: bool, mode: string, value: float}}
     */
    public function summary(Rider $rider): array
    {
        $config = $this->config();
        $target = $this->targetFor($rider, $config);
        $collected = round((float) $rider->deposit_amount, 2);

        return [
            'target' => $target,
            'collected' => $collected,
            'remaining' => round(max(0.0, $target - $collected), 2),
            'installment' => [
                'enabled' => $config['enabled'],
                'mode' => $config['mode'],
                'value' => $config['value'],
            ],
        ];
    }
}
