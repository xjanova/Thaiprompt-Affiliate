<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * บัตรแนะนำตัวอิเล็กทรอนิกส์ของสมาชิก (คนละหนึ่งใบ)
 *
 * @property int $id
 * @property int $user_id
 * @property string $token รหัสสุ่มในลิงก์แชร์
 * @property string $design รหัสแบบบัตรใน config/business_cards.php
 * @property string|null $title ตำแหน่งที่สมาชิกพิมพ์เอง (ว่าง = ใช้ค่าตามประเภทสมาชิก)
 * @property string|null $line_id LINE ID ที่สมาชิกพิมพ์เอง (ไม่ใช่ users.line_user_id)
 * @property array<string, bool> $visible ช่องที่เปิดเผย
 * @property array<string, mixed>|null $layout ตำแหน่งรูปและข้อความที่ลากวางเอง
 * @property string|null $photo_path รูปที่อัปโหลดเฉพาะบัตร
 * @property bool $is_shared เปิดลิงก์สาธารณะอยู่ไหม
 * @property string|null $preview_hash
 */
class MemberBusinessCard extends Model
{
    protected $fillable = ['design', 'title', 'line_id', 'visible', 'layout', 'is_shared'];

    protected $casts = [
        'visible' => 'array',
        'layout' => 'array',
        'is_shared' => 'boolean',
    ];

    /** รหัสลิงก์แชร์ใหม่ */
    public static function newToken(): string
    {
        return Str::lower(Str::random(20));
    }

    /**
     * เจ้าของบัตร
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
