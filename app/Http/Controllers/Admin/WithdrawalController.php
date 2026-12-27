<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BankPayoutSetting;
use App\Models\WithdrawalPayout;
use App\Models\WithdrawalRequest;
use App\Services\DebtCollectionService;
use App\Services\Payout\WithdrawalPayoutService;
use App\Services\PayoutAccountVerificationService;
use App\Services\WithdrawalService;
use App\Support\AdminErrorText;
use App\Support\TableSort;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class WithdrawalController extends Controller
{
    protected $withdrawalService;

    public function __construct(WithdrawalService $withdrawalService)
    {
        $this->withdrawalService = $withdrawalService;
    }

    /**
     * Display all withdrawal requests
     */
    public function index(Request $request)
    {
        $filters = [
            'status' => $request->input('status'),
            'user_id' => $request->input('user_id'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'payment_type' => $request->input('payment_type'),
            'wallet_type' => $request->input('wallet_type'),
            // ถึงวันโอนแล้วและยังไม่ได้โอน
            'due' => $request->boolean('due') ? 1 : null,
        ];

        $sort = TableSort::from($request, [
            'created' => ['วันที่ขอ', 'created_at', 'date'],
            'amount' => ['ยอดถอน', 'amount', 'number'],
            'net' => ['ยอดสุทธิ', 'net_amount', 'number'],
            'payout' => ['รอบโอน', 'payout_date', 'date'],
        ], '-created');

        $withdrawals = $this->withdrawalService->getAllWithdrawals($filters, 20, $sort);

        $stats = [
            'pending_count' => WithdrawalRequest::pending()->count(),
            'pending_amount' => WithdrawalRequest::pending()->sum('amount'),
            'approved_today' => WithdrawalRequest::approved()->whereDate('approved_at', today())->count(),
            'completed_today' => WithdrawalRequest::completed()->whereDate('transfer_completed_at', today())->count(),
        ];

        $statusCounts = $this->statusCounts();

        return view('admin.withdrawals.index', compact('withdrawals', 'filters', 'sort', 'stats', 'statusCounts'));
    }

    /**
     * Display pending withdrawal requests
     */
    public function pending()
    {
        $withdrawals = $this->withdrawalService->getPendingWithdrawals(20);

        // สรุปทั้งคิว (ไม่ใช่เฉพาะหน้าที่เปิด)
        $summary = [
            'count' => $withdrawals->total(),
            'net' => (float) WithdrawalRequest::pending()->sum('net_amount'),
            'due' => WithdrawalRequest::open()->due()->count(),
            'unverified' => WithdrawalRequest::pending()->whereDoesntHave('paymentMethod', fn ($q) => $q->where('is_verified', true)->whereNull('deleted_at'))->count(),
        ];
        $statusCounts = $this->statusCounts();

        $blocked = $this->blockedReasons($withdrawals->getCollection());

        return view('admin.withdrawals.pending', compact('withdrawals', 'summary', 'statusCounts', 'blocked'));
    }

    /**
     * เหตุผลที่กฎฝั่งเซิร์ฟเวอร์ (WithdrawalService::approveWithdrawal) จะไม่ให้อนุมัติ → ปิดปุ่มไว้ก่อน ไม่ต้องกดแล้วเจอ error
     *
     * @return array<int, string>
     */
    private function blockedReasons(\Illuminate\Support\Collection $withdrawals): array
    {
        $debtors = $withdrawals->pluck('user_id')->unique()->filter(fn ($userId) => DebtCollectionService::hasActiveDebt((int) $userId));

        return $withdrawals->mapWithKeys(fn ($w) => [$w->id => match (true) {
            (int) $w->user_id === (int) auth()->id() => 'เป็นคำขอของคุณเอง ต้องให้แอดมินคนอื่นอนุมัติ',
            $debtors->contains($w->user_id) => 'ผู้ใช้มียอดค้างชำระ อนุมัติไม่ได้ ให้ปฏิเสธเพื่อคืนเงินเข้ากระเป๋า',
            default => PayoutAccountVerificationService::approvalBlockedReason($w->paymentMethod, $w),
        }])->filter()->all();
    }

    /**
     * จำนวนคำขอแยกตามสถานะ (ป้ายบนแท็บ)
     *
     * @return array<string, int>
     */
    private function statusCounts(): array
    {
        return WithdrawalRequest::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * หลังอนุมัติ/ปฏิเสธ: กดมาจากหน้าคิว (return=queue) กลับไปทำรายการถัดไป ไม่งั้นไปหน้ารายละเอียด
     */
    private function afterDecision(Request $request, $id)
    {
        return $request->input('return') === 'queue'
            ? redirect()->route('admin.withdrawals.pending')
            : redirect()->route('admin.withdrawals.show', $id);
    }

    /**
     * Show withdrawal request details
     */
    public function show($id)
    {
        $withdrawal = WithdrawalRequest::with(['user', 'wallet', 'paymentMethod', 'approvedBy', 'rejectedBy'])
            ->findOrFail($id);

        // 🏦 (2026-12-21) การโอนผ่าน SCB API ของคำขอนี้ (ล่าสุดก่อน)
        $bankPayouts = WithdrawalPayout::where('withdrawal_request_id', $withdrawal->id)->latest('id')->get();
        $bankPayoutSettings = BankPayoutSetting::current();
        $bankPayoutStuckMinutes = WithdrawalPayoutService::STUCK_MINUTES;

        $approveBlocked = $withdrawal->isPending() ? ($this->blockedReasons(collect([$withdrawal]))[$withdrawal->id] ?? null) : null;

        return view('admin.withdrawals.show', compact('withdrawal', 'approveBlocked', 'bankPayouts', 'bankPayoutSettings', 'bankPayoutStuckMinutes'));
    }

    /**
     * Approve withdrawal request
     */
    public function approve(Request $request, $id)
    {
        if (! auth()->user()->hasPermission('approve_withdrawals')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์อนุมัติคำขอถอนเงิน');
        }

        try {
            $withdrawal = WithdrawalRequest::findOrFail($id);
            $this->withdrawalService->approveWithdrawal($withdrawal, auth()->user());

            return $this->afterDecision($request, $id)
                ->with('success', 'อนุมัติคำขอถอนเงินเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Reject withdrawal request
     */
    public function reject(Request $request, $id)
    {
        if (! auth()->user()->hasPermission('approve_withdrawals')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ปฏิเสธคำขอถอนเงิน');
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        try {
            $withdrawal = WithdrawalRequest::findOrFail($id);
            $this->withdrawalService->rejectWithdrawal(
                $withdrawal,
                auth()->user(),
                $request->rejection_reason
            );

            return $this->afterDecision($request, $id)
                ->with('success', 'ปฏิเสธคำขอถอนเงินเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Complete withdrawal with transfer slip
     */
    public function complete(Request $request, $id)
    {
        if (! auth()->user()->hasPermission('approve_withdrawals')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ดำเนินการนี้');
        }

        $request->validate([
            'transfer_slip' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
            'transfer_note' => 'nullable|string|max:500',
        ]);

        try {
            $withdrawal = WithdrawalRequest::findOrFail($id);
            $this->withdrawalService->completeWithdrawal(
                $withdrawal,
                auth()->user(),
                $request->file('transfer_slip'),
                $request->transfer_note
            );

            return redirect()->route('admin.withdrawals.show', $id)
                ->with('success', 'ดำเนินการโอนเงินเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * 🏦 (2026-12-21) สั่งโอนคำขอที่อนุมัติแล้วผ่าน SCB API (ปุ่มในหน้าคำขอ — ใช้เมื่อปิดโอนอัตโนมัติ / เกินเพดาน / รอบก่อนล้ม)
     */
    public function bankPayout(Request $request, $id, WithdrawalPayoutService $payouts)
    {
        if (! auth()->user()->hasPermission('approve_withdrawals')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ดำเนินการนี้');
        }

        $lock = Cache::lock('admin-bank-payout:'.(int) $id, 30);
        if (! $lock->get()) {
            return redirect()->back()->with('error', 'กำลังสั่งโอนรายการนี้อยู่ กรุณารอสักครู่');
        }

        try {
            $withdrawal = WithdrawalRequest::findOrFail($id);
            $payout = $payouts->start($withdrawal, 'manual', auth()->user());

            $flash = match (true) {
                $payout->isCompleted() && $payout->isSandbox() => ['success', 'ทดสอบกับ SCB Sandbox สำเร็จ · ไม่มีเงินออกจริง คำขอนี้ยังรอโอน'],
                $payout->isCompleted() => ['success', 'โอนผ่าน SCB สำเร็จ · เลขอ้างอิง '.$payout->partner_transaction_id],
                $payout->isFailed() => ['error', 'โอนผ่าน SCB ไม่สำเร็จ: '.$payout->error_message],
                default => ['success', 'ส่งคำสั่งโอนแล้ว กำลังรอผลจากธนาคาร (ระบบจะเช็กสถานะให้ทุก 5 นาที)'],
            };

            return redirect()->route('admin.withdrawals.show', $id)->with($flash[0], $flash[1]);
        } catch (Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        } finally {
            $lock->release();
        }
    }

    /**
     * 🏦 ถามสถานะการโอนกับ SCB ตอนนี้เลย (ไม่ต้องรอรอบ 5 นาที)
     */
    public function bankPayoutReconcile($id, $payoutId, WithdrawalPayoutService $payouts)
    {
        if (! auth()->user()->hasPermission('approve_withdrawals')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ดำเนินการนี้');
        }

        $payout = WithdrawalPayout::where('withdrawal_request_id', $id)->findOrFail($payoutId);
        $payout = $payouts->reconcile($payout);

        return redirect()->route('admin.withdrawals.show', $id)->with(
            $payout->isFailed() ? 'error' : 'success',
            'สถานะล่าสุด: '.$payout->status_label.($payout->error_message ? ' — '.$payout->error_message : '')
        );
    }

    /**
     * 🏦 ปิดผลการโอนเอง — เมื่อธนาคารไม่ตอบสถานะเกิน 60 นาที (แอดมินตรวจรายการเดินบัญชีบริษัทก่อน)
     */
    public function bankPayoutResolve(Request $request, $id, $payoutId, WithdrawalPayoutService $payouts)
    {
        if (! auth()->user()->hasPermission('approve_withdrawals')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ดำเนินการนี้');
        }

        $validated = $request->validate([
            'outcome' => 'required|in:completed,failed',
            'note' => 'required|string|min:5|max:300',
        ], [
            'note.required' => 'กรุณาระบุสิ่งที่ตรวจพบในรายการเดินบัญชี',
            'note.min' => 'กรุณาระบุสิ่งที่ตรวจพบให้ชัดเจน',
        ]);

        try {
            $payout = WithdrawalPayout::where('withdrawal_request_id', $id)->findOrFail($payoutId);
            $payouts->resolveManually($payout, $validated['outcome'], auth()->user(), $validated['note']);

            return redirect()->route('admin.withdrawals.show', $id)->with('success', 'ปิดผลการโอนเรียบร้อย');
        } catch (Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Batch approve withdrawals
     */
    public function batchApprove(Request $request)
    {
        if (! auth()->user()->hasPermission('approve_withdrawals')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์อนุมัติคำขอถอนเงิน');
        }

        $request->validate([
            'withdrawal_ids' => 'required|array',
            'withdrawal_ids.*' => 'exists:withdrawal_requests,id',
        ]);

        $successCount = 0;
        $failures = [];

        foreach ($request->withdrawal_ids as $id) {
            $withdrawal = WithdrawalRequest::find($id);
            try {
                if ($withdrawal && $withdrawal->isPending()) {
                    $this->withdrawalService->approveWithdrawal($withdrawal, auth()->user());
                    $successCount++;
                }
            } catch (Exception $e) {
                // แสดงเหตุผลให้แอดมินเห็น (เช่น ผู้ใช้มียอดค้างชำระ) แทนที่จะบอกแค่จำนวนที่ล้มเหลว
                $failures[] = ($withdrawal?->request_id ?? "#{$id}").': '.AdminErrorText::from($e);
            }
        }

        $message = "อนุมัติสำเร็จ {$successCount} รายการ";
        if ($failures !== []) {
            return redirect()->back()
                ->with('success', $message)
                ->with('error', 'อนุมัติไม่ได้ '.count($failures).' รายการ — '.implode(' · ', array_slice($failures, 0, 5)));
        }

        return redirect()->back()->with('success', $message);
    }
}
