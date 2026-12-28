<?php

namespace App\Models;

use App\Contracts\RiderDeliverable;
use App\Exceptions\RiderJobException;
use App\Services\DeliveryFeeCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * RiderJob Model
 *
 * งานรับ-ส่งของของไรเดอร์ 1 งาน ผูกกับออเดอร์ต้นทางผ่าน source (morph → RiderDeliverable)
 *
 * วงจรชีวิตงาน (ห้ามเปลี่ยนสถานะเองตรงๆ — ใช้ App\Services\RiderJobService เท่านั้น):
 *   pending → accepted → (picking_up) → picked_up → (delivering) → delivered → completed
 *   pending/accepted/picking_up → cancelled
 *   accepted/picking_up → pending (ไรเดอร์คืนงานก่อนรับของ)
 *   picked_up/delivering → failed (ส่งไม่สำเร็จ ต้องให้แอดมินจัดการคืนของ)
 *   (ไรเดอร์รอบ 2) งาน handover_required: สแกนครบสองฝ่าย → delivered → completed ในคำขอเดียว
 *     ผู้ซื้อไม่สแกน → รูปรอบ 1 + รอ + รูปรอบ 2 → awaiting_release (ไรเดอร์ว่างรับงานใหม่ได้)
 *     → completed (ปลดเงินอัตโนมัติ/แอดมินปล่อย) หรือ failed (แอดมินคืนเงินผู้ซื้อ)
 *
 * @property int $id
 * @property string $job_number
 * @property int|null $rider_id
 * @property string $job_type
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string $status
 * @property string $total_fee
 * @property string $rider_earnings
 * @property string $platform_fee
 * @property string $cod_amount
 * @property string|null $dispatch_type broadcast|cascade|manual_needed (ข้อมูลเก่า: auto)
 */
class RiderJob extends Model
{
    use SoftDeletes;

    /**
     * สถานะที่ไรเดอร์กำลังทำงานอยู่ (นับเป็น "งานค้าง" — 1 ไรเดอร์มีได้ครั้งละ 1 งาน)
     */
    public const ACTIVE_STATUSES = ['accepted', 'picking_up', 'picked_up', 'delivering'];

    /**
     * สถานะจบงาน (เปลี่ยนต่อไม่ได้แล้ว)
     */
    public const TERMINAL_STATUSES = ['completed', 'cancelled', 'failed'];

    /**
     * (ไรเดอร์รอบ 2) ไรเดอร์วางของไว้ที่จุดส่งแล้ว (ถ่ายรูปครบ 2 รอบ) รอปลดเงินอัตโนมัติ/แอดมินตัดสิน
     * ไม่ใช่สถานะ "กำลังทำงาน" — ไรเดอร์รับงานใหม่ได้ทันที · ไม่ใช่สถานะจบ — เงินยังไม่ถูกแบ่ง
     */
    public const STATUS_AWAITING_RELEASE = 'awaiting_release';

    /**
     * การเปลี่ยนสถานะที่อนุญาต (state machine เดียวของระบบ)
     *
     * @var array<string, array<int, string>>
     */
    public const TRANSITIONS = [
        'pending' => ['accepted', 'cancelled'],
        'accepted' => ['picking_up', 'picked_up', 'pending', 'cancelled'],
        'picking_up' => ['picked_up', 'pending', 'cancelled'],
        'picked_up' => ['delivering', 'delivered', 'failed', self::STATUS_AWAITING_RELEASE],
        'delivering' => ['delivered', 'failed', self::STATUS_AWAITING_RELEASE],
        self::STATUS_AWAITING_RELEASE => ['completed', 'failed'],
        'delivered' => ['completed'],
        'completed' => [],
        'cancelled' => [],
        'failed' => [],
    ];

    /**
     * รหัสเหตุผล "ส่งไม่สำเร็จ" ที่ไรเดอร์เลือกได้
     *
     * @var array<string, string>
     */
    public const FAILURE_REASONS = [
        'customer_unreachable' => 'ติดต่อลูกค้าไม่ได้',
        'wrong_address' => 'ที่อยู่ไม่ถูกต้อง',
        'customer_refused' => 'ลูกค้าปฏิเสธรับของ',
        'item_damaged' => 'สินค้าเสียหาย',
        'other' => 'อื่นๆ',
        // ใช้ภายในระบบ (ไรเดอร์เลือกเองไม่ได้)
        'order_cancelled' => 'ออเดอร์ถูกยกเลิกระหว่างจัดส่ง',
        'admin_intervention' => 'แอดมินปิดงาน',
    ];

    /**
     * เหตุผลที่ไรเดอร์เลือกเองได้ผ่านแอป
     */
    public const RIDER_FAILURE_REASONS = ['customer_unreachable', 'wrong_address', 'customer_refused', 'item_damaged', 'other'];

    /**
     * 🛵 งานล้มเพราะฝั่งลูกค้า (ตามที่ไรเดอร์แจ้ง) → หักค่าวิ่งครึ่งหนึ่งจากเงินคืนลูกค้าได้ เมื่อหลักฐานครบหรือแอดมินอนุมัติ
     *    สาเหตุอื่น → แพลตฟอร์มจ่ายได้เฉพาะที่แอดมินอนุมัติ (2026-12-27 App\Services\Rider\FailureReviewService)
     */
    public const CUSTOMER_FAULT_REASONS = ['customer_unreachable', 'wrong_address', 'customer_refused'];

    /**
     * ค่าวิ่งครึ่งหนึ่งของงานที่ล้มหลังรับของแล้ว (ไม่รวมโบนัสจากร้าน) — งานอื่น = 0
     */
    public function failedHalfFee(): float
    {
        if ($this->status !== 'failed' || $this->picked_up_at === null || ! $this->rider_id) {
            return 0.0;
        }

        return round(max(0.0, (float) $this->rider_earnings) / 2, 2);
    }

    /**
     * ค่าวิ่งครึ่งหนึ่งที่เข้ากระเป๋าไรเดอร์แล้วจริงของงานนี้ (อ่านจากรายการกระเป๋า ไม่ใช่ยอดคำนวณ)
     *
     * งานที่ภายหลังปิดเป็นส่งสำเร็จ = 0 (เงินครึ่งนั้นรวมอยู่ในรายได้เต็มของงานแล้ว)
     */
    public function failedHalfFeePaid(): float
    {
        if ($this->status !== 'failed' || $this->picked_up_at === null || ! $this->rider_id) {
            return 0.0;
        }

        return app(\App\Services\RiderEarningService::class)->failedHalfPaid($this);
    }

    /**
     * งานล้มเพราะฝั่งลูกค้า (ติดต่อไม่ได้/ที่อยู่ผิด/ปฏิเสธรับ)
     */
    public function failedByCustomer(): bool
    {
        return in_array((string) $this->failure_reason, self::CUSTOMER_FAULT_REASONS, true);
    }

    /**
     * ชื่อตาราง
     *
     * @var string
     */
    protected $table = 'rider_jobs';

    /**
     * Fields ที่สามารถ mass assign ได้
     *
     * @var array<string>
     */
    protected $fillable = [
        'handover_required',  // ไรเดอร์รอบ 2
        'shop_bonus',  // ไรเดอร์รอบ 2
        'distance_source',  // ไรเดอร์รอบ 2
        'route_polyline',  // ไรเดอร์รอบ 2
        'preferred_rider_id',  // ไรเดอร์รอบ 2
        'preferred_until',  // ไรเดอร์รอบ 2
        'preferred_by_user_id',  // ไรเดอร์รอบ 2
        'preferred_by_role',  // buyer = ผู้ซื้อล็อกด้วยหัวใจ · store = ร้านเลือกไรเดอร์เอง (2026-12-19)
        'job_number',
        'rider_id',
        'job_type',
        'source_type',
        'source_id',
        'title',
        'description',
        'pickup_address',
        'pickup_latitude',
        'pickup_longitude',
        'pickup_contact_name',
        'pickup_contact_phone',
        'pickup_notes',
        'delivery_address',
        'delivery_latitude',
        'delivery_longitude',
        'delivery_contact_name',
        'delivery_contact_phone',
        'delivery_notes',
        'delivery_area',
        'distance_km',
        'estimated_duration_minutes',
        'base_fee',
        'distance_fee',
        'extra_fee',
        'total_fee',
        'rider_earnings',
        'platform_fee',
        'cod_amount',
        'cod_collected_at',
        'cod_settled_at',
        'earnings_settled_at',
        'status',
        'cancellation_reason',
        'cancelled_by',
        'accepted_at',
        'picked_up_at',
        'delivered_at',
        'delivered_latitude',
        'delivered_longitude',
        'completed_at',
        'cancelled_at',
        'failed_at',
        'failure_reason',
        'failure_note',
        'failure_proof_image',
        'failure_gps_far',
        'release_count',
        'customer_id',
        'pickup_proof_image',
        'delivery_proof_image',
        'signature_image',
        'customer_rating',
        'customer_review',
        'tracking_token',
        'tracking_expires_at',
        'gps_active',
        'gps_lost_at',
        'gps_warning_count',
        'buyer_line_user_id',
        'customer_share_location',
        'customer_last_latitude',
        'customer_last_longitude',
        'customer_location_at',
        'dispatch_type',
        'dispatch_attempts',
        'current_offer_rider_id',
        'offer_expires_at',
        'offer_sent_at',
        'candidate_riders',
        'dispatch_radius_km',
        'dispatch_round',
        'last_dispatched_at',
        'search_started_at',  // กติกาตัดเวลา 2026-10-13
        'gps_lost_alerted_at',  // กติกาตัดเวลา 2026-10-13
        'package_size',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'bonus_raised_at',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'bonus_raise_count',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'boost_nudged_at',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'pickup_secret',  // สแกนรับของที่ร้าน 2026-12-17
        'pickup_code_attempts',  // สแกนรับของที่ร้าน 2026-12-17
        'pickup_code_locked_until',  // สแกนรับของที่ร้าน 2026-12-17
        'pickup_method',  // สแกนรับของที่ร้าน 2026-12-17
        'pickup_distance_m',  // สแกนรับของที่ร้าน 2026-12-17
        'package_weight_kg',  // น้ำหนักของ 2026-12-20
        'cargo',  // รายการของ + ป้ายของหนัก (ไรเดอร์เห็นก่อนรับงาน) 2026-12-20
    ];

    /**
     * ห้ามส่งออกตอน serialize (toArray/toJson) — กุญแจลับใช้เซ็น QR รับของของร้าน
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'pickup_secret',
    ];

    /**
     * Casts
     *
     * @var array<string, string>
     */
    protected $casts = [
        'handover_required' => 'boolean',  // ไรเดอร์รอบ 2
        'shop_bonus' => 'decimal:2',  // ไรเดอร์รอบ 2
        'carry_fee' => 'decimal:2',  // ค่าหิ้วสุทธิของงานฝากซื้อ (BrandErrandService เขียนเท่านั้น)
        'preferred_until' => 'datetime',  // ไรเดอร์รอบ 2
        'pickup_latitude' => 'decimal:8',
        'pickup_longitude' => 'decimal:8',
        'delivery_latitude' => 'decimal:8',
        'delivery_longitude' => 'decimal:8',
        'delivered_latitude' => 'decimal:8',
        'delivered_longitude' => 'decimal:8',
        'customer_last_latitude' => 'decimal:8',
        'customer_last_longitude' => 'decimal:8',
        'distance_km' => 'decimal:2',
        'base_fee' => 'decimal:2',
        'distance_fee' => 'decimal:2',
        'extra_fee' => 'decimal:2',
        'total_fee' => 'decimal:2',
        'rider_earnings' => 'decimal:2',
        'platform_fee' => 'decimal:2',
        'cod_amount' => 'decimal:2',
        'dispatch_radius_km' => 'decimal:2',
        'dispatch_round' => 'integer',
        'release_count' => 'integer',
        'accepted_at' => 'datetime',
        'picked_up_at' => 'datetime',
        'delivered_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'failed_at' => 'datetime',
        'failure_gps_far' => 'boolean',
        'failure_evidence' => 'array',
        'failure_customer_fault' => 'boolean',
        'failure_reviewed_at' => 'datetime',
        'failure_return_at' => 'datetime',
        'cod_collected_at' => 'datetime',
        'cod_settled_at' => 'datetime',
        'earnings_settled_at' => 'datetime',
        'last_dispatched_at' => 'datetime',
        'customer_location_at' => 'datetime',
        'customer_share_location' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        'tracking_expires_at' => 'datetime',
        'gps_active' => 'boolean',
        'gps_lost_at' => 'datetime',
        'gps_warning_count' => 'integer',
        'dispatch_attempts' => 'array',
        'candidate_riders' => 'array',
        'bonus_raised_at' => 'datetime',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'bonus_raise_count' => 'integer',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'boost_nudged_at' => 'datetime',  // ขนาดของ + โบนัสร้าน 2026-12-16
        'offer_expires_at' => 'datetime',
        'offer_sent_at' => 'datetime',
        'search_started_at' => 'datetime',
        'gps_lost_alerted_at' => 'datetime',
        'pickup_code_attempts' => 'integer',  // สแกนรับของที่ร้าน
        'pickup_code_locked_until' => 'datetime',  // สแกนรับของที่ร้าน
        'pickup_distance_m' => 'integer',  // สแกนรับของที่ร้าน
        'package_weight_kg' => 'decimal:2',  // น้ำหนักของ 2026-12-20
        'cargo' => 'array',  // รายการของ 2026-12-20
    ];

    /**
     * ค่าเริ่มต้น
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'base_fee' => 0,
        'distance_fee' => 0,
        'extra_fee' => 0,
        'total_fee' => 0,
        'rider_earnings' => 0,
        'platform_fee' => 0,
        'cod_amount' => 0,
        'release_count' => 0,
        'dispatch_round' => 0,
        'customer_share_location' => false,
    ];

    // =====================================================
    // Boot
    // =====================================================

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        // สร้างเลขที่งานอัตโนมัติ
        static::creating(function ($job) {
            if (empty($job->job_number)) {
                $job->job_number = self::generateJobNumber();
            }

            // ไรเดอร์รอบ 2: งานใหม่ยังไม่ตัดสินเรื่องสแกนส่งมอบ (false ไว้ก่อน)
            // การ "ต้องสแกนส่งมอบ" ตัดสินตอนไรเดอร์กดรับงาน/แอดมินมอบหมาย (handoverRequiredOnAccept)
            // ตามค่าตั้ง rider.handover_enabled ณ ตอนนั้น — ผู้สร้างระบุค่าเองได้ (เทสต์/ย้ายข้อมูล)
            if (! array_key_exists('handover_required', $job->getAttributes())) {
                $job->handover_required = false;
            }

            // กติกาตัดเวลา (2026-10-13): งานที่เกิดมาเป็น "รอไรเดอร์" เริ่มจับเวลาหาไรเดอร์ตั้งแต่ตอนสร้าง
            if (($job->status ?? 'pending') === 'pending' && empty($job->search_started_at)) {
                $job->search_started_at = now();
            }
        });
    }

    /**
     * เปิดระบบสแกนส่งมอบอยู่หรือไม่ (rider.handover_enabled · อ่านค่าตั้งไม่ได้ = ใช้ค่าเริ่มต้นของระบบ)
     *
     * (ดู handoverRequiredOnAccept)
     */
    public static function handoverEnabledForNewJobs(): bool
    {
        try {
            return app(DeliveryFeeCalculator::class)->boolSetting('rider.handover_enabled');
        } catch (\Throwable) {
            return (bool) (DeliveryFeeCalculator::DEFAULTS['rider.handover_enabled'] ?? false);
        }
    }

    /**
     * ตอนไรเดอร์กดรับงาน/แอดมินมอบหมายงานที่ยังรอไรเดอร์: งานนี้ต้องสแกนส่งมอบหรือไม่
     *
     * (2026-10-13) ต้องสแกนส่งมอบเสมอเมื่อ:
     *   1. เปิด rider.handover_enabled
     *   2. งานมีออเดอร์ต้นทางที่ส่งของได้ (deliverableSource)
     *
     * เลิกดู build แอปของผู้ซื้อ/ไรเดอร์แล้ว — เดิมรับจากหน้าเว็บ/LINE/แอปเก่า/ไม่ส่ง header = ปุ่มส่งของแบบเดิม
     * (รูปอะไรก็ได้ ไม่เช็คพิกัด ไรเดอร์ได้เงินทันที ผู้ซื้อร้องเรียนไม่ได้) ⇒ ตอนนี้ไรเดอร์รับงานได้ผ่านแอปเท่านั้น
     * ผู้ซื้อที่สั่งจากเว็บ/LINE (ไม่มีแอป) ยังส่งมอบได้ด้วยทางสำรองรูป 2 รอบ + ปลดเงินอัตโนมัติ (HandoverService::releaseDue)
     */
    public function handoverRequiredOnAccept(): bool
    {
        if (! $this->deliverableSource() instanceof Model) {
            return false;
        }

        return self::handoverEnabledForNewJobs();
    }

    /**
     * เปิดบังคับ "สแกนรับของที่ร้าน" อยู่หรือไม่ (rider.pickup_scan_required · อ่านค่าตั้งไม่ได้ = ใช้ค่าเริ่มต้นของระบบ)
     */
    public static function pickupScanEnabled(): bool
    {
        try {
            return app(DeliveryFeeCalculator::class)->boolSetting('rider.pickup_scan_required');
        } catch (\Throwable) {
            return (bool) (DeliveryFeeCalculator::DEFAULTS['rider.pickup_scan_required'] ?? false);
        }
    }

    /**
     * งานนี้ต้องให้ไรเดอร์สแกน QR/กรอกรหัสของร้านเพื่อรับของหรือไม่ (2026-12-17)
     *
     * ต้องสแกนเมื่อ: เปิด rider.pickup_scan_required + งานมีออเดอร์ต้นทาง (ร้านค้า/ตลาดไทยพร้อม) ที่มีร้านแสดง QR ให้ได้
     * งานที่ไม่มีออเดอร์ต้นทาง = ปุ่ม "รับของแล้ว" แบบเดิม
     *
     * เช็ค source_type ก่อนแตะค่าตั้ง/ฐานข้อมูล (งานไม่มีออเดอร์ไม่ต้อง query อะไรเลย)
     */
    public function pickupScanRequired(): bool
    {
        if (! $this->source_type || ! $this->source_id) {
            return false;
        }

        if (! self::pickupScanEnabled()) {
            return false;
        }

        $source = $this->deliverableSource();

        // ต้นทางที่ไม่มีร้านในระบบให้แสดง QR (เช่น ฝากซื้อจากสาขาแบรนด์) ใช้ปุ่ม + รูปใบเสร็จแทน
        if ($source && method_exists($source, 'riderSkipsPickupScan') && $source->riderSkipsPickupScan()) {
            return false;
        }

        return $source instanceof Model;
    }

    /**
     * สร้างเลขที่งาน JOB + yymmdd + เลขสุ่ม 6 หลัก
     *
     * เดิมใช้ "เลขล่าสุดของวัน + 1" → ชนกันเมื่อสร้างพร้อมกันหรือมีแถวที่ถูก soft-delete
     * ตอนนี้สุ่มแล้วเช็ครวมแถวที่ลบแล้ว (withTrashed) + unique index กันชนซ้ำอีกชั้น
     */
    public static function generateJobNumber(): string
    {
        $date = now()->format('ymd');

        for ($i = 0; $i < 8; $i++) {
            $candidate = 'JOB'.$date.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            if (! static::withTrashed()->where('job_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'JOB'.$date.strtoupper(Str::random(8));
    }

    // =====================================================
    // ภาระเงินเก็บปลายทาง (COD) ของไรเดอร์
    // =====================================================

    /**
     * ยอดที่ต้องกันไว้ในวอลเลตของผู้ใช้ (ในฐานะไรเดอร์) สำหรับนำส่งเงิน COD
     *
     * = Σ codCreditRequired() ของงาน COD ที่ยังไม่เคลียร์เงิน ทั้งงานที่ยังวิ่งอยู่ (accepted → delivered)
     *   และงานที่ส่งเสร็จแล้วแต่หักวอลเลตไม่ได้ (completed, cod_settled_at IS NULL)
     * ใช้กันถอน/โอนเงินออกระหว่างที่ไรเดอร์ถือเงินสดของลูกค้า — 0 = ไม่มีภาระ (ผู้ใช้ทั่วไปได้ 0 เสมอ)
     * สูตรต่องานเดียวกับตอนรับงาน/เสนองาน/รายการงาน และตอนหักเงินจริง (RiderEarningService::settle)
     */
    public static function codReserveForUser(int $userId): float
    {
        $riderIds = Rider::withTrashed()->where('user_id', $userId)->pluck('id');

        if ($riderIds->isEmpty()) {
            return 0.0;
        }

        $rows = static::query()
            ->whereIn('rider_id', $riderIds->all())
            ->where('cod_amount', '>', 0)
            ->whereNull('cod_settled_at')
            ->whereIn('status', array_merge(self::ACTIVE_STATUSES, ['delivered', 'completed']))
            ->get(['id', 'cod_amount', 'rider_earnings', 'shop_bonus', 'source_type', 'source_id']);

        return round((float) $rows->sum(fn (self $job) => $job->codCreditRequired()), 2);
    }

    /**
     * ไรเดอร์มีงาน COD ที่ส่งเสร็จแล้วแต่ยังนำส่งเงินเข้าระบบไม่ได้หรือไม่
     */
    public static function riderHasUnsettledCod(int $riderId): bool
    {
        return static::ridersWithUnsettledCod([$riderId]) !== [];
    }

    /**
     * ไรเดอร์ในรายการที่มีงาน COD ส่งเสร็จแล้วแต่ยังนำส่งเงินไม่ได้ (ค้นครั้งเดียวสำหรับหลายคน — ใช้ตอนเสนองาน)
     *
     * @param  array<int, int>  $riderIds
     * @return array<int, int> rider_id ที่ติดค้าง
     */
    public static function ridersWithUnsettledCod(array $riderIds): array
    {
        $riderIds = array_values(array_unique(array_map('intval', $riderIds)));
        if ($riderIds === []) {
            return [];
        }

        return static::query()
            ->whereIn('rider_id', $riderIds)
            ->where('status', 'completed')
            ->where('cod_amount', '>', 0)
            ->whereNull('cod_settled_at')
            ->distinct()
            ->pluck('rider_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * โบนัสจากร้านของงานนี้ที่ไรเดอร์ได้ (ไรเดอร์รอบ 2)
     *
     * ใช้ rider_jobs.shop_bonus ที่คัดลอกจากออเดอร์ตอนสร้างงาน — ถ้างานไม่มีค่า (สร้างก่อนเลน pricing คัดลอก)
     * ใช้ rider_bonus_amount ที่ล็อกไว้บนออเดอร์แบบเงินพัก (ยอดเดียวกับที่หักจากรายได้ร้านตอนแบ่งเงิน)
     * RiderEarningService::bonusFor() เรียกตัวนี้ → ยอดเดียวกับที่จ่ายจริงตอนเคลียร์เงิน
     */
    public function riderShopBonus(): float
    {
        $bonus = round(max(0.0, (float) $this->shop_bonus), 2);
        if ($bonus > 0) {
            return $bonus;
        }

        try {
            $source = $this->deliverableSource();
        } catch (\Throwable) {
            return 0.0;
        }

        if ($source instanceof Model && (bool) $source->getAttribute('settlement_deferred')) {
            return round(max(0.0, (float) $source->getAttribute('rider_bonus_amount')), 2);
        }

        return 0.0;
    }

    /**
     * วงเงินในวอลเลตที่ไรเดอร์ต้องมีเพื่อถืองาน COD นี้ = เงินที่ต้องนำส่งคืนระบบตอนเคลียร์เงิน
     *
     * = cod_amount − rider_earnings − โบนัสร้าน (ไม่ต่ำกว่า 0) · งานที่ไม่เก็บเงินปลายทาง = 0
     * (ตรงกับ $net ใน RiderEarningService::settle)
     */
    public function codCreditRequired(): float
    {
        $cod = round((float) $this->cod_amount, 2);
        if ($cod <= 0) {
            return 0.0;
        }

        return round(max(0.0, $cod - (float) $this->rider_earnings - $this->riderShopBonus()), 2);
    }

    /**
     * ตรวจวงเงิน COD ของไรเดอร์สำหรับงานนี้ — ฟังก์ชันเดียวที่ใช้ทั้งตอนรับงาน/แอดมินมอบหมาย (RiderJobService),
     * ตอนเสนองาน/ล็อกเรียก และรายการงานที่รอรับ (RiderDispatchService)
     *
     * กติกา: งานไม่เก็บเงินปลายทาง = ผ่านเสมอ · ยังมีเงิน COD งานก่อนที่นำส่งไม่ได้ = ไม่ผ่าน ·
     * ยอดวอลเลตต้อง ≥ codCreditRequired()
     *
     * @param  float  $walletBalance  ยอดวอลเลตไรเดอร์ (ตอนรับงานต้องอ่านแบบล็อกแถววอลเลต)
     * @param  bool  $hasUnsettledCod  ผลของ riderHasUnsettledCod()/ridersWithUnsettledCod()
     * @return RiderJobException|null null = ผ่าน · ไม่ผ่าน = exception ที่ผู้เรียก throw ได้ทันที
     */
    public function codCreditProblem(float $walletBalance, bool $hasUnsettledCod): ?RiderJobException
    {
        if (round((float) $this->cod_amount, 2) <= 0) {
            return null;
        }

        if ($hasUnsettledCod) {
            return RiderJobException::unsettledCod();
        }

        $required = $this->codCreditRequired();
        if ($required <= 0) {
            return null;
        }

        $available = round($walletBalance, 2);

        return $available < $required ? RiderJobException::insufficientCodCredit($required, $available) : null;
    }

    // =====================================================
    // State machine (ฟังก์ชันล้วน ไม่แตะฐานข้อมูล)
    // =====================================================

    /**
     * เปลี่ยนจากสถานะ $from ไป $to ได้หรือไม่
     */
    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function isTerminalStatus(string $status): bool
    {
        return in_array($status, self::TERMINAL_STATUSES, true);
    }

    public static function isActiveStatus(string $status): bool
    {
        return in_array($status, self::ACTIVE_STATUSES, true);
    }

    public function isTerminal(): bool
    {
        return self::isTerminalStatus((string) $this->status);
    }

    /**
     * งานที่ยังไม่มีไรเดอร์และรอคนรับ
     */
    public function isOpen(): bool
    {
        return $this->status === 'pending' && $this->rider_id === null;
    }

    /**
     * เวลาเริ่ม "รอบหาไรเดอร์ปัจจุบัน" (กติกาตัดเวลา 2026-10-13)
     *
     * = search_started_at (ตั้งตอนสร้างงาน และทุกครั้งที่งานกลับเข้าคิว — RiderJobService::transition ไป pending)
     * งานเก่าก่อนมีคอลัมน์: เวลาคืนงานล่าสุดใน dispatch_attempts หรือ created_at
     * (เดิมนับจาก created_at อย่างเดียว → งานที่ถูกคืนหลังสร้างนานแล้วโดนส่งแอดมิน/ยกเลิกทันทีที่กลับเข้าคิว)
     */
    public function searchStartedAt(): ?\Illuminate\Support\Carbon
    {
        if ($this->search_started_at !== null) {
            return $this->search_started_at;
        }

        $latestRelease = null;
        foreach ($this->dispatch_attempts ?? [] as $attempt) {
            if (($attempt['status'] ?? null) !== 'released' || empty($attempt['at'])) {
                continue;
            }

            try {
                $at = \Illuminate\Support\Carbon::parse($attempt['at']);
            } catch (\Throwable) {
                continue;
            }

            if ($latestRelease === null || $at->gt($latestRelease)) {
                $latestRelease = $at;
            }
        }

        return $latestRelease ?? $this->created_at;
    }

    /**
     * ปุ่มที่ผู้ดูคนนี้กดได้ตอนนี้ (ให้แอปใช้แสดงปุ่ม — การตรวจจริงอยู่ที่ RiderJobService)
     *
     * @return array<int, string> accept|release|picking_up|picked_up|pickup_scan|delivering|deliver|fail
     */
    public function allowedActionsFor(?Rider $viewer): array
    {
        if (! $viewer) {
            return [];
        }

        if ($this->isOpen()) {
            if ($this->dispatch_type === 'cascade'
                && $this->current_offer_rider_id !== null
                && (int) $this->current_offer_rider_id !== (int) $viewer->id) {
                return [];
            }

            if ($this->lockedAwayFrom($viewer)) { // ไรเดอร์รอบ 2 (social): ผู้ซื้อล็อกเรียกไรเดอร์คนอื่นอยู่
                return [];
            }

            return ['accept'];
        }

        if ((int) $this->rider_id !== (int) $viewer->id) {
            return [];
        }

        // ไรเดอร์รอบ 2: งานที่ต้องสแกนส่งมอบ — ไม่มีปุ่ม "ส่งสำเร็จ" แบบเดิม (POST /deliver ตอบ 409 HANDOVER_REQUIRED)
        if ($this->handover_required && in_array($this->status, ['picked_up', 'delivering'], true)) {
            // ผู้ซื้อร้องเรียนแล้ว = ทีมงานตัดสิน ไรเดอร์ทำอะไรต่อไม่ได้ (รวมถึงแจ้งส่งไม่สำเร็จ)
            if ($this->loadedHandover()?->status === DeliveryHandover::STATUS_DISPUTED) {
                return [];
            }

            // รอบแก้ 2 (B3): ผู้ซื้อยืนยันรับของแล้ว → แจ้งส่งไม่สำเร็จไม่ได้ (API ตอบ 409) — ปิดงานด้วยการสแกน/รหัส หรือรอปลดอัตโนมัติ
            $buyerConfirmed = $this->loadedHandover()?->buyer_confirmed_at !== null;

            return array_values(array_merge(
                $this->status === 'picked_up' ? ['delivering'] : [],
                $this->handoverActions(),
                $buyerConfirmed ? [] : ['fail'],
            ));
        }

        // สแกนรับของที่ร้าน (2026-12-17): ไม่มีปุ่ม "รับของแล้ว" แบบเดิม → ปุ่ม pickup_scan (POST /rider/jobs/{id}/pickup/scan)
        if (in_array($this->status, ['accepted', 'picking_up'], true) && $this->pickupScanRequired()) {
            return $this->status === 'accepted'
                ? ['picking_up', 'pickup_scan', 'release']
                : ['pickup_scan', 'release'];
        }

        return match ($this->status) {
            'accepted' => ['picking_up', 'picked_up', 'release'],
            'picking_up' => ['picked_up', 'release'],
            'picked_up' => ['delivering', 'deliver', 'fail'],
            'delivering' => ['deliver', 'fail'],
            default => [],
        };
    }

    /**
     * ปุ่มส่งมอบที่ไรเดอร์กดได้ตามสถานะการส่งมอบตอนนี้ (handover_scan | arrival_photo | waited_photo)
     *
     * @return array<int, string>
     */
    private function handoverActions(): array
    {
        $handover = $this->loadedHandover();
        $status = $handover?->status ?? DeliveryHandover::STATUS_WAITING;
        $actions = [];

        $scannable = [
            DeliveryHandover::STATUS_WAITING,
            DeliveryHandover::STATUS_RIDER_CONFIRMED,
            DeliveryHandover::STATUS_BUYER_CONFIRMED,
            DeliveryHandover::STATUS_FALLBACK_WAITING,
        ];

        if (in_array($status, $scannable, true) && ! $handover?->rider_confirmed_at) {
            $actions[] = 'handover_scan';
        }

        // งานเก็บเงินปลายทาง: ต้องพบผู้รับเพื่อเก็บเงิน วางของไม่ได้ (API ปฏิเสธอยู่แล้ว → ไม่โชว์ปุ่ม)
        $isCod = (float) $this->cod_amount > 0;

        if (! $isCod && in_array($status, [DeliveryHandover::STATUS_WAITING, DeliveryHandover::STATUS_RIDER_CONFIRMED], true)) {
            $actions[] = 'arrival_photo';
        }

        if (! $isCod && $status === DeliveryHandover::STATUS_FALLBACK_WAITING) {
            $actions[] = 'waited_photo';
        }

        return $actions;
    }

    // =====================================================
    // Relationships
    // =====================================================

    /**
     * ความสัมพันธ์กับ Rider (null = ยังไม่มีคนรับ)
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    /**
     * ความสัมพันธ์กับ Customer
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * ออเดอร์ต้นทาง (FreshMarketOrder, Order ฯลฯ ที่ implement RiderDeliverable)
     */
    public function source(): MorphTo
    {
        return $this->morphTo('source', 'source_type', 'source_id');
    }

    /**
     * ประวัติตำแหน่งของงานนี้
     */
    public function locations(): HasMany
    {
        return $this->hasMany(RiderLocation::class, 'job_id');
    }

    /**
     * คำสั่งซื้อตลาดไทยพร้อมที่เชื่อมกับงานนี้ (ลิงก์เก่าผ่าน fresh_market_orders.rider_job_id)
     */
    public function freshMarketOrder()
    {
        return $this->hasOne(FreshMarketOrder::class, 'rider_job_id');
    }

    /**
     * การส่งมอบของงานนี้ (ไรเดอร์รอบ 2 — สร้างเมื่อไรเดอร์รับของ หรือเมื่อมีคนเปิดหน้าส่งมอบครั้งแรก)
     */
    public function handover(): HasOne
    {
        return $this->hasOne(DeliveryHandover::class, 'rider_job_id');
    }

    /**
     * การส่งมอบที่โหลดแล้ว (โหลดครั้งเดียวต่อ instance — ผู้แก้แถวส่งมอบต้อง setRelation/unsetRelation เอง)
     */
    public function loadedHandover(): ?DeliveryHandover
    {
        if (! $this->relationLoaded('handover')) {
            $this->setRelation('handover', $this->handover()->first());
        }

        return $this->getRelation('handover');
    }

    /**
     * ออเดอร์ต้นทางในรูป RiderDeliverable (null ถ้าไม่มีหรือไม่รองรับ)
     */
    public function deliverableSource(): ?RiderDeliverable
    {
        if (! $this->source_type || ! $this->source_id || ! class_exists($this->source_type)) {
            return null;
        }

        $source = $this->source;

        return $source instanceof RiderDeliverable ? $source : null;
    }

    /**
     * ล็อกแถวออเดอร์ต้นทางของงานนี้ (ต้องอยู่ใน transaction · ไม่มีต้นทาง = ไม่ทำอะไร)
     *
     * ลำดับล็อกเดียวกันทั้งระบบ: ออเดอร์ → (ไรเดอร์) → งาน → ส่งมอบ
     * ยกเลิกออเดอร์ล็อกออเดอร์ก่อนแล้วค่อยล็อกงาน (Order::cancel → cancelJobsForSource) และกดรับงานก็ล็อกออเดอร์ก่อน
     * ทางที่ล็อกงานก่อนแล้วค่อยแตะออเดอร์ (เปลี่ยนสถานะ/สแกนส่งมอบ/เคลียร์เงิน COD) ต้องเรียกตัวนี้ก่อน
     * ไม่งั้นไรเดอร์กดพร้อมกับที่มีคนยกเลิกออเดอร์ → MySQL ตัดฝั่งหนึ่งทิ้ง (deadlock) ผู้ใช้เห็น error
     */
    public function lockSourceForUpdate(): void
    {
        $source = $this->deliverableSource();
        if ($source instanceof Model) {
            $source->newQuery()->whereKey($source->getKey())->lockForUpdate()->first();
        }
    }

    /**
     * user_id ของผู้เกี่ยวข้องกับออเดอร์ (ผู้ซื้อ ผู้ขาย) — ใช้กันรับงานตัวเอง + ส่งแจ้งเตือน
     *
     * @return array<int, int>
     */
    public function partyUserIds(): array
    {
        $ids = [];

        $source = $this->deliverableSource();
        if ($source) {
            $ids = $source->riderPartyUserIds();
        }

        if ($this->customer_id) {
            $ids[] = (int) $this->customer_id;
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
    }

    // =====================================================
    // Scopes
    // =====================================================

    /**
     * Scope สำหรับงานที่กำลังดำเนินการ
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /**
     * Scope งานที่ยังไม่จบ (รวม pending/delivered)
     */
    public function scopeNonTerminal($query)
    {
        return $query->whereNotIn('status', self::TERMINAL_STATUSES);
    }

    /**
     * Scope งานที่รอคนรับจริงๆ (pending + ยังไม่มีไรเดอร์)
     */
    public function scopeOpen($query)
    {
        return $query->where('status', 'pending')->whereNull('rider_id');
    }

    /**
     * Scope งานของออเดอร์ต้นทาง
     */
    public function scopeForSource($query, Model $source)
    {
        return $query->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey());
    }

    /**
     * Scope สำหรับงานที่เสร็จสิ้น
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope สำหรับงานตลาดไทยพร้อม
     */
    public function scopeFreshMarket($query)
    {
        return $query->where('job_type', 'fresh_market');
    }

    /**
     * Scope สำหรับงานที่รอไรเดอร์
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    // =====================================================
    // Accessors
    // =====================================================

    /**
     * ชื่อสถานะภาษาไทย
     */
    public function getStatusTextAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'รอไรเดอร์รับงาน',
            'accepted' => 'ไรเดอร์รับงานแล้ว',
            'picking_up' => 'กำลังไปรับของ',
            'picked_up' => 'รับของแล้ว',
            'delivering' => 'กำลังจัดส่ง',
            'delivered' => 'ส่งแล้ว',
            self::STATUS_AWAITING_RELEASE => 'วางของแล้ว รอปลดเงิน',
            'completed' => 'เสร็จสิ้น',
            'cancelled' => 'ยกเลิก',
            'failed' => 'ส่งไม่สำเร็จ',
            default => 'ไม่ทราบ',
        };
    }

    /**
     * ชื่อประเภทงานภาษาไทย
     */
    public function getJobTypeTextAttribute(): string
    {
        return match ($this->job_type) {
            'delivery' => 'ส่งของ',
            'food' => 'ส่งอาหาร',
            'fresh_market' => 'ส่งของตลาดไทยพร้อม',
            'shop_delivery' => 'ส่งสินค้าร้านค้า',
            'document' => 'ส่งเอกสาร',
            'service' => 'ให้บริการ',
            'pickup' => 'รับของ',
            BrandErrand::JOB_TYPE => 'ฝากซื้อของ',
            default => 'ส่งของ',
        };
    }

    /**
     * ตรวจสอบว่าสามารถ track GPS ได้หรือไม่
     */
    public function getIsTrackableAttribute(): bool
    {
        return $this->isTrackable();
    }

    // =====================================================
    // GPS Tracking Methods
    // =====================================================

    /**
     * ตรวจสอบว่า tracking token ยังใช้ได้
     */
    public function isTrackingValid(): bool
    {
        return $this->tracking_token
            && ($this->tracking_expires_at === null || $this->tracking_expires_at->isFuture());
    }

    /**
     * ตรวจสอบว่างานกำลังดำเนินอยู่ (ลูกค้าเห็นตำแหน่งไรเดอร์ได้เฉพาะช่วงนี้)
     */
    public function isTrackable(): bool
    {
        return self::isActiveStatus((string) $this->status);
    }

    /**
     * URL สำหรับติดตาม
     */
    public function getTrackingUrlAttribute(): ?string
    {
        if (! $this->tracking_token || ! $this->isTrackingValid()) {
            return null;
        }

        return url('/taladsod/track/'.$this->tracking_token);
    }

    /**
     * หยุดงานเพราะ GPS หาย
     */
    public function pauseForGpsLoss(): void
    {
        $this->update([
            'gps_active' => false,
            'gps_lost_at' => now(),
            'gps_warning_count' => ($this->gps_warning_count ?? 0) + 1,
        ]);
    }

    /**
     * กลับมาทำงานต่อหลัง GPS กลับมา
     */
    public function resumeFromGpsLoss(): void
    {
        $this->update([
            'gps_active' => true,
            'gps_lost_at' => null,
            // จบเหตุการณ์ GPS หาย → ครั้งหน้าหายอีก แจ้งแอดมิน/ผู้ซื้อได้ใหม่ (กติกาตัดเวลา 2026-10-13)
            'gps_lost_alerted_at' => null,
        ]);
    }

    /**
     * ตำแหน่งสดของลูกค้า "สด" ได้ไม่เกินกี่วินาที (เก่ากว่านี้ไรเดอร์ไม่เห็น — ใช้หมุดที่อยู่จัดส่งแทน)
     */
    public const CUSTOMER_LOCATION_FRESH_SECONDS = 120;

    /**
     * ตำแหน่งสดของลูกค้า (เฉพาะเมื่อลูกค้ายินยอม + งานยังวิ่งอยู่ + อัปเดตไม่เกิน 2 นาที)
     *
     * @return array{latitude: float, longitude: float, updated_at: string}|null
     */
    public function customerLiveLocation(): ?array
    {
        if (! $this->customer_share_location
            || ! $this->isTrackable()
            || ! $this->customer_location_at
            || $this->customer_last_latitude === null
            || $this->customer_last_longitude === null
            || $this->customer_location_at->lt(now()->subSeconds(self::CUSTOMER_LOCATION_FRESH_SECONDS))) {
            return null;
        }

        return [
            'latitude' => (float) $this->customer_last_latitude,
            'longitude' => (float) $this->customer_last_longitude,
            'updated_at' => $this->customer_location_at->toIso8601String(),
        ];
    }

    // =====================================================
    // Dispatch Tracking Methods
    // =====================================================

    /**
     * บันทึกการเสนองานให้ไรเดอร์ (โหมด cascade)
     */
    public function recordOffer(int $riderId, int $timeoutSeconds = 120): void
    {
        $attempts = $this->dispatch_attempts ?? [];
        $attempts[] = [
            'rider_id' => $riderId,
            'sent_at' => now()->toIso8601String(),
            'status' => 'pending',
        ];

        $this->update([
            'current_offer_rider_id' => $riderId,
            'offer_sent_at' => now(),
            'offer_expires_at' => now()->addSeconds($timeoutSeconds),
            'dispatch_attempts' => $attempts,
        ]);
    }

    /**
     * บันทึกผลตอบรับจากไรเดอร์
     */
    public function recordOfferResponse(int $riderId, string $status): void
    {
        $attempts = $this->dispatch_attempts ?? [];

        foreach ($attempts as &$attempt) {
            if ((int) ($attempt['rider_id'] ?? 0) === $riderId && ($attempt['status'] ?? null) === 'pending') {
                $attempt['status'] = $status; // accepted, rejected, expired
                $attempt['responded_at'] = now()->toIso8601String();
                break;
            }
        }
        unset($attempt);

        $updateData = ['dispatch_attempts' => $attempts];

        // ถ้าไม่ใช่ accepted ให้เคลียร์ current offer
        if ($status !== 'accepted') {
            $updateData['current_offer_rider_id'] = null;
            $updateData['offer_expires_at'] = null;
        }

        $this->update($updateData);
    }

    /**
     * ตรวจสอบว่า offer ปัจจุบันหมดเวลาแล้วหรือยัง
     */
    public function isOfferExpired(): bool
    {
        return $this->offer_expires_at && $this->offer_expires_at->isPast();
    }

    /**
     * ตรวจสอบว่ามี offer ที่รอตอบอยู่หรือไม่
     */
    public function hasPendingOffer(): bool
    {
        return $this->current_offer_rider_id !== null
            && $this->offer_expires_at
            && $this->offer_expires_at->isFuture();
    }

    /**
     * ไรเดอร์ที่เคยได้รับข้อเสนอ/แจ้งเตือนงานนี้แล้ว (candidate_riders + dispatch_attempts)
     *
     * @return array<int, int>
     */
    public function notifiedRiderIds(): array
    {
        $ids = array_map('intval', $this->candidate_riders ?? []);
        foreach ($this->dispatch_attempts ?? [] as $attempt) {
            if (isset($attempt['rider_id'])) {
                $ids[] = (int) $attempt['rider_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * ไรเดอร์ที่เคยคืนงานนี้ (ไม่เสนอให้ซ้ำ)
     *
     * @return array<int, int>
     */
    public function releasedRiderIds(): array
    {
        $ids = [];
        foreach ($this->dispatch_attempts ?? [] as $attempt) {
            if (($attempt['status'] ?? null) === 'released' && isset($attempt['rider_id'])) {
                $ids[] = (int) $attempt['rider_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * ดึงไรเดอร์ถัดไปจากรายการ candidates
     */
    public function getNextCandidateRiderId(): ?int
    {
        $candidates = $this->candidate_riders ?? [];
        $attempted = collect($this->dispatch_attempts ?? [])
            ->pluck('rider_id')
            ->map(fn ($id) => (int) $id)
            ->toArray();

        foreach ($candidates as $riderId) {
            if (! in_array((int) $riderId, $attempted, true)) {
                return (int) $riderId;
            }
        }

        return null;
    }

    /**
     * ตรวจสอบว่าเป็น broadcast dispatch หรือไม่
     */
    public function isBroadcast(): bool
    {
        return $this->dispatch_type === 'broadcast';
    }

    /**
     * ไรเดอร์รอบ 2 (social): อยู่ในช่วงที่ผู้ซื้อล็อกเรียกไรเดอร์คนอื่น — ไรเดอร์คนนี้ห้ามเห็น/รับงาน
     * (ไรเดอร์ที่ผู้ซื้อ/ร้านเลือกได้สิทธิ์ก่อนจนถึง preferred_until แล้วงานกลับไปกระจายปกติ)
     *
     * 2026-12-19: ไรเดอร์ที่แบนกันกับร้าน/ผู้ซื้อของงานนี้ หรือถูกแบนจากแพลตฟอร์ม ก็ห้ามเห็น/รับงานเช่นกัน
     * (ด่านเดียวที่ทั้งหน้ารายละเอียดงานและตอนกดรับงานเรียก — ข้อความที่ไรเดอร์เห็นคือ "งานถูกรับไปแล้ว" ไม่เปิดเผยว่าโดนแบน)
     */
    public function lockedAwayFrom(Rider $rider): bool
    {
        $lockedToOther = $this->preferred_rider_id !== null
            && $this->preferred_until !== null
            && $this->preferred_until->isFuture()
            && (int) $this->preferred_rider_id !== (int) $rider->id;

        if ($lockedToOther) {
            return true;
        }

        return $rider->user_id !== null
            && app(\App\Services\Rider\RiderPartyGuard::class)->isExcluded($this, (int) $rider->user_id);
    }

    // =====================================================
    // พื้นที่ปลายทางแบบหยาบ (โชว์ก่อนรับงาน)
    // =====================================================

    /**
     * ดึง "เขต/อำเภอ + จังหวัด" จากที่อยู่ภาษาไทย (ไม่เอาบ้านเลขที่/ซอย/ถนน)
     *
     * เช่น "99/1 ซ.สุขุมวิท 21 แขวงคลองเตยเหนือ เขตวัฒนา กรุงเทพมหานคร 10110" → "เขตวัฒนา กรุงเทพมหานคร"
     */
    public static function deriveArea(?string $address): ?string
    {
        if (! $address) {
            return null;
        }

        $parts = [];

        if (preg_match('/(?:เขต|อำเภอ|อ\.)\s*([ก-๙a-zA-Z]+)/u', $address, $m)) {
            $parts[] = (str_starts_with($m[0], 'เขต') ? 'เขต' : 'อ.').$m[1];
        }

        if (preg_match('/(?:จังหวัด|จ\.)\s*([ก-๙a-zA-Z]+)/u', $address, $m)) {
            $parts[] = 'จ.'.$m[1];
        } elseif (preg_match('/(กรุงเทพมหานคร|กรุงเทพฯ|กทม\.?)/u', $address, $m)) {
            $parts[] = 'กรุงเทพฯ';
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    // =====================================================
    // Serializers สำหรับ API (ใช้ 2 ตัวนี้เท่านั้น)
    // =====================================================

    /**
     * ข้อมูลงานแบบย่อ (รายการงาน)
     *
     * $viewer = ไรเดอร์ที่กำลังดู (แอปไรเดอร์) | null = ผู้มีสิทธิ์เต็ม (แอดมิน/เจ้าของออเดอร์ — caller ต้องตรวจสิทธิ์เอง)
     *
     * การปิดข้อมูล:
     *   - ก่อนไรเดอร์คนนี้รับงาน: จุดส่ง = พื้นที่หยาบ + พิกัดปัด 2 ตำแหน่ง (~1 กม.) ไม่มีชื่อ/ที่อยู่/เบอร์
     *   - เบอร์โทรทั้งหมดซ่อนหลังงานจบเกิน 1 ชม.
     *
     * @return array<string, mixed>
     */
    public function toApiSummary(?Rider $viewer = null): array
    {
        $isMine = $viewer !== null && $this->rider_id !== null && (int) $this->rider_id === (int) $viewer->id;
        $revealDropoff = $viewer === null || ($isMine && $this->status !== 'pending');
        $revealPhones = $revealDropoff && ! $this->contactExpired();

        // ระยะจากไรเดอร์ถึงจุดรับ: ใช้ค่าที่ RiderDispatchService::availableJobsFor คำนวณจากพิกัดล่าสุดของแอป (ถ้ามี)
        $distanceToPickup = is_numeric($this->getAttribute('distance_to_rider_km'))
            ? round((float) $this->getAttribute('distance_to_rider_km'), 2)
            : null;
        if ($distanceToPickup === null && $viewer && $viewer->last_latitude !== null && $viewer->last_longitude !== null
            && $this->pickup_latitude !== null && $this->pickup_longitude !== null) {
            $distanceToPickup = round(DeliveryFeeCalculator::haversineKm(
                (float) $viewer->last_latitude,
                (float) $viewer->last_longitude,
                (float) $this->pickup_latitude,
                (float) $this->pickup_longitude
            ), 2);
        }

        return [
            'id' => (int) $this->id,
            'job_number' => (string) $this->job_number,
            'job_type' => (string) $this->job_type,
            'job_type_text' => $this->job_type_text,
            'title' => (string) $this->title,
            'items_summary' => $this->description,
            'status' => (string) $this->status,
            'status_text' => $this->status_text,
            'is_mine' => $isMine,
            'dispatch_type' => $this->dispatch_type,
            'pickup' => [
                'name' => $this->pickup_contact_name,
                'address' => $this->pickup_address,
                'latitude' => $this->pickup_latitude !== null ? (float) $this->pickup_latitude : null,
                'longitude' => $this->pickup_longitude !== null ? (float) $this->pickup_longitude : null,
                'phone' => $revealPhones ? $this->pickup_contact_phone : null,
            ],
            'dropoff' => $this->dropoffPayload($revealDropoff, $revealPhones, false),
            'distance_km' => (float) $this->distance_km,
            'distance_to_pickup_km' => $distanceToPickup,
            'estimated_duration_minutes' => (int) $this->estimated_duration_minutes,
            'base_fee' => (float) $this->base_fee,
            'distance_fee' => (float) $this->distance_fee,
            'extra_fee' => (float) $this->extra_fee,
            'total_fee' => (float) $this->total_fee,
            'platform_fee' => (float) $this->platform_fee,
            'rider_earnings' => (float) $this->rider_earnings,
            // 🛵 (2026-12-23) ค่าวิ่งครึ่งหนึ่งที่เข้ากระเป๋าแล้วของงานที่ส่งไม่สำเร็จ (0 = ไม่ได้) — เห็นเฉพาะไรเดอร์เจ้าของงาน/แอดมิน
            'failed_half_fee' => $viewer === null || $isMine ? $this->failedHalfFeePaid() : 0.0,
            'cod_amount' => (float) $this->cod_amount,
            'is_cod' => (float) $this->cod_amount > 0,
            // ===== ไรเดอร์รอบ 2 (เลน pricing): รายได้แยกส่วน + ระยะตามถนน — เส้นทางเปิดเผยเท่าที่เปิดจุดส่ง (เส้นทางชี้บ้านผู้ซื้อ) =====
            'earnings_breakdown' => [
                'delivery_fee' => (float) $this->total_fee,
                'rider_earnings' => (float) $this->rider_earnings,
                'shop_bonus' => round((float) $this->shop_bonus, 2),
                'carry_fee' => round((float) $this->carry_fee, 2),
                'rider_total' => round((float) $this->rider_earnings + (float) $this->shop_bonus + (float) $this->carry_fee, 2),
            ],
            // ขนาดของ + โบนัสร้าน (2026-12-16): ไรเดอร์เห็นขนาดก่อนกดรับ · ร้านเพิ่มโบนัสระหว่างรอ = bonus_raised
            'package_size' => DeliveryFeeCalculator::normalizePackageSize($this->package_size),
            'package_size_text' => DeliveryFeeCalculator::packageSizeLabel($this->package_size),
            'bonus_raised' => $this->bonus_raised_at !== null,
            // ของที่ต้องส่ง + น้ำหนัก (2026-12-20): รายการ (ชื่อ จำนวน รูป) + ป้ายของหนัก/ค่าของหนัก — ไรเดอร์เห็นก่อนกดรับ
            // ใช้ snapshot ตอนสร้างงานเท่านั้น (รายการงานไม่ query สินค้าเพิ่ม) · งานเก่า = items ว่าง
            'cargo' => app(\App\Services\Rider\RiderCargoService::class)->riderPayload($this),
            'distance_source' => $this->distance_source,
            'route_polyline' => $revealDropoff ? $this->route_polyline : null,
            'allowed_actions' => $this->allowedActionsFor($viewer),
            // ไรเดอร์รอบ 2 (เลน money): สถานะส่งมอบแบบย่อ — null = งานแบบเดิมที่ไม่ต้องสแกน
            'handover' => $this->handoverSummary(),
            'created_at' => $this->created_at?->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            // ไรเดอร์รอบ 2 (social): locked_by_buyer + buyer {display_name, photo_url, hearts_given}
            ...app(\App\Services\Rider\RiderSocialService::class)->jobSummaryKeys($this, $viewer),
        ];
    }

    /**
     * สถานะส่งมอบแบบย่อสำหรับรายการงาน (ยังไม่มีแถวส่งมอบ = รอส่งมอบ)
     *
     * @return array{required: bool, status: string, method: ?string, wait_until: ?string, auto_release_at: ?string, rider_confirmed: bool, buyer_confirmed: bool}|null
     */
    public function handoverSummary(): ?array
    {
        if (! $this->handover_required) {
            return null;
        }

        $handover = $this->loadedHandover();

        return [
            'required' => true,
            'status' => (string) ($handover?->status ?? DeliveryHandover::STATUS_WAITING),
            'method' => $handover?->method,
            'wait_until' => $handover?->wait_until?->toIso8601String(),
            'auto_release_at' => $handover?->auto_release_at?->toIso8601String(),
            'rider_confirmed' => $handover?->rider_confirmed_at !== null,
            'buyer_confirmed' => $handover?->buyer_confirmed_at !== null,
        ];
    }

    /**
     * ข้อมูลงานแบบเต็ม (หน้ารายละเอียดงาน)
     *
     * @return array<string, mixed>
     */
    public function toApiDetail(?Rider $viewer = null): array
    {
        $summary = $this->toApiSummary($viewer);

        $isMine = $summary['is_mine'];
        $revealDropoff = $viewer === null || ($isMine && $this->status !== 'pending');
        $revealPhones = $revealDropoff && ! $this->contactExpired();

        $summary['pickup']['notes'] = $revealDropoff ? $this->pickup_notes : null;
        $summary['dropoff'] = $this->dropoffPayload($revealDropoff, $revealPhones, true);

        $rider = $this->rider_id ? $this->rider : null;

        return array_merge($summary, [
            'description' => $this->description,
            // หน้ารายละเอียด: งานเก่าที่ไม่มี snapshot อ่านรายการของจากออเดอร์ต้นทางสด ๆ
            'cargo' => $this->cargo === null
                ? app(\App\Services\Rider\RiderCargoService::class)->riderPayload($this, true)
                : $summary['cargo'],
            // สแกนรับของที่ร้าน (2026-12-17): required = ปุ่ม "รับของแล้ว" ใช้ไม่ได้ ต้องสแกน QR ของร้าน · method = รับของด้วยวิธีไหน
            'pickup_scan' => [
                'required' => in_array($this->status, ['accepted', 'picking_up'], true) && $this->pickupScanRequired(),
                'method' => $this->pickup_method,
                'geofence_m' => in_array($this->status, ['accepted', 'picking_up'], true)
                    ? max(10, (int) app(DeliveryFeeCalculator::class)->intSetting('rider.handover_geofence_m'))
                    : null,
            ],
            // ⏱️ (2026-12-25) ร้านทำเสร็จหรือยัง / น่าจะเสร็จกี่โมง — ไรเดอร์กะเวลาไปถึงได้ (งานที่ไม่มีข้อมูล = null)
            'shop_prep' => $this->shopPrepPayload(),
            // งานฝากซื้อจากสาขาแบรนด์: งบ/ราคา/ปุ่มที่ไรเดอร์กดได้ (งานอื่น = null)
            'errand' => ($errand = $this->deliverableSource()) instanceof BrandErrand ? $errand->riderPayload($isMine) : null,
            'customer_live_location' => ($viewer === null || $isMine) ? $this->customerLiveLocation() : null,
            'gps_active' => (bool) $this->gps_active,
            'release_count' => (int) $this->release_count,
            'cod' => [
                'amount' => (float) $this->cod_amount,
                'collected_at' => $this->cod_collected_at?->toIso8601String(),
                'settled_at' => $this->cod_settled_at?->toIso8601String(),
            ],
            'earnings_settled' => $this->earnings_settled_at !== null,
            'timeline' => [
                'created_at' => $this->created_at?->toIso8601String(),
                'accepted_at' => $this->accepted_at?->toIso8601String(),
                'picked_up_at' => $this->picked_up_at?->toIso8601String(),
                'delivered_at' => $this->delivered_at?->toIso8601String(),
                'completed_at' => $this->completed_at?->toIso8601String(),
                'cancelled_at' => $this->cancelled_at?->toIso8601String(),
                'failed_at' => $this->failed_at?->toIso8601String(),
            ],
            'photos' => [
                'pickup' => ($viewer === null || $isMine) ? $this->publicFileUrl($this->pickup_proof_image) : null,
                'delivery' => ($viewer === null || $isMine) ? $this->publicFileUrl($this->delivery_proof_image) : null,
                'failure' => ($viewer === null || $isMine) ? $this->publicFileUrl($this->failure_proof_image) : null,
            ],
            'failure' => $this->status === 'failed' ? [
                'reason_code' => $this->failure_reason,
                'reason_text' => self::FAILURE_REASONS[$this->failure_reason] ?? $this->failure_reason,
                'note' => $this->failure_note,
                // 🛡️ (2026-12-27) ผลตรวจหลักฐาน — เห็นเฉพาะไรเดอร์เจ้าของงาน/แอดมิน
                'review_status' => ($viewer === null || $isMine) ? $this->failure_review_status : null,
                'review_text' => ($viewer === null || $isMine) ? \App\Services\Rider\FailureReviewService::riderNotice($this) : null,
                'evidence' => ($viewer === null || $isMine) ? ($this->failure_evidence ?? []) : [],
            ] : null,
            // 🧮 (2026-12-28) ต้นทุนเที่ยวจาก GPS — ตัวเลขแสดงผล ยังไม่จ่ายจริง · เห็นเฉพาะไรเดอร์เจ้าของงาน
            'trip_cost' => ($viewer !== null && $isMine) ? app(\App\Services\Rider\TripCostService::class)->payloadFor($this) : null,
            'cancellation' => $this->status === 'cancelled' ? [
                'by' => $this->cancelled_by,
                'reason' => $this->cancellation_reason,
            ] : null,
            'rider' => $rider ? [
                'id' => (int) $rider->id,
                'full_name' => $rider->full_name,
                'phone' => ($viewer === null && $this->isTrackable()) ? $rider->phone : null,
                'vehicle_type' => $rider->vehicle_type,
                'vehicle_type_text' => $rider->vehicle_type_text,
                'vehicle_plate' => $rider->vehicle_plate,
                'rating' => (float) $rider->rating,
                // รูปโปรไฟล์อยู่บน private disk (เอกสารไรเดอร์) → ให้ API ฝั่ง controller สร้างลิงก์เอง
                'has_profile_image' => ! empty($rider->profile_image),
                // 🪪 ป้ายทอง "ยืนยันตัวตนแล้ว"
                'verified' => \App\Services\Ekyc\EkycService::badge($rider->user),
                // 🎓 ป้าย "ผ่านการอบรมไรเดอร์" (ยังไม่ผ่าน = null)
                'training_badge' => \App\Services\Classroom\TrainingBadge::for((int) $rider->user_id, 'rider'),
            ] : null,
            'tracking_url' => $viewer === null ? $this->tracking_url : null,
            // 💬📞 (2026-12-20) ห้องแชท/โทรของออเดอร์ต้นทาง — เฉพาะงานของไรเดอร์คนนี้ (สิทธิ์จริงตรวจซ้ำที่ /order-chat)
            'order_chat' => ($viewer !== null && $isMine) ? $this->orderChatRef() : null,
        ]);
    }

    /**
     * ความพร้อมของของที่ร้านตลาดไทยพร้อม (เฉพาะช่วงที่ยังไม่รับของ)
     *
     * @return array{ready: bool, ready_at: ?string, due_at: ?string}|null
     */
    private function shopPrepPayload(): ?array
    {
        if (! in_array($this->status, ['pending', 'accepted', 'picking_up'], true)) {
            return null;
        }

        $order = $this->deliverableSource();
        if (! $order instanceof FreshMarketOrder) {
            return null;
        }

        $ready = $order->order_status === FreshMarketOrder::STATUS_READY;
        if (! $ready && $order->prep_due_at === null) {
            return null;
        }

        return [
            'ready' => $ready,
            'ready_at' => $ready ? $order->ready_at?->toIso8601String() : null,
            'due_at' => $order->prep_due_at?->toIso8601String(),
        ];
    }

    /**
     * ชนิด + เลขออเดอร์ต้นทางสำหรับแชทออเดอร์ (ไม่ใช่ออเดอร์ร้านค้า/ตลาดไทยพร้อม = null) — ไม่ query เพิ่ม
     *
     * @return array{type: string, order_id: int}|null
     */
    public function orderChatRef(): ?array
    {
        if (! $this->source_type || ! $this->source_id) {
            return null;
        }

        $type = match ($this->source_type) {
            (new Order)->getMorphClass() => \App\Models\OrderConversation::TYPE_SHOP,
            (new FreshMarketOrder)->getMorphClass() => \App\Models\OrderConversation::TYPE_FRESH_MARKET,
            default => null,
        };

        return $type ? ['type' => $type, 'order_id' => (int) $this->source_id] : null;
    }

    /**
     * ข้อมูลจุดส่ง (ปิดบังตามสิทธิ์)
     *
     * @return array<string, mixed>
     */
    private function dropoffPayload(bool $reveal, bool $revealPhones, bool $withNotes): array
    {
        $area = $this->delivery_area ?: self::deriveArea($this->delivery_address);

        if (! $reveal) {
            return [
                'name' => null,
                'address' => null,
                'area' => $area,
                'latitude' => $this->delivery_latitude !== null ? round((float) $this->delivery_latitude, 2) : null,
                'longitude' => $this->delivery_longitude !== null ? round((float) $this->delivery_longitude, 2) : null,
                'phone' => null,
                'notes' => null,
                'is_approximate' => true,
            ];
        }

        return [
            'name' => $this->delivery_contact_name,
            'address' => $this->delivery_address,
            'area' => $area,
            'latitude' => $this->delivery_latitude !== null ? (float) $this->delivery_latitude : null,
            'longitude' => $this->delivery_longitude !== null ? (float) $this->delivery_longitude : null,
            'phone' => $revealPhones ? $this->delivery_contact_phone : null,
            'notes' => $withNotes ? $this->delivery_notes : null,
            'is_approximate' => false,
        ];
    }

    /**
     * งานจบไปเกิน 1 ชม. แล้ว → ไม่เปิดเบอร์โทรอีก
     */
    private function contactExpired(): bool
    {
        if (! $this->isTerminal()) {
            return false;
        }

        $endedAt = $this->completed_at ?? $this->cancelled_at ?? $this->failed_at ?? $this->updated_at;

        return $endedAt !== null && $endedAt->lt(now()->subHour());
    }

    /**
     * URL ไฟล์บน public disk (null ถ้าไม่มีไฟล์)
     */
    /**
     * รูปตอนรับของ (งานฝากซื้อ = รูปใบเสร็จ)
     */
    public function pickupProofUrl(): ?string
    {
        return $this->publicFileUrl($this->pickup_proof_image);
    }

    private function publicFileUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
