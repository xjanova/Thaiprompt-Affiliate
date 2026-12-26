<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ไรเดอร์คนโปรดของร้าน (2026-12-19)
 *
 * ร้าน = user_id เจ้าของร้าน (ร้าน e-commerce + ร้านตลาดไทยพร้อมของคนเดียวกันใช้รายการเดียวกัน)
 * ใช้จัดลำดับในหน้าต่าง "เลือกไรเดอร์" ตอนร้านกดเรียกไรเดอร์ — ไรเดอร์คนโปรดขึ้นก่อนเสมอ
 *
 * @property int $id
 * @property int $store_user_id
 * @property int $rider_id
 */
class StoreFavoriteRider extends Model
{
    protected $table = 'store_favorite_riders';

    protected $fillable = [
        'store_user_id',
        'rider_id',
    ];

    /**
     * เจ้าของร้าน
     */
    public function storeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'store_user_id');
    }

    /**
     * ไรเดอร์
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }
}
