<?php

namespace App\Http\Controllers\Api\Admin\Finance;

use App\Http\Controllers\Api\Admin\Finance\Concerns\ReviewsMoney;
use App\Http\Controllers\Controller;
use App\Models\StoreVatRequest;
use App\Models\VendorStore;
use App\Services\Shop\StoreVatRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * 🧾 แอปแอดมิน: คำขอเป็นร้านจดทะเบียน VAT (/api/admin/finance/vat-requests) — ตรรกะเดียวกับหน้าเว็บ
 */
class StoreVatRequestsController extends Controller
{
    use ReviewsMoney;

    private const LABELS = [
        StoreVatRequest::STATUS_PENDING => 'รอตรวจ',
        StoreVatRequest::STATUS_APPROVED => 'อนุมัติแล้ว',
        StoreVatRequest::STATUS_REJECTED => 'ไม่ผ่าน',
    ];

    public function __construct(private readonly StoreVatRequestService $vatRequests) {}

    /**
     * GET ?status=pending|approved|rejected&page=&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, ['status' => 'nullable|in:'.implode(',', array_keys(self::LABELS))] + $this->pagingRules());
        $status = $data['status'] ?? StoreVatRequest::STATUS_PENDING;

        $page = StoreVatRequest::with(['store:id,store_name,company_name', 'user:id,name,member_number', 'reviewer:id,name'])
            ->where('status', $status)
            ->when($status === StoreVatRequest::STATUS_PENDING, fn ($q) => $q->oldest('id'), fn ($q) => $q->latest('reviewed_at'))
            ->paginate((int) ($data['per_page'] ?? 20));

        return $this->paged($page, $page->getCollection()->map(fn (StoreVatRequest $r) => [
            'id' => (int) $r->id,
            'store_name' => $r->store?->store_name,
            'company_name' => $r->store?->company_name,
            'seller' => $this->personRef($r->user),
            'tax_id' => $r->tax_id,
            'registered_name' => $r->registered_name,
            'status' => $r->status,
            'status_label' => self::LABELS[$r->status] ?? $r->status,
            'reject_reason' => $r->reject_reason,
            'reviewed_by' => $r->reviewer?->name,
            'reviewed_at' => $this->iso($r->reviewed_at),
            'created_at' => $this->iso($r->created_at),
            'waiting_minutes' => $r->status === StoreVatRequest::STATUS_PENDING ? $this->minutesSince($r->created_at) : null,
            'document_url' => filled($r->document_path) ? route('api.admin.finance.vat-requests.document', $r->id) : null,
            // ร้านของเจ้าของคนอื่นที่กรอกเลขเดียวกัน — ให้เห็นก่อนตัดสิน
            'same_tax_id_stores' => $r->status !== StoreVatRequest::STATUS_PENDING ? [] : $this->vatRequests->sameTaxIdStores($r)
                ->map(fn (VendorStore $s) => ['name' => $s->store_name, 'vat_registered' => (bool) $s->vat_registered])->values()->all(),
            'is_mine' => (int) $r->user_id === (int) $request->user()->id,
        ])->all());
    }

    /**
     * GET /{vatRequest}/document — รูป ภ.พ.20
     */
    public function document(Request $request, StoreVatRequest $vatRequest): Response
    {
        $this->authorizeMoney($request);
        Log::info('Store VAT document viewed', ['request_id' => $vatRequest->id, 'admin_id' => $request->user()->id, 'via' => 'admin_app']);

        try {
            return $this->vatRequests->documentResponse($vatRequest);
        } catch (NotFoundHttpException) {
            return $this->notFound('ไม่พบรูป ภ.พ.20');
        }
    }

    /**
     * POST /{vatRequest}/approve  body: { registry_checked: true } — ต้องเทียบทะเบียนกรมสรรพากรแล้ว
     */
    public function approve(Request $request, StoreVatRequest $vatRequest): JsonResponse
    {
        $this->authorizeMoney($request);
        $this->validateInput($request, ['registry_checked' => 'accepted'], [
            'registry_checked.*' => 'กรุณาตรวจกับทะเบียนกรมสรรพากรแล้วยืนยันก่อนอนุมัติ',
        ]);

        return $this->decide('store_vat_approve', ['id' => (int) $vatRequest->id],
            fn () => $this->vatRequests->approve($vatRequest, $request->user(), $request->ip()),
            'อนุมัติแล้ว ร้านนี้เป็นร้านจดทะเบียน VAT ตั้งแต่ออเดอร์ถัดไป');
    }

    /**
     * POST /{vatRequest}/reject  body: { reason } — ร้านเห็นเหตุผล
     */
    public function reject(Request $request, StoreVatRequest $vatRequest): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, ['reason' => 'required|string|max:500'], [
            'reason.*' => 'กรุณาระบุเหตุผลไม่เกิน 500 ตัวอักษร (ร้านเห็นข้อความนี้)',
        ]);

        return $this->decide('store_vat_reject', ['id' => (int) $vatRequest->id],
            fn () => $this->vatRequests->reject($vatRequest, $request->user(), $data['reason']),
            'บันทึกว่าไม่ผ่านแล้ว แจ้งเหตุผลให้ร้านเรียบร้อย');
    }
}
