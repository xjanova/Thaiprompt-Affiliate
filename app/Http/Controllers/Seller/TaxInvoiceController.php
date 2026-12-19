<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\TaxInvoiceRequest;
use App\Services\Tax\TaxInvoiceRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * ร้านค้า: ขอใบกำกับภาษีที่แพลตฟอร์มชำระ VAT แทนแล้ว (เฉพาะร้านที่จด VAT) — เจ้าของสั่ง 2026-12-19
 */
class TaxInvoiceController extends Controller
{
    public function __construct(private readonly TaxInvoiceRequestService $service) {}

    /**
     * หน้ารวม: VAT ที่ยังไม่ได้ขอ แยกตามเดือน + ฟอร์มขอ + ประวัติคำขอ
     */
    public function index(Request $request): View
    {
        $seller = $request->user();
        $store = $this->service->storeFor($seller);

        return view('seller.tax-invoices.index', [
            'store' => $store,
            'canRequest' => $this->service->canRequest($store),
            'periods' => $this->service->unclaimedByPeriod($seller),
            'requests' => TaxInvoiceRequest::where('seller_id', $seller->id)->latest('id')->paginate(15),
        ]);
    }

    /**
     * ส่งคำขอ
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'periods' => 'required|array|min:1|max:24',
            'periods.*' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'tax_id' => 'required|string|max:20',
            'taxpayer_name' => 'required|string|max:255',
            'taxpayer_address' => 'required|string|max:1000',
            'branch' => 'nullable|string|max:50',
        ], [
            'periods.required' => 'กรุณาเลือกเดือนภาษีอย่างน้อย 1 เดือน',
            'periods.*.regex' => 'รูปแบบเดือนภาษีไม่ถูกต้อง',
            'tax_id.required' => 'กรุณากรอกเลขประจำตัวผู้เสียภาษี',
            'taxpayer_name.required' => 'กรุณากรอกชื่อผู้เสียภาษี',
            'taxpayer_address.required' => 'กรุณากรอกที่อยู่ตามทะเบียนภาษี',
        ]);

        try {
            $created = $this->service->createRequest($request->user(), $data['periods'], $data);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('seller.tax-invoices.show', $created)
            ->with('success', 'ส่งคำขอใบกำกับภาษีแล้ว เลขที่คำขอ '.$created->request_number);
    }

    /**
     * รายละเอียดคำขอ / เอกสารสำหรับพิมพ์ (เมื่อออกแล้ว)
     */
    public function show(Request $request, TaxInvoiceRequest $taxInvoice): View
    {
        abort_unless((int) $taxInvoice->seller_id === (int) $request->user()->id, 404);

        return view('seller.tax-invoices.show', [
            'req' => $taxInvoice,
            'records' => $taxInvoice->records()->orderBy('tax_period')->orderBy('id')->get(),
            'periodLabel' => fn ($d) => $this->service->periodLabel($d),
        ]);
    }

    /**
     * ยกเลิกคำขอที่ยังรอตรวจสอบ
     */
    public function cancel(Request $request, TaxInvoiceRequest $taxInvoice): RedirectResponse
    {
        try {
            $this->service->cancel($taxInvoice, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('seller.tax-invoices.index')->with('success', 'ยกเลิกคำขอแล้ว รายการ VAT กลับมาขอใหม่ได้');
    }
}
