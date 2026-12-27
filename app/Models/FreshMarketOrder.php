<?php

namespace App\Models;

use App\Contracts\RiderDeliverable;
use App\Services\Marketplace\MarketTimeouts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * FreshMarketOrder - คำสั่งซื้อในตลาดไทยพร้อม
 *
 * วงจรชีวิต (order_status):
 *   pending → accepted → preparing → ready → (ไรเดอร์: delivering) → delivered → completed
 *   ออกนอกเส้นทางได้: cancelled, delivery_failed
 *
 * ตารางการเปลี่ยนสถานะอยู่ที่ ACTIONS ที่เดียว — เว็บ, API, LINE, แอดมิน, ตัวกวาดอัตโนมัติ ใช้ชุดเดียวกัน
 * การเปลี่ยนสถานะจริง + เงินทุกบาท ต้องผ่าน FreshMarketService เท่านั้น (lock + idempotent)
 *
 * @property int $id
 * @property string $order_number
 * @property int $buyer_id
 * @property int $seller_id
 * @property int|null $listing_id
 * @property int $quantity
 * @property float $unit_price
 * @property float $total_amount
 * @property float $platform_fee
 * @property float|null $gp_rate
 * @property float $seller_earning
 * @property float $refunded_amount
 * @property string $delivery_type pickup|rider
 * @property float $delivery_fee
 * @property float|null $delivery_distance_km
 * @property string $payment_method wallet|cod (ข้อมูลเก่าอาจเป็น escrow/transfer)
 * @property string $payment_status pending|paid|refunded
 * @property \Carbon\Carbon|null $paid_at
 * @property string $order_status
 * @property string|null $escrow_status held|released|refunded
 * @property float|null $buyer_latitude
 * @property float|null $buyer_longitude
 * @property string|null $delivery_address
 * @property string|null $delivery_notes
 * @property int|null $rider_job_id
 * @property int|null $rider_id
 * @property \Carbon\Carbon|null $accepted_at
 * @property int|null $prep_minutes เวลาทำที่ร้านบอกตอนกดรับ (นาที)
 * @property \Carbon\Carbon|null $prep_due_at เวลาที่ของน่าจะเสร็จ
 * @property \Carbon\Carbon|null $rider_call_at เวลาที่ระบบจะเรียกไรเดอร์ให้ล่วงหน้า
 * @property \Carbon\Carbon|null $delivered_at
 * @property \Carbon\Carbon|null $completed_at
 * @property \Carbon\Carbon|null $cancelled_at
 * @property \Carbon\Carbon|null $buyer_confirmed_at
 * @property int|null $buyer_rating
 * @property string|null $buyer_review
 * @property float $cashback_amount
 * @property bool $cashback_processed
 * @property bool $mlm_commission_processed
 * @property string|null $cancel_reason
 * @property string|null $cancelled_by buyer|seller|admin|system
 * @property array|null $status_history
 */
class FreshMarketOrder extends Model implements RiderDeliverable
{
    use SoftDeletes;

    protected $table = 'fresh_market_orders';

    /** ตัวอ่านค่าตั้งตัดเวลาที่จำไว้ (ไม่ใช่คอลัมน์) */
    protected ?MarketTimeouts $timeoutPolicy = null;

    // ===== สถานะออเดอร์ =====
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_PREPARING = 'preparing';

    public const STATUS_READY = 'ready';

    public const STATUS_DELIVERING = 'delivering';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_DELIVERY_FAILED = 'delivery_failed';

    /** สถานะทั้งหมด (ใช้กรองรายการ) */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACCEPTED,
        self::STATUS_PREPARING,
        self::STATUS_READY,
        self::STATUS_DELIVERING,
        self::STATUS_DELIVERED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_DELIVERY_FAILED,
    ];

    /** สถานะสิ้นสุด — ไม่เปลี่ยนต่อแล้ว */
    public const TERMINAL_STATUSES = [self::STATUS_COMPLETED, self::STATUS_CANCELLED];

    /** ชื่อสถานะเก่าที่หน้าเว็บ/แอปเคยส่งมา → สถานะจริง */
    public const LEGACY_STATUS_ALIASES = [
        'confirmed' => self::STATUS_ACCEPTED,
        'ready_for_pickup' => self::STATUS_READY,
        'shipping' => self::STATUS_DELIVERING,
    ];

    /**
     * ตารางการเปลี่ยนสถานะ (ที่เดียวของระบบ)
     *
     * action => [
     *   'to'   => สถานะปลายทาง,
     *   'from' => [role => [สถานะต้นทางที่อนุญาต]],
     *   'delivery_types' => (optional) ใช้ได้เฉพาะประเภทจัดส่งเหล่านี้,
     *   'label' => ชื่อการกระทำภาษาไทย,
     * ]
     *
     * role: buyer | seller | admin | system
     */
    public const ACTIONS = [
        'accept' => [
            'to' => self::STATUS_ACCEPTED,
            'from' => ['seller' => [self::STATUS_PENDING], 'admin' => [self::STATUS_PENDING]],
            'label' => 'รับออเดอร์',
        ],
        'prepare' => [
            'to' => self::STATUS_PREPARING,
            'from' => ['seller' => [self::STATUS_ACCEPTED], 'admin' => [self::STATUS_ACCEPTED]],
            'label' => 'เริ่มเตรียมสินค้า',
        ],
        'ready' => [
            'to' => self::STATUS_READY,
            'from' => [
                'seller' => [self::STATUS_ACCEPTED, self::STATUS_PREPARING],
                'admin' => [self::STATUS_ACCEPTED, self::STATUS_PREPARING],
            ],
            'label' => 'สินค้าพร้อมส่ง/พร้อมรับ',
        ],
        // ส่งมอบสินค้าให้ผู้ซื้อที่มารับเอง (เฉพาะนัดรับ — แบบไรเดอร์ สถานะมาจากงานไรเดอร์)
        'handover' => [
            'to' => self::STATUS_DELIVERED,
            'from' => ['seller' => [self::STATUS_READY], 'admin' => [self::STATUS_READY]],
            'delivery_types' => ['pickup'],
            'label' => 'ส่งมอบสินค้าแล้ว',
        ],
        // ผู้ซื้อยืนยันรับของ → ปิดออเดอร์ + ปล่อยเงิน (นัดรับที่จ่ายผ่าน wallet ยืนยันได้ตั้งแต่ ready)
        // นัดรับแบบ COD: ร้านต้องกด "ส่งมอบสินค้าแล้ว" (= ได้รับเงินสดแล้ว) ก่อน ผู้ซื้อจึงยืนยันได้
        // ไม่งั้นผู้ซื้อปิดออเดอร์เองได้ทั้งที่ไม่ได้มารับ/ไม่ได้จ่าย → ร้านโดนหัก GP + ผู้ซื้อได้ cashback ฟรี
        'confirm' => [
            'to' => self::STATUS_COMPLETED,
            'from' => ['buyer' => [self::STATUS_DELIVERED, self::STATUS_READY]],
            'ready_only_for' => ['pickup'],
            'ready_prepaid_only' => true,
            'label' => 'ยืนยันรับสินค้า',
        ],
        // ปิดออเดอร์โดยแอดมิน/ระบบ (ผู้ซื้อไม่กดยืนยันเกินเวลา)
        'complete' => [
            'to' => self::STATUS_COMPLETED,
            'from' => [
                'admin' => [self::STATUS_DELIVERED, self::STATUS_READY],
                'system' => [self::STATUS_DELIVERED],
            ],
            'ready_only_for' => ['pickup'],
            'label' => 'ปิดออเดอร์',
        ],
        // ผู้ซื้อ/ระบบยกเลิกจาก accepted/preparing/ready ได้เพิ่มเมื่อเกินเวลา (ร้านเตรียมช้า / หาไรเดอร์ไม่ได้) — ดู timeoutCancelKind()
        'cancel' => [
            'to' => self::STATUS_CANCELLED,
            'from' => [
                'buyer' => [self::STATUS_PENDING],
                'seller' => [self::STATUS_PENDING, self::STATUS_ACCEPTED, self::STATUS_PREPARING, self::STATUS_READY],
                'system' => [self::STATUS_PENDING],
                'admin' => [
                    self::STATUS_PENDING, self::STATUS_ACCEPTED, self::STATUS_PREPARING, self::STATUS_READY,
                    self::STATUS_DELIVERED, self::STATUS_DELIVERY_FAILED,
                ],
            ],
            'label' => 'ยกเลิกออเดอร์',
        ],
    ];

    protected $fillable = [
        'preferred_rider_id',  // ไรเดอร์รอบ 2
        'rider_bonus_amount',  // ไรเดอร์รอบ 2
        'delivery_subsidy_amount',  // ไรเดอร์รอบ 2
        'rider_package_size',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'rider_package_weight_kg',  // น้ำหนักของที่ร้านกรอกตอนเรียกไรเดอร์ 2026-12-20
        'settlement_deferred',  // ไรเดอร์รอบ 2
        'order_number',
        'buyer_id',
        'seller_id',
        'listing_id',
        'quantity',
        'unit_price',
        'total_amount',
        'platform_fee',
        'gp_rate',
        'seller_earning',
        'refunded_amount',
        'delivery_type',
        'delivery_fee',
        'payment_method',
        'payment_status',
        'paid_at',
        'order_status',
        'escrow_status',
        'buyer_latitude',
        'buyer_longitude',
        'delivery_address',
        'delivery_notes',
        'rider_job_id',
        'shipping_provider',
        'tracking_number',
        'accepted_at',
        'preparing_at',
        'prep_minutes',  // ร้านรับออเดอร์พร้อมบอกเวลา 2026-12-25
        'prep_due_at',
        'rider_call_at',
        'ready_at',
        'delivered_at',
        'completed_at',
        'cancelled_at',
        'buyer_confirmed_at',
        'buyer_rating',
        'buyer_review',
        'seller_rating',
        'seller_review',
        'cashback_amount',
        'cashback_processed',
        'mlm_commission_processed',
        'cancel_reason',
        'cancelled_by',
        'status_history',
        'rider_id',
        'rider_assigned_at',
        'rider_accepted_at',
        'rider_picked_up_at',
        'rider_delivered_at',
        'delivery_distance_km',
    ];

    /**
     * ไม่ส่งออก API/JSON: เขตของร้านตอนสั่ง ใช้แบ่งกองคีย์แมนภายในเท่านั้น (ไม่อยู่ใน $fillable โดยตั้งใจ)
     */
    protected $hidden = ['zone_amp_code'];

    protected $casts = [
        'rider_bonus_amount' => 'decimal:2',  // ไรเดอร์รอบ 2
        'rider_package_weight_kg' => 'decimal:2',  // น้ำหนักของ 2026-12-20
        'delivery_subsidy_amount' => 'decimal:2',  // ไรเดอร์รอบ 2
        'settlement_deferred' => 'boolean',  // ไรเดอร์รอบ 2
        'unit_price' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'platform_fee' => 'decimal:2',
        'gp_rate' => 'decimal:2',
        'seller_earning' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'buyer_latitude' => 'decimal:8',
        'buyer_longitude' => 'decimal:8',
        'cashback_amount' => 'decimal:2',
        'cashback_processed' => 'boolean',
        'mlm_commission_processed' => 'boolean',
        'quantity' => 'integer',
        'buyer_rating' => 'integer',
        'seller_rating' => 'integer',
        'status_history' => 'array',
        'paid_at' => 'datetime',
        'accepted_at' => 'datetime',
        'preparing_at' => 'datetime',
        'prep_minutes' => 'integer',
        'prep_due_at' => 'datetime',
        'rider_call_at' => 'datetime',
        'ready_at' => 'datetime',
        'delivered_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'buyer_confirmed_at' => 'datetime',
        'rider_assigned_at' => 'datetime',
        'rider_accepted_at' => 'datetime',
        'rider_picked_up_at' => 'datetime',
        'rider_delivered_at' => 'datetime',
        'delivery_distance_km' => 'decimal:2',
    ];

    /**
     * สร้างเลข order อัตโนมัติ
     */
    protected static function booted(): void
    {
        static::creating(function (self $order) {
            if (empty($order->order_number)) {
                // ใช้ random suffix เพื่อป้องกัน race condition แทนการ count
                $order->order_number = 'TSD'.now()->format('ymd')
                    .strtoupper(\Illuminate\Support\Str::random(5));
            }
        });

        // 📍 (2026-12-23) จำเขตของร้านไว้ตั้งแต่ตอนสั่ง (ร้านเคลื่อนที่ = ตำแหน่งตอนนี้) — ใช้แบ่งกองคีย์แมน
        static::creating(fn (self $order) => app(\App\Services\OrderZoneService::class)->stampFreshMarketOrder($order));
    }

    // ===== Relationships =====

    /**
     * ผู้ซื้อ
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * ผู้ขาย
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(FreshMarketSeller::class, 'seller_id');
    }

    /**
     * สินค้า (รวมที่ถูกลบแบบ soft delete — ออเดอร์เก่ายังต้องแสดงชื่อสินค้าได้)
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(FreshMarketListing::class, 'listing_id')->withTrashed();
    }

    /**
     * รายการสินค้าในออเดอร์ (ออเดอร์หลายรายการ — snapshot ชื่อ/ตัวเลือก/ราคาตอนสั่ง)
     *
     * คอลัมน์เดิม listing_id/quantity/unit_price ของออเดอร์ = รายการแรก (ให้หน้าเก่ายังแสดงได้)
     * total_amount = ยอดสินค้ารวมทุกรายการ
     */
    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(FreshMarketOrderItem::class, 'order_id')->orderBy('id');
    }

    /**
     * รายการสินค้าแบบรวมออเดอร์เก่า (ก่อนมีตาราง items) — สร้างรายการเสมือนจากคอลัมน์เดิม ไม่บันทึกลงฐานข้อมูล
     *
     * @return \Illuminate\Support\Collection<int, FreshMarketOrderItem>
     */
    public function lineItems(): \Illuminate\Support\Collection
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();

        if ($items->isNotEmpty()) {
            return $items;
        }

        $listing = $this->listing;
        $unitPrice = round((float) $this->unit_price, 2);

        return collect([new FreshMarketOrderItem([
            'order_id' => $this->id,
            'listing_id' => $this->listing_id,
            'title' => $listing?->title ?? 'สินค้าตลาดไทยพร้อม',
            'unit' => $listing?->unit ?? 'ชิ้น',
            'image_url' => $listing?->primary_image,
            'quantity' => (int) $this->quantity,
            'base_price' => $unitPrice,
            'options_price' => 0,
            'unit_price' => $unitPrice,
            'line_total' => round((float) $this->total_amount, 2),
            'selected_options' => [],
            'track_stock' => true,
            'stock_deducted' => true,
            'gp_rate' => $this->gp_rate,
            'platform_fee' => (float) $this->platform_fee,
            'cashback_amount' => (float) $this->cashback_amount,
        ])]);
    }

    /**
     * งาน Rider ล่าสุดของออเดอร์นี้
     */
    public function riderJob(): BelongsTo
    {
        return $this->belongsTo(RiderJob::class, 'rider_job_id');
    }

    /**
     * ไรเดอร์ที่ถูก assign
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    // ===== Scopes =====

    public function scopeActive($query)
    {
        return $query->whereNotIn('order_status', self::TERMINAL_STATUSES);
    }

    public function scopeCompleted($query)
    {
        return $query->where('order_status', self::STATUS_COMPLETED);
    }

    public function scopePending($query)
    {
        return $query->where('order_status', self::STATUS_PENDING);
    }

    public function scopeWithBuyerReview($query)
    {
        return $query->whereNotNull('buyer_rating');
    }

    /**
     * กรองตามสถานะ (รับชื่อสถานะเก่าที่หน้าเว็บเคยใช้ด้วย) — สถานะที่ไม่รู้จักจะถูกข้าม
     */
    public function scopeStatusFilter($query, ?string $status)
    {
        $normalized = self::normalizeStatus($status);

        return $normalized ? $query->where('order_status', $normalized) : $query;
    }

    // ===== State machine =====

    /**
     * แปลงชื่อสถานะจาก request ให้เป็นสถานะจริง (null = ไม่กรอง)
     */
    public static function normalizeStatus(?string $status): ?string
    {
        if ($status === null || $status === '' || $status === 'all') {
            return null;
        }

        $status = self::LEGACY_STATUS_ALIASES[$status] ?? $status;

        return in_array($status, self::STATUSES, true) ? $status : null;
    }

    /**
     * สถานะสิ้นสุดแล้วหรือยัง
     */
    public function isTerminal(): bool
    {
        return in_array($this->order_status, self::TERMINAL_STATUSES, true);
    }

    /**
     * role นี้ทำ action นี้กับออเดอร์ในสถานะปัจจุบันได้หรือไม่
     *
     * @param  string  $action  accept|prepare|ready|handover|confirm|complete|cancel
     * @param  string  $role  buyer|seller|admin|system
     */
    public function canTransition(string $action, string $role): bool
    {
        $rule = self::ACTIONS[$action] ?? null;

        if (! $rule) {
            return false;
        }

        $allowedFrom = $rule['from'][$role] ?? [];

        // กติกาตัดเวลา (2026-10-13): ผู้ซื้อ/ระบบยกเลิกนอกตารางได้เมื่อร้านเตรียมช้าหรือหาไรเดอร์ไม่ได้เกินเวลา
        if (! in_array($this->order_status, $allowedFrom, true)
            && ! ($action === 'cancel' && $this->timeoutCancelKind($role) !== null)) {
            return false;
        }

        // action ที่ใช้ได้เฉพาะบางประเภทจัดส่ง
        if (isset($rule['delivery_types']) && ! in_array($this->delivery_type, $rule['delivery_types'], true)) {
            return false;
        }

        // ยืนยัน/ปิดจากสถานะ ready ได้เฉพาะแบบนัดรับ (แบบไรเดอร์ต้องรอส่งถึงก่อน)
        if ($this->order_status === self::STATUS_READY && isset($rule['ready_only_for'])
            && ! in_array($this->delivery_type, $rule['ready_only_for'], true)) {
            return false;
        }

        // ข้ามขั้นส่งมอบได้เฉพาะออเดอร์ที่จ่ายเข้าระบบแล้ว (COD ต้องให้ร้านยืนยันรับเงินผ่าน handover ก่อน)
        if ($this->order_status === self::STATUS_READY && ! empty($rule['ready_prepaid_only'])
            && $this->payment_method === 'cod') {
            return false;
        }

        // ไรเดอร์รอบ 2 รอบแก้ 2 (B4): เงินพักรอตัดสินการส่งมอบ → ยกเลิกทางปกติไม่ได้ (ปุ่มหาย · cancelOrder ปฏิเสธพร้อมข้อความ)
        // (2026-12-27) รอตรวจหลักฐานส่งไม่สำเร็จก็พักเหมือนกัน
        if ($action === 'cancel' && $this->delivery_type === 'rider'
            && ($this->riderHandoverHoldMessage() ?? app(\App\Services\Rider\FailureReviewService::class)->refundHoldMessage($this)) !== null) {
            return false;
        }

        return true;
    }

    /**
     * ไรเดอร์รอบ 2 รอบแก้ 2 (B4): งานไรเดอร์ของออเดอร์นี้ "เงินพักรอตัดสินการส่งมอบ" อยู่ไหม → ข้อความไทย (null = ไม่พัก)
     *
     * ระหว่างพัก ห้ามยกเลิก/เรียกไรเดอร์ใหม่ทางปกติ — แอดมินตัดสินที่หน้างานไรเดอร์ (ปล่อยเงิน/คืนเงินผู้ซื้อ)
     */
    public function riderHandoverHoldMessage(): ?string
    {
        if (! $this->exists || $this->delivery_type !== 'rider') {
            return null;
        }

        return app(\App\Services\Rider\HandoverService::class)->cancelHoldMessage($this);
    }

    // ===== กติกาตัดเวลา (2026-10-13) =====

    /**
     * ยกเลิกได้นอกตาราง ACTIONS เพราะเกินเวลาหรือไม่ → ประเภทเหตุผล (null = ไม่เข้าเงื่อนไข)
     *
     * - buyer : ร้านรับแล้วไม่พร้อมครบ 45 นาที (prep) · งานไรเดอร์หาคนรับไม่ได้ครบ 30 นาที (no_rider)
     * - system: ครบ 90 นาที (prep) · ครบ 60 นาที (no_rider) — ตัวกวาดใช้
     * - no_rider รวมกรณีอาหารพร้อมแล้วแต่ไม่มีงานไรเดอร์เลย (เรียกไม่สำเร็จ / งานถูกยกเลิก — 2026-12-22)
     * ออเดอร์ที่ยังไม่บันทึก/ไม่มีเวลาให้เทียบ → null โดยไม่แตะฐานข้อมูล
     *
     * @return string|null MarketTimeouts::KIND_PREP | MarketTimeouts::KIND_NO_RIDER
     */
    public function timeoutCancelKind(string $role): ?string
    {
        if (! $this->exists || ! in_array($role, ['buyer', 'system'], true)) {
            return null;
        }

        $timeouts = $this->timeouts();
        $auto = $role === 'system';

        if ($auto ? $timeouts->prepAutoCancelDue($this) : $timeouts->prepBuyerCancelDue($this)) {
            return MarketTimeouts::KIND_PREP;
        }

        $waitingRider = $this->delivery_type === 'rider' && in_array($this->order_status, [
            self::STATUS_ACCEPTED, self::STATUS_PREPARING, self::STATUS_READY,
        ], true);

        if ($waitingRider) {
            $job = $this->openRiderJob();

            if ($auto ? $timeouts->noRiderAutoCancelDue($job) : $timeouts->noRiderBuyerCancelDue($job)) {
                return MarketTimeouts::KIND_NO_RIDER;
            }

            if ($job === null
                && ($auto ? $timeouts->readyWithoutRiderAutoCancelDue($this) : $timeouts->readyWithoutRiderBuyerCancelDue($this))) {
                return MarketTimeouts::KIND_NO_RIDER;
            }
        }

        return null;
    }

    /**
     * งานไรเดอร์ล่าสุดของออเดอร์ที่ยังรอคนรับอยู่ (null = ไม่มี / มีไรเดอร์แล้ว / จบแล้ว)
     */
    public function openRiderJob(): ?RiderJob
    {
        if (! $this->rider_job_id) {
            return null;
        }

        $job = $this->riderJob;

        return $job && $job->isOpen() ? $job : null;
    }

    /**
     * ข้อความใต้ปุ่มยกเลิกของผู้ซื้อ (แอปอ่าน buyer_cancel_note) — มีเฉพาะตอนยกเลิกได้เพราะเกินเวลา
     *
     * @param  bool|null  $canCancel  ผลของ canBeCancelled('buyer') ที่ผู้เรียกคำนวณไว้แล้ว (null = คำนวณเอง)
     */
    public function buyerCancelNote(?bool $canCancel = null): ?string
    {
        if (in_array($this->order_status, self::ACTIONS['cancel']['from']['buyer'], true)) {
            return null;
        }

        if (! ($canCancel ?? $this->canBeCancelled('buyer'))) {
            return null;
        }

        return $this->timeouts()->buyerCancelNote($this->timeoutCancelKind('buyer'), $this->payment_status === 'paid');
    }

    /**
     * hook เสริมของ RiderDispatchService::autoCancelNoRider — หาไรเดอร์ไม่ได้ครบเวลา → ระบบยกเลิกออเดอร์ + คืนเงินเต็มจำนวน
     *
     * @return bool true = ยกเลิกสำเร็จในคำขอนี้ (ยกเลิกไปก่อนแล้ว = false)
     *
     * @throws \App\Exceptions\FreshMarketException สถานะเปลี่ยนไปแล้ว (เช่น ไรเดอร์เพิ่งรับงาน)
     */
    public function riderCancelForNoRider(RiderJob $job, string $reason): bool
    {
        if ($this->fresh()?->order_status === self::STATUS_CANCELLED) {
            return false;
        }

        $result = app(\App\Services\FreshMarketService::class)->cancelOrder($this, $reason, 'system');

        return $result->order_status === self::STATUS_CANCELLED
            && $result->cancelled_by === 'system'
            && $result->cancel_reason === mb_substr(trim($reason), 0, 500);
    }

    /**
     * ตัวอ่านค่าตั้งตัดเวลา (จำค่าไว้ต่อ instance — ไม่อ่านซ้ำทุกครั้งที่ตรวจปุ่ม)
     */
    protected function timeouts(): MarketTimeouts
    {
        return $this->timeoutPolicy ??= app(MarketTimeouts::class);
    }

    /**
     * รายการ action ที่ role นี้ทำได้ตอนนี้ (ใช้แสดงปุ่มบนเว็บ/แอป)
     *
     * @return array<int, string>
     */
    public function allowedActions(string $role): array
    {
        $actions = [];

        foreach (array_keys(self::ACTIONS) as $action) {
            if ($this->canTransition($action, $role)) {
                $actions[] = $action;
            }
        }

        return $actions;
    }

    /**
     * ชื่อ action ภาษาไทย
     */
    public static function actionLabel(string $action): string
    {
        return self::ACTIONS[$action]['label'] ?? match ($action) {
            'boost_rider' => 'อัปเดตโบนัสไรเดอร์', // ขนาดของ + โบนัสร้าน 2026-12-16 (ไม่ใช่ขั้นสถานะ จึงไม่อยู่ใน ACTIONS)
            'call_rider' => 'เรียกไรเดอร์ใหม่', // ร้านเรียกไรเดอร์ใหม่เอง 2026-12-18 (ไม่ใช่ขั้นสถานะเช่นกัน)
            'extend_prep' => 'เพิ่มเวลาทำ', // ร้านขอเวลาเพิ่ม 2026-12-25 (ไม่ใช่ขั้นสถานะเช่นกัน)
            default => $action,
        };
    }

    /**
     * ร้านกด "เรียกไรเดอร์ใหม่" เองได้ไหม (2026-12-18)
     *
     * ได้เมื่อ: ส่งด้วยไรเดอร์ + ออเดอร์พร้อมส่ง (ของยังอยู่ที่ร้าน) + ไม่มีงานไรเดอร์ที่ยังดำเนินอยู่
     * (เรียกไรเดอร์ไม่สำเร็จตอนกดพร้อมส่ง หรืองานถูกยกเลิกก่อนไรเดอร์รับของ)
     * ใช้แสดงปุ่มเท่านั้น — FreshMarketService::redispatchRider ตรวจซ้ำหลังล็อกแถวออเดอร์
     */
    public function sellerCanCallRider(): bool
    {
        if ($this->delivery_type !== 'rider' || $this->order_status !== self::STATUS_READY) {
            return false;
        }

        if (! $this->rider_job_id) {
            return true;
        }

        $this->loadMissing('riderJob');

        return $this->riderJob === null || $this->riderJob->isTerminal();
    }

    /**
     * ร้านกำลังทำของออเดอร์ที่บอกเวลาไว้ (กดรับพร้อมเวลา 2026-12-25)
     */
    public function isTimedPreparation(): bool
    {
        return $this->prep_due_at !== null
            && in_array($this->order_status, [self::STATUS_ACCEPTED, self::STATUS_PREPARING], true);
    }

    /**
     * ร้านเรียกไรเดอร์ได้ก่อนของเสร็จไหม (2026-12-25)
     *
     * เฉพาะออเดอร์ที่ร้านบอกเวลาไว้ + ส่งด้วยไรเดอร์ + ยังไม่มีงานไรเดอร์ที่ดำเนินอยู่
     * (ออเดอร์ที่กดรับแบบไม่บอกเวลา เรียกได้ตอนกด "พร้อม" เหมือนเดิม)
     */
    public function sellerCanCallRiderEarly(): bool
    {
        if ($this->delivery_type !== 'rider' || ! $this->isTimedPreparation()) {
            return false;
        }

        if (! $this->rider_job_id) {
            return true;
        }

        $this->loadMissing('riderJob');

        return $this->riderJob === null || $this->riderJob->isTerminal();
    }

    /**
     * เพิ่มประวัติสถานะ (ยังไม่ save — ผู้เรียก save ใน transaction ที่ lock แถวไว้แล้ว)
     *
     * @param  array{action?: string, from?: ?string, to?: ?string, by?: string, user_id?: ?int, reason?: ?string, meta?: array}  $entry
     */
    public function appendHistory(array $entry): void
    {
        $history = $this->status_history ?? [];
        $history[] = array_merge([
            'at' => now()->toIso8601String(),
        ], array_filter($entry, fn ($v) => $v !== null && $v !== []));

        // เก็บแค่ 100 รายการล่าสุด กันคอลัมน์บวม
        $this->status_history = array_slice($history, -100);
    }

    /**
     * ตรวจสอบว่ารีวิวได้หรือยัง (ส่งถึง/เสร็จสิ้น + ยังไม่เคยรีวิว)
     */
    public function canBeReviewed(): bool
    {
        return in_array($this->order_status, [self::STATUS_DELIVERED, self::STATUS_COMPLETED], true)
            && is_null($this->getRawOriginal('buyer_rating'));
    }

    /**
     * ตรวจสอบว่ายกเลิกได้หรือไม่ (ค่าเริ่มต้นมองจากฝั่งผู้ซื้อ)
     */
    public function canBeCancelled(string $role = 'buyer'): bool
    {
        return $this->canTransition('cancel', $role);
    }

    /**
     * ตรวจสอบว่ามีไรเดอร์แล้วหรือยัง
     */
    public function isRiderAssigned(): bool
    {
        return $this->rider_id !== null;
    }

    /**
     * ชื่อเดิมที่หน้าเว็บเก่าเรียก ($order->status) → order_status (อ่านอย่างเดียว ไม่มีคอลัมน์จริง)
     */
    public function getStatusAttribute(): ?string
    {
        return $this->order_status;
    }

    /**
     * ชื่อเดิมที่หน้ารายงานเก่าเรียก ($order->seller_amount) → seller_earning
     */
    public function getSellerAmountAttribute(): float
    {
        return (float) $this->seller_earning;
    }

    /**
     * ยอดรวมที่ผู้ซื้อต้องจ่าย (สินค้า + ค่าส่ง)
     */
    public function getGrandTotalAttribute(): float
    {
        return round((float) $this->total_amount + (float) $this->delivery_fee, 2);
    }

    /**
     * ป้ายสถานะภาษาไทย
     */
    public function getStatusLabelAttribute(): string
    {
        return self::statusLabel($this->order_status);
    }

    /**
     * ป้ายสถานะภาษาไทยจากชื่อสถานะ
     */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'รอร้านยืนยัน',
            self::STATUS_ACCEPTED => 'ร้านรับออเดอร์แล้ว',
            self::STATUS_PREPARING => 'กำลังจัดเตรียม',
            self::STATUS_READY => 'พร้อมส่ง/พร้อมรับ',
            self::STATUS_DELIVERING => 'กำลังจัดส่ง',
            self::STATUS_DELIVERED => 'ส่งถึงแล้ว',
            self::STATUS_COMPLETED => 'เสร็จสิ้น',
            self::STATUS_CANCELLED => 'ยกเลิกแล้ว',
            self::STATUS_DELIVERY_FAILED => 'จัดส่งไม่สำเร็จ',
            default => (string) $status,
        };
    }

    /**
     * ป้ายวิธีชำระเงินภาษาไทย
     */
    public function getPaymentMethodLabelAttribute(): string
    {
        return match ($this->payment_method) {
            'wallet', 'escrow' => 'Wallet (ระบบถือเงินไว้จนได้รับของ)',
            'cod' => 'เก็บเงินปลายทาง',
            'transfer' => 'โอนเงิน',
            default => (string) $this->payment_method,
        };
    }

    /**
     * ป้ายสถานะการชำระเงินภาษาไทย
     */
    public function getPaymentStatusLabelAttribute(): string
    {
        return match ($this->payment_status) {
            'pending' => $this->payment_method === 'cod' ? 'ชำระตอนรับสินค้า' : 'รอชำระ',
            'paid' => 'ชำระแล้ว',
            'released' => 'โอนเงินให้ร้านแล้ว',
            'refunded' => 'คืนเงินแล้ว',
            default => (string) $this->payment_status,
        };
    }

    /**
     * ข้อมูลออเดอร์สำหรับ API (ตัว serializer เดียวของแอป)
     *
     * @param  string  $viewerRole  buyer|seller|admin — ซ่อนข้อมูลที่อีกฝั่งไม่ควรเห็น
     */
    public function toApiArray(string $viewerRole = 'buyer'): array
    {
        $this->loadMissing(['listing', 'seller', 'buyer', 'riderJob.rider', 'items']);

        $listing = $this->listing;
        $seller = $this->seller;
        $buyer = $this->buyer;
        $job = $this->riderJob;
        $contactVisible = ! in_array($this->order_status, [self::STATUS_PENDING, self::STATUS_CANCELLED], true);
        $lineItems = $this->lineItems();
        // กติกาตัดเวลา (2026-10-13): แอปแสดงปุ่มยกเลิก + เหตุผล (ร้านเตรียมช้า / หาไรเดอร์ไม่ได้) จากสองช่องนี้
        $buyerCanCancel = $this->canBeCancelled('buyer');

        $data = [
            'id' => (int) $this->id,
            'order_number' => $this->order_number,
            'order_status' => $this->order_status,
            'status_label' => $this->status_label,
            'payment_method' => $this->payment_method,
            'payment_method_label' => $this->payment_method_label,
            'payment_status' => $this->payment_status,
            'payment_status_label' => $this->payment_status_label,
            'escrow_status' => $this->escrow_status,
            'delivery_type' => $this->delivery_type,
            'quantity' => (int) $this->quantity,
            'unit_price' => (float) $this->unit_price,
            'total_amount' => (float) $this->total_amount,
            'delivery_fee' => (float) $this->delivery_fee,
            'grand_total' => $this->grand_total,
            'delivery_distance_km' => $this->delivery_distance_km !== null ? (float) $this->delivery_distance_km : null,
            'cashback_amount' => (float) $this->cashback_amount,
            'refunded_amount' => (float) ($this->refunded_amount ?? 0),
            'delivery_address' => $this->delivery_address,
            'delivery_notes' => $this->delivery_notes,
            'cancel_reason' => $this->cancel_reason,
            'cancelled_by' => $this->cancelled_by,
            'buyer_rating' => $this->buyer_rating !== null ? (int) $this->buyer_rating : null,
            'buyer_review' => $this->buyer_review,
            'can_review' => $viewerRole === 'buyer' && $this->canBeReviewed(),
            'allowed_actions' => in_array($viewerRole, ['buyer', 'seller', 'admin'], true)
                ? $this->allowedActions($viewerRole) : [],
            'buyer_can_cancel' => $buyerCanCancel,
            'buyer_cancel_note' => $buyerCanCancel ? $this->buyerCancelNote(true) : null,
            // ยอดสินค้ารวม (= total_amount) + รายการทั้งหมด — แอปใหม่ใช้ items แทน listing/quantity/unit_price
            'subtotal' => (float) $this->total_amount,
            'items_count' => (int) $lineItems->sum('quantity'),
            'items' => $lineItems
                ->map(fn (FreshMarketOrderItem $item) => $item->toApiArray(in_array($viewerRole, ['seller', 'admin'], true)))
                ->values()
                ->all(),
            'items_summary' => $this->riderItemsSummary(),
            // รายการแรก (คงไว้ให้แอปเวอร์ชันเก่า)
            'listing' => $listing ? [
                'id' => (int) $listing->id,
                'slug' => $listing->slug,
                'title' => $listing->title,
                'unit' => $listing->unit,
                'image' => $listing->primary_image,
            ] : null,
            // พิกัดร้าน = จุดรับของ (ร้านเคลื่อนที่ = ตำแหน่งที่ร้านอยู่ตอนนี้ ไม่ใช่ที่อยู่ที่ลงทะเบียน)
            // ผู้ซื้อ: ร้านเคลื่อนที่แสดงพิกัดเฉพาะออเดอร์ที่ยังดำเนินอยู่ + ร้านเปิดอยู่ (ไม่เปิดเผยตำแหน่งล่าสุด/บ้านของร้าน)
            'seller' => $seller ? (function () use ($seller, $viewerRole, $contactVisible) {
                $point = in_array($viewerRole, ['seller', 'admin'], true)
                    ? $seller->pickupPoint()
                    : $this->buyerPickupPoint();

                return [
                    'id' => (int) $seller->id,
                    'shop_name' => $seller->shop_name,
                    'phone' => ($viewerRole !== 'buyer' || $contactVisible) ? $seller->phone : null,
                    'address' => $seller->isMobileShop() ? ($point['address'] ?? null) : $seller->address,
                    'latitude' => $point['latitude'] ?? null,
                    'longitude' => $point['longitude'] ?? null,
                    'is_mobile' => $seller->isMobileShop(),
                    'is_open' => $seller->isOpenNow(),
                    // 🎓 เจ้าของร้านผ่านการอบรมผู้ขาย (ยังไม่ผ่าน = null)
                    'training_badge' => \App\Services\Classroom\TrainingBadge::for((int) $seller->user_id, 'seller'),
                ];
            })() : null,
            'rider_job' => $job ? [
                'id' => (int) $job->id,
                'status' => $job->status,
                // ป้ายภาษาไทยคู่กับค่าดิบ — แอปที่ไม่รู้จักสถานะใหม่ (เช่น awaiting_release) แสดงอันนี้แทนค่าอังกฤษ
                'status_label' => $job->status_text,
                'rider_name' => $job->rider?->full_name,
                'rider_phone' => in_array($job->status, ['accepted', 'picking_up', 'picked_up', 'delivering'], true)
                    ? $job->rider?->phone : null,
                'tracking_url' => $this->safeTrackingUrl($job),
                // ⏱️ (2026-12-23) เวลาถึงโดยประมาณ eta_minutes + eta_target (pickup = ถึงร้าน · dropoff = ถึงจุดส่ง · บอกไม่ได้ = null)
                ...\App\Support\RiderEta::forJob($job),
                // 🎓 ไรเดอร์ของงานนี้ผ่านการอบรมไรเดอร์ (ยังไม่มีไรเดอร์ / ยังไม่ผ่าน = null)
                'training_badge' => $job->rider ? \App\Services\Classroom\TrainingBadge::for((int) $job->rider->user_id, 'rider') : null,
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            // ⏱️ (2026-12-25) ร้านบอกเวลาตอนกดรับ: แอปนับถอยหลัง + บอกผู้ซื้อว่าของน่าจะเสร็จกี่โมง (null = ร้านไม่ได้บอกเวลา)
            'prep_minutes' => $this->prep_minutes,
            'prep_due_at' => $this->prep_due_at?->toIso8601String(),
            'ready_at' => $this->ready_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            // 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด (null = ไม่ได้ล็อก) · pick_disabled = ร้านเลือกคนอื่นไม่ได้
            'customer_rider_lock' => app(\App\Services\Rider\CustomerRiderLockService::class)->presentFor($this, $viewerRole === 'seller' ? 'store' : $viewerRole),
            // 💛 ปุ่มไรเดอร์คนโปรดหลังส่งถึง (เฉพาะผู้ซื้อ — null = ยังไม่มีไรเดอร์ส่งสำเร็จ)
            'favorite_rider' => $viewerRole === 'buyer' && auth()->user()
                ? app(\App\Services\Rider\CustomerRiderLockService::class)->deliveredRiderFor($this, auth()->user())
                : null,
        ];

        // 💸 คืนเงินบางส่วน (2026-10-10): สถานะการคืน (null|partial|full) + ค่าส่งที่คืน — ยอดต่อบรรทัดอยู่ใน items[]
        $data['refund_status'] = $this->getAttribute('refund_status');
        $data['partially_refunded'] = $this->getAttribute('refund_status') === 'partial';
        $data['refunded_delivery_amount'] = round((float) ($this->getAttribute('refunded_delivery_amount') ?? 0), 2);

        // ฝั่งผู้ขาย/แอดมิน: เห็นส่วนแบ่ง GP + ข้อมูลผู้ซื้อสำหรับติดต่อ
        if (in_array($viewerRole, ['seller', 'admin'], true)) {
            $data['gp_rate'] = $this->gp_rate !== null ? (float) $this->gp_rate : null;
            $data['platform_fee'] = (float) $this->platform_fee;
            $data['seller_earning'] = (float) $this->seller_earning;
            // 💰 (2026-11-13) ยอดที่ร้านได้รับจริง — ออเดอร์เงินพักที่ยังไม่ปิด seller_earning ยังไม่หักโบนัสไรเดอร์/ค่าส่งที่ร้านออกแทน
            //    (หักตอนปิดออเดอร์ใน FreshMarketService::sellerNetAfterRiderCosts แล้วเขียน seller_earning ใหม่)
            //    เดิมการ์ดร้านโชว์ "ร้านได้รับ" สูงกว่าเงินที่เข้าจริงจนกว่าออเดอร์จะปิด
            $data += $this->sellerNetPayload();
            // ขนาดของ + โบนัสร้าน (2026-12-16): ตัวเลือกตอนกดพร้อมส่ง / เพิ่มโบนัสระหว่างรอไรเดอร์ · null = ไม่ได้ส่งด้วยไรเดอร์
            $data['rider_boost'] = $this->delivery_type === 'rider'
                ? app(\App\Services\Rider\RiderSenderBoostService::class)->optionsFor($this, $job && ! $job->isTerminal() ? $job : null)
                : null;
            // ร้านเรียกไรเดอร์ใหม่เองได้ (2026-12-18): แอปแสดงปุ่ม แล้วส่ง action = call_rider
            $data['can_call_rider'] = $viewerRole === 'seller' && $this->sellerCanCallRider();
            // ⏱️ (2026-12-25) กำลังทำ: ระบบจะเรียกไรเดอร์ให้เองกี่โมง + ร้านกดเรียกก่อนเวลา / ขอเวลาเพิ่มได้ไหม
            $data['rider_call_at'] = $this->isTimedPreparation() ? $this->rider_call_at?->toIso8601String() : null;
            $data['can_call_rider_early'] = $viewerRole === 'seller' && $this->sellerCanCallRiderEarly();
            $data['can_extend_prep'] = $viewerRole === 'seller' && $this->isTimedPreparation();
            $data['buyer'] = $buyer ? [
                'id' => (int) $buyer->id,
                'name' => $buyer->name,
                'phone' => $contactVisible ? ($buyer->phone ?? null) : null,
                // 🎓 ผู้ซื้อผ่านการอบรมผู้ซื้อ (ยังไม่ผ่าน = null)
                'training_badge' => \App\Services\Classroom\TrainingBadge::for($buyer, 'buyer'),
            ] : null;
        }

        // ฝั่งผู้ซื้อ: พิกัดจัดส่งของตัวเอง
        if ($viewerRole === 'buyer' || $viewerRole === 'admin') {
            $data['buyer_latitude'] = $this->buyer_latitude !== null ? (float) $this->buyer_latitude : null;
            $data['buyer_longitude'] = $this->buyer_longitude !== null ? (float) $this->buyer_longitude : null;
        }

        return $data;
    }

    /**
     * สถานะที่ผู้ซื้อยังต้องรู้จุดรับของ (ออเดอร์ยังดำเนินอยู่ ยังไม่ส่งถึง/จบ)
     */
    public const PICKUP_VISIBLE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACCEPTED,
        self::STATUS_PREPARING,
        self::STATUS_READY,
        self::STATUS_DELIVERING,
    ];

    /**
     * จุดรับของที่ผู้ซื้อเห็นได้ (API + หน้าเว็บของผู้ซื้อใช้ตัวนี้เท่านั้น)
     *
     * - ร้านประจำ: ที่อยู่/พิกัดร้านที่ลงทะเบียน (ข้อมูลสาธารณะ)
     * - ร้านเคลื่อนที่: พิกัดเฉพาะตอนออเดอร์ยังดำเนินอยู่ และร้านเปิดอยู่ (จาก publicLocation) เท่านั้น
     *   ร้านปิดแล้วแต่ออเดอร์ยังค้าง → บอกแค่ชื่อจุด ไม่มีพิกัด · ออเดอร์จบ/ยกเลิก/ส่งถึงแล้ว → null
     *   (ตำแหน่งล่าสุดตอนปิดร้านอาจเป็นบ้านของร้าน ห้ามเปิดเผย)
     *
     * @return array{latitude: ?float, longitude: ?float, address: ?string, is_mobile: bool}|null
     */
    public function buyerPickupPoint(): ?array
    {
        $seller = $this->seller;

        if (! $seller) {
            return null;
        }

        if (! $seller->isMobileShop()) {
            return $seller->pickupPoint();
        }

        if (! in_array($this->order_status, self::PICKUP_VISIBLE_STATUSES, true)) {
            return null;
        }

        $label = trim((string) $seller->location_label);
        $public = $seller->publicLocation();

        if ($public) {
            return [
                'latitude' => (float) $public['latitude'],
                'longitude' => (float) $public['longitude'],
                'address' => $label !== '' ? $label.' (ร้านเคลื่อนที่)' : ($seller->shop_name.' (ร้านเคลื่อนที่)'),
                'is_mobile' => true,
            ];
        }

        return $label !== '' ? [
            'latitude' => null,
            'longitude' => null,
            'address' => $label.' (ร้านปิดแล้ว — โทรนัดจุดรับกับร้าน)',
            'is_mobile' => true,
        ] : null;
    }

    /**
     * ลิงก์ติดตามไรเดอร์ (ไม่ให้ error ของ accessor ทำ API ล้ม)
     */
    protected function safeTrackingUrl(RiderJob $job): ?string
    {
        try {
            return $job->tracking_url ?? null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * ยอดที่ร้านได้รับจริงของออเดอร์นี้ (สูตรเดียวกับ FreshMarketService::sellerNetAfterRiderCosts)
     *
     * - ปิดออเดอร์แล้ว: seller_earning ถูกเขียนเป็นยอดสุทธิแล้ว → ใช้ตรงๆ (final)
     * - ยังไม่ปิด + เงินพัก: seller_earning − โบนัสไรเดอร์ − ค่าส่งที่ร้านออกแทน (ไม่ติดลบ)
     *
     * @return array{seller_net: float, seller_net_final: bool, rider_bonus_amount: float, delivery_subsidy_amount: float}
     */
    public function sellerNetPayload(): array
    {
        $bonus = round(max(0.0, (float) $this->rider_bonus_amount), 2);
        $subsidy = round(max(0.0, (float) $this->delivery_subsidy_amount), 2);
        $final = $this->order_status === self::STATUS_COMPLETED;
        $earning = round((float) $this->seller_earning, 2);

        $net = (! $final && (bool) $this->settlement_deferred)
            ? round(max(0.0, $earning - $bonus - $subsidy), 2)
            : $earning;

        return [
            'seller_net' => $net,
            'seller_net_final' => $final,
            'rider_bonus_amount' => $bonus,
            'delivery_subsidy_amount' => $subsidy,
        ];
    }

    // ===== RiderDeliverable =====

    /**
     * จุดรับของ = ร้านค้า
     *
     * ร้านเคลื่อนที่ (รถเข็น/ตลาดนัด) = ตำแหน่งที่ร้านอยู่ตอนนี้ · ร้านประจำ = พิกัดร้าน
     * ร้านไม่มีพิกัดเลย → ใช้พิกัดที่ลงไว้กับสินค้า
     * (ร้านเคลื่อนที่ย้ายระหว่างรอไรเดอร์ → FreshMarketShopPresenceService::syncRiderPickups ย้ายจุดรับของให้)
     */
    public function riderPickupPoint(): array
    {
        $seller = $this->seller;
        $listing = $this->listing;
        $point = $seller?->pickupPoint();

        $lat = $point['latitude'] ?? ($seller?->latitude ?? $listing?->latitude);
        $lng = $point['longitude'] ?? ($seller?->longitude ?? $listing?->longitude);

        return [
            'name' => $seller?->shop_name ?? 'ร้านค้าตลาดไทยพร้อม',
            'address' => $point['address'] ?? ($seller?->address ?: ($seller?->shop_name ?? 'ร้านค้าตลาดไทยพร้อม')),
            'latitude' => (float) ($lat ?? 0),
            'longitude' => (float) ($lng ?? 0),
            'phone' => $seller?->phone ?: ($seller?->user?->phone ?? null),
            'notes' => 'รับสินค้าออเดอร์ตลาดไทยพร้อม #'.$this->order_number,
        ];
    }

    /**
     * จุดส่งของ = ตำแหน่งที่ผู้ซื้อปักหมุดตอนสั่ง
     */
    public function riderDropoffPoint(): array
    {
        $buyer = $this->buyer;

        return [
            'name' => $buyer?->name ?? 'ผู้ซื้อ',
            'address' => $this->delivery_address ?: 'ตามพิกัดที่ผู้ซื้อปักหมุด',
            'latitude' => (float) ($this->buyer_latitude ?? 0),
            'longitude' => (float) ($this->buyer_longitude ?? 0),
            'phone' => $buyer?->phone ?? null,
            'notes' => $this->delivery_notes,
        ];
    }

    /**
     * เงินสดที่ไรเดอร์ต้องเก็บ: เฉพาะเก็บเงินปลายทางที่ยังไม่ได้จ่าย (สินค้า + ค่าส่ง)
     */
    public function riderCodAmount(): float
    {
        if ($this->payment_method === 'cod' && $this->payment_status !== 'paid') {
            return $this->grand_total;
        }

        return 0.0;
    }

    /**
     * ค่าส่งที่ผู้ซื้อจ่ายจริง (RiderDispatchService ใช้เป็น total_fee ของงาน — ให้ตรงกับที่เก็บจากลูกค้า)
     */
    public function riderDeliveryFeeCharged(): ?float
    {
        // ไรเดอร์รอบ 2: ร้านออกค่าส่งให้ (ส่งฟรี) → ค่างานไรเดอร์ = ที่ผู้ซื้อจ่าย + ที่ร้านออก (ไรเดอร์ได้ค่าส่งเต็ม ไม่ใช่ 0)
        $fee = round((float) $this->delivery_fee + max(0.0, (float) $this->delivery_subsidy_amount), 2);

        return $fee > 0 ? $fee : null;
    }

    /**
     * ผู้ซื้อ (ลูกค้าของงานไรเดอร์)
     */
    public function riderCustomerUserId(): ?int
    {
        return $this->buyer_id ? (int) $this->buyer_id : null;
    }

    /**
     * สรุปรายการสินค้าสั้นๆ ให้ไรเดอร์
     */
    public function riderItemsSummary(): string
    {
        $lines = $this->lineItems()
            ->map(fn (FreshMarketOrderItem $item) => $item->summaryLine())
            ->filter()
            ->values();

        if ($lines->isEmpty()) {
            return 'สินค้าตลาดไทยพร้อม';
        }

        $summary = $lines->implode(', ');

        // สั้นพอสำหรับแจ้งเตือน/รายละเอียดงานไรเดอร์
        return mb_strlen($summary) > 250 ? mb_substr($summary, 0, 247).'...' : $summary;
    }

    /**
     * ผู้เกี่ยวข้อง (กันไรเดอร์รับงานของตัวเอง)
     */
    public function riderPartyUserIds(): array
    {
        return array_values(array_unique(array_filter([
            (int) $this->buyer_id,
            (int) ($this->seller?->user_id ?? 0),
        ])));
    }

    /**
     * งานไรเดอร์เปลี่ยนสถานะ → อัปเดตสถานะออเดอร์ให้ตรงกัน
     *
     * ถูกเรียกภายใน transaction ของ RiderJobService — lock แถวออเดอร์ก่อนแก้เสมอ
     * idempotent: เรียกซ้ำด้วยสถานะเดิมไม่เปลี่ยนอะไร
     */
    public function onRiderJobStatusChanged(RiderJob $job, string $fromStatus): void
    {
        $order = static::whereKey($this->id)->lockForUpdate()->first();

        if (! $order) {
            return;
        }

        // ออเดอร์จบไปแล้ว (ยกเลิก/เสร็จ) → ไม่ย้อนสถานะตามงานไรเดอร์
        if ($order->isTerminal()) {
            $this->setRawAttributes($order->getAttributes(), true);

            return;
        }

        // งานเก่าที่ถูกแทนด้วยงานใหม่แล้ว → ไม่สนใจ
        if ($order->rider_job_id && (int) $order->rider_job_id !== (int) $job->id) {
            $this->setRawAttributes($order->getAttributes(), true);

            return;
        }

        $now = now();
        $event = null;
        $fromOrderStatus = $order->order_status;

        switch ($job->status) {
            case 'accepted':
                $order->rider_job_id = $job->id;
                $order->rider_id = $job->rider_id;
                $order->rider_assigned_at = $order->rider_assigned_at ?? $now;
                $order->rider_accepted_at = $now;
                $event = 'rider_accepted';
                break;

            case 'pending':
                // ไรเดอร์คืนงาน → รอไรเดอร์คนใหม่
                if ($order->rider_id) {
                    $order->rider_id = null;
                    $event = 'rider_released';
                }
                break;

            case 'picked_up':
            case 'delivering':
                if (in_array($order->order_status, [self::STATUS_ACCEPTED, self::STATUS_PREPARING, self::STATUS_READY], true)) {
                    $order->order_status = self::STATUS_DELIVERING;
                    $order->rider_picked_up_at = $order->rider_picked_up_at ?? $now;
                    $event = 'delivering';
                }
                break;

            case RiderJob::STATUS_AWAITING_RELEASE:
                // ไรเดอร์รอบ 2: ไรเดอร์วางของไว้ที่จุดส่งแล้ว (รูปครบ 2 รอบ) รอปลดเงิน — ออเดอร์ยัง "กำลังจัดส่ง"
                // (เงินยังพักอยู่ · ผู้ซื้อแจ้งร้องเรียนได้ · ปิดออเดอร์เมื่องานปิดจริงเท่านั้น) แค่บันทึกประวัติ
                $order->rider_delivered_at = $order->rider_delivered_at ?? $now;
                break;

            case 'delivered':
            case 'completed':
                if ($order->order_status !== self::STATUS_DELIVERED) {
                    $order->order_status = self::STATUS_DELIVERED;
                    $order->delivered_at = $order->delivered_at ?? $now;
                    $order->rider_delivered_at = $order->rider_delivered_at ?? $now;
                    // งานที่สแกนส่งมอบ: ผู้ซื้อยืนยันรับของแล้ว ระบบปิดออเดอร์ให้ทันที → ไม่ส่ง "กรุณากดยืนยันรับสินค้า"
                    $event = $job->handover_required ? null : 'delivered';
                }

                // เก็บเงินปลายทางผ่านไรเดอร์: ส่งถึง ≠ ระบบได้เงิน (ไรเดอร์ยังถือเงินสด)
                // → ตั้งจ่ายแล้ว/ถือเงิน (escrow held) ใน onRiderCodSettled() หลังหักวอลเลตไรเดอร์สำเร็จเท่านั้น
                break;

            case 'failed':
                if ($order->order_status !== self::STATUS_DELIVERY_FAILED) {
                    $order->order_status = self::STATUS_DELIVERY_FAILED;
                    $event = 'delivery_failed';
                }
                break;

            case 'cancelled':
                // งานถูกยกเลิก (แอดมิน/ระบบ) ก่อนไรเดอร์รับของ → ออเดอร์กลับไปรอเรียกไรเดอร์ใหม่
                $order->rider_id = null;
                $event = 'rider_job_cancelled';
                break;
        }

        if ($event === null && ! $order->isDirty()) {
            $this->setRawAttributes($order->getAttributes(), true);

            return;
        }

        $order->appendHistory([
            'action' => 'rider_'.$job->status,
            'from' => $fromOrderStatus,
            'to' => $order->order_status,
            'by' => 'rider',
            'meta' => ['rider_job_id' => (int) $job->id, 'job_from' => $fromStatus],
        ]);
        $order->save();

        // ให้ instance ที่ผู้เรียกถืออยู่เห็นค่าล่าสุดด้วย
        $this->setRawAttributes($order->getAttributes(), true);

        if ($event) {
            try {
                app(\App\Services\FreshMarketOrderNotifier::class)->riderEvent($order, $event);
            } catch (\Throwable $e) {
                Log::warning('FreshMarket: แจ้งเตือนสถานะไรเดอร์ล้มเหลว', [
                    'order_id' => $order->id,
                    'event' => $event,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * hook เสริมของ RiderDispatchService: ออเดอร์นี้ยังเรียกไรเดอร์ได้หรือไม่ (ตรวจซ้ำหลังล็อกแถวออเดอร์)
     *
     * เรียกได้เฉพาะออเดอร์ส่งด้วยไรเดอร์ที่ร้านรับแล้วแต่ของยังไม่ออกจากร้าน หรือส่งไม่สำเร็จ (ให้แอดมินเรียกใหม่)
     * → กันสร้างงานให้ออเดอร์ที่ยกเลิก/ปิดไปแล้ว ระหว่างที่มีคำสั่งยกเลิกเข้ามาพร้อมกัน
     */
    public function riderCanDispatch(): bool
    {
        $statusOk = $this->delivery_type === 'rider' && in_array($this->order_status, [
            self::STATUS_ACCEPTED,
            self::STATUS_PREPARING,
            self::STATUS_READY,
            self::STATUS_DELIVERY_FAILED,
        ], true);

        // รอบแก้ 2 (B3/B4): งานเดิมเงินพักรอตัดสิน (ผู้ซื้อยืนยันรับของ/ร้องเรียนแล้ว) → ห้ามสร้างงานใหม่แทน
        return $statusOk && $this->riderHandoverHoldMessage() === null;
    }

    /**
     * hook เสริมของ RiderEarningService: เงินเก็บปลายทางที่ไรเดอร์ถือไว้ถูกหักเข้าระบบแล้ว (rider_jobs.cod_settled_at)
     *
     * อยู่ใน transaction เดียวกับการเคลียร์เงินไรเดอร์ → ระบบถือเงินค่าสินค้าไว้ (escrow held) รอปิดออเดอร์
     * idempotent: จ่ายแล้วไม่ทำซ้ำ · งานเก่าที่ถูกแทนแล้วไม่สนใจ
     */
    public function onRiderCodSettled(RiderJob $job): void
    {
        $order = static::whereKey($this->id)->lockForUpdate()->first();

        if (! $order || $order->payment_method !== 'cod' || $order->payment_status === 'paid') {
            if ($order) {
                $this->setRawAttributes($order->getAttributes(), true);
            }

            return;
        }

        if ($order->rider_job_id && (int) $order->rider_job_id !== (int) $job->id) {
            $this->setRawAttributes($order->getAttributes(), true);

            return;
        }

        // ออเดอร์ถูกยกเลิกไปก่อนไรเดอร์นำส่งเงิน → ไม่เปิดเป็นจ่ายแล้ว ให้แอดมินคืนเงินสดผู้ซื้อเอง
        if ($order->order_status === self::STATUS_CANCELLED) {
            Log::error('FreshMarket: COD settled for a cancelled order — admin must refund the buyer manually', [
                'order_id' => $order->id,
                'rider_job_id' => $job->id,
                'cod_amount' => (float) $job->cod_amount,
            ]);
            $this->setRawAttributes($order->getAttributes(), true);

            return;
        }

        $order->payment_status = 'paid';
        $order->escrow_status = 'held';
        $order->paid_at = $order->paid_at ?? now();
        $order->appendHistory([
            'action' => 'cod_settled',
            'from' => $order->order_status,
            'to' => $order->order_status,
            'by' => 'system',
            'meta' => ['rider_job_id' => (int) $job->id, 'cod_amount' => round((float) $job->cod_amount, 2)],
        ]);
        $order->save();

        $this->setRawAttributes($order->getAttributes(), true);
    }

    /**
     * ยอดเงินที่ผู้ซื้อถูกหักจาก wallet สำหรับออเดอร์นี้ (สุทธิ)
     */
    public function walletPaidAmount(): float
    {
        return round((float) DB::table('wallet_transactions')
            ->where('reference_type', \App\Services\FreshMarketService::REF_PAYMENT)
            ->where('reference_id', $this->id)
            ->where('user_id', $this->buyer_id)
            ->where('status', 'completed')
            ->sum('amount'), 2);
    }
}
