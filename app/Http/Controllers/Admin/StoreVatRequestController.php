<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreVatRequest;
use App\Services\Shop\StoreVatRequestService;
use App\Support\AdminErrorText;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🧾 คิวตรวจคำขอจดทะเบียน VAT ของร้าน (สิทธิ์ approve_withdrawals — กระทบภาษีตอนถอนเงิน)
 */
class StoreVatRequestController extends Controller
{
    private const TABS = [StoreVatRequest::STATUS_PENDING, StoreVatRequest::STATUS_APPROVED, StoreVatRequest::STATUS_REJECTED];

    public function __construct(private StoreVatRequestService $vatRequests) {}

    /**
     * รายการคำขอ
     */
    public function index(Request $request)
    {
        $this->authorizeReviewer();

        $tab = in_array($request->input('status'), self::TABS, true) ? $request->input('status') : StoreVatRequest::STATUS_PENDING;
        $search = trim((string) $request->input('q', ''));

        $requests = StoreVatRequest::with(['store:id,store_name,company_name,vat_registered', 'user:id,name,email', 'reviewer:id,name'])
            ->where('status', $tab)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('tax_id', 'like', '%'.$search.'%')
                ->orWhere('registered_name', 'like', '%'.$search.'%')
                ->orWhereHas('store', fn ($s) => $s->where('store_name', 'like', '%'.$search.'%'))))
            ->when($tab === StoreVatRequest::STATUS_PENDING, fn ($q) => $q->oldest('id'), fn ($q) => $q->latest('reviewed_at'))
            ->paginate(20)
            ->withQueryString();

        return view('admin.store-vat-requests.index', [
            'requests' => $requests,
            'duplicates' => $requests->getCollection()->mapWithKeys(fn ($r) => [$r->id => $this->vatRequests->sameTaxIdStores($r)]),
            'tab' => $tab,
            'search' => $search,
            'counts' => StoreVatRequest::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /**
     * รูป ภ.พ.20 (private)
     */
    public function document(Request $request, StoreVatRequest $vatRequest): Response
    {
        $this->authorizeReviewer();
        Log::info('Store VAT document viewed', ['request_id' => $vatRequest->id, 'admin_id' => $request->user()->id]);

        return $this->vatRequests->documentResponse($vatRequest);
    }

    /**
     * อนุมัติ — ต้องยืนยันว่าเทียบทะเบียนกรมสรรพากรแล้ว
     */
    public function approve(Request $request, StoreVatRequest $vatRequest)
    {
        $this->authorizeReviewer();
        $request->validate(['registry_checked' => 'accepted'], [
            'registry_checked.accepted' => 'กรุณาตรวจกับทะเบียนกรมสรรพากร แล้วติ๊กยืนยันก่อนอนุมัติ',
        ]);

        try {
            $this->vatRequests->approve($vatRequest, $request->user(), $request->ip());

            return back()->with('success', 'อนุมัติแล้ว ร้านนี้เป็นร้านจดทะเบียน VAT ตั้งแต่ออเดอร์ถัดไป');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ไม่อนุมัติ (ร้านเห็นเหตุผลนี้)
     */
    public function reject(Request $request, StoreVatRequest $vatRequest)
    {
        $this->authorizeReviewer();
        $data = $request->validate(['reason' => 'required|string|max:500'], [
            'reason.required' => 'กรุณาระบุเหตุผลที่ไม่ผ่าน (ร้านจะเห็นข้อความนี้)',
            'reason.max' => 'เหตุผลยาวได้ไม่เกิน 500 ตัวอักษร',
        ]);

        try {
            $this->vatRequests->reject($vatRequest, $request->user(), $data['reason']);

            return back()->with('success', 'บันทึกว่าไม่ผ่านแล้ว แจ้งเหตุผลให้ร้านเรียบร้อย');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    private function authorizeReviewer(): void
    {
        abort_unless((bool) auth()->user()?->hasPermission('approve_withdrawals'), 403, 'คุณไม่มีสิทธิ์ตรวจคำขอ VAT');
    }
}
