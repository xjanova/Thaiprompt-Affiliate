<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ผู้สมัครเป็นผู้จัดการเขต — มีแถว = กดเข้ารับการสอบแล้ว (กติกาอยู่ที่ ZoneManagerQualification)
 *
 * @property int $user_id
 * @property \Carbon\Carbon $applied_at
 * @property \Carbon\Carbon|null $trial_started_at เริ่มจับเวลาทำผลงาน (null = ยังไม่เริ่ม)
 * @property \Carbon\Carbon|null $trial_ends_at
 * @property \Carbon\Carbon|null $passed_at เคยครบทุกข้อในรอบนี้แล้ว (ระบบไม่ปล่อยเขตคืน)
 * @property int|null $passed_bills บิลขั้นต่ำตอนที่ผ่าน — คืนเงินจนต่ำกว่านี้ = ไม่ถือว่าผ่านแล้ว
 * @property int $round รอบที่เท่าไร
 */
class ZoneManagerCandidate extends Model
{
    protected $table = 'zone_manager_candidates';

    protected $fillable = ['user_id', 'applied_at', 'trial_started_at', 'trial_ends_at', 'passed_at', 'passed_bills', 'round'];

    protected $casts = [
        'user_id' => 'integer',
        'applied_at' => 'datetime',
        'trial_started_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        'passed_at' => 'datetime',
        'passed_bills' => 'integer',
        'round' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
