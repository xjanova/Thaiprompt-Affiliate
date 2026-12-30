<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * ข้อความที่คนอื่นเห็นก่อนตกลงกัน ห้ามมีเบอร์โทร ลิงก์ อีเมล หรือไอดีแชต (คุยกันในระบบได้หลังรับงาน)
 */
class NoContactDetails implements ValidationRule
{
    public static function found(string $text): bool
    {
        // เลขไทยและตัวคั่นที่ใช้หลบ เช่น ๐๘๑-๒๓๔ ๕๖๗๘
        $text = strtr($text, array_combine(['๐', '๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙'], range('0', '9')));

        return (bool) preg_match('/(?<!\d)(?:\+?66|0)(?:[\s.\-()]*\d){8,9}(?!\d)/u', $text)
            || (bool) preg_match('~https?://|www\.|\b[\w-]+\.(?:com|net|org|me|co|th|io|app|link|ly|shop|online)\b|[\w.+-]+@[\w-]+~iu', $text)
            || (bool) preg_match('/(?:ไอดี\s*ไลน์|ไลน์\s*ไอดี|line\s*id|id\s*line|(?<!ออน)ไลน์\s*[:=@]|line\s*[:=@]|แอดไลน์|แอด\s*line)/iu', $text);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::found($value)) {
            $fail('ไม่ต้องใส่เบอร์โทร ลิงก์ หรือไอดีไลน์ หลังรับงานแล้วโทรและแชตกันในระบบได้');
        }
    }
}
