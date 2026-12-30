<?php

namespace App\Services\Analytics;

use App\Models\Order;
use App\Models\VendorStore;
use App\Services\Shop\SellerOrderService;
use App\Support\Analytics\Period;
use App\Support\Shop\PaymentMethod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * สิ่งที่เจ้าของร้านควรรู้และทำต่อ คิดจากข้อมูลจริงของร้านด้วยกติกาตายตัว (ไม่เรียก AI ไม่มีค่าใช้จ่าย)
 *
 * แต่ละข้อบอกครบ: เกิดอะไร (title) รู้ได้จากอะไร (why) ทำอะไรต่อ (action + href) · ข้อมูลน้อยเกินไป = ไม่พูด ไม่เดา
 */
class ShopInsights
{
    /** เปลี่ยนน้อยกว่านี้ถือว่าปกติ (%) */
    private const NOTICEABLE_CHANGE = 20;

    private const MIN_ORDERS = 5;

    /** ของเหลือขายได้ไม่เกินกี่วันจึงเตือน */
    private const STOCK_DAYS = 7;

    private const MIN_VISITORS = 100;

    /** สั่งซื้อจากคนเข้าร้าน 100 คน ต่ำกว่านี้ถือว่าน้อย */
    private const LOW_CONVERSION = 1.0;

    private const HIGH_REFUND_RATE = 5.0;

    private const TOP_PRODUCT_SHARE = 50.0;

    private const IDLE_DAYS = 60;

    public const DAYS = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];

    public function __construct(private readonly ShopAnalytics $shop) {}

    /**
     * @param  array<string, mixed>|null  $now  ผลจาก ShopAnalytics::totals ถ้าคำนวณไว้แล้ว
     * @param  array<string, mixed>|null  $before
     * @return array<int, array{key: string, tone: string, icon: string, title: string, why: string, action: string, href: string}>
     */
    public function build(VendorStore $store, Period $period, ?array $now = null, ?array $before = null): array
    {
        $now ??= $this->shop->totals($store, $period);
        $before ??= $this->shop->totals($store, $period, true);

        $found = [];
        foreach ([
            'waitingToShip' => [],
            'unansweredChats' => [],
            'runningOut' => [],
            'salesChange' => [$period, $now, $before],
            'unpaidOrders' => [],
            'refunds' => [$now],
            'lapsing' => [],
            'fewBuyers' => [$period, $now],
            'idleStock' => [],
            'topProduct' => [$period, $now],
            'bestTime' => [],
        ] as $rule => $input) {
            try {
                if ($insight = $this->{$rule}($store, ...$input)) {
                    $found[] = ['key' => $rule] + $insight;
                }
            } catch (\Throwable $e) {
                // คำแนะนำข้อเดียวพังต้องไม่ทำให้ทั้งหน้าเปิดไม่ได้
                Log::warning('Analytics: คำแนะนำของร้านคำนวณไม่สำเร็จ', ['rule' => $rule, 'store_id' => $store->id, 'error' => $e->getMessage()]);
            }
        }

        // เรื่องที่ลูกค้ากำลังรออยู่มาก่อน เรื่องดีไว้ท้าย
        $order = ['bad' => 0, 'warn' => 1, 'good' => 2, 'info' => 3];
        usort($found, fn ($a, $b) => $order[$a['tone']] <=> $order[$b['tone']]);

        return $found;
    }

    private function waitingToShip(VendorStore $store): ?array
    {
        $row = SellerOrderService::waitingToShip((int) $store->user_id)->toBase()
            ->selectRaw('COUNT(*) as orders, MIN(COALESCE(paid_at, created_at)) as oldest')->first();
        if ((int) $row->orders === 0) {
            return null;
        }
        $hours = (int) Carbon::parse($row->oldest)->diffInHours(now());

        return [
            'tone' => $hours >= 24 ? 'bad' : 'warn', 'icon' => 'fa-truck-fast',
            'title' => 'มีออเดอร์รอส่ง '.number_format($row->orders).' ออเดอร์',
            'why' => 'ออเดอร์เก่าสุดรอมา '.($hours >= 48 ? intdiv($hours, 24).' วัน' : max(1, $hours).' ชั่วโมง').' ส่งเร็วช่วยเรื่องคะแนนร้านและลดการขอคืนเงิน',
            'action' => 'ไปส่งของ',
            'href' => route('seller.orders.pending-shipping'),
        ];
    }

    private function unansweredChats(VendorStore $store): ?array
    {
        $orders = SellerOrderService::whereCustomerUnread(Order::whereHas('items', fn ($q) => $q->where('seller_id', $store->user_id)))->count();

        return $orders === 0 ? null : [
            'tone' => 'bad', 'icon' => 'fa-comments',
            'title' => 'ลูกค้ารอคำตอบอยู่ '.number_format($orders).' ออเดอร์',
            'why' => 'มีข้อความจากลูกค้าในออเดอร์ที่ร้านยังไม่ได้อ่าน',
            'action' => 'เปิดอ่านและตอบ',
            'href' => route('seller.messages.index'),
        ];
    }

    /** สินค้าที่ขายได้จริงและของกำลังจะหมด (คิดจากความเร็วที่ขายใน 30 วัน ไม่ใช่เลขขั้นต่ำที่ตั้งไว้) */
    private function runningOut(VendorStore $store): ?array
    {
        $low = $this->shop->products($store, Period::preset('30d'))
            ->filter(fn ($p) => $p->edit_id !== null && $p->days_left !== null && $p->days_left <= self::STOCK_DAYS)->values();
        if ($low->isEmpty()) {
            return null;
        }
        $worst = $low->sortBy([['days_left', 'asc'], ['net', 'desc']])->first();
        $gone = $low->where('stock', '<=', 0)->count();

        return [
            'tone' => $gone > 0 ? 'bad' : 'warn', 'icon' => 'fa-boxes-stacked',
            'title' => $gone > 0 ? 'สินค้าที่ขายได้อยู่หมดแล้ว '.number_format($gone).' รายการ' : 'สินค้าขายดีจะหมดใน '.self::STOCK_DAYS.' วัน '.number_format($low->count()).' รายการ',
            'why' => $worst->name.($worst->stock <= 0 ? ' หมดแล้ว ทั้งที่ 30 วันนี้ขายได้ '.number_format($worst->quantity).' ชิ้น' : ' เหลือ '.number_format($worst->stock).' ชิ้น 30 วันนี้ขายได้ '.number_format($worst->quantity).' ชิ้น จะพออีกราว '.max(1, $worst->days_left).' วัน'),
            'action' => $low->count() === 1 ? 'เติมของ' : 'ดูสินค้าที่ต้องเติม',
            'href' => $low->count() === 1 ? route('seller.products.edit', $worst->edit_id) : route('seller.analytics.products'),
        ];
    }

    /** ยอดขึ้นหรือลงเท่าไร เพราะออเดอร์หรือเพราะยอดต่อออเดอร์ และสินค้าไหนเป็นหลัก */
    private function salesChange(VendorStore $store, Period $period, array $now, array $before): ?array
    {
        $change = Period::change($now['net'], $before['net']);
        if ($change === null || abs($change) < self::NOTICEABLE_CHANGE || max($now['orders'], $before['orders']) < self::MIN_ORDERS) {
            return null;
        }

        $up = $change > 0;
        $orders = Period::change($now['orders'], $before['orders']) ?? 0.0;
        $average = Period::change($now['average'], $before['average']) ?? 0.0;
        $cause = abs($orders) >= abs($average)
            ? 'จำนวนออเดอร์'.($orders >= 0 ? 'เพิ่ม' : 'ลด').'จาก '.number_format($before['orders']).' เป็น '.number_format($now['orders'])
            : 'ยอดต่อออเดอร์'.($average >= 0 ? 'เพิ่ม' : 'ลด').'จาก '.self::baht($before['average']).' เป็น '.self::baht($now['average']);

        return [
            'tone' => $up ? 'good' : 'warn', 'icon' => $up ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down',
            'title' => 'ยอดขาย'.($up ? 'เพิ่มขึ้น ' : 'ลดลง ').number_format(abs($change), 0).'% จากช่วงก่อน',
            'why' => 'สาเหตุหลักคือ'.$cause,
            'action' => 'ดูว่าสินค้าไหนเปลี่ยน',
            'href' => route('seller.analytics.products', $period->query()),
        ];
    }

    private function unpaidOrders(VendorStore $store): ?array
    {
        $row = DB::table('orders')->whereNull('deleted_at')->whereIn('payment_status', ['pending', 'failed'])->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('payment_method')->orWhere('payment_method', '!=', PaymentMethod::COD))
            ->whereBetween('created_at', [now()->subDays(7), now()->subHours(3)])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('order_items')->whereColumn('order_items.order_id', 'orders.id')->where('order_items.seller_id', $store->user_id))
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as amount')->first();

        return (int) $row->orders < 2 ? null : [
            'tone' => 'warn', 'icon' => 'fa-cart-shopping',
            'title' => 'ลูกค้าสั่งแล้วยังไม่จ่าย '.number_format($row->orders).' ออเดอร์',
            'why' => 'รวม '.self::baht($row->amount).' ใน 7 วันล่าสุด ทักถามในแชทของออเดอร์ว่าติดตรงไหน อาจปิดการขายได้',
            'action' => 'ดูออเดอร์',
            'href' => route('seller.orders.index', ['status' => 'pending']),
        ];
    }

    private function refunds(VendorStore $store, array $now): ?array
    {
        $rate = $now['gross'] > 0 ? $now['refunded'] / $now['gross'] * 100 : 0;

        return $rate < self::HIGH_REFUND_RATE || $now['orders'] < self::MIN_ORDERS ? null : [
            'tone' => 'warn', 'icon' => 'fa-rotate-left',
            'title' => 'คืนเงินไป '.number_format($rate, 1).'% ของยอดที่ขายได้',
            'why' => 'คืน '.self::baht($now['refunded']).' จาก '.self::baht($now['gross']).' ลองดูว่าสินค้าไหนถูกคืนบ่อย รูปและรายละเอียดตรงกับของจริงไหม',
            'action' => 'ดูออเดอร์ที่คืนเงิน',
            'href' => route('seller.orders.index', ['status' => 'refunded']),
        ];
    }

    private function lapsing(VendorStore $store): ?array
    {
        $group = $this->shop->segments($store, 1)['at_risk'];

        return $group['count'] < 3 ? null : [
            'tone' => 'warn', 'icon' => 'fa-user-clock',
            'title' => 'ลูกค้าเก่า '.number_format($group['count']).' คนกำลังจะหาย',
            'why' => 'ไม่ได้ซื้อมา 61 ถึง 120 วัน คนกลุ่มนี้เคยซื้อกับร้านรวม '.self::baht($group['spent']),
            'action' => 'สร้างคูปองชวนกลับมา',
            'href' => route('seller.coupons.create'),
        ];
    }

    private function fewBuyers(VendorStore $store, Period $period, array $now): ?array
    {
        $visitors = $this->shop->visitors($store, $period)['total'];
        $rate = $visitors ? $now['online']['orders'] / $visitors * 100 : 0;

        return ($visitors ?? 0) < self::MIN_VISITORS || $rate >= self::LOW_CONVERSION ? null : [
            'tone' => 'warn', 'icon' => 'fa-eye',
            'title' => 'คนเข้าร้านเยอะแต่ซื้อน้อย',
            'why' => 'คนเข้าร้านรวม '.number_format($visitors).' คน (นับใหม่ทุกวัน) สั่งซื้อ '.number_format($now['online']['orders']).' ออเดอร์ ลองแก้รูปแรก ราคา หรือค่าส่งของสินค้าที่คนดูมากที่สุดก่อน',
            'action' => 'ไปแก้สินค้า',
            'href' => route('seller.products.index', ['status' => 'active']),
        ];
    }

    private function idleStock(VendorStore $store): ?array
    {
        $idle = $this->shop->idleProducts($store, self::IDLE_DAYS, 200);
        $value = $idle->sum(fn ($p) => (float) $p->price * (int) $p->stock_quantity);

        return $idle->count() < 3 ? null : [
            'tone' => 'info', 'icon' => 'fa-box-archive',
            'title' => 'มีสินค้า '.number_format($idle->count()).' รายการที่ไม่มีคนซื้อเลยใน '.self::IDLE_DAYS.' วัน',
            'why' => 'ของที่ค้างอยู่มีมูลค่าตามราคาขาย '.self::baht($value).' ลองเปลี่ยนรูป ลดราคา หรือจัดคู่กับตัวขายดี',
            'action' => 'ดูสินค้าที่ค้าง',
            'href' => route('seller.analytics.products').'#idle',
        ];
    }

    private function topProduct(VendorStore $store, Period $period, array $now): ?array
    {
        $products = $this->shop->products($store, $period, 2);
        $top = $products->first();

        return $now['orders'] < self::MIN_ORDERS || $products->count() < 2 || $top->share < self::TOP_PRODUCT_SHARE ? null : [
            'tone' => 'info', 'icon' => 'fa-chart-pie',
            'title' => 'สินค้าตัวเดียวทำยอดไป '.number_format($top->share, 0).'% ของร้าน',
            'why' => $top->name.' ขายได้ '.self::baht($top->net).' ถ้าของขาดหรือมีคู่แข่ง ยอดร้านจะหายไปมาก ควรดันตัวที่สองขึ้นมา',
            'action' => 'ดูอันดับสินค้า',
            'href' => route('seller.analytics.products', $period->query()),
        ];
    }

    private function bestTime(VendorStore $store): ?array
    {
        $busy = $this->shop->busyTimes($store);
        if ($busy['total'] < 20) {
            return null;
        }
        $slots = array_map(fn ($slot) => array_sum(array_column($busy['cells'], $slot)), range(0, 7));
        $best = (int) array_search(max($slots), $slots, true);
        $days = array_map('array_sum', $busy['cells']);
        $day = (int) array_search(max($days), $days, true);

        return [
            'tone' => 'info', 'icon' => 'fa-bullhorn',
            'title' => sprintf('ลูกค้าซื้อมากสุดช่วง %02d:00 ถึง %02d:00 น. และวัน%s', $best * 3, $best * 3 + 3, self::DAYS[$day]),
            'why' => number_format($slots[$best] / $busy['total'] * 100, 0).'% ของ '.number_format($busy['total']).' ออเดอร์ใน 8 สัปดาห์อยู่ในช่วงเวลานี้ โพสต์หรือไลฟ์ก่อนเวลานี้มีโอกาสได้ผลกว่า',
            'action' => 'ไปหน้าการตลาด',
            'href' => route('seller.marketing.index'),
        ];
    }

    private static function baht(float|string|null $amount): string
    {
        return number_format((float) $amount, 0).' บาท';
    }
}
