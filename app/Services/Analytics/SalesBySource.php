<?php

namespace App\Services\Analytics;

use App\Http\Controllers\Api\Admin\Fortune\FortuneBillsController;
use App\Models\BrandErrand;
use App\Models\EscrowPayment;
use App\Models\WalletHold;
use App\Services\Escrow\EscrowService;
use App\Services\ServiceBookingService;
use App\Support\Analytics\Period;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ยอดขายทั้งแพลตฟอร์มแยกตามแหล่ง — นิยามเดียวที่ทุกหน้าวิเคราะห์ต้องใช้
 *
 * ยอดขาย = เงินที่ลูกค้าจ่ายสำเร็จ (รวมค่าส่ง) ลบเงินที่คืน ลงวันที่ตามเวลาที่จ่าย
 *  - ยังไม่จ่าย หรือจ่ายไม่สำเร็จ = ไม่นับ · คืนเต็มจำนวน = ยอดเป็นศูนย์และไม่นับเป็นออเดอร์
 *  - คืนเงินหักจากวันที่ขาย (ไม่ใช่วันที่คืน) วันเก่าจึงลดลงได้เมื่อมีการคืนเงินทีหลัง
 *  - ยอดขายไม่ใช่รายได้ของแพลตฟอร์ม ส่วนที่แพลตฟอร์มได้อยู่ที่ PlatformIncome
 *
 * เพิ่มแหล่งใหม่: ใส่ใน SOURCES แล้วเพิ่ม query ใน rows() ที่คืน 4 คอลัมน์ at, gross, refunded, buyer
 */
class SalesBySource
{
    /** @var array<string, array{label: string, icon: string, route: string}> */
    public const SOURCES = [
        'shop' => ['label' => 'ร้านค้าออนไลน์', 'icon' => 'fa-bag-shopping', 'route' => 'admin.ecommerce.reports'],
        'fresh' => ['label' => 'ตลาดไทยพร้อม', 'icon' => 'fa-carrot', 'route' => 'admin.fresh-market.dashboard'],
        'pos' => ['label' => 'ขายหน้าร้าน (POS)', 'icon' => 'fa-cash-register', 'route' => 'admin.unified-reports.pos'],
        'fortune' => ['label' => 'ดูดวง', 'icon' => 'fa-moon', 'route' => 'admin.fortune.bills.index'],
        'errand' => ['label' => 'ฝากซื้อ', 'icon' => 'fa-basket-shopping', 'route' => 'admin.rider-jobs.statistics'],
        'service' => ['label' => 'เรียกบริการช่าง', 'icon' => 'fa-screwdriver-wrench', 'route' => 'admin.service-bookings.analytics'],
        'hotel' => ['label' => 'โรงแรม', 'icon' => 'fa-hotel', 'route' => 'admin.hotels.bookings.analytics'],
        'package' => ['label' => 'แพ็กเกจร้านค้า', 'icon' => 'fa-box-open', 'route' => 'admin.platform-revenue.index'],
    ];

    /** รายการในสมุดเงินแพลตฟอร์มที่เป็นการขายแพ็กเกจให้ร้าน */
    public const PACKAGE_SUB_TYPES = ['vendor_subscription', 'fresh_market_subscription', 'sms_gateway_subscription'];

    /** @var array<int, string> แหล่งที่อ่านไม่สำเร็จในรอบนี้ — หน้าต้องบอกว่ายอดไม่ครบ ห้ามแสดงเป็นศูนย์เงียบ ๆ */
    private array $failed = [];

    /**
     * ยอดของช่วงเวลา แยกตามแหล่งและตามจุดบนกราฟ
     *
     * @return array{net: float, gross: float, refunded: float, orders: int, sources: array<string, array{net: float, gross: float, refunded: float, orders: int}>, buckets: array<string, array{net: float, orders: int}>, failed: array<int, string>}
     */
    public function totals(Period $period, bool $previous = false): array
    {
        $this->failed = [];
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];
        $zero = ['net' => 0.0, 'gross' => 0.0, 'refunded' => 0.0, 'orders' => 0];
        $out = $zero + ['sources' => [], 'buckets' => array_map(fn () => ['net' => 0.0, 'orders' => 0], $period->buckets($previous))];

        foreach (array_keys(self::SOURCES) as $source) {
            $sum = $zero;
            foreach ($this->read($source, fn () => $this->sums($source, $period, $from, $to)) as $row) {
                $net = (float) $row->gross - (float) $row->refunded;
                $sum['net'] += $net;
                $sum['gross'] += (float) $row->gross;
                $sum['refunded'] += (float) $row->refunded;
                $sum['orders'] += (int) $row->orders;
                if (isset($out['buckets'][$row->bucket])) {
                    $out['buckets'][$row->bucket]['net'] += $net;
                    $out['buckets'][$row->bucket]['orders'] += (int) $row->orders;
                }
            }
            $out['sources'][$source] = array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $sum);
            foreach ($zero as $key => $start) {
                $out[$key] += $sum[$key];
            }
        }

        foreach (['net', 'gross', 'refunded'] as $key) {
            $out[$key] = round($out[$key], 2);
        }
        $out['failed'] = $this->failed;

        return $out;
    }

    /**
     * ยอดของแหล่งเดียว ใช้กับหน้าสถิติเฉพาะเรื่อง (นิยามและตัวเลขตรงกับหน้าภาพรวม) · อ่านไม่ได้ = null
     *
     * @return array{net: float, gross: float, refunded: float, orders: int, buckets: array<string, array{net: float, orders: int}>}|null
     */
    public function source(string $source, Period $period, bool $previous = false): ?array
    {
        $this->failed = [];
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];
        $out = ['net' => 0.0, 'gross' => 0.0, 'refunded' => 0.0, 'orders' => 0, 'buckets' => array_map(fn () => ['net' => 0.0, 'orders' => 0], $period->buckets($previous))];
        foreach ($this->read($source, fn () => $this->sums($source, $period, $from, $to)) as $row) {
            $net = (float) $row->gross - (float) $row->refunded;
            $out['net'] = round($out['net'] + $net, 2);
            $out['gross'] = round($out['gross'] + (float) $row->gross, 2);
            $out['refunded'] = round($out['refunded'] + (float) $row->refunded, 2);
            $out['orders'] += (int) $row->orders;
            if (isset($out['buckets'][$row->bucket])) {
                $out['buckets'][$row->bucket] = ['net' => round($net, 2), 'orders' => (int) $row->orders];
            }
        }

        return $this->failed === [] ? $out : null;
    }

    private function sums(string $source, Period $period, CarbonInterface $from, CarbonInterface $to): iterable
    {
        return DB::query()->fromSub($this->rows($source, $from, $to), 's')
            ->selectRaw($period->bucketSql('at').' as bucket, SUM(gross) as gross, SUM(refunded) as refunded, SUM(CASE WHEN gross > refunded THEN 1 ELSE 0 END) as orders')
            ->groupBy('bucket')
            ->get();
    }

    /**
     * จำนวนลูกค้าไม่ซ้ำข้ามทุกแหล่ง (คนเดียวซื้อทั้งร้านค้าและตลาด = 1 คน)
     *
     * บิลหน้าร้าน (POS) ไม่รู้ว่าใครซื้อ จึงไม่อยู่ในตัวเลขนี้
     */
    public function buyers(CarbonInterface $from, CarbonInterface $to): ?int
    {
        $union = null;
        foreach (['shop', 'fresh', 'fortune', 'errand', 'service', 'hotel'] as $source) {
            $part = DB::query()->fromSub($this->rows($source, $from, $to), 's')->select('buyer')->whereNotNull('buyer')->whereColumn('gross', '>', 'refunded');
            $union = $union ? $union->union($part) : $part;
        }

        try {
            return (int) DB::query()->fromSub($union, 'b')->count();
        } catch (\Throwable $e) {
            Log::warning('Analytics: นับลูกค้าไม่สำเร็จ', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * แถวการขายของแหล่งหนึ่งในรูปเดียวกัน: at (เวลาที่จ่าย), gross, refunded, buyer
     */
    public function rows(string $source, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return match ($source) {
            'shop' => $this->paidAt(DB::table('orders')->whereNull('deleted_at')->whereIn('payment_status', ['paid', 'refunded']), 'paid_at', $from, $to)
                ->selectRaw("COALESCE(paid_at, created_at) as at, total_amount as gross, CASE WHEN payment_status = 'refunded' THEN total_amount ELSE LEAST(COALESCE(refunded_amount, 0), total_amount) END as refunded, CONCAT('u', user_id) as buyer"),

            // total_amount ของตลาดคือค่าสินค้า ค่าส่งเก็บแยกอีกคอลัมน์
            'fresh' => $this->paidAt(DB::table('fresh_market_orders')->whereNull('deleted_at')->whereIn('payment_status', ['paid', 'released', 'refunded']), 'paid_at', $from, $to)
                ->selectRaw("COALESCE(paid_at, created_at) as at, total_amount + delivery_fee as gross, CASE WHEN payment_status = 'refunded' THEN total_amount + delivery_fee ELSE LEAST(COALESCE(refunded_amount, 0), total_amount + delivery_fee) END as refunded, CONCAT('u', buyer_id) as buyer"),

            'pos' => DB::table('pos_transactions')->whereNull('deleted_at')->whereIn('status', ['completed', 'refunded'])->whereBetween('transaction_date', [$from, $to])
                ->selectRaw("transaction_date as at, total_amount as gross, CASE WHEN status = 'refunded' THEN total_amount ELSE 0 END as refunded, NULL as buyer"),

            // บิลที่ยกเลิกหรือคืนเงินแล้ว is_paid เป็น 0 จึงไม่ติดมา · บิลเว็บจันทราเก็บเงินเอง ไม่ใช่เงินของที่นี่
            'fortune' => FortuneBillsController::paidTodayQuery($from, $to)->toBase()
                ->selectRaw("paid_at as at, COALESCE(amount_received, amount_paid) as gross, 0 as refunded, CONCAT('f', COALESCE(platform_user_id, facebook_user_id)) as buyer"),

            // เงินที่วางไว้เกินราคาจริงถูกคืนตอนจบงาน → นับเฉพาะงานที่จบและเฉพาะส่วนที่ใช้จริง
            'errand' => DB::table('brand_errands')->where('status', BrandErrand::STATUS_COMPLETED)->whereBetween('completed_at', [$from, $to])
                ->selectRaw("completed_at as at, GREATEST(paid_amount - refunded_amount, 0) as gross, 0 as refunded, CONCAT('u', buyer_id) as buyer"),

            // ค่าเรียกที่ยังล็อกอยู่ในกระเป๋าลูกค้า (ยังไม่มีคนรับงาน) ยังไม่ใช่เงินที่จ่ายแล้ว
            'service' => DB::table('service_bookings')->whereNull('deleted_at')->whereIn('payment_status', ['paid', 'refunded'])->whereBetween('created_at', [$from, $to])
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('wallet_holds')->where('wallet_holds.reference_type', ServiceBookingService::HOLD_REFERENCE)
                    ->whereColumn('wallet_holds.reference_id', 'service_bookings.id')->where('wallet_holds.status', WalletHold::HELD))
                // + ค่างานที่จ่ายผ่านแพลตฟอร์มและจ่ายคนรับงานแล้ว (เงินที่ยังพักไว้ยังไม่นับ) รวมเป็นการซื้อครั้งเดียวกับค่าเรียก
                ->leftJoinSub(DB::table('escrow_payments')->where('kind', EscrowService::SERVICE_JOB)->where('status', EscrowPayment::RELEASED)
                    ->selectRaw('reference_id, SUM(amount) as job, SUM(COALESCE(refunded_amount, 0)) as job_back')->groupBy('reference_id'), 'jobs', 'jobs.reference_id', '=', 'service_bookings.id')
                ->selectRaw("created_at as at, total_amount + COALESCE(job, 0) as gross, CASE WHEN payment_status = 'refunded' THEN total_amount ELSE 0 END + COALESCE(job_back, 0) as refunded, CONCAT('u', user_id) as buyer"),

            // ห้องที่ยกเลิกแล้วบางใบยังค้างสถานะ "จ่ายแล้ว" → ดูสถานะการจองด้วย
            'hotel' => $this->paidAt(DB::table('hotel_bookings')->whereNull('deleted_at')->whereIn('payment_status', ['paid', 'refunded']), 'payment_date', $from, $to)
                ->selectRaw("COALESCE(payment_date, created_at) as at, total_amount as gross, CASE WHEN payment_status = 'refunded' OR status = 'cancelled' THEN total_amount ELSE LEAST(COALESCE(refund_amount, 0), total_amount) END as refunded, CONCAT('u', user_id) as buyer"),

            'package' => DB::table('platform_transactions')->whereIn('sub_type', self::PACKAGE_SUB_TYPES)->where('type', 'income')->where('status', 'completed')->whereBetween('created_at', [$from, $to])
                ->selectRaw("created_at as at, amount as gross, 0 as refunded, CONCAT('u', related_user_id) as buyer"),
        };
    }

    /** ช่วงเวลาที่จ่ายเงิน · แถวเก่าที่ไม่ได้จดเวลาจ่ายใช้เวลาที่สั่งแทน */
    private function paidAt(Builder $query, string $column, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->where(fn ($q) => $q->whereBetween($column, [$from, $to])
            ->orWhere(fn ($old) => $old->whereNull($column)->whereBetween('created_at', [$from, $to])));
    }

    private function read(string $source, callable $query): iterable
    {
        try {
            return $query();
        } catch (\Throwable $e) {
            $this->failed[] = $source;
            Log::warning('Analytics: อ่านยอดขายไม่สำเร็จ', ['source' => $source, 'error' => $e->getMessage()]);

            return [];
        }
    }
}
