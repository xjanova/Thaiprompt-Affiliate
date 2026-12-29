<?php

namespace App\Support;

use App\Models\ServiceCategory;
use App\Services\ServiceTrades\TradeCatalog;

/**
 * 🎨 รูปประจำอาชีพ (ชุดครีม-ทองเดียวกับแอป) — public/images/nova/trades/{อาชีพ}.webp และ {อาชีพ}-sm.webp
 *
 * ลำดับ: ไอคอนที่แอดมินตั้งเอง → รูปของอาชีพ → ไอคอน .svg เดิม → null (หน้าเว็บใช้ไอคอนเส้นแทน)
 */
class TradeArt
{
    private const DIR = 'images/nova/trades/';

    /** ไอคอนที่ระบบใส่ให้ตอนสร้างหมวด (ไม่ใช่ของที่แอดมินเลือกเอง) */
    private const STOCK_ICON = '/icons/services/';

    /** รูปใหญ่ (หัวหน้าเพจ การ์ดที่ไม่มีรูป) 320px */
    public static function large(?ServiceCategory $category): ?string
    {
        return self::pick($category, '');
    }

    /** รูปเล็ก (ช่องเลือกอาชีพ แถวงาน) 128px */
    public static function small(?ServiceCategory $category): ?string
    {
        return self::pick($category, '-sm');
    }

    /** ช่องนี้เป็นรูปโปร่งของชุด (วางบนพื้นอ่อนโดยเว้นขอบ) ไม่ใช่ไอคอนวงกลมเต็มช่อง */
    public static function isArt(?string $url): bool
    {
        return $url !== null && str_contains($url, self::DIR);
    }

    private static function pick(?ServiceCategory $category, string $size): ?string
    {
        if (! $category) {
            return null;
        }

        $icon = '/'.ltrim((string) $category->icon, '/');
        $isSvg = str_ends_with($icon, '.svg');
        if ($isSvg && ! str_starts_with($icon, self::STOCK_ICON)) {
            return asset(ltrim($icon, '/'));
        }

        $slug = app(TradeCatalog::class)->slugFor($category->slug, $category->name) ?? 'others';
        $file = self::DIR.$slug.$size.'.webp';
        if (is_file(public_path($file))) {
            return asset($file);
        }

        return $isSvg ? asset(ltrim($icon, '/')) : null;
    }
}
