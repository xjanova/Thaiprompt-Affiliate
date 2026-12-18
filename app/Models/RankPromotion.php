<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class RankPromotion extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'from_rank_id',
        'to_rank_id',
        'promotion_type',
        'status',
        'purchase_amount',
        'payment_method',
        'transaction_id',
        'approved_by',
        'approved_at',
        'approval_notes',
        'rejection_reason',
        'rejected_at',
        'requirements_snapshot',
        'expires_at',
        'activated_at',
        'notes',
    ];

    protected $casts = [
        'purchase_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'expires_at' => 'datetime',
        'activated_at' => 'datetime',
        'requirements_snapshot' => 'array',
    ];

    /**
     * Get the user that owns this promotion
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the rank promoted from
     */
    public function fromRank(): BelongsTo
    {
        return $this->belongsTo(Rank::class, 'from_rank_id');
    }

    /**
     * Get the rank promoted to
     */
    public function toRank(): BelongsTo
    {
        return $this->belongsTo(Rank::class, 'to_rank_id');
    }

    /**
     * Get the admin who approved
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Scope for pending promotions
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for approved promotions
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope for active promotions
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for auto promotions
     */
    public function scopeAuto($query)
    {
        return $query->where('promotion_type', 'auto');
    }

    /**
     * Scope for manual promotions
     */
    public function scopeManual($query)
    {
        return $query->where('promotion_type', 'manual');
    }

    /**
     * Scope for purchase promotions
     */
    public function scopePurchase($query)
    {
        return $query->where('promotion_type', 'purchase');
    }

    /**
     * อนุมัติการเลื่อนยศ
     *
     * - ทำในทรานแซกชันเดียว ล็อกแถวตามคีย์หลัก แล้วเช็คสถานะใหม่หลังล็อก
     *   (กดซ้ำ / อนุมัติแถวที่ปฏิเสธไปแล้ว / อนุมัติพร้อมกันสองคน = ไม่มีผล)
     * - ยศปัจจุบันของผู้ใช้ต้องยังเป็น from_rank_id อยู่ ไม่งั้นการอนุมัติคำขอเก่า
     *   จะดึงยศผู้ใช้ย้อนลงไป
     * - ยศเก็บที่ users.current_rank_id ที่เดียว (ตาราง mlm_members ไม่มีคอลัมน์ rank_id
     *   โค้ดเดิมเขียนลงคอลัมน์นั้นจน SQL error หลังบันทึกแถวไปครึ่งหนึ่ง)
     */
    public function approve(User $admin, ?string $notes = null): bool
    {
        return DB::transaction(function () use ($admin, $notes) {
            $locked = static::whereKey($this->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'pending') {
                return false;
            }

            $user = User::whereKey($locked->user_id)->lockForUpdate()->first();
            if (! $user || (int) $user->current_rank_id !== (int) $locked->from_rank_id) {
                return false;
            }

            $locked->forceFill([
                'status' => 'approved',
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            $user->forceFill([
                'current_rank_id' => $locked->to_rank_id,
                'rank_updated_at' => now(),
            ])->save();

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /**
     * ปฏิเสธการเลื่อนยศ — ได้เฉพาะคำขอที่ยังรออยู่
     */
    public function reject(?string $reason = null): bool
    {
        $changed = static::whereKey($this->getKey())
            ->where('status', 'pending')
            ->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'rejected_at' => now(),
                'updated_at' => now(),
            ]);

        if ($changed) {
            $this->refresh();
        }

        return $changed > 0;
    }

    /**
     * เปิดใช้ยศทันที (ใช้โดย RankingService ตอนเลื่อนอัตโนมัติ / ซื้อยศ)
     * ยศเก็บที่ users.current_rank_id ที่เดียว
     */
    public function activate(): bool
    {
        $this->status = 'active';
        $this->activated_at = now();

        if (! $this->save()) {
            return false;
        }

        $this->user->forceFill([
            'current_rank_id' => $this->to_rank_id,
            'rank_updated_at' => now(),
        ])->save();

        return true;
    }

    /**
     * Check if promotion is expired
     */
    public function isExpired(): bool
    {
        if (! $this->expires_at) {
            return false;
        }

        return now()->isAfter($this->expires_at);
    }
}
