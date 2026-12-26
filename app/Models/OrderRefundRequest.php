<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอคืนเงิน — ผู้ซื้อยื่น (เหตุผล + รูป) หรือร้านขอคืนหลังปล่อยเงินแล้ว (ต้องให้แอดมินอนุมัติ)
 *
 * สถานะ: pending (รอร้าน/แอดมิน) · escalated (รอแอดมิน) · approved · rejected · cancelled
 * อนุมัติ = เรียกบริการคืนเงินตัวเดียวกับปุ่มคืนเงิน (idempotency key = "request-{id}") — ผู้ซื้ออนุมัติเองไม่ได้
 *
 * @property int $id
 * @property string $channel fresh_market|shop
 * @property int $order_id
 * @property string|null $order_number
 * @property int $buyer_id
 * @property int|null $seller_user_id
 * @property string $requested_role buyer|seller
 * @property int|null $requested_by
 * @property string $status
 * @property string $reason
 * @property string|null $photo_path
 * @property array|null $requested_lines [{item_id, quantity}]
 * @property float|null $requested_amount
 * @property bool $refund_delivery
 * @property int|null $reviewed_by
 * @property string|null $reviewed_role
 * @property \Carbon\Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property \Carbon\Carbon|null $escalated_at
 * @property int|null $refund_id
 */
class OrderRefundRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ESCALATED = 'escalated';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /** สถานะที่ยังรอคนตัดสิน */
    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_ESCALATED];

    protected $table = 'order_refund_requests';

    protected $fillable = [
        'channel',
        'order_id',
        'order_number',
        'buyer_id',
        'seller_user_id',
        'requested_role',
        'requested_by',
        'status',
        'reason',
        'photo_path',
        'requested_lines',
        'requested_amount',
        'refund_delivery',
        'reviewed_by',
        'reviewed_role',
        'reviewed_at',
        'review_note',
        'escalated_at',
        'refund_id',
    ];

    protected $casts = [
        'requested_lines' => 'array',
        'requested_amount' => 'decimal:2',
        'refund_delivery' => 'boolean',
        'reviewed_at' => 'datetime',
        'escalated_at' => 'datetime',
    ];

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(OrderRefund::class, 'refund_id');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * ป้ายสถานะภาษาไทย
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'รอร้าน/แอดมินตรวจ',
            self::STATUS_ESCALATED => 'รอแอดมินอนุมัติ',
            self::STATUS_APPROVED => 'อนุมัติคืนเงินแล้ว',
            self::STATUS_REJECTED => 'ไม่อนุมัติ',
            self::STATUS_CANCELLED => 'ยกเลิกคำขอ',
            default => (string) $this->status,
        };
    }

    /**
     * ข้อมูลสำหรับ API — รูปส่งเป็นธงมี/ไม่มี (ไฟล์อยู่ private disk เปิดผ่าน endpoint ที่ตรวจสิทธิ์)
     */
    public function toApiArray(): array
    {
        return [
            'id' => (int) $this->id,
            'channel' => $this->channel,
            'order_id' => (int) $this->order_id,
            'order_number' => $this->order_number,
            'buyer_id' => (int) $this->buyer_id,
            'requested_role' => $this->requested_role,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'reason' => $this->reason,
            'has_photo' => $this->photo_path !== null && $this->photo_path !== '',
            'requested_lines' => collect($this->requested_lines ?? [])->map(fn ($l) => [
                'item_id' => (int) ($l['item_id'] ?? 0),
                'quantity' => (int) ($l['quantity'] ?? 0),
            ])->values()->all(),
            'requested_amount' => $this->requested_amount !== null ? round((float) $this->requested_amount, 2) : null,
            'refund_delivery' => (bool) $this->refund_delivery,
            'review_note' => $this->review_note,
            'reviewed_role' => $this->reviewed_role,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'refund_id' => $this->refund_id !== null ? (int) $this->refund_id : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
