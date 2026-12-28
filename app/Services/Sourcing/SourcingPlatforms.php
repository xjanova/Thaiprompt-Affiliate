<?php

namespace App\Services\Sourcing;

/**
 * ทะเบียนแพลตฟอร์มต้นทางที่รองรับ
 */
class SourcingPlatforms
{
    /** @var array<string, class-string<SourcingPlatform>> */
    private const MAP = ['lazada' => LazadaSource::class];

    public static function get(string $key): SourcingPlatform
    {
        $class = self::MAP[$key] ?? throw new SourcingException('ยังไม่รองรับแพลตฟอร์มนี้');

        return new $class;
    }

    /**
     * หาแพลตฟอร์มจากลิงก์สินค้า
     *
     * @return array{platform: string, url: string, item_id: string}|null
     */
    public static function fromUrl(string $url): ?array
    {
        foreach (array_keys(self::MAP) as $key) {
            if ($found = self::get($key)->parseUrl($url)) {
                return ['platform' => $key] + $found;
            }
        }

        return null;
    }
}
