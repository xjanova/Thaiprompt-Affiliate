<?php

namespace App\Support;

/**
 * หน้าของแถมใน Lazada ที่ไม่มีใครซื้อได้ ("ของแถม" "GWP" "Not for Sale" "ห้ามกดสั่งซื้อ")
 *
 * ร้านเปิดหน้าไว้แนบไปกับออเดอร์อื่น ตั้งราคากันคนกดเช่น 99,999 บาท แต่ฟีด affiliate ส่งมาปนกับสินค้าจริง
 * ใช้ที่เดียวกันทั้งตอนนำเข้า ตอนขึ้นหน้าร้าน และตอนบอทเลือกของส่งในแชท
 *
 * ตัดสินจากชื่อเท่านั้น ห้ามใช้ราคา: ทีวี ไม้กอล์ฟ ที่นอน ราคาเกิน 90,000 บาทจริง และของแถมบางหน้าตั้งไว้แค่ 99 บาท
 *
 * แก้คำในนี้ต้องลองกับชื่อสินค้าจริงทั้งแคตตาล็อกก่อนเสมอ คำว่า "แถม" "ฟรี" "Free Gift" อยู่ในชื่อสินค้าจริงเต็มไปหมด
 * (30 ธ.ค. 2569: 12,120 ชื่อ เป็นของแถม 101 ชื่อ ไม่มีสินค้าจริงติดมา)
 */
final class LazadaGiveaway
{
    /** คำที่บอกตรง ๆ ว่าหน้านี้ไม่ได้ขาย อยู่ตรงไหนของชื่อก็นับ */
    private const NOT_SOLD = [
        'not\s+(available\s+)?for\s+sales?\b',
        'gift\s*-?\s*not\s+sale',
        'do\s+not\s+(purchase|order|sell|press|place\s+an\s+order)',
        'not\s+sold\s+separately',
        '(only\s+)?used?(\s+only)?\s+for\s+giving\s+away',
        '(free\s+gifts?|freebies)\s+only',
        '(เพื่อ|to)\s*(รับของแถม|receive\s+(a\s+)?free)',
        'ห้าม(กด)?(สั่ง|ซื้อ)',
        'งดจำหน่าย',
        'สินค้าสมนาคุณ',
        'แถมเท่านั้น',
    ];

    /**
     * ป้ายของแถมที่ขึ้นต้นชื่อ ต้องปิดป้ายทันทีหลังคำ เช่น "(ของแถม)" "[Free Gift]" "!!ของแถม!!"
     *
     * "[Free Gift: จอยเกม + เคส] แท็บเล็ต" คือสินค้าจริงที่มีของแถม จึงไม่นับเครื่องหมายอื่นเป็นการปิดป้าย
     */
    private const LEADING_LABEL = '^[^\p{L}\p{N}]*(gwp\b'
        .'|(ของแถม|สินค้าของแถม|สินค้าแถม|free\s+gifts?|free\s+products?|free\s+bonus|gift\s+products?|gift\s+items?)\s*([)\]】]|!!|items\b))';

    /** ป้ายของแถมที่ปิดท้ายชื่อ เช่น "แชมพูล้างรถ 500ml (สำหรับแถม)" */
    private const TRAILING_LABEL = '[(\[](ของแถม|สินค้าของแถม|สำหรับแถม|สินค้าแถม)[)\]]\s*$';

    /** ชื่อนี้เป็นหน้าของแถมที่ซื้อไม่ได้ใช่ไหม */
    public static function matches(?string $name): bool
    {
        return preg_match('/'.implode('|', [...self::NOT_SOLD, self::LEADING_LABEL, self::TRAILING_LABEL]).'/iu', (string) $name) === 1;
    }
}
