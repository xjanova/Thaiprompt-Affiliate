<?php

namespace App\Support;

/**
 * 🌟 กรอบข้อความ "บทสรุปสุดท้ายจากแม่หมอจันทรา" (Grand Finale ไพ่ Celtic 10 ใบ) — ชุดเดียวทุกช่องทาง
 *
 * ทำไมแยกออกมา (2026-11-30 บอสอนุมัติ): เว็บจันทราต้องได้บทสรุปหน้าตาเดียวกับบอท FB/LINE
 *   เดิมกรอบนี้ฝังอยู่ใน CelticCrossConversationTrait::endCelticSession ที่เดียว
 *   ถ้าก๊อปไปเขียนใหม่ฝั่งเว็บ สองที่จะค่อย ๆ ไม่ตรงกัน → ทั้งบอทและเว็บเรียกตัวนี้
 *
 * ⚠️ ข้อความทุกไบต์ต้องเหมือนที่บอทส่งอยู่เดิม — มีเทสต์หมุดไว้ (JuntraFinaleApiTest)
 * ⚠️ ที่นี่มีแค่ "เหตุผลการจบ + หัว + เส้นคั่น + บทสรุป + คำขอบคุณ" เท่านั้น
 *    ของเฉพาะ FB (ชวนกลับมาดูใหม่ / ชวนรีวิว / ชวนฟังเสียง / ขายของ / รูป) อยู่ที่ฝั่งบอทตามเดิม
 */
final class CelticFinaleMessage
{
    /** จำนวนตัว ━ ของเส้นคั่นบน-ล่างบทสรุป */
    private const DIVIDER_LENGTH = 17;

    /**
     * บรรทัดบอกเหตุผลที่จบรอบ (ว่าง = เหตุผลที่ไม่ต้องบอก)
     *
     * @param  string  $reason  max_questions_reached | time_expired | customer_said_done | อื่น ๆ
     * @param  int  $maxQuestions  เพดานจำนวนคำถามของรอบ (ใช้เฉพาะ max_questions_reached)
     * @param  int  $qaWindowMinutes  เวลาถาม-ตอบของรอบเป็นนาที (ใช้เฉพาะ time_expired)
     */
    public static function reasonNotice(string $reason, int $maxQuestions, int $qaWindowMinutes): string
    {
        return match ($reason) {
            'max_questions_reached' => '✅ *ครบ '.max(1, $maxQuestions)." คำถามตามกติกาแล้ว* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n",
            'time_expired' => "⏰ *ครบ {$qaWindowMinutes} นาทีตามกติกาแล้ว* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n",
            'customer_said_done' => "💝 *เจ้าชะตาขอจบรอบนี้* — แม่หมอส่งบทสรุปท้ายให้ค่ะ\n\n",
            default => '',
        };
    }

    /**
     * ครอบบทสรุปด้วยหัว VIP + เส้นคั่น + คำขอบคุณ
     *
     * ลงท้ายด้วย "\n" หลังคำขอบคุณเสมอ (บอทต่อบรรทัดชวนกลับมาดูใหม่ตรงนี้)
     *
     * @example
     * CelticFinaleMessage::wrap($summary, 'time_expired', 0, 15);
     * // "⏰ *ครบ 15 นาทีตามกติกาแล้ว* — ...\n\n🌟✨ *บทสรุปสุดท้ายจากแม่หมอจันทรา* ✨🌟\n..."
     */
    public static function wrap(string $summary, string $reason, int $maxQuestions, int $qaWindowMinutes): string
    {
        $divider = str_repeat('━', self::DIVIDER_LENGTH);

        return self::reasonNotice($reason, $maxQuestions, $qaWindowMinutes)
            ."🌟✨ *บทสรุปสุดท้ายจากแม่หมอจันทรา* ✨🌟\n"
            ."👑 *VIP Master Reading*\n\n"
            .$divider."\n\n"
            .$summary."\n\n"
            .$divider."\n\n"
            ."💎 *ขอบคุณที่ไว้วางใจแม่หมอนะคะ*\n";
    }
}
