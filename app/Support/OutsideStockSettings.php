<?php

namespace App\Support;

use App\Models\MarketplaceSetting;

/**
 * ค่าตั้งของสินค้าลิงก์ Lazada: ซ่อนชิ้นที่ซื้อไม่ได้แล้ว และปรับราคาตาม Lazada (หน้า Lazada Hub → เช็กสต็อกสินค้าลิงก์)
 */
class OutsideStockSettings
{
    private const KEY_HIDE = 'lazada_stock_hide';

    private const KEY_DAYS = 'lazada_stock_hide_days';

    private const KEY_PRICES = 'lazada_price_follow';

    private const KEY_LAST_RUN = 'lazada_stock_last_run';

    public const MIN_DAYS = 2;

    public const MAX_DAYS = 14;

    public const DEFAULT_DAYS = 3;

    /**
     * ซ่อนจากหน้าร้านจริงไหม · ค่าเริ่มต้น = ปิด (ตรวจและนับอย่างเดียว ไม่มีสินค้าชิ้นไหนหายไป)
     */
    public static function hiding(): bool
    {
        return (bool) MarketplaceSetting::get(self::KEY_HIDE, false);
    }

    /**
     * Lazada ไม่ตอบติดกันกี่วันจึงซ่อน
     */
    public static function days(): int
    {
        return max(self::MIN_DAYS, min(self::MAX_DAYS, (int) MarketplaceSetting::get(self::KEY_DAYS, self::DEFAULT_DAYS)));
    }

    /**
     * ปรับราคาบนหน้าร้านตามที่ Lazada ตอบไหม · ค่าเริ่มต้น = ปิด (นับชิ้นที่ราคาไม่ตรงอย่างเดียว ไม่แก้ราคา)
     */
    public static function followPrices(): bool
    {
        return (bool) MarketplaceSetting::get(self::KEY_PRICES, false);
    }

    public static function saveFollowPrices(bool $follow): void
    {
        MarketplaceSetting::set(self::KEY_PRICES, $follow ? '1' : '0', 'boolean', 'ปรับราคาสินค้าลิงก์ตามราคาที่ Lazada ตอบ');
    }

    public static function save(bool $hiding, int $days): void
    {
        MarketplaceSetting::set(self::KEY_HIDE, $hiding ? '1' : '0', 'boolean', 'ซ่อนสินค้าลิงก์ Lazada ที่ซื้อไม่ได้แล้ว');
        MarketplaceSetting::set(self::KEY_DAYS, (string) $days, 'integer', 'Lazada ไม่ตอบติดกันกี่วันจึงซ่อน');
    }

    /**
     * @return array{at: string, asked: int, seen: int, sold_out: int, missing: int, repriced?: int, error: ?string, odd: bool}|null
     */
    public static function lastRun(): ?array
    {
        $run = MarketplaceSetting::get(self::KEY_LAST_RUN);

        return is_array($run) && isset($run['at']) ? $run : null;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    public static function rememberRun(array $run): void
    {
        MarketplaceSetting::set(self::KEY_LAST_RUN, json_encode(['at' => now()->toIso8601String()] + $run, JSON_UNESCAPED_UNICODE), 'json', 'ผลตรวจสต็อกสินค้าลิงก์ Lazada รอบล่าสุด');
    }
}
