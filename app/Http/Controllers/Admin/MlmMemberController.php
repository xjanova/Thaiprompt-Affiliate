<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\MlmRetentionHelper;
use App\Http\Controllers\Controller;
use App\Models\GpSplitPayout;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\User;
use App\Services\ConsumerTreeReadService;
use App\Services\ManagementTreeService;
use App\Services\MlmCalculationService;
use App\Services\MlmGenealogyService;
use App\Services\ReferralShareService;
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

    public function show(MlmMember $member, ConsumerTreeReadService $consumerTree, ManagementTreeService $managementTree)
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

        // ═══ ทีมจากผังจริง (ไม่ใช้ตัวนับที่เก็บไว้ total_direct_referrals / total_team_members ซึ่งอาจค้าง) ═══
        // ผู้แนะนำตรง = คนที่สมัครด้วยรหัสของสมาชิกนี้ (ผู้แนะนำจริง original_sponsor_id)
        $directReferrals = MlmMember::where('original_sponsor_id', $member->id)->count();
        // ผังผู้บริโภค 5 ชั้น (สาย unilevel_sponsor_id ที่ใช้จ่ายคอม PV)
        $consumerLevelCounts = array_map('count', $consumerTree->downlineLevels($member));
        $consumerTeamTotal = array_sum($consumerLevelCounts);

        // ═══ ผังผู้บริหาร — กติกาเดียวกับตอนแบ่งค่า GP (ManagementTreeService) ═══
        // ชั้น 1 เหนือสมาชิก: นักธุรกิจ → แม่ในผังผู้บริหาร (ข้ามแถวที่ถูกลบ/ไม่ใช่นักธุรกิจ)
        //                      ผู้บริโภค → นักธุรกิจคนแรกบนสายผู้แนะนำจริง
        // uplineChain คืนแถวแบบเลือกคอลัมน์บางส่วน (ไม่มี member_code) → โหลดแถวเต็มอีกครั้งสำหรับแสดงผล
        $firstUpline = $managementTree->uplineChain($member, 1)[1] ?? null;
        $managementParent = $firstUpline
            ? MlmMember::with(['user' => $withTrashedUser])->find($firstUpline->id)
            : null;
        $managementChildrenCount = $member->isBusiness() ? $this->businessChildrenCount($member) : 0;

        // ═══ รายได้แยก 2 ก้อน ═══
        // total_earnings = คอม PV สะสม (mlm_commissions) เท่านั้น · ค่า GP เก็บคนละตาราง (gp_split_payouts)
        $gpIncome = $member->user_id
            ? (float) GpSplitPayout::where('user_id', $member->user_id)
                ->where('status', GpSplitPayout::STATUS_PAID)
                ->sum('amount')
            : 0.0;

        $binaryEnabled = (bool) MlmGlobalSetting::get('binary_enabled', false);

        return view('admin.mlm.members.show', compact(
            'member', 'retentionStatus', 'managementParent', 'managementChildrenCount',
            'directReferrals', 'consumerLevelCounts', 'consumerTeamTotal', 'gpIncome', 'binaryEnabled'
        ));
    }

    /**
     * จำนวนลูกตรงในผังผู้บริหาร (ชั้น 1 ใต้สมาชิก) — กติกาเดียวกับ ManagementTreeService::levelIds ชั้น 1
     *
     * แถวที่ถูกลบ (soft delete) / ไม่ใช่นักธุรกิจ ใต้สมาชิกนี้ = "ทะลุผ่าน" ไม่นับชั้น → ลูกนักธุรกิจของแถวนั้นนับเป็นชั้น 1
     * (เมธอดใน service เป็น private จึงคิดซ้ำตรงนี้ — อ่านอย่างเดียว)
     */
    private function businessChildrenCount(MlmMember $member): int
    {
        $seen = [(int) $member->id => true];
        $scan = [(int) $member->id];
        $count = 0;

        for ($hop = 0; $scan !== [] && $hop < ManagementTreeService::MAX_LEVELS; $hop++) {
            $through = [];
            foreach (array_chunk($scan, 1000) as $chunk) {
                $rows = MlmMember::withTrashed()
                    ->whereIn('management_sponsor_id', $chunk)
                    ->get(['id', 'member_type', 'deleted_at']);
                foreach ($rows as $row) {
                    $id = (int) $row->id;
                    if (isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                    if (! $row->trashed() && $row->member_type === MlmMember::TYPE_BUSINESS) {
                        $count++;
                    } else {
                        $through[] = $id;
                    }
                }
            }
            $scan = $through;
        }

        return $count;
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
        $users = User::whereDoesntHave('mlmMembers')->get();
        $members = MlmMember::with('user')->where('status', 'active')->get();

        return view('admin.mlm.members.create', compact('users', 'members'));
    }

    /**
     * แอดมินเพิ่มสมาชิกเอง — ต่อสายแบบเดียวกับการสมัครเอง (ReferralShareService::enroll)
     *
     * ไม่เลือกแผน/ตำแหน่ง Binary แล้ว (ระบบใช้แผนเดียว · Binary เป็นระบบเดิม)
     * ผู้ใช้ที่เป็นสมาชิกอยู่แล้ว (รวมแถวที่ถูกลบ) และผู้แนะนำที่ถูกระงับ = ไม่รับ
     */
    public function store(Request $request, ReferralShareService $referrals)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'sponsor_id' => 'required|exists:mlm_members,id',
        ], [
            'user_id.required' => 'กรุณาเลือกผู้ใช้',
            'sponsor_id.required' => 'กรุณาเลือกผู้แนะนำ',
            'sponsor_id.exists' => 'ไม่พบผู้แนะนำ',
        ]);

        $user = User::findOrFail($validated['user_id']);
        $sponsor = MlmMember::findOrFail($validated['sponsor_id']);

        if (MlmMember::withTrashed()->where('user_id', $user->id)->exists()) {
            return back()->withErrors(['user_id' => 'ผู้ใช้นี้เป็นสมาชิก MLM อยู่แล้ว'])->withInput();
        }
        if ((int) $sponsor->user_id === (int) $user->id) {
            return back()->withErrors(['sponsor_id' => 'ผู้แนะนำต้องไม่ใช่ผู้ใช้คนเดียวกัน'])->withInput();
        }
        if (! $sponsor->canSponsorNewMembers()) {
            return back()->withErrors(['sponsor_id' => 'ผู้แนะนำนี้ถูกระงับ รับสมาชิกใหม่ไม่ได้'])->withInput();
        }

        $member = $referrals->enroll($user, $sponsor);
        if (! $member) {
            return back()->withErrors(['user_id' => 'ลงทะเบียนสมาชิกไม่สำเร็จ กรุณาลองใหม่'])->withInput();
        }

        Log::info('Admin: เพิ่มสมาชิก MLM เอง', [
            'admin_id' => $request->user()?->id,
            'member_id' => $member->id,
            'sponsor_id' => $sponsor->id,
        ]);

        return redirect()
            ->route('admin.mlm.members.show', $member)
            ->with('success', 'เพิ่มสมาชิก MLM เรียบร้อย');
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

    public function genealogy(MlmMember $member, Request $request, ConsumerTreeReadService $consumerTree)
    {
        // Binary = ระบบเดิม เปิดดูได้เฉพาะตอนเปิดใช้ binary_enabled
        $binaryEnabled = (bool) MlmGlobalSetting::get('binary_enabled', false);
        $treeType = $binaryEnabled && $request->get('type', 'unilevel') === 'binary' ? 'binary' : 'unilevel';
        // cap depth ที่ 10 กัน recursion หนักเกิน
        $maxDepth = max(1, min((int) $request->get('depth', 5), 10));
        $member->load(['user' => fn ($q) => $q->withTrashed()]);

        try {
            $treeData = $this->genealogyService->getTreeData($member, $treeType, $maxDepth);
        } catch (\Exception $e) {
            \Log::error('Admin genealogy error', ['member_id' => $member->id, 'error' => $e->getMessage()]);
            $treeData = null;
        }

        // ตัวนับทีมจากผังจริง (เหมือนหน้ารายละเอียดสมาชิก)
        $directReferrals = MlmMember::where('original_sponsor_id', $member->id)->count();
        $consumerTeamTotal = array_sum(array_map('count', $consumerTree->downlineLevels($member)));

        return view('admin.mlm.members.genealogy', compact(
            'member', 'treeData', 'treeType', 'maxDepth', 'binaryEnabled', 'directReferrals', 'consumerTeamTotal'
        ));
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
