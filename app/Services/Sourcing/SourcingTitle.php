<?php

namespace App\Services\Sourcing;

/**
 * ชื่อสินค้าของเราจากชื่อที่ต้นทาง — ตัดโปรโมชั่นและคำอ้างที่เป็นของร้านต้นทาง ไม่ใช่ของเรา
 *
 * ตรวจคำต้องห้ามกับชื่อเดิมก่อนเสมอ แล้วค่อยเรียกคลาสนี้
 */
class SourcingTitle
{
    /** โปรโมชั่นของต้นทาง (เราไม่ได้ลดให้) และคำที่เรายืนยันแทนเขาไม่ได้ */
    private const CLAIMS = [
        'โค้ดลด(?:เพิ่ม)?\s*[\d,.\-]*%?', 'ลด(?:สูงสุด|เพิ่ม|ราคา)\s*[\d,.\-]*\s*%?\*?', '\d{1,2}\.\d{1,2}\s*-\s*\d{1,2}\.\d{1,2}',
        'ถูกที่สุด', '(?:สินค้า|ที่)?ขายดี(?:ที่สุด)?', 'ราคาถูก', '(?:ของแท้|(?<!หนัง|ไม้|ผ้า)แท้(?=\s*100))(?:\s*100\s*%)?', 'ร้านค้าอย่างเป็นทางการ',
        '(?:original\s*\+\s*)?gratis\s+ongkir', 'flash\s*sale', 'ส่งฟรี(?:ทั่วไทย)?', '(?:การ)?(?:จัดส่ง|ส่ง)(?:ที่)?รวดเร็ว', '(?:จัด)?ส่งจาก(?:ประเทศ)?ไทย', 'พร้อมส่ง(?:ในไทย)?',
        'ส่ง\S{0,10}\s*ภายใน\s*\d+\s*วัน', 'share:\s*favorite\s*\(\d+\)', 'product information section',
    ];

    /**
     * @param  bool  $hasOptions  มีตัวเลือกให้เลือก = จำนวนชิ้นที่ได้ดูจากตัวเลือก ไม่ใช่จากชื่อ
     *
     * @example clean('[12.25-12.31 | ลดสูงสุด 15%*] HUAWEI FreeBuds', true) → 'HUAWEI FreeBuds'
     */
    public static function clean(string $name, bool $hasOptions): string
    {
        $claims = self::CLAIMS;
        if ($hasOptions) {
            $claims[] = '(?:ซื้อ\s*)?1\s*แถม\s*1';
        }
        // อิโมจิและตัวอักษรที่มองไม่เห็น
        $out = (string) preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200B}-\x{200F}\x{FEFF}]+/u', ' ', $name);
        $out = (string) preg_replace('/'.implode('|', $claims).'/iu', ' ', $out);
        // วงเล็บที่เหลือแต่เครื่องหมาย และเครื่องหมายที่ค้างหัวท้าย
        $out = (string) preg_replace('/[\[【(][^\p{L}\p{N}]*[\]】)]/u', ' ', $out);
        $out = (string) preg_replace('/(?:\s*[|,+]\s*){2,}/u', ' | ', $out);
        $out = (string) preg_replace('/^[\s|,+\-!*:.]+|[\s|,+\-:]+$/u', '', (string) preg_replace('/\s+/u', ' ', $out));

        return mb_strlen($out) >= 5 ? $out : $name;
    }
}
