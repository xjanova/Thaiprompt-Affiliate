<?php

namespace App\Services\Shop;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreFollower;
use App\Models\StoreLayoutSetting;
use App\Models\StoreRating;
use App\Models\VendorStore;
use App\Support\Shop\CategoryIcons;
use App\Support\Shop\StorefrontTemplates;
use App\Support\Shop\StoreTheme;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * ข้อมูลหน้าร้านของผู้ขาย (สินค้า หมวด สินค้าแนะนำ คูปอง รีวิว) — ที่เดียว ใช้ร่วมกัน:
 *   - หน้าร้านเว็บ VendorStoreController@show
 *   - หน้าตัวอย่างใน Store Builder (StoreLayoutController@preview)
 *   - API หน้าร้านของแอป (MobileShopController@store)
 *
 * ตัวเลขทุกตัวมาจากฐานข้อมูลจริง ไม่มีค่าสมมติ
 */
class StorefrontService
{
    /** ตัวเลือกการเรียงสินค้าที่รับ (คีย์ query string → ป้ายไทย) */
    public const SORTS = [
        'latest' => 'ล่าสุด',
        'popular' => 'ยอดนิยม',
        'price_low' => 'ราคาต่ำ → สูง',
        'price_high' => 'ราคาสูง → ต่ำ',
        'rating' => 'คะแนนสูงสุด',
        'name' => 'ชื่อสินค้า',
    ];

    /**
     * สินค้าที่ลูกค้าเห็นได้ของร้าน (ฐานของทุกคิวรี)
     *
     * ใช้ publicVisible() — สินค้าที่ซ่อน/ถูกบล็อก/ยังไม่เผยแพร่ ไม่โผล่ในหน้าร้าน (แก้ 2026-12-18)
     */
    public function productsQuery(VendorStore $store): Builder
    {
        return Product::query()
            ->where('seller_id', $store->user_id)
            ->publicVisible();
    }

    /**
     * สินค้าทั้งหมดของร้าน + ตัวกรองจาก query string (search, category, min_price, max_price, sort)
     */
    public function listing(VendorStore $store, Request $request, int $perPage = 12): LengthAwarePaginator
    {
        $query = $this->productsQuery($store)->with(['category', 'images']);

        $category = $request->input('category');
        if (is_string($category) && $category !== '') {
            $query->whereHas('category', fn (Builder $q) => $q->where('slug', $category));
        }

        $search = $request->input('search');
        if (is_string($search) && trim($search) !== '') {
            $search = mb_substr(trim($search), 0, 100);
            $query->where(function (Builder $q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%");
            });
        }

        if (is_numeric($request->input('min_price'))) {
            $query->where('price', '>=', (float) $request->input('min_price'));
        }
        if (is_numeric($request->input('max_price'))) {
            $query->where('price', '<=', (float) $request->input('max_price'));
        }

        match ((string) $request->input('sort', 'latest')) {
            'price_low' => $query->orderBy('price', 'asc'),
            'price_high' => $query->orderBy('price', 'desc'),
            'popular' => $query->orderBy('sales_count', 'desc'),
            'rating' => $query->orderBy('rating_average', 'desc'),
            'name' => $query->orderBy('name', 'asc'),
            default => $query->orderBy('created_at', 'desc'),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * หมวดหมู่ที่ร้านมีสินค้าเปิดขาย
     *
     * @return Collection<int, ProductCategory>
     */
    public function categories(VendorStore $store): Collection
    {
        return ProductCategory::whereHas('products', function (Builder $q) use ($store) {
            $q->where('seller_id', $store->user_id)->publicVisible();
        })->get();
    }

    /**
     * ตัวเลขหน้าร้าน (จำนวนสินค้า ยอดขาย คะแนน ผู้ติดตาม)
     *
     * @return array{total_products: int, total_sales: int, rating: float, rating_count: int, followers: int}
     */
    public function stats(VendorStore $store): array
    {
        return [
            'total_products' => $this->productsQuery($store)->count(),
            'total_sales' => (int) ($store->total_orders ?? 0),
            'rating' => (float) ($store->rating_average ?? 0),
            'rating_count' => (int) ($store->rating_count ?? 0),
            'followers' => (int) ($store->followers_count ?? StoreFollower::where('store_id', $store->id)->count()),
        ];
    }

    /**
     * สินค้าแนะนำ — สินค้าที่ร้านติดดาวไว้ ถ้าไม่มีใช้สินค้าล่าสุดแทน
     *
     * @return Collection<int, Product>
     */
    public function featured(VendorStore $store, StoreLayoutSetting $layout): Collection
    {
        if (! $layout->show_featured_products) {
            return collect();
        }

        $limit = max(4, min(24, (int) ($layout->featured_products_count ?? 8)));

        $featured = $this->productsQuery($store)
            ->where('is_featured', true)
            ->with(['category', 'images'])
            ->orderByDesc('sales_count')
            ->take($limit)
            ->get();

        if ($featured->isEmpty()) {
            $featured = $this->productsQuery($store)
                ->with(['category', 'images'])
                ->latest()
                ->take($limit)
                ->get();
        }

        return $featured;
    }

    /**
     * คูปองสาธารณะของร้านที่ยังใช้ได้ตอนนี้ (ลูกค้าคัดลอกโค้ดไปใส่ตอนชำระเงิน)
     *
     * @return Collection<int, Coupon>
     */
    public function coupons(VendorStore $store, int $limit = 6): Collection
    {
        $now = now();

        return Coupon::query()
            ->where('store_id', $store->id)
            ->where('is_active', true)
            ->where('is_public', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->where(fn (Builder $q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->orderByDesc('discount_value')
            ->take($limit)
            ->get();
    }

    /**
     * ข้อความบนบัตรคูปอง (ใช้ทั้งเว็บและแอป)
     *
     * @return array{id: int, code: string, title: string, condition: string, type: string, expires_at: string|null}
     */
    public function couponCard(Coupon $coupon): array
    {
        $value = (float) $coupon->discount_value;
        $title = match ($coupon->discount_type) {
            'percentage' => 'ลด '.rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.').'%',
            'free_shipping' => 'ส่งฟรี',
            default => 'ลด ฿'.number_format($value, $value == floor($value) ? 0 : 2),
        };

        $conditions = [];
        if ((float) $coupon->min_purchase > 0) {
            $conditions[] = 'ขั้นต่ำ ฿'.number_format((float) $coupon->min_purchase);
        }
        if ($coupon->discount_type === 'percentage' && (float) $coupon->max_discount > 0) {
            $conditions[] = 'สูงสุด ฿'.number_format((float) $coupon->max_discount);
        }

        return [
            'id' => (int) $coupon->id,
            'code' => (string) $coupon->code,
            'title' => $title,
            'condition' => $conditions !== [] ? implode(' · ', $conditions) : 'ไม่มีขั้นต่ำ',
            'type' => (string) $coupon->discount_type,
            'expires_at' => $coupon->expires_at?->toIso8601String(),
        ];
    }

    /**
     * รีวิวร้านที่อนุมัติแล้ว + สรุปคะแนน
     *
     * @return array{stats: array<string, mixed>, items: Collection<int, StoreRating>}
     */
    public function reviews(VendorStore $store, int $limit = 6): array
    {
        return [
            'stats' => StoreRating::getStoreStats($store->id),
            'items' => StoreRating::where('store_id', $store->id)
                ->approved()
                ->whereNotNull('comment')
                ->where('comment', '!=', '')
                ->with('user:id,name')
                ->latest()
                ->take($limit)
                ->get(),
        ];
    }

    /**
     * รีวิว 1 รายการในรูปแบบที่ส่งออกได้ (ชื่อผู้รีวิวผ่าน reviewer_name — ไม่ระบุตัวตนถ้าลูกค้าเลือก)
     *
     * @return array{id: int, name: string, rating: int, comment: string, verified: bool, seller_response: string|null, created_at: string|null}
     */
    public function reviewCard(StoreRating $rating): array
    {
        return [
            'id' => (int) $rating->id,
            'name' => $rating->is_anonymous ? (string) $rating->reviewer_name : self::maskName((string) $rating->reviewer_name),
            'rating' => (int) $rating->rating,
            'comment' => (string) $rating->comment,
            'verified' => (bool) $rating->is_verified_purchase,
            'seller_response' => $rating->seller_response ?: null,
            'created_at' => $rating->created_at?->toIso8601String(),
        ];
    }

    /**
     * ชื่อผู้รีวิวบนหน้าสาธารณะ — ชื่อจริง + อักษรแรกของนามสกุล (ไม่โชว์ชื่อเต็มของลูกค้า)
     *
     * @example maskName('สมชาย ใจดี') // 'สมชาย ใ.'
     */
    public static function maskName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, fn ($p) => $p !== ''));
        if ($parts === []) {
            return 'ผู้ใช้งาน';
        }
        if (count($parts) === 1) {
            return $parts[0];
        }

        return $parts[0].' '.mb_substr($parts[1], 0, 1).'.';
    }

    /**
     * ข้อมูลการ์ดสินค้าสำหรับส่วนสินค้าแนะนำของเทมเพลต (รองรับสินค้าจริงและสินค้าจำลองของหน้าตัวอย่าง)
     *
     * @param  Product|object  $product
     * @return array{id: int, name: string, image: string|null, price: float, compare: float|null, discount: int, rating: float, rating_count: int, sold: int, can_cart: bool, url: string}
     */
    public function productTile(object $product, VendorStore $store, bool $preview = false): array
    {
        if ($product instanceof Product) {
            $price = (float) $product->price;
            $compare = $product->compare_at_price !== null ? (float) $product->compare_at_price : null;
            $image = ShopPresenter::productImages($product)[0] ?? null;
            $canCart = ! $product->is_affiliate && $product->isInStock();
            $url = route('store.product', ['storeSlug' => $store->store_slug, 'productSlug' => $product->slug ?: $product->id]);
        } else {
            $price = (float) ($product->sale_price ?? $product->price ?? 0);
            $compare = ! empty($product->sale_price) ? (float) ($product->price ?? 0) : null;
            $image = $product->primary_image_url ?? null;
            $canCart = true;
            $url = '#';
        }

        $compare = $compare !== null && $compare > $price ? $compare : null;

        return [
            'id' => (int) ($product->id ?? 0),
            'name' => (string) ($product->name ?? 'สินค้า'),
            'image' => $image,
            'price' => $price,
            'compare' => $compare,
            'discount' => $compare ? (int) round(($compare - $price) / $compare * 100) : 0,
            'rating' => round((float) ($product->rating_average ?? 0), 1),
            'rating_count' => (int) ($product->rating_count ?? 0),
            'sold' => (int) ($product->sales_count ?? 0),
            'can_cart' => $canCart && ! $preview,
            'url' => $preview ? '#' : $url,
        ];
    }

    /**
     * ลิงก์ "ติดต่อร้าน" — LINE OA ของร้าน → LINE ในโซเชียล → เบอร์โทร · ไม่มีช่องทาง = null
     *
     * @return array{href: string, label: string, icon: string}|null
     */
    public function contactLink(VendorStore $store, StoreLayoutSetting $layout): ?array
    {
        $lineOa = trim((string) ($store->line_oa_id ?? ''));
        if ($lineOa !== '') {
            return ['href' => 'https://line.me/R/ti/p/'.rawurlencode('@'.ltrim($lineOa, '@')), 'label' => 'แชตกับร้าน', 'icon' => 'fab fa-line'];
        }

        $line = is_array($layout->social_links) ? trim((string) ($layout->social_links['line'] ?? '')) : '';
        if ($line !== '') {
            $href = preg_match('#^https?://#i', $line)
                ? StoreTheme::url($line)
                : 'https://line.me/R/ti/p/'.rawurlencode(ltrim($line, '@'));
            if ($href) {
                return ['href' => $href, 'label' => 'แชตกับร้าน', 'icon' => 'fab fa-line'];
            }
        }

        $phone = preg_replace('/[^0-9+]/', '', (string) ($store->store_phone ?? ''));
        if ($phone !== '' && strlen($phone) >= 9) {
            return ['href' => 'tel:'.$phone, 'label' => 'โทรหาร้าน', 'icon' => 'fas fa-phone'];
        }

        return null;
    }

    /**
     * บล็อก "storefront" สำหรับแอปมือถือ — แอปวาดหน้าร้านตามเทมเพลตและลำดับส่วนเดียวกับเว็บ
     *
     * ส่งเฉพาะส่วนที่เปิดอยู่และแอปวาดได้ (ไม่มี footer / all_products ใช้ endpoint สินค้าแยกที่มีแบ่งหน้า)
     * ลิงก์ทุกตัวผ่าน StoreTheme::url (http/https หรือ path ภายในเว็บ → แปลงเป็น URL เต็ม)
     *
     * @return array<string, mixed>
     */
    public function appPayload(VendorStore $store, StoreLayoutSetting $layout, ?int $userId = null): array
    {
        $template = StorefrontTemplates::get($layout->layout_style);
        $defs = StorefrontTemplates::sections();
        $sections = array_values(array_filter(
            $layout->getOrderedSections(),
            fn (string $key) => ($defs[$key]['app'] ?? false) === true
        ));
        $has = fn (string $key) => in_array($key, $sections, true);
        $absolute = function (?string $url): ?string {
            $url = StoreTheme::url($url);

            return $url !== null && str_starts_with($url, '/') ? url($url) : $url;
        };

        $slides = [];
        if ($has('slider') && $layout->slider_enabled) {
            foreach (is_array($layout->slider_images) ? $layout->slider_images : [] as $slide) {
                $image = is_array($slide) ? StoreTheme::image($slide['image'] ?? null) : null;
                if ($image === null) {
                    continue;
                }
                $slides[] = [
                    'image' => $image,
                    'title' => mb_substr((string) ($slide['title'] ?? ''), 0, 80) ?: null,
                    'subtitle' => mb_substr((string) ($slide['subtitle'] ?? ''), 0, 140) ?: null,
                    'link' => $absolute($slide['link'] ?? null),
                ];
            }
        }

        $promotion = null;
        if ($has('promotion') && $layout->show_promotion_banner) {
            $image = StoreTheme::image($layout->promotion_image);
            $text = trim((string) ($layout->promotion_text ?? ''));
            if ($image !== null || $text !== '') {
                $promotion = ['image' => $image, 'text' => $text !== '' ? $text : null, 'link' => $absolute($layout->promotion_link)];
            }
        }

        $categories = [];
        if ($has('categories') && $layout->show_categories) {
            $categories = $this->categories($store)->map(fn ($c) => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'slug' => (string) $c->slug,
                'icon' => $c->icon ?: null,
                'image' => ShopPresenter::imageUrl($c->image_url ?? null),
                // ไอคอนชุดของเทมเพลต (ภาพจาก ChatGPT) — แอปใช้ตัวนี้ก่อน icon/image
                'icon_key' => CategoryIcons::key($c->slug, $c->name),
                'icon_image' => CategoryIcons::forCategory($c, $template['key']),
            ])->values()->all();
        }

        $featured = [];
        if ($has('featured_products')) {
            $featured = $this->featured($store, $layout)->map(fn ($p) => ShopPresenter::product($p, $store))->values()->all();
        }

        $reviews = null;
        if ($has('reviews')) {
            $raw = $this->reviews($store, 5);
            $reviews = [
                'average' => (float) ($raw['stats']['average'] ?? 0),
                'total' => (int) ($raw['stats']['total'] ?? 0),
                'distribution_percent' => $raw['stats']['distribution_percent'] ?? [],
                'items' => $raw['items']->map(fn ($r) => $this->reviewCard($r))->values()->all(),
            ];
        }

        return [
            'template' => $template['key'],
            'template_name' => $template['name'],
            'dark' => (bool) $template['dark'],
            'palette' => $template['palette'],
            'colors' => [
                'primary' => StoreTheme::brand($layout->primary_color, $template['palette']['accent']),
                'secondary' => StoreTheme::brand($layout->secondary_color, $template['palette']['accent_light']),
                'accent' => StoreTheme::brand($layout->accent_color, $template['palette']['sale']),
            ],
            'sections' => array_map(fn (string $key) => ['key' => $key, 'label' => $defs[$key]['label']], $sections),
            'header' => [
                'cover' => StoreTheme::image($layout->header_image) ?: ShopPresenter::imageUrl($store->store_banner),
                'show_logo' => (bool) $layout->show_store_logo,
                'show_name' => (bool) $layout->show_store_name,
                'show_description' => (bool) $layout->show_store_description,
                'show_stats' => (bool) $layout->show_store_stats,
            ],
            'slides' => $slides,
            'promotion' => $promotion,
            'coupons' => $has('coupons') ? $this->coupons($store)->map(fn ($c) => $this->couponCard($c))->values()->all() : [],
            'categories_title' => $layout->categories_title ?: 'หมวดหมู่สินค้า',
            'categories' => $categories,
            'categories_all_icon' => CategoryIcons::url(CategoryIcons::FALLBACK, $template['key']),
            // ไอคอนหัวข้อส่วน (คูปอง หมวด แนะนำ รีวิว ฯลฯ) ชุดของเทมเพลต
            'section_icons' => CategoryIcons::sectionMap($template['key']),
            'featured_title' => $layout->featured_title ?: 'สินค้าแนะนำ',
            'featured' => $featured,
            'reviews' => $reviews,
            'is_following' => $this->isFollowing($store, $userId),
            'is_owner' => $userId !== null && (int) $store->user_id === $userId,
            'contact' => $this->contactLink($store, $layout),
        ];
    }

    /**
     * ผู้ใช้คนนี้ติดตามร้านแล้วหรือยัง (ผู้เยี่ยมชม = false)
     */
    public function isFollowing(VendorStore $store, ?int $userId): bool
    {
        return $userId !== null && StoreFollower::isFollowing($userId, (int) $store->id);
    }
}
