<?php

namespace App\Services\Shop;

use App\Models\FreshMarketCategory;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketShopFollower;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreFollower;
use App\Models\User;
use App\Models\VendorStore;
use App\Support\Shop\StoreHours;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * รายชื่อร้านทั้งสองแบบของหน้า "ร้านค้าทั้งหมด" (/storefront/stores)
 *
 * ร้านสองแบบอยู่คนละตาราง: ตลาดไทยพร้อม = fresh_market_sellers · ร้าน e-commerce = vendor_stores
 * ทุกคิวรีเรียงร้านที่ยังไม่มีสินค้าไว้ท้ายเสมอ
 *
 * ตัวกรอง ($filters): search, category (slug), featured, starred, sort
 */
class StoreDirectory
{
    public const MARKET = 'market';

    public const ECOMMERCE = 'ecommerce';

    public const TYPES = [self::MARKET, self::ECOMMERCE];

    /** ตัวเลือกการเรียง (ค่าแรก = ค่าเริ่มต้น) */
    public const SORTS = [
        'recommended' => 'ร้านแนะนำก่อน',
        'rating' => 'คะแนนสูงสุด',
        'newest' => 'ร้านใหม่ล่าสุด',
        'products' => 'สินค้ามากสุด',
        'name' => 'ชื่อร้าน (ก-ฮ)',
    ];

    /**
     * ร้านของแบบที่เลือก ตามตัวกรอง
     *
     * @param  array{search: string, category: string, featured: bool, starred: bool, sort: string}  $filters
     * @param  int|null  $page  null = อ่านจาก ?page=
     */
    public function paginate(string $type, array $filters, ?User $viewer, int $perPage, ?int $page = null): LengthAwarePaginator
    {
        $query = $type === self::MARKET
            ? $this->marketQuery($filters, $viewer)
            : $this->ecommerceQuery($filters, $viewer);

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * จำนวนร้านที่ผู้ซื้อเห็นได้ (ไม่รวมตัวกรอง)
     */
    public function count(string $type): int
    {
        return $type === self::MARKET ? $this->visibleMarket()->count() : $this->visibleEcommerce()->count();
    }

    /**
     * หมวดหลักที่มีร้านขายอยู่จริง (ไม่แสดงหมวดที่กดแล้วว่าง)
     *
     * @return Collection<int, FreshMarketCategory|ProductCategory>
     */
    public function categories(string $type): Collection
    {
        if ($type === self::MARKET) {
            $model = FreshMarketCategory::class;
            $used = FreshMarketListing::visibleToBuyers()->inStock()->distinct()->pluck('category_id');
        } else {
            $model = ProductCategory::class;
            $used = Product::publicVisible()->inStock()
                ->whereIn('store_id', $this->visibleEcommerce()->select('vendor_stores.id'))
                ->distinct()->pluck('category_id');
        }

        $used = $used->filter()->unique();
        if ($used->isEmpty()) {
            return collect();
        }

        $rootIds = $model::whereIn('id', $used)->get(['id', 'parent_id'])->map(fn ($c) => $c->parent_id ?: $c->id)->unique();

        return $model::active()->root()->whereIn('id', $rootIds)->orderBy('sort_order')->get();
    }

    /**
     * id ร้านในหน้านี้ที่ผู้ใช้ติดดาวไว้
     *
     * @return array<int>
     */
    public function starredIds(string $type, ?User $viewer, Collection $shops): array
    {
        if (! $viewer || $shops->isEmpty()) {
            return [];
        }

        return $this->starredQuery($type, $viewer)
            ->whereIn($type === self::MARKET ? 'seller_id' : 'store_id', $shops->pluck('id'))
            ->pluck($type === self::MARKET ? 'seller_id' : 'store_id')
            ->map(fn ($id) => (int) $id)->all();
    }

    // ===== ร้านที่ผู้ซื้อเห็นได้ =====

    private function visibleMarket(): Builder
    {
        return FreshMarketSeller::active()->where('is_verified', true);
    }

    /**
     * ร้าน e-commerce ที่เปิดขาย
     *
     * เจ้าของที่ขายในตลาดไทยพร้อมอยู่แล้ว แต่ร้าน e-commerce ยังว่าง → ไม่แสดงร้านว่างซ้ำอีกใบ
     */
    private function visibleEcommerce(): Builder
    {
        return VendorStore::query()
            ->where('is_active', true)
            ->whereNotIn('status', ['suspended', 'closed', 'pending'])
            ->where(fn (Builder $q) => $q
                ->whereHas('products', fn ($p) => $p->publicVisible()->inStock())
                ->orWhereNotIn('user_id', $this->visibleMarket()->select('user_id')));
    }

    // ===== คิวรีของแต่ละแบบ =====

    private function marketQuery(array $filters, ?User $viewer): Builder
    {
        [$tierSql, $tierBindings] = FreshMarketSeller::promoTierSql();
        $sellable = fn ($q) => $q->active()->inStock();

        $query = $this->visibleMarket()
            ->select('fresh_market_sellers.*')
            ->selectRaw($tierSql, $tierBindings)
            ->withCount(['listings as products_count' => $sellable])
            ->with(['listings' => fn ($q) => $q->active()->inStock()->latest('id')->take(4)]);

        $this->applySearch($query, $filters['search'], ['shop_name', 'shop_description']);

        if ($filters['category'] !== '') {
            $query->whereHas('listings', fn ($q) => $q->active()->inStock()->inCategory($filters['category']));
        }

        if ($filters['featured']) {
            $query->recommended();
        }

        if ($filters['starred']) {
            $this->applyStarred($query, self::MARKET, $viewer);
        }

        $query->orderByRaw('products_count > 0 DESC');

        if ($filters['sort'] === 'recommended') {
            // ร้านที่เปิดอยู่ก่อน แล้วค่อยตามลำดับแนะนำ (กติกาเดียวกับหน้าค้นหาของตลาดไทยพร้อม)
            $query->orderByRaw(
                '(is_open = 1 AND (closes_at IS NULL OR closes_at > ?) AND '.StoreHours::openNowSql('opening_hours').') DESC',
                [now()->toDateTimeString()]
            )->orderBy('promo_tier')->orderBy('promo_order');
        }

        return $this->applySort($query, $filters['sort'], 'shop_name');
    }

    private function ecommerceQuery(array $filters, ?User $viewer): Builder
    {
        $query = $this->visibleEcommerce()
            ->with(['products' => fn ($q) => $q->publicVisible()->inStock()->latest()->take(4)])
            ->withCount(['products' => fn ($q) => $q->publicVisible()->inStock()]);

        $this->applySearch($query, $filters['search'], ['store_name', 'store_description']);

        if ($filters['category'] !== '') {
            $category = ProductCategory::where('slug', $filters['category'])->first();
            $ids = $category
                ? ProductCategory::where('parent_id', $category->id)->pluck('id')->push($category->id)
                : collect();
            $query->whereHas('products', fn ($q) => $q->publicVisible()->inStock()->whereIn('category_id', $ids));
        }

        if ($filters['featured']) {
            $query->where('is_featured_home', true);
        }

        if ($filters['starred']) {
            $this->applyStarred($query, self::ECOMMERCE, $viewer);
        }

        $query->orderByRaw('products_count > 0 DESC');

        if ($filters['sort'] === 'recommended') {
            $query->orderByRaw('COALESCE(is_featured_home, 0) DESC')
                ->orderByRaw('CASE WHEN is_featured_home = 1 THEN COALESCE(featured_home_order, 9999) ELSE 0 END');
        }

        return $this->applySort($query, $filters['sort'], 'store_name');
    }

    // ===== ตัวช่วย =====

    private function applySearch(Builder $query, string $search, array $columns): void
    {
        if ($search === '') {
            return;
        }

        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'like', $like);
            }
        });
    }

    private function applySort(Builder $query, string $sort, string $nameColumn): Builder
    {
        match ($sort) {
            'newest' => $query->latest(),
            'products' => $query->orderByDesc('products_count'),
            'name' => $query->orderBy($nameColumn),
            default => $query->orderByDesc('rating_average')->orderByDesc('rating_count'),
        };

        // ค่าเท่ากันต้องได้ลำดับเดิมทุกหน้า ไม่งั้นร้านซ้ำ/หายตอนเปลี่ยนหน้า
        return $query->orderByDesc('id');
    }

    private function applyStarred(Builder $query, string $type, ?User $viewer): void
    {
        if (! $viewer) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('id', $this->starredQuery($type, $viewer)->select($type === self::MARKET ? 'seller_id' : 'store_id'));
    }

    /**
     * ติดดาว = ติดตามร้าน (ตารางเดียวกับแอปและหน้าร้าน)
     */
    private function starredQuery(string $type, User $viewer): Builder
    {
        return ($type === self::MARKET ? FreshMarketShopFollower::query() : StoreFollower::query())->where('user_id', $viewer->id);
    }
}
