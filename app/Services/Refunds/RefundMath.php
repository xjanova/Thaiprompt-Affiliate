<?php

namespace App\Services\Refunds;

/**
 * คณิตศาสตร์การคืนเงินบางส่วน (ฟังก์ชันบริสุทธิ์ — ไม่แตะฐานข้อมูล ทดสอบได้ตรง)
 *
 * กติกาปัดเศษ: ทุกยอดปัดเป็นสตางค์ · คืนครั้งที่ทำให้จำนวนครบบรรทัด = ได้ "ส่วนที่เหลือพอดี"
 * → คืนกี่ครั้งก็ตาม ผลรวมเท่ายอดเต็มของบรรทัดเสมอ (ไม่มีเศษสตางค์ตกค้าง/งอก)
 *
 * @example
 * RefundMath::portion(100.00, 3, 0, 0.00, 1);     // 33.33
 * RefundMath::portion(100.00, 3, 1, 33.33, 1);    // 33.33
 * RefundMath::portion(100.00, 3, 2, 66.66, 1);    // 33.34 (ครบจำนวน → ส่วนที่เหลือพอดี)
 */
final class RefundMath
{
    private function __construct() {}

    /**
     * ส่วนของยอดทั้งบรรทัดสำหรับจำนวนที่คืนครั้งนี้
     *
     * @param  float  $lineTotal  ยอดเต็มของบรรทัด (ราคา × จำนวน หรือ GP/แคชแบ็คของบรรทัด)
     * @param  int  $lineQty  จำนวนเต็มของบรรทัด
     * @param  int  $alreadyQty  จำนวนที่คืนไปแล้ว
     * @param  float  $alreadyAmount  ยอดของบรรทัดนี้ที่คืนไปแล้ว
     * @param  int  $qty  จำนวนที่คืนครั้งนี้
     */
    public static function portion(float $lineTotal, int $lineQty, int $alreadyQty, float $alreadyAmount, int $qty): float
    {
        $lineTotal = round(max(0.0, $lineTotal), 2);
        $remaining = round(max(0.0, $lineTotal - max(0.0, $alreadyAmount)), 2);

        if ($lineQty <= 0 || $qty <= 0 || $remaining <= 0) {
            return 0.0;
        }

        if ($alreadyQty + $qty >= $lineQty) {
            return $remaining;
        }

        return round(min($remaining, $lineTotal * $qty / $lineQty), 2);
    }

    /**
     * แบ่งยอดตามสัดส่วนน้ำหนัก (ผลรวมเท่ายอดพอดี — เศษไปอยู่ตัวสุดท้ายที่มีน้ำหนัก)
     *
     * @param  array<int|string, float>  $weights
     * @return array<int|string, float>
     */
    public static function allocate(float $amount, array $weights): array
    {
        $shares = array_fill_keys(array_keys($weights), 0.0);
        $amount = round(max(0.0, $amount), 2);
        $positive = array_filter($weights, fn ($w) => (float) $w > 0);

        if ($amount <= 0 || $positive === []) {
            return $shares;
        }

        $total = array_sum($positive);
        $remaining = $amount;
        $keys = array_keys($positive);
        $last = end($keys);

        foreach ($positive as $key => $weight) {
            if ($key === $last) {
                $shares[$key] = round($remaining, 2);
                break;
            }

            $part = round(min($remaining, $amount * (float) $weight / $total), 2);
            $shares[$key] = $part;
            $remaining = round($remaining - $part, 2);
        }

        return $shares;
    }
}
