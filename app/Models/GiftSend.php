<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * สมุดบัญชีการส่งทิป/สติ๊กเกอร์ 1 ครั้ง
 *
 * เงินไหล: ผู้ส่ง (transfer_out amount_total) → ผู้รับ (transfer_in recipient_amount) + กระเป๋าค่าธรรมเนียมแพลตฟอร์ม (platform_fee)
 *
 * @property int $id
 * @property int $sender_user_id
 * @property int $recipient_user_id
 * @property string $recipient_role rider|store|host
 * @property int|null $gift_item_id null = ทิปเงินเปล่า
 * @property int $quantity
 * @property string $unit_price
 * @property string $amount_total ยอดที่ผู้ส่งจ่าย
 * @property string $fee_percent
 * @property string $platform_fee
 * @property string $recipient_amount ยอดที่ผู้รับได้จริง
 * @property string $context_type rider_job|order|fresh_market_order|live_session
 * @property int $context_id
 * @property string|null $message
 * @property string $idempotency_key
 * @property string $status completed
 * @property array|null $gift_snapshot
 */
class GiftSend extends Model
{
    public const ROLE_RIDER = 'rider';

    public const ROLE_STORE = 'store';

    public const ROLE_HOST = 'host';

    public const ROLES = [self::ROLE_RIDER, self::ROLE_STORE, self::ROLE_HOST];

    public const CONTEXT_RIDER_JOB = 'rider_job';

    public const CONTEXT_ORDER = 'order';

    public const CONTEXT_FRESH_MARKET_ORDER = 'fresh_market_order';

    public const CONTEXT_LIVE_SESSION = 'live_session';

    public const CONTEXTS = [
        self::CONTEXT_RIDER_JOB,
        self::CONTEXT_ORDER,
        self::CONTEXT_FRESH_MARKET_ORDER,
        self::CONTEXT_LIVE_SESSION,
    ];

    public const STATUS_COMPLETED = 'completed';

    public const ROLE_LABELS = [
        self::ROLE_RIDER => 'ไรเดอร์',
        self::ROLE_STORE => 'ร้านค้า',
        self::ROLE_HOST => 'ผู้ไลฟ์',
    ];

    public const CONTEXT_LABELS = [
        self::CONTEXT_RIDER_JOB => 'งานส่งของ',
        self::CONTEXT_ORDER => 'ออเดอร์ร้านค้า',
        self::CONTEXT_FRESH_MARKET_ORDER => 'ออเดอร์ตลาดไทยพร้อม',
        self::CONTEXT_LIVE_SESSION => 'ไลฟ์สด',
    ];

    protected $table = 'gift_sends';

    protected $fillable = [
        'sender_user_id',
        'recipient_user_id',
        'recipient_role',
        'gift_item_id',
        'quantity',
        'unit_price',
        'amount_total',
        'fee_percent',
        'platform_fee',
        'recipient_amount',
        'context_type',
        'context_id',
        'message',
        'idempotency_key',
        'status',
        'sender_wallet_transaction_id',
        'recipient_wallet_transaction_id',
        'platform_transaction_id',
        'gift_snapshot',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'context_id' => 'integer',
        'unit_price' => 'decimal:2',
        'amount_total' => 'decimal:2',
        'fee_percent' => 'decimal:2',
        'platform_fee' => 'decimal:2',
        'recipient_amount' => 'decimal:2',
        'gift_snapshot' => 'array',
    ];

    /**
     * idempotency_key เป็นข้อมูลภายใน ไม่ส่งออกใน JSON
     *
     * @var array<int, string>
     */
    protected $hidden = ['idempotency_key'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id')->withTrashed();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id')->withTrashed();
    }

    public function giftItem(): BelongsTo
    {
        return $this->belongsTo(GiftItem::class, 'gift_item_id');
    }

    public function isTip(): bool
    {
        return $this->gift_item_id === null && empty($this->gift_snapshot);
    }

    public function scopeReceivedBy(Builder $query, int $userId): Builder
    {
        return $query->where('recipient_user_id', $userId)->where('status', self::STATUS_COMPLETED);
    }

    public function scopeSentBy(Builder $query, int $userId): Builder
    {
        return $query->where('sender_user_id', $userId)->where('status', self::STATUS_COMPLETED);
    }
}
