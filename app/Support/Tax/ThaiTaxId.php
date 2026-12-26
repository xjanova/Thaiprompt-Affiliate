<?php

namespace App\Support\Tax;

/**
 * เลขประจำตัวผู้เสียภาษีไทย 13 หลัก (บุคคลใช้เลขบัตรประชาชน นิติบุคคลขึ้นต้นด้วย 0) — หลักสุดท้ายเป็นเลขตรวจสอบ
 */
class ThaiTaxId
{
    public const INVALID_MESSAGE = 'เลขประจำตัวผู้เสียภาษีไม่ถูกต้อง ต้องเป็นเลข 13 หลักตามใบ ภ.พ.20';

    /** เหลือเฉพาะตัวเลข (รับเลขที่มีขีดหรือเว้นวรรค) */
    public static function normalize(?string $value): string
    {
        return (string) preg_replace('/\D/', '', (string) $value);
    }

    /** ครบ 13 หลักและเลขตรวจสอบตรง */
    public static function isValid(?string $value): bool
    {
        $digits = self::normalize($value);
        if (strlen($digits) !== 13 || preg_match('/^(\d)\1{12}$/', $digits)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $digits[$i] * (13 - $i);
        }

        return (11 - $sum % 11) % 10 === (int) $digits[12];
    }
}
