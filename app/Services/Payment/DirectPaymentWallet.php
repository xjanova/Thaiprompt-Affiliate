<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\SmsPaymentNotification;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\WalletService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 💰 (2026-12-29) ทุกการซื้อผ่านกระเป๋าเงิน — แม้ลูกค้าสแกนจ่าย/โอน/รูดบัตรเพื่อซื้อของชิ้นนั้นโดยตรง (เจ้าของสั่ง)
 *
 * เงินที่ลูกค้าจ่ายเข้ากระเป๋าส่วนตัวก่อน แล้วตัดค่าสินค้าทันที ประวัติกระเป๋าจึงมีครบทุกการซื้อ
 * เศษสตางค์ยืนยันยอด (หรือเงินที่โอนเกินมา) เหลืออยู่ในกระเป๋า เป็นเงินของลูกค้า
 *
 * ไม่ผ่านกระเป๋า:
 *   - จ่ายด้วยกระเป๋าอยู่แล้ว / เก็บเงินปลายทาง / บัตร NFC (เงินออกจากกระเป๋าไปตั้งแต่ตอนเติมบัตร)
 *   - โอนเข้าบัญชีของร้าน Enterprise โดยตรง (เงินไม่ได้เข้าบริษัท ใส่กระเป๋าให้ = สร้างเงินที่ไม่มีจริง)
 *   - บิลที่ไม่มีบัญชีสมาชิก (ผู้เยี่ยมชม)
 *
 * บันทึกกระเป๋าไม่สำเร็จห้ามทำให้ออเดอร์ที่จ่ายเงินแล้วค้าง → log ให้แอดมินตาม แล้วไปต่อ
 */
class DirectPaymentWallet
{
    /** วิธีชำระที่ไม่มีเงินก้อนใหม่เข้าบริษัท ณ ตอนจ่าย */
    private const NO_NEW_MONEY = ['wallet', 'cash_on_delivery', 'cod', 'nfc_card'];

    public function __construct(private WalletService $wallets) {}

    /**
     * เงินค่าออเดอร์เข้าแล้ว: เข้ากระเป๋าผู้ซื้อ แล้วตัดชำระออเดอร์
     *
     * เรียกใน transaction ที่ล็อกออเดอร์ไว้แล้ว ก่อนตั้งออเดอร์เป็นจ่ายแล้ว (ประวัติจะได้เรียง เข้า → ตัด → เงินคืน)
     *
     * @param  PaymentTransaction|null  $bill  บิลที่รับเงิน (null = แอดมินยืนยันเองโดยไม่มีบิล)
     * @param  float|null  $verifiedAmount  ยอดที่ผู้ให้บริการบัตรยืนยันว่าเก็บได้จริง
     * @return array{received:float, charged:float, kept:float}|null null = ไม่ได้ผ่านกระเป๋า
     */
    public function passOrder(Order $order, ?PaymentTransaction $bill, ?float $verifiedAmount = null): ?array
    {
        $method = (string) ($bill->payment_method ?? $order->payment_method);
        $due = round((float) $order->total_amount, 2);
        if ($due <= 0 || ! $order->user_id || ! self::appliesTo($method, $bill?->store_id)) {
            return null;
        }

        return $this->pass(
            User::withTrashed()->find($order->user_id),
            $bill,
            $due,
            $verifiedAmount,
            [WalletIncomeSource::ORDER_PAYMENT_IN, (int) $order->id, 'เงินเข้าเพื่อชำระคำสั่งซื้อ #'.$order->order_number],
            ['order', (int) $order->id, 'ชำระคำสั่งซื้อ #'.$order->order_number],
            ['order_id' => $order->id, 'order_number' => $order->order_number, 'payment_method' => $method]
        );
    }

    /**
     * บิลทำนายไพ่ที่ลูกค้าจ่ายตรง (บิลปิดเป็นจ่ายแล้ว) — แบบเดียวกับออเดอร์
     *
     * @return array{received:float, charged:float, kept:float}|null
     */
    public function passTarot(PaymentTransaction $bill): ?array
    {
        $due = round((float) data_get($bill->metadata, 'original_amount', $bill->amount), 2);
        if ($due <= 0 || ! $bill->user_id || ! $bill->isCompleted() || ! self::appliesTo((string) $bill->payment_method, $bill->store_id)) {
            return null;
        }

        return $this->pass(
            User::withTrashed()->find($bill->user_id),
            $bill,
            $due,
            null,
            [WalletIncomeSource::TAROT_PAYMENT_IN, (int) $bill->id, 'เงินเข้าเพื่อชำระค่าทำนายไพ่'],
            ['tarot_payment', (int) $bill->id, 'ชำระค่าทำนายไพ่'],
            ['payment_method' => $bill->payment_method]
        );
    }

    /**
     * จ่ายวิธีนี้แล้วเงินเข้าบริษัทเป็นก้อนใหม่ (จึงผ่านกระเป๋าก่อน) — หน้าจ่ายเงินและการแนบสลิปใช้กฎเดียวกัน
     */
    public static function appliesTo(string $method, ?int $storeId): bool
    {
        return ! in_array($method, self::NO_NEW_MONEY, true)
            && ! ($method === 'bank_transfer' && VendorStore::receivesTransfersDirectly($storeId));
    }

    /**
     * @param  array{0:string, 1:int, 2:string}  $in  [reference_type, reference_id, คำอธิบาย] ของเงินเข้า
     * @param  array{0:string, 1:int, 2:string}  $out  แบบเดียวกันของรายการตัดชำระ
     * @return array{received:float, charged:float, kept:float}|null
     */
    private function pass(?User $buyer, ?PaymentTransaction $bill, float $due, ?float $verifiedAmount, array $in, array $out, array $context): ?array
    {
        if (! $buyer) {
            return null;
        }

        try {
            // savepoint: ล้มแล้วย้อนเฉพาะสองรายการนี้ ออเดอร์ยังเป็นจ่ายแล้วได้
            return DB::transaction(function () use ($buyer, $bill, $due, $verifiedAmount, $in, $out, $context) {
                if ($this->alreadyRecorded($in, $out)) {
                    Log::warning('DirectPaymentWallet: มีรายการกระเป๋าของการซื้อนี้แล้ว — ไม่บันทึกซ้ำ', $context + ['transaction_id' => $bill?->id]);

                    return null;
                }

                $received = $this->receivedAmount($bill, $due, $verifiedAmount);
                $charged = min($received, $due);
                if ($received < $due) {
                    Log::warning('DirectPaymentWallet: เงินเข้าน้อยกว่าราคาสินค้า — ตัดเท่าที่ได้รับ ไม่ตัดเงินเดิมในกระเป๋า', $context + ['received' => $received, 'due' => $due]);
                }

                $metadata = array_filter($context + ['payment_transaction_id' => $bill?->id], fn ($value) => $value !== null);
                $this->wallets->depositAndCharge(
                    $this->wallets->getOrCreateWallet($buyer),
                    $received,
                    $charged,
                    ['reference_type' => $in[0], 'reference_id' => $in[1], 'description' => $in[2], 'metadata' => $metadata],
                    ['reference_type' => $out[0], 'reference_id' => $out[1], 'description' => $out[2], 'metadata' => $metadata + ['funded_by' => $in[0]]]
                );

                $flow = ['received' => $received, 'charged' => $charged, 'kept' => round($received - $charged, 2)];
                // ให้หน้าสั่งซื้อสำเร็จบอกลูกค้าได้ว่าเงินเข้าเท่าไร ตัดเท่าไร เหลือเท่าไร
                $bill?->update(['metadata' => array_merge($bill->metadata ?? [], ['wallet_flow' => $flow])]);

                return $flow;
            });
        } catch (\Throwable $e) {
            TransactionGuard::rethrowIfAborted($e);

            Log::critical('DirectPaymentWallet: บันทึกเงินผ่านกระเป๋าไม่สำเร็จ — การซื้อนี้จ่ายแล้วแต่ไม่มีในประวัติกระเป๋า', $context + [
                'transaction_id' => $bill?->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function alreadyRecorded(array $in, array $out): bool
    {
        return WalletTransaction::where('status', 'completed')
            ->where(fn ($q) => $q
                ->where(fn ($credit) => $credit->where('reference_type', $in[0])->where('reference_id', $in[1]))
                ->orWhere(fn ($debit) => $debit->where('reference_type', $out[0])->where('reference_id', $out[1])->whereIn('type', WalletTransaction::OUTGOING_TYPES)))
            ->exists();
    }

    /**
     * เงินที่ได้รับจริง — เชื่อหลักฐานก่อนตัวเลขในบิล: ผู้ให้บริการบัตร → แจ้งเตือนธนาคาร → ราคาก่อนบวกเศษสตางค์
     * (แอดมินกดยืนยันเองโดยไม่มีหลักฐานยอด = นับแค่ราคาสินค้า ไม่แถมเศษสตางค์ที่ไม่รู้ว่าโอนมาจริงไหม)
     */
    private function receivedAmount(?PaymentTransaction $bill, float $due, ?float $verifiedAmount): float
    {
        if ($verifiedAmount !== null && $verifiedAmount > 0) {
            return round($verifiedAmount, 2);
        }
        if (! $bill) {
            return $due;
        }

        // matched_transaction_id ใช้ร่วมกับเลขบิลดูดวง (เลขชนกันได้) → เชื่อเฉพาะใบที่ยอดตรงกับบิลนี้เป๊ะ
        $amount = round((float) $bill->amount, 2);
        $transferredInFull = SmsPaymentNotification::where('matched_transaction_id', $bill->id)
            ->where('type', 'credit')
            ->whereIn('status', ['matched', 'confirmed'])
            ->whereBetween('amount', [$amount - 0.001, $amount + 0.001])
            ->exists();

        return $transferredInFull ? $amount : round((float) data_get($bill->metadata, 'original_amount', $amount), 2);
    }
}
