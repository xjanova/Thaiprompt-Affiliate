<?php

namespace App\Services\Eve;

/**
 * 🎯 ผลการอ่านเจตนาของข้อความหนึ่งข้อความ (สร้างโดย EveIntentResolver)
 *
 * ทุกส่วนของน้อง Eve ใช้ผลชุดเดียวกันนี้ เพื่อไม่ให้แต่ละส่วนเดาเอาเองแล้วขัดกัน
 * (เดิมปุ่มคิดว่าถามเรื่องถอนเงิน แต่ตัวค้นสินค้าคิดว่ากำลังหาของ)
 */
final class EveIntent
{
    /** หาซื้อสินค้า */
    public const PRODUCT = 'product';

    /** ถามข้อมูลของตัวเอง (ยอดเงิน สถานะ ผลตรวจ) */
    public const ACCOUNT = 'account';

    /** ถามวิธีใช้หรือกติกา */
    public const HOWTO = 'howto';

    /** เจอปัญหา หรืออยากคุยกับทีมงาน */
    public const SUPPORT = 'support';

    /** หาหน้า/เมนู หรือถามว่าระบบทำอะไรได้ */
    public const MENU = 'menu';

    /** ทักทาย ขอบคุณ รับทราบ ลา ล้วนๆ */
    public const SMALLTALK = 'smalltalk';

    /** คุยทั่วไป หรือเรื่องที่กติกาฝั่งเซิร์ฟเวอร์อ่านไม่ออก → ให้โมเดลตัดสินเอง */
    public const CHAT = 'chat';

    /** ตีความได้หลายอย่าง ต้องถามกลับก่อน */
    public const UNCLEAR = 'unclear';

    /**
     * @param  string  $kind  หนึ่งในค่าคงที่ด้านบน
     * @param  array<int,string>  $topics  เรื่องที่ถาม เช่น withdraw, rider (คำเดียวกับหัวข้อใน EveMemberBrain)
     * @param  string  $lookup  ข้อความที่ใช้จับคู่เมนู/ความรู้ (ข้อความต่อเนื่องจะมีเรื่องเดิมนำหน้า)
     * @param  bool  $followUp  ข้อความนี้ต่อจากเรื่องที่คุยค้างไว้
     * @param  bool  $own  ถามถึงข้อมูลของตัวเอง
     * @param  bool  $teach  ถามวิธีหรือกติกา
     * @param  string|null  $carriedQuery  สินค้าที่คุยค้างไว้ (เช่นตอบแค่ "500 บาท")
     * @param  bool  $food  ของกินหรือของสด → ควรพาไปตลาดไทยพร้อม
     * @param  string|null  $reply  คำตอบสำเร็จรูป (มีค่า = ไม่ต้องเรียกโมเดล)
     * @param  array<int,array{label:string,text:string}>  $choices  ตัวเลือกให้กดแทนการพิมพ์
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $topics = [],
        public readonly string $lookup = '',
        public readonly bool $followUp = false,
        public readonly bool $own = false,
        public readonly bool $teach = false,
        public readonly ?string $carriedQuery = null,
        public readonly bool $food = false,
        public readonly ?string $reply = null,
        public readonly array $choices = [],
    ) {}

    public function is(string ...$kinds): bool
    {
        return in_array($this->kind, $kinds, true);
    }

    /** ตอบได้เองโดยไม่ต้องเรียกโมเดล */
    public function answersItself(): bool
    {
        return $this->reply !== null;
    }

    /**
     * หัวข้อข้อมูลบัญชีที่ควรดึงให้โมเดล
     *
     * ถามวิธีทำล้วนๆ → เอาเฉพาะสถานะที่เปลี่ยนคำตอบ (เช่นถอนไม่ได้เพราะ KYC ยังไม่ผ่าน)
     * ไม่ต้องส่งยอดเงินหรือรายการเคลื่อนไหวออกไปโดยไม่จำเป็น
     *
     * @return array<int,string>
     */
    public function memberTopics(): array
    {
        $topics = $this->topics;
        if ($this->teach && ! $this->own && ! $this->is(self::SUPPORT)) {
            $topics = array_intersect($topics, ['withdraw', 'kyc', 'rider', 'shop', 'sales', 'training']);
        }
        // ถามแค่ว่าเมนูอยู่ไหน หรือแจ้งปัญหา ไม่ต้องคำนวณยอดขาย · วิเคราะห์ร้านแล้วไม่ต้องส่งสรุปร้านแบบย่อซ้ำ (นิยามยอดคนละแบบ)
        $topics = array_diff($topics, $this->is(self::MENU, self::SUPPORT) ? ['sales'] : (in_array('sales', $topics, true) ? ['store'] : []));

        return array_values($topics);
    }

    /**
     * หัวข้อความรู้กลาง (กติกา/ขั้นตอน) ที่ควรส่งให้โมเดล — ถามแค่ข้อมูลตัวเองไม่ต้องใช้
     *
     * @return array<int,string>
     */
    public function knowledgeTopics(): array
    {
        if ($this->own && ! $this->teach && ! $this->is(self::SUPPORT)) {
            return array_values(array_intersect($this->topics, ['training']));   // ผลสอบต้องเทียบกับเกณฑ์ผ่านเสมอ
        }

        $topics = array_map(fn (string $t) => $t === 'team' ? 'tree' : $t, $this->topics);
        // คอมมิชชั่นจ่ายตามผัง จึงต้องอธิบายผังคู่กันเสมอ
        if (in_array('commission', $topics, true) && $this->teach) {
            $topics[] = 'tree';
        }

        return array_values(array_unique($topics));
    }

    /** ควรส่งเครื่องมือค้นสินค้าให้โมเดลไหม (รู้แน่ว่าถามเรื่องระบบ = ไม่ต้อง) */
    public function mayWantProduct(): bool
    {
        return $this->is(self::PRODUCT, self::CHAT, self::UNCLEAR);
    }
}
