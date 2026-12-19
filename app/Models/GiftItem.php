<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * สติ๊กเกอร์ของขวัญในแคตตาล็อก (ทิปไรเดอร์/ร้าน + ของขวัญไลฟ์สด)
 *
 * @property int $id
 * @property string $code รหัสไม่ซ้ำ (ใช้อ้างอิงจากแอป/เว็บ)
 * @property string $name_th ชื่อภาษาไทย
 * @property string $emoji อีโมจิที่แสดง
 * @property string $animation คีย์แอนิเมชัน (heart|flower|coffee|bouquet|sports_car|whale|rocket|burst)
 * @property string $price_thb ราคาต่อชิ้น (บาท)
 * @property string $tier small|medium|large|legendary
 * @property bool $is_active เปิดขาย
 * @property int $sort_order ลำดับแสดง
 */
class GiftItem extends Model
{
    public const TIERS = ['small', 'medium', 'large', 'legendary'];

    public const TIER_LABELS = [
        'small' => 'เล็ก',
        'medium' => 'กลาง',
        'large' => 'ใหญ่',
        'legendary' => 'ตำนาน',
    ];

    /** คีย์แอนิเมชันที่หน้าเว็บ/แอปรู้จัก (ค่าอื่น = ระเบิดตามระดับ) */
    public const ANIMATIONS = ['heart', 'flower', 'coffee', 'bouquet', 'sports_car', 'whale', 'rocket', 'burst'];

    protected $table = 'gift_items';

    protected $fillable = [
        'code',
        'name_th',
        'emoji',
        'animation',
        'price_thb',
        'tier',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price_thb' => 'decimal:2',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * การส่งสติ๊กเกอร์นี้ทั้งหมด
     */
    public function sends(): HasMany
    {
        return $this->hasMany(GiftSend::class, 'gift_item_id');
    }

    /**
     * เฉพาะที่เปิดขาย เรียงตามลำดับ
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('price_thb');
    }

    /**
     * ภาพรวมที่เก็บติดรายการส่ง / แสดงผล (ไม่มีข้อมูลลับ)
     *
     * @return array{code: string, name_th: string, emoji: string, animation: string, tier: string}
     */
    public function snapshot(): array
    {
        return [
            'code' => (string) $this->code,
            'name_th' => (string) $this->name_th,
            'emoji' => (string) $this->emoji,
            'animation' => (string) $this->animation,
            'tier' => (string) $this->tier,
        ];
    }
}
