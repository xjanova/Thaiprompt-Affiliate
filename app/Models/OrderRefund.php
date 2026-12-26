<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * การคืนเงิน 1 ครั้งของออเดอร์ (ตลาดสด / ร้านค้า) — คืนบางรายการ หรือคืนส่วนที่เหลือทั้งหมด
 *
 * ทุกแถวสร้างภายใน transaction เดียวกับการเคลื่อนเงิน (ล็อกแถวออเดอร์ก่อน) — มีแถว = เงินขยับครบทุกขาแล้ว
 * idempotency_key ซ้ำในออเดอร์เดียวกัน = คืนแถวเดิม (ไม่คืนเงินซ้ำ)
 *
 * @property int $id
 * @property string $channel fresh_market|shop
 * @property int $order_id
 * @property string|null $order_number
 * @property int|null $buyer_id
 * @property int|null $request_id
 * @property string $idempotency_key
 * @property string $phase before_release|seller_cash|after_release|mixed
 * @property bool $is_full
 * @property float $items_amount
 * @property float $extra_amount
 * @property string|null $extra_funded_by seller|platform
 * @property bool $restocked คืนสต็อกแล้ว
 * @property float $delivery_amount
 * @property float $total_amount
 * @property float $gp_reversed
 * @property float $vat_reversed
 * @property float $pool_reversed
 * @property float $cashback_clawback
 * @property float $seller_held_reduced
 * @property float $seller_wallet_clawback
 * @property float $seller_debt
 * @property float $referral_clawback
 * @property float $share_clawback ส่วนแบ่ง GP + ค่าแนะนำที่เรียกคืนตามสัดส่วน
 * @property float $platform_borne
 * @property string $refund_method wallet|manual
 * @property string $payout_status completed|pending_manual|manual_paid
 * @property string $initiated_role admin|seller|system
 * @property int|null $initiated_by
 * @property string|null $reason
 * @property array|null $lines
 * @property array|null $ledger
 */
class OrderRefund extends Model
{
    public const CHANNEL_FRESH_MARKET = 'fresh_market';

    public const CHANNEL_SHOP = 'shop';

    public const CHANNELS = [self::CHANNEL_FRESH_MARKET, self::CHANNEL_SHOP];

    public const PHASE_BEFORE_RELEASE = 'before_release';

    public const PHASE_SELLER_CASH = 'seller_cash';

    public const PHASE_AFTER_RELEASE = 'after_release';

    public const PHASE_MIXED = 'mixed';

    public const METHOD_WALLET = 'wallet';

    public const METHOD_MANUAL = 'manual';

    /** ใครออกเงินชดเชย (extra_amount) */
    public const PAYER_SELLER = 'seller';

    public const PAYER_PLATFORM = 'platform';

    public const PAYOUT_COMPLETED = 'completed';

    public const PAYOUT_PENDING_MANUAL = 'pending_manual';

    public const PAYOUT_MANUAL_PAID = 'manual_paid';

    protected $table = 'order_refunds';

    protected $fillable = [
        'channel',
        'order_id',
        'order_number',
        'buyer_id',
        'request_id',
        'idempotency_key',
        'phase',
        'is_full',
        'items_amount',
        'extra_amount',
        'extra_funded_by',
        'restocked',
        'delivery_amount',
        'total_amount',
        'gp_reversed',
        'vat_reversed',
        'pool_reversed',
        'cashback_clawback',
        'seller_held_reduced',
        'seller_wallet_clawback',
        'seller_debt',
        'referral_clawback',
        'share_clawback',
        'platform_borne',
        'refund_method',
        'payout_status',
        'payout_reference',
        'payout_marked_by',
        'payout_marked_at',
        'initiated_role',
        'initiated_by',
        'reason',
        'lines',
        'ledger',
    ];

    protected $casts = [
        'is_full' => 'boolean',
        'restocked' => 'boolean',
        'share_clawback' => 'decimal:2',
        'items_amount' => 'decimal:2',
        'extra_amount' => 'decimal:2',
        'delivery_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'gp_reversed' => 'decimal:2',
        'vat_reversed' => 'decimal:2',
        'pool_reversed' => 'decimal:2',
        'cashback_clawback' => 'decimal:2',
        'seller_held_reduced' => 'decimal:2',
        'seller_wallet_clawback' => 'decimal:2',
        'seller_debt' => 'decimal:2',
        'referral_clawback' => 'decimal:2',
        'platform_borne' => 'decimal:2',
        'payout_marked_at' => 'datetime',
        'lines' => 'array',
        'ledger' => 'array',
    ];

    /**
     * true = แถวนี้มาจากคำขอซ้ำ (idempotency key เดิม) ไม่ได้ขยับเงินรอบนี้ — ไม่บันทึกลงฐานข้อมูล
     */
    public bool $replayed = false;

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(OrderRefundRequest::class, 'request_id');
    }

    /**
     * การคืนเงินทั้งหมดของออเดอร์ (เรียงตามเวลา)
     */
    public function scopeForOrder($query, string $channel, int $orderId)
    {
        return $query->where('channel', $channel)->where('order_id', $orderId)->orderBy('id');
    }

    /**
     * เงินชดเชยที่แพลตฟอร์มออกไว้และยังไม่ถูกนับรวมในการคืนรายการ
     *
     * @param  iterable<self>  $refunds
     */
    public static function platformGoodwillLeft(iterable $refunds): float
    {
        $left = 0.0;
        foreach ($refunds as $refund) {
            $left += (float) data_get($refund->ledger, 'platform_extra', 0) - (float) data_get($refund->ledger, 'platform_overlap', 0);
        }

        return round(max(0.0, $left), 2);
    }

    /**
     * ป้ายช่วงเวลาภาษาไทย
     */
    public function getPhaseLabelAttribute(): string
    {
        return match ($this->phase) {
            self::PHASE_BEFORE_RELEASE => 'ก่อนปล่อยเงินให้ร้าน',
            self::PHASE_SELLER_CASH => 'ร้านถือเงินสด (เก็บเงินปลายทาง)',
            self::PHASE_AFTER_RELEASE => 'หลังปล่อยเงินให้ร้านแล้ว',
            self::PHASE_MIXED => 'บางร้านปล่อยเงินแล้ว',
            default => (string) $this->phase,
        };
    }

    /**
     * ข้อมูลสำหรับ API (ตัวเลขเงินเป็น number)
     *
     * @param  bool  $withMoney  true = แสดงขาเงินที่ย้อน (ร้าน/แอดมิน)
     */
    public function toApiArray(bool $withMoney = false): array
    {
        $data = [
            'id' => (int) $this->id,
            'channel' => $this->channel,
            'order_id' => (int) $this->order_id,
            'order_number' => $this->order_number,
            'phase' => $this->phase,
            'phase_label' => $this->phase_label,
            'is_full' => (bool) $this->is_full,
            'items_amount' => round((float) $this->items_amount, 2),
            'extra_amount' => round((float) $this->extra_amount, 2),
            'restocked' => (bool) $this->restocked,
            'delivery_amount' => round((float) $this->delivery_amount, 2),
            'total_amount' => round((float) $this->total_amount, 2),
            'refund_method' => $this->refund_method,
            'payout_status' => $this->payout_status,
            'reason' => $this->reason,
            'initiated_role' => $this->initiated_role,
            'lines' => collect($this->lines ?? [])->map(fn ($l) => [
                'item_id' => (int) ($l['item_id'] ?? 0),
                'title' => $l['title'] ?? null,
                'quantity' => (int) ($l['quantity'] ?? 0),
                'amount' => round((float) ($l['amount'] ?? 0), 2),
            ])->values()->all(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        if ($withMoney) {
            $data['extra_funded_by'] = $this->extra_funded_by;
            $data['money'] = [
                'gp_reversed' => round((float) $this->gp_reversed, 2),
                'vat_reversed' => round((float) $this->vat_reversed, 2),
                'pool_reversed' => round((float) $this->pool_reversed, 2),
                'cashback_clawback' => round((float) $this->cashback_clawback, 2),
                'seller_held_reduced' => round((float) $this->seller_held_reduced, 2),
                'seller_wallet_clawback' => round((float) $this->seller_wallet_clawback, 2),
                'seller_debt' => round((float) $this->seller_debt, 2),
                'referral_clawback' => round((float) $this->referral_clawback, 2),
                'share_clawback' => round((float) $this->share_clawback, 2),
                'platform_borne' => round((float) $this->platform_borne, 2),
            ];
        }

        return $data;
    }
}
