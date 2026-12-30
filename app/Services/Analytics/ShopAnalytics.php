<?php

namespace App\Services\Analytics;

use App\Models\Product;
use App\Models\VendorAnalytics;
use App\Models\VendorStore;
use App\Models\VendorStoreVisit;
use App\Services\VendorAnalyticsService;
use App\Support\Analytics\Period;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ตัวเลขของร้านหนึ่งร้าน — นิยามเดียวที่ทุกหน้าของร้านใช้
 *
 *  - ยอดขาย = เงินค่าสินค้าที่ลูกค้าจ่ายแล้ว ลบส่วนที่คืน ลงวันที่ตามเวลาที่จ่าย (ไม่รวมค่าส่ง) + บิลขายหน้าร้าน (POS)
 *  - เงินที่ร้านได้ = ยอดขายหลังหักค่าบริการของแพลตฟอร์ม · คืนเงินบางส่วนลดส่วนของร้านตามสัดส่วนที่คืน · บิลหน้าร้านร้านได้เต็ม
 *  - ยังไม่จ่าย = ไม่นับ · คืนเต็มจำนวน = ไม่นับเป็นออเดอร์ · ออเดอร์ที่มี 3 สินค้าคือ 1 ออเดอร์
 *  - ลูกค้านับเป็นคน และรู้เฉพาะคนที่ซื้อออนไลน์ (บิลหน้าร้านไม่รู้ว่าใครซื้อ)
 *
 * order_items ผูกกับเจ้าของร้าน (seller_id) ส่วน POS และการเข้าชมผูกกับร้าน (store_id)
 */
class ShopAnalytics
{
    /** กลุ่มลูกค้า: คีย์ => [ชื่อ, เงื่อนไขแบบอ่านรู้เรื่อง, ควรทำอะไร, สีของป้าย] */
    public const SEGMENTS = [
        'champions' => ['ลูกค้าชั้นดี', 'ซื้อ 3 ครั้งขึ้นไป และซื้อภายใน 60 วัน', 'ขอบคุณและให้ลองของใหม่ก่อนใคร ไม่ต้องลดราคา', 'ok'],
        'loyal' => ['ลูกค้าประจำ', 'ซื้อ 2 ครั้ง และซื้อภายใน 60 วัน', 'ชวนลองสินค้าอื่น หรือจัดเป็นชุด', 'info'],
        'new' => ['ลูกค้าใหม่', 'ซื้อครั้งแรกภายใน 60 วัน', 'ถามว่าของถึงเรียบร้อยไหม แล้วชวนสั่งครั้งที่สอง', 'gold'],
        'at_risk' => ['กำลังจะหาย', 'ไม่ได้ซื้อมา 61 ถึง 120 วัน', 'ส่งคูปองพร้อมถามว่าติดตรงไหน', 'warn'],
        'lost' => ['หายไปนาน', 'ไม่ได้ซื้อเกิน 120 วัน', 'ทักหนึ่งครั้งเมื่อมีของใหม่จริง ๆ', 'muted'],
    ];

    /**
     * ยอดของช่วงเวลา
     *
     * @return array{net: float, earning: float, orders: int, gross: float, refunded: float, average: float, online: array{net: float, orders: int, earning: float}, pos: array{net: float, orders: int, earning: float}, buckets: array<string, array{net: float, orders: int, earning: float}>}
     */
    public function totals(VendorStore $store, Period $period, bool $previous = false): array
    {
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];
        $zero = ['net' => 0.0, 'orders' => 0, 'earning' => 0.0];
        $out = $zero + ['gross' => 0.0, 'refunded' => 0.0, 'online' => $zero, 'pos' => $zero, 'buckets' => array_map(fn () => $zero, $period->buckets($previous))];

        $rows = DB::query()->fromSub($this->lines($store, $from, $to), 's')
            ->selectRaw($period->bucketSql('at').' as bucket, channel, SUM(gross) as gross, SUM(refunded) as refunded, SUM(earning) as earning, COUNT(DISTINCT CASE WHEN gross > refunded THEN sale END) as orders')
            ->groupBy('bucket', 'channel')->get();

        foreach ($rows as $row) {
            $sum = ['net' => (float) $row->gross - (float) $row->refunded, 'orders' => (int) $row->orders, 'earning' => (float) $row->earning];
            $out['gross'] += (float) $row->gross;
            $out['refunded'] += (float) $row->refunded;
            foreach ($sum as $key => $value) {
                $out[$key] += $value;
                $out[$row->channel][$key] += $value;
                if (isset($out['buckets'][$row->bucket])) {
                    $out['buckets'][$row->bucket][$key] += $value;
                }
            }
        }
        $out['average'] = $out['orders'] > 0 ? round($out['net'] / $out['orders'], 2) : 0.0;

        return array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $out);
    }

    /** เงินที่ร้านได้ตั้งแต่เปิดร้าน (หลังหักค่าบริการและเงินคืน) เฉพาะที่ขายออนไลน์ */
    public function onlineEarning(VendorStore $store, ?CarbonInterface $from = null, ?CarbonInterface $to = null): float
    {
        return round((float) DB::query()->fromSub($this->onlineLines($store, $from, $to), 's')->sum('earning'), 2);
    }

    /**
     * เงินที่ร้านได้จากออนไลน์ แยกตามวันหรือเดือน
     *
     * @param  string  $format  รูปแบบของ DATE_FORMAT
     * @return array<string, float>
     */
    public function onlineEarningBy(VendorStore $store, CarbonInterface $from, string $format): array
    {
        return DB::query()->fromSub($this->onlineLines($store, $from, now()), 's')
            ->selectRaw('DATE_FORMAT(at, ?) as bucket, SUM(earning) as total', [$format])
            ->groupBy('bucket')->pluck('total', 'bucket')->map(fn ($v) => round((float) $v, 2))->all();
    }

    /**
     * คนที่ซื้อออนไลน์ในช่วงนี้ แยกคนใหม่กับคนที่เคยซื้อมาก่อน
     *
     * @return array{all: int, new: int, returning: int}
     */
    public function buyers(VendorStore $store, CarbonInterface $from, CarbonInterface $to): array
    {
        $row = DB::query()->fromSub($this->people($store, $to), 'p')->where('last_at', '>=', $from)
            ->selectRaw('COUNT(*) as people, COALESCE(SUM(CASE WHEN first_at >= ? THEN 1 ELSE 0 END), 0) as fresh', [$from])->first();

        return ['all' => (int) $row->people, 'new' => (int) $row->fresh, 'returning' => (int) $row->people - (int) $row->fresh];
    }

    /**
     * คนเข้าร้าน (นับคนไม่ซ้ำในแต่ละวันแล้วรวมกัน) · null = ช่วงนั้นไม่มีสถิติเก็บไว้
     *
     * วันที่ผ่านไปแล้วอ่านจากแถวสรุปรายวัน วันสุดท้ายของช่วงนับสดจากประวัติการเข้าชมถึงเวลาเดียวกัน
     *
     * @return array{total: int|null, buckets: array<string, int>}
     */
    public function visitors(VendorStore $store, Period $period, bool $previous = false): array
    {
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];
        $live = $period->isOpen();
        $days = VendorAnalytics::where('store_id', $store->id)->toBase()
            ->whereBetween('date', [$from->toDateString(), $live ? $to->subDay()->toDateString() : $to->toDateString()])
            ->pluck('unique_visitors', 'date')->map(fn ($v) => (int) $v)->all();

        if ($live) {
            $last = VendorStoreVisit::where('store_id', $store->id)->whereBetween('visited_at', [$to->startOfDay(), $to])->distinct()->count('visitor_id');
            if ($last > 0 || ! $previous) {
                $days[$to->toDateString()] = $last;
            }
        }

        $buckets = array_map(fn () => 0, $period->unit === 'hour' ? [] : $period->buckets($previous));
        foreach ($days as $date => $count) {
            $key = $period->unit === 'month' ? substr((string) $date, 0, 7) : (string) $date;
            if (isset($buckets[$key])) {
                $buckets[$key] += $count;
            }
        }

        // ช่วงก่อนไม่มีแถวเลย = ยังไม่ได้เก็บหรือถูกล้างไปแล้ว ไม่ใช่ "ไม่มีคนเข้า"
        return ['total' => $days === [] || ($previous && array_sum($days) === 0) ? null : array_sum($days), 'buckets' => $buckets];
    }

    /**
     * สินค้าที่ขายได้ในช่วงนี้ เรียงตามยอดขาย พร้อมยอดช่วงก่อนและจำนวนวันที่ของจะพอขาย
     *
     * @return Collection<int, object>
     */
    public function products(VendorStore $store, Period $period, int $limit = 200): Collection
    {
        $days = max(1, $period->days());
        $sum = fn ($from, $to) => DB::query()->fromSub($this->productLines($store, $from, $to), 'l')
            ->selectRaw('product_id, MAX(name) as name, COUNT(DISTINCT CASE WHEN gross > refunded THEN sale END) as orders, SUM(quantity) as quantity, SUM(gross - refunded) as net')
            ->groupBy('product_id');

        $rows = $sum($period->from, $period->to)->having('net', '>', 0)->orderByDesc('net')->limit($limit)->get();
        $before = $sum($period->previousFrom, $period->previousTo)->get()->keyBy('product_id');
        $stock = Product::whereIn('id', $rows->pluck('product_id')->filter())->get(['id', 'stock_quantity', 'track_inventory', 'is_active', 'parent_product_id'])->keyBy('id');
        $total = (float) $sum($period->from, $period->to)->get()->sum('net');

        return $rows->map(function (object $row) use ($before, $stock, $days, $total) {
            $product = $stock->get($row->product_id);
            $row->net = round((float) $row->net, 2);
            $row->quantity = (int) $row->quantity;
            $row->orders = (int) $row->orders;
            $row->share = $total > 0 ? round($row->net / $total * 100, 1) : 0.0;
            $row->previous = round((float) ($before->get($row->product_id)->net ?? 0), 2);
            $row->change = Period::change($row->net, $row->previous);
            $row->stock = $product && $product->track_inventory ? (int) $product->stock_quantity : null;
            // ขายได้วันละเท่าเดิม ของที่เหลือจะพออีกกี่วัน (ช่วงสั้นหรือขายไม่กี่ชิ้นคาดไม่ได้)
            $row->days_left = $row->stock === null || $row->quantity < 3 || $days < 7 ? null : (int) floor(max(0, $row->stock) / ($row->quantity / $days));
            $row->edit_id = $product ? ($product->parent_product_id ?: $product->id) : null;

            return $row;
        });
    }

    /**
     * สินค้าที่มีของแต่ไม่มีคนซื้อนานแล้ว (เปิดขายมานานกว่าช่วงที่ดู) เงินจมมากมาก่อน
     *
     * @return Collection<int, Product>
     */
    public function idleProducts(VendorStore $store, int $days = 60, int $limit = 10): Collection
    {
        $sold = DB::query()->fromSub($this->productLines($store, now()->subDays($days), now()), 'l')->whereNotNull('product_id')->distinct()->pluck('product_id');
        $parents = Product::withTrashed()->whereIn('id', $sold)->whereNotNull('parent_product_id')->pluck('parent_product_id');

        return Product::where('seller_id', $store->user_id)->whereNull('parent_product_id')
            ->where('is_active', true)->where('track_inventory', true)->where('stock_quantity', '>', 0)
            ->where('created_at', '<', now()->subDays($days))
            ->whereNotIn('id', $sold->merge($parents)->unique()->values())
            ->orderByRaw('price * stock_quantity DESC')->limit($limit)
            ->get(['id', 'name', 'price', 'stock_quantity', 'created_at']);
    }

    /**
     * กลุ่มลูกค้า (นับเป็นคน ทั้งชีวิตของร้าน) พร้อมรายชื่อที่ใช้เงินมากที่สุดของแต่ละกลุ่ม
     *
     * @return array<string, array{count: int, spent: float, people: array<int, array{name: string, orders: int, spent: float, days: int}>}>
     */
    public function segments(VendorStore $store, int $top = 5): array
    {
        $group = "CASE WHEN DATEDIFF(?, last_at) > 120 THEN 'lost' WHEN DATEDIFF(?, last_at) > 60 THEN 'at_risk' WHEN orders >= 3 THEN 'champions' WHEN orders = 2 THEN 'loyal' ELSE 'new' END";
        $today = now()->toDateString();
        $ranked = DB::query()->fromSub(
            DB::query()->fromSub($this->people($store), 'p')->selectRaw("buyer, orders, spent, DATEDIFF(?, last_at) as days, {$group} as segment", [$today, $today, $today]),
            'g'
        )->selectRaw('g.*, ROW_NUMBER() OVER (PARTITION BY segment ORDER BY spent DESC, buyer) as place, COUNT(*) OVER (PARTITION BY segment) as people, SUM(spent) OVER (PARTITION BY segment) as segment_spent');

        $rows = DB::query()->fromSub($ranked, 'r')->leftJoin('users', 'users.id', '=', 'r.buyer')->where('place', '<=', $top)
            ->orderBy('place')->get(['r.*', 'users.name']);

        $out = array_map(fn () => ['count' => 0, 'spent' => 0.0, 'people' => []], self::SEGMENTS);
        foreach ($rows as $row) {
            $out[$row->segment]['count'] = (int) $row->people;
            $out[$row->segment]['spent'] = round((float) $row->segment_spent, 2);
            $out[$row->segment]['people'][] = ['name' => $row->name ?: 'ลูกค้า', 'orders' => (int) $row->orders, 'spent' => round((float) $row->spent, 2), 'days' => max(0, (int) $row->days)];
        }

        return $out;
    }

    /**
     * ลูกค้าที่เริ่มซื้อเดือนเดียวกัน กลับมาซื้ออีกกี่คนในเดือนถัด ๆ ไป (นับเป็นคน)
     *
     * @return array<int, array{month: CarbonImmutable, size: int, months: array<int, array{people: int, rate: float}>}>
     */
    public function cohorts(VendorStore $store, int $months = 6): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);
        $active = DB::query()->fromSub($this->onlineLines($store), 's')->whereColumn('gross', '>', 'refunded')->whereNotNull('buyer')
            ->selectRaw("buyer, DATE_FORMAT(at, '%Y%m') as month")->distinct();

        $rows = DB::query()->fromSub($this->people($store), 'p')->joinSub($active, 'a', 'a.buyer', '=', 'p.buyer')
            ->where('first_at', '>=', $start)
            ->selectRaw("DATE_FORMAT(first_at, '%Y%m') as started, PERIOD_DIFF(a.month, DATE_FORMAT(first_at, '%Y%m')) as later, COUNT(DISTINCT p.buyer) as people")
            ->groupBy('started', 'later')->get();

        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $start->addMonths($i);
            $mine = $rows->where('started', $month->format('Ym'))->pluck('people', 'later');
            $size = (int) ($mine[0] ?? 0);
            if ($size === 0) {
                continue;
            }
            $cells = [];
            for ($later = 0; $later < $months - $i; $later++) {
                $people = (int) ($mine[$later] ?? 0);
                $cells[$later] = ['people' => $people, 'rate' => round($people / $size * 100, 1)];
            }
            $out[] = ['month' => $month, 'size' => $size, 'months' => $cells];
        }

        return $out;
    }

    /**
     * ออเดอร์ตามวันในสัปดาห์และช่วงเวลา 8 สัปดาห์ล่าสุด
     *
     * @return array{total: int, max: int, cells: array<int, array<int, int>>} cells[วัน 0=อาทิตย์][ช่วงละ 3 ชั่วโมง 0-7]
     */
    public function busyTimes(VendorStore $store, int $weeks = 8): array
    {
        $rows = DB::query()->fromSub($this->lines($store, now()->subWeeks($weeks), now()), 's')->whereColumn('gross', '>', 'refunded')
            ->selectRaw('DAYOFWEEK(at) - 1 as day, FLOOR(HOUR(at) / 3) as slot, COUNT(DISTINCT sale) as orders')->groupBy('day', 'slot')->get();

        $cells = array_fill(0, 7, array_fill(0, 8, 0));
        foreach ($rows as $row) {
            $cells[(int) $row->day][(int) $row->slot] = (int) $row->orders;
        }

        return ['total' => (int) $rows->sum('orders'), 'max' => (int) $rows->max('orders'), 'cells' => $cells];
    }

    /**
     * ยอดทั้งเดือนนี้ถ้าขายได้วันละเท่ากับ 28 วันที่ผ่านมา · null = ข้อมูลยังไม่พอ
     *
     * ต่ำสุดกับสูงสุดมาจากสัปดาห์ที่ขายได้น้อยที่สุดและมากที่สุดใน 4 สัปดาห์นั้น
     *
     * @return array{so_far: float, daily: float, days_left: int, expected: float, low: float, high: float, last_month: float}|null
     */
    public function monthForecast(VendorStore $store): ?array
    {
        $now = CarbonImmutable::now();
        $today = $now->startOfDay();
        $first = DB::query()->fromSub($this->lines($store, null, $now), 's')->min('at');
        if ($first === null || CarbonImmutable::parse($first)->gt($today->subDays(28))) {
            return null;
        }

        $weeks = array_fill(0, 4, 0.0);
        foreach ($this->daily($store, $today->subDays(28), $today->subSecond()) as $date => $day) {
            $weeks[min(3, intdiv((int) $today->subDays(28)->diffInDays(CarbonImmutable::parse($date)), 7))] += $day['net'];
        }
        if (array_sum($weeks) <= 0) {
            return null;
        }

        $month = $this->daily($store, $today->startOfMonth(), $now);
        $done = array_sum(array_column($month, 'net'));
        $todayNet = $month[$today->toDateString()]['net'] ?? 0.0;
        $left = (int) $today->diffInDays($today->endOfMonth()->startOfDay()) + 1;
        // วันนี้ยังไม่จบ → ใช้ค่าเฉลี่ยแทนยอดของวันนี้ เว้นแต่ขายได้เกินค่าเฉลี่ยไปแล้ว
        $project = fn (float $daily) => round($done - $todayNet + max($todayNet, $daily) + $daily * ($left - 1), 2);

        return [
            'so_far' => round($done, 2),
            'daily' => round(array_sum($weeks) / 28, 2),
            'days_left' => $left - 1,
            'expected' => $project(array_sum($weeks) / 28),
            'low' => $project(min($weeks) / 7),
            'high' => $project(max($weeks) / 7),
            'last_month' => round(array_sum(array_column($this->daily($store, $today->startOfMonth()->subMonth(), $today->startOfMonth()->subSecond()), 'net')), 2),
        ];
    }

    /**
     * วันใน 30 วันล่าสุดที่ยอดต่างจาก "วันเดียวกันของสัปดาห์" ก่อนหน้ามาก
     *
     * เทียบกับค่ากลางของวันเดียวกัน 8 สัปดาห์ก่อนหน้า (วันเสาร์เทียบวันเสาร์) · ร้านที่ขายวันละไม่กี่ออเดอร์แกว่งเป็นปกติ จึงไม่พูด
     *
     * @return array<int, array{date: CarbonImmutable, net: float, usual: float, up: bool}>
     */
    public function unusualDays(VendorStore $store): array
    {
        $today = CarbonImmutable::today();
        $days = $this->daily($store, $today->subDays(30 + 56), $today->subSecond());
        $first = $days === [] ? null : min(array_keys($days));
        $found = [];

        for ($i = 1; $i <= 30 && $first !== null; $i++) {
            $date = $today->subDays($i);
            $net = $orders = [];
            for ($week = 1; $week <= 8; $week++) {
                $key = $date->subWeeks($week)->toDateString();
                if ($key >= $first) {
                    $net[] = $days[$key]['net'] ?? 0.0;
                    $orders[] = $days[$key]['orders'] ?? 0;
                }
            }
            if (count($net) < 4 || self::median($orders) < 3) {
                continue;
            }
            $usual = self::median($net);
            $value = $days[$date->toDateString()]['net'] ?? 0.0;
            if ($usual > 0 && ($value >= $usual * 2 || $value <= $usual * 0.4)) {
                $found[] = ['date' => $date, 'net' => round($value, 2), 'usual' => round($usual, 2), 'up' => $value > $usual];
            }
        }
        usort($found, fn ($a, $b) => abs($b['net'] - $b['usual']) <=> abs($a['net'] - $a['usual']));

        return array_slice($found, 0, 6);
    }

    /**
     * จากคนเข้าร้านถึงได้รับของ — ทุกขั้นมีข้อมูลจริง (ไม่มีขั้นที่ระบบยังไม่ได้เก็บ)
     *
     * @return array<int, array{label: string, count: int|null, note: string}>
     */
    public function journey(VendorStore $store, Period $period): array
    {
        $orders = DB::table('orders')->whereNull('orders.deleted_at')->whereBetween('orders.created_at', [$period->from, $period->to])
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')->where('order_items.seller_id', $store->user_id)
            ->selectRaw("COUNT(DISTINCT orders.id) as placed, COUNT(DISTINCT CASE WHEN orders.payment_status IN ('paid', 'refunded') THEN orders.id END) as paid, COUNT(DISTINCT CASE WHEN order_items.status IN ('delivered', 'completed') THEN orders.id END) as received")
            ->first();

        return [
            ['label' => 'เข้าร้าน', 'count' => $this->visitors($store, $period)['total'], 'note' => 'คน นับใหม่ทุกวัน'],
            ['label' => 'สั่งซื้อ', 'count' => (int) $orders->placed, 'note' => 'ออเดอร์ รวมที่ยังไม่จ่าย'],
            ['label' => 'จ่ายเงินแล้ว', 'count' => (int) $orders->paid, 'note' => 'ออเดอร์'],
            ['label' => 'ได้รับของแล้ว', 'count' => (int) $orders->received, 'note' => 'ออเดอร์'],
        ];
    }

    /**
     * ยอดรายวัน (เฉพาะวันที่มียอด)
     *
     * @return array<string, array{net: float, orders: int}>
     */
    public function daily(VendorStore $store, CarbonInterface $from, CarbonInterface $to): array
    {
        return DB::query()->fromSub($this->lines($store, $from, $to), 's')
            ->selectRaw('DATE_FORMAT(at, \'%Y-%m-%d\') as day, SUM(gross - refunded) as net, COUNT(DISTINCT CASE WHEN gross > refunded THEN sale END) as orders')
            ->groupBy('day')->orderBy('day')->get()
            ->mapWithKeys(fn ($r) => [$r->day => ['net' => (float) $r->net, 'orders' => (int) $r->orders]])->all();
    }

    /** สถิติการเข้าชมของวันนี้ให้เป็นปัจจุบัน (คำนวณใหม่เมื่อเก่าเกิน 5 นาที) @return array<string, mixed> */
    public function today(VendorStore $store): array
    {
        return app(VendorAnalyticsService::class)->getRealTimeStats($store);
    }

    /** คนที่เคยซื้อออนไลน์: buyer, orders, spent, first_at, last_at */
    private function people(VendorStore $store, ?CarbonInterface $to = null): Builder
    {
        return DB::query()->fromSub($this->onlineLines($store, null, $to), 'o')->whereColumn('gross', '>', 'refunded')->whereNotNull('buyer')
            ->selectRaw('buyer, COUNT(DISTINCT sale) as orders, SUM(gross - refunded) as spent, MIN(at) as first_at, MAX(at) as last_at')->groupBy('buyer');
    }

    /** ออนไลน์ + หน้าร้าน ในรูปเดียวกัน: channel, at, sale, buyer, gross, refunded, earning */
    private function lines(VendorStore $store, ?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        $pos = DB::table('pos_transactions')->whereNull('deleted_at')->where('store_id', $store->id)->whereIn('status', ['completed', 'refunded'])
            ->when($from, fn ($q) => $q->where('transaction_date', '>=', $from))->when($to, fn ($q) => $q->where('transaction_date', '<=', $to))
            ->selectRaw("'pos' as channel, transaction_date as at, CONCAT('p', id) as sale, NULL as buyer, total_amount as gross, CASE WHEN status = 'refunded' THEN total_amount ELSE 0 END as refunded, CASE WHEN status = 'refunded' THEN 0 ELSE total_amount END as earning");

        return $this->onlineLines($store, $from, $to)->unionAll($pos);
    }

    private function onlineLines(VendorStore $store, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Builder
    {
        return $this->paidItems($store, $from, $to)->selectRaw("'online' as channel, COALESCE(orders.paid_at, orders.created_at) as at, CONCAT('o', orders.id) as sale, orders.user_id as buyer, order_items.total as gross, ".self::REFUNDED.' as refunded, '
            .'CASE WHEN order_items.total > 0 THEN order_items.seller_earning * (1 - '.self::REFUNDED.' / order_items.total) ELSE 0 END as earning');
    }

    private const REFUNDED = "(CASE WHEN orders.payment_status = 'refunded' THEN order_items.total ELSE LEAST(order_items.refunded_amount, order_items.total) END)";

    /** รายการสินค้าที่ขายได้ทั้งสองช่องทาง: sale, product_id, name, quantity (หักที่คืน), gross, refunded */
    private function productLines(VendorStore $store, CarbonInterface $from, CarbonInterface $to): Builder
    {
        $pos = DB::table('pos_transaction_items')->join('pos_transactions', 'pos_transactions.id', '=', 'pos_transaction_items.pos_transaction_id')
            ->whereNull('pos_transactions.deleted_at')->where('pos_transactions.store_id', $store->id)->where('pos_transactions.status', 'completed')
            ->whereBetween('pos_transactions.transaction_date', [$from, $to])
            ->selectRaw("CONCAT('p', pos_transactions.id) as sale, pos_transaction_items.product_id, pos_transaction_items.product_name as name, pos_transaction_items.quantity, pos_transaction_items.total as gross, 0 as refunded");

        return $this->paidItems($store, $from, $to)
            ->selectRaw("CONCAT('o', orders.id) as sale, order_items.product_id, order_items.product_name as name, CASE WHEN orders.payment_status = 'refunded' THEN 0 ELSE GREATEST(CAST(order_items.quantity AS SIGNED) - CAST(order_items.refunded_quantity AS SIGNED), 0) END as quantity, order_items.total as gross, ".self::REFUNDED.' as refunded')
            ->unionAll($pos);
    }

    /** รายการสินค้าของร้านในออเดอร์ที่จ่ายเงินแล้ว (รวมที่คืนทีหลัง) ตามเวลาที่จ่าย */
    private function paidItems(VendorStore $store, ?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        return DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.seller_id', $store->user_id)->whereNull('orders.deleted_at')->whereIn('orders.payment_status', ['paid', 'refunded'])
            // แถวเก่าที่ไม่ได้จดเวลาจ่ายใช้เวลาที่สั่งแทน
            ->when($from, fn ($q) => $q->whereRaw('COALESCE(orders.paid_at, orders.created_at) >= ?', [$from]))
            ->when($to, fn ($q) => $q->whereRaw('COALESCE(orders.paid_at, orders.created_at) <= ?', [$to]));
    }

    /** @param array<int, float|int> $values */
    private static function median(array $values): float
    {
        sort($values);
        $n = count($values);

        return $n === 0 ? 0.0 : (float) (($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)]) / 2);
    }
}
