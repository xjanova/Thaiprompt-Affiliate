<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\MlmMember;
use App\Models\MlmTeamTransferRequest;
use App\Services\MlmTeamTransferService;
use App\Services\ReferralShareService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * TeamTransferController - User Dashboard
 *
 * จัดการคำขอย้ายทีมสำหรับสมาชิก
 */
class TeamTransferController extends Controller
{
    /**
     * MlmTeamTransferService instance
     */
    protected MlmTeamTransferService $transferService;

    /**
     * Constructor
     */
    public function __construct(MlmTeamTransferService $transferService)
    {
        $this->middleware('auth');
        $this->transferService = $transferService;
    }

    /**
     * แสดงรายการคำขอย้ายทีมของฉัน
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $user = Auth::user();

        // ดึงคำขอทั้งหมดของ user นี้
        $requests = MlmTeamTransferRequest::where('user_id', $user->id)
            ->with(['oldSponsor.user', 'newSponsor.user', 'approver', 'rejecter'])
            ->latest()
            ->paginate(15);

        return view('user.team-transfer.index', [
            'requests' => $requests,
            'pageTitle' => 'คำขอย้ายทีมของฉัน',
        ]);
    }

    /**
     * แสดงฟอร์มสร้างคำขอย้ายทีมใหม่
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        $user = Auth::user();

        // ตรวจสอบว่ามี MLM member หรือไม่
        if (! $user->mlmMember) {
            return redirect()
                ->route('user.dashboard')
                ->with('error', 'คุณยังไม่ได้เป็นสมาชิกสายงาน');
        }

        // ตรวจสอบว่ามีคำขอที่รออนุมัติอยู่หรือไม่
        $pendingRequest = MlmTeamTransferRequest::where('user_id', $user->id)
            ->whereIn('status', [
                MlmTeamTransferRequest::STATUS_PENDING,
                MlmTeamTransferRequest::STATUS_APPROVED,
                MlmTeamTransferRequest::STATUS_PAID,
                MlmTeamTransferRequest::STATUS_PROCESSING,
            ])
            ->first();

        if ($pendingRequest) {
            return redirect()
                ->route('user.team-transfer.show', $pendingRequest)
                ->with('warning', 'คุณมีคำขอที่รออนุมัติอยู่แล้ว');
        }

        return view('user.team-transfer.create', [
            'pageTitle' => 'ขอย้ายทีม',
            'currentSponsor' => $user->mlmMember->unilevelSponsor,
            'transferFee' => MlmTeamTransferService::transferFee(),
        ]);
    }

    /**
     * บันทึกคำขอย้ายทีมใหม่
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $user = Auth::user();

        // 🐛 (2026-11-02) ไม่ได้เป็นสมาชิก MLM แล้วยิง POST ตรง → เดิมส่ง null เข้า service = TypeError (500)
        if (! $user->mlmMember) {
            return redirect()
                ->route('user.dashboard')
                ->with('error', 'คุณยังไม่ได้เป็นสมาชิกสายงาน');
        }

        // Validate input
        $validated = $request->validate([
            'new_sponsor_code' => 'required|string|max:50',
            'reason' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            // ค้นหาแม่ทีมใหม่จาก member_code — รับรหัสแบบสั้นที่แอปแสดงด้วย (2026-12-18)
            $newSponsor = MlmMember::where('member_code', ReferralShareService::fullMemberCode($validated['new_sponsor_code']))
                ->where('status', 'active')
                ->first();

            if (! $newSponsor) {
                return back()
                    ->withInput()
                    ->with('error', 'ไม่พบรหัสแม่ทีมที่ระบุ');
            }

            // สร้างคำขอย้ายทีม
            $transferRequest = $this->transferService->createTransferRequest(
                $user->mlmMember,
                $newSponsor,
                [
                    'reason' => $validated['reason'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]
            );

            return redirect()
                ->route('user.team-transfer.show', $transferRequest)
                ->with('success', 'ส่งคำขอย้ายทีมเรียบร้อยแล้ว รอการอนุมัติจากแม่ทีมเก่า');
        } catch (\Exception $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * แสดงรายละเอียดคำขอย้ายทีม
     *
     * @return \Illuminate\View\View
     */
    public function show(MlmTeamTransferRequest $teamTransfer)
    {
        // ตรวจสอบว่าเป็นเจ้าของคำขอหรือไม่ (แปลงเป็น int ก่อนเทียบ — กันไดรเวอร์คืนค่าเป็นสตริง)
        if ((int) $teamTransfer->user_id !== (int) Auth::id()) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงคำขอนี้');
        }

        $teamTransfer->load([
            'oldSponsor.user',
            'newSponsor.user',
            'approver',
            'rejecter',
            'processor',
            'payment',
        ]);

        return view('user.team-transfer.show', [
            'request' => $teamTransfer,
            'pageTitle' => 'รายละเอียดคำขอย้ายทีม',
        ]);
    }

    /**
     * ชำระค่าธรรมเนียมการย้ายทีม
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function pay(MlmTeamTransferRequest $teamTransfer)
    {
        $user = Auth::user();

        // ตรวจสอบว่าเป็นเจ้าของคำขอหรือไม่
        if ((int) $teamTransfer->user_id !== (int) $user->id) {
            abort(403, 'คุณไม่มีสิทธิ์ดำเนินการกับคำขอนี้');
        }

        try {
            $this->transferService->payTransferFee($teamTransfer, $user);

            return redirect()
                ->route('user.team-transfer.show', $teamTransfer)
                ->with('success', 'ชำระค่าธรรมเนียมเรียบร้อยแล้ว รอ Admin ดำเนินการ');
        } catch (\Exception $e) {
            return back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * ยกเลิกคำขอย้ายทีม
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function cancel(MlmTeamTransferRequest $teamTransfer)
    {
        $user = Auth::user();

        // ตรวจสอบว่าเป็นเจ้าของคำขอหรือไม่
        if ((int) $teamTransfer->user_id !== (int) $user->id) {
            abort(403, 'คุณไม่มีสิทธิ์ดำเนินการกับคำขอนี้');
        }

        try {
            $this->transferService->cancelTransfer($teamTransfer, $user);

            return redirect()
                ->route('user.team-transfer.index')
                ->with('success', 'ยกเลิกคำขอเรียบร้อยแล้ว'.
                    ($teamTransfer->paid_at ? ' (คืนเงินเรียบร้อย)' : ''));
        } catch (\Exception $e) {
            return back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * อนุมัติคำขอย้ายทีม (สำหรับแม่ทีมเก่า)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function approve(MlmTeamTransferRequest $teamTransfer)
    {
        $user = Auth::user();

        try {
            $this->transferService->approveTransfer($teamTransfer, $user);

            return redirect()
                ->route('user.team-transfer.approvals')
                ->with('success', 'อนุมัติคำขอเรียบร้อยแล้ว');
        } catch (\Exception $e) {
            return back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * ปฏิเสธคำขอย้ายทีม (สำหรับแม่ทีมเก่า)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function reject(Request $request, MlmTeamTransferRequest $teamTransfer)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        try {
            $this->transferService->rejectTransfer(
                $teamTransfer,
                $user,
                $validated['rejection_reason']
            );

            return redirect()
                ->route('user.team-transfer.approvals')
                ->with('success', 'ปฏิเสธคำขอเรียบร้อยแล้ว');
        } catch (\Exception $e) {
            return back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * แสดงรายการคำขอที่รออนุมัติ (สำหรับแม่ทีม)
     *
     * @return \Illuminate\View\View
     */
    public function approvals()
    {
        $user = Auth::user();

        // ตรวจสอบว่ามี MLM member หรือไม่
        if (! $user->mlmMember) {
            return redirect()
                ->route('user.dashboard')
                ->with('error', 'คุณยังไม่ได้เป็นสมาชิกสายงาน');
        }

        // ดึงคำขอที่รอการอนุมัติ (ลูกทีมขอย้าย)
        $pendingApprovals = MlmTeamTransferRequest::where('old_unilevel_sponsor_id', $user->mlmMember->id)
            ->where('status', MlmTeamTransferRequest::STATUS_PENDING)
            ->with(['member.user', 'newSponsor.user'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        // คำขอที่ดำเนินการแล้ว (อนุมัติ/ปฏิเสธ)
        $processedApprovals = MlmTeamTransferRequest::where('old_unilevel_sponsor_id', $user->mlmMember->id)
            ->whereIn('status', [
                MlmTeamTransferRequest::STATUS_APPROVED,
                MlmTeamTransferRequest::STATUS_REJECTED,
                MlmTeamTransferRequest::STATUS_PAID,
                MlmTeamTransferRequest::STATUS_COMPLETED,
            ])
            ->with(['member.user', 'newSponsor.user'])
            ->latest()
            ->paginate(15, ['*'], 'processed_page')
            ->withQueryString();

        return view('user.team-transfer.approvals', [
            'pendingApprovals' => $pendingApprovals,
            'processedApprovals' => $processedApprovals,
            // เปิดแท็บ "ดำเนินการแล้ว" ค้างไว้เมื่อกดเปลี่ยนหน้าของแท็บนั้น (เดิมเด้งกลับแท็บแรกทุกครั้ง)
            'activeTab' => request()->has('processed_page') ? 'processed' : 'pending',
            'pageTitle' => 'คำขอย้ายทีมที่ต้องอนุมัติ',
        ]);
    }
}
