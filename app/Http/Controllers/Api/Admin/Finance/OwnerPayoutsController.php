<?php

namespace App\Http\Controllers\Api\Admin\Finance;

use App\Http\Controllers\Api\Admin\Finance\Concerns\ReviewsMoney;
use App\Http\Controllers\Controller;
use App\Models\OwnerPayout;
use App\Services\RentalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 💸 แอปแอดมิน: คำขอถอนรายได้ของเจ้าของบอท (/api/admin/finance/owner-payouts) — ตรรกะเดียวกับหน้าเว็บ
 *
 * แอดมินโอนเงินเองจากแอปธนาคาร แล้วกด "โอนแล้ว" · โอนคำขอของตัวเองไม่ได้
 */
class OwnerPayoutsController extends Controller
{
    use ReviewsMoney;

    public function __construct(private readonly RentalService $rentals) {}

    /**
     * GET ?status=processing|paid|cancelled&page=&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, ['status' => 'nullable|in:'.implode(',', array_keys(OwnerPayout::STATUSES))] + $this->pagingRules());
        $status = $data['status'] ?? 'processing';

        $page = OwnerPayout::with(['owner', 'reviewer:id,name'])
            ->where('status', $status)
            ->orderBy('id', $status === 'processing' ? 'asc' : 'desc')
            ->paginate((int) ($data['per_page'] ?? 20));

        return $this->paged($page, $page->getCollection()->map(fn (OwnerPayout $p) => [
            'id' => (int) $p->id,
            'owner' => $this->personRef($p->owner),
            'amount' => (float) $p->amount,
            'tax' => (float) $p->tax,
            'net_amount' => $p->net_amount,
            'status' => $p->status,
            'status_label' => $p->status === 'processing' ? 'รอโอน' : OwnerPayout::STATUSES[$p->status],
            'payout_method' => $p->payout_method,
            'bank_name' => $p->bank_name ?? 'พร้อมเพย์',
            'account_number' => $p->account_number,
            'account_name' => $p->account_name,
            'name_match' => $p->accountNameMatchesKyc(),
            'reviewed_by' => $p->reviewer?->name,
            'reviewed_at' => $this->iso($p->reviewed_at),
            'cancel_reason' => $p->cancel_reason,
            'created_at' => $this->iso($p->created_at),
            'waiting_minutes' => $p->status === 'processing' ? $this->minutesSince($p->created_at) : null,
            'is_mine' => (int) $p->owner_id === (int) $request->user()->id,
        ])->all());
    }

    /**
     * POST /{payout}/paid
     */
    public function paid(Request $request, OwnerPayout $payout): JsonResponse
    {
        $this->authorizeMoney($request);

        return $this->decide('owner_payout_paid', ['id' => (int) $payout->id],
            fn () => $this->rentals->markPayoutPaid($payout, $request->user()), 'บันทึกว่าโอนแล้ว');
    }

    /**
     * POST /{payout}/cancel  body: { reason } — ยอดกลับไปให้เจ้าของบอทถอนใหม่ได้
     */
    public function cancel(Request $request, OwnerPayout $payout): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, ['reason' => 'required|string|max:500'], [
            'reason.*' => 'กรุณาระบุเหตุผลไม่เกิน 500 ตัวอักษร (เจ้าของบอทเห็นข้อความนี้)',
        ]);

        return $this->decide('owner_payout_cancel', ['id' => (int) $payout->id],
            fn () => $this->rentals->cancelPayout($payout, $request->user(), $data['reason']), 'ยกเลิกแล้ว ยอดกลับไปให้ถอนใหม่ได้');
    }
}
