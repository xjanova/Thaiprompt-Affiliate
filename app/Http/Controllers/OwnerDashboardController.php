<?php

namespace App\Http\Controllers;

use App\Models\AiBotProfile;
use App\Models\BotRental;
use App\Models\OwnerEarning;
use App\Models\OwnerPayout;
use App\Models\RentalTransaction;
use App\Services\RentalService;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;
use App\Support\ThaiBankCodes;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OwnerDashboardController extends Controller
{
    private RentalService $rentalService;

    public function __construct()
    {
        $this->middleware('auth');
        $this->rentalService = new RentalService;
    }

    /**
     * Owner dashboard overview
     */
    public function index(Request $request)
    {
        $owner = Auth::user();

        // Get owner's bots
        $bots = AiBotProfile::where('owner_id', $owner->id)
            ->where('is_rentable', true)
            ->withCount(['rentals' => function ($query) {
                $query->active()->current();
            }])
            ->get();

        // Current month earnings summary
        $currentMonth = now()->format('Y-m');
        $earningsSummary = $this->rentalService->getOwnerEarningsSummary($owner, $currentMonth);

        // All-time summary
        $allTimeSummary = $this->rentalService->getOwnerEarningsSummary($owner);
        $balance = $this->rentalService->getOwnerBalance($owner);

        // Recent transactions
        $recentTransactions = RentalTransaction::whereHas('rental', function ($query) use ($owner) {
            $query->whereHas('botProfile', function ($q) use ($owner) {
                $q->where('owner_id', $owner->id);
            });
        })
            ->with(['rental.botProfile', 'user'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        // Monthly earnings chart (last 12 months)
        $monthlyEarnings = OwnerEarning::forOwner($owner->id)
            ->where('earning_month', '>=', now()->startOfMonth()->subMonths(11)->format('Y-m'))
            ->select('earning_month', DB::raw('SUM(net_amount) as total'))
            ->groupBy('earning_month')
            ->orderBy('earning_month')
            ->get()
            ->pluck('total', 'earning_month');

        // Stats by bot
        $botStats = $bots->map(function ($bot) {
            $earnings = OwnerEarning::where('bot_profile_id', $bot->id)
                ->where('earning_month', now()->format('Y-m'))
                ->sum('net_amount');

            return [
                'bot' => $bot,
                'active_rentals' => $bot->rentals_count,
                'monthly_earnings' => $earnings,
            ];
        });

        return view('owner-dashboard.index', compact(
            'bots',
            'earningsSummary',
            'allTimeSummary',
            'balance',
            'recentTransactions',
            'monthlyEarnings',
            'botStats'
        ));
    }

    /**
     * Detailed earnings report
     */
    public function earnings(Request $request)
    {
        $owner = Auth::user();

        $query = OwnerEarning::forOwner($owner->id)
            ->with(['botProfile', 'rental', 'transaction']);

        // Month filter
        if ($request->filled('month')) {
            $query->forMonth($request->month);
        } else {
            // Default: current month
            $query->forMonth(now()->format('Y-m'));
        }

        // Bot filter
        if ($request->filled('bot_id')) {
            $query->where('bot_profile_id', $request->bot_id);
        }

        // ⚠️ รวมยอดก่อนแบ่งหน้า — paginate() ทิ้ง LIMIT/OFFSET ไว้ใน query ทำให้หน้า 2 เป็นต้นไปได้ยอด 0
        $summary = [
            'total_gross' => $query->sum('gross_amount'),
            'total_commission' => $query->sum('commission'),
            'total_net' => $query->sum('net_amount'),
        ];
        $earnings = $query->orderBy('earning_date', 'desc')
            ->paginate(20)
            ->withQueryString();
        $balance = $this->rentalService->getOwnerBalance($owner);

        // Get owner's bots for filter
        $bots = AiBotProfile::where('owner_id', $owner->id)
            ->where('is_rentable', true)
            ->get();

        // Available months for filter
        $availableMonths = OwnerEarning::forOwner($owner->id)
            ->select('earning_month')
            ->distinct()
            ->orderBy('earning_month', 'desc')
            ->pluck('earning_month');

        return view('owner-dashboard.earnings', compact(
            'earnings',
            'summary',
            'balance',
            'bots',
            'availableMonths'
        ) + $this->payoutRules());
    }

    /**
     * Bot rentals management
     */
    public function rentals(Request $request)
    {
        $owner = Auth::user();

        $query = BotRental::whereHas('botProfile', function ($q) use ($owner) {
            $q->where('owner_id', $owner->id);
        })->with(['botProfile', 'renter']);

        // Status filter
        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->active();
            } else {
                $query->where('status', $request->status);
            }
        }

        // Bot filter
        if ($request->filled('bot_id')) {
            $query->where('bot_profile_id', $request->bot_id);
        }

        // Type filter
        if ($request->filled('type')) {
            $query->where('rental_type', $request->type);
        }

        $rentals = $query->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        // Stats
        $stats = [
            'total_rentals' => BotRental::whereHas('botProfile', function ($q) use ($owner) {
                $q->where('owner_id', $owner->id);
            })->count(),
            'active_rentals' => BotRental::whereHas('botProfile', function ($q) use ($owner) {
                $q->where('owner_id', $owner->id);
            })->active()->count(),
            'monthly_rentals' => BotRental::whereHas('botProfile', function ($q) use ($owner) {
                $q->where('owner_id', $owner->id);
            })->where('rental_type', 'monthly')->active()->count(),
            'per_message_rentals' => BotRental::whereHas('botProfile', function ($q) use ($owner) {
                $q->where('owner_id', $owner->id);
            })->where('rental_type', 'per_message')->active()->count(),
        ];

        // Get owner's bots for filter
        $bots = AiBotProfile::where('owner_id', $owner->id)
            ->where('is_rentable', true)
            ->get();

        return view('owner-dashboard.rentals', compact('rentals', 'stats', 'bots'));
    }

    /**
     * ขอถอนรายได้ตามยอดที่ระบุ
     */
    public function requestPayout(Request $request)
    {
        $validated = $request->validate([
            'request_key' => 'required|uuid',
            'amount' => 'required|numeric|decimal:0,2|min:'.RentalService::MIN_PAYOUT,
            'payout_method' => 'required|in:bank_transfer,promptpay',
            'bank_name' => ['nullable', 'required_if:payout_method,bank_transfer', Rule::in(ThaiBankCodes::PAYOUT_BANKS)],
            'account_number' => ['required', 'string', 'max:50', 'regex:/^[0-9][0-9\s\-]{7,}[0-9]$/'],
            'account_name' => 'required|string|max:255',
        ], [
            'request_key.*' => 'กรุณาโหลดหน้านี้ใหม่แล้วส่งคำขออีกครั้ง',
            'amount.min' => 'ยอดถอนขั้นต่ำ '.RentalService::MIN_PAYOUT.' บาท',
            'amount.*' => 'กรุณากรอกจำนวนเงินเป็นตัวเลข ทศนิยมไม่เกิน 2 ตำแหน่ง',
            'payout_method.*' => 'กรุณาเลือกวิธีการจ่าย',
            'bank_name.*' => 'กรุณาเลือกธนาคาร',
            'account_number.required' => 'กรุณากรอกเลขที่บัญชีหรือพร้อมเพย์',
            'account_number.*' => 'เลขที่บัญชีหรือพร้อมเพย์ต้องเป็นตัวเลข (ใส่ขีดหรือเว้นวรรคได้)',
            'account_name.*' => 'กรุณากรอกชื่อบัญชี',
        ]);

        try {
            $payout = $this->rentalService->requestPayout(Auth::user(), $validated['request_key'], (float) $validated['amount'], $validated['payout_method'], [
                'bank_name' => $validated['payout_method'] === 'bank_transfer' ? $validated['bank_name'] : null,
                'account_number' => preg_replace('/[\s\-]/', '', $validated['account_number']),
                'account_name' => trim($validated['account_name']),
            ]);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', ($payout->wasRecentlyCreated ? 'ส่งคำขอถอนเงินสำเร็จ' : 'คำขอนี้ส่งไปแล้ว')
            .' จำนวน '.number_format($payout->amount, 2).' บาท'
            .($payout->tax > 0 ? ' หักภาษี '.number_format($payout->tax, 2).' บาท ยอดโอน '.number_format($payout->net_amount, 2).' บาท' : ''));
    }

    /**
     * Payout history
     */
    public function payouts(Request $request)
    {
        $owner = Auth::user();

        $payouts = OwnerPayout::where('owner_id', $owner->id)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $balance = $this->rentalService->getOwnerBalance($owner);

        return view('owner-dashboard.payouts', compact('payouts', 'balance') + $this->payoutRules());
    }

    /**
     * กติกาถอนที่หน้ารายได้และหน้าประวัติต้องบอกตรงกัน
     *
     * @return array{kycVerified: bool, taxNote: ?string} taxNote = null เมื่อปิดการหักภาษี
     */
    private function payoutRules(): array
    {
        return [
            'kycVerified' => Auth::user()->isKycVerified(),
            'taxNote' => app(WithdrawalTaxService::class)->reasonFor(WalletIncomeSource::GENERAL),
        ];
    }
}
