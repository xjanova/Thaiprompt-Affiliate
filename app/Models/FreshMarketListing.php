<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FreshMarketListing - รายการสินค้าในตลาดไทยพร้อม
 *
 * @property int $id
 * @property int $seller_id
 * @property int|null $category_id
 * @property string $slug
 * @property string $title
 * @property string|null $description
 * @property float $price
 * @property float|null $compare_at_price
 * @property int $quantity_available
 * @property string $unit
 * @property array|null $images
 * @property string|null $main_image_url
 * @property float|null $latitude
 * @property float|null $longitude
 * @property float $delivery_radius_km
 * @property string|null $available_from
 * @property string|null $available_until
 * @property bool $is_available
 * @property bool $is_featured
 * @property bool $is_organic
 * @property array|null $tags
 * @property string $freshness_level
 * @property float $pv_value
 * @property float $cashback_amount
 * @property float $cashback_percentage
 * @property float $commission_rate
 * @property int $view_count
 * @property int $order_count
 * @property string $status
 * @property string $created_via
 */
class FreshMarketListing extends Model
{
    use Concerns\HeldByPhotoReview, SoftDeletes;

    protected $table = 'fresh_market_listings';

    protected $fillable = [
        'seller_id',
        'category_id',
        'slug',
        'title',
        'description',
        'price',
        // 🏪 ราคาร้าน (รับที่ร้าน/ขายหน้าร้าน) — price = ราคาออนไลน์ (ราคาร้าน + GP) ซิงก์โดย OnlinePriceSync
        'store_price',
        'compare_at_price',
        'quantity_available',
        'track_stock',
        'unit',
        'images',
        'main_image_url',
        'latitude',
        'longitude',
        'delivery_radius_km',
        'available_from',
        'available_until',
        'is_available',
        'is_featured',
        'is_organic',
        'tags',
        'freshness_level',
        'pv_value',
        'cashback_amount',
        'cashback_percentage',
        'commission_rate',
        'view_count',
        'order_count',
        'status',
        'created_via',
    ];

    protected $casts = [
        'images' => 'array',
        'tags' => 'array',
        'price' => 'decimal:2',
        'store_price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'delivery_radius_km' => 'decimal:2',
        'is_available' => 'boolean',
        'is_featured' => 'boolean',
        'is_organic' => 'boolean',
        'pv_value' => 'decimal:2',
        'cashback_amount' => 'decimal:2',
        'cashback_percentage' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'quantity_available' => 'integer',
        'track_stock' => 'boolean',
        'view_count' => 'integer',
        'order_count' => 'integer',
    ];

    /**
     * สร้าง slug อัตโนมัติ + จัดสถานะตามสต็อก
     */
    protected static function booted(): void
    {
        static::creating(function (self $listing) {
            if (empty($listing->slug)) {
                $base = Str::slug($listing->title) ?: Str::random(8);
                $listing->slug = $base.'-'.Str::random(5);
            }
        });

        // ทุกทางที่แก้จำนวนสต็อก (เว็บ, API, LINE, แอดมิน) ผ่านจุดนี้:
        // เติมสต็อกแล้ว → sold_out กลับเป็น active / สต็อกหมด → sold_out
        static::saving(function (self $listing) {
            // คอลัมน์ NOT NULL ที่ฟอร์มส่งค่าว่างมาได้ (ความสด "ไม่ระบุ" / ล้างช่องแคชแบ็ค):
            // middleware แปลง '' เป็น null → เดิม insert/update ล้มด้วย SQL error ร้านเห็นแค่ "ลงขายไม่สำเร็จ"
            // ใช้ค่าเริ่มต้นเดียวกับฐานข้อมูลแทน (ครอบทุกทาง: เว็บ, แอป, LINE, แอดมิน)
            if ($listing->freshness_level === null) {
                $listing->freshness_level = 'สด';
            }
            if ($listing->cashback_percentage === null) {
                $listing->cashback_percentage = 0;
            }

            // ไม่ตัดสต็อก (ทำตามสั่ง) → จำนวนคงเหลือไม่มีผล ของไม่มีวันหมดเพราะสต็อก
            if (! $listing->tracksStock()) {
                if ($listing->status === 'sold_out') {
                    $listing->status = 'active';
                    $listing->is_available = true;
                }

                return;
            }

            if (! $listing->isDirty('quantity_available') && ! $listing->isDirty('track_stock')) {
                return;
            }

            $qty = (int) $listing->quantity_available;

            if ($qty > 0 && $listing->status === 'sold_out') {
                $listing->status = 'active';
                $listing->is_available = true;
            } elseif ($qty <= 0 && $listing->status === 'active') {
                $listing->quantity_available = 0;
                $listing->status = 'sold_out';
                $listing->is_available = false;
            }
        });
    }

    public function sellingColumn(): string
    {
        return 'is_available';
    }

    // ===== Relationships =====

    /**
     * ผู้ขาย
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(FreshMarketSeller::class, 'seller_id');
    }

    /**
     * หมวดหมู่
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FreshMarketCategory::class, 'category_id');
    }

    /**
     * ออเดอร์ที่สั่งสินค้านี้
     */
    public function orders(): HasMany
    {
        return $this->hasMany(FreshMarketOrder::class, 'listing_id');
    }

    /**
     * กลุ่มตัวเลือกของสินค้า (เรียงตาม sort_order)
     */
    public function optionGroups(): HasMany
    {
        return $this->hasMany(FreshMarketListingOptionGroup::class, 'listing_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * ตัวเลือกทั้งหมดของสินค้า (ทุกกลุ่ม)
     */
    public function options(): HasMany
    {
        return $this->hasMany(FreshMarketListingOption::class, 'listing_id');
    }

    /**
     * รายการในออเดอร์ที่มีสินค้านี้ (ออเดอร์หลายรายการ)
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(FreshMarketOrderItem::class, 'listing_id');
    }

    // ===== Scopes =====

    /**
     * Scope: สินค้าที่เปิดขายอยู่
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active')->where('is_available', true);
    }

    /**
     * Scope: สินค้ายังมีของ (สินค้าไม่ตัดสต็อก = มีของเสมอ)
     */
    public function scopeInStock($query)
    {
        $table = $query->getModel()->getTable();

        return $query->where(function ($q) use ($table) {
            $q->where($table.'.quantity_available', '>', 0)
                ->orWhere($table.'.track_stock', false);
        });
    }

    /**
     * Scope: สินค้าที่ผู้ซื้อเห็นได้ (หน้าร้าน, ค้นหา, API, LINE)
     *
     * - สินค้าเปิดขาย (active + is_available)
     * - ร้านเปิดอยู่ ไม่ถูกระงับ
     * - ร้านได้รับการยืนยันแล้วเสมอ (is_verified) — ได้ทันทีที่สมัครตอนเปิดอนุมัติอัตโนมัติ หรือแอดมินกดยืนยันร้านเอง
     *   (2026-12-23: ไม่ผูกกับการยืนยันตัวตน eKYC ของเจ้าของร้านแล้ว — eKYC ใช้ตอนถอนเงินเท่านั้น)
     */
    public function scopeVisibleToBuyers($query)
    {
        return $query->active()->whereHas('seller', function ($seller) {
            $seller->where('is_active', true)
                ->where('is_suspended', false)
                ->where('is_verified', true);
        });
    }

    /**
     * อนุมัติร้านอัตโนมัติหรือไม่ (ค่าเริ่มต้น: เปิด) — เปิด = ร้านขายได้ทันทีที่สมัคร
     * ปิด = รอแอดมินกดยืนยันร้านทุกร้าน
     */
    public static function autoApproveSellers(): bool
    {
        return (bool) Setting::get('fresh_market.auto_approve_sellers', true);
    }

    /**
     * Scope: ค้นหาสินค้าใกล้พิกัด (Haversine formula) ตาม "ตำแหน่งร้านตอนนี้"
     *
     * - ร้านประจำที่: พิกัดร้าน (ร้านไม่ได้ปักหมุด = พิกัดสินค้า) — จุดเดียวกับที่ไรเดอร์ไปรับของ (pickupPoint)
     *   พิกัดสินค้าคัดลอกจากร้านตอนลงขาย ร้านย้ายหมุดแล้วค่าเดิมค้าง จึงห้ามใช้ก่อนพิกัดร้าน (2026-12-26)
     * - ร้านเคลื่อนที่ (รถเข็น/ตลาดนัด) ที่เปิดอยู่: ตำแหน่งปัจจุบันของร้าน
     * - ร้านเคลื่อนที่ที่ปิดอยู่: ไม่มีตำแหน่ง → ไม่โผล่ในผลค้นหาใกล้ฉัน (ไม่เปิดเผยจุดล่าสุด/ที่อยู่บ้าน)
     *   แต่ยังเห็นในค้นหาด้วยคำ/หมวดหมู่ และหน้าร้าน (แสดงว่า "ปิดอยู่")
     * - ร้านที่เปิดอยู่ขึ้นก่อน แล้วเรียงตามระยะทาง
     *
     * เพิ่มคอลัมน์: distance_km, shop_latitude, shop_longitude, shop_is_open (1|0), promo_tier, promo_order (ดู scopeSortNearby)
     * ใช้ join กับตารางย่อยที่ตั้งชื่อคอลัมน์ขึ้นต้น fm_shop_ → ไม่ชนชื่อ created_at/id/latitude ของสินค้า
     */
    public function scopeNearby($query, float $lat, float $lng, float $radiusKm = 10)
    {
        $table = $query->getModel()->getTable();

        [$tierSql, $tierBindings] = FreshMarketSeller::promoTierSql();

        $shops = DB::table('fresh_market_sellers')
            ->select([
                'id as fm_shop_id',
                'is_mobile as fm_shop_mobile',
                'current_latitude as fm_shop_cur_lat',
                'current_longitude as fm_shop_cur_lng',
                'latitude as fm_shop_lat',
                'longitude as fm_shop_lng',
            ])
            ->selectRaw(
                'CASE WHEN is_open = 1 AND (closes_at IS NULL OR closes_at > ?) AND '
                    .\App\Support\Shop\StoreHours::openNowSql('opening_hours').' THEN 1 ELSE 0 END AS fm_shop_open',
                [now()->toDateTimeString()]
            )
            ->selectRaw($tierSql, $tierBindings)
            ->selectRaw('CASE WHEN COALESCE(latitude, 0) <> 0 AND COALESCE(longitude, 0) <> 0 THEN 1 ELSE 0 END AS fm_shop_pinned');

        $effective = fn (string $current, string $fixed, string $listingColumn) => 'CASE WHEN fm_shop.fm_shop_mobile = 1 '
            ."THEN (CASE WHEN fm_shop.fm_shop_open = 1 THEN fm_shop.{$current} ELSE NULL END) "
            ."WHEN fm_shop.fm_shop_pinned = 1 THEN fm_shop.{$fixed} ELSE {$table}.{$listingColumn} END";

        $effLat = $effective('fm_shop_cur_lat', 'fm_shop_lat', 'latitude');
        $effLng = $effective('fm_shop_cur_lng', 'fm_shop_lng', 'longitude');

        // withCount() ที่เรียกก่อนหน้าใส่ "{$table}.*" ไว้แล้ว → ห้ามใส่ซ้ำ
        // (คอลัมน์ซ้ำทำให้ subquery นับหน้าของ paginate() พัง: Duplicate column name 'id')
        $allColumns = $query->getQuery()->columns === null ? "{$table}.*, " : '';

        return $query->joinSub($shops, 'fm_shop', 'fm_shop.fm_shop_id', '=', "{$table}.seller_id")
            ->selectRaw("{$allColumns}({$effLat}) AS shop_latitude, ({$effLng}) AS shop_longitude, fm_shop.fm_shop_open AS shop_is_open, fm_shop.promo_tier, fm_shop.promo_order, (
                6371 * acos(LEAST(1, GREATEST(-1,
                    cos(radians(?)) * cos(radians({$effLat}))
                    * cos(radians({$effLng}) - radians(?))
                    + sin(radians(?)) * sin(radians({$effLat}))
                )))
            ) AS distance_km", [$lat, $lng, $lat])
            ->having('distance_km', '<=', $radiusKm)
            ->orderByDesc('shop_is_open')
            ->orderBy('distance_km');
    }

    /**
     * Scope: เรียงผลค้นหาใกล้ฉันใหม่ (ใช้ต่อจาก scopeNearby เท่านั้น)
     *
     * ร้านที่เปิดอยู่ขึ้นก่อนเสมอ (สั่งได้จริง) แล้วตามที่เลือก · เท่ากัน = ใกล้กว่าขึ้นก่อน
     * recommended = โฆษณา → แอดมินเลือก → ดาวเยอะ → ใกล้สุด (ต้องแสดงป้ายจาก FreshMarketSeller::recommendation())
     *
     * scopeNearby เรียงตามระยะไว้แล้ว ถ้าแค่ต่อ orderBy('price') ราคาจะไม่มีผลเลย จึงต้องล้างลำดับเดิมก่อน
     */
    public function scopeSortNearby($query, ?string $sort)
    {
        $table = $query->getModel()->getTable();
        $order = match ($sort) {
            'recommended' => [['promo_tier', 'asc'], ['promo_order', 'asc']],
            'price_asc' => [[$table.'.price', 'asc']],
            'price_desc' => [[$table.'.price', 'desc']],
            'newest' => [[$table.'.created_at', 'desc']],
            'popular' => [[$table.'.order_count', 'desc']],
            default => [],
        };

        $query->reorder()->orderByDesc('shop_is_open');
        foreach ($order as [$column, $direction]) {
            $query->orderBy($column, $direction);
        }

        return $query->orderBy('distance_km');
    }

    /**
     * พิกัดที่แสดงให้ผู้ซื้อ: ผลจาก scopeNearby (ตำแหน่งร้านตอนนี้) → ถ้าไม่ได้ค้นหาใกล้ฉัน ใช้กติกาเดียวกันจากข้อมูลร้าน
     *
     * @return array{latitude: ?float, longitude: ?float}
     */
    public function displayCoordinates(): array
    {
        $attributes = $this->getAttributes();

        if (array_key_exists('shop_latitude', $attributes)) {
            return [
                'latitude' => $attributes['shop_latitude'] !== null ? (float) $attributes['shop_latitude'] : null,
                'longitude' => $attributes['shop_longitude'] !== null ? (float) $attributes['shop_longitude'] : null,
            ];
        }

        $seller = $this->relationLoaded('seller') ? $this->seller : null;

        if ($seller && $seller->isMobileShop()) {
            $location = $seller->publicLocation();

            return [
                'latitude' => $location['latitude'] ?? null,
                'longitude' => $location['longitude'] ?? null,
            ];
        }

        // ร้านประจำที่: หมุดร้านก่อน (จุดที่ไรเดอร์ไปรับของ) ร้านไม่ได้ปักหมุด = พิกัดสินค้า
        if ($seller?->hasPickupLocation()) {
            return ['latitude' => (float) $seller->latitude, 'longitude' => (float) $seller->longitude];
        }

        return [
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
        ];
    }

    /**
     * Scope: ค้นหาตามคำค้น
     */
    public function scopeSearch($query, string $keyword)
    {
        return $query->where(function ($q) use ($keyword) {
            $q->where('title', 'LIKE', "%{$keyword}%")
                ->orWhere('description', 'LIKE', "%{$keyword}%");
        });
    }

    /**
     * Scope: กรองตามหมวดหมู่ (รับ id หรือ slug, รวมหมวดหมู่ลูก)
     * ไม่พบหมวดหมู่ = ผลลัพธ์ว่าง (ไม่ใช่ TypeError แบบเดิม)
     */
    public function scopeInCategory($query, int|string $category)
    {
        $ids = FreshMarketCategory::resolveIds($category);

        if (empty($ids)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('category_id', $ids);
    }

    /**
     * Scope: กรองตามช่วงราคา
     */
    public function scopePriceRange($query, ?float $min = null, ?float $max = null)
    {
        if ($min !== null) {
            $query->where('price', '>=', $min);
        }
        if ($max !== null) {
            $query->where('price', '<=', $max);
        }

        return $query;
    }

    // ===== Accessors =====

    /**
     * รูปภาพหลัก
     */
    public function getPrimaryImageAttribute(): ?string
    {
        if ($this->main_image_url) {
            return $this->main_image_url;
        }

        $images = $this->images;

        return $images[0] ?? null;
    }

    /**
     * ชื่อเดิมที่หน้าเว็บเก่าเรียก (image_url) → รูปหลัก
     */
    public function getImageUrlAttribute(): ?string
    {
        return $this->primary_image;
    }

    /**
     * ชื่อเดิมที่หน้าแอดมินเก่าเรียก (original_price) → ราคาก่อนลด
     */
    public function getOriginalPriceAttribute(): ?float
    {
        return $this->compare_at_price !== null ? (float) $this->compare_at_price : null;
    }

    /**
     * ชื่อเดิมที่หน้าเว็บเก่าเรียก (cashback_percent) → เปอร์เซ็นต์แคชแบ็ค (0 = ไม่มี → null ซ่อนป้าย)
     */
    public function getCashbackPercentAttribute(): ?float
    {
        $percent = (float) $this->cashback_percentage;

        return $percent > 0 ? $percent : null;
    }

    /**
     * ราคาก่อนลดในหน่วยราคาออนไลน์ (ที่ผู้ซื้อเห็น) — ร้านกรอก compare_at_price เป็นราคาร้าน
     * แต่ price เป็นราคาออนไลน์ (ราคาร้าน + GP) → คูณด้วยสัดส่วนเดียวกันก่อนแสดงคู่กับ price
     */
    public function getOnlineCompareAtPriceAttribute(): ?float
    {
        if ($this->compare_at_price === null || (float) $this->compare_at_price <= 0) {
            return null;
        }

        $compare = (float) $this->compare_at_price;
        $store = $this->store_price !== null ? (float) $this->store_price : 0.0;

        return $store > 0 ? round($compare * ((float) $this->price / $store), 2) : $compare;
    }

    /**
     * เปอร์เซ็นต์ส่วนลด (เทียบราคาก่อนลดกับราคาขายในหน่วยเดียวกัน)
     */
    public function getDiscountPercentageAttribute(): float
    {
        $compare = $this->online_compare_at_price;

        if (! $compare || $compare <= (float) $this->price) {
            return 0;
        }

        return round(($compare - (float) $this->price) / $compare * 100, 1);
    }

    // ===== Methods =====

    /**
     * เพิ่มจำนวนวิว
     */
    public function incrementViews(): void
    {
        $this->increment('view_count');
    }

    /**
     * ตรวจสอบว่าสินค้ายังพร้อมขาย (ไม่ตัดสต็อก = ไม่ต้องดูจำนวนคงเหลือ)
     */
    public function isAvailableForPurchase(): bool
    {
        return $this->status === 'active'
            && $this->is_available
            && (! $this->tracksStock() || $this->quantity_available > 0);
    }

    /**
     * สินค้านี้ตัดสต็อกหรือไม่ (คอลัมน์ยังไม่มี/ค่า null = ตัดสต็อกตามเดิม)
     */
    public function tracksStock(): bool
    {
        $value = $this->getAttributes()['track_stock'] ?? null;

        return $value === null ? true : (bool) $value;
    }

    /**
     * จำนวนสูงสุดที่สั่งได้ต่อครั้ง (ไม่ตัดสต็อก = 999)
     */
    public function getMaxOrderQuantityAttribute(): int
    {
        if (! $this->tracksStock()) {
            return 999;
        }

        return max(0, min(999, (int) $this->quantity_available));
    }

    /**
     * ร้านของสินค้านี้เปิดให้ผู้ซื้อเห็นอยู่หรือไม่ (เปิด, ไม่ถูกระงับ, ยืนยันแล้ว — กฎเดียวกับ FreshMarketSeller::isVisibleToBuyers)
     */
    public function sellerIsVisible(): bool
    {
        $seller = $this->seller;

        return $seller !== null && $seller->isVisibleToBuyers();
    }

    /**
     * จองสต็อกแบบ atomic (ต้องเรียกใน transaction)
     *
     * ลดจำนวนเฉพาะเมื่อยังมีพอ (conditional update) — สองคนสั่งชิ้นสุดท้ายพร้อมกัน
     * จะสำเร็จแค่คนเดียว ไม่มีทางติดลบ
     *
     * @return bool true = จองสำเร็จ
     */
    public static function reserveStock(int $listingId, int $quantity): bool
    {
        if ($quantity < 1) {
            return false;
        }

        $affected = static::whereKey($listingId)
            ->where('quantity_available', '>=', $quantity)
            ->update([
                'quantity_available' => DB::raw('quantity_available - '.(int) $quantity),
                'order_count' => DB::raw('order_count + 1'),
                'updated_at' => now(),
            ]);

        if ($affected !== 1) {
            return false;
        }

        // ของหมดพอดี → ปิดการขายอัตโนมัติ
        static::whereKey($listingId)
            ->where('quantity_available', '<=', 0)
            ->where('status', 'active')
            ->update(['status' => 'sold_out', 'is_available' => false]);

        return true;
    }

    /**
     * คืนสต็อก (ยกเลิกออเดอร์ก่อนส่งมอบ) — sold_out ที่กลับมามีของจะเปิดขายอีกครั้ง
     */
    public static function releaseStock(int $listingId, int $quantity): void
    {
        if ($quantity < 1) {
            return;
        }

        static::withTrashed()->whereKey($listingId)->update([
            'quantity_available' => DB::raw('quantity_available + '.(int) $quantity),
            'order_count' => DB::raw('CASE WHEN order_count > 0 THEN order_count - 1 ELSE 0 END'),
            'updated_at' => now(),
        ]);

        static::whereKey($listingId)
            ->where('status', 'sold_out')
            ->where('quantity_available', '>', 0)
            ->update(['status' => 'active', 'is_available' => true]);
    }

    /**
     * คืนสต็อกของรายการที่คืนเงิน (ผู้กดเลือกเอง) — ออเดอร์ยังนับเป็นยอดสั่งอยู่ จึงไม่ลด order_count
     */
    public static function returnRefundedStock(int $listingId, int $quantity): void
    {
        if ($quantity < 1) {
            return;
        }

        static::withTrashed()->whereKey($listingId)->update([
            'quantity_available' => DB::raw('quantity_available + '.(int) $quantity),
            'updated_at' => now(),
        ]);

        static::whereKey($listingId)
            ->where('status', 'sold_out')
            ->where('quantity_available', '>', 0)
            ->update(['status' => 'active', 'is_available' => true]);
    }

    /**
     * ลดจำนวนสินค้า (คงไว้เพื่อความเข้ากันได้ — ใช้ reserveStock แทน)
     *
     * @deprecated ใช้ FreshMarketListing::reserveStock() ภายใน transaction
     */
    public function decrementStock(int $quantity = 1): void
    {
        if (! static::reserveStock((int) $this->id, $quantity)) {
            throw new \App\Exceptions\FreshMarketException('สินค้าไม่เพียงพอ', 'OUT_OF_STOCK', 409);
        }

        $this->refresh();
    }
}
