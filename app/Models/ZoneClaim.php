<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * การจองอำเภอของผู้จัดการเขต — 1 อำเภอมีเจ้าของได้คนเดียว
 *
 * @property int $id
 * @property int $user_id
 * @property string $amp_code รหัสอำเภอ 4 หลัก
 * @property string $pro_code รหัสจังหวัด 2 หลัก
 */
class ZoneClaim extends Model
{
    protected $table = 'zone_claims';

    protected $fillable = [
        'user_id',
        'amp_code',
        'pro_code',
    ];

    /**
     * ผู้จอง
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
