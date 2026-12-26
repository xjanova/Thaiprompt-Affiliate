<?php

namespace App\Http\Controllers\Api\Admin\Finance;

use App\Http\Controllers\Api\Admin\Finance\Concerns\ReviewsMoney;
use App\Http\Controllers\Controller;
use App\Models\KycVerification;
use App\Models\PaymentMethod;
use App\Services\PayoutAccountVerificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * 🏦 แอปแอดมิน: ยืนยันบัญชีรับเงินก่อนให้ถอน (/api/admin/finance/payout-accounts)
 *
 * ตัดสินผ่าน PayoutAccountVerificationService ตัวเดียวกับหน้าเว็บ · fingerprint = ข้อมูล+รูปชุดที่แอดมินเห็น
 * (ผู้ใช้เปลี่ยนระหว่างตรวจ = ยืนยันไม่ได้) · ตรวจบัญชีตัวเองไม่ได้
 */
class PayoutAccountsController extends Controller
{
    use ReviewsMoney;

    private const TABS = ['pending', 'needs_proof', 'rejected', 'verified'];

    public function __construct(private readonly PayoutAccountVerificationService $verifications) {}

    /**
     * GET ?status=pending|needs_proof|rejected|verified&search=&page=&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, [
            'status' => 'nullable|in:'.implode(',', self::TABS),
            'search' => 'nullable|string|max:100',
        ] + $this->pagingRules());

        $search = trim((string) ($data['search'] ?? ''));
        $page = $this->tab($data['status'] ?? 'pending')
            ->with('user:id,name,member_number,thai_first_name,thai_last_name')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('account_name', 'like', "%{$search}%")
                ->orWhere('account_number', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))))
            ->paginate((int) ($data['per_page'] ?? 20));

        // ชื่อตาม KYC ของเจ้าของบัญชี — query เดียวทั้งหน้า
        $kyc = KycVerification::whereIn('user_id', $page->getCollection()->pluck('user_id')->unique()->all())
            ->where('status', 'approved')->orderBy('id')->get()->keyBy('user_id');

        return $this->paged($page, $page->getCollection()->map(fn (PaymentMethod $m) => $this->row($m, $kyc->get($m->user_id)))->all(), [
            'counts' => ['pending' => $this->tab('pending')->count(), 'needs_proof' => $this->tab('needs_proof')->count()],
        ]);
    }

    /**
     * GET /{account}/proof — รูปหน้าสมุดบัญชี (บันทึกว่าใครเปิดดู)
     */
    public function proof(Request $request, PaymentMethod $account): Response
    {
        $this->authorizeMoney($request);
        Log::info('Payout proof viewed', ['payment_method_id' => $account->id, 'owner_id' => $account->user_id, 'admin_id' => $request->user()->id, 'via' => 'admin_app']);

        try {
            return $this->verifications->proofResponse($account);
        } catch (NotFoundHttpException) {
            return $this->notFound('ไม่พบรูปหน้าสมุดบัญชี');
        }
    }

    /**
     * POST /{account}/verify  body: { fingerprint }
     */
    public function verify(Request $request, PaymentMethod $account): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, ['fingerprint' => 'required|string|size:64'], self::messages());

        return $this->decide('payout_account_verify', ['id' => (int) $account->id],
            fn () => $this->verifications->verify($account, $request->user(), $data['fingerprint']),
            'ยืนยันบัญชีแล้ว ใช้ถอนเงินได้ทันที');
    }

    /**
     * POST /{account}/reject  body: { fingerprint, reason } — เจ้าของบัญชีเห็นเหตุผล
     */
    public function reject(Request $request, PaymentMethod $account): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, [
            'fingerprint' => 'required|string|size:64',
            'reason' => 'required|string|max:500',
        ], self::messages());

        return $this->decide('payout_account_reject', ['id' => (int) $account->id],
            fn () => $this->verifications->reject($account, $request->user(), $data['reason'], $data['fingerprint']),
            'ตีกลับแล้ว แจ้งเหตุผลให้เจ้าของบัญชีเรียบร้อย');
    }

    /**
     * @return array<string, string>
     */
    private static function messages(): array
    {
        return [
            'fingerprint.*' => 'ข้อมูลหน้าตรวจไม่ครบ กรุณาโหลดรายการใหม่',
            'reason.*' => 'กรุณาระบุเหตุผลไม่เกิน 500 ตัวอักษร (เจ้าของบัญชีเห็นข้อความนี้)',
        ];
    }

    /**
     * @return Builder<PaymentMethod>
     */
    private function tab(string $tab): Builder
    {
        $query = PaymentMethod::query()->where('is_active', true);

        return match ($tab) {
            'needs_proof' => $query->where('is_verified', false)->where('verification_status', PaymentMethod::STATUS_PENDING)
                ->whereNull('verification_proof_path')->latest('id'),
            'rejected' => $query->where('is_verified', false)->where('verification_status', PaymentMethod::STATUS_REJECTED)->latest('rejected_at'),
            'verified' => $query->where('is_verified', true)->latest('verified_at'),
            default => $query->pendingVerification()->orderBy('verification_submitted_at'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PaymentMethod $m, ?KycVerification $kyc): array
    {
        $kycName = $m->user === null ? null : $this->verifications->kycName($m->user, $kyc);
        $hasProof = filled($m->verification_proof_path);

        return [
            'id' => (int) $m->id,
            'user' => $this->personRef($m->user),
            'type' => $m->type,
            'bank_name' => $m->bank_name,
            'account_name' => $m->account_name,
            'account_number' => $m->account_number,
            'kyc_name' => $kycName,
            // null = ไม่มีชื่อ KYC ให้เทียบ
            'name_match' => PayoutAccountVerificationService::namesMatch($m->type === 'paypal' ? null : $m->account_name, $kycName),
            'status' => $m->is_verified ? 'verified' : ($m->verification_status === PaymentMethod::STATUS_REJECTED ? 'rejected' : ($hasProof ? 'pending' : 'needs_proof')),
            'reject_reason' => $m->rejection_reason,
            'proof_url' => $hasProof ? route('api.admin.finance.payout-accounts.proof', $m->id) : null,
            'fingerprint' => PayoutAccountVerificationService::fingerprint($m),
            'submitted_at' => $this->iso($m->verification_submitted_at),
            'waiting_minutes' => ! $m->is_verified && $hasProof ? $this->minutesSince($m->verification_submitted_at) : null,
            'is_mine' => (int) $m->user_id === (int) auth()->id(),
        ];
    }
}
