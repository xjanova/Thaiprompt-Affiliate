<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ไรเดอร์คนโปรดของลูกค้า (2026-12-20)
 *
 * เพิ่มได้เฉพาะไรเดอร์ที่เคยส่งของให้ลูกค้าคนนั้นสำเร็จ (กดหัวใจ 💛 ที่หน้าออเดอร์ที่ส่งถึงแล้ว)
 * ใช้ตอนสั่งซื้อ: ลูกค้าเลือกไรเดอร์คนโปรด 1 คนล็อกไว้กับออเดอร์ได้ (เฉพาะคนที่ว่างตอนนี้)
 *
 * @property int $id
 * @property int $user_id
 * @property int $rider_id
 */
class CustomerFavoriteRider extends Model
{
    protected $table = 'customer_favorite_riders';

    protected $fillable = [
        'user_id',
        'rider_id',
    ];

    /**
     * ลูกค้า
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ไรเดอร์
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }
}
