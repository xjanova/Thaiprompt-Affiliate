<?php

namespace App\Services\Rider;

use App\Exceptions\RiderJobException;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderDepositRecord;
use App\Models\RiderJob;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\DeliveryFeeCalculator;
use App\Services\RiderNotificationService;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🛡️ เงินประกันไรเดอร์แบบผ่อนหักจากค่าวิ่ง (2026-12-17)
 *
 * แอดมินตั้งที่ หลังบ้าน > ไรเดอร์ > ตั้งค่า (กลุ่ม "เงินประกันไรเดอร์"):
 *   rider.deposit_installment_enabled : เปิด/ปิดการหักเป็นงวด
 *   rider.deposit_target_amount       : ยอดเงินประกันทั้งหมดที่ต้องสะสม (ตั้งไว้ 500)
 *   rider.deposit_min_per_bill        : ไรเดอร์เลือกหักต่อบิลได้ไม่ต่ำกว่า (0 = ไม่กำหนด เลือกได้ตั้งแต่ 1 บาท)
 *   rider.deposit_max_per_bill        : ไรเดอร์เลือกหักต่อบิลได้ไม่เกิน (0 = ไม่จำกัด)
 *   rider.deposit_order_multiplier    : รับงานบิลรวมได้ไม่เกิน N เท่าของเงินประกันที่วางแล้ว (ตั้งไว้ 2 · 0 = ไม่จำกัด)
 *   rider.deposit_free_order_limit    : บิลรวมต่ำกว่ายอดนี้รับได้ทุกคน (ตั้งไว้ 200)
 *   (กติกาจำกัดยอดบิลใช้เมื่อเปิด rider.require_deposit)
 *
 * ไรเดอร์เลือกยอดหักต่อบิลเอง (riders.deposit_per_bill) แล้วระบบหักทุกบิลที่เคลียร์เงินแล้ว จนครบยอด:
 *   ยอดหัก = น้อยที่สุดของ { ยอดที่เลือก, ยอดที่ยังขาด, รายได้ของบิลนั้น, เงินในกระเป๋าที่ไม่ติดภาระ COD }
 *   → ไม่หักเกินยอดที่ขาด ไม่หักเกินรายได้ของบิล และไม่ทำให้กระเป๋าติดลบ
 *
 * ไรเดอร์เติมเงินประกันเองจากกระเป๋าได้ (topUp) — เติมเกินยอดรวมได้ เพื่อรับงานบิลใหญ่ขึ้น
 *
 * ยอดสะสมเก็บที่ riders.deposit_amount · ยอดเป้าหมายล็อกที่ riders.deposit_target ตอนหักงวดแรก
 * สถานะ: pending → collecting (กำลังผ่อน) → paid (ครบ = แสดงสีเขียว)
 *
 * แอดมิน (หลังบ้าน > ไรเดอร์ > รายละเอียด) — 2026-12-19:
 *   recordLumpSum : บันทึกเงินประกันที่ไรเดอร์จ่ายเป็นก้อนนอกระบบ (เงินสด/โอน) — ไม่ขยับเงินในกระเป๋า
 *   refund        : คืนเงินประกันตอนไรเดอร์เลิก — เฉพาะคนที่สะสมครบยอดแล้ว (กติกาเจ้าของ 2026-12-19)
 *                   แอดมินใส่ยอดที่คืนเอง (ไม่เกินยอดที่วางไว้)
 *                   คืนเข้ากระเป๋าในระบบ หรือ บันทึกว่าคืนนอกระบบแล้ว (เงินสด/โอน)
 *                   ทำไม่ได้ระหว่างไรเดอร์มีงานที่เงินยังไม่เคลียร์
 *   ทุกรายการบันทึกที่ rider_deposit_records
 *   ช่องทางคืน / หักอะไรก่อนคืน แอดมินเลือกตอนกดคืน
 */
class RiderDepositService
{
    /** reference_type ของรายการหักเงินประกันจากค่าวิ่ง (reference_id = id งาน) */
    public const REF = 'rider_deposit';

    /** reference_type ของรายการที่ไรเดอร์เติมเงินประกันเอง (reference_id = id ไรเดอร์) */
    public const REF_TOPUP = 'rider_deposit_topup';

    /** reference_type ของรายการคืนเงินประกันเข้ากระเป๋า (reference_id = id ของ rider_deposit_records) */
    public const REF_REFUND = 'rider_deposit_refund';

    public const ORDER_CAP_CODE = 'DEPOSIT_TOO_LOW';

    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    /**
     * ค่าตั้งที่ใช้อยู่ตอนนี้
     *
     * @return array{enabled: bool, required: bool, target: float, min_per_bill: float, max_per_bill: float, order_multiplier: float, free_order_limit: float}
     */
    public function config(): array
    {
        $calc = app(DeliveryFeeCalculator::class);

        return [
            'enabled' => $calc->boolSetting('rider.deposit_installment_enabled'),
            'required' => $calc->boolSetting('rider.require_deposit'),
            'target' => round(max(0.0, $calc->floatSetting('rider.deposit_target_amount')), 2),
            'min_per_bill' => round(max(0.0, $calc->floatSetting('rider.deposit_min_per_bill')), 2),
            'max_per_bill' => round(max(0.0, $calc->floatSetting('rider.deposit_max_per_bill')), 2),
            'order_multiplier' => round(max(0.0, $calc->floatSetting('rider.deposit_order_multiplier')), 2),
            'free_order_limit' => round(max(0.0, $calc->floatSetting('rider.deposit_free_order_limit')), 2),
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
     * ยอดเงินประกันที่ไรเดอร์วางไว้แล้วจริง (คืนเงินประกันไปแล้ว = 0)
     */
    public function collectedFor(Rider $rider): float
    {
        if ($rider->deposit_status === 'refunded') {
            return 0.0;
        }

        return round(max(0.0, (float) $rider->deposit_amount), 2);
    }

    /**
     * ขอบเขตยอดหักต่อบิลที่ไรเดอร์เลือกได้
     *
     * @return array{min: float, max: float}
     */
    public function perBillBounds(Rider $rider, ?array $config = null): array
    {
        $config ??= $this->config();
        $target = $this->targetFor($rider, $config);

        $max = max(1.0, $config['max_per_bill'] > 0 ? min($config['max_per_bill'], $target) : $target);
        $min = min(max(1.0, $config['min_per_bill']), $max);

        return ['min' => round($min, 2), 'max' => round($max, 2)];
    }

    /**
     * ไรเดอร์เลือก/เปลี่ยนยอดหักต่อบิล
     *
     * เปลี่ยนยอดได้ แต่ยกเลิกไม่ได้ (ต้องหักทุกบิลจนครบ)
     *
     * @throws RiderJobException
     */
    public function setPlan(Rider $rider, float $perBill): Rider
    {
        $config = $this->config();

        if (! $config['enabled'] || $config['target'] <= 0) {
            throw RiderJobException::notEligible('ตอนนี้ยังไม่เปิดผ่อนเงินประกันจากค่าวิ่ง', 'DEPOSIT_INSTALLMENT_OFF');
        }

        if ($rider->deposit_status === 'refunded') {
            throw RiderJobException::notEligible('คืนเงินประกันไปแล้ว ติดต่อทีมงานเพื่อเปิดใช้ใหม่', 'DEPOSIT_REFUNDED');
        }

        if ($rider->deposit_status === 'paid') {
            throw RiderJobException::notEligible('เงินประกันครบแล้ว ไม่ต้องหักเพิ่ม', 'DEPOSIT_COMPLETE');
        }

        $perBill = round($perBill, 2);
        $bounds = $this->perBillBounds($rider, $config);

        if ($perBill < $bounds['min'] || $perBill > $bounds['max']) {
            throw RiderJobException::notEligible(
                'เลือกยอดหักต่อบิลได้ตั้งแต่ ฿'.number_format($bounds['min'], 2).' ถึง ฿'.number_format($bounds['max'], 2),
                'DEPOSIT_PLAN_INVALID'
            );
        }

        $rider->forceFill([
            'deposit_per_bill' => $perBill,
            'deposit_status' => in_array($rider->deposit_status, [null, 'pending'], true) ? 'collecting' : $rider->deposit_status,
        ])->save();

        return $rider;
    }

    /**
     * ไรเดอร์เติมเงินประกันเองจากยอดในกระเป๋า (เติมเกินยอดรวมได้ เพื่อรับงานบิลใหญ่ขึ้น)
     *
     * @throws RiderJobException
     */
    public function topUp(Rider $rider, float $amount): Rider
    {
        $amount = round($amount, 2);
        if ($amount < 1) {
            throw RiderJobException::notEligible('เติมเงินประกันได้ตั้งแต่ ฿1 ขึ้นไป', 'DEPOSIT_TOPUP_INVALID');
        }

        return DB::transaction(function () use ($rider, $amount) {
            /** @var Rider $locked */
            $locked = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();

            if ($locked->deposit_status === 'refunded') {
                throw RiderJobException::notEligible('คืนเงินประกันไปแล้ว ติดต่อทีมงานเพื่อเปิดใช้ใหม่', 'DEPOSIT_REFUNDED');
            }

            $wallet = Wallet::rider()->where('user_id', $locked->user_id)->lockForUpdate()->first();
            $free = $wallet
                ? round((float) $wallet->balance - RiderJob::codReserveForUser((int) $locked->user_id), 2)
                : 0.0;

            if (! $wallet || $free < $amount) {
                throw RiderJobException::notEligible(
                    'ยอดในกระเป๋าไรเดอร์ไม่พอ (ใช้ได้ ฿'.number_format(max(0.0, $free), 2).') เติมเงินเข้ากระเป๋าก่อน แล้วค่อยเติมเงินประกัน',
                    'DEPOSIT_TOPUP_INSUFFICIENT'
                );
            }

            $target = $this->targetFor($locked);
            $collected = round(max(0.0, (float) $locked->deposit_amount), 2);

            $this->wallets->deductForService(
                $wallet,
                $amount,
                'เติมเงินประกันไรเดอร์',
                self::REF_TOPUP,
                (int) $locked->id,
                [
                    'kind' => 'rider_deposit_topup',
                    'rider_id' => (int) $locked->id,
                    'collected_before' => $collected,
                    'target' => $target,
                ],
                'fee'
            );

            $newCollected = round($collected + $amount, 2);
            $done = $target > 0 && $newCollected >= $target;

            $locked->forceFill([
                'deposit_target' => $target > 0 ? $target : $locked->deposit_target,
                'deposit_amount' => $newCollected,
                'deposit_status' => $done ? 'paid' : 'collecting',
                'deposit_paid_at' => $done ? ($locked->deposit_paid_at ?? now()) : $locked->deposit_paid_at,
            ])->save();

            return $locked;
        });
    }

    /**
     * หักเงินประกันงวดหนึ่งจากรายได้ของบิลที่เพิ่งเคลียร์ — เรียกใน transaction ของ RiderEarningService::settle()
     * หลังเงินค่าส่งเข้ากระเป๋าแล้ว ($rider ต้องถูก lockForUpdate มาแล้ว)
     *
     * ไม่ throw: หักไม่สำเร็จ = บันทึก log แล้วคืน 0 (ห้ามทำให้การจ่ายค่าส่งล้ม)
     *
     * @return float ยอดที่หักรอบนี้ (0 = ไม่ได้หัก)
     */
    public function collectFromJob(Rider $rider, Wallet $wallet, RiderJob $job, float $jobEarnings): float
    {
        $config = $this->config();
        $perBill = round((float) $rider->deposit_per_bill, 2);

        // ยังไม่เปิด / ไรเดอร์ยังไม่เลือกยอด / บิลนี้ไม่มีรายได้ → ไม่หัก
        if (! $config['enabled'] || $perBill <= 0 || $jobEarnings <= 0) {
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

        // ครั้งเดียวต่อบิล (settle ถูกเรียกซ้ำได้จาก sweep)
        $exists = WalletTransaction::whereIn('wallet_id', \App\Services\RiderEarningService::riderWalletIds((int) $wallet->user_id))
            ->where('reference_type', self::REF)
            ->where('reference_id', $job->id)
            ->exists();

        if ($exists) {
            return 0.0;
        }

        // เงินที่ใช้ได้จริง = ยอดกระเป๋า − ส่วนที่ต้องกันไว้นำส่ง COD
        $balance = round((float) Wallet::whereKey($wallet->id)->lockForUpdate()->value('balance'), 2);
        $free = $balance - RiderJob::codReserveForUser((int) $rider->user_id);

        // ปัดลงเป็นสตางค์ (ไม่หักเกินแม้เศษสตางค์)
        $amount = floor(min($perBill, $remaining, $jobEarnings, $free) * 100) / 100;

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
                    'per_bill' => $perBill,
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
     * ยอดบิลรวมของงาน (ยอดที่ผู้ซื้อจ่ายทั้งออเดอร์) — ใช้เทียบกับวงเงินจากเงินประกัน
     */
    public function jobBillTotal(RiderJob $job): float
    {
        $source = $job->deliverableSource();

        if ($source instanceof FreshMarketOrder) {
            return round((float) $source->grand_total, 2);
        }

        if ($source instanceof Order) {
            return round((float) $source->total_amount, 2);
        }

        // งานที่ไม่มีออเดอร์ต้นทาง → ค่าส่ง + ยอดเก็บปลายทาง (ถ้ามี)
        return round((float) $job->total_fee + (float) $job->cod_amount, 2);
    }

    /**
     * วงเงินบิลรวมที่ไรเดอร์คนนี้รับได้ (null = ไม่จำกัด)
     */
    public function orderCapFor(Rider $rider, ?array $config = null): ?float
    {
        $config ??= $this->config();

        if (! $config['required'] || $config['order_multiplier'] <= 0) {
            return null;
        }

        return round($this->collectedFor($rider) * $config['order_multiplier'], 2);
    }

    /**
     * ไรเดอร์รับงานนี้ได้ไหมตามวงเงินจากเงินประกัน
     *
     * บิลต่ำกว่า rider.deposit_free_order_limit รับได้ทุกคน · นอกนั้นบิลรวมต้องไม่เกิน N เท่าของเงินประกันที่วางแล้ว
     *
     * @return array{code: string, message: string}|null
     */
    public function jobBlockReason(Rider $rider, RiderJob $job, ?array $config = null): ?array
    {
        $config ??= $this->config();

        // ปิดกติกาอยู่ → ไม่ต้องโหลดออเดอร์ต้นทาง
        if ($this->orderCapFor($rider, $config) === null) {
            return null;
        }

        return $this->billBlockReason($rider, $this->jobBillTotal($job), $config);
    }

    /**
     * เหมือน jobBlockReason แต่รับยอดบิลที่คำนวณไว้แล้ว (ใช้ตอนกรองไรเดอร์ทีละหลายคนในการกระจายงาน)
     *
     * @return array{code: string, message: string}|null
     */
    public function billBlockReason(Rider $rider, float $bill, ?array $config = null): ?array
    {
        $config ??= $this->config();
        $cap = $this->orderCapFor($rider, $config);

        if ($cap === null) {
            return null;
        }

        if ($bill < $config['free_order_limit'] || $bill <= $cap) {
            return null;
        }

        return [
            'code' => self::ORDER_CAP_CODE,
            'message' => 'บิลนี้ ฿'.number_format($bill, 2).' เกินวงเงินที่รับได้จากเงินประกัน (฿'.number_format($cap, 2)
                .') · รับได้ทุกบิลที่ต่ำกว่า ฿'.number_format($config['free_order_limit'], 2).' หรือเติมเงินประกันเพิ่ม',
        ];
    }

    /**
     * @throws RiderJobException
     */
    public function assertCanTakeJob(Rider $rider, RiderJob $job): void
    {
        if ($reason = $this->jobBlockReason($rider, $job)) {
            throw RiderJobException::notEligible($reason['message'], $reason['code']);
        }
    }

    /**
     * สรุปเงินประกันของไรเดอร์ (ใช้ใน API สถานะไรเดอร์ + หน้าเว็บไรเดอร์ + หน้าแอดมิน)
     *
     * @return array<string, mixed>
     */
    public function summary(Rider $rider): array
    {
        $config = $this->config();
        $target = $this->targetFor($rider, $config);
        $collected = $this->collectedFor($rider);
        $bounds = $this->perBillBounds($rider, $config);
        $perBill = round((float) $rider->deposit_per_bill, 2);

        return [
            'target' => $target,
            'collected' => $collected,
            'remaining' => round(max(0.0, $target - $collected), 2),
            // ครบแล้ว → แอป/เว็บแสดงสีเขียว
            'complete' => $rider->deposit_status === 'paid' || ($target > 0 && $collected >= $target),
            'per_bill' => $perBill > 0 ? $perBill : null,
            'needs_plan' => $config['enabled'] && $target > 0 && $perBill <= 0
                && ! in_array($rider->deposit_status, ['paid', 'refunded'], true),
            'installment' => [
                'enabled' => $config['enabled'],
                'min_per_bill' => $bounds['min'],
                'max_per_bill' => $bounds['max'],
            ],
            'order_cap' => $this->orderCapFor($rider, $config),
            'order_multiplier' => $config['order_multiplier'],
            'free_order_limit' => $config['free_order_limit'],
        ];
    }

    // =====================================================
    // แอดมิน: บันทึกเงินก้อน / คืนเงินประกัน (2026-12-19)
    // =====================================================

    /**
     * แอดมินบันทึกเงินประกันที่ไรเดอร์จ่ายเป็นก้อนนอกระบบ (เงินสด/โอน)
     *
     * ไม่ขยับเงินในกระเป๋า — แค่บวกยอดสะสม · ครบยอดรวม = paid · ยังไม่ครบ = collecting (ผ่อนต่อจากค่าวิ่งได้)
     * ไรเดอร์ที่คืนเงินประกันไปแล้ว = เริ่มนับใหม่จาก 0 (กลับมาทำงานใหม่)
     *
     * @throws RiderJobException
     */
    public function recordLumpSum(Rider $rider, float $amount, string $method, ?string $reference = null, ?string $note = null, ?int $adminId = null): RiderDepositRecord
    {
        $amount = round($amount, 2);
        if ($amount < 1) {
            throw RiderJobException::notEligible('ยอดเงินประกันต้องตั้งแต่ ฿1 ขึ้นไป', 'DEPOSIT_AMOUNT_INVALID');
        }

        if (! in_array($method, [RiderDepositRecord::METHOD_CASH, RiderDepositRecord::METHOD_TRANSFER], true)) {
            throw RiderJobException::notEligible('เลือกช่องทางที่รับเงิน (เงินสด หรือ โอน)', 'DEPOSIT_METHOD_INVALID');
        }

        $record = DB::transaction(function () use ($rider, $amount, $method, $reference, $note, $adminId) {
            /** @var Rider $locked */
            $locked = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();

            $restart = $locked->deposit_status === 'refunded';
            if ($restart) {
                // คืนไปแล้ว → เริ่มใหม่ ใช้ยอดรวมตามค่าตั้งปัจจุบัน
                $locked->deposit_target = null;
                $locked->deposit_per_bill = null;
            }

            $config = $this->config();
            $target = $this->targetFor($locked, $config);
            $before = $restart ? 0.0 : round(max(0.0, (float) $locked->deposit_amount), 2);
            $after = round($before + $amount, 2);
            // ไม่มียอดรวม (ตั้ง 0) = ระบบเดิม: วางเงินแล้วถือว่าครบ
            $done = $target <= 0 || $after >= $target;

            $locked->forceFill([
                'deposit_target' => $target > 0 ? $target : null,
                'deposit_amount' => $after,
                'deposit_status' => $done ? 'paid' : 'collecting',
                'deposit_paid_at' => $done ? ($restart ? now() : ($locked->deposit_paid_at ?? now())) : ($restart ? null : $locked->deposit_paid_at),
                'deposit_transaction_id' => $this->cleanText($reference, 100) ?? $locked->deposit_transaction_id,
            ])->save();

            return RiderDepositRecord::create([
                'rider_id' => $locked->id,
                'type' => RiderDepositRecord::TYPE_LUMP_SUM,
                'method' => $method,
                'amount' => $amount,
                'collected_before' => $before,
                'collected_after' => $after,
                'reference' => $this->cleanText($reference, 100),
                'note' => $this->cleanText($note, 500),
                'created_by' => $adminId,
            ]);
        });

        Log::info('RiderDeposit: lump sum recorded', [
            'rider_id' => $rider->id,
            'record_id' => $record->id,
            'amount' => $amount,
            'method' => $method,
            'admin_id' => $adminId,
        ]);

        $this->notifyRider(
            $rider,
            '🛡️ บันทึกเงินประกัน ฿'.number_format($amount, 2).' แล้ว',
            'ยอดเงินประกันสะสม ฿'.number_format((float) $record->collected_after, 2),
            ['event' => 'deposit_lump_sum', 'amount' => $amount],
        );

        return $record;
    }

    /**
     * เหตุผลที่ยังคืนเงินประกันไม่ได้ (null = คืนได้)
     *
     * @return array{code: string, message: string}|null
     */
    public function refundBlockReason(Rider $rider): ?array
    {
        if ($rider->deposit_status === 'refunded') {
            return ['code' => 'DEPOSIT_ALREADY_REFUNDED', 'message' => 'คืนเงินประกันไปแล้ว'];
        }

        $collected = $this->collectedFor($rider);
        if ($collected <= 0) {
            return ['code' => 'DEPOSIT_NOTHING_TO_REFUND', 'message' => 'ไรเดอร์ยังไม่มีเงินประกันให้คืน'];
        }

        // กติกาเจ้าของ (2026-12-19): คืนเงินประกันเฉพาะไรเดอร์ที่สะสมครบยอดแล้ว
        if (! $this->isComplete($rider)) {
            $target = $this->targetFor($rider);

            return [
                'code' => 'DEPOSIT_NOT_COMPLETE',
                'message' => 'เงินประกันยังสะสมไม่ครบ (฿'.number_format($collected, 2).' จาก ฿'.number_format($target, 2)
                    .') ตามกติกาคืนเฉพาะไรเดอร์ที่สะสมครบแล้ว',
            ];
        }

        // งานที่ยังวิ่งอยู่ / ส่งแล้วแต่เงินยังไม่เคลียร์ → ยังคืนไม่ได้ (ค่าวิ่งงวดสุดท้ายยังไม่เข้า)
        $inFlight = RiderJob::where('rider_id', $rider->id)
            ->where(function ($q) {
                $q->whereIn('status', array_merge(RiderJob::ACTIVE_STATUSES, ['delivered', RiderJob::STATUS_AWAITING_RELEASE]))
                    ->orWhere(function ($q2) {
                        $q2->where('status', 'completed')->whereNull('earnings_settled_at');
                    });
            })
            ->value('job_number');

        if ($inFlight !== null) {
            return [
                'code' => 'DEPOSIT_JOB_IN_PROGRESS',
                'message' => 'ไรเดอร์ยังมีงาน #'.$inFlight.' ที่เงินยังไม่เคลียร์ ปิดงานให้เรียบร้อยก่อนคืนเงินประกัน',
            ];
        }

        return null;
    }

    /**
     * สะสมเงินประกันครบยอดแล้วหรือยัง (ไม่มียอดรวม = วางเงินแล้วถือว่าครบ)
     */
    public function isComplete(Rider $rider): bool
    {
        if ($rider->deposit_status === 'refunded') {
            return false;
        }

        if ($rider->deposit_status === 'paid') {
            return true;
        }

        $target = $this->targetFor($rider);
        $collected = $this->collectedFor($rider);

        return $collected > 0 && ($target <= 0 || $collected >= $target);
    }

    /**
     * แอดมินคืนเงินประกันตอนไรเดอร์เลิก
     *
     * - คืนเฉพาะไรเดอร์ที่สะสมครบยอดแล้ว (กติกาเจ้าของ 2026-12-19) · ยังไม่ครบ = ไม่คืน
     * - ยอดที่คืน แอดมินใส่เอง (ไม่เกินยอดที่ไรเดอร์วางไว้) · คืนไม่เต็มต้องใส่เหตุผล
     * - method wallet = เข้ากระเป๋าในระบบ (ไรเดอร์ถอนเองตามขั้นตอนปกติ)
     *   method cash/transfer = แอดมินจ่ายนอกระบบแล้ว ระบบแค่บันทึก
     * - หลังคืน: สถานะ refunded · ยอดสะสม 0 · หยุดหักงวด · (ถ้าเปิดบังคับเงินประกัน) รับงานไม่ได้จนกว่าจะวางใหม่
     *
     * @throws RiderJobException
     */
    public function refund(Rider $rider, float $amount, string $method, ?string $reference = null, ?string $note = null, ?int $adminId = null): RiderDepositRecord
    {
        $amount = round($amount, 2);
        $allowed = [RiderDepositRecord::METHOD_WALLET, RiderDepositRecord::METHOD_CASH, RiderDepositRecord::METHOD_TRANSFER];

        if (! in_array($method, $allowed, true)) {
            throw RiderJobException::notEligible('เลือกช่องทางคืนเงิน (เข้ากระเป๋า / เงินสด / โอน)', 'DEPOSIT_METHOD_INVALID');
        }

        if ($amount < 0.01) {
            throw RiderJobException::notEligible('ยอดคืนต้องมากกว่า 0', 'DEPOSIT_AMOUNT_INVALID');
        }

        $record = DB::transaction(function () use ($rider, $amount, $method, $reference, $note, $adminId) {
            /** @var Rider $locked */
            $locked = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->refundBlockReason($locked)) {
                throw RiderJobException::notEligible($reason['message'], $reason['code']);
            }

            $collected = $this->collectedFor($locked);

            if ($amount > $collected) {
                throw RiderJobException::notEligible(
                    'คืนได้ไม่เกินยอดที่ไรเดอร์วางไว้ ฿'.number_format($collected, 2),
                    'DEPOSIT_REFUND_TOO_MUCH'
                );
            }

            $withheld = round($collected - $amount, 2);
            $note = $this->cleanText($note, 500);

            if ($withheld > 0 && $note === null) {
                throw RiderJobException::notEligible(
                    'คืนไม่เต็มยอด (ไม่คืน ฿'.number_format($withheld, 2).') กรุณาใส่เหตุผล',
                    'DEPOSIT_REFUND_NOTE_REQUIRED'
                );
            }

            $record = RiderDepositRecord::create([
                'rider_id' => $locked->id,
                'type' => RiderDepositRecord::TYPE_REFUND,
                'method' => $method,
                'amount' => $amount,
                'collected_before' => $collected,
                'collected_after' => 0,
                'withheld' => $withheld,
                'reference' => $this->cleanText($reference, 100),
                'note' => $note,
                'created_by' => $adminId,
            ]);

            if ($method === RiderDepositRecord::METHOD_WALLET) {
                $wallet = Wallet::rider()->where('user_id', $locked->user_id)->lockForUpdate()->first()
                    ?? $this->wallets->getOrCreateRiderWallet($locked->user);

                $txn = $this->wallets->deposit(
                    $wallet,
                    $amount,
                    'คืนเงินประกันไรเดอร์',
                    self::REF_REFUND,
                    (int) $record->id,
                    [
                        'kind' => 'rider_deposit_refund',
                        'rider_id' => (int) $locked->id,
                        'collected_before' => $collected,
                        'withheld' => $withheld,
                        // ส่วนที่หักจากกระเป๋าใบนี้จริง → ยอดรายจ่ายสะสมลดเท่านี้ (เงินสด/โอนที่วางไว้ไม่เคยเป็นรายจ่ายของกระเป๋า)
                        'wallet_paid_amount' => min($amount, $record->collectedFromWallet((int) $wallet->id)),
                    ],
                    'refund',
                    true
                );

                $record->forceFill(['wallet_transaction_id' => $txn->id])->save();
            }

            $locked->forceFill([
                'deposit_amount' => 0,
                'deposit_status' => 'refunded',
                'deposit_per_bill' => null,
                'deposit_target' => null,
            ])->save();

            return $record;
        });

        Log::info('RiderDeposit: refunded', [
            'rider_id' => $rider->id,
            'record_id' => $record->id,
            'amount' => $amount,
            'withheld' => (float) $record->withheld,
            'method' => $method,
            'admin_id' => $adminId,
        ]);

        $this->notifyRider(
            $rider,
            '🛡️ คืนเงินประกัน ฿'.number_format($amount, 2),
            $method === RiderDepositRecord::METHOD_WALLET
                ? 'เงินประกันเข้ากระเป๋าแล้ว ถอนได้ที่หน้ารายได้ไรเดอร์'
                : 'ทีมงานคืนเงินประกันให้แล้ว ('.$record->method_text.')',
            ['event' => 'deposit_refunded', 'amount' => $amount],
        );

        return $record;
    }

    /**
     * ประวัติรายการที่แอดมินบันทึก (ใหม่สุดก่อน)
     *
     * @return \Illuminate\Support\Collection<int, RiderDepositRecord>
     */
    public function records(Rider $rider, int $limit = 20)
    {
        return RiderDepositRecord::with('creator:id,name')
            ->where('rider_id', $rider->id)
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    private function cleanText(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /**
     * แจ้งไรเดอร์ในแอป (ไม่มี LINE push) — แจ้งไม่ได้ห้ามทำให้รายการล้ม
     */
    private function notifyRider(Rider $rider, string $title, string $message, array $data): void
    {
        try {
            app(RiderNotificationService::class)->notifyUser(
                (int) $rider->user_id,
                'rider_deposit',
                $title,
                $message,
                array_merge(['type' => 'rider_deposit', 'screen' => 'rider'], $data),
            );
        } catch (\Throwable $e) {
            Log::warning('RiderDeposit: notify failed', ['rider_id' => $rider->id, 'error' => $e->getMessage()]);
        }
    }
}
