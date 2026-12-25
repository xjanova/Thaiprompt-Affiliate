<?php

namespace App\Services\Eve;

/**
 * 🎫 ส่งต่อให้ทีมงานผ่านตั๋วช่วยเหลือ เมื่อ Eve ไม่รู้คำตอบหรือลูกค้าต้องการคนดูแล
 *
 * เจ้าของสั่ง: ถ้า Eve ไม่รู้ ต้องแนะนำให้ใช้ระบบ ticket — กฎใน prompt อย่างเดียวไม่พอ (โมเดลลืมได้)
 * ตัวนี้จึงเป็นด่านฝั่งเซิร์ฟเวอร์: อ่านคำตอบแล้วเติมประโยคกับปุ่มให้เองทุกครั้ง
 */
class EveTicketHandoff
{
    /** Eve ยอมรับว่าไม่รู้/ไม่มีข้อมูล (ไม่นับ "ถ้าไม่แน่ใจรุ่นไหน..." ที่พูดถึงลูกค้า) */
    private const UNKNOWN = '/((?<!ถ้า|หาก|คุณ|ลูกค้า|ถ้ายัง|หากยัง|หรือ|กรณี)ไม่(แน่ใจ|ทราบ|รู้(?!จัก|สึก|เรื่อง))|ไม่มีข้อมูล|(ดู|ตรวจสอบ|เช็ก|เช็ค|ตอบ)[^\s.]{0,14}ไม่ได้)/u';

    /** คำตอบพูดถึงช่องทางหาทีมงานอยู่แล้ว */
    private const ALREADY_POINTS = '/(ตั๋ว|ทิกเก็ต|ทิคเก็ต|ticket|ติดต่อทีมงาน|แจ้งทีมงาน|ติดต่อเรา)/iu';

    /** ลูกค้าขอคุยกับทีมงานหรือกำลังแจ้งปัญหา */
    public function asked(string $message): bool
    {
        return preg_match(EveKnowledge::SUPPORT_PATTERN, $message) === 1;
    }

    /** คำตอบชวนไปตั๋วช่วยเหลือ/ทีมงานอยู่แล้วหรือไม่ */
    public function pointsToTeam(string $reply): bool
    {
        return preg_match(self::ALREADY_POINTS, $reply) === 1;
    }

    /**
     * ตรวจคำตอบสุดท้าย → คืน [คำตอบ, ต้องโชว์ปุ่มแจ้งทีมงานไหม]
     *
     * @param  bool  $foundProducts  เจอสินค้าให้แล้ว = ไม่ใช่ทางตัน ไม่ต้องส่งต่อ
     * @return array{0:string,1:bool}
     */
    public function finish(string $reply, string $message, EveActor $actor, bool $foundProducts = false): array
    {
        $points = $this->pointsToTeam($reply);
        if ($this->asked($message) || $points) {
            return [$reply, true];
        }

        if ($foundProducts || preg_match(self::UNKNOWN, $reply) !== 1) {
            return [$reply, false];
        }

        if ($actor->isGuest()) {
            // แค่ยังไม่ได้เข้าสู่ระบบ ไม่ใช่ไม่รู้คำตอบ → ปุ่มเข้าสู่ระบบพอ
            return str_contains($reply, 'เข้าสู่ระบบ')
                ? [$reply, false]
                : [$reply."\n\nเรื่องนี้ถามทีมงานได้ที่หน้าติดต่อเรา หรือเข้าสู่ระบบแล้วเปิดตั๋วช่วยเหลือค่ะ", true];
        }

        return [$reply."\n\nเรื่องนี้ให้ทีมงานตอบได้ค่ะ กดปุ่ม \"".EvePageContext::TICKET_LABEL.'" ด้านล่างแล้วพิมพ์คำถาม ทีมงานจะตอบกลับในตั๋วนั้น', true];
    }
}
