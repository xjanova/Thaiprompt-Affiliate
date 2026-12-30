<?php

namespace App\Http\Controllers\Admin;

use App\Exports\UnifiedReportExport;
use App\Http\Controllers\Controller;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\WalletDebt;
use App\Models\WithdrawalRequest;
use App\Services\Analytics\PlatformIncome;
use App\Services\DebtCollectionService;
use App\Services\PlatformRevenueService;
use App\Support\Analytics\Period;
use Carbon\CarbonImmutable;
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
     * แดชบอร์ดหลัก - รายได้ที่เป็นของแพลตฟอร์มจริง แยกจากเงินที่ถือแทนคนอื่น
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request, PlatformIncome $income)
    {
        $period = Period::fromRequest($request);
        $now = $income->totals($period);
        $before = $income->totals($period, true);
        [$own, $held] = PlatformWallet::orderByDesc('balance')->get()->partition(fn ($w) => in_array($w->slug, PlatformIncome::OWN_WALLETS, true));

        // คำขอที่รออยู่ทั้งหมด ไม่ใช่เฉพาะของเดือนนี้
        $pending = WithdrawalRequest::pending();

        return view('admin.platform-revenue.index', [
            'period' => $period,
            'now' => $now,
            'before' => $before,
            'ownWallets' => $own,
            'heldWallets' => $held,
            'payoutStats' => ['pending_count' => (clone $pending)->count(), 'pending_amount' => (float) (clone $pending)->sum('net_amount')],
            'pendingPayouts' => (clone $pending)->with('user')->oldest()->limit(5)->get(),
            'debtStats' => $this->debtService->getDebtStats(),
            'recentTransactions' => PlatformTransaction::with(['wallet'])->latest()->limit(10)->get(),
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

        // เงินเข้าออกของกระเป๋าไม่ใช่รายได้เสมอไป (มีเงินพักของผู้ขาย VAT กองทุน) ยอดรวมจึงมาจากนิยามกลาง
        $today = $this->revenueService->getDailyStats(now());
        $month = $this->revenueService->getMonthlyStats(now()->year, now()->month);
        [$own, $held] = $wallets->partition(fn ($w) => in_array($w->slug, PlatformIncome::OWN_WALLETS, true));
        $totals = [
            'own_balance' => $own->sum('balance'),
            'held_balance' => $held->sum('balance'),
            'today_income' => $today['income'],
            'today_expense' => $today['expense'],
            'month_income' => $month['income'],
            'month_expense' => $month['expense'],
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
            $query->where('platform_wallet_id', $request->integer('wallet_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', (string) $request->string('type'));
        }

        if ($from = $this->dateInput($request, 'date_from')) {
            $query->where('created_at', '>=', $from->startOfDay());
        }

        if ($to = $this->dateInput($request, 'date_to')) {
            $query->where('created_at', '<=', $to->endOfDay());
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
        $period = $request->query('period') === 'daily' ? 'daily' : 'monthly';
        $year = min(now()->year, max(2020, $request->integer('year', now()->year)));
        $month = min(12, max(1, $request->integer('month', now()->month)));

        return view('admin.platform-revenue.reports', [
            'reports' => $this->revenueService->breakdown($year, $period === 'daily' ? $month : null),
            'summary' => $period === 'daily' ? $this->revenueService->getMonthlyStats($year, $month) : $this->revenueService->getYearlyStats($year),
            'period' => $period,
            'year' => $year,
            'month' => $month,
        ]);
    }

    /** วันที่จากตัวกรอง (พิมพ์มาผิดรูปแบบ = ไม่กรอง ไม่ทำให้หน้าพัง) */
    private function dateInput(Request $request, string $key): ?CarbonImmutable
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? CarbonImmutable::parse($value) : null;
    }

    /**
     * Export รายงาน
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function exportReport(Request $request)
    {
        $from = ($this->dateInput($request, 'date_from') ?? CarbonImmutable::now()->startOfMonth())->startOfDay();
        $to = ($this->dateInput($request, 'date_to') ?? CarbonImmutable::now())->endOfDay();
        $transactions = PlatformTransaction::with(['wallet'])->whereBetween('created_at', [$from, $to])->orderBy('id');

        return response()->streamDownload(function () use ($transactions) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM ให้ Excel อ่านภาษาไทยถูก
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['ID', 'วันที่', 'กระเป๋า', 'ประเภท', 'สถานะ', 'จำนวนเงิน', 'ยอดคงเหลือ', 'รายละเอียด', 'อ้างอิง']);
            // อ่านทีละก้อน เดือนที่รายการเยอะจะได้ไม่กินหน่วยความจำ
            foreach ($transactions->lazyById(500) as $tx) {
                fputcsv($file, array_map([UnifiedReportExport::class, 'safeCell'], [
                    $tx->id,
                    $tx->created_at->format('Y-m-d H:i:s'),
                    $tx->wallet->name ?? '-',
                    $tx->type,
                    $tx->status,
                    $tx->amount,
                    $tx->balance_after,
                    $tx->description,
                    $tx->source_type ? "{$tx->source_type}#{$tx->source_id}" : '-',
                ]));
            }
            fclose($file);
        }, "platform-revenue-{$from->toDateString()}-to-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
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
