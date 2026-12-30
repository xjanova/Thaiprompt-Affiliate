<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use App\Services\Analytics\PlatformIncome;
use App\Services\Analytics\SalesBySource;
use App\Services\Analytics\ServiceJobs;
use App\Services\ServiceBookingService;
use App\Support\AdminErrorText;
use App\Support\Analytics\Csv;
use App\Support\Analytics\Metric;
use App\Support\Analytics\Period;
use App\Support\BoardVisibility;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * ServiceBookingController - จัดการการจองบริการ (Admin)
 *
 * ดู, มอบหมาย provider, ยกเลิก, คืนเงิน
 */
class ServiceBookingController extends Controller
{
    public function __construct(
        protected ServiceBookingService $bookingService
    ) {}

    /**
     * แสดงรายการจองทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $query = ServiceBooking::with(['user', 'service', 'category', 'provider']);

        // กรองตามสถานะ
        if ($request->filled('status')) {
            $query->status($request->status);
        }

        // กรองตามวันที่
        if ($request->filled('date')) {
            $query->scheduledOn($request->date);
        }

        // ค้นหา
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('booking_number', 'like', "%{$request->search}%")
                    ->orWhereHas('user', function ($q) use ($request) {
                        $q->where('name', 'like', "%{$request->search}%");
                    });
            });
        }

        $bookings = $query->latest()->paginate(20)->withQueryString();

        // สถิติ
        $stats = [
            'total' => ServiceBooking::count(),
            'pending' => ServiceBooking::pending()->count(),
            'waiting_provider' => ServiceBooking::waitingProvider()->count(),
            'active' => ServiceBooking::active()->count(),
            'completed' => ServiceBooking::completed()->count(),
            'cancelled' => ServiceBooking::cancelled()->count(),
        ];

        // จำนวนต่อแท็บสถานะ
        $statusCounts = ServiceBooking::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return view('admin.service-bookings.index', [
            'statusCounts' => $statusCounts,
            'bookings' => $bookings,
            'stats' => $stats,
            'pageTitle' => 'จัดการการจองบริการ',
        ]);
    }

    /**
     * แสดงรายละเอียดการจอง
     *
     * @return \Illuminate\View\View
     */
    public function show(ServiceBooking $serviceBooking)
    {
        $serviceBooking->load([
            'user',
            'service',
            'provider',
            'items',
            'locations',
            'trackings' => fn ($q) => $q->latest()->limit(20),
            'notifications' => fn ($q) => $q->latest(),
            'actions' => fn ($q) => $q->latest(),
            'review',
        ]);

        // รายชื่อช่างว่างสำหรับหน้าต่างมอบหมายงาน
        $availableProviders = ServiceProvider::where('status', 'available')
            ->where('is_active', true)
            ->orderByDesc('rating')
            ->get(['id', 'name', 'display_name', 'rating', 'work_schedule', 'working_hours_start', 'working_hours_end']);
        // เลือกคนนอกเวลาทำงานได้ (ทีมงานอาจโทรคุยแล้ว) แต่ต้องรู้ตัวก่อนเลือก
        $hours = app(\App\Services\ServiceTrades\WorkHours::class);
        $offHoursIds = $availableProviders->filter(fn ($p) => $hours->fit($p, $serviceBooking) === null)->modelKeys();

        return view('admin.service-bookings.show', [
            'availableProviders' => $availableProviders,
            'offHoursIds' => $offHoursIds,
            'booking' => $serviceBooking,
            'job' => app(\App\Services\ServiceTrades\BookingIntakePresenter::class)->present($serviceBooking, 'customer'),
            'pageTitle' => 'การจอง #'.$serviceBooking->booking_number,
        ]);
    }

    /**
     * มอบหมายผู้ให้บริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function assignProvider(Request $request, ServiceBooking $serviceBooking)
    {
        $validated = $request->validate([
            'provider_id' => 'required|exists:service_providers,id',
            'response_minutes' => 'nullable|integer|min:5|max:60',
        ]);

        $provider = ServiceProvider::findOrFail($validated['provider_id']);
        $responseMinutes = $validated['response_minutes'] ?? 15;

        try {
            $this->bookingService->assignProvider($serviceBooking, $provider, $responseMinutes);

            return redirect()
                ->back()
                ->with('success', "มอบหมายให้ {$provider->name} แล้ว");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ยกเลิกการจอง
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function cancel(Request $request, ServiceBooking $serviceBooking)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $this->bookingService->cancelBooking(
                $serviceBooking,
                $validated['reason'],
                'admin'
            );

            return redirect()
                ->back()
                ->with('success', 'ยกเลิกการจองสำเร็จ');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ผู้ให้บริการที่พร้อมรับงาน
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function availableProviders(Request $request)
    {
        $providers = ServiceProvider::where('status', 'available')
            ->where('is_active', true)
            ->with('user')
            ->get()
            ->map(function ($provider) {
                return [
                    'id' => $provider->id,
                    'name' => $provider->name,
                    'rating' => $provider->rating,
                    'total_bookings' => $provider->total_bookings,
                    'acceptance_rate' => $provider->acceptance_rate,
                ];
            });

        return response()->json([
            'success' => true,
            'providers' => $providers,
        ]);
    }

    /**
     * อัพเดทสถานะการจอง
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateStatus(Request $request, ServiceBooking $serviceBooking)
    {
        $validated = $request->validate([
            'status' => 'required|string|in:pending,paid,provider_accepted,provider_on_way,in_progress,completed,cancelled',
            'notes' => 'nullable|string|max:500',
        ]);

        $serviceBooking->updateStatus($validated['status'], $validated['notes'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'อัพเดทสถานะสำเร็จ',
            'status' => $serviceBooking->status,
            'status_text' => $serviceBooking->status_text,
        ]);
    }

    /**
     * Export รายงาน
     *
     * @return \Illuminate\Http\Response
     */
    public function export(Request $request)
    {
        // TODO: ยังไม่ได้ทำการส่งออก Excel/PDF — แจ้งผู้ใช้แทนที่จะล้มด้วย 500
        return redirect()->route('admin.service-bookings.index')->with('info', 'ยังไม่รองรับการส่งออกข้อมูลการจองบริการ');
    }

    /**
     * สถิติบริการเรียกช่าง (ลิงก์เดิมที่มี start_date กับ end_date ยังใช้ได้)
     */
    public function analytics(Request $request, ServiceJobs $jobs, SalesBySource $sales, PlatformIncome $income)
    {
        $period = Period::fromRequest($request);
        $now = $jobs->totals($period);
        $before = $jobs->totals($period, true);
        $paid = $sales->source('service', $period);
        $paidBefore = $sales->source('service', $period, true);

        if ($request->query('export') === 'csv') {
            return Csv::download('service-jobs', $period, [Csv::bucketTitle($period), 'งานที่ถูกเรียก', 'เงินที่ลูกค้าจ่ายผ่านแพลตฟอร์ม (บาท)'],
                array_map(fn ($key, $calls) => [$key, $calls, $paid['buckets'][$key]['net'] ?? 'อ่านไม่ได้'], array_keys($now['buckets']), $now['buckets']));
        }

        $trades = $jobs->byTrade($period);
        $topProviders = BoardVisibility::excludeProviders(ServiceBooking::query(), 'provider_id')
            ->selectRaw("provider_id, COUNT(*) as jobs, SUM(status = 'completed') as completed, AVG(rating) as rating")
            ->whereBetween('created_at', [$period->from, $period->to])
            ->whereNotNull('provider_id')->whereNotNull('provider_accepted_at')
            ->with('provider')
            ->groupBy('provider_id')
            ->orderByDesc('completed')->orderByDesc('jobs')
            ->limit(10)
            ->get();

        return view('admin.service-bookings.analytics', [
            'period' => $period, 'now' => $now, 'before' => $before, 'trades' => $trades, 'topProviders' => $topProviders, 'paid' => $paid, 'paidBefore' => $paidBefore,
            'metrics' => [
                Metric::make('งานที่ถูกเรียก', $now['calls'], $before['calls'], 'count', note: $now['searching'] > 0 ? 'กำลังหาคนอยู่ '.number_format($now['searching']).' งาน' : null),
                Metric::make('เรียกแล้วได้คน', $now['match_rate'] ?? 0.0, $before['match_rate'], 'percent', note: $now['match_rate'] === null ? 'ยังไม่มีงานที่รู้ผล' : 'ไม่ได้คน '.number_format($now['unmatched']).' งาน'),
                Metric::make('งานที่จบ', $now['completed'], $before['completed'], 'count', note: $now['cancelled_after'] > 0 ? 'ยกเลิกหลังมีคนรับ '.number_format($now['cancelled_after']).' งาน' : null),
                Metric::make('ลูกค้าจ่ายผ่านแพลตฟอร์ม', $paid['net'] ?? null, $paidBefore['net'] ?? null, 'baht', note: 'ค่าเรียกและค่างานที่จ่ายผ่านระบบ'),
                Metric::make('รายได้ไทยพร้อม', $income->totals($period)['by_revenue']['service'], $income->totals($period, true)['by_revenue']['service'], 'baht', note: 'ค่าเรียกและ GP ค่างาน'),
            ],
            'insights' => $this->analyticsInsights($now, $before, $trades),
        ]);
    }

    /**
     * สิ่งที่ควรทำต่อจากสถิติชุดเดียวกับบนหน้า (กติกาตายตัว งานน้อยเกินไปไม่สรุป)
     *
     * @return array<int, array<string, string>>
     */
    private function analyticsInsights(array $now, array $before, Collection $trades): array
    {
        $out = [];
        $short = $trades->filter(fn ($t) => $t->calls >= ServiceJobs::MIN_CALLS && $t->match_rate !== null && $t->match_rate < ServiceJobs::LOW_MATCH)->sortByDesc('unmatched')->first();
        if ($short) {
            $out[] = ['tone' => 'bad', 'icon' => 'fa-user-plus', 'title' => 'อาชีพ '.$short->name.' ขาดคนรับงาน',
                'why' => 'ถูกเรียก '.number_format($short->calls).' งาน ไม่ได้คน '.number_format($short->unmatched).' งาน หาผู้ให้บริการเพิ่มจะได้งานคืนมาทันที',
                'action' => 'ดูผู้ให้บริการ', 'href' => route('admin.service-providers.index')];
        }
        if ($now['wait'] !== null && $before['wait'] !== null && $before['wait'] > 0 && $now['matched'] >= ServiceJobs::MIN_CALLS && $now['wait'] >= 5 && $now['wait'] >= $before['wait'] * 1.5) {
            $out[] = ['tone' => 'warn', 'icon' => 'fa-hourglass-half', 'title' => 'ลูกค้ารอคนรับงานนานขึ้น',
                'why' => 'เฉลี่ย '.number_format($now['wait'], 1).' นาที จากเดิม '.number_format($before['wait'], 1).' นาที ลองดูว่าผู้ให้บริการเปิดรับงานช่วงที่ลูกค้าเรียกหรือไม่',
                'action' => 'ดูผู้ให้บริการ', 'href' => route('admin.service-providers.index')];
        }
        if ($now['searching'] > 0) {
            $out[] = ['tone' => 'info', 'icon' => 'fa-magnifying-glass', 'title' => 'มีงานที่ยังหาคนไม่ได้ '.number_format($now['searching']).' งาน',
                'why' => 'ระบบกำลังส่งงานให้ผู้ให้บริการอยู่ งานที่ค้างนานมอบหมายเองได้จากหน้ารายการ',
                'action' => 'ดูรายการ', 'href' => route('admin.service-bookings.index')];
        }

        return $out;
    }
}
