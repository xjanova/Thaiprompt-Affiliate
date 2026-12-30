<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CryptoExchangeRate;
use App\Models\CryptoTransaction;
use App\Models\CryptoWithdrawalRequest;
use App\Models\KycVerification;
use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AdminWorkQueueService;
use App\Services\Analytics\PlatformOverview;
use App\Support\Analytics\Period;
use App\Support\BoardVisibility;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /**
     * Show the admin dashboard
     */
    public function index(AdminWorkQueueService $workQueueService)
    {
        $stats = [
            'total_users' => User::count(),
            'total_affiliates' => MlmMember::count(), // เปลี่ยนจาก Affiliate เป็น MLM Member
            'total_commissions' => MlmCommission::sum('commission_amount'), // เปลี่ยนจาก Commission เป็น MlmCommission
            'pending_commissions' => MlmCommission::where('status', 'pending')->count(),
            'approved_commissions' => MlmCommission::where('status', 'approved')->count(),
            'active_affiliates' => MlmMember::where('is_qualified', true)->count(), // MLM Member ที่มีคุณสมบัติ
            'paid_commissions' => MlmCommission::where('status', 'paid')->sum('commission_amount'),
            'rejected_commissions' => MlmCommission::where('status', 'rejected')->count(),
        ];

        // คอมมิชชันที่จ่ายแล้วลงเดือนตามวันที่จ่าย (แถวเก่าที่ไม่ได้จดวันจ่ายใช้วันที่เกิดแทน) ตรงกับหน้าภาพรวมสายงาน
        $paidOn = 'COALESCE(paid_at, created_at)';
        $monthlyRevenue = MlmCommission::where('status', 'paid')
            ->selectRaw("DATE_FORMAT({$paidOn}, '%Y-%m') as month, SUM(commission_amount) as total")
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->limit(12)
            ->get()
            ->reverse();

        // Commission types breakdown
        $commissionTypes = MlmCommission::selectRaw('type, SUM(commission_amount) as total')
            ->groupBy('type')
            ->get();

        // Commission status breakdown for pie chart
        $commissionStatus = [
            'pending' => MlmCommission::where('status', 'pending')->count(),
            'approved' => MlmCommission::where('status', 'approved')->count(),
            'paid' => MlmCommission::where('status', 'paid')->count(),
            'rejected' => MlmCommission::where('status', 'rejected')->count(),
        ];

        // Daily commissions for the last 30 days
        $dailyCommissions = MlmCommission::selectRaw('DATE(created_at) as date, COUNT(*) as count, SUM(commission_amount) as total')
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        // Get recent commissions
        $recentCommissions = BoardVisibility::excludeMembers(
            BoardVisibility::exclude(MlmCommission::with(['member.user'])),
            'mlm_member_id'
        )
            ->latest()
            ->limit(10)
            ->get();

        // Get top MLM members (เปลี่ยนจาก affiliates)
        $topAffiliates = BoardVisibility::exclude(MlmMember::with('user'))
            ->orderBy('total_pv', 'desc') // เรียงตาม PV แทน earnings
            ->limit(5)
            ->get();
        \App\Services\Classroom\CourseHonours::prime($topAffiliates->pluck('user_id'));

        // Growth statistics
        // เดือนนี้ยังไม่จบ จึงเทียบกับเดือนก่อนถึงวันและเวลาเดียวกัน ไม่เอาไปเทียบเดือนเต็ม
        $period = Period::preset('this_month');
        $users = fn ($from, $to) => User::whereBetween('created_at', [$from, $to])->count();
        $userGrowth = Period::change($users($period->from, $period->to), $users($period->previousFrom, $period->previousTo));

        $paid = fn ($from, $to) => (float) MlmCommission::where('status', 'paid')->whereRaw("{$paidOn} BETWEEN ? AND ?", [$from, $to])->sum('commission_amount');
        $revenueGrowth = Period::change($paid($period->from, $period->to), $paid($period->previousFrom, $period->previousTo));

        // ยอดขายและรายได้วันนี้ (ชุดเดียวกับหน้าภาพรวม) · อ่านไม่ได้ = ไม่แสดงแถวนี้ คิวงานต้องเปิดได้เสมอ
        $todayMetrics = rescue(fn () => app(PlatformOverview::class)->get(Period::preset('today'))['metrics'], null);

        // Crypto data
        $cryptoRates = [];
        $cryptoSymbols = ['BTC', 'ETH', 'USDT', 'BNB'];
        foreach ($cryptoSymbols as $symbol) {
            $currency = \App\Models\CryptoCurrency::where('symbol', $symbol)->first();
            if ($currency) {
                $rate = CryptoExchangeRate::where('crypto_currency_id', $currency->id)
                    ->latest()
                    ->first();
                if ($rate) {
                    $cryptoRates[$symbol] = [
                        'price' => $rate->rate_thb,
                        'change_24h' => $rate->price_change_24h ?? 0,
                        'volume_24h' => $rate->volume_24h ?? 0,
                    ];
                }
            }
        }

        // Crypto withdrawal stats
        $cryptoWithdrawals = [
            'pending' => CryptoWithdrawalRequest::pending()->count(),
            'requires_approval' => CryptoWithdrawalRequest::requiresApproval()->count(),
            'total_pending_amount' => CryptoWithdrawalRequest::pending()->sum('amount'),
        ];

        // Crypto transactions (last 7 days)
        $cryptoTransactionsCount = CryptoTransaction::where('created_at', '>=', now()->subDays(7))->count();

        // KYC stats
        $kycStats = [
            'pending' => KycVerification::pending()->count(),
            'verified' => KycVerification::approved()->count(),
            'rejected' => KycVerification::rejected()->count(),
        ];

        // Ticket stats
        $ticketStats = [
            'open' => Ticket::open()->count(),
            'new_today' => Ticket::whereDate('created_at', today())->count(),
            'high_priority' => Ticket::open()->whereIn('priority', ['high', 'critical'])->count(),
            'unassigned' => Ticket::open()->whereNull('assigned_to')->count(),
        ];

        // งานที่รอแอดมิน: จำนวน + รายการต้นคิว (เงื่อนไขอยู่ที่ AdminWorkQueueService ที่เดียว)
        $workQueue = $workQueueService->counts();
        $queueRows = $workQueueService->previews(auth()->user());

        // Page View Analytics
        $pageViewStats = [];
        if (class_exists(\App\Models\PageView::class)) {
            // ⚡ แคช 5 นาที — COUNT/DISTINCT บนตาราง page_views 12 query กินเวลา ~180ms บน prod ทุกครั้งที่เปิด dashboard
            //    key ผูกกับวันที่ เพื่อให้ "วันนี้/เมื่อวาน" เปลี่ยนชุดทันทีหลังเที่ยงคืน
            $pageViewStats = $this->cachedPageViewStats();
        }

        // ใช้ dashboard view (แนว C กรมท่า-ทอง: layouts/admin-royal)
        return view('admin.dashboard', compact(
            'stats',
            'monthlyRevenue',
            'commissionTypes',
            'commissionStatus',
            'dailyCommissions',
            'recentCommissions',
            'topAffiliates',
            'userGrowth',
            'revenueGrowth',
            'todayMetrics',
            'cryptoRates',
            'cryptoWithdrawals',
            'cryptoTransactionsCount',
            'kycStats',
            'ticketStats',
            'workQueue',
            'queueRows',
            'pageViewStats'
        ));
    }

    /**
     * สถิติผู้เข้าชม (วันนี้ / 7 วัน / เดือนนี้ / เมื่อวาน) แบบแคช 5 นาที
     *
     * ถ้า cache store ล่ม (เช่น Redis ไม่ตอบ) จะคำนวณสดแทน — หน้า dashboard ต้องไม่ 500 เพราะแคช
     *
     * @return array{today: array, week: array, month: array, yesterday: array, views_change: float|int}
     */
    protected function cachedPageViewStats(): array
    {
        $compute = function (): array {
            $todayStats = \App\Models\PageView::getSummary('today');
            $weekStats = \App\Models\PageView::getSummary('7days');
            $monthStats = \App\Models\PageView::getSummary('month');
            $yesterdayStats = \App\Models\PageView::getSummary('yesterday');

            // เปอร์เซ็นต์การเปลี่ยนแปลงเทียบกับเมื่อวาน
            $viewsChange = $yesterdayStats['total_views'] > 0
                ? (($todayStats['total_views'] - $yesterdayStats['total_views']) / $yesterdayStats['total_views']) * 100
                : 0;

            return [
                'today' => $todayStats,
                'week' => $weekStats,
                'month' => $monthStats,
                'yesterday' => $yesterdayStats,
                'views_change' => $viewsChange,
            ];
        };

        try {
            return Cache::remember('admin:dashboard:page-view-stats:'.today()->toDateString(), now()->addMinutes(5), $compute);
        } catch (\Throwable $e) {
            report($e);

            return $compute();
        }
    }
}
