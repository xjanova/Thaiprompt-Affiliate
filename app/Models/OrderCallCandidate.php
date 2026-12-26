<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ICE candidate ที่ฝั่งหนึ่งของสายส่งให้อีกฝั่ง (เก็บชั่วคราว — ล้างทิ้งพร้อม SDP)
 *
 * @property int $id
 * @property int $call_id
 * @property int $from_user_id
 * @property string $candidate JSON ของ RTCIceCandidateInit
 */
class OrderCallCandidate extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'order_call_candidates';

    protected $fillable = [
        'call_id',
        'from_user_id',
        'candidate',
    ];

    protected $casts = [
        'call_id' => 'integer',
        'from_user_id' => 'integer',
    ];
}
