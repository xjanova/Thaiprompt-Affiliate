<?php

namespace App\Services;

use App\Events\NewTransactionCreated;
use App\Jobs\VerifyWalletTopupSlipJob;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\SmsPaymentNotification;
use App\Models\UniquePaymentAmount;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Services\Payment\CompanyBankAccount;
use App\Services\Payment\DirectPaymentWallet;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PromptPayProvider;
use App\Support\Wallet\TopupSlips;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PaymentGatewayService
{
    /**
     * payment_method ของบิลเติมเงินแบบ "โอนแล้วแนบสลิป" — ต้องรอแอดมินอนุมัติเท่านั้น
     * แยกจาก 'bank_transfer' เพื่อไม่ให้ระบบ SMS จับคู่ยอดแล้วอนุมัติเอง (ดู processBankTransfer)
     */
    public const BANK_SLIP_METHOD = 'bank_transfer_slip';

    protected $walletService;

    protected $notificationService;

    public function __construct(WalletService $walletService, NotificationService $notificationService)
    {
        $this->walletService = $walletService;
        $this->notificationService = $notificationService;
    }

    /**
     * Process PromptPay deposit
     */
    public function processPromptPayDeposit(User $user, float $amount, array $metadata = []): array
    {
        if (! WalletSetting::isPaymentMethodEnabled('promptpay')) {
            throw new Exception('PromptPay ไม่สามารถใช้งานได้ในขณะนี้');
        }

        // Validate amount
        $errors = WalletSetting::validateDepositAmount($amount);
        if (! empty($errors)) {
            throw new Exception(implode(', ', $errors));
        }

        // Generate PromptPay QR Code
        // In production, you would integrate with a real PromptPay API
        $qrCode = $this->generatePromptPayQRCode($amount, $metadata);

        return [
            'status' => 'pending',
            'payment_method' => 'promptpay',
            'amount' => $amount,
            'qr_code' => $qrCode,
            'reference' => 'PP'.strtoupper(uniqid()),
            'expires_at' => now()->addMinutes(15),
        ];
    }

    /**
     * Verify PromptPay payment
     */
    public function verifyPromptPayPayment(string $reference): bool
    {
        // 🐛 (2026-12-21) เดิม return true เสมอ → หน้า /wallet/deposit/verify/{ref} บอก "ชำระเงินสำเร็จ" ทุกเลขที่ใส่มา
        //    ตอนนี้ตอบตามสถานะจริงของบิลเติมเงิน (completed เท่านั้น)
        return PaymentTransaction::where('transaction_id', $reference)
            ->where('type', 'wallet_topup')
            ->where('status', 'completed')
            ->exists();
    }

    /**
     * Process Stripe payment
     */
    public function processStripePayment(User $user, float $amount, string $paymentMethodId): array
    {
        // 🚨 (2026-11-04) ปิดถาวรจนกว่าจะเชื่อม Stripe API จริง — โค้ดด้านล่างเติมเงินเข้ากระเป๋า
        //    โดย "ไม่ได้ตัดบัตรเลย" (มีแค่ comment ว่า In production, integrate...) ถ้ามีใครเปิด
        //    wallet setting stripe_enabled ผู้ใช้ทุกคนจะเสกเงินเข้ากระเป๋าได้ฟรี
        //    ใช้ Stripe Checkout ของออเดอร์ (OrderStripeService) ซึ่งตรวจยอดจริงแทน
        Log::warning('Blocked unverified Stripe wallet deposit attempt', ['user_id' => $user->id, 'amount' => $amount]);
        throw new Exception('ช่องทาง Stripe สำหรับเติมกระเป๋ายังไม่เปิดให้บริการ — กรุณาใช้ PromptPay');
        if (! WalletSetting::isPaymentMethodEnabled('stripe')) {
            throw new Exception('Stripe ไม่สามารถใช้งานได้ในขณะนี้');
        }

        // Validate amount
        $errors = WalletSetting::validateDepositAmount($amount);
        if (! empty($errors)) {
            throw new Exception(implode(', ', $errors));
        }

        try {
            // In production, integrate with Stripe API
            // \Stripe\Stripe::setApiKey(env('STRIPE_SECRET'));
            // $charge = \Stripe\Charge::create([...]);

            $wallet = $this->walletService->getOrCreateWallet($user);

            // Create deposit transaction
            $transaction = $this->walletService->deposit(
                $wallet,
                $amount,
                'Stripe deposit',
                'stripe_payment',
                null,
                ['payment_method_id' => $paymentMethodId]
            );

            // Notify user
            $this->notificationService->notifyDeposit($user, $amount);

            return [
                'status' => 'success',
                'transaction_id' => $transaction->transaction_id,
                'amount' => $amount,
            ];
        } catch (Exception $e) {
            Log::error('Stripe payment failed: '.$e->getMessage());
            throw new Exception('การชำระเงินผ่าน Stripe ล้มเหลว: '.$e->getMessage());
        }
    }

    /**
     * Process PayPal payment
     */
    public function processPayPalPayment(User $user, float $amount, string $orderId): array
    {
        // 🚨 (2026-11-04) ปิดถาวรจนกว่าจะเชื่อม PayPal API จริง — โค้ดด้านล่างเติมเงินโดยไม่ตรวจ/ไม่ capture order
        Log::warning('Blocked unverified PayPal wallet deposit attempt', ['user_id' => $user->id, 'amount' => $amount]);
        throw new Exception('ช่องทาง PayPal สำหรับเติมกระเป๋ายังไม่เปิดให้บริการ — กรุณาใช้ PromptPay');
        if (! WalletSetting::isPaymentMethodEnabled('paypal')) {
            throw new Exception('PayPal ไม่สามารถใช้งานได้ในขณะนี้');
        }

        // Validate amount
        $errors = WalletSetting::validateDepositAmount($amount);
        if (! empty($errors)) {
            throw new Exception(implode(', ', $errors));
        }

        try {
            // In production, integrate with PayPal API
            // Verify PayPal order and capture payment

            $wallet = $this->walletService->getOrCreateWallet($user);

            // Create deposit transaction
            $transaction = $this->walletService->deposit(
                $wallet,
                $amount,
                'PayPal deposit',
                'paypal_payment',
                null,
                ['order_id' => $orderId]
            );

            // Notify user
            $this->notificationService->notifyDeposit($user, $amount);

            return [
                'status' => 'success',
                'transaction_id' => $transaction->transaction_id,
                'amount' => $amount,
            ];
        } catch (Exception $e) {
            Log::error('PayPal payment failed: '.$e->getMessage());
            throw new Exception('การชำระเงินผ่าน PayPal ล้มเหลว: '.$e->getMessage());
        }
    }

    /**
     * รับคำขอฝากเงินแบบโอนธนาคาร + แนบสลิป → สร้างบิลเติมเงิน "รอแอดมินตรวจ"
     *
     * 🐛 (2026-11-09) เดิมฟังก์ชันนี้แค่เก็บไฟล์สลิปแล้วคืนเลขอ้างอิง "BT…" ที่ไม่ได้บันทึกที่ไหนเลย
     *    ไม่มีแถวใน DB ให้แอดมินเห็น/อนุมัติ → ลูกค้าโอนเงินแล้วได้ข้อความ "รอตรวจสอบ 1-24 ชม." แต่เงินไม่มีวันเข้า
     *    และ getAvailablePaymentMethods() เปิดช่องทางนี้แบบ hardcode (ไม่อ่าน bank_transfer_enabled) ฟอร์มจึงโชว์บน prod อยู่
     *
     * ตอนนี้:
     *  - ต้องเปิด bank_transfer_enabled ก่อน (ปิดอยู่ = ปฏิเสธ)
     *  - เก็บสลิปใน disk 'local' (ส่วนตัว) — สลิปมีชื่อ/เลขบัญชีผู้โอน (PDPA) ห้ามอยู่ใน public
     *  - สร้าง PaymentTransaction type=wallet_topup, payment_method=bank_transfer_slip, status=pending, ไม่มีวันหมดอายุ
     *    บิลนี้โผล่ในคิว "รออนุมัติ" ของแอป SMS Checker → แอดมินกดอนุมัติ = PaymentService::completePayment (ครั้งเดียว)
     *  - ใช้ payment_method แยก (ไม่ใช่ 'bank_transfer') โดยตั้งใจ:
     *      1) ไม่ให้ model สร้าง unique amount (เติมทศนิยม) — ลูกค้าโอนไปแล้วด้วยยอดกลม
     *      2) ไม่ให้ SMS fallback ขั้นที่ 2 (จับคู่ยอดตรงๆ ของ promptpay/bank_transfer แล้วอนุมัติอัตโนมัติ) หยิบบิลนี้
     *         — บิลยอดกลมที่สร้าง "หลัง" โอน จะถูกจับกับ SMS ยอดเท่ากันของคนอื่นที่มาทีหลัง = แนบสลิปปลอมแล้วได้เงินจริง
     *  - สลิปเดียวกัน (sha256 เดียวกัน) ส่งซ้ำไม่ได้ ถ้าบิลเดิมยังรอตรวจหรืออนุมัติไปแล้ว
     *
     * @param  User  $user  ผู้ฝากเงิน
     * @param  float  $amount  ยอดที่ลูกค้าแจ้งว่าโอน (บาท)
     * @param  \Illuminate\Http\UploadedFile  $slipFile  รูปสลิป
     * @param  array  $metadata  note / ip_address / wallet_type
     * @return array{status:string,payment_method:string,amount:float,reference:string,transaction:PaymentTransaction}
     *
     * @throws Exception ข้อความภาษาไทยที่แสดงให้ลูกค้าได้
     */
    public function processBankTransfer(User $user, float $amount, $slipFile, array $metadata = []): array
    {
        // 🏦 (2026-12-21) ต้องเปิดสวิตช์ + ตั้งบัญชีรับโอนของบริษัทแล้ว (ไม่มีบัญชี = ลูกค้าไม่รู้ว่าต้องโอนไปไหน)
        $company = app(CompanyBankAccount::class);
        if (! $company->bankTransferAvailable()) {
            throw new Exception('ช่องทางโอนผ่านธนาคารยังไม่เปิดให้บริการ — กรุณาใช้พร้อมเพย์');
        }
        $receiving = $company->resolve();

        // Validate amount
        $errors = WalletSetting::validateDepositAmount($amount);
        if (! empty($errors)) {
            throw new Exception(implode(', ', $errors));
        }

        $amount = round($amount, 2);
        $slipHash = hash_file('sha256', $slipFile->getRealPath());
        $slipKey = 'slip:'.$slipHash;

        // สลิปใบเดิมถูกใช้ไปแล้ว (ยังรอตรวจ/อนุมัติแล้ว) → ไม่สร้างบิลซ้ำ · บิลที่ถูกปฏิเสธ/ยกเลิกส่งใหม่ได้
        $duplicate = $this->billUsingSlip($slipHash);
        if ($duplicate) {
            throw new Exception('สลิปนี้ถูกส่งไปแล้ว (รหัสอ้างอิง '.$duplicate->transaction_id.') กรุณารอแอดมินตรวจสอบ');
        }

        $slipPath = null;

        try {
            // เก็บสลิปแบบส่วนตัว — ดูได้ผ่าน API ของเครื่องแอดมินเท่านั้น
            $slipPath = $slipFile->store('bank-transfer-slips/'.now()->format('Y/m'), 'local');
            if (! $slipPath) {
                throw new Exception('store() returned false');
            }

            $transaction = PaymentTransaction::create([
                'user_id' => $user->id,
                'store_id' => VendorStore::getPlatformStoreId(),
                'type' => 'wallet_topup',
                'payment_method' => self::BANK_SLIP_METHOD,
                'status' => 'pending',
                'amount' => $amount,
                'currency' => 'THB',
                'gateway' => 'manual_slip',
                'gateway_transaction_id' => $slipKey,
                // ไม่มีวันหมดอายุ: ลูกค้าโอนเงินไปแล้ว ต้องรอแอดมินตัดสินเท่านั้น (อนุมัติ/ปฏิเสธ)
                'expired_at' => null,
                'metadata' => [
                    'source' => 'deposit_bank_transfer',
                    'original_amount' => $amount,
                    'wallet_type' => Wallet::normalizeType($metadata['wallet_type'] ?? null),
                    'slip_path' => $slipPath,
                    'slip_disk' => 'local',
                    'slip_sha256' => $slipHash,
                    'slip_original_name' => mb_substr((string) $slipFile->getClientOriginalName(), 0, 120),
                    'note' => isset($metadata['note']) ? mb_substr((string) $metadata['note'], 0, 500) : null,
                    'ip_address' => $metadata['ip_address'] ?? null,
                    'requires_admin_review' => true,
                    // บัญชีที่โชว์ให้ลูกค้าโอนตอนส่งคำขอ (ไว้ตรวจย้อนหลัง — เลขบัญชีเก็บแค่ 4 หลักท้าย)
                    'receiving_account' => [
                        'source' => $receiving['source'] ?? null,
                        'id' => $receiving['id'] ?? null,
                        'bank_name' => $receiving['bank_name'] ?? null,
                        'account_last4' => substr(preg_replace('/\D/', '', (string) ($receiving['account_number'] ?? '')), -4),
                    ],
                ],
            ]);
        } catch (Exception $e) {
            if ($slipPath) {
                Storage::disk('local')->delete($slipPath);
            }
            Log::error('Bank transfer processing failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            throw new Exception('บันทึกคำขอฝากเงินไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        Log::info('Bank transfer deposit: pending admin review', [
            'transaction_id' => $transaction->transaction_id,
            'user_id' => $user->id,
            'amount' => $amount,
        ]);

        $this->announceSlipBill($transaction);

        return [
            'status' => 'pending',
            'payment_method' => self::BANK_SLIP_METHOD,
            'amount' => $amount,
            'reference' => $transaction->transaction_id,
            'transaction' => $transaction,
        ];
    }

    /**
     * บิลที่ใช้รูปสลิปไฟล์นี้อยู่ (รอตรวจ/เติมเงินแล้ว) ไม่ว่าจะเป็นใบล่าสุดหรือใบก่อนหน้าของบิลนั้น
     */
    private function billUsingSlip(string $slipHash): ?PaymentTransaction
    {
        return PaymentTransaction::where('type', 'wallet_topup')
            ->where('payment_method', self::BANK_SLIP_METHOD)
            ->whereIn('status', ['pending', 'processing', 'completed'])
            // sha256 ยาว 64 ตัว ค้นเป็นข้อความใน metadata ได้โดยไม่ชนค่าอื่น (ใบก่อนหน้าอยู่ใน slip_history)
            ->where(fn ($q) => $q->where('gateway_transaction_id', 'slip:'.$slipHash)->orWhere('metadata', 'like', '%'.$slipHash.'%'))
            ->first();
    }

    /**
     * แนบสลิปกับบิลโอนธนาคาร — ใบแรก (บิลยอดเฉพาะ เช่น ฿100.37 ที่ SMS ไม่มา/โอนยอดไม่ตรง) หรือใบเพิ่มบนบิลที่รอตรวจ
     *
     * ใช้บิลใบเดิม ไม่สร้างใหม่: ยอดจองยังผูกกับบิลนี้ → SMS ที่มาทีหลังจับคู่ได้ และเติมเงินครั้งเดียว
     * (completePayment ล็อกบิล) · แนบแล้วบิลไม่หมดอายุ รอผล SlipOK หรือแอดมิน
     * แนบเพิ่ม (2026-12-26): ใบเดิมไม่ถูกทับ เก็บไว้ให้แอดมินดูครบ (TopupSlips) แล้วระบบตรวจใบใหม่ให้อีกรอบ
     *
     * @param  PaymentTransaction  $bill  บิลของลูกค้าคนนี้ (ผู้เรียกต้องตรวจเจ้าของแล้ว)
     * @param  \Illuminate\Http\UploadedFile  $slipFile  รูปสลิป
     *
     * @throws Exception ข้อความภาษาไทยที่แสดงให้ลูกค้าได้
     */
    public function attachSlipToBankBill(PaymentTransaction $bill, $slipFile): PaymentTransaction
    {
        return $this->attachSlip($bill, $slipFile);
    }

    /**
     * 🧾 (2026-12-29) แนบสลิปของออเดอร์: โอนแล้วแต่ระบบยังไม่เห็นเงินเข้า (ธนาคารไม่ส่งแจ้งเตือน/โอนยอดไม่ตรง)
     *
     * บิลของออเดอร์กลายเป็นบิลเติมกระเป๋าที่ "ผูกว่าจะจ่ายออเดอร์นี้" ใช้ด่านตรวจและหน้าแอดมินชุดเดียวกับสลิปเติมเงิน
     * ตรวจผ่าน = เงินเข้ากระเป๋าก่อน แล้วระบบตัดจ่ายออเดอร์ให้ (PaymentService::payOrderFromTopup)
     * ออเดอร์หมดเวลาไปแล้วก็แนบได้ เงินจะอยู่ในกระเป๋าลูกค้า ไม่ต้องรอแอดมินคืน
     *
     * @param  Order  $order  ออเดอร์ของลูกค้าคนนี้ (ผู้เรียกต้องตรวจเจ้าของแล้ว)
     * @param  \Illuminate\Http\UploadedFile  $slipFile  รูปสลิป
     * @param  string|null  $transactionId  รหัสบิลที่ลูกค้าโอนตามยอดนั้น (null = ใบล่าสุด)
     *
     * @throws Exception ข้อความภาษาไทยที่แสดงให้ลูกค้าได้
     */
    public function attachSlipToOrder(Order $order, $slipFile, ?string $transactionId = null): PaymentTransaction
    {
        $bill = $this->orderSlipBill($order, true);
        if (! $bill) {
            $bills = $this->orderBillsForSlip($order);
            $bill = $transactionId ? $bills->firstWhere('transaction_id', $transactionId) : $bills->first();
        }
        if (! $bill) {
            throw new Exception('คำสั่งซื้อนี้ไม่มีรายการโอนที่แนบสลิปได้ กรุณาแจ้งฝ่ายสนับสนุนพร้อมสลิปและเลขคำสั่งซื้อ');
        }

        return $this->attachSlip($bill, $slipFile, $order);
    }

    /**
     * บิลสลิปของออเดอร์นี้ (ใบล่าสุด) — null = ยังไม่เคยแนบสลิป
     *
     * @param  bool  $openOnly  true = เฉพาะที่ยังรอตรวจ
     */
    public function orderSlipBill(Order $order, bool $openOnly = false): ?PaymentTransaction
    {
        return PaymentTransaction::where('user_id', $order->user_id)
            ->where('type', 'wallet_topup')
            ->where('payment_method', self::BANK_SLIP_METHOD)
            ->where('metadata->'.PaymentService::TOPUP_PAYS_ORDER, $order->id)
            ->when($openOnly, fn ($q) => $q->whereIn('status', ['pending', 'processing']))
            ->latest('id')
            ->first();
    }

    /** แนบสลิปได้ภายในกี่วันหลังออกบิล (สลิปเก่าเกิน 3 วันระบบไม่ตัดสินเอง แอดมินตรวจ) */
    private const ORDER_SLIP_DAYS = 7;

    /**
     * บิลโอน/พร้อมเพย์ของออเดอร์ที่แนบสลิปได้ (ใหม่สุดก่อน) — ว่าง = ไม่มี (จ่ายแล้ว / วิธีอื่น / เกินเวลา / โอนเข้าบัญชีร้านเอง)
     *
     * มีได้หลายใบ: บิลหมดเวลาแล้วระบบออกยอดใหม่ ลูกค้าอาจโอนตามยอดเก่าไปแล้ว จึงต้องให้เลือกยอดที่โอนจริง
     *
     * @return Collection<int, PaymentTransaction>
     */
    public function orderBillsForSlip(Order $order): Collection
    {
        if (in_array($order->payment_status, ['paid', 'refunded'], true)) {
            return collect();
        }

        return PaymentTransaction::where('order_id', $order->id)
            ->where('user_id', $order->user_id)
            ->where('type', 'order_payment')
            ->whereIn('payment_method', PaymentService::QR_PAYMENT_METHODS)
            ->whereIn('status', ['pending', 'processing', 'failed', 'cancelled'])
            ->whereNotNull('metadata->unique_amount_id') // ออกยอดให้ลูกค้าเห็นแล้ว
            ->where('created_at', '>', now()->subDays(self::ORDER_SLIP_DAYS))
            ->latest('id')
            ->limit(5)
            ->get()
            ->filter(fn (PaymentTransaction $bill) => DirectPaymentWallet::appliesTo((string) $bill->payment_method, $bill->store_id))
            ->values();
    }

    /**
     * เปลี่ยนบิลออเดอร์ (ล็อกแถวแล้ว) เป็นบิลเติมกระเป๋าที่จะจ่ายออเดอร์นี้
     *
     * ยอดจองยังเป็นของบิลเดิม → แจ้งเตือนธนาคารที่มาช้าจับคู่บิลนี้ได้ และเงินเข้าครั้งเดียว (completePayment ล็อกบิล)
     *
     * @throws Exception ข้อความภาษาไทยที่แสดงให้ลูกค้าได้
     */
    private function turnOrderBillIntoTopup(PaymentTransaction $bill, Order $order): void
    {
        if ($bill->type === 'wallet_topup') {
            return; // แนบใบที่สองขึ้นไป
        }
        if ($bill->type !== 'order_payment' || (int) $bill->order_id !== (int) $order->id
            || ! in_array($bill->payment_method, PaymentService::QR_PAYMENT_METHODS, true)
            || ! in_array($bill->status, ['pending', 'processing', 'failed', 'cancelled'], true)) {
            throw new Exception($bill->isCompleted() ? 'คำสั่งซื้อนี้ได้รับเงินแล้ว ไม่ต้องแนบสลิป' : 'รายการนี้แนบสลิปไม่ได้');
        }

        // ธนาคารแจ้งเงินก้อนนี้มาแล้ว (ตัดบิลไปแล้ว หรือรอแอดมินคืนเพราะออเดอร์ปิด) → รับสลิปอีก = เงินก้อนเดียวได้สองรอบ
        $amount = round((float) $bill->amount, 2);
        $seen = SmsPaymentNotification::where('type', 'credit')
            ->whereBetween('amount', [$amount - 0.001, $amount + 0.001])
            ->where('created_at', '>=', $bill->created_at)
            ->where(fn ($q) => $q->where('matched_transaction_id', $bill->id)->orWhere('status', 'requires_admin_review'))
            ->exists();
        if ($seen) {
            throw new Exception('ระบบเห็นเงินก้อนนี้เข้าแล้ว เจ้าหน้าที่กำลังตรวจสอบให้ ไม่ต้องโอนซ้ำและไม่ต้องแนบสลิป');
        }

        $bill->fill([
            'type' => 'wallet_topup',
            'payment_method' => self::BANK_SLIP_METHOD,
            'status' => 'pending',
            'order_id' => null,
            'store_id' => VendorStore::getPlatformStoreId(),
            'metadata' => array_merge($bill->metadata ?? [], [
                'source' => 'order_slip',
                PaymentService::TOPUP_PAYS_ORDER => (int) $order->id,
                'pay_order_number' => $order->order_number,
                'wallet_type' => Wallet::TYPE_PERSONAL,
                // โอนตามยอดบิล = ได้ครบทั้งเศษสตางค์ (เหมือนตอนธนาคารแจ้งเงินเข้าเอง)
                'original_amount' => $amount,
            ]),
        ]);

        // ยอดจองต้องเป็นของบิลเติมเงินด้วย ไม่งั้นด่านกันเงินซ้ำมองว่าเป็นเงินของบิลอื่น
        UniquePaymentAmount::where('transaction_id', $bill->id)
            ->where(fn ($q) => $q->whereNull('transaction_type')
                ->orWhereNotIn('transaction_type', ['fortune_reading', UniquePaymentAmount::TYPE_JUNTRAWEB_TOPUP]))
            ->update(['transaction_type' => 'wallet_topup']);
    }

    /**
     * @throws Exception ข้อความภาษาไทยที่แสดงให้ลูกค้าได้
     */
    private function attachSlip(PaymentTransaction $bill, $slipFile, ?Order $order = null): PaymentTransaction
    {
        $slipHash = hash_file('sha256', $slipFile->getRealPath());
        $slipKey = 'slip:'.$slipHash;

        $slipPath = $slipFile->store('bank-transfer-slips/'.now()->format('Y/m'), 'local');
        if (! $slipPath) {
            throw new Exception('บันทึกสลิปไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        try {
            $transaction = DB::transaction(function () use ($bill, $slipFile, $slipHash, $slipKey, $slipPath, $order) {
                $locked = PaymentTransaction::whereKey($bill->id)->lockForUpdate()->first();
                if ($locked && $order) {
                    $this->turnOrderBillIntoTopup($locked, $order);
                }
                if (! $locked || $locked->type !== 'wallet_topup' || ! in_array($locked->payment_method, ['bank_transfer', self::BANK_SLIP_METHOD], true)) {
                    throw new Exception('รายการนี้แนบสลิปไม่ได้');
                }
                if ($locked->isCompleted()) {
                    throw new Exception('รายการนี้เงินเข้ากระเป๋าแล้ว ไม่ต้องแนบสลิป ถ้าโอนเพิ่มอีกครั้ง กรุณาแจ้งฝ่ายสนับสนุนพร้อมรหัสรายการและสลิป');
                }
                if (! in_array($locked->status, ['pending', 'processing'], true)) {
                    throw new Exception('รายการนี้ปิดไปแล้ว กรุณาติดต่อฝ่ายสนับสนุนพร้อมรหัสรายการและสลิป');
                }

                $duplicate = $this->billUsingSlip($slipHash);
                if ($duplicate) {
                    throw new Exception($duplicate->is($locked)
                        ? 'แนบสลิปใบนี้ในรายการนี้ไปแล้ว ถ้าโอนเพิ่ม กรุณาแนบสลิปใบใหม่'
                        : 'สลิปนี้ถูกส่งไปแล้ว (รหัสอ้างอิง '.$duplicate->transaction_id.') กรุณารอแอดมินตรวจสอบ');
                }
                if (count(TopupSlips::all($locked->metadata)) >= TopupSlips::MAX) {
                    throw new Exception('รายการนี้แนบสลิปครบ '.TopupSlips::MAX.' ใบแล้ว ถ้ามีข้อมูลเพิ่ม กรุณาแจ้งฝ่ายสนับสนุนพร้อมรหัสรายการ');
                }

                $locked->update([
                    'payment_method' => self::BANK_SLIP_METHOD,
                    'status' => 'pending',
                    'gateway' => 'manual_slip',
                    'gateway_transaction_id' => $slipKey,
                    'expired_at' => null,
                    'metadata' => array_merge(TopupSlips::push($locked->metadata, [
                        'path' => $slipPath,
                        'sha256' => $slipHash,
                        'original_name' => mb_substr((string) $slipFile->getClientOriginalName(), 0, 120),
                    ]), ['requires_admin_review' => true]),
                ]);

                return $locked;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($slipPath);
            // ข้อผิดพลาดฐานข้อมูลห้ามหลุดไปถึงลูกค้า
            if ($e instanceof \PDOException) {
                Log::error('Attach slip to bank bill failed', ['transaction_id' => $bill->transaction_id, 'error' => $e->getMessage()]);
                throw new Exception('บันทึกสลิปไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
            }
            throw $e;
        }

        $this->announceSlipBill($transaction);

        return $transaction;
    }

    /**
     * บิลโอนธนาคารที่ยังไม่จบของผู้ใช้ (ใหม่สุดก่อน) — ปิดหน้าไปโอนเงินแล้วกลับมาเปิดบิลเดิมต่อได้ ไม่ต้องสร้างใหม่แล้วโอนซ้ำ
     * บิลที่ยังไม่แนบสลิปนับถึงหมดอายุ · บิลที่แนบสลิปแล้วไม่มีวันหมดอายุ จึงนับ 7 วัน
     *
     * @return Collection<int, PaymentTransaction>
     */
    public function openBankTopups(User $user, int $limit = 3): Collection
    {
        return PaymentTransaction::where('user_id', $user->id)
            ->where('type', 'wallet_topup')
            ->whereIn('status', ['pending', 'processing'])
            ->where(fn ($q) => $q
                ->where(fn ($open) => $open->where('payment_method', 'bank_transfer')->where('expired_at', '>', now()))
                ->orWhere(fn ($slip) => $slip->where('payment_method', self::BANK_SLIP_METHOD)->where('created_at', '>', now()->subDays(7))))
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * บิลที่มีสลิปแล้ว: แจ้งแอป SMS Checker + นัดตรวจ SlipOK หลังตอบหน้าเว็บ
     */
    private function announceSlipBill(PaymentTransaction $transaction): void
    {
        // แจ้งแอป SMS Checker ว่ามีบิลใหม่รอตรวจ · แจ้งไม่ได้ห้ามทำให้คำขอล้ม (บิลอยู่ใน DB แล้ว)
        try {
            NewTransactionCreated::dispatch($transaction);
        } catch (\Throwable $e) {
            Log::warning('Bank transfer deposit: FCM dispatch failed', [
                'transaction_id' => $transaction->transaction_id,
                'error' => $e->getMessage(),
            ]);
        }

        // 🧾 (2026-12-21) ตรวจสลิปด้วย SlipOK หลังตอบหน้าเว็บ — ผ่านครบ = เงินเข้าเอง · ไม่ผ่าน/ตรวจไม่ได้ = รอแอดมิน
        try {
            VerifyWalletTopupSlipJob::dispatchAfterResponse($transaction->id);
        } catch (\Throwable $e) {
            Log::warning('Bank transfer deposit: นัดตรวจสลิปไม่สำเร็จ', [
                'transaction_id' => $transaction->transaction_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * แอดมินอนุมัติบิลโอนธนาคาร + สลิป → เติมเงินเข้ากระเป๋า "ครั้งเดียว"
     *
     * 🐛 (2026-11-09) เดิมรับ (user, amount, reference) แล้วเติมเงินตรงๆ ทุกครั้งที่เรียก
     *    ไม่ผูกกับบิลใด ไม่กันเรียกซ้ำ = กดซ้ำได้เงินซ้ำ (ยังไม่มีใครเรียก แต่เป็นกับดัก)
     *    ตอนนี้ผูกกับ PaymentTransaction และเดินทาง PaymentService::completePayment
     *    ซึ่ง lock แถวบิล + แถวกระเป๋า และคืนก่อนถ้าบิล completed แล้ว
     *
     * @return bool true = เติมเงินแล้ว (หรือเคยอนุมัติไปแล้ว)
     *
     * @throws Exception บิลไม่ใช่บิลโอนธนาคาร + สลิป
     */
    public function approveBankTransfer(PaymentTransaction $transaction, ?User $admin = null): bool
    {
        if ($transaction->type !== 'wallet_topup' || $transaction->payment_method !== self::BANK_SLIP_METHOD) {
            throw new Exception('บิลนี้ไม่ใช่คำขอฝากเงินแบบโอนธนาคาร');
        }

        // 🧾 (2026-12-21) ล็อกบิล + จองเลขอ้างอิงสลิป (ถ้า SlipOK อ่านได้) ก่อนเติม — เส้นทางแอป SMS Checker
        //    ต้องกันสลิปใบเดียวกันไปใช้ซ้ำในระบบอื่นเหมือนปุ่มอนุมัติบนเว็บ
        return DB::transaction(function () use ($transaction, $admin) {
            $locked = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new Exception('ไม่พบบิลฝากเงินนี้');
            }
            if ($locked->isCompleted()) {
                return true;
            }

            if (app(\App\Services\Wallet\WalletSlipAutoApprover::class)->claimSlipReferences($locked) === 'taken') {
                throw new Exception('เลขอ้างอิงในสลิปนี้ถูกใช้กับรายการอื่นไปแล้ว — ไม่อนุมัติ');
            }

            $metadata = $locked->metadata ?? [];
            if ($admin && empty($metadata['approved_by'])) {
                $metadata['approved_by'] = $admin->id;
                $metadata['approved_at'] = now()->toIso8601String();
                $locked->update(['metadata' => $metadata]);
            }

            return (bool) app(PaymentService::class)->completePayment($locked);
        });
    }

    /**
     * สร้าง PromptPay QR Code จริง ผ่าน PromptPayProvider
     *
     * ใช้ EMVCo payload ตามมาตรฐาน BOT + BaconQrCode render เป็น SVG
     * Fallback เป็น Google Charts API ถ้าไม่มี library
     *
     * @param  float  $amount  จำนวนเงิน (บาท)
     * @param  array  $metadata  ข้อมูลเพิ่มเติม
     * @return string data URI ของ QR Code หรือ URL ของ QR Code
     */
    protected function generatePromptPayQRCode(float $amount, array $metadata = []): string
    {
        try {
            $provider = app(PromptPayProvider::class);
            $qrDataUri = $provider->generateQrDataUri($amount);

            if (! empty($qrDataUri)) {
                return $qrDataUri;
            }

            Log::warning('PromptPay QR Code: generateQrDataUri คืนค่าว่าง — อาจยังไม่ได้ตั้งค่า PromptPay ID');

            return '';
        } catch (\Exception $e) {
            Log::error('PromptPay QR Code generation failed: '.$e->getMessage());

            return '';
        }
    }

    /**
     * Get available payment methods
     */
    public function getAvailablePaymentMethods(): array
    {
        // 🏦 (2026-12-21) พร้อมเพย์/โอนธนาคาร อ่านสวิตช์ผ่าน CompanyBankAccount — ชุดเดียวกับที่ POST ใช้ตรวจ
        //    โอนธนาคารต้องตั้งบัญชีรับโอนของบริษัทแล้วด้วย (ไม่มีบัญชี = ไม่โชว์ช่องทางนี้)
        $company = app(CompanyBankAccount::class);

        return [
            'promptpay' => [
                'enabled' => $company->topupMethodEnabled('promptpay'),
                'name' => 'พร้อมเพย์',
                'icon' => '💳',
                'description' => 'ชำระเงินผ่าน QR Code พร้อมเพย์',
            ],
            'bank_transfer' => [
                // 🐛 (2026-11-09) เดิม hardcode true → ฟอร์มโอนธนาคารโชว์แม้แอดมินไม่ได้เปิด
                'enabled' => $company->bankTransferAvailable(),
                'name' => 'โอนผ่านธนาคาร',
                'icon' => '🏦',
                'description' => $company->bankTransferAvailable() && $company->smsListening()
                    ? 'โอนยอดตรงทุกสตางค์ เงินเข้าเอง ถ้าไม่เข้าค่อยแนบสลิป'
                    : 'โอนเข้าบัญชีบริษัทแล้วแนบสลิป ระบบตรวจสลิปอัตโนมัติ',
            ],
            'stripe' => [
                'enabled' => WalletSetting::isPaymentMethodEnabled('stripe'),
                'name' => 'Stripe',
                'icon' => '💰',
                'description' => 'ชำระเงินด้วยบัตรเครดิต/เดบิต',
            ],
            'paypal' => [
                'enabled' => WalletSetting::isPaymentMethodEnabled('paypal'),
                'name' => 'PayPal',
                'icon' => '💵',
                'description' => 'ชำระเงินผ่าน PayPal',
            ],
        ];
    }
}
