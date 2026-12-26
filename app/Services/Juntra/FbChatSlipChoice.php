<?php

namespace App\Services\Juntra;

use App\Models\JuntraChatSlip;
use App\Services\Fortune\WebHandoffCopy;

/**
 * 🧾 (2026-11-24) ถ้อยคำ + ปุ่ม + รหัส ของ "สิทธิ์จากสลิปในแชทเพจ" — ที่เดียวของทั้งฝั่ง FB และฝั่งไลน์
 *
 * เจ้าของ: "ทำให้บอทแม่หมอจันทรา ดูแลคนที่ส่งสลิปในแชทของเฟซบุ๊ค — บอกว่าเราไม่ดูในแชทเฟซบุ๊คแล้ว
 *          เพราะเฟซบุ๊คแบน ให้ไปใช้บริการที่ไลน์หรือเว็บไซต์ แต่บอทเช็คสลิปไว้เพื่อจะพาไปใช้บริการ
 *          ที่ถูกต้อง (ใช้ได้ครั้งเดียว ถ้าใช้ไลน์สลิปนั้นก็ถือว่าถูกใช้แล้ว ไปใช้ที่เว็บไม่ได้)"
 *
 * ทางของลูกค้า:
 *   FB ส่งสลิป → บอทตรวจ (SlipOK) → เก็บสิทธิ์ (held) → กล่องเลือก 2 ปุ่ม
 *     💚 ใช้สิทธิ์ที่ไลน์  = ลิงก์เปิดแชทไลน์แม่หมอพร้อมข้อความรหัส → ส่ง → ไลน์เปิดดวงตามยอด
 *     🌙 ใช้สิทธิ์ที่เว็บไซต์ = postback FBSLIP_WEB_{รหัส} → ปล่อยให้เว็บเติมเครดิต (ทางเดิม)
 *
 * ⚠️ ข้อความที่ส่งใน Messenger ห้ามมีคำในด่านเงินชั้นส่ง (FacebookWebhookService::FB_WEB_ONLY_MONEY_PATTERN:
 *    สลิป / โอนแล้ว / QR / เลขบัญชี / ชำระเงิน ...) — ด่านนั้นบล็อกทั้งข้อความ ลูกค้าจะได้ความเงียบ
 *    ป้ายปุ่มห้ามมีราคา/คำว่า "ดูดวง" (ด่านตัดปุ่มขาย) — ล็อกด้วยเทสต์ FbChatSlipChoiceTest
 *    ข้อความฝั่งไลน์ไม่มีด่านนี้ พูดคำว่าสลิป/บาทได้
 */
final class FbChatSlipChoice
{
    /** postback ปุ่ม "ใช้สิทธิ์ที่เว็บไซต์" — ห้ามขึ้นต้นด้วยคำในด่าน FB_WEB_ONLY_SALE_PAYLOAD_PATTERN */
    public const PAYLOAD_WEB_PREFIX = 'FBSLIP_WEB_';

    /** ป้ายปุ่ม (≤ 20 ตัวอักษร — นับสระ/วรรณยุกต์ไทยด้วย) */
    public const LABEL_LINE = '💚 ใช้ที่ไลน์';

    public const LABEL_WEB = '🌙 ใช้ที่เว็บไซต์';

    public const LABEL_MAX = 20;

    /** ข้อความที่ขึ้นในช่องพิมพ์ของไลน์เมื่อแตะปุ่ม (ลูกค้ากดส่งเอง) */
    public const LINE_CLAIM_TEXT = 'ขอใช้สิทธิ์จากเพจ {code}';

    /** หัว button template สูงสุด */
    public const BOX_TEXT_MAX = 640;

    // ------------------------------------------------------------
    // ฝั่ง FB (Messenger) — ห้ามคำเรื่องทางจ่ายเงิน
    // ------------------------------------------------------------

    public const CHOICE_TEXT = "🙏 ขอแจ้งนะคะ ตอนนี้แม่หมอไม่ได้ดูแลลูกค้าทางแชทเฟซบุ๊คแล้ว เพราะเฟซบุ๊คแบนการดูดวงในแชทของเพจค่ะ\n\n"
        ."✅ แต่แม่หมอเช็ครายการที่ส่งมาให้แล้ว เป็นรายการจริง ยอด {amount} เก็บสิทธิ์ไว้ให้ครบค่ะ\n"
        ."เลือกไปใช้ได้ 1 ที่นะคะ\n"
        ."💚 ไลน์แม่หมอ {line} — แตะปุ่ม แล้วกดส่งข้อความที่ขึ้นมา แม่หมอเปิดดวงให้ต่อทันที\n"
        ."🌙 เว็บไซต์ — แตะปุ่ม แม่หมอเติมเครดิตเข้ากระเป๋าบนเว็บให้\n\n"
        ."⚠️ ใช้ได้ครั้งเดียวนะคะ ใช้ที่ไลน์แล้วจะใช้ที่เว็บไม่ได้ (ใช้ที่เว็บแล้วก็ใช้ที่ไลน์ไม่ได้)\n"
        .'🔑 รหัสสิทธิ์ {code} (พิมพ์รหัสนี้ในไลน์แม่หมอเองก็ได้ค่ะ)';

    public const USED_ON_LINE_TEXT = 'รายการนี้ใช้สิทธิ์ที่ไลน์ไปแล้วนะคะ 🙏 สิทธิ์ใช้ได้ครั้งเดียว แม่หมอรอดูแลต่ออยู่ในไลน์ค่ะ 💚';

    public const NOT_FOUND_TEXT = 'แม่หมอหาสิทธิ์นี้ไม่เจอค่ะ 🙏 แม่หมอแจ้งทีมงานให้ช่วยดูแล้วนะคะ';

    // ------------------------------------------------------------
    // ฝั่งไลน์ — พูดเรื่องเงินได้ตามปกติ
    // ------------------------------------------------------------

    public const LINE_CLAIMED_PREFIX = "✅ รับสิทธิ์จากเพจเฟซบุ๊คเรียบร้อยค่ะ (ยอด {amount} บาท)\n"
        .'สิทธิ์นี้ใช้ที่ไลน์แล้ว จะนำไปใช้ที่เว็บไซต์ไม่ได้นะคะ 🙏';

    public const LINE_ALREADY_HERE_TEXT = 'รหัส {code} ใช้สิทธิ์ที่ไลน์นี้ไปแล้วค่ะ 🙏 แม่หมอกำลังดูแลรายการนี้ให้อยู่ ทำต่อจากเดิมได้เลยนะคะ ✨';

    public const LINE_USED_ELSEWHERE_TEXT = 'รหัส {code} ถูกใช้สิทธิ์ไปแล้วค่ะ 🙏 สิทธิ์จากเพจใช้ได้ครั้งเดียว ถ้าไม่ได้เป็นคนใช้เอง พิมพ์ "คุยกับแม่หมอ" ให้ทีมงานช่วยดูนะคะ';

    public const LINE_USED_ON_WEB_TEXT = 'รหัส {code} เลือกใช้ที่เว็บไซต์ไปแล้วค่ะ 🙏 สิทธิ์จากเพจใช้ได้ครั้งเดียว เครดิตอยู่ในกระเป๋าบนเว็บจันทรานะคะ ✨';

    public const LINE_NOT_FOUND_TEXT = 'แม่หมอหารหัส {code} ไม่เจอค่ะ 🙏 ลองคัดลอกรหัสจากแชทเพจอีกครั้ง หรือพิมพ์ "คุยกับแม่หมอ" ให้ทีมงานช่วยนะคะ';

    public const LINE_TOO_MANY_TRIES_TEXT = 'ลองรหัสหลายครั้งเกินไปค่ะ 🙏 พักสักครู่แล้วลองใหม่ หรือพิมพ์ "คุยกับแม่หมอ" ให้ทีมงานช่วยนะคะ';

    public const LINE_BUSY_TEXT = 'ตอนนี้มีรายการดูดวงค้างอยู่ในไลน์ค่ะ 🙏 แม่หมอเก็บสิทธิ์ {code} ไว้ให้ครบ ทำรายการเดิมให้จบก่อน แล้วส่งรหัสนี้มาใหม่ได้เลยนะคะ';

    public const LINE_BILL_WAITING_TEXT = 'ตอนนี้มีบิลรอชำระค้างอยู่ในไลน์ค่ะ 🙏 แม่หมอเก็บสิทธิ์ {code} ไว้ให้ครบ และแจ้งทีมงานให้ช่วยจัดการให้แล้วนะคะ';

    public const LINE_INFLIGHT_TEXT = 'แม่หมอกำลังเปิดสิทธิ์ {code} ให้อยู่ค่ะ 🙏 รอสักครู่นะคะ ✨';

    public const LINE_ERROR_TEXT = 'แม่หมอรับรหัส {code} แล้ว แต่ระบบขัดข้องนิดหน่อยค่ะ 🙏 สิทธิ์ยังอยู่ครบ ลองส่งรหัสเดิมอีกครั้งในอีกสักครู่นะคะ';

    /**
     * หัวกล่องเลือกที่ใช้สิทธิ์ (FB)
     *
     * @param  string|null  $lineId  ไอดีไลน์แบบมี @ (null = ไม่ใส่ในข้อความ)
     */
    public static function choiceText(float $amount, string $code, ?string $lineId): string
    {
        $text = strtr(self::CHOICE_TEXT, [
            '{amount}' => number_format($amount, 2),
            '{code}' => $code,
            '{line}' => (string) $lineId,
        ]);
        $text = str_replace('  —', ' —', $text);

        return mb_substr($text, 0, self::BOX_TEXT_MAX);
    }

    /** ข้อความนำหน้าคำตอบฝั่งไลน์หลังรับสิทธิ์สำเร็จ */
    public static function lineClaimedPrefix(float $amount): string
    {
        return str_replace('{amount}', number_format($amount, 2), self::LINE_CLAIMED_PREFIX);
    }

    /** แทน {code} ในข้อความฝั่งไลน์ */
    public static function withCode(string $template, string $code): string
    {
        return str_replace('{code}', $code, $template);
    }

    /** payload ปุ่มใช้ที่เว็บ */
    public static function webPayload(string $code): string
    {
        return self::PAYLOAD_WEB_PREFIX.str_replace('-', '', $code);
    }

    /** รหัสจาก payload ปุ่มใช้ที่เว็บ (ไม่ใช่ปุ่มนี้ / รูปผิด = null) */
    public static function codeFromPayload(?string $payload): ?string
    {
        $payload = (string) $payload;
        if (! str_starts_with($payload, self::PAYLOAD_WEB_PREFIX)) {
            return null;
        }

        return JuntraChatSlip::normalizeClaimCode(substr($payload, strlen(self::PAYLOAD_WEB_PREFIX)));
    }

    /**
     * รหัสสิทธิ์ในข้อความไลน์ — รับเฉพาะข้อความสั้นที่มีรหัสเดี่ยว ๆ (กันจับรหัสกลางประโยคยาว)
     *
     * @example FbChatSlipChoice::codeFromText('ขอใช้สิทธิ์จากเพจ FB-7K3WX9PM'); // "FB-7K3WX9PM"
     */
    public static function codeFromText(?string $text): ?string
    {
        $text = trim((string) $text);
        if ($text === '' || mb_strlen($text) > 80) {
            return null;
        }

        // ตัวพิมพ์เล็กก็รับ (ลูกค้าพิมพ์เองในมือถือ) — รูปผิด/ตัวอักษรนอกชุดรหัส = normalizeClaimCode คืน null
        if (preg_match('/(?<![A-Za-z0-9])FB\s?-?\s?([A-Za-z0-9]{8})(?![A-Za-z0-9])/iu', $text, $m) !== 1) {
            return null;
        }

        return JuntraChatSlip::normalizeClaimCode('FB'.$m[1]);
    }

    /**
     * ลิงก์เปิดแชทไลน์แม่หมอพร้อมข้อความรหัสในช่องพิมพ์ (null = ไม่มีไอดีไลน์ในหลังบ้าน)
     * รูปแบบ https://line.me/R/oaMessage/%40{id}/?{ข้อความ} — ลูกค้าแตะแล้วกดส่งเอง
     */
    public static function lineClaimUrl(?string $basicId, string $code): ?string
    {
        $id = WebHandoffCopy::lineId($basicId);
        if ($id === null) {
            return null;
        }

        return 'https://line.me/R/oaMessage/'.rawurlencode($id).'/?'
            .rawurlencode(str_replace('{code}', $code, self::LINE_CLAIM_TEXT));
    }

    /**
     * กล่องเลือก (button template) — null = สร้างไม่ได้ (ไม่มีไอดีไลน์)
     *
     * @return array{attachment: array}|null
     */
    public static function choiceBox(float $amount, string $code, ?string $basicId): ?array
    {
        $lineUrl = self::lineClaimUrl($basicId, $code);
        if ($lineUrl === null) {
            return null;
        }

        return [
            'attachment' => [
                'type' => 'template',
                'payload' => [
                    'template_type' => 'button',
                    'text' => self::choiceText($amount, $code, WebHandoffCopy::lineId($basicId)),
                    'buttons' => [
                        ['type' => 'web_url', 'url' => $lineUrl, 'title' => self::LABEL_LINE],
                        ['type' => 'postback', 'title' => self::LABEL_WEB, 'payload' => self::webPayload($code)],
                    ],
                ],
            ],
        ];
    }

    /**
     * ข้อความทุกบรรทัดที่ส่งใน Messenger (ใช้ใน lint test)
     *
     * @return array<string,string>
     */
    public static function messengerLines(): array
    {
        return [
            'choice' => self::choiceText(99.0, 'FB-ABCDEFGH', '@002dqcls'),
            'used_on_line' => self::USED_ON_LINE_TEXT,
            'not_found' => self::NOT_FOUND_TEXT,
            'label_line' => self::LABEL_LINE,
            'label_web' => self::LABEL_WEB,
        ];
    }
}
