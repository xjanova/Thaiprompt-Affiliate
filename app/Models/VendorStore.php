<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class VendorStore extends Model
{
    use SoftDeletes;

    /**
     * Platform/Admin Store Slug
     * ใช้สำหรับบริการของ Platform เอง (Tarot, Fortune, ฯลฯ)
     */
    public const PLATFORM_STORE_SLUG = 'thaiprompt-official';

    /** ชนิดร้าน — ร้านขายเองปกติ / ร้าน affiliate Lazada / ร้าน affiliate+dropship AliExpress */
    public const STORE_TYPE_VENDOR = 'vendor';

    public const STORE_TYPE_LAZADA = 'lazada_affiliate';

    public const STORE_TYPE_ALIEXPRESS = 'aliexpress_affiliate';

    /** slug ร้าน affiliate มาตรฐาน (ใช้ค้น/สร้าง) */
    public const LAZADA_STORE_SLUG = 'lazada-affiliate';

    public const ALIEXPRESS_STORE_SLUG = 'aliexpress';

    protected $fillable = [
        'rider_bonus',  // ไรเดอร์รอบ 2
        'rider_max_distance_km',  // ร้านส่งได้ไม่เกินกี่ กม. (2026-12-19)
        'rider_bonus_peak',  // ไรเดอร์รอบ 2
        'rider_free_delivery',  // ไรเดอร์รอบ 2
        'user_id',
        'package_id',
        'store_name',
        'store_slug',
        'store_description',
        'store_logo',
        'store_banner',
        'banner_position_y',
        'store_domain',
        'store_email',
        'store_phone',
        'store_address',
        'store_city',
        'store_state',
        'store_postal_code',
        'store_country',
        'business_type',
        'tax_id',
        'company_name',
        'primary_color',
        'secondary_color',
        'store_theme',
        'custom_css',
        'facebook_url',
        'line_oa_id',
        'instagram_url',
        'twitter_url',
        'tiktok_url',
        'commission_rate',
        'minimum_order_amount',
        'shipping_fee',
        'free_shipping_threshold',
        'weight_first_kg_fee',
        'weight_extra_kg_fee',
        'enable_cod',
        // 🛵 (2026-09-25) ส่งด้วยไรเดอร์ของแพลตฟอร์ม + จุดรับของ (migration 2026_09_25_170000)
        'rider_delivery_enabled',
        'pickup_latitude',
        'pickup_longitude',
        'pickup_address',
        'store_pickup_enabled',  // 🏪 รับที่ร้าน
        'pickup_cash_enabled',  // 💵 รับเงินสดตอนลูกค้ามารับเอง
        'vat_registered',
        'enable_reviews',
        'auto_approve_orders',
        'total_products',
        'total_orders',
        'total_sales',
        'total_revenue',
        'rating_average',
        'rating_count',
        'is_active',
        'is_verified',
        'verified_at',
        'is_featured_home',
        'featured_home_order',
        'status',
        'store_type',
        'platform_slug',
        'suspension_reason',
        'subscription_started_at',
        'subscription_expires_at',
        'subscription_status',
        'trial_ends_at',
        // 🕘 (2026-11-19) เวลาเปิด-ปิด + พักร้าน
        'accepting_orders',
        'opening_hours',
        'closed_message',
    ];

    /**
     * ไม่ส่งออก API/JSON: เขตที่ระบบคิดจากที่อยู่ร้าน (ไม่อยู่ใน $fillable โดยตั้งใจ — ร้านตั้งเองไม่ได้)
     */
    protected $hidden = ['zone_amp_code', 'gp_free_until', 'seller_terms_version', 'seller_terms_accepted_at'];

    protected $casts = [
        'accepting_orders' => 'boolean',
        'opening_hours' => 'array',
        'rider_bonus' => 'decimal:2',  // ไรเดอร์รอบ 2
        'rider_max_distance_km' => 'decimal:2',
        'rider_bonus_peak' => 'decimal:2',  // ไรเดอร์รอบ 2
        'rider_free_delivery' => 'boolean',  // ไรเดอร์รอบ 2
        'banner_position_y' => 'integer',
        'commission_rate' => 'decimal:2',
        'minimum_order_amount' => 'decimal:2',
        'shipping_fee' => 'decimal:2',
        'free_shipping_threshold' => 'decimal:2',
        'weight_first_kg_fee' => 'decimal:2',
        'weight_extra_kg_fee' => 'decimal:2',
        'enable_cod' => 'boolean',
        'rider_delivery_enabled' => 'boolean',
        'pickup_latitude' => 'float',
        'pickup_longitude' => 'float',
        'store_pickup_enabled' => 'boolean',
        'pickup_cash_enabled' => 'boolean',
        'vat_registered' => 'boolean',
        // การยอมรับข้อตกลงผู้ขาย — ไม่อยู่ใน $fillable โดยตั้งใจ (เขียนผ่าน SellerAgreement เท่านั้น)
        'seller_terms_accepted_at' => 'datetime',
        'enable_reviews' => 'boolean',
        'auto_approve_orders' => 'boolean',
        'total_products' => 'integer',
        'total_orders' => 'integer',
        'total_sales' => 'decimal:2',
        'total_revenue' => 'decimal:2',
        'rating_average' => 'decimal:2',
        'rating_count' => 'integer',
        'is_active' => 'boolean',
        'is_verified' => 'boolean',
        'verified_at' => 'datetime',
        'is_featured_home' => 'boolean',
        'featured_home_order' => 'integer',
        'subscription_started_at' => 'datetime',
        'subscription_expires_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        // เดือนฟรีค่า GP ของร้านใหม่ — ไม่อยู่ใน $fillable โดยตั้งใจ (เขียนผ่าน NewShopGpFree เท่านั้น)
        'gp_free_until' => 'datetime',
    ];

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($store) {
            if (empty($store->store_slug)) {
                // 🔗 (2026-09-25) SELLER-18: ชื่อร้านภาษาไทยได้ slug ว่าง → ชน unique
                $store->store_slug = static::generateUniqueSlug((string) $store->store_name);
            }
        });

        // 🔗 แก้ชื่อร้าน = ได้ slug ใหม่ แต่ QR/ลิงก์ที่แจกไปแล้วยังถือ slug เดิม → จดไว้พาต่อ
        static::updated(function (self $store) {
            if ($store->wasChanged('store_slug')) {
                VendorStoreOldSlug::rememberRename((int) $store->id, (string) $store->getOriginal('store_slug'), (string) $store->store_slug);
            }
        });

        // 📍 (2026-12-23) เขต (อำเภอ) ของร้าน — คิดใหม่เฉพาะตอนที่อยู่/หมุดเปลี่ยน ออเดอร์ใหม่คัดลอกไปใช้แบ่งกองคีย์แมน
        static::saving(fn (self $store) => app(\App\Services\OrderZoneService::class)->stampShop($store));

        // ล้างแคช "ร้านแนะนำ" ของหน้าร้านเมื่อข้อมูลร้านเปลี่ยน
        // (StorefrontController::getFeaturedStores แคชไว้ 10 นาที — ถ้าไม่ล้าง
        //  แอดมินติ๊ก/ปลดร้านแนะนำแล้วหน้าแรกยังเป็นของเก่า)
        $forgetFeatured = function () {
            try {
                \Illuminate\Support\Facades\Cache::forget('storefront_featured_stores_v2');
            } catch (\Throwable $e) {
                // cache store อาจใช้ไม่ได้ตอน migrate/seed — ห้ามทำให้การบันทึกล้ม
            }
        };

        static::saved($forgetFeatured);
        static::deleted($forgetFeatured);

        // 🎁 (2026-12-23) ร้านเพิ่งเปิดขายได้ (อนุมัติ / เลิกระงับ / แอดมินเปิดใช้งาน) → เริ่มนับเดือนฟรีค่า GP ถ้ายังไม่เคยได้
        //    ทำหลัง commit และล้มเองเงียบ ๆ (log) — ห้ามทำให้การอนุมัติร้านล้ม
        static::updated(function (self $store) {
            if (($store->wasChanged('status') || $store->wasChanged('is_active'))
                && $store->status === 'active' && $store->is_active) {
                \Illuminate\Support\Facades\DB::afterCommit(
                    fn () => app(\App\Services\Pricing\NewShopGpFree::class)->grantStore($store)
                );
            }
        });

        // 🏪 (2026-12-19) แพ็กเกจ/อัตรา GP ของร้านเปลี่ยน (แอดมินแก้, สมัคร/ต่อ/หมดอายุแพ็กเกจ, เดือนฟรีเริ่ม/เลื่อนวัน)
        //    หรือสถานะจด VAT เปลี่ยน (2026-12-25: ร้านจด VAT ราคาที่ลูกค้าเห็นรวม VAT แล้ว)
        //    → ราคาออนไลน์ของสินค้าทุกชิ้นของร้านนี้ต้องคิดใหม่ — ทำหลัง commit
        static::updated(function (self $store) {
            if ($store->wasChanged(['package_id', 'commission_rate', 'gp_free_until', 'vat_registered']) && (int) $store->user_id > 0) {
                \App\Jobs\SyncOnlinePricesJob::sellerAfterCommit((int) $store->user_id);
            }
        });
    }

    // ========================================
    // Slug / ส่งด้วยไรเดอร์
    // ========================================

    /**
     * สร้าง store_slug ที่ไม่ซ้ำ (รองรับชื่อร้านภาษาไทย — Str::slug คืนค่าว่าง)
     *
     * @param  int|null  $ignoreId  id ร้านที่กำลังแก้ (ไม่นับว่าซ้ำกับตัวเอง)
     */
    public static function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = preg_replace('/\s+/u', '-', trim($name)) ?? '';
            $base = preg_replace('/[^\p{L}\p{M}\p{N}\-]/u', '', $base) ?? '';
            $base = mb_strtolower(trim($base, '-'));
        }

        $base = mb_substr($base, 0, 200);
        if ($base === '') {
            $base = 'store';
        }

        $exists = function (string $slug) use ($ignoreId): bool {
            return static::withTrashed()
                ->where('store_slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
                || VendorStoreOldSlug::belongsToAnother($slug, $ignoreId);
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
     * ร้านตั้งพิกัดจุดรับของไว้แล้วหรือยัง
     */
    public function hasPickupLocation(): bool
    {
        $lat = $this->pickup_latitude;
        $lng = $this->pickup_longitude;

        if ($lat === null || $lng === null) {
            return false;
        }

        $lat = (float) $lat;
        $lng = (float) $lng;

        if (abs($lat) < 0.000001 && abs($lng) < 0.000001) {
            return false;
        }

        return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
    }

    /**
     * "ร้านปัจจุบัน" ของผู้ใช้ — ที่เดียวที่ตัดสินว่าผู้ใช้ที่มีหลายแถวร้านใช้ร้านไหน
     *
     * ไม่นับร้านที่ถูกลบ (soft delete) · หลายแถว = เอาแถวล่าสุด (id มากสุด) เสมอ
     * (เดิม middleware ใช้ first() แบบไม่เรียง, onboarding ใช้แถวแรก, คำขอเปิดร้านใช้แถวล่าสุด → ได้คนละร้าน)
     *
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public static function currentQuery(User|int $user): \Illuminate\Database\Eloquent\Builder
    {
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        return static::query()->where('user_id', $userId)->orderByDesc('id');
    }

    public static function currentFor(User|int $user): ?self
    {
        return static::currentQuery($user)->first();
    }

    /**
     * ร้านยังรอทีมงานอนุมัติ (สมัครใหม่ / เปิดร้านจาก onboarding)
     */
    public function isPendingApproval(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * ร้านถูกระงับ/ปิด/ปิดใช้งานอยู่หรือไม่ (เงื่อนไขเดียวกับ EnsureHasVendorStore — ใช้ทั้งเว็บและ API แอป)
     */
    public function isBlockedFromSelling(): bool
    {
        return ! (bool) $this->is_active || in_array($this->status, ['suspended', 'closed'], true);
    }

    /**
     * เหตุผลที่ร้านรับออเดอร์ไม่ได้ตอนนี้ (null = รับได้)
     *
     * พักร้าน (accepting_orders=false) หรือ นอกเวลาเปิด (opening_hours) — ใช้ทั้งหน้าร้านและตอนชำระเงิน
     * accepting_orders ยังไม่มีค่า (ก่อน migrate) = ถือว่าเปิด
     */
    public function orderBlockReason(): ?string
    {
        if ($this->accepting_orders === false) {
            return $this->closed_message ?: 'ร้านปิดรับออเดอร์ชั่วคราว';
        }

        if (! \App\Support\Shop\StoreHours::isOpenAt($this->opening_hours)) {
            $next = \App\Support\Shop\StoreHours::nextOpenText($this->opening_hours);

            return 'ร้านปิดอยู่'.($next ? ' '.$next : '');
        }

        return null;
    }

    /**
     * ร้านนี้รับส่งด้วยไรเดอร์ได้จริงหรือไม่ (เปิดตัวเลือก + มีพิกัดจุดรับของ + ร้านเปิดอยู่)
     * ร้านสินค้า Lazada/AliExpress ส่งตรงจากต้นทาง ไม่มีของที่ร้านให้ไรเดอร์หรือลูกค้ามารับ
     */
    public function canUseRiderDelivery(): bool
    {
        return (bool) $this->rider_delivery_enabled
            && ! $this->isAffiliateStore()
            && $this->hasPickupLocation()
            && (bool) $this->is_active
            && ! in_array($this->status, ['suspended', 'closed'], true);
    }

    /**
     * 📦 ร้านนี้เปิด "ส่งของด่วน" ได้จริงหรือไม่ (ผู้ซื้อเรียกคนส่งของมารับที่ร้าน)
     *
     * ใช้สวิตช์และเงื่อนไขเดียวกับการส่งจากร้านเดิม (rider_delivery_enabled + พิกัดจุดรับของ + ร้านเปิดอยู่)
     * คอลัมน์เดียวกันนี้เครื่อง POS ยังใช้เรียกไรเดอร์ตามเดิม
     */
    public function canOfferExpress(): bool
    {
        return $this->canUseRiderDelivery();
    }

    /**
     * 🏪 ร้านนี้เปิดให้ผู้ซื้อมารับสินค้าเองที่ร้านได้จริงหรือไม่ (เปิดตัวเลือก + มีพิกัดจุดรับของ + ร้านเปิดอยู่)
     */
    public function canOfferStorePickup(): bool
    {
        return (bool) $this->store_pickup_enabled
            && ! $this->isAffiliateStore()
            && $this->hasPickupLocation()
            && (bool) $this->is_active
            && ! in_array($this->status, ['suspended', 'closed'], true);
    }

    /**
     * 💵 ลูกค้าที่มารับเองจ่ายเงินสดที่ร้านนี้ได้หรือไม่
     */
    public function acceptsPickupCash(): bool
    {
        return (bool) $this->pickup_cash_enabled && $this->canOfferStorePickup();
    }

    /**
     * 🏪 ที่อยู่/พิกัดที่ผู้ซื้อต้องไปรับของ (แสดงในตะกร้าและหน้าออเดอร์ของผู้ซื้อ)
     *
     * @return array{store_name: string, address: string, latitude: float, longitude: float, phone: ?string}
     */
    public function storePickupPoint(): array
    {
        $point = $this->riderPickupPoint();

        return [
            'store_name' => $point['name'],
            'address' => $point['address'],
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'phone' => $point['phone'],
        ];
    }

    /**
     * จุดรับของสำหรับงานไรเดอร์ (รูปแบบเดียวกับ App\Contracts\RiderDeliverable::riderPickupPoint)
     *
     * @return array{name: string, address: string, latitude: float, longitude: float, phone: ?string, notes: ?string}
     */
    public function riderPickupPoint(?string $notes = null): array
    {
        $address = trim((string) ($this->pickup_address ?: implode(' ', array_filter([
            $this->store_address,
            $this->store_city,
            $this->store_state,
            $this->store_postal_code,
        ]))));

        return [
            'name' => (string) $this->store_name,
            'address' => $address !== '' ? $address : (string) $this->store_name,
            'latitude' => (float) ($this->pickup_latitude ?? 0),
            'longitude' => (float) ($this->pickup_longitude ?? 0),
            'phone' => $this->store_phone ?: null,
            'notes' => $notes,
        ];
    }

    // ========================================
    // Platform Store (Admin/Official Store)
    // ========================================

    /**
     * ดึง Platform Store (ร้านค้าของ Admin/Platform)
     * ถ้ายังไม่มีจะสร้างใหม่อัตโนมัติ
     */
    public static function getPlatformStore(): self
    {
        // vendor_stores.user_id เป็น NOT NULL — ร้าน Platform ผูกกับแอดมินคนแรก
        // (เดิมไม่ใส่ user_id → ติดตั้งระบบใหม่บน DB ว่างแล้ว seeder ล้มทันที)
        $ownerId = User::query()->whereIn('role', ['super_admin', 'admin'])->orderBy('id')->value('id')
            ?? User::query()->orderBy('id')->value('id');

        return static::firstOrCreate(
            ['store_slug' => self::PLATFORM_STORE_SLUG],
            [
                'user_id' => $ownerId,
                'store_name' => config('app.name', 'Thaiprompt').' Official',
                'store_description' => 'ร้านค้าอย่างเป็นทางการของ Platform',
                'is_active' => true,
                'is_verified' => true,
                'verified_at' => now(),
                'status' => 'active',
            ]
        );
    }

    /**
     * ดึง Platform Store ID
     * ถ้ายังไม่มี Platform Store จะสร้างใหม่
     */
    public static function getPlatformStoreId(): int
    {
        return static::getPlatformStore()->id;
    }

    /**
     * ตรวจสอบว่าเป็น Platform Store หรือไม่
     */
    public function isPlatformStore(): bool
    {
        return $this->store_slug === self::PLATFORM_STORE_SLUG;
    }

    /**
     * Get the owner (user) of this store
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Alias for owner relationship
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the current package
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(VendorPackage::class, 'package_id');
    }

    /**
     * Get all products in this store
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'store_id');
    }

    /**
     * Get all orders for this store
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'store_id');
    }

    /**
     * รีวิวทั้งหมดของร้านค้า (ผ่านสินค้า)
     *
     * ดึงรีวิวทั้งหมดจากสินค้าทุกชิ้นในร้านค้านี้
     */
    public function reviews(): HasManyThrough
    {
        return $this->hasManyThrough(
            ProductReview::class,  // โมเดลปลายทาง
            Product::class,        // โมเดลกลาง
            'store_id',            // Foreign key บนตาราง products
            'product_id',          // Foreign key บนตาราง product_reviews
            'id',                  // Local key บนตาราง vendor_stores
            'id'                   // Local key บนตาราง products
        );
    }

    /**
     * Get all subscriptions
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(VendorSubscription::class, 'store_id');
    }

    /**
     * Get active subscription
     */
    public function activeSubscription()
    {
        return $this->hasOne(VendorSubscription::class, 'store_id')
            ->where('status', 'active')
            ->latest();
    }

    /**
     * Get all active features
     */
    public function features(): HasMany
    {
        return $this->hasMany(VendorFeatureUsage::class, 'store_id');
    }

    /**
     * Get active features only
     */
    public function activeFeatures(): HasMany
    {
        return $this->features()->where('is_active', true);
    }

    /**
     * Get all public products
     */
    public function publicProducts(): HasMany
    {
        return $this->hasMany(VendorPublicProduct::class, 'store_id');
    }

    /**
     * Get all marketing campaigns
     */
    public function marketingCampaigns(): HasMany
    {
        return $this->hasMany(VendorMarketingCampaign::class, 'store_id');
    }

    /**
     * ผู้ติดตามร้านค้า
     */
    public function followers(): HasMany
    {
        return $this->hasMany(StoreFollower::class, 'store_id');
    }

    /**
     * Trophy ที่ร้านค้าได้รับ
     */
    public function trophyAchievements(): HasMany
    {
        return $this->hasMany(StoreTrophyAchievement::class, 'store_id');
    }

    /**
     * Premium Store record
     */
    public function premiumStore(): HasOne
    {
        return $this->hasOne(PremiumStore::class, 'store_id');
    }

    /**
     * คูปองของร้านค้า
     */
    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class, 'store_id');
    }

    /**
     * Get analytics records
     */
    public function analytics(): HasMany
    {
        return $this->hasMany(VendorAnalytics::class, 'store_id');
    }

    // ========================================
    // SMS GATEWAY RELATIONSHIPS
    // ========================================

    /**
     * SMS Gateway Subscription ล่าสุดที่ active
     */
    public function smsGatewaySubscription(): HasOne
    {
        return $this->hasOne(SmsGatewaySubscription::class, 'store_id')
            ->where(function ($q) {
                $q->where('status', 'active')->orWhere('status', 'trial');
            })
            ->where('expires_at', '>', now())
            ->latest();
    }

    /**
     * SMS Gateway Subscriptions ทั้งหมด
     */
    public function smsGatewaySubscriptions(): HasMany
    {
        return $this->hasMany(SmsGatewaySubscription::class, 'store_id');
    }

    /**
     * อุปกรณ์ SMS Checker ของร้าน
     */
    public function smsCheckerDevices(): HasMany
    {
        return $this->hasMany(SmsCheckerDevice::class, 'store_id');
    }

    /**
     * บัญชีธนาคารสำหรับ SMS Gateway
     */
    public function smsGatewayBankAccounts(): HasMany
    {
        return $this->hasMany(SmsGatewayBankAccount::class, 'store_id');
    }

    // ========================================
    // ERP RELATIONSHIPS (ระบบ HR ฟรี)
    // ========================================

    /**
     * พนักงานทั้งหมดของร้าน
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'store_id');
    }

    /**
     * พนักงานที่ยัง active
     */
    public function activeEmployees(): HasMany
    {
        return $this->employees()->where('employment_status', 'active');
    }

    /**
     * แผนกทั้งหมดของร้าน
     */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class, 'store_id');
    }

    /**
     * ตำแหน่งงานทั้งหมดของร้าน
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class, 'store_id');
    }

    /**
     * กะการทำงานของร้าน
     */
    public function workShifts(): HasMany
    {
        return $this->hasMany(WorkShift::class, 'store_id');
    }

    /**
     * Scope: Only active stores
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('status', 'active');
    }

    /**
     * Scope: กรองตามชนิดร้าน (vendor / lazada_affiliate / aliexpress_affiliate)
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('store_type', $type);
    }

    /**
     * เป็นร้าน affiliate (สินค้าซื้อผ่านลิงก์นอก) หรือไม่
     */
    public function isAffiliateStore(): bool
    {
        return in_array($this->store_type, [self::STORE_TYPE_LAZADA, self::STORE_TYPE_ALIEXPRESS], true);
    }

    /**
     * Scope: Only verified stores
     */
    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    /**
     * Check if subscription is active
     */
    public function hasActiveSubscription(): bool
    {
        return $this->subscription_status === 'active' &&
               $this->subscription_expires_at &&
               $this->subscription_expires_at->isFuture();
    }

    /**
     * Check if in trial period
     */
    public function isOnTrial(): bool
    {
        return $this->subscription_status === 'trial' &&
               $this->trial_ends_at &&
               $this->trial_ends_at->isFuture();
    }

    /**
     * Check if subscription is expired
     */
    public function isSubscriptionExpired(): bool
    {
        return $this->subscription_status === 'expired' ||
               ($this->subscription_expires_at && $this->subscription_expires_at->isPast());
    }

    /**
     * เช็คว่าร้านค้ามีสิทธิ์รับชำระเงินเข้าบัญชีตนเอง (Direct Payment)
     * เปิดให้เฉพาะแพคเกจที่มี allow_direct_payment = true (Enterprise)
     */
    public function allowsDirectPayment(): bool
    {
        return $this->package && $this->package->allow_direct_payment;
    }

    /**
     * บัญชีธนาคารของร้านเองที่ลูกค้าต้องโอนเข้า (ว่าง = เงินโอนของร้านนี้เข้าบัญชีบริษัท)
     *
     * แหล่งเดียวของคำถาม "ออเดอร์นี้โอนเข้าบัญชีใคร" — หน้าจ่ายเงินใช้แสดงบัญชี และกระเป๋าเงินใช้ตัดสินว่า
     * เงินเข้าบริษัทจริงไหม (DirectPaymentWallet)
     *
     * @return \Illuminate\Support\Collection<int, SmsGatewayBankAccount>
     */
    public static function directBankAccounts(?int $storeId): \Illuminate\Support\Collection
    {
        $store = $storeId ? static::with('package')->find($storeId) : null;
        if (! $store || ! $store->allowsDirectPayment()) {
            return collect();
        }

        return SmsGatewayBankAccount::where('store_id', $storeId)
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->get();
    }

    /** ลูกค้าโอนเงินเข้าบัญชีของร้านนี้โดยตรง (ไม่ผ่านบริษัท) */
    public static function receivesTransfersDirectly(?int $storeId): bool
    {
        return static::directBankAccounts($storeId)->isNotEmpty();
    }

    /**
     * ตรวจสอบว่าร้านค้ามีสิทธิ์ใช้ SMS Payment Gateway หรือไม่
     * เช็ค: 1) Official Shop 2) Premium Store 3) Active Subscription
     */
    public function hasSmsGatewayAccess(): bool
    {
        return SmsGatewaySubscription::storeHasAccess($this->id);
    }

    /**
     * Get store logo URL
     */
    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->store_logo) {
            return null;
        }

        return asset($this->store_logo);
    }

    /**
     * Get store banner URL
     */
    public function getBannerUrlAttribute(): ?string
    {
        if (! $this->store_banner) {
            return null;
        }

        return asset($this->store_banner);
    }

    /**
     * Get store URL
     */
    public function getStoreUrlAttribute(): string
    {
        if ($this->store_domain) {
            return 'https://'.$this->store_domain;
        }

        return route('vendor.stores.show', $this->store_slug);
    }

    /**
     * Check if store can add more products
     */
    public function canAddProducts(): bool
    {
        if (! $this->package) {
            return false;
        }

        return ! $this->package->isProductLimitReached($this);
    }

    /**
     * Check if store can process more orders this month
     */
    public function canProcessOrders(): bool
    {
        if (! $this->package) {
            return false;
        }

        return ! $this->package->isMonthlyOrderLimitReached($this);
    }

    /**
     * Check if store has a specific feature
     */
    public function hasFeature(string $featureSlug): bool
    {
        // Check package features first
        if ($this->package && $this->package->allowsFeature($featureSlug)) {
            return true;
        }

        // Check purchased add-on features
        return $this->activeFeatures()
            ->whereHas('feature', function ($q) use ($featureSlug) {
                $q->where('feature_slug', $featureSlug);
            })
            ->exists();
    }

    /**
     * 🤖 ร้านนี้มีสิทธิ์ใช้ระบบบอทแชท/ตลาดบอทไหม (เจ้าของสั่ง 2026-12-25: เฉพาะคนที่ซื้อแพ็กเกจที่มีบอท)
     *
     * ได้สิทธิ์จาก 1) แพ็กเกจร้านที่มีแชทบอท AI และยังไม่หมดอายุ (นับช่วงทดลองใช้ของแพ็กเกจนั้นด้วย)
     * หรือ 2) ซื้อฟีเจอร์เสริม AI ChatBot แยก และยังไม่หมดอายุ
     */
    public function hasBotPackage(): bool
    {
        $running = $this->isOnTrial()
            || ($this->subscription_status === 'active'
                && (! $this->subscription_expires_at || $this->subscription_expires_at->isFuture()));

        if ($running && $this->package?->allow_ai_bot) {
            return true;
        }

        return $this->activeFeatures()
            ->notExpired()
            ->whereHas('feature', fn ($q) => $q->where('feature_slug', 'ai-chatbot'))
            ->exists();
    }

    /**
     * ผู้ใช้คนนี้มีร้านที่ใช้ระบบบอทได้ไหม — จุดเดียวที่เมนู หน้าหลักสมาชิก และน้อง Eve ใช้ตัดสินร่วมกัน
     */
    public static function userHasBotPackage(User $user): bool
    {
        return (bool) static::currentFor($user)?->hasBotPackage();
    }

    /**
     * Calculate commission for an amount
     */
    public function calculateCommission(float $amount): float
    {
        return $amount * ($this->commission_rate / 100);
    }

    /**
     * Calculate store earning after commission
     */
    public function calculateEarning(float $amount): float
    {
        return $amount - $this->calculateCommission($amount);
    }

    /**
     * เพิ่มจำนวนการเข้าชมร้านค้า
     *
     * บันทึกการเข้าชมลงในตาราง vendor_store_visits
     * เพื่อใช้ในการวิเคราะห์ข้อมูลและสถิติ
     */
    public function incrementVisitCount(): void
    {
        // บันทึกการเข้าชมผ่าน VendorStoreVisit model
        VendorStoreVisit::recordVisit($this, request());
    }

    /**
     * Increment product count
     */
    public function incrementProductCount(): void
    {
        $this->increment('total_products');
    }

    /**
     * Decrement product count
     */
    public function decrementProductCount(): void
    {
        $this->decrement('total_products');
    }

    /**
     * Update store statistics
     */
    public function updateStatistics(): void
    {
        $this->total_products = $this->products()->count();
        $this->total_orders = $this->orders()->count();
        $this->total_sales = $this->orders()->where('status', 'completed')->sum('total_amount');
        $this->total_revenue = $this->orders()->where('status', 'completed')->sum('store_earning');
        $this->save();
    }
}
