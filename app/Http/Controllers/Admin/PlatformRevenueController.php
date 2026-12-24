<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\WalletDebt;
use App\Models\WithdrawalRequest;
use App\Services\DebtCollectionService;
use App\Services\PlatformRevenueService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * PlatformRevenueController
 *
 * แดชบอร์ดรายได้ Platform - ภาพรวมและการวิเคราะห์
 */
class PlatformRevenueController extends Controller
{
    protected PlatformRevenueService $revenueService;

    protected DebtCollectionService $debtService;

    public function __construct()
    {
        $this->revenueService = new PlatformRevenueService;
        $this->debtService = new DebtCollectionService;
    }

    /**
     * แดชบอร์ดหลัก - ภาพรวมรายได้ Platform
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        // ดึงข้อมูล Wallets
        $wallets = PlatformWallet::all();
        $totalBalance = $wallets->sum('balance');

        // สถิติรายได้วันนี้
        $todayStats = $this->revenueService->getDailyStats(now());

        // สถิติรายได้เดือนนี้
        $monthlyStats = $this->revenueService->getMonthlyStats(now()->year, now()->month);

        // สถิติคำขอถอนเงินเดือนนี้ (payout_requests เป็นตารางว่างเสมอ จึงอ่านของจริงจาก withdrawal_requests)
        $payoutStats = $this->withdrawalStats(now()->startOfMonth(), now());

        // สถิติหนี้
        $debtStats = $this->debtService->getDebtStats();

        // รายการล่าสุด
        $recentTransactions = PlatformTransaction::with(['wallet'])
            ->latest()
            ->limit(10)
            ->get();

        $pendingPayouts = WithdrawalRequest::with('user')
            ->pending()
            ->latest()
            ->limit(5)
            ->get();

        // กราฟรายได้ 30 วัน
        $revenueChart = $this->getRevenueChartData(30);

        return view('admin.platform-revenue.index', [
            'wallets' => $wallets,
            'totalBalance' => $totalBalance,
            'todayStats' => $todayStats,
            'monthlyStats' => $monthlyStats,
            'payoutStats' => $payoutStats,
            'debtStats' => $debtStats,
            'recentTransactions' => $recentTransactions,
            'pendingPayouts' => $pendingPayouts,
            'revenueChart' => $revenueChart,
            'pageTitle' => 'Platform Revenue Dashboard',
        ]);
    }

    /**
     * รายการ Platform Wallets ทั้งหมด
     *
     * แสดงกระเป๋าเงินพิเศษของแพลตฟอร์ม:
     * - Platform Fee: ค่าธรรมเนียมแพลตฟอร์ม
     * - VAT: ภาษีมูลค่าเพิ่ม
     * - MLM Pool: กองทุน MLM Commission
     * - Admin Shop: รายได้สินค้าของแพลตฟอร์ม
     * - Admin Services: รายได้บริการ
     * - Refund Pool: กองทุนสำหรับ Refund
     * - ภาษีหัก ณ ที่จ่าย: เงินรอนำส่งสรรพากร (ไม่นับเป็นรายได้)
     *
     * @return \Illuminate\View\View
     */
    public function wallets()
    {
        // ดึง Wallets ทั้งหมดพร้อมสถิติ
        $wallets = PlatformWallet::all()->map(function ($wallet) {
            // เพิ่มสถิติวันนี้
            $wallet->today_income = $wallet->transactions()
                ->where('type', 'income')
                ->whereDate('created_at', now())
                ->sum('amount');

            $wallet->today_expense = $wallet->transactions()
                ->where('type', 'expense')
                ->whereDate('created_at', now())
                ->sum('amount');

            // เพิ่มสถิติเดือนนี้
            $wallet->month_income = $wallet->transactions()
                ->where('type', 'income')
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('amount');

            $wallet->month_expense = $wallet->transactions()
                ->where('type', 'expense')
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('amount');

            return $wallet;
        });

        // คำนวณ totals — ภาษีหัก ณ ที่จ่ายรอนำส่งสรรพากร ไม่ใช่รายได้ จึงแยกออกจากยอดรายได้/รายจ่าย
        $own = $wallets->where('slug', '!=', PlatformWallet::SLUG_WITHHOLDING_TAX);
        $totals = [
            'total_balance' => $wallets->sum('balance'),
            'today_income' => $own->sum('today_income'),
            'today_expense' => $own->sum('today_expense'),
            'month_income' => $own->sum('month_income'),
            'month_expense' => $own->sum('month_expense'),
            'withheld_tax' => (float) $wallets->where('slug', PlatformWallet::SLUG_WITHHOLDING_TAX)->sum('balance'),
        ];

        return view('admin.platform-revenue.wallets', [
            'wallets' => $wallets,
            'totals' => $totals,
            'pageTitle' => 'กระเป๋าเงินแพลตฟอร์ม',
        ]);
    }

    /**
     * รายละเอียด Wallet
     *
     * @return \Illuminate\View\View
     */
    public function showWallet(PlatformWallet $wallet)
    {
        $transactions = $wallet->transactions()
            ->latest()
            ->paginate(20);

        $stats = [
            'balance' => $wallet->balance,
            'total_income' => $wallet->total_income,
            'total_expense' => $wallet->total_expense,
            'total_transferred' => $wallet->total_transferred,
            'today_income' => $wallet->transactions()
                ->where('type', 'income')
                ->whereDate('created_at', now())
                ->sum('amount'),
            'today_expense' => $wallet->transactions()
                ->where('type', 'expense')
                ->whereDate('created_at', now())
                ->sum('amount'),
        ];

        return view('admin.platform-revenue.wallet-detail', [
            'wallet' => $wallet,
            'transactions' => $transactions,
            'stats' => $stats,
            'pageTitle' => "Wallet: {$wallet->name}",
        ]);
    }

    /**
     * รายการ Transactions ทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function transactions(Request $request)
    {
        $query = PlatformTransaction::with(['wallet']);

        // Filters
        if ($request->wallet_id) {
            $query->where('wallet_id', $request->wallet_id);
        }

        if ($request->type) {
            $query->where('type', $request->type);
        }

        if ($request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $transactions = $query->latest()->paginate(30)->withQueryString();

        $wallets = PlatformWallet::all();

        return view('admin.platform-revenue.transactions', [
            'transactions' => $transactions,
            'wallets' => $wallets,
            'filters' => $request->only(['wallet_id', 'type', 'date_from', 'date_to']),
            'pageTitle' => 'Platform Transactions',
        ]);
    }

    /**
     * รายงานรายได้/รายจ่าย
     *
     * @return \Illuminate\View\View
     */
    public function reports(Request $request)
    {
        $period = $request->period ?? 'monthly';
        $year = $request->year ?? now()->year;
        $month = $request->month ?? now()->month;

        $reports = [];

        if ($period === 'daily') {
            // รายวันของเดือนที่เลือก
            $daysInMonth = Carbon::create($year, $month)->daysInMonth;
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date = Carbon::create($year, $month, $day);
                $reports[] = array_merge(
                    ['date' => $date->format('Y-m-d')],
                    $this->revenueService->getDailyStats($date)
                );
            }
        } elseif ($period === 'monthly') {
            // รายเดือนของปีที่เลือก
            for ($m = 1; $m <= 12; $m++) {
                $reports[] = array_merge(
                    ['month' => $m, 'month_name' => Carbon::create($year, $m)->format('F')],
                    $this->revenueService->getMonthlyStats($year, $m)
                );
            }
        }

        // สรุปรวม
        $summary = $this->revenueService->getYearlyStats($year);

        return view('admin.platform-revenue.reports', [
            'reports' => $reports,
            'summary' => $summary,
            'period' => $period,
            'year' => $year,
            'month' => $month,
            'pageTitle' => 'Revenue Reports',
        ]);
    }

    /**
     * สถิติคำขอถอนเงินในช่วงเวลา (แทน PayoutService::getPayoutStats ที่อ่านตารางว่าง)
     *
     * คีย์ยังเป็นชุดเดิมที่หน้า dashboard ใช้ แต่ตัวเลขมาจาก withdrawal_requests
     * ซึ่งเป็นตารางที่ปุ่มถอนเงินของสมาชิก ผู้ขาย และแอปเขียนลงจริง
     */
    protected function withdrawalStats(Carbon $from, Carbon $to): array
    {
        $base = fn () => WithdrawalRequest::whereBetween('created_at', [$from, $to]);

        return [
            'total_requests' => $base()->count(),
            'total_gross_amount' => (float) $base()->sum('amount'),
            'total_fee_amount' => (float) $base()->sum('fee'),
            'total_net_amount' => (float) $base()->sum('net_amount'),
            'pending_count' => $base()->pending()->count(),
            'pending_amount' => (float) $base()->pending()->sum('net_amount'),
            'completed_count' => $base()->completed()->count(),
            'completed_amount' => (float) $base()->completed()->sum('net_amount'),
        ];
    }

    /**
     * ข้อมูลกราฟรายได้
     */
    protected function getRevenueChartData(int $days): array
    {
        $data = [
            'labels' => [],
            'fee' => [],
            'vat' => [],
            'mlm_pool' => [],
            'payout' => [],
        ];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $data['labels'][] = $date->locale('th')->translatedFormat('j M');

            $dailyStats = $this->revenueService->getDailyStats($date);
            $data['fee'][] = $dailyStats['by_wallet']['fee'] ?? 0;
            $data['vat'][] = $dailyStats['by_wallet']['vat'] ?? 0;
            $data['mlm_pool'][] = $dailyStats['by_wallet']['mlm_pool'] ?? 0;

            // ยอดที่โอนออกจริงของวันนั้น
            $data['payout'][] = WithdrawalRequest::completed()
                ->whereDate('transfer_completed_at', $date)
                ->sum('net_amount');
        }

        return $data;
    }

    /**
     * Export รายงาน
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function exportReport(Request $request)
    {
        $dateFrom = $request->date_from ?? now()->startOfMonth()->format('Y-m-d');
        $dateTo = $request->date_to ?? now()->format('Y-m-d');

        $transactions = PlatformTransaction::with(['wallet'])
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->orderBy('created_at')
            ->get();

        $filename = "platform-revenue-{$dateFrom}-to-{$dateTo}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($transactions) {
            $file = fopen('php://output', 'w');

            // BOM for UTF-8
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // Header row
            fputcsv($file, [
                'ID',
                'วันที่',
                'Wallet',
                'ประเภท',
                'จำนวนเงิน',
                'ยอดคงเหลือ',
                'รายละเอียด',
                'อ้างอิง',
            ]);

            foreach ($transactions as $tx) {
                fputcsv($file, [
                    $tx->id,
                    $tx->created_at->format('Y-m-d H:i:s'),
                    $tx->wallet->name ?? '-',
                    $tx->type,
                    $tx->amount,
                    $tx->balance_after,
                    $tx->description,
                    $tx->reference_type ? "{$tx->reference_type}#{$tx->reference_id}" : '-',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * API: ดึงสถิติแบบ real-time
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function apiStats()
    {
        $wallets = PlatformWallet::all();
        $todayStats = $this->revenueService->getDailyStats(now());

        $pendingPayoutsCount = WithdrawalRequest::pending()->count();
        $activeDebtsCount = WalletDebt::where('status', WalletDebt::STATUS_ACTIVE)->count();

        return response()->json([
            'success' => true,
            'data' => [
                'wallets' => $wallets->map(fn ($w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'slug' => $w->slug,
                    'balance' => $w->balance,
                ]),
                'total_balance' => $wallets->sum('balance'),
                'today' => $todayStats,
                'pending_payouts' => $pendingPayoutsCount,
                'active_debts' => $activeDebtsCount,
                'timestamp' => now()->toIso8601String(),
            ],
        ]);
    }
}
