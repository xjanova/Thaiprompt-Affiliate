<?php

namespace App\Services\FreshMarketBot;

/**
 * 📚 คลังคำสินค้า — บอกว่าคำในข้อความเป็น "ของตลาดไทยพร้อม" หรือ "สินค้าในเว็บ"
 *
 * จับแบบคำยาวชนะก่อน ทั้งสองฝั่งพร้อมกัน แล้วกลืนคำที่จับได้ออกจากข้อความ
 * → "ข้าวกล้อง" = ของสด (ไม่โดน "กล้อง") · "เครื่องปั่นผลไม้" = สินค้าในเว็บ (ไม่โดน "ผลไม้")
 */
class GoodsLexicon
{
    public const FRESH = 'fresh';

    public const ONLINE = 'online';

    public const NEUTRAL = 'neutral';

    /** @var array<string, string>|null คำ → ฝั่ง (เรียงจากคำยาวไปสั้น) */
    private ?array $words = null;

    /**
     * @return array{fresh: array<int, string>, online: array<int, string>, rest: string} rest = ข้อความที่เหลือหลังตัดคำสินค้าออก
     */
    public function scan(string $text): array
    {
        $rest = mb_strtolower($text);
        $found = [self::FRESH => [], self::ONLINE => [], self::NEUTRAL => []];

        foreach ($this->words() as $word => $side) {
            $word = (string) $word;
            if (! str_contains($rest, $word)) {
                continue;
            }

            // คำอังกฤษต้องเป็นคำเต็ม ("cap" ต้องไม่โดน "cappuccino")
            // คำไทยห้ามมีสระบน/ล่างหรือวรรณยุกต์ต่อท้าย ("หมู" ต้องไม่โดน "หมู่บ้าน")
            $pattern = preg_match('/^[a-z0-9 \-]+$/', $word)
                ? '/(?<![a-z0-9])'.preg_quote($word, '/').'(?![a-z0-9])/u'
                : '/'.preg_quote($word, '/').'(?![\x{0E31}\x{0E34}-\x{0E3A}\x{0E47}-\x{0E4E}])/u';

            $out = preg_replace($pattern, ' ', $rest, -1, $count);
            if (! is_string($out) || $count === 0) {
                continue;
            }

            $rest = $out;
            $found[$side][] = $word;
        }

        return [
            'fresh' => $found[self::FRESH],
            'online' => $found[self::ONLINE],
            'rest' => trim((string) preg_replace('/\s+/u', ' ', $rest)),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function words(): array
    {
        if ($this->words !== null) {
            return $this->words;
        }

        $map = [];
        $add = static function (array $words, string $side) use (&$map): void {
            foreach ($words as $word) {
                $word = mb_strtolower(trim((string) $word));
                if (mb_strlen($word) >= 2) {
                    $map[$word] ??= $side; // ใครมาก่อนได้ก่อน: ของสดชนะคำที่ซ้ำกับคลังของเว็บ (เช่น กาแฟ)
                }
            }
        };

        $add((array) config('fresh_market_bot.neutral_words', []), self::NEUTRAL);
        $add((array) config('fresh_market_bot.fresh_words', []), self::FRESH);
        $add((array) config('fresh_market_bot.online_words', []), self::ONLINE);
        foreach ((array) config('eve_search_synonyms', []) as $group) {
            $add((array) $group, self::ONLINE);
        }

        uksort($map, static fn ($a, $b): int => mb_strlen((string) $b) <=> mb_strlen((string) $a));

        return $this->words = $map;
    }
}
