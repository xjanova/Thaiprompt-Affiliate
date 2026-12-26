<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * แพ็กส่งต่อไลฟ์ของร้าน (ซื้อด้วยกระเป๋าเงิน ใช้ได้ตามจำนวนวัน)
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id ผู้ซื้อ
 * @property string $price ราคาที่จ่าย
 * @property int $days จำนวนวัน
 * @property \Carbon\Carbon|null $starts_at
 * @property \Carbon\Carbon|null $expires_at
 * @property int|null $wallet_transaction_id
 */
class LiveRestreamPass extends Model
{
    protected $table = 'live_restream_passes';

    protected $fillable = [
        'store_id',
        'user_id',
        'price',
        'days',
        'starts_at',
        'expires_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'days' => 'integer',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
