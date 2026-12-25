<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 🧾 คำขอยืนยันว่าร้านจดทะเบียน VAT — ดูขั้นตอนใน App\Services\Shop\StoreVatRequestService
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id
 * @property string $tax_id เลข 13 หลัก
 * @property string $registered_name ชื่อผู้ประกอบการตาม ภ.พ.20
 * @property string|null $document_path รูป ภ.พ.20 (private disk)
 * @property string $status
 * @property string|null $reject_reason
 */
class StoreVatRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = ['store_id', 'user_id', 'tax_id', 'registered_name', 'document_path', 'status', 'reject_reason', 'reviewed_by', 'reviewed_at'];

    protected $hidden = ['document_path'];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class, 'store_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }
}
