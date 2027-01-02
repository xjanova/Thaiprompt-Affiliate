<?php

namespace App\Services\Hive;

use App\Models\ClassroomCourse;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\LiveSession;
use App\Models\Product;
use App\Models\VendorStore;
use App\Services\Live\LiveSettings;
use App\Services\Shop\ShopPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * 🐝 (2027-01-02) การ์ดสินค้า ร้าน ไลฟ์ และคอร์ส ที่สมาชิกแนบในรังไทยพร้อม
 *
 * ส่งเฉพาะสิ่งที่หน้าเว็บสาธารณะโชว์อยู่แล้ว และใช้กติกาการมองเห็นชุดเดียวกับหน้านั้น
 * ไม่มีชื่อเจ้าของ เบอร์ ที่อยู่ พิกัด ค่าคอมมิชชัน หรือรหัสแนะนำ
 *
 * ref = "ชนิด:รหัส" เช่น product:12 · store:3 · fresh:7 · stall:5 · live:9 · course:2
 */
class HiveCardService
{
    /** ชื่อ route ของหน้าเว็บ => [ชนิด, พารามิเตอร์] */
    private const PAGES = [
        'shop.show' => ['product', 'slug'],
        'official-shop.show' => ['product', 'slug'],
        'store.product' => ['product', 'productSlug'],
        'store.show' => ['store', 'slug'],
        'vendor.stores.show' => ['store', 'slug'],
        'taladsod.listing' => ['fresh', 'slug'],
        'taladsod.seller' => ['stall', 'id'],
        'live.show' => ['live', 'session'],
        'user.classroom.course' => ['course', 'course'],
    ];

    /** ลิงก์ที่สมาชิกวาง → การ์ด (null = ไม่ใช่หน้าที่แนบได้ หรือหน้านั้นไม่เปิดให้คนทั่วไปเห็น) */
    public function fromUrl(string $url): ?array
    {
        $parts = parse_url(trim($url));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! is_array($parts) || $host === '' || $host !== strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))) {
            return null;
        }

        try {
            $route = app('router')->getRoutes()->match(Request::create(rtrim((string) config('app.url'), '/').($parts['path'] ?? '/')));
        } catch (HttpExceptionInterface) {
            return null;
        }

        [$kind, $param] = self::PAGES[(string) $route->getName()] ?? [null, null];
        $value = $kind ? (string) $route->parameter($param) : '';
        if ($value === '') {
            return null;
        }

        $bySlug = fn (string $column) => fn (Builder $q) => $q->where(
            fn (Builder $w) => $w->where($column, $value)->when(ctype_digit($value), fn (Builder $n) => $n->orWhere($q->getModel()->getQualifiedKeyName(), (int) $value))
        );

        return match ($kind) {
            'product' => $this->products(($parent = Product::optionParentFor($value))
                ? fn (Builder $q) => $q->whereKey($parent->id)
                : $bySlug('slug'), 1)->first(),
            'store' => $this->stores(fn (Builder $q) => $q->where('store_slug', $value), 1)->first(),
            'fresh' => $this->listings($bySlug('slug'), 1)->first(),
            default => $this->byIds($kind, [(int) $value])->first(),
        };
    }

    /**
     * ข้อมูลล่าสุดของการ์ดที่แนบไว้แล้ว — ตัวที่ไม่อยู่ในผลลัพธ์ = ปิดขายหรือไม่เปิดให้เห็นแล้ว
     *
     * @param  array<int, string>  $refs
     */
    public function fromRefs(array $refs): Collection
    {
        $ids = [];
        foreach ($refs as $ref) {
            if (preg_match('/^(product|store|fresh|stall|live|course):(\d{1,18})$/', $ref, $m)) {
                $ids[$m[1]][] = (int) $m[2];
            }
        }

        return collect($ids)->flatMap(fn (array $list, string $kind) => $this->byIds($kind, $list))->values();
    }

    /** ค้นหาจากชื่อสินค้าและชื่อร้าน */
    public function search(string $q): Collection
    {
        $q = trim(mb_substr($q, 0, 80));
        if (mb_strlen($q) < 2) {
            return collect();
        }
        $like = '%'.addcslashes($q, '%_\\').'%';

        return $this->listings(fn (Builder $b) => $b->where('title', 'like', $like), 8)
            ->concat($this->stalls(fn (Builder $b) => $b->where('shop_name', 'like', $like), 4))
            ->concat($this->products(fn (Builder $b) => $b->where('name', 'like', $like), 8))
            ->concat($this->stores(fn (Builder $b) => $b->where('store_name', 'like', $like), 4))
            ->values();
    }

    /** ร้านและสินค้าของผู้เขียนเอง (ขึ้นให้เจ้าตัวเลือกก่อน) */
    public function ownedBy(int $userId): Collection
    {
        if ($userId < 1) {
            return collect();
        }
        $storeIds = VendorStore::query()->where('user_id', $userId)->pluck('id')->all();
        $stallIds = FreshMarketSeller::query()->where('user_id', $userId)->pluck('id')->all();

        return collect()
            ->concat($stallIds ? $this->byIds('stall', $stallIds) : [])
            ->concat($storeIds ? $this->byIds('store', $storeIds) : [])
            ->concat($stallIds ? $this->listings(fn (Builder $b) => $b->whereIn('seller_id', $stallIds), 12) : [])
            ->concat($storeIds ? $this->products(fn (Builder $b) => $b->where(fn (Builder $w) => $w->whereIn('store_id', $storeIds)
                ->orWhere(fn (Builder $n) => $n->whereNull('store_id')->where('seller_id', $userId))), 12) : [])
            ->values();
    }

    private function byIds(string $kind, array $ids): Collection
    {
        $pick = fn (Builder $q) => $q->whereKey($ids);
        $n = count($ids);

        return match ($kind) {
            'product' => $this->products($pick, $n),
            'store' => $this->stores($pick, $n),
            'fresh' => $this->listings($pick, $n),
            'stall' => $this->stalls($pick, $n),
            'live' => $this->lives($pick, $n),
            'course' => ClassroomCourse::query()->active()->tap($pick)->limit($n)->get()
                ->map(fn (ClassroomCourse $c) => $this->card('course', $c->id, $c->title, $c->cover_url, route('user.classroom.course', $c->id))),
            default => collect(),
        };
    }

    private function products(callable $filter, int $limit): Collection
    {
        // เงื่อนไขเดียวกับรายการสินค้าในแอป (MobileShopController::catalogQuery)
        // + สินค้าที่ไม่ได้ผูก store_id ให้ดูร้านของผู้ขาย (เหมือน Product::resolveStore) ร้านถูกระงับแล้วต้องไม่หลุดมาที่นี่
        $open = fn ($s) => $s->where('is_active', true)->whereNotIn('status', ['suspended', 'closed']);
        $sellers = fn () => VendorStore::query()->select('user_id')->whereNotNull('user_id');
        $rows = Product::query()->publicVisible()
            ->where(fn (Builder $q) => $q->whereHas('store', $open)
                ->orWhere(fn (Builder $w) => $w->whereNull('store_id')
                    ->where(fn (Builder $n) => $n->whereNull('seller_id')
                        ->orWhereNotIn('seller_id', $sellers())
                        ->orWhereIn('seller_id', $sellers()->tap($open)))))
            ->tap($filter)->with(['store', 'images'])->latest('id')->limit($limit)->get();

        return $rows->zip(ShopPresenter::products($rows))->map(fn (Collection $pair) => $this->card(
            'product', $pair[0]->id, $pair[0]->name, $pair[1]['image'],
            route('shop.show', ['slug' => $pair[0]->slug ?: $pair[0]->id]),
            ['price' => $pair[1]['price'], 'price_from' => $pair[1]['price_from'], 'shop' => $pair[0]->resolveStore()?->store_name]
        ));
    }

    private function stores(callable $filter, int $limit): Collection
    {
        return VendorStore::query()->where('is_active', true)->whereNotIn('status', ['suspended', 'closed'])
            ->tap($filter)->latest('id')->limit($limit)->get()
            ->map(fn (VendorStore $s) => $this->card('store', $s->id, $s->store_name, $s->store_logo, route('store.show', ['slug' => $s->store_slug])));
    }

    private function listings(callable $filter, int $limit): Collection
    {
        return FreshMarketListing::query()->visibleToBuyers()->tap($filter)->with('seller:id,shop_name')->latest('id')->limit($limit)->get()
            ->map(fn (FreshMarketListing $l) => $this->card('fresh', $l->id, $l->title, $l->primary_image, route('taladsod.listing', ['slug' => $l->slug ?: $l->id]),
                ['price' => (float) $l->price, 'shop' => $l->seller?->shop_name]));
    }

    private function stalls(callable $filter, int $limit): Collection
    {
        return FreshMarketSeller::query()->where('is_active', true)->where('is_suspended', false)->where('is_verified', true)
            ->tap($filter)->latest('id')->limit($limit)->get()
            ->map(fn (FreshMarketSeller $s) => $this->card('stall', $s->id, $s->shop_name, $s->shop_image, route('taladsod.seller', $s->id)));
    }

    private function lives(callable $filter, int $limit): Collection
    {
        if (! app(LiveSettings::class)->enabled()) {
            return collect();
        }

        return LiveSession::query()->where('status', '!=', LiveSession::STATUS_CANCELLED)
            ->whereHas('store', fn (Builder $s) => $s->where('is_active', true))
            ->tap($filter)->with('store')->limit($limit)->get()
            ->map(fn (LiveSession $l) => $this->card('live', $l->id, $l->title, $l->cover_image ?: $l->store?->store_logo, route('live.show', $l->id),
                ['shop' => $l->store?->store_name, 'state' => $l->status]));
    }

    /** @return array<string, mixed> */
    private function card(string $kind, int|string $id, ?string $title, ?string $image, string $url, array $more = []): array
    {
        return [
            'ref' => $kind.':'.$id,
            'title' => mb_substr(trim((string) $title), 0, 200),
            'image' => ShopPresenter::imageUrl($image),
            'url' => $url,
            'price' => $more['price'] ?? null,
            'price_from' => (bool) ($more['price_from'] ?? false),
            'shop' => $more['shop'] ?? null,
            'state' => $more['state'] ?? null,
        ];
    }
}
