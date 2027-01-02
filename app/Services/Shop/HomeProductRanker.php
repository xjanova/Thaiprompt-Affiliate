<?php

namespace App\Services\Shop;

use App\Models\Product;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use App\Services\ThaiAmphoeLocator;
use App\Services\ZoneSuggestionService;
use App\Support\HomeRankSettings;
use App\Support\ThaiProvinces;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * จัดอันดับสินค้าแนะนำบนหน้าแรก
 *
 * คะแนนรวม = ค่าเฉลี่ยถ่วงน้ำหนักของ 5 ด้าน (แต่ละด้าน 0-1) น้ำหนักตั้งที่หลังบ้าน
 *   popular  ผู้ซื้อ + ผู้เปิดดู + คนเก็บเป็นรายการโปรด (นับคน ไม่นับครั้ง กันการปั่น)
 *   rating   ดาวเฉลี่ยถ่วงด้วยจำนวนรีวิว · reviews จำนวนรีวิว
 *   near     ระยะลูกค้าถึงร้าน · interest หมวดที่ลูกค้าคนนี้สนใจ
 * ไม่รู้ตำแหน่ง/ไม่มีประวัติ = ตัดด้านนั้นออกจากตัวหาร ไม่ใช่ให้ศูนย์
 *
 * หลังเรียงแล้วจำกัดจำนวนต่อร้าน และกันที่ไว้ให้สินค้าใหม่ ไม่ให้ของเดิมครองแถวตลอด
 *
 * 🔒 ตำแหน่งลูกค้าใช้คำนวณครั้งนี้เท่านั้น ไม่บันทึกลงฐานข้อมูล แคช หรือ log
 *
 * @phpstan-type Item array{id:int, category:int, shop:string, popular:float, rating:float, reviews:float, lat:?float, lng:?float, new:bool, buyers:int, viewers:int, stars:float, review_count:int}
 */
class HomeProductRanker
{
    /** จำนวนสินค้าในแถวหน้าแรก */
    public const RAIL = 12;

    private const POOL_KEY = 'home_rank_pool_v1';

    private const GUEST_KEY = 'home_rank_guest_v1';

    private const POOL_SECONDS = 600;

    private const POOL_LIMIT = 5000;

    /** รีวิวสมมติที่ใช้ถ่วงดาว: เหมือนทุกชิ้นเริ่มด้วย 5 รีวิว 4 ดาว */
    private const PRIOR_REVIEWS = 5;

    private const PRIOR_STARS = 4.0;

    /** น้ำหนักของสิ่งที่ลูกค้าทำ */
    private const ACTIONS = ['bought' => 5, 'cart' => 3, 'favorite' => 3, 'like' => 2, 'view' => 1];

    /** หมวดพี่น้อง (แม่เดียวกัน) ได้กี่ส่วนของหมวดที่สนใจตรง ๆ */
    private const SIBLING = 0.4;

    public function __construct(
        private readonly ThaiAmphoeLocator $locator,
        private readonly ZoneSuggestionService $zones,
    ) {}

    /**
     * สินค้าแนะนำของลูกค้าคนนี้ พร้อมขายจริง ณ ตอนนี้ แต่ละชิ้นมี home_reason (ป้ายเหตุผล) ติดไปด้วย
     *
     * @param  array{0: float, 1: float}|null  $point
     * @return Collection<int, Product>
     */
    public function picks(?User $user, ?string $sessionId, #[\SensitiveParameter] ?array $point = null): Collection
    {
        // ผู้เยี่ยมชมใหม่ที่ไม่รู้ทั้งตำแหน่งและความสนใจ เห็นแถวเดียวกันทุกคน จึงใช้ผลร่วมกันได้
        $isNew = ! $user && ! $point && ! ($sessionId && DB::table('product_views')->where('session_id', $sessionId)->exists());
        if ($isNew) {
            return Cache::remember(self::GUEST_KEY, 300, fn () => $this->choose(null, null, null));
        }

        return $this->choose($user, $sessionId, $point);
    }

    /**
     * @param  array{0: float, 1: float}|null  $point
     * @return Collection<int, Product>
     */
    private function choose(?User $user, ?string $sessionId, #[\SensitiveParameter] ?array $point): Collection
    {
        // เผื่อไว้ครึ่งแถว: ชิ้นที่เพิ่งหมด/ถูกซ่อนหลังคำนวณจะถูกข้ามไป
        $ranked = collect($this->rank($user, $sessionId, $point)['items'])->take(self::RAIL + 6)->keyBy('id');
        $products = Product::with(['category', 'mlmProductPv'])
            ->publicVisible()->inStock()
            ->whereIn('id', $ranked->keys())
            ->get()->keyBy('id');

        return $ranked->keys()
            ->map(fn (int $id) => $products->get($id)?->setAttribute('home_reason', $ranked[$id]['reason']))
            ->filter()->take(self::RAIL)->values();
    }

    /**
     * อันดับเต็มพร้อมคะแนนรายด้าน (หลังบ้านใช้อธิบายว่าทำไมชิ้นนี้อยู่ตรงนี้)
     *
     * @param  array{0: float, 1: float}|null  $point
     * @return array{items: array<int, array<string, mixed>>, located: bool, interests: array<int, float>}
     */
    public function rank(?User $user, ?string $sessionId, #[\SensitiveParameter] ?array $point = null): array
    {
        $set = HomeRankSettings::all();
        $point ??= $user ? $this->addressPoint($user) : null;
        $interests = $this->interests($user, $sessionId, $set['window_days']);

        $weights = array_intersect_key($set, HomeRankSettings::SIGNALS);
        if (! $point) {
            $weights['near'] = 0;
        }
        if (! $interests) {
            $weights['interest'] = 0;
        }
        $total = max(1, array_sum($weights));

        $rows = [];
        foreach ($this->pool()['items'] as $item) {
            $km = $point && $item['lat'] !== null
                ? DeliveryFeeCalculator::haversineKm($point[0], $point[1], $item['lat'], $item['lng'])
                : null;
            $parts = [
                'popular' => $item['popular'],
                'rating' => $item['rating'],
                'reviews' => $item['reviews'],
                'near' => $km === null ? 0.0 : exp(-$km / $set['near_km']),
                'interest' => $interests[$item['category']] ?? 0.0,
            ];
            $score = 0.0;
            foreach ($parts as $key => $value) {
                $score += $value * $weights[$key] / $total;
            }
            $rows[] = ['score' => $score, 'parts' => $parts, 'km' => $km] + $item;
        }

        // คะแนนเท่ากัน = ของใหม่กว่าขึ้นก่อน (ลำดับคงที่ ไม่สลับไปมาทุกครั้งที่รีเฟรช)
        usort($rows, fn (array $a, array $b) => [$b['score'], $b['id']] <=> [$a['score'], $a['id']]);

        $rows = $this->arrange($rows, $set);
        foreach ($rows as &$row) {
            $row['reason'] = $this->reason($row, $set['near_km']);
        }

        return ['items' => $rows, 'located' => $point !== null, 'interests' => $interests];
    }

    /**
     * ข้อมูลกลางที่เหมือนกันทุกคน (แคช 10 นาที)
     *
     * @return array{at: string, items: array<int, Item>}
     */
    public function pool(): array
    {
        return Cache::remember(self::POOL_KEY, self::POOL_SECONDS, fn () => $this->build());
    }

    public function forget(): void
    {
        Cache::forget(self::POOL_KEY);
        Cache::forget(self::GUEST_KEY);
    }

    /**
     * @return array{at: string, items: array<int, Item>}
     */
    private function build(): array
    {
        $set = HomeRankSettings::all();
        $since = now()->subDays($set['window_days']);

        $products = self::withRealImage(Product::query()->publicVisible()->inStock()->mainRows())
            ->orderByDesc('sales_count')->orderByDesc('published_at')
            ->limit(self::POOL_LIMIT)
            ->toBase()
            ->get(['id', 'seller_id', 'store_id', 'category_id', 'is_affiliate', 'is_virtual', 'sales_count', 'favorites_count', 'rating_average', 'rating_count', 'published_at']);

        $buyers = $this->people($this->sales($since), 'orders.user_id', 'orders.created_at');
        $viewers = $this->people(
            DB::table('product_views')->join('products as p', 'p.id', '=', 'product_views.product_id')->where('product_views.created_at', '>=', $since),
            "COALESCE(CONCAT('u', product_views.user_id), product_views.session_id)",
            'product_views.created_at',
        );
        $places = $this->shopPlaces($products);

        $heat = [];
        foreach ($products as $p) {
            // ยอดขายสะสมใส่แค่เล็กน้อย: ของที่เคยขายดีเมื่อปีก่อนต้องไม่ชนะของที่ขายดีตอนนี้
            $heat[$p->id] = 5 * ($buyers[$p->id]['heat'] ?? 0) + ($viewers[$p->id]['heat'] ?? 0)
                + 2 * (int) $p->favorites_count + 0.2 * max(0, (int) $p->sales_count);
        }
        $maxHeat = log1p(max([0, ...$heat]));
        $maxReviews = log1p(max(0, (int) $products->max('rating_count')));
        $newSince = now()->subDays($set['new_days']);

        $items = [];
        foreach ($products as $p) {
            $reviews = max(0, (int) $p->rating_count);
            $stars = (float) $p->rating_average;
            $fair = (self::PRIOR_REVIEWS * self::PRIOR_STARS + $reviews * $stars) / (self::PRIOR_REVIEWS + $reviews);
            // ของส่งจาก Lazada และสินค้าดิจิทัลไม่มีหน้าร้านใกล้ใคร
            $place = $p->is_affiliate || $p->is_virtual ? null : ($places['store'][$p->store_id] ?? $places['seller'][$p->seller_id] ?? null);

            $items[] = [
                'id' => (int) $p->id,
                'category' => (int) $p->category_id,
                // สินค้าลิงก์ทุกชิ้นอยู่ใต้ผู้ขายเดียว จึงกระจายตามหมวดแทน
                'shop' => $p->is_affiliate ? 'link-'.$p->category_id : 'shop-'.$p->seller_id,
                'popular' => $maxHeat > 0 ? log1p($heat[$p->id]) / $maxHeat : 0.0,
                'rating' => max(0.0, min(1.0, ($fair - 1) / 4)),
                'reviews' => $maxReviews > 0 ? log1p($reviews) / $maxReviews : 0.0,
                'lat' => $place[0] ?? null,
                'lng' => $place[1] ?? null,
                'new' => Carbon::parse($p->published_at)->gte($newSince),
                'buyers' => $buyers[$p->id]['people'] ?? 0,
                'viewers' => $viewers[$p->id]['people'] ?? 0,
                'stars' => $stars,
                'review_count' => $reviews,
            ];
        }

        return ['at' => now()->toIso8601String(), 'items' => $items];
    }

    /**
     * รายการขายจริง: จ่ายแล้ว ไม่ยกเลิก/คืนเงิน และไม่ใช่ร้านซื้อของตัวเอง
     */
    private function sales(Carbon $since): \Illuminate\Database\Query\Builder
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products as p', 'p.id', '=', 'order_items.product_id')
            ->where('orders.created_at', '>=', $since)
            ->where('orders.payment_status', 'paid')
            ->whereNull('orders.deleted_at')
            ->whereNotIn('orders.status', ['cancelled', 'refunded'])
            ->whereNotIn('order_items.status', ['cancelled', 'refunded'])
            ->whereColumn('orders.user_id', '!=', 'order_items.seller_id');
    }

    /**
     * นับคนต่อสินค้า (ตัวเลือกสี/ขนาดรวมเข้าสินค้าหลัก) · 7 วันล่าสุดนับสองเท่า
     *
     * @return array<int, array{people: int, heat: int}>
     */
    private function people(\Illuminate\Database\Query\Builder $query, string $who, string $when): array
    {
        return $query
            ->selectRaw("COALESCE(p.parent_product_id, p.id) as pid, COUNT(DISTINCT {$who}) as people, COUNT(DISTINCT CASE WHEN {$when} >= ? THEN {$who} END) as recent", [now()->subDays(7)])
            ->groupByRaw('COALESCE(p.parent_product_id, p.id)')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->pid => ['people' => (int) $r->people, 'heat' => (int) $r->people + (int) $r->recent]])
            ->all();
    }

    /**
     * พิกัดร้าน: หมุดจุดรับของ → จุดกลางอำเภอของร้าน → ไม่รู้ (ไม่เดาจากจังหวัด)
     *
     * @return array{store: array<int, array{0: float, 1: float}>, seller: array<int, array{0: float, 1: float}>}
     */
    private function shopPlaces(Collection $products): array
    {
        $own = $products->where('is_affiliate', 0);
        $centers = $this->zones->centers();
        $out = ['store' => [], 'seller' => []];

        // เรียง id น้อยไปมาก ร้านล่าสุดของผู้ขายจึงทับตัวก่อน (ตรงกับ VendorStore::currentFor)
        DB::table('vendor_stores')->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('user_id', $own->pluck('seller_id')->unique())->orWhereIn('id', $own->pluck('store_id')->filter()->unique()))
            ->orderBy('id')
            ->get(['id', 'user_id', 'pickup_latitude', 'pickup_longitude', 'zone_amp_code'])
            ->each(function ($s) use (&$out, $centers) {
                $pin = [(float) $s->pickup_latitude, (float) $s->pickup_longitude];
                $place = abs($pin[0]) > 0.000001 && abs($pin[1]) > 0.000001 ? $pin : ($centers[$s->zone_amp_code ?? ''] ?? null);
                if ($place) {
                    $out['store'][(int) $s->id] = $out['seller'][(int) $s->user_id] = [(float) $place[0], (float) $place[1]];
                }
            });

        return $out;
    }

    /**
     * จุดของลูกค้าจากที่อยู่จัดส่งหลัก: หมุด → จุดกลางอำเภอ → กลางจังหวัด
     *
     * @return array{0: float, 1: float}|null
     */
    private function addressPoint(User $user): ?array
    {
        $a = DB::table('shipping_addresses')->where('user_id', $user->id)->whereNull('deleted_at')
            ->orderByDesc('is_default')->orderByDesc('id')
            ->first(['latitude', 'longitude', 'district', 'province']);
        if (! $a) {
            return null;
        }
        if (abs((float) $a->latitude) > 0.000001 && abs((float) $a->longitude) > 0.000001) {
            return [(float) $a->latitude, (float) $a->longitude];
        }
        $code = $this->locator->fromNames($a->district, $a->province);
        if ($code && $center = $this->zones->centers()[$code] ?? null) {
            return [(float) $center[0], (float) $center[1]];
        }
        $province = ThaiProvinces::coords($a->province);

        return $province ? [$province['lat'], $province['lon']] : null;
    }

    /**
     * หมวดที่ลูกค้าสนใจ → 0-1 (ว่าง = ยังไม่มีประวัติ) · ผู้ที่ยังไม่ล็อกอินใช้ประวัติการดูของเครื่องนี้
     *
     * @return array<int, float>
     */
    private function interests(?User $user, ?string $sessionId, int $days): array
    {
        if (! $user && ! $sessionId) {
            return [];
        }

        $since = now()->subDays($days);
        $from = fn (string $table, string $action) => DB::table($table)
            ->join('products as p', 'p.id', '=', $table.'.product_id')
            ->selectRaw('p.category_id as cid, COUNT(DISTINCT p.id) * '.self::ACTIONS[$action].' as points')
            ->groupBy('p.category_id');

        $views = $from('product_views', 'view')->where('product_views.created_at', '>=', $since);
        $queries = [$user ? $views->where('product_views.user_id', $user->id) : $views->where('product_views.session_id', $sessionId)->whereNull('product_views.user_id')];
        if ($user) {
            $queries[] = $from('product_likes', 'like')->where('product_likes.user_id', $user->id);
            $queries[] = $from('product_favorites', 'favorite')->where('product_favorites.user_id', $user->id);
            $queries[] = $from('cart_items', 'cart')->join('carts', 'carts.id', '=', 'cart_items.cart_id')
                ->where('carts.user_id', $user->id)->whereNull('cart_items.deleted_at')->whereNull('carts.deleted_at');
            $queries[] = $this->sales($since)->where('orders.user_id', $user->id)
                ->selectRaw('p.category_id as cid, COUNT(DISTINCT p.id) * '.self::ACTIONS['bought'].' as points')->groupBy('p.category_id');
        }

        $points = [];
        foreach ($queries as $query) {
            foreach ($query->get() as $row) {
                $points[(int) $row->cid] = ($points[(int) $row->cid] ?? 0) + (int) $row->points;
            }
        }
        if (! $points) {
            return [];
        }

        $max = max($points);
        $out = array_map(fn (int $v) => $v / $max, $points);

        $parents = Cache::remember('home_rank_parents_v1', self::POOL_SECONDS, fn () => DB::table('product_categories')->whereNotNull('parent_id')->pluck('parent_id', 'id')->all());
        foreach ($points as $cid => $value) {
            foreach (isset($parents[$cid]) ? array_keys($parents, $parents[$cid]) : [] as $sibling) {
                $out[$sibling] = max($out[$sibling] ?? 0, self::SIBLING * $value / $max);
            }
        }

        return $out;
    }

    /**
     * จำกัดจำนวนต่อร้านในแถวแรก แล้วแทรกสินค้าใหม่ในตำแหน่งที่กันไว้ (หมุนเวียนทุกวัน)
     *
     * @param  array<int, array<string, mixed>>  $rows  เรียงตามคะแนนแล้ว
     * @param  array<string, int|bool>  $set
     * @return array<int, array<string, mixed>>
     */
    private function arrange(array $rows, array $set): array
    {
        $head = $rest = $count = [];
        foreach ($rows as $row) {
            $row['slot'] = false;
            if (count($head) < self::RAIL && ($count[$row['shop']] ?? 0) < $set['per_shop']) {
                $count[$row['shop']] = ($count[$row['shop']] ?? 0) + 1;
                $head[] = $row;
            } else {
                $rest[] = $row;
            }
        }

        $shown = count(array_filter($head, fn (array $r) => $r['new']));
        $need = count($head) < self::RAIL ? 0 : max(0, $set['new_slots'] - $shown);
        $fresh = array_filter($rest, fn (array $r) => $r['new'] && ($count[$r['shop']] ?? 0) < $set['per_shop']);
        $day = now()->format('Ymd');
        uasort($fresh, fn (array $a, array $b) => crc32($day.$a['id']) <=> crc32($day.$b['id']));

        $slots = collect($fresh)->unique('shop')->take($need)->values()->all();
        if ($slots) {
            $ids = array_column($slots, 'id');
            $rest = [...array_splice($head, -count($slots)), ...array_filter($rest, fn (array $r) => ! in_array($r['id'], $ids, true))];
            foreach ($slots as $i => $row) {
                array_splice($head, min(count($head), 3 + $i * 3), 0, [['slot' => true] + $row]);
            }
        }

        return [...$head, ...$rest];
    }

    /**
     * ป้ายเหตุผลบนการ์ด — พูดเฉพาะสิ่งที่ข้อมูลรองรับ ไม่มีอะไรเด่น = ไม่ติดป้าย
     */
    private function reason(array $row, int $nearKm): ?string
    {
        return match (true) {
            $row['slot'] => 'มาใหม่',
            $row['km'] !== null && $row['km'] <= $nearKm => 'ร้านใกล้คุณ',
            $row['parts']['interest'] >= 0.5 => 'หมวดที่คุณสนใจ',
            $row['buyers'] >= 3 => 'กำลังขายดี',
            $row['review_count'] >= 3 && $row['stars'] >= 4.5 => 'รีวิวดี',
            $row['new'] => 'มาใหม่',
            default => null,
        };
    }

    /**
     * กรองเฉพาะสินค้าที่มีรูปจริง (ไม่ใช่ช่องว่าง / no-image / ภาพ placeholder ของข้อมูลตัวอย่าง)
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Product>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Product>
     */
    public static function withRealImage($query)
    {
        return $query->whereNotNull('products.main_image_url')
            ->where('products.main_image_url', '!=', '')
            ->where('products.main_image_url', 'not like', '%no-image%')
            ->where('products.main_image_url', 'not like', '%placeholder%');
    }
}
