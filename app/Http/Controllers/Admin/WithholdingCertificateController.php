<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TaxPayeeProfile;
use App\Models\WithholdingCertificate;
use App\Services\Tax\WithholdingCertificateService;
use App\Services\Tax\WithholdingPayer;
use App\Support\Tax\ThaiTaxId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 🧾 หนังสือรับรอง 50 ทวิ ทั้งระบบ + ไฟล์รายเดือนสำหรับยื่น ภ.ง.ด.3 / ภ.ง.ด.53
 *
 * สิทธิ์: approve_withdrawals ทั้งหน้า เพราะมีเลขประจำตัวผู้เสียภาษีเต็ม
 */
class WithholdingCertificateController extends Controller
{
    public function __construct(private readonly WithholdingCertificateService $certificates, private readonly WithholdingPayer $payer)
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()->hasPermission('approve_withdrawals'), 403, 'คุณไม่มีสิทธิ์ดูหนังสือรับรองภาษี');

            return $next($request);
        });
    }

    /**
     * รายการของเดือนที่เลือก + ตั้งค่าข้อมูลบริษัท
     */
    public function index(Request $request): View
    {
        $month = $this->month($request);
        $status = array_key_exists((string) $request->query('status'), WithholdingCertificate::STATUS_LABELS) ? (string) $request->query('status') : 'all';
        $inMonth = WithholdingCertificate::whereBetween('paid_on', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()]);

        return view('admin.withholding-certificates.index', [
            'certificates' => (clone $inMonth)->with('user:id,name,member_number')->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->orderByDesc('paid_on')->orderByDesc('id')->paginate(20)->withQueryString(),
            'totals' => (clone $inMonth)->selectRaw('status, COUNT(*) as items, SUM(income_total) as income, SUM(tax_total) as tax')->groupBy('status')->get()->keyBy('status'),
            'month' => $month,
            'status' => $status,
            'payer' => $this->payer->get(),
            'ready' => $this->payer->ready(),
        ]);
    }

    public function show(WithholdingCertificate $certificate): View
    {
        abort_if($certificate->status === WithholdingCertificate::AWAITING, 404);

        return view('tax.withholding-certificate', ['certificate' => $certificate, 'backUrl' => route('admin.withholding-certificates.index', ['month' => $certificate->paid_on->format('Y-m')])]);
    }

    /**
     * บันทึกข้อมูลบริษัท ผู้ลงนาม และคำอธิบายเงินได้ แล้วออกใบที่รออยู่
     */
    public function savePayer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'tax_id' => ['required', 'string', 'max:20', fn ($attribute, $value, $fail) => ThaiTaxId::isValid($value) ?: $fail(ThaiTaxId::INVALID_MESSAGE)],
            'address' => 'required|string|max:500',
            'signer_name' => 'required|string|max:150',
            'signer_position' => 'nullable|string|max:150',
            'signature' => 'nullable|file|mimes:png,jpg,jpeg|max:1024',
            'texts' => 'nullable|array:'.implode(',', array_keys(WithholdingPayer::DEFAULT_TEXTS)),
            'texts.*' => 'nullable|string|max:150',
        ], [
            'name.required' => 'กรุณากรอกชื่อบริษัท',
            'tax_id.required' => 'กรุณากรอกเลขประจำตัวผู้เสียภาษีของบริษัท',
            'address.required' => 'กรุณากรอกที่อยู่บริษัท',
            'signer_name.required' => 'กรุณากรอกชื่อผู้มีอำนาจลงนาม',
            'signature.mimes' => 'รูปลายเซ็นต้องเป็น PNG หรือ JPG',
            'signature.max' => 'รูปลายเซ็นต้องไม่เกิน 1 MB',
        ]);

        $save = [
            'name' => trim($data['name']),
            'tax_id' => ThaiTaxId::normalize($data['tax_id']),
            'address' => trim((string) preg_replace('/\s+/u', ' ', $data['address'])),
            'signer_name' => trim($data['signer_name']),
            'signer_position' => trim((string) ($data['signer_position'] ?? '')),
            'texts' => array_filter(array_map(fn ($text) => trim((string) $text), $data['texts'] ?? [])),
        ];
        // ไฟล์เดิมไม่ลบ — ใบที่ออกไปแล้วยังอ้างลายเซ็นตอนนั้น
        if ($request->hasFile('signature')) {
            $file = $request->file('signature');
            $save['signature_path'] = Storage::disk('local')->putFileAs('tax-signatures', $file, $file->hashName());
        }
        $this->payer->save($save);
        Log::info('Withholding payer saved', ['admin_id' => $request->user()->id]);

        $result = $this->certificates->sync();

        return redirect()->route('admin.withholding-certificates.index')
            ->with('success', 'บันทึกข้อมูลบริษัทแล้ว'.($result['issued'] + $result['created'] > 0 ? ' ระบบออกใบที่รออยู่ให้แล้ว' : ''));
    }

    /**
     * ยกเลิกใบที่ผิด แล้วออกใบใหม่
     */
    public function reissue(Request $request, WithholdingCertificate $certificate): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'กรุณาระบุเหตุผลที่ยกเลิก']);

        try {
            $new = $this->certificates->cancelAndReissue($certificate, $request->user(), $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'ยกเลิกใบ '.$certificate->certificate_number.' แล้ว'.($new?->isIssued() ? ' ออกใบใหม่เลขที่ '.$new->certificate_number : ' ใบใหม่รอข้อมูลอยู่'));
    }

    /**
     * ไฟล์ CSV รายเดือนต่อแบบภาษี (รวมใบที่ยังรอข้อมูล เพราะหักภาษีแล้วต้องนำส่งเหมือนกัน)
     */
    public function export(Request $request, string $kind): StreamedResponse
    {
        $month = $this->month($request);
        Log::info('Withholding certificates exported', ['admin_id' => $request->user()->id, 'month' => $month->format('Y-m'), 'kind' => $kind]);

        // ขึ้นต้นด้วยเครื่องหมายสูตร = เติม ' กัน Excel รันเป็นสูตร
        $safe = fn (?string $text): string => preg_match('/^[=+\-@\t\r]/', (string) $text) ? "'".$text : (string) $text;
        $name = ($kind === TaxPayeeProfile::COMPANY ? 'pnd53-' : 'pnd3-').$month->format('Y-m').'.csv';

        return response()->streamDownload(function () use ($month, $kind, $safe) {
            $out = fopen('php://output', 'w');
            // BOM ให้ Excel อ่านภาษาไทยถูก
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ลำดับ', 'เลขที่หนังสือรับรอง', 'สถานะ', 'เลขประจำตัวผู้เสียภาษี', 'ชื่อผู้รับเงิน', 'ที่อยู่', 'วันที่จ่าย', 'ประเภทเงินได้', 'อัตราภาษี (%)', 'จำนวนเงินที่จ่าย', 'ภาษีที่นำส่ง', 'ส่วนที่แพลตฟอร์มออกให้']);

            $row = 0;
            WithholdingCertificate::with('user')->where('payee_kind', $kind)->where('status', '!=', WithholdingCertificate::CANCELLED)
                ->whereBetween('paid_on', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
                ->orderBy('id')->chunkById(300, function ($certificates) use ($out, $safe, &$row) {
                    foreach ($certificates as $certificate) {
                        foreach ($certificate->lines as $line) {
                            fputcsv($out, [
                                ++$row,
                                $certificate->certificate_number,
                                $certificate->statusLabel(),
                                // ="…" ให้ Excel เก็บเลข 13 หลักเป็นข้อความ ไม่ปัดเป็น 1.23E+12
                                $certificate->payee_tax_id ? '="'.$certificate->payee_tax_id.'"' : '',
                                $safe($certificate->payee_name ?? $certificate->user?->name),
                                $safe($certificate->payee_address),
                                $certificate->paid_on->format('d/m/').($certificate->paid_on->year + 543),
                                $safe($line['text']),
                                $line['amount'] > 0 ? round($line['tax'] / $line['amount'] * 100, 2) : 0,
                                number_format($line['amount'], 2, '.', ''),
                                number_format($line['tax'], 2, '.', ''),
                                number_format($line['platform_tax'], 2, '.', ''),
                            ]);
                        }
                    }
                });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function month(Request $request): Carbon
    {
        $month = (string) $request->query('month');

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) ? Carbon::parse($month.'-01')->startOfMonth() : now()->startOfMonth();
    }
}
