<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPvTransaction;
use App\Services\MlmAdminOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MlmReportController extends Controller
{
    public function index()
    {
        return view('admin.mlm.reports.index');
    }

    /**
     * แดชบอร์ดสายงาน — ระดับสมาชิก · ผังผู้บริโภค (PV) · ผังผู้บริหาร (GP) · การแบ่ง GP + CEO/คีย์แมน
     *
     * (2026-12-18) เลิกตัวกรอง "แผน MLM" — ระบบบังคับใช้แผนเดียว (Global) ทั้งระบบแล้ว
     */
    public function dashboard(MlmAdminOverviewService $overview)
    {
        return view('admin.mlm.reports.dashboard', $overview->dashboard());
    }

    /**
     * ตัวดูผังผู้บริหารทั้งระบบ (JSON) — ไม่ส่ง parent = นักธุรกิจบนสุดของผัง · ส่ง parent = ลูกนักธุรกิจตรงของคนนั้น
     */
    public function managementTree(Request $request, MlmAdminOverviewService $overview): JsonResponse
    {
        $page = max(1, min((int) $request->query('page', 1), 100000));
        $parentId = (int) $request->query('parent', 0);

        if ($parentId <= 0) {
            return response()->json(['success' => true, 'data' => $overview->managementTops($page)]);
        }

        $owner = MlmMember::find($parentId);
        if (! $owner || ! $owner->isBusiness()) {
            return response()->json(['success' => false, 'message' => 'ไม่พบนักธุรกิจคนนี้ในผังผู้บริหาร (อาจถูกเปลี่ยนเป็นผู้บริโภคแล้ว)'], 404);
        }

        return response()->json(['success' => true, 'data' => $overview->managementChildren($owner, $page)]);
    }

    /**
     * ค้นหานักธุรกิจในผังผู้บริหาร (JSON) — ชื่อ / อีเมล / เบอร์ / รหัสสมาชิก อย่างน้อย 2 ตัวอักษร
     */
    public function managementSearch(Request $request, MlmAdminOverviewService $overview): JsonResponse
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 60);

        return response()->json(['success' => true, 'data' => $overview->managementSearch($q)]);
    }

    public function memberGrowth(Request $request)
    {
        $planId = $request->get('plan_id');
        $period = $request->get('period', '30'); // days

        $startDate = now()->subDays($period);

        $query = MlmMember::selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->where('created_at', '>=', $startDate)
            ->groupBy('date')
            ->orderBy('date');

        if ($planId) {
            $query->where('mlm_plan_id', $planId);
        }

        $data = $query->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function commissionTrends(Request $request)
    {
        $planId = $request->get('plan_id');
        $period = $request->get('period', '30'); // days

        $startDate = now()->subDays($period);

        $query = MlmCommission::selectRaw('
                DATE(created_at) as date,
                COUNT(*) as count,
                SUM(commission_amount) as total_amount
            ')
            ->where('created_at', '>=', $startDate)
            ->groupBy('date')
            ->orderBy('date');

        if ($planId) {
            $query->where('mlm_plan_id', $planId);
        }

        $data = $query->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function pvAnalytics(Request $request)
    {
        $planId = $request->get('plan_id');

        $query = MlmPvTransaction::selectRaw('
                transaction_type,
                COUNT(*) as count,
                SUM(pv_amount) as total_pv,
                SUM(sales_amount) as total_sales
            ')
            ->groupBy('transaction_type');

        if ($planId) {
            $query->where('mlm_plan_id', $planId);
        }

        $data = $query->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function topPerformers(Request $request)
    {
        $planId = $request->get('plan_id');
        $limit = $request->get('limit', 10);
        $metric = $request->get('metric', 'earnings'); // earnings, pv, referrals

        $query = MlmMember::with('user');

        if ($planId) {
            $query->where('mlm_plan_id', $planId);
        }

        switch ($metric) {
            case 'pv':
                $query->orderBy('total_pv', 'desc');
                break;
            case 'referrals':
                $query->orderBy('total_direct_referrals', 'desc');
                break;
            default:
                $query->orderBy('total_earnings', 'desc');
        }

        $members = $query->limit($limit)->get();

        return response()->json([
            'success' => true,
            'data' => $members,
        ]);
    }

    public function commissionByType(Request $request)
    {
        $planId = $request->get('plan_id');

        $query = MlmCommission::selectRaw('
                type,
                COUNT(*) as count,
                SUM(commission_amount) as total_amount
            ')
            ->groupBy('type');

        if ($planId) {
            $query->where('mlm_plan_id', $planId);
        }

        $data = $query->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function levelAnalysis(Request $request)
    {
        $planId = $request->get('plan_id');

        $query = MlmMember::selectRaw('
                unilevel_level as level,
                COUNT(*) as member_count,
                SUM(total_pv) as total_pv,
                AVG(total_earnings) as avg_earnings
            ')
            ->groupBy('unilevel_level')
            ->orderBy('unilevel_level');

        if ($planId) {
            $query->where('mlm_plan_id', $planId);
        }

        $data = $query->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function binaryAnalysis(Request $request)
    {
        $planId = $request->get('plan_id');

        $query = MlmMember::selectRaw('
                COUNT(*) as total_members,
                AVG(left_leg_pv) as avg_left_pv,
                AVG(right_leg_pv) as avg_right_pv,
                SUM(left_leg_members) as total_left_members,
                SUM(right_leg_members) as total_right_members
            ');

        if ($planId) {
            $query->where('mlm_plan_id', $planId);
        }

        $data = $query->first();

        // Get balance statistics
        $balanceQuery = MlmMember::selectRaw('
                CASE
                    WHEN left_leg_pv > right_leg_pv THEN "left_heavy"
                    WHEN right_leg_pv > left_leg_pv THEN "right_heavy"
                    ELSE "balanced"
                END as balance,
                COUNT(*) as count
            ')
            ->groupBy('balance');

        if ($planId) {
            $balanceQuery->where('mlm_plan_id', $planId);
        }

        $balanceData = $balanceQuery->get();

        return response()->json([
            'success' => true,
            'data' => $data,
            'balance' => $balanceData,
        ]);
    }

    /**
     * Export สมาชิกทั้งหมดเป็น CSV — มีประเภทสมาชิก (ผู้บริโภค/นักธุรกิจ) + รหัสแม่ทั้งสองผัง
     *
     * (2026-12-18) เปลี่ยนจาก sprintf เป็น fputcsv: ชื่อที่มีจุลภาค/ขึ้นบรรทัดใหม่เคยทำคอลัมน์เพี้ยน
     * · ใส่ BOM ให้ Excel อ่านภาษาไทยถูก · ทยอยอ่านทีละ 500 แถว (สมาชิกเยอะไม่กินหน่วยความจำ)
     */
    public function exportMembers(): StreamedResponse
    {
        return $this->streamCsv('mlm_members_'.now()->format('Y-m-d').'.csv', function ($out) {
            fputcsv($out, ['รหัสสมาชิก', 'ชื่อ', 'อีเมล', 'ประเภท', 'สถานะ', 'ผู้แนะนำ (ผังผู้บริโภค)', 'แม่ในผังผู้บริหาร', 'เป็นนักธุรกิจเมื่อ', 'PV สะสม', 'รายได้สะสม', 'สมัครเมื่อ']);

            MlmMember::with(['user:id,name,email', 'unilevelSponsor:id,member_code', 'managementSponsor:id,member_code'])
                ->chunkById(500, function ($members) use ($out) {
                    foreach ($members as $m) {
                        fputcsv($out, $this->csvRow([
                            $m->member_code,
                            $m->user?->name,
                            $m->user?->email,
                            $m->isBusiness() ? 'นักธุรกิจ' : 'ผู้บริโภค',
                            self::CSV_STATUS_LABELS[$m->status] ?? $m->status,
                            $m->unilevelSponsor?->member_code,
                            $m->isBusiness() ? ($m->managementSponsor?->member_code ?? 'บนสุดของผัง') : '',
                            $m->business_since?->format('Y-m-d H:i'),
                            $m->total_pv,
                            $m->total_earnings,
                            ($m->joined_at ?? $m->created_at)?->format('Y-m-d H:i'),
                        ]));
                    }
                });
        });
    }

    /**
     * Export คอม PV (ผังผู้บริโภค) เป็น CSV — กรองสถานะได้ด้วย ?status=
     *
     * ค่าบริหารสายงานจาก GP ไม่อยู่ในไฟล์นี้ (คนละตาราง: gp_split_payouts)
     */
    public function exportCommissions(Request $request): StreamedResponse
    {
        $status = $request->query('status');

        return $this->streamCsv('mlm_commissions_'.now()->format('Y-m-d').'.csv', function ($out) use ($status) {
            fputcsv($out, ['วันที่', 'รหัสสมาชิก', 'ชื่อสมาชิก', 'ประเภท', 'ชั้น', 'จำนวนเงิน', 'สถานะ', 'จ่ายเมื่อ']);

            MlmCommission::with(['member:id,user_id,member_code', 'member.user:id,name'])
                ->when(is_string($status) && $status !== '', fn ($q) => $q->where('status', $status))
                ->chunkById(500, function ($rows) use ($out) {
                    foreach ($rows as $c) {
                        fputcsv($out, $this->csvRow([
                            $c->created_at?->format('Y-m-d H:i'),
                            $c->member?->member_code,
                            // F8: แถว pooled (เงินกอง) ไม่มีเจ้าของ
                            $c->member?->user?->name ?? ($c->status === MlmCommission::STATUS_POOLED ? 'กองกลาง MLM' : '-'),
                            MlmAdminOverviewService::COMMISSION_TYPE_LABELS[$c->type] ?? $c->type,
                            $c->level,
                            $c->commission_amount,
                            self::CSV_STATUS_LABELS[$c->status] ?? $c->status,
                            $c->paid_at?->format('Y-m-d H:i'),
                        ]));
                    }
                });
        });
    }

    /**
     * ป้ายสถานะภาษาไทยในไฟล์ CSV (สมาชิก: active/inactive/suspended · คอม: pending…clawback/pooled)
     */
    private const CSV_STATUS_LABELS = [
        'active' => 'ใช้งาน',
        'inactive' => 'ไม่ใช้งาน',
        'suspended' => 'ระงับ',
        'pending' => 'รออนุมัติ',
        'approved' => 'อนุมัติแล้ว',
        'paid' => 'จ่ายแล้ว',
        'rejected' => 'ปฏิเสธ',
        'cancelled' => 'ยกเลิก',
        'clawback' => 'เรียกคืน',
        'pooled' => 'เข้ากองกลาง',
    ];

    /**
     * ส่งไฟล์ CSV แบบสตรีม (BOM UTF-8 นำหน้าให้ Excel อ่านไทยได้)
     */
    private function streamCsv(string $filename, callable $write): StreamedResponse
    {
        return response()->streamDownload(function () use ($write) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $write($out);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * กันสูตรใน Excel (CSV injection): ค่าที่ขึ้นต้นด้วย = + - @ หรือ tab → เติม ' นำหน้า
     *
     * @param  array<int, mixed>  $cells
     * @return array<int, string>
     */
    private function csvRow(array $cells): array
    {
        return array_map(function ($v) {
            $s = $v === null ? '' : (string) $v;

            return $s !== '' && ! is_numeric($s) && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$s : $s;
        }, $cells);
    }
}
