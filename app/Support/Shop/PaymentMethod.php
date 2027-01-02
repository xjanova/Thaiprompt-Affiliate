<?php

namespace App\Support\Shop;

/**
 * ค่าวิธีชำระเงินของออเดอร์ร้านค้า (orders.payment_method) — แหล่งเดียวของการแปลงชื่อ
 *
 * เดิมแต่ละจุดเขียนค่าไม่เหมือนกัน (เว็บ 'cash_on_delivery', แอป 'bank'/'card') แต่คอลัมน์เป็น enum
 * ทำให้ insert พังใน strict mode และ OrderObserver ที่เช็ค 'cod' ไม่เคยทำงานกับออเดอร์จากเว็บ
 * → ทุกจุดที่เขียน orders.payment_method ต้องผ่าน normalize() (Order มี mutator เรียกให้อัตโนมัติ)
 */
final class PaymentMethod
{
    public const WALLET = 'wallet';

    public const PROMPTPAY = 'promptpay';

    public const BANK_TRANSFER = 'bank_transfer';

    public const CREDIT_CARD = 'credit_card';

    public const COD = 'cod';

    public const PAYSOLUTIONS = 'paysolutions';

    public const COINS = 'coins';

    /** 🪙 เหรียญ TPIX บนเชน 4289 (2026-10-13) */
    public const TPIX = 'tpix';

    /** ค่าที่คอลัมน์ orders.payment_method รับได้ (ตรงกับ migration 2026_09_25_170000 + 2026_10_13_120000) */
    public const ORDER_VALUES = [
        self::PROMPTPAY,
        self::BANK_TRANSFER,
        self::CREDIT_CARD,
        self::COD,
        self::WALLET,
        self::PAYSOLUTIONS,
        self::COINS,
        self::TPIX,
    ];

    /**
     * วิธีชำระที่แอปมือถือ (และเว็บเส้นเดียวกัน) เลือกได้ตอน checkout
     *
     * 🚫 (2026-12-17) เจ้าของระบบยกเลิกเก็บเงินปลายทางทุกช่องทาง — ผู้ซื้อต้องเติมเงินเข้ากระเป๋าก่อนสั่ง
     *    COD ยังอยู่ใน ORDER_VALUES เพื่อให้ออเดอร์ COD ที่ค้างอยู่ปิดงาน/เคลียร์เงินได้ตามเดิม
     */
    public const APP_CHECKOUT_VALUES = [self::WALLET, self::PROMPTPAY, self::TPIX];

    /**
     * วิธีชำระที่เลือกได้เฉพาะหน้าเว็บ (จ่ายต่อที่หน้าชำระเงินของออเดอร์ · ส่งพัสดุเท่านั้น ไม่มีคูปอง)
     *
     * (2026-12-22) สร้างออเดอร์ผ่าน ShopCheckoutService เหมือนวิธีอื่น — เดิมมีโค้ดสร้างออเดอร์แยกอีกชุด
     *   ที่ไม่ตรวจร้านปิด/ถูกแบน และรวมทุกร้านเป็นออเดอร์ใบเดียวที่ไม่มีร้านไหนเป็นเจ้าของ
     */
    public const WEB_CHECKOUT_VALUES = [self::CREDIT_CARD, self::BANK_TRANSFER, self::PAYSOLUTIONS];

    /** ข้อความเมื่อมีคนส่ง COD มาสั่งออเดอร์ใหม่ (ใช้ร่วมกันทั้งร้านค้า/ตลาดไทยพร้อม/LINE) */
    public const COD_DISABLED_MESSAGE = 'ระบบไม่รับชำระเงินปลายทาง กรุณาเติมเงินเข้ากระเป๋าแล้วชำระด้วยกระเป๋าเงิน';

    /**
     * 💵 (เจ้าของสั่ง 2027-01-02) จ่ายเงินสดได้กรณีเดียว: ลูกค้าไปรับเองที่ร้าน และร้านเปิดรับเงินสดไว้
     *    เงินอยู่กับร้านตั้งแต่ต้น ระบบไม่เคยถือ — ห้ามแบ่งเงิน จ่ายเงินคืน หรือคืนเงินจากบิลแบบนี้
     */
    public const PICKUP_CASH_LABEL = 'เงินสดที่ร้าน';

    public const PICKUP_CASH_UNAVAILABLE = 'ร้านนี้ไม่รับเงินสดตอนรับของ กรุณาเลือกวิธีชำระอื่น';

    /** คำเตือนที่ร้านต้องเห็นก่อนเปิดรับเงินสด */
    public const PICKUP_CASH_WARNING = 'ลูกค้ายังไม่ได้จ่ายเงินตอนสั่ง จึงเสี่ยงที่ลูกค้าจะไม่มารับของ ของที่เตรียมไว้ร้านรับความเสียหายเอง ระบบไม่ชดเชย';

    /** ชื่อเรียกอื่นที่เคยใช้ → ค่ามาตรฐาน */
    private const ALIASES = [
        'cash_on_delivery' => self::COD,
        'cash-on-delivery' => self::COD,
        'cashondelivery' => self::COD,
        'bank' => self::BANK_TRANSFER,
        'transfer' => self::BANK_TRANSFER,
        'card' => self::CREDIT_CARD,
        'credit' => self::CREDIT_CARD,
        'qr' => self::PROMPTPAY,
        'prompt_pay' => self::PROMPTPAY,
        'tpix_coin' => self::TPIX,
        'crypto' => self::TPIX,
    ];

    /**
     * provider ของ PaymentService ที่ใช้ชื่อไม่ตรงกับค่าในออเดอร์
     * (PaymentService ลงทะเบียน COD ไว้ในชื่อ 'cash_on_delivery')
     */
    private const PROVIDER_KEYS = [
        self::COD => 'cash_on_delivery',
    ];

    private function __construct() {}

    /**
     * แปลงเป็นค่ามาตรฐาน (ไม่รู้จัก → คืนค่าตัวพิมพ์เล็กเดิม ให้ validator เป็นคนปฏิเสธ)
     */
    public static function normalize(?string $method): ?string
    {
        if ($method === null) {
            return null;
        }

        $clean = strtolower(trim($method));
        if ($clean === '') {
            return null;
        }

        return self::ALIASES[$clean] ?? $clean;
    }

    /**
     * ค่านี้คือเก็บเงินปลายทางหรือไม่ (รวมชื่อเรียกเก่า cash_on_delivery ฯลฯ)
     */
    public static function isCod(?string $method): bool
    {
        return self::normalize($method) === self::COD;
    }

    /**
     * ค่านี้บันทึกลง orders.payment_method ได้หรือไม่ (หลัง normalize)
     */
    public static function isOrderValue(?string $method): bool
    {
        $normalized = self::normalize($method);

        return $normalized !== null && in_array($normalized, self::ORDER_VALUES, true);
    }

    /**
     * ชื่อ provider ที่ PaymentService ใช้ (เช่น cod → cash_on_delivery)
     */
    public static function providerKey(string $method): string
    {
        $normalized = self::normalize($method) ?? $method;

        return self::PROVIDER_KEYS[$normalized] ?? $normalized;
    }

    /**
     * ชื่อภาษาไทยสำหรับแสดงผล
     */
    public static function labelTh(?string $method): string
    {
        return match (self::normalize($method)) {
            self::WALLET => 'กระเป๋าเงิน',
            self::PROMPTPAY => 'พร้อมเพย์ (สแกน QR)',
            self::BANK_TRANSFER => 'โอนเงินผ่านธนาคาร',
            self::CREDIT_CARD => 'บัตรเครดิต/เดบิต',
            self::COD => 'เงินสดตอนรับของ',
            self::PAYSOLUTIONS => 'PaySolutions',
            self::COINS => 'เหรียญ',
            self::TPIX => 'เหรียญ TPIX',
            default => 'ไม่ระบุ',
        };
    }
}
