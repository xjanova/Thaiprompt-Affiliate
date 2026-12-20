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
 * @property string $kind sticker|name_color|badge|frame (3 อย่างหลัง = ของแต่งเกียรติยศ)
 * @property array|null $style ของแต่ง: {colors: string[], effect: string}
 * @property int|null $duration_days ของแต่ง: ใช้ได้กี่วัน (null = ถาวร)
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

    public const KIND_STICKER = 'sticker';

    public const KIND_NAME_COLOR = 'name_color';

    public const KIND_BADGE = 'badge';

    public const KIND_FRAME = 'frame';

    /** ของแต่งเกียรติยศ — ซื้อให้ตัวเองไม่ได้ ผู้รับเก็บไว้ในตู้ของแต่ง */
    public const COSMETIC_KINDS = [self::KIND_NAME_COLOR, self::KIND_BADGE, self::KIND_FRAME];

    public const KIND_LABELS = [
        self::KIND_STICKER => 'สติ๊กเกอร์',
        self::KIND_NAME_COLOR => 'สีชื่อ',
        self::KIND_BADGE => 'ป้ายข้างชื่อ',
        self::KIND_FRAME => 'กรอบรูป',
    ];

    protected $table = 'gift_items';

    protected $fillable = [
        'code',
        'kind',
        'name_th',
        'emoji',
        'animation',
        'style',
        'duration_days',
        'price_thb',
        'tier',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price_thb' => 'decimal:2',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'style' => 'array',
        'duration_days' => 'integer',
    ];

    /**
     * ของแต่งเกียรติยศ (สีชื่อ/ป้าย/กรอบรูป) หรือไม่
     */
    public function isCosmetic(): bool
    {
        return in_array((string) $this->kind, self::COSMETIC_KINDS, true);
    }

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
     * เฉพาะสติ๊กเกอร์ (ไม่รวมของแต่ง) — แอปรุ่นเก่าอ่าน items เป็นสติ๊กเกอร์ทั้งหมด
     */
    public function scopeStickers(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('kind', self::KIND_STICKER)->orWhereNull('kind'));
    }

    /**
     * เฉพาะของแต่งเกียรติยศ
     */
    public function scopeCosmetics(Builder $query): Builder
    {
        return $query->whereIn('kind', self::COSMETIC_KINDS);
    }

    /**
     * ภาพรวมที่เก็บติดรายการส่ง / แสดงผล (ไม่มีข้อมูลลับ)
     *
     * ของแต่งเพิ่ม kind/colors/effect/duration_days (สติ๊กเกอร์รูปแบบเดิม — แอปรุ่นเก่าไม่พัง)
     *
     * @return array{code: string, name_th: string, emoji: string, animation: string, tier: string}
     */
    public function snapshot(): array
    {
        $out = [
            'code' => (string) $this->code,
            'name_th' => (string) $this->name_th,
            'emoji' => (string) $this->emoji,
            'animation' => (string) $this->animation,
            'tier' => (string) $this->tier,
        ];

        if ($this->isCosmetic()) {
            $style = \App\Services\Gifts\CosmeticStyles::sanitize((string) $this->kind, (array) ($this->style ?? []));
            $out += [
                'kind' => (string) $this->kind,
                'colors' => $style['colors'],
                'effect' => $style['effect'],
                'duration_days' => $this->duration_days !== null ? (int) $this->duration_days : null,
            ];
        }

        return $out;
    }
}
