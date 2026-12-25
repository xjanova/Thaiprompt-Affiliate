<?php

namespace App\Services\Eve;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Eve\Concerns\FormatsForPrompt;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 📈 ที่ปรึกษาร้านค้าของน้อง Eve — วิเคราะห์ยอดขายร้านของคนที่กำลังคุย แล้วบอกว่าควรทำอะไรก่อน
 *
 * เซิร์ฟเวอร์คำนวณตัวเลขและจัดลำดับ "สิ่งที่ควรทำ" ให้เสร็จ โมเดลมีหน้าที่เรียบเรียงเท่านั้น (ห้ามคิดเลขเอง)
 * ครอบคลุมร้าน e-commerce ขายหน้าร้าน (POS) และร้านตลาดไทยพร้อม · ใช้นิยามรายรับเดียวกับหน้าแดชบอร์ดของแต่ละร้าน
 *
 * 🔒 ความเป็นส่วนตัว:
 *   - ร้านเลือกจาก User ที่มาจาก Auth เท่านั้น ห้ามรับรหัสร้านจากข้อความ
 *   - ไม่ส่งชื่อหรือข้อมูลลูกค้าของร้าน มีแค่จำนวน
 *   - ข้อมูลตลาดเป็นยอดรวมทั้งหมวด และต้องมีร้านอื่นขายอย่างน้อย MARKET_MIN_SHOPS ร้าน ไม่งั้นเดาได้ว่าเป็นร้านไหน
 */
class EveShopAdvisor
{
    use FormatsForPrompt;

    /** ช่วงที่ใช้เทียบ (วัน): ช่วงล่าสุดเทียบกับช่วงก่อนหน้าที่ยาวเท่ากัน */
    private const DAYS = 30;

    /** ออเดอร์น้อยกว่านี้ ยังสรุปแนวโน้มไม่ได้ */
    private const ENOUGH_ORDERS = 10;

    /** ของจะหมดภายในกี่วัน (ตามอัตราขายจริง) ถึงเตือนให้เติม */
    private const RESTOCK_DAYS = 7;

    /** รายรับหลังหัก GP ของแต่ละช่องทาง (สูตรเดียวกับหน้าแดชบอร์ดของร้าน) */
    private const ONLINE_NET = 'COALESCE(SUM(i.seller_earning), 0)';

    private const FRESH_NET = 'COALESCE(SUM(o.seller_earning), 0)';

    private const MARKET_MIN_SHOPS = 3;

    private const MARKET_TTL = 3600;

    private const MAX_ADVICE = 4;

    /** อ่านสินค้าที่เปิดขายไม่เกินนี้ต่อร้าน */
    private const MAX_PRODUCTS = 1000;

    private const WEEKDAYS = ['จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์', 'อาทิตย์'];

    /**
     * @return array<int, string> ว่าง = ไม่มีร้านและไม่มีข้อมูลตลาด
     */
    public function lines(User $user): array
    {
        $lines = [];
        $store = VendorStore::currentFor($user);
        if ($store) {
            $lines = [...$lines, ...$this->part(fn () => $this->onlineShop($user, $store))];
        }
        $fresh = FreshMarketSeller::where('user_id', $user->id)->first();
        if ($fresh) {
            $lines = [...$lines, ...$this->part(fn () => $this->freshShop($fresh))];
        }
        if ($lines === [] && ! $store && ! $fresh) {
            $lines[] = 'ร้านของลูกค้า: ยังไม่มีร้าน จึงไม่มียอดขายให้วิเคราะห์';
        }

        // มีร้านแบบไหนดูตลาดแบบนั้น ยังไม่มีร้านดูได้ทั้งสองแบบ
        if ($store || ! $fresh) {
            $lines = [...$lines, ...$this->part(fn () => $this->market('online', 'ร้าน e-commerce', (int) $user->id))];
        }
        if ($fresh || ! $store) {
            $lines = [...$lines, ...$this->part(fn () => $this->market('fresh', 'ตลาดไทยพร้อม', (int) ($fresh->id ?? 0)))];
        }

        return $lines;
    }

    /**
     * ตัวเลขของรายงานเช้า: เมื่อวานขายได้เท่าไร และสินค้าไหนต้องเติม (นิยามเดียวกับที่น้อง Eve ตอบในแชท)
     *
     * @return array{orders: int, net: float, average: float, out: array<int, string>, low: array<int, string>}
     *
     * average = รายรับเฉลี่ยต่อวันของ 7 วันก่อนเมื่อวาน
     */
    public function yesterday(User $user, VendorStore|FreshMarketSeller $shop): array
    {
        $online = $shop instanceof VendorStore;
        [$sales, $sold, $products] = $online ? $this->onlineData($user) : $this->freshData($shop);
        $at = $online ? 'o.created_at' : 'o.completed_at';
        $sum = fn ($from, $to) => $sales()
            ->where($at, '>=', $from)
            ->where($at, '<', $to)
            ->selectRaw('COUNT(DISTINCT o.id) as orders, '.($online ? self::ONLINE_NET : self::FRESH_NET).' as net')
            ->first();

        $day = $sum(today()->subDay(), today());
        $week = $sum(today()->subDays(8), today()->subDay());
        [$out, $low] = $this->stockIssues($sold->keyBy('id'), $products);

        return [
            'orders' => (int) $day->orders,
            'net' => (float) $day->net,
            'average' => round((float) $week->net / 7, 2),
            'out' => $out->map(fn ($p) => $this->name($p))->values()->all(),
            'low' => $low->map(fn ($p) => $this->name($p)." เหลือ {$p->stock}")->values()->all(),
        ];
    }

    // =====================================================================
    // ร้านแต่ละแบบ
    // =====================================================================

    /**
     * ยอดขายและสินค้าของร้าน e-commerce
     *
     * @return array{0: callable(): Builder, 1: Collection<int, object>, 2: Collection<int, object>} [รายการขาย, ยอดรายสินค้า, สินค้าที่เปิดขาย]
     */
    private function onlineData(User $user): array
    {
        // เงื่อนไขเดียวกับแดชบอร์ดผู้ขาย: ออเดอร์ชำระแล้ว นับตามวันที่สั่ง รายรับ = seller_earning
        $sales = fn (): Builder => DB::table('order_items as i')
            ->join('orders as o', 'o.id', '=', 'i.order_id')
            ->whereNull('o.deleted_at')
            ->where('i.seller_id', $user->id)
            ->where('o.payment_status', 'paid');

        $sold = $sales()
            ->leftJoin('products as p', 'p.id', '=', 'i.product_id')
            ->where('o.created_at', '>=', $this->previousFrom())
            // ขายเป็นตัวเลือกย่อย (สี/ไซส์) → นับรวมที่สินค้าหลัก
            ->selectRaw('COALESCE(p.parent_product_id, i.product_id) as id, MAX(i.product_name) as name')
            ->selectRaw('SUM(CASE WHEN o.created_at >= ? THEN i.quantity ELSE 0 END) as now_qty', [$this->currentFrom()])
            ->selectRaw('SUM(CASE WHEN o.created_at < ? THEN i.quantity ELSE 0 END) as old_qty', [$this->currentFrom()])
            ->groupByRaw('COALESCE(p.parent_product_id, i.product_id)')
            ->get();

        $products = DB::table('products')
            ->where('seller_id', $user->id)
            ->whereNull('deleted_at')
            ->whereNull('parent_product_id')
            ->where('is_active', true)
            ->orderByDesc('view_count')
            ->limit(self::MAX_PRODUCTS)
            ->get(['id', 'name', 'price', 'cost_price', 'stock_quantity', 'track_inventory', 'has_variants', 'view_count', 'rating_average', 'rating_count', 'created_at'])
            ->map(fn ($p) => (object) [
                'id' => (int) $p->id,
                'name' => $p->name,
                // สินค้ามีตัวเลือกย่อย สต็อกอยู่ที่ตัวเลือก ใช้ตัวเลขของสินค้าหลักไม่ได้
                'stock' => $p->track_inventory && ! $p->has_variants ? (int) $p->stock_quantity : null,
                'loss' => (float) $p->cost_price > 0 && (float) $p->price <= (float) $p->cost_price,
                'views' => (int) $p->view_count,
                'rating' => (int) $p->rating_count >= 3 ? (float) $p->rating_average : null,
                'created_at' => $p->created_at,
            ]);

        return [$sales, $sold, $products];
    }

    /** @return array<int, string> */
    private function onlineShop(User $user, VendorStore $store): array
    {
        [$sales, $sold, $products] = $this->onlineData($user);

        return [
            ...$this->report(
                'ร้าน e-commerce "'.($this->safeText($store->store_name) ?: 'ยังไม่ตั้งชื่อ').'"',
                $sales, 'o.created_at', self::ONLINE_NET, 'o.user_id', $sold, $products
            ),
            ...$this->part(fn () => $this->posLines($store)),
        ];
    }

    /**
     * ยอดขายและสินค้าของร้านตลาดไทยพร้อม
     *
     * @return array{0: callable(): Builder, 1: Collection<int, object>, 2: Collection<int, object>} [รายการขาย, ยอดรายสินค้า, สินค้าที่เปิดขาย]
     */
    private function freshData(FreshMarketSeller $shop): array
    {
        // เงื่อนไขเดียวกับหน้ารายได้ร้านตลาดไทยพร้อม: ออเดอร์สำเร็จ นับตามวันที่สำเร็จ
        $sales = fn (): Builder => DB::table('fresh_market_orders as o')
            ->whereNull('o.deleted_at')
            ->where('o.seller_id', $shop->id)
            ->where('o.order_status', FreshMarketOrder::STATUS_COMPLETED);

        $sold = $sales()
            ->leftJoin('fresh_market_order_items as i', 'i.order_id', '=', 'o.id')   // ออเดอร์รุ่นเก่าไม่มีรายการย่อย ใช้ค่าบนออเดอร์
            ->leftJoin('fresh_market_listings as l', 'l.id', '=', 'o.listing_id')
            ->where('o.completed_at', '>=', $this->previousFrom())
            ->selectRaw('COALESCE(i.listing_id, o.listing_id) as id, MAX(COALESCE(i.title, l.title)) as name')
            ->selectRaw('SUM(CASE WHEN o.completed_at >= ? THEN COALESCE(i.quantity, o.quantity) ELSE 0 END) as now_qty', [$this->currentFrom()])
            ->selectRaw('SUM(CASE WHEN o.completed_at < ? THEN COALESCE(i.quantity, o.quantity) ELSE 0 END) as old_qty', [$this->currentFrom()])
            ->groupByRaw('COALESCE(i.listing_id, o.listing_id)')
            ->get();

        $products = DB::table('fresh_market_listings')
            ->where('seller_id', $shop->id)
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->where('is_available', true)
            ->orderByDesc('view_count')
            ->limit(self::MAX_PRODUCTS)
            ->get(['id', 'title', 'quantity_available', 'track_stock', 'view_count', 'created_at'])
            ->map(fn ($l) => (object) [
                'id' => (int) $l->id,
                'name' => $l->title,
                'stock' => $l->track_stock ? (int) $l->quantity_available : null,
                'loss' => false,
                'views' => (int) $l->view_count,
                'rating' => null,
                'created_at' => $l->created_at,
            ]);

        return [$sales, $sold, $products];
    }

    /** @return array<int, string> */
    private function freshShop(FreshMarketSeller $shop): array
    {
        [$sales, $sold, $products] = $this->freshData($shop);

        $extra = [];
        $recent = DB::table('fresh_market_orders as o')
            ->whereNull('o.deleted_at')
            ->where('o.seller_id', $shop->id)
            ->where('o.created_at', '>=', $this->currentFrom())
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN o.order_status = 'cancelled' AND o.cancelled_by = 'seller' THEN 1 ELSE 0 END) as by_shop")
            ->first();
        if ((int) $recent->total >= 5 && $recent->by_shop / $recent->total >= 0.1) {
            $extra[] = "ร้านยกเลิกออเดอร์เอง {$recent->by_shop} จาก {$recent->total} ออเดอร์ ใน ".self::DAYS.' วัน: ปิดขายของที่หมดทันที และรับเท่าที่ทำทัน';
        }

        return $this->report(
            'ร้านตลาดไทยพร้อม "'.($this->safeText($shop->shop_name) ?: 'ยังไม่ตั้งชื่อ').'"',
            $sales, 'o.completed_at', self::FRESH_NET, 'o.buyer_id', $sold, $products, $extra
        );
    }

    /** @return array<int, string> */
    private function posLines(VendorStore $store): array
    {
        $row = DB::table('pos_transactions')
            ->where('store_id', $store->id)
            ->whereNull('deleted_at')
            ->where('status', 'completed')
            ->where('transaction_date', '>=', $this->previousFrom())
            ->selectRaw('SUM(CASE WHEN transaction_date >= ? THEN 1 ELSE 0 END) as bills', [$this->currentFrom()])
            ->selectRaw('SUM(CASE WHEN transaction_date >= ? THEN total_amount ELSE 0 END) as now_total', [$this->currentFrom()])
            ->selectRaw('SUM(CASE WHEN transaction_date < ? THEN total_amount ELSE 0 END) as old_total', [$this->currentFrom()])
            ->first();

        return (int) $row->bills === 0 ? [] : [
            '- ขายหน้าร้าน (POS) '.self::DAYS." วันล่าสุด: {$row->bills} บิล ".$this->baht($row->now_total)
                .$this->change((float) $row->now_total, (float) $row->old_total).' (นับแยกจากยอดออนไลน์)',
        ];
    }

    // =====================================================================
    // สรุปและคำแนะนำ
    // =====================================================================

    /**
     * @param  callable(): Builder  $sales  รายการขายที่นับเป็นรายได้ของร้านนี้
     * @param  string  $at  คอลัมน์เวลาที่ใช้นับยอด
     * @param  string  $net  สูตรรายรับหลังหัก GP
     * @param  Collection<int, object>  $sold  ยอดขายรายสินค้า (id, name, now_qty, old_qty)
     * @param  Collection<int, object>  $products  สินค้าที่เปิดขายอยู่
     * @param  array<int, string>  $extra  คำแนะนำเฉพาะร้านแบบนี้
     * @return array<int, string>
     */
    private function report(string $title, callable $sales, string $at, string $net, string $buyer, Collection $sold, Collection $products, array $extra = []): array
    {
        $sum = fn ($from, $to = null) => $sales()
            ->where($at, '>=', $from)
            ->when($to, fn ($q) => $q->where($at, '<', $to))
            ->selectRaw("COUNT(DISTINCT o.id) as orders, {$net} as net, COUNT(DISTINCT {$buyer}) as buyers")
            ->first();

        $now = $sum($this->currentFrom());
        $old = $sum($this->previousFrom(), $this->currentFrom());
        $today = $sum(today());
        $month = $sum(now()->startOfMonth());
        $lastMonth = $sum(now()->startOfMonth()->subMonth(), now()->startOfMonth());

        $lines = [
            $title.' (รายรับหลังหัก GP แต่ยังไม่หักต้นทุนสินค้า จึงไม่ใช่กำไร นับเฉพาะออเดอร์ที่ชำระหรือสำเร็จแล้ว)',
            "- วันนี้ {$today->orders} ออเดอร์ ".$this->baht($today->net)
                ." · เดือนนี้ {$month->orders} ออเดอร์ ".$this->baht($month->net)
                ." · เดือนที่แล้วทั้งเดือน {$lastMonth->orders} ออเดอร์ ".$this->baht($lastMonth->net),
            '- '.self::DAYS." วันล่าสุด: {$now->orders} ออเดอร์ ".$this->baht($now->net).$this->change((float) $now->net, (float) $old->net)
                .($now->orders > 0 ? ' · เฉลี่ยต่อออเดอร์ '.$this->baht($now->net / $now->orders)." · ลูกค้า {$now->buyers} คน" : ''),
        ];

        $best = $sold->where('now_qty', '>', 0)->sortByDesc('now_qty')->take(3);
        if ($best->isNotEmpty()) {
            $lines[] = '- ขายดีสุด '.self::DAYS.' วัน: '.$best->map(fn ($s) => $this->name($s).' '.(int) $s->now_qty.' ชิ้น (ช่วงก่อน '.(int) $s->old_qty.')')->implode(', ');
        }
        if ($now->orders >= self::ENOUGH_ORDERS) {
            $lines[] = $this->busyLine($sales, $at);
        } else {
            $lines[] = '- ออเดอร์ช่วงนี้ยังน้อย สรุปแนวโน้มไม่ได้ ให้บอกลูกค้าตรงๆ ว่าตัวเลขเป็นแค่ข้อสังเกต';
        }

        $advice = $this->advice($sold, $products, $extra);
        $lines[] = $advice === []
            ? '- ไม่พบเรื่องเร่งด่วนจากข้อมูลร้าน'
            : '- ควรทำก่อน (เรียงตามความสำคัญ): '.implode(' | ', array_map(fn (int $i, string $a) => ($i + 1).') '.$a, array_keys($advice), $advice));

        return $lines;
    }

    /**
     * สิ่งที่ควรทำ เรียงจากเรื่องที่ทำให้เสียยอดขายทันทีไปหาเรื่องที่ค่อยปรับ
     *
     * @param  Collection<int, object>  $sold
     * @param  Collection<int, object>  $products
     * @param  array<int, string>  $extra
     * @return array<int, string>
     */
    private function advice(Collection $sold, Collection $products, array $extra): array
    {
        if ($products->isEmpty()) {
            return ['ยังไม่มีสินค้าเปิดขาย: ลงสินค้าตัวแรกก่อน'];
        }

        $sold = $sold->keyBy('id');
        $soldNow = fn (object $p): int => (int) ($sold->get($p->id)->now_qty ?? 0);
        $names = fn (Collection $list): string => $list->take(3)->map(fn ($p) => $this->name($p))->implode(', ')
            .($list->count() > 3 ? ' และอีก '.($list->count() - 3).' รายการ' : '');

        [$out, $low] = $this->stockIssues($sold, $products);
        $falling = $sold
            ->filter(fn ($s) => (int) $s->old_qty >= 5 && (int) $s->now_qty <= $s->old_qty / 2 && $products->contains('id', (int) $s->id) && ! $out->contains('id', (int) $s->id))
            ->sortByDesc(fn ($s) => $s->old_qty - $s->now_qty);
        // ลงขายมาทั้งช่วงแล้วยังไม่มีใครซื้อ: มีคนดู = ติดที่ราคา/รูป/รีวิว · ไม่มีคนดู = คนยังไม่เห็น
        $unsold = $products->filter(fn ($p) => $soldNow($p) === 0 && $p->created_at !== null && $p->created_at < $this->currentFrom()->toDateTimeString());
        $seen = $unsold->filter(fn ($p) => $p->views >= 30)->sortByDesc('views');
        $loss = $products->where('loss', true);
        $poor = $products->filter(fn ($p) => $p->rating !== null && $p->rating < 4)->sortBy('rating');

        return array_slice(array_values(array_filter([
            $out->isNotEmpty() ? 'เติมสต็อกด่วน ขายได้แต่ของหมดแล้ว: '.$names($out) : null,
            $loss->isNotEmpty() ? 'ราคาขายไม่เกินต้นทุนที่กรอกไว้ ตรวจราคาใหม่: '.$names($loss) : null,
            $low->isNotEmpty() ? 'ของจะหมดใน '.self::RESTOCK_DAYS.' วันตามอัตราขายตอนนี้: '
                .$low->take(3)->map(fn ($p) => $this->name($p)." เหลือ {$p->stock} ขาย {$soldNow($p)} ชิ้นใน ".self::DAYS.' วัน')->implode(', ') : null,
            ...$extra,
            $poor->isNotEmpty() ? 'คะแนนรีวิวต่ำกว่า 4 อ่านรีวิวแล้วแก้ต้นเหตุก่อนโปรโมต: '.$names($poor) : null,
            $falling->isNotEmpty() ? 'ยอดตกเกินครึ่ง ตรวจราคา รูป และสต็อก: '
                .$falling->take(3)->map(fn ($s) => $this->name($s).' จาก '.(int) $s->old_qty.' เหลือ '.(int) $s->now_qty.' ชิ้น')->implode(', ') : null,
            $seen->isNotEmpty() ? 'มีคนดูแต่ไม่มีคนซื้อใน '.self::DAYS.' วัน ลองปรับรูปแรก ราคา หรือคูปอง: '
                .$seen->take(3)->map(fn ($p) => $this->name($p)." (ดูสะสม {$p->views})")->implode(', ') : null,
            $unsold->count() > $seen->count() ? 'ไม่มียอดขายและคนยังเห็นน้อย '.($unsold->count() - $seen->count()).' รายการ: ปรับชื่อให้ตรงคำที่คนค้น แล้วแชร์หรือโปรโมตทีละตัว' : null,
        ])), 0, self::MAX_ADVICE);
    }

    /**
     * สินค้าที่ขายได้จริงแต่ของหมดแล้ว และที่จะหมดในไม่กี่วันตามอัตราขาย (ขายดีสุดมาก่อน)
     *
     * @param  Collection<int, object>  $sold  ยอดรายสินค้า มีรหัสสินค้าเป็นกุญแจ
     * @param  Collection<int, object>  $products
     * @return array{0: Collection<int, object>, 1: Collection<int, object>} [หมดแล้ว, ใกล้หมด]
     */
    private function stockIssues(Collection $sold, Collection $products): array
    {
        $soldNow = fn (object $p): int => (int) ($sold->get($p->id)->now_qty ?? 0);
        $tracked = $products->filter(fn ($p) => $p->stock !== null && $soldNow($p) > 0)->sortByDesc($soldNow);

        return [
            $tracked->filter(fn ($p) => $p->stock <= 0),
            $tracked->filter(fn ($p) => $p->stock > 0 && $p->stock / ($soldNow($p) / self::DAYS) <= self::RESTOCK_DAYS),
        ];
    }

    /**
     * วันและช่วงเวลาที่ลูกค้าซื้อมากที่สุด (ดูเฉพาะเมื่อออเดอร์มากพอ)
     *
     * @param  callable(): Builder  $sales
     */
    private function busyLine(callable $sales, string $at): string
    {
        $recent = fn (): Builder => $sales()->where($at, '>=', $this->currentFrom());
        // ใช้เวลาที่ลูกค้าสั่ง ไม่ใช่เวลาที่ออเดอร์สำเร็จ
        $day = $recent()->selectRaw('WEEKDAY(o.created_at) as d, COUNT(DISTINCT o.id) as c')->groupBy('d')->orderByDesc('c')->first();
        $slot = $recent()->selectRaw('FLOOR(HOUR(o.created_at) / 3) as h, COUNT(DISTINCT o.id) as c')->groupBy('h')->orderByDesc('c')->first();
        $from = (int) $slot->h * 3;

        return sprintf(
            '- ลูกค้าสั่งมากสุดวัน%s (%d ออเดอร์) และช่วง %02d:00-%02d:00 น. (%d ออเดอร์)',
            self::WEEKDAYS[(int) $day->d], $day->c, $from, $from + 3, $slot->c
        );
    }

    // =====================================================================
    // ตลาดรวม
    // =====================================================================

    /**
     * หมวดที่ขายดีในตลาดรวม ไม่นับร้านของเขาเอง และไม่ระบุว่าเป็นร้านไหน
     *
     * @param  int  $ownShop  รหัสร้านของเขาในช่องทางนี้ (0 = ไม่มีร้าน)
     * @return array<int, string>
     */
    private function market(string $channel, string $label, int $ownShop): array
    {
        $since = $this->previousFrom();
        $current = $this->currentFrom();
        $rows = Cache::remember('eve:market:'.$channel, self::MARKET_TTL, function () use ($channel, $since, $current): array {
            [$query, $at, $qty, $seller] = $channel === 'online'
                ? [
                    DB::table('order_items as i')
                        ->join('orders as o', 'o.id', '=', 'i.order_id')
                        ->join('products as p', 'p.id', '=', 'i.product_id')
                        ->join('product_categories as c', 'c.id', '=', 'p.category_id')
                        ->where('o.payment_status', 'paid'),
                    'o.created_at', 'i.quantity', 'i.seller_id',
                ]
                : [
                    DB::table('fresh_market_orders as o')
                        ->leftJoin('fresh_market_order_items as i', 'i.order_id', '=', 'o.id')
                        ->join('fresh_market_listings as p', 'p.id', '=', DB::raw('COALESCE(i.listing_id, o.listing_id)'))
                        ->join('fresh_market_categories as c', 'c.id', '=', 'p.category_id')
                        ->where('o.order_status', FreshMarketOrder::STATUS_COMPLETED),
                    'o.completed_at', 'COALESCE(i.quantity, o.quantity)', 'o.seller_id',
                ];

            return $query->whereNull('o.deleted_at')
                ->where($at, '>=', $since)
                ->selectRaw("c.id as category, MAX(c.name) as name, {$seller} as seller")
                ->selectRaw("SUM(CASE WHEN {$at} >= ? THEN {$qty} ELSE 0 END) as now_qty", [$current])
                ->selectRaw("SUM(CASE WHEN {$at} < ? THEN {$qty} ELSE 0 END) as old_qty", [$current])
                ->groupBy('c.id', $seller)
                ->get()
                ->map(fn ($r) => (array) $r)
                ->all();
        });

        $top = collect($rows)
            ->filter(fn (array $r) => (int) $r['seller'] !== $ownShop && (int) $r['now_qty'] > 0)
            ->groupBy('category')
            ->filter(fn (Collection $g) => $g->count() >= self::MARKET_MIN_SHOPS)
            ->map(fn (Collection $g) => ['name' => $g->first()['name'], 'now' => (int) $g->sum('now_qty'), 'old' => (int) $g->sum('old_qty')])
            ->sortByDesc('now')
            ->take(3);

        return $top->isEmpty()
            ? ["ภาพรวม{$label}: ข้อมูลตลาดยังน้อยเกินกว่าจะบอกว่าหมวดไหนขายดี ห้ามเดา"]
            : ["ภาพรวม{$label} (ร้านอื่นรวมกัน ".self::DAYS.' วัน) หมวดขายดี: '
                .$top->map(fn (array $c) => $this->safeText($c['name'], 40).' '.number_format($c['now']).' ชิ้น'.$this->change($c['now'], $c['old']))->implode(', ')];
    }

    // =====================================================================
    // ตัวช่วย
    // =====================================================================

    /**
     * ส่วนใดส่วนหนึ่งพัง ส่วนอื่นต้องยังตอบได้
     *
     * @param  callable(): array<int, string>  $build
     * @return array<int, string>
     */
    private function part(callable $build): array
    {
        try {
            return $build();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private function currentFrom(): \Illuminate\Support\Carbon
    {
        return today()->subDays(self::DAYS - 1);
    }

    private function previousFrom(): \Illuminate\Support\Carbon
    {
        return today()->subDays(self::DAYS * 2 - 1);
    }

    /** ชื่อสินค้าเป็นข้อความที่คนพิมพ์เอง จึงล้างและใส่เครื่องหมายคำพูดเสมอ */
    private function name(object $row): string
    {
        return '"'.($this->safeText($row->name, 45) ?: 'ไม่มีชื่อ').'"';
    }

    /** เทียบกับช่วงก่อนหน้าที่ยาวเท่ากัน */
    private function change(float $now, float $old): string
    {
        if ($old <= 0) {
            return $now > 0 ? ' (ช่วงก่อนหน้าไม่มียอด)' : '';
        }
        $percent = (int) round(($now - $old) / $old * 100);

        return match (true) {
            $percent > 0 => " (เพิ่มขึ้น {$percent}% จาก ".self::DAYS.' วันก่อนหน้า)',
            $percent < 0 => ' (ลดลง '.abs($percent).'% จาก '.self::DAYS.' วันก่อนหน้า)',
            default => ' (เท่ากับ '.self::DAYS.' วันก่อนหน้า)',
        };
    }
}
