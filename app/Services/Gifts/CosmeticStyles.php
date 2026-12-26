<?php

namespace App\Services\Gifts;

use App\Models\GiftItem;

/**
 * 🎨 รูปแบบของแต่งเกียรติยศ (สี + เอฟเฟกต์) — ตรวจ/ทำความสะอาดที่เดียว ใช้ทั้งแอดมิน แคตตาล็อก และตอนแสดงผล
 *
 * ความปลอดภัย: สีรับเฉพาะ #RRGGBB และเอฟเฟกต์รับเฉพาะค่าที่รู้จัก
 * → หน้าเว็บประกอบ style (linear-gradient) จากค่าที่ผ่านตรงนี้เท่านั้น ฉีด CSS ไม่ได้
 */
class CosmeticStyles
{
    public const MAX_COLORS = 6;

    /** เอฟเฟกต์ที่ใช้ได้ต่อชนิด (ตัวแรก = ค่าเริ่มต้น) */
    public const EFFECTS = [
        GiftItem::KIND_NAME_COLOR => ['none', 'shimmer', 'glow', 'pulse'],
        GiftItem::KIND_BADGE => ['shimmer', 'none', 'glow', 'pulse', 'bounce'],
        GiftItem::KIND_FRAME => ['spin', 'none', 'glow', 'pulse'],
    ];

    public const EFFECT_LABELS = [
        'none' => 'นิ่ง',
        'shimmer' => 'ประกายวิ่ง',
        'glow' => 'เรืองแสง',
        'pulse' => 'เต้นเป็นจังหวะ',
        'spin' => 'หมุนรอบ',
        'bounce' => 'เด้ง',
    ];

    /** สีสำรองเมื่อข้อมูลเสีย (ทองอ่อน) */
    public const FALLBACK_COLOR = '#D4A017';

    /**
     * ทำความสะอาด style ของชนิดนั้น
     *
     * @param  array<string, mixed>  $style
     * @return array{colors: array<int, string>, effect: string}
     */
    public static function sanitize(string $kind, array $style): array
    {
        $colors = self::parseColors($style['colors'] ?? []);
        if ($colors === []) {
            $colors = [self::FALLBACK_COLOR];
        }

        $allowed = self::EFFECTS[$kind] ?? ['none'];
        $effect = is_string($style['effect'] ?? null) && in_array($style['effect'], $allowed, true) ? $style['effect'] : $allowed[0];

        return ['colors' => $colors, 'effect' => $effect];
    }

    /**
     * รับได้ทั้ง array หรือข้อความคั่นด้วยจุลภาค/ช่องว่าง ("#ff0000, #00ff00") → ['#FF0000', '#00FF00']
     *
     * @return array<int, string>
     */
    public static function parseColors(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\s,]+/', $raw) ?: [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $value) {
            $value = strtoupper(trim((string) $value));
            if (preg_match('/^#[0-9A-F]{6}$/', $value)) {
                $out[] = $value;
            }
            if (count($out) >= self::MAX_COLORS) {
                break;
            }
        }

        return $out;
    }

    /**
     * background-image สำหรับสีชื่อ/ป้าย/กรอบ (ค่าผ่าน sanitize แล้วเท่านั้น)
     *
     * @param  array<int, string>  $colors
     */
    public static function gradient(array $colors, string $direction = '90deg'): string
    {
        $colors = self::parseColors($colors) ?: [self::FALLBACK_COLOR];
        if (count($colors) === 1) {
            $colors[] = $colors[0];
        }
        // สีวนกลับตัวแรก — แอนิเมชันเลื่อน background ต่อกันเนียน
        $colors[] = $colors[0];

        return 'linear-gradient('.$direction.', '.implode(', ', $colors).')';
    }

    /**
     * conic-gradient สำหรับวงกรอบรูป
     *
     * @param  array<int, string>  $colors
     */
    public static function ring(array $colors): string
    {
        $colors = self::parseColors($colors) ?: [self::FALLBACK_COLOR];
        $colors[] = $colors[0];

        return 'conic-gradient(from 0deg, '.implode(', ', $colors).')';
    }
}
