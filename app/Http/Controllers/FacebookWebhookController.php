<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessCommentEngagement;
use App\Jobs\ProcessFortuneTelling;
use App\Models\FortuneCommentEngagement;
use App\Models\FortunePostReaction;
use App\Models\FortuneReading;
use App\Models\FortuneStoryEvent;
use App\Models\FortuneTellingSetting;
use App\Models\FortuneUserCredit;
use App\Services\CelticCrossService;
use App\Services\FacebookRichMessageService;
use App\Services\FacebookWebhookService;
use App\Services\Fortune\FortunePageContext;
use App\Services\Fortune\ImageIntentClassifier;
use App\Services\Fortune\ImageSpamGuard;
use App\Services\FortuneAIService;
use App\Services\FortuneBannerService;
use App\Services\FortuneBanService;
use App\Services\FortuneChannelManager;
use App\Services\FortuneConversationService;
use App\Services\FortuneLocaleService;
use App\Services\FortuneMonthlyClaimService;
use App\Services\FortuneTakeoverService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Facebook Webhook Controller
 *
 * จัดการ webhook events จาก Facebook Messenger
 * รองรับการรับคอมเมนต์, Messenger messages, รูปภาพ
 * รองรับระบบ Freemium: คำทำนายพื้นฐาน + เชิงลึก
 *
 * Production features:
 * - Webhook signature verification (X-Hub-Signature-256)
 * - Always return HTTP 200 (Facebook จะ disable webhook ถ้าได้ 500)
 * - Typing indicator ขณะ AI กำลังประมวลผล
 * - รองรับรับรูปภาพจากผู้ใช้และส่งรูปกลับ
 * - Quick replies buttons สำหรับ UX ที่ดี
 * - Message splitting สำหรับข้อความยาว
 */
class FacebookWebhookController extends Controller
{
    /**
     * app_id ของ Meta Business Suite ที่ติดมากับ echo
     *
     * ⚠️ ค่านี้ใช้ได้ทั้งกรณี "แอดมินคนพิมพ์ในกล่องข้อความ Business Suite"
     *    และ "automation/Meta AI ยิงเอง" — payload ของ FB แยกสองอย่างนี้ไม่ได้
     *    ใช้เพื่อ "อธิบาย log" เท่านั้น ห้ามเอาไปเป็นเงื่อนไขว่าเป็นคนจริง
     */
    protected const META_BUSINESS_SUITE_APP_ID = '263902037430900';

    protected $facebookService;

    protected $aiService;

    protected $conversationService;

    protected $settings;

    /**
     * 🎯 (2026-09-01) ธง one-shot: event ปัจจุบันมาจากการกดปุ่ม (postback/quick reply)
     *
     * ใช้ส่ง `is_explicit_action` เข้า ChannelManager (parity กับ LINE ที่ส่งมาตลอด) —
     * ตั้งที่ทางเข้า processPostback/handleQuickReply · reset ที่ processMessage และถูก
     * "บริโภค" (reset) ตอน processConversationalMessage หยิบไปใช้ กันรั่วข้าม event ใน batch เดียว
     */
    protected bool $explicitActionEvent = false;

    /**
     * FortuneChannelManager — ตัวกลางจัดการ routing + Rich Message response
     * ใช้ตรรกะเดียวกันกับ LINE Bot (keyword matching, state machine, AI chat)
     */
    protected $channelManager;

    /**
     * FortuneTakeoverService — ระบบเทคโอเวอร์ (แม่หมอ/แอดมินคุยแทน AI)
     * ใช้ร่วมกันกับ LINE เพื่อให้โฟลและ cache ไม่ขัดแย้งกัน
     */
    protected FortuneTakeoverService $takeoverService;

    /**
     * FortuneBanService — ระบบ "คุก" ห้ามบอทคุยกับ user ที่ไม่เหมาะสม
     */
    protected FortuneBanService $banService;

    /**
     * FortuneBannerService — ส่งภาพแบนเนอร์ก่อนข้อความใน DM
     */
    protected ?FortuneBannerService $bannerService = null;

    public function __construct()
    {
        try {
            $this->settings = FortuneTellingSetting::getSettings();
            $this->facebookService = new FacebookWebhookService($this->settings);
            $this->aiService = new FortuneAIService($this->settings);
            $this->conversationService = new FortuneConversationService($this->settings);
            $this->channelManager = new FortuneChannelManager($this->settings);
            $this->takeoverService = app(FortuneTakeoverService::class);
            $this->banService = app(FortuneBanService::class);
            // 🛡️ (2026-05-06) แยก try/catch ออกมา — กัน bannerService = null
            //    ถ้า service ตัวข้างบนไม่ throw แต่ banner init ดันพัง
            //    (ก่อนหน้าถ้า init ก่อนหน้านี้ throw แล้วรันเข้า catch fallback
            //     bannerService ก็จะเป็น null ตลอด → DM banner ไม่ส่งเลย)
            $this->initBannerService();
        } catch (\Exception $e) {
            // ป้องกัน controller พังทั้งหมดถ้า DB/Pool มีปัญหา
            Log::error('FacebookWebhookController: เริ่มต้นระบบไม่สำเร็จ', [
                'error' => $e->getMessage(),
                'error_class' => get_class($e),
            ]);
            // สร้าง fallback services เพื่อให้ระบบยังทำงานได้
            if (! $this->settings) {
                $this->settings = new FortuneTellingSetting;
            }
            if (! $this->facebookService) {
                try {
                    $this->facebookService = new FacebookWebhookService($this->settings);
                } catch (\Exception $fbError) {
                    Log::error('FacebookWebhookController: สร้าง FacebookWebhookService ไม่ได้', [
                        'error' => $fbError->getMessage(),
                    ]);
                }
            }
            // ✅ สร้าง fallback สำหรับ aiService และ conversationService ด้วย
            if (! $this->aiService) {
                try {
                    $this->aiService = new FortuneAIService($this->settings);
                } catch (\Exception $aiError) {
                    Log::error('FacebookWebhookController: สร้าง FortuneAIService ไม่ได้', [
                        'error' => $aiError->getMessage(),
                    ]);
                }
            }
            if (! $this->conversationService) {
                try {
                    $this->conversationService = new FortuneConversationService($this->settings);
                } catch (\Exception $convError) {
                    Log::error('FacebookWebhookController: สร้าง ConversationService ไม่ได้', [
                        'error' => $convError->getMessage(),
                    ]);
                }
            }
            // ✅ สร้าง fallback สำหรับ channelManager
            if (! $this->channelManager) {
                try {
                    $this->channelManager = new FortuneChannelManager($this->settings);
                } catch (\Exception $cmError) {
                    Log::error('FacebookWebhookController: สร้าง FortuneChannelManager ไม่ได้', [
                        'error' => $cmError->getMessage(),
                    ]);
                }
            }
            // ✅ สร้าง fallback สำหรับ takeoverService
            if (! isset($this->takeoverService)) {
                try {
                    $this->takeoverService = app(FortuneTakeoverService::class);
                } catch (\Exception $toError) {
                    Log::error('FacebookWebhookController: สร้าง FortuneTakeoverService ไม่ได้', [
                        'error' => $toError->getMessage(),
                    ]);
                }
            }
            // ✅ (2026-05-06) สร้าง fallback สำหรับ bannerService
            //    ก่อนหน้านี้ขาด — ทำให้ DM banner ไม่ส่งเงียบ ๆ ถ้า init ตัวบนพัง
            $this->initBannerService();
        }
    }

    /**
     * Initialize FortuneBannerService แยก try/catch
     * เพื่อให้ banner ทำงานได้ แม้ service ตัวอื่นจะ throw ตอน init
     */
    protected function initBannerService(): void
    {
        if ($this->bannerService) {
            return; // มีอยู่แล้ว
        }

        try {
            $settings = $this->settings ?? FortuneTellingSetting::getSettings();
            $this->bannerService = new FortuneBannerService($settings);
        } catch (\Throwable $e) {
            Log::error('FacebookWebhookController: สร้าง FortuneBannerService ไม่ได้', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Verify webhook (GET request จาก Facebook)
     *
     * Facebook จะส่ง GET request เพื่อ verify webhook URL
     */
    public function verify(Request $request)
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        if ($mode === 'subscribe' && $this->isValidVerifyToken((string) $token)) {
            Log::info('Facebook Webhook Verified');

            return response($challenge, 200);
        }

        Log::warning('Facebook Webhook Verification Failed', [
            'mode' => $mode,
            'token_match' => false,
        ]);

        return response()->json(['error' => 'Forbidden'], 403);
    }

    /**
     * 🏬 (2026-08-10) token ที่ Facebook ส่งมาตอน verify ตรงกับของระบบไหม
     *
     * รับได้ทั้ง:
     *   - token กลาง (กรณีทุกเพจอยู่ Meta App เดียวกัน — เคสปกติ)
     *   - token ของสาขาใดสาขาหนึ่ง (กรณีเพจอยู่คนละ Meta App)
     *
     * GET verify ไม่มี entry.id ติดมา → บอกไม่ได้ว่าเพจไหน ต้องลองเทียบทั้งชุด
     *
     * 🔒 ใช้ hash_equals ทุกจุด — เทียบด้วย === จะรั่วความยาว/ตำแหน่งที่ต่างผ่านเวลา
     */
    protected function isValidVerifyToken(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $candidates = [$this->settings->facebook_verify_token ?? null];

        try {
            $candidates = array_merge(
                $candidates,
                \App\Models\FortunePage::query()
                    ->whereNotNull('verify_token')
                    ->where('verify_token', '!=', '')
                    ->pluck('verify_token')
                    ->all()
            );
        } catch (\Throwable $e) {
            // ตาราง fortune_pages ยังไม่ถูก migrate — ใช้ token กลางอย่างเดียว
            Log::warning('🏬 อ่าน verify_token ของสาขาไม่ได้', ['error' => $e->getMessage()]);
        }

        $matched = false;

        foreach ($candidates as $candidate) {
            if (empty($candidate)) {
                continue;
            }

            // ไม่ break ทันทีเพื่อให้เวลาที่ใช้ไม่ผูกกับ "เจอที่ตัวที่เท่าไหร่"
            $matched = hash_equals((string) $candidate, $token) || $matched;
        }

        return $matched;
    }

    /**
     * รับ webhook events (GET/POST request จาก Facebook)
     *
     * GET: Facebook ส่ง verify request พร้อม hub.mode, hub.verify_token, hub.challenge
     * POST: Facebook ส่ง events (messages, comments, etc.)
     *
     * ⚠️ CRITICAL: POST ต้อง return 200 เสมอ
     * Facebook จะ retry ถ้าได้ non-200 response และจะ disable webhook หลัง retry หลายครั้ง
     */
    public function webhook(Request $request)
    {
        // จัดการ GET verification request จาก Facebook
        if ($request->isMethod('GET')) {
            return $this->verify($request);
        }

        try {
            // 🔍 Debug: Log ทุก webhook request ที่เข้ามา
            Log::info('📥 Facebook Webhook RAW', [
                'method' => $request->method(),
                'has_signature' => ! empty($request->header('X-Hub-Signature-256')),
                'content_length' => strlen($request->getContent()),
                'ip' => $request->ip(),
            ]);

            $data = $request->all();

            // 🏬 (2026-08-10) ระบบสาขา — รู้ให้ได้ก่อนว่า event นี้มาจากเพจไหน
            //
            //    ต้องทำ "ก่อน" ตรวจ signature เพราะเพจที่อยู่คนละ Meta App ใช้ app_secret คนละตัว
            //    ⚠️ ไม่ใช่ช่องโหว่: entry.id ถูกใช้แค่ "เลือกกุญแจ" เท่านั้น
            //       ถ้าคนยิงมั่ว entry.id ก็แค่ได้กุญแจอีกดอก แล้ว signature จะไม่ผ่านอยู่ดี
            //       (ยกเว้นเขามี secret ของเพจนั้นจริง ซึ่งก็แปลว่าเขาคือ Facebook)
            $this->bindPageContext($data['entry'][0]['id'] ?? null);

            // ตรวจสอบ webhook signature (security)
            $signature = $request->header('X-Hub-Signature-256', '');
            if (! $this->facebookService->verifyWebhookSignature(
                $request->getContent(),
                $signature
            )) {
                Log::warning('Facebook Webhook: Invalid signature', [
                    'ip' => $request->ip(),
                    'fortune_page_id' => FortunePageContext::currentId(),
                ]);

                return response()->json(['status' => 'ok']); // ยังคง return 200
            }

            // 🏬 เช็คหลัง bind — สาขาปิดเดี่ยวๆ ได้ผ่าน settings_override ของเพจนั้น
            if (! $this->settings->isServiceEnabled()) {
                Log::info('📥 Webhook: Service disabled, skipping', [
                    'fortune_page_id' => FortunePageContext::currentId(),
                ]);

                return response()->json(['status' => 'ok']);
            }

            Log::info('Received Facebook Webhook', [
                'object' => $data['object'] ?? 'unknown',
                'entry_count' => count($data['entry'] ?? []),
                'fortune_page_id' => FortunePageContext::currentId(),
            ]);

            if (($data['object'] ?? '') !== 'page') {
                return response()->json(['status' => 'ok']);
            }

            foreach ($data['entry'] ?? [] as $entry) {
                // 🏬 payload ก้อนเดียวอาจมีหลายเพจปนกันได้ — bind ใหม่ทุก entry
                //    (ถ้าเป็นเพจเดิม bindPageContext จะไม่ทำอะไรเลย ไม่เปลือง query)
                $this->bindPageContext($entry['id'] ?? null);

                // 🔍 Debug: Log entry details
                $hasChanges = ! empty($entry['changes']);
                $hasMessaging = ! empty($entry['messaging']);
                if ($hasChanges) {
                    foreach ($entry['changes'] as $change) {
                        Log::info('📥 Webhook Entry Change', [
                            'field' => $change['field'] ?? 'unknown',
                            'item' => $change['value']['item'] ?? 'unknown',
                            'verb' => $change['value']['verb'] ?? 'unknown',
                            'from_id' => $change['value']['from']['id'] ?? null,
                            'message' => substr($change['value']['message'] ?? '', 0, 100),
                        ]);
                    }
                }
                if ($hasMessaging) {
                    Log::info('📥 Webhook Entry Messaging', [
                        'count' => count($entry['messaging']),
                    ]);
                }

                $this->processEntry($entry);
            }
        } catch (\Exception $e) {
            // Log error แต่ยังคง return 200 เพื่อไม่ให้ Facebook retry
            Log::error('Facebook Webhook Error: '.$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'fortune_page_id' => FortunePageContext::currentId(),
            ]);
        } finally {
            // 🏬 (2026-08-10) php-fpm จบ request แล้ว static ก็หายอยู่แล้ว
            //    แต่ octane/worker เป็นโปรเซสรันยาว — ถ้าไม่ล้าง context ของ request นี้
            //    request ถัดไปที่ยังไม่ทัน bind จะหยิบสาขาเก่าไปใช้
            FortunePageContext::forget();
        }

        // ⚠️ ALWAYS return 200 OK
        return response()->json(['status' => 'ok']);
    }

    /**
     * 🏬 (2026-08-10) ผูก context ของสาขาจาก Facebook Page ID ที่มากับ webhook
     *
     * แล้วสร้าง service ทั้งชุดใหม่ให้ใช้ค่าของสาขานั้น
     * (service ถูกสร้างใน __construct ตอนที่ยังไม่รู้ว่าเพจไหน → ต้องสร้างซ้ำหลังรู้)
     *
     * @param  string|null  $externalPageId  entry.id จาก payload
     */
    protected function bindPageContext(?string $externalPageId): void
    {
        if (empty($externalPageId)) {
            return;
        }

        $current = FortunePageContext::current();

        // เพจเดิม → ไม่ต้องทำอะไร (กันสร้าง service ใหม่ทุก entry โดยไม่จำเป็น)
        if ($current && $current->external_page_id === $externalPageId) {
            return;
        }

        FortunePageContext::bindFromExternalId($externalPageId, 'facebook');

        $this->rebuildServicesForCurrentPage();
    }

    /**
     * 🏬 สร้าง service ใหม่ทั้งชุดด้วย settings ของสาขาปัจจุบัน
     *
     * ⚠️ ต้องเรียก getSettings() ใหม่ทุกครั้ง — ห้ามใช้ $this->settings ตัวเดิม
     *    เพราะตัวเดิมคือค่าของ "ก่อน bind" (= ค่ากลาง หรือค่าสาขาก่อนหน้า)
     */
    protected function rebuildServicesForCurrentPage(): void
    {
        try {
            $this->settings = FortuneTellingSetting::getSettings();
            $this->facebookService = new FacebookWebhookService($this->settings);
            $this->aiService = new FortuneAIService($this->settings);
            $this->conversationService = new FortuneConversationService($this->settings);
            $this->channelManager = new FortuneChannelManager($this->settings);

            $this->bannerService = null;
            $this->initBannerService();
        } catch (\Throwable $e) {
            Log::error('🏬 สร้าง service ใหม่ตามสาขาไม่สำเร็จ', [
                'fortune_page_id' => FortunePageContext::currentId(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ประมวลผล entry จาก webhook
     */
    protected function processEntry(array $entry): void
    {
        // ประมวลผลคอมเมนต์ + reaction
        foreach ($entry['changes'] ?? [] as $change) {
            if (($change['field'] ?? '') !== 'feed') {
                continue;
            }
            $item = $change['value']['item'] ?? '';

            if ($item === 'comment') {
                $this->processComment($change['value']);
            } elseif ($item === 'reaction') {
                // กดไลก์/หัวใจ/wow ฯลฯ → track + ลองส่ง DM ถ้าอยู่ใน 24hr window
                $this->processReaction($change['value']);
            }
        }

        // ประมวลผล direct messages
        foreach ($entry['messaging'] ?? [] as $messaging) {
            // ตรวจจับ Echo Messages (ข้อความที่แอดมินส่งจากเพจ)
            // เมื่อแอดมินตอบข้อความ user ผ่าน Page Inbox
            // Facebook จะส่ง webhook พร้อม is_echo = true
            if (! empty($messaging['message']['is_echo'])) {
                $this->handleEchoMessage($messaging);

                continue; // ไม่ต้องประมวลผลเป็น user message
            }

            if (isset($messaging['message'])) {
                $this->processMessage($messaging);
            }

            // ประมวลผล postback events (ปุ่ม Get Started, Quick Replies, etc.)
            // ลิงก์สตอรี่ของคนใหม่มากับ Get Started — ให้ referral ต้อนรับครั้งเดียว
            $storyStart = str_starts_with((string) ($messaging['postback']['referral']['ref'] ?? ''), 'STORY_')
                && in_array($messaging['postback']['payload'] ?? '', ['GET_STARTED', 'get_started'], true);
            if ($storyStart) {
                if (! $this->processStoryReferral($messaging, $messaging['postback']['referral']['ref'])) {
                    $this->processPostback($messaging);
                }
            } elseif (isset($messaging['postback'])) {
                $this->processPostback($messaging);
            }

            // 💗 ประมวลผล message_reactions (user กด ❤️/👍 ข้อความ bot)
            // — ส่ง emoji กลับ (throttle 1 ครั้ง/60 วินาที)
            if (isset($messaging['reaction'])) {
                $this->handleMessageReaction($messaging);
            }

            // 🎁 (2026-05-04) ประมวลผล m.me referral
            //   - ผู้ใช้ใหม่: postback.referral.ref (ส่งคู่กับ GET_STARTED postback)
            //   - ผู้ใช้เก่า: referral.ref (event เดี่ยว)
            //   ใช้สำหรับแคมเปญ MONTHLY_CLAIM_YYYY-MM
            $referralRef = $messaging['referral']['ref']
                ?? $messaging['postback']['referral']['ref']
                ?? null;
            if ($referralRef && ! $storyStart) {
                $this->processMessengerReferral($messaging, $referralRef);
            }
        }
    }

    /**
     * 🎁 ประมวลผล m.me referral — handle MONTHLY_CLAIM_YYYY-MM
     *
     * รองรับ ref pattern อื่นๆ ในอนาคตได้ (campaign tracking, deep-link landing)
     */
    protected function processMessengerReferral(array $messaging, string $ref): void
    {
        try {
            $senderId = $messaging['sender']['id'] ?? null;
            if (! $senderId) {
                return;
            }

            Log::info('🎁 Facebook referral received', [
                'sender_id' => $senderId,
                'ref' => $ref,
            ]);

            if (str_starts_with($ref, 'STORY_')) {
                $this->processStoryReferral($messaging, $ref);

                return;
            }

            // 🌐 (2026-11-03) FB web-only — ref แคมเปญ (MONTHLY_CLAIM ฯลฯ) ห้ามจบที่ 'ทำนายฟรี' ในแชท
            //    → ไม่ claim สิทธิ์ ไม่เปิดไพ่ ส่งกล่องห้องแม่หมอแทน
            //    มากับ postback/ข้อความ (เช่น GET_STARTED) = ด่านปุ่ม/ข้อความส่งกล่องไปแล้ว → ไม่ส่งซ้ำ
            if ($this->isFbWebOnlyCustomer($senderId)) {
                if (! isset($messaging['postback']) && ! isset($messaging['message'])) {
                    $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'referral:'.mb_substr($ref, 0, 40));
                }

                Log::info('🌐 FB web-only: referral → ห้องแม่หมอ (ไม่ claim ไม่ทำนายในแชท)', [
                    'sender_id' => $senderId,
                    'ref' => $ref,
                ]);

                return;
            }

            $claimService = app(FortuneMonthlyClaimService::class);
            $monthKey = $claimService->parseRefForCurrentMonth($ref);

            // ไม่ใช่ ref ของแคมเปญรายเดือน หรือเป็น month_key เก่า → skip
            if (! $monthKey) {
                Log::info('🎁 Referral ref ไม่ใช่ MONTHLY_CLAIM ของเดือนปัจจุบัน', [
                    'ref' => $ref,
                ]);

                return;
            }

            $result = $claimService->claimForUser(
                $senderId,
                'facebook',
                FortuneMonthlyClaimService::SOURCE_GROUP_POST,
                ['referrer' => $ref]
            );

            // 🎁 (2026-05-04) Auto-trigger ทำนายฟรีทันทีหลัง claim สำเร็จ
            //   เคสเดิม: ส่งแค่ข้อความ "รับสิทธิ์แล้ว — พิมพ์ดูดวง" → ลูกค้าต้องพิมพ์เอง
            //   เคสใหม่: claim สำเร็จ → ทำนายฟรีให้เลย (ลูกค้าได้คำทำนายทันที)
            //
            //   hasUsedFreeCard ถูกแก้ให้ตรวจ claimed_at vs responded_at →
            //   ลูกค้าที่เคยใช้ฟรีไปแล้วจะ eligible ใหม่หลัง claim
            if ($result['status'] === 'granted' && $this->channelManager && $this->facebookService) {
                try {
                    // ส่งข้อความขอบคุณก่อน (สั้นๆ — ทำนายจะตามมาทันที)
                    $this->facebookService->sendMessage(
                        $senderId,
                        "🎁 รับสิทธิ์ดูฟรีประจำเดือนเรียบร้อยค่ะ ✨\nแม่หมอจะเปิดไพ่ให้ทันทีเลยนะคะ 🌙"
                    );
                    usleep(500_000);

                    // trigger startFreeCardFlow ผ่าน processConversationalMessage
                    //   ส่ง keyword "ทำนายฟรี" → matchesFreeCardKeyword → startFreeCardFlow
                    //   (hasUsedFreeCard จะคืน false เพราะ claim ใหม่กว่า responded_at)
                    $this->processConversationalMessage($senderId, 'ทำนายฟรี');

                    return;
                } catch (\Throwable $autoErr) {
                    Log::warning('🎁 Auto-trigger free card หลัง claim ล้ม — fallback ส่งข้อความปกติ', [
                        'sender_id' => $senderId,
                        'error' => $autoErr->getMessage(),
                    ]);
                }
            }

            // Fallback: ส่งข้อความตอบกลับเฉยๆ (สำหรับ already_claimed / disabled / error)
            if ($this->facebookService) {
                $this->facebookService->sendMessage($senderId, $result['message']);
            }
        } catch (\Throwable $e) {
            Log::error('🎁 processMessengerReferral failed', [
                'error' => $e->getMessage(),
                'ref' => $ref,
            ]);
        }
    }

    /** เก็บสตอรี่และป้องกันการนับ webhook ซ้ำ โดยไม่เก็บข้อความของลูกค้า */
    protected function trackStoryEvent(array $messaging, string $type, array $story): ?FortuneStoryEvent
    {
        try {
            $senderId = (string) ($messaging['sender']['id'] ?? '');
            $pageId = (string) ($messaging['recipient']['id'] ?? $this->settings->facebook_page_id ?? '');
            $timestamp = $messaging['timestamp'] ?? null;
            $inboundAt = is_numeric($timestamp) && $timestamp > 0
                ? \Carbon\Carbon::createFromTimestampMs((int) $timestamp, config('app.timezone'))
                : null;
            $identity = $messaging['message']['mid'] ?? $messaging['postback']['mid']
                ?? json_encode([$timestamp, $story]);
            $event = FortuneStoryEvent::firstOrCreate(
                ['event_key' => hash('sha256', json_encode([$pageId, $senderId, $type, $identity]))],
                [
                    'fortune_page_id' => FortunePageContext::currentId(),
                    'facebook_page_id' => $pageId ?: null,
                    'facebook_user_id' => $senderId,
                    'source' => 'story',
                    'event_type' => $type,
                    'story_id' => isset($story['id']) ? mb_substr((string) $story['id'], 0, 191) : null,
                    'story_url' => isset($story['url']) ? (string) $story['url'] : null,
                    'story_slug' => $story['slug'] ?? null,
                    'inbound_at' => $inboundAt,
                ],
            );
            Log::info('Facebook: บันทึกที่มาจากสตอรี่', [
                'sender_id' => $senderId,
                'story_id' => $event->story_id,
                'story_url' => $event->story_url,
                'story_slug' => $event->story_slug,
                'event_type' => $type,
                'new' => $event->wasRecentlyCreated,
            ]);

            return $event;
        } catch (\Throwable $e) {
            // โค้ดอาจขึ้นก่อน migration — ห้ามทำให้ flow ดูดวงเดิมหยุด
            Log::warning('Facebook: บันทึกสตอรี่ไม่สำเร็จ', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** ตัวเลข/วันเกิดต้องเข้าตัวอ่านวันเกิดเดิม แม้ข้อความสั้น */
    protected function isShortStoryReply(string $text): bool
    {
        if (preg_match('/\p{N}/u', $text)) {
            return false;
        }

        $letters = preg_replace('/[^\p{L}\p{M}]/u', '', $text);

        return mb_strlen($letters ?? $text) <= 3;
    }

    /** ตอบเฉพาะ event ใหม่ภายใน 24 ชม. และไม่แทรกบิล/คำทำนายที่รอส่ง */
    protected function welcomeStoryVisitor(string $senderId, FortuneStoryEvent $event): bool
    {
        if ($this->hasPendingStoryReading($senderId)) {
            return false;
        }

        // webhook ซ้ำถูกจัดการแล้ว แต่ event เก่า/ไม่มีเวลาต้องคืนทางข้อความเดิม
        if (! $event->wasRecentlyCreated) {
            return true;
        }
        if (! $event->inbound_at || $event->inbound_at->lte(now()->subHours(24))
            || $event->inbound_at->gt(now()->addMinutes(5))) {
            return false;
        }

        // 🌐 (2026-11-03) FB web-only — ห้ามชวน "บอกวันเกิด" ในแชท (คือการเริ่มดูดวงบน FB) → ห้องแม่หมอ
        if ($this->isFbWebOnlyCustomer($senderId)) {
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'story_welcome');
            $event->update(['welcomed_at' => now()]);

            return true;
        }

        if (! $this->facebookService->sendMessage($senderId,
            'ขอบคุณที่แวะมาจากสตอรี่นะคะ ✨ อยากให้แม่หมอดูเรื่องไหน บอกวัน เดือน ปีเกิดมาได้เลยค่ะ 🔮',
            ['messaging_type' => 'RESPONSE'])) {
            return false;
        }
        $event->update(['welcomed_at' => now()]);

        return true;
    }

    /** บิล/คำทำนายที่ยังไม่ส่งต้องมาก่อนข้อความต้อนรับทั้งสองแบบ */
    protected function hasPendingStoryReading(string $senderId): bool
    {
        return FortuneReading::where('facebook_user_id', $senderId)
            ->where('platform', 'facebook')
            ->forCurrentFortunePage()
            ->where(function ($query) {
                $query->whereNotIn('conversation_status', [FortuneReading::STATUS_COMPLETED, 'cancelled', 'expired', 'celtic_qa_window_expired'])
                    ->orWhere(function ($paid) {
                        $paid->where('is_paid', true)
                            ->whereNotNull('deep_response')->where('deep_response', '!=', '')
                            ->where(function ($state) {
                                $state->whereNull('conversation_state')
                                    ->orWhereRaw("JSON_EXTRACT(conversation_state, '$.reading_sent_directly') IS NULL")
                                    ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(conversation_state, '$.reading_sent_directly')) != 'true'");
                            });
                    });
            })->exists();
    }

    /** true = ตอบแล้ว/ซ้ำ/ต้องเงียบ, false = คืน Get Started ให้ flow เดิม */
    protected function processStoryReferral(array $messaging, string $ref): bool
    {
        $senderId = (string) ($messaging['sender']['id'] ?? '');
        if ($senderId === '') {
            return true;
        }
        $slug = substr($ref, strlen('STORY_'));
        $event = $slug !== '' && mb_strlen($slug) <= 191
            ? $this->trackStoryEvent($messaging, 'referral', ['slug' => $slug]) : null;

        // ข้อความ/ปุ่มอื่นใน event เดียวกันมี flow ตอบอยู่แล้ว — เก็บที่มาอย่างเดียว
        if (isset($messaging['message']) || (isset($messaging['postback'])
            && ! in_array($messaging['postback']['payload'] ?? '', ['GET_STARTED', 'get_started'], true))) {
            return true;
        }

        // referral เป็นการกระทำของลูกค้าเอง — ปั๊มหน้าต่างตามเวลา event จริงเท่านั้น
        if ($event?->inbound_at && $event->inbound_at->gt(now()->subHours(24))
            && $event->inbound_at->lte(now()->addMinutes(5))) {
            Cache::put('fb_last_inbound:'.$senderId, true, $event->inbound_at->copy()->addHours(24));
        }
        if (\App\Services\Fortune\TakeoverIngress::intercept('facebook', $senderId, [
            'kind' => 'postback', 'payload' => $ref,
        ]) || $this->isAdminActive($senderId) || $this->banService->getActiveBan('facebook', $senderId)) {
            return true;
        }
        // fallback ห้ามแทรกบิลหรือเปิดหน้าต่าง 24 ชม. ใหม่จาก webhook เก่า
        $timestamp = $messaging['timestamp'] ?? null;
        if ($this->hasPendingStoryReading($senderId) || ! is_numeric($timestamp)
            || $timestamp <= now()->subHours(24)->getTimestampMs()
            || $timestamp > now()->addMinutes(5)->getTimestampMs()) {
            return true;
        }

        return $event ? $this->welcomeStoryVisitor($senderId, $event) : false;
    }

    /**
     * ประมวลผล reaction (ไลก์/หัวใจ/wow ฯลฯ)
     *
     * Flow:
     * 1. Track reaction ลง DB (fortune_post_reactions) — analytics + warm lead
     * 2. ลองส่ง DM ผ่าน Send API ถ้า user อยู่ใน 24hr window
     *    (ถ้าไม่อยู่ → FB 551 → skip — แต่ track ไว้)
     *
     * Facebook policy:
     * - ไม่อนุญาต unsolicited DM ให้ user ที่แค่ reaction alone
     * - Private Replies ใช้กับ comment เท่านั้น (ไม่รองรับ reaction)
     * - ดังนั้นถ้าไม่มี conversation window → skip DM
     *
     * @param  array  $data  Facebook reaction webhook payload
     */
    protected function processReaction(array $data): void
    {
        $fromId = $data['from']['id'] ?? null;
        $postId = $data['post_id'] ?? null;
        $reactionType = $data['reaction_type'] ?? null;
        $verb = $data['verb'] ?? null;
        $fromName = $data['from']['name'] ?? null;

        if (empty($fromId) || empty($postId)) {
            return;
        }

        // ไม่ track reaction จากเพจเอง
        if ($fromId === $this->settings->facebook_page_id) {
            return;
        }

        // ถ้าเพจ remove reaction (verb='remove') → ข้าม ไม่สร้าง record
        if ($verb === 'remove') {
            return;
        }

        // ตรวจว่าเปิด comment engagement ไหม (ใช้ setting เดียวกัน — reaction = engagement)
        if (! $this->settings->isCommentEngagementEnabled()) {
            return;
        }

        try {
            // 1. Track reaction — upsert (กัน duplicate ต่อ post เดียวกัน)
            $reaction = FortunePostReaction::updateOrCreate(
                [
                    'facebook_user_id' => $fromId,
                    'facebook_post_id' => $postId,
                ],
                [
                    'reaction_type' => $reactionType,
                    'verb' => $verb,
                    'user_name' => $fromName,
                    'reacted_at' => now(),
                ]
            );

            Log::info('👍 Reaction tracked', [
                'user_id' => $fromId,
                'post_id' => $postId,
                'type' => $reactionType,
                'is_new' => $reaction->wasRecentlyCreated,
            ]);

            // 2. ลอง DM เฉพาะ reaction ใหม่ (กัน spam ต่อคน) + ยังไม่ได้ลอง
            if (! $reaction->wasRecentlyCreated || $reaction->dm_attempted) {
                return;
            }

            // ลองส่ง DM (จะล้มเหลวถ้า user ไม่อยู่ใน 24hr window — OK skip)
            $this->tryReactionDm($reaction);

        } catch (\Exception $e) {
            Log::warning('processReaction error: '.$e->getMessage(), [
                'user_id' => $fromId,
                'post_id' => $postId,
            ]);
        }
    }

    /**
     * 🌙 (2026-07-31) ส่ง "กล่องดวงรายวัน" นำหน้าข้อความ DM ปกติ
     *
     * USER SPEC: DM กลับหาลูกค้า = กล่องดวงรายวัน (บทความ AI 06:00 ของวันเดียวกัน)
     *   แล้วค่อยต่อด้วยข้อความ DM ปกติอีกหนึ่งกล่อง
     *   ถ้าไม่มีข้อมูลบทความ → เหลือแค่ข้อความ DM ปกติ
     *
     * best-effort ทั้งหมด — กล่องนี้ล้มต้องไม่กระทบ DM ปกติที่ตามมา
     *
     * @param  string  $userId  PSID ปลายทาง
     * @param  string  $name  ชื่อลูกค้า
     *                        ⚠️ ข้อจำกัด FB: ส่งแยกกล่องต้องใช้ messaging_type=RESPONSE ซึ่งติดกฎ 24 ชม.
     *                        (error 10/2018278 "นอกช่วงเวลาที่อนุญาต" และ 551) — คนคอมเมนต์/กดไลก์ส่วนใหญ่
     *                        ไม่เคยทักเพจมาก่อน จึงส่งไม่ผ่าน → ทางเดียวที่ถึงคือรวมไปกับข้อความ DM ปกติ
     * @return string|null ข้อความดวงที่ "ยังไม่ถึงลูกค้า" → ผู้เรียกต้องเอาไปรวมกับ DM ปกติ
     *                     (null = ไม่มีอะไรต้องส่ง หรือส่งแยกกล่องสำเร็จแล้ว)
     */
    protected function sendDailyHoroscopeBox(
        \App\Services\Fortune\FortuneGreetingService $greetingService,
        string $userId,
        string $name
    ): ?string {
        try {
            $box = $greetingService->buildDailyHoroscopeBox($userId, $name, 'facebook');
            if ($box === null) {
                return null;
            }

            // no_default_qr — ห้ามให้ปุ่มแพคเกจลอยมาเกาะกล่องดวง
            // ส่งแยกกล่อง = ใช้ "ฉบับเต็ม" (อยู่ใน 24 ชม. FB หั่นท่อนให้เองได้ ไม่หาย)
            $sent = (bool) $this->facebookService->sendMessage($userId, $box['text'], [
                'messaging_type' => 'RESPONSE',
                'no_default_qr' => true,
            ]);

            if ($sent) {
                Log::info('🌙 DM: ส่งกล่องดวงรายวันสำเร็จ (แยกกล่อง ฉบับเต็ม)', [
                    'user_id' => $userId,
                    'length' => mb_strlen($box['text']),
                ]);

                return null;
            }

            // ยังไม่คืนสิทธิ์ตรงนี้ — เนื้อหาจะถูกส่งต่อผ่าน DM ปกติ (ผู้เรียกรวมให้)
            // คืน "ฉบับย่อ" เพราะต้องอยู่ใน Private Reply เดียว
            Log::info('🌙 DM: แยกกล่องไม่ผ่าน (นอก 24 ชม.) → ส่งคืนฉบับย่อให้รวมกับ DM ปกติ', [
                'user_id' => $userId,
                'full_length' => mb_strlen($box['text']),
                'merge_length' => mb_strlen($box['merge_text']),
            ]);

            return $box['merge_text'];
        } catch (\Throwable $e) {
            // อาจ throw หลังจองสิทธิ์ไปแล้ว → คืนสิทธิ์กันเหนียว
            $greetingService->releaseDailyHoroscopeBoxSlot($userId, 'facebook');

            Log::warning('🌙 DM: ส่งกล่องดวงรายวันล้ม (ข้าม — DM ปกติยังส่งต่อ)', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 🌙 (2026-07-31) โหมด daily — เนื้อ DM + ปุ่ม แยกตามว่า "รู้วันเกิดลูกค้าหรือยัง"
     *
     * รู้แล้ว   → "คำทำนายประจำวัน... ของคุณพร้อมแล้ว จะดูไหม" + ปุ่มเดียว [ดูดวงวันนี้เลย]
     * ยังไม่รู้ → ใช้ข้อความชวนเดิม (จาก pickActive ชุด mode=daily) + ปุ่ม 7 วันเกิด
     *
     * ทั้งสองทางส่งแค่ข้อความสั้น ๆ — คำทำนายฉบับเต็มรอให้กดปุ่มก่อนเสมอ
     * เพราะการกดปุ่มเปิดหน้าต่าง 24 ชม. ของ FB ให้เอง = ข้อความไม่ถูกตัด
     *
     * @return array{message: string|null, quick_replies: array}|null null = ไม่ใช่โหมด daily
     */
    protected function dailyModeDmOverride(string $userId, string $name): ?array
    {
        // 🌐 (2026-11-03) FB web-only — ห้ามชวนบอกวันเกิด/รับดวงฟรีในแชท
        //    ปุ่มเป็นชุดห้องแม่หมอ [เข้าห้องแม่หมอ][พัก 7 วัน][ไม่ต้องส่งอีก] ข้อความคงของผู้เรียก (ชุด web)
        //    (ผู้เรียกทั้ง 2 จุดแยกเส้น web-only ออกไปก่อนแล้ว — ตรงนี้คือกันพลาดชั้นที่สอง)
        if ($this->isFbWebOnlyCustomer($userId)) {
            return [
                'message' => null,
                'quick_replies' => \App\Services\Fortune\WebHandoffCopy::inviteQuickReplies(),
            ];
        }

        try {
            // ⏰ ยังไม่มีบทความของวันนี้ (ก่อน 06:00 / job พัง) → DM กลับไปแบบ classic
            //    ชวน "บอกวันเกิดรับดวงฟรี" ตอนที่ยังไม่มีของ = สัญญาแล้วส่งไม่ได้
            if (! (new \App\Services\Fortune\FortuneBotMode($this->settings))->isDailyServing()) {
                return null;
            }

            $teaser = app(\App\Services\Fortune\FortuneGreetingService::class)
                ->buildDailyReadyTeaser($userId, $name);

            if ($teaser !== null) {
                return [
                    'message' => $teaser,
                    'quick_replies' => FortuneConversationService::dailyShowMineQuickReplies(),
                ];
            }

            // ยังไม่รู้วันเกิด (หรือวันนี้ยังไม่มีบทความ) → คงข้อความชวนเดิมไว้
            //
            // 🎁 (2026-08-07, owner) ปุ่มเปลี่ยนจาก "7 วันเกิด" → "ปุ่มคู่ ฟรี/VIP"
            //   เจ้าของ: "ตอนนี้ลูกค้าเข้าใจว่าดูฟรีคือแบบ 39 บาท"
            //   ปุ่มจันทร์…อาทิตย์ ไม่มีคำว่า "ฟรี" อยู่เลยสักปุ่ม คนที่เพิ่งเห็นครั้งแรก
            //   จึงเหมาว่าเป็นตัวเดียวกับแพคเกจเสียเงิน → กดแล้วมาโวยว่าโดนหลอก
            //   ใหม่: [🎁 รับดวงฟรีประจำวัน] ปุ่มเดียว — อ่านปุ๊บรู้ว่าฟรี
            //   ปุ่ม 7 วันยังอยู่ครบ แค่ย้ายไปโผล่หลังกดปุ่มฟรี (handleDailyFreeStart)
            //
            //   ⚠️ **ตั้งใจไม่ใส่ปุ่ม VIP ตรงนี้** — คำสั่งเดิมของเจ้าของ (ดู withDailyUpgrade)
            //      "ติดปุ่มขายไปกับ DM เย็น ๆ = กลับไปเป็นสแปมที่เพิ่งแก้ไป"
            //      และรอบนี้เจ้าของระบุว่าปุ่มคู่มีไว้ "สำหรับกลุ่มคนที่ตอบดีเอ็มได้ถูก"
            //      = คนที่ตอบกลับมาแล้ว → ปุ่มคู่ใช้ในแชท (dailyFreeEntryQuickReplies)
            return [
                'message' => null,
                'quick_replies' => [FortuneConversationService::dailyFreeStartQuickReply()],
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 🌙 ตั้งธง "ถามวันเกิดไปแล้ว" หลัง DM ชวนส่งสำเร็จ
     *
     * ต้องตั้ง**หลังส่งสำเร็จ**เท่านั้น — ตั้งก่อนแล้ว FB ปฏิเสธ (นอก 24 ชม.)
     * ลูกค้าจะไม่เคยเห็นคำถาม แต่ข้อความถัดไปที่เขาพิมพ์จะถูกตีเป็นคำตอบวันเกิด
     */
    protected function markDailyAskedIfDailyMode(string $userId, bool $sent): void
    {
        if (! $sent) {
            return;
        }

        try {
            // ⏰ ต้องเป็น isDailyServing ไม่ใช่ isDaily — ช่วงก่อน 06:00 DM ส่งแบบ classic
            //    (ไม่ได้ถามวันเกิด) ถ้าตั้งธง ข้อความถัดไปของลูกค้าจะถูกตีเป็นคำตอบวันเกิด
            if (! (new \App\Services\Fortune\FortuneBotMode($this->settings))->isDailyServing()) {
                return;
            }

            $this->conversationService?->markDailyPending('facebook', $userId);
        } catch (\Throwable $e) {
            Log::warning('🌙 Daily: ตั้งธงหลังส่ง DM ไม่สำเร็จ', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 🌙 (2026-07-31) ลูกค้ากดปุ่มวันเกิด (DAILY_BDAY_0..6) ในโหมด daily
     *
     * ทางหลักของโหมดนี้ — ไม่ต้องพึ่ง parser และการกดปุ่ม**เปิดหน้าต่าง 24 ชม.
     * ของ Facebook ให้เอง** จึงส่งคำทำนายเต็มกลับได้ทันที (ต่างจากการยิง DM
     * หาคนเงียบที่โดน error 10/2018278)
     *
     * ⚠️ จงใจไม่เขียน logic เอง แต่แปลงเป็น "ข้อความชื่อวัน" แล้วส่งเข้า
     *    processConversationalMessage → ผ่านด่าน maybeHandleDailyHoroscopeReply
     *    ที่มี guard ครบ 6 ชั้น (โหมด/ช่องทาง/ธง/จ่ายเงินแล้ว/บิลค้าง/กดรัว)
     *    เขียนแยกที่นี่ = ต้อง copy guard มาทั้งชุด แล้วมันจะหลุดกันในอนาคต
     */
    protected function handleDailyBirthdayPick(string $senderId, string $payload): void
    {
        $dayIndex = (int) substr($payload, -1);

        // 🌙 index 7 = พุธกลางคืน (ราหู) — ยังไม่มีปุ่มของตัวเอง แต่รับไว้เผื่อ payload มา
        $dayNames = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์', 'พุธกลางคืน'];

        if (! isset($dayNames[$dayIndex])) {
            return;
        }

        try {
            // กดปุ่ม = ถือว่า "เราถามไปแล้ว" → ตั้งธงให้ด่านขาเข้ารับช่วงต่อ
            $this->conversationService?->markDailyPending('facebook', $senderId);
        } catch (\Throwable $e) {
            Log::warning('🌙 Daily: ตั้งธงจากปุ่มไม่สำเร็จ', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }

        $this->processConversationalMessage($senderId, 'วัน'.$dayNames[$dayIndex]);
    }

    /**
     * 🔔 (2026-07-31) ลูกค้าที่เรารู้วันเกิดแล้ว กดปุ่ม "ดูดวงวันนี้เลย"
     *
     * ตอนนี้หน้าต่าง 24 ชม. เปิดแล้ว (เพราะเพิ่งกดปุ่ม) → ส่งฉบับเต็มได้ครบไม่ถูกตัด
     *
     * ⚠️ ไม่เขียน logic เอง — แปลงเป็นชื่อวันแล้วส่งเข้าด่านเดียวกับปุ่ม 7 วันเกิด
     *    เพื่อให้ผ่าน guard ครบชุด (จ่ายเงินแล้ว/บิลค้าง/กดรัว) ที่เดียว
     *
     * 🚨 (2026-08-04) **ต้องใช้ตัวตัดสิน "รู้วันเกิดไหม" ตัวเดียวกับ buildDailyReadyTeaser()**
     *    ปุ่มนี้ถูกยื่นตอน teaser ตอบว่ารู้ — ถ้าตรงนี้ตัดสินด้วยเกณฑ์ที่แคบกว่า
     *    ลูกค้าจะกดปุ่มแล้วโดนถามวันเกิดใหม่ = ปุ่มตาย ซึ่งแย่กว่าไม่มีปุ่มเลย
     */
    protected function handleDailyShowMine(string $senderId, ?string $askBirthdayMessage = null): void
    {
        $dayNames = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์', 'พุธกลางคืน'];

        try {
            $dayIndex = \App\Models\FortuneUserCredit::findBirthDayIndex($senderId, 'facebook');

            if ($dayIndex === null || ! isset($dayNames[$dayIndex])) {
                // ไม่ควรเกิด (ปุ่มนี้ขึ้นเฉพาะคนที่เรารู้วันเกิด) — แต่ถ้าเกิดต้องไม่เงียบ
                // 🎁 (2026-08-07) ปุ่ม "รับดวงฟรีประจำวัน" ใช้ทางนี้เป็นทางหลัก จึงส่งถ้อยคำ
                //    ของตัวเองเข้ามา — คนกดปุ่มฟรีคือคนที่เรายังไม่เคยถาม ห้ามพูดว่า "อีกครั้ง"
                $this->conversationService?->markDailyPending('facebook', $senderId);

                $askText = $askBirthdayMessage
                    ?? '🌙 ขอทราบวันเกิดอีกครั้งได้ไหมคะ เดี๋ยวแม่หมอเปิดดวงวันนี้ให้ฟรีเลย';

                // 🃏 (2026-08-26) การ์ด 7 วันเกิดมีรูป — เจ้าของสั่ง "ถ้ากด ก็แยกเป็นการ์ดวันทั้ง 7"
                //
                //   รูปเจนไว้แล้วตั้งแต่ 2026-08-23 แต่ต่อเข้า**หน้าเว็บอย่างเดียว**
                //   (_birth-day-card.blade.php) ⇒ ในแชทยังเป็นปุ่มข้อความล้วนมาตลอด
                //   ไฟล์ที่ใช้ในแชทเป็น .jpg (แปลงจาก .webp ที่ LINE ไม่รองรับ)
                //
                //   ✅ มาถึงตรงนี้ได้ = ลูกค้าเพิ่งกดปุ่ม ⇒ หน้าต่าง 24 ชม. เปิดแล้ว
                //      ยิงได้ 2 กล่อง (คำถาม → การ์ด) ต่างจาก DM ตอบคอมเมนต์ที่ได้กล่องเดียว
                if (! empty($this->settings?->birth_day_cards_enabled)) {
                    try {
                        $dayCards = app(\App\Services\Fortune\FortuneEntryCardBuilder::class)->facebookDays();

                        if ($dayCards !== null) {
                            // กล่องที่ 1 = คำถาม (ไม่แนบปุ่ม — ปุ่มวันเกิดอยู่บนการ์ดในกล่องถัดไป)
                            $askSent = (bool) $this->facebookService?->sendMessage($senderId, $askText);

                            if ((bool) $this->facebookService?->sendButtonTemplate($senderId, $dayCards)) {
                                return;
                            }

                            // 🚨 การ์ดล้มทั้งที่คำถามออกไปแล้ว → ห้ามส่งคำถามซ้ำ (ถามซ้ำ 2 รอบ = แย่กว่าไม่มีการ์ด)
                            //    ยื่นแค่ปุ่มพร้อมบรรทัดสั้น ท่าเดียวกับ $introSent ของการ์ดแพคเกจ
                            if ($askSent) {
                                $this->facebookService?->sendQuickReplies(
                                    $senderId,
                                    'เลือกวันเกิดของเจ้าชะตาด้านล่างได้เลยค่ะ 👇',
                                    FortuneConversationService::dailyBirthdayQuickReplies(),
                                    ['messaging_type' => 'RESPONSE']
                                );

                                return;
                            }
                        }
                    } catch (\Throwable $cardErr) {
                        // การ์ดพังต้องไม่ทำให้ลูกค้าไม่ได้ถูกถามวันเกิด — ตกไปปุ่มเดิมด้านล่าง
                        Log::warning('🃏 Daily: การ์ด 7 วันเกิดล้ม → ใช้ปุ่มข้อความเดิม', [
                            'user_id' => $senderId,
                            'error' => $cardErr->getMessage(),
                        ]);
                    }
                }

                $this->facebookService?->sendQuickReplies(
                    $senderId,
                    $askText,
                    FortuneConversationService::dailyBirthdayQuickReplies(),
                    ['messaging_type' => 'RESPONSE']
                );

                return;
            }

            $this->conversationService?->markDailyPending('facebook', $senderId);
            $this->processConversationalMessage($senderId, 'วัน'.$dayNames[$dayIndex]);
        } catch (\Throwable $e) {
            Log::warning('🔔 Daily: ปุ่มดูดวงวันนี้ล้ม', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 🎁 (2026-08-07) ลูกค้ากดปุ่ม "รับดวงฟรีประจำวัน" (DAILY_FREE_START)
     *
     * เจ้าของสั่ง: "ให้กด แล้วแยกไปถามวันเกิดเพื่อรับคำทำนายฟรี
     * แล้วค่อยเนียนปิดขายแบบ ดูดวงละเอียดมีค่าครู"
     *
     * สเต็ปที่ 1 ของเส้นฟรี — ปุ่ม 7 วันเกิดจะโผล่ตรงนี้ (ไม่ใช่ยิงใส่ตั้งแต่ DM แรก)
     *
     * ⚠️ ไม่เขียน logic เอง — ใช้ handleDailyShowMine ตัวเดียวกับปุ่ม "ดูดวงวันนี้เลย"
     *    เพื่อให้ผ่าน guard ครบชุด (จ่ายเงินแล้ว / บิลค้าง / กดรัว) ที่เดียว
     *    ต่างกันแค่ถ้อยคำตอนยังไม่รู้วันเกิด — คนกดปุ่มนี้คือคนที่เรายังไม่เคยถาม
     *
     * ส่วน "ปิดขายแบบเนียน" ไม่ต้องทำที่นี่ — buildDailyHoroscopeReply แนบปุ่ม
     * [👑 VIP มีค่าครู] ต่อท้ายคำทำนายฟรีให้อยู่แล้ว (จังหวะที่ลูกค้าสนใจที่สุด)
     */
    protected function handleDailyFreeStart(string $senderId): void
    {
        Log::info('🎁 Daily: กดปุ่มรับดวงฟรีประจำวัน', ['user_id' => $senderId]);

        $this->handleDailyShowMine(
            $senderId,
            "🌙 ได้เลยค่ะ ดวงประจำวันนี้แม่หมอเปิดให้ฟรี ไม่มีค่าใช้จ่าย\nเจ้าชะตาเกิดวันอะไรคะ กดเลือกด้านล่างได้เลย ✨"
        );
    }

    /**
     * ลองส่ง DM ให้ user ที่กด reaction (เฉพาะถ้าอยู่ใน 24hr conversation window)
     *
     * ใช้ Send API RESPONSE — ถ้าล้มเหลวด้วย error 551 (user not available)
     * → skip ไม่ fallback MESSAGE_TAG เพราะ reaction อย่างเดียวไม่เพียงพอให้ FB อนุญาต tag
     */
    /**
     * ⏱️ ยังส่ง DM ตรงหาคนนี้ได้ไหม (อยู่ในกรอบ 24 ชม. ของ Facebook หรือเปล่า)
     *
     * Facebook ให้ส่งข้อความหาผู้ใช้ได้เฉพาะภายใน 24 ชม. นับจากที่ "เขาทักเพจเอง"
     * การกดไลก์/คอมเมนต์ **ไม่นับ** ว่าเปิดกรอบ
     *
     * เช็ค 2 แหล่งแล้ว OR กัน เพราะแต่ละอันมีจุดบอดคนละแบบ:
     * - Cache `fb_last_inbound:` — แม่นที่สุด ปั๊มบนสุดของ processMessage ก่อน early return
     *   ทุกจุด แต่หายเมื่อ deploy รัน cache:clear
     * - `fortune_contact_signals.last_seen_at` — อยู่ถาวรใน DB แต่ record() ถูกเรียกท้ายเมธอด
     *   โดยมี return; คั่นก่อนหน้า 13 จุด ⇒ ข้อความบางส่วนไม่ถูกบันทึก
     *
     * @return bool true = ส่งได้ (หรือเช็คไม่ได้ → ปล่อยผ่าน ไม่ตัดฟีเจอร์ทิ้ง)
     */
    protected function canReceiveDirectDm(string $userId): bool
    {
        if (Cache::has('fb_last_inbound:'.$userId)) {
            return true;
        }

        try {
            return \App\Models\FortuneContactSignal::where('platform', 'facebook')
                ->where('platform_user_id', $userId)
                ->where('last_seen_at', '>=', now()->subHours(24))
                ->exists();
        } catch (\Throwable $e) {
            // เช็คไม่ได้ → fail-open ดีกว่าเงียบใส่ลูกค้า
            Log::debug('canReceiveDirectDm: เช็คไม่ได้ ปล่อยผ่าน: '.$e->getMessage());

            return true;
        }
    }

    protected function tryReactionDm(FortunePostReaction $reaction): void
    {
        $reaction->dm_attempted = true;
        $userId = $reaction->facebook_user_id;

        try {
            // 🚫 (2026-08-09) ยิงเฉพาะคนที่ยังอยู่ในกรอบ 24 ชม. — ไม่งั้น "ยิงตกน้ำ"
            //   คนกดไลก์ไม่มี comment_id ⇒ ใช้ Private Reply ข้ามกรอบ 24 ชม. ไม่ได้
            //   (กฎนี้ยืนยันแล้วใน incident 2026-07-31 — ทางเดียวคือ Private Reply)
            //   ของเดิมยิงเลยแล้วปล่อยล้ม: วันเดียว 2,327 ครั้ง สำเร็จ 4 = 0.17%
            //   FB เห็นเพจยิง API พังรัวๆ = สัญญาณสแปม → เคยโดน #2022 จำกัดสิทธิ์มาแล้ว
            //   เช็คก่อนยิง = DM ที่ส่งถึงจริงยังได้ครบเท่าเดิม ตัดเฉพาะที่ไม่มีทางถึง
            if (! $this->canReceiveDirectDm($userId)) {
                Log::info('👍 Reaction DM ข้าม — อยู่นอกกรอบ 24 ชม. (ไม่ยิง API กันสัญญาณสแปม)', [
                    'user_id' => $userId,
                    'post_id' => $reaction->facebook_post_id,
                ]);
                $reaction->dm_success = false;
                $reaction->save();

                return;
            }

            // 🔒 (2026-05-21) 24h rolling cooldown (reverted จาก 3-day — คนเงียบเลย)
            //    DB query — ถ้า user คนนี้ได้รับ DM (reaction OR comment) ใน 24 ชม.
            //    ที่ผ่านมา → ข้าม. ใช้ now()->subHours(24) (rolling)
            //    🚨 (2026-08-23) ต้องใช้ hasDmRecently ไม่ใช่ hasEngagedRecently
            //       หลังแยกนับ DM/คอมเมนต์ มีแถวที่ "ตอบคอมเมนต์อย่างเดียว ไม่ได้ DM" แล้ว
            //       ถ้ายังนับทุกแถว = คนที่แค่ได้คำตอบใต้คอมเมนต์จะถูกตัดสิทธิ์ DM ทั้งที่ยังไม่เคยได้
            //    🏬 (2026-08-27) โควตา DM ผูกกับเพจนี้ชัดเจน ไม่พึ่งว่า PSID แยกเพจให้เอง
            $hasRecentReactionDm = FortunePostReaction::hasDmSuccessRecently(
                $userId, 24, \App\Services\Fortune\FortunePageContext::currentId()
            );
            $hasRecentCommentDm = FortuneCommentEngagement::hasDmRecently(
                $userId, 24, \App\Services\Fortune\FortunePageContext::currentId()
            );

            if ($hasRecentReactionDm || $hasRecentCommentDm) {
                Log::info('👍 Reaction DM ข้าม — user คนนี้ได้รับ DM ใน 24 ชม. ล่าสุดแล้ว', [
                    'user_id' => $userId,
                    'post_id' => $reaction->facebook_post_id,
                    'reason' => $hasRecentReactionDm ? 'recent_reaction_dm' : 'recent_comment_dm',
                ]);
                $reaction->dm_success = false;
                $reaction->save();

                return;
            }

            // 🚫 ถ้าลูกค้ากำลังคุยกับบอท (มี active reading) → ห้ามส่ง DM "ขอบคุณที่กดไลก์"
            //    แทรก เพราะจะทำให้ลูกค้างง (กำลังคุยเรื่องดูดวงอยู่แล้ว)
            try {
                $hasActive = FortuneReading::activeConversation($userId)->exists();
                if ($hasActive) {
                    Log::info('👍 Reaction DM ข้าม — user กำลังคุยกับบอทอยู่', [
                        'user_id' => $userId,
                    ]);
                    $reaction->dm_success = false;
                    $reaction->save();

                    return;
                }
            } catch (\Throwable $e) {
                // ถ้า query ล้ม → ดำเนินการต่อ best-effort (ไม่ควรบล็อก reaction DM)
                Log::debug('tryReactionDm: active check failed (non-blocking): '.$e->getMessage());
            }

            // 🌙 (2026-05-25) USER RULE: ห้าม DM ลูกค้าที่ดูดวงสำเร็จในเดือนเดียวกันแล้ว
            //    กดไลก์/reaction → ไม่ส่งทักทาย daily horoscope ซ้ำ (ลูกค้าจ่ายแล้วเดือนนี้)
            //    เหตุผล: ลูกค้าดูเสร็จ → DM ใหม่ = สแปม. ลูกค้ายังติดต่อมาเองได้ตลอด
            // 🚫 (2026-08-01) กันซ้ำ 7 วันแบบทบ — เลิกใช้กฎ "เดือนปฏิทิน" แล้ว
            //    owner: "อยากเปลี่ยนเป็น 7 วันแทน ไม่เอา 1 เดือนแล้ว ลบกฎเก่าทิ้งไป"
            if (FortuneReading::hasPaidReadingWithinDays($userId)) {
                Log::info('👍 Reaction DM ข้าม — user เพิ่งดูดวงแบบจ่ายเงิน (no re-pitch)', [
                    'user_id' => $userId,
                    'post_id' => $reaction->facebook_post_id,
                    'month' => now()->format('Y-m'),
                ]);
                $reaction->dm_success = false;
                $reaction->save();

                return;
            }

            // 🔕 (2026-06-06) เคารพปุ่ม opt-out/snooze (กด "พัก 7 วัน" / "ไม่ต้องส่งอีก")
            if (! \App\Models\FortuneUserCredit::canReceiveOutbound($userId, 'facebook')) {
                Log::info('🔕 Reaction DM ข้าม — ลูกค้าเลือกพัก/ไม่รับ DM', [
                    'user_id' => $userId,
                ]);
                $reaction->dm_success = false;
                $reaction->save();

                return;
            }

            // 🌙 (2026-05-21) Daily Horoscope greeting — แทน returning-user variants เดิม
            //    มี birth_date ใน DB → ส่งดวงประจำวันตาม day_of_birth
            //    ไม่มี → ทักทายชวนดูดวง + promise ส่งดวงฟรีหลังจากนั้น
            $userName = $reaction->user_name ?? null;
            if (empty($userName)) {
                // ลอง lookup จาก past reading
                $userName = \App\Models\FortuneReading::where('facebook_user_id', $userId)
                    ->whereNotNull('facebook_user_name')
                    ->latest('updated_at')
                    ->value('facebook_user_name');
            }

            // 🌍 (2026-06-07) reaction มักไม่มีชื่อใน webhook → ดึงโปรไฟล์ (cached 24hr)
            //   เพื่อให้ "ตัวกรองต่างชาติแบบดูชื่อเป็นหลัก" ทำงานได้ + ช่วย personalize greeting
            if (empty($userName)) {
                try {
                    $prof = $this->facebookService->getUserProfile($userId);
                    if (is_array($prof) && ! empty($prof['name'])) {
                        $userName = $prof['name'];
                    }
                } catch (\Throwable $e) {
                    Log::debug('tryReactionDm: getUserProfile failed (non-blocking): '.$e->getMessage());
                }
            }

            // 🌍 (2026-06-07) ตัวกรองกลุ่มเป้าหมาย — เลือกส่ง/ไม่ส่งตามสัญชาติ (ต่างชาติ) + อายุ
            //   reaction ไม่มีข้อความ → ใช้ชื่อโปรไฟล์เป็นสัญญาณหลัก
            $audience = \App\Services\Fortune\FortuneAudienceFilter::evaluate(
                'facebook', $userId, $userName, null, $this->settings
            );
            if (! $audience['allow']) {
                Log::info('🌍 Reaction DM ข้าม — ไม่ผ่านตัวกรองกลุ่มเป้าหมาย', [
                    'user_id' => $userId,
                    'reason' => $audience['reason'],
                ]);
                $reaction->dm_success = false;
                $reaction->save();

                return;
            }

            // 🌐 (2026-11-03) FB web-only — DM ชวนเข้าห้องแม่หมอเท่านั้น
            //    ไม่มีกล่องดวงรายวัน ไม่มีแบนเนอร์ (อาจมีราคา) ไม่ตั้งธงรอวันเกิด
            if ($this->isFbWebOnlyCustomer($userId)) {
                $reaction->dm_success = $this->sendFbWebOnlyReactionInvite($userId, $userName);
                $reaction->save();

                return;
            }

            $greetingService = app(\App\Services\Fortune\FortuneGreetingService::class);
            $message = $greetingService->buildDailyHoroscopeGreeting($userId, $userName ?? 'คุณ');

            // 🌙 (2026-07-31) กล่องดวงรายวันนำหน้า (บทความ AI 06:00 ของวันเดียวกัน)
            //   คืน null เมื่อ: สวิตช์ปิด / ส่งไปแล้ววันนี้ / วันนี้ยังไม่มีบทความ / ส่งแยกกล่องสำเร็จ
            //   คืนข้อความ = แยกกล่องไม่ผ่าน (นอก 24 ชม.) → รวมเข้ากับ DM ปกติด้านล่าง
            $pendingHoroscope = $this->sendDailyHoroscopeBox($greetingService, $userId, $userName ?? 'คุณ');

            // ⚠️ ไม่ใส่ Quick Reply ปุ่มขาย/ดูดวง — ให้ลูกค้าพิมพ์ตอบเอง (ตอบอะไรก็ทำนายฟรี)
            $quickReplies = [];

            // 💬 (2026-06-06) WEEKLY IMAGE DEDUP → TEXT INVITE ROTATION
            //   ได้รูปแบนเนอร์ในสัปดาห์นี้แล้ว → ไม่ส่งรูปซ้ำ ส่งข้อความชวนแบบสุ่มแทน (USER SPEC)
            $inviteMessage = \App\Models\FortuneInviteMessage::resolveFor($userId, 'facebook', 'reaction');
            $useInviteText = $inviteMessage !== null;
            if ($useInviteText) {
                // 🔗 (2026-07-28) ส่ง psid ด้วย — ข้อความชุด transfer ใช้ {{web_link}} ที่สร้างต่อคน
                $message = $inviteMessage->render($userName ?? 'คุณ', $userId, 'facebook');
                // 🔘 แนบ 3 ปุ่ม: ดูดวงเลย / พัก 7 วัน / ไม่ต้องส่งอีก
                $quickReplies = \App\Models\FortuneInviteMessage::quickReplies();
            }

            // 🌙 (2026-07-31) โหมด daily — เนื้อ DM + ปุ่ม แยกตามว่ารู้วันเกิดลูกค้าหรือยัง
            if ($daily = $this->dailyModeDmOverride($userId, $userName ?? 'คุณ')) {
                $quickReplies = $daily['quick_replies'];
                if ($daily['message'] !== null) {
                    $message = $daily['message'];
                }
            }

            // 🌙 (2026-07-31) แยกกล่องไม่ผ่าน → รวมเนื้อดวงไว้หน้าข้อความ DM ปกติ
            //   reaction path ส่ง text เสมอ (แบนเนอร์เป็นภาพแยก) จึงรวมได้ทุกกรณี
            if ($pendingHoroscope !== null) {
                $message = $pendingHoroscope."\n\n———\n\n".$message;
                Log::info('🌙 DM: รวมดวงรายวันเข้ากับ DM ปกติ (reaction)', [
                    'user_id' => $userId,
                    'merged_length' => mb_strlen($message),
                ]);
            }

            // 🖼️ ส่งแบนเนอร์ก่อน text (ถ้าเปิดใน admin) — ข้ามถ้าได้รูปสัปดาห์นี้แล้ว
            //   👤 (2026-05-14) ส่งเฉพาะลูกค้าใหม่ — pass platform+userId เพื่อ skip ลูกค้าเก่า
            if ($this->bannerService && ! $useInviteText) {
                $reactionImgSent = $this->bannerService->sendBannerThenWait(
                    fn ($url) => $this->facebookService->sendImage($userId, $url),
                    'reaction',
                    'facebook',
                    $userId
                );
                // 💬 มาร์คว่าได้รูปสัปดาห์นี้แล้ว → ครั้งถัดไป swap เป็นข้อความชวน
                if ($reactionImgSent) {
                    \App\Models\FortuneUserCredit::markImageSent($userId, 'facebook');
                }
            }

            $success = $this->facebookService->sendQuickReplies(
                $userId,
                $message,
                $quickReplies,
                ['messaging_type' => 'RESPONSE']
            );

            // 🔓 รวมดวงไปแล้วแต่ DM ปกติก็ยังส่งไม่ผ่าน → คืนสิทธิ์ ไม่ให้ลูกค้าเสียฟรี
            if (! $success && $pendingHoroscope !== null) {
                $greetingService->releaseDailyHoroscopeBoxSlot($userId, 'facebook');
            }

            // 🌙 โหมด daily — ถามวันเกิดไปแล้ว ตั้งธงรอคำตอบ (เฉพาะเมื่อส่งถึงจริง)
            $this->markDailyAskedIfDailyMode($userId, (bool) $success);

            // 💬 บันทึกสถิติข้อความชวน เมื่อ DM ส่งสำเร็จ
            if ($success && $useInviteText && $inviteMessage) {
                $inviteMessage->recordSend();
            }

            $reaction->dm_success = (bool) $success;
            $reaction->save();

            if ($success) {
                Log::info('✅ Reaction DM sent (daily horoscope greeting)', [
                    'user_id' => $userId,
                    'post_id' => $reaction->facebook_post_id,
                ]);
            } else {
                Log::info('ℹ️ Reaction DM skipped (user not in 24hr window)', [
                    'user_id' => $userId,
                ]);
            }
        } catch (\Exception $e) {
            $reaction->dm_success = false;
            $reaction->save();

            Log::debug('tryReactionDm: '.$e->getMessage(), [
                'user_id' => $userId,
            ]);
        }
    }

    /**
     * มีคนมาตอบใน "เธรดที่บอทคุยอยู่" หรือเปล่า
     *
     * ทำไมต้องรู้:
     * ตั้งแต่เปลี่ยนคำตอบให้ลงท้ายด้วยคำถาม ("เกิดวันอะไรคะ") จะมีคนตอบกลับ
     * คนกลุ่มนี้คือ **คนที่สนใจที่สุด** — ตอบคำถามเราแปลว่าอยากคุยต่อ
     * แต่ด่าน `hasEngagedRecently(24h)` จะตัดทิ้งเพราะเพิ่ง engage เขาไปเมื่อกี้
     * ⇒ ถามแล้วเงียบใส่ = แย่กว่าไม่ถามเลย
     *
     * ชื่อเมธอดคงไว้ตามเดิมเพื่อไม่ให้ caller ต้องแก้ แต่ความหมายที่ถูกคือ
     * "คอมเมนต์นี้อยู่ในเธรดที่บอทเคยตอบไว้" ไม่ใช่ "ตอบกลับบอทโดยตรง"
     * (เหตุผลอยู่ในตัวเมธอด — Facebook มีคอมเมนต์แค่ 2 ชั้น)
     *
     * @param  array  $comment  payload จาก webhook (`$change['value']`)
     * @return bool true = มีคนตอบในเธรดที่บอทคุยอยู่
     */
    protected function isReplyToOurComment(array $comment): bool
    {
        $parentId = $comment['parent_id'] ?? null;
        $postId = $comment['post_id'] ?? null;

        if (empty($parentId)) {
            return false;
        }

        // 🚨 (2026-08-22) กับดักที่ทำให้ด่านกันสแปมถูกข้ามทั้งเพจ
        //
        //    Facebook ใส่ `parent_id` มา **ทุกคอมเมนต์** ไม่ใช่เฉพาะการตอบกลับ:
        //      - คอมเมนต์ระดับบน  → parent_id = id ของ "โพส"
        //      - ตอบกลับคอมเมนต์  → parent_id = id ของ "คอมเมนต์แม่"
        //
        //    เดิมเช็คแค่ว่า "มี parent_id ไหม" แล้วถาม Graph ว่าใครเป็นเจ้าของ
        //    → คอมเมนต์ระดับบนไปถามเจ้าของ "โพส" ซึ่งก็คือเพจเราเอง → true ทุกอัน
        //    ผลคือคนคอมเมนต์ธรรมดาถูกนับเป็น "ตอบคำถามเรา" แล้วข้ามด่าน 24 ชม.
        //    (ยืนยันบน prod: ดึงคอมเมนต์ 4 อันที่ถูกนับ ทุกอันไม่มี `parent` เลย)
        //
        //    ⚡ ตัวนี้เป็นแค่ **ทางลัดตัดงานฐานข้อมูล** ไม่ใช่ด่านชี้ขาด
        //       เพราะยังไม่เคยพิสูจน์ว่า parent_id กับ post_id เป็นรูปแบบเดียวกันเป๊ะ
        //       ถ้ารูปแบบตรง → ตัดคอมเมนต์ระดับบน (ส่วนใหญ่) ออกก่อนโดยไม่ต้องแตะ DB
        //       ถ้าไม่ตรง → หลุดไปให้ด่านชี้ขาดข้างล่างตัดสิน ผลลัพธ์ยังถูกอยู่ดี
        //       (id ของโพสไม่มีทางไปตรงกับ facebook_comment_id ในตาราง engagement)
        if (! empty($postId) && (string) $parentId === (string) $postId) {
            return false;
        }

        // 🧵 ด่านชี้ขาด — "คอมเมนต์แม่ตัวนี้ คือตัวที่บอทเคยเข้าไปตอบไว้หรือเปล่า"
        //
        //    ⚠️ ห้ามเช็คว่า `parent.from.id === pageId` — ฟังดูตรงไปตรงมาแต่**ไม่มีวันเป็นจริง**
        //
        //    เหตุผล: คอมเมนต์บน Facebook มีแค่ **2 ชั้น** (บนสุด + ลูก)
        //    บอทตอบลูกค้าด้วย POST /{comment}/comments ⇒ คำตอบบอทเป็น "ลูก" เสมอ
        //    ไม่เคยเป็นคอมเมนต์บนสุด
        //    พอลูกค้ากดตอบกลับที่คำตอบของบอท FB ไม่ได้สร้างชั้นที่ 3
        //    แต่วางเป็นลูกของ **คอมเมนต์บนสุด** ซึ่งเป็นของลูกค้าเอง
        //    ⇒ parent.from = ลูกค้า ไม่ใช่เพจเรา ตลอดกาล
        //
        //    (ยืนยันกับของจริงบน prod: ดึงลูกของ 6 เธรดที่บอทตอบไป
        //     ทุกเธรดมีลูกแค่ตัวเดียวคือคำตอบของบอท และไม่มีใครเป็นลูกของบอทเลย)
        //
        //    ตัวแยกที่ถูกจึงเป็น "เธรดนี้บอทอยู่ด้วยไหม" ซึ่งเรารู้อยู่แล้วในฐานข้อมูล
        //    `fortune_comment_engagements.facebook_comment_id` = คอมเมนต์ที่บอทเข้าไปตอบ
        //    ⇒ ถ้า parent_id ตรงกับแถวใดแถวหนึ่ง = มีคนมาตอบในเธรดที่บอทคุยอยู่
        //
        //    ข้อดี: ไม่ต้องยิง Graph เลยสักครั้ง เร็วกว่าและไม่มีโควตาให้กังวล
        return FortuneCommentEngagement::where('facebook_comment_id', $parentId)->exists();
    }

    protected function processComment(array $comment): void
    {
        $message = $comment['message'] ?? '';
        $fromId = $comment['from']['id'] ?? null;
        $commentId = $comment['comment_id'] ?? null;

        if (empty($fromId)) {
            return;
        }

        // 🛡️ Link Spam Moderation — เจอลิงก์ภายนอกในคอมเมนต์ → บล็อกคนโพสต์ + แจ้งแอดมิน
        //    — ตรวจก่อน auto-like + engagement → ถ้าจัดการแล้วก็จบ flow (ห้าม DM ชวนสแปมเมอร์)
        //    — ข้ามถ้าคอมจากเพจเอง
        //    — ส่ง $comment ทั้งก้อน (ไม่ใช่แค่ข้อความ) เพราะต้องใช้ post_id + ชื่อ + attachment
        //    ⚠️ ข้าม verb='remove' — คอมเมนต์ถูกลบไปแล้ว จะบล็อกคนเพราะของที่ไม่มีอยู่ไม่ได้
        //       (processReaction เช็ค verb อยู่แล้ว แต่ processComment เดิมไม่เคยเช็ค)
        if (! empty($commentId)
            && ($comment['verb'] ?? 'add') !== 'remove'
            && ($this->settings->auto_hide_link_comments ?? false)
            && $fromId !== ($this->settings->facebook_page_id ?? null)) {
            if ($this->moderateLinkComment($comment)) {
                return; // จัดการแล้ว → ไม่ต้องทำ engagement ต่อ
            }
        }

        // 🌊 (2026-08-09) กันสแปมคอมเมนต์รัว — คอมเกินกำหนดในโพสต์เดียว = แบนไว้ก่อน
        //    แยก gate จาก auto_hide_link_comments เพราะเป็นคนละความผิดกัน
        if (! empty($commentId) && $fromId !== ($this->settings->facebook_page_id ?? null)) {
            if ($this->moderateCommentFlood($comment)) {
                return;
            }
        }

        // 👍 Auto-like ทุกคอมเม้นต์ที่มาจาก user (ไม่ใช่จากเพจเอง) — ก่อนบอทตอบคอมเมนต์
        //    ทำตรงนี้ (ตอนรับ webhook) ⇒ ไลค์ขึ้นก่อนคำตอบเสมอ เพราะคำตอบไปทำใน job ทีหลัง
        //    — ครั้งเดียวต่อ comment_id / circuit breaker รายสาขา → อยู่ใน likeComment() แล้ว
        //    — best-effort: ล้มยังไป flow ต่อได้
        //    — ข้ามคอมเมนต์ที่ถูกลบ (verb=remove) และคอมเมนต์สแปม (ถูก moderate + return ไปก่อนหน้านี้)
        //
        // 🐛 (2026-11-06) ของเดิมล้มทุกครั้ง (~927/วัน) ไม่ใช่เพราะ scope แต่ยิงผิด endpoint
        //    (/reactions สร้าง reaction ไม่ได้) — ดูรายละเอียดที่ FacebookWebhookService::likeComment
        if (! empty($commentId)
            && ($comment['verb'] ?? 'add') !== 'remove'
            && $fromId !== ($this->settings->facebook_page_id ?? null)) {
            // 📇 จำว่าใครเป็นเจ้าของคอมเมนต์นี้ — ให้ Private Reply ทุก path รู้ว่ากำลังยิงหาใคร
            //    (คนที่ Meta ตอบ 10903 จะถูกพักไม่ให้ยิงซ้ำ — ดู FacebookWebhookService::rememberCommentAuthor)
            $this->facebookService->rememberCommentAuthor($commentId, (string) $fromId);

            try {
                $this->facebookService->likeComment($commentId);
            } catch (\Throwable $e) {
                Log::debug('likeComment ล้ม (non-blocking): '.$e->getMessage());
            }
        }

        // ตรวจสอบว่าเป็นคำขอดูดวงเชิงลึกหรือพื้นฐาน
        $isDeepRequest = $this->facebookService->isDeepReadingRequest($message);
        $questions = $this->facebookService->parseQuestions($message);

        if (empty($questions)) {
            // ไม่ใช่คำสั่งดูดวง → ลอง engage ชวนดูดวง
            $this->handleCommentEngagement($comment);

            return;
        }

        // 🌐 (2026-11-03) FB web-only — คอมเมนต์ "ดูดวง ..." ห้าม dispatch ProcessFortuneTelling
        //    (ทำนายใต้คอมเมนต์/ใน inbox = ดูดวงบน FB) → Private Reply ชวนเข้าห้องแม่หมอแทน
        //    ข้ามคอมเมนต์ที่ถูกลบ (verb=remove) และคอมเมนต์ของเพจเอง
        if ($this->isFbWebOnlyCustomer((string) $fromId)) {
            if (! empty($commentId)
                && ($comment['verb'] ?? 'add') !== 'remove'
                && $fromId !== ($this->settings->facebook_page_id ?? null)) {
                $this->sendFbWebOnlyCommentEngagement($comment, true, $this->commentReplyAllowedForCurrentPage(), true);
            }

            return;
        }

        // แยกวันเกิดจากข้อความ (ถ้ามี)
        $birthDate = $this->facebookService->parseBirthDate($message);

        // ตรวจสอบ limit ตามประเภทคำขอ
        if ($isDeepRequest && $this->settings->isDeepReadingEnabled()) {
            $deepLimitCheck = $this->facebookService->checkDeepFreeLimit($fromId);

            if ($deepLimitCheck['has_reached_limit']) {
                // ✅ ครบ limit → ใช้ engagement template ชวนดูดวงแทนการส่ง limit message
                Log::info('🚫 Deep limit reached → redirect to engagement', [
                    'user_id' => $fromId,
                ]);
                $this->handleCommentEngagement($comment);

                return;
            }

            $this->processFortuneTelling($comment, $questions, true, true, null, $birthDate);
        } else {
            $limitCheck = $this->facebookService->checkFreeLimit($fromId);

            if ($limitCheck['has_reached_limit']) {
                // ✅ ครบ limit → ใช้ engagement template ชวนดูดวงแทนการส่ง limit message
                Log::info('🚫 Free limit reached → redirect to engagement', [
                    'user_id' => $fromId,
                ]);
                $this->handleCommentEngagement($comment);

                return;
            }

            $this->processFortuneTelling($comment, $questions, true, false, null, $birthDate);
        }
    }

    /**
     * 🛡️ ตรวจลิงก์ภายนอกในคอมเมนต์ → บล็อกคนโพสต์ + บันทึกให้แอดมินไปลบคอมเมนต์เอง
     *
     * ทำไมต้องบล็อกคน ไม่ใช่ซ่อนคอมเมนต์:
     * Page token ยังไม่มีสิทธิ์ `pages_manage_engagement` (ติด App Review — ยิง OAuth
     * แล้วถูกปฏิเสธซ้ำ 3 ครั้ง) ⇒ `hideComment()` fail ทุกครั้ง
     * แต่ `blockPageUser()` ใช้ `pages_manage_metadata` ที่ **เรามีอยู่แล้ว** และ block
     * ระดับเพจจริง = ห้าม DM + ห้ามคอมเมนต์/โพสต์ ⇒ หยุดสแปมได้ทันทีโดยไม่ต้องรอ Meta
     *
     * 🚨 นโยบายจากเจ้าของ (2026-08-09): **บล็อกทันทีครั้งแรก ไม่เว้นแม้แต่คนที่จ่ายเงิน**
     *    เพราะมีคนยอมจ่ายเพื่อให้ได้สิทธิ์โพสต์ก่อกวน → จึงจงใจไม่มี whitelist ผู้จ่าย
     *    ความเสี่ยงบล็อกพลาดรับด้วย "หน้าจัดการ + ปุ่มปลดบล็อก" แทน
     *
     * @param  array<string, mixed>  $comment  payload จาก webhook (field=feed, item=comment)
     * @return bool true = จัดการแล้ว (caller ต้องหยุด flow) / false = ไม่มีลิงก์ หรือ log_only
     */
    protected function moderateLinkComment(array $comment): bool
    {
        $commentId = (string) ($comment['comment_id'] ?? '');
        $message = (string) ($comment['message'] ?? '');
        $fromId = (string) ($comment['from']['id'] ?? '');
        $fromName = $comment['from']['name'] ?? null;
        $postId = $comment['post_id'] ?? null;

        if ($commentId === '' || $fromId === '') {
            return false;
        }

        $whitelist = $this->settings->link_whitelist_domains ?? [];
        if (! is_array($whitelist)) {
            $whitelist = [];
        }

        // เพิ่ม default whitelist ของระบบเสมอ (กันแอดมินลืมตั้ง)
        $defaults = ['thaiprompt.online', 'main.thaiprompt.online', 'm.me', 'lin.ee', 'line.me', 'facebook.com', 'fb.com'];
        $whitelist = array_unique(array_merge($whitelist, $defaults));

        // ── หาลิงก์: ข้อความก่อน แล้วค่อย attachment ─────────────────────────
        // ⚠️ เดิมโค้ด `return false` ทันทีถ้า $message ว่าง → คอมเมนต์ที่แชร์ลิงก์มา
        //    โดยไม่พิมพ์อะไรเลย รอดทุกครั้ง และไม่มีแม้แต่ log (รูเดียวกับฝั่ง DM ที่อุดใน 11bdc7bde)
        $detectedFrom = 'text';
        $evidence = trim($message);
        $domain = $this->facebookService->firstExternalDomain($message, $whitelist);

        if ($domain === null) {
            $attachmentLink = $this->facebookService->firstExternalLinkFromComment($comment, $whitelist);
            if ($attachmentLink !== null) {
                $domain = $this->facebookService->firstExternalDomain($attachmentLink, $whitelist);
                $detectedFrom = 'attachment';
                $evidence = trim($evidence.' '.$attachmentLink);
            }
        }

        if ($domain === null) {
            return false; // ไม่มีลิงก์ภายนอก → ปล่อยผ่านไป flow ปกติ
        }

        $logOnly = (bool) ($this->settings->link_moderation_log_only ?? false);

        Log::warning('🛡️ Link spam detected ในคอมเม้นต์', [
            'comment_id' => $commentId,
            'from_id' => $fromId,
            'domain' => $domain,
            'detected_from' => $detectedFrom,
            'log_only' => $logOnly,
            'message_preview' => mb_substr($evidence, 0, 200),
        ]);

        if ($logOnly) {
            return false; // dry-run — ไม่ทำจริง ปล่อย flow ต่อ
        }

        // 🔁 idempotent: Facebook ส่ง webhook ซ้ำได้ (verb=add/edited) — จัดการครั้งเดียวพอ
        try {
            if (\App\Models\FortuneCommentLinkBlock::where('comment_id', $commentId)->exists()) {
                return true;
            }
        } catch (\Throwable $e) {
            // ตารางยังไม่ถูก migrate → ทำงานต่อได้ แค่บันทึกไม่ได้
            Log::warning('moderateLinkComment: อ่านตาราง fortune_comment_link_blocks ไม่ได้: '.$e->getMessage());
        }

        return $this->blockCommenterAndRecord($comment, 'link', [
            'matched_domain' => $domain,
            'detected_from' => $detectedFrom,
            'evidence' => $evidence,
            'reason' => 'auto: โพสต์ลิงก์ภายนอกในคอมเมนต์ ('.$domain.')',
        ]);
    }

    /**
     * 🌊 จับ "คอมเมนต์รัวในโพสต์เดียว" → บล็อก + เข้าหน้าจัดการเดียวกับคนแปะลิงก์
     *
     * เจ้าของกำหนด (2026-08-09): คอมเมนต์เกิน 5 ครั้งในโพสต์เดียว = ถือว่าสแปม แบนไว้ก่อน
     *
     * ⏱️ วัดเป็น "อัตราเร็ว" ไม่ใช่ "ยอดสะสม" — เกิน N ครั้งภายในกรอบเวลาเดียว (default 1 ชม.)
     *   เจ้าของท้วงถูก (2026-08-09): "บางคนมาโพสวันหนึ่งหลายครั้งได้ ปกตินะ"
     *   ของเดิมตั้ง TTL 7 วัน = คนคอมวันละครั้งครบ 6 วันแล้วโดนแบน ทั้งที่ไม่ผิดอะไร
     *
     * ใช้ fixed window นับจากคอมเมนต์แรก (แนวเดียวกับ chat debounce ของระบบนี้) —
     * key ตั้ง TTL ตอนสร้าง แล้ว increment ไม่ต่ออายุ ⇒ ครบกรอบก็เริ่มนับใหม่เอง
     *
     * นับด้วย Cache แทน DB เพราะต้องเช็คทุกคอมเมนต์ที่วิ่งเข้ามา — query ตาราง
     * 430,000 แถวทุกครั้งจะหน่วง webhook (FB timeout แล้ว retry = ยิ่งพัง)
     * แยก key ตามโพสต์ → คนละโพสต์นับใหม่
     *
     * 📊 อ้างอิงจากข้อมูลจริง: สแกนคอมเมนต์ล่าสุด 4,000 รายการ ไม่มีใครคอมถึง 5 ครั้ง
     *    ในโพสต์เดียวเลย → เกณฑ์นี้เป็นตาข่ายกันเหตุ ไม่ใช่ตัวกวาดคนปกติ
     *
     * @return bool true = จัดการแล้ว (caller ต้องหยุด flow)
     */
    protected function moderateCommentFlood(array $comment): bool
    {
        if (! ($this->settings->comment_flood_enabled ?? true)) {
            return false;
        }

        $commentId = (string) ($comment['comment_id'] ?? '');
        $fromId = (string) ($comment['from']['id'] ?? '');
        $postId = (string) ($comment['post_id'] ?? '');

        if ($commentId === '' || $fromId === '' || $postId === '') {
            return false;
        }

        $threshold = max(1, (int) ($this->settings->comment_flood_threshold ?? 5));
        $windowMin = max(1, (int) ($this->settings->comment_flood_window_minutes ?? 60));

        // 🛡️ ด่านที่ 1 — "เคยคุยกับเพจจริงไหม" ตัวแยกสแปมกับแฟนที่แม่นที่สุด
        //   ข้อมูลจริง 2026-08-09: แฟนที่โดนบล็อกผิด 3 คน ทุกคนมี real_text_count > 0
        //   + whitelisted=true (เคยทัก DM คุยจริง) · ส่วนสแปมลิงก์ทุกรายที่เคยจับได้
        //   (whatsapp/tiktok/namlap/hips/families) **ไม่มีใครเคยทัก DM เลยสักคน**
        //   ⇒ คนที่เคยคุยจริง ไม่ใช่บอทฟาร์ม ต่อให้คอมรัวก็คือแฟนตัวยง ห้ามแตะ
        try {
            $known = \App\Models\FortuneContactSignal::where('platform', 'facebook')
                ->where('platform_user_id', $fromId)
                ->where(function ($q) {
                    $q->where('whitelisted', true)->orWhere('real_text_count', '>', 0);
                })
                ->exists();
            if ($known) {
                return false;
            }
        } catch (\Throwable $e) {
            // เช็คไม่ได้ → ถือว่าเป็นคนรู้จัก (fail-safe ไปทางไม่บล็อก)
            Log::debug('moderateCommentFlood: เช็ค contact signal ไม่ได้ ปล่อยผ่าน: '.$e->getMessage());

            return false;
        }

        // 🔁 ด่านที่ 2 — กัน webhook ซ้ำ นับเฉพาะ comment_id ที่ยังไม่เคยเห็น
        //   ⚠️ Facebook ส่ง webhook ของคอมเมนต์เดียวกัน **2 ครั้ง** (พิสูจน์จาก log จริง:
        //   "รับค่ะ" 15:25:11 + 15:25:12 · "พร้อมราคาสาธุสาธุจ้า" 15:25:34 สองครั้งวินาทีเดียวกัน)
        //   ของเดิมนับทุก event ⇒ ตัวเลขพองเป็น 2 เท่า คนคอมจริง 3 ครั้งกลายเป็น 6 แล้วโดนแบน
        if (! Cache::add('fb_cmt_seen:'.$commentId, 1, now()->addMinutes($windowMin))) {
            return false;
        }

        // ⏳ วัด "ความต่อเนื่อง" — ตัวชี้ขาดที่ตรงกับคำว่า "คอมติดๆ กันตลอดเวลา"
        //   แฟนตัวยง = มาเป็นช่วง คอมรัว 4-6 ครั้งใน 1-2 นาที แล้วหายไป (กระจุกใน 1-2 ช่วง)
        //   คนผิดปกติ = คอมเรื่อยๆ ไม่หยุด กระจายอยู่ในหลายช่วงเวลาติดกันเป็นชั่วโมง
        //   ⇒ นับ "จำนวนช่วง 10 นาที ที่คนนี้มีคอมเมนต์" ภายใน 3 ชม.
        //      3 ช่วง = แวะมา 3 ครั้ง (ปกติ) · 10 ช่วง = คอมแทบไม่หยุดตลอด 100 นาที (ผิดปกติ)
        //   นับรวมทุกโพสต์ ไม่แยกโพสต์ เพราะคนกวนมักไล่คอมข้ามโพสต์
        $bucket = intdiv(time(), 600); // ช่วงละ 10 นาที
        $bucketKey = 'fb_cmt_b:'.md5($fromId).':'.$bucket;
        $sustainKey = 'fb_cmt_sustain:'.md5($fromId);
        if (Cache::add($bucketKey, 1, now()->addHours(3))) {
            // เพิ่งมีคอมเมนต์ในช่วงนี้เป็นครั้งแรก → นับเป็นอีก 1 ช่วง
            $sustainBuckets = Cache::add($sustainKey, 1, now()->addHours(3))
                ? 1
                : (int) Cache::increment($sustainKey);
        } else {
            $sustainBuckets = (int) Cache::get($sustainKey, 1);
        }

        // นับต่อ (โพสต์ + คน) ภายในกรอบเวลา — Cache::add สร้าง key พร้อม TTL
        // แล้ว increment ไม่ต่ออายุ TTL ⇒ ครบกรอบ key หายเอง เริ่มนับใหม่
        $key = 'fb_cmt_flood:'.md5($postId.'|'.$fromId);
        if (! Cache::add($key, 1, now()->addMinutes($windowMin))) {
            $count = (int) Cache::increment($key);
        } else {
            $count = 1;
        }

        // "เกิน N" = ต้องมากกว่า N จริงๆ (N=15 → โดนตอนคอมที่ 16 ภายในกรอบเดียวกัน)
        $sustainMin = max(2, (int) ($this->settings->comment_flood_sustain_buckets ?? 10));
        $isSustained = $sustainBuckets >= $sustainMin;

        if ($count <= $threshold && ! $isSustained) {
            return false;
        }

        Log::warning('🌊 คอมเมนต์ผิดปกติ', [
            'from_id' => $fromId,
            'post_id' => $postId,
            'count' => $count,
            'threshold' => $threshold,
            'window_minutes' => $windowMin,
            'sustain_buckets' => $sustainBuckets,   // จำนวนช่วง 10 นาทีที่มีคอม (ใน 3 ชม.)
            'sustained' => $isSustained,            // true = คอมต่อเนื่องตลอด ไม่ใช่แค่รัวเป็นช่วง
        ]);

        // 📡 โหมด notify (default) — บันทึกเข้าหน้าจัดการ + เตือนแอดมิน แต่ **ไม่บล็อกใคร**
        //   ข้อมูลจริง 2026-08-09: สแปมเมอร์ 22/25 คน (88%) โพสต์ครั้งเดียวจบ เกณฑ์คอมรัว
        //   จับไม่ได้อยู่ดี · ส่วนแฟนสายมูคอม 4 ครั้งใน 63 วินาที (รัวกว่าสแปม)
        //   ⇒ ถ้าให้ flood แบนเอง = พลาดสแปมเกือบหมดแล้วไปโดนลูกค้าแทน (เกิดจริง 3 ราย)
        //   ตัวที่แยกได้แม่นคือ "มีลิงก์ไหม" ซึ่งมีด่านของตัวเองอยู่แล้ว
        // 🚨 บล็อกเองเฉพาะเคส "คอมติดๆ กันตลอดเวลา" เท่านั้น (ตามที่เจ้าของกำหนด)
        //    แค่คอมรัวเป็นช่วงสั้นๆ = พฤติกรรมแฟนเพจปกติ → แจ้งเตือนอย่างเดียว ไม่แตะ
        $shouldBlock = $isSustained && ($this->settings->comment_flood_action ?? 'notify') === 'block';

        if (! $shouldBlock) {
            try {
                if (! \App\Models\FortuneCommentLinkBlock::where('comment_id', $commentId)->exists()) {
                    \App\Models\FortuneCommentLinkBlock::create([
                        'platform' => 'facebook',
                        'violation_type' => 'flood',
                        'platform_user_id' => $fromId,
                        'display_name' => is_string($comment['from']['name'] ?? null) ? $comment['from']['name'] : null,
                        'comment_id' => $commentId,
                        'post_id' => $postId,
                        'permalink' => \App\Models\FortuneCommentLinkBlock::buildPermalink(
                            $postId, $commentId, $this->settings->facebook_page_id ?? null
                        ),
                        'message' => mb_substr((string) ($comment['message'] ?? ''), 0, 2000),
                        'flood_count' => $count,
                        'sustain_buckets' => $sustainBuckets,
                        'detected_from' => 'text',
                        'page_blocked' => false,
                        'bot_banned' => false,
                        'hide_succeeded' => false,
                        'status' => 'detect_only',
                        'is_read' => false,
                    ]);

                    app(\App\Services\Fortune\CommentBlockAdminNotifier::class)->notifyDailyOnce();
                }
            } catch (\Throwable $e) {
                Log::warning('moderateCommentFlood(notify): บันทึกไม่สำเร็จ: '.$e->getMessage());
            }

            // ⬅️ คืน false — ปล่อยให้ลูกค้าเดิน flow ปกติทุกอย่าง (เขาอาจเป็นแฟนตัวยง)
            return false;
        }

        // บันทึกครั้งเดียวต่อ (คน + โพสต์) — ไม่งั้นคอมที่ 7, 8, 9 จะสร้างแถวใหม่รัวๆ
        // (ยังคืน true เพื่อหยุด flow ทุกครั้ง — คนนี้ถูกบล็อกไปแล้ว ห้าม DM ต่อ)
        try {
            // เช็คเฉพาะที่ "ยังบล็อกอยู่" — ถ้าแอดมินปลดบล็อกไปแล้วแต่เขากลับมารัวอีก
            // ต้องบันทึกใหม่ได้ ไม่งั้นรอบสองจะเงียบหายไม่มีหลักฐาน
            $already = \App\Models\FortuneCommentLinkBlock::where('platform_user_id', $fromId)
                ->where('post_id', $postId)
                ->where('violation_type', 'flood')
                ->where('status', 'blocked')
                ->exists();
            if ($already) {
                return true;
            }
        } catch (\Throwable $e) {
            Log::warning('moderateCommentFlood: เช็คแถวเดิมไม่ได้: '.$e->getMessage());
        }

        return $this->blockCommenterAndRecord($comment, 'flood', [
            'flood_count' => $count,
            'sustain_buckets' => $sustainBuckets,
            'evidence' => (string) ($comment['message'] ?? ''),
            'reason' => 'auto: คอมเมนต์ต่อเนื่องผิดปกติ — มีคอมใน '.$sustainBuckets.' ช่วง (ช่วงละ 10 นาที) ภายใน 3 ชม.',
        ]);
    }

    /**
     * 🚫 บล็อกคนคอมเมนต์ + บันทึกลงหน้าจัดการ (ใช้ร่วมกันทุกประเภทความผิด)
     *
     * รวมขั้นตอนไว้ที่เดียว: ลองซ่อนคอมเมนต์ → บล็อกบนเพจ → แบนระดับบอท →
     * บันทึกแถว → กริ่งเตือนแอดมิน (วันละครั้ง)
     *
     * @param  array<string, mixed>  $comment  payload จาก webhook
     * @param  string  $violationType  'link' | 'flood'
     * @param  array<string, mixed>  $meta  matched_domain / detected_from / flood_count / evidence / reason
     * @return bool true เสมอ (จัดการแล้ว caller ต้องหยุด flow)
     */
    protected function blockCommenterAndRecord(array $comment, string $violationType, array $meta = []): bool
    {
        $commentId = (string) ($comment['comment_id'] ?? '');
        $fromId = (string) ($comment['from']['id'] ?? '');
        $fromName = $comment['from']['name'] ?? null;
        $postId = $comment['post_id'] ?? null;

        // 1) ลองซ่อน/ลบคอมเมนต์ (จะเริ่มสำเร็จเองทันทีที่ App Review ผ่าน)
        $action = $this->settings->link_comment_action ?? 'hide';
        $hideOk = false;
        try {
            $hideOk = $action === 'delete'
                ? $this->facebookService->deleteComment($commentId)
                : $this->facebookService->hideComment($commentId);
        } catch (\Throwable $e) {
            Log::debug('blockCommenterAndRecord: hide/delete ล้ม (คาดไว้ถ้ายังไม่มี scope): '.$e->getMessage());
        }

        // 2) บริการแบนกลางบล็อกบนเพจและเก็บผลจริง พร้อมรอลองใหม่หากล้มเหลว
        $blocked = false;
        $blockError = null;

        // 3) แบนระดับบอท (บอทเลิกคุยด้วย)
        $botBanned = false;
        try {
            $ban = $this->banService->ban(
                'facebook',
                $fromId,
                null, // ถาวร
                (string) ($meta['reason'] ?? 'auto: คอมเมนต์ผิดกติกา'),
                null,
                is_string($fromName) ? $fromName : null,
            );
            $botBanned = true;
            $blocked = $ban->isFullyEnforced();
            $blockError = $ban->page_block_error;
        } catch (\Throwable $e) {
            Log::warning('blockCommenterAndRecord: ban ระดับบอทล้ม: '.$e->getMessage());
        }

        // 4) บันทึกให้แอดมินเข้าไปลบคอมเมนต์เอง + ปลดบล็อกได้ถ้าพลาด
        try {
            \App\Models\FortuneCommentLinkBlock::create([
                'platform' => 'facebook',
                'violation_type' => $violationType,
                'platform_user_id' => $fromId,
                'display_name' => is_string($fromName) ? $fromName : null,
                'comment_id' => $commentId,
                'post_id' => $postId,
                'permalink' => \App\Models\FortuneCommentLinkBlock::buildPermalink(
                    $postId,
                    $commentId,
                    $this->settings->facebook_page_id ?? null
                ),
                'message' => mb_substr((string) ($meta['evidence'] ?? ''), 0, 2000),
                'matched_domain' => $meta['matched_domain'] ?? null,
                'flood_count' => $meta['flood_count'] ?? null,
                'sustain_buckets' => $meta['sustain_buckets'] ?? null,
                'detected_from' => $meta['detected_from'] ?? 'text',
                'page_blocked' => $blocked,
                'block_error' => $blockError ? mb_substr($blockError, 0, 500) : null,
                'bot_banned' => $botBanned,
                'hide_succeeded' => $hideOk,
                'status' => 'blocked',
                'is_read' => false,
                'blocked_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('blockCommenterAndRecord: บันทึกแถวไม่สำเร็จ (migration ยังไม่รัน?): '.$e->getMessage());
        }

        // 5) กริ่งเตือนแอดมินทาง Messenger — วันละไม่เกิน 1 ครั้ง (Cache::add แบบ atomic)
        try {
            app(\App\Services\Fortune\CommentBlockAdminNotifier::class)->notifyDailyOnce();
        } catch (\Throwable $e) {
            Log::warning('blockCommenterAndRecord: แจ้งเตือนแอดมินล้ม (non-blocking): '.$e->getMessage());
        }

        Log::warning('🚫 บล็อกคนคอมเมนต์ผิดกติกา', [
            'violation' => $violationType,
            'comment_id' => $commentId,
            'from_id' => $fromId,
            'page_blocked' => $blocked,
            'block_error' => $blockError,
            'bot_banned' => $botBanned,
            'hide_succeeded' => $hideOk,
        ]);

        return true; // จัดการแล้วเสมอ — ห้ามไป engagement ต่อ
    }

    /**
     * จัดการ Comment Engagement - ชวนดูดวงเมื่อมีคนคอมเม้นต์
     *
     * เมื่อมีคอมเม้นต์ที่ไม่ใช่คำสั่งดูดวง:
     * 1. ตอบคอมเม้นต์สั้นๆ ชวนดูดวง
     * 2. ทัก inbox ส่วนตัว + Quick Replies
     */
    protected function handleCommentEngagement(array $comment): void
    {
        try {
            Log::info('🗨️ handleCommentEngagement called', [
                'from_id' => $comment['from']['id'] ?? null,
                'comment_id' => $comment['comment_id'] ?? null,
                'message' => substr($comment['message'] ?? '', 0, 100),
            ]);

            // ตรวจสอบว่าเปิดระบบ engagement หรือไม่
            if (! $this->settings->isCommentEngagementEnabled()) {
                Log::info('🗨️ Comment Engagement: DISABLED - skipping');

                return;
            }

            $fromId = $comment['from']['id'] ?? null;
            $commentId = $comment['comment_id'] ?? null;
            $postId = $comment['post_id'] ?? null;
            $message = $comment['message'] ?? '';
            $fromName = $comment['from']['name'] ?? null;

            if (empty($fromId) || empty($commentId) || empty($postId)) {
                Log::warning('🗨️ Comment Engagement: Missing data', [
                    'has_from_id' => ! empty($fromId),
                    'has_comment_id' => ! empty($commentId),
                    'has_post_id' => ! empty($postId),
                ]);

                return;
            }

            // ไม่ตอบคอมเม้นต์จากเพจเอง — 🪞 (2026-11-09) รวมเพจสาขาอื่นของเราด้วย (กันลูปบอทข้ามเพจ)
            if ($this->isOurOwnFacebookPage((string) $fromId)) {
                Log::info('🗨️ Comment Engagement: Own page comment - skipping');

                return;
            }

            // 🔕 (2026-06-06) เคารพปุ่ม opt-out/snooze — ลูกค้ากด "พัก 7 วัน" / "ไม่ต้องส่งอีก"
            //   ครอบ comment DM ทุกแบบ (affiliate + template + Job dispatch) ในที่เดียว
            //   ⚠️ guard เฉพาะ outbound — ไม่กระทบ flow จ่ายเงิน/รับคำทำนาย (inbound)
            // 🙏 (2026-11-05) ตอบคอมเมนต์ทุกคน — ด่านกดพัก DM / แอดมินดูแล / กำลังดูดวง ตัดแค่ DM
            //    คำขอบคุณใต้โพสต์เป็นของสาธารณะ ไม่รบกวน inbox ⇒ ยังตอบได้
            $dmBlocked = false;

            if (! \App\Models\FortuneUserCredit::canReceiveOutbound($fromId, 'facebook')) {
                Log::info('🔕 Comment Engagement: ข้าม — ลูกค้าเลือกพัก/ไม่รับ DM', [
                    'user_id' => $fromId,
                ]);

                $dmBlocked = true;
            }

            // 🌍 (2026-06-07) ตัวกรองกลุ่มเป้าหมาย — เลือกส่ง/ไม่ส่งตามสัญชาติ (ต่างชาติ) + อายุ
            //   ใช้ชื่อ + ข้อความคอมเมนต์เป็นสัญญาณ ; guard เฉพาะ outbound (ไม่แตะ inbound/จ่ายเงิน)
            $audience = \App\Services\Fortune\FortuneAudienceFilter::evaluate(
                'facebook', $fromId, $fromName, $message, $this->settings
            );
            if (! $audience['allow']) {
                Log::info('🌍 Comment Engagement: ข้าม — ไม่ผ่านตัวกรองกลุ่มเป้าหมาย', [
                    'user_id' => $fromId,
                    'reason' => $audience['reason'],
                ]);

                return;
            }

            // 🛑 Admin Handover: ถ้าแอดมินกำลังดูแล user คนนี้ใน DM
            // → บอทไม่ควรส่ง DM แทรกระหว่าง conversation ของแอดมิน
            try {
                if ($this->isAdminActive($fromId)) {
                    Log::info('👨‍💼 Comment Engagement: ข้าม (แอดมินกำลังดูแล user คนนี้ใน DM)', [
                        'user_id' => $fromId,
                        'comment_id' => $commentId,
                    ]);

                    $dmBlocked = true;
                }
            } catch (\Throwable $e) {
                // ถ้า takeover service ล้ม → ดำเนินการต่อ best-effort
                Log::debug('Takeover check failed (non-blocking): '.$e->getMessage());
            }

            // 🚫 ถ้าลูกค้ากำลังคุยกับบอทอยู่ (มี active reading) → ห้ามส่ง DM "ชวนดูดวง"
            //    แทรก เพราะจะทำให้ลูกค้างง (กำลังอยู่ในสเตปดูดวงอยู่แล้ว)
            try {
                $hasActive = FortuneReading::activeConversation($fromId)->exists();
                if ($hasActive) {
                    Log::info('🗨️ Comment Engagement: ข้าม — user กำลังคุยกับบอทอยู่ (active reading)', [
                        'user_id' => $fromId,
                        'comment_id' => $commentId,
                    ]);

                    $dmBlocked = true;
                }
            } catch (\Throwable $e) {
                Log::debug('Comment engagement active check failed (non-blocking): '.$e->getMessage());
            }

            // ตรวจสอบซ้ำเฉพาะระดับ comment_id (ป้องกัน webhook retry ส่ง DM ซ้ำ
            // สำหรับคอมเม้นต์เดียวกัน)
            if (FortuneCommentEngagement::hasEngagedComment($commentId)) {
                Log::info('Comment Engagement: คอมเม้นต์นี้ engage แล้ว ข้าม', [
                    'user_id' => $fromId,
                    'comment_id' => $commentId,
                ]);

                return;
            }

            // 💬 (2026-08-22) ลูกค้าตอบคำถามที่บอทถามไว้ = คนที่สนใจที่สุด ห้ามเงียบใส่
            //    ให้ข้ามด่าน 24 ชม. ได้ **คนละ 1 ครั้งต่อวัน** เท่านั้น
            //    จำกัดไว้เพราะด่านนี้คือเกราะกันเรายิง DM ใส่คนเดิมรัวๆ
            //    ถ้าปล่อยข้ามไม่จำกัด คนที่ตอบ 10 คอมเมนต์จะโดน DM 10 ครั้ง = สแปม
            $isReplyToUs = $this->isReplyToOurComment($comment);

            if ($isReplyToUs) {
                // 🏬 ผูกกับสาขา — ลูกค้าคนเดียวคุยได้หลายเพจ
                //    ถ้าใช้คีย์รวม สาขาแรกที่เจอจะกินสิทธิ์ อีกสาขาเงียบใส่ลูกค้าทั้งวัน
                $bypassKey = 'fcr:reply_bypass:'
                    .(FortunePageContext::currentId() ?? 'default')
                    .':'.md5($fromId);

                if (Cache::has($bypassKey)) {
                    $isReplyToUs = false;   // ใช้สิทธิ์ข้ามไปแล้ววันนี้
                } else {
                    Cache::put($bypassKey, 1, 86400);
                    Log::info('💬 Comment Engagement: ลูกค้าตอบคำถามเรา → ข้ามด่าน 24 ชม.', [
                        'user_id' => $fromId,
                        'comment_id' => $commentId,
                    ]);
                }
            }

            // 📆 (2026-05-21) 24h rolling cooldown (reverted จาก 3-day — คนเงียบเลย)
            //    เคย DM (comment OR reaction) ใน 24 ชม. ล่าสุด → ข้าม
            //    🚨 (2026-08-23) เจ้าของสั่ง "ต้องแยกนับ dm กับ คอมเม้นต์ เพราะเราปิดการขายผ่าน dm"
            //    เดิม: ด่านเดียวคุมทั้ง DM และการตอบคอมเมนต์ ⇒ คนเดิมเม้นต์คลิปที่ 2 ในวันเดียวกัน
            //          เงียบสนิททั้งคู่ (ไม่ตอบคอมเมนต์ ไม่ DM) — เพจดูตายทั้งที่มีคนคุยอยู่
            //    ใหม่: แยกเป็น 2 สิทธิ์อิสระ
            //      • DM  = ช่องปิดการขาย → คุม 24 ชม. เหมือนเดิม (กันสแปม inbox / โดนแบน)
            //              ⚠️ นับเฉพาะแถวที่ "ส่ง DM จริง" (hasDmRecently) ไม่ใช่ทุกแถว
            //                 ไม่งั้นการตอบคอมเมนต์จะไปกินโควตา DM = ที่เจ้าของสั่งห้าม
            //      • ตอบคอมเมนต์ = สาธารณะ ไม่ใช่ inbox ⇒ ตอบได้ทุกคอมเมนต์
            //              คุมแค่เพดานกันดูเป็นบอท (ตั้งได้ที่หลังบ้าน — ค่าเริ่มต้น 5 ครั้ง/คน/วัน)
            //    🏬 (2026-08-27) โควตาผูกกับ "เพจนี้" ชัดเจน ไม่พึ่งว่า PSID แยกเพจให้เอง
            $pageId = \App\Services\Fortune\FortunePageContext::currentId();

            $allowDm = ! $dmBlocked && ($isReplyToUs || ! (
                FortuneCommentEngagement::hasDmRecently($fromId, 24, $pageId)
                || FortunePostReaction::hasDmSuccessRecently($fromId, 24)
            ));

            //    🎚️ (2026-08-27) เพดานอ่านจากหลังบ้าน + สวิตช์รายเพจ (ค่ากลางเป็นสวิตช์ครอบ)
            $allowPublicReply = $this->commentReplyAllowedForCurrentPage()
                && FortuneCommentEngagement::hasPublicReplyQuota($fromId, $pageId);

            // ไม่เหลือสิทธิ์ทั้งคู่ = ไม่มีอะไรให้ทำ
            if (! $allowDm && ! $allowPublicReply) {
                Log::info('Comment Engagement: หมดสิทธิ์ทั้ง DM และตอบคอมเมนต์ ข้าม', [
                    'user_id' => $fromId,
                    'comment_id' => $commentId,
                ]);

                return;
            }

            if (! $allowDm) {
                Log::info('Comment Engagement: DM ติด cooldown 24 ชม. → ตอบคอมเมนต์อย่างเดียว', [
                    'user_id' => $fromId,
                    'comment_id' => $commentId,
                ]);
            }

            // 🔥 Warm lead detection — ถ้า user เคยกด reaction ในโพสต์ใด
            // → แสดงว่า user สนใจเพจอยู่แล้ว → log เป็น high-intent signal
            // ⚠️ ห่อ try/catch: ถ้าตาราง fortune_post_reactions ยังไม่มี (migration ยังไม่รัน)
            //    → ข้ามได้ ห้ามให้ warm-lead check มาบล็อกการส่ง DM หลัก
            $isWarmLead = false;
            try {
                $isWarmLead = FortunePostReaction::hasReacted($fromId);
                if ($isWarmLead) {
                    Log::info('🔥 Comment Engagement: WARM LEAD — user เคยกด reaction', [
                        'user_id' => $fromId,
                        'post_id' => $postId,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::debug('Warm lead check failed (non-blocking): '.$e->getMessage());
            }

            // 💰 Money-keyword route: ถ้าคอมเม้นต์เกี่ยวกับการเงิน/เงิน/หนี้ ฯลฯ
            // → ชวนเข้าร่วม affiliate (ได้ค่าชวน 10 บาท/คน) + 2 ปุ่ม อยาก/ไม่อยาก
            //    ⚠️ เส้นนี้เป็น DM ล้วน — DM ติด cooldown เมื่อไหร่ต้องข้าม ไม่งั้นสิทธิ์
            //       "ตอบคอมเมนต์อย่างเดียว" จะกลายเป็นช่องยิง DM ชวน affiliate ทะลุ cooldown
            // 🌐 (2026-11-03) FB web-only — ปิดเส้นชวน affiliate ('ค่าชวน 10 บาท', 'เรื่องเงินมาถูกทาง')
            //    และไม่ใช้ AI เขียน DM (อาจพูดราคา) → ข้อความชวนชุด web + ตอบใต้คอมเมนต์แบบกลาง
            if ($this->isFbWebOnlyCustomer((string) $fromId)) {
                // web-only ตอบใต้คอมเมนต์ด้วยประโยค "ทักไปใน inbox แล้ว" — คนที่ถูกตัด DM ห้ามได้ประโยคนี้
                if ($dmBlocked) {
                    return;
                }

                $this->sendFbWebOnlyCommentEngagement($comment, $allowDm, $allowPublicReply);

                return;
            }

            if ($allowDm && $this->isMoneyRelatedComment($message)) {
                Log::info('💰 Comment Engagement: detected money keyword → affiliate pitch', [
                    'user_id' => $fromId,
                    'comment_snippet' => mb_substr($message, 0, 60),
                    'is_warm_lead' => $isWarmLead,
                ]);
                $this->sendAffiliateRecruitmentEngagement($comment);

                return;
            }

            $mode = $this->settings->getCommentEngagementMode();

            if ($mode === 'template') {
                // โหมดเทมเพลต: ส่งเลยไม่ต้องรอ AI
                $this->sendTemplateEngagement($comment, $allowDm, $allowPublicReply);
            } else {
                // โหมด AI: dispatch job ให้ AI สร้างข้อความ
                // ⚠️ ถ้า queue driver = sync → dispatch จะ block webhook ยาวเกิน 20s
                //    → fallback เป็น template ส่งทันที (ลูกค้ายังได้ DM แต่ไม่มี AI personalization)
                $queueDriver = config('queue.default', 'sync');
                if ($queueDriver === 'sync') {
                    Log::info('🗨️ queue=sync → AI engagement ส่งเป็น template fallback', [
                        'user_id' => $fromId,
                    ]);
                    $this->sendTemplateEngagement($comment, $allowDm, $allowPublicReply);
                } else {
                    // ⏱️ (2026-11-09) งานที่จะตอบใต้คอมเมนต์ → จองจังหวะกับ CommentReplyPacer แล้วหน่วง job
                    //    (หน่วงสุ่ม + เว้นระยะต่อเพจ + เพดานต่อโพสต์/เพจ) — เดิมตอบภายในไม่กี่วินาทีทุกอัน
                    //    เกินเพดาน ⇒ ปิดสิทธิ์ตอบสาธารณะรอบนี้ (DM ยังไปตามเดิม)
                    $delay = null;
                    if ($allowPublicReply) {
                        $delay = \App\Services\Fortune\CommentReplyPacer::reserve(
                            \App\Services\Fortune\CommentReplyPacer::pageKey($this->settings->facebook_page_id ?? null),
                            is_string($postId) ? $postId : null
                        );
                        if ($delay === null) {
                            $allowPublicReply = false;
                        }
                    }

                    if (! $allowDm && ! $allowPublicReply) {
                        Log::info('Comment Engagement: เกินเพดานตอบคอมเมนต์ + DM ติด cooldown → ข้าม', [
                            'user_id' => $fromId,
                            'comment_id' => $commentId,
                        ]);

                        return;
                    }

                    $pending = ProcessCommentEngagement::dispatch([
                        'facebook_user_id' => $fromId,
                        'facebook_post_id' => $postId,
                        'facebook_comment_id' => $commentId,
                        'comment_text' => $message,
                        'user_name' => $fromName,
                        // 💬 ลูกค้าตอบคำถามเรา → job จะตอบด้วยชุดที่พาเข้าแชท
                        'is_reply_to_us' => $isReplyToUs,
                        // 🚨 (2026-08-23) สิทธิ์แยกกัน — job ต้องเคารพ ห้ามตัดสินใจเอง
                        'allow_dm' => $allowDm,
                        'allow_public_reply' => $allowPublicReply,
                    ]);
                    if ($delay !== null && $delay > 0) {
                        $pending->delay(now()->addSeconds($delay));
                    }
                }
            }

            Log::info('Comment Engagement: dispatched', [
                'mode' => $mode,
                'user_id' => $fromId,
                'post_id' => $postId,
            ]);

        } catch (\Exception $e) {
            Log::error('Comment Engagement Error: '.$e->getMessage(), [
                'comment' => $comment,
            ]);
        }
    }

    /**
     * ส่ง engagement แบบเทมเพลต (ไม่ใช้ AI)
     *
     * @param  bool  $allowDm  ยังมีสิทธิ์ DM ไหม (false = ตอบคอมเมนต์อย่างเดียว)
     * @param  bool  $allowPublicReply  ยังมีสิทธิ์ตอบคอมเมนต์สาธารณะไหม
     */
    protected function sendTemplateEngagement(array $comment, bool $allowDm = true, bool $allowPublicReply = true): void
    {
        $fromId = $comment['from']['id'];
        $commentId = $comment['comment_id'];
        $postId = $comment['post_id'];
        $commentText = $comment['message'] ?? '';
        $fromName = $comment['from']['name'] ?? 'คุณ';

        // 🌐 (2026-11-03) FB web-only — ใช้ชุดชวนเข้าห้องแม่หมอ (กันพลาด: ผู้เรียกแยกเส้นไปก่อนแล้ว)
        if ($this->isFbWebOnlyCustomer((string) $fromId)) {
            $this->sendFbWebOnlyCommentEngagement($comment, $allowDm, $allowPublicReply);

            return;
        }

        // 🚫 (2026-07-31) ห้าม DM ขายซ้ำลูกค้าที่เพิ่งดูดวงแบบจ่ายเงิน
        //   ⚠️ เส้นทางนี้ (โหมด template / queue=sync fallback) **ไม่เคยมีด่านนี้เลย**
        //      มีแต่ tryReactionDm กับ ProcessCommentEngagement — เจอตอนไล่ตรวจ
        //      ผลคือลูกค้าที่เพิ่งจ่ายเงินยังโดน DM ขายซ้ำผ่านช่องนี้ได้
        if (FortuneReading::hasPaidReadingWithinDays($fromId)) {
            Log::info('🗨️ Template engagement ข้าม — user เพิ่งดูดวงแบบจ่ายเงิน (no re-pitch)', [
                'user_id' => $fromId,
                'comment_id' => $commentId,
            ]);

            return;
        }

        // 🔕 เคารพปุ่ม opt-out/snooze เช่นเดียวกับอีก 2 เส้นทาง
        if (! FortuneUserCredit::canReceiveOutbound($fromId, 'facebook')) {
            Log::info('🔕 Template engagement ข้าม — ลูกค้าเลือกพัก/ไม่รับ DM', [
                'user_id' => $fromId,
            ]);

            return;
        }

        // ดึง user profile พร้อม fallback
        $userProfile = $this->facebookService->getUserProfile($fromId);
        if (! is_array($userProfile)) {
            $userProfile = ['name' => $fromName, 'id' => $fromId];
        }
        $name = $userProfile['name'] ?? $fromName;

        // 👤 Persist name ที่ได้จาก comment payload ลง FortuneUserCredit ทันที
        //   เคสที่เกิด: ระบบ comment ได้ name จริงจาก Facebook payload แต่ flow ดูดวง
        //   หา name ไม่เจอ → ลูกค้าเห็น "FACEBOOK-XXXXXX" ใน DM ครั้งต่อมา
        //   Fix: save name ลง credit ตั้งแต่ point ที่ได้ name → flow อื่นใช้ผ่าน credit
        FortuneUserCredit::rememberName($fromId, 'facebook', $name);

        // 🌙 (2026-05-21) Comment reply: short text in the public comment
        $commentReply = str_replace(
            ['{name}', '{comment}'],
            [$name, $commentText],
            $this->settings->getCommentReplyTemplate()
        );

        // 🌙 DM message — ดวงประจำวันสั้นๆ (deterministic)
        //   มี birth_date ใน DB → ดวงประจำวันตาม day_of_birth
        //   ไม่มี → ทักทาย + ชวนดูดวง + promise ส่งดวงฟรีหลังจากนั้น
        $greetingService = app(\App\Services\Fortune\FortuneGreetingService::class);
        $dmMessage = $greetingService->buildDailyHoroscopeGreeting($fromId, $name);

        // 🌙 (2026-07-31) กล่องดวงรายวันนำหน้า — ดูหมายเหตุใน sendDailyHoroscopeBox
        //   คืนข้อความ = แยกกล่องไม่ผ่าน (นอก 24 ชม.) → รวมเข้ากับ DM ปกติก่อนส่งด้านล่าง
        $pendingHoroscope = $this->sendDailyHoroscopeBox($greetingService, $fromId, $name);

        // 0.9 👍 กด "ถูกใจ" คอมเมนต์ของลูกค้า **ก่อน** ตอบ (ปกติ processComment กดไปแล้ว
        //     → ตรงนี้เป็น no-op จาก cache; เหลือไว้เป็นด่านสองเผื่อรอบแรกล้มชั่วคราว)
        try {
            $this->facebookService->likeComment($commentId);
        } catch (\Throwable $e) {
            // non-blocking
        }

        // 1. ตอบคอมเม้นต์ (best-effort — ถ้าล้มยังส่ง DM ต่อได้)
        // 🔁 (2026-08-23) กันตอบซ้ำใต้โพสต์ — เหตุผลเดียวกับใน ProcessCommentEngagement
        //    (DM ล้ม = ไม่บันทึกแถวเพื่อให้ retry ได้ แต่คอมเมนต์ส่งไปแล้ว)
        $replyOnceKey = 'fcr:replied:'.$commentId;
        $alreadyRepliedBefore = Cache::has($replyOnceKey);

        $publicReplySent = false;
        if ($allowPublicReply && ! $alreadyRepliedBefore) {
            try {
                $this->facebookService->replyToComment($commentId, $commentReply);
                $publicReplySent = true;
                Cache::put($replyOnceKey, 1, 86400);
            } catch (\Throwable $e) {
                Log::warning('replyToComment ล้ม (ยังส่ง DM ต่อ)', [
                    'comment_id' => $commentId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 1.9 ✂️ (2026-08-23) DM ติด cooldown → จบแค่ตอบคอมเมนต์
        //     ต้องบันทึกแถวไว้ด้วย (comment_reply มีค่า / dm_message ว่าง) ไม่งั้น
        //     เพดานตอบสาธารณะจะนับไม่ขึ้น = ตอบคนเดิมได้ไม่จำกัด
        if (! $allowDm) {
            if ($publicReplySent || $alreadyRepliedBefore) {
                FortuneCommentEngagement::create([
                    'facebook_user_id' => $fromId,
                    'facebook_post_id' => $postId,
                    'facebook_comment_id' => $commentId,
                    'comment_text' => $commentText,
                    'comment_reply' => $commentReply,
                    'dm_message' => null,
                    'engaged_at' => now(),
                ]);
            }

            Log::info('🗨️ Template engagement: ตอบคอมเมนต์อย่างเดียว (DM ติด cooldown)', [
                'user_id' => $fromId,
                'comment_id' => $commentId,
                'public_reply_sent' => $publicReplySent,
            ]);

            return;
        }

        // 2. ส่ง inbox + Quick Replies
        // ส่ง comment_id เพื่อให้ใช้ Private Replies endpoint (bypass 24hr window
        // และแก้ error 551 "บุคคลนี้ไม่พร้อมใช้งาน" สำหรับ user ที่ไม่เคยทักเพจ)
        // 🎁 (2026-05-04) ลบปุ่ม Quick Reply ขายออก — ให้ลูกค้าตอบเอง
        //    เมื่อตอบกลับ → tryAutoFreeCardForFirstReply ทำนายฟรีทันที
        $quickReplies = [];

        // 💬 (2026-06-06) ได้รูปสัปดาห์นี้แล้ว → สลับเป็นข้อความชวน (USER SPEC) ไม่ส่งรูปซ้ำ
        $inviteMessage = \App\Models\FortuneInviteMessage::resolveFor($fromId, 'facebook', 'comment');
        if ($inviteMessage) {
            // 🔗 (2026-07-28) ส่ง psid ด้วย — ข้อความชุด transfer ใช้ {{web_link}} ที่สร้างต่อคน
            $dmMessage = $inviteMessage->render($name, $fromId, 'facebook');
            // 🔘 แนบ 3 ปุ่ม: ดูดวงเลย / พัก 7 วัน / ไม่ต้องส่งอีก
            $quickReplies = \App\Models\FortuneInviteMessage::quickReplies();
        } elseif ($this->bannerService) {
            // (โหมด daily ทับปุ่มอีกทีด้านล่าง — ปล่อยให้ banner ทำงานปกติก่อน)
            // 🖼️ ส่งแบนเนอร์ก่อน text DM (ถ้าเปิดใน admin)
            // 🆕 (2026-05-07) ส่ง comment_id เพื่อใช้ Private Replies endpoint (bypass error 551)
            // 👤 (2026-05-14) ส่งเฉพาะลูกค้าใหม่ — skip ลูกค้าเก่า
            $tmplImgSent = $this->bannerService->sendBannerThenWait(
                fn ($url) => $this->facebookService->sendImage($fromId, $url, null, ['comment_id' => $commentId]),
                'comment',
                'facebook',
                $fromId
            );
            // 💬 มาร์คว่าได้รูปสัปดาห์นี้แล้ว → ครั้งถัดไป swap เป็นข้อความชวน
            if ($tmplImgSent) {
                \App\Models\FortuneUserCredit::markImageSent($fromId, 'facebook');
            }
        }

        // 🌙 (2026-07-31) แยกกล่องไม่ผ่าน → รวมเนื้อดวงไว้หน้าข้อความ DM ปกติ
        //   ข้อความนี้ยิงผ่าน Private Reply (comment_id) ที่ข้ามกฎ 24 ชม. ได้ → ถึงลูกค้าแน่นอน
        if ($pendingHoroscope !== null) {
            $dmMessage = $pendingHoroscope."\n\n———\n\n".$dmMessage;
            Log::info('🌙 DM: รวมดวงรายวันเข้ากับ DM ปกติ (comment)', [
                'user_id' => $fromId,
                'comment_id' => $commentId,
                'merged_length' => mb_strlen($dmMessage),
            ]);
        }

        // 🌙 (2026-07-31) โหมด daily — เนื้อ DM + ปุ่ม แยกตามว่ารู้วันเกิดลูกค้าหรือยัง
        if ($daily = $this->dailyModeDmOverride($fromId, $name)) {
            $quickReplies = $daily['quick_replies'];
            if ($daily['message'] !== null) {
                $dmMessage = $daily['message'];
            }
        }

        $dmSent = $this->facebookService->sendQuickReplies($fromId, $dmMessage, $quickReplies, [
            'from_comment_engagement' => true,
            'comment_id' => $commentId,
        ]);

        // 🔓 รวมดวงไปแล้วแต่ DM ปกติก็ยังส่งไม่ผ่าน → คืนสิทธิ์ ไม่ให้ลูกค้าเสียฟรี
        if (! $dmSent && $pendingHoroscope !== null) {
            $greetingService->releaseDailyHoroscopeBoxSlot($fromId, 'facebook');
        }

        // 🌙 ถามวันเกิดไปแล้ว ตั้งธงรอคำตอบ (เฉพาะเมื่อส่งถึงจริง)
        $this->markDailyAskedIfDailyMode($fromId, (bool) $dmSent);

        // 💬 บันทึกสถิติข้อความชวน เมื่อ DM ส่งสำเร็จ
        if ($dmSent && $inviteMessage) {
            $inviteMessage->recordSend();
        }

        // 🗑️ (2026-09-01) ลบ call ปุ่มติดตามเพจ — sendFollowPagePromptToUser ถูก kill-switch
        //   (return false ปิดตาย) มานานแล้ว call นี้เป็น no-op หลอกคนอ่านว่ายังทำงาน

        // 3. บันทึก engagement เฉพาะเมื่อ DM ส่งสำเร็จ
        //    ถ้าส่งไม่สำเร็จ → ไม่ dedupe ลูกค้า ให้ retry ได้ในคอมเม้นต์ถัดไป
        if (! $dmSent) {
            Log::warning('❌ Template DM ไม่ได้ส่งถึงลูกค้า — ไม่สร้าง engagement record (allow retry)', [
                'user_id' => $fromId,
                'comment_id' => $commentId,
            ]);

            return;
        }

        FortuneCommentEngagement::create([
            'facebook_user_id' => $fromId,
            'facebook_post_id' => $postId,
            'facebook_comment_id' => $commentId,
            'comment_text' => $commentText,
            // บันทึกเฉพาะที่ส่งจริง — ตัวนับเพดานตอบสาธารณะอ่านคอลัมน์นี้
            'comment_reply' => ($publicReplySent || $alreadyRepliedBefore) ? $commentReply : null,
            'dm_message' => $dmMessage,
            'user_profile' => $userProfile,
            'engaged_at' => now(),
        ]);
    }

    /**
     * ดึงราคาดูดวงละเอียดจาก settings (DRY — เทียบกับ LineFortuneService::getDeepReadingPrice)
     *
     * ลำดับ fallback:
     * 1. deep_reading_price (จากส่วน Freemium)
     * 2. reading_price (ราคาดูดวงพื้นฐาน/ครั้ง)
     * 3. FortuneConversationService::DEEP_READING_PRICE constant
     */
    protected function getDeepReadingPriceFromSettings(): float
    {
        $price = (float) ($this->settings->deep_reading_price ?? 0);
        if ($price > 0) {
            return $price;
        }
        $price = (float) ($this->settings->reading_price ?? 0);
        if ($price > 0) {
            return $price;
        }

        return (float) FortuneConversationService::DEEP_READING_PRICE;
    }

    /**
     * ตรวจสอบว่าคอมเม้นต์บ่งชี้ว่าคนอยากหารายได้ / มีปัญหาเงิน (affiliate signal)
     *
     * ใช้ keyword เข้ม + มี "positive fortune blessing filter" เพื่อไม่ hijack
     * คนที่แค่อวยพรขอโชคลาภ หรือคนที่ต้องการดูดวงเรื่องเงิน
     *
     * กฎ:
     * 1. ถ้ามีคำอวยพร/ขอพรดวง (น้อมรับ, สาธุ, ทรัพย์สิน, ขอให้) → ไม่ใช่ signal
     * 2. ถ้ามีคำสื่อถึงการดูดวง (ดูดวง, ทำนาย, ดวง) → ไม่ใช่ signal
     * 3. ต้องมี keyword ที่บ่งบอกปัญหาเงิน/ต้องการรายได้เสริมโดยตรง
     *
     * @param  string  $message  ข้อความคอมเม้นต์
     */
    protected function isMoneyRelatedComment(string $message): bool
    {
        $message = mb_strtolower(trim($message));
        if ($message === '') {
            return false;
        }

        // 1. Filter ออก: คำอวยพร / ขอพรดวง / ดูดวง — เหล่านี้ user ต้องการให้ดวงดี ไม่ใช่หางาน
        $excludeKeywords = [
            'น้อมรับ', 'นอ้มรับ', 'ຂໍຍ້ອມຮັບ', 'ຍອມຮັບ', 'ยอมรับ',
            'สาธุ', 'ສາທຸ', 'ขอให้', 'ขอพร',
            'ทรัพย์สิน', 'ทรัพยสิน', 'ไหลมา', 'ไหลเท',
            'ดูดวง', 'ทำนาย', 'ดวง', 'หมอดู', 'ยิปซี', 'ไพ่', 'ลายมือ',
        ];
        foreach ($excludeKeywords as $kw) {
            if (mb_stripos($message, $kw) !== false) {
                return false;
            }
        }

        // 2. ต้องมี signal ชัดเจนว่าต้องการหารายได้ / มีปัญหาเงิน
        $signalKeywords = [
            'ไม่มีเงิน', 'เงินไม่พอ', 'เงินขาด', 'ขัดสน',
            'เป็นหนี้', 'หนี้สิน', 'ติดหนี้', 'มีหนี้',
            'ตกงาน', 'ว่างงาน', 'ไม่มีงาน',
            'หารายได้', 'รายได้เสริม', 'งานเสริม', 'งานออนไลน์', 'งานพิเศษ',
            'อยากรวย', 'อยากได้เงิน', 'อยากมีเงิน',
            'ขาดทุน', 'เศรษฐกิจไม่ดี', 'ลำบาก',
        ];
        foreach ($signalKeywords as $kw) {
            if (mb_stripos($message, $kw) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * ส่ง Affiliate Recruitment pitch ตอบคอมเม้นต์ "การเงิน"
     *
     * Flow:
     * 1. ตอบคอมเม้นต์สั้นๆ ชวนไปคุยใน inbox
     * 2. ส่ง DM อธิบายโปรแกรม affiliate + 2 ปุ่ม "อยาก"/"ไม่อยาก"
     * 3. บันทึก engagement กันส่งซ้ำ
     *
     * @param  array  $comment  Facebook comment payload
     */
    protected function sendAffiliateRecruitmentEngagement(array $comment): void
    {
        $fromId = $comment['from']['id'];
        $commentId = $comment['comment_id'];
        $postId = $comment['post_id'];
        $commentText = $comment['message'] ?? '';
        $fromName = $comment['from']['name'] ?? 'คุณ';

        // 🌐 (2026-11-03) FB web-only — ห้ามชวน affiliate ('ค่าชวน', 'เรื่องเงินมาถูกทาง') → ชุดห้องแม่หมอ
        if ($this->isFbWebOnlyCustomer((string) $fromId)) {
            $this->sendFbWebOnlyCommentEngagement($comment, true, $this->commentReplyAllowedForCurrentPage());

            return;
        }

        // ดึง user profile (fallback ใช้ชื่อจาก comment payload)
        $userProfile = $this->facebookService->getUserProfile($fromId);
        if (! is_array($userProfile)) {
            $userProfile = ['name' => $fromName, 'id' => $fromId];
        }
        $name = $userProfile['name'] ?? $fromName;

        // 👤 Persist name จาก comment payload ลง FortuneUserCredit (กันชื่อหายใน flow อื่น)
        FortuneUserCredit::rememberName($fromId, 'facebook', $name);

        // ข้อความตอบใต้คอมเม้นต์ (สั้น ไม่สปอยล์รายละเอียด)
        $commentReply = 'เรื่องเงินมาถูกทางแล้วค่ะ 🙏 แม่หมอมีเคล็ดลับง่ายๆ เช็คใน inbox นะคะ ✨';

        // ข้อความ DM — pitch โปรแกรม affiliate (greeting แบบ conditional ไม่ซ้อน "คุณคุณ")
        $hasName = ! empty($name) && $name !== 'คุณ';
        $greeting = $hasName ? "🙏 สวัสดีค่ะ คุณ{$name}" : '🙏 สวัสดีค่ะ';
        $dmMessage = "{$greeting}\n\n"
            ."เห็นเม้นต์เรื่องเงินแล้ว แม่หมอมีทางสร้างรายได้ง่ายๆ ให้ค่ะ\n\n"
            ."💰 ชวนเพื่อนมาดูดวงกับแม่หมอ\n"
            ."→ ได้ค่าชวน {$this->settings->fortuneLevel1Text(true, '/คน')}\n\n"
            ."✨ ไม่ต้องลงทุน ไม่มีความเสี่ยง\n"
            ."📌 ชวนได้ไม่จำกัดคน\n\n"
            .'สนใจไหมคะ?';

        $quickReplies = [
            ['content_type' => 'text', 'title' => '✅ อยาก', 'payload' => 'AFFILIATE_RECRUIT_YES'],
            ['content_type' => 'text', 'title' => '❌ ไม่อยาก', 'payload' => 'AFFILIATE_RECRUIT_NO'],
        ];

        // 1. ตอบคอมเม้นต์ (403 ล้มเหลวได้ถ้าไม่มี pages_manage_engagement)
        //    🔕 (2026-11-22) เส้นนี้เดิมไม่เช็กสวิตช์เลย — ปิดที่หลังบ้าน = ต้องไม่ตอบ (DM ยังส่ง)
        $publicReplySent = $this->commentReplyAllowedForCurrentPage()
            && $this->facebookService->replyToComment($commentId, $commentReply);

        // 2. ส่ง DM + Quick Replies ผ่าน Private Replies (bypass 24hr window)
        $this->facebookService->sendQuickReplies($fromId, $dmMessage, $quickReplies, [
            'from_comment_engagement' => true,
            'comment_id' => $commentId,
        ]);

        // 3. บันทึก engagement กันส่งซ้ำในโพสต์เดียวกัน
        FortuneCommentEngagement::create([
            'facebook_user_id' => $fromId,
            'facebook_post_id' => $postId,
            'facebook_comment_id' => $commentId,
            'comment_text' => $commentText,
            // ไม่ได้ตอบจริง = ไม่บันทึก (ตัวนับเพดานตอบสาธารณะอ่านคอลัมน์นี้)
            'comment_reply' => $publicReplySent ? $commentReply : null,
            'dm_message' => $dmMessage,
            'user_profile' => $userProfile,
            'engaged_at' => now(),
        ]);

        Log::info('💰 Affiliate Recruitment engagement sent', [
            'user_id' => $fromId,
            'post_id' => $postId,
            'comment_id' => $commentId,
        ]);
    }

    /**
     * จัดการ Echo Message (ข้อความที่แอดมินส่งจากเพจ)
     *
     * เมื่อแอดมินตอบ user ผ่าน Facebook Page Inbox จะมี message.is_echo = true
     * ใช้สำหรับ Admin Handover: บอทจะหยุดทำงานเมื่อแอดมินกำลังดูแลลูกค้า
     *
     * Facebook Echo Message structure:
     * - sender.id = page_id (เพจเป็นผู้ส่ง)
     * - recipient.id = user_id (user เป็นผู้รับ)
     * - message.is_echo = true
     * - message.app_id = app_id ของ bot (ถ้าส่งจาก bot จะมี app_id)
     *
     * @param  array  $messaging  ข้อมูล messaging event จาก Facebook
     */
    protected function handleEchoMessage(array $messaging): void
    {
        $recipientId = $messaging['recipient']['id'] ?? null;
        $appId = $messaging['message']['app_id'] ?? null;
        $messageText = $messaging['message']['text'] ?? '';
        // 🆔 (2026-05-20) sender.id ใน echo = Page ID (ไม่ใช่ admin individual)
        //    เก็บไว้เพื่อ:
        //      - รู้ว่าตอบจากเพจไหน (multi-page support)
        //      - debug/analytics ใน RAG Q&A
        $pageId = $messaging['sender']['id'] ?? null;

        // 🔍 (2026-05-20) Diagnostic log — confirm echo arrival + state
        //    ใช้ตรวจว่า FB ส่ง echo มาจริงไหม, และเหตุผลที่ skip (ถ้ามี)
        \Illuminate\Support\Facades\Log::info('🟢 FB Echo received', [
            'recipient_id' => $recipientId,
            'page_id' => $pageId,
            'app_id' => $appId,
            'is_human_typed' => empty($appId),
            'text_preview' => mb_substr($messageText, 0, 80),
            'capture_enabled' => (bool) ($this->settings->admin_qa_capture_enabled ?? true),
            'handover_enabled' => (bool) ($this->settings->admin_handover_enabled ?? true),
        ]);

        if (empty($recipientId)) {
            return;
        }

        // 🚦 (2026-05-20 v2.2) แยก bot vs human reply ผ่าน app_id เปรียบเทียบ
        //   เดิม: !empty($appId) → skip ทุก echo ที่มี app_id (ผิด!)
        //   ปัญหา: แอดมินตอบใน Meta Business Suite → echo มี app_id=263902037430900
        //          (= Business Suite's app_id) → ถูก skip ผิด เป็น Q&A ไม่เคยถูกจับ
        //   ใหม่: เปรียบเทียบ app_id กับ bot's app_id เฉพาะตัวเรา
        //          → bot's own echo (app_id=our_app) → หยุดตรงนี้ ไม่ทำอะไรต่อ
        //          → echo อื่นทั้งหมด → ไปต่อ (ต้องผ่านเพื่อให้ /aistop /aistart ยังใช้ได้)
        //   ⚠️ (2026-07-26) "ไปต่อ" ≠ "เก็บลง RAG" — การเก็บ RAG ย้ายไปคุมด้วย
        //      $isHumanTyped ข้างล่างแล้ว (Business Suite ไม่ถูกเก็บอีกต่อไป)
        //   Fallback: ถ้า settings->facebook_app_id ว่าง → ใช้ behavior เก่า (safe default)
        $ourBotAppId = (string) ($this->settings->facebook_app_id ?? '');
        $echoAppId = $appId !== null ? (string) $appId : '';

        if ($ourBotAppId !== '') {
            // มี settings → เช็คแม่นยำ — skip เฉพาะ bot ของเรา
            if ($echoAppId === $ourBotAppId) {
                return; // bot's own message
            }
        } else {
            // ไม่มี settings → fallback ใช้ behavior เก่า (กัน false positive)
            \Illuminate\Support\Facades\Log::warning(
                'FB Echo: facebook_app_id ใน settings ว่าง — ใช้ legacy check (skip ทุก echo ที่มี app_id)',
                ['echo_app_id' => $echoAppId]
            );
            if (! empty($appId)) {
                return;
            }
        }

        // 📚 (2026-05-19) Capture admin Q&A สำหรับ RAG learning
        //     (2026-05-20) v2 — ส่ง context (page_id, reading_id, reading_type) เข้า job
        //     (2026-05-20) v2.1 — ย้ายออกมาก่อน handover gate
        //                          เพราะ Capture เป็น feature แยกจาก handover
        //                          admin ต้องเรียนรู้สไตล์ได้ไม่ว่า handover จะ ON/OFF
        //   admin คนตอบลูกค้าใน Page Inbox → เก็บเป็นคู่ Q&A + category
        //   ถ้า settings ปิด admin_qa_capture ก็ skip (default เปิด)
        //
        // 🧹 (2026-07-26) เก็บเฉพาะ "แอดมินคนพิมพ์เอง" เท่านั้น (เจ้าของสั่ง)
        //   ที่มา: automation ฝั่ง Meta (ตอบกลับคอมเมนต์เป็นข้อความส่วนตัว) ยิงข้อความ
        //          โฆษณาไล่ลูกค้าไป LINE 274 ครั้ง/244 คน แล้วถูกเก็บเป็น "คำตอบแอดมิน"
        //          ปนลง RAG — เคสจริง: ลูกค้าถาม "ผมแอบชอบผู้หญิงคนนึง เขาชื่อคิม"
        //          แต่คำตอบที่ระบบจำไว้กลายเป็นลิงก์ LINE เปล่า ๆ
        //   กติกา: echo ที่ "ไม่มี app_id" = คนพิมพ์มือ (Page Inbox / แอป Messenger) → เก็บ
        //          echo ที่ "มี app_id" = เครื่องส่ง (automation / Meta AI / third-party) → ไม่เก็บ
        //   ⚠️ ผลข้างเคียงที่รับรู้แล้ว: แอดมินที่พิมพ์ในกล่องข้อความ Meta Business Suite
        //      จะติด app_id เดียวกับ automation → ถูกข้ามไปด้วย (payload FB แยกไม่ได้)
        //      ดู log '📚 AdminQA: ข้าม' เพื่อวัดว่าของแอดมินจริงตกหล่นเยอะแค่ไหน
        //      ถ้าตกหล่นเยอะ ค่อยยกระดับเป็นตัวจับ "ข้อความสำเร็จรูปซ้ำหลายคน" แทน
        $isHumanTyped = ($echoAppId === '');
        $captureEnabled = (bool) ($this->settings->admin_qa_capture_enabled ?? true);

        if ($captureEnabled && ! $isHumanTyped && trim($messageText) !== '') {
            \Illuminate\Support\Facades\Log::info('📚 AdminQA: ข้าม ไม่ใช่แอดมินคนพิมพ์', [
                'app_id' => $echoAppId,
                'source' => $echoAppId === self::META_BUSINESS_SUITE_APP_ID
                    ? 'meta_business_suite (คนพิมพ์ หรือ automation — แยกไม่ได้)'
                    : 'app อื่นที่ต่อกับเพจ',
                'recipient_id' => $recipientId,
                'text_preview' => mb_substr($messageText, 0, 60),
            ]);
        }

        if ($captureEnabled && $isHumanTyped && trim($messageText) !== '') {
            try {
                // 🔍 หา reading ที่ลูกค้ามี active ณ ขณะนี้ (7 วันล่าสุด)
                //    ใช้ classify category — รู้ว่า admin ตอบลูกค้าที่อยู่ใน state ไหน
                $activeReading = \App\Models\FortuneReading::where(function ($q) use ($recipientId) {
                    $q->where('facebook_user_id', $recipientId)
                        ->orWhere(function ($sub) use ($recipientId) {
                            $sub->where('platform', 'facebook')
                                ->where('platform_user_id', $recipientId);
                        });
                })
                    ->where('created_at', '>=', now()->subDays(7))
                    ->latest()
                    ->first();

                \App\Jobs\CaptureAdminQAJob::dispatch(
                    'facebook',
                    $recipientId,
                    $messageText,
                    null, // admin_user_id ไม่รู้ (FB Page Inbox ไม่บอก)
                    [
                        'app_id' => null,
                        // 🧹 (2026-07-26) ปั๊มไว้ในแถวเลย — ถ้าอนาคตมีขยะปนอีก
                        //    จะได้รู้ว่าแถวไหนมาจากตัวกรอง "คนพิมพ์" รุ่นนี้
                        'is_human_typed' => true,
                        'echo' => true,
                        'page_id' => $pageId,
                        'reading_id' => $activeReading?->id,
                        'reading_type' => $activeReading?->reading_type,
                    ],
                );
            } catch (\Throwable $e) {
                // non-blocking — ไม่ throw ออกมา กัน webhook fail
                \Illuminate\Support\Facades\Log::warning(
                    'FacebookWebhook: CaptureAdminQAJob dispatch ล้มเหลว',
                    ['error' => $e->getMessage()]
                );
            }
        }

        // 🎯 (2026-05-17) Manual control mode — แทนที่ auto-takeover เดิม
        //   user spec: "อัตโนมัติมันไม่เวิร์ค ถอนออกไปก่อน"
        // 🤫 (2026-10-06) /aistop /aistart = แอดมินสั่งเอง → ทำงานเสมอแม้ปิดสวิตช์ admin_handover_enabled
        //   (สวิตช์คุมแค่เทคโอเวอร์อัตโนมัติ — เดิมปิดสวิตช์แล้ว /aistop เงียบหายแต่บอทยังคุยแทรกแอดมิน)

        // 🎯 ตรวจ slash command — admin พิมพ์ /aistop หรือ /aistart เท่านั้น
        //    ที่จะ trigger pause/resume. ข้อความอื่นๆ ของ admin ปล่อยผ่าน (ไม่ takeover อัตโนมัติ)
        $isPauseCommand = $this->takeoverService->detectAdminPauseCommand($messageText);
        $isResumeCommand = $this->takeoverService->detectAdminResumeCommand($messageText);

        if (! $isPauseCommand && ! $isResumeCommand) {
            // 🤫 (2026-10-06, bug-hunt L12 — กฎใหม่ของเจ้าของ "แอดมินคุย = บอทหยุด")
            //   เดิม: แอดมินพิมพ์ตอบใน Page Inbox (ไม่ใช่คำสั่ง) → ไม่ทำอะไรกับเทคโอเวอร์เลย บอทคุยแทรกต่อ
            //   ใหม่: echo ที่ "คนพิมพ์เอง" (ไม่มี app_id) → เริ่ม/ต่อเทคโอเวอร์ให้เหลือ max(30, ค่าที่ตั้ง) นาที
            //   ⚠️ echo ที่มี app_id ของ Meta Business Suite ไม่นับ — แยกจาก automation ตอบคอมเมนต์ไม่ได้
            //      (automation ยิงหา 244 คน = จะเทคโอเวอร์ลูกค้าทั้งเพจโดยไม่มีแอดมินคุยจริง)
            $hasAttachment = ! empty($messaging['message']['attachments']);
            if ($isHumanTyped && (trim($messageText) !== '' || $hasAttachment)) {
                $this->ensureTakeoverForAdminEcho($recipientId, $messageText);
            }

            return;
        }

        // 🤝 หา reading ล่าสุดของ user นี้ — รวม COMPLETED ที่อยู่ใน Pro Session ด้วย
        $reading = FortuneReading::where(function ($q) use ($recipientId) {
            $q->where('facebook_user_id', $recipientId)
                ->orWhere(function ($sub) use ($recipientId) {
                    $sub->where('platform', 'facebook')
                        ->where('platform_user_id', $recipientId);
                });
        })
            ->where('created_at', '>=', now()->subDays(7))
            ->latest()
            ->first();

        // ไม่มี active conversation — สร้าง placeholder เพื่อให้ track ได้
        if (! $reading) {
            if ($isResumeCommand) {
                // resume แต่ไม่มี reading → ไม่ทำอะไร (ไม่มีอะไรให้ resume)
                Log::debug('Facebook /aistart: ไม่มี reading — ข้าม', [
                    'user_id' => $recipientId,
                ]);

                return;
            }
            // /aistop แต่ไม่มี reading → สร้าง placeholder
            $reading = FortuneReading::create([
                'facebook_user_id' => $recipientId,
                'platform' => 'facebook',
                'platform_user_id' => $recipientId,
                'reading_type' => 'basic',
                'conversation_status' => FortuneReading::STATUS_COMPLETED,
                'conversation_state' => ['placeholder' => true, 'source' => 'aistop_command'],
                'questions' => [],
                'ai_response' => '',
                'ai_provider' => 'none',
            ]);
        }

        // /aistart หรือ /ai → resume bot
        if ($isResumeCommand) {
            $this->takeoverService->resume($reading, null, true);
            Log::info('✨ Facebook /aistart: แอดมินสั่งให้บอทกลับมาทำงาน', [
                'reading_id' => $reading->id,
                'user_id' => $recipientId,
            ]);

            return;
        }

        // /aistop → manual takeover (แอดมินสั่งเอง → force แม้ปิดสวิตช์ · ไม่ระบุนาที = อย่างน้อย 30 นาที)
        $this->takeoverService->takeover(
            $reading,
            FortuneReading::TAKEOVER_REASON_MANUAL,
            null,
            null,
            '/aistop',
            true,
        );

        Log::info('🛑 Facebook /aistop: แอดมินสั่งให้บอทหยุด', [
            'reading_id' => $reading->id,
            'user_id' => $recipientId,
        ]);
    }

    /**
     * 🤫 (2026-10-06, bug-hunt L12) แอดมินพิมพ์หาลูกค้าใน Page Inbox → เริ่ม/ต่อเทคโอเวอร์ (บอทหยุดแทรก)
     *
     * เทคโอเวอร์ผูกกับบิลล่าสุดของลูกค้า (ด่านนับทุกบิลของคนนั้นอยู่แล้ว) · ไม่มีบิลเลย = สร้าง placeholder
     * แบบเดียวกับ /aistop · ล้มแบบเงียบ (webhook ต้องตอบ 200 ให้ Meta เสมอ)
     */
    protected function ensureTakeoverForAdminEcho(string $recipientId, string $messageText): void
    {
        try {
            $reading = FortuneReading::where(function ($q) use ($recipientId) {
                $q->where('facebook_user_id', $recipientId)
                    ->orWhere('platform_user_id', $recipientId);
            })
                ->orderByDesc('id')
                ->first();

            if (! $reading) {
                $reading = FortuneReading::create([
                    'facebook_user_id' => $recipientId,
                    'platform' => 'facebook',
                    'platform_user_id' => $recipientId,
                    'reading_type' => 'basic',
                    'conversation_status' => FortuneReading::STATUS_COMPLETED,
                    'conversation_state' => ['placeholder' => true, 'source' => 'admin_echo'],
                    'questions' => [],
                    'ai_response' => '',
                    'ai_provider' => 'none',
                ]);
            }

            $minutes = $this->takeoverService->ensureAdminTakeover(
                $reading,
                null,
                $messageText !== '' ? $messageText : '[แอดมินส่งไฟล์แนบ]',
                FortuneReading::TAKEOVER_REASON_AUTO_REPLY,
            );

            Log::info('🤫 Facebook echo: แอดมินพิมพ์ใน Page Inbox → เทคโอเวอร์ (บอทหยุดแทรก)', [
                'reading_id' => $reading->id,
                'user_id' => $recipientId,
                'minutes_started_or_extended' => $minutes,
            ]);
        } catch (\Throwable $e) {
            Log::warning('🤫 Facebook echo: เริ่ม/ต่อเทคโอเวอร์ไม่สำเร็จ (non-blocking)', [
                'user_id' => $recipientId,
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ]);
        }
    }

    /**
     * 🤫 (2026-10-06) แปลง messaging event → ข้อมูลขาเข้าของ TakeoverIngress (ชนิด/ข้อความ/รูป)
     *
     * ⚠️ สติกเกอร์ FB มาเป็น type=image + sticker_id ([[rule_fb_sticker_arrives_as_image]]) — แยกก่อน
     *
     * @return array<string, mixed>
     */
    protected function takeoverIngressPayload(array $messaging): array
    {
        $message = (array) ($messaging['message'] ?? []);
        $text = (string) ($message['text'] ?? '');

        if (! empty($message['quick_reply']['payload'])) {
            return [
                'kind' => 'quick_reply',
                'title' => $text,
                'payload' => (string) $message['quick_reply']['payload'],
            ];
        }

        foreach ((array) ($message['attachments'] ?? []) as $attachment) {
            $type = (string) ($attachment['type'] ?? '');
            $attachPayload = (array) ($attachment['payload'] ?? []);

            if ($type === 'image') {
                if (! empty($attachPayload['sticker_id'])) {
                    return ['kind' => 'sticker', 'text' => $text];
                }

                return [
                    'kind' => 'image',
                    'text' => $text,
                    'image_url' => (string) ($attachPayload['url'] ?? ''),
                ];
            }

            if (in_array($type, ['audio', 'video', 'file'], true)) {
                return ['kind' => $type, 'text' => $text];
            }
        }

        return ['kind' => $text !== '' ? 'text' : 'other', 'text' => $text];
    }

    /**
     * ตรวจสอบว่าแอดมินกำลังดูแล user คนนี้อยู่หรือไม่
     *
     * @param  string  $userId  Facebook User ID
     * @return bool true = แอดมินกำลังดูแล, บอทควรหยุดทำงาน
     */
    protected function isAdminActive(string $userId): bool
    {
        // ใช้ service กลางเพื่อ sync กับ LINE
        return $this->takeoverService->isActiveByPlatform('facebook', $userId);
    }

    /**
     * ประมวลผล direct message (Messenger)
     *
     * รองรับ:
     * - ข้อความ text
     * - รูปภาพ (image attachment)
     * - Quick reply payloads
     * - Conversational fortune telling flow (ใหม่)
     * - Admin Handover: บอทหยุดทำงานเมื่อแอดมินกำลังดูแล
     */
    protected function processMessage(array $messaging): void
    {
        // 🎯 (2026-09-01) ข้อความพิมพ์เอง = ไม่ใช่ explicit action — reset ธง one-shot
        //   (กัน event ก่อนหน้าใน batch เดียวกันตั้งค้างไว้)
        $this->explicitActionEvent = false;

        $senderId = $messaging['sender']['id'] ?? null;

        if (empty($senderId)) {
            return;
        }

        // ⏱️ (2026-08-09) ปั๊มเวลา "ทักเข้ามาล่าสุด" — ต้องอยู่บนสุดก่อน early return ทุกจุด
        //   ใช้ตัดสินว่ายังอยู่ในกรอบ 24 ชม. ของ FB ไหม ก่อนจะยิง DM ตรงหาใคร
        //   ⚠️ ห้ามพึ่ง FortuneContactSignal::last_seen_at อย่างเดียว — record() อยู่ท้ายเมธอด
        //      โดยมี return; คั่นก่อนหน้าถึง 13 จุด ⇒ ข้อความบางส่วนไม่เคยอัปเดตเวลา
        //      แล้วเราจะข้าม DM ที่จริงๆ ส่งถึงได้ (เสียลูกค้าฟรี)
        Cache::put('fb_last_inbound:'.$senderId, true, now()->addHours(24));

        // 🔒 (2026-05-03) H1 — Message ID dedupe (กัน FB webhook retry สร้าง reading ซ้ำ)
        //    FB จะ retry ถ้า server ตอบ non-200 ภายในไม่กี่วินาที — เคยทำให้:
        //      - reading ซ้ำ (start fortune flow 2 ครั้งสำหรับ message เดียว)
        //      - state machine สับสน (ถาม "วันเกิด" สอง message พร้อมกัน)
        //    Cache::add (atomic) — เขียนเฉพาะถ้า key ยังไม่มี = first wins, retry skip
        //    TTL 10 นาที — FB retry จะเสร็จในไม่กี่นาที, ไม่ต้องเก็บนาน
        $mid = $messaging['message']['mid'] ?? null;
        if (! empty($mid)) {
            $dedupeKey = 'fb_webhook_mid:'.$mid;
            if (! Cache::add($dedupeKey, true, now()->addMinutes(10))) {
                Log::info('🔁 FB webhook: skip duplicate mid (retry/replay)', [
                    'mid' => $mid,
                    'sender_id' => $senderId,
                    'has_text' => ! empty($messaging['message']['text']),
                ]);

                return;
            }
        }

        // บันทึกที่มาสตอรี่ก่อนด่านที่อาจ return แต่ยังไม่ตอบหรือเปลี่ยนบิล
        $story = $messaging['message']['reply_to']['story'] ?? null;
        $storyEvent = is_array($story) ? $this->trackStoryEvent($messaging, 'reply', $story) : null;

        // 📩 (2026-08-09) คำสั่งแอดมินเรื่องคอมเมนต์แปะลิงก์ — ตอบผ่าน Messenger (ฟรี)
        //    🛡️ แคบมากโดยตั้งใจ ห้ามกระทบลูกค้าแม้แต่นิดเดียว:
        //       - รหัสผูก = ต้องตรงกับรหัสสุ่มที่เพิ่งออกจากหน้าแอดมิน (อายุ 10 นาที ใช้ครั้งเดียว)
        //       - คำสั่ง = ต้องมาจาก PSID ที่ผูกไว้เท่านั้น + ข้อความตรงคำสั่งเป๊ะ
        //    ถ้าไม่เข้าเงื่อนไข → คืน null ทันที flow ลูกค้าเดินต่อเหมือนเดิม 100%
        //    (เคารพ feedback_never_interrupt_payment_to_prediction_flow — เทียบสตริงอย่างเดียว
        //     ไม่แตะ state/DB ของลูกค้า และไม่มีทางเข้าเงื่อนไขได้ถ้าไม่ใช่แอดมิน)
        $adminMsgText = $messaging['message']['text'] ?? '';
        if ($adminMsgText !== '') {
            try {
                $notifier = app(\App\Services\Fortune\CommentBlockAdminNotifier::class);
                $adminReply = $notifier->tryBind($senderId, $adminMsgText)
                    ?? $notifier->tryHandleCommand($senderId, $adminMsgText);

                if ($adminReply !== null) {
                    $this->facebookService->sendMessage($senderId, $adminReply);

                    return;
                }
            } catch (\Throwable $e) {
                Log::warning('คำสั่งแอดมิน (comment-link) ล้ม (non-blocking): '.$e->getMessage());
            }
        }

        // 🤫 (2026-10-06, เจ้าของสั่ง) แอดมินเทคโอเวอร์อยู่ → บอทเงียบสนิท ก่อนทุกด่าน/ทุก flow
        //    (กลับทิศ 2026-05-17 ที่ปล่อยปุ่ม/flow จ่ายเงิน/ข้อความอยากซื้อผ่าน)
        //    ข้อความถูกจดแชทล็อก + park + เก็บรูปเงียบ ๆ ที่ TakeoverIngress — ของที่จ่ายแล้วส่งตอนจบเทคโอเวอร์
        if (\App\Services\Fortune\TakeoverIngress::intercept('facebook', $senderId, $this->takeoverIngressPayload($messaging))) {
            return;
        }

        // 🎯 Quick Reply payload — explicit user selection ต้องผ่านก่อน takeover guard
        //    user spec (2026-05-17): "กดเลือกแพคเกจแล้ว ต้องเข้าโฟลการจ่ายเงิน อย่าขัด"
        $quickReplyPayload = $messaging['message']['quick_reply']['payload'] ?? null;
        if ($quickReplyPayload) {
            // 📇 (2026-09-01) กด quick reply = "คุยจริง" — ต้องบันทึก contact signal ตรงนี้
            //   (เส้นนี้ return ก่อนถึงจุด record ของทาง message ด้านล่าง → เดิมคนที่คุยด้วยปุ่มล้วน
            //   ดูเป็น "คนเงียบ" ในตัวกรอง link-spammer; ทาง postback บันทึกอยู่แล้ว :~4150)
            try {
                app(\App\Services\Fortune\FortuneContactSignalService::class)->record(
                    'facebook', $senderId, '', [], true, false,
                );
            } catch (\Throwable $e) {
                Log::debug('FB quick reply: contact signal record fail (non-blocking)', [
                    'error' => $e->getMessage(),
                ]);
            }

            $this->handleQuickReply($senderId, $quickReplyPayload);

            return;
        }

        // 🩹 (2026-08-12) ปุ่มที่ "หล่นมาเป็นข้อความ" — FB ส่ง title มาโดยไม่มี quick_reply.payload
        //
        //   เคสจริง 2026-08-12: ลูกค้ากดปุ่ม [🎁 รับดวงฟรีประจำวัน] แต่ FB ยัด mention
        //   "@Meta AI" นำหน้าให้ → กลายเป็น message.text ธรรมดา ไม่มี payload ติดมาเลย
        //   → หลุดด่านนี้ → ตกไปถึง AI chat → AI ตอบว่า "ระบบปิดบริการส่วนนี้ไปแล้ว"
        //     ใส่คนที่แค่มากดรับของฟรี (ทั้งที่บริการเปิดอยู่ปกติ)
        //   วันเดียวหลุด 6 ครั้ง เทียบกับ 7 ครั้งที่ payload มาถึงปกติ = เกือบครึ่ง
        //
        //   ⚠️ stripPlatformAiMention (2026-07-09) ตัด "@Meta AI" ได้อยู่แล้ว — แต่มันตัดที่
        //      FortuneConversationService::processMessage ซึ่งอยู่ **หลัง** ด่านนี้ไปไกลแล้ว
        //      ตอนถึงตรงนั้นข้อความไม่มีทางกลับไปเป็น "ปุ่ม" ได้อีก
        //
        //   แก้: เทียบข้อความกับ "ป้ายปุ่มจริง" แบบเป๊ะ (หลังตัด mention + emoji) → ยิงเข้า
        //   handleQuickReply เหมือนกดปุ่มจริงทุกประการ = guard ชุดเดียวกัน ไม่ต้องก็อปมาเขียนใหม่
        //
        //   ⚠️ **exact match เท่านั้น ห้าม substring** — ป้ายปุ่มบางใบพาไปหน้าจ่ายเงิน
        //      ประโยคคุยเล่นที่มีคำเหล่านั้นปนอยู่ต้องไม่ถูกลากเข้าปุ่ม
        //   📌 [[rule_fb_quickreply_label_arrives_as_text]]
        $titlePayload = $this->resolveQuickReplyPayloadFromTitle((string) ($messaging['message']['text'] ?? ''));
        if ($titlePayload !== null) {
            Log::info('🩹 FB: ป้ายปุ่มมาเป็นข้อความ (ไม่มี payload) → routing เหมือนกดปุ่มจริง', [
                'user_id' => $senderId,
                'payload' => $titlePayload,
                'text_preview' => mb_substr($messaging['message']['text'] ?? '', 0, 50),
            ]);

            // 📇 (2026-09-01) ป้ายปุ่มหล่นมาเป็นข้อความ = กดปุ่มจริง — บันทึก contact signal ด้วย
            try {
                app(\App\Services\Fortune\FortuneContactSignalService::class)->record(
                    'facebook', $senderId, '', [], true, false,
                );
            } catch (\Throwable $e) {
                Log::debug('FB title-payload: contact signal record fail (non-blocking)', [
                    'error' => $e->getMessage(),
                ]);
            }

            $this->handleQuickReply($senderId, $titlePayload);

            return;
        }

        // 🛑 Admin Handover: ถ้าแอดมิน /aistop → บอทหยุด (เฉพาะ chitchat)
        //
        // 🚨 (2026-05-17) FLOW BYPASS — ห้ามหยุด flow จ่ายเงิน/รับคำทำนาย
        //   user spec: "พิมพ์ 99 33 / กดเลือกแพคเกจ ต้องเข้า flow จ่ายเงิน อย่าขัด"
        if ($this->isAdminActive($senderId)) {
            $messageText = $messaging['message']['text'] ?? '';

            if (! $this->takeoverService->shouldBypassTakeover('facebook', $senderId, $messageText)) {
                Log::info('👨‍💼 Admin /aistop: บอทข้าม (chitchat ก่อนเข้า flow)', [
                    'user_id' => $senderId,
                    'message_preview' => mb_substr($messageText, 0, 50),
                ]);

                return;
            }

            Log::info('💰 Admin /aistop active แต่ flow bypass — ดำเนิน flow ต่อ', [
                'user_id' => $senderId,
            ]);
        }

        $messageText = $messaging['message']['text'] ?? '';
        $attachments = $messaging['message']['attachments'] ?? [];

        // 🎯 (2026-05-02) Auto-deliver pending prediction — กัน sticker/emoji silent ignore
        //   user request: "คนแก่ส่ง sticker → ระบบควรส่งคำทำนายเลย ไม่ต้องพิมพ์"
        //   ถ้ามี deep_response รอส่ง → ส่งทันที ไม่ว่า user ส่งอะไรมา (text/sticker/emoji/image)
        //
        // 🚨 (2026-05-17) กฎเด็ดขาด: ต้องอยู่ก่อน customer handoff check — กันคำทำนายค้าง
        //   เคส: ลูกค้าจ่าย 39฿ + พิมพ์ "คุยกับคน" → ต้องได้คำทำนายก่อน + alert admin
        //   (เดิม customer handoff อยู่ก่อน + auto-takeover → คำทำนายไม่ส่ง)
        //   ใหม่: alert-only mode → ส่งคำทำนายก่อน แล้ว handoff ส่ง alert ทีหลัง
        $pendingDelivery = FortuneReading::where('facebook_user_id', $senderId)
            ->where('is_paid', true)
            ->whereNotNull('deep_response')
            ->where('deep_response', '!=', '')
            ->where('conversation_status', FortuneReading::STATUS_COMPLETED)
            ->latest()
            ->first();

        if ($pendingDelivery && ! $pendingDelivery->getConversationState('reading_sent_directly', false)) {
            Log::info('FB: pending deep reading detected → bypass silent rules + deliver', [
                'sender_id' => $senderId,
                'reading_id' => $pendingDelivery->id,
                'has_text' => ! empty($messageText),
                'has_attachments' => ! empty($attachments),
            ]);
            // ใช้ processConversationalMessage ที่มี logic ส่งคำทำนายเต็มในตัว
            // ส่ง text เป็น 'อ่านคำทำนาย' ถ้า user ส่ง sticker/emoji เพื่อ trigger ส่งคำทำนาย
            $effectiveText = $messageText ?: 'อ่านคำทำนาย';
            $this->processConversationalMessage($senderId, $effectiveText);

            return;
        }

        // 🚫 (2026-05-22) Ban guard — user ที่ถูกแบนห้ามบอทคุยด้วย
        //    ⚠️ ต้องอยู่ "หลัง" pendingDelivery — กันลูกค้าจ่ายแล้วถูกแบนกลางทาง คำทำนายค้าง
        //    Facebook บล็อกจากเพจจริงผ่านบริการแบนกลาง และไม่ส่งเตือนซ้ำ
        $activeBan = $this->banService->getActiveBan('facebook', $senderId);
        if ($activeBan !== null) {
            if ($this->banService->shouldNotify($activeBan)) {
                $banMessage = $this->banService->buildBanReplyMessage($activeBan);
                try {
                    $this->facebookService->sendMessage($senderId, $banMessage);
                    $this->banService->recordNotification($activeBan);
                } catch (\Throwable $e) {
                    Log::warning('FB ban: ส่งข้อความเตือนแบนล้มเหลว (non-blocking)', [
                        'sender_id' => $senderId,
                        'ban_id' => $activeBan->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info('🚫 FB: ignore banned user', [
                'sender_id' => $senderId,
                'ban_id' => $activeBan->id,
                'attempt_count' => $activeBan->attempt_count,
                'permanent' => $activeBan->isPermanent(),
            ]);

            return;
        }

        // 🎭 (2026-09-08, เจ้าของสั่ง) ด่านยิงสติกเกอร์/อีโมจิรัว — รู้ทัน / เงียบ / เตือน / ระงับ
        //    ⚠️ ต้องอยู่ "หลัง" pendingDelivery + ด่านแบน (กันลูกค้าจ่ายแล้วคำทำนายค้าง)
        //       และ "ก่อน" ทุก flow ที่ผลิตคำตอบ — ไม่งั้นเส้น waiting_payment / filtered
        //       ยังส่งข้อความออกอยู่ดีแม้ด่านจะตัดสินว่าให้เงียบ
        //
        //    เคสจริง FTU-260908-Y1018 (แสนที เล็ก): เปิดบิล 39฿ ไม่จ่าย แล้วยิง 113 ข้อความ
        //    ใน 15 นาที (สติกเกอร์/อีโมจิล้วน 73 ใบ) บอทถูกลากตอบกลับ 94 ข้อความ
        //    เพราะ "มีบิลค้าง" = ได้เกราะ active flow — ด่านสติกเกอร์เดิมทั้ง 3 ตัว gate ผิดที่หมด
        $gestureVerdict = app(\App\Services\Fortune\GestureFloodGuard::class)->check(
            'facebook',
            $senderId,
            $messageText,
            $attachments,
            // 🏷️ lazy — ยิง Graph เฉพาะตอนด่านจะบันทึกความผิดจริง ไม่ใช่ทุกข้อความขาเข้า
            function () use ($senderId) {
                $p = $this->facebookService->getUserProfile($senderId);

                return trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? '')) ?: ($p['name'] ?? null);
            },
        );

        if ($gestureVerdict['action'] !== \App\Services\Fortune\GestureFloodGuard::ACTION_PASS) {
            if (! empty($gestureVerdict['message'])) {
                try {
                    $this->facebookService->sendMessage($senderId, $gestureVerdict['message']);
                } catch (\Throwable $e) {
                    Log::warning('FB gesture flood: ส่งข้อความเตือนล้มเหลว (non-blocking)', [
                        'sender_id' => $senderId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info('🎭 FB: gesture flood guard → '.$gestureVerdict['action'], [
                'sender_id' => $senderId,
            ]);

            return;
        }

        // คนตอบสตอรี่ด้วยอีโมจิ/คำสั้น ๆ → ชวนบอกวันเกิด หลังด่านบิล/แบน/สแปม
        // ข้อความที่มีตัวเลขหรือมีเนื้อหาปกติยังเข้า flow เดิมทุกประการ
        if ($storyEvent && empty($attachments) && $this->isShortStoryReply($messageText)
            && $this->welcomeStoryVisitor($senderId, $storyEvent)) {
            return;
        }

        // ❤️ (2026-09-27) ลูกค้าขอบคุณล้วน / ส่งสติกเกอร์ / อีโมจิล้วน → แม่หมอกดหัวใจบนข้อความนั้น
        //    เจ้าของ: "ใช้...อีโมชั่นอื่นๆ ของเฟชบุ๊ค เพื่อให้เหมือนคน"
        //    รีแอคชันไม่สร้างกล่องใหม่ในแชท = ไม่แทรก flow ใด ๆ (รวมช่วงรอโอน → คำทำนาย)
        //    อยู่หลังด่านแบน + ด่านสติกเกอร์รัว ⇒ คนที่โดนเงียบ/ระงับไม่ได้หัวใจ · คูลดาวน์ 60 วิ/คน
        //    ⚠️ ของประดับ — ล้มยังไงก็ต้องไหลต่อ ห้าม return ตรงนี้
        try {
            $gestureOnly = false;
            if (trim((string) $messageText) === '') {
                foreach ($attachments ?? [] as $att) {
                    if (($att['type'] ?? '') === 'sticker' || isset($att['payload']['sticker_id'])) {
                        $gestureOnly = true;
                        break;
                    }
                }
            } elseif (! preg_match('/[\p{L}\p{N}]/u', (string) $messageText)) {
                // อีโมจิ/สัญลักษณ์ล้วน เช่น "🙏🙏" "❤️"
                $gestureOnly = true;
            }

            app(\App\Services\Fortune\FortuneGestureSender::class)->reactToInbound(
                $this->facebookService,
                $senderId,
                $mid,
                (string) $messageText,
                $gestureOnly
            );
        } catch (\Throwable $e) {
            Log::debug('FB: กดหัวใจข้อความลูกค้าไม่สำเร็จ (non-blocking)', [
                'sender_id' => $senderId,
                'exception' => get_class($e),
            ]);
        }

        // 🔒 (2026-05-20) IN-PREDICTION guard — ห้าม handoff/affiliate ระหว่างทำนาย
        //    User spec: ระหว่างทำนาย ไม่ต้องคุยกับคน ไม่ต้องโยน affiliate
        //    เดี๋ยวแอดมินจะแทคเอง ถ้าจำเป็น (admin /aistop ยัง win)
        $inPredictionGuardActive = false;
        try {
            $inPredictionGuardActive = $this->conversationService->isInPrediction($senderId);
        } catch (\Throwable $e) {
            Log::debug('FB: in-prediction guard check fail (non-blocking)', [
                'error' => $e->getMessage(),
            ]);
        }

        // 🙋 (2026-05-17) Customer handoff — alert-only mode (ไม่ takeover อัตโนมัติ)
        //    ลูกค้าพิมพ์ "คุยกับคน" → ส่งข้อความ "รอแอดมิน" + alert admin
        //    ⚠️ ต้องอยู่หลัง pendingDelivery — กันลูกค้าจ่ายแล้วพิมพ์ "คุยกับคน" คำทำนายค้าง
        //    🔒 (2026-05-20) skip ถ้าอยู่ระหว่างทำนาย (ห้ามแทรก)
        if (! $inPredictionGuardActive
            && ! empty($messageText)
            && $this->takeoverService->detectCustomerHandoffRequest($messageText)) {
            $this->handleCustomerHandoffRequest($senderId, $messageText);

            return;
        }

        // 💰 (2026-05-17) Affiliate interest — opt-in only: คนทักว่าอยากทำ/อยากแชร์/ขอลิงก์
        //    ส่ง Button Template "เข้าระบบด้วย Facebook" → FB OAuth → หน้าแชร์ลิงก์
        //    ⚠️ ต้องอยู่หลัง pendingDelivery — กันลูกค้าจ่ายแล้วถามอยาก-ทำ-แชร์ตอนรอคำทำนาย
        //    ลูกค้าที่จ่ายเงินแล้ว = ส่งคำทำนายก่อน, ถามต่อในวันถัดไป
        //    🔒 (2026-05-20) skip ถ้าอยู่ระหว่างทำนาย (ห้ามแทรก)
        if (! $inPredictionGuardActive
            && ! empty($messageText)
            && $this->conversationService->looksLikeAffiliateInterestRequest($messageText)) {
            $this->sendFacebookAffiliateInvite($senderId);

            return;
        }

        // 🛡️ (2026-05-24) VIP Bypass — ลูกค้าจ่ายเงินแล้ว + ยังทำนายอยู่ → ห้ามมี guard ใดบล็อก
        //   User directive: "ลูกค้าจ่ายตังแล้ว อย่าเอาอะไรไปขวาง บายพาสให้หมด จบการทำนายค่อยว่ากันใหม่"
        //   เคสจริง P7572 (2026-05-24): ลูกค้ากด Quick Reply "🃏 เปิดไพ่ใบถัดไป" 3 ครั้งใน 30s
        //     → repeat_flood silence 5 นาที → พิมพ์อะไรก็ไม่ตอบ → โวย
        //   ครอบคลุม: paid + status active (CELTIC_PICKING/AWAITING/GENERATING/QA_PROMPT, GENERATING)
        //   ลบ spam silence + clear cache ที่อาจค้างอยู่ทันที (กันลูกค้าเก่าที่ติดอยู่แล้ว)
        $isVipPaid = $this->conversationService->hasPaidActiveReading($senderId);

        // 🕵️ (2026-05-30) ติดตามพฤติกรรม contact — หาคนที่ "ส่งแต่ลิงก์/รูป ไม่เคยคุย"
        //   ตรวจดูภายหลังด้วย: php artisan fortune:scan-link-spammers (--execute = แบน+block FB)
        //   🛡️ บันทึกแบบ non-blocking — ถ้าพังห้ามกระทบ flow หลัก
        //   🛡️ ลูกค้าจ่ายเงิน/เคยมี reading/กดปุ่ม → whitelist อัตโนมัติใน service (ไม่มีวันโดนแบน)
        // ⚠️ ประกาศไว้นอก try — ด่านแบน/การ์ดสินค้าด้านล่างอ่านค่าพวกนี้ต่อ
        //    ถ้า record พังกลางทาง ต้องได้ค่าปลอดภัย (ไม่มี signal = ไม่แบนใคร)
        $contactSignal = null;
        $hasReadingOrPaid = $isVipPaid;

        try {
            // 🩹 (2026-08-08) เดิมใช้แค่ ->exists() = "มีแถว reading ก็พอ"
            //   → กดเปิดเมนูดูดวงแล้วหายไป (ไม่จ่ายสักบาท) ก็ได้เกราะ whitelist ตลอดชีพ
            //   เคสจริง PSID 27713676774998286: เปิดเมนู 08-06 ไม่จ่าย → 08-08 ยิงลิงก์แชร์
            //   13 ครั้งใน 11 นาที ระบบนับเป็น "คุยจริง" ทั้งหมด แตะไม่ได้เลย
            //   🛡️ ยังนับ transfer_reported / paid_at / slip_received_at ด้วย — คนที่ "แจ้งโอน/ส่งสลิป"
            //      แต่ระบบยังไม่ยืนยัน ต้องได้เกราะเหมือนเดิม (กัน false-ban คนส่งสลิปซ้ำๆ)
            $hasReadingOrPaid = $isVipPaid
                || FortuneReading::where('facebook_user_id', $senderId)
                    ->where(function ($q) {
                        $q->where('is_paid', true)
                            ->orWhere('transfer_reported', true)
                            ->orWhereNotNull('paid_at')
                            ->orWhereNotNull('slip_received_at');
                    })
                    ->exists();

            $contactSignal = app(\App\Services\Fortune\FortuneContactSignalService::class)->record(
                'facebook',
                $senderId,
                $messageText,
                $attachments,
                // 🩹 (2026-09-01) จุดนี้ = false เสมอ — เส้น quick reply return ไปก่อนหน้านานแล้ว
                //   (การกดปุ่มถูกบันทึกที่สาขา quick reply/title-payload ด้านบนแทน)
                false,
                $hasReadingOrPaid,
            );
        } catch (\Throwable $e) {
            Log::debug('FB: contact signal record fail (non-blocking)', ['error' => $e->getMessage()]);
        }

        // 🚫 (2026-09-02, เจ้าของสั่ง) ยิงลิงก์/รูปติดต่อกันครบ 5 ครั้ง → แบน 7 วัน · ทำซ้ำ = ถาวร
        //   ต้องอยู่ "ก่อน" spam guard — ด่านสแปมแค่ปิดปาก 5 นาทีแล้ว return
        //   คนยิงรัวจึงวนกลับมาได้เรื่อยๆ โดยไม่มีอะไรนับว่าเขาทำมากี่ครั้งแล้ว
        //   🛡️ ลูกค้าจ่ายเงิน/แจ้งโอน/ส่งสลิป ถูกกันออกตั้งแต่ตอนนับ streak แล้ว (กันซ้ำอีกชั้นตรงนี้)
        if (! $isVipPaid && ! $hasReadingOrPaid && $this->banBurstLinkImageSpammer($senderId, $contactSignal)) {
            return;
        }

        // 🚫 (2026-04-28) Spam guard — ปิดการตอบสนองคนป่วน
        // กัน: ส่งวิดีโอ/รูปสุ่ม/ลิงก์/ข้อความซ้ำ ๆ
        // ⚠️ (2026-05-24) Skip ถ้าเป็น VIP paid customer ระหว่างทำนาย
        if (! $isVipPaid && $this->isUserSpamming($senderId, $messageText, $attachments)) {
            // 🛒 (2026-09-02, เจ้าของสั่ง) "ส่งสินค้าเสมอ เมื่อมีการส่งลิงก์หรือภาพ"
            //   ด่านสแปม return ตรงนี้ = เดิมการ์ดของที่รออยู่ข้างล่าง (บรรทัด ~3350) ไม่เคยได้ทำงาน
            //   กับลิงก์ภายนอกเลยสักครั้ง (prod ยืนยัน: gesture_image 150 ใบ/7 วัน แต่ gesture_link = 0)
            //   ⚠️ เพดานวันละใบ · คนสั่งเงียบ · คนถูกแบน ยังคุมอยู่ใน FortuneMuOfferService เหมือนเดิม
            $this->offerProductsOnSilencedMessage($senderId, $messageText, $attachments);

            // ไม่ตอบ ไม่ log error — แค่ log info สำหรับ audit
            Log::info('🚫 Fortune: ignore spam message (silenced)', [
                'sender_id' => $senderId,
                'has_attachments' => ! empty($attachments),
                'text_preview' => mb_substr($messageText, 0, 50),
            ]);

            return;
        }

        // 🛡️ (2026-05-24) VIP paid → clear spam keys ที่อาจค้างจากก่อนหน้า (กันลูกค้าเดิมที่ติด silence)
        if ($isVipPaid) {
            foreach (['fortune:spam:silenced', 'fortune:spam:rate', 'fortune:spam:repeat'] as $k) {
                Cache::forget("{$k}:{$senderId}");
            }
        }

        // 🔇 (2026-05-01) Silent rule — ลูกค้าสั่ง: รูป/ลิงก์/วิดีโอ/อีโมจิ/sticker นอก fortune flow → ห้ามตอบ
        //    เช็ค active fortune flow ก่อน (มี active = อยู่กลางขั้นตอนทำนาย/ชำระ)
        $hasActiveFortune = FortuneReading::where('facebook_user_id', $senderId)
            ->where('conversation_status', '!=', FortuneReading::STATUS_COMPLETED)
            ->exists();

        // ตรวจสอบว่ามีรูปภาพแนบมาหรือไม่
        $userImageUrl = null;
        if (! empty($attachments)) {
            // 👍 สติกเกอร์ได้ null — ไม่วิ่งเข้าเส้นรูป/สลิป/vision (เหตุผลอยู่ที่ extractImageFromAttachments)
            $userImageUrl = $this->facebookService->extractImageFromAttachments($attachments);

            $hasSticker = false;
            foreach ($attachments as $att) {
                if (($att['type'] ?? '') === 'sticker' || isset($att['payload']['sticker_id'])) {
                    $hasSticker = true;
                    break;
                }
            }

            // 👍 (2026-08-13) Sticker ระหว่าง Celtic active = ลูกค้ากดถูกใจ/รับทราบ — ไม่ใช่รูปให้วิเคราะห์
            //   เคสจริง reading 11055 (ยุวารีย์): ลูกค้ากด 👍 ตอบรับหลังทุกข้อความของบอท
            //   → sticker (FB ส่งมาเป็น type=image + payload.sticker_id) หลุดเข้า Celtic paid vision
            //   ได้ 2 ทาง (bypass ด้านล่าง + fallthrough ผ่าน classifier ที่ fail-open เป็น general_photo)
            //   → วิเคราะห์ "รูปนิ้วโป้ง" เต็มรูปแบบ 3 รอบ + เผาสิทธิ์คำถาม 3 ข้อ + แย่งช่องพื้นดวง Q1
            //   Fix: sticker เดี่ยว (ไม่มีข้อความ) + celtic active → ตอบ resume ตามสถานะครั้งแรก
            //   (คง intent 2026-05-04 "ลูกค้าจ่ายแล้วส่ง sticker ห้ามเงียบสนิท") แล้วเงียบใน cooldown
            //   10 นาที — ไม่เข้า vision/classifier/slip ไม่สร้าง question record ไม่กินสิทธิ์เด็ดขาด
            //   (sticker ที่มาพร้อมข้อความ = เจตนาถามจริง → ปล่อยไหลตาม flow เดิม)
            if ($hasSticker && empty($messageText)) {
                $celticActiveSticker = FortuneReading::where('facebook_user_id', $senderId)
                    ->whereIn('conversation_status', FortuneReading::CELTIC_ACTIVE_STATUSES)
                    ->latest()
                    ->first();

                if ($celticActiveSticker) {
                    $stickerAckKey = 'fortune:sticker_ack:'.$senderId;
                    $sentResumeAck = false;
                    if (! Cache::has($stickerAckKey)) {
                        Cache::put($stickerAckKey, 1, 600);
                        try {
                            $resume = app(CelticCrossService::class)->buildResumeMessage($celticActiveSticker, 'sticker');
                            $resumeOpts = empty($resume['quick_replies']) ? [] : ['quick_replies' => $resume['quick_replies']];
                            $this->facebookService->sendMessage($senderId, $resume['message'], $resumeOpts);
                            $sentResumeAck = true;
                        } catch (\Throwable $stickerErr) {
                            Log::debug('FB: sticker resume message fail (non-blocking)', [
                                'error' => $stickerErr->getMessage(),
                            ]);
                        }
                    }

                    Log::info('FB: sticker ระหว่าง Celtic active → รับทราบ (ไม่เข้า vision ไม่กินสิทธิ์)', [
                        'sender_id' => $senderId,
                        'reading_id' => $celticActiveSticker->id,
                        'celtic_status' => $celticActiveSticker->conversation_status,
                        'sent_ack' => $sentResumeAck,
                    ]);

                    return;
                }
            }

            // 🛡️ (2026-05-20 Patch 1+2) Celtic paid 99฿ bypass — ตรวจก่อนทุกอย่าง
            //   เหตุผล: ลูกค้าจ่าย 99฿ ส่งรูป → ต้องได้ vision ทันที ห้ามถูก spam block / classify ผิด
            //   • Patch 1: skip spam guard (paid → ไม่ใช่ spam แม้ส่งหลายรูป)
            //   • Patch 2: skip classifier (Celtic + picked=10 = ส่งให้ vision ตรง ไม่เสี่ยง classify ผิด)
            $isCelticPaidVision = false;
            if ($userImageUrl) {
                $celticPaidCheck = FortuneReading::where('facebook_user_id', $senderId)
                    ->whereIn('conversation_status', [
                        FortuneReading::STATUS_CELTIC_AWAITING_QUESTION,
                        FortuneReading::STATUS_CELTIC_GENERATING,
                    ])
                    ->where('reading_type', FortuneReading::READING_TYPE_CELTIC_CROSS)
                    ->latest()
                    ->first();

                if ($celticPaidCheck && $celticPaidCheck->getCelticPickedCount() >= 10) {
                    $isCelticPaidVision = true;
                    Log::info('FB: Celtic paid vision path → bypass spam+classifier', [
                        'sender_id' => $senderId,
                        'reading_id' => $celticPaidCheck->id,
                    ]);

                    // ส่ง vision ตรง — ไม่ผ่าน spam/classifier
                    $this->handleCelticVisionImage($senderId, $userImageUrl, $messageText, $celticPaidCheck);

                    return;
                }
            }

            // 🚫 (2026-05-20 Phase 3b.5) Spam guard — ก่อน dispatch อื่น
            //   ลูกค้าส่งรูปรัวๆ (>= 3/10s) → silent cooldown 60s
            //   sustained (>= 5/60s) → cooldown 5 นาที + alert admin
            //   user spec 2026-05-20: "ถ้าส่งรูปรัวๆ จะถือว่าสแปม"
            //   ⚠️ Patch 1: Celtic paid bypass แล้ว — มาถึงตรงนี้ = non-paid Celtic / no active
            //   🛡️ (2026-05-24) VIP Bypass — paid + active reading → skip image spam ด้วย
            if ($userImageUrl && ! $isVipPaid) {
                try {
                    $spamGuard = app(ImageSpamGuard::class);
                    $spamCheck = $spamGuard->check('facebook', $senderId);
                    if ($spamCheck['blocked']) {
                        Log::info('FB: image spam cooldown active → silent', [
                            'sender_id' => $senderId,
                            'level' => $spamCheck['level'],
                            'cooldown_until' => $spamCheck['cooldown_until'],
                        ]);

                        return;
                    }
                    // Record this image — อาจ trigger cooldown ถ้าครบเกณฑ์
                    $spamRecord = $spamGuard->record('facebook', $senderId);
                    if ($spamRecord['triggered']) {
                        Log::info('FB: image spam triggered (silent)', [
                            'sender_id' => $senderId,
                            'level' => $spamRecord['level'],
                            'count' => $spamRecord['count'],
                        ]);

                        return;
                    }
                } catch (\Throwable $spamErr) {
                    // Spam guard fail = ไม่ block flow ปกติ
                    Log::debug('FB: spam guard exception (non-blocking)', [
                        'error' => $spamErr->getMessage(),
                    ]);
                }
            }

            // 🌐 (2026-11-03) FB web-only — ด่านรูปภาพ (design 1.4)
            //    ระดับ A (ของจ่ายแล้วกำลังส่ง) → เดินโฟลเดิมด้านล่าง
            //    ระดับ B (บิลค้างก่อนสลับธง) → ตรวจสลิปของบิลเดิม ตอบสั้น ไม่ออกบิลใหม่
            //    ระดับ C → ห้ามเรียก SlipOK: คล้ายสลิป = เก็บหลักฐาน+แจ้งแอดมิน / รูปอื่น = กล่องห้องแม่หมอ
            //    ⚠️ อยู่หลังด่านสแปมรูป (คนยิงรูปรัวยังโดนเงียบ) และก่อน classifier/slip/returning-slip ทุกเส้น
            if ($userImageUrl && $this->fbWebOnlyImageGate($senderId, $userImageUrl)) {
                return;
            }

            // 🆕 (2026-05-20 Phase 3b.5) Classify image intent ก่อน routing
            // ⚠️ (2026-05-24) Gate classify ที่ $hasActiveFortune เท่านั้น
            //    User spec: "ห้ามใช้ image_vision กับระบบ chat ทั่วไป เพราะมันเปลืองโควต้า"
            //    เคส no active flow → skip classify (Vision quota saved) + silent ignore
            //    เคส active flow → classify ตามเดิม:
            //      • payment_slip       → slip handler
            //      • fortune_subject    → Celtic vision (ถ้า Celtic+10ใบ) หรือ slip handler
            //      • general_photo      → slip handler (active flow + รูป)
            //      • emoji_sticker      → silent
            //      • nonsense           → silent
            //    Fallback: ถ้า classifier fail → fall through ไป existing logic (zero regression)
            //    ⚠️ Patch 2: Celtic paid vision bypassed ก่อนถึงตรงนี้แล้ว
            $intent = null;
            if ($userImageUrl && $hasActiveFortune) {
                try {
                    $intentResult = app(ImageIntentClassifier::class)->classify($userImageUrl, 'celtic_active');
                    $intent = $intentResult['intent'] ?? null;

                    Log::info('FB: image classified (active flow)', [
                        'sender_id' => $senderId,
                        'intent' => $intent,
                        'confidence' => $intentResult['confidence'] ?? null,
                        'reason' => $intentResult['reason'] ?? null,
                    ]);
                } catch (\Throwable $clErr) {
                    Log::debug('FB: classifier exception (fall through to legacy logic)', [
                        'error' => $clErr->getMessage(),
                    ]);
                }
            }

            // 🤐 Emoji/nonsense → silent (ไม่ตอบ ไม่ flood ลูกค้า)
            //    หมายเหตุ: intent=null เมื่อ no active flow → in_array=false → fall through
            if (in_array($intent, [ImageIntentClassifier::INTENT_EMOJI_STICKER, ImageIntentClassifier::INTENT_NONSENSE], true)) {
                Log::debug('FB: emoji/nonsense → silent', [
                    'sender_id' => $senderId,
                    'intent' => $intent,
                ]);

                return;
            }

            // 🔇 (2026-05-24) ไม่มี active flow + attachment ใดๆ → silent ทุกประเภท
            //    User: "ตอนลูกค้าส่งรูปในแชทปกติ → เงียบ ไม่ตอบ"
            //    Vision classify ถูก skip ไปแล้ว (gate ที่ $hasActiveFortune) — saved quota
            if (empty($messageText) && ! $hasActiveFortune) {
                // 👋 (2026-07-06) สติกเกอร์/ไอคอน (ไม่ใช่รูปสลิป) จากลูกค้าที่ไม่มีดูดวงค้าง
                //   → ทักทายชวนดูดวง แทนที่จะเงียบ (เจ้าของรายงาน: ลูกค้าอยากดูดวง กดส่งไอคอนมา
                //   แต่บอทไม่ตอบ = พลาดลูกค้า). สติกเกอร์ไม่ใช่สลิป → ข้าม slip-capture/vision ทั้งหมด
                if ($hasSticker) {
                    $this->sendGestureEngagementNudge($senderId, 'sticker');
                    // 🛒 ทักทายมี throttle 6 ชม. — การ์ดสินค้ามีเพดานของตัวเอง (วันละครั้ง)
                    //    จึงเรียกแยกกัน ไม่ผูกกับผลของการทักทาย
                    $this->offerProductsOnGesture($senderId, 'sticker');

                    return;
                }

                // 🧾 (2026-06-01) ก่อน silent — ลูกค้า returning (ทิ้งบิล/บิลหมดอายุ) ส่ง "รูปสลิป" ยืนยันการโอน
                //    → ตรวจ+กู้บิล ไม่ใช่ทิ้งเงียบ (parity กับ LINE — bug เดียวกัน: returning-slip recovery
                //    wired ใน handleSlipImageOnly ซึ่งถูกเรียก *หลัง* guard นี้ → no-active-flow มาไม่ถึง)
                //    🛡️ Cheap-guard: เช็ค recoverable Celtic ก่อน (1 indexed query) — รูปเล่นๆ ไม่มีบิลค้าง → ไม่ยิง SlipOK
                $hasRecoverableCeltic = ! empty($userImageUrl)
                    && (new \App\Services\Fortune\SlipOkService($this->settings))->isEnabled()
                    && (
                        // 🆕 (2026-06-01) เพิ่งขอสลิปไป (paid-claim ไม่มีบิลค้าง) → ตรวจรูปสลิปที่ตามมา + แจ้งแอดมิน
                        \Illuminate\Support\Facades\Cache::has('fortune:returning_slip_ask:'.$senderId)
                        || FortuneReading::where('facebook_user_id', $senderId)
                            ->where('reading_type', FortuneReading::READING_TYPE_CELTIC_CROSS)
                            ->where('created_at', '>=', now()->subDays(3)) // อนุโลม 3 วัน (sync SlipOkService::MAX_SLIP_AGE_DAYS)
                            ->where(function ($q) {
                                $q->where('is_paid', false)
                                    ->orWhereNull('celtic_questions_used')
                                    ->orWhere('celtic_questions_used', '<=', 0);
                            })
                            ->exists()
                        // 🧾 (2026-09-13) บิลดูดวง 39 ออก QR แล้วหมดเวลา — รูปอาจเป็นสลิปที่โอนตามมาทีหลัง
                        //   (Pantaree Donpar: บิลหมดเวลาเมื่อคืน → ไปโอนที่ร้านตอนเช้า) → processLateDeepSlip
                        //   ไม่ใช่สลิปชัด ๆ = เงียบ + เก็บรูปตามเดิม · ไม่นับ strike
                        || (($this->settings->slipok_auto_provision ?? true)
                            && $this->conversationService?->findAbandonedUnpaidDeepBill($senderId) !== null)
                    );

                if ($hasRecoverableCeltic) {
                    try {
                        $ret = $this->conversationService->handleReturningSlipImage('facebook', $senderId, $userImageUrl, null);
                        if ($ret !== null) {
                            $this->channelManager->sendResponse('facebook', $senderId, $ret, [
                                'from_admin' => true,
                                'message_tag' => 'POST_PURCHASE_UPDATE',
                            ]);

                            Log::info('Facebook: returning slip image (no active flow) → ตรวจ+ตอบ', [
                                'sender_id' => $senderId,
                                'action' => $ret['action'] ?? null,
                            ]);

                            return;
                        }
                    } catch (\Throwable $retErr) {
                        Log::warning('Facebook: returning slip image (no active flow) ล้มเหลว (non-blocking)', [
                            'sender_id' => $senderId,
                            'error' => $retErr->getMessage(),
                        ]);
                    }
                }

                // 💎 (2026-06-07, owner) ไม่มี flag/บิล แต่มีรูป → เก็บไว้เงียบๆ 30 นาที (ไม่รัน AI)
                //   เผื่อลูกค้าพิมพ์ "โอนแล้ว/เช็คสลิป" ทีหลัง → ย้อนเอารูปนี้มาเช็คได้ ไม่ต้องส่งใหม่
                //   เคารพ enable_image_vision=false: แค่ดาวน์โหลดเก็บ ไม่วิเคราะห์จนกว่าจะมีคำว่าโอนแล้ว
                if (! empty($userImageUrl)
                    && ($this->settings->slipok_auto_provision ?? true)
                    && (new \App\Services\Fortune\SlipOkService($this->settings))->isEnabled()) {
                    try {
                        $this->conversationService->capturePendingSlipFromImage('facebook', $senderId, $userImageUrl, null);
                    } catch (\Throwable $capErr) {
                        Log::debug('FB: capturePendingSlip ล้มเหลว (non-blocking)', ['error' => $capErr->getMessage()]);
                    }
                }

                // 🛒 (2026-08-23) รูปในแชทปกติ (ไม่ใช่สลิป ไม่มีดูดวงค้าง) → เสนอของแทนความเงียบ
                //    ⚠️ ต้องอยู่ "หลัง" capturePendingSlipFromImage — รูปสลิปที่ยังจับบิลไม่ได้
                //      ต้องถูกเก็บไว้ก่อนเสมอ คนกำลังจะจ่ายเงิน ไม่ใช่มาช้อป
                $this->offerProductsOnGesture($senderId, 'image');

                Log::debug('FB: silent ignore attachment (no active fortune flow, vision skipped)', [
                    'sender_id' => $senderId,
                    'has_image' => ! empty($userImageUrl),
                    'has_sticker' => $hasSticker,
                    'attachment_types' => array_column($attachments, 'type'),
                ]);

                return;
            }

            // 📸 (2026-05-16) Celtic Pro Session + image → vision AI วิเคราะห์
            //    ลูกค้าจ่าย 99 เปิดไพ่ครบ → ส่งรูปมา → ส่งให้ vision AI แทนที่จะตอบ "สลิป"
            //    🆕 (Phase 3b.5) Skip ถ้า classifier บอก payment_slip — ส่ง slip flow แทน
            if ($userImageUrl && $intent !== ImageIntentClassifier::INTENT_PAYMENT_SLIP) {
                $celticVisionReading = FortuneReading::where('facebook_user_id', $senderId)
                    ->whereIn('conversation_status', [
                        FortuneReading::STATUS_CELTIC_AWAITING_QUESTION,
                        FortuneReading::STATUS_CELTIC_GENERATING,
                        FortuneReading::STATUS_CELTIC_PICKING,
                    ])
                    ->where('reading_type', FortuneReading::READING_TYPE_CELTIC_CROSS)
                    ->latest()
                    ->first();

                if ($celticVisionReading && $celticVisionReading->getCelticPickedCount() >= 10) {
                    $this->handleCelticVisionImage($senderId, $userImageUrl, $messageText, $celticVisionReading);

                    return;
                }

                // 📸 (2026-09-04, owner) จ่ายแล้วแต่ยังเปิดไพ่ไม่ครบ → เก็บรูปไว้ ไม่ปล่อยตกร่อง
                //   ⚠️ ต้องอยู่ *หลัง* classifier — ไม่งั้นสลิปโอนเงินระหว่างเปิดไพ่จะถูกดูดมาเป็น "รูปบริบท"
                //   ⚠️ intent=null (classify พัง/ถูกข้าม) = ไม่รู้ว่าใช่สลิปไหม → ปล่อยไปทาง slip เหมือนเดิม
                if ($intent !== null && $celticVisionReading && $celticVisionReading->is_paid) {
                    $this->handleCelticPendingImage($senderId, $userImageUrl, $messageText, $celticVisionReading);

                    return;
                }
            }

            // 📸 มี active flow + รูป (อาจเป็นสลิป) → handleSlipImageOnly
            //   จะตอบเฉพาะ PENDING_PAYMENT + PAID (พฤติกรรมเดิม)
            if (empty($messageText) && $userImageUrl && $hasActiveFortune) {
                $this->handleSlipImageOnly($senderId, $userImageUrl, $hasSticker);

                return;
            }

            // 🔮 (2026-05-04) Celtic active state — sticker/non-image ต้องไม่ silent
            //    ลูกค้าจ่าย 99฿ แล้วส่ง sticker → ระบบเงียบ → ลูกค้าเข้าใจผิดว่าบอทตาย
            //    ต้องนำกลับไปเปิดไพ่/พิมพ์คำถามต่อ
            if (empty($messageText)) {
                $celticActive = FortuneReading::where('facebook_user_id', $senderId)
                    ->whereIn('conversation_status', FortuneReading::CELTIC_ACTIVE_STATUSES)
                    ->latest()
                    ->first();

                if ($celticActive) {
                    $reason = $hasSticker ? 'sticker' : 'generic';
                    $resume = app(CelticCrossService::class)->buildResumeMessage($celticActive, $reason);
                    $opts = [];
                    if (! empty($resume['quick_replies'])) {
                        $opts['quick_replies'] = $resume['quick_replies'];
                    }

                    $this->facebookService->sendMessage($senderId, $resume['message'], $opts);

                    Log::info('FB: Celtic active + non-image attachment → นำกลับเปิดไพ่/ถาม', [
                        'sender_id' => $senderId,
                        'reading_id' => $celticActive->id,
                        'celtic_status' => $celticActive->conversation_status,
                        'has_sticker' => $hasSticker,
                    ]);

                    return;
                }
            }

            // 🔇 sticker / video / audio / file ระหว่างกลาง active flow แต่ไม่ใช่รูป → silent
            //   (ไม่อยากรบกวนถ้าผู้ใช้กำลังคิดวันเกิด/คำถาม — non-Celtic)
            if (empty($messageText)) {
                Log::debug('FB: silent ignore non-image attachment in active flow', [
                    'sender_id' => $senderId,
                    'has_sticker' => $hasSticker,
                    'attachment_types' => array_column($attachments, 'type'),
                ]);

                return;
            }
        }

        // 🔇 (2026-05-01) ไม่มี active flow + ข้อความเป็นแค่ลิงก์/อีโมจิล้วน → silent
        //   (ป้องกันลูกค้าทดลองส่ง junk ทำให้บอทพยายามตอบไม่ตรงประเด็น)
        if (! empty($messageText) && ! $hasActiveFortune && $this->isNonFortuneNoise($messageText)) {
            // 👋 (2026-07-06) อีโมจิล้วน (ไม่ใช่ลิงก์) จากลูกค้าที่ไม่มีดูดวงค้าง → ทักทายชวนดูดวง
            //   เจ้าของรายงาน: ลูกค้าตอบด้วยอีโมจิ/ไอคอน (💕😍🙏👍) แต่บอทเงียบ = พลาดลูกค้า
            //   ลิงก์/junk ยังเงียบเหมือนเดิม (กัน spam)
            $hasLink = (bool) preg_match('#https?://|www\.|\b\S+\.(com|net|org|co|io|ai|app|in|me|tv)\b#iu', $messageText);
            if (! $hasLink) {
                $this->sendGestureEngagementNudge($senderId, 'emoji');
            }

            // 🛒 (2026-08-23) เสนอของเสริมดวงแทนความเงียบ — ครอบทั้งอีโมจิล้วนและลิงก์ล้วน
            //    ⚠️ คนยิงลิงก์สแปมที่ถูกแบนแล้วจะไม่ได้การ์ด — ด่านแบนอยู่ใน FortuneMuOfferService
            //      (ถ้าจะกันเพิ่ม ให้แก้ที่ service ที่เดียว ห้ามเติมเงื่อนไขซ้ำตรงนี้)
            if ($this->offerProductsOnGesture($senderId, $hasLink ? 'link' : 'emoji')) {
                return;
            }

            Log::debug('FB: silent ignore non-fortune noise (link/emoji-only, no active flow)', [
                'sender_id' => $senderId,
                'has_link' => $hasLink,
                'preview' => mb_substr($messageText, 0, 60),
            ]);

            return;
        }

        // ใช้ Conversational Flow ใหม่
        $this->processConversationalMessage($senderId, $messageText);

        // 🗑️ (2026-09-01) ลบ call follow-page prompt — service method ถูก kill-switch (return false)
        //   ตามกฎห้ามขอ engagement ในคำตอบบอท call เดิมเป็น no-op ที่หลอกคนอ่าน
    }

    /**
     * จัดการเมื่อลูกค้าส่งรูปภาพอย่างเดียว (ไม่มีข้อความ)
     *
     * ปัญหาเดิม: ตอบ generic "พิมพ์ดูดวง" — ลูกค้าที่ส่งสลิปกังวลว่าระบบไม่ได้รับ
     * ใหม่: ตรวจ active reading → ตอบตามบริบท + ปุ่ม "แจ้งชำระเงิน"/"เช็คสถานะ"
     */
    /**
     * 📸 (2026-05-16) Celtic Pro Session vision flow — รับรูป (URL ตรงจาก FB CDN)
     *
     * FB ส่ง public URL มาเลย — ไม่ต้อง download (OpenAI ดึงได้)
     *
     * 🔒 OpenAI only — ถ้าไม่มี sensitive key vision-capable → แจ้งลูกค้าตรงๆ
     */
    /**
     * 📸 (2026-09-04, owner) จ่ายเงินแล้วแต่ยังเปิดไพ่ไม่ครบ 10 ใบ — อ่านรูปเก็บไว้เป็นบริบท
     *
     * คู่แฝดฝั่ง LINE: LineFortuneWebhookController::handleCelticPendingImage()
     *   ([[rule_spam_guard_parity_fb_line]] — แก้ฝั่งเดียว = ระเบิดเวลา)
     *
     * ไม่กินโควต้าคำถาม / ไม่สร้าง record คำถาม — แค่ให้ vision บรรยายว่าเห็นอะไร แล้ว park ไว้
     */
    protected function handleCelticPendingImage(
        string $senderId,
        string $imageUrl,
        string $userText,
        \App\Models\FortuneReading $reading
    ): void {
        $picked = $reading->getCelticPickedCount();
        $remain = max(0, 10 - $picked);

        $summaryLine = '📸 แม่หมอ *เก็บรูปที่คุณส่งมาไว้แล้ว* นะคะ ไม่หายไปไหน';

        try {
            $captured = app(\App\Services\CelticCrossService::class)
                ->captureImageAsContext($reading, $imageUrl, $userText);

            // 🔇 ส่งรูปรัวเกินเพดาน → เงียบ ไม่ตอบซ้ำ (parity กับฝั่ง LINE)
            if (($captured['reason'] ?? null) === 'cap_reached') {
                Log::info('FB: Celtic pending image เกินเพดานเก็บรูป → silent', [
                    'sender_id' => $senderId,
                    'reading_id' => $reading->id,
                ]);

                return;
            }

            if (! $captured['captured']) {
                $summaryLine = '📸 รูปที่คุณส่งมา แม่หมอยังเปิดดูไม่ได้ตอนนี้ค่ะ — เปิดไพ่ครบแล้วส่งมาใหม่อีกทีนะคะ';
            }
        } catch (\Throwable $e) {
            Log::warning('FB: Celtic pending image capture ล้มเหลว (non-blocking)', [
                'sender_id' => $senderId,
                'reading_id' => $reading->id,
                'error' => $e->getMessage(),
            ]);
            $summaryLine = '📸 รูปที่คุณส่งมา แม่หมอยังเปิดดูไม่ได้ตอนนี้ค่ะ — เปิดไพ่ครบแล้วส่งมาใหม่อีกทีนะคะ';
        }

        $this->facebookService->sendMessage(
            $senderId,
            $summaryLine."\n\n"
                ."🃏 ตอนนี้เปิดไพ่ได้ *{$picked}/10 ใบ* (เหลืออีก {$remain} ใบ)\n"
                ."ไพ่ครบเมื่อไหร่ แม่หมอจะอ่านรูปนี้ผูกกับไพ่ให้เต็ม ๆ ค่ะ\n\n"
                .'👉 พิมพ์ *"พร้อม"* เพื่อเปิดไพ่ใบถัดไปได้เลยค่ะ ✨'
        );
    }

    protected function handleCelticVisionImage(
        string $senderId,
        string $imageUrl,
        string $userText,
        \App\Models\FortuneReading $reading
    ): void {
        try {
            // 1. ส่ง pre-reply "กำลังพิมพ์" ทันที
            $this->facebookService->sendMessage(
                $senderId,
                '🌙 แม่หมอจันทรากำลังดูภาพของเจ้าชะตา... ✨'
            );

            // 2. ตั้ง state = GENERATING (กัน spam)
            $reading->update(['conversation_status' => \App\Models\FortuneReading::STATUS_CELTIC_GENERATING]);

            // 3. Call vision AI (FB URL ส่งให้ OpenAI ตรงๆ ได้)
            $service = app(\App\Services\CelticCrossService::class);
            $result = $service->askQuestionWithImage($reading, $imageUrl, $userText);

            // 4. กลับ AWAITING
            $reading->update(['conversation_status' => \App\Models\FortuneReading::STATUS_CELTIC_AWAITING_QUESTION]);

            if (! $result['success']) {
                $this->facebookService->sendMessage(
                    $senderId,
                    $result['message'] ?? "🌙 ขออภัยค่ะ — แม่หมอไม่สามารถดูรูปได้ในขณะนี้\nเจ้าชะตาช่วยพิมพ์เล่าให้แม่หมอฟังแทนได้ไหมคะ? 🙏"
                );

                return;
            }

            // 5. ส่งคำตอบ + footer
            $reading->refresh();
            $remainingMin = $reading->getCelticQaRemainingMinutes();
            $settingsObj = \App\Models\FortuneTellingSetting::getSettings();
            $qaWindow = (int) ($settingsObj->celtic_cross_qa_window_minutes ?? 15);
            $maxQ = (int) ($settingsObj->celtic_cross_max_questions ?? 5);
            $usedQ = (int) ($reading->celtic_questions_used ?? 0);
            $remainingQ = $maxQ > 0 ? max(0, $maxQ - $usedQ) : null;

            $timeHint = $remainingMin !== null
                ? "⏳ เหลือเวลา *{$remainingMin} นาที* (จาก {$qaWindow})"
                : "⏳ คุยได้ภายใน *{$qaWindow} นาที* นับจากคำทำนายแรก";
            if ($remainingQ !== null) {
                $timeHint .= "\n❓ เหลือถามได้อีก *{$remainingQ} คำถาม* (จาก {$maxQ})";
            }

            $message = $result['response']
                ."\n\n──────────────────────\n"
                .$timeHint."\n"
                .'💬 พิมพ์ต่อได้เลย — หรือกด *"📜 เลิกทำนายและสรุปผล"* เมื่อพร้อม ✨';

            $sent = $this->facebookService->sendQuickReplies($senderId, $message, [
                ['content_type' => 'text', 'title' => '📜 เลิกทำนายและสรุปผล', 'payload' => 'CELTIC_END_ASK'],
            ], ['from_admin' => true, 'message_tag' => 'POST_PURCHASE_UPDATE']);

            // 📬 (2026-09-12 FTU-260912-J8005) เส้นนี้ส่งเอง ไม่ผ่าน ChannelManager → ต้อง mark เอง
            //   เดิมไม่เคย mark ⇒ fortune:celtic-redeliver เห็น delivered_at ว่าง แล้วส่งคำตอบรูป **ซ้ำ**
            //   ~90 วิถัดมา พร้อมป้าย «[IMAGE_ATTACHED]» — FB ตั้งแต่ 1 ส.ค. โดนซ้ำ 13 จาก 14 รูป
            //   (ตระกูลเดียวกับพื้นดวง Q1 ส่งซ้ำ FTU-260621-E2159 ที่แก้ไปแล้ว แต่เส้นรูปตกหล่น)
            //   mark จากผลส่งจริงเท่านั้น — ส่งไม่ออกให้ว่างไว้ ตัว redeliver จะตามส่งให้เอง
            //   try แยก — mark พลาด = แย่สุดแค่โดนส่งซ้ำ ห้ามไหลลง catch ล่างที่ขอโทษว่า "ดูรูปไม่ได้"
            if ($sent && ($result['question_record'] ?? null) instanceof \App\Models\FortuneCelticQuestion) {
                try {
                    $result['question_record']->markDelivered();
                } catch (\Throwable $markErr) {
                    \Log::warning('FB Celtic vision: mark delivered ไม่สำเร็จ (non-blocking)', [
                        'reading_id' => $reading->id,
                        'error' => $markErr->getMessage(),
                    ]);
                }
            }

            \Log::info('FB Celtic vision สำเร็จ', [
                'sender_id' => $senderId,
                'reading_id' => $reading->id,
                'image_url' => $imageUrl,
                'delivered' => $sent,
            ]);
        } catch (\Throwable $e) {
            // Reset state
            try {
                $reading->update(['conversation_status' => \App\Models\FortuneReading::STATUS_CELTIC_AWAITING_QUESTION]);
            } catch (\Throwable $stateErr) {
                // ignore
            }

            \Log::error('FB Celtic vision exception', [
                'sender_id' => $senderId,
                'reading_id' => $reading->id ?? null,
                'error' => $e->getMessage(),
            ]);

            $this->facebookService->sendMessage(
                $senderId,
                "🌙 ขออภัยค่ะ — แม่หมอไม่สามารถดูรูปได้ในขณะนี้\nเจ้าชะตาช่วยพิมพ์เล่าให้แม่หมอฟังแทนได้ไหมคะ? 🙏"
            );
        }
    }

    protected function handleSlipImageOnly(string $senderId, ?string $imageUrl = null, bool $hasSticker = false): void
    {
        try {
            // 🌐 (2026-11-03) FB web-only — แยกระดับก่อนทุกอย่าง (design 1.4)
            //    A = ของจ่ายแล้วกำลังส่ง → เดินเส้นเดิมทั้งหมดด้านล่าง
            //    B = บิลค้างจ่ายก่อนสลับธง → ตรวจสลิปของบิลเดิม (ห้ามออก QR/บิลใหม่/revive)
            //    C = อื่น ๆ → ห้ามเรียก SlipOK / returning-slip (ทางนั้นกู้บิลเก่า = ออกบิลบน FB)
            $webOnlyTier = $this->fbWebOnlyTier($senderId);
            if ($webOnlyTier !== null && $webOnlyTier !== self::FB_WEB_ONLY_TIER_PAID) {
                if (empty($imageUrl) || $hasSticker) {
                    $this->sendFbWebOnlyImageBox($senderId, 'sticker_web_only');
                } elseif ($webOnlyTier === self::FB_WEB_ONLY_TIER_PENDING) {
                    $this->handleFbWebOnlySlipTierB($senderId, $imageUrl);
                } else {
                    $this->handleFbWebOnlyImageTierC($senderId, $imageUrl);
                }

                return;
            }

            // หา reading ที่ user กำลังใช้งานอยู่
            //   🔮 (2026-05-04) ครอบคลุม Celtic active states ด้วย — กันลูกค้าส่งสลิประหว่างเปิดไพ่
            //   แล้วโดนข้อความ "แม่หมอกำลังคำนวณ" ที่ผิดความจริง (ที่จริงต้องเปิดไพ่ต่อ)
            $activeReading = FortuneReading::where('facebook_user_id', $senderId)
                ->whereIn('conversation_status', array_merge(
                    // 🐛 (2026-05-31) ใช้ PENDING_PAYMENT_STATUSES — เดิมมีแค่ STATUS_PENDING_PAYMENT
                    //   ทำให้ Celtic 99 (celtic_pending_payment) ที่ส่งสลิป ไม่ถูกจับ → silent
                    FortuneReading::PENDING_PAYMENT_STATUSES,
                    [FortuneReading::STATUS_PAID],
                    FortuneReading::CELTIC_ACTIVE_STATUSES,
                    // 🌙 (2026-07-02 FTU-260702-F3343) รวม DEEP_ACTIVE_STATUSES — เดิมตกหล่น
                    //   collecting_birthdate → ลูกค้าจ่ายแล้วส่ง "รูปวันเกิด" (ไม่ใช่ตัวเลข) โดน fallback
                    //   latest('updated_at') บังด้วยบิลเก่า → "no active reading → silent" ทิ้งรูปเงียบ
                    //   ตอนนี้เจอ 8448 ตรงๆ → เข้า PAID branch ตอบ "รอวันเกิด พิมพ์ 15/3/2538" (มีอยู่แล้ว)
                    FortuneReading::DEEP_ACTIVE_STATUSES
                ))
                ->latest()
                ->first();

            // ⏰ ถ้าไม่พบ active → ตรวจบิลที่เพิ่งจ่าย/cancel ใน 30 นาที (อาจเป็นเคสลูกค้าจ่ายแล้ว conversation ปิดไปแล้ว)
            if (! $activeReading) {
                $recentReading = FortuneReading::where('facebook_user_id', $senderId)
                    ->where(function ($q) {
                        $q->where('paid_at', '>=', now()->subMinutes(30))
                            ->orWhere('updated_at', '>=', now()->subMinutes(30));
                    })
                    ->whereNotNull('bill_reference')
                    ->latest('updated_at')
                    ->first();

                if ($recentReading && $recentReading->is_paid) {
                    $activeReading = $recentReading;
                }
            }

            // 🔮 (2026-05-04) Celtic active state — ลูกค้าส่งรูประหว่างเปิดไพ่/ถามคำถาม
            //    → ห้ามตอบ "แม่หมอกำลังคำนวณ" — ต้องนำกลับไปเปิดไพ่ต่อ/พิมพ์คำถาม
            //    เคสลูกค้าจ่าย Celtic 99฿ แล้วส่งสลิปอีก หรือส่งรูปสุ่ม → จะเข้า branch นี้
            if ($activeReading && in_array($activeReading->conversation_status, FortuneReading::CELTIC_ACTIVE_STATUSES, true)) {
                $resume = app(CelticCrossService::class)->buildResumeMessage($activeReading, 'image');
                $opts = [];
                if (! empty($resume['quick_replies'])) {
                    $opts['quick_replies'] = $resume['quick_replies'];
                }

                $this->facebookService->sendMessage($senderId, $resume['message'], $opts);

                Log::info('Facebook: รับรูประหว่าง Celtic active → นำกลับเปิดไพ่/ถาม', [
                    'sender_id' => $senderId,
                    'reading_id' => $activeReading->id,
                    'celtic_status' => $activeReading->conversation_status,
                    'picked_count' => $activeReading->getCelticPickedCount(),
                ]);

                return;
            }

            // 🟢 PENDING_PAYMENT — ลูกค้าส่งสลิป → ปลอบ + บังคับให้กด "แจ้งชำระเงิน"
            // (ครอบคลุม Celtic Cross 99฿ ด้วย — ทั้ง deep และ celtic ใช้ flow ตอบเดียวกันตรงนี้)
            if ($activeReading && in_array($activeReading->conversation_status, FortuneReading::PENDING_PAYMENT_STATUSES, true)) {
                // 🔍 (2026-05-31) ลูกค้าส่งสลิป = เคลมว่าจ่ายแล้ว → ลองตัดบิลด้วย fuzzy ก่อน
                //   user spec: "ลูกค้าส่งบิลมา แต่บิลไม่ตัด" → ต้องพยายามตัดให้จริง ไม่ใช่แค่ขอให้กดปุ่ม
                //   (รองรับโอนยอดไม่ตรง/เศษ; ถ้าเจอ SMS ใกล้เคียง → ตัด/ถามยืนยัน/แจ้งแอดมิน)
                try {
                    $fuzzySlip = $this->conversationService->tryFuzzyMatchForSlip($activeReading);
                    if ($fuzzySlip !== null) {
                        $this->channelManager->sendResponse('facebook', $senderId, $fuzzySlip, [
                            'from_admin' => true,
                            'message_tag' => 'POST_PURCHASE_UPDATE',
                        ]);

                        Log::info('Facebook: รับสลิป → fuzzy match', [
                            'sender_id' => $senderId,
                            'reading_id' => $activeReading->id,
                            'fuzzy_action' => $fuzzySlip['action'] ?? null,
                        ]);

                        return;
                    }
                } catch (\Throwable $fuzzyErr) {
                    Log::warning('Facebook: slip fuzzy attempt ล้มเหลว (non-blocking)', [
                        'sender_id' => $senderId,
                        'reading_id' => $activeReading->id,
                        'error' => $fuzzyErr->getMessage(),
                    ]);
                }

                // 🛡️ (2026-06-04) Flood guard — คนส่งสลิป/บิลปลอมรัวๆ เกินเพดาน → หยุดยิง SlipOK ให้แอดมินตรวจ/แบน
                //   วางก่อนเก็บ/ตรวจ — กันเปลืองทั้ง Gemini classify + SlipOK quota + job storm
                if (! empty($imageUrl) && ! $hasSticker) {
                    $floodGate = $this->conversationService->slipFloodGate('facebook', $senderId, $activeReading, 'active_bill');
                    if ($floodGate !== null) {
                        if (! empty($floodGate['message'])) {
                            $this->facebookService->sendMessage($senderId, $floodGate['message']);
                        }
                        Log::info('Facebook: slip flood guard ทำงาน → หยุดเก็บ/ตรวจสลิป', [
                            'sender_id' => $senderId,
                            'reading_id' => $activeReading->id,
                            'action' => $floodGate['action'] ?? null,
                        ]);

                        return;
                    }
                }

                // 🧾 (2026-05-31) SlipOK fallback — SMS ยังไม่ตัด → เก็บสลิปไว้ตรวจใน 1 นาที (หรือ on-ping)
                //   ประหยัดโควตา: ไม่ยิง SlipOK ทันที รอ SMS ตัดก่อน (job หน่วงเวลา + ลูกค้า ping จะ trigger)
                try {
                    $slipSvc = new \App\Services\Fortune\SlipOkService($this->settings);
                    // ⚠️ (2026-06-01, user) ข้าม sticker (👍 ฯลฯ) — ไม่ใช่สลิปแน่นอน
                    //   กันตอบ "ได้รับสลิป" ผิด + เปลือง SlipOK quota (เคสจริง: ลูกค้ายกนิ้ว → บอทบอกได้รับสลิป)
                    //   ข้อความเปลี่ยนเป็น "ได้รับรูป — ถ้าเป็นสลิปกำลังตรวจ" (ถูกต้องทั้งสลิป+ไม่ใช่สลิป — เผื่อ classifier ล่ม)
                    // 💰 (2026-06-02, user) SMS ตัดบิลไปแล้ว → ข้ามเก็บ+ตรวจสลิป (กันเปลือง SlipOK quota ฟรี)
                    //   guard ชั้นนี้เสริมจาก is_paid guard ใน VerifySlipFallbackJob + trySlipOkVerifyForReading
                    if ($slipSvc->isEnabled() && ! empty($imageUrl) && ! $hasSticker
                        && ! $activeReading->is_paid && empty($activeReading->slipok_verified_at)) {
                        $stored = $this->conversationService->storeIncomingSlipFromUrl($activeReading, $imageUrl);
                        if ($stored === \App\Services\FortuneConversationService::SLIP_STORE_OK) {
                            $this->facebookService->sendMessage(
                                $senderId,
                                "🌙 ได้รับรูปแล้วค่ะ ขอบคุณนะคะ\n\n"
                                ."⏳ ถ้าเป็น*สลิปการโอน* ระบบกำลังตรวจสอบให้ — ถ้าโอนเข้าจริง จะตัดบิลและเริ่มดูดวงให้ภายใน 1 นาที ✨\n\n"
                                .'💡 อยากให้เช็คทันที พิมพ์ "เช็คสถานะ" ได้เลยค่ะ'
                            );

                            Log::info('Facebook: เก็บสลิป → รอ SlipOK fallback', [
                                'sender_id' => $senderId,
                                'reading_id' => $activeReading->id,
                            ]);

                            return;
                        }

                        // 🚫 (2026-06-05, user) รูปไม่ใช่สลิป (ยกนิ้ว/เซลฟี่) → บอกชัดให้ส่งสลิปจริง
                        //   กันเงียบ + กันระบบตีว่าก่อกวน + ให้ลูกค้ารู้ว่าระบบตรวจสลิปได้จริง (ไม่กล้าส่งมั่ว)
                        if ($stored === \App\Services\FortuneConversationService::SLIP_STORE_NOT_SLIP) {
                            $nudge = $this->conversationService->notSlipNudgeMessage('facebook', $senderId);
                            if ($nudge !== null) {
                                $this->facebookService->sendMessage($senderId, $nudge);
                            }

                            Log::info('Facebook: รูปไม่ใช่สลิป → บอกให้ส่งสลิปจริง (ไม่เงียบ)', [
                                'sender_id' => $senderId,
                                'reading_id' => $activeReading->id,
                                'nudged' => $nudge !== null,
                            ]);

                            return;
                        }

                        // 💰 (2026-06-05) reading พัก HOLD (โอนขาด 3 รอบ) → ตอบ "รอแม่หมอตรวจ" (เงินไม่หาย)
                        if ($stored === \App\Services\FortuneConversationService::SLIP_STORE_HOLD) {
                            $holdResp = $this->conversationService->partialHoldResponse($senderId);
                            if ($holdResp !== null && ! empty($holdResp['message'])) {
                                $this->facebookService->sendMessage($senderId, $holdResp['message']);
                            }

                            return;
                        }
                        // SLIP_STORE_FAILED → ปล่อย fall through ไปข้อความ generic ด้านล่าง
                    }
                } catch (\Throwable $slipErr) {
                    Log::warning('Facebook: SlipOK store ล้มเหลว (non-blocking)', [
                        'sender_id' => $senderId,
                        'error' => $slipErr->getMessage(),
                    ]);
                }

                // 🌙 (2026-09-27) ถึงตรงนี้ = ตรวจรูปไม่ได้ (SlipOK ปิด/โหลดรูปพัง) → ไม่รู้ว่าสลิปหรือรูปอื่น
                //   ห้ามขึ้นต้นว่า "ขอบคุณที่ส่งสลิป" — เคยตอบแบบนั้นใส่ลูกค้าที่กด 👍 (FTU-260927-T0255)
                $billRef = $activeReading->bill_reference ?? '-';
                $message = "🌙 ได้รับรูปแล้วค่ะ ขอบคุณนะคะ\n\n"
                    ."📋 บิลของเจ้าชะตา: {$billRef}\n\n"
                    ."💡 ระบบใช้ SMS Banking ตรวจสอบอัตโนมัติ — ไม่ต้องส่งสลิปให้แอดมินดูค่ะ\n\n"
                    ."🔔 *กรุณากดปุ่ม \"แจ้งชำระเงิน\" หรือพิมพ์ \"โอนแล้ว\"* เพื่อให้ระบบเช็คเร็วขึ้น\n"
                    ."ระบบจะตรวจสอบและตัดบิลภายใน 1-3 นาทีค่ะ ✨\n\n"
                    .'🪐 ระหว่างรอ ใจเย็นๆ นะคะ — ดาวเจ้าชนะของเจ้าชะตากำลังเรียงตัว';

                $this->facebookService->sendMessage($senderId, $message, [
                    'quick_replies' => [
                        ['title' => '✅ แจ้งชำระเงิน', 'payload' => 'REPORT_PAYMENT'],
                        ['title' => '📋 เช็คสถานะ', 'payload' => 'check_payment'],
                    ],
                ]);

                Log::info('Facebook: รับสลิประหว่าง PENDING_PAYMENT → ปลอบ + ขอกด แจ้งชำระเงิน', [
                    'sender_id' => $senderId,
                    'reading_id' => $activeReading->id,
                    'bill_reference' => $billRef,
                ]);

                return;
            }

            // 🟢 PAID — ลูกค้าจ่ายแล้ว ระหว่าง AI ประมวลผล → ปลอบ "แม่หมอกำลังคำนวณ"
            //   🔮 (2026-05-04) ยกเว้น Celtic — เพราะ Celtic จบแล้วก็ is_paid=true + empty(deep_response)
            //      ถ้าไม่ filter จะส่ง "AI กำลังคำนวณ" ทั้งที่จริงๆ Celtic เสร็จแล้ว
            //      Celtic ACTIVE state ถูก catch ใน Celtic branch ก่อนหน้านี้ (line ~1356) แล้ว
            //      Celtic COMPLETED → ตอบเป็นการขอดูคำทำนายล่าสุดแทน
            if ($activeReading && $activeReading->reading_type !== FortuneReading::READING_TYPE_CELTIC_CROSS
                && ($activeReading->conversation_status === FortuneReading::STATUS_PAID
                    || ($activeReading->is_paid && empty($activeReading->deep_response)))) {
                $billRef = $activeReading->bill_reference ?? '-';

                // 🪄 (2026-06-11) State-aware — ลูกค้าส่งสลิปซ้ำ/รูประหว่างรอ "วันเกิด" หรือ "เปิดไพ่"
                //   เคสจริง (FTU-260611-Z9851): รอวันเกิดอยู่ แต่บอทตอบ "กำลังคำนวณ" → ลูกค้า
                //   ไม่รู้ว่าต้องส่งวันเกิด (prompt เดิมเลื่อนหายในแชท) → ค้างจนแอดมินต้องช่วย
                if ($activeReading->conversation_status === FortuneReading::STATUS_COLLECTING_BIRTHDATE
                    || empty($activeReading->birth_date)) {
                    $message = "✅ ระบบตัดบิลเรียบร้อยแล้วค่ะ (ไม่ต้องส่งสลิปซ้ำนะคะ)\n\n"
                        ."📋 บิลของเจ้าชะตา: {$billRef}\n\n"
                        ."🪄 *ตอนนี้แม่หมอรอ วันเดือนปีเกิด ของเจ้าชะตาอยู่ค่ะ*\n"
                        ."พิมพ์บอกได้เลย เช่น:\n"
                        ."  • 15 มีนาคม 2538\n"
                        .'  • 15/3/2538';
                } elseif ($activeReading->conversation_status === FortuneReading::STATUS_COLLECTING_TAROT) {
                    $message = "✅ ระบบตัดบิลเรียบร้อยแล้วค่ะ (ไม่ต้องส่งสลิปซ้ำนะคะ)\n\n"
                        ."📋 บิลของเจ้าชะตา: {$billRef}\n\n"
                        ."🧘 *ตั้งจิตนึกถึงเรื่องที่อยากรู้ แล้วพิมพ์ \"พร้อม\"*\n"
                        .'🃏 แม่หมอจะเปิดไพ่อ่านพื้นดวงให้ทันทีค่ะ';
                } else {
                    $message = "✅ ระบบรับเงินไปเรียบร้อยแล้วค่ะ\n\n"
                        ."📋 บิลของเจ้าชะตา: {$billRef}\n\n"
                        ."🌙 *แม่หมอกำลังคำนวณดวงดาวให้เจ้าชะตาอยู่*\n"
                        ."ใช้เวลาประมาณ 1-3 นาที — รอสักครู่ คำทำนายจะส่งไปให้ทันทีเมื่อเสร็จ ✨\n\n"
                        .'💡 ห้ามสร้างบิลใหม่นะคะ (ป้องกันจ่ายซ้ำ)';
                }

                $this->facebookService->sendMessage($senderId, $message);

                Log::info('Facebook: รับสลิประหว่าง PAID → ตอบตามขั้นตอนจริง', [
                    'sender_id' => $senderId,
                    'reading_id' => $activeReading->id,
                    'status' => $activeReading->conversation_status,
                    'has_birthdate' => ! empty($activeReading->birth_date),
                ]);

                return;
            }

            // 🔮 (2026-05-04) Celtic COMPLETED — ลูกค้าส่งรูปหลัง Celtic จบ
            //   เคยเป็น bug: ตกเข้า PAID branch (เพราะ is_paid+empty deep_response)
            //   → "AI กำลังคำนวณ" ผิด — Celtic จบไปแล้ว ไม่ใช่กำลังคำนวณ
            //   ตอนนี้: ตอบขอบคุณ + แนะนำให้พิมพ์ "ดูคำทำนายล่าสุด" เพื่อดู Q&A list
            if ($activeReading
                && $activeReading->reading_type === FortuneReading::READING_TYPE_CELTIC_CROSS
                && $activeReading->is_paid) {
                $billRef = $activeReading->bill_reference ?? '-';
                $message = "💖 ขอบคุณค่ะ — ได้รับรูปแล้ว\n\n"
                    ."📋 บิลของเจ้าชะตา: {$billRef}\n\n"
                    ."🌟 *การดูดวง Celtic Cross ของเจ้าชะตาเสร็จไปแล้ว*\n\n"
                    ."💡 หากต้องการอ่านคำทำนาย/คำถามที่ถามไปอีกครั้ง:\n"
                    ."    → พิมพ์ *\"ดูคำทำนายล่าสุด\"*\n\n"
                    .'💜 หากต้องการดูใหม่ พิมพ์ *"ดูดวง"* ได้ตลอดเลยค่ะ ✨';

                $this->facebookService->sendMessage($senderId, $message);

                Log::info('Facebook: รับรูปหลัง Celtic จบ → แนะให้พิมพ์ดูคำทำนายล่าสุด', [
                    'sender_id' => $senderId,
                    'reading_id' => $activeReading->id,
                ]);

                return;
            }

            // 🧾 (2026-05-31) ไม่มีบิล active แต่ลูกค้าเคยพยายามดู Celtic + ส่งสลิป → ตรวจ+กู้ (returning)
            try {
                if (! empty($imageUrl) && (new \App\Services\Fortune\SlipOkService($this->settings))->isEnabled()) {
                    $ret = $this->conversationService->handleReturningSlipImage('facebook', $senderId, $imageUrl, null);
                    if ($ret !== null) {
                        $this->channelManager->sendResponse('facebook', $senderId, $ret, [
                            'from_admin' => true,
                            'message_tag' => 'POST_PURCHASE_UPDATE',
                        ]);

                        Log::info('Facebook: returning slip image → ตรวจ+ตอบ', [
                            'sender_id' => $senderId,
                            'action' => $ret['action'] ?? null,
                        ]);

                        return;
                    }
                }
            } catch (\Throwable $retErr) {
                Log::warning('Facebook: returning slip image ล้มเหลว (non-blocking)', [
                    'sender_id' => $senderId,
                    'error' => $retErr->getMessage(),
                ]);
            }

            // ⚪ (2026-05-01) ไม่มี active reading → silent (ผู้ใช้สั่ง: ห้ามตอบรูปนอกโฟล)
            //    เคสนี้เกิดเมื่อ user ส่งรูปขณะที่กำลังจะหมดอายุ paid window (>30 นาที)
            //    หรือ status เปลี่ยนเป็น COMPLETED ระหว่างที่ส่ง — ไม่อยากรบกวน
            Log::debug('Facebook: handleSlipImageOnly — no active reading → silent', [
                'sender_id' => $senderId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Facebook: handleSlipImageOnly ล้มเหลว — silent', [
                'sender_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
            // silent — กันสแปม
        }
    }

    /**
     * 🔇 (2026-05-01) ตรวจว่าข้อความเป็น "noise" ที่ไม่เกี่ยวกับการดูดวง
     *
     * คืน true เมื่อข้อความเป็น:
     *   - ลิงก์/URL ล้วน (http/https/www/.com)
     *   - อีโมจิล้วน (ไม่มีอักษรไทย/อังกฤษ/ตัวเลข)
     *
     * ใช้กรองข้อความตอน*ไม่มี active fortune flow* — ไม่ตอบ ไม่เปลือง AI
     *
     * @param  string  $text  ข้อความที่ลูกค้าส่งมา
     */
    protected function isNonFortuneNoise(string $text): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return false;
        }

        // ลิงก์ล้วน — ตัด URL ออกแล้วเหลือ text < 5 chars
        $withoutUrls = preg_replace('#https?://\S+|www\.\S+|\b\S+\.(com|net|org|co|io|ai|app|in|me|tv)\b#iu', '', $trimmed) ?? $trimmed;
        if (mb_strlen(trim($withoutUrls)) < 5 && $withoutUrls !== $trimmed) {
            return true; // ลิงก์ล้วน
        }

        // อีโมจิล้วน — ลบ emoji + space แล้วเหลือว่าง
        // ครอบคลุม emoji unicode ranges + symbols
        $withoutEmoji = preg_replace(
            '#[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\x{1F000}-\x{1F02F}\x{1F0A0}-\x{1F0FF}\x{200D}\x{FE0F}\s]+#u',
            '',
            $trimmed
        ) ?? $trimmed;
        if (trim((string) $withoutEmoji) === '') {
            return true; // อีโมจิ/space ล้วน
        }

        return false;
    }

    /**
     * 👋 (2026-07-06) ลูกค้าส่งสติกเกอร์/อีโมจิล้วน (ไม่มีดูดวงค้าง) → ทักทายชวนดูดวง แทนที่จะเงียบ
     *
     * เจ้าของรายงาน: ลูกค้าอยากดูดวง กดส่งไอคอน/สติกเกอร์มา (บ่อยครั้งเป็น warm lead ที่บอท
     * เพิ่งทักชวน แล้วตอบรับด้วยอีโมจิ/สติกเกอร์) แต่บอทมองเป็น junk แล้วเงียบ = พลาดลูกค้าไปเลย
     *
     * throttle 1 ครั้ง/6 ชม. ต่อคน — กันสแปม (ลูกค้าส่งอีโมจิรัว ๆ 😍🙏👌 จะได้ทักครั้งเดียว)
     *
     * @param  string  $gestureType  'sticker' | 'emoji' (ไว้ log)
     * @return bool true ถ้าส่งทักทาย, false ถ้าโดน throttle (ให้ caller เงียบตามเดิม)
     */
    /**
     * 🛒 (2026-08-23) ลูกค้าส่งสติกเกอร์/ยกนิ้ว/รูป/ลิงก์ มาในแชทปกติ → เสนอของเสริมดวงแทนความเงียบ
     *
     * เจตนา (owner): "ใครส่งยกนิ้ว หรือรูป ให้บอทส่งของไปขายเลย — สำหรับแชทปกติ"
     *
     * ทำไมจุดนี้เหมาะ: ทั้ง 3 เส้น (สติกเกอร์ / รูปที่ไม่ใช่สลิป / ข้อความที่เป็นลิงก์-อีโมจิล้วน)
     * ตอนนี้จบด้วย `return` เงียบๆ ตามกฎ silent rule 2026-05-01 = ทางตันที่ลูกค้าไม่ได้อะไรเลย
     * เอาการ์ดไปแทนความเงียบจึงไม่ได้แย่งพื้นที่ของอะไรเดิม
     *
     * ด่านทั้งหมด (เพดานวันละครั้ง · คนสั่งเงียบ · **คนถูกแบน**) อยู่ใน FortuneMuOfferService
     * ⇒ คนยิงลิงก์สแปมที่โดนแบนแล้วจะไม่ได้การ์ด (ด่านแบนสำคัญมากกับเส้นนี้)
     *
     * 🎚️ (2026-08-27) แต่ละท่าเป็นคนละจุดยิงแล้ว — แอดมินเปิด/ปิดแยกได้
     *    (owner สั่ง: เสนอของเฉพาะคนส่งรูปกับส่งลิงก์) และหน่วงเวลาได้รายจุด
     *    ⇒ ต้องเรียก `send()` ไม่ใช่ `offer()` ไม่งั้นค่าหน่วงเวลาที่ตั้งไว้จะไม่มีผล
     *
     * @param  string  $gestureType  sticker | emoji | image | link — ไว้ดูสถิติว่าเส้นไหนได้ผล
     * @return bool true = ส่งการ์ดถึงลูกค้าแล้ว (เข้าคิวหน่วงเวลา = false)
     */
    /**
     * 💬 (2026-08-27) เพจที่กำลังทำงานอยู่ ตอบคอมเมนต์สาธารณะได้ไหม
     *
     * ค่ากลาง (`enable_public_comment_reply`) = สวิตช์ครอบ — ปิดที่นี่ = ปิดทุกเพจ
     * สวิตช์รายเพจ (`fortune_pages.comment_reply_enabled`) เลือกได้แค่ "ตามค่ากลาง" หรือ "ปิด"
     * ⇒ ตอนฉุกเฉินปิดที่เดียวจบ ไม่ต้องไล่ปิด 21 เพจ
     *
     * ไม่รู้ว่าอยู่เพจไหน (context ว่าง) → ใช้ค่ากลางอย่างเดียว ไม่ปิดเงียบ
     */
    protected function commentReplyAllowedForCurrentPage(): bool
    {
        $globalEnabled = $this->settings->isPublicCommentReplyEnabled();

        try {
            $page = \App\Services\Fortune\FortunePageContext::current();

            return $page ? $page->allowsCommentReply($globalEnabled) : $globalEnabled;
        } catch (\Throwable $e) {
            Log::debug('FB: อ่านสวิตช์ตอบคอมเมนต์รายเพจไม่ได้ — ใช้ค่ากลาง', ['error' => $e->getMessage()]);

            return $globalEnabled;
        }
    }

    protected function offerProductsOnGesture(string $senderId, string $gestureType): bool
    {
        // 🌐 (2026-11-03) FB web-only — การ์ดสินค้ามีราคา/ปุ่มซื้อ = ขายในแชท FB → ไม่ยื่น
        if ($this->isFbWebOnlyCustomer($senderId)) {
            return false;
        }

        try {
            return app(\App\Services\Fortune\FortuneMuOfferService::class)->send(
                'facebook',
                $senderId,
                \App\Models\FortuneProductOffer::triggerForGesture($gestureType),
                null,
                ['gestureType' => $gestureType]
            );
        } catch (\Throwable $e) {
            Log::warning('FB: เสนอสินค้าจาก gesture ล้มเหลว (non-blocking)', [
                'sender_id' => $senderId,
                'gesture_type' => $gestureType,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 🛒 ยื่นการ์ดสินค้าให้ข้อความที่ด่านสแปมเพิ่งปิดปากไป — เฉพาะที่มีลิงก์หรือรูป
     *
     * (2026-09-02, เจ้าของสั่ง) "ส่งสินค้าเสมอ ไม่เกี่ยวกับแชทปกติ เมื่อมีการส่งลิงก์ หรือภาพ"
     *
     * ทำไมต้องมีจุดนี้: ด่านสแปม `isUserSpamming()` เจอลิงก์ภายนอกแล้ว return ทันที
     * การ์ดของที่รออยู่ปลายทาง (เส้น "ลิงก์/อีโมจิล้วน") จึงไม่มีวันได้ทำงาน
     * — ยืนยันจาก prod: `gesture_image` 150 ใบ/7 วัน แต่ `gesture_link` = 0 ทั้งเดือน
     *
     * ⚠️ ไม่ต้องเติมด่านอะไรตรงนี้ — เพดานวันละใบ / คนสั่งเงียบ / คนถูกแบน
     *    อยู่ใน FortuneMuOfferService::canOffer() ที่เดียว (คนถูกแบนแล้วจะไม่ได้การ์ดเอง)
     *
     * @param  array<int,mixed>  $attachments
     */
    protected function offerProductsOnSilencedMessage(string $senderId, string $text, array $attachments): void
    {
        try {
            $gestureType = $this->classifySilencedGesture($text, $attachments);

            // ไม่มีทั้งลิงก์และรูป (เช่นโดนปิดปากเพราะพิมพ์ข้อความเดิมซ้ำ) → ไม่ต้องยื่นการ์ด
            if ($gestureType === null) {
                return;
            }

            $this->offerProductsOnGesture($senderId, $gestureType);
        } catch (\Throwable $e) {
            // ⛔ ขายของพังห้ามทำให้ทางเดินหลักพัง
            Log::warning('FB: เสนอสินค้าตอนโดนปิดปากล้มเหลว (non-blocking)', [
                'sender_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ข้อความที่โดนปิดปากนี้ นับเป็น "ลิงก์" หรือ "ภาพ" — หรือไม่ใช่ทั้งคู่
     *
     * แยกออกมาเป็นเมธอดล้วนๆ (ไม่แตะ DB/เครือข่าย) เพื่อให้เขียนเทสต์ครอบเคสคนจริงได้
     *
     * @param  array<int,mixed>  $attachments
     * @return string|null 'link' | 'image' | null (ไม่ใช่ทั้งสองอย่าง)
     */
    protected function classifySilencedGesture(string $text, array $attachments): ?string
    {
        // ลิงก์ในตัวข้อความ (ไม่นับ domain ของเรา) — regex เดียวกับ isUserSpamming Rule 3
        $hasLink = $text !== '' && (bool) preg_match(
            '#https?://(?!(www\.)?(main\.)?thaiprompt\.online)|t\.me/|bit\.ly/|tinyurl\.com#i',
            $text
        );
        $hasMedia = false;

        foreach ($attachments as $att) {
            if (! is_array($att)) {
                continue;
            }

            $type = $att['type'] ?? '';

            // ลิงก์แชร์จากปุ่ม "แชร์ไป Messenger" มาเป็น type=fallback (ตัวข้อความว่าง)
            if ($type === 'fallback') {
                $hasLink = true;

                continue;
            }

            // sticker มาเป็น type=image + payload.sticker_id → ไม่ใช่ "ภาพ" ที่เจ้าของหมายถึง
            if ($type === 'image' && ! empty($att['payload']['sticker_id'])) {
                continue;
            }

            // 🎙️ ไม่นับ 'audio' — ข้อความเสียงคือลูกค้าที่พยายามถามจริง ไม่ใช่คนโปรโมท
            //   (เหตุผลเดียวกับ FortuneContactSignalService::isMedia)
            if (in_array($type, ['image', 'video', 'file'], true)) {
                $hasMedia = true;
            }
        }

        if ($hasLink) {
            return 'link';
        }

        return $hasMedia ? 'image' : null;
    }

    /**
     * 🚫 แบนคนที่ยิงลิงก์/รูปติดต่อกันครบเกณฑ์ — 7 วันก่อน ทำซ้ำอีกรอบถึงถาวร
     *
     * (2026-09-02, เจ้าของสั่ง) "ส่งลิงก์ หรือภาพ ติดต่อกันเกิน 5 ครั้ง ก็คือแบนไปก่อน 7 วัน
     * ถ้าเป็นอีกก็ถาวร"
     *
     * ต่างจาก `fortune:scan-link-spammers` (รอบ 09:00 ทุกวัน) ตรงที่ตัวนั้นบังคับให้สแปม
     * **ข้ามวัน ≥2 วัน** ⇒ คนที่ยิงรัวหมดในวันเดียวลอยนวลได้ทั้งวัน (เคสจริง 2026-09-02
     * PSID 28766739516256837 ยิงลิงก์ TikTok 6 ครั้งใน 8 ชั่วโมง ตัวสแกนแตะไม่ได้เลย)
     *
     * 🛡️ ชั้นกัน false-ban:
     *   - streak รีเซ็ตทันทีที่ลูกค้าพิมพ์คุยจริง/กดปุ่ม/จ่ายเงิน (ดู FortuneContactSignalService)
     *   - คนที่จ่ายเงิน/แจ้งโอน/ส่งสลิป ไม่ถูกนับ streak ตั้งแต่ต้นทาง + เช็คซ้ำที่ผู้เรียก
     *   - รอบแรกเป็นแบน 7 วันที่หมดอายุเอง — พลาดแล้วยังคืนตัวได้
     *   - บล็อกบนเพจ FB เฉพาะรอบถาวร (บล็อกไม่หมดอายุเอง ต้องมีคนไปปลด)
     *
     * @return bool true = แบนแล้ว ผู้เรียกต้องหยุดทำงานต่อทันที
     */
    protected function banBurstLinkImageSpammer(
        string $senderId,
        ?\App\Models\FortuneContactSignal $signal
    ): bool {
        try {
            $signalService = app(\App\Services\Fortune\FortuneContactSignalService::class);
            $verdict = $signalService->burstBanVerdict($signal);

            if ($verdict === null || $signal === null) {
                return false;
            }

            $isPermanent = $verdict === 'permanent';

            // 🛡️ ตาข่ายชั้นสุดท้าย — เคยจ่าย/แจ้งโอน/ส่งสลิป ห้ามแบนเด็ดขาด
            //   (ผู้เรียกกันไว้แล้วชั้นหนึ่ง ตรงนี้กันกรณีที่ค่าถูกส่งมาผิด/โค้ดถูกย้ายที่ภายหลัง)
            $hasPaidHistory = FortuneReading::where('facebook_user_id', $senderId)
                ->where(function ($q) {
                    $q->where('is_paid', true)
                        ->orWhere('transfer_reported', true)
                        ->orWhereNotNull('paid_at')
                        ->orWhereNotNull('slip_received_at');
                })
                ->exists();

            if ($hasPaidHistory) {
                Log::info('FB burst-ban: ข้าม — ลูกค้าเคยจ่าย/แจ้งโอน', [
                    'sender_id' => $senderId,
                    'streak' => $signal->burst_streak,
                ]);

                return false;
            }

            // 🛡️ กำลังอยู่ในเลนดูดวง/มีบิลค้างที่ยังขยับอยู่ (ภายใน 24 ชม.) → ห้ามแบน
            //   เคสที่กลัวที่สุด: ลูกค้ามีบิลค้าง ส่งรูปสลิปรัวๆ เพราะระบบอ่านสลิปไม่ออก
            //   → ไม่มีคำพิมพ์สักตัว = เข้าเกณฑ์ "รูปติดกัน 5 ครั้ง" ทั้งที่กำลังจะจ่ายเงิน
            //   ⏱️ ต้องมีกรอบ 24 ชม. — ห้ามใช้ "มีแถว reading ค้าง" เฉยๆ เป็นเกราะตลอดชีพ
            //      (บทเรียน 2026-08-08 เคสอุดม ศรีโปฎก: กดเมนูแล้วทิ้ง = เกราะถาวร แตะไม่ได้เลย)
            $hasLiveFortuneFlow = FortuneReading::where('facebook_user_id', $senderId)
                ->where('conversation_status', '!=', FortuneReading::STATUS_COMPLETED)
                ->where('updated_at', '>=', now()->subDay())
                ->exists();

            if ($hasLiveFortuneFlow) {
                Log::info('FB burst-ban: ข้าม — ลูกค้ากำลังอยู่ในเลนดูดวง/มีบิลค้างที่ยังขยับ', [
                    'sender_id' => $senderId,
                    'streak' => $signal->burst_streak,
                ]);

                return false;
            }

            // ดึงชื่อมาติดใบแบน (แถว signal มี display_name เป็น null เกือบทั้งหมด)
            //   ยิง Graph เฉพาะตอนจะแบนจริง — ไม่ใช่ทุกข้อความ
            $displayName = $signal->display_name;
            if (empty($displayName)) {
                try {
                    $profile = $this->facebookService->getUserProfile($senderId);
                    $displayName = is_array($profile) ? ($profile['name'] ?? null) : null;
                } catch (\Throwable $profileErr) {
                    // ไม่มีชื่อก็แบนต่อได้
                }
            }

            $streak = (int) $signal->burst_streak;
            $reason = $isPermanent
                ? 'auto: ยิงลิงก์/รูปติดต่อกัน '.$streak.' ครั้ง (ทำซ้ำหลังเคยโดนแบน → ถาวร)'
                : 'auto: ยิงลิงก์/รูปติดต่อกัน '.$streak.' ครั้ง (แบน 7 วัน)';

            $this->banService->ban(
                'facebook',
                $senderId,
                $isPermanent ? null : \App\Services\Fortune\FortuneContactSignalService::BURST_BAN_MINUTES,
                $reason,
                null,
                $displayName,
            );

            // บริการกลางบล็อกบนเพจทั้งชั่วคราว/ถาวร และปลดชั่วคราวผ่าน scheduler

            $signalService->markBurstBanned($signal, $displayName);

            Log::warning('🚫 FB burst-ban: ยิงลิงก์/รูปติดต่อกันครบเกณฑ์', [
                'sender_id' => $senderId,
                'display_name' => $displayName,
                'streak' => $streak,
                'permanent' => $isPermanent,
                'ban_count_before' => ((int) $signal->burst_ban_count) - 1,
                'last_sample' => $signal->last_sample,
            ]);

            return true;
        } catch (\Throwable $e) {
            // แบนพังห้ามทำให้ทางเดินหลักพัง — ปล่อยข้อความไหลไปตามด่านปกติ
            Log::warning('FB burst-ban: ล้มเหลว (non-blocking)', [
                'sender_id' => $senderId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function sendGestureEngagementNudge(string $senderId, string $gestureType): bool
    {
        // ทักไปแล้วใน 6 ชม. → เงียบ กันสแปม
        $throttleKey = "fortune:gesture_nudge:{$senderId}";
        if (\Illuminate\Support\Facades\Cache::has($throttleKey)) {
            return false;
        }
        \Illuminate\Support\Facades\Cache::put($throttleKey, true, now()->addHours(6));

        // 🌐 (2026-11-03) FB web-only — ทักกลับด้วยกล่องห้องแม่หมอ (เดิมเป็นปุ่ม "ดูดวงเลย" ในแชท)
        if ($this->isFbWebOnlyCustomer($senderId)) {
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'gesture_'.$gestureType);

            return true;
        }

        try {
            // 👋 (2026-09-27) ลูกค้าส่งสติกเกอร์/อีโมจิมาทัก → แม่หมอโบกมือกลับเป็นสติกเกอร์ก่อนคำทักทาย
            //    ส่ง "ก่อน" กล่องปุ่ม — ปุ่มต้องอยู่กล่องสุดท้าย (quick reply หายเมื่อมีข้อความตามหลัง)
            //    ล้ม/สวิตช์ปิด = ได้คำทักทายอย่างเดียวเหมือนเดิม
            app(\App\Services\Fortune\FortuneGestureSender::class)->sendStickerIfAllowed(
                $this->facebookService,
                $senderId,
                \App\Services\Fortune\FortuneGestureSender::GESTURE_HELLO,
                \App\Services\Fortune\FortuneGestureSender::STICKER_HELLO
            );

            $message = "สวัสดีค่ะ 🙏 แม่หมอจันทราอยู่ตรงนี้นะคะ\n"
                .'ถ้าเจ้าชะตาอยากให้แม่หมอดูดวงให้ กดปุ่มด้านล่าง หรือพิมพ์เรื่องที่อยากรู้มาได้เลยค่ะ 🔮';
            $quickReplies = [
                ['content_type' => 'text', 'title' => '🔮 ดูดวงเลย', 'payload' => 'MENU_FORTUNE'],
            ];
            $this->facebookService->sendQuickReplies($senderId, $message, $quickReplies);

            Log::info('FB: gesture (sticker/emoji) → ทักทายชวนดูดวง (แทน silent)', [
                'sender_id' => $senderId,
                'gesture_type' => $gestureType,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('FB: sendGestureEngagementNudge ล้มเหลว (non-blocking)', [
                'sender_id' => $senderId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 🆓 ปุ่ม "ดูดวงฟรี" จาก welcome — ส่งข้อความขอคำถาม (ไม่ใช้ category quick replies)
     *
     * (2026-05-01)
     *   - ถ้า admin ปิดบริการฟรี → ทะลุไป tier menu (39/99)
     *   - ⚠️ ห้ามใช้ FORTUNE_LOVE / FORTUNE_WORK ฯลฯ เป็น quick reply ที่นี่
     *     เพราะ payload เหล่านั้น dispatch text "ดูดวงความรัก..." → trigger tier menu (paid)
     *     ขัดเจตนา "ฟรี" — ลูกค้าคาดหวังฟรีแต่จะได้เมนูจ่ายเงิน
     *   - ทางออก: ขอให้ลูกค้าพิมพ์คำถามตรงๆ (ไม่ขึ้นต้นด้วย "ดูดวง") → free quota เปิดทำงาน
     */
    protected function handleFortuneFreePicker(string $senderId): void
    {
        // ถ้า free ปิด → ทะลุไป tier menu (39 vs 99)
        if (! $this->settings->isFreeReadingEnabled()) {
            $this->processConversationalMessage($senderId, 'ดูดวง');

            return;
        }

        $message = "🌙 *ดูดวงฟรีพร้อมแล้วค่ะ* ✨\n\n"
            ."💡 พิมพ์ *คำถามที่อยากรู้* มาได้เลย เช่น:\n"
            ."  ✦ \"ความรักช่วงนี้จะเป็นยังไง\"\n"
            ."  ✦ \"การงานปีนี้จะดีขึ้นไหม\"\n"
            ."  ✦ \"การเงินจะเข้ามาเมื่อไหร่\"\n"
            ."  ✦ \"สุขภาพช่วงนี้ต้องระวังอะไร\"\n\n"
            .'🌙 หมอจันทราพร้อมรับฟังเสมอค่ะ';

        $this->facebookService->sendMessage($senderId, $message);
    }

    /**
     * 💰 (2026-05-17) ส่ง Button Template "เข้าระบบด้วย Facebook" → หน้าแชร์ลิงก์
     *
     * Flow:
     * 1. ลูกค้าทักว่า "อยากทำ" / "อยากแชร์" / "ขอลิงก์" → trigger จาก looksLikeAffiliateInterestRequest
     * 2. บอทส่ง Button Template + 3 ปุ่ม web_url ผ่าน /auth/facebook?redirect=...
     * 3. ลูกค้ากด → FB OAuth (FacebookLoginController) → auto-match facebook_user_id/email
     *    → redirect ไปหน้าเป้าหมาย (recruit/wallet/tree)
     *
     * Rate limit: 1 ครั้ง / 6 ชม. ต่อ user (กันสแปม แต่ไม่บล็อกการถามซ้ำในวันถัดไป)
     */
    protected function sendFacebookAffiliateInvite(string $senderId): void
    {
        // 🌐 (2026-11-03) FB web-only — ข้อความเดิมพูด "บิล/กระเป๋าเงิน/สายงาน" และพาไป /auth/facebook
        //    (ตัวตนแตกเป็นหลายบัญชี) → พาเข้าห้องแม่หมอ (สมัครอัตโนมัติด้วยตัวตน FB เดียวกัน)
        if ($this->isFbWebOnlyCustomer($senderId)) {
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'affiliate_interest');

            return;
        }

        // กันส่งซ้ำถี่ — 6 ชม. ต่อ user
        $cacheKey = "fortune:fb_affiliate_invite:{$senderId}";
        if (Cache::has($cacheKey)) {
            Log::debug('FB Affiliate Invite: ข้ามเพราะเพิ่งส่งไปไม่ถึง 6 ชม.', [
                'sender_id' => $senderId,
            ]);

            // ส่งข้อความสั้นๆ บอกว่ากดปุ่มจากข้อความก่อนหน้าได้เลย
            $this->facebookService->sendMessage(
                $senderId,
                "🔗 กดปุ่ม \"เข้าเว็บด้วย Facebook\" จากข้อความก่อนหน้าได้เลยค่ะ\n\n"
                .'หรือเข้าตรงๆ ที่: '.url('/auth/facebook')
            );

            return;
        }

        try {
            // สร้างลิงก์ FB OAuth พร้อม redirect ไปหน้าเป้าหมาย
            $recruitUrl = url('/auth/facebook?redirect='.urlencode(route('user.fortune-referral.recruit', [], false)));
            $walletUrl = url('/auth/facebook?redirect='.urlencode(route('user.wallet.index', [], false)));
            $treeUrl = url('/auth/facebook?redirect='.urlencode(route('user.fortune-referral.tree', [], false)));

            $payload = [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'button',
                        'text' => "🎉 ดีใจที่อยากร่วมทีมค่ะ!\n\n"
                            ."💰 แชร์ลิงก์ให้เพื่อนดูดวง\n"
                            ."รับ {$this->settings->fortuneLevel1Text(true, '/บิล')} เข้ากระเป๋าตลอดไป\n\n"
                            ."👇 กดปุ่มด้านล่างเข้าระบบด้วย Facebook\n"
                            .'(ใช้ FB เดียวกันนี้ — เป็นสมาชิกอัตโนมัติ)',
                        'buttons' => [
                            [
                                'type' => 'web_url',
                                'url' => $recruitUrl,
                                'title' => '🚀 รับลิงก์แชร์',
                                'webview_height_ratio' => 'full',
                            ],
                            [
                                'type' => 'web_url',
                                'url' => $walletUrl,
                                'title' => '💼 ดูกระเป๋าเงิน',
                                'webview_height_ratio' => 'full',
                            ],
                            [
                                'type' => 'web_url',
                                'url' => $treeUrl,
                                'title' => '📊 ดูสายงาน',
                                'webview_height_ratio' => 'full',
                            ],
                        ],
                    ],
                ],
            ];

            $sent = $this->facebookService->sendButtonTemplate($senderId, $payload);

            if ($sent) {
                Cache::put($cacheKey, true, now()->addHours(6));
                Log::info('💰 FB Affiliate Invite: ส่ง button template สำเร็จ', [
                    'sender_id' => $senderId,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('FB Affiliate Invite: ส่ง button template ล้มเหลว', [
                'sender_id' => $senderId,
                'error' => $e->getMessage(),
            ]);

            // Fallback — ส่ง text + URL ตรงๆ
            try {
                $fallbackUrl = url('/auth/facebook?redirect=/user/fortune-referral/recruit');
                $this->facebookService->sendMessage(
                    $senderId,
                    "🎉 ดีใจที่อยากร่วมทีมค่ะ!\n\n"
                    ."💰 แชร์ลิงก์ให้เพื่อนดูดวง รับ {$this->settings->fortuneLevel1Text(true, '/บิล')}\n\n"
                    ."👇 เข้าระบบด้วย Facebook:\n{$fallbackUrl}"
                );
            } catch (\Throwable $fallbackErr) {
                Log::error('FB Affiliate Invite: fallback ก็ล้มเหลว', [
                    'sender_id' => $senderId,
                    'error' => $fallbackErr->getMessage(),
                ]);
            }
        }
    }

    /**
     * จัดการเมื่อลูกค้าขอคุยกับคนจริง (customer handoff request)
     *
     * 🎯 (2026-05-17) Alert-only mode — ไม่ takeover อัตโนมัติ
     *   user spec: ลูกค้าเลือก option B — "Alert only ให้ admin"
     *
     * Flow:
     * 1. หาหรือสร้าง reading + log การขอ (FortuneTakeoverLog action=message)
     * 2. แจ้งลูกค้าว่าจะแจ้งแอดมิน (ไม่ทำ takeover)
     * 3. ส่ง alert ให้ admin ผ่าน LINE OA push (LineAlertService)
     * 4. Admin ดูใน Page Inbox + พิมพ์ /aistop เองเมื่อพร้อมตอบ
     */
    protected function handleCustomerHandoffRequest(string $senderId, string $messageText): void
    {
        // หา active reading ของ user นี้
        $reading = FortuneReading::where(function ($q) use ($senderId) {
            $q->where('facebook_user_id', $senderId)
                ->orWhere(function ($sub) use ($senderId) {
                    $sub->where('platform', 'facebook')
                        ->where('platform_user_id', $senderId);
                });
        })
            ->latest()
            ->first();

        // ถ้าไม่มี reading เลย → สร้าง placeholder เพื่อให้ track ได้
        if (! $reading) {
            $reading = FortuneReading::create([
                'facebook_user_id' => $senderId,
                'platform' => 'facebook',
                'platform_user_id' => $senderId,
                'reading_type' => 'basic',
                'conversation_status' => FortuneReading::STATUS_COMPLETED,
                'conversation_state' => ['placeholder' => true, 'source' => 'customer_request_alert'],
                'questions' => [],
                'ai_response' => '',
                'ai_provider' => 'none',
            ]);
        }

        // 📝 บันทึก log การขอคุยกับคน (สำหรับ admin panel + audit)
        try {
            \App\Models\FortuneTakeoverLog::create([
                'fortune_reading_id' => $reading->id,
                'user_id' => null,
                'action' => \App\Models\FortuneTakeoverLog::ACTION_MESSAGE,
                'reason' => FortuneReading::TAKEOVER_REASON_CUSTOMER_REQUEST,
                'platform' => 'facebook',
                'message' => mb_substr('🙋 ลูกค้าขอคุยกับคน: '.$messageText, 0, 2000),
            ]);
        } catch (\Throwable $e) {
            Log::warning('FB Customer Handoff: log ไม่สำเร็จ', ['error' => $e->getMessage()]);
        }

        // 🌙 แจ้งลูกค้าว่าจะแจ้งแอดมิน (ไม่ takeover — ลูกค้าจะรอแอดมินมาเอง)
        $this->facebookService->sendMessage(
            $senderId,
            "🌙 รอแอดมินสักครู่นะคะ\n\n"
            ."แม่หมอจะแจ้งให้แอดมินมาตอบคุณค่ะ ✨\n"
            .'ระหว่างรอ พิมพ์ถามแม่หมอต่อได้นะคะ 🔮'
        );

        // 📢 ส่ง alert ให้ admin ผ่าน LINE OA push (admin ดูใน FB Page Inbox + พิมพ์ /aistop)
        try {
            $alertService = app(\App\Services\LineAlertService::class);
            $alertService->alertUnusualActivity('🙋 ลูกค้า FB ขอคุยกับคน', [
                'sender_id' => $senderId,
                'reading_id' => $reading->id,
                'message' => mb_substr($messageText, 0, 200),
                'admin_panel' => url('/admin/takeover/'.$reading->id),
                'note' => 'พิมพ์ /aistop ใน Page Inbox เพื่อหยุดบอท แล้วตอบลูกค้า',
            ]);
        } catch (\Throwable $alertErr) {
            Log::warning('FB Customer Handoff: ส่ง alert ไม่สำเร็จ (non-blocking)', [
                'error' => $alertErr->getMessage(),
            ]);
        }

        Log::info('🙋 FB Customer Handoff: alert-only mode (ไม่ takeover)', [
            'sender_id' => $senderId,
            'reading_id' => $reading->id,
            'message_preview' => mb_substr($messageText, 0, 50),
        ]);
    }

    /**
     * ประมวลผล postback events (ปุ่ม Get Started, Persistent Menu, etc.)
     *
     * Facebook จะส่ง postback เมื่อ:
     * - ผู้ใช้กดปุ่ม "Get Started" (เริ่มต้นใช้งาน)
     * - ผู้ใช้เลือกรายการจาก Persistent Menu
     * - ผู้ใช้กดปุ่ม Template ที่เป็น postback
     *
     * @param  array  $messaging  ข้อมูล messaging event จาก Facebook
     */
    protected function processPostback(array $messaging): void
    {
        $senderId = $messaging['sender']['id'] ?? null;
        $payload = $messaging['postback']['payload'] ?? null;

        if (empty($senderId) || empty($payload)) {
            Log::warning('Facebook Postback: Missing sender or payload', [
                'messaging' => $messaging,
            ]);

            return;
        }

        // ═══════════════════════════════════════════════════════════════
        // 🔒 (2026-08-12) ด่านที่ processMessage มีแต่ processPostback ไม่เคยมี
        // ═══════════════════════════════════════════════════════════════
        //   ตั้งแต่ย้ายปุ่มจาก quick reply → postback (กัน @Meta AI แทรก) การกดปุ่ม
        //   **ส่วนใหญ่ของระบบ** วิ่งมาทางนี้แทนทาง message → ด่านที่ขาดกลายเป็นรูใหญ่:
        //
        //   1) dedupe ตาม mid — FB retry เมื่อเราตอบช้า/ไม่ 200 ภายในไม่กี่วินาที
        //      ปุ่มซ้ำ = สร้างบิลซ้ำ / เดิน state ซ้ำ (ทาง message กันไว้ตั้งแต่ 2026-05-03)
        //   2) ปั๊มเวลา "ทักเข้ามาล่าสุด" — canReceiveDirectDm() ใช้ค่านี้ตัดสินว่าจะยิง DM ไหม
        //      ลูกค้าที่คุยกับเราด้วยการ "กดปุ่มอย่างเดียว" จะดูเป็นคนเงียบ แล้วเราจะเลิกทัก
        //      ทั้งที่ FB เปิดหน้าต่าง 24 ชม. ให้จากการกดปุ่มอยู่แล้ว = เสียลูกค้าฟรี
        //   3) contact signal — กดปุ่ม = "คุยจริง" (buttonPressed) เหมือนที่ทาง message ทำ
        //      ไม่บันทึก = last_seen_at ไม่ขยับ + ตัวกรองสแปมมองคนกดปุ่มไม่เห็น
        $postbackMid = $messaging['postback']['mid'] ?? null;
        if (! empty($postbackMid)) {
            if (! Cache::add('fb_webhook_mid:'.$postbackMid, true, now()->addMinutes(10))) {
                Log::info('🔁 FB postback: skip duplicate mid (retry/replay)', [
                    'mid' => $postbackMid,
                    'sender_id' => $senderId,
                    'payload' => $payload,
                ]);

                return;
            }
        }

        Cache::put('fb_last_inbound:'.$senderId, true, now()->addHours(24));

        // 🎯 (2026-09-01) postback = explicit action — ติดธง one-shot ให้ ChannelManager รู้
        $this->explicitActionEvent = true;

        try {
            app(\App\Services\Fortune\FortuneContactSignalService::class)->record(
                'facebook',
                $senderId,
                '',
                [],
                true,   // buttonPressed — กดปุ่มคือคุยจริง (ตรงกับที่ทาง message ส่ง quick reply)
                false,
            );
        } catch (\Throwable $e) {
            Log::debug('FB postback: contact signal record fail (non-blocking)', [
                'error' => $e->getMessage(),
            ]);
        }

        // 🤫 (2026-10-06, เจ้าของสั่ง) แอดมินเทคโอเวอร์อยู่ → กดปุ่มก็ไม่ทำงาน บอทเงียบ (จดแชทล็อกให้แอดมินเห็น)
        if (\App\Services\Fortune\TakeoverIngress::intercept('facebook', $senderId, [
            'kind' => 'postback',
            'title' => (string) ($messaging['postback']['title'] ?? ''),
            'payload' => (string) $payload,
        ])) {
            return;
        }

        // 🛑 Admin Handover: ถ้าแอดมิน /aistop → บอทข้าม postback
        //
        // 🚨 (2026-05-17) FLOW BYPASS — postback คือ explicit action (กดปุ่ม)
        //   user spec: "กดเลือกแพคเกจแล้ว ต้องเข้า flow จ่ายเงิน อย่าขัด"
        //   postback → bypass takeover เสมอ (Get Started / Persistent Menu / Quick Reply)
        //   🤫 (2026-10-06) shouldBypassTakeover คืน false เสมอแล้ว — ด่านนี้เป็นชั้นสำรองของ TakeoverIngress ข้างบน
        if ($this->isAdminActive($senderId)) {
            if (! $this->takeoverService->shouldBypassTakeover('facebook', $senderId, '', true)) {
                Log::info('👨‍💼 Admin /aistop: บอทข้าม postback', [
                    'user_id' => $senderId,
                    'payload' => $payload,
                ]);

                return;
            }

            Log::info('💰 Admin /aistop active แต่ postback bypass — ดำเนิน flow ต่อ', [
                'user_id' => $senderId,
                'payload' => $payload,
            ]);
        }

        Log::info('📬 Facebook Postback received', [
            'sender_id' => $senderId,
            'payload' => $payload,
        ]);

        // 🚫 (2026-08-21) ด่านแบนของเส้นปุ่ม — ดู buttonBlockedByBan()
        if ($this->buttonBlockedByBan($senderId, $payload)) {
            return;
        }

        // 🚦 (2026-08-21) ด่านกดปุ่มรัว — ต้องอยู่ตรงนี้ ไม่ใช่ลึกลงไปใน trait
        //   sendTypingIndicator(on/off) ยิงหลังจากนี้ ⇒ เบรกที่หัวประหยัด Graph call
        //   2 ครั้งต่อการกด 1 ครั้ง (กด 10 ครั้ง = ประหยัด 20 call เปล่า)
        if ($this->buttonBlockedByFlood($senderId, $payload)) {
            return;
        }

        // 🧾 (2026-11-24) ปุ่ม "ใช้ที่เว็บไซต์" ของกล่องเลือกสิทธิ์สลิป — ต้องมาก่อนด่าน whitelist
        if ($this->handleFbChatSlipWebChoice($senderId, (string) $payload)) {
            return;
        }

        // 🌐 (2026-11-03) FB web-only — whitelist ปุ่มที่หัวเส้น postback
        //    ปุ่มที่ไม่อยู่ใน whitelist (รวมปุ่มเก่าในประวัติแชท) → กล่องพาไปห้องแม่หมอ
        //    ⚠️ ทำงานเฉพาะลูกค้า FB และธงเปิดเท่านั้น — ธงปิด = พฤติกรรมเดิมทุกปุ่ม
        if ($this->fbWebOnlyButtonGate($senderId, (string) $payload)) {
            return;
        }

        // 🔀 (2026-07-26) โหมด transfer — ปุ่มที่ "เริ่มดูดวง" ทุกตัวต้องวิ่งเข้า
        //    ทางข้อความจุดเดียว เพื่อให้ตัวดักหน้า (TransferModeTrait) ทำงาน
        //    รวมปุ่มเก่าที่ค้างอยู่ในประวัติแชทของลูกค้าด้วย
        if ($this->transferShouldRoute($senderId, $payload)) {
            $this->processConversationalMessage($senderId, 'ดูดวง');

            return;
        }

        // ทางถอย: ลูกค้าบอกว่าทำเว็บ/ไลน์ไม่เป็น (กดจากกล่องพาไป)
        if ($payload === 'TRANSFER_STAY_FB') {
            $this->processConversationalMessage($senderId, 'ทำไม่เป็น');

            return;
        }

        // ทางถอย: ลูกค้ายืนยันขอดูในแชทนี้ → จำไว้แล้วเข้าโฟลเดิมทันที
        if ($payload === 'TRANSFER_STAY_FB_CONFIRM') {
            $this->transferGrantStayOnFb($senderId);

            return;
        }

        // จัดการ postback ตาม payload
        match ($payload) {
            // ปุ่ม Get Started - ผู้ใช้เข้ามาใช้งานครั้งแรก
            'GET_STARTED', 'get_started' => $this->handleGetStarted($senderId),

            // Persistent Menu options
            // ⚠️ ผู้สูงอายุงงระหว่าง "ดูดวง" vs "ดูดวงละเอียด" → ให้ทั้ง 2 เมนูเข้า deep flow
            // ตรงๆ ลูกค้ากดอะไรก็ได้ → ถูกพาเข้ากระบวนการทำนายทันที
            'MENU_FORTUNE' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            'MENU_DEEP_FORTUNE' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            // 🆓 (2026-05-01) ปุ่ม "ดูดวงฟรี" จาก welcome — ส่ง category picker (ไม่ผ่าน tier menu)
            'FORTUNE_FREE' => $this->handleFortuneFreePicker($senderId),
            'MENU_CHECK_REMAINING' => $this->processConversationalMessage($senderId, 'เช็คสิทธิ์'),
            // 📋 (2026-05-06) Default QR ปุ่ม "เมนู" — ส่ง keyword "เมนู" → handleMenuRequest
            'MENU_OPEN' => $this->processConversationalMessage($senderId, 'เมนู'),
            'MENU_HELP' => $this->sendHelpMessage($senderId),

            // ✨ Ice Breakers + Persistent Menu (2026-04-27)
            'MENU_ABOUT_US', 'ICEBREAKER_ABOUT' => $this->handleAboutUs($senderId),
            'MENU_REFERRAL', 'ICEBREAKER_REFERRAL' => $this->handleReferralMenu($senderId),
            'ICEBREAKER_REGISTER' => $this->handleRegisterMenu($senderId),

            // ✅ ปุ่มจาก Rich Templates — ดูดวงละเอียด flow
            'REPORT_PAYMENT' => $this->processConversationalMessage($senderId, 'แจ้งชำระเงิน'),
            'CANCEL_PAYMENT' => $this->processConversationalMessage($senderId, 'ยกเลิก'),
            // 🛑 (2026-05-15) Cancel-reason prompt postbacks — ลูกค้าตอบ "ติดปัญหาอะไร?"
            'CANCEL_HELP_TRANSFER' => $this->processConversationalMessage($senderId, 'ขอเลขบัญชี'),
            'CANCEL_HELP_ADMIN' => $this->processConversationalMessage($senderId, 'คุยกับแม่หมอ'),
            'CANCEL_CONFIRM_REAL' => $this->processConversationalMessage($senderId, 'ยืนยันยกเลิก'),
            // 🛑 (2026-05-15 v2) cancelled_to_chat → ปุ่ม "คุยกับแม่หมอ"
            'TALK_ADMIN' => $this->processConversationalMessage($senderId, 'คุยกับแม่หมอ'),
            'SHOW_BANK_ACCOUNT' => $this->processConversationalMessage($senderId, 'แสดงบัญชี'),
            'CANCEL_DEEP' => $this->processConversationalMessage($senderId, 'ไม่ต้องการ'),
            // 📅 (2026-05-01) ทวนวันเกิด — confirm/reject buttons → ส่ง keyword ที่ handler รับได้
            'BIRTHDATE_CONFIRM_YES' => $this->processConversationalMessage($senderId, 'ใช่'),
            'BIRTHDATE_CONFIRM_NO' => $this->processConversationalMessage($senderId, 'ไม่ใช่'),
            // ❓ (2026-05-01) ทวนคำถาม — confirm/reject buttons
            'QUESTION_CONFIRM_YES' => $this->processConversationalMessage($senderId, 'ใช่'),
            'QUESTION_CONFIRM_NO' => $this->processConversationalMessage($senderId, 'ไม่ตรงคำถาม'),

            // ✅ ปุ่ม LINE Invite + Affiliate Share
            'LINE_ADD_FRIEND' => $this->handleLineAddFriend($senderId),
            'LINE_INVITE' => $this->handleLineAddFriend($senderId),
            'AFFILIATE_SHARE' => $this->processConversationalMessage($senderId, 'แชร์'),

            // 💰 Affiliate Recruitment — comment engagement ชวนเข้าร่วม (ได้ค่าชวน 10 บาท/คน)
            'AFFILIATE_RECRUIT_YES' => $this->handleAffiliateRecruitYes($senderId),
            'AFFILIATE_RECRUIT_NO' => $this->handleAffiliateRecruitNo($senderId),

            // 👁️ Follow-page confirmation — user คลิก "✅ ติดตามแล้ว"
            'FOLLOW_CONFIRMED' => $this->handleFollowConfirmed($senderId),

            // 📖 (2026-05-02) คนแก่ใช้งานง่าย — กดปุ่มอ่านคำทำนาย
            //   ใช้ใน fortune_ready_notification (Button Template) → ส่งคำทำนายเต็มทันที
            'READ_PREDICTION' => $this->processConversationalMessage($senderId, 'อ่านคำทำนาย'),

            // 🌐 (2026-05-03) Language picker — manual override (auto-detect ทำงานเป็น default)
            'LANG_PICKER' => $this->handleLanguagePicker($senderId),
            'LANG_TH' => $this->handleLanguagePick($senderId, 'th'),
            'LANG_LO' => $this->handleLanguagePick($senderId, 'lo'),

            // 🛑 (2026-05-14) ลบ CELTIC_PREDICT_NOW + CELTIC_START_Q — flow ใหม่ไม่มี predict-now
            //   ลูกค้าเก่าที่ยังกดปุ่มเก่า → route ไปยัง help text ที่ persistent menu จัดการ
            //   (ถ้ามีบิล active กลับเข้า flow เดิมผ่าน processConversationalMessage)
            'CELTIC_PREDICT_NOW', 'CELTIC_START_Q' => $this->processConversationalMessage($senderId, 'เล่าเรื่องที่ค้างคาใจหน่อยค่ะ'),

            // ส่งไปจัดการตาม Quick Reply (backward compatibility)
            default => $this->handleQuickReply($senderId, $payload),
        };
    }

    /**
     * 🌐 ส่ง Quick Reply ให้เลือกภาษา (เรียกจาก Ice Breaker LANG_PICKER)
     *
     * 🚫 (2026-05-09) Lao support permanently disabled (FortuneLocaleService::ENABLED=false)
     *    → short-circuit ไปที่ Thai ทันที ไม่ต้องโชว์ตัวเลือก. กัน customer คลิก 🇱🇦 แล้วเจอ
     *      response ภาษาลาว (ผ่าน LANG_LO postback) ตามด้วยข้อความไทยทั้งหมด → ลูกค้างง.
     */
    protected function handleLanguagePicker(string $senderId): void
    {
        if (! FortuneLocaleService::ENABLED) {
            $this->handleLanguagePick($senderId, 'th');

            return;
        }

        try {
            $this->facebookService->sendMessage(
                $senderId,
                '🌐 เลือกภาษา / ເລືອກພາສາ / Choose language',
                [
                    'quick_replies' => [
                        ['title' => '🇹🇭 ไทย', 'payload' => 'LANG_TH'],
                        ['title' => '🇱🇦 ລາວ', 'payload' => 'LANG_LO'],
                    ],
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('handleLanguagePicker error', [
                'sender_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 📜 (2026-05-03) ดู Celtic Q&A list — state ไม่เปลี่ยน (read-only)
     */
    protected function handleCelticViewList(string $senderId): void
    {
        try {
            $result = $this->conversationService->handleViewCelticList($senderId);
            $channelManager = new FortuneChannelManager($this->settings);
            $channelManager->sendResponse('facebook', $senderId, $result);
        } catch (\Throwable $e) {
            Log::warning('handleCelticViewList error', [
                'sender_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 📜 (2026-05-03) ดูคำตอบ Celtic Q[N] — state ไม่เปลี่ยน (read-only)
     */
    protected function handleCelticViewQuestion(string $senderId, int $sequence): void
    {
        try {
            $result = $this->conversationService->handleViewCelticQuestion($senderId, $sequence);
            $channelManager = new FortuneChannelManager($this->settings);
            $channelManager->sendResponse('facebook', $senderId, $result);
        } catch (\Throwable $e) {
            Log::warning('handleCelticViewQuestion error', [
                'sender_id' => $senderId,
                'sequence' => $sequence,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 🌐 บันทึกภาษาที่ user เลือก (manual override) + ส่งข้อความยืนยัน
     *
     * 🚫 (2026-05-09) ถ้า kill switch FortuneLocaleService::ENABLED=false → coerce เป็น 'th' เสมอ
     *    เคสเก่าที่ปุ่ม LANG_LO ยังค้างใน chat history (Ice Breaker) ลูกค้าคลิกได้ → ไม่ปล่อยให้
     *    เขียน 'lo' ลง DB + ตอบลาว 1 ครั้ง แล้ว response ถัดไปเป็นไทยทั้งหมด (force_thai_only).
     */
    protected function handleLanguagePick(string $senderId, string $locale): void
    {
        // 🚫 Coerce เป็น 'th' ถ้า Lao ถูกปิดถาวร
        if (! FortuneLocaleService::ENABLED && $locale !== 'th') {
            Log::info('handleLanguagePick: coerce locale → th (Lao disabled)', [
                'sender_id' => $senderId,
                'requested_locale' => $locale,
            ]);
            $locale = 'th';
        }

        try {
            FortuneLocaleService::set(
                'facebook',
                $senderId,
                $locale,
                FortuneLocaleService::SOURCE_MANUAL
            );
            FortuneLocaleService::setCurrent($locale);

            $msg = $locale === 'lo'
                ? "🇱🇦 ປ່ຽນເປັນພາສາລາວແລ້ວ ✓\nພິມຄຳຖາມເຂົ້າມາໄດ້ເລີຍ"
                : "🇹🇭 เปลี่ยนเป็นภาษาไทยแล้ว ✓\nพิมพ์คำถามมาได้เลยค่ะ";

            $this->facebookService->sendMessage($senderId, $msg);
        } catch (\Throwable $e) {
            Log::warning('handleLanguagePick error', [
                'sender_id' => $senderId,
                'locale' => $locale,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 👁️ จัดการเมื่อ user คลิก "✅ ติดตามแล้ว"
     * - mark facebook_followed_confirmed_at ใน FortuneUserCredit
     * - ส่ง thank-you message
     * - ไม่ส่ง follow-prompt อีก
     */
    protected function handleFollowConfirmed(string $senderId): void
    {
        try {
            $credit = FortuneUserCredit::getOrCreate($senderId, 'facebook');
            $credit->markFacebookFollowed();

            $this->facebookService->sendMessage(
                $senderId,
                "✨ ขอบคุณที่ติดตามเพจค่ะ\n"
                ."ตั้งแต่ตี 1-7 โมงเช้าทุกวัน เราจะโพสดวงประจำวันให้\n"
                .'อย่าลืมกดเปิดการแจ้งเตือนนะคะ 🔔'
            );

            Log::info('👁️ Follow confirmed', ['user_id' => $senderId]);
        } catch (\Throwable $e) {
            Log::warning('handleFollowConfirmed failed (non-blocking)', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ผู้ใช้กด "✅ อยาก" หลัง affiliate recruitment pitch
     * → ส่งรายละเอียดการเริ่มต้น (ดูดวงราคา dynamic → สมาชิก → รับส่วนแบ่ง)
     */
    protected function handleAffiliateRecruitYes(string $senderId): void
    {
        // ใช้ราคา dynamic จาก settings (ไม่ hardcode)
        // 🌙 (2026-05-23) Deep ปิด — ใช้ Celtic price แทน + ปรับ wording
        $deepPrice = number_format($this->getDeepReadingPriceFromSettings(), 0);
        $deepEnabledAr = $this->settings->isDeepReadingEnabled();
        $celticEnabledAr = (bool) ($this->settings->enable_celtic_cross ?? false);
        $celticPriceAr = 99;
        try {
            $celticPriceAr = (int) app(\App\Services\CelticCrossService::class)->getPrice();
        } catch (\Throwable $e) {
        }
        $tierLine = $deepEnabledAr
            ? "1️⃣ ดูดวงเชิงลึกกับแม่หมอ {$deepPrice} บาท/ครั้ง\n"
            : ($celticEnabledAr ? "1️⃣ ดูดวงไพ่ Celtic Cross 10 ใบ {$celticPriceAr} บาท/ครั้ง\n" : "1️⃣ ดูดวงกับแม่หมอ\n");

        $message = "🎉 ยินดีค่ะ! วิธีเริ่มง่ายๆ 3 ขั้น\n\n"
            .$tierLine
            ."2️⃣ หลังดูดวงเสร็จ → ได้เป็นสมาชิกอัตโนมัติ\n"
            ."3️⃣ รับลิงก์แชร์ส่วนตัว → แชร์ให้เพื่อน\n\n"
            ."💰 รายได้:\n"
            ."• ชวนคนมาดูดวง → ได้ {$this->settings->fortuneLevel1Text(true, '/คน')} (Level 1)\n"
            ."• เพื่อนชวนต่อ → ได้ส่วนแบ่งอีกชั้น (Level 2)\n\n"
            .'กดปุ่มด้านล่างเพื่อเริ่มเลยค่ะ ✨';

        $quickReplies = [];
        if ($deepEnabledAr) {
            $quickReplies[] = ['content_type' => 'text', 'title' => "💎 เริ่มดูดวง {$deepPrice} บาท", 'payload' => 'MENU_DEEP_FORTUNE'];
        } elseif ($celticEnabledAr) {
            $quickReplies[] = ['content_type' => 'text', 'title' => "ดู vip ส่วนตัว {$celticPriceAr}บาท", 'payload' => 'TIER_CELTIC_99'];
        }
        $quickReplies[] = ['content_type' => 'text', 'title' => '🔮 ดูดวงก่อน', 'payload' => 'MENU_FORTUNE'];

        $this->facebookService->sendQuickReplies($senderId, $message, $quickReplies);

        Log::info('💰 Affiliate Recruit YES clicked', ['user_id' => $senderId]);
    }

    /**
     * ผู้ใช้กด "❌ ไม่อยาก" หลัง affiliate recruitment pitch
     * → fallback ชวนดูดวงปกติ
     */
    protected function handleAffiliateRecruitNo(string $senderId): void
    {
        $message = "ไม่เป็นไรค่ะ 😊\n\n"
            ."ถ้าสนใจให้แม่หมอทำนายดวง\n"
            .'พิมพ์ "ดูดวง" มาได้เลยนะคะ 🔮';

        // 🌙 (2026-05-23) Deep ปิด → ไม่โชว์ปุ่ม Deep — swap เป็น Celtic ถ้าเปิด
        $deepEnabledArn = $this->settings->isDeepReadingEnabled();
        $celticEnabledArn = (bool) ($this->settings->enable_celtic_cross ?? false);
        $quickReplies = [
            ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'MENU_FORTUNE'],
        ];
        if ($deepEnabledArn) {
            $quickReplies[] = ['content_type' => 'text', 'title' => '🌟 ดูดวง', 'payload' => 'MENU_DEEP_FORTUNE'];
        } elseif ($celticEnabledArn) {
            $celticPriceArn = 99;
            try {
                $celticPriceArn = (int) app(\App\Services\CelticCrossService::class)->getPrice();
            } catch (\Throwable $e) {
            }
            $quickReplies[] = ['content_type' => 'text', 'title' => "ดู vip ส่วนตัว {$celticPriceArn}บาท", 'payload' => 'TIER_CELTIC_99'];
        }

        $this->facebookService->sendQuickReplies($senderId, $message, $quickReplies);

        Log::info('💰 Affiliate Recruit NO clicked', ['user_id' => $senderId]);
    }

    /**
     * 🔍 รู้จักเรา — อธิบายศาสตร์ที่ใช้ทำนาย + เน้นความน่าเชื่อถือ + ติดต่อ xman studio
     *
     * เน้นว่าไม่ใช่ AI มโน — ใช้ระบบหลักล้านจริง
     */
    protected function handleAboutUs(string $senderId): void
    {
        $message = "✨ รู้จัก \"แม่หมอจันทรา\"\n"
            ."─────────────\n\n"
            ."🔮 *ศาสตร์ที่เราใช้ทำนาย*\n"
            ."• โหราศาสตร์ไทยสายเจ้าชนะ (วิชาดั้งเดิมจากสายลังกา)\n"
            ."• โหราศาสตร์สากล — ตำแหน่งดาวเคราะห์ปัจจุบัน (transit)\n"
            ."• ไพ่ทาโรต์ — สื่อพลังจิตและสัญลักษณ์\n"
            ."• เลขศาสตร์ — วันเดือนปีเกิดเชื่อมพลังตัวเลข\n\n"
            ."💎 *ทำไมแม่นและน่าเชื่อถือ*\n"
            .'ระบบของเราใช้ AI ระดับ flagship หลักล้าน '
            ."(Grok, Gemini Pro, GPT-class) ผูกกับ\n"
            ."ฐานข้อมูลโหราศาสตร์จริงที่ถ่ายทอดจากครูบาอาจารย์\n"
            ."→ ไม่ใช่ AI มโนเดา แต่วิเคราะห์จากดวงชะตาจริง\n\n"
            ."🏢 *พัฒนาโดย xman studio*\n"
            ."ทีมพัฒนาระบบ AI ดูดวงและ Affiliate ระดับองค์กร\n"
            ."📍 https://xman4289.com\n\n"
            .'💼 สนใจให้ทำระบบให้องค์กร? — ติดต่อได้ที่ xman studio';

        // 🌐 (2026-11-03) FB web-only — เวอร์ชันไม่มีราคา: ปุ่มดูดวง/VIP 99/ชวนเพื่อน → "เข้าห้องแม่หมอ"
        //    (postback WEB_ROOM — ลิงก์ต่อคนออกตอนกด ใส่ URL ต่อคนในปุ่มนี้ไม่ได้)
        if ($this->isFbWebOnlyCustomer($senderId)) {
            $this->sendButtons($senderId, $message, [
                ['type' => 'web_url', 'title' => '🌐 เยี่ยมชม xman studio', 'url' => 'https://xman4289.com'],
                [
                    'type' => 'postback',
                    'title' => \App\Services\Fortune\WebHandoffCopy::LABEL_WEB_ROOM,
                    'payload' => \App\Services\Fortune\WebHandoffCopy::PAYLOAD_WEB_ROOM,
                ],
            ]);

            Log::info('🔍 About Us shown (web-only)', ['user_id' => $senderId]);

            return;
        }

        // 🌙 (2026-05-23) Deep ปิด → swap ปุ่ม Deep เป็น Celtic ถ้าเปิด ไม่งั้นซ่อน
        $deepEnabledAu = $this->settings->isDeepReadingEnabled();
        $celticEnabledAu = (bool) ($this->settings->enable_celtic_cross ?? false);
        $aboutButtons = [
            ['type' => 'web_url', 'title' => '🌐 เยี่ยมชม xman studio', 'url' => 'https://xman4289.com'],
        ];
        if ($deepEnabledAu) {
            $aboutButtons[] = ['type' => 'postback', 'title' => '💎 ดูดวงเชิงลึก', 'payload' => 'MENU_DEEP_FORTUNE'];
        } elseif ($celticEnabledAu) {
            $aboutButtons[] = ['type' => 'postback', 'title' => 'ดู vip ส่วนตัว 99บาท', 'payload' => 'TIER_CELTIC_99'];
        }
        $aboutButtons[] = ['type' => 'postback', 'title' => '👥 ชวนเพื่อน', 'payload' => 'MENU_REFERRAL'];

        $this->sendButtons($senderId, $message, $aboutButtons);

        Log::info('🔍 About Us shown', ['user_id' => $senderId]);
    }

    /**
     * 📝 สมัครสมาชิก — ส่งลิงก์ FB OAuth ที่ทำไว้แล้ว
     *
     * ลูกค้าคลิก → /auth/facebook → Socialite → auto-create User+Wallet+MlmMember
     * → redirect ไปหน้า wallet
     */
    protected function handleRegisterMenu(string $senderId): void
    {
        // 🌐 (2026-11-03) FB web-only — ห้ามส่ง /auth/facebook (ตัวตนแตกหลายบัญชี) → ห้องแม่หมอสมัครให้เอง
        if ($this->isFbWebOnlyCustomer($senderId)) {
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'menu_register');

            return;
        }

        $appUrl = rtrim(config('app.url', 'https://main.thaiprompt.online'), '/');
        $registerUrl = $appUrl.'/auth/facebook';

        $message = "📝 *สมัครสมาชิก thaiprompt — ฟรี!*\n"
            ."─────────────\n\n"
            ."✅ ใช้ Facebook ของคุณสมัครได้เลย — ไม่ต้องกรอกอะไร\n"
            ."✅ ระบบสร้างกระเป๋าให้อัตโนมัติ\n"
            ."✅ ดูยอดรายได้ค่าแนะนำได้ตลอด\n"
            ."✅ ถอนเงินได้เมื่อยืนยันตัวตน (KYC)\n\n"
            .'👉 กดปุ่มด้านล่างเพื่อสมัคร — ใช้เวลา 10 วินาที';

        // 🌙 (2026-05-23) Deep ปิด → swap ปุ่ม Deep เป็น Celtic ถ้าเปิด
        $deepEnabledRg = $this->settings->isDeepReadingEnabled();
        $celticEnabledRg = (bool) ($this->settings->enable_celtic_cross ?? false);
        $registerButtons = [
            ['type' => 'web_url', 'title' => '📝 สมัครด้วย Facebook', 'url' => $registerUrl, 'webview_height_ratio' => 'full'],
        ];
        if ($deepEnabledRg) {
            $registerButtons[] = ['type' => 'postback', 'title' => '💎 ดูดวงเชิงลึก', 'payload' => 'MENU_DEEP_FORTUNE'];
        } elseif ($celticEnabledRg) {
            $registerButtons[] = ['type' => 'postback', 'title' => 'ดู vip ส่วนตัว 99บาท', 'payload' => 'TIER_CELTIC_99'];
        }

        $this->sendButtons($senderId, $message, $registerButtons);

        Log::info('📝 Register menu shown', ['user_id' => $senderId]);
    }

    /**
     * 👥 ชวนเพื่อน — ตรวจ membership ก่อน
     *
     * - ดูดวง 1 ครั้ง (paid) = สมาชิก → ส่ง referral link พร้อมรายละเอียดรายได้
     * - ยังไม่ได้ดูดวง → แจ้ง "ต้องเป็นสมาชิกก่อน" + อธิบาย benefit
     */
    protected function handleReferralMenu(string $senderId): void
    {
        // 🌐 (2026-11-03) FB web-only — ข้อความเดิมมีราคา/ค่าแนะนำ/ถอนเงิน → ห้องแม่หมอ (ลิงก์ชวนอยู่บนเว็บ)
        if ($this->isFbWebOnlyCustomer($senderId)) {
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'menu_referral');

            return;
        }

        // ตรวจ membership: มี FortuneReading ที่ is_paid=true หรือไม่
        $isMember = FortuneReading::where('facebook_user_id', $senderId)
            ->where('is_paid', true)
            ->exists();

        $deepPrice = number_format($this->getDeepReadingPriceFromSettings(), 0);

        if (! $isMember) {
            // ⛔ ยังไม่ใช่สมาชิก — pitch ให้ดูดวง 1 ครั้ง
            // 🌙 (2026-05-23) Deep ปิด → ใช้ Celtic price ใน pitch
            $deepEnabledRm = $this->settings->isDeepReadingEnabled();
            $celticEnabledRm = (bool) ($this->settings->enable_celtic_cross ?? false);
            $celticPriceRm = 99;
            try {
                $celticPriceRm = (int) app(\App\Services\CelticCrossService::class)->getPrice();
            } catch (\Throwable $e) {
            }
            $signupTier = $deepEnabledRm
                ? "เพียงดูดวงเชิงลึก *1 ครั้ง* ({$deepPrice} บาท)\n"
                : ($celticEnabledRm ? "เพียงดูดวงไพ่ Celtic Cross *1 ครั้ง* ({$celticPriceRm} บาท)\n" : "เพียงดูดวง *1 ครั้ง*\n");
            $message = "⚠️ ต้องเป็นสมาชิกก่อนนะคะ\n"
                ."─────────────\n\n"
                ."📋 *วิธีเป็นสมาชิก — ง่ายมาก:*\n"
                .$signupTier
                ."ระบบจะลงทะเบียนให้อัตโนมัติทันที\n\n"
                ."🎁 *สิทธิ์ที่ได้รับ:*\n"
                ."• 💎 กระเป๋าเงินส่วนตัวในระบบ\n"
                ."• 👥 ลิงก์เชิญเพื่อนพิเศษ\n"
                ."• 💰 ค่าแนะนำ {$this->settings->fortuneLevel1Text(true, '/คน')}ที่เพื่อนของคุณดูดวง (Level 1)\n"
                ."• 🌳 ค่าแนะนำชั้นหลาน (Level 2) อีกชั้น\n"
                ."• 📊 Dashboard ดูรายได้แบบ real-time\n"
                ."• 💸 ถอนเงินเข้าบัญชีได้ (หลัง KYC)\n\n"
                .'✨ ดูดวง 1 ครั้ง = ได้ทั้งคำทำนายแม่นๆ + เป็นสมาชิกเลยค่ะ';

            $this->sendButtons($senderId, $message, [
                ['type' => 'postback', 'title' => "💎 เริ่มดูดวง {$deepPrice} บาท", 'payload' => 'MENU_DEEP_FORTUNE'],
                ['type' => 'postback', 'title' => '✨ รู้จักเราเพิ่ม', 'payload' => 'MENU_ABOUT_US'],
            ]);

            Log::info('👥 Referral pitch (non-member)', ['user_id' => $senderId]);

            return;
        }

        // ✅ เป็นสมาชิกแล้ว — ส่ง referral link
        $this->processConversationalMessage($senderId, 'แชร์');

        Log::info('👥 Referral link sent (member)', ['user_id' => $senderId]);
    }

    /**
     * Helper: wrap buttons array → FB Button Template payload + ส่ง
     */
    protected function sendButtons(string $userId, string $message, array $buttons): bool
    {
        $payload = [
            'attachment' => [
                'type' => 'template',
                'payload' => [
                    'template_type' => 'button',
                    'text' => mb_substr($message, 0, 640), // FB limit 640 chars
                    'buttons' => array_slice($buttons, 0, 3), // FB limit 3 buttons
                ],
            ],
        ];

        return $this->facebookService->sendButtonTemplate($userId, $payload);
    }

    /**
     * 💗 จัดการเมื่อลูกค้า react ข้อความ (❤️/👍/😆/😮/😢/😡)
     *
     * ปิดเสียงทั้งหมดตั้งแต่ 2026-05-01 (เหตุผลในตัวเมธอด)
     * ℹ️ (2026-09-27) ข้อมูลเดิมที่ว่า "FB ไม่รองรับ react กลับ" ล้าสมัยแล้ว — Meta เปิด
     *    `sender_action: react` ตั้งแต่ 2025-12-02 · ฝั่งแม่หมอกดหัวใจให้ข้อความลูกค้าอยู่ที่
     *    FortuneGestureSender::reactToInbound() (เรียกใน processMessage)
     */
    protected function handleMessageReaction(array $messaging): void
    {
        // 🧹 (2026-05-01) Mute reactions ทุกกรณี — ไม่ตอบ emoji
        //    เหตุผล: reactions ไม่ใช่ข้อความที่ต้อง engage; การตอบทำให้ลูกค้ารำคาญ
        //    + ยังเสี่ยงโดน FB rate limit ถ้า user รัวกด
        $senderId = $messaging['sender']['id'] ?? null;
        $reaction = $messaging['reaction']['reaction'] ?? null;
        $action = $messaging['reaction']['action'] ?? null;

        if ($senderId && $reaction) {
            Log::debug('💗 FB Reaction: silenced (no auto-reply)', [
                'user_id' => $senderId,
                'reaction' => $reaction,
                'action' => $action,
            ]);
        }
        // ไม่ตอบกลับใดๆ
    }

    /**
     * จัดการเมื่อผู้ใช้กดปุ่ม "Get Started" (เริ่มต้นใช้งาน)
     *
     * ส่ง Rich Welcome Template พร้อมปุ่มดูดวง + เพิ่มเพื่อน LINE
     *
     * @param  string  $senderId  Facebook User ID
     */
    protected function handleGetStarted(string $senderId): void
    {
        // 🌐 (2026-11-03) FB web-only — ต้อนรับด้วยกล่องห้องแม่หมอทันที (แตะเดียว)
        //    ไม่มีแบนเนอร์ (อาจมีราคา) / ไม่มีข้อความ 'พิมพ์ ดูดวง'
        //    ปกติด่านปุ่ม (fbWebOnlyButtonGate) รับ GET_STARTED ไปก่อนแล้ว — ตรงนี้กันพลาดชั้นที่สอง
        if ($this->isFbWebOnlyCustomer($senderId)) {
            Cache::forget("fb_user_unreachable:{$senderId}:".now()->format('Y-m-d'));
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'get_started');

            return;
        }

        try {
            // ส่ง typing indicator
            $this->facebookService->sendTypingIndicator($senderId);

            // ดึง user profile พร้อม fallback
            $userProfile = $this->facebookService->getUserProfile($senderId);
            $userName = (is_array($userProfile) && ! empty($userProfile['name'])) ? $userProfile['name'] : 'คุณ';

            Log::info('🎉 New user started conversation', [
                'sender_id' => $senderId,
                'user_name' => $userName,
            ]);

            // 🔓 (2026-05-07 review fix) GET_STARTED = user just clicked = 24hr window OPEN
            //   เคลียร์ per-user 551 unreachable cache เพื่อกัน leak จาก reaction/comment-time
            $unreachableKey = "fb_user_unreachable:{$senderId}:".now()->format('Y-m-d');
            Cache::forget($unreachableKey);

            // 🖼️ (2026-05-06) ส่ง banner welcome ก่อน (ครั้งแรกที่กด GET_STARTED ก็ควรเห็น)
            //   เดิม: banner ส่งเฉพาะใน processConversationalMessage → คนที่กด GET_STARTED แล้วไม่ทักต่อ ไม่เคยเห็น
            //   👤 (2026-05-14) ส่งเฉพาะลูกค้าใหม่ — pass platform+userId
            // 💬 (2026-06-06) ได้รูปสัปดาห์นี้แล้ว → ส่งข้อความชวนแทนรูป welcome (USER SPEC)
            //   handleGetStarted ส่ง "รูปอย่างเดียว" — ถ้างดรูปต้องมี text แทน ไม่งั้นลูกค้าไม่ได้อะไร
            $inviteMessage = \App\Models\FortuneInviteMessage::resolveFor($senderId, 'facebook', 'welcome');
            if ($inviteMessage) {
                // 🔘 แนบ 3 ปุ่ม: ดูดวงเลย / พัก 7 วัน / ไม่ต้องส่งอีก
                $this->facebookService->sendQuickReplies(
                    $senderId,
                    // 🔗 (2026-07-28) ส่ง psid ด้วย — ข้อความชุด transfer ใช้ {{web_link}} ที่สร้างต่อคน
                    $inviteMessage->render($userName, $senderId, 'facebook'),
                    \App\Models\FortuneInviteMessage::quickReplies(),
                    ['messaging_type' => 'RESPONSE']
                );
                $inviteMessage->recordSend();
            } elseif ($this->bannerService) {
                $welcomeImgSent = $this->bannerService->sendBannerOnce(
                    $senderId,
                    fn ($url) => $this->facebookService->sendImage($senderId, $url),
                    'welcome',
                    24,
                    'facebook'
                );
                if ($welcomeImgSent) {
                    \App\Models\FortuneUserCredit::markImageSent($senderId, 'facebook');
                }
            }

            // ปิด typing indicator
            $this->facebookService->sendTypingIndicator($senderId, false);

            // 🎯 (2026-05-08) UX cleanup — banner image อย่างเดียว ไม่ส่ง welcome rich card
            //   user feedback: "กล่องชักชวนมันเยอะไปตาลาย เอาแค่รูป อย่างเดียวก่อน"
            //   เดิม: banner image + welcome rich card + 3 ปุ่ม + quick replies (ตาลาย)
            //   ใหม่: banner image อย่างเดียว — รอลูกค้าทักมา → AI chat ตอบเป็นกันเอง
            //   ❗ ลบ buildWelcomeTemplate / sendTemplateWithQuickReplies
            //   ❗ ลบ buildWelcomeMessage / sendQuickReplies
            //
            // ✅ FB 24hr messaging window เปิดอยู่แล้วจาก banner image (เป็น message เหมือนกัน)
            // ✅ ลูกค้าพิมพ์ทักมา → processConversationalMessage → AI chat ตอบเป็นกันเอง
            //    + เนียนชวนดูดวง (ผ่าน chat_system_prompt) เมื่อบริบทเหมาะ

            // 🚫 (2026-05-08) Group invite ลบออกจาก get_started — user feedback "ส่งทำไม ไม่มีประโยชน์"
            //   (2026-09-01: ลบ maybeInviteToGroup ทิ้งแล้ว — ถ้าจะฟื้น ดู sendGroupInvitePrompt ใน service)

        } catch (\Exception $e) {
            Log::error('Get Started Error: '.$e->getMessage(), [
                'sender_id' => $senderId,
            ]);

            $this->facebookService->sendTypingIndicator($senderId, false);
            $this->facebookService->sendMessage(
                $senderId,
                "🔮 ยินดีต้อนรับค่ะ!\n\nพิมพ์ 'ดูดวง' เพื่อเริ่มต้นดูดวงได้เลยนะคะ ✨"
            );
        }
    }

    // 🗑️ (2026-09-01) ลบ dead code: maybeInviteToGroup (call เดียวถูก comment out ตั้งแต่ 2026-05-08)
    //   และ buildWelcomeMessage (call ถูกลบตั้งแต่ 2026-05-08 เหลือแต่ body) — audit 2026-09-01

    /**
     * ประมวลผลข้อความแบบ Conversational ผ่าน FortuneChannelManager
     *
     * ใช้ตรรกะเดียวกับ LINE Bot:
     * - keyword matching → state machine → AI fallback
     * - Rich Message Templates (Button/Generic แทน Flex)
     * - Quick Replies อัตโนมัติตาม action
     * - LINE invite + affiliate share
     *
     * Flow:
     * 1. ดูดวงพื้นฐานฟรี (ดึงโปรไฟล์ทำนายเบื้องต้น)
     * 2. เสนอดูดวงละเอียด (ราคาดึงจาก admin settings) ถามวันเกิด + 1 คำถาม + ตั้งจิตเลือกไพ่
     * 3. สร้างบิล + unique amount + แสดงบัญชีธนาคาร
     * 4. SMS match → ส่งคำทำนายละเอียดผ่าน Messenger
     *
     * ⚠️ ไม่แตะ SMS Payment / UniquePaymentAmount / confirmPayment()
     *
     * @param  string  $senderId  Facebook User ID
     * @param  string  $messageText  ข้อความที่ส่งมา
     */
    protected function processConversationalMessage(string $senderId, string $messageText): void
    {
        try {
            // 🔓 (2026-05-07 review fix) เคลียร์ per-user 551 unreachable cache
            //   เหตุผล: ถ้า user ทักเพจ → 24hr window เปิดใหม่ → ส่ง DM/banner ได้แน่นอน
            //   เดิม: cache ที่ตั้งจาก reaction/comment-time 551 จะ leak มา block welcome banner
            //   ใหม่: ทุกครั้งที่ webhook รับ message → clear cache (proves user reachable)
            $unreachableKey = "fb_user_unreachable:{$senderId}:".now()->format('Y-m-d');
            Cache::forget($unreachableKey);

            // ตรวจสอบว่า channelManager พร้อมใช้งาน (fallback ไป conversationService ถ้าไม่มี)
            if (! $this->channelManager && ! $this->conversationService) {
                Log::error('ChannelManager และ ConversationService ไม่พร้อม');
                $this->facebookService->sendMessage(
                    $senderId,
                    "🔮 สวัสดีค่ะ\n\nระบบกำลังเตรียมพร้อมอยู่ค่ะ กรุณาลองพิมพ์มาใหม่ในอีกสักครู่นะคะ 🙏✨"
                );

                return;
            }

            // ส่ง typing indicator
            $this->facebookService->sendTypingIndicator($senderId);

            // ดึง user profile พร้อม fallback กรณี API ล้มเหลว
            // 🎯 Phase E — ถ้า API ล้มเหลว ใช้ชื่อที่บันทึกไว้ใน FortuneUserCredit (แทน "คุณ" hardcode)
            //    กัน "สวัสดี คุณคุณ" จากการพิมพ์ซ้ำของ prefix
            $userProfile = $this->facebookService->getUserProfile($senderId);
            if (! is_array($userProfile) || empty($userProfile['name']) || $userProfile['name'] === 'คุณ') {
                $savedName = FortuneUserCredit::findByUser($senderId, 'facebook')?->facebook_user_name;

                // 🛠️ (2026-05-01) ห้ามใช้ '' เป็น fallback — กัน DB save empty string
                //    ChannelManager::resolveUserName() จะ scan historical readings ต่อให้
                //    เป็น 'คุณ' (treated as not-human-like ใน isHumanLikeName)
                $userProfile = [
                    'name' => ($savedName && $savedName !== 'คุณ' && $savedName !== '')
                        ? $savedName
                        : 'คุณ',
                    'id' => $senderId,
                ];
                Log::info('Facebook: ดึงโปรไฟล์ไม่สำเร็จ ใช้ชื่อที่บันทึกไว้/fallback "คุณ"', [
                    'sender_id' => $senderId,
                    'used_saved_name' => ! empty($savedName) && $savedName !== 'คุณ',
                ]);
            }

            // 🖼️ ส่งแบนเนอร์ welcome (ครั้งเดียวต่อ user/24 ชม.)
            // ส่งก่อน processMessage เพื่อให้ภาพมาก่อนข้อความตอบ
            // 👤 (2026-05-14) ส่งเฉพาะลูกค้าใหม่ — ลูกค้าเก่าได้ text ตรง (ไม่ส่งรูป)
            //
            // 🚨 (2026-05-17) Skip banner ระหว่าง active flow (กันแทรกกลาง payment/reading)
            //   user report: ลูกค้ากรอก "39.54ค่ะ" แจ้งยอดจ่าย → ระบบส่ง welcome banner ซ้อน
            //   เคสที่ครอบคลุม:
            //     - PENDING_PAYMENT / AWAITING_PAYMENT_METHOD / CELTIC_PENDING_PAYMENT (รอจ่าย)
            //     - COLLECTING_BIRTHDATE / QUESTIONS / TAROT (อยู่กลาง flow)
            //     - CELTIC_PICKING / GENERATING / QA_PROMPT (จ่ายแล้ว ต่อ flow)
            //     - paid + pendingDelivery (รอคำทำนาย)
            $hasActiveFlow = FortuneReading::where('facebook_user_id', $senderId)
                ->where(function ($q) {
                    $q->whereIn('conversation_status', FortuneReading::ACTIVE_READING_STATUSES)
                        ->orWhere(function ($sub) {
                            $sub->where('is_paid', true)
                                ->where('conversation_status', FortuneReading::STATUS_COMPLETED)
                                ->whereNotNull('deep_response')
                                ->where('deep_response', '!=', '');
                        });
                })
                ->where('created_at', '>=', now()->subHours(24))
                ->exists();

            // 💬 (2026-06-06) งดรูป welcome ถ้าได้รูปสัปดาห์นี้แล้ว — คำตอบสนทนายังส่งผ่าน processMessage ปกติ
            if (! $hasActiveFlow && $this->bannerService
                && ! \App\Models\FortuneInviteMessage::shouldSuppressImage($senderId, 'facebook')) {
                $welcomeImgSent = $this->bannerService->sendBannerOnce(
                    $senderId,
                    fn ($url) => $this->facebookService->sendImage($senderId, $url),
                    'welcome',
                    24,
                    'facebook'
                );
                if ($welcomeImgSent) {
                    \App\Models\FortuneUserCredit::markImageSent($senderId, 'facebook');
                }
            } elseif ($hasActiveFlow) {
                Log::debug('FB: skip welcome banner — มี active flow', [
                    'sender_id' => $senderId,
                ]);
            }

            // ✅ ใช้ FortuneChannelManager เพื่อ routing + Rich Message response
            // ChannelManager จะเรียก conversationService->processMessage() ภายใน
            // แล้วส่ง Rich Message (Button/Generic Template) ตอบกลับอัตโนมัติ
            if ($this->channelManager) {
                // 🎯 (2026-09-01) ส่งธง explicit action (ปุ่ม/quick reply) — parity กับ LINE
                //   ให้ด่าน takeover ใน ChannelManager bypass ปุ่มได้ตาม spec "postback bypass เสมอ"
                $extra = [];
                if ($this->explicitActionEvent) {
                    $extra['is_explicit_action'] = true;
                    $this->explicitActionEvent = false; // one-shot — กันรั่วไป event ถัดไป
                }

                $result = $this->channelManager->processMessage(
                    FortuneChannelManager::PLATFORM_FACEBOOK,
                    $senderId,
                    $messageText,
                    $userProfile,
                    $extra
                );

                // ปิด typing indicator
                $this->facebookService->sendTypingIndicator($senderId, false);

                Log::info('Conversational Fortune (via ChannelManager): ประมวลผลสำเร็จ', [
                    'facebook_user_id' => $senderId,
                    'action' => $result['action'] ?? 'unknown',
                    'reading_id' => ($result['reading'] ?? null)?->id,
                ]);

                return;
            }

            // 🔄 Fallback: ใช้ conversationService โดยตรง (กรณี channelManager พัง)
            Log::warning('Facebook: ChannelManager ไม่พร้อม ใช้ fallback conversationService', [
                'sender_id' => $senderId,
            ]);

            // ✅ ต้องตั้ง platform ก่อน processMessage เพื่อให้ saveQuestionForAdmin() เก็บค่าถูก
            $this->conversationService->setPlatform('facebook');

            $result = $this->conversationService->processMessage($senderId, $messageText, $userProfile);

            // ปิด typing indicator
            $this->facebookService->sendTypingIndicator($senderId, false);

            // Fallback: ส่งภาพ Birth Chart ก่อนข้อความทำนาย (ถ้ามี)
            $chartUrl = $result['chart_image_url'] ?? null;
            if ($chartUrl) {
                try {
                    $this->facebookService->sendImage($senderId, $chartUrl);
                    usleep(500000);
                } catch (\Exception $imgErr) {
                    Log::warning('Fortune: Failed to send chart image', [
                        'error' => $imgErr->getMessage(),
                        'chart_url' => $chartUrl,
                    ]);
                }
            }

            // Fallback: ส่งข้อความกลับ
            $message = $result['message'] ?? '';
            if (! empty($message)) {
                $this->sendLongMessage($senderId, $message);
            }

            // Fallback: ส่งภาพ QR Code ชำระเงิน (ถ้ามี)
            $paymentQrUrl = $result['payment_qr_url'] ?? null;
            if ($paymentQrUrl) {
                try {
                    usleep(300000);
                    $this->facebookService->sendImage($senderId, $paymentQrUrl);
                } catch (\Exception $qrErr) {
                    Log::warning('Fortune: ส่งภาพ QR Code ไม่สำเร็จ', [
                        'error' => $qrErr->getMessage(),
                    ]);
                }
            }

            // Fallback: ส่ง Quick Replies
            // 🎯 Phase A.2 (FB) — เพิ่ม escape-hatch buttons ให้ state ที่ user มักติด
            //   - awaiting_question: เลือกหัวข้อ / ยกเลิก
            //   - waiting_payment / pending_payment: ยกเลิกบิล / วิธีใช้งาน
            //   🔒 (2026-09-16 FTU-260916-C5482) ถอด invalid_birthdate / collecting_birthdate ออก
            //     ถึงขั้นขอวันเกิด = ลูกค้าจ่ายแล้ว — ปุ่ม "ยกเลิก" ตรงนี้ = ทางปิดบิลที่จ่ายแล้ว
            $actionsWithQuickReplies = [
                'awaiting_confirmation', 'basic_done', 'check_remaining',
                'collecting_questions', 'need_more_questions', 'retry_question',
                'awaiting_question',
                'pending_payment', 'waiting_payment', 'waiting_payment_reply',
                'ai_limit', 'declined', 'payment_expired', 'completed',
                'view_reading_basic', 'view_reading_deep', 'view_reading_processing', 'view_reading_empty',
                // 🎯 Phase C — ตรวจพบวันเกิดจากข้อความแรก
                'birthdate_detected',
                // 🎯 Phase D — AI + pool fail หมด → ชี้ปุ่ม ดูดวงละเอียด ให้ลูกค้า
                'welcome_guide_button',
            ];
            if (! empty($result['show_quick_replies']) || in_array($result['action'] ?? '', $actionsWithQuickReplies)) {
                $this->sendConversationQuickReplies($senderId, $result['action']);
            }

            Log::info('Conversational Fortune (fallback): ประมวลผลสำเร็จ', [
                'facebook_user_id' => $senderId,
                'action' => $result['action'],
                'reading_id' => $result['reading']?->id,
            ]);

        } catch (\Exception $e) {
            Log::error('Conversational Fortune Error: '.$e->getMessage(), [
                'facebook_user_id' => $senderId,
                'message' => $messageText,
                'error_class' => get_class($e),
                'trace' => mb_substr($e->getTraceAsString(), 0, 1000),
            ]);

            try {
                $this->facebookService->sendTypingIndicator($senderId, false);
            } catch (\Exception $ignored) {
            }

            // ส่งข้อความที่เป็นมิตรกับผู้ใช้ แทนที่จะบอกว่า "ผิดพลาด"
            try {
                // ตัด "เช็คสิทธิ์ฟรี" ออกถ้า admin ปิดบริการฟรี
                $freeEnabled = $this->settings->isFreeReadingEnabled();
                $checkHint = $freeEnabled
                    ? "💡 ลองพิมพ์ 'เช็คสิทธิ์' เพื่อดูสิทธิ์ดูดวงฟรี\n"
                    : '';
                $this->facebookService->sendMessage(
                    $senderId,
                    "🔮 สวัสดีค่ะ\n\n".
                    "ตอนนี้ระบบกำลังปรับปรุงชั่วคราวค่ะ\n".
                    "กรุณาลองพิมพ์มาใหม่อีกครั้งนะคะ 🙏\n\n".
                    $checkHint.
                    'หรือพิมพ์คำถามใหม่ได้เลยค่ะ ✨'
                );
            } catch (\Exception $sendError) {
                Log::error('ส่งข้อความ error response ไม่สำเร็จ: '.$sendError->getMessage());
            }
        }
    }

    /**
     * ส่งข้อความยาวโดยแบ่งเป็นหลายข้อความ
     */
    protected function sendLongMessage(string $senderId, string $message): void
    {
        // Facebook Messenger รองรับข้อความยาวสูงสุด 2000 ตัวอักษร
        $maxLength = 1800;

        if (mb_strlen($message) <= $maxLength) {
            $result = $this->facebookService->sendMessage($senderId, $message);
            if (! $result) {
                Log::error('❌ sendLongMessage: ส่งข้อความล้มเหลว', [
                    'recipient' => $senderId,
                    'message_length' => mb_strlen($message),
                ]);
            }

            return;
        }

        // แบ่งข้อความตาม paragraph หรือ ═══
        $parts = preg_split('/(?=═══════════════════════)/', $message);

        $currentMessage = '';
        $chunkIndex = 0;
        foreach ($parts as $part) {
            if (mb_strlen($currentMessage.$part) > $maxLength && ! empty($currentMessage)) {
                $chunkResult = $this->facebookService->sendMessage($senderId, trim($currentMessage));
                if (! $chunkResult) {
                    Log::error('❌ sendLongMessage: ส่งข้อความส่วนที่ '.($chunkIndex + 1).' ล้มเหลว', [
                        'recipient' => $senderId,
                        'chunk_length' => mb_strlen($currentMessage),
                    ]);
                }
                $chunkIndex++;
                usleep(300000); // รอ 300ms ระหว่างข้อความ
                $currentMessage = $part;
            } else {
                $currentMessage .= $part;
            }
        }

        if (! empty($currentMessage)) {
            $chunkResult = $this->facebookService->sendMessage($senderId, trim($currentMessage));
            if (! $chunkResult) {
                Log::error('❌ sendLongMessage: ส่งข้อความส่วนสุดท้ายล้มเหลว', [
                    'recipient' => $senderId,
                    'chunk_length' => mb_strlen($currentMessage),
                ]);
            }
        }
    }

    /**
     * ส่ง Quick Replies ตาม action
     *
     * ถ้า user มีบิลดูดวงที่ชำระเงินแล้ววันนี้ → แสดงปุ่ม "📜 คำทำนายล่าสุด" เพิ่ม
     */
    protected function sendConversationQuickReplies(string $senderId, string $action): void
    {
        $quickReplies = match ($action) {
            'awaiting_confirmation' => [
                ['content_type' => 'text', 'title' => '💕 ความรัก', 'payload' => 'FORTUNE_LOVE'],
                ['content_type' => 'text', 'title' => '💼 การงาน', 'payload' => 'FORTUNE_WORK'],
                ['content_type' => 'text', 'title' => '💰 การเงิน', 'payload' => 'FORTUNE_MONEY'],
                ['content_type' => 'text', 'title' => '🏥 สุขภาพ', 'payload' => 'FORTUNE_HEALTH'],
                ['content_type' => 'text', 'title' => '🔮 ดูดวงรวม', 'payload' => 'FORTUNE_OVERVIEW'],
            ],
            // 🎯 Phase E — เอาปุ่ม "เช็คสิทธิ์" ออก (ซ้ำซ้อน)
            'basic_done' => [
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'DEEP_READING_ACCEPT'],
                ['content_type' => 'text', 'title' => '❌ ไม่ต้องค่ะ', 'payload' => 'DEEP_READING_NO'],
                ['content_type' => 'text', 'title' => '💕 ถามเรื่องรัก', 'payload' => 'FORTUNE_LOVE'],
                ['content_type' => 'text', 'title' => '💼 ถามเรื่องงาน', 'payload' => 'FORTUNE_WORK'],
            ],
            'check_remaining' => [
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_BASIC'],
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_DEEP'],
            ],
            'collecting_questions', 'need_more_questions', 'retry_question' => [
                ['content_type' => 'text', 'title' => '💕 ความรัก', 'payload' => 'QUESTION_LOVE'],
                ['content_type' => 'text', 'title' => '💼 การงาน', 'payload' => 'QUESTION_WORK'],
                ['content_type' => 'text', 'title' => '💰 การเงิน', 'payload' => 'QUESTION_MONEY'],
                ['content_type' => 'text', 'title' => '🏥 สุขภาพ', 'payload' => 'QUESTION_HEALTH'],
                ['content_type' => 'text', 'title' => '✏️ พิมพ์เอง', 'payload' => 'QUESTION_CUSTOM'],
            ],
            'ai_limit', 'payment_expired' => [
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_DEEP'],
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_BASIC'],
            ],
            // 🎯 Phase E — เอาปุ่ม "เช็คสิทธิ์" ออก (ซ้ำซ้อน)
            'declined', 'completed' => [
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_BASIC'],
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_DEEP'],
            ],
            'view_reading_basic', 'view_reading_deep', 'view_reading_processing', 'view_reading_empty' => [
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_BASIC'],
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_DEEP'],
            ],
            // 🔒 (2026-09-16 FTU-260916-C5482) ขั้นวันเกิด (จ่ายแล้ว) ไม่มีปุ่ม "ยกเลิก" อีกต่อไป
            'awaiting_question' => [
                ['content_type' => 'text', 'title' => '💕 ความรัก', 'payload' => 'QUESTION_LOVE'],
                ['content_type' => 'text', 'title' => '💼 การงาน', 'payload' => 'QUESTION_WORK'],
                ['content_type' => 'text', 'title' => '💰 การเงิน', 'payload' => 'QUESTION_MONEY'],
                ['content_type' => 'text', 'title' => '🏥 สุขภาพ', 'payload' => 'QUESTION_HEALTH'],
                ['content_type' => 'text', 'title' => '❌ ยกเลิก', 'payload' => 'CANCEL'],
            ],
            // 🎯 Phase E — เอาปุ่ม "วิธีใช้งาน" ออก
            'pending_payment', 'waiting_payment', 'waiting_payment_reply' => [
                ['content_type' => 'text', 'title' => '❌ ยกเลิกบิล', 'payload' => 'CANCEL_PAYMENT'],
            ],
            // 🎯 Phase C — ลูกค้าพิมพ์วันเกิดมาก่อน → ถาม "ดูดวงเชิงลึกไหม?"
            'birthdate_detected' => [
                ['content_type' => 'text', 'title' => '💎 ดูดวงเชิงลึก', 'payload' => 'DEEP_WITH_BIRTHDATE'],
                ['content_type' => 'text', 'title' => '🔮 ดูดวงฟรีก่อน', 'payload' => 'FORTUNE_OVERVIEW'],
                ['content_type' => 'text', 'title' => '❌ ยังไม่ก่อน', 'payload' => 'CANCEL'],
            ],
            // 🎯 Phase D — welcome guide (แสดงตอน AI fail / ข้อความไม่ match intent ใด)
            //   ชี้ปุ่มชัดเจน — ผู้สูงวัยไม่ต้องเดาว่าต้อง "พิมพ์" อะไร
            // 🎯 Phase E — เอาปุ่ม "วิธีใช้งาน" ออก (ซ้ำซ้อนกับ AI chat)
            'welcome_guide_button' => [
                ['content_type' => 'text', 'title' => '🔮 ดูดวง', 'payload' => 'DEEP_READING_ACCEPT'],
                ['content_type' => 'text', 'title' => '🔮 ดูดวงฟรี', 'payload' => 'FORTUNE_OVERVIEW'],
            ],
            default => null,
        };

        // 🎯 Phase C — กรองปุ่มตามสถานะระบบ (ปิด free / deep)
        //   ถ้าปิดระบบฟรี → ซ่อนปุ่มที่พึ่งระบบฟรี
        //   ถ้าปิดระบบเชิงลึก → ซ่อนปุ่มที่พึ่ง deep reading
        if ($quickReplies) {
            $freeEnabled = $this->settings->isFreeReadingEnabled();
            $deepEnabled = $this->settings->isDeepReadingEnabled();

            // Payload ที่ต้องมี free เปิดอยู่
            $freeOnlyPayloads = [
                'FORTUNE_OVERVIEW', 'FORTUNE_LOVE', 'FORTUNE_WORK',
                'FORTUNE_MONEY', 'FORTUNE_HEALTH', 'CHECK_REMAINING',
            ];
            // Payload ที่ต้องมี deep เปิดอยู่
            $deepOnlyPayloads = [
                'DEEP_READING_ACCEPT', 'DEEP_WITH_BIRTHDATE',
                'FORTUNE_BASIC', 'FORTUNE_DEEP',
            ];

            $quickReplies = array_values(array_filter($quickReplies, function ($btn) use ($freeEnabled, $deepEnabled, $freeOnlyPayloads, $deepOnlyPayloads) {
                $payload = $btn['payload'] ?? '';
                if (! $freeEnabled && in_array($payload, $freeOnlyPayloads, true)) {
                    return false;
                }
                if (! $deepEnabled && in_array($payload, $deepOnlyPayloads, true)) {
                    return false;
                }

                return true;
            }));

            // หลังกรอง ถ้าไม่เหลือปุ่มอะไร → ไม่ส่ง quick replies
            if (empty($quickReplies)) {
                $quickReplies = null;
            }
        }

        // เพิ่มปุ่ม "📜 คำทำนายล่าสุด" ถ้า user มีบิลที่จ่ายวันนี้
        // แสดงเฉพาะ actions ที่ไม่ได้อยู่กลาง flow (ไม่ใส่ตอนเก็บคำถาม/รอชำระ)
        if ($quickReplies) {
            $showViewLastButton = in_array($action, [
                'awaiting_confirmation', 'basic_done', 'check_remaining',
                'ai_limit', 'payment_expired', 'declined', 'completed',
                'view_reading_basic', 'view_reading_deep', 'view_reading_processing',
                'view_reading_empty',
            ]);

            if ($showViewLastButton && $this->hasTodayPaidReading($senderId)) {
                // Facebook Quick Replies รองรับสูงสุด 13 ปุ่ม — ต่อท้ายได้เลย
                $quickReplies[] = ['content_type' => 'text', 'title' => '📜 คำทำนายล่าสุด', 'payload' => 'VIEW_LAST_READING'];
            }
        }

        if ($quickReplies) {
            // ส่ง Quick Replies แยก
            usleep(500000); // รอ 500ms
            $this->facebookService->sendQuickReplies(
                $senderId,
                'เลือกได้เลยค่ะ 👇',
                $quickReplies
            );
        }
    }

    /**
     * ตรวจสอบว่า user มีบิลดูดวงที่ชำระเงินแล้ววันนี้หรือไม่
     *
     * ใช้สำหรับแสดง/ซ่อนปุ่ม "📜 คำทำนายล่าสุด"
     */
    protected function hasTodayPaidReading(string $facebookUserId): bool
    {
        return FortuneReading::where('facebook_user_id', $facebookUserId)
            ->where('is_paid', true)
            ->whereDate('paid_at', today())
            ->exists();
    }

    /**
     * ทำนายดวง (รองรับพื้นฐานและเชิงลึก)
     *
     * เมื่อ queue driver ไม่ใช่ 'sync' จะ dispatch job แบบ async
     * เพื่อไม่ให้ webhook response ช้า (Facebook timeout 20 วินาที)
     * ถ้าเป็น 'sync' จะประมวลผลแบบ inline ทันที
     *
     * @param  array  $data  ข้อมูลจาก Facebook
     * @param  array  $questions  คำถามที่แยกแล้ว
     * @param  bool  $isComment  เป็นคอมเมนต์หรือ direct message
     * @param  bool  $isDeep  เป็นคำทำนายเชิงลึกหรือไม่
     * @param  string|null  $userImageUrl  URL รูปที่ผู้ใช้ส่งมา
     * @param  string|null  $birthDate  วันเกิดรูปแบบ Y-m-d
     */
    protected function processFortuneTelling(
        array $data,
        array $questions,
        bool $isComment,
        bool $isDeep = false,
        ?string $userImageUrl = null,
        ?string $birthDate = null
    ): void {
        $fromId = $isComment ? ($data['from']['id'] ?? null) : ($data['sender']['id'] ?? null);
        $fromName = $isComment ? ($data['from']['name'] ?? null) : null;

        if (empty($fromId)) {
            return;
        }

        // 🌐 (2026-11-03) FB web-only — ห้ามทำนายบน FB ทุกเส้น (กันพลาดชั้นสุดท้ายก่อน dispatch)
        if ($this->isFbWebOnlyCustomer((string) $fromId)) {
            Log::warning('🌐 FB web-only: processFortuneTelling ถูกเรียกใต้ web-only → ไม่ dispatch', [
                'facebook_user_id' => $fromId,
                'is_comment' => $isComment,
            ]);

            return;
        }

        // เตรียมข้อมูลสำหรับ job
        $jobData = [
            'facebook_user_id' => $fromId,
            'facebook_user_name' => $fromName,
            'questions' => $questions,
            'is_comment' => $isComment,
            'is_deep' => $isDeep,
            'is_paid' => false,
            'amount_paid' => 0,
            'user_image_url' => $userImageUrl,
            'birth_date' => $birthDate,
            'comment_id' => $isComment ? ($data['comment_id'] ?? null) : null,
            'post_id' => $isComment ? ($data['post_id'] ?? null) : null,
            'reply_type' => $isComment ? 'comment' : 'message',
        ];

        // ใช้ queue แบบ async เมื่อมี queue driver ที่รองรับ
        // เพื่อ return 200 ให้ Facebook ทันเวลา (Facebook timeout 20 วินาที)
        $queueDriver = config('queue.default', 'sync');

        if ($queueDriver !== 'sync') {
            // Async: dispatch job ให้ queue จัดการ
            ProcessFortuneTelling::dispatch($jobData);

            Log::info('Fortune telling job dispatched (async)', [
                'facebook_user_id' => $fromId,
                'reading_type' => $isDeep ? 'deep' : 'basic',
                'queue_driver' => $queueDriver,
            ]);

            return;
        }

        // Sync fallback: ประมวลผลทันที (สำหรับ dev หรือเมื่อไม่มี queue)
        $this->processFortuneSync($data, $questions, $isComment, $isDeep, $userImageUrl, $fromId, $fromName, $birthDate);
    }

    /**
     * ประมวลผลคำทำนายแบบ synchronous (ใช้เมื่อ queue = sync)
     *
     * @param  array  $data  ข้อมูลจาก Facebook
     * @param  array  $questions  คำถาม
     * @param  bool  $isComment  เป็นคอมเมนต์
     * @param  bool  $isDeep  เป็นเชิงลึก
     * @param  string|null  $userImageUrl  รูปจากผู้ใช้
     * @param  string  $fromId  Facebook User ID
     * @param  string|null  $fromName  ชื่อผู้ใช้
     * @param  string|null  $birthDate  วันเกิดรูปแบบ Y-m-d
     */
    protected function processFortuneSync(
        array $data,
        array $questions,
        bool $isComment,
        bool $isDeep,
        ?string $userImageUrl,
        string $fromId,
        ?string $fromName,
        ?string $birthDate = null
    ): void {
        // ส่ง typing indicator ขณะ AI กำลังประมวลผล
        if (! $isComment) {
            $this->facebookService->sendTypingIndicator($fromId);
        }

        $userProfile = $this->facebookService->getUserProfile($fromId);
        // ✅ ป้องกัน null userProfile
        if (! is_array($userProfile)) {
            $userProfile = [
                'name' => $fromName ?? 'คุณ',
                'id' => $fromId,
            ];
        }
        // ดึงโพสล่าสุดเฉพาะคำทำนายเชิงลึก
        $userPosts = $isDeep ? $this->facebookService->getUserPosts($fromId, 3) : null;

        try {
            // เลือก prompt template ตามระดับ
            $promptTemplate = $isDeep
                ? $this->settings->getDeepPromptTemplate()
                : $this->settings->getBasicPromptTemplate();

            $readingType = $isDeep ? 'deep' : 'basic';

            // 🪪 (2026-05-24) Tag the AI usage log with customer identity so
            //   warroom /workers can deep-link to /chat?id=fb-{psid}. The
            //   reading_id isn't known yet (created below) — we only carry
            //   fb_user_id + customer_name. A post-create hook backfills
            //   reading_id once we have it.
            $this->aiService->withCustomerContext([
                'fb_user_id' => $fromId,
                'customer_name' => $fromName ?? $userProfile['name'] ?? null,
            ]);

            // 🪪 Capture the timestamp BEFORE the AI call so the post-create
            //   backfill only touches log rows written DURING this handler —
            //   never an earlier reading from the same PSID. Without this,
            //   two fortune requests from the same user within 5min would
            //   collide and the second would steal the first's logs.
            $aiCallStartedAt = now();

            $aiResponse = $this->aiService->generateFortuneTelling(
                $questions,
                $userProfile,
                $userPosts,
                $promptTemplate,
                $readingType,
                $birthDate
            );

            // บันทึกผลลงฐานข้อมูล
            $reading = FortuneReading::create([
                'facebook_user_id' => $fromId,
                'facebook_user_name' => $fromName ?? $userProfile['name'] ?? null,
                'facebook_comment_id' => $isComment ? ($data['comment_id'] ?? null) : null,
                'facebook_post_id' => $isComment ? ($data['post_id'] ?? null) : null,
                'questions' => $questions,
                'ai_response' => $aiResponse['response'],
                'user_profile' => $userProfile,
                'user_posts_context' => $userPosts,
                'birth_date' => $birthDate,
                'ai_provider' => $aiResponse['provider'],
                'ai_model' => $aiResponse['model'],
                'tokens_used' => $aiResponse['tokens_used'],
                'response_type' => ($isComment && $this->settings->respond_in_comment) ? 'comment' : 'private_message',
                'reading_type' => $readingType,
                'user_image_url' => $userImageUrl,
                'is_paid' => false,
            ]);

            // 🪪 (2026-05-24) Backfill reading_id onto the AI usage log row(s)
            //   we just wrote for this customer. Narrowed by
            //     fb_user_id + reading_id IS NULL + created_at >= $aiCallStartedAt
            //   so it never paints over another reading for the same PSID
            //   (rapid-fire fortunes within minutes). Safe to no-op if
            //   columns aren't yet migrated.
            \App\Models\AiApiKeyUsageLog::backfillReadingId($fromId, $reading->id, $aiCallStartedAt);

            // ปิด typing indicator
            if (! $isComment) {
                $this->facebookService->sendTypingIndicator($fromId, false);
            }

            // ส่งคำทำนายกลับ (รองรับรูปภาพ + message splitting)
            if ($this->facebookService->sendFortuneTelling($reading, $aiResponse['response'])) {
                $reading->markAsResponded();
            }

            // หลังส่งคำทำนายเชิงลึกฟรี ส่ง quick replies แนะนำจ่ายเงิน/สมัครสมาชิก
            if ($isDeep && $this->settings->isTryBeforeBuyEnabled() && ! $isComment) {
                $tryBeforeBuyMsg = $this->settings->getTryBeforeBuyMessage();
                $this->facebookService->sendQuickReplies($fromId, $tryBeforeBuyMsg, [
                    ['title' => 'ดูดวงอีกครั้ง', 'payload' => 'FORTUNE_BASIC'],
                    ['title' => 'ดูดวงเชิงลึก', 'payload' => 'FORTUNE_DEEP'],
                    ['title' => 'สมัครสมาชิก', 'payload' => 'SUBSCRIBE'],
                ]);
            }

            Log::info('ทำนายสำเร็จ (sync)', [
                'reading_id' => $reading->id,
                'type' => $readingType,
                'provider' => $aiResponse['provider'],
                'tokens' => $aiResponse['tokens_used'],
            ]);
        } catch (\Exception $e) {
            Log::error('เกิดข้อผิดพลาดในการทำนาย: '.$e->getMessage(), [
                'from_id' => $fromId,
                'is_deep' => $isDeep,
                'trace' => $e->getTraceAsString(),
            ]);

            // ปิด typing indicator
            if (! $isComment) {
                $this->facebookService->sendTypingIndicator($fromId, false);
            }

            try {
                // ตัด "เช็คสิทธิ์ฟรี" ออกถ้า admin ปิดบริการฟรี
                $freeEnabled = $this->settings->isFreeReadingEnabled();
                $checkHint = $freeEnabled
                    ? "💡 พิมพ์ 'เช็คสิทธิ์' เพื่อดูสิทธิ์ดูดวงฟรี\n"
                    : '';
                $this->facebookService->sendMessage(
                    $fromId,
                    "🔮 สวัสดีค่ะ\n\nตอนนี้ระบบกำลังปรับปรุงชั่วคราวค่ะ\nกรุณาลองพิมพ์มาใหม่อีกครั้งนะคะ 🙏\n\n{$checkHint}หรือพิมพ์คำถามใหม่ได้เลยค่ะ ✨"
                );
            } catch (\Exception $sendError) {
                Log::error('ส่งข้อความ error ไม่สำเร็จ: '.$sendError->getMessage());
            }
        }
    }

    // ═══════════════════════════════════════════════════════════════
    // 🌐 (2026-11-03) FB web-only — whitelist ปุ่ม (postback + quick reply)
    // ═══════════════════════════════════════════════════════════════
    //   เจ้าของสั่ง: FB แบนเพจที่มีสลิปในแชท ⇒ ห้ามดูดวง/ห้ามรับเงินใน Messenger
    //   ทุกปุ่มที่ไม่อยู่ใน whitelist (รวมปุ่มเก่าในประวัติแชท + default passthrough)
    //   ต้องได้ "กล่องพาไปห้องแม่หมอ" เท่านั้น — ไม่มีทางถอยกลับไปออกบิล
    //   ธงปิด / ลูกค้า LINE = ไม่แตะอะไรเลย

    /**
     * ปุ่มที่กดได้เสมอใต้ web-only (ไม่เกี่ยวกับเงิน/การทำนาย — design 1.2 ข้อ 5)
     *
     * ⚠️ MENU_ABOUT_US / ICEBREAKER_ABOUT พึ่ง T7 ให้ handleAboutUs เป็นเวอร์ชันไม่มีราคา
     */
    protected const FB_WEB_ONLY_ALWAYS_ALLOWED = [
        'INVITE_SNOOZE_7D', 'INVITE_OPTOUT',
        'LANG_PICKER', 'LANG_TH', 'LANG_LO',
        'FOLLOW_CONFIRMED',
        'MENU_ABOUT_US', 'ICEBREAKER_ABOUT',
    ];

    /**
     * ปุ่มของโฟลที่ "จ่ายเงินแล้ว" — กดได้เฉพาะลูกค้าที่มีของจ่ายแล้วกำลังส่ง (ระดับ A)
     *
     * ลูกค้าที่จ่ายแล้วต้องได้ของจนจบบน FB (เจ้าของสั่ง) — ปุ่มพวกนี้ไม่สร้างบิล
     * ไม่มีของจ่ายแล้ว = ปุ่มเก่าในประวัติแชท → กล่องห้องแม่หมอ
     */
    protected const FB_WEB_ONLY_PAID_FLOW_PAYLOADS = [
        'CELTIC_READY', 'CELTIC_RESET', 'CELTIC_CONTINUE',
        'CELTIC_SUGGQ_1', 'CELTIC_SUGGQ_2',
        'CELTIC_END_ASK', 'CELTIC_END_YES', 'CELTIC_END_NO', 'CELTIC_DONE',
        'CELTIC_VIEW_LIST',
        'CELTIC_VIEW_Q1', 'CELTIC_VIEW_Q2', 'CELTIC_VIEW_Q3', 'CELTIC_VIEW_Q4', 'CELTIC_VIEW_Q5',
        'CELTIC_VIEW_Q6', 'CELTIC_VIEW_Q7', 'CELTIC_VIEW_Q8', 'CELTIC_VIEW_Q9', 'CELTIC_VIEW_Q10',
        'CELTIC_PREDICT_NOW', 'CELTIC_START_Q',
        'READ_PREDICTION', 'VIEW_READING', 'VIEW_LAST_READING', 'VIEW_LATER',
        'BIRTHDATE_CONFIRM_YES', 'BIRTHDATE_CONFIRM_NO',
        'QUESTION_CONFIRM_YES', 'QUESTION_CONFIRM_NO',
        'QUESTION_LOVE', 'QUESTION_WORK', 'QUESTION_MONEY', 'QUESTION_HEALTH', 'QUESTION_CUSTOM',
        'CHECK_STATUS',
    ];

    /**
     * ปุ่มที่พาไปเรื่องราคา/จ่ายเงิน → ใช้ข้อความชนิด price ("รายละเอียดแพ็กเกจอยู่ในห้อง")
     */
    protected const FB_WEB_ONLY_PRICE_PAYLOADS = [
        'SHOW_BANK_ACCOUNT', 'REPORT_PAYMENT', 'FOREIGN_CONFIRM_PAY', 'CANCEL_HELP_TRANSFER',
        'DAILY_VIP_PACKAGES', 'SUBSCRIBE', 'AFFILIATE_RECRUIT_YES',
        'DELIVERY_CONFIRM_YES', 'DELIVERY_CONFIRM_NO', 'PAY_LATER_ACK_YES', 'PAY_LATER_ACK_NO',
        'CARD_CONFIRM_YES', 'CARD_CONFIRM_NO',
    ];

    /** prefix ของปุ่มราคา/จ่ายเงิน */
    protected const FB_WEB_ONLY_PRICE_PREFIXES = ['TIER_', 'PAY_METHOD_', 'STRIPE_'];

    /**
     * 🌐 ลูกค้า FB คนนี้อยู่ใต้ web-only ไหม (ใช้ FortuneBotMode::fbWebOnlyFor จุดเดียว)
     *
     * fail-closed: เช็คพัง → true (controller นี้รับเฉพาะ FB อยู่แล้ว — ห้ามปล่อยไปออกบิล)
     * id ที่ไม่ใช่ FB (LINE/tg) → fbWebOnlyFor คืน false เสมอ
     */
    protected function isFbWebOnlyCustomer(string $senderId): bool
    {
        try {
            return (new \App\Services\Fortune\FortuneBotMode)->fbWebOnlyFor('facebook', $senderId);
        } catch (\Throwable $e) {
            Log::critical('🌐 FB web-only: เช็คธงที่ webhook พัง — ถือว่าเปิด (fail-closed)', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);

            return true;
        }
    }

    /**
     * 🌐 ด่าน whitelist ปุ่มใต้ FB web-only — เรียกที่หัว processPostback / handleQuickReply
     *
     * @param  string  $senderId  PSID ของลูกค้า
     * @param  string  $payload  payload ของปุ่ม (postback / quick reply / ป้ายปุ่มที่พิมพ์เอง)
     * @return bool true = จัดการแล้ว (ส่งกล่องห้องแม่หมอ) ให้ caller return ทันที
     *              false = ปล่อยไปตาม handler เดิม (ธงปิด / ปุ่มใน whitelist)
     */
    protected function fbWebOnlyButtonGate(string $senderId, string $payload): bool
    {
        if (! $this->isFbWebOnlyCustomer($senderId)) {
            return false;
        }

        $kind = $this->fbWebOnlyButtonKind($senderId, $payload);
        if ($kind === null) {
            return false;
        }

        Log::info('🌐 FB web-only: ปุ่มนอก whitelist → กล่องห้องแม่หมอ', [
            'user_id' => $senderId,
            'payload' => mb_substr($payload, 0, 60),
            'kind' => $kind,
        ]);

        $this->sendFbWebHandoff($senderId, $kind, 'button:'.$payload);

        return true;
    }

    /**
     * 🌐 ตัดสินปุ่มหนึ่งใบใต้ web-only
     *
     * @return string|null null = ปล่อยผ่าน (whitelist) / ชนิดข้อความของ WebHandoffCopy = ส่งกล่อง
     */
    protected function fbWebOnlyButtonKind(string $senderId, string $payload): ?string
    {
        $copy = \App\Services\Fortune\WebHandoffCopy::class;

        // ปุ่มห้องแม่หมอ / ทางเดิมที่ "พาไปเว็บ" → ห้องแม่หมอ
        if ($payload === $copy::PAYLOAD_WEB_ROOM_HOWTO) {
            return $copy::KIND_HOWTO;
        }
        if (in_array($payload, [$copy::PAYLOAD_WEB_ROOM, 'INVITE_FREE_WEB', 'TRANSFER_GO', 'TRANSFER_GO_LINE', 'GET_STARTED', 'get_started'], true)) {
            return $copy::KIND_ROOM;
        }

        // 💚 (2026-11-14 เจ้าของสั่ง) ปุ่ม "ดูแบบเดิมทางไลน์" / ปุ่มไลน์เก่า → การ์ดไลน์แม่หมอ
        //    คนไม่คุ้นระบบใหม่ต้องมีทางออก — ส่งไอดีไลน์ทันที (ผ่านกล่อง web-only ให้ egress ยอม)
        if (in_array($payload, [$copy::PAYLOAD_LINE_CLASSIC, 'LINE_ADD_FRIEND', 'LINE_INVITE'], true)) {
            return $copy::KIND_LINE;
        }

        // ทางถอย "ทำไม่เป็น / ขอดูในแชทนี้" → ข้อความช่วยเข้าห้อง (ไม่มีทางถอยแล้ว)
        if (str_starts_with($payload, 'TRANSFER_STAY')) {
            return $copy::KIND_CANNOT;
        }
        if (str_starts_with($payload, 'TRANSFER_')) {
            return $copy::KIND_ROOM;
        }

        if (in_array($payload, self::FB_WEB_ONLY_ALWAYS_ALLOWED, true)) {
            return null;
        }

        if (in_array($payload, self::FB_WEB_ONLY_PAID_FLOW_PAYLOADS, true)) {
            try {
                if ((new \App\Services\Fortune\FortuneBotMode)->fbLegacyPaidInFlight($senderId)) {
                    return null;
                }
            } catch (\Throwable $e) {
                // fail-closed: เช็คไม่ได้ = ไม่ใช่ legacy → ห้องแม่หมอ
                Log::critical('🌐 FB web-only: เช็ค legacy-paid ที่ปุ่มพัง → ห้องแม่หมอ', [
                    'user_id' => $senderId,
                    'error' => $e->getMessage(),
                ]);
            }

            return $copy::KIND_READING;
        }

        if (in_array($payload, self::FB_WEB_ONLY_PRICE_PAYLOADS, true)) {
            return $copy::KIND_PRICE;
        }
        foreach (self::FB_WEB_ONLY_PRICE_PREFIXES as $prefix) {
            if (str_starts_with($payload, $prefix)) {
                return $copy::KIND_PRICE;
            }
        }

        // 🔐 (รีวิว) payload ที่เป็น "ข้อความพิมพ์" (ภาษาไทย/มีช่องว่าง เช่นชิป PDPA "ยืนยันลบข้อมูลถาวร")
        //    ไม่ใช่รหัสปุ่ม → ปล่อยให้ handler เดิมจัดการเป็นข้อความ (ไปเจอด่าน web-only ใน processMessage ต่อ)
        //    เดิมกลืนเป็นกล่องห้องแม่หมอ = ลูกค้าใช้สิทธิ์ PDPA บน FB ไม่ได้ (design 1.2 ข้อ 5)
        //    รหัสปุ่มราคา/จ่ายเงินถูกตัดสินไปแล้วข้างบน — ทางนี้ไม่เปิดช่องขาย
        if (preg_match('/^[\x21-\x7E]+$/', $payload) !== 1) {
            return null;
        }

        // ที่เหลือทั้งหมด (MENU_*, DAILY_*, FORTUNE_*, CANCEL_*, default passthrough ...) → ห้องแม่หมอ
        return $copy::KIND_READING;
    }

    /**
     * 🌐 ส่งกล่องห้องแม่หมอ (sendWebHandoff ของ T3) — ไม่มีทางถอยไปออกบิลเด็ดขาด
     *
     * sendWebHandoff ส่งเอง (deliver=true) และ fail-closed ในตัวอยู่แล้ว
     * ชั้นนี้กันเคส conversationService ไม่พร้อม/throw → ส่งข้อความ fail-closed + ปุ่ม WEB_ROOM
     */
    protected function sendFbWebHandoff(string $senderId, string $kind, string $source): void
    {
        try {
            $result = $this->conversationService?->sendWebHandoff($senderId, null, [
                'kind' => $kind,
                'source' => mb_substr($source, 0, 60),
                'deliver' => true,
                'sender' => $this->facebookService,
            ]);

            if (is_array($result)) {
                return;
            }
        } catch (\Throwable $e) {
            Log::critical('🌐 FB web-only: sendWebHandoff พังที่ webhook → ส่งข้อความ fail-closed', [
                'user_id' => $senderId,
                'source' => $source,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $this->facebookService->sendButtonTemplate($senderId, [
                'text' => \App\Services\Fortune\WebHandoffCopy::FAIL_CLOSED,
                'quick_replies' => \App\Services\Fortune\WebHandoffCopy::webRoomQuickReply(),
            ]);
        } catch (\Throwable $e) {
            Log::critical('🌐 FB web-only: ส่งข้อความ fail-closed ไม่สำเร็จ', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ============================================================
    // 🌐 (2026-11-03) T7 — รูป/สลิป · คอมเมนต์ · DM ชวน · เมนู ใต้ FB web-only
    //   ทุกเมธอดชุดนี้ทำงานเฉพาะเมื่อ isFbWebOnlyCustomer() = true (ธงเปิด + id เป็น FB)
    //   LINE / ธงปิด = ไม่แตะ (ผู้เรียกเช็คก่อนเสมอ)
    // ============================================================

    /** ระดับ A — มีของที่จ่ายแล้วกำลังส่ง (ทำงานเหมือนเดิมทั้งหมด) */
    protected const FB_WEB_ONLY_TIER_PAID = 'A';

    /** ระดับ B — มีบิลค้างจ่ายก่อนสลับธง (รับสลิปของบิลเดิม ห้ามออกบิล/QR ใหม่) */
    protected const FB_WEB_ONLY_TIER_PENDING = 'B';

    /** ระดับ C — อื่น ๆ ทั้งหมด (ไม่เรียก SlipOK เก็บหลักฐานอย่างเดียว) */
    protected const FB_WEB_ONLY_TIER_OTHER = 'C';

    /** กันส่งกล่องห้องแม่หมอซ้ำจากรูป/สติกเกอร์ที่ส่งติดกัน (วินาที) */
    protected const FB_WEB_ONLY_IMAGE_BOX_COOLDOWN = 600;

    /** กันแจ้งแอดมินเรื่องสลิปซ้ำต่อคน (นาที) */
    protected const FB_WEB_ONLY_SLIP_ALERT_COOLDOWN_MINUTES = 30;

    /**
     * 🌐 ระดับของลูกค้าใต้ FB web-only (design 1.4)
     *
     * @return string|null null = ไม่ใช่ web-only (ธงปิด / LINE) → ผู้เรียกเดินโฟลเดิม
     *                     'A' = legacy paid in-flight · 'B' = บิลค้างจ่ายยังไม่หมดอายุ · 'C' = อื่น ๆ
     */
    protected function fbWebOnlyTier(string $senderId): ?string
    {
        if (! $this->isFbWebOnlyCustomer($senderId)) {
            return null;
        }

        try {
            $mode = new \App\Services\Fortune\FortuneBotMode;
            if ($mode->fbLegacyPaidInFlight($senderId)) {
                return self::FB_WEB_ONLY_TIER_PAID;
            }
            if ($mode->fbPendingBillOpen($senderId)) {
                return self::FB_WEB_ONLY_TIER_PENDING;
            }
        } catch (\Throwable $e) {
            // fail-closed: เช็คไม่ได้ = ระดับ C (เก็บหลักฐาน ไม่เรียก SlipOK ไม่ออกบิล)
            Log::critical('🌐 FB web-only: เช็คระดับลูกค้าพัง → ระดับ C', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }

        return self::FB_WEB_ONLY_TIER_OTHER;
    }

    /**
     * 🌐 ด่านรูปภาพใต้ web-only — เรียกในเส้นรูปของ processMessage
     *
     * ระดับ A → false (ปล่อยโฟลเดิม: vision Celtic / สลิปของบิลที่จ่ายแล้ว ฯลฯ)
     * ระดับ B/C → จัดการใน handleSlipImageOnly แล้วคืน true (caller return ทันที)
     *
     * @return bool true = จัดการแล้ว
     */
    protected function fbWebOnlyImageGate(string $senderId, string $imageUrl): bool
    {
        $tier = $this->fbWebOnlyTier($senderId);
        if ($tier === null || $tier === self::FB_WEB_ONLY_TIER_PAID) {
            return false;
        }

        $this->handleSlipImageOnly($senderId, $imageUrl, false);

        return true;
    }

    /**
     * 🅱️ สลิปของบิลค้างจ่ายก่อนสลับธง — ตรวจตามเดิม แต่ตอบสั้น ไม่ขาย ไม่ออกบิล/QR ใหม่
     *
     * ลำดับ: fuzzy match (ตัดบิลได้ = ส่งต่อตามเดิม) → ด่านสลิปรัว → เก็บสลิปรอ SlipOK
     *        → ตอบ "แม่หมอได้รับแล้ว กำลังเช็คให้" + แจ้งแอดมิน
     * รูปที่ไม่ใช่สลิป → กล่องห้องแม่หมอ
     */
    /**
     * 🔐 (รีวิว) ทิ้งคำถามยืนยันยอด fuzzy ที่ไม่ได้ส่ง (ระดับ B) + แจ้งทีมตรวจยอดเอง
     */
    protected function dropFbWebOnlyFuzzyAsk(string $senderId, \App\Models\FortuneReading $bill): void
    {
        try {
            $matcher = new \App\Services\Fortune\FortunePaymentFuzzyMatcher($this->settings);
            foreach (array_unique(array_filter([$senderId, (string) ($bill->facebook_user_id ?? '')])) as $id) {
                $matcher->clearPendingConfirmation('facebook', $id);
            }
            if ($bill->uniquePaymentAmount) {
                $matcher->pushAdminAlert($bill, $bill->uniquePaymentAmount, [
                    'reason' => 'fb_web_only_tier_b_fuzzy_ask — ยอด/ชื่อไม่ตรงพอ ไม่ถามลูกค้าบน FB ตรวจเองในหลังบ้าน',
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: ล้าง fuzzy pending ระดับ B ไม่สำเร็จ', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function handleFbWebOnlySlipTierB(string $senderId, string $imageUrl): void
    {
        $copy = \App\Services\Fortune\WebHandoffCopy::class;
        $bill = (new \App\Services\Fortune\FortuneBotMode)->findFbPendingBill($senderId);
        if (! $bill) {
            // บิลหมดอายุระหว่างทาง → ระดับ C
            $this->handleFbWebOnlyImageTierC($senderId, $imageUrl);

            return;
        }

        // 1️⃣ fuzzy match — ตัดบิลได้จริงเท่านั้นถึงส่งผลต่อ (กลายเป็นของที่จ่ายแล้ว = ส่งของตามเดิม)
        //    ผลแบบอื่น (ถามยืนยันยอด/ขอโอนเพิ่ม) ห้ามส่ง — ข้อความพวกนั้นพูดเรื่องเงินในแชท
        try {
            $fuzzy = $this->conversationService?->tryFuzzyMatchForSlip($bill);

            // 🔐 (รีวิว) ผล "ถามยืนยันยอด" ถูกเก็บเป็น pending ใน cache แต่เราไม่ส่งคำถาม (มีเรื่องเงิน)
            //    ถ้าไม่ล้าง "โอเค/ใช่/โอนแล้ว" ครั้งถัดไปจะอนุมัติ SMS ที่ยอด/ชื่อไม่ตรงเข้าบิลโดยลูกค้าไม่รู้ตัว
            //    → ล้าง pending แล้วส่งให้ทีมตรวจแทน
            if (is_array($fuzzy) && ($fuzzy['action'] ?? null) === 'fuzzy_ask_confirmation') {
                $this->dropFbWebOnlyFuzzyAsk($senderId, $bill);
                $fuzzy = null;
            }

            if ($fuzzy !== null && (bool) ($bill->fresh()?->is_paid)) {
                $this->channelManager->sendResponse('facebook', $senderId, $fuzzy, [
                    'from_admin' => true,
                    'message_tag' => 'POST_PURCHASE_UPDATE',
                ]);

                Log::info('🌐 FB web-only: สลิประดับ B → fuzzy ตัดบิลสำเร็จ ส่งของตามเดิม', [
                    'user_id' => $senderId,
                    'reading_id' => $bill->id,
                ]);

                return;
            }
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: fuzzy สลิประดับ B ล้มเหลว (non-blocking)', [
                'user_id' => $senderId,
                'reading_id' => $bill->id,
                'error' => $e->getMessage(),
            ]);
        }

        // 2️⃣ ด่านสลิปรัว — เงียบ (ข้อความของด่านเดิมพูดเรื่องสลิป/บิล)
        try {
            $floodGate = $this->conversationService?->slipFloodGate('facebook', $senderId, $bill, 'active_bill');
            if ($floodGate !== null) {
                Log::info('🌐 FB web-only: สลิประดับ B ติดด่านสลิปรัว → เงียบ', [
                    'user_id' => $senderId,
                    'reading_id' => $bill->id,
                    'action' => $floodGate['action'] ?? null,
                ]);

                return;
            }
        } catch (\Throwable $e) {
            Log::debug('🌐 FB web-only: slipFloodGate ล้มเหลว (non-blocking)', ['error' => $e->getMessage()]);
        }

        // 3️⃣ เก็บสลิปรอ SlipOK ตามเดิม (บิลเดิม — ไม่สร้างบิลใหม่)
        $stored = null;
        try {
            $slipSvc = new \App\Services\Fortune\SlipOkService($this->settings);
            if ($slipSvc->isEnabled() && ! $bill->is_paid && empty($bill->slipok_verified_at)) {
                $stored = $this->conversationService?->storeIncomingSlipFromUrl($bill, $imageUrl);
            } else {
                // SlipOK ปิด → เก็บไว้เงียบ ๆ เผื่อลูกค้าพิมพ์ "โอนแล้ว" (fuzzy ข้อความเดิมย้อนมาใช้)
                $this->conversationService?->capturePendingSlipFromImage('facebook', $senderId, $imageUrl, null);
            }
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: เก็บสลิประดับ B ล้มเหลว (non-blocking)', [
                'user_id' => $senderId,
                'reading_id' => $bill->id,
                'error' => $e->getMessage(),
            ]);
        }

        if ($stored === FortuneConversationService::SLIP_STORE_NOT_SLIP) {
            $this->sendFbWebOnlyImageBox($senderId, 'image_tier_b');

            return;
        }

        // 4️⃣ ตอบสั้น ไม่ขาย + แจ้งแอดมิน
        try {
            $this->facebookService->sendMessage($senderId, $copy::SLIP_RECEIVED);
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: ส่งข้อความรับสลิประดับ B ไม่สำเร็จ', ['error' => $e->getMessage()]);
        }

        $this->alertAdminFbWebOnlySlip($senderId, self::FB_WEB_ONLY_TIER_PENDING, $bill->id, $bill->slip_image_path ?? null);

        Log::info('🌐 FB web-only: รับสลิประดับ B (บิลก่อนสลับธง)', [
            'user_id' => $senderId,
            'reading_id' => $bill->id,
            'stored' => $stored,
        ]);
    }

    /**
     * 🅲 รูปจากลูกค้าที่ไม่มีบิลค้าง/ของค้าง — **ห้ามเรียก SlipOK**
     *
     * ดูเหมือนสลิป → เก็บรูปเป็นหลักฐาน + เข้าคิวแอดมิน + แจ้งแอดมิน + กล่อง "ส่งเรื่องให้ทีมแล้ว"
     * รูปอื่น → กล่องห้องแม่หมอ (กันรัว 10 นาที)
     */
    protected function handleFbWebOnlyImageTierC(string $senderId, string $imageUrl): void
    {
        $copy = \App\Services\Fortune\WebHandoffCopy::class;

        if ($this->fbWebOnlyImageLooksLikeSlip($imageUrl)) {
            $path = $this->storeFbWebOnlySlipEvidence($senderId, $imageUrl);

            // 🧾 (2026-11-10) เจ้าของ: "อยากให้ระบบเก่า ก็สามารถตรวจสลิปได้อยู่ด้วย แม้จะส่งลูกค้ามาเว็บ"
            //    ตรวจ SlipOK แล้วส่งต่อให้เว็บจันทราจับคู่บิล/เติมกระเป๋า — ตรวจไม่ได้ = ทางเดิมด้านล่าง
            if ($path !== null && $this->relayFbWebOnlyChatSlip($senderId, $path)) {
                return;
            }

            $this->alertAdminFbWebOnlySlip($senderId, self::FB_WEB_ONLY_TIER_OTHER, null, $path);
            $this->sendFbWebHandoff($senderId, $copy::KIND_SLIP_FORWARDED, 'slip_tier_c');

            Log::warning('🌐 FB web-only: รูปคล้ายสลิประดับ C → เก็บหลักฐาน + แจ้งแอดมิน (ไม่เรียก SlipOK)', [
                'user_id' => $senderId,
                'evidence_path' => $path,
            ]);

            return;
        }

        $this->sendFbWebOnlyImageBox($senderId, 'image_tier_c');
    }

    /**
     * 🧾 (2026-11-10) สลิประดับ C → ตรวจ SlipOK แล้วส่งต่อเว็บจันทรา (JuntraChatSlipRelay)
     *
     * @return bool true = ตอบลูกค้าแล้ว (จบที่นี่) · false = ตรวจไม่ได้ ให้ผู้เรียกใช้ทางเดิม
     */
    protected function relayFbWebOnlyChatSlip(string $senderId, string $path): bool
    {
        $relay = \App\Services\Juntra\JuntraChatSlipRelay::class;

        // 🧾 (2026-11-24) เจ้าของ: "บอกว่าเราไม่ดูในแชทเฟซบุ๊คแล้วเพราะเฟซบุ๊คแบน ให้ไปใช้บริการที่ไลน์หรือเว็บไซต์
        //    แต่บอทเช็คสลิปไว้ (ใช้ได้ครั้งเดียว ถ้าใช้ไลน์ สลิปนั้นถือว่าถูกใช้แล้ว ไปใช้ที่เว็บไม่ได้)"
        //    → เก็บสิทธิ์ (held) แล้วให้ลูกค้าเลือกเอง · ไม่มีไอดีไลน์ในหลังบ้าน/ปิดสวิตช์ = เติมเว็บแบบเดิม
        $hold = $relay::choiceEnabled() && $this->fbChatSlipLineId() !== null;

        try {
            $result = app($relay)->handle('facebook', $senderId, $path, $hold);
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: ส่งต่อสลิปให้เว็บจันทราพัง → ทางเดิม', ['error' => $e->getMessage()]);

            return false;
        }

        return $this->replyFbChatSlipResult($senderId, $result, $path);
    }

    /**
     * 🧾 (2026-11-24) ไอดีไลน์แม่หมอแบบมี @ (null = หลังบ้านไม่ได้ตั้ง → ทำกล่องเลือกไม่ได้)
     */
    protected function fbChatSlipLineId(): ?string
    {
        return \App\Services\Fortune\WebHandoffCopy::lineId($this->settings->line_bot_basic_id ?? null);
    }

    /**
     * 🧾 (2026-11-24) ลูกค้ากดปุ่ม "🌙 ใช้ที่เว็บไซต์" ในกล่องเลือก (payload FBSLIP_WEB_{รหัส})
     *
     * ต้องอยู่ก่อนด่าน whitelist ปุ่มของ web-only (ไม่งั้นกลายเป็นกล่องห้องแม่หมอเฉย ๆ)
     * ปล่อยได้เฉพาะเจ้าของสลิป (PSID เดียวกับคนส่ง) — กดซ้ำได้ผลเดิม · ใช้ที่ไลน์แล้ว = บอกว่าใช้ไปแล้ว
     *
     * @return bool true = เป็นปุ่มนี้และจัดการแล้ว
     */
    protected function handleFbChatSlipWebChoice(string $senderId, string $payload): bool
    {
        $code = \App\Services\Juntra\FbChatSlipChoice::codeFromPayload($payload);
        if ($code === null) {
            if (str_starts_with($payload, \App\Services\Juntra\FbChatSlipChoice::PAYLOAD_WEB_PREFIX)) {
                // ขึ้นต้นถูกแต่รหัสผิดรูป (ปุ่มปลอม/ตัดทอน) — ไม่ปล่อยให้ตกไปเป็นปุ่มอื่น
                $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'fbslip_web_bad');

                return true;
            }

            return false;
        }

        $relay = \App\Services\Juntra\JuntraChatSlipRelay::class;

        try {
            $result = app($relay)->releaseToWeb('facebook', $senderId, $code);
        } catch (\Throwable $e) {
            Log::critical('🧾 FB: ปล่อยสิทธิ์สลิปให้เว็บพัง', ['user_id' => $senderId, 'error' => $e->getMessage()]);
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_SLIP_FORWARDED, 'fbslip_web_error');

            return true;
        }

        if (($result['outcome'] ?? null) === $relay::NOT_FOUND) {
            Log::warning('🧾 FB: กดใช้สิทธิ์ที่เว็บแต่ไม่พบสิทธิ์ของคนนี้', ['user_id' => $senderId, 'code' => mb_substr($code, 0, 5).'***']);
            try {
                $this->facebookService->sendMessage($senderId, \App\Services\Juntra\FbChatSlipChoice::NOT_FOUND_TEXT);
            } catch (\Throwable $e) {
                // ส่งไม่ได้ก็ไม่เป็นไร — ยังมีกล่องห้องแม่หมอตามหลัง
            }
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'fbslip_web_not_found');

            return true;
        }

        if (! $this->replyFbChatSlipResult($senderId, $result, null)) {
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_SLIP_FORWARDED, 'fbslip_web_unknown');
        }

        return true;
    }

    /**
     * 🧾 ตอบลูกค้าตามผลของสลิป (ตรวจใหม่ / ส่งรูปเดิมซ้ำ / กดเลือกใช้ที่เว็บ)
     *
     * @param  string|null  $path  ไฟล์หลักฐาน (null = มาจากปุ่ม ไม่มีรูปใหม่)
     * @return bool true = ตอบลูกค้าแล้ว · false = ผู้เรียกใช้ทางเดิม
     */
    protected function replyFbChatSlipResult(string $senderId, array $result, ?string $path): bool
    {
        $copy = \App\Services\Fortune\WebHandoffCopy::class;
        $relay = \App\Services\Juntra\JuntraChatSlipRelay::class;
        $choice = \App\Services\Juntra\FbChatSlipChoice::class;

        $outcome = $result['outcome'] ?? $relay::UNVERIFIED;

        // 🧾 (2026-11-24) เก็บสิทธิ์แล้ว → กล่องเลือก "ใช้ที่ไลน์ / ใช้ที่เว็บไซต์" (ไม่รบกวนแอดมิน — ยังไม่มีอะไรต้องทำ)
        if ($outcome === $relay::HELD) {
            if ($this->sendFbChatSlipChoice($senderId, $result)) {
                return true;
            }

            // ส่งกล่องไม่ได้ (ไอดีไลน์หาย/Graph ปฏิเสธ) — ไม่ปล่อยให้ลูกค้าค้างโดยไม่รู้รหัส → เติมเว็บแบบเดิม
            try {
                $result = app($relay)->releaseToWeb('facebook', $senderId, (string) ($result['claim_code'] ?? ''));
            } catch (\Throwable $e) {
                Log::critical('🧾 FB: ส่งกล่องเลือกไม่ได้ และปล่อยให้เว็บก็พัง', ['user_id' => $senderId, 'error' => $e->getMessage()]);

                return false;
            }
            $outcome = $result['outcome'] ?? $relay::UNVERIFIED;
        }

        // 🧾 (2026-11-24) ใช้สิทธิ์ที่ไลน์ไปแล้ว → บอกให้ชัด + การ์ดไลน์แม่หมอ (ไม่ใช่กล่องเว็บ)
        if ($outcome === $relay::USED_LINE) {
            try {
                $this->facebookService->sendMessage($senderId, $choice::USED_ON_LINE_TEXT);
            } catch (\Throwable $e) {
                Log::warning('🧾 FB: ส่งข้อความ "ใช้ที่ไลน์แล้ว" ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
            $this->sendFbWebHandoff($senderId, $copy::KIND_LINE, 'slip_used_line');

            return true;
        }

        if ($outcome === $relay::UNVERIFIED || $relay::customerMessage($result) === null) {
            return false;
        }

        // 🧾 (2026-11-11) สอนใช้เว็บให้ถูก: ส่งรูปวิธีเติมเครดิตบนเว็บตามหลังผลตรวจ — สัปดาห์ละครั้งต่อคน (กันรำคาญ)
        $withGuide = in_array($outcome, $relay::GUIDE_OUTCOMES, true)
            && Cache::add('fbweb:topup_guide:'.$senderId, 1, now()->addDays($relay::GUIDE_COOLDOWN_DAYS));
        $message = $relay::customerMessage($result, $withGuide);

        try {
            $this->facebookService->sendMessage($senderId, $message);
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: ส่งผลตรวจสลิปให้ลูกค้าไม่สำเร็จ', ['error' => $e->getMessage()]);
        }

        if ($withGuide) {
            try {
                if (! $this->facebookService->sendImage($senderId, asset($relay::GUIDE_IMAGE_PATH))) {
                    Cache::forget('fbweb:topup_guide:'.$senderId); // ส่งไม่ถึง = รอบหน้าลองใหม่
                }
            } catch (\Throwable $e) {
                Cache::forget('fbweb:topup_guide:'.$senderId);
                Log::warning('🌐 FB web-only: ส่งรูปสอนเติมเครดิตไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }

        // เติมแล้ว = ไม่ต้องรบกวนแอดมิน · ที่เหลือ (รอตรวจ/ซ้ำ/ไม่เจอบัญชี/ผิดบัญชี/เก่า) = เข้าคิว + แจ้งแอดมิน
        if ($outcome !== $relay::CREDITED) {
            $this->alertAdminFbWebOnlySlip($senderId, self::FB_WEB_ONLY_TIER_OTHER, null, $path, sprintf(
                'ตรวจสลิปจากแชทแล้ว: %s · ยอด %s%s',
                $outcome,
                isset($result['amount']) ? number_format((float) $result['amount'], 2) : '-',
                ! empty($result['topup_ref']) ? ' · บิลเว็บ '.$result['topup_ref'] : ''
            ));
        }

        $this->sendFbWebHandoff(
            $senderId,
            $outcome === $relay::CREDITED ? $copy::KIND_ROOM : $copy::KIND_SLIP_FORWARDED,
            'slip_tier_c_'.$outcome
        );

        Log::info('🌐 FB web-only: สลิประดับ C ตรวจแล้วส่งต่อเว็บจันทรา', [
            'user_id' => $senderId,
            'outcome' => $outcome,
            'trans_ref' => $result['trans_ref'] ?? null,
            'topup_ref' => $result['topup_ref'] ?? null,
            'evidence_path' => $path,
        ]);

        return true;
    }

    /**
     * 🧾 (2026-11-24) กล่องเลือกที่ใช้สิทธิ์: 💚 ใช้ที่ไลน์ (ลิงก์เปิดแชทไลน์พร้อมรหัส) · 🌙 ใช้ที่เว็บไซต์ (postback)
     *
     * @return bool false = ส่งไม่ได้ (ผู้เรียกถอยไปเติมเว็บแบบเดิม)
     */
    protected function sendFbChatSlipChoice(string $senderId, array $result): bool
    {
        $code = (string) ($result['claim_code'] ?? '');
        $box = $code !== ''
            ? \App\Services\Juntra\FbChatSlipChoice::choiceBox((float) ($result['amount'] ?? 0), $code, $this->settings->line_bot_basic_id ?? null)
            : null;
        if ($box === null) {
            return false;
        }

        try {
            $sent = $this->facebookService->sendButtonTemplate($senderId, $box);
        } catch (\Throwable $e) {
            Log::warning('🧾 FB: ส่งกล่องเลือกไลน์/เว็บไม่สำเร็จ', ['user_id' => $senderId, 'error' => $e->getMessage()]);
            $sent = false;
        }

        Log::info('🧾 FB: เก็บสิทธิ์สลิปจากแชท รอลูกค้าเลือกไลน์/เว็บ', [
            'user_id' => $senderId,
            'trans_ref' => $result['trans_ref'] ?? null,
            // รหัสสิทธิ์ = ของมีค่า (ใครถือก็ใช้ในไลน์ได้) → log แค่หัว
            'claim_code' => mb_substr($code, 0, 5).'***',
            'sent' => $sent,
        ]);

        return $sent;
    }

    /**
     * กล่องห้องแม่หมอจากรูป/สติกเกอร์ — กันรัว (ส่งรูป 5 ใบติดกัน = กล่องเดียว)
     */
    protected function sendFbWebOnlyImageBox(string $senderId, string $source): void
    {
        if (! Cache::add('fbweb:img_box:'.$senderId, 1, self::FB_WEB_ONLY_IMAGE_BOX_COOLDOWN)) {
            Log::debug('🌐 FB web-only: เพิ่งส่งกล่องจากรูปไป → เงียบ', ['user_id' => $senderId]);

            return;
        }

        $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, $source);
    }

    /**
     * รูปนี้ดูเหมือนสลิปไหม (classifier แบบ reliable)
     *
     * fail-closed เรื่องเงิน: classifier ล่ม/ตอบไม่ได้ = ถือว่า "อาจเป็นสลิป" → เก็บหลักฐานไว้ก่อน
     * (เสียแค่พื้นที่เก็บรูป ดีกว่าทิ้งสลิปของลูกค้าที่โอนมาแล้วเงียบ ๆ)
     */
    protected function fbWebOnlyImageLooksLikeSlip(string $imageUrl): bool
    {
        try {
            $result = app(ImageIntentClassifier::class)->classify($imageUrl, 'payment_pending', true);
            $intent = $result['intent'] ?? null;

            if ($intent === ImageIntentClassifier::INTENT_PAYMENT_SLIP) {
                return true;
            }

            // classifier ตอบไม่ได้ (failResult: confidence 0 + reason "fallback: ...")
            return (float) ($result['confidence'] ?? 0) <= 0.0
                && str_starts_with((string) ($result['reason'] ?? ''), 'fallback');
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: classify รูปพัง → ถือว่าอาจเป็นสลิป (เก็บหลักฐาน)', [
                'error' => $e->getMessage(),
            ]);

            return true;
        }
    }

    /**
     * เก็บรูปเป็นหลักฐาน (ไม่ผูกบิล ไม่นัด VerifySlipFallbackJob = ไม่มีทางยิง SlipOK)
     *
     * @return string|null path ใน disk local (null = ดาวน์โหลด/เก็บไม่สำเร็จ)
     */
    protected function storeFbWebOnlySlipEvidence(string $senderId, string $imageUrl): ?string
    {
        try {
            $resp = \Illuminate\Support\Facades\Http::timeout(20)->get($imageUrl);
            if (! $resp->successful()) {
                return null;
            }

            $bytes = $resp->body();
            if ($bytes === '' || strlen($bytes) > 6 * 1024 * 1024) {
                return null;
            }

            $relPath = 'fortune/slips/fbweb_'.md5($senderId).'_'.now()->format('YmdHis').'_'
                .\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)).'.jpg';
            \Illuminate\Support\Facades\Storage::disk('local')->put($relPath, $bytes);

            return $relPath;
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: เก็บหลักฐานสลิปไม่สำเร็จ', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * เข้าคิวแอดมิน (fortune_saved_questions) + แจ้งแอดมิน (Telegram ก่อน — LineAlertService)
     *
     * แจ้งซ้ำได้ทุก 30 นาทีต่อคน แต่ "คิว" บันทึกทุกครั้งที่มีหลักฐานใหม่
     */
    protected function alertAdminFbWebOnlySlip(string $senderId, string $tier, ?int $readingId, ?string $evidencePath, ?string $note = null): void
    {
        $tierLabel = $tier === self::FB_WEB_ONLY_TIER_PENDING
            ? 'ระดับ B — บิลค้างก่อนย้ายไปเว็บ'
            : 'ระดับ C — ไม่มีบิลค้าง';

        try {
            \App\Models\FortuneSavedQuestion::saveQuestion(
                platformUserId: $senderId,
                question: "🧾 [FB web-only] ลูกค้าส่งรูปที่อาจเป็นสลิป ({$tierLabel})"
                    .($readingId ? " · reading #{$readingId}" : '')
                    .($evidencePath ? " · หลักฐาน: {$evidencePath}" : ' · เก็บรูปไม่สำเร็จ ดูในกล่องข้อความเพจ')
                    .($note ? ' · '.$note : ''),
                reason: 'fb_web_only_slip',
                platform: 'facebook'
            );
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: เข้าคิวแอดมินเรื่องสลิปไม่สำเร็จ', ['error' => $e->getMessage()]);
        }

        try {
            if (! Cache::add('fbweb:slip_alert:'.$senderId, 1, now()->addMinutes(self::FB_WEB_ONLY_SLIP_ALERT_COOLDOWN_MINUTES))) {
                return;
            }

            app(\App\Services\LineAlertService::class)->alertUnusualActivity(
                'FB web-only: ลูกค้าส่งรูปที่อาจเป็นสลิปในแชท FB',
                [
                    'psid' => $senderId,
                    'tier' => $tierLabel,
                    'reading_id' => $readingId ?? '-',
                    'evidence' => $evidencePath ?? '-',
                    'slip_check' => $note ?? '-',
                    'admin_action' => 'ตรวจยอดเงินเข้าแล้วเติมให้ลูกค้าบนเว็บจันทรา (ห้ามตอบเรื่องเงินในแชท FB)',
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: แจ้งแอดมินเรื่องสลิปไม่สำเร็จ', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 🌐 ข้อความชวน "เข้าห้องแม่หมอ" สำหรับ DM ขาออก (กดไลก์ / คอมเมนต์)
     *
     * ใช้ชุดข้อความ mode='web' เท่านั้น (pickActive ของ T11) — ชุดว่าง = null (ไม่ส่ง ห้ามตกไปชุด all)
     * $explicitRequest = ลูกค้าคอมเมนต์ขอดูดวงเอง → ชุดว่างใช้ถ้อยคำกลาง WebHandoffCopy แทน (ต้องตอบ)
     *
     * @return array{text:string, invite:?\App\Models\FortuneInviteMessage}|null
     */
    protected function fbWebOnlyInviteText(string $userId, ?string $name, bool $explicitRequest = false): ?array
    {
        $invite = null;
        try {
            $invite = \App\Models\FortuneInviteMessage::pickActive('facebook');
        } catch (\Throwable $e) {
            Log::warning('🌐 FB web-only: หยิบข้อความชวนชุด web ไม่ได้', ['error' => $e->getMessage()]);
        }

        if ($invite !== null) {
            $text = trim((string) $invite->render((string) ($name ?? ''), $userId, 'facebook'));
            if ($text !== '' && \App\Models\FortuneInviteMessage::isWebSafeText($text, $invite->allowsFreeWord())) {
                return ['text' => $text, 'invite' => $invite];
            }
        }

        if ($explicitRequest) {
            return [
                'text' => \App\Services\Fortune\WebHandoffCopy::pickInvite($name, null, false, null, crc32($userId)),
                'invite' => null,
            ];
        }

        return null;
    }

    /**
     * 🌐 ตอบคอมเมนต์ใต้ web-only — DM ชวน (Private Reply) + ตอบใต้คอมเมนต์ "แม่หมอทักไปใน inbox แล้ว"
     *
     * ห้ามชวนดูดวงในแชท / ห้ามแตะเงิน / ห้ามสร้างลิงก์จาก comment.from.id (ลิงก์ออกตอนลูกค้ากด WEB_ROOM)
     *
     * @param  bool  $explicitRequest  คอมเมนต์ขอดูดวงเอง (processComment) — ไม่ข้ามเพราะชุดข้อความว่าง
     * @return bool true = ส่ง DM ถึงลูกค้า
     */
    protected function sendFbWebOnlyCommentEngagement(array $comment, bool $allowDm, bool $allowPublicReply, bool $explicitRequest = false): bool
    {
        $copy = \App\Services\Fortune\WebHandoffCopy::class;
        $fromId = (string) ($comment['from']['id'] ?? '');
        $commentId = (string) ($comment['comment_id'] ?? '');
        $postId = $comment['post_id'] ?? null;
        $commentText = (string) ($comment['message'] ?? '');
        $name = $comment['from']['name'] ?? null;

        if ($fromId === '' || $commentId === '') {
            return false;
        }

        // 🪞 (2026-11-09) คอมเมนต์จากเพจของเราเอง (เพจหลัก/สาขาไหนก็ได้) → ไม่ตอบ ไม่ DM
        if ($this->isOurOwnFacebookPage($fromId)) {
            return false;
        }

        // webhook retry / คอมเมนต์เดิม → ไม่ส่งซ้ำ
        try {
            if (FortuneCommentEngagement::hasEngagedComment($commentId)) {
                return false;
            }
        } catch (\Throwable $e) {
            Log::debug('🌐 FB web-only: เช็คคอมเมนต์ซ้ำไม่ได้ (ไปต่อ)', ['error' => $e->getMessage()]);
        }

        if (is_string($name) && $name !== '') {
            try {
                FortuneUserCredit::rememberName($fromId, 'facebook', $name);
            } catch (\Throwable $e) {
                // non-blocking
            }
        }

        $dmSent = false;
        $invite = null;
        $dmText = null;
        if ($allowDm) {
            $picked = $this->fbWebOnlyInviteText($fromId, is_string($name) ? $name : null, $explicitRequest);
            if ($picked !== null) {
                $dmText = $picked['text'];
                $invite = $picked['invite'];
                try {
                    // Private Reply (comment_id) — ข้ามกรอบ 24 ชม. ได้ · ปุ่ม WEB_ROOM / พัก / ไม่ต้องส่ง
                    $dmSent = (bool) $this->facebookService->sendQuickReplies($fromId, $dmText, $copy::inviteQuickReplies(), [
                        'from_comment_engagement' => true,
                        'comment_id' => $commentId,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('🌐 FB web-only: DM ชวนจากคอมเมนต์ไม่สำเร็จ', [
                        'user_id' => $fromId,
                        'error' => $e->getMessage(),
                    ]);
                }
            } else {
                Log::info('🌐 FB web-only: ไม่มีข้อความชวนชุด web → ไม่ DM (ไม่ตกไปชุดเดิม)', ['user_id' => $fromId]);
            }
        }

        // ตอบใต้คอมเมนต์ — พูดว่า "ทักไปใน inbox แล้ว" ได้เฉพาะเมื่อ DM ส่งถึงจริงในรอบนี้
        // 🗨️ (2026-11-09) เดิมตอบประโยคเดียว (COMMENT_REPLY) ทุกคอมเมนต์ — 177/184 อันใน 1 วัน = สัญญาณสแปม
        //    ตอนนี้แต่งใหม่ทุกครั้งตามเรื่องที่คอมเมนต์ + กันซ้ำต่อเพจ และทยอยตอบผ่านคิว (CommentReplyPacer)
        //    DM ไม่ได้ส่ง (ติด cooldown) ⇒ คำขอบคุณ/อวยพรเฉย ๆ ห้ามอ้างว่าทักไปแล้ว
        $publicReplySent = false;
        $publicReply = null;
        $replyStatus = 'off';
        $replyOnceKey = 'fcr:replied:'.$commentId;
        if ($allowPublicReply && ($dmSent || ! $allowDm) && ! Cache::has($replyOnceKey)) {
            $pageKey = \App\Services\Fortune\CommentReplyPacer::pageKey($this->settings->facebook_page_id ?? null);
            $publicReply = \App\Services\Fortune\CommentReplyComposer::compose(
                $commentText,
                is_string($name) ? $name : null,
                $dmSent,
                $pageKey,
                $fromId
            );
            $replyStatus = $this->deliverCommentReply($commentId, is_string($postId) ? $postId : null, $fromId, $commentText, $publicReply, $pageKey);
            $publicReplySent = $replyStatus === 'sent';
        }

        if ($dmSent || $publicReplySent) {
            try {
                FortuneCommentEngagement::create([
                    'facebook_user_id' => $fromId,
                    'facebook_post_id' => $postId,
                    'facebook_comment_id' => $commentId,
                    'comment_text' => $commentText,
                    // เข้าคิวหน่วงเวลา = ยังไม่ขึ้นจริง ⇒ null ไว้ก่อน (job เติมเมื่อส่งสำเร็จ)
                    'comment_reply' => $publicReplySent ? $publicReply : null,
                    'dm_message' => $dmSent ? $dmText : null,
                    'engaged_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('🌐 FB web-only: บันทึก engagement ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }

        if ($dmSent && $invite !== null) {
            try {
                $invite->recordSend();
            } catch (\Throwable $e) {
                // non-blocking
            }
        }

        Log::info('🌐 FB web-only: ตอบคอมเมนต์แบบชวนเข้าห้องแม่หมอ', [
            'user_id' => $fromId,
            'comment_id' => $commentId,
            'explicit_request' => $explicitRequest,
            'dm_sent' => $dmSent,
            'public_reply' => $replyStatus,
        ]);

        return $dmSent;
    }

    /**
     * ⏱️ (2026-11-09) ส่งคำตอบใต้คอมเมนต์ — มีคิว ⇒ จองจังหวะกับ CommentReplyPacer แล้วหน่วงส่ง / คิว sync ⇒ ส่งทันที
     *
     * @return string 'sent' (ขึ้นแล้ว) | 'queued' (รอคิว) | 'skipped' (เกินเพดาน/ซ้ำ) | 'failed' (FB ปฏิเสธ)
     */
    protected function deliverCommentReply(string $commentId, ?string $postId, string $userId, string $commentText, string $reply, string $pageKey): string
    {
        $replyOnceKey = 'fcr:replied:'.$commentId;

        // คิว sync (dev/เทสต์) — หน่วงไม่ได้ ส่งทันทีแบบเดิม
        if (config('queue.default', 'sync') === 'sync') {
            try {
                // replyToComment คืน false เมื่อ FB ปฏิเสธ (ไม่ throw) — ต้องเช็กค่าที่คืน
                if ($this->facebookService->replyToComment($commentId, $reply)) {
                    Cache::put($replyOnceKey, 1, 86400);

                    return 'sent';
                }
            } catch (\Throwable $e) {
                Log::warning('🗨️ ตอบใต้คอมเมนต์ไม่สำเร็จ', ['comment_id' => $commentId, 'error' => $e->getMessage()]);
            }

            return 'failed';
        }

        // webhook retry ระหว่างรอคิว → ไม่จองซ้ำ
        if (! Cache::add('fcr:reply_queued:'.$commentId, 1, 7200)) {
            return 'skipped';
        }

        $delay = \App\Services\Fortune\CommentReplyPacer::reserve($pageKey, $postId);
        if ($delay === null) {
            return 'skipped';
        }

        \App\Jobs\SendFacebookCommentReply::dispatch([
            'comment_id' => $commentId,
            'post_id' => $postId,
            'user_id' => $userId,
            'comment_text' => mb_substr($commentText, 0, 1000),
            'reply' => $reply,
        ])->delay(now()->addSeconds($delay));

        return 'queued';
    }

    /**
     * 🪞 (2026-11-09) id นี้เป็นเพจของเราเองไหม (เพจที่กำลังทำงาน หรือเพจสาขาใดก็ได้ในระบบ)
     *
     * กันบอทตอบคอมเมนต์ของเพจเราเองข้ามสาขา (เพจหลักคอมเมนต์ใต้โพสต์สาขา ฯลฯ) จนเป็นลูป
     */
    protected function isOurOwnFacebookPage(?string $fromId): bool
    {
        $fromId = (string) $fromId;
        if ($fromId === '') {
            return false;
        }

        if ($fromId === (string) ($this->settings->facebook_page_id ?? '')) {
            return true;
        }

        try {
            return \App\Services\Fortune\FortunePageContext::resolveByExternalId($fromId) !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 🌐 DM ชวนจากการกดไลก์/รีแอคชันใต้ web-only (ส่งในกรอบ 24 ชม. เท่านั้น — caller เช็คแล้ว)
     *
     * @return bool true = ส่งถึงลูกค้า
     */
    protected function sendFbWebOnlyReactionInvite(string $userId, ?string $name): bool
    {
        $picked = $this->fbWebOnlyInviteText($userId, $name);
        if ($picked === null) {
            Log::info('🌐 FB web-only: ไม่มีข้อความชวนชุด web → ไม่ DM จากรีแอคชัน', ['user_id' => $userId]);

            return false;
        }

        $sent = (bool) $this->facebookService->sendQuickReplies(
            $userId,
            $picked['text'],
            \App\Services\Fortune\WebHandoffCopy::inviteQuickReplies(),
            ['messaging_type' => 'RESPONSE']
        );

        if ($sent && $picked['invite'] !== null) {
            try {
                $picked['invite']->recordSend();
            } catch (\Throwable $e) {
                // non-blocking
            }
        }

        return $sent;
    }

    /**
     * 🔮 (2026-06-06) ปุ่ม "ดูดวงเลย" จากข้อความชวน
     *   re-engage → เคลียร์ opt-out/snooze แล้วเข้า flow ดูดวงปกติ (เหมือน MENU_FORTUNE)
     */
    protected function handleInviteReadNow(string $senderId): void
    {
        \App\Models\FortuneUserCredit::clearOutboundOptOut($senderId, 'facebook');
        $this->processConversationalMessage($senderId, 'ดูดวง');
    }

    /**
     * 🔀 (2026-07-26) ปุ่มนี้ควรถูกพาเข้าตัวดักหน้าของโหมด transfer ไหม
     *
     * ปุ่มส่วนใหญ่ถูกแปลงเป็นข้อความอยู่แล้ว (MENU_FORTUNE → 'ดูดวง') จึงผ่าน
     * ตัวดักโดยอัตโนมัติ — แต่บางตัว match ตรงแล้วไปทำงานเองทันที เช่น
     * FORTUNE_FREE → picker หมวด, TIER_* → เริ่มบิลเลย จึงต้องพาเข้าทางเดียวกัน
     *
     * ⚠️ ลิสต์นี้มีแต่ปุ่มที่ "เริ่มดูดวงรอบใหม่" เท่านั้น
     *    ปุ่มของโฟลที่กำลังทำอยู่ (ชำระเงิน/ยกเลิก/เปิดไพ่/อ่านคำทำนาย/ปฏิเสธ)
     *    ห้ามอยู่ในลิสต์นี้เด็ดขาด — ลูกค้าที่จ่ายเงินแล้วต้องได้ของ
     */
    protected function transferShouldRoute(string $senderId, string $payload): bool
    {
        static $startPayloads = [
            'FORTUNE_FREE', 'FREE_CARD_START',
            'TIER_DEEP_39', 'TIER_CELTIC_99', 'TIER_CELTIC_BLACKMAGIC',
            'FORTUNE_BASIC', 'FORTUNE_DEEP', 'START_FORTUNE', 'DEEP_FORTUNE',
            'NEW_FORTUNE', 'DEEP_READING_ACCEPT', 'DEEP_WITH_BIRTHDATE',
            'INVITE_READ_NOW',
            'FORTUNE_LOVE', 'FORTUNE_WORK', 'FORTUNE_MONEY', 'FORTUNE_HEALTH', 'FORTUNE_OVERVIEW',
        ];

        if (! in_array($payload, $startPayloads, true)) {
            return false;
        }

        // 🌐 (2026-11-03) FB web-only — ปิดเส้น transfer (ที่ยังมีทางถอยกลับไปออกบิลบน FB)
        //   ปุ่มพวกนี้ถูกด่าน fbWebOnlyButtonGate พาไปห้องแม่หมอแล้ว
        if ($this->isFbWebOnlyCustomer($senderId)) {
            return false;
        }

        try {
            $mode = new \App\Services\Fortune\FortuneBotMode;

            return $mode->appliesTo('facebook', $senderId)
                && ! $mode->hasFbFallback('facebook', $senderId);
        } catch (\Throwable $e) {
            // fail-safe: โหมดใหม่พังต้องไม่บล็อกปุ่มเดิมของลูกค้า
            return false;
        }
    }

    /**
     * 🙏 (2026-07-26) ลูกค้ายืนยันขอดูดวงในแชท FB (ทำเว็บ/ไลน์ไม่เป็นจริง ๆ)
     *
     * จำไว้ตามจำนวนวันที่ตั้งไว้ แล้วพาเข้าโฟลเดิมทันที — ไม่ถามซ้ำ
     * (กลุ่มนี้คือคนที่ยอมจ่ายแต่ทำไม่เป็น ถามซ้ำ = ไล่ลูกค้าออกจากร้าน)
     */
    protected function transferGrantStayOnFb(string $senderId): void
    {
        // 🌐 (2026-11-03) FB web-only — ไม่มีสิทธิ์ "ดูในแชทนี้" อีกแล้ว → พาไปห้องแม่หมอ
        //   (ด่าน whitelist ดักไว้ก่อนแล้ว ตรงนี้คือชั้นสำรองกันคนเรียกตรง)
        if ($this->isFbWebOnlyCustomer($senderId)) {
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_CANNOT, 'transfer_stay_confirm');

            return;
        }

        try {
            (new \App\Services\Fortune\FortuneBotMode)->grantFbFallback('facebook', $senderId);
        } catch (\Throwable $e) {
            Log::warning('Transfer: grantFbFallback ล้มเหลว', ['err' => $e->getMessage()]);
        }

        $this->facebookService->sendMessage(
            $senderId,
            "ได้เลยค่ะ 🙏 แม่หมอดูให้ในแชทนี้เองนะคะ\n\nรอสักครู่ แม่หมอจะเปิดรายการให้เลือกให้ค่ะ"
        );

        $this->processConversationalMessage($senderId, 'ดูดวง');
    }

    /**
     * 🎁 (2026-07-28) ปุ่ม "ดูฟรีที่เว็บ" — พาไปห้องแชทแม่หมอบนเว็บจันทรา
     *
     * ⚠️ ทำไมต้องส่งเป็น "กล่องปุ่ม" ไม่ใช่ให้ปุ่มแรกเป็นลิงก์เลย:
     *    quick reply ของ Facebook เป็นลิงก์ไม่ได้ (API รองรับแค่ text/phone/email)
     *    ส่วน template ที่ใส่ URL ได้จำกัด 3 ปุ่ม — ถ้าจะยัดลิงก์ในแถวเดิม
     *    ต้องตัด "ไม่ต้องส่งอีก" ทิ้ง ซึ่งเป็นปุ่มที่ลูกค้าต้องมีสิทธิ์กด
     *    → ยอมให้กด 2 ครั้ง (กดปุ่ม → กดลิงก์) ดีกว่าตัดสิทธิ์ opt-out
     *
     * ลิงก์สร้างใหม่ทุกครั้งที่กด (magic link ผูก PSID + มีวันหมดอายุ)
     * ปลายทาง /chat = ห้องแชทแม่หมอ ซึ่งเป็นหน้าหลักที่กระจายไปบริการอื่นของจันทรา
     * ลูกค้าจะถูก **สมัคร + ล็อกอินให้อัตโนมัติ** ระหว่างทาง (ไม่ต้องกรอกอะไร)
     */
    protected function handleInviteFreeWeb(string $senderId): void
    {
        // 🌐 (2026-11-03) FB web-only — ส่งกล่องห้องแม่หมอเสมอ **ไม่มีทางถอย**
        //   (เดิมสร้างลิงก์ไม่ได้ → ตกไป handleInviteReadNow = ดูดวง/ออกบิลในแชท ซึ่งห้ามแล้ว)
        if ($this->isFbWebOnlyCustomer($senderId)) {
            $this->sendFbWebHandoff($senderId, \App\Services\Fortune\WebHandoffCopy::KIND_ROOM, 'invite_free_web');

            return;
        }

        $webUrl = null;

        try {
            $svc = app(\App\Services\FortuneWebLinkService::class);
            if ($svc->isEnabled()) {
                $webUrl = $svc->generateChatLink('facebook', $senderId, '/chat');
            }
        } catch (\Throwable $e) {
            Log::warning('🎁 InviteFreeWeb: สร้าง magic link ไม่สำเร็จ', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);
        }

        // สร้างลิงก์ไม่ได้ (สวิตช์เพิ่งถูกปิด / service พัง) → อย่าปล่อยให้เงียบ
        //   พาเข้าโฟลดูดวงในแชทแทน ลูกค้าจะได้ไม่รู้สึกว่ากดแล้วไม่มีอะไรเกิดขึ้น
        if (! $webUrl) {
            Log::info('🎁 InviteFreeWeb: ไม่มีลิงก์ → ตกไปโฟลดูดวงในแชท', ['user_id' => $senderId]);
            $this->handleInviteReadNow($senderId);

            return;
        }

        Log::info('🎁 InviteFreeWeb: ส่งลิงก์ห้องแชทบนเว็บ', ['user_id' => $senderId]);

        $this->facebookService->sendButtonTemplate($senderId, [
            'attachment' => [
                'type' => 'template',
                'payload' => [
                    'template_type' => 'button',
                    'text' => "🌙 แม่หมอรออยู่ที่ห้องแชทบนเว็บแล้วค่ะ\n\n"
                        ."✅ กดปุ่มเดียว เข้าให้เองเลย ไม่ต้องสมัคร ไม่ต้องกรอกอะไร\n"
                        ."✅ คุยกับแม่หมอได้ฟรีตามโควตาของแต่ละวัน\n"
                        ."✅ บทสนทนาเก็บไว้ให้ ย้อนอ่านได้ทุกเมื่อ\n\n"
                        .'กดด้านล่างได้เลยค่ะ 👇',
                    'buttons' => [
                        [
                            'type' => 'web_url',
                            'title' => '🎁 เข้าห้องแชทแม่หมอ',
                            'url' => $webUrl,
                        ],
                    ],
                ],
            ],
        ]);
    }

    /**
     * 🔕 (2026-06-06) ปุ่ม "พัก 7 วัน" — พัก DM ตาม comment/reaction 7 วัน
     */
    protected function handleInviteSnooze(string $senderId): void
    {
        \App\Models\FortuneUserCredit::snoozeOutbound($senderId, 'facebook', 7);
        $this->facebookService->sendMessage(
            $senderId,
            "🔕 รับทราบค่ะ แม่หมอจะพักการทักไปหา 7 วันนะคะ\n\nถ้าช่วงไหนอยากดูดวง ทักมาหาแม่หมอได้เสมอเลยค่ะ ✨"
        );
    }

    /**
     * 🚫 (2026-06-06) ปุ่ม "ไม่ต้องส่งอีก" — หยุด DM ตาม comment/reaction ถาวร
     *   ลูกค้ายังทักมาเอง + ดูดวงได้ปกติ (guard เฉพาะ outbound)
     */
    protected function handleInviteOptOut(string $senderId): void
    {
        \App\Models\FortuneUserCredit::optOutOutbound($senderId, 'facebook');
        $this->facebookService->sendMessage(
            $senderId,
            "🙏 รับทราบค่ะ แม่หมอจะไม่ทักไปรบกวนอีกนะคะ\n\nแต่ถ้าวันไหนเปลี่ยนใจอยากดูดวง ทักมาได้ตลอดเลยค่ะ แม่หมอยินดีเสมอ 🌙"
        );
    }

    /**
     * 🩹 (2026-08-12) แปลง "ข้อความที่หน้าตาเหมือนป้ายปุ่ม" กลับเป็น payload ของปุ่มนั้น
     *
     * Facebook ส่งการกดปุ่มกลับมาเป็น message.text ล้วน ๆ (ไม่มี quick_reply.payload)
     * ได้ในหลายสถานการณ์ — ที่เจอบ่อยที่สุดคือ FB ยัด mention "@Meta AI" นำหน้าให้เอง
     * ลูกค้าไม่ได้ตั้งใจ แต่ปุ่มก็ตายทันที (ดูคอมเมนต์ยาวใน processMessage)
     *
     * @param  string  $text  ข้อความดิบจากลูกค้า
     * @return string|null payload ของปุ่ม หรือ null = ไม่ใช่ป้ายปุ่ม → ปล่อยเป็นข้อความปกติ
     */
    protected function resolveQuickReplyPayloadFromTitle(string $text): ?string
    {
        if (trim($text) === '') {
            return null;
        }

        $normalized = $this->normalizeQuickReplyTitle($text);

        if ($normalized === '') {
            return null;
        }

        return $this->quickReplyTitlePayloadMap()[$normalized] ?? null;
    }

    /**
     * 🧹 ทำให้ข้อความ/ป้ายปุ่มอยู่ในรูปเดียวกันก่อนเทียบ
     *
     * ตัด: mention "@Meta AI" → emoji/variation selector → zero-width → ยุบช่องว่าง → lowercase
     * (emoji ต้องตัด เพราะป้ายปุ่มมีอีโมจินำหน้าทุกใบ แต่ FB ส่งกลับมาบ้างไม่ส่งบ้าง)
     *
     * ⚠️ range emoji ชุดเดียวกับ FortuneConversationService::normalizeUserInput
     *    — ไม่ทับภาษาไทย (U+0E00-0E7F) / ลาว (U+0E80-0EFF)
     */
    protected function normalizeQuickReplyTitle(string $text): string
    {
        // ตัด mention ด้วยตัวจริงตัวเดียวกับ flow หลัก — ห้ามก็อป regex มาเขียนซ้ำที่นี่
        $text = $this->conversationService?->stripPlatformAiMention($text) ?? $text;

        $text = preg_replace(
            '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2300}-\x{23FF}\x{2B00}-\x{2BFF}\x{2190}-\x{21FF}\x{FE00}-\x{FE0F}\x{1F1E6}-\x{1F1FF}\x{200D}\x{20E3}]/u',
            '',
            $text
        ) ?? $text;

        $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00A0}]/u', '', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return mb_strtolower(trim($text));
    }

    /**
     * 🗺️ ตาราง "ป้ายปุ่ม (normalize แล้ว) → payload"
     *
     * ✅ อ่านจากนิยามปุ่มตัวจริง ไม่ hardcode ป้าย — แอดมิน/เจ้าของเปลี่ยนคำบนปุ่มเมื่อไร
     *    ตารางนี้เปลี่ยนตามเอง (ป้ายพวกนี้ถูกแก้มาแล้วหลายรอบ hardcode ไว้ = เน่าแน่)
     *
     * 🚫 **จงใจใส่เฉพาะปุ่มที่ "กดแล้วไม่มีอะไรเสียหาย"**:
     *    - รับดวงฟรีประจำวัน / ดูดวงวันนี้เลย → ของฟรี
     *    - VIP มีค่าครู → พาไปเมนูแพคเกจ (ยังไม่สร้างบิล ยังไม่ตัดเงิน)
     *    ห้ามใส่ปุ่มที่ลงมือทันทีแบบย้อนไม่ได้ (ยกเลิกบิล / เลิกรับ DM ถาวร / ยืนยันจ่าย)
     *    เพราะข้อความที่บังเอิญตรงป้ายจะกลายเป็นการกดปุ่มนั้นทันทีโดยลูกค้าไม่ได้ตั้งใจ
     *
     * @return array<string, string>
     */
    protected function quickReplyTitlePayloadMap(): array
    {
        $buttons = array_merge(
            [FortuneConversationService::dailyFreeStartQuickReply()],
            FortuneConversationService::dailyShowMineQuickReplies(),
            [FortuneConversationService::dailyUpgradeQuickReply()],
        );

        $map = [];

        foreach ($buttons as $button) {
            $title = $this->normalizeQuickReplyTitle((string) ($button['title'] ?? ''));
            $payload = (string) ($button['payload'] ?? '');

            if ($title !== '' && $payload !== '') {
                $map[$title] = $payload;
            }
        }

        return $map;
    }

    /**
     * จัดการ Quick Reply payload
     */
    /**
     * 🚫 (2026-08-21) ด่านแบนสำหรับ "เส้นปุ่ม" — postback / quick reply / ป้ายปุ่มที่หล่นมาเป็นข้อความ
     *
     * เดิมด่านแบนถูกเรียกที่ processMessage() จุดเดียว ซึ่งเส้นปุ่มไม่เคยวิ่งผ่าน
     * ⇒ **คนที่ถูกแบนยังกดปุ่มสั่งบอททำงานได้ครบทุกใบ** รวมปุ่มสร้างบิลและปุ่มพาไปหน้าจ่ายเงิน
     * (เจอตอนตรวจระบบกันสแปม 2026-08-21 — ระบบระงับรั่วทางปุ่มมาตลอด)
     *
     * ⚠️ ลำดับสำคัญ: เช็ค "จ่ายเงินแล้ว" ก่อนเสมอ ห้ามขวางเส้นจ่ายแล้วรอคำทำนาย
     *    (เหตุผลเดียวกับที่ด่านแบนทางข้อความจงใจวางไว้หลัง pendingDelivery)
     *
     * เรียกได้หลายรอบต่อ 1 การกด (postback → handleQuickReply) — ปลอดภัยเพราะ
     * getActiveBan() มีแคชในตัว และ shouldNotify() มีคูลดาวน์ 1 ชม. จึงไม่ส่งข้อความซ้ำ
     *
     * @return bool true = ถูกแบน ให้ caller return ทันที
     */
    protected function buttonBlockedByBan(string $senderId, string $payload = ''): bool
    {
        try {
            if ($this->conversationService?->hasPaidActiveReading($senderId)) {
                return false;
            }

            $activeBan = $this->banService->getActiveBan('facebook', $senderId);

            if ($activeBan === null) {
                return false;
            }

            Log::info('🚫 FB: ผู้ใช้ถูกแบนอยู่ — ไม่ประมวลผลปุ่ม', [
                'user_id' => $senderId,
                'payload' => $payload,
                'ban_id' => $activeBan->id,
            ]);

            if ($this->banService->shouldNotify($activeBan)) {
                try {
                    $this->facebookService->sendMessage(
                        $senderId,
                        $this->banService->buildBanReplyMessage($activeBan)
                    );
                    $this->banService->recordNotification($activeBan);
                } catch (\Throwable $notifyErr) {
                    Log::debug('FB: แจ้งสถานะแบนทางปุ่มไม่สำเร็จ (non-blocking)', [
                        'error' => $notifyErr->getMessage(),
                    ]);
                }
            }

            return true;
        } catch (\Throwable $e) {
            // ด่านเสริมพัง ต้องไม่ทำให้ปุ่มตายทั้งระบบ
            Log::warning('FB: ด่านแบนเส้นปุ่มล้ม (ปล่อยผ่าน)', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 🚦 (2026-08-21) ด่านกดปุ่มรัว — เบรก / เตือน / ระงับ 7 วัน
     *
     * ดูเหตุผลและขั้นบันไดทั้งหมดที่ \App\Services\Fortune\NavFloodGuard
     * ปิดไว้ก่อนโดย default (`enable_nav_flood_guard`) และเริ่มที่โหมด log_only
     *
     * @return bool true = ต้องหยุด ให้ caller return ทันที
     */
    protected function buttonBlockedByFlood(string $senderId, string $payload): bool
    {
        try {
            $result = app(\App\Services\Fortune\NavFloodGuard::class)
                ->check('facebook', $senderId, $payload);

            if ($result['action'] === \App\Services\Fortune\NavFloodGuard::ACTION_PASS) {
                return false;
            }

            if (! empty($result['message'])) {
                try {
                    $this->facebookService->sendMessage($senderId, $result['message']);
                } catch (\Throwable $sendErr) {
                    // ⚠️ ห้าม retry — ยิงซ้ำตอนที่ Meta กำลังจำกัดเรา = ซ้ำเติมตัวเอง
                    Log::debug('FB: ส่งคำเตือนกดปุ่มรัวไม่สำเร็จ (non-blocking)', [
                        'error' => $sendErr->getMessage(),
                    ]);
                }
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('FB: ด่านกดปุ่มรัวล้ม (ปล่อยผ่าน)', [
                'user_id' => $senderId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function handleQuickReply(string $senderId, string $payload): void
    {
        // 🎯 (2026-09-01) quick reply/ปุ่ม = explicit action — ติดธง one-shot ให้
        //   processConversationalMessage ส่ง is_explicit_action ต่อ (parity กับ LINE :1662
        //   ที่ส่งมาตลอด — เดิม FB ไม่เคยส่ง ทำให้ช่วง /aistop ปุ่มโดนด่าน takeover ชั้นในกลืน)
        $this->explicitActionEvent = true;

        // 🚫 (2026-08-21) ครอบ quick reply + ป้ายปุ่มที่หล่นมาเป็นข้อความ
        //   (สองทางนี้ return ที่ processMessage ก่อนถึงด่านแบนเดิมที่บรรทัด ~2620)
        if ($this->buttonBlockedByBan($senderId, $payload)) {
            return;
        }

        // 🚦 (2026-08-21) ด่านกดปุ่มรัว (idempotent — postback ที่ไหลมาทางนี้จะไม่ถูกนับซ้ำ)
        if ($this->buttonBlockedByFlood($senderId, $payload)) {
            return;
        }

        // 🌐 (2026-11-03) FB web-only — whitelist ที่หัวเส้น quick reply
        //    ครอบ quick_reply.payload, ป้ายปุ่มที่ลูกค้าพิมพ์เอง (resolveQuickReplyPayloadFromTitle)
        //    และ postback ที่ตกมาทาง default ของ processPostback
        // 🧾 (2026-11-24) ปุ่ม "ใช้ที่เว็บไซต์" ของกล่องเลือกสิทธิ์สลิป (เผื่อ FB ส่งมาเป็น quick reply)
        if ($this->handleFbChatSlipWebChoice($senderId, $payload)) {
            return;
        }

        if ($this->fbWebOnlyButtonGate($senderId, $payload)) {
            return;
        }

        // 🔀 (2026-07-26) โหมด transfer — quick reply ที่เริ่มดูดวงต้องเข้าตัวดักหน้า
        //    (ปุ่มพวกนี้ไม่ผ่าน processPostback เพราะเป็น quick_reply ของข้อความ)
        if ($this->transferShouldRoute($senderId, $payload)) {
            $this->processConversationalMessage($senderId, 'ดูดวง');

            return;
        }

        if ($payload === 'TRANSFER_GO' || $payload === 'TRANSFER_GO_LINE') {
            $this->processConversationalMessage($senderId, 'ดูดวง');

            return;
        }

        if ($payload === 'TRANSFER_STAY_FB') {
            $this->processConversationalMessage($senderId, 'ทำไม่เป็น');

            return;
        }

        if ($payload === 'TRANSFER_STAY_FB_CONFIRM') {
            $this->transferGrantStayOnFb($senderId);

            return;
        }

        match ($payload) {
            // Quick Replies ใหม่สำหรับ conversational flow
            'DEEP_READING_ACCEPT' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            'DEEP_READING_DECLINE' => $this->processConversationalMessage($senderId, 'ไม่ต้องการ'),
            'DEEP_READING_NO' => $this->processConversationalMessage($senderId, 'ไม่ต้องการ'),

            // Quick Replies หมวดคำทำนาย (ดูดวงฟรี)
            'FORTUNE_LOVE' => $this->processConversationalMessage($senderId, 'ดูดวงความรัก เนื้อคู่ คู่ครอง'),
            'FORTUNE_WORK' => $this->processConversationalMessage($senderId, 'ดูดวงการงาน อาชีพ เลื่อนตำแหน่ง'),
            'FORTUNE_MONEY' => $this->processConversationalMessage($senderId, 'ดูดวงการเงิน รายได้ การลงทุน'),
            'FORTUNE_HEALTH' => $this->processConversationalMessage($senderId, 'ดูดวงสุขภาพ สิ่งที่ต้องระวัง'),
            'FORTUNE_OVERVIEW' => $this->processConversationalMessage($senderId, 'ดูดวงภาพรวมทุกด้าน ความรัก การงาน การเงิน สุขภาพ'),

            // Quick Replies สำหรับเลือกหมวดคำถาม (ดูดวงละเอียด — เก็บทีละข้อ)
            'QUESTION_LOVE' => $this->handleCategoryQuestion($senderId, 'love'),
            'QUESTION_WORK' => $this->handleCategoryQuestion($senderId, 'work'),
            'QUESTION_MONEY' => $this->handleCategoryQuestion($senderId, 'money'),
            'QUESTION_HEALTH' => $this->handleCategoryQuestion($senderId, 'health'),
            'QUESTION_CUSTOM' => $this->sendCustomQuestionPrompt($senderId),

            // Quick Reply ดูคำทำนายล่าสุด
            'VIEW_LAST_READING' => $this->processConversationalMessage($senderId, 'ดูคำทำนาย'),

            // ✅ LINE Invite + Affiliate Share (จาก Rich Templates)
            'LINE_ADD_FRIEND' => $this->handleLineAddFriend($senderId),
            'LINE_INVITE' => $this->handleLineAddFriend($senderId),
            // 💚 (2026-11-14) ปุ่ม "ดูแบบเดิมทางไลน์" ที่ค้างในประวัติแชทหลังปิดธง web-only → ชวนเพิ่มไลน์เหมือนเดิม
            \App\Services\Fortune\WebHandoffCopy::PAYLOAD_LINE_CLASSIC => $this->handleLineAddFriend($senderId),
            'AFFILIATE_SHARE' => $this->processConversationalMessage($senderId, 'แชร์'),

            // 💰 Affiliate Recruitment — Quick Replies จาก comment engagement pitch
            // (FB ส่ง quick_reply.payload เป็น message event ไม่ใช่ postback)
            'AFFILIATE_RECRUIT_YES' => $this->handleAffiliateRecruitYes($senderId),
            'AFFILIATE_RECRUIT_NO' => $this->handleAffiliateRecruitNo($senderId),

            // 🔕 (2026-06-06) ปุ่มในข้อความชวน (invite) — ดูดวงเลย / พัก 7 วัน / ไม่ต้องส่งอีก
            // 🎁 (2026-07-28) + ดูฟรีที่เว็บ — พาไปห้องแชทแม่หมอบนเว็บจันทรา
            'INVITE_FREE_WEB' => $this->handleInviteFreeWeb($senderId),
            // 🌐 (2026-11-03) ปุ่มห้องแม่หมอของ FB web-only ที่ค้างในประวัติแชทหลังปิดธง
            //   ธงเปิด = ด่าน fbWebOnlyButtonGate รับไปก่อนถึงตรงนี้แล้ว
            //   ธงปิด = ทำเหมือน "ดูฟรีที่เว็บ" เดิม (ห้ามตก default ที่ส่ง payload ดิบเข้า AI)
            \App\Services\Fortune\WebHandoffCopy::PAYLOAD_WEB_ROOM,
            \App\Services\Fortune\WebHandoffCopy::PAYLOAD_WEB_ROOM_HOWTO => $this->handleInviteFreeWeb($senderId),
            'INVITE_READ_NOW' => $this->handleInviteReadNow($senderId),
            'INVITE_SNOOZE_7D' => $this->handleInviteSnooze($senderId),
            'INVITE_OPTOUT' => $this->handleInviteOptOut($senderId),

            // 🌙 (2026-07-31) โหมด daily — ปุ่มวันเกิด (DAILY_BDAY_0..7)
            //   ทางหลักของโหมดนี้: ไม่ต้องพึ่ง parser เลย และการกดปุ่มเปิดหน้าต่าง 24 ชม.
            //   ให้เอง → ส่งคำทำนายเต็มกลับได้ทันที
            //   ⚠️ ต้องมี case ที่นี่ ไม่งั้น default จะส่ง payload ดิบเป็น "ข้อความลูกค้า"
            //      เข้า processMessage แล้วบอทตอบมั่ว
            //   🌙 (2026-09-05) _7 = พุธกลางคืน (ราหู) — เพิ่มปุ่มแล้วต้องเพิ่ม case ที่นี่ด้วย
            //      ไม่งั้นปุ่มใหม่ตายทันทีแบบเงียบ ๆ ([[rule_feature_built_but_never_wired]])
            'DAILY_BDAY_0', 'DAILY_BDAY_1', 'DAILY_BDAY_2', 'DAILY_BDAY_3',
            'DAILY_BDAY_4', 'DAILY_BDAY_5', 'DAILY_BDAY_6',
            'DAILY_BDAY_7' => $this->handleDailyBirthdayPick($senderId, $payload),

            // 🔔 (2026-07-31) คนที่เรารู้วันเกิดแล้วกด "ดูดวงวันนี้เลย"
            'DAILY_SHOW_MINE' => $this->handleDailyShowMine($senderId),

            // 🎁 (2026-08-07) ปุ่มคู่ "ฟรี / VIP" — เจ้าของสั่งให้แยกให้ชัดว่าอันไหนเสียเงิน
            //   "กันการกล่าวหาว่าหลอกให้กด" → ปุ่มที่พาไปหน้าจ่ายต้องเขียนว่ามีค่าครูตั้งแต่บนปุ่ม
            //   ฟรี → ถามวันเกิด (ปุ่ม 7 วันโผล่สเต็ปนี้) แล้วส่งคำทำนายฟรี
            //   VIP → ส่ง 'ดูดวง' เข้า flow → เมนูแพคเกจที่บอก "ค่าครู 39/99 บาท"
            'DAILY_FREE_START' => $this->handleDailyFreeStart($senderId),
            'DAILY_VIP_PACKAGES' => $this->processConversationalMessage($senderId, 'ดูดวง'),

            // Quick Replies ที่ mirror Postback payloads จาก Rich Templates
            // ผู้สูงอายุงง → ทั้ง 2 ปุ่มเข้า deep flow ตรงๆ (→ tier menu 39 vs 99)
            'MENU_FORTUNE' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            'MENU_DEEP_FORTUNE' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            // 🩹 (2026-05-08) Single-click fix — ลูกค้ากด 39 / 99 → เข้า flow ตรงไม่ผ่าน tier menu
            //   เดิม: TIER_DEEP_39 → "ดูดวง 39 บาท" → startDeepReadingFlow → tier menu (ต้องกด 2 ครั้ง)
            //   ใหม่: ตั้ง Cache flag forceTier → processMessage จะเช็คที่ top แล้ว skip tier menu
            //
            // 🔄 (2026-05-27 reverted) เลิกตั้ง skip_payment_gate
            //   เดิม (2026-05-25 #4): กดปุ่ม → bypass askPaymentMethod gate → QR ไทยตรง
            //   user feedback ใหม่: "มีคน กด ดูดวง แล้วไม่ให้เลือก วิธีชำระเงิน มันไปสร้างบิลเลย"
            //   ใหม่: กดปุ่ม → ยังคง force_tier (skip intro card) — แต่ askPaymentMethod ทำงานปกติ
            //         ลูกค้าเห็น "💚 QR ไทย / 💳 บัตรเครดิต" → เลือก → ค่อยสร้างบิล
            //   ⚠️ ถ้า payment_mode='sms_only' / 'none' จะข้าม gate (ไม่มี choice) → ไปสร้างบิลปกติ
            //   ⚠️ ถ้า payment_mode='stripe_only' → ข้ามไป Stripe ตรง (ไม่มี choice เช่นกัน)
            'TIER_DEEP_39' => (function () use ($senderId) {
                Cache::put("fortune:force_tier:{$senderId}", 'deep', 30);
                $this->processConversationalMessage($senderId, 'ดูดวง');
            })(),
            'TIER_CELTIC_99' => (function () use ($senderId) {
                Cache::put("fortune:force_tier:{$senderId}", 'celtic', 30);
                $this->processConversationalMessage($senderId, 'ดูดวง');
            })(),
            // 🪬 (2026-06-24) ปุ่มโหมดดูคุณไสย์ 99฿ — force_tier='celtic_blackmagic'
            //   (FCS single-click bypass ตั้ง carrier fortune:force_black_magic แล้ว normalize เป็น celtic)
            'TIER_CELTIC_BLACKMAGIC' => (function () use ($senderId) {
                Cache::put("fortune:force_tier:{$senderId}", 'celtic_blackmagic', 30);
                $this->processConversationalMessage($senderId, 'ดูดวง');
            })(),
            // 🆓 (2026-05-01) ปุ่ม "ดูดวงฟรี" จาก welcome — ส่ง category picker (ไม่ผ่าน tier menu)
            //   ⚠️ legacy — ระบบฟรีแบบเก่า, ค่อยๆ หายไป
            'FORTUNE_FREE' => $this->handleFortuneFreePicker($senderId),
            // 🎁 (2026-05-03) ทำนายฟรี 1 ใบ — ระบบใหม่ (ครั้งแรก/platform)
            //   ส่ง keyword "ทำนายฟรี" → matchesFreeCardKeyword() จับได้ใน processMessage
            //   → startFreeCardFlow() เช็ค first-timer + เปิดสิทธิ์ → จั่วไพ่ + AI ทำนาย
            'FREE_CARD_START' => $this->processConversationalMessage($senderId, 'ทำนายฟรี'),
            // 🌙 (2026-05-03) ลูกค้าปฏิเสธ upsell หลังทำนายฟรี — ส่งไปที่ trait
            'FREE_CARD_DECLINE' => $this->processConversationalMessage($senderId, 'ไม่สนใจ'),
            // 💎 (2026-05-03) Request-Before-Pay confirmation (Deep 39 first-time only)
            'DELIVERY_CONFIRM_YES' => $this->processConversationalMessage($senderId, 'รับคำทำนาย'),
            'DELIVERY_CONFIRM_NO' => $this->processConversationalMessage($senderId, 'ยกเลิก'),
            // 🆕 (2026-05-04) Pay-later reconfirm payloads
            'PAY_LATER_ACK_YES' => $this->processConversationalMessage($senderId, 'ใช่'),
            'PAY_LATER_ACK_NO' => $this->processConversationalMessage($senderId, 'ยกเลิก'),

            // 💳 (2026-05-16) Payment method selection — Stripe gate buttons
            //   user report: ลูกค้ากด "QR ไทย" ใน Celtic 99฿ menu → AI ตอบหลอน "39 บาท"
            //   root cause: default case ส่ง "PAY_METHOD_QR_THAI" raw → handlePaymentMethodSelection
            //              บางเงื่อนไขไม่ match (state race / ไม่ใช่ AWAITING_PAYMENT_METHOD)
            //              → AI fallback hallucinate
            //   fix: translate payload → keyword ชัดเจน "qr ไทย" / "บัตร"
            //        keyword นี้จับได้ทั้ง handlePaymentMethodSelection + maybePresentPaymentInfo
            //        → routing ปลอดภัยกว่าทุก state
            'PAY_METHOD_QR_THAI' => $this->processConversationalMessage($senderId, 'qr ไทย'),
            'PAY_METHOD_STRIPE' => $this->processConversationalMessage($senderId, 'บัตร'),
            'STRIPE_OPEN_CHECKOUT' => $this->processConversationalMessage($senderId, 'STRIPE_OPEN_CHECKOUT'),
            'STRIPE_RESUME' => $this->processConversationalMessage($senderId, 'STRIPE_RESUME'),
            // 🌍 (2026-08-23) เลนบัตรต่างประเทศ — แปลง payload เป็น keyword ชัดเจน
            //   ไม่พึ่ง default pass-through ที่ส่ง payload ดิบเข้า flow (เปราะกับการแก้ชื่อ payload)
            'PAY_METHOD_STRIPE_FOREIGN' => $this->processConversationalMessage($senderId, 'จ่ายบัตร'),
            'CARD_CONFIRM_YES' => $this->processConversationalMessage($senderId, 'ยืนยัน จ่ายบัตร'),
            'CARD_CONFIRM_NO' => $this->processConversationalMessage($senderId, 'ใช้ qr ไทยต่อ'),

            // ✅ ปุ่มจาก Button Templates
            'REPORT_PAYMENT' => $this->processConversationalMessage($senderId, 'แจ้งชำระเงิน'),
            'CANCEL_PAYMENT' => $this->processConversationalMessage($senderId, 'ยกเลิก'),
            // 🛑 (2026-05-15) Cancel-reason prompt postbacks — ลูกค้าตอบ "ติดปัญหาอะไร?"
            'CANCEL_HELP_TRANSFER' => $this->processConversationalMessage($senderId, 'ขอเลขบัญชี'),
            'CANCEL_HELP_ADMIN' => $this->processConversationalMessage($senderId, 'คุยกับแม่หมอ'),
            'CANCEL_CONFIRM_REAL' => $this->processConversationalMessage($senderId, 'ยืนยันยกเลิก'),
            // 🛑 (2026-05-15 v2) cancelled_to_chat → ปุ่ม "คุยกับแม่หมอ"
            'TALK_ADMIN' => $this->processConversationalMessage($senderId, 'คุยกับแม่หมอ'),
            'SHOW_BANK_ACCOUNT' => $this->processConversationalMessage($senderId, 'แสดงบัญชี'),
            'CANCEL_DEEP' => $this->processConversationalMessage($senderId, 'ไม่ต้องการ'),
            // 🛠️ (2026-05-01) CANCEL_FORTUNE จาก tier menu — pre-existing payload ไม่เคยมี handler
            //    ทำให้ปุ่ม ❌ ยกเลิก ใน tier menu ไม่ทำงาน → fix ที่นี่
            'CANCEL_FORTUNE' => $this->processConversationalMessage($senderId, 'ยกเลิก'),
            // 🃏 (2026-05-03) Celtic pick buttons — คนแก่กดปุ่มแทนการพิมพ์
            'CELTIC_READY' => $this->processConversationalMessage($senderId, 'พร้อม'),
            'CELTIC_RESET' => $this->processConversationalMessage($senderId, 'สับใหม่'),
            'CELTIC_CONTINUE' => $this->processConversationalMessage($senderId, 'ถามต่อ'),
            // 🔢 (2026-06-05) ปุ่มเลขคำถามแนะนำต่อยอด → ส่งเลขเข้า flow
            //   → resolveCelticSuggestionPick คืนคำถามเต็มจาก Cache (เผื่อ FB ส่ง payload แทน title)
            'CELTIC_SUGGQ_1' => $this->processConversationalMessage($senderId, '1'),
            'CELTIC_SUGGQ_2' => $this->processConversationalMessage($senderId, '2'),

            // 🌙 (2026-05-23) Celtic end-session 2-step confirm
            //    user spec: "ปุ่มยุติทำนายเปลี่ยนเป็น เลิกทำนายและสรุปผล + ถามก่อนว่าจะเลิกแล้วสรุปเลย
            //                 จริงไหม เพราะบางคนมือไปกดผิด"
            //    CELTIC_END_ASK = กดปุ่มเลิก → ส่ง confirm dialog
            //    CELTIC_END_YES = ยืนยัน → call endCelticSession (Grand Finale)
            //    CELTIC_END_NO  = ยกเลิก → clear flag + กลับ Q&A normal
            'CELTIC_END_ASK' => $this->processConversationalMessage($senderId, 'เลิกทำนายและสรุปผล'),
            'CELTIC_END_YES' => $this->processConversationalMessage($senderId, 'ส่งสรุปเลย'),
            'CELTIC_END_NO' => $this->processConversationalMessage($senderId, 'ขอคุยต่อ'),
            // Backward compat — ลูกค้าที่ FB cache ปุ่มเก่าไว้ (CELTIC_DONE) → เข้าสู่ confirm dialog
            'CELTIC_DONE' => $this->processConversationalMessage($senderId, 'เลิกทำนายและสรุปผล'),

            // 📜 (2026-05-03) Celtic Q&A review — ดูคำตอบที่ผ่านมา (state ไม่เปลี่ยน)
            'CELTIC_VIEW_LIST' => $this->handleCelticViewList($senderId),
            'CELTIC_VIEW_Q1' => $this->handleCelticViewQuestion($senderId, 1),
            'CELTIC_VIEW_Q2' => $this->handleCelticViewQuestion($senderId, 2),
            'CELTIC_VIEW_Q3' => $this->handleCelticViewQuestion($senderId, 3),
            'CELTIC_VIEW_Q4' => $this->handleCelticViewQuestion($senderId, 4),
            'CELTIC_VIEW_Q5' => $this->handleCelticViewQuestion($senderId, 5),
            'CELTIC_VIEW_Q6' => $this->handleCelticViewQuestion($senderId, 6),
            'CELTIC_VIEW_Q7' => $this->handleCelticViewQuestion($senderId, 7),
            'CELTIC_VIEW_Q8' => $this->handleCelticViewQuestion($senderId, 8),
            'CELTIC_VIEW_Q9' => $this->handleCelticViewQuestion($senderId, 9),
            'CELTIC_VIEW_Q10' => $this->handleCelticViewQuestion($senderId, 10),
            // 📅 (2026-05-01) confirm/reject buttons (mirror postback handler)
            'BIRTHDATE_CONFIRM_YES' => $this->processConversationalMessage($senderId, 'ใช่'),
            'BIRTHDATE_CONFIRM_NO' => $this->processConversationalMessage($senderId, 'ไม่ใช่'),
            'QUESTION_CONFIRM_YES' => $this->processConversationalMessage($senderId, 'ใช่'),
            'QUESTION_CONFIRM_NO' => $this->processConversationalMessage($senderId, 'ไม่ตรงคำถาม'),
            // ผู้สูงอายุงง → ปุ่ม "ดูดวงใหม่/ต่อ" → deep flow ตรง
            'NEW_FORTUNE' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            'VIEW_READING' => $this->processConversationalMessage($senderId, 'ดูคำทำนาย'),

            // ✅ Phase A quick reply payloads (จาก FortuneChannelManager getFacebookFallbackQuickReplies)
            'TALK_HUMAN' => $this->processConversationalMessage($senderId, 'คุยกับแม่หมอ'),
            // ผู้สูงอายุงง → ปุ่ม "เริ่มดูดวง" → deep flow ตรง
            'START_FORTUNE' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            'DEEP_FORTUNE' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            'CHECK_STATUS' => $this->processConversationalMessage($senderId, 'เช็คสถานะ'),
            'RESTART' => $this->processConversationalMessage($senderId, 'เริ่มใหม่'),
            'CANCEL' => $this->processConversationalMessage($senderId, 'ยกเลิก'),

            // 🎯 Phase C — ลูกค้าพิมพ์วันเกิดมาก่อน → กดปุ่ม "ดูดวงเชิงลึก" → ใช้วันเกิดที่ cache ไว้
            'DEEP_WITH_BIRTHDATE' => $this->processConversationalMessage($senderId, '__DEEP_WITH_CACHED_BIRTHDATE__'),

            // ✅ Post-reading payloads (จบคำทำนาย → เชิญแชร์/ชวนเพื่อน)
            'VIEW_LATER' => $this->facebookService->sendMessage($senderId, "✨ ได้เลย! เมื่อพร้อมดูแล้ว พิมพ์ 'ดูคำทำนาย' ได้ทุกเมื่อ 🔮"),
            'FORTUNE_EARN_INFO' => $this->handleFortuneEarnInfo($senderId),
            'SHARE_PAGE' => $this->handleSharePage($senderId),

            // Quick Replies เดิม (backward compatibility)
            // ผู้สูงอายุงง → ปุ่ม "ดูดวง" และ "ดูดวงละเอียด" → deep flow เดียวกัน
            // 🔄 (2026-05-27 reverted) เลิกตั้ง skip_payment_gate (เหมือน TIER_DEEP_39/TIER_CELTIC_99)
            //   user feedback: "กด ดูดวง แล้วไม่ให้เลือก วิธีชำระเงิน มันไปสร้างบิลเลย"
            //   เก็บ force_tier ไว้ (skip intro card) — แต่ askPaymentMethod gate ทำงานปกติ
            // 🛡️ (2026-06-03) ปุ่ม "ดูดวง" ทั่วไป → ห้าม set force_tier อีกต่อไป
            //   user: "กดปุ่มดูดวงธรรมดา มันสร้างบิลเลย ไม่ผ่านระบบคัดกรอง ลูกค้าแค่ลองก็มีบิลรก"
            //   เดิม: set force_tier → โดน Single-click bypass (FCS ~line 1031) → สร้างบิลทันที (ข้าม intro)
            //   ใหม่: ส่ง 'ดูดวง' generic → ผ่าน Soft Intro Gate (เห็นราคา+กติกาก่อน) → ลูกค้ากดยืนยัน
            //         "💎 โอนค่าบูชาครู 99฿" (= TIER_CELTIC_99) ค่อยสร้างบิล
            //   หมายเหตุ: ปุ่มยืนยันราคา (TIER_CELTIC_99 / TIER_DEEP_39) ยังตั้ง force_tier ตามเดิม
            //             → force_tier = "ลูกค้าเลือก tier ที่รู้ราคาแล้ว" เท่านั้น (semantic ชัดขึ้น)
            'FORTUNE_BASIC' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            'FORTUNE_DEEP' => $this->processConversationalMessage($senderId, 'ดูดวง'),
            // 🌍 (2026-06-03) ลูกค้าต่างชาติยืนยันว่าจ่ายเงินไทยได้ → ส่ง keyword ไปปลด override (กรณีพิเศษ)
            'FOREIGN_CONFIRM_PAY' => $this->processConversationalMessage($senderId, 'ยืนยันจ่ายเงินไทยได้'),
            'CHECK_REMAINING' => $this->processConversationalMessage($senderId, 'เช็คสิทธิ์'),
            'SUBSCRIBE' => $this->facebookService->sendMessage(
                $senderId,
                $this->settings->getSubscriptionMessage()
            ),
            'HELP' => $this->sendHelpMessage($senderId),

            // 👁️ Follow-page confirmation (safety: postback usually routes via processPostback)
            'FOLLOW_CONFIRMED' => $this->handleFollowConfirmed($senderId),

            default => $this->processConversationalMessage($senderId, $payload),
        };
    }

    // 🗑️ (2026-09-01) ลบ dead code: sendLimitMessage / sendDeepLimitMessage —
    //   ถูกแทนด้วย redirect ไป engagement flow นานแล้ว (0 call site) — audit 2026-09-01

    /**
     * จัดการเมื่อ user กดปุ่มเลือกหมวดคำถาม (Quick Reply)
     *
     * ดึงคำถามสำเร็จรูปจาก CATEGORY_QUESTION_MAP แล้วส่งเข้า conversation
     * เหมือนกับว่า user พิมพ์คำถามเอง
     *
     * @param  string  $senderId  Facebook user ID
     * @param  string  $category  หมวดคำถาม (love, work, money, health)
     */
    protected function handleCategoryQuestion(string $senderId, string $category): void
    {
        try {
            // ดึง active reading เพื่อเช็คคำถามที่เก็บไปแล้ว
            $reading = FortuneReading::where('facebook_user_id', $senderId)
                ->where('conversation_status', FortuneReading::STATUS_COLLECTING_QUESTIONS)
                ->latest()
                ->first();

            $existingQuestions = [];
            if ($reading) {
                $existingQuestions = $reading->getCollectedQuestions();
            }

            // สร้างคำถามจากหมวดที่เลือก (ไม่ซ้ำกับที่เก็บไปแล้ว)
            $question = $this->conversationService->getQuestionForCategory($category, $existingQuestions);

            // ส่งเข้า processConversationalMessage เหมือน user พิมพ์เอง
            $this->processConversationalMessage($senderId, $question);
        } catch (\Exception $e) {
            Log::error('handleCategoryQuestion error: '.$e->getMessage(), [
                'sender_id' => $senderId,
                'category' => $category,
            ]);
            // Fallback: ส่งข้อความแจ้ง
            $this->facebookService->sendMessage($senderId, '🔮 ขอโทษค่ะ ลองกดเลือกอีกครั้งนะคะ ✨');
        }
    }

    /**
     * ส่ง prompt ให้ user พิมพ์คำถามเอง
     *
     * เมื่อ user กดปุ่ม "✏️ พิมพ์เอง" จะส่งข้อความตัวอย่างให้
     *
     * @param  string  $senderId  Facebook user ID
     */
    protected function sendCustomQuestionPrompt(string $senderId): void
    {
        $message = "✏️ *พิมพ์คำถามที่ต้องการถามได้เลยค่ะ*\n\n";
        $message .= "💡 ตัวอย่าง:\n";
        $message .= "• ปีนี้จะมีคู่ครองไหม\n";
        $message .= "• ควรเปลี่ยนงานตอนนี้ไหม\n";
        $message .= "• การเงินช่วงนี้จะเป็นอย่างไร\n\n";
        $message .= 'พิมพ์คำถามมาได้เลยค่ะ 👇';

        $this->facebookService->sendMessage($senderId, $message);
    }

    /**
     * ส่งคำแนะนำการใช้งานพร้อม Quick Reply buttons
     */
    protected function sendHelpMessage(string $userId): void
    {
        // ✅ ใช้ Rich Welcome Template แทนข้อความธรรมดา
        try {
            $richService = new FacebookRichMessageService($this->settings);
            // 🩹 (2026-05-04) pass userId เพื่อตรวจ hasUsedFreeCard → ซ่อนปุ่ม/ข้อความฟรีถ้าใช้แล้ว
            $helpTemplate = $richService->buildWelcomeTemplate('คุณ', $userId);
            $helpQuickReplies = $richService->getQuickRepliesForAction('help');

            if ($helpTemplate && ! empty($helpTemplate['elements'])) {
                $this->facebookService->sendTemplateWithQuickReplies(
                    $userId,
                    [
                        'template_type' => 'generic',
                        'elements' => $helpTemplate['elements'],
                    ],
                    $helpQuickReplies
                );

                return;
            }
        } catch (\Exception $e) {
            Log::warning('sendHelpMessage: Rich Template ล้มเหลว ใช้ fallback', [
                'error' => $e->getMessage(),
            ]);
        }

        // Fallback: ข้อความธรรมดา — gate "ฟรี" ตามสถานะระบบ + ใช้ราคา dynamic
        $freeEnabled = $this->settings->isFreeReadingEnabled();
        $freeDeep = (int) ($this->settings->free_deep_per_day ?? 0);
        $deepPriceText = number_format($this->getDeepReadingPriceFromSettings(), 0);

        $message = "🔮 ระบบดูดวง AI\n\n";
        if ($freeEnabled) {
            $message .= "📌 ดูดวงพื้นฐาน (ฟรี):\n";
        } else {
            $message .= "📌 ดูดวงพื้นฐาน:\n";
        }
        $message .= "พิมพ์: ดูดวง ตามด้วยคำถาม\n";
        $message .= "ตัวอย่าง: ดูดวง เรื่องความรัก, เรื่องการเงิน\n\n";

        if ($this->settings->isDeepReadingEnabled()) {
            $message .= "🌟 ดูดวงเชิงลึก:\n";
            $message .= "พิมพ์: ดูดวง ตามด้วยคำถาม\n";
            $message .= "ราคา {$deepPriceText} บาท/ครั้ง";
            if ($freeDeep > 0) {
                $message .= " (ทดลองฟรี {$freeDeep} ครั้ง/วัน)";
            }
            $message .= "\n\n";
        }

        $message .= "📸 ส่งรูปภาพ:\n";
        $message .= "ส่งรูปพร้อมข้อความ 'ดูดวง'\n";

        // ส่งพร้อม quick reply buttons
        // 🎯 Phase E — เอาปุ่ม "เช็คสิทธิ์" ออก (ซ้ำซ้อน)
        $quickReplies = [
            ['title' => $freeEnabled ? '🔮 ดูดวง' : '🔮 เริ่มดูดวง', 'payload' => 'FORTUNE_BASIC'],
        ];
        if ($this->settings->isDeepReadingEnabled()) {
            $quickReplies[] = ['title' => '🔮 ดูดวง', 'payload' => 'FORTUNE_DEEP'];
        }

        $this->facebookService->sendQuickReplies($userId, $message, $quickReplies);
    }

    /**
     * จัดการเมื่อ user กดปุ่ม "เพิ่มเพื่อน LINE"
     *
     * ส่ง LINE Add-Friend Template พร้อม URL + Quick Replies
     * ถ้าไม่มี LINE configured จะส่งข้อความทั่วไปแทน
     *
     * @param  string  $senderId  Facebook User ID
     */
    /**
     * ส่งข้อมูลการชวนเพื่อน/รับรายได้ พร้อมลิงก์ไปหน้าศึกษา
     */
    protected function handleFortuneEarnInfo(string $senderId): void
    {
        // 🌙 (2026-06-18, user) FB referral/recruit เดิม = กล่องไม่สวย/บัค → ส่งคนที่อยากทำการตลาด/แนะนำเพื่อน
        //   ไปทำผ่าน LINE แทน (LINE มี Flex กราฟฟิก/กล่องสวย + ระบบแนะนำเพื่อนครบ ดูง่ายกว่า FB)
        //   โค้ดเดิม (recruit-link + wealth-guide) ถูกแทนด้วย LINE invite — ดูประวัติ git ถ้าต้องการกู้
        $richService = new FacebookRichMessageService($this->settings);
        $lineUrl = $richService->getLineAddFriendUrl();

        if ($lineUrl) {
            // 🐛 (2026-08-19) ขาด attachment/template ห่อ — sendButtonTemplate ยัด array นี้
            //    ลง `message` ตรง ๆ ⇒ FB ได้รูปแบบที่ไม่ถูก กล่อง+ลิงก์แอดไลน์จึงไม่เคยออก
            $this->facebookService->sendButtonTemplate($senderId, [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'button',
                        'text' => "📢 อยากทำการตลาด / แนะนำเพื่อนรับค่าแนะนำใช่ไหมคะ?\n\n"
                            ."💚 เชิญแอดไลน์ของแม่หมอ — ระบบแนะนำเพื่อน/รับรายได้ ทำผ่าน LINE ได้สะดวกกว่า\n"
                            .'มีกล่องแชร์สวยๆ กราฟฟิกชัด ติดตามยอด/ค่าแนะนำง่าย ✨',
                        'buttons' => [
                            ['type' => 'web_url', 'title' => '💚 แอดไลน์ทำการตลาด', 'url' => $lineUrl],
                            ['type' => 'postback', 'title' => '🔮 ดูดวงต่อ', 'payload' => 'FORTUNE_BASIC'],
                        ],
                    ],
                ],
            ]);

            return;
        }

        // ไม่มี LINE OA ตั้งค่า → ข้อความ fallback
        $this->facebookService->sendMessage(
            $senderId,
            '📢 อยากทำการตลาด/แนะนำเพื่อนรับค่าแนะนำ — ทักแอดมินเพื่อรับช่องทางทำการตลาดผ่าน LINE ได้เลยค่ะ ✨'
        );
    }

    /**
     * แชร์เพจ Facebook ให้เพื่อน
     */
    protected function handleSharePage(string $senderId): void
    {
        $pageId = $this->settings->facebook_page_id ?? null;
        $pageUrl = $pageId ? "https://www.facebook.com/{$pageId}" : config('app.url');

        // 🌙 (2026-05-23) ปรับ wording ตาม toggle — ไม่อ้าง "ดูดวงเชิงลึก" ถ้า Deep ปิด
        $deepEnabledSp = $this->settings->isDeepReadingEnabled();
        $shareTier = $deepEnabledSp ? 'ดูดวงเชิงลึก' : 'ดูดวง';

        // 🐛 (2026-08-19) ขาด attachment/template ห่อ (เหตุผลเดียวกับ handleFortuneEarnInfo)
        $this->facebookService->sendButtonTemplate($senderId, [
            'attachment' => [
                'type' => 'template',
                'payload' => [
                    'template_type' => 'button',
                    'text' => "🙏 ขอบคุณที่ใช้บริการ!\n\n"
                        ."📢 แชร์เพจนี้ให้เพื่อน — ทุกครั้งที่เพื่อนมา{$shareTier} คุณได้ค่าแนะนำเข้า Wallet",
                    'buttons' => [
                        ['type' => 'web_url', 'title' => '📤 แชร์เพจให้เพื่อน', 'url' => $pageUrl],
                        ['type' => 'postback', 'title' => '📢 ดูวิธีรับรายได้', 'payload' => 'FORTUNE_EARN_INFO'],
                        ['type' => 'postback', 'title' => '🔮 ดูดวงใหม่', 'payload' => 'FORTUNE_BASIC'],
                    ],
                ],
            ],
        ]);
    }

    protected function handleLineAddFriend(string $senderId): void
    {
        try {
            $richService = new FacebookRichMessageService($this->settings);
            $lineUrl = $richService->getLineAddFriendUrl();

            if ($lineUrl) {
                // ส่ง LINE Invite Template
                $lineTemplate = $richService->buildLineInviteTemplate();
                if ($lineTemplate) {
                    $this->facebookService->sendButtonTemplate($senderId, $lineTemplate);
                } else {
                    // Fallback: ส่ง URL โดยตรง
                    $this->facebookService->sendMessage(
                        $senderId,
                        "💚 เพิ่มเพื่อน LINE เพื่อดูดวงแบบสวยงาม!\n\n".
                        "👉 {$lineUrl}\n\n".
                        '✨ ดูดวง Flex Message สวยๆ ได้ที่ LINE ค่ะ'
                    );
                }
            } else {
                // ไม่มี LINE configured — แนะนำดูดวงผ่าน Facebook ต่อ
                $quickReplies = $richService->getQuickRepliesForAction('declined');
                $this->facebookService->sendQuickReplies(
                    $senderId,
                    "🔮 ดูดวงต่อได้เลยค่ะ!\n\nพิมพ์คำถามมาได้เลย หรือเลือกจากปุ่มด้านล่าง 👇",
                    $quickReplies
                );
            }

            Log::info('💚 LINE Add Friend: ส่ง invite สำเร็จ', [
                'sender_id' => $senderId,
                'has_line_url' => ! empty($lineUrl),
            ]);
        } catch (\Exception $e) {
            Log::error('handleLineAddFriend error: '.$e->getMessage(), [
                'sender_id' => $senderId,
            ]);
            $this->facebookService->sendMessage(
                $senderId,
                "🔮 ขอโทษค่ะ ลองพิมพ์ 'ดูดวง' เพื่อเริ่มต้นใหม่นะคะ ✨"
            );
        }
    }

    /**
     * 🚫 (2026-04-28) Anti-spam guard
     *
     * คืน true เมื่อควร silence (ไม่ตอบ — แต่ log)
     *
     * Strike rules (เก็บใน Cache 1 ชั่วโมง):
     *   1. ส่ง attachment + ไม่มี text + ไม่มี active reading → +1 strike
     *      (ถ้ามี active reading + payment pending → handleSlipImageOnly แทน — ไม่นับ)
     *   2. ข้อความมี URL → +1 strike (ลิงก์ภายนอก = สแปม spam-y)
     *   3. ข้อความเหมือนเดิมกับ 2 turn ก่อน → +1 strike (echo spam)
     *
     * เมื่อ strike >= 5 ภายใน 1 ชม. → silence (return true เสมอจนกว่าจะ expire)
     */
    /**
     * 🎯 (2026-05-02 — ปรับใหม่) Spam guard — แยก flood จากแชทปกติ
     *
     * user feedback: "การ block ที่บอกว่าส่งข้อความเยอะเกินไป ควรเป็น flood จงใจ
     *                ไม่ใช่การพูดคุยปกติ ต้องดูให้ออก"
     *
     * เกณฑ์ใหม่ (ทุกอันต้องเป็น "เร็วมาก/บ่อยมาก" ในช่วงเวลาสั้น — ไม่ใช่นานๆ ทีละครั้ง):
     *   1. RATE FLOOD: ส่ง > 10 messages ภายใน 30s = ตั้งใจ flood (ปกติคนพิมพ์ ~3-5/30s)
     *   2. REPEAT FLOOD: ส่งข้อความเดียวกัน ≥ 3 ครั้งติด ภายใน 30s
     *   3. SPAM URL: text มี URL ที่ไม่ใช่ domain ของเรา (link ภายนอก = สแปม)
     *
     * เกณฑ์เก่าที่ลบออก (เพราะ block ลูกค้าปกติ):
     *   ❌ Sticker/attachment เปล่า → คนแก่ส่งบ่อย ไม่ใช่ spam
     *   ❌ Same text ในช่วง 10 นาที → ลูกค้าพิมพ์ "ดูดวง" 2-3 ครั้งในวันเดียวกันเป็นเรื่องปกติ
     *   ❌ Strike accumulator 1 ชม. → ทำให้ลูกค้าค้าง strike จาก request เก่า
     *
     * Silence: 5 นาที (ลดจาก 1 ชม.) — ถ้าคน flood จริงๆ จะหายไปเอง,
     *   ลูกค้าปกติจะ recover ได้เร็ว
     */
    protected function isUserSpamming(string $senderId, string $text, array $attachments): bool
    {
        $silencedKey = "fortune:spam:silenced:{$senderId}";

        // ถ้า silenced อยู่ → ยังคง block จนกว่าจะหมดเวลา
        if (Cache::has($silencedKey)) {
            return true;
        }

        $now = time();
        $reason = null;

        // 🚨 Rule 1: RATE FLOOD — > 10 messages ใน 30s = ตั้งใจ flood
        $rateKey = "fortune:spam:rate:{$senderId}";
        $rateLog = Cache::get($rateKey, []);
        $rateLog = array_values(array_filter($rateLog, fn ($t) => ($now - $t) < 30));
        $rateLog[] = $now;
        Cache::put($rateKey, $rateLog, 60);
        if (count($rateLog) > 10) {
            $reason = 'rate_flood (>10 msg/30s)';
        }

        // 🚨 Rule 2: REPEAT FLOOD — ส่งข้อความเดียวกัน ≥ 3 ครั้งติด ใน 30s
        // 🆎 (2026-05-06) ยกเว้น state-expected inputs (กัน false-positive คนแก่กดซ้ำ)
        //   เช่น "พร้อม" "ใช่" "ไม่ใช่" — ลูกค้าอาจกดซ้ำเพราะคิดว่าบอทไม่ตอบ
        $stateExpectedInputs = [
            'พร้อม', 'ใช่', 'ไม่ใช่', 'ใช่เลย', 'ไม่', 'ตกลง', 'ok', 'OK',
            'ดูดวง', 'เริ่มถามคำถาม', 'พอแค่นี้', 'พอ', 'หยุด',
            'อ่านคำทำนาย', 'รับคำทำนาย', 'ยกเลิก',
            'ດວງ', 'ແມ່ນ', 'ບໍ່', 'ພ້ອມ', // Lao
        ];
        $normalizedText = trim($text);
        $isStateInput = in_array($normalizedText, $stateExpectedInputs, true)
            || mb_strlen($normalizedText) <= 4; // ข้อความสั้นมาก ≤ 4 chars = น่าจะเป็น state input

        if ($reason === null && ! empty($normalizedText) && mb_strlen($text) > 1 && ! $isStateInput) {
            $repeatKey = "fortune:spam:repeat:{$senderId}";
            $cached = Cache::get($repeatKey, ['text' => '', 't' => 0, 'count' => 0]);

            if ($cached['text'] === $text && ($now - $cached['t']) < 30) {
                $newCount = $cached['count'] + 1;
                Cache::put($repeatKey, [
                    'text' => $text, 't' => $now, 'count' => $newCount,
                ], 60);
                if ($newCount >= 3) {
                    $reason = 'repeat_flood (3x same text/30s)';
                }
            } else {
                Cache::put($repeatKey, [
                    'text' => $text, 't' => $now, 'count' => 1,
                ], 60);
            }
        }

        // 🚨 Rule 3: SPAM URL — link ภายนอก (ไม่ใช่ domain ของเรา)
        if ($reason === null && ! empty($text)) {
            // ใช้ negative lookahead — ละเว้น domain ของเรา
            if (preg_match('#https?://(?!(www\.)?(main\.)?thaiprompt\.online)|t\.me/|bit\.ly/|tinyurl\.com#i', $text)) {
                $reason = 'spam_url (external link)';
            }
        }

        // 🚨 Rule 3b (2026-08-08): ลิงก์ที่มาจากปุ่ม "แชร์ไป Messenger"
        //   FB ส่งมาเป็น attachments:[{type:"fallback",payload:{url}}] โดย message.text ว่างเปล่า
        //   → Rule 3 ที่อ่านแต่ $text มองไม่เห็นเลย (เคสจริง PSID 27713676774998286 ยิง 13 ครั้งใน 11 นาที)
        //   ⚠️ อ่าน payload.url เฉพาะ type=fallback — ห้ามอ่านของ image/video/file
        //      เพราะนั่นคือ URL ของ CDN Facebook (รูปที่ลูกค้าอัพเอง เช่น "สลิป")
        if ($reason === null) {
            foreach ($attachments as $att) {
                if (! is_array($att) || ($att['type'] ?? '') !== 'fallback') {
                    continue;
                }

                $attUrl = $att['payload']['url'] ?? null;
                if (is_string($attUrl) && $attUrl !== ''
                    && preg_match('#https?://(?!(www\.)?(main\.)?thaiprompt\.online)|t\.me/|bit\.ly/|tinyurl\.com#i', $attUrl)) {
                    $reason = 'spam_url (shared link attachment)';
                    break;
                }
            }
        }

        // ไม่ trigger rule ใด → แชทปกติ ไม่ block
        if ($reason === null) {
            return false;
        }

        // Silence 5 นาที (ลดจาก 1 ชม. — ลูกค้าปกติ recovery ได้)
        Cache::put($silencedKey, true, now()->addMinutes(5));
        Log::warning('🚫 Fortune spam guard: silenced 5 min', [
            'sender_id' => $senderId,
            'reason' => $reason,
            'text_preview' => mb_substr($text, 0, 80),
            'rate_count' => count($rateLog),
        ]);

        return true;
    }
}
