<?php

namespace App\Services\FreshMarketBot;

/**
 * 🗂️ หัวข้อธุรกิจไทยพร้อมที่ลูกค้าถามบ่อย + ลิงก์ที่ควรไปต่อของแต่ละหัวข้อ
 *
 * ใช้ 3 ที่: แยกเจตนา (ถามเรื่องระบบ ไม่ใช่หาของ) · เลือกลิงก์แนบคำตอบ AI · คำตอบสำรองตอน AI ใช้ไม่ได้
 * คำตอบของแต่ละหัวข้ออยู่ที่ MarketKnowledge::answer()
 */
final class MarketTopics
{
    /**
     * เรียงจากเฉพาะเจาะจงไปกว้าง — หัวข้อแรกที่ตรงคือหัวข้อหลัก
     *
     * @var array<string, array{pattern: string, links: array<int, string>}>
     */
    private const TOPICS = [
        'withdraw' => [
            'pattern' => '/ถอนเงิน|เบิกเงิน|เอาเงินออก|เงินเข้าบัญชี|ถอนออก|ถอน(?:ได้|ขั้นต่ำ|ยังไง|อย่างไร|เมื่อ|กี่)|ภาษี|หัก\s*ณ\s*ที่จ่าย|เงินออกวันไหน|รอบโอน/u',
            'links' => ['wallet_withdraw', 'kyc'],
        ],
        'topup' => [
            'pattern' => '/เติมเงิน|ฝากเงิน|เติม\s*(?:wallet|วอลเล็ต|กระเป๋า)|topup|top up/u',
            'links' => ['wallet_topup'],
        ],
        'kyc' => [
            'pattern' => '/ยืนยันตัวตน|e?kyc|บัตรประชาชน/u',
            'links' => ['kyc'],
        ],
        'online_store' => [
            'pattern' => '/(?:เปิด|สมัคร|มี)\s*ร้าน(?:ค้า)?\s*(?:ออนไลน์|ในเว็บ|บนเว็บ)|(?:อยาก|จะ)ขาย.{0,20}(?:ออนไลน์|ในเว็บ|บนเว็บ)|แพ็?ค?เกจร้าน|แพ็กเกจร้าน/u',
            'links' => ['store_register', 'shop_register'],
        ],
        'fees' => [
            'pattern' => '/(?<![a-z])gp(?![a-z])|จีพี|ค่าธรรมเนียม|หักกี่|หักเท่า|โดนหัก|กี่เปอร์|กี่\s*%|เปอร์เซ็นต์|ส่วนแบ่ง/u',
            'links' => ['shop_guide', 'shop_register'],
        ],
        'rider' => [
            'pattern' => '/ไรเดอร์|rider|คนส่งของ|วิ่งงาน|วิ่งส่ง|ขับส่ง|รับงานส่ง|สมัคร.{0,10}ส่ง(?:ของ|อาหาร)/u',
            'links' => ['rider_register', 'app'],
        ],
        'referral' => [
            'pattern' => '/แนะนำเพื่อน|ชวนเพื่อน|ชวนคน|ลิงก์แนะนำ|ลิงค์แนะนำ|ค่าแนะนำ|ผู้แนะนำ|สายงาน|ลูกทีม|คอมมิช?ชั่?น|ค่าคอม|affiliate|แอฟฟิลิเอต|นักธุรกิจ|นักการตลาด/u',
            'links' => ['referral', 'commissions'],
        ],
        'refund' => [
            'pattern' => '/ยกเลิก|คืนเงิน|ขอเงินคืน|ของเสีย|ของไม่ครบ|ได้ของผิด|ของไม่ตรง|เคลม/u',
            'links' => ['market_orders', 'contact'],
        ],
        // ขอคำแนะนำทำร้านให้ดีขึ้น (ไม่ใช่ถามวิธีสมัคร)
        'grow' => [
            'pattern' => '/ขายดี|ขายไม่(?:ดี|ออก|ได้)|เพิ่มยอด|ยอดขาย|ลูกค้าไม่(?:มี|เข้า)|ไม่มีลูกค้า|หาลูกค้า|ตั้งราคา|ตั้งชื่อเมนู|ถ่ายรูป(?:อาหาร|สินค้า|เมนู|ของ)|โปรโม[ทต]ร้าน|เคล็ดลับ.{0,10}ขาย|ขายอะไรดี/u',
            'links' => ['shop_guide', 'shop_register'],
        ],
        'sell' => [
            'pattern' => '/เปิดร้าน|(?:อยาก|จะ|ต้องการ|เริ่ม|ลง|มา|ฝาก)ขาย|ขายยังไง|ขายอย่างไร|ขายของ(?:ได้|ยัง|ที่|กับ|ใน)|ขายที่นี่|ผู้ขาย|แม่ค้า|พ่อค้า|เจ้าของร้าน|สมัคร.{0,12}(?:ร้าน|ขาย)|ลงสินค้า|ปิดร้าน|ร้าน(?:ของ)?(?:ผม|หนู|ฉัน|เรา|พี่)/u',
            'links' => ['shop_register', 'shop_guide'],
        ],
        'delivery' => [
            'pattern' => '/ค่าส่ง|ค่าจัดส่ง|จัดส่ง|ส่งฟรี|ส่งถึงบ้าน|ส่งที่ไหน|ส่งไหม|ส่งมั้ย|ส่งได้|ส่งให้|กี่นาที|กี่โมงถึง|นัดรับ|พื้นที่ส่ง|บริการส่ง/u',
            'links' => ['market_home'],
        ],
        'order_status' => [
            'pattern' => '/ออเดอร์|ออร์เดอร์|คำสั่งซื้อ|ของถึงไหน|ของยังไม่|ยังไม่ได้ของ|เช็คสถานะ|เช็กสถานะ|ติดตาม(?:ของ|พัสดุ|สินค้า)|ถึงไหนแล้ว/u',
            'links' => ['market_orders'],
        ],
        'payment' => [
            'pattern' => '/ปลายทาง|จ่ายเงิน|จ่ายยังไง|จ่ายอย่างไร|จ่ายทาง|ชำระ|พร้อมเพย์|โอนเงิน|บัตรเครดิต|เงินสด|(?<![a-z])cod(?![a-z])|wallet|วอลเล็ต|กระเป๋าเงิน|กระเป๋าตัง/u',
            'links' => ['wallet_topup', 'wallet'],
        ],
        'promo' => [
            'pattern' => '/โปรโมชั่?น|โปรฯ|มีโปร|ส่วนลด|คูปอง|แคมเปญ|เงินคืน|แคชแบ็?ค/u',
            'links' => ['market_home'],
        ],
        'app' => [
            'pattern' => '/แอป|แอพ|(?<![a-z])app(?![a-z])|ดาวน์โหลด|โหลดได้/u',
            'links' => ['app'],
        ],
        'eve' => [
            'pattern' => '/น้อง\s*(?:อี[ฟพ]|eve)/u',
            'links' => ['online_shop', 'app'],
        ],
        'income' => [
            'pattern' => '/หารายได้|รายได้|หาเงิน|ทำเงิน|งานเสริม|อาชีพเสริม|ทำธุรกิจ|ธุรกิจ|ลงทุน/u',
            'links' => ['shop_guide', 'rider_guide', 'referral'],
        ],
        'account' => [
            'pattern' => '/สมัคร|สมาชิก|เข้าสู่ระบบ|ล็อ[กค]อิน|login|รหัสผ่าน|ลืมรหัส|บัญชี|โปรไฟล์|เปลี่ยน(?:เบอร์|อีเมล|ชื่อ)/u',
            'links' => ['register', 'profile'],
        ],
        'buy' => [
            'pattern' => '/(?:ซื้อ|สั่ง)(?:ของ|ซื้อ|อาหาร)?\s*(?:ยังไง|อย่างไร|แบบไหน|ทำไง)|วิธี(?:ซื้อ|สั่ง|ใช้)|ใช้งานยังไง|เริ่มยังไง/u',
            'links' => ['market_home', 'wallet_topup'],
        ],
        'contact' => [
            'pattern' => '/ติดต่อ|แอดมิน|เบอร์โทร|ทีมงาน|ร้องเรียน|แจ้งปัญหา|คุยกับคน|เจ้าหน้าที่|มิจฉาชีพ|โดนโกง|โกง/u',
            'links' => ['contact'],
        ],
        'about' => [
            'pattern' => '/(?<!ตลาด)ไทยพร[้๊]อม|thaiprompt|ตลาด(?:สด|ไทยพร้อม)คืออะไร|บริการอะไร|ทำอะไรได้|ช่วยอะไรได้|เป็นใคร|คือใคร|ชื่ออะไร/u',
            'links' => ['about', 'market_home'],
        ],
    ];

    /** หัวข้อที่ลูกค้ามักพ่วงมากับการหาของ ("มีส้มตำส่งถึงบ้านไหม") — มีชื่อของชัดเจนให้หาของก่อน */
    public const SOFT = ['delivery', 'payment', 'promo', 'order_status', 'about', 'app'];

    /** หัวข้อที่เป็นตัวเลขเงิน — AI แต่งเลขเองเมื่อไหร่ ใช้คำตอบของระบบแทน */
    public const MONEY = ['withdraw', 'topup', 'fees', 'rider', 'referral', 'income', 'sell', 'online_store', 'delivery', 'refund', 'promo'];

    /**
     * หัวข้อทั้งหมดที่ข้อความพูดถึง (หัวข้อหลักมาก่อน)
     *
     * @return array<int, string>
     */
    public static function match(string $text): array
    {
        $text = mb_strtolower($text);

        return array_values(array_filter(
            array_keys(self::TOPICS),
            static fn (string $key): bool => preg_match(self::TOPICS[$key]['pattern'], $text) === 1
        ));
    }

    /**
     * ลิงก์ของหัวข้อ (คีย์ในสมุดลิงก์) — ไม่ซ้ำ เรียงตามหัวข้อหลักก่อน
     *
     * @param  array<int, string>  $topics
     * @return array<int, string>
     */
    public static function links(array $topics): array
    {
        $keys = [];
        foreach ($topics as $topic) {
            $keys = array_merge($keys, self::TOPICS[$topic]['links'] ?? []);
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::TOPICS);
    }
}
