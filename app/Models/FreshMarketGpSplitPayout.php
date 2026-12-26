<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ส่วนแบ่ง GP ของออเดอร์ตลาดไทยพร้อม (เจ้าของตัดสิน 2026-12-19 ข้อ 3) — role/status ใช้ค่าเดียวกับ GpSplitPayout
 *
 * @property int $id
 * @property int $fresh_market_order_id
 * @property string $role
 * @property int $level
 * @property int|null $user_id
 * @property float $amount
 * @property string $status
 */
class FreshMarketGpSplitPayout extends Model
{
    protected $table = 'fresh_market_gp_split_payouts';

    protected $fillable = [
        'fresh_market_order_id',
        'role',
        'level',
        'user_id',
        'mlm_member_id',
        'percentage',
        'gp_amount',
        'amount',
        'status',
        'note',
        'wallet_transaction_id',
    ];

    protected $casts = [
        'level' => 'integer',
        'percentage' => 'decimal:4',
        'gp_amount' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(FreshMarketOrder::class, 'fresh_market_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
