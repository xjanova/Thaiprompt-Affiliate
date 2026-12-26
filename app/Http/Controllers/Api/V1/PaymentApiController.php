<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Services\Payment\PaymentService;
use App\Services\Payment\WalletPaymentProvider;
use App\Services\PaymentGatewayService;
use App\Services\Shop\ShopPresenter;
use App\Services\Wallet\WalletSlipAutoApprover;
use App\Support\Shop\PaymentMethod;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * PaymentApiController
 *
 * API endpoints สำหรับ Payment ใน Mobile App
 * รองรับ: Payment methods, Initialize payment, Check status
 */
class PaymentApiController extends Controller
{
    /** วิธีชำระที่แอปใช้กับออเดอร์ร้านค้าที่ค้างจ่ายได้ */
    private const APP_PAYMENT_METHODS = [PaymentMethod::WALLET, PaymentMethod::PROMPTPAY, PaymentMethod::BANK_TRANSFER, PaymentMethod::TPIX];

    /** ยอดต่ำสุดของการโอนธนาคาร (บาท) — เท่ากับหน้าเว็บ */
    private const BANK_TOPUP_MIN = 100;

    /** วิธีเติมเงินที่บิลเก็บข้อมูลจ่ายครบในแถว (QR / บัญชีธนาคาร) → คืนบิลเดิมได้ */
    private const REUSABLE_TOPUP_METHODS = ['promptpay', 'bank_transfer'];

    /** บิลเดิมต้องเหลือเวลาจ่ายอย่างน้อยเท่านี้ (นาที) ถึงจะคืนให้ — ใกล้หมดอายุ = สร้างใหม่ */
    private const REUSABLE_TOPUP_MIN_MINUTES_LEFT = 5;

    protected PaymentService $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    // =====================================================
    // Payment Methods
    // =====================================================

    /**
     * ดึงรายการวิธีการชำระเงินที่ใช้ได้
     */
    public function getMethods(Request $request): JsonResponse
    {
        try {
            // ดึง payment methods ที่พร้อมใช้งาน
            $methods = $this->paymentService->getAvailablePaymentMethods();

            // Filter เฉพาะที่เปิดใช้งาน
            $enabledMethods = array_filter($methods, function ($method) {
                return $method['enabled'] ?? false;
            });

            // จัดกลุ่มตาม category
            $grouped = [];
            foreach ($enabledMethods as $method) {
                $category = $method['category'] ?? 'other';
                if (! isset($grouped[$category])) {
                    $grouped[$category] = [];
                }
                $grouped[$category][] = [
                    'id' => $method['id'],
                    'name' => $method['name'],
                    'description' => $method['description'] ?? '',
                    'icon' => $method['icon'] ?? null,
                    'color' => $method['color'] ?? null,
                    'fees' => $method['fees'] ?? null,
                    'limits' => $method['limits'] ?? null,
                    'test_mode' => $method['test_mode'] ?? false,
                ];
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'methods' => array_values($enabledMethods),
                    'grouped' => $grouped,
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Failed to get payment methods', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงรายการวิธีการชำระเงินได้',
            ], 500);
        }
    }

    /**
     * ดึงรายการวิธีการเติมเงิน (Deposit)
     */
    public function getDepositMethods(): JsonResponse
    {
        try {
            $methods = $this->paymentService->getDepositMethods();

            return response()->json([
                'success' => true,
                'data' => array_values($methods),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงรายการวิธีการเติมเงินได้',
            ], 500);
        }
    }

    // =====================================================
    // Initialize Payment
    // =====================================================

    /**
     * เริ่มต้น/ชำระใหม่สำหรับ Order ที่ยังค้างจ่าย
     *
     * 🛒 (2026-09-25) SHOP-07: แอปเรียกเส้นนี้เมื่อต้องการ QR พร้อมเพย์ใหม่ (หมดอายุ/สร้างไม่สำเร็จตอน checkout)
     *    หรือเปลี่ยนไปจ่ายด้วยกระเป๋าเงิน — รับเฉพาะ wallet | promptpay | bank_transfer
     *    ออเดอร์ที่ยกเลิก/จ่ายแล้ว/เก็บเงินปลายทาง ชำระผ่านเส้นนี้ไม่ได้
     */
    public function initializeOrderPayment(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|integer|min:1',
            'payment_method' => 'required|string|max:30',
        ], [
            'order_id.required' => 'กรุณาระบุคำสั่งซื้อ',
            'payment_method.required' => 'กรุณาเลือกวิธีการชำระเงิน',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'code' => 'VALIDATION_ERROR',
                'message' => $validator->errors()->first() ?: 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        $method = PaymentMethod::normalize((string) $request->input('payment_method'));

        try {
            $user = Auth::user();

            // 🔒 (2026-10-04) G1: ทั้งขั้นตอนอยู่ใน transaction เดียวและล็อกแถวออเดอร์ (lockForUpdate)
            //    แอป + เว็บกดจ่ายออเดอร์เดียวกันพร้อมกัน → คำขอหลังรอจนคำขอแรกจบ แล้วเห็นว่าจ่ายแล้ว (409)
            //    (WalletPaymentProvider::process ล็อก+ตรวจซ้ำอีกชั้น ครอบเส้นเว็บที่ไม่ผ่าน controller นี้)
            return DB::transaction(function () use ($request, $user, $method) {
                // ไม่พบ/ไม่ใช่ของผู้ใช้ → 404 เหมือนกัน (ไม่บอกว่ามีออเดอร์ของคนอื่น)
                $order = Order::where('user_id', $user->id)
                    ->whereKey((int) $request->input('order_id'))
                    ->lockForUpdate()
                    ->first();
                if (! $order) {
                    return response()->json([
                        'success' => false,
                        'code' => 'ORDER_NOT_FOUND',
                        'message' => 'ไม่พบคำสั่งซื้อ',
                    ], 404);
                }

                if ($order->payment_status === 'paid') {
                    return response()->json([
                        'success' => false,
                        'code' => 'ALREADY_PAID',
                        'message' => 'คำสั่งซื้อนี้ชำระเงินแล้ว',
                    ], 409);
                }

                if ($order->isCod()) {
                    return response()->json([
                        'success' => false,
                        'code' => 'COD_ORDER',
                        'message' => 'คำสั่งซื้อนี้เก็บเงินปลายทาง ชำระกับไรเดอร์เมื่อได้รับสินค้า',
                    ], 409);
                }

                if (! $order->canRetryPayment()) {
                    return response()->json([
                        'success' => false,
                        'code' => 'ORDER_NOT_PAYABLE',
                        'message' => 'คำสั่งซื้อนี้ชำระเงินไม่ได้แล้ว',
                    ], 409);
                }

                if (! in_array($method, self::APP_PAYMENT_METHODS, true) || ! $this->paymentService->hasProvider(PaymentMethod::providerKey($method))) {
                    return response()->json([
                        'success' => false,
                        'code' => 'PAYMENT_METHOD_UNAVAILABLE',
                        'message' => 'วิธีการชำระเงินนี้ไม่พร้อมใช้งานในแอป',
                    ], 422);
                }

                $providerKey = PaymentMethod::providerKey($method);

                // Idempotency: มีรายการรอชำระที่ยังไม่หมดอายุ → คืนรายการเดิม (พร้อม QR)
                $existingTransaction = PaymentTransaction::where('type', 'order_payment')
                    ->where('user_id', $user->id)
                    ->where('order_id', $order->id)
                    ->whereIn('status', ['pending', 'processing'])
                    ->where('payment_method', $providerKey)
                    ->latest('id')
                    ->first();

                if ($existingTransaction && ! $existingTransaction->isExpired() && $method !== PaymentMethod::WALLET) {
                    return response()->json([
                        'success' => true,
                        'message' => 'มีรายการรอชำระอยู่แล้ว',
                        'data' => ShopPresenter::payment($existingTransaction),
                    ]);
                }

                // 📦 ของหมดระหว่างที่ยังไม่จ่าย → ไม่ออกบิลใหม่ ไม่ตัดกระเป๋า
                if ($soldOut = $order->paymentStockProblem()) {
                    return response()->json([
                        'success' => false,
                        'code' => 'OUT_OF_STOCK',
                        'message' => $soldOut,
                    ], 409);
                }

                // เปลี่ยนวิธีชำระของออเดอร์ให้ตรงกับที่ผู้ซื้อเลือกจริง
                if (PaymentMethod::normalize($order->payment_method) !== $method) {
                    $order->suppressStatusNotification = true;
                    $order->update(['payment_method' => $method]);
                }

                // สร้าง payment transaction ใหม่
                // 🔁 (2026-10-13) QR ใหม่ → createOrderPayment ปิด QR เดิมของออเดอร์ + ปล่อยยอดจองให้ในธุรกรรมเดียวกัน
                //    (ไม่งั้นยอดเก่าหมดเวลาแล้ว cleanup ยกเลิกออเดอร์ทั้งที่ QR ใหม่ยังจ่ายได้)
                $transaction = $this->paymentService->createOrderPayment(
                    $order,
                    $providerKey,
                    [
                        'metadata' => [
                            'source' => 'mobile_app',
                        ],
                    ]
                );

                // ประมวลผล payment (ส่งเฉพาะข้อมูลที่ provider ต้องใช้ — ไม่ส่ง request ทั้งก้อน)
                // จ่ายวอลเลตสำเร็จ → PaymentService ยกเลิกบิลพร้อมเพย์ที่ค้างของออเดอร์นี้ให้เอง (ไม่รับเงินซ้ำ)
                $result = $this->paymentService->processPayment($transaction, []);

                if (! $result['success']) {
                    $failure = (string) ($result['message'] ?? '');

                    Log::warning('Order payment init failed', [
                        'order_id' => $order->id,
                        'method' => $method,
                        'message' => $failure,
                    ]);

                    return $this->orderPaymentFailure($failure);
                }

                // สร้าง response สำหรับ mobile app
                $responseData = $this->buildPaymentResponse($result['transaction'], $result['data'] ?? []);

                $order->refresh();
                $responseData['order'] = [
                    'id' => (int) $order->id,
                    'status' => (string) $order->status,
                    'payment_status' => (string) $order->payment_status,
                ];

                return response()->json([
                    'success' => true,
                    'message' => $order->payment_status === 'paid' ? 'ชำระเงินสำเร็จ' : 'เริ่มต้นการชำระเงินสำเร็จ',
                    'data' => $responseData,
                ]);
            });
        } catch (Exception $e) {
            Log::error('Failed to initialize order payment', [
                'error' => $e->getMessage(),
                'order_id' => $request->input('order_id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการเริ่มต้นการชำระเงิน',
            ], 500);
        }
    }

    /**
     * แปลงข้อความล้มเหลวจาก provider เป็นคำตอบภาษาไทย (ห้ามส่งข้อความดิบ)
     */
    private function orderPaymentFailure(string $failure): JsonResponse
    {
        return match (true) {
            str_contains($failure, 'Insufficient') => response()->json([
                'success' => false,
                'code' => 'INSUFFICIENT_BALANCE',
                'message' => 'ยอดเงินในกระเป๋าไม่เพียงพอ',
            ], 422),
            $failure === WalletPaymentProvider::ERROR_WALLET_INACTIVE => response()->json([
                'success' => false,
                'code' => 'WALLET_INACTIVE',
                'message' => WalletPaymentProvider::ERROR_WALLET_INACTIVE,
            ], 403),
            $failure === WalletPaymentProvider::ERROR_ORDER_ALREADY_PAID => response()->json([
                'success' => false,
                'code' => 'ALREADY_PAID',
                'message' => 'คำสั่งซื้อนี้ชำระเงินแล้ว',
            ], 409),
            $failure === WalletPaymentProvider::ERROR_ORDER_NOT_PAYABLE => response()->json([
                'success' => false,
                'code' => 'ORDER_NOT_PAYABLE',
                'message' => 'คำสั่งซื้อนี้ชำระเงินไม่ได้แล้ว',
            ], 409),
            // 🪙 TPIX: ข้อความจาก TpixPayException เป็นภาษาไทยที่ผู้ใช้อ่านได้ (ราคายังไม่พร้อม / เกินเพดาน / ยังไม่เปิด)
            str_contains($failure, 'TPIX') => response()->json([
                'success' => false,
                'code' => 'TPIX_UNAVAILABLE',
                'message' => $failure,
            ], 422),
            default => response()->json([
                'success' => false,
                'code' => 'PAYMENT_FAILED',
                'message' => 'เริ่มการชำระเงินไม่สำเร็จ กรุณาลองใหม่',
            ], 422),
        };
    }

    /**
     * เริ่มต้นการเติมเงิน Wallet
     */
    public function initializeWalletTopup(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'required|string',
        ], [
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0',
            'payment_method.required' => 'กรุณาเลือกวิธีการชำระเงิน',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        $lock = null;

        try {
            $user = Auth::user();

            // ตรวจสอบว่า payment method พร้อมใช้งาน
            // 🐛 แก้ 2026-12-18: เดิมเช็คแค่ "มี provider ลงทะเบียน" → ส่ง payment_method=wallet มา
            //    "เติมเงิน" จากกระเป๋าตัวเองได้ และยิงช่องทางที่ไม่ได้เปิดให้เติมเงิน (nfc_card ฯลฯ) ได้
            //    ตอนนี้รับเฉพาะช่องทางที่เปิดให้เติมเงินจริง ชุดเดียวกับหน้าเว็บ
            if (! $this->paymentService->hasProvider($request->payment_method)
                || ! in_array($request->payment_method, $this->allowedTopupMethods(), true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'วิธีการชำระเงินไม่พร้อมใช้งาน',
                ], 400);
            }

            // 🔁 (2026-11-28) กันสร้าง QR ซ้ำ: เน็ตหลุดหลังสร้าง QR แล้วแอปกดใหม่ → เดิมได้บิลที่ 2 (ยอดเศษสตางค์คนละตัว)
            //    ผู้ใช้โอนตาม QR แรกที่เห็นไปแล้วก็ยังจับคู่ได้ แต่บิลค้างซ้อนกันจนสับสน/โอนซ้ำ
            //    ตอนนี้: ล็อกต่อผู้ใช้ + มีบิลเติมเงินที่รอจ่ายยอดเดียวกัน วิธีเดียวกัน ยังไม่หมดอายุ → คืนบิลเดิม
            $lock = Cache::lock('wallet:topup:user:'.$user->id, 20);
            if (! $lock->get()) {
                $lock = null;

                return response()->json([
                    'success' => false,
                    'code' => 'TOPUP_IN_PROGRESS',
                    'message' => 'กำลังสร้างรายการเติมเงินอยู่ กรุณารอสักครู่',
                ], 409);
            }

            // 🏦 โอนธนาคาร: กติกายอดเดียวกับหน้าฝากเงินบนเว็บ (ยอดต่ำกว่า 100 บาท ธนาคารไม่ส่งข้อความแจ้ง จับคู่เองไม่ได้)
            if ($request->payment_method === 'bank_transfer') {
                $errors = (float) $request->amount < self::BANK_TOPUP_MIN
                    ? ['โอนผ่านธนาคารขั้นต่ำ '.self::BANK_TOPUP_MIN.' บาท']
                    : \App\Models\WalletSetting::validateDepositAmount((float) $request->amount);
                if ($errors) {
                    return response()->json(['success' => false, 'code' => 'AMOUNT_NOT_ALLOWED', 'message' => implode(' ', $errors)], 422);
                }
            }

            // wallet (ไม่บังคับ) = personal | shop | rider · แอปรุ่นเดิมไม่ส่ง = กระเป๋าส่วนตัว
            $walletType = \App\Support\Wallet\TopupWallet::resolve($user, $request->input('wallet'));
            $existing = $this->reusableTopup($user->id, (float) $request->amount, (string) $request->payment_method, $walletType);
            if ($existing) {
                $responseData = $this->buildPaymentResponse($existing, [
                    'qr_code' => $existing->promptpay_qr_code,
                    'response' => is_array($existing->gateway_response) ? $existing->gateway_response : [],
                ]);
                $responseData['reused'] = true;

                return response()->json([
                    'success' => true,
                    'message' => 'มีรายการเติมเงินยอดนี้รอชำระอยู่แล้ว ใช้รายการเดิมได้เลย',
                    'data' => $responseData,
                ]);
            }

            // สร้าง payment transaction
            $transaction = $this->paymentService->createWalletTopup(
                $user,
                $request->amount,
                $request->payment_method,
                [
                    'metadata' => [
                        'source' => 'mobile_app',
                        'wallet_type' => $walletType,
                        'device' => $request->header('User-Agent'),
                    ],
                ]
            );

            // 🏦 บิลโอนธนาคารอยู่ได้เท่าอายุยอดจอง (เท่าบิลบนเว็บ) — ลูกค้าโอนช้ากว่า 30 นาทีก็ยังจับคู่ได้
            if ($request->payment_method === 'bank_transfer') {
                $transaction->update(['expired_at' => now()->addMinutes((int) config('smschecker.unique_amount_expiry', 1440))]);
            }

            // ประมวลผล payment
            $result = $this->paymentService->processPayment($transaction, $request->all());

            if (! $result['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'] ?? 'การเติมเงินล้มเหลว',
                ], 400);
            }

            // สร้าง response สำหรับ mobile app
            $responseData = $this->buildPaymentResponse($result['transaction'], $result['data'] ?? []);

            return response()->json([
                'success' => true,
                'message' => 'เริ่มต้นการเติมเงินสำเร็จ',
                'data' => $responseData,
            ]);
        } catch (Exception $e) {
            Log::error('Failed to initialize wallet topup', [
                'error' => $e->getMessage(),
                'amount' => $request->amount,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการเริ่มต้นการเติมเงิน',
            ], 500);
        } finally {
            $lock?->release();
        }
    }

    /**
     * บิลโอนธนาคารที่ยังไม่จบของผู้ใช้ — ปิดแอปไปโอนเงินแล้วกลับมาเปิดบิลเดิมต่อได้ (ใหม่สุดก่อน ไม่เกิน 3 ใบ)
     */
    public function pendingBankTopups(): JsonResponse
    {
        $bills = PaymentTransaction::where('user_id', Auth::id())
            ->where('type', 'wallet_topup')
            ->whereIn('status', ['pending', 'processing'])
            ->where(fn ($q) => $q
                ->where(fn ($open) => $open->where('payment_method', 'bank_transfer')->where('expired_at', '>', now()))
                ->orWhere(fn ($slip) => $slip->where('payment_method', PaymentGatewayService::BANK_SLIP_METHOD)->where('created_at', '>', now()->subDays(7))))
            ->latest('id')
            ->limit(3)
            ->get()
            ->map(fn (PaymentTransaction $bill) => $this->buildPaymentResponse($bill, [
                'response' => is_array($bill->gateway_response) ? $bill->gateway_response : [],
            ]))
            ->values();

        return response()->json(['success' => true, 'data' => $bills]);
    }

    /**
     * แนบสลิปกับบิลโอนธนาคารใบเดิม — กติกาและการตรวจชุดเดียวกับหน้าเว็บ
     */
    public function attachTopupSlip(Request $request, string $transactionId, PaymentGatewayService $gateway): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'slip' => 'required|image|mimes:jpeg,png,jpg|max:5120',
        ], [
            'slip.required' => 'กรุณาเลือกรูปสลิป',
            'slip.uploaded' => 'อัปโหลดรูปไม่สำเร็จ กรุณาลองใหม่',
            'slip.image' => 'ไฟล์สลิปต้องเป็นรูปภาพ',
            'slip.mimes' => 'รองรับเฉพาะรูป JPG หรือ PNG',
            'slip.max' => 'รูปสลิปต้องไม่เกิน 5MB',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $bill = PaymentTransaction::where('transaction_id', $transactionId)
            ->where('user_id', Auth::id())
            ->where('type', 'wallet_topup')
            ->first();
        if (! $bill) {
            return response()->json(['success' => false, 'code' => 'NOT_FOUND', 'message' => 'ไม่พบรายการเติมเงิน'], 404);
        }

        try {
            $bill = $gateway->attachSlipToBankBill($bill, $request->file('slip'));
        } catch (\Throwable $e) {
            // service โยนข้อความไทยที่แสดงลูกค้าได้ — อย่างอื่นคือ error ของระบบ ห้ามหลุดออกไป
            $known = preg_match('/\p{Thai}/u', $e->getMessage()) === 1;
            if (! $known) {
                Log::error('Attach topup slip failed', ['transaction_id' => $transactionId, 'error' => $e->getMessage()]);
            }

            return response()->json([
                'success' => false,
                'code' => 'SLIP_REJECTED',
                'message' => $known ? $e->getMessage() : 'บันทึกสลิปไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            ], $known ? 422 : 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'ได้รับสลิปแล้ว ระบบกำลังตรวจสอบ',
            'data' => $this->buildPaymentResponse($bill->fresh(), []),
        ]);
    }

    /**
     * ผลตรวจสลิปของบิลที่แนบสลิปแล้ว (null = ยังไม่ได้แนบ) · checking = ระบบกำลังตรวจเอง ยังไม่ถึงมือแอดมิน
     *
     * @return array{checking: bool, message: string}|null
     */
    private function slipState(PaymentTransaction $transaction): ?array
    {
        if ($transaction->payment_method !== PaymentGatewayService::BANK_SLIP_METHOD) {
            return null;
        }
        if ($transaction->status === 'failed') {
            return ['checking' => false, 'message' => 'สลิปนี้ไม่ผ่านการตรวจ'.($transaction->notes ? ': '.$transaction->notes : '')];
        }
        $check = data_get($transaction->metadata, 'slip_check');
        $message = WalletSlipAutoApprover::customerMessage(is_array($check) ? $check : null);

        return ['checking' => $message === null, 'message' => $message ?? 'ระบบกำลังตรวจสลิปกับธนาคาร'];
    }

    /**
     * ช่องทางที่แอปใช้เติมเงินกระเป๋าได้
     *
     * = เกตเวย์เติมเงินที่เปิดอยู่ (ชุดเดียวกับหน้าเว็บ — PaymentGateway::topupMethodCodes)
     *   + เหรียญ TPIX (เว็บเติมผ่านหน้า /tpix-pay/topup แยกต่างหาก · TpixPaymentProvider ปฏิเสธเองเมื่อแอดมินยังไม่เปิดรับ)
     *   − wallet (เติมเงินกระเป๋าด้วยเงินในกระเป๋าตัวเองไม่ได้ ไม่ว่าจะตั้งค่าเกตเวย์ไว้อย่างไร)
     *
     * @return array<int, string>
     */
    private function allowedTopupMethods(): array
    {
        // 🏦 (2026-12-21) + สวิตช์กระเป๋า promptpay_enabled / bank_transfer_enabled (+ ต้องตั้งบัญชีรับโอนแล้ว) — ชุดเดียวกับหน้าเว็บ
        $methods = array_merge(
            app(\App\Services\Payment\CompanyBankAccount::class)->filterTopupMethods(PaymentGateway::topupMethodCodes()),
            [PaymentMethod::TPIX]
        );

        return array_values(array_diff($methods, [PaymentMethod::WALLET]));
    }

    /**
     * บิลเติมเงินที่รอจ่ายของผู้ใช้ ยอดเดียวกัน วิธีเดียวกัน ยังไม่หมดอายุ และสร้าง QR สำเร็จแล้ว (null = ไม่มี)
     *
     * ยอดเทียบกับ metadata.original_amount (ยอดก่อนเติมเศษสตางค์ของ SMS Checker) หรือ amount ถ้าไม่มี
     */
    private function reusableTopup(int $userId, float $amount, string $method, string $walletType): ?PaymentTransaction
    {
        if (! in_array($method, self::REUSABLE_TOPUP_METHODS, true)) {
            return null;
        }

        $candidates = PaymentTransaction::where('type', 'wallet_topup')
            ->where('user_id', $userId)
            ->where('payment_method', $method)
            ->whereIn('status', ['pending', 'processing'])
            ->where('expired_at', '>', now()->addMinutes(self::REUSABLE_TOPUP_MIN_MINUTES_LEFT))
            ->latest('id')
            ->limit(10)
            ->get();

        $wanted = round($amount, 2);

        foreach ($candidates as $transaction) {
            $metadata = is_array($transaction->metadata) ? $transaction->metadata : [];
            $base = round((float) ($metadata['original_amount'] ?? $transaction->amount), 2);
            if (abs($base - $wanted) > 0.004 || \App\Support\Wallet\TopupWallet::of($transaction) !== $walletType) {
                continue;
            }

            // ต้องมีข้อมูลให้จ่ายจริง (QR ของพร้อมเพย์ / ข้อมูลบัญชีของโอนธนาคาร) — ไม่งั้นแอปไม่มีอะไรให้ผู้ใช้สแกน
            $hasPayInfo = $method === 'promptpay'
                ? filled($transaction->promptpay_qr_code)
                : ! empty($transaction->gateway_response);
            if (! $hasPayInfo) {
                continue;
            }

            return $transaction;
        }

        return null;
    }

    // =====================================================
    // Payment Status
    // =====================================================

    /**
     * ตรวจสอบสถานะการชำระเงิน
     */
    public function checkStatus(string $transactionId): JsonResponse
    {
        try {
            $user = Auth::user();

            $transaction = PaymentTransaction::where('transaction_id', $transactionId)
                ->where('user_id', $user->id)
                ->first();

            if (! $transaction) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบรายการชำระเงิน',
                ], 404);
            }

            // ถ้ายังอยู่ในสถานะ processing ให้ลองเช็คกับ gateway
            if ($transaction->status === 'processing' && $transaction->gateway_transaction_id) {
                try {
                    $provider = $this->paymentService->getProvider($transaction->payment_method);
                    if (method_exists($provider, 'checkStatus')) {
                        $gatewayStatus = $provider->checkStatus($transaction);
                        // อัพเดท metadata
                        $transaction->update([
                            'gateway_response' => array_merge(
                                $transaction->gateway_response ?? [],
                                ['last_check' => $gatewayStatus]
                            ),
                        ]);
                    }
                } catch (Exception $e) {
                    // ถ้าเช็คไม่ได้ก็ใช้สถานะเดิม
                    Log::debug('Failed to check gateway status', ['error' => $e->getMessage()]);
                }
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'transaction_id' => $transaction->transaction_id,
                    'status' => $transaction->status,
                    'status_label' => $this->getStatusLabel($transaction->status),
                    'amount' => $transaction->amount,
                    // 💰 (2026-12-23) ยอดที่เข้ากระเป๋าจริง — amount มีเศษสตางค์ไว้จับคู่ยอดโอน (เช่น 500.37 เข้า 500.00)
                    'credit_amount' => $this->topupCreditAmount($transaction),
                    'currency' => $transaction->currency,
                    'payment_method' => $transaction->payment_method,
                    'type' => $transaction->type,
                    'order_id' => $transaction->order_id,
                    // สถานะออเดอร์ ให้แอป poll แล้วรู้ทันทีว่าร้านได้รับออเดอร์ที่จ่ายแล้ว
                    'order' => $transaction->order_id && ($order = Order::where('user_id', $user->id)->find($transaction->order_id)) ? [
                        'id' => (int) $order->id,
                        'order_number' => $order->order_number,
                        'status' => (string) $order->status,
                        'payment_status' => (string) $order->payment_status,
                    ] : null,
                    'created_at' => $transaction->created_at->toISOString(),
                    'completed_at' => $transaction->completed_at?->toISOString(),
                    'expired_at' => $transaction->expired_at?->toISOString(),
                    'is_expired' => $transaction->isExpired(),
                    'slip' => $this->slipState($transaction),
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Failed to check payment status', [
                'error' => $e->getMessage(),
                'transaction_id' => $transactionId,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถตรวจสอบสถานะการชำระเงินได้',
            ], 500);
        }
    }

    /**
     * ดึงประวัติการชำระเงิน
     */
    public function getHistory(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $perPage = $request->input('per_page', 15);
            $type = $request->input('type'); // order_payment, wallet_topup

            $query = PaymentTransaction::where('user_id', $user->id)
                ->orderBy('created_at', 'desc');

            if ($type) {
                $query->where('type', $type);
            }

            $transactions = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => [
                    'transactions' => $transactions->map(function ($t) {
                        return [
                            'id' => $t->id,
                            'transaction_id' => $t->transaction_id,
                            'type' => $t->type,
                            'type_label' => $this->getTypeLabel($t->type),
                            'status' => $t->status,
                            'status_label' => $this->getStatusLabel($t->status),
                            'amount' => $t->amount,
                            'currency' => $t->currency,
                            'payment_method' => $t->payment_method,
                            'order_id' => $t->order_id,
                            'created_at' => $t->created_at->toISOString(),
                            'completed_at' => $t->completed_at?->toISOString(),
                        ];
                    }),
                    'pagination' => [
                        'current_page' => $transactions->currentPage(),
                        'last_page' => $transactions->lastPage(),
                        'per_page' => $transactions->perPage(),
                        'total' => $transactions->total(),
                    ],
                ],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงประวัติการชำระเงินได้',
            ], 500);
        }
    }

    // =====================================================
    // Helper Methods
    // =====================================================

    /**
     * ยอดที่จะเข้ากระเป๋าของบิลเติมเงิน (ค่าเดียวกับที่ PaymentService::completeWalletTopup เติมให้) · บิลอื่น = null
     */
    private function topupCreditAmount(PaymentTransaction $transaction): ?float
    {
        return $transaction->type === 'wallet_topup' ? $transaction->billAmount() : null;
    }

    /**
     * สร้าง response สำหรับ payment
     */
    protected function buildPaymentResponse(PaymentTransaction $transaction, array $paymentData): array
    {
        // ออเดอร์ร้านค้าใช้รูปแบบกลางเดียวกับ checkout (App\Services\Shop\ShopPresenter::payment)
        if ($transaction->type === 'order_payment') {
            return ShopPresenter::payment($transaction, $paymentData);
        }

        $response = [
            'transaction_id' => $transaction->transaction_id,
            'status' => $transaction->status,
            'amount' => $transaction->amount,
            'credit_amount' => $this->topupCreditAmount($transaction),
            'currency' => $transaction->currency,
            'payment_method' => $transaction->payment_method,
            'expired_at' => $transaction->expired_at?->toISOString(),
            'slip' => $this->slipState($transaction),
        ];

        // เพิ่มข้อมูลเฉพาะตาม payment method
        $paymentResponse = $paymentData['response'] ?? [];

        // QR Code สำหรับ PromptPay
        if (isset($paymentData['qr_code'])) {
            $response['qr_code'] = $paymentData['qr_code'];
            $response['qr_code_url'] = $paymentData['qr_code_url'] ?? null;
        }

        // Redirect URL สำหรับ gateway ที่ต้อง redirect
        if (isset($paymentData['approval_url'])) {
            $response['redirect_url'] = $paymentData['approval_url'];
            $response['redirect_required'] = true;
        } elseif (isset($paymentData['authorize_uri'])) {
            $response['redirect_url'] = $paymentData['authorize_uri'];
            $response['redirect_required'] = true;
        } elseif (isset($paymentResponse['redirect_required']) && $paymentResponse['redirect_required']) {
            $response['redirect_required'] = true;
        }

        // Client secret สำหรับ Stripe
        if (isset($paymentData['client_secret'])) {
            $response['client_secret'] = $paymentData['client_secret'];
        }

        // Deep link สำหรับ TrueMoney หรืออื่นๆ
        if (isset($paymentResponse['deep_link'])) {
            $response['deep_link'] = $paymentResponse['deep_link'];
        }

        // 🪙 เหรียญ TPIX (เติมเงินด้วย TPIX)
        if ($transaction->payment_method === 'tpix') {
            $response['tpix'] = \App\Services\TpixPay\TpixPaymentPresenter::forTransaction($transaction, $paymentData);
            if (! empty($response['tpix']['pay_url'])) {
                $response['redirect_url'] = $response['tpix']['pay_url'];
            }
        }

        // Bank info สำหรับ Bank Transfer
        if ($transaction->payment_method === 'bank_transfer' && isset($paymentResponse['bank_name'])) {
            $response['bank_info'] = [
                'bank_name' => $paymentResponse['bank_name'],
                'bank_code' => $paymentResponse['bank_code'] ?? null,
                'account_number' => $paymentResponse['account_number'],
                'account_name' => $paymentResponse['account_name'],
                'branch' => $paymentResponse['branch'] ?? null,
                'ref_no' => $paymentResponse['ref_no'] ?? null,
                'instructions' => $paymentResponse['instructions'] ?? null,
            ];
        }

        // Gateway transaction ID
        if ($transaction->gateway_transaction_id) {
            $response['gateway_transaction_id'] = $transaction->gateway_transaction_id;
        }

        return $response;
    }

    /**
     * แปลง status เป็น label ภาษาไทย
     */
    protected function getStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'รอดำเนินการ',
            'processing' => 'กำลังดำเนินการ',
            'completed' => 'สำเร็จ',
            'failed' => 'ล้มเหลว',
            'cancelled' => 'ยกเลิก',
            'refunded' => 'คืนเงินแล้ว',
            'expired' => 'หมดอายุ',
            default => $status,
        };
    }

    /**
     * แปลง type เป็น label ภาษาไทย
     */
    protected function getTypeLabel(string $type): string
    {
        return match ($type) {
            'order_payment' => 'ชำระเงินคำสั่งซื้อ',
            'wallet_topup' => 'เติมเงิน Wallet',
            'withdrawal' => 'ถอนเงิน',
            'refund' => 'คืนเงิน',
            default => $type,
        };
    }
}
