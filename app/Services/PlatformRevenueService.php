<?php

namespace App\Services;

use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PlatformRevenueService
 *
 * จัดการรายได้ Platform - เก็บค่า Fee, VAT, MLM Pool
 */
class PlatformRevenueService
{
    /**
     * เก็บค่า Platform Fee
     *
     * @param  float  $amount  จำนวนเงิน
     * @param  string  $sourceType  ที่มา (Order, ServiceBooking)
     * @param  int  $sourceId  ID ที่มา
     * @param  int|null  $relatedUserId  Seller/Provider ID
     * @param  array  $metadata  ข้อมูลเพิ่มเติม
     */
    public function collectPlatformFee(
        float $amount,
        string $sourceType,
        int $sourceId,
        ?int $relatedUserId = null,
        array $metadata = []
    ): PlatformTransaction {
        $wallet = PlatformWallet::getFeeWallet();

        $transaction = $wallet->addFunds(
            $amount,
            'order_fee',
            $sourceType,
            $sourceId,
            $metadata
        );

        $transaction->update([
            'related_user_id' => $relatedUserId,
            'description' => "ค่าธรรมเนียมจาก {$sourceType} #{$sourceId}",
        ]);

        return $transaction;
    }

    /**
     * เก็บภาษี VAT
     *
     * @param  float  $amount  จำนวนภาษี
     * @param  string  $sourceType  ที่มา
     * @param  int  $sourceId  ID ที่มา
     * @param  array  $metadata  ข้อมูลเพิ่มเติม
     */
    public function collectVat(
        float $amount,
        string $sourceType,
        int $sourceId,
        array $metadata = []
    ): PlatformTransaction {
        $wallet = PlatformWallet::getVatWallet();

        $transaction = $wallet->addFunds(
            $amount,
            'vat_collection',
            $sourceType,
            $sourceId,
            $metadata
        );

        $transaction->update([
            'description' => "ภาษี VAT จาก {$sourceType} #{$sourceId}",
        ]);

        return $transaction;
    }

    /**
     * เก็บเงินเข้ากองทุน MLM Commission
     *
     * @param  float  $amount  จำนวนเงิน
     * @param  string  $sourceType  ที่มา
     * @param  int  $sourceId  ID ที่มา
     * @param  array  $metadata  ข้อมูลเพิ่มเติม
     */
    public function collectMlmPool(
        float $amount,
        string $sourceType,
        int $sourceId,
        array $metadata = []
    ): PlatformTransaction {
        $wallet = PlatformWallet::getMlmPoolWallet();

        $transaction = $wallet->addFunds(
            $amount,
            'mlm_commission_pool',
            $sourceType,
            $sourceId,
            $metadata
        );

        $transaction->update([
            'description' => "เงินกองทุนสายงาน จาก {$sourceType} #{$sourceId}",
        ]);

        return $transaction;
    }

    /**
     * บันทึกรายได้เข้ากระเป๋าที่ระบุ
     *
     * @param  string  $walletSlug  ชื่อ slug ของกระเป๋า (admin_shop, admin_services, etc.)
     * @param  float  $amount  จำนวนเงิน
     * @param  string  $subType  ประเภทย่อย
     * @param  string  $description  คำอธิบาย
     * @param  string|null  $sourceType  ที่มา
     * @param  int|null  $sourceId  ID ที่มา
     * @param  int|null  $relatedUserId  User ID ที่เกี่ยวข้อง
     * @param  array  $metadata  ข้อมูลเพิ่มเติม
     */
    public function recordIncome(
        string $walletSlug,
        float $amount,
        string $subType,
        string $description,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?int $relatedUserId = null,
        array $metadata = []
    ): ?PlatformTransaction {
        // ดึงกระเป๋าตาม slug
        $wallet = PlatformWallet::findBySlug($walletSlug);

        if (! $wallet) {
            // ลองสร้างกระเป๋าใหม่ถ้าไม่พบ
            $wallet = match ($walletSlug) {
                'admin_shop' => PlatformWallet::getAdminShopWallet(),
                'admin_services' => PlatformWallet::getAdminServicesWallet(),
                'fee' => PlatformWallet::getFeeWallet(),
                'vat' => PlatformWallet::getVatWallet(),
                'mlm_pool' => PlatformWallet::getMlmPoolWallet(),
                'refund_pool' => PlatformWallet::getRefundPoolWallet(),
                default => null,
            };
        }

        if (! $wallet) {
            return null;
        }

        $transaction = $wallet->addFunds(
            $amount,
            $subType,
            $sourceType,
            $sourceId,
            $metadata
        );

        $transaction->update([
            'description' => $description,
            'related_user_id' => $relatedUserId,
        ]);

        return $transaction;
    }

    /**
     * จ่ายคอมมิชชัน MLM จากกองทุน
     *
     * @param  float  $amount  จำนวนเงิน
     * @param  int  $userId  ผู้รับ
     * @param  string  $sourceType  ที่มา
     * @param  int  $sourceId  ID ที่มา
     * @param  array  $metadata  ข้อมูลเพิ่มเติม
     */
    public function payMlmCommission(
        float $amount,
        int $userId,
        string $sourceType,
        int $sourceId,
        array $metadata = []
    ): PlatformTransaction {
        $wallet = PlatformWallet::getMlmPoolWallet();

        $transaction = $wallet->deductFunds(
            $amount,
            'mlm_payout',
            $sourceType,
            $sourceId,
            $metadata
        );

        $transaction->update([
            'related_user_id' => $userId,
            'description' => "จ่ายคอมมิชชันสายงาน ให้ User #{$userId}",
        ]);

        return $transaction;
    }

    /**
     * ภาษีหัก ณ ที่จ่ายที่เก็บไว้รอนำส่งในช่วงเวลา (รวมส่วนที่แพลตฟอร์มออกให้)
     *
     * แสดงแยกจากรายได้เสมอ — ทุกยอดรายได้/รายจ่ายในคลาสนี้ไม่นับกระเป๋าภาษีนี้
     */
    public function withheldTaxBetween(Carbon $from, Carbon $to): float
    {
        return round((float) PlatformTransaction::query()
            ->withheldTax()
            ->income()
            ->completed()
            ->whereBetween('created_at', [$from, $to])
            ->sum('amount'), 2);
    }

    /**
     * ดึงสรุปรายได้ Platform
     */
    public function getRevenueSummary(?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        $query = PlatformTransaction::query()->excludingWithheldTax()->completed();

        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        $income = (clone $query)->income()->sum('amount');
        $expense = (clone $query)->expense()->sum('amount');

        return [
            'total_income' => $income,
            'total_expense' => $expense,
            'net_profit' => $income - $expense,
            'profit_margin' => $income > 0 ? (($income - $expense) / $income) * 100 : 0,
        ];
    }

    /**
     * ดึงสรุปรายได้แยกตามประเภท
     */
    public function getRevenueByType(?Carbon $startDate = null, ?Carbon $endDate = null): Collection
    {
        $query = PlatformTransaction::query()
            ->excludingWithheldTax()
            ->completed()
            ->income()
            ->selectRaw('sub_type, SUM(amount) as total')
            ->groupBy('sub_type');

        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        return $query->get();
    }

    /**
     * ดึงยอดรายได้รายวัน (สำหรับ Chart)
     *
     * @param  int  $days  จำนวนวัน
     */
    public function getDailyRevenue(int $days = 30): Collection
    {
        return PlatformTransaction::query()
            ->excludingWithheldTax()
            ->completed()
            ->income()
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('DATE(created_at) as date, SUM(amount) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->get();
    }

    /**
     * ดึงยอดรายได้รายเดือน (สำหรับ Chart)
     *
     * @param  int  $months  จำนวนเดือน
     */
    public function getMonthlyRevenue(int $months = 12): Collection
    {
        return PlatformTransaction::query()
            ->excludingWithheldTax()
            ->completed()
            ->income()
            ->where('created_at', '>=', now()->subMonths($months))
            ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as month, SUM(amount) as total')
            ->groupBy('month')
            ->orderBy('month')
            ->get();
    }

    /**
     * ดึงยอดคงเหลือทุกกระเป๋า
     */
    public function getAllWalletBalances(): Collection
    {
        return PlatformWallet::where('is_active', true)
            ->orderBy('type')
            ->get(['id', 'name', 'slug', 'type', 'balance', 'total_income', 'total_expense']);
    }

    /**
     * ดึง transactions ล่าสุด
     */
    public function getRecentTransactions(int $limit = 20): Collection
    {
        return PlatformTransaction::with(['wallet', 'relatedUser'])
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * ดึงสถิติรายวัน
     *
     * @param  Carbon  $date  วันที่ต้องการดูสถิติ
     */
    public function getDailyStats(Carbon $date): array
    {
        $startOfDay = $date->copy()->startOfDay();
        $endOfDay = $date->copy()->endOfDay();

        $income = PlatformTransaction::income()
            ->excludingWithheldTax()
            ->completed()
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->sum('amount');

        $expense = PlatformTransaction::expense()
            ->excludingWithheldTax()
            ->completed()
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->sum('amount');

        // รายได้แยกตาม wallet (ใช้ qualified column names เพื่อหลีกเลี่ยง ambiguous column)
        $byWallet = PlatformTransaction::query()
            ->excludingWithheldTax()
            ->where('platform_transactions.type', 'income')
            ->where('platform_transactions.status', 'completed')
            ->whereBetween('platform_transactions.created_at', [$startOfDay, $endOfDay])
            ->join('platform_wallets', 'platform_transactions.platform_wallet_id', '=', 'platform_wallets.id')
            ->selectRaw('platform_wallets.slug, SUM(platform_transactions.amount) as total')
            ->groupBy('platform_wallets.slug')
            ->pluck('total', 'slug')
            ->toArray();

        return [
            'income' => $income,
            'expense' => $expense,
            'net' => $income - $expense,
            'total' => $income,  // Alias สำหรับ income (รายได้รวม)
            'by_wallet' => $byWallet,
            'withheld_tax' => $this->withheldTaxBetween($startOfDay, $endOfDay),
            'transaction_count' => PlatformTransaction::whereBetween('created_at', [$startOfDay, $endOfDay])->count(),
        ];
    }

    /**
     * ดึงสถิติรายเดือน
     *
     * @param  int  $year  ปี
     * @param  int  $month  เดือน
     */
    public function getMonthlyStats(int $year, int $month): array
    {
        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth();

        $income = PlatformTransaction::income()
            ->excludingWithheldTax()
            ->completed()
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        $expense = PlatformTransaction::expense()
            ->excludingWithheldTax()
            ->completed()
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        // รายได้แยกตาม wallet (ใช้ qualified column names เพื่อหลีกเลี่ยง ambiguous column)
        $byWallet = PlatformTransaction::query()
            ->excludingWithheldTax()
            ->where('platform_transactions.type', 'income')
            ->where('platform_transactions.status', 'completed')
            ->whereBetween('platform_transactions.created_at', [$startOfMonth, $endOfMonth])
            ->join('platform_wallets', 'platform_transactions.platform_wallet_id', '=', 'platform_wallets.id')
            ->selectRaw('platform_wallets.slug, SUM(platform_transactions.amount) as total')
            ->groupBy('platform_wallets.slug')
            ->pluck('total', 'slug')
            ->toArray();

        return [
            'income' => $income,
            'expense' => $expense,
            'net' => $income - $expense,
            'total' => $income,  // Alias สำหรับ income (รายได้รวม)
            'by_wallet' => $byWallet,
            'withheld_tax' => $this->withheldTaxBetween($startOfMonth, $endOfMonth),
            'transaction_count' => PlatformTransaction::whereBetween('created_at', [$startOfMonth, $endOfMonth])->count(),
        ];
    }

    /**
     * ดึงสถิติรายปี
     *
     * @param  int  $year  ปี
     */
    public function getYearlyStats(int $year): array
    {
        $startOfYear = Carbon::create($year, 1, 1)->startOfYear();
        $endOfYear = Carbon::create($year, 12, 31)->endOfYear();

        $income = PlatformTransaction::income()
            ->excludingWithheldTax()
            ->completed()
            ->whereBetween('created_at', [$startOfYear, $endOfYear])
            ->sum('amount');

        $expense = PlatformTransaction::expense()
            ->excludingWithheldTax()
            ->completed()
            ->whereBetween('created_at', [$startOfYear, $endOfYear])
            ->sum('amount');

        // รายได้แยกตาม wallet (ใช้ qualified column names เพื่อหลีกเลี่ยง ambiguous column)
        $byWallet = PlatformTransaction::query()
            ->excludingWithheldTax()
            ->where('platform_transactions.type', 'income')
            ->where('platform_transactions.status', 'completed')
            ->whereBetween('platform_transactions.created_at', [$startOfYear, $endOfYear])
            ->join('platform_wallets', 'platform_transactions.platform_wallet_id', '=', 'platform_wallets.id')
            ->selectRaw('platform_wallets.slug, SUM(platform_transactions.amount) as total')
            ->groupBy('platform_wallets.slug')
            ->pluck('total', 'slug')
            ->toArray();

        // สถิติรายเดือน
        $monthlyBreakdown = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthStart = Carbon::create($year, $m, 1)->startOfMonth();
            $monthEnd = Carbon::create($year, $m, 1)->endOfMonth();

            $monthlyBreakdown[$m] = [
                'income' => PlatformTransaction::income()
                    ->excludingWithheldTax()
                    ->completed()
                    ->whereBetween('created_at', [$monthStart, $monthEnd])
                    ->sum('amount'),
                'expense' => PlatformTransaction::expense()
                    ->excludingWithheldTax()
                    ->completed()
                    ->whereBetween('created_at', [$monthStart, $monthEnd])
                    ->sum('amount'),
            ];
        }

        return [
            'income' => $income,
            'expense' => $expense,
            'net' => $income - $expense,
            'by_wallet' => $byWallet,
            'withheld_tax' => $this->withheldTaxBetween($startOfYear, $endOfYear),
            'transaction_count' => PlatformTransaction::whereBetween('created_at', [$startOfYear, $endOfYear])->count(),
            'monthly_breakdown' => $monthlyBreakdown,
        ];
    }

    /**
     * ดึงสถิติสำหรับ Dashboard
     */
    public function getDashboardStats(): array
    {
        $today = now()->startOfDay();
        $thisMonth = now()->startOfMonth();
        $thisYear = now()->startOfYear();

        return [
            'today' => [
                'income' => PlatformTransaction::income()->excludingWithheldTax()->completed()->where('created_at', '>=', $today)->sum('amount'),
                'expense' => PlatformTransaction::expense()->excludingWithheldTax()->completed()->where('created_at', '>=', $today)->sum('amount'),
            ],
            'this_month' => [
                'income' => PlatformTransaction::income()->excludingWithheldTax()->completed()->where('created_at', '>=', $thisMonth)->sum('amount'),
                'expense' => PlatformTransaction::expense()->excludingWithheldTax()->completed()->where('created_at', '>=', $thisMonth)->sum('amount'),
            ],
            'this_year' => [
                'income' => PlatformTransaction::income()->excludingWithheldTax()->completed()->where('created_at', '>=', $thisYear)->sum('amount'),
                'expense' => PlatformTransaction::expense()->excludingWithheldTax()->completed()->where('created_at', '>=', $thisYear)->sum('amount'),
            ],
            'all_time' => [
                'income' => PlatformTransaction::income()->excludingWithheldTax()->completed()->sum('amount'),
                'expense' => PlatformTransaction::expense()->excludingWithheldTax()->completed()->sum('amount'),
            ],
            'wallets' => $this->getAllWalletBalances(),
        ];
    }

    /**
     * โอนเงินระหว่างกระเป๋า
     *
     * @return array [from_transaction, to_transaction]
     */
    public function transferBetweenWallets(
        PlatformWallet $fromWallet,
        PlatformWallet $toWallet,
        float $amount,
        ?string $description = null,
        ?int $processedBy = null
    ): array {
        return DB::transaction(function () use ($fromWallet, $toWallet, $amount, $description, $processedBy) {
            // หักจากกระเป๋าต้นทาง
            $fromTransaction = $fromWallet->deductFunds(
                $amount,
                'transfer_out',
                'PlatformWallet',
                $toWallet->id,
                ['transfer_to' => $toWallet->slug]
            );

            $fromTransaction->update([
                'type' => 'transfer_out',
                'description' => $description ?? "โอนไปยัง {$toWallet->name}",
                'processed_by' => $processedBy,
            ]);

            // เพิ่มเข้ากระเป๋าปลายทาง
            $toTransaction = $toWallet->addFunds(
                $amount,
                'transfer_in',
                'PlatformWallet',
                $fromWallet->id,
                ['transfer_from' => $fromWallet->slug]
            );

            $toTransaction->update([
                'type' => 'transfer_in',
                'description' => $description ?? "รับโอนจาก {$fromWallet->name}",
                'processed_by' => $processedBy,
            ]);

            return [
                'from_transaction' => $fromTransaction,
                'to_transaction' => $toTransaction,
            ];
        });
    }
}
