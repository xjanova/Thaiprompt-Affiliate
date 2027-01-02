<?php

namespace App\Models;

use App\Services\Escrow\EscrowService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * ServiceBooking Model - การจองบริการ
 *
 * ตารางหลักสำหรับเก็บข้อมูลการจองบริการทั้งหมด
 * รวมถึงระบบ notification, accept/reject, payment, tracking
 *
 * @property int $id
 * @property string $booking_number เลขที่จอง
 * @property int $user_id ลูกค้า
 * @property int|null $order_id คำสั่งซื้อร้านค้าที่งานนี้ไปรับของให้ (ส่งของด่วน)
 * @property int|null $service_id บริการเดี่ยว
 * @property int|null $package_id แพคเกจ
 * @property int|null $provider_id ผู้ให้บริการ
 * @property \Carbon\Carbon $scheduled_at วันเวลานัดหมาย
 * @property int $service_duration_minutes ระยะเวลาบริการ
 * @property float $base_price ราคาบริการ
 * @property float $distance_km ระยะทาง
 * @property float $distance_price ค่าเดินทาง
 * @property float $options_price ค่าออฟชั่น
 * @property float $subtotal รวมย่อย
 * @property float $tax_amount ภาษี
 * @property float $discount_amount ส่วนลด
 * @property float $total_amount ราคารวมสุทธิ
 * @property string|null $payment_method วิธีชำระเงิน
 * @property string $payment_status สถานะการชำระเงิน
 * @property int|null $payment_transaction_id รายการชำระเงิน
 * @property \Carbon\Carbon|null $provider_notified_at เวลาแจ้งเตือน provider
 * @property \Carbon\Carbon|null $provider_response_deadline deadline ตอบกลับ
 * @property \Carbon\Carbon|null $provider_viewed_at เวลาที่ดู
 * @property \Carbon\Carbon|null $provider_accepted_at เวลารับงาน
 * @property \Carbon\Carbon|null $provider_rejected_at เวลาปฏิเสธ
 * @property string|null $provider_rejected_reason เหตุผลปฏิเสธ
 * @property int|null $provider_response_minutes เวลาตอบกลับ (นาที)
 * @property string $status สถานะการจอง
 * @property string|null $customer_notes หมายเหตุลูกค้า
 * @property string|null $provider_notes หมายเหตุ provider
 * @property string|null $admin_notes หมายเหตุ admin
 * @property string|null $cancellation_reason เหตุผลยกเลิก
 * @property \Carbon\Carbon|null $cancelled_at เวลายกเลิก
 * @property string|null $cancelled_by ยกเลิกโดย
 * @property \Carbon\Carbon|null $confirmed_at เวลายืนยัน
 * @property \Carbon\Carbon|null $started_at เวลาเริ่ม
 * @property \Carbon\Carbon|null $completed_at เวลาเสร็จ
 * @property float $commission_amount คอมมิชชั่น MLM
 * @property float $platform_fee_percentage ค่าแพลตฟอร์ม (%)
 * @property float $platform_fee_amount ค่าแพลตฟอร์ม (บาท)
 * @property float $provider_pv_percentage ค่า PV (%)
 * @property float $provider_pv_amount ค่า PV (บาท)
 * @property float $provider_earnings รายได้สุทธิของ Provider
 * @property float $system_revenue รายได้รวมของระบบ
 * @property int|null $mlm_member_id สมาชิก MLM
 * @property array|null $metadata ข้อมูลเพิ่มเติม
 * @property int|null $category_id หมวดอาชีพที่เรียก
 * @property string|null $fee_model null = ราคาเต็มผ่านระบบ (รุ่นเดิม) · call_fee = ค่าธรรมเนียมเรียกอย่างเดียว
 * @property array|null $intake คำตอบตามอาชีพ (ดู TradeCatalog::buildIntake)
 * @property array|null $agreement ข้อเสนอราคา/เวลาล่าสุด
 * @property float|null $agreed_price ค่างานที่ตกลงกัน (จ่ายกันเอง ไม่ผ่านระบบ)
 * @property \Carbon\Carbon|null $search_started_at เริ่มหาผู้ให้บริการรอบล่าสุด
 */
class ServiceBooking extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'service_bookings';

    protected $fillable = [
        'booking_number',
        'user_id',
        'order_id',
        'service_id',
        'category_id',
        'fee_model',
        'package_id',
        'provider_id',
        'scheduled_at',
        'service_duration_minutes',
        'base_price',
        'distance_km',
        'distance_price',
        'options_price',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'payment_method',
        'payment_status',
        'payment_transaction_id',
        'provider_notified_at',
        'provider_response_deadline',
        'provider_viewed_at',
        'provider_accepted_at',
        'provider_rejected_at',
        'provider_rejected_reason',
        'provider_response_minutes',
        'status',
        'customer_notes',
        'provider_notes',
        'admin_notes',
        'cancellation_reason',
        'cancelled_at',
        'cancelled_by',
        'confirmed_at',
        'started_at',
        'completed_at',
        'commission_amount',
        'platform_fee_percentage',
        'platform_fee_amount',
        'provider_pv_percentage',
        'provider_pv_amount',
        'provider_earnings',
        'system_revenue',
        'mlm_member_id',
        'metadata',
        // เรียกบริการตามอาชีพ (คำตอบของลูกค้า · ข้อตกลงราคา/เวลา · เริ่มหาผู้ให้บริการรอบล่าสุด)
        'intake',
        'agreement',
        'agreed_price',
        'search_started_at',
        // User Live Location (สำหรับ real-time tracking)
        'user_live_latitude',
        'user_live_longitude',
        'user_location_updated_at',
        // รีวิวจากลูกค้า — เดิมไม่อยู่ใน fillable ทำให้ update() ของ storeReview/updateReview/deleteReview
        // ทิ้งค่าเงียบ ๆ (บันทึก/แก้/ลบรีวิวจากหน้าสมาชิกไม่เคยมีผล)
        'rating',
        'review',
        'rated_at',
    ];

    /**
     * คำตอบดิบมีข้อมูลที่ผู้ให้บริการเห็นได้หลังรับงานเท่านั้น (+ ที่เก็บรูป) → ส่งออกผ่าน BookingIntakePresenter ทางเดียว
     */
    protected $hidden = ['intake'];

    protected $casts = [
        'intake' => 'array',
        'agreement' => 'array',
        'agreed_price' => 'decimal:2',
        'search_started_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'service_duration_minutes' => 'integer',
        'base_price' => 'decimal:2',
        'distance_km' => 'decimal:2',
        'distance_price' => 'decimal:2',
        'options_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'platform_fee_percentage' => 'decimal:2',
        'platform_fee_amount' => 'decimal:2',
        'provider_pv_percentage' => 'decimal:2',
        'provider_pv_amount' => 'decimal:2',
        'provider_earnings' => 'decimal:2',
        'system_revenue' => 'decimal:2',
        'provider_notified_at' => 'datetime',
        'provider_response_deadline' => 'datetime',
        'provider_viewed_at' => 'datetime',
        'provider_accepted_at' => 'datetime',
        'provider_rejected_at' => 'datetime',
        'provider_response_minutes' => 'integer',
        'cancelled_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        // เวลารีวิว — ไม่มี cast ทำให้หน้า /user/service-reviews ล่ม (->format() บน string)
        'rated_at' => 'datetime',
        'metadata' => 'array',
        // User Live Location
        'user_live_latitude' => 'decimal:8',
        'user_live_longitude' => 'decimal:8',
        'user_location_updated_at' => 'datetime',
    ];

    // ===========================================
    // Lifecycle Hooks
    // ===========================================

    protected static function boot()
    {
        parent::boot();

        // สร้างเลขที่การจองอัตโนมัติ
        static::creating(function ($booking) {
            if (empty($booking->booking_number)) {
                $booking->booking_number = static::generateBookingNumber();
            }
        });

        // 📦 ส่งของด่วน: สถานะงานเปลี่ยน (ทุกทาง รวมแอดมินและระบบกันโกงที่เขียนสถานะตรง) → ปรับคำสั่งซื้อตามหลัง commit
        static::updated(function (ServiceBooking $booking) {
            if ($booking->order_id && $booking->wasChanged('status')) {
                $from = (string) $booking->getOriginal('status');
                $to = (string) $booking->status;
                DB::afterCommit(fn () => app(\App\Services\Shop\ExpressDeliveryService::class)->bookingChanged((int) $booking->id, $from, $to));
            }
        });
    }

    // ===========================================
    // Relationships
    // ===========================================

    /**
     * ลูกค้า
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * คำสั่งซื้อร้านค้าที่งานนี้ไปรับของให้ (ส่งของด่วน · งานเรียกช่างทั่วไป = null)
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /** งานที่ยังเดินอยู่ (ยังไม่จบ ไม่ถูกยกเลิก) */
    public function scopeLive($query)
    {
        return $query->whereNotIn('status', ['completed', 'cancelled']);
    }

    /**
     * 📦 งานส่งของด่วน: ร้านต้องสแกนรหัสรับของก่อน คนส่งจึงกด "รับของแล้ว" หรือ "ส่งของแล้ว" ได้
     *
     * @throws \Exception
     */
    protected function assertShopHandedOver(): void
    {
        if ($this->order_id && ($order = $this->order()->first()) && $order->store_picked_up_at === null) {
            throw new \Exception('ให้ร้านสแกนหรือกรอกรหัสรับของก่อน ระบบจะเปลี่ยนเป็นรับของแล้วให้เอง');
        }
    }

    /**
     * บริการ (ถ้าจองบริการเดี่ยว)
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    /**
     * หมวดอาชีพที่เรียก (การจองรุ่นเดิมไม่มี → ใช้หมวดของบริการ)
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    /**
     * แพคเกจ (ถ้าจองแพคเกจ)
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class, 'package_id');
    }

    /**
     * ผู้ให้บริการ
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    /**
     * รายการชำระเงิน
     */
    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id');
    }

    /**
     * สมาชิก MLM ที่ได้รับคอมมิชชั่น
     */
    public function mlmMember(): BelongsTo
    {
        return $this->belongsTo(MlmMember::class, 'mlm_member_id');
    }

    /**
     * รายการย่อยในการจอง
     */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceBookingItem::class, 'booking_id');
    }

    /**
     * ตำแหน่งที่อยู่การจอง
     */
    public function locations(): HasMany
    {
        return $this->hasMany(ServiceBookingLocation::class, 'booking_id');
    }

    /**
     * ประวัติการ tracking
     */
    public function trackings(): HasMany
    {
        return $this->hasMany(ServiceBookingTracking::class, 'booking_id');
    }

    /**
     * การแจ้งเตือน
     */
    public function notifications(): HasMany
    {
        return $this->hasMany(ServiceBookingNotification::class, 'booking_id');
    }

    /**
     * ประวัติการทำงาน (Audit trail)
     */
    public function actions(): HasMany
    {
        return $this->hasMany(ServiceBookingAction::class, 'booking_id');
    }

    /**
     * รีวิว (1 booking = 1 review)
     */
    public function review(): HasMany
    {
        return $this->hasMany(ServiceReview::class, 'booking_id');
    }

    // ===========================================
    // Scopes
    // ===========================================

    /**
     * Scope: กรองตามสถานะ
     */
    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope: การจองที่รอชำระเงิน
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope: การจองที่รอ provider รับงาน
     */
    public function scopeWaitingProvider($query)
    {
        return $query->whereIn('status', ['paid', 'notifying_provider', 'waiting_provider']);
    }

    /**
     * Scope: การจองที่ provider รับแล้ว
     */
    public function scopeAccepted($query)
    {
        return $query->where('status', 'provider_accepted');
    }

    /**
     * Scope: การจองที่กำลังดำเนินการ
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', [
            'provider_accepted',
            'provider_on_way',
            'in_progress',
        ]);
    }

    /**
     * Scope: การจองที่เสร็จสิ้นแล้ว
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope: การจองที่ยกเลิก
     */
    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    /**
     * Scope: การจองในวันที่กำหนด
     */
    public function scopeScheduledOn($query, $date)
    {
        return $query->whereDate('scheduled_at', $date);
    }

    // ===========================================
    // Methods - Booking Number
    // ===========================================

    /**
     * สร้างเลขที่การจอง
     */
    public static function generateBookingNumber(): string
    {
        $prefix = 'SB';
        $date = now()->format('Ymd');
        $lastBooking = static::whereDate('created_at', now())
            ->latest('id')
            ->first();

        $sequence = $lastBooking ? intval(substr($lastBooking->booking_number, -4)) + 1 : 1;

        return sprintf('%s-%s-%04d', $prefix, $date, $sequence);
    }

    // ===========================================
    // Methods - Status Management
    // ===========================================

    /**
     * อัพเดทสถานะ
     */
    public function updateStatus(string $newStatus, ?string $notes = null): void
    {
        $oldStatus = $this->status;
        $this->status = $newStatus;
        $this->save();

        // บันทึก action log
        $this->logAction('status_changed', [
            'from' => $oldStatus,
            'to' => $newStatus,
            'notes' => $notes,
        ]);
    }

    /**
     * ตรวจสอบว่าสามารถยกเลิกได้หรือไม่
     */
    /**
     * สถานะที่ผู้ให้บริการกด "เสร็จสิ้นบริการ" ได้ (audit F20)
     */
    public const COMPLETABLE_STATUSES = ['provider_accepted', 'provider_on_way', 'in_progress'];

    /**
     * จบงานได้ไหม: ต้องจ่ายเงินแล้ว และอยู่ระหว่างให้บริการ (ไม่ใช่ completed/cancelled/ยังไม่จ่าย)
     */
    public function canComplete(): bool
    {
        return $this->payment_status === 'paid'
            && in_array($this->status, self::COMPLETABLE_STATUSES, true);
    }

    /** จ่ายแค่ค่าธรรมเนียมเรียกบริการ ค่างานสองฝ่ายตกลงและจ่ายกันเอง */
    public const FEE_MODEL_CALL = 'call_fee';

    /** สถานะที่ผู้ให้บริการรับงานแล้วและยังไม่จบ (โทร แชต ตกลงราคาได้) */
    public const ACCEPTED_STATUSES = ['provider_accepted', 'provider_on_way', 'in_progress'];

    public function isCallFee(): bool
    {
        return $this->fee_model === self::FEE_MODEL_CALL;
    }

    /** ลูกค้าเลือก "เร็วที่สุด" (เวลานัดคือเวลาที่กดเรียก ไม่ใช่กำหนดที่เลยแล้ว) */
    public function isUrgentNow(): bool
    {
        return ($this->intake['urgency'] ?? null) === 'now';
    }

    public function isAccepted(): bool
    {
        return in_array($this->status, self::ACCEPTED_STATUSES, true);
    }

    /** ค่างานที่จ่ายผ่านแพลตฟอร์ม ก้อนที่ยังพักหรือจ่ายคนรับงานแล้ว (คืนเต็มจำนวนไปแล้ว = null) */
    public function jobPayment(): HasOne
    {
        return $this->hasOne(EscrowPayment::class, 'reference_id')
            ->where('kind', EscrowService::SERVICE_JOB)->whereNotNull('open_key');
    }

    /** หมวดของงาน (รุ่นใหม่เก็บเอง · รุ่นเดิมตามบริการ) */
    public function jobCategoryId(): ?int
    {
        return $this->category_id ? (int) $this->category_id : ($this->service?->category_id ? (int) $this->service->category_id : null);
    }

    /** แถวตำแหน่งที่ลูกค้าให้ไปทำงาน */
    public function customerSpot(): ?ServiceBookingLocation
    {
        return $this->locations->firstWhere('type', 'service_location');
    }

    // ที่อยู่/ผู้ติดต่อเก็บในตาราง locations — เดิมหน้าเว็บอ่านชื่อพวกนี้จากการจองตรง ๆ แล้วได้ค่าว่างตลอด
    public function getCustomerAddressAttribute(): ?string
    {
        return $this->customerSpot()?->address;
    }

    public function getCustomerLatitudeAttribute(): ?float
    {
        $lat = $this->customerSpot()?->latitude;

        return $lat !== null ? (float) $lat : null;
    }

    public function getCustomerLongitudeAttribute(): ?float
    {
        $lng = $this->customerSpot()?->longitude;

        return $lng !== null ? (float) $lng : null;
    }

    public function getContactNameAttribute(): ?string
    {
        return $this->customerSpot()?->contact_name;
    }

    public function getContactPhoneAttribute(): ?string
    {
        return $this->customerSpot()?->contact_phone;
    }

    /** ชื่อเรียกงานที่แสดงได้เสมอ (งานที่เรียกจากหมวดไม่มี service) */
    public function getDisplayNameAttribute(): string
    {
        return $this->service?->name ?? $this->category?->name ?? $this->package?->name ?? 'บริการ';
    }

    /** คำเรียกผู้ให้บริการของงานนี้ เช่น หมอนวด ครู ช่างแอร์ */
    public function getProviderWordAttribute(): string
    {
        return (string) ($this->intake['provider_word'] ?? 'ผู้ให้บริการ');
    }

    /**
     * ยกเลิกแล้วไม่คืนค่าธรรมเนียมไหม: ลูกค้าเป็นฝ่ายยกเลิกหลังมีคนรับงานแล้วเท่านั้น
     * (ยังไม่มีคนรับ / อีกฝ่ายไปไม่ได้ / ระบบหรือแอดมินยกเลิก = คืนเต็ม)
     */
    public function keepsCallFeeWhenCancelledBy(string $cancelledBy): bool
    {
        return $this->isCallFee()
            && in_array($cancelledBy, ['customer', 'user'], true)
            && $this->isAccepted();
    }

    /**
     * สถานะที่รอช่างตอบรับ (รับ/ปฏิเสธได้)
     */
    public const AWAITING_PROVIDER_STATUSES = ['notifying_provider', 'waiting_provider'];

    /**
     * สถานะที่ยังหาช่างอยู่ (จ่ายแล้วแต่ยังไม่มีช่างรับ) → ตัวหาช่างซ้ำทำงานกับสถานะเหล่านี้
     */
    public const SEARCHING_PROVIDER_STATUSES = ['paid', 'provider_rejected'];

    public function canCancel(): bool
    {
        // งานแบบค่าธรรมเนียมเรียก: อีกฝ่ายออกเดินทางแล้วก็ยังยกเลิกได้ (ไม่ได้ค่าธรรมเนียมคืน)
        if ($this->isCallFee() && $this->status === 'provider_on_way') {
            return true;
        }

        // 🐛 เดิมไม่มี provider_rejected → ช่างปฏิเสธแล้วลูกค้ายกเลิกเองไม่ได้ เงินค้างในระบบ
        return in_array($this->status, [
            'pending',
            'paid',
            'notifying_provider',
            'waiting_provider',
            'provider_accepted',
            'provider_rejected',
        ], true);
    }

    /**
     * ช่างกดรับ/ปฏิเสธงานนี้ได้ไหม
     */
    public function isAwaitingProvider(): bool
    {
        return in_array($this->status, self::AWAITING_PROVIDER_STATUSES, true);
    }

    /**
     * ยกเลิกการจอง
     */
    public function cancel(string $reason, string $cancelledBy = 'customer'): void
    {
        if (! $this->canCancel()) {
            throw new \Exception('ไม่สามารถยกเลิกการจองได้');
        }

        $this->update([
            'status' => 'cancelled',
            'cancellation_reason' => $reason,
            'cancelled_by' => $cancelledBy,
            'cancelled_at' => now(),
        ]);

        $this->logAction('cancelled', [
            'reason' => $reason,
            'cancelled_by' => $cancelledBy,
        ]);
    }

    // ===========================================
    // Methods - Provider Response
    // ===========================================

    /**
     * แจ้งเตือน provider
     */
    public function notifyProvider(ServiceProvider $provider, int $responseMinutes = 15): void
    {
        $this->update([
            'provider_id' => $provider->id,
            'provider_notified_at' => now(),
            'provider_response_deadline' => now()->addMinutes($responseMinutes),
            // เริ่มนับของคนใหม่ (เดิมค้างเวลาดู/รับของคนก่อนหน้า)
            'provider_viewed_at' => null,
            'provider_accepted_at' => null,
            'status' => 'notifying_provider',
        ]);

        $this->logAction('provider_notified', [
            'provider_id' => $provider->id,
            'deadline_minutes' => $responseMinutes,
        ]);
    }

    /**
     * Provider ดูการจอง
     */
    public function markAsViewed(): void
    {
        // 🐛 เดิมไม่เช็คสถานะ → ช่างที่รับงานผ่านแอป (ยังไม่เคยเปิดหน้า) เปิดดูทีหลัง สถานะถอยกลับเป็น waiting_provider
        if (! $this->provider_viewed_at && $this->status === 'notifying_provider') {
            $this->update([
                'provider_viewed_at' => now(),
                'status' => 'waiting_provider',
            ]);

            $this->logAction('provider_viewed');
        }
    }

    /**
     * ช่างใช้เวลาตอบกี่นาทีนับจากที่ระบบแจ้งงาน
     *
     * 🐛 (2027-01-02) เดิมเขียน now()->diffInMinutes(เวลาแจ้ง) ซึ่ง Carbon 3 คืนค่าติดลบ → เวลาตอบเฉลี่ยของช่างเพี้ยน
     */
    private function minutesSinceProviderNotified(): int
    {
        return $this->provider_notified_at
            ? max(0, (int) round($this->provider_notified_at->diffInMinutes(now())))
            : 0;
    }

    /**
     * Provider รับงาน
     */
    public function acceptByProvider(?string $notes = null): void
    {
        // 🛡️ state guard: รับได้เฉพาะงานที่รอช่างตอบ (เดิมรับงานที่ยกเลิก/จบไปแล้วได้ → สถานะงานย้อนกลับมาเปิด)
        if (! $this->isAwaitingProvider()) {
            throw new \Exception('งานนี้ไม่อยู่ในสถานะที่รับได้แล้ว ('.$this->status_text.')');
        }

        $responseMinutes = $this->minutesSinceProviderNotified();

        $this->update([
            'provider_accepted_at' => now(),
            'provider_response_minutes' => $responseMinutes,
            'status' => 'provider_accepted',
            'provider_notes' => $notes,
        ]);

        // อัพเดทสถิติ provider
        if ($this->provider) {
            $this->provider->incrementAccepted();
            $this->provider->updateAverageResponseTime($responseMinutes);
        }

        $this->logAction('provider_accepted', [
            'response_minutes' => $responseMinutes,
            'notes' => $notes,
        ]);
    }

    /**
     * Provider ปฏิเสธงาน
     *
     * @param  bool  $offShift  ไม่ตอบเพราะอยู่นอกเวลาทำงาน → ไม่นับเสียอัตรารับงาน และส่งงานนี้ให้อีกครั้งได้เมื่อเข้างาน
     */
    public function rejectByProvider(string $reason, bool $offShift = false): void
    {
        if (! $this->isAwaitingProvider()) {
            throw new \Exception('งานนี้ไม่อยู่ในสถานะที่ปฏิเสธได้แล้ว ('.$this->status_text.')');
        }

        $responseMinutes = $this->minutesSinceProviderNotified();

        $this->update([
            'provider_rejected_at' => now(),
            'provider_rejected_reason' => $reason,
            'provider_response_minutes' => $responseMinutes,
            'status' => 'provider_rejected',
        ]);

        // อัพเดทสถิติ provider
        if ($this->provider && ! $offShift) {
            $this->provider->incrementRejected();
        }

        $this->logAction('provider_rejected', [
            'reason' => $reason,
            'response_minutes' => $responseMinutes,
        ] + ($offShift ? ['off_shift' => true] : []));
    }

    /**
     * ตรวจสอบว่า provider ตอบกลับทันเวลาหรือไม่
     */
    public function isProviderResponseOnTime(): bool
    {
        if (! $this->provider_response_deadline) {
            return true;
        }

        $responseTime = $this->provider_accepted_at ?? $this->provider_rejected_at;

        if (! $responseTime) {
            return false;
        }

        return $responseTime->lte($this->provider_response_deadline);
    }

    // ===========================================
    // Methods - Service Lifecycle
    // ===========================================

    /**
     * เริ่มเดินทาง
     */
    public function startJourney(): void
    {
        if ($this->status !== 'provider_accepted' || $this->payment_status !== 'paid') {
            throw new \Exception('เริ่มเดินทางได้เฉพาะงานที่รับแล้วและลูกค้าชำระเงินแล้ว');
        }

        $this->updateStatus('provider_on_way');
        $this->logAction('journey_started');
    }

    /**
     * เริ่มให้บริการ
     */
    public function startService(): void
    {
        if (! in_array($this->status, ['provider_accepted', 'provider_on_way'], true) || $this->payment_status !== 'paid') {
            throw new \Exception('เริ่มงานได้เฉพาะงานที่รับแล้วและลูกค้าชำระเงินแล้ว');
        }
        $this->assertShopHandedOver();

        $this->update([
            'status' => 'in_progress',
            'started_at' => now(),
        ]);

        $this->logAction('service_started');
    }

    /**
     * เสร็จสิ้นบริการ
     */
    public function completeService(): void
    {
        // 🛡️ F20: state guard — จบงานได้เฉพาะงานที่จ่ายเงินแล้วและยังทำอยู่ (เดิมไม่เช็ค → จบงานซ้ำจ่ายเงิน 2 รอบ)
        if (! $this->canComplete()) {
            throw new \Exception($this->payment_status !== 'paid'
                ? 'การจองนี้ยังไม่ได้ชำระเงิน จบงานไม่ได้'
                : 'การจองนี้อยู่ในสถานะที่จบงานไม่ได้ ('.$this->status.')');
        }
        $this->assertShopHandedOver();

        $this->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        // อัพเดทสถิติ provider
        if ($this->provider) {
            $this->provider->increment('total_bookings');
        }

        $this->logAction('service_completed');
    }

    // ===========================================
    // Methods - Payment
    // ===========================================

    /**
     * ชำระเงิน
     */
    public function markAsPaid(PaymentTransaction $transaction): void
    {
        $this->update([
            'payment_status' => 'paid',
            'payment_transaction_id' => $transaction->id,
            'status' => 'paid',
        ]);

        $this->logAction('payment_completed', [
            'transaction_id' => $transaction->id,
        ]);
    }

    /**
     * คืนเงิน
     */
    public function refund(): void
    {
        $this->update([
            'payment_status' => 'refunded',
        ]);

        $this->logAction('payment_refunded');
    }

    // ===========================================
    // Methods - Price Calculation
    // ===========================================

    /**
     * คำนวณราคารวม
     */
    public function calculateTotalPrice(): void
    {
        $this->subtotal = $this->base_price + $this->distance_price + $this->options_price;
        $this->tax_amount = $this->subtotal * 0.07; // VAT 7%
        $this->total_amount = $this->subtotal + $this->tax_amount - $this->discount_amount;
        $this->save();
    }

    /**
     * คำนวณค่าธรรมเนียมทั้งหมด (Platform Fee + PV + Provider Earnings)
     *
     * ใช้ค่าจากบริการเป็น snapshot ณ เวลาจอง
     */
    public function calculateFees(): void
    {
        // คำนวณค่า Platform Fee
        $this->platform_fee_amount = $this->total_amount * ($this->platform_fee_percentage / 100);

        // คำนวณค่า Provider PV
        $this->provider_pv_amount = $this->total_amount * ($this->provider_pv_percentage / 100);

        // คำนวณรายได้สุทธิของ Provider
        $this->provider_earnings = $this->total_amount - $this->platform_fee_amount - $this->provider_pv_amount;

        // คำนวณรายได้รวมของระบบ
        $this->system_revenue = $this->platform_fee_amount + $this->provider_pv_amount;

        $this->save();
    }

    /**
     * คำนวณทั้งหมด (ราคา + ค่าธรรมเนียม)
     */
    public function calculateAll(): void
    {
        $this->calculateTotalPrice();
        $this->calculateFees();
    }

    /**
     * ได้ข้อมูลสรุปค่าธรรมเนียม
     */
    public function getFeeBreakdown(): array
    {
        return [
            'total_amount' => (float) $this->total_amount,
            'platform_fee' => [
                'percentage' => (float) $this->platform_fee_percentage,
                'amount' => (float) $this->platform_fee_amount,
            ],
            'provider_pv' => [
                'percentage' => (float) $this->provider_pv_percentage,
                'amount' => (float) $this->provider_pv_amount,
            ],
            'provider_earnings' => (float) $this->provider_earnings,
            'system_revenue' => (float) $this->system_revenue,
            'provider_percentage' => 100 - $this->platform_fee_percentage - $this->provider_pv_percentage,
        ];
    }

    // ===========================================
    // Methods - Audit Trail
    // ===========================================

    /**
     * บันทึก action log
     *
     * public — ServiceBookingService เรียกจากภายนอก (createBooking / processPayment)
     * เดิมเป็น protected → เรียกจากบริการแล้วโยน BadMethodCallException ทำให้สร้างการจองไม่สำเร็จ
     */
    public function logAction(string $action, array $data = []): void
    {
        // ชื่อ action ในโค้ด → ค่า enum ของตาราง service_booking_actions (ชื่อเดิมเก็บไว้ใน metadata.action)
        $enum = match ($action) {
            'created' => 'created',
            'payment_completed' => 'paid',
            'payment_refunded' => 'refunded',
            'cancelled' => 'cancelled',
            'provider_notified' => 'notified',
            'provider_viewed' => 'viewed',
            'provider_accepted' => 'accepted',
            'provider_rejected' => 'rejected',
            'provider_withdrew' => 'rejected',
            'journey_started' => 'on_way',
            'service_started' => 'started',
            'service_completed' => 'completed',
            default => 'updated',
        };

        // บันทึกประวัติไม่สำเร็จต้องไม่ทำให้การจอง/การจ่ายเงินล้ม (เดิมเขียนคอลัมน์ data ที่ไม่มีอยู่จริง)
        try {
            ServiceBookingAction::create([
                'booking_id' => $this->id,
                'action' => $enum,
                'from_status' => $this->getOriginal('status'),
                'to_status' => $this->status,
                'metadata' => array_merge(['action' => $action], $data),
                'user_id' => auth()->id(),
                // ใช้ตัดช่างที่ปฏิเสธ/ไม่ตอบงานนี้ออกจากรอบหาช่างถัดไป
                'provider_id' => $data['provider_id'] ?? $this->provider_id,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('ServiceBooking: บันทึกประวัติไม่สำเร็จ', [
                'booking_id' => $this->id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ===========================================
    // Accessors
    // ===========================================

    /**
     * สถานะเป็นภาษาไทย
     */
    public function getStatusTextAttribute(): string
    {
        if ($this->isCallFee()) {
            $who = $this->provider_word;
            $text = match ($this->status) {
                'pending' => 'รอจ่ายค่าธรรมเนียม',
                'paid', 'provider_rejected' => "กำลังหา{$who}",
                'notifying_provider', 'waiting_provider' => "รอ{$who}ตอบรับ",
                'provider_accepted' => "{$who}รับงานแล้ว",
                'provider_on_way' => "{$who}กำลังเดินทาง",
                'in_progress' => 'กำลังทำงาน',
                default => null,
            };
            if ($text !== null) {
                return $text;
            }
        }

        return match ($this->status) {
            'pending' => 'รอชำระเงิน',
            'paid' => 'ชำระเงินแล้ว',
            'notifying_provider' => 'กำลังแจ้งเตือนผู้ให้บริการ',
            'waiting_provider' => 'รอผู้ให้บริการตอบกลับ',
            'provider_accepted' => 'ผู้ให้บริการรับงาน',
            'provider_rejected' => 'ผู้ให้บริการปฏิเสธ',
            'provider_on_way' => 'กำลังเดินทาง',
            'in_progress' => 'กำลังให้บริการ',
            'completed' => 'เสร็จสิ้น',
            'cancelled' => 'ยกเลิก',
            default => 'ไม่ทราบสถานะ',
        };
    }

    /**
     * สถานะเป็นภาษาไทย — ชื่อเมธอดที่หน้าการจองและหน้าข้อพิพาทเรียกใช้
     */
    public function getStatusLabel(): string
    {
        return $this->status_text;
    }

    /**
     * เวลานัดหมายในรูปแบบที่อ่านง่าย
     */
    public function getScheduledAtFormattedAttribute(): string
    {
        return $this->isUrgentNow() ? 'เร็วที่สุด' : $this->scheduled_at->format('d/m/Y H:i');
    }
}
