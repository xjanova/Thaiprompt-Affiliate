<?php

namespace App\Http\Controllers\Admin;

use App\Exports\PlatformOverviewExport;
use App\Exports\UnifiedReportExport;
use App\Http\Controllers\Controller;
use App\Services\Analytics\PlatformOverview;
use App\Services\UnifiedReportService;
use App\Support\Analytics\Period;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * UnifiedReportController - ศูนย์รวมรายงานของ Admin
 *
 * รวมรายงานจากทุกระบบมาไว้ที่เดียว:
 * - รายงานภาพรวมผู้บริหาร (Executive Summary)
 * - รายงาน MLM/Affiliate
 * - รายงาน E-commerce
 * - รายงานการเงิน
 * - รายงาน AI Bot
 * - รายงานโรงแรม
 * - รายงาน POS
 * - รายงาน Crypto/TPIX
 *
 * พร้อมส่งออก Excel และแสดงกราฟวิเคราะห์
 */
class UnifiedReportController extends Controller
{
    protected UnifiedReportService $reportService;

    /**
     * สร้าง controller พร้อม inject service
     */
    public function __construct(UnifiedReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    /**
     * หน้าหลักศูนย์รายงาน - แสดงรายการระบบทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $systems = $this->reportService->getAvailableSystems();

        return view('admin.unified-reports.index', [
            'systems' => $systems,
            'pageTitle' => 'ศูนย์รายงานรวม',
            'pageDescription' => 'รายงานจากทุกระบบในที่เดียว พร้อมส่งออก Excel และกราฟวิเคราะห์',
        ]);
    }

    /**
     * ภาพรวมแพลตฟอร์ม (Executive Summary)
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function executive(Request $request, PlatformOverview $overview)
    {
        $period = Period::fromRequest($request);
        $data = $overview->get($period);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'data' => $data]);
        }

        return view('admin.unified-reports.executive', ['overview' => $data, 'period' => $period, 'pageTitle' => 'ภาพรวมแพลตฟอร์ม']);
    }

    /**
     * รายงาน MLM/Affiliate
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function mlm(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getMlmReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.mlm', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงานสายงาน/Affiliate',
        ]);
    }

    /**
     * รายงาน E-commerce
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function ecommerce(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getEcommerceReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.ecommerce', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงาน E-commerce',
        ]);
    }

    /**
     * รายงานการเงิน/กระเป๋าเงิน
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function finance(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getFinanceReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.finance', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงานการเงิน',
        ]);
    }

    /**
     * รายงาน AI Bot
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function aiBot(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getAiBotReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.ai-bot', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงาน AI Bot',
        ]);
    }

    /**
     * รายงานโรงแรม
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function hotel(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getHotelReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.hotel', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงานโรงแรม',
        ]);
    }

    /**
     * รายงาน POS
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function pos(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getPosReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.pos', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงาน POS',
        ]);
    }

    /**
     * รายงาน Crypto/TPIX
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function crypto(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getCryptoReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.crypto', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงาน Crypto/TPIX',
        ]);
    }

    /**
     * รายงาน HRM/บุคลากร
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function hrm(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getHrmReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.hrm', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงานบุคลากร (HRM)',
        ]);
    }

    /**
     * รายงานการเรียนรู้
     *
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function learning(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = $this->reportService->getLearningReport($period);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        }

        return view('admin.unified-reports.learning', [
            'report' => $report,
            'period' => $period,
            'pageTitle' => 'รายงานการเรียนรู้',
        ]);
    }

    /**
     * ข้อมูลแนวโน้ม (AJAX endpoint สำหรับกราฟ)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trends(Request $request)
    {
        $period = Period::fromRequest($request);

        $trends = $this->reportService->getTrends($period);

        return response()->json([
            'success' => true,
            'data' => $trends,
        ]);
    }

    /**
     * ข้อมูลของรายงานหนึ่งประเภท ใช้ร่วมกันทั้ง Excel และ CSV (ตัวเลขในไฟล์ตรงกับหน้าจอ)
     */
    private function reportData(string $type, Period $period): array
    {
        $data = match ($type) {
            'mlm' => $this->reportService->getMlmReport($period),
            'ecommerce' => $this->reportService->getEcommerceReport($period),
            'finance' => $this->reportService->getFinanceReport($period),
            'ai_bot' => $this->reportService->getAiBotReport($period),
            'hotel' => $this->reportService->getHotelReport($period),
            'pos' => $this->reportService->getPosReport($period),
            'crypto' => $this->reportService->getCryptoReport($period),
            'hrm' => $this->reportService->getHrmReport($period),
            'learning' => $this->reportService->getLearningReport($period),
            default => abort(404),
        };

        // แปลง stdClass/Eloquent เป็น array ล้วน (fputcsv รับ object ไม่ได้)
        return json_decode(json_encode($data), true) ?: [];
    }

    /**
     * ส่งออกรายงานเป็น Excel
     *
     * @param  string  $type  ประเภทรายงาน
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export(Request $request, PlatformOverview $overview, string $type = 'executive')
    {
        $period = Period::fromRequest($request);
        $export = $type === 'executive'
            ? new PlatformOverviewExport($overview->get($period), $period)
            : new UnifiedReportExport($type, $this->reportData($type, $period));

        return Excel::download($export, "report-{$type}-".$this->fileDates($period).'.xlsx');
    }

    /**
     * ส่งออกรายงานเป็น CSV
     *
     * @param  string  $type  ประเภทรายงาน
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function exportCsv(Request $request, PlatformOverview $overview, string $type = 'executive')
    {
        $period = Period::fromRequest($request);
        $rows = $type === 'executive' ? (new PlatformOverviewExport($overview->get($period), $period))->rows() : null;
        $data = $rows === null ? $this->reportData($type, $period) : [];

        return response()->streamDownload(function () use ($rows, $data) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM ให้ Excel อ่านภาษาไทยถูก
            fwrite($file, "\xEF\xBB\xBF");
            if ($rows !== null) {
                foreach ($rows as $row) {
                    fputcsv($file, array_map([UnifiedReportExport::class, 'safeCell'], $row));
                }
            } else {
                fputcsv($file, ['รายการ', 'ค่า']);
                $this->flattenArrayToCsv($file, $data);
            }
            fclose($file);
        }, "report-{$type}-".$this->fileDates($period).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function fileDates(Period $period): string
    {
        return $period->from->toDateString().'_'.$period->to->toDateString();
    }

    /**
     * แปลง array เป็น CSV แบบ recursive
     *
     * @param  resource  $file
     */
    protected function flattenArrayToCsv($file, array $data, string $prefix = ''): void
    {
        foreach ($data as $key => $value) {
            $label = $prefix ? "{$prefix}.{$key}" : $key;

            if (is_array($value)) {
                if (isset($value[0]) && is_array($value[0])) {
                    // เป็น array of objects
                    foreach ($value as $i => $item) {
                        $this->flattenArrayToCsv($file, $item, "{$label}[{$i}]");
                    }
                } else {
                    $this->flattenArrayToCsv($file, $value, $label);
                }
            } else {
                fputcsv($file, [$label, UnifiedReportExport::safeCell($value)]);
            }
        }
    }

    /**
     * Dashboard วิเคราะห์ธุรกิจ (Business Intelligence)
     *
     * @return \Illuminate\View\View
     */
    public function businessIntelligence(Request $request)
    {
        $period = Period::fromRequest($request);
        $summary = $this->reportService->getExecutiveSummary($period);
        $trends = $this->reportService->getTrends($period);
        $mlmReport = $this->reportService->getMlmReport($period);
        $ecommerceReport = $this->reportService->getEcommerceReport($period);
        $financeReport = $this->reportService->getFinanceReport($period);

        return view('admin.unified-reports.business-intelligence', [
            'summary' => $summary,
            'trends' => $trends,
            'mlmReport' => $mlmReport,
            'ecommerceReport' => $ecommerceReport,
            'financeReport' => $financeReport,
            'period' => $period,
            'pageTitle' => 'Business Intelligence Dashboard',
            'pageDescription' => 'วิเคราะห์ภาพรวมธุรกิจจากทุกมิติ',
        ]);
    }

    /**
     * เปรียบเทียบช่วงเวลา (Period Comparison)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function compare(Request $request)
    {
        $period1 = Period::preset((string) $request->string('period1', 'month'));
        $period2 = Period::preset((string) $request->string('period2', 'year'));

        $data1 = $this->reportService->getExecutiveSummary($period1);
        $data2 = $this->reportService->getExecutiveSummary($period2);

        // คำนวณการเปลี่ยนแปลง
        $comparison = [
            'users' => [
                'period1' => $data1['users']['new'],
                'period2' => $data2['users']['new'],
                'change' => $this->calculateChange($data1['users']['new'], $data2['users']['new']),
            ],
            'revenue' => [
                'period1' => $data1['revenue']['total'],
                'period2' => $data2['revenue']['total'],
                'change' => $this->calculateChange($data1['revenue']['total'], $data2['revenue']['total']),
            ],
            'mlm_commissions' => [
                'period1' => $data1['mlm']['total_commissions'],
                'period2' => $data2['mlm']['total_commissions'],
                'change' => $this->calculateChange($data1['mlm']['total_commissions'], $data2['mlm']['total_commissions']),
            ],
            'ecommerce_orders' => [
                'period1' => $data1['ecommerce']['total_orders'],
                'period2' => $data2['ecommerce']['total_orders'],
                'change' => $this->calculateChange($data1['ecommerce']['total_orders'], $data2['ecommerce']['total_orders']),
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $comparison,
        ]);
    }

    /**
     * คำนวณเปอร์เซ็นต์การเปลี่ยนแปลง
     */
    protected function calculateChange(float $current, float $previous): array
    {
        if ($previous == 0) {
            return [
                'percentage' => $current > 0 ? 100 : 0,
                'direction' => $current > 0 ? 'up' : 'neutral',
            ];
        }

        $percentage = (($current - $previous) / $previous) * 100;

        return [
            'percentage' => round($percentage, 2),
            'direction' => $percentage > 0 ? 'up' : ($percentage < 0 ? 'down' : 'neutral'),
        ];
    }
}
