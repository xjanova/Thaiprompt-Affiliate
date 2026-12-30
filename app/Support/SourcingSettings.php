<?php

namespace App\Support;

use App\Models\MarketplaceSetting;

/**
 * ค่าตั้งของระบบหาสินค้าจากแพลตฟอร์มอื่น — ทุกที่อ่านผ่านคลาสนี้ (marketplace_settings ทับ config/sourcing.php)
 *
 * กำไร % และการปัดเศษใช้คีย์เดียวกับ Lazada Hub เดิม จะได้มีตัวเลขกำไรชุดเดียว
 */
class SourcingSettings
{
    private const PREFIX = 'sourcing_';

    public const KEY_MARKUP = 'lazada_default_markup_percent';

    public const KEY_ROUNDING = 'lazada_price_rounding';

    /** @var array<string, array{0: string, 1: float|int, 2: float|int}> ชนิด + ขอบเขตของค่าตัวเลข */
    private const NUMBERS = [
        'daily_per_category' => ['int', 0, 200],
        'min_sold' => ['int', 0, 1000000],
        'min_rating' => ['float', 0, 5],
        'min_price' => ['float', 0, 1000000],
        'max_price' => ['float', 1, 1000000],
        'min_profit' => ['float', 0, 100000],
        'page_gap_seconds' => ['int', 0, 3600],
        'recheck_hours' => ['int', 6, 168],
        'stale_hours' => ['int', 24, 720],
        'order_check_minutes' => ['int', 0, 1440],
        'max_products' => ['int', 0, 100000],
        'cost_tolerance_percent' => ['float', 0, 50],
        'buy_max_order' => ['float', 0, 50000],
        'buy_max_day' => ['float', 0, 500000],
    ];

    private const CHOICES = [
        'shipping_mode' => ['included', 'separate'],
        'image_mode' => ['link', 'main', 'all'],
        'buy_mode' => ['off', 'confirm', 'auto'],
    ];

    private const FLAGS = ['enabled', 'eve_search', 'vat_add', 'vat_claimable'];

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $saved = MarketplaceSetting::where('setting_key', 'like', self::PREFIX.'%')
            ->orWhereIn('setting_key', [self::KEY_MARKUP, self::KEY_ROUNDING])
            ->pluck('setting_value', 'setting_key');

        $out = [];
        foreach ((array) config('sourcing.defaults') as $key => $default) {
            $out[$key] = self::clean($key, $saved[self::PREFIX.$key] ?? $default, $default);
        }
        $out['markup_percent'] = self::clamp($saved[self::KEY_MARKUP] ?? 20, 0, 500, 20);
        $rounding = (string) ($saved[self::KEY_ROUNDING] ?? 'baht');
        $out['rounding'] = in_array($rounding, ['none', 'baht', 'ten', 'nine'], true) ? $rounding : 'baht';

        return $out;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /**
     * @param  array<string, mixed>  $values  เฉพาะคีย์ที่รู้จัก
     */
    public static function save(array $values): void
    {
        foreach ((array) config('sourcing.defaults') as $key => $default) {
            if (array_key_exists($key, $values)) {
                $value = self::clean($key, $values[$key], $default);
                MarketplaceSetting::set(self::PREFIX.$key, is_bool($value) ? ($value ? '1' : '0') : (string) $value);
            }
        }
        if (array_key_exists('markup_percent', $values)) {
            MarketplaceSetting::set(self::KEY_MARKUP, (string) self::clamp($values['markup_percent'], 0, 500, 20), 'decimal', 'เปอร์เซ็นต์บวกกำไรเริ่มต้น (โหมดขายเอง) (%)');
        }
        if (in_array($values['rounding'] ?? null, ['none', 'baht', 'ten', 'nine'], true)) {
            MarketplaceSetting::set(self::KEY_ROUNDING, $values['rounding'], 'string', 'กฎปัดเศษราคา');
        }
    }

    /**
     * @return array<int, string> คำต้องห้าม (ตัวเล็ก)
     */
    public static function blockedWords(?string $text = null): array
    {
        $text ??= (string) self::get('blocked_words');

        return array_values(array_unique(array_filter(array_map(
            fn ($w) => mb_strtolower(trim($w)),
            preg_split('/[\r\n,]+/u', $text) ?: []
        ))));
    }

    private static function clean(string $key, mixed $value, mixed $default): mixed
    {
        if (in_array($key, self::FLAGS, true)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        if (isset(self::CHOICES[$key])) {
            return in_array($value, self::CHOICES[$key], true) ? $value : $default;
        }
        if (isset(self::NUMBERS[$key])) {
            [$type, $min, $max] = self::NUMBERS[$key];
            $n = self::clamp($value, $min, $max, $default);

            return $type === 'int' ? (int) $n : $n;
        }

        return mb_substr((string) $value, 0, 5000);
    }

    private static function clamp(mixed $value, float $min, float $max, float $default): float
    {
        return is_numeric($value) ? max($min, min($max, (float) $value)) : $default;
    }
}
