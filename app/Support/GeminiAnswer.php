<?php

namespace App\Support;

/**
 * อ่านคำตอบจาก Gemini (generateContent) ให้ครบทุกชิ้น
 *
 * Gemini แบ่งคำตอบเป็นหลาย parts ได้ อ่านแค่ชิ้นแรก = คำตอบขาดกลางคำ
 * (เจอจริง 2026-12-27: Eve ตอบแค่ "ไป" และ "การเปิดร้าน e")
 */
class GeminiAnswer
{
    /**
     * ต่อข้อความทุกชิ้นเข้าด้วยกัน · ชิ้นที่เป็นความคิดของโมเดล (thought) ไม่ใช่คำตอบ
     *
     * @param  mixed  $data  JSON ที่ถอดแล้วจาก generateContent (ไม่ใช่ array = ไม่มีคำตอบ)
     */
    public static function text(mixed $data): string
    {
        $parts = is_array($data) ? ($data['candidates'][0]['content']['parts'] ?? []) : [];

        $text = '';
        foreach (is_array($parts) ? $parts : [] as $part) {
            if (is_array($part) && empty($part['thought'])) {
                $text .= (string) ($part['text'] ?? '');
            }
        }

        return $text;
    }
}
