<?php

namespace App\Services\Eve\Concerns;

use Carbon\Carbon;
use Throwable;

/**
 * ตัวช่วยจัดรูปแบบข้อมูลก่อนใส่ prompt ของน้อง Eve (สมองทุกส่วนใช้ชุดเดียวกัน)
 */
trait FormatsForPrompt
{
    /**
     * 🔒 ล้างข้อความที่ "ผู้ใช้พิมพ์เอง" ก่อนยัดเข้า prompt (ชื่อคน / หัวข้อทิกเก็ต / ชื่อร้าน / เหตุผลที่ไม่ผ่าน)
     *
     * ตัวเลขจาก DB ปลอดภัยอยู่แล้ว แต่ข้อความที่ผู้ใช้เขียนเองไม่ใช่ —
     * ถ้าเขาตั้งหัวข้อทิกเก็ตเป็นคำสั่งซ้อน (เช่นขึ้นบรรทัดใหม่แล้วสั่งงาน Eve)
     * ข้อความนั้นจะกลายเป็นส่วนหนึ่งของ prompt ทันที จึงต้องยุบบรรทัด + ตัดวงเล็บก้ามปู
     * ที่เราใช้เป็นตัวคั่นบล็อกภายในทิ้ง
     */
    private function safeText(?string $text, int $limit = 60): string
    {
        $t = (string) $text;
        $t = preg_replace('/[\r\n\t\x{2028}\x{2029}]+/u', ' ', $t) ?? $t;
        $t = str_replace(['[', ']'], ['(', ')'], $t);
        $t = trim(preg_replace('/\s{2,}/u', ' ', $t) ?? $t);

        return mb_substr($t, 0, $limit);
    }

    /** วันที่แบบสั้นอ่านง่าย — รับได้ทั้ง string จาก DB::table และ Carbon */
    private function thaiDate($value): string
    {
        if (empty($value)) {
            return '-';
        }

        try {
            return Carbon::parse($value)->format('d/m/Y');
        } catch (Throwable $e) {
            return (string) $value;
        }
    }

    /** ยอดเงินบาท 2 ตำแหน่ง */
    private function baht(float|int|string|null $amount): string
    {
        return number_format((float) $amount, 2).' บาท';
    }

    /** ตัวเลขทั่วไป (PV / แต้ม / เปอร์เซ็นต์) ไม่มีศูนย์ท้าย เช่น 100 → "100", 7.50 → "7.5" */
    private function num(float|int|string|null $value): string
    {
        $text = number_format((float) $value, 2);

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
