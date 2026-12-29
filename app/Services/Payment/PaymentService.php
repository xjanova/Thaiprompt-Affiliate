<?php

namespace App\Services\Payment;

use App\Events\NewTransactionCreated;
use App\Models\Order;
use App\Models\PaymentBankAccount;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\UniquePaymentAmount;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\NotificationService;
use App\Services\WalletService;
use App\Support\TransactionGuard;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Payment Service
 *
 * บริการจัดการการชำระเงินแบบรวมศูนย์
 * รองรับหลาย payment providers
 */
class PaymentService
{
    /** วิธีชำระแบบ QR/โอน ที่จองยอดทศนิยมให้ SMS จับคู่ (หนึ่งออเดอร์ควรมี QR ที่ยังจ่ายได้ใบเดียว) */
    public const QR_PAYMENT_METHODS = ['promptpay', 'bank_transfer'];

    protected $providers = [];

    /**
     * Provider class mapping
     *
     * @var array
     */
    protected static $providerClasses = [
        'wallet' => WalletPaymentProvider::class,
        'promptpay' => PromptPayProvider::class,
        'credit_card' => CreditCardProvider::class,
        'bank_transfer' => BankTransferProvider::class,
        'cash_on_delivery' => CashOnDeliveryProvider::class,
        'paysolutions' => PaySolutionsProvider::class,
        'stripe' => StripeProvider::class,
        'omise' => OmiseProvider::class,
        'paypal' => PayPalProvider::class,
        'razorpay' => RazorpayProvider::class,
        'truemoney' => TrueMoneyProvider::class,
        'nfc_card' => NFCCardProvider::class,
        // 🪙 (2026-10-13) เหรียญ TPIX บนเชน 4289 — ยืนยันเงินเข้าจากเชน (TpixPaymentService)
        'tpix' => TpixPaymentProvider::class,
    ];

    public function __construct()
    {
        // ⚠️ ไม่สร้าง providers ใน constructor — ใช้ lazy loading ผ่าน getProvider()
        // เหตุผล: constructor ของแต่ละ provider ยิง DB query หา gateway config
        // ถ้า DB ไม่พร้อมจะเกิด timeout 8 วิ/provider × 12 providers = 96 วิ/request
    }

    /**
     * Check if a provider is available
     *
     * เช็คจาก static mapping ไม่ต้อง instantiate (หลีกเลี่ยง DB query)
     */
    public function hasProvider(string $method): bool
    {
        return isset(self::$providerClasses[$method]);
    }

    /**
     * Get all registered providers
     */
    public function getRegisteredProviders(): array
    {
        return array_keys(self::$providerClasses);
    }

    /**
     * Get payment provider by method
     *
     * Lazy load — สร้าง provider instance เมื่อเรียกใช้จริงเท่านั้น
     * แล้ว cache ไว้ใน $this->providers เพื่อใช้ซ้ำ
     *
     * @throws Exception
     */
    public function getProvider(string $method): PaymentProviderInterface
    {
        // คืน instance ที่สร้างไว้แล้ว (cached)
        if (isset($this->providers[$method])) {
            return $this->providers[$method];
        }

        if (! isset(self::$providerClasses[$method])) {
            throw new Exception("Payment provider '{$method}' not found");
        }

        $class = self::$providerClasses[$method];

        try {
            // NFCCardProvider ต้องใช้ dependency injection
            if ($method === 'nfc_card') {
                $this->providers[$method] = app($class);
            } else {
                $this->providers[$method] = new $class;
            }
        } catch (\Exception $e) {
            Log::debug("Failed to instantiate payment provider: {$method}", [
                'error' => $e->getMessage(),
            ]);
            throw new Exception("Payment provider '{$method}' could not be instantiated: ".$e->getMessage());
        }

        return $this->providers[$method];
    }

    /**
     * Create payment transaction for order
     */
    public function createOrderPayment(Order $order, string $paymentMethod, array $options = []): PaymentTransaction
    {
        return DB::transaction(function () use ($order, $paymentMethod, $options) {
            // 🔁 (2026-10-13) ออก QR ใหม่ให้ออเดอร์ (ลูกค้ากด "ชำระใหม่") → ปิด QR เดิมที่ยังรอจ่าย + ปล่อยยอดจอง ในธุรกรรมเดียวกัน
            //   เดิม QR เก่ายังเปิดอยู่ (ยอดจองอยู่ 24 ชม.) → ตอนยอดเก่าหมดเวลา cleanup ยกเลิกทั้งออเดอร์
            //   ทั้งที่ QR ใหม่ยังจ่ายได้ → ลูกค้าโอนตาม QR ใหม่ = เงินเข้าออเดอร์ที่ถูกยกเลิก ไม่มีของ ไม่มีคืนเงิน
            //   ปิดเฉพาะ QR (พร้อมเพย์/โอน) — จ่ายวอลเลตปิด QR ให้เองตอนจ่ายสำเร็จ (completeOrderPayment)
            //   ถ้าวอลเลตไม่ผ่าน QR เดิมยังใช้ได้ · ยอดที่ปล่อยยังห้ามแจกซ้ำ 24 ชม. → QR ใหม่ได้ยอดคนละตัวกับ QR เดิมเสมอ
            if (in_array($paymentMethod, self::QR_PAYMENT_METHODS, true)) {
                $this->cancelOtherPendingOrderPayments(
                    $order,
                    null,
                    'ลูกค้าขอชำระใหม่ - ยกเลิกบิลเดิมอัตโนมัติ (ออก QR ใหม่)',
                    self::QR_PAYMENT_METHODS
                );
            }

            // หา store_id จาก order items (ถ้าทุก item เป็นร้านเดียวกัน)
            $storeId = $this->resolveStoreIdForOrder($order);

            $transaction = PaymentTransaction::create([
                'user_id' => $order->user_id,
                'store_id' => $storeId,
                'type' => 'order_payment',
                'payment_method' => $paymentMethod,
                'status' => 'pending',
                'amount' => $order->total_amount,
                'currency' => 'THB',
                'order_id' => $order->id,
                'metadata' => $options['metadata'] ?? null,
                'expired_at' => now()->addMinutes(30), // 30 minutes expiry
            ]);

            // ส่ง FCM push ไปยัง SmsChecker app เมื่อมีบิลใหม่
            // แอพจะโหลดบิลทันทีโดยไม่ต้องรอ periodic sync
            if (in_array($paymentMethod, ['promptpay', 'bank_transfer'])) {
                NewTransactionCreated::dispatch($transaction);
            }

            return $transaction;
        });
    }

    /**
     * หา store_id ของ order สำหรับ SMS Gateway routing
     *
     * Logic:
     * - ถ้าทุก item มาจากร้านเดียวกัน (vendor store) → return store_id นั้น
     * - ถ้าเป็น Official Shop หรือ mixed stores → return platformStoreId
     *
     * ⚠️ ไม่ return null เพราะ:
     * - null ทำให้ SQL WHERE store_id = NULL ไม่ทำงาน
     * - ใช้ platformStoreId เป็นตัวแทนของร้าน admin/official เสมอ
     * - ป้องกันการสับสนระหว่าง "ไม่มีร้าน" กับ "ร้าน admin"
     */
    private function resolveStoreIdForOrder(Order $order): int
    {
        $order->loadMissing('items.product');

        $officialSellerId = Product::findOfficialSellerId() ?? 0;
        $storeIds = collect();

        foreach ($order->items as $item) {
            // Skip Official Shop items
            if ($item->seller_id === $officialSellerId) {
                continue;
            }

            if ($item->product && $item->product->store_id) {
                $storeIds->push($item->product->store_id);
            }
        }

        $uniqueStoreIds = $storeIds->unique();

        // ทุก item เป็นร้านเดียวกัน (vendor store)
        if ($uniqueStoreIds->count() === 1) {
            return $uniqueStoreIds->first();
        }

        // Mixed stores หรือ Official Shop only → ใช้ Platform Store ID
        return VendorStore::getPlatformStoreId();
    }

    /**
     * Create payment transaction for wallet top-up
     */
    public function createWalletTopup(User $user, float $amount, string $paymentMethod, array $options = []): PaymentTransaction
    {
        return DB::transaction(function () use ($user, $amount, $paymentMethod, $options) {
            $transaction = PaymentTransaction::create([
                'user_id' => $user->id,
                'store_id' => VendorStore::getPlatformStoreId(),
                'type' => 'wallet_topup',
                'payment_method' => $paymentMethod,
                'status' => 'pending',
                'amount' => $amount,
                'currency' => 'THB',
                'metadata' => $options['metadata'] ?? null,
                'expired_at' => now()->addMinutes(30), // 30 minutes expiry
            ]);

            // ส่ง FCM push ไปยัง SmsChecker app เมื่อมีบิลเติมเงินใหม่
            if (in_array($paymentMethod, ['promptpay', 'bank_transfer'])) {
                NewTransactionCreated::dispatch($transaction);
            }

            return $transaction;
        });
    }

    /**
     * Process payment
     */
    public function processPayment(PaymentTransaction $transaction, array $paymentData = [])
    {
        try {
            // SECURITY: Validate transaction amount hasn't been tampered with
            // ตรวจสอบทั้ง amount ปัจจุบัน และ original_amount (กรณี unique amount)
            if (isset($paymentData['amount'])) {
                $metadata = $transaction->metadata ?? [];
                $originalAmount = $metadata['original_amount'] ?? $transaction->amount;
                if ($paymentData['amount'] != $transaction->amount && $paymentData['amount'] != $originalAmount) {
                    throw new Exception('Payment amount mismatch. Possible tampering detected.');
                }
            }

            // SECURITY: Check transaction hasn't expired
            if ($transaction->isExpired()) {
                throw new Exception('Payment transaction has expired');
            }

            // SECURITY: Check transaction is in valid state
            if (! in_array($transaction->status, ['pending', 'processing'])) {
                throw new Exception('Invalid transaction status for processing: '.$transaction->status);
            }

            $provider = $this->getProvider($transaction->payment_method);

            // สร้าง unique amount สำหรับ SMS Checker auto-matching
            // เฉพาะ promptpay/bank_transfer ที่เปิดใช้ SMS Checker
            $uniqueAmountRecord = $this->generateUniqueAmountIfNeeded($transaction);

            // Validate payment
            if (! $provider->validate($transaction, $paymentData)) {
                throw new Exception('Payment validation failed');
            }

            $settle = function () use ($provider, $transaction, $paymentData) {
                // Process payment
                $result = $provider->process($transaction, $paymentData);

                // Update transaction
                $transaction->update([
                    'gateway' => $result['gateway'] ?? null,
                    'gateway_transaction_id' => $result['gateway_transaction_id'] ?? null,
                    'gateway_response' => $result['response'] ?? null,
                    'promptpay_qr_code' => $result['qr_code'] ?? null,
                    'promptpay_ref_no' => $result['ref_no'] ?? null,
                ]);

                // If payment is completed immediately (e.g., wallet payment)
                if ($result['status'] === 'completed') {
                    $this->completePayment($transaction);
                } else {
                    $transaction->update(['status' => 'processing']);
                }

                return $result;
            };

            // 🔒 (2026-12-22) กระเป๋าเงิน: หักเงิน + ปิดบิล + ตั้งออเดอร์จ่ายแล้ว ต้องสำเร็จหรือล้มพร้อมกัน
            //    เดิมหักเงิน commit ไปก่อน ถ้าขั้นปิดบิลล้ม = ลูกค้าถูกหักเงินแต่บิลขึ้น "ล้มเหลว" และกดจ่ายใหม่ไม่ได้
            //    ช่องทางอื่นไม่ครอบ (มีการเรียก API ภายนอก ห้ามค้าง transaction รอ)
            $result = $transaction->payment_method === 'wallet'
                ? DB::transaction(function () use ($settle, $transaction) {
                    $transaction->refresh(); // ลองใหม่หลังชนล็อก → ค่าที่ค้างในหน่วยความจำถูกย้อนไปแล้ว

                    return $settle();
                }, TransactionGuard::ATTEMPTS)
                : $settle();

            return [
                'success' => true,
                'transaction' => $transaction->fresh(),
                'data' => $result,
            ];
        } catch (Exception $e) {
            TransactionGuard::rethrowIfAborted($e);

            $transaction->markAsFailed($e->getMessage());

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'transaction' => $transaction->fresh(),
            ];
        }
    }

    /**
     * Complete payment transaction
     *
     * @param  float|null  $verifiedAmount  ยอดที่ "ผู้ให้บริการยืนยันว่าเก็บจากลูกค้าได้แล้วจริง" (บัตรผ่าน Stripe)
     *                                      ใช้คืนเข้ากระเป๋าลูกค้าเมื่อเงินมาหลังออเดอร์ถูกยกเลิก/จ่ายไปแล้ว
     *                                      null = ยังไม่มีหลักฐานจากผู้ให้บริการ → แจ้งแอดมินตรวจ ไม่คืนเอง
     */
    public function completePayment(PaymentTransaction $transaction, ?float $verifiedAmount = null)
    {
        return DB::transaction(function () use ($transaction, $verifiedAmount) {
            // Pessimistic lock: ป้องกัน double-spend / race condition
            // โหลด transaction ใหม่พร้อม lock เพื่อให้แน่ใจว่าไม่มี process อื่นทำพร้อมกัน
            $transaction = PaymentTransaction::lockForUpdate()->find($transaction->id);
            if (! $transaction) {
                Log::warning('PaymentService: Transaction not found during completePayment', [
                    'id' => $transaction->id ?? 'unknown',
                ]);

                return false;
            }

            if ($transaction->isCompleted()) {
                return true;
            }

            // 🔒 (2026-12-22) บิลออเดอร์ที่คืนเงินเข้ากระเป๋าไปแล้ว (จ่ายซ้ำ/จ่ายหลังยกเลิก) = จบแล้ว
            //    ผู้ให้บริการส่งแจ้งเตือนซ้ำได้ → ห้ามคืนซ้ำ/เปิดออเดอร์ใหม่
            if ($transaction->type === 'order_payment' && $transaction->status === 'refunded') {
                return true;
            }

            $transaction->markAsCompleted();

            // 🐛 (2026-11-09) markAsCompleted() เงียบ (ไม่เปลี่ยนสถานะ) ถ้าบิลเป็น failed/cancelled/refunded
            //    เดิมโค้ดเดินต่อไปเติมเงินทั้งที่บิลยังไม่ completed → เรียกซ้ำ (เช่นปุ่ม retry ของแอดมิน)
            //    ก็ผ่าน isCompleted() อีก = เติมเงินซ้ำได้ไม่จำกัด
            //    บิลเติมเงินต้อง completed จริงก่อนจึงเติม (ทาง force approve ของแอป reset เป็น pending ให้ก่อนแล้ว)
            //    จำกัดเฉพาะ wallet_topup — ออเดอร์ (Stripe/Razorpay webhook) คงพฤติกรรมเดิม
            if ($transaction->type === 'wallet_topup' && ! $transaction->isCompleted()) {
                Log::warning('PaymentService: skip wallet topup credit — transaction is not completable', [
                    'transaction_id' => $transaction->transaction_id,
                    'status' => $transaction->status,
                ]);

                return false;
            }

            // Handle different transaction types
            switch ($transaction->type) {
                case 'order_payment':
                    $this->completeOrderPayment($transaction, $verifiedAmount);
                    break;

                case 'wallet_topup':
                    $this->completeWalletTopup($transaction);
                    break;

                case 'withdrawal':
                    $this->completeWithdrawal($transaction);
                    break;
            }

            // 🔮 บิลทำนายไพ่ทาโร่ต์ — ดูจาก metadata.type เพราะมีทั้ง
            // type='order_payment' (single flow) และ type='tarot_reading' (cart flow)
            // เงินเข้าจริงแล้วค่อย: mark reading paid + จ่ายคอมมิชชั่น + นับ limit
            if (($transaction->metadata['type'] ?? null) === 'tarot_reading') {
                // 💰 (2026-12-29) เงินที่จ่ายตรงเข้ากระเป๋าก่อนแล้วตัดชำระ (ผู้เยี่ยมชมไม่มีกระเป๋า = ข้าม)
                app(DirectPaymentWallet::class)->passTarot($transaction);

                try {
                    app(\App\Services\TarotPaymentService::class)->finalizePaidTransaction($transaction);
                } catch (\Throwable $tarotErr) {
                    TransactionGuard::rethrowIfAborted($tarotErr);

                    // ห้าม error กระทบการ complete transaction (เงินเข้าแล้ว)
                    // reading ที่ค้าง pending จะถูก retry จาก paymentStatus polling
                    Log::error('PaymentService: finalize tarot reading ล้มเหลว', [
                        'transaction_id' => $transaction->id,
                        'error' => $tarotErr->getMessage(),
                    ]);
                }
            }

            return true;
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * Complete order payment
     */
    protected function completeOrderPayment(PaymentTransaction $transaction, ?float $verifiedAmount = null)
    {
        $order = $transaction->order;

        if ($order) {
            // 🔒 (2026-10-04) G1: ล็อกแถวออเดอร์ — สองรายการชำระ (เช่น พร้อมเพย์จับคู่ SMS + วอลเลตในแอป/เว็บ)
            //    ปิดพร้อมกันจะเข้าคิวทีละรายการ แล้วรายการหลังเห็นว่าออเดอร์จ่ายแล้ว
            $order = Order::whereKey($order->id)->lockForUpdate()->first() ?? $order;

            // 💳 (2026-12-22) บิลบัตรถูกยืนยันด้วยทางอื่น (แอดมินกดเอง) ไม่ใช่จาก Stripe → ปิดหน้าจ่ายของบิลนี้ด้วย
            if ($verifiedAmount === null) {
                $transaction->closeCardPage();
            }

            // 🛒 (2026-09-25) ออเดอร์ที่ถูกยกเลิกแล้วห้ามเปิดกลับเป็น "จ่ายแล้ว" — เงินที่เข้ามาหลังยกเลิกต้องให้แอดมินคืน
            if (in_array($order->status, ['cancelled', 'refunded'], true)) {
                Log::critical('PaymentService: payment completed for a cancelled order — manual refund needed', [
                    'order_id' => $order->id,
                    'transaction_id' => $transaction->id,
                    'amount' => $transaction->amount,
                ]);

                $this->settleUnusableOrderPayment($order, $transaction, $verifiedAmount, 'cancelled');

                return;
            }

            // 🔒 (2026-10-04) G1: ออเดอร์จ่ายแล้วจากรายการอื่น → เงินเข้าซ้ำ ห้ามตั้งจ่ายทับ/ตัดสต็อกซ้ำ ให้แอดมินคืนเงิน
            if ($order->payment_status === 'paid') {
                Log::critical('PaymentService: payment completed for an order that is already paid — check double payment / manual refund', [
                    'order_id' => $order->id,
                    'transaction_id' => $transaction->id,
                    'payment_method' => $transaction->payment_method,
                    'amount' => $transaction->amount,
                ]);

                // วอลเลตเป็นเงินในระบบเรา → คืนเข้ากระเป๋าทันที (ไม่แตะสถานะออเดอร์) · ช่องทางอื่นให้แอดมินคืน
                if ($transaction->payment_method === 'wallet') {
                    try {
                        $this->getProvider('wallet')->refund($transaction, (float) $transaction->amount);
                        $transaction->update([
                            'status' => 'refunded',
                            'notes' => 'ออเดอร์ชำระด้วยช่องทางอื่นแล้ว - คืนเงินเข้ากระเป๋าอัตโนมัติ',
                        ]);
                    } catch (\Throwable $refundError) {
                        TransactionGuard::rethrowIfAborted($refundError);

                        Log::error('PaymentService: auto refund of duplicate wallet payment failed', [
                            'order_id' => $order->id,
                            'transaction_id' => $transaction->id,
                            'error' => $refundError->getMessage(),
                        ]);
                    }
                } else {
                    $this->settleUnusableOrderPayment($order, $transaction, $verifiedAmount, 'duplicate');
                }

                return;
            }

            // 🔒 (2026-12-22) บิลที่เคยถูกปิดเป็น failed/cancelled (หมดเวลา) แต่เงินเข้าจริงและออเดอร์ยังรับได้
            //    → บิลต้องเป็น completed ด้วย ไม่งั้นแจ้งเตือนรอบสองของผู้ให้บริการจะถูกมองว่าเป็นเงินก้อนใหม่
            if (! $transaction->isCompleted()) {
                $transaction->update(['status' => 'completed', 'paid_at' => now()]);
            }

            // 💰 (2026-12-29) ทุกการซื้อผ่านกระเป๋า: เงินที่โอน/สแกน/รูดบัตรเข้ากระเป๋าผู้ซื้อก่อน แล้วตัดชำระออเดอร์นี้
            app(DirectPaymentWallet::class)->passOrder($order, $transaction, $verifiedAmount);

            // ข้อ 8 (เจ้าของตัดสิน 2026-12-19): จ่ายผ่านพร้อมเพย์/บัตร/ช่องทางอื่นแล้ว → "รอยืนยัน" (status paid)
            //    ให้ร้านกดรับออเดอร์ก่อน เหมือนออเดอร์ที่จ่ายด้วยกระเป๋า (Order::markAsPaid) — เดิมข้ามไป processing
            //    ทำให้ไม่ขึ้นในช่องรอยืนยันของร้าน · ร้านกดยืนยัน → processing (SellerOrderService::confirm)
            $order->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
                'status' => 'paid',
            ]);

            // 🛒 (2026-09-25) CC-05: ตัดสต็อกผ่านจุดเดียว (ครั้งเดียวต่อออเดอร์ บันทึก stock_deducted_at)
            //    รับเงินแล้วห้ามล้ม → strict=false (สต็อกไม่พอ = ตัดเหลือ 0 + log ให้ร้าน/แอดมินตามต่อ)
            //    ออเดอร์ COD ที่ตัดไปแล้วตอนสั่ง จะไม่ถูกตัดซ้ำ
            $order->deductStockOnce(false);

            // 🔒 (2026-10-04) G1: ปิดบิลอื่นของออเดอร์นี้ที่ยังรอจ่าย (เช่น QR พร้อมเพย์ค้างตอนเปลี่ยนไปจ่ายวอลเลต)
            //    บิลที่ถูกยกเลิก + ยอดจองทศนิยมที่ถูกปล่อย จะไม่ถูกจับคู่กับ SMS อีก → ไม่ตัดเงินซ้ำ
            $this->cancelOtherPendingOrderPayments($order, (int) $transaction->id);
        }
    }

    /** wallet_transactions.reference_type ของเงินที่คืนเพราะใช้กับออเดอร์ไม่ได้ (reference_id = บิล → คืนได้ครั้งเดียวต่อบิล) */
    public const REF_UNUSABLE_PAYMENT = 'unusable_order_payment';

    /**
     * 💳 (2026-12-22) เงินเข้าแล้วแต่ใช้กับออเดอร์ไม่ได้ (ออเดอร์ยกเลิก/คืนเงินไปแล้ว หรือจ่ายด้วยบิลอื่นแล้ว)
     *
     * เดิมบันทึก log อย่างเดียว ลูกค้าถูกตัดบัตรโดยไม่มีของและไม่มีใครรู้
     * - ผู้ให้บริการยืนยันยอดแล้ว ($verifiedAmount) → คืนเต็มจำนวนเข้ากระเป๋าลูกค้าทันที ครั้งเดียวต่อบิล + แจ้งลูกค้า
     * - ไม่มีหลักฐานจากผู้ให้บริการ / ไม่แน่ใจว่าเป็นเงินก้อนใหม่ → ไม่คืนเอง แจ้งแอดมินให้ตรวจ
     *
     * เรียกใน transaction ที่ล็อกบิลและออเดอร์ไว้แล้ว (completePayment)
     *
     * @param  string  $why  cancelled | duplicate
     */
    protected function settleUnusableOrderPayment(Order $order, PaymentTransaction $transaction, ?float $verifiedAmount, string $why): void
    {
        $amount = round((float) $verifiedAmount, 2);

        // ออเดอร์เคยได้รับเงินแล้ว ต้องมีบิลอื่นที่จ่ายสำเร็จจึงแน่ใจว่าก้อนนี้คือเงินซ้ำ
        // (บิลเก่าก่อนแก้ไขอาจค้าง failed ทั้งที่ออเดอร์จ่ายด้วยบิลนี้เอง → แจ้งซ้ำแล้วคืน = จ่ายเงินเปล่า)
        $orderWasPaid = in_array($order->payment_status, ['paid', 'refunded'], true) || $order->paid_at !== null;
        $paidByAnother = ! $orderWasPaid || PaymentTransaction::where('order_id', $order->id)
            ->where('type', 'order_payment')
            ->where('id', '!=', $transaction->id)
            ->where('status', 'completed')
            ->exists();

        $buyer = User::withTrashed()->find($order->user_id);
        $credited = false;

        if ($amount > 0 && $buyer && $paidByAnother) {
            $alreadyCredited = WalletTransaction::where('reference_type', self::REF_UNUSABLE_PAYMENT)
                ->where('reference_id', $transaction->id)
                ->exists();

            if (! $alreadyCredited) {
                $wallets = app(WalletService::class);
                // กระเป๋าถูกล็อกชั่วคราว (ใส่ PIN ผิด) หรือระงับอยู่ก็ต้องรับเงินของลูกค้าเองได้ — ถอนออกยังติดล็อกตามเดิม
                $wallets->deposit(
                    $wallets->getOrCreateWallet($buyer),
                    $amount,
                    ($why === 'cancelled' ? 'คืนเงินที่จ่ายหลังยกเลิกคำสั่งซื้อ #' : 'คืนเงินที่จ่ายซ้ำ คำสั่งซื้อ #').$order->order_number,
                    self::REF_UNUSABLE_PAYMENT,
                    (int) $transaction->id,
                    [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'payment_transaction_id' => $transaction->id,
                        'payment_method' => $transaction->payment_method,
                        'reason' => $why,
                    ],
                    'refund',
                    true
                );
                $credited = true;
            }

            $transaction->update([
                'status' => 'refunded',
                'paid_at' => $transaction->paid_at ?? now(),
                'notes' => $why === 'cancelled'
                    ? 'เงินเข้าหลังออเดอร์ถูกยกเลิก - คืนเข้ากระเป๋าลูกค้าอัตโนมัติ'
                    : 'ออเดอร์ชำระด้วยบิลอื่นแล้ว - คืนเข้ากระเป๋าลูกค้าอัตโนมัติ',
            ]);

            if (! $credited) {
                return;
            }
        }

        // ยังไม่คืน = บิลยังปิดอยู่เหมือนเดิม เงินก้อนนี้จะถูกพบซ้ำได้อีกหลายทาง → แจ้งแอดมินครั้งเดียว
        if (! $credited && ! $transaction->claimMoneyReport((string) (data_get($transaction->metadata, 'stripe_payment_intent_id') ?: 'unverified'))) {
            return;
        }

        NotificationService::sendAfterCommit(fn () => app(NotificationService::class)
            ->notifyUnusableOrderPayment($order, $transaction, $credited ? $amount : (float) $transaction->amount, $why, $credited));
    }

    /**
     * 🔒 (2026-10-04) G1: ยกเลิกรายการชำระอื่นของออเดอร์ที่ยังรอจ่าย (pending/processing) + ปล่อยยอดจองทศนิยม
     *
     * เรียกเมื่อออเดอร์ได้รับเงินแล้วจากรายการหนึ่ง — รายการที่เหลือห้ามรับเงินซ้ำ
     * (SMS ที่เข้ามาภายหลังจะกลายเป็นเงินไม่มีเจ้าของ ให้แอดมินคืน แทนการตัดบิลซ้ำเงียบๆ)
     *
     * ใช้ร่วมกับ (2026-10-13): Order::cancel (ยกเลิกออเดอร์) และ createOrderPayment (ออก QR ใหม่ = ปิด QR เดิม)
     *
     * @param  int|null  $exceptTransactionId  รายการที่จ่ายสำเร็จ (ไม่แตะ)
     * @param  array<int, string>|null  $onlyMethods  ปิดเฉพาะวิธีชำระเหล่านี้ (null = ทุกวิธี)
     * @return int จำนวนรายการที่ยกเลิก
     */
    public function cancelOtherPendingOrderPayments(
        Order $order,
        ?int $exceptTransactionId = null,
        string $reason = 'ออเดอร์ชำระด้วยช่องทางอื่นแล้ว - ยกเลิกบิลนี้อัตโนมัติ',
        ?array $onlyMethods = null
    ): int {
        $pending = PaymentTransaction::where('order_id', $order->id)
            ->where('type', 'order_payment')
            ->whereIn('status', ['pending', 'processing'])
            ->when($exceptTransactionId, fn ($q) => $q->where('id', '!=', $exceptTransactionId))
            ->when($onlyMethods !== null, fn ($q) => $q->whereIn('payment_method', $onlyMethods))
            ->lockForUpdate()
            ->get();

        foreach ($pending as $other) {
            // หน้าจ่ายบัตรที่เปิดค้างของบิลนี้ถูกสั่งปิดให้เอง (PaymentTransaction::closeCardPage)
            $other->update([
                'status' => 'cancelled',
                'notes' => $reason,
            ]);

            // ยอดจองของบิลนี้ — บางเส้นจองด้วยประเภท 'order' (แอพ SmsChecker) จึงกรองแค่ "ไม่ใช่ยอดดูดวง/จันทรา"
            //   (สองประเภทนั้น transaction_id ชี้ตารางอื่น ห้ามแตะ)
            UniquePaymentAmount::where('transaction_id', $other->id)
                ->where(function ($q) {
                    $q->whereNull('transaction_type')
                        ->orWhereNotIn('transaction_type', ['fortune_reading', UniquePaymentAmount::TYPE_JUNTRAWEB_TOPUP]);
                })
                ->where('status', 'reserved')
                ->get()
                ->each(fn (UniquePaymentAmount $amount) => $amount->cancel());

            Log::info('PaymentService: cancelled sibling pending order payment', [
                'order_id' => $order->id,
                'cancelled_transaction_id' => $other->id,
                'paid_transaction_id' => $exceptTransactionId,
            ]);

        }

        return $pending->count();
    }

    /**
     * Complete wallet top-up
     *
     * ใช้ original_amount (ก่อนเพิ่มทศนิยม) เป็นยอดเติมเงินจริง
     * เพราะ transaction->amount อาจเป็น unique amount (เช่น 500.37) แทนที่จะเป็น 500
     */
    protected function completeWalletTopup(PaymentTransaction $transaction)
    {
        $user = $transaction->user;

        if (! $user) {
            Log::error('completeWalletTopup: ไม่พบ user สำหรับ transaction', [
                'transaction_id' => $transaction->id,
                'user_id' => $transaction->user_id,
            ]);
            throw new \Exception('User not found for wallet topup transaction #'.$transaction->id);
        }

        // ใช้ original_amount ถ้ามี (กรณี unique amount ถูกสร้าง) มิเช่นนั้นใช้ transaction amount
        $metadata = $transaction->metadata ?? [];
        $depositAmount = (float) ($metadata['original_amount'] ?? $transaction->amount);

        Log::info('completeWalletTopup: เริ่มเติมเงิน', [
            'transaction_id' => $transaction->id,
            'user_id' => $user->id,
            'original_amount' => $metadata['original_amount'] ?? 'N/A (ใช้ transaction amount)',
            'deposit_amount' => $depositAmount,
            'transaction_amount' => $transaction->amount,
        ]);

        // 🧾 (2026-12-29) เงินก้อนนี้โอนมาเพื่อจ่ายออเดอร์ (แนบสลิป) → ล็อกออเดอร์ก่อนกระเป๋า ลำดับเดียวกับทางจ่ายปกติ
        $payOrderId = (int) ($metadata[self::TOPUP_PAYS_ORDER] ?? 0);
        if ($payOrderId > 0) {
            Order::whereKey($payOrderId)->lockForUpdate()->value('id');
        }

        // Get or create wallet แล้ว lock แถว
        // 🐛 (2026-11-09) เดิมอ่าน balance จาก object ที่ไม่ได้ lock แล้วเขียนทับ balance+ยอด
        //    ถ้ามีการตัดเงิน/โอนเงินของกระเป๋าเดียวกันพร้อมกัน ยอดของอีกฝั่งจะหายหรือถูกเขียนทับ
        //    (completePayment ครอบ DB::transaction อยู่แล้ว → lock อยู่จนจบ transaction)
        //    เข้ากระเป๋าใบที่ลูกค้าเลือกตอนเติม (ส่วนตัว/ร้านค้า/ไรเดอร์)
        $target = app(\App\Services\WalletService::class)->walletOfType($user, \App\Support\Wallet\TopupWallet::of($transaction));
        $wallet = Wallet::whereKey($target->id)->lockForUpdate()->firstOrFail();

        // Create wallet transaction
        // ⚠️ ต้องใส่ user_id, balance_before, status='completed' ให้ถูกต้องตาม schema
        $walletTransaction = WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'user_id' => $user->id,
            'type' => 'deposit',
            'amount' => $depositAmount,
            'balance_before' => $wallet->balance,
            'balance_after' => $wallet->balance + $depositAmount,
            'description' => 'เติมเงินผ่าน '.($transaction->payment_method === \App\Services\PaymentGatewayService::BANK_SLIP_METHOD
                ? 'โอนธนาคาร (แนบสลิป)'
                : $transaction->payment_method),
            'status' => 'completed',
            'completed_at' => now(),
            'metadata' => [
                'payment_transaction_id' => $transaction->id,
                'source' => $metadata['source'] ?? 'wallet_topup',
            ],
        ]);

        // Update wallet balance + total_income + last_transaction_at
        $wallet->update([
            'balance' => $wallet->balance + $depositAmount,
            'total_income' => ($wallet->total_income ?? 0) + $depositAmount,
            'last_transaction_at' => now(),
        ]);

        // Link wallet transaction
        $transaction->update(['wallet_transaction_id' => $walletTransaction->id]);

        $this->flagLeftoverSlips($transaction);

        Log::info('completeWalletTopup: เติมเงินสำเร็จ', [
            'transaction_id' => $transaction->id,
            'wallet_transaction_id' => $walletTransaction->id,
            'deposit_amount' => $depositAmount,
            'new_balance' => $wallet->fresh()->balance,
        ]);

        // 🔔 (2026-10-16) แจ้งผู้ใช้ว่าเงินเข้าแล้ว (กล่องแจ้งเตือน + push มือถือ) แบบเดียวกับ Stripe/PayPal
        //    completePayment ล็อกแถว + คืนก่อนถ้า completed แล้ว → แจ้งครั้งเดียวต่อบิล
        //    push เข้าคิวหลัง commit · แจ้งไม่ได้ห้ามทำให้การเติมเงินล้ม
        try {
            app(\App\Services\NotificationService::class)->notifyDeposit($user, $depositAmount);
        } catch (\Throwable $e) {
            TransactionGuard::rethrowIfAborted($e);

            Log::warning('completeWalletTopup: notify failed', [
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
            ]);
        }

        if ($payOrderId > 0) {
            $this->payOrderFromTopup($transaction, $payOrderId, round($depositAmount, 2));
        }
    }

    /** metadata ของบิลเติมเงินที่ลูกค้าโอนมาเพื่อจ่ายออเดอร์ (ค่า = เลขออเดอร์) — ดู PaymentGatewayService::attachSlipToOrder */
    public const TOPUP_PAYS_ORDER = 'pay_order_id';

    /**
     * 🧾 (2026-12-29) เงินจากสลิปของออเดอร์เข้ากระเป๋าแล้ว → ตัดจ่ายออเดอร์นั้นต่อทันที
     *
     * ตัดเฉพาะเมื่อเงินก้อนนี้พอจ่ายทั้งออเดอร์ (ไม่เอาเงินเดิมในกระเป๋ามาโปะโดยลูกค้าไม่ได้สั่ง)
     * ออเดอร์ยกเลิก/จ่ายแล้ว/ของหมด หรือโอนมาไม่ครบ = เงินอยู่ในกระเป๋าลูกค้า ใช้หรือถอนได้ ไม่ต้องรอแอดมินคืน
     */
    private function payOrderFromTopup(PaymentTransaction $topup, int $orderId, float $credited): void
    {
        try {
            $outcome = DB::transaction(function () use ($topup, $orderId, $credited) {
                $order = Order::whereKey($orderId)->where('user_id', $topup->user_id)->lockForUpdate()->first();
                if (! $order || ! $order->canRetryPayment()) {
                    return 'order_closed';
                }
                if ($credited + 0.005 < (float) $order->total_amount) {
                    return 'not_enough';
                }
                if ($order->paymentStockProblem() !== null) {
                    return 'out_of_stock';
                }

                $order->suppressStatusNotification = true;
                $order->update(['payment_method' => 'wallet']);

                $bill = $this->createOrderPayment($order, 'wallet', ['metadata' => [
                    'source' => 'order_slip',
                    'funded_by' => \App\Services\Wallet\WalletIncomeSource::ORDER_PAYMENT_IN,
                    'topup_transaction_id' => $topup->id,
                    'wallet_flow' => [
                        'received' => $credited,
                        'charged' => round((float) $order->total_amount, 2),
                        'kept' => round($credited - (float) $order->total_amount, 2),
                    ],
                ]]);
                $result = $this->processPayment($bill, []);
                if (! $result['success']) {
                    throw new Exception((string) ($result['message'] ?? 'wallet payment failed'));
                }

                return 'paid';
            });
        } catch (\Throwable $e) {
            TransactionGuard::rethrowIfAborted($e);

            // เงินอยู่ในกระเป๋าแล้ว ลูกค้ากดจ่ายเองจากหน้าออเดอร์ได้
            Log::error('PaymentService: ตัดกระเป๋าจ่ายออเดอร์หลังตรวจสลิปไม่สำเร็จ', [
                'transaction_id' => $topup->id,
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            $outcome = 'failed';
        }

        $topup->update(['metadata' => array_merge($topup->metadata ?? [], ['pay_order_outcome' => $outcome])]);
    }

    /**
     * 🧾 (2026-12-26) บิลที่แนบสลิปหลายใบเติมเงินได้ครั้งเดียว — ใบที่เหลืออาจเป็นเงินอีกก้อนของลูกค้า
     * ตั้งธงให้โผล่ในแท็บ "โอนเกินยอด" ของแอดมิน ไม่ให้หายไปพร้อมบิลที่ปิด
     */
    private function flagLeftoverSlips(PaymentTransaction $transaction): void
    {
        if ($transaction->payment_method !== \App\Services\PaymentGatewayService::BANK_SLIP_METHOD) {
            return;
        }

        $sms = \App\Models\SmsPaymentNotification::where('matched_transaction_id', $transaction->id)->value('amount');
        $leftover = \App\Support\Wallet\TopupSlips::leftover($transaction->metadata, $sms === null ? null : (float) $sms);
        if ($leftover === null) {
            return;
        }

        $metadata = $transaction->metadata ?? [];
        $metadata['overpay'] = [
            'amount' => round((float) data_get($metadata, 'overpay.amount', 0) + $leftover['amount'], 2),
            'other_slips' => $leftover['slips'],
            'resolved_at' => null,
        ];
        $transaction->update(['metadata' => $metadata]);
    }

    /**
     * บิลชำระเงินประเภท 'withdrawal' — ปิดไม่ได้ ต้องถอนผ่านคำขอถอนเงินเท่านั้น
     *
     * 🔒 (2026-12-23) เดิมหักกระเป๋าตรงนี้ได้เลย โดยไม่ผ่าน KYC บัญชีที่ยืนยัน ค่าธรรมเนียม และภาษี
     *    ไม่มีโค้ดไหนสร้างบิลประเภทนี้ ถ้าโผล่มาคือผิดปกติ → หยุดทั้งรายการ (สถานะบิลและกระเป๋าไม่ขยับ)
     */
    protected function completeWithdrawal(PaymentTransaction $transaction): never
    {
        Log::critical('PaymentService: withdrawal payment transaction refused — withdrawals must use WithdrawalService', [
            'transaction_id' => $transaction->id,
            'user_id' => $transaction->user_id,
            'amount' => $transaction->amount,
        ]);

        throw new \RuntimeException('ปิดรายการถอนเงินจากหน้านี้ไม่ได้ กรุณาใช้คำขอถอนเงิน');
    }

    /**
     * สร้าง unique amount (เพิ่มทศนิยม) สำหรับ SMS Checker auto-matching
     *
     * ตรวจสอบว่า payment method เป็น promptpay/bank_transfer
     * และมีบัญชีธนาคารที่เปิดใช้ SMS Checker หรือไม่
     * ถ้ามี → สร้างยอดชำระที่มีทศนิยมเฉพาะ (เช่น 1000.37)
     * แล้วอัพเดท PaymentTransaction.amount เป็นยอดใหม่
     */
    protected function generateUniqueAmountIfNeeded(PaymentTransaction $transaction): ?UniquePaymentAmount
    {
        Log::info('SMS Checker: generateUniqueAmountIfNeeded() called', [
            'transaction_id' => $transaction->id,
            'payment_method' => $transaction->payment_method,
            'amount' => $transaction->amount,
        ]);

        // เฉพาะ promptpay และ bank_transfer เท่านั้น
        if (! in_array($transaction->payment_method, ['promptpay', 'bank_transfer'])) {
            Log::debug('SMS Checker: ข้าม - payment method ไม่ใช่ promptpay/bank_transfer', [
                'method' => $transaction->payment_method,
            ]);

            return null;
        }

        // ตรวจสอบว่ามี unique amount แล้วหรือยัง (จาก Model boot หรือการเรียกก่อนหน้า)
        $metadata = $transaction->metadata ?? [];
        if (! empty($metadata['unique_amount_id'])) {
            Log::debug('SMS Checker: ข้าม - มี unique amount แล้ว', [
                'transaction_id' => $transaction->id,
                'unique_amount_id' => $metadata['unique_amount_id'],
            ]);

            // คืน UniquePaymentAmount record ที่มีอยู่
            return UniquePaymentAmount::find($metadata['unique_amount_id']);
        }

        // ตรวจสอบว่าระบบ SMS Checker เปิดใช้งานหรือไม่
        // ถ้า config เปิด (default = true) → สร้าง unique amount เสมอ
        // ถ้า config ปิด → fallback เช็ค device/bank account แบบเดิม
        //
        // ⚠️ ใช้ default = true เพื่อให้ทำงานแม้ config ยังไม่ถูก cache
        // (config file มี default = true อยู่แล้ว)
        $smsCheckerEnabled = config('smschecker.enabled', true);
        Log::info('SMS Checker: config enabled = '.var_export($smsCheckerEnabled, true));

        if (! $smsCheckerEnabled) {
            // config ปิด → ตรวจแบบเดิม (ต้องมี bank account หรือ device ที่ active)
            try {
                $hasSmsChecker = false;

                // ทาง 1: ตรวจบัญชีธนาคารที่เปิด SMS Checker
                try {
                    $hasSmsChecker = PaymentBankAccount::where('is_active', true)
                        ->where('sms_checker_enabled', true)
                        ->exists();
                } catch (\Exception $e) {
                    Log::debug('PaymentBankAccount check skipped: '.$e->getMessage());
                }

                // ทาง 2: ถ้าไม่มีบัญชี ให้ตรวจว่ามีอุปกรณ์ SMS Checker ที่ active อยู่
                if (! $hasSmsChecker) {
                    $hasSmsChecker = \App\Models\SmsCheckerDevice::where('status', 'active')->exists();
                }

                if (! $hasSmsChecker) {
                    Log::debug('SMS Checker: ไม่พบ active device หรือ bank account ที่เปิด SMS Checker');

                    return null;
                }
            } catch (\Exception $e) {
                Log::debug('SMS Checker check skipped: '.$e->getMessage());

                return null;
            }
        }

        Log::info('SMS Checker: กำลังสร้าง unique amount สำหรับ transaction #'.$transaction->id);

        // สร้าง unique amount
        try {
            $transactionType = $transaction->type ?? 'order';
            $uniqueAmount = UniquePaymentAmount::generate(
                $transaction->amount,
                $transaction->id,
                $transactionType,
                config('smschecker.unique_amount_expiry', 30)
            );

            if ($uniqueAmount) {
                // เก็บยอดเดิมใน metadata แล้วอัพเดทยอดชำระเป็น unique amount
                $metadata = $transaction->metadata ?? [];
                $metadata['original_amount'] = $transaction->amount;
                $metadata['unique_amount_id'] = $uniqueAmount->id;
                $metadata['decimal_suffix'] = $uniqueAmount->decimal_suffix;

                $transaction->update([
                    'amount' => $uniqueAmount->unique_amount,
                    'metadata' => $metadata,
                ]);

                Log::info('SMS Checker: สร้าง unique amount สำเร็จ', [
                    'transaction_id' => $transaction->id,
                    'original_amount' => $metadata['original_amount'],
                    'unique_amount' => $uniqueAmount->unique_amount,
                    'suffix' => $uniqueAmount->decimal_suffix,
                ]);

                return $uniqueAmount;
            }

            Log::warning('SMS Checker: ไม่สามารถสร้าง unique amount (suffix เต็ม)', [
                'transaction_id' => $transaction->id,
                'base_amount' => $transaction->amount,
            ]);
        } catch (\Exception $e) {
            Log::error('SMS Checker: เกิดข้อผิดพลาดในการสร้าง unique amount', [
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    // 🗑️ (2026-11-22) ลบ refundPayment() เดิม — ไม่มีผู้เรียก (app/ tests/ routes/) และอันตรายถ้าถูกเรียก:
    //    เพิ่มยอดกระเป๋าแบบ increment ตรง (ไม่ล็อก ไม่กันซ้ำ ข้าม WalletService) + บันทึก "completed" ให้ทุกช่องทาง
    //    ทั้งที่ช่องทางนอกกระเป๋าไม่ได้คืนเงินจริง · คืนเงินออเดอร์ใช้ RefundService::processFullRefund

    /**
     * Verify payment (for webhook callbacks)
     */
    public function verifyPayment(string $transactionId, array $data)
    {
        $transaction = PaymentTransaction::where('transaction_id', $transactionId)->firstOrFail();

        $provider = $this->getProvider($transaction->payment_method);

        if ($provider->verify($transaction, $data)) {
            $this->completePayment($transaction);

            return true;
        }

        return false;
    }

    /**
     * Get available payment methods
     *
     * ดึงรายการ payment methods ที่พร้อมใช้งาน
     * โดยรวมทั้ง built-in methods และ gateways ที่ active
     */
    public function getAvailablePaymentMethods(): array
    {
        // Built-in payment methods (ใช้งานได้เสมอ)
        $methods = [
            [
                'id' => 'wallet',
                'name' => 'Wallet',
                'description' => 'จ่ายด้วยยอดเงินในกระเป๋า',
                'icon' => '👛',
                'enabled' => true,
                'category' => 'internal',
            ],
            // 🚫 (2026-12-17) ยกเลิกเก็บเงินปลายทาง (cash_on_delivery) — ไม่เสนอเป็นตัวเลือกอีก
            //    provider ยังลงทะเบียนอยู่เพื่อปิดงานออเดอร์ COD ที่ค้างในระบบ
        ];

        // ดึง payment gateways ที่ active จาก database
        try {
            if (class_exists(PaymentGateway::class)) {
                $gateways = PaymentGateway::where('is_active', true)
                    ->where('is_available', true)
                    ->where('is_coming_soon', false)
                    ->orderBy('sort_order')
                    ->get();

                foreach ($gateways as $gateway) {
                    // ตรวจสอบว่ามี provider สำหรับ gateway นี้หรือไม่
                    if (! $this->hasProvider($gateway->code)) {
                        continue;
                    }

                    // 🚫 ไม่มีเก็บเงินปลายทางแล้ว แม้แถว gateway ในฐานข้อมูลจะยังเปิดอยู่
                    if (\App\Support\Shop\PaymentMethod::isCod($gateway->code)) {
                        continue;
                    }

                    $methods[] = [
                        'id' => $gateway->code,
                        'name' => $gateway->name,
                        'description' => $gateway->description,
                        'icon' => $gateway->icon,
                        'enabled' => $gateway->isConfigured(),
                        'category' => $gateway->category,
                        'color' => $gateway->color,
                        'test_mode' => $gateway->test_mode,
                        'supports_deposit' => $gateway->supports_deposit,
                        'supports_withdrawal' => $gateway->supports_withdrawal,
                        'fees' => $gateway->fees,
                        'limits' => $gateway->limits,
                    ];
                }
            }
        } catch (\Exception $e) {
            // PaymentGateway model not available or database not ready
            Log::warning('Could not load payment gateways: '.$e->getMessage());

            // Fallback to basic methods
            $methods = array_merge($methods, [
                [
                    'id' => 'promptpay',
                    'name' => 'PromptPay',
                    'description' => 'สแกน QR Code เพื่อชำระเงิน',
                    'icon' => '📱',
                    'enabled' => true,
                    'category' => 'thai',
                ],
                [
                    'id' => 'credit_card',
                    'name' => 'Credit/Debit Card',
                    'description' => 'บัตรเครดิต/เดบิต',
                    'icon' => '💳',
                    'enabled' => true,
                    'category' => 'card',
                ],
                [
                    'id' => 'bank_transfer',
                    'name' => 'Bank Transfer',
                    'description' => 'โอนเงินผ่านธนาคาร',
                    'icon' => '🏦',
                    'enabled' => true,
                    'category' => 'bank',
                ],
            ]);
        }

        // 💳 บัตรเครดิต/เดบิต ผ่าน Stripe (ใช้บัญชี/คีย์เดียวกับดูดวง) —
        //    แสดงอัตโนมัติเมื่อเปิดใช้งาน Stripe เท่านั้น (กันซ้ำถ้ามี gateway 'credit_card' อยู่แล้ว)
        try {
            if (app(OrderStripeService::class)->isEnabled()) {
                $hasCard = collect($methods)->contains(fn ($m) => ($m['id'] ?? null) === 'credit_card');
                if (! $hasCard) {
                    $methods[] = [
                        'id' => 'credit_card',
                        'name' => 'บัตรเครดิต/เดบิต',
                        'description' => 'ชำระผ่าน Stripe ปลอดภัย (Visa / Mastercard / JCB)',
                        'icon' => '💳',
                        'enabled' => true,
                        'category' => 'card',
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::debug('OrderStripe availability check failed: '.$e->getMessage());
        }

        // 🪙 (2026-10-13) เหรียญ TPIX — แสดงเมื่อแอดมินเปิดรับและตั้งกระเป๋ารับเงินแล้ว (คิดยอดตามราคาจริงจากพูล DEX)
        try {
            if (app(\App\Services\TpixPay\TpixPaySettings::class)->paymentsEnabled()) {
                $methods[] = [
                    'id' => 'tpix',
                    'name' => 'เหรียญ TPIX',
                    'description' => 'จ่ายด้วยเหรียญ TPIX บนเชน TPIX ตามราคาตลาดจริง (TPIX DEX)',
                    'icon' => '🪙',
                    'enabled' => true,
                    'category' => 'crypto',
                ];
            }
        } catch (\Throwable $e) {
            Log::debug('TPIX payment availability check failed: '.$e->getMessage());
        }

        return $methods;
    }

    /**
     * Get payment methods for deposit
     */
    public function getDepositMethods(): array
    {
        return array_filter($this->getAvailablePaymentMethods(), function ($method) {
            return ($method['supports_deposit'] ?? true) && ($method['enabled'] ?? false);
        });
    }

    /**
     * Get payment methods for withdrawal
     */
    public function getWithdrawalMethods(): array
    {
        return array_filter($this->getAvailablePaymentMethods(), function ($method) {
            return ($method['supports_withdrawal'] ?? false) && ($method['enabled'] ?? false);
        });
    }
}
