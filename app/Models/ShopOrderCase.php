<?php

namespace App\Models;

use App\Support\Shop\ShopDeclineReasons;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * เรื่องที่ร้านปฏิเสธ/ยกเลิก/ไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว (2026-12-23)
 *
 * เขียนผ่าน App\Services\Shop\ShopOrderCaseService เท่านั้น — ทุกคอลัมน์ห้าม mass assignment
 * (สถานะ/ดาวที่ลด/ผู้ตัดสินมีผลต่อคะแนนร้านโดยตรง)
 *
 * @property int $id
 * @property string $source_type order | fresh_market_order
 * @property int $source_id
 * @property string $order_no
 * @property int|null $seller_user_id
 * @property int|null $vendor_store_id
 * @property int|null $fresh_market_seller_id
 * @property int|null $buyer_id
 * @property string $kind
 * @property string|null $reason_code
 * @property string|null $reason_text
 * @property \Illuminate\Support\Carbon|null $reason_given_at
 * @property string $channel web | app | line | admin | system
 * @property bool $was_paid
 * @property string $amount
 * @property int|null $waited_minutes ลูกค้ารอมากี่นาทีนับตั้งแต่จ่ายเงิน (รวมเวลาที่ร้านปิด) ณ ตอนเปิดเรื่อง
 * @property int|null $accepted_after_minutes
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $opened_at
 * @property \Illuminate\Support\Carbon|null $admin_notified_at
 * @property int|null $penalty_stars
 * @property int|null $admin_id
 * @property string|null $admin_note
 * @property \Illuminate\Support\Carbon|null $resolved_at
 * @property array<int, array<string, mixed>>|null $decisions
 */
class ShopOrderCase extends Model
{
    public const SOURCE_ORDER = 'order';

    public const SOURCE_FRESH = 'fresh_market_order';

    /** ยกเลิกก่อนกดรับออเดอร์ */
    public const KIND_DECLINED = 'declined';

    /** กดรับแล้วค่อยยกเลิก */
    public const KIND_CANCELLED_AFTER_ACCEPT = 'cancelled_after_accept';

    /** ปล่อยไว้ไม่กดรับจนเกินเวลา */
    public const KIND_NOT_ACCEPTED = 'not_accepted';

    public const KINDS = [
        self::KIND_DECLINED => 'ปฏิเสธออเดอร์',
        self::KIND_CANCELLED_AFTER_ACCEPT => 'รับแล้วยกเลิก',
        self::KIND_NOT_ACCEPTED => 'ไม่กดรับออเดอร์',
    ];

    public const STATUS_WAITING_REASON = 'waiting_reason';

    public const STATUS_OPEN = 'open';

    public const STATUS_ACCEPTED_REASON = 'accepted_reason';

    public const STATUS_WARNED = 'warned';

    public const STATUS_PENALIZED = 'penalized';

    public const STATUS_VOIDED = 'voided';

    public const STATUSES = [
        self::STATUS_WAITING_REASON => 'รอร้านชี้แจง',
        self::STATUS_OPEN => 'รอแอดมินพิจารณา',
        self::STATUS_ACCEPTED_REASON => 'เหตุผลสมควร',
        self::STATUS_WARNED => 'ตักเตือนแล้ว',
        self::STATUS_PENALIZED => 'ลดดาวแล้ว',
        self::STATUS_VOIDED => 'ยกเลิกผลพิจารณาแล้ว',
    ];

    /** ผลที่แอดมินตัดสินแล้ว (ยกเลิกผลได้) */
    public const DECIDED = [self::STATUS_ACCEPTED_REASON, self::STATUS_WARNED, self::STATUS_PENALIZED];

    protected $guarded = ['*'];

    protected $casts = [
        'source_id' => 'integer',
        'seller_user_id' => 'integer',
        'vendor_store_id' => 'integer',
        'fresh_market_seller_id' => 'integer',
        'buyer_id' => 'integer',
        'reason_given_at' => 'datetime',
        'was_paid' => 'boolean',
        'amount' => 'decimal:2',
        'waited_minutes' => 'integer',
        'accepted_after_minutes' => 'integer',
        'opened_at' => 'datetime',
        'admin_notified_at' => 'datetime',
        'penalty_stars' => 'integer',
        'admin_id' => 'integer',
        'resolved_at' => 'datetime',
        'decisions' => 'array',
    ];

    // =====================================================
    // ความสัมพันธ์
    // =====================================================

    public function sellerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id')->withTrashed();
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id')->withTrashed();
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id')->withTrashed();
    }

    public function vendorStore(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class)->withTrashed();
    }

    public function freshMarketSeller(): BelongsTo
    {
        return $this->belongsTo(FreshMarketSeller::class)->withTrashed();
    }

    // =====================================================
    // เงื่อนไขค้นหา
    // =====================================================

    /** คิวที่รอแอดมินตัดสิน */
    public function scopeAwaitingDecision(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    /** เรื่องของร้านที่ผู้ขายคนนี้เป็นเจ้าของ */
    public function scopeOwnedBy(Builder $query, int $sellerUserId): Builder
    {
        return $query->where('seller_user_id', $sellerUserId);
    }

    /** เรื่องที่ร้านยังเขียนคำชี้แจงได้ */
    public function scopeNeedsReason(Builder $query): Builder
    {
        return $query->whereNull('reason_code')->whereIn('status', [self::STATUS_WAITING_REASON, self::STATUS_OPEN]);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    public function isFreshMarket(): bool
    {
        return $this->source_type === self::SOURCE_FRESH;
    }

    public function isDecided(): bool
    {
        return in_array($this->status, self::DECIDED, true);
    }

    /** แอดมินตัดสินได้ไหม (ยกเลิกผลแล้วตัดสินใหม่ได้ — กันกดผิดแล้วแก้ไม่ได้) */
    public function canBeDecided(): bool
    {
        return in_array($this->status, [self::STATUS_OPEN, self::STATUS_VOIDED], true);
    }

    public function canGiveReason(): bool
    {
        return $this->reason_code === null
            && in_array($this->status, [self::STATUS_WAITING_REASON, self::STATUS_OPEN], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function shopTypeLabel(): string
    {
        return $this->isFreshMarket() ? 'ตลาดไทยพร้อม' : 'ร้าน e-commerce';
    }

    public function shopName(): string
    {
        $name = $this->isFreshMarket() ? $this->freshMarketSeller?->shop_name : $this->vendorStore?->store_name;
        if (trim((string) $name) !== '') {
            return (string) $name;
        }

        // ผู้ขายรุ่นเก่าที่มีแต่บัญชี ไม่เคยเปิดหน้าร้าน → บอกชื่อเจ้าของ ไม่ใช่ "ร้านที่ลบไปแล้ว"
        $owner = trim((string) $this->sellerUser?->name);

        return $owner !== '' ? 'ผู้ขาย '.$owner.' (ไม่มีหน้าร้าน)' : 'ร้านที่ลบไปแล้ว';
    }

    /** เหตุผลเต็มของร้าน (null = ยังไม่ชี้แจง) */
    public function reasonDisplay(): ?string
    {
        return ShopDeclineReasons::describe($this->reason_code, $this->reason_text);
    }

    /** ข้อความช่องเหตุผลในหน้าแอดมิน/ร้าน */
    public function reasonLabel(): string
    {
        return $this->reasonDisplay()
            ?? ($this->status === self::STATUS_WAITING_REASON ? 'รอร้านชี้แจง' : 'ร้านไม่ชี้แจง');
    }

    /** ชื่อแหล่งออเดอร์แบบเดียวกับ payload อื่นของแอป (shop | fresh-market) */
    public function sourceAlias(): string
    {
        return $this->isFreshMarket() ? 'fresh-market' : 'shop';
    }

    /** สิ่งที่ร้านต้องรู้ตอนนี้: ต้องทำอะไร หรือผลมีผลอะไรกับร้าน */
    public function sellerMessage(): string
    {
        return match ($this->status) {
            self::STATUS_WAITING_REASON => 'กรุณาเขียนเหตุผลภายใน '.$this->reasonDeadline()?->format('d/m/Y H:i').' น. แล้วแอดมินจะพิจารณา',
            self::STATUS_OPEN => $this->canGiveReason()
                ? 'ครบเวลาชี้แจงแล้ว แต่ยังเขียนเหตุผลได้จนกว่าแอดมินจะพิจารณา'
                : 'แอดมินกำลังพิจารณาเหตุผลของร้าน',
            self::STATUS_ACCEPTED_REASON => 'เหตุผลสมควร ไม่มีผลต่อดาวของร้าน',
            self::STATUS_WARNED => 'เหตุผลไม่สมควร ครั้งนี้ตักเตือน ยังไม่ลดดาว',
            self::STATUS_PENALIZED => 'เหตุผลไม่สมควร นับเป็นรีวิว '.$this->penalty_stars.' ดาว 1 รายการ คะแนนเฉลี่ยและอันดับร้านในรายการร้านลดลง',
            self::STATUS_VOIDED => 'แอดมินยกเลิกผลพิจารณาแล้ว ไม่มีผลต่อดาวของร้าน',
            default => '',
        };
    }

    /** ระยะเวลาที่ลูกค้ารอ เช่น "1 ชม. 5 นาที" */
    public function waitedLabel(): string
    {
        return self::minutesText($this->waited_minutes);
    }

    public static function minutesText(?int $minutes): string
    {
        if ($minutes === null) {
            return '-';
        }
        if ($minutes < 60) {
            return $minutes.' นาที';
        }

        $rest = $minutes % 60;

        return number_format(intdiv($minutes, 60)).' ชม.'.($rest > 0 ? ' '.$rest.' นาที' : '');
    }

    /** ร้านชี้แจงได้ถึงเมื่อไร (null = ไม่ได้รอร้านแล้ว) */
    public function reasonDeadline(): ?\Illuminate\Support\Carbon
    {
        return $this->status === self::STATUS_WAITING_REASON
            ? $this->created_at?->copy()->addHours(\App\Services\Shop\ShopOrderCaseService::REASON_HOURS)
            : null;
    }

    /**
     * ดาวที่แอดมินลดของร้านนี้ (จำนวนดาว => กี่เรื่อง) — แต่ละเรื่องนับเป็นรีวิวเพิ่ม 1 รายการ
     *
     * ใช้ในตัวคำนวณคะแนนร้านเท่านั้น (FreshMarketSeller::ratingTotals / StoreRating::storeTotals)
     *
     * @param  string  $column  vendor_store_id | fresh_market_seller_id
     * @param  bool  $lock  true = อ่านค่าล่าสุดที่ commit แล้ว (ใช้ตอนเขียนค่าเฉลี่ย: รีวิวใหม่กับการลดดาวเข้าพร้อมกัน
     *                      ฝั่งที่คำนวณทีหลังต้องเห็นอีกฝั่ง)
     * @return array<int, int>
     */
    public static function penaltyStars(string $column, int $shopId, bool $lock = false): array
    {
        return static::query()
            ->where($column, $shopId)
            ->where('status', self::STATUS_PENALIZED)
            ->whereNotNull('penalty_stars')
            ->when($lock, fn ($query) => $query->sharedLock())
            ->toBase()
            ->pluck('penalty_stars')
            ->countBy(fn ($stars) => (int) $stars)
            ->all();
    }

    /**
     * ค่าเฉลี่ยจากผลรวมดาว + จำนวน (ปัดครั้งเดียวที่นี่)
     */
    public static function averageOf(float $sum, int $count): float
    {
        return $count > 0 ? round($sum / $count, 2) : 0.0;
    }
}
