<?php

namespace App\Services;

use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Services\Analytics\PlatformIncome;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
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
    public function withheldTaxBetween(CarbonInterface $from, CarbonInterface $to): float
    {
        return round((float) PlatformTransaction::query()
            ->withheldTax()
            ->income()
            ->completed()
            ->whereBetween('created_at', [$from, $to])
            ->sum('amount'), 2);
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
     * รายได้ รายจ่าย และคงเหลือของช่วงเวลา (นิยามเดียวกับหน้าภาพรวม ดู PlatformIncome)
     *
     * income = เฉพาะส่วนที่เป็นของแพลตฟอร์ม · เงินที่ถือแทนผู้ขาย VAT กองทุนสายงาน และภาษีรอนำส่งไม่นับ
     */
    public function statsBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        $totals = app(PlatformIncome::class)->between($from, $to);

        return [
            'income' => $totals['revenue'],
            'expense' => $totals['cost'],
            'net' => $totals['net'],
            'total' => $totals['revenue'],  // Alias สำหรับ income (รายได้รวม)
            'by_revenue' => $totals['by_revenue'],
            'by_cost' => $totals['by_cost'],
            'withheld_tax' => $this->withheldTaxBetween($from, $to),
            'transaction_count' => PlatformTransaction::whereBetween('created_at', [$from, $to])->count(),
        ];
    }

    /**
     * ดึงสถิติรายวัน
     */
    public function getDailyStats(CarbonInterface $date): array
    {
        return $this->statsBetween($date->copy()->startOfDay(), $date->copy()->endOfDay());
    }

    /**
     * ดึงสถิติรายเดือน
     */
    public function getMonthlyStats(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();

        return $this->statsBetween($start, $start->copy()->endOfMonth());
    }

    /**
     * ดึงสถิติรายปี
     */
    public function getYearlyStats(int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfYear();

        return $this->statsBetween($start, $start->copy()->endOfYear());
    }

    /**
     * ตารางรายงาน: รายเดือนของทั้งปี หรือรายวันของเดือนที่เลือก · ช่วงที่ยังมาไม่ถึงไม่แสดง
     *
     * @return array<int, array{date: CarbonImmutable, income: float, expense: float, net: float, transaction_count: int}>
     */
    public function breakdown(int $year, ?int $month = null): array
    {
        $from = CarbonImmutable::create($year, $month ?? 1, 1)->startOfDay();
        $to = $month ? $from->endOfMonth() : $from->endOfYear();
        $format = $month ? 'Y-m-d' : 'Y-m';
        $sql = fn (string $column) => "DATE_FORMAT({$column}, '".($month ? '%Y-%m-%d' : '%Y-%m')."')";

        $totals = app(PlatformIncome::class)->between($from, $to, $sql)['buckets'];
        $counts = PlatformTransaction::whereBetween('created_at', [$from, $to])->toBase()
            ->selectRaw($sql('created_at').' as bucket, COUNT(*) as c')->groupBy('bucket')->pluck('c', 'bucket');

        $rows = [];
        for ($at = $from; $at->lte($to) && $at->lte(now()); $at = $month ? $at->addDay() : $at->addMonth()) {
            $key = $at->format($format);
            $rows[] = [
                'date' => $at,
                'income' => $totals[$key]['revenue'] ?? 0.0,
                'expense' => $totals[$key]['cost'] ?? 0.0,
                'net' => $totals[$key]['net'] ?? 0.0,
                'transaction_count' => (int) ($counts[$key] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * ดึงสถิติสำหรับ Dashboard
     */
    public function getDashboardStats(): array
    {
        $since = fn (Carbon $from) => array_intersect_key($this->statsBetween($from, now()), ['income' => 0, 'expense' => 0]);

        return [
            'today' => $since(now()->startOfDay()),
            'this_month' => $since(now()->startOfMonth()),
            'this_year' => $since(now()->startOfYear()),
            'all_time' => $since(Carbon::create(2000)),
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
