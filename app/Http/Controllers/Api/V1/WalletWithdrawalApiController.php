<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\PayoutAccountNotVerifiedException;
use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Models\WithdrawalRequest;
use App\Services\DebtCollectionService;
use App\Services\NotificationService;
use App\Services\PayoutAccountVerificationService;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\Security\AccountSecurityNotice;
use App\Services\Security\OwnerConfirmationService;
use App\Services\Wallet\WithdrawalTaxService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use App\Support\ThaiBankCodes;
use App\Support\Wallet\PayoutRound;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * ถอนเงิน + บัญชีรับเงิน + PIN กระเป๋าเงิน สำหรับแอป (audit CC-06)
 *
 * ใช้ WithdrawalService ตัวเดียวกับเว็บ (KYC, ขั้นต่ำ/สูงสุด, ค่าธรรมเนียม, หักเงินพร้อม lock, แอดมินอนุมัติ)
 * ความปลอดภัยฝั่งแอป:
 *  - ถอนเงิน / เพิ่ม-ลบบัญชีรับเงิน ต้องยืนยันด้วย PIN กระเป๋าเงินทุกครั้ง (ยังไม่ตั้ง PIN = ต้องตั้งก่อน)
 *  - PIN ผิด 5 ครั้ง กระเป๋าถูกล็อก 30 นาที (Wallet::incrementFailedAttempts)
 *  - กันกดซ้ำด้วย lock ต่อผู้ใช้ + throttle ที่ route
 */
class WalletWithdrawalApiController extends Controller
{
    private const MAX_PAYMENT_METHODS = 5;

    public function __construct(
        protected WalletService $wallets,
        protected WithdrawalService $withdrawals,
        protected WithdrawalTaxService $taxes
    ) {}

    /**
     * GET /api/v1/wallet/withdraw/info — ข้อมูลก่อนถอน (ยอด, เงื่อนไข, บัญชีรับเงิน, สถานะ PIN/KYC)
     */
    public function info(Request $request): JsonResponse
    {
        $user = $request->user();
        $wallet = $this->wallets->walletOfType($user, $this->walletType($request));

        return $this->ok('ดึงข้อมูลการถอนเงินสำเร็จ', [
            // 🏪 (2026-12-25) ถอนจากกระเป๋าไหน (?wallet=personal|market|shop|rider) + ยอดของกระเป๋าร้าน (null = ยังไม่มีกระเป๋าร้าน)
            'wallet' => $wallet->type,
            'wallet_label' => $wallet->type_label,
            'shop_balance' => ($shop = $user->shopWallet()->first()) ? $shop->availableAmount() : null,
            'rider_balance' => ($rider = $user->riderWallet()->first()) ? $rider->availableAmount() : null,
            'wallets' => $this->wallets->ownWalletCards($user),
            // 📅 (2026-12-25) รอบโอนของกระเป๋าใบนี้
            'payout_schedule' => PayoutRound::text($wallet->type),
            'payout_cutoff' => PayoutRound::CUTOFF_TEXT,
            'next_payout_date' => PayoutRound::next($wallet->type)->toDateString(),
            'next_payout_date_text' => PayoutRound::dateText(PayoutRound::next($wallet->type)),
            'balance' => round((float) $wallet->balance, 2),
            'currency' => $wallet->currency ?? 'THB',
            'has_pin' => $wallet->hasPIN(),
            'wallet_locked' => ! $wallet->isActive(),
            // 🔒 (2026-12-23) สาเหตุที่ล็อก: pin_locked (ปลดเองตาม locked_until) | suspended (ต้องติดต่อทีมงาน) | null
            'lock_reason' => $wallet->lockReason(),
            'lock_message' => $wallet->lockMessage(),
            'locked_until' => $wallet->lockReason() === 'pin_locked' ? $wallet->locked_until?->toIso8601String() : null,
            // 🧾 (2026-12-23) ยอดค้างชำระที่ทำให้ยังถอนไม่ได้ (0 = ถอนได้) — แอปแสดงก่อนกรอกยอด
            'blocking_debt_amount' => DebtCollectionService::blockingDebtTotal((int) $user->id),
            'blocking_debt_message' => DebtCollectionService::withdrawalBlockedMessage((int) $user->id),
            'kyc_verified' => $user->isKycVerified(),
            // 📧 (2026-12-18) ต้องมีอีเมลจริงก่อนถอน — false = แอปพาไปหน้าแก้อีเมล
            'email_ready' => WithdrawalService::hasRequiredEmail($user),
            // 🏦 (2026-12-21) true = ถอนได้เฉพาะบัญชีที่ verification_status = verified (แอปปิดปุ่มบัญชีอื่น)
            'require_verified_bank' => PayoutAccountVerificationService::requiredForWithdrawal(),
            'limits' => [
                'min_amount' => (float) WalletSetting::get('withdrawal_min_amount', 0),
                'max_amount' => (float) WalletSetting::get('withdrawal_max_amount', 999999999),
            ],
            // กระเป๋าร้านค้า/ไรเดอร์ไม่มีค่าธรรมเนียม · ส่วนตัว: ยอดรวมในรอบต่ำกว่า free_below = ฟรี
            'fee' => $wallet->isPersonal() ? [
                'type' => (string) WalletSetting::get('withdrawal_fee_type', 'percentage'),
                'amount' => (float) WalletSetting::get('withdrawal_fee_amount', 0),
                'min' => (float) WalletSetting::get('withdrawal_fee_min', 0),
                'max' => (float) WalletSetting::get('withdrawal_fee_max', 999999),
                'free_below' => (float) WalletSetting::get('withdrawal_fee_free_below', 0),
                'text' => $this->withdrawals->feeText($wallet->type),
            ] : ['type' => 'fixed', 'amount' => 0.0, 'min' => 0.0, 'max' => 0.0, 'free_below' => 0.0, 'text' => $this->withdrawals->feeText($wallet->type)],
            // 🧾 (2026-12-23) กติกาภาษีตามที่มาของเงิน — is_yours = มีเงินจากที่มานี้อยู่ในกระเป๋า (ขึ้นก่อน) · [] = ปิดการหักภาษี
            'tax_policy' => $this->taxes->policy($user, $wallet),
            'tax_mixed_note' => $this->taxes->mixedNote(),
            'pending_withdrawal_amount' => $wallet->pendingWithdrawalAmount(),
            // เฉพาะบัญชีที่ตั้งไว้ให้กระเป๋าใบนี้
            'payment_methods' => $this->paymentMethodsFor($user, $wallet->type),
            // ธนาคารที่เลือกได้ตอนเพิ่มบัญชี (ชุดเดียวกับเว็บ)
            'banks' => collect(ThaiBankCodes::PAYOUT_BANKS)->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values()->all(),
        ]);
    }

    /**
     * GET /api/v1/wallet/withdraw/preview?amount= — คำนวณค่าธรรมเนียม/ภาษีก่อนยืนยัน
     */
    public function preview(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1|max:99999999',
        ], [
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลข',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        // 🧾 ภาษีแยกตามที่มาของเงิน — สูตรเดียวกับตอนสร้างคำขอจริง
        $amounts = $this->withdrawals->amounts($request->user(), (float) $request->input('amount'), $this->walletType($request));
        $amount = $amounts['amount'];

        // บอกเหตุผลที่ถอนไม่ได้ให้ครบตั้งแต่ตอนกรอกยอด — ไม่ต้องใส่ PIN ก่อนแล้วค่อยรู้
        $errors = array_values(WalletSetting::validateWithdrawalAmount($amount));
        $balance = $this->wallets->walletOfType($request->user(), $this->walletType($request))->availableAmount();
        if ($amount > $balance) {
            $errors[] = 'ยอดเงินในกระเป๋าไม่เพียงพอ (มี '.number_format($balance, 2).' บาท)';
        }
        if ($errors === [] && $amounts['net_amount'] <= 0) {
            $errors[] = WithdrawalService::AMOUNT_TOO_SMALL_MESSAGE;
        }

        return $this->ok('คำนวณยอดถอนสำเร็จ', $amounts + ['errors' => $errors]);
    }

    /**
     * POST /api/v1/wallet/withdraw — ส่งคำขอถอนเงิน
     *
     * body: amount (บาท), pin (6 หลัก), payment_method_id (แนะนำ) หรือ payment_method (bank|bank_transfer|promptpay), note?
     *       expected_net_amount? (net_amount จาก preview ที่ลูกค้าเห็น — ไม่ตรงกับยอดที่คิดตอนนี้ = ตอบ AMOUNTS_CHANGED พร้อมยอดใหม่ · ไม่ส่ง = ไม่ตรวจ)
     */
    public function withdraw(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1|max:99999999',
            'pin' => 'required|string|max:20',
            'payment_method_id' => 'nullable|integer',
            'payment_method' => 'nullable|string|in:bank,bank_transfer,promptpay',
            'note' => 'nullable|string|max:500',
            'expected_net_amount' => 'nullable|numeric',
        ], [
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลข',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0',
            'pin.required' => 'กรุณากรอก PIN กระเป๋าเงิน',
            'payment_method.in' => 'ช่องทางรับเงินไม่ถูกต้อง',
            'expected_net_amount.numeric' => 'ยอดที่จะได้รับไม่ถูกต้อง กรุณาดูยอดใหม่อีกครั้ง',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        /** @var User $user */
        $user = $request->user();
        $amount = round((float) $request->input('amount'), 2);

        if (! WithdrawalService::hasRequiredEmail($user)) {
            return $this->error(WithdrawalService::EMAIL_REQUIRED_MESSAGE, 'EMAIL_REQUIRED', 403);
        }

        // ข้อ 13 (2026-12-19): แอดมินต้องผ่าน KYC ก่อนถอนเหมือนสมาชิก
        if (! $user->isKycVerified()) {
            return $this->error('กรุณายืนยันตัวตน (KYC) ก่อนถอนเงิน', 'KYC_REQUIRED', 403);
        }

        // 🧾 (2026-12-23) มียอดค้างชำระ → บอกเหตุผลก่อนตรวจ PIN (WithdrawalService ตรวจซ้ำอีกชั้น)
        if ($debtMessage = DebtCollectionService::withdrawalBlockedMessage((int) $user->id)) {
            return $this->debtError($debtMessage, (int) $user->id);
        }

        $walletType = $this->walletType($request);
        $wallet = $this->wallets->walletOfType($user, $walletType);

        if ($blocked = $this->walletGuard($wallet)) {
            return $blocked;
        }

        $method = $this->resolvePaymentMethod($user, $request->input('payment_method_id'), $request->input('payment_method'), $wallet->type);
        if (! $method) {
            return $this->error('ยังไม่มีบัญชีรับเงินสำหรับ'.$wallet->type_label.' กรุณาเพิ่มบัญชีรับเงินก่อนถอนเงิน', 'PAYMENT_METHOD_REQUIRED', 422);
        }

        // 👛 (2026-12-25) บัญชีนี้ตั้งไว้ให้กระเป๋าใบอื่น
        if (! $method->allowsWallet($wallet->type)) {
            return $this->error('บัญชีนี้ไม่ได้ตั้งไว้รับเงินจาก'.$wallet->type_label.' กรุณาเลือกบัญชีอื่น', 'PAYMENT_METHOD_NOT_FOR_WALLET', 422);
        }

        // 🏦 (2026-12-21) บัญชียังไม่ผ่านการยืนยัน → บอกสถานะก่อนตรวจ PIN (ไม่กินจำนวนครั้ง PIN)
        //    WithdrawalService ตรวจซ้ำอีกชั้นใต้ lock
        if (PayoutAccountVerificationService::requiredForWithdrawal() && ! $method->is_verified) {
            return $this->bankNotVerifiedError(new PayoutAccountNotVerifiedException(
                PayoutAccountVerificationService::blockedMessage($method),
                $method->verification_state,
                (int) $method->id,
                $method->rejection_reason
            ));
        }

        $rangeErrors = WalletSetting::validateWithdrawalAmount($amount);
        if (! empty($rangeErrors)) {
            return $this->error(implode(', ', $rangeErrors), 'AMOUNT_OUT_OF_RANGE', 422);
        }

        if ($this->withdrawals->amounts($user, $amount, $walletType)['net_amount'] <= 0) {
            return $this->error(WithdrawalService::AMOUNT_TOO_SMALL_MESSAGE, 'AMOUNT_OUT_OF_RANGE', 422);
        }

        if ((float) $wallet->balance < $amount) {
            return $this->error('ยอดเงินในกระเป๋าไม่เพียงพอ', 'INSUFFICIENT_BALANCE', 422, [
                'balance' => round((float) $wallet->balance, 2),
                'requested' => $amount,
            ]);
        }

        if ($pinError = $this->checkPin($wallet, (string) $request->input('pin'))) {
            return $pinError;
        }

        $lock = Cache::lock('api-wallet-withdraw:'.$user->id, 15);
        if (! $lock->get()) {
            return $this->error('กำลังส่งคำขอถอนเงินก่อนหน้า กรุณารอสักครู่', 'REQUEST_IN_PROGRESS', 409);
        }

        try {
            $withdrawal = $this->withdrawals->createWithdrawalRequest(
                $user,
                $amount,
                (int) $method->id,
                $request->input('note'),
                (string) $request->input('pin'),
                $request->filled('expected_net_amount') ? (float) $request->input('expected_net_amount') : null,
                $walletType
            );

            $withdrawal->update([
                'metadata' => array_merge($withdrawal->metadata ?? [], ['source' => 'mobile_app']),
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);

            return $this->ok('ส่งคำขอถอนเงินสำเร็จ รอบโอน'.$withdrawal->payout_date_text, $this->serializeWithdrawal($withdrawal->fresh(['paymentMethod'])), 201);
        } catch (\Throwable $e) {
            return $this->mapWithdrawError($e, $user, $amount, $walletType);
        } finally {
            $lock->release();
        }
    }

    /**
     * POST /api/v1/wallet/move — ไม่เปิดในแอป (ย้ายบนเว็บที่ user.wallet.index)
     *
     * ปุ่มของแอปรุ่นเก่าไม่ได้แสดงค่าธรรมเนียม จึงไม่หักเงินจากคำขอนี้ ตอบทางไปแทน
     */
    public function move(): JsonResponse
    {
        return $this->error('ย้ายเงินเข้ากระเป๋าส่วนตัวได้ที่หน้ากระเป๋าเงินบนเว็บไซต์ ซึ่งแสดงค่าธรรมเนียมก่อนยืนยัน', 'MOVE_CLOSED', 422);
    }

    /** กระเป๋าที่คำขอนี้ใช้ (ไม่ส่งมา = กระเป๋าส่วนตัว ตามแอปรุ่นเดิม) */
    private function walletType(Request $request): string
    {
        return Wallet::normalizeType($request->input('wallet'));
    }

    /**
     * GET /api/v1/wallet/withdrawals — ประวัติคำขอถอนเงิน (แบ่งหน้า 20)
     */
    public function history(Request $request): JsonResponse
    {
        $page = WithdrawalRequest::where('user_id', $request->user()->id)
            ->with(['paymentMethod', 'wallet'])
            ->latest('id')
            ->paginate(20);

        return $this->ok('ดึงประวัติการถอนเงินสำเร็จ', [
            'items' => collect($page->items())->map(fn (WithdrawalRequest $w) => $this->serializeWithdrawal($w))->values(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * POST /api/v1/wallet/withdrawals/{id}/cancel — ยกเลิกคำขอที่ยังรอตรวจ (เงินคืนเข้ากระเป๋า)
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $withdrawal = WithdrawalRequest::where('user_id', $request->user()->id)->find($id);
        if (! $withdrawal) {
            return $this->error('ไม่พบคำขอถอนเงินนี้', 'NOT_FOUND', 404);
        }

        if (! $withdrawal->isPending()) {
            return $this->error('ยกเลิกได้เฉพาะคำขอที่ยังรอตรวจสอบ', 'NOT_CANCELLABLE', 409);
        }

        try {
            $this->withdrawals->cancelWithdrawal($withdrawal, $request->user());
        } catch (\Throwable $e) {
            Log::warning('API cancel withdrawal failed', ['withdrawal_id' => $id, 'error' => $e->getMessage()]);

            return $this->error('ยกเลิกคำขอถอนเงินไม่ได้ คำขออาจถูกดำเนินการไปแล้ว', 'NOT_CANCELLABLE', 409);
        }

        return $this->ok('ยกเลิกคำขอถอนเงินแล้ว เงินคืนเข้ากระเป๋าเรียบร้อย', $this->serializeWithdrawal($withdrawal->fresh(['paymentMethod'])));
    }

    /**
     * GET /api/v1/wallet/bank-accounts — บัญชีรับเงินของฉัน
     */
    public function bankAccounts(Request $request): JsonResponse
    {
        return $this->ok('ดึงบัญชีรับเงินสำเร็จ', [
            'items' => $this->paymentMethodsFor($request->user()),
            'max_accounts' => self::MAX_PAYMENT_METHODS,
        ]);
    }

    /**
     * POST /api/v1/wallet/bank-accounts — เพิ่มบัญชีรับเงิน (ต้องยืนยัน PIN)
     *
     * body: type (bank_transfer|promptpay), account_name, account_number, bank_name (บังคับเมื่อ bank_transfer), bank_code?, name?, is_default?, pin
     *       verification_proof? (multipart รูปหน้าสมุดบัญชี/ภาพหน้าจอแอปธนาคาร — ไม่บังคับเพื่อให้แอปรุ่นเก่ายังเพิ่มบัญชีได้
     *       แต่บัญชีจะถอนไม่ได้จนกว่าจะส่งรูป (POST /bank-accounts/{id}/proof หรือหน้าเว็บ) และแอดมินยืนยัน)
     */
    public function storeBankAccount(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:bank_transfer,promptpay',
            'account_name' => 'required|string|max:255',
            'account_number' => ['required', 'string', 'max:30', 'regex:/^[0-9\-\s]{9,30}$/'],
            'bank_name' => 'required_if:type,bank_transfer|nullable|string|max:255',
            'bank_code' => 'nullable|string|max:20',
            'name' => 'nullable|string|max:255',
            'is_default' => 'nullable|boolean',
            'pin' => 'required|string|max:20',
            'wallet_types' => 'nullable|array',
            'wallet_types.*' => 'in:'.implode(',', Wallet::TYPES),
            'verification_proof' => array_merge(['nullable'], PayoutAccountVerificationService::PROOF_RULES),
        ], array_merge(PayoutAccountVerificationService::proofMessages(), [
            'type.required' => 'กรุณาเลือกประเภทบัญชี',
            'type.in' => 'ประเภทบัญชีไม่ถูกต้อง',
            'account_name.required' => 'กรุณากรอกชื่อบัญชี',
            'account_number.required' => 'กรุณากรอกเลขบัญชีหรือเบอร์พร้อมเพย์',
            'account_number.regex' => 'เลขบัญชีหรือเบอร์พร้อมเพย์ไม่ถูกต้อง',
            'bank_name.required_if' => 'กรุณาเลือกธนาคาร',
            'pin.required' => 'กรุณากรอก PIN กระเป๋าเงิน',
        ]));
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        /** @var User $user */
        $user = $request->user();
        $wallet = $this->wallets->getOrCreateWallet($user);

        if ($blocked = $this->walletGuard($wallet)) {
            return $blocked;
        }
        if ($pinError = $this->checkPin($wallet, (string) $request->input('pin'))) {
            return $pinError;
        }

        if (PaymentMethod::where('user_id', $user->id)->where('is_active', true)->count() >= self::MAX_PAYMENT_METHODS) {
            return $this->error('เพิ่มบัญชีรับเงินได้สูงสุด '.self::MAX_PAYMENT_METHODS.' บัญชี กรุณาลบบัญชีเดิมก่อน', 'LIMIT_REACHED', 422);
        }

        $number = preg_replace('/[\s\-]/', '', (string) $request->input('account_number'));
        $type = (string) $request->input('type');

        $duplicate = PaymentMethod::where('user_id', $user->id)
            ->where('type', $type)
            ->where('account_number', $number)
            ->where('is_active', true)
            ->exists();
        if ($duplicate) {
            return $this->error('บัญชีนี้ถูกเพิ่มไว้แล้ว', 'DUPLICATE_ACCOUNT', 409);
        }

        $isFirst = ! PaymentMethod::where('user_id', $user->id)->where('is_active', true)->exists();
        $bankName = $type === 'promptpay' ? 'พร้อมเพย์' : trim((string) $request->input('bank_name'));

        // ไม่รับ is_verified จาก client — แอดมินเป็นผู้ยืนยันบัญชี (PayoutAccountVerificationService)
        $method = new PaymentMethod;
        $method->forceFill([
            'user_id' => $user->id,
            'type' => $type,
            'name' => trim((string) ($request->input('name') ?: ($bankName.' '.substr($number, -4)))),
            'account_name' => trim((string) $request->input('account_name')),
            'account_number' => $number,
            'bank_name' => $bankName,
            'bank_code' => $request->input('bank_code'),
            'is_active' => true,
            // ไม่ส่งมา (แอปรุ่นเดิม) = ใช้บัญชีเดียวกันทุกกระเป๋า
            'wallet_types' => PaymentMethod::walletTypesFrom(false, $request->input('wallet_types')),
            'is_default' => $isFirst || (bool) $request->boolean('is_default'),
            'is_verified' => false,
            'verification_status' => PaymentMethod::STATUS_PENDING,
        ])->save();

        $this->notifySecurityChange($user, 'เพิ่มบัญชีรับเงินใหม่', 'มีการเพิ่มบัญชีรับเงิน '.$method->bank_name.' ลงท้าย '.substr($number, -4).' ถ้าไม่ใช่คุณ กรุณาติดต่อทีมงานทันที');

        $message = 'เพิ่มบัญชีรับเงินสำเร็จ — กรุณาส่งรูปหน้าสมุดบัญชีเพื่อให้แอดมินยืนยันก่อนถอนเงิน';
        if ($request->hasFile('verification_proof')) {
            try {
                app(PayoutAccountVerificationService::class)->storeProof($method, $request->file('verification_proof'));
                $message = 'เพิ่มบัญชีรับเงินสำเร็จ — รอแอดมินตรวจสอบหน้าสมุดบัญชีก่อนจึงจะถอนเงินเข้าบัญชีนี้ได้';
            } catch (\Throwable $e) {
                // บัญชีถูกสร้างแล้ว — รูปส่งใหม่ได้ที่ POST /bank-accounts/{id}/proof
                Log::warning('API bank account proof upload failed', ['payment_method_id' => $method->id, 'error' => $e->getMessage()]);
                $message = 'เพิ่มบัญชีรับเงินสำเร็จ แต่อัปโหลดรูปหน้าสมุดบัญชีไม่สำเร็จ กรุณาส่งรูปอีกครั้ง';
            }
        }

        return $this->ok($message, $this->serializePaymentMethod($method->fresh()), 201);
    }

    /**
     * POST /api/v1/wallet/bank-accounts/{id}/proof — ส่งรูปหน้าสมุดบัญชี/ภาพหน้าจอแอปธนาคาร ให้แอดมินยืนยัน
     *
     * body (multipart): verification_proof — ใช้กับบัญชีเดิมที่ยังไม่มีรูป หรือบัญชีที่ไม่ผ่านแล้วส่งรูปใหม่
     * ไม่ต้องใช้ PIN: ไม่ได้เปลี่ยนปลายทางเงิน (บัญชีที่ส่งรูปใหม่ต้องรอแอดมินตรวจอีกครั้งเสมอ)
     */
    public function uploadBankAccountProof(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'verification_proof' => array_merge(['required'], PayoutAccountVerificationService::PROOF_RULES),
        ], PayoutAccountVerificationService::proofMessages());
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $method = PaymentMethod::where('user_id', $request->user()->id)->where('is_active', true)->find($id);
        if (! $method) {
            return $this->error('ไม่พบบัญชีรับเงินนี้', 'NOT_FOUND', 404);
        }
        if ($method->is_verified) {
            return $this->error('บัญชีนี้ยืนยันแล้ว ไม่ต้องส่งรูปใหม่', 'ALREADY_VERIFIED', 409);
        }

        try {
            app(PayoutAccountVerificationService::class)->storeProof($method, $request->file('verification_proof'));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->error($e->getMessage(), 'IMAGE_TOO_LARGE', 422);
        } catch (\Throwable $e) {
            Log::warning('API bank account proof upload failed', ['payment_method_id' => $id, 'error' => $e->getMessage()]);

            return $this->error('อัปโหลดรูปหน้าสมุดบัญชีไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 'UPLOAD_FAILED', 422);
        }

        return $this->ok('ส่งรูปหน้าสมุดบัญชีแล้ว รอแอดมินตรวจสอบ', $this->serializePaymentMethod($method->fresh()));
    }

    /**
     * DELETE /api/v1/wallet/bank-accounts/{id} (หรือ POST .../{id}/delete) — ลบบัญชีรับเงิน (ต้องยืนยัน PIN)
     */
    public function destroyBankAccount(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), ['pin' => 'required|string|max:20'], ['pin.required' => 'กรุณากรอก PIN กระเป๋าเงิน']);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $user = $request->user();
        $method = PaymentMethod::where('user_id', $user->id)->find($id);
        if (! $method) {
            return $this->error('ไม่พบบัญชีรับเงินนี้', 'NOT_FOUND', 404);
        }

        $wallet = $this->wallets->getOrCreateWallet($user);
        if ($blocked = $this->walletGuard($wallet)) {
            return $blocked;
        }
        if ($pinError = $this->checkPin($wallet, (string) $request->input('pin'))) {
            return $pinError;
        }

        if (! $this->withdrawals->deletePayoutAccount($method)) {
            return $this->error(WithdrawalService::PAYOUT_ACCOUNT_IN_USE_MESSAGE, 'IN_USE', 409);
        }

        $this->notifySecurityChange($user, 'ลบบัญชีรับเงิน', 'มีการลบบัญชีรับเงินลงท้าย '.substr((string) $method->account_number, -4).' ถ้าไม่ใช่คุณ กรุณาติดต่อทีมงานทันที');

        return $this->ok('ลบบัญชีรับเงินแล้ว', ['id' => (int) $id]);
    }

    /**
     * POST /api/v1/wallet/bank-accounts/{id}/default — ตั้งเป็นบัญชีหลัก
     */
    public function setDefaultBankAccount(Request $request, int $id): JsonResponse
    {
        $method = PaymentMethod::where('user_id', $request->user()->id)->where('is_active', true)->find($id);
        if (! $method) {
            return $this->error('ไม่พบบัญชีรับเงินนี้', 'NOT_FOUND', 404);
        }

        // PaymentMethod::saving ล้าง default ของบัญชีอื่นให้เอง
        $method->update(['is_default' => true]);

        return $this->ok('ตั้งเป็นบัญชีหลักแล้ว', $this->serializePaymentMethod($method->fresh()));
    }

    /**
     * POST /api/v1/wallet/bank-accounts/{id}/wallets — เลือกว่าบัญชีนี้รับเงินจากกระเป๋าไหน (ต้องยืนยัน PIN)
     *
     * body: wallet_types[] (personal|shop|rider) — ว่างหรือครบทุกใบ = ใช้บัญชีเดียวกันทั้งหมด, pin
     */
    public function updateBankAccountWallets(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'wallet_types' => 'nullable|array',
            'wallet_types.*' => 'in:'.implode(',', Wallet::TYPES),
            'pin' => 'required|string|max:20',
        ], [
            'wallet_types.*' => 'กระเป๋าที่เลือกไม่ถูกต้อง',
            'pin.required' => 'กรุณากรอก PIN กระเป๋าเงิน',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $user = $request->user();
        $method = PaymentMethod::where('user_id', $user->id)->where('is_active', true)->find($id);
        if (! $method) {
            return $this->error('ไม่พบบัญชีรับเงินนี้', 'NOT_FOUND', 404);
        }

        $wallet = $this->wallets->getOrCreateWallet($user);
        if ($error = $this->walletGuard($wallet) ?? $this->checkPin($wallet, (string) $request->input('pin'))) {
            return $error;
        }

        $method->update(['wallet_types' => PaymentMethod::walletTypesFrom(false, $request->input('wallet_types'))]);

        return $this->ok('บันทึกแล้ว บัญชีนี้รับเงินจาก: '.$method->wallet_types_label, $this->serializePaymentMethod($method->fresh()));
    }

    /**
     * POST /api/v1/wallet/pin — ตั้ง/เปลี่ยน PIN กระเป๋าเงิน (6 หลัก)
     *
     * body: pin, pin_confirmation, current_pin (บังคับเมื่อเคยตั้ง PIN แล้ว)
     */
    public function setPin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'pin' => ['required', 'string', 'regex:/^\d{6}$/', 'confirmed'],
            'current_pin' => 'nullable|string|max:20',
        ], [
            'pin.required' => 'กรุณากรอก PIN ใหม่',
            'pin.regex' => 'PIN ต้องเป็นตัวเลข 6 หลัก',
            'pin.confirmed' => 'PIN ยืนยันไม่ตรงกัน',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $pin = (string) $request->input('pin');
        if (preg_match('/^(\d)\1{5}$/', $pin) || in_array($pin, ['123456', '654321', '012345', '543210'], true)) {
            return $this->error('PIN ง่ายเกินไป กรุณาตั้ง PIN ที่คาดเดายากกว่านี้', 'PIN_TOO_WEAK', 422);
        }

        $user = $request->user();
        $wallet = $this->wallets->getOrCreateWallet($user);

        if ($blocked = $this->walletGuard($wallet, false)) {
            return $blocked;
        }

        $hadPin = $wallet->hasPIN();
        if ($hadPin) {
            if (! $request->filled('current_pin')) {
                return $this->error('กรุณากรอก PIN เดิม', 'CURRENT_PIN_REQUIRED', 422);
            }
            if ($pinError = $this->checkPin($wallet, (string) $request->input('current_pin'))) {
                return $pinError;
            }
        }

        // 🔒 แอปที่ยังไม่พิสูจน์ตัวเจ้าของ ตั้ง PIN แรก หรือเปลี่ยนระหว่างช่วงรอ = ต้องรอเหมือนตั้งบนเว็บ
        $webPin = app(PosCurrentStaffService::class);
        $mustWait = OwnerConfirmationService::tokenUnproven($user) && (! $hadPin || $webPin->webPinUsableAt($wallet));

        $wallet->setPIN($pin);
        $wallet->resetFailedAttempts();

        if ($mustWait) {
            $webPin->rememberWebPin($wallet, $hadPin ? 'เปลี่ยน PIN ในแอประหว่างช่วงรอ' : 'ตั้ง PIN ครั้งแรกในแอปที่ยังไม่ยืนยันตัว');
            $waitNote = $this->wallets->webPinWaitMessage($wallet);
            app(AccountSecurityNotice::class)->send($user, 'ตั้ง PIN กระเป๋าเงินแล้ว', 'มีการตั้ง PIN กระเป๋าเงินของคุณในแอป');

            return $this->ok('บันทึก PIN แล้ว '.$waitNote, ['has_pin' => true, 'wait_note' => $waitNote]);
        }

        $this->wallets->logAction($wallet, 'pin_changed', $hadPin ? 'เปลี่ยน PIN ในแอป' : 'ตั้ง PIN ครั้งแรกในแอป');

        $this->notifySecurityChange($user, $hadPin ? 'เปลี่ยน PIN กระเป๋าเงินแล้ว' : 'ตั้ง PIN กระเป๋าเงินแล้ว',
            'PIN กระเป๋าเงินของคุณถูก'.($hadPin ? 'เปลี่ยน' : 'ตั้ง').'เมื่อ '.now()->format('d/m/Y H:i').' ถ้าไม่ใช่คุณ กรุณาติดต่อทีมงานทันที');

        return $this->ok($hadPin ? 'เปลี่ยน PIN สำเร็จ' : 'ตั้ง PIN สำเร็จ', ['has_pin' => true]);
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * กระเป๋าต้องใช้งานได้ (และตั้ง PIN แล้ว ถ้า $requirePin)
     */
    private function walletGuard(Wallet $wallet, bool $requirePin = true): ?JsonResponse
    {
        if (! $wallet->isActive()) {
            // แยกสาเหตุ: ล็อกเพราะ PIN (ปลดเองตามเวลา) กับถูกทีมงานระงับ (รอเฉย ๆ ไม่หาย)
            return $this->error($wallet->lockMessage() ?? 'กระเป๋าเงินใช้งานไม่ได้ชั่วคราว กรุณาลองใหม่', 'WALLET_LOCKED', 403, [
                'lock_reason' => $wallet->lockReason(),
                'locked_until' => $wallet->lockReason() === 'pin_locked' ? $wallet->locked_until?->toIso8601String() : null,
            ]);
        }

        if ($requirePin && ! $wallet->hasPIN()) {
            return $this->error('กรุณาตั้ง PIN กระเป๋าเงินก่อน', 'PIN_NOT_SET', 422);
        }

        return null;
    }

    /**
     * ตรวจ PIN — ผิดนับจำนวนครั้ง (5 ครั้งล็อก 30 นาที)
     */
    private function checkPin(Wallet $wallet, string $pin): ?JsonResponse
    {
        if ($wallet->verifyPIN($pin)) {
            $wallet->resetFailedAttempts();

            return null;
        }

        $wallet->incrementFailedAttempts();
        $wallet->refresh();
        $remaining = max(0, Wallet::MAX_PIN_ATTEMPTS - (int) $wallet->failed_attempts);

        return $this->error(
            $remaining > 0 ? "PIN ไม่ถูกต้อง (เหลือ {$remaining} ครั้ง)" : 'PIN ไม่ถูกต้องเกินกำหนด กระเป๋าถูกล็อก 30 นาที',
            $remaining > 0 ? 'INVALID_PIN' : 'WALLET_LOCKED',
            403,
            ['attempts_remaining' => $remaining]
        );
    }

    /**
     * หาช่องทางรับเงิน: id ที่ส่งมา → ประเภทที่ส่งมา (บัญชีหลักก่อน) → บัญชีหลัก
     */
    private function resolvePaymentMethod(User $user, mixed $id, ?string $type, string $walletType): ?PaymentMethod
    {
        $base = PaymentMethod::where('user_id', $user->id)
            ->where('is_active', true)
            ->whereIn('type', ['bank_transfer', 'promptpay']);

        if ($id !== null && $id !== '') {
            return (clone $base)->find((int) $id);
        }

        // ไม่ได้ระบุ id → เลือกบัญชีที่ยืนยันแล้วก่อน (ค่อยตามด้วยบัญชีหลัก)
        $base->orderByDesc('is_verified');

        $mapped = match ($type) {
            'bank', 'bank_transfer' => 'bank_transfer',
            'promptpay' => 'promptpay',
            default => null,
        };

        if ($mapped !== null) {
            $query = (clone $base)->where('type', $mapped);
        } else {
            $query = clone $base;
        }

        return $query->orderByDesc('is_default')->latest('id')->get()
            ->first(fn (PaymentMethod $m) => $m->allowsWallet($walletType));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function paymentMethodsFor(User $user, ?string $walletType = null): array
    {
        return PaymentMethod::where('user_id', $user->id)
            ->where('is_active', true)
            ->whereIn('type', ['bank_transfer', 'promptpay'])
            ->orderByDesc('is_default')
            ->latest('id')
            ->get()
            ->filter(fn (PaymentMethod $m) => $walletType === null || $m->allowsWallet($walletType))
            ->map(fn (PaymentMethod $m) => $this->serializePaymentMethod($m))
            ->values()
            ->all();
    }

    private function serializePaymentMethod(PaymentMethod $m): array
    {
        $number = (string) $m->account_number;

        return [
            'id' => (int) $m->id,
            'type' => $m->type,
            'name' => $m->name,
            'bank_name' => $m->bank_name,
            'bank_code' => $m->bank_code,
            'account_name' => $m->account_name,
            'account_number_masked' => strlen($number) > 4 ? str_repeat('•', max(0, strlen($number) - 4)).substr($number, -4) : $number,
            'account_last4' => substr($number, -4),
            'is_default' => (bool) $m->is_default,
            // 👛 (2026-12-25) กระเป๋าที่ใช้บัญชีนี้ได้ — uses_all_wallets = ใช้บัญชีเดียวกันทั้งหมด
            'uses_all_wallets' => empty($m->wallet_types),
            'wallet_types' => $m->wallet_types ?: Wallet::TYPES,
            'wallet_types_label' => $m->wallet_types_label,
            'is_verified' => (bool) $m->is_verified,
            // 🏦 (2026-12-21) สถานะการยืนยันบัญชี: verified | pending | rejected | needs_proof (ยังไม่ส่งรูป)
            'verification_status' => $m->verification_state,
            'verification_label' => $m->verification_label,
            'rejection_reason' => $m->verification_state === PaymentMethod::STATUS_REJECTED ? $m->rejection_reason : null,
            'has_proof' => filled($m->verification_proof_path),
            'proof_submitted_at' => $m->verification_submitted_at?->toIso8601String(),
            'verified_at' => $m->verified_at?->toIso8601String(),
            'can_withdraw' => (bool) $m->is_active && ((bool) $m->is_verified || ! PayoutAccountVerificationService::requiredForWithdrawal()),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    private function serializeWithdrawal(WithdrawalRequest $w): array
    {
        $labels = [
            'pending' => 'รอตรวจสอบ',
            'processing' => 'กำลังดำเนินการ',
            'approved' => 'อนุมัติแล้ว รอโอนเงิน',
            'rejected' => 'ถูกปฏิเสธ',
            'cancelled' => 'ยกเลิกแล้ว',
            'completed' => 'โอนเงินแล้ว',
        ];
        $details = is_array($w->payment_details) ? $w->payment_details : [];
        $number = (string) ($details['account_number'] ?? $w->paymentMethod?->account_number ?? '');

        return [
            'id' => (int) $w->id,
            'request_id' => $w->request_id,
            'wallet_label' => $w->wallet_label,
            // 📅 รอบโอนของคำขอนี้ (null = คำขอเก่าก่อนมีรอบใหม่)
            'payout_date' => $w->payout_date?->toDateString(),
            'payout_date_text' => $w->payout_date_text,
            'amount' => round((float) $w->amount, 2),
            'fee' => round((float) $w->fee, 2),
            'tax' => round((float) $w->tax, 2),
            // ภาษีส่วนที่แพลตฟอร์มออกให้ + ที่มาของเงินแต่ละส่วน ([] = คำขอเก่าที่ไม่มีรายละเอียด หรือไม่หักภาษี)
            'tax_platform_share' => round((float) $w->tax_platform_share, 2),
            'tax_breakdown' => $w->tax_breakdown ?? [],
            'net_amount' => round((float) $w->net_amount, 2),
            'currency' => $w->currency ?? 'THB',
            'status' => $w->status,
            'status_label' => $labels[$w->status] ?? $w->status,
            'can_cancel' => $w->status === 'pending',
            'payment_method' => [
                'type' => $w->payment_type,
                'bank_name' => $details['bank_name'] ?? $w->paymentMethod?->bank_name,
                'account_name' => $details['account_name'] ?? $w->paymentMethod?->account_name,
                'account_last4' => $number !== '' ? substr($number, -4) : null,
            ],
            'note' => $w->user_note,
            'rejection_reason' => $w->rejection_reason,
            'created_at' => $w->created_at?->toIso8601String(),
            'approved_at' => $w->approved_at?->toIso8601String(),
            'rejected_at' => $w->rejected_at?->toIso8601String(),
            'transfer_completed_at' => $w->transfer_completed_at?->toIso8601String(),
        ];
    }

    /**
     * ถอนไม่ได้เพราะมียอดค้างชำระ — ส่งยอดไปด้วยให้แอปแสดง
     */
    private function debtError(string $message, int $userId): JsonResponse
    {
        return $this->error($message, 'OUTSTANDING_DEBT', 422, [
            'blocking_debt_amount' => DebtCollectionService::blockingDebtTotal($userId),
        ]);
    }

    private function mapWithdrawError(\Throwable $e, User $user, float $amount, string $walletType = Wallet::TYPE_PERSONAL): JsonResponse
    {
        $message = $e->getMessage();
        Log::warning('API withdraw failed', ['error' => $message]);

        if ($e instanceof PayoutAccountNotVerifiedException) {
            return $this->bankNotVerifiedError($e);
        }

        return match (true) {
            $message === WithdrawalService::EMAIL_REQUIRED_MESSAGE => $this->error($message, 'EMAIL_REQUIRED', 403),
            // หนี้เพิ่งเกิดระหว่างส่งคำขอ
            str_contains($message, 'ยอดค้างชำระ') => $this->debtError($message, (int) $user->id),
            // เงินเข้า/ออกหรือแอดมินเปลี่ยนอัตราระหว่างที่ลูกค้าดูยอด → ส่งยอดใหม่ไปให้แอปแสดงเลย
            $message === WithdrawalService::AMOUNTS_CHANGED_MESSAGE => $this->error($message, 'AMOUNTS_CHANGED', 409, $this->withdrawals->amounts($user->fresh(), $amount, $walletType)),
            $message === WithdrawalService::AMOUNT_TOO_SMALL_MESSAGE => $this->error($message, 'AMOUNT_OUT_OF_RANGE', 422),
            str_contains($message, 'ไม่พบบัญชีรับเงินที่เลือก') => $this->error($message, 'PAYMENT_METHOD_REQUIRED', 422),
            str_contains($message, 'KYC') => $this->error('กรุณายืนยันตัวตน (KYC) ก่อนถอนเงิน', 'KYC_REQUIRED', 403),
            str_contains($message, 'PIN') => $this->error('PIN ไม่ถูกต้อง', 'INVALID_PIN', 403),
            str_contains($message, 'ไม่เพียงพอ'), $message === 'Insufficient balance' => $this->error('ยอดเงินในกระเป๋าไม่เพียงพอ', 'INSUFFICIENT_BALANCE', 422),
            str_contains($message, 'ขั้นต่ำ'), str_contains($message, 'สูงสุด') => $this->error($message, 'AMOUNT_OUT_OF_RANGE', 422),
            str_contains($message, 'ไม่สามารถใช้งานได้'), $message === 'Wallet is not active' => $this->error('กระเป๋าเงินถูกล็อกชั่วคราว', 'WALLET_LOCKED', 403),
            default => $this->error('ส่งคำขอถอนเงินไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 'WITHDRAW_FAILED', 500),
        };
    }

    /**
     * บัญชีรับเงินยังไม่ผ่านการยืนยัน — รหัส BANK_NOT_VERIFIED + สถานะ ให้แอปพาไปหน้าส่งรูป
     */
    private function bankNotVerifiedError(PayoutAccountNotVerifiedException $e): JsonResponse
    {
        return $this->error($e->getMessage(), 'BANK_NOT_VERIFIED', 422, [
            'payment_method_id' => $e->paymentMethodId,
            'verification_status' => $e->state,
            'rejection_reason' => $e->state === PaymentMethod::STATUS_REJECTED ? $e->rejectionReason : null,
        ]);
    }

    private function notifySecurityChange(User $user, string $title, string $message): void
    {
        try {
            app(NotificationService::class)->create($user, 'wallet_security', $title, $message, [], '/user/wallet');
        } catch (\Throwable $e) {
            Log::warning('Wallet security notification failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    private function ok(string $message, mixed $data = null, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    private function error(string $message, string $code, int $status, array $data = []): JsonResponse
    {
        $body = ['success' => false, 'message' => $message, 'code' => $code];
        if ($data !== []) {
            $body['data'] = $data;
        }

        return response()->json($body, $status);
    }

    private function validationError(array $errors): JsonResponse
    {
        $first = collect($errors)->flatten()->first() ?? 'ข้อมูลไม่ถูกต้อง';

        return response()->json([
            'success' => false,
            'message' => $first,
            'code' => 'VALIDATION_ERROR',
            'errors' => $errors,
        ], 422);
    }
}
