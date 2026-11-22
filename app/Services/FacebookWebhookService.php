<?php

namespace App\Services;

use App\Contracts\MessagingPlatformInterface;
use App\Models\FortuneReading;
use App\Models\FortuneResponseTemplate;
use App\Models\FortuneTellingSetting;
use App\Services\Fortune\FortunePageContext;
use App\Services\Fortune\FortuneRecipient;
use App\Support\FacebookGraphApi;
use App\Support\SafeLog;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Facebook Webhook Service
 *
 * จัดการ Facebook Messenger Platform API (เวอร์ชันกลางจาก FacebookGraphApi)
 * รับ webhook events, ส่ง messages, รูปภาพ, typing indicator
 *
 * รองรับ:
 * - ส่งข้อความยาวแบบแบ่ง (message splitting)
 * - ส่งรูปภาพผ่าน Messenger
 * - Typing indicator ระหว่างประมวลผล
 * - Webhook signature verification
 * - Quick replies buttons
 */
class FacebookWebhookService implements \App\Contracts\FortuneMessengerSender, MessagingPlatformInterface
{
    /**
     * 🏷️ MESSAGE_TAG ยังใช้ส่งนอกกรอบ 24 ชม. ได้ไหม
     *
     * ⛔ 2026-08-13 — ยิงทดสอบจริงแล้ว (`fortune:fb-tag-probe --to=<PSID จริง>`) ผลชี้ขาด:
     *     CONFIRMED_EVENT_UPDATE  → subcode 1893061 "ไม่อนุญาตให้ใช้แท็กข้อความที่เลิกใช้แล้ว"
     *     ACCOUNT_UPDATE          → subcode 1893061 (เหมือนกัน)
     *     POST_PURCHASE_UPDATE    → subcode 1893061 (ตัวที่โค้ดนี้ใช้มาตลอด)
     *     HUMAN_AGENT             → subcode 2018276 "ต้องได้รับการอนุมัติก่อน" (ต้อง App Review)
     *   ⇒ **ไม่มีแท็กไหนใช้ได้เลยสำหรับเพจนี้**
     *
     * ผลกระทบก่อนแก้: retry MESSAGE_TAG 102 ครั้ง/วัน ที่ไม่มีทางสำเร็จ
     *   — ลูกค้าไม่ได้ข้อความ **และ** เสีย call ตกน้ำให้ Meta นับเป็นสัญญาณสแปม
     *
     * 🕰️ ของเดิมเชื่อผิดมา 2 เดือนเพราะคอมเมนต์ในโค้ดเขียนว่า
     *   "✅ POST_PURCHASE_UPDATE ใช้ได้ทันที" / "ใช้แทน HUMAN_AGENT ไม่ต้องขออนุมัติ"
     *   ซึ่งเคยจริงตอนเขียน แต่ Meta ยกเลิกไปแล้ว — **คอมเมนต์ไม่ใช่หลักฐาน ต้องยิงถามจริง**
     *
     * ✅ ทางที่ยังใช้ได้และกว้างกว่าเดิม: **Private Reply (`recipient.comment_id`) window 7 วัน**
     *    (MESSAGE_TAG เดิมครอบได้แค่คนที่เรามี PSID — Private Reply ครอบทุกคนที่คอมเมนต์)
     *
     * 🔁 วิธีเปิดกลับเมื่อ Meta อนุมัติ HUMAN_AGENT: เปลี่ยนเป็น true + ตั้ง MESSAGE_TAG_NAME = 'HUMAN_AGENT'
     *    แล้วรัน `php artisan fortune:fb-tag-probe --to=<PSID>` ยืนยันก่อน deploy
     */
    public const MESSAGE_TAG_USABLE = false;

    /** แท็กที่จะใช้เมื่อ MESSAGE_TAG_USABLE = true (ดูเหตุผลด้านบน) */
    public const MESSAGE_TAG_NAME = 'POST_PURCHASE_UPDATE';

    /**
     * subcode ที่แปลว่า "แท็กนี้ใช้ไม่ได้" — ห้าม retry ต่อ
     *
     * ⚠️ 1893061 (แท็กถูกยกเลิก) เคย **ตกลิสต์** ทำให้ warning ไม่เคยขึ้นเลย 2 เดือน
     *    ของเดิมดักแค่ 2018276 → เจอ 1893061 แล้วเงียบ ไม่มีใครรู้ว่าข้อความหาย
     */
    public const DEAD_TAG_SUBCODES = [1893061, 2018276];

    /** 🚦 กุญแจ circuit breaker ของการอ่านคอมเมนต์ (ดูเหตุผลที่ listCommentsForPost) */
    public const READ_COMMENTS_BREAKER_KEY = 'fb_read_comments_breaker';

    /** พักนานเท่าไรเมื่อ breaker อ่านคอมเมนต์ทำงาน (ชั่วโมง) */
    protected const READ_COMMENTS_BREAKER_HOURS = 6;

    /**
     * 🚦 error code ของ Graph ที่แปลว่า "ทั้งเพจอ่านไม่ได้" ไม่ใช่ "โพสต์นี้โพสต์เดียว"
     *
     * เจอตัวใดตัวหนึ่ง = ตัดวงจรทันที ไม่งั้นวนยิงต่ออีก 199 โพสต์แล้วล้มเหมือนกันหมด
     *
     *   10  — ต้องมี pages_read_user_content
     *   102 — session key ใช้ไม่ได้แล้ว (คนถอดสิทธิ์แอป / เปลี่ยนรหัสผ่าน)
     *   104 — ไม่ได้ส่ง access_token มาเลย
     *   190 — token หมดอายุ / ถูกเพิกถอน
     *   200 — Missing Permissions
     *   463 — token หมดอายุ (subcode ของสาย OAuth)
     *
     * ⚠️ 104 เพิ่งถูกเพิ่ม (2026-08-21) — ก่อนหน้านี้ตกลิสต์ จึงยิง Graph ทิ้งทุกชั่วโมงโดยไม่มีใครรู้
     *    แต่ต้องเข้าใจให้ตรง: 104 รอบนั้น **ไม่ใช่สิทธิ์ไม่พอ** เป็นบั๊กของเราเองที่ล้าง
     *    query string ของ paging.next ทิ้ง (ดู graphGet) — แก้ต้นตอแล้วจึงใส่ code นี้ได้อย่างปลอดภัย
     *    ถ้าใส่ก่อนแก้ต้นตอ = breaker จะตัดการสแกนทิ้ง 6 ชม. ทั้งที่ token ดีอยู่
     */
    public const READ_COMMENTS_BREAKER_CODES = [10, 102, 104, 190, 200, 463];

    /** 🚦 กุญแจ breaker ของ hide/delete คอมเมนต์ (scope `pages_manage_engagement` ที่ token ไม่มี) */
    protected const MANAGE_COMMENT_BREAKER_KEY = 'fb_manage_comment_breaker';

    /**
     * 🚦 กุญแจ breaker ของการกดไลค์คอมเมนต์ (แยกตามสาขา)
     *
     * ชื่อเดิมจาก FacebookWebhookController — ย้ายมาไว้ที่ service เพื่อให้ทุกจุดที่กดไลค์
     * (webhook + ProcessCommentEngagement + flow template) ใช้ breaker ตัวเดียวกัน
     */
    protected const LIKE_COMMENT_BREAKER_KEY = 'fb_react_comment_breaker';

    /** พักกดไลค์นานเท่าไรเมื่อ Graph ปฏิเสธเรื่องสิทธิ์ (ชั่วโมง) */
    protected const LIKE_COMMENT_BREAKER_HOURS = 6;

    /**
     * 🚦 error code ที่แปลว่า "ยิงซ้ำก็ล้มแน่นอน" → ตัดวงจร
     *
     * 3 = app ไม่มีความสามารถเรียก endpoint นี้ · 10/200 = สิทธิ์ไม่พอ · 190 = token เสีย
     * ⚠️ ไม่รวม 100 (คอมเมนต์ถูกลบ/หาไม่เจอ) — เป็นเรื่องของคอมเมนต์ตัวเดียว ไม่ใช่ทั้งเพจ
     */
    protected const LIKE_COMMENT_BREAKER_CODES = [3, 10, 190, 200];

    /**
     * 🪦 comment_id ที่ "ตายแล้ว" — ยิง Private Reply ซ้ำไปก็ล้มแน่นอน
     *
     * หลักฐาน prod 2026-08-13 21:13-21:14: comment เดียวโดนยิง 6 call ใน 35 วินาที
     *   Stage 1 (image+QR) → 10903/1893049 "This user can't reply to this activity"
     *   Stage 2 (sendPrivateReply = Send API + /private_replies) → 100/33 "Object does not exist" ×2
     *   Stage 2 fallback RESPONSE → 551 · Stage 3 (image) → 1893049 อีก + RESPONSE อีก
     * ทุก Stage ผลัดกันยิง comment_id เดิมเพราะไม่มีใครจำว่าเพื่อนเพิ่งล้มไป
     * call ที่ล้มแน่นอนซ้ำ ๆ แบบนี้ = สัญญาณสแปมสะสมให้ Meta (แบบเดียวกับเคส #2022 เมื่อ 2026-08-09)
     *
     * สาเหตุที่ comment "ตาย": คอมเมนต์ถูกลบ · ผู้ใช้ปิดรับข้อความจากเพจ · Reels activity ที่ตอบไม่ได้
     * ⇒ ไม่ฟื้นเอง — mark 48 ชม. แล้วทุก path ที่ใช้ comment_id ต้องเช็คก่อนยิง
     */
    protected const DEAD_COMMENT_TTL_HOURS = 48;

    /**
     * 🚷 (2026-11-06) คนที่ Meta ตอบ 10903 "This user can't reply to this activity" — พักไว้ 7 วัน
     *
     * dead comment ข้างบนจำแค่ "คอมเมนต์นั้น" — คนเดิมคอมเมนต์ใหม่ = comment_id ใหม่ = ยิงใหม่ ล้มใหม่
     * หลักฐาน prod 28 ต.ค.–6 พ.ย.: 10903 รวม 1,327 ครั้งจาก 624 คน
     *   622 คนไม่เคยส่งสำเร็จอีกเลย · บางคนโดนซ้ำ 25 ครั้งในสัปดาห์เดียว
     *   จำลองกฎ "ล้มครั้งแรก + ไม่เคยส่งสำเร็จ ⇒ พัก" กับ log จริง: ประหยัด 671 call ที่ล้มแน่นอน
     *   เสีย DM ที่จะส่งถึงจริง 2 จาก 10,309 ครั้ง
     *
     * ⚠️ 10903 ไม่ได้แปลว่า "ทั้งคน" เสมอ — ลูกค้าประจำคนหนึ่งได้ 10903 สองครั้งแต่ส่งสำเร็จ 52 ครั้ง
     *    ⇒ ห้ามพักคนที่เคยรับ PR สำเร็จ (PR_DELIVERED_USER_TTL_DAYS) และห้ามพักคนที่เพิ่งทักเพจเอง
     *    ⇒ พักแค่ Private Reply/DM — ตอบใต้คอมเมนต์ยังทำได้ตามปกติ
     */
    protected const PR_BLOCKED_USER_TTL_DAYS = 7;

    /** คนที่เคยรับ Private Reply สำเร็จ — จำไว้ 30 วัน กันพักคนผิด */
    protected const PR_DELIVERED_USER_TTL_DAYS = 30;

    /** comment_id → เจ้าของคอมเมนต์ (Stage หลัง ๆ อาจยิงห่างจากตอนรับ webhook หลายชั่วโมง) */
    protected const COMMENT_AUTHOR_TTL_HOURS = 48;

    /**
     * 🚦 (2026-11-06) พัก `GET /{psid}` (User Profile API) ทั้งเพจเมื่อล้มติดกัน
     *
     * หลักฐาน prod: "ดึงโปรไฟล์ผู้ใช้สำเร็จ" = 0 ครั้งติดกันอย่างน้อย 25 วัน (ถึง 2026-11-06)
     *   ล้ม 350–2,700 คน/วัน × 2 call (full fields → retry minimal) = สูงสุด ~5,400 call ทิ้ง/วัน
     *   error ส่วนใหญ่ 100 "Unsupported get request" — ชื่อลูกค้าได้จาก conversations API ~94% อยู่แล้ว
     *   (ส.ค. ล้มแค่ 4% = รายคน · ตอนนี้ 100% = ระดับแอป/เพจ)
     *
     * เกณฑ์ 20 ครั้งติดกัน: ตอนที่ API ใช้ได้ปกติ (ล้มรายคน ~4%) โอกาสล้มติดกัน 20 ครั้ง ≈ 0
     * ระหว่างพัก conversations API ถูกเรียกเท่าเดิม (ตอนนี้ก็ถูกเรียกทุกเคสอยู่แล้ว) — ไม่เพิ่มภาระ
     */
    protected const PROFILE_API_BREAKER_THRESHOLD = 20;

    protected const PROFILE_API_BREAKER_HOURS = 24;

    /** ต้องนานกว่า BREAKER_HOURS — ให้รอบ probe หลังพักครบ trip ซ้ำได้ด้วยการล้มครั้งเดียว */
    protected const PROFILE_API_STREAK_TTL_HOURS = 30;

    protected $settings;

    protected $pageAccessToken;

    /**
     * 🏬 (2026-08-10) PSID ล่าสุดที่ย้อนหาสาขาให้แล้ว
     *
     * กันยิง query ซ้ำตอนส่งข้อความหลายก้อนให้คนเดิม (คำทำนายยาวถูกซอยเป็นหลายข้อความ)
     * แต่ยัง resolve ใหม่ทันทีที่เปลี่ยนคน
     */
    protected ?string $lastResolvedRecipient = null;

    /**
     * 🏬 context สาขาปัจจุบันถูก bind โดยตัว service นี้เอง (ไม่ใช่ webhook/queue)
     *
     * ใช้แยกว่า "ใครเป็นเจ้าของ context" — ของคนอื่นห้ามแตะ ของตัวเองเปลี่ยนได้
     */
    protected bool $lazyBoundContext = false;

    /**
     * ความยาวสูงสุดของข้อความ Messenger (Facebook กำหนด 2000 characters)
     */
    protected const MAX_MESSAGE_LENGTH = 2000;

    /**
     * Graph API version
     */
    // public เพื่อให้ผู้เรียก Graph API นอก service นี้ (เช่น FacebookLoginController)
    // อ้างเวอร์ชันกลางจาก FacebookGraphApi โดยคง constant เดิมให้ผู้เรียกใช้งานได้
    public const GRAPH_API_VERSION = FacebookGraphApi::VERSION;

    /**
     * ชุด TLD ที่ถือว่าเป็น "ลิงก์ภายนอก" เมื่อเขียนแบบไม่มี protocol (เช่น abc.online)
     *
     * ⚠️ (2026-08-09) แหล่งความจริงเดียวของ TLD — แก้ที่นี่ที่เดียว
     *   ลิสต์เดิมมีแค่ com|net|io|me|co|xyz|info|biz|org|shop|store|app|tk|ml|ga|cf
     *   ทำให้เว็บพนัน/สแกมที่ใช้ .online .site .top .vip .club .cc .bet ทะลุด่านทั้งหมด
     *
     * @tip เรียงตัวยาวไว้ก่อนตัวสั้นที่เป็น prefix กัน (com ก่อน co) ไม่งั้น alternation
     *      จะ match ตัวสั้นแล้วตัด TLD จริงเพี้ยน
     */
    public const LINK_TLD_PATTERN = 'com|net|org|info|biz|shop|store|online|site|space|website|casino|games|game|club|live|link|asia|cyou|icu|vip|top|win|bet|fun|pro|app|xyz|io|me|co|cc|th|ru|tk|ml|ga|cf|gq';

    /**
     * TLD ที่ยอมให้ "เขียนเปล่าๆ ไม่มี http:// ไม่มี / ต่อท้าย" ถือเป็นลิงก์ได้
     *
     * 🚨 (2026-08-09) เกิดจากผลสแกนจริง 430,709 คอมเมนต์ → false positive 57%
     *   ตัวการคือ **เสียงพูดแปลงเป็นข้อความ** พ่น `.com` ออกมารัวๆ เช่น
     *   "No my hot hips.com alarm.com no I'm not pop numb rap Godน้อมรับครับ"
     *   และ **คนพิมพ์อีเมลตัวเอง** (auisirisomphone36@gmail.com)
     *   ถ้าปล่อยไว้ = บล็อกลูกค้าจริงทิ้งวันละคน
     *
     * กติกาใหม่: `คำ.com` เปล่าๆ ไม่นับเป็นลิงก์ ต้องมี protocol / www. / path ประกอบ
     *   ยกเว้น TLD กลุ่มเสี่ยงด้านล่าง (เว็บพนัน/สแกมใช้ประจำ) ที่เขียนเปล่าๆ ก็นับ
     *   → `huay-th.co` (บ้านหวยไทย) ยังจับได้ · `hips.com` ไม่จับแล้ว
     *
     * ⚠️ ห้ามใส่ com|net|org|info|biz|th|me|app — พวกนี้โผล่ในข้อความมั่วบ่อยเกินไป
     */
    public const LINK_TLD_BARE_RISKY = 'online|site|space|website|casino|games|game|club|live|link|asia|cyou|icu|vip|top|win|bet|fun|shop|store|xyz|co|cc|ru|tk|ml|ga|cf|gq';

    public function __construct(?FortuneTellingSetting $settings = null)
    {
        // 🐛 (2026-05-10) Laravel auto-DI inject empty model instance — ไม่ใช่ null
        //   ทำให้ ?? fallback ไม่ทำงาน → settings ทั้งหมดเป็น null
        //   แก้: เช็ค $settings->exists (true เมื่อ load จาก DB) ก่อน fallback
        $this->settings = ($settings && $settings->exists)
            ? $settings
            : FortuneTellingSetting::getSettings();
        $this->pageAccessToken = $this->settings->facebook_page_token;
    }

    // ============================================================
    // Facebook Graph API: การส่งข้อความ
    // ============================================================

    /**
     * ส่งข้อความผ่าน Messenger API (รองรับข้อความยาว)
     *
     * ถ้าข้อความยาวเกิน 2000 ตัวอักษร จะแบ่งส่งหลาย messages อัตโนมัติ
     *
     * @param  string  $recipientId  Facebook User ID
     * @param  string  $message  ข้อความที่ต้องการส่ง
     * @return bool สำเร็จหรือไม่
     */
    /**
     * 🌐 Default Quick Replies — แสดงในทุก DM ที่ไม่ได้ระบุ quick_replies
     *
     * 2 tier shortcuts (39฿ Deep / 99฿ Celtic) + เช็คสิทธิ์
     * Locale-aware (อ่านจาก FortuneLocaleService::current())
     * ราคาดึงจาก settings (admin override ได้)
     *
     * ⚠️ Title FB Quick Reply max 20 chars — ต้องสั้น
     *
     * @return array<int, array{content_type: string, title: string, payload: string}>
     */
    public function getDefaultQuickReplies(): array
    {
        $isLao = FortuneLocaleService::current() === FortuneLocaleService::LOCALE_LO;
        // 🌙 (2026-05-23) Deep 39฿ ปิดเพราะลูกค้าสับสน — เช็ค toggle ก่อนโชว์ปุ่ม
        $deepEnabled = $this->settings->isDeepReadingEnabled();
        $deepPrice = (int) ($this->settings->deep_reading_price ?? 39);
        $celticEnabled = (bool) ($this->settings->enable_celtic_cross ?? false);
        $celticPrice = 99;
        try {
            $celticPrice = (int) app(CelticCrossService::class)->getPrice();
        } catch (\Throwable $e) {
            // ใช้ default 99
        }

        $items = [];

        // 🌙 (2026-05-23) ปุ่ม Deep — แสดงเฉพาะเมื่อเปิด toggle
        if ($deepEnabled) {
            $items[] = [
                'content_type' => 'text',
                'title' => $isLao ? "🔹 ດວງ {$deepPrice}฿" : "🔹 ดูดวง {$deepPrice}฿",
                'payload' => 'TIER_DEEP_39',
            ];
        }

        if ($celticEnabled) {
            $items[] = [
                'content_type' => 'text',
                'title' => $isLao ? "🔮 ໄພ່ 10 ໃບ {$celticPrice}฿" : "ดู vip ส่วนตัว {$celticPrice}บาท",
                'payload' => 'TIER_CELTIC_99',
            ];
        }

        $items[] = [
            'content_type' => 'text',
            'title' => $isLao ? '📋 ເມນູ' : '📋 เมนู',
            'payload' => 'MENU_OPEN',
        ];

        return $items;
    }

    /**
     * (2026-06-22) ข้อความนี้เป็นกลุ่ม "ทักทาย/ต้อนรับ/เปิดเมนูแพคเกจ" หรือไม่
     *
     * ใช้คัดเฉพาะข้อความที่ "ส่งซ้ำ = สแปม" และไม่ผูกกับ delivery tracking ให้เข้า dedup
     * จงใจไม่ครอบคำทำนาย / QR / เลขบัญชี / ยอดเงิน / redeliver (เนื้อหาเหล่านั้นไม่ซ้ำกัน + เป็น
     * path จ่ายเงิน/ส่งคำทำนายที่ห้ามถูกบล็อก) เพื่อความปลอดภัยสูงสุด
     *
     * @param  string  $message  ข้อความที่กำลังจะส่ง
     */
    protected function isThrottleableGreeting(string $message): bool
    {
        $m = ltrim($message);

        return str_starts_with($m, '🔮 สวัสดี')        // ทักทายเปิดบท / fallback greeting
            || str_contains($m, 'ยินดีต้อนรับ')          // ต้อนรับ + หัวเมนูแพคเกจ (presentTierChoice)
            || str_contains($m, 'เลือกแพคเกจอีกครั้ง')   // re-show เมนูตอนเลือกผิด (tier_choice_invalid)
            || str_contains($m, 'รอเจ้าชะตาเลือกแพคเกจ'); // step hint ตอนรอเลือกแพคเกจ
    }

    /**
     * 🛑 (2026-09-07) ด่านกัน "LINE userId หลุดเข้า Facebook Send API"
     *
     * ## เคสจริงที่ทำให้ต้องมีด่านนี้ — reading 12537 / FTU-260907-C5731 (LINE · Celtic 99฿)
     * โค้ดต้นทางแยกช่องทางผิด (เดาจาก `! empty($reading->facebook_user_id)` ทั้งที่คอลัมน์นั้น
     * เก็บ LINE uid ด้วย) ⇒ ยิง `U388416b0...` เข้า /me/messages
     * → 400 `(#100) Param recipient[id] must be a valid ID string` **retry อีก 1 ครั้ง** แล้วเงียบ
     * ⇒ ข้อความ 2 กล่องของลูกค้าที่จ่ายเงินแล้ว **หายถาวร โดยไม่มีใครรู้**
     *
     * ## ทำไมถึงแค่ "ตัดทิ้ง + ตะโกน" ไม่ route กลับไป LINE ให้เอง
     *   1. คลาสนี้ไม่รู้จัก replyToken ของเทิร์นนั้น ⇒ ส่งได้ทางเดียวคือ **push** ซึ่งมีแค่
     *      300 ครั้ง/เดือน และของที่หลุดมาส่วนใหญ่คือกล่อง "กำลังคิด" ที่ **ห้าม push เด็ดขาด**
     *      (📖 .claude/LINE_MESSAGING_RULES.md กฎข้อ 1) — auto-route = เผาโควต้าเงียบ ๆ แทน
     *   2. ปลายทางที่ถูกต้องคือ `FortuneChannelManager::sendResponse()` / `FortuneRecipient`
     *      ด่านนี้มีไว้ให้ "ยิงผิดช่องทาง" ดังพอที่จะเห็นใน log แล้วไปแก้ที่ต้นทาง
     *      ไม่ใช่กลบปัญหาไว้ใต้ fallback
     *
     * @return bool true = ผู้รับผิดช่องทาง caller ต้องออกทันที (ห้าม retry)
     */
    protected function isMisroutedLineRecipient(?string $recipientId, string $method = ''): bool
    {
        // ✈️ (2026-09-13) ตาข่ายชั้นสุดท้าย: id ลูกค้า Telegram ('tg_…') หลุดเข้ามาเส้น FB = ต้นทางแยกช่องทางผิด
        //    ตัดทิ้งพร้อม log ดัง ๆ (ห้ามยิง Graph API ด้วย id ที่ไม่ใช่ PSID) — แก้ต้นทางให้ใช้ FortuneMessengerFactory
        if (FortuneRecipient::looksLikeTelegramUserId($recipientId)) {
            Log::error('🛑 ผู้รับเป็นลูกค้า Telegram แต่ถูกส่งเข้า Facebook Send API — ตัดทิ้ง', [
                'recipient' => $recipientId,
                'method' => $method,
                'hint' => 'ใช้ FortuneMessengerFactory::sender($platform, $userId) หรือ FortuneChannelManager::sendResponse()',
            ]);

            return true;
        }

        if (! FortuneRecipient::looksLikeLineUserId($recipientId)) {
            return false;
        }

        Log::error('🛑 ผู้รับเป็น LINE userId แต่ถูกส่งเข้า Facebook Send API — ตัดทิ้ง (ไม่ retry)', [
            'recipient' => $recipientId,
            'method' => $method,
            'hint' => 'ต้นทางแยกช่องทางผิด — ใช้ FortuneRecipient::resolve($reading) '
                .'หรือ FortuneChannelManager::sendResponse() แทนการเดาจาก facebook_user_id',
        ]);

        return true;
    }

    /**
     * 🚦 ด่านก่อนส่งของ 10 เมธอดส่ง (ข้อความ/รูป/เสียง/กำลังพิมพ์/ปุ่ม/เทมเพลต/สติกเกอร์/รีแอคชัน)
     *
     * 1. ผู้รับผิดช่องทาง (LINE/Telegram) → ตัดทิ้ง (isMisroutedLineRecipient)
     * 2. 🤫 (2026-10-06, เจ้าของสั่ง) แอดมินเทคโอเวอร์ลูกค้าคนนี้อยู่ → บอทห้ามส่งอะไรเลย
     *    แอดมินตัวจริงส่งผ่าน TakeoverSendGuard::asHumanAdmin() — ห้ามใช้ option from_admin แยก
     *    (from_admin = "ข้อความระบบแบบ push" ที่บอทอัตโนมัติตั้งไว้หลายสิบจุด)
     *
     * @return bool true = ห้ามส่ง caller ต้องคืน false/ออกทันที (ห้าม mark ว่าส่งแล้ว)
     */
    protected function shouldSkipSend(?string $recipientId, string $method = '', ?string $preview = null): bool
    {
        if ($this->isMisroutedLineRecipient($recipientId, $method)) {
            return true;
        }

        return \App\Services\Fortune\TakeoverSendGuard::blocks('facebook', $recipientId, $method, $preview);
    }

    // ============================================================
    // 🌐 (2026-11-03) FB web-only — ด่านกรองเรื่องเงินที่ "ชั้นส่ง" (ตาข่ายชั้นสุดท้าย)
    // ============================================================
    //
    // เจ้าของสั่ง: เพจโดน FB แบนเพราะมีสลิป/การจ่ายเงินในแชท ⇒ ห้ามดูดวง/รับเงินใน Messenger
    // ด่านหลักอยู่ต้นทาง (WebOnlyGate / egress ของ ChannelManager) — ตรงนี้คือชั้นสุดท้าย
    // ที่ "ทุกข้อความ FB" ต้องผ่าน ถ้ายังมีคำเรื่องเงินหลุดมาถึงนี่ได้ = ต้นทางมีรู → บล็อก + Log::critical
    //
    // ทางผ่านที่ตั้งใจ (ของที่ลูกค้าจ่ายเงินแล้วต้องส่งให้จบ — ห้ามหายเด็ดขาด):
    //   1. caller ส่ง ['paid_delivery' => true] (คำทำนายที่จ่ายแล้ว อาจมีคำว่า "โอนเงิน"/"5,000 บาท" ในเนื้อดวง)
    //   2. ลูกค้าอยู่ระดับ A (FortuneBotMode::fbLegacyPaidInFlight) — design 1.4 "ทำงานเหมือนเดิมทั้งหมด"
    //   ⚠️ รูป QR จ่ายเงินผ่านได้ทางเดียวคือข้อ 1 (ระดับ A ไม่ปลดล็อกรูป QR — QR คือสิ่งที่ FB แบนตรง ๆ)
    //
    // ธงปิด / ผู้รับไม่ใช่ FB = ไม่แตะอะไรเลย (LINE ใช้ service อื่น ไม่ผ่านไฟล์นี้อยู่แล้ว)

    /**
     * 🌐 regex คำเรื่องเงินที่ห้ามส่งเข้า Messenger ใต้ FB web-only
     *
     * ⚠️ "บาท" ต้องมีตัวเลขนำหน้า — "บทบาท" ห้ามโดน
     * ⚠️ qr/slip/stripe ใช้ lookaround แทน \b — /u ของ PHP เปิด UCP ทำให้อักษรไทยนับเป็น \w
     *    ("QRนี้" จะไม่มี \b ระหว่าง R กับ น)
     * ⚠️ จงใจไม่ใส่ "จ่ายเงิน" เปล่า ๆ — AI คุยเล่นใช้บ่อย ("ระวังการจ่ายเงินช่วงนี้") บล็อกแล้วลูกค้าเงียบหาย
     *
     * 💎 (2026-11-14 เจ้าของสั่ง "บอกราคาได้ จ่ายที่ไลน์/เว็บ") ปลดคำเรื่องราคาออก
     *    (ตัวเลข+บาท · ฿ · ค่าครู · ค่าบูชา · ค่ายกครู · ค่าดูดวง · ราคา+ตัวเลข) — บอกราคาในแชทได้แล้ว
     *    ที่ยังบล็อก = ทางจ่ายเงินในแชท (โอน สลิป QR พร้อมเพย์ เลขบัญชี บัตร stripe) ซึ่งเป็นต้นเหตุเพจโดนแบน
     */
    public const FB_WEB_ONLY_MONEY_PATTERN = '/(?:โอนเงิน|โอนมา|โอนแล้ว|โอนเข้า|โอนผ่าน|โอนได้ที่|ยอดโอน|สลิป|(?<![a-z])slips?(?![a-z])|(?<![a-z])qr(?![a-z])|คิวอาร์|พร้อมเพย์|prompt\s*pay|เลขบัญชี|เลขที่บัญชี|ชื่อบัญชี|บัญชีธนาคาร|ชำระเงิน|ยอดชำระ|แจ้งชำระ|วิธีจ่าย|ช่องทางจ่าย|ช่องทางชำระ|บัตรเครดิต|(?<![a-z])stripe(?![a-z]))/iu';

    /**
     * 💎 (2026-11-14) คำเรื่องราคา (ที่ปลดออกจาก FB_WEB_ONLY_MONEY_PATTERN) — ใช้ผ่าน containsPriceText
     * ⚠️ "บาท" ต้องมีตัวเลขนำหน้า — "บทบาท" ห้ามโดน
     */
    public const FB_WEB_ONLY_PRICE_PATTERN = '/(?:\d[\d,.]*\s*(?:บาท|฿|baht|thb|ກີບ)|฿\s*\d|ค่าครู|ค่าบูชา|ค่ายกครู|ค่าดูดวง|ราคา\s*\d)/iu';

    /**
     * 🔐 (รีวิว) คำที่เป็น "การขาย/ทางจ่าย" ชัด ๆ — ระดับ A (legacy paid in-flight) ไม่ปลดล็อกคำเหล่านี้
     *
     * ระดับ A มีไว้ส่งคำทำนายที่จ่ายแล้วให้จบ (คำทำนายพูดถึง "รายรับ 20,000 บาท" ได้)
     * แต่ไม่ใช่ใบผ่านให้ upsell มีราคา / ค่าครู / เลขบัญชี / QR หลุดออกไปบน FB
     * (paid_delivery ที่ caller ระบุเองยังผ่านได้ตามเดิม)
     */
    public const FB_WEB_ONLY_SALE_PATTERN = '/(?:ค่าครู|ค่าบูชา|ค่ายกครู|ค่าดูดวง|ราคา\s*\d|(?<![a-z])qr(?![a-z])|คิวอาร์|พร้อมเพย์|prompt\s*pay|เลขบัญชี|เลขที่บัญชี|ชื่อบัญชี|บัญชีธนาคาร|ยอดชำระ|แจ้งชำระ|วิธีจ่าย|ช่องทางจ่าย|ช่องทางชำระ|บัตรเครดิต|(?<![a-z])stripe(?![a-z]))/iu';

    /** 🌐 URL ปุ่ม/รูปที่เป็นเส้นจ่ายเงิน (QR สร้างสด fortune_pp_*, Stripe checkout, หน้า /payment) */
    public const FB_WEB_ONLY_MONEY_URL_PATTERN = '#(?:qrcodes?/|fortune_pp_|promptpay|payment[_-]?qr|qr[_-]?code|checkout\.stripe|/payment(?:[/?]|$)|/slips?/)#i';

    /** 🌐 payload postback ของเมนูถาวร / ice breaker แบบเว็บ (T6 รับไปส่งกล่องพาไปห้องแม่หมอ) */
    public const WEB_ROOM_PAYLOAD = 'WEB_ROOM';

    /** 🌐 CTA ปิดท้ายงานที่จ่ายแล้ว (แทน 'พิมพ์ ดูดวง') — design หัวข้อ 5 */
    public const WEB_ONLY_PAID_CLOSING_CTA = 'ถ้าอยากให้แม่หมอเปิดไพ่เรื่องอื่นอีก แม่หมอรออยู่ในห้องนะคะ 🌙';

    /**
     * 🌐 ความลึกของการส่งแบบ paid_delivery ที่กำลังทำอยู่
     *
     * เมธอดส่งเรียกกันเองข้างใน (sendQuickReplies → sendMessage / sendButtonTemplate,
     * sendImage → sendMessage) โดยไม่ส่ง options ต่อ ⇒ ถ้าไม่จำไว้ระดับ instance
     * ก้อนท้าย ๆ ของคำทำนายที่จ่ายแล้วจะโดนบล็อกกลางทาง (ลูกค้าได้ครึ่งเดียว)
     */
    protected int $paidDeliveryDepth = 0;

    /**
     * 🌐 ข้อความเรื่องเงินไหม (static — ให้ด่านอื่นใช้ regex ชุดเดียวกัน)
     */
    public static function containsMoneyText(?string $text): bool
    {
        $text = (string) $text;

        return $text !== '' && preg_match(self::FB_WEB_ONLY_MONEY_PATTERN, $text) === 1;
    }

    /**
     * 💎 (2026-11-14) ข้อความมีราคาไหม — ใช้กับที่ที่ยังห้ามราคา:
     * คอมเมนต์สาธารณะ · ป้ายปุ่มสั่งซื้อของโฟลเดิม · CTA ขายท้ายคำทำนาย
     * (แชท DM บอกราคาได้แล้ว — ใช้ containsMoneyText ซึ่งดูแค่ทางจ่ายเงิน)
     */
    public static function containsPriceText(?string $text): bool
    {
        $text = (string) $text;

        return $text !== '' && preg_match(self::FB_WEB_ONLY_PRICE_PATTERN, $text) === 1;
    }

    /**
     * 🌐 นโยบาย FB web-only (สร้างใหม่ทุกครั้ง — getSettings() มี memo 5 วิ อยู่แล้ว
     *    ห้าม memo ไว้ใน instance: worker ที่อยู่นานจะค้างค่าธงเก่าตลอดไป)
     */
    protected function webOnlyPolicy(): \App\Services\Fortune\FortuneBotMode
    {
        return new \App\Services\Fortune\FortuneBotMode;
    }

    /**
     * 🌐 ผู้รับคนนี้อยู่ใต้ FB web-only ไหม (fail-closed ตาม FortuneBotMode::fbWebOnlyFor)
     */
    protected function webOnlyActiveFor(?string $recipientId): bool
    {
        try {
            return $this->webOnlyPolicy()->fbWebOnlyFor('facebook', $recipientId);
        } catch (\Throwable $e) {
            Log::critical('🌐 FB web-only: เช็คธงที่ชั้นส่งไม่ได้ — ถือว่าเปิด (fail-closed)', [
                'recipient' => $recipientId,
                'error' => SafeLog::exceptionMessage($e),
            ]);

            return true;
        }
    }

    /**
     * 🌐 ห่อการส่งเป็น paid_delivery (ทุกเมธอดส่งที่ถูกเรียกข้างในได้ทางผ่านไปด้วย)
     *
     * @template T
     *
     * @param  callable(): T  $send
     * @return T
     */
    protected function asPaidDelivery(callable $send)
    {
        $this->paidDeliveryDepth++;

        try {
            return $send();
        } finally {
            $this->paidDeliveryDepth--;
        }
    }

    /**
     * 🌐 ข้ามด่านเงินได้ไหม — คืนเหตุผล หรือ null = ต้องตรวจ
     *
     * @param  bool  $allowLegacy  false = ระดับ A ไม่ปลดล็อก (ใช้กับรูป QR)
     */
    protected function webOnlyMoneyBypassReason(string $recipientId, array $options, bool $allowLegacy = true): ?string
    {
        if (! empty($options['paid_delivery']) || $this->paidDeliveryDepth > 0) {
            return 'paid_delivery';
        }

        if ($allowLegacy) {
            try {
                if ($this->webOnlyPolicy()->fbLegacyPaidInFlight($recipientId)) {
                    return 'legacy_paid_in_flight';
                }
            } catch (\Throwable $e) {
                // fail-closed: เช็คไม่ได้ = ไม่ปลดล็อก
            }
        }

        return null;
    }

    /**
     * 🌐 ด่านข้อความ: เจอคำเรื่องเงินใต้ FB web-only = บล็อกทั้งข้อความ
     *
     * @param  array<int, string|null>  $texts  ข้อความที่ลูกค้าจะเห็น (ตัวข้อความ/หัวการ์ด)
     * @return bool true = ห้ามส่ง caller ต้องคืน false ทันที
     */
    protected function blockedByWebOnlyMoneyGuard(string $method, string $recipientId, array $texts, array $options = []): bool
    {
        // 💎 (2026-11-14) ที่สาธารณะ (คอมเมนต์ใต้โพสต์) ยังห้ามราคา — คนทั้งเพจเห็น · แชท DM บอกราคาได้
        $includePrices = (bool) ($options['include_prices'] ?? false);

        $hit = null;
        foreach ($texts as $text) {
            if (self::containsMoneyText($text) || ($includePrices && self::containsPriceText($text))) {
                $hit = (string) $text;
                break;
            }
        }

        if ($hit === null || ! $this->webOnlyActiveFor($recipientId)) {
            return false;
        }

        $bypass = $this->webOnlyMoneyBypassReason($recipientId, $options);
        // 🔐 (รีวิว) ระดับ A ปลดเฉพาะเนื้อคำทำนาย — ข้อความขาย/ทางจ่ายยังบล็อก
        if ($bypass === 'legacy_paid_in_flight' && preg_match(self::FB_WEB_ONLY_SALE_PATTERN, $hit) === 1) {
            $bypass = null;
        }
        if ($bypass !== null) {
            Log::info('🌐 FB web-only: ข้อความมีคำเรื่องเงินแต่เป็นของที่จ่ายแล้ว — ปล่อยผ่าน', [
                'method' => $method,
                'recipient' => $recipientId,
                'bypass' => $bypass,
            ]);

            return false;
        }

        preg_match(self::FB_WEB_ONLY_MONEY_PATTERN, $hit, $m) || preg_match(self::FB_WEB_ONLY_PRICE_PATTERN, $hit, $m);

        Log::critical('🌐 FB web-only: บล็อกข้อความเรื่องเงินที่ชั้นส่ง (ต้นทางมีรู — ต้องไปปิดที่ต้นทาง)', [
            'method' => $method,
            'recipient' => $recipientId,
            'matched' => $m[0] ?? null,
            'preview' => mb_substr($hit, 0, 120),
        ]);

        return true;
    }

    /**
     * 🌐 ปุ่มนี้เป็นเรื่องเงินไหม (ดูป้ายที่ลูกค้าเห็น + URL ของปุ่ม web_url)
     */
    protected function isMoneyButton(array $button): bool
    {
        $label = (string) ($button['title'] ?? $button['label'] ?? $button['question'] ?? '');
        // 💎 ปุ่มที่มีราคาในป้าย ("🔹 ดูดวง 39฿") = ปุ่มสั่งซื้อในแชทของโฟลเดิม → ยังตัดทิ้ง
        //    ปุ่มของกล่องราคาใหม่ไม่มีตัวเลขราคา (🌙 เข้าห้องดูดวง / 💚 ดูแบบเดิมทางไลน์)
        if (self::containsMoneyText($label) || self::containsPriceText($label)) {
            return true;
        }

        $url = (string) ($button['url'] ?? '');

        return $url !== '' && preg_match(self::FB_WEB_ONLY_MONEY_URL_PATTERN, $url) === 1;
    }

    /**
     * 🌐 ตัดปุ่มเรื่องเงินทิ้ง (เช่น "ดูดวง 39฿" / "ดู vip ส่วนตัว 99บาท") — ข้อความที่เหลือยังส่งได้
     *
     * ตัดแทนการบล็อกทั้งก้อน: ปุ่มราคาหนึ่งปุ่มไม่ควรทำให้ลูกค้าไม่ได้คำตอบเลย
     *
     * @param  array<int, array>  $buttons
     * @return array<int, array>
     */
    protected function stripWebOnlyMoneyButtons(string $method, string $recipientId, array $buttons, array $options = []): array
    {
        $money = array_filter($buttons, fn ($b) => is_array($b) && $this->isMoneyButton($b));
        if (empty($money) || ! $this->webOnlyActiveFor($recipientId)) {
            return $buttons;
        }

        // 🔐 (รีวิว) ปุ่มเรื่องเงิน = การขายเสมอ → ระดับ A ไม่ปลดล็อก (เฉพาะ paid_delivery ที่ caller ระบุ)
        if ($this->webOnlyMoneyBypassReason($recipientId, $options, allowLegacy: false) !== null) {
            return $buttons;
        }

        Log::critical('🌐 FB web-only: ตัดปุ่มเรื่องเงินที่ชั้นส่ง (ต้นทางมีรู)', [
            'method' => $method,
            'recipient' => $recipientId,
            'titles' => array_values(array_map(fn ($b) => $b['title'] ?? $b['label'] ?? null, $money)),
            'payloads' => array_values(array_map(fn ($b) => $b['payload'] ?? $b['url'] ?? null, $money)),
        ]);

        return array_values(array_filter($buttons, fn ($b) => ! (is_array($b) && $this->isMoneyButton($b))));
    }

    /**
     * 🌐 รูปนี้คือ QR/สลิปจ่ายเงินไหม (เทียบ URL ตรงกับ QR ที่ตั้งไว้ + รูปทรง path)
     */
    protected function isPaymentImageUrl(string $imageUrl): bool
    {
        if (preg_match(self::FB_WEB_ONLY_MONEY_URL_PATTERN, $imageUrl) === 1) {
            return true;
        }

        try {
            $known = array_filter([$this->settings?->getPaymentQrUrl()]);
            foreach ($this->settings?->getFortuneBankAccounts() ?? [] as $account) {
                if (! empty($account->qr_image_url)) {
                    $known[] = $account->qr_image_url;
                }
            }

            return in_array($imageUrl, $known, true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 🌐 ด่านของ button/generic template — หัวการ์ดเรื่องเงิน = บล็อก, ปุ่มเรื่องเงิน = ตัดทิ้ง
     *
     * @param  array  $templatePayload  message payload (attachment + quick_replies)
     * @return array|null payload ที่ผ่านด่านแล้ว · null = ห้ามส่ง
     */
    protected function applyWebOnlyGuardToTemplate(string $recipientId, array $templatePayload, array $options): ?array
    {
        $inner = $templatePayload['attachment']['payload'] ?? [];
        // ⚠️ บาง caller ส่ง message แบบข้อความล้วน ({text, quick_replies}) เข้าเมธอดนี้ — ต้องตรวจด้วย
        $texts = [$inner['text'] ?? null, is_string($templatePayload['text'] ?? null) ? $templatePayload['text'] : null];
        foreach (($inner['elements'] ?? []) as $el) {
            $texts[] = $el['title'] ?? null;
            $texts[] = $el['subtitle'] ?? null;
        }

        if ($this->blockedByWebOnlyMoneyGuard('sendButtonTemplate', $recipientId, $texts, $options)) {
            return null;
        }

        if (isset($inner['buttons']) && is_array($inner['buttons'])) {
            $kept = $this->stripWebOnlyMoneyButtons('sendButtonTemplate', $recipientId, $inner['buttons'], $options);
            if (empty($kept) && ! empty($inner['buttons'])) {
                // button template ที่ไม่มีปุ่ม = FB ปฏิเสธ (400) — ไม่ส่งเลยดีกว่ายิงตกน้ำ
                Log::critical('🌐 FB web-only: กล่องปุ่มเหลือ 0 ปุ่มหลังตัดเรื่องเงิน — ไม่ส่ง', [
                    'recipient' => $recipientId,
                ]);

                return null;
            }
            $templatePayload['attachment']['payload']['buttons'] = $kept;
        }

        if (isset($inner['elements']) && is_array($inner['elements'])) {
            foreach ($inner['elements'] as $i => $el) {
                if (isset($el['buttons']) && is_array($el['buttons'])) {
                    $templatePayload['attachment']['payload']['elements'][$i]['buttons']
                        = $this->stripWebOnlyMoneyButtons('sendGenericTemplate', $recipientId, $el['buttons'], $options);
                }
            }
        }

        if (isset($templatePayload['quick_replies']) && is_array($templatePayload['quick_replies'])) {
            $templatePayload['quick_replies'] = $this->stripWebOnlyMoneyButtons(
                'sendButtonTemplate', $recipientId, $templatePayload['quick_replies'], $options
            );
            if (empty($templatePayload['quick_replies'])) {
                unset($templatePayload['quick_replies']);
            }
        }

        return $templatePayload;
    }

    /**
     * 🏬 (2026-08-10) ระบบสาขา — กันส่งข้อความด้วย token ผิดเพจ
     *
     * เส้นทาง webhook/queue จะ bind สาขาไว้ให้แล้ว → เมธอดนี้คืนทันที ไม่เสีย query
     *
     * แต่เส้นทาง **คำสั่ง artisan** (fortune:check-pending, fortune:celtic-kick,
     * ตัว auto-finalize ฯลฯ รวมกันเกิน 20 คำสั่ง) ไม่มี context ติดมา
     * ถ้าไม่ดักตรงนี้ มันจะหยิบ token ของ "สาขาหลัก" ไปส่งให้ลูกค้าของสาขาอื่น
     * → Graph API ตอบ 400 แล้วบอทเงียบใส่คนที่จ่ายเงินมาแล้ว
     *
     * @tip PSID ของ Facebook เป็นของ "เพจ" ไม่ใช่ของคน → PSID หนึ่งตัวแปลว่าเพจเดียวเสมอ
     *      จึงย้อนหาสาขาจากบิลล่าสุดของ PSID นั้นได้อย่างแม่นยำ
     */
    protected function ensurePageContextForRecipient(?string $recipientId): void
    {
        if (empty($recipientId)) {
            return;
        }

        // 🔒 มีคนข้างนอก (webhook/queue) bind สาขาไว้แล้ว → เขาถูกกว่าเรา ห้ามแตะ
        //    เช็ค $lazyBoundContext ด้วย ไม่งั้นจะติดกับดักข้อถัดไป 👇
        //
        // 🏬 (2026-09-13) + isLazilyBound(): context ที่ FB service "ตัวอื่น" เดามาจากผู้รับคนก่อน ไม่ใช่ของเจ้าของงาน
        //    cron/queue worker สร้าง instance ใหม่ต่อผู้รับ — ธงของ instance ($lazyBoundContext) ใหม่เป็น false เสมอ
        //    ถ้าเช็คแค่ธงนั้น ผู้รับคนที่ 2+ ของเพจสาขาจะได้ token ของเพจคนแรก (Graph 400 → คำตอบที่จ่ายแล้วหาย)
        if (FortunePageContext::current() && ! $this->lazyBoundContext && ! FortunePageContext::isLazilyBound()) {
            return;
        }

        // ⚠️ กับดักที่เกือบพลาด: cron ตัวเดียววนส่งลูกค้าหลายคนจากคนละเพจ
        //    ถ้าเช็คแค่ "มี context แล้วหรือยัง" คนแรกจะ bind เพจ A ค้างไว้
        //    แล้วลูกค้าคนที่ 2-50 ของเพจ B จะถูกส่งด้วย token ของเพจ A ทั้งหมด
        //    → ต้องยอมให้ resolve ใหม่ทุกครั้งที่ "ผู้รับเปลี่ยนคน"
        if (($this->lastResolvedRecipient ?? null) === $recipientId) {
            return; // คนเดิม (คำทำนายยาวถูกซอยเป็นหลายข้อความ) — ไม่ต้อง query ซ้ำ
        }
        $this->lastResolvedRecipient = $recipientId;

        try {
            $pageId = FortuneReading::query()
                ->where('platform_user_id', $recipientId)
                ->whereNotNull('fortune_page_id')
                ->orderByDesc('id')
                ->value('fortune_page_id');

            // ลูกค้าใหม่ที่ยังไม่มีบิล → กลับไปใช้ค่ากลาง
            // (ห้ามค้างสาขาของคนก่อนหน้าไว้ ไม่งั้นส่งด้วย token ผิดเพจอยู่ดี)
            FortunePageContext::bindLazilyFromId($pageId ? (int) $pageId : null);
            $this->lazyBoundContext = true;

            // ⚠️ ต้องดึง settings ใหม่ — ตัวเดิมถูกจับไว้ตั้งแต่ตอน construct (ค่ากลาง)
            $this->settings = FortuneTellingSetting::getSettings();
            $this->pageAccessToken = $this->settings->facebook_page_token;
        } catch (\Throwable $e) {
            Log::warning('🏬 หาสาขาจากผู้รับไม่สำเร็จ ใช้ค่ากลางต่อ', [
                'recipient' => $recipientId,
                'error' => SafeLog::exceptionMessage($e),
            ]);
        }
    }

    public function sendMessage(string $recipientId, string $message, array $options = []): bool
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__, $message)) {
            return false;
        }

        // 🌐 (2026-11-03) paid_delivery → ทุกก้อน/ทุกเมธอดที่ถูกเรียกต่อข้างในได้ทางผ่านไปด้วย
        if (! empty($options['paid_delivery']) && $this->paidDeliveryDepth === 0) {
            return $this->asPaidDelivery(fn () => $this->sendMessage($recipientId, $message, $options));
        }

        // 🌐 (2026-11-03) FB web-only — คำเรื่องเงินหลุดมาถึงชั้นส่ง = บล็อก (ปุ่มราคา = ตัดทิ้ง)
        if ($this->blockedByWebOnlyMoneyGuard(__FUNCTION__, $recipientId, [$message], $options)) {
            return false;
        }
        if (! empty($options['quick_replies']) && is_array($options['quick_replies'])) {
            $options['quick_replies'] = $this->stripWebOnlyMoneyButtons(__FUNCTION__, $recipientId, $options['quick_replies'], $options);
        }

        $this->ensurePageContextForRecipient($recipientId);

        // ตรวจสอบ Page Access Token ก่อนส่ง
        if (empty($this->pageAccessToken)) {
            Log::error('❌ ส่งข้อความไม่ได้: ไม่มี Page Access Token', [
                'recipient' => $recipientId,
            ]);

            return false;
        }

        // 🔇 (2026-06-22) กันสแปม "ทักทาย/ต้อนรับ/เมนูแพคเกจ" ส่งซ้ำ — เคส FTU-260622-R6853 (จุไร พิกุลแย้ม):
        //   บอทส่ง "🔮 สวัสดี คุณ... ✨" ซ้ำ 4 ครั้งใน 6 วิ (inbound รัวๆ / FB echo-retry / re-greet หลาย path)
        //   กันที่ choke point เดียวของข้อความ FB ทุก path — แต่ "จำกัดเฉพาะข้อความทักทาย/เมนู" (isThrottleableGreeting)
        //   ⚠️ จงใจไม่แตะ path คำทำนาย/จ่ายเงิน/QR/redeliver — paid-active ห้ามถูกบล็อกเด็ดขาด + retry 0.8s
        //      ของ Celtic Q&A ส่ง "คำทำนาย" (ไม่ใช่ทักทาย) จึงไม่โดน dedup (จับผีรีวิว 2026-06-22 ชี้จุดนี้)
        //   ข้อความทักทายเดียวกันเป๊ะ (sha1) ภายใน 15 วิ ตัวที่ 2+ ถูกระงับ / Cache::add atomic แบบ lock อื่นในระบบ
        //   opt-out: ส่ง $options['allow_duplicate'] = true หากจำเป็นต้องส่งซ้ำจริงๆ
        if (empty($options['allow_duplicate']) && $this->isThrottleableGreeting($message)) {
            $dedupKey = 'fortune:fb_greeting_dedup:'.$recipientId.':'.sha1($message);
            if (! Cache::add($dedupKey, true, 15)) {
                Log::info('🔇 FB: ระงับทักทาย/เมนูซ้ำ (เนื้อหาเดียวกันภายใน 15 วิ)', [
                    'recipient' => $recipientId,
                    'message_preview' => mb_substr($message, 0, 50),
                ]);

                return true; // ถือว่าสำเร็จ — ผู้ใช้เพิ่งได้รับข้อความทักทายนี้เมื่อครู่ (ไม่ผูก delivery tracking)
            }
        }

        // 🔒 (2026-08-12) ทางส่งปุ่มอีกเส้น — sendMessage(..., ['quick_replies' => [...]])
        //   ใช้อยู่ 3 จุด (ปุ่มเลือกภาษา / Celtic delayed / อื่น ๆ) ถ้าไม่ดักตรงนี้ด้วย
        //   ปุ่มพวกนั้นจะยังเป็น quick reply ที่ Meta AI แทรกได้อยู่ = แปลง "ไม่หมด" ตามที่สั่ง
        //   → โยนเข้า sendQuickReplies ซึ่งเป็นเจ้าของตรรกะแปลงเป็น postback ที่เดียว
        //   (ไม่วนซ้ำ: sendQuickReplies เรียก sendMessage กลับมาโดย **ไม่มี** คีย์ quick_replies)
        if (! empty($options['quick_replies']) && is_array($options['quick_replies'])) {
            $formatted = array_map(
                fn ($reply) => $this->normalizeButtonShape($reply),
                $options['quick_replies']
            );

            if ($this->shouldSendAsPostbackButtons($formatted, $options)) {
                return $this->sendQuickReplies($recipientId, $message, $options['quick_replies'], $options);
            }
        }

        $chunks = $this->splitLongMessage($message);
        $maxRetries = 2;

        // กำหนด messaging_type
        // - RESPONSE: ส่งภายใน 24 ชม. หลังผู้ใช้ส่งมา (default)
        // - MESSAGE_TAG: ส่งนอก 24 ชม. ต้องมี tag
        $messagingType = $options['messaging_type'] ?? 'RESPONSE';
        $messageTag = $options['message_tag'] ?? null;

        // เก็บ fallback tag ไว้ใช้กรณี RESPONSE ล้มเหลว (เกิน 24 ชม.)
        // ⛔ (2026-08-13) แท็กทุกตัวถูก Meta ยกเลิก — ดู self::MESSAGE_TAG_USABLE
        $fallbackTag = $messageTag ?? self::MESSAGE_TAG_NAME;

        // ถ้า force_tag → ใช้ MESSAGE_TAG ทันที (admin ส่งมือจริงๆ)
        // ⛔ ข้ามถ้าแท็กใช้ไม่ได้ — ไม่งั้นยิงทิ้งตั้งแต่ครั้งแรกโดยไม่ได้ลอง RESPONSE ด้วยซ้ำ
        if (! empty($options['force_tag']) && self::MESSAGE_TAG_USABLE) {
            $messagingType = 'MESSAGE_TAG';
            $messageTag = $messageTag ?? self::MESSAGE_TAG_NAME;
        }

        // ถ้า from_admin (ระบบส่งอัตโนมัติ) → ลอง RESPONSE ก่อน
        // เพราะส่วนใหญ่ลูกค้าเพิ่งคุยกับบอทใน 24 ชม.
        // ถ้าล้มเหลว จะ fallback เป็น MESSAGE_TAG + POST_PURCHASE_UPDATE
        if (! empty($options['from_admin']) && empty($options['force_tag'])) {
            $messagingType = 'RESPONSE';
        }

        foreach ($chunks as $chunkIndex => $chunk) {
            $sent = false;

            // ลองส่งแต่ละ chunk สูงสุด 2 ครั้ง
            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                try {
                    $messagePayload = ['text' => $chunk];

                    // ✅ เพิ่ม Quick Reply buttons ใน chunk สุดท้าย (เฉพาะที่ caller ตั้งใจ pass มา)
                    //
                    // 🚫 (2026-05-21) เลิก auto-inject Default QR "ดูดวง 39฿ / ไพ่ 10 ใบ 99฿ / เมนู"
                    //   ใต้ทุก DM — เปลี่ยนเป็น chatbot mode (เฟรนลี่ ไม่ฮาร์ดเซล)
                    //   ลูกค้าบอก: ปุ่มราคาติดท้ายทุกข้อความ → vending machine ไม่ใช่แม่หมอ
                    //   หลังทำนายจบ ลูกค้าควรพิมพ์ "ดูดวง" เองตามที่ closing message บอก
                    //   `no_default_qr` flag กับ getDefaultQuickReplies() ยังคงไว้กันโค้ดเก่าแตก
                    $isLastChunk = ($chunkIndex === count($chunks) - 1);
                    if ($isLastChunk && ! empty($options['quick_replies'])) {
                        $messagePayload['quick_replies'] = array_map(function ($reply) {
                            return [
                                'content_type' => 'text',
                                'title' => mb_substr($reply['label'] ?? $reply['title'] ?? '', 0, 20),
                                'payload' => $reply['text'] ?? $reply['payload'] ?? $reply['label'] ?? '',
                            ];
                        }, array_slice($options['quick_replies'], 0, 13));
                    }

                    $payload = [
                        'recipient' => ['id' => $recipientId],
                        'message' => $messagePayload,
                        'messaging_type' => $messagingType,
                        'access_token' => $this->pageAccessToken,
                    ];

                    // เพิ่ม tag ถ้ามี
                    if ($messagingType === 'MESSAGE_TAG' && $messageTag) {
                        $payload['tag'] = $messageTag;
                    }

                    $response = Http::timeout(30)
                        ->post($this->graphUrl('/me/messages'), $payload);

                    // เช็ค HTTP status อย่างละเอียด
                    if ($response->successful()) {
                        $sent = true;
                        break;
                    }

                    // Facebook API error - log รายละเอียด
                    $errorBody = $response->json();
                    $errorMsg = $errorBody['error']['message'] ?? $response->body();
                    $errorCode = $errorBody['error']['code'] ?? $response->status();
                    $errorSubcode = $errorBody['error']['error_subcode'] ?? 0;

                    Log::error("❌ Facebook API Error (ครั้งที่ {$attempt})", [
                        'recipient' => $recipientId,
                        'http_status' => $response->status(),
                        'error_code' => $errorCode,
                        'error_subcode' => $errorSubcode,
                        'error_message' => $errorMsg,
                        'messaging_type' => $messagingType,
                        'tag' => $messageTag,
                        'token_prefix' => substr($this->pageAccessToken, 0, 10).'...',
                        'chunk' => $chunkIndex + 1,
                    ]);

                    // ถ้าใช้ RESPONSE แล้ว error (outside 24hr) → ลองใหม่ด้วย MESSAGE_TAG
                    // ⛔ (2026-08-13) ปิดทาง retry เมื่อแท็กใช้ไม่ได้ — retry = call ตกน้ำเปล่า
                    //    ลูกค้าไม่ได้ข้อความอยู่ดี แต่เสียสัญญาณสแปมให้ Meta ฟรี ๆ
                    if (self::MESSAGE_TAG_USABLE
                        && $messagingType === 'RESPONSE'
                        && in_array($errorSubcode, [2018278, 2018065])) {
                        Log::info('🔄 เกิน 24 ชม. ลองใหม่ด้วย MESSAGE_TAG', [
                            'recipient' => $recipientId,
                            'fallback_tag' => $fallbackTag,
                        ]);
                        $messagingType = 'MESSAGE_TAG';
                        $messageTag = $fallbackTag;

                        continue; // retry ด้วย tag ใหม่
                    }

                    // ถ้าใช้ MESSAGE_TAG แล้วยัง error (tag ตาย/ไม่ได้รับอนุมัติ) → log แจ้งเตือน
                    if ($messagingType === 'MESSAGE_TAG' && in_array($errorSubcode, self::DEAD_TAG_SUBCODES)) {
                        Log::warning("⚠️ Facebook MESSAGE_TAG '{$messageTag}' ใช้ไม่ได้ (subcode {$errorSubcode})", [
                            'recipient' => $recipientId,
                            'tag' => $messageTag,
                            'hint' => '1893061 = Meta ยกเลิกแท็กนี้ · 2018276 = ต้องผ่าน App Review',
                        ]);

                        return false;
                    }

                    // 🔦 (2026-08-13) subcode แปลกหน้าตอนใช้ MESSAGE_TAG → ต้องดังไว้ก่อน
                    //    บทเรียน: ของเดิมดักแค่ whitelist [2018276] พอ Meta เปลี่ยนเป็น 1893061
                    //    ก็เงียบสนิท 2 เดือน — "ไม่รู้จัก" ต้องไม่แปลว่า "ไม่ต้องบอก"
                    if ($messagingType === 'MESSAGE_TAG' && $errorSubcode) {
                        Log::warning('🔦 MESSAGE_TAG ล้มด้วย subcode ที่ยังไม่รู้จัก — ตรวจสอบด่วน', [
                            'recipient' => $recipientId,
                            'tag' => $messageTag,
                            'subcode' => $errorSubcode,
                            'error' => mb_substr((string) $errorMsg, 0, 200),
                        ]);
                    }

                    // ถ้าเป็น token error (190) หรือ permission error (10) ไม่ต้อง retry
                    if (in_array($errorCode, [190, 10, 200])) {
                        Log::error('❌ Facebook Token/Permission Error - หยุด retry', [
                            'error_code' => $errorCode,
                            'message' => $errorMsg,
                        ]);

                        return false;
                    }

                    // ✅ ผู้ใช้ block/ปิด DM/ลบบัญชี (#551 subcode 1545041) หรือ user not found (2018108)
                    //    → retry ไม่มีประโยชน์ เสีย worker time (~2s/user) — short-circuit ทันที
                    if (in_array($errorSubcode, [1545041, 2018108])) {
                        Log::info('ℹ️ ผู้ใช้ไม่พร้อมรับข้อความ — ข้าม retry', [
                            'recipient' => $recipientId,
                            'subcode' => $errorSubcode,
                            'message' => $errorMsg,
                        ]);

                        return false;
                    }

                    if ($attempt < $maxRetries) {
                        usleep(1000000); // รอ 1 วินาทีก่อน retry
                    }

                } catch (Exception $e) {
                    Log::error("❌ ส่งข้อความไม่สำเร็จ (ครั้งที่ {$attempt}): ".SafeLog::exceptionMessage($e), [
                        'recipient' => $recipientId,
                        'chunk' => $chunkIndex + 1,
                    ]);

                    if ($attempt < $maxRetries) {
                        usleep(1000000); // รอ 1 วินาที
                    }
                }
            }

            if (! $sent) {
                Log::error('❌ ส่งข้อความล้มเหลวหลังลอง '.$maxRetries.' ครั้ง', [
                    'recipient' => $recipientId,
                    'chunk_text_preview' => mb_substr($chunk, 0, 100),
                ]);

                return false;
            }
        }

        Log::info('✅ ส่งข้อความสำเร็จ', [
            'recipient' => $recipientId,
            'chunks' => count($chunks),
        ]);

        return true;
    }

    /**
     * ส่งรูปภาพผ่าน Messenger API
     *
     * 🆕 (2026-05-07) รองรับ Private Replies endpoint สำหรับ comment engagement
     *   ถ้า $options['comment_id'] ระบุไว้ → ลอง /me/messages + recipient.comment_id ก่อน
     *   bypass 24hr window + แก้ error 551 "บุคคลนี้ไม่พร้อมใช้งาน"
     *
     * @param  string  $recipientId  Facebook User ID
     * @param  string  $imageUrl  URL ของรูปภาพ (ต้องเป็น HTTPS public URL)
     * @param  string|null  $previewUrl  ข้อความกำกับรูป (ส่งแยก message ถ้ามี)
     * @param  array  $options  options เพิ่มเติม:
     *                          - comment_id: string|null  ใช้ Private Replies endpoint (bypass 24hr/551)
     *                          - skip_unreachable_cache: bool  ข้าม per-user 551 cache (สำหรับ test command)
     * @return bool สำเร็จหรือไม่
     */
    public function sendImage(string $recipientId, string $imageUrl, ?string $previewUrl = null, array $options = []): bool
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__)) {
            return false;
        }

        // 🌐 (2026-11-03) paid_delivery → ข้อความกำกับรูป (sendMessage ข้างใน) ได้ทางผ่านด้วย
        if (! empty($options['paid_delivery']) && $this->paidDeliveryDepth === 0) {
            return $this->asPaidDelivery(fn () => $this->sendImage($recipientId, $imageUrl, $previewUrl, $options));
        }

        // 🌐 (2026-11-03) FB web-only — รูป QR/สลิปจ่ายเงิน = สิ่งที่ FB แบนตรง ๆ
        //    ⚠️ ระดับ A ไม่ปลดล็อกรูป QR (ของที่จ่ายแล้วไม่มีเหตุต้องส่ง QR) — ผ่านได้เฉพาะ paid_delivery
        if ($this->webOnlyActiveFor($recipientId)
            && $this->webOnlyMoneyBypassReason($recipientId, $options, allowLegacy: false) === null
            && $this->isPaymentImageUrl($imageUrl)) {
            Log::critical('🌐 FB web-only: บล็อกรูป QR/จ่ายเงินที่ชั้นส่ง (ต้นทางมีรู)', [
                'method' => __FUNCTION__,
                'recipient' => $recipientId,
                'image_url' => $imageUrl,
            ]);

            return false;
        }
        if ($this->blockedByWebOnlyMoneyGuard(__FUNCTION__, $recipientId, [$previewUrl], $options)) {
            return false;
        }

        $this->ensurePageContextForRecipient($recipientId);

        $commentId = $options['comment_id'] ?? null;
        $skipUnreachableCache = $options['skip_unreachable_cache'] ?? false;

        // 🔒 (2026-05-07) Per-user 551-cache — skip user ที่รู้แล้วว่ารับ DM ไม่ได้วันนี้
        //   ลด log spam + ลด API calls ที่ fail แน่ๆ
        //   ยกเว้นกรณีมี comment_id → Private Replies bypass 24hr window ได้
        $unreachableKey = "fb_user_unreachable:{$recipientId}:".now()->format('Y-m-d');
        if (! $skipUnreachableCache && empty($commentId) && Cache::has($unreachableKey)) {
            Log::info('sendImage: skip — user marked unreachable today (no comment_id)', [
                'recipient' => $recipientId,
            ]);

            return false;
        }

        // 🎯 (2026-05-07) ถ้ามี comment_id → ลอง Private Replies endpoint ก่อน
        //   รองรับ 7 วันหลังคอมเม้นต์ + bypass error 551 สำหรับ user ที่ไม่เคยทักเพจ
        if (! empty($commentId)) {
            $sentViaPR = $this->sendPrivateReplyImage($commentId, $imageUrl);
            if ($sentViaPR) {
                if (! empty($previewUrl)) {
                    $this->sendMessage($recipientId, $previewUrl);
                }

                return true;
            }
            // ถ้า Private Replies fail → fallback ไป /me/messages ปกติ (อาจ work ถ้า user อยู่ใน 24hr window)
            //
            // 🪦 (2026-08-13) แต่ถ้ารู้อยู่แล้วว่า user นอกกรอบ 24 ชม. (unreachable วันนี้)
            //    ทาง comment_id ก็เพิ่งตาย → RESPONSE ล้มแน่นอน = call ตกน้ำอีก 1 — จบเลยดีกว่า
            //    (ของเดิมเช็ค unreachable เฉพาะตอน "ไม่มี comment_id" — เคส comment ตายเลยหลุดช่องนี้)
            if (! $skipUnreachableCache && Cache::has($unreachableKey)) {
                Log::info('sendImage: skip fallback — comment ใช้ไม่ได้ + user unreachable วันนี้', [
                    'recipient' => $recipientId,
                    'comment_id' => $commentId,
                ]);

                return false;
            }

            Log::info('sendImage: Private Replies fail → fallback /me/messages', [
                'recipient' => $recipientId,
                'comment_id' => $commentId,
            ]);
        }

        // 🩹 (2026-05-07) Auto-fallback ถ้า RESPONSE fail (error 551 / 24hr window expired)
        //   เคสจริง: banner welcome push หลังลูกค้าเก่าทักอีกครั้ง — บางครั้ง 24hr window ปิดแล้ว
        //   FB error_subcode 1545041 → RESPONSE rejected → ต้อง MESSAGE_TAG=POST_PURCHASE_UPDATE
        // ⛔ (2026-08-13) แท็กถูกยกเลิกหมดแล้ว → เหลือ RESPONSE อย่างเดียว (ดู MESSAGE_TAG_USABLE)
        $messagingTypes = self::MESSAGE_TAG_USABLE ? ['RESPONSE', 'MESSAGE_TAG'] : ['RESPONSE'];
        $lastSubcode = 0;
        $lastErrMsg = '';

        foreach ($messagingTypes as $msgType) {
            $payload = [
                'recipient' => ['id' => $recipientId],
                'message' => [
                    'attachment' => [
                        'type' => 'image',
                        'payload' => [
                            'url' => $imageUrl,
                            'is_reusable' => true,
                        ],
                    ],
                ],
                'messaging_type' => $msgType,
                'access_token' => $this->pageAccessToken,
            ];

            if ($msgType === 'MESSAGE_TAG') {
                $payload['tag'] = 'POST_PURCHASE_UPDATE';
            }

            try {
                $response = Http::timeout(30)->post($this->graphUrl('/me/messages'), $payload);

                if ($response->successful()) {
                    if (! empty($previewUrl)) {
                        $this->sendMessage($recipientId, $previewUrl);
                    }

                    Log::info('ส่งรูปภาพสำเร็จ', [
                        'recipient' => $recipientId,
                        'image_url' => $imageUrl,
                        'messaging_type' => $msgType,
                    ]);

                    return true;
                }

                $errBody = $response->json();
                $errSubcode = $errBody['error']['error_subcode'] ?? 0;
                $errMsg = $errBody['error']['message'] ?? $response->body();
                $lastSubcode = $errSubcode;
                $lastErrMsg = $errMsg;

                Log::warning('ส่งรูปภาพ '.$msgType.' fail', [
                    'recipient' => $recipientId,
                    'http_status' => $response->status(),
                    'error_subcode' => $errSubcode,
                    'error_message' => $errMsg,
                ]);

                // ถ้า RESPONSE fail ด้วย 24hr-window error → ลอง MESSAGE_TAG ต่อ
                // 1545041 = "บุคคลนี้ไม่พร้อมใช้งาน" (24hr expired)
                // 2018278/2018065 = window expired
                if ($msgType === 'RESPONSE' && in_array($errSubcode, [1545041, 2018278, 2018065])) {
                    continue; // fallback to MESSAGE_TAG
                }

                // Token/permission errors → หยุด ไม่ retry
                $errCode = $errBody['error']['code'] ?? 0;
                if (in_array($errCode, [190, 10, 200])) {
                    Log::error('ส่งรูปภาพ: token/permission error — หยุด retry', [
                        'recipient' => $recipientId,
                        'error_code' => $errCode,
                    ]);

                    return false;
                }

                // ถ้า MESSAGE_TAG ก็ fail แล้ว → return false
                if ($msgType === 'MESSAGE_TAG') {
                    Log::error('ส่งรูปภาพล้มเหลว ทั้ง RESPONSE และ MESSAGE_TAG', [
                        'recipient' => $recipientId,
                        'image_url' => $imageUrl,
                        'last_error' => $errMsg,
                    ]);
                    break; // ไป cache mark unreachable ข้างล่าง
                }
            } catch (Exception $e) {
                Log::error('ส่งรูปภาพ '.$msgType.' exception: '.SafeLog::exceptionMessage($e), [
                    'recipient' => $recipientId,
                ]);
                if ($msgType === 'MESSAGE_TAG') {
                    break;
                }
            }
        }

        // 🔒 (2026-05-07) Mark user unreachable วันนี้ ถ้าเป็น 24hr-window error
        //   1545041 / 2018278 / 2018065 = user ไม่อยู่ใน 24hr window — ส่งภาพไม่ได้แน่ๆ จนกว่าจะทักก่อน
        //   cache กัน log spam + กัน API calls สิ้นเปลือง
        if (in_array($lastSubcode, [1545041, 2018278, 2018065])) {
            $secondsUntilMidnight = max(60, now()->endOfDay()->diffInSeconds(now(), absolute: true));
            Cache::put($unreachableKey, true, $secondsUntilMidnight);
            Log::info('sendImage: mark user unreachable today', [
                'recipient' => $recipientId,
                'subcode' => $lastSubcode,
                'ttl_seconds' => $secondsUntilMidnight,
            ]);
        }

        return false;
    }

    /**
     * ส่งภาพผ่าน Private Replies endpoint
     *
     * 🆕 (2026-05-07) แก้ปัญหา banner ส่งไม่ได้ผ่าน comment engagement
     *   เดิม: sendImage ใช้ /me/messages + recipient.id → fail 551 ถ้า user ไม่เคยทักเพจ
     *   ใหม่: ใช้ /me/messages + recipient.comment_id → bypass 24hr + รองรับ 7 วันหลังคอมเม้นต์
     *
     * @param  string  $commentId  Comment ID ที่จะตอบ
     * @param  string  $imageUrl  URL ของรูปภาพ
     */
    /**
     * 🪦 เช็คว่า comment_id นี้ถูก mark ว่าตายแล้วหรือยัง (ดูเหตุผลที่ DEAD_COMMENT_TTL_HOURS)
     */
    public function isDeadComment(string $commentId): bool
    {
        if (Cache::has('fb_dead_comment:'.$commentId)) {
            return true;
        }

        // 🚷 เจ้าของคอมเมนต์ถูกพัก (เคยโดน 10903 และไม่เคยรับ PR สำเร็จ) → ถือว่าคอมเมนต์นี้ตายด้วย
        //    ทุก path ที่ยิง PR เช็คเมธอดนี้อยู่แล้ว ⇒ ไม่ต้องไล่แก้ทีละ caller
        $author = $this->commentAuthor($commentId);
        if ($author !== null && $this->isPrivateReplyBlockedUser($author)) {
            Log::info('🚷 Private Reply skip — เจ้าของคอมเมนต์เคยโดน 10903 (พักไว้ไม่ยิงซ้ำ)', [
                'comment_id' => $commentId,
                'user_id' => $author,
            ]);

            return true;
        }

        return false;
    }

    /**
     * 📇 จำว่าคอมเมนต์นี้ของใคร — Private Reply ยิงด้วย comment_id อย่างเดียว ไม่รู้ตัวคน
     */
    public function rememberCommentAuthor(string $commentId, string $userId): void
    {
        if ($commentId === '' || $userId === '') {
            return;
        }

        Cache::put('fb_comment_author:'.$commentId, $userId, now()->addHours(self::COMMENT_AUTHOR_TTL_HOURS));
    }

    protected function commentAuthor(string $commentId): ?string
    {
        $author = Cache::get('fb_comment_author:'.$commentId);

        return is_string($author) && $author !== '' ? $author : null;
    }

    /**
     * 🚷 คนนี้ถูกพัก Private Reply อยู่ไหม (ดูเหตุผลที่ PR_BLOCKED_USER_TTL_DAYS)
     *
     * ทางรอด: ลูกค้าทักเพจเองภายใน 24 ชม. = เปิดรับข้อความจากเพจแล้ว → ปล่อยให้ลองใหม่
     */
    public function isPrivateReplyBlockedUser(string $userId): bool
    {
        if (! Cache::has('fb_pr_blocked_user:'.$userId)) {
            return false;
        }

        if (Cache::has('fb_last_inbound:'.$userId)) {
            Cache::forget('fb_pr_blocked_user:'.$userId);

            return false;
        }

        return true;
    }

    /**
     * ✅ PR ถึงลูกค้าแล้ว — จำว่าคนนี้รับได้ และยกเลิกการพัก (ถ้ามี)
     */
    protected function markPrivateReplyDelivered(string $commentId): void
    {
        $author = $this->commentAuthor($commentId);
        if ($author === null) {
            return;
        }

        Cache::put('fb_pr_ok_user:'.$author, 1, now()->addDays(self::PR_DELIVERED_USER_TTL_DAYS));
        Cache::forget('fb_pr_blocked_user:'.$author);
    }

    /**
     * 🪟 คนนี้ยังอยู่ในกรอบ 24 ชม. ไหม (= ยิง messaging_type=RESPONSE ถึงจริง)
     *
     * ใช้ตัดสิน "จะยิงหรือไม่ยิง" ก่อนเสีย call — ไม่ใช่ยิงแล้วค่อยรู้ว่าล้ม
     * ข้อมูลจริง 2026-08-09: คนที่อยู่ในกรอบมีแค่ 197 จาก 9,693 (2%)
     *
     * OR 2 แหล่งเพราะจุดบอดคนละที่ (บทเรียนจาก fix reaction DM 2026-08-09):
     *  - `fb_last_inbound:` cache — ปั๊มบนสุดของ processMessage ก่อน early return ทุกจุด
     *    แม่นที่สุด แต่หายตอน `cache:clear`
     *  - `fortune_contact_signals.last_seen_at` — ถาวรใน DB แต่ `record()` อยู่ท้าย
     *    processMessage โดยมี `return;` คั่นก่อนหน้าหลายจุด → inbound บางส่วนไม่เคยอัปเดต
     *
     * ⚠️ เช็คไม่ได้ = **fail-open** (ถือว่าส่งได้) — เงียบใส่ลูกค้าเสียหายกว่าเสีย call
     */
    public function hasOpenMessagingWindow(string $psid): bool
    {
        if (Cache::has('fb_last_inbound:'.$psid)) {
            return true;
        }

        try {
            return \App\Models\FortuneContactSignal::where('platform', 'facebook')
                ->where('platform_user_id', $psid)
                ->where('last_seen_at', '>=', now()->subHours(24))
                ->exists();
        } catch (Exception $e) {
            Log::debug('hasOpenMessagingWindow: เช็คไม่ได้ ปล่อยผ่าน: '.SafeLog::exceptionMessage($e));

            return true;
        }
    }

    /**
     * 🪦 error นี้แปลว่า comment ตายถาวรไหม
     *
     * - 100/33  = "Unsupported post request. Object does not exist" (คอมเมนต์ถูกลบ/มองไม่เห็น)
     * - 10903   = "This user can't reply to this activity" (ผู้ใช้ปิดรับ/ตอบ activity นี้ไม่ได้)
     */
    protected function isDeadCommentError($code, $subcode): bool
    {
        return ((int) $code === 100 && (int) $subcode === 33) || (int) $code === 10903;
    }

    /**
     * 🪦 จำว่า comment นี้ตายแล้ว — ทุก Stage ที่ตามมาจะข้ามทันที ไม่ยิงซ้ำ
     */
    protected function markDeadComment(string $commentId, $code, $subcode, string $source): void
    {
        Cache::put('fb_dead_comment:'.$commentId, 1, now()->addHours(self::DEAD_COMMENT_TTL_HOURS));
        Log::info('🪦 mark dead comment — Stage ถัดไปจะไม่ยิง comment_id นี้ซ้ำ', [
            'comment_id' => $commentId,
            'error_code' => $code,
            'error_subcode' => $subcode,
            'source' => $source,
        ]);

        // 🚷 10903 = ข้อจำกัดฝั่งผู้ใช้ — พักทั้งคน ไม่ใช่แค่คอมเมนต์นี้
        //    ยกเว้นคนที่เคยรับ PR สำเร็จ (10903 ของเขาเป็นรายคอมเมนต์ ไม่ใช่รายคน)
        if ((int) $code === 10903) {
            $author = $this->commentAuthor($commentId);
            if ($author !== null && ! Cache::has('fb_pr_ok_user:'.$author)) {
                Cache::put('fb_pr_blocked_user:'.$author, 1, now()->addDays(self::PR_BLOCKED_USER_TTL_DAYS));
                Log::info('🚷 พัก Private Reply ของคนนี้ '.self::PR_BLOCKED_USER_TTL_DAYS.' วัน (10903 + ไม่เคยรับสำเร็จ)', [
                    'user_id' => $author,
                    'comment_id' => $commentId,
                    'error_subcode' => $subcode,
                ]);
            }
        }
    }

    public function sendPrivateReplyImage(string $commentId, string $imageUrl): bool
    {
        // 🪦 comment ตายแล้ว → ไม่ยิงซ้ำ (Stage ก่อนหน้าเพิ่งล้มไป)
        if ($this->isDeadComment($commentId)) {
            return false;
        }

        try {
            $payload = [
                'recipient' => ['comment_id' => $commentId],
                'message' => [
                    'attachment' => [
                        'type' => 'image',
                        'payload' => [
                            'url' => $imageUrl,
                            'is_reusable' => true,
                        ],
                    ],
                ],
                'access_token' => $this->pageAccessToken,
            ];

            $response = Http::timeout(30)
                ->post($this->graphUrl('/me/messages'), $payload);

            if ($response->successful()) {
                $this->markPrivateReplyDelivered($commentId);
                Log::info('✅ ส่งภาพผ่าน Private Reply สำเร็จ', [
                    'comment_id' => $commentId,
                    'image_url' => $imageUrl,
                ]);

                return true;
            }

            $err = $response->json();
            Log::warning('Private Reply image ล้ม', [
                'comment_id' => $commentId,
                'http_status' => $response->status(),
                'error_code' => $err['error']['code'] ?? null,
                'error_subcode' => $err['error']['error_subcode'] ?? null,
                'error_message' => $err['error']['message'] ?? $response->body(),
            ]);

            // 🪦 comment ตายถาวร → จำไว้ กัน Stage อื่นยิงซ้ำ
            if ($this->isDeadCommentError($err['error']['code'] ?? 0, $err['error']['error_subcode'] ?? 0)) {
                $this->markDeadComment($commentId, $err['error']['code'] ?? 0, $err['error']['error_subcode'] ?? 0, 'sendPrivateReplyImage');
            }

            return false;
        } catch (Exception $e) {
            Log::warning('Private Reply image exception: '.SafeLog::exceptionMessage($e), [
                'comment_id' => $commentId,
            ]);

            return false;
        }
    }

    /**
     * 🎯 (2026-05-25 v2) Option G — ส่งภาพ + Quick Replies ใน Private Reply call เดียว
     *
     * แก้ race condition #10900 "Activity already replied" — FB Reels comment_id ใช้ครั้งเดียว
     * ปกติเราส่ง image (1 call) + text+QR (1 call) → 2 calls = ติด race
     * วิธีนี้: 1 call เดียว image attachment + quick_replies → atomic, no race possible
     *
     * @param  string  $imageUrl  banner image URL (https)
     * @param  array  $quickReplies  pre-formatted FB structure: [{content_type, title, payload}]
     * @return bool true ถ้าส่งสำเร็จ
     */
    public function sendPrivateReplyImageWithQuickReplies(string $commentId, string $imageUrl, array $quickReplies): bool
    {
        // 🌐 (2026-11-03) FB web-only — รูป QR จ่ายเงิน = ไม่ส่ง · ปุ่มราคา = ตัดทิ้ง
        if ($this->webOnlyActiveFor($commentId) && $this->paidDeliveryDepth === 0 && $this->isPaymentImageUrl($imageUrl)) {
            Log::critical('🌐 FB web-only: บล็อกรูป QR/จ่ายเงินใน Private Reply (ต้นทางมีรู)', [
                'comment_id' => $commentId,
                'image_url' => $imageUrl,
            ]);

            return false;
        }
        $quickReplies = $this->stripWebOnlyMoneyButtons(__FUNCTION__, $commentId, $quickReplies);

        // 🪦 comment ตายแล้ว → ไม่ยิงซ้ำ
        if ($this->isDeadComment($commentId)) {
            return false;
        }

        try {
            // FB จำกัด 13 quick replies + title 20 chars
            $formatted = array_map(function ($qr) {
                // รองรับทั้ง pre-formatted และ raw {title, payload}
                if (isset($qr['content_type'])) {
                    return [
                        'content_type' => $qr['content_type'],
                        'title' => mb_substr((string) ($qr['title'] ?? ''), 0, 20),
                        'payload' => (string) ($qr['payload'] ?? $qr['title'] ?? ''),
                    ];
                }

                return [
                    'content_type' => 'text',
                    'title' => mb_substr((string) ($qr['title'] ?? ''), 0, 20),
                    'payload' => (string) ($qr['payload'] ?? $qr['title'] ?? ''),
                ];
            }, array_slice($quickReplies, 0, 13));

            $payload = [
                'recipient' => ['comment_id' => $commentId],
                'message' => [
                    'attachment' => [
                        'type' => 'image',
                        'payload' => [
                            'url' => $imageUrl,
                            'is_reusable' => true,
                        ],
                    ],
                    'quick_replies' => $formatted,
                ],
                'access_token' => $this->pageAccessToken,
            ];

            $response = Http::timeout(30)
                ->post($this->graphUrl('/me/messages'), $payload);

            if ($response->successful()) {
                $this->markPrivateReplyDelivered($commentId);
                Log::info('✅ Private Reply image+QR สำเร็จ (Option G atomic)', [
                    'comment_id' => $commentId,
                    'qr_count' => count($formatted),
                ]);

                return true;
            }

            $err = $response->json();
            Log::info('Private Reply image+QR (Option G) ล้ม', [
                'comment_id' => $commentId,
                'http_status' => $response->status(),
                'error_code' => $err['error']['code'] ?? null,
                'error_subcode' => $err['error']['error_subcode'] ?? null,
                'error_message' => $err['error']['message'] ?? $response->body(),
            ]);

            // 🪦 comment ตายถาวร → จำไว้ — Stage 2/3 ที่จะตามมาใน job เดียวกันจะข้ามเลย
            if ($this->isDeadCommentError($err['error']['code'] ?? 0, $err['error']['error_subcode'] ?? 0)) {
                $this->markDeadComment($commentId, $err['error']['code'] ?? 0, $err['error']['error_subcode'] ?? 0, 'sendPrivateReplyImageWithQuickReplies');
            }

            return false;
        } catch (Exception $e) {
            Log::warning('Private Reply image+QR exception: '.SafeLog::exceptionMessage($e), [
                'comment_id' => $commentId,
            ]);

            return false;
        }
    }

    /**
     * 🃏 (2026-08-26) ส่ง "การ์ด" (generic template) ตอบคอมเมนต์ผ่าน Private Reply
     *
     * ทำไมต้องมีเมธอดนี้แยก:
     *   `sendButtonTemplate()` ฮาร์ดโค้ด `recipient: ['id' => $recipientId]`
     *   ⇒ ยิงได้เฉพาะคนที่อยู่ในกรอบ 24 ชม. ซึ่งบน prod คือ **2%** ของคนที่คอมเมนต์
     *   (วัดจริง 2026-08-09: 197 จาก 9,693 คน)
     *   เมธอดนี้ยิงด้วย `recipient: ['comment_id' => ...]` แทน = ข้ามกรอบ 24 ชม. ได้
     *   (ใช้ได้ 7 วันหลังคอมเมนต์ · **ครั้งเดียวต่อ 1 คอมเมนต์**)
     *
     * พิสูจน์แล้วว่าเส้นนี้รับ attachment ได้จริง — `sendPrivateReplyImageWithQuickReplies()`
     * ยิง `attachment.type=image` ทางเดียวกันนี้อยู่บน prod ทุกวัน · template เป็นโครงเดียวกัน
     *
     * ⚠️ `$templatePayload` ต้องห่อ `['attachment' => [...]]` มาแล้ว (builder ห่อให้)
     * ⚠️ ไม่มี fallback ไป `/private_replies` เพราะ endpoint นั้นรับแต่ข้อความล้วน
     *    ⇒ ล้มเมื่อไหร่ คืน false ให้ caller ตกกลับไปเส้นข้อความเดิมทันที (slot ยังไม่ถูกใช้)
     *
     * @param  string  $commentId  Comment ID ที่จะตอบ
     * @param  array  $templatePayload  payload จาก FortuneEntryCardBuilder (ห่อ attachment แล้ว)
     * @param  array  $quickReplies  ปุ่มลัดระดับ message (แนบคู่กับการ์ดได้ ต่างจาก text)
     */
    public function sendPrivateReplyTemplate(string $commentId, array $templatePayload, array $quickReplies = []): bool
    {
        // 🌐 (2026-11-03) FB web-only — การ์ด/ปุ่มเรื่องเงินใน Private Reply (เช่นการ์ด VIP 'มีค่าครู')
        $templatePayload = $this->applyWebOnlyGuardToTemplate($commentId, $templatePayload, []) ?? [];
        if (empty($templatePayload)) {
            return false;
        }
        $quickReplies = $this->stripWebOnlyMoneyButtons(__FUNCTION__, $commentId, $quickReplies);

        // 🪦 comment ตายแล้ว → ไม่ยิงซ้ำ
        if ($this->isDeadComment($commentId)) {
            return false;
        }

        // 🔒 ไม่ห่อ attachment มา = ยิงไปก็โดนปฏิเสธ — จับตรงนี้ให้เห็นชัด ดีกว่าไปงงที่ error ของ FB
        if (! isset($templatePayload['attachment'])) {
            Log::warning('Private Reply template: payload ไม่ได้ห่อ attachment — ไม่ยิง', [
                'comment_id' => $commentId,
                'keys' => array_keys($templatePayload),
            ]);

            return false;
        }

        try {
            $message = $templatePayload;

            if (! empty($quickReplies)) {
                $message['quick_replies'] = array_map(function ($qr) {
                    return [
                        'content_type' => $qr['content_type'] ?? 'text',
                        'title' => mb_substr((string) ($qr['title'] ?? ''), 0, 20),
                        'payload' => (string) ($qr['payload'] ?? $qr['title'] ?? ''),
                    ];
                }, array_slice($quickReplies, 0, 13));
            }

            $response = Http::timeout(30)->post($this->graphUrl('/me/messages'), [
                'recipient' => ['comment_id' => $commentId],
                'message' => $message,
                'access_token' => $this->pageAccessToken,
            ]);

            if ($response->successful()) {
                $this->markPrivateReplyDelivered($commentId);
                Log::info('✅ Private Reply การ์ดสำเร็จ (generic template)', [
                    'comment_id' => $commentId,
                    'card_count' => count($templatePayload['attachment']['payload']['elements'] ?? []),
                ]);

                return true;
            }

            $err = $response->json()['error'] ?? [];

            Log::info('Private Reply การ์ดล้ม → caller ตกกลับเส้นข้อความ', [
                'comment_id' => $commentId,
                'http_status' => $response->status(),
                'error_code' => $err['code'] ?? null,
                'error_subcode' => $err['error_subcode'] ?? null,
                'error_message' => $err['message'] ?? $response->body(),
            ]);

            // 🪦 comment ตายถาวร → จำไว้ เส้นข้อความที่จะตามมาจะได้ไม่เสีย call เปล่า
            if ($this->isDeadCommentError($err['code'] ?? 0, $err['error_subcode'] ?? 0)) {
                $this->markDeadComment($commentId, $err['code'] ?? 0, $err['error_subcode'] ?? 0, 'sendPrivateReplyTemplate');
            }

            return false;
        } catch (Exception $e) {
            Log::warning('Private Reply template exception: '.SafeLog::exceptionMessage($e), [
                'comment_id' => $commentId,
            ]);

            return false;
        }
    }

    /**
     * 🎙️ (2026-05-08) ส่ง audio attachment ไป Facebook Messenger
     *
     * FB Audio Attachment API:
     *   - attachment.type = 'audio'
     *   - payload.url ต้องเป็น HTTPS + .mp3/.m4a (max 25MB)
     *   - is_reusable = true → cache attachment_id ใช้ซ้ำได้
     *   - รองรับทั้ง RESPONSE (24hr window) และ MESSAGE_TAG (POST_PURCHASE_UPDATE)
     *
     * Reference: https://developers.facebook.com/docs/messenger-platform/send-messages#audio
     *
     * @param  string  $recipientId  Facebook PSID
     * @param  string  $audioUrl  HTTPS URL ของ mp3 file
     * @param  array  $options  ['comment_id' => ?, 'message_tag' => 'POST_PURCHASE_UPDATE'|null]
     */
    public function sendAudio(string $recipientId, string $audioUrl, array $options = []): bool
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__)) {
            return false;
        }

        $this->ensurePageContextForRecipient($recipientId);

        $commentId = $options['comment_id'] ?? null;
        $messageTag = $options['message_tag'] ?? null;

        // ลองผ่าน Private Replies (comment_id) ก่อนถ้ามี
        if (! empty($commentId)) {
            try {
                $prPayload = [
                    'recipient' => ['comment_id' => $commentId],
                    'message' => [
                        'attachment' => [
                            'type' => 'audio',
                            'payload' => [
                                'url' => $audioUrl,
                                'is_reusable' => true,
                            ],
                        ],
                    ],
                    'access_token' => $this->pageAccessToken,
                ];

                $prResponse = Http::timeout(30)->post($this->graphUrl('/me/messages'), $prPayload);
                if ($prResponse->successful()) {
                    $this->markPrivateReplyDelivered($commentId);
                    Log::info('✅ ส่ง audio ผ่าน Private Reply สำเร็จ', [
                        'comment_id' => $commentId,
                    ]);

                    return true;
                }
                Log::info('sendAudio: Private Reply fail → fallback /me/messages', [
                    'comment_id' => $commentId,
                ]);
            } catch (Exception $e) {
                Log::warning('sendAudio: Private Reply exception', ['error' => SafeLog::exceptionMessage($e)]);
            }
        }

        // 🛡️ (2026-06-20) RESPONSE-first เสมอ — FB เลิกแท็ก POST_PURCHASE_UPDATE แล้ว (subcode 1893061)
        //   เดิม: มี message_tag → ['MESSAGE_TAG'] อย่างเดียว → ส่ง audio ด้วย tag ที่ตายแล้ว → 400 reject
        //   → ลูกค้า FB กด/พิมพ์ "อ่านให้ฟัง" ไม่เคยได้ไฟล์เสียง (LINE ได้เพราะไม่ใช้ tag)
        //   ลูกค้าขอเสียงหลังทำนาย = อยู่ใน 24 ชม.เสมอ → RESPONSE ผ่าน. tag เหลือเป็น fallback นอก 24 ชม.
        // ⛔ (2026-08-13) ยืนยันแล้วว่าแท็กตายทุกตัว → ตัด fallback ทิ้ง (ดู MESSAGE_TAG_USABLE)
        //    หมายเหตุ: บรรทัดบนนี้รู้เรื่อง 1893061 มาตั้งแต่ 2026-06-20 แต่แก้แค่ audio ตัวเดียว
        //    เมธอดอื่นอีก 4 ตัวใช้แท็กที่ตายแล้วต่อมาอีก 2 เดือน — รอบนี้อุดพร้อมกันทั้งหมด
        $messagingTypes = self::MESSAGE_TAG_USABLE ? ['RESPONSE', 'MESSAGE_TAG'] : ['RESPONSE'];

        foreach ($messagingTypes as $msgType) {
            $payload = [
                'recipient' => ['id' => $recipientId],
                'message' => [
                    'attachment' => [
                        'type' => 'audio',
                        'payload' => [
                            'url' => $audioUrl,
                            'is_reusable' => true,
                        ],
                    ],
                ],
                'messaging_type' => $msgType,
                'access_token' => $this->pageAccessToken,
            ];

            if ($msgType === 'MESSAGE_TAG') {
                $payload['tag'] = $messageTag ?: 'POST_PURCHASE_UPDATE';
            }

            try {
                $response = Http::timeout(30)->post($this->graphUrl('/me/messages'), $payload);

                if ($response->successful()) {
                    Log::info('✅ ส่ง audio สำเร็จ', [
                        'recipient' => $recipientId,
                        'audio_url' => $audioUrl,
                        'messaging_type' => $msgType,
                    ]);

                    return true;
                }

                $errBody = $response->json();
                $errSubcode = $errBody['error']['error_subcode'] ?? 0;
                $errMsg = $errBody['error']['message'] ?? $response->body();

                Log::warning('sendAudio '.$msgType.' fail', [
                    'recipient' => $recipientId,
                    'http_status' => $response->status(),
                    'error_subcode' => $errSubcode,
                    'error_message' => $errMsg,
                ]);

                // RESPONSE fail ด้วย 24hr expired → ไป MESSAGE_TAG
                if ($msgType === 'RESPONSE' && in_array($errSubcode, [1545041, 2018278, 2018065])) {
                    continue;
                }

                // permission error → หยุด
                $errCode = $errBody['error']['code'] ?? 0;
                if (in_array($errCode, [190, 10, 200])) {
                    return false;
                }
            } catch (Exception $e) {
                Log::warning('sendAudio exception: '.SafeLog::exceptionMessage($e), [
                    'recipient' => $recipientId,
                    'messaging_type' => $msgType,
                ]);
            }
        }

        return false;
    }

    /**
     * ส่ง typing indicator (แสดงจุดสามจุดว่ากำลังพิมพ์)
     *
     * @param  string  $recipientId  Facebook User ID
     * @param  bool  $on  เปิด/ปิด typing indicator
     */
    public function sendTypingIndicator(string $recipientId, bool $on = true): void
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__)) {
            return;
        }

        $this->ensurePageContextForRecipient($recipientId);

        try {
            Http::timeout(10)
                ->post($this->graphUrl('/me/messages'), [
                    'recipient' => ['id' => $recipientId],
                    'sender_action' => $on ? 'typing_on' : 'typing_off',
                    'access_token' => $this->pageAccessToken,
                ]);
        } catch (Exception $e) {
            // ไม่ต้อง throw error ถ้า typing indicator ส่งไม่ได้
            Log::debug('ส่ง typing indicator ไม่สำเร็จ: '.SafeLog::exceptionMessage($e));
        }
    }

    /**
     * 👉 (2026-09-27) ส่งสติกเกอร์ของ Messenger — `message.sticker_id`
     *
     * ส่งได้เฉพาะสติกเกอร์ฟรีของ Meta (ชุดที่ Sticker Catalog API `/sticker_packs` คืนมา)
     * + 👍 369239263222822 · ต้องอยู่ในกรอบ 24 ชม. เหมือนข้อความปกติ
     * ⚠️ ของประดับล้วน — ส่งไม่สำเร็จคืน false เงียบ ๆ ห้ามโยน exception เข้า flow ลูกค้า
     *
     * @param  string  $recipientId  Facebook PSID
     * @param  int|string  $stickerId  id จาก Sticker Catalog API
     */
    public function sendSticker(string $recipientId, int|string $stickerId): bool
    {
        return $this->postGesture($recipientId, [
            'messaging_type' => 'RESPONSE',
            'message' => ['sticker_id' => (int) $stickerId],
        ], 'sticker');
    }

    /**
     * ❤️ (2026-09-27) กดรีแอคชันบน "ข้อความของลูกค้า" — `sender_action: react`
     *
     * Meta เปิดให้เพจกดรีแอคชันผ่าน Send API ตั้งแต่ 2025-12-02 (changelog Messenger Platform)
     * ไม่สร้างกล่องข้อความใหม่ในแชท = ไม่แทรก flow ใด ๆ
     *
     * @param  string  $recipientId  Facebook PSID เจ้าของข้อความ
     * @param  string  $messageId  mid ของข้อความลูกค้า (จาก webhook)
     * @param  string  $emoji  อีโมจิที่จะกด เช่น ❤️
     */
    public function reactToMessage(string $recipientId, string $messageId, string $emoji = '❤️'): bool
    {
        if ($messageId === '') {
            return false;
        }

        return $this->postGesture($recipientId, [
            'sender_action' => 'react',
            'payload' => [
                'message_id' => $messageId,
                'reaction' => $emoji,
            ],
        ], 'react');
    }

    /**
     * ตัวยิงร่วมของสติกเกอร์ / รีแอคชัน — กันผู้รับผิดแพลตฟอร์ม + ผู้รับที่รู้แล้วว่าส่งไม่ถึงวันนี้
     *
     * @param  array<string, mixed>  $body  เนื้อคำขอ (ไม่รวม recipient / access_token)
     */
    protected function postGesture(string $recipientId, array $body, string $kind): bool
    {
        // ⚠️ ทุกบรรทัดต้องอยู่ใน try — ผู้เรียก (ตัวเรนเดอร์ FB) มี catch ที่ "ส่งข้อความซ้ำเป็น fallback"
        //    ถ้า Cache/Redis โยน exception หลุดออกไป = ลูกค้าได้เมนูสองรอบเพราะของประดับชิ้นเดียว
        try {
            if ($this->shouldSkipSend($recipientId, __FUNCTION__)) {
                return false;
            }

            // รู้แล้วว่าวันนี้ส่งไม่ถึง (551 / นอกกรอบ 24 ชม.) → ไม่ยิง call ตกน้ำ
            if (Cache::has("fb_user_unreachable:{$recipientId}:".now()->format('Y-m-d'))) {
                return false;
            }

            $this->ensurePageContextForRecipient($recipientId);

            // token อยู่ใน body ไม่ใช่ query — ข้อความ exception ของ Http จึงไม่มี token ติดออกไป
            // timeout สั้น: รีแอคชันยิงระหว่างรับ webhook — ของประดับห้ามถ่วงคำตอบจริง
            $response = Http::timeout(5)->post($this->graphUrl('/me/messages'), [
                'recipient' => ['id' => $recipientId],
            ] + $body + [
                'access_token' => $this->pageAccessToken,
            ]);

            if ($response->successful()) {
                return true;
            }

            Log::warning("FB gesture ({$kind}) ส่งไม่สำเร็จ", [
                'recipient' => $recipientId,
                'status' => $response->status(),
                'code' => $response->json('error.code'),
                'subcode' => $response->json('error.error_subcode'),
                'error' => mb_substr((string) $response->json('error.message'), 0, 200),
            ]);
        } catch (\Throwable $e) {
            Log::warning("FB gesture ({$kind}) exception", [
                'recipient' => $recipientId,
                'exception' => get_class($e),
            ]);
        }

        return false;
    }

    /**
     * 🔒 (2026-08-12) ปุ่มที่ "ห้ามเป็น Quick Reply" — ต้องส่งเป็น postback button เท่านั้น
     *
     * Quick Reply ของ FB อยู่ติดช่องพิมพ์ → บางเครื่อง/บางเวอร์ชันการกดปุ่มวิ่งผ่านช่องพิมพ์
     * ทำให้ FB ยัด mention **"@Meta AI"** ติดมา แล้ว `quick_reply.payload` **หายทั้งก้อน**
     * (เหลือแค่ `message.text` = ป้ายปุ่ม) → บอทไม่รู้ว่านี่คือการกดปุ่ม → ตกไปหา AI chat
     *
     * วัดจริง 2026-08-12 (laravel.log วันเดียว): ปุ่ม `🎁 รับดวงฟรีประจำวัน`
     * payload มาถึงปกติ 7 ครั้ง / **หลุดเป็นข้อความ 7 ครั้ง** = หลุดครึ่งหนึ่ง
     *
     * postback button อยู่ "ในกล่องข้อความ" ไม่ผ่านช่องพิมพ์เลย → Meta AI แทรกไม่ได้
     *
     * ⚠️ ข้อจำกัด FB ที่กำหนดรูปแบบการส่ง:
     *   - button template รับได้ **สูงสุด 3 ปุ่ม/กล่อง** → ชุดที่เกิน (เช่น 7 วันเกิด)
     *     **แตกเป็นหลายกล่องส่งไปให้ครบทีเดียว** ไม่ใช่ตกกลับไปเป็น quick reply
     *   - text ของ template ยาวได้ 640 ตัวอักษร (ยาวกว่านั้นต้องแยกกล่อง)
     * ⚠️ ปุ่ม postback **ค้างอยู่ในประวัติแชท** กดย้อนหลังได้ (ต่างจาก quick reply ที่หายไป
     *    ทันทีที่กด) — ไม่ใช่ของใหม่ในระบบนี้: การ์ด Rich Template (เมนูต้อนรับ / การ์ดชวนดูดวง)
     *    ใช้ปุ่ม postback มาตั้งแต่ต้นอยู่แล้ว ด่านของแต่ละ flow จึงรับมือปุ่มเก่าอยู่แล้ว
     * ✅ routing ไม่ต้องแก้: `processPostback()` มี `default => handleQuickReply()` อยู่แล้ว
     *
     * 🔁 (2026-08-12 รอบ 2, เจ้าของสั่ง "เปลี่ยนให้หมดในฝั่ง fb")
     *    เลิกใช้บัญชีรายชื่อปุ่ม → **แปลงทุกชุดที่แปลงได้** เหลือไว้เป็น quick reply เฉพาะชุดที่
     *    FB ไม่ยอมให้ทำ (เกิน 3 ปุ่ม / ต้องไปพร้อมรูปในข้อความเดียว)
     *    ถ้าวันหน้าเจอปุ่มที่ "ห้ามค้างในประวัติ" ให้ตัดออกที่ shouldSendAsPostbackButtons() จุดเดียว
     */

    /** FB จำกัดความยาว text ของ button template */
    protected const BUTTON_TEMPLATE_TEXT_LIMIT = 640;

    /** FB จำกัดจำนวนปุ่มใน button template — ชุดที่มากกว่านี้แปลงไม่ได้ ต้องคงเป็น quick reply */
    protected const MAX_TEMPLATE_BUTTONS = 3;

    /**
     * ส่งข้อความพร้อม Quick Reply buttons
     *
     * รองรับ options:
     * - messaging_type: 'RESPONSE' (default) หรือ 'MESSAGE_TAG'
     * - force_quick_replies: true = ห้ามแปลงเป็น postback button (กันวนซ้ำตอน fallback)
     * - message_tag: tag สำหรับ MESSAGE_TAG เช่น 'POST_PURCHASE_UPDATE'
     * - from_comment_engagement: true เมื่อเรียกจาก comment engagement
     *   → จะ fallback เป็น MESSAGE_TAG อัตโนมัติถ้า RESPONSE ล้มเหลว
     * - comment_id: ถ้ามี + from_comment_engagement=true จะลองส่งผ่าน Private Replies
     *   endpoint (/{comment-id}/private_replies) ก่อน เพื่อ bypass 24hr window และ
     *   error 551 "บุคคลนี้ไม่พร้อมใช้งาน" (user ไม่เคยทักเพจมาก่อน)
     *
     * @param  string  $recipientId  Facebook User ID
     * @param  string  $message  ข้อความหลัก
     * @param  array  $quickReplies  ปุ่ม quick reply [['title' => 'ข้อความ', 'payload' => 'DATA']]
     * @param  array  $options  ตัวเลือกเพิ่มเติม
     */
    public function sendQuickReplies(string $recipientId, string $message, array $quickReplies, array $options = []): bool
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__, $message)) {
            return false;
        }

        // 🌐 (2026-11-03) paid_delivery → ก้อนย่อย/กล่องปุ่ม/fallback ข้างในได้ทางผ่านด้วย
        if (! empty($options['paid_delivery']) && $this->paidDeliveryDepth === 0) {
            return $this->asPaidDelivery(fn () => $this->sendQuickReplies($recipientId, $message, $quickReplies, $options));
        }

        // 🌐 (2026-11-03) FB web-only — ข้อความเรื่องเงิน = บล็อก · ปุ่มราคา = ตัดทิ้ง (ที่เหลือส่งได้)
        if ($this->blockedByWebOnlyMoneyGuard(__FUNCTION__, $recipientId, [$message], $options)) {
            return false;
        }
        $quickReplies = $this->stripWebOnlyMoneyButtons(__FUNCTION__, $recipientId, $quickReplies, $options);

        $this->ensurePageContextForRecipient($recipientId);

        try {
            $formattedReplies = array_map(
                fn ($reply) => $this->normalizeButtonShape($reply),
                array_slice($quickReplies, 0, 13) // Facebook จำกัด 13 quick replies
            );

            // 🚨 (2026-05-14) Bug fix — message + quick_replies > 2000 chars → FB reject 400
            //   user report: "AI เหมือนจะตอบแต่เงียบ"
            //   เคสจริง reading 2537: message_length=2874 + quick_replies → HTTP 400 → ข้อความไม่ถึงลูกค้า
            //   Fix: ถ้ายาว → split + ส่ง body ผ่าน sendMessage (มี chunking) + last chunk แนบ quick_replies
            //   Threshold: 1800 chars (เผื่อ JSON overhead + quick_replies metadata ~150 chars)
            if (mb_strlen($message) > 1800) {
                $allChunks = $this->splitLongMessage($message);
                $lastChunk = array_pop($allChunks);

                // ส่ง chunks 1..N-1 เป็น plain message (sendMessage มี chunking + retry เอง)
                foreach ($allChunks as $chunk) {
                    $this->sendMessage($recipientId, $chunk, [
                        'messaging_type' => $options['messaging_type'] ?? 'RESPONSE',
                        'message_tag' => $options['message_tag'] ?? null,
                        'no_default_qr' => true,
                        'from_admin' => $options['from_admin'] ?? false,
                    ]);
                    usleep(300000); // 0.3s gap between chunks
                }

                // แทนที่ message ด้วย last chunk + ส่งต่อด้านล่าง (จะมี quick_replies แนบ)
                $message = $lastChunk;
            }

            $messagingType = $options['messaging_type'] ?? 'RESPONSE';
            $messageTag = $options['message_tag'] ?? null;
            $fromCommentEngagement = $options['from_comment_engagement'] ?? false;
            $commentId = $options['comment_id'] ?? null;
            $fromAdmin = $options['from_admin'] ?? false;

            // 🔧 (2026-05-03) ถ้า from_admin + ระบุ message_tag → ใช้ MESSAGE_TAG ตั้งแต่แรก
            //   เคสหลัก: SMS payment confirmation push หลัง 24hr (ลูกค้าจ่ายแล้วเงียบ)
            //
            // 🚨 (2026-08-13) จุดนี้อันตรายที่สุดในไฟล์ — เส้นทางของ **ลูกค้าที่จ่ายเงินแล้ว**
            //   ผู้เรียกที่ส่ง message_tag มา ~20 จุด ล้วนเป็น push หลังชำระเงิน:
            //   FortuneCelticRedeliver · ProcessDeepFortuneReadingJob · FortuneProSessionNudge ·
            //   VerifySlipFallbackJob · FortuneRecoverPaidNoBirthdate · FortuneCheckPendingReadings
            //
            //   ของเดิมตั้ง MESSAGE_TAG **ตั้งแต่ครั้งแรก** = ไม่เคยลอง RESPONSE เลย
            //   พอแท็กถูก Meta ยกเลิก (1893061) → ล้มทันที และ retry ข้างล่างก็ไม่ทำงาน
            //   เพราะเงื่อนไข retry เช็ค `$messagingType === 'RESPONSE'` ซึ่งไม่มีวันจริงในเคสนี้
            //   ⇒ ลูกค้าจ่ายเงินแล้วไม่ได้คำทำนาย โดยไม่มี fallback ใด ๆ
            //
            //   RESPONSE-first จึงดีกว่าเสมอ: คนที่เพิ่งจ่าย/เพิ่งคุย = อยู่ในกรอบ 24 ชม. → ผ่าน
            //   (แนวเดียวกับที่แก้ sendAudio ไปแล้วเมื่อ 2026-06-20 แต่ตอนนั้นแก้แค่จุดเดียว)
            if ($fromAdmin && ! empty($messageTag) && self::MESSAGE_TAG_USABLE) {
                $messagingType = 'MESSAGE_TAG';
            }

            // ถ้าเป็น comment engagement + มี comment_id → ลอง Private Replies ก่อน
            // Private Replies รองรับ 7 วันหลังคอมเม้นต์ และไม่ต้องอยู่ใน conversation window
            // แก้ปัญหา error 551 "บุคคลนี้ไม่พร้อมใช้งาน"
            if ($fromCommentEngagement && $commentId) {
                $privateReplySuccess = $this->sendPrivateReply($commentId, $message, $formattedReplies);
                if ($privateReplySuccess) {
                    return true;
                }

                // 🪦 (2026-08-13) PR ล้ม + รู้อยู่แล้วว่า user นอกกรอบ 24 ชม. → RESPONSE ล้มแน่ (551)
                //    ตัดจบตรงนี้ ไม่ยิง call ตกน้ำเพิ่ม
                //    ⚠️ gate เฉพาะสาย comment engagement — push ลูกค้าจ่ายเงินไม่ผ่าน flag นี้
                //      จึงไม่โดนตัดเด็ดขาด (กฎ: paid customer ต้องได้ลองส่งเสมอ)
                $ceUnreachableKey = "fb_user_unreachable:{$recipientId}:".now()->format('Y-m-d');
                if (Cache::has($ceUnreachableKey)) {
                    Log::info('Quick Replies: skip fallback — PR ล้ม + user unreachable วันนี้', [
                        'recipient' => $recipientId,
                        'comment_id' => $commentId,
                    ]);

                    return false;
                }

                // 🚫 (2026-08-13 รอบ 4) วัดจาก prod แล้วยังเหลือรูนี้:
                //    คอมเมนต์เน่า (dead) + คนคอมเมนต์ **ไม่เคยทักเพจเลย** → ยังยิง /me/messages ต่อ
                //    แล้วเด้ง 551 ทุกครั้ง เพราะ cache unreachable ยังไม่ถูกตั้ง (ตั้งหลังล้มครั้งแรก)
                //    = ทุกคนใหม่เสีย 1 call ตกน้ำเสมอ ก่อนระบบจะ "เรียนรู้"
                //    ⇒ ถามจากข้อมูลที่มีอยู่แล้วแทนการยิงถาม Meta (แนวเดียวกับ fix reaction DM 2026-08-09
                //      ที่ตัด 2,327 call/วันด้วยวิธีนี้)
                if (! $this->hasOpenMessagingWindow($recipientId)) {
                    Log::info('Quick Replies: skip fallback — PR ล้ม + คนนี้ไม่เคยทักเพจ (นอกกรอบ 24 ชม.)', [
                        'recipient' => $recipientId,
                        'comment_id' => $commentId,
                    ]);

                    return false;
                }
                // ถ้า Private Replies ล้มเหลว → fallback ไปยัง /me/messages ข้างล่าง
                Log::info('🔄 Private Replies ล้มเหลว → fallback ไปยัง /me/messages', [
                    'comment_id' => $commentId,
                    'recipient' => $recipientId,
                ]);
            }

            // ═══════════════════════════════════════════════════════════════
            // 🔒 (2026-08-12) ชุดปุ่มที่ห้ามเป็น Quick Reply → ส่งเป็น postback button
            // ═══════════════════════════════════════════════════════════════
            //   เหตุผลเต็มอยู่ที่ const BUTTON_TEMPLATE_TEXT_LIMIT ด้านบน
            //   (สรุป: quick reply อยู่ติดช่องพิมพ์ → Meta AI แทรก → payload หายทั้งก้อน)
            //
            //   ⚠️ ต้องอยู่ **หลัง** Private Reply — สาย comment engagement ต้องได้ลอง
            //      recipient.comment_id ก่อน เพราะเป็นทางเดียวที่ข้ามกรอบ 24 ชม.ได้
            //   ⚠️ ล้มแล้วไหลลงไปใช้ quick reply เดิม — ลูกค้าไม่ได้ปุ่มเลย แย่กว่าปุ่มที่อาจหลุด
            if ($this->shouldSendAsPostbackButtons($formattedReplies, $options)) {
                if ($this->sendPostbackButtons($recipientId, $message, $formattedReplies, $options)) {
                    return true;
                }

                Log::warning('🔒 postback button ล้ม → ตกกลับไปใช้ quick reply ตามเดิม', [
                    'recipient' => $recipientId,
                    'payloads' => array_column($formattedReplies, 'payload'),
                ]);
            }

            // 🩹 (2026-05-04) Defensive guard — ถ้า quick_replies ว่าง (caller ตั้งใจไม่มีปุ่ม)
            //    Facebook reject empty array ใน quick_replies key
            //    → ส่งข้อความปกติแทน (ไม่ใส่ quick_replies key) ผ่าน sendMessage
            //    เพื่อรักษา 24hr-fallback + chunk-split ใน sendMessage
            if (empty($formattedReplies)) {
                return $this->sendMessage($recipientId, $message, [
                    'messaging_type' => $messagingType,
                    'message_tag' => $messageTag,
                    'no_default_qr' => true,
                    'from_admin' => $fromAdmin,
                ]);
            }

            // 🔍 (2026-08-12) มาถึงตรงนี้ = ยังส่งเป็น quick reply อยู่ = **@Meta AI ยังแทรกได้**
            //   หลังแปลงยกระบบแล้วตรงนี้ควรเงียบเกือบสนิท — log ไว้เพื่อ "เห็นของจริง" ว่าเหลืออะไร
            //   แทนการเดาจากการอ่านโค้ด (ชุดปุ่มหลายชุดประกอบตอน runtime ดูจากโค้ดนิ่ง ๆ ไม่ครบ)
            //   วิธีตรวจ: grep "ยังเป็น quick reply" ใน storage/logs/laravel.log บน prod
            $this->logRemainingQuickReply($recipientId, $formattedReplies, $options);

            $payload = [
                'recipient' => ['id' => $recipientId],
                'message' => [
                    'text' => $message,
                    'quick_replies' => $formattedReplies,
                ],
                'messaging_type' => $messagingType,
                'access_token' => $this->pageAccessToken,
            ];

            if ($messagingType === 'MESSAGE_TAG' && $messageTag) {
                $payload['tag'] = $messageTag;
            }

            $response = Http::timeout(30)
                ->post($this->graphUrl('/me/messages'), $payload);

            if ($response->successful()) {
                return true;
            }

            // ตรวจสอบ error เพื่อ fallback
            $errorBody = $response->json();
            $errorSubcode = $errorBody['error']['error_subcode'] ?? 0;
            $errorCode = $errorBody['error']['code'] ?? 0;

            // กรณี 24hr expired → ลองใหม่ด้วย MESSAGE_TAG + POST_PURCHASE_UPDATE
            // 🔧 (2026-05-03) ขยายเงื่อนไข — ไม่ต้องเป็นแค่ comment engagement
            //   เคสที่กันตอนนี้: SMS payment confirmation push หลัง 24hr (ลูกค้า paid แล้วเงียบ)
            // 🚨 (2026-08-13) เพิ่ม 1545041 (#551) ให้ตรงกับ sendMessage/sendButtonTemplate
            //   เดิมตกหล่น → ยิง quick reply ไม่ผ่าน → throw → catch → sendMessage()
            //   = ลูกค้าได้ข้อความ **แบบไม่มีปุ่มเลย** (แย่กว่าปุ่มที่อาจโดน Meta AI แทรก)
            $is24hrError = in_array($errorSubcode, [2018278, 2018065, 2018001, 1545041]);

            // 🪦 (2026-08-13) สาย comment engagement เจอ 24hr-window error → mark unreachable วันนี้
            //   คีย์เดียวกับ sendImage ใช้ → Stage 3 (image) ของ job เดียวกันจะเห็นแล้วไม่ยิงต่อ
            //   คนนี้ทักเพจเมื่อไรกรอบเปิดใหม่ cache นี้ไม่เกี่ยว (ส่งด้วย RESPONSE ได้ตามปกติ)
            if ($is24hrError && $fromCommentEngagement) {
                $ceKey = "fb_user_unreachable:{$recipientId}:".now()->format('Y-m-d');
                Cache::put($ceKey, true, max(60, now()->endOfDay()->diffInSeconds(now(), absolute: true)));
                Log::info('Quick Replies: mark user unreachable today (comment engagement)', [
                    'recipient' => $recipientId,
                    'subcode' => $errorSubcode,
                ]);
            }

            // ⛔ (2026-08-13) แท็กตายทุกตัว → retry คือ call ตกน้ำ (วัดจาก prod 57 ครั้ง/วันจากจุดนี้จุดเดียว)
            if (self::MESSAGE_TAG_USABLE && $is24hrError && $messagingType === 'RESPONSE') {
                Log::info('🔄 Quick Replies: RESPONSE ล้มเหลว (24hr expired) → ลองใหม่ด้วย MESSAGE_TAG', [
                    'recipient' => $recipientId,
                    'error_subcode' => $errorSubcode,
                    'from_comment_engagement' => $fromCommentEngagement,
                    'from_admin' => $fromAdmin,
                ]);

                $payload['messaging_type'] = 'MESSAGE_TAG';
                $payload['tag'] = $messageTag ?? self::MESSAGE_TAG_NAME;

                $retryResponse = Http::timeout(30)
                    ->post($this->graphUrl('/me/messages'), $payload);

                if ($retryResponse->successful()) {
                    return true;
                }

                Log::warning('⚠️ Quick Replies: MESSAGE_TAG fallback ล้มเหลวเช่นกัน', [
                    'recipient' => $recipientId,
                    'error' => $retryResponse->json()['error']['message'] ?? $retryResponse->body(),
                ]);
            }

            // Token/Permission error → ไม่ต้อง fallback
            if (in_array($errorCode, [190, 10, 200])) {
                Log::error('❌ Quick Replies: Token/Permission Error', [
                    'recipient' => $recipientId,
                    'error_code' => $errorCode,
                    'error' => $errorBody['error']['message'] ?? '',
                ]);

                return false;
            }

            // throw เพื่อให้ catch ข้างล่าง fallback เป็นข้อความธรรมดา
            $response->throw();

            return true;
        } catch (Exception $e) {
            Log::error('ส่ง quick replies ไม่สำเร็จ: '.SafeLog::exceptionMessage($e));

            // Fallback: ส่งข้อความธรรมดา
            return $this->sendMessage($recipientId, $message);
        }
    }

    /**
     * 🔒 (2026-08-12) ชุดปุ่มนี้ต้องส่งเป็น postback button แทน Quick Reply ไหม
     *
     * นโยบาย (เจ้าของสั่งรอบ 2): **แปลงทุกชุดที่แปลงได้** — เหลือเป็น quick reply เฉพาะที่ FB
     * ไม่ยอมให้ทำเท่านั้น เพราะ quick reply คือช่องทางเดียวที่ Meta AI แทรกแล้ว payload หาย
     *
     * คงเป็น quick reply เมื่อ:
     *   - ถูกสั่งบังคับ (`force_quick_replies`) — ใช้ตอน fallback กันวนซ้ำ
     *   - ชุดว่าง
     *   - มีปุ่มที่ payload ว่าง → เป็น postback แล้ว **ปุ่มตาย** (`processPostback` return ทันที
     *     เมื่อ payload ว่าง) ส่วน quick reply ยัง fallback ไปใช้ title เป็น payload ได้
     *
     * 📦 (2026-08-12 รอบ 3, เจ้าของ) **เกิน 3 ปุ่มไม่ใช่เหตุให้ตกกลับไปเป็น quick reply อีกแล้ว**
     *    → แตกเป็นหลายกล่อง กล่องละ ≤3 ปุ่ม **ส่งไปให้ครบทีเดียว** (ดู sendPostbackButtons)
     *    เจ้าของเสนอเองว่า "สร้างกล่องส่งไปให้ครบดีกว่า" แทนปุ่ม "ถัดไป" ทีละหน้า — ถูกแล้ว:
     *      • ไม่ต้องกดเพิ่มเพื่อเห็นตัวเลือกที่เหลือ (ลูกค้าส่วนใหญ่เป็นผู้สูงอายุ)
     *      • ไม่ต้องจำ state หน้าถัดไปไว้ใน Cache ซึ่ง deploy สั่ง cache:clear ทุกครั้ง
     *        → ปุ่ม "ถัดไป" ที่ค้างในแชทจะกลายเป็นปุ่มตายทันทีที่ deploy
     *
     * @param  array<int, array>  $formattedReplies  ปุ่มที่ format แล้ว
     */
    protected function shouldSendAsPostbackButtons(array $formattedReplies, array $options = []): bool
    {
        if (! empty($options['force_quick_replies'])) {
            return false;
        }

        if (count($formattedReplies) < 1) {
            return false;
        }

        foreach ($formattedReplies as $reply) {
            if (trim((string) ($reply['payload'] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * 🔧 (2026-08-12) ปรับรูปปุ่มให้เป็นทรงเดียวกันก่อนใช้งาน — **ตัวแปลงตัวเดียวของฝั่ง FB**
     *
     * ปุ่มในระบบนี้ถูกประกาศ 2 ทรงปนกัน เพราะบางจุดเขียนให้ LINE ก่อนแล้วส่ง FB ด้วยชุดเดียวกัน:
     *   ทรง FB   : ['title' => ..., 'payload' => ...]
     *   ทรง LINE : ['label' => ..., 'text' => ...]     ← ไม่มี title/payload เลย
     *
     * 🐛 เคสจริงที่เจอตอนไล่ตรวจ (2026-08-12): ปุ่ม "📜 เลิกทำนายและสรุปผล" ที่ส่งพร้อม
     *    คำทำนาย Celtic (SendCelticDelayedPrediction) ประกาศเป็นทรง LINE ล้วน → ตัวเช็คเดิม
     *    อ่าน title/payload ไม่เจอ → มองว่า "payload ว่าง" → **ไม่แปลงเป็น postback**
     *    = ปุ่มกลางคำทำนาย ซึ่งเป็นจังหวะที่ลูกค้าใช้บ่อยที่สุด ยังโดน @Meta AI แทรกได้อยู่
     *    (ปุ่มใบนี้เคยพังมาแล้วรอบหนึ่งเพราะ FB ส่ง title กลับมาแทน payload — 2026-05-29)
     *
     * ลำดับ payload: `payload` (ของ FB โดยตรง) → `text` (คีย์เวิร์ดที่ LINE ส่ง) → `title`/`label`
     * ทั้ง 3 ทางปลายทางเดียวกัน — handleQuickReply ที่ไม่มี case จะส่งค่านั้นเป็นข้อความลูกค้าต่อ
     *
     * @param  array<string, mixed>  $reply
     * @return array{content_type: string, title: string, payload: string}
     */
    protected function normalizeButtonShape(array $reply): array
    {
        $title = (string) ($reply['title'] ?? $reply['label'] ?? '');
        $payload = (string) ($reply['payload'] ?? $reply['text'] ?? $reply['title'] ?? $reply['label'] ?? '');

        return [
            'content_type' => 'text',
            'title' => mb_substr($title, 0, 20),
            'payload' => $payload,
        ];
    }

    /**
     * 🔍 (2026-08-12) บันทึกชุดปุ่มที่ยัง "หลุด" ออกไปเป็น quick reply
     *
     * เจ้าของสั่งว่าฝั่ง FB ต้องไม่เหลือปุ่มแบบที่ Meta AI แทรกได้เลย — ตัวนี้คือหลักฐาน
     * ว่าเหลือจริงไหม/ชุดไหน แทนการไล่อ่านโค้ดแล้วเดา (ชุดปุ่มหลายชุดประกอบตอน runtime)
     *
     * @param  array<int, array>  $formattedReplies
     */
    protected function logRemainingQuickReply(string $recipientId, array $formattedReplies, array $options = []): void
    {
        $reason = 'unknown';

        if (! empty($options['force_quick_replies'])) {
            $reason = 'fallback_หลัง_postback_ล้ม'; // ตั้งใจ — กันวนซ้ำ ไม่ใช่ของหลุด
        } else {
            foreach ($formattedReplies as $reply) {
                if (trim((string) ($reply['payload'] ?? '')) === '') {
                    $reason = 'payload_ว่าง';
                    break;
                }
            }
        }

        Log::info('🔍 FB: ชุดปุ่มนี้ยังเป็น quick reply (Meta AI แทรกได้)', [
            'recipient' => $recipientId,
            'reason' => $reason,
            'count' => count($formattedReplies),
            'titles' => array_column($formattedReplies, 'title'),
            'payloads' => array_column($formattedReplies, 'payload'),
        ]);
    }

    /**
     * 📦 (2026-08-12) แตกปุ่มเป็นกล่อง ๆ ละไม่เกิน 3 ปุ่ม — **กระจายให้สมดุล** ไม่ใช่ตัด 3-3-เศษ
     *
     * 7 ปุ่ม → 3+2+2 (ไม่ใช่ 3+3+1 ที่ทิ้งกล่องสุดท้ายมีปุ่มเดียวโดด ๆ)
     * 4 ปุ่ม → 2+2 · 13 ปุ่ม → 3+3+3+2+2 · ลำดับปุ่มเดิมคงไว้ทุกกรณี (วันจันทร์…อาทิตย์ห้ามสลับ)
     *
     * @param  array<int, array>  $buttons
     * @return array<int, array<int, array>>
     */
    protected function chunkButtonsForTemplates(array $buttons): array
    {
        $buttons = array_values($buttons);
        $total = count($buttons);

        if ($total <= self::MAX_TEMPLATE_BUTTONS) {
            return [$buttons];
        }

        $boxCount = (int) ceil($total / self::MAX_TEMPLATE_BUTTONS);
        $base = intdiv($total, $boxCount);
        $extra = $total % $boxCount; // กล่องแรก ๆ รับปุ่มเกินไปคนละ 1

        $boxes = [];
        $cursor = 0;

        for ($i = 0; $i < $boxCount; $i++) {
            $size = $base + ($i < $extra ? 1 : 0);
            $boxes[] = array_slice($buttons, $cursor, $size);
            $cursor += $size;
        }

        return $boxes;
    }

    /**
     * 🔘 format ปุ่มดิบ {title, payload} → ปุ่ม postback ของ FB
     *
     * @param  array<int, array>  $buttons
     * @return array<int, array<string, string>>
     */
    protected function formatPostbackButtons(array $buttons): array
    {
        return array_map(function ($button) {
            return [
                'type' => 'postback',
                'title' => mb_substr((string) ($button['title'] ?? ''), 0, 20),
                'payload' => (string) ($button['payload'] ?? ''),
            ];
        }, array_values($buttons));
    }

    /**
     * 🔘 (2026-08-12) ส่งข้อความ + ปุ่มแบบ postback (button template)
     *
     * ปุ่มอยู่ในกล่องข้อความ ไม่ผ่านช่องพิมพ์ → Meta AI แทรกไม่ได้ payload ไม่หาย
     *
     * 📦 เกิน 3 ปุ่ม → **แตกเป็นหลายกล่อง ส่งต่อกันไปให้ครบในทีเดียว**
     *    (เจ้าของเลือกทางนี้แทนปุ่ม "ถัดไป" ทีละหน้า — ลูกค้าไม่ต้องกดเพิ่มเพื่อเห็นตัวเลือก
     *     ที่เหลือ และไม่ต้องเก็บ state หน้าถัดไปไว้ใน Cache ที่ deploy ล้างทิ้งทุกครั้ง)
     *
     * @param  array<int, array>  $buttons  ปุ่มรูป {title, payload}
     * @return bool true = ลูกค้าได้รับข้อความแล้ว (ไม่ต้อง fallback ต่อ)
     */
    protected function sendPostbackButtons(string $recipientId, string $message, array $buttons, array $options = []): bool
    {
        $boxes = $this->chunkButtonsForTemplates($buttons);
        $boxTotal = count($boxes);

        $templateOptions = [
            'from_admin' => $options['from_admin'] ?? false,
            'message_tag' => $options['message_tag'] ?? null,
        ];

        $cta = '🌙 กดปุ่มด้านล่างได้เลยค่ะ';
        $leadText = $message;
        $somethingDelivered = false;

        // ข้อความยาวเกิน 640 → เนื้อความไปก่อน (sendMessage มี chunking + 24hr fallback ครบ)
        // แล้วค่อยตามด้วยกล่องปุ่ม — ยัดลง template ตรง ๆ จะโดนตัดกลางคำทำนาย
        if (mb_strlen($message) > self::BUTTON_TEMPLATE_TEXT_LIMIT) {
            $bodySent = $this->sendMessage($recipientId, $message, [
                'messaging_type' => $options['messaging_type'] ?? 'RESPONSE',
                'message_tag' => $options['message_tag'] ?? null,
                'no_default_qr' => true,
                'from_admin' => $options['from_admin'] ?? false,
            ]);

            // เนื้อความยังไม่ถึงลูกค้า → ยังไม่มีอะไรส่งซ้ำ ให้ผู้เรียกตกกลับไปทาง quick reply ได้
            if (! $bodySent) {
                return false;
            }

            usleep(300000); // 0.3s — ให้กล่องเนื้อความขึ้นก่อนกล่องปุ่มเสมอ
            $leadText = $cta;
            $somethingDelivered = true;
        }

        foreach ($boxes as $index => $boxButtons) {
            // กล่องแรกถือข้อความจริง · กล่องถัด ๆ ไปบอกว่ายังมีตัวเลือกต่อ + เลขหน้า
            // (ต้องมีเลขหน้า ไม่งั้นลูกค้าเห็น 3 ปุ่มแรกแล้วนึกว่ามีให้เลือกแค่นั้น)
            $text = $index === 0
                ? $leadText
                : '🌙 ตัวเลือกเพิ่มเติม ('.($index + 1)."/{$boxTotal}) 👇";

            $sent = $this->sendButtonTemplate(
                $recipientId,
                $this->buildButtonTemplatePayload($text, $this->formatPostbackButtons($boxButtons)),
                $templateOptions
            );

            if ($sent) {
                $somethingDelivered = true;

                if ($index + 1 < $boxTotal) {
                    usleep(300000); // เว้นจังหวะให้กล่องเรียงตามลำดับเสมอ
                }

                continue;
            }

            // ── กล่องนี้ส่งไม่ผ่าน ──
            // ยังไม่มีอะไรถึงลูกค้าเลย → คืน false ให้ผู้เรียก fallback เป็น quick reply ทั้งชุด
            if (! $somethingDelivered) {
                return false;
            }

            // 🚨 ส่งไปแล้วบางส่วน → ห้ามคืน false (ผู้เรียกจะส่งข้อความ + ปุ่มซ้ำทั้งก้อน)
            //    ยิง "ปุ่มที่เหลือ" เป็น quick reply ปิดท้าย ดีกว่าปล่อยให้ปุ่มหายไปเงียบ ๆ
            $remaining = array_merge(...array_slice($boxes, $index));

            Log::warning('🔒 กล่องปุ่ม postback ล้มกลางทาง → ยิงปุ่มที่เหลือเป็น quick reply แทน', [
                'recipient' => $recipientId,
                'box_index' => $index,
                'box_total' => $boxTotal,
                'payloads' => array_column($remaining, 'payload'),
            ]);

            //    ตัด comment_id ทิ้งด้วย — Private Reply ถูกลองไปแล้วและล้มก่อนจะมาถึงตรงนี้
            //    ยิงซ้ำได้แค่ error #10900 (Reels comment_id ใช้ครั้งเดียว) เปล่า ๆ
            $this->sendQuickReplies($recipientId, $cta, $remaining, array_merge($options, [
                'force_quick_replies' => true,
                'from_comment_engagement' => false,
                'comment_id' => null,
            ]));

            return true;
        }

        return true;
    }

    /**
     * 🧱 ประกอบ payload ของ button template (FB: text ≤ 640 ตัวอักษร, ปุ่ม ≤ 3)
     *
     * @param  array<int, array>  $templateButtons  ปุ่มที่ format เป็น postback แล้ว
     * @return array<string, mixed>
     */
    protected function buildButtonTemplatePayload(string $text, array $templateButtons): array
    {
        return [
            'attachment' => [
                'type' => 'template',
                'payload' => [
                    'template_type' => 'button',
                    'text' => mb_substr($text, 0, self::BUTTON_TEMPLATE_TEXT_LIMIT),
                    'buttons' => $templateButtons,
                ],
            ],
        ];
    }

    /**
     * ตอบกลับในคอมเมนต์
     *
     * @param  string  $commentId  Comment ID
     * @param  string  $message  ข้อความตอบกลับ
     */
    public function replyToComment(string $commentId, string $message): bool
    {
        // 🌐 (2026-11-03) FB web-only — คอมเมนต์สาธารณะห้ามมีราคา/เลขบัญชีเด็ดขาด (คนทั้งเพจเห็น)
        if ($this->blockedByWebOnlyMoneyGuard(__FUNCTION__, $commentId, [$message], ['include_prices' => true])) {
            return false;
        }

        try {
            Http::timeout(30)
                ->post($this->graphUrl("/{$commentId}/comments"), [
                    'message' => mb_substr($message, 0, 8000), // Facebook comment limit
                    'access_token' => $this->pageAccessToken,
                ])->throw();

            Log::info('ตอบคอมเมนต์สำเร็จ', ['comment_id' => $commentId]);

            return true;
        } catch (Exception $e) {
            // HTTP 403 = token ไม่มี pages_manage_engagement permission
            // ต้องไปขออนุมัติ App Review ที่ Facebook Developer Console
            $msg = SafeLog::exceptionMessage($e);
            $is403 = str_contains($msg, '403');
            Log::error('ตอบคอมเมนต์ไม่สำเร็จ: '.$msg, [
                'comment_id' => $commentId,
                'hint' => $is403
                    ? '⚠️ HTTP 403 → Page Access Token ขาด pages_manage_engagement scope — เช็คที่ Facebook Dev Console'
                    : null,
            ]);

            return false;
        }
    }

    /**
     * 👍 เพจกด "ถูกใจ" คอมเมนต์ของลูกค้า
     *
     * ใช้ Graph API: POST /{comment-id}/likes (ต้องการ scope pages_manage_engagement)
     *
     * 🐛 (2026-11-06) ของเดิมยิง POST /{comment-id}/reactions?type=LIKE
     *    Graph API **ไม่เปิดให้สร้าง reaction ผ่าน endpoint นั้น** → ตอบ
     *    "(#3) Application does not have the capability to make this API call" ทุกครั้ง
     *    วัดจาก prod: ล้ม 454/454 ครั้งใน 1 วัน ทั้งที่ replyToComment (scope เดียวกัน) สำเร็จ 442 ครั้ง
     *    → ปัญหาไม่ใช่สิทธิ์ แต่เป็น endpoint ผิด ยืนยันแล้วว่า /likes ตอบ {"success":true}
     *
     * ทุกจุดที่กดไลค์ต้องเรียกเมธอดนี้ — มันจัดการให้ครบ:
     * - กดครั้งเดียวต่อคอมเมนต์ (cache 24 ชม.) — webhook กับ job เรียกซ้ำได้ ไม่ยิงซ้ำ
     * - circuit breaker แยกตามสาขา เมื่อ Graph ปฏิเสธเรื่องสิทธิ์/ความสามารถของ app
     *   (call ที่ล้มซ้ำ ๆ ทุกวัน = สัญญาณสแปมสะสม เคยทำให้เพจโดน #2022 เมื่อ 2026-08-09)
     *
     * @return bool true = เพจถูกใจคอมเมนต์นี้แล้ว (รวมกรณีเคยกดไปก่อนหน้า)
     */
    public function likeComment(string $commentId): bool
    {
        if ($commentId === '') {
            return false;
        }

        // 🔕 (2026-11-22) เจ้าของสั่งปิดการกดไลค์อัตโนมัติไว้ก่อน — ด่านเดียวครอบทุกเส้น
        //    (webhook processComment / template engagement / ProcessCommentEngagement)
        if (! ($this->settings?->isAutoLikeCommentsEnabled() ?? false)) {
            return false;
        }

        $likedKey = "fb_liked_comment_{$commentId}";
        if (Cache::has($likedKey)) {
            return true;
        }

        if (Cache::has($this->likeCommentBreakerKey())) {
            return false;
        }

        try {
            // timeout สั้น — processComment เรียกเมธอดนี้ตรง ๆ ในคำขอ webhook (sync)
            //   Graph ตอบปกติ < 1 วิ ; ถ้าหน่วงก็ยอมข้ามไลค์ ดีกว่าให้ webhook ทั้งก้อนช้าตาม
            $response = Http::timeout(5)
                ->post($this->graphUrl("/{$commentId}/likes"), [
                    'access_token' => $this->pageAccessToken,
                ]);
        } catch (Exception $e) {
            // timeout/เครือข่าย — เป็นเรื่องชั่วคราว ไม่ตัดวงจร
            Log::warning('👍 กดไลค์คอมเมนต์ล้ม (เครือข่าย): '.mb_substr(SafeLog::exceptionMessage($e), 0, 200), [
                'comment_id' => $commentId,
            ]);

            return false;
        }

        if ($response->successful()) {
            Cache::put($likedKey, 1, now()->addHours(24));
            Log::info('👍 กดไลค์คอมเมนต์สำเร็จ', ['comment_id' => $commentId]);

            return true;
        }

        $code = (int) $response->json('error.code', 0);
        $message = (string) $response->json('error.message', '');

        Log::warning('👍 กดไลค์คอมเมนต์ล้ม', [
            'comment_id' => $commentId,
            'status' => $response->status(),
            'code' => $code,
            'message' => mb_substr($message, 0, 200),
        ]);

        if (in_array($code, self::LIKE_COMMENT_BREAKER_CODES, true) || $response->status() === 403) {
            $this->tripLikeCommentBreaker($code, $message);
        }

        return false;
    }

    /**
     * 💗 ส่ง reaction ให้คอมเมนต์ — เหลือไว้ให้โค้ดเดิมที่เรียกชื่อนี้
     *
     * Graph API ให้เพจกดได้แค่ "ถูกใจ" (LIKE) ผ่าน /likes เท่านั้น
     * LOVE/HAHA/WOW/SAD/ANGRY สร้างผ่าน API ไม่ได้ → คืน false โดยไม่ยิง (กัน call ตกน้ำ)
     *
     * @param  string  $type  LIKE | LOVE | HAHA | WOW | SAD | ANGRY
     */
    public function reactToComment(string $commentId, string $type = 'LIKE'): bool
    {
        if (strtoupper($type) !== 'LIKE') {
            Log::debug('reactToComment: Graph API ไม่รองรับ reaction ชนิดนี้ — ข้าม', [
                'comment_id' => $commentId,
                'type' => $type,
            ]);

            return false;
        }

        return $this->likeComment($commentId);
    }

    /**
     * 🏬 กุญแจ breaker ของการกดไลค์ — แยกตามสาขา (แต่ละเพจถือ token คนละใบ สิทธิ์ไม่เท่ากัน)
     */
    protected function likeCommentBreakerKey(): string
    {
        return self::LIKE_COMMENT_BREAKER_KEY.':'.(FortunePageContext::currentId() ?? 'default');
    }

    /**
     * 🚦 พักการกดไลค์ชั่วคราวเมื่อ Graph ปฏิเสธเรื่องสิทธิ์
     *
     * log warning ครั้งเดียวตอนตัดวงจร (Cache::add คืน false ถ้าตัดอยู่แล้ว)
     * ครบ 6 ชม. ระบบลองใหม่เอง — ถ้าสิทธิ์กลับมาก็กดไลค์ต่อได้โดยไม่ต้องแก้โค้ด
     */
    protected function tripLikeCommentBreaker(int $code, string $reason): void
    {
        $until = now()->addHours(self::LIKE_COMMENT_BREAKER_HOURS);

        if (Cache::add($this->likeCommentBreakerKey(), 1, $until)) {
            Log::warning('🚦 พักการกดไลค์คอมเมนต์ชั่วคราว — Graph ปฏิเสธ', [
                'code' => $code,
                'reason' => mb_substr($reason, 0, 300),
                'พักถึง' => $until->toDateTimeString(),
                'fortune_page_id' => FortunePageContext::currentId(),
            ]);
        }
    }

    /**
     * 🙈 ซ่อนคอมเม้นต์ (ผู้คอมยังเห็นเอง คนอื่นไม่เห็น)
     *
     * ใช้ Graph API: POST /{comment-id} body is_hidden=true
     * ต้องการ scope: pages_manage_engagement
     *
     * แนะนำใช้แทน deleteComment เพราะ:
     * - ผู้คอมไม่รู้ตัวว่าโดนซ่อน → ไม่กลับมาแก้แค้น
     * - กลับคืนได้ (set is_hidden=false)
     * - ไม่กระทบ FB algorithm signal เหมือน delete
     */
    public function hideComment(string $commentId): bool
    {
        // 🚦 (2026-08-13) token ไม่มี pages_manage_engagement → ยิงไปก็ 403 ทุกครั้ง
        //    breaker แยกตามสาขา — เพจอื่นที่มี scope ยังซ่อนได้ปกติ
        if (Cache::has($this->manageCommentBreakerKey())) {
            return false;
        }

        try {
            Http::timeout(15)
                ->post($this->graphUrl("/{$commentId}"), [
                    'is_hidden' => 'true',
                    'access_token' => $this->pageAccessToken,
                ])->throw();

            Log::info('🙈 ซ่อนคอมเม้นต์สำเร็จ', ['comment_id' => $commentId]);

            return true;
        } catch (Exception $e) {
            $msg = SafeLog::exceptionMessage($e);
            $is403 = str_contains($msg, '403');
            Log::error('ซ่อนคอมเม้นต์ไม่สำเร็จ: '.mb_substr($msg, 0, 200), [
                'comment_id' => $commentId,
                'hint' => $is403
                    ? '⚠️ HTTP 403 → Page Token ขาด pages_manage_engagement scope'
                    : null,
            ]);

            if ($is403) {
                $this->tripManageCommentBreaker('hideComment', $msg);
            }

            return false;
        }
    }

    /**
     * 🗑️ ลบคอมเม้นต์ (ลบถาวร — irreversible)
     *
     * ใช้ Graph API: DELETE /{comment-id}
     * ต้องการ scope: pages_manage_engagement
     *
     * ⚠️ ใช้เฉพาะกรณีจำเป็น (สแปมหนักๆ ที่ใส่หาก) — ปกติแนะนำ hideComment กว่า
     */
    public function deleteComment(string $commentId): bool
    {
        // 🚦 (2026-08-13) เหตุผลเดียวกับ hideComment — ไม่มี scope = 403 แน่นอน
        if (Cache::has($this->manageCommentBreakerKey())) {
            return false;
        }

        try {
            Http::timeout(15)
                ->delete($this->graphUrl("/{$commentId}"), [
                    'access_token' => $this->pageAccessToken,
                ])->throw();

            Log::info('🗑️ ลบคอมเม้นต์สำเร็จ', ['comment_id' => $commentId]);

            return true;
        } catch (Exception $e) {
            $msg = SafeLog::exceptionMessage($e);
            $is403 = str_contains($msg, '403');
            Log::error('ลบคอมเม้นต์ไม่สำเร็จ: '.mb_substr($msg, 0, 200), [
                'comment_id' => $commentId,
                'hint' => $is403
                    ? '⚠️ HTTP 403 → Page Token ขาด pages_manage_engagement scope'
                    : null,
            ]);

            if ($is403) {
                $this->tripManageCommentBreaker('deleteComment', $msg);
            }

            return false;
        }
    }

    /**
     * 🏬 กุญแจ breaker ของ hide/delete คอมเมนต์ — แยกตามสาขา (เหตุผลเดียวกับ breaker อื่น)
     */
    protected function manageCommentBreakerKey(): string
    {
        return self::MANAGE_COMMENT_BREAKER_KEY.':'.(FortunePageContext::currentId() ?? 'default');
    }

    /**
     * 🚦 ตัด hide/delete คอมเมนต์ชั่วคราวเมื่อโดน 403 (scope ไม่พอ)
     *
     * หมายเหตุ: การ "บล็อกคนสแปม" (`blockPageUser`) ใช้ `pages_manage_metadata` ซึ่ง token มี
     * — ด่านกันสแปมหลักจึงยังทำงานครบ ที่หายไปคือแค่การซ่อนคอมเมนต์ให้คนอื่นไม่เห็น
     */
    protected function tripManageCommentBreaker(string $source, string $reason): void
    {
        if (Cache::add($this->manageCommentBreakerKey(), 1, now()->addHours(self::READ_COMMENTS_BREAKER_HOURS))) {
            Log::warning('🚦 ตัด hide/delete คอมเมนต์ชั่วคราว — token ไม่มี pages_manage_engagement', [
                'source' => $source,
                'reason' => mb_substr($reason, 0, 200),
                'fortune_page_id' => FortunePageContext::currentId(),
            ]);
        }
    }

    /**
     * 🔍 ตรวจว่าข้อความมีลิงค์ภายนอก (ที่ไม่อยู่ใน whitelist) หรือไม่
     *
     * จับรูปแบบทั่วไป:
     * - URL: http://, https://, www.xxx
     * - Shorteners: bit.ly, t.me, t.co, lin.ee/<id>, m.me/<id>
     * - Lazy domain: xxx.com, xxx.net, xxx.io (ที่ไม่มี protocol)
     * - Dot-evasion: "thaiprompt dot online" → ก็จับ
     *
     * @param  array<string>  $whitelistDomains  โดเมนที่อนุญาต (ไม่ตรวจ scheme)
     * @return bool true = พบลิงค์ที่ไม่ใช่ whitelist
     */
    public function containsExternalLink(string $message, array $whitelistDomains = []): bool
    {
        return $this->firstExternalDomain($message, $whitelistDomains) !== null;
    }

    /**
     * 🔍 คืน "โดเมนภายนอกตัวแรก" ที่เจอในข้อความ (null = ไม่มี/whitelist ทั้งหมด)
     *
     * แยกออกมาจาก containsExternalLink() เพื่อให้หน้าแอดมินบันทึกได้ว่า
     * โดนตัดเพราะโดเมนไหน — เดิมรู้แค่ true/false เลยตรวจย้อนหลังไม่ได้
     *
     * @param  array<string>  $whitelistDomains  โดเมนที่อนุญาต (ไม่ตรวจ scheme)
     * @return string|null โดเมนที่ไม่อยู่ใน whitelist เช่น 'families.com'
     *
     * @example $svc->firstExternalDomain('ดูเลย abc.online', ['thaiprompt.online']);
     * // ผลลัพธ์: 'abc.online'
     */
    public function firstExternalDomain(string $message, array $whitelistDomains = []): ?string
    {
        $normalized = mb_strtolower($message);

        // Normalize "dot" / "จุด" evasion → "."
        $normalized = preg_replace('/\s+(dot|จุด)\s+/u', '.', $normalized);

        // 🚨 (2026-08-09) ตัด "อีเมล" ทิ้งก่อนเสมอ — xxx@gmail.com ไม่ใช่ลิงก์
        //   ลูกค้าพิมพ์อีเมลตัวเองใส่คอมเมนต์บ่อยมาก (เจอ 3 รายในสแกนย้อนหลัง)
        //   ถ้าไม่ตัด = โดนบล็อกเพราะให้ช่องทางติดต่อ
        $normalized = preg_replace('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/u', ' ', $normalized) ?? $normalized;

        // สองชั้น — แยกตาม "ความน่าเชื่อถือของสัญญาณ"
        //   ชั้น 1 มี protocol / www. / path → เป็นลิงก์แน่ ใช้ TLD ชุดเต็ม
        //   ชั้น 2 เขียนโดเมนเปล่าๆ → เชื่อได้เฉพาะ TLD กลุ่มเสี่ยง (ดู LINK_TLD_BARE_RISKY)
        //     เพราะ "คำ.com" เปล่าๆ ส่วนใหญ่คือเสียงพูดแปลงข้อความมั่ว ไม่ใช่ลิงก์
        $patterns = [
            '/(?:https?:\/\/|www\.)[a-z0-9.-]+/i',
            '/[a-z0-9-]+\.(?:'.self::LINK_TLD_PATTERN.')\//i',
            '/[a-z0-9-]+\.(?:'.self::LINK_TLD_BARE_RISKY.')\b/i',
        ];

        $hits = [];
        foreach ($patterns as $p) {
            if (preg_match_all($p, $normalized, $m)) {
                $hits = array_merge($hits, $m[0]);
            }
        }

        if (empty($hits)) {
            return null;
        }

        // ทุก match → strip ออกมาเป็น domain เพียงๆ → เช็ค whitelist
        foreach ($hits as $hit) {
            $domain = $this->extractDomain($hit);
            if (empty($domain)) {
                continue;
            }

            $isWhitelisted = false;
            foreach ($whitelistDomains as $allowed) {
                $allowed = mb_strtolower(trim($allowed));
                if (empty($allowed)) {
                    continue;
                }
                // exact หรือ subdomain match
                if ($domain === $allowed || str_ends_with($domain, '.'.$allowed)) {
                    $isWhitelisted = true;
                    break;
                }
            }

            if (! $isWhitelisted) {
                return $domain; // พบลิงค์ที่ไม่ใช่ whitelist
            }
        }

        return null;
    }

    /**
     * 🔗 ดึงลิงก์ภายนอกจาก payload ของคอมเมนต์ (กรณีคอมเมนต์ "ไม่มีข้อความเลย")
     *
     * ปิดรูรั่วคู่แฝดของเคส DM ที่อุดไปแล้วใน commit 11bdc7bde — คนแชร์โพสต์/ลิงก์
     * เข้ามาในคอมเมนต์โดยไม่พิมพ์อะไรเลย ทำให้ moderateLinkComment() คืน false ทันที
     * (เพราะเช็คแต่ $message) = มองไม่เห็นสแปมตั้งแต่ต้น ไม่มีแม้แต่ log
     *
     * ⚠️ อ่านเฉพาะ 'link' และ attachment ชนิด share/fallback เท่านั้น
     *    **ห้ามอ่าน photo / video** — นั่นคือ CDN ของรูปที่ลูกค้าแนบ (เช่นสลิปโอนเงิน)
     *    จะกลายเป็น false-positive ทันที (บทเรียนเดียวกับฝั่ง DM)
     *
     * @param  array<string, mixed>  $comment  payload จาก webhook field=feed item=comment
     * @return string|null URL ภายนอกตัวแรกที่เจอ
     */
    public function firstExternalLinkFromComment(array $comment, array $whitelistDomains = []): ?string
    {
        $candidates = [];

        // FB ส่ง link ของคอมเมนต์ที่แชร์ลิงก์มาเป็น string ตรงๆ
        if (! empty($comment['link']) && is_string($comment['link'])) {
            $candidates[] = $comment['link'];
        }

        // บางเวอร์ชันส่งเป็น attachments (โครงเดียวกับ Messenger)
        foreach ($comment['attachments']['data'] ?? [] as $att) {
            if (! is_array($att)) {
                continue;
            }

            // ✅ เฉพาะ share/fallback — photo/video คือรูปแนบ ห้ามแตะ
            $type = (string) ($att['type'] ?? '');
            if (! in_array($type, ['share', 'fallback'], true)) {
                continue;
            }

            foreach ([$att['unshimmed_url'] ?? null, $att['url'] ?? null, $att['target']['url'] ?? null] as $url) {
                if (! empty($url) && is_string($url)) {
                    $candidates[] = $url;
                }
            }
        }

        foreach ($candidates as $url) {
            if ($this->firstExternalDomain($url, $whitelistDomains) !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Helper: แยก domain จากชิ้น match (best-effort)
     */
    protected function extractDomain(string $hit): string
    {
        $hit = mb_strtolower(trim($hit));
        $hit = preg_replace('#^https?://#', '', $hit);
        $hit = preg_replace('#^www\.#', '', $hit);
        // ตัด path ทิ้ง
        $hit = explode('/', $hit, 2)[0];

        return rtrim($hit, '.');
    }

    /**
     * 📜 ดึงโพสของเพจย้อนหลัง (สำหรับ scan คอมเก่า)
     *
     * ใช้ /{page}/published_posts (ครอบคลุมกว่า /posts) — รวม Reels ใน Graph v17+
     *
     * @param  int  $sinceTimestamp  unix timestamp ตั้งแต่เมื่อไหร่
     * @param  int  $limit  จำนวนโพสสูงสุด (default 100)
     * @return array<array{id:string, created_time:string}>
     */
    public function listRecentPosts(int $sinceTimestamp, int $limit = 100): array
    {
        return $this->fetchPagedFeed('/published_posts', $sinceTimestamp, $limit);
    }

    /**
     * 🎬 ดึง Reels ของเพจย้อนหลัง (สแปมในคลิปไวรัลมักเยอะ)
     *
     * Graph API endpoint /{page}/video_reels — แยกจาก /published_posts บางครั้ง
     *
     * @return array<array{id:string, created_time:string}>
     */
    public function listRecentReels(int $sinceTimestamp, int $limit = 100): array
    {
        return $this->fetchPagedFeed('/video_reels', $sinceTimestamp, $limit);
    }

    /**
     * 🔗 (2026-08-21) GET ที่ปลอดภัยกับ URL ที่มี query ติดมาแล้ว (paging.next)
     *
     * 🚨 กับดักที่ทำให้การไล่อ่านคอมเมนต์ตายเงียบมาตลอด:
     *
     *    `Http::get($url, [])` **ไม่ได้แปลว่า** "ไม่ต้องเติมพารามิเตอร์อะไรเพิ่ม"
     *    option `query` ของ Guzzle เป็นการ **แทนที่ query string ทั้งเส้น** ไม่ใช่การ merge
     *    → array ว่างจึงล้าง `access_token` + cursor ที่ Facebook แนบมาใน paging.next ทิ้งหมด
     *    → Graph ตอบ 400 (#104) "An access token is required to request this resource."
     *
     *    หลักฐานจาก prod (2026-08-21): URL ที่ยิงออกไปจริงเหลือแค่
     *      https://graph.facebook.com/v22.0/{post_id}/comments
     *    ไม่มี query สักตัวเดียว ทั้งที่ paging.next ที่ได้มามี access_token ครบ
     *    (ยิงเส้นเดียวกันแบบไม่ส่ง arg ที่สอง → HTTP 200 ได้คอมเมนต์ 50 รายการทันที)
     *
     * ⚠️ ห้ามเปลี่ยนกลับไปส่ง `[]` เด็ดขาด — มันดูเหมือน no-op แต่เป็นการลบพารามิเตอร์
     *
     * 🔐 (2026-09-27) URL ที่ยิงจากตรงนี้มี access_token อยู่ใน query เสมอ (paging.next ของ Facebook
     *    ฝังมาเองด้วย ย้ายไปส่งทาง header ก็ไม่ช่วยหน้าถัดไป) และ error ของ Guzzle พิมพ์ URL เต็ม
     *    ⇒ catch ทุกตัวที่ครอบ GET ของ Graph ต้องใช้ SafeLog::exceptionMessage($e) ห้าม $e->getMessage() ดิบ
     *
     * @param  array|null  $params  null = URL มี query ครบในตัวแล้ว (paging.next) ห้ามแตะ
     */
    protected function graphGet(string $url, ?array $params = null): \Illuminate\Http\Client\Response
    {
        return $params === null
            ? Http::timeout(20)->get($url)
            : Http::timeout(20)->get($url, $params);
    }

    /**
     * Helper: paginate Graph API feed-style endpoint
     */
    protected function fetchPagedFeed(string $relPath, int $sinceTimestamp, int $limit): array
    {
        $this->lastFetchError = null; // reset
        $pageId = $this->settings->facebook_page_id ?? null;
        if (empty($pageId)) {
            $this->lastFetchError = 'ไม่พบ facebook_page_id ใน FortuneTellingSetting';

            return [];
        }
        if (empty($this->pageAccessToken)) {
            $this->lastFetchError = 'ไม่พบ facebook_page_token ใน FortuneTellingSetting';

            return [];
        }

        $items = [];
        $url = $this->graphUrl("/{$pageId}{$relPath}");
        $params = [
            'access_token' => $this->pageAccessToken,
            'fields' => 'id,created_time',
            'since' => $sinceTimestamp,
            'limit' => 25,
        ];

        try {
            while (count($items) < $limit && $url) {
                $resp = $this->graphGet($url, $params);
                if (! $resp->successful()) {
                    $errorMsg = $resp->json('error.message') ?? 'HTTP '.$resp->status();
                    $errorCode = $resp->json('error.code');
                    $errorType = $resp->json('error.type');
                    $this->lastFetchError = "Graph API {$relPath} → HTTP {$resp->status()} | code={$errorCode} | type={$errorType} | {$errorMsg}";
                    Log::warning("fetchPagedFeed ล้มเหลว ({$relPath})", [
                        'status' => $resp->status(),
                        'error' => $resp->json('error'),
                        'page_id' => $pageId,
                    ]);
                    break;
                }
                $data = $resp->json('data', []);
                foreach ($data as $row) {
                    $items[] = $row;
                    if (count($items) >= $limit) {
                        break;
                    }
                }
                $url = $resp->json('paging.next');
                $params = null; // paging.next มี query ครบในตัวแล้ว — ส่ง [] = ล้างทิ้ง (ดู graphGet)
            }
        } catch (Exception $e) {
            $this->lastFetchError = 'Exception: '.SafeLog::exceptionMessage($e);
            Log::warning("fetchPagedFeed exception ({$relPath}): ".SafeLog::exceptionMessage($e));
        }

        return $items;
    }

    /** Last error message from fetchPagedFeed — for command-level diagnostics */
    public ?string $lastFetchError = null;

    /**
     * 🏬 กุญแจ breaker แยกตามสาขา — เพจคนละใบถือ token คนละสิทธิ์
     *
     * ⚠️ ถ้าใช้กุญแจกลางตัวเดียว เพจที่ไม่มี `pages_read_user_content` จะตัดเพจอื่นไปด้วย
     */
    protected function readCommentsBreakerKey(): string
    {
        return self::READ_COMMENTS_BREAKER_KEY.':'.(FortunePageContext::currentId() ?? 'default');
    }

    /**
     * 🚦 ตัดการอ่านคอมเมนต์ชั่วคราวเมื่อ Graph ปฏิเสธเพราะสิทธิ์
     *
     * log เป็น warning **ครั้งเดียวตอนตัดวงจร** — ไม่ใช่ทุกโพสต์
     * (ของเดิม warning ทุกโพสต์ = 50 บรรทัดต่อรอบ กลบสัญญาณอื่นจนหาไม่เจอ)
     *
     * @param  mixed  $errorCode  code จาก Graph (ดู READ_COMMENTS_BREAKER_CODES)
     * @param  string  $errorMsg  ข้อความ error สำหรับให้แอดมินอ่านออก
     */
    protected function tripReadCommentsBreaker($errorCode, string $errorMsg): void
    {
        if (Cache::add($this->readCommentsBreakerKey(), 1, now()->addHours(self::READ_COMMENTS_BREAKER_HOURS))) {
            Log::warning('🚦 ตัดการอ่านคอมเมนต์ผ่าน Graph ชั่วคราว — สิทธิ์ไม่พอ', [
                'error_code' => $errorCode,
                'error' => mb_substr($errorMsg, 0, 200),
                'พักถึง' => now()->addHours(self::READ_COMMENTS_BREAKER_HOURS)->toDateTimeString(),
                'hint' => 'ต้องมี pages_read_user_content — ระหว่างนี้ realtime webhook ยังกันสแปมได้ปกติ',
                'fortune_page_id' => FortunePageContext::currentId(),
            ]);
        }
    }

    /**
     * 💬 ดึงคอมเม้นต์ทั้งหมดของโพสหนึ่ง (paginated)
     *
     * @return array<array{id:string, message:string, from?:array}>
     */
    public function listCommentsForPost(string $postId, int $limit = 200): array
    {
        $this->lastFetchError = null;
        if (empty($this->pageAccessToken)) {
            $this->lastFetchError = 'ไม่พบ pageAccessToken';

            return [];
        }

        // 🚦 (2026-08-13) CIRCUIT BREAKER — สิทธิ์อ่านคอมเมนต์ถูกปฏิเสธทั้งเพจ
        //   ตอนตั้ง breaker นี้ token ยังขาด pages_read_user_content จริง → (#10)/(#200) ทั้งเพจ
        //   ⇒ toggle `auto_hide_link_comments` เปิดอยู่ + cron เดินครบ + ได้ผลลัพธ์ศูนย์
        //     = ภาพลวงว่าเพจมีเกราะกันสแปม ทั้งที่ไม่มี
        //
        //   ✅ (2026-08-21) วัดซ้ำบน prod: App Review ผ่านแล้ว — scope มาครบ
        //      ยิง /{post}/comments ด้วย token ของทั้ง 2 สาขา ได้ HTTP 200 พร้อมคอมเมนต์จริง
        //      อาการ (#104) ที่เห็นใน log **ไม่ใช่เรื่องสิทธิ์** แต่เป็นบั๊ก paging ของเราเอง (ดู graphGet)
        //
        //   ⚠️ ไม่ได้ทำให้ระบบกันสแปมอ่อนลง — ด่านจริงคือ realtime webhook
        //      (moderateLinkComment อ่านข้อความจาก payload ตรง ๆ ไม่ต้องใช้ scope เลย)
        //      ตัวนี้เป็นแค่ตัวไล่เก็บย้อนหลัง
        //
        //   เจอครั้งแรก = พัก 6 ชม. แล้วลองใหม่เอง (ถ้าวันหลังได้ scope จะกลับมาทำงานเอง)
        if (Cache::has($this->readCommentsBreakerKey())) {
            $this->lastFetchError = 'ข้ามชั่วคราว — สิทธิ์อ่านคอมเมนต์ถูกปฏิเสธ (circuit breaker)';

            return [];
        }

        $comments = [];
        $url = $this->graphUrl("/{$postId}/comments");
        $params = [
            'access_token' => $this->pageAccessToken,
            'fields' => 'id,message,from,is_hidden,created_time',
            // ❌ filter=stream เคยทำให้ comments หายในบางเคส — ใช้ default (toplevel)
            'limit' => 50,
        ];

        // 🛑 เพดานจำนวนหน้า — กัน cursor วนไม่รู้จบตอน --all (limit = PHP_INT_MAX)
        //    ก่อนหน้านี้ลูปนี้ "จบเองเสมอ" เพราะหน้าที่ 2 พังทุกครั้ง (บั๊ก graphGet)
        //    พอแก้แล้วมันจะไล่จริง โพสไวรัลคอมเป็นหมื่นจึงต้องมีเพดานกันลูปหลุด
        $maxPages = 200; // 200 × 50 = 10,000 คอมเมนต์ต่อโพส
        $pagesFetched = 0;

        try {
            while (count($comments) < $limit && $url && $pagesFetched < $maxPages) {
                $resp = $this->graphGet($url, $params);
                $pagesFetched++;
                if (! $resp->successful()) {
                    $errorMsg = $resp->json('error.message') ?? 'HTTP '.$resp->status();
                    $errorCode = $resp->json('error.code');
                    $this->lastFetchError = "comments {$postId} → HTTP {$resp->status()} | code={$errorCode} | {$errorMsg}";
                    Log::warning('listCommentsForPost ล้มเหลว', [
                        'post_id' => $postId,
                        'status' => $resp->status(),
                        'error' => $resp->json('error'),
                        'หน้าที่' => $pagesFetched,
                        'ได้มาแล้ว' => count($comments),
                    ]);

                    // 🚦 permission error = ทั้งเพจอ่านไม่ได้ ไม่ใช่โพสต์นี้โพสต์เดียว
                    //    → ตัดวงจรทันที ไม่งั้นวนยิงต่ออีก 199 โพสต์ที่เหลือแล้วล้มเหมือนกันหมด
                    if (in_array((int) $errorCode, self::READ_COMMENTS_BREAKER_CODES, true)) {
                        $this->tripReadCommentsBreaker($errorCode, $errorMsg);
                    }

                    break;
                }
                $data = $resp->json('data', []);
                foreach ($data as $row) {
                    $comments[] = $row;
                    if (count($comments) >= $limit) {
                        break;
                    }
                }
                $url = $resp->json('paging.next');
                $params = null; // paging.next มี query ครบในตัวแล้ว — ส่ง [] = ล้างทิ้ง (ดู graphGet)
            }

            // 📢 ชนเพดานแล้วยังมีต่อ → ต้องบอก ไม่ใช่เงียบแล้วทำเหมือนสแกนครบ
            if ($pagesFetched >= $maxPages && $url) {
                Log::warning('listCommentsForPost ชนเพดานหน้า — ยังมีคอมเมนต์เหลือที่ไม่ได้สแกน', [
                    'post_id' => $postId,
                    'อ่านไปแล้ว' => count($comments),
                    'เพดานหน้า' => $maxPages,
                ]);
            }
        } catch (Exception $e) {
            $this->lastFetchError = 'Exception: '.SafeLog::exceptionMessage($e);
            Log::warning('listCommentsForPost exception: '.SafeLog::exceptionMessage($e), [
                'post_id' => $postId,
            ]);
        }

        return $comments;
    }

    /**
     * ส่งข้อความ Private Reply ตอบคอมเม้นต์ (ไป DM/Messenger)
     *
     * ใช้ endpoint POST /{comment-id}/private_replies ซึ่ง:
     * - รองรับการส่ง DM ตอบกลับคอมเม้นต์ได้ 7 วันหลังคอมเม้นต์
     * - ไม่ต้องอยู่ใน 24-hour conversation window
     * - แก้ปัญหา error 551 "บุคคลนี้ไม่พร้อมใช้งาน" สำหรับ user ที่ไม่เคยทักเพจ
     *
     * Flow:
     * 1. ลอง structured message (text + quick_replies) ก่อน
     * 2. ถ้า FB ปฏิเสธ structure → fallback เป็น text-only
     *
     * @param  string  $commentId  Comment ID ที่จะตอบ
     * @param  string  $message  ข้อความที่จะส่งไป DM
     * @param  array  $quickReplies  Formatted quick replies (optional)
     */
    public function sendPrivateReply(string $commentId, string $message, array $quickReplies = []): bool
    {
        // 🌐 (2026-11-03) FB web-only — DM ใต้คอมเมนต์ก็ห้ามพูดเรื่องเงิน (ปุ่มราคา = ตัดทิ้ง)
        if ($this->blockedByWebOnlyMoneyGuard(__FUNCTION__, $commentId, [$message])) {
            return false;
        }
        $quickReplies = $this->stripWebOnlyMoneyButtons(__FUNCTION__, $commentId, $quickReplies);

        // 🪦 comment ตายแล้ว (Stage ก่อนหน้า/รอบก่อนเพิ่งล้ม) → ไม่ยิงซ้ำทั้ง 2 endpoint
        if ($this->isDeadComment($commentId)) {
            Log::info('🪦 Private Reply skip — comment ถูก mark ว่าตายแล้ว', [
                'comment_id' => $commentId,
            ]);

            return false;
        }

        try {
            // 🎯 (2026-05-04) ลอง Send API + recipient.comment_id ก่อนเสมอ (รวมเคส empty quick_replies)
            //   เหตุผล: endpoint นี้รองรับ Reels comment ที่ /private_replies endpoint ไม่รองรับ
            //   (regression จาก commit 67bbbd4da ที่ลบปุ่ม Quick Reply → fall back ไป /private_replies
            //    → Reels comment_id error 100 "Object does not exist")
            //   ส่ง message เป็น array (ไม่ json_encode) เพราะ Laravel Http::post serialize ให้
            $messagePayload = ['text' => $message];
            if (! empty($quickReplies)) {
                $messagePayload['quick_replies'] = $quickReplies;
            }

            $structuredPayload = [
                'recipient' => ['comment_id' => $commentId],
                'message' => $messagePayload,
                'access_token' => $this->pageAccessToken,
            ];

            $response = Http::timeout(30)
                ->post($this->graphUrl('/me/messages'), $structuredPayload);

            if ($response->successful()) {
                $this->markPrivateReplyDelivered($commentId);
                Log::info('✅ Private Reply สำเร็จ (Send API + recipient.comment_id)', [
                    'comment_id' => $commentId,
                    'has_quick_replies' => ! empty($quickReplies),
                ]);

                return true;
            }

            // 🪦 (2026-08-13) ดู error ก่อนค่อยตัดสินใจ fallback — ของเดิมยิง /private_replies
            //    ต่อเสมอทั้งที่ error แรกบอกอยู่แล้วว่า comment ตาย (33/10903)
            //    = call ที่ 2 ที่ล้มแน่นอน ทุกครั้ง
            $firstErr = $response->json()['error'] ?? [];
            if ($this->isDeadCommentError($firstErr['code'] ?? 0, $firstErr['error_subcode'] ?? 0)) {
                $this->markDeadComment($commentId, $firstErr['code'] ?? 0, $firstErr['error_subcode'] ?? 0, 'sendPrivateReply(SendAPI)');
                Log::warning('Private Reply ล้มเหลว', [
                    'comment_id' => $commentId,
                    'http_status' => $response->status(),
                    'error_code' => $firstErr['code'] ?? null,
                    'error_subcode' => $firstErr['error_subcode'] ?? null,
                    'error_message' => $firstErr['message'] ?? $response->body(),
                ]);

                return false;
            }

            Log::info('Private Reply (Send API) ล้มเหลว → fallback text-only', [
                'comment_id' => $commentId,
                'error' => $firstErr['message'] ?? $response->body(),
            ]);

            // Fallback: text-only ผ่าน /{comment-id}/private_replies
            $textResponse = Http::timeout(30)
                ->post($this->graphUrl("/{$commentId}/private_replies"), [
                    'message' => $message,
                    'access_token' => $this->pageAccessToken,
                ]);

            if ($textResponse->successful()) {
                $this->markPrivateReplyDelivered($commentId);
                Log::info('✅ Private Reply สำเร็จ (text-only)', [
                    'comment_id' => $commentId,
                ]);

                return true;
            }

            $errorBody = $textResponse->json();
            Log::warning('Private Reply ล้มเหลว', [
                'comment_id' => $commentId,
                'http_status' => $textResponse->status(),
                'error_code' => $errorBody['error']['code'] ?? null,
                'error_subcode' => $errorBody['error']['error_subcode'] ?? null,
                'error_message' => $errorBody['error']['message'] ?? $textResponse->body(),
            ]);

            // 🪦 fallback ก็บอกว่า comment ตาย → จำไว้เช่นกัน
            if ($this->isDeadCommentError($errorBody['error']['code'] ?? 0, $errorBody['error']['error_subcode'] ?? 0)) {
                $this->markDeadComment($commentId, $errorBody['error']['code'] ?? 0, $errorBody['error']['error_subcode'] ?? 0, 'sendPrivateReply(private_replies)');
            }

            return false;
        } catch (Exception $e) {
            Log::warning('Private Reply exception: '.SafeLog::exceptionMessage($e), [
                'comment_id' => $commentId,
            ]);

            return false;
        }
    }

    // ============================================================
    // Facebook Graph API: การดึงข้อมูลผู้ใช้
    // ============================================================

    /**
     * ดึงข้อมูลโปรไฟล์จาก Facebook Graph API
     */
    public function getUserProfile(string $facebookUserId): ?array
    {
        // 🚀 (2026-05-06) Cache 24hr — กัน sync HTTP call ทุกข้อความ (200-800ms)
        //   FB profile name ไม่เปลี่ยนบ่อย — 24hr TTL พอ
        //   ถ้า cache hit → return ทันที (ไม่ทำ HTTP call)
        $cacheKey = "fb:user_profile:{$facebookUserId}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached['name'])) {
            return $cached;
        }

        // 🛑 (2026-08-19) กันยิงซ้ำคนที่ Graph ปฏิเสธครบทุกชั้นแล้ว
        //   เคสจริง PSID 27851436354454425 (บิล FTU-260819-Z4534): ยิง 400 ซ้ำ 6 รอบใน 30 นาที
        //   — ทุกข้อความที่ลูกค้าพิมพ์ = ยิงใหม่ทุกครั้ง ทั้งที่รู้ว่าล้มแน่นอน
        //   call ที่ล้มซ้ำ ๆ แบบนี้คือสัญญาณสแปมสะสมให้ Meta (บทเรียนเดียวกับ dead comment)
        $missKey = "fb:user_profile:miss:{$facebookUserId}";
        if (Cache::has($missKey)) {
            return null;
        }

        // 🚦 (2026-11-06) profile API พังทั้งเพจ → ไม่ยิงทิ้ง ไปถามกล่องข้อความเลย
        //   ดูเหตุผลที่ PROFILE_API_BREAKER_HOURS
        if (Cache::has($this->profileApiBreakerKey())) {
            return $this->resolveProfileViaConversations($facebookUserId, $cacheKey, $missKey);
        }

        $httpStatus = null;

        try {
            // ดึงข้อมูลพื้นฐาน + ลอง fields เพิ่มเติม (gender, birthday, locale)
            // หมายเหตุ: gender/birthday/locale อาจไม่ได้รับจาก PSID เนื่องจาก Facebook API restrictions
            // แต่ใส่ไว้เผื่อ App ได้รับ permission แล้ว
            //
            // 🩹 (2026-05-08) Try minimal fields first — ลด FB privacy 400 error
            //   FB Graph 2018+ privacy: full fields list อาจ trigger 400 ถ้า App ไม่มี advanced perms
            //   ลำดับ: name+first_name+last_name (สำคัญสุด) → fallback ถ้ายัง fail
            $response = Http::timeout(15)
                ->get($this->graphUrl("/{$facebookUserId}"), [
                    'fields' => 'id,name,first_name,last_name,profile_pic',
                    'access_token' => $this->pageAccessToken,
                ]);

            // 🩹 ถ้า 400 — ลอง minimal fields (id+first_name+last_name อย่างเดียว)
            if (! $response->successful() && $response->status() === 400) {
                Log::info('FB getUserProfile: HTTP 400 — retry with minimal fields', [
                    'user_id' => $facebookUserId,
                    'first_attempt_body' => mb_substr($response->body(), 0, 300),
                ]);
                $response = Http::timeout(15)
                    ->get($this->graphUrl("/{$facebookUserId}"), [
                        'fields' => 'first_name,last_name',
                        'access_token' => $this->pageAccessToken,
                    ]);
            }

            if (! $response->successful()) {
                $httpStatus = $response->status();
                throw new Exception('FB Graph HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300));
            }

            // ✅ profile API ตอบได้ → ล้างตัวนับล้มติดกัน (ใช้ได้ทั้งเพจ ไม่ต้องพัก)
            Cache::forget($this->profileApiFailStreakKey());

            $profile = $response->json();

            // ⚠️ FB Graph API Privacy (2018+): field `name` บางครั้งไม่ return
            // แต่ `first_name` / `last_name` มักจะได้ → compose ให้ always มี `name` field
            if (empty($profile['name'])) {
                $composed = trim(
                    ($profile['first_name'] ?? '').' '.($profile['last_name'] ?? '')
                );
                if ($composed !== '') {
                    $profile['name'] = $composed;
                }
            }

            // 🪪 (2026-08-19) ได้ HTTP 200 แต่ไม่มีชื่อเลย (FB คืน object เปล่าตาม privacy)
            //   → ยังไม่ยอมแพ้ ไปถาม "กล่องข้อความ" ต่อ
            if (empty($profile['name'])) {
                $viaConv = $this->fetchNameViaConversations($facebookUserId);
                if ($viaConv) {
                    $profile['name'] = $viaConv['name'];
                    $profile['name_source'] = $viaConv['name_source'];
                }
            }

            // ถ้าได้ birthday มา → คำนวณอายุ
            if (! empty($profile['birthday'])) {
                try {
                    $birthDate = Carbon::parse($profile['birthday']);
                    $profile['age'] = $birthDate->age;
                    $profile['birth_date_formatted'] = $birthDate->format('Y-m-d');
                } catch (Exception $e) {
                    // birthday format อาจเป็นแค่ MM/DD
                }
            }

            Log::info('ดึงโปรไฟล์ผู้ใช้สำเร็จ', [
                'user_id' => $facebookUserId,
                'has_name' => ! empty($profile['name']),
                'has_first_name' => ! empty($profile['first_name']),
                'has_gender' => ! empty($profile['gender']),
                'has_birthday' => ! empty($profile['birthday']),
                'has_locale' => ! empty($profile['locale']),
            ]);

            // 💾 cache profile 24hr (เฉพาะตอนได้ name) — กัน HTTP roundtrip ทุก message
            if (! empty($profile['name'])) {
                Cache::put($cacheKey, $profile, now()->addHours(24));
            } else {
                Cache::put($missKey, true, now()->addHours(3));
            }

            return $profile;
        } catch (Exception $e) {
            // 🩹 (2026-05-08) เพิ่ม error body + token snippet ใน log — debug FB privacy/token issues
            //    เคสที่พบ: HTTP 400 ทุก call → เคส page token expired หรือ permission revoked
            Log::warning('ไม่สามารถดึงโปรไฟล์ผู้ใช้ได้', [
                'user_id' => $facebookUserId,
                'error' => SafeLog::exceptionMessage($e),
                'token_first_8' => mb_substr($this->pageAccessToken ?? '', 0, 8),
                'token_len' => strlen($this->pageAccessToken ?? ''),
                'hint' => 'HTTP 400 ที่ User Profile API = ข้อจำกัด "รายบัญชีลูกค้า" ฝั่ง Meta (privacy/region/บัญชีถูกจำกัด) — ไม่ใช่ token หมดอายุ ไม่ใช่ App Review และไม่บล็อกการส่ง DM. ยืนยันแล้ว prod 2026-08-19: token+เพจเดียวกัน resolve คนอื่นได้ปกติ 96% ⇒ ถ้าพังทุกคนค่อยสงสัย token/permission (ถ้าพังติดกันทั้งเพจ ระบบจะพักเองแล้ว log 🚦). กำลังลองต่อด้วย conversations API 👇',
            ]);

            // 🚦 นับเฉพาะ "Graph ตอบกลับว่าไม่ได้" — network timeout ไม่ใช่สัญญาณว่า API พัง
            if ($httpStatus !== null) {
                $this->recordProfileApiFailure($httpStatus, SafeLog::exceptionMessage($e));
            }

            // 🪪 (2026-08-19) ชั้นที่ 3 — ถาม "กล่องข้อความ" แทน "โปรไฟล์"
            //   จุดที่เคยยอมแพ้ตรงนี้ = ต้นเหตุบิลไม่มีชื่อลูกค้าสะสม 754 บิล / 653 คน (26 บิลจ่ายเงินแล้ว)
            return $this->resolveProfileViaConversations($facebookUserId, $cacheKey, $missKey);
        }
    }

    /**
     * 🪪 หาชื่อจากกล่องข้อความ แล้ว cache ผลแบบเดียวกับ profile API (hit 24 ชม. / miss 3 ชม.)
     */
    protected function resolveProfileViaConversations(string $facebookUserId, string $cacheKey, string $missKey): ?array
    {
        $viaConv = $this->fetchNameViaConversations($facebookUserId);
        if ($viaConv) {
            Log::info('✅ กู้ชื่อลูกค้าคืนได้จาก conversations API (profile API ปฏิเสธ/พักอยู่)', [
                'user_id' => $facebookUserId,
                'name_source' => $viaConv['name_source'],
            ]);
            Cache::put($cacheKey, $viaConv, now()->addHours(24));

            return $viaConv;
        }

        Cache::put($missKey, true, now()->addHours(3));

        return null;
    }

    protected function profileApiBreakerKey(): string
    {
        return 'fb_profile_api_breaker:'.(FortunePageContext::currentId() ?? 'default');
    }

    protected function profileApiFailStreakKey(): string
    {
        return 'fb_profile_api_fail_streak:'.(FortunePageContext::currentId() ?? 'default');
    }

    /**
     * 🚦 นับ profile API ล้มติดกัน — ครบเกณฑ์ = พักทั้งเพจ
     *
     * ตัวนับอยู่ได้นานกว่าช่วงพัก (STREAK_TTL > BREAKER) ⇒ พอพักครบแล้วลองใหม่ 1 ครั้ง
     * ถ้ายังล้มก็พักต่อทันที (= probe วันละครั้ง ไม่ใช่ยิงทิ้งอีก 20 ครั้ง)
     * สำเร็จครั้งเดียว = ล้างตัวนับ (ดู getUserProfile)
     */
    protected function recordProfileApiFailure(int $status, string $reason): void
    {
        $streakKey = $this->profileApiFailStreakKey();
        $streak = (int) Cache::get($streakKey, 0) + 1;
        Cache::put($streakKey, $streak, now()->addHours(self::PROFILE_API_STREAK_TTL_HOURS));

        if ($streak < self::PROFILE_API_BREAKER_THRESHOLD) {
            return;
        }

        $until = now()->addHours(self::PROFILE_API_BREAKER_HOURS);
        if (Cache::add($this->profileApiBreakerKey(), 1, $until)) {
            Log::warning('🚦 พักการดึงโปรไฟล์ลูกค้า (GET /{psid}) ทั้งเพจ — ล้มติดกัน ใช้ชื่อจากกล่องข้อความแทน', [
                'fail_streak' => $streak,
                'http_status' => $status,
                'reason' => mb_substr($reason, 0, 300),
                'พักถึง' => $until->toDateTimeString(),
                'fortune_page_id' => FortunePageContext::currentId(),
                'hint' => 'ล้มทุกคนแบบนี้ = ระดับแอป/เพจ ไม่ใช่รายคน — เช็ค Meta App Dashboard (สิทธิ์อ่านโปรไฟล์ผู้ใช้ / Business Asset User Profile Access)',
            ]);
        }
    }

    /**
     * 🪪 (2026-08-19) หาชื่อลูกค้าจาก "กล่องข้อความของเพจ" เมื่อ User Profile API ปฏิเสธ
     *
     * เคสต้นเรื่อง: บิล FTU-260819-Z4534 (reading 11244, PSID 27851436354454425)
     *   แอดมินเปิดบิลแล้วไม่เห็นชื่อลูกค้า เพราะ `facebook_user_name` ถูกบันทึกเป็นสตริง `"คุณ"`
     *   ต้นทาง: `GET /{PSID}?fields=first_name,last_name` → HTTP 400 GraphMethodException
     *   "Object with ID ... does not exist, cannot be loaded due to missing permissions"
     *
     * 🚨 กับดักที่เคยหลงทาง 2 รอบ — อย่าเชื่อว่า "ต้องขอ Advanced Access / App Review"
     *   token เดียวกัน เพจเดียวกัน resolve ชื่อคนอื่นได้ปกติ (prod 30 วัน: พัง 55 จาก 1,304 = 4.2%)
     *   ถ้าเป็นปัญหาระดับแอปจริง มันต้องพังทั้ง 1,304 ⇒ นี่คือข้อจำกัดรายบัญชีฝั่ง Meta
     *
     * ทางออกนี้ยิงจริงบน prod แล้ว: ผ่าน 7 ใน 8 คนที่ profile API ปฏิเสธ
     *   `GET /{page_id}/conversations?user_id={PSID}&fields=participants`
     *   ใช้ page token ตัวเดิม ไม่ต้องขอ permission เพิ่ม
     *
     * ⚠️ endpoint นี้ "แพงกว่า" profile API ในสายตา rate limit — เรียกเฉพาะตอน fallback เท่านั้น
     *   ห้ามย้ายมาเป็นทางหลัก และงาน backfill ต้อง throttle
     *
     * @return array{id:string,name:string,name_source:string}|null
     */
    public function fetchNameViaConversations(string $facebookUserId): ?array
    {
        $pageId = $this->settings->facebook_page_id ?? null;
        if (empty($pageId) || empty($this->pageAccessToken)) {
            return null;
        }

        try {
            $resp = Http::timeout(15)->get($this->graphUrl("/{$pageId}/conversations"), [
                'user_id' => $facebookUserId,
                'fields' => 'participants',
                'access_token' => $this->pageAccessToken,
            ]);

            if (! $resp->successful()) {
                Log::info('FB conversations fallback: หาชื่อไม่ได้เช่นกัน', [
                    'user_id' => $facebookUserId,
                    'page_id' => $pageId,
                    'status' => $resp->status(),
                    'body' => mb_substr($resp->body(), 0, 200),
                ]);

                return null;
            }

            // participants มี 2 คนเสมอ: ลูกค้า + เพจ
            // ⚠️ ห้าม match ด้วย index [0] — ลำดับไม่การันตี บางเธรดเพจมาก่อน = ได้ชื่อเพจแทนชื่อลูกค้า
            $singleOther = null;
            foreach ($resp->json('data', []) as $thread) {
                $others = [];
                foreach (($thread['participants']['data'] ?? []) as $p) {
                    $pid = (string) ($p['id'] ?? '');
                    $name = trim((string) ($p['name'] ?? ''));
                    if ($name === '' || $pid === (string) $pageId) {
                        continue;
                    }
                    if ($pid === $facebookUserId) {
                        return $this->conversationProfile($facebookUserId, $name, 'conversations');
                    }
                    $others[] = $name;
                }

                // เธรดที่ id ไม่ตรง PSID (เช่นได้ ASID จากคอมเมนต์มาแทน)
                // ใช้ได้ต่อเมื่อ "มีคู่สนทนาคนเดียวจริง ๆ" เท่านั้น — ไม่งั้นเสี่ยงใส่ชื่อผิดคนลงบิล
                if ($singleOther === null && count($others) === 1) {
                    $singleOther = $others[0];
                }
            }

            if ($singleOther !== null) {
                return $this->conversationProfile($facebookUserId, $singleOther, 'conversations_single');
            }
        } catch (Exception $e) {
            Log::info('FB conversations fallback exception: '.SafeLog::exceptionMessage($e), [
                'user_id' => $facebookUserId,
            ]);
        }

        return null;
    }

    /**
     * ปั้นผลลัพธ์จาก conversations ให้ "หน้าตาเหมือน profile จริง"
     *
     * ⚠️ ต้องมี first_name/last_name ด้วย ไม่ใช่แค่ name — ปลายทางหลายที่อ่าน first_name ก่อน
     *   (DailyHoroscopeModeTrait, FortuneAIService) ถ้าคืนแต่ name จะได้ทักว่า "คุณ" เหมือนเดิม
     *   ทั้งที่เรารู้ชื่อแล้ว — เสียของฟรี ๆ
     *
     * @return array{id:string,name:string,first_name:string,last_name:string,name_source:string}
     */
    protected function conversationProfile(string $facebookUserId, string $name, string $source): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2) ?: [];

        return [
            'id' => $facebookUserId,
            'name' => $name,
            'first_name' => $parts[0] ?? $name,
            'last_name' => $parts[1] ?? '',
            'name_source' => $source,
        ];
    }

    /**
     * ดึงโพสล่าสุดของผู้ใช้ (ถ้ามี permission)
     *
     * @param  int  $limit  จำนวนโพสที่ต้องการ
     */
    public function getUserPosts(string $facebookUserId, int $limit = 3): ?array
    {
        try {
            $response = Http::timeout(15)
                ->get($this->graphUrl("/{$facebookUserId}/posts"), [
                    'fields' => 'message,story,created_time',
                    'limit' => $limit,
                    'access_token' => $this->pageAccessToken,
                ])->throw();

            $data = $response->json();

            return $data['data'] ?? [];
        } catch (Exception $e) {
            Log::warning('ไม่สามารถดึงโพสของผู้ใช้ได้: '.SafeLog::exceptionMessage($e));

            return null;
        }
    }

    /**
     * ดึงรูปภาพจาก Messenger attachment
     *
     * 👍 (2026-09-27) ข้ามสติกเกอร์ — FB ส่งสติกเกอร์ (รวมปุ่มยกนิ้ว 👍) มาเป็น type=image + payload.sticker_id
     *   ถ้าคืน URL ของสติกเกอร์ ปลายทางจะมองเป็น "รูป" แล้ววิ่งเข้าเส้นสลิป
     *   เคสจริง FTU-260927-T0255: ลูกค้ากด 👍 ตอนบิลรอจ่าย → vision ปิด ตัวแยกรูปตอบ general_photo
     *   → บอทตอบ "ขอบคุณค่ะที่ส่งสลิปมาให้แม่หมอ" (ตอน vision เปิด ตัวแยกตอบ emoji_sticker → เงียบ)
     *   ⇒ รู้ได้จาก sticker_id ที่ FB บอกมาเอง ไม่ต้องใช้ AI ดูรูปเลย
     *
     * @param  array  $attachments  Facebook message attachments array
     * @return string|null URL ของรูปภาพ (สติกเกอร์ล้วน = null)
     */
    public function extractImageFromAttachments(array $attachments): ?string
    {
        foreach ($attachments as $attachment) {
            if (($attachment['type'] ?? '') !== 'image' || ! empty($attachment['payload']['sticker_id'])) {
                continue;
            }

            return $attachment['payload']['url'] ?? null;
        }

        return null;
    }

    // ============================================================
    // การแยกประเภทคำขอและข้อความ
    // ============================================================

    /**
     * ตรวจสอบว่าเป็นคำขอดูดวงเชิงลึกหรือไม่
     *
     * รูปแบบ: "ดูดวงละเอียด", "ดูดวงเชิงลึก", "ดูดวงแบบละเอียด", "ดูดวงdeep"
     */
    public function isDeepReadingRequest(string $message): bool
    {
        $trimmed = trim($message);

        return (bool) preg_match('/^ดูดวง(ละเอียด|เชิงลึก|แบบละเอียด|deep)/u', $trimmed);
    }

    /**
     * แยกคำถามจากข้อความ
     *
     * รูปแบบ: "ดูดวง เรื่องความรัก เรื่องการเงิน เรื่องสุขภาพ"
     * หรือ: "ดูดวงละเอียด เรื่องความรัก, เรื่องการเงิน"
     */
    public function parseQuestions(string $message): ?array
    {
        // ตรวจสอบว่าข้อความขึ้นต้นด้วย "ดูดวง" หรือไม่
        if (! preg_match('/^ดูดวง/u', trim($message))) {
            return null;
        }

        // ลบคำว่า "ดูดวง" พร้อมคำขยาย
        $text = preg_replace('/^ดูดวง(ละเอียด|เชิงลึก|แบบละเอียด|deep)?\s*/u', '', trim($message));

        // ถ้าไม่มีคำถาม ใช้คำถามเริ่มต้น
        $text = trim($text);
        if (empty($text)) {
            return ['ดูดวงทั่วไป ความรัก การเงิน การงาน สุขภาพ'];
        }

        // แยกคำถามตามเครื่องหมาย หรือ ขึ้นบรรทัดใหม่
        $questions = preg_split('/[\n,]/', $text);

        // กรองคำถามที่ว่าง
        $questions = array_filter(array_map('trim', $questions));

        // จำกัดไม่เกิน 5 คำถาม
        if (count($questions) > 5) {
            $questions = array_slice($questions, 0, 5);
        }

        return ! empty($questions) ? array_values($questions) : null;
    }

    /**
     * แยกวันเกิดจากข้อความผู้ใช้
     *
     * รองรับรูปแบบ:
     * - "เกิด 15 มกราคม 2540" / "เกิดวันที่ 15/01/2540"
     * - "วันเกิด 15-01-1997" / "วันเกิด 15 ม.ค. 40"
     * - "เกิด 15/1/40" / "เกิด 15/1/97"
     *
     * @param  string  $message  ข้อความจากผู้ใช้
     * @return string|null วันเกิดในรูปแบบ Y-m-d (ค.ศ.) หรือ null ถ้าไม่พบ
     */
    public function parseBirthDate(string $message): ?string
    {
        $thaiMonths = [
            'มกราคม' => 1, 'ม.ค.' => 1, 'มค' => 1,
            'กุมภาพันธ์' => 2, 'ก.พ.' => 2, 'กพ' => 2,
            'มีนาคม' => 3, 'มี.ค.' => 3, 'มีค' => 3,
            'เมษายน' => 4, 'เม.ย.' => 4, 'เมย' => 4,
            'พฤษภาคม' => 5, 'พ.ค.' => 5, 'พค' => 5,
            'มิถุนายน' => 6, 'มิ.ย.' => 6, 'มิย' => 6,
            'กรกฎาคม' => 7, 'ก.ค.' => 7, 'กค' => 7,
            'สิงหาคม' => 8, 'ส.ค.' => 8, 'สค' => 8,
            'กันยายน' => 9, 'ก.ย.' => 9, 'กย' => 9,
            'ตุลาคม' => 10, 'ต.ค.' => 10, 'ตค' => 10,
            'พฤศจิกายน' => 11, 'พ.ย.' => 11, 'พย' => 11,
            'ธันวาคม' => 12, 'ธ.ค.' => 12, 'ธค' => 12,
        ];

        // รูปแบบ: เกิด 15 มกราคม 2540
        $monthNames = implode('|', array_keys($thaiMonths));
        if (preg_match('/(?:เกิด|วันเกิด)(?:วันที่)?\s*(\d{1,2})\s*('.$monthNames.')\s*(\d{2,4})/u', $message, $matches)) {
            $day = (int) $matches[1];
            $month = $thaiMonths[$matches[2]] ?? null;
            $year = (int) $matches[3];

            if ($month) {
                return $this->normalizeBirthDate($day, $month, $year);
            }
        }

        // รูปแบบ: เกิด 15/01/2540 หรือ 15-01-2540
        if (preg_match('/(?:เกิด|วันเกิด)(?:วันที่)?\s*(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})/u', $message, $matches)) {
            $day = (int) $matches[1];
            $month = (int) $matches[2];
            $year = (int) $matches[3];

            return $this->normalizeBirthDate($day, $month, $year);
        }

        return null;
    }

    /**
     * แปลงวัน/เดือน/ปี เป็นรูปแบบ Y-m-d (ค.ศ.)
     *
     * @param  int  $day  วัน
     * @param  int  $month  เดือน (1-12)
     * @param  int  $year  ปี (พ.ศ. หรือ ค.ศ. แบบ 2 หรือ 4 หลัก)
     */
    protected function normalizeBirthDate(int $day, int $month, int $year): ?string
    {
        // 🇹🇭 (2026-08-02) ใช้ตัวกลางตัวเดียวกับ FortuneConversationService — พ.ศ. เป็นหลัก
        //   เดิมสำเนาของที่นี่ไม่มีด่านอายุขั้นต่ำ → "68" กลายเป็น พ.ศ.2568 = ทารก 1 ขวบ
        //   และ fallback ค.ศ. ใช้เกณฑ์ (> 50) คนละแบบกับอีกเส้น = ตอบไม่ตรงกัน
        $normalized = \App\Support\ThaiBirthYear::normalize($year);

        if ($normalized === null) {
            return null;
        }

        $year = $normalized;

        // ตรวจสอบความถูกต้อง
        if ($month < 1 || $month > 12 || $day < 1 || $day > 31 || $year < 1900 || $year > now()->year) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    // ============================================================
    // ตรวจสอบ Free Limit (Freemium)
    // ============================================================

    /**
     * ตรวจสอบว่าผู้ใช้ใช้งานครบจำนวนฟรี (พื้นฐาน) หรือยัง
     */
    public function checkFreeLimit(string $facebookUserId): array
    {
        $maxFree = $this->settings->max_free_readings;
        $todayCount = FortuneReading::countTodayReadings($facebookUserId);
        $remaining = max(0, $maxFree - $todayCount);

        return [
            'has_reached_limit' => $todayCount >= $maxFree,
            'today_count' => $todayCount,
            'max_free' => $maxFree,
            'remaining' => $remaining,
        ];
    }

    /**
     * ตรวจสอบว่าผู้ใช้ใช้งานครบจำนวนฟรี (เชิงลึก) หรือยัง
     *
     * ใช้ reading_type = 'deep' แทนการเดาจาก tokens_used
     */
    public function checkDeepFreeLimit(string $facebookUserId): array
    {
        $maxFreeDeep = $this->settings->free_deep_per_day ?? 1;
        $todayDeepCount = FortuneReading::countTodayDeepReadings($facebookUserId);
        $remaining = max(0, $maxFreeDeep - $todayDeepCount);

        return [
            'has_reached_limit' => $todayDeepCount >= $maxFreeDeep,
            'today_count' => $todayDeepCount,
            'max_free' => $maxFreeDeep,
            'remaining' => $remaining,
        ];
    }

    // ============================================================
    // ข้อความอัตโนมัติ
    // ============================================================

    /**
     * สร้างข้อความเมื่อครบจำนวนฟรี (พื้นฐาน)
     *
     * ใช้เทมเพลต limit_exceeded ถ้ามี มิฉะนั้นใช้ข้อความจาก settings
     *
     * @param  string|null  $userName  ชื่อผู้ใช้
     */
    public function getLimitExceededMessage(?string $userName = null): string
    {
        // ลองใช้เทมเพลตก่อน
        $template = FortuneResponseTemplate::getDefault('limit_exceeded');
        if ($template) {
            return $template->render([
                'user_name' => $userName ?? 'ท่าน',
                'max_free' => (string) ($this->settings->max_free_readings ?? 3),
                'remaining_free' => '0',
                'price' => (string) ($this->settings->reading_price ?? 0),
                'register_url' => url('/register'),
            ]);
        }

        // Fallback: ข้อความจาก settings
        $message = $this->settings->limit_exceeded_message ??
            "คุณได้ใช้งานครบจำนวนฟรีวันนี้แล้ว ({$this->settings->max_free_readings} ครั้ง)\n\n";

        if ($this->settings->reading_price > 0) {
            $message .= "💰 ราคาการทำนายต่อครั้ง: {$this->settings->reading_price} บาท\n\n";
        }

        // แนะนำดูดวงเชิงลึก (ถ้าเปิดใช้งาน)
        if ($this->settings->isDeepReadingEnabled()) {
            $message .= "🌟 หรือลอง 'ดูดวง' เพื่อรับคำทำนายเชิงลึก\n";
        }

        if ($this->settings->payment_qr_image) {
            $message .= "\n📸 โอนเงินผ่าน QR Code:\n";
            $message .= $this->settings->getPaymentQrUrl()."\n";
        }

        $message .= "\n📱 สมัครสมาชิกเพื่อใช้งานไม่จำกัด: ".url('/register');

        return $message;
    }

    /**
     * สร้างข้อความเมื่อครบจำนวนฟรีเชิงลึก
     *
     * ใช้เทมเพลต limit_exceeded ถ้ามี มิฉะนั้นใช้ข้อความ hardcoded
     *
     * @param  string|null  $userName  ชื่อผู้ใช้
     */
    public function getDeepLimitExceededMessage(?string $userName = null): string
    {
        // ลองใช้เทมเพลตก่อน
        $template = FortuneResponseTemplate::getDefault('limit_exceeded');
        if ($template) {
            return $template->render([
                'user_name' => $userName ?? 'ท่าน',
                'max_free' => (string) ($this->settings->free_deep_per_day ?? 1),
                'remaining_free' => '0',
                'price' => (string) ($this->settings->deep_reading_price ?? 0),
                'register_url' => url('/register'),
            ]);
        }

        // Fallback: ข้อความ hardcoded
        $message = "🌟 คุณได้ใช้สิทธิ์ดูดวงเชิงลึกฟรีวันนี้ครบแล้ว ({$this->settings->free_deep_per_day} ครั้ง)\n\n";

        if ($this->settings->deep_reading_price > 0) {
            $message .= "💰 ดูดวงเชิงลึกเพิ่ม: {$this->settings->deep_reading_price} บาท/ครั้ง\n\n";
        }

        if ($this->settings->isSubscriptionEnabled()) {
            $message .= $this->settings->getSubscriptionMessage();
        } else {
            if ($this->settings->payment_qr_image) {
                $message .= "📸 โอนเงินผ่าน QR Code:\n";
                $message .= $this->settings->getPaymentQrUrl()."\n\n";
            }
            $message .= '📱 ชำระเงิน/สมัครสมาชิก: '.url('/register');
        }

        return $message;
    }

    /**
     * ส่งข้อความต้อนรับจากเทมเพลต
     *
     * @param  string  $recipientId  Facebook User ID
     */
    public function sendWelcomeMessage(string $recipientId): bool
    {
        $template = FortuneResponseTemplate::getDefault('welcome');
        if ($template) {
            $message = $template->render([
                'max_free' => (string) ($this->settings->max_free_readings ?? 3),
            ]);

            // 🌙 (2026-05-23) Deep ปิด → strip "ดูดวงเชิงลึก" lines ที่อาจ hardcode ใน DB template
            //   default seeder body มี 2 บรรทัด: "🌟 พิมพ์: ดูดวงละเอียด..." + "🌟 ดูดวงเชิงลึกฟรีวันละ 1 ครั้ง"
            //   admin custom ได้ — runtime strip ปลอดภัยกว่า migrate DB
            if (! $this->settings->isDeepReadingEnabled()) {
                $message = preg_replace(
                    [
                        '/🌟 พิมพ์[^\n]*ดูดวงละเอียด[^\n]*\n(\s+เช่น:[^\n]*\n)?\n?/u',
                        '/🌟 ดูดวงเชิงลึก[^\n]*\n?/u',
                    ],
                    '',
                    $message
                );
            }

            // ส่งรูปส่วนหัว (ถ้ามี)
            if ($template->hasHeaderImage()) {
                $this->sendImage($recipientId, $template->header_image_url);
            }

            $result = $this->sendMessage($recipientId, $message);

            // ส่งรูปส่วนท้าย (ถ้ามี)
            if ($template->hasFooterImage()) {
                $this->sendImage($recipientId, $template->footer_image_url);
            }

            return $result;
        }

        // Fallback: ข้อความต้อนรับเดิม
        // กระชับเมื่อปิด free — ไม่แนะนำ "ดูดวง" (ซึ่งไม่มี basic flow ให้ใช้)
        $freeEnabled = $this->settings->isFreeReadingEnabled();
        if ($freeEnabled) {
            $welcomeText = "🔮 สวัสดี ยินดีต้อนรับสู่ระบบดูดวง!\n\n"
                ."พิมพ์: \"ดูดวง\" ตามด้วยคำถาม\n"
                .'🌟 หรือกดปุ่ม "ดูดวง" เพื่อเริ่มเลือกแพคเกจ';
        } else {
            $welcomeText = "🔮 สวัสดี ยินดีต้อนรับสู่ระบบดูดวง!\n\n"
                .'พิมพ์ "ดูดวง" เพื่อเริ่มค่ะ 🙏';
        }

        return $this->sendMessage($recipientId, $welcomeText);
    }

    /**
     * ส่งข้อความแจ้งชำระเงินจากเทมเพลต (พร้อมรูป QR Code)
     *
     * @param  string  $recipientId  Facebook User ID
     * @param  string|null  $userName  ชื่อผู้ใช้
     */
    public function sendPaymentMessage(string $recipientId, ?string $userName = null): bool
    {
        $template = FortuneResponseTemplate::getDefault('payment');
        if ($template) {
            $message = $template->render([
                'user_name' => $userName ?? 'ท่าน',
                'price' => (string) ($this->settings->reading_price ?? 0),
                'register_url' => url('/register'),
                'payment_url' => url('/payment'),
            ]);

            // ส่งรูปส่วนหัว (ถ้ามี)
            if ($template->hasHeaderImage()) {
                $this->sendImage($recipientId, $template->header_image_url);
            }

            $result = $this->sendMessage($recipientId, $message);

            // ส่งรูปส่วนท้าย เช่น QR Code (ถ้ามี)
            if ($template->hasFooterImage()) {
                $this->sendImage($recipientId, $template->footer_image_url);
            }

            return $result;
        }

        // Fallback: ส่ง QR Code จาก settings
        if ($this->settings->payment_qr_image) {
            $this->sendImage($recipientId, $this->settings->getPaymentQrUrl());
        }

        return $this->sendMessage($recipientId,
            "💰 กรุณาชำระเงินเพื่อใช้งานต่อ\n".
            '📱 สมัครสมาชิก: '.url('/register')
        );
    }

    /**
     * ส่งข้อความเมื่อเกิดข้อผิดพลาดจากเทมเพลต
     *
     * @param  string  $recipientId  Facebook User ID
     */
    public function sendErrorMessage(string $recipientId): bool
    {
        $template = FortuneResponseTemplate::getDefault('error');
        if ($template) {
            return $this->sendMessage($recipientId, $template->render());
        }

        return $this->sendMessage($recipientId,
            "😔 ขออภัย ขณะนี้ระบบมีปัญหา\n".
            "กรุณาลองใหม่อีกครั้งในอีกสักครู่\n".
            'พิมพ์ "ดูดวง" เพื่อลองใหม่'
        );
    }

    // ============================================================
    // ส่งคำทำนายกลับไปยังผู้ใช้
    // ============================================================

    /**
     * ส่งคำทำนายกลับไปยังผู้ใช้ (ใช้เทมเพลต + รูปภาพ)
     *
     * ลำดับการส่ง:
     * 1. รูปส่วนหัว (header_image_url) ถ้ามี
     * 2. รูปจากผู้ใช้ (user_image_url) ถ้ามี
     * 3. ข้อความคำทำนาย (render จากเทมเพลต)
     * 4. รูปคำทำนาย (reading_image_url) ถ้ามี
     * 5. รูปส่วนท้าย (footer_image_url เช่น QR Code) ถ้ามี
     *
     * @param  string  $response  คำทำนายจาก AI
     */
    public function sendFortuneTelling(FortuneReading $reading, string $response): bool
    {
        $recipientId = $reading->facebook_user_id;
        $readingType = $reading->reading_type ?? 'basic';

        // ดึงเทมเพลตตามประเภทคำทำนาย (basic/deep)
        $template = FortuneResponseTemplate::getDefault($readingType);

        // เตรียมข้อมูลสำหรับ placeholders
        $data = [
            'response' => $response,
            'user_name' => $reading->facebook_user_name ?? 'ท่าน',
            'date' => now()->format('d/m/Y'),
            'questions' => $reading->getQuestionsText(),
            'reading_type' => $reading->getReadingTypeLabel(),
            'reading_id' => (string) $reading->id,
            'rate_url' => url("/fortune/{$reading->id}/rate"),
            'register_url' => url('/register'),
            'payment_url' => url('/payment'),
            'remaining_free' => '0',
            'max_free' => (string) ($this->settings->max_free_readings ?? 3),
            'price' => (string) ($reading->isDeep()
                ? ($this->settings->deep_reading_price ?? 0)
                : ($this->settings->reading_price ?? 0)),
            'zodiac' => $reading->birth_date
                ? $this->getZodiacFromDate($reading->birth_date)
                : '',
            'birth_date' => $reading->birth_date
                ? $reading->birth_date->format('d/m/Y')
                : '',
        ];

        // render ข้อความจากเทมเพลต (หรือ fallback ถ้าไม่มีเทมเพลต)
        if ($template) {
            $message = $template->render($data);
        } else {
            $readingTypeLabel = $reading->isDeep() ? '🌟 คำทำนายเชิงลึก' : '🔮 คำทำนาย';
            $message = "{$readingTypeLabel}สำหรับคุณ\n\n{$response}\n\n";
            $message .= "---\n";
            $message .= 'ให้คะแนนความพึงพอใจ: '.url("/fortune/{$reading->id}/rate");
        }

        // 🌙 (2026-05-23) Deep ปิด → strip "ดูดวงเชิงลึก/ละเอียด" CTA ที่ hardcode ใน basic template
        //   default seeder body มี:
        //     '💡 ต้องการคำทำนายเชิงลึกละเอียดกว่านี้?'
        //     'พิมพ์: "ดูดวงละเอียด" เพื่อรับคำทำนายแบบเจาะลึก'
        //     '🌟 ดูดวงละเอียด → พิมพ์ "ดูดวงละเอียด"'
        //   admin custom ได้ — runtime strip ปลอดภัยกว่า migrate DB
        if (! $reading->isDeep() && ! $this->settings->isDeepReadingEnabled()) {
            $message = preg_replace(
                [
                    '/💡 ต้องการคำทำนายเชิงลึก[^\n]*\n/u',
                    '/พิมพ์[^\n]*ดูดวงละเอียด[^\n]*\n?/u',
                    '/🌟 ดูดวงละเอียด[^\n]*\n?/u',
                ],
                '',
                $message
            );
        }

        // 🌐 (2026-11-03) FB web-only — ห้ามดูดวงใน FB · ของที่จ่ายแล้วส่งให้จบ (DM เท่านั้น) + CTA เว็บ
        if ($this->webOnlyActiveFor($recipientId)) {
            return $this->sendFortuneTellingWebOnly($reading, $response, $message, $template);
        }

        // 1. ส่งรูปส่วนหัว (header image) ถ้ามี
        if ($template && $template->hasHeaderImage()) {
            $this->sendImage($recipientId, $template->header_image_url);
        }

        // 2. ส่งรูปจากผู้ใช้ (user image) ถ้ามี
        if ($reading->hasUserImage()) {
            $this->sendImage($recipientId, $reading->user_image_url);
        }

        // 3. ส่งข้อความคำทำนาย
        // 🔕 (2026-11-22) ตอบใต้คอมเมนต์ปิดอยู่ → ส่งทาง DM แทน (ไม่ให้คำทำนายหายไปกับ call ที่ถูกปิด)
        if ($this->settings->respond_in_comment
            && $this->settings->isPublicCommentReplyEnabled()
            && $reading->facebook_comment_id) {
            $this->replyToComment($reading->facebook_comment_id, $message);
        } else {
            $this->sendMessage($recipientId, $message);
        }

        // 4. ส่งรูปคำทำนาย (reading image) ถ้ามี
        if ($reading->hasReadingImage()) {
            $this->sendImage($recipientId, $reading->reading_image_url);
        }

        // 5. ส่งรูปส่วนท้าย (footer image เช่น QR Code) ถ้ามี
        if ($template && $template->hasFooterImage()) {
            $this->sendImage($recipientId, $template->footer_image_url);
        }

        return true;
    }

    /**
     * 🌐 (2026-11-03) sendFortuneTelling ใต้ FB web-only
     *
     * - บิลที่ยังไม่จ่าย (ดูดวงฟรีจากคอมเมนต์ "ดูดวง ...") → **ไม่ส่งคำทำนายบน FB** (คืน false + critical)
     *   ด่านหลักอยู่ที่ต้นทาง (ไม่ dispatch / ProcessFortuneTelling เช็คธงซ้ำ) — ตรงนี้กันงานที่ค้างคิวหลุดมา
     * - บิลที่จ่ายแล้ว → ส่งให้จบ แต่:
     *     · ไม่ตอบใต้คอมเมนต์สาธารณะ (ส่ง DM แทน)
     *     · ตัดบรรทัดชวน 'พิมพ์ ดูดวงละเอียด' / สมัครสมาชิก / ลิงก์จ่ายเงิน / ราคา ที่มาจากเทมเพลต
     *       (บรรทัดที่เป็นเนื้อคำทำนายของ AI ไม่แตะ — เนื้อดวงอาจมีคำว่า "โอนเงิน" ได้)
     *     · ปิดท้ายด้วย CTA ห้องแม่หมอ
     *     · ไม่ส่งรูปท้าย (footer = QR Code ตามคอมเมนต์เดิม)
     */
    protected function sendFortuneTellingWebOnly(
        FortuneReading $reading,
        string $response,
        string $message,
        ?FortuneResponseTemplate $template
    ): bool {
        $recipientId = (string) $reading->facebook_user_id;

        if (! $reading->is_paid) {
            Log::critical('🌐 FB web-only: ปฏิเสธส่งคำทำนายที่ยังไม่จ่ายบน FB (sendFortuneTelling) — ต้นทางต้องไม่ dispatch', [
                'reading_id' => $reading->id,
                'recipient' => $recipientId,
                'comment_id' => $reading->facebook_comment_id,
            ]);

            return false;
        }

        $message = $this->stripWebOnlyTemplateCta($message, $response);
        $message = rtrim($message)."\n\n".self::WEB_ONLY_PAID_CLOSING_CTA;

        return $this->asPaidDelivery(function () use ($reading, $recipientId, $message, $template) {
            if ($template && $template->hasHeaderImage()) {
                $this->sendImage($recipientId, $template->header_image_url);
            }

            if ($reading->hasUserImage()) {
                $this->sendImage($recipientId, $reading->user_image_url);
            }

            $sent = $this->sendMessage($recipientId, $message);

            if ($reading->hasReadingImage()) {
                $this->sendImage($recipientId, $reading->reading_image_url);
            }

            return $sent;
        });
    }

    /**
     * 🌐 ตัดบรรทัดชวน/ขาย/ราคาที่มาจาก "เทมเพลต" — บรรทัดที่อยู่ในคำตอบ AI เก็บไว้ทุกบรรทัด
     *
     * @param  string  $message  ข้อความที่ render จากเทมเพลตแล้ว
     * @param  string  $response  คำตอบ AI ดิบ (แหล่งของบรรทัดที่ห้ามแตะ)
     */
    public function stripWebOnlyTemplateCta(string $message, string $response): string
    {
        $aiLines = [];
        foreach (preg_split('/\R/u', $response) ?: [] as $line) {
            $t = trim($line);
            if ($t !== '') {
                $aiLines[$t] = true;
            }
        }

        $ctaPattern = '/ดูดวงละเอียด|ดูดวงเชิงลึก|คำทำนายเชิงลึก|พิมพ์[^\n]*ดูดวง|สมัครสมาชิก|\/register|\/payment|ดูดวงอีกครั้ง/u';

        $kept = [];
        foreach (preg_split('/\R/u', $message) ?: [] as $line) {
            $t = trim($line);
            if ($t !== '' && ! isset($aiLines[$t])
                && (preg_match($ctaPattern, $t) === 1 || self::containsMoneyText($t) || self::containsPriceText($t))) {
                continue;
            }
            $kept[] = $line;
        }

        // ตัดบรรทัดว่างซ้อนที่เหลือจากการตัด
        return trim(preg_replace("/\n{3,}/u", "\n\n", implode("\n", $kept)));
    }

    // ============================================================
    // Webhook Security
    // ============================================================

    /**
     * ตรวจสอบ webhook signature จาก Facebook
     *
     * Facebook ส่ง X-Hub-Signature-256 header สำหรับ verify payload
     *
     * @param  string  $payload  Raw request body
     * @param  string  $signature  X-Hub-Signature-256 header value
     */
    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        $appSecret = $this->settings->facebook_app_secret;

        if (empty($appSecret) || empty($signature)) {
            // ⚠️ Production: ต้องมี app_secret → ปฏิเสธ request ถ้าไม่มี
            if (app()->environment('production')) {
                Log::error('❌ Webhook signature verification FAILED: missing app_secret or signature ใน production', [
                    'has_app_secret' => ! empty($appSecret),
                    'has_signature' => ! empty($signature),
                ]);

                return false;
            }

            // Dev/Local: อนุญาตผ่านเพื่อความสะดวกในการพัฒนา
            Log::warning('⚠️ Webhook signature verification skipped (dev mode): missing app_secret or signature');

            return true;
        }

        // Facebook ส่ง format: "sha256=xxxxx"
        if (! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        $expectedHash = hash_hmac('sha256', $payload, $appSecret);
        $receivedHash = substr($signature, 7); // ตัด "sha256=" ออก

        return hash_equals($expectedHash, $receivedHash);
    }

    // ============================================================
    // Helper Methods
    // ============================================================

    /**
     * แบ่งข้อความยาวเป็นหลาย chunks (Messenger จำกัด 2000 ตัวอักษร)
     *
     * แบ่งที่จุดสิ้นสุดบรรทัดใกล้สุดเพื่อไม่ให้ข้อความขาดกลาง
     *
     * @param  string  $message  ข้อความทั้งหมด
     * @return array chunks ของข้อความ
     */
    public function splitLongMessage(string $message): array
    {
        $maxLength = self::MAX_MESSAGE_LENGTH;

        if (mb_strlen($message) <= $maxLength) {
            return [$message];
        }

        $chunks = [];
        $remaining = $message;

        while (mb_strlen($remaining) > 0) {
            if (mb_strlen($remaining) <= $maxLength) {
                $chunks[] = $remaining;
                break;
            }

            // หาตำแหน่งขึ้นบรรทัดใหม่ที่ใกล้ที่สุดก่อน limit
            $cutPosition = $maxLength;
            $segment = mb_substr($remaining, 0, $maxLength);

            // หาตำแหน่ง newline สุดท้ายในส่วนที่จะตัด
            $lastNewline = mb_strrpos($segment, "\n");
            if ($lastNewline !== false && $lastNewline > ($maxLength * 0.5)) {
                $cutPosition = $lastNewline + 1;
            }

            $chunks[] = trim(mb_substr($remaining, 0, $cutPosition));
            $remaining = trim(mb_substr($remaining, $cutPosition));
        }

        return $chunks;
    }

    /**
     * คำนวณราศีจากวันเกิด
     *
     * @param  Carbon  $date
     * @return string ชื่อราศี
     */
    protected function getZodiacFromDate($date): string
    {
        $month = $date->month;
        $day = $date->day;

        $signs = [
            ['name' => 'มังกร (Capricorn)', 'end_month' => 1, 'end_day' => 19],
            ['name' => 'กุมภ์ (Aquarius)', 'end_month' => 2, 'end_day' => 18],
            ['name' => 'มีน (Pisces)', 'end_month' => 3, 'end_day' => 20],
            ['name' => 'เมษ (Aries)', 'end_month' => 4, 'end_day' => 19],
            ['name' => 'พฤษภ (Taurus)', 'end_month' => 5, 'end_day' => 20],
            ['name' => 'เมถุน (Gemini)', 'end_month' => 6, 'end_day' => 20],
            ['name' => 'กรกฎ (Cancer)', 'end_month' => 7, 'end_day' => 22],
            ['name' => 'สิงห์ (Leo)', 'end_month' => 8, 'end_day' => 22],
            ['name' => 'กันย์ (Virgo)', 'end_month' => 9, 'end_day' => 22],
            ['name' => 'ตุลย์ (Libra)', 'end_month' => 10, 'end_day' => 22],
            ['name' => 'พิจิก (Scorpio)', 'end_month' => 11, 'end_day' => 21],
            ['name' => 'ธนู (Sagittarius)', 'end_month' => 12, 'end_day' => 21],
        ];

        foreach ($signs as $sign) {
            if ($month === $sign['end_month'] && $day <= $sign['end_day']) {
                return $sign['name'];
            }
            if ($month < $sign['end_month']) {
                return $sign['name'];
            }
        }

        return 'มังกร (Capricorn)';
    }

    /**
     * 🚫 (2026-05-30) Block user ออกจาก Facebook Page
     *
     * ใช้ Graph API: POST /{page-id}/blocked?psid={psid}
     * ผล: user ส่ง DM ไม่ได้ + คอมเมนต์/โพสบนเพจไม่ได้ (block ระดับเพจจริง)
     *
     * ⚠️ ต้องมี permission pages_manage_metadata บน page token (ไม่งั้น error 283)
     *
     * @param  string  $psid  Page-Scoped User ID (sender id จาก webhook)
     * @return bool true = block สำเร็จ
     */
    public function blockPageUser(string $psid): bool
    {
        $this->lastFetchError = null;
        $pageId = $this->settings->facebook_page_id ?? null;

        if (empty($pageId) || empty($this->pageAccessToken)) {
            $this->lastFetchError = 'ไม่พบ facebook_page_id หรือ page_token';

            return false;
        }

        try {
            $resp = Http::timeout(20)->post($this->graphUrl("/{$pageId}/blocked"), [
                'psid' => $psid,
                'access_token' => $this->pageAccessToken,
            ]);

            if (! $resp->successful()) {
                $this->lastFetchError = 'HTTP '.$resp->status().' | code='.$resp->json('error.code')
                    .' | '.($resp->json('error.message') ?? 'unknown');
                Log::warning('🚫 blockPageUser ล้มเหลว', [
                    'psid' => $psid,
                    'status' => $resp->status(),
                    'error' => $resp->json('error'),
                ]);

                return false;
            }

            $json = $resp->json();
            $ok = $this->pageBlockConfirmed($json);
            if (! $ok) {
                $this->lastFetchError = 'Facebook ไม่ยืนยันการบล็อกผู้ใช้';
            }

            Log::info('🚫 blockPageUser', ['psid' => $psid, 'ok' => $ok, 'resp' => $json]);

            return $ok;
        } catch (Exception $e) {
            $this->lastFetchError = 'Exception: '.SafeLog::exceptionMessage($e);
            Log::warning('🚫 blockPageUser exception: '.SafeLog::exceptionMessage($e), ['psid' => $psid]);

            return false;
        }
    }

    /**
     * ✨ (2026-05-30) ปลด block user ออกจาก Facebook Page
     *
     * Graph API: DELETE /{page-id}/blocked?psid={psid}
     *
     * @param  string  $psid  Page-Scoped User ID
     * @return bool true = ปลด block สำเร็จ
     */
    public function unblockPageUser(string $psid): bool
    {
        $this->lastFetchError = null;
        $pageId = $this->settings->facebook_page_id ?? null;

        if (empty($pageId) || empty($this->pageAccessToken)) {
            $this->lastFetchError = 'ไม่พบ facebook_page_id หรือ page_token';

            return false;
        }

        try {
            $resp = Http::timeout(20)->delete($this->graphUrl("/{$pageId}/blocked"), [
                'psid' => $psid,
                'access_token' => $this->pageAccessToken,
            ]);

            if (! $resp->successful()) {
                $this->lastFetchError = 'HTTP '.$resp->status().' | code='.$resp->json('error.code')
                    .' | '.($resp->json('error.message') ?? 'unknown');

                return false;
            }

            $json = $resp->json();
            $ok = $this->pageBlockConfirmed($json);
            if (! $ok) {
                $this->lastFetchError = 'Facebook ไม่ยืนยันการปลดบล็อกผู้ใช้';
            }

            Log::info('✨ unblockPageUser', ['psid' => $psid, 'ok' => $ok, 'resp' => $json]);

            return $ok;
        } catch (Exception $e) {
            $this->lastFetchError = 'Exception: '.SafeLog::exceptionMessage($e);

            return false;
        }
    }

    /**
     * อ่านผล Graph API ของ /{page-id}/blocked
     *
     * 🩹 (2026-10-31) Facebook ตอบ {"<id>": true} โดย <id> เป็นคนละเลขกับ PSID ที่เราส่งไป
     *   โค้ดเดิมเทียบคีย์กับ PSID จึงถือว่าล้มทั้งที่บล็อกสำเร็จ แล้วลองซ้ำ 2,203 ครั้งใน 9 ชม.
     *   จนเพจโดน code 368 ⇒ ดูแค่ว่าในคำตอบมีค่า true หรือไม่ ห้ามอิงคีย์
     */
    private function pageBlockConfirmed(mixed $json): bool
    {
        return $json === true
            || (is_array($json) && ! isset($json['error']) && in_array(true, $json, true));
    }

    /**
     * สร้าง Graph API URL
     *
     * @param  string  $path  API path (เช่น /me/messages)
     */
    protected function graphUrl(string $path): string
    {
        return FacebookGraphApi::url($path);
    }

    // ============================================================
    // Messenger Profile Setup
    // ============================================================

    /**
     * ตั้งค่า Messenger Profile (Get Started button และ Persistent Menu)
     *
     * เรียกใช้ครั้งเดียวหลังจากตั้งค่า Facebook Page เสร็จ
     * สามารถเรียกผ่าน admin panel หรือ artisan command
     *
     * @return array ผลลัพธ์การตั้งค่า ['success' => bool, 'message' => string]
     */
    public function setupMessengerProfile(): array
    {
        if (empty($this->pageAccessToken)) {
            return [
                'success' => false,
                'message' => 'ไม่พบ Page Access Token',
            ];
        }

        try {
            // ตั้งค่า Get Started + Greeting + Persistent Menu + Ice Breakers
            $response = Http::post($this->graphUrl('/me/messenger_profile'), [
                'access_token' => $this->pageAccessToken,

                // Get Started button - ส่ง payload GET_STARTED เมื่อผู้ใช้กด
                'get_started' => [
                    'payload' => 'GET_STARTED',
                ],

                // Greeting text - แสดงก่อนผู้ใช้ส่งข้อความแรก
                'greeting' => [
                    [
                        'locale' => 'default',
                        // 🌐 (2026-11-03) FB web-only → ข้อความชวนเข้าห้องแม่หมอ (ไม่มี 'ระบบหลักล้าน')
                        'text' => $this->buildGreetingText(),
                    ],
                ],

                // ✨ Ice Breakers — 4 คำถามให้ลูกค้าใหม่กดเลือกตอนเปิดแชท
                'ice_breakers' => [
                    [
                        'locale' => 'default',
                        'call_to_actions' => $this->buildIceBreakerActions(),
                    ],
                ],

                // Persistent Menu - เมนูถาวรที่แสดงตลอดเวลา (ปุ่มลัดในแชท)
                // Facebook จำกัดสูงสุด 3 top-level items
                'persistent_menu' => [
                    [
                        'locale' => 'default',
                        'composer_input_disabled' => false, // อนุญาตให้พิมพ์ข้อความได้
                        'call_to_actions' => $this->buildPersistentMenuActions(),
                    ],
                ],
            ]);

            if ($response->successful()) {
                Log::info('✅ Messenger Profile setup successful', [
                    'response' => $response->json(),
                ]);

                return [
                    'success' => true,
                    'message' => 'ตั้งค่า Messenger Profile สำเร็จ (Get Started button + Persistent Menu)',
                    'data' => $response->json(),
                ];
            }

            $error = $response->json('error', []);
            Log::error('❌ Messenger Profile setup failed', [
                'response' => $response->json(),
            ]);

            return [
                'success' => false,
                'message' => 'ตั้งค่าไม่สำเร็จ: '.($error['message'] ?? 'Unknown error'),
                'data' => $response->json(),
            ];

        } catch (Exception $e) {
            Log::error('Messenger Profile setup error: '.SafeLog::exceptionMessage($e));

            return [
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด: '.SafeLog::exceptionMessage($e),
            ];
        }
    }

    /**
     * สร้างรายการเมนูสำหรับ Persistent Menu (เมนูถาวรล่างซ้ายของแชท)
     *
     * โครงสร้างตาม spec ของ user (2026-04-27):
     * 1. 📝 สมัครสมาชิก → URL ไป Facebook OAuth ของ thaiprompt
     * 2. 💎 ดูดวงละเอียด → postback เริ่ม deep reading flow
     * 3. 🔍 รู้จักเรา → postback อธิบายศาสตร์ + ติดต่อ xman studio
     *    (มี submenu: ชวนเพื่อน + เพิ่มเพื่อน LINE ถ้ามี)
     *
     * Facebook จำกัด 3 top-level items + nested ได้
     *
     * @return array call_to_actions
     */
    protected function buildPersistentMenuActions(): array
    {
        // 🌐 (2026-11-03) FB web-only → เมนูแบบเว็บ (ไม่มีราคา / ไม่มี /auth/facebook)
        if ($this->messengerProfileIsWebOnly()) {
            return $this->buildWebPersistentMenuActions();
        }

        $appUrl = rtrim(config('app.url', 'https://main.thaiprompt.online'), '/');

        // ❌ Note: nested submenu สร้าง "Invalid button type" จาก FB API
        // → ใช้ flat menu 3 items เท่านั้น (FB max 3 top-level)
        // → ปุ่ม "ชวนเพื่อน" / "LINE" ทำได้ผ่าน Ice Breakers แทน
        return [
            // 1️⃣ สมัครสมาชิก → URL ไป FB OAuth
            [
                'type' => 'web_url',
                'title' => '📝 สมัครสมาชิก',
                'url' => $appUrl.'/auth/facebook',
            ],
            // 2️⃣ ดูดวงละเอียด → postback เริ่ม flow
            [
                'type' => 'postback',
                'title' => '💎 ดูดวง',
                'payload' => 'MENU_DEEP_FORTUNE',
            ],
            // 3️⃣ รู้จักเรา → postback แสดงข้อมูลศาสตร์ + xman studio + ปุ่มต่างๆ
            [
                'type' => 'postback',
                'title' => '🔍 รู้จักเรา',
                'payload' => 'MENU_ABOUT_US',
            ],
        ];
    }

    /**
     * 🚫 Deprecated nested submenu (เก็บไว้เผื่อ reuse — แต่ไม่ใช้แล้ว)
     */
    protected function _buildPersistentMenuActions_OLD(): array
    {
        $appUrl = rtrim(config('app.url', 'https://main.thaiprompt.online'), '/');

        // Submenu ของ "🔍 รู้จักเรา"
        $aboutSubmenu = [
            [
                'type' => 'postback',
                'title' => '✨ ศาสตร์ที่เราใช้',
                'payload' => 'MENU_ABOUT_US',
            ],
            [
                'type' => 'postback',
                'title' => '👥 ชวนเพื่อน รับรายได้',
                'payload' => 'MENU_REFERRAL',
            ],
        ];

        // เพิ่ม LINE ใน submenu ถ้ามีการตั้งค่า
        $basicId = $this->settings->line_bot_basic_id ?? null;
        if (! empty($basicId)) {
            if (! str_starts_with($basicId, '@')) {
                $basicId = '@'.$basicId;
            }
            $aboutSubmenu[] = [
                'type' => 'web_url',
                'title' => '💚 เพิ่มเพื่อน LINE',
                'url' => 'https://line.me/R/ti/p/'.$basicId,
            ];
        }

        return [
            // 1️⃣ สมัครสมาชิก → ไป FB OAuth (auto-login + redirect ไป wallet)
            [
                'type' => 'web_url',
                'title' => '📝 สมัครสมาชิก',
                'url' => $appUrl.'/auth/facebook',
                'webview_height_ratio' => 'full',
            ],

            // 2️⃣ ดูดวงละเอียด → เริ่ม flow
            [
                'type' => 'postback',
                'title' => '💎 ดูดวง',
                'payload' => 'MENU_DEEP_FORTUNE',
            ],

            // 3️⃣ รู้จักเรา (มี submenu)
            [
                'type' => 'nested',
                'title' => '🔍 รู้จักเรา',
                'call_to_actions' => $aboutSubmenu,
            ],
        ];
    }

    /**
     * สร้าง Ice Breakers — 4 คำถามให้ลูกค้าใหม่กดเลือกตอนเปิดแชท
     *
     * ปรากฏก่อนลูกค้าพิมพ์ข้อความแรก ทำให้ลูกค้าใหม่เริ่ม flow ได้ง่าย
     * Facebook รองรับสูงสุด 4 questions
     *
     * @return array call_to_actions สำหรับ ice_breakers
     */
    protected function buildIceBreakerActions(): array
    {
        // 🌐 (2026-11-03) FB web-only → ice breaker แบบเว็บ (ตัด 'รับรายได้' / 'ดูดวงเชิงลึก')
        if ($this->messengerProfileIsWebOnly()) {
            return $this->buildWebIceBreakerActions();
        }

        // ⚠️ Facebook จำกัด 4 ice breakers ต่อ persona — เกินจะ reject ทั้งชุด
        // 🌐 (2026-05-03) ใช้ "MENU_REFERRAL" + ไม่เพิ่ม language picker ตรงนี้
        //    เหตุผล: auto-detect ทำงานเป็น default แล้ว, manual picker ใช้ผ่าน
        //    chat command "Lao"/"ลาว"/"ไทย" หรือ postback LANG_TH/LANG_LO จากที่อื่น
        return [
            [
                'question' => '🔮 อยากดูดวงเชิงลึกแม่นๆ',
                'payload' => 'MENU_DEEP_FORTUNE',
            ],
            [
                'question' => '📝 สมัครสมาชิกเพื่อดูดวง+รับรายได้',
                'payload' => 'ICEBREAKER_REGISTER',
            ],
            [
                'question' => '✨ รู้จักเรา / ศาสตร์ที่ใช้ทำนาย',
                'payload' => 'MENU_ABOUT_US',
            ],
            [
                'question' => '🌐 ภาษา / ພາສາ / Language',
                'payload' => 'LANG_PICKER',
            ],
        ];
    }

    /**
     * 🌐 (2026-11-03) โปรไฟล์ Messenger ต้องเป็นแบบเว็บไหม
     *
     * เมนูถาวรเป็นของ "เพจ" ไม่ใช่ของคน → ใช้ธงแถวกลาง (fbWebOnly) ไม่ต้องมีผู้รับ
     * อ่านธงไม่ได้ = ถือว่าเปิด (fail-closed — เมนูแบบเว็บไม่มีราคา ปลอดภัยกว่าเสมอ)
     *
     * ⚠️ เมนูถาวรค้างอยู่ฝั่ง FB จนกว่าจะ setup ใหม่ ⇒ สลับธงแล้วต้องรัน
     *    `php artisan fortune:setup-messenger-profile` ใหม่ทุกเพจสาขา
     */
    protected function messengerProfileIsWebOnly(): bool
    {
        try {
            return $this->webOnlyPolicy()->fbWebOnly();
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * 🌐 ข้อความทักทาย (greeting) ก่อนลูกค้าพิมพ์ข้อความแรก
     */
    protected function buildGreetingText(): string
    {
        if ($this->messengerProfileIsWebOnly()) {
            return "🌙 สวัสดีค่ะ แม่หมอจันทรายินดีต้อนรับนะคะ\n\n"
                ."เรื่องไหนที่ค้างอยู่ในใจ แม่หมอเปิดห้องส่วนตัวรอไว้แล้ว คุยกันได้ยาว ๆ เงียบ ๆ สองคนค่ะ\n\n"
                .'แตะ 🌙 เข้าห้องดูดวง ได้เลยนะคะ ✨';
        }

        return "🔮 ยินดีต้อนรับสู่ \"แม่หมอจันทรา\"\n\nหมอดูเชี่ยวชาญโหราศาสตร์ไทย-สากล ทำนายแม่นยำด้วยระบบหลักล้าน 💎\n\nกดปุ่มด้านล่างเพื่อเริ่มได้เลย ✨";
    }

    /**
     * 🌐 เมนูถาวรแบบเว็บ — ใช้ postback WEB_ROOM (ไม่ใช่ web_url)
     *
     * เหตุผล: เมนูถาวรเป็นของทั้งเพจ ใส่ magic link ต่อคนไม่ได้ ⇒ กดแล้วได้ postback พร้อม PSID จริง
     * แล้วฝั่ง webhook ตอบด้วยกล่องที่มีลิงก์ของคนนั้น (ออกใหม่ทุกครั้งที่กด)
     * และเลิกใช้ "📝 สมัครสมาชิก → /auth/facebook" — สมัครผ่าน OAuth = ได้บัญชีที่สองแยกจาก PSID
     * (ตัวตนแตก ⇒ สายงาน MLM แตก)
     *
     * @return array call_to_actions
     */
    protected function buildWebPersistentMenuActions(): array
    {
        return [
            [
                'type' => 'postback',
                'title' => '🌙 เข้าห้องดูดวง',
                'payload' => self::WEB_ROOM_PAYLOAD,
            ],
            [
                'type' => 'postback',
                'title' => '🔍 รู้จักเรา',
                'payload' => 'MENU_ABOUT_US',
            ],
        ];
    }

    /**
     * 🌐 ice breakers แบบเว็บ — คำถามที่จะดูดวงพาเข้า WEB_ROOM ทั้งหมด (FB จำกัด 4 ข้อ)
     *
     * @return array call_to_actions สำหรับ ice_breakers
     */
    protected function buildWebIceBreakerActions(): array
    {
        return [
            [
                'question' => '🌙 อยากให้แม่หมอเปิดไพ่ให้',
                'payload' => self::WEB_ROOM_PAYLOAD,
            ],
            [
                'question' => '💜 มีเรื่องค้างใจ อยากปรึกษาแม่หมอ',
                'payload' => self::WEB_ROOM_PAYLOAD,
            ],
            [
                'question' => '✨ รู้จักแม่หมอจันทรา / ศาสตร์ที่ใช้',
                'payload' => 'MENU_ABOUT_US',
            ],
            [
                'question' => '🌐 ภาษา / ພາສາ / Language',
                'payload' => 'LANG_PICKER',
            ],
        ];
    }

    /**
     * ลบ Messenger Profile settings ทั้งหมด
     *
     * @return array ผลลัพธ์การลบ
     */
    public function deleteMessengerProfile(): array
    {
        if (empty($this->pageAccessToken)) {
            return [
                'success' => false,
                'message' => 'ไม่พบ Page Access Token',
            ];
        }

        try {
            $response = Http::delete($this->graphUrl('/me/messenger_profile'), [
                'access_token' => $this->pageAccessToken,
                'fields' => ['get_started', 'greeting', 'persistent_menu'],
            ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'ลบ Messenger Profile สำเร็จ',
                ];
            }

            return [
                'success' => false,
                'message' => 'ลบไม่สำเร็จ: '.($response->json('error.message') ?? 'Unknown error'),
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด: '.SafeLog::exceptionMessage($e),
            ];
        }
    }

    /**
     * ดึงค่า Messenger Profile ปัจจุบัน
     *
     * @return array ค่า profile ปัจจุบัน
     */
    public function getMessengerProfile(): array
    {
        if (empty($this->pageAccessToken)) {
            return [
                'success' => false,
                'message' => 'ไม่พบ Page Access Token',
            ];
        }

        try {
            $response = Http::get($this->graphUrl('/me/messenger_profile'), [
                'access_token' => $this->pageAccessToken,
                'fields' => 'get_started,greeting,persistent_menu',
            ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json('data', []),
                ];
            }

            return [
                'success' => false,
                'message' => 'ดึงข้อมูลไม่สำเร็จ: '.($response->json('error.message') ?? 'Unknown error'),
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด: '.SafeLog::exceptionMessage($e),
            ];
        }
    }

    // ============================================================
    // Facebook Messenger Templates: Button, Generic, Quick Replies
    // ============================================================

    /**
     * ส่ง Button Template (ข้อความ + ปุ่ม สูงสุด 3 ปุ่ม)
     *
     * ใช้สำหรับ: upsell, payment, check remaining, welcome
     * ข้อจำกัด Facebook: text สูงสุด 640 chars, สูงสุด 3 ปุ่ม
     *
     * @param  string  $recipientId  Facebook User ID
     * @param  array  $templatePayload  payload จาก FacebookRichMessageService
     * @param  array  $options  ตัวเลือกเพิ่มเติม (messaging_type, from_admin)
     * @return bool สำเร็จหรือไม่
     */
    // 🗑️ (2026-09-01) ลบ sendFollowPagePromptToUser — ถูก kill-switch (return false) ตั้งแต่
    //   2026-05-08 ("เอาออกไปก่อน ไม่ต้องปรากฎ") โค้ด 70+ บรรทัดหลัง return เป็น unreachable
    //   มาตลอด + ขัดกฎห้ามขอ engagement ในคำตอบบอท — call site ทั้งหมดถูกลบพร้อมกันแล้ว
    //   (ถ้าจะฟื้นในอนาคต ดู git history commit นี้ + tracking routes fortune.track.fb-follow/fb-group)

    /**
     * 🌟 (2026-05-04) ส่งกล่องเชิญเข้ากลุ่ม Facebook
     *
     * - Gated โดย settings.fortune_group_invite_enabled + fortune_group_url
     * - Cache cooldown 7 วัน/user (กันสแปม) — key: fb:group_invite_sent:{psid}
     * - non-blocking — ถ้า fail ไม่กระทบ flow หลัก
     *
     * @param  string  $recipientId  Facebook PSID
     * @return bool true = ส่งสำเร็จ + mark cooldown, false = gated/failed
     */
    public function sendGroupInvitePrompt(string $recipientId): bool
    {
        try {
            // 🚫 (2026-05-08) Hard-disable per user feedback "ส่งทำไม ไม่มีประโยชน์"
            //   เก็บฟังก์ชันไว้ — ถ้าอยากเปิดอนาคต comment line ต่อไป + เปิด toggle
            return false;

            // ตรวจ toggle + URL
            if (! ($this->settings->fortune_group_invite_enabled ?? false)) {
                return false;
            }

            $groupUrl = $this->settings->fortune_group_url ?? null;
            if (empty($groupUrl)) {
                return false;
            }

            // Cooldown 7 วัน/user — กันส่งซ้ำซ้อนกับ DM อื่นๆ
            $cacheKey = "fb:group_invite_sent:{$recipientId}";
            if (Cache::has($cacheKey)) {
                return false;
            }

            $message = trim($this->settings->fortune_group_invite_message ?? '');
            if (empty($message)) {
                $message = "🌟 อยากดูดวงฟรีทุกเดือนกับแม่หมอจันทรา?\n\n"
                    ."เข้ากลุ่มสมาชิกของเรา จะได้:\n"
                    ."🎁 สิทธิ์ดูไพ่ฟรี 1 ใบทุกเดือน\n"
                    ."🔮 สุ่มดูดวงส่วนตัวกับแม่หมอ\n"
                    ."✨ ความรู้ดีๆ + กิจกรรมพิเศษ\n\n"
                    .'👇 กดเข้ากลุ่มเลย';
            }

            $payload = [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'button',
                        'text' => mb_substr($message, 0, 640),
                        'buttons' => [
                            [
                                'type' => 'web_url',
                                'title' => '🌟 เข้ากลุ่มแม่หมอ',
                                'url' => $groupUrl,
                            ],
                        ],
                    ],
                ],
            ];

            $sent = $this->sendButtonTemplate($recipientId, $payload);
            if ($sent) {
                // mark cooldown 7 วัน
                Cache::put($cacheKey, now()->toIso8601String(), now()->addDays(7));
            }

            return (bool) $sent;
        } catch (\Throwable $e) {
            Log::debug('sendGroupInvitePrompt failed (non-blocking)', [
                'user_id' => $recipientId,
                'error' => SafeLog::exceptionMessage($e),
            ]);

            return false;
        }
    }

    public function sendButtonTemplate(string $recipientId, array $templatePayload, array $options = []): bool
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__)) {
            return false;
        }

        // 🌐 (2026-11-03) FB web-only — หัวการ์ดเรื่องเงิน = บล็อก · ปุ่มเรื่องเงิน = ตัดทิ้ง
        //    (ครอบ sendGenericTemplate / sendTemplateWithQuickReplies / sendPostbackButtons ด้วย — ทุกตัววิ่งผ่านนี่)
        $templatePayload = $this->applyWebOnlyGuardToTemplate($recipientId, $templatePayload, $options);
        if ($templatePayload === null) {
            return false;
        }

        $this->ensurePageContextForRecipient($recipientId);

        try {
            $messagingType = 'RESPONSE';
            $requestBody = [
                'recipient' => ['id' => $recipientId],
                'message' => $templatePayload,
                'messaging_type' => $messagingType,
                'access_token' => $this->pageAccessToken,
            ];

            // 🆕 (2026-05-03) H8 — รองรับ from_admin เหมือน sendMessage()
            //    ถ้า from_admin (push หลัง payment / admin alert) → ลอง RESPONSE ก่อน
            //    ถ้าเกิน 24hr (subcode 2018278/2018065/2018001) → fallback เป็น MESSAGE_TAG
            //    เดิม: ขาด subcode 2018001 → push หลัง 24hr ของ button template เงียบไม่มี fallback
            $fromAdmin = ! empty($options['from_admin']);

            // เพิ่ม message_tag ถ้าระบุ (สำหรับส่งนอก 24 ชั่วโมง)
            // 🚨 (2026-08-13) เหตุผลเดียวกับ sendQuickReplies:1061 — บังคับแท็กตั้งแต่แรก
            //   = ลูกค้าที่จ่ายแล้วโดนปฏิเสธทันทีโดยไม่ได้ลอง RESPONSE ⇒ ปิดไว้จนกว่าจะมีแท็กที่ใช้ได้
            if (! empty($options['message_tag']) && self::MESSAGE_TAG_USABLE) {
                $requestBody['messaging_type'] = 'MESSAGE_TAG';
                $requestBody['tag'] = $options['message_tag'];
                $messagingType = 'MESSAGE_TAG';
            }

            $response = Http::timeout(30)->post($this->graphUrl('/me/messages'), $requestBody);

            if ($response->successful()) {
                return true;
            }

            // ลอง fallback เป็น MESSAGE_TAG ถ้า 24 ชั่วโมงหมดอายุ
            // 🔒 (2026-05-03) H8 — เพิ่ม subcode 2018001 (มีใน sendMessage แต่ขาดที่นี่)
            //    ทำให้สอดคล้องกับ sendMessage:434 (ซึ่งมีครบทั้ง 3 subcode)
            //
            // 🚨 (2026-08-13) เพิ่ม 1545041 — **นี่คือตัวที่ทำให้ปุ่มของฟรีหลุดกลับไปเป็น quick reply**
            //    หลักฐาน prod (laravel.log 2026-08-13): ปุ่ม "🎁 รับดวงฟรีประจำวัน" ล้มทุกครั้งด้วย
            //      (#551) ไม่สามารถติดต่อบุคคลนี้ได้ในขณะนี้ · error_subcode 1545041
            //    1545041 ไม่อยู่ในลิสต์ → ไม่ retry MESSAGE_TAG → คืน false → sendQuickReplies
            //    ตกกลับไปยิง quick reply = ช่องทางเดียวที่ @Meta AI แทรกแล้ว payload หาย
            //    (คนกลุ่มนี้คือคน react/comment ที่ยังไม่เคยทักเพจ = อยู่นอกกรอบ 24 ชม.)
            //    sendMessage/sendImage/sendAudio นับ 1545041 เป็น "นอกกรอบ" มาตั้งแต่ 2026-05-07 แล้ว
            //    (ดู :422 · :578 · :615 · :870) — มีแต่ template 2 ตัวนี้ที่ตกหล่น
            $error = $response->json('error', []);
            $subcode = $error['error_subcode'] ?? 0;
            $is24hrError = in_array($subcode, [2018278, 2018065, 2018001, 1545041]);

            // ⛔ (2026-08-13) จุดนี้คือตัวที่ยิงตกน้ำมากที่สุดของ service นี้ — 102 ครั้ง/วันบน prod
            //    เมื่อวาน (dab819269) เพิ่ม 1545041 เข้าลิสต์เพื่อให้ "ได้ retry"
            //    แต่พอ retry จริงกลับเจอ subcode 1893061 = แท็กถูกยกเลิก → ล้มทุกครั้ง
            //    = เปลี่ยนจาก "ไม่ retry เลย" เป็น "retry แล้วตายแน่นอน" — ลูกค้าได้เท่าเดิม เสีย call ฟรี
            //    ⇒ ปิด retry ไว้จนกว่าจะมีแท็กที่ใช้ได้จริง (ปลายทางยัง fallback ไป quick reply เหมือนเดิม)
            if (self::MESSAGE_TAG_USABLE && $is24hrError && empty($options['message_tag']) && $messagingType === 'RESPONSE') {
                Log::info('Facebook Button Template: 24hr expired, retry with MESSAGE_TAG', [
                    'recipient' => $recipientId,
                    'subcode' => $subcode,
                    'from_admin' => $fromAdmin,
                ]);
                $requestBody['messaging_type'] = 'MESSAGE_TAG';
                $requestBody['tag'] = self::MESSAGE_TAG_NAME;

                $retry = Http::timeout(30)->post($this->graphUrl('/me/messages'), $requestBody);

                if ($retry->successful()) {
                    return true;
                }

                Log::error('Facebook Button Template MESSAGE_TAG fallback ล้ม', [
                    'recipient' => $recipientId,
                    'retry_error' => $retry->json('error', []),
                ]);

                return false;
            }

            Log::error('Facebook Button Template ส่งไม่สำเร็จ', [
                'recipient' => $recipientId,
                'subcode' => $subcode,
                'error' => $error,
            ]);

            return false;
        } catch (Exception $e) {
            Log::error('Facebook Button Template exception: '.SafeLog::exceptionMessage($e));

            return false;
        }
    }

    /**
     * ส่ง Generic Template (การ์ดพร้อมรูป + ปุ่ม, รองรับ carousel)
     *
     * ใช้สำหรับ: affiliate share, reading result
     * ข้อจำกัด Facebook: สูงสุด 10 cards, title 80 chars, subtitle 80 chars
     *
     * @param  string  $recipientId  Facebook User ID
     * @param  array  $elements  Generic Template elements
     * @param  array  $options  ตัวเลือกเพิ่มเติม
     * @return bool สำเร็จหรือไม่
     */
    public function sendGenericTemplate(string $recipientId, array $elements, array $options = []): bool
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__)) {
            return false;
        }

        $this->ensurePageContextForRecipient($recipientId);

        try {
            $payload = [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'generic',
                        'elements' => $elements,
                    ],
                ],
            ];

            return $this->sendButtonTemplate($recipientId, $payload, $options);
        } catch (Exception $e) {
            Log::error('Facebook Generic Template exception: '.SafeLog::exceptionMessage($e));

            return false;
        }
    }

    /**
     * ส่งข้อความพร้อม Quick Replies และ Button Template ในครั้งเดียว
     *
     * @param  string  $recipientId  Facebook User ID
     * @param  array  $templatePayload  payload จาก FacebookRichMessageService
     * @param  array  $quickReplies  Quick Replies array
     * @return bool สำเร็จหรือไม่
     */
    public function sendTemplateWithQuickReplies(string $recipientId, array $templatePayload, array $quickReplies): bool
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__)) {
            return false;
        }

        $this->ensurePageContextForRecipient($recipientId);

        try {
            // Facebook ไม่รองรับ Quick Replies กับ Template พร้อมกัน
            // ส่ง Template ก่อน แล้วส่ง Quick Replies แยก
            $sent = $this->sendButtonTemplate($recipientId, $templatePayload);

            if ($sent && ! empty($quickReplies)) {
                usleep(500000); // รอ 500ms
                $this->sendQuickReplies($recipientId, 'เลือกได้เลย 👇', $quickReplies);
            }

            return $sent;
        } catch (Exception $e) {
            Log::error('Facebook Template+QuickReplies exception: '.SafeLog::exceptionMessage($e));

            return false;
        }
    }

    // ============================================================
    // MessagingPlatformInterface: methods เพิ่มเติม
    // ============================================================

    /**
     * ส่งข้อความแบบ Rich (Facebook ใช้ Generic Template)
     */
    public function sendRichMessage(string $recipientId, array $richContent): bool
    {
        // 🛑 ผู้รับเป็น LINE userId → ยิงเข้า Graph API ไม่มีทางสำเร็จ ออกทันที (ดู isMisroutedLineRecipient)
        if ($this->shouldSkipSend($recipientId, __FUNCTION__)) {
            return false;
        }

        $this->ensurePageContextForRecipient($recipientId);

        try {
            Http::timeout(30)
                ->post($this->graphUrl('/me/messages'), [
                    'recipient' => ['id' => $recipientId],
                    'message' => $richContent,
                    'messaging_type' => 'RESPONSE',
                    'access_token' => $this->pageAccessToken,
                ])->throw();

            return true;
        } catch (Exception $e) {
            Log::error('ส่ง Rich Message ไม่สำเร็จ: '.SafeLog::exceptionMessage($e));

            return false;
        }
    }

    /**
     * ตรวจสอบว่า webhook event เป็นข้อความหรือไม่
     */
    public function isMessageEvent(array $event): bool
    {
        return isset($event['message']['text']);
    }

    /**
     * ดึงข้อความจาก webhook event
     */
    public function getMessageText(array $event): ?string
    {
        return $event['message']['text'] ?? null;
    }

    /**
     * ดึง User ID จาก webhook event
     */
    public function getUserIdFromEvent(array $event): ?string
    {
        return $event['sender']['id'] ?? null;
    }

    /**
     * ดึงชื่อ platform
     */
    public function getPlatformName(): string
    {
        return 'facebook';
    }

    /**
     * Facebook Messenger รองรับ Rich Message (Generic Template, Button Template)
     */
    public function supportsRichMessage(): bool
    {
        return true;
    }
}
