<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BankPayoutSetting;
use App\Models\WithdrawalPayoutBatch;
use App\Services\Payout\WithdrawalPayoutBatchService;
use App\Support\AdminErrorText;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * 🏦 โอนเงินถอนเป็นรอบด้วยไฟล์ SCB Business Anywhere (2027-01-02)
 */
class WithdrawalPayoutBatchController extends Controller
{
    public function __construct(private readonly WithdrawalPayoutBatchService $service) {}

    private function authorizeApprove(): void
    {
        abort_unless(auth()->user()?->hasPermission('approve_withdrawals'), 403, 'คุณไม่มีสิทธิ์โอนเงินถอน');
    }

    public function index()
    {
        $this->authorizeApprove();

        $rows = $this->service->candidates()->map(fn ($w) => ['w' => $w, 'check' => $this->service->check($w, auth()->user())]);
        [$ready, $blocked] = $rows->partition(fn ($row) => $row['check']['ok']);

        return view('admin.withdrawal-batches.index', [
            'ready' => $ready->values(),
            'blocked' => $blocked->values(),
            'batches' => WithdrawalPayoutBatch::with('creator:id,name')->latest('id')->paginate(15),
            'openCount' => WithdrawalPayoutBatch::where('status', WithdrawalPayoutBatch::STATUS_OPEN)->count(),
            'payerAccount' => (string) BankPayoutSetting::current()->payer_account_no,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeApprove();

        $data = $request->validate([
            'withdrawal_ids' => 'required|array|min:1|max:'.WithdrawalPayoutBatchService::MAX_ITEMS,
            'withdrawal_ids.*' => 'integer',
            'payer_account_no' => ['required', 'regex:/^\d{10}$/'],
            'value_date' => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:'.today()->addDays(30)->toDateString(),
        ], [
            'withdrawal_ids.required' => 'เลือกคำขออย่างน้อย 1 รายการ',
            'payer_account_no.required' => 'กรอกเลขบัญชี SCB ของบริษัท',
            'payer_account_no.regex' => 'เลขบัญชีบริษัทต้องเป็นตัวเลข 10 หลัก (ไม่ต้องใส่ขีด)',
            'value_date.after_or_equal' => 'วันที่โอนต้องเป็นวันนี้หรือหลังจากนี้',
            'value_date.before_or_equal' => 'วันที่โอนต้องไม่เกิน 30 วันข้างหน้า',
        ]);

        try {
            $batches = $this->service->create($data['withdrawal_ids'], auth()->user(), $data['payer_account_no'], Carbon::parse($data['value_date']));
        } catch (Exception $e) {
            return back()->withInput()->with('error', AdminErrorText::from($e));
        }

        if ($batches->count() === 1) {
            return redirect()->route('admin.withdrawal-batches.show', $batches->first())->with('success', 'สร้างไฟล์โอนแล้ว');
        }

        return redirect()->route('admin.withdrawal-batches.index')
            ->with('success', 'สร้างแล้ว '.$batches->count().' ไฟล์ แยกตามบริการโอนของ SCB ('.$batches->map->product_label->implode(', ').') ต้องอัปโหลดทุกไฟล์');
    }

    public function show(WithdrawalPayoutBatch $batch)
    {
        $this->authorizeApprove();

        return view('admin.withdrawal-batches.show', [
            'batch' => $batch->load(['payouts.withdrawalRequest', 'creator:id,name']),
            'product' => WithdrawalPayoutBatch::PRODUCTS[$batch->product],
            // ส่วนขยาย Chrome อ่านชุดนี้ไปเทียบกับไฟล์ .txt — มีเฉพาะรอบที่ดาวน์โหลดแล้วและยังรอผล
            'extensionData' => $batch->isOpen() && $batch->first_downloaded_at ? [
                'ref' => $batch->batch_ref,
                'payer' => $batch->payer_account_no,
                'total' => $batch->total_amount,
                'items' => $batch->payouts->map(fn ($p) => ['ref' => $p->partner_transaction_id, 'account' => $p->payee_account_no ?: $p->payee_proxy_id, 'amount' => $p->amount])->all(),
            ] : null,
            'firstRow' => WithdrawalPayoutBatchService::FIRST_ROW,
        ]);
    }

    public function download(WithdrawalPayoutBatch $batch)
    {
        $this->authorizeApprove();

        try {
            // สร้างไฟล์ให้ได้ก่อน แล้วค่อยจดว่าดาวน์โหลด — ไฟล์พังต้องยังยกเลิกรอบได้
            $content = $this->service->spreadsheet($batch);
            $this->service->markDownloaded($batch, auth()->user());
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="scb-'.$batch->product.'-'.$batch->batch_ref.'.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** ดาวน์โหลดส่วนขยาย Chrome ที่ใส่ไฟล์ในหน้า SCB เป็น zip ตรงรุ่นกับเว็บเสมอ */
    public function extension(): BinaryFileResponse
    {
        $this->authorizeApprove();

        $root = base_path('extensions/thaiprompt-scb-transfer');
        $path = tempnam(sys_get_temp_dir(), 'tpscb');
        $zip = new \ZipArchive;
        abort_unless(is_dir($root) && $zip->open($path, \ZipArchive::OVERWRITE) === true, 500, 'สร้างไฟล์ส่วนขยายไม่สำเร็จ');
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $zip->addFile($file->getPathname(), 'thaiprompt-scb-transfer/'.str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)));
        }
        $zip->close();

        return response()->download($path, 'thaiprompt-scb-transfer.zip')->deleteFileAfterSend();
    }

    public function results(Request $request, WithdrawalPayoutBatch $batch)
    {
        $this->authorizeApprove();

        $data = $request->validate([
            'results' => 'required|array',
            'results.*' => 'nullable|in:completed,failed',
            'note' => 'required|string|min:5|max:300',
        ], [
            'note.required' => 'กรอกเลขที่รายการหรือสิ่งที่เห็นในรายงานธนาคาร',
            'note.min' => 'กรอกสิ่งที่เห็นในรายงานธนาคารให้ชัดเจน',
        ]);

        try {
            $r = $this->service->recordResults($batch, $data['results'], auth()->user(), $data['note']);
        } catch (Exception $e) {
            return back()->withInput()->with('error', AdminErrorText::from($e));
        }

        $back = redirect()->route('admin.withdrawal-batches.show', $batch)
            ->with('success', "บันทึกผลแล้ว: โอนสำเร็จ {$r['completed']} · ไม่สำเร็จ {$r['failed']} · ยังรอผล {$r['open']} รายการ");

        return $r['errors'] === [] ? $back : $back->with('error', 'บันทึกไม่ได้ '.count($r['errors']).' รายการ — '.implode(' · ', array_slice($r['errors'], 0, 5)));
    }

    public function cancel(WithdrawalPayoutBatch $batch)
    {
        $this->authorizeApprove();

        try {
            $this->service->cancel($batch, auth()->user());
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }

        return redirect()->route('admin.withdrawal-batches.index')->with('success', 'ยกเลิกไฟล์แล้ว คำขอทุกรายการกลับไปรอโอน');
    }
}
