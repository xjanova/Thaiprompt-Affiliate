<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\VendorAnalytics;
use App\Models\VendorAnalyticsSetting;
use App\Models\VendorStore;
use App\Models\VendorStoreVisit;
use App\Services\Analytics\ShopAnalytics;
use App\Services\Analytics\ShopInsights;
use App\Support\Analytics\Metric;
use App\Support\Analytics\Period;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly ShopAnalytics $shop,
        private readonly ShopInsights $insights,
    ) {}

    /**
     * ภาพรวมร้าน: ตัวเลขสำคัญเทียบช่วงก่อน สิ่งที่ควรทำต่อ กราฟ และยอดรายวัน
     */
    public function index(Request $request)
    {
        if (! $store = $this->store()) {
            return $this->noStore();
        }

        $period = Period::fromRequest($request);
        // แถวสถิติของวันนี้ต้องเป็นปัจจุบันก่อน
        $today = $this->shop->today($store);

        $now = $this->shop->totals($store, $period);
        $before = $this->shop->totals($store, $period, true);
        $visitors = $this->shop->visitors($store, $period);
        $visitorsBefore = $this->shop->visitors($store, $period, true);
        $buyers = $this->shop->buyers($store, $period->from, $period->to);
        $buyersBefore = $this->shop->buyers($store, $period->previousFrom, $period->previousTo);
        $rate = fn (array $sum, ?int $people) => $people ? round($sum['online']['orders'] / $people * 100, 1) : null;
        $tracking = (bool) VendorAnalyticsSetting::getForStore($store)->track_visits;
        $line = fn (array $buckets, string $field) => array_map(fn ($b) => round((float) $b[$field], 2), array_values($buckets));

        $series = [
            'net' => ['label' => 'ยอดขาย', 'unit' => 'baht', 'now' => $line($now['buckets'], 'net'), 'before' => $line($before['buckets'], 'net')],
            'orders' => ['label' => 'ออเดอร์', 'unit' => 'count', 'now' => $line($now['buckets'], 'orders'), 'before' => $line($before['buckets'], 'orders')],
        ];
        if ($period->unit !== 'hour' && $visitors['total']) {
            $series['visitors'] = ['label' => 'คนเข้าร้าน', 'unit' => 'count', 'now' => array_values($visitors['buckets']), 'before' => $visitorsBefore['total'] === null ? [] : array_values($visitorsBefore['buckets'])];
        }

        return view('seller.analytics.index', [
            'store' => $store,
            'period' => $period,
            'today' => $today,
            'now' => $now,
            'visitors' => $visitors,
            'buyers' => $buyers,
            'metrics' => [
                Metric::make('ยอดขาย', $now['net'], $before['net'], 'baht', note: 'ค่าสินค้าที่ลูกค้าจ่ายแล้ว หักที่คืนแล้ว ไม่รวมค่าส่ง'),
                Metric::make('ร้านได้หลังหัก GP', $now['earning'], $before['earning'], 'baht', note: 'ก่อนหักค่าส่ง คูปอง และโบนัสไรเดอร์ที่ร้านออก'),
                Metric::make('ออเดอร์', $now['orders'], $before['orders'], 'count', note: 'รวมบิลขายหน้าร้าน'),
                Metric::make('เฉลี่ยต่อออเดอร์', $now['average'], $before['average'], 'baht', note: 'ยอดขายหารด้วยออเดอร์'),
                Metric::make('ลูกค้าที่ซื้อ', $buyers['all'], $buyersBefore['all'], 'count', note: 'คนใหม่ '.number_format($buyers['new']).' เคยซื้อแล้ว '.number_format($buyers['returning'])),
                Metric::make('คนเข้าร้าน', $visitors['total'] ?? 0, $visitorsBefore['total'], 'count', note: $tracking ? 'นับคนไม่ซ้ำในแต่ละวัน' : 'ร้านปิดการนับไว้ในหน้าตั้งค่า'),
                Metric::make('ซื้อจากคนเข้าร้าน', $rate($now, $visitors['total']) ?? 0, $rate($before, $visitorsBefore['total']), 'percent', note: 'ออเดอร์ออนไลน์ต่อคนเข้าร้าน 100 คน'),
            ],
            'insights' => $this->insights->build($store, $period, $now, $before),
            'labels' => array_values($period->buckets()),
            'previousLabels' => array_values($period->buckets(true)),
            'series' => $series,
            'topProducts' => $this->shop->products($store, $period, 5),
            'busy' => $this->shop->busyTimes($store),
        ]);
    }

    /**
     * Display analytics settings
     */
    public function settings()
    {
        $user = Auth::user();
        $store = VendorStore::currentFor($user);

        if (! $store) {
            return redirect()->route('seller.dashboard')
                ->with('error', 'Store not found. Please set up your store first.');
        }

        $settings = VendorAnalyticsSetting::getForStore($store);

        return view('seller.analytics.settings', compact('user', 'store', 'settings'));
    }

    /**
     * Update analytics settings
     */
    public function updateSettings(Request $request)
    {
        $user = Auth::user();
        $store = VendorStore::currentFor($user);

        if (! $store) {
            return redirect()->route('seller.dashboard')
                ->with('error', 'ไม่พบร้านของคุณ กรุณาเปิดร้านก่อน');
        }

        $validated = $request->validate([
            'retention_days' => 'sometimes|integer|min:7|max:730',
            'auto_cleanup_enabled' => 'boolean',
            'track_visits' => 'boolean',
            'track_unique_visitors' => 'boolean',
            'track_session_duration' => 'boolean',
            'anonymize_ip' => 'boolean',
            'respect_dnt' => 'boolean',
            'email_weekly_reports' => 'boolean',
            'email_monthly_reports' => 'boolean',
        ]);

        $settings = VendorAnalyticsSetting::getForStore($store);
        $settings->update($validated);

        return redirect()->route('seller.analytics.settings')
            ->with('success', 'บันทึกการตั้งค่าการวิเคราะห์เรียบร้อยแล้ว');
    }

    /**
     * Manual cleanup of analytics data
     */
    public function cleanup(Request $request)
    {
        $user = Auth::user();
        $store = VendorStore::currentFor($user);

        if (! $store) {
            return back()->with('error', 'ไม่พบร้านของคุณ กรุณาเปิดร้านก่อน');
        }

        $validated = $request->validate([
            'older_than_days' => 'required|integer|min:7|max:730',
            'confirm' => 'required|accepted',
        ]);

        $cutoffDate = Carbon::now()->subDays($validated['older_than_days']);

        // Delete old analytics
        $analyticsDeleted = VendorAnalytics::where('store_id', $store->id)
            ->where('date', '<', $cutoffDate)
            ->delete();

        // Delete old visits
        $visitsDeleted = VendorStoreVisit::where('store_id', $store->id)
            ->where('visited_at', '<', $cutoffDate)
            ->delete();

        return back()->with('success', "ล้างข้อมูลเรียบร้อย: ลบสถิติรายวัน {$analyticsDeleted} รายการ และประวัติการเข้าชม {$visitsDeleted} รายการ");
    }

    /**
     * ดาวน์โหลดยอดของช่วงที่เลือกเป็น CSV (ตัวเลขชุดเดียวกับหน้าภาพรวม)
     */
    public function export(Request $request)
    {
        if (! $store = $this->store()) {
            return back()->with('error', 'ไม่พบร้านของคุณ กรุณาเปิดร้านก่อน');
        }

        $period = Period::fromRequest($request);
        $now = $this->shop->totals($store, $period);
        $visitors = $this->shop->visitors($store, $period)['buckets'];

        return response()->streamDownload(function () use ($period, $now, $visitors) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM ให้ Excel เปิดภาษาไทยได้ถูกต้อง
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, [$period->unit === 'hour' ? 'เวลา' : ($period->unit === 'month' ? 'เดือน' : 'วันที่'), 'ยอดขาย (บาท)', 'ร้านได้หลังหัก GP (บาท)', 'ออเดอร์', 'เฉลี่ยต่อออเดอร์ (บาท)', 'คนเข้าร้าน']);
            foreach ($now['buckets'] as $key => $sum) {
                fputcsv($file, [$key, round($sum['net'], 2), round($sum['earning'], 2), $sum['orders'], $sum['orders'] > 0 ? round($sum['net'] / $sum['orders'], 2) : 0, $visitors[$key] ?? '']);
            }
            fputcsv($file, ['รวม', $now['net'], $now['earning'], $now['orders'], $now['average'], $visitors === [] ? '' : array_sum($visitors)]);
            fclose($file);
        }, "analytics-{$store->store_slug}-{$period->from->toDateString()}-to-{$period->to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * คำแนะนำทุกข้อ ประมาณการเดือนนี้ วันที่ยอดผิดปกติ และเส้นทางการซื้อ
     *
     * เส้นทางยังชื่อ ai-insights ตามเดิม (มีลิงก์จากคู่มือและน้อง Eve) แต่ทุกข้อคิดจากกติกา ไม่ได้เรียก AI
     */
    public function aiInsights()
    {
        if (! $store = $this->store()) {
            return $this->noStore();
        }

        $this->shop->today($store);
        $period = Period::preset('30d');

        return view('seller.analytics.ai-insights', [
            'store' => $store,
            'period' => $period,
            'insights' => $this->insights->build($store, $period),
            'forecast' => $this->shop->monthForecast($store),
            'unusual' => $this->shop->unusualDays($store),
            'journey' => $this->shop->journey($store, $period),
        ]);
    }

    /**
     * กลุ่มลูกค้า
     */
    public function customerSegmentation()
    {
        if (! $store = $this->store()) {
            return $this->noStore();
        }

        return view('seller.analytics.segmentation', ['store' => $store, 'segments' => $this->shop->segments($store)]);
    }

    /**
     * ลูกค้ากลับมาซื้อซ้ำ
     */
    public function cohortAnalysis()
    {
        if (! $store = $this->store()) {
            return $this->noStore();
        }

        return view('seller.analytics.cohort', ['store' => $store, 'cohorts' => $this->shop->cohorts($store)]);
    }

    /**
     * อันดับสินค้า
     */
    public function productPerformance(Request $request)
    {
        if (! $store = $this->store()) {
            return $this->noStore();
        }

        $period = Period::fromRequest($request);

        return view('seller.analytics.products', [
            'store' => $store,
            'period' => $period,
            'products' => $this->shop->products($store, $period),
            'idle' => $this->shop->idleProducts($store),
        ]);
    }

    /**
     * API: ประมาณการยอดของเดือนนี้ (null = ข้อมูลยังไม่พอ)
     */
    public function apiRevenuePrediction()
    {
        return ($store = $this->store())
            ? response()->json(['forecast' => $this->shop->monthForecast($store)])
            : response()->json(['error' => 'ไม่พบร้าน'], 404);
    }

    /**
     * API: คำแนะนำของร้าน
     */
    public function apiInsights()
    {
        return ($store = $this->store())
            ? response()->json(['insights' => $this->insights->build($store, Period::preset('30d'))])
            : response()->json(['error' => 'ไม่พบร้าน'], 404);
    }

    private function store(): ?VendorStore
    {
        return VendorStore::currentFor(Auth::user());
    }

    private function noStore()
    {
        return redirect()->route('seller.dashboard')->with('error', 'ไม่พบร้านของคุณ กรุณาเปิดร้านก่อน');
    }
}
