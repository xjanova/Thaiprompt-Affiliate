<?php

namespace App\Models;

use App\Support\Shop\StoreHours;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FreshMarketSeller - ผู้ขายในตลาดสดไทยพร๊อม
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $line_user_id
 * @property string $shop_name
 * @property string|null $shop_description
 * @property string|null $shop_image
 * @property float|null $latitude
 * @property float|null $longitude
 * @property string|null $address
 * @property string|null $province
 * @property string|null $district
 * @property string|null $sub_district
 * @property string|null $phone
 * @property \Carbon\Carbon|null $phone_verified_at
 * @property string|null $line_display_name
 * @property string $subscription_type
 * @property \Carbon\Carbon|null $subscription_expires_at
 * @property bool $is_verified
 * @property bool $is_active
 * @property bool $is_suspended
 * @property int $total_listings
 * @property int $total_sales
 * @property float $total_revenue
 * @property float $rating_average
 * @property int $rating_count
 * @property int|null $mlm_member_id
 * @property string|null $referral_code
 * @property array|null $opening_hours เวลาเปิด-ปิดรายวัน (null = ไม่จำกัดเวลา)
 */
class FreshMarketSeller extends Model
{
    use SoftDeletes;

    protected $table = 'fresh_market_sellers';

    protected $fillable = [
        'rider_bonus',  // ไรเดอร์รอบ 2
        'rider_max_distance_km',  // ร้านส่งได้ไม่เกินกี่ กม. (2026-12-19)
        'rider_bonus_peak',  // ไรเดอร์รอบ 2
        'rider_free_delivery',  // ไรเดอร์รอบ 2
        'user_id',
        'line_user_id',
        'shop_name',
        'shop_description',
        'shop_image',
        'latitude',
        'longitude',
        'address',
        'province',
        'district',
        'sub_district',
        'phone',
        'phone_verified_at',
        'line_display_name',
        'subscription_type',
        'subscription_expires_at',
        'is_verified',
        'is_active',
        'is_suspended',
        'total_listings',
        'total_sales',
        'total_revenue',
        'rating_average',
        'rating_count',
        'broadcast_credits',
        'broadcast_package_type',
        'broadcast_package_expires_at',
        'mlm_member_id',
        'referral_code',
        // ร้านเคลื่อนที่ + เปิด/ปิดร้าน (แก้ผ่าน FreshMarketShopPresenceService เท่านั้น)
        'is_mobile',
        'current_latitude',
        'current_longitude',
        'location_label',
        'location_updated_at',
        'is_open',
        'opened_at',
        'closes_at',
        'live_location_sharing',
        'opening_hours',  // เวลาเปิด-ปิดรายวัน (2026-12-23) null = ไม่จำกัดเวลา
    ];

    /**
     * คอลัมน์สถานะหน้าร้าน — ใส่ในรายการ select ของ eager load ทุกครั้งที่ต้องรู้ว่าร้านเปิดอยู่ไหม
     * เช่น ->with('seller:id,shop_name,rating_average,'.implode(',', FreshMarketSeller::PRESENCE_COLUMNS))
     */
    public const PRESENCE_COLUMNS = [
        'is_mobile', 'is_open', 'opened_at', 'closes_at', 'location_label',
        'current_latitude', 'current_longitude', 'location_updated_at', 'live_location_sharing', 'opening_hours',
    ];

    /**
     * รายการคอลัมน์สำหรับ eager load ร้านในรายการสินค้า (ชื่อร้าน + คะแนน + สถานะหน้าร้าน + พิกัด)
     * ใช้: ->with('seller:'.FreshMarketSeller::SUMMARY_COLUMNS)
     */
    public const SUMMARY_COLUMNS = 'id,user_id,shop_name,shop_image,rating_average,is_active,is_suspended,is_verified,latitude,longitude,'
        .'is_mobile,is_open,opened_at,closes_at,location_label,current_latitude,current_longitude,location_updated_at,live_location_sharing,opening_hours';

    /** ข้อความตอนร้านปิด (เว็บ/แอปใช้ข้อความเดียวกัน) */
    public const CLOSED_MESSAGE = 'ปิดอยู่ — ติดตามร้านเพื่อรับแจ้งเตือนเมื่อเปิด';

    /** ร้านใหม่เริ่มต้นแบบปิดไว้ทุกช่องทาง (เว็บ/แอป/LINE) จนกว่าเจ้าของกดเปิดเอง */
    public const START_CLOSED_MESSAGE = 'ร้านยังปิดอยู่ กด "เปิดร้าน" เมื่อพร้อม ลูกค้าจึงจะสั่งได้';

    /** ร้านถูกระงับ/ปิดใช้งาน ทำรายการออเดอร์/สินค้าไม่ได้ (เว็บ/แอป/LINE ใช้ข้อความเดียวกัน) */
    public const SUSPENDED_ACTION_MESSAGE = 'ร้านของคุณถูกระงับหรือปิดใช้งานอยู่ ไม่สามารถจัดการออเดอร์หรือสินค้าได้ กรุณาติดต่อทีมงาน';

    /** ร้านเคลื่อนที่ที่เปิดส่งตำแหน่งสด แต่ตำแหน่งเงียบเกินกี่นาที = ถือว่าปิด (คำสั่งกวาดจะปิดร้านให้) */
    public const LIVE_LOCATION_STALE_MINUTES = 30;

    /**
     * ไม่ส่งออก API/JSON: เขตที่ระบบคิดจากที่อยู่ร้าน (ไม่อยู่ใน $fillable โดยตั้งใจ — ร้านตั้งเองไม่ได้)
     */
    protected $hidden = ['zone_amp_code'];

    protected $casts = [
        'rider_bonus' => 'decimal:2',  // ไรเดอร์รอบ 2
        'rider_max_distance_km' => 'decimal:2',
        'rider_bonus_peak' => 'decimal:2',  // ไรเดอร์รอบ 2
        'rider_free_delivery' => 'boolean',  // ไรเดอร์รอบ 2
        'phone_verified_at' => 'datetime',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'subscription_expires_at' => 'datetime',
        'is_verified' => 'boolean',
        'is_active' => 'boolean',
        'is_suspended' => 'boolean',
        'total_listings' => 'integer',
        'total_sales' => 'integer',
        'total_revenue' => 'decimal:2',
        'rating_average' => 'decimal:2',
        'rating_count' => 'integer',
        'broadcast_credits' => 'integer',
        'broadcast_package_expires_at' => 'datetime',
        'is_mobile' => 'boolean',
        'current_latitude' => 'decimal:8',
        'current_longitude' => 'decimal:8',
        'location_updated_at' => 'datetime',
        'is_open' => 'boolean',
        'opened_at' => 'datetime',
        'closes_at' => 'datetime',
        'live_location_sharing' => 'boolean',
        'opening_hours' => 'array',
    ];

    /**
     * สร้าง referral_code อัตโนมัติ
     */
    protected static function booted(): void
    {
        static::creating(function (self $seller) {
            if (empty($seller->referral_code)) {
                $seller->referral_code = 'TSD'.strtoupper(Str::random(7));
            }
        });

        // 📍 (2026-12-23) เขต (อำเภอ) ของที่อยู่ที่ลงทะเบียน — คิดใหม่เฉพาะตอนที่อยู่/หมุดเปลี่ยน (ตำแหน่งร้านเคลื่อนที่ดูตอนสั่ง)
        static::saving(fn (self $seller) => app(\App\Services\OrderZoneService::class)->stampShop($seller));
    }

    // ===== Relationships =====

    /**
     * เจ้าของร้าน (User)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * สมาชิก MLM
     */
    public function mlmMember(): BelongsTo
    {
        return $this->belongsTo(MlmMember::class, 'mlm_member_id');
    }

    /**
     * สินค้าทั้งหมดของร้าน
     */
    public function listings(): HasMany
    {
        return $this->hasMany(FreshMarketListing::class, 'seller_id');
    }

    /**
     * ออเดอร์ทั้งหมดของร้าน
     */
    public function orders(): HasMany
    {
        return $this->hasMany(FreshMarketOrder::class, 'seller_id');
    }

    /**
     * Referrals ที่แนะนำ
     */
    public function referrals(): HasMany
    {
        return $this->hasMany(FreshMarketReferral::class, 'referrer_seller_id');
    }

    /**
     * ผู้ซื้อที่ติดตามร้านนี้
     */
    public function followers(): HasMany
    {
        return $this->hasMany(FreshMarketShopFollower::class, 'seller_id');
    }

    // ===== Scopes =====

    /**
     * Scope: เฉพาะร้านที่เปิดใช้งาน
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('is_suspended', false);
    }

    /**
     * Scope: ค้นหาร้านใกล้พิกัด (Haversine)
     */
    public function scopeNearby($query, float $lat, float $lng, float $radiusKm = 10)
    {
        // LEAST/GREATEST: ผู้ซื้อยืนอยู่ที่พิกัดเดียวกับร้านพอดี ค่าใน acos() เกิน 1 เล็กน้อยจากเศษทศนิยม
        // → MySQL คืน NULL แล้วร้านที่ใกล้ที่สุดหายจากผลค้นหา (NULL <= รัศมี เป็นเท็จ)
        return $query->selectRaw('*, (
            6371 * acos(LEAST(1, GREATEST(-1,
                cos(radians(?)) * cos(radians(latitude))
                * cos(radians(longitude) - radians(?))
                + sin(radians(?)) * sin(radians(latitude))
            )))
        ) AS distance_km', [$lat, $lng, $lat])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->having('distance_km', '<=', $radiusKm)
            ->orderBy('distance_km');
    }

    // ===== Methods =====

    /**
     * ตรวจสอบสมาชิกยังไม่หมดอายุ
     */
    public function hasActiveSubscription(): bool
    {
        if ($this->subscription_type === 'free') {
            return true;
        }

        return $this->subscription_expires_at && $this->subscription_expires_at->isFuture();
    }

    /**
     * เป็นสมาชิกแบบเสียเงิน (หรือช่วงทดลองใช้) ที่ยังไม่หมดอายุหรือไม่
     */
    public function hasPaidSubscription(): bool
    {
        return $this->subscription_type !== 'free'
            && $this->subscription_expires_at
            && $this->subscription_expires_at->isFuture();
    }

    /**
     * ตรวจสอบว่าลงขายได้อีกหรือไม่
     */
    public function canCreateListing(): bool
    {
        if (! $this->is_active || $this->is_suspended) {
            return false;
        }

        $settings = FreshMarketSetting::getSettings();

        // เก็บเฉพาะ GP (ไม่มีแพ็กเกจสมาชิก) → ไม่จำกัดจำนวนลงขาย
        if ($settings->fee_mode === 'percentage') {
            return true;
        }

        // สมาชิกรายเดือน/ช่วงทดลอง (ยังไม่หมดอายุ) → โควต้าสมาชิก (0 = ไม่จำกัด)
        if ($this->hasPaidSubscription()) {
            $max = (int) $settings->max_listings_subscribed;

            return $max === 0 || $this->total_listings < $max;
        }

        return $this->total_listings < (int) $settings->max_listings_free;
    }

    /**
     * สถานะร้านแบบคีย์เดียว (ใช้แสดงป้าย/ปุ่มในหน้าแอดมิน)
     *
     * @return string suspended|inactive|unverified|active
     */
    public function getStatusKeyAttribute(): string
    {
        if ($this->is_suspended) {
            return 'suspended';
        }

        if (! $this->is_active) {
            return 'inactive';
        }

        if (! $this->is_verified) {
            return 'unverified';
        }

        return 'active';
    }

    /**
     * ชื่อเดิมที่หน้าแอดมินเก่าเรียก ($seller->status) → คีย์สถานะ (อ่านอย่างเดียว ไม่มีคอลัมน์จริง)
     */
    public function getStatusAttribute(): string
    {
        return $this->status_key;
    }

    /**
     * ชื่อเดิมที่หน้าแอดมินเก่าเรียก ($seller->rating) → คะแนนเฉลี่ย
     */
    public function getRatingAttribute(): float
    {
        return (float) $this->rating_average;
    }

    /**
     * ป้ายสถานะร้านภาษาไทย
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status_key) {
            'suspended' => 'ถูกระงับ',
            'inactive' => 'ปิดร้าน',
            'unverified' => 'รอยืนยัน',
            default => 'เปิดขาย',
        };
    }

    /**
     * ผู้ซื้อมองเห็นร้านนี้หรือไม่
     *
     * 🪪 (2026-10-13) ต้อง is_verified เสมอ — ร้านได้ is_verified เมื่อเจ้าของร้านยืนยันตัวตน (eKYC) แล้ว
     * ตอนเปิดอนุมัติอัตโนมัติ หรือแอดมินกดยืนยันร้านเอง (ดู initialVerifiedFor / promoteAfterOwnerKyc)
     * เดิม "อนุมัติอัตโนมัติ || is_verified" = ร้านของคนที่ยังไม่ยืนยันตัวตนขายได้ทันที
     */
    public function isVisibleToBuyers(): bool
    {
        if (! $this->is_active || $this->is_suspended) {
            return false;
        }

        return (bool) $this->is_verified;
    }

    /**
     * ร้านจัดการออเดอร์/สินค้าได้ไหม (ไม่ถูกระงับ + เปิดใช้งาน)
     *
     * ร้านถูกระงับ/ปิดใช้งาน → รับ/เตรียม/ส่งมอบ/ยกเลิกออเดอร์ และลง/แก้สินค้าไม่ได้
     * ออเดอร์ที่ค้างอยู่ให้แอดมินจัดการ (ปิดออเดอร์ = จ่ายร้าน / ยกเลิก = คืนเงินผู้ซื้อ)
     */
    public function canOperate(): bool
    {
        return (bool) $this->is_active && ! $this->is_suspended;
    }

    /**
     * ร้านยังขายไม่ได้เพราะเจ้าของร้านยังไม่ยืนยันตัวตน (AI eKYC ในแอป)
     */
    public function needsOwnerKyc(): bool
    {
        if ($this->is_verified || ! \App\Services\Ekyc\EkycGate::enforced()) {
            return false;
        }

        $owner = $this->user;

        return ! $owner || ! $owner->isKycVerified();
    }

    /**
     * ข้อความสถานะร้านสำหรับเจ้าของร้าน (เว็บ / แอป / LINE) เมื่อผู้ซื้อยังมองไม่เห็นร้าน — null = ขายได้ตามปกติ
     */
    public function sellingStatusMessage(): ?string
    {
        if ($this->is_suspended) {
            return 'ร้านถูกระงับชั่วคราว — ลูกค้ามองไม่เห็นร้าน กรุณาติดต่อทีมงาน';
        }

        if (! $this->is_active) {
            return 'ร้านปิดใช้งานอยู่ — ลูกค้ามองไม่เห็นร้าน กรุณาติดต่อทีมงาน';
        }

        if ($this->is_verified) {
            return null;
        }

        if ($this->needsOwnerKyc()) {
            return \App\Services\Ekyc\EkycGate::SELLER_PENDING_KYC_MESSAGE.' — ลงสินค้าเตรียมไว้ได้เลย ลูกค้าจะเห็นร้านทันทีที่ยืนยันเสร็จ';
        }

        return 'ร้านรอแอดมินยืนยัน — ลงเมนูเตรียมไว้ได้เลย ลูกค้าจะเห็นร้านเมื่อยืนยันแล้ว';
    }

    /**
     * ค่า is_verified ตอนสมัครร้าน (ทุกช่องทาง): เปิดอนุมัติอัตโนมัติ + เจ้าของร้านยืนยันตัวตนแล้ว
     * (ปิดสวิตช์ ekyc.enforce = กลับไปแบบเดิม — อนุมัติอัตโนมัติอย่างเดียว)
     */
    public static function initialVerifiedFor(User $owner): bool
    {
        if (! FreshMarketListing::autoApproveSellers()) {
            return false;
        }

        return ! \App\Services\Ekyc\EkycGate::enforced() || $owner->isKycVerified();
    }

    /**
     * เจ้าของร้านยืนยันตัวตนผ่านแล้ว → ร้านเริ่มขายได้ (เฉพาะตอนเปิดอนุมัติอัตโนมัติ — ปิดอยู่ = รอแอดมินกดยืนยันร้านเหมือนเดิม)
     *
     * เรียกจาก User::boot (kyc_status เปลี่ยนเป็น approved — ครอบทั้ง AI อนุมัติเอง, แอดมินอนุมัติ eKYC และ KYC แบบเดิม)
     * ร้านที่ถูกระงับ/ปิดใช้งานได้ is_verified แต่ยังขายไม่ได้จนกว่าแอดมินเปิดใช้งาน
     *
     * @return int จำนวนร้านที่เปลี่ยน
     */
    public static function promoteAfterOwnerKyc(User $owner): int
    {
        if (! FreshMarketListing::autoApproveSellers()) {
            return 0;
        }

        $sellers = self::where('user_id', $owner->id)->where('is_verified', false)->get();

        foreach ($sellers as $seller) {
            $seller->update(['is_verified' => true]);

            \Illuminate\Support\Facades\Log::info('FreshMarket: เจ้าของร้านยืนยันตัวตนแล้ว ร้านเริ่มขายได้', [
                'seller_id' => $seller->id,
                'user_id' => $owner->id,
            ]);

            if ($seller->canOperate()) {
                // แจ้งเตือนในแอป (ไม่ใช่ LINE push) — ส่งหลัง commit
                app(\App\Services\FreshMarketOrderNotifier::class)->sellerAccountEvent(
                    $seller,
                    'ร้านของคุณเริ่มขายได้แล้ว',
                    // ร้านใหม่เริ่มแบบปิดไว้ (2026-12-23) → บอกให้กดเปิดร้านก่อน ลูกค้าจึงสั่งได้
                    $seller->isOpenNow()
                        ? 'ยืนยันตัวตนเรียบร้อย ลูกค้าเห็นร้าน '.$seller->shop_name.' และสั่งซื้อได้แล้ว'
                        : 'ยืนยันตัวตนเรียบร้อย ลูกค้าเห็นร้าน '.$seller->shop_name.' แล้ว '.$seller->ownerClosedMessage()
                );
            }
        }

        return $sellers->count();
    }

    /**
     * ร้านมีพิกัดสำหรับเรียกไรเดอร์หรือไม่
     */
    public function hasPickupLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null
            && (float) $this->latitude != 0.0 && (float) $this->longitude != 0.0;
    }

    // ===== ร้านเคลื่อนที่ (รถเข็น/ตลาดนัด) + เปิด/ปิดร้าน =====

    /**
     * ค่าคอลัมน์ดิบ (null = ไม่ได้โหลดคอลัมน์นี้มา เช่น eager load แบบเลือกคอลัมน์)
     */
    protected function rawAttribute(string $key): mixed
    {
        $attributes = $this->getAttributes();

        return array_key_exists($key, $attributes) ? $attributes[$key] : null;
    }

    /**
     * เป็นร้านเคลื่อนที่หรือไม่ (ตำแหน่งร้าน = จุดที่เปิดร้านวันนี้)
     */
    public function isMobileShop(): bool
    {
        return (bool) $this->rawAttribute('is_mobile');
    }

    /**
     * มีตำแหน่งปัจจุบัน (ร้านเคลื่อนที่) ที่ใช้ได้หรือไม่
     */
    public function hasCurrentLocation(): bool
    {
        $lat = $this->rawAttribute('current_latitude');
        $lng = $this->rawAttribute('current_longitude');

        return $lat !== null && $lng !== null
            && \App\Services\DeliveryFeeCalculator::isValidCoordinate($lat, $lng);
    }

    /**
     * เปิดส่งตำแหน่งสดไว้ แต่ตำแหน่งเงียบเกิน 30 นาที (ร้านน่าจะปิดไปแล้วแต่ลืมกดปิด)
     *
     * แอป/เว็บไม่ส่งตำแหน่งนอกเวลาเปิดที่ตั้งไว้ → นอกเวลาเปิดไม่นับว่าเงียบ
     * และหลังถึงเวลาเปิดนับจากเวลาเปิดของวันนี้ (ถ้าหลังกว่าตำแหน่งล่าสุด) — กดเปิดไว้ก่อนเวลาต้องไม่ถูกปิดตอนถึงเวลาเปิดพอดี
     */
    public function isLiveLocationStale(): bool
    {
        if (! $this->rawAttribute('live_location_sharing') || ! $this->isWithinOpeningHours()) {
            return false;
        }

        $cutoff = now()->subMinutes(self::LIVE_LOCATION_STALE_MINUTES);
        $openSince = StoreHours::openSince($this->rawAttribute('opening_hours') === null ? null : $this->opening_hours);

        if ($openSince !== null && $openSince->greaterThanOrEqualTo($cutoff)) {
            return false;
        }

        return ! $this->location_updated_at || $this->location_updated_at->lt($cutoff);
    }

    /**
     * เวลาเปิด-ปิดรายวัน (รูปแบบเดียวกับ VendorStore::opening_hours) — null = ไม่จำกัดเวลา
     *
     * บันทึกผ่านโมเดลเสมอ = ถูกทำให้เป็นรูปแบบมาตรฐาน (เงื่อนไข SQL ของผลค้นหาใกล้ฉันอ่านรูปแบบนี้)
     */
    public function setOpeningHoursAttribute(mixed $value): void
    {
        $hours = StoreHours::normalize(is_string($value) ? json_decode($value, true) : $value);

        $this->attributes['opening_hours'] = $hours === null ? null : json_encode($hours);
    }

    /**
     * อยู่ในเวลาเปิดที่ตั้งไว้ไหม (ไม่ได้ตั้ง / ไม่ได้โหลดคอลัมน์มา = ไม่จำกัดเวลา)
     */
    public function isWithinOpeningHours(): bool
    {
        if (! array_key_exists('opening_hours', $this->getAttributes())) {
            return true;
        }

        return StoreHours::isOpenAt($this->opening_hours);
    }

    /**
     * ร้านเปิดรับออเดอร์อยู่ตอนนี้หรือไม่ — จุดตรวจเดียวของทุกช่องทาง (เว็บ/แอป/ตะกร้า/ชำระเงิน/LINE/การเตือนร้าน)
     *
     * = เจ้าของกดเปิดร้านไว้ (isSwitchedOpen) + อยู่ในเวลาเปิดที่ตั้งไว้ (opening_hours — ไม่ได้ตั้ง = ไม่จำกัด)
     */
    public function isOpenNow(): bool
    {
        return $this->isSwitchedOpen() && $this->isWithinOpeningHours();
    }

    /**
     * สวิตช์ร้านเปิดอยู่ (ยังไม่ดูเวลาเปิด-ปิดรายวัน)
     *
     * - is_open = false → ปิด
     * - เลยเวลาปิดที่ตั้งไว้ (closes_at) → ปิด (คำสั่งกวาดจะตั้ง is_open = false ให้ภายหลัง)
     * - ร้านเคลื่อนที่: ต้องมีตำแหน่งปัจจุบัน และถ้าเปิดตำแหน่งสดไว้ ตำแหน่งต้องไม่เงียบเกิน 30 นาที
     * - ไม่ได้โหลดคอลัมน์ is_open มา (eager load แบบเลือกคอลัมน์ / แถวที่เพิ่งสร้าง) → ถือว่าเปิดตามพฤติกรรมเดิม
     */
    public function isSwitchedOpen(): bool
    {
        if (! array_key_exists('is_open', $this->getAttributes())) {
            return true;
        }

        if (! $this->is_open) {
            return false;
        }

        if ($this->closes_at && $this->closes_at->lte(now())) {
            return false;
        }

        if ($this->isMobileShop()) {
            return $this->hasCurrentLocation() && ! $this->isLiveLocationStale();
        }

        return true;
    }

    /**
     * ข้อความบอกผู้ซื้อตอนร้านปิด (null = เปิดอยู่) — ปิดเพราะนอกเวลาเปิด = บอกเวลาเปิดครั้งถัดไป
     *
     * เจ้าของกดปิดร้านเอง = ไม่บอกเวลาเปิด (ร้านจะไม่เปิดเองจนกว่ากดเปิด)
     */
    public function closedMessage(): ?string
    {
        if ($this->isOpenNow()) {
            return null;
        }

        $next = $this->isSwitchedOpen() ? StoreHours::nextOpenText($this->opening_hours) : null;

        return $next ? 'ปิดอยู่ '.$next : self::CLOSED_MESSAGE;
    }

    /**
     * ข้อความบอกเจ้าของร้านว่าทำไมลูกค้ายังสั่งไม่ได้ (null = เปิดอยู่)
     */
    public function ownerClosedMessage(): ?string
    {
        if ($this->isOpenNow()) {
            return null;
        }

        if ($this->isSwitchedOpen()) {
            $next = StoreHours::nextOpenText($this->opening_hours);

            return 'ตอนนี้อยู่นอกเวลาเปิดที่ตั้งไว้'.($next ? ' '.$next : '').' แก้เวลาได้ที่หน้าตั้งค่าร้าน';
        }

        return self::START_CLOSED_MESSAGE;
    }

    /**
     * รับออเดอร์ได้ตอนนี้ (ผู้ซื้อเห็นร้าน + ร้านเปิดอยู่)
     */
    public function acceptsOrders(): bool
    {
        return $this->isVisibleToBuyers() && $this->isOpenNow();
    }

    /**
     * ตำแหน่งร้านที่เปิดเผยต่อผู้ซื้อได้ (เฉพาะตอนร้านเปิดเท่านั้น)
     *
     * ร้านเคลื่อนที่ = ตำแหน่งที่เปิดร้านวันนี้ / ตำแหน่งสด · ร้านประจำ = ที่อยู่ร้านที่ลงทะเบียน
     * ร้านปิด → null (ไม่เปิดเผยตำแหน่งล่าสุดของร้านเคลื่อนที่)
     *
     * @return array{latitude: float, longitude: float, label: ?string, updated_at: ?string, is_live: bool, source: string}|null
     */
    public function publicLocation(): ?array
    {
        if (! $this->isOpenNow()) {
            return null;
        }

        if ($this->isMobileShop()) {
            $live = (bool) $this->rawAttribute('live_location_sharing');

            return [
                'latitude' => (float) $this->current_latitude,
                'longitude' => (float) $this->current_longitude,
                'label' => $this->location_label,
                'updated_at' => $this->location_updated_at?->toIso8601String(),
                'is_live' => $live,
                'source' => $live ? 'live' : 'pinned',
            ];
        }

        if (! $this->hasPickupLocation()) {
            return null;
        }

        return [
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'label' => $this->address,
            'updated_at' => null,
            'is_live' => false,
            'source' => 'fixed',
        ];
    }

    /**
     * จุดรับของ (ไรเดอร์ + คิดค่าส่ง): ร้านเคลื่อนที่ = ตำแหน่งปัจจุบัน, ร้านประจำ = ที่อยู่ร้าน
     *
     * ใช้ตำแหน่งปัจจุบันแม้ร้านเพิ่งกดปิด (ออเดอร์ที่รับไว้ก่อนปิดยังต้องให้ไรเดอร์ไปรับที่จุดล่าสุด)
     *
     * @return array{latitude: float, longitude: float, address: string, is_mobile: bool}|null
     */
    public function pickupPoint(): ?array
    {
        if ($this->isMobileShop() && $this->hasCurrentLocation()) {
            $label = trim((string) $this->location_label);

            return [
                'latitude' => (float) $this->current_latitude,
                'longitude' => (float) $this->current_longitude,
                'address' => $label !== '' ? $label.' (ร้านเคลื่อนที่)' : ($this->address ?: (string) $this->shop_name),
                'is_mobile' => true,
            ];
        }

        if ($this->hasPickupLocation()) {
            return [
                'latitude' => (float) $this->latitude,
                'longitude' => (float) $this->longitude,
                'address' => $this->address ?: (string) $this->shop_name,
                'is_mobile' => false,
            ];
        }

        return null;
    }

    /**
     * สถานะหน้าร้าน (เปิด/ปิด + ตำแหน่ง) สำหรับ API และหน้าเว็บ
     *
     * @param  bool  $forOwner  เจ้าของร้านเห็นตำแหน่ง/ชื่อจุดล่าสุดแม้ร้านปิด และเห็นว่าเลือกส่งตำแหน่งสดไว้
     *                          แม้ยังไม่ถึงเวลาเปิด (outside_hours) — แอป/เว็บเริ่มส่งเองเมื่อ is_open เป็น true เท่านั้น
     * @return array<string, mixed>
     */
    public function presencePayload(bool $forOwner = false): array
    {
        $open = $this->isOpenNow();
        $mobile = $this->isMobileShop();
        $visibilityLoaded = array_key_exists('is_active', $this->getAttributes());

        $location = $this->publicLocation();

        if (! $location && $forOwner && $mobile && $this->hasCurrentLocation()) {
            $location = [
                'latitude' => (float) $this->current_latitude,
                'longitude' => (float) $this->current_longitude,
                'label' => $this->location_label,
                'updated_at' => $this->location_updated_at?->toIso8601String(),
                'is_live' => false,
                'source' => 'last_known',
            ];
        }

        return [
            'is_mobile' => $mobile,
            'is_open' => $open,
            'status' => $open ? 'open' : 'closed',
            'status_text' => $open ? 'เปิดอยู่' : 'ปิดอยู่',
            'closed_message' => $this->closedMessage(),
            'can_order' => $open && (! $visibilityLoaded || $this->isVisibleToBuyers()),
            'opened_at' => $open ? $this->opened_at?->toIso8601String() : null,
            'closes_at' => $open ? $this->closes_at?->toIso8601String() : null,
            'location_label' => ($open || $forOwner) ? $this->location_label : null,
            'live_location_sharing' => ($open || ($forOwner && $this->isSwitchedOpen())) && (bool) $this->rawAttribute('live_location_sharing'),
            'location_updated_at' => ($mobile && ($open || $forOwner)) ? $this->location_updated_at?->toIso8601String() : null,
            'location' => $location,
            // 🕘 (2026-12-23) เวลาเปิด-ปิดรายวัน (null = ไม่จำกัดเวลา) · outside_hours = เจ้าของเปิดร้านไว้แต่ยังไม่ถึงเวลาเปิด
            'opening_hours' => array_key_exists('opening_hours', $this->getAttributes()) ? $this->opening_hours : null,
            'outside_hours' => ! $open && $this->isSwitchedOpen(),
        ] + ($forOwner ? [
            'switched_open' => $this->isSwitchedOpen(),
            'owner_message' => $this->ownerClosedMessage(),
        ] : []);
    }

    /**
     * ยอดค่า GP ค้างชำระของร้าน (จากออเดอร์เก็บเงินปลายทางที่หักจาก wallet ไม่ได้)
     */
    public function outstandingGpDebt(): float
    {
        if (! $this->user_id) {
            return 0.0;
        }

        return round((float) WalletDebt::active()
            ->forUser((int) $this->user_id)
            ->where('source_type', \App\Services\FreshMarketService::DEBT_SOURCE_GP)
            ->sum('remaining_amount'), 2);
    }

    /**
     * อัพเดทสถิติ
     */
    public function refreshStats(): void
    {
        $this->update([
            // นับสินค้าที่ยังไม่ถูกลบ (ขายอยู่ + ของหมดชั่วคราว) — ใช้คุมโควต้าลงขาย
            'total_listings' => $this->listings()->whereIn('status', ['active', 'sold_out', 'draft'])->count(),
            'total_sales' => $this->orders()->where('order_status', 'completed')->count(),
            'total_revenue' => $this->orders()->where('order_status', 'completed')->sum('seller_earning'),
        ]);
    }

    /**
     * อัพเดทคะแนนรีวิวเฉลี่ยจาก orders ที่มี buyer_rating
     * รวมดาวที่แอดมินลดเพราะปฏิเสธออเดอร์โดยไม่สมควร (ShopOrderCase — เรื่องละ 1 รายการ)
     */
    public function updateRating(): void
    {
        // ล็อกแถวร้านก่อนนับ: รีวิวใหม่กับแอดมินลดดาวพร้อมกัน ต้องคำนวณทีละฝั่ง ไม่เขียนทับกัน
        // (ต้องอยู่ใน transaction — ไม่งั้นล็อกหลุดทันทีที่ query จบ)
        DB::transaction(function () {
            $locked = static::withTrashed()->whereKey($this->id)->lockForUpdate()->first();

            $totals = $this->ratingTotals(true);
            $rating = [
                'rating_average' => ShopOrderCase::averageOf($totals['sum'], $totals['count']),
                'rating_count' => $totals['count'],
            ];

            // บันทึกผ่านแถวที่เพิ่งล็อก — ตัว $this อาจถือค่าเก่า แล้ว Eloquent คิดว่าไม่มีอะไรเปลี่ยน
            $locked?->forceFill($rating)->save();
            $this->forceFill($rating)->syncOriginalAttributes(array_keys($rating));
        });
    }

    /**
     * ผลรวมดาว + จำนวนที่ใช้คิดคะแนนร้าน (รีวิวของลูกค้า + ดาวที่แอดมินลด)
     *
     * @return array{sum: float, count: int}
     */
    public function ratingTotals(bool $lock = false): array
    {
        $stats = $this->orders()
            ->whereNotNull('buyer_rating')
            ->selectRaw('SUM(buyer_rating) as total_stars, COUNT(*) as total')
            ->toBase()
            ->first();

        $penalties = ShopOrderCase::penaltyStars('fresh_market_seller_id', (int) $this->id, $lock);
        $penaltySum = array_sum(array_map(fn ($stars, $count) => $stars * $count, array_keys($penalties), $penalties));

        return [
            'sum' => (float) ($stats->total_stars ?? 0) + $penaltySum,
            'count' => (int) ($stats->total ?? 0) + array_sum($penalties),
        ];
    }

    /**
     * หาผู้ขายจาก LINE User ID
     */
    public static function findByLineUserId(string $lineUserId): ?self
    {
        return self::where('line_user_id', $lineUserId)->first();
    }

    // ===== Broadcast Methods =====

    /**
     * ตรวจสอบว่ามี broadcast credits คงเหลือ
     */
    public function hasBroadcastCredits(): bool
    {
        if ($this->broadcast_package_type === 'unlimited'
            && $this->broadcast_package_expires_at?->isFuture()) {
            return true;
        }

        return $this->broadcast_credits > 0;
    }

    /**
     * ใช้ broadcast credit 1 ครั้ง (atomic เพื่อป้องกัน race condition)
     */
    public function useBroadcastCredit(): bool
    {
        // unlimited ไม่ต้องหักเครดิต
        if ($this->broadcast_package_type === 'unlimited'
            && $this->broadcast_package_expires_at?->isFuture()) {
            return true;
        }

        // atomic decrement: หักเฉพาะเมื่อยังมีเครดิตเหลือ
        $updated = static::where('id', $this->id)
            ->where('broadcast_credits', '>', 0)
            ->update(['broadcast_credits' => \Illuminate\Support\Facades\DB::raw('broadcast_credits - 1')]);

        if ($updated > 0) {
            $this->refresh();

            return true;
        }

        return false;
    }
}
