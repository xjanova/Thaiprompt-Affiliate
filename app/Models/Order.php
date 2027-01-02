<?php

namespace App\Models;

use App\Contracts\RiderDeliverable;
use App\Events\Marketplace\NoRiderOrderCancelled;
use App\Exceptions\ShopException;
use App\Services\Marketplace\MarketTimeouts;
use App\Services\OrderZoneService;
use App\Services\Shop\CouponService;
use App\Services\Shop\ShopOrderNotifier;
use App\Support\Carriers;
use App\Support\Shop\PaymentMethod;
use App\Support\TransactionGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ออเดอร์ร้านค้า e-commerce
 *
 * 🛒 (2026-09-25) Workstream D:
 *   - ออเดอร์ที่สร้างจากแอปแยก 1 ออเดอร์ต่อ 1 ร้าน (store_id) — ออเดอร์เก่าจากเว็บอาจมีหลายผู้ขาย
 *   - ส่งด้วยไรเดอร์ได้ (delivery_method = rider) → implement RiderDeliverable
 *   - ยกเลิก: คืนเงินเฉพาะเมื่อจ่ายแล้วจริง (payment_status = paid) · คืนสต็อกเฉพาะเมื่อตัดไปแล้ว (stock_deducted_at)
 *   - แจ้งผู้ซื้อเมื่อสถานะเปลี่ยน / แจ้งผู้ขายเมื่อมีออเดอร์ที่ต้องทำ ผ่าน ShopOrderNotifier (ในแอป + push)
 */
class Order extends Model implements RiderDeliverable
{
    use SoftDeletes;

    /** สถานะที่ถือว่าจบแล้ว (ไม่ย้อนสถานะตามงานไรเดอร์/ไม่ยกเลิกซ้ำ) */
    public const TERMINAL_STATUSES = ['completed', 'cancelled', 'refunded'];

    public const DELIVERY_PARCEL = 'parcel';

    public const DELIVERY_RIDER = 'rider';

    /** 🏪 ผู้ซื้อมารับสินค้าเองที่ร้าน (ไม่มีค่าส่ง ไม่ต้องใช้ที่อยู่) */
    public const DELIVERY_PICKUP = 'pickup';

    /**
     * 📦 ส่งของด่วน (เจ้าของสั่ง 2026-12-30): ผู้ซื้อเรียกคนส่งของเองหลังร้านเตรียมเสร็จ (งานช่าง หมวด parcel-delivery)
     * ออเดอร์ไม่มีค่าส่ง · ค่าเรียก 30 บาทและค่าวิ่งอยู่ที่งานเรียกคนส่งของ ไม่ผ่านสูตรค่าส่งไรเดอร์
     */
    public const DELIVERY_EXPRESS = 'express';

    /** วิธีรับสินค้าทั้งหมดที่ระบบรู้จัก (rider = ออเดอร์จากเครื่อง POS เท่านั้น — หน้าเว็บ/แอปสั่งไม่ได้แล้ว) */
    public const DELIVERY_METHODS = [self::DELIVERY_PARCEL, self::DELIVERY_RIDER, self::DELIVERY_PICKUP, self::DELIVERY_EXPRESS];

    /**
     * ชื่อวิธีรับสินค้าแบบสั้น (หน้าร้าน แอดมิน อีเมล)
     */
    public function deliveryLabel(): string
    {
        return match ($this->delivery_method ?? self::DELIVERY_PARCEL) {
            self::DELIVERY_RIDER => 'ไรเดอร์',
            self::DELIVERY_PICKUP => 'รับที่ร้าน',
            self::DELIVERY_EXPRESS => 'ส่งของด่วน',
            default => 'พัสดุ',
        };
    }

    /**
     * 🔒 รหัสรับของของผู้ซื้อ — ห้ามหลุดไปกับ toArray()/JSON (ร้านต้องได้จากผู้ซื้อที่หน้าร้านเท่านั้น)
     * ผู้ซื้อเห็นผ่าน ShopPresenter::buyerPickup() ที่ส่งให้เฉพาะเจ้าของออเดอร์
     */
    protected $hidden = [
        'pickup_code',
        'pickup_code_attempts',
        'pickup_code_locked_until',
        // เขตของร้านตอนสั่ง — ใช้แบ่งกองคีย์แมนภายในเท่านั้น (ไม่อยู่ใน $fillable โดยตั้งใจ)
        'zone_amp_code',
    ];

    /**
     * true = อย่าแจ้งผู้ซื้อตอนบันทึกครั้งนี้ (เช่น ระบบไรเดอร์แจ้งเองแล้ว / ผู้ซื้อกดเอง)
     * เป็น property ปกติ ไม่ใช่คอลัมน์
     */
    public bool $suppressStatusNotification = false;

    protected $fillable = [
        'preferred_rider_id',  // ไรเดอร์รอบ 2
        'rider_bonus_amount',  // ไรเดอร์รอบ 2
        'delivery_subsidy_amount',  // ไรเดอร์รอบ 2
        'rider_package_size',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'rider_package_weight_kg',  // น้ำหนักของที่ร้านกรอกตอนเรียกไรเดอร์ 2026-12-20
        'settlement_deferred',  // ไรเดอร์รอบ 2
        'order_number',
        'checkout_group',
        'user_id',
        'store_id',
        'shipping_address_id',
        'status',
        'subtotal',
        'discount_amount',
        'product_discount',
        'shipping_discount',
        'discount_funded_by',
        'shipping_fee',
        'delivery_method',
        'shipping_provider_id',
        'tax_amount',
        'vat_percentage',
        'vat_included',
        'total_amount',
        'platform_commission',
        'seller_earning',
        'payment_method',
        'payment_status',
        'paid_at',
        'stock_deducted_at',
        'payment_reference',
        'shipping_provider',
        'tracking_number',
        'shipped_at',
        'delivered_at',
        'estimated_delivery_at',
        'shipping_address_snapshot',
        'customer_notes',
        'admin_notes',
        'has_unread_messages',
        'last_message_at',
        'cancellation_reason',
        'refund_reason',
        'refunded_at',
        'refunded_by',
        'cancelled_at',
        'cashback_amount',
        'cashback_processed',
        'cashback_processed_at',
        'pickup_code',  // 🏪 รับที่ร้าน
        'pickup_ready_at',  // 🏪 รับที่ร้าน
        'store_picked_up_at',  // 🏪 รับที่ร้าน
    ];

    protected $casts = [
        'pickup_ready_at' => 'datetime',  // 🏪 รับที่ร้าน
        'store_picked_up_at' => 'datetime',  // 🏪 รับที่ร้าน
        'pickup_code_locked_until' => 'datetime',  // 🏪 รับที่ร้าน
        'pickup_code_attempts' => 'integer',  // 🏪 รับที่ร้าน
        'rider_bonus_amount' => 'decimal:2',  // ไรเดอร์รอบ 2
        'rider_package_weight_kg' => 'decimal:2',  // น้ำหนักของ 2026-12-20
        'delivery_subsidy_amount' => 'decimal:2',  // ไรเดอร์รอบ 2
        'settlement_deferred' => 'boolean',  // ไรเดอร์รอบ 2
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'product_discount' => 'decimal:2',
        'shipping_discount' => 'decimal:2',
        'shipping_fee' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'vat_included' => 'boolean',
        'total_amount' => 'decimal:2',
        'platform_commission' => 'decimal:2',
        'seller_earning' => 'decimal:2',
        'cashback_amount' => 'decimal:2',
        'cashback_processed' => 'boolean',
        'cashback_processed_at' => 'datetime',
        'paid_at' => 'datetime',
        'stock_deducted_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'estimated_delivery_at' => 'datetime',
        'last_message_at' => 'datetime',
        'has_unread_messages' => 'boolean',
        'shipping_address_snapshot' => 'array',
        'refunded_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($order) {
            if (empty($order->order_number)) {
                $order->order_number = 'ORD-'.date('Ymd').'-'.strtoupper(\Illuminate\Support\Str::random(6));
            }
        });

        // 📍 (2026-12-23) จำเขตของร้านไว้ตั้งแต่ตอนสั่ง — ร้านแก้ที่อยู่ทีหลังต้องไม่เปลี่ยนคนรับส่วนแบ่งกองคีย์แมน
        //    ออเดอร์ที่ตอนสร้างยังไม่รู้ร้าน (รู้จากรายการสินค้า) → จำตอนจ่ายเงิน/เปลี่ยนสถานะหลังจ่าย
        static::creating(fn (Order $order) => app(OrderZoneService::class)->stampOrder($order));
        static::updating(function (Order $order) {
            if ($order->payment_status === 'paid' && $order->isDirty(['payment_status', 'status'])) {
                app(OrderZoneService::class)->stampOrder($order);
            }
        });

        // 🔔 แจ้งผู้ซื้อ/ผู้ขายเมื่อสถานะเปลี่ยน (ครอบทุกจุดที่แก้สถานะผ่าน Eloquent: ร้าน, แอดมิน, ไรเดอร์, ระบบจ่ายเงิน)
        //    ห้ามให้การแจ้งเตือนทำให้การบันทึกออเดอร์ล้ม
        static::updated(function (Order $order) {
            try {
                app(ShopOrderNotifier::class)->orderUpdated($order);
            } catch (\Throwable $e) {
                Log::warning('Order status notification failed', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * 💳 normalize วิธีชำระเงินทุกครั้งที่เขียน (cash_on_delivery → cod, bank → bank_transfer, card → credit_card)
     * คอลัมน์เป็น enum — ค่าที่ไม่ normalize จะทำให้ insert พังใน strict mode
     */
    public function setPaymentMethodAttribute($value): void
    {
        $this->attributes['payment_method'] = is_string($value) ? PaymentMethod::normalize($value) : $value;
    }

    // =====================================================
    // Relations
    // =====================================================

    /**
     * Get the customer
     *
     * 🗑️ (2026-09-25) withTrashed: User ใช้ SoftDeletes แล้ว — ผู้ซื้อที่ลบบัญชี (ข้อมูลถูกปกปิดเป็น
     *    "ผู้ใช้ที่ลบบัญชี") ต้องยังโหลดได้ ไม่งั้นหน้าออเดอร์ที่เรียก $order->user->name พังทั้งหน้า
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /**
     * ร้านค้าของออเดอร์ (ออเดอร์จากแอปมีร้านเดียวเสมอ)
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class, 'store_id');
    }

    /**
     * Get the shipping address
     */
    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(ShippingAddress::class, 'shipping_address_id');
    }

    /**
     * Get all order items
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    /**
     * Get shipping provider relation
     */
    public function shippingProviderRelation(): BelongsTo
    {
        return $this->belongsTo(ShippingProvider::class, 'shipping_provider_id');
    }

    /**
     * ชื่อเรียกเดียวกับ shippingProviderRelation — หน้าจัดการการจัดส่งของร้าน/แอดมิน eager load 'shippingProvider'
     * (SELLER-03/SHOP-14: เดิมไม่มี relation นี้ → RelationNotFoundException ทั้งหน้า)
     */
    public function shippingProvider(): BelongsTo
    {
        return $this->shippingProviderRelation();
    }

    /**
     * Get tracking history
     */
    public function trackingHistory(): HasMany
    {
        return $this->hasMany(OrderTrackingHistory::class, 'order_id')
            ->orderBy('tracked_at', 'desc');
    }

    /**
     * Get messages (chat)
     */
    public function messages(): HasMany
    {
        return $this->hasMany(OrderMessage::class, 'order_id')
            ->orderBy('created_at', 'asc');
    }

    /**
     * Get unread messages count
     */
    public function unreadMessages(): HasMany
    {
        return $this->hasMany(OrderMessage::class, 'order_id')
            ->where('is_read', false);
    }

    /**
     * Get the payment transaction
     */
    public function paymentTransaction(): HasOne
    {
        return $this->hasOne(PaymentTransaction::class, 'order_id')
            ->where('type', 'order_payment')
            ->latest()
            ->latest('id'); // ออกบิลใหม่ในวินาทีเดียวกับที่ปิดบิลเดิม → ต้องได้ใบใหม่เสมอ
    }

    /**
     * งานไรเดอร์ทั้งหมดของออเดอร์นี้ (rider_jobs.source_type/source_id)
     */
    public function riderJobs(): MorphMany
    {
        return $this->morphMany(RiderJob::class, 'source', 'source_type', 'source_id');
    }

    /**
     * งานไรเดอร์ล่าสุดที่ยังไม่จบ (null = ไม่มี)
     */
    public function activeRiderJob(): ?RiderJob
    {
        return RiderJob::forSource($this)->nonTerminal()->latest('id')->first();
    }

    // =====================================================
    // Scopes
    // =====================================================

    /**
     * Scope: Pending orders
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope: Paid orders
     */
    public function scopePaid($query)
    {
        return $query->where('payment_status', 'paid');
    }

    /**
     * Scope: Processing orders
     */
    public function scopeProcessing($query)
    {
        return $query->where('status', 'processing');
    }

    /**
     * Scope: Shipped orders
     */
    public function scopeShipped($query)
    {
        return $query->where('status', 'shipped');
    }

    /**
     * Scope: Completed orders
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope: Cancelled orders
     */
    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    /**
     * Scope: ออเดอร์ที่มีสินค้าของผู้ขายคนนี้ (ตัวกรองสิทธิ์ฝั่งร้าน — กัน IDOR)
     */
    public function scopeForSeller($query, int $sellerId)
    {
        return $query->whereHas('items', fn ($q) => $q->where('seller_id', $sellerId));
    }

    // =====================================================
    // Labels / สถานะ
    // =====================================================

    /**
     * Get status badge color
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'warning',
            'paid' => 'info',
            'processing' => 'primary',
            'shipped' => 'info',
            'delivered' => 'success',
            'completed' => 'success',
            'cancelled' => 'danger',
            'refunded' => 'secondary',
            default => 'secondary',
        };
    }

    /**
     * Get status label in Thai
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => $this->isCod() ? 'รอร้านยืนยัน' : 'รอชำระเงิน',
            'paid' => 'ชำระเงินแล้ว รอร้านยืนยัน',
            'processing' => 'กำลังเตรียมสินค้า',
            'shipped' => 'จัดส่งแล้ว',
            'delivered' => 'ส่งถึงแล้ว',
            'completed' => 'สำเร็จ',
            'cancelled' => 'ยกเลิก',
            'refunded' => 'คืนเงิน',
            default => 'ไม่ทราบสถานะ',
        };
    }

    /**
     * ชำระเงินแล้วหรือยัง
     */
    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    /**
     * เป็นออเดอร์เก็บเงินปลายทางหรือไม่
     */
    public function isCod(): bool
    {
        return PaymentMethod::normalize($this->payment_method) === PaymentMethod::COD;
    }

    /**
     * 💵 ลูกค้าจ่ายเงินสดให้ร้านตอนมารับของเอง — เงินไม่ผ่านระบบ (payment_status คงเป็น pending ตลอด)
     */
    public function isCashAtShop(): bool
    {
        return $this->isCod() && $this->isStorePickup();
    }

    /**
     * ส่งด้วยไรเดอร์หรือไม่
     */
    public function isRiderDelivery(): bool
    {
        return ($this->delivery_method ?? self::DELIVERY_PARCEL) === self::DELIVERY_RIDER;
    }

    /**
     * 🏪 ผู้ซื้อเลือกมารับสินค้าเองที่ร้าน
     */
    public function isStorePickup(): bool
    {
        return ($this->delivery_method ?? self::DELIVERY_PARCEL) === self::DELIVERY_PICKUP;
    }

    /**
     * 📦 ส่งของด่วน — ผู้ซื้อเรียกคนส่งของ (งานช่าง) มารับที่ร้าน
     */
    public function isExpressDelivery(): bool
    {
        return ($this->delivery_method ?? self::DELIVERY_PARCEL) === self::DELIVERY_EXPRESS;
    }

    /**
     * ออเดอร์ที่ร้านต้องสแกน/กรอกรหัสรับของก่อนปล่อยของ (มารับเองที่ร้าน และส่งของด่วน)
     */
    public static function usesPickupCode(?string $deliveryMethod): bool
    {
        return in_array($deliveryMethod, [self::DELIVERY_PICKUP, self::DELIVERY_EXPRESS], true);
    }

    /**
     * งานเรียกคนส่งของที่ผูกกับออเดอร์นี้ (ส่งของด่วน)
     */
    public function courierBookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class, 'order_id');
    }

    /**
     * 🏪 ผู้ซื้อรับของที่ร้านแล้ว (ร้านยืนยันรหัสของผู้ซื้อถูกต้อง) — ใช้ตัดสินปล่อยเงินร้านทันที
     */
    public function storePickupDone(): bool
    {
        return $this->isStorePickup()
            && $this->store_picked_up_at !== null
            && in_array($this->status, ['delivered', 'completed'], true);
    }

    /**
     * 🏪 แปลงค่าที่ผู้เรียกส่งมาเป็นวิธีรับสินค้าที่รู้จัก (ค่าแปลก/ว่าง = ส่งพัสดุ)
     */
    public static function normalizeDeliveryMethod(mixed $value): string
    {
        return in_array($value, self::DELIVERY_METHODS, true) ? (string) $value : self::DELIVERY_PARCEL;
    }

    /**
     * 🏪 สุ่มรหัสรับของ 6 หลัก (random_int = สุ่มแบบปลอดภัยสำหรับรหัสลับ)
     */
    public static function newPickupCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * ร้านเริ่มเตรียม/ส่งของได้หรือยัง: จ่ายแล้ว หรือเป็น COD ที่ยังไม่จบ
     */
    public function isReadyForFulfilment(): bool
    {
        if (in_array($this->status, self::TERMINAL_STATUSES, true)) {
            return false;
        }

        return $this->isPaid() || ($this->isCod() && $this->payment_status === 'pending');
    }

    /**
     * user_id ของผู้ขายทุกคนในออเดอร์
     *
     * @return array<int>
     */
    public function sellerIds(): array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get(['id', 'seller_id']);

        return $items->pluck('seller_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
    }

    /**
     * ออเดอร์เก่า (เว็บ) ที่มีสินค้าหลายผู้ขายในออเดอร์เดียว
     */
    public function isMultiSeller(): bool
    {
        return count($this->sellerIds()) > 1;
    }

    /**
     * มีไรเดอร์รับของไปแล้ว (ยกเลิกออเดอร์ไม่ได้ ต้องให้ไรเดอร์ส่ง/ส่งไม่สำเร็จก่อน)
     */
    public function hasRiderPastPickup(): bool
    {
        if (! $this->exists) {
            return false;
        }

        return RiderJob::forSource($this)
            ->whereIn('status', ['picked_up', 'delivering', RiderJob::STATUS_AWAITING_RELEASE, 'delivered', 'completed'])
            ->exists();
    }

    // =====================================================
    // เปลี่ยนสถานะ
    // =====================================================

    /**
     * Mark as paid
     */
    public function markAsPaid(?string $paymentReference = null): void
    {
        $this->payment_status = 'paid';
        $this->status = 'paid';
        $this->paid_at = now();
        if ($paymentReference) {
            $this->payment_reference = $paymentReference;
        }
        $this->save();
    }

    /**
     * Mark as processing
     */
    public function markAsProcessing(): void
    {
        $this->status = 'processing';
        $this->save();
    }

    /**
     * Mark as shipped with tracking info
     */
    public function markAsShipped(
        ?string $trackingNumber = null,
        ?string $shippingProvider = null,
        ?int $shippingProviderId = null
    ): void {
        $this->status = 'shipped';
        $this->shipped_at = now();

        if ($trackingNumber) {
            $this->tracking_number = $trackingNumber;
        }
        if ($shippingProvider) {
            $this->shipping_provider = $shippingProvider;
        }
        if ($shippingProviderId) {
            $this->shipping_provider_id = $shippingProviderId;
        }

        $this->save();

        // บันทึกประวัติการติดตาม
        OrderTrackingHistory::createEntry($this, 'shipped', 'จัดส่งแล้ว', [
            'description' => "หมายเลขพัสดุ: {$trackingNumber}",
            'tracking_number' => $trackingNumber,
            'shipping_provider' => $shippingProvider,
            'created_by_type' => 'seller',
        ]);
    }

    /**
     * อัพเดทข้อมูลการติดตาม
     */
    public function updateTracking(array $data): void
    {
        if (isset($data['tracking_number'])) {
            $this->tracking_number = $data['tracking_number'];
        }
        if (isset($data['shipping_provider'])) {
            $this->shipping_provider = $data['shipping_provider'];
        }
        if (isset($data['shipping_provider_id'])) {
            $this->shipping_provider_id = $data['shipping_provider_id'];
        }
        if (isset($data['estimated_delivery_at'])) {
            $this->estimated_delivery_at = $data['estimated_delivery_at'];
        }
        $this->save();

        // บันทึกประวัติ
        if (isset($data['status']) && isset($data['title'])) {
            OrderTrackingHistory::createEntry($this, $data['status'], $data['title'], $data);
        }
    }

    /**
     * Get tracking URL
     */
    public function getTrackingUrlAttribute(): ?string
    {
        if (! $this->tracking_number) {
            return null;
        }

        if ($this->shippingProviderRelation) {
            return $this->shippingProviderRelation->getTrackingLink($this->tracking_number);
        }

        return Carriers::link($this->shipping_provider, $this->tracking_number);
    }

    /**
     * Mark as delivered
     *
     * ส่งถึงแล้ว = สินค้าทุกชิ้นที่ยังไม่ถูกยกเลิกเปลี่ยนเป็น delivered ด้วย
     * ⚠️ ไม่ตั้ง COD เป็น paid ที่นี่: COD ที่ร้าน/ขนส่งเก็บเงินเอง แพลตฟอร์มไม่ได้รับเงิน
     *    (ถ้าตั้ง paid ระบบแบ่งเงินจะจ่ายร้านซ้ำ) — COD ที่ไรเดอร์เก็บจะถูกตั้ง paid ใน onRiderCodSettled
     *    (หลังหักเงินไรเดอร์เข้าระบบสำเร็จเท่านั้น)
     */
    public function markAsDelivered(): void
    {
        $this->status = 'delivered';
        $this->delivered_at = $this->delivered_at ?? now();
        if (! $this->shipped_at) {
            $this->shipped_at = $this->delivered_at;
        }
        $this->save();

        $this->items()
            ->whereNotIn('status', ['cancelled', 'refunded', 'completed'])
            ->update(['status' => 'delivered']);
    }

    /**
     * ผู้ซื้อกด "ได้รับสินค้าแล้ว" ได้ไหม
     *
     * - ส่งถึงแล้ว (delivered) = ได้เสมอ
     * - 📦 (2026-12-22) ส่งพัสดุแล้ว (shipped) แต่ร้านไม่เคยกด "ส่งถึง" = ได้เช่นกัน — เดิมปุ่มไม่มีวันขึ้น
     *   ออเดอร์ค้าง "จัดส่งแล้ว" ตลอด ผู้ซื้อรีวิวไม่ได้ ร้านรอเงิน 21 วัน
     * ส่งด้วยไรเดอร์ / รับที่ร้าน มีขั้นยืนยันของตัวเอง (สแกน/รหัสรับของ) → ใช้ทางนี้ข้ามขั้นไม่ได้
     */
    public function canConfirmReceived(): bool
    {
        if ($this->status === 'delivered') {
            return true;
        }

        return $this->status === 'shipped'
            && $this->payment_status === 'paid'
            && ! $this->isRiderDelivery()
            && ! $this->isStorePickup()
            && ! $this->settlement_deferred
            // ออเดอร์เก่าที่รวมหลายร้าน: ยังมีร้านที่ไม่ได้ส่ง → ปิดทั้งใบไม่ได้ (ร้านนั้นจะส่งของต่อไม่ได้ แต่ได้เงิน)
            // ร้านเดียวไม่ต้องเช็ค — แอดมินใส่เลขพัสดุให้ = ออเดอร์เป็นจัดส่งแล้ว โดยรายการสินค้ายังเป็นรอส่ง
            && ! ($this->isMultiSeller() && $this->items()->whereIn('status', ['pending', 'processing'])->exists());
    }

    /**
     * ปิดออเดอร์ตามที่ผู้ซื้อยืนยันรับของ (ผู้เรียกล็อกแถว + ตรวจ canConfirmReceived แล้ว)
     *
     * ยังไม่เคยบันทึกเวลาส่งถึง → ใช้เวลาที่ผู้ซื้อยืนยัน (วันพักเงินร้านนับจากตรงนี้)
     *
     * 🐛 (2027-01-02) เดิมไม่แจ้งร้าน — ร้านที่ส่งของเองไม่รู้เลยว่าลูกค้าได้ของและออเดอร์สำเร็จแล้ว
     */
    public function confirmReceivedByBuyer(): void
    {
        $this->delivered_at ??= now();
        $this->markAsCompleted();

        // ส่งหลัง commit และครั้งเดียวต่อออเดอร์ (notifySellers จัดการให้)
        app(ShopOrderNotifier::class)->notifySellers($this, 'buyer_received');
    }

    /**
     * Mark as completed
     */
    public function markAsCompleted(): void
    {
        $this->status = 'completed';
        $this->save();

        $this->items()
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->update(['status' => 'completed']);
    }

    /**
     * ยกเลิกคำสั่งซื้อ
     *
     * 🐛 (2026-09-25) SHOP-06 / CC-05: เดิมคืนเงินตามสถานะ (paid/processing) และคืนสต็อกทุกครั้ง
     *    → ออเดอร์ที่ยังไม่จ่ายแต่สถานะ processing ถูกคืนเงินเข้า wallet (สร้างเงินจากอากาศ)
     *    → สร้างออเดอร์ค้างจ่ายแล้วยกเลิกวนไป สต็อกบวมไม่จำกัด
     *    ตอนนี้:
     *    - คืนเงิน (RefundService) เฉพาะ payment_status = paid และทำครั้งเดียว (ล็อกแถว + เช็คสถานะ)
     *    - คืนสต็อกเฉพาะเมื่อ stock_deducted_at ไม่ว่าง (ตัดไปแล้วจริง)
     *    - คืนสิทธิ์คูปอง + ยกเลิกงานไรเดอร์ที่ยังไม่รับของ
     *    - คืนเงินล้มเหลว → โยน ShopException (ไม่ยกเลิกเงียบๆ ทั้งที่ลูกค้ายังไม่ได้เงินคืน)
     *
     * @param  string|null  $reason  เหตุผลในการยกเลิก
     * @param  int|null  $adminId  Admin ID ถ้ายกเลิกโดย Admin
     * @param  string  $cancelledBy  buyer | seller | admin | system
     * @param  int|null  $actorId  ผู้ใช้ที่กดยกเลิก (จดในประวัติออเดอร์ · ไม่ส่ง = แอดมินที่ส่งมา)
     * @return array{cancelled: bool, refunded: bool, already: bool}
     *
     * @throws ShopException REFUND_FAILED เมื่อคืนเงินไม่สำเร็จ (ออเดอร์ไม่ถูกเปลี่ยน)
     */
    public function cancel(?string $reason = null, ?int $adminId = null, string $cancelledBy = 'buyer', ?int $actorId = null): array
    {
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : 'ยกเลิกโดยลูกค้า';
        $notifySellers = false;
        // กติกาตัดเวลา (2026-10-13): ผู้ซื้อยกเลิกหลังหาไรเดอร์ไม่ได้เกินเวลา → ยิง NoRiderOrderCancelled หลัง commit
        $noRiderCancel = null;

        $result = DB::transaction(function () use ($reason, $adminId, $cancelledBy, $actorId, &$notifySellers, &$noRiderCancel) {
            // ลองใหม่หลังชนล็อก → ตัดสินใหม่จากสถานะล่าสุด
            $notifySellers = false;
            $noRiderCancel = null;

            /** @var Order|null $order */
            $order = static::whereKey($this->getKey())->lockForUpdate()->first();

            if (! $order) {
                return ['cancelled' => false, 'refunded' => false, 'already' => false];
            }

            if (in_array($order->status, ['cancelled', 'refunded'], true)) {
                $this->setRawAttributes($order->getAttributes(), true);

                return ['cancelled' => true, 'refunded' => $order->status === 'refunded', 'already' => true];
            }

            // ไรเดอร์รอบ 2 รอบแก้ 2 (B4): เงินพักรอตัดสินการส่งมอบ (วางของแล้ว/ร้องเรียน/ผู้ซื้อยืนยันรับของแล้ว)
            // → ยกเลิกทางปกติไม่ได้ ต้องให้แอดมินตัดสินที่หน้างานไรเดอร์ (ปล่อยเงิน/คืนเงิน) — ล็อกแถวงานไว้กันร้องเรียนแทรก
            if ($hold = $order->riderHandoverHoldMessage(true) ?? app(\App\Services\Rider\FailureReviewService::class)->refundHoldMessage($order)) {
                throw ShopException::make(ShopException::HANDOVER_PENDING, $hold, 409);
            }

            // ผู้ซื้อยกเลิก: ตรวจซ้ำหลังล็อกแถว (กันชนกับร้านที่กดส่งของพร้อมกัน / ออเดอร์หลายร้านที่บางร้านส่งแล้ว)
            if ($cancelledBy === 'buyer' && ! $order->canBeCancelled()) {
                throw ShopException::make(
                    ShopException::ACTION_NOT_ALLOWED,
                    'ยกเลิกคำสั่งซื้อไม่ได้แล้ว เนื่องจากร้านจัดส่งสินค้าบางรายการไปแล้ว กรุณาติดต่อร้านหรือเจ้าหน้าที่',
                    409
                );
            }

            $wasPaid = $order->payment_status === 'paid';
            $notifySellers = $cancelledBy === 'buyer'
                && ($wasPaid || $order->isCod())
                && in_array($order->status, ['pending', 'paid', 'processing'], true);

            // จดไว้ก่อนงานไรเดอร์ถูกยกเลิกด้านล่าง (งานที่ยังหาคนรับไม่ได้เกินเวลาที่ผู้ซื้อยกเลิกได้)
            if ($cancelledBy === 'buyer' && $order->isRiderDelivery()) {
                $openJob = RiderJob::forSource($order)->open()->latest('id')->first();

                if ($openJob && app(MarketTimeouts::class)->noRiderBuyerCancelDue($openJob)) {
                    $noRiderCancel = [
                        'job_id' => (int) $openJob->id,
                        'minutes' => MarketTimeouts::minutesSince($openJob->searchStartedAt()),
                    ];
                }
            }

            // 1) ยกเลิกงานไรเดอร์ที่ยังไม่จบ (รับของแล้ว → failed + แจ้งคืนของที่ร้าน)
            try {
                app(\App\Services\RiderDispatchService::class)->cancelJobsForSource($order, $cancelledBy, $reason);
            } catch (\Throwable $e) {
                // ล้มทุกกรณีรวม deadlock (MySQL ย้อน transaction แล้ว ล็อกออเดอร์หลุด) → โยนต่อด้านล่าง
                Log::error('Order cancel: cancel rider jobs failed — cancel aborted', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);

                // 🔒 ยกเลิกงานไรเดอร์ไม่สำเร็จ → ห้ามยกเลิก/คืนเงินต่อ (ธุรกรรมย้อนกลับ)
                throw $e;
            }

            // 1b) 📦 ส่งของด่วน: ปิดงานเรียกคนส่งของที่ค้างอยู่ (คืนค่าเรียกตามกติกางานช่าง) — ล้ม = ไม่ยกเลิกออเดอร์
            if ($order->isExpressDelivery()) {
                app(\App\Services\Shop\ExpressDeliveryService::class)->cancelForOrder($order, $cancelledBy);
            }

            // 2) คืนสต็อกเฉพาะที่ตัดไปแล้วจริง
            $order->restoreStockOnce();

            // 3) คืนสิทธิ์คูปองที่ใช้กับออเดอร์นี้
            app(CouponService::class)->releaseForOrder($order);

            // 4) คืนเงินเฉพาะออเดอร์ที่จ่ายแล้ว
            if ($wasPaid) {
                try {
                    app(\App\Services\RefundService::class)->processFullRefund($order, $adminId, $reason);
                } catch (\Throwable $e) {
                    // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
                    TransactionGuard::rethrowIfAborted($e);

                    Log::error('Order cancel refund failed', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);

                    throw ShopException::make(
                        ShopException::REFUND_FAILED,
                        'ยกเลิกคำสั่งซื้อไม่สำเร็จ เนื่องจากคืนเงินไม่ได้ กรุณาติดต่อเจ้าหน้าที่',
                        409
                    );
                }

                $order->refresh();
                $order->status = 'refunded';
                $order->payment_status = 'refunded';
                $order->refunded_at = $order->refunded_at ?? now();
            } else {
                $order->status = 'cancelled';
            }

            // 5) ปิดรายการรอชำระที่ค้างอยู่ + ปล่อยยอดจองทศนิยม — กันเงินโอนที่เข้ามาทีหลังไปจับคู่
            //    🐛 (2026-10-13) เดิมปิดแค่ PaymentTransaction แต่ยอดจอง (UniquePaymentAmount) ยังค้าง reserved 24 ชม.
            //       → SMS ที่โอนตาม QR เดิมจับคู่ยอดนั้นได้ ตั้ง SMS matched + ยอด used แต่ข้ามการตัดบิล (บิลถูกยกเลิก)
            //       = เงินลูกค้าหายเงียบ ไม่มีออเดอร์ ไม่มีคืนเงิน และ SMS หลุดจากคิวแอดมิน
            //    ยอดที่ถูกปล่อย (cancelled) ยังห้ามแจกซ้ำ 24 ชม. (UniquePaymentAmount::generate) → SMS ตามหลังชี้กลับมาที่ออเดอร์นี้ได้
            //    ทำทั้งออเดอร์ที่ยังไม่จ่ายและที่คืนเงิน (บิลค้างของออเดอร์ที่คืนเงินแล้วก็ห้ามรับเงินเพิ่ม)
            app(\App\Services\Payment\PaymentService::class)->cancelOtherPendingOrderPayments(
                $order,
                null,
                'ออเดอร์ถูกยกเลิก: '.mb_substr($reason, 0, 200)
            );

            $order->cancellation_reason = $reason;
            $order->cancelled_at = now();
            // ผู้ซื้อกดยกเลิกเอง ไม่ต้องแจ้งตัวเองซ้ำ
            $order->suppressStatusNotification = $cancelledBy === 'buyer';
            $order->save();

            $order->items()
                ->whereNotIn('status', ['completed'])
                ->update(['status' => $wasPaid ? 'refunded' : 'cancelled']);

            OrderTrackingHistory::createEntry($order, $wasPaid ? 'refunded' : 'cancelled', $wasPaid ? 'ยกเลิกและคืนเงินแล้ว' : 'ยกเลิกคำสั่งซื้อแล้ว', [
                'description' => $reason,
                'created_by' => $actorId ?? $adminId,
                'created_by_type' => match ($cancelledBy) {
                    'admin' => 'admin',
                    'seller' => 'seller',
                    'buyer' => 'customer',
                    default => 'system',
                },
            ]);

            $this->setRawAttributes($order->getAttributes(), true);

            return ['cancelled' => true, 'refunded' => $wasPaid, 'already' => false];
        }, TransactionGuard::ATTEMPTS);

        if ($notifySellers && ! $result['already']) {
            try {
                app(ShopOrderNotifier::class)->buyerCancelled($this);
            } catch (\Throwable $e) {
                Log::warning('Order cancel: notify sellers failed', ['order_id' => $this->id, 'error' => $e->getMessage()]);
            }
        }

        if ($noRiderCancel !== null && ! $result['already']) {
            try {
                NoRiderOrderCancelled::dispatch($noRiderCancel['job_id'], $this->getMorphClass(), (int) $this->id, $noRiderCancel['minutes'], NoRiderOrderCancelled::BY_BUYER);
            } catch (\Throwable $e) {
                Log::warning('Order cancel: NoRiderOrderCancelled listener failed', ['order_id' => $this->id, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }

    /**
     * กติกาตัดเวลา (2026-10-13): ข้อความใต้ปุ่มยกเลิกของผู้ซื้อ (แอปอ่าน buyer_cancel_note)
     * — มีเฉพาะออเดอร์ส่งด้วยไรเดอร์ที่ยังหาไรเดอร์ไม่ได้เกิน rider.no_rider_buyer_cancel_minutes
     *
     * @param  bool|null  $canCancel  ผลของ canBeCancelled() ที่ผู้เรียกคำนวณไว้แล้ว (null = คำนวณเอง)
     */
    public function buyerCancelNote(?bool $canCancel = null): ?string
    {
        if ($this->exists && $this->isExpressDelivery() && ($canCancel ?? $this->canBeCancelled())) {
            return app(\App\Services\Shop\ExpressDeliveryService::class)->cancelNote($this);
        }
        if (! $this->exists || ! $this->isRiderDelivery() || ! ($canCancel ?? $this->canBeCancelled())) {
            return null;
        }

        $timeouts = app(MarketTimeouts::class);
        $job = RiderJob::forSource($this)->open()->latest('id')->first();

        return $timeouts->noRiderBuyerCancelDue($job)
            ? $timeouts->buyerCancelNote(MarketTimeouts::KIND_NO_RIDER, $this->isPaid())
            : null;
    }

    /**
     * hook เสริมของ RiderDispatchService::autoCancelNoRider — หาไรเดอร์ไม่ได้ครบเวลา
     * → ยกเลิกด้วยทางปกติ (คืนเงินเต็มจำนวน · เรียกรายได้ร้านคืน · คืนสต็อก/คูปอง · ปิดงานไรเดอร์) + แจ้งร้าน
     *   (ผู้ซื้อได้แจ้งเตือนคืนเงิน/ยกเลิกจาก Order::updated เอง)
     *
     * @return bool true = ยกเลิกสำเร็จในคำขอนี้ (ยกเลิกไปก่อนแล้ว/สถานะยกเลิกไม่ได้แล้ว = false)
     *
     * @throws ShopException REFUND_FAILED | HANDOVER_PENDING
     */
    public function riderCancelForNoRider(RiderJob $job, string $reason): bool
    {
        // 🔒 (2026-10-13) ล็อกงานก่อน แล้วตรวจซ้ำว่ายังไม่มีไรเดอร์รับ — กันชนกับไรเดอร์ที่เพิ่งกดรับในเสี้ยววินาทีเดียวกัน
        //    (เดิมตรวจ canBeCancelled นอกล็อก → ไรเดอร์รับงานแล้วแต่ออเดอร์ถูกยกเลิกทับ)
        //    ลำดับล็อก ออเดอร์ → งาน เหมือนตอนไรเดอร์กดรับงาน (accept ล็อกออเดอร์ก่อน) และ cancel() ที่ล็อกออเดอร์เอง
        $fresh = DB::transaction(function () use ($job, $reason) {
            static::whereKey($this->id)->lockForUpdate()->first();
            $lockedJob = RiderJob::whereKey($job->id)->lockForUpdate()->first();
            if (! $lockedJob || $lockedJob->status !== 'pending' || $lockedJob->rider_id !== null) {
                return null;
            }

            $fresh = $this->fresh();
            if (! $fresh || ! $fresh->canBeCancelled()) {
                return null;
            }

            $result = $fresh->cancel($reason, null, 'system');

            return ($result['already'] || ! $result['cancelled']) ? null : $fresh;
        });

        if (! $fresh) {
            return false;
        }

        $this->setRawAttributes($fresh->getAttributes(), true);

        try {
            app(ShopOrderNotifier::class)->notifySellers($fresh, 'cancelled_no_rider');
        } catch (\Throwable $e) {
            Log::warning('Order: notify sellers (no rider) failed', ['order_id' => $this->id, 'error' => $e->getMessage()]);
        }

        return true;
    }

    /**
     * Get total items count
     */
    public function getTotalItemsAttribute(): int
    {
        return $this->items->sum('quantity');
    }

    /**
     * ผู้ซื้อยกเลิกได้หรือไม่: ยังไม่จัดส่ง และไม่มีไรเดอร์รับของไปแล้ว
     *
     * ออเดอร์หลายร้าน: ร้านที่กดส่งแล้วเปลี่ยนเฉพาะ order_items ของตัวเองเป็น shipped
     * (orders.status ยังเป็น processing จนกว่าทุกร้านจะส่ง) → ต้องดูสถานะรายการสินค้าด้วย
     * ไม่งั้นผู้ซื้อยกเลิกได้เงินคืนเต็มทั้งที่ร้านส่งของไปแล้ว
     */
    public function canBeCancelled(): bool
    {
        if (! in_array($this->status, ['pending', 'paid', 'processing'], true)) {
            return false;
        }

        if ($this->shipped_at !== null) {
            return false;
        }

        $shippedStatuses = ['shipped', 'delivered', 'completed'];
        $anyItemShipped = $this->relationLoaded('items')
            ? $this->items->contains(fn ($item) => in_array($item->status, $shippedStatuses, true))
            : ($this->exists && $this->items()->whereIn('status', $shippedStatuses)->exists());

        if ($anyItemShipped) {
            return false;
        }

        if ($this->hasRiderPastPickup()) {
            return false;
        }

        // ไรเดอร์รอบ 2 รอบแก้ 2 (B4): เงินพักรอแอดมินตัดสินการส่งมอบ · (2026-12-27) หรือรอตรวจหลักฐานส่งไม่สำเร็จ
        return $this->riderHandoverHoldMessage() === null
            && app(\App\Services\Rider\FailureReviewService::class)->refundHoldMessage($this) === null;
    }

    /**
     * 🪙 M15: ออเดอร์ที่จ่ายด้วย Coins (ไม่มีเงินบาทเข้า) → ไม่ได้ PV และไม่เกิดคอม MLM ทุกชนิด
     *
     * engine MLM ทุกจุด (OrderDistributionService, MlmCommissionService, MlmCalculationService) เช็คจากที่นี่ที่เดียว
     */
    public function isPaidWithCoins(): bool
    {
        return PaymentMethod::normalize($this->payment_method) === PaymentMethod::COINS;
    }

    /**
     * 🧾 VAT ที่บวกเพิ่มจากราคาสินค้า (ออเดอร์ก่อน 2026-12-25 เท่านั้น — ราคาในออเดอร์ยังไม่รวม VAT)
     *
     * ออเดอร์ใหม่ (vat_included) ราคาและค่าส่งรวม VAT แล้ว → 0 ห้ามแสดงเป็นบรรทัดบวกเพิ่ม
     */
    public function addedVatAmount(): float
    {
        return $this->vat_included ? 0.0 : round(max(0.0, (float) $this->tax_amount), 2);
    }

    /**
     * 🧾 VAT ที่รวมอยู่ในยอดชำระแล้ว (ร้านจด VAT) — แสดงเป็นหมายเหตุ "รวม VAT แล้ว" ไม่ใช่ยอดบวกเพิ่ม · ร้านไม่จด VAT = 0
     */
    public function includedVatAmount(): float
    {
        return $this->vat_included ? round(max(0.0, (float) $this->tax_amount), 2) : 0.0;
    }

    /**
     * อัตรา VAT (%) ที่รวมอยู่ในราคาสินค้าและค่าส่งของออเดอร์นี้ (ไม่รวม = 0)
     */
    public function vatRateInPrices(): float
    {
        return $this->vat_included ? max(0.0, (float) $this->vat_percentage) : 0.0;
    }

    /**
     * ถอด VAT ออกจากยอดของออเดอร์นี้ (ออเดอร์ที่ราคาไม่รวม VAT = ยอดเดิม)
     *
     * @example ร้านจด VAT: withoutVat(42.80) → 40.00
     */
    public function withoutVat(float $amount): float
    {
        $rate = $this->vatRateInPrices();

        return $rate > 0
            ? round($amount - app(\App\Services\Pricing\PricingEngine::class)->vatInPrice($amount, $rate), 2)
            : round($amount, 2);
    }

    /**
     * ส่วนลดค่าส่งเป็นยอดก่อน VAT = รายได้ค่าส่งที่หายไปจริง (ออเดอร์ที่ราคาไม่รวม VAT = shipping_discount เดิม)
     */
    public function shippingDiscountWithoutVat(): float
    {
        $fee = (float) $this->shipping_fee;
        $discount = min(max(0.0, (float) $this->shipping_discount), max(0.0, $fee));

        return round($this->withoutVat($fee) - $this->withoutVat(round($fee - $discount, 2)), 2);
    }

    /**
     * ยอดขายที่ระบบ MLM ใช้เป็นฐาน (ค่าแนะนำตรงแบบ %, ยอดขายรอบ Pool Bonus, การย้อน Pool Bonus ตอนคืนเงิน)
     *
     * 🧭 กติกาช่องทางขาย (2026-12-19): = ยอดที่ผู้ซื้อจ่ายจริง ไม่รวม VAT ผู้ซื้อ (orders.tax_amount)
     *    - รวม GP ที่บวกบนราคาร้าน (ออนไลน์) เพราะเป็นราคาสินค้าที่ลูกค้าจ่าย · รับที่ร้าน = ราคาร้าน (ไม่มี GP)
     *    - ไม่รวม VAT: เป็นภาษีที่แพลตฟอร์มนำส่ง ไม่ใช่ยอดขาย (หลักเดียวกับฐานแคชแบ็คใน CheckoutController)
     *    - ออเดอร์ก่อน 2026-12-16 มี tax_amount = 0 → ได้ total_amount เท่าเดิมทุกสตางค์
     * ทุกจุดที่คิดเงิน MLM จากยอดออเดอร์ต้องใช้เมธอดนี้ (ตอนจ่ายและตอนย้อนต้องใช้ฐานเดียวกัน)
     *
     * @example total_amount 1,177 (สินค้า 1,100 + VAT 77) → 1,100.00
     */
    public function mlmSalesAmount(): float
    {
        return round(max(0.0, (float) $this->total_amount - max(0.0, (float) $this->tax_amount)), 2);
    }

    /**
     * นิพจน์ SQL ของ mlmSalesAmount() สำหรับรวมยอดหลายออเดอร์ในคิวรี (ต้องให้ผลเท่ากับเมธอดด้านบน)
     */
    public static function mlmSalesAmountSql(string $table = 'orders'): string
    {
        return "GREATEST({$table}.total_amount - GREATEST(COALESCE({$table}.tax_amount, 0), 0), 0)";
    }

    /**
     * Check if order can be refunded
     *
     * ไรเดอร์รอบ 2 รอบแก้ 2 (B4): เงินพักรอตัดสินการส่งมอบ → คืนเงินทางนี้ไม่ได้ (แอดมินตัดสินที่หน้างานไรเดอร์)
     */
    public function canBeRefunded(): bool
    {
        // 🛡️ F31: ข้อมูลเก่า cancelled + payment_status=paid (ยกเลิกโดยไม่คืนเงิน) ต้องคืนเงินทางปกติได้
        $cancelledButPaid = $this->status === 'cancelled' && $this->payment_status === 'paid';

        return (in_array($this->status, ['paid', 'processing', 'shipped']) || $cancelledButPaid)
            && $this->riderHandoverHoldMessage() === null;
    }

    /**
     * ไรเดอร์รอบ 2 รอบแก้ 2 (B4): งานไรเดอร์ของออเดอร์นี้ "เงินพักรอตัดสินการส่งมอบ" อยู่ไหม → ข้อความไทย (null = ไม่พัก)
     *
     * ระหว่างพัก (วางของแล้วรอปลดเงิน / ผู้ซื้อร้องเรียน / ผู้ซื้อยืนยันรับของแล้ว) ห้ามยกเลิก/คืนเงิน/เรียกไรเดอร์ใหม่ทางปกติ
     * — เงินและสต็อกตัดสินที่ HandoverService::adminRelease / adminRefund เท่านั้น
     *
     * @param  bool  $lock  ล็อกแถวงานไรเดอร์ (เรียกใน transaction ที่ล็อกออเดอร์แล้วเท่านั้น)
     */
    public function riderHandoverHoldMessage(bool $lock = false): ?string
    {
        if (! $this->exists) {
            return null;
        }

        return app(\App\Services\Rider\HandoverService::class)->cancelHoldMessage($this, $lock);
    }

    /**
     * ตรวจสอบว่าสามารถชำระเงินใหม่ได้หรือไม่
     * ใช้สำหรับคำสั่งซื้อที่ยังไม่ได้ชำระเงิน (pending)
     */
    public function canRetryPayment(): bool
    {
        // เงินสดที่ร้าน: จ่ายกับร้านตอนรับของ ไม่มีบิลให้จ่ายออนไลน์
        return $this->status === 'pending' && $this->payment_status === 'pending' && ! $this->isCashAtShop();
    }

    // =====================================================
    // สต็อก (ตัด/คืน ครั้งเดียว)
    // =====================================================

    /**
     * ของในออเดอร์ที่ยังไม่จ่ายหมดไปแล้วหรือไม่ → ข้อความไทยบอกผู้ซื้อ (null = ยังจ่ายได้)
     *
     * 📦 (2026-12-22) ตัดสต็อกตอนเงินเข้า ไม่ใช่ตอนสร้าง QR → ออเดอร์ค้างจ่ายอาจถูกคนอื่นซื้อของตัดหน้า
     *    เรียกก่อนออกบิล/QR/หน้าจ่ายใหม่ทุกครั้ง เพื่อไม่ให้ผู้ซื้อจ่ายเงินซื้อของที่ไม่มีแล้ว
     */
    public function paymentStockProblem(): ?string
    {
        if ($this->stock_deducted_at !== null) {
            return null;
        }

        $quantities = OrderItem::where('order_id', $this->id)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->selectRaw('product_id, SUM(quantity) as qty')
            ->groupBy('product_id')
            ->pluck('qty', 'product_id');

        $short = Product::whereIn('id', $quantities->keys()->all())
            ->where('track_inventory', true)
            ->orderBy('id')
            ->get(['id', 'name', 'stock_quantity'])
            ->first(fn (Product $product) => (int) $product->stock_quantity < (int) $quantities[$product->id]);

        if (! $short) {
            return null;
        }

        $left = max(0, (int) $short->stock_quantity);

        return $left === 0
            ? "สินค้า '{$short->name}' หมดแล้ว ชำระเงินคำสั่งซื้อนี้ไม่ได้ กรุณายกเลิกแล้วสั่งใหม่"
            : "สินค้า '{$short->name}' เหลือ {$left} ชิ้น ไม่พอกับที่สั่งไว้ กรุณายกเลิกคำสั่งซื้อนี้แล้วสั่งใหม่";
    }

    /**
     * ตัดสต็อกของสินค้าในออเดอร์ (ครั้งเดียวต่อออเดอร์ — บันทึก stock_deducted_at)
     *
     * @param  bool  $strict  true = สต็อกไม่พอให้โยน ShopException (ใช้ตอน checkout ก่อนรับเงิน)
     *                        false = ห้ามล้ม (ใช้หลังรับเงินแล้ว) → ตัดเหลือ 0 แล้ว log ว่าขายเกิน
     * @return bool true = ตัดครั้งนี้ / false = เคยตัดไปแล้วหรือไม่พบออเดอร์
     *
     * @throws ShopException OUT_OF_STOCK (เฉพาะ strict)
     */
    public function deductStockOnce(bool $strict = true): bool
    {
        return DB::transaction(function () use ($strict) {
            $fresh = static::whereKey($this->getKey())->lockForUpdate()->first();
            if (! $fresh) {
                return false;
            }

            if ($fresh->stock_deducted_at !== null) {
                $this->syncStockDeductedAt($fresh->stock_deducted_at, $fresh->stockDeductionsMap());

                return false;
            }

            $quantities = OrderItem::where('order_id', $fresh->id)
                ->whereNotIn('status', ['cancelled', 'refunded'])
                ->get(['product_id', 'quantity', 'product_name'])
                ->groupBy('product_id')
                ->map(fn ($rows) => ['qty' => (int) $rows->sum('quantity'), 'name' => (string) $rows->first()->product_name]);

            $products = Product::withTrashed()
                ->whereIn('id', $quantities->keys()->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // 🧮 (2026-11-28) จดจำนวนที่ตัดจริงต่อสินค้า → คืนสต็อกตามนี้ (ไม่ใช่ตามจำนวนที่สั่ง)
            //    stock = ลบออกจาก stock_quantity จริง · sales = บวกเข้า sales_count
            $deductions = [];
            $shortages = []; // 📦 รับเงินแล้วแต่ของไม่พอ → แจ้งร้าน + แอดมินหลัง commit

            foreach ($quantities as $productId => $row) {
                $qty = max(0, (int) $row['qty']);
                $product = $products->get($productId);
                if (! $product || $qty === 0) {
                    continue;
                }

                if (! $product->track_inventory) {
                    Product::whereKey($productId)->update(['sales_count' => DB::raw('sales_count + '.$qty)]);
                    $deductions[(string) $productId] = ['stock' => 0, 'sales' => $qty];

                    continue;
                }

                // แถวสินค้าล็อกอยู่ → ค่าที่อ่านได้คือค่าจริง ณ ตอนตัด
                $stockBefore = (int) $product->stock_quantity;
                $deductions[(string) $productId] = ['stock' => $qty, 'sales' => $qty];

                $affected = Product::whereKey($productId)
                    ->where('stock_quantity', '>=', $qty)
                    ->update([
                        'stock_quantity' => DB::raw('stock_quantity - '.$qty),
                        'sales_count' => DB::raw('sales_count + '.$qty),
                    ]);

                if ($affected === 0) {
                    if ($strict) {
                        throw ShopException::make(
                            ShopException::OUT_OF_STOCK,
                            "สินค้า '{$row['name']}' มีไม่พอ (เหลือ ".max(0, (int) $product->stock_quantity).' ชิ้น)',
                            409,
                            ['product_id' => (int) $productId, 'available' => max(0, (int) $product->stock_quantity)]
                        );
                    }

                    // รับเงินแล้ว ห้ามล้ม → ตัดเหลือ 0 และแจ้งใน log ให้ร้าน/แอดมินตามต่อ
                    Product::whereKey($productId)->update([
                        'stock_quantity' => DB::raw('GREATEST(stock_quantity - '.$qty.', 0)'),
                        'sales_count' => DB::raw('sales_count + '.$qty),
                    ]);
                    // ตัดได้จริงเท่าที่มี (เหลือ 0) — คืนทีหลังต้องคืนเท่านี้ ไม่ใช่เท่าที่สั่ง
                    $deductions[(string) $productId]['stock'] = max(0, min($qty, $stockBefore));
                    $shortages[] = [
                        'product_id' => (int) $productId,
                        'name' => $row['name'],
                        'ordered' => $qty,
                        'short' => $qty - $deductions[(string) $productId]['stock'],
                    ];
                    Log::warning('Order stock oversold after payment', [
                        'order_id' => $fresh->id,
                        'product_id' => $productId,
                        'ordered_qty' => $qty,
                        'stock_before' => $stockBefore,
                    ]);
                }

                Product::whereKey($productId)
                    ->where('stock_quantity', '<=', 0)
                    ->where('stock_status', 'in_stock')
                    ->update(['stock_status' => 'out_of_stock']);
            }

            $now = now();
            // update ระดับ query: ไม่ยิง model event (ไม่ต้องแจ้งเตือนใคร)
            static::whereKey($fresh->id)->update([
                'stock_deducted_at' => $now,
                'stock_deductions' => json_encode((object) $deductions),
            ]);
            $this->syncStockDeductedAt($now, $deductions);
            // ตัวเลือกสินค้า (สี/ขนาด): อัปเดตสต็อกรวมที่สินค้าหลัก (ค่าแสดงผล)
            app(\App\Services\Seller\ProductVariantService::class)->refreshParentsOf(array_keys($deductions));

            if ($shortages !== []) {
                \App\Services\NotificationService::sendAfterCommit(fn () => app(\App\Services\NotificationService::class)->notifyOrderStockShort($fresh, $shortages));
            }

            return true;
        });
    }

    /**
     * คืนเงินบางรายการ: ตัดจำนวนที่คืนเงินแล้วออกจากบันทึกการตัดสต็อก (ยกเลิกออเดอร์ภายหลังจะไม่คืนสต็อกชิ้นนั้นซ้ำ)
     * และบวกกลับเข้าสินค้าเฉพาะเมื่อผู้กดเลือกคืนสต็อก — คืนได้ไม่เกินที่ออเดอร์นี้ตัดไปจริง
     *
     * @param  array<int, int>  $quantities  [product_id => จำนวนที่คืนเงิน]
     */
    public function settleRefundedStock(array $quantities, bool $restock): void
    {
        DB::transaction(function () use ($quantities, $restock) {
            $fresh = static::whereKey($this->getKey())->lockForUpdate()->first();
            if (! $fresh || $fresh->stock_deducted_at === null || $quantities === []) {
                return;
            }

            $plan = $fresh->stockDeductionsMap();
            $products = Product::withTrashed()->whereIn('id', $plan === null
                ? OrderItem::where('order_id', $fresh->id)->pluck('product_id')->filter()->unique()->all()
                : array_keys($quantities))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($plan === null) {
                // ออเดอร์เก่าก่อนมีบันทึก → สร้างจากจำนวนที่สั่ง (เงื่อนไขเดียวกับ restoreStockOnce)
                $plan = OrderItem::where('order_id', $fresh->id)->whereNotIn('status', ['cancelled', 'refunded'])
                    ->get(['product_id', 'quantity'])->groupBy('product_id')
                    ->map(fn ($rows, $id) => [
                        'stock' => $products->get((int) $id)?->track_inventory ? (int) $rows->sum('quantity') : 0,
                        'sales' => (int) $rows->sum('quantity'),
                    ])->all();
            }

            $touched = [];
            foreach ($quantities as $productId => $qty) {
                $row = $plan[$productId] ?? null;
                if ($row === null || $qty <= 0) {
                    continue;
                }

                $stock = min((int) $qty, (int) $row['stock']);
                $sales = min((int) $qty, (int) $row['sales']);
                $plan[$productId] = ['stock' => (int) $row['stock'] - $stock, 'sales' => (int) $row['sales'] - $sales];

                if (! $restock || ! $products->has((int) $productId)) {
                    continue;
                }

                Product::whereKey($productId)->update(array_filter([
                    'sales_count' => $sales > 0 ? DB::raw('GREATEST(sales_count - '.$sales.', 0)') : null,
                    'stock_quantity' => $stock > 0 ? DB::raw('stock_quantity + '.$stock) : null,
                ]) ?: ['updated_at' => now()]);
                if ($stock > 0) {
                    Product::whereKey($productId)->where('stock_quantity', '>', 0)->where('stock_status', 'out_of_stock')
                        ->update(['stock_status' => 'in_stock']);
                }
                $touched[] = $productId;
            }

            static::whereKey($fresh->id)->update(['stock_deductions' => json_encode((object) $plan)]);
            $this->syncStockDeductedAt($fresh->stock_deducted_at, $plan);
            if ($touched !== []) {
                app(\App\Services\Seller\ProductVariantService::class)->refreshParentsOf($touched);
            }
        });
    }

    /**
     * คืนสต็อก (เฉพาะออเดอร์ที่ตัดสต็อกไปแล้ว — ครั้งเดียว)
     *
     * @return bool true = คืนครั้งนี้
     */
    public function restoreStockOnce(): bool
    {
        return DB::transaction(function () {
            $fresh = static::whereKey($this->getKey())->lockForUpdate()->first();
            if (! $fresh || $fresh->stock_deducted_at === null) {
                return false;
            }

            // 🧮 (2026-11-28) คืนเท่าที่ตัดไปจริง (stock_deductions) — เดิมคืนตามจำนวนที่สั่งทุกรายการ
            //    → ขายเกินแล้วตัดเหลือ 0 / รายการที่ยกเลิกก่อนตัด / ร้านเปลี่ยนการนับสต็อกระหว่างทาง = สต็อกบวมเกินของจริง
            $recorded = $fresh->stockDeductionsMap();
            if ($recorded !== null) {
                $plan = $recorded;
            } else {
                // ออเดอร์ที่ตัดก่อนมีคอลัมน์นี้: ใช้เงื่อนไขเดียวกับตอนตัด (ข้ามรายการที่ยกเลิก/คืนเงิน)
                // และคืนสต็อกเฉพาะสินค้าที่นับสต็อก — ไม่รู้ยอดขายเกินย้อนหลัง จึงคืนตามจำนวนสั่ง
                $plan = OrderItem::where('order_id', $fresh->id)
                    ->whereNotIn('status', ['cancelled', 'refunded'])
                    ->get(['product_id', 'quantity'])
                    ->groupBy('product_id')
                    ->map(fn ($rows) => ['stock' => null, 'sales' => (int) $rows->sum('quantity')])
                    ->all();
            }

            $products = Product::withTrashed()
                ->whereIn('id', array_keys($plan))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($plan as $productId => $row) {
                $product = $products->get((int) $productId);
                if (! $product) {
                    continue;
                }

                $sales = max(0, (int) ($row['sales'] ?? 0));
                // null = ออเดอร์เก่า → คืนตามจำนวนสั่งเฉพาะสินค้าที่นับสต็อก
                $stock = $row['stock'] === null
                    ? ($product->track_inventory ? $sales : 0)
                    : max(0, (int) $row['stock']);

                if ($sales === 0 && $stock === 0) {
                    continue;
                }

                $update = [];
                if ($sales > 0) {
                    $update['sales_count'] = DB::raw('GREATEST(sales_count - '.$sales.', 0)');
                }
                if ($stock > 0) {
                    $update['stock_quantity'] = DB::raw('stock_quantity + '.$stock);
                }

                Product::whereKey($product->id)->update($update);

                if ($stock > 0) {
                    Product::whereKey($product->id)
                        ->where('stock_quantity', '>', 0)
                        ->where('stock_status', 'out_of_stock')
                        ->update(['stock_status' => 'in_stock']);
                }
            }

            static::whereKey($fresh->id)->update(['stock_deducted_at' => null, 'stock_deductions' => null]);
            $this->syncStockDeductedAt(null, null);
            // ตัวเลือกสินค้า (สี/ขนาด): อัปเดตสต็อกรวมที่สินค้าหลัก (ค่าแสดงผล)
            app(\App\Services\Seller\ProductVariantService::class)->refreshParentsOf(array_keys($plan));

            return true;
        });
    }

    /**
     * จำนวนที่ตัดสต็อกไปจริงต่อสินค้า (จาก stock_deductions)
     *
     * @return array<int|string, array{stock: int, sales: int}>|null null = ไม่มีบันทึก (ออเดอร์ก่อนมีคอลัมน์ / ยังไม่ตัด)
     */
    public function stockDeductionsMap(): ?array
    {
        $raw = $this->getAttributes()['stock_deductions'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (! is_array($decoded)) {
            return null;
        }

        $map = [];
        foreach ($decoded as $productId => $row) {
            if (! is_array($row)) {
                continue;
            }
            $map[$productId] = [
                'stock' => max(0, (int) ($row['stock'] ?? 0)),
                'sales' => max(0, (int) ($row['sales'] ?? 0)),
            ];
        }

        return $map;
    }

    /**
     * ซิงค์ค่า stock_deducted_at / stock_deductions ของ instance นี้โดยไม่ทำให้ model คิดว่ามีการแก้ (dirty)
     *
     * @param  array<int|string, array{stock: int, sales: int}>|null  $deductions
     */
    private function syncStockDeductedAt($value, ?array $deductions = null): void
    {
        $this->stock_deducted_at = $value;
        $this->syncOriginalAttribute('stock_deducted_at');

        $this->attributes['stock_deductions'] = $deductions === null ? null : json_encode((object) $deductions);
        $this->syncOriginalAttribute('stock_deductions');
    }

    // =====================================================
    // RiderDeliverable — ส่งด้วยไรเดอร์ของแพลตฟอร์ม
    // =====================================================

    /**
     * ร้านของออเดอร์: store_id → ร้านของผู้ขาย (ออเดอร์ที่มีผู้ขายคนเดียว)
     */
    public function resolveStore(): ?VendorStore
    {
        if ($this->store_id) {
            $store = $this->relationLoaded('store') ? $this->getRelation('store') : $this->store;
            if ($store instanceof VendorStore) {
                return $store;
            }
        }

        $sellerIds = $this->sellerIds();
        if (count($sellerIds) !== 1) {
            return null;
        }

        return VendorStore::currentFor((int) $sellerIds[0]);
    }

    /**
     * จุดรับของ = จุดรับของที่ร้านตั้งไว้ (vendor_stores.pickup_*)
     */
    public function riderPickupPoint(): array
    {
        $store = $this->resolveStore();
        $notes = 'รับสินค้าออเดอร์ร้านค้า #'.$this->order_number;

        if (! $store) {
            return [
                'name' => 'ร้านค้า',
                'address' => '',
                'latitude' => 0.0,
                'longitude' => 0.0,
                'phone' => null,
                'notes' => $notes,
            ];
        }

        return $store->riderPickupPoint($notes);
    }

    /**
     * จุดส่งของ = ที่อยู่จัดส่ง ณ เวลาสั่ง (snapshot) — พิกัดจาก snapshot ก่อน แล้วค่อยที่อยู่ปัจจุบัน
     */
    public function riderDropoffPoint(): array
    {
        $snap = is_array($this->shipping_address_snapshot) ? $this->shipping_address_snapshot : [];
        $address = $this->shipping_address_id ? $this->shippingAddress : null;

        $lat = $snap['latitude'] ?? $address?->latitude;
        $lng = $snap['longitude'] ?? $address?->longitude;

        $fullAddress = $snap['full_address'] ?? trim(implode(' ', array_filter([
            $snap['address_line_1'] ?? ($snap['address'] ?? null),
            $snap['address_line_2'] ?? null,
            $snap['sub_district'] ?? ($snap['subdistrict'] ?? null),
            $snap['district'] ?? null,
            $snap['province'] ?? null,
            $snap['postal_code'] ?? null,
        ])));

        $area = trim(implode(' ', array_filter([
            $snap['district'] ?? null,
            $snap['province'] ?? null,
        ])));

        $notes = trim(implode(' · ', array_filter([
            $snap['notes'] ?? null,
            $this->customer_notes,
        ])));

        return [
            'name' => (string) ($snap['recipient_name'] ?? ($snap['name'] ?? ($this->user?->name ?? 'ลูกค้า'))),
            'address' => (string) $fullAddress,
            'latitude' => (float) ($lat ?? 0),
            'longitude' => (float) ($lng ?? 0),
            'phone' => $snap['phone_number'] ?? ($snap['phone'] ?? null),
            'notes' => $notes !== '' ? $notes : null,
            'area' => $area !== '' ? $area : null,
        ];
    }

    /**
     * เงินสดที่ไรเดอร์ต้องเก็บ: เฉพาะ COD ที่ยังไม่จ่าย (สินค้า + ค่าส่ง − ส่วนลด)
     */
    public function riderCodAmount(): float
    {
        if ($this->isCod() && $this->payment_status !== 'paid') {
            return round((float) $this->total_amount, 2);
        }

        return 0.0;
    }

    /**
     * ค่าส่งที่ลูกค้าจ่ายจริง → ใช้เป็นค่างานไรเดอร์ (RiderDispatchService::applyChargedFee)
     */
    public function riderDeliveryFeeCharged(): ?float
    {
        if (! $this->isRiderDelivery()) {
            return null;
        }

        // ไรเดอร์รอบ 2: ร้านออกค่าส่งให้ (ส่งฟรี) → ค่างานไรเดอร์ = ที่ผู้ซื้อจ่าย + ที่ร้านออก (ไรเดอร์ได้ค่าส่งเต็ม ไม่ใช่ 0)
        // ร้านจด VAT: ค่าส่งที่ลูกค้าเห็นรวม VAT แล้ว → ค่างานไรเดอร์คิดจากยอดก่อน VAT (VAT แพลตฟอร์มนำส่ง)
        $fee = round($this->withoutVat((float) $this->shipping_fee) + max(0.0, (float) $this->delivery_subsidy_amount), 2);

        return $fee > 0 ? $fee : null;
    }

    /**
     * ผู้ซื้อของออเดอร์
     */
    public function riderCustomerUserId(): ?int
    {
        return $this->user_id ? (int) $this->user_id : null;
    }

    /**
     * สรุปสินค้าสั้นๆ ให้ไรเดอร์ เช่น "เสื้อยืด x2, หมวก x1"
     */
    public function riderItemsSummary(): string
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get(['product_name', 'quantity', 'status']);

        $parts = $items
            ->reject(fn ($item) => in_array($item->status, ['cancelled', 'refunded'], true))
            ->map(fn ($item) => trim((string) $item->product_name).' x'.(int) $item->quantity)
            ->filter()
            ->values()
            ->all();

        $summary = implode(', ', $parts);

        return $summary !== '' ? mb_substr($summary, 0, 500) : 'สินค้าจากร้านค้า';
    }

    /**
     * ผู้ซื้อ + ผู้ขายทุกคน (กันไรเดอร์รับงานของตัวเอง)
     */
    public function riderPartyUserIds(): array
    {
        return array_values(array_unique(array_filter(array_merge(
            [(int) $this->user_id],
            $this->sellerIds()
        ))));
    }

    /**
     * งานไรเดอร์เปลี่ยนสถานะ → อัปเดตสถานะออเดอร์ให้ตรง (อยู่ใน transaction ของ RiderJobService)
     *
     * - accepted → ออเดอร์ processing (ถ้ายังไม่ถึง)
     * - picked_up / delivering → shipped
     * - delivered / completed → delivered
     *   ⚠️ COD ยังไม่ตั้ง paid ที่นี่ — ส่งถึง ≠ แพลตฟอร์มได้เงิน (ไรเดอร์ถือเงินสดอยู่)
     *      จะตั้ง paid ใน onRiderCodSettled() หลัง RiderEarningService หักวอลเลตไรเดอร์สำเร็จ
     *      (กันร้านได้เงิน/ผู้ซื้อได้ cashback จากเงินที่ไรเดอร์ยังไม่นำส่ง)
     * - failed → กลับเป็น processing ให้ร้านเรียกไรเดอร์ใหม่หรือยกเลิก
     *
     * idempotent: เรียกซ้ำด้วยสถานะเดิมไม่เปลี่ยนอะไร · ไม่แจ้งผู้ซื้อซ้ำ (ระบบไรเดอร์แจ้งเองแล้ว)
     */
    public function onRiderJobStatusChanged(RiderJob $job, string $fromStatus): void
    {
        /** @var Order|null $order */
        $order = static::whereKey($this->getKey())->lockForUpdate()->first();

        if (! $order) {
            return;
        }

        if (in_array($order->status, self::TERMINAL_STATUSES, true)) {
            $this->setRawAttributes($order->getAttributes(), true);

            return;
        }

        $order->suppressStatusNotification = true;
        $now = now();
        $history = null;
        $revertShippedItems = false;

        switch ($job->status) {
            case 'accepted':
                if (in_array($order->status, ['pending', 'paid'], true)) {
                    $order->status = 'processing';
                }
                $history = ['rider_assigned', 'ไรเดอร์รับงานแล้ว', 'กำลังเดินทางไปรับสินค้าที่ร้าน'];
                break;

            case 'picked_up':
            case 'delivering':
                if (! in_array($order->status, ['shipped', 'delivered'], true)) {
                    $order->status = 'shipped';
                    $order->shipped_at = $order->shipped_at ?? $now;
                    $order->shipping_provider = $order->shipping_provider ?: 'ไรเดอร์ Thaiprompt';
                    $history = ['shipped', 'ไรเดอร์รับสินค้าแล้ว', 'กำลังนำส่งถึงผู้รับ'];
                }
                break;

            case RiderJob::STATUS_AWAITING_RELEASE:
                // ไรเดอร์รอบ 2: ไรเดอร์วางของไว้ที่จุดส่งแล้ว (รูปครบ 2 รอบ) รอปลดเงิน/ผู้ซื้อร้องเรียน
                // ออเดอร์ยังเป็น "จัดส่งแล้ว" (ลิงก์ติดตามยังใช้ได้) — เป็น delivered เมื่องานปิดจริงเท่านั้น
                if (! in_array($order->status, ['shipped', 'delivered'], true)) {
                    $order->status = 'shipped';
                    $order->shipped_at = $order->shipped_at ?? $now;
                    $order->shipping_provider = $order->shipping_provider ?: 'ไรเดอร์ Thaiprompt';
                }
                $history = ['rider_left_item', 'ไรเดอร์วางสินค้าไว้ที่จุดส่งแล้ว', 'ถ้าไม่ได้รับสินค้า กรุณาแจ้งร้องเรียนก่อนระบบปลดเงินอัตโนมัติ'];
                break;

            case 'delivered':
            case 'completed':
                if ($order->status !== 'delivered') {
                    $order->status = 'delivered';
                    $order->delivered_at = $order->delivered_at ?? $now;
                    $order->shipped_at = $order->shipped_at ?? $now;
                    $history = ['delivered', 'ไรเดอร์ส่งสินค้าถึงแล้ว', null];
                }
                // COD: รอ RiderEarningService::settle หักเงินไรเดอร์ก่อน → onRiderCodSettled() ตั้ง paid
                break;

            case 'failed':
                if ($order->status === 'shipped') {
                    $order->status = 'processing';
                    // ของไม่ถึงผู้ซื้อ → ล้างเวลาจัดส่ง + คืนสถานะรายการสินค้า ให้ตรงกับออเดอร์ที่กลับมา processing
                    // เดิม shipped_at / รายการ shipped ค้างไว้ → ร้านและผู้ซื้อยกเลิกไม่ได้ (canBeCancelled)
                    // และถ้าเรียกไรเดอร์ใหม่แล้วไม่มีใครรับ ระบบยกเลิก+คืนเงินอัตโนมัติไม่ได้ (riderCancelForNoRider)
                    // → เงินผู้ซื้อค้างจนกว่าแอดมินจะเข้ามาแก้ ทั้งที่ตั้งใจให้ "ร้านเรียกไรเดอร์ใหม่หรือยกเลิก"
                    // ออเดอร์เก่าแบบหลายร้าน: ร้านอื่นอาจส่งพัสดุของตัวเองไปแล้ว → ไม่แตะ คงพฤติกรรมเดิม
                    if (! $order->isMultiSeller()) {
                        $order->shipped_at = null;
                        $revertShippedItems = true;
                    }
                }
                $reason = RiderJob::FAILURE_REASONS[$job->failure_reason ?? ''] ?? ($job->failure_reason ?: null);
                $history = ['delivery_failed', 'ไรเดอร์ส่งสินค้าไม่สำเร็จ', $reason];
                break;

            case 'cancelled':
                $history = ['rider_cancelled', 'งานไรเดอร์ถูกยกเลิก', null];
                break;

            default:
                break;
        }

        if ($order->isDirty()) {
            $order->save();
        }

        // สถานะสินค้าในออเดอร์ให้ตรงกับออเดอร์
        if (in_array($order->status, ['shipped', 'delivered'], true)) {
            $order->items()
                ->whereNotIn('status', ['cancelled', 'refunded', 'completed', $order->status])
                ->when($order->status === 'shipped', fn ($q) => $q->where('status', '!=', 'delivered'))
                ->update(['status' => $order->status]);
        } elseif ($order->status === 'processing') {
            $order->items()
                ->whereIn('status', $revertShippedItems ? ['pending', 'shipped'] : ['pending'])
                ->update(['status' => 'processing']);
        }

        if ($history !== null) {
            OrderTrackingHistory::createEntry($order, $history[0], $history[1], [
                'description' => $history[2],
                'created_by_type' => 'system',
                'meta_data' => ['rider_job_id' => $job->id, 'rider_job_status' => $job->status, 'from' => $fromStatus],
            ]);
        }

        $this->setRawAttributes($order->getAttributes(), true);
    }

    /**
     * hook เสริมของ RiderDispatchService: ออเดอร์นี้ยังเรียกไรเดอร์ได้หรือไม่ (ตรวจซ้ำหลังล็อกแถวออเดอร์)
     *
     * ต้องส่งด้วยไรเดอร์ + ยังไม่จบ/ยังไม่ส่งถึง + จ่ายแล้ว หรือเป็น COD ที่ยังรอเก็บเงิน
     * → กันแอดมิน/ร้านสร้างงานให้ออเดอร์ที่ยกเลิกหรือคืนเงินไปแล้ว (ไรเดอร์ไปส่งของ + เก็บเงินสดของออเดอร์ที่ยกเลิก)
     */
    public function riderCanDispatch(): bool
    {
        if (! $this->isRiderDelivery()) {
            return false;
        }

        if (in_array($this->status, array_merge(self::TERMINAL_STATUSES, ['delivered']), true)) {
            return false;
        }

        if (! $this->isReadyForFulfilment()) {
            return false;
        }

        // ไรเดอร์รอบ 2 รอบแก้ 2 (B3/B4): งานเดิมเงินพักรอตัดสิน (เช่น ผู้ซื้อยืนยันรับของ/ร้องเรียนแล้ว) → ห้ามสร้างงานใหม่
        // (งานใหม่ทำให้เรื่องเดิมกลายเป็นงานเก่าที่แอดมินตัดสินไม่ได้ และส่งของซ้ำ)
        return $this->riderHandoverHoldMessage() === null;
    }

    /**
     * hook เสริมของ RiderEarningService: หักเงิน COD จากวอลเลตไรเดอร์เข้าระบบสำเร็จแล้ว (rider_jobs.cod_settled_at)
     *
     * อยู่ใน transaction เดียวกับการเคลียร์เงินไรเดอร์ → ตั้งออเดอร์เป็นจ่ายแล้ว
     * แล้ว OrderObserver จึงแบ่งเงินร้าน (escrow) + จ่าย cashback จากเงินที่เข้าระบบจริงเท่านั้น
     * idempotent: จ่ายแล้วไม่ทำซ้ำ
     */
    public function onRiderCodSettled(RiderJob $job): void
    {
        /** @var Order|null $order */
        $order = static::whereKey($this->getKey())->lockForUpdate()->first();

        if (! $order || ! $order->isCod() || $order->payment_status === 'paid') {
            if ($order) {
                $this->setRawAttributes($order->getAttributes(), true);
            }

            return;
        }

        // ออเดอร์ถูกยกเลิก/คืนเงินไปก่อนไรเดอร์นำส่งเงิน → ไม่เปิดเป็นจ่ายแล้ว ให้แอดมินคืนเงินสดผู้ซื้อเอง
        if (in_array($order->status, ['cancelled', 'refunded'], true)) {
            Log::error('Order: COD settled for a cancelled order — admin must refund the buyer manually', [
                'order_id' => $order->id,
                'rider_job_id' => $job->id,
                'cod_amount' => (float) $job->cod_amount,
            ]);
            $this->setRawAttributes($order->getAttributes(), true);

            return;
        }

        $order->suppressStatusNotification = true;
        $order->forceFill([
            'payment_status' => 'paid',
            'paid_at' => $order->paid_at ?? now(),
            'payment_reference' => $order->payment_reference ?: 'RIDER-COD-'.$job->id,
        ])->save();

        OrderTrackingHistory::createEntry($order, 'paid', 'ได้รับเงินเก็บปลายทางแล้ว', [
            'description' => 'ไรเดอร์นำส่งเงินเก็บปลายทางเข้าระบบเรียบร้อย',
            'created_by_type' => 'system',
            'meta_data' => ['rider_job_id' => $job->id, 'cod_amount' => round((float) $job->cod_amount, 2)],
        ]);

        $this->setRawAttributes($order->getAttributes(), true);
    }
}
