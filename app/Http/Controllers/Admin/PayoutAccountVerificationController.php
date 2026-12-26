<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KycVerification;
use App\Models\PaymentMethod;
use App\Services\PayoutAccountVerificationService;
use App\Support\AdminErrorText;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🏦 คิวยืนยันบัญชีรับเงิน (2026-12-21) — แอดมินตรวจรูปหน้าสมุดบัญชีก่อนให้ถอนเงิน
 *
 * สิทธิ์: route อยู่ใต้ role:admin,super_admin + ต้องมีสิทธิ์ approve_withdrawals (สิทธิ์เดียวกับอนุมัติถอนเงิน)
 * ตรวจบัญชีของตัวเองไม่ได้ (บังคับใน PayoutAccountVerificationService)
 */
class PayoutAccountVerificationController extends Controller
{
    /** แท็บสถานะที่หน้าแสดง */
    private const TABS = ['pending', 'needs_proof', 'rejected', 'verified'];

    public function __construct(
        protected PayoutAccountVerificationService $verifications
    ) {}

    /**
     * รายการบัญชีตามสถานะ (ค่าเริ่มต้น = รอตรวจ เรียงส่งก่อนได้ตรวจก่อน)
     */
    public function index(Request $request)
    {
        $this->authorizeReviewer();

        $tab = in_array($request->query('status'), self::TABS, true) ? $request->query('status') : 'pending';
        $search = trim((string) $request->query('q', ''));

        $query = PaymentMethod::query()
            ->with('user:id,name,email,phone,thai_first_name,thai_last_name,kyc_status')
            ->where('is_active', true);

        match ($tab) {
            'pending' => $query->pendingVerification()->orderBy('verification_submitted_at'),
            'needs_proof' => $query->where('is_verified', false)
                ->where('verification_status', PaymentMethod::STATUS_PENDING)
                ->whereNull('verification_proof_path')
                ->latest('id'),
            'rejected' => $query->where('is_verified', false)
                ->where('verification_status', PaymentMethod::STATUS_REJECTED)
                ->latest('rejected_at'),
            'verified' => $query->where('is_verified', true)->latest('verified_at'),
        };

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('account_name', 'like', "%{$search}%")
                    ->orWhere('account_number', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $accounts = $query->paginate(20)->withQueryString();

        // ชื่อที่ผ่าน KYC ของเจ้าของบัญชี — query เดียวทั้งหน้า (แถวที่อนุมัติล่าสุดต่อคน)
        $kycByUser = KycVerification::whereIn('user_id', $accounts->pluck('user_id')->unique()->all())
            ->where('status', 'approved')
            ->orderBy('id')
            ->get()
            ->keyBy('user_id');

        $rows = $accounts->getCollection()->map(function (PaymentMethod $account) use ($kycByUser) {
            $kycName = $account->user ? $this->verifications->kycName($account->user, $kycByUser->get($account->user_id)) : null;

            return [
                'account' => $account,
                'kyc_name' => $kycName,
                'name_match' => PayoutAccountVerificationService::namesMatch(
                    $account->type === 'paypal' ? null : $account->account_name,
                    $kycName
                ),
                'fingerprint' => PayoutAccountVerificationService::fingerprint($account),
            ];
        });

        $counts = [
            'pending' => PaymentMethod::pendingVerification()->count(),
            'needs_proof' => PaymentMethod::where('is_active', true)->where('is_verified', false)
                ->where('verification_status', PaymentMethod::STATUS_PENDING)->whereNull('verification_proof_path')->count(),
            'rejected' => PaymentMethod::where('is_active', true)->where('is_verified', false)
                ->where('verification_status', PaymentMethod::STATUS_REJECTED)->count(),
            'verified' => PaymentMethod::where('is_active', true)->where('is_verified', true)->count(),
        ];

        return view('admin.payout-accounts.index', [
            'accounts' => $accounts,
            'rows' => $rows,
            'tab' => $tab,
            'search' => $search,
            'counts' => $counts,
            'requireVerifiedBank' => PayoutAccountVerificationService::requiredForWithdrawal(),
        ]);
    }

    /**
     * รูปหลักฐานจาก private disk — แอดมินที่มีสิทธิ์เท่านั้น (บันทึกการเปิดดูลง log)
     */
    public function proof(Request $request, PaymentMethod $paymentMethod): Response
    {
        $this->authorizeReviewer();

        Log::info('Payout proof viewed', [
            'payment_method_id' => $paymentMethod->id,
            'owner_id' => $paymentMethod->user_id,
            'admin_id' => $request->user()->id,
        ]);

        return $this->verifications->proofResponse($paymentMethod);
    }

    /**
     * ยืนยันบัญชี
     */
    public function verify(Request $request, PaymentMethod $paymentMethod)
    {
        $this->authorizeReviewer();

        // fingerprint บังคับ — ไม่ส่งมา = ข้ามด่านกันข้อมูลเปลี่ยนระหว่างตรวจไม่ได้
        $request->validate(['fingerprint' => 'required|string|size:64'], [
            'fingerprint.required' => 'ข้อมูลหน้าตรวจไม่ครบ กรุณาโหลดหน้าใหม่แล้วตรวจอีกครั้ง',
        ]);

        try {
            $this->verifications->verify($paymentMethod, $request->user(), $request->input('fingerprint'));

            return back()->with('success', 'ยืนยันบัญชีรับเงินของ '.($paymentMethod->user?->name ?? 'ผู้ใช้').' แล้ว — ใช้ถอนเงินได้ทันที');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ไม่ผ่าน (ต้องมีเหตุผล — ผู้ใช้เห็นเหตุผลนี้)
     */
    public function reject(Request $request, PaymentMethod $paymentMethod)
    {
        $this->authorizeReviewer();

        $request->validate([
            'reason' => 'required|string|max:500',
            'fingerprint' => 'required|string|size:64',
        ], [
            'fingerprint.required' => 'ข้อมูลหน้าตรวจไม่ครบ กรุณาโหลดหน้าใหม่แล้วตรวจอีกครั้ง',
            'reason.required' => 'กรุณาระบุเหตุผลที่ไม่ผ่าน (ผู้ใช้จะเห็นข้อความนี้)',
            'reason.max' => 'เหตุผลยาวได้ไม่เกิน 500 ตัวอักษร',
        ]);

        try {
            $this->verifications->reject($paymentMethod, $request->user(), (string) $request->input('reason'), $request->input('fingerprint'));

            return back()->with('success', 'ตีกลับบัญชีรับเงินแล้ว — แจ้งผู้ใช้พร้อมเหตุผลเรียบร้อย');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ต้องมีสิทธิ์อนุมัติถอนเงิน (สิทธิ์เดียวกับหน้าคำขอถอนเงิน)
     */
    private function authorizeReviewer(): void
    {
        if (! auth()->user()?->hasPermission('approve_withdrawals')) {
            abort(403, 'คุณไม่มีสิทธิ์ตรวจบัญชีรับเงิน');
        }
    }
}
