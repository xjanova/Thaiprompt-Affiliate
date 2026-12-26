<?php

namespace App\Http\Controllers\User;

use App\Exports\UnifiedReportExport;
use App\Http\Controllers\Controller;
use App\Services\ZoneAppointmentService;
use App\Services\ZoneMapService;
use App\Services\ZoneReportPaper;
use App\Services\ZoneReportService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * รายงานการจองเขต: ตาราง ใบพิมพ์ และไฟล์ CSV (เจ้าของสั่ง 2026-12-25)
 *
 * สิทธิ์: ไอดี CEO และซูเปอร์แอดมินเท่านั้น (ชุดเดียวกับหน้าแต่งตั้งผู้จัดการเขต) — เช็คที่ server ทุก action
 */
class ZoneReportController extends Controller
{
    private const PER_PAGE = 50;

    private const VIEWS = ['zones' => 'รายเขต', 'provinces' => 'รายจังหวัด', 'managers' => 'รายผู้จัดการ'];

    public function __construct(
        private readonly ZoneReportService $report,
        private readonly ZoneReportPaper $paper,
        private readonly ZoneAppointmentService $appointments,
    ) {}

    /**
     * ตารางรายงานบนจอ
     */
    public function index(Request $request)
    {
        $this->authorizeReport($request);
        $filters = $this->filters($request);
        $rows = $this->report->filtered($filters);
        $view = array_key_exists((string) $request->query('view'), self::VIEWS) ? (string) $request->query('view') : 'zones';
        $provinces = $this->report->provinces($rows);

        $page = max(1, $request->integer('page', 1));
        $items = array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return view('user.zone-map.report', [
            'view' => $view,
            'views' => self::VIEWS,
            'filters' => $filters,
            'query' => array_filter($filters),
            'totals' => $this->report->totals($rows),
            'allTotals' => $this->report->totals($this->report->rows()),
            'zones' => $view === 'zones' ? (new LengthAwarePaginator($items, count($rows), self::PER_PAGE, $page, ['path' => $request->url()]))->appends(array_filter($filters)) : null,
            'history' => $view === 'zones' ? $this->report->history(array_column($items, 'code')) : [],
            'provinces' => $view === 'provinces' ? $provinces : [],
            'managers' => $view === 'managers' ? $this->report->managers($rows) : [],
            'managerOptions' => $this->report->managers($this->report->rows()),
            'provinceOptions' => $this->report->provinceOptions(),
            'sheets' => $this->paper->counts($provinces, ZoneReportPaper::columns($filters['status'])),
        ]);
    }

    /**
     * ใบพิมพ์ A4 (ใช้ตัวกรองเดียวกับตาราง)
     */
    public function print(Request $request)
    {
        $this->authorizeReport($request);
        // กระดาษเรียงตามจังหวัดเสมอ
        $filters = ['sort' => null] + $this->filters($request);
        $rows = $this->report->filtered($filters);
        $provinces = $this->report->provinces($rows);
        $columns = ZoneReportPaper::columns($filters['status']);
        $layout = array_key_exists((string) $request->query('layout'), ZoneReportPaper::LAYOUTS)
            ? (string) $request->query('layout')
            : ($filters['province'] ? 'province' : 'save');

        return view('zone-report.print', [
            'layout' => $layout,
            'columns' => $columns,
            'filters' => $filters,
            'query' => array_filter($filters),
            // จังหวัดละแผ่นมีชื่อจังหวัดและภาคเป็นหัวอยู่แล้ว ไม่ต้องเขียนซ้ำ
            'about' => $this->describe($layout === 'province' ? ['province' => null, 'region' => null] + $filters : $filters),
            'totals' => $this->report->totals($rows),
            'provinces' => $provinces,
            'pages' => match ($layout) {
                'save' => $this->paper->save($provinces, $columns),
                'province' => $this->paper->province($provinces),
                default => $provinces === [] ? [] : [$provinces],
            },
            'sheets' => $this->paper->counts($provinces, $columns),
            'printedAt' => ZoneReportService::thaiDate(now()).' '.now()->format('H:i').' น.',
        ]);
    }

    /**
     * ไฟล์ CSV เปิดใน Excel ได้ (ตามตัวกรอง)
     */
    public function csv(Request $request): StreamedResponse
    {
        $this->authorizeReport($request);
        $rows = $this->report->filtered($this->filters($request));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ภาค', 'จังหวัด', 'อำเภอ', 'รหัสอำเภอ', 'สถานะ', 'ผู้จัดการเขต', 'ชื่อบัญชี', 'รหัสสมาชิก', 'เบอร์โทร', 'จองเมื่อ', 'ร้านในระบบ', 'ออฟฟิศ']);
            foreach ($rows as $r) {
                fputcsv($out, array_map([UnifiedReportExport::class, 'safeCell'], [
                    ZoneMapService::REGIONS[$r['region']] ?? '', $r['province'], $r['name'], $r['code'], ZoneReportService::STATUSES[$r['status']],
                    $r['manager']['name'] ?? '', $r['manager']['account'] ?? '', $r['manager']['code'] ?? '', $r['manager']['phone'] ?? '',
                    $r['since']?->format('Y-m-d') ?? '', $r['shops'], $r['manager']['office'] ?? '',
                ]));
            }
            fclose($out);
        }, 'zone-report-'.now()->format('Ymd-Hi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizeReport(Request $request): void
    {
        abort_unless($this->appointments->canManage($request->user()), 403, 'เฉพาะ CEO และผู้ดูแลระบบสูงสุดเท่านั้น');
    }

    /**
     * ตัวกรองที่ใช้ได้จริง (ค่าแปลก ๆ ใน URL = ไม่กรอง)
     *
     * @return array{status: string|null, region: string|null, province: string|null, manager: int|null, q: string|null, sort: string|null}
     */
    private function filters(Request $request): array
    {
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $pick = fn (string $key, array $allowed) => in_array($text($key), array_map('strval', $allowed), true) ? $text($key) : null;

        return [
            'status' => $pick('status', array_keys(ZoneReportService::STATUSES)),
            'region' => $pick('region', array_keys(ZoneMapService::REGIONS)),
            'province' => $pick('province', array_merge(...array_map('array_keys', array_values($this->report->provinceOptions())))),
            'manager' => ctype_digit($text('manager')) && (int) $text('manager') > 0 ? (int) $text('manager') : null,
            'q' => mb_substr($text('q'), 0, 60) ?: null,
            'sort' => $pick('sort', array_keys(ZoneReportService::SORTS)),
        ];
    }

    /**
     * คำอธิบายตัวกรองบนหัวกระดาษ (ว่าง = ไม่ได้กรอง)
     *
     * @param  array<string, mixed>  $filters
     */
    private function describe(array $filters): string
    {
        $provinces = array_replace(...array_values($this->report->provinceOptions()));
        $parts = array_filter([
            $filters['status'] ? 'เฉพาะเขตที่'.['booked' => 'มีผู้ดูแล', 'pending' => 'รออนุมัติ', 'free' => 'ว่าง'][$filters['status']] : null,
            $filters['province'] ? ($filters['province'] === '10' ? '' : 'จังหวัด').$provinces[$filters['province']] : (ZoneMapService::REGIONS[$filters['region']] ?? null),
            $filters['manager'] ? 'ผู้จัดการเขต '.(collect($this->report->managers($this->report->rows()))->firstWhere('manager.id', $filters['manager'])['manager']['name'] ?? '#'.$filters['manager']) : null,
            $filters['q'] ? 'คำค้น "'.$filters['q'].'"' : null,
        ]);

        return implode(' · ', $parts);
    }
}
