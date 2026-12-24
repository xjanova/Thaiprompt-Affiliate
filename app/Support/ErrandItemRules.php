<?php

namespace App\Support;

/**
 * ของที่ไม่รับฝากซื้อ: เหล้า/เบียร์ บุหรี่/ยาสูบ ยา สารเสพติด
 *
 * ตรวจจากคำในรายการที่ลูกค้าพิมพ์ — เป็นด่านแรกเท่านั้น คำที่เลี่ยงได้ไรเดอร์ต้องปฏิเสธเอง (มีข้อความเตือนในการ์ดงาน)
 */
class ErrandItemRules
{
    public const NOTICE = 'ไม่รับฝากซื้อเหล้า เบียร์ บุหรี่ บุหรี่ไฟฟ้า ยา และของผิดกฎหมาย';

    /** คำปกติที่มีคำต้องห้ามซ่อนอยู่ — ตัดออกก่อนตรวจ */
    private const HARMLESS = '/รู[ทต]เบียร์|จินเจอร์เบียร์|(?:root|ginger)\s*beer|ไวน์วินีการ์|น้ำส้มสายชู(?:หมัก)?ไวน์|wine\s*vinegar'
        .'|(?:ร้าน|โรง|ลาน)(?:เหล้า|เบียร์)|แช่เหล้า|น้ำยา(?:ฆ่าเชื้อ|แก้|ลด)|ยาทาเล็บ/iu';

    /** ภาษาไทย: ตรวจหลังตัดช่องว่างและจุดทิ้ง (กัน "เ บ ี ย ร์") */
    private const THAI = [
        'เครื่องดื่มแอลกอฮอล์' => '/เหล้า|เบียร์|ไวน์|วิสกี้|วอดก้า|บรั่นดี|เตกีล่า|โซจู|แชมเปญ|เครื่องดื่มแอลกอฮอล์|แสงโสม|หงส์ทอง|รีเจนซี่|ไฮเนเก้น/u',
        'บุหรี่หรือยาสูบ' => '/บุหรี่|ยาสูบ|ยาเส้น|ซิการ์|พอตไฟฟ้า|พอตใช้แล้วทิ้ง|มาร์ลโบโร/u',
        'ยา' => '/ยา(?:แก้|ลด|พารา|ธาตุ|ปฏิชีวนะ|ฆ่าเชื้อ|คุม|นอนหลับ|ระบาย|ถ่าย|เม็ด|ปลุก|ทา)|พาราเซตามอล|ไทลินอล|ไอบูโพรเฟน|แอสไพริน|ไวอากร้า/u',
        'สารเสพติดหรือของควบคุม' => '/กัญชา|ใบกระท่อม|น้ำกระท่อม|ยาบ้า|ยาไอซ์|โคเคน/u',
    ];

    /** ภาษาอังกฤษ: ต้องตรงทั้งคำ */
    private const ENGLISH = [
        'เครื่องดื่มแอลกอฮอล์' => '/\b(?:beers?|wines?|whisk(?:e)?y|vodka|brandy|tequila|soju|champagne|liquor|heineken)\b/i',
        'บุหรี่หรือยาสูบ' => '/\b(?:cigarettes?|cigars?|tobacco|vapes?|marlboro|iqos|relx)\b/i',
        'ยา' => '/\b(?:paracetamol|tylenol|ibuprofen|aspirin|viagra|antibiotics?)\b/i',
        'สารเสพติดหรือของควบคุม' => '/\b(?:cannabis|marijuana|kratom|cocaine)\b/i',
    ];

    /**
     * ประเภทของต้องห้ามที่พบในข้อความ — null = ไม่พบ
     */
    public static function prohibitedKind(?string $text): ?string
    {
        // อักขระที่มองไม่เห็นออกก่อน · สระอำแบบแยกตัว (◌ํ + า) → สระอำ
        $text = str_replace("\u{0E4D}\u{0E32}", "\u{0E33}", (string) preg_replace('/\p{Cf}+/u', '', mb_scrub((string) $text)));
        $compact = (string) preg_replace('/[\s.\-_*,\/]+/u', '', $text);
        $compact = (string) preg_replace(self::HARMLESS, '|', $compact);
        $text = (string) preg_replace(self::HARMLESS, '|', $text);

        foreach (self::THAI as $kind => $pattern) {
            if (preg_match($pattern, $compact) || preg_match(self::ENGLISH[$kind], $text)) {
                return $kind;
            }
        }

        return null;
    }
}
