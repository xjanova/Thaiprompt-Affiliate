<?php

namespace App\Services\Fortune;

use Carbon\CarbonInterface;

/**
 * 🌙 (2026-11-03) ชุดข้อความ "พาไปห้องแม่หมอ" สำหรับ FB web-only — ที่เดียวของถ้อยคำทั้งหมด (design หัวข้อ 5)
 *
 * เหตุผล: Facebook แบนเพจที่มีสลิปโอนเงินในแชท → ทุกการดูดวง/จ่ายเงินย้ายไปเว็บจันทรา
 * ข้อความในไฟล์นี้ต้อง "เนียน" — ชวนเหมือนแม่หมอเชิญเข้าห้อง **ห้ามพูดเรื่องเงิน**
 *
 * กติกาถ้อยคำ (มีเทสต์ lint บังคับ):
 *   - ห้ามมีคำว่า ฟรี บาท ฿ ค่าครู โอน สลิป QR บัญชี LINE/ไลน์ สายงาน รายได้ กระเป๋าเงิน
 *   - ห้ามขู่ว่า "FB จะแบน" และห้ามวาง URL ดิบในข้อความ (ลิงก์อยู่ในปุ่ม web_url เท่านั้น)
 *   - หัว button template ≤ 640 ตัวอักษร · ป้ายปุ่ม ≤ 20 ตัวอักษร
 *
 * ชื่อลูกค้า ({name}) ใส่เฉพาะเมื่อไม่ใช่ 'User'/'คุณ' และยาวไม่เกิน 20 ตัวอักษร
 * ถ้าไม่มีชื่อ บางประโยคใช้คำว่า "เจ้าชะตา" แทน บางประโยคตัดทิ้งเฉย ๆ (ดู NAME_FALLBACK)
 *
 * @example
 * $text = WebHandoffCopy::reply(WebHandoffCopy::KIND_PRICE, 'สมศรี');
 * $qr = WebHandoffCopy::inviteQuickReplies();
 */
final class WebHandoffCopy
{
    // ------------------------------------------------------------
    // payload ของปุ่ม (ฝั่ง webhook ต้องรู้จักทุกตัว — T6)
    // ------------------------------------------------------------

    /** ปุ่มหลัก "เข้าห้องดูดวง" (postback / quick reply) → ตอบด้วยกล่องลิงก์ใหม่ทุกครั้ง */
    public const PAYLOAD_WEB_ROOM = 'WEB_ROOM';

    /** ปุ่ม "เข้ายังไงคะ" → ส่งคำอธิบาย 2 บรรทัด + กล่องลิงก์ใหม่ */
    public const PAYLOAD_WEB_ROOM_HOWTO = 'WEB_ROOM_HOWTO';

    /** ปุ่มพักการชวน 7 วัน (มีอยู่แล้วในระบบ) */
    public const PAYLOAD_SNOOZE = 'INVITE_SNOOZE_7D';

    /** ปุ่มไม่ต้องส่งอีก (มีอยู่แล้วในระบบ) */
    public const PAYLOAD_OPTOUT = 'INVITE_OPTOUT';

    /**
     * 💚 (2026-11-14 เจ้าของสั่ง) ปุ่ม "ดูแบบเดิมทางไลน์" → ตอบด้วยการ์ดไลน์ (ไอดี + รูปสแกน + ปุ่มเพิ่มเพื่อน)
     * ⚠️ ห้ามขึ้นต้นด้วย LINE_ — FortuneChannelManager::FB_WEB_ONLY_SALE_PAYLOAD_PATTERN ตัด LINE_INVITE ทิ้ง
     */
    public const PAYLOAD_LINE_CLASSIC = 'WEB_LINE_CLASSIC';

    // ------------------------------------------------------------
    // ป้ายปุ่ม (≤ 20 ตัวอักษร)
    // ------------------------------------------------------------

    public const LABEL_WEB_ROOM = '🌙 เข้าห้องดูดวง';

    public const LABEL_WEB_ROOM_ALT = '🕯️ ไปนั่งคุยกัน';

    public const LABEL_HOWTO = '❓ เข้ายังไงคะ';

    public const LABEL_SNOOZE = '🔕 พัก 7 วัน';

    public const LABEL_OPTOUT = '🚫 ไม่ต้องส่งอีก';

    /** 💚 ปุ่มทางเลือกแบบเดิม (ดู 39/99 ทางไลน์) — postback PAYLOAD_LINE_CLASSIC */
    public const LABEL_LINE_CLASSIC = '💚 ดูแบบเดิมทางไลน์';

    /** 💚 ปุ่มเปิดแอปไลน์เพิ่มเพื่อน (web_url line.me) */
    public const LABEL_LINE_ADD = '💚 เพิ่มเพื่อนไลน์';

    /** 🧭 ปุ่มโหมดง่าย — หน้าวิซาร์ดทีละขั้นพร้อมเสียงบนเว็บจันทรา (เปิดเมื่อ fortune_web.easy_mode_enabled) */
    public const LABEL_EASY_MODE = '🧭 ให้แม่หมอพาทำ';

    // ------------------------------------------------------------
    // ชนิดข้อความตอบในแชท (หัวกล่อง button template)
    // ------------------------------------------------------------

    /** ลูกค้าขอดูดวง/ขอแพ็กเกจ */
    public const KIND_READING = 'reading';

    /** ลูกค้าถามราคา/วิธีจ่าย */
    public const KIND_PRICE = 'price';

    /** ลูกค้าบอกว่าทำไม่เป็น/กดไม่ได้ (กล่องมีปุ่ม "เข้ายังไงคะ" เพิ่ม) */
    public const KIND_CANNOT = 'cannot';

    /** ลูกค้ากดปุ่ม WEB_ROOM เอง (ข้อความกลาง ๆ) */
    public const KIND_ROOM = 'room';

    /** กดปุ่ม "เข้ายังไงคะ" — คำอธิบาย 2 บรรทัด */
    public const KIND_HOWTO = 'howto';

    /** สลิประดับ C — เก็บหลักฐานแล้ว ส่งเรื่องให้ทีม */
    public const KIND_SLIP_FORWARDED = 'slip_forwarded';

    /** CTA ปิดท้ายงานที่จ่ายแล้ว (แทน 'พิมพ์ ดูดวง') */
    public const KIND_PAID_CTA = 'paid_cta';

    /** 🔐 (รีวิว) บอกว่าเข้าไม่ได้ซ้ำภายใน 24 ชม. — แจ้งทีมให้ช่วยแล้ว (ไม่ส่งกล่องเดิมวนไม่จบ) */
    public const KIND_CANNOT_ESCALATED = 'cannot_escalated';

    /** 💚 (2026-11-14) ลูกค้าขอไลน์ / กดปุ่ม "ดูแบบเดิมทางไลน์" — การ์ดไลน์ */
    public const KIND_LINE = 'line';

    public const KINDS = [
        self::KIND_READING,
        self::KIND_PRICE,
        self::KIND_CANNOT,
        self::KIND_ROOM,
        self::KIND_HOWTO,
        self::KIND_SLIP_FORWARDED,
        self::KIND_PAID_CTA,
        self::KIND_CANNOT_ESCALATED,
        self::KIND_LINE,
    ];

    // ------------------------------------------------------------
    // 💚 (2026-11-14 เจ้าของสั่ง) ทางออกของคนที่ใช้เว็บไม่เป็น — ส่งไลน์ให้ทันที
    //    "คือถ้าทำไม่เป็นต้องพาลูกค้าไปไลน์ หรือใครไม่คุ้นระบบใหม่ ต้องมีทางออกให้ลูกค้า"
    //    ไลน์แม่หมอยังดูดวงแบบเดิมได้ครบ (39/99 + จ่ายในไลน์) — ในไลน์ไม่มีปัญหาแบนเรื่องสลิป
    //    การ์ดไลน์ = รูปสแกนเพิ่มเพื่อน (คนแชทบนคอม) + ไอดีเป็นตัวหนังสือ (ให้ลูกหลานพิมพ์ช่วย)
    //    + ปุ่มเพิ่มเพื่อน + ปุ่มเข้าห้องดูดวงสำรอง
    //    ⚠️ ห้ามมีคำว่า QR ในการ์ด — ด่านเงินชั้นส่ง (FB_WEB_ONLY_MONEY_PATTERN) บล็อก "qr" ทั้งข้อความ
    // ------------------------------------------------------------

    /** ชนิดที่ตอบด้วยการ์ดไลน์ */
    public const LINE_KINDS = [
        self::KIND_LINE,
        self::KIND_CANNOT,
        self::KIND_CANNOT_ESCALATED,
    ];

    /** หัวการ์ดไลน์ ({id} = ไอดีไลน์ เช่น @002dqcls) */
    public const LINE_CARD_TITLE = '💚 ไลน์แม่หมอจันทรา {id}';

    /** คำโปรยการ์ดไลน์ตามชนิด (≤ 80 ตัวอักษร) */
    public const LINE_CARD_SUBTITLES = [
        self::KIND_LINE => 'ดูดวงแบบเดิมทางไลน์ได้เลยค่ะ กดเพิ่มเพื่อน หรือสแกนรูปนี้ แล้วทักแม่หมอนะคะ',
        self::KIND_CANNOT => 'ไม่เป็นไรค่ะ ดูแบบเดิมทางไลน์ได้เลย กดเพิ่มเพื่อน หรือสแกนรูปนี้นะคะ',
        self::KIND_CANNOT_ESCALATED => 'แม่หมอแจ้งทีมให้ทักมาช่วยแล้วค่ะ ระหว่างนี้ทักไลน์ได้เลย กดเพิ่มเพื่อนได้ค่ะ',
    ];

    // ------------------------------------------------------------
    // 💎 (2026-11-14 เจ้าของสั่ง) ถามราคา → บอกราคาจริง แล้วให้เลือกทางจ่าย (ห้อง / ไลน์)
    //    "บอกราคาได้ จ่ายที่ไลน์/เว็บ" — ยังห้าม QR เลขบัญชี สลิป ในแชท FB
    // ------------------------------------------------------------

    /**
     * 🧾 บรรทัดข้อมูลจริง (ราคา/ไอดีไลน์จากหลังบ้าน) ใน directive ของ AI แชท FB web-only
     * FortuneAIService::scrubFbWebOnlyPrompt ไม่ตัดบรรทัดที่ขึ้นต้นด้วยคำนี้
     * (อยู่ในคลาสนี้ ไม่ใช่ใน WebOnlyGateTrait — PHP ห้ามอ่านค่าคงที่ผ่านชื่อ trait)
     */
    public const FACT_MARKER = '[ข้อมูลจริง]';

    /** หัวกล่องราคา */
    public const PRICE_HEADER = '💎 ค่าครูดูดวงกับแม่หมอจันทรา';

    /** ท้ายกล่องราคา — ทางจ่าย 2 ทาง */
    public const PRICE_FOOTER = "สะดวกทางไหนเลือกได้เลยค่ะ\n🌙 เข้าห้องดูดวง — เลือกแพ็กเกจแล้วเปิดไพ่ได้ทันที\n💚 แบบเดิมทางไลน์ — ทักแม่หมอในไลน์";

    /** ข้อความตอบในแชทตามชนิด (หัวกล่อง) */
    public const REPLIES = [
        self::KIND_READING => 'เรื่องนี้แม่หมออยากเปิดไพ่ให้ละเอียดค่ะ 🌙 ห้องแม่หมอเปิดรอไว้แล้ว แตะปุ่มด้านล่างได้เลยนะคะ',
        self::KIND_PRICE => 'รายละเอียดแพ็กเกจทั้งหมดแม่หมอวางไว้ในห้องแล้วค่ะ เข้าไปดูได้สบาย ๆ เลยนะคะ 🌙',
        self::KIND_CANNOT => 'ไม่ยากเลยค่ะ{name} แตะปุ่มด้านล่าง ระบบพาเข้าห้องให้เองเลย ถ้าติดตรงไหน พิมพ์บอกแม่หมอตรงนี้ได้ เดี๋ยวช่วยค่ะ',
        self::KIND_ROOM => 'อยากคุยกับแม่หมอ หรือเปิดไพ่ฟรี แตะปุ่มด้านล่างเข้าห้องดูดวงได้เลยค่ะ 🌙 ระบบพาเข้าให้เอง ไม่ต้องสมัครอะไรเลยนะคะ',
        self::KIND_HOWTO => "1) แตะปุ่ม 🌙 เข้าห้องดูดวง ด้านล่างนี้\n2) รอแป๊บเดียว ระบบพาเข้าห้องให้เอง ไม่ต้องตั้งรหัส ไม่ต้องกรอกอะไรเลยค่ะ",
        self::KIND_SLIP_FORWARDED => 'แม่หมอส่งเรื่องให้ทีมดูให้แล้วค่ะ 🙏 ระหว่างนี้ห้องแม่หมอเปิดรอไว้นะคะ',
        self::KIND_PAID_CTA => 'ถ้าอยากให้แม่หมอเปิดไพ่เรื่องอื่นอีก แม่หมอรออยู่ในห้องนะคะ 🌙',
        self::KIND_CANNOT_ESCALATED => 'แม่หมอแจ้งทีมให้ช่วยดูแล้วนะคะ 🙏 เดี๋ยวมีคนทักกลับมาช่วยตรงนี้ค่ะ ระหว่างนี้ลองแตะปุ่มด้านล่างอีกครั้งได้นะคะ',
        // ใช้เมื่อสร้างการ์ดไลน์ไม่ได้ (ไม่มีไอดีไลน์ในหลังบ้าน) — กล่องธรรมดาพาเข้าห้องแทน
        self::KIND_LINE => 'แม่หมอเปิดห้องรอไว้แล้วค่ะ 🌙 แตะปุ่มด้านล่าง ระบบพาเข้าให้เอง ไม่ต้องสมัครอะไรเลยนะคะ',
    ];

    // ------------------------------------------------------------
    // 🧾 (2026-11-17 เจ้าของสั่ง) แม่หมอทักตามบิลที่เปิดบนเว็บแต่ยังไม่จ่าย — "ทำแบบอัตโนมัติ"
    //    ลูกค้าจากเพจกดแพ็กเกจในห้องเว็บแล้วเงียบหาย (14 วัน: ไม่จ่าย 8 คน มาจาก FB ทุกคน)
    //    กล่องนี้ส่งใน Messenger → ห้ามมีคำเรื่องเงิน/ทางจ่ายเด็ดขาด (FORBIDDEN_REGEX + ด่านเงินชั้นส่ง)
    //    แค่บอกว่าแพ็กเกจที่เลือกยังรออยู่ แล้วปุ่มพากลับห้อง — หน้าห้องเปิดบิลเดิมให้เอง (เว็บ /chat/pay)
    // ------------------------------------------------------------

    /** ปลายทางบนเว็บจันทรา: เข้าห้องแม่หมอแล้วเปิดบิลที่ค้างอยู่ให้ทันที */
    public const BILL_NUDGE_PATH = '/chat/pay';

    /** ข้อความทวงตามจังหวะ (1 = ไม่นานหลังเปิดบิล · 2 = ทักซ้ำครั้งสุดท้ายในวันเดียวกัน) */
    public const BILL_NUDGES = [
        1 => 'แม่หมอเห็นว่าเลือกแพ็กเกจไว้ในห้องแล้ว แต่ยังไม่ได้เปิดไพ่เลยนะคะ 🌙 ติดขัดตรงไหน พิมพ์บอกแม่หมอตรงนี้ได้เลยค่ะ ถ้าพร้อมแล้ว แตะปุ่มด้านล่าง ทำต่อจากเดิมได้ทันทีค่ะ',
        2 => 'แม่หมอยังเก็บแพ็กเกจที่เลือกไว้ให้ในห้องนะคะ 🕯️ ไม่ต้องเริ่มใหม่ แตะปุ่มด้านล่างกลับไปเปิดไพ่ต่อได้เลยค่ะ ถ้ายังไม่สะดวกก็ไม่เป็นไรนะคะ แม่หมออยู่ตรงนี้เสมอค่ะ',
    ];

    /** ข้อความทวงของจังหวะนั้น (จังหวะที่ไม่รู้จัก → null) */
    public static function billNudge(int $stage): ?string
    {
        return self::BILL_NUDGES[$stage] ?? null;
    }

    // ------------------------------------------------------------
    // 🔮 (2026-11-04 เจ้าของสั่ง) การ์ดรูป "เข้าสู่ระบบดูดวง" — ใช้แทนกล่องปุ่มเมื่อพาไปเว็บเพื่อดูดวง
    //    "ส่งมาหน้าห้องดูดวงให้เลือกเลย แต่ต้องบอกให้ลูกค้ากดที่การ์ดรูปภาพมา ใช้รูปเดียว ทำใหม่ บอกว่า เข้าสู่ระบบดูดวง"
    //    generic template: หัว/คำโปรย ≤ 80 ตัวอักษร · แตะรูปหรือแตะปุ่มก็เข้าได้ (default_action)
    // ------------------------------------------------------------

    /** รูปการ์ด (public/) — เปลี่ยนรูปแล้วเลื่อน ?v= ให้ FB ดึงรูปใหม่ */
    public const CARD_IMAGE_PATH = 'images/fortune/web-enter-reading.jpg?v=1';

    public const CARD_TITLE = '🔮 เข้าสู่ระบบดูดวง';

    /** ป้ายปุ่มใต้การ์ด (≤ 20 ตัวอักษร) */
    public const LABEL_ENTER_READING = '🔮 เข้าสู่ระบบดูดวง';

    /**
     * ชนิดที่ส่งเป็นการ์ดรูป (ชนิดอื่นยังเป็นกล่องข้อความ+ปุ่ม เพราะข้อความต้องอธิบายเรื่องเฉพาะ)
     * 💎 (2026-11-14) KIND_PRICE ย้ายไปเป็นกล่องราคา (button template บอกราคาจริง) — ไม่ใช่การ์ดแล้ว
     */
    public const CARD_KINDS = [
        self::KIND_READING,
        self::KIND_ROOM,
        self::KIND_PAID_CTA,
    ];

    /** คำโปรยใต้หัวการ์ด (≤ 80 ตัวอักษร) — ต้องบอกให้แตะที่รูปทุกข้อ */
    public const CARD_SUBTITLES = [
        self::KIND_READING => '👆 แตะที่รูปนี้ แล้วเลือกห้องดูดวงได้เลยค่ะ ระบบพาเข้าให้เอง ไม่ต้องสมัคร',
        self::KIND_PRICE => 'แพ็กเกจทั้งหมดอยู่ในห้องดูดวงค่ะ 👆 แตะที่รูปนี้ ระบบพาเข้าให้เอง',
        self::KIND_ROOM => '👆 แตะที่รูปนี้ แล้วเลือกห้องดูดวงได้เลยค่ะ ระบบพาเข้าให้เอง ไม่ต้องสมัคร',
        self::KIND_PAID_CTA => 'อยากเปิดไพ่เรื่องอื่นอีก 👆 แตะที่รูปนี้ เลือกห้องดูดวงได้เลยค่ะ',
    ];

    // ------------------------------------------------------------
    // 🎁 (2026-11-14 เจ้าของสั่ง) คนมาครั้งแรก — "วันนี้มีสิทธิ์ดูดวงฟรี กดได้เลย"
    //    คนมาครั้งแรก = PSID นี้ยังไม่มีบัญชีในระบบ (ตัวค้นเดียวกับตอนแตะลิงก์ ⇒ แตะแล้วได้บัญชีใหม่)
    //    เว็บจันทราแจกไพ่ฟรี 1 ใบต่อบัญชีจริง (juntraweb FreeReadingPolicy) และหน้าเลือกห้อง
    //    ของคนมาครั้งแรกมีปุ่ม "ดูดวงฟรีเลย" รออยู่ — ถ้อยคำนี้จึงเป็นเรื่องจริง ไม่ใช่คำโฆษณาลอย ๆ
    //    ใช้เฉพาะกล่องที่ตอบลูกค้า (ลูกค้าทัก/กดก่อน) — DM ชวนที่บอทส่งเองยังห้ามคำว่า "ฟรี" ตามเดิม
    // ------------------------------------------------------------

    public const CARD_TITLE_FIRST_VISIT = '🎁 วันนี้คุณมีสิทธิ์ดูดวงฟรี!';

    public const CARD_SUBTITLE_FIRST_VISIT = '👆 กดได้เลยค่ะ แตะที่รูปนี้ เปิดไพ่ฟรีได้ทันที ไม่ต้องสมัคร';

    /** ป้ายปุ่มลิงก์ของคนมาครั้งแรก (≤ 20 ตัวอักษร) */
    public const LABEL_FIRST_VISIT = '🎁 ดูดวงฟรี กดเลย';

    /** หัว/คำโปรยของ generic template สูงสุด */
    public const CARD_TEXT_MAX = 80;

    /** สร้างลิงก์ไม่ได้ (fail-closed) — ส่งพร้อม quick reply WEB_ROOM และแจ้งแอดมิน */
    public const FAIL_CLOSED = 'ห้องแม่หมอกำลังจัดเตรียมอยู่สักครู่นะคะ 🙏 อีกเดี๋ยวลองแตะ 🌙 เข้าห้องดูดวง อีกครั้งได้เลยค่ะ';

    /** รับสลิประดับ B (บิลค้างก่อน T0) — สั้น ไม่ขาย */
    public const SLIP_RECEIVED = 'แม่หมอได้รับแล้วนะคะ กำลังเช็คให้อยู่ค่ะ 🙏';

    /**
     * 🔐 (รีวิว) ลูกค้าที่เงินถูกพักรอตรวจ (partial hold) ถามสถานะ — ห้ามมีคำเรื่องเงิน
     * (ข้อความเดิม "ยอดที่โอนมา…" โดนด่านเงินชั้นส่ง (T9) บล็อกทั้งข้อความ = ลูกค้าที่เพิ่งจ่ายเงินได้ความเงียบ)
     */
    public const HOLD = 'แม่หมอรับเรื่องไว้แล้วนะคะ ทีมกำลังตรวจให้อยู่ เดี๋ยวแจ้งกลับทางนี้ค่ะ 🙏';

    /** 🔐 (รีวิว) ลูกค้าตอบคำถามยืนยันยอด (fuzzy) ใต้ web-only — ไม่ตัดบิลเอง ส่งให้ทีมตรวจ */
    public const FUZZY_ANSWER_ACK = 'รับทราบค่ะ 🙏 แม่หมอให้ทีมช่วยตรวจให้อีกครั้งนะคะ เดี๋ยวแจ้งกลับทางนี้ค่ะ';

    /**
     * ตอบใต้คอมเมนต์สาธารณะ — ห้ามชวน "ดูดวงในแชท"
     *
     * ⚠️ (2026-11-09) ห้ามใช้ส่งตรงอีก — ประโยคเดียวซ้ำทุกคอมเมนต์ = สัญญาณสแปมของ Facebook
     *    (177/184 คอมเมนต์ในวันแรกที่เปิด web-only) ให้ใช้ CommentReplyComposer::compose() แทน
     *    คงค่าไว้เพื่อ lint test และโค้ดเก่าที่อ้างชื่อนี้เท่านั้น
     */
    public const COMMENT_REPLY = 'แม่หมอทักไปใน inbox แล้วนะคะ 🌙';

    // ------------------------------------------------------------
    // ข้อความชวน (DM ขาออก) — seed เป็น mode='web'
    // ------------------------------------------------------------

    /** ใช้ได้ทุกเวลา */
    public const WINDOW_ANY = 'any';

    /** 18:00-22:59 (เวลาไทย) */
    public const WINDOW_EVENING = 'evening';

    /** 05:00-09:59 (เวลาไทย) */
    public const WINDOW_MORNING = 'morning';

    /**
     * ข้อความชวน 9 แบบ
     *
     * - window: ช่วงเวลาที่ใช้ได้
     * - continuity: true = ใช้ได้หลัง deploy ความต่อเนื่องของแชท (T17/J2) แล้วเท่านั้น
     * - topic: null = ทุกเรื่อง / 'love' = เฉพาะเรื่องหัวใจ
     *
     * @var array<int, array{text:string, window:string, continuity:bool, topic:?string}>
     */
    public const INVITES = [
        1 => ['text' => '🌙 {name}คะ เรื่องที่อยากถาม แม่หมอขอคุยกันในห้องส่วนตัวนะคะ เงียบ ๆ สองคน คุยกันได้ยาว ๆ แม่หมอเปิดห้องรอไว้แล้วค่ะ', 'window' => self::WINDOW_ANY, 'continuity' => false, 'topic' => null],
        2 => ['text' => 'แม่หมอจัดห้องไว้ให้{name}แล้วนะคะ 🕯️ จุดเทียนรอไว้แล้ว เปิดไพ่ให้ได้เต็มที่ที่นั่นเลยค่ะ', 'window' => self::WINDOW_ANY, 'continuity' => false, 'topic' => null],
        3 => ['text' => 'เรื่องหัวใจแบบนี้ คุยกันสองคนดีกว่านะคะ{name} 💜 แม่หมอรออยู่ในห้องแล้วค่ะ', 'window' => self::WINDOW_ANY, 'continuity' => false, 'topic' => 'love'],
        4 => ['text' => 'ดวงช่วงนี้ของ{name}มีอะไรอยากบอกอยู่ค่ะ ✨ ขอเปิดไพ่ในห้องแม่หมอนะคะ คำทำนายเก็บไว้ให้ย้อนอ่านได้ทุกเมื่อค่ะ', 'window' => self::WINDOW_ANY, 'continuity' => false, 'topic' => null],
        5 => ['text' => 'คืนนี้แม่หมอเปิดห้องรับเจ้าชะตาอยู่ค่ะ 🕯️ ถ้าใจยังค้างเรื่องไหน เข้ามานั่งคุยกันได้นะคะ', 'window' => self::WINDOW_EVENING, 'continuity' => false, 'topic' => null],
        // 🔐 (รีวิว) เดิมสัญญา "ไพ่ประจำวันวางรอในห้อง" แต่ห้องแม่หมอไม่มีไพ่ประจำวัน — ดู RETIRED_INVITES
        6 => ['text' => 'อรุณสวัสดิ์ค่ะ{name} ☀️ เช้านี้ใจเป็นยังไงบ้างคะ แม่หมอเปิดห้องรอแล้ว แวะมาคุยกันได้นะคะ', 'window' => self::WINDOW_MORNING, 'continuity' => false, 'topic' => null],
        7 => ['text' => 'แตะทีเดียวก็เข้าห้องดูดวงได้เลยค่ะ ไม่ต้องตั้งรหัส ไม่ต้องกรอกอะไรเลย 🌙', 'window' => self::WINDOW_ANY, 'continuity' => false, 'topic' => null],
        8 => ['text' => 'แม่หมอไม่ได้หายไปไหนนะคะ{name} แค่ย้ายมานั่งห้องที่สงบกว่า 🌙 เรื่องที่เราคุยกันไว้ แม่หมอเก็บไว้ให้ครบ เข้ามาคุยต่อได้เลยค่ะ', 'window' => self::WINDOW_ANY, 'continuity' => true, 'topic' => null],
        9 => ['text' => 'เมื่อกี้ที่{name}เล่ามา แม่หมอฟังอยู่นะคะ ขอไปนั่งคุยต่อในห้องแม่หมอได้ไหมคะ จะได้ดูให้ละเอียด ✨', 'window' => self::WINDOW_ANY, 'continuity' => true, 'topic' => null],
    ];

    /**
     * 🔐 (รีวิว) ถ้อยคำชวนที่เลิกใช้แล้ว — seeder ปิด (is_active=false) แถวที่ยังเป็นข้อความเดิมเป๊ะ
     * (seeder จับคู่ด้วยข้อความ: แก้ INVITES แล้วแถวเก่ายังเปิดอยู่ถ้าไม่ปิดตรงนี้)
     *
     * @var array<int, string>
     */
    public const RETIRED_INVITES = [
        'อรุณสวัสดิ์ค่ะ{name} ☀️ ไพ่ประจำวันของเจ้าชะตาวางรอในห้องแม่หมอแล้ว แวะมาเปิดดูได้นะคะ',
    ];

    /**
     * คำที่ใช้แทน {name} เมื่อไม่มีชื่อ — คีย์ = 'invite_{n}' หรือชนิดข้อความตอบ
     * ไม่อยู่ในรายการ = ใช้ 'เจ้าชะตา'
     */
    public const NAME_FALLBACK = [
        'invite_3' => '',
        'invite_6' => '',
        'invite_8' => '',
        self::KIND_CANNOT => '',
        self::KIND_CANNOT_ESCALATED => '',
    ];

    public const DEFAULT_NAME_FALLBACK = 'เจ้าชะตา';

    /** ชื่อยาวเกินนี้ไม่ใส่ (design หัวข้อ 4) */
    public const NAME_MAX_LENGTH = 20;

    /** หัว button template สูงสุด */
    public const BOX_TEXT_MAX = 640;

    /**
     * คำต้องห้ามในทุกถ้อยคำของไฟล์นี้ (ใช้ใน lint test และให้ T11 ใช้ตรวจ seeder ได้)
     */
    public const FORBIDDEN_REGEX = '/(โอน|สลิป|บัญชี|บาท|฿|ค่าครู|LINE|ไลน์|ฟรี|สายงาน|รายได้|QR|คิวอาร์|กระเป๋าเงิน|แบน)/iu';

    /**
     * คำต้องห้ามของ "คำตอบ" ที่ลูกค้าทักมาก่อน — เหมือน FORBIDDEN_REGEX แต่อนุญาต "ฟรี"
     * (เจ้าของสั่ง 2026-11-03: กล่องพาไปห้องบอกได้ว่าคุย/เปิดไพ่ฟรีบนเว็บ — "ฟรี" ยังห้ามใน DM ชวนที่บอทส่งเอง)
     */
    public const REPLY_FORBIDDEN_REGEX = '/(โอน|สลิป|บัญชี|บาท|฿|ค่าครู|LINE|ไลน์|สายงาน|รายได้|QR|คิวอาร์|กระเป๋าเงิน|แบน)/iu';

    /**
     * หัวข้อของข้อความลูกค้า → ใช้ติดป้าย intent_topic ของ handoff
     *
     * ลำดับสำคัญ: คุณไสยก่อน (เฉพาะทาง) แล้วความรัก (กัน "แต่งงาน" ไปตก "งาน")
     *
     * @var array<string, array<int,string>>
     */
    public const TOPIC_KEYWORDS = [
        'kunsai' => ['คุณไสย', 'ไสยศาสตร์', 'ไสย', 'ของใส่', 'โดนของ', 'ทำของ', 'มนต์ดำ', 'คุณผี', 'เสน่ห์ยาแฝด'],
        'love' => ['ความรัก', 'แต่งงาน', 'เนื้อคู่', 'แฟน', 'สามี', 'ภรรยา', 'คนคุย', 'หัวใจ', 'คู่ครอง', 'รัก', 'อกหัก', 'นอกใจ'],
        'career' => ['การงาน', 'อาชีพ', 'ธุรกิจ', 'เลื่อนตำแหน่ง', 'สมัครงาน', 'ย้ายงาน', 'เปลี่ยนงาน', 'สอบ', 'งาน', 'ค้าขาย'],
        'money' => ['การเงิน', 'หนี้', 'โชคลาภ', 'หวย', 'ลาภ', 'เงินทอง', 'รวย', 'ลงทุน'],
        'health' => ['สุขภาพ', 'ป่วย', 'โรค', 'ผ่าตัด', 'หมอ', 'อาการ'],
    ];

    /** ถ้าข้อความเป็นเรื่องจ่ายเงิน → หัวข้อ general (ห้ามตีเป็น money) */
    private const PAYMENT_HINT_REGEX = '/(โอน|จ่าย|ชำระ|ราคา|บัญชี|สลิป|บาท|฿|ค่าครู|พร้อมเพย์|promptpay|qr|คิวอาร์)/iu';

    /**
     * ข้อความตอบในแชทตามชนิด (ชนิดที่ไม่รู้จัก → KIND_READING)
     */
    public static function reply(string $kind, ?string $name = null): string
    {
        $kind = in_array($kind, self::KINDS, true) ? $kind : self::KIND_READING;

        return self::fill(self::REPLIES[$kind], $name, self::NAME_FALLBACK[$kind] ?? self::DEFAULT_NAME_FALLBACK);
    }

    /** ชนิดนี้ส่งเป็นการ์ดรูปไหม */
    public static function usesCard(string $kind): bool
    {
        return in_array($kind, self::CARD_KINDS, true);
    }

    /**
     * 🧭 path หน้าโหมดง่ายบนเว็บจันทรา (null = ยังไม่เปิด ไม่แสดงปุ่ม)
     * ต้องผ่าน FortuneWebLinkService::TO_PATH_REGEX (path ภายในล้วน) ไม่งั้นถือว่าไม่เปิด
     */
    public static function easyModePath(): ?string
    {
        $path = trim((string) config('services.juntra.easy_mode_path', ''));

        return ($path !== '' && preg_match(\App\Services\FortuneWebLinkService::TO_PATH_REGEX, $path) === 1) ? $path : null;
    }

    /** ชนิดนี้ตอบด้วยการ์ดไลน์ไหม */
    public static function usesLineCard(string $kind): bool
    {
        return in_array($kind, self::LINE_KINDS, true);
    }

    /**
     * ไอดีไลน์ที่ใช้แสดง (ใส่ @ ให้ · ล้างอักขระแปลก) — null = ไม่มี/ผิดรูป
     */
    public static function lineId(?string $basicId): ?string
    {
        $slug = preg_replace('/[^A-Za-z0-9_.\-]/', '', ltrim(trim((string) $basicId), '@')) ?? '';

        return $slug === '' ? null : '@'.$slug;
    }

    /** ลิงก์เพิ่มเพื่อนไลน์ (null = ไม่มีไอดี) */
    public static function lineAddFriendUrl(?string $basicId): ?string
    {
        $id = self::lineId($basicId);

        return $id === null ? null : 'https://line.me/R/ti/p/'.$id;
    }

    /** รูปสแกนเพิ่มเพื่อนไลน์แบบทางการ (null = ไม่มีไอดี) */
    public static function lineQrImageUrl(?string $basicId): ?string
    {
        $id = self::lineId($basicId);
        $slug = $id === null ? '' : (preg_replace('/[^A-Za-z0-9_-]/', '', ltrim($id, '@')) ?? '');

        return $slug === '' ? null : 'https://qr-official.line.me/gs/M_'.$slug.'_GW.png';
    }

    /** หัวการ์ดไลน์ */
    public static function lineCardTitle(string $lineId): string
    {
        return mb_substr(str_replace('{id}', $lineId, self::LINE_CARD_TITLE), 0, self::CARD_TEXT_MAX);
    }

    /** คำโปรยการ์ดไลน์ตามชนิด (ไม่รู้จัก → ของ KIND_LINE) */
    public static function lineCardSubtitle(string $kind): string
    {
        return mb_substr(self::LINE_CARD_SUBTITLES[$kind] ?? self::LINE_CARD_SUBTITLES[self::KIND_LINE], 0, self::CARD_TEXT_MAX);
    }

    /**
     * 💎 กล่องราคา — ราคาจริงจากหลังบ้าน (ห้ามเขียนตายตัว) ≤ 640 ตัว
     *
     * @param  array<int, array{price:int|float, label:string}>  $packages  แพ็กเกจที่เปิดขาย เรียงตามที่จะแสดง
     *
     * @example
     * WebHandoffCopy::priceText([['price' => 39, 'label' => 'เปิดไพ่ 1 ใบ ถามได้ไม่อั้น 7 นาที']]);
     */
    public static function priceText(array $packages): string
    {
        $lines = [self::PRICE_HEADER, ''];
        foreach ($packages as $i => $pkg) {
            $price = (float) ($pkg['price'] ?? 0);
            if ($price <= 0) {
                continue;
            }
            $priceText = fmod($price, 1.0) === 0.0 ? number_format($price, 0) : number_format($price, 2);
            $lines[] = ($i === 0 ? '🔹 ' : '💎 ').$priceText.' บาท — '.trim((string) ($pkg['label'] ?? ''));
        }
        $lines[] = '';
        $lines[] = self::PRICE_FOOTER;

        return mb_substr(implode("\n", $lines), 0, self::BOX_TEXT_MAX);
    }

    /** คำโปรยการ์ดตามชนิด (ไม่รู้จัก → ของ KIND_READING) */
    public static function cardSubtitle(string $kind): string
    {
        return self::CARD_SUBTITLES[$kind] ?? self::CARD_SUBTITLES[self::KIND_READING];
    }

    /**
     * ข้อความของกล่อง/การ์ดตามชนิด (การ์ด = หัว — คำโปรย) — ใช้บันทึกบทสนทนา
     *
     * @param  bool  $firstVisit  🎁 คนมาครั้งแรก — การ์ดเป็นชุด "วันนี้มีสิทธิ์ดูดวงฟรี" (กล่องข้อความไม่เปลี่ยน มีแต่ป้ายปุ่ม)
     */
    public static function boxText(string $kind, ?string $name = null, bool $firstVisit = false): string
    {
        // 💚 การ์ดไลน์/กล่องราคา ขึ้นกับหลังบ้าน (มีไอดีไลน์ไหม / แพ็กเกจไหนเปิด) → ผู้เรียกใช้ textOf(กล่องจริง) ก่อน
        //    ตรงนี้คืนข้อความกล่องข้อความปกติ (ตรงกับกล่องที่ส่งจริงเมื่อไม่มีไอดีไลน์)
        if (! self::usesCard($kind)) {
            return self::reply($kind, $name);
        }

        return $firstVisit
            ? self::CARD_TITLE_FIRST_VISIT.' — '.self::CARD_SUBTITLE_FIRST_VISIT
            : self::CARD_TITLE.' — '.self::cardSubtitle($kind);
    }

    /**
     * ข้อความในกล่องที่ประกอบแล้ว (button template = text · การ์ด generic = หัว — คำโปรย)
     *
     * @param  array<string,mixed>  $box
     */
    public static function textOf(array $box): ?string
    {
        $payload = $box['attachment']['payload'] ?? [];
        $card = $payload['elements'][0] ?? null;
        if (is_array($card)) {
            return trim(($card['title'] ?? '').' — '.($card['subtitle'] ?? ''));
        }

        return isset($payload['text']) ? (string) $payload['text'] : null;
    }

    /**
     * ปุ่มของกล่องที่ประกอบแล้ว (button template หรือการ์ดใบแรก)
     *
     * @param  array<string,mixed>  $box
     * @return array<int,array<string,mixed>>
     */
    public static function buttonsOf(array $box): array
    {
        $payload = $box['attachment']['payload'] ?? [];

        return (array) ($payload['buttons'] ?? $payload['elements'][0]['buttons'] ?? []);
    }

    /**
     * ข้อความชวนตามเลข (1-9) — เลขที่ไม่มี = null
     */
    public static function invite(int $number, ?string $name = null): ?string
    {
        if (! isset(self::INVITES[$number])) {
            return null;
        }

        return self::fill(
            self::INVITES[$number]['text'],
            $name,
            self::NAME_FALLBACK['invite_'.$number] ?? self::DEFAULT_NAME_FALLBACK
        );
    }

    /**
     * เลขข้อความชวนที่ใช้ได้ "ตอนนี้"
     *
     * @param  CarbonInterface|null  $now  เวลา (null = ตอนนี้) — แปลงเป็นเวลาไทยก่อนเทียบช่วง
     * @param  bool  $continuityLive  ความต่อเนื่องของแชท deploy แล้วหรือยัง (ข้อ 8/9)
     * @param  string|null  $topic  หัวข้อของลูกค้า (ข้อ 3 ใช้เฉพาะ love)
     * @return array<int,int>
     */
    public static function eligibleInviteNumbers(?CarbonInterface $now = null, bool $continuityLive = false, ?string $topic = null): array
    {
        $hour = (int) ($now ?? now())->copy()->setTimezone('Asia/Bangkok')->format('G');

        $out = [];
        foreach (self::INVITES as $n => $row) {
            if ($row['continuity'] && ! $continuityLive) {
                continue;
            }
            if ($row['topic'] !== null && $row['topic'] !== $topic) {
                continue;
            }
            if ($row['window'] === self::WINDOW_EVENING && ! ($hour >= 18 && $hour < 23)) {
                continue;
            }
            if ($row['window'] === self::WINDOW_MORNING && ! ($hour >= 5 && $hour < 10)) {
                continue;
            }
            $out[] = $n;
        }

        return $out;
    }

    /**
     * สุ่มข้อความชวนที่ใช้ได้ตอนนี้ 1 ข้อ
     *
     * @param  int|null  $seed  ใส่เลขเดิม = ได้ข้อเดิม (เช่น crc32 ของ PSID ให้แต่ละคนได้ข้อคงที่)
     */
    public static function pickInvite(?string $name = null, ?CarbonInterface $now = null, bool $continuityLive = false, ?string $topic = null, ?int $seed = null): string
    {
        $numbers = self::eligibleInviteNumbers($now, $continuityLive, $topic);
        if ($numbers === []) {
            $numbers = [1];
        }

        $index = $seed === null ? random_int(0, count($numbers) - 1) : abs($seed) % count($numbers);

        return (string) self::invite($numbers[$index], $name);
    }

    /**
     * quick reply ของ DM ชวน: [🌙 เข้าห้องดูดวง] [🔕 พัก 7 วัน] [🚫 ไม่ต้องส่งอีก]
     *
     * @return array<int, array{content_type:string,title:string,payload:string}>
     */
    public static function inviteQuickReplies(): array
    {
        return [
            ['content_type' => 'text', 'title' => self::LABEL_WEB_ROOM, 'payload' => self::PAYLOAD_WEB_ROOM],
            ['content_type' => 'text', 'title' => self::LABEL_SNOOZE, 'payload' => self::PAYLOAD_SNOOZE],
            ['content_type' => 'text', 'title' => self::LABEL_OPTOUT, 'payload' => self::PAYLOAD_OPTOUT],
        ];
    }

    /**
     * quick reply ปุ่มเดียว "🌙 เข้าห้องดูดวง" (ใช้กับข้อความ fail-closed)
     *
     * @return array<int, array{content_type:string,title:string,payload:string}>
     */
    public static function webRoomQuickReply(): array
    {
        return [
            ['content_type' => 'text', 'title' => self::LABEL_WEB_ROOM, 'payload' => self::PAYLOAD_WEB_ROOM],
        ];
    }

    /**
     * ชื่อที่ใส่ในข้อความได้ — null เมื่อว่าง / 'User' / 'คุณ' / ยาวเกิน 20 ตัว
     */
    public static function displayName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        // ตัดอักขระควบคุม/ขึ้นบรรทัด แล้วยุบช่องว่าง (กันชื่อแปลก ๆ ทำข้อความพัง)
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name) ?? '';
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');

        if ($clean === '' || in_array(mb_strtolower($clean), ['user', 'คุณ', 'ลูกค้า'], true)) {
            return null;
        }

        // ชื่อที่ดูเหมือนลิงก์ → ไม่ใส่ (ห้ามมี URL ในข้อความ)
        if (preg_match('#(https?://|www\.|\.com|\.online|m\.me)#i', $clean)) {
            return null;
        }

        return mb_strlen($clean) > self::NAME_MAX_LENGTH ? null : $clean;
    }

    /**
     * หัวข้อของข้อความลูกค้า: love|career|money|health|kunsai|general
     */
    public static function detectTopic(?string $text): string
    {
        $text = mb_strtolower(trim((string) $text));
        if ($text === '') {
            return 'general';
        }

        $hasPaymentHint = (bool) preg_match(self::PAYMENT_HINT_REGEX, $text);

        foreach (self::TOPIC_KEYWORDS as $topic => $keywords) {
            // ข้อความเรื่องจ่ายเงิน ("โอนเงินยังไง") ต้องไม่ถูกตีเป็นหัวข้อ "การเงิน"
            if ($topic === 'money' && $hasPaymentHint) {
                continue;
            }
            foreach ($keywords as $kw) {
                if (str_contains($text, $kw)) {
                    return $topic;
                }
            }
        }

        return 'general';
    }

    /**
     * ข้อความทุกบรรทัดในไฟล์นี้ (ใช้ใน lint test)
     *
     * @return array<string,string>
     */
    public static function allLines(): array
    {
        $lines = [];
        foreach (self::REPLIES as $kind => $text) {
            $lines['reply_'.$kind] = $text;
        }
        foreach (self::INVITES as $n => $row) {
            $lines['invite_'.$n] = $row['text'];
        }
        $lines['fail_closed'] = self::FAIL_CLOSED;
        $lines['slip_received'] = self::SLIP_RECEIVED;
        $lines['comment_reply'] = self::COMMENT_REPLY;
        $lines['card_title'] = self::CARD_TITLE;
        foreach (self::CARD_SUBTITLES as $kind => $text) {
            $lines['card_'.$kind] = $text;
        }
        foreach ([self::LABEL_WEB_ROOM, self::LABEL_WEB_ROOM_ALT, self::LABEL_HOWTO, self::LABEL_SNOOZE, self::LABEL_OPTOUT, self::LABEL_ENTER_READING] as $i => $label) {
            $lines['label_'.$i] = $label;
        }
        // กล่องของคนมาครั้งแรกเป็น "คำตอบ" (ลูกค้ากด/ทักก่อน) ⇒ ใช้กฎ reply_ ที่พูด "ฟรี" ได้
        $lines['reply_first_visit_title'] = self::CARD_TITLE_FIRST_VISIT;
        $lines['reply_first_visit_subtitle'] = self::CARD_SUBTITLE_FIRST_VISIT;
        $lines['reply_first_visit_label'] = self::LABEL_FIRST_VISIT;

        return $lines;
    }

    /**
     * แทน {name} ด้วยชื่อ (หรือคำแทนเมื่อไม่มีชื่อ)
     */
    private static function fill(string $template, ?string $name, string $fallback): string
    {
        $display = self::displayName($name);

        return str_replace('{name}', $display ?? $fallback, $template);
    }
}
