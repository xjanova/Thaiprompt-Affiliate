<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FortuneCommission;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\MlmMember;
use App\Services\FortuneCommissionAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FortuneCommissionController
 *
 * จัดการคอมมิชชั่นดูดวง (แยกจาก MLM commissions)
 * - ภาพรวม: ดูสถิติ + ประวัติคอมมิชชั่นทั้งหมด
 * - จัดการ: อนุมัติ/ปฏิเสธ/จ่ายเงิน/ปรับจำนวน/Export CSV/สร้างมือ
 */
class FortuneCommissionController extends Controller
{
    /**
     * ภาพรวมคอมมิชชั่นดูดวง (Dashboard)
     *
     * แสดงสถิติ + ตารางประวัติคอมมิชชั่นทั้งหมด (filter ได้)
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        // ดึง filters
        $filters = $this->getFilters($request);

        // คำนวณสถิติ
        $stats = FortuneCommission::getStats($filters);

        // ดึงรายการคอมมิชชั่น พร้อม filter
        $commissions = $this->buildQuery($request)
            ->with(['user', 'fromUser', 'reading'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('admin.fortune.commissions.index', [
            'commissions' => $commissions,
            'stats' => $stats,
            'filters' => $filters,
            'pageTitle' => 'ภาพรวมคอมมิชชั่นดูดวง',
        ]);
    }

    /**
     * จัดการคอมมิชชั่นดูดวง (Management)
     *
     * แสดง bulk actions + settings + ตารางจัดการ
     *
     * @return \Illuminate\View\View
     */
    public function manage(Request $request)
    {
        // ดึง filters
        $filters = $this->getFilters($request);

        // คำนวณสถิติ
        $stats = FortuneCommission::getStats($filters);

        // ดึงรายการคอมมิชชั่น พร้อม filter
        $commissions = $this->buildQuery($request)
            ->with(['user', 'fromUser', 'reading'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        // ดึงการตั้งค่าคอมมิชชั่น
        $settings = FortuneTellingSetting::first();

        return view('admin.fortune.commissions.manage', [
            'commissions' => $commissions,
            'stats' => $stats,
            'filters' => $filters,
            'settings' => $settings,
            'pageTitle' => 'จัดการคอมมิชชั่นดูดวง',
        ]);
    }

    /**
     * แสดงรายละเอียดคอมมิชชั่น (JSON สำหรับ modal)
     */
    public function show(FortuneCommission $commission): JsonResponse
    {
        $commission->load(['user', 'fromUser', 'reading', 'mlmMember', 'fromMlmMember']);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $commission->id,
                'user' => $commission->user ? [
                    'id' => $commission->user->id,
                    'name' => $commission->user->name,
                    'email' => $commission->user->email,
                ] : null,
                'from_user' => $commission->fromUser ? [
                    'id' => $commission->fromUser->id,
                    'name' => $commission->fromUser->name,
                    'email' => $commission->fromUser->email,
                ] : null,
                'reading' => $commission->reading ? [
                    'id' => $commission->reading->id,
                    'reading_type' => $commission->reading->reading_type ?? '-',
                    'amount_paid' => $commission->reading->amount_paid,
                    'created_at' => $commission->reading->created_at?->format('d/m/Y H:i'),
                ] : null,
                'level' => $commission->level,
                'level_name' => $commission->level_name,
                'commission_type' => $commission->commission_type,
                'commission_rate' => $commission->commission_rate,
                'amount' => $commission->amount,
                'reading_price' => $commission->reading_price,
                'status' => $commission->status,
                'status_name' => $commission->status_name,
                'notes' => $commission->notes,
                'approved_at' => $commission->approved_at?->format('d/m/Y H:i'),
                'paid_at' => $commission->paid_at?->format('d/m/Y H:i'),
                'rejected_at' => $commission->rejected_at?->format('d/m/Y H:i'),
                'created_at' => $commission->created_at?->format('d/m/Y H:i'),
            ],
        ]);
    }

    /**
     * อนุมัติคอมมิชชั่น (bulk)
     */
    public function approve(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'commission_ids' => 'required|array',
            'commission_ids.*' => 'exists:fortune_commissions,id',
        ]);

        $count = app(FortuneCommissionAdminService::class)->approve($validated['commission_ids']);

        return response()->json([
            'success' => true,
            'message' => "อนุมัติ {$count} รายการสำเร็จ",
            'count' => $count,
        ]);
    }

    /**
     * ปฏิเสธคอมมิชชั่น
     */
    public function reject(Request $request, FortuneCommission $commission): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $result = app(FortuneCommissionAdminService::class)->reject($commission, $validated['reason'] ?? null);

        if (! $result) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถปฏิเสธได้ (สถานะปัจจุบัน: '.$commission->status_name.')',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'ปฏิเสธคอมมิชชั่นสำเร็จ',
        ]);
    }

    /**
     * ปรับจำนวนเงินคอมมิชชั่น — เฉพาะรายการที่ยังไม่จ่าย (ดู FortuneCommissionAdminService::adjust)
     */
    public function adjustAmount(Request $request, FortuneCommission $commission): JsonResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
            'reason' => 'nullable|string|max:500',
        ]);

        $oldAmount = $commission->amount;
        $newAmount = (float) $validated['amount'];

        $error = app(FortuneCommissionAdminService::class)->adjust($commission, $newAmount, $validated['reason'] ?? null);
        if ($error !== null) {
            return response()->json(['success' => false, 'message' => $error], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "ปรับจำนวนเงินจาก {$oldAmount} เป็น {$newAmount} บาท สำเร็จ",
        ]);
    }

    /**
     * จ่ายคอมมิชชั่นเข้า wallet (bulk) — ล็อกแถว+กระเป๋า (ดู FortuneCommissionAdminService::payOut)
     */
    public function payOut(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'commission_ids' => 'required|array',
            'commission_ids.*' => 'exists:fortune_commissions,id',
        ]);

        ['count' => $count, 'errors' => $errors] = app(FortuneCommissionAdminService::class)
            ->payOut($validated['commission_ids']);

        $message = "จ่ายเงิน {$count} รายการสำเร็จ";
        if (count($errors) > 0) {
            $message .= ' (ล้มเหลว '.count($errors).' รายการ)';
        }

        return response()->json([
            'success' => $count > 0,
            'message' => $message,
            'count' => $count,
            'errors' => $errors,
        ]);
    }

    /**
     * Export CSV คอมมิชชั่นดูดวง
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $commissions = $this->buildQuery($request)
            ->with(['user', 'fromUser', 'reading'])
            ->orderBy('created_at', 'desc')
            ->get();

        $dateFrom = $request->input('date_from', now()->startOfMonth()->format('Y-m-d'));
        $dateTo = $request->input('date_to', now()->format('Y-m-d'));
        $filename = "fortune_commissions_{$dateFrom}_to_{$dateTo}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($commissions) {
            $file = fopen('php://output', 'w');

            // BOM สำหรับ UTF-8
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // หัวตาราง
            fputcsv($file, [
                'ID',
                'วันที่',
                'ผู้รับคอมมิชชั่น',
                'Email ผู้รับ',
                'จากผู้ใช้',
                'บิลดูดวง #',
                'ชั้น',
                'ประเภท',
                'อัตรา',
                'จำนวน (บาท)',
                'ราคาดูดวง',
                'สถานะ',
                'วันที่จ่าย',
                'หมายเหตุ',
            ]);

            // ข้อมูล
            foreach ($commissions as $c) {
                fputcsv($file, [
                    $c->id,
                    $c->created_at?->format('Y-m-d H:i:s'),
                    $c->user?->name ?? '-',
                    $c->user?->email ?? '-',
                    $c->fromUser?->name ?? '-',
                    $c->fortune_reading_id,
                    $c->level === 1 ? 'L1 (สายตรง)' : 'L2 (ชั้นหลาน)',
                    $c->commission_type === 'percent' ? 'เปอร์เซ็นต์' : 'คงที่',
                    $c->commission_rate,
                    $c->amount,
                    $c->reading_price,
                    $c->status_name,
                    $c->paid_at?->format('Y-m-d H:i:s') ?? '-',
                    $c->notes ?? '-',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * อัพเดทการตั้งค่าคอมมิชชั่น L1/L2
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fortune_level1_commission_type' => 'required|in:fixed,percent',
            'fortune_level1_commission_amount' => 'required|numeric|min:0',
            'fortune_level2_enabled' => 'required|boolean',
            'fortune_level2_commission_type' => 'required|in:fixed,percent',
            'fortune_level2_commission_amount' => 'required|numeric|min:0',
            // 🌙 บิลจากเว็บ/แอพจันทรา — % ของยอดบิล
            'fortune_juntra_l1_percent' => 'sometimes|numeric|min:0|max:100',
            'fortune_juntra_l2_enabled' => 'sometimes|boolean',
            'fortune_juntra_l2_percent' => 'sometimes|numeric|min:0|max:100',
        ]);

        $settings = FortuneTellingSetting::first();
        if (! $settings) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบการตั้งค่าดูดวง',
            ], 404);
        }

        app(FortuneCommissionAdminService::class)->updateRates($settings, $validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกการตั้งค่าสำเร็จ',
        ]);
    }

    /**
     * สร้างคอมมิชชั่นด้วยตนเอง (Manual)
     *
     * 🔧 (2026-09-21) บิลบังคับ — fortune_commissions.fortune_reading_id เป็น NOT NULL
     *   เดิมปล่อยว่างได้แล้วไปพังตอน insert (strict mode)
     */
    public function createManual(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'from_user_id' => 'required|exists:users,id',
            'fortune_reading_id' => 'required|exists:fortune_readings,id',
            'level' => 'required|in:1,2',
            'amount' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:500',
        ]);

        // 🌙 (2026-09-23) บิลจันทราก่อนเปิดระบบค่าแนะนำมีไว้นับสิทธิ์เท่านั้น — เจ้าของสั่งไม่จ่ายย้อนหลัง
        if (FortuneReading::find($validated['fortune_reading_id'])?->isJuntraHistoryBill()) {
            return response()->json([
                'success' => false,
                'message' => 'บิลนี้จ่ายก่อนเปิดระบบค่าแนะนำของจันทรา — ไม่มีค่าแนะนำย้อนหลัง',
            ], 422);
        }

        $commission = app(FortuneCommissionAdminService::class)->createManual($validated);

        return response()->json([
            'success' => true,
            'message' => "สร้างคอมมิชชั่น #{$commission->id} สำเร็จ",
            'data' => $commission,
        ]);
    }

    // ===== ผังสายงานดูดวง =====

    /**
     * แสดงผังสายงานดูดวง (Referral Tree)
     *
     * แสดงโครงสร้าง sponsor → ผู้ถูกแนะนำ เฉพาะระบบดูดวง
     * พร้อมข้อมูลคอมมิชชั่น L1/L2 ในแต่ละ node
     *
     * @return \Illuminate\View\View
     */
    public function referralTree(Request $request)
    {
        // ดึงรายชื่อสมาชิกที่มีคอมมิชชั่นดูดวง (เป็น sponsor หรือ receiver)
        $memberIds = FortuneCommission::select('mlm_member_id')
            ->whereNotNull('mlm_member_id')
            ->distinct()
            ->pluck('mlm_member_id')
            ->merge(
                FortuneCommission::select('from_mlm_member_id')
                    ->whereNotNull('from_mlm_member_id')
                    ->distinct()
                    ->pluck('from_mlm_member_id')
            )
            ->unique()
            ->values();

        $members = MlmMember::with('user')
            ->whereIn('id', $memberIds)
            ->orWhereHas('directReferrals', function ($q) use ($memberIds) {
                $q->whereIn('id', $memberIds);
            })
            ->orderBy('created_at', 'desc')
            ->limit(200)
            ->get();

        // ถ้าไม่มีสมาชิกที่เกี่ยวข้อง ดึงทั้งหมด
        if ($members->isEmpty()) {
            $members = MlmMember::with('user')
                ->orderBy('created_at', 'desc')
                ->limit(100)
                ->get();
        }

        return view('admin.fortune.referral-tree.index', [
            'members' => $members,
            'pageTitle' => 'ผังสายงานดูดวง',
        ]);
    }

    /**
     * ดึงข้อมูล tree สำหรับแสดงผัง (JSON API)
     *
     * สร้าง tree data จาก MlmMember + fortune commission info
     */
    public function getReferralTreeData(MlmMember $member, Request $request): JsonResponse
    {
        $maxDepth = min((int) $request->get('depth', 5), 10);

        try {
            $treeData = $this->buildFortuneTree($member, $maxDepth);

            return response()->json([
                'success' => true,
                'data' => $treeData,
            ]);
        } catch (\Exception $e) {
            Log::error('Fortune referral tree error', [
                'member_id' => $member->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดผังสายงาน',
            ], 500);
        }
    }

    /**
     * สร้าง tree data สำหรับผังสายงานดูดวง
     *
     * ดึงสมาชิกทีละชั้น และรวมค่าคอมมิชชันครั้งเดียว — เดิมยิง query 2 ครั้งต่อสมาชิก 1 คน
     *
     * @param  MlmMember  $root  สมาชิกตั้งต้น
     * @param  int  $maxDepth  ความลึกสูงสุด
     */
    private function buildFortuneTree(MlmMember $root, int $maxDepth): array
    {
        $root->loadMissing('user.currentRank');

        $members = collect([$root->id => $root]);
        $childrenOf = [];
        $level = [$root->id];

        for ($depth = 0; $depth < $maxDepth && $level; $depth++) {
            $children = MlmMember::with('user.currentRank')
                ->whereIn('original_sponsor_id', $level)
                ->whereNotIn('id', $members->keys())
                ->orderBy('created_at')
                ->get();

            foreach ($children as $child) {
                $members->put($child->id, $child);
                $childrenOf[$child->original_sponsor_id][] = $child->id;
            }
            $level = $children->pluck('id')->all();
        }

        $stats = FortuneCommission::earned()->whereIn('user_id', $members->pluck('user_id')->filter()->unique())
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) as total_count, COALESCE(SUM(amount), 0) as total_amount')
            ->get()
            ->keyBy('user_id');

        $node = function (int $id) use (&$node, $members, $childrenOf, $stats): array {
            $member = $members[$id];
            $stat = $stats->get($member->user_id);

            return [
                'id' => $member->id,
                'name' => $member->user?->name ?? 'Unknown',
                'code' => $member->member_code ?? '-',
                'avatar' => $member->user?->profile_picture_url,
                'status' => $member->status ?? 'active',
                'rank' => $member->user?->currentRank?->name ?? '-',
                'pv' => (float) ($member->total_pv ?? 0),
                'total_earnings' => (float) ($stat->total_amount ?? 0),
                'commission_count' => (int) ($stat->total_count ?? 0),
                'children' => array_map($node, $childrenOf[$id] ?? []),
            ];
        };

        return $node($root->id);
    }

    // ===== Private Methods =====

    /**
     * ดึง filters จาก request
     */
    private function getFilters(Request $request): array
    {
        return [
            'status' => $request->input('status', 'all'),
            'level' => $request->input('level', 'all'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'search' => $request->input('search'),
        ];
    }

    /**
     * สร้าง query จาก filters
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function buildQuery(Request $request)
    {
        return app(FortuneCommissionAdminService::class)->query($this->getFilters($request));
    }
}
