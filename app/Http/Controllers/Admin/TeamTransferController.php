<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmTeamTransferRequest;
use App\Services\MlmTeamTransferService;
use App\Support\BoardVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * TeamTransferController - Admin Panel
 *
 * จัดการคำขอย้ายทีมสำหรับ Admin
 *
 * การย้ายทีม = ย้ายผู้แนะนำในผังผู้บริโภค (unilevel_sponsor_id) + ผัง Binary ถ้าเปิดใช้
 * ไม่แตะผังผู้บริหาร (management_sponsor_id) — หน้าจอต้องไม่บอกว่าผังผู้บริหารย้ายตาม
 *
 * (2026-12-18) หน้าย้ายมาธีม V4:
 *   - ส่ง $binaryEnabled ให้หน้า show/edit/direct → ส่วน Binary แสดงเฉพาะเมื่อเปิด binary_enabled
 *   - 🐛 ค้นหาในหน้ารายการ: orWhereHas หลุดออกนอกตัวกรองสถานะ → ห่อด้วยวงเล็บ
 *   - 🐛 sort_by/sort_dir จาก query ส่งตรงเข้า orderBy → จำกัดเฉพาะคอลัมน์ที่อนุญาต
 *   - 🐛 สถิติ: วันที่สิ้นสุดตัดคำขอของวันนั้นทิ้งทั้งวัน (รวม "วันนี้") → นับถึงสิ้นวัน
 *   - 🐛 ประวัติ: ตัวเลขสรุปนับเฉพาะ 20 แถวของหน้าปัจจุบัน → นับทั้งหมดของสมาชิก
 *   - 🐛 ย้ายสำเร็จแต่ผู้แนะนำใหม่ไม่มีบัญชีผู้ใช้ → ข้อความสรุปพัง ขึ้นว่าผิดพลาดทั้งที่ย้ายไปแล้ว
 *   - error ฐานข้อมูลไม่แสดงดิบบนหน้าจอ (บันทึก log แทน)
 */
class TeamTransferController extends Controller
{
    /**
     * คอลัมน์ที่อนุญาตให้เรียงในหน้ารายการ
     */
    private const SORTABLE = ['created_at', 'id', 'status', 'transfer_fee', 'paid_at', 'processed_at'];

    /**
     * MlmTeamTransferService instance
     */
    protected MlmTeamTransferService $transferService;

    /**
     * Constructor
     */
    public function __construct(MlmTeamTransferService $transferService)
    {
        $this->middleware(['auth', 'role:admin']);
        $this->transferService = $transferService;
    }

    /**
     * แสดงรายการคำขอย้ายทีมทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $query = MlmTeamTransferRequest::with([
            'user',
            'member',
            'oldSponsor.user',
            'newSponsor.user',
        ]);

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // ค้นหาชื่อ / อีเมล / รหัสสมาชิก
        // 🐛 แก้: ห่อด้วยวงเล็บ — เดิม orWhereHas อยู่นอกวงเล็บ ทำให้ตัวกรองสถานะหลุดเมื่อค้นด้วยรหัสสมาชิก
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($u) use ($search) {
                    $u->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('member', function ($m) use ($search) {
                    $m->where('member_code', 'like', "%{$search}%");
                });
            });
        }

        // เรียงลำดับ — รับเฉพาะคอลัมน์ที่อนุญาต (เดิมส่งค่าจาก query ตรงเข้า orderBy)
        $sortBy = in_array($request->input('sort_by'), self::SORTABLE, true) ? $request->input('sort_by') : 'created_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir)->orderBy('id', $sortDir);

        $requests = $query->paginate(20)->withQueryString();

        // สถิติ
        $stats = [
            'total' => MlmTeamTransferRequest::count(),
            'pending' => MlmTeamTransferRequest::where('status', MlmTeamTransferRequest::STATUS_PENDING)->count(),
            'approved' => MlmTeamTransferRequest::where('status', MlmTeamTransferRequest::STATUS_APPROVED)->count(),
            'paid' => MlmTeamTransferRequest::where('status', MlmTeamTransferRequest::STATUS_PAID)->count(),
            'processing' => MlmTeamTransferRequest::where('status', MlmTeamTransferRequest::STATUS_PROCESSING)->count(),
            'completed' => MlmTeamTransferRequest::where('status', MlmTeamTransferRequest::STATUS_COMPLETED)->count(),
            'rejected' => MlmTeamTransferRequest::where('status', MlmTeamTransferRequest::STATUS_REJECTED)->count(),
            'cancelled' => MlmTeamTransferRequest::where('status', MlmTeamTransferRequest::STATUS_CANCELLED)->count(),
        ];

        return view('admin.team-transfer.index', [
            'requests' => $requests,
            'stats' => $stats,
            'pageTitle' => 'จัดการคำขอย้ายทีม',
        ]);
    }

    /**
     * แสดงรายละเอียดคำขอย้ายทีม
     *
     * @return \Illuminate\View\View
     */
    public function show(MlmTeamTransferRequest $teamTransfer)
    {
        $teamTransfer->load([
            'user',
            'member',
            'oldSponsor.user',
            'newSponsor.user',
            'oldBinaryParent.user',
            'newBinaryParent.user',
            'approver',
            'rejecter',
            'processor',
            'payment',
        ]);

        return view('admin.team-transfer.show', [
            'request' => $teamTransfer,
            'binaryEnabled' => $this->binaryEnabled(),
            'pageTitle' => 'รายละเอียดคำขอย้ายทีม #'.$teamTransfer->id,
        ]);
    }

    /**
     * แสดงฟอร์มดำเนินการย้ายทีม
     *
     * @return \Illuminate\View\View
     */
    public function edit(MlmTeamTransferRequest $teamTransfer)
    {
        // ตรวจสอบว่าสามารถดำเนินการได้หรือไม่
        if (! $teamTransfer->canBeProcessed()) {
            return redirect()
                ->route('admin.team-transfer.show', $teamTransfer)
                ->with('error', 'ไม่สามารถดำเนินการคำขอนี้ได้');
        }

        $binaryEnabled = $this->binaryEnabled();

        // member.unilevelSponsor = แม่ทีมปัจจุบันในผังผู้บริโภค (เทียบกับแม่ทีมเดิมในคำขอ ว่าเปลี่ยนไปหรือยัง)
        $teamTransfer->load(array_merge([
            'user',
            'member.unilevelSponsor.user',
            'oldSponsor.user',
            'newSponsor.user',
        ], $binaryEnabled ? ['oldBinaryParent.user', 'newBinaryParent.user'] : []));

        return view('admin.team-transfer.edit', [
            'request' => $teamTransfer,
            'binaryEnabled' => $binaryEnabled,
            'pageTitle' => 'ดำเนินการย้ายทีม #'.$teamTransfer->id,
        ]);
    }

    /**
     * ดำเนินการย้ายทีม
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function process(Request $request, MlmTeamTransferRequest $teamTransfer)
    {
        $validated = $request->validate([
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        try {
            $admin = Auth::user();

            $this->transferService->processTransfer(
                $teamTransfer,
                $admin,
                $validated['admin_notes'] ?? null
            );

            return redirect()
                ->route('admin.team-transfer.show', $teamTransfer)
                ->with('success', 'ดำเนินการย้ายทีมเรียบร้อยแล้ว');
        } catch (\Throwable $e) {
            return back()
                ->withInput()
                ->with('error', $this->errorMessage($e, 'ดำเนินการย้ายทีมไม่สำเร็จ'));
        }
    }

    /**
     * ลบคำขอย้ายทีม (Soft Delete)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(MlmTeamTransferRequest $teamTransfer)
    {
        // ตรวจสอบว่าสามารถลบได้หรือไม่
        if (in_array($teamTransfer->status, [
            MlmTeamTransferRequest::STATUS_PROCESSING,
            MlmTeamTransferRequest::STATUS_COMPLETED,
        ])) {
            return back()
                ->with('error', 'ไม่สามารถลบคำขอที่กำลังดำเนินการหรือเสร็จสิ้นแล้ว');
        }

        $teamTransfer->delete();

        return redirect()
            ->route('admin.team-transfer.index')
            ->with('success', 'ลบคำขอเรียบร้อยแล้ว');
    }

    /**
     * Restore คำขอย้ายทีมที่ถูกลบ
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function restore($id)
    {
        $teamTransfer = MlmTeamTransferRequest::withTrashed()->findOrFail($id);
        $teamTransfer->restore();

        return redirect()
            ->route('admin.team-transfer.show', $teamTransfer)
            ->with('success', 'กู้คืนคำขอเรียบร้อยแล้ว');
    }

    /**
     * ดูประวัติการย้ายทีมของสมาชิก
     *
     * @param  int  $memberId
     * @return \Illuminate\View\View
     */
    public function history($memberId)
    {
        // สมาชิกเจ้าของประวัติ (อาจถูกลบไปแล้ว → null แต่ยังดูประวัติได้)
        $member = MlmMember::with(['user', 'unilevelSponsor.user'])->find($memberId);

        $requests = MlmTeamTransferRequest::where('mlm_member_id', $memberId)
            ->with([
                'oldSponsor.user',
                'newSponsor.user',
                'approver',
                'processor',
            ])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        // 🐛 แก้: ตัวเลขสรุปเดิมนับจาก 20 แถวของหน้าปัจจุบัน → นับทุกคำขอของสมาชิกนี้
        $statusCounts = MlmTeamTransferRequest::where('mlm_member_id', $memberId)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return view('admin.team-transfer.history', [
            'requests' => $requests,
            'member' => $member,
            'statusCounts' => $statusCounts,
            'pageTitle' => 'ประวัติการย้ายทีม',
        ]);
    }

    /**
     * Export รายงานคำขอย้ายทีม
     *
     * @return \Illuminate\Http\Response
     */
    public function export(Request $request)
    {
        // TODO: Implement export functionality (CSV/Excel)
        return back()->with('info', 'ฟีเจอร์ Export กำลังพัฒนา');
    }

    /**
     * สถิติการย้ายทีม
     *
     * @return \Illuminate\View\View
     */
    public function statistics(Request $request)
    {
        // วันที่ผิดรูปแบบ → ใช้ค่าเริ่มต้น (เดิมส่งสตริงดิบเข้า query) · เริ่มหลังสิ้นสุด → สลับให้
        $start = $this->parseDate($request->input('start_date')) ?? now()->subMonth();
        $end = $this->parseDate($request->input('end_date')) ?? now();
        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        // 🐛 แก้: เดิม whereBetween กับวันที่ล้วน ("2026-12-18" = 00:00) ตัดคำขอของวันสุดท้ายทิ้งทั้งวัน
        $range = [$start->copy()->startOfDay(), $end->copy()->endOfDay()];

        // สถิติตามสถานะ
        $byStatus = MlmTeamTransferRequest::selectRaw('status, COUNT(*) as count')
            ->whereBetween('created_at', $range)
            ->groupBy('status')
            ->get();

        // สถิติรายวัน
        $byDate = MlmTeamTransferRequest::selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->whereBetween('created_at', $range)
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Top sponsors (แม่ทีมที่มีลูกทีมย้ายออกมากที่สุด) — นับคำขอทุกสถานะ
        $topLosing = BoardVisibility::excludeMembers(MlmTeamTransferRequest::query(), 'old_unilevel_sponsor_id')
            ->selectRaw('old_unilevel_sponsor_id, COUNT(*) as count')
            ->whereNotNull('old_unilevel_sponsor_id')
            ->whereBetween('created_at', $range)
            ->groupBy('old_unilevel_sponsor_id')
            ->orderByDesc('count')
            ->limit(10)
            ->with('oldSponsor.user')
            ->get();

        // Top sponsors (แม่ทีมที่มีลูกทีมย้ายเข้ามากที่สุด) — นับเฉพาะที่ย้ายสำเร็จ
        $topGaining = BoardVisibility::excludeMembers(MlmTeamTransferRequest::query(), 'new_unilevel_sponsor_id')
            ->selectRaw('new_unilevel_sponsor_id, COUNT(*) as count')
            ->where('status', MlmTeamTransferRequest::STATUS_COMPLETED)
            ->whereNotNull('new_unilevel_sponsor_id')
            ->whereBetween('created_at', $range)
            ->groupBy('new_unilevel_sponsor_id')
            ->orderByDesc('count')
            ->limit(10)
            ->with('newSponsor.user')
            ->get();

        return view('admin.team-transfer.statistics', [
            'byStatus' => $byStatus,
            'byDate' => $byDate,
            'topLosing' => $topLosing,
            'topGaining' => $topGaining,
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'pageTitle' => 'สถิติการย้ายทีม',
        ]);
    }

    // ============================================
    // Admin Direct Transfer Methods
    // ย้ายทีมโดยตรง - ผังผู้บริโภค (Unilevel) + Binary เมื่อเปิดใช้
    // ============================================

    /**
     * แสดงฟอร์มย้ายทีมโดยตรง (Admin Direct Transfer)
     *
     * เลือกสมาชิกไว้ก่อนได้ด้วย ?member_id= · ส่งไม่ผ่าน (validate/service) แล้วกลับมา
     * ระบบเติมสมาชิก แม่ทีมใหม่ (และ Binary) ที่เลือกไว้จาก old input ให้ ไม่ต้องค้นใหม่
     *
     * @return \Illuminate\View\View
     */
    public function directTransferForm(Request $request)
    {
        $binaryEnabled = $this->binaryEnabled();
        $relations = $binaryEnabled ? ['user', 'unilevelSponsor.user', 'binaryParent.user'] : ['user', 'unilevelSponsor.user'];

        // หาสมาชิกตาม id แล้วแปลงเป็นข้อมูลชุดเดียวกับ API ค้นหา (null ถ้าไม่ระบุ/ไม่พบ)
        $pick = function ($id) use ($relations, $binaryEnabled) {
            if (! is_numeric($id)) {
                return null;
            }
            $member = MlmMember::with($relations)->find((int) $id);

            return $member ? $this->memberPayload($member, $binaryEnabled) : null;
        };

        return view('admin.team-transfer.direct', [
            'binaryEnabled' => $binaryEnabled,
            'picked' => [
                'member' => $pick($request->old('member_id', $request->query('member_id'))),
                'sponsor' => $pick($request->old('new_unilevel_sponsor_id')),
                'binaryParent' => $binaryEnabled ? $pick($request->old('new_binary_parent_id')) : null,
                'binaryPosition' => $binaryEnabled ? $request->old('new_binary_position') : null,
                // ค่าเริ่มต้นของสวิตช์ (ใช้เฉพาะตอนเปิด Binary — ปิด Binary แล้วย้ายผังผู้บริโภคเสมอ)
                'moveConsumer' => $request->old('member_id') === null || (bool) $request->old('transfer_unilevel'),
                'moveBinary' => $binaryEnabled && (bool) $request->old('transfer_binary'),
            ],
            'pageTitle' => 'ย้ายทีมสายงานโดยตรง',
        ]);
    }

    /**
     * ดำเนินการย้ายทีมโดยตรง (Admin Direct Transfer)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function directTransferProcess(Request $request)
    {
        $binaryEnabled = $this->binaryEnabled();

        // Validate request
        $validated = $request->validate([
            'member_id' => 'required|exists:mlm_members,id',
            'transfer_unilevel' => 'nullable|boolean',
            'new_unilevel_sponsor_id' => 'nullable|required_if:transfer_unilevel,1|exists:mlm_members,id',
            'transfer_binary' => 'nullable|boolean',
            'new_binary_parent_id' => 'nullable|required_if:transfer_binary,1|exists:mlm_members,id',
            'new_binary_position' => 'nullable|required_if:transfer_binary,1|in:left,right',
            'admin_notes' => 'nullable|string|max:1000',
        ], [
            'member_id.required' => 'กรุณาเลือกสมาชิกที่ต้องการย้าย',
            'member_id.exists' => 'ไม่พบสมาชิกที่เลือก',
            'new_unilevel_sponsor_id.required_if' => 'กรุณาเลือกแม่ทีมใหม่ในผังผู้บริโภค',
            'new_unilevel_sponsor_id.exists' => 'ไม่พบแม่ทีมใหม่ที่เลือก',
            'new_binary_parent_id.required_if' => 'กรุณาเลือกแม่ทีมใหม่ในผัง Binary',
            'new_binary_parent_id.exists' => 'ไม่พบแม่ทีม Binary ที่เลือก',
            'new_binary_position.required_if' => 'กรุณาเลือกขาซ้ายหรือขาขวาในผัง Binary',
            'new_binary_position.in' => 'ตำแหน่งในผัง Binary ไม่ถูกต้อง',
            'admin_notes.max' => 'หมายเหตุยาวได้ไม่เกิน 1,000 ตัวอักษร',
        ]);

        // ตรวจสอบว่าเลือกย้ายอย่างน้อย 1 ผัง · ปิด Binary อยู่ → ไม่ย้ายผัง Binary แม้มีค่าส่งมา
        $transferUnilevel = $request->boolean('transfer_unilevel');
        $transferBinary = $binaryEnabled && $request->boolean('transfer_binary');

        if (! $transferUnilevel && ! $transferBinary) {
            return back()
                ->withInput()
                ->with('error', $binaryEnabled
                    ? 'กรุณาเลือกอย่างน้อย 1 อย่าง: ย้ายในผังผู้บริโภค หรือย้ายในผัง Binary'
                    : 'กรุณาเลือกแม่ทีมใหม่ในผังผู้บริโภค');
        }

        try {
            $member = MlmMember::findOrFail($validated['member_id']);
            $admin = Auth::user();

            // เตรียมข้อมูลการย้าย
            $transferData = [
                'admin_notes' => $validated['admin_notes'] ?? null,
            ];

            if ($transferUnilevel && ! empty($validated['new_unilevel_sponsor_id'])) {
                $transferData['new_unilevel_sponsor_id'] = $validated['new_unilevel_sponsor_id'];
            }

            if ($transferBinary && ! empty($validated['new_binary_parent_id'])) {
                $transferData['new_binary_parent_id'] = $validated['new_binary_parent_id'];
                $transferData['new_binary_position'] = $validated['new_binary_position'];
            }

            // เรียกใช้ service
            $results = $this->transferService->adminDirectTransfer($member, $transferData, $admin);

            // สร้างข้อความสรุป
            // 🐛 แก้: เดิม $newSponsor->user->name พังเมื่อแม่ทีมไม่มีบัญชีผู้ใช้ → ขึ้น error ทั้งที่ย้ายสำเร็จแล้ว
            $label = function ($id) {
                $target = $id ? MlmMember::with('user')->find($id) : null;

                return $target ? ($target->user?->name ?: $target->member_code) : '-';
            };
            $messages = [];
            if ($results['unilevel_transferred']) {
                $messages[] = 'ผังผู้บริโภค: อยู่ใต้ '.$label($results['new_data']['unilevel_sponsor_id']).' แล้ว';
            }
            if ($results['binary_transferred']) {
                $positionLabel = $results['new_data']['binary_position'] === 'left' ? 'ซ้าย' : 'ขวา';
                $messages[] = 'ผัง Binary: อยู่ใต้ '.$label($results['new_data']['binary_parent_id']).' ขา'.$positionLabel.' แล้ว';
            }

            return redirect()
                ->route('admin.team-transfer.direct')
                ->with('success', 'ย้ายทีม '.($member->user?->name ?: $member->member_code).' สำเร็จ · '.implode(' · ', $messages));

        } catch (\Throwable $e) {
            return back()
                ->withInput()
                ->with('error', $this->errorMessage($e, 'ย้ายทีมไม่สำเร็จ'));
        }
    }

    /**
     * API: ค้นหาสมาชิกสำหรับ autocomplete
     *
     * คืนข้อมูลชุดเดิม (id, member_code, user_name, user_email, display) + ระดับสมาชิก
     * และแม่ทีมปัจจุบันในผังผู้บริโภค (+ ผัง Binary เมื่อเปิดใช้) ให้หน้าย้ายทีมแสดง "ย้ายจาก → ไป" ได้
     */
    public function searchMembersApi(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $excludeId = $request->integer('exclude_id') ?: null;

        // mb_strlen: ภาษาไทย 1 ตัว = 3 ไบต์ (strlen เดิมปล่อยให้ค้นด้วยอักษรตัวเดียว)
        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }

        $binaryEnabled = $this->binaryEnabled();

        $members = $this->transferService->searchMembersForTransfer($search, $excludeId);
        $members->load($binaryEnabled ? ['unilevelSponsor.user', 'binaryParent.user'] : ['unilevelSponsor.user']);

        return response()->json(
            $members->map(fn (MlmMember $member) => $this->memberPayload($member, $binaryEnabled))->values()
        );
    }

    /**
     * API: ดึงตำแหน่ง Binary ที่ว่างของสมาชิก
     */
    public function getBinaryPositionsApi(MlmMember $member): JsonResponse
    {
        $positions = $this->transferService->getAvailableBinaryPositions($member);

        // ดึงข้อมูลลูกทีม Binary
        $leftChild = MlmMember::with('user')
            ->where('binary_parent_id', $member->id)
            ->where('binary_position', 'left')
            ->first();

        $rightChild = MlmMember::with('user')
            ->where('binary_parent_id', $member->id)
            ->where('binary_position', 'right')
            ->first();

        return response()->json([
            'left' => [
                'available' => $positions['left'],
                'occupied_by' => $leftChild ? [
                    'id' => $leftChild->id,
                    'member_code' => $leftChild->member_code,
                    'user_name' => $leftChild->user?->name,
                ] : null,
            ],
            'right' => [
                'available' => $positions['right'],
                'occupied_by' => $rightChild ? [
                    'id' => $rightChild->id,
                    'member_code' => $rightChild->member_code,
                    'user_name' => $rightChild->user?->name,
                ] : null,
            ],
        ]);
    }

    // ============================================
    // ตัวช่วยภายใน
    // ============================================

    /**
     * เปิดใช้ผัง Binary อยู่หรือไม่ (ค่าเริ่มต้น = ปิด)
     */
    private function binaryEnabled(): bool
    {
        return filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * ข้อมูลสมาชิกสำหรับหน้าย้ายทีมโดยตรง (ใช้ทั้ง API ค้นหา และค่าที่เลือกไว้ตอนโหลดหน้า)
     *
     * ต้องโหลด user, unilevelSponsor.user (และ binaryParent.user เมื่อเปิด Binary) มาก่อน
     */
    private function memberPayload(MlmMember $member, bool $binaryEnabled): array
    {
        $name = $member->user?->name ?: 'ไม่พบชื่อผู้ใช้';
        $sponsor = $member->unilevelSponsor;

        $data = [
            'id' => $member->id,
            'member_code' => $member->member_code,
            'user_name' => $name,
            'user_email' => $member->user?->email ?? '',
            'display' => trim($member->member_code.' - '.$name),
            'is_business' => $member->isBusiness(),
            // แม่ทีมปัจจุบันในผังผู้บริโภค
            'sponsor_id' => $sponsor?->id,
            'sponsor_name' => $sponsor ? ($sponsor->user?->name ?: 'ไม่พบชื่อผู้ใช้') : null,
            'sponsor_code' => $sponsor?->member_code,
        ];

        if ($binaryEnabled) {
            $parent = $member->binaryParent;
            $data['binary_parent_name'] = $parent ? ($parent->user?->name ?: 'ไม่พบชื่อผู้ใช้') : null;
            $data['binary_parent_code'] = $parent?->member_code;
            $data['binary_position'] = $member->binary_position;
        }

        return $data;
    }

    /**
     * แปลงวันที่รูปแบบ Y-m-d จาก query (ผิดรูปแบบ/ว่าง → null)
     */
    private function parseDate($value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ข้อความผิดพลาดที่แสดงให้แอดมิน
     *
     * service โยน \Exception พร้อมข้อความไทยที่ตั้งใจให้คนอ่าน → แสดงได้ตรง ๆ
     * อย่างอื่น (error ฐานข้อมูลที่มี SQL, TypeError ฯลฯ) → บันทึก log แล้วแสดงข้อความกลาง
     */
    private function errorMessage(\Throwable $e, string $fallback): string
    {
        if (get_class($e) === \Exception::class && $e->getMessage() !== '') {
            return $e->getMessage();
        }

        Log::error('Team transfer failed', [
            'exception' => get_class($e),
            'error' => $e->getMessage(),
        ]);

        return $fallback.' — ระบบขัดข้อง กรุณาลองใหม่อีกครั้ง';
    }
}
