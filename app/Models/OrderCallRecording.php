<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ไฟล์เสียงของสายโทร 1 ฝั่ง (เสียงในไฟล์มีทั้งสองคน) — เปลี่ยนสถานะผ่าน App\Services\OrderChat\CallRecordingService เท่านั้น
 *
 * recording (กำลังรับเสียง พักไฟล์ในเครื่อง) → uploading → stored (อยู่บน R2) → deleted (ครบกำหนด)
 * failed = ไฟล์พักหายก่อนส่งขึ้น R2
 *
 * @property int $id
 * @property int $call_id
 * @property int $user_id เจ้าของเครื่องที่อัด
 * @property string $nonce
 * @property string $status
 * @property string $extension
 * @property string $mime
 * @property string|null $path ที่อยู่บน R2
 * @property int $next_seq
 * @property int $bytes
 * @property \Illuminate\Support\Carbon|null $finished_at
 * @property \Illuminate\Support\Carbon|null $stored_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class OrderCallRecording extends Model
{
    public const STATUS_RECORDING = 'recording';

    public const STATUS_UPLOADING = 'uploading';

    public const STATUS_STORED = 'stored';

    public const STATUS_FAILED = 'failed';

    public const STATUS_DELETED = 'deleted';

    protected $table = 'order_call_recordings';

    protected $fillable = [
        'call_id', 'user_id', 'nonce', 'status', 'extension', 'mime', 'path',
        'next_seq', 'bytes', 'finished_at', 'stored_at', 'deleted_at',
    ];

    protected $casts = [
        'call_id' => 'integer',
        'user_id' => 'integer',
        'next_seq' => 'integer',
        'bytes' => 'integer',
        'finished_at' => 'datetime',
        'stored_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function call(): BelongsTo
    {
        return $this->belongsTo(OrderCall::class, 'call_id');
    }

    public function playable(): bool
    {
        return $this->status === self::STATUS_STORED && $this->path !== null;
    }
}
