<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ปลายทางส่งต่อไลฟ์ที่ร้านบันทึกไว้ (Facebook / YouTube / TikTok / กำหนดเอง)
 *
 * @property int $id
 * @property int $store_id
 * @property string $platform facebook | youtube | tiktok | custom
 * @property string $label ชื่อที่ร้านตั้ง
 * @property string $rtmp_url ที่อยู่เซิร์ฟเวอร์ของปลายทาง
 * @property string $stream_key คีย์ของปลายทาง (เข้ารหัส ซ่อนจาก JSON)
 * @property bool $is_active
 */
class LiveRestreamDestination extends Model
{
    public const PLATFORMS = ['facebook', 'youtube', 'tiktok', 'custom'];

    protected $table = 'live_restream_destinations';

    protected $fillable = [
        'store_id',
        'platform',
        'label',
        'rtmp_url',
        'stream_key',
        'is_active',
    ];

    protected $hidden = ['stream_key'];

    protected $casts = [
        'stream_key' => 'encrypted',
        'is_active' => 'boolean',
    ];

    /**
     * ร้านเจ้าของปลายทาง
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class, 'store_id');
    }

    /**
     * คีย์แบบปิดบัง (แสดง 4 ตัวท้าย) สำหรับหน้าจัดการ
     */
    public function maskedKey(): string
    {
        $key = (string) $this->stream_key;

        return mb_strlen($key) <= 4 ? '••••' : '••••'.mb_substr($key, -4);
    }
}
