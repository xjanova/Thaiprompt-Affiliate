<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * รูปหลักที่ AI ไม่ให้ผ่าน แต่ร้านยืนยันใช้ — รอแอดมินตัดสิน
 *
 * @property int $id
 * @property string $product_name ชื่อสินค้าตอนส่งตรวจ
 * @property string $image_path รูปหลักตอนส่งตรวจ
 * @property string $issue ปัญหาที่ AI พบ
 * @property string $status pending|approved|rejected|replaced
 * @property bool $was_selling
 * @property string|null $note เหตุผลที่ไม่อนุมัติ
 */
class ProductPhotoReview extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** ร้านเปลี่ยนรูปหรือชื่อจนผ่าน AI แล้ว ไม่ต้องตัดสิน */
    public const REPLACED = 'replaced';

    protected $fillable = [
        'reviewable_type', 'reviewable_id', 'user_id', 'product_name', 'image_path', 'issue',
        'status', 'was_selling', 'reviewed_by', 'reviewed_at', 'note',
    ];

    protected $casts = [
        'was_selling' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** ลายเซ็นของสิ่งที่แอดมินเห็นบนหน้าจอ (ร้านเปลี่ยนรูประหว่างนั้น = ไม่ตรง) */
    public function seenKey(): string
    {
        return sha1($this->image_path.'|'.$this->product_name);
    }
}
