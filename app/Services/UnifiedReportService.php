<?php

namespace App\Services;

use App\Models\AiBotProfile;
use App\Models\CryptoTransaction;
use App\Models\HotelBooking;
use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\Rank;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Analytics\SalesBySource;
use App\Support\Analytics\Period;
use App\Support\BoardVisibility;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * UnifiedReportService - บริการดึงข้อมูลรายงานรวมจากทุกระบบ
 *
 * รวมข้อมูลจากหลายระบบมาแสดงผลในรายงานเดียว:
 * - MLM/Affiliate
 * - E-commerce
 * - Wallet/Finance
 * - AI Bot
 * - Hotel
 * - POS
 * - Crypto/TPIX
 * - และระบบอื่นๆ
 */
class UnifiedReportService
{
    /**
     * ระยะเวลา cache (นาที)
     */
    protected int $cacheMinutes = 5;

    /**
     * ดึงข้อมูลสรุปภาพรวมทั้งหมด (Executive Summary)
     *
     * @param  Period|string  $period  ช่วงเวลา (วัตถุ Period หรือคีย์ เช่น 30d, this_month)
     */
    public function getExecutiveSummary(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return Cache::remember('unified_report.executive_summary.v2.'.$dates['period']->cacheKey(), $this->cacheMinutes * 60, function () use ($dates) {
            return [
                'period' => [
                    'start' => $dates['start']->toDateString(),
                    'end' => $dates['end']->toDateString(),
                ],
                'users' => $this->getUserStats($dates),
                'revenue' => $this->getRevenueStats($dates),
                'mlm' => $this->getMlmStats($dates),
                'ecommerce' => $this->getEcommerceStats($dates),
                'wallet' => $this->getWalletStats($dates),
                'ai_bot' => $this->getAiBotStats($dates),
                'hotel' => $this->getHotelStats($dates),
                'pos' => $this->getPosStats($dates),
                'crypto' => $this->getCryptoStats($dates),
                'generated_at' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * ดึงข้อมูลแนวโน้ม (Trends) สำหรับกราฟ
     *
     * จุดบนกราฟเป็นรายชั่วโมง วัน หรือเดือนตามความยาวของช่วง (Period::$unit) และครบทุกจุดแม้ไม่มียอด
     */
    public function getTrends(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return Cache::remember('unified_report.trends.v2.'.$dates['period']->cacheKey(), $this->cacheMinutes * 60, function () use ($dates) {
            $sales = app(SalesBySource::class)->totals($dates['period'])['buckets'];

            return [
                'users' => $this->series($dates['period'], User::query()->toBase(), 'COUNT(*)', 'count'),
                'revenue' => $this->points($dates['period'], array_map(fn ($b) => $b['net'], $sales), 'total'),
                'orders' => $this->points($dates['period'], array_map(fn ($b) => $b['orders'], $sales), 'count'),
                'commissions' => $this->series($dates['period'], $this->liveCommissions($dates)->toBase(), 'SUM(commission_amount)', 'total'),
            ];
        });
    }

    /** ผลรวมต่อจุดบนกราฟจากคิวรีเดียว */
    private function series(Period $period, \Illuminate\Database\Query\Builder $query, string $aggregate, string $as): array
    {
        $values = $query->whereBetween('created_at', [$period->from, $period->to])
            ->selectRaw($period->bucketSql('created_at').' as bucket, '.$aggregate.' as value')
            ->groupBy('bucket')
            ->pluck('value', 'bucket')
            ->all();

        return $this->points($period, $values, $as);
    }

    /** @return array<int, array{date: string, label: string}> จุดครบทุกวัน (ไม่มียอด = 0) */
    private function points(Period $period, array $values, string $as): array
    {
        $out = [];
        foreach ($period->buckets() as $key => $label) {
            $out[] = ['date' => $label, 'key' => $key, $as => $values[$key] ?? 0];
        }

        return $out;
    }

    /**
     * ดึงข้อมูลรายงาน MLM/Affiliate
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getMlmReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return [
            'summary' => $this->getMlmStats($dates),
            'rank_distribution' => $this->getRankDistribution(),
            'top_earners' => $this->getTopEarners($dates, 10),
            'top_recruiters' => $this->getTopRecruiters($dates, 10),
            'commission_by_type' => $this->getCommissionByType($dates),
            'level_analysis' => $this->getLevelAnalysis(),
            'growth_rate' => $this->getMlmGrowthRate($dates),
        ];
    }

    /**
     * ดึงข้อมูลรายงาน E-commerce
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getEcommerceReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        $summary = $this->getEcommerceStats($dates);

        return [
            'summary' => $summary,
            'top_products' => $this->getTopProducts($dates, 10),
            'sales_by_category' => $this->getSalesByCategory($dates),
            'order_status_distribution' => $this->getOrderStatusDistribution($dates),
            'average_order_value' => $summary['average_order_value'],
            'customer_stats' => $this->getCustomerStats($dates),
        ];
    }

    /**
     * ดึงข้อมูลรายงานการเงิน (Wallet/Finance)
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getFinanceReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return [
            'summary' => $this->getWalletStats($dates),
            'transaction_types' => $this->getTransactionTypes($dates),
            'top_wallets' => $this->getTopWallets(10),
            'withdrawal_stats' => $this->getWithdrawalStats($dates),
            'deposit_stats' => $this->getDepositStats($dates),
            'daily_flow' => $this->getDailyFlow($dates),
        ];
    }

    /**
     * ดึงข้อมูลรายงาน AI Bot
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getAiBotReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return [
            'summary' => $this->getAiBotStats($dates),
            'popular_bots' => $this->getPopularBots($dates, 10),
            'usage_by_feature' => $this->getAiUsageByFeature($dates),
            'revenue_from_ai' => $this->getAiRevenue($dates),
        ];
    }

    /**
     * ดึงข้อมูลรายงานโรงแรม
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getHotelReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return [
            'summary' => $this->getHotelStats($dates),
            'occupancy_rate' => $this->getOccupancyRate($dates),
            'revenue_by_hotel' => $this->getRevenueByHotel($dates, 10),
            'booking_status' => $this->getBookingStatusDistribution($dates),
        ];
    }

    /**
     * ดึงข้อมูลรายงาน POS
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getPosReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return [
            'summary' => $this->getPosStats($dates),
            'sales_by_device' => $this->getSalesByDevice($dates),
            'peak_hours' => $this->getPeakHours($dates),
            'payment_methods' => $this->getPaymentMethodStats($dates),
        ];
    }

    /**
     * ดึงข้อมูลรายงาน Crypto/TPIX
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getCryptoReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return [
            'summary' => $this->getCryptoStats($dates),
            'transaction_types' => $this->getCryptoTransactionTypes($dates),
            'wallet_distribution' => $this->getCryptoWalletDistribution(),
        ];
    }

    /**
     * ดึงข้อมูลรายงาน HRM/บุคลากร
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getHrmReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return [
            'summary' => $this->getHrmStats($dates),
            'departments' => $this->getDepartmentStats($dates),
            'attendance' => $this->getAttendanceStats($dates),
            'payroll' => $this->getPayrollStats($dates),
        ];
    }

    /**
     * ดึงข้อมูลรายงานการเรียนรู้
     *
     * @param  Period|string  $period  ช่วงเวลา
     */
    public function getLearningReport(Period|string $period = Period::DEFAULT): array
    {
        $dates = $this->getDateRange($period);

        return [
            'summary' => $this->getLearningStats($dates),
            'courses' => $this->getCourseStats($dates),
            'enrollments' => $this->getEnrollmentStats($dates),
            'completion_rate' => $this->getCourseCompletionRate($dates),
        ];
    }

    /**
     * ดึงรายการระบบทั้งหมดที่สามารถสร้างรายงานได้
     */
    public function getAvailableSystems(): array
    {
        return [
            [
                'id' => 'executive',
                'name' => 'ภาพรวมผู้บริหาร',
                'name_en' => 'Executive Summary',
                'icon' => 'chart-bar',
                'description' => 'รายงานสรุปภาพรวมทั้งหมดของระบบ',
                'available' => true,
            ],
            [
                'id' => 'mlm',
                'name' => 'สายงาน/Affiliate',
                'name_en' => 'Network/Affiliate',
                'icon' => 'users',
                'description' => 'รายงานระบบเครือข่าย สมาชิก คอมมิชชั่น',
                'available' => true,
            ],
            [
                'id' => 'ecommerce',
                'name' => 'E-commerce',
                'name_en' => 'E-commerce',
                'icon' => 'shopping-cart',
                'description' => 'รายงานยอดขาย สินค้า คำสั่งซื้อ',
                'available' => true,
            ],
            [
                'id' => 'finance',
                'name' => 'การเงิน/กระเป๋าเงิน',
                'name_en' => 'Finance/Wallet',
                'icon' => 'wallet',
                'description' => 'รายงานการเงิน การถอน ยอดคงเหลือ',
                'available' => true,
            ],
            [
                'id' => 'ai_bot',
                'name' => 'AI Bot',
                'name_en' => 'AI Bot',
                'icon' => 'robot',
                'description' => 'รายงานการใช้งาน AI Bot',
                'available' => true,
            ],
            [
                'id' => 'hotel',
                'name' => 'โรงแรม',
                'name_en' => 'Hotel',
                'icon' => 'building',
                'description' => 'รายงานการจองห้องพัก รายได้โรงแรม',
                'available' => true,
            ],
            [
                'id' => 'pos',
                'name' => 'POS',
                'name_en' => 'Point of Sale',
                'icon' => 'cash-register',
                'description' => 'รายงานยอดขายหน้าร้าน',
                'available' => true,
            ],
            [
                'id' => 'crypto',
                'name' => 'Crypto/TPIX',
                'name_en' => 'Crypto/TPIX',
                'icon' => 'bitcoin',
                'description' => 'รายงาน Cryptocurrency และ TPIX Token',
                'available' => true,
            ],
            [
                'id' => 'hrm',
                'name' => 'บุคลากร',
                'name_en' => 'HRM',
                'icon' => 'user-tie',
                'description' => 'รายงานพนักงาน การลา เงินเดือน',
                'available' => true,
            ],
            [
                'id' => 'learning',
                'name' => 'การเรียนรู้',
                'name_en' => 'Learning',
                'icon' => 'graduation-cap',
                'description' => 'รายงานหลักสูตร การลงทะเบียน',
                'available' => true,
            ],
        ];
    }

    // =================================================================
    // PRIVATE METHODS - ดึงข้อมูลแต่ละส่วน
    // =================================================================

    /**
     * ช่วงวันที่ของรายงาน (นิยามเดียวกับทุกหน้าวิเคราะห์ ดู App\Support\Analytics\Period)
     *
     * @return array{start: \Carbon\CarbonImmutable, end: \Carbon\CarbonImmutable, period: Period}
     */
    protected function getDateRange(Period|string $period): array
    {
        $period = $period instanceof Period ? $period : Period::preset($period);

        return ['start' => $period->from, 'end' => $period->to, 'period' => $period];
    }

    /**
     * สถิติผู้ใช้
     */
    protected function getUserStats(array $dates): array
    {
        $query = User::query();

        // ตรวจสอบว่ามี column last_login_at หรือไม่
        $activeUsers = 0;
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'last_login_at')) {
            // ใช้ last_login_at ถ้ามี
            $activeUsers = User::where('last_login_at', '>=', $dates['start'])->count();
        } else {
            // ใช้ PageView แทน - นับ unique users ที่มีการเข้าชมในช่วงเวลาที่กำหนด
            if (class_exists(\App\Models\PageView::class)) {
                $activeUsers = \App\Models\PageView::whereBetween('viewed_at', [$dates['start'], $dates['end']])
                    ->whereNotNull('user_id')
                    ->distinct('user_id')
                    ->count('user_id');
            }
        }

        return [
            'total' => User::count(),
            'new' => User::whereBetween('created_at', [$dates['start'], $dates['end']])->count(),
            'active' => $activeUsers,
            'verified' => User::whereNotNull('email_verified_at')->count(),
        ];
    }

    /**
     * ยอดขายรวมทุกแหล่ง (เงินที่ลูกค้าจ่ายจริงหักที่คืน) — ไม่ใช่รายได้ของแพลตฟอร์ม ส่วนนั้นอยู่ที่ PlatformIncome
     */
    protected function getRevenueStats(array $dates): array
    {
        $sales = app(SalesBySource::class)->totals($dates['period']);

        return [
            'total' => $sales['net'],
            'ecommerce' => $sales['sources']['shop']['net'],
            'hotel' => $sales['sources']['hotel']['net'],
            'pos' => $sales['sources']['pos']['net'],
            'service' => $sales['sources']['service']['net'],
            'sources' => array_map(fn ($s) => $s['net'], $sales['sources']),
            'refunded' => $sales['refunded'],
            'orders' => $sales['orders'],
            'formatted_total' => number_format($sales['net'], 2),
        ];
    }

    /**
     * สถิติ MLM
     */
    protected function getMlmStats(array $dates): array
    {
        $totalAffiliates = 0;
        $newAffiliates = 0;
        $activeAffiliates = 0;

        if (class_exists(\App\Models\MlmMember::class)) {
            $totalAffiliates = MlmMember::count();
            $newAffiliates = MlmMember::whereBetween('created_at', [$dates['start'], $dates['end']])->count();
            $activeAffiliates = MlmMember::where('status', 'active')->count();
        }

        // คอมอยู่ในตาราง mlm_commissions (เดิมเช็กคลาส Commission ที่ไม่มีในระบบ → ยอดเป็น 0 ตลอด)
        // นับเฉพาะคอมที่ยังมีผล: รอตรวจ/อนุมัติแล้ว/จ่ายแล้ว (ไม่นับที่ปฏิเสธ ยกเลิก เรียกคืน หรือเงินกองกลาง)
        $base = $this->liveCommissions($dates);
        $totalCommissions = (float) (clone $base)->sum('commission_amount');
        $paidCommissions = (float) (clone $base)->where('status', 'paid')->sum('commission_amount');
        $pendingCommissions = (float) (clone $base)->whereIn('status', ['pending', 'approved'])->sum('commission_amount');

        return [
            'total_affiliates' => $totalAffiliates,
            'new_affiliates' => $newAffiliates,
            'active_affiliates' => $activeAffiliates,
            'total_commissions' => $totalCommissions,
            'paid_commissions' => $paidCommissions,
            'pending_commissions' => $pendingCommissions,
        ];
    }

    /**
     * สถิติร้านค้าออนไลน์ · ยอดขายและค่าเฉลี่ยคิดจากออเดอร์ที่จ่ายแล้ว หักเงินคืน ลงวันที่จ่าย
     */
    protected function getEcommerceStats(array $dates): array
    {
        $created = Order::whereBetween('created_at', [$dates['start'], $dates['end']]);
        $sales = app(SalesBySource::class)->totals($dates['period'])['sources']['shop'];

        return [
            'total_orders' => (clone $created)->count(),
            'paid_orders' => $sales['orders'],
            'completed_orders' => (clone $created)->where('status', 'completed')->count(),
            'total_revenue' => $sales['net'],
            'refunded' => $sales['refunded'],
            'average_order_value' => $sales['orders'] > 0 ? round($sales['net'] / $sales['orders'], 2) : 0,
            'total_products' => Product::where('is_active', true)->count(),
        ];
    }

    /**
     * สถิติกระเป๋าเงิน · ฝาก = เงินจริงที่เติมเข้ามา, ถอน = คำขอถอนที่โอนให้แล้ว
     *
     * ห้ามรวมจาก wallet_transactions.type เพราะ deposit มีทั้งเงินเข้าร้าน แคชแบ็ก และค่ารอบไรเดอร์
     * ส่วน withdrawal มีทุกครั้งที่จ่ายค่าของด้วยกระเป๋า
     */
    protected function getWalletStats(array $dates): array
    {
        $deposits = $this->getDepositStats($dates);
        $withdrawals = $this->getWithdrawalStats($dates);

        return [
            'total_balance' => (float) Wallet::sum('balance'),
            'total_deposits' => $deposits['total_amount'],
            'total_withdrawals' => $withdrawals['total_amount'],
            'total_transactions' => WalletTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])->count(),
            'net_flow' => round($deposits['total_amount'] - $withdrawals['total_amount'], 2),
        ];
    }

    /**
     * สถิติ AI Bot
     */
    protected function getAiBotStats(array $dates): array
    {
        $totalBots = 0;
        $activeBots = 0;
        $totalMessages = 0;

        if (class_exists(\App\Models\AiBotProfile::class)) {
            $totalBots = AiBotProfile::count();
            $activeBots = AiBotProfile::where('is_active', true)->count();
        }

        return [
            'total_bots' => $totalBots,
            'active_bots' => $activeBots,
            'total_messages' => $totalMessages,
        ];
    }

    /**
     * สถิติโรงแรม
     */
    protected function getHotelStats(array $dates): array
    {
        $totalBookings = 0;
        $completedBookings = 0;
        $totalRevenue = 0;

        if (class_exists(\App\Models\HotelBooking::class)) {
            $totalBookings = HotelBooking::whereBetween('created_at', [$dates['start'], $dates['end']])->count();
            $completedBookings = HotelBooking::whereBetween('created_at', [$dates['start'], $dates['end']])
                ->where('status', 'completed')
                ->count();
            $totalRevenue = HotelBooking::whereBetween('created_at', [$dates['start'], $dates['end']])
                ->where('status', 'completed')
                ->sum('total_amount') ?? 0;
        }

        return [
            'total_bookings' => $totalBookings,
            'completed_bookings' => $completedBookings,
            'total_revenue' => $totalRevenue,
        ];
    }

    /**
     * สถิติ POS
     */
    protected function getPosStats(array $dates): array
    {
        $totalTransactions = 0;
        $totalRevenue = 0;
        $averageTransaction = 0;

        if (class_exists(\App\Models\PosTransaction::class)) {
            // นับเฉพาะบิลที่สำเร็จ — ไม่นับบิลที่คืนเงิน/ยกเลิก (ฐานเดียวกับ $totalRevenue)
            $totalTransactions = PosTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])
                ->where('status', 'completed')
                ->count();
            $totalRevenue = PosTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])
                ->where('status', 'completed')
                ->sum('total_amount') ?? 0;
            $averageTransaction = $totalTransactions > 0 ? $totalRevenue / $totalTransactions : 0;
        }

        return [
            'total_transactions' => $totalTransactions,
            'total_revenue' => $totalRevenue,
            'average_transaction' => round($averageTransaction, 2),
        ];
    }

    /**
     * สถิติ Crypto
     */
    protected function getCryptoStats(array $dates): array
    {
        $totalTransactions = 0;
        $totalVolume = 0;

        if (class_exists(\App\Models\CryptoTransaction::class)) {
            $totalTransactions = CryptoTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])->count();
            $totalVolume = CryptoTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])
                ->sum('amount') ?? 0;
        }

        return [
            'total_transactions' => $totalTransactions,
            'total_volume' => $totalVolume,
        ];
    }

    /**
     * คอมที่ยังมีผลในช่วงวันที่ (รอตรวจ/อนุมัติแล้ว/จ่ายแล้ว)
     */
    protected function liveCommissions(array $dates)
    {
        return MlmCommission::query()
            ->whereBetween('created_at', [$dates['start'], $dates['end']])
            ->whereIn('status', ['pending', 'approved', 'paid']);
    }

    /**
     * การกระจายตัวของ Rank
     */
    protected function getRankDistribution(): array
    {
        if (! class_exists(\App\Models\Rank::class)) {
            return [];
        }

        return DB::table('users')
            ->join('ranks', 'users.current_rank_id', '=', 'ranks.id')
            ->select('ranks.name', DB::raw('COUNT(*) as count'))
            ->groupBy('ranks.id', 'ranks.name')
            ->orderBy('count', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Top Earners (ผู้มีรายได้สูงสุด)
     */
    protected function getTopEarners(array $dates, int $limit = 10): array
    {
        return BoardVisibility::exclude($this->liveCommissions($dates))
            ->where('status', 'paid')
            ->whereNotNull('user_id')
            ->select('user_id', DB::raw('SUM(commission_amount) as total_earned'))
            ->groupBy('user_id')
            ->orderByDesc('total_earned')
            ->limit($limit)
            ->with('user:id,name,email')
            ->get()
            ->toArray();
    }

    /**
     * Top Recruiters (ผู้แนะนำสมาชิกสูงสุด)
     */
    protected function getTopRecruiters(array $dates, int $limit = 10): array
    {
        return BoardVisibility::exclude(DB::table('mlm_members as recruits'), 'sponsors.user_id')
            ->join('mlm_members as sponsors', 'recruits.unilevel_sponsor_id', '=', 'sponsors.id')
            ->join('users', 'sponsors.user_id', '=', 'users.id')
            ->whereNull('recruits.deleted_at')
            ->whereBetween('recruits.created_at', [$dates['start'], $dates['end']])
            ->select('users.id', 'users.name', 'users.email', DB::raw('COUNT(*) as referrals_count'))
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('referrals_count')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * Commission แยกตามประเภท
     */
    protected function getCommissionByType(array $dates): array
    {
        return $this->liveCommissions($dates)
            ->select('type', DB::raw('SUM(commission_amount) as total'), DB::raw('COUNT(*) as count'))
            ->groupBy('type')
            ->get()
            ->toArray();
    }

    /**
     * วิเคราะห์ระดับ MLM
     */
    protected function getLevelAnalysis(): array
    {
        return DB::table('mlm_members')
            ->whereNull('deleted_at')
            ->select('unilevel_level as level', DB::raw('COUNT(*) as count'))
            ->groupBy('unilevel_level')
            ->orderBy('unilevel_level')
            ->get()
            ->toArray();
    }

    /**
     * อัตราการเติบโต MLM
     */
    protected function getMlmGrowthRate(array $dates): array
    {
        if (! class_exists(\App\Models\MlmMember::class)) {
            return ['growth_rate' => 0, 'previous_period' => 0, 'current_period' => 0];
        }

        $previousCount = MlmMember::whereBetween('created_at', [$dates['period']->previousFrom, $dates['period']->previousTo])->count();
        $currentCount = MlmMember::whereBetween('created_at', [$dates['start'], $dates['end']])->count();

        $growthRate = $previousCount > 0 ? (($currentCount - $previousCount) / $previousCount) * 100 : 0;

        return [
            'growth_rate' => round($growthRate, 2),
            'previous_period' => $previousCount,
            'current_period' => $currentCount,
        ];
    }

    /** รายการสินค้าในออเดอร์ที่จ่ายแล้ว ลงวันที่จ่าย (นิยามเดียวกับยอดขาย) */
    private function soldItems(array $dates)
    {
        return DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where(fn ($q) => $q->whereBetween('orders.paid_at', [$dates['start'], $dates['end']])
                ->orWhere(fn ($old) => $old->whereNull('orders.paid_at')->whereBetween('orders.created_at', [$dates['start'], $dates['end']])));
    }

    /**
     * สินค้าขายดี (หักชิ้นและเงินที่คืนแล้ว)
     */
    protected function getTopProducts(array $dates, int $limit = 10): array
    {
        return $this->soldItems($dates)
            ->select(
                'products.id',
                'products.name',
                DB::raw('SUM(order_items.quantity - order_items.refunded_quantity) as total_sold'),
                DB::raw('SUM(order_items.unit_price * order_items.quantity - order_items.refunded_amount) as total_revenue')
            )
            ->groupBy('products.id', 'products.name')
            ->having('total_sold', '>', 0)
            ->orderByDesc('total_sold')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    /**
     * ยอดขายตามหมวดหมู่
     */
    protected function getSalesByCategory(array $dates): array
    {
        return $this->soldItems($dates)
            ->join('product_categories', 'products.category_id', '=', 'product_categories.id')
            ->select(
                'product_categories.name',
                DB::raw('SUM(order_items.unit_price * order_items.quantity - order_items.refunded_amount) as total_revenue')
            )
            ->groupBy('product_categories.id', 'product_categories.name')
            ->orderByDesc('total_revenue')
            ->get()
            ->toArray();
    }

    /**
     * สถานะคำสั่งซื้อ
     */
    protected function getOrderStatusDistribution(array $dates): array
    {
        if (! class_exists(\App\Models\Order::class)) {
            return [];
        }

        return Order::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->get()
            ->toArray();
    }

    /**
     * สถิติลูกค้าที่จ่ายเงินแล้ว · ลูกค้าใหม่ = ไม่เคยมีออเดอร์ที่จ่ายก่อนช่วงนี้
     */
    protected function getCustomerStats(array $dates): array
    {
        $buyers = app(SalesBySource::class)->rows('shop', $dates['start'], $dates['end'])->addSelect('user_id');
        $total = DB::query()->fromSub($buyers, 's')->whereColumn('gross', '>', 'refunded')->distinct()->count('user_id');
        $returning = DB::query()->fromSub($buyers, 's')->whereColumn('gross', '>', 'refunded')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('orders as past')->whereColumn('past.user_id', 's.user_id')
                ->where('past.payment_status', 'paid')->whereRaw('COALESCE(past.paid_at, past.created_at) < ?', [$dates['start']]))
            ->distinct()->count('user_id');

        return [
            'new_customers' => $total - $returning,
            'returning_customers' => $returning,
            'repeat_rate' => $total > 0 ? round($returning / $total * 100, 2) : 0,
        ];
    }

    /**
     * ประเภท Transaction
     */
    protected function getTransactionTypes(array $dates): array
    {
        if (! class_exists(\App\Models\WalletTransaction::class)) {
            return [];
        }

        return WalletTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->select('type', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
            ->groupBy('type')
            ->get()
            ->toArray();
    }

    /**
     * กระเป๋าเงินยอดสูงสุด
     */
    protected function getTopWallets(int $limit = 10): array
    {
        if (! class_exists(\App\Models\Wallet::class)) {
            return [];
        }

        return BoardVisibility::exclude(Wallet::with('user:id,name,email'))
            ->orderByDesc('balance')
            ->limit($limit)
            ->get(['id', 'user_id', 'balance'])
            ->toArray();
    }

    /** เงินที่เติมเข้ากระเป๋าสำเร็จ */
    private function topUps(array $dates)
    {
        return PaymentTransaction::query()->where('type', 'wallet_topup')->where('status', 'completed')
            ->whereBetween('paid_at', [$dates['start'], $dates['end']])->toBase();
    }

    /** คำขอถอนที่โอนให้สมาชิกแล้ว (ที่ถูกปฏิเสธหรือยังรอไม่นับ) */
    private function paidWithdrawals(array $dates)
    {
        return WithdrawalRequest::query()->where('status', 'completed')
            ->whereBetween('transfer_completed_at', [$dates['start'], $dates['end']])->toBase();
    }

    private function sumCountAverage($query): array
    {
        $stats = $query->selectRaw('COALESCE(SUM(amount), 0) as total, COUNT(*) as count, COALESCE(AVG(amount), 0) as average')->first();

        return ['total_amount' => round((float) $stats->total, 2), 'count' => (int) $stats->count, 'average' => round((float) $stats->average, 2)];
    }

    /**
     * สถิติการถอน
     */
    protected function getWithdrawalStats(array $dates): array
    {
        return $this->sumCountAverage($this->paidWithdrawals($dates));
    }

    /**
     * สถิติการฝาก
     */
    protected function getDepositStats(array $dates): array
    {
        return $this->sumCountAverage($this->topUps($dates));
    }

    /**
     * เงินเข้าออกจริงต่อจุดบนกราฟ
     */
    protected function getDailyFlow(array $dates): array
    {
        $period = $dates['period'];
        $sum = fn ($query, string $column) => $query->selectRaw($period->bucketSql($column).' as bucket, SUM(amount) as value')->groupBy('bucket')->pluck('value', 'bucket');
        $in = $sum($this->topUps($dates), 'paid_at');
        $out = $sum($this->paidWithdrawals($dates), 'transfer_completed_at');

        $rows = [];
        foreach ($period->buckets() as $key => $label) {
            $rows[] = ['date' => $label, 'deposits' => (float) ($in[$key] ?? 0), 'withdrawals' => (float) ($out[$key] ?? 0)];
        }

        return $rows;
    }

    /**
     * Bot ยอดนิยม
     */
    protected function getPopularBots(array $dates, int $limit = 10): array
    {
        if (! class_exists(\App\Models\AiBotProfile::class)) {
            return [];
        }

        return AiBotProfile::withCount('messages')
            ->orderByDesc('messages_count')
            ->limit($limit)
            ->get(['id', 'name', 'messages_count'])
            ->toArray();
    }

    /**
     * การใช้งาน AI ตาม Feature
     */
    protected function getAiUsageByFeature(array $dates): array
    {
        return DB::table('ai_core_usage_logs')
            ->whereBetween('created_at', [$dates['start'], $dates['end']])
            ->select('feature_id', DB::raw('COUNT(*) as usage_count'))
            ->groupBy('feature_id')
            ->get()
            ->toArray();
    }

    /**
     * รายได้จาก AI
     */
    protected function getAiRevenue(array $dates): array
    {
        return [
            'total' => 0,
            'subscriptions' => 0,
            'pay_per_use' => 0,
        ];
    }

    /**
     * อัตราการเข้าพัก
     */
    protected function getOccupancyRate(array $dates): float
    {
        return 0;
    }

    /**
     * รายได้ตามโรงแรม
     */
    protected function getRevenueByHotel(array $dates, int $limit = 10): array
    {
        if (! class_exists(\App\Models\HotelBooking::class)) {
            return [];
        }

        return HotelBooking::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->where('status', 'completed')
            ->select('hotel_id', DB::raw('SUM(total_amount) as total_revenue'))
            ->groupBy('hotel_id')
            ->with('hotel:id,name')
            ->orderByDesc('total_revenue')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    /**
     * สถานะการจอง
     */
    protected function getBookingStatusDistribution(array $dates): array
    {
        if (! class_exists(\App\Models\HotelBooking::class)) {
            return [];
        }

        return HotelBooking::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->get()
            ->toArray();
    }

    /**
     * ยอดขายตามอุปกรณ์ POS
     */
    protected function getSalesByDevice(array $dates): array
    {
        if (! class_exists(\App\Models\PosTransaction::class)) {
            return [];
        }

        return PosTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->where('status', 'completed')
            ->select('pos_device_id as device_id', DB::raw('SUM(total_amount) as total'))
            ->groupBy('pos_device_id')
            ->get()
            ->toArray();
    }

    /**
     * ชั่วโมงที่ขายดี
     */
    protected function getPeakHours(array $dates): array
    {
        if (! class_exists(\App\Models\PosTransaction::class)) {
            return [];
        }

        return PosTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->where('status', 'completed')
            ->selectRaw('HOUR(created_at) as hour, COUNT(*) as transactions, SUM(total_amount) as revenue')
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->toArray();
    }

    /**
     * วิธีชำระเงิน
     */
    protected function getPaymentMethodStats(array $dates): array
    {
        if (! class_exists(\App\Models\PosTransaction::class)) {
            return [];
        }

        return PosTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->where('status', 'completed')
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(total_amount) as total'))
            ->groupBy('payment_method')
            ->get()
            ->toArray();
    }

    /**
     * ประเภท Transaction Crypto
     */
    protected function getCryptoTransactionTypes(array $dates): array
    {
        if (! class_exists(\App\Models\CryptoTransaction::class)) {
            return [];
        }

        return CryptoTransaction::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->select('type', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total'))
            ->groupBy('type')
            ->get()
            ->toArray();
    }

    /**
     * การกระจายกระเป๋า Crypto
     */
    protected function getCryptoWalletDistribution(): array
    {
        return [];
    }

    // =================================================================
    // HRM (บุคลากร) METHODS
    // =================================================================

    /**
     * สถิติ HRM ภาพรวม
     */
    protected function getHrmStats(array $dates): array
    {
        $totalEmployees = 0;
        $newEmployees = 0;
        $leftEmployees = 0;

        if (class_exists(\App\Models\Employee::class)) {
            $totalEmployees = \App\Models\Employee::where('employment_status', 'active')->count();
            $newEmployees = \App\Models\Employee::whereBetween('created_at', [$dates['start'], $dates['end']])->count();
            $leftEmployees = \App\Models\Employee::whereBetween('termination_date', [$dates['start'], $dates['end']])->count();
        }

        return [
            'total_employees' => $totalEmployees,
            'new_employees' => $newEmployees,
            'left_employees' => $leftEmployees,
            'net_change' => $newEmployees - $leftEmployees,
        ];
    }

    /**
     * สถิติตามแผนก
     */
    protected function getDepartmentStats(array $dates): array
    {
        if (! class_exists(\App\Models\Employee::class)) {
            return [];
        }

        return DB::table('employees')
            ->join('departments', 'employees.department_id', '=', 'departments.id')
            ->where('employees.employment_status', 'active')
            ->select('departments.name', DB::raw('COUNT(*) as count'))
            ->groupBy('departments.id', 'departments.name')
            ->get()
            ->toArray();
    }

    /**
     * สถิติการเข้างาน
     */
    protected function getAttendanceStats(array $dates): array
    {
        $present = 0;
        $absent = 0;
        $late = 0;
        $leave = 0;

        if (class_exists(\App\Models\Attendance::class)) {
            $present = \App\Models\Attendance::whereBetween('date', [$dates['start'], $dates['end']])
                ->where('status', 'present')->count();
            $absent = \App\Models\Attendance::whereBetween('date', [$dates['start'], $dates['end']])
                ->where('status', 'absent')->count();
            $late = \App\Models\Attendance::whereBetween('date', [$dates['start'], $dates['end']])
                ->where('is_late', true)->count();
            $leave = \App\Models\Attendance::whereBetween('date', [$dates['start'], $dates['end']])
                ->where('status', 'leave')->count();
        }

        return [
            'present' => $present,
            'absent' => $absent,
            'late' => $late,
            'leave' => $leave,
            'attendance_rate' => ($present + $absent + $leave) > 0
                ? round(($present / ($present + $absent + $leave)) * 100, 2)
                : 0,
        ];
    }

    /**
     * สถิติเงินเดือน
     */
    protected function getPayrollStats(array $dates): array
    {
        $totalPayroll = 0;
        $employeeCount = 0;

        if (class_exists(\App\Models\Payroll::class)) {
            $stats = \App\Models\Payroll::whereBetween('pay_date', [$dates['start'], $dates['end']])
                ->selectRaw('SUM(net_salary) as total, COUNT(DISTINCT employee_id) as employees')
                ->first();

            $totalPayroll = $stats->total ?? 0;
            $employeeCount = $stats->employees ?? 0;
        }

        return [
            'total_payroll' => $totalPayroll,
            'employee_count' => $employeeCount,
            'average_salary' => $employeeCount > 0 ? round($totalPayroll / $employeeCount, 2) : 0,
        ];
    }

    // =================================================================
    // LEARNING (การเรียนรู้) METHODS
    // =================================================================

    /**
     * สถิติการเรียนรู้ภาพรวม
     */
    protected function getLearningStats(array $dates): array
    {
        $totalCourses = 0;
        $totalEnrollments = 0;
        $completions = 0;

        if (class_exists(\App\Models\Course::class)) {
            $totalCourses = \App\Models\Course::where('status', 'published')->count();
        }

        if (class_exists(\App\Models\Enrollment::class)) {
            $totalEnrollments = \App\Models\Enrollment::whereBetween('created_at', [$dates['start'], $dates['end']])->count();
            $completions = \App\Models\Enrollment::whereBetween('completed_at', [$dates['start'], $dates['end']])->count();
        }

        return [
            'total_courses' => $totalCourses,
            'total_enrollments' => $totalEnrollments,
            'completions' => $completions,
            'completion_rate' => $totalEnrollments > 0 ? round(($completions / $totalEnrollments) * 100, 2) : 0,
        ];
    }

    /**
     * สถิติหลักสูตร
     */
    protected function getCourseStats(array $dates): array
    {
        if (! class_exists(\App\Models\Course::class)) {
            return [];
        }

        return \App\Models\Course::where('status', 'published')
            ->withCount(['enrollments' => function ($query) use ($dates) {
                $query->whereBetween('created_at', [$dates['start'], $dates['end']]);
            }])
            ->orderByDesc('enrollments_count')
            ->limit(10)
            ->get(['id', 'title', 'enrollments_count'])
            ->toArray();
    }

    /**
     * สถิติการลงทะเบียน
     */
    protected function getEnrollmentStats(array $dates): array
    {
        if (! class_exists(\App\Models\Enrollment::class)) {
            return [];
        }

        return \App\Models\Enrollment::whereBetween('created_at', [$dates['start'], $dates['end']])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->toArray();
    }

    /**
     * อัตราการสำเร็จหลักสูตร
     */
    protected function getCourseCompletionRate(array $dates): array
    {
        if (! class_exists(\App\Models\Course::class)) {
            return [];
        }

        return DB::table('enrollments')
            ->join('courses', 'enrollments.course_id', '=', 'courses.id')
            ->whereBetween('enrollments.created_at', [$dates['start'], $dates['end']])
            ->select(
                'courses.title',
                DB::raw('COUNT(*) as total_enrollments'),
                DB::raw('SUM(CASE WHEN enrollments.completed_at IS NOT NULL THEN 1 ELSE 0 END) as completions')
            )
            ->groupBy('courses.id', 'courses.title')
            ->get()
            ->map(function ($item) {
                $item->completion_rate = $item->total_enrollments > 0
                    ? round(($item->completions / $item->total_enrollments) * 100, 2)
                    : 0;

                return $item;
            })
            ->toArray();
    }
}
