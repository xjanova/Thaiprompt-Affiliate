<?php

namespace App\Services\Analytics;

use App\Models\WithdrawalRequest;
use App\Support\Analytics\Period;
use App\Support\Shop\PaymentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * สิ่งที่ควรรู้และควรทำต่อของผู้บริหาร คิดจากข้อมูลจริงด้วยกติกาตายตัว (ไม่เรียก AI ไม่มีค่าใช้จ่ายต่อครั้ง)
 *
 * แต่ละข้อบอกครบสามอย่าง: เกิดอะไร (title) รู้ได้จากอะไร (why) และทำอะไรต่อ (action + href)
 * ข้อมูลน้อยเกินไป = ไม่พูด ไม่เดา · เกณฑ์อยู่ในค่าคงที่ด้านล่าง ปรับที่เดียว
 */
class PlatformInsights
{
    /** เปลี่ยนน้อยกว่านี้ถือว่าปกติ (%) */
    private const NOTICEABLE_CHANGE = 15;

    /** ช่วงก่อนต้องมีออเดอร์อย่างน้อยเท่านี้จึงเทียบแล้วมีความหมาย */
    private const MIN_ORDERS = 10;

    /** จ่ายแล้วเกินกี่ชั่วโมงยังไม่ส่ง = ค้างส่ง */
    private const SHIP_LATE_HOURS = 48;

    /** คำขอถอนรอเกินกี่ชั่วโมง = ช้า */
    private const WITHDRAW_LATE_HOURS = 24;

    /** ร้านไม่มียอดขายกี่วันจึงนับว่าเงียบ */
    private const QUIET_SHOP_DAYS = 30;

    private const HIGH_REFUND_RATE = 5.0;

    private const HIGH_PROMO_SHARE = 40.0;

    private const TOP_SHOP_SHARE = 50.0;

    /**
     * @param  array<string, mixed>  $now  ผลจาก SalesBySource::totals
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $income  ผลจาก PlatformIncome::totals
     * @return array<int, array{key: string, tone: string, icon: string, title: string, why: string, action: string, href: string}>
     */
    public function build(Period $period, array $now, array $before, array $income): array
    {
        $found = [];
        foreach ([
            'waitingToShip' => [],
            'lateWithdrawals' => [],
            'salesChange' => [$now, $before],
            'refunds' => [$now],
            'negativeMargin' => [$income],
            'unpaidOrders' => [$period],
            'quietShops' => [],
            'topShop' => [$period, $now],
            'newMembers' => [$period],
            'bestTime' => [],
        ] as $rule => $input) {
            try {
                if ($insight = $this->{$rule}(...$input)) {
                    $found[] = ['key' => $rule] + $insight;
                }
            } catch (\Throwable $e) {
                // คำแนะนำข้อเดียวพังต้องไม่ทำให้ทั้งหน้าเปิดไม่ได้
                Log::warning('Analytics: คำแนะนำคำนวณไม่สำเร็จ', ['rule' => $rule, 'error' => $e->getMessage()]);
            }
        }

        // เรื่องที่ลูกค้าหรือสมาชิกกำลังรออยู่มาก่อน เรื่องดีไว้ท้าย
        $order = ['bad' => 0, 'warn' => 1, 'good' => 2, 'info' => 3];
        usort($found, fn ($a, $b) => $order[$a['tone']] <=> $order[$b['tone']]);

        return $found;
    }

    private function waitingToShip(): ?array
    {
        $late = DB::table('orders')
            ->whereNull('deleted_at')
            ->where('payment_status', 'paid')
            ->whereIn('status', ['pending', 'paid', 'processing'])
            ->whereNull('tracking_number')
            ->where(fn ($q) => $q->where('paid_at', '<', now()->subHours(self::SHIP_LATE_HOURS))
                ->orWhere(fn ($old) => $old->whereNull('paid_at')->where('created_at', '<', now()->subHours(self::SHIP_LATE_HOURS))))
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as amount, COUNT(DISTINCT store_id) as shops, SUM(CASE WHEN status = \'processing\' THEN 1 ELSE 0 END) as processing')
            ->first();

        return (int) $late->orders === 0 ? null : [
            'tone' => 'bad', 'icon' => 'fa-truck-fast',
            'title' => 'ลูกค้าจ่ายแล้วแต่ยังไม่ได้ของ '.number_format($late->orders).' ออเดอร์',
            'why' => 'จ่ายมาเกิน '.self::SHIP_LATE_HOURS.' ชั่วโมงแล้วยังไม่มีเลขพัสดุ รวม '.self::baht($late->amount).((int) $late->shops > 0 ? ' จาก '.number_format($late->shops).' ร้าน' : ''),
            'action' => 'ดูออเดอร์ที่ค้างส่ง',
            'href' => route('admin.ecommerce.orders.index', ['payment_status' => 'paid', 'status' => (int) $late->processing * 2 >= (int) $late->orders ? 'processing' : 'paid', 'sort_by' => 'created_at', 'sort_order' => 'asc']),
        ];
    }

    private function lateWithdrawals(): ?array
    {
        $late = WithdrawalRequest::pending()->where('created_at', '<', now()->subHours(self::WITHDRAW_LATE_HOURS))
            ->toBase()->selectRaw('COUNT(*) as requests, COALESCE(SUM(net_amount), 0) as amount, MIN(created_at) as oldest')->first();

        return (int) $late->requests === 0 ? null : [
            'tone' => 'bad', 'icon' => 'fa-clock',
            'title' => 'มีคนรอถอนเงินเกินหนึ่งวัน '.number_format($late->requests).' คำขอ',
            'why' => 'รวม '.self::baht($late->amount).' คำขอเก่าสุดรอมา '.(int) \Illuminate\Support\Carbon::parse($late->oldest)->diffInDays(now()).' วัน',
            'action' => 'ไปที่คำขอถอน',
            'href' => route('admin.withdrawals.index'),
        ];
    }

    /** ยอดขึ้นหรือลงเท่าไร และมาจากแหล่งไหนมากที่สุด */
    private function salesChange(array $now, array $before): ?array
    {
        $change = Period::change($now['net'], $before['net']);
        if ($change === null || abs($change) < self::NOTICEABLE_CHANGE || max($now['orders'], $before['orders']) < self::MIN_ORDERS) {
            return null;
        }

        $up = $change > 0;
        $diffs = [];
        foreach ($now['sources'] as $source => $sum) {
            $diffs[$source] = round($sum['net'] - ($before['sources'][$source]['net'] ?? 0), 2);
        }
        $up ? arsort($diffs) : asort($diffs);
        $main = (string) array_key_first($diffs);
        $info = SalesBySource::SOURCES[$main];

        return [
            'tone' => $up ? 'good' : 'warn', 'icon' => $up ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down',
            'title' => 'ยอดขายรวม'.($up ? 'เพิ่มขึ้น ' : 'ลดลง ').number_format(abs($change), 0).'% จาก'.$info['label'].'เป็นหลัก',
            'why' => $info['label'].($up ? 'เพิ่มขึ้น ' : 'ลดลง ').self::baht(abs($diffs[$main])).' จากที่ยอดรวม'.($up ? 'เพิ่ม ' : 'ลด ').self::baht(abs($now['net'] - $before['net'])),
            'action' => 'ดูรายละเอียด'.$info['label'],
            'href' => route($info['route']),
        ];
    }

    private function refunds(array $now): ?array
    {
        $rate = $now['gross'] > 0 ? $now['refunded'] / $now['gross'] * 100 : 0;

        return $rate < self::HIGH_REFUND_RATE || $now['orders'] < self::MIN_ORDERS ? null : [
            'tone' => 'warn', 'icon' => 'fa-rotate-left',
            'title' => 'เงินที่คืนลูกค้าสูงถึง '.number_format($rate, 1).'% ของยอดที่จ่ายเข้ามา',
            'why' => 'คืนไป '.self::baht($now['refunded']).' จาก '.self::baht($now['gross']).' ปกติควรต่ำกว่า '.number_format(self::HIGH_REFUND_RATE).'%',
            'action' => 'ดูออเดอร์ที่คืนเงิน',
            'href' => route('admin.ecommerce.orders.index', ['payment_status' => 'refunded']),
        ];
    }

    private function negativeMargin(array $income): ?array
    {
        $promo = $income['by_cost']['promo'];
        if ($income['cost'] > $income['revenue'] && $income['cost'] >= 100) {
            return [
                'tone' => 'warn', 'icon' => 'fa-scale-unbalanced',
                'title' => 'ช่วงนี้แพลตฟอร์มจ่ายออกมากกว่ารายได้ '.self::baht($income['cost'] - $income['revenue']),
                'why' => 'รายได้ '.self::baht($income['revenue']).' แต่จ่ายส่วนแบ่ง โปรโมชัน และค่าช่วยเหลือ '.self::baht($income['cost']),
                'action' => 'ดูว่าจ่ายไปกับอะไร',
                'href' => route('admin.platform-revenue.transactions', ['type' => 'expense']),
            ];
        }

        return $income['revenue'] < 1000 || $promo / $income['revenue'] * 100 < self::HIGH_PROMO_SHARE ? null : [
            'tone' => 'warn', 'icon' => 'fa-tags',
            'title' => 'โปรโมชันกินรายได้ไป '.number_format($promo / $income['revenue'] * 100, 0).'%',
            'why' => 'แพลตฟอร์มออก Cash Back คูปอง และค่าแนะนำให้ '.self::baht($promo).' จากรายได้ '.self::baht($income['revenue']),
            'action' => 'ดูการตั้งค่า Cash Back',
            'href' => route('admin.cashback.statistics'),
        ];
    }

    private function unpaidOrders(Period $period): ?array
    {
        $row = DB::table('orders')->whereNull('deleted_at')
            ->whereBetween('created_at', [$period->from, $period->to->min(now()->subDay())])
            ->where(fn ($q) => $q->whereNull('payment_method')->orWhere('payment_method', '!=', PaymentMethod::COD))
            ->selectRaw("COUNT(*) as orders, SUM(CASE WHEN payment_status IN ('pending', 'failed') THEN 1 ELSE 0 END) as unpaid, SUM(CASE WHEN payment_status IN ('pending', 'failed') THEN total_amount ELSE 0 END) as amount")
            ->first();
        $rate = (int) $row->orders > 0 ? (int) $row->unpaid / (int) $row->orders * 100 : 0;

        return (int) $row->orders < self::MIN_ORDERS || $rate < 25 ? null : [
            'tone' => 'warn', 'icon' => 'fa-cart-shopping',
            'title' => 'กดสั่งแล้วไม่จ่ายเงิน '.number_format($rate, 0).'% ของออเดอร์',
            'why' => number_format($row->unpaid).' จาก '.number_format($row->orders).' ออเดอร์ที่สั่งมาเกินหนึ่งวัน มูลค่า '.self::baht($row->amount),
            'action' => 'ดูออเดอร์ที่ยังไม่จ่าย',
            'href' => route('admin.ecommerce.orders.index', ['payment_status' => 'pending']),
        ];
    }

    private function quietShops(): ?array
    {
        $active = DB::table('vendor_stores')->whereNull('deleted_at')->where('is_active', true)->where('created_at', '<', now()->subDays(self::QUIET_SHOP_DAYS));
        $total = (clone $active)->count();
        $quiet = $total < 5 ? 0 : (clone $active)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereColumn('order_items.seller_id', 'vendor_stores.user_id')
            ->where('orders.payment_status', 'paid')
            ->where('orders.created_at', '>=', now()->subDays(self::QUIET_SHOP_DAYS)))->count();

        return $quiet === 0 || $quiet / $total < 0.3 ? null : [
            'tone' => 'warn', 'icon' => 'fa-store-slash',
            'title' => 'ร้านที่เปิดอยู่ '.number_format($quiet / $total * 100, 0).'% ไม่มียอดขายเลยในเดือนที่ผ่านมา',
            'why' => number_format($quiet).' จาก '.number_format($total).' ร้านไม่มีออเดอร์ที่จ่ายแล้วใน '.self::QUIET_SHOP_DAYS.' วัน',
            'action' => 'ดูรายชื่อร้าน',
            'href' => route('admin.storefront.vendor-stores.index'),
        ];
    }

    private function topShop(Period $period, array $now): ?array
    {
        $shopSales = $now['sources']['shop']['net'];
        if ($now['sources']['shop']['orders'] < self::MIN_ORDERS) {
            return null;
        }

        $top = DB::table('orders')->join('vendor_stores', 'vendor_stores.id', '=', 'orders.store_id')
            ->whereNull('orders.deleted_at')->where('orders.payment_status', 'paid')
            ->where(fn ($q) => $q->whereBetween('orders.paid_at', [$period->from, $period->to])
                ->orWhere(fn ($old) => $old->whereNull('orders.paid_at')->whereBetween('orders.created_at', [$period->from, $period->to])))
            ->groupBy('vendor_stores.id', 'vendor_stores.store_name')
            ->selectRaw('vendor_stores.store_name as name, SUM(orders.total_amount - COALESCE(orders.refunded_amount, 0)) as amount')
            ->orderByDesc('amount')->first();
        $share = $top && $shopSales > 0 ? $top->amount / $shopSales * 100 : 0;

        return $share < self::TOP_SHOP_SHARE ? null : [
            'tone' => 'info', 'icon' => 'fa-chart-pie',
            'title' => 'ร้านเดียวทำยอดขายไป '.number_format(min(100, $share), 0).'% ของร้านค้าออนไลน์',
            'why' => $top->name.' ขายได้ '.self::baht($top->amount).' ถ้าร้านนี้หยุดขาย ยอดรวมจะหายไปมาก',
            'action' => 'ดูร้านขายดี',
            'href' => route('admin.ecommerce.reports'),
        ];
    }

    private function newMembers(Period $period): ?array
    {
        $new = DB::table('users')->whereNull('deleted_at')->whereBetween('created_at', [$period->from, $period->to]);
        $total = (clone $new)->count();
        if ($total < 20) {
            return null;
        }

        $bought = (clone $new)->where(fn ($q) => $q
            ->whereExists(fn ($o) => $o->selectRaw('1')->from('orders')->whereColumn('orders.user_id', 'users.id')->where('orders.payment_status', 'paid'))
            ->orWhereExists(fn ($o) => $o->selectRaw('1')->from('fresh_market_orders')->whereColumn('fresh_market_orders.buyer_id', 'users.id')->whereIn('fresh_market_orders.payment_status', ['paid', 'released'])))
            ->count();

        return [
            'tone' => 'info', 'icon' => 'fa-user-plus',
            'title' => 'สมาชิกใหม่ '.number_format($bought / $total * 100, 0).'% ซื้อของแล้ว',
            'why' => number_format($bought).' จากสมาชิกใหม่ '.number_format($total).' คนมีออเดอร์ที่จ่ายแล้ว คนที่เหลือยังไม่เคยซื้อ',
            'action' => 'ดูสมาชิก',
            'href' => route('admin.users.index'),
        ];
    }

    /** ช่วงสามชั่วโมงที่ลูกค้าจ่ายเงินมากที่สุดใน 8 สัปดาห์ล่าสุด — ใช้เลือกเวลาส่งโปรโมชัน */
    private function bestTime(): ?array
    {
        $hours = array_fill(0, 24, 0);
        foreach (['orders' => ['paid'], 'fresh_market_orders' => ['paid', 'released']] as $table => $statuses) {
            foreach (DB::table($table)->whereNull('deleted_at')->whereIn('payment_status', $statuses)->where('paid_at', '>=', now()->subWeeks(8))
                ->selectRaw('HOUR(paid_at) as h, COUNT(*) as c')->groupBy('h')->pluck('c', 'h') as $hour => $count) {
                $hours[(int) $hour] += (int) $count;
            }
        }

        $total = array_sum($hours);
        if ($total < 30) {
            return null;
        }

        $best = 0;
        $most = 0;
        for ($h = 0; $h <= 21; $h++) {
            $sum = $hours[$h] + $hours[$h + 1] + $hours[$h + 2];
            if ($sum > $most) {
                [$best, $most] = [$h, $sum];
            }
        }

        return $most / $total < 0.2 ? null : [
            'tone' => 'info', 'icon' => 'fa-bullhorn',
            'title' => sprintf('ลูกค้าจ่ายเงินมากสุดช่วง %02d:00 ถึง %02d:00 น.', $best, $best + 3),
            'why' => number_format($most / $total * 100, 0).'% ของ '.number_format($total).' ออเดอร์ใน 8 สัปดาห์ล่าสุดอยู่ในช่วงนี้ ส่งโปรโมชันก่อนเวลานี้มีโอกาสได้ผลกว่า',
            'action' => 'เตรียมประกาศ',
            'href' => route('admin.notifications.index'),
        ];
    }

    private static function baht(float|string|null $amount): string
    {
        return number_format((float) $amount, 0).' บาท';
    }
}
