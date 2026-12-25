<?php

namespace App\Services\Eve;

/**
 * 🎫 เมื่อ Eve ไม่รู้คำตอบหรือลูกค้าต้องการคนดูแล → พาไปบทเรียนในห้องเรียน และส่งต่อทีมงานผ่านตั๋วช่วยเหลือ
 *
 * เจ้าของสั่ง: ไม่มีข้อมูลให้พามาเรียนที่ห้องเรียน และถ้ายังไม่รู้ต้องแนะนำระบบ ticket — กฎใน prompt อย่างเดียวไม่พอ (โมเดลลืมได้)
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

    /** Eve ยอมรับในคำตอบว่าไม่รู้หรือไม่มีข้อมูล */
    public function admitsUnknown(string $reply): bool
    {
        return preg_match(self::UNKNOWN, $reply) === 1;
    }

    /**
     * ตรวจคำตอบสุดท้าย → คืน [คำตอบ, ต้องโชว์ปุ่มแจ้งทีมงานไหม]
     *
     * @param  bool  $foundProducts  เจอสินค้าให้แล้ว = ไม่ใช่ทางตัน ไม่ต้องส่งต่อ
     * @param  array{title: string}|null  $lesson  บทเรียนที่ตรงกับคำถาม (EveClassroomGuide::find)
     * @return array{0:string,1:bool}
     */
    public function finish(string $reply, string $message, EveActor $actor, bool $foundProducts = false, ?array $lesson = null): array
    {
        $toTeam = $this->asked($message) || $this->pointsToTeam($reply);
        if ($foundProducts || ! $this->admitsUnknown($reply)) {
            return [$reply, $toTeam];
        }

        // มีบทเรียนตรงเรื่อง → ชวนไปเรียนก่อน (คำตอบพูดถึงห้องเรียนอยู่แล้วไม่ต้องพูดซ้ำ)
        $learn = $lesson !== null && ! str_contains($reply, 'ห้องเรียน')
            ? "\n\nเรื่องนี้มีสอนในห้องเรียน เรื่อง \"{$lesson['title']}\" ค่ะ กดปุ่มด้านล่างเข้าไปเรียนได้เลย"
            : '';
        if ($toTeam) {
            return [$reply.$learn, true];
        }

        if ($actor->isGuest()) {
            // แค่ยังไม่ได้เข้าสู่ระบบ ไม่ใช่ไม่รู้คำตอบ → ปุ่มเข้าสู่ระบบพอ
            if (str_contains($reply, 'เข้าสู่ระบบ')) {
                return [$reply.$learn, false];
            }

            return [$reply.$learn."\n\nเรื่องนี้ถามทีมงานได้ที่หน้าติดต่อเรา หรือเข้าสู่ระบบแล้วเปิดตั๋วช่วยเหลือค่ะ", true];
        }

        $button = '"'.EvePageContext::TICKET_LABEL.'"';

        return [$learn !== ''
            ? $reply.$learn.' ถ้ายังไม่ได้คำตอบ กดปุ่ม '.$button.' ถามทีมงานต่อได้ ทีมงานจะตอบกลับในตั๋วนั้น'
            : $reply."\n\nเรื่องนี้ให้ทีมงานตอบได้ค่ะ กดปุ่ม ".$button.' ด้านล่างแล้วพิมพ์คำถาม ทีมงานจะตอบกลับในตั๋วนั้น ส่วนวิธีใช้งานทุกส่วนมีสอนในห้องเรียนค่ะ', true];
    }
}
