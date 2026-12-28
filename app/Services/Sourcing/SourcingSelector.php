<?php

namespace App\Services\Sourcing;

use App\Models\Sourcing\SourcedProduct;
use App\Support\SourcingSettings;

/**
 * คัดของจากหน้ารายการ: ขายดีจริง ไม่ต้องห้าม ยังไม่มีในร้าน และ "แบบเดียวกันเอาชิ้นที่ถูกสุด"
 */
class SourcingSelector
{
    /** ชื่อคล้ายกันตั้งแต่เท่านี้ถือเป็นของแบบเดียวกัน */
    private const SAME_KIND = 0.45;

    /**
     * @param  array<int, array<string, mixed>>  $items  จาก SourcingPlatform::listing()
     * @param  array<int, string>  $recentNames  ชื่อของที่เพิ่งนำเข้าหมวดนี้ (กันของแบบเดียวกันเข้าซ้ำทุกวัน)
     * @return array<int, array<string, mixed>>
     */
    public function pick(string $platform, array $items, int $limit, array $recentNames = [], ?float $budget = null): array
    {
        $s = SourcingSettings::all();
        $blocked = SourcingSettings::blockedWords($s['blocked_words']);
        $known = SourcedProduct::where('platform', $platform)->whereIn('item_id', array_column($items, 'item_id') ?: ['-'])
            ->pluck('item_id')->flip();
        $maxPrice = $budget !== null ? min($s['max_price'], $budget) : $s['max_price'];

        $pool = array_values(array_filter($items, fn ($i) => $i['in_stock'] && ! $i['app_only']
            && $i['sold'] > $s['min_sold']
            && $i['rating'] >= $s['min_rating']
            && $i['price'] >= $s['min_price'] && $i['price'] <= $maxPrice
            && ! isset($known[$i['item_id']])
            && self::blockedWord($i['name'], $blocked) === null));

        // ถูกสุดเป็นตัวแทนของกลุ่ม แล้วค่อยเรียงกลุ่มตามยอดขาย
        usort($pool, fn ($a, $b) => [$a['price'], -$a['sold']] <=> [$b['price'], -$b['sold']]);
        $taken = array_map(self::grams(...), $recentNames);
        $picked = [];
        foreach ($pool as $item) {
            $grams = self::grams($item['name']);
            foreach ($taken as $other) {
                if (self::similar($grams, $other) >= self::SAME_KIND) {
                    continue 2;
                }
            }
            $taken[] = $grams;
            $picked[] = $item;
        }
        usort($picked, fn ($a, $b) => $b['sold'] <=> $a['sold']);

        return array_slice($picked, 0, max(0, $limit));
    }

    /**
     * @param  array<int, string>  $blocked
     */
    public static function blockedWord(string $name, array $blocked): ?string
    {
        $name = mb_strtolower($name);
        foreach ($blocked as $word) {
            // คำอังกฤษเทียบทั้งคำ (pod ต้องไม่ตัด tripod / podcast)
            $hit = preg_match('/^[a-z0-9 \-]+$/', $word)
                ? preg_match('/(?<![a-z0-9])'.preg_quote($word, '/').'(?![a-z0-9])/', $name) === 1
                : str_contains($name, $word);
            if ($hit) {
                return $word;
            }
        }

        return null;
    }

    /** @return array<string, true> คู่ตัวอักษรของชื่อ (ใช้ได้ทั้งไทยที่ไม่เว้นวรรคและอังกฤษ) */
    private static function grams(string $name): array
    {
        $chars = mb_str_split((string) preg_replace('/[^\p{L}\p{M}]+/u', '', mb_strtolower($name)));
        $out = [];
        for ($i = 0, $n = count($chars) - 1; $i < $n; $i++) {
            $out[$chars[$i].$chars[$i + 1]] = true;
        }

        return $out;
    }

    /**
     * @param  array<string, true>  $a
     * @param  array<string, true>  $b
     */
    private static function similar(array $a, array $b): float
    {
        $total = count($a) + count($b);

        return $total === 0 ? 0.0 : 2 * count(array_intersect_key($a, $b)) / $total;
    }
}
