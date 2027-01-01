<?php

namespace App\Models;

use App\Models\Concerns\CalculatesEarnings;
use App\Models\Concerns\HeldByPhotoReview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use CalculatesEarnings, HeldByPhotoReview, SoftDeletes;

    protected $fillable = [
        'seller_id',
        'store_id',
        'category_id',
        'name',
        'slug',
        'sku',
        'barcode',
        'description',
        'short_description',
        'price',
        // 🏪 ราคาร้าน (รับที่ร้าน/ขายหน้าร้าน) — price = ราคาออนไลน์ (ราคาร้าน + GP) ซิงก์โดย OnlinePriceSync
        'store_price',
        'price_coins',
        // 🪙 ราคา TPIX คงที่ (ไม่บังคับ) — มีผลเฉพาะสินค้า Official Shop (TpixPriceService::fixedPriceFor)
        //    ❗ ห้ามเปิดให้ฟอร์ม/API ของผู้ขายทั่วไปส่งค่านี้ (ตั้งเหรียญต่ำแล้วซื้อเอง = ได้เงินบาทเต็ม)
        'price_tpix',
        'allow_coin_purchase',
        'compare_at_price',
        // ⚡ ดีลจริง — ยืนยันราคาลดกับปลายทาง (Lazada) ครั้งล่าสุดเมื่อไหร่ + ลดกี่ %
        //    Flash Deals หน้าแรกคัดจาก 2 ตัวนี้ ไม่ใช่จาก compare_at_price ลอย ๆ
        'deal_verified_at',
        'deal_discount_percent',
        'cost_price',
        'stock_quantity',
        'low_stock_threshold',
        'track_inventory',
        'stock_status',
        'brand',
        'weight',
        'dimensions',
        'main_image_url',
        'image_urls',
        'attributes',
        'has_variants',
        'parent_product_id',
        // ระบบตัวเลือกสินค้า (2026-12-20) — ดู ProductVariantService
        'variant_options',
        'variant_values',
        'variant_label',
        'variant_signature',
        'variant_sort',
        'commission_rate',
        'customer_cashback',
        'cashback_percentage',
        'vat_percentage',
        'pv_value',
        'platform_fee_percentage',
        'requires_rental',
        'linked_bot_rental_id',
        'meta_title',
        'meta_description',
        'tags',
        'is_active',
        'is_featured',
        'is_hidden',
        'is_virtual',
        // Affiliate (สินค้าจากแพลตฟอร์มนอก — ปุ่มซื้อวิ่งไปลิงก์ค่าคอม)
        'is_affiliate',
        'affiliate_url',
        'external_platform',
        'external_product_id',
        'shipping_speed',
        // Shipping fields
        'shipping_method',
        'shipping_fee',
        'shipping_fee_additional',
        'shipping_weight_kg',
        'free_shipping_min_amount',
        'is_public_approved',
        'public_approved_at',
        'public_approved_by',
        'published_at',
        'view_count',
        'sales_count',
        'rating_average',
        'rating_count',
        // Block fields
        'is_blocked',
        'blocked_at',
        'blocked_by',
        'block_reason',
        'unblocked_at',
        'unblocked_by',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'store_price' => 'decimal:2',
        'price_coins' => 'decimal:2',
        'price_tpix' => 'decimal:8',
        'allow_coin_purchase' => 'boolean',
        'compare_at_price' => 'decimal:2',
        'deal_verified_at' => 'datetime',
        'deal_discount_percent' => 'integer',
        'cost_price' => 'decimal:2',
        'stock_quantity' => 'integer',
        'low_stock_threshold' => 'integer',
        'track_inventory' => 'boolean',
        'weight' => 'decimal:2',
        'image_urls' => 'array',
        'attributes' => 'array',
        'has_variants' => 'boolean',
        'variant_options' => 'array',
        'variant_values' => 'array',
        'variant_sort' => 'integer',
        'commission_rate' => 'decimal:2',
        'customer_cashback' => 'decimal:2',
        'cashback_percentage' => 'decimal:2',
        'vat_percentage' => 'decimal:2',
        'pv_value' => 'decimal:2',
        'platform_fee_percentage' => 'decimal:2',
        'requires_rental' => 'boolean',
        'tags' => 'array',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'is_hidden' => 'boolean',
        'source_hidden_at' => 'datetime',
        'is_virtual' => 'boolean',
        'is_affiliate' => 'boolean',
        // Shipping casts
        'shipping_fee' => 'decimal:2',
        'shipping_fee_additional' => 'decimal:2',
        'shipping_weight_kg' => 'decimal:3',
        'free_shipping_min_amount' => 'decimal:2',
        'is_public_approved' => 'boolean',
        'public_approved_at' => 'datetime',
        'published_at' => 'datetime',
        'view_count' => 'integer',
        'sales_count' => 'integer',
        'rating_average' => 'decimal:2',
        'rating_count' => 'integer',
        // Block casts
        'is_blocked' => 'boolean',
        'blocked_at' => 'datetime',
        'unblocked_at' => 'datetime',
    ];

    /**
     * Accessors to append to model's array/JSON form
     */
    protected $appends = [
        'primary_image',
        'primary_image_url',
    ];

    /**
     * Accessor: แปลง main_image_url เป็น URL ที่ใช้งานได้
     *
     * รองรับทั้ง full URL (https://...) และ relative path (products/xxx.webp)
     * แก้ปัญหา: ภาพไม่แสดงในหน้า shop/show เพราะ relative path ถูก resolve
     * ผิดเป็น /shop/products/xxx.webp แทน /storage/products/xxx.webp
     *
     * @param  string|null  $value  ค่า raw จาก database
     * @return string|null URL ที่ใช้งานได้
     */
    public function getMainImageUrlAttribute($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        // เป็น full URL อยู่แล้ว (https://... หรือ http://...)
        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return $value;
        }

        // เป็น relative path → แปลงด้วย Storage::url()
        return Storage::url($value);
    }

    public function sellingColumn(): string
    {
        return 'is_active';
    }

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            if (empty($product->slug)) {
                // 🔗 (2026-09-25) SELLER-18: ใช้ตัวสร้าง slug กลาง (รองรับชื่อไทย + ไม่ชน unique)
                $product->slug = static::generateUniqueSlug((string) $product->name);
            }
            if (empty($product->sku)) {
                $product->sku = 'PRD-'.strtoupper(Str::random(8));
            }
        });

        // 🎨 แถวตัวเลือก (สี/ขนาด) ต้องซ่อนจากรายการเสมอ — ตัวนำเข้า Lazada ตั้ง is_hidden=false ให้ทุกชิ้นที่มันแตะ
        static::saving(function ($product) {
            if ($product->parent_product_id) {
                $product->is_hidden = true;
            }
        });
    }

    /**
     * สินค้าหลักของแถวตัวเลือกที่ลิงก์นี้ชี้ไป (null = ลิงก์นี้ไม่ใช่ตัวเลือก)
     *
     * ต้องเรียกก่อนกรองการมองเห็น เพราะแถวตัวเลือกซ่อนอยู่เสมอ ไม่งั้นลิงก์เก่าของสินค้าที่ถูกรวมจะเป็น 404
     */
    public static function optionParentFor(string $slugOrId): ?Product
    {
        return static::whereNotNull('parent_product_id')
            ->where(fn ($q) => $q->where('slug', $slugOrId)->when(is_numeric($slugOrId), fn ($id) => $id->orWhere('id', $slugOrId)))
            ->first()?->variantParent();
    }

    /**
     * สร้าง slug ที่ไม่ซ้ำ (products.slug มี unique index)
     *
     * - Str::slug คืนค่าว่างกับชื่อภาษาไทย → ใช้ตัวอักษร/ตัวเลขทุกภาษา (Unicode) แทน
     * - ซ้ำกับสินค้าอื่น (รวมที่ถูก soft delete เพราะ unique index ยังนับ) → ต่อท้าย -2, -3 ... แล้วสุ่ม
     *
     * @param  int|null  $ignoreId  id ของสินค้าที่กำลังแก้ (ไม่นับว่าซ้ำกับตัวเอง)
     */
    public static function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = preg_replace('/\s+/u', '-', trim($name)) ?? '';
            $base = preg_replace('/[^\p{L}\p{M}\p{N}\-]/u', '', $base) ?? '';
            $base = mb_strtolower(trim($base, '-'));
        }

        // เผื่อที่ให้คำต่อท้าย (คอลัมน์ยาว 255)
        $base = mb_substr($base, 0, 200);
        if ($base === '') {
            $base = 'product';
        }

        $exists = function (string $slug) use ($ignoreId): bool {
            return static::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();
        };

        $slug = $base;
        for ($i = 2; $exists($slug); $i++) {
            $slug = $i <= 20 ? "{$base}-{$i}" : $base.'-'.strtolower(Str::random(6));
            if ($i > 40) {
                break;
            }
        }

        return $slug;
    }

    /**
     * เหตุผลที่สินค้านี้สั่งซื้อไม่ได้ในตอนนี้ (null = สั่งได้)
     *
     * ใช้ร่วมกันทั้งตะกร้าเว็บ ตะกร้าแอป และ checkout — กันสินค้าที่ถูกซ่อน/ถูกบล็อก/ยังไม่เปิดขาย
     * หรือร้านที่ถูกระงับ หลุดเข้าออเดอร์ (SELLER-20, SHOP-19)
     */
    public function purchaseBlockReason(): ?string
    {
        if (method_exists($this, 'trashed') && $this->trashed()) {
            return 'สินค้านี้ถูกลบแล้ว';
        }

        // 🎨 ตัวเลือกสินค้า (2026-12-20): สินค้าหลักที่มีตัวเลือก ซื้อตรงไม่ได้ ต้องเลือกตัวเลือกก่อน
        //    ส่วนแถวตัวเลือก (ซ่อนจากรายการเสมอ) ใช้สถานะของสินค้าหลักแทนของตัวเอง
        if ($this->hasVariantOptions()) {
            return 'กรุณาเลือกตัวเลือกสินค้า';
        }
        if ($this->isVariant()) {
            if (! $this->is_active) {
                return 'ตัวเลือกนี้ปิดการขายแล้ว';
            }
            $parent = $this->variantParent();
            if (! $parent) {
                return 'สินค้านี้ถูกลบแล้ว';
            }

            return $parent->purchaseBlockReasonForVariant();
        }

        return $this->ownPurchaseBlockReason();
    }

    /**
     * เหตุผลที่ซื้อแถวตัวเลือกของสินค้านี้ไม่ได้ (ใช้สถานะของสินค้าหลัก ข้ามเงื่อนไข "ต้องเลือกตัวเลือก")
     */
    public function purchaseBlockReasonForVariant(): ?string
    {
        if (method_exists($this, 'trashed') && $this->trashed()) {
            return 'สินค้านี้ถูกลบแล้ว';
        }

        return $this->ownPurchaseBlockReason();
    }

    /**
     * แถวนี้เป็นตัวเลือกย่อยของสินค้าหลักหรือไม่
     */
    public function isVariant(): bool
    {
        return ! empty($this->parent_product_id);
    }

    /**
     * สินค้าหลักที่ตั้งกลุ่มตัวเลือกไว้ (ต้องเลือกตัวเลือกก่อนซื้อ)
     */
    public function hasVariantOptions(): bool
    {
        return ! $this->isVariant() && is_array($this->variant_options) && count($this->variant_options) > 0;
    }

    /**
     * ราคาต่ำสุดและสูงสุดของตัวเลือกที่ซื้อได้ตอนนี้ ตามสินค้าหลัก (ไม่มีตัวเลือกที่ซื้อได้ = ไม่อยู่ในผลลัพธ์)
     *
     * ราคาของสินค้าหลักคือราคาตัวเลือกที่ถูกสุด โชว์ตัวเดียวจะดูเหมือนขายทุกแบบราคานั้น
     *
     * @param  array<int, int>  $parentIds
     * @return array<int, array{0: float, 1: float}>
     */
    public static function optionPriceRanges(array $parentIds): array
    {
        return $parentIds === [] ? [] : static::query()->toBase()
            ->whereIn('parent_product_id', $parentIds)->whereNull('deleted_at')->where('is_active', true)
            ->where(fn ($q) => $q->where('track_inventory', false)->orWhere('stock_quantity', '>', 0))
            ->groupBy('parent_product_id')->selectRaw('parent_product_id, MIN(price) as low, MAX(price) as high')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->parent_product_id => [(float) $r->low, (float) $r->high]])->all();
    }

    /** ตัวเลือกที่ซื้อได้มีราคาไม่เท่ากัน (การ์ดสินค้าต้องบอกว่าเป็นราคาเริ่มต้น) */
    public function hasPriceRange(): bool
    {
        [$low, $high] = $this->hasVariantOptions() ? (self::optionPriceRanges([$this->id])[$this->id] ?? [0, 0]) : [0, 0];

        return $high > $low;
    }

    /**
     * สินค้าหลักของแถวตัวเลือก (รวมที่ถูกลบแล้ว เพื่อบอกเหตุผลได้ถูก)
     */
    public function variantParent(): ?Product
    {
        if (! $this->isVariant()) {
            return null;
        }
        if ($this->relationLoaded('parentProduct')) {
            return $this->getRelation('parentProduct');
        }

        $parent = static::withTrashed()->find($this->parent_product_id);
        $this->setRelation('parentProduct', $parent);

        return $parent;
    }

    /**
     * เหตุผลที่ซื้อไม่ได้จากสถานะของแถวนี้เอง (ปิดขาย/ซ่อน/ถูกบล็อก/ร้านปิด ฯลฯ)
     */
    protected function ownPurchaseBlockReason(): ?string
    {
        if ($this->photoHeld()) {
            return 'สินค้านี้ยังไม่เปิดขาย';
        }
        if (! $this->is_active) {
            return 'สินค้านี้ปิดการขายแล้ว';
        }
        if ($this->is_blocked) {
            return 'สินค้านี้ถูกระงับการขาย';
        }
        if ($this->is_hidden) {
            return 'สินค้านี้ไม่เปิดขายในขณะนี้';
        }
        if ($this->published_at === null || $this->published_at->isFuture()) {
            return 'สินค้านี้ยังไม่เปิดขาย';
        }
        if ($this->is_affiliate) {
            return 'สินค้านี้ต้องสั่งซื้อที่ร้านต้นทาง';
        }
        // ข้อ 11 (เจ้าของตัดสิน 2026-12-19): ปิดสินค้าแบบเติมกระเป๋า — เดิมเติมเงินตามราคาสินค้า ไม่ใช่ยอดที่จ่ายจริง
        //    ให้ใช้หน้าเติมเงินของกระเป๋าแทน (รายการ wallet_topup ที่ตรวจยอดจริง)
        if ($this->isWalletTopupProduct()) {
            return 'แพ็กเกจเติมเงินปิดแล้ว กรุณาเติมเงินที่หน้ากระเป๋าเงิน';
        }

        $store = $this->resolveStore();
        if ($store && (! $store->is_active || in_array($store->status, ['suspended', 'closed'], true))) {
            return 'ร้านค้านี้ปิดให้บริการชั่วคราว';
        }

        return null;
    }

    /** slug หมวดสินค้าแบบเติมกระเป๋า (ปิดขายแล้ว 2026-12-19) */
    public const WALLET_TOPUP_CATEGORY_SLUG = 'wallet-topup';

    /**
     * สินค้าในหมวดเติมกระเป๋าหรือไม่ (ใช้ relation ที่โหลดไว้ถ้ามี ไม่งั้นถามหมวดครั้งเดียว)
     */
    public function isWalletTopupProduct(): bool
    {
        if (! $this->category_id) {
            return false;
        }

        $slug = $this->relationLoaded('category')
            ? $this->getRelation('category')?->slug
            : ProductCategory::whereKey($this->category_id)->value('slug');

        return $slug === self::WALLET_TOPUP_CATEGORY_SLUG;
    }

    /**
     * ร้านของสินค้า: products.store_id → ร้าน (ร้านแรก) ของผู้ขาย
     */
    public function resolveStore(): ?VendorStore
    {
        if ($this->store_id) {
            $store = $this->relationLoaded('store') ? $this->getRelation('store') : $this->store;
            if ($store instanceof VendorStore) {
                return $store;
            }
        }

        if (! $this->seller_id) {
            return null;
        }

        return VendorStore::currentFor((int) $this->seller_id);
    }

    /**
     * Get the seller of this product
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * ร้านค้าเจ้าของสินค้า
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class, 'store_id');
    }

    /**
     * Get the category
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * Get the parent product (for variants)
     */
    public function parentProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'parent_product_id');
    }

    /**
     * Get all variants of this product
     */
    public function variants(): HasMany
    {
        return $this->hasMany(Product::class, 'parent_product_id');
    }

    /**
     * Get all images
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id')->orderBy('sort_order');
    }

    /**
     * Get all reviews
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class, 'product_id');
    }

    /**
     * Get approved reviews
     */
    public function approvedReviews(): HasMany
    {
        return $this->reviews()->where('is_approved', true);
    }

    /**
     * Get order items
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'product_id');
    }

    /**
     * Get linked bot rental
     */
    public function linkedBotRental(): BelongsTo
    {
        return $this->belongsTo(AiBotRental::class, 'linked_bot_rental_id');
    }

    /**
     * ผู้ที่บล็อกสินค้า (Admin)
     */
    public function blockedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    /**
     * ผู้ที่ปลดบล็อกสินค้า (Admin)
     */
    public function unblockedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unblocked_by');
    }

    /**
     * รายการใน Official Shop
     */
    public function officialShopProducts(): HasMany
    {
        return $this->hasMany(OfficialShopProduct::class, 'product_id');
    }

    /**
     * โปรโมทสินค้าใหม่
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function newProductPromotion()
    {
        return $this->hasOne(NewProductPromotion::class, 'product_id');
    }

    /**
     * สินค้าขายดีรายเดือน
     */
    public function bestSellerRecords(): HasMany
    {
        return $this->hasMany(BestSellerMonthly::class, 'product_id');
    }

    /**
     * Scope: Only active products
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Scope: สินค้าที่ไม่ถูกบล็อก
     */
    public function scopeNotBlocked($query)
    {
        return $query->where('is_blocked', false);
    }

    /**
     * Scope: สินค้าที่ถูกบล็อก
     */
    public function scopeBlocked($query)
    {
        return $query->where('is_blocked', true);
    }

    /**
     * Scope: Only featured products
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope: สินค้าที่ไม่ถูกซ่อน (แสดงในหน้าเว็บ)
     *
     * is_hidden = ร้านหรือแอดมินซ่อนเอง · source_hidden_at = สินค้าลิงก์ที่ซื้อที่ Lazada ไม่ได้แล้ว (OutsideStockWatch)
     *
     * ใช้สำหรับ: storefront, marketplace, search results
     */
    public function scopeVisible($query)
    {
        return $query->where('is_hidden', false)->whereNull('source_hidden_at');
    }

    /**
     * Scope: สินค้าที่ถูกซ่อน
     *
     * ใช้สำหรับ: admin panel filter
     */
    public function scopeHidden($query)
    {
        return $query->where('is_hidden', true);
    }

    /**
     * Scope: สินค้าที่พร้อมแสดงในหน้าเว็บ (active + visible + not blocked)
     *
     * ใช้สำหรับ: public product listings
     */
    public function scopePublicVisible($query)
    {
        return $query->active()
            ->visible()
            ->notBlocked();
    }

    /**
     * Scope: สินค้าที่ผู้ชมคนนี้เปิดหน้ารายละเอียดได้
     *
     * 🐛 แก้ 2026-12-18: หน้ารายละเอียดสินค้า (/shop/{slug}, /store/{ร้าน}/product/{slug}, /official-shop/{slug})
     *   เดิมไม่กรองอะไรเลย → สินค้าที่ปิดขาย/ซ่อน/ถูกบล็อก/ยังไม่เผยแพร่ เปิดดูได้จากลิงก์ตรง
     *   - บุคคลทั่วไป = เฉพาะ publicVisible() และสินค้าลิงก์ที่พักขายเพราะต้นทางไม่มีของ
     *   - เจ้าของสินค้า (ผู้ขาย) และแอดมิน = ยังเปิดดูตัวอย่างได้
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  mixed  $viewer  ผู้ใช้ที่ล็อกอินอยู่ (null = ผู้เยี่ยมชม)
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeViewableBy($query, $viewer = null)
    {
        $viewer = $viewer instanceof User ? $viewer : null;

        if ($viewer && $viewer->hasRole(['admin', 'super_admin'])) {
            return $query;
        }

        return $query->where(function ($q) use ($viewer) {
            // ลิงก์เก่าของสินค้าที่ซื้อที่ Lazada ไม่ได้แล้วยังเปิดได้ หน้านั้นบอกว่าพักขายและไม่มีปุ่มซื้อ
            $q->where(fn ($visible) => $visible->active()->where('is_hidden', false)->notBlocked());

            if ($viewer) {
                $q->orWhere('seller_id', $viewer->id);
            }
        });
    }

    /**
     * Scope: แถวที่หยิบขายได้ตรง ๆ (หน้าขายหน้าร้าน) = ไม่รวมสินค้าหลักที่มีตัวเลือก สี/ขนาด
     *
     * เงื่อนไขเดียวกับ hasVariantOptions() — แถวตัวเลือกยังอยู่ในผลลัพธ์ (ชื่อมีตัวเลือกต่อท้าย)
     * ยกเว้นตัวเลือกของสินค้าที่ร้านปิดขายหรือลบแล้ว (กติกาเดียวกับหน้าร้าน e-commerce)
     */
    public function scopeSellableRows($query)
    {
        return $query->where(fn ($q) => $q
            ->whereHas('parentProduct', fn ($parent) => $parent->where('is_active', true))
            ->orWhere(fn ($own) => $own->whereNull('parent_product_id')
                ->where(fn ($options) => $options->whereNull('variant_options')->orWhereJsonLength('variant_options', 0))));
    }

    /**
     * Scope: สินค้าหนึ่งชิ้น = หนึ่งแถว — ตัดแถวตัวเลือก (สี/ขนาด) ออก ให้ไปเลือกในหน้าสินค้าหลัก
     *
     * ใช้กับทุกหน้าที่ "แสดงหรือนับสินค้า" โดยไม่ได้กรอง visible() ไม่งั้นสินค้า 1 ชิ้นที่มี 10 สีจะขึ้นเป็น 10 ชิ้น
     */
    public function scopeMainRows($query)
    {
        return $query->whereNull($query->qualifyColumn('parent_product_id'));
    }

    /**
     * Scope: ค้นสินค้าที่หน้าขายหน้าร้าน — ชื่อ / SKU / บาร์โค้ด รวมรหัสของสินค้าหลัก
     *
     * ป้ายบาร์โค้ดมักติดรหัสสินค้าหลัก ยิงแล้วต้องได้ตัวเลือก (สี/ขนาด) ของสินค้านั้นมาให้เลือก
     */
    public function scopePosSearch($query, ?string $search)
    {
        $like = '%'.$search.'%';

        return $query->where(fn ($q) => $q->where('name', 'like', $like)
            ->orWhere('sku', 'like', $like)
            ->orWhere('barcode', 'like', $like)
            ->orWhereHas('parentProduct', fn ($parent) => $parent->where('sku', 'like', $like)->orWhere('barcode', 'like', $like)));
    }

    /**
     * รหัสของสินค้าหลัก (SKU / บาร์โค้ด ตัวพิมพ์เล็ก) สำหรับแถวตัวเลือก — หน้าขายใช้จับคู่ตอนยิงบาร์โค้ด
     *
     * @return array<int, string>
     */
    public function parentCodes(): array
    {
        $parent = $this->variantParent();

        return array_values(array_unique(array_filter([
            mb_strtolower((string) $parent?->sku),
            mb_strtolower((string) $parent?->barcode),
        ])));
    }

    /**
     * Scope: In stock products
     */
    public function scopeInStock($query)
    {
        return $query->where('stock_status', 'in_stock')
            ->where(function ($q) {
                $q->where('track_inventory', false)
                    ->orWhere('stock_quantity', '>', 0);
            });
    }

    /**
     * Scope: Low stock products
     */
    public function scopeLowStock($query)
    {
        return $query->where('track_inventory', true)
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
            ->where('stock_quantity', '>', 0);
    }

    /**
     * Scope: Out of stock products
     */
    public function scopeOutOfStock($query)
    {
        return $query->where('track_inventory', true)
            ->where('stock_quantity', '<=', 0);
    }

    /**
     * Scope: สินค้าของ Official Shop
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeOfficialShop($query)
    {
        return $query->where('seller_id', self::findOfficialSellerId() ?? 0);
    }

    /**
     * Scope: สินค้าของ Seller ทั่วไป (ไม่ใช่ Official Shop)
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeNotOfficialShop($query)
    {
        return $query->where('seller_id', '!=', self::findOfficialSellerId() ?? 0);
    }

    /**
     * ร้านค้าทางการเปิดให้ลูกค้าเห็นไหม — เปิดเมื่อมีสินค้าจริงพร้อมขายอย่างน้อย 1 ชิ้น
     *
     * ยังไม่มีสินค้า = ซ่อนลิงก์ การ์ดร้าน แท็บ และเมนูทุกจุด ใส่สินค้าจริงเมื่อไรกลับมาแสดงเอง
     */
    public static function officialShopOpen(): bool
    {
        // ท้ายเว็บใช้ทุกหน้า: ฐานข้อมูลสะดุดต้องไม่ทำให้ทั้งหน้าล้ม
        return (bool) rescue(fn () => self::query()->publicVisible()->inStock()->officialShop()->exists(), false, false);
    }

    /** ช่องจำ id ผู้ขายของ Official Shop ใน container (อายุเท่ากับแอปรอบนั้น) */
    private const OFFICIAL_SELLER_BINDING = 'shop.official_seller_id';

    /**
     * ผู้ขายของ Official Shop คือใคร (null = ยังไม่มีบัญชี) — ใช้ตอน "เทียบว่าใช่ร้านทางการไหม" ไม่สร้างบัญชีให้
     *
     * จำไว้ใน container ไม่ใช่ static: static อยู่ข้ามการบูตแอปในโปรเซสเดียวกัน พอ id เดิมไปเป็นของสมาชิกคนอื่น
     * ร้านนั้นจะถูกมองเป็นร้านทางการและไม่ถูกคิด GP
     */
    public static function findOfficialSellerId(): ?int
    {
        if (app()->bound(self::OFFICIAL_SELLER_BINDING)) {
            return app(self::OFFICIAL_SELLER_BINDING);
        }

        $id = User::where('email', self::officialSellerEmail())->value('id');
        if ($id === null) {
            return null;
        }

        app()->instance(self::OFFICIAL_SELLER_BINDING, (int) $id);

        return (int) $id;
    }

    /**
     * ดึง Official Shop Seller ID ไว้บันทึกเป็นผู้ขาย — ยังไม่มีบัญชี = สร้างให้
     */
    public static function getOfficialSellerId(): int
    {
        $id = self::findOfficialSellerId();
        if ($id !== null) {
            return $id;
        }

        $seller = User::create([
            'name' => config('shop.official_shop.name', 'Official Shop'),
            'email' => self::officialSellerEmail(),
            'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(32)),
            'role' => 'seller',
            'email_verified_at' => now(),
        ]);
        app()->instance(self::OFFICIAL_SELLER_BINDING, (int) $seller->id);

        return (int) $seller->id;
    }

    private static function officialSellerEmail(): string
    {
        return (string) config('shop.official_shop.seller_email', 'official-shop@thaiprompt.com');
    }

    /**
     * ตรวจสอบว่าสินค้านี้เป็นของ Official Shop หรือไม่
     */
    public function isOfficialShopProduct(): bool
    {
        $officialSellerId = self::findOfficialSellerId();

        return $officialSellerId !== null && (int) $this->seller_id === $officialSellerId;
    }

    /**
     * Check if product is in stock
     */
    public function isInStock(): bool
    {
        if ($this->source_hidden_at !== null) {
            return false;
        }

        if (! $this->track_inventory) {
            return true;
        }

        return $this->stock_quantity > 0 && $this->stock_status === 'in_stock';
    }

    /**
     * Check if product is low stock
     */
    public function isLowStock(): bool
    {
        if (! $this->track_inventory) {
            return false;
        }

        return $this->stock_quantity <= $this->low_stock_threshold && $this->stock_quantity > 0;
    }

    /**
     * Get discount percentage
     */
    public function getDiscountPercentageAttribute(): ?float
    {
        $compare = $this->shown_compare_at_price;

        return $compare === null || $compare <= (float) $this->price
            ? null
            : round((($compare - (float) $this->price) / $compare) * 100);
    }

    /**
     * ราคาก่อนลดที่ลูกค้าเห็น (ขีดฆ่า) — null = ไม่มีส่วนลดจริง ไม่ต้องแสดง
     *
     * ⚠️ หน้าที่ลูกค้าเห็นห้ามอ่าน compare_at_price ตรง ๆ: ร้านกรอกคู่กับ "ราคาร้าน" แต่ลูกค้าเห็นราคาที่บวก GP/VAT แล้ว
     *    เทียบกันตรง ๆ ส่วนลดหายหรือน้อยกว่าจริง (เจ้าของสั่งแก้ 2026-12-25)
     */
    public function getShownCompareAtPriceAttribute(): ?float
    {
        return app(\App\Services\Pricing\PricingEngine::class)->compareAtPriceForProduct($this);
    }

    /**
     * SQL: ราคาที่ใช้เทียบกับ compare_at_price (ราคาร้านถ้ามี · affiliate/ไม่มีราคาร้าน = ราคาที่ลูกค้าเห็น)
     */
    public static function discountBaseSql(): string
    {
        return '(CASE WHEN products.store_price IS NOT NULL AND COALESCE(products.is_affiliate, 0) = 0 THEN products.store_price ELSE products.price END)';
    }

    /**
     * เฉพาะสินค้าที่มีส่วนลดจริง (เกณฑ์เดียวกับ shown_compare_at_price)
     */
    public function scopeDiscounted($query)
    {
        return $query->whereNotNull('products.compare_at_price')
            ->whereRaw('products.compare_at_price > '.self::discountBaseSql());
    }

    /**
     * Get profit margin
     */
    public function getProfitMarginAttribute(): ?float
    {
        if (! $this->cost_price) {
            return null;
        }

        return round((($this->price - $this->cost_price) / $this->price) * 100, 2);
    }

    /**
     * Calculate commission amount
     */
    public function calculateCommission(float $amount): float
    {
        return $amount * ($this->commission_rate / 100);
    }

    /**
     * Calculate seller earning after commission
     */
    public function calculateSellerEarning(float $amount): float
    {
        return $amount - $this->calculateCommission($amount);
    }

    /**
     * Increment view count
     */
    public function incrementViewCount(): void
    {
        $this->increment('view_count');
    }

    /**
     * Update rating
     */
    public function updateRating(): void
    {
        $reviews = $this->approvedReviews;
        $this->rating_count = $reviews->count();
        $this->rating_average = $reviews->count() > 0 ? $reviews->avg('rating') : 0;
        $this->save();
    }

    /**
     * Decrease stock
     */
    public function decreaseStock(int $quantity): bool
    {
        if (! $this->track_inventory) {
            return true;
        }

        if ($this->stock_quantity < $quantity) {
            return false;
        }

        $this->decrement('stock_quantity', $quantity);

        // Update stock status
        if ($this->stock_quantity <= 0) {
            $this->stock_status = 'out_of_stock';
            $this->save();
        }

        return true;
    }

    /**
     * Increase stock
     */
    public function increaseStock(int $quantity): void
    {
        if (! $this->track_inventory) {
            return;
        }

        $this->increment('stock_quantity', $quantity);

        // Update stock status
        if ($this->stock_quantity > 0 && $this->stock_status === 'out_of_stock') {
            $this->stock_status = 'in_stock';
            $this->save();
        }
    }

    /**
     * ดึง tags ในรูปแบบ array เสมอ
     *
     * แก้ไขปัญหากรณีที่ข้อมูลใน database เป็น string แทน JSON array
     * รวมถึง double-encoded JSON และ unicode escape sequences
     */
    public function getTagsAttribute($value): array
    {
        // ถ้าเป็น null หรือ empty ให้คืนค่า array ว่าง
        if (empty($value)) {
            return [];
        }

        // ถ้าเป็น array แล้ว ให้ตรวจสอบว่า elements เป็น string ปกติหรือไม่
        if (is_array($value)) {
            return $this->cleanTagsArray($value);
        }

        // ถ้าเป็น string ลอง decode เป็น JSON
        if (is_string($value)) {
            // ลอง decode หลายรอบเพื่อแก้ double-encoded JSON
            $decoded = $value;
            $maxAttempts = 3;

            for ($i = 0; $i < $maxAttempts; $i++) {
                $temp = json_decode($decoded, true);
                if ($temp === null || ! is_array($temp)) {
                    break;
                }
                $decoded = $temp;

                // ถ้า decode แล้วได้ array ของ strings ที่ถูกต้อง ให้หยุด
                if (is_array($decoded) && isset($decoded[0]) && is_string($decoded[0]) && ! str_starts_with($decoded[0], '[')) {
                    break;
                }
            }

            if (is_array($decoded)) {
                return $this->cleanTagsArray($decoded);
            }

            // ถ้าไม่ใช่ JSON ให้แยกด้วย comma
            return array_filter(array_map('trim', explode(',', $value)));
        }

        return [];
    }

    /**
     * ทำความสะอาด tags array
     * แก้ปัญหา unicode escape sequences และ double-quoted strings
     */
    protected function cleanTagsArray(array $tags): array
    {
        $cleaned = [];
        foreach ($tags as $tag) {
            if (is_string($tag)) {
                // ถ้ายังเป็น JSON string อยู่ ให้ decode อีกครั้ง
                if (str_starts_with($tag, '"') || str_starts_with($tag, '[')) {
                    $decoded = json_decode($tag, true);
                    if (is_string($decoded)) {
                        $tag = $decoded;
                    } elseif (is_array($decoded)) {
                        // recursive clean ถ้าเป็น array
                        $cleaned = array_merge($cleaned, $this->cleanTagsArray($decoded));

                        continue;
                    }
                }

                // Decode unicode escape sequences เช่น \u0e1a เป็น ภาษาไทย
                $tag = preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', function ($match) {
                    return mb_convert_encoding(pack('H*', $match[1]), 'UTF-8', 'UCS-2BE');
                }, $tag);

                $tag = trim($tag);
                if (! empty($tag)) {
                    $cleaned[] = $tag;
                }
            } elseif (is_array($tag)) {
                $cleaned = array_merge($cleaned, $this->cleanTagsArray($tag));
            }
        }

        return array_unique($cleaned);
    }

    /**
     * รูปหลักของสินค้า (ไม่มีรูปหลัก = ใช้รูปแรกในแกลเลอรี)
     *
     * main_image_url และ url ของรูปในแกลเลอรีแปลงเป็นที่อยู่เว็บมาแล้ว
     * ห้ามครอบ Storage::url() ซ้ำ ไม่งั้นได้ /storage//storage/... แล้วรูปไม่ขึ้น
     */
    public function getPrimaryImageAttribute(): ?string
    {
        return $this->main_image_url ?: $this->images->first()?->url;
    }

    /**
     * Alias for getPrimaryImageAttribute
     * หลาย view ใช้ชื่อ primary_image_url
     */
    public function getPrimaryImageUrlAttribute(): ?string
    {
        return $this->primary_image;
    }

    /**
     * MLM Relationships
     */

    /**
     * Get MLM PV configurations
     */
    public function mlmProductPv(): HasMany
    {
        return $this->hasMany(\App\Models\MlmProductPv::class);
    }

    /**
     * Get MLM PV for a specific plan
     */
    public function getMlmPv($planId)
    {
        return $this->mlmProductPv()
            ->where('mlm_plan_id', $planId)
            ->first();
    }

    /**
     * ดึง barcode (ใช้ SKU ถ้า barcode ไม่มี)
     *
     * Accessor สำหรับ backward compatibility กับระบบเก่า
     * ที่อาจยังไม่มี barcode field
     */
    public function getBarcodeOrSkuAttribute(): ?string
    {
        return $this->barcode ?? $this->sku;
    }
}
