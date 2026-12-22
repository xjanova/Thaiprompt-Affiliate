<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Models\WalletSetting;
use App\Services\Payment\CompanyBankAccount;
use App\Services\Payment\PaymentService;
use App\Services\PaymentGatewayService;
use App\Services\Wallet\WalletSlipAutoApprover;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * 🧾 คิว "สลิปเติมเงินรอตรวจ" (2026-12-21) — บิลเติมกระเป๋าแบบโอนธนาคาร + แนบสลิป ที่ SlipOK ตัดสินเองไม่ได้
 *
 * เดิมอนุมัติได้ที่แอป SMS Checker บนมือถือเท่านั้น — หน้านี้ให้แอดมินดูสลิป + ผลตรวจ SlipOK แล้ว
 * อนุมัติ (เติมเงินผ่าน PaymentService::completePayment ครั้งเดียว) / ปฏิเสธ / สั่งตรวจซ้ำได้บนเว็บ
 * ทุกปุ่มล็อกแถวบิลแล้วเช็คซ้ำว่ายังรออยู่ (กดซ้ำ/สองคนกดพร้อมกัน/SlipOK อนุมัติไปก่อน = ไม่เติมซ้ำ)
 *
 * สิทธิ์: กลุ่ม route แอดมิน (auth + role:admin,super_admin) + ต้องมีสิทธิ์ approve_withdrawals
 *         (สิทธิ์เดียวกับหน้าคำขอถอนเงิน — ปุ่มบนหน้านี้ขยับเงินจริง)
 */
class WalletTopupSlipController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (! $request->user()?->hasPermission('approve_withdrawals')) {
                abort(403, 'คุณไม่มีสิทธิ์ตรวจสลิปเติมเงิน');
            }

            return $next($request);
        });
    }

    /**
     * รายการรอตรวจ + รายการที่โอนเกินยอด (เติมแล้ว ส่วนเกินรอแอดมินจัดการ)
     */
    public function index(Request $request, CompanyBankAccount $company)
    {
        $pending = $this->slipBills()
            ->whereIn('status', ['pending', 'processing'])
            ->with('user:id,name,email')
            ->oldest()
            ->paginate(20)
            ->withQueryString();

        // โอนเกิน: ดูเฉพาะบิลที่เติมแล้วช่วง 90 วัน (กรองใน PHP — ไม่พึ่ง JSON query ที่ต่างกันตามฐานข้อมูล)
        $overpaid = $this->slipBills()
            ->where('status', 'completed')
            ->where('created_at', '>=', now()->subDays(90))
            ->with('user:id,name,email')
            ->latest()
            ->limit(300)
            ->get()
            ->filter(fn (PaymentTransaction $t) => (float) data_get($t->metadata, 'overpay.amount', 0) >= 1
                && empty(data_get($t->metadata, 'overpay.resolved_at')))
            ->values();

        $recent = $this->slipBills()
            ->whereIn('status', ['completed', 'failed'])
            ->with('user:id,name,email')
            ->latest('updated_at')
            ->limit(15)
            ->get();

        // ยอดที่แจ้งรวมของคิวรอตรวจทั้งหมด (ไม่ใช่เฉพาะหน้าปัจจุบัน) — โชว์ในแถบตัวเลขสรุป
        $pendingSum = $this->slipBills()
            ->whereIn('status', ['pending', 'processing'])
            ->get(['id', 'amount', 'metadata'])
            ->sum(fn (PaymentTransaction $t) => (float) data_get($t->metadata, 'original_amount', $t->amount));

        return view('admin.wallet.topup-slips', [
            'tab' => in_array($request->query('tab'), ['overpaid', 'recent'], true) ? $request->query('tab') : 'pending',
            'pendingSum' => $pendingSum,
            'pending' => $pending,
            'overpaid' => $overpaid,
            'recent' => $recent,
            'companyAccount' => $company->resolve(),
            'bankTransferOn' => (bool) WalletSetting::get('bank_transfer_enabled', false),
            'autoApproveOn' => (bool) WalletSetting::get('topup_auto_approve_slip', true),
        ]);
    }

    /**
     * รูปสลิป (disk ส่วนตัว — มีชื่อ/เลขบัญชีผู้โอน ห้าม cache สาธารณะ)
     */
    public function slip(int $id)
    {
        $txn = $this->slipBills()->findOrFail($id);
        $path = (string) data_get($txn->metadata, 'slip_path', '');
        $disk = (string) data_get($txn->metadata, 'slip_disk', 'local');

        abort_if($path === '' || ! Storage::disk($disk)->exists($path), 404, 'ไม่พบรูปสลิปของบิลนี้');

        return Storage::disk($disk)->response($path, null, [
            'Content-Type' => Storage::disk($disk)->mimeType($path) ?: 'image/jpeg',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * อนุมัติ = เติมเงินเข้ากระเป๋า (ครั้งเดียว) · ระบุยอดเองได้ (เช่นสลิปโอนขาด) ไม่เกินยอดที่แจ้ง/ยอดในสลิป
     */
    public function approve(Request $request, int $id, WalletSlipAutoApprover $approver)
    {
        $txn = $this->slipBills()->findOrFail($id);
        $requested = round((float) data_get($txn->metadata, 'original_amount', $txn->amount), 2);
        $slipAmount = round((float) data_get($txn->metadata, 'slip_check.slip_amount', 0), 2);
        $max = max($requested, $slipAmount);

        $validated = $request->validate([
            'credit_amount' => 'nullable|numeric|min:1|max:'.$max,
        ], [
            'credit_amount.min' => 'ยอดเติมต้องอย่างน้อย ฿1',
            'credit_amount.max' => 'ยอดเติมต้องไม่เกิน ฿'.number_format($max, 2).' (ยอดที่แจ้งหรือยอดในสลิป)',
            'credit_amount.numeric' => 'ยอดเติมต้องเป็นตัวเลข',
        ]);
        $credit = isset($validated['credit_amount']) ? round((float) $validated['credit_amount'], 2) : $requested;
        $admin = $request->user();

        try {
            $outcome = DB::transaction(function () use ($txn, $credit, $admin, $approver) {
                $locked = PaymentTransaction::whereKey($txn->id)->lockForUpdate()->first();
                if (! $locked || $locked->isCompleted()) {
                    return 'already';
                }
                if (! in_array($locked->status, ['pending', 'processing'], true)) {
                    return 'closed';
                }

                // จองเลขอ้างอิงสลิป (ถ้า SlipOK อ่านได้) — สลิปที่ระบบอื่นใช้ไปแล้วห้ามอนุมัติซ้ำ
                if ($approver->claimFromLastCheck($locked) === 'taken') {
                    return 'taken';
                }

                $metadata = $locked->metadata ?? [];
                $metadata['original_amount'] = $credit;
                $metadata['approved_by'] = $admin->id;
                $metadata['approved_at'] = now()->toIso8601String();
                $metadata['admin_approval'] = ['by' => $admin->id, 'name' => $admin->name, 'at' => now()->toIso8601String(), 'credited_amount' => $credit];
                $metadata['requires_admin_review'] = false;
                $locked->update(['metadata' => $metadata]);

                if (! app(PaymentService::class)->completePayment($locked)) {
                    throw new \RuntimeException('completePayment returned false');
                }

                return 'approved';
            });
        } catch (\Throwable $e) {
            Log::error('Admin wallet slip approve failed', ['transaction_id' => $txn->transaction_id, 'error' => $e->getMessage()]);

            return back()->with('error', 'อนุมัติไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return match ($outcome) {
            'approved' => back()->with('success', 'อนุมัติแล้ว เติมเงิน ฿'.number_format($credit, 2).' ให้ '.str_replace(["'", '"', '\\'], '', (string) ($txn->user->name ?? 'ผู้ใช้')).' (รหัส '.$txn->transaction_id.')'),
            'already' => back()->with('info', 'บิล '.$txn->transaction_id.' เติมเงินไปแล้ว — ไม่เติมซ้ำ'),
            'taken' => back()->with('error', 'เลขอ้างอิงในสลิปนี้ถูกใช้กับรายการอื่นไปแล้ว — ไม่อนุมัติ (ตรวจสอบก่อนปฏิเสธ)'),
            default => back()->with('error', 'บิลนี้ปิดไปแล้ว อนุมัติไม่ได้'),
        };
    }

    /**
     * ปฏิเสธ (ต้องใส่เหตุผล — ลูกค้าเห็นเหตุผลนี้ในหน้าสถานะ)
     */
    public function reject(Request $request, int $id)
    {
        $txn = $this->slipBills()->findOrFail($id);
        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ], [
            'reason.required' => 'กรุณาระบุเหตุผลที่ปฏิเสธ',
            'reason.min' => 'เหตุผลสั้นเกินไป',
            'reason.max' => 'เหตุผลยาวเกิน 500 ตัวอักษร',
        ]);
        $admin = $request->user();

        $outcome = DB::transaction(function () use ($txn, $validated, $admin) {
            $locked = PaymentTransaction::whereKey($txn->id)->lockForUpdate()->first();
            if (! $locked || ! in_array($locked->status, ['pending', 'processing'], true)) {
                return $locked?->status ?? 'missing';
            }

            $metadata = $locked->metadata ?? [];
            $metadata['rejected'] = ['by' => $admin->id, 'name' => $admin->name, 'at' => now()->toIso8601String(), 'reason' => $validated['reason']];
            $metadata['requires_admin_review'] = false;
            $locked->update([
                'status' => 'failed',
                'notes' => $validated['reason'],
                'metadata' => $metadata,
            ]);

            return 'rejected';
        });

        return $outcome === 'rejected'
            ? back()->with('success', 'ปฏิเสธบิล '.$txn->transaction_id.' แล้ว')
            : back()->with('error', 'บิลนี้ไม่ได้รอตรวจแล้ว (สถานะ '.$outcome.') — ปฏิเสธไม่ได้');
    }

    /**
     * สั่งตรวจสลิปกับ SlipOK อีกรอบ (เช่น ธนาคารเพิ่งยืนยันรายการ / โควตาเพิ่งเติม) — ผ่านครบ = เติมเงินเอง
     */
    public function recheck(Request $request, int $id, WalletSlipAutoApprover $approver)
    {
        $txn = $this->slipBills()->findOrFail($id);
        $result = $approver->check($txn, 'admin', $request->user());

        $flash = $result['decision'] === WalletSlipAutoApprover::APPROVED ? 'success' : 'info';

        // layout ฝังข้อความ flash ลงสตริง JS ในเครื่องหมาย ' — ตัดอัญประกาศ/แบ็กสแลชจากข้อความของ SlipOK ออกก่อน
        $reason = str_replace(["'", '"', '\\', "\n", "\r"], ' ', $result['reason']);

        return back()->with($flash, 'ผลตรวจ SlipOK ('.$txn->transaction_id.'): '.$reason);
    }

    /**
     * ทำเครื่องหมายว่าจัดการยอดโอนเกินแล้ว (เติมเพิ่ม/คืนเงินนอกระบบเรียบร้อย)
     */
    public function resolveOverpay(Request $request, int $id)
    {
        $txn = $this->slipBills()->where('status', 'completed')->findOrFail($id);
        $request->validate(['note' => 'nullable|string|max:300']);
        $admin = $request->user();

        DB::transaction(function () use ($txn, $request, $admin) {
            $locked = PaymentTransaction::whereKey($txn->id)->lockForUpdate()->first();
            $metadata = $locked->metadata ?? [];
            if (empty($metadata['overpay']) || ! empty($metadata['overpay']['resolved_at'])) {
                return;
            }
            $metadata['overpay']['resolved_at'] = now()->toIso8601String();
            $metadata['overpay']['resolved_by'] = $admin->id;
            $metadata['overpay']['note'] = $request->input('note');
            $locked->update(['metadata' => $metadata]);
        });

        return back()->with('success', 'บันทึกว่าจัดการยอดโอนเกินของ '.$txn->transaction_id.' แล้ว');
    }

    private function slipBills()
    {
        return PaymentTransaction::query()
            ->where('type', 'wallet_topup')
            ->where('payment_method', PaymentGatewayService::BANK_SLIP_METHOD);
    }
}
