<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ออเดอร์ที่คำนวณคอม MLM ไม่สำเร็จตอนแบ่งเงิน (รอ mlm:retry-order-commissions)
 *
 * @property int $id
 * @property int $order_id
 * @property array $pv_data
 * @property string|null $error
 * @property int $attempts
 * @property \Illuminate\Support\Carbon|null $last_attempt_at
 * @property \Illuminate\Support\Carbon|null $resolved_at
 * @property string|null $resolution
 */
class MlmCommissionFailure extends Model
{
    public const MAX_ATTEMPTS = 10;

    protected $fillable = [
        'order_id',
        'pv_data',
        'error',
        'attempts',
        'last_attempt_at',
        'resolved_at',
        'resolution',
    ];

    protected $casts = [
        'pv_data' => 'array',
        'attempts' => 'integer',
        'last_attempt_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * จำออเดอร์ที่ล้ม (ล้มซ้ำ = อัปเดต error ล่าสุด ไม่สร้างแถวใหม่)
     */
    public static function record(Order $order, array $pvData, string $error): self
    {
        return static::updateOrCreate(
            ['order_id' => $order->id],
            ['pv_data' => $pvData, 'error' => mb_substr($error, 0, 2000), 'resolved_at' => null, 'resolution' => null]
        );
    }
}
