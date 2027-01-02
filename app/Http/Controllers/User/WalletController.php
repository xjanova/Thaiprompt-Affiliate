<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletSetting;
use App\Services\CashbackService;
use App\Services\DebtCollectionService;
use App\Services\Payment\CompanyBankAccount;
use App\Services\Payment\PaymentService;
use App\Services\PaymentGatewayService;
use App\Services\Wallet\OwnWalletTransferService;
use App\Services\Wallet\WithdrawalTaxService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use App\Support\Wallet\PayoutRound;
use App\Support\Wallet\TopupSlips;
use App\Support\Wallet\TopupWallet;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WalletController extends Controller
{
    protected $walletService;

    protected $withdrawalService;

    protected $paymentGatewayService;

    protected $cashbackService;

    public function __construct(
        WalletService $walletService,
        WithdrawalService $withdrawalService,
        PaymentGatewayService $paymentGatewayService
    ) {
        $this->walletService = $walletService;
        $this->withdrawalService = $withdrawalService;
        $this->paymentGatewayService = $paymentGatewayService;
        $this->cashbackService = new CashbackService($walletService);
    }

    /**
     * Display wallet dashboard
     */
    public function index(OwnWalletTransferService $moves)
    {
        $user = auth()->user();
        $wallet = $this->walletService->getOrCreateWallet($user);
        $statistics = $this->walletService->getWalletStatistics($wallet);

        $recentTransactions = $wallet->transactions()
            ->with('relatedWallet.user')
            ->latest()
            ->take(10)
            ->get();

        $paymentMethods = $user->paymentMethods()->active()->get();
        $availableGateways = $this->paymentGatewayService->getAvailablePaymentMethods();

        // Get cashback statistics
        $cashbackTransactions = $wallet->transactions()
            ->where('type', 'cashback')
            ->where('status', 'completed')
            ->get();

        $cashbackStats = [
            'total' => $cashbackTransactions->sum('amount'),
            'count' => $cashbackTransactions->count(),
            'this_month' => $cashbackTransactions->filter(function ($t) {
                return $t->created_at->isCurrentMonth();
            })->sum('amount'),
            'last_30_days' => $cashbackTransactions->filter(function ($t) {
                return $t->created_at->greaterThanOrEqualTo(now()->subDays(30));
            })->sum('amount'),
        ];

        // Get admin adjustments and refunds statistics
        $adminTransactions = $wallet->transactions()
            ->where('status', 'completed')
            ->where(function ($query) {
                $query->where('reference_type', 'admin_adjustment')
                    ->orWhere('reference_type', 'admin_refund')
                    ->orWhere('reference_type', 'refund')
                    ->orWhere('type', 'refund');
            })
            ->get();

        $adminStats = [
            'total' => $adminTransactions->sum('amount'),
            'count' => $adminTransactions->count(),
            'this_month' => $adminTransactions->filter(function ($t) {
                return $t->created_at->isCurrentMonth();
            })->sum('amount'),
            'last_30_days' => $adminTransactions->filter(function ($t) {
                return $t->created_at->greaterThanOrEqualTo(now()->subDays(30));
            })->sum('amount'),
        ];

        // ดึงข้อมูลหนี้ค้างชำระ (ถ้ามี)
        $debtSummary = app(DebtCollectionService::class)->getUserDebtSummary($user->id);

        // 🏪 การ์ดกระเป๋าแยกตามที่มา: ส่วนตัว / ร้านตลาดไทยพร้อม / ร้าน e-commerce / ไรเดอร์
        $ownWallets = $this->walletService->ownWalletCards($user);
        $moveSources = $moves->sources($user, $ownWallets);
        $moveFeeText = $moves->feeText();
        $moveRequirement = $moves->requirement($user);

        return view('user.wallet.index', compact(
            'wallet',
            'ownWallets',
            'moveSources',
            'moveFeeText',
            'moveRequirement',
            'statistics',
            'recentTransactions',
            'paymentMethods',
            'availableGateways',
            'cashbackStats',
            'adminStats',
            'debtSummary'
        ));
    }

    /**
     * กระเป๋าที่เลือก (ค่าอื่นหรือไม่ส่งมา = กระเป๋าส่วนตัว)
     */
    private function walletType(Request $request): string
    {
        return Wallet::normalizeType($request->input('wallet'));
    }

    /**
     * ดึงยอดคงเหลือสำหรับ topbar (AJAX endpoint)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getBalanceAjax()
    {
        $user = auth()->user();

        try {
            $wallet = $this->walletService->getOrCreateWallet($user);

            return response()->json([
                'success' => true,
                'balance' => (float) ($wallet->balance ?? 0),
                'currency' => $wallet->currency ?? 'THB',
                'total_income' => (float) ($wallet->total_income ?? 0),
                'total_expense' => (float) ($wallet->total_expense ?? 0),
            ]);
        } catch (Exception $e) {
            Log::error('Get Wallet Balance AJAX Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'balance' => 0,
                'message' => 'ไม่สามารถดึงยอดคงเหลือได้',
            ], 500);
        }
    }

    /**
     * แสดงหน้าเติมเงิน Wallet
     *
     * ระบบเติมเงินแยกออกจากตะกร้าสินค้าโดยสมบูรณ์
     * ใช้ PaymentTransaction โดยตรง
     *
     * @return \Illuminate\View\View
     */
    public function topup(Request $request)
    {
        $user = auth()->user();
        $wallet = $this->walletService->walletOfType($user, TopupWallet::resolve($user, old('wallet', $request->query('wallet'))));
        $walletOptions = TopupWallet::options($user);

        $openTopups = $this->paymentGatewayService->openBankTopups($user);

        return view('user.wallet.topup', compact('wallet', 'walletOptions', 'openTopups'));
    }

    /**
     * ประมวลผลการเติมเงิน Wallet
     *
     * สร้าง PaymentTransaction โดยตรง และ redirect ไปหน้าชำระเงิน
     * ไม่ผ่านระบบตะกร้าสินค้า
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function processTopup(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:100|max:100000',
        ], [
            'amount.required' => 'กรุณาระบุจำนวนเงินที่ต้องการเติม',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลขเท่านั้น',
            'amount.min' => 'จำนวนเงินขั้นต่ำ 100 บาท',
            'amount.max' => 'จำนวนเงินสูงสุด 100,000 บาท',
        ]);

        try {
            $user = auth()->user();
            $amount = (float) $request->amount;

            // สร้าง PaymentTransaction สำหรับ wallet_topup โดยตรง
            $transaction = PaymentTransaction::create([
                'user_id' => $user->id,
                'store_id' => VendorStore::getPlatformStoreId(),
                'type' => 'wallet_topup',
                'payment_method' => 'pending', // รอเลือกวิธีชำระเงิน
                'status' => 'pending',
                'amount' => $amount,
                'currency' => 'THB',
                'expired_at' => now()->addMinutes(30),
                'metadata' => [
                    'source' => 'web',
                    'original_amount' => $amount,
                    'wallet_type' => TopupWallet::resolve($user, $request->input('wallet')),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ],
            ]);

            Log::info('Wallet Topup Transaction Created', [
                'transaction_id' => $transaction->transaction_id,
                'user_id' => $user->id,
                'amount' => $amount,
            ]);

            // Redirect ไปหน้าชำระเงินเติมเงิน
            return redirect()->route('user.wallet.topup.payment', $transaction->transaction_id)
                ->with('success', 'สร้างรายการเติมเงินสำเร็จ กรุณาเลือกวิธีชำระเงิน');

        } catch (Exception $e) {
            Log::error('Wallet Topup Error', [
                'user_id' => auth()->id(),
                'amount' => $request->amount,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()
                ->with('error', $this->userErrorText($e))
                ->withInput();
        }
    }

    /**
     * แสดงหน้าชำระเงินสำหรับเติมเงิน
     *
     * @return \Illuminate\View\View
     */
    public function topupPayment(string $transactionId)
    {
        $user = auth()->user();

        // ค้นหา transaction
        $transaction = PaymentTransaction::where('transaction_id', $transactionId)
            ->where('user_id', $user->id)
            ->where('type', 'wallet_topup')
            ->firstOrFail();

        // ตรวจสอบว่า transaction หมดอายุหรือยัง
        if ($transaction->isExpired()) {
            return redirect()->route('user.wallet.topup')
                ->with('error', 'รายการเติมเงินหมดอายุแล้ว กรุณาสร้างรายการใหม่');
        }

        // ตรวจสอบว่า transaction ชำระเงินแล้วหรือยัง
        if ($transaction->isCompleted()) {
            return redirect()->route('user.wallet.index')
                ->with('success', 'รายการเติมเงินนี้ชำระเงินสำเร็จแล้ว');
        }

        // ดึง payment gateways ที่พร้อมใช้งาน
        $paymentGateways = $this->topupGateways();
        $allowedTopupCodes = $this->allowedTopupCodes();

        $wallet = $this->walletService->getOrCreateWallet($user);

        return view('user.wallet.topup-payment', compact('transaction', 'paymentGateways', 'wallet', 'allowedTopupCodes'));
    }

    /**
     * ประมวลผลการชำระเงินเติมเงิน
     *
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function processTopupPayment(Request $request, string $transactionId)
    {
        // 🔒 (2026-10-29) เดิมรับ payment_method เป็นข้อความอะไรก็ได้ → ยิงช่องทางที่แอดมินปิดไว้ได้
        //    ตอนนี้รับเฉพาะเกตเวย์ที่เปิดอยู่ (หรือช่องทางสำรองที่หน้าเว็บแสดงเมื่อยังไม่ตั้งเกตเวย์)
        // 🏦 (2026-12-21) + สวิตช์กระเป๋า promptpay_enabled / bank_transfer_enabled (เดิมหน้านี้ไม่อ่าน)
        $allowedMethods = $this->allowedTopupCodes();
        $request->validate([
            'payment_method' => ['required', 'string', \Illuminate\Validation\Rule::in($allowedMethods)],
        ], [
            'payment_method.required' => 'กรุณาเลือกวิธีชำระเงิน',
            'payment_method.in' => 'ช่องทางชำระนี้ยังไม่เปิดให้บริการ',
        ]);

        $user = auth()->user();

        // ค้นหา transaction
        $transaction = PaymentTransaction::where('transaction_id', $transactionId)
            ->where('user_id', $user->id)
            ->where('type', 'wallet_topup')
            ->firstOrFail();

        // ตรวจสอบว่า transaction หมดอายุหรือยัง
        if ($transaction->isExpired()) {
            return redirect()->route('user.wallet.topup')
                ->with('error', 'รายการเติมเงินหมดอายุแล้ว กรุณาสร้างรายการใหม่');
        }

        // ตรวจสอบว่า transaction ชำระเงินแล้วหรือยัง
        if ($transaction->isCompleted()) {
            return redirect()->route('user.wallet.index')
                ->with('success', 'รายการเติมเงินนี้ชำระเงินสำเร็จแล้ว');
        }

        try {
            $paymentMethod = $request->payment_method;

            // อัปเดต payment method
            $transaction->update([
                'payment_method' => $paymentMethod,
            ]);

            // ประมวลผลตามประเภทการชำระเงิน
            $paymentService = app(PaymentService::class);

            $result = $paymentService->processPayment($transaction, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            if (! $result['success']) {
                return redirect()->back()
                    ->with('error', $result['message'] ?? 'การชำระเงินล้มเหลว');
            }

            // ตรวจสอบผลลัพธ์
            $updatedTransaction = $result['transaction'];

            // ถ้าต้องแสดง QR Code (PromptPay)
            if ($paymentMethod === 'promptpay' && isset($result['data']['qr_code'])) {
                return view('user.wallet.topup-promptpay', [
                    'transaction' => $updatedTransaction,
                    'qrCode' => $result['data']['qr_code'],
                    'refNo' => $result['data']['ref_no'] ?? null,
                    'response' => $result['data']['response'] ?? [],
                ]);
            }

            // ถ้าชำระเงินสำเร็จทันที
            if ($updatedTransaction->isCompleted()) {
                return redirect()->route('user.wallet.index')
                    ->with('success', 'เติมเงิน ฿'.number_format($transaction->amount, 2).' สำเร็จแล้ว!');
            }

            // ถ้ายังรอดำเนินการ
            return redirect()->route('user.wallet.topup.status', $transactionId)
                ->with('info', 'กำลังดำเนินการ กรุณารอสักครู่');

        } catch (Exception $e) {
            Log::error('Topup Payment Error', [
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()
                ->with('error', $this->userErrorText($e));
        }
    }

    /**
     * ตรวจสอบสถานะการชำระเงินเติมเงิน
     *
     * @return \Illuminate\View\View
     */
    public function topupStatus(string $transactionId)
    {
        $user = auth()->user();

        $transaction = PaymentTransaction::where('transaction_id', $transactionId)
            ->where('user_id', $user->id)
            ->where('type', 'wallet_topup')
            ->firstOrFail();

        // 🏦 (2026-12-21) บิลโอนธนาคาร (จับคู่ด้วย SMS) ที่ยังรอจ่าย → โชว์บัญชีบริษัท + QR ยอดตรงทุกสตางค์
        $companyAccount = null;
        $companyQr = '';
        $autoIn = false;
        if ($transaction->payment_method === 'bank_transfer'
            && in_array($transaction->status, ['pending', 'processing'], true)
            && ! $transaction->isExpired()) {
            $company = app(CompanyBankAccount::class);
            $companyAccount = $company->resolve();
            $companyQr = $companyAccount ? $company->promptPayQr((float) $transaction->amount) : '';
            // 📲 (2026-12-29) มือถือ SMS ฟังอยู่ = ยอดตรงเงินเข้าเอง ไม่ต้องแนบสลิป (สลิปเป็นทางสำรอง)
            $autoIn = $company->smsListening();
        }

        // 🧾 บิลแนบสลิป: ผลตรวจ SlipOK ในภาษาที่ลูกค้าเข้าใจ (ไม่โชว์เหตุผลภายใน) — แนบหลายใบ บอกผลทีละใบ
        $slipCheck = data_get($transaction->metadata, 'slip_check');
        $slips = array_map(fn (array $slip) => [
            'no' => $slip['no'],
            'at' => $slip['attached_at'] ? \Illuminate\Support\Carbon::parse($slip['attached_at'])->timezone(config('app.timezone')) : $transaction->created_at,
            'approved' => ($slip['check']['decision'] ?? null) === 'approved',
            'message' => \App\Services\Wallet\WalletSlipAutoApprover::customerMessage($slip['check']) ?? 'กำลังตรวจสลิปกับธนาคาร',
        ], TopupSlips::all($transaction->metadata));
        $slipMessage = \App\Services\Wallet\WalletSlipAutoApprover::customerMessage(is_array($slipCheck) ? $slipCheck : null);

        return view('user.wallet.topup-status', compact('transaction', 'companyAccount', 'companyQr', 'autoIn', 'slipCheck', 'slipMessage', 'slips'));
    }

    /**
     * API: ตรวจสอบสถานะ transaction (สำหรับ polling)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkTopupStatus(string $transactionId)
    {
        $user = auth()->user();

        $transaction = PaymentTransaction::where('transaction_id', $transactionId)
            ->where('user_id', $user->id)
            ->where('type', 'wallet_topup')
            ->first();

        if (! $transaction) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบรายการ',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $transaction->status,
                'is_completed' => $transaction->isCompleted(),
                'is_expired' => $transaction->isExpired(),
                'amount' => $transaction->amount,
                'paid_at' => $transaction->paid_at?->toIso8601String(),
                // 🧾 (2026-12-21) บิลแนบสลิป: ตรวจ SlipOK เสร็จหรือยัง (หน้าสถานะรีโหลดเมื่อมีผล)
                'slip_check' => data_get($transaction->metadata, 'slip_check.decision'),
            ],
        ]);
    }

    /**
     * Display deposit page
     */
    public function deposit(Request $request)
    {
        $user = auth()->user();
        $wallet = $this->walletService->walletOfType($user, TopupWallet::resolve($user, old('wallet', $request->query('wallet'))));
        $walletOptions = TopupWallet::options($user);
        $availableGateways = $this->paymentGatewayService->getAvailablePaymentMethods();

        // 🏦 (2026-12-21) บัญชีรับโอนของบริษัท — โชว์เฉพาะตอนเปิดช่องทางโอนธนาคารได้จริง (ไม่มีบัญชี = ไม่มีฟอร์ม)
        $company = app(CompanyBankAccount::class);
        $companyAccount = ! empty($availableGateways['bank_transfer']['enabled']) ? $company->resolve() : null;

        // แอดมินเปิดสวิตช์โอนธนาคารแต่ยังไม่ตั้งบัญชีรับโอน → เตือนเฉพาะแอดมิน (ลูกค้าแค่ไม่เห็นช่องทางนี้)
        $bankAccountMissing = (bool) WalletSetting::get('bank_transfer_enabled', false)
            && ! $company->isConfigured()
            && $user->hasRole(['admin', 'super_admin']);

        $openTopups = $this->paymentGatewayService->openBankTopups($user);
        $autoIn = $companyAccount && $company->smsListening();

        return view('user.wallet.deposit', compact('wallet', 'walletOptions', 'availableGateways', 'companyAccount', 'bankAccountMissing', 'openTopups', 'autoIn'));
    }

    /**
     * QR พร้อมเพย์ของบัญชีรับโอนบริษัท ฝังยอดเงิน (หน้าฝากเงินแบบโอนธนาคาร เรียกตอนลูกค้าพิมพ์ยอด)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function depositBankQr(Request $request)
    {
        $request->validate(['amount' => 'required|numeric|min:1|max:1000000']);

        $company = app(CompanyBankAccount::class);
        if (! $company->bankTransferAvailable()) {
            return response()->json(['success' => false, 'message' => 'ช่องทางโอนผ่านธนาคารยังไม่เปิดให้บริการ'], 404);
        }

        $qr = $company->promptPayQr((float) $request->amount);

        return response()->json([
            'success' => true,
            'data' => [
                // รับเฉพาะรูปที่สร้างในเครื่อง (data URI) — ไม่ส่ง payload ไปให้บริการภายนอกสร้างรูป
                'qr' => str_starts_with($qr, 'data:image/') ? $qr : null,
                'amount' => round((float) $request->amount, 2),
            ],
        ]);
    }

    /**
     * Display withdrawal page
     *
     * ✅ KYC gate: ถ้ายังไม่ผ่าน → redirect ไปหน้า KYC พร้อมข้อความอธิบาย
     * (Super Admin/Admin ข้าม)
     */
    public function withdraw(Request $request)
    {
        $user = auth()->user();

        // 📧 อีเมลจริง (2026-12-18) — สมัครด้วย LINE กดครั้งเดียวได้อีเมลแทนชั่วคราว ต้องเพิ่มอีเมลจริงก่อนถอน
        if (! \App\Services\WithdrawalService::hasRequiredEmail($user)) {
            return redirect()->route('user.profile')
                ->with('warning', \App\Services\WithdrawalService::EMAIL_REQUIRED_MESSAGE);
        }

        // KYC gate — ป้องกันฟอกเงิน + กฎการเงิน (ข้อ 13, 2026-12-19: แอดมินต้องผ่าน KYC ด้วย)
        if (! $user->isKycVerified()) {
            return redirect()->route('user.kyc.index')
                ->with('warning', 'กรุณายืนยันตัวตน (KYC) ก่อนถอนเงิน — '
                    .'อัพโหลดบัตรประชาชน + เซลฟี่เพื่อยืนยันตัวตนตามกฎการเงิน');
        }

        // 🏪 ?wallet=market|shop = ถอนจากกระเป๋าร้านตลาดไทยพร้อม / ร้าน e-commerce
        $wallet = $this->walletService->walletOfType($user, $this->walletType($request));
        // บัญชีรับเงินแยกตามกระเป๋า — แสดงเฉพาะบัญชีที่ตั้งไว้ให้ใบนี้
        $allMethods = $user->paymentMethods()->active()->get();
        $paymentMethods = $allMethods->filter(fn ($method) => $method->allowsWallet($wallet->type))->values();
        $hasOtherAccounts = $paymentMethods->isEmpty() && $allMethods->isNotEmpty();
        // 🏦 (2026-12-21) เปิดอยู่ = เลือกได้เฉพาะบัญชีที่แอดมินยืนยันแล้ว (หน้าเว็บปิดตัวเลือกอื่นพร้อมบอกสถานะ)
        $requireVerifiedBank = \App\Services\PayoutAccountVerificationService::requiredForWithdrawal();

        // นโยบายค่าธรรมเนียม — ไว้เขียนเงื่อนไขบนหน้า (ยอดจริงของยอดที่กรอกมาจาก withdrawPreview ที่เดียว)
        // (เดิมหน้าเว็บไม่บอกค่าธรรมเนียมเลย ลูกค้าจะงงว่าทำไมได้เงินไม่เต็ม)
        $feePolicy = [
            'min_amount' => (float) \App\Models\WalletSetting::get('withdrawal_min_amount', 0),
            'max_amount' => (float) \App\Models\WalletSetting::get('withdrawal_max_amount', 999999999),
            'fee_text' => $this->withdrawalService->feeText($wallet->type),
        ];
        // 💰 ถอนได้จริงตอนนี้ = ยอดในกระเป๋า − เงินที่ไรเดอร์ต้องนำส่ง · คำขอที่รอโอนถูกหักจากกระเป๋าไปแล้ว
        $heldForCod = min($this->walletService->codReserve($wallet), $wallet->availableAmount());
        $withdrawable = round($wallet->availableAmount() - $heldForCod, 2);
        $pendingAmount = $wallet->pendingWithdrawalAmount();
        // 📅 รอบโอนของกระเป๋าใบนี้
        $payout = [
            'text' => PayoutRound::text($wallet->type),
            'next' => PayoutRound::dateText(PayoutRound::next($wallet->type)),
            'cutoff' => PayoutRound::CUTOFF_TEXT,
        ];

        // 🧾 กติกาภาษีตามที่มาของเงิน (ที่มาที่ผู้ใช้มีเงินอยู่จริงขึ้นก่อน · ว่าง = ปิดการหักภาษี)
        $taxes = app(WithdrawalTaxService::class);
        $taxPolicy = $taxes->policy($user, $wallet);
        $taxMixedNote = $taxes->mixedNote();

        // 🧾 (2026-12-23) มียอดค้างชำระ → บอกก่อนกรอกฟอร์ม (null = ไม่มี)
        $debtMessage = \App\Services\DebtCollectionService::withdrawalBlockedMessage((int) $user->id);

        return view('user.wallet.withdraw', compact('wallet', 'paymentMethods', 'hasOtherAccounts', 'payout', 'feePolicy', 'taxPolicy', 'taxMixedNote', 'requireVerifiedBank', 'debtMessage', 'withdrawable', 'heldForCod', 'pendingAmount'));
    }

    /**
     * ค่าธรรมเนียม ภาษี และยอดที่จะได้รับจริงของยอดถอนที่กรอก (JSON) — GET /user/wallet/withdraw/preview?amount=
     *
     * สูตรเดียวกับตอนสร้างคำขอจริง (WithdrawalService) หน้าเว็บไม่คิดเลขเอง
     */
    public function withdrawPreview(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01|max:99999999|decimal:0,2',
        ], [
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลข',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0',
            'amount.max' => 'จำนวนเงินสูงเกินไป',
            'amount.decimal' => 'จำนวนเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first('amount')], 422);
        }

        return response()->json([
            'success' => true,
            'data' => $this->withdrawalService->preview($request->user(), (float) $request->input('amount'), $this->walletType($request)),
        ]);
    }

    /**
     * Submit withdrawal request
     */
    public function submitWithdrawal(Request $request)
    {
        // PIN บังคับเฉพาะกระเป๋าที่ตั้ง PIN ไว้ — ลูกค้าบอท (ไม่มี PIN) ไม่ต้องกรอก
        // 🔒 (2026-07-16) เดิมฟอร์มบังคับกรอก PIN แต่ controller ทิ้งค่านั้นเลย
        //    (ไม่ validate ไม่ส่งต่อ) — คนตั้ง PIN จริงกลับถอนไม่ได้เพราะ service
        //    ได้แต่ค่าว่าง ตอนนี้ส่งต่อไป verify จริงใน WithdrawalService
        $walletType = $this->walletType($request);
        $wallet = $this->walletService->walletOfType(auth()->user(), $walletType);

        // 🐛 แก้ 2026-12-18: decimal:0,2 — เดิมรับทศนิยมเกิน 2 ตำแหน่ง (ถอน 100.005 กันเงิน 100.00 แต่บันทึก/จ่าย 100.01)
        $request->validate([
            'amount' => 'required|numeric|min:0.01|decimal:0,2',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'user_note' => 'nullable|string|max:500',
            'expected_net_amount' => 'nullable|numeric',
            'pin' => $wallet->hasPIN() ? 'required|string' : 'nullable|string',
        ], [
            'expected_net_amount.numeric' => WithdrawalService::AMOUNTS_CHANGED_MESSAGE,
            'amount.decimal' => 'จำนวนเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
            'pin.required' => 'กรุณากรอก PIN กระเป๋าเงิน',
        ]);

        try {
            $withdrawal = $this->withdrawalService->createWithdrawalRequest(
                auth()->user(),
                $request->amount,
                $request->payment_method_id,
                $request->user_note,
                $request->pin,
                $request->filled('expected_net_amount') ? (float) $request->input('expected_net_amount') : null,
                $walletType
            );

            return redirect()->route('user.wallet.withdrawals')
                ->with('success', 'ส่งคำขอถอนเงินเรียบร้อยแล้ว รหัสคำขอ: '.$withdrawal->request_id.' · รอบโอน'.$withdrawal->payout_date_text);
        } catch (Exception $e) {
            // คืนยอด/บัญชี/หมายเหตุที่กรอกไว้ (ไม่คืน PIN) — ลูกค้าไม่ต้องพิมพ์ใหม่ทั้งฟอร์ม
            return redirect()->back()->withInput($request->except(['pin', 'expected_net_amount']))->with('error', $this->userErrorText($e));
        }
    }

    /** กติกาตรวจฟอร์มย้ายเงินเข้ากระเป๋าส่วนตัว (พรีวิวและตอนย้ายจริง) */
    private function moveRules(): array
    {
        return [[
            'move_from' => 'required|in:'.implode(',', OwnWalletTransferService::sourceTypes()),
            'move_amount' => 'required|numeric|min:0.01|max:99999999|decimal:0,2',
        ], [
            'move_from.*' => 'กรุณาเลือกกระเป๋าที่จะย้ายเงินออก',
            'move_amount.required' => 'กรุณาระบุจำนวนเงินที่จะย้าย',
            'move_amount.decimal' => 'จำนวนเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
            'move_amount.*' => 'จำนวนเงินไม่ถูกต้อง',
            'move_expected_net.*' => WithdrawalService::AMOUNTS_CHANGED_MESSAGE,
        ]];
    }

    /**
     * ค่าธรรมเนียมและยอดที่จะเข้ากระเป๋าส่วนตัว (JSON) — GET /user/wallet/move/preview
     */
    public function movePreview(Request $request, OwnWalletTransferService $moves): \Illuminate\Http\JsonResponse
    {
        [$rules, $messages] = $this->moveRules();
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules, $messages);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        try {
            $data = $moves->preview($request->user(), (string) $request->input('move_from'), (float) $request->input('move_amount'));
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * ย้ายเงินจากกระเป๋าร้าน/ไรเดอร์ของตัวเองเข้ากระเป๋าส่วนตัว — POST /user/wallet/move
     */
    public function moveToPersonal(Request $request, OwnWalletTransferService $moves)
    {
        [$rules, $messages] = $this->moveRules();
        $data = $request->validate($rules + [
            'move_expected_net' => 'required|numeric',
            'move_pin' => 'nullable|string|max:20',
        ], $messages);
        $user = $request->user();

        // กดย้ำเร็ว ๆ = ย้ายครั้งเดียว (ปล่อยให้หมดอายุเองเมื่อสำเร็จ)
        $lock = Cache::lock('own-wallet-move:'.$user->id, 10);
        if (! $lock->get()) {
            return redirect()->route('user.wallet.index')->with('error', 'เพิ่งกดย้ายเงินไป กรุณาดูยอดก่อน แล้วรอ 10 วินาทีค่อยทำรายการใหม่');
        }

        try {
            $done = $moves->transfer($user, $data['move_from'], (float) $data['move_amount'], $data['move_pin'] ?? null, (float) $data['move_expected_net']);
        } catch (Exception $e) {
            $lock->release();

            return redirect()->route('user.wallet.index')
                ->withInput($request->only(['move_from', 'move_amount']))
                ->with('error', $e instanceof \DomainException ? $e->getMessage() : $this->userErrorText($e));
        }

        return redirect()->route('user.wallet.index')->with('success', 'ย้ายเงินเข้ากระเป๋าส่วนตัวแล้ว '.number_format($done['net_amount'], 2).' บาท'
            .($done['fee'] > 0 ? ' (หักค่าธรรมเนียม '.number_format($done['fee'], 2).' บาท)' : ' ไม่มีค่าธรรมเนียม'));
    }

    /**
     * Display withdrawal history
     */
    public function withdrawals()
    {
        $user = auth()->user();
        $withdrawals = $this->withdrawalService->getUserWithdrawals($user, 20);
        $statistics = $this->withdrawalService->getWithdrawalStatistics($user);

        return view('user.wallet.withdrawals', compact('withdrawals', 'statistics'));
    }

    /**
     * Cancel withdrawal request
     */
    public function cancelWithdrawal($id)
    {
        try {
            $withdrawal = auth()->user()->withdrawalRequests()->findOrFail($id);
            $this->withdrawalService->cancelWithdrawal($withdrawal, auth()->user());

            return redirect()->back()->with('success', 'ยกเลิกคำขอถอนเงินเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return redirect()->back()->with('error', $this->userErrorText($e));
        }
    }

    /**
     * Display transfer page
     */
    public function transfer()
    {
        $wallet = $this->walletService->getOrCreateWallet(auth()->user());
        $feePolicy = $this->transferFeePolicy($wallet);
        // โทเคนใช้ครั้งเดียวต่อฟอร์ม — กดยืนยันซ้ำ/กดย้อนกลับแล้วส่งใหม่ จะไม่โอนซ้ำ
        $transferToken = (string) Str::uuid();

        $pinWait = $this->walletService->webPinWaitMessage($wallet);

        return view('user.wallet.transfer', compact('wallet', 'feePolicy', 'transferToken', 'pinWait'));
    }

    /**
     * Submit transfer
     */
    public function submitTransfer(Request $request)
    {
        $fromWallet = $this->walletService->getOrCreateWallet(auth()->user());

        // 🔐 (2026-12-22) โอนเงินต้องมี PIN ทุกกระเป๋า — ยังไม่ตั้ง = หน้าโอนแสดงช่องตั้ง PIN แทนฟอร์ม
        if (! $fromWallet->hasPIN()) {
            return redirect()->route('user.wallet.transfer')->withInput($request->except('pin'))
                ->with('error', WalletService::PIN_NOT_SET_MESSAGE);
        }

        // PIN แรกที่ตั้งบนเว็บยังโอนไม่ได้ — หน้าโอนแสดงเวลาที่ใช้ได้กับปุ่มยืนยันตัวแทนฟอร์ม
        if ($wait = $this->walletService->webPinWaitMessage($fromWallet)) {
            return redirect()->route('user.wallet.transfer')->withInput($request->except('pin'))->with('error', $wait);
        }

        // 🐛 แก้ 2026-12-18: decimal:0,2 — เดิมโอน 1.005 หักผู้โอน 1.00 แต่เข้าผู้รับ 1.01
        $request->validate([
            'wallet_address' => 'required|string|exists:wallets,wallet_address',
            'amount' => 'required|numeric|min:0.01|decimal:0,2',
            'pin' => 'required|string',
            'description' => 'nullable|string|max:255',
            'transfer_token' => 'nullable|string|max:64',
        ], [
            'wallet_address.required' => 'กรุณาระบุ Wallet Address ผู้รับ',
            'wallet_address.exists' => 'ไม่พบ Wallet Address นี้ในระบบ',
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0',
            'amount.decimal' => 'จำนวนเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
            'pin.required' => 'กรุณากรอก PIN กระเป๋าเงิน',
        ]);

        // 🔒 (2026-10-29) กันโอนซ้ำจากการกดยืนยัน 2 ที / ย้อนกลับแล้วส่งฟอร์มเดิม
        //    (หน้าโอน QR มี idempotency อยู่แล้ว แต่หน้าโอนปกติไม่มีเลย)
        $tokenKey = $request->filled('transfer_token')
            ? 'wallet-transfer:'.auth()->id().':'.$request->transfer_token
            : null;
        if ($tokenKey && ! Cache::add($tokenKey, 1, now()->addMinutes(30))) {
            return redirect()->route('user.wallet.transactions')
                ->with('info', 'รายการโอนนี้ถูกส่งไปแล้ว — ตรวจสอบได้ในประวัติธุรกรรม');
        }

        try {
            $toWallet = Wallet::personal()->where('wallet_address', $request->wallet_address)->firstOrFail();

            if ($fromWallet->id === $toWallet->id) {
                throw new Exception('ไม่สามารถโอนเงินให้ตัวเองได้');
            }

            // 🐛 (2026-10-29) เดิมเรียก transfer() ตรง ๆ — ไม่หักค่าธรรมเนียม ไม่เช็คยอดขั้นต่ำ
            //    ตามที่ตั้งไว้ (transfer_fee_amount / transfer_min_amount) ทั้งที่หน้าโอน QR หักครบ
            //    → ลูกค้าเลี่ยงค่าธรรมเนียมได้แค่เปลี่ยนมาใช้หน้านี้
            $amount = (float) $request->amount;
            $result = $this->walletService->transferWithFee(
                $fromWallet,
                $toWallet,
                $amount,
                (string) $request->input('pin', ''),
                $request->description ?: 'โอนเงิน'
            );

            $fee = (float) ($result['fee'] ?? 0);

            return redirect()->route('user.wallet.index')
                ->with('success', 'โอนเงินสำเร็จ ฿'.number_format($amount, 2).' ให้ '.($toWallet->user->name ?? 'ผู้รับ')
                    .($fee > 0 ? ' (ค่าธรรมเนียม ฿'.number_format($fee, 2).')' : ''));
        } catch (Exception $e) {
            // โอนไม่สำเร็จ → คืนโทเคนให้ส่งใหม่ได้ + คืนค่าที่กรอกไว้ (ไม่คืน PIN)
            if ($tokenKey) {
                Cache::forget($tokenKey);
            }

            return redirect()->back()->withInput($request->except('pin'))
                ->with('error', 'โอนเงินไม่สำเร็จ: '.$this->transferErrorText($e->getMessage()));
        }
    }

    /**
     * Display payment methods
     */
    public function paymentMethods()
    {
        $user = auth()->user();
        $paymentMethods = $user->paymentMethods()->latest()->get();
        $requireVerifiedBank = \App\Services\PayoutAccountVerificationService::requiredForWithdrawal();

        return view('user.wallet.payment-methods', compact('paymentMethods', 'requireVerifiedBank'));
    }

    /**
     * Store payment method
     */
    public function storePaymentMethod(Request $request)
    {
        // 🐛 (2026-10-29) เดิม rule ไม่มี nullable — ฟอร์มส่งช่องของประเภทอื่นมาเป็นค่าว่าง
        //    (กลายเป็น null) แล้วตก string/email → เพิ่มบัญชีรับเงินผ่านเว็บไม่ได้เลยสักประเภท
        $validated = $request->validate([
            'type' => 'required|in:promptpay,bank_transfer,paypal',
            'name' => 'required|string|max:255',
            'account_name' => 'nullable|required_if:type,promptpay,bank_transfer|string|max:255',
            'account_number' => ['nullable', 'required_if:type,promptpay,bank_transfer', 'string', 'max:50', 'regex:/^[0-9][0-9\s\-]{7,}[0-9]$/'],
            'bank_name' => 'nullable|required_if:type,bank_transfer|string|max:255',
            'paypal_email' => 'nullable|required_if:type,paypal|email|max:255',
            'is_default' => 'boolean',
            'wallet_all' => 'nullable|boolean',
            'wallet_types' => 'nullable|array',
            'wallet_types.*' => 'in:'.implode(',', Wallet::TYPES),
            // 🏦 (2026-12-21) รูปหน้าสมุดบัญชี/ภาพหน้าจอแอปธนาคาร — แอดมินใช้ยืนยันบัญชีก่อนให้ถอนเงิน
            'verification_proof' => array_merge(['required'], \App\Services\PayoutAccountVerificationService::PROOF_RULES),
        ], array_merge(\App\Services\PayoutAccountVerificationService::proofMessages(), [
            'type.required' => 'กรุณาเลือกประเภทบัญชีรับเงิน',
            'name.required' => 'กรุณาตั้งชื่อเรียกบัญชีนี้',
            'account_name.required_if' => 'กรุณากรอกชื่อเจ้าของบัญชี',
            'account_number.required_if' => 'กรุณากรอกเลขบัญชี / เบอร์พร้อมเพย์',
            'account_number.regex' => 'เลขบัญชี / เบอร์พร้อมเพย์ต้องเป็นตัวเลข (ใส่ขีดหรือเว้นวรรคได้)',
            'bank_name.required_if' => 'กรุณาเลือกธนาคาร',
            'paypal_email.required_if' => 'กรุณากรอกอีเมล PayPal',
            'paypal_email.email' => 'อีเมล PayPal ไม่ถูกต้อง',
        ]));
        // ไฟล์ไม่ใช่ข้อมูลบัญชี — เอาออกก่อน create (เก็บผ่าน PayoutAccountVerificationService)
        unset($validated['verification_proof'], $validated['wallet_all']);
        $validated['wallet_types'] = $this->pickedWalletTypes($request);

        // เก็บเฉพาะช่องของประเภทที่เลือก — ไม่ให้ค่าค้างข้ามประเภท
        $keep = match ($validated['type']) {
            'bank_transfer' => ['account_name', 'account_number', 'bank_name'],
            'promptpay' => ['account_name', 'account_number'],
            'paypal' => ['paypal_email'],
        };
        foreach (['account_name', 'account_number', 'bank_name', 'paypal_email'] as $field) {
            if (! in_array($field, $keep, true)) {
                $validated[$field] = null;
            }
        }
        $validated['is_default'] = $request->boolean('is_default')
            || ! auth()->user()->paymentMethods()->where('is_default', true)->exists(); // บัญชีแรก = ค่าเริ่มต้นให้เลย
        $validated['is_active'] = true;

        try {
            // 🔒 (2026-07-15) ใช้ $validated ไม่ใช่ $request->all() — เดิมผู้ใช้ยิง is_verified=1 มาเอง
            //    แล้วรับรองบัญชีธนาคารตัวเองได้ · (2026-12-21) ตอนนี้ is_verified ถูกบังคับใช้ตอนถอนเงินแล้ว
            //    และเอาออกจาก PaymentMethod::$fillable ด้วย (กันสองชั้น) — แอดมินยืนยันผ่าน PayoutAccountVerificationService เท่านั้น
            // สร้างบัญชี + เก็บรูปใน transaction เดียว — เก็บรูปไม่สำเร็จ = ไม่มีบัญชีไร้หลักฐานค้าง (ค่าเริ่มต้นเดิมก็ไม่ถูกล้าง)
            DB::transaction(function () use ($validated, $request) {
                $paymentMethod = auth()->user()->paymentMethods()->create($validated);

                app(\App\Services\PayoutAccountVerificationService::class)
                    ->storeProof($paymentMethod, $request->file('verification_proof'));
            });

            return redirect()->back()->with('success', 'เพิ่มบัญชีรับเงินแล้ว — รอแอดมินตรวจสอบรูปหน้าสมุดบัญชี เมื่อยืนยันแล้วจึงจะใช้ถอนเงินได้');
        } catch (Exception $e) {
            return redirect()->back()->withInput($request->except('verification_proof'))->with('error', $this->userErrorText($e));
        }
    }

    /**
     * กระเป๋าที่ติ๊กให้บัญชีรับเงิน (null = ใช้บัญชีเดียวกันทั้งหมด)
     *
     * เอาติ๊ก "ใช้บัญชีเดียวกันทั้งหมด" ออกแล้วไม่เลือกสักใบ = ให้เลือกก่อน (ไม่เดาว่าเป็นทุกใบ)
     *
     * @return array<int, string>|null
     */
    private function pickedWalletTypes(Request $request): ?array
    {
        $all = $request->boolean('wallet_all', true);
        if (! $all && empty($request->input('wallet_types'))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['wallet_types' => 'กรุณาเลือกอย่างน้อย 1 กระเป๋า หรือติ๊ก "ใช้บัญชีเดียวกันทั้งหมด"']);
        }

        return \App\Models\PaymentMethod::walletTypesFrom($all, $request->input('wallet_types'));
    }

    /**
     * เปลี่ยนกระเป๋าที่ใช้บัญชีรับเงินนี้ — POST /user/wallet/payment-method/{id}/wallets
     *
     * คำขอถอนที่ส่งไปแล้วไม่เปลี่ยน (เก็บข้อมูลบัญชีไว้กับคำขอ)
     */
    public function updatePaymentMethodWallets(Request $request, $id)
    {
        $request->validate([
            'wallet_all' => 'required|boolean',
            'wallet_types' => 'nullable|array',
            'wallet_types.*' => 'in:'.implode(',', Wallet::TYPES),
        ]);

        $paymentMethod = auth()->user()->paymentMethods()->active()->findOrFail($id);
        $paymentMethod->update(['wallet_types' => $this->pickedWalletTypes($request)]);

        return redirect()->back()->with('success', 'บันทึกแล้ว บัญชีนี้รับเงินจาก: '.$paymentMethod->wallet_types_label);
    }

    /**
     * 🏦 (2026-12-21) ส่งรูปหน้าสมุดบัญชีให้บัญชีเดิม (บัญชีเก่าที่ยังไม่มีรูป / บัญชีที่ไม่ผ่านแล้วส่งใหม่)
     */
    public function uploadPaymentMethodProof(Request $request, $id)
    {
        $request->validate([
            'verification_proof' => array_merge(['required'], \App\Services\PayoutAccountVerificationService::PROOF_RULES),
        ], \App\Services\PayoutAccountVerificationService::proofMessages());

        $paymentMethod = auth()->user()->paymentMethods()->active()->findOrFail($id);

        try {
            app(\App\Services\PayoutAccountVerificationService::class)
                ->storeProof($paymentMethod, $request->file('verification_proof'));

            return redirect()->back()->with('success', 'ส่งรูปหน้าสมุดบัญชีแล้ว รอแอดมินตรวจสอบ');
        } catch (Exception $e) {
            return redirect()->back()->with('error', $this->userErrorText($e));
        }
    }

    /**
     * 🏦 (2026-12-21) เปิดรูปหน้าสมุดบัญชีของตัวเอง (private disk) — บัญชีคนอื่น = 404
     */
    public function paymentMethodProof($id)
    {
        $paymentMethod = auth()->user()->paymentMethods()->findOrFail($id);

        return app(\App\Services\PayoutAccountVerificationService::class)->proofResponse($paymentMethod);
    }

    /**
     * Delete payment method
     */
    public function deletePaymentMethod($id)
    {
        // เลขบัญชีของคนอื่น/ลบไปแล้ว = 404
        $paymentMethod = auth()->user()->paymentMethods()->findOrFail($id);

        try {
            // 🏦 (2026-12-23) กติกาเดียวกับแอป: มีคำขอถอนที่ยังไม่จบใช้บัญชีนี้ → ลบไม่ได้
            if (! $this->withdrawalService->deletePayoutAccount($paymentMethod)) {
                return redirect()->back()->with('error', \App\Services\WithdrawalService::PAYOUT_ACCOUNT_IN_USE_MESSAGE);
            }

            return redirect()->back()->with('success', 'ลบช่องทางการรับเงินเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return redirect()->back()->with('error', $this->userErrorText($e));
        }
    }

    /**
     * Display transactions
     */
    public function transactions(Request $request)
    {
        $wallet = $this->walletService->walletOfType(auth()->user(), $this->walletType($request));

        $query = $wallet->transactions()->with('relatedWallet.user');

        // Apply filters
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $transactions = $query->latest()->paginate(20);

        return view('user.wallet.transactions', compact('wallet', 'transactions'));
    }

    /**
     * ฝากเงินผ่าน PromptPay — สร้าง PaymentTransaction จริง + SMS Payment Checker
     *
     * Flow: สร้าง PaymentTransaction → สร้าง unique amount (ทศนิยมสำหรับ SMS matching)
     * → สร้าง QR Code EMVCo → แสดงหน้า topup-promptpay (มี polling อัตโนมัติ)
     * → SMS Checker จับคู่ยอดเงิน → auto-complete → เงินเข้า wallet
     *
     * ใช้ flow เดียวกับระบบ Topup และ Checkout (PaymentService + PromptPayProvider)
     */
    public function depositPromptPay(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1|max:1000000',
        ], [
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลขเท่านั้น',
            'amount.min' => 'จำนวนเงินขั้นต่ำ 1 บาท',
            'amount.max' => 'จำนวนเงินสูงสุด 1,000,000 บาท',
        ]);

        // 🏦 (2026-12-21) เดิมไม่อ่านสวิตช์ promptpay_enabled — แอดมินปิดแล้วยังยิง POST ตรงได้
        if (! app(CompanyBankAccount::class)->topupMethodEnabled('promptpay')) {
            return redirect()->back()
                ->with('error', 'ช่องทางพร้อมเพย์ปิดให้บริการชั่วคราว')
                ->withInput();
        }

        try {
            $user = auth()->user();
            $amount = (float) $request->amount;

            // ─── ขั้นตอนที่ 1: สร้าง PaymentTransaction (แบบเดียวกับ processTopup) ───
            // ⚠️ ตั้ง payment_method = 'pending' ก่อน เพื่อป้องกัน model boot event
            // สร้าง unique amount ซ้ำซ้อนกับ PaymentService::processPayment()
            $transaction = PaymentTransaction::create([
                'user_id' => $user->id,
                'store_id' => VendorStore::getPlatformStoreId(),
                'type' => 'wallet_topup',
                'payment_method' => 'pending',
                'status' => 'pending',
                'amount' => $amount,
                'currency' => 'THB',
                'expired_at' => now()->addMinutes(30),
                'metadata' => [
                    'source' => 'deposit_promptpay',
                    'original_amount' => $amount,
                    'wallet_type' => TopupWallet::resolve($user, $request->input('wallet')),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ],
            ]);

            Log::info('Deposit PromptPay: Transaction Created', [
                'transaction_id' => $transaction->transaction_id,
                'user_id' => $user->id,
                'amount' => $amount,
            ]);

            // ─── ขั้นตอนที่ 2: อัปเดต payment_method เป็น promptpay ───
            // (เหมือน processTopupPayment ที่ทำก่อนเรียก processPayment)
            $transaction->update([
                'payment_method' => 'promptpay',
            ]);
            $transaction->refresh(); // โหลดข้อมูลใหม่จาก DB เพื่อให้ metadata สดใหม่

            // ─── ขั้นตอนที่ 3: ประมวลผลผ่าน PaymentService ───
            // จะสร้าง unique amount + QR Code + ตั้งสถานะเป็น processing
            $paymentService = app(PaymentService::class);
            $result = $paymentService->processPayment($transaction, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            if (! $result['success']) {
                Log::warning('Deposit PromptPay: processPayment failed', [
                    'transaction_id' => $transaction->transaction_id,
                    'message' => $result['message'] ?? 'unknown',
                ]);

                return redirect()->back()
                    ->with('error', $result['message'] ?? 'ไม่สามารถสร้าง QR Code ได้ กรุณาลองใหม่อีกครั้ง')
                    ->withInput();
            }

            // ─── ขั้นตอนที่ 4: แสดงหน้า QR Code (ใช้ view เดียวกับ topup) ───
            $updatedTransaction = $result['transaction'];

            return view('user.wallet.topup-promptpay', [
                'transaction' => $updatedTransaction,
                'qrCode' => $result['data']['qr_code'] ?? '',
                'refNo' => $result['data']['ref_no'] ?? null,
                'response' => $result['data']['response'] ?? [],
            ]);

        } catch (Exception $e) {
            Log::error('Deposit PromptPay Error', [
                'user_id' => auth()->id(),
                'amount' => $request->amount,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->back()
                ->with('error', $this->userErrorText($e))
                ->withInput();
        }
    }

    /**
     * โอนธนาคาร: ออกบิลพร้อมยอดเฉพาะ (เช่น 100 → 100.37) แล้วพาไปหน้าสถานะที่มีเลขบัญชี + ยอดที่ต้องโอน
     *
     * เศษสตางค์ทำให้รู้ทันทีว่าเงินก้อนนี้เป็นของบิลไหน โดยไม่ต้องรอตรวจสลิป
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function depositBankBill(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:100|max:1000000',
        ], [
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลขเท่านั้น',
            'amount.min' => 'ยอดขั้นต่ำสำหรับโอนผ่านธนาคาร คือ 100 บาท',
            'amount.max' => 'จำนวนเงินสูงสุด 1,000,000 บาท',
        ]);

        if (! app(CompanyBankAccount::class)->bankTransferAvailable()) {
            return redirect()->back()->with('error', 'ช่องทางโอนผ่านธนาคารยังไม่เปิดให้บริการ')->withInput();
        }

        $user = auth()->user();
        $amount = round((float) $request->amount, 2);
        if ($errors = WalletSetting::validateDepositAmount($amount)) {
            return redirect()->back()->with('error', implode(', ', $errors))->withInput();
        }

        try {
            // กดซ้ำ/ย้อนกลับมากดใหม่ด้วยยอดเดิม → ใช้บิลเดิม (ยอดต้องไม่เปลี่ยนระหว่างที่ลูกค้ากำลังโอน)
            $walletType = TopupWallet::resolve($user, $request->input('wallet'));
            $existing = PaymentTransaction::where('user_id', $user->id)
                ->where('type', 'wallet_topup')
                ->where('payment_method', 'bank_transfer')
                ->where('status', 'processing')
                ->where('expired_at', '>', now()->addMinutes(30))
                ->latest('id')
                ->limit(10)
                ->get()
                ->first(fn ($bill) => TopupWallet::of($bill) === $walletType && abs((float) data_get($bill->metadata, 'original_amount', $bill->amount) - $amount) < 0.005);
            if ($existing) {
                return redirect()->route('user.wallet.topup.status', $existing->transaction_id);
            }

            // payment_method = 'pending' ก่อน กันยอดเฉพาะถูกสร้างซ้ำจาก model boot (แบบเดียวกับ depositPromptPay)
            $transaction = PaymentTransaction::create([
                'user_id' => $user->id,
                'store_id' => VendorStore::getPlatformStoreId(),
                'type' => 'wallet_topup',
                'payment_method' => 'pending',
                'status' => 'pending',
                'amount' => $amount,
                'currency' => 'THB',
                // เท่ากับอายุยอดจอง — ตลอดช่วงนี้ SMS ยังจับคู่บิลได้
                'expired_at' => now()->addMinutes((int) config('smschecker.unique_amount_expiry', 1440)),
                'metadata' => [
                    'source' => 'deposit_bank_bill',
                    'original_amount' => $amount,
                    'wallet_type' => TopupWallet::resolve($user, $request->input('wallet')),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ],
            ]);
            $transaction->update(['payment_method' => 'bank_transfer']);
            $transaction->refresh();

            $result = app(PaymentService::class)->processPayment($transaction, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
            if (! $result['success']) {
                return redirect()->back()
                    ->with('error', $result['message'] ?? 'สร้างรายการโอนไม่สำเร็จ กรุณาลองใหม่อีกครั้ง')
                    ->withInput();
            }

            return redirect()->route('user.wallet.topup.status', $transaction->transaction_id);
        } catch (Exception $e) {
            Log::error('Deposit bank bill error', ['user_id' => $user->id, 'amount' => $amount, 'error' => $e->getMessage()]);

            return redirect()->back()->with('error', $this->userErrorText($e))->withInput();
        }
    }

    /**
     * แนบสลิปกับบิลโอนธนาคารใบเดิม (ทางสำรองเมื่อระบบยังไม่เห็นเงินเข้า)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function attachTopupSlip(Request $request, string $transactionId)
    {
        $request->validate([
            'slip' => 'required|image|mimes:jpeg,png,jpg|max:5120',
        ], [
            'slip.required' => 'กรุณาเลือกรูปสลิป',
            'slip.image' => 'ไฟล์สลิปต้องเป็นรูปภาพ',
            'slip.mimes' => 'รองรับเฉพาะรูป JPG หรือ PNG',
            'slip.max' => 'รูปสลิปต้องไม่เกิน 5MB',
        ]);

        $transaction = PaymentTransaction::where('transaction_id', $transactionId)
            ->where('user_id', auth()->id())
            ->where('type', 'wallet_topup')
            ->firstOrFail();

        try {
            $bill = $this->paymentGatewayService->attachSlipToBankBill($transaction, $request->file('slip'));
        } catch (Exception $e) {
            // เงินเข้าเองระหว่างที่ลูกค้ากำลังเลือกรูป = ข่าวดี ไม่ใช่ข้อผิดพลาด
            return redirect()->route('user.wallet.topup.status', $transactionId)
                ->with($transaction->fresh()?->isCompleted() ? 'success' : 'error', $e->getMessage());
        }

        $slips = count(TopupSlips::all($bill->metadata));

        return redirect()->route('user.wallet.topup.status', $transactionId)
            ->with('success', $slips > 1 ? 'ได้รับสลิปใบที่ '.$slips.' แล้ว ระบบกำลังตรวจสอบ' : 'ได้รับสลิปแล้ว ระบบกำลังตรวจสอบ');
    }

    /**
     * Process Bank Transfer deposit
     *
     * ⚠️ ขั้นต่ำ 100 บาท - เนื่องจาก SMS แจ้งเตือนไม่ทำงานถ้ายอดต่ำกว่า 100 บาท
     * ยอดต่ำกว่า 100 บาท → ต้องใช้ PromptPay เท่านั้น
     */
    public function depositBankTransfer(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:100|max:1000000',
            'slip' => 'required|image|mimes:jpeg,png,jpg|max:5120', // 5MB max
            'note' => 'nullable|string|max:500',
        ], [
            'amount.min' => 'ยอดขั้นต่ำสำหรับโอนผ่านธนาคาร คือ 100 บาท กรุณาใช้ช่องทางพร้อมเพย์สำหรับยอดต่ำกว่า 100 บาท',
        ]);

        try {
            $user = auth()->user();
            $result = $this->paymentGatewayService->processBankTransfer(
                $user,
                $request->amount,
                $request->file('slip'),
                [
                    'note' => $request->note,
                    'wallet_type' => TopupWallet::resolve($user, $request->input('wallet')),
                    'ip_address' => $request->ip(),
                ]
            );

            // รหัสอ้างอิง = เลขบิลจริงใน payment_transactions (แอดมินค้นเจอในแอป SMS Checker)
            // 🧾 (2026-12-21) ไปหน้าสถานะ — ระบบตรวจสลิปด้วย SlipOK หลังตอบหน้านี้ หน้าสถานะเช็คผลให้เอง
            return redirect()->route('user.wallet.topup.status', $result['reference'])
                ->with('success', 'ส่งคำขอฝากเงินเรียบร้อย รหัสอ้างอิง: '.$result['reference'].' ระบบกำลังตรวจสลิปอัตโนมัติ');
        } catch (Exception $e) {
            // service โยนเฉพาะข้อความไทยที่แสดงลูกค้าได้ (ไม่มี error ดิบของระบบ)
            return redirect()->back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Process Stripe deposit
     */
    public function depositStripe(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1|max:1000000',
            'payment_method_id' => 'required|string',
        ]);

        try {
            $user = auth()->user();
            $result = $this->paymentGatewayService->processStripePayment(
                $user,
                $request->amount,
                $request->payment_method_id
            );

            return redirect()->route('user.wallet.index')
                ->with('success', 'ฝากเงินสำเร็จ จำนวน ฿'.number_format($request->amount, 2).' รหัส: '.$result['transaction_id']);
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Process PayPal deposit
     */
    public function depositPayPal(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1|max:1000000',
            'order_id' => 'required|string',
        ]);

        try {
            $user = auth()->user();
            $result = $this->paymentGatewayService->processPayPalPayment(
                $user,
                $request->amount,
                $request->order_id
            );

            return redirect()->route('user.wallet.index')
                ->with('success', 'ฝากเงินสำเร็จ จำนวน ฿'.number_format($request->amount, 2).' รหัส: '.$result['transaction_id']);
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Verify deposit payment
     */
    public function verifyDeposit($reference)
    {
        // 🐛 (2026-12-21) เดิมเรียก verifyPromptPayPayment() ที่ return true เสมอ → ตอบ "ชำระเงินสำเร็จ" ทุกเลขอ้างอิง
        //    ตอนนี้อ่านสถานะจริงของบิลเติมเงิน "ของผู้ใช้คนนี้" เท่านั้น
        $transaction = PaymentTransaction::where('transaction_id', (string) $reference)
            ->where('user_id', auth()->id())
            ->where('type', 'wallet_topup')
            ->first();

        if (! $transaction) {
            return redirect()->route('user.wallet.index')
                ->with('error', 'ไม่พบรายการเติมเงินนี้');
        }

        if ($transaction->isCompleted()) {
            return redirect()->route('user.wallet.index')
                ->with('success', 'ชำระเงินสำเร็จ เงินเข้ากระเป๋าแล้ว');
        }

        if (in_array($transaction->status, ['pending', 'processing'], true) && ! $transaction->isExpired()) {
            return redirect()->route('user.wallet.topup.status', $transaction->transaction_id)
                ->with('info', 'ยังไม่ได้รับการชำระเงินสำหรับรายการนี้ ระบบจะอัปเดตให้อัตโนมัติ');
        }

        return redirect()->route('user.wallet.index')
            ->with('error', 'รายการนี้ไม่สำเร็จหรือหมดอายุแล้ว กรุณาสร้างรายการใหม่');
    }

    /**
     * Set default payment method
     */
    public function setDefaultPaymentMethod($id)
    {
        try {
            $user = auth()->user();

            // Remove default from all payment methods
            $user->paymentMethods()->update(['is_default' => false]);

            // Set new default
            $paymentMethod = $user->paymentMethods()->findOrFail($id);
            $paymentMethod->update(['is_default' => true]);

            return redirect()->back()->with('success', 'ตั้งค่าช่องทางรับเงินเริ่มต้นเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return redirect()->back()->with('error', $this->userErrorText($e));
        }
    }

    // =====================================================
    // QR Code Transfer Functions
    // =====================================================

    /**
     * แสดง QR Code สำหรับรับเงิน
     *
     * สร้าง QR Code จาก Wallet Address
     * ผู้ใช้สามารถแชร์ QR ให้คนอื่นสแกนเพื่อโอนเงินมาได้
     *
     * @return \Illuminate\View\View
     */
    public function qrCode(Request $request)
    {
        $wallet = $this->walletService->getOrCreateWallet(auth()->user());

        // จำนวนเงินที่ต้องการรับ (ถ้ามี)
        // 🔒 (2026-10-29) เดิมเอา ?amount= ดิบไปพิมพ์ใน <script> ด้วย {{ }} (escape แค่ HTML ไม่ใช่ JS)
        //    → ลิงก์ ?amount=alert(document.cookie) รันโค้ดในเบราว์เซอร์เหยื่อได้ (reflected XSS)
        //    ตอนนี้รับเฉพาะตัวเลขบวก ปัด 2 ตำแหน่ง
        $rawAmount = $request->input('amount');
        $requestedAmount = is_numeric($rawAmount) && (float) $rawAmount > 0 ? round((float) $rawAmount, 2) : null;

        // ค่าธรรมเนียมการโอน
        $transferFee = WalletSetting::get('transfer_fee_amount', 0);
        $transferFeeType = WalletSetting::get('transfer_fee_type', 'fixed');
        $minTransferAmount = WalletSetting::get('transfer_min_amount', 1);

        // สร้าง QR Data (JSON format)
        $qrData = [
            'type' => 'tpwallet_transfer',
            'address' => $wallet->wallet_address,
            'amount' => $requestedAmount,
        ];

        return view('user.wallet.qr-code', [
            'wallet' => $wallet,
            'qrData' => json_encode($qrData),
            'requestedAmount' => $requestedAmount,
            'transferFee' => $transferFee,
            'transferFeeType' => $transferFeeType,
            'minTransferAmount' => $minTransferAmount,
            'feePolicy' => $this->transferFeePolicy(),
        ]);
    }

    /**
     * แสดงหน้าสแกน QR Code เพื่อโอนเงิน
     *
     * @return \Illuminate\View\View
     */
    public function qrTransfer()
    {
        $wallet = $this->walletService->getOrCreateWallet(auth()->user());

        // ค่าธรรมเนียมการโอน
        $transferFee = WalletSetting::get('transfer_fee_amount', 0);
        $transferFeeType = WalletSetting::get('transfer_fee_type', 'fixed');
        $minTransferAmount = WalletSetting::get('transfer_min_amount', 1);

        return view('user.wallet.qr-transfer', [
            'wallet' => $wallet,
            'transferFee' => $transferFee,
            'transferFeeType' => $transferFeeType,
            'minTransferAmount' => $minTransferAmount,
            'feePolicy' => $this->transferFeePolicy($wallet),
            'pinWait' => $this->walletService->webPinWaitMessage($wallet),
        ]);
    }

    /**
     * ดำเนินการโอนเงินผ่าน QR Code
     *
     * ระบบป้องกันหลายชั้น:
     * 1. Idempotency Middleware - ป้องกัน double submit
     * 2. Rate Limiting - จำกัดความถี่การโอน
     * 3. Transfer Lock - ป้องกัน concurrent transfers
     * 4. Row-level Locking - ป้องกัน race condition ใน DB
     * 5. Balance Verification - ตรวจยอดเงินภายใน transaction
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function processQrTransfer(Request $request)
    {
        // 🔐 (2026-12-22) โอนเงินต้องมี PIN ทุกกระเป๋า (WalletService::transferWithFee ตรวจซ้ำอีกชั้น)
        $senderWallet = Wallet::personal()->where('user_id', auth()->id())->first();
        if (! $senderWallet?->hasPIN()) {
            return response()->json([
                'success' => false,
                'code' => 'PIN_NOT_SET',
                'message' => WalletService::PIN_NOT_SET_MESSAGE,
            ], 422);
        }

        // PIN แรกที่ตั้งบนเว็บยังโอนไม่ได้ช่วงแรก (transferWithFee ตรวจซ้ำอีกชั้น)
        if ($wait = $this->walletService->webPinWaitMessage($senderWallet)) {
            return response()->json(['success' => false, 'code' => 'PIN_WAITING', 'message' => $wait], 422);
        }

        // 🐛 แก้ 2026-12-18: decimal:0,2 — ไม่รับทศนิยมเกิน 2 ตำแหน่ง (เหมือนหน้าโอนปกติ)
        $request->validate([
            'wallet_address' => 'required|string',
            'amount' => 'required|numeric|min:0.01|decimal:0,2',
            'pin' => 'required|string|size:6',
            'description' => 'nullable|string|max:255',
        ], [
            'wallet_address.required' => 'ไม่พบ Wallet Address ผู้รับ',
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลข',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0',
            'amount.decimal' => 'จำนวนเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
            'pin.required' => 'กรุณาระบุ PIN',
            'pin.size' => 'PIN ต้องมี 6 หลัก',
        ]);

        $user = auth()->user();
        $transactionRef = 'QRT-'.Str::upper(Str::random(12));

        // บันทึก Audit Log เริ่มต้น
        Log::info('QR Transfer Initiated', [
            'ref' => $transactionRef,
            'user_id' => $user->id,
            'to_address' => $request->wallet_address,
            'amount' => $request->amount,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        try {
            // === ระบบป้องกันที่ 1: Transfer Lock ===
            // ป้องกันการโอนพร้อมกันหลายรายการจากบัญชีเดียวกัน
            $lockKey = "qr_transfer_lock:user:{$user->id}";
            $lock = Cache::lock($lockKey, 30); // lock 30 วินาที

            if (! $lock->get()) {
                Log::warning('QR Transfer Lock Failed', [
                    'ref' => $transactionRef,
                    'user_id' => $user->id,
                    'reason' => 'Another transfer in progress',
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'มีการโอนเงินอยู่ระหว่างดำเนินการ กรุณารอสักครู่แล้วลองใหม่',
                ], 409);
            }

            try {
                // 🐛 แก้ 2026-12-18: ตรวจ PIN + นับครั้งที่ผิด "ก่อน" เปิด DB transaction
                //    เดิมตรวจใน transaction ข้างล่าง (ผ่าน transferWithFee) → PIN ผิดแล้ว throw
                //    ตัวนับ failed_attempts ถูก rollback ไปด้วย = เดา PIN ได้ไม่จำกัด กระเป๋าไม่เคยล็อก
                //    กระเป๋าที่ถูกล็อก/ระงับอยู่ถูกปฏิเสธตรงนี้เลย (ไม่นับเป็นกรอก PIN ผิด)
                $pinWallet = Wallet::personal()->where('user_id', $user->id)->first();
                if (! $pinWallet) {
                    throw new Exception('ไม่พบกระเป๋าเงินของคุณ');
                }
                $this->walletService->verifyPinOrCountFailure(
                    $pinWallet,
                    (string) $request->input('pin', ''),
                    'Invalid PIN attempt for QR transfer'
                );

                // === ดำเนินการภายใน Database Transaction ===
                return DB::transaction(function () use ($request, $user, $transactionRef) {
                    // ดึง Wallet ผู้ส่งพร้อม Lock (ป้องกัน race condition)
                    $fromWallet = Wallet::personal()->where('user_id', $user->id)
                        ->lockForUpdate()
                        ->first();

                    if (! $fromWallet) {
                        throw new Exception('ไม่พบกระเป๋าเงินของคุณ');
                    }

                    // ดึง Wallet ผู้รับ
                    $toWallet = Wallet::personal()->where('wallet_address', $request->wallet_address)->first();

                    // ตรวจสอบ Wallet ผู้รับ
                    if (! $toWallet) {
                        throw new Exception('ไม่พบ Wallet ผู้รับ กรุณาตรวจสอบ QR Code');
                    }

                    // ป้องกันโอนให้ตัวเอง
                    if ($fromWallet->id === $toWallet->id) {
                        throw new Exception('ไม่สามารถโอนเงินให้ตัวเองได้');
                    }

                    $amount = (float) $request->amount;

                    // ตรวจสอบยอดขั้นต่ำ
                    $validationErrors = WalletSetting::validateTransferAmount($amount);
                    if (! empty($validationErrors)) {
                        throw new Exception($validationErrors[0]);
                    }

                    // คำนวณค่าธรรมเนียม
                    $fee = $this->calculateQrTransferFee($amount);
                    $totalDeduction = $amount + $fee;

                    // === ระบบป้องกันที่ 2: ตรวจยอดเงินซ้ำภายใน transaction ===
                    // (สำคัญ: ตรวจจาก row ที่ lock แล้วเท่านั้น)
                    if ($fromWallet->balance < $totalDeduction) {
                        Log::warning('QR Transfer Insufficient Balance', [
                            'ref' => $transactionRef,
                            'user_id' => $user->id,
                            'balance' => $fromWallet->balance,
                            'required' => $totalDeduction,
                        ]);

                        throw new Exception('ยอดเงินไม่เพียงพอ ต้องการ ฿'.number_format($totalDeduction, 2).' (รวมค่าธรรมเนียม ฿'.number_format($fee, 2).')');
                    }

                    // ดำเนินการโอนเงินผ่าน WalletService (รวมค่าธรรมเนียม)
                    $description = ($request->description ?? 'QR Transfer')." [Ref: {$transactionRef}]";
                    $result = $this->walletService->transferWithFee(
                        $fromWallet,
                        $toWallet,
                        $amount,
                        (string) $request->input('pin', ''),
                        $description,
                        true // PIN ตรวจแล้วก่อนเปิด transaction (ดูด้านบน)
                    );

                    // บันทึก Audit Log สำเร็จ
                    Log::info('QR Transfer Success', [
                        'ref' => $transactionRef,
                        'user_id' => $user->id,
                        'from_wallet' => $fromWallet->wallet_address,
                        'to_wallet' => $toWallet->wallet_address,
                        'to_user_id' => $toWallet->user_id,
                        'amount' => $amount,
                        'fee' => $result['fee'] ?? $fee,
                        'transaction_id' => $result['out_transaction']->id ?? null,
                        'balance_before' => $result['out_transaction']->balance_before ?? null,
                        'balance_after' => $result['out_transaction']->balance_after ?? null,
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => 'โอนเงินสำเร็จ!',
                        'data' => [
                            'reference' => $transactionRef,
                            'amount' => $amount,
                            'fee' => $result['fee'] ?? $fee,
                            'total' => $result['total_amount'] ?? $totalDeduction,
                            'to_name' => $toWallet->user->name ?? 'ไม่ระบุชื่อ',
                            'to_address' => $toWallet->wallet_address,
                            'transaction_id' => $result['out_transaction']->id ?? null,
                        ],
                    ]);
                });
            } finally {
                $lock->release();
            }
        } catch (Exception $e) {
            // บันทึก Audit Log ล้มเหลว
            Log::error('QR Transfer Failed', [
                'ref' => $transactionRef,
                'user_id' => $user->id,
                'to_address' => $request->wallet_address,
                'amount' => $request->amount,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $this->transferErrorText($e->getMessage()),
            ], 400);
        }
    }

    /**
     * API: ดึงข้อมูล Wallet จาก QR Code
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getWalletFromQr(Request $request)
    {
        $request->validate([
            'wallet_address' => 'required|string',
        ]);

        try {
            $wallet = Wallet::personal()->where('wallet_address', $request->wallet_address)->first();

            if (! $wallet) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบ Wallet Address นี้ในระบบ',
                ], 404);
            }

            // ไม่ให้โอนให้ตัวเอง
            $myWallet = $this->walletService->getOrCreateWallet(auth()->user());
            if ($wallet->id === $myWallet->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่สามารถโอนเงินให้ตัวเองได้',
                ], 400);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'wallet_address' => $wallet->wallet_address,
                    'user_name' => $wallet->user->name ?? 'ไม่ระบุชื่อ',
                    'user_avatar' => $wallet->user->avatar ?? null,
                ],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $this->userErrorText($e),
            ], 500);
        }
    }

    /**
     * API: คำนวณค่าธรรมเนียมการโอน QR
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculateQrFee(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.01',
        ]);

        $amount = (float) $request->amount;
        $fee = $this->calculateQrTransferFee($amount);

        $myWallet = $this->walletService->getOrCreateWallet(auth()->user());
        $totalDeduction = $amount + $fee;
        $hasEnoughBalance = $myWallet->balance >= $totalDeduction;

        return response()->json([
            'success' => true,
            'data' => [
                'amount' => $amount,
                'fee' => $fee,
                'total' => $totalDeduction,
                'balance' => $myWallet->balance,
                'has_enough_balance' => $hasEnoughBalance,
            ],
        ]);
    }

    /**
     * แสดงหน้าหนี้ค้างชำระของ User
     */
    public function debts(Request $request)
    {
        $user = auth()->user();
        $debtSummary = app(DebtCollectionService::class)->getUserDebtSummary($user->id);

        // ดึงรายการหนี้ พร้อม filter
        $query = WalletDebt::forUser($user->id);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $debts = $query->latest()->paginate(15);

        return view('user.wallet.debts', compact('debtSummary', 'debts'));
    }

    /**
     * คำนวณค่าธรรมเนียมการโอน QR
     *
     * @param  float  $amount  จำนวนเงินที่โอน
     * @return float ค่าธรรมเนียม
     */
    private function calculateQrTransferFee(float $amount): float
    {
        // สูตรเดียวกับที่ WalletService::transferWithFee หักจริง — ห้ามแยกสูตรอีก
        return WalletSetting::calculateTransferFee($amount);
    }

    /**
     * นโยบายค่าธรรมเนียม/ยอดขั้นต่ำการโอน — ส่งให้หน้าเว็บคำนวณยอดหักรวมก่อนกดยืนยัน
     */
    private function transferFeePolicy(?Wallet $wallet = null): array
    {
        // ชุดเดียวกับที่ส่งให้แอป (WalletService)
        return $this->walletService->transferFeePolicy($wallet);
    }

    /**
     * เกตเวย์ที่ใช้เติมเงินได้ตอนนี้ (หน้าเลือกช่องทาง + ตรวจค่าที่ส่งมาใช้ชุดเดียวกัน)
     */
    private function topupGateways()
    {
        // แหล่งเดียวกับที่ API เติมเงินของแอปใช้ตรวจ (PaymentGateway::topupMethodCodes)
        // + สวิตช์ของกระเป๋า (พร้อมเพย์/โอนธนาคาร) ผ่าน CompanyBankAccount
        $company = app(CompanyBankAccount::class);

        return PaymentGateway::topupGateways()
            ->filter(fn ($gateway) => $company->topupMethodEnabled((string) $gateway->code))
            ->values();
    }

    /**
     * รหัสช่องทางที่ยอมให้เติมเงินผ่านหน้าเว็บ (เกตเวย์ที่เปิด ∩ สวิตช์กระเป๋า) — ชุดเดียวกับ API มือถือ
     *
     * @return array<int, string>
     */
    private function allowedTopupCodes(): array
    {
        return app(CompanyBankAccount::class)->filterTopupMethods(PaymentGateway::topupMethodCodes());
    }

    /**
     * ข้อความ error ที่โชว์ลูกค้าได้ — error ฐานข้อมูลซ่อนรายละเอียดไว้ (เก็บลง log แทน)
     *
     * 🔒 (2026-10-29) เดิมต่อ $e->getMessage() ตรงๆ → SQL error โชว์ชื่อตาราง/คอลัมน์/คำสั่ง SQL ให้ลูกค้าเห็น
     */
    private function userErrorText(\Throwable $e): string
    {
        if ($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException) {
            Log::error('Wallet error: '.$e->getMessage(), ['user_id' => auth()->id()]);

            return 'เกิดข้อผิดพลาดของระบบ กรุณาลองใหม่อีกครั้ง';
        }

        return 'เกิดข้อผิดพลาด: '.$this->transferErrorText($e->getMessage());
    }

    /**
     * แปลงข้อความ error ภาษาอังกฤษจาก WalletService เป็นภาษาไทยก่อนโชว์ลูกค้า
     */
    private function transferErrorText(string $message): string
    {
        return match ($message) {
            'Insufficient balance' => 'ยอดเงินไม่เพียงพอ',
            'Invalid PIN' => 'PIN ไม่ถูกต้อง',
            'One or both wallets are not active', 'Wallet is not active' => 'กระเป๋าเงินต้นทางหรือปลายทางถูกระงับ ทำรายการไม่ได้',
            'Cannot transfer to the same wallet' => 'ไม่สามารถโอนเงินให้ตัวเองได้',
            'Amount must be greater than 0' => 'จำนวนเงินต้องมากกว่า 0',
            default => $message,
        };
    }
}
