<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ร่างสินค้าที่น้อง Eve ช่วยลงให้จากรูปถ่าย
 *
 * @property int $id
 * @property string $uuid รหัสที่ส่งให้หน้าเว็บ
 * @property int $user_id เจ้าของร้าน (จาก Auth เท่านั้น)
 * @property string|null $open_key ร่างที่ยังไม่จบมีได้คนละ 1
 * @property string|null $channel shop|fresh
 * @property int|null $shop_id
 * @property string $status
 * @property array|null $data
 * @property string|null $asking
 * @property string|null $photo_path
 * @property string|null $studio_path
 * @property string $fee_amount
 * @property int $attempt
 * @property int|null $charge_tx_id
 * @property int|null $refund_tx_id
 * @property int|null $product_id
 * @property int|null $listing_id
 * @property string|null $failure_code
 * @property string|null $failure_message
 * @property \Carbon\Carbon|null $processing_at
 * @property \Carbon\Carbon|null $finished_at
 */
class EveProductDraft extends Model
{
    public const CHANNEL_SHOP = 'shop';

    public const CHANNEL_FRESH = 'fresh';

    public const COLLECTING = 'collecting';

    public const PROCESSING = 'processing';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** สถานะที่ร้านแก้ข้อมูลและกด OK ได้ */
    public const EDITABLE = [self::COLLECTING, self::FAILED];

    protected $table = 'eve_product_drafts';

    /**
     * เขียนผ่าน forceFill ในบริการของน้อง Eve เท่านั้น — ไม่เปิดให้ mass assign จาก request
     *
     * @var array<int, string>
     */
    protected $guarded = ['*'];

    protected $casts = [
        'data' => 'array',
        'fee_amount' => 'decimal:2',
        'attempt' => 'integer',
        'processing_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** ร่างที่ยังไม่จบของสมาชิกคนนี้ */
    public function scopeOpenFor(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId)->where('open_key', self::openKey($userId));
    }

    public static function openKey(int $userId): string
    {
        return 'user:'.$userId;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function isFresh(): bool
    {
        return $this->channel === self::CHANNEL_FRESH;
    }

    /** ค่าหนึ่งช่องของข้อมูลสินค้า (null = ยังไม่ได้บอก) */
    public function field(string $key): mixed
    {
        return ($this->data ?? [])[$key] ?? null;
    }
}
