<?php

namespace App\Services;

use App\Contracts\FortuneMessengerSender;
use App\Contracts\MessagingPlatformInterface;
use App\Jobs\ProcessDeepFortuneReadingJob;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\FortuneUserCredit;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Fortune Channel Manager
 *
 * จัดการหลายช่องทาง (Multi-Channel) สำหรับระบบดูดวง
 * รองรับ: Facebook Messenger, LINE Official Account, และช่องทางอื่นในอนาคต
 *
 * Features:
 * - Auto-detect platform จาก user ID format หรือ webhook
 * - ส่งข้อความตอบกลับผ่าน platform ที่เหมาะสม
 * - รองรับ Rich Message (Flex Message, Templates) ตาม platform
 */
class FortuneChannelManager
{
    protected FortuneTellingSetting $settings;

    protected FortuneConversationService $conversationService;

    protected FortuneAIService $aiService;

    /**
     * FortuneTakeoverService — เช็คสถานะเทคโอเวอร์ (defense in depth)
     */
    protected FortuneTakeoverService $takeoverService;

    /**
     * Platform instances cache
     */
    protected array $platforms = [];

    /**
     * Supported platforms
     */
    public const PLATFORM_FACEBOOK = 'facebook';

    public const PLATFORM_LINE = 'line';

    /**
     * ✈️ (2026-09-13) Telegram — ใช้ตัวเรนเดอร์ของ Facebook ทั้งก้อนผ่าน FortuneMessengerSender
     */
    public const PLATFORM_TELEGRAM = 'telegram';

    /** 🖼️ (2026-10-12) ท้ายชุดตัวอย่างตอนลูกค้ากำลังจะยกเลิก — ยังต้องบอกทางยืนยันยกเลิก (คำสั่งเดียวกับข้อความถามเดิม) */
    private const SHOWCASE_CANCEL_TAIL = 'บิลเดิมยังโอนได้ตามปกตินะคะ ถ้ายังต้องการยกเลิก พิมพ์ "ยืนยันยกเลิก" ได้เลยค่ะ 🙏';

    // ============================================================
    // 🌐 (2026-11-03) FB web-only — ด่าน egress ของ ChannelManager (T8)
    // ============================================================
    //
    // ด่านหลักอยู่ขาเข้า (WebOnlyGate ใน FCS) — ตรงนี้คือชั้นกันรั่วก่อนเรนเดอร์
    // ถ้า action เรื่องเงิน/ทำนายหลุดมาถึงนี่ใต้ FB web-only = ต้นทางมีรู
    //   → ไม่เรนเดอร์ของเดิม ส่ง "กล่องพาไปห้องแม่หมอ" แทน + Log::critical
    // ทำงานเฉพาะผู้รับ facebook ที่ fbWebOnlyFor() = true — LINE/Telegram ไม่ผ่านด่านนี้เลย

    /**
     * 🌐 action ขาย/เรื่องเงิน — บล็อก **เสมอ** ใต้ FB web-only
     *    (แม้ลูกค้ามีของที่จ่ายแล้วค้างส่ง: เจ้าของสั่ง "ส่งของให้จบอย่างเดียว" ห้ามขายเพิ่มใน FB)
     */
    public const FB_WEB_ONLY_SALE_ACTIONS = [
        'pending_payment', 'celtic_pending_payment', 'celtic_pending_payment_reuse',
        'payment_lock_pending', 'payment_lock_revived', 'payment_lock_admin',
        'deliver_with_qr', 'awaiting_payment_method',
        'pending_stripe_payment', 'pending_stripe_payment_reminder',
        'waiting_payment', 'waiting_payment_reply',
        'payment_info', 'bank_account_info', 'international_payment_info',
        'foreign_card_confirm', 'foreign_service_confirm',
        'tier_choice', 'tier_choice_invalid', 'tier_choice_chitchat',
        'pricing_menu', 'prepay_package_choice', 'consent_gate', 'deep_promo_ended',
        'payment_expired', 'payment_check_pending', 'payment_check_expired',
        'cancel_dialog_ask', 'cancel_reason_prompt', 'cancelled_to_chat',
        'ai_limit', 'check_remaining', 'check_status', 'my_bills_list',
        'view_reading_celtic_pending', 'view_reading_deep_pending',
        'transfer_box', 'transfer_stay_confirm', 'line_add_friend',
        'share_link', 'downline_info', 'earnings_info', 'ai_rebuttal',
    ];

    /**
     * 🌐 action ที่ "เริ่ม/เดินโฟลดูดวง" — บล็อกถ้าลูกค้าไม่ใช่ legacy-paid
     *    (ของที่จ่ายแล้วกำลังส่ง = ปล่อยผ่านให้ส่งจนจบตามเดิม)
     */
    public const FB_WEB_ONLY_READING_ACTIONS = [
        'awaiting_confirmation', 'collecting_birthdate',
        'collecting_questions', 'need_more_questions', 'retry_question',
        'basic_done', 'ai_redirect_deep_reading', 'draw_tarot_card',
        'free_card_drawn', 'free_card_declined', 'free_card_chitchat',
        'free_card_draw_failed', 'free_card_ai_failed',
        'awaiting_tarot_intention', 'awaiting_tarot_draw',
        'awaiting_birthdate_confirmation', 'awaiting_question_confirmation',
        'deep_card_drawn', 'daily_horoscope_sent', 'declined', 'cancelled', 'help',
    ];

    /**
     * 🔐 (รีวิว) action ที่ "เริ่มของใหม่" (ดวงพื้นฐานฟรี + upsell / ไพ่ฟรี / ดวงรายวัน / ชวนดูลึก)
     *    ระดับ A ไม่ปลดล็อกให้ — ปลดเฉพาะเมื่อบิลในผลเป็นบิลที่จ่ายแล้วจริง (= การส่งของที่จ่ายแล้ว)
     *    เดิม basic_done ของลูกค้าระดับ A ส่ง upsell มีราคา + ปุ่ม DEEP_READING_ACCEPT ออกไปบน FB
     */
    public const FB_WEB_ONLY_NEW_READING_ACTIONS = [
        'basic_done', 'ai_redirect_deep_reading', 'draw_tarot_card',
        'free_card_drawn', 'free_card_declined', 'free_card_chitchat',
        'free_card_draw_failed', 'free_card_ai_failed', 'daily_horoscope_sent',
    ];

    /**
     * 🌐 payload ปุ่ม quick reply ที่พาไปขาย/เริ่มดูดวงในแชท — ใต้ FB web-only ตัดทิ้งแล้วแทนด้วย WEB_ROOM
     */
    public const FB_WEB_ONLY_SALE_PAYLOAD_PATTERN = '/^(?:TIER_|PAY_METHOD_|STRIPE_|START_FORTUNE|DEEP_FORTUNE|MENU_FORTUNE|MENU_DEEP|FREE_CARD_|FORTUNE_BASIC|TRANSFER_|LINE_INVITE|FORTUNE_EARN_INFO|AFFILIATE_SHARE|SHOW_BANK_ACCOUNT|REPORT_PAYMENT|FOREIGN_CONFIRM_PAY|CARD_CONFIRM_|INVITE_READ_NOW|INVITE_FREE_WEB|CANCEL_HELP_TRANSFER)/';

    /** 🌐 ป้ายปุ่มที่มีราคา/คำเรื่องเงิน (ปุ่มที่ไม่มี payload ชัด เช่น ลูกค้าพิมพ์ตามป้าย) */
    public const FB_WEB_ONLY_SALE_TITLE_PATTERN = '/(?:\d\s*(?:บาท|฿)|฿|ค่าครู|โอน|ดูดวง)/u';

    public function __construct(?FortuneTellingSetting $settings = null)
    {
        $this->settings = $settings ?? FortuneTellingSetting::getSettings();
        $this->conversationService = new FortuneConversationService($this->settings);
        $this->aiService = new FortuneAIService($this->settings);
        $this->takeoverService = app(FortuneTakeoverService::class);
    }

    /**
     * ดึงราคาดูดวงจากการตั้งค่าระบบ
     *
     * ลำดับ: deep_reading_price → reading_price → DEEP_READING_PRICE constant
     *
     * @return float ราคาดูดวง (บาท)
     */
    protected function getReadingPrice(): float
    {
        $deepPrice = (float) ($this->settings->deep_reading_price ?? 0);
        if ($deepPrice > 0) {
            return $deepPrice;
        }

        $readingPrice = (float) ($this->settings->reading_price ?? 0);
        if ($readingPrice > 0) {
            return $readingPrice;
        }

        return FortuneConversationService::DEEP_READING_PRICE;
    }

    /**
     * ดึง platform instance
     *
     * @param  string  $platform  ชื่อ platform (facebook, line)
     */
    public function getPlatform(string $platform): ?MessagingPlatformInterface
    {
        if (isset($this->platforms[$platform])) {
            return $this->platforms[$platform];
        }

        $instance = match ($platform) {
            self::PLATFORM_FACEBOOK => new FacebookWebhookService($this->settings),
            self::PLATFORM_LINE => new LineFortuneService($this->settings),
            self::PLATFORM_TELEGRAM => new TelegramFortuneService($this->settings),
            default => null,
        };

        if ($instance) {
            $this->platforms[$platform] = $instance;
        }

        return $instance;
    }

    /**
     * ประมวลผลข้อความจากทุก platform
     *
     * @param  string  $platform  ชื่อ platform
     * @param  string  $userId  User ID ของ platform นั้น
     * @param  string  $messageText  ข้อความ
     * @param  array|null  $userProfile  โปรไฟล์ผู้ใช้ (optional)
     * @param  array  $extra  ข้อมูลเพิ่มเติม (reply_token สำหรับ LINE, etc.)
     * @return array ผลลัพธ์
     */
    public function processMessage(
        string $platform,
        string $userId,
        string $messageText,
        ?array $userProfile = null,
        array $extra = []
    ): array {
        // บันทึก platform ลงใน context
        $contextUserId = "{$platform}:{$userId}";

        // 🛑 Defense-in-depth: เช็ค takeover ก่อนเรียก AI ทุกครั้ง
        // (controller ควรเช็คแล้ว แต่ถ้าหลุดมา ให้เงียบ)
        //
        // 🚨 (2026-05-17) FLOW BYPASS — ใช้ shouldBypassTakeover เหมือน controller
        //   $extra['is_explicit_action'] = true ถ้ามาจาก postback/quick reply
        if ($this->takeoverService->isActiveByPlatform($platform, $userId)) {
            $isExplicit = ! empty($extra['is_explicit_action']);
            if (! $this->takeoverService->shouldBypassTakeover($platform, $userId, $messageText, $isExplicit)) {
                Log::info('🛑 ChannelManager: ข้ามข้อความ (/aistop active, ไม่มี flow ที่ต้อง bypass)', [
                    'platform' => $platform,
                    'user_id' => $userId,
                    'message_preview' => mb_substr($messageText, 0, 50),
                ]);

                return [
                    'action' => 'skipped_takeover',
                    'platform' => $platform,
                    'user_id' => $userId,
                    'reading' => null,
                ];
            }

            Log::info('💰 ChannelManager: /aistop active แต่ bypass — ดำเนิน flow ต่อ', [
                'platform' => $platform,
                'user_id' => $userId,
            ]);
        }

        // ดึงโปรไฟล์ถ้ายังไม่มี
        if (empty($userProfile)) {
            $platformService = $this->getPlatform($platform);
            if ($platformService) {
                $userProfile = $platformService->getUserProfile($userId);
            }
        }

        // 👤 Enrich profile name ก่อนส่งให้ conversationService (กันชื่อหายระหว่าง flow)
        //   เคสที่เกิด: getUserProfile() คืน {'name' => 'คุณ'} (FB API fail / token expired)
        //   → reading ถูกสร้างด้วย name='คุณ' → ค้างที่ 'คุณ' ตลอด flow
        //   Fallback chain: profile → FortuneUserCredit → historical FortuneReading
        if (empty($userProfile['name']) || $userProfile['name'] === 'คุณ') {
            $resolvedName = $this->resolveUserName($platform, $userId);
            if (! empty($resolvedName) && $resolvedName !== 'คุณ') {
                $userProfile = is_array($userProfile) ? $userProfile : [];
                $userProfile['name'] = $resolvedName;
            }
        }

        // 👤 (2026-07-25) ชื่อที่ "ลูกค้าตั้งเอง" ต้องชนะชื่อโปรไฟล์ LINE/FB เสมอ
        //   ไม่งั้นชื่อที่แก้ผ่าน "เปลี่ยนชื่อ" จะหายทันทีที่เปิดบิลใหม่
        //   (reading ใหม่ถูกสร้างด้วย $userProfile['name'] = ชื่อโปรไฟล์)
        try {
            $customName = \Illuminate\Support\Facades\Cache::get("fortune:custom_name:{$platform}:{$userId}");
            if (! empty($customName)) {
                $userProfile = is_array($userProfile) ? $userProfile : [];
                $userProfile['name'] = $customName;
            }
        } catch (\Throwable $e) {
            // cache อ่านไม่ได้ → ใช้ชื่อโปรไฟล์ตามเดิม
        }

        // ✅ ตั้ง platform ก่อน processMessage เพื่อให้ saveQuestionForAdmin() เก็บค่าถูก
        $this->conversationService->setPlatform($platform);

        // 🌐 (2026-05-03) Resolve locale — รองรับลาว auto-detect ทั้ง FB & LINE
        //   - manual choice (picker) ชนะเสมอ
        //   - FB: detect จาก messageText + profileName (ชื่อช่วย boost confidence)
        //   - LINE: detect จาก profileName เท่านั้น (ชื่อลาวล้วน → 'lo')
        //   - ถ้า DB error → fallback 'th' (safe)
        //
        // 🚦 (2026-05-06) ระหว่าง active reading — ใช้ locale ที่ stored ไว้แล้วเท่านั้น
        //   ห้ามรัน text-detect (ทำให้ flip locale กลางคันถ้าลูกค้าพิมพ์อังกฤษ/ผสมไทย-ลาว)
        //   ลูกค้าบอก: "เอา Lao detect ออกระหว่างการทำนาย"
        $profileName = $userProfile['name'] ?? null;
        $hasActive = false;
        try {
            $hasActive = FortuneReading::hasActiveReading($platform, $userId);
        } catch (\Throwable $e) {
            // ถ้าเช็คไม่ได้ → ใช้ behaviour เดิม (run detect)
        }

        if ($hasActive) {
            // ใช้ locale ที่ stored ไว้แล้วเท่านั้น — ห้าม detect จาก text
            $locale = FortuneLocaleService::getStored($platform, $userId) ?? 'th';
        } else {
            $locale = FortuneLocaleService::resolveForMessage(
                $platform,
                $userId,
                $messageText,
                $profileName,
            );
        }
        FortuneLocaleService::setCurrent($locale);

        // ใช้ conversation service ประมวลผล
        $result = $this->conversationService->processMessage($userId, $messageText, $userProfile);

        // เพิ่ม platform info + ชื่อผู้ใช้ (ให้ handler ใช้ fallback ได้)
        $result['platform'] = $platform;
        $result['user_id'] = $userId;
        // 🛠️ (2026-05-01) ใช้ ?: เพื่อ fallback empty string → 'คุณ' (?? ไม่ catch '')
        $result['user_name'] = ($result['reading']?->facebook_user_name ?: null)
            ?? ($userProfile['name'] ?: null)
            ?? 'คุณ';

        // อัพเดท reading ด้วย platform info
        if ($result['reading'] instanceof FortuneReading) {
            $result['reading']->update([
                'platform' => $platform,
                'platform_user_id' => $userId,
            ]);
        }

        // 💰 แทรกข้อความแจ้งรายได้ค่าแนะนำที่ยังไม่ได้บอก (FB 24h-safe — ใช้ replyMessage ฟรี)
        // เรียกหลัง processMessage เพื่อให้ user_id ถูก resolve แล้ว
        $this->prependPendingCommissionNotification($result, $platform, $userId);

        // ส่งข้อความตอบกลับ
        $this->sendResponse($platform, $userId, $result, $extra);

        return $result;
    }

    /**
     * แทรกข้อความ "💰 มีรายได้ค่าแนะนำ X บาท" หน้า message ปกติ
     *
     * Trigger: user ทักแชทมา → ส่ง notification ฟรีผ่าน replyMessage
     * (กฎ FB: bot ตอบฟรีภายใน 24h หลัง user ส่งข้อความ — ใช้ window นี้ได้)
     *
     * Skip ถ้า:
     * - หา user_id (DB) ไม่ได้ (ลูกค้าใหม่/guest)
     * - ไม่มี pending commission (notify ครบแล้ว)
     * - action = 'skipped_takeover' / 'dedup_skip' (ไม่มี reply)
     */
    protected function prependPendingCommissionNotification(array &$result, string $platform, string $userId): void
    {
        $action = $result['action'] ?? '';
        // 🗑️ PDPA actions — ห้ามแทรกโฆษณาคอมมิชชั่นในข้อความลบข้อมูล (ผิดบริบท legal)
        // 👤 (2026-07-25) ศูนย์ข้อมูลของฉัน — เป็นคำขอสิทธิ์ PDPA เช่นกัน ห้ามแทรกโฆษณา
        if (in_array($action, ['skipped_takeover', 'dedup_skip', 'smart_skip', 'silent_skip', 'silent_warning', 'abuse_auto_banned',
            'pdpa_delete_confirm', 'pdpa_deleted', 'pdpa_delete_cancelled',
            'personal_data_summary', 'personal_data_restricted', 'personal_data_empty', 'personal_data_error',
            'personal_name_ask', 'personal_name_updated', 'personal_name_cancelled', 'personal_name_failed'], true)) {
            return;
        }

        try {
            // หา user DB id จาก platform_user_id
            $dbUserId = $this->resolveDbUserId($platform, $userId, $result['reading'] ?? null);
            if (! $dbUserId) {
                return;
            }

            $commissionService = app(FortuneCommissionService::class);
            $note = $commissionService->buildPendingChatNotification($dbUserId);

            if ($note) {
                $original = $result['message'] ?? '';
                $result['message'] = $note.($original !== '' ? "\n\n─────\n\n".$original : '');
                $result['has_commission_notification'] = true;
            }
        } catch (\Throwable $e) {
            Log::warning('FortuneChannelManager: แทรก commission notification ล้มเหลว (non-blocking)', [
                'platform' => $platform,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * หา DB user_id จาก platform_user_id
     *
     * Order:
     * 1. ใช้ reading->user_id ถ้ามี (เร็วสุด)
     * 2. ค้นจาก User table ตาม platform column (line_user_id / facebook_user_id)
     * 3. ค้นจาก FortuneReading ที่ link user แล้ว
     */
    protected function resolveDbUserId(string $platform, string $platformUserId, $reading): ?int
    {
        // 1. reading มี user_id แล้ว
        if ($reading instanceof FortuneReading && $reading->user_id) {
            return (int) $reading->user_id;
        }

        // 2. หาจาก User table
        $userQuery = User::query();
        if ($platform === 'line') {
            $userQuery->where('line_user_id', $platformUserId);
        } else {
            $userQuery->where('facebook_user_id', $platformUserId);
        }
        $user = $userQuery->first(['id']);
        if ($user) {
            return (int) $user->id;
        }

        // 3. หาจาก FortuneReading ล่าสุดของ platform_user_id ที่มี user_id
        $linked = FortuneReading::where(function ($q) use ($platformUserId) {
            $q->where('platform_user_id', $platformUserId)
                ->orWhere('facebook_user_id', $platformUserId);
        })
            ->whereNotNull('user_id')
            ->latest('updated_at')
            ->first(['user_id']);

        return $linked?->user_id ? (int) $linked->user_id : null;
    }

    /**
     * 👤 Resolve user name จาก persistent sources
     *
     * Fallback chain (same logic as FortuneReading::resolveCustomerName):
     *   1. FortuneUserCredit ของ user คนนี้
     *   2. FortuneReading เก่าๆ ของ user เดียวกันที่มีชื่อจริง
     *
     * @return string|null null = หาไม่เจอ — caller ใช้ fallback อื่น
     */
    protected function resolveUserName(string $platform, string $userId): ?string
    {
        // 1. FortuneUserCredit
        try {
            $credit = FortuneUserCredit::findByUser($userId, $platform);
            if ($credit && $this->isHumanLikeName($credit->facebook_user_name)) {
                return $credit->facebook_user_name;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // 2. Historical FortuneReading — scan top 10 ล่าสุด เลือกอันที่เป็นชื่อคนจริง
        try {
            $candidates = FortuneReading::where(function ($q) use ($userId) {
                $q->where('facebook_user_id', $userId)
                    ->orWhere('platform_user_id', $userId);
            })
                ->whereNotNull('facebook_user_name')
                ->where('facebook_user_name', '!=', '')
                ->latest('updated_at')
                ->limit(10)
                ->pluck('facebook_user_name');

            foreach ($candidates as $candidate) {
                if ($this->isHumanLikeName($candidate)) {
                    return $candidate;
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return null;
    }

    /**
     * ตรวจว่าค่าที่ได้ดูเป็นชื่อคนจริง (กัน code pattern "FACEBOOK-494919" หลุดเข้า flow)
     */
    protected function isHumanLikeName(?string $name): bool
    {
        if ($name === null) {
            return false;
        }
        $name = trim($name);
        if ($name === '' || $name === 'คุณ' || $name === 'ลูกค้า' || $name === 'เจ้าชะตา') {
            return false;
        }
        if (preg_match('/^(FACEBOOK|LINE|FB|TG|TELEGRAM|MESSENGER|IG|INSTAGRAM)-[A-Z0-9]+$/i', $name)) {
            return false;
        }
        if (preg_match('/^U[0-9a-f]{32}$/i', $name)) {
            return false;
        }
        if (preg_match('/^\d{15,}$/', $name)) {
            return false;
        }

        return true;
    }

    /**
     * ส่งข้อความตอบกลับตาม platform
     *
     * @param  array  $result  ผลลัพธ์จาก conversation service
     * @param  array  $extra  ข้อมูลเพิ่มเติม
     */
    /**
     * โฮสต์ของ "ลิงก์พันธมิตร" ที่ต้องแปะป้ายกำกับเสมอ
     *
     * 📌 วัดจากคลังจริง 2026-08-27: `affiliate_url` ทั้ง 1,657 แถวอยู่บน `s.lazada.co.th` ทั้งหมด
     *    ⚠️ วันไหนนำเข้าของจากแพลตฟอร์มใหม่ (Shopee / AliExpress) **ต้องมาเติมที่นี่ด้วย**
     *       ไม่งั้นลิงก์ใหม่จะออกไปโดยไม่มีป้ายกำกับ = ผิดกฎการเปิดเผยลิงก์พันธมิตร
     *
     * @var array<int,string>
     */
    private const AFFILIATE_LINK_HOSTS = [
        's.lazada.co.th',
        'c.lazada.co.th',
        's.shopee.co.th',
        's.click.aliexpress.com',
    ];

    /**
     * 🏷️ ข้อความนี้มีลิงก์พันธมิตรไหม — ถ้ามีแต่ยังไม่มีป้ายกำกับ ให้แปะให้
     *
     * แปะแค่ครั้งเดียวต่อข้อความ (ไม่ใช่ต่อลิงก์) — ลูกค้าอ่านป้ายซ้ำ 3 รอบไม่ได้ช่วยอะไร
     *
     * @return string ข้อความเดิม หรือข้อความที่ต่อป้ายท้ายแล้ว
     */
    protected function ensureAffiliateDisclosure(string $message): string
    {
        try {
            $hasLink = false;
            foreach (self::AFFILIATE_LINK_HOSTS as $host) {
                if (mb_stripos($message, $host) !== false) {
                    $hasLink = true;
                    break;
                }
            }

            if (! $hasLink) {
                return $message;
            }

            // บอททำตาม prompt แล้ว (พูดคำว่า "พันธมิตร" เอง) → ไม่ต้องแปะซ้ำ
            if (mb_stripos($message, 'พันธมิตร') !== false) {
                return $message;
            }

            $disclosure = trim(app(\App\Services\Marketplace\MuOfferCardBuilder::class)->disclosure());

            return $disclosure === '' ? $message : rtrim($message)."\n\n※ ".$disclosure;
        } catch (\Throwable $e) {
            // แปะป้ายไม่ได้ ห้ามทำให้ข้อความไม่ถึงลูกค้า
            Log::debug('FortuneChannelManager: แปะป้ายลิงก์พันธมิตรไม่สำเร็จ (non-blocking)', [
                'error' => $e->getMessage(),
            ]);

            return $message;
        }
    }

    public function sendResponse(string $platform, string $userId, array $result, array $extra = []): bool
    {
        $action = $result['action'] ?? 'unknown';
        $message = $result['message'] ?? '';

        // 🛡️ (2026-07-24) ตั้ง platform ให้ conversationService ก่อนเสมอ
        //   ราก (reading 10179, FTU-260723-P5836): sendResponse เป็น entry point แยกจาก
        //   processMessage (ProcessBufferedChatMessageJob เรียกตรง). เดิมมีแต่ processMessage
        //   ที่ setPlatform → พอ chat redirect (ai_redirect_deep_reading) วิ่งผ่าน sendResponse
        //   → sendFacebookDeepReadingRedirect เรียก startDeepReadingFlowPublic บน conversationService
        //   ที่ยังเป็น default $currentPlatform='line' → สร้าง reading platform='line' + FB PSID
        //   → FortuneFlowNudge ยิง LINE push ไป id ตัวเลขล้วน → 400 ซ้ำทุกนาที.
        //   ตั้งตรงนี้ = ครอบทุก reading ที่ถูกสร้างจาก redirect helper ให้ platform ตรงกับ id จริง
        $this->conversationService->setPlatform($platform);

        // 🤫 (2026-10-06, เจ้าของสั่ง) แอดมินเทคโอเวอร์ลูกค้าคนนี้อยู่ → บอทห้ามส่งอะไรเลย
        //    คืน false = "ไม่ได้ส่ง" → ผู้เรียกต้องไม่ mark ว่าส่งแล้ว (ของที่จ่ายแล้วถูกพักไว้ส่งตอนจบเทคโอเวอร์)
        //    ด่านชั้นส่งของแต่ละแพลตฟอร์มบล็อกซ้ำอีกชั้นอยู่แล้ว — ตรงนี้ตัดก่อนเสีย query/เรนเดอร์
        if (\App\Services\Fortune\TakeoverSendGuard::blocks($platform, $userId, 'sendResponse:'.$action, $message !== '' ? $message : null)) {
            return false;
        }

        // ✅ Silent skip actions — ข้ามเงียบๆ ไม่ส่งข้อความตอบใดๆ
        // 🩹 (2026-05-08) เพิ่ม smart_skip / silent_skip / silent_warning
        //   เดิม fall through ไป default ทำให้ส่ง "ระบบกำลังดำเนินการ 🙏" — ตรงข้ามกับ intent
        // 🛡️ (2026-06-04) slip_flood_silent / slip_flood_banned = flood guard เกินเพดานรอบถัดไป/แบน → เงียบ
        //   (กัน VerifySlipFallbackJob / on-ping ส่ง "ระบบกำลังดำเนินการ" ตอน message ว่าง — flooder ไม่ควรได้ตอบ)
        // 🚫 (2026-06-11) abuse_auto_banned = แบนคำหยาบรุนแรง → เงียบ (FB ถูก page block แล้ว ส่งไม่ถึงอยู่ดี)
        // 🔇 (2026-07-08) silent_skip_in_prediction = interrupt keyword ("ดูดวง"/"39"/"99"/ยกเลิก) ระหว่างทำนาย
        //   เดิมตกไป default → ส่ง "ระบบกำลังดำเนินการ 🙏" ตรงข้ามกับชื่อ action (ต้องเงียบ)
        //   เคส Siripon Schröter + 82 ลูกค้า: flag pro_session ค้าง → guard ยิงทุกครั้ง → ลูกค้าเห็นแต่ "กำลังดำเนินการ"
        if (in_array($action, ['dedup_skip', 'smart_skip', 'silent_skip', 'silent_skip_in_prediction', 'silent_warning', 'slip_flood_silent', 'slip_flood_banned', 'abuse_auto_banned'], true)) {
            // 🎟️ (2026-08-26) เทิร์นนี้เงียบ = replyToken ไม่ถูกใช้ → ฝากไว้ให้ job ที่กำลังจะตอบยืมไปใช้ฟรี
            //   เคสหลักคือ `silent_skip` ของ settle-buffer (ลูกค้าถาม → นิ่งรอ → job ตอบทีเดียว)
            //   ซึ่งเดิม job ไม่มี token เลยตกไป push ทุกครั้ง = ตัวกินโควต้า 300/เดือนตัวจริง
            //   วัดจากของจริง: debounce 10s + AI p95 22.2s ≈ 33s ยังอยู่ในหน้าต่าง reply 60s สบายๆ
            if ($platform === 'line' && ! empty($extra['reply_token'])) {
                \App\Services\Fortune\ReplyTokenVault::remember($platform, $userId, $extra['reply_token']);
            }

            // silent_warning อาจมี message ที่ต้องส่ง 1 ครั้ง — แยก case
            //
            // 🐛 (2026-08-21) เดิมเช็ค `instanceof FacebookWebhookService`
            //   ⇒ **ฝั่ง LINE คำเตือนหายเงียบ** ลูกค้าโดนเบรกโดยไม่เคยเห็นข้อความสักตัว
            //     = พฤติกรรมแย่กว่าไม่มีระบบเตือนเลย (เขาจะคิดว่าบอทพัง)
            //   แก้เป็นเรียกแบบไม่ผูกชนิด + ห่อ try/catch (คำเตือนส่งไม่ได้ ต้องไม่ทำให้ flow พัง)
            if ($action === 'silent_warning' && ! empty($message)) {
                try {
                    $platformService = $this->getPlatform($platform);

                    if ($platformService !== null && method_exists($platformService, 'sendMessage')) {
                        $platformService->sendMessage($userId, $message);
                    }
                } catch (\Throwable $warnErr) {
                    Log::debug('FortuneChannelManager: ส่ง silent_warning ไม่สำเร็จ (non-blocking)', [
                        'platform' => $platform,
                        'error' => $warnErr->getMessage(),
                    ]);
                }
            }

            return true;
        }

        // 🏷️ (2026-08-27) ป้ายกำกับลิงก์พันธมิตร — ปิดไม่ได้ ต้องติดไปกับลิงก์เสมอ
        //    ตั้งแต่ AI แชทได้ลิงก์สินค้าจริงไปอยู่ใน prompt (buildProductOfferRecallContext)
        //    บอทวางลิงก์เองในข้อความได้แล้ว — ซึ่งเดิมมีแต่การ์ดที่แปะป้ายให้อัตโนมัติ
        //    ⚠️ prompt สั่งได้แต่การันตีไม่ได้ ⇒ ต้องมีตัวเช็คท้ายทาง
        //       (บทเรียนเดียวกับ FacebookContentPolicy::clean — prompt ไม่พอ)
        if ($message !== '') {
            $message = $this->ensureAffiliateDisclosure($message);
            $result['message'] = $message;
        }

        Log::info('FortuneChannelManager: sendResponse เริ่มส่ง', [
            'platform' => $platform,
            'user_id' => $userId,
            'action' => $action,
            'message_length' => mb_strlen($message),
            'has_quick_replies' => ! empty($result['show_quick_replies']),
            'from_admin' => ! empty($extra['from_admin']),
        ]);

        // 💬 (2026-06-19) Realtime chat log — capture every outbound bot/admin
        //    message for the warroom transcript (Redis, ephemeral). Fail-safe.
        if ($message !== '') {
            try {
                app(\App\Services\Fortune\FortuneChatLogService::class)->record(
                    $platform,
                    $userId,
                    ! empty($extra['from_admin']) ? 'admin' : 'bot',
                    $message,
                    ['ai' => $result['ai_provider'] ?? null]
                );
            } catch (\Throwable $logErr) {
                // ignore — chat log is best-effort
            }
        }

        $platformService = $this->getPlatform($platform);
        if (! $platformService) {
            Log::error('FortuneChannelManager: Platform not found', ['platform' => $platform]);

            return false;
        }

        // สำหรับ LINE ใช้ Flex Message ที่สวยงาม
        if ($platform === self::PLATFORM_LINE && $platformService instanceof LineFortuneService) {
            $sent = $this->sendLineResponse($platformService, $userId, $result, $extra);

            // 🔮 (2026-10-24) สลับเมนูช่วงทำนาย ↔ เมนูหลักตามสถานะบิล (วิ่งใน queue ไม่หน่วงคำตอบ)
            try {
                \App\Services\Fortune\FortunePredictionMenu::queueSync($userId);
            } catch (\Throwable $menuErr) {
                Log::debug('FortuneChannelManager: queue เมนูช่วงทำนายไม่สำเร็จ (non-blocking)', [
                    'user_id' => $userId,
                    'error' => $menuErr->getMessage(),
                ]);
            }

            return $sent;
        }

        // สำหรับ Facebook ใช้ Button/Generic Template ที่สวยงาม
        if ($platform === self::PLATFORM_FACEBOOK && $platformService instanceof FacebookWebhookService) {
            return $this->sendFacebookResponse($platformService, $userId, $result, $extra);
        }

        // ✈️ (2026-09-13) Telegram ใช้ตัวเรนเดอร์ของ FB ทั้งก้อน (action ~230 แบบ: บิล QR / เมนูราคา / Celtic / เสียง)
        //    TelegramFortuneService แปลง quick reply / template เป็นปุ่ม inline ของ Telegram เอง
        //    ⚠️ ห้ามตกไป generic fallback ข้างล่าง — ตรงนั้นไม่มีปุ่มเลือกแพคเกจ/ปุ่มจ่ายเงิน
        if ($platform === self::PLATFORM_TELEGRAM && $platformService instanceof TelegramFortuneService) {
            return $this->sendFacebookResponse($platformService, $userId, $result, $extra);
        }

        // สำหรับ platform อื่นๆ ส่งข้อความธรรมดา
        $options = [];

        // ถ้าเป็นการส่งจาก admin/ระบบอัตโนมัติ → ส่งผ่าน from_admin flag
        // FacebookWebhookService จะลอง RESPONSE ก่อน แล้ว fallback เป็น MESSAGE_TAG
        if (! empty($extra['from_admin'])) {
            $options['from_admin'] = true;
        }

        // ถ้ากำหนด message_tag มา → ส่งต่อให้ FacebookWebhookService
        // ✅ POST_PURCHASE_UPDATE = update หลังชำระเงิน (ไม่ต้องขออนุมัติ Facebook)
        // ⚠️ HUMAN_AGENT = ต้องได้รับอนุมัติจาก Facebook ก่อนใช้
        if (! empty($extra['message_tag'])) {
            $options['message_tag'] = $extra['message_tag'];
        }

        // ส่ง Birth Chart / Quick Chart ก่อนข้อความทำนาย (ถ้ามี)
        $chartUrl = $result['chart_image_url'] ?? null;
        if ($chartUrl) {
            try {
                $platformService->sendImage($userId, $chartUrl);
                usleep(500000); // 0.5s — ลดจาก 1.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $imgErr) {
                Log::warning('FortuneChannelManager: Failed to send chart image', [
                    'platform' => $platform,
                    'error' => $imgErr->getMessage(),
                ]);
            }
        }

        // เพิ่ม quick replies ถ้ามี (ใช้ค่าจาก result ถ้ามี, fallback เป็น getQuickReplies)
        if (! empty($result['show_quick_replies'])) {
            $options['quick_replies'] = ! empty($result['quick_replies'])
                ? $result['quick_replies']
                : $this->getQuickReplies($action);
        }

        $sent = $platformService->sendMessage($userId, $message, $options);

        Log::info('FortuneChannelManager: sendResponse ผลลัพธ์', [
            'platform' => $platform,
            'user_id' => $userId,
            'action' => $action,
            'sent' => $sent,
            'has_quick_replies' => ! empty($options['quick_replies']),
        ]);

        return $sent;
    }

    /**
     * ส่ง Response สำหรับ Facebook ด้วย Button/Generic Template
     *
     * ใช้ FacebookRichMessageService สร้าง templates แล้วส่งผ่าน
     * FacebookWebhookService.sendButtonTemplate()
     *
     * ⚠️ ไม่แตะ SMS Payment / UniquePaymentAmount / confirmPayment()
     * เปลี่ยนแค่วิธี display ข้อมูล (จาก text → Button Template)
     */
    /**
     * 🖼️ (2026-10-12) ชุดตัวอย่างตอนปิดการขาย (FB/Telegram) — ภาพทีละรูป แล้วข้อความยืนยัน
     *   ต้องส่ง "ก่อน" ข้อความนำ + การ์ดแพคเกจ (ของที่ตามหลังการ์ด/quick reply ดันปุ่มหาย)
     *   ล้ม = ข้ามเงียบ ๆ ไม่ขวางการ์ด · ใครได้/ไม่ได้ ดู FortuneSalesShowcase::claim()
     */
    private function sendSalesShowcaseFacebook(FortuneMessengerSender $fbService, string $userId, array $extra, bool $deepEnabled, bool $celticEnabled, mixed $deepPrice, mixed $celticPrice, string $trigger = 'menu'): void
    {
        $urls = \App\Services\Fortune\FortuneSalesShowcase::imageUrls($celticEnabled);
        if ($urls === [] || ! \App\Services\Fortune\FortuneSalesShowcase::claim($userId, $trigger)) {
            return;
        }

        try {
            foreach ($urls as $url) {
                $fbService->sendImage($userId, $url, null, $extra);
                usleep(500000);
            }
            $fbService->sendMessage($userId, \App\Services\Fortune\FortuneSalesShowcase::text($deepEnabled, $celticEnabled, $deepPrice, $celticPrice), $extra);
        } catch (\Throwable $e) {
            Log::warning('FB sales showcase: ส่งชุดตัวอย่างไม่สำเร็จ', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 🖼️ (2026-10-12) ชุดตัวอย่างตอนปิดการขาย (LINE) — คืน [ภาพ, ข้อความ] ให้รวมเข้า reply เดียวกับการ์ด
     *   ⚠️ reply ได้ 5 กล่อง (sendMessagesWithReplyFallback ตัดเกินทิ้งเงียบ ๆ) → ภาพ ≤ 3 + ข้อความ 1 + การ์ด 1
     *      ข้อความชุดตัวอย่างต้องรวมกับข้อความนำในกล่องเดียว และการ์ดต้องอยู่ท้ายสุด (quick reply ติดกล่องสุดท้าย)
     *
     * @return array{0: list<array>, 1: string}
     */
    private function lineSalesShowcase(LineFortuneService $lineService, string $userId, bool $deepEnabled, bool $celticEnabled, mixed $deepPrice, mixed $celticPrice, string $trigger = 'menu'): array
    {
        $urls = \App\Services\Fortune\FortuneSalesShowcase::imageUrls($celticEnabled);
        if ($urls === [] || ! \App\Services\Fortune\FortuneSalesShowcase::claim($userId, $trigger)) {
            return [[], ''];
        }

        try {
            return [
                array_map(fn (string $u) => $lineService->buildImageObject($u), array_slice($urls, 0, 3)),
                \App\Services\Fortune\FortuneSalesShowcase::text($deepEnabled, $celticEnabled, $deepPrice, $celticPrice),
            ];
        } catch (\Throwable $e) {
            Log::warning('LINE sales showcase: ประกอบชุดตัวอย่างไม่สำเร็จ', ['user_id' => $userId, 'error' => $e->getMessage()]);

            return [[], ''];
        }
    }

    protected function sendFacebookResponse(FortuneMessengerSender $fbService, string $userId, array $result, array $extra = []): bool
    {
        $action = $result['action'] ?? 'unknown';
        $message = $result['message'] ?? '';
        $reading = $result['reading'] ?? null;

        // 🌐 (2026-11-03) FB web-only egress guard — action เงิน/ทำนายที่หลุดมา → กล่องพาไปห้องแม่หมอแทน
        //    คืน null = ไม่เกี่ยว (ธงปิด / LINE / Telegram / action ปกติ / ของที่จ่ายแล้ว) → เรนเดอร์ตามเดิม
        $guarded = $this->maybeBlockFbWebOnlyEgress($fbService, $userId, $result, $extra);
        if ($guarded !== null) {
            return $guarded;
        }

        // 🔔 (2026-05-03 v2) Apply payment warning prefix if set by PayFirstGateTrait
        //    ยกเว้น actions ที่เกี่ยวกับ payment โดยตรง (ไม่ต้องเตือนซ้ำ)
        $message = $this->maybeApplyPaymentWarning($message, $action);

        // 🩹 (2026-05-09) Strip markdown asterisks/underscores — FB plain text ไม่ render
        //    *เน้น* / _italic_ จะโชว์ raw → ดูไม่เป็นมืออาชีพ (โดยเฉพาะ gen_processing_announce
        //    หลังลูกค้าจ่ายเงิน + 8 จุดอื่นที่มี markdown ใน FortuneConversationService)
        $message = $this->stripMessengerMarkdown($message);

        // 📏 (2026-09-13) เส้นคั่นยาวเกิน 10 ตัว (เมนูราคา ━ 17 / บิล ═ 23 ฯลฯ) → ย่อเหลือ 10 ที่ทางออก FB จุดเดียว
        //    จอมือถือแคบตกบรรทัด เส้นขาดสองท่อน · แตะเฉพาะบรรทัดที่เป็นเส้นล้วน · LINE ไม่ผ่านจุดนี้
        $message = \App\Services\Fortune\FortuneMessengerFormatter::shortenDividers((string) $message);

        Log::info('Facebook sendFacebookResponse: เริ่มจัดการ action', [
            'action' => $action,
            'user_id' => $userId,
            'reading_id' => $reading?->id ?? null,
        ]);

        $richService = new FacebookRichMessageService($this->settings);
        // อัพเดท message ใน result array ด้วย (handlers อ่านจาก $result['message'])
        $result['message'] = $message;

        try {
            $sent = match ($action) {
                // 🃏 (2026-06-11) กล่อง "ได้ไพ่..." ส่งไปก่อน dispatch แล้ว (afterTarotCardDrawn)
                //   → ไม่ต้องส่งอะไรซ้ำ (กันกล่องไพ่โผล่ท้ายสุดหลังคำทำนาย)
                'deep_card_announced' => true,

                // ทำนายพื้นฐานเสร็จ → ส่งคำทำนาย + Upsell Template
                'basic_done' => $this->sendFacebookBasicDoneResponse($fbService, $richService, $userId, $result),

                // รอชำระเงิน → ส่ง Payment Template + QR
                'pending_payment' => $this->sendFacebookPaymentResponse($fbService, $richService, $userId, $result),

                // ทำนายละเอียดเสร็จ → ส่งคำทำนาย + LINE invite + affiliate
                'completed' => $this->sendFacebookCompletedResponse($fbService, $richService, $userId, $result),

                // ยืนยันดูดวง → Quick Replies เลือกหมวด
                // Facebook awaiting_confirmation — ถ้าปิดบริการฟรี (show_quick_replies=false) → ส่งแค่ text
                // ป้องกันดันลูกค้าเข้า free flow ผ่านปุ่ม category
                'awaiting_confirmation' => ($result['show_quick_replies'] ?? true)
                    ? $this->sendFacebookWithQuickReplies($fbService, $richService, $userId, $message, $action)
                    : $fbService->sendMessage($userId, $message),

                // ขอวันเกิด → Birthdate prompt Template
                'collecting_birthdate' => $this->sendFacebookBirthdateResponse($fbService, $richService, $userId, $result),

                // เลือกคำถาม → Quick Replies (+ ส่งรูปไพ่ยิปซีก่อนถ้ามี)
                'collecting_questions', 'need_more_questions', 'retry_question' => $this->sendFacebookQuestionWithTarotImage($fbService, $richService, $userId, $message, $action, $result),

                // เช็คสิทธิ์ → Check Remaining Template
                'check_remaining' => $this->sendFacebookCheckRemainingResponse($fbService, $richService, $userId, $result),

                // หมดสิทธิ์ฟรี → AI Limit Template
                'ai_limit' => $this->sendFacebookAiLimitResponse($fbService, $richService, $userId, $result),

                // บิลหมดอายุ → Payment Expired Template
                'payment_expired' => $this->sendFacebookPaymentExpiredResponse($fbService, $richService, $userId, $result),

                // ปฏิเสธ / ยกเลิก → Declined Template
                'declined', 'cancelled' => $this->sendFacebookDeclinedResponse($fbService, $richService, $userId, $result),

                // Help → Welcome Template
                'help', 'filtered' => $this->sendFacebookHelpResponse($fbService, $richService, $userId, $result),

                // 🔀 (2026-07-26) โหมด transfer — กล่องพาไปเว็บ/LINE + กล่องถามความสมัครใจ
                //   template ถูกประกอบมาแล้วใน TransferModeTrait (คีย์ fb_template)
                'transfer_box', 'transfer_stay_confirm' => ! empty($result['fb_template'])
                    ? $fbService->sendButtonTemplate($userId, $result['fb_template'])
                    : $fbService->sendMessage($userId, $message ?: '🌙 แม่หมอย้ายไปดูให้ที่เว็บกับ LINE แล้วนะคะ'),

                // รอชำระเงิน (เตือนซ้ำ) → Waiting Payment Template
                // 👂 (2026-09-15) waiting_payment_reply = คำตอบที่ "ฟังลูกค้า" ระหว่างรอโอนบิล 39 (PendingPaymentListenerTrait)
                //   ฝั่ง FB เรนเดอร์เหมือนกัน (ข้อความ + ปุ่มเช็คสถานะ/ยกเลิก) — แยกชื่อไว้เพราะฝั่ง LINE ต่างกัน
                'waiting_payment', 'waiting_payment_reply' => $this->sendFacebookWaitingPaymentResponse($fbService, $richService, $userId, $result),

                // ยืนยันชำระเงินสำเร็จ → Payment Confirmed Template
                'payment_confirmed_wait' => $this->sendFacebookPaymentConfirmedResponse($fbService, $richService, $userId, $result),

                // 🔍 เช็คสถานะบิล (ผู้ใช้กดปุ่ม) — ตอบสถานะจริงพร้อมปุ่ม
                'payment_check_processing' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🔄 เช็คอีกครั้ง', 'payload' => 'CHECK_PAYMENT_STATUS'],
                    // 🧹 (2026-05-01) ลบปุ่ม "💬 คุยกับแม่หมอ" — ใช้ keyword detection แทน (พิมพ์ "แอดมิน" / "คุยกับแม่หมอ")
                ], $extra),
                'payment_check_pending' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🔄 เช็คอีกครั้ง', 'payload' => 'CHECK_PAYMENT_STATUS'],
                    // 🧹 (2026-05-01) ลบปุ่ม "💬 คุยกับแม่หมอ" — ใช้ keyword detection แทน (พิมพ์ "แอดมิน" / "คุยกับแม่หมอ")
                    ['content_type' => 'text', 'title' => '❌ ยกเลิก', 'payload' => 'CANCEL_FORTUNE'],
                ], $extra),
                'payment_check_expired' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'START_FORTUNE'],
                    // 🧹 (2026-05-01) ลบปุ่ม "💬 คุยกับแม่หมอ" — ใช้ keyword detection แทน (พิมพ์ "แอดมิน" / "คุยกับแม่หมอ")
                ], $extra),

                // 🔍 (2026-05-15) Fuzzy Payment Match — auto-approve flow
                'fuzzy_auto_approved' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🔄 เช็คคำทำนาย', 'payload' => 'CHECK_PAYMENT_STATUS'],
                ], $extra),

                'fuzzy_ask_confirmation' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '✅ ใช่ ของฉัน', 'payload' => 'FUZZY_CONFIRM_YES'],
                    ['content_type' => 'text', 'title' => '❌ ไม่ใช่', 'payload' => 'FUZZY_CONFIRM_NO'],
                ], $extra),

                // 🛑 (2026-05-15) ถามก่อนยกเลิก — กันลูกค้าหายเพราะติดปัญหาเล็กน้อย (legacy pattern)
                'cancel_reason_prompt' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🆘 โอนไม่เป็น', 'payload' => 'CANCEL_HELP_TRANSFER'],
                    // 🧹 (2026-07-25, owner) ลบปุ่ม "คุยกับแอดมิน/แม่หมอ" ทุกจุด — ใช้ keyword detection แทน
                    ['content_type' => 'text', 'title' => '❌ ยกเลิกจริง', 'payload' => 'CANCEL_CONFIRM_REAL'],
                ], $extra),

                // 🛑 (2026-05-15 v2) AI-driven cancel dialogue — ไม่ต้องมี Quick Reply (ให้ลูกค้าพิมพ์อิสระ)
                //   AI ฟัง + decide ตีความเจตนาจริง
                //   มี escape hatch: "ยืนยันยกเลิก" (พิมพ์เอง)
                'cancel_dialog_continue' => $fbService->sendMessage($userId, $message, $extra),
                // 🖼️ (2026-10-12, owner) กำลังจะยกเลิกบิล → ส่งชุดตัวอย่าง "แทน" คำถามว่ายกเลิกเพราะอะไร
                //   (เฉพาะคนที่ยังไม่เคยได้ · เคยได้แล้ว = คำถามเดิม) · ทางยืนยันยกเลิกยังบอกไว้ท้ายกล่อง
                'cancel_dialog_ask' => (function () use ($fbService, $userId, $message, $extra) {
                    $show = \App\Services\Fortune\FortuneSalesShowcase::prepare($userId, 'cancel', $this->settings);

                    return $show !== null
                        ? \App\Services\Fortune\FortuneSalesShowcase::send($fbService, $userId, $show, null, self::SHOWCASE_CANCEL_TAIL, null, $extra)
                        : $fbService->sendMessage($userId, $message, $extra);
                })(),

                // 🛑 (2026-05-15 v2) ยกเลิก + กลับเข้า normal chat
                'cancelled_to_chat' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🔮 ดูดวงใหม่', 'payload' => 'START_FORTUNE'],
                    // 🧹 (2026-07-25, owner) ลบปุ่ม "คุยกับแม่หมอ" ทุกจุด — ใช้ keyword detection แทน
                ], $extra),

                'fuzzy_admin_alert', 'fuzzy_rejected_by_customer', 'fuzzy_approve_race_lost' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🔄 เช็คอีกครั้ง', 'payload' => 'CHECK_PAYMENT_STATUS'],
                ], $extra),

                // เช็คสถานะ → เช็คสิทธิ์
                'check_status' => $this->sendFacebookCheckRemainingResponse($fbService, $richService, $userId, $result),

                // แชร์ลิงก์เชิญเพื่อน
                'share_link' => $this->sendFacebookShareResponse($fbService, $richService, $userId, $result),

                // สายงาน/รายได้ → ส่ง text + Button Template (ปุ่มกดลิงก์)
                'downline_info', 'earnings_info' => $this->sendFacebookButtonLinkResponse($fbService, $userId, $message, $result),

                // AI detect intent ดูดวงเชิงลึก → ส่งข้อความ AI + redirect เข้า deep reading flow
                'ai_redirect_deep_reading' => $this->sendFacebookDeepReadingRedirect($fbService, $richService, $userId, $result),

                // keyword matched, AI chat, throttle, busy ฯลฯ → ส่ง text + Quick Replies
                'keyword_matched', 'ai_chat_response', 'ai_chat_hold', 'fortune_throttled', 'busy', 'busy_processing',
                'bank_account_info', 'partial', 'processing', 'queued',
                // 🃏 (2026-07-25) กล่อง "ได้ไพ่ X ความหมาย..." ตอนเปิดไพ่ Deep 39
                //   (แยก action ออกจาก 'processing' — LINE ต้องส่งข้อความนี้ ไม่ใช่ Flex "กำลังสร้าง")
                'deep_card_drawn',
                'share_no_user', 'share_error',
                'deep_reading_disabled',
                'view_reading_basic', 'view_reading_deep', 'view_reading_processing', 'view_reading_empty',
                'view_reading_celtic_pending', 'view_reading_deep_pending', // 🔧 (2026-05-03) bills รอชำระ
                'payment_lock_admin', // 🔒 (2026-05-03) reach revive limit — admin only
                'view_later',
                'invalid_birthdate', 'retry_birthdate',
                'error',
                'ai_ask_save_question',
                'send_chart', 'deep_reading_result', 'reading_ready' => $this->sendFacebookTextWithOptionalQuickReplies($fbService, $richService, $userId, $message, $action, $result, $extra),

                // 🌙 (2026-05-23) Deep 39 หมดช่วงโปร — แนบปุ่ม Celtic 99฿ ถ้าเปิดอยู่
                'deep_promo_ended' => (function () use ($fbService, $userId, $message, $extra) {
                    $celticEnabled = (bool) ($this->settings->enable_celtic_cross ?? false);
                    if ($celticEnabled) {
                        return $fbService->sendQuickReplies($userId, $message, [
                            ['content_type' => 'text', 'title' => 'ดู vip ส่วนตัว 99บาท', 'payload' => 'TIER_CELTIC_99'],
                            ['content_type' => 'text', 'title' => '🙏 ไว้คราวหน้า', 'payload' => 'NOT_INTERESTED'],
                        ], $extra);
                    }

                    return $fbService->sendMessage($userId, $message, $extra);
                })(),

                // 🔔 คำทำนายพร้อม → ส่ง Button Template พร้อมปุ่ม "อ่านคำทำนาย" โดดเด่น
                'fortune_ready_notification' => $this->sendFacebookFortuneReadyNotification($fbService, $userId, $message, $result),

                // 🙏 ทำนายจบ → ส่งข้อความขอบคุณ + ลิงก์ชวนเพื่อน/แชร์เพจ
                'reading_complete' => $this->sendFacebookReadingCompleteResponse($fbService, $userId, $result),

                // ✅ สุ่มไพ่ยิปซี → ส่ง Quick Reply พร้อมปุ่มเลือกไพ่
                'draw_tarot_card' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🃏 สุ่มไพ่ยิปซี', 'payload' => 'DRAW_TAROT'],
                    ['content_type' => 'text', 'title' => '🔮 เลือกไพ่ 1', 'payload' => 'DRAW_TAROT_1'],
                    ['content_type' => 'text', 'title' => '✨ เลือกไพ่ 2', 'payload' => 'DRAW_TAROT_2'],
                ], $extra),

                // 🧘 ตั้งจิตเลือกไพ่ → Quick Reply ปุ่ม "พร้อม" อย่างเดียว
                //    title คือสิ่งที่ส่งกลับเป็น message text → ใช้คำสั้น (ไม่มี emoji ในคำหลัก) เพื่อให้ระบบเข้าใจง่าย
                //    🔒 (2026-09-16 FTU-260916-C5482) ถอดปุ่ม "ยกเลิก" — ขั้นนี้คือกลางการทำนาย (จ่ายแล้ว)
                'awaiting_tarot_intention' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    $sent = $fbService->sendQuickReplies($userId, $message, [
                        ['content_type' => 'text', 'title' => 'พร้อม', 'payload' => 'TAROT_READY'],
                    ], $extra);

                    // 🎧 (2026-06-21) 39 ตั้งจิตเปิดไพ่ (พื้นดวงรวม) → เสียง deep39_draw — เฉพาะ Deep (แยกจาก 99)
                    if (($result['reading'] ?? null)?->reading_type === \App\Models\FortuneReading::READING_TYPE_DEEP) {
                        $this->attachSystemVoiceFb($fbService, $userId, 'deep39_draw', $extra);
                    }

                    return $sent;
                })(),

                // 📅 (2026-05-01) ทวนวันเกิด — ปุ่ม ✅ ใช่ / ❌ ไม่ใช่ พิมพ์ใหม่
                'awaiting_birthdate_confirmation' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '✅ ใช่ ถูกต้อง', 'payload' => 'BIRTHDATE_CONFIRM_YES'],
                    ['content_type' => 'text', 'title' => '❌ ไม่ใช่ พิมพ์ใหม่', 'payload' => 'BIRTHDATE_CONFIRM_NO'],
                ], $extra),

                // ❓ (2026-05-01) ทวนคำถาม — ปุ่ม ✅ ใช่ / ❌ ไม่ตรงคำถาม
                'awaiting_question_confirmation' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '✅ ใช่ ถูกต้อง', 'payload' => 'QUESTION_CONFIRM_YES'],
                    ['content_type' => 'text', 'title' => '❌ ไม่ตรงคำถาม', 'payload' => 'QUESTION_CONFIRM_NO'],
                ], $extra),

                // 🃏 รอเปิดไพ่ (หลังตั้งจิตแล้ว) — 🔒 (2026-09-16) ไม่มีปุ่ม "ยกเลิก" กลางการทำนาย
                'awaiting_tarot_draw' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => 'เปิดไพ่', 'payload' => 'DRAW_TAROT'],
                ], $extra),

                // 📜 บิลถูกยกเลิก / AI rebuttal → ข้อความ + ปุ่มเริ่มใหม่
                'ai_rebuttal' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'START_FORTUNE'],
                ], $extra),

                // 🆕 (2026-04-29) Tier choice menu — ลูกค้าเลือก 1 จาก 2 แพคเกจ
                //   - 39฿ Basic Deep (วันเกิด + ไพ่ 1 ใบ)
                //   - 99฿ Celtic Cross (ไพ่ยิปซีเต็มสำรับ 10 ใบ)
                //   ✏️ (2026-05-01) ปรับ label ให้ผู้สูงอายุเข้าใจราคาและบริการชัดเจน
                //   ✏️ (2026-05-03) ซ่อนปุ่ม 99 ถ้า admin ปิด Celtic
                'tier_choice', 'tier_choice_invalid', 'tier_choice_chitchat' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    $deepEnabled = $this->settings->isDeepReadingEnabled();
                    $celticEnabled = (bool) ($this->settings->enable_celtic_cross ?? false);
                    $offerFree = (bool) ($result['offer_free'] ?? false);
                    $celticOnlyIntro = (bool) ($result['celtic_only_intro'] ?? false);
                    $buttons = [];

                    // 🚨 ธงกัน "ต้อนรับ 2 รอบ" — ถ้าข้อความนำออกไปแล้วแต่การ์ดล้ม
                    //    ห้ามส่ง $message ยาวตามไปอีก (ลูกค้าเห็นคำต้อนรับซ้ำ + เมนูเต็ม = สับสนกว่าเดิม)
                    $introSent = false;

                    // 🎴 (2026-08-23) การ์ดแพคเกจแบบมีรูป (generic template) — ทรงเดียวกับการ์ดเสนอสินค้า
                    //   รูปหัวการ์ดมีชื่อแพคเกจ + ราคา + กติกา 3 ข้อ พิมพ์ติดอยู่ในรูปแล้ว
                    //   ⚠️ เฉพาะ tier_choice ครั้งแรกเท่านั้น — invalid/chitchat เป็นข้อความ AI ตอบสด
                    //   ⚠️ offer_free = true → ข้ามการ์ด (ชุดการ์ดไม่มีใบ "ทำนายฟรี" ปุ่มฟรีจะหาย)
                    //   การ์ดส่งไม่สำเร็จ → ตกไป text + quick reply แบบเดิมด้านล่าง (ลูกค้าไม่ค้างแน่นอน)
                    $tierMeta = $result['tier_meta'] ?? null;
                    if (($result['action'] ?? '') === 'tier_choice' && is_array($tierMeta) && ! $offerFree) {
                        try {
                            $cardBuilder = app(\App\Services\Fortune\FortunePackageCardBuilder::class);
                            $template = $cardBuilder->facebookTemplate([
                                'deep_enabled' => $deepEnabled,
                                'celtic_enabled' => $celticEnabled,
                                'black_magic_enabled' => (bool) ($result['black_magic_enabled'] ?? false),
                                'celtic_only_intro' => $celticOnlyIntro,
                                'deep_price' => $result['deep_price'] ?? null,
                                'celtic_price' => $result['celtic_price'] ?? null,
                                'deep_window' => $tierMeta['deep_window'] ?? 7,
                                'qa_window' => $tierMeta['qa_window'] ?? 15,
                                'q_limit_text' => $tierMeta['q_limit_text'] ?? 'ไม่จำกัด',
                            ]);

                            // 🖼️ (2026-10-12) ลูกค้าใหม่: ภาพตัวอย่างของที่จะได้ ก่อนข้อความนำ + การ์ด
                            if ($template !== null) {
                                $this->sendSalesShowcaseFacebook($fbService, $userId, $extra, $deepEnabled && ! $celticOnlyIntro, $celticEnabled, $result['deep_price'] ?? null, $result['celtic_price'] ?? null);
                            }

                            // 🚪 ข้อความนำต้องส่งก่อนการ์ด — generic template ไม่มีที่ให้ใส่ข้อความ
                            //    และเป็นที่เดียวที่บอกทางออก "ไว้คราวหน้า" ให้ลูกค้าที่ไม่อยากดู
                            if ($template !== null && $fbService->sendMessage($userId, $cardBuilder->intro($celticOnlyIntro), $extra)) {
                                $introSent = true;

                                if ($fbService->sendButtonTemplate($userId, $template, $extra)) {
                                    return true;
                                }
                            }
                            \Log::warning('FB tier_choice: การ์ดแพคเกจล้มเหลว — fallback text menu', [
                                'user_id' => $userId,
                                'intro_sent' => $introSent,
                            ]);
                        } catch (\Throwable $e) {
                            // ⚠️ ต้องเป็น \Throwable ไม่ใช่ \Exception — TypeError ไม่ใช่ Exception
                            \Log::warning('FB tier_choice: การ์ดแพคเกจ exception — fallback text menu', [
                                'user_id' => $userId,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    // ข้อความนำออกไปแล้ว → เหลือแค่พาไปกดปุ่ม ไม่ต้องเล่าแพคเกจซ้ำทั้งชุด
                    $menuText = $introSent
                        ? FortuneLocaleService::lo('เลือกแพคเกจที่ถูกใจ กดปุ่มด้านล่างได้เลยค่ะ 👇', 'ເລືອກແພັກເກດ ກົດປຸ່ມດ້ານລຸ່ມໄດ້ເລີຍ 👇')
                        : $message;

                    // 🆕 (2026-05-27) Celtic-only intro — ปุ่ม "เริ่มเลย / ไว้คราวหน้า" (ไม่ใช่ "เลือกแพคเกจ")
                    //   user feedback: "ลูกค้าพิมพ์ดูดวง→สร้างบิลเลย ลูกค้ายังไม่รู้ว่าต้องจ่ายเงิน"
                    //   ปุ่มควรชัด: เริ่ม=ยินยอม / ไว้คราวหน้า=ปฏิเสธ
                    if ($celticOnlyIntro) {
                        $celticPriceLabel = (int) ($result['celtic_price'] ?? 99);
                        $buttons[] = ['content_type' => 'text',
                            'title' => FortuneLocaleService::lo("ดู vip ส่วนตัว {$celticPriceLabel}บาท", "💎 ໂອນຄ່າບູຊາຄູ {$celticPriceLabel}฿"),
                            'payload' => 'TIER_CELTIC_99'];
                        // 🪬 (2026-06-24) ปุ่มโหมดดูคุณไสย์ (Celtic-only intro)
                        if ((bool) ($result['black_magic_enabled'] ?? false)) {
                            $buttons[] = ['content_type' => 'text',
                                'title' => FortuneLocaleService::lo("🪬 ดูคุณไสย {$celticPriceLabel}฿", "🪬 ເບິ່ງຄຸນໄສ {$celticPriceLabel}฿"),
                                'payload' => 'TIER_CELTIC_BLACKMAGIC'];
                        }
                        $buttons[] = ['content_type' => 'text',
                            'title' => FortuneLocaleService::lo('🙏 ไว้คราวหน้า', '🙏 ໄວ້ຄາວໜ້າ'),
                            'payload' => 'CANCEL_FORTUNE'];

                        return $fbService->sendQuickReplies($userId, $menuText, $buttons, $extra);
                    }

                    // 🎁 (2026-05-03) ปุ่ม "ทำนายฟรี" — เฉพาะ first-timer + feature เปิด (offer_free flag)
                    // 🌐 localize labels — ลูกค้าลาวเห็น Quick Reply เป็นลาว
                    if ($offerFree) {
                        $buttons[] = ['content_type' => 'text',
                            'title' => FortuneLocaleService::lo('🎁 ทำนายฟรี (1 ใบ)', '🎁 ທຳນາຍຟຣີ (1 ໃບ)'),
                            'payload' => 'FREE_CARD_START'];
                    }
                    // 🌙 (2026-05-23) Deep 39฿ ปิด — ซ่อนปุ่ม
                    if ($deepEnabled) {
                        $buttons[] = ['content_type' => 'text',
                            'title' => FortuneLocaleService::lo('🔹 ดูดวง 39 บาท', '🔹 ເບິ່ງດວງ 39 ບາດ'),
                            'payload' => 'TIER_DEEP_39'];
                    }
                    if ($celticEnabled) {
                        $buttons[] = ['content_type' => 'text',
                            'title' => FortuneLocaleService::lo('ดู vip ส่วนตัว 99บาท', '💎 ໂອນຄ່າບູຊາຄູ 99฿'),
                            'payload' => 'TIER_CELTIC_99'];
                    }
                    // 🪬 (2026-06-24) ปุ่มโหมดดูคุณไสย์ 99฿ (gate enable_celtic_black_magic_mode)
                    if ((bool) ($result['black_magic_enabled'] ?? false)) {
                        $buttons[] = ['content_type' => 'text',
                            'title' => FortuneLocaleService::lo('🪬 ดูคุณไสย 99฿', '🪬 ເບິ່ງຄຸນໄສ 99฿'),
                            'payload' => 'TIER_CELTIC_BLACKMAGIC'];
                    }
                    // 📦 (2026-08-13, owner: "ทำไมมีหลายกล่องเกิน") ตัดปุ่ม "❌ ยกเลิก" ออกจากเมนู FB
                    //   FB ใส่ปุ่มใน button template ได้กล่องละ 3 (MAX_TEMPLATE_BUTTONS) — เมนูนี้มี
                    //   39 / vip 99 / คุณไสย 99 = 3 พอดี ปุ่มยกเลิกคือใบที่ 4 ที่ทำให้ระบบแตกเป็น
                    //   2 กล่อง ("ตัวเลือกเพิ่มเติม (2/2)") ทั้งที่ตัวเลือกจริงมีแค่ 3 อย่าง
                    //   ⚠️ ทางออกของลูกค้าไม่ได้หายไป — CTA ท้ายข้อความบอกให้พิมพ์ "ไว้คราวหน้า"
                    //      และ soft-decline detector รับคำปฏิเสธอิสระอยู่แล้ว (2026-05-27)
                    //   ⚠️ ห้ามเติมปุ่มใบที่ 4 กลับมาโดยไม่ตัดใบอื่นออก — จะกลับไปเป็น 2 กล่องทันที
                    //      (ปุ่ม "ทำนายฟรี" ไม่นับ — `$offerFree` ถูก hardcode false ตั้งแต่ 2026-05-04
                    //       ระบบฟรีย้ายไป tryAutoFreeCardForFirstReply แบบเงียบแล้ว
                    //       ดู CelticCrossConversationTrait:170-173 → เมนูนี้จึงมีไม่เกิน 3 ปุ่มเสมอ)

                    // 👉 (2026-09-27) ลูกค้าคุยเล่นแทนการเลือก → สติกเกอร์มือชี้ "แทน" ประโยคเร่ง
                    //   เจ้าของ: "ใช้รูปมือ แทนการใช้คำพูดเร่งให้เลือกแพคเกจ ... เพื่อให้เหมือนคน"
                    //   ตัดเฉพาะบรรทัด TIER_WAITING_LINE — คำตอบ AI + รายการแพคเกจ + ปุ่มคงเดิม
                    //   ⚠️ สติกเกอร์ต้องตาม "หลัง" กล่องปุ่ม: ถ้าส่งก่อนแล้วปุ่มตกเป็น quick reply
                    //      ข้อความถัดไปจะทำให้ quick reply หายไปจากจอ
                    //   ติดคูลดาวน์ / สวิตช์ปิด / Telegram / หาบรรทัดไม่เจอ → ข้อความเดิมทุกตัวอักษร
                    $nudgeSticker = false;
                    if (($result['action'] ?? '') === 'tier_choice_chitchat' && $fbService instanceof FacebookWebhookService) {
                        $withoutNudge = \App\Services\Fortune\FortuneGestureSender::withoutWaitingLine($menuText);
                        if ($withoutNudge !== null
                            && app(\App\Services\Fortune\FortuneGestureSender::class)->claim(
                                $userId,
                                \App\Services\Fortune\FortuneGestureSender::GESTURE_NUDGE_CHOOSE
                            )) {
                            $menuText = $withoutNudge;
                            $nudgeSticker = true;
                        }
                    }

                    $menuSent = $fbService->sendQuickReplies($userId, $menuText, $buttons, $extra);

                    if ($menuSent && $nudgeSticker) {
                        $fbService->sendSticker($userId, \App\Services\Fortune\FortuneGestureSender::STICKER_NUDGE_CHOOSE);
                    }

                    return $menuSent;
                })(),

                // 🗑️ (2026-07-07) PDPA ลบข้อมูล — กล่องยืนยัน (คำเตือน + ปุ่มยืนยัน/ยกเลิก) / ผลลัพธ์ (text ล้วน)
                'pdpa_delete_confirm' => $fbService->sendQuickReplies($userId, $message, $result['quick_replies'] ?? [], $extra),
                'pdpa_deleted', 'pdpa_delete_cancelled' => $fbService->sendMessage($userId, $message, $extra),

                // 🎂 (2026-09-27) กล่องยืนยันแก้วันเกิด — เดิมตกไป default = ปุ่ม "ถูกต้อง/ยังไม่ใช่" หายเงียบ
                //   ลูกค้าเห็นข้อความให้ยืนยันแต่ไม่มีปุ่มให้กด (FB + LINE เหมือนกัน)
                'birthdate_correction_confirm' => $fbService->sendQuickReplies($userId, $message, $result['quick_replies'] ?? [], $extra),

                // 👤 (2026-07-25) ศูนย์ข้อมูลของฉัน — สรุป + ปุ่มแก้/ลบ (FB)
                'personal_data_summary' => $fbService->sendQuickReplies($userId, $message, $result['quick_replies'] ?? [], $extra),
                'personal_name_ask', 'personal_name_updated', 'personal_name_cancelled',
                'personal_name_failed', 'personal_data_restricted', 'personal_data_empty',
                'personal_data_error' => $fbService->sendMessage($userId, $message, $extra),

                // 📜 (2026-06-06) Consent Gate — รูปกติกา (ถ้ามี) + คำเตือน + ปุ่มยืนยัน (พร้อมบูชาครู/ยกเลิก)
                'consent_gate' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    $imageUrl = $result['consent_image_url'] ?? null;
                    $buttons = $result['quick_replies'] ?? [];
                    // 🔊 (2026-06-26) โหมดรหัสเสียง: ไฟล์เสียงรวม (กติกา+รหัสท้ายคลิป) — ถ้ามี ใช้แทนคลิป static
                    $codeAudioUrl = $result['consent_audio_url'] ?? null;

                    // โหมดรหัสเสียงเน้นเสียง+พิมพ์รหัส → ไม่ต้องส่งรูปกติกา (กล่องปกติยังส่งรูปเหมือนเดิม)
                    if (! empty($imageUrl) && empty($codeAudioUrl)) {
                        try {
                            $fbService->sendImage($userId, $imageUrl);
                            usleep(400000); // ให้รูปมาก่อน text
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('Fortune: consent image FB send failed', ['error' => $e->getMessage()]);
                        }
                    }

                    $consentSent = ! empty($buttons)
                        ? $fbService->sendQuickReplies($userId, $message, $buttons, $extra)
                        : $fbService->sendMessage($userId, $message, $extra);

                    // 🎧 เสียง: โหมดรหัส → ไฟล์รวม (กติกา+รหัส) ; ปกติ → คลิปกติกา static เดิม
                    if (! empty($codeAudioUrl)) {
                        try {
                            $fbService->sendAudio($userId, $codeAudioUrl, $extra);
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::debug('🔊 ConsentCode: ส่งเสียงรวม FB ไม่สำเร็จ', ['error' => $e->getMessage()]);
                        }
                    } elseif (empty($result['suppress_consent_voice'])) {
                        // 📋 (2026-07-11) โหมดแบบสอบถามยืนยันเจตนา ตั้งธง suppress_consent_voice
                        //   → ไม่แนบเสียงกติกา static (การถาม 5 ข้อคือการยินยอมอยู่แล้ว + ส่งหลายข้อ = เสียงซ้ำ)
                        $this->attachSystemVoiceFb($fbService, $userId, 'consent_rules', $extra);
                    }

                    return $consentSent;
                })(),

                // 💰 (2026-05-08) Pricing menu — ส่งกล่องราคา + ปุ่มเริ่มดูดวงทันที
                //   trigger เมื่อลูกค้าถาม "ราคา/อัตรา/กี่บาท" (ไม่ต้องอยู่ใน fortune flow)
                'pricing_menu' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    $pricing = $result['pricing'] ?? [];
                    $deepEnabled = $this->settings->isDeepReadingEnabled();
                    $celticEnabled = (bool) ($pricing['celtic_enabled'] ?? false);
                    $freeEnabled = (bool) ($pricing['free_enabled'] ?? false);

                    // 🎴 (2026-08-23) ลูกค้าถามราคา → ตอบด้วย "การ์ดแพคเกจมีรูป" ชุดเดียวกับ tier_choice
                    //   เดิมจุดนี้ตอบเป็นกล่องข้อความล้วน ทั้งที่การ์ดพร้อมใช้อยู่แล้ว
                    //   = ลูกค้าเห็นหน้าตาคนละแบบกัน แล้วแต่ว่าเดินเข้ามาทางไหน
                    //   ⚠️ freeEnabled → ข้ามการ์ด (ชุดการ์ดไม่มีใบ "ทำนายฟรี" ส่งการ์ดแล้วปุ่มฟรีหายเลย)
                    //   ⚠️ ราคาไม่ตรงรูป/การ์ดล้ม → ตกกลับกล่องข้อความ + quick reply เดิมด้านล่าง
                    $cardSent = false;
                    $introSent = false;
                    if (! $freeEnabled && ($deepEnabled || $celticEnabled)) {
                        try {
                            $celticOnlyIntro = ! $deepEnabled && $celticEnabled;
                            $cardBuilder = app(\App\Services\Fortune\FortunePackageCardBuilder::class);
                            $template = $cardBuilder->facebookTemplate([
                                'deep_enabled' => $deepEnabled,
                                'celtic_enabled' => $celticEnabled,
                                'black_magic_enabled' => (bool) ($pricing['black_magic_enabled'] ?? false),
                                'celtic_only_intro' => $celticOnlyIntro,
                                'deep_price' => $pricing['deep_price'] ?? null,
                                'celtic_price' => $pricing['celtic_price'] ?? null,
                                'deep_window' => $pricing['deep_window'] ?? 7,
                                'qa_window' => $pricing['qa_window'] ?? 15,
                                'q_limit_text' => $pricing['q_limit_text'] ?? 'ไม่จำกัด',
                            ]);

                            // 🖼️ (2026-10-12) ลูกค้าใหม่: ภาพตัวอย่างของที่จะได้ ก่อนข้อความนำ + การ์ด
                            if ($template !== null) {
                                $this->sendSalesShowcaseFacebook($fbService, $userId, $extra, $deepEnabled, $celticEnabled, $pricing['deep_price'] ?? null, $pricing['celtic_price'] ?? null);
                            }

                            // 🚪 ข้อความนำต้องมาก่อนการ์ด — generic template ไม่มีที่ให้ใส่ข้อความ
                            //    ประกอบ template ให้เสร็จก่อนค่อยส่ง intro จะได้ไม่ส่ง intro ทิ้งเปล่า
                            if ($template !== null
                                && $fbService->sendMessage($userId, $cardBuilder->intro($celticOnlyIntro), $extra)) {
                                $introSent = true;
                                $cardSent = (bool) $fbService->sendButtonTemplate($userId, $template, $extra);
                            }

                            if (! $cardSent) {
                                \Illuminate\Support\Facades\Log::warning('FB pricing_menu: การ์ดแพคเกจล้มเหลว — fallback กล่องข้อความ', [
                                    'user_id' => $userId,
                                    'template_null' => $template === null,
                                    'intro_sent' => $introSent,
                                ]);
                            }
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('FB pricing_menu: การ์ดแพคเกจ exception — fallback กล่องข้อความ', [
                                'user_id' => $userId,
                                'err' => $e->getMessage(),
                            ]);
                        }
                    }

                    $buttons = [];
                    if ($freeEnabled) {
                        $buttons[] = ['content_type' => 'text',
                            'title' => '🎁 ทำนายฟรี',
                            'payload' => 'FREE_CARD_START'];
                    }
                    // 🌙 (2026-05-23) Deep 39฿ ปิด — ซ่อนปุ่ม
                    if ($deepEnabled) {
                        $buttons[] = ['content_type' => 'text',
                            'title' => '🔹 เริ่ม 39 บาท',
                            'payload' => 'TIER_DEEP_39'];
                    }
                    if ($celticEnabled) {
                        $buttons[] = ['content_type' => 'text',
                            'title' => 'ดู vip ส่วนตัว 99บาท',
                            'payload' => 'TIER_CELTIC_99'];
                    }

                    if ($cardSent) {
                        $sent = true;
                    } else {
                        // 🚨 intro ออกไปแล้วแต่การ์ดล้ม — ห้ามส่ง $message ยาวตามไปอีก
                        //    (ลูกค้าจะเห็นคำต้อนรับซ้ำ + เมนูเต็ม = สับสนกว่าไม่มีการ์ด)
                        $sent = $fbService->sendQuickReplies(
                            $userId,
                            $introSent ? '👇 กดปุ่มด้านล่างเพื่อเริ่มเลยค่ะ ✨' : $message,
                            $buttons,
                            $extra
                        );
                    }

                    // 🙏 (2026-05-14) AI follow-up — แม่หมออธิบาย "ค่าครู" แบบสนทนา ปรับ tone ตาม persona
                    // Delay 4s ให้กล่องราคาขึ้นก่อน — graceful degradation ถ้า queue ไม่รัน
                    //   🌐 (2026-11-03) FB web-only → ห้าม dispatch (job อธิบาย "ค่าครู" = ข้อความเรื่องเงินเข้า Messenger)
                    //      ปกติไม่ถึงตรงนี้เพราะ egress guard ตัด pricing_menu ไปแล้ว — ชั้นนี้กันกรณีหลุด
                    //      (job ที่ค้างคิวก่อนสลับธง = T10 เช็คซ้ำใน handle())
                    try {
                        if (! $this->fbWebOnlyEgressActive($fbService, $userId)) {
                            \App\Jobs\SendPricingFollowUpJob::dispatch($fbService->getPlatformName(), $userId, $pricing)
                                ->delay(now()->addSeconds(4));
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Pricing followup dispatch fail', ['err' => $e->getMessage()]);
                    }

                    return $sent;
                })(),

                // 💳 (2026-05-14) Payment info — ส่งเลขบัญชี + QR (เมื่อลูกค้าพิมพ์ "ขอเลขบัญชี" / "พร้อมเพย์")
                'payment_info' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // 1. ส่ง QR ก่อน (ถ้ามี) — ลูกค้าจะได้สแกนเลย
                    $qrUrl = $result['payment_qr_url'] ?? null;
                    if ($qrUrl) {
                        try {
                            $fbService->sendImage($userId, $qrUrl);
                            usleep(500000); // 0.5s กัน LINE 429 + ให้ภาพ render ก่อน
                        } catch (\Throwable $e) {
                            Log::warning('Facebook: ส่ง payment QR ไม่สำเร็จ', ['err' => $e->getMessage()]);
                        }
                    }

                    // 2. ส่งข้อความเลขบัญชี
                    return $fbService->sendMessage($userId, $message, $extra);
                })(),

                // 💚 (2026-09-06) ลูกค้าขอไลน์ — ส่ง QR + ปุ่มเพิ่มเพื่อน
                //   เดิม action นี้ตกไป default => ข้อความล้วน ลูกค้าต้องก็อปลิงก์เอง
                //   คนที่แชทอยู่บนคอมยิ่งตัน (กดลิงก์ไม่เด้งเข้าแอป) → ต้องมี QR ให้สแกน
                'line_add_friend' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // 1. QR ก่อน — สแกนจากมือถืออีกเครื่องได้ทันที
                    if (! empty($result['line_qr_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['line_qr_url']);
                            usleep(500000); // 0.5s ให้ภาพ render ก่อนข้อความ
                        } catch (\Throwable $e) {
                            Log::warning('Facebook: ส่ง QR เพิ่มเพื่อน LINE ไม่สำเร็จ', ['err' => $e->getMessage()]);
                        }
                    }

                    // 2. ปุ่มกดเดียวเข้า LINE
                    //   ⚠️ ต้องห่อ attachment/template ให้ครบ — ขาดแล้ว FB ทิ้งกล่องเงียบ
                    //   (บทเรียนเดิมจาก handleFortuneEarnInfo 2026-08-19)
                    $lineUrl = $result['line_url'] ?? null;
                    if ($lineUrl) {
                        $sent = $fbService->sendButtonTemplate($userId, [
                            'attachment' => [
                                'type' => 'template',
                                'payload' => [
                                    'template_type' => 'button',
                                    // FB จำกัด text ของ button template ที่ 640 ตัวอักษร
                                    'text' => mb_substr($message, 0, 620),
                                    'buttons' => [
                                        ['type' => 'web_url', 'title' => '💚 เพิ่มเพื่อน LINE', 'url' => $lineUrl],
                                        ['type' => 'postback', 'title' => '🔮 ดูดวงต่อ', 'payload' => 'FORTUNE_BASIC'],
                                    ],
                                ],
                            ],
                        ], $extra);

                        if ($sent) {
                            return true;
                        }
                    }

                    // 3. Fallback — ข้อความล้วน (ลิงก์ + ไอดีอยู่ในข้อความอยู่แล้ว)
                    return $fbService->sendMessage($userId, $message, $extra);
                })(),

                // 🌍 (2026-08-23) ลูกค้าต่างประเทศถามเรื่องโอน — แนบปุ่ม "จ่ายบัตร" ถ้าเลนบัตรเปิด
                //   ⚠️ ก่อนหน้านี้ตกไป default => sendMessage() = quick_replies ถูกทิ้งเงียบ
                //   ปุ่มสำคัญมากกับเคสนี้: ลูกค้าต่างชาติหลายคน **พิมพ์ไทยไม่ได้**
                //   บอกให้ "พิมพ์ว่า จ่ายบัตร" เฉยๆ = ทางตันสำหรับคนที่ไม่มีคีย์บอร์ดไทย
                'international_payment_info' => ! empty($result['quick_replies'])
                    ? $fbService->sendQuickReplies($userId, $message, $result['quick_replies'], $extra)
                    : $fbService->sendMessage($userId, $message, $extra),

                // 🌍 (2026-08-23) ยืนยันสลับไปจ่ายบัตร — ปุ่มจำเป็น เพราะการกดนี้ "ปิดบิลไทยทิ้ง"
                'foreign_card_confirm' => $fbService->sendQuickReplies($userId, $message, $result['quick_replies'] ?? [
                    ['content_type' => 'text', 'title' => '✅ ยืนยัน จ่ายบัตร', 'payload' => 'CARD_CONFIRM_YES'],
                    ['content_type' => 'text', 'title' => '↩️ ใช้ QR ไทยต่อ', 'payload' => 'CARD_CONFIRM_NO'],
                ], $extra),

                // 🎁 (2026-05-03) ทำนายฟรี — ส่งภาพไพ่ + ข้อความทำนาย + Quick Reply [39][99][ไม่สนใจ]
                'free_card_drawn' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // 1. ส่งภาพไพ่ก่อน (ถ้ามี)
                    if (! empty($result['tarot_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['tarot_image_url']);
                            usleep(500000); // delay 0.5s ให้ภาพปรากฏก่อนข้อความ
                        } catch (\Throwable $e) {
                            // image fail ไม่เป็นไร — ส่งข้อความต่อ
                        }
                    }

                    // 2. ส่งข้อความทำนาย + Quick Reply ตัวเลือก (🌐 localize labels)
                    $deepEnabled = $this->settings->isDeepReadingEnabled();
                    $celticEnabled = (bool) ($this->settings->enable_celtic_cross ?? false);
                    $deepPrice = (int) (FortuneTellingSetting::getSettings()->deep_reading_price ?? 39);
                    $celticPrice = (int) app(CelticCrossService::class)->getPrice();

                    $buttons = [];
                    // 🌙 (2026-05-23) Deep 39฿ ปิด — ซ่อนปุ่ม
                    if ($deepEnabled) {
                        $buttons[] = ['content_type' => 'text',
                            'title' => FortuneLocaleService::lo("🔹 ดูดวง {$deepPrice}฿", "🔹 ເບິ່ງດວງ {$deepPrice}฿"),
                            'payload' => 'TIER_DEEP_39'];
                    }
                    if ($celticEnabled) {
                        // 🛡️ FB QR title cap = 20 chars — เลิก "— " เพื่อ fit ใน 19 chars
                        $buttons[] = ['content_type' => 'text',
                            'title' => FortuneLocaleService::lo("ดู vip ส่วนตัว {$celticPrice}บาท", "💎 ໂອນຄ່າບູຊາຄູ {$celticPrice}฿"),
                            'payload' => 'TIER_CELTIC_99'];
                    }
                    $buttons[] = ['content_type' => 'text',
                        'title' => FortuneLocaleService::lo('🌙 ไม่สนใจ', '🌙 ບໍ່ສົນໃຈ'),
                        'payload' => 'FREE_CARD_DECLINE'];

                    return $fbService->sendQuickReplies($userId, $message, $buttons, $extra);
                })(),

                // 🌙 (2026-05-03) ลูกค้าปฏิเสธ upsell หลังฟรี — คำลา + ปรัชญา (ไม่ฮาร์ดเซล ไม่มีปุ่ม)
                'free_card_declined' => $fbService->sendMessage($userId, $message, $extra),

                // 🎁 (2026-05-03) free flow chitchat / ไพ่จั่วไม่สำเร็จ / AI fail — ส่งข้อความ + Quick Reply เลือก tier
                'free_card_chitchat', 'free_card_draw_failed', 'free_card_ai_failed' => $this->sendFacebookTextWithOptionalQuickReplies($fbService, $richService, $userId, $message, $action, $result, $extra),

                // 🎁 (2026-05-03) ดูคำทำนายฟรีย้อนหลัง — ส่งภาพไพ่ก่อน + ข้อความ
                'view_reading_free' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    if (! empty($result['tarot_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['tarot_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                        }
                    }

                    return $fbService->sendMessage($userId, $message, $extra);
                })(),

                // 🔒 (2026-05-03) Pay-First Gate responses — บิลค้าง resend QR / revive
                //    ใช้ template เดียวกับ pending_payment / celtic_pending_payment (มี QR + ปุ่ม)
                'payment_lock_pending', 'payment_lock_revived' => $this->sendFacebookPaymentResponse($fbService, $richService, $userId, $result),

                // 💳 (2026-05-09) Stripe payment method selection — 2 ปุ่ม QR Thai vs Stripe
                'awaiting_payment_method' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    $qrs = [];
                    foreach (($result['quick_replies'] ?? []) as $qr) {
                        $qrs[] = [
                            'content_type' => 'text',
                            'title' => $qr['label'] ?? $qr['text'] ?? '',
                            'payload' => $qr['payload'] ?? $qr['text'] ?? '',
                        ];
                    }
                    if (empty($qrs)) {
                        $qrs = [
                            ['content_type' => 'text', 'title' => '💚 QR ไทย', 'payload' => 'PAY_METHOD_QR_THAI'],
                            ['content_type' => 'text', 'title' => '💳 บัตร ตปท.', 'payload' => 'PAY_METHOD_STRIPE'],
                        ];
                    }

                    return $fbService->sendQuickReplies($userId, $message, $qrs, $extra);
                })(),

                // 💳 (2026-05-09) Stripe checkout session created — ส่งลิงก์ + Quick Reply กลับไป QR Thai
                'pending_stripe_payment', 'pending_stripe_payment_reminder' => (function () use ($fbService, $userId, $message, $extra) {
                    // FB Quick Reply ไม่ render URL — จึงใช้ text Quick Reply แทน + ลิงก์อยู่ใน body
                    $qrs = [
                        ['content_type' => 'text', 'title' => '💳 จ่ายต่อ', 'payload' => 'STRIPE_RESUME'],
                        ['content_type' => 'text', 'title' => '↩️ ใช้ QR Thai', 'payload' => 'PAY_METHOD_QR_THAI'],
                    ];

                    return $fbService->sendQuickReplies($userId, $message, $qrs, $extra);
                })(),

                // 🗑️ (2026-07-24) ลบ dead render cases: Request-Before-Pay / Pay-Later
                //   ระบบจ่ายทีหลังถูกลบแล้ว (is_request_before_pay คืน false เสมอ)
                //   → action delivery_confirm_prompt/invalid, pay_later_reconfirm/invalid/declined,
                //     delivery_cancelled ไม่ถูกสร้างอีก (มีแต่ pay_later_removed no-op) จึงลบ arm ทิ้ง
                //   ปุ่ม "✅ รับคำทำนาย" ที่เจ้าของถามถึงอยู่ในกลุ่มนี้ (dead แต่ลบให้สะอาด)

                // 💎 deliver_with_qr — ส่งคำทำนาย + QR (ใช้ payment template)
                'deliver_with_qr' => $this->sendFacebookPaymentResponse($fbService, $richService, $userId, $result),

                // 💎 (2026-05-04) bill creation failed — ส่งคำทำนายอย่างน้อยให้ลูกค้าได้อ่าน + แจ้ง error
                'delivery_bill_failed' => (function () use ($fbService, $userId, $message, $result) {
                    if (! empty($result['chart_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['chart_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                        }
                    }

                    return $fbService->sendMessage($userId, $message);
                })(),

                // 🔮 Celtic Cross actions (2026-04-29)
                // pending_payment ของ Celtic → ใช้ template เดียวกับ Deep (ส่ง QR + button)
                // celtic_pending_payment_reuse → resume guard เจอบิลเก่า → ใช้ template เดียวกัน (2026-05-04)
                'celtic_pending_payment', 'celtic_pending_payment_reuse' => $this->sendFacebookPaymentResponse($fbService, $richService, $userId, $result),

                // celtic_card_picked → ส่งรูปไพ่ + ข้อความ + ปุ่ม "เปิดไพ่" สำหรับใบถัดไป
                // ✏️ (2026-05-03) เปลี่ยน label ให้คนแก่เข้าใจชัดเจน + เพิ่มปุ่มสับใหม่
                // 🧾 (2026-06-01) slipok_recovered_celtic — กู้บิลด้วยสลิป → render แบบ celtic (ปุ่ม "เปิดไพ่") ไม่ใช่ default
                // 🧾 (2026-06-07) slipok_approved_celtic + fuzzy_auto_approved_celtic — จ่ายผ่าน SlipOK fallback / SMS-fuzzy
                //   ก็คืน onCelticPaymentConfirmed (promptNextCelticCard) เหมือนกัน → ต้อง render แบบ celtic ด้วย
                //   ไม่งั้นตกไป default = text ล้วน (รูปหาย) ลูกค้าไม่รู้ต้องพิมพ์ "พร้อม" → แอดมินต้อง reset เอง (เคส FTU-260607-P3861)
                // 📌 (2026-09-04) celtic_question_parked — ลูกค้าถามระหว่างยังเปิดไพ่ไม่ครบ
                //   ต้อง render แบบ celtic (มีปุ่ม "เปิดไพ่") ไม่ใช่ default ที่ให้ปุ่ม "ดูดวง 39/99"
                //   ลูกค้าจ่ายแล้ว เห็นปุ่มขายซ้ำ = สับสน (เหตุผลเดียวกับ FTU-260607-P3861)
                'celtic_card_picked', 'celtic_pick_prompt', 'celtic_chitchat_reminder', 'celtic_reset',
                'celtic_restart_hint', 'celtic_already_in_session', 'celtic_question_parked',
                'slipok_recovered_celtic',
                'slipok_approved_celtic', 'fuzzy_auto_approved_celtic' => (function () use ($fbService, $userId, $message, $result, $extra, $action) {
                    // ส่งรูปไพ่ก่อน (ถ้ามี)
                    if (! empty($result['tarot_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['tarot_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                            // ignore image fail
                        }
                    }

                    // 🃏 ปุ่มชัดเจนสำหรับผู้สูงอายุ
                    $reading = $result['reading'] ?? null;
                    $picked = $reading?->getCelticPickedCount() ?? 0;
                    // 🔢 (2026-08-17 owner) "ตอนเปิดไพ่ต้องบอกด้วยว่าเปิดไพ่ใบที่เท่าไหร่"
                    //   เดิมบอกเลขเฉพาะใบแรก ใบ 2-10 เป็น "เปิดไพ่ใบถัดไป" ลอยๆ → ลูกค้าไม่รู้ว่าถึงใบไหน
                    //   ปุ่มนี้คือ "ใบที่จะเปิดต่อไป" = picked+1 (cap 10 กันเลขทะลุถ้าถูก render ตอนครบแล้ว)
                    //   ⚠️ label ปุ่ม FB ไหลกลับมาเป็นข้อความได้ ([[rule_fb_quickreply_label_arrives_as_text]])
                    //      — ปลอดภัย เพราะ matchesCelticReadyKeyword จับ substring "เปิดไพ่" อยู่แล้ว
                    $nextLabel = '🃏 เปิดไพ่ใบที่ '.min($picked + 1, 10);

                    // 🆕 (2026-05-17) ซ่อนปุ่ม "สับใหม่" เมื่อใช้ครบโควต้า 1 ครั้งแล้ว
                    // 🛑 (2026-08-13, owner) ตัดปุ่ม "❌ ยกเลิก" ออกจากขั้นเปิดไพ่ — เหลือแค่
                    //    "เปิดไพ่ใบต่อไป" + "สับใหม่" · ขั้นนี้ลูกค้า **จ่าย 99 มาแล้ว** ปุ่มยกเลิก
                    //    ที่อยู่ติดปุ่มเปิดไพ่คือกับดักนิ้วล้วน ๆ กดพลาดทีเดียว = ทิ้งบิลที่จ่ายแล้ว
                    //    ⚠️ ไม่ได้ปิดทางออก — ปุ่มนี้แค่ยิงข้อความ "ยกเลิก" เข้าไปเฉย ๆ
                    //       (FacebookWebhookController:5535 · CANCEL_FORTUNE → processConversationalMessage('ยกเลิก'))
                    //       ลูกค้าพิมพ์ "ยกเลิก" เองได้ผลเหมือนกันเป๊ะ
                    // 🛡️ (2026-08-17) ครบ 10 ใบแล้ว = อยู่โหมด Q&A → ห้ามโชว์ปุ่มเปิดไพ่
                    //   action 'celtic_already_in_session' มาถึงตอน picked=10 ได้ → เดิม FB โชว์ปุ่ม
                    //   "เปิดไพ่ใบถัดไป" ค้างอยู่ (LINE กันไว้แล้วที่ :2791 แต่ FB ไม่มีด่านนี้)
                    //   พอปุ่มบอกเลขใบจริง ปุ่มค้างจะยิ่งหลอกตา + ป้ายปุ่มที่หลุดเป็นข้อความ
                    //   จะถูกนับเป็น "คำถาม" กินสิทธิ์ ([[rule_nav_noise_never_counts_as_input]])
                    $quickReplies = [];
                    if ($picked < 10) {
                        $quickReplies[] = ['content_type' => 'text', 'title' => $nextLabel, 'payload' => 'CELTIC_READY'];
                        if ($reading && method_exists($reading, 'canShuffleCelticAgain') && $reading->canShuffleCelticAgain()) {
                            $quickReplies[] = ['content_type' => 'text', 'title' => '🔄 สับใหม่', 'payload' => 'CELTIC_RESET'];
                        }
                    }

                    $sent = $fbService->sendQuickReplies($userId, $message, $quickReplies, $extra);

                    // 🎧 (2026-06-21) จ่ายแล้ว → เริ่มเปิดไพ่ใบแรก → เสียง "paid_intro"
                    //   เฉพาะ action "ยืนยันจ่ายเงินแล้ว" (ไม่เล่นซ้ำตอน reset/shuffle/chitchat)
                    //   เสียง "เลือกไพ่ใบต่อไป" (card_pick_howto) เล่นแบบ nudge ตามเวลา (cron) ไม่ inline
                    if ($picked === 0 && in_array($action, ['celtic_pick_prompt', 'slipok_recovered_celtic', 'slipok_approved_celtic', 'fuzzy_auto_approved_celtic'], true)) {
                        $this->attachSystemVoiceFb($fbService, $userId, 'paid_intro', $extra);
                    }

                    return $sent;
                })(),

                // celtic_all_picked → ส่งภาพ composite Celtic Cross + ข้อความขอ Q1
                // 🆕 (2026-05-06) เพิ่ม Quick Reply ปุ่ม "เริ่มถามคำถาม"
                //   ลูกค้าหลังเปิดไพ่ครบ มักงงไม่รู้ต้องทำอะไรต่อ — ปุ่มนี้เป็น UX cue
                'celtic_all_picked' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // ส่งรูปไพ่ใบสุดท้าย (ถ้ามี)
                    if (! empty($result['tarot_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['tarot_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                        }
                    }

                    // ส่งภาพ composite Celtic Cross spread
                    if (! empty($result['celtic_summary_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['celtic_summary_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                        }
                    }

                    // 🛑 (2026-05-14 v2) ลบ "พอแค่นี้" ออกจาก opening — AI ทักเองแล้ว user
                    //   user spec: "เอาปุ่ม พอแค่นี้ออกด้วย" หลังเปิดไพ่เสร็จ
                    //   → ส่ง plain message (AI ใน opening greeting ก็เชิญถามอยู่แล้ว)
                    //   ถ้า trait ส่ง quick_replies มาเฉพาะ → ก็ใช้ตามนั้น (custom case)
                    $ok = ! empty($result['quick_replies'])
                        ? $fbService->sendQuickReplies($userId, $message, $result['quick_replies'], $extra)
                        : $fbService->sendMessage($userId, $message, $extra);

                    // 🐛 (2026-06-21) mark พื้นดวง (seq=1) delivered เมื่อส่งสำเร็จ — กัน
                    //   fortune:celtic-redeliver cron (ทุกนาที) จับ delivered_at=null แล้ว re-push ซ้ำ
                    //   เคสจริง FTU-260621-E2159 (reading 7382): ลูกค้า idle 68s หลังพื้นดวง → cron ส่งซ้ำ 01:52
                    //   fix delivery-confirm 2026-05-28/29 ใส่ให้ celtic_question_answered (Q2+) แต่ตก base-chart path นี้
                    //   idempotent: ตอน all_picked มีแค่ seq=1 ที่ answered → mark seq=1; ส่ง fail = ไม่ mark (ปล่อย cron redeliver ตามเดิม)
                    if ($ok) {
                        try {
                            ($result['reading'] ?? null)?->celticQuestions()
                                ->whereNotNull('answered_at')
                                ->whereNull('delivered_at')
                                ->update(['delivered_at' => now()]);
                        } catch (\Throwable $e) {
                            \Log::debug('FB Celtic all_picked: markDelivered fail (non-blocking)', ['error' => $e->getMessage()]);
                        }

                        // 🎧 เสียงระบบ: อธิบายวิธีกรอกวันเกิด (FB only, ต่อท้าย)
                        $this->attachSystemVoiceFb($fbService, $userId, 'howto_birthdate', $extra);
                    }

                    return $ok;
                })(),

                // 🛑 (2026-05-16) เอาปุ่ม "ถามต่อ" ออก — user spec: ลูกค้าพิมพ์คำถามได้เลย
                //                  เหลือแค่ปุ่ม "ยุติการทำนาย" เพื่อจบ session
                // 🆕 (2026-05-23) celtic_continue = alias หลัง user ยืนยัน "ขอคุยต่อ"
                // 🐛 (2026-05-28) Delivery confirm — capture push result, retry 1x, mark delivered
                //   เคสจริง บิล FTU-260528-E8815: AI ตอบสำเร็จ แต่ push ไม่ถึงลูกค้า เห็นแค่ "ติดขัด"
                //   เดิม FB ไม่เช็คผลส่งเลย → fortune:celtic-redeliver cron จับ delivered_at=null ส่งซ้ำ
                'celtic_question_answered', 'celtic_qa_prompt_resume', 'celtic_continue' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // 🛑 (2026-06-01, user) เอาปุ่ม "เลิกทำนายและสรุปผล" ออก — คนเผลอกดก่อนจบจริง
                    //   ลูกค้ายังจบเองได้ด้วยการ "พิมพ์ เลิก" (handleCelticEndConfirmation จับ เลิก/จบ/พอแล้ว)
                    //   ส่ง plain (sendQuickReplies + [] → fallback sendMessage ภายใน) — คง retry + markDelivered เดิม
                    //
                    // 💬 (2026-08-28) ผ่าเป็นหลายกล่อง เว้นระยะเหมือนคนพิมพ์
                    //   กล่องคำถามแนะนำ (suggestion_box) ยกไปเป็น "กล่องปิดท้าย" ของสายบับเบิ้ล
                    //   ⚠️ ห้ามส่งกล่องแนะนำที่นี่แบบเดิม — มันจะแซงบับเบิ้ล 2..N ไปโผล่ก่อน
                    //   ค่าที่คืนยังเป็นผลของ "กล่องแรก" เหมือนเดิม ⇒ markDelivered/redeliver ไม่เปลี่ยน
                    $reading = $result['reading'] ?? null;

                    $suggestionBox = ! empty($result['suggestion_box']) && ! empty($result['quick_replies'])
                        ? (string) $result['suggestion_box']
                        : null;

                    $ok = $this->sendFacebookBubbles(
                        $fbService,
                        $userId,
                        $message,
                        $extra,
                        $suggestionBox,
                        $suggestionBox !== null ? $result['quick_replies'] : [],
                        $reading?->id,
                    );

                    if ($ok && $reading) {
                        try {
                            // 🐛 (2026-05-29) mark delivered ตรง row by sequence — เลิกเดา orderByDesc
                            //   เคสจริง reading 4211 (บิล H8518): race admin ask + ลูกค้าพิมพ์พร้อมกัน
                            //   + orphan record (AI fail) → orderByDesc mark ผิด row → row ที่ push จริง
                            //   ไม่ถูก mark → cron redeliver ส่งซ้ำ → ลูกค้าเห็นคำตอบ 2 ครั้ง
                            //   ใหม่: mark ตาม sequence ที่ push จริง (ส่งจาก trait/admin)
                            // ไม่มี sequence = ไม่ใช่คำตอบรายข้อ (ชวนถามต่อ / ดีบัก) → ไม่หมายข้อไหนเลย
                            //   เดาเมื่อไหร่ คำตอบที่ยังไม่ถึงลูกค้าจะกลายเป็น "ส่งแล้ว" และไม่มีใครตามส่งให้
                            $seq = $result['sequence'] ?? null;
                            if ($seq !== null) {
                                $reading->celticQuestions()->where('sequence', (int) $seq)->whereNotNull('answered_at')->first()?->markDelivered();
                            }
                        } catch (\Throwable $e) {
                            \Log::debug('FB Celtic: markDelivered fail (non-blocking)', ['error' => $e->getMessage()]);
                        }
                    } elseif (! $ok) {
                        \Log::critical('FB Celtic Q&A: ส่งคำทำนายล้มเหลว — ลูกค้าไม่ได้รับ! (cron จะ re-deliver)', [
                            'user_id' => $userId,
                            'reading_id' => $reading?->id,
                            'msg_preview' => mb_substr($message, 0, 150),
                        ]);
                    }

                    // 🔢 (2026-06-05) กล่องที่ 2 — คำถามแนะนำต่อยอด + ปุ่มเลข 1️⃣2️⃣ (best-effort)
                    //   ⚠️ (2026-08-28) ย้ายไปเป็น "กล่องปิดท้าย" ที่ sendFacebookBubbles ส่งให้แล้ว
                    //      (ทั้งเส้นบับเบิ้ลและเส้นกล่องเดียว) — ส่งซ้ำที่นี่ = ลูกค้าเห็นกล่องแนะนำ 2 หน

                    return $ok;
                })(),

                // 🆕 (2026-05-23) celtic_end_confirm — 2-step confirm dialog ก่อนจบ session
                //    user spec: "ถามก่อนว่าจะเลิกแล้วสรุปเลยจริงไหม เพราะบางคนมือไปกดผิด"
                'celtic_end_confirm' => $fbService->sendQuickReplies($userId, $message, $result['quick_replies'] ?? [
                    ['content_type' => 'text', 'title' => '✅ ใช่ ส่งสรุปเลย', 'payload' => 'CELTIC_END_YES'],
                    ['content_type' => 'text', 'title' => '↩️ ขอคุยต่ออีกหน่อย', 'payload' => 'CELTIC_END_NO'],
                ], $extra),

                // 🆕 (2026-05-17) celtic_typing_only — typing delay 60-120s pattern
                //   Trait dispatch SendCelticDelayedPrediction job แล้ว — channel manager แค่ส่ง typing_on
                //   (typing dot จะหายเองที่ ~20s แต่ยอมรับได้ — sendCelticThinkingAck แจ้งล่วงหน้าว่ารอ 1-2 นาที)
                'celtic_typing_only' => true,

                // 📜 (2026-05-03) Celtic Q&A review — legacy quick-reply list (Q1/Q2)
                'celtic_review_detail', 'celtic_review_not_found' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    if (! empty($result['celtic_summary_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['celtic_summary_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                            // ignore image fail
                        }
                    }

                    return $fbService->sendQuickReplies(
                        $userId,
                        $message,
                        $result['celtic_review_quick_replies'] ?? [
                            ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'MENU_FORTUNE'],
                        ],
                        $extra
                    );
                })(),

                // 💬 (2026-05-14) Celtic chat-style conversation log
                //   user spec: "บันทึกเป็นบทสนทนายาวๆ" — ลบ Q1/Q2/Q3 + quick reply เลือกคำถาม
                //   แสดงสลับ User ↔ แม่หมอจันทรา ตามลำดับเวลา
                //   ถ้ายาว → ส่งหลายข้อความ (overflow) — FB จำกัด ~2000 char/message
                //   🛡️ U1 fix (2026-05-14): propagate $extra ทุก sendImage/sendMessage
                //      กัน silent fail ถ้า flow นี้ถูกเรียกนอก 24h window (scheduled/admin retry)
                'celtic_review_log' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // 🖼️ ส่งภาพก่อน (ที่ระลึก) — ลำดับเดียวกับบทสรุป: ผังดวง → ภาพไพ่ → กราฟชีวิต (2026-10-12)
                    foreach (['chart_image_url', 'celtic_summary_image_url', 'lifegraph_image_url'] as $imgKey) {
                        if (empty($result[$imgKey])) {
                            continue;
                        }
                        try {
                            $fbService->sendImage($userId, $result[$imgKey], null, $extra);
                            usleep(500000);
                        } catch (\Throwable $e) {
                            // ignore image fail
                        }
                    }

                    // ส่ง message แรก (header + บทสนทนาช่วงต้น)
                    $fbService->sendMessage($userId, $message, $extra);

                    // ส่ง overflow messages (ถ้ามี)
                    foreach ((array) ($result['celtic_conversation_overflow'] ?? []) as $segment) {
                        usleep(500000);
                        $fbService->sendMessage($userId, $segment, $extra);
                    }

                    // ส่ง quick reply ปิดท้าย — ตามสถานะ session
                    $canAskMore = (bool) ($result['celtic_can_ask_more'] ?? false);
                    // 🛑 (2026-06-01, user) เอาปุ่ม "เลิกทำนายและสรุปผล" ออก — คนเผลอกดก่อนจบจริง
                    //   ยังคุยต่อได้ / จบเองด้วยการพิมพ์ "เลิก" — เหลือ "ดูดวงใหม่" เฉพาะตอนจบรอบแล้ว
                    $quickReplies = $canAskMore
                        ? []
                        : [
                            ['content_type' => 'text', 'title' => '🔮 ดูดวงใหม่', 'payload' => 'MENU_FORTUNE'],
                        ];

                    usleep(500000);

                    return $fbService->sendQuickReplies(
                        $userId,
                        $canAskMore
                            ? '💬 คุยต่อได้เลยค่ะ — หรือพิมพ์ *"เลิก"* เมื่อพร้อมจบและรับสรุป 🙏'
                            : '🙏 ขอบคุณที่ใช้บริการแม่หมอจันทรานะคะ ✨',
                        $quickReplies,
                        $extra
                    );
                })(),

                // celtic_session_ended → ส่งภาพ Celtic Cross spread (ที่ระลึก) + closing message
                // 🖼️ (2026-05-03) ภาพ composite ส่งตอนจบ ไม่ใช่ตอนเปิดครบ 10 ใบ
                // 🎙️ (2026-05-08) Voice ส่งผ่าน ProcessVoiceSummaryJob async (push หลัง 5-15s)
                //                 ตรงนี้แค่ส่ง image+closing — ไม่ block UI
                'celtic_session_ended' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // 🗺️ (2026-06-08) แผนที่ดาวชะตา (พื้นดวง) ส่งก่อนภาพไพ่ — ตอนสรุป (user spec)
                    if (! empty($result['chart_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['chart_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                            // ignore image fail
                        }
                    }
                    if (! empty($result['celtic_summary_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['celtic_summary_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                            // ignore image fail
                        }
                    }
                    // 📈 (2026-10-12) รูปกราฟชีวิต — ต่อจากภาพไพ่ ก่อนข้อความบทสรุป
                    if (! empty($result['lifegraph_image_url'])) {
                        try {
                            $fbService->sendImage($userId, $result['lifegraph_image_url']);
                            usleep(500000);
                        } catch (\Throwable $e) {
                            // ignore image fail
                        }
                    }

                    // 🎧 (2026-06-20) มีบทสรุปพร้อมอ่านเสียง → แนบปุ่ม "🎧 อ่านให้ฟัง" (กดแทนพิมพ์)
                    //   FB quick reply หายหลังกด 1 ครั้ง = กันกดซ้ำในตัว + handler มี throttle 60s
                    $sent = ! empty($result['voice_on_demand_ready'])
                        ? $fbService->sendQuickReplies($userId, $message, $this->voiceReadQuickReplies(), $extra)
                        : $fbService->sendMessage($userId, $message, $extra);

                    // 🎧 (2026-06-21 owner spec) บทสรุป = ส่งเสียงอัตโนมัติ ไม่ต้องกดเอง
                    //   ปุ่มด้านบนยังอยู่เป็น replay. ลูกค้า active ตอนจบ = อยู่ใน 24 ชม. = ส่งฟรี
                    if (! empty($result['voice_on_demand_ready'])) {
                        $this->autoDispatchSummaryVoice($result['reading'] ?? null, $userId, $fbService->getPlatformName());
                    }

                    // 📦 (2026-08-26) parity กับ LINE — บันทึกว่า Grand Finale ถึงลูกค้าจริงหรือไม่
                    //   📌 [[rule_spam_guard_parity_fb_line]] แก้ฝั่งเดียว = อีกฝั่งเป็นระเบิดเวลา
                    $this->markCelticSummaryDelivery($result['reading'] ?? null, (bool) $sent);

                    // ⭐ (2026-06-17) ชวนรีวิวเพจ FB — ส่ง bubble ปุ่มถัดจากข้อความสรุป VIP (ถ้าเข้าเงื่อนไข)
                    $this->sendReviewInviteFacebook($fbService, $userId, $result, $extra);

                    // 🛒 (2026-08-23) ของเสริมดวงต่อท้ายบทสรุป — ต้องอยู่หลัง $sent เสมอ
                    $this->offerProductsAfterReading($fbService->getPlatformName(), $userId, $result, \App\Models\FortuneProductOffer::TRIGGER_CELTIC_END);

                    return $sent;
                })(),

                // 💬 (2026-08-28) Deep 39 / Celtic 99 — คำตอบระหว่างเซสชันที่จ่ายแล้ว
                //
                //   เดิม action นี้ **ไม่มี arm ฝั่ง FB** → ตกไป default (sendMessage ก้อนเดียว)
                //   ⇒ ลูกค้าได้พรืดเดียวยาว 2,000 ตัว ไม่เหมือนคนพิมพ์ตอบ
                //
                //   ⚠️ จงใจรับ **เฉพาะ pro_session_answer** — พี่น้องของมัน (closed /
                //      exit_confirm / ai_fail / nudge) เป็นข้อความสถานะสั้น ๆ
                //      ผ่าเป็นบับเบิ้ล = ประโยคเดียวถูกหั่นเป็นสองกล่อง ดูเหมือนบอทค้าง
                'pro_session_answer' => $this->sendFacebookBubbles(
                    $fbService,
                    $userId,
                    $message,
                    $extra,
                    null,
                    [],
                    ($result['reading'] ?? null)?->id,
                ),

                // 🌙 (2026-06-17) Deep 39 หมดเวลาทำนาย — ข้อความขอบคุณ + ชวนรีวิว (ถ้าเข้าเงื่อนไข)
                'deep_pro_session_timeout' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    $sent = $fbService->sendMessage($userId, $message, $extra);
                    $this->sendReviewInviteFacebook($fbService, $userId, $result, $extra);

                    // 🛒 (2026-08-23) Deep 39 จบจริงตรงนี้ (ไม่ใช่ตอนส่งคำทำนาย) —
                    //   ตอนส่งคำทำนายเสร็จ ลูกค้ายังมีสิทธิ์ถามต่อ 7 นาที ยิงตอนนั้น = แทรกกลางบทสนทนาที่จ่ายเงินแล้ว
                    $this->offerProductsAfterReading($fbService->getPlatformName(), $userId, $result, \App\Models\FortuneProductOffer::TRIGGER_DEEP_END);

                    return $sent;
                })(),

                // celtic actions ที่เป็น text-only (cancelled, completed, expired, ai_failed, etc.)
                // celtic_resume_qa → resume เข้า AWAITING_QUESTION (ลูกค้าพิมพ์คำถามเอง — ไม่ใส่ปุ่ม)
                'celtic_cancelled', 'celtic_completed', 'celtic_qa_window_expired',
                'celtic_ai_failed', 'celtic_processing', 'celtic_disabled',
                'celtic_question_too_short', 'celtic_pick_failed', 'celtic_reset_denied',
                'celtic_awaiting_payment', 'celtic_bill_creation_failed',
                // 🎧 (2026-06-20) On-demand voice ack/fail — text-only
                'celtic_voice_generating', 'celtic_voice_failed',
                'celtic_resume_qa' => $fbService->sendMessage($userId, $message, $extra),

                // 📚 (2026-05-09) ประวัติบิล — ส่งข้อความ list + Quick Reply ปุ่มเลือกบิล
                //   handleMyBills คืน quick_replies = [['title','text','payload']] (FB format)
                'my_bills_list' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // 📚 (2026-11-15) ปุ่มไปดูประวัติบนเว็บจันทรา — ส่งก่อนรายการ ให้ปุ่มเลือกบิลยังเป็นข้อความสุดท้าย
                    $this->sendFacebookWebHistoryButton($fbService, $userId, $result['web_bills_url'] ?? null, null, $extra);

                    $quickReplies = $result['quick_replies'] ?? [];
                    if (empty($quickReplies)) {
                        return $fbService->sendMessage($userId, $message, $extra);
                    }

                    return $fbService->sendQuickReplies($userId, $message, $quickReplies, $extra);
                })(),

                // ประวัติบิลว่าง — ส่งข้อความ + ปุ่ม "ดูดวง"
                // 📚 (2026-11-15) มีลิงก์เว็บ → การ์ดข้อความเดิม + ปุ่มไปดูประวัติบนเว็บจันทรา · ส่งไม่ได้ค่อยตกแบบเดิม
                'my_bills_empty' => $this->sendFacebookWebHistoryButton($fbService, $userId, $result['web_bills_url'] ?? null, $message, $extra)
                    || $fbService->sendQuickReplies($userId, $message, [
                        ['title' => '🔮 ดูดวงเลย', 'payload' => 'ดูดวง'],
                    ], $extra),

                // อื่นๆ → ส่ง text ธรรมดา
                // 🌍 (2026-06-03) ลูกค้าต่างชาติ — ถามยืนยัน + ปุ่ม "แน่ใจ จ่ายเงินไทยได้"
                'foreign_service_confirm' => $fbService->sendQuickReplies($userId, $message, [
                    ['content_type' => 'text', 'title' => '✅ แน่ใจ จ่ายเงินไทยได้', 'payload' => 'FOREIGN_CONFIRM_PAY'],
                    ['content_type' => 'text', 'title' => '🙏 ไว้คราวหน้า', 'payload' => 'CANCEL_FORTUNE'],
                ], $extra),

                // 💎 (2026-06-23) โอนก่อนบิล + ยอดกำกวม — ถามแพคเกจ 39/99 (Quick Reply ส่ง title เป็น text ให้ gate จับ)
                'prepay_package_choice' => $fbService->sendQuickReplies($userId, $message, $result['quick_replies'] ?? [
                    ['content_type' => 'text', 'title' => '🔹 ดูเชิงลึก 39฿', 'payload' => 'PREPAY_DEEP'],
                    ['content_type' => 'text', 'title' => 'ดู vip ส่วนตัว 99บาท', 'payload' => 'PREPAY_CELTIC'],
                ], $extra),

                // 🌙 (2026-07-31) โหมด daily — ส่งดวงรายวันที่ลูกค้าขอ
                //   quick_replies ว่าง → FacebookWebhookService fallback เป็น sendMessage
                //   พร้อม no_default_qr ให้เอง = ไม่มีปุ่มแพคเกจลอยมาเกาะดวงฟรี
                'daily_horoscope_sent' => (function () use ($fbService, $userId, $message, $result, $extra) {
                    // 🃏 (2026-08-28) กล่อง "ชวนรับดวงฟรี" → ยกเป็นการ์ด 2 ใบ [🎁 ฟรี] + [👑 VIP]
                    //
                    //   เจ้าของสั่ง: "พาไป 2 การ์ด ก่อนดีกว่า ที่มีให้ดูฟรี กับ ดู vip"
                    //   คนที่ **พิมพ์** ว่าอยากดูดวงรายวัน/ขอดูฟรี เคยได้ข้อความล้วน
                    //   ส่วนคนที่ **กดปุ่ม** ได้การ์ดมีรูป — ฟีเจอร์เดียวกัน หน้าตาคนละแบบ
                    //   แล้วแต่ประตูที่เดินเข้ามา (แพทเทิร์นเดิมเป๊ะกับการ์ดแพคเกจ 2026-08-23)
                    //
                    //   🚦 ธง entry_cards ตั้งมาจาก maybeOfferDailyForFreeRequest() เท่านั้น
                    //      ⇒ กล่อง "คำทำนายฉบับเต็ม" ไม่มีธงนี้ จึงไม่มีทางถูกย่อลงการ์ด
                    //      (กล่องนั้นรูปทรงตายตัว 5 ชิ้น ย่อเมื่อไหร่หายเงียบทันที)
                    //
                    //   ⚠️ ปุ่มบนการ์ดคือ DAILY_FREE_START ตัวเดียวกับที่ FB ปุ่มเดิมใช้
                    //      ⇒ กดแล้วไหลเข้า handleDailyShowMine() → รู้วันเกิดได้ดวงเลย /
                    //        ไม่รู้ก็ต่อไปการ์ด 7 วันเกิด — ไม่ต้องแตะ state machine
                    //
                    //   ⚠️ การ์ดล้ม/รูปหาย/สวิตช์ปิด → ตกกลับกล่องข้อความ + quick reply เดิมทั้งดุ้น
                    $sent = false;

                    if (! empty($result['entry_cards']) && ! empty($this->settings->entry_cards_on_chat)) {
                        try {
                            $entryCard = app(\App\Services\Fortune\FortuneEntryCardBuilder::class)->facebookEntry([
                                // คำชวนที่หมุนมาแล้ว (pickDailyFreeOffer) ไปอยู่บนหัวการ์ด
                                // ⇒ ไม่ต้องส่ง intro นำหน้า ไม่งั้นลูกค้าได้ถ้อยคำเดียวกัน 2 กล่องซ้อน
                                'invite_text' => $message,
                                'deep_price' => $this->settings->deep_reading_price ?? null,
                            ]);

                            if ($entryCard !== null) {
                                $sent = (bool) $fbService->sendButtonTemplate($userId, $entryCard, $extra);
                            }

                            if (! $sent) {
                                Log::warning('FB daily: การ์ดทางเข้า 2 ใบล้มเหลว — fallback กล่องข้อความ', [
                                    'user_id' => $userId,
                                    'card_null' => $entryCard === null,
                                ]);
                            }
                        } catch (\Throwable $cardErr) {
                            Log::warning('FB daily: การ์ดทางเข้า 2 ใบ exception — fallback กล่องข้อความ', [
                                'user_id' => $userId,
                                'err' => $cardErr->getMessage(),
                            ]);
                        }
                    }

                    if (! $sent) {
                        $sent = $fbService->sendQuickReplies(
                            $userId,
                            $message,
                            $result['quick_replies'] ?? [],
                            $extra
                        );
                    }

                    // 🛒 (2026-08-23) ของเสริมดวงหลังดวงฟรีรายวัน — คนกลุ่มนี้ยังไม่เคยจ่ายก็ได้เหมือนกัน
                    //   ⚠️ ส่งเป็น "กล่องใหม่ต่อท้าย" ห้ามยัดเข้าไปในกล่องดวงฟรี
                    //     กล่องนั้นมีรูปทรงตายตัว 5 ชิ้น (คำทำนาย + ลิงก์โพสเพจ + อวยพร + หางคำชวน + ปุ่ม VIP)
                    //     ที่ต้องครบทุกครั้ง — แตะข้างในเมื่อไหร่ ชิ้นใดชิ้นหนึ่งหายเงียบทันที
                    //   ⚠️ และห้ามไปแตะ quick_replies เดิม — ที่นั่นตั้งใจไม่มีปุ่มแพคเกจเกาะดวงฟรี
                    if ($sent) {
                        $this->offerProductsLater($fbService->getPlatformName(), $userId, $result);
                    }

                    return $sent;
                })(),

                // 🙏 (2026-09-27) ลูกค้าบอกลา/ขอบคุณ → คำอวยพร แล้วตามด้วยสติกเกอร์ไหว้ (FB · วันละครั้งต่อคน)
                //   เดิมตกไป default = sendMessage เฉย ๆ — คำอวยพรยังเป็นตัวตัดสินผลส่งเหมือนเดิม
                //   สติกเกอร์ล้ม/ติดคูลดาวน์/Telegram = ได้แค่คำอวยพร เหมือนก่อนมีฟีเจอร์นี้
                'farewell_blessing' => (function () use ($fbService, $userId, $message, $extra) {
                    $sent = $fbService->sendMessage($userId, $message ?: 'ระบบกำลังดำเนินการ 🙏', $extra);

                    if ($sent) {
                        app(\App\Services\Fortune\FortuneGestureSender::class)->sendStickerIfAllowed(
                            $fbService,
                            $userId,
                            \App\Services\Fortune\FortuneGestureSender::GESTURE_FAREWELL,
                            \App\Services\Fortune\FortuneGestureSender::STICKER_FAREWELL
                        );
                    }

                    return $sent;
                })(),

                default => $fbService->sendMessage($userId, $message ?: 'ระบบกำลังดำเนินการ 🙏', $extra),
            };

            // Log ถ้าส่งไม่สำเร็จ
            if (! $sent) {
                Log::warning('Facebook sendFacebookResponse: ส่งไม่สำเร็จ, fallback เป็น text', [
                    'action' => $action,
                    'user_id' => $userId,
                ]);
                // Fallback ส่ง text ธรรมดา
                if ($message) {
                    $fbService->sendMessage($userId, mb_substr($message, 0, 2000));
                }
            }

            return $sent;
        } catch (\Exception $e) {
            Log::error('Facebook sendFacebookResponse exception — fallback เป็น text', [
                'action' => $action,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            // Fallback ส่ง text ธรรมดาเสมอ
            $fallbackText = $message ?: 'ระบบกำลังดำเนินการ กรุณารอสักครู่ 🙏';

            return $fbService->sendMessage($userId, mb_substr($fallbackText, 0, 2000));
        }
    }

    // ============================================================
    // Facebook Response Handlers (เทียบเท่า sendLine*Response)
    // ============================================================

    /**
     * Facebook: ส่งคำทำนายพื้นฐาน + Upsell + LINE invite
     */
    protected function sendFacebookBasicDoneResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $message = $result['message'] ?? '';
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';

        // ส่ง Birth Chart ก่อน (ถ้ามี)
        $chartUrl = $result['chart_image_url'] ?? null;
        if ($chartUrl) {
            try {
                $fbService->sendImage($userId, $chartUrl);
                usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่ง chart image ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }

        // ส่งคำทำนาย (text — อาจยาว ต้องแบ่ง)
        if (! empty($message)) {
            // แยก message ออกจากส่วน upsell
            $parts = explode('═══════════════════════', $message);
            $prediction = trim($parts[0] ?? $message);
            if (! empty($prediction)) {
                $fbService->sendMessage($userId, $prediction);
                usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            }
        }

        // ส่ง Upsell Template (ถ้าเปิดดูดวงละเอียด)
        if ($this->settings->isDeepReadingEnabled()) {
            $upsellTemplate = $richService->buildUpsellTemplate($userName, $this->getReadingPrice());

            return $fbService->sendButtonTemplate($userId, $upsellTemplate);
        }

        // ถ้าไม่มี deep reading → ส่ง LINE invite
        $lineInvite = $richService->buildLineInviteTemplate();
        if ($lineInvite) {
            return $fbService->sendButtonTemplate($userId, $lineInvite);
        }

        return true;
    }

    /**
     * Facebook: ส่งข้อมูลชำระเงิน
     * ⚠️ ไม่แก้ logic การจับคู่ SMS — แค่แสดงข้อมูลบิลสวยขึ้น
     */
    /**
     * 🃏 (2026-05-04) Helper: ดึงรายการ image URLs ของไพ่ยิปซีจาก result array
     *
     * รองรับทั้ง 2 รูปแบบ:
     *   - tarot_image_url (single string) — เดิม (เคส single card pick)
     *   - tarot_image_urls (array) — ใหม่ (เคส Pay-Later/Deep view ที่จับหลายใบ)
     *   - reading.getCollectedTarotCards() — fallback ถ้ามี reading
     */
    protected function normalizeTarotImageUrls(array $result): array
    {
        // 1) ถ้ามี tarot_image_urls (array) ใช้เลย
        if (! empty($result['tarot_image_urls']) && is_array($result['tarot_image_urls'])) {
            return array_values(array_filter($result['tarot_image_urls']));
        }

        // 2) ถ้ามี tarot_image_url (single) — wrap เป็น array
        if (! empty($result['tarot_image_url']) && is_string($result['tarot_image_url'])) {
            return [$result['tarot_image_url']];
        }

        // 3) Fallback — ดึงจาก reading.getCollectedTarotCards()
        $reading = $result['reading'] ?? null;
        if ($reading && method_exists($reading, 'getCollectedTarotCards')) {
            try {
                $urls = collect($reading->getCollectedTarotCards())
                    ->pluck('image_url')
                    ->filter()
                    ->values()
                    ->all();

                return $urls;
            } catch (\Throwable $e) {
                // ignore
            }
        }

        return [];
    }

    /**
     * 🧾 (2026-09-16 FTU-260916-C5482) กล่องจ่ายเงินส่งทีละชิ้น — บิลถูกปิด/ถูกจ่ายไประหว่างส่งหรือยัง
     *
     * เคสจริง: webhook กำลังส่งกล่องบิลซ้อน C5482 (ข้อความ → เลขบัญชี → QR → หมายเหตุบิล ~12 วิ)
     *   ระหว่างนั้นอีกโปรเซสกู้บิลที่จ่ายแล้ว Z0948 + reconcile ปิดบิลซ้อนเป็น completed (19:06:37)
     *   แต่ QR (19:06:40) และหมายเหตุบิล (19:06:44) ยังส่งตามออกไป = ทวงเงินบิลที่ยกเลิกแล้ว
     *
     * เช็คสดจาก DB (อ่านคีย์หลัก 3 คอลัมน์) · หยุดเมื่อ completed หรือ is_paid เท่านั้น
     * อ่าน DB ไม่ได้ = ส่งต่อ (fail-open — กล่องจ่ายเงินหายแพงกว่าส่งเกินหนึ่งชิ้น)
     */
    protected function paymentBoxBillClosedMidSend(FortuneReading $reading, string $nextPart): bool
    {
        try {
            $fresh = FortuneReading::query()->whereKey($reading->id)->first(['id', 'conversation_status', 'is_paid']);
        } catch (\Throwable $e) {
            return false;
        }

        if ($fresh === null
            || (! $fresh->is_paid && $fresh->conversation_status !== FortuneReading::STATUS_COMPLETED)) {
            return false;
        }

        Log::info('Facebook: บิลถูกปิด/จ่ายระหว่างส่งกล่องจ่ายเงิน → หยุดส่งชิ้นที่เหลือ', [
            'reading_id' => $reading->id,
            'bill_reference' => $reading->bill_reference,
            'status' => $fresh->conversation_status,
            'is_paid' => (bool) $fresh->is_paid,
            'skipped_from' => $nextPart,
        ]);

        return true;
    }

    protected function sendFacebookPaymentResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $reading = $result['reading'] ?? null;
        $message = $result['message'] ?? '';

        // 🧾 (2026-09-16) จำไว้ว่าเริ่มส่งตอนบิลยังเปิดอยู่ — ถ้าระหว่างทางถูกปิด/ถูกจ่าย ให้หยุดชิ้นที่เหลือ
        //   เส้นเก่าที่ส่งกล่องนี้กับบิลที่ปิดอยู่แล้วตั้งแต่ต้น (deliver_with_qr) ไม่ถูกแตะ
        $watchBill = $reading instanceof FortuneReading
            && ! $reading->is_paid
            && $reading->conversation_status !== FortuneReading::STATUS_COMPLETED;
        $billClosed = fn (string $part): bool => $watchBill && $this->paymentBoxBillClosedMidSend($reading, $part);

        // 🃏 ส่งรูปไพ่ยิปซีก่อน (ถ้ามี) — รองรับทั้ง single (tarot_image_url) และ array (tarot_image_urls)
        //    draw_tarot_card action: tarot_image_url (single — สำหรับเคส single card pick)
        //    Pay-Later/Deep view: tarot_image_urls (array — ทุกใบที่ลูกค้าจับ)
        $tarotImageUrls = $this->normalizeTarotImageUrls($result);
        foreach ($tarotImageUrls as $idx => $imgUrl) {
            try {
                $fbService->sendImage($userId, $imgUrl);
                usleep(500000); // 0.5s
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่งรูปไพ่ยิปซีไม่สำเร็จ (payment)', [
                    'error' => $e->getMessage(),
                    'image_url' => $imgUrl,
                    'card_index' => $idx,
                ]);
            }
        }

        // ส่ง Birth Chart (ถ้ามี)
        $chartUrl = $result['chart_image_url'] ?? null;
        if ($chartUrl) {
            try {
                $fbService->sendImage($userId, $chartUrl);
                usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่ง chart image ไม่สำเร็จ (payment)', ['error' => $e->getMessage()]);
            }
        }

        // ✅ ส่งข้อมูลบิล + QR เป็นชุดเดียว (ไม่ซ้ำกับ Payment Template)
        // ส่งเฉพาะ text ข้อมูลบิล (ไม่ส่ง Payment Template อีก เพราะข้อมูลซ้ำ)
        if (! empty($message)) {
            if ($billClosed('bill_text')) {
                return true;
            }
            $fbService->sendMessage($userId, $message);
            usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
        }

        // 🆕 (2026-05-31) ส่งเลขบัญชีเป็น "บับเบิลเดี่ยว" เลขล้วนๆ — ผู้สูงอายุกดค้างคัดลอกได้ง่าย
        //   (เลขใส่ dash แล้วจาก getCopyableAccountNumber → กัน FB auto-QR, banking app ตัด dash เอง)
        $copyableAccount = $result['copyable_account'] ?? null;
        if (! empty($copyableAccount)) {
            if ($billClosed('copyable_account')) {
                return true;
            }
            try {
                $fbService->sendMessage($userId, $copyableAccount);
                usleep(500000); // 0.5s กัน LINE/FB rate limit
            } catch (\Throwable $e) {
                Log::warning('Facebook: ส่งเลขบัญชี (copyable) ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }

        // ส่งภาพ QR Code โอนเงิน (ถ้ามี) — ส่งครั้งเดียว
        $paymentQrUrl = $result['payment_qr_url'] ?? null;
        if ($paymentQrUrl) {
            if ($billClosed('qr_image')) {
                return true;
            }
            try {
                $fbService->sendImage($userId, $paymentQrUrl);
                usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่ง QR Code ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }

        // 🌙 (2026-05-31) ส่งข้อความปิดท้าย "โอนแล้วรอ" เป็น text ธรรมดา (ไม่มีปุ่ม — user request)
        //   เดิมเป็น button template [✅ แจ้งโอนแล้ว][❌ ยกเลิก] → เอาปุ่มออก (คนแก่สับสน)
        //   แจ้งโอน = SMS auto-match เปิดไพ่ให้เอง / ยกเลิก = ลูกค้าพิมพ์ "ยกเลิก" ได้
        if ($reading) {
            if ($billClosed('payment_note')) {
                return true;
            }
            $paymentNote = $richService->buildPaymentInstructionText($reading);
            if (! empty($paymentNote)) {
                return $fbService->sendMessage($userId, $paymentNote);
            }
        }

        return true;
    }

    /**
     * Facebook: ส่งคำทำนายละเอียดเสร็จ + LINE invite + affiliate
     */
    protected function sendFacebookCompletedResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $message = $result['message'] ?? '';

        // 🃏 (2026-05-04) ส่งรูปไพ่ยิปซีก่อน chart — user request
        $tarotImageUrls = $this->normalizeTarotImageUrls($result);
        foreach ($tarotImageUrls as $imgUrl) {
            try {
                $fbService->sendImage($userId, $imgUrl);
                usleep(500000);
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่งรูปไพ่ยิปซีไม่สำเร็จ (completed)', ['error' => $e->getMessage()]);
            }
        }

        // ส่ง Birth Chart ก่อน (ถ้ามี)
        $chartUrl = $result['chart_image_url'] ?? null;
        if ($chartUrl) {
            try {
                $fbService->sendImage($userId, $chartUrl);
                usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่ง chart image ไม่สำเร็จ (completed)', ['error' => $e->getMessage()]);
            }
        }

        // ส่งคำทำนาย (text)
        if (! empty($message)) {
            $fbService->sendMessage($userId, $message);
            usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
        }

        // 🌙 (2026-05-08 v3) ถ้าเปิด Pro Session ไป suppress Reading Complete Template
        //    เพื่อไม่ให้ปุ่ม "เพิ่ม LINE / เชิญเพื่อน" รบกวน Pro Session opening msg
        //    Pro Session takes over UX จนกว่าจะหมดเวลาหรือลูกค้าจบ session
        if (! empty($result['suppress_complete_template'] ?? false)) {
            return true;
        }

        // ส่ง Reading Complete Template + LINE invite + affiliate
        $completeTemplate = $richService->buildReadingCompleteTemplate();

        return $fbService->sendButtonTemplate($userId, $completeTemplate);
    }

    /**
     * Facebook: ส่งข้อความ + Quick Replies ตาม action
     */
    /**
     * Facebook: ส่งรูปไพ่ยิปซีก่อน + Quick Replies เลือกคำถาม
     */
    protected function sendFacebookQuestionWithTarotImage(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, string $message, string $action, array $result): bool
    {
        // ✅ ส่งรูปไพ่ยิปซีก่อน (ถ้ามี)
        $tarotImageUrl = $result['tarot_image_url'] ?? null;
        if ($tarotImageUrl) {
            try {
                $fbService->sendImage($userId, $tarotImageUrl);
            } catch (\Exception $imgErr) {
                Log::warning('Facebook: ส่งรูปไพ่ยิปซีไม่สำเร็จ', [
                    'error' => $imgErr->getMessage(),
                    'image_url' => $tarotImageUrl,
                ]);
            }
        }

        return $this->sendFacebookWithQuickReplies($fbService, $richService, $userId, $message, $action);
    }

    protected function sendFacebookWithQuickReplies(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, string $message, string $action): bool
    {
        $quickReplies = $richService->getQuickRepliesForAction($action);

        if (! empty($quickReplies) && ! empty($message)) {
            return $fbService->sendQuickReplies($userId, $message, $quickReplies);
        }

        return $fbService->sendMessage($userId, $message ?: 'พิมพ์คำถามมาได้เลย 🔮');
    }

    /**
     * Facebook: ขอวันเกิด
     */
    protected function sendFacebookBirthdateResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        // 🌙 (2026-06-08) ถ้ามีข้อความ (เช่น "✅ ตัดบิลเรียบร้อยแล้ว ... 🪄 ขอวันเกิด" จาก pay-first / recover)
        //   → ส่งเป็นข้อความ text ที่เห็นชัด แทน Button Template (การ์ดสีเทา)
        //   เดิม: ทิ้ง $result['message'] + ส่ง template ที่มีแค่ "ขอวันเกิด" → ลูกค้า "ไม่เห็นบล็อกตัดบิลแล้ว"
        //   + การ์ดเทากลมกลืน → ลูกค้า (ที่มัวส่งสลิป) ไม่รู้ว่าเริ่มขั้นรับวันเกิดแล้ว
        //   user 2026-06-08: "รับวันเกิดต้องเกิดหลังบล็อกตัดบิลเสมอ + บล็อกเทาเห็นไม่ชัด"
        $message = trim((string) ($result['message'] ?? ''));
        if ($message !== '') {
            return $fbService->sendMessage($userId, $message);
        }

        // ไม่มีข้อความ (ขอวันเกิดแบบ generic ก่อนจ่าย) → ใช้ Button Template เดิม
        $template = $richService->buildBirthdatePromptTemplate($this->getReadingPrice());

        return $fbService->sendButtonTemplate($userId, $template);
    }

    /**
     * Facebook: เช็คสิทธิ์ดูดวง
     */
    protected function sendFacebookCheckRemainingResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        // ดึงข้อมูลจาก result
        $remaining = $result['remaining'] ?? 0;
        $maxFree = $result['max_free'] ?? (int) ($this->settings->max_free_readings ?? 3);
        $todayCount = $result['today_count'] ?? 0;

        $template = $richService->buildCheckRemainingTemplate($remaining, $maxFree, $todayCount);

        return $fbService->sendButtonTemplate($userId, $template);
    }

    /**
     * Facebook: หมดสิทธิ์ฟรี
     */
    protected function sendFacebookAiLimitResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $message = $result['message'] ?? '';

        // ส่ง text ข้อความเดิม
        if (! empty($message)) {
            $fbService->sendMessage($userId, $message);
            usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
        }

        $template = $richService->buildAiLimitTemplate($this->getReadingPrice());

        return $fbService->sendButtonTemplate($userId, $template);
    }

    /**
     * Facebook: บิลหมดอายุ
     */
    protected function sendFacebookPaymentExpiredResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $message = $result['message'] ?? '';

        if (! empty($message)) {
            $fbService->sendMessage($userId, $message);
            usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
        }

        $template = $richService->buildPaymentExpiredTemplate();

        return $fbService->sendButtonTemplate($userId, $template);
    }

    /**
     * Facebook: ปฏิเสธ/ยกเลิก
     */
    protected function sendFacebookDeclinedResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $message = $result['message'] ?? '';

        if (! empty($message)) {
            $fbService->sendMessage($userId, $message);
            usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
        }

        $template = $richService->buildDeclinedTemplate();

        return $fbService->sendButtonTemplate($userId, $template);
    }

    /**
     * Facebook: Help / Welcome
     */
    protected function sendFacebookHelpResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        // 🤐 (2026-09-08) ถูกด่านสแปมปิดปาก → ตอบได้ครั้งเดียวต่อคูลดาวน์ แล้วเงียบ
        if ($this->shouldMuteFilteredReply($fbService->getPlatformName(), $userId, $result)) {
            return true;
        }

        // 🔒 Guard: ถ้าลูกค้ามีบิลค้าง / กำลังประมวลผล / มีคำทำนายเสร็จแล้ว
        //   → ห้ามแสดง welcome bubble — ตอบ contextual message แทน
        $contextual = $this->buildActiveBillContextMessage($fbService->getPlatformName(), $userId);
        if ($contextual !== null) {
            return $fbService->sendQuickReplies($userId, $contextual['message'], $contextual['quick_replies'] ?? []);
        }

        $userName = $result['user_name'] ?? 'คุณ';
        // 🩹 (2026-05-04) pass userId เพื่อให้ buildWelcomeTemplate ตรวจ hasUsedFreeCard
        $template = $richService->buildWelcomeTemplate($userName, $userId);

        return $fbService->sendButtonTemplate($userId, $template);
    }

    /**
     * Facebook: เตือนชำระเงิน
     */
    protected function sendFacebookWaitingPaymentResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $message = $result['message'] ?? '';

        // ส่ง text + Quick Replies "เช็คสถานะ / ยกเลิก" — ผู้ใช้กดปุ่มแทนพิมพ์เอง
        // (เพราะถ้าพิมพ์เองอาจหลงทาง)
        return $fbService->sendQuickReplies($userId, $message ?: 'รอชำระเงิน', [
            ['content_type' => 'text', 'title' => '🔍 เช็คสถานะ', 'payload' => 'CHECK_PAYMENT_STATUS'],
            ['content_type' => 'text', 'title' => '❌ ยกเลิก', 'payload' => 'CANCEL_FORTUNE'],
        ]);
    }

    /**
     * Facebook: ยืนยันชำระเงินสำเร็จ
     */
    protected function sendFacebookPaymentConfirmedResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $template = $richService->buildPaymentConfirmedTemplate();

        return $fbService->sendButtonTemplate($userId, $template);
    }

    /**
     * Facebook: แชร์ลิงก์เชิญเพื่อน
     */
    protected function sendFacebookShareResponse(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        // 🌙 (2026-06-18, user) เลิกใช้ buildAffiliateShareTemplate (FB referral link เดิม = บัค/กล่องไม่สวย)
        //   → ส่งทุกคนที่อยากทำการตลาด/แนะนำเพื่อน ไปทำผ่าน LINE (Flex สวย + ระบบ referral ครบ)
        //   เดิม: if ($referralUrl) buildAffiliateShareTemplate($referralUrl) — mark ออก ใช้ LINE invite เป็นหลัก
        $lineInvite = $richService->buildLineInviteTemplate();
        if ($lineInvite) {
            return $fbService->sendButtonTemplate($userId, $lineInvite);
        }

        return $fbService->sendMessage($userId, $result['message'] ?? '💚 เชิญแอดไลน์ของแม่หมอเพื่อทำการตลาด/แนะนำเพื่อนผ่าน LINE ได้เลยค่ะ ✨');
    }

    /**
     * Facebook: ส่ง text + Quick Replies (ถ้ามี) สำหรับ actions ทั่วไป
     *
     * ใช้กับ actions ที่ไม่ต้องการ Button Template เช่น:
     * keyword_matched, ai_chat_response, error, ฯลฯ
     */
    protected function sendFacebookTextWithOptionalQuickReplies(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, string $message, string $action, array $result, array $extra = []): bool
    {
        if (empty($message)) {
            $message = 'ระบบกำลังดำเนินการ 🙏';
        }

        // 🕐 (2026-05-17) Human-like delay 15s — เฉพาะ chitchat บน FB
        //   user spec: "ดีเลย์ 15 วินาที ยกเว้น ดูดวง/แพคเกจ/keyword command (เมนู)"
        //   - ai_chat_response = chitchat → delay
        //   - keyword_matched / payment_info / view_reading_* / etc. → ตอบทันที
        //   - LINE ไม่ delay (LINE ช้าอยู่แล้ว — user spec)
        if ($action === 'ai_chat_response') {
            $this->humanLikeDelayFb($fbService, $userId, 15);
        }

        // 🔍 Strip control tags ที่ไม่ควรโชว์ให้ลูกค้า (เผื่อหลุดจาก service layer)
        $offerFortune = (bool) ($result['offer_fortune'] ?? false);
        if (mb_strpos($message, '[OFFER_FORTUNE]') !== false) {
            $offerFortune = true;
            $message = trim(str_replace('[OFFER_FORTUNE]', '', $message));
        }

        // 🃏 (2026-05-04) ส่งรูปไพ่ยิปซีก่อน chart (ถ้ามี) — เห็นไพ่ก่อนเข้าคำทำนาย
        //    user request: "การดูแบบ 39 ต้องส่งรูปไพ่ที่จับได้ด้วย ตอนนี้มีแต่กราฟดวงดาว"
        // 🌙 (2026-06-08) action 'processing' = ตอน "เปิดไพ่" ของ ดูดวง 39 (พื้นดวง) — ยังไม่ส่งรูป
        //    ส่งรูป "ไพ่ + ดวงดาว" ครั้งเดียวพร้อมคำทำนาย ตอน delivery (view_reading_deep)
        //    user 2026-06-08: "ส่งครั้งเดียวพร้อมกันกับคำทำนาย ทั้งไพ่ทั้งแผนที่ดวงดาว"
        //    เดิม: รูปไพ่ออกตอนเปิด (processing) + ออกซ้ำตอนส่งคำทำนาย (view_reading_deep) + ดวงดาว = เยอะ
        //   🃏 (2026-07-25) 'deep_card_drawn' = action ใหม่ที่แยกออกจาก 'processing' — ต้อง skip เหมือนกัน
        $skipDrawImages = in_array($action, ['processing', 'deep_card_drawn'], true);
        $tarotImageUrls = $skipDrawImages ? [] : $this->normalizeTarotImageUrls($result);
        foreach ($tarotImageUrls as $imgUrl) {
            try {
                $fbService->sendImage($userId, $imgUrl);
                usleep(500000); // 0.5s
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่งรูปไพ่ยิปซีไม่สำเร็จ (text+options)', ['error' => $e->getMessage()]);
            }
        }

        // ส่ง chart image ก่อน (ถ้ามี)
        $chartUrl = $skipDrawImages ? null : ($result['chart_image_url'] ?? null);
        if ($chartUrl) {
            try {
                $fbService->sendImage($userId, $chartUrl);
                usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่ง chart ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }
        // 📈 (2026-10-12) รูปกราฟชีวิต (บิล 39) — ต่อจากรูปผัง · ทางส่งที่ไม่ได้ใส่ key มา (reply/ดูคำทำนายล่าสุด) อ่านจาก state ของบิล
        $lifeGraphUrl = $skipDrawImages ? null : ($result['lifegraph_image_url'] ?? null);
        if ($lifeGraphUrl === null && ! $skipDrawImages && $chartUrl && ($result['action'] ?? '') === 'view_reading_deep'
            && ($result['reading'] ?? null) instanceof \App\Models\FortuneReading) {
            $lifeGraphUrl = $result['reading']->getConversationState('lifegraph_image_url');
        }
        if ($lifeGraphUrl) {
            try {
                $fbService->sendImage($userId, $lifeGraphUrl);
                usleep(500000);
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่งรูปกราฟชีวิตไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }

        // ส่ง QR code (ถ้ามี)
        $paymentQrUrl = $result['payment_qr_url'] ?? null;
        if ($paymentQrUrl) {
            // 🩹 (2026-06-22) เดิมไม่เช็ค return ของ sendMessage แล้ว return true เสมอ
            //   → ถ้า text บิล/ยอดโอนส่งไม่สำเร็จ (เช่น user เกิน 24 ชม.) จะเงียบ มองไม่เห็นใน log
            //   เก็บค่าไว้ log เตือน (ยังคง return true เพราะตัว QR image คือชิ้นสำคัญ + กันเปลี่ยน flow caller)
            $qrTextSent = $fbService->sendMessage($userId, $message, $extra);
            if (! $qrTextSent) {
                Log::warning('Facebook: ส่งข้อความ QR/ยอดโอน (text) ไม่สำเร็จ', [
                    'user_id' => $userId,
                    'action' => $action,
                ]);
            }
            usleep(500000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            try {
                $fbService->sendImage($userId, $paymentQrUrl);
            } catch (\Exception $e) {
                Log::warning('Facebook: ส่ง QR ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }

            return true;
        }

        // เช็คว่ามี Quick Replies สำหรับ action นี้ไหม
        $quickReplies = $richService->getQuickRepliesForAction($action);

        // ⚡ Fallback quick replies สำหรับ actions ที่ RichMessageService ไม่ได้ครอบคลุม
        // เพื่อให้ UX สอดคล้องกับ LINE (ปุ่ม "คุยกับแม่หมอ" เสมอ)
        if (empty($quickReplies)) {
            $quickReplies = $this->getFacebookFallbackQuickReplies($action, $result, $offerFortune);
        }

        // 🔀 (2026-07-27) โหมด transfer — แนบปุ่มไปเว็บ/LINE ท้ายข้อความคุยเล่นของ AI
        //    เจ้าของเคาะข้อ 6: "ไม่กดปุ่ม → AI คุยปกติ + ปุ่มท้าย" — เดิมสร้างปุ่มไว้แล้ว
        //    (buildTransferQuickReplies) แต่ไม่มีใครเรียก = ลูกค้าที่คุยเรื่อยเปื่อย
        //    ไม่มีทางไปเว็บ/LINE เลยจนกว่าจะพิมพ์คำที่เข้าเกณฑ์ "ขอดูดวง"
        //    ทับของเดิมโดยตั้งใจ — ในโหมดนี้ปุ่มเดิมชวนดูดวงในแชท = พูดสวนกล่อง
        $transferQr = $this->buildTransferQuickRepliesFor($action, $userId, $richService, $fbService->getPlatformName());
        if ($transferQr !== null) {
            $quickReplies = $transferQr;
        }

        // 🌐 (2026-11-03) FB web-only — ปุ่มขาย/เริ่มดูดวงในแชท (รวม [OFFER_FORTUNE]) → WEB_ROOM
        //    ⚠️ ทำหลังทุกขั้นที่ประกอบปุ่ม — ปุ่มจาก RichMessageService/fallback/transfer ต้องผ่านตัวกรองหมด
        if ($this->fbWebOnlyEgressActive($fbService, $userId)) {
            $quickReplies = $this->filterFbWebOnlyQuickReplies((array) $quickReplies, $offerFortune);
        }

        $sent = ! empty($quickReplies)
            ? $fbService->sendQuickReplies($userId, $message, $quickReplies, $extra)
            : $fbService->sendMessage($userId, $message, $extra);

        // 🔐 (รีวิว) FB web-only: ข้อความมีคำเรื่องเงิน → ด่านชั้นส่ง (T9) บล็อกทั้งข้อความ = ลูกค้าได้ความเงียบ
        //    → ส่งกล่องพาไปห้องแม่หมอแทน (ไม่มีคำเงิน) ให้ลูกค้ามีทางไปต่อเสมอ · LINE/Telegram ไม่เข้าเงื่อนไขนี้
        if (! $sent
            && empty($result['web_handoff'])
            && \App\Services\FacebookWebhookService::containsMoneyText($message)
            && $this->fbWebOnlyEgressActive($fbService, $userId, $result['reading'] ?? null)) {
            Log::warning('🌐 FB web-only: ข้อความถูกด่านเงินชั้นส่งบล็อก — ส่งกล่องห้องแม่หมอแทนความเงียบ', [
                'user_id' => $userId,
                'action' => $action,
            ]);

            return $this->sendFbWebOnlyEgressHandoff($fbService, $userId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, $action, $extra);
        }

        // 🌙 (2026-05-22) Pro Session follow-up — กล่องที่ 2 บอก "หมออยู่ตอบเพิ่ม 10 นาที"
        //   User spec 2026-05-22: "กล่องข้อความต่อท้ายคำทำนายเพิ่มว่า
        //                          หมอจะอยู่ตอบเพิ่มให้อีก 10 นาที มีอะไรให้รีบถาม"
        //   เฉพาะกรณี caller request โดยตั้ง flag — กัน follow-up พ่นใส่ action อื่น
        if ($sent && ! empty($result['send_pro_session_followup'])) {
            $this->sendFacebookProSessionFollowUp($fbService, $userId, $result, $extra);
        }

        return $sent;
    }

    /**
     * 🔀 (2026-07-27) ปุ่ม "ไปดูดวงฟรีที่เว็บ/LINE" ท้ายข้อความ AI (โหมด transfer เท่านั้น)
     *
     * คืน null = ไม่ต้องแทน (โหมด classic / ไม่ใช่ FB / action ที่ไม่ควรแนบ /
     * ลูกค้ายืนยันขอดูในแชทนี้แล้ว = เคารพการตัดสินใจ ไม่ตื๊อต่อ)
     *
     * @param  string  $userId  PSID
     * @return array<int,array<string,string>>|null
     */
    protected function buildTransferQuickRepliesFor(string $action, string $userId, FacebookRichMessageService $richService, string $platform = self::PLATFORM_FACEBOOK): ?array
    {
        // เฉพาะข้อความคุยทั่วไป — ห้ามแตะ action ที่เป็นเงิน/โฟลที่ทำอยู่
        if (! in_array($action, ['ai_chat_response', 'keyword_matched'], true)) {
            return null;
        }

        // ✈️ (2026-09-13) โหมดชวนย้ายช่องทางเป็นของลูกค้า FB เท่านั้น — ลูกค้า Telegram ห้ามได้ปุ่มชวนย้าย
        if ($platform !== self::PLATFORM_FACEBOOK) {
            return null;
        }

        // 🌐 (2026-11-03) FB web-only — ปุ่มท้ายข้อความคุยเล่น = "🌙 เข้าห้องแม่หมอ" ปุ่มเดียว
        //    (ไม่มี TRANSFER_GO / TRANSFER_GO_LINE — ไม่มีทางไป LINE และไม่มี "ดูดวงฟรี")
        //    ไม่สนโหมด/rollout/ทางถอย — web-only ครอบลูกค้า FB 100%
        try {
            if ((new \App\Services\Fortune\FortuneBotMode($this->settings))->fbWebOnlyFor(self::PLATFORM_FACEBOOK, $userId)) {
                return \App\Services\Fortune\WebHandoffCopy::webRoomQuickReply();
            }
        } catch (\Throwable $e) {
            // fail-closed ในบริบท FB: เช็คไม่ได้ = ใช้ปุ่มห้องแม่หมอ (ไม่ตกไปปุ่มขาย)
            return \App\Services\Fortune\WebHandoffCopy::webRoomQuickReply();
        }

        try {
            $mode = new \App\Services\Fortune\FortuneBotMode($this->settings);

            // ครอบทั้ง: โหมด/ช่องทาง/rollout · ลูกค้าเลือกอยู่แชทแล้ว · มีบิลหรือโฟลค้างอยู่
            // (คนที่จ่ายเงินแล้วคุยต่อใน Pro Session ต้องได้ปุ่มเดิม ไม่ใช่ปุ่ม "ดูดวงฟรี")
            if (! $mode->shouldNudgeToTransfer('facebook', $userId)) {
                return null;
            }

            return $richService->buildTransferQuickReplies($userId);
        } catch (\Throwable $e) {
            // fail-safe: ปุ่มพังต้องไม่ทำให้ข้อความไม่ถูกส่ง
            Log::warning('Transfer: สร้างปุ่มท้ายข้อความไม่สำเร็จ', ['err' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * 🌐 (2026-11-03) ผู้รับ FB คนนี้อยู่ใต้ FB web-only ไหม (ระดับ egress)
     *
     * - sender ไม่ใช่ facebook (Telegram ที่ใช้ตัวเรนเดอร์เดียวกัน) → false เสมอ
     * - ตัดสินด้วย FortuneBotMode::fbWebOnlyFor (id LINE/tg_ = false, PSID = ดูธง)
     * - เช็คพังในบริบท FB → true (fail-closed ห้ามตกไปเรนเดอร์ของขาย)
     *
     * @param  mixed  $reading  บิลที่เกี่ยวข้อง (ถ้ามี — platform ของบิลใช้ประกอบการ resolve)
     */
    protected function fbWebOnlyEgressActive(FortuneMessengerSender $fbService, string $userId, mixed $reading = null): bool
    {
        if ($fbService->getPlatformName() !== self::PLATFORM_FACEBOOK) {
            return false;
        }

        try {
            return (new \App\Services\Fortune\FortuneBotMode($this->settings))->fbWebOnlyFor(
                self::PLATFORM_FACEBOOK,
                $userId,
                $reading instanceof FortuneReading ? $reading : null
            );
        } catch (\Throwable $e) {
            Log::critical('🌐 FB web-only egress: เช็คธงไม่ได้ — ถือว่าเปิด (fail-closed)', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return true;
        }
    }

    /**
     * 🌐 (2026-11-03) ด่าน egress — action เงิน/ทำนายใต้ FB web-only → ส่งกล่องพาไปห้องแม่หมอแทน
     *
     * กติกา:
     *  - ผลที่มาจาก sendWebHandoff (web_handoff=true) → ผ่านเสมอ
     *  - action ใน FB_WEB_ONLY_SALE_ACTIONS หรือผลที่พก QR จ่ายเงิน → บล็อกเสมอ (แม้ legacy-paid)
     *  - action ใน FB_WEB_ONLY_READING_ACTIONS → บล็อกเว้นแต่บิลในผลจ่ายแล้ว หรือ fbLegacyPaidInFlight
     *  - อื่น ๆ (คุยเล่น, ยืนยันสลิป, PDPA, ส่งคำทำนายที่จ่ายแล้ว ฯลฯ) → ผ่าน
     *
     * @return bool|null null = ไม่บล็อก (ให้เรนเดอร์ตามเดิม) · bool = บล็อกแล้ว ผลการส่งกล่องแทน
     */
    protected function maybeBlockFbWebOnlyEgress(FortuneMessengerSender $fbService, string $userId, array $result, array $extra = []): ?bool
    {
        if (! empty($result['web_handoff'])) {
            return null;
        }

        $action = (string) ($result['action'] ?? 'unknown');
        $carriesPaymentQr = ! empty($result['payment_qr_url']);
        $isSale = $carriesPaymentQr || in_array($action, self::FB_WEB_ONLY_SALE_ACTIONS, true);
        $isReading = in_array($action, self::FB_WEB_ONLY_READING_ACTIONS, true);

        if (! $isSale && ! $isReading) {
            return null;
        }

        $reading = $result['reading'] ?? null;
        if (! $this->fbWebOnlyEgressActive($fbService, $userId, $reading)) {
            return null;
        }

        // ของที่จ่ายแล้ว (ระดับ A) → ส่งต่อให้จบ — เฉพาะโฟลทำนาย ไม่ปลดล็อกการขาย
        // 🔐 (รีวิว) action "เริ่มของใหม่" ปลดได้เฉพาะเมื่อบิลในผลจ่ายแล้วจริง (ไม่ใช่แค่ลูกค้าเคยจ่ายบิลอื่น)
        if (! $isSale) {
            $startsSomethingNew = in_array($action, self::FB_WEB_ONLY_NEW_READING_ACTIONS, true);
            $paidReading = $reading instanceof FortuneReading && $reading->is_paid;
            if ($paidReading || (! $startsSomethingNew && $this->fbWebOnlyEgressLegacyPaid($userId, $reading))) {
                return null;
            }
        }

        Log::critical('🌐 FB web-only egress: action เงิน/ทำนายหลุดมาถึงทางออก FB — ส่งกล่องห้องแม่หมอแทน', [
            'action' => $action,
            'user_id' => $userId,
            'reading_id' => $reading instanceof FortuneReading ? $reading->id : null,
            'kind' => $isSale ? 'sale' : 'reading',
            'payment_qr' => $carriesPaymentQr,
        ]);

        return $this->sendFbWebOnlyEgressHandoff($fbService, $userId, $this->fbWebOnlyEgressKind($action, $isSale), $action, $extra);
    }

    /**
     * 🌐 ลูกค้าระดับ A (ของที่จ่ายแล้วกำลังส่ง) ไหม — บิลในผลจ่ายแล้ว หรือ FortuneBotMode::fbLegacyPaidInFlight
     *    เช็คพัง → false (fail-closed: ไม่ปลดล็อก)
     */
    protected function fbWebOnlyEgressLegacyPaid(string $userId, mixed $reading = null): bool
    {
        try {
            if ($reading instanceof FortuneReading && $reading->is_paid) {
                return true;
            }

            return (new \App\Services\Fortune\FortuneBotMode($this->settings))->fbLegacyPaidInFlight($userId);
        } catch (\Throwable $e) {
            Log::critical('🌐 FB web-only egress: เช็ค legacy-paid ไม่ได้ — ถือว่าไม่ใช่ (fail-closed)', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 🌐 ชนิดข้อความในกล่อง (WebHandoffCopy::KIND_*) ตาม action ที่ถูกบล็อก
     */
    protected function fbWebOnlyEgressKind(string $action, bool $isSale): string
    {
        if (! $isSale) {
            return \App\Services\Fortune\WebHandoffCopy::KIND_READING;
        }

        // 💚 (2026-11-14) โฟลเดิมอยากชวนเพิ่มไลน์ → การ์ดไลน์แม่หมอ (ไม่ใช่กล่องห้องเฉยๆ)
        if ($action === 'line_add_friend') {
            return \App\Services\Fortune\WebHandoffCopy::KIND_LINE;
        }

        return in_array($action, [
            'tier_choice', 'tier_choice_invalid', 'tier_choice_chitchat', 'pricing_menu',
            'prepay_package_choice', 'deep_promo_ended', 'consent_gate',
            'payment_info', 'bank_account_info', 'international_payment_info',
        ], true)
            ? \App\Services\Fortune\WebHandoffCopy::KIND_PRICE
            : \App\Services\Fortune\WebHandoffCopy::KIND_ROOM;
    }

    /**
     * 🌐 ส่งกล่องพาไปห้องแม่หมอแทนของที่ถูกบล็อก
     *
     * ใช้ sendWebHandoff (สร้าง handoff + บันทึกบทสนทนา + fail-closed ในตัว) แล้วส่งเองผ่าน sender ของรอบนี้
     * ⚠️ ห้ามตกกลับไปส่ง $message เดิม — ทุกทางที่พังจบที่ข้อความ FAIL_CLOSED + ปุ่ม WEB_ROOM
     */
    protected function sendFbWebOnlyEgressHandoff(FortuneMessengerSender $fbService, string $userId, string $kind, string $action, array $extra = []): bool
    {
        $payload = null;

        try {
            $handoff = $this->conversationService->sendWebHandoff($userId, null, [
                'kind' => $kind,
                'source' => 'egress_guard',
                'save_user_message' => false,
            ]);
            if (is_array($handoff) && ! empty($handoff['fb_template']) && is_array($handoff['fb_template'])) {
                $payload = $handoff['fb_template'];
            }
        } catch (\Throwable $e) {
            Log::critical('🌐 FB web-only egress: sendWebHandoff พัง — ส่งข้อความ fail-closed แทน', [
                'action' => $action,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }

        $payload ??= [
            'text' => \App\Services\Fortune\WebHandoffCopy::FAIL_CLOSED,
            'quick_replies' => \App\Services\Fortune\WebHandoffCopy::webRoomQuickReply(),
        ];

        try {
            return (bool) $fbService->sendButtonTemplate($userId, $payload, $extra);
        } catch (\Throwable $e) {
            Log::error('🌐 FB web-only egress: ส่งกล่องห้องแม่หมอไม่สำเร็จ', [
                'action' => $action,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 🌐 (2026-11-03) กรองปุ่ม quick reply ใต้ FB web-only
     *
     * ตัดปุ่มขาย/เริ่มดูดวงในแชท (payload ตาม FB_WEB_ONLY_SALE_PAYLOAD_PATTERN หรือป้ายมีราคา)
     * ถ้าตัดไปอย่างน้อย 1 ปุ่ม หรือ AI ใส่ [OFFER_FORTUNE] → แนบ "🌙 เข้าห้องแม่หมอ" (ไม่ซ้ำ)
     *
     * @param  array<int, array<string, mixed>>  $quickReplies
     * @return array<int, array<string, mixed>>
     */
    protected function filterFbWebOnlyQuickReplies(array $quickReplies, bool $offerFortune = false): array
    {
        $kept = [];
        $removed = 0;
        $hasWebRoom = false;

        foreach ($quickReplies as $qr) {
            $payload = is_array($qr) ? (string) ($qr['payload'] ?? '') : '';
            $title = is_array($qr) ? (string) ($qr['title'] ?? '') : (string) $qr;

            if ($payload === \App\Services\Fortune\WebHandoffCopy::PAYLOAD_WEB_ROOM) {
                $hasWebRoom = true;
                $kept[] = $qr;

                continue;
            }

            if (($payload !== '' && preg_match(self::FB_WEB_ONLY_SALE_PAYLOAD_PATTERN, $payload) === 1)
                || preg_match(self::FB_WEB_ONLY_SALE_TITLE_PATTERN, $title) === 1) {
                $removed++;

                continue;
            }

            $kept[] = $qr;
        }

        if (($removed > 0 || $offerFortune) && ! $hasWebRoom) {
            $kept = array_merge($kept, \App\Services\Fortune\WebHandoffCopy::webRoomQuickReply());
        }

        // FB รับ quick reply ได้ไม่เกิน 13 ปุ่ม
        return array_slice(array_values($kept), 0, 13);
    }

    /**
     * 🌙 (2026-05-22) ส่งกล่อง follow-up "หมออยู่ตอบเพิ่ม 10 นาที" หลังคำทำนาย Deep 39
     *
     * Pro Session ถูก enter โดย FCS:7950 (processPaymentConfirmed) แล้ว — กล่องนี้แค่
     * แจ้งลูกค้าให้รู้ว่ามี window 10 นาที สำหรับถามต่อ
     */
    protected function sendFacebookProSessionFollowUp(
        FortuneMessengerSender $fbService,
        string $userId,
        array $result,
        array $extra = []
    ): void {
        try {
            $reading = $result['reading'] ?? null;
            $rawName = $reading?->facebook_user_name ?? '';
            $greet = ($rawName !== '' && $rawName !== 'คุณ') ? " คุณ{$rawName}" : '';

            // 🌙 (2026-06-08) ใช้ window จริงของแพคเกจ 39 = deep_reading_qa_window_minutes (default 7)
            //   เดิมอ่าน pro_session_deep_minutes (ไม่มีคอลัมน์นี้) → fallback 10 เสมอ → ไม่ตรง window จริง
            //   ทำให้ลูกค้าถูกบอก "10 นาที" แต่ session จริงสั้นกว่า
            $windowMinutes = (int) ($this->settings->deep_reading_qa_window_minutes ?? 7);
            if ($windowMinutes < 1) {
                $windowMinutes = 7;
            }

            $followUp = "🌙✨ *แม่หมอจันทราอยู่ตอบเพิ่มอีก {$windowMinutes} นาที{$greet}* ✨\n\n"
                ."💬 ถ้ามีอะไรสงสัย หรืออยากให้แม่หมอขยายความ — *รีบถามได้เลยค่ะ*\n"
                ."🪐 แม่หมอจะตอบจากดวงดาว + ไพ่ของเจ้าชะตา\n\n"
                ."⏳ หลังหมดเวลา — พลังจะค่อยๆ ปิดลง\n"
                .'🔚 พอใจแล้วพิมพ์ *"พอแค่นี้"* หรือ *"ขอบคุณ"* แม่หมอจะปิดให้ค่ะ';

            // 🎧 (2026-06-20) แนบ CTA + ปุ่ม "อ่านให้ฟัง" ที่กล่องนี้ — Deep prod delivery แบบ push
            //   ส่งกล่อง follow-up นี้ (ไม่ผ่าน buildProSessionOpeningMessage ซึ่งมีเฉพาะ streaming)
            //   เดิม CTA จึงไม่เคยถึงลูกค้า Deep (FTU-260620-E3172). helper gate: enabled+paid_all+deep_response
            $voiceCta = $this->settings->buildVoiceCtaSnippet($reading);
            $followUp .= $voiceCta;

            // 🧹 (2026-09-23) กล่องนี้ส่งตรง ไม่ผ่าน sendFacebookResponse — *…* / _…_ ของเทมเพลตโชว์ดิบ
            $followUp = (string) $this->stripMessengerMarkdown($followUp);

            usleep(800000); // 0.8s delay กัน race กับ chunks ของคำทำนาย (ห้ามต่ำกว่า 0.5s)

            // มี CTA เสียง → แนบปุ่มกดแทนพิมพ์ (FB quick reply หายหลังกด = กันกดซ้ำ)
            if ($voiceCta !== '') {
                $fbService->sendQuickReplies($userId, $followUp, $this->voiceReadQuickReplies(), $extra);
                // 🎧 (2026-06-21 owner spec) บทสรุป Deep = ส่งเสียงอัตโนมัติด้วย (ปุ่ม = replay)
                //   ลูกค้า active ตอนนี้ = อยู่ใน 24 ชม. = ส่งฟรี (ถ้า cron-delivered ตอน offline → best-effort)
                $this->autoDispatchSummaryVoice($reading, $userId, $fbService->getPlatformName());
            } else {
                $fbService->sendMessage($userId, $followUp, $extra);
            }

            Log::info('FortuneChannelManager: ส่ง Pro Session follow-up สำเร็จ', [
                'user_id' => $userId,
                'reading_id' => $reading?->id,
                'window_minutes' => $windowMinutes,
            ]);
        } catch (\Throwable $e) {
            // ไม่ block flow — follow-up เป็น nice-to-have
            Log::warning('FortuneChannelManager: ส่ง Pro Session follow-up ล้มเหลว (non-blocking)', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 🎧 (2026-06-20) Quick Reply ปุ่ม "อ่านให้ฟัง" — ให้ลูกค้ากดแทนพิมพ์
     *
     * title มี keyword "อ่านให้ฟัง" + payload = "อ่านให้ฟัง" → เมื่อกดส่งเป็นข้อความเข้า
     * processMessage → looksLikeVoiceReadRequest → handleCelticVoiceReadRequest (throttle 60s)
     * FB quick reply หายไปหลังกด 1 ครั้ง = กันกดซ้ำๆ ในตัว (owner spec)
     *
     * @return array<int, array{title:string,payload:string}>
     */
    protected function voiceReadQuickReplies(): array
    {
        return [
            ['title' => '🎧 อ่านให้ฟัง', 'payload' => 'อ่านให้ฟัง'],
        ];
    }

    /**
     * 🎧 (2026-06-21) ส่ง "เสียงระบบ" (ข้อความกลาง) ต่อท้ายกล่องข้อความ — FB เท่านั้น
     *
     * best-effort: ถ้า master toggle ปิด / คลิปปิด / ยังไม่มีไฟล์ → urlFor คืน null → ไม่ส่ง (เงียบ)
     * ส่งหลังข้อความหลัก (ลูกค้า active = อยู่ใน 24 ชม. = ฟรี)
     *
     * @param  array<string, mixed>  $extra
     */
    protected function attachSystemVoiceFb(FortuneMessengerSender $fbService, string $userId, string $clipKey, array $extra = []): void
    {
        try {
            $url = (new \App\Services\FortuneSystemVoiceService($this->settings))->urlFor($clipKey);
            if (! empty($url)) {
                $fbService->sendAudio($userId, $url, $extra);
            }
        } catch (\Throwable $e) {
            \Log::debug('SystemVoice FB attach fail (non-blocking)', ['key' => $clipKey, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 📦 (2026-08-26) บันทึกว่าบทสรุป Grand Finale ส่งถึงลูกค้าจริงหรือไม่
     *
     * ทำไมต้องมี: `fortune:celtic-redeliver` มี safety net ว่า
     * "reading completed แล้ว → ไม่ต้อง re-deliver คำตอบรายข้อ เพราะบทสรุปรวมให้หมดแล้ว"
     * ซึ่งถูกต้อง **เฉพาะตอนบทสรุปส่งออกจริง** — ถ้าบทสรุป push ไม่ออก (โควต้าหมด/LINE ล่ม)
     * safety net จะ stamp คำตอบทุกข้อเป็น delivered ทั้งที่ลูกค้าไม่ได้รับอะไรเลย
     * (เคสจริง 2026-08-25 reading 11594: คำถาม 6 ข้อถูก stamp พร้อมกันตอน push ได้ 429)
     *
     * @param  \App\Models\FortuneReading|null  $reading
     * @param  bool  $delivered  ผลการส่งจริงจาก channel
     */
    protected function markCelticSummaryDelivery($reading, bool $delivered): void
    {
        try {
            if (! $reading) {
                return;
            }

            $reading->setConversationState('celtic_summary_delivered', $delivered);

            if ($delivered) {
                $reading->setConversationState('celtic_summary_delivered_at', now()->toIso8601String());

                return;
            }

            \Log::critical('Celtic Grand Finale ส่งไม่ออก — ลูกค้าจ่ายเงินแล้วยังไม่ได้บทสรุป', [
                'reading_id' => $reading->id,
                'bill_reference' => $reading->bill_reference ?? null,
                'platform' => $reading->platform ?? null,
            ]);
        } catch (\Throwable $e) {
            // non-blocking — ห้ามทำให้ flow ส่งสรุปล้มเพราะบันทึกสถานะไม่ได้
            \Log::debug('markCelticSummaryDelivery fail (non-blocking)', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 🎧 (2026-06-21) ส่ง "เสียงบทสรุปทำนาย" อัตโนมัติ (FB) — owner spec: ไม่ต้องกดเอง
     *
     * reuse on-demand pipeline (ProcessVoiceSummaryJob) + throttle key เดียวกัน
     * → auto + การกดปุ่ม replay ไม่ double-fire. best-effort เงียบถ้าพลาด
     *
     * @param  \App\Models\FortuneReading|null  $reading
     */
    protected function autoDispatchSummaryVoice($reading, string $userId, string $platform = self::PLATFORM_FACEBOOK): void
    {
        try {
            // 🎚️ (2026-06-21) ส่งอัตโนมัติเฉพาะแพคเกจที่ตั้งโหมด = auto (on_demand = รอกดปุ่ม)
            if (! $reading || ! $this->settings->shouldAutoDispatchVoiceSummary($reading)) {
                return;
            }

            // throttle เดียวกับ on-demand (กัน auto + ปุ่มยิงซ้ำใน 60 วิ)
            $key = "fortune:voice_ondemand:{$reading->id}";
            if (\Illuminate\Support\Facades\Cache::has($key)) {
                return;
            }
            \Illuminate\Support\Facades\Cache::put($key, true, 60);

            try {
                $reading->setConversationState('voice_summary_pushed', false);
            } catch (\Throwable $e) {
                // ignore
            }

            \App\Jobs\ProcessVoiceSummaryJob::dispatchSmart(
                $reading->id,
                $platform,
                $reading->facebook_user_id ?: ($reading->platform_user_id ?: $userId)
            );

            \Log::info('🎧 auto summary voice dispatched', ['reading_id' => $reading->id, 'platform' => $platform]);
        } catch (\Throwable $e) {
            \Log::debug('auto summary voice dispatch fail (non-blocking)', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Fallback quick replies สำหรับ Facebook (เมื่อ FacebookRichMessageService ไม่ได้ครอบคลุม)
     *
     * ใช้เฉพาะ actions ที่เราเพิ่ม/ปรับปรุงใหม่ — ai_chat_response, processing (stuck),
     * restart_from_birthdate, invalid_birthdate
     */
    protected function getFacebookFallbackQuickReplies(string $action, array $result, bool $offerFortune): array
    {
        // 🩹 (2026-05-15) Empathy-First Quick Reply Gate — TURN 1-2 ไม่ขึ้นปุ่มดูดวง
        //   user report: "ลูกค้าพูดยังไม่ได้พูดถึงดูดวง แต่บอทดันปุ่มขายมาทุกข้อความ"
        //   เดิม: ทุก ai_chat_response แสดงปุ่ม "🔮 ดูดวง" / "💎 ดูดวง" — รู้สึกฮาร์ดเซลตั้งแต่ทักทาย
        //   ใหม่: TURN < 3 + offer_fortune=false → ไม่ใส่ปุ่ม (AI Empathy-First Protocol)
        //         TURN ≥ 3 หรือ offer_fortune=true → แสดงปุ่มตามเดิม (rapport built แล้ว)
        $turnCount = (int) ($result['turn_count'] ?? 0);
        $earlyEmpathyTurn = ! $offerFortune && $turnCount > 0 && $turnCount < 3;

        return match ($action) {
            'ai_chat_response' => $earlyEmpathyTurn
                ? []
                : ($offerFortune
                ? [
                    ['content_type' => 'text', 'title' => '🔮 เริ่มดูดวง', 'payload' => 'START_FORTUNE'],
                    ['content_type' => 'text', 'title' => '💎 ดูดวง', 'payload' => 'DEEP_FORTUNE'],
                    // 🧹 (2026-05-01) ลบปุ่ม "💬 คุยกับแม่หมอ" — ใช้ keyword detection แทน
                ]
                : [
                    ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'START_FORTUNE'],
                    ['content_type' => 'text', 'title' => '💎 ดูดวง', 'payload' => 'DEEP_FORTUNE'],
                    // 🧹 (2026-05-01) ลบปุ่ม "💬 คุยกับแม่หมอ" — ใช้ keyword detection แทน
                ]),

            // PAID stuck → เช็คสถานะ + คุยกับแม่หมอ
            'processing' => ($result['is_stuck'] ?? false)
                ? [
                    ['content_type' => 'text', 'title' => '🔍 เช็คสถานะ', 'payload' => 'CHECK_STATUS'],
                    // 🧹 (2026-05-01) ลบปุ่ม "💬 คุยกับแม่หมอ" — ใช้ keyword detection แทน
                ]
                : [],

            // วันเกิดผิดรูปแบบ — ไม่มีปุ่ม
            //   🔒 (2026-09-16 FTU-260916-C5482) ถึงขั้นขอวันเกิด = ลูกค้าจ่ายแล้ว (Pay-First)
            //   เดิมแนบ "🔄 เริ่มใหม่ / ❌ ยกเลิก" → กดแล้วบิลที่จ่ายถูกปิด + ออกบิลใหม่ซ้อน
            //   owner: "ระหว่างการทำนายต้องไม่มีปุ่ม หรือขั้นตอนอื่นมาขัดจังหวะ"
            'invalid_birthdate', 'retry_birthdate' => [],

            default => [],
        };
    }

    /**
     * ส่ง Response สำหรับ LINE ด้วย Flex Message
     *
     * ⚡ ปรับปรุง: ใช้ replyToken สำหรับข้อความแรก (เร็วกว่า + ฟรี)
     * replyToken จาก webhook มีอายุ 1 นาที ใช้ได้ครั้งเดียว
     */
    protected function sendLineResponse(LineFortuneService $lineService, string $userId, array $result, array $extra = []): bool
    {
        $action = $result['action'] ?? 'unknown';
        $message = $result['message'] ?? '';
        $reading = $result['reading'] ?? null;
        $replyToken = $extra['reply_token'] ?? null;

        // 🔔 (2026-05-03 v2) Apply payment warning prefix (LINE)
        $message = $this->maybeApplyPaymentWarning($message, $action);

        // 🩹 (2026-05-09) Strip markdown asterisks/underscores — LINE plain text ไม่ render
        //    เคสเดียวกับ FB — *เน้น* / _italic_ โชว์ raw, strip ที่ layer นี้
        $message = $this->stripMessengerMarkdown($message);

        $result['message'] = $message;

        Log::info('LINE sendLineResponse: เริ่มจัดการ action', [
            'action' => $action,
            'user_id' => $userId,
            'has_reply_token' => ! empty($replyToken),
            'question_number' => $result['question_number'] ?? null,
            'reading_id' => $reading?->id ?? null,
        ]);

        // 🌙 (2026-10-30) กล่องแจ้ง "AI ตอบไม่ทัน" คือ ping ตามกฎข้อ 1 — reply เท่านั้น ห้าม push
        //   ต้องอยู่นอก match: ส่งไม่สำเร็จใน match จะตกไป sendMessageWithReplyFallback ซึ่ง push เอง
        if ($action === 'ai_chat_hold') {
            return $this->sendLineHoldReply($lineService, $message, $replyToken, $result['quick_reply_options'] ?? []);
        }

        // ⚡ ใช้ Flex Message สวยงามทุก action — ห่อด้วย try-catch เพื่อ fallback เป็น text ถ้า Flex ล้มเหลว
        try {
            $sent = match ($action) {
                // 🃏 (2026-06-11) กล่อง "ได้ไพ่..." ส่งไปก่อน dispatch แล้ว (afterTarotCardDrawn)
                'deep_card_announced' => true,

                // ทำนายพื้นฐานเสร็จ → ส่งคำทำนาย + Upsell Flex
                'basic_done' => $this->sendLineBasicDoneResponse($lineService, $userId, $result, $replyToken),

                // รอชำระเงิน → ส่ง Payment Flex
                'pending_payment' => $this->sendLinePaymentResponse($lineService, $userId, $result, $replyToken),

                // ทำนายละเอียดเสร็จ → ส่งทีละคำถาม
                'completed' => $this->sendLineDeepReadingResponse($lineService, $userId, $result, $replyToken),

                // Help → ส่ง Welcome Flex
                'help', 'filtered' => $this->sendLineHelpResponse($lineService, $userId, $result, $replyToken),

                // เริ่มเก็บคำถาม → ส่ง Flex เลือกหมวด
                'collecting_questions' => $this->sendLineQuestionSelectionResponse($lineService, $userId, $result, $replyToken),

                // ต้องการคำถามเพิ่ม → ส่ง Flex เลือกหมวด (ข้อถัดไป)
                'need_more_questions' => $this->sendLineQuestionSelectionResponse($lineService, $userId, $result, $replyToken),

                // สุ่มไพ่ยิปซี → ส่งรูปไพ่ (ถ้ามี) + text + quick reply
                'draw_tarot_card' => $this->sendLineTarotCardResponse($lineService, $userId, $result, $replyToken),

                // 🧘 ตั้งจิตเลือกไพ่ — ส่ง text + quick reply "พร้อม" อย่างเดียว
                //    LINE: label มี emoji ได้ (โชว์ในปุ่ม), text คือข้อความที่ระบบรับ → ใช้คำสะอาด
                //    🔒 (2026-09-16 FTU-260916-C5482) ถอดปุ่ม "ยกเลิก" — ขั้นนี้คือกลางการทำนาย (จ่ายแล้ว)
                'awaiting_tarot_intention' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🧘 พร้อมแล้ว', 'text' => 'พร้อม'],
                ]),

                // 🧭 (2026-10-24) เตือนขั้นที่รออยู่ระหว่างทำนาย + กล่องถามเวลาเกิด Celtic
                //   ทั้งคู่มีปุ่มใน $result['quick_replies'] (รูปแบบ title/text) — เดิม celtic_ask_birthtime
                //   ตกไป default (sendLineFallbackResponse) = ปุ่ม "ไม่ทราบ" หายเงียบฝั่ง LINE
                //   reply-first + push fallback ในตัว · ไม่มีปุ่ม = text ล้วน
                'celtic_step_reminder', 'celtic_ask_birthtime' => $this->sendLineMessageWithQuickReply(
                    $lineService,
                    $userId,
                    $message,
                    $replyToken,
                    array_map(
                        fn ($qr) => ['label' => $qr['title'] ?? $qr['label'] ?? '', 'text' => $qr['text'] ?? ''],
                        array_filter((array) ($result['quick_replies'] ?? []), fn ($qr) => is_array($qr) && ! empty($qr['text']))
                    )
                ),

                // 📅 (2026-05-01) ทวนวันเกิด → quick reply ใช่/ไม่ใช่ (LINE)
                'awaiting_birthdate_confirmation' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '✅ ใช่ ถูกต้อง', 'text' => 'ใช่'],
                    ['label' => '❌ ไม่ใช่ พิมพ์ใหม่', 'text' => 'ไม่ใช่'],
                ]),

                // ❓ (2026-05-01) ทวนคำถาม → quick reply ใช่/ไม่ตรงคำถาม (LINE)
                'awaiting_question_confirmation' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '✅ ใช่ ถูกต้อง', 'text' => 'ใช่'],
                    ['label' => '❌ ไม่ตรงคำถาม', 'text' => 'ไม่ตรงคำถาม'],
                ]),

                // 🃏 รอเปิดไพ่ (หลังตั้งจิตแล้ว) — 🔒 (2026-09-16) ไม่มีปุ่ม "ยกเลิก" กลางการทำนาย
                'awaiting_tarot_draw' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🃏 เปิดไพ่', 'text' => 'เปิดไพ่'],
                ]),

                // 📜 AI rebuttal หลังบิลถูกยกเลิก
                'ai_rebuttal' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🔮 ดูดวง', 'text' => 'ดูดวง'],
                ]),

                // ยืนยันดูดวง → ถ้าเป็น "รอคำถาม" ส่ง TopicFlex / ถ้าเป็นปกติ ส่ง ConfirmationFlex
                'awaiting_confirmation' => $this->sendLineAwaitingResponse($lineService, $userId, $result, $replyToken),

                // ขอวันเกิด → Flex พร้อมรูปแบบ + ราคา
                'collecting_birthdate' => $this->sendLineBirthdateResponse($lineService, $userId, $result, $replyToken),

                // วันเกิดผิดรูปแบบ → Flex แจ้ง error + ตัวอย่าง
                'invalid_birthdate', 'retry_birthdate' => $this->sendLineInvalidBirthdateResponse($lineService, $userId, $result, $replyToken),

                // หมดสิทธิ์ฟรี → Flex แนะนำดูดวงละเอียดพร้อมราคา
                'ai_limit' => $this->sendLineAiLimitResponse($lineService, $userId, $result, $replyToken),

                // เช็คสิทธิ์ → Flex แสดงสิทธิ์ + ราคา
                'check_remaining' => $this->sendLineCheckRemainingResponse($lineService, $userId, $result, $replyToken),

                // สถานะ/สิทธิ์ (จาก Rich Menu) → Flex แสดงสถานะรวม
                'check_status' => $this->sendLineCheckStatusResponse($lineService, $userId, $result, $replyToken),

                // ปฏิเสธ → Flex บอกลา + ปุ่มแชร์
                'declined' => $this->sendLineDeclinedResponse($lineService, $userId, $result, 'declined', $replyToken),

                // ยกเลิก → Flex ยืนยันยกเลิก + ปุ่มดูดวงใหม่
                'cancelled' => $this->sendLineDeclinedResponse($lineService, $userId, $result, 'cancelled', $replyToken),

                // รอชำระเงิน (เตือนซ้ำ) → Flex ยอดเงิน + เวลาเหลือ
                'waiting_payment' => $this->sendLineWaitingPaymentResponse($lineService, $userId, $result, $replyToken),

                // 👂 (2026-09-15) คำตอบที่ "ฟังลูกค้า" ระหว่างรอโอนบิล 39 → ข้อความจริง + ปุ่ม (reply ก่อน ฟรี)
                //   ⚠️ ห้ามส่งเข้า sendLineWaitingPaymentResponse — ตัวนั้นทิ้งข้อความทั้งก้อนแล้วส่งการ์ดยอดเงินแทน
                //   = ลูกค้า LINE จะเห็นแต่การ์ดทวงเงิน ไม่ว่าจะพิมพ์อะไรมา
                'waiting_payment_reply' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🔍 เช็คสถานะ', 'text' => 'เช็คสถานะ'],
                    ['label' => '❌ ยกเลิก', 'text' => 'ยกเลิก'],
                ]),

                // 🔍 เช็คสถานะบิล (ผู้ใช้กด "เช็คสถานะ") — ตอบสถานะจริง + ปุ่มเช็คอีกครั้ง
                'payment_check_processing' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🔄 เช็คอีกครั้ง', 'text' => 'เช็คสถานะ'],
                ]),
                'payment_check_pending' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🔄 เช็คอีกครั้ง', 'text' => 'เช็คสถานะ'],
                    ['label' => '❌ ยกเลิก', 'text' => 'ยกเลิก'],
                ]),
                'payment_check_expired' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🔮 ดูดวง', 'text' => 'ดูดวง'],
                ]),

                // 🔍 (2026-05-15) Fuzzy Payment Match — auto-approve flow
                'fuzzy_auto_approved' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🔄 เช็คคำทำนาย', 'text' => 'เช็คสถานะ'],
                ]),

                'fuzzy_ask_confirmation' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '✅ ใช่ ของฉัน', 'text' => 'ใช่ ยืนยันการโอน'],
                    ['label' => '❌ ไม่ใช่', 'text' => 'ไม่ใช่ของฉัน'],
                ]),

                // 🛑 (2026-05-15) ถามก่อนยกเลิก (legacy pattern)
                'cancel_reason_prompt' => $this->sendLineMessageWithQuickReply(
                    $lineService, $userId, $message, $replyToken,
                    $result['quick_reply_options'] ?? [
                        ['label' => '🆘 โอนไม่เป็น', 'text' => 'ขอเลขบัญชี'],
                        // 🧹 (2026-07-25, owner) ลบปุ่ม "คุยกับแอดมิน/แม่หมอ" ทุกจุด — ใช้ keyword detection แทน
                        ['label' => '❌ ยกเลิกจริง', 'text' => 'ยืนยันยกเลิก'],
                    ]
                ),

                // 🛑 (2026-05-15 v2) AI-driven cancel dialogue — text only, no Quick Reply
                'cancel_dialog_continue' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),
                // 🖼️ (2026-10-12, owner) กำลังจะยกเลิกบิล → ชุดตัวอย่าง "แทน" คำถามว่ายกเลิกเพราะอะไร (reply เดียว ≤ 4 กล่อง)
                //   เฉพาะคนที่ยังไม่เคยได้ · เคยได้แล้ว = คำถามเดิม
                'cancel_dialog_ask' => (function () use ($lineService, $userId, $message, $replyToken) {
                    $show = \App\Services\Fortune\FortuneSalesShowcase::prepare($userId, 'cancel', $this->settings);

                    return $show !== null
                        ? \App\Services\Fortune\FortuneSalesShowcase::send($lineService, $userId, $show, null, self::SHOWCASE_CANCEL_TAIL, $replyToken)
                        : $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
                })(),

                // 🛑 (2026-05-15 v2) ยกเลิก + กลับเข้า normal chat
                'cancelled_to_chat' => $this->sendLineMessageWithQuickReply(
                    $lineService, $userId, $message, $replyToken,
                    [
                        ['label' => '🔮 ดูดวงใหม่', 'text' => 'ดูดวง'],
                    ]
                ),

                'fuzzy_admin_alert', 'fuzzy_rejected_by_customer', 'fuzzy_approve_race_lost' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '🔄 เช็คอีกครั้ง', 'text' => 'เช็คสถานะ'],
                ]),

                // 🗑️ (2026-07-07) PDPA ลบข้อมูล — กล่องยืนยัน (คำเตือน + ปุ่มยืนยัน/ยกเลิก) / ผลลัพธ์ (text ล้วน)
                'pdpa_delete_confirm' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $lineQr = [];
                    foreach (($result['quick_replies'] ?? []) as $b) {
                        $lineQr[] = [
                            'label' => mb_substr($b['title'] ?? '', 0, 20),
                            'text' => $b['text'] ?? ($b['title'] ?? ''),
                        ];
                    }

                    return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $lineQr);
                })(),
                'pdpa_deleted', 'pdpa_delete_cancelled' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // 🎂 (2026-09-27) กล่องยืนยันแก้วันเกิด — เดิมตกไป default (Flex ไม่มีปุ่ม) ⇒ ปุ่มยืนยันหาย
                'birthdate_correction_confirm' => $this->sendLineMessageWithQuickReply(
                    $lineService, $userId, $message, $replyToken,
                    array_map(fn ($b) => [
                        'label' => mb_substr((string) ($b['title'] ?? ''), 0, 20),
                        'text' => (string) ($b['text'] ?? ($b['title'] ?? '')),
                    ], $result['quick_replies'] ?? [])
                ),

                // 👤 (2026-07-25) ศูนย์ข้อมูลของฉัน — สรุปข้อมูล + ปุ่มแก้/ลบ (reply ฟรี ไม่กิน push)
                'personal_data_summary' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $lineQr = array_map(fn ($b) => [
                        'label' => mb_substr($b['title'] ?? '', 0, 20),
                        'text' => $b['text'] ?? ($b['title'] ?? ''),
                    ], $result['quick_replies'] ?? []);

                    return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $lineQr);
                })(),

                // ข้อมูลส่วนตัว: ถามชื่อใหม่ / บันทึกแล้ว / ยกเลิก / เรื่องที่บอทแก้ไม่ได้ — text ล้วน
                'personal_name_ask', 'personal_name_updated', 'personal_name_cancelled',
                'personal_name_failed', 'personal_data_restricted', 'personal_data_empty',
                'personal_data_error' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // 📖 (2026-07-25) "คำทำนายเพิ่งส่งไปแล้ว เลื่อนขึ้นไปอ่าน" — text ล้วน
                //   (ห้ามตกไป default ที่ห่อ Flex + ปุ่ม "🔮 ดูดวง" — กดแล้วสับสนระหว่าง Pro Session)
                'view_reading_recent' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // 📜 (2026-06-06) Consent Gate — รูปกติกา (ถ้ามี) + คำเตือน + ปุ่มยืนยัน (พร้อมบูชาครู/ยกเลิก)
                'consent_gate' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $imageUrl = $result['consent_image_url'] ?? null;
                    // 🔊 (2026-06-26) ไฟล์เสียงรวม (กติกา+รหัสท้ายคลิป) — โหมดบังคับรหัสเสียง
                    $codeAudioUrl = $result['consent_audio_url'] ?? null;
                    // แปลง quick_replies (FB format: title/text) → LINE format (label/text)
                    $lineQr = [];
                    foreach (($result['quick_replies'] ?? []) as $b) {
                        $lineQr[] = [
                            'label' => mb_substr($b['title'] ?? '', 0, 20),
                            'text' => $b['text'] ?? ($b['title'] ?? ''),
                        ];
                    }

                    // 🔊 โหมดรหัสเสียง → ข้อความ + ไฟล์เสียงรวม (ไม่ส่งรูป) ; กติกาปกติ → เหมือนเดิม
                    if (! empty($codeAudioUrl)) {
                        $sent = $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $lineQr);
                        try {
                            $lineService->sendAudio($userId, $codeAudioUrl, (int) ($result['consent_audio_duration_ms'] ?? 180000));
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::debug('🔊 ConsentCode: ส่งเสียงรวม LINE ไม่สำเร็จ', ['error' => $e->getMessage()]);
                        }

                        return $sent;
                    }

                    if (! empty($imageUrl)) {
                        // รูป + คำเตือน + ปุ่ม ในชุดเดียว
                        return $lineService->sendImageAndText($userId, $imageUrl, $message, $lineQr);
                    }

                    return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $lineQr);
                })(),

                // บิลหมดอายุ → Flex แจ้ง + ปุ่มเริ่มใหม่
                'payment_expired' => $this->sendLinePaymentExpiredResponse($lineService, $userId, $result, $replyToken),

                // กำลังประมวลผล → Flex แจ้งสถานะ
                'view_reading_processing' => $this->sendLineProcessingResponse($lineService, $userId, $result, $replyToken),

                // ไม่มีคำทำนาย → Flex เชิญดูดวง
                'view_reading_empty' => $this->sendLineNoReadingResponse($lineService, $userId, $result, $replyToken),

                // ไว้ดูทีหลัง → Flex ยืนยันบันทึก
                'view_later' => $this->sendLineViewLaterResponse($lineService, $userId, $result, $replyToken),

                // ดูดวงละเอียดปิด → Flex แจ้ง
                'deep_reading_disabled' => $this->sendLineDeepDisabledResponse($lineService, $userId, $result, $replyToken),

                // 🌙 (2026-05-23) Deep 39 หมดช่วงโปร — แนบ Quick Reply Celtic 99฿ ถ้าเปิด
                'deep_promo_ended' => (function () use ($lineService, $userId, $message, $replyToken) {
                    $celticEnabled = (bool) ($this->settings->enable_celtic_cross ?? false);
                    if ($celticEnabled) {
                        return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                            ['label' => 'ดู vip ส่วนตัว 99บาท', 'text' => '99'],
                            ['label' => '🙏 ไว้คราวหน้า', 'text' => 'ไม่สนใจ'],
                        ]);
                    }

                    return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
                })(),

                // ข้อผิดพลาด → Flex สวยงาม
                'error', 'retry_question' => $this->sendLineErrorResponse($lineService, $userId, $result, $replyToken),

                // ดูคำทำนายพื้นฐาน/ละเอียด → ส่ง Flex คำทำนาย
                'view_reading_basic', 'view_reading_deep' => $this->sendLineViewReadingResponse($lineService, $userId, $result, $replyToken),

                // partial (streaming) → ส่ง text ธรรมดา (Flex ถูก handle ใน FortuneConversationService แล้ว)
                'partial' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // ✅ ยืนยันชำระเงินสำเร็จ → Flex สีเขียว "ได้รับเงินแล้ว กำลังวิเคราะห์"
                'payment_confirmed_wait' => $this->sendLinePaymentConfirmedResponse($lineService, $userId, $result, $replyToken),

                // กำลังสร้างคำทำนาย (หลังชำระเงิน) → Flex แจ้งสถานะ
                'queued' => $this->sendLineQueuedResponse($lineService, $userId, $result, $replyToken),

                // ส่ง Chart Image (จาก FortuneProcessDeepReading batch mode)
                'send_chart' => $this->sendLineChartResponse($lineService, $userId, $result, $replyToken),

                // ส่งคำทำนายเชิงลึก (จาก FortuneProcessDeepReading batch mode)
                'deep_reading_result' => $this->sendLineDeepReadingResultResponse($lineService, $userId, $result, $replyToken),

                // ข้อความปิดท้าย (จาก FortuneProcessDeepReading batch mode)
                'reading_complete' => $this->sendLineReadingCompleteResponse($lineService, $userId, $result, $replyToken),

                // แจ้งคำทำนายพร้อม (จาก FortuneProcessDeepReading batch mode)
                'reading_ready' => $this->sendLineReadingReadyResponse($lineService, $userId, $result, $replyToken),

                // กำลังประมวลผล (AI ทำงานอยู่ / PAID status) → Flex แจ้งสถานะ ไม่มีปุ่มดูดวงใหม่
                'processing' => $this->sendLineProcessingResponse($lineService, $userId, $result, $replyToken),

                // 🃏 (2026-07-25) "ได้ไพ่ X ความหมาย..." ตอนเปิดไพ่ Deep 39 — ต้องส่งข้อความจริง
                //   เดิมใช้ action 'processing' ร่วมกัน → LINE ส่ง Flex "กำลังสร้างคำทำนาย" แทน
                //   ทำให้ลูกค้า LINE ไม่เห็นชื่อไพ่ที่จับได้เลย (FB เห็นมาตลอด)
                //   รูปไพ่ไม่ส่งตรงนี้ — ส่งพร้อมคำทำนายทีเดียว (owner spec 2026-06-08) ที่ view_reading_deep
                'deep_card_drawn' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // ข้อความซ้ำซ้อน (mutex lock) / กำลังประมวลผลอยู่ → ส่ง text สั้นๆ
                'busy' => $lineService->sendMessageWithReplyFallback($userId, $message ?: '🌙 แม่หมอจันทรากำลังพิมพ์... กรุณารอสักครู่ ✨', $replyToken),

                // แสดงบัญชีธนาคาร → ส่ง text (ไม่มีปุ่มดูดวง)
                'bank_account_info' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // busy_processing (จาก FortuneCheckPendingReadings — แจ้งคนใช้งานมาก)
                'busy_processing' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // Keyword auto-reply จากฐานข้อมูล → ส่งตาม response_type
                'keyword_matched' => $this->sendLineKeywordResponse($lineService, $userId, $result, $replyToken),

                // AI detect intent ดูดวงเชิงลึก → ส่งข้อความ AI + redirect เข้า deep reading flow
                'ai_redirect_deep_reading' => $this->sendLineDeepReadingRedirect($lineService, $userId, $result, $replyToken),

                // AI Chat ทั่วไป → ส่ง text + Quick Replies default (ดูดวง / คุยกับแม่หมอ)
                'ai_chat_response' => $this->sendLineAiChatResponse($lineService, $userId, $message, $replyToken, $result),

                // Gatekeeper throttle → ส่งข้อความ "รอสักครู่" แทน
                'fortune_throttled' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // แชร์ลิงก์เชิญเพื่อน / ไม่มี user / error
                'share_link', 'share_no_user', 'share_error' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // สายงาน/รายได้ → ส่ง Flex พร้อมปุ่มกดลิงก์ (ไม่ใช่ URL text)
                'downline_info', 'earnings_info' => $this->sendLineButtonLinkResponse($lineService, $userId, $message, $result, $replyToken),

                // AI ตอบไม่ได้ → ส่งข้อความพร้อม quick reply ให้เลือก "ฝาก/ไม่ฝาก"
                // ใช้ replyMessage ก่อน (เร็ว + ฟรี) → fallback เป็น pushMessage
                'ai_ask_save_question' => $this->sendLineMessageWithQuickReply(
                    $lineService, $userId, $message, $replyToken,
                    $result['quick_reply_options'] ?? [
                        ['label' => '📝 ฝากถึงแอดมิน', 'text' => 'ฝากคำถามถึงแอดมิน'],
                        ['label' => '❌ ไม่ฝาก', 'text' => 'ไม่ฝากคำถาม'],
                    ]
                ),

                // แจ้งเตือนคำทำนายพร้อม → ส่ง Flex สวยงาม (สะดุดตา + ปุ่มกดอ่าน)
                // ✅ ใช้ Flex Message แทน text ธรรมดา → ลูกค้าเห็นชัดกว่า ไม่พลาด
                // ✅ ใช้ priority push (ข้าม Gatekeeper) เพราะลูกค้าจ่ายเงินแล้ว ต้องแจ้งให้ได้
                'fortune_ready_notification' => $this->sendLineFortuneReadyNotification(
                    $lineService, $userId, $result, $replyToken
                ),

                // 🆕 (2026-04-29) Tier choice menu — ลูกค้าเลือก 1 จาก 2-3 แพคเกจ
                //   - 🎁 ฟรี (เฉพาะ first-timer + feature เปิด — flag offer_free)
                //   - 39฿ Basic Deep
                //   - 99฿ Celtic Cross (ถ้า admin เปิด)
                'tier_choice', 'tier_choice_invalid', 'tier_choice_chitchat' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $deepEnabled = $this->settings->isDeepReadingEnabled();
                    $celticEnabled = (bool) ($this->settings->enable_celtic_cross ?? false);
                    $offerFree = (bool) ($result['offer_free'] ?? false);
                    $celticOnlyIntro = (bool) ($result['celtic_only_intro'] ?? false);
                    $quickReplies = [];

                    // 💎 (2026-07-25) เมนูแพคเกจแบบ Flex สวยๆ + กติกา — เฉพาะ tier_choice ครั้งแรก
                    //   (invalid/chitchat = ข้อความ AI/ย้ำสั้น → คงเป็น text เดิม)
                    //   ปุ่มในกล่องส่ง text "39"/"99"/"เริ่มเลย" → handleTierChoice/tier-direct เดิมจับ
                    //   Flex ล้มเหลว → fallback text+quick reply แบบเดิมด้านล่าง (ลูกค้าไม่ค้างแน่นอน)
                    $tierMeta = $result['tier_meta'] ?? null;
                    if (($result['action'] ?? '') === 'tier_choice' && is_array($tierMeta)) {
                        try {
                            // 🎴 (2026-08-23) การ์ดแพคเกจแบบมีรูป hero — ทรงเดียวกับการ์ดเสนอสินค้า
                            //   คุณไสยได้บับเบิลของตัวเอง (เดิมเป็นแค่ปุ่มรองในบับเบิล Celtic จึงถูกมองข้าม)
                            //   ⚠️ offer_free = true → ข้ามการ์ด (ชุดการ์ดไม่มีใบ "ทำนายฟรี" ปุ่มฟรีจะหาย)
                            //   คืน null (ราคาไม่ตรงรูป / รูปใช้ไม่ได้) → ตกไป Flex ตัวหนังสือล้วนตัวเดิม
                            $tierFlex = $offerFree ? null : app(\App\Services\Fortune\FortunePackageCardBuilder::class)->lineFlex([
                                'deep_enabled' => $deepEnabled,
                                'celtic_enabled' => $celticEnabled,
                                'black_magic_enabled' => (bool) ($result['black_magic_enabled'] ?? false),
                                'celtic_only_intro' => $celticOnlyIntro,
                                'deep_price' => $result['deep_price'] ?? null,
                                'celtic_price' => $result['celtic_price'] ?? null,
                                'deep_window' => $tierMeta['deep_window'] ?? 7,
                                'qa_window' => $tierMeta['qa_window'] ?? 15,
                                'q_limit_text' => $tierMeta['q_limit_text'] ?? 'ไม่จำกัด',
                            ]);

                            $tierFlex ??= $lineService->buildTierChoiceFlexMessage(
                                $tierMeta,
                                (string) ($result['deep_price'] ?? '39'),
                                (string) ($result['celtic_price'] ?? '99'),
                                $celticOnlyIntro,
                                (bool) ($result['black_magic_enabled'] ?? false)
                            );
                            $declineQr = $celticOnlyIntro
                                ? [['label' => '🙏 ไว้คราวหน้า', 'text' => 'ไว้คราวหน้า']]
                                : [['label' => '❌ ยกเลิก', 'text' => 'ยกเลิก']];
                            $welcome = trim((string) ($tierMeta['welcome_line'] ?? ''));
                            // 🖼️ (2026-10-12) ลูกค้าใหม่: ภาพตัวอย่าง (≤3) + ข้อความรวมกล่องเดียวกับคำต้อนรับ → รวม ≤ 5 กล่อง
                            [$showImgs, $showText] = $offerFree
                                ? [[], '']
                                : $this->lineSalesShowcase($lineService, $userId, $deepEnabled && ! $celticOnlyIntro, $celticEnabled, $result['deep_price'] ?? null, $result['celtic_price'] ?? null);
                            $lead = array_filter([
                                $showText,
                                $welcome !== '' ? $welcome."\n\nเลือกแพคเกจที่ถูกใจ กดปุ่มในกล่องได้เลยค่ะ 👇\nยังไม่แน่ใจ พิมพ์ถามแม่หมอก่อนได้ ไม่คิดค่าใช้จ่ายค่ะ" : '',
                            ]);
                            $flexMsgs = $showImgs;
                            if ($lead !== []) {
                                $flexMsgs[] = $lineService->buildTextObject(implode("\n\n", $lead));
                            }
                            $flexMsgs[] = $lineService->buildFlexObject($tierFlex, '💎 เลือกแพคเกจดูดวงกับแม่หมอจันทรา', $declineQr);

                            if ($lineService->sendMessagesWithReplyFallback($userId, $flexMsgs, $replyToken)) {
                                return true;
                            }
                            \Log::warning('LINE tier_choice: Flex ล้มเหลว — fallback text menu', ['user_id' => $userId]);
                        } catch (\Throwable $e) {
                            \Log::warning('LINE tier_choice: Flex exception — fallback text menu', [
                                'user_id' => $userId,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    // 🆕 (2026-05-27) Celtic-only intro — ปุ่ม "เริ่มเลย / ไว้คราวหน้า"
                    //   ลูกค้าเห็น intro แล้วเลือก: ยินยอม=เริ่มเลย / ปฏิเสธ=ไว้คราวหน้า
                    if ($celticOnlyIntro) {
                        $celticPriceLabel = (int) ($result['celtic_price'] ?? 99);
                        $quickReplies[] = [
                            'label' => FortuneLocaleService::lo("✨ เริ่มเลย {$celticPriceLabel}฿", "✨ ເລີ່ມເລີຍ {$celticPriceLabel}฿"),
                            'text' => 'เริ่มเลย',
                        ];
                        // 🪬 (2026-06-24) ปุ่มโหมดดูคุณไสย์ (Celtic-only intro)
                        if ((bool) ($result['black_magic_enabled'] ?? false)) {
                            $quickReplies[] = [
                                'label' => FortuneLocaleService::lo("🪬 ดูคุณไสย {$celticPriceLabel}฿", "🪬 ເບິ່ງຄຸນໄສ {$celticPriceLabel}฿"),
                                'text' => 'ดูคุณไสย',
                            ];
                        }
                        $quickReplies[] = [
                            'label' => FortuneLocaleService::lo('🙏 ไว้คราวหน้า', '🙏 ໄວ້ຄາວໜ້າ'),
                            'text' => FortuneLocaleService::lo('ไว้คราวหน้า', 'ໄວ້ຄາວໜ້າ'),
                        ];

                        return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $quickReplies);
                    }

                    // 🌐 localize Quick Reply labels
                    if ($offerFree) {
                        $quickReplies[] = [
                            'label' => FortuneLocaleService::lo('🎁 ทำนายฟรี', '🎁 ທຳນາຍຟຣີ'),
                            'text' => FortuneLocaleService::lo('ทำนายฟรี', 'ທຳນາຍຟຣີ'),
                        ];
                    }
                    // 🌙 (2026-05-23) Deep 39฿ ปิด — ซ่อนปุ่ม
                    if ($deepEnabled) {
                        $quickReplies[] = [
                            'label' => FortuneLocaleService::lo('🔹 39฿ พื้นฐาน', '🔹 39฿ ພື້ນຖານ'),
                            'text' => '39',
                        ];
                    }
                    if ($celticEnabled) {
                        $quickReplies[] = [
                            'label' => FortuneLocaleService::lo('ดู vip ส่วนตัว 99บาท', 'ดู vip ส่วนตัว 99บาท'),
                            'text' => '99',
                        ];
                    }
                    // 🪬 (2026-06-24) ปุ่มโหมดดูคุณไสย์ — ส่ง text "ดูคุณไสย" → handleTierChoice จับ keyword
                    if ((bool) ($result['black_magic_enabled'] ?? false)) {
                        $quickReplies[] = [
                            'label' => FortuneLocaleService::lo('🪬 ดูคุณไสย 99฿', '🪬 ເບິ່ງຄຸນໄສ 99฿'),
                            'text' => 'ดูคุณไสย',
                        ];
                    }
                    $quickReplies[] = [
                        'label' => FortuneLocaleService::lo('❌ ยกเลิก', '❌ ຍົກເລີກ'),
                        'text' => FortuneLocaleService::lo('ยกเลิก', 'ຍົກເລີກ'),
                    ];

                    return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $quickReplies);
                })(),

                // 💰 (2026-05-08) Pricing menu (LINE) — ส่งกล่องราคา + ปุ่มเริ่มดูดวง
                'pricing_menu' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $pricing = $result['pricing'] ?? [];
                    $deepEnabled = $this->settings->isDeepReadingEnabled();
                    $celticEnabled = (bool) ($pricing['celtic_enabled'] ?? false);
                    $freeEnabled = (bool) ($pricing['free_enabled'] ?? false);

                    // 🎴 (2026-08-23) ลูกค้าถามราคา → ตอบด้วยการ์ดแพคเกจมีรูป ชุดเดียวกับ tier_choice
                    //   ให้หน้าตาเหมือนกันทุกทางเข้า ไม่ใช่ถามราคาได้ข้อความ กดปุ่มได้การ์ด
                    //   ⚠️ freeEnabled → ข้ามการ์ด (ชุดการ์ดไม่มีใบ "ทำนายฟรี" ปุ่มฟรีจะหาย)
                    //   ⚠️ lineFlex() คืน null เมื่อราคาไม่ตรงรูป → ตกกลับกล่องข้อความเดิมด้านล่าง
                    $cardSent = false;
                    if (! $freeEnabled && ($deepEnabled || $celticEnabled)) {
                        try {
                            $celticOnlyIntro = ! $deepEnabled && $celticEnabled;
                            $cardBuilder = app(\App\Services\Fortune\FortunePackageCardBuilder::class);
                            $flex = $cardBuilder->lineFlex([
                                'deep_enabled' => $deepEnabled,
                                'celtic_enabled' => $celticEnabled,
                                'black_magic_enabled' => (bool) ($pricing['black_magic_enabled'] ?? false),
                                'celtic_only_intro' => $celticOnlyIntro,
                                'deep_price' => $pricing['deep_price'] ?? null,
                                'celtic_price' => $pricing['celtic_price'] ?? null,
                                'deep_window' => $pricing['deep_window'] ?? 7,
                                'qa_window' => $pricing['qa_window'] ?? 15,
                                'q_limit_text' => $pricing['q_limit_text'] ?? 'ไม่จำกัด',
                            ]);

                            if ($flex !== null) {
                                // 🖼️ (2026-10-12) ลูกค้าใหม่: ภาพตัวอย่าง (≤3) + ข้อความรวมกล่องเดียวกับข้อความนำ → รวม ≤ 5 กล่อง
                                [$showImgs, $showText] = $this->lineSalesShowcase($lineService, $userId, $deepEnabled, $celticEnabled, $pricing['deep_price'] ?? null, $pricing['celtic_price'] ?? null);
                                $intro = $cardBuilder->intro($celticOnlyIntro);
                                $cardSent = (bool) $lineService->sendMessagesWithReplyFallback($userId, [
                                    ...$showImgs,
                                    $lineService->buildTextObject($showText !== '' ? $showText."\n\n".$intro : $intro),
                                    $lineService->buildFlexObject(
                                        $flex,
                                        '💎 อัตราค่าครูของแม่หมอจันทรา',
                                        [['label' => '🙏 ไว้คราวหน้า', 'text' => 'ไว้คราวหน้า']]
                                    ),
                                ], $replyToken);
                            }

                            if (! $cardSent) {
                                \Illuminate\Support\Facades\Log::warning('LINE pricing_menu: การ์ดแพคเกจล้มเหลว — fallback กล่องข้อความ', [
                                    'user_id' => $userId,
                                    'flex_null' => $flex === null,
                                ]);
                            }
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('LINE pricing_menu: การ์ดแพคเกจ exception — fallback กล่องข้อความ', [
                                'user_id' => $userId,
                                'err' => $e->getMessage(),
                            ]);
                        }
                    }

                    $quickReplies = [];
                    if ($freeEnabled) {
                        $quickReplies[] = ['label' => '🎁 ทำนายฟรี', 'text' => 'ทำนายฟรี'];
                    }
                    // 🌙 (2026-05-23) Deep 39฿ ปิด — ซ่อนปุ่ม
                    if ($deepEnabled) {
                        $quickReplies[] = ['label' => '🔹 เริ่ม 39 บาท', 'text' => 'ดูดวง'];
                    }
                    if ($celticEnabled) {
                        $quickReplies[] = ['label' => '👑 VIP 99 บาท', 'text' => '99'];
                    }

                    $sent = $cardSent
                        ? true
                        : $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $quickReplies);

                    // 🙏 (2026-05-14) AI follow-up — แม่หมออธิบาย "ค่าครู" แบบสนทนา ปรับ tone ตาม persona
                    try {
                        \App\Jobs\SendPricingFollowUpJob::dispatch('line', $userId, $pricing)
                            ->delay(now()->addSeconds(4));
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Pricing followup dispatch fail (LINE)', ['err' => $e->getMessage()]);
                    }

                    return $sent;
                })(),

                // 💳 (2026-05-14) Payment info (LINE) — ส่งเลขบัญชี + QR
                //   💸 (2026-09-01) เดิม push รูป QR + push ข้อความ = 2 push ทั้งที่ตอบข้อความสด
                //   → รวมเป็นชุดเดียว reply-first (ฟรี) + fallback push อัตโนมัติ
                'payment_info' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $payMsgs = [];
                    $qrUrl = $result['payment_qr_url'] ?? null;
                    if ($qrUrl) {
                        try {
                            $payMsgs[] = $lineService->imageMessageObject($qrUrl);
                        } catch (\Throwable $e) {
                            Log::warning('LINE: เตรียมรูป payment QR ไม่สำเร็จ', ['err' => $e->getMessage()]);
                        }
                    }
                    $payMsgs[] = ['type' => 'text', 'text' => mb_substr($message, 0, 4900)];

                    return $lineService->sendMessagesWithReplyFallback($userId, $payMsgs, $replyToken);
                })(),

                // 💚 (2026-09-06) ลูกค้าขอไลน์ (ฝั่ง LINE = ขอไว้ส่งต่อให้เพื่อน) — QR + ข้อความ
                //   💸 reply-first ชุดเดียว (ฟรี) — ห้ามแยก push รูป + push ข้อความ (โควต้า 300/เดือน)
                'line_add_friend' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $lineMsgs = [];
                    if (! empty($result['line_qr_url'])) {
                        try {
                            $lineMsgs[] = $lineService->imageMessageObject($result['line_qr_url']);
                        } catch (\Throwable $e) {
                            Log::warning('LINE: เตรียม QR เพิ่มเพื่อนไม่สำเร็จ', ['err' => $e->getMessage()]);
                        }
                    }
                    $lineMsgs[] = ['type' => 'text', 'text' => mb_substr($message, 0, 4900)];

                    return $lineService->sendMessagesWithReplyFallback($userId, $lineMsgs, $replyToken);
                })(),

                // 🌍 (2026-08-23) ลูกค้าต่างประเทศถามเรื่องโอน (LINE) — แนบปุ่ม "จ่ายบัตร"
                //   ปุ่มจำเป็นจริง: ลูกค้าต่างชาติหลายคนพิมพ์ไทยไม่ได้ ถ้าไม่มีปุ่มก็ตัน
                'international_payment_info' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $lineQr = [];
                    foreach (($result['quick_replies'] ?? []) as $b) {
                        $lineQr[] = [
                            'label' => mb_substr($b['label'] ?? ($b['title'] ?? ''), 0, 20),
                            'text' => $b['text'] ?? ($b['label'] ?? ($b['title'] ?? '')),
                        ];
                    }

                    if (empty($lineQr)) {
                        // 💸 (2026-09-01) reply-first — token สดอยู่ใน closure แต่ของเดิมไม่ใช้ (push ฟรีๆ)
                        return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
                    }

                    return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $lineQr);
                })(),

                // 🌍 (2026-08-23) ยืนยันสลับไปจ่ายบัตร (LINE) — ปุ่มจำเป็น การกดนี้ปิดบิลไทยทิ้ง
                'foreign_card_confirm' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '✅ ยืนยัน จ่ายบัตร', 'text' => 'CARD_CONFIRM_YES'],
                    ['label' => '↩️ ใช้ QR ไทยต่อ', 'text' => 'CARD_CONFIRM_NO'],
                ]),

                // 🎁 (2026-05-03) ทำนายฟรี — ส่งภาพไพ่ + คำทำนาย + Quick Reply [39][99][ไม่สนใจ]
                'free_card_drawn' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $deepEnabled = $this->settings->isDeepReadingEnabled();
                    $celticEnabled = (bool) ($this->settings->enable_celtic_cross ?? false);
                    $deepPrice = (int) (FortuneTellingSetting::getSettings()->deep_reading_price ?? 39);
                    $celticPrice = (int) app(CelticCrossService::class)->getPrice();

                    // 🌐 localize Quick Reply labels
                    $quickReplies = [];
                    // 🌙 (2026-05-23) Deep 39฿ ปิด — ซ่อนปุ่ม
                    if ($deepEnabled) {
                        $quickReplies[] = [
                            'label' => FortuneLocaleService::lo("🔹 ดูดวง {$deepPrice}฿", "🔹 ເບິ່ງດວງ {$deepPrice}฿"),
                            'text' => '39',
                        ];
                    }
                    if ($celticEnabled) {
                        $quickReplies[] = [
                            'label' => "👑 VIP {$celticPrice}฿",
                            'text' => '99',
                        ];
                    }
                    $quickReplies[] = [
                        'label' => FortuneLocaleService::lo('🌙 ไม่สนใจ', '🌙 ບໍ່ສົນໃຈ'),
                        'text' => FortuneLocaleService::lo('ไม่สนใจ', 'ບໍ່ສົນໃຈ'),
                    ];

                    // 💸 (2026-07-24) ประหยัด push: มีรูปไพ่ → รวม image+text+QR ใน reply เดียว (ฟรี)
                    //   เดิม sendImage (push) + reply แยก = 1 push; ตอนนี้ reply-first = 0 push (fallback push ถ้า token หมด)
                    if (! empty($result['tarot_image_url'])) {
                        return $lineService->sendImageAndTextWithReplyFallback($userId, $result['tarot_image_url'], $message, $quickReplies, $replyToken);
                    }

                    return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $quickReplies);
                })(),

                // 🌙 (2026-05-03) ลูกค้าปฏิเสธ upsell — คำลา + ปรัชญา (ไม่ฮาร์ดเซล ไม่มีปุ่ม)
                'free_card_declined' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // 🎁 (2026-05-03) free flow chitchat / fail — text + tier menu QR
                'free_card_chitchat', 'free_card_draw_failed', 'free_card_ai_failed' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // 🎁 (2026-05-03) ดูคำทำนายฟรีย้อนหลัง — ส่งภาพไพ่ + ข้อความ
                'view_reading_free' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    // 💸 (2026-07-24) ประหยัด push: รวมรูป+ข้อความใน reply เดียว (เดิม image push + reply แยก)
                    if (! empty($result['tarot_image_url'])) {
                        return $lineService->sendMessagesWithReplyFallback($userId, [
                            $lineService->buildImageObject($result['tarot_image_url']),
                            ['type' => 'text', 'text' => mb_substr($message, 0, 4900)],
                        ], $replyToken);
                    }

                    return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
                })(),

                // 🔧 (2026-05-03) bills รอชำระ — text only (LINE)
                'view_reading_celtic_pending', 'view_reading_deep_pending' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // 🔒 (2026-05-03) Pay-First Gate responses — บิลค้าง resend QR / revive (LINE)
                'payment_lock_pending', 'payment_lock_revived' => $this->sendLinePaymentResponse($lineService, $userId, $result, $replyToken),

                // 💳 (2026-05-09) Stripe payment method selection (LINE Quick Reply)
                'awaiting_payment_method' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, array_map(
                    fn ($qr) => ['label' => $qr['label'] ?? $qr['text'] ?? '', 'text' => $qr['text'] ?? $qr['payload'] ?? ''],
                    $result['quick_replies'] ?? [
                        ['label' => '💚 QR ไทย', 'text' => 'PAY_METHOD_QR_THAI'],
                        ['label' => '💳 บัตร ตปท.', 'text' => 'PAY_METHOD_STRIPE'],
                    ]
                )),

                // 💳 (2026-05-09) Stripe Checkout link sent / reminder (LINE) — ลิงก์อยู่ใน text body
                'pending_stripe_payment', 'pending_stripe_payment_reminder' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '💳 จ่ายต่อ', 'text' => 'STRIPE_RESUME'],
                    ['label' => '↩️ ใช้ QR Thai', 'text' => 'PAY_METHOD_QR_THAI'],
                ]),

                // 🔒 (2026-05-03) reach revive limit — admin only (text-only)
                'payment_lock_admin' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // 🗑️ (2026-07-24) ลบ dead render cases (LINE): delivery_confirm_prompt/invalid,
                //   pay_later_reconfirm/invalid/declined, delivery_cancelled — ระบบจ่ายทีหลังถูกลบแล้ว
                //   action พวกนี้ไม่ถูกสร้างอีก (ตกไป pay_later_removed no-op) — รวมปุ่ม "✅ รับคำทำนาย"

                // 💎 deliver_with_qr — ใช้ payment template (LINE)
                'deliver_with_qr' => $this->sendLinePaymentResponse($lineService, $userId, $result, $replyToken),

                // 🔮 Celtic Cross actions (2026-04-29)
                // celtic_pending_payment_reuse → resume guard เจอบิลเก่า (2026-05-04)
                'celtic_pending_payment', 'celtic_pending_payment_reuse' => $this->sendLinePaymentResponse($lineService, $userId, $result, $replyToken),

                // celtic_card_picked → ส่งรูปไพ่ + ปุ่ม "เปิดไพ่ใบที่ N"
                // 🩹 (2026-05-05) Refactor — combine image+text ใน reply call เดียว
                //   เดิม: sendImage (push, ใช้ quota) + sendLineMessageWithQuickReply (reply)
                //         → 2 API calls + ดูค้าง ลื่นไหลไม่ดี
                //   ใหม่: replyMessage([image, text+quickReply]) → 1 call ฟรี + เร็วขึ้น
                //   + dynamic label "🃏 เปิดไพ่ใบที่ N" (เหมือน FB) — ผู้สูงอายุเข้าใจ
                //   + เพิ่ม 'celtic_restart_hint', 'celtic_already_in_session'
                // 🧾 (2026-06-01) slipok_recovered_celtic — กู้บิลด้วยสลิป (recoverCelticFromVerifiedSlip)
                //   override action แต่ response = promptNextCelticCard → ต้อง render แบบ celtic (ปุ่ม "เปิดไพ่")
                //   เดิมตกไป default → ได้ปุ่ม generic "ดูดวง" (สับสน — ลูกค้าจ่ายแล้วต้องพิมพ์ "พร้อม" เปิดไพ่)
                // 🧾 (2026-06-07) + slipok_approved_celtic + fuzzy_auto_approved_celtic — เหตุผลเดียวกับ FB ด้านบน (promptNextCelticCard → ต้อง render celtic)
                // 📌 (2026-09-04) celtic_question_parked — ลูกค้าถามระหว่างยังเปิดไพ่ไม่ครบ
                //   ต้อง render แบบ celtic (มีปุ่ม "เปิดไพ่") ไม่ใช่ default ที่ให้ปุ่ม "ดูดวง 39/99"
                //   ลูกค้าจ่ายแล้ว เห็นปุ่มขายซ้ำ = สับสน (เหตุผลเดียวกับ FTU-260607-P3861)
                'celtic_card_picked', 'celtic_pick_prompt', 'celtic_chitchat_reminder', 'celtic_reset',
                'celtic_restart_hint', 'celtic_already_in_session', 'celtic_question_parked',
                'slipok_recovered_celtic',
                'slipok_approved_celtic', 'fuzzy_auto_approved_celtic' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    // 🃏 Dynamic label ตามจำนวนไพ่ที่เปิด
                    $reading = $result['reading'] ?? null;
                    $picked = method_exists($reading, 'getCelticPickedCount') ? $reading->getCelticPickedCount() : 0;
                    // 🆕 (2026-05-17) ซ่อนปุ่ม "สับใหม่" เมื่อใช้ครบโควต้า 1 ครั้งแล้ว
                    $canShuffle = $reading && method_exists($reading, 'canShuffleCelticAgain') && $reading->canShuffleCelticAgain();

                    // 🛡️ (2026-05-21) Smart quick replies — ครบ 10 ใบ → แค่ "ยุติการทำนาย"
                    //   เคสจริง: ลูกค้าเปิดครบ 10 ใบเข้า Q&A mode แล้ว แต่ปุ่ม "เปิดไพ่ใบถัดไป"
                    //            + "สับใหม่" ยังโชว์อยู่ → ลูกค้าสับสน
                    //   user spec: "ปุ่มเปิดไพ่ ยังอยู่ทั้งๆ ที่เปิดไพ่ครบแล้ว"
                    //
                    //   Format: simple {label, text} — sendMessage แปลงเป็น LINE format ภายใน
                    $quickReplies = [];
                    if ($picked >= 10) {
                        // ครบ 10 ใบ — Q&A mode → ไม่มีปุ่ม
                        // 🛑 (2026-06-01, user) เอาปุ่ม "เลิกทำนายและสรุปผล" ออก — คนเผลอกดก่อนจบจริง
                        //   พิมพ์คำถามต่อได้เลย / จบเองด้วยการ "พิมพ์ เลิก" ($quickReplies = [] = ไม่มีปุ่ม ปลอดภัย)
                    } else {
                        // ยังเปิดไม่ครบ → ปุ่มเปิดไพ่ + สับใหม่ (ถ้ามีสิทธิ์)
                        // 🛑 (2026-08-13, owner) ตัดปุ่ม "❌ ยกเลิก" ออก — ขั้นนี้จ่าย 99 มาแล้ว
                        //    ปุ่มยกเลิกติดปุ่มเปิดไพ่ = กดพลาดทิ้งบิลที่จ่ายแล้ว
                        //    (ตัดพร้อมกันทั้ง FB และ LINE ให้เหมือนกัน — พิมพ์ "ยกเลิก" ยังได้ผลเดิม)
                        // 🔢 (2026-08-17 owner) บอกเลขใบทุกครั้ง — เหตุผลเดียวกับฝั่ง FB (:1083)
                        $nextLabel = '🃏 เปิดไพ่ใบที่ '.min($picked + 1, 10);
                        $quickReplies[] = ['label' => $nextLabel, 'text' => 'พร้อม'];
                        if ($canShuffle) {
                            $quickReplies[] = ['label' => '🔄 สับใหม่', 'text' => 'สับใหม่'];
                        }
                    }

                    // 🚨 (2026-05-21) ENTRY LOG — กัน silent path ไม่รู้ว่า handler เคยรันไหม
                    \Log::info('LINE Celtic handler ENTRY', [
                        'user_id' => $userId,
                        'action' => $result['action'] ?? null,
                        'reading_id' => $reading?->id,
                        'picked' => $picked,
                        'has_reply_token' => ! empty($replyToken),
                        'has_image' => ! empty($result['tarot_image_url']),
                        'msg_len' => mb_strlen($message),
                    ]);

                    // 💸 (2026-07-24) ประหยัด push: reply ก่อน (ฟรี) → fallback push
                    //   เดิม force push ทุกใบ (9 ใบ = 9 push/Celtic) เพราะกลัว reply ไม่เสถียร
                    //   แต่ replyToken ที่นี่ "สด" (มาจาก webhook ที่ลูกค้าเพิ่งพิมพ์ 'พร้อม')
                    //   + รูป composite ไพ่สร้าง sync (GD sub-second) → reply ทันใน 60s แน่นอน
                    //   ⚠️ คง push fallback เสมอ (reliability — ลูกค้าจ่าย 99฿ ต้องเห็นไพ่)
                    //   sendImageAndTextWithReplyFallback / sendLineMessageWithQuickReply = reply-first + push fallback ในตัว
                    \Log::info('LINE Celtic: send (reply-first, push fallback)', [
                        'user_id' => $userId,
                        'reading_id' => $reading?->id,
                        'has_reply_token' => ! empty($replyToken),
                    ]);

                    $pushOk = false;
                    $imageUrl = $result['tarot_image_url'] ?? null;
                    $celticCard = $result['celtic_card'] ?? null;
                    try {
                        if (! empty($imageUrl) && is_array($celticCard) && ($result['action'] ?? '') === 'celtic_card_picked') {
                            // 🎨 (2026-07-25) เปิดไพ่ → Flex กล่องเดียว (รูปไพ่ + ชื่อ + ความหมาย + ขั้นตอนถัดไป)
                            //   user spec: "รูปและคำแนะนำเป็นกราฟฟิคอยู่กล่องเดียวกัน" — สวยขึ้น + เหลือช่อง object ใน call
                            //   reply-first (ฟรี) → push fallback; ถ้า Flex ส่งไม่ผ่าน (400/content) → fallback รูป+ข้อความแบบเดิม
                            $cardFlex = $lineService->buildFlexObject(
                                $lineService->buildCelticCardFlexBubble($imageUrl, $celticCard),
                                "🃏 ไพ่ใบที่ {$picked}/10 — ".($celticCard['card_name_th'] ?? 'เปิดไพ่'),
                                $quickReplies
                            );
                            $pushOk = $lineService->sendMessagesWithReplyFallback($userId, [$cardFlex], $replyToken);
                            if (! $pushOk) {
                                // 🛡️ Flex ล้มเหลว → รูป+ข้อความธรรมดา (push) — ลูกค้าจ่าย 99฿ ต้องเห็นไพ่เสมอ
                                \Log::warning('LINE Celtic: card Flex ล้มเหลว — fallback image+text', [
                                    'user_id' => $userId,
                                    'reading_id' => $reading?->id,
                                ]);
                                $pushOk = $lineService->sendImageAndText($userId, $imageUrl, $message, $quickReplies);
                            }
                        } elseif (! empty($imageUrl)) {
                            // มีรูป → reply รวม image+text (ฟรี) → fallback combined push
                            $pushOk = $lineService->sendImageAndTextWithReplyFallback($userId, $imageUrl, $message, $quickReplies, $replyToken);
                        } else {
                            // ไม่มีรูป → text + quick reply (reply-first + push fallback)
                            $pushOk = $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $quickReplies);
                        }
                        \Log::info('LINE Celtic: combined push result', [
                            'user_id' => $userId,
                            'reading_id' => $reading?->id,
                            'success' => $pushOk,
                            'has_image' => ! empty($imageUrl),
                            'msg_preview' => mb_substr($message, 0, 80),
                        ]);
                    } catch (\Throwable $e) {
                        \Log::error('LINE Celtic: combined push exception', [
                            'user_id' => $userId,
                            'reading_id' => $reading?->id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    if (! $pushOk) {
                        \Log::critical('LINE Celtic: combined push ล้มเหลว — ลูกค้าไม่เห็นไพ่!', [
                            'user_id' => $userId,
                            'reading_id' => $reading?->id,
                            'action' => $result['action'] ?? null,
                            'message_preview' => mb_substr($message, 0, 100),
                            'hint' => 'ตรวจ LINE token / push quota / userId',
                        ]);
                    }

                    return $pushOk;
                })(),

                // celtic_all_picked → ส่งภาพ composite + ขอ Q1 + ปุ่ม "เริ่มถามคำถาม"
                // 🆕 (2026-05-06) เพิ่ม Quick Reply ปุ่ม "เริ่มถามคำถาม" ให้ user รู้ว่าทำอะไรต่อ
                'celtic_all_picked' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    // 💸 (2026-07-24) ประหยัด push: รวมภาพ spread + summary + ข้อความ ใน reply เดียว (ฟรี)
                    //   เดิม sendImage×2 (2 push) + reply = 2 push; ตอนนี้ reply-first รวม = 0 push (fallback push 1 ครั้ง)
                    //   replyToken สด (มาจาก webhook เปิดไพ่ใบที่ 10) — reply ทันเวลา
                    $msgObjs = [];
                    if (! empty($result['tarot_image_url'])) {
                        $msgObjs[] = $lineService->buildImageObject($result['tarot_image_url']);
                    }
                    if (! empty($result['celtic_summary_image_url'])) {
                        $msgObjs[] = $lineService->buildImageObject($result['celtic_summary_image_url']);
                    }
                    // 🛑 (2026-05-14 v2) ลบ "พอแค่นี้" ออกจาก opening — AI ทักเองแล้ว
                    $msgObjs[] = ['type' => 'text', 'text' => mb_substr($message, 0, 4900)];

                    $ok = $lineService->sendMessagesWithReplyFallback($userId, $msgObjs, $replyToken);

                    // 🐛 (2026-06-21) mark พื้นดวง (seq=1) delivered เมื่อส่งสำเร็จ — กัน fortune:celtic-redeliver
                    //   cron จับ delivered_at=null แล้ว re-push ซ้ำ (base-chart path ตกหล่นจาก fix 2026-05-28/29
                    //   ที่ใส่ให้ celtic_question_answered). idempotent: ตอน all_picked มีแค่ seq=1 answered → mark seq=1
                    if ($ok) {
                        try {
                            ($result['reading'] ?? null)?->celticQuestions()
                                ->whereNotNull('answered_at')
                                ->whereNull('delivered_at')
                                ->update(['delivered_at' => now()]);
                        } catch (\Throwable $e) {
                            \Log::debug('LINE Celtic all_picked: markDelivered fail (non-blocking)', ['error' => $e->getMessage()]);
                        }
                    }

                    return $ok;
                })(),

                // 🛑 (2026-05-16) เอาปุ่ม "ถามต่อ" ออก — เหลือแค่ "ยุติการทำนาย"
                // 🛡️ (2026-05-21) Force push — replyMessage ไม่เสถียร (ลูกค้าจ่าย 99฿
                //   ทำนายเสร็จที่ server แต่ไม่ส่งถึงลูกค้าบน LINE)
                // 🆕 (2026-05-23) celtic_continue = alias หลัง user ยืนยัน "ขอคุยต่อ"
                'celtic_question_answered', 'celtic_qa_prompt_resume', 'celtic_continue' => (function () use ($lineService, $userId, $message, $result, $replyToken) {
                    $reading = $result['reading'] ?? null;

                    // 💸 (2026-08-31) เลิก force push — ลอง reply ก่อนเสมอ
                    //   🐛 ของเดิม (2026-05-21) ไม่รับ `$replyToken` เข้า closure ด้วยซ้ำ แล้วยัด `null`
                    //      ทุกจุดส่ง เหตุผลที่เขียนไว้คือ "replyMessage ไม่เสถียร" — วันนี้พิสูจน์แล้วว่าไม่จริง
                    //      (2026-08-31: `LINE Reply Message Error` = 0 ทั้งไฟล์ล็อก · ไพ่ 10 ใบ reply ผ่านหมด ≤1 วิ)
                    //   ราคาที่จ่าย: มีของฟรีอยู่ในมือแล้วโยนทิ้ง → ไปตายที่โควต้า → คำตอบถูก park
                    //      → ออกตอนลูกค้าถามข้อถัดไป = **off-by-one ถาวร** (ช้า 25-177 วิ วัดจาก reading 11901)
                    //   วัดจริง: AI Celtic Q&A ใช้ 20-40 วิ · หน้าต่าง reply 60 วิ ⇒ ทันสบายๆ
                    //   📖 .claude/LINE_MESSAGING_RULES.md กฎข้อ 1 (บันได) + กฎข้อ 3 (ตัวเลขเวลา)
                    \Log::info('LINE Celtic Q&A: delivery (reply-first, push fallback)', [
                        'user_id' => $userId,
                        'action' => $result['action'] ?? null,
                        'reading_id' => $reading?->id,
                        'has_reply_token' => ! empty($replyToken),
                        'msg_len' => mb_strlen($message),
                    ]);

                    $textOk = false;

                    // 💬 (2026-08-28) โหมดแยกกล่องบับเบิ้ล — **default ปิดฝั่ง LINE**
                    //   เปิดเมื่อไหร่ กล่อง 2..N ต้อง push ใบละ 1 โควตา (แพลนนี้ 300/เดือน)
                    //   ปิดอยู่ = ตกลงไปเส้นรวม push เดิมด้านล่าง ไม่มีอะไรเปลี่ยนเลย
                    $lineBubbles = $this->bubblesFor('line', $userId, $message);

                    if (count($lineBubbles) >= 2) {
                        $firstBubble = array_shift($lineBubbles);

                        // 💸 (2026-08-31) กล่องแรกใช้ replyToken (ฟรี) — เดิมยัด null = push ทิ้งเปล่า
                        //   กล่อง 2..N ยังต้อง push อยู่ดี (ทยอยส่งทีหลังผ่าน job) ⇒ โหมดนี้จึงยัง
                        //   default ปิดฝั่ง LINE ตามเดิม แต่ถ้าเปิดเมื่อไหร่ อย่างน้อยกล่องแรกไม่เสียโควต้า
                        $textOk = $lineService->sendMessagesWithReplyFallback(
                            $userId,
                            [$lineService->buildTextObject($firstBubble)],
                            $replyToken
                        );

                        if ($textOk) {
                            [$gapMin, $gapMax] = $this->bubbleGap();

                            // 🛟 จดกล่องที่เหลือลง MySQL ก่อนขึ้นคิว (ตาข่ายกู้ของ cron)
                            \App\Jobs\SendFortuneBubbleJob::rememberPending(
                                $reading?->id,
                                'line',
                                $userId,
                                $lineBubbles,
                                ! empty($result['suggestion_box']) && ! empty($result['quick_replies'])
                                    ? (string) $result['suggestion_box']
                                    : null,
                                ! empty($result['suggestion_box']) ? ($result['quick_replies'] ?? []) : [],
                            );

                            try {
                                \App\Jobs\SendFortuneBubbleJob::dispatch(
                                    'line',
                                    $userId,
                                    $lineBubbles,
                                    ! empty($result['suggestion_box']) && ! empty($result['quick_replies'])
                                        ? (string) $result['suggestion_box']
                                        : null,
                                    ! empty($result['suggestion_box']) ? ($result['quick_replies'] ?? []) : [],
                                    $gapMin,
                                    $gapMax,
                                    $reading?->id,
                                )->delay(now()->addSeconds(random_int($gapMin, $gapMax)));
                            } catch (\Throwable $e) {
                                \Log::critical('💬 Bubble LINE Celtic: ขึ้นคิวไม่ได้ — ส่งที่เหลือรวดเดียว', [
                                    'user_id' => $userId,
                                    'reading_id' => $reading?->id,
                                    'error' => $e->getMessage(),
                                ]);

                                $rest = trim(implode("\n\n", $lineBubbles));

                                if ($rest !== '') {
                                    $lineService->sendMessage($userId, $rest);
                                }

                                \App\Jobs\SendFortuneBubbleJob::clearPending($reading?->id);
                            }
                        }

                    } else {
                        // 🛑 (2026-06-01, user) เอาปุ่ม "เลิกทำนายและสรุปผล" ออก — คนเผลอกดก่อนจบจริง
                        //   ลูกค้าจบเองด้วยการ "พิมพ์ เลิก"
                        // 💸 (2026-07-24) ประหยัด push: รวมคำตอบ + กล่องคำถามแนะนำ (suggestion box + ปุ่มเลข)
                        //   เป็น push เดียว (เดิม 2 push แยก). post-AI-generate → token หมด → push (เลี่ยงไม่ได้)
                        //   แต่รวม 2→1 ได้. ปุ่มเลข (label/text) ไม่มี "ดูดวง" → ไม่โดน stripFortuneStartQuickReplies
                        // 🐛 (2026-07-25) คำตอบยาวเกิน 4900 → แบ่งหลายกล่อง (เดิม mb_substr ตัดทิ้งเงียบๆ)
                        //   เคสปกติ (1,500-3,000 ตัวอักษร) = กล่องเดียวเหมือนเดิม — ไม่มี behavior change
                        $celticMsgs = [];
                        foreach ($lineService->splitTextForFlexPublic($message, 4500) as $chunk) {
                            $celticMsgs[] = $lineService->buildTextObject($chunk);
                        }
                        if (! empty($result['suggestion_box']) && ! empty($result['quick_replies'])) {
                            $celticMsgs[] = $lineService->buildTextObject($result['suggestion_box'], $result['quick_replies']);
                        }
                        // ปกติ ≤5 objects = call เดียว (sendMessagesWithReplyFallback slice ที่ 5 — เกินให้แบ่ง batch)
                        // 🐛 (2026-05-28 → 2026-07-25) retry เฉพาะ batch ที่พัง — ห้าม resend ทั้งชุด
                        //   (เดิม retry ยิงใหม่หมด → batch ที่สำเร็จแล้วถูกส่งซ้ำ ลูกค้าเห็นคำตอบ 2 รอบ)
                        $celticBatches = array_chunk($celticMsgs, 5);
                        try {
                            $textOk = true;
                            // 💸 (2026-08-31) batch แรกใช้ replyToken (ฟรี) — ที่เหลือ token หมดสิทธิ์แล้ว
                            //   ⚠️ replyToken ใช้ได้ **ครั้งเดียว** → batch 2+ และทุก retry ต้องส่ง null
                            //      ถ้า retry ด้วย token เดิมจะได้ 400 เสมอ = เสียเวลาเปล่า
                            //   เจ้าของสั่ง (2026-08-31): "สงวน push ไว้เมื่อส่งไม่ออกสองถึงสามครั้ง"
                            //      ⇒ ลองรวม 3 ครั้ง/batch (reply → push → push) ก่อนยอมแพ้
                            //      ยอมแพ้แล้วไม่ทิ้ง — ไม่ markDelivered ⇒ parked delivery ส่งคืนฟรีรอบหน้า
                            $tokenForBatch = $replyToken;
                            foreach ($celticBatches as $batch) {
                                $batchOk = $lineService->sendMessagesWithReplyFallback($userId, $batch, $tokenForBatch);
                                $tokenForBatch = null; // เผาไปแล้ว — batch ถัดไปห้ามใช้ซ้ำ

                                for ($attempt = 2; ! $batchOk && $attempt <= 3; $attempt++) {
                                    usleep(800000); // กัน transient LINE blip
                                    $batchOk = $lineService->sendMessagesWithReplyFallback($userId, $batch, null);
                                }

                                $textOk = $batchOk && $textOk;
                            }
                            \Log::info('LINE Celtic Q&A: delivery (combined answer+suggestion) result', [
                                'user_id' => $userId,
                                'reading_id' => $reading?->id,
                                'success' => $textOk,
                                'objects' => count($celticMsgs),
                                'msg_preview' => mb_substr($message, 0, 100),
                            ]);
                        } catch (\Throwable $e) {
                            $textOk = false;
                            \Log::error('LINE Celtic Q&A: push (combined) exception', [
                                'user_id' => $userId,
                                'reading_id' => $reading?->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    // 🐛 (2026-05-28) mark delivered เมื่อส่งสำเร็จ — กัน cron re-deliver ซ้ำ
                    // 🐛 (2026-05-29) mark ตรง row by sequence — เลิกเดา orderByDesc (กัน race/orphan → mark ผิด row → ซ้ำ)
                    if ($textOk && $reading) {
                        try {
                            // ไม่มี sequence = ไม่ใช่คำตอบรายข้อ (ชวนถามต่อ / ดีบัก) → ไม่หมายข้อไหนเลย
                            //   เดาเมื่อไหร่ คำตอบที่ยังไม่ถึงลูกค้าจะกลายเป็น "ส่งแล้ว" และไม่มีใครตามส่งให้
                            $seq = $result['sequence'] ?? null;
                            if ($seq !== null) {
                                $reading->celticQuestions()->where('sequence', (int) $seq)->whereNotNull('answered_at')->first()?->markDelivered();
                            }
                        } catch (\Throwable $e) {
                            \Log::debug('LINE Celtic: markDelivered fail (non-blocking)', ['error' => $e->getMessage()]);
                        }
                    }

                    if (! $textOk) {
                        \Log::critical('LINE Celtic Q&A: ส่งคำทำนายล้มเหลว — ลูกค้าไม่ได้รับ! (cron จะ re-deliver)', [
                            'user_id' => $userId,
                            'reading_id' => $reading?->id,
                            'msg_preview' => mb_substr($message, 0, 200),
                        ]);
                    }

                    // 💸 (2026-07-24) กล่องคำถามแนะนำ (suggestion box) รวมเข้า push เดียวกับคำตอบด้านบนแล้ว
                    //   (เดิมยิงแยกอีก 1 push) — ดูการรวมที่ $celticMsgs ด้านบน

                    return $textOk;
                })(),

                // 🆕 (2026-05-17) celtic_typing_only — typing delay 60-120s pattern (LINE OA ไม่มี typing indicator)
                //   Trait dispatch SendCelticDelayedPrediction job แล้ว — channel manager no-op
                //   ลูกค้ารู้แล้วว่าต้องรอ 1-2 นาที (sendCelticThinkingAck แจ้งไว้)
                'celtic_typing_only' => true,

                // 🆕 (2026-05-23) celtic_end_confirm — 2-step confirm dialog ก่อนจบ session (LINE)
                //    user spec: "ถามก่อนว่าจะเลิกแล้วสรุปเลยจริงไหม เพราะบางคนมือไปกดผิด"
                //    💸 (2026-09-01) ตอบข้อความ "เลิก" ที่ลูกค้าเพิ่งพิมพ์ = token สด → reply ฟรี (เดิม push)
                'celtic_end_confirm' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '✅ ใช่ ส่งสรุปเลย', 'text' => 'ส่งสรุปเลย'],
                    ['label' => '↩️ ขอคุยต่ออีกหน่อย', 'text' => 'ขอคุยต่อ'],
                ]),

                // 🎙️ (2026-05-08) celtic_session_ended (LINE) — ภาพ + closing
                //                 Voice ส่งผ่าน ProcessVoiceSummaryJob async (push หลัง 5-15s)
                'celtic_session_ended' => (function () use ($lineService, $userId, $message, $result, $replyToken) {
                    // 💸 (2026-07-24) ประหยัด push: รวมแผนที่ดาว + ภาพไพ่ + ข้อความปิด ใน reply/push เดียว
                    //   เดิม sendImage×2 (2 push) + text = 2 push; ตอนนี้รวม → 0 push (reply) หรือ 1 push
                    //   🗺️ (2026-06-08) แผนที่ดาวชะตา (พื้นดวง) ส่งก่อนภาพไพ่ — ตอนสรุป (user spec)
                    $endMsgs = [];
                    if (! empty($result['chart_image_url'])) {
                        $endMsgs[] = $lineService->buildImageObject($result['chart_image_url']);
                    }
                    if (! empty($result['celtic_summary_image_url'])) {
                        $endMsgs[] = $lineService->buildImageObject($result['celtic_summary_image_url']);
                    }

                    // 🐛 (2026-07-25) FIX สรุป Grand Finale "ส่งไม่หมด" — เดิมยัด text ก้อนเดียว
                    //   → buildTextObject ตัดที่ 4900 ตัวอักษร (สรุปจริงยาว 6,000-10,000)
                    //   ย่อหน้าท้าย (ผลลัพธ์/คำแนะนำ/ฤกษ์) + รายการไพ่ 10 ใบ หายเงียบ
                    //   FIX: แบ่งหลายกล่องตามย่อหน้า (แบบเดียวกับ Deep 39) — ลูกค้าได้ครบทุกตัวอักษร
                    //   💸 ยังประหยัด push: chunk ละ 5 objects, ก้อนแรกใช้ reply (ฟรี)
                    //   เคสปกติ (สรุป ≤3 กล่อง + รูป 2) = 5 objects = reply เดียวจบ (0 push)
                    $textChunks = $lineService->splitTextForFlexPublic($message, 4500);
                    // 📈 (2026-10-12) รูปกราฟชีวิต — ชุด reply ยังมีที่ = วางต่อจากภาพไพ่ก่อนข้อความ (ฟรี ปุ่ม 🎧 อยู่ที่กล่องท้ายเหมือนเดิม)
                    //   ไม่มีที่ = ส่งแยกหลังบทสรุป (ดูด้านล่าง) — ห้ามดันข้อความบทสรุปที่จ่ายเงินไปอยู่ชุด push
                    $lifeGraphUrl = $result['lifegraph_image_url'] ?? null;
                    $lifeGraphInline = $lifeGraphUrl && count($endMsgs) + 1 + count($textChunks) <= 5;
                    if ($lifeGraphInline) {
                        $endMsgs[] = $lineService->buildImageObject($lifeGraphUrl);
                    }
                    // 🎧 (2026-06-25) มีบทสรุปพร้อมอ่านเสียง → แนบปุ่ม "🎧 อ่านให้ฟัง" ที่กล่องสุดท้าย
                    //   owner 2026-06-25: ปุ่มอย่างเดียว — ไม่ auto-push เสียง (กัน push quota)
                    //   กดปุ่ม → ส่ง text "อ่านให้ฟัง" → handleCelticVoiceReadRequest (throttle 60s)
                    $lastIdx = count($textChunks) - 1;
                    foreach ($textChunks as $i => $chunk) {
                        $endMsgs[] = ($i === $lastIdx && ! empty($result['voice_on_demand_ready']))
                            ? $lineService->buildTextObject($chunk, [['label' => '🎧 อ่านให้ฟัง', 'text' => 'อ่านให้ฟัง']])
                            : $lineService->buildTextObject($chunk);
                    }

                    // ส่งทีละ batch (≤5 objects) — batch แรก reply (ฟรี) + retry เฉพาะ batch ที่พัง
                    //   (ห้าม resend ทั้งชุด — batch ที่ถึงลูกค้าแล้วจะซ้ำ)
                    $sent = true;
                    $firstChunk = true;
                    foreach (array_chunk($endMsgs, 5) as $batch) {
                        $batchOk = $lineService->sendMessagesWithReplyFallback($userId, $batch, $firstChunk ? $replyToken : null);
                        if (! $batchOk) {
                            usleep(500000); // กัน transient LINE blip
                            $batchOk = $lineService->sendMessagesWithReplyFallback($userId, $batch, null);
                        }
                        $sent = $batchOk && $sent;
                        $firstChunk = false;
                    }

                    // 📦 (2026-08-26) บันทึกว่า Grand Finale ถึงลูกค้าจริงหรือไม่
                    //   fortune:celtic-redeliver ใช้ค่านี้ตัดสินว่าจะ mark คำตอบรายข้อเป็น delivered ได้ไหม
                    //   เดิมมันเหมาว่า "reading completed = สรุปถึงแล้ว" → ตอนโควต้าหมด สรุป push ไม่ออก
                    //   แต่คำตอบทุกข้อถูก stamp delivered ทิ้ง = ของหายแบบไม่มีร่องรอย (เคสจริง reading 11594)
                    $this->markCelticSummaryDelivery($result['reading'] ?? null, $sent);

                    // 📈 (2026-10-12) รูปกราฟชีวิตที่ไม่มีที่ในชุด reply — แยกส่งหลังบทสรุป ไม่นับในสถานะส่งบทสรุป
                    //   (รูปนี้ส่งไม่ออก = บทสรุปถึงแล้ว ห้ามทำให้ส่งซ้ำ) · ย้ายปุ่ม 🎧 มาติดที่รูป ไม่งั้นปุ่มหายจากแชท
                    if ($sent && $lifeGraphUrl && ! $lifeGraphInline) {
                        try {
                            $img = $lineService->buildImageObject($lifeGraphUrl);
                            if (! empty($result['voice_on_demand_ready'])) {
                                $img['quickReply'] = $lineService->buildTextObject('-', [['label' => '🎧 อ่านให้ฟัง', 'text' => 'อ่านให้ฟัง']])['quickReply'];
                            }
                            usleep(500000);
                            $lineService->sendMessagesWithReplyFallback($userId, [$img], null);
                        } catch (\Throwable $e) {
                            Log::warning('LINE: ส่งรูปกราฟชีวิต (บทสรุป 99) ไม่สำเร็จ', ['error' => $e->getMessage()]);
                        }
                    }

                    // ⭐ (2026-06-17) ชวนรีวิวเพจ FB — push bubble ปุ่มถัดจากข้อความสรุป VIP (ถ้าเข้าเงื่อนไข)
                    $this->sendReviewInviteLine($lineService, $userId, $result);

                    // 🛒 (2026-08-23) ของเสริมดวงต่อท้ายบทสรุป
                    $this->offerProductsAfterReading('line', $userId, $result, \App\Models\FortuneProductOffer::TRIGGER_CELTIC_END);

                    return $sent;
                })(),

                // 🌙 (2026-06-17) Deep 39 หมดเวลาทำนาย — ข้อความขอบคุณ + ชวนรีวิว (ถ้าเข้าเงื่อนไข)
                //   ใช้ sendLineFallbackResponse เดิม (คงการห่อ Flex สวยเหมือนตอนตก default) แล้วต่อด้วยรีวิว
                'deep_pro_session_timeout' => (function () use ($lineService, $userId, $message, $result, $replyToken) {
                    // 💸 (2026-07-25) รวมข้อความปิด + กล่องชวนรีวิว เป็น call เดียว (เดิม 2 push แยก)
                    //   ทั้งคู่มาพร้อมกันตอนหมดเวลาอยู่แล้ว — ไม่มีเหตุผลต้องแยกกล่อง
                    $invite = $result['review_invite'] ?? null;
                    if (! empty($invite['url'])) {
                        try {
                            $objs = [$lineService->buildTextObject($message)];
                            $objs[] = $lineService->buildFlexObject(
                                $this->buildLineReviewInviteFlex($invite),
                                '⭐ ฝากรีวิวให้แม่หมอด้วยนะคะ'
                            );

                            return $lineService->sendMessagesWithReplyFallback($userId, $objs, $replyToken);
                        } catch (\Throwable $e) {
                            Log::warning('LINE deep timeout+review รวมกล่องล้มเหลว → แยกส่งแบบเดิม', [
                                'user_id' => $userId,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    $sent = $this->sendLineFallbackResponse($lineService, $userId, $message, $replyToken);
                    $this->sendReviewInviteLine($lineService, $userId, $result);

                    // 🛒 (2026-08-23) Deep 39 จบจริงตรงนี้ — ดูเหตุผลที่ arm เดียวกันฝั่ง Facebook
                    $this->offerProductsAfterReading('line', $userId, $result, \App\Models\FortuneProductOffer::TRIGGER_DEEP_END);

                    return $sent;
                })(),

                // 💬 (2026-05-14) Celtic chat-style conversation log — LINE
                //   ส่งภาพไพ่ + บทสนทนา (อาจหลายข้อความ) + quick reply
                'celtic_review_log' => (function () use ($lineService, $userId, $message, $result, $replyToken) {
                    // 💸 (2026-07-24) ประหยัด push: รวมภาพ + บทสนทนา + overflow + prompt เป็น chunk ละ 5 objects
                    //   chunk แรกใช้ reply (ฟรี) ที่เหลือ push — เคสปกติ (≤5 objects) = 0 push (เดิมยิงทีละชิ้นหลาย push)
                    $canAskMore = (bool) ($result['celtic_can_ask_more'] ?? false);
                    // 🛑 (2026-06-01, user) เอาปุ่ม "เลิกทำนายและสรุปผล" ออก — คนเผลอกดก่อนจบจริง
                    //   คุยต่อ → ไม่มีปุ่ม (พิมพ์ "เลิก" จบเอง) / จบรอบแล้ว → เหลือ "ดูดวงใหม่"
                    $replies = $canAskMore
                        ? []
                        : [['label' => '🔮 ดูดวงใหม่', 'text' => 'ดูดวง']];
                    $promptText = $canAskMore
                        ? '💬 คุยต่อได้เลย — หรือพิมพ์ *"เลิก"* เมื่อพร้อมจบและรับสรุป 🙏'
                        : '🙏 ขอบคุณที่ใช้บริการแม่หมอจันทรานะคะ ✨';

                    $objs = [];
                    // ผังดวง → ภาพไพ่ → 📈 กราฟชีวิต (2026-10-12 ลำดับเดียวกับบทสรุป) — ส่งเป็นชุดละ 5 ด้านล่าง ไม่โดนตัดทิ้ง
                    foreach (['chart_image_url', 'celtic_summary_image_url', 'lifegraph_image_url'] as $imgKey) {
                        if (! empty($result[$imgKey])) {
                            $objs[] = $lineService->buildImageObject($result[$imgKey]);
                        }
                    }
                    $objs[] = $lineService->buildTextObject($message);
                    foreach ((array) ($result['celtic_conversation_overflow'] ?? []) as $segment) {
                        $objs[] = $lineService->buildTextObject((string) $segment);
                    }
                    // prompt สุดท้าย (แนบ quick reply — LINE โชว์ quickReply ของ message ตัวสุดท้าย)
                    $objs[] = $lineService->buildTextObject($promptText, $replies);

                    $ok = true;
                    $firstChunk = true;
                    foreach (array_chunk($objs, 5) as $chunk) {
                        $ok = $lineService->sendMessagesWithReplyFallback($userId, $chunk, $firstChunk ? $replyToken : null) && $ok;
                        $firstChunk = false;
                    }

                    return $ok;
                })(),

                // Celtic actions ที่เป็น text-only
                // celtic_resume_qa → resume เข้า AWAITING_QUESTION (ลูกค้าพิมพ์คำถามเอง — ไม่ใส่ปุ่ม)
                // 💸 (2026-09-01) เดิม "force push" ทั้งกลุ่ม (closure ไม่รับ $replyToken เลย) — เผาโควตา
                //   1 push/ครั้งกับข้อความตอบกลับที่ลูกค้าเพิ่งพิมพ์มา (token สดอยู่ในมือ = reply ฟรี)
                //   ทีมวัดเองแล้ว (ดู comment ที่ celtic_question_answered): LINE Reply Message Error = 0
                //   ทั้งไฟล์ล็อก — เหตุผลเดิม "replyMessage ไม่เสถียร" ไม่จริง
                //   → reply-first + fallback push อัตโนมัติ = "ลูกค้าต้องได้ข้อความเสมอ" เหมือนเดิม
                'celtic_cancelled', 'celtic_completed', 'celtic_qa_window_expired',
                'celtic_ai_failed', 'celtic_processing', 'celtic_disabled',
                'celtic_question_too_short', 'celtic_pick_failed', 'celtic_reset_denied',
                'celtic_awaiting_payment', 'celtic_bill_creation_failed',
                // 🎧 (2026-06-20) On-demand voice ack/fail — text-only
                'celtic_voice_generating', 'celtic_voice_failed',
                'celtic_resume_qa' => (function () use ($lineService, $userId, $message, $result, $replyToken) {
                    \Log::info('LINE Celtic text-only: reply-first', [
                        'user_id' => $userId,
                        'action' => $result['action'] ?? null,
                        'msg_len' => mb_strlen($message),
                        'has_reply_token' => ! empty($replyToken),
                    ]);

                    try {
                        return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
                    } catch (\Throwable $e) {
                        \Log::error('LINE Celtic text-only send exception', [
                            'user_id' => $userId,
                            'action' => $result['action'] ?? null,
                            'error' => $e->getMessage(),
                        ]);

                        return false;
                    }
                })(),

                // 📚 (2026-05-09) ประวัติบิล — ส่งข้อความ list + Quick Reply ปุ่มเลือกบิล
                //   handleMyBills คืน quick_replies = [['title','text','payload']] (FB format)
                //   convert title → label สำหรับ LINE Quick Reply
                'my_bills_list' => (function () use ($lineService, $userId, $message, $result, $replyToken) {
                    // 🎨 (2026-07-25) รายการบิลเป็น Flex — ปุ่ม "อ่านคำทำนายบิลนี้" ใหญ่ กดง่าย (ผู้สูงอายุ)
                    //   ปุ่มส่ง text "ดูบิล FTU-..." → handleViewBill เดิม (ownership check ในตัว)
                    //   Flex ล้มเหลว → fallback text + quick reply แบบเดิม
                    $billsData = $result['bills_data'] ?? [];
                    if (! empty($billsData)) {
                        try {
                            $billsFlex = $lineService->buildFlexObject(
                                // 📚 (2026-11-15) + ปุ่มท้ายกล่องไปดูประวัติบนเว็บจันทรา (บิลฝั่งเว็บไม่อยู่ในรายการนี้)
                                $lineService->buildMyBillsFlexMessage($billsData, $result['web_bills_url'] ?? null),
                                '📚 คำทำนายย้อนหลังของคุณ',
                                [['label' => '🔮 ดูดวงใหม่', 'text' => 'ดูดวง']]
                            );
                            if ($lineService->sendMessagesWithReplyFallback($userId, [$billsFlex], $replyToken)) {
                                return true;
                            }
                            \Log::warning('LINE my_bills_list: Flex ล้มเหลว — fallback text', ['user_id' => $userId]);
                        } catch (\Throwable $e) {
                            \Log::warning('LINE my_bills_list: Flex exception — fallback text', [
                                'user_id' => $userId,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    $rawReplies = $result['quick_replies'] ?? [];
                    if (empty($rawReplies)) {
                        return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
                    }

                    $lineReplies = array_map(fn ($r) => [
                        'label' => mb_substr($r['title'] ?? $r['label'] ?? '', 0, 20),
                        'text' => $r['text'] ?? $r['payload'] ?? '',
                    ], array_slice($rawReplies, 0, 13));

                    return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $lineReplies);
                })(),

                // ประวัติบิลว่าง — ส่งข้อความ + Quick Reply "ดูดวง"
                // 📚 (2026-11-15) มีลิงก์เว็บ → Flex ข้อความเดิม + ปุ่มไปดูประวัติบนเว็บจันทรา · ส่งไม่ได้ค่อยตกแบบเดิม
                'my_bills_empty' => $this->sendLineMyBillsEmptyWithWebButton($lineService, $userId, $message, $replyToken, $result['web_bills_url'] ?? null)
                    || $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                        ['label' => '🔮 ดูดวงเลย', 'text' => 'ดูดวง'],
                    ]),

                // อื่นๆ → Flex ข้อผิดพลาด (fallback สวยกว่า text ธรรมดา)
                // 🌍 (2026-06-03) ลูกค้าต่างชาติ — ถามยืนยัน + ปุ่ม "แน่ใจ จ่ายเงินไทยได้"
                'foreign_service_confirm' => $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                    ['label' => '✅ แน่ใจ จ่ายเงินไทยได้', 'text' => 'ยืนยันจ่ายเงินไทยได้'],
                    ['label' => '🙏 ไว้คราวหน้า', 'text' => 'ยกเลิก'],
                ]),

                // 💎 (2026-06-23) โอนก่อนบิล + ยอดกำกวม — ถามแพคเกจ 39/99 (text=39/99 ให้ gate จับ)
                'prepay_package_choice' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $lineReplies = array_map(function ($r) {
                        $isCeltic = ($r['payload'] ?? '') === 'PREPAY_CELTIC';

                        return ['label' => mb_substr($r['title'] ?? '', 0, 20), 'text' => $isCeltic ? '99' : '39'];
                    }, $result['quick_replies'] ?? []);
                    if (empty($lineReplies)) {
                        $lineReplies = [
                            ['label' => '🔹 ดูเชิงลึก 39฿', 'text' => '39'],
                            ['label' => 'ดู vip ส่วนตัว 99บาท', 'text' => '99'],
                        ];
                    }

                    return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $lineReplies);
                })(),

                // 🔮 (2026-07-24) Pro Session (Deep 39 / Celtic 99) — คำทำนาย/ไดอะล็อกระหว่างเซสชันที่จ่ายแล้ว
                //   ⚠️ ต้องส่งเป็น "text เปล่า ไม่มีปุ่ม" — ห้ามตกไป default (sendLineFallbackResponse)
                //   เพราะ default จะแปะปุ่ม "🔮 ดูดวง" ที่ footer ทุกกล่องคำทำนาย → ลูกค้ากดกลางการทำนาย
                //   = สับสน/รบกวนโฟลว์/เสี่ยงเริ่ม reading+บิลใหม่ (ตรงกับที่เจ้าของสั่ง "เอาปุ่มที่ไม่เกี่ยวกับการทำนายออก")
                //   ข้อความพวกนี้บอกวิธีตอบในตัวอยู่แล้ว (พิมพ์คำถามต่อ / พิมพ์ "ใช่" เพื่อยุติ) ไม่ต้องมีปุ่ม
                //
                // 💬 (2026-08-28) เฉพาะ pro_session_answer ที่ผ่าเป็นบับเบิ้ลได้ (ถ้าสวิตช์ LINE เปิด)
                //   พี่น้องของมันเป็นข้อความสถานะสั้น ๆ ผ่าแล้วประโยคเดียวถูกหั่นสองกล่อง = ดูเหมือนบอทค้าง
                //   sendLineBubbles คืนเส้นเดิม (sendMessageWithReplyFallback) เมื่อปิดอยู่/ผ่าไม่ได้
                'pro_session_answer' => $this->sendLineBubbles(
                    $lineService,
                    $userId,
                    $message,
                    $replyToken,
                    ($result['reading'] ?? null)?->id,
                ),

                'pro_session_closed',
                'pro_session_exit_confirm',
                'pro_session_celtic_generating',
                'pro_session_ai_fail',
                'pro_session_nudge' => $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken),

                // 🌙 (2026-07-31) เลนดวงฟรีรายวัน — กล่องคำทำนาย / กล่องชวนบอกวันเกิด
                //
                // 🐛 (2026-08-21) เดิม arm นี้ส่งแต่ข้อความเปล่า **ทิ้ง quick_replies ทั้งชุด**
                //   เพราะตอนเขียนเลนนี้เปิดเฉพาะ FB ("เผื่อมีใครส่ง action นี้มาทาง LINE")
                //   พอเปิด LINE จริง (FortuneBotMode::DAILY_PLATFORMS) ลูกค้าจะได้คำทำนาย
                //   แต่ไม่มีปุ่มอะไรเลย — ทั้งปุ่มวันเกิด 7 ใบ, ปุ่ม 🎁 รับดวงฟรี, ปุ่ม VIP
                //   ⇒ กล่องชวนที่บอกว่า "กดปุ่มด้านล่างได้เลย" กลายเป็นทางตันทันที
                //
                // 🔁 แปลงรูปแบบ FB (content_type/title/payload) → LINE (label/text) ด้วย
                //   ตัวแปลงกลาง FortuneConversationService::dailyQuickRepliesForLine()
                //   **ห้ามเขียน array_map เองที่นี่** — มันจัดการกับดัก VS16 ของปุ่มวันอาทิตย์
                //   และพก payload ติดไปให้ stripFortuneStartQuickReplies() ใช้เป็น whitelist
                //   (ไม่งั้นปุ่ม "🔮 ดูดวงวันนี้เลย" ถูกลบทิ้งเงียบ ๆ เพราะป้ายมีคำว่า "ดูดวง")
                //
                //   ป้ายที่ลูกค้ากดจะไหลกลับมาเป็น "ข้อความ" (type=message) แล้วถูกแปลงกลับ
                //   เป็น payload ที่ LineFortuneWebhookController::resolveDailyButtonPayloadFromLabel()
                'daily_horoscope_sent' => (function () use ($lineService, $userId, $message, $replyToken, $result) {
                    $lineQr = FortuneConversationService::dailyQuickRepliesForLine($result['quick_replies'] ?? []);

                    // LINE API ห้าม quickReply.items ว่าง
                    $sent = empty($lineQr)
                        ? $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken)
                        : $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, $lineQr);

                    // 🛒 (2026-08-23) ของเสริมดวงหลังดวงฟรีรายวัน (กล่องใหม่ ไม่แตะกล่องเดิม · หน่วง 1 ชม.)
                    if ($sent) {
                        $this->offerProductsLater('line', $userId, $result);
                    }

                    return $sent;
                })(),

                default => $this->sendLineFallbackResponse($lineService, $userId, $message, $replyToken),
            };

            // ⚡ Log ถ้าส่งไม่สำเร็จ (return false) — ช่วยวิเคราะห์ปัญหา
            if (! $sent) {
                Log::warning('LINE sendLineResponse: ส่งไม่สำเร็จ', [
                    'action' => $action,
                    'user_id' => $userId,
                    'message_length' => mb_strlen($message),
                ]);
                // fallback ส่ง text ธรรมดาถ้า Flex ส่งไม่ได้ (ลอง reply ก่อน push)
                if ($message) {
                    $lineService->sendMessageWithReplyFallback($userId, mb_substr($message, 0, 2000), $replyToken);
                }
            }

            return $sent;
        } catch (\Exception $e) {
            // ⚡ Flex Message ล้มเหลว → fallback ส่ง text ธรรมดา (ดีกว่าไม่ส่งอะไรเลย!)
            Log::error('LINE Flex Message ล้มเหลว — fallback เป็น text', [
                'action' => $action,
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'error_file' => $e->getFile().':'.$e->getLine(),
            ]);

            // ส่ง text ธรรมดาเป็น fallback เสมอ
            $fallbackText = $message ?: 'ระบบกำลังดำเนินการ กรุณารอสักครู่ 🙏';

            return $lineService->sendMessageWithReplyFallback($userId, mb_substr($fallbackText, 0, 2000), $replyToken);
        }
    }

    /**
     * 🌙 (2026-10-30) ส่งกล่องแจ้ง "AI ตอบไม่ทัน" ด้วย replyToken อย่างเดียว
     *
     * ⚠️ ห้ามเปลี่ยนไปใช้ sendMessageWithReplyFallback / sendLineMessageWithQuickReply — สองตัวนั้นตกไป push
     *
     * @param  array<int,array{label:string,text:string}>  $quickReplies
     * @return bool false = ไม่มี token หรือ token ใช้ไม่ได้ (ไม่มีอะไรถูกส่ง)
     */
    protected function sendLineHoldReply(LineFortuneService $lineService, string $message, ?string $replyToken, array $quickReplies): bool
    {
        if (empty($replyToken)) {
            return false;
        }

        $textMessage = ['type' => 'text', 'text' => $message];

        if ($quickReplies !== []) {
            $textMessage['quickReply'] = ['items' => array_map(fn (array $reply) => [
                'type' => 'action',
                'action' => ['type' => 'message', 'label' => $reply['label'], 'text' => $reply['text']],
            ], $quickReplies)];
        }

        return $lineService->replyMessage($replyToken, [$textMessage]);
    }

    /**
     * ส่ง Response เมื่อทำนายพื้นฐานเสร็จ (LINE)
     *
     * ⚡ ปรับปรุง: ใช้ replyToken สำหรับ chart+คำทำนาย (เร็วขึ้น)
     */
    protected function sendLineBasicDoneResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';
        $billRef = $reading?->bill_reference;

        // ส่ง Birth Chart / Quick Chart ก่อนคำทำนาย (ถ้ามี)
        $chartUrl = $result['chart_image_url'] ?? null;
        if ($chartUrl) {
            try {
                // ⚡ ใช้ replyToken ส่ง chart + คำทำนาย รวมกัน (เร็วมาก!)
                // LINE อนุญาต max 5 messages ต่อ replyMessage
                if ($replyToken) {
                    $message = $result['message'] ?? '';
                    $parts = explode('═══════════════════════', $message);
                    $prediction = trim($parts[0] ?? $message);

                    // แบ่งคำทำนายเป็นส่วนๆ
                    $fortuneBubbles = $lineService->buildSplitFortuneMessages($prediction, $userName, $billRef);

                    $replyMessages = [
                        [
                            'type' => 'image',
                            'originalContentUrl' => $chartUrl,
                            'previewImageUrl' => $chartUrl,
                        ],
                    ];

                    // ใส่ fortune bubbles (จำกัดให้ reply รวมไม่เกิน 5)
                    $maxFortuneInReply = $this->settings->isDeepReadingEnabled() ? 3 : 4; // เผื่อที่ให้ upsell
                    $inReplyBubbles = array_slice($fortuneBubbles, 0, $maxFortuneInReply);
                    $overflowBubbles = array_slice($fortuneBubbles, $maxFortuneInReply);

                    foreach ($inReplyBubbles as $bubble) {
                        $replyMessages[] = [
                            'type' => 'flex',
                            'altText' => "คำทำนายจาก{$this->settings->getFortuneBrandName()}",
                            'contents' => $bubble,
                        ];
                    }

                    // เพิ่ม Upsell ถ้าเปิดดูดวงละเอียด
                    if ($this->settings->isDeepReadingEnabled() && count($replyMessages) < 5) {
                        $upsellFlex = $lineService->buildUpsellFlexMessage($userName, $this->getReadingPrice());
                        $replyMessages[] = [
                            'type' => 'flex',
                            'altText' => 'ดูดวง',
                            'contents' => $upsellFlex,
                        ];
                    }

                    $sent = $lineService->replyMessage($replyToken, $replyMessages);
                    if ($sent) {
                        // ส่วนที่เกิน replyMessage → รวมเป็น carousel แล้ว push ครั้งเดียว
                        if (! empty($overflowBubbles)) {
                            usleep(500_000); // 0.5s — ลดจาก 1.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
                            if (count($overflowBubbles) > 1) {
                                $carousel = ['type' => 'carousel', 'contents' => $overflowBubbles];
                                $lineService->sendRichMessage($userId, ['alt_text' => 'คำทำนาย (ต่อ)', 'contents' => $carousel]);
                            } else {
                                $lineService->sendRichMessage($userId, ['alt_text' => 'คำทำนาย (ต่อ)', 'contents' => $overflowBubbles[0]]);
                            }
                        }

                        return true;
                    }
                    Log::warning('FortuneChannelManager: replyMessage ล้มเหลว (basic_done) fallback เป็น push');
                }

                $lineService->sendImage($userId, $chartUrl);
                usleep(500_000); // 0.5s — ลดจาก 1.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $imgErr) {
                Log::warning('FortuneChannelManager: Failed to send LINE chart image (basic_done)', [
                    'error' => $imgErr->getMessage(),
                ]);
            }
        }

        // แยกคำทำนายออกจากข้อความ upsell
        $message = $result['message'] ?? '';
        $parts = explode('═══════════════════════', $message);
        $prediction = trim($parts[0] ?? $message);

        // ⚡ แบ่งคำทำนายเป็นส่วนๆ (ลดปัญหา Flex ยาวเกินไม่ส่ง)
        $fortuneBubbles = $lineService->buildSplitFortuneMessages($prediction, $userName, $billRef);

        // ✅ รวมทุก bubble เป็น carousel เดียว — ป้องกัน LINE rate limit
        if (count($fortuneBubbles) > 1) {
            $carousel = ['type' => 'carousel', 'contents' => $fortuneBubbles];
            $lineService->sendRichMessage($userId, [
                'alt_text' => "คำทำนายจาก{$this->settings->getFortuneBrandName()}",
                'contents' => $carousel,
            ]);
        } elseif (count($fortuneBubbles) === 1) {
            $lineService->sendRichMessage($userId, [
                'alt_text' => "คำทำนายจาก{$this->settings->getFortuneBrandName()}",
                'contents' => $fortuneBubbles[0],
            ]);
        }

        // ส่ง Flex Message Upsell (เฉพาะเมื่อเปิดดูดวงละเอียด)
        if ($this->settings->isDeepReadingEnabled()) {
            $upsellFlex = $lineService->buildUpsellFlexMessage($userName, $this->getReadingPrice());

            return $lineService->sendRichMessage($userId, [
                'alt_text' => 'ดูดวง',
                'contents' => $upsellFlex,
            ]);
        }

        return true;
    }

    /**
     * ส่ง Response เมื่อรอชำระเงิน (LINE)
     *
     * ⚡ ปรับปรุง: ใช้ replyToken
     */
    protected function sendLinePaymentResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;

        if (! $reading) {
            return $lineService->sendMessage($userId, $result['message'] ?? 'เกิดข้อผิดพลาด');
        }

        // ✅ ไม่ส่งรูปไพ่ตรงนี้ — ส่งรวมตอนคำทำนายทีเดียว (ประหยัด push + ลดโอกาสค้าง)

        // ✅ ดึงโหมดแสดงช่องทางชำระเงิน (both, bank_only, promptpay_only)
        $displayMode = $this->settings->getPaymentDisplayMode();
        $showBank = $this->settings->shouldShowBankAccount();
        $showPromptpay = $this->settings->shouldShowPromptpay();

        // ดึงบัญชีธนาคารตามโหมด
        // 🏦 (2026-07-24 FIX) เดิมดึง PaymentBankAccount::active()->smsCheckerEnabled() ทั้งระบบ
        //   → ไม่สน fortune_bank_account_ids ที่แอดมินเลือกไว้ → LINE โชว์บัญชี default ของระบบ
        //   (บุญณราช/SCB) แทนบัญชีดูดวง (จันทราพยากรณ์/กสิกร) ทั้งที่ QR ในภาพเป็นบัญชีดูดวง
        //   → ใช้ getFortuneBankAccounts() ตัวเดียวกับฝั่ง FB (มี fallback SMS-checker ในตัวแล้ว)
        $accounts = $this->settings->getFortuneBankAccounts();

        // 🆕 (2026-05-31) โชว์บัญชีหลักบัญชีเดียว (is_default ก่อน → ไม่มีก็ตัวแรก) — เป็นมิตรกับผู้สูงอายุ
        // (2026-07-26) ใช้ helper กลาง — กฎเดียวกับ FB และ API ของเว็บ จันทรา.online
        $primaryAccount = $this->settings->getFortunePrimaryBankAccount();
        if ($primaryAccount) {
            $accounts = collect([$primaryAccount]);
        }

        // จัดรูปแบบตาม payment_display_mode
        $bankAccounts = $accounts->map(function ($a) use ($displayMode) {
            $info = ['account_name' => $a->account_name];

            if ($displayMode === 'promptpay_only') {
                // โหมดพร้อมเพย์อย่างเดียว — แสดง PromptPay เท่านั้น
                if ($a->hasPromptpay()) {
                    $info['bank_name'] = '📱 พร้อมเพย์';
                    $info['account_number'] = $a->promptpay_id;
                    $info['is_promptpay'] = true;
                } else {
                    return null; // ข้ามบัญชีที่ไม่มี promptpay
                }
            } elseif ($displayMode === 'bank_only') {
                // โหมดบัญชีธนาคารอย่างเดียว
                $info['bank_name'] = $a->bank_name;
                $info['account_number'] = $a->account_number;
            } else {
                // โหมด both — แสดงทั้งสอง
                $info['bank_name'] = $a->bank_name;
                $info['account_number'] = $a->account_number;
                if ($a->hasPromptpay()) {
                    $info['promptpay_id'] = $a->promptpay_id;
                }
            }

            return $info;
        })->filter()->values()->toArray();

        // ⚡ Safety: ถ้าไม่มีบัญชีเลย → ส่ง text แทน
        if (empty($bankAccounts)) {
            Log::error('FortuneChannelManager: ไม่มีบัญชีธนาคาร/พร้อมเพย์', ['display_mode' => $displayMode]);

            return $lineService->sendMessageWithReplyFallback(
                $userId,
                $result['message'] ?? 'กรุณาติดต่อแอดมินเพื่อชำระเงิน 🙏',
                $replyToken
            );
        }

        // ดึงยอดจาก uniquePaymentAmount (unique amount สำหรับเช็คผ่าน SMS payment checker)
        // ใช้ unique_amount เป็นหลัก เพราะมีทศนิยมเฉพาะสำหรับจับคู่ SMS
        $uniquePayment = $reading->uniquePaymentAmount;
        $amount = $uniquePayment
            ? (float) $uniquePayment->unique_amount
            : ((float) $reading->amount_paid ?: $this->getReadingPrice());
        $expiresAt = $uniquePayment?->expires_at?->format('H:i') ?? '--:--';
        $billRef = $reading->bill_reference;

        // 🃏 รูปไพ่ยิปซี (เมื่อ REQUIRED_QUESTIONS=1 flow ข้าม draw_tarot_card → มาที่ pending_payment ตรง)
        $tarotImageUrl = $result['tarot_image_url'] ?? null;

        // ส่ง Birth Chart ก่อนบิล (ถ้ามี) เพื่อให้ผู้ใช้เห็นภาพดวงดาวก่อนชำระเงิน
        $chartUrl = $result['chart_image_url'] ?? null;
        $qrImageUrl = $result['payment_qr_url'] ?? null;
        $paymentFlex = $lineService->buildPaymentFlexMessage($bankAccounts, $amount, $expiresAt, $billRef);

        // ⚡ ใช้ replyToken ส่ง tarot + chart + QR + payment รวมกัน (LINE จำกัด 5 messages)
        if ($replyToken) {
            $replyMessages = [];
            // 🃏 ไพ่ยิปซีมาก่อนเสมอ (เป็นเรื่องที่ผู้ใช้คาดหวังจากการ "ตั้งจิตเลือก")
            if ($tarotImageUrl) {
                $replyMessages[] = [
                    'type' => 'image',
                    'originalContentUrl' => $tarotImageUrl,
                    'previewImageUrl' => $tarotImageUrl,
                ];
            }
            if ($chartUrl) {
                $replyMessages[] = [
                    'type' => 'image',
                    'originalContentUrl' => $chartUrl,
                    'previewImageUrl' => $chartUrl,
                ];
            }
            // ส่ง PromptPay QR Code (Dynamic — มียอดเงินฝังอยู่ สแกนจ่ายได้เลย)
            if ($qrImageUrl) {
                $replyMessages[] = [
                    'type' => 'image',
                    'originalContentUrl' => $qrImageUrl,
                    'previewImageUrl' => $qrImageUrl,
                ];
            }
            $replyMessages[] = [
                'type' => 'flex',
                'altText' => 'ยอดโอน ฿'.number_format($amount, 2),
                'contents' => $paymentFlex,
            ];

            // 🆕 (2026-05-31) เลขบัญชีเป็นข้อความเดี่ยวๆ ต่อท้าย — กดค้างคัดลอกง่าย (เป็นมิตรกับผู้สูงอายุ)
            $copyableAccount = $result['copyable_account'] ?? null;
            if (! empty($copyableAccount)) {
                $replyMessages[] = [
                    'type' => 'text',
                    'text' => $copyableAccount,
                ];
            }

            $sent = $lineService->replyMessage($replyToken, $replyMessages);
            if ($sent) {
                return true;
            }
            Log::warning('FortuneChannelManager: replyMessage ล้มเหลว (payment) fallback เป็น push');
        }

        // Fallback: pushMessage
        if ($tarotImageUrl) {
            try {
                $lineService->sendImage($userId, $tarotImageUrl);
                usleep(500_000);
            } catch (\Exception $tarotErr) {
                Log::warning('FortuneChannelManager LINE: ส่งรูปไพ่ยิปซีก่อนบิลไม่สำเร็จ', [
                    'error' => $tarotErr->getMessage(),
                ]);
            }
        }

        if ($chartUrl) {
            try {
                $lineService->sendImage($userId, $chartUrl);
                usleep(500_000); // 0.5s — ลดจาก 1.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $imgErr) {
                Log::warning('FortuneChannelManager LINE: ส่ง chart image ก่อนบิลไม่สำเร็จ', [
                    'error' => $imgErr->getMessage(),
                ]);
            }
        }

        // ส่ง PromptPay QR Code ผ่าน pushMessage (fallback)
        if ($qrImageUrl) {
            try {
                $lineService->sendImage($userId, $qrImageUrl);
                usleep(500_000); // 0.5s — ลดจาก 1s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $qrErr) {
                Log::warning('FortuneChannelManager LINE: ส่ง PromptPay QR ไม่สำเร็จ', [
                    'error' => $qrErr->getMessage(),
                ]);
            }
        }

        // 🐛 (2026-09-01) เดิมทิ้งผลลัพธ์แล้ว return true เสมอ — กล่องบิล (flex) push ล้มเหลว
        //   caller ก็ยังเข้าใจว่าลูกค้าได้บิลแล้ว (ของหายเงียบ) → คืนผลส่งกล่องบิลจริง
        $flexOk = (bool) $lineService->sendRichMessage($userId, [
            'alt_text' => 'ยอดโอน ฿'.number_format($amount, 2),
            'contents' => $paymentFlex,
        ]);

        if (! $flexOk) {
            Log::warning('FortuneChannelManager LINE: push กล่องบิล (flex) ล้มเหลว — แจ้ง caller ตามจริง', [
                'user_id' => $userId,
            ]);
        }

        // 🆕 (2026-05-31) เลขบัญชีเป็นข้อความเดี่ยวๆ — กดค้างคัดลอกง่าย (เป็นมิตรกับผู้สูงอายุ)
        $copyableAccount = $result['copyable_account'] ?? null;
        if (! empty($copyableAccount)) {
            try {
                $lineService->sendMessage($userId, $copyableAccount);
            } catch (\Throwable $e) {
                Log::warning('LINE: ส่งเลขบัญชี (copyable) ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }

        return $flexOk;
    }

    /**
     * ส่ง Response คำทำนายละเอียดทีละคำถาม (LINE)
     *
     * ใช้ Flex Message การ์ดสวยๆ แทน text ธรรมดา
     * แต่ละคำถามเป็นการ์ดแยก มีสีตามหมวด
     * ปิดท้ายด้วยการ์ดขอบคุณ + ปุ่มแชร์ + ปุ่ม engagement
     *
     * ⚡ ปรับปรุง: ลด usleep, ใช้ replyToken ถ้ามี
     */
    protected function sendLineDeepReadingResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $deepReadings = $result['deep_readings'] ?? [];
        $thankYou = $result['thank_you'] ?? '';
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';

        // ถ้าไม่มี deep_readings (format เก่า หรือ streaming thank you) → ส่ง Thank You Flex
        if (empty($deepReadings)) {
            $message = $result['message'] ?? '';

            // 🌙 (2026-05-08 v3) ถ้าเปิด Pro Session — skip Thank You Flex
            //    Pro Session opening msg ส่งผ่าน streaming แล้ว ไม่ต้อง Flex แทรก
            $suppressTemplate = ! empty($result['suppress_complete_template'] ?? false);

            // ตรวจว่าเป็นข้อความขอบคุณ
            if (! $suppressTemplate
                && (mb_strpos($message, 'ขอบคุณ') !== false || mb_strpos($message, 'ขอให้โชคดี') !== false)) {
                $thankYouFlex = $lineService->buildThankYouFlexMessage($userName);

                return $lineService->sendFlexWithReplyFallback(
                    $userId, $thankYouFlex, '🙏 ขอบคุณที่ไว้วางใจค่ะ', $replyToken
                );
            }

            return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
        }

        // ส่ง Birth Chart ก่อนคำทำนาย (ถ้ามี)
        $chartUrl = $result['chart_image_url'] ?? null;
        $totalQuestions = count($deepReadings);

        // ✅ รวม messages ทั้งหมดที่ต้องส่ง → ใช้ replyToken batch 5 ข้อความแรก (ฟรี)
        // ส่วนเกิน → push (เสียโควต้า แต่ลูกค้าจ่ายเงินแล้วสมควร)
        $allMessages = [];

        // 1. Birth Chart (ถ้ามี)
        if ($chartUrl) {
            $allMessages[] = [
                'type' => 'image',
                'originalContentUrl' => $chartUrl,
                'previewImageUrl' => $chartUrl,
            ];
        }

        // 2. สร้าง Flex bubbles สำหรับแต่ละข้อ
        foreach ($deepReadings as $dr) {
            $questionNum = $dr['question_number'];
            $question = $dr['question'];
            $answer = $dr['answer'];

            // ไพ่ยิปซี (ถ้ามี) — ส่งรูป + ชื่อไพ่เป็น push ทีหลัง (เกิน 5 messages)
            $tarotCard = $dr['tarot_card'] ?? null;
            $tarotImageUrl = $tarotCard['image_url'] ?? null;
            if ($tarotImageUrl) {
                $cardName = $tarotCard['name_th'] ?? $tarotCard['card_name_th'] ?? 'ไพ่ยิปซี';
                $isReversed = $tarotCard['is_reversed'] ?? false;
                $position = $isReversed ? '(กลับหัว)' : '(หงาย)';

                $allMessages[] = [
                    'type' => 'image',
                    'originalContentUrl' => $tarotImageUrl,
                    'previewImageUrl' => $tarotImageUrl,
                    '_meta' => ['tarot' => true, 'label' => "🃏 ไพ่ข้อที่ {$questionNum}: {$cardName} {$position}"],
                ];
            }

            $flex = $lineService->buildDeepReadingFlexMessage(
                $questionNum,
                $question,
                $answer,
                $totalQuestions
            );

            $allMessages[] = [
                'type' => 'flex',
                'altText' => "🔮 คำทำนายข้อ {$questionNum}/{$totalQuestions}: {$question}",
                'contents' => $flex,
                '_meta' => ['question_num' => $questionNum, 'question' => $question, 'answer' => $answer],
            ];
        }

        // 3. Thank You Flex ปิดท้าย
        // 🌙 (2026-05-08 v3) ถ้าเปิด Pro Session — skip Thank You Flex
        //    เพราะ Pro Session opening msg ส่งแล้ว Thank You Flex จะรบกวน UX
        if (empty($result['suppress_complete_template'] ?? false)) {
            $thankYouFlex = $lineService->buildThankYouFlexMessage($userName);
            $allMessages[] = [
                'type' => 'flex',
                'altText' => '🙏 ขอบคุณที่ไว้วางใจค่ะ',
                'contents' => $thankYouFlex,
            ];
        }

        // ✅ ใช้ replyToken ส่ง batch 5 ข้อความแรก (ฟรี!)
        $replyBatch = array_slice($allMessages, 0, 5);
        $pushBatch = array_slice($allMessages, 5);

        // ลบ _meta ก่อนส่ง LINE API (LINE ไม่รู้จัก field นี้)
        $cleanMessages = function (array $messages): array {
            return array_map(function ($msg) {
                unset($msg['_meta']);

                return $msg;
            }, $messages);
        };

        $sentCount = 0;
        $replyUsed = false;

        if ($replyToken && ! empty($replyBatch)) {
            $sent = $lineService->replyMessage($replyToken, $cleanMessages($replyBatch));
            if ($sent) {
                $replyUsed = true;
                $sentCount += count($replyBatch);
                Log::info('LINE DeepReading: ส่ง reply batch สำเร็จ (ฟรี!)', [
                    'count' => count($replyBatch),
                    'remaining_push' => count($pushBatch),
                ]);
            }
        }

        // ถ้า reply ล้มเหลว → push ทั้งหมด
        if (! $replyUsed) {
            $pushBatch = $allMessages;
        }

        // ส่วนเกิน (หรือทั้งหมดถ้า reply ล้มเหลว) → push ทีละข้อความ
        foreach ($pushBatch as $msg) {
            $meta = $msg['_meta'] ?? [];
            unset($msg['_meta']);

            try {
                if ($msg['type'] === 'image') {
                    $lineService->sendImage($userId, $msg['originalContentUrl']);
                    // ส่ง label ไพ่ (ถ้ามี)
                    if (! empty($meta['label'])) {
                        usleep(500_000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
                        $lineService->sendMessage($userId, $meta['label']);
                    }
                } elseif ($msg['type'] === 'flex') {
                    $sent = $lineService->sendRichMessage($userId, [
                        'alt_text' => $msg['altText'],
                        'contents' => $msg['contents'],
                    ]);
                    if (! $sent && ! empty($meta['answer'])) {
                        // Fallback: ส่งเป็น text — 🧹 (2026-09-23) คำตอบดิบจาก AI ล้าง markdown ก่อน (Flex ล้างเองแล้ว)
                        $qNum = $meta['question_num'] ?? '?';
                        $textMsg = "🔮 คำทำนายข้อที่ {$qNum}/{$totalQuestions}\n❓ {$meta['question']}\n\n".$lineService->cleanForChat((string) $meta['answer']);
                        $lineService->sendMessage($userId, mb_substr($textMsg, 0, 5000));
                    }
                }
                $sentCount++;
                usleep(500_000); // 0.5s ระหว่าง push messages (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $sendErr) {
                Log::warning('LINE DeepReading: ส่งข้อความล้มเหลว', [
                    'type' => $msg['type'],
                    'error' => $sendErr->getMessage(),
                ]);
            }
        }

        return $sentCount > 0;
    }

    /**
     * ส่ง Response Help/Welcome (LINE)
     *
     * ⚡ ปรับปรุง: ใช้ replyToken
     */
    protected function sendLineHelpResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        // 🤐 (2026-09-08) ถูกด่านสแปมปิดปาก → ตอบได้ครั้งเดียวต่อคูลดาวน์ แล้วเงียบ
        if ($this->shouldMuteFilteredReply(self::PLATFORM_LINE, $userId, $result)) {
            return true;
        }

        // 🔒 Guard: ถ้าลูกค้ามีบิลค้าง / กำลังประมวลผล / มีคำทำนายเสร็จแล้ว
        //   → ห้ามแสดง welcome bubble "ยินดีต้อนรับ" (สับสนลูกค้าที่จ่ายเงินแล้ว)
        //   → ตอบ contextual message แทน เช่น "แม่หมอกำลังพยากรณ์" / "พิมพ์ อ่านคำทำนาย"
        $contextual = $this->buildActiveBillContextMessage(self::PLATFORM_LINE, $userId);
        if ($contextual !== null) {
            return $lineService->sendMessageWithReplyFallback($userId, $contextual['message'], $replyToken);
        }

        // 🩹 (2026-05-04) pass userId เพื่อตรวจ hasUsedFreeCard → ซ่อนการ์ดฟรีถ้าใช้แล้ว
        $welcomeFlex = $lineService->buildWelcomeFlexMessage('', $userId);

        return $lineService->sendFlexWithReplyFallback(
            $userId, $welcomeFlex, "{$this->settings->getFortuneBrandName()}ยินดีต้อนรับค่ะ", $replyToken
        );
    }

    /**
     * 🤐 (2026-09-08) ข้อความนี้ถูก "ด่านสแปมปิดปาก" แล้วยังจะตอบซ้ำอีกไหม
     *
     * 🚨 บั๊กที่เมธอดนี้แก้: `action='filtered'` แปลว่า pre-filter **บล็อกไม่ให้เข้า AI**
     *    แต่มันยังวิ่งมาที่ help response ซึ่ง **ส่งข้อความกลับทุกครั้ง**
     *    ⇒ "บล็อก" ไม่เคยแปลว่า "เงียบ" — ยิ่งโดนบล็อก ยิ่งได้กล่องตอบ
     *
     *    เคสจริง FTU-260908-Y1018 (แสนที เล็ก) 2026-09-08 21:40-21:56:
     *    โดนบล็อก 27 ครั้งใน 15 นาที = ได้ข้อความกลับ 27 ใบ ทั้งที่ระบบตัดสินว่าเป็นสแปม
     *
     * กติกา: ตอบ "อธิบาย" ครั้งแรกของคูลดาวน์ (ลูกค้าจริงที่พลาดต้องรู้ว่าเกิดอะไร)
     *        ที่เหลือเงียบสนิท
     *
     * ⚠️ ผูกกับ `filter_reason` เท่านั้น — คนที่ขอความช่วยเหลือจริง (action='help' ปกติ)
     *    ไม่มีคีย์นี้ จึงไม่โดนปิดปากแม้แต่ครั้งเดียว
     *    ([[rule_gate_must_not_swallow_customer_text]] — ด่านห้ามกลืนคนที่ตั้งใจคุยจริง)
     */
    protected function shouldMuteFilteredReply(string $platform, string $userId, array $result): bool
    {
        if (empty($result['filter_reason']) || $userId === '') {
            return false;
        }

        try {
            $key = 'fortune:filtered_reply:'.$platform.':'.$userId;

            // Cache::add คืน true เฉพาะครั้งแรก — ครั้งถัดไปในคูลดาวน์คืน false ⇒ ปิดปาก
            $firstInWindow = \Illuminate\Support\Facades\Cache::add($key, 1, now()->addMinutes(10));

            if ($firstInWindow) {
                return false;
            }

            Log::info('🤐 ChannelManager: ปิดปากกล่องตอบของด่านสแปม (ตอบไปแล้วในคูลดาวน์)', [
                'platform' => $platform,
                'user_id' => $userId,
                'filter_reason' => $result['filter_reason'],
            ]);

            return true;
        } catch (\Throwable $e) {
            // แคชล่ม → ตอบตามเดิม ดีกว่าเงียบใส่ลูกค้าจริง
            return false;
        }
    }

    /**
     * 🔒 ตรวจ active bill / processing / unread reading — ส่ง contextual message แทน welcome
     *
     * Returns:
     *   ['message' => string, 'quick_replies' => array<['content_type','title','payload']>]
     *   หรือ null ถ้าไม่มี context พิเศษ (caller จะ fallback ไป welcome bubble)
     *
     * Rules (ลำดับสำคัญ):
     *   1. PENDING_PAYMENT + UPA active        → "ยังไม่ได้ชำระ" + เช็คสถานะ/ยกเลิก
     *   2. PAID หรือ COMPLETED+!deep (in 30m)  → "แม่หมอกำลังพยากรณ์"
     *   3. COMPLETED+is_paid+deep (in 24h)     → "ขอบคุณ + พิมพ์ 'อ่านคำทำนาย'"
     *   4. ไม่เข้าเงื่อนไข                       → null (fallback welcome)
     */
    protected function buildActiveBillContextMessage(string $platform, string $userId): ?array
    {
        try {
            $reading = FortuneReading::where(function ($q) use ($userId) {
                $q->where('facebook_user_id', $userId)
                    ->orWhere('platform_user_id', $userId);
            })
                ->where(function ($q) {
                    // มี bill_reference + ไม่เก่าเกินไป (24 ชม.)
                    $q->whereNotNull('bill_reference');
                })
                ->where('updated_at', '>=', now()->subHours(24))
                ->latest('updated_at')
                ->first();

            if (! $reading) {
                return null;
            }

            $billRef = $reading->bill_reference ?? '-';
            $name = $reading->resolved_customer_name ?? 'คุณ';

            // Rule 1: PENDING_PAYMENT + UPA active → "ยังไม่ได้ชำระ"
            if ($reading->conversation_status === FortuneReading::STATUS_PENDING_PAYMENT) {
                $upa = $reading->uniquePaymentAmount;
                if ($upa && $upa->status === 'reserved' && $upa->expires_at > now()) {
                    $payAmount = number_format((float) $upa->unique_amount, 2);
                    $remainingMin = (int) max(0, now()->diffInMinutes($upa->expires_at, false));

                    return [
                        'message' => "🔔 บิลรอชำระอยู่นะคะ คุณ{$name}\n\n"
                            ."📋 เลขบิล: {$billRef}\n"
                            ."💰 ยอด: ฿{$payAmount}\n"
                            ."⏳ เหลือเวลา {$remainingMin} นาที\n\n"
                            ."👉 พิมพ์ \"เช็คสถานะ\" ดูว่าระบบตัดบิลแล้วหรือยัง\n"
                            ."👉 พิมพ์ \"โอนแล้ว\" ถ้าเพิ่งโอน\n"
                            .'👉 พิมพ์ "ยกเลิก" ถ้าต้องการยกเลิก',
                        'quick_replies' => [
                            ['content_type' => 'text', 'title' => '🔍 เช็คสถานะ', 'payload' => 'CHECK_PAYMENT_STATUS'],
                            ['content_type' => 'text', 'title' => '✅ โอนแล้ว', 'payload' => 'REPORT_PAYMENT'],
                            ['content_type' => 'text', 'title' => '❌ ยกเลิก', 'payload' => 'CANCEL_FORTUNE'],
                        ],
                    ];
                }
            }

            // 🌙 (2026-07-31 FTU-260731-N0948) Rule 1.5: จ่ายแล้ว + ระบบกำลัง "รอ input จากลูกค้า"
            //   (Deep-39 collecting_* / Celtic 99 picking-awaiting) → ห้ามส่งกล่องทักทายเด็ดขาด
            //   เดิม Rule 2 เช็กแค่ paid/completed และ Rule 3 ต้องมี deep_response แล้ว
            //   → state พวกนี้หลุดทุก rule → คืน null → sendFacebookHelpResponse ส่ง Welcome Template
            //   = กล่องทักทายโผล่กลางการทำนายของคนที่จ่ายเงินแล้ว
            $awaitingCustomerInput = $reading->is_paid && in_array(
                $reading->conversation_status,
                array_merge(
                    FortuneReading::DEEP_ACTIVE_STATUSES,
                    FortuneReading::CELTIC_ACTIVE_STATUSES,
                ),
                true
            );
            if ($awaitingCustomerInput) {
                $stepHint = match ($reading->conversation_status) {
                    FortuneReading::STATUS_COLLECTING_BIRTHDATE => '👉 พิมพ์ วัน/เดือน/ปีเกิด ได้เลยค่ะ (เช่น 16/05/2517)',
                    FortuneReading::STATUS_COLLECTING_QUESTIONS => '👉 พิมพ์คำถามที่อยากให้แม่หมอดูให้ค่ะ',
                    FortuneReading::STATUS_COLLECTING_TAROT => '👉 พิมพ์ "เปิดไพ่" เมื่อตั้งจิตพร้อมแล้วค่ะ',
                    default => '👉 ทำตามขั้นตอนที่แม่หมอถามไว้ล่าสุดได้เลยค่ะ',
                };

                return [
                    'message' => "🌙 คุณ{$name} แม่หมอกำลังดูดวงให้อยู่นะคะ\n\n"
                        ."📋 เลขบิล: {$billRef}\n\n"
                        .$stepHint,
                    'quick_replies' => [],
                ];
            }

            // Rule 2: PAID / processing → "แม่หมอกำลังพยากรณ์"
            $isProcessing = $reading->is_paid && empty($reading->deep_response)
                && (
                    $reading->conversation_status === FortuneReading::STATUS_PAID
                    || $reading->conversation_status === FortuneReading::STATUS_COMPLETED
                );
            if ($isProcessing) {
                $waitedMin = (int) ceil(abs(
                    ($reading->paid_at ?? $reading->updated_at)->diffInMinutes(now(), true)
                ));

                return [
                    'message' => "🌙 คุณ{$name} แม่หมอกำลังพยากรณ์ดวงดาวให้อยู่ค่ะ\n\n"
                        ."📋 เลขบิล: {$billRef}\n"
                        ."⏳ รอมาแล้ว {$waitedMin} นาที (ปกติใช้ 1-3 นาที)\n\n"
                        ."✨ จะแจ้งทันทีเมื่อคำทำนายพร้อม\n"
                        .'💡 ห้ามสร้างบิลใหม่นะคะ — กันจ่ายซ้ำ',
                    'quick_replies' => [
                        ['content_type' => 'text', 'title' => '🔍 เช็คสถานะ', 'payload' => 'CHECK_PAYMENT_STATUS'],
                    ],
                ];
            }

            // Rule 3: คำทำนายเสร็จแล้วใน 24 ชม. → "พิมพ์ อ่านคำทำนาย"
            if ($reading->is_paid && ! empty($reading->deep_response)
                && ($reading->paid_at && $reading->paid_at >= now()->subHours(24))) {
                return [
                    'message' => "🙏 ขอบคุณคุณ{$name} ที่ใช้บริการแม่หมอจันทรา\n\n"
                        ."📋 เลขบิลล่าสุด: {$billRef}\n"
                        ."🌟 คำทำนายเชิงลึกของเจ้าชะตาพร้อมแล้ว\n\n"
                        ."👉 พิมพ์ *\"อ่านคำทำนาย\"* เพื่อดูคำทำนายอีกครั้ง\n"
                        .'👉 พิมพ์ *"บิลของฉัน"* เพื่อดูประวัติบิลย้อนหลัง',
                    'quick_replies' => [
                        ['content_type' => 'text', 'title' => '🌟 อ่านคำทำนาย', 'payload' => 'READ_LAST_READING'],
                        ['content_type' => 'text', 'title' => '📚 บิลของฉัน', 'payload' => 'MY_BILLS'],
                    ],
                ];
            }

            // 🔮 Rule 4 (2026-05-04): Celtic Cross flow active → "กำลังเปิดไพ่ X/10"
            //   กัน welcome bubble โผล่กลาง flow เมื่อมี trigger 'help'/'filtered' จากเหตุอื่น
            //   (รวม: repetitive-filter false-positive, GET_STARTED, MENU_HELP)
            $celticActiveStatuses = [
                FortuneReading::STATUS_CELTIC_PICKING,
                FortuneReading::STATUS_CELTIC_AWAITING_QUESTION,
                FortuneReading::STATUS_CELTIC_GENERATING,
                FortuneReading::STATUS_CELTIC_QA_PROMPT,
            ];
            if (in_array($reading->conversation_status, $celticActiveStatuses, true)) {
                $picked = (int) $reading->getCelticPickedCount();
                $next = $reading->getNextCelticPosition();

                if ($reading->conversation_status === FortuneReading::STATUS_CELTIC_PICKING) {
                    // 🔢 (2026-08-17 owner) บอกเลขใบทุกครั้ง — ให้ตรงกับปุ่มขั้นเปิดไพ่ (:1083)
                    //   $next = ตำแหน่งใบถัดไปจาก getNextCelticPosition() (null = ครบ 10 แล้ว → กันด้วย ??)
                    $nextNo = (int) ($next ?? min($picked + 1, 10));
                    $btnLabel = '🃏 เปิดไพ่ใบที่ '.$nextNo;
                    $hint = $picked === 0
                        ? '👉 กดปุ่ม *"🃏 เปิดไพ่ใบที่ 1"* เพื่อเริ่ม'
                        : "👉 กดปุ่ม *\"{$btnLabel}\"* เพื่อเปิดต่อ";
                    // 🆕 (2026-05-17) ซ่อน "สับใหม่" เมื่อใช้ครบโควต้า 1 ครั้งแล้ว
                    // 🛑 (2026-08-13, owner) ตัดปุ่ม "❌ ยกเลิก" ออก — กล่องนี้คือกล่องเตือน
                    //    "คุณอยู่ในรอบ Celtic อยู่นะคะ" ที่เด้งกลางรอบที่จ่ายแล้ว ยิ่งห้ามมีปุ่มทิ้งบิล
                    //    ต้องตรงกับชุดปุ่มขั้นเปิดไพ่ด้านบน (:1086) ไม่งั้นลูกค้าเห็นปุ่มไม่เท่ากัน 2 ที่
                    $quickReplies = [['content_type' => 'text', 'title' => $btnLabel, 'payload' => 'CELTIC_READY']];
                    if (method_exists($reading, 'canShuffleCelticAgain') && $reading->canShuffleCelticAgain()) {
                        $quickReplies[] = ['content_type' => 'text', 'title' => '🔄 สับใหม่', 'payload' => 'CELTIC_RESET'];
                    }
                } elseif ($reading->conversation_status === FortuneReading::STATUS_CELTIC_AWAITING_QUESTION) {
                    // 🛑 (2026-06-01, user) เอาปุ่ม "เลิกทำนายและสรุปผล" ออก — คนเผลอกดก่อนจบจริง
                    $hint = '👉 พิมพ์คำถามที่อยากรู้มาได้เลย — แม่หมอจะอ่านพลังงานให้ (พิมพ์ *"เลิก"* เมื่อพร้อมจบ)';
                    $quickReplies = [];
                } elseif ($reading->conversation_status === FortuneReading::STATUS_CELTIC_GENERATING) {
                    $hint = '🌌 แม่หมอกำลังพิจารณาไพ่ทั้ง 10 ใบ — กรุณารอสักครู่ (~30-60 วินาที) ✨';
                    $quickReplies = [];
                } else { // CELTIC_QA_PROMPT
                    // 🛑 (2026-05-16) เอาปุ่ม "ถามต่อ" ออก — พิมพ์คำถามเข้ามาได้เลย
                    // 🛑 (2026-06-01, user) เอาปุ่ม "เลิกทำนายและสรุปผล" ออก — คนเผลอกดก่อนจบจริง
                    $hint = '👉 พิมพ์คำถามมาได้เลย — หรือพิมพ์ *"เลิก"* เพื่อจบรอบ';
                    $quickReplies = [];
                }

                return [
                    'message' => "🔮 คุณ{$name} กำลังอยู่ในรอบ Celtic Cross นะคะ\n\n"
                        ."📋 เลขบิล: {$billRef}\n"
                        ."🃏 เปิดไพ่ไปแล้ว *{$picked}/10 ใบ*\n\n"
                        .$hint,
                    'quick_replies' => $quickReplies,
                ];
            }
        } catch (\Throwable $e) {
            \Log::warning('FortuneChannelManager: buildActiveBillContextMessage ล้ม (fallback to welcome)', [
                'platform' => $platform,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * ส่ง Response เลือกหมวดคำถาม (LINE)
     *
     * ใช้ Flex Message การ์ดสวยๆ มีปุ่มหมวดคำถามให้กด
     * แทน text ธรรมดาที่บอกให้ "พิมพ์เองได้เลย"
     */
    protected function sendLineQuestionSelectionResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';
        $questionNumber = $result['question_number'] ?? 1;
        // ดึงจำนวนคำถามจาก constant — ปัจจุบัน 1 ข้อ (admin ตั้งใน FortuneConversationService::REQUIRED_QUESTIONS)
        $totalQuestions = FortuneConversationService::REQUIRED_QUESTIONS;

        // ตรวจหาคำถามก่อนหน้า (ถ้าเป็นข้อ 2+)
        $previousQuestion = null;
        if ($reading && $questionNumber > 1) {
            $collected = $reading->getCollectedQuestions();
            $previousQuestion = end($collected) ?: null;
        }

        $questionFlex = $lineService->buildQuestionSelectionFlexMessage(
            $questionNumber,
            $totalQuestions,
            $userName,
            $previousQuestion
        );

        Log::info('LINE QuestionSelection: กำลังส่ง Flex เลือกหมวดคำถาม', [
            'user_id' => $userId,
            'question_number' => $questionNumber,
            'has_reply_token' => ! empty($replyToken),
            'reading_id' => $reading?->id,
        ]);

        // ✅ ไม่ส่งรูปไพ่ตรงนี้ — ส่งตอนคำทำนายทีเดียว (ประหยัด push + ไม่ค้าง)
        // ส่งแค่ Flex เลือกคำถาม (ใช้ replyToken → ฟรี + เร็ว)
        return $lineService->sendFlexWithReplyFallback(
            $userId, $questionFlex, "📝 เลือกหมวดคำถามข้อที่ {$questionNumber}", $replyToken
        );
    }

    // ============================================================
    // 🆕 LINE Flex Handlers — ข้อความสวยงามทุกจุด
    // ============================================================

    /**
     * ส่ง Response awaiting_confirmation — ตรวจสอบว่าเป็น "รอคำถาม" หรือ "รอยืนยัน"
     *
     * ถ้า awaiting_type=question → ส่ง TopicFlex (เลือกหัวข้อดูดวง)
     * ถ้า awaiting_type อื่น → ส่ง ConfirmationFlex (ปกติ)
     */
    protected function sendLineAwaitingResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $awaitingType = $reading?->getConversationState('awaiting_type');

        // ถ้าเป็น "รอคำถาม" → ส่ง Flex เลือกหัวข้อ
        if ($awaitingType === 'question') {
            return $this->sendLineQuestionTopicResponse($lineService, $userId, $result, $replyToken);
        }

        // ปกติ → ส่ง Flex ยืนยัน
        return $this->sendLineConfirmationResponse($lineService, $userId, $result, $replyToken);
    }

    /**
     * ส่ง Flex เลือกหัวข้อดูดวง (เมื่อผู้ใช้พิมพ์ "ดูดวง" เฉยๆ)
     */
    protected function sendLineQuestionTopicResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';
        $remaining = $result['remaining'] ?? 1;
        $isUnlimited = $result['is_unlimited'] ?? ($remaining >= 99);

        $flex = $lineService->buildQuestionTopicFlexMessage($userName, $remaining, $isUnlimited);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '🔮 อยากถามเรื่องอะไรคะ?', $replyToken);
    }

    /**
     * ส่ง Flex สถานะ/สิทธิ์ (check_status จาก Rich Menu)
     *
     * แสดงข้อมูลรวม: สิทธิ์ฟรี, เครดิตพิเศษ, สถานะสมาชิก
     */
    protected function sendLineCheckStatusResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $userName = $result['user_name'] ?? 'คุณ';
        $remaining = $result['remaining'] ?? 0;
        $used = $result['used'] ?? 0;
        $total = $result['total'] ?? 1;
        $specialCredits = $result['special_credits'] ?? 0;
        $isUnlimited = $result['is_unlimited'] ?? ($remaining >= 99);
        $memberStatus = $result['member_status'] ?? null;
        $walletBalance = $result['wallet_balance'] ?? 0;
        $totalCommission = $result['total_commission'] ?? 0;

        $flex = $lineService->buildStatusFlexMessage(
            $userName,
            $remaining,
            $used,
            $total,
            $specialCredits,
            $isUnlimited,
            $memberStatus,
            $walletBalance,
            $totalCommission,
        );

        return $lineService->sendFlexWithReplyFallback($userId, $flex, "✅ สถานะ: สิทธิ์ฟรี {$remaining} ครั้ง", $replyToken);
    }

    /**
     * ส่ง Flex ยืนยันดูดวง (awaiting_confirmation)
     */
    protected function sendLineConfirmationResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';

        // ดึงสิทธิ์จาก result (ถูกส่งมาจาก FortuneConversationService)
        $remaining = $result['remaining'] ?? (($result['show_quick_replies'] ?? false) ? 1 : 0);
        $deepReadingEnabled = $this->settings->isDeepReadingEnabled();
        $deepPrice = $this->getReadingPrice();

        $flex = $lineService->buildConfirmationFlexMessage($userName, $remaining, $deepPrice, $deepReadingEnabled);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, "🔮 สวัสดีค่ะ คุณ{$userName}", $replyToken);
    }

    /**
     * ส่ง Flex ขอวันเกิด (collecting_birthdate)
     */
    protected function sendLineBirthdateResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        // 🌙 (2026-06-08) ถ้ามีข้อความ (เช่น "✅ ตัดบิลเรียบร้อยแล้ว ... 🪄 ขอวันเกิด") → ส่ง text ชัดเจน
        //   เดิม: ทิ้ง message + ส่ง Flex (บล็อกสีเทา) ที่มีแค่ "ขอวันเกิด" → ลูกค้าไม่เห็นบล็อกตัดบิลแล้ว
        $message = trim((string) ($result['message'] ?? ''));
        if ($message !== '') {
            return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
        }

        $deepPrice = $this->getReadingPrice();
        $flex = $lineService->buildBirthdateRequestFlexMessage($deepPrice);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '🎂 กรุณาบอกวันเกิดค่ะ', $replyToken);
    }

    /**
     * LINE: ส่งข้อความไพ่ยิปซี + quick reply (draw_tarot_card)
     *
     * ✅ ไม่ส่งรูปไพ่ตรงนี้ — ส่งตอนคำทำนายทีเดียว (ประหยัด push + เร็วขึ้น)
     * ส่งแค่ text บอกชื่อไพ่ + ปุ่มสุ่มไพ่
     */
    protected function sendLineTarotCardResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $message = $result['message'] ?? '';

        // ส่ง text + quick reply ปุ่มสุ่มไพ่ (ใช้ replyMessage → ฟรี!)
        return $this->sendLineMessageWithQuickReply(
            $lineService, $userId, $message, $replyToken,
            [['label' => '🃏 สุ่มไพ่ยิปซี', 'text' => 'สุ่มไพ่']]
        );
    }

    /**
     * ส่ง Flex วันเกิดผิดรูปแบบ (invalid_birthdate)
     */
    protected function sendLineInvalidBirthdateResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $message = $result['message'] ?? "ไม่เข้าใจรูปแบบวันเกิด ลองใหม่:\n\n📅 วัน/เดือน/ปี เช่น 15/08/1990";

        // 🔒 (2026-09-16 FTU-260916-C5482) ข้อความเปล่า ไม่มีปุ่ม — ถึงขั้นขอวันเกิด = ลูกค้าจ่ายแล้ว
        //   เดิมแนบ "🔄 เริ่มใหม่ / ❌ ยกเลิก" → กดแล้วบิลที่จ่ายถูกปิด + ออกบิลใหม่ซ้อน
        return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
    }

    /**
     * ส่ง Flex หมดสิทธิ์ฟรี (ai_limit)
     */
    protected function sendLineAiLimitResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $deepPrice = $this->getReadingPrice();
        $deepEnabled = $this->settings->isDeepReadingEnabled();
        $flex = $lineService->buildAiLimitFlexMessage($deepPrice, $deepEnabled);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '⏰ สิทธิ์ฟรีหมดแล้วค่ะ', $replyToken);
    }

    /**
     * ส่ง Flex เช็คสิทธิ์ (check_remaining)
     */
    protected function sendLineCheckRemainingResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $userName = $result['user_name'] ?? 'คุณ';
        $remaining = $result['remaining'] ?? 0;
        $used = $result['used'] ?? 0;
        $total = $result['total'] ?? 1;
        $isUnlimited = $result['is_unlimited'] ?? ($remaining >= 99);
        $deepPrice = $this->getReadingPrice();
        $deepEnabled = $this->settings->isDeepReadingEnabled();
        $walletBalance = $result['wallet_balance'] ?? 0;
        $totalCommission = $result['total_commission'] ?? 0;

        $flex = $lineService->buildCheckRemainingFlexMessage($userName, $remaining, $used, $total, $deepPrice, $deepEnabled, $isUnlimited, $walletBalance, $totalCommission);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, "📊 สิทธิ์คงเหลือ: {$remaining}", $replyToken);
    }

    /**
     * ส่ง Flex ปฏิเสธ/ยกเลิก (declined, cancelled)
     */
    protected function sendLineDeclinedResponse(LineFortuneService $lineService, string $userId, array $result, string $type = 'declined', ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';
        $flex = $lineService->buildDeclinedFlexMessage($userName, $type);

        $altText = $type === 'cancelled' ? '✅ ยกเลิกแล้วค่ะ' : '🙏 ไม่เป็นไรค่ะ';

        return $lineService->sendFlexWithReplyFallback($userId, $flex, $altText, $replyToken);
    }

    /**
     * ส่ง Flex รอชำระเงิน — เตือนซ้ำ (waiting_payment)
     */
    protected function sendLineWaitingPaymentResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        if (! $reading) {
            return $lineService->sendMessageWithReplyFallback($userId, $result['message'] ?? 'เกิดข้อผิดพลาด', $replyToken);
        }

        $uniquePayment = $reading->uniquePaymentAmount;
        $amount = $uniquePayment ? (float) $uniquePayment->unique_amount : $this->getReadingPrice();
        $expiresAt = $uniquePayment?->expires_at?->format('H:i') ?? '--:--';
        $billRef = $reading->bill_reference ?? '-';
        $remainingMinutes = $uniquePayment?->expires_at ? max(0, (int) now()->diffInMinutes($uniquePayment->expires_at, false)) : 0;

        $flex = $lineService->buildWaitingPaymentFlexMessage($amount, $billRef, $expiresAt, $remainingMinutes);

        // 🎯 Quick Reply ปุ่ม "เช็คสถานะ / ยกเลิก" — แนบกับ Flex เพื่อไม่ให้ผู้ใช้ต้องพิมพ์เอง
        $quickReply = [
            'items' => [
                ['type' => 'action', 'action' => ['type' => 'message', 'label' => '🔍 เช็คสถานะ', 'text' => 'เช็คสถานะ']],
                ['type' => 'action', 'action' => ['type' => 'message', 'label' => '❌ ยกเลิก', 'text' => 'ยกเลิก']],
            ],
        ];

        // ส่ง PromptPay QR Code ซ้ำ (ถ้ามี) เพื่อให้ผู้ใช้สแกนจ่ายได้สะดวก
        $qrImageUrl = $result['payment_qr_url'] ?? null;
        if ($qrImageUrl && $replyToken) {
            $replyMessages = [
                [
                    'type' => 'image',
                    'originalContentUrl' => $qrImageUrl,
                    'previewImageUrl' => $qrImageUrl,
                ],
                [
                    'type' => 'flex',
                    'altText' => '💰 ยอดชำระ ฿'.number_format($amount, 2),
                    'contents' => $flex,
                    'quickReply' => $quickReply,
                ],
            ];
            $sent = $lineService->replyMessage($replyToken, $replyMessages);
            if ($sent) {
                return true;
            }
            $replyToken = null; // ✅ token อาจถูกใช้แล้ว ห้ามใช้ซ้ำ
        }

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '💰 ยอดชำระ ฿'.number_format($amount, 2), $replyToken);
    }

    /**
     * ส่ง Flex บิลหมดอายุ (payment_expired)
     */
    protected function sendLinePaymentExpiredResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $deepPrice = $this->getReadingPrice();
        $flex = $lineService->buildPaymentExpiredFlexMessage($deepPrice);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '⏰ บิลหมดอายุแล้ว', $replyToken);
    }

    /**
     * ส่ง Flex กำลังประมวลผล (view_reading_processing)
     */
    protected function sendLineProcessingResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $billRef = $reading?->bill_reference ?? '-';
        $isStuck = (bool) ($result['is_stuck'] ?? false);

        // ⏳ ถ้ารอนาน → ส่ง text + quick replies (เช็คสถานะ / คุยกับแม่หมอ)
        // แทน Flex ธรรมดา เพื่อให้มีทางออกชัดเจน
        if ($isStuck) {
            $message = $result['message'] ?? '⏳ คำทำนายใช้เวลานานกว่าปกติ';

            return $this->sendLineMessageWithQuickReply($lineService, $userId, $message, $replyToken, [
                ['label' => '🔍 เช็คสถานะ', 'text' => 'เช็คสถานะ'],
                // 🧹 (2026-07-25, owner) ลบปุ่ม "คุยกับแม่หมอ" ทุกจุด — ใช้ keyword detection แทน
            ]);
        }

        $flex = $lineService->buildProcessingFlexMessage($billRef);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '⏳ กำลังสร้างคำทำนาย', $replyToken);
    }

    /**
     * ส่ง Flex กำลังสร้างคำทำนาย (queued — หลังชำระเงินแล้ว)
     */
    protected function sendLineQueuedResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $billRef = $reading?->bill_reference ?? '-';

        // ใช้ Processing Flex เดิม (แจ้งว่ากำลังสร้างคำทำนาย)
        $flex = $lineService->buildProcessingFlexMessage($billRef);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '✅ ชำระเงินสำเร็จ กำลังสร้างคำทำนาย...', $replyToken);
    }

    /**
     * ส่ง Flex ยืนยันชำระเงินสำเร็จ (payment_confirmed_wait)
     *
     * ✅ ข้อความแรกที่ลูกค้าเห็นหลังจ่ายเงิน — สีเขียว "จ่ายแล้ว รอวิเคราะห์"
     * เรียกจาก SmsPaymentService หลัง confirmPayment() สำเร็จ
     */
    protected function sendLinePaymentConfirmedResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $billRef = $reading?->bill_reference ?? '-';
        $userName = $reading?->facebook_user_name ?? 'คุณ';

        // ถ้าไม่มี reading object → ลองดึง bill ref จาก message หรือ result
        if (! $reading && ! empty($result['facebook_user_id'])) {
            $reading = FortuneReading::where('facebook_user_id', $result['facebook_user_id'])
                ->where('is_paid', true)
                ->latest()
                ->first();
            $billRef = $reading?->bill_reference ?? $billRef;
            $userName = $reading?->facebook_user_name ?? $userName;
        }

        $flex = $lineService->buildPaymentConfirmedFlexMessage($billRef, $userName);

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '✅ ชำระเงินสำเร็จ! กำลังวิเคราะห์ดวงชะตา...', $replyToken);
    }

    /**
     * ส่ง Flex ไม่มีคำทำนาย (view_reading_empty)
     */
    protected function sendLineNoReadingResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $flex = $lineService->buildNoReadingFlexMessage();

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '🔮 ยังไม่มีคำทำนาย', $replyToken);
    }

    /**
     * ส่ง Flex ไว้ดูทีหลัง (view_later)
     */
    protected function sendLineViewLaterResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $flex = $lineService->buildViewLaterFlexMessage();

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '✅ บันทึกแล้วค่ะ', $replyToken);
    }

    /**
     * ส่ง Flex ดูดวงละเอียดปิด (deep_reading_disabled)
     */
    protected function sendLineDeepDisabledResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $flex = $lineService->buildDeepReadingDisabledFlexMessage();

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '🔒 ปิดให้บริการชั่วคราว', $replyToken);
    }

    /**
     * ส่ง Flex ข้อผิดพลาด (error)
     */
    protected function sendLineErrorResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $flex = $lineService->buildErrorFlexMessage();

        return $lineService->sendFlexWithReplyFallback($userId, $flex, '⚠️ เกิดข้อผิดพลาด', $replyToken);
    }

    /**
     * ส่ง Flex ดูคำทำนาย (view_reading_basic, view_reading_deep)
     */
    protected function sendLineViewReadingResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $action = $result['action'] ?? '';
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';
        $chartUrl = $result['chart_image_url'] ?? $reading?->reading_image_url;

        // ⭐ ดูดวงละเอียด (เสียเงิน) → ส่งคำทำนายผ่าน replyToken ก่อน (ฟรี+เร็ว+เชื่อถือได้)
        // สำคัญ: replyToken ต้องใช้สำหรับ content ที่ลูกค้าจ่ายเงิน ไม่ใช่ chart image!
        if ($action === 'view_reading_deep' && ! empty($reading?->deep_response)) {
            // ✅ แสดงวันเวลาชำระเงินในคำทำนาย
            $paidAt = $reading->paid_at ? $reading->paid_at->format('d/m/Y H:i') : ($reading->created_at ? $reading->created_at->format('d/m/Y H:i') : null);
            $fortuneBubbles = $lineService->buildSplitFortuneMessages($reading->deep_response, $userName, $reading->bill_reference, $paidAt);

            // ✅ V3: ตรวจ JSON size ก่อนส่ง — ป้องกัน carousel > 50KB ที่ LINE reject
            $sent = false;

            if (count($fortuneBubbles) === 1) {
                // Bubble เดียว → ส่งตรง
                $flexContent = $fortuneBubbles[0];
                $jsonSize = strlen(json_encode($flexContent, JSON_UNESCAPED_UNICODE));

                if ($jsonSize < 45000) {
                    if ($replyToken) {
                        $sent = $lineService->replyWithFlex($replyToken, $flexContent, '🌟 คำทำนายเชิงลึก');
                        if ($sent) {
                            $replyToken = null;
                        }
                    }
                    if (! $sent) {
                        $sent = $lineService->sendRichMessagePriority($userId, ['alt_text' => '🌟 คำทำนายเชิงลึก', 'contents' => $flexContent]);
                    }
                }
            } elseif (count($fortuneBubbles) > 1) {
                // หลาย bubbles → ลอง carousel ถ้า JSON ไม่เกิน 45KB
                $carousel = ['type' => 'carousel', 'contents' => array_slice($fortuneBubbles, 0, 12)];
                $carouselJson = json_encode($carousel, JSON_UNESCAPED_UNICODE);

                // 🐛 (2026-07-25) carousel รับได้สูงสุด 12 bubbles — เกินกว่านั้น array_slice ตัดท่อนท้ายทิ้ง
                //   เงียบๆ (bubble ละ ~800 ตัวอักษร → คำทำนาย > ~9,600 ตัวอักษรหายท้าย โดยไม่มี log)
                //   และ JSON ก็ไม่โตพอจะเข้าสาขา ">45KB" ที่ส่งครบทีละใบ → ต้องบังคับเอง
                if (count($fortuneBubbles) <= 12 && strlen($carouselJson) < 45000) {
                    // Carousel ขนาดพอดี → ส่ง carousel เดียว
                    if ($replyToken) {
                        $sent = $lineService->replyWithFlex($replyToken, $carousel, '🌟 คำทำนายเชิงลึก');
                        if ($sent) {
                            $replyToken = null;
                        }
                    }
                    if (! $sent) {
                        $sent = $lineService->sendRichMessagePriority($userId, ['alt_text' => '🌟 คำทำนายเชิงลึก', 'contents' => $carousel]);
                    }
                } else {
                    // ✅ Carousel ใหญ่เกิน → ส่งทีละ bubble (เหมือนที่แอดมิน resend ได้ครบ)
                    Log::info('LINE view_reading_deep: carousel ใหญ่เกิน → ส่งทีละ bubble', [
                        'reading_id' => $reading->id ?? null,
                        'bubble_count' => count($fortuneBubbles),
                        'carousel_json_size' => strlen($carouselJson),
                    ]);

                    $sent = true;
                    foreach ($fortuneBubbles as $idx => $bubble) {
                        $bubbleSent = false;
                        // bubble แรก ลองใช้ replyToken (ฟรี)
                        if ($idx === 0 && $replyToken) {
                            $bubbleSent = $lineService->replyWithFlex($replyToken, $bubble, '🌟 คำทำนายเชิงลึก');
                            if ($bubbleSent) {
                                $replyToken = null;
                            }
                        }
                        if (! $bubbleSent) {
                            $bubbleSent = $lineService->sendRichMessagePriority($userId, [
                                'alt_text' => '🌟 คำทำนายเชิงลึก (ส่วนที่ '.($idx + 1).')',
                                'contents' => $bubble,
                            ]);
                        }
                        if (! $bubbleSent) {
                            $sent = false;
                            Log::warning('LINE view_reading_deep: ส่ง bubble ที่ '.($idx + 1).' ไม่สำเร็จ', [
                                'reading_id' => $reading->id ?? null,
                            ]);
                        }
                        if ($idx < count($fortuneBubbles) - 1) {
                            usleep(500_000); // 0.5s — ลดจาก 0.8s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
                        }
                    }
                }
            }

            // ✅ Fallback สุดท้าย: ถ้าทุก Flex ล้มเหลว → ส่งเป็น text ธรรมดา (ดีกว่าไม่ได้อ่าน)
            if (! $sent) {
                Log::warning('LINE view_reading_deep: Flex ทุกวิธีล้มเหลว → fallback text', [
                    'reading_id' => $reading->id ?? null,
                    'user_id' => $userId,
                    'response_len' => mb_strlen($reading->deep_response),
                ]);
                // ตัดเป็น chunks ≤ 5000 ตัวอักษร แล้วส่งทีละ chunk
                $textChunks = $lineService->splitTextForFlexPublic($reading->deep_response, 4800);
                // 🚨 (2026-07-25) ต้องเช็คผลส่งจริง — ห้าม hardcode true
                //   เดิม `$sent = true` เสมอ: ตอนที่ path นี้ถูกเรียกผ่าน reply (ฟรี) แทบไม่ล้มเลยไม่มีใครเห็น
                //   แต่ตอนนี้ command push คำทำนายตรง (ไม่มี replyToken) → เจอ quota หมด/429/token พังได้จริง
                //   ถ้ายังโกหกว่าส่งสำเร็จ → ระบบตั้ง reading_sent_directly=true → reply path + cron
                //   check-pending ข้ามทั้งคู่ → **ลูกค้าจ่าย 39฿ ไม่ได้อ่านคำทำนายเลย ต้องให้แอดมินส่งมือ**
                $chunkOk = ! empty($textChunks);
                foreach ($textChunks as $idx => $chunk) {
                    $header = $idx === 0 ? "🌟 คำทำนายเชิงลึกของคุณ{$userName}\n📋 {$reading->bill_reference}\n═══════════════════════\n\n" : "(ต่อ)\n\n";
                    $chunkOk = $lineService->sendMessagePriority($userId, mb_substr($header.$chunk, 0, 5000)) && $chunkOk;
                    if ($idx < count($textChunks) - 1) {
                        usleep(500_000); // 0.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
                    }
                }
                $sent = $chunkOk;
            }

            if ($sent) {
                Log::info('LINE view_reading_deep: ส่งคำทำนายสำเร็จ', ['reading_id' => $reading->id ?? null]);
            }

            // 💸 (2026-07-24) ประหยัด push: รวม chart image + Thank You flex เป็น push เดียว (เดิม 2 push แยก)
            //   ทั้งคู่เป็นของแถมท้าย (ไม่สำคัญเท่าคำทำนาย) — main reading ส่งไปแล้วด้านบน (token ถูก consume)
            try {
                $trailing = [];

                // 🃏 (2026-07-25) FIX: รูปไพ่ที่ลูกค้าจับ — LINE ไม่เคยส่งเลย (FB ส่งมาตลอด)
                //   เจ้าของรายงาน: "ไพ่รายใบของ 99 แสดง แต่ 39 ไม่แสดง"
                //   ROOT CAUSE: Deep 39 มี 2 จุดที่ควรส่งรูป — ตอนเปิดไพ่ (action=processing →
                //   sendLineProcessingResponse ส่งแค่ Flex "กำลังสร้าง") และตอนส่งคำทำนาย (ตรงนี้)
                //   ฝั่ง FB จุดที่ 2 เรียก normalizeTarotImageUrls() ส่งรูปครบ แต่ LINE ตกหล่นทั้งคู่
                //   (Celtic 99 ไม่โดนเพราะมี handler celtic_card_picked ส่งรูปเฉพาะของตัวเอง)
                //   ⚠️ ไม่ใช่ปัญหา .webp — Celtic แสดงไพ่ .webp บน LINE ได้ปกติ
                //   ส่งรวมชุดเดียวกับ chart+thankyou = ไม่เพิ่ม push (LINE รับ 5 objects/call)
                foreach (array_slice($this->normalizeTarotImageUrls($result), 0, 3) as $cardUrl) {
                    $trailing[] = $lineService->buildImageObject($cardUrl);
                }

                if ($chartUrl) {
                    $trailing[] = $lineService->buildImageObject($chartUrl);
                }
                // 📈 (2026-10-12) รูปกราฟชีวิต — ต่อจากรูปผัง (บิลที่สร้างก่อนมีฟีเจอร์ = ไม่มีรูป)
                $lifeGraphUrl = $result['lifegraph_image_url'] ?? $reading?->getConversationState('lifegraph_image_url');
                if ($lifeGraphUrl) {
                    $trailing[] = $lineService->buildImageObject($lifeGraphUrl);
                }
                // 🌙 (2026-07-25) กล่อง "แม่หมออยู่ตอบเพิ่ม N นาที" — เดิมมีแต่ FB (LINE ขาดหายทั้งก้อน)
                //   ลูกค้า LINE เลยไม่รู้ว่าถามต่อได้ + ไม่ได้ปุ่ม 🎧 อ่านให้ฟัง แล้วมาโดน nudge ตามทีหลัง
                //   ใส่เป็น object ในชุดเดิม = ได้ฟีเจอร์เพิ่มโดย **ไม่เพิ่ม push**
                //   (แทนที่กล่อง "ขอบคุณ" ซึ่งเนื้อหาทับกับข้อความปิดตอนหมดเวลาอยู่แล้ว)
                if (! empty($result['send_pro_session_followup'])) {
                    // ตั้ง 0 = ใช้ค่า default 7 (ให้ตรงกับ ProSessionTrait + ฝั่ง FB — ไม่ใช่ clamp เป็น 1)
                    $windowMinutes = (int) ($this->settings->deep_reading_qa_window_minutes ?? 7);
                    if ($windowMinutes < 1) {
                        $windowMinutes = 7;
                    }
                    $rawName = $reading?->facebook_user_name ?? '';
                    $greet = ($rawName !== '' && $rawName !== 'คุณ') ? " คุณ{$rawName}" : '';
                    $followUp = "🌙✨ *แม่หมอจันทราอยู่ตอบเพิ่มอีก {$windowMinutes} นาที{$greet}* ✨\n\n"
                        ."💬 สงสัยตรงไหน หรืออยากให้ขยายความ — ถามได้เลยค่ะ\n"
                        .'🔚 พอใจแล้วพิมพ์ *"พอแค่นี้"* แม่หมอจะปิดให้ค่ะ';
                    $voiceCta = $this->settings->buildVoiceCtaSnippet($reading);
                    // 🧹 (2026-09-23) ต่อท้ายคำทำนาย 39 ทุกใบบน LINE — ส่งตรง ไม่ผ่าน sendLineResponse
                    //   ลูกค้าเห็น "*แม่หมอจันทราอยู่ตอบเพิ่ม…*" / "_เป็นเสียงผู้ช่วย AI…_" ดิบ
                    $followUp = $lineService->cleanForChat($followUp.$voiceCta);
                    $trailing[] = $voiceCta !== ''
                        ? $lineService->buildTextObject($followUp, [['label' => '🎧 อ่านให้ฟัง', 'text' => 'อ่านให้ฟัง']])
                        : $lineService->buildTextObject($followUp);
                } else {
                    $trailing[] = [
                        'type' => 'flex',
                        'altText' => '🙏 ขอบคุณค่ะ',
                        'contents' => $lineService->buildThankYouFlexMessage($userName),
                    ];
                }
                usleep(500_000); // 0.5s — กัน LINE 429 (ห้ามต่ำกว่า 0.5s)
                // 📈 (2026-10-12) ไพ่ 3 + ผัง + กราฟชีวิต + กล่องคุยต่อ = 6 ชิ้น เกิน 5/call
                //   sendMessagesWithReplyFallback ตัดเหลือ 5 เงียบ ๆ (กล่องคุยต่อหาย) ⇒ ส่งทีละชุด 5
                foreach (array_chunk($trailing, 5) as $ti => $batch) {
                    if ($ti > 0) {
                        usleep(500_000);
                    }
                    $lineService->sendMessagesWithReplyFallback($userId, $batch, null);
                }
            } catch (\Exception $e) {
                // ไม่สำคัญ ข้ามได้
                Log::warning('FortuneChannelManager: ส่ง chart+thankyou ไม่สำเร็จ (view_reading)', ['error' => $e->getMessage()]);
            }

            return $sent;
        }

        // ดูดวงพื้นฐาน (ฟรี) → ส่ง chart image ก่อนก็ได้
        if ($chartUrl) {
            try {
                if ($replyToken) {
                    $sent = $lineService->replyMessage($replyToken, [
                        ['type' => 'image', 'originalContentUrl' => $chartUrl, 'previewImageUrl' => $chartUrl],
                    ]);
                    if ($sent) {
                        $replyToken = null;
                    }
                } else {
                    $lineService->sendImage($userId, $chartUrl);
                }
                usleep(500_000); // 0.5s — ลดจาก 1.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $e) {
                Log::warning('FortuneChannelManager: ส่ง chart image ไม่สำเร็จ (view_reading)', ['error' => $e->getMessage()]);
            }
        }

        // ดูดวงพื้นฐาน → รวมเป็น Carousel เดียว (ป้องกัน LINE rate limit)
        if (! empty($reading?->basic_response)) {
            $fortuneBubbles = $lineService->buildSplitFortuneMessages($reading->basic_response, $userName);

            if (count($fortuneBubbles) > 1) {
                // ✅ รวมทุก bubble เป็น carousel เดียว
                $carousel = ['type' => 'carousel', 'contents' => $fortuneBubbles];
                if ($replyToken) {
                    $sent = $lineService->replyWithFlex($replyToken, $carousel, '🔮 คำทำนายล่าสุด');
                    if (! $sent) {
                        $lineService->sendRichMessage($userId, ['alt_text' => '🔮 คำทำนายล่าสุด', 'contents' => $carousel]);
                    }
                } else {
                    $lineService->sendRichMessage($userId, ['alt_text' => '🔮 คำทำนายล่าสุด', 'contents' => $carousel]);
                }
            } elseif (count($fortuneBubbles) === 1) {
                if ($replyToken) {
                    $sent = $lineService->replyWithFlex($replyToken, $fortuneBubbles[0], '🔮 คำทำนายล่าสุด');
                    if (! $sent) {
                        $lineService->sendRichMessage($userId, ['alt_text' => '🔮 คำทำนายล่าสุด', 'contents' => $fortuneBubbles[0]]);
                    }
                } else {
                    $lineService->sendRichMessage($userId, ['alt_text' => '🔮 คำทำนายล่าสุด', 'contents' => $fortuneBubbles[0]]);
                }
            }

            return true;
        }

        // Fallback
        return $lineService->sendMessageWithReplyFallback($userId, $result['message'] ?? 'ไม่พบคำทำนาย', $replyToken);
    }

    /**
     * ส่ง Chart Image ให้ลูกค้า (send_chart)
     *
     * ใช้โดย FortuneProcessDeepReading batch mode
     * ส่ง chart image + ข้อความแจ้งสถานะ
     */
    protected function sendLineChartResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $chartUrl = $result['chart_image_url'] ?? null;
        $message = $result['message'] ?? '';

        Log::info('LINE sendLineChartResponse: ส่ง chart image', [
            'user_id' => $userId,
            'chart_url' => $chartUrl,
            'has_message' => ! empty($message),
        ]);

        // ส่ง chart image ก่อน (ถ้ามี)
        if ($chartUrl) {
            try {
                if ($replyToken) {
                    $sent = $lineService->replyMessage($replyToken, [
                        ['type' => 'image', 'originalContentUrl' => $chartUrl, 'previewImageUrl' => $chartUrl],
                    ]);
                    if ($sent) {
                        $replyToken = null; // ใช้แล้ว ห้ามใช้ซ้ำ
                    }
                } else {
                    $lineService->sendImage($userId, $chartUrl);
                }
                usleep(500_000); // 0.5s — ลดจาก 1.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            } catch (\Exception $imgErr) {
                Log::warning('LINE sendLineChartResponse: ส่ง chart image ไม่สำเร็จ', [
                    'error' => $imgErr->getMessage(),
                ]);
            }
        }

        // ส่งข้อความแจ้ง (ถ้ามี) — ใช้ text ธรรมดา (สั้นๆ)
        if ($message) {
            return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
        }

        return true;
    }

    /**
     * ส่งคำทำนายเชิงลึก (deep_reading_result)
     *
     * ใช้โดย FortuneProcessDeepReading batch mode
     * ข้อความเป็น raw text (deep_response) → แบ่งเป็น Flex bubble สวยๆ
     */
    protected function sendLineDeepReadingResultResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $message = $result['message'] ?? '';
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';
        $billRef = $reading?->bill_reference ?? null;

        Log::info('LINE sendLineDeepReadingResultResponse: ส่งคำทำนายละเอียด', [
            'user_id' => $userId,
            'message_length' => mb_strlen($message),
            'has_reading' => ! empty($reading),
        ]);

        if (empty(trim($message))) {
            return false;
        }

        // ลอง parse คำทำนายจาก reading model (มี collected_questions สำหรับแบ่งเป็น Flex card แต่ละคำถาม)
        $collectedQuestions = $reading ? $reading->getCollectedQuestions() : [];

        // สร้าง Flex content
        $flexContent = null;
        $allBubbles = [];
        $altText = '🌟 คำทำนายเชิงลึก';

        if (! empty($collectedQuestions)) {
            $deepResponse = $reading->deep_response ?? $message;
            $parsedQA = $this->parseDeepResponseByQuestions($deepResponse, $collectedQuestions);

            if (! empty($parsedQA)) {
                $totalQuestions = count($parsedQA);
                $altText = "🔮 คำทำนายเชิงลึก {$totalQuestions} ข้อ";
                foreach ($parsedQA as $idx => $qa) {
                    $questionNum = $idx + 1;
                    $allBubbles[] = $lineService->buildDeepReadingFlexMessage(
                        $questionNum,
                        $qa['question'],
                        $qa['answer'],
                        $totalQuestions
                    );
                }

                if (count($allBubbles) > 1) {
                    $flexContent = ['type' => 'carousel', 'contents' => array_slice($allBubbles, 0, 12)];
                } elseif (count($allBubbles) === 1) {
                    $flexContent = $allBubbles[0];
                }
            }
        }

        // Fallback: ใช้ buildSplitFortuneMessages (แบ่ง text ยาวเป็นหลาย bubble)
        if (! $flexContent) {
            $paidAt = $reading?->paid_at ? $reading->paid_at->format('d/m/Y H:i') : null;
            $fortuneBubbles = $lineService->buildSplitFortuneMessages($message, $userName, $billRef, $paidAt);

            if (count($fortuneBubbles) > 1) {
                $flexContent = ['type' => 'carousel', 'contents' => $fortuneBubbles];
            } elseif (count($fortuneBubbles) === 1) {
                $flexContent = $fortuneBubbles[0];
            }
        }

        if (! $flexContent) {
            return false;
        }

        // ⭐ ส่งคำทำนายเชิงลึก (เสียเงิน) พร้อม retry — ต้องส่งให้ได้!
        $sent = $lineService->sendRichMessage($userId, ['alt_text' => $altText, 'contents' => $flexContent]);

        // 🔄 Retry 1: รอ 5 วิ แล้วลองใหม่
        if (! $sent) {
            Log::warning('LINE DeepResult: push ครั้งแรกไม่สำเร็จ → retry ใน 5 วิ', ['reading_id' => $reading->id ?? null]);
            sleep(5);
            $sent = $lineService->sendRichMessage($userId, ['alt_text' => $altText, 'contents' => $flexContent]);
        }

        // 🔄 Retry 2: รอ 10 วิ แล้วลองอีก
        if (! $sent) {
            Log::warning('LINE DeepResult: push ครั้งที่ 2 ไม่สำเร็จ → retry ใน 10 วิ', ['reading_id' => $reading->id ?? null]);
            sleep(10);
            $sent = $lineService->sendRichMessage($userId, ['alt_text' => $altText, 'contents' => $flexContent]);
        }

        // ⚡ Fallback: carousel ส่งไม่ได้ → ลองส่งทีละ bubble (ป้องกัน Flex size limit เกิน 50KB)
        if (! $sent && ! empty($allBubbles) && count($allBubbles) > 1) {
            Log::warning('LINE DeepResult: carousel ส่งไม่ได้ → fallback ส่งทีละ bubble', [
                'reading_id' => $reading->id ?? null,
                'bubble_count' => count($allBubbles),
            ]);
            $individualSentCount = 0;
            foreach ($allBubbles as $bubble) {
                $bubbleSent = $lineService->sendRichMessage($userId, [
                    'alt_text' => $altText,
                    'contents' => $bubble,
                ]);
                if ($bubbleSent) {
                    $individualSentCount++;
                }
                usleep(500_000); // 0.5s — ลดจาก 1.5s (ห้ามต่ำกว่า 0.5s เพราะ LINE 429)
            }
            $sent = $individualSentCount > 0;
        }

        // ⚡ Fallback สุดท้าย: ส่ง text ธรรมดา (ดีกว่าไม่ส่งอะไรเลย!)
        if (! $sent) {
            Log::warning('LINE DeepResult: Flex ไม่ได้เลย → fallback text ธรรมดา', [
                'reading_id' => $reading->id ?? null,
            ]);
            $textMessage = mb_substr($message, 0, 5000);
            $sent = $lineService->sendMessage($userId, $textMessage);
        }

        if (! $sent) {
            Log::error('LINE DeepResult: ส่งคำทำนายเชิงลึกไม่สำเร็จทุกวิธี!', ['reading_id' => $reading->id ?? null, 'user_id' => $userId]);
        }

        return $sent;
    }

    /**
     * ส่งข้อความปิดท้าย Thank You (reading_complete)
     *
     * ใช้โดย FortuneProcessDeepReading batch mode
     */
    protected function sendLineReadingCompleteResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? $result['user_name'] ?? 'คุณ';

        $thankYouFlex = $lineService->buildThankYouFlexMessage($userName);

        return $lineService->sendRichMessage($userId, [
            'alt_text' => '🙏 ขอบคุณที่ไว้วางใจค่ะ',
            'contents' => $thankYouFlex,
        ]);
    }

    /**
     * ส่งแจ้งเตือนคำทำนายพร้อม (reading_ready)
     *
     * ใช้โดย FortuneProcessDeepReading batch mode (เมื่อ chart ส่งไปก่อนแล้ว)
     */
    protected function sendLineReadingReadyResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $message = $result['message'] ?? '🔮✨ คำทำนายของคุณพร้อมแล้วค่ะ!';

        // สร้าง Flex notification สวยๆ
        $flex = [
            'type' => 'bubble',
            'size' => 'kilo',
            'styles' => ['header' => ['backgroundColor' => $this->settings->getLineFlexPrimaryColor()]],
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'paddingAll' => 'lg',
                'contents' => [
                    ['type' => 'text', 'text' => '🔮✨', 'size' => 'xl', 'align' => 'center'],
                    ['type' => 'text', 'text' => 'คำทำนายพร้อมแล้วค่ะ!', 'color' => '#FFFFFF', 'size' => 'lg', 'weight' => 'bold', 'align' => 'center', 'margin' => 'sm'],
                ],
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'paddingAll' => 'lg',
                'contents' => [
                    ['type' => 'text', 'text' => $message, 'wrap' => true, 'size' => 'sm', 'color' => '#555555', 'align' => 'center'],
                ],
            ],
        ];

        return $lineService->sendRichMessage($userId, [
            'alt_text' => '🔮 คำทำนายพร้อมแล้วค่ะ!',
            'contents' => $flex,
        ]);
    }

    /**
     * Parse deep_response text ตามคำถามที่เก็บไว้
     *
     * พยายาม match คำถามใน deep_response text เพื่อแยกคำตอบออกมา
     *
     * @param  string  $deepResponse  ข้อความ deep_response ทั้งหมด
     * @param  array  $collectedQuestions  คำถามที่เก็บไว้ ['ดูดวงความรัก', 'ดูดวงการเงิน']
     * @return array [['question' => '...', 'answer' => '...'], ...]
     */
    protected function parseDeepResponseByQuestions(string $deepResponse, array $collectedQuestions): array
    {
        $result = [];
        $totalQuestions = count($collectedQuestions);

        if ($totalQuestions === 0) {
            return [];
        }

        // ลอง split ด้วยรูปแบบต่างๆ ที่ AI มักใช้
        // เช่น "คำถามที่ 1:", "ข้อ 1:", "1.", "**คำถามที่ 1**" ฯลฯ
        $patterns = [
            '/(?:คำถาม(?:ที่)?\s*(\d+)\s*[:：])/u',
            '/(?:ข้อ\s*(\d+)\s*[:：])/u',
            '/(?:^|\n)\s*(\d+)\s*[.)\]]\s*/u',
            '/(?:\*{1,2}คำถาม(?:ที่)?\s*(\d+)\*{1,2}\s*[:：]?)/u',
            '/(?:═{3,})/u', // เส้นแบ่ง
        ];

        // วิธีง่ายที่สุด: split ด้วย pattern คำถามที่พบ
        // (เดิม 2 คำถาม → ตอนนี้ 1 คำถามเป็นค่า default — ยังคง pattern เดิมไว้
        //  เผื่อ admin เปลี่ยน REQUIRED_QUESTIONS เป็น 2+ ในอนาคต)
        foreach ($patterns as $pattern) {
            $parts = preg_split($pattern, $deepResponse, -1, PREG_SPLIT_NO_EMPTY);

            // ลบส่วนที่เป็น header (เช่น "คำทำนายเชิงลึก", "เลขที่บิล") → เอาเฉพาะส่วนคำตอบ
            $cleanParts = [];
            foreach ($parts as $part) {
                $trimmed = trim($part);
                // ข้ามส่วนที่เป็น header (สั้นมาก หรือ มีแค่สัญลักษณ์)
                if (mb_strlen($trimmed) < 20) {
                    continue;
                }
                // ข้ามบรรทัดที่เป็น header เช่น "คำทำนายเชิงลึก", "เลขที่บิล"
                if (preg_match('/^[🌟📋═*\s]*(?:คำทำนายเชิงลึก|เลขที่บิล)/u', $trimmed)) {
                    continue;
                }
                $cleanParts[] = $trimmed;
            }

            // ถ้าได้จำนวนส่วนตรงกับจำนวนคำถาม → จับคู่ได้!
            if (count($cleanParts) === $totalQuestions) {
                foreach ($collectedQuestions as $idx => $question) {
                    $result[] = [
                        'question' => $question,
                        'answer' => trim($cleanParts[$idx]),
                    ];
                }

                return $result;
            }
        }

        // ❌ parse ไม่สำเร็จ → คืน empty (จะ fallback ไปใช้ buildSplitFortuneMessages)
        Log::debug('parseDeepResponseByQuestions: parse ไม่สำเร็จ fallback ไปใช้ split', [
            'total_questions' => $totalQuestions,
            'response_length' => mb_strlen($deepResponse),
        ]);

        return [];
    }

    /**
     * ส่ง Response สำหรับ keyword match จากฐานข้อมูล (LineBotKeyword)
     *
     * รองรับ 3 response types:
     * - text: ส่งข้อความ text ผ่าน fallback (Flex สวยถ้ายาว)
     * - flex_message: ส่ง Flex Message JSON โดยตรง
     * - quick_reply: ส่ง text + quick reply buttons
     */
    protected function sendLineKeywordResponse(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $responseType = $result['response_type'] ?? 'text';
        $message = $result['message'] ?? '';

        try {
            switch ($responseType) {
                case 'flex_message':
                    $flexJson = $result['response_flex_json'] ?? null;
                    if ($flexJson) {
                        return $lineService->sendFlexWithReplyFallback(
                            $userId,
                            $flexJson,
                            mb_substr($message ?: 'ข้อมูลจากระบบ', 0, 40),
                            $replyToken
                        );
                    }

                    // fallback เป็น text ถ้าไม่มี flex json
                    return $this->sendLineFallbackResponse($lineService, $userId, $message, $replyToken);

                case 'quick_reply':
                    // ส่ง text พร้อม quick reply buttons ผ่าน sendMessage
                    $quickReplyOptions = $result['quick_reply_options'] ?? [];
                    if (! empty($quickReplyOptions) && ! empty($message)) {
                        return $lineService->sendMessage($userId, $message, [
                            'quick_replies' => $quickReplyOptions,
                        ]);
                    }

                    // fallback เป็น text ถ้าไม่มี quick reply
                    return $this->sendLineFallbackResponse($lineService, $userId, $message, $replyToken);

                case 'text':
                default:
                    return $this->sendLineFallbackResponse($lineService, $userId, $message, $replyToken);
            }
        } catch (\Exception $e) {
            Log::warning('Fortune: sendLineKeywordResponse error', [
                'error' => $e->getMessage(),
                'response_type' => $responseType,
                'keyword_name' => $result['keyword_name'] ?? 'unknown',
            ]);

            // fallback เป็น text ธรรมดา
            return $lineService->sendMessageWithReplyFallback($userId, $message ?: '🔮 มีอะไรให้ช่วยค่ะ?', $replyToken);
        }
    }

    /**
     * ส่งข้อความพร้อม Quick Reply ปุ่มเลือก
     *
     * ลอง replyMessage ก่อน (เร็ว + ฟรี) → fallback เป็น pushMessage
     */
    /**
     * Default quick replies ที่ติดท้ายทุก AI chat response
     *
     * ทำให้ลูกค้ามีทางเลือกเสมอ: เริ่มดูดวง / คุยกับคน
     * ถ้า AI ใส่ [OFFER_FORTUNE] tag → จะได้ปุ่มเริ่มดูดวงเด่นขึ้น
     */
    protected function getDefaultQuickReplies(bool $offerFortune = false): array
    {
        // 🧹 (2026-07-25, owner) ลบปุ่ม "คุยกับแม่หมอ" ทุกจุด — ใช้ keyword detection แทน
        if ($offerFortune) {
            return [
                ['label' => '🔮 เริ่มดูดวง', 'text' => 'ดูดวง'],
                ['label' => '💎 ดูดวง', 'text' => 'ดูดวง'],
                ['label' => '💬 คุยต่อ', 'text' => 'ขอคำแนะนำเพิ่ม'],
            ];
        }

        return [
            ['label' => '🔮 ดูดวง', 'text' => 'ดูดวง'],
            ['label' => '💎 ดูดวง', 'text' => 'ดูดวง'],
            ['label' => '📖 อ่านคำทำนาย', 'text' => 'ดูคำทำนาย'],
        ];
    }

    /**
     * ส่ง AI chat response พร้อม default quick replies
     *
     * ตรวจ [OFFER_FORTUNE] tag ในข้อความ AI → ถ้ามี ให้ปุ่มเริ่มดูดวงเด่นขึ้น
     */
    protected function sendLineAiChatResponse(
        LineFortuneService $lineService,
        string $userId,
        string $message,
        ?string $replyToken,
        array $result = []
    ): bool {
        // ถ้า result บ่งบอกว่า AI แนะนำเริ่มดูดวง → ใช้ quick replies แบบ offer
        $offerFortune = (bool) ($result['offer_fortune'] ?? false);

        // ตรวจ [OFFER_FORTUNE] tag ในข้อความ (fallback ถ้า result ไม่ได้ตั้ง flag)
        if (! $offerFortune && mb_strpos($message, '[OFFER_FORTUNE]') !== false) {
            $offerFortune = true;
            $message = trim(str_replace('[OFFER_FORTUNE]', '', $message));
        }

        // 🩹 (2026-05-15) Empathy-First Quick Reply Gate — TURN 1-2 ไม่ขึ้นปุ่มดูดวง
        //   เหตุผลเดียวกับ FB fallback — ลูกค้ายังไม่ได้พูดถึงดูดวง ไม่ควรเห็นปุ่มขาย
        $turnCount = (int) ($result['turn_count'] ?? 0);
        if (! $offerFortune && $turnCount > 0 && $turnCount < 3) {
            return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
        }

        return $this->sendLineMessageWithQuickReply(
            $lineService,
            $userId,
            $message,
            $replyToken,
            $this->getDefaultQuickReplies($offerFortune)
        );
    }

    /**
     * 📚 (2026-11-15) LINE: กล่อง "ยังไม่มีบิล" พร้อมปุ่มไปดูประวัติบนเว็บจันทรา
     *
     * ส่งด้วย reply ก่อนเสมอ (ฟรี) — ตกไป push เฉพาะเมื่อ reply ไม่ได้ เหมือนเส้นเดิม
     *
     * @return bool true = ส่งถึงลูกค้าแล้ว · false = ไม่มีลิงก์/ส่งไม่ได้ ให้ caller ส่งแบบเดิม
     */
    protected function sendLineMyBillsEmptyWithWebButton(LineFortuneService $lineService, string $userId, string $message, ?string $replyToken, ?string $webHistoryUrl): bool
    {
        if (empty($webHistoryUrl)) {
            return false;
        }

        try {
            $bubble = $lineService->buildMyBillsEmptyFlexMessage($message, $webHistoryUrl);
            // ลิงก์ใช้ไม่ได้ → ไม่มี footer → ไม่มีอะไรดีกว่าข้อความเดิม
            if (empty($bubble['footer'])) {
                return false;
            }

            return $lineService->sendMessagesWithReplyFallback(
                $userId,
                [$lineService->buildFlexObject($bubble, mb_substr($message, 0, 300))],
                $replyToken
            );
        } catch (\Throwable $e) {
            \Log::warning('LINE my_bills_empty: Flex ปุ่มเว็บล้มเหลว — fallback text', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 📚 (2026-11-15) Facebook: การ์ดปุ่มไปดูประวัติคำทำนายบนเว็บจันทรา
     *
     * ⚠️ ข้อความ/ป้ายปุ่มห้ามมีคำเรื่องเงิน (คำสั่งดูบิล, ราคา) — ด่าน FB web-only จะบล็อกทั้งการ์ด
     *
     * @param  mixed  $fbService  FacebookWebhookService
     * @param  string|null  $message  ข้อความหลักที่จะขึ้นบนการ์ด · null = ใช้คำอธิบายสั้นอย่างเดียว
     * @return bool true = ส่งการ์ดสำเร็จ
     */
    protected function sendFacebookWebHistoryButton($fbService, string $userId, ?string $webHistoryUrl, ?string $message = null, array $extra = []): bool
    {
        if (empty($webHistoryUrl) || ! preg_match('#^https?://#i', $webHistoryUrl)) {
            return false;
        }

        $hint = '🌙 ถ้าเคยดูดวงบนเว็บจันทรา รายการฝั่งเว็บดูได้ที่ปุ่มด้านล่างค่ะ';
        $text = $message !== null && trim($message) !== '' ? trim($message)."\n\n".$hint : $hint;

        try {
            return (bool) $fbService->sendButtonTemplate($userId, [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'button',
                        // Facebook จำกัดข้อความการ์ดปุ่ม 640 ตัว
                        'text' => mb_substr($text, 0, 640),
                        'buttons' => [
                            ['type' => 'web_url', 'title' => '🌙 ประวัติบนเว็บ', 'url' => $webHistoryUrl],
                        ],
                    ],
                ],
            ], $extra);
        } catch (\Throwable $e) {
            \Log::warning('FB my_bills: การ์ดปุ่มเว็บล้มเหลว (non-blocking)', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function sendLineMessageWithQuickReply(LineFortuneService $lineService, string $userId, string $message, ?string $replyToken, array $quickReplies): bool
    {
        // 🧹 (2026-06-01, user) เอาปุ่ม generic "ดูดวง" (เริ่มบิลใหม่) ออกจากทุกกล่อง LINE ยกเว้น welcome
        //   user: "ปุ่มดูดวงในกล่องที่ไม่เกี่ยวกับ welcome มันสับสน" — ลูกค้ากดทับ flow (เช่นตอนจะส่งสลิป → เปิดบิลใหม่)
        //   • กล่อง welcome = Flex แยก (buildWelcomeFlexMessage) ไม่ผ่าน method นี้ → ปุ่ม welcome อยู่ครบ
        //   • ปุ่ม "ราคา/แพคเกจ" (label มี ฿/บาท/ตัวเลข = ปุ่มจ่ายเงินจริง) เก็บไว้ — ลบแล้วซื้อไม่ได้
        $quickReplies = $this->stripFortuneStartQuickReplies($quickReplies);

        // สร้าง Quick Reply items
        $quickReplyItems = [];
        foreach ($quickReplies as $reply) {
            $quickReplyItems[] = [
                'type' => 'action',
                'action' => [
                    'type' => 'message',
                    'label' => $reply['label'] ?? $reply,
                    'text' => $reply['text'] ?? $reply,
                ],
            ];
        }

        // ⚠️ ถ้ากรองแล้วไม่เหลือปุ่ม → ส่ง text เปล่า (LINE API ห้าม quickReply.items ว่าง)
        if (empty($quickReplyItems)) {
            return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
        }

        $textMessage = [
            'type' => 'text',
            'text' => $message,
            'quickReply' => ['items' => $quickReplyItems],
        ];

        // ลอง replyMessage ก่อน (เร็วกว่า + ฟรี)
        if ($replyToken) {
            $result = $lineService->replyMessage($replyToken, [$textMessage]);
            if ($result) {
                return true;
            }
        }

        // Fallback: pushMessage พร้อม quick replies (ที่กรองแล้ว)
        return $lineService->sendMessage($userId, $message, [
            'quick_replies' => $quickReplies,
        ]);
    }

    /**
     * 🧹 (2026-06-01) กรองปุ่ม quick reply "ดูดวง" แบบ generic (เริ่มบิลใหม่) ออกจากกล่อง LINE
     *   เก็บไว้: ปุ่มที่มีราคา (label มี ฿/บาท/ตัวเลข = ปุ่มซื้อจริง) + ปุ่มอื่นที่ไม่ใช่ดูดวง (คุยกับแม่หมอ/อ่านคำทำนาย ฯลฯ)
     *   welcome เป็น Flex แยก ไม่ผ่านที่นี่ → ปุ่ม welcome ไม่ถูกแตะ
     *
     * @param  array  $quickReplies  รายการปุ่ม (['label'=>..,'text'=>..] หรือ string)
     * @return array ปุ่มที่กรองแล้ว
     */
    protected function stripFortuneStartQuickReplies(array $quickReplies): array
    {
        return array_values(array_filter($quickReplies, function ($r) {
            $label = is_array($r) ? (string) ($r['label'] ?? '') : (string) $r;
            $payload = is_array($r) ? (string) ($r['payload'] ?? '') : '';

            // 🌙 (2026-08-21) ปุ่มเลนดวงฟรีรายวัน — ไม่ใช่ "ดูดวง generic" ห้ามลบ
            //   ป้าย "🔮 ดูดวงวันนี้เลย" (DAILY_SHOW_MINE) มีคำว่า "ดูดวง" และไม่มีตัวเลข
            //   ⇒ เข้าเงื่อนไขข้างล่างเป๊ะ ๆ แล้วโดนลบทิ้งเงียบ ๆ ทั้งที่มันคือ "ปุ่มรับของฟรี"
            //   ไม่ใช่ปุ่มเปิดบิลใหม่ที่กฎนี้ตั้งใจกัน (ดูเหตุผลของกฎที่ sendLineMessageWithQuickReply)
            //   ⚠️ whitelist ด้วย **payload** ไม่ใช่ป้าย — ป้ายถูกแอดมิน/เจ้าของแก้มาแล้วหลายรอบ
            if ($payload !== '' && str_starts_with($payload, 'DAILY_')) {
                return true;
            }

            $isFortuneStart = mb_strpos($label, 'ดูดวง') !== false;
            $hasPrice = preg_match('/[0-9฿]|บาท/u', $label) === 1;

            // ลบเฉพาะปุ่ม "ดูดวง" ที่ไม่มีราคา (generic start) — ที่เหลือเก็บหมด
            return ! ($isFortuneStart && ! $hasPrice);
        }));
    }

    /**
     * ส่ง LINE Quick Reply แบบ priority (ข้าม Gatekeeper)
     *
     * ใช้สำหรับแจ้งเตือนสำคัญหลังชำระเงิน เช่น "คำทำนายพร้อมแล้ว"
     * ✅ ลอง replyMessage ก่อน (ฟรี) → fallback pushMessagePriority (ข้าม Gatekeeper)
     */
    protected function sendLinePriorityQuickReply(LineFortuneService $lineService, string $userId, string $message, ?string $replyToken, array $quickReplies): bool
    {
        // สร้าง Quick Reply items
        $quickReplyItems = [];
        foreach ($quickReplies as $reply) {
            $quickReplyItems[] = [
                'type' => 'action',
                'action' => [
                    'type' => 'message',
                    'label' => $reply['label'] ?? $reply,
                    'text' => $reply['text'] ?? $reply,
                ],
            ];
        }

        $textMessage = [
            'type' => 'text',
            'text' => $message,
            'quickReply' => ['items' => $quickReplyItems],
        ];

        // ลอง replyMessage ก่อน (ฟรี)
        if ($replyToken) {
            $result = $lineService->replyMessage($replyToken, [$textMessage]);
            if ($result) {
                return true;
            }
        }

        // ✅ Fallback: pushMessagePriority (ข้าม Gatekeeper — ลูกค้าจ่ายเงินแล้ว ต้องส่งให้ได้)
        Log::info('LINE sendLinePriorityQuickReply: ใช้ priority push แจ้งคำทำนายพร้อม', [
            'user_id' => $userId,
        ]);

        return $lineService->sendMessagePriority($userId, $message, [
            'quick_replies' => $quickReplies,
        ]);
    }

    /**
     * ส่ง LINE Flex แจ้ง "คำทำนายพร้อมแล้ว" (fortune_ready_notification)
     *
     * ✅ ใช้ Flex Message สวยงาม (สีม่วง+ทอง) แทน text ธรรมดา
     * ✅ มีปุ่ม "อ่านคำทำนาย" กดได้ทันที (เหมือน Facebook Button Template)
     * ✅ ใช้ priority push (ข้าม Gatekeeper) เพราะลูกค้าจ่ายเงินแล้ว
     * ✅ Fallback เป็น text ถ้า Flex ล้มเหลว
     */
    protected function sendLineFortuneReadyNotification(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $reading = $result['reading'] ?? null;
        $userName = $reading?->facebook_user_name ?? 'คุณ';
        $billRef = $reading?->bill_reference;
        $message = $result['message'] ?? '';

        try {
            // ✅ สร้าง Flex Message สวยงาม
            $flex = $lineService->buildFortuneReadyFlexMessage($userName, $billRef);

            // ลอง replyToken ก่อน (ฟรี + เร็ว)
            $sent = false;
            if ($replyToken) {
                $sent = $lineService->replyWithFlex($replyToken, $flex, '🔮 คำทำนายพร้อมแล้ว!');
            }

            // Fallback: pushMessagePriority (ข้าม Gatekeeper — ลูกค้าจ่ายเงินแล้ว)
            if (! $sent) {
                $sent = $lineService->sendRichMessagePriority($userId, [
                    'alt_text' => '🔮 คำทำนายเชิงลึกพร้อมแล้ว! กดอ่านได้เลยค่ะ',
                    'contents' => $flex,
                ]);
            }

            if ($sent) {
                Log::info('LINE sendLineFortuneReadyNotification: ส่ง Flex สำเร็จ', [
                    'user_id' => $userId,
                    'reading_id' => $reading?->id,
                    'used_reply' => empty($replyToken) ? false : $sent,
                ]);

                return true;
            }
        } catch (\Exception $flexErr) {
            Log::warning('LINE sendLineFortuneReadyNotification: Flex ล้มเหลว → fallback text', [
                'user_id' => $userId,
                'error' => $flexErr->getMessage(),
            ]);
        }

        // ✅ Fallback: ส่งเป็น text + quick replies (ถ้า Flex ล้มเหลว)
        Log::info('LINE sendLineFortuneReadyNotification: fallback text+quick_replies', [
            'user_id' => $userId,
        ]);

        return $lineService->sendMessagePriority($userId, $message ?: "🔮✨ คุณ{$userName}คะ คำทำนายพร้อมแล้วค่ะ!\n\nกดปุ่ม 'อ่านคำทำนาย' ด้านล่างเลยค่ะ ✨", [
            'quick_replies' => [
                ['label' => '📖 อ่านคำทำนาย', 'text' => 'อ่านคำทำนาย'],
                ['label' => '⏰ ไว้ดูทีหลัง', 'text' => 'ไว้ดูทีหลัง'],
            ],
        ]);
    }

    /**
     * ⭐ (2026-06-17) ชวนรีวิวเพจ Facebook — ส่ง bubble ปุ่มถัดจากข้อความปิด session (Facebook)
     *
     * เรียกหลังส่งข้อความสรุป VIP / หมดเวลาทำนาย — ส่งเฉพาะเมื่อ $result['review_invite'] มีค่า
     * non-blocking: รีวิวพังห้ามกระทบข้อความคำทำนายที่ส่งไปแล้ว
     *
     * @param  array  $extra  forward from_admin/message_tag (cron ส่งนอก 24 ชม. ผ่าน POST_PURCHASE_UPDATE)
     */
    protected function sendReviewInviteFacebook(FortuneMessengerSender $fbService, string $userId, array $result, array $extra = []): void
    {
        $invite = $result['review_invite'] ?? null;
        if (empty($invite) || empty($invite['url'])) {
            return;
        }

        try {
            $title = mb_substr((string) ($invite['button_title'] ?? '⭐ เขียนรีวิว'), 0, 20);
            $text = mb_substr((string) ($invite['text'] ?? ''), 0, 600);

            $template = [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'button',
                        'text' => $text !== '' ? $text : '🌟 ฝากรีวิวให้แม่หมอด้วยนะคะ 🙏',
                        'buttons' => [
                            [
                                'type' => 'web_url',
                                'title' => $title,
                                'url' => $invite['url'],
                            ],
                        ],
                    ],
                ],
            ];

            // 🛡️ (2026-06-20) FB เลิกแท็ก POST_PURCHASE_UPDATE (subcode 1893061) → button template ที่ถูก
            //   บังคับ MESSAGE_TAG ถูกปฏิเสธ (FTU-260620-E3172 รีวิวไม่ขึ้น). timeout/finale ยิงภายใน ~2 ชม.
            //   หลังจ่าย = อยู่ใน 24 ชม.เสมอ → ตัด message_tag ทิ้งให้ sendButtonTemplate ลอง RESPONSE ก่อน
            //   (ข้อความปิด text ส่งผ่าน RESPONSE สำเร็จอยู่แล้ว — ปุ่มรีวิวจะตามได้เช่นกัน)
            $inviteExtra = $extra;
            unset($inviteExtra['message_tag']);

            usleep(500000); // 0.5s — ส่งต่อจากข้อความปิด (กัน rate limit)
            $fbService->sendButtonTemplate($userId, $template, $inviteExtra);
        } catch (\Throwable $e) {
            Log::warning('Review invite FB send fail (non-blocking)', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ⭐ (2026-06-17) ชวนรีวิวเพจ Facebook — push Flex bubble ปุ่มถัดจากข้อความปิด session (LINE)
     *
     * non-blocking — ส่งเฉพาะเมื่อ $result['review_invite'] มีค่า
     */
    protected function sendReviewInviteLine(LineFortuneService $lineService, string $userId, array $result): void
    {
        $invite = $result['review_invite'] ?? null;
        if (empty($invite) || empty($invite['url'])) {
            return;
        }

        // 💸 (2026-08-26) กล่องชวนรีวิว = push ที่ไม่วิกฤต — โควต้าใกล้หมดให้ข้าม
        //   เก็บโควต้าที่เหลือไว้ส่งคำทำนายของลูกค้าที่จ่ายเงินแล้ว
        if (! $lineService->canSpendNonCriticalPush()) {
            return;
        }

        try {
            $lineService->sendRichMessage($userId, [
                'alt_text' => '⭐ ฝากรีวิวให้แม่หมอด้วยนะคะ',
                'contents' => $this->buildLineReviewInviteFlex($invite),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Review invite LINE send fail (non-blocking)', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 🛒 (2026-08-23) เสนอสินค้าเสริมดวงต่อท้าย "หลังคำทำนายถึงมือลูกค้าแล้ว"
     *
     * เรียกจากจุดจบของบริการ 4 จุด (Celtic 99 / Deep 39 × FB / LINE)
     * วางไว้ตำแหน่งเดียวกับกล่องชวนรีวิว = ตำแหน่งที่พิสูจน์แล้วว่า "บทสรุปส่งไปแล้วจริง"
     *
     * 🚨 ห้ามย้ายไปเรียกใน `endCelticSession()` เด็ดขาด
     *    เมธอดนั้นแค่ **คืน payload** — ข้อความยังไม่ถูกส่ง ChannelManager ส่งทีหลัง
     *    ⇒ เรียกที่นั่น = การ์ดขายของถึงลูกค้า **ก่อน** คำทำนาย
     *      (กฎเหล็กของระบบ: ห้ามแทรกอะไรก่อนคำทำนายถึงมือลูกค้า)
     *
     * non-blocking ทุกกรณี — ขายของพังห้ามทำให้คำทำนายพัง
     *
     * @param  array<string,mixed>  $result  payload จาก conversation service
     * @param  string  $trigger  FortuneProductOffer::TRIGGER_*
     */
    /**
     * 🕐 (2026-08-23) เสนอสินค้า "ทีหลัง" ไม่ใช่ต่อท้ายทันที — ใช้กับสายดวงฟรีรายวัน
     *
     * เจตนา (owner): "การส่งสินค้าให้กับคนที่รับดวงรายวันไป ให้ส่งห่างกัน 1 ชม."
     * เดิมการ์ดตามติดกล่องดวงฟรีทันที = ลูกค้าอ่านดวงยังไม่ทันจบก็เจอของขายจ่อ
     *
     * ระยะห่างตั้งได้ที่ `fortune_mu_offer_daily_free_delay_minutes` (default 60)
     * ตั้ง 0 = ส่งทันทีแบบเดิม
     *
     * งานหน่วงอยู่บน redis DB 0 (queue) ส่วน `cache:clear` ตอน deploy ล้าง DB 1 (cache)
     * ⇒ deploy ระหว่างที่งานรออยู่ ไม่ทำให้การ์ดหาย
     *
     * @param  array<string,mixed>  $result  payload จาก conversation service
     */
    /**
     * 💬 (2026-08-28) ผ่าคำทำนายเป็นกล่อง ๆ ถ้าช่องทางนี้เปิดใช้อยู่
     *
     * แยกสวิตช์ FB/LINE เพราะต้นทุนคนละเรื่องกันคนละโลก:
     *   FB   — ส่งกี่กล่องก็ได้ ไม่มีโควตารายเดือน
     *   LINE — นับโควตา **ต่อ message object** แพลนนี้ 300 push/เดือน
     *          (26 ส.ค. หมดเกลี้ยงจนบอทเงียบทั้งช่องทาง) ⇒ default ปิด รอเจ้าของอัปแพลน
     *
     * @return array<int, string> [] = ไม่ต้องผ่า (ปิดอยู่ / ผ่าไม่ได้ / สั้นอยู่แล้ว)
     */
    protected function bubblesFor(string $platform, string $userId, string $message): array
    {
        $switch = $platform === 'line'
            ? ($this->settings->fortune_chat_bubbles_line ?? false)
            : ($this->settings->fortune_chat_bubbles_fb ?? true);

        if (empty($switch)) {
            return [];
        }

        try {
            return app(\App\Services\Fortune\FortuneBubbleSplitter::class)->split(
                $message,
                (int) ($this->settings->fortune_chat_bubble_max ?? 4)
            );
        } catch (\Throwable $e) {
            // ผ่าไม่ได้ = ส่งทั้งก้อนเหมือนเดิม ห้ามทำให้คำทำนายหาย
            Log::warning('💬 Bubble: ผ่าข้อความล้มเหลว — ส่งกล่องเดียวเหมือนเดิม', [
                'platform' => $platform,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * ✦ (2026-09-13) แต่งหัวข้อคำทำนายสำหรับ Messenger — ดู FortuneMessengerFormatter
     *
     * สวิตช์หลังบ้าน `fortune_messenger_format_fb` (default เปิด) · แต่งไม่ได้ = ส่งต้นฉบับ ห้ามทำคำทำนายหาย
     *
     * ✈️ Telegram ใช้ตัวเรนเดอร์นี้ร่วม → ได้หน้าตาเดียวกันโดยตั้งใจ (ข้อความล้วน อ่านดีบนฟอนต์มือถือเหมือนกัน)
     *    จงใจไม่เปิด parse_mode (HTML/MarkdownV2) ของ Telegram: ข้อความจาก AI มีอักขระพิเศษได้ทุกเมื่อ
     *    หลบไม่ครบตัวเดียว = Telegram ปฏิเสธทั้งข้อความ (คำทำนายที่จ่ายแล้วหาย) — สวิตช์นี้คุมทั้ง FB และ Telegram
     */
    protected function formatForMessenger(string $message): string
    {
        if (! ($this->settings->fortune_messenger_format_fb ?? true)) {
            return $message;
        }

        try {
            return app(\App\Services\Fortune\FortuneMessengerFormatter::class)->format($message);
        } catch (\Throwable $e) {
            Log::warning('✦ Messenger: แต่งหัวข้อคำทำนายล้มเหลว — ส่งต้นฉบับ', [
                'error' => $e->getMessage(),
            ]);

            return $message;
        }
    }

    /** ระยะห่างระหว่างกล่อง (วินาที) — สุ่มในกรอบที่แอดมินตั้ง */
    protected function bubbleGap(): array
    {
        $min = max(1, (int) ($this->settings->fortune_chat_bubble_gap_min ?? 5));
        $max = max($min, (int) ($this->settings->fortune_chat_bubble_gap_max ?? 10));

        return [$min, $max];
    }

    /**
     * 💬 (2026-08-28) ส่งคำทำนายเป็น "หลายกล่อง" เว้นระยะเหมือนคนพิมพ์ — Facebook
     *
     * เจ้าของสั่ง: "แยกกล่องบับเบิ้ลตอบ อย่าตอบยาว ๆ ค่อย ๆ ส่งห่างกันอย่างน้อย 5-10 วินาที"
     *
     * 🔑 **กล่องแรกส่งแบบ sync ตรงนี้เสมอ** ไม่ยกไปคิว เพราะค่าที่คืนไปคือตัวตัดสิน
     *    `markDelivered()` / log CRITICAL / cron redeliver ของสายที่จ่ายเงินแล้ว
     *    ยกกล่องแรกขึ้นคิว = ผู้เรียกได้ true ทั้งที่ยังไม่มีอะไรถึงลูกค้าเลย ⇒ ตาข่ายพัง
     *
     * กล่อง 2..N ขึ้นคิวแบบต่อกันเป็นลูกโซ่ (ดูเหตุผลเรื่องลำดับใน SendFortuneBubbleJob)
     *
     * ⚠️ ปิดสวิตช์ / ผ่าได้กล่องเดียว / คิวใช้ไม่ได้ → พฤติกรรมเหมือนเดิมทุกประการ
     *
     * @param  string  $message  คำทำนายเต็ม
     * @param  string|null  $tailMessage  กล่องปิดท้าย (เช่น กล่องคำถามแนะนำ) ส่งหลังบับเบิ้ลหมด
     * @param  array<int, array<string, mixed>>  $tailQuickReplies  ปุ่มของกล่องปิดท้าย
     * @return bool ผลของ **กล่องแรก** เท่านั้น (คงความหมายเดิมของผู้เรียก)
     */
    protected function sendFacebookBubbles(
        FortuneMessengerSender $fbService,
        string $userId,
        string $message,
        array $extra = [],
        ?string $tailMessage = null,
        array $tailQuickReplies = [],
        ?int $readingId = null,
    ): bool {
        // ✦ (2026-09-13) แต่งหัวข้อคำทำนายแบบ "【 หัวข้อ 】 + เส้นคั่นสั้น" — FB เท่านั้น
        //    จุดนี้อยู่หลังด่านตรวจทุกตัว + หลังบันทึกแชทหลังบ้าน (sendResponse เก็บต้นฉบับไว้แล้ว)
        //    ⇒ ด่านที่นับอีโมจิหัวข้อไม่เห็นการแต่ง · ไม่มีหัวข้อ = ต้นฉบับทุกตัวอักษร · ปิดได้ที่หลังบ้าน
        $message = $this->formatForMessenger($message);

        $bubbles = $this->bubblesFor($fbService->getPlatformName(), $userId, $message);

        // เส้นคั่นที่ตัวผ่ากล่องปล่อยไว้ขอบกล่อง = ซ้ำกับขอบกล่องแชทเอง → ตัดทิ้ง (ตัดแล้วเหลือกล่องเดียวก็ไปเส้นเดิม)
        if ($bubbles !== [] && str_contains($message, \App\Services\Fortune\FortuneMessengerFormatter::DIVIDER)) {
            $bubbles = app(\App\Services\Fortune\FortuneMessengerFormatter::class)->trimBubbleEdges($bubbles);
        }

        // ผ่าไม่ได้/ปิดอยู่/ได้กล่องเดียว → เส้นเดิมทั้งดุ้น (รวมกล่องปิดท้าย)
        if (count($bubbles) < 2) {
            $ok = $fbService->sendQuickReplies($userId, $message, [], $extra);

            if (! $ok) {
                usleep(800000); // 0.8s แล้ว retry 1 ครั้ง — กัน transient FB blip (ท่าเดิมของสาย Celtic)
                $ok = $fbService->sendQuickReplies($userId, $message, [], $extra);
            }

            if ($ok && $tailMessage !== null && trim($tailMessage) !== '') {
                try {
                    $fbService->sendQuickReplies($userId, $tailMessage, $tailQuickReplies, $extra);
                } catch (\Throwable $e) {
                    Log::debug('💬 Bubble: กล่องปิดท้ายล้ม (ไม่บล็อก)', ['error' => $e->getMessage()]);
                }
            }

            return $ok;
        }

        $first = array_shift($bubbles);

        // 🔍 (2026-08-28 จับผี) ที่นี่เรียก sendMessage ตรง ๆ **ไม่ใช่** sendQuickReplies([])
        //   เพราะ sendQuickReplies ประกอบ options ให้ใหม่เป็นชุดตายตัว (messaging_type /
        //   message_tag / no_default_qr / from_admin) แล้ว **ทิ้ง allow_duplicate**
        //   ⇒ ส่งธงไปก็ไม่มีผล ตัวกันทักทายซ้ำยังกลืนกล่องกลางคำทำนายได้อยู่
        //   (เส้นกล่องเดียวด้านบนยังใช้ sendQuickReplies เหมือนเดิมเป๊ะ — ห้ามเปลี่ยนพฤติกรรมเดิม)
        $bubbleOptions = [
            'messaging_type' => $extra['messaging_type'] ?? 'RESPONSE',
            'message_tag' => $extra['message_tag'] ?? null,
            'from_admin' => $extra['from_admin'] ?? false,
            'no_default_qr' => true,
            'allow_duplicate' => true,
        ];

        $ok = $fbService->sendMessage($userId, $first, $bubbleOptions);

        if (! $ok) {
            usleep(800000);
            $ok = $fbService->sendMessage($userId, $first, $bubbleOptions);
        }

        if (! $ok) {
            // กล่องแรกไม่ถึง = อย่าเพิ่งปล่อยกล่องที่เหลือตามไป (ลูกค้าจะได้คำทำนายท่อนกลางลอย ๆ)
            // คืน false ให้ผู้เรียกจัดการตามเส้นเดิม (log CRITICAL + cron redeliver)
            return false;
        }

        [$gapMin, $gapMax] = $this->bubbleGap();

        // 🛟 จดกล่องที่เหลือลง MySQL **ก่อน** ขึ้นคิว — ถ้า worker ตายหลังจากนี้
        //   cron `fortune:bubble-recover` จะเห็นและเทที่เหลือให้เอง
        //   (กล่องแรกถึงลูกค้าแล้ว + markDelivered ทำงานแล้ว ⇒ redeliver เดิมมองว่าครบ)
        \App\Jobs\SendFortuneBubbleJob::rememberPending(
            $readingId,
            $fbService->getPlatformName(),
            $userId,
            $bubbles,
            $tailMessage,
            $tailQuickReplies,
        );

        try {
            \App\Jobs\SendFortuneBubbleJob::dispatch(
                $fbService->getPlatformName(),
                $userId,
                $bubbles,
                $tailMessage,
                $tailQuickReplies,
                $gapMin,
                $gapMax,
                $readingId,
            )->delay(now()->addSeconds(random_int($gapMin, $gapMax)));
        } catch (\Throwable $e) {
            // 🛟 คิวใช้ไม่ได้ → เทที่เหลือทันทีเป็นกล่องเดียว ดีกว่าลูกค้าได้คำทำนายครึ่งเดียว
            Log::critical('💬 Bubble: ขึ้นคิวไม่ได้ — ส่งที่เหลือรวดเดียว', [
                'user_id' => $userId,
                'reading_id' => $readingId,
                'error' => $e->getMessage(),
            ]);

            try {
                $rest = trim(implode("\n\n", $bubbles));

                if ($rest !== '') {
                    $fbService->sendMessage($userId, $rest, $bubbleOptions);
                }

                if ($tailMessage !== null && trim($tailMessage) !== '') {
                    $fbService->sendQuickReplies($userId, $tailMessage, $tailQuickReplies, $extra);
                }

                // เทออกไปหมดแล้ว → ล้างธง กัน cron กู้ส่งซ้ำ
                \App\Jobs\SendFortuneBubbleJob::clearPending($readingId);
            } catch (\Throwable $inner) {
                Log::critical('💬 Bubble: ตาข่ายสำรองล้มด้วย — คำทำนายไปไม่ครบ', [
                    'user_id' => $userId,
                    'reading_id' => $readingId,
                    'error' => $inner->getMessage(),
                ]);
            }
        }

        return true;
    }

    /**
     * 💬 (2026-08-28) ส่งคำทำนายเป็นหลายกล่องฝั่ง LINE
     *
     * 🚨 **default ปิด** (`fortune_chat_bubbles_line`) — เปิดแล้วกินโควตาแรง
     *   กล่องแรกใช้ replyToken = **ฟรี ไม่นับโควตา**
     *   กล่อง 2..N ไม่มี replyToken แล้ว (ใช้ได้ครั้งเดียว + หมดอายุ ~1 นาที)
     *   ⇒ ต้อง push ซึ่งนับโควตาใบละ 1 · ผ่า 3 กล่อง = จ่ายเพิ่ม 2 ต่อ 1 คำตอบ
     *   แพลนปัจจุบัน 300/เดือน และเคยหมดจนบอทเงียบทั้งช่องทางมาแล้ว (2026-08-26)
     *
     * @return bool ผลของ **กล่องแรก** เท่านั้น (คงความหมายเดิมของผู้เรียก)
     */
    protected function sendLineBubbles(
        LineFortuneService $lineService,
        string $userId,
        string $message,
        ?string $replyToken = null,
        ?int $readingId = null,
    ): bool {
        $bubbles = $this->bubblesFor('line', $userId, $message);

        if (count($bubbles) < 2) {
            return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
        }

        $first = array_shift($bubbles);

        // กล่องแรกยังใช้ reply token ตามเดิม → ฟรี และเร็วที่สุด
        $ok = $lineService->sendMessageWithReplyFallback($userId, $first, $replyToken);

        if (! $ok) {
            // กล่องแรกไม่ถึง = อย่าปล่อยกล่องที่เหลือตามไป (ลูกค้าจะได้ท่อนกลางลอย ๆ)
            return false;
        }

        [$gapMin, $gapMax] = $this->bubbleGap();

        // 🛟 จดกล่องที่เหลือลง MySQL ก่อนขึ้นคิว (เหตุผลเดียวกับฝั่ง FB)
        \App\Jobs\SendFortuneBubbleJob::rememberPending($readingId, 'line', $userId, $bubbles);

        try {
            \App\Jobs\SendFortuneBubbleJob::dispatch(
                'line',
                $userId,
                $bubbles,
                null,
                [],
                $gapMin,
                $gapMax,
                $readingId,
            )->delay(now()->addSeconds(random_int($gapMin, $gapMax)));
        } catch (\Throwable $e) {
            Log::critical('💬 Bubble LINE: ขึ้นคิวไม่ได้ — ส่งที่เหลือรวดเดียว', [
                'user_id' => $userId,
                'reading_id' => $readingId,
                'error' => $e->getMessage(),
            ]);

            try {
                $rest = trim(implode("\n\n", $bubbles));

                if ($rest !== '') {
                    $lineService->sendMessage($userId, $rest);
                }

                \App\Jobs\SendFortuneBubbleJob::clearPending($readingId);
            } catch (\Throwable $inner) {
                Log::critical('💬 Bubble LINE: ตาข่ายสำรองล้มด้วย — คำทำนายไปไม่ครบ', [
                    'user_id' => $userId,
                    'reading_id' => $readingId,
                    'error' => $inner->getMessage(),
                ]);
            }
        }

        return true;
    }

    protected function offerProductsLater(string $platform, string $userId, array $result): void
    {
        if (! empty($result['is_lingering'])) {
            return;
        }

        try {
            $reading = $result['reading'] ?? null;

            // ระยะหน่วง + ด่านเปิด/ปิด อยู่ใน service ที่เดียว (ตั้งได้จากหน้าแอดมิน)
            app(\App\Services\Fortune\FortuneMuOfferService::class)->send(
                $platform,
                $userId,
                \App\Models\FortuneProductOffer::TRIGGER_DAILY_FREE,
                $reading instanceof \App\Models\FortuneReading ? $reading : null
            );
        } catch (\Throwable $e) {
            Log::warning('MuOffer: ตั้งงานเสนอสินค้าแบบหน่วงเวลาไม่สำเร็จ (ไม่กระทบดวงฟรี)', [
                'platform' => $platform,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function offerProductsAfterReading(string $platform, string $userId, array $result, string $trigger): void
    {
        // 🛡️ linger = Pro Session ยังเหลือเวลา ลูกค้ายังคุยต่อได้ = ยังไม่ใช่จุดจบจริง
        if (! empty($result['is_lingering'])) {
            return;
        }

        // 💸 (2026-08-26) การ์ดขายของ = push ที่ไม่วิกฤต — โควต้า LINE ใกล้หมดให้ข้าม
        //   (2026-08-27) ย้ายด่านนี้เข้า FortuneMuOfferService::canOffer() แล้ว
        //   เพื่อให้ครอบทุกจุดยิง และให้เช็คตอน "ส่งจริง" ไม่ใช่ตอนเข้าคิว
        try {
            $reading = $result['reading'] ?? null;

            app(\App\Services\Fortune\FortuneMuOfferService::class)->send(
                $platform,
                $userId,
                $trigger,
                $reading instanceof \App\Models\FortuneReading ? $reading : null
            );
        } catch (\Throwable $e) {
            Log::warning('MuOffer: เสนอสินค้าท้ายคำทำนายล้มเหลว (ไม่กระทบคำทำนาย)', [
                'platform' => $platform,
                'user_id' => $userId,
                'trigger' => $trigger,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 🌟 (2026-07-25) สร้าง Flex bubble ชวนรีวิว — แยกออกมาให้รวมกับกล่องอื่นได้ (ประหยัด push)
     *
     * @param  array  $invite  ['url', 'text', 'button_title']
     */
    protected function buildLineReviewInviteFlex(array $invite): array
    {
        $primaryColor = $this->settings->getLineFlexPrimaryColor();
        $text = mb_substr((string) ($invite['text'] ?? ''), 0, 1000);
        $label = mb_substr((string) ($invite['button_title'] ?? '⭐ เขียนรีวิว'), 0, 20);

        return [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'md',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $text !== '' ? $text : '🌟 ฝากรีวิวให้แม่หมอด้วยนะคะ 🙏',
                        'wrap' => true,
                        'size' => 'sm',
                        'color' => '#333333',
                    ],
                ],
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'sm',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'height' => 'sm',
                        'action' => [
                            'type' => 'uri',
                            'label' => $label,
                            'uri' => $invite['url'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * ส่ง LINE Flex Message พร้อมปุ่มลิงก์ (URI action)
     *
     * สำหรับ downline_info, earnings_info — แสดงข้อความ + ปุ่มกดไปเว็บ
     */
    protected function sendLineButtonLinkResponse(LineFortuneService $lineService, string $userId, string $message, array $result, ?string $replyToken = null): bool
    {
        $buttons = $result['buttons'] ?? [];
        $brandName = $this->settings->getFortuneBrandName();
        $primaryColor = $this->settings->getLineFlexPrimaryColor();

        // สร้าง Flex buttons
        $flexButtons = [];
        foreach ($buttons as $btn) {
            $flexButtons[] = [
                'type' => 'button',
                'style' => 'primary',
                'color' => $primaryColor,
                'height' => 'sm',
                'margin' => 'sm',
                'action' => [
                    'type' => 'uri',
                    'label' => mb_substr($btn['label'], 0, 20),
                    'uri' => $btn['url'],
                ],
            ];
        }

        $flex = [
            'type' => 'bubble',
            'styles' => [
                'header' => ['backgroundColor' => $primaryColor],
            ],
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $brandName,
                        'color' => '#FFFFFF',
                        'size' => 'sm',
                        'weight' => 'bold',
                    ],
                ],
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $message,
                        'wrap' => true,
                        'size' => 'sm',
                        'color' => '#333333',
                    ],
                ],
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'sm',
                'contents' => $flexButtons,
            ],
        ];

        $altText = mb_substr($message, 0, 100);

        // ✅ ใช้ replyMessage เท่านั้น — ไม่ push (ประหยัดโควต้า)
        // เป็นการตอบ user message → replyToken ควรใช้ได้เสมอ
        if ($replyToken) {
            $sent = $lineService->replyWithFlex($replyToken, $flex, $altText);
            if ($sent) {
                return true;
            }
            $replyToken = null; // ✅ token อาจถูกใช้แล้ว ห้ามใช้ซ้ำ
        }

        // Fallback: ส่ง text ธรรมดา (push เพราะ replyToken ใช้แล้วหรือไม่มี)
        return $lineService->sendMessage($userId, $message);
    }

    /**
     * ส่ง Facebook Button Template พร้อมปุ่มลิงก์ (web_url)
     *
     * สำหรับ downline_info, earnings_info — แสดงข้อความ + ปุ่มกดไปเว็บ
     */
    protected function sendFacebookButtonLinkResponse(FortuneMessengerSender $fbService, string $userId, string $message, array $result): bool
    {
        $buttons = $result['buttons'] ?? [];

        if (empty($buttons)) {
            return $fbService->sendMessage($userId, $message);
        }

        // สร้าง Facebook web_url buttons (สูงสุด 3 ปุ่ม)
        $fbButtons = [];
        foreach (array_slice($buttons, 0, 3) as $btn) {
            $fbButtons[] = [
                'type' => 'web_url',
                'url' => $btn['url'],
                'title' => mb_substr($btn['label'], 0, 20),
            ];
        }

        // ส่ง Button Template
        //
        // 🐛 (2026-08-19) เดิมเรียกผิด signature — กล่องปุ่มลิงก์เลยไม่เคยออกเลยสักครั้ง
        //    `sendButtonTemplate(string $recipientId, array $templatePayload, array $options = [])`
        //    ของเดิมส่ง `(userId, mb_substr($message,...), $fbButtons)` คือ
        //      - arg 2 เป็น **string** ทั้งที่ประกาศ `array` → TypeError ทุกครั้งที่เรียก
        //      - arg 3 ($fbButtons) ตกไปเข้า $options → **ปุ่มถูกทิ้งทั้งชุด**
        //    ซ้ำร้าย catch เดิมจับ \Exception ซึ่ง **ไม่จับ TypeError** (เป็น \Error)
        //    ⇒ ลูกค้าไม่ได้กล่อง ไม่ได้ปุ่ม และ log ก็ไม่ขึ้นเตือน
        //
        //    payload ต้องห่อ attachment/template เสมอ เพราะ sendButtonTemplate ยัด
        //    ค่านี้ลง `message` ตรง ๆ ไม่ได้ห่อให้ (เทียบของถูกที่
        //    FacebookRichMessageService::buildReadingCompleteTemplate)
        try {
            return $fbService->sendButtonTemplate($userId, [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'button',
                        'text' => mb_substr($message, 0, 640), // FB จำกัด 640 ตัว
                        'buttons' => $fbButtons,
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Facebook: Button Template ล้มเหลว — fallback text', [
                'error' => $e->getMessage(),
            ]);

            return $fbService->sendMessage($userId, $message);
        }
    }

    /**
     * Facebook: แจ้ง "คำทำนายพร้อมแล้ว" พร้อมปุ่ม "อ่านคำทำนาย" โดดเด่น
     *
     * ใช้ Button Template เพื่อให้ลูกค้ากดปุ่มเพียงครั้งเดียวเปิดคำทำนายได้
     * ไม่ใช่ quick replies (ที่ Messenger อาจซ่อนหลังส่งข้อความใหม่)
     */
    protected function sendFacebookFortuneReadyNotification(FortuneMessengerSender $fbService, string $userId, string $message, array $result): bool
    {
        $defaultMessage = "🔮✨ คำทำนายเชิงลึกพร้อมแล้ว!\n\nกดปุ่มด้านล่างเพื่ออ่านคำทำนายได้เลย";
        $text = $message ?: $defaultMessage;

        // 🐛 (2026-08-19) ขาด attachment/template ห่อ — sendButtonTemplate ยัด array นี้
        //    ลง `message` ตรง ๆ ⇒ FB ได้ `message:{template_type:...}` ซึ่งไม่ใช่รูปแบบที่ถูก
        //    กล่องจึงไม่ออก (เทียบของถูกที่ FacebookRichMessageService)
        return $fbService->sendButtonTemplate($userId, [
            'attachment' => [
                'type' => 'template',
                'payload' => [
                    'template_type' => 'button',
                    'text' => mb_substr($text, 0, 640), // button template text max 640 chars
                    'buttons' => [
                        ['type' => 'postback', 'title' => '📖 อ่านคำทำนาย', 'payload' => 'VIEW_READING'],
                        ['type' => 'postback', 'title' => '⏰ ไว้ดูทีหลัง', 'payload' => 'VIEW_LATER'],
                        // 🧹 (2026-05-01) ลบปุ่ม "💬 คุยกับแม่หมอ" — ใช้ keyword detection แทน
                    ],
                ],
            ],
        ]);
    }

    /**
     * Facebook: ข้อความขอบคุณ + อวยพรหลังทำนายจบ
     *
     * แยกจากข้อความทำนาย (reading_complete ถูกส่งหลัง view_reading_deep)
     * รวม: ขอบคุณ + อวยพร + ลิงก์ชวนเพื่อนได้เงิน + ลิงก์แชร์เพจ
     */
    /**
     * 🙏 (2026-07-31) คำอวยพรปิดท้ายคำทำนาย — สุ่มจาก config/fortune-blessings.php (60 แบบ)
     *
     * เดิมเป็นประโยคตายตัวประโยคเดียวใช้กับทุกบิล ลูกค้าประจำเห็นซ้ำทุกครั้ง
     *
     * seed ด้วย uid+วันที่ → คนเดิมวันเดิมได้คำเดิม (กดอ่านซ้ำไม่สลับคำให้ดูแปลก)
     * fallback เป็นประโยคเดิมถ้า config หาย — ห้ามให้ข้อความปิดท้ายว่างเปล่า
     */
    protected function pickReadingBlessing(string $userId): string
    {
        try {
            $blessing = app(\App\Services\Fortune\FortuneGreetingService::class)
                ->pickBlessing($userId.':'.now()->toDateString());

            if ($blessing !== '') {
                return $blessing;
            }
        } catch (\Throwable $e) {
            // เงียบ — ใช้ประโยคสำรองด้านล่าง
        }

        return '✨ ขอให้โชคดี สุขภาพแข็งแรง การงานการเงินเจริญรุ่งเรือง สมหวังทุกประการ';
    }

    protected function sendFacebookReadingCompleteResponse(FortuneMessengerSender $fbService, string $userId, array $result): bool
    {
        $reading = $result['reading'] ?? null;
        $rawName = $reading?->facebook_user_name ?? $result['user_name'] ?? '';

        // 🎯 Phase E — กัน "คุณคุณ" ถ้าชื่อเป็น 'คุณ' (fallback) → ละเว้น prefix
        $greet = ($rawName !== '' && $rawName !== 'คุณ') ? "คุณ{$rawName}" : '';

        $appUrl = rtrim(config('app.url', 'https://main.thaiprompt.online'), '/');
        $pageId = $this->settings->facebook_page_id ?? null;
        $pageUrl = $pageId ? "https://www.facebook.com/{$pageId}" : $appUrl;
        // 🌙 (2026-06-18, user) ปุ่มทำการตลาด/แนะนำเพื่อน → ชี้ไป LINE OA (referral FB เดิม = บัค/กล่องไม่สวย)
        $lineBasicId = $this->settings->line_bot_basic_id ?? null;
        $lineMarketingUrl = $lineBasicId
            ? 'https://line.me/R/ti/p/'.(str_starts_with($lineBasicId, '@') ? $lineBasicId : '@'.$lineBasicId)
            : $appUrl;

        // 🎯 Phase E — เพิ่ม "อ่านคำทำนายล่าสุด" hint + เน้นทำการตลาดผ่าน LINE
        $thankYouLine = $greet !== ''
            ? "🙏 ขอบคุณที่ไว้วางใจหมอจันทรา {$greet}"
            : '🙏 ขอบคุณที่ไว้วางใจหมอจันทรา';

        // 🙏 (2026-07-31) สุ่มคำอวยพรจาก 60 แบบ แทนประโยคตายตัวเดิม
        //   owner: "คำอวยพร...ไว้ใช้ตอนลูกค้าขอบคุณด้วย หรือจบคำทำนายด้วย"
        //   seed = uid+วันที่ → ลูกค้าที่ดูซ้ำในวันเดียวกันได้คำเดิม ไม่สลับให้ดูแปลก
        $blessing = $this->pickReadingBlessing($userId);

        $text = "{$thankYouLine}\n\n"
            .$blessing."\n\n"
            ."📖 อยากอ่านคำทำนายอีกรอบ → พิมพ์ \"อ่านคำทำนายล่าสุด\"\n\n"
            .'📢 อยากแนะนำเพื่อนรับค่าแนะนำ — แอดไลน์แม่หมอ ทำการตลาดผ่าน LINE สะดวกกว่า (กล่อง/กราฟฟิกสวย)!';

        // 🐛 (2026-08-19) ขาด attachment/template ห่อ (เหตุผลเดียวกับ
        //    sendFacebookFortuneReadyNotification) — 2 ปุ่มลิงก์ในกล่องนี้จึงไม่เคยกดได้
        return $fbService->sendButtonTemplate($userId, [
            'attachment' => [
                'type' => 'template',
                'payload' => [
                    'template_type' => 'button',
                    'text' => mb_substr($text, 0, 640),
                    'buttons' => [
                        ['type' => 'web_url', 'title' => '💚 แอดไลน์ทำการตลาด', 'url' => $lineMarketingUrl],
                        ['type' => 'web_url', 'title' => '📤 แชร์เพจให้เพื่อน', 'url' => $pageUrl],
                        ['type' => 'postback', 'title' => '📖 อ่านคำทำนายล่าสุด', 'payload' => 'VIEW_LAST_READING'],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Facebook: AI detect intent ดูดวงเชิงลึก → ส่งข้อความ AI + redirect เข้า deep reading flow
     *
     * ส่งข้อความ AI ตอบก่อน (แนะนำบริการ) แล้วเรียก startDeepReadingFlow()
     * ส่ง birthdate collection response ตามหลัง (เป็น 2 ข้อความต่อกัน)
     */
    protected function sendFacebookDeepReadingRedirect(FortuneMessengerSender $fbService, FacebookRichMessageService $richService, string $userId, array $result): bool
    {
        $message = $result['message'] ?? '';

        // ส่งข้อความ AI ตอบก่อน (แนะนำบริการดูดวงเชิงลึก)
        if (! empty($message)) {
            $fbService->sendMessage($userId, $message);
            usleep(500000);
        }

        // เริ่ม deep reading flow → ได้ result ใหม่ (collecting_birthdate)
        $deepResult = $this->conversationService->startDeepReadingFlowPublic($userId);

        if (($deepResult['action'] ?? '') === 'deep_reading_disabled') {
            // ดูดวงเชิงลึกปิดอยู่ → แจ้งผู้ใช้
            return $fbService->sendMessage($userId, $deepResult['message'] ?? 'บริการดูดวงเชิงลึกปิดให้บริการชั่วคราวค่ะ');
        }

        // ส่ง response ตาม action ที่ได้ (ปกติจะเป็น collecting_birthdate)
        return $this->sendFacebookResponse($fbService, $userId, $deepResult);
    }

    /**
     * LINE: AI detect intent ดูดวงเชิงลึก → ส่งข้อความ AI + redirect เข้า deep reading flow
     */
    protected function sendLineDeepReadingRedirect(LineFortuneService $lineService, string $userId, array $result, ?string $replyToken = null): bool
    {
        $message = $result['message'] ?? '';

        // ส่งข้อความ AI ตอบก่อน (แนะนำบริการดูดวงเชิงลึก)
        if (! empty($message)) {
            $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
            $replyToken = null; // ใช้ replyToken ได้ครั้งเดียว
            usleep(500000);
        }

        // เริ่ม deep reading flow → ได้ result ใหม่ (collecting_birthdate)
        $deepResult = $this->conversationService->startDeepReadingFlowPublic($userId);

        if (($deepResult['action'] ?? '') === 'deep_reading_disabled') {
            return $lineService->sendMessageWithReplyFallback($userId, $deepResult['message'] ?? 'บริการดูดวงเชิงลึกปิดให้บริการชั่วคราวค่ะ', $replyToken);
        }

        // ส่ง response ตาม action ที่ได้ (ปกติจะเป็น collecting_birthdate)
        return $this->sendLineResponse($lineService, $userId, $deepResult, ['reply_token' => $replyToken]);
    }

    /**
     * ส่ง Flex สำหรับข้อความ default (fallback)
     *
     * แทนที่จะส่ง text ธรรมดา → ส่ง Flex message ที่ดูดี
     * ถ้าข้อความสั้น → ส่ง text ปกติ
     */
    protected function sendLineFallbackResponse(LineFortuneService $lineService, string $userId, string $message, ?string $replyToken = null): bool
    {
        // ถ้าไม่มีข้อความ → ส่งข้อความเริ่มต้น
        if (empty(trim($message))) {
            $message = '🔮 สวัสดีค่ะ พิมพ์คำถามมาได้เลยนะคะ';
        }

        // ถ้าข้อความสั้นมาก → ส่ง text ปกติ
        if (mb_strlen($message) < 50) {
            return $lineService->sendMessageWithReplyFallback($userId, $message, $replyToken);
        }

        // 🛡️ (2026-07-25) ยาวมาก → ห้ามห่อ Flex (body ไม่มี truncate → JSON ใหญ่เกิน → LINE 400
        //   แล้วไม่มี fallback = ลูกค้าไม่ได้ข้อความเลย) → แบ่งหลายกล่อง text ตามย่อหน้าแทน
        //   ก้อนแรกใช้ reply (ฟรี) — 3500 ตัวอักษรไทย ≈ 10.5KB ยังปลอดภัยสำหรับ Flex
        if (mb_strlen($message) > 3500) {
            $objs = [];
            foreach ($lineService->splitTextForFlexPublic($message, 3500) as $chunk) {
                $objs[] = $lineService->buildTextObject($chunk);
            }
            $ok = true;
            $firstChunk = true;
            foreach (array_chunk($objs, 5) as $batch) {
                $ok = $lineService->sendMessagesWithReplyFallback($userId, $batch, $firstChunk ? $replyToken : null) && $ok;
                $firstChunk = false;
            }

            return $ok;
        }

        // ถ้ายาว → ส่ง Flex สวยๆ
        $brandName = $this->settings->getFortuneBrandName();
        $primaryColor = $this->settings->getLineFlexPrimaryColor();

        $flex = [
            'type' => 'bubble',
            'styles' => ['header' => ['backgroundColor' => $primaryColor]],
            'header' => [
                'type' => 'box', 'layout' => 'horizontal', 'paddingAll' => 'md',
                'contents' => [
                    ['type' => 'text', 'text' => '🔮', 'size' => 'lg', 'flex' => 0],
                    ['type' => 'box', 'layout' => 'vertical', 'flex' => 1, 'paddingStart' => 'md', 'justifyContent' => 'center', 'contents' => [
                        ['type' => 'text', 'text' => "{$brandName}ดูดวง", 'color' => '#FFFFFF', 'size' => 'md', 'weight' => 'bold'],
                    ]],
                ],
            ],
            'body' => [
                'type' => 'box', 'layout' => 'vertical', 'paddingAll' => 'xl',
                'contents' => [
                    ['type' => 'text', 'text' => $message, 'wrap' => true, 'size' => 'sm', 'color' => '#333333', 'lineSpacing' => '6px'],
                ],
            ],
            'footer' => [
                'type' => 'box', 'layout' => 'horizontal', 'spacing' => 'md', 'paddingAll' => 'lg',
                'contents' => [
                    ['type' => 'button', 'style' => 'primary', 'color' => $primaryColor, 'height' => 'sm', 'action' => ['type' => 'message', 'label' => '🔮 ดูดวง', 'text' => 'ดูดวง']],
                ],
            ],
        ];

        return $lineService->sendFlexWithReplyFallback($userId, $flex, "🔮 ข้อความจาก{$brandName}", $replyToken);
    }

    /**
     * ดึง Quick Replies ตาม action
     */
    protected function getQuickReplies(string $action): array
    {
        return match ($action) {
            'awaiting_confirmation' => [
                ['label' => '🔮 ดูเลย', 'text' => 'ดู'],
                ['label' => 'ไม่ต้องการ', 'text' => 'ไม่'],
            ],
            'basic_done' => $this->settings->isDeepReadingEnabled()
                ? [
                    ['label' => '✨ ต้องการ', 'text' => 'ดูดวง'],
                    ['label' => 'ไม่ต้องการ', 'text' => 'ไม่ต้องการ'],
                ]
                : [],
            // 🔒 (2026-09-16 FTU-260916-C5482) ขั้นวันเกิด = จ่ายแล้ว → ไม่มีปุ่ม "ยกเลิก"
            'collecting_birthdate' => [],
            'pending_payment' => [
                ['label' => '🏦 ดูบัญชี', 'text' => 'บัญชี'],
                ['label' => 'ยกเลิก', 'text' => 'ยกเลิก'],
            ],
            'reading_ready' => [
                ['label' => '🔮 ดูเลย', 'text' => 'ดูคำทำนาย'],
                ['label' => '⏰ ไว้ดูทีหลัง', 'text' => 'ไว้ดูทีหลัง'],
            ],
            'payment_confirmed_wait' => [],
            default => [],
        };
    }

    /**
     * ตรวจสอบว่า platform รองรับหรือไม่
     */
    public function isPlatformSupported(string $platform): bool
    {
        return in_array($platform, [self::PLATFORM_FACEBOOK, self::PLATFORM_LINE, self::PLATFORM_TELEGRAM], true);
    }

    /**
     * ดึงรายการ platform ที่รองรับ
     */
    public function getSupportedPlatforms(): array
    {
        return [
            self::PLATFORM_FACEBOOK => [
                'name' => 'Facebook Messenger',
                'icon' => 'fab fa-facebook-messenger',
                'color' => '#0084FF',
                'supports_rich' => false,
            ],
            self::PLATFORM_LINE => [
                'name' => 'LINE Official Account',
                'icon' => 'fab fa-line',
                'color' => '#00B900',
                'supports_rich' => true,
            ],
            self::PLATFORM_TELEGRAM => [
                'name' => 'Telegram Bot',
                'icon' => 'fab fa-telegram',
                'color' => '#229ED9',
                'supports_rich' => true,
            ],
        ];
    }

    /**
     * ส่งคำทำนายละเอียดเมื่อชำระเงินสำเร็จ
     *
     * ส่งคำทำนายทีละคำถาม คู่กับคำตอบ
     * ให้ผู้ใช้อ่านทีละข้อ น่าติดตาม
     */
    public function sendDeepReadingAfterPayment(FortuneReading $reading): array
    {
        // ✅ ตรวจจับ LINE user จาก ID format เป็น fallback (กรณี reading เก่าที่ไม่มี platform)
        $userId = $reading->platform_user_id ?? $reading->facebook_user_id;
        $platform = $reading->platform;
        if (! $platform) {
            $platform = \App\Services\Fortune\FortuneRecipient::platformFromUserId((string) $userId);
        }

        // Dispatch background job → ไม่ติด web server timeout / webhook 5s timeout
        // Job จะ: confirmPayment → สร้าง chart → สร้างคำทำนาย → ส่ง Messenger → save DB
        ProcessDeepFortuneReadingJob::dispatchSmart(
            $reading->id, null, $platform, $userId
        );

        Log::info('FortuneChannelManager: dispatch ProcessDeepFortuneReadingJob', [
            'reading_id' => $reading->id,
            'platform' => $platform,
            'user_id' => $userId,
        ]);

        return [
            'action' => 'queued',
            'message' => null,
            'reading' => $reading,
            'streaming' => true,
        ];
    }

    /**
     * 🔔 (2026-05-03 v2) Apply payment warning prefix from PayFirstGateTrait
     *
     * อ่าน FortuneConversationService::$pendingPaymentWarning (set โดย gate)
     * Prepend ลง message ยกเว้น actions ที่เกี่ยวกับ payment โดยตรง
     * Clear static หลัง apply เพื่อกัน leak ไป next request
     *
     * @param  string|null  $message  ข้อความเดิม
     * @param  string  $action  action key เพื่อตัดสินใจว่าจะ apply หรือข้าม
     * @return string|null ข้อความที่ใส่ warning แล้ว
     */
    protected function maybeApplyPaymentWarning(?string $message, string $action): ?string
    {
        $warning = FortuneConversationService::$pendingPaymentWarning;
        if (empty($warning) || empty($message)) {
            return $message;
        }

        // ⛔ Actions ที่ไม่ apply warning (เกี่ยวกับ payment โดยตรง — ลูกค้ารู้อยู่แล้ว)
        $skipActions = [
            'pending_payment', 'celtic_pending_payment', 'celtic_pending_payment_reuse',
            'waiting_payment', 'waiting_payment_reply',
            'payment_check_processing', 'payment_check_pending', 'payment_check_expired',
            'payment_confirmed_wait',
            'view_reading_celtic_pending', 'view_reading_deep_pending',
            'celtic_awaiting_payment', 'celtic_bill_creation_failed',
            'celtic_pending_payment_hint', 'celtic_pick_prompt',
            // ⛔ Free card flow ก็ skip ไม่ให้ wallet ลูกค้าใหม่งง
            'free_card_drawn', 'free_card_chitchat',
            'free_card_declined', 'free_card_draw_failed', 'free_card_ai_failed',
            // Payment lock actions (legacy v1 — ตอนนี้ไม่ใช้แล้ว แต่กัน BC)
            'payment_lock_pending', 'payment_lock_revived', 'payment_lock_admin',
        ];
        if (in_array($action, $skipActions, true)) {
            return $message;
        }

        // ✅ Apply + clear (ป้องกัน leak ไป next request ในเดียวกัน worker)
        FortuneConversationService::$pendingPaymentWarning = null;

        return $warning.$message;
    }

    /**
     * 🩹 (2026-05-09) Strip markdown asterisks/underscores จาก plain text message
     *
     * FB Messenger / LINE plain text ไม่ render markdown → *text* และ _text_ จะโชว์
     * เป็น literal asterisks / underscores ดูไม่เป็นมืออาชีพ
     *
     * แก้ที่ layer ส่งข้อความแทนที่จะไล่แก้ source 8+ จุด — minimize blast radius
     * + กัน regression ในอนาคต (ถ้า dev ใส่ markdown ใหม่ใน FCS ก็จะถูก strip อัตโนมัติ)
     *
     * 🧹 (2026-09-23) ย้ายไปใช้ ChatTextCleaner — เดิมลบได้แค่ *ดอกจันเดี่ยว* ⇒ "**ตัวหนา**" จาก AI
     *    เหลือ "*ตัวหนา*" และหัวข้อ "## …" / ป้าย "Section A" หลุดถึงลูกค้าทั้ง FB และ LINE
     *    กติกา *x* / _x_ เดิมยังอยู่ครบใน ChatTextCleaner::stripMarkdown()
     *
     * @param  string|null  $message  ข้อความดิบที่อาจมี markdown
     * @return string|null ข้อความสะอาดที่พร้อมส่งให้ลูกค้า
     */
    protected function stripMessengerMarkdown(?string $message): ?string
    {
        if (empty($message)) {
            return $message;
        }

        return \App\Services\Fortune\ChatTextCleaner::stripMarkdown($message);
    }

    /**
     * 🕐 (2026-05-17) Human-like delay สำหรับ FB chitchat
     *
     * Refresh typing indicator → fastcgi_finish_request (flush response) →
     * sleep N วินาที → message ส่งที่ caller ภายหลัง
     *
     * จุดประสงค์: ทำให้บอทดูเป็นมนุษย์ ไม่ตอบเร็วผิดธรรมชาติ
     * Note: LINE ไม่ delay (per user spec — LINE ช้าอยู่แล้ว)
     */
    protected function humanLikeDelayFb(FortuneMessengerSender $fbService, string $userId, int $seconds = 15): void
    {
        // ✈️ (2026-09-13) Telegram ไม่หน่วง (แนวเดียวกับ LINE) — "กำลังพิมพ์..." ของ Telegram อยู่ได้แค่ ~5 วิ
        //    หน่วง 15 วิ = ลูกค้าเห็นความเงียบ 10 วิหลังจุดไข่ปลาหาย ดูเหมือนบอทค้าง
        //    (แชทผ่าน settle-buffer รอ ~30 วิอยู่แล้ว) · spec เดิมของเจ้าของระบุ "เฉพาะ chitchat บน FB"
        if ($fbService->getPlatformName() !== self::PLATFORM_FACEBOOK) {
            return;
        }

        try {
            // Refresh typing indicator — กัน FB hide ก่อน message มา
            $fbService->sendTypingIndicator($userId, true);
        } catch (\Throwable $e) {
            // ignore — delay ยังเดินต่อ
        }

        // Flush response กลับ FB webhook ก่อน (กัน webhook timeout)
        //   FB webhook timeout ~20s → flush ก่อน sleep ป้องกัน retry
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }

        // จำกัด delay: 1-25 วินาที (เผื่อ admin set ผิดพลาด)
        $seconds = max(1, min(25, $seconds));
        sleep($seconds);

        Log::debug('FortuneChannelManager: human-like delay ครบ', [
            'user_id' => $userId,
            'seconds' => $seconds,
        ]);
    }
}
