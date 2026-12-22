<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TaxInvoiceRequest;
use App\Services\Tax\TaxInvoiceRequestService;
use App\Support\AdminErrorText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * แอดมิน: ตรวจและออกใบกำกับภาษี (VAT ที่แพลตฟอร์มชำระแทนร้าน) — เจ้าของสั่ง 2026-12-19
 */
class TaxInvoiceRequestController extends Controller
{
    public function __construct(private readonly TaxInvoiceRequestService $service) {}

    /**
     * รายการคำขอ (กรองตามสถานะ)
     */
    public function index(Request $request): View
    {
        $status = $request->query('status', TaxInvoiceRequest::STATUS_PENDING);
        $query = TaxInvoiceRequest::with('seller:id,name,email')->latest('id');
        if (in_array($status, [TaxInvoiceRequest::STATUS_PENDING, TaxInvoiceRequest::STATUS_ISSUED, TaxInvoiceRequest::STATUS_REJECTED, TaxInvoiceRequest::STATUS_CANCELLED], true)) {
            $query->where('status', $status);
        }

        return view('admin.tax-invoices.index', [
            'requests' => $query->paginate(20)->withQueryString(),
            'status' => $status,
            'pendingCount' => TaxInvoiceRequest::where('status', TaxInvoiceRequest::STATUS_PENDING)->count(),
            // จำนวนต่อแท็บสถานะ
            'statusCounts' => TaxInvoiceRequest::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /**
     * รายละเอียดคำขอ + รายการ VAT
     */
    public function show(TaxInvoiceRequest $taxInvoice): View
    {
        return view('admin.tax-invoices.show', [
            'req' => $taxInvoice->load('seller:id,name,email', 'issuer:id,name'),
            'records' => $taxInvoice->records()->orderBy('tax_period')->orderBy('id')->get(),
            'periodLabel' => fn ($d) => $this->service->periodLabel($d),
        ]);
    }

    /**
     * ออกเอกสาร
     */
    public function issue(Request $request, TaxInvoiceRequest $taxInvoice): RedirectResponse
    {
        $data = $request->validate(['admin_note' => 'nullable|string|max:1000']);

        try {
            $issued = $this->service->issue($taxInvoice, $request->user(), $data['admin_note'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', AdminErrorText::from($e));
        }

        return back()->with('success', 'ออกเอกสารเลขที่ '.$issued->document_number.' แล้ว');
    }

    /**
     * ไม่อนุมัติ (ปล่อยรายการให้ร้านขอใหม่)
     */
    public function reject(Request $request, TaxInvoiceRequest $taxInvoice): RedirectResponse
    {
        $data = $request->validate(
            ['reject_reason' => 'required|string|max:1000'],
            ['reject_reason.required' => 'กรุณาระบุเหตุผลที่ไม่อนุมัติ']
        );

        try {
            $this->service->reject($taxInvoice, $request->user(), $data['reject_reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', AdminErrorText::from($e));
        }

        return back()->with('success', 'ไม่อนุมัติคำขอแล้ว ร้านขอใหม่ได้');
    }
}
