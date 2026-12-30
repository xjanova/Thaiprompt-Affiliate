<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CryptoCurrency;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use App\Models\CryptoWithdrawalRequest;
use App\Services\Crypto\DepositDetectionService;
use App\Services\Crypto\WithdrawalProcessingService;
use App\Support\AdminErrorText;
use Illuminate\Http\Request;

class CryptoManagementController extends Controller
{
    protected WithdrawalProcessingService $withdrawalService;

    protected DepositDetectionService $depositService;

    public function __construct(
        WithdrawalProcessingService $withdrawalService,
        DepositDetectionService $depositService
    ) {
        $this->withdrawalService = $withdrawalService;
        $this->depositService = $depositService;
    }

    /**
     * Crypto Dashboard
     */
    public function dashboard()
    {
        // Statistics
        $stats = [
            'total_wallets' => CryptoWallet::count(),
            'active_wallets' => CryptoWallet::where('status', 'active')->count(),
            'total_users' => CryptoWallet::distinct('user_id')->count(),

            'pending_deposits' => CryptoTransaction::where('type', 'deposit')
                ->where('status', 'pending')
                ->count(),
            'pending_withdrawals' => CryptoWithdrawalRequest::where('status', 'pending')->count(),
            'reviewing_withdrawals' => CryptoWithdrawalRequest::where('status', 'reviewing')->count(),

            // ซื้อขายและโอนจบที่สถานะ completed ส่วนรายการบนเชนจบที่ confirmed · โอนระหว่างสมาชิกนับขาเดียว
            'total_volume_24h' => CryptoTransaction::where('created_at', '>=', now()->subHours(24))
                ->whereIn('status', CryptoTransaction::DONE)->where('type', '!=', 'transfer_in')
                ->sum('amount_thb'),

            'deposits_24h' => CryptoTransaction::where('type', 'deposit')
                ->where('created_at', '>=', now()->subHours(24))
                ->whereIn('status', CryptoTransaction::DONE)
                ->count(),

            'withdrawals_24h' => CryptoTransaction::where('type', 'withdrawal')
                ->where('created_at', '>=', now()->subHours(24))
                ->whereIn('status', CryptoTransaction::DONE)
                ->count(),
        ];

        // Recent transactions
        $recentTransactions = CryptoTransaction::with(['user', 'currency', 'cryptoWallet'])
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        // Pending withdrawals needing review
        $pendingWithdrawals = CryptoWithdrawalRequest::with(['user', 'currency', 'cryptoWallet'])
            ->whereIn('status', ['pending', 'reviewing'])
            ->orderBy('created_at', 'asc')
            ->limit(10)
            ->get();

        // Currency statistics
        $currencyStats = CryptoCurrency::withCount([
            'transactions' => function ($q) {
                $q->where('status', 'confirmed')
                    ->where('created_at', '>=', now()->subDays(30));
            },
        ])->get();

        // Daily volume chart data (last 30 days)
        $volumeData = $this->getDailyVolumeData(30);

        return view('admin.crypto.dashboard', compact(
            'stats',
            'recentTransactions',
            'pendingWithdrawals',
            'currencyStats',
            'volumeData'
        ));
    }

    /**
     * Withdrawal Management
     */
    public function withdrawals(Request $request)
    {
        $query = CryptoWithdrawalRequest::with(['user', 'currency', 'cryptoWallet']);

        // Filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('currency')) {
            $currency = CryptoCurrency::where('code', $request->currency)->first();
            if ($currency) {
                $query->where('crypto_currency_id', $currency->id);
            }
        }

        $withdrawals = $query->orderBy('created_at', 'desc')->paginate(50);

        $currencies = CryptoCurrency::active()->get();

        $stats = $this->withdrawalService->getWithdrawalStats();
        $stats['rejected'] = CryptoWithdrawalRequest::where('status', 'rejected')->count();

        return view('admin.crypto.withdrawals', compact('withdrawals', 'currencies', 'stats'));
    }

    /**
     * Approve withdrawal
     */
    public function approveWithdrawal($id)
    {
        $withdrawal = CryptoWithdrawalRequest::findOrFail($id);

        if ($withdrawal->status !== 'pending' && $withdrawal->status !== 'reviewing') {
            return back()->with('error', 'ไม่สามารถอนุมัติคำขอนี้ได้');
        }

        try {
            // บริการคืน false เมื่อยอดไม่พอหรือส่งไม่สำเร็จ ห้ามทำขั้นถัดไปหรือแจ้งว่าสำเร็จ
            if (! $this->withdrawalService->approveWithdrawal($withdrawal)) {
                return back()->with('error', 'อนุมัติไม่ได้: ยอดในกระเป๋าไม่พอสำหรับจำนวนที่ถอนรวมค่าธรรมเนียม');
            }

            if (! $this->withdrawalService->executeWithdrawal($withdrawal)) {
                return back()->with('error', match ($withdrawal->status) {
                    'failed' => 'ส่งธุรกรรมไม่สำเร็จ ระบบคืนยอดเข้ากระเป๋าผู้ใช้แล้ว: '.$withdrawal->error_message,
                    'sending', 'send_review' => 'ห้ามส่งซ้ำ: ธุรกรรมนี้ส่งไปแล้วหรืออาจส่งไปแล้ว ระบบยังไม่คืนยอด กรุณาตรวจบนบล็อกเชนก่อน',
                    default => 'คำขอนี้ถูกดำเนินการไปแล้ว ระบบไม่ได้ส่งซ้ำ',
                });
            }

            return back()->with('success', 'อนุมัติและดำเนินการถอนเงินสำเร็จ');
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Reject withdrawal
     */
    public function rejectWithdrawal(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $withdrawal = CryptoWithdrawalRequest::findOrFail($id);

        // ปฏิเสธได้เฉพาะรายการที่ยังไม่ได้ส่งเหรียญออกไป
        if (! in_array($withdrawal->status, ['pending', 'verifying', 'reviewing', 'approved'], true)) {
            return back()->with('error', 'ไม่สามารถปฏิเสธคำขอนี้ได้ เพราะสถานะเปลี่ยนไปแล้ว');
        }

        try {
            $this->withdrawalService->rejectWithdrawal($withdrawal, $request->reason);

            return back()->with('success', 'ปฏิเสธคำขอถอนเงินสำเร็จ');
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ปิดคำขอที่ค้างตรวจการส่ง หลังแอดมินตรวจบนบล็อกเชนแล้ว
     */
    public function resolveSendReview(Request $request, $id)
    {
        $data = $request->validate([
            'outcome' => 'required|in:sent,not_sent',
            'note' => 'required|string|min:10|max:500',
            'checked' => 'accepted',
            'tx_hash' => ['nullable', 'string', 'regex:/^\s*(0x)?[0-9a-fA-F]{64}\s*$/'],
        ], [
            'note.required' => 'กรุณาเขียนสิ่งที่ตรวจพบบนบล็อกเชน',
            'note.min' => 'กรุณาเขียนสิ่งที่ตรวจพบอย่างน้อย :min ตัวอักษร',
            'checked.accepted' => 'กรุณาติ๊กยืนยันว่าตรวจบนบล็อกเชนแล้ว',
            'tx_hash.regex' => 'รูปแบบ tx hash ไม่ถูกต้อง (ตัวเลขและ a-f 64 ตัว)',
        ]);

        $withdrawal = CryptoWithdrawalRequest::findOrFail($id);
        $sent = $data['outcome'] === 'sent';

        try {
            $this->withdrawalService->resolveSendReview($withdrawal, $sent, $request->user(), $data['note'], $data['tx_hash'] ?? null);
        } catch (\Exception $e) {
            return back()->withInput()->with('error', AdminErrorText::from($e));
        }

        return back()->with('success', $sent
            ? 'ปิดคำขอ #'.$withdrawal->id.' แล้ว: ส่งสำเร็จ ไม่มีการคืนยอด'
            : 'ปิดคำขอ #'.$withdrawal->id.' แล้ว: คืนยอดเข้ากระเป๋าผู้ใช้เรียบร้อย');
    }

    /**
     * Transaction Monitor
     */
    public function transactions(Request $request)
    {
        $query = CryptoTransaction::with(['user', 'currency', 'cryptoWallet']);

        // Filters
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('currency')) {
            $currency = CryptoCurrency::where('code', $request->currency)->first();
            if ($currency) {
                $query->where('crypto_currency_id', $currency->id);
            }
        }

        if ($request->filled('tx_hash')) {
            $query->where('tx_hash', 'like', '%'.$request->tx_hash.'%');
        }

        $transactions = $query->orderBy('created_at', 'desc')->paginate(50);

        $currencies = CryptoCurrency::active()->get();

        return view('admin.crypto.transactions', compact('transactions', 'currencies'));
    }

    /**
     * Wallets Management
     */
    public function wallets(Request $request)
    {
        $query = CryptoWallet::with(['user', 'cryptoAddresses.currency']);

        if ($request->filled('type')) {
            $query->where('wallet_type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        $wallets = $query->orderBy('created_at', 'desc')->paginate(50);

        return view('admin.crypto.wallets', compact('wallets'));
    }

    /**
     * Currency Management
     */
    public function currencies()
    {
        $currencies = CryptoCurrency::withCount('transactions')->get();

        return view('admin.crypto.currencies', compact('currencies'));
    }

    /**
     * Update currency settings
     */
    public function updateCurrency(Request $request, $id)
    {
        $request->validate([
            'is_active' => 'boolean',
            'deposit_enabled' => 'boolean',
            'withdrawal_enabled' => 'boolean',
            'min_deposit' => 'nullable|numeric|min:0',
            'min_withdrawal' => 'nullable|numeric|min:0',
            'max_withdrawal' => 'nullable|numeric|min:0',
            'withdrawal_fee' => 'nullable|numeric|min:0',
        ]);

        $currency = CryptoCurrency::findOrFail($id);
        $currency->update($request->only([
            'is_active',
            'deposit_enabled',
            'withdrawal_enabled',
            'min_deposit',
            'min_withdrawal',
            'max_withdrawal',
            'withdrawal_fee',
        ]));

        return back()->with('success', 'อัปเดตการตั้งค่าสำเร็จ');
    }

    /**
     * Manual deposit scan
     */
    public function scanDeposits()
    {
        try {
            $results = $this->depositService->scanForDeposits();

            return back()->with('success',
                "สแกนเสร็จสิ้น: ตรวจพบ {$results['detected']} รายการ, ประมวลผล {$results['processed']} รายการ"
            );
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Manual withdrawal processing
     */
    public function processWithdrawals()
    {
        try {
            $results = $this->withdrawalService->processPendingWithdrawals();

            return back()->with('success',
                "ประมวลผลเสร็จสิ้น: อนุมัติ {$results['approved']} รายการ, ส่ง {$results['sent']} รายการ"
            );
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * System Settings
     */
    public function settings()
    {
        $settings = [
            'max_auto_approve_amount' => config('crypto.max_auto_approve_amount', 100000),
            'auto_approve_enabled' => config('crypto.auto_approve_enabled', true),
            'deposit_scan_interval' => config('crypto.deposit_scan_interval', 30),
            'withdrawal_process_interval' => config('crypto.withdrawal_process_interval', 60),
        ];

        return view('admin.crypto.settings', compact('settings'));
    }

    /**
     * Update system settings
     */
    public function updateSettings(Request $request)
    {
        $request->validate([
            'max_auto_approve_amount' => 'required|numeric|min:0',
            'auto_approve_enabled' => 'boolean',
            'deposit_scan_interval' => 'required|integer|min:10',
            'withdrawal_process_interval' => 'required|integer|min:30',
        ]);

        // ยังไม่มีที่เก็บค่า (หน้านี้อ่านจาก config/crypto) — ต้องบอกตรงๆ ว่าไม่ได้บันทึก
        return back()->withInput()->with('warning', 'ค่าที่กรอกยังไม่ถูกบันทึก: หน้านี้ยังไม่มีระบบเก็บการตั้งค่า ต้องแก้ที่ไฟล์ตั้งค่าของเซิร์ฟเวอร์');
    }

    /**
     * Get daily volume data for charts
     */
    protected function getDailyVolumeData(int $days): array
    {
        // เงินเข้า = ฝากและซื้อเหรียญ · เงินออก = ถอนและขายเหรียญ (โอนระหว่างสมาชิกไม่ใช่เงินเข้าออก)
        $rows = CryptoTransaction::whereIn('status', CryptoTransaction::DONE)->where('created_at', '>=', today()->subDays($days - 1))
            ->selectRaw("DATE(created_at) as day, SUM(CASE WHEN type IN ('deposit', 'exchange_buy') THEN amount_thb ELSE 0 END) as money_in, SUM(CASE WHEN type IN ('withdrawal', 'exchange_sell') THEN amount_thb ELSE 0 END) as money_out")
            ->groupBy('day')->toBase()->get()->keyBy('day');
        $data = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = today()->subDays($i)->toDateString();
            $in = (float) ($rows[$date]->money_in ?? 0);
            $out = (float) ($rows[$date]->money_out ?? 0);
            $data[] = ['date' => $date, 'deposits' => $in, 'withdrawals' => $out, 'total' => $in + $out];
        }

        return $data;
    }
}
