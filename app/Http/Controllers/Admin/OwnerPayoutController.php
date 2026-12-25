<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OwnerPayout;
use App\Services\RentalService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 💸 คำขอถอนรายได้ของเจ้าของบอท: แอดมินโอนเงินเอง แล้วกด "โอนแล้ว" หรือ "ยกเลิก" พร้อมเหตุผล
 *
 * สิทธิ์: กลุ่ม route แอดมิน (auth + role:admin,super_admin) + ต้องมีสิทธิ์ approve_withdrawals
 *         (สิทธิ์เดียวกับหน้าคำขอถอนเงิน ใช้ทั้งหน้าเพราะแสดงเลขบัญชีเต็ม)
 */
class OwnerPayoutController extends Controller
{
    public function __construct(private RentalService $rentals)
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()->hasPermission('approve_withdrawals'), 403, 'คุณไม่มีสิทธิ์จัดการคำขอถอนเงิน');

            return $next($request);
        });
    }

    /**
     * รายการคำขอตามสถานะ (ไม่ระบุ = รอโอน, all = ทุกสถานะ)
     */
    public function index(Request $request): View
    {
        $status = $request->input('status');
        if (! in_array($status, ['all', ...array_keys(OwnerPayout::STATUSES)], true)) {
            $status = 'processing';
        }

        $payouts = OwnerPayout::with(['owner', 'reviewer:id,name'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            // คิวรอโอน: มาก่อนได้ก่อน · นอกนั้นล่าสุดขึ้นก่อน
            ->orderBy('id', $status === 'processing' ? 'asc' : 'desc')
            ->paginate(20)
            ->withQueryString();

        $totals = OwnerPayout::selectRaw('status, COUNT(*) as items, SUM(amount - tax) as net, SUM(tax) as tax')
            ->groupBy('status')->get()->keyBy('status');

        return view('admin.owner-payouts.index', compact('payouts', 'status', 'totals'));
    }

    /**
     * โอนเงินให้เจ้าของบอทแล้ว
     */
    public function paid(Request $request, OwnerPayout $payout): RedirectResponse
    {
        return $this->review(fn () => $this->rentals->markPayoutPaid($payout, $request->user()), "บันทึกว่าโอนคำขอ #{$payout->id} แล้ว");
    }

    /**
     * ยกเลิกคำขอ ยอดกลับไปถอนได้
     */
    public function cancel(Request $request, OwnerPayout $payout): RedirectResponse
    {
        $reason = $request->validate(
            ['cancel_reason' => 'required|string|max:500'],
            ['cancel_reason.*' => 'กรุณาระบุเหตุผลที่ยกเลิก ไม่เกิน 500 ตัวอักษร'],
        )['cancel_reason'];

        return $this->review(fn () => $this->rentals->cancelPayout($payout, $request->user(), $reason), "ยกเลิกคำขอ #{$payout->id} แล้ว ยอดกลับไปให้เจ้าของบอทถอนได้");
    }

    /**
     * ตัดสินแล้วกลับไปหน้าเดิมพร้อมข้อความที่ตรงกับผลจริง
     */
    private function review(callable $decide, string $success): RedirectResponse
    {
        try {
            $decide();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }
}
