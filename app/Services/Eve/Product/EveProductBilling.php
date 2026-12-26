<?php

namespace App\Services\Eve\Product;

use App\Exceptions\EveProductException;
use App\Models\EveProductDraft;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * เงินค่าบริการของน้อง Eve: หักครั้งเดียวต่อการกด OK 1 ครั้ง และคืนเงินเองเมื่อทำไม่สำเร็จ
 *
 * กันหักซ้ำด้วยการล็อกแถวร่าง — ใครล็อกได้ก่อนเปลี่ยนสถานะเป็น processing พร้อมเลขรายการหักเงินใน transaction เดียวกัน
 * คำขอที่มาทีหลัง (กดซ้ำ / สองแท็บ / เน็ตหลุดแล้วส่งใหม่) เห็นสถานะ processing แล้วไม่หักอีก
 */
class EveProductBilling
{
    public const PAYMENT_REFERENCE = 'eve_product_fee';

    public const REFUND_REFERENCE = 'eve_product_refund';

    public function __construct(private readonly WalletService $wallets) {}

    /** ยอดเงินที่ใช้ได้ (ยังไม่มีกระเป๋า = 0) */
    public function balance(User $user): float
    {
        return round((float) (Wallet::where('user_id', $user->id)->value('balance') ?? 0), 2);
    }

    /**
     * หักค่าบริการของร่างที่ล็อกแถวไว้แล้ว (ต้องเรียกใน transaction)
     *
     * @return int|null เลขรายการใน wallet · null = แอดมินตั้งให้ใช้ฟรี
     *
     * @throws EveProductException เงินไม่พอ / กระเป๋าใช้ไม่ได้ (ไม่มีการหักเงิน)
     */
    public function charge(EveProductDraft $draft, User $user, float $fee): ?int
    {
        if ($fee <= 0) {
            return null;
        }

        $this->wallets->getOrCreateWallet($user);
        $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
        if (round((float) $wallet->balance, 2) < $fee) {
            throw self::insufficient((float) $wallet->balance, $fee);
        }

        try {
            return (int) $this->wallets->deductForService(
                $wallet,
                $fee,
                'ค่าน้อง Eve ช่วยลงสินค้า: '.mb_substr((string) $draft->field('name'), 0, 80),
                self::PAYMENT_REFERENCE,
                (int) $draft->id,
                ['draft' => $draft->uuid, 'attempt' => (int) $draft->attempt]
            )->id;
        } catch (Throwable $e) {
            // WalletService โยนข้อความภายในมา (กระเป๋าถูกล็อก ฯลฯ) — เก็บใน log ไม่ส่งให้ร้าน
            Log::warning('Eve product: wallet charge failed', ['draft_id' => $draft->id, 'error' => $e->getMessage()]);

            throw new EveProductException('WALLET_UNAVAILABLE', 'หักเงินจากกระเป๋าไม่ได้ ยังไม่มีการหักเงินค่ะ กรุณาตรวจสอบกระเป๋าเงินของคุณ', 422, array_filter(['url' => Route::has('user.wallet.index') ? route('user.wallet.index') : null, 'url_label' => 'ดูกระเป๋าเงิน']));
        }
    }

    public static function insufficient(float $balance, float $fee): EveProductException
    {
        $short = round($fee - $balance, 2);

        return new EveProductException(
            'INSUFFICIENT_BALANCE',
            'เงินในกระเป๋าไม่พอค่ะ ค่าบริการ '.self::baht($fee).' ตอนนี้มี '.self::baht($balance).' ขาดอีก '.self::baht($short).' ข้อมูลที่กรอกไว้ยังอยู่ครบ เติมเงินแล้วกลับมากด OK ได้เลย',
            422,
            ['balance' => round($balance, 2), 'short' => $short]
        );
    }

    /**
     * ปิดงานที่ทำไม่สำเร็จ + คืนเงินครั้งเดียว — เรียกซ้ำได้ ไม่คืนซ้ำ
     *
     * @param  int  $attempt  ครั้งที่กด OK ของงานนี้ (งานเก่าที่เพิ่งจบต้องไม่ไปปิดงานของครั้งใหม่)
     * @return bool true = ปิดงานในคำสั่งนี้
     */
    public function failAndRefund(int $draftId, int $attempt, string $code, string $message): bool
    {
        return DB::transaction(function () use ($draftId, $attempt, $code, $message) {
            $draft = EveProductDraft::whereKey($draftId)->lockForUpdate()->first();
            if (! $draft || $draft->status !== EveProductDraft::PROCESSING || (int) $draft->attempt !== $attempt) {
                return false;
            }

            $refunded = false;
            if ($draft->charge_tx_id !== null && $draft->refund_tx_id === null) {
                $wallet = Wallet::where('user_id', $draft->user_id)->lockForUpdate()->firstOrFail();
                $refund = $this->wallets->deposit(
                    $wallet,
                    (float) $draft->fee_amount,
                    'คืนค่าน้อง Eve ช่วยลงสินค้า (ทำไม่สำเร็จ): '.mb_substr((string) $draft->field('name'), 0, 80),
                    self::REFUND_REFERENCE,
                    (int) $draft->id,
                    ['draft' => $draft->uuid, 'attempt' => $attempt, 'charge_tx_id' => (int) $draft->charge_tx_id],
                    'refund',
                    true
                );
                $draft->refund_tx_id = $refund->id;
                $refunded = true;
            }

            $draft->forceFill([
                'status' => EveProductDraft::FAILED,
                'failure_code' => $code,
                'failure_message' => mb_substr($message.($refunded ? ' คืนเงิน '.self::baht((float) $draft->fee_amount).' เข้ากระเป๋าให้แล้วค่ะ' : ''), 0, 500),
                'finished_at' => now(),
            ])->save();

            return true;
        });
    }

    public static function baht(float $amount): string
    {
        $text = number_format($amount, 2);

        return (str_ends_with($text, '.00') ? substr($text, 0, -3) : $text).' บาท';
    }
}
