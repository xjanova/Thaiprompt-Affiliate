<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;
use App\Support\AdminErrorText;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class WalletSettingsController extends Controller
{
    /**
     * แสดงหน้าตั้งค่า Wallet พร้อมข้อมูลกระเป๋าเงินทุกคน
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        if (! auth()->user()->hasPermission('manage_wallet_settings')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }

        // ดึงการตั้งค่า Wallet แบ่งตามกลุ่ม
        $settings = WalletSetting::active()
            ->orderBy('group')
            ->orderBy('sort_order')
            ->get()
            ->groupBy('group');

        $groups = [
            'limits' => 'ข้อจำกัดและขีดจำกัด',
            'fees' => 'ค่าธรรมเนียม',
            'tax' => 'ภาษี',
            'payment_methods' => 'ช่องทางการชำระเงิน',
            'general' => 'ทั่วไป',
        ];

        // ดึงข้อมูลกระเป๋าเงินผู้ใช้ทุกคน พร้อม Filter และ Search
        $walletsQuery = Wallet::with(['user:id,name,email,profile_picture,phone'])
            ->select([
                'wallets.*',
                DB::raw('(SELECT COUNT(*) FROM wallet_transactions WHERE wallet_transactions.wallet_id = wallets.id) as transaction_count'),
            ]);

        // กรองตามสถานะ
        if ($request->filled('status')) {
            $walletsQuery->where('status', $request->status);
        }

        // ค้นหาตามชื่อ/อีเมล/wallet address
        if ($request->filled('search')) {
            $search = $request->search;
            $walletsQuery->where(function ($q) use ($search) {
                $q->where('wallet_address', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        // กรองตามยอดเงิน
        if ($request->filled('balance_min')) {
            $walletsQuery->where('balance', '>=', $request->balance_min);
        }
        if ($request->filled('balance_max')) {
            $walletsQuery->where('balance', '<=', $request->balance_max);
        }

        // เรียงลำดับ
        $sortBy = $request->get('sort_by', 'balance');
        $sortDir = $request->get('sort_dir', 'desc');
        $walletsQuery->orderBy($sortBy, $sortDir);

        // Pagination
        $wallets = $walletsQuery->paginate(20)->withQueryString();

        // สถิติรวม
        $walletStats = [
            'total_wallets' => Wallet::count(),
            'active_wallets' => Wallet::where('status', 'active')->count(),
            'locked_wallets' => Wallet::where('status', 'locked')->count(),
            'total_balance' => Wallet::sum('balance'),
            'total_income' => Wallet::sum('total_income'),
            'total_expense' => Wallet::sum('total_expense'),
        ];

        // กติกาภาษีที่สมาชิกเห็นจริงตามค่าที่ตั้งไว้ (ว่าง = ปิดการหักภาษี)
        $taxPolicy = app(WithdrawalTaxService::class)->policy();

        return view('admin.wallet.wallet-settings', compact('settings', 'groups', 'wallets', 'walletStats', 'taxPolicy'));
    }

    /**
     * Update a specific setting
     */
    public function update(Request $request, $key)
    {
        if (! auth()->user()->hasPermission('manage_wallet_settings')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ในการดำเนินการนี้');
        }

        $request->validate([
            'value' => 'required',
        ]);

        if ($error = $this->taxRateError((string) $key, $request->value, (float) WalletSetting::get('tax_percentage', 0))) {
            return redirect()->back()->with('error', $error);
        }

        try {
            $success = WalletSetting::set($key, $request->value);

            if ($success) {
                Cache::forget('wallet_settings');

                return redirect()->back()->with('success', 'อัพเดทการตั้งค่าเรียบร้อยแล้ว');
            } else {
                return redirect()->back()->with('error', 'ไม่พบการตั้งค่านี้');
            }
        } catch (Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Bulk update settings
     */
    public function bulkUpdate(Request $request)
    {
        if (! auth()->user()->hasPermission('manage_wallet_settings')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ในการดำเนินการนี้');
        }

        $settings = (array) $request->input('settings', []);
        $base = $settings['tax_percentage'] ?? WalletSetting::get('tax_percentage', 0);
        foreach ($settings as $key => $value) {
            if ($error = $this->taxRateError((string) $key, $value, is_numeric($base) ? (float) $base : 0.0)) {
                return redirect()->back()->with('error', $error);
            }
        }

        try {
            $count = 0;

            foreach ($settings as $key => $value) {
                if (WalletSetting::set($key, $value)) {
                    $count++;
                }
            }

            Cache::forget('wallet_settings');

            return redirect()->back()->with('success', "อัพเดทการตั้งค่า {$count} รายการเรียบร้อยแล้ว");
        } catch (Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ตรวจอัตราภาษีก่อนบันทึก (null = ผ่าน หรือไม่ใช่ช่องอัตราภาษี)
     *
     * อัตราแยกตามที่มาของเงินต้องไม่เกินอัตราหลัก — ไม่งั้นส่วนที่แพลตฟอร์มออกให้จะติดลบ
     * (ตอนคิดจริง WithdrawalTaxService จำกัดซ้ำอีกชั้น เผื่อแอดมินลดอัตราหลักทีหลัง)
     */
    private function taxRateError(string $key, mixed $value, float $base): ?string
    {
        $isBase = $key === 'tax_percentage';
        if (! $isBase && ! in_array($key, ['tax_rate_rider', 'tax_rate_shop', 'tax_rate_own'], true)) {
            return null;
        }

        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
            return 'อัตราภาษีต้องเป็นตัวเลข 0 ถึง 100';
        }

        return ! $isBase && (float) $value > $base
            ? 'อัตราภาษีนี้ต้องไม่เกินอัตราหลัก '.rtrim(rtrim(number_format($base, 2), '0'), '.').'%'
            : null;
    }

    /**
     * Toggle setting active status
     */
    public function toggle($id)
    {
        if (! auth()->user()->hasPermission('manage_wallet_settings')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        try {
            $setting = WalletSetting::findOrFail($id);
            $setting->is_active = ! $setting->is_active;
            $setting->save();

            Cache::forget('wallet_settings');

            return response()->json([
                'success' => true,
                'is_active' => $setting->is_active,
            ]);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get current fee calculation
     *
     * เครื่องคิดเลขไม่ผูกกับกระเป๋าใคร แอดมินจึงเลือกที่มาของเงินเอง (source) — การถอนจริงระบบดูจากรายการในกระเป๋าเท่านั้น
     */
    public function calculateFee(Request $request)
    {
        $request->validate([
            'type' => 'required|in:withdrawal,transfer',
            'amount' => 'required|numeric|min:0|max:999999999',
            'source' => 'nullable|in:'.implode(',', WalletIncomeSource::ALL),
        ]);

        $amount = $request->amount;
        $type = $request->type;

        if ($type === 'withdrawal') {
            $source = $request->input('source') ?: WalletIncomeSource::GENERAL;
            $fee = WalletSetting::calculateWithdrawalFee((float) $amount, WalletIncomeSource::walletType($source));
            $quote = app(WithdrawalTaxService::class)->quoteForSource($source, (float) $amount);
            $tax = $quote->tax;
            $netAmount = round($amount - $fee - $tax, 2);

            return response()->json([
                'amount' => $amount,
                'fee' => $fee,
                ...$quote->toArray(),
                'net_amount' => $netAmount,
                'formatted' => [
                    'tax_platform_share' => number_format($quote->platformShare, 2),
                    'amount' => number_format($amount, 2),
                    'fee' => number_format($fee, 2),
                    'tax' => number_format($tax, 2),
                    'net_amount' => number_format($netAmount, 2),
                ],
            ]);
        } elseif ($type === 'transfer') {
            $fee = WalletSetting::calculateTransferFee($amount);
            $totalAmount = $amount + $fee;

            return response()->json([
                'amount' => $amount,
                'fee' => $fee,
                'total_amount' => $totalAmount,
                'formatted' => [
                    'amount' => number_format($amount, 2),
                    'fee' => number_format($fee, 2),
                    'total_amount' => number_format($totalAmount, 2),
                ],
            ]);
        }
    }

    /**
     * Reset to default settings
     */
    public function resetToDefaults()
    {
        if (! auth()->user()->isSuperAdmin()) {
            return redirect()->back()->with('error', 'เฉพาะ Super Admin เท่านั้นที่สามารถรีเซ็ตการตั้งค่าได้');
        }

        try {
            // Reset to default values
            WalletSetting::set('withdrawal_min_amount', 100);
            WalletSetting::set('withdrawal_max_amount', 100000);
            WalletSetting::set('withdrawal_fee_free_below', 1000);
            WalletSetting::set('withdrawal_fee_type', 'fixed');
            WalletSetting::set('withdrawal_fee_amount', 10);
            WalletSetting::set('withdrawal_fee_min', 0);
            WalletSetting::set('withdrawal_fee_max', 10);
            WalletSetting::set('tax_enabled', 1);
            WalletSetting::set('tax_percentage', 3);
            WalletSetting::set('tax_rate_rider', 1.5);
            WalletSetting::set('tax_rate_shop', 0);
            WalletSetting::set('tax_rate_own', 0);
            WalletSetting::set('transfer_fee_amount', 5);
            WalletSetting::set('transfer_min_amount', 10);
            WalletSetting::set('transfer_daily_limit', 50000);
            WalletSetting::set('deposit_min_amount', 1);
            WalletSetting::set('withdrawal_requires_approval', 1);
            WalletSetting::set('auto_approve_threshold', 0);

            Cache::forget('wallet_settings');

            return redirect()->back()->with('success', 'รีเซ็ตการตั้งค่าเป็นค่าเริ่มต้นเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }
}
