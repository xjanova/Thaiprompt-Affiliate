<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\MlmRetentionHelper;
use App\Http\Controllers\Controller;
use App\Models\GpSplitPayout;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Services\ConsumerTreeReadService;
use App\Services\GpSplitService;
use App\Services\ManagementTreeService;
use App\Services\MlmCalculationService;
use App\Services\MlmGenealogyService;
use App\Services\MlmUnilevelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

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

        $members = $query->paginate(50)->withQueryString();

        return view('admin.mlm.members.index', compact('members'));
    }

    /**
     * หน้ารายละเอียดสมาชิก — เห็นทั้งสองผังในหน้าเดียว
     *
     * ผังผู้บริโภค (PV): ผู้แนะนำ / ผู้แนะนำตัวจริง / ทีม 5 ชั้น / รักษายอด / คอม PV
     * ผังผู้บริหาร (GP): ระดับสมาชิก + ฟอร์มเลื่อนระดับ/ย้ายแม่ / ทีมนักธุรกิจ 20 ชั้น / ค่าบริหารสายงาน
     * ตำแหน่งที่แอดมินแต่งตั้ง (CEO / คีย์แมน) แสดงเป็นป้าย — ตั้งที่หน้าแบ่งค่า GP
     * (2026-12-18) เลิกส่งชื่อแผน (ระบบใช้แผนเดียว) · โครงสร้าง Binary แสดงเฉพาะเมื่อเปิด binary_enabled
     */
    public function show(MlmMember $member, ManagementTreeService $tree, ConsumerTreeReadService $consumer, GpSplitService $gp)
    {
        $member->load([
            'user',
            'unilevelSponsor.user',
            'originalSponsor.user',
            'binaryParent.user',
            'commissions' => function ($query) {
                $query->with('fromMember.user:id,name')->orderBy('created_at', 'desc')->limit(20);
            },
            'pvTransactions' => function ($query) {
                $query->orderBy('created_at', 'desc')->limit(20);
            },
        ]);

        $retentionStatus = MlmRetentionHelper::getRetentionStatus($member);
        $binaryEnabled = filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN);

        // ผังผู้บริโภค: จำนวนคนต่อชั้น 1..5 (ทีมเดียวกับที่ใช้จ่ายคอม PV)
        $consumerLevels = array_map('count', $consumer->downlineLevels($member));
        $directStats = $consumer->directStats($member);
        // คอม PV จากตาราง mlm_commissions ตรง ๆ (ไม่ใช้ total_earnings ที่ไม่บอกว่ารวมอะไร) — จ่ายแล้ว / รอจ่าย
        $pvCommission = $member->commissions()
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN commission_amount ELSE 0 END) as paid")
            ->selectRaw("SUM(CASE WHEN status IN ('pending','approved') THEN commission_amount ELSE 0 END) as waiting")
            ->toBase()
            ->first();
        $pvCommission = ['paid' => round((float) ($pvCommission->paid ?? 0), 2), 'waiting' => round((float) ($pvCommission->waiting ?? 0), 2)];

        // ผังผู้บริหาร: แม่ + ลูกตรงนักธุรกิจ + จำนวนต่อชั้น 1..20 + ค่าบริหารสายงาน (ManagementTreeService::summaryFor)
        $managementParent = $member->management_sponsor_id
            ? MlmMember::with('user:id,name')->find($member->management_sponsor_id)
            : null;
        $managementChildrenCount = $member->isBusiness()
            ? $member->managementChildren()->where('member_type', MlmMember::TYPE_BUSINESS)->count()
            : 0;
        $management = $tree->summaryFor($member);

        // ผู้บริโภค: นักธุรกิจที่ระบบจะต่อให้ถ้าเลื่อนเป็นนักธุรกิจโดยเว้นรหัสว่าง (คนแรกบนสายผู้แนะนำตัวจริง)
        $suggestedCode = $tree->suggestedSponsorCode($member);
        $suggestedParent = $suggestedCode
            ? MlmMember::with('user:id,name')->where('member_code', $suggestedCode)->first(['id', 'user_id', 'member_code'])
            : null;
        $root = $tree->rootMember()?->loadMissing('user:id,name');

        // ตำแหน่งที่แอดมินแต่งตั้ง (หน้าแบ่งค่า GP) + ยอดที่ได้รับจาก GP ตามบทบาท (สะสม)
        $config = $gp->config();
        $appointed = [
            'ceo' => $config['ceo_user_id'] !== null && (int) $config['ceo_user_id'] === (int) $member->user_id,
            'keyman' => in_array((int) $member->user_id, $config['keymen_user_ids'], true),
        ];
        $gpByRole = GpSplitPayout::query()
            ->where('user_id', $member->user_id)
            ->where('status', GpSplitPayout::STATUS_PAID)
            ->whereIn('role', [GpSplitPayout::ROLE_CEO, GpSplitPayout::ROLE_KEYMAN])
            ->selectRaw('role, SUM(amount) as total')
            ->groupBy('role')
            ->pluck('total', 'role')
            ->map(fn ($v) => round((float) $v, 2))
            ->all();

        return view('admin.mlm.members.show', [
            'member' => $member,
            'retentionStatus' => $retentionStatus,
            'binaryEnabled' => $binaryEnabled,
            'consumerLevels' => $consumerLevels,
            'directStats' => $directStats,
            'pvCommission' => $pvCommission,
            'managementParent' => $managementParent,
            'managementChildrenCount' => $managementChildrenCount,
            'management' => $management,
            'suggestedParent' => $suggestedParent,
            'root' => $root,
            'appointed' => $appointed,
            'gpByRole' => $gpByRole,
            'maxLevels' => GpSplitService::MAX_LEVELS,
        ]);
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

    /**
     * ฟอร์มเพิ่มสมาชิกเอง (2026-12-18)
     *
     * เดิมโหลดผู้ใช้ทุกคน + สมาชิกทุกคนลง dropdown (ข้อมูลจริงหลักหมื่น = หน้าค้าง) และให้เลือกแผน/ขา Binary
     * ตอนนี้: กรอกอีเมล/เบอร์/รหัส แล้วระบบหาเอง · แผนใช้แผนหลักของระบบ · ขา Binary เฉพาะเมื่อเปิดใช้
     */
    public function create(ManagementTreeService $tree)
    {
        return view('admin.mlm.members.create', [
            'binaryEnabled' => filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN),
            'plan' => $this->defaultPlan(),
            'root' => $tree->rootMember()?->loadMissing('user:id,name'),
        ]);
    }

    /**
     * เพิ่มสมาชิกเอง — วางตำแหน่งในผังผู้บริโภคตามกติกาความกว้างเดียวกับตอนสมัครเอง (MlmUnilevelService)
     * แล้วเลือกได้ว่าเป็นผู้บริโภค หรือเลื่อนเป็นนักธุรกิจทันที (ManagementTreeService::setType — หาแม่ตามสายผู้แนะนำ)
     */
    public function store(Request $request, ManagementTreeService $tree)
    {
        $binaryEnabled = filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $validated = $request->validate([
            'user_ref' => ['required', 'string', 'max:191'],
            'sponsor_code' => ['required', 'string', 'max:64'],
            'member_type' => ['required', 'in:'.implode(',', MlmMember::TYPES)],
            'binary_position' => ['nullable', 'in:left,right'],
        ], [
            'user_ref.required' => 'กรุณากรอกอีเมล เบอร์โทร หรือรหัสผู้ใช้ของคนที่จะเพิ่ม',
            'user_ref.max' => 'ข้อมูลผู้ใช้ยาวเกินไป',
            'sponsor_code.required' => 'กรุณากรอกรหัสผู้แนะนำ',
            'sponsor_code.max' => 'รหัสผู้แนะนำยาวเกินไป',
            'member_type.required' => 'กรุณาเลือกระดับสมาชิก',
            'member_type.in' => 'ระดับสมาชิกไม่ถูกต้อง',
            'binary_position.in' => 'ขา Binary ต้องเป็นซ้ายหรือขวา',
        ]);

        $user = $this->findUserByRef($validated['user_ref']);
        if (! $user) {
            return back()->withErrors(['user_ref' => 'ไม่พบผู้ใช้จากข้อมูลนี้ — ใช้อีเมล เบอร์โทร รหัสแนะนำ หรือเลขผู้ใช้ (#123)'])->withInput();
        }

        $sponsor = $tree->memberFromCode($validated['sponsor_code']);
        if (! $sponsor) {
            return back()->withErrors(['sponsor_code' => 'ไม่พบผู้แนะนำรหัสนี้ในระบบ'])->withInput();
        }
        if ($sponsor->status === 'suspended') {
            return back()->withErrors(['sponsor_code' => 'ผู้แนะนำรหัสนี้ถูกระงับอยู่ เลือกผู้แนะนำคนอื่น'])->withInput();
        }
        if ((int) $sponsor->user_id === (int) $user->id) {
            return back()->withErrors(['sponsor_code' => 'ผู้แนะนำต้องไม่ใช่ตัวเอง'])->withInput();
        }

        $plan = $this->defaultPlan();
        if (! $plan) {
            return back()->withErrors(['sponsor_code' => 'ยังไม่มีแผนคอมมิชชันในระบบ — ตั้งค่า MLM ก่อนเพิ่มสมาชิก'])->withInput();
        }

        // ตำแหน่งในผังผู้บริโภค: ล้นลงตามความกว้างที่ตั้งไว้ (เหมือนสมัครเอง) · หาไม่เจอ = ใต้ผู้แนะนำตรง
        try {
            $placement = (new MlmUnilevelService)->findUnilevelPlacement($sponsor);
        } catch (\Throwable $e) {
            Log::warning('Admin: หาตำแหน่งผังผู้บริโภคไม่สำเร็จ ใช้ใต้ผู้แนะนำตรง', ['sponsor_id' => $sponsor->id, 'error' => $e->getMessage()]);
            $placement = null;
        }
        $placementSponsorId = (int) ($placement['sponsor_id'] ?? $sponsor->id);

        try {
            $member = DB::transaction(function () use ($user, $sponsor, $plan, $placementSponsorId, $validated, $binaryEnabled, $tree) {
                // ล็อกแถวผู้ใช้ กันกดบันทึกซ้ำ/สองแท็บแล้วได้สมาชิกสองแถว
                User::whereKey($user->id)->lockForUpdate()->first();
                $existing = MlmMember::where('user_id', $user->id)->first(['id', 'member_code']);
                if ($existing) {
                    throw ValidationException::withMessages(['user_ref' => 'ผู้ใช้นี้เป็นสมาชิกสายงานอยู่แล้ว (รหัส '.$existing->member_code.')']);
                }

                $member = $this->genealogyService->registerMember(
                    $user,
                    $plan->id,
                    $placementSponsorId,
                    $sponsor->id,
                    $binaryEnabled ? ($validated['binary_position'] ?? null) : null,
                    (int) $sponsor->id
                );

                // ผู้ชวนที่ users.sponsor_id (ReferralShareService ใช้ซ่อมสาย) — ไม่ทับของเดิม
                if (! $user->sponsor_id && $sponsor->user_id) {
                    $user->forceFill(['sponsor_id' => $sponsor->user_id])->save();
                }

                if ($validated['member_type'] === MlmMember::TYPE_BUSINESS) {
                    $member = $tree->setType($member, MlmMember::TYPE_BUSINESS);
                }

                return $member;
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Admin: เพิ่มสมาชิกไม่สำเร็จ', ['user_id' => $user->id, 'sponsor_id' => $sponsor->id, 'error' => $e->getMessage()]);

            return back()->withErrors(['user_ref' => 'เพิ่มสมาชิกไม่สำเร็จ กรุณาลองใหม่ (ระบบบันทึกสาเหตุไว้แล้ว)'])->withInput();
        }

        Log::info('Admin: เพิ่มสมาชิกสายงาน', [
            'admin_id' => $request->user()?->id,
            'member_id' => $member->id,
            'sponsor_id' => $sponsor->id,
            'placement_sponsor_id' => $placementSponsorId,
            'member_type' => $member->member_type,
        ]);

        return redirect()
            ->route('admin.mlm.members.show', $member)
            ->with('success', 'เพิ่มสมาชิกแล้ว — รหัส '.$member->member_code
                .($placementSponsorId !== (int) $sponsor->id ? ' (ผังเต็ม จึงวางไว้ใต้สายของผู้แนะนำตามกติกาความกว้าง)' : '')
                .($member->isBusiness() ? ' · เป็นนักธุรกิจในผังผู้บริหารแล้ว' : ''));
    }

    /**
     * แผนหลักของระบบ (ใช้แผนเดียวทั้งระบบ) — เหมือนตอนสมัครเอง: is_default ก่อน ไม่มีค่อยเอาแผนแรก
     */
    private function defaultPlan(): ?MlmPlan
    {
        return MlmPlan::where('is_default', true)->first() ?? MlmPlan::orderBy('id')->first();
    }

    /**
     * หาผู้ใช้จาก อีเมล / เบอร์โทร / รหัสแนะนำ / เลขผู้ใช้ (#123 หรือ 123)
     */
    private function findUserByRef(string $ref): ?User
    {
        $ref = trim($ref);
        if ($ref === '') {
            return null;
        }
        $digits = ltrim($ref, '#');
        if (ctype_digit($digits) && strlen($digits) <= 9) {
            $byId = User::find((int) $digits);
            if ($byId) {
                return $byId;
            }
        }

        return User::where('email', $ref)
            ->orWhere('phone', $ref)
            ->orWhere('referral_code', $ref)
            ->orderBy('id')
            ->first();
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

    /**
     * ผังผู้บริโภค (PV) ของสมาชิกคนเดียว — ผังผู้บริหารของคนนี้ดูที่ admin.mlm.genealogy.management?member=
     *
     * (2026-12-18) Binary เปิดได้เฉพาะเมื่อตั้ง binary_enabled · ความลึก 3/5/7/10 เท่านั้น
     */
    public function genealogy(MlmMember $member, Request $request)
    {
        $binaryEnabled = filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $treeType = $binaryEnabled && $request->get('type') === 'binary' ? 'binary' : 'unilevel';
        // ความลึกที่เลือกได้ (cap 10 กัน recursion หนักเกิน)
        $maxDepth = (int) $request->get('depth', 5);
        $maxDepth = in_array($maxDepth, [3, 5, 7, 10], true) ? $maxDepth : 5;

        try {
            $treeData = $this->genealogyService->getTreeData($member, $treeType, $maxDepth);
        } catch (\Exception $e) {
            Log::error('Admin genealogy error', ['member_id' => $member->id, 'error' => $e->getMessage()]);
            $treeData = null;
        }

        $member->loadMissing('user:id,name');

        return view('admin.mlm.members.genealogy', compact('member', 'treeData', 'treeType', 'maxDepth', 'binaryEnabled'));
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
