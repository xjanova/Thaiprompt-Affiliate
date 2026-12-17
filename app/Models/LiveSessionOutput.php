<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * การส่งต่อไลฟ์ 1 ปลายทางของไลฟ์ 1 ครั้ง พร้อมยอดค่าบริการที่คิดไปแล้ว
 *
 * @property int $id
 * @property int $live_session_id
 * @property int|null $destination_id
 * @property string $platform
 * @property string $label
 * @property string|null $cf_output_uid รหัส output ของ Cloudflare Stream
 * @property string $status pending | active | stopped | failed
 * @property string $billing_mode free | per_minute | pass
 * @property string $rate_per_minute บาทต่อนาที (ล็อกตอนเริ่มส่ง)
 * @property int $billed_minutes นาทีที่คิดเงินไปแล้ว
 * @property string $fee_amount ค่าบริการรวมที่ตัดไปแล้ว
 */
class LiveSessionOutput extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_STOPPED = 'stopped';

    public const STATUS_FAILED = 'failed';

    protected $table = 'live_session_outputs';

    protected $fillable = [
        'live_session_id',
        'destination_id',
        'platform',
        'label',
    ];

    protected $casts = [
        'rate_per_minute' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'billed_minutes' => 'integer',
        'started_at' => 'datetime',
        'stopped_at' => 'datetime',
    ];

    /**
     * ไลฟ์ของการส่งต่อนี้
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }

    /**
     * ปลายทางที่ร้านบันทึกไว้ (อาจถูกลบไปแล้ว)
     */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(LiveRestreamDestination::class, 'destination_id');
    }
}
