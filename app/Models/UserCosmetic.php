<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 🏅 ของแต่งเกียรติยศ 1 ชิ้นในตู้ของผู้รับ (สีชื่อ / ป้ายข้างชื่อ / กรอบรูป)
 *
 * ได้มาจากการที่คนอื่นซื้อให้เท่านั้น (GiftService) — ซื้อให้ตัวเองไม่ได้
 * หมดอายุ (expires_at ผ่านไปแล้ว) หรือถูกแอดมินเพิกถอน = ไม่แสดง แม้ is_equipped ยังเป็น true
 *
 * @property int $id
 * @property int $user_id เจ้าของ (ผู้รับ)
 * @property int|null $gift_item_id
 * @property int|null $gift_send_id
 * @property int|null $giver_user_id ผู้มอบ
 * @property string $kind name_color|badge|frame
 * @property array $snapshot {code, name_th, emoji, colors, effect}
 * @property \Illuminate\Support\Carbon|null $expires_at null = ถาวร
 * @property bool $is_equipped
 * @property \Illuminate\Support\Carbon|null $equipped_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revoke_reason
 */
class UserCosmetic extends Model
{
    protected $table = 'user_cosmetics';

    protected $fillable = [
        'user_id',
        'gift_item_id',
        'gift_send_id',
        'giver_user_id',
        'kind',
        'snapshot',
        'expires_at',
        'is_equipped',
        'equipped_at',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
    ];

    protected $casts = [
        'snapshot' => 'array',
        'expires_at' => 'datetime',
        'is_equipped' => 'boolean',
        'equipped_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'giver_user_id')->withTrashed();
    }

    public function giftItem(): BelongsTo
    {
        return $this->belongsTo(GiftItem::class, 'gift_item_id');
    }

    public function giftSend(): BelongsTo
    {
        return $this->belongsTo(GiftSend::class, 'gift_send_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lte(now());
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /**
     * ใช้งานได้ = ยังไม่หมดอายุ และไม่ถูกเพิกถอน
     */
    public function isUsable(): bool
    {
        return ! $this->isExpired() && ! $this->isRevoked();
    }

    /**
     * ยังใช้งานได้ (ไม่ถูกเพิกถอน + ถาวรหรือยังไม่หมดอายุ)
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
