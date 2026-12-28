<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 🎓 จุดเริ่มเรียนของผู้ใช้ 1 คน (1 แถวต่อคน)
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $audience ประเภทที่เลือกตอนสมัคร (คีย์เดียวกับ ClassroomPaths::PATHS)
 * @property \Illuminate\Support\Carbon|null $entered_at เข้าห้องเรียนครั้งแรก (null = ยังไม่เคย)
 */
class ClassroomStart extends Model
{
    protected $table = 'classroom_starts';

    protected $fillable = ['user_id', 'audience', 'entered_at'];

    protected $casts = [
        'user_id' => 'integer',
        'entered_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
