<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\MlmRetentionHelper;
use App\Http\Controllers\Controller;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Services\ManagementTreeService;
use App\Services\MlmCalculationService;
use App\Services\MlmGenealogyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MlmMemberController extends Controller
{
    protected $genealogyService;

    protected $calculationService;

    public function __construct()
    {
        $this->genealogyService = new MlmGenealogyService;
        $this->calculationService = new MlmCalculationService;
    }

    public function index(Request $request)
    {
        $query = MlmMember::with(['user', 'plan', 'unilevelSponsor.user'])
            ->orderBy('created_at', 'desc');

        // ตัวกรอง (2026-12-18: เลิกกรองตามแผน — ระบบใช้แผนเดียว · เพิ่มกรองประเภทสมาชิก ผู้บริโภค/นักธุรกิจ)
        $type = (string) $request->query('member_type', '');
        if ($type === MlmMember::TYPE_BUSINESS) {
            $query->where('member_type', MlmMember::TYPE_BUSINESS);
        } elseif ($type === MlmMember::TYPE_CONSUMER) {
            // แถวเก่าที่ยังไม่มีค่า = ผู้บริโภค (เหมือน MlmMember::isBusiness)
            $query->where(fn ($q) => $q->whereNull('member_type')->orWhere('member_type', '!=', MlmMember::TYPE_BUSINESS));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $like = '%'.addcslashes((string) $request->search, '%_\\').'%';
            // ครอบวงเล็บ — เดิม orWhere ลอยอยู่นอกกลุ่ม ทำให้ค้นด้วยรหัสแล้วตัวกรองสถานะ/ประเภทหลุด
            $query->where(function ($w) use ($like) {
                $w->whereHas('user', fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhere('member_code', 'like', $like);
            });
        }

        // นับ "ใช้งาน" จากผลค้นหาทั้งหมด (เดิมนับเฉพาะ 50 แถวในหน้าที่เปิดอยู่)
        $activeCount = (clone $query)->reorder()->where('status', 'active')->count();

        $members = $query->paginate(50)->withQueryString();

        return view('admin.mlm.members.index', compact('members', 'activeCount'));
    }

    public function show(MlmMember $member)
    {
        // บัญชีที่ลบแล้ว (AccountDeletionService soft-delete users แต่เก็บแถว mlm_members ไว้)
        // ต้องยังเปิดหน้าได้ — โหลด user แบบ withTrashed ทุกจุดที่หน้านี้อ่านชื่อ
        $withTrashedUser = fn ($q) => $q->withTrashed();
        $member->load([
            'user' => $withTrashedUser,
            'plan',
            'unilevelSponsor.user' => $withTrashedUser,
            'binarySponsor.user' => $withTrashedUser,
            'binaryParent.user' => $withTrashedUser,
            'unilevelChildren.user' => $withTrashedUser,
            'commissions' => function ($query) {
                $query->orderBy('created_at', 'desc')->limit(20);
            },
            'commissions.fromMember.user' => $withTrashedUser,
            'pvTransactions' => function ($query) {
                $query->orderBy('created_at', 'desc')->limit(20);
            },
        ]);

        $retentionStatus = MlmRetentionHelper::getRetentionStatus($member);

        // ผังผู้บริหาร: แม่ + จำนวนลูกตรงที่เป็นนักธุรกิจ (ฟอร์มเปลี่ยนประเภท/แม่)
        $managementParent = $member->management_sponsor_id
            ? MlmMember::with('user:id,name')->find($member->management_sponsor_id)
            : null;
        $managementChildrenCount = $member->isBusiness()
            ? $member->managementChildren()->where('member_type', MlmMember::TYPE_BUSINESS)->count()
            : 0;

        return view('admin.mlm.members.show', compact('member', 'retentionStatus', 'managementParent', 'managementChildrenCount'));
    }

    /**
     * เปลี่ยนประเภทสมาชิก (ผู้บริโภค/นักธุรกิจ) และแม่ในผังผู้บริหาร
     *
     * - management_parent_code ว่าง: เป็นนักธุรกิจใหม่ → ระบบหาแม่ตามกติกา (ผู้แนะนำจริง → รากกลาง) · เป็นอยู่แล้ว → แม่เดิม
     * - management_top = 1: ไว้บนสุดของผัง (ไม่มีแม่)
     * - เปลี่ยนเป็นผู้บริโภค: ลูกนักธุรกิจย้ายไปอยู่ใต้แม่ของคนนี้ (ManagementTreeService::setType)
     */
    public function updateManagement(Request $request, MlmMember $member, ManagementTreeService $tree)
    {
        $validated = $request->validate([
            'member_type' => ['required', 'in:'.implode(',', MlmMember::TYPES)],
            'management_parent_code' => ['nullable', 'string', 'max:64'],
            'management_top' => ['nullable', 'boolean'],
        ], [
            'member_type.required' => 'กรุณาเลือกประเภทสมาชิก',
            'member_type.in' => 'ประเภทสมาชิกไม่ถูกต้อง',
            'management_parent_code.max' => 'รหัสสมาชิกยาวเกินไป',
        ]);

        $parent = null;
        $code = trim((string) ($validated['management_parent_code'] ?? ''));
        if ($validated['member_type'] === MlmMember::TYPE_BUSINESS && $code !== '') {
            $parent = $tree->memberFromCode($code);
            if (! $parent) {
                return back()->withErrors(['management_parent_code' => 'ไม่พบสมาชิกรหัส '.$code])->withInput();
            }
        }

        $before = [$member->member_type, $member->management_sponsor_id];
        $member = $tree->setType($member, $validated['member_type'], $parent, $request->boolean('management_top'));

        Log::info('Admin: เปลี่ยนประเภทสมาชิก/ผังผู้บริหาร', [
            'admin_id' => $request->user()?->id,
            'member_id' => $member->id,
            'before' => $before,
            'after' => [$member->member_type, $member->management_sponsor_id],
        ]);

        return redirect()
            ->route('admin.mlm.members.show', $member)
            ->with('success', $member->isBusiness()
                ? 'บันทึกแล้ว — สมาชิกนี้เป็นนักธุรกิจในผังผู้บริหาร'
                : 'บันทึกแล้ว — สมาชิกนี้เป็นผู้บริโภค (ลูกในผังผู้บริหารย้ายไปอยู่ใต้แม่เดิมแล้ว)');
    }

    public function create()
    {
        $plans = MlmPlan::active()->get();
        $users = User::whereDoesntHave('mlmMembers')->get();
        $members = MlmMember::with('user')->where('status', 'active')->get();

        return view('admin.mlm.members.create', compact('plans', 'users', 'members'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'mlm_plan_id' => 'required|exists:mlm_plans,id',
            'unilevel_sponsor_id' => 'required|exists:mlm_members,id',
            'binary_sponsor_id' => 'nullable|exists:mlm_members,id',
            'binary_position' => 'nullable|in:left,right',
        ]);

        $user = User::findOrFail($validated['user_id']);

        $member = $this->genealogyService->registerMember(
            $user,
            $validated['mlm_plan_id'],
            $validated['unilevel_sponsor_id'],
            $validated['binary_sponsor_id'] ?? $validated['unilevel_sponsor_id'],
            $validated['binary_position'] ?? null
        );

        return redirect()
            ->route('admin.mlm.members.show', $member)
            ->with('success', 'MLM Member registered successfully');
    }

    public function updateStatus(Request $request, MlmMember $member)
    {
        $validated = $request->validate([
            'status' => 'required|in:active,inactive,suspended',
        ]);

        $member->update($validated);

        return response()->json([
            'success' => true,
            'status' => $member->status,
        ]);
    }

    public function toggleQualification(MlmMember $member)
    {
        $member->update(['is_qualified' => ! $member->is_qualified]);

        return response()->json([
            'success' => true,
            'is_qualified' => $member->is_qualified,
        ]);
    }

    public function genealogy(MlmMember $member, Request $request)
    {
        $treeType = $request->get('type', 'unilevel') === 'binary' ? 'binary' : 'unilevel';
        // cap depth ที่ 10 กัน recursion หนักเกิน
        $maxDepth = max(1, min((int) $request->get('depth', 5), 10));
        $member->load(['user' => fn ($q) => $q->withTrashed()]);

        try {
            $treeData = $this->genealogyService->getTreeData($member, $treeType, $maxDepth);
        } catch (\Exception $e) {
            \Log::error('Admin genealogy error', ['member_id' => $member->id, 'error' => $e->getMessage()]);
            $treeData = null;
        }

        return view('admin.mlm.members.genealogy', compact('member', 'treeData', 'treeType', 'maxDepth'));
    }

    public function getTreeData(MlmMember $member, Request $request)
    {
        $treeType = $request->get('type', 'unilevel');
        // cap depth ที่ 10 กัน recursion หนักเกิน (เดิมรับค่า depth โดยไม่จำกัด)
        $maxDepth = min((int) $request->get('depth', 5), 10);

        try {
            $treeData = $this->genealogyService->getTreeData($member, $treeType, $maxDepth);

            return response()->json([
                'success' => true,
                'data' => $treeData,
            ]);
        } catch (\Exception $e) {
            \Log::error('Admin getTreeData error', ['member_id' => $member->id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูลผังสายงาน',
            ], 500);
        }
    }

    public function statistics(MlmMember $member)
    {
        $statistics = $this->calculationService->getMemberStatistics($member);

        return response()->json([
            'success' => true,
            'statistics' => $statistics,
        ]);
    }

    /**
     * ดึงข้อมูลสายเลือด (Bloodline) สำหรับ API
     * แสดงเส้นทางจาก root ลงมาถึงสมาชิกที่เลือก
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getBloodlineData(MlmMember $member, Request $request)
    {
        $treeType = $request->get('type', 'unilevel');

        $bloodlineData = $this->genealogyService->getBloodlineData($member, $treeType);

        return response()->json([
            'success' => true,
            'data' => $bloodlineData,
        ]);
    }
}
