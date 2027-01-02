<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletSetting;
use App\Models\WithdrawalRequest;
use App\Services\Wallet\WalletFeeLedger;
use App\Services\Wallet\WithdrawalTaxService;
use App\Support\AccountEmail;
use App\Support\TableSort;
use App\Support\Wallet\PayoutRound;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class WithdrawalService
{
    protected $walletService;

    protected $notificationService;

    protected $taxService;

    public function __construct(WalletService $walletService, NotificationService $notificationService, WithdrawalTaxService $taxService)
    {
        $this->walletService = $walletService;
        $this->notificationService = $notificationService;
        $this->taxService = $taxService;
    }

    /** ข้อความเมื่อยังไม่มีอีเมลจริง — API จับคำว่า "อีเมล" เป็นรหัส EMAIL_REQUIRED */
    public const EMAIL_REQUIRED_MESSAGE = 'กรุณาเพิ่มอีเมลจริงของคุณก่อนถอนเงิน — ไปที่หน้าโปรไฟล์ แล้วเปลี่ยนอีเมล';

    /** ข้อความเมื่อหักค่าธรรมเนียม/ภาษีแล้วไม่เหลือยอดโอน — API ใช้ตรวจก่อนถึงขั้นตอน PIN ด้วย */
    public const AMOUNT_TOO_SMALL_MESSAGE = 'ยอดถอนน้อยเกินไป หลังหักค่าธรรมเนียมและภาษีแล้วไม่เหลือยอดโอน';

    /** ข้อความเมื่อยอดสุทธิที่คิดตอนส่งคำขอไม่ตรงกับที่หน้าจอแสดง (เงินเข้า/ออกระหว่างกรอก หรือแอดมินเปลี่ยนอัตรา) */
    public const AMOUNTS_CHANGED_MESSAGE = 'ยอดที่จะได้รับเปลี่ยนไปจากที่แสดงไว้ กรุณาตรวจยอดใหม่ แล้วกดยืนยันอีกครั้ง';

    /** ข้อความเมื่อลบบัญชีรับเงินที่ยังมีคำขอถอนค้างอยู่ */
    public const PAYOUT_ACCOUNT_IN_USE_MESSAGE = 'บัญชีนี้มีคำขอถอนเงินที่ยังไม่เสร็จ ลบได้หลังโอนเงินเสร็จ';

    /**
     * 🏦 (2026-12-23) ลบบัญชีรับเงิน — กติกาเดียวของเว็บและแอป
     *
     * มีคำขอถอนที่ยังไม่จบใช้บัญชีนี้ → ไม่ลบ (ลบแล้วแอดมินอนุมัติไม่ได้ ต้องปฏิเสธคำขอ)
     * ล็อกแถวบัญชีก่อนตรวจ: createWithdrawalRequest ล็อกแถวเดียวกัน → ลบกับยื่นถอนพร้อมกันไม่หลุด
     *
     * @return bool false = ยังลบไม่ได้เพราะมีคำขอค้าง
     */
    public function deletePayoutAccount(PaymentMethod $method): bool
    {
        return DB::transaction(function () use ($method) {
            $locked = PaymentMethod::whereKey($method->id)->lockForUpdate()->first();
            if (! $locked) {
                return true; // ถูกลบไปแล้ว (กดซ้ำ)
            }

            $inUse = WithdrawalRequest::where('user_id', $locked->user_id)
                ->where('payment_method_id', $locked->id)
                ->open()
                ->exists();
            if ($inUse) {
                return false;
            }

            $wasDefault = (bool) $locked->is_default;
            $locked->delete();

            // ลบบัญชีหลัก → ยกบัญชีล่าสุดที่ยังใช้งานขึ้นแทน (หน้าถอนจะได้มีบัญชีเลือกไว้เสมอ)
            if ($wasDefault) {
                PaymentMethod::where('user_id', $locked->user_id)->where('is_active', true)
                    ->latest('id')->first()?->update(['is_default' => true]);
            }

            return true;
        });
    }

    /**
     * 📧 (2026-12-18) ต้องมีอีเมลจริงก่อนถอนเงิน (Admin/Super Admin ข้าม)
     *
     * บัญชีที่สมัครด้วย LINE/Facebook/Google แบบกดครั้งเดียวได้อีเมลแทนชั่วคราว (@thaiprompt.local ฯลฯ)
     * เจ้าของสั่ง: สมัครง่ายที่สุด แล้วค่อยบังคับอีเมล + KYC ตอนถอนเงิน
     */
    public static function hasRequiredEmail(User $user): bool
    {
        if ($user->is_super_admin || in_array($user->role, ['admin', 'super_admin'], true)) {
            return true;
        }

        return AccountEmail::isDeliverable($user->email);
    }

    /**
     * ตรวจว่า user ผ่าน KYC แล้วหรือยัง — ทุกบัญชีรวมแอดมิน
     *
     * เรียกก่อนสร้าง withdrawal request — ป้องกันฟอกเงิน + กฎการเงิน
     * ข้อ 13 (เจ้าของตัดสิน 2026-12-19): แอดมิน/ซูเปอร์แอดมินต้องผ่าน KYC ก่อนถอนเหมือนสมาชิก (เดิมข้ามได้)
     */
    protected function isKycVerified(User $user): bool
    {
        return $user->isKycVerified();
    }

    /**
     * ค่าธรรมเนียม ภาษี (พร้อมที่มา) และยอดโอนจริงของยอดถอนที่กรอก — ทุกหน้าพรีวิวใช้ตัวนี้ สูตรเดียวกับตอนสร้างคำขอ
     *
     * @return array{amount: float, fee: float, tax: float, tax_platform_share: float, tax_breakdown: array, tax_effective_rate: float, tax_note: string, net_amount: float, payout_date: string, payout_date_text: string}
     */
    public function amounts(User $user, float $amount, string $walletType = Wallet::TYPE_PERSONAL): array
    {
        $amount = round($amount, 2);
        $wallet = $this->walletService->walletOfType($user, $walletType);
        $payoutDate = PayoutRound::next($wallet->type);
        $fee = $this->roundFee($wallet, $amount, $payoutDate);
        $quote = $this->taxService->quote($wallet, $amount);

        return ['amount' => $amount, 'fee' => $fee] + $quote->toArray() + [
            'net_amount' => round($amount - $fee - $quote->tax, 2),
            'payout_date' => $payoutDate->toDateString(),
            'payout_date_text' => PayoutRound::dateText($payoutDate),
        ];
    }

    /**
     * ค่าธรรมเนียมของคำขอนี้ = ค่าธรรมเนียมของยอดรวมทั้งรอบ − ที่คิดไปแล้วในรอบเดียวกัน
     *
     * ซอยถอน 900 + 900 ในรอบเดียวกันจึงเสียเท่าถอน 1,800 ครั้งเดียว และรอบหนึ่งเสียไม่เกินครั้งเดียว
     */
    private function roundFee(Wallet $wallet, float $amount, \DateTimeInterface $payoutDate): float
    {
        if (! $wallet->isPersonal()) {
            return 0.0;
        }

        $round = WithdrawalRequest::inRound($wallet->id, $payoutDate)
            ->selectRaw('COALESCE(SUM(amount), 0) as amount, COALESCE(SUM(fee), 0) as fee')
            ->toBase()
            ->first();

        return round(max(0.0, WalletSetting::calculateWithdrawalFee(round((float) $round->amount + $amount, 2), $wallet->type) - (float) $round->fee), 2);
    }

    /**
     * คำขอหนึ่งในรอบถูกยกเลิก/ปฏิเสธ → คิดค่าธรรมเนียมของคำขอที่ยังรอตรวจในรอบนั้นใหม่จากยอดที่เหลือ
     *
     * ยกเลิกใบที่เสียค่าธรรมเนียมไว้แล้วเหลือใบที่ฟรี = ใบที่เหลือรับค่าธรรมเนียมแทน (ถ้ายอดรวมยังถึงเกณฑ์)
     * เรียกใน transaction หลังคืนเงินเข้ากระเป๋าแล้ว (กระเป๋าถูกล็อก — ไม่มีคำขอใหม่แทรก) · คำขอที่อนุมัติแล้วไม่แตะ
     */
    private function rebalanceRoundFees(WithdrawalRequest $closed): void
    {
        $wallet = $closed->wallet;
        if (! $wallet?->isPersonal() || ! $closed->payout_date) {
            return;
        }

        $round = WithdrawalRequest::inRound($wallet->id, $closed->payout_date)->orderBy('id')->lockForUpdate()->get();
        $pending = $round->filter(fn (WithdrawalRequest $r) => $r->isPending());
        if ($pending->isEmpty()) {
            return;
        }

        $due = WalletSetting::calculateWithdrawalFee(round((float) $round->sum('amount'), 2), $wallet->type);
        $left = round(max(0.0, $due - (float) $round->reject(fn (WithdrawalRequest $r) => $r->isPending())->sum('fee')), 2);

        foreach ($pending->sortByDesc('amount') as $row) {
            $room = round((float) $row->amount - (float) $row->tax, 2);
            $fee = $left < $room ? $left : 0.0;
            $left = round($left - $fee, 2);
            $row->update(['fee' => $fee, 'net_amount' => round($room - $fee, 2)]);
        }
    }

    /**
     * กติกาค่าธรรมเนียมถอนเงินเป็นข้อความสั้น (จากค่าตั้งจริง)
     */
    public function feeText(?string $walletType = null): string
    {
        if ($walletType !== null && $walletType !== Wallet::TYPE_PERSONAL) {
            return 'ไม่มีค่าธรรมเนียมการถอน';
        }

        $fee = $this->feeAmountText();
        if ($fee === null) {
            return 'ไม่มีค่าธรรมเนียมการถอน';
        }

        $freeBelow = (float) WalletSetting::get('withdrawal_fee_free_below', 0);
        $free = rtrim(rtrim(number_format($freeBelow, 2), '0'), '.');

        return 'กระเป๋าส่วนตัว '
            .($freeBelow > 0 ? 'ถอนรวมในรอบเดียวกันไม่ถึง '.$free.' บาท ไม่มีค่าธรรมเนียม ตั้งแต่ '.$free.' บาทขึ้นไป ' : '')
            .'ค่าธรรมเนียม '.$fee.' ต่อรอบ · กระเป๋าร้านค้าและกระเป๋าไรเดอร์ไม่มีค่าธรรมเนียม';
    }

    /**
     * กติกาค่าย้ายเงินเข้ากระเป๋าส่วนตัว — อัตราเดียวกับค่าถอนเงินสด แต่คิดทุกครั้ง ไม่มียอดฟรี
     */
    public function moveFeeText(): string
    {
        $fee = $this->feeAmountText();

        return $fee === null ? 'ไม่มีค่าธรรมเนียม' : 'ค่าธรรมเนียม '.$fee.' ทุกครั้งที่ย้าย ไม่ว่ายอดเท่าใด';
    }

    /** อัตราค่าธรรมเนียมเป็นข้อความ เช่น "10 บาท" (null = ตั้งเป็นศูนย์) */
    private function feeAmountText(): ?string
    {
        $number = fn ($value): string => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
        $amount = (float) WalletSetting::get('withdrawal_fee_amount', 0);
        $min = (float) WalletSetting::get('withdrawal_fee_min', 0);
        $max = (float) WalletSetting::get('withdrawal_fee_max', 999999);

        if ($amount <= 0 && $min <= 0) {
            return null;
        }

        return (string) WalletSetting::get('withdrawal_fee_type', 'percentage') !== 'percentage'
            ? $number(max($min, min($max, $amount))).' บาท'
            : $number($amount).'%'
                .($min > 0 ? ' ขั้นต่ำ '.$number($min).' บาท' : '')
                .($max > 0 && $max < 999999 ? ' สูงสุด '.$number($max).' บาท' : '');
    }

    /**
     * กติกาถอนเงินทั้งหมดเป็นข้อความ สำหรับหน้าคู่มือ/หน้าแนะนำ — แก้ค่าตั้งแล้วข้อความเปลี่ยนตาม
     *
     * @return array{min: string, max: string, fee: string, tax: ?string, schedule: string}
     */
    public function policyTexts(): array
    {
        $baht = fn (string $key, float $default): string => rtrim(rtrim(number_format((float) WalletSetting::get($key, $default), 2), '0'), '.').' บาท';

        return [
            'min' => $baht('withdrawal_min_amount', 100),
            'max' => $baht('withdrawal_max_amount', 100000),
            'fee' => $this->feeText(),
            'tax' => $this->taxService->summary(),
            'schedule' => 'ตรวจและโอนเข้าบัญชีเป็นรอบ: '.PayoutRound::summary(),
        ];
    }

    /**
     * พรีวิวของหน้าเว็บถอนเงิน (สมาชิกและร้านค้า) = amounts() + ยอดที่เหลือในกระเป๋า + เหตุผลที่ยังส่งคำขอไม่ได้
     *
     * @return array{amount: float, fee: float, tax: float, net_amount: float, balance_after: float, can_submit: bool, errors: array<int, string>}
     */
    public function preview(User $user, float $amount, string $walletType = Wallet::TYPE_PERSONAL): array
    {
        $data = $this->amounts($user, $amount, $walletType);

        $errors = WalletSetting::validateWithdrawalAmount($data['amount']);
        if ($data['net_amount'] <= 0) {
            $errors[] = self::AMOUNT_TOO_SMALL_MESSAGE;
        }
        $wallet = $this->walletService->walletOfType($user, $walletType);
        $balanceAfter = round($wallet->availableAmount() - $data['amount'], 2);
        if ($balanceAfter < 0) {
            $errors[] = 'ยอดเงินในกระเป๋าไม่เพียงพอ';
        } elseif ($held = $this->walletService->codReserveBlocks($wallet, $data['amount'])) {
            // 🛵 เงินที่ไรเดอร์ต้องนำส่ง — เดิมรู้ตอนกดส่งแล้วเท่านั้น
            $errors[] = $held;
        }
        // มียอดค้างชำระ = ถอนไม่ได้ทุกยอด → ขึ้นเป็นเหตุผลแรก
        if ($debtMessage = DebtCollectionService::withdrawalBlockedMessage((int) $user->id)) {
            array_unshift($errors, $debtMessage);
        }

        return $data + ['balance_after' => max(0.0, $balanceAfter), 'can_submit' => $errors === [], 'errors' => array_values($errors)];
    }

    /**
     * ยอดสุทธิหลังหักค่าธรรมเนียมและภาษี — ไม่เหลือยอดโอน = ห้ามสร้างคำขอ
     *
     * @throws Exception
     */
    protected function assertNetIsPositive(float $amount, float $fee, float $tax): float
    {
        $net = round($amount - $fee - $tax, 2);
        if ($net <= 0) {
            throw new Exception(self::AMOUNT_TOO_SMALL_MESSAGE);
        }

        return $net;
    }

    /**
     * บัญชีรับเงินต้องเป็นบัญชีที่ตั้งไว้ให้กระเป๋าที่ถอน (เจ้าของสั่ง 2026-12-25: แยกบัญชีรับเงินแต่ละกระเป๋า)
     *
     * @throws Exception
     */
    private function assertAccountForWallet(PaymentMethod $method, Wallet $wallet): void
    {
        if (! $method->allowsWallet($wallet->type)) {
            throw new Exception('บัญชีนี้ไม่ได้ตั้งไว้รับเงินจาก'.$wallet->type_label.' เลือกบัญชีอื่น หรือไปตั้งค่าที่หน้าบัญชีรับเงิน');
        }
    }

    /**
     * Create withdrawal request
     *
     * @param  float|null  $expectedNetAmount  ยอดสุทธิที่หน้าจอแสดงให้ลูกค้า (null = ไม่ตรวจ)
     * @param  string  $walletType  ถอนจากกระเป๋าไหน (Wallet::TYPES)
     */
    public function createWithdrawalRequest(
        User $user,
        float $amount,
        ?int $paymentMethodId = null,
        ?string $userNote = null,
        ?string $pin = null,
        ?float $expectedNetAmount = null,
        string $walletType = Wallet::TYPE_PERSONAL
    ): WithdrawalRequest {
        // 🐛 แก้ 2026-12-18: ปัดยอดเป็น 2 ตำแหน่งก่อนทำรายการ — เดิมถอน 100.005 กันเงินจากกระเป๋า 100.00
        //    แต่บันทึก/จ่ายคำขอ 100.01 (API ของแอปปัดอยู่แล้ว เส้นทางอื่นไม่ได้ปัด)
        $amount = round($amount, 2);

        // 📧 อีเมลจริง (2026-12-18) — บัญชีสมัครด้วย LINE กดครั้งเดียวยังไม่มีอีเมลจริง
        if (! self::hasRequiredEmail($user)) {
            throw new Exception(self::EMAIL_REQUIRED_MESSAGE);
        }

        // ✅ KYC requirement (2026-04-27)
        // ทุก user ต้องผ่าน KYC ก่อนถอน — ป้องกันฟอกเงิน + กฎการเงิน
        // (2026-12-19 ข้อ 13: แอดมิน/ซูเปอร์แอดมินด้วย — ไม่มีข้อยกเว้นแล้ว)
        if (! $this->isKycVerified($user)) {
            throw new Exception(
                'กรุณายืนยันตัวตน (KYC) ก่อนถอนเงิน — '
                .'ไปที่หน้า KYC แล้วอัพโหลดเอกสารยืนยัน'
            );
        }

        // 🧾 F14/M7: มีหนี้ค้าง (ดึงคืนคอม/คืนเงิน) → ห้ามถอนจนกว่าหนี้จะถูกหักจากรายได้ครบ
        //    เดิมถอนได้ตามปกติ หนี้จึงไม่เคยถูกเก็บ (ถอนออกหมดก่อนรายได้ถัดไปจะเข้า)
        if ($blocked = DebtCollectionService::withdrawalBlockedMessage((int) $user->id)) {
            throw new Exception($blocked);
        }

        $wallet = $this->walletService->walletOfType($user, $walletType);

        // Validate wallet
        if (! $wallet->isActive()) {
            throw new Exception('กระเป๋าเงินของคุณไม่สามารถใช้งานได้');
        }

        // Validate amount
        $errors = WalletSetting::validateWithdrawalAmount($amount);
        if (! empty($errors)) {
            throw new Exception(implode(', ', $errors));
        }

        // ค่าธรรมเนียมขั้นต่ำ/แบบคงที่สูงกว่ายอดถอน → ยอดโอนจริงติดลบหรือเป็นศูนย์ ห้ามสร้างคำขอ
        // (ตรวจคร่าว ๆ ก่อน ตัวเลขที่บันทึกจริงคิดใหม่หลังล็อกกระเป๋าด้านล่าง)
        $payoutDate = PayoutRound::next($wallet->type);
        $fee = $this->roundFee($wallet, $amount, $payoutDate);
        $this->assertNetIsPositive($amount, $fee, $this->taxService->quote($wallet, $amount)->tax);

        // Check balance
        if ($wallet->balance < $amount) {
            throw new Exception('ยอดเงินในกระเป๋าไม่เพียงพอ');
        }

        // Get payment method
        $paymentMethod = null;

        if ($paymentMethodId) {
            $paymentMethod = PaymentMethod::where('id', $paymentMethodId)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->first();

            if (! $paymentMethod) {
                throw new Exception('ไม่พบบัญชีรับเงินที่เลือก หรือบัญชีถูกปิดใช้งานแล้ว');
            }
            $this->assertAccountForWallet($paymentMethod, $wallet);
        }

        // 🏦 (2026-12-21) กฎเจ้าของ: ถอนได้เฉพาะเข้าบัญชีที่แอดมินยืนยันหน้าสมุดบัญชีแล้ว
        //    ด่านเดียวของทุกเส้นทาง (เว็บสมาชิก/ร้านค้า/แอป/ไรเดอร์) · ตรวจก่อน PIN — บัญชียังไม่ผ่านไม่กินจำนวนครั้ง PIN
        //    ปิดได้ที่สวิตช์ withdraw_require_verified_bank (Admin → ตั้งค่ากระเป๋าเงิน)
        $requireVerifiedBank = PayoutAccountVerificationService::requiredForWithdrawal();
        if ($requireVerifiedBank) {
            PayoutAccountVerificationService::assertUsableForWithdrawal($paymentMethod, $user);
        }

        // ตรวจ PIN นอก DB transaction — ให้ failed attempts ถูกนับจริง
        // (ถ้าตรวจข้างในแล้ว throw จะ rollback ตัวนับไปด้วย = brute-force ได้ฟรี)
        // กระเป๋าที่ไม่ได้ตั้ง PIN ข้ามการตรวจ (ลูกค้าบอทไม่มี PIN)
        if ($wallet->hasPIN() && ! $wallet->verifyPIN((string) $pin)) {
            $wallet->incrementFailedAttempts();
            throw new Exception('PIN ไม่ถูกต้อง กรุณาลองใหม่');
        }

        return DB::transaction(function () use (
            $user,
            $wallet,
            $amount,
            $paymentMethod,
            $requireVerifiedBank,
            $userNote,
            $pin,
            $expectedNetAmount
        ) {
            $paymentType = null;
            $paymentDetails = null;

            // 🔒 lock แถวบัญชีก่อน แล้วตามด้วยกระเป๋าทันที (ห้ามสลับ)
            //    - ตอนอนุมัติล็อก คำขอ → บัญชี → กระเป๋า ถ้าที่นี่ล็อกกระเป๋าก่อนจะรอกันเป็นวง (deadlock)
            //    - ห้ามมีการอ่านแบบไม่ล็อกคั่นกลาง ไม่งั้นรายการกระเป๋าที่อ่านต่อจากนี้จะเป็นภาพเก่าก่อนได้ล็อก
            $lockedMethod = $paymentMethod
                ? PaymentMethod::whereKey($paymentMethod->id)->lockForUpdate()->first()
                : null;
            $wallet = Wallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            if ($paymentMethod) {
                // ตรวจซ้ำหลัง lock — แอดมินเพิกถอน/ผู้ใช้แก้เลขบัญชีระหว่างทาง ต้องไม่หลุดด่าน
                // และเก็บรายละเอียดบัญชีจากแถวที่ lock แล้ว (ชุดเดียวกับที่ผ่านการยืนยัน)
                $paymentMethod = $lockedMethod;

                if ($requireVerifiedBank) {
                    PayoutAccountVerificationService::assertUsableForWithdrawal($paymentMethod, $user);
                } elseif (! $paymentMethod || ! $paymentMethod->is_active) {
                    throw new Exception('ไม่พบบัญชีรับเงินที่เลือก หรือบัญชีถูกปิดใช้งานแล้ว');
                }
                $this->assertAccountForWallet($paymentMethod, $wallet);

                $paymentType = $paymentMethod->type;
                $paymentDetails = $this->getPaymentMethodDetails($paymentMethod);
            }

            if ((float) $wallet->balance < $amount) {
                throw new Exception('ยอดเงินในกระเป๋าไม่เพียงพอ');
            }

            // 🧾 คิดภาษีใหม่จากที่มาของเงินหลังล็อกกระเป๋า — ตัวเลขชุดนี้คือของจริงที่บันทึกและโอน
            //    ค่าธรรมเนียมก็คิดใหม่ตรงนี้ — ยื่นสองคำขอพร้อมกันต้องนับยอดรวมของรอบครบ
            $payoutDate = PayoutRound::next($wallet->type);
            $fee = $this->roundFee($wallet, $amount, $payoutDate);
            $quote = $this->taxService->quote($wallet, $amount);
            $netAmount = $this->assertNetIsPositive($amount, $fee, $quote->tax);

            // หน้าจอส่งยอดสุทธิที่ลูกค้าเห็นมาด้วย → ไม่ตรงให้ดูยอดใหม่ก่อน (แอปรุ่นเก่าไม่ส่ง = ไม่ตรวจ)
            if ($expectedNetAmount !== null && abs(round($expectedNetAmount, 2) - $netAmount) >= 0.005) {
                throw new Exception(self::AMOUNTS_CHANGED_MESSAGE);
            }

            // Create withdrawal request
            $request = new WithdrawalRequest([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'amount' => $amount,
                'fee' => $fee,
                'tax' => $quote->tax,
                'net_amount' => $netAmount,
                'currency' => $wallet->currency,
                'status' => 'pending',
                'payout_date' => $payoutDate,
                'payment_method_id' => $paymentMethod?->id,
                'payment_type' => $paymentType,
                'payment_details' => $paymentDetails,
                'user_note' => $userNote,
            ]);
            $request->forceFill([
                'tax_platform_share' => $quote->platformShare,
                'tax_breakdown' => $quote->lines ?: null,
            ])->save();

            // Reserve balance (deduct from wallet)
            // 🔒 (2026-07-16) เดิมส่ง PIN ว่างเสมอ — กระเป๋าที่ตั้ง PIN ไว้จะ throw
            //    'Invalid PIN' ทุกครั้ง (ฟอร์มเก็บ PIN แต่ controller ไม่เคยส่งมา)
            //    = คนตั้ง PIN ถอนเงินไม่ได้เลย + โดนนับ failed attempts ฟรี
            //    ตอนนี้ส่ง PIN จริงจากฟอร์ม — WalletService ตรวจเฉพาะกระเป๋าที่มี PIN
            $this->walletService->withdraw(
                $wallet,
                $amount,
                $pin ?? '',
                "คำขอถอนเงิน #{$request->request_id}",
                'withdrawal_request',
                $request->id
            );

            // Check if auto-approve is enabled
            //    บัญชียังไม่ยืนยัน (ยื่นได้เพราะปิดสวิตช์ไว้) → ระบบอนุมัติเองไม่ได้ ส่งเข้าคิวแอดมินแทน
            if (! WalletSetting::withdrawalRequiresApproval($amount)
                && PayoutAccountVerificationService::approvalBlockedReason($paymentMethod, $request) === null) {
                $this->approveWithdrawal($request, null);
            } else {
                // Notify user
                $this->notificationService->notifyWithdrawalRequest($user, $request);

                // Notify admins
                $this->notificationService->notifyAdminNewWithdrawal($request);
            }

            // Log action
            $this->walletService->logAction(
                $wallet,
                'transaction_attempt',
                "Withdrawal request created: {$request->request_id}",
                'info',
                ['request_id' => $request->id]
            );

            return $request;
        });
    }

    /**
     * Approve withdrawal request
     */
    public function approveWithdrawal(WithdrawalRequest $request, ?User $admin): void
    {
        if (! $request->isPending() && ! $request->isProcessing()) {
            throw new Exception('คำขอถอนเงินนี้ไม่สามารถอนุมัติได้');
        }

        DB::transaction(function () use ($request, $admin) {
            // 🔒 (2026-10-13) lock + ตรวจสถานะซ้ำ — เดิมอนุมัติทับคำขอที่ผู้ใช้เพิ่งยกเลิก (คืนเงินแล้ว)
            //    หรือแอดมินอีกคนเพิ่งปฏิเสธได้ → ผู้ใช้ได้ทั้งเงินคืนและเงินโอนจริง
            $locked = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $locked || (! $locked->isPending() && ! $locked->isProcessing())) {
                throw new Exception('คำขอถอนเงินนี้ไม่สามารถอนุมัติได้');
            }
            $request->setRawAttributes($locked->getAttributes(), true);

            // 🛡️ แยกหน้าที่: แอดมินห้ามอนุมัติคำขอถอนเงินของตัวเอง ($admin = null คืออนุมัติอัตโนมัติของระบบ)
            if ($admin && (int) $admin->id === (int) $locked->user_id) {
                throw new Exception('ห้ามอนุมัติคำขอถอนเงินของตัวเอง');
            }

            // 🧾 F14/M7: หนี้เกิดหลังยื่นคำขอ (ถูกดึงคืนคอมระหว่างรออนุมัติ) → ห้ามอนุมัติ ให้ปฏิเสธเพื่อคืนเงินเข้ากระเป๋า
            if (DebtCollectionService::hasActiveDebt((int) $locked->user_id)) {
                throw new Exception('อนุมัติไม่ได้: ผู้ใช้มียอดค้างชำระ '.number_format((float) WalletDebt::getTotalDebtForUser((int) $locked->user_id), 2).' บาท กรุณาปฏิเสธคำขอนี้ (เงินจะคืนเข้ากระเป๋า)');
            }

            // 🏦 (2026-12-22) กฎเจ้าของ: บัญชีปลายทางยังไม่ยืนยัน = ห้ามอนุมัติ (lock แถวบัญชี กันถูกเพิกถอน/แก้ระหว่างกดอนุมัติ)
            $method = $locked->payment_method_id ? PaymentMethod::whereKey($locked->payment_method_id)->lockForUpdate()->first() : null;
            if ($reason = PayoutAccountVerificationService::approvalBlockedReason($method, $locked)) {
                throw new Exception('อนุมัติไม่ได้: '.$reason);
            }

            $request->update([
                'status' => 'approved',
                'approved_by' => $admin?->id,
                'approved_at' => now(),
            ]);

            // Notify user
            $this->notificationService->notifyWithdrawalApproved($request->user, $request);

            // Log action
            $this->walletService->logAction(
                $request->wallet,
                'transaction_success',
                "Withdrawal approved: {$request->request_id}",
                'info',
                ['request_id' => $request->id, 'admin_id' => $admin?->id]
            );

            // 🏦 (2026-12-21) โอนผ่าน SCB API อัตโนมัติ (ถ้าเปิดไว้ + ยอดไม่เกินเพดาน) — ยิงหลัง commit เท่านั้น
            //    รวมคำขอที่ระบบอนุมัติเอง (ยอดต่ำกว่าเกณฑ์ต้องอนุมัติ) ซึ่งเรียกจากใน transaction ของการยื่นคำขอ
            app(\App\Services\Payout\WithdrawalPayoutService::class)->queueAfterApproval($request);
        });
    }

    /**
     * 🏦 (2026-12-21) คำขอที่กำลังโอนผ่าน SCB หรือโอนสำเร็จแล้ว ห้ามตีกลับ/ปิดด้วยสลิป — กันจ่ายซ้ำหรือคืนเงินทั้งที่เงินออกไปแล้ว
     * เรียกหลัง lockForUpdate แถวคำขอ (ฝั่งสั่งโอนก็ lock แถวเดียวกันก่อนสร้างรายการโอน)
     */
    protected function assertNoActiveBankPayout(WithdrawalRequest $locked): void
    {
        if (\App\Models\WithdrawalPayout::blocksWithdrawal((int) $locked->id)) {
            throw new Exception('คำขอนี้กำลังโอนผ่าน SCB หรือโอนสำเร็จแล้ว — รอผลจากธนาคารก่อน (ถ้าธนาคารแจ้งว่าไม่สำเร็จ ระบบจะปลดให้เอง)');
        }
    }

    /**
     * Reject withdrawal request
     */
    public function rejectWithdrawal(WithdrawalRequest $request, User $admin, string $reason): void
    {
        // ข้อ 13 (เจ้าของตัดสิน 2026-12-19): คำขอที่อนุมัติแล้วแต่โอนไม่สำเร็จ (บัญชีผิด/ธนาคารตีกลับ) → ตีกลับได้ เงินคืนกระเป๋า
        //    เดิมปฏิเสธได้เฉพาะ pending/processing — อนุมัติแล้วไม่มีทางคืนเงินนอกจากแก้ฐานข้อมูลเอง
        if (! $request->isPending() && ! $request->isProcessing() && ! $request->isApproved()) {
            throw new Exception('คำขอถอนเงินนี้ไม่สามารถปฏิเสธได้');
        }

        DB::transaction(function () use ($request, $admin, $reason) {
            // 🔒 (2026-09-25) lock + ตรวจสถานะซ้ำ — กดปฏิเสธซ้ำ/พร้อมกันต้องคืนเงินครั้งเดียว
            //    (completed = โอนสำเร็จแล้ว ห้ามตีกลับ · rejected/cancelled = คืนเงินไปแล้ว)
            $locked = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $locked || (! $locked->isPending() && ! $locked->isProcessing() && ! $locked->isApproved())) {
                throw new Exception('คำขอถอนเงินนี้ไม่สามารถปฏิเสธได้');
            }
            $this->assertNoActiveBankPayout($locked);
            $wasApproved = $locked->isApproved();
            $request->setRawAttributes($locked->getAttributes(), true);

            $request->update([
                'status' => 'rejected',
                'rejected_by' => $admin->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            // Refund balance to user
            // 🐛 แก้ 2026-12-18: allowInactiveWallet — เดิมกระเป๋าที่ถูกระงับ/ล็อก PIN คืนเงินไม่ได้
            //    ('Wallet is not active') ทั้งรายการ rollback คำขอค้าง pending แอดมินทำได้แค่ "อนุมัติ"
            $this->walletService->deposit(
                $request->wallet,
                $request->amount,
                $wasApproved
                    ? "คืนเงินจากคำขอถอนเงินที่โอนไม่สำเร็จ #{$request->request_id}"
                    : "คืนเงินจากคำขอถอนเงินที่ถูกปฏิเสธ #{$request->request_id}",
                'withdrawal_refund',
                $request->id,
                type: 'refund',
                allowInactiveWallet: true
            );
            $this->rebalanceRoundFees($request);

            // Notify user
            $this->notificationService->notifyWithdrawalRejected($request->user, $request, $reason);

            // Log action
            $this->walletService->logAction(
                $request->wallet,
                'transaction_failed',
                "Withdrawal rejected: {$request->request_id}",
                'warning',
                ['request_id' => $request->id, 'admin_id' => $admin->id, 'reason' => $reason]
            );
        });
    }

    /**
     * Complete withdrawal with transfer slip
     */
    public function completeWithdrawal(
        WithdrawalRequest $request,
        User $admin,
        $transferSlipFile,
        ?string $transferNote = null
    ): void {
        if (! $request->isApproved()) {
            throw new Exception('คำขอถอนเงินนี้ยังไม่ได้รับการอนุมัติ');
        }

        DB::transaction(function () use ($request, $admin, $transferSlipFile, $transferNote) {
            // 🔒 (2026-10-13) lock + ตรวจสถานะซ้ำ — กดยืนยันโอนซ้ำ/พร้อมกัน ต้องปิดรายการครั้งเดียว
            //    และห้ามปิดคำขอที่ถูกปฏิเสธ/ยกเลิก (คืนเงินแล้ว) ระหว่างทาง
            $locked = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isApproved()) {
                throw new Exception('คำขอถอนเงินนี้ยังไม่ได้รับการอนุมัติ หรือถูกดำเนินการไปแล้ว');
            }
            $this->assertNoActiveBankPayout($locked);
            $request->setRawAttributes($locked->getAttributes(), true);

            // 🛡️ แยกหน้าที่: แอดมินห้ามยืนยันโอนคำขอถอนเงินของตัวเอง
            if ((int) $admin->id === (int) $locked->user_id) {
                throw new Exception('ห้ามอนุมัติคำขอถอนเงินของตัวเอง');
            }

            // Upload transfer slip and convert to WebP
            $slipPath = null;
            if ($transferSlipFile) {
                $webpService = app(WebPService::class);
                $result = $webpService->convertAndStore($transferSlipFile, 'withdrawal-slips', 85);
                $slipPath = $result['path'];
            }

            try {
                $request->update([
                    'status' => 'completed',
                    'transfer_slip' => $slipPath,
                    'transfer_note' => $transferNote,
                    'transfer_completed_at' => now(),
                ]);

                // 🧾 ค่าธรรมเนียม/ภาษีที่หักไว้ → ลงบัญชีระบบ (transaction เดียวกับการปิดคำขอ)
                app(WalletFeeLedger::class)->recordWithdrawal($request);

                // Notify user
                $this->notificationService->notifyWithdrawalCompleted($request->user, $request);

                // Log action
                $this->walletService->logAction(
                    $request->wallet,
                    'transaction_success',
                    "Withdrawal completed: {$request->request_id}",
                    'info',
                    ['request_id' => $request->id, 'admin_id' => $admin->id]
                );
            } catch (\Throwable $e) {
                // rollback คืนได้แค่ฐานข้อมูล — ลบไฟล์สลิปเอง ไม่ให้ค้างบน disk public (แอดมินแนบใหม่ตอนกดอีกครั้ง)
                if ($slipPath) {
                    rescue(fn () => Storage::disk('public')->delete($slipPath));
                }

                throw $e;
            }
        });
    }

    /**
     * Cancel withdrawal request (by user)
     */
    public function cancelWithdrawal(WithdrawalRequest $request, User $user): void
    {
        if (! $request->isPending()) {
            throw new Exception('ไม่สามารถยกเลิกคำขอถอนเงินนี้ได้');
        }

        if ((int) $request->user_id !== (int) $user->id) {
            throw new Exception('คุณไม่มีสิทธิ์ยกเลิกคำขอถอนเงินนี้');
        }

        DB::transaction(function () use ($request) {
            // 🔒 (2026-09-25) lock + ตรวจสถานะซ้ำ — เดิมกดยกเลิก 2 ครั้งพร้อมกันได้เงินคืน 2 เท่า
            $locked = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isPending()) {
                throw new Exception('ไม่สามารถยกเลิกคำขอถอนเงินนี้ได้');
            }
            $request->setRawAttributes($locked->getAttributes(), true);

            $request->update([
                'status' => 'cancelled',
            ]);

            // Refund balance to user
            // 🐛 แก้ 2026-12-18: allowInactiveWallet — กระเป๋าถูกระงับ/ล็อก PIN ก็ต้องยกเลิกแล้วได้เงินที่กันไว้คืน
            $this->walletService->deposit(
                $request->wallet,
                $request->amount,
                "คืนเงินจากการยกเลิกคำขอถอนเงิน #{$request->request_id}",
                'withdrawal_cancelled',
                $request->id,
                type: 'refund',
                allowInactiveWallet: true
            );
            $this->rebalanceRoundFees($request);

            // Log action
            $this->walletService->logAction(
                $request->wallet,
                'transaction_failed',
                "Withdrawal cancelled by user: {$request->request_id}",
                'info',
                ['request_id' => $request->id]
            );
        });
    }

    /**
     * Get payment method details for withdrawal
     */
    protected function getPaymentMethodDetails(PaymentMethod $method): array
    {
        $details = [
            'type' => $method->type,
            'name' => $method->name,
        ];

        if ($method->isPromptPay() || $method->isBankTransfer()) {
            $details['account_name'] = $method->account_name;
            $details['account_number'] = $method->account_number;
            if ($method->bank_name) {
                $details['bank_name'] = $method->bank_name;
            }
            // 🏦 (2026-12-21) รหัสธนาคาร (ถ้ามี) — ใช้ตอนโอนผ่าน API ธนาคาร
            if ($method->bank_code) {
                $details['bank_code'] = $method->bank_code;
            }
        } elseif ($method->isPayPal()) {
            $details['paypal_email'] = $method->paypal_email;
        }

        return $details;
    }

    /**
     * Get user's withdrawal requests
     */
    public function getUserWithdrawals(User $user, int $perPage = 20)
    {
        return WithdrawalRequest::where('user_id', $user->id)
            ->with(['wallet', 'paymentMethod', 'approvedBy', 'rejectedBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)->withQueryString();
    }

    /**
     * Get pending withdrawal requests for admin
     */
    public function getPendingWithdrawals(int $perPage = 20)
    {
        return WithdrawalRequest::pending()
            ->with(['user', 'wallet', 'paymentMethod'])
            ->orderBy('created_at', 'asc')
            ->paginate($perPage)->withQueryString();
    }

    /**
     * Get all withdrawal requests for admin
     */
    public function getAllWithdrawals(array $filters = [], int $perPage = 20, ?TableSort $sort = null)
    {
        $query = WithdrawalRequest::with(['user', 'wallet', 'paymentMethod', 'approvedBy', 'rejectedBy']);

        // Apply filters
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        if (! empty($filters['payment_type'])) {
            $query->where('payment_type', $filters['payment_type']);
        }

        if (in_array($filters['wallet_type'] ?? null, Wallet::TYPES, true)) {
            $query->whereHas('wallet', fn ($q) => $q->where('type', $filters['wallet_type']));
        }

        // due=1 = ถึงวันโอนแล้วและยังไม่ได้โอน
        if (! empty($filters['due'])) {
            $query->open()->due();
        }

        return ($sort ? $sort->apply($query, 'id') : $query->orderBy('created_at', 'desc'))->paginate($perPage)->withQueryString();
    }

    /**
     * Get withdrawal statistics
     */
    public function getWithdrawalStatistics(User $user): array
    {
        // 🐛 (2026-10-29) เดิมใช้ builder ตัวเดียวต่อ scope ไปเรื่อย ๆ — scope ไปเติม where
        //    ลง builder เดิม (completed แล้ว pending แล้ว ...) ตัวเลขหลังตัวแรกเลยเป็น 0 หมด
        //    ตอนนี้เริ่ม query ใหม่ทุกตัว
        $requests = fn () => WithdrawalRequest::where('user_id', $user->id);

        return [
            'total_requested' => $requests()->sum('amount'),
            'total_completed' => $requests()->completed()->sum('net_amount'),
            'total_pending' => $requests()->pending()->sum('amount'),
            'total_fees' => $requests()->completed()->sum('fee'),
            'total_tax' => $requests()->completed()->sum('tax'),
            'count_pending' => $requests()->pending()->count(),
            'count_approved' => $requests()->approved()->count(),
            'count_completed' => $requests()->completed()->count(),
            'count_rejected' => $requests()->rejected()->count(),
        ];
    }
}
