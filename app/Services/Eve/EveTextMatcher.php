<?php

namespace App\Services\Eve;

/**
 * 🔤 เทียบคำถามภาษาไทยกับข้อความสอน (ไม่มีเว้นวรรคระหว่างคำ จึงเทียบเป็นชิ้นตัวอักษร ไม่ใช่เป็นคำ)
 *
 * ใช้ร่วมกันระหว่างบทเรียนในห้องเรียน (EveClassroomGuide) กับบทสอนรายหน้า (EveStepGuide)
 * ทำงานฝั่งเซิร์ฟเวอร์ล้วน ไม่เรียก AI — โมเดลจึงได้รับเฉพาะท่อนที่ตรงกับคำถาม
 */
final class EveTextMatcher
{
    /** ชิ้นข้อความที่ใช้เทียบ (ตัวอักษร) — สั้นกว่านี้คำไทยทั่วไปจะตรงกันหมด */
    public const GRAM = 4;

    /** คำทั่วไปที่ไม่ช่วยบอกเรื่อง ตัดทิ้งก่อนเทียบ (ยาวก่อนสั้น) */
    private const FILLER = '/(อยากทราบว่า|อยากรู้ว่า|อยากให้|ช่วยบอก|ช่วยสอน|ช่วยอธิบาย|ช่วย|ขอถาม|สอบถาม|อยากเรียน|อยากรู้|อยากทราบ|อยาก|คืออะไร|ทำอะไรได้บ้าง|อะไรบ้าง|ทำยังไง|ทำอย่างไร|ยังไง|อย่างไร|วิธีการ|วิธี|ขั้นตอน|สอนให้|สอน|หน่อย|ได้ไหม|ได้มั้ย|ไหม|มั้ย|หรือเปล่า|หรือยัง|ตรงไหน|ที่ไหน|เมื่อไหร่|เมื่อไร|เท่าไหร่|เท่าไร|ทำไม|เพราะอะไร|ต้อง|ของฉัน|ของเรา|ฉัน|หนู|ผม|เรา|พี่|น้อง|eve|อีฟ|อีพ|นะคะ|นะครับ|ครับ|ค่ะ|คะ|จ้า|จ้ะ|ใช้งาน)/iu';

    /** คำที่คนพูด → คำที่ใช้ในบทเรียน */
    private const SYNONYMS = [
        // ชื่อเดิมก่อนเปลี่ยน 2026-12-25 ลูกค้ายังพิมพ์อยู่
        '/ตลาดสด(ไทยพร้อม)?/u' => 'ตลาดไทยพร้อม',
        '/ร้าน(ค้า)?ออนไลน์/u' => 'ร้าน e-commerce',
        '/(ของ|สินค้า|พัสดุ)(ยัง)?ไม่(มา|ถึง)(ส่ง)?|ไม่(มา)?ส่งของ/u' => 'ไม่ได้รับของ',
        '/(ปริ้น|ปริ๊น|พริ้น)/u' => 'พิมพ์',
        '/จองช่าง|เรียกช่าง|หาช่าง/u' => 'จองบริการ',
        '/นามบัตร/u' => 'บัตรแนะนำตัว',
        '/สแตก(กิ้ง)?(เหรียญ)?|สเตก(กิ้ง)/u' => ' stake ',
        '/รีสตรีม/u' => 'ส่งต่อไลฟ์',
        '/กะ(ของ)?พนักงาน/u' => 'กะการทำงาน',
        '/แชร์ลูกโซ่|หลอกลวง/u' => 'ซื่อตรงไม่สัญญารายได้',
        '/คิวอาร์(โค้ด)?/u' => ' qr ',
        '/พิน(?=$|\s)|รหัสพิน/u' => ' pin ',
    ];

    /** ตัดคำทั่วไปออก เหลือแต่เรื่องที่ถาม (คั่นช่วงด้วย |) */
    public static function plain(string $message): string
    {
        $plain = (string) preg_replace(self::FILLER, '|', $message);

        return (string) preg_replace(array_keys(self::SYNONYMS), array_values(self::SYNONYMS), $plain);
    }

    public static function squash(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[\s"\'“”‘’.,!?:()\/\-*]+/u', '', $text));
    }

    /**
     * @return array<int, string>
     */
    public static function grams(string $text): array
    {
        $grams = [];
        foreach (explode('|', $text) as $piece) {
            for ($i = 0, $n = mb_strlen($piece) - self::GRAM; $i <= $n; $i++) {
                $grams[mb_substr($piece, $i, self::GRAM)] = true;
            }
        }

        return array_map('strval', array_keys($grams));
    }

    /**
     * คำอังกฤษและคำย่อ (QR, GP, PIN, 2FA) แยกเป็นคำเต็ม
     *
     * @return array<int, string>
     */
    public static function latinWords(string $text): array
    {
        preg_match_all('/[a-z0-9]{2,}/i', $text, $m);

        return array_values(array_unique(array_map(
            fn (string $w) => strtolower($w),
            array_filter($m[0], fn (string $w) => preg_match('/[a-z]/i', $w) === 1)
        )));
    }

    /**
     * สัดส่วนตัวอักษรของคำถามที่ไปตรงกับข้อความสอน (0-1)
     *
     * @param  array<int, string>  $hits
     */
    public static function coverage(string $question, array $hits): float
    {
        $length = mb_strlen(str_replace('|', '', $question));
        if ($length === 0 || $hits === []) {
            return 0.0;
        }

        $covered = [];
        foreach ($hits as $gram) {
            for ($at = 0; ($at = mb_strpos($question, $gram, $at)) !== false; $at++) {
                for ($i = 0; $i < self::GRAM; $i++) {
                    $covered[$at + $i] = true;
                }
            }
        }

        return count($covered) / $length;
    }

    /** ช่วงที่ตรงกันต่อเนื่องยาวที่สุด (ตัวอักษร) */
    public static function longestRun(string $question, string $text): int
    {
        $best = 0;
        foreach (explode('|', $question) as $piece) {
            for ($i = 0, $n = mb_strlen($piece); $i < $n - $best; $i++) {
                while ($i + $best < $n && str_contains($text, mb_substr($piece, $i, $best + 1))) {
                    $best++;
                }
            }
        }

        return $best;
    }

    /**
     * ให้คะแนนท่อนข้อความหลายท่อนกับคำถามเดียว — คำที่หายากในชุดนี้มีน้ำหนักมาก คำที่มีทุกท่อนแทบไม่มีน้ำหนัก
     *
     * @param  array<int|string, string>  $flats  ท่อนข้อความที่ squash() แล้ว
     * @return array<int|string, array{score: float, hits: array<int, string>}> เฉพาะท่อนที่มีอะไรตรง
     */
    public static function rank(string $plain, array $flats): array
    {
        // คำอังกฤษ/คำย่อสั้นกว่า GRAM ก็นับเป็นหนึ่งชิ้นได้ แต่ต้องไม่ใช่เศษของคำอังกฤษคำอื่น ("pin" ใน "shipping")
        $needles = [];
        foreach (self::grams(self::squash($plain)) as $gram) {
            $needles[$gram] = [];
        }
        foreach (self::latinWords($plain) as $word) {
            $needles['#'.$word] = [];
        }

        foreach ($needles as $needle => $_) {
            $needle = (string) $needle;
            $latin = $needle[0] === '#' ? '/(?<![a-z0-9])'.substr($needle, 1).'(?![a-z0-9])/' : null;
            foreach ($flats as $key => $flat) {
                if ($latin !== null ? preg_match($latin, $flat) === 1 : str_contains($flat, $needle)) {
                    $needles[$needle][] = $key;
                }
            }
        }

        $out = [];
        foreach ($needles as $needle => $keys) {
            $needle = (string) $needle;
            foreach ($keys as $key) {
                $out[$key] ??= ['score' => 0.0, 'hits' => []];
                $out[$key]['score'] += log(1 + count($flats) / count($keys)) * ($needle[0] === '#' ? 4 : 1);
                $out[$key]['hits'][] = $needle;
            }
        }

        return $out;
    }
}
