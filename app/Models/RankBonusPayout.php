<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอจ่ายโบนัสยศ 1 ก้อน (รออนุมัติ → จ่ายแล้ว / ไม่จ่าย)
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $rank_bonus_id
 * @property int|null $rank_id
 * @property string $bonus_name
 * @property string $bonus_type
 * @property string $amount
 * @property string|null $period
 * @property string $status
 */
class RankBonusPayout extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'user_id', 'rank_bonus_id', 'rank_id', 'bonus_name', 'bonus_type', 'amount', 'period', 'dedupe_key',
        'status', 'decided_by', 'decided_at', 'reject_reason', 'wallet_transaction_id', 'platform_transaction_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'decided_at' => 'datetime',
    ];

    /** ผู้รับโบนัส (รวมบัญชีที่ลบแล้ว เพื่อให้ประวัติยังอ่านได้) */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function rank(): BelongsTo
    {
        return $this->belongsTo(Rank::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** เฉพาะคำขอที่ยังรอแอดมินตัดสินใจ */
    public function scopePending($query)
    {
        return $query->where('status', self::PENDING);
    }
}
