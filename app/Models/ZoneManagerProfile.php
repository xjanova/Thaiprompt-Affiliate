<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * โปรไฟล์ผู้จัดการเขตสายงาน (แผนที่เขต)
 *
 * @property int $id
 * @property int $user_id
 * @property string $display_name ชื่อที่แสดงบนแผนที่
 * @property string|null $photo_path รูปที่อัปโหลด (disk public)
 * @property string|null $color สีประจำตัว #RRGGBB
 * @property string|null $office_name ชื่อออฟฟิศ
 * @property string|null $office_address ที่อยู่ออฟฟิศ (จาก Google Maps)
 * @property string|null $office_hours เวลาทำการ
 * @property float|null $office_lat
 * @property float|null $office_lng
 */
class ZoneManagerProfile extends Model
{
    protected $table = 'zone_manager_profiles';

    protected $fillable = [
        'user_id',
        'display_name',
        'photo_path',
        'color',
        'office_name',
        'office_address',
        'office_hours',
        'office_lat',
        'office_lng',
    ];

    protected $casts = [
        'office_lat' => 'float',
        'office_lng' => 'float',
    ];

    /**
     * เจ้าของโปรไฟล์
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * URL รูปที่แสดง — รูปที่อัปโหลดในแผนที่ก่อน ไม่มีก็ใช้รูปโปรไฟล์สมาชิก
     */
    public function photoUrl(): string
    {
        if ($this->photo_path) {
            return Storage::disk('public')->url($this->photo_path).'?v='.($this->updated_at?->timestamp ?? 0);
        }

        return (string) ($this->user?->profile_picture_url ?? '');
    }

    /**
     * มีหมุดออฟฟิศหรือยัง
     */
    public function hasOffice(): bool
    {
        return $this->office_lat !== null && $this->office_lng !== null;
    }
}
