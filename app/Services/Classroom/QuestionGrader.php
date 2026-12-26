<?php

namespace App\Services\Classroom;

/**
 * ✅ ตรวจคำตอบ 1 ข้อ — ใช้ร่วมกันทั้งสอบท้ายคอร์สและแบบฝึกหัดท้ายบท
 *
 * เฉลย (key) เป็นตำแหน่ง "ตามลำดับที่แสดง":
 *  - int        = ข้อ single / true_false (ถูก 1 ตัว)
 *  - array<int> = ข้อ multiple (ต้องเลือกครบทุกตัวที่ถูก และไม่เลือกตัวผิด)
 * คำตอบที่ผิดรูปแบบ / นอกช่วง = ไม่ตอบ (null)
 */
final class QuestionGrader
{
    /**
     * แปลงคำตอบดิบให้อยู่ในรูปเดียวกับเฉลย
     *
     * @return int|array<int, int>|null
     */
    public static function normalize(mixed $raw, int $choiceCount, bool $multiple): int|array|null
    {
        if ($multiple) {
            if (! is_array($raw)) {
                // แอปรุ่นเก่าส่งตัวเลขตัวเดียวมา → ถือว่าเลือก 1 ตัว
                $single = self::normalizeOne($raw, $choiceCount);

                return $single === null ? null : [$single];
            }

            $out = [];
            foreach ($raw as $item) {
                $index = self::normalizeOne($item, $choiceCount);
                if ($index !== null) {
                    $out[$index] = $index;
                }
            }
            if ($out === []) {
                return null;
            }
            $out = array_values($out);
            sort($out);

            return $out;
        }

        return self::normalizeOne($raw, $choiceCount);
    }

    /**
     * @param  int|array<int, int>|null  $chosen
     */
    public static function isCorrect(int|array|null $chosen, mixed $key): bool
    {
        if ($chosen === null || $key === null) {
            return false;
        }

        if (is_array($key)) {
            $expected = array_values(array_map('intval', $key));
            sort($expected);
            $given = is_array($chosen) ? $chosen : [$chosen];
            sort($given);

            return $expected !== [] && $given === $expected;
        }

        return ! is_array($chosen) && $chosen === (int) $key;
    }

    private static function normalizeOne(mixed $raw, int $choiceCount): ?int
    {
        if (is_bool($raw) || $raw === null || $raw === '') {
            return null;
        }
        if (is_string($raw) && ! ctype_digit($raw)) {
            return null;
        }
        if (! is_int($raw) && ! is_string($raw)) {
            return null;
        }

        $index = (int) $raw;

        return ($index >= 0 && $index < $choiceCount) ? $index : null;
    }
}
