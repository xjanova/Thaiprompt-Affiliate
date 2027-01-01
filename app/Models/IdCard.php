<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * บัตรที่ออกให้ผู้ใช้ (บัตรสมาชิก / บัตรไรเดอร์) — เก็บแค่รหัสสุ่มใน QR
 *
 * @property int $id
 * @property int $user_id
 * @property string $type member|rider
 * @property string $token รหัสใน QR
 * @property array{z: float, x: float, y: float, photo: string}|null $photo_crop ซูมและตำแหน่งรูปที่เจ้าของบัตรปรับเอง
 * @property \Carbon\Carbon $updated_at
 */
class IdCard extends Model
{
    protected $fillable = ['user_id', 'type', 'token', 'photo_crop'];

    protected $casts = ['photo_crop' => 'array'];

    /** รหัสใหม่ เดาไล่เลขไม่ได้ */
    public static function newToken(): string
    {
        return Str::lower(Str::random(16));
    }

    /**
     * เจ้าของบัตร (รวมบัญชีที่ถูกลบ เพื่อบอกคนสแกนได้ว่าบัตรใช้ไม่ได้แล้ว)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
