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

    /**
     * หน้ารายละเอียดสมาชิก — เห็นทั้งสองผังในหน้าเดียว
     *
     * ผังผู้บริโภค (PV): ผู้แนะนำ / ผู้แนะนำตัวจริง / ทีม 5 ชั้น / รักษายอด / คอม PV
     * ผังผู้บริหาร (GP): ระดับสมาชิก + ฟอร์มเลื่อนระดับ/ย้ายแม่ / ทีมนักธุรกิจ 20 ชั้น / ค่าบริหารสายงาน
     * ตำแหน่งที่แอดมินแต่งตั้ง (CEO / คีย์แมน) แสดงเป็นป้าย — ตั้งที่หน้าแบ่งค่า GP
     * (2026-12-18) เลิกส่งชื่อแผน (ระบบใช้แผนเดียว) · โครงสร้าง Binary แสดงเฉพาะเมื่อเปิด binary_enabled
     */
    public function show(MlmMember $member, ManagementTreeService $tree, ConsumerTreeReadService $consumer, GpSplitService $gp, ReferralShareService $referrals)
    {
        // บัญชีที่ลบแล้ว (AccountDeletionService soft-delete users แต่เก็บแถว mlm_members ไว้)
        // ต้องยังเปิดหน้าได้ — โหลด user แบบ withTrashed ทุกจุดที่หน้านี้อ่านชื่อ
        $withTrashedUser = fn ($q) => $q->withTrashed();
        $member->load([
            'user' => $withTrashedUser,
            'unilevelSponsor.user' => $withTrashedUser,
            'originalSponsor.user' => $withTrashedUser,
            'binaryParent.user' => $withTrashedUser,
            // ชื่อผู้ซื้อโหลดผ่านคีย์ด้านล่าง (withTrashed) — ไม่ใส่ with() ในนี้ซ้ำ ไม่งั้นทับแล้วบัญชีที่ลบไม่มีชื่อ
            'commissions' => function ($query) {
                $query->orderBy('created_at', 'desc')->limit(20);
            },
            'commissions.fromMember.user' => $withTrashedUser,
            'pvTransactions' => function ($query) {
                $query->orderBy('created_at', 'desc')->limit(20);
            },
        ]);

        $retentionStatus = MlmRetentionHelper::getRetentionStatus($member);
        $binaryEnabled = filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN);

        // ผังผู้บริโภค: จำนวนคนต่อชั้น 1..5 (ทีมเดียวกับที่ใช้จ่ายคอม PV)
        $consumerLevels = array_map('count', $consumer->downlineLevels($member));
        $consumerTeamTotal = array_sum($consumerLevels);
        // ลูกในผังชั้น 1 (ตำแหน่งที่วาง — อาจเป็นคนที่ล้นมาจากสายบน)
        $directStats = $consumer->directStats($member);
        // แนะนำตรง = คนที่สมัครด้วยรหัสของสมาชิกนี้ (ผู้แนะนำจริง original_sponsor_id) — นับจากผังจริง ไม่ใช้ตัวนับที่เก็บไว้
        $directReferrals = MlmMember::where('original_sponsor_id', $member->id)->count();
        // คอม PV จากตาราง mlm_commissions ตรง ๆ (ไม่ใช้ total_earnings ที่ไม่บอกว่ารวมอะไร) — จ่ายแล้ว / รอจ่าย
        $pvCommission = $member->commissions()
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN commission_amount ELSE 0 END) as paid")
            ->selectRaw("SUM(CASE WHEN status IN ('pending','approved') THEN commission_amount ELSE 0 END) as waiting")
            ->toBase()
            ->first();
        $pvCommission = ['paid' => round((float) ($pvCommission->paid ?? 0), 2), 'waiting' => round((float) ($pvCommission->waiting ?? 0), 2)];

        // ผังผู้บริหาร: แม่ + ลูกตรงนักธุรกิจ + จำนวนต่อชั้น 1..20 + ค่าบริหารสายงาน (ManagementTreeService::summaryFor)
        // แม่ = ผู้รับค่าบริหารชั้น 1 ตามกติกาเดียวกับตอนแบ่งค่า GP (uplineChain ข้ามแถวที่ถูกลบ/ไม่ใช่นักธุรกิจ — จาก PR #2783)
        // uplineChain คืนแถวแบบเลือกคอลัมน์บางส่วน → โหลดแถวเต็มอีกครั้งสำหรับแสดงผล
        $firstUpline = $member->isBusiness() ? ($tree->uplineChain($member, 1)[1] ?? null) : null;
        $managementParent = $firstUpline
            ? MlmMember::with(['user' => $withTrashedUser])->find($firstUpline->id)
            : null;
        $managementChildrenCount = $member->isBusiness() ? $this->businessChildrenCount($member) : 0;
        $management = $tree->summaryFor($member);

        // ผู้บริโภค: แม่ที่ระบบจะต่อให้จริงถ้าเลื่อนเป็นนักธุรกิจโดยเว้นรหัสว่าง — กติกาเดียวกับ ManagementTreeService::linkAsBusiness
        // (นักธุรกิจคนแรกบนสายผู้แนะนำจริง ไม่ดูสถานะ → รากกลาง) · ไม่ใช้ suggestedSponsorCode เพราะตัวนั้นนับเฉพาะคนที่ active
        // ผู้บริโภคไม่มีลูกในผังผู้บริหาร คนที่เจอจึงไม่มีทางอยู่ใต้ตัวเขา (เงื่อนไขกันวนของ linkAsBusiness ผ่านเสมอ)
        $root = $tree->rootMember()?->loadMissing('user:id,name');
        $suggestedParent = null;
        if (! $member->isBusiness()) {
            $nearest = $tree->nearestBusinessInReferrerChain($member);
            $suggestedParent = $nearest
                ? MlmMember::with('user:id,name')->find($nearest->id, ['id', 'user_id', 'member_code', 'status'])
                : null;
            // รากกลาง (rootMember) เป็นนักธุรกิจเสมอ จึงไม่ใช่ผู้บริโภคคนนี้ — ใช้เป็นตัวสำรองตามกติกาได้ตรง ๆ
        }

        // ตำแหน่งที่แอดมินแต่งตั้ง (หน้าแบ่งค่า GP) + ยอดที่ได้รับจาก GP ตามบทบาท (สะสม)
        $config = $gp->config();
        $appointed = [
            'ceo' => $config['ceo_user_id'] !== null && (int) $config['ceo_user_id'] === (int) $member->user_id,
            // คีย์แมน GP หรือผู้จัดการเขตที่อนุมัติแล้ว — ได้ส่วนแบ่งกองคีย์แมนเฉพาะออเดอร์ในเขตที่ดูแล (2026-12-23)
            'keyman' => in_array((int) $member->user_id, $config['keymen_user_ids'], true)
                || in_array((int) $member->user_id, \App\Services\ZoneMapService::configuredManagerIds(), true),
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
        // รายได้จาก GP ทุกบทบาท (ผังผู้บริหาร + CEO + คีย์แมน) — คนละก้อนกับคอม PV (total_earnings)
        $gpIncome = $member->user_id
            ? round((float) GpSplitPayout::where('user_id', $member->user_id)
                ->where('status', GpSplitPayout::STATUS_PAID)
                ->sum('amount'), 2)
            : 0.0;

        // ลิงก์ชวนของสมาชิกคนนี้ — ชุดเดียวกับที่สมาชิกเห็นในหน้า "ลิงก์แนะนำ" (แอดมินคัดลอก/ส่ง QR ให้ได้เลย)
        $inviteUrl = $member->member_code ? $referrals->linkFor($member->member_code) : null;

        return view('admin.mlm.members.show', [
            'member' => $member,
            'inviteUrl' => $inviteUrl,
            'inviteQrSvg' => $inviteUrl ? ReferralShareService::qrSvg($inviteUrl) : null,
            'retentionStatus' => $retentionStatus,
            'binaryEnabled' => $binaryEnabled,
            'consumerLevels' => $consumerLevels,
            'consumerTeamTotal' => $consumerTeamTotal,
            'directStats' => $directStats,
            'directReferrals' => $directReferrals,
            'gpIncome' => $gpIncome,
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
     * จำนวนลูกตรงในผังผู้บริหาร (ชั้น 1 ใต้สมาชิก) — กติกาเดียวกับ ManagementTreeService::levelIds ชั้น 1
     *
     * แถวที่ถูกลบ (soft delete) / ไม่ใช่นักธุรกิจ ใต้สมาชิกนี้ = "ทะลุผ่าน" ไม่นับชั้น → ลูกนักธุรกิจของแถวนั้นนับเป็นชั้น 1
     * (เมธอดใน service เป็น private จึงคิดซ้ำตรงนี้ — อ่านอย่างเดียว · จาก PR #2783)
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

        // "ไว้บนสุด" ชนะรหัสที่กรอกเสมอ — หน้ายืนยันบอกแอดมินว่าไว้บนสุด (setType ให้ $parent มาก่อน $toTop จึงต้องทิ้งรหัสที่นี่)
        $toTop = $request->boolean('management_top');
        $parent = null;
        $code = $toTop ? '' : trim((string) ($validated['management_parent_code'] ?? ''));
        if ($validated['member_type'] === MlmMember::TYPE_BUSINESS && $code !== '') {
            $parent = $tree->memberFromCode($code);
            if (! $parent) {
                return back()->withErrors(['management_parent_code' => 'ไม่พบสมาชิกรหัส '.$code])->withInput();
            }
        }

        $before = [$member->member_type, $member->management_sponsor_id];
        $member = $tree->setType($member, $validated['member_type'], $parent, $toTop);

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
     * ตอนนี้: กรอกอีเมล/เบอร์/รหัส แล้วระบบหาเอง · แผนใช้แผนหลักของระบบ · ไม่เลือกขา Binary (ระบบเดิม วางเองตอนต่อสาย)
     */
    public function create(ManagementTreeService $tree)
    {
        return view('admin.mlm.members.create', [
            'plan' => $this->defaultPlan(),
            'root' => $tree->rootMember()?->loadMissing('user:id,name'),
        ]);
    }

    /**
     * เพิ่มสมาชิกเอง — ต่อสายแบบเดียวกับการสมัครเอง (ReferralShareService::enroll: กติกาความกว้าง/ล้นผัง,
     * จดผู้ชวน, กันกดซ้ำด้วย lock ต่อผู้ใช้) แล้วเลือกได้ว่าเป็นผู้บริโภค หรือเลื่อนเป็นนักธุรกิจทันที
     * (ManagementTreeService::setType — หาแม่ตามสายผู้แนะนำ)
     */
    public function store(Request $request, ManagementTreeService $tree, ReferralShareService $referrals)
    {
        $validated = $request->validate([
            'user_ref' => ['required', 'string', 'max:191'],
            'sponsor_code' => ['required', 'string', 'max:64'],
            // ไม่ส่งมา = ผู้บริโภค (ค่าเริ่มต้นของทุกคน)
            'member_type' => ['nullable', 'in:'.implode(',', MlmMember::TYPES)],
        ], [
            'user_ref.required' => 'กรุณากรอกอีเมล เบอร์โทร หรือรหัสผู้ใช้ของคนที่จะเพิ่ม',
            'user_ref.max' => 'ข้อมูลผู้ใช้ยาวเกินไป',
            'sponsor_code.required' => 'กรุณากรอกรหัสผู้แนะนำ',
            'sponsor_code.max' => 'รหัสผู้แนะนำยาวเกินไป',
            'member_type.in' => 'ระดับสมาชิกไม่ถูกต้อง',
        ]);
        $validated['member_type'] ??= MlmMember::TYPE_CONSUMER;

        $user = $this->findUserByRef($validated['user_ref']);
        if (! $user) {
            return back()->withErrors(['user_ref' => 'ไม่พบผู้ใช้จากข้อมูลนี้ — ใช้อีเมล เบอร์โทร รหัสแนะนำ หรือเลขผู้ใช้ (#123)'])->withInput();
        }

        $sponsor = $tree->memberFromCode($validated['sponsor_code']);
        if (! $sponsor) {
            return back()->withErrors(['sponsor_code' => 'ไม่พบผู้แนะนำรหัสนี้ในระบบ'])->withInput();
        }
        if (! $sponsor->canSponsorNewMembers()) {
            return back()->withErrors(['sponsor_code' => 'ผู้แนะนำรหัสนี้ถูกระงับอยู่ เลือกผู้แนะนำคนอื่น'])->withInput();
        }
        if ((int) $sponsor->user_id === (int) $user->id) {
            return back()->withErrors(['sponsor_code' => 'ผู้แนะนำต้องไม่ใช่ตัวเอง'])->withInput();
        }

        $plan = $this->defaultPlan();
        if (! $plan) {
            return back()->withErrors(['sponsor_code' => 'ยังไม่มีแผนคอมมิชชันในระบบ — ตั้งค่าสายงานก่อนเพิ่มสมาชิก'])->withInput();
        }

        // รวมแถวที่ถูกลบ — ผู้ใช้หนึ่งคนมีแถวสมาชิกได้แถวเดียว (จาก PR #2783)
        $existing = MlmMember::withTrashed()->where('user_id', $user->id)->first(['id', 'member_code', 'deleted_at']);
        if ($existing) {
            return back()->withErrors(['user_ref' => $existing->trashed()
                ? 'ผู้ใช้นี้เคยเป็นสมาชิกสายงาน (รหัส '.$existing->member_code.') และแถวถูกลบไว้ — เพิ่มใหม่ไม่ได้'
                : 'ผู้ใช้นี้เป็นสมาชิกสายงานอยู่แล้ว (รหัส '.$existing->member_code.')'])->withInput();
        }

        // ต่อสายทางเดียวกับการสมัครเอง — enroll คืนแถวเดิมถ้ามีคนเพิ่มคนนี้ไปพร้อมกัน (ไม่สร้างซ้ำ)
        $member = $referrals->enroll($user, $sponsor);
        if (! $member) {
            return back()->withErrors(['user_ref' => 'เพิ่มสมาชิกไม่สำเร็จ กรุณาลองใหม่ (ระบบบันทึกสาเหตุไว้แล้ว)'])->withInput();
        }
        if ((int) $member->original_sponsor_id !== (int) $sponsor->id) {
            // อีกแท็บ/อีกช่องทางเพิ่มคนนี้ไปก่อนแล้ว (คนละผู้แนะนำ) — ไม่แตะแถวนั้น
            return redirect()
                ->route('admin.mlm.members.show', $member)
                ->with('error', 'ผู้ใช้นี้ถูกเพิ่มเข้าสายงานไปแล้วจากอีกช่องทาง (รหัส '.$member->member_code.') — ไม่ได้เปลี่ยนผู้แนะนำ');
        }
        $placementSponsorId = (int) $member->unilevel_sponsor_id;

        $typeFailed = false;
        if ($validated['member_type'] === MlmMember::TYPE_BUSINESS && ! $member->isBusiness()) {
            try {
                $member = $tree->setType($member, MlmMember::TYPE_BUSINESS);
            } catch (\Throwable $e) {
                // สมาชิกถูกเพิ่มแล้ว แค่ยังเป็นผู้บริโภค — แจ้งให้ตั้งที่หน้ารายละเอียด ไม่ย้อนการเพิ่ม
                Log::error('Admin: เพิ่มสมาชิกแล้วแต่เลื่อนเป็นนักธุรกิจไม่สำเร็จ', ['member_id' => $member->id, 'error' => $e->getMessage()]);
                $typeFailed = true;
            }
        }

        Log::info('Admin: เพิ่มสมาชิกสายงาน', [
            'admin_id' => $request->user()?->id,
            'member_id' => $member->id,
            'sponsor_id' => $sponsor->id,
            'placement_sponsor_id' => $placementSponsorId,
            'member_type' => $member->member_type,
        ]);

        $message = 'เพิ่มสมาชิกแล้ว — รหัส '.$member->member_code
            .($placementSponsorId !== (int) $sponsor->id ? ' (ผังเต็ม จึงวางไว้ใต้สายของผู้แนะนำตามกติกาความกว้าง)' : '')
            .($member->isBusiness() ? ' · เป็นนักธุรกิจในผังผู้บริหารแล้ว' : '');

        return redirect()
            ->route('admin.mlm.members.show', $member)
            ->with($typeFailed ? 'error' : 'success', $typeFailed
                ? $message.' แต่เลื่อนเป็นนักธุรกิจไม่สำเร็จ — ตั้งระดับสมาชิกได้ที่หน้านี้'
                : $message);
    }

    /**
     * แผนหลักของระบบ (ใช้แผนเดียวทั้งระบบ) — เหมือนตอนสมัครเอง: is_default ก่อน ไม่มีค่อยเอาแผนแรก
     */
    private function defaultPlan(): ?MlmPlan
    {
        // ลำดับเดียวกับ FortuneAffiliateService::enrollUserUnderSponsor (ตัวที่สร้างสมาชิกจริง)
        return MlmPlan::where('is_default', true)->first()
            ?? MlmPlan::where('is_active', true)->orderBy('id')->first()
            ?? MlmPlan::orderBy('id')->first();
    }

    /**
     * ชนิดผังที่ขอผ่าน API — Binary เป็นระบบเดิม ให้เฉพาะตอนเปิด binary_enabled (ค่าอื่น = ผังผู้บริโภค)
     */
    private function requestedTreeType(Request $request): string
    {
        $binaryEnabled = filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN);

        return $binaryEnabled && $request->get('type') === 'binary' ? 'binary' : 'unilevel';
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
     * (2026-12-18) Binary เปิดได้เฉพาะเมื่อตั้ง binary_enabled · ความลึก 1–10 ชั้น
     */
    public function genealogy(MlmMember $member, Request $request, ConsumerTreeReadService $consumer)
    {
        $binaryEnabled = filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $treeType = $binaryEnabled && $request->get('type') === 'binary' ? 'binary' : 'unilevel';
        // ความลึก 1–10 (cap 10 กัน recursion หนักเกิน · ค่าแปลกๆ ใน URL ถูกแปลงเป็นตัวเลขก่อน)
        $maxDepth = max(1, min((int) $request->get('depth', 5), 10));

        try {
            $treeData = $this->genealogyService->getTreeData($member, $treeType, $maxDepth);
        } catch (\Exception $e) {
            Log::error('Admin genealogy error', ['member_id' => $member->id, 'error' => $e->getMessage()]);
            $treeData = null;
        }

        // บัญชีที่ลบแล้วยังเปิดผังได้ (ชื่อจาก users แบบ withTrashed)
        $member->load(['user' => fn ($q) => $q->withTrashed()]);

        // ตัวนับทีมจากผังจริง ไม่ใช้ total_direct_referrals / total_team_members ที่อาจค้าง (จาก PR #2783)
        $directReferrals = MlmMember::where('original_sponsor_id', $member->id)->count();
        $consumerTeamTotal = array_sum(array_map('count', $consumer->downlineLevels($member)));

        return view('admin.mlm.members.genealogy', compact(
            'member', 'treeData', 'treeType', 'maxDepth', 'binaryEnabled', 'directReferrals', 'consumerTeamTotal'
        ));
    }

    public function getTreeData(MlmMember $member, Request $request)
    {
        $treeType = $this->requestedTreeType($request);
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
        $treeType = $this->requestedTreeType($request);

        $bloodlineData = $this->genealogyService->getBloodlineData($member, $treeType);

        return response()->json([
            'success' => true,
            'data' => $bloodlineData,
        ]);
    }
}
