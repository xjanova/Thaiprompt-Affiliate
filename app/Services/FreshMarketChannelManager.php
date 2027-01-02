<?php

namespace App\Services;

use App\Exceptions\FreshMarketException;
use App\Exceptions\RiderJobException;
use App\Models\FreshMarketConversation;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketReferral;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Rider;
use App\Models\User;
use App\Models\Wallet;
use App\Services\FreshMarketBot\GoodsLexicon;
use App\Services\FreshMarketBot\MaleVoice;
use App\Services\FreshMarketBot\MarketIntent;
use App\Services\FreshMarketBot\MarketKnowledge;
use App\Services\FreshMarketBot\MarketLinkGuide;
use App\Services\FreshMarketBot\MarketProductFinder;
use App\Services\FreshMarketBot\MarketReplies;
use App\Services\FreshMarketBot\MarketTopics;
use App\Services\Media\ImageTooLargeException;
use App\Support\Shop\ShopDeclineReasons;
use App\Support\TransactionGuard;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * FreshMarketChannelManager - จัดการการสนทนาตลาดไทยพร้อม
 *
 * State Machine v2: Dispatcher Pattern
 * route ตาม {state}:{inputType} ไปหา handler เฉพาะ
 *
 * บอทรู้ชัดเจนว่ากำลังทำอะไร ยูสเซอร์กำลังทำอะไร
 * ทุกสถานะมี handler แยก + error recovery + timeout
 */
class FreshMarketChannelManager
{
    /** คำลงท้ายสุภาพท้ายข้อความ (ต่อกันได้หลายคำ เช่น "นะคะ") */
    private const POLITE_ENDINGS = '(?:\s*(?:ค่ะ|คะ่|คะ|ค่า|ครับผม|ครับ|คร้าบ|คับ|ฮะ|จ้ะ|จ๊ะ|จ้า|นะ|น้า|เลย|ๆ))+';

    /** ลิงก์ที่ AI เลือกได้ทุกคำถาม (นอกเหนือจากลิงก์ของหัวข้อที่ถาม) */
    private const COMMON_LINKS = ['market_home', 'shop_register', 'rider_register', 'wallet', 'referral', 'online_shop', 'app', 'faq', 'contact'];

    /** คำที่ใช้แก้ใบสรุปคำสั่งซื้อ */
    private const EDIT_REVIEW_WORDS = ['แก้ไข', 'edit', 'เปลี่ยนจำนวน'];

    /** รูปสินค้าต่อหนึ่งรายการที่ลงขายผ่าน LINE */
    private const MAX_LISTING_PHOTOS = 5;

    protected FreshMarketSetting $settings;

    protected FreshMarketAIService $aiService;

    protected FreshMarketService $marketService;

    protected FreshMarketLineService $lineService;

    protected ?MarketReplies $replies = null;

    public function __construct(?FreshMarketSetting $settings = null)
    {
        $this->settings = $settings ?? FreshMarketSetting::getSettings();
        $this->aiService = new FreshMarketAIService($this->settings);
        $this->marketService = new FreshMarketService;
        $this->lineService = new FreshMarketLineService($this->settings);
    }

    // ╔══════════════════════════════════════════╗
    // ║  MAIN ENTRY POINTS                       ║
    // ╚══════════════════════════════════════════╝

    /**
     * ประมวลผลข้อความจากผู้ใช้
     */
    public function processMessage(string $lineUserId, string $message, array $extra = []): array
    {
        $conversation = FreshMarketConversation::getOrCreate($lineUserId);
        $replyToken = $extra['reply_token'] ?? null;

        // 1. เช็ค timeout
        $timeoutResult = $this->checkAndHandleTimeout($conversation);
        if ($timeoutResult) {
            if ($replyToken) {
                $this->sendReply($replyToken, $timeoutResult);
            }

            return $timeoutResult;
        }

        // 1.4 ร้านกำลังตอบว่าปฏิเสธออเดอร์เพราะอะไร
        if ($answer = $this->answerDeclineQuestion($conversation, $message)) {
            if ($replyToken) {
                $this->sendReply($replyToken, $answer);
            }

            return $answer;
        }

        // 1.5 ตอบคำถาม "ยืนยันยกเลิกออเดอร์ไหมคะ?" ด้วยการพิมพ์ (มาก่อนใบสรุปที่ค้างอยู่ — ไม่งั้น "ยืนยัน" กลายเป็นสั่งของอีกอย่าง)
        if ($answer = $this->answerCancelQuestion($conversation, $message)) {
            if ($replyToken) {
                $this->sendReply($replyToken, $answer);
            }

            return $answer;
        }

        // 2. เช็คคำสั่ง "ยกเลิก" (ทุกสถานะ)
        if ($this->isCancel($message)) {
            $result = $this->cancelByText($conversation, $message);
            if ($replyToken) {
                $this->sendReply($replyToken, $result);
            }

            return $result;
        }

        // 3. เช็ค referral token (ทุกสถานะ)
        if (preg_match('/^ref_([A-Za-z0-9]{32})$/i', trim($message), $matches)) {
            $result = $this->handleReferralToken($lineUserId, $matches[1], $conversation);
            if ($replyToken) {
                $this->sendReply($replyToken, $result);
            }

            return $result;
        }

        // 4. เช็คคำสั่งพิเศษ (เฉพาะ idle หรือ search_browsing เท่านั้น)
        //    ถ้าอยู่ระหว่าง flow อื่น → ไม่ hijack ข้อความ (ป้องกันพิมพ์ "ซื้อ" ใน listing_details แล้วโดนดึง)
        $isCommandAllowed = in_array($conversation->conversation_state, [
            FreshMarketConversation::STATE_IDLE,
            FreshMarketConversation::STATE_SEARCH_LOCATION,
            FreshMarketConversation::STATE_SEARCH_BROWSING,
            FreshMarketConversation::STATE_ORDER_TRACKING,
        ]);

        // ระหว่างสั่งซื้อ รับเฉพาะ "สถานะ" (ดูออเดอร์ก่อนหน้าได้ ใบที่กำลังสั่งไม่หาย)
        $isOrdering = in_array($conversation->conversation_state, [
            FreshMarketConversation::STATE_ORDER_QUANTITY,
            FreshMarketConversation::STATE_ORDER_REVIEW,
        ], true);

        if ($isCommandAllowed || $isOrdering) {
            $command = $this->detectCommand($message);
            if ($command && ($isCommandAllowed || $command === 'track_order')) {
                // ล้าง AI chat context เมื่อเปลี่ยนคำสั่ง
                $conversation->clearFlowContext('ai_chat');

                $result = $this->handleCommand($command, $lineUserId, $conversation, $extra);
                if ($replyToken) {
                    $this->sendReply($replyToken, $result);
                }

                return $result;
            }
        }

        // 5. บันทึกข้อความผู้ใช้
        $conversation->addMessage('user', $message);

        // 6. Dispatch ตาม state
        $result = $this->dispatchByState($conversation, 'text', $message, $extra);

        // 7. บันทึกคำตอบ + ส่งกลับ
        if (! empty($result['text'])) {
            // log_text = ฉบับไม่มีที่อยู่/พิกัด (ประวัติแชทถูกส่งให้ AI ภายนอกอ่านต่อ)
            $conversation->addMessage('assistant', $result['log_text'] ?? $result['text'], $result['metadata'] ?? []);
        }

        if ($replyToken) {
            $this->sendReply($replyToken, $result);
        }

        return $result;
    }

    /**
     * ประมวลผลรูปภาพ
     */
    public function processImage(string $lineUserId, string $messageId, array $extra = []): array
    {
        $conversation = FreshMarketConversation::getOrCreate($lineUserId);
        $replyToken = $extra['reply_token'] ?? null;

        // เช็ค timeout
        $timeoutResult = $this->checkAndHandleTimeout($conversation);
        if ($timeoutResult) {
            if ($replyToken) {
                $this->sendReply($replyToken, $timeoutResult);
            }

            return $timeoutResult;
        }

        $this->forgetCancelQuestion($conversation);

        // ต้องใช้รูปจริงเฉพาะตอนลงขาย — ขั้นอื่นตอบได้เลย ไม่ดาวน์โหลดและไม่เก็บไฟล์ (อาจเป็นสลิปหรือรูปส่วนตัวของผู้ซื้อ)
        $result = $this->photoIsForListing($conversation)
            ? $this->receiveListingPhoto($conversation, $messageId, $extra)
            : $this->dispatchByState($conversation, 'image', '', $extra);

        if ($replyToken) {
            $this->sendReply($replyToken, $result);
        }

        return $result;
    }

    /**
     * รูปที่ส่งมาตอนนี้เป็นรูปสินค้าที่ต้องเก็บหรือไม่
     */
    protected function photoIsForListing(FreshMarketConversation $conversation): bool
    {
        return match ($conversation->conversation_state ?? FreshMarketConversation::STATE_IDLE) {
            FreshMarketConversation::STATE_IDLE => $this->canListRightAway($conversation),
            FreshMarketConversation::STATE_LISTING_PHOTOS,
            // ครบแล้ว = แค่บอกว่าเต็ม ไม่ต้องเก็บไฟล์ที่ไม่มีใครใช้
            FreshMarketConversation::STATE_LISTING_DETAILS => count($conversation->getFlowContext('listing')['images'] ?? []) < self::MAX_LISTING_PHOTOS,
            default => false,
        };
    }

    /**
     * มีร้านที่ผ่านด่านเดียวกับการพิมพ์ "ลงขาย" แล้ว (ยืนยันเบอร์แล้ว ไม่ถูกระงับ) — ไม่สร้างร้านให้
     */
    protected function canListRightAway(FreshMarketConversation $conversation): bool
    {
        $seller = ($conversation->seller_id ? FreshMarketSeller::find($conversation->seller_id) : null)
            ?? FreshMarketSeller::findByLineUserId($conversation->line_user_id);

        return $seller !== null && $seller->is_active && ! $seller->is_suspended && $seller->phone_verified_at !== null;
    }

    /**
     * ดาวน์โหลดรูปสินค้าจาก LINE → ย่อเก็บ → เพิ่มเข้ารายการที่กำลังลงขาย
     *
     * รูปเดียวพังต้องได้คำตอบเสมอ และรูป/ข้อความถัดไปต้องทำต่อได้ (สถานะการลงขายไม่เปลี่ยน)
     */
    protected function receiveListingPhoto(FreshMarketConversation $conversation, string $messageId, array $extra): array
    {
        $content = $this->lineService->getMessageContent($messageId);
        if (! $content) {
            return ['text' => 'ขอโทษครับ ไม่สามารถรับรูปภาพได้ กรุณาลองส่งใหม่อีกครั้งครับ 🙏'];
        }

        try {
            $imageUrl = '/storage/'.app(ImageUploadService::class)->uploadFromContent($content, 'fresh-market');
        } catch (ImageTooLargeException $e) {
            return ['text' => '⚠️ '.$e->getMessage().'ครับ'];
        } catch (\Throwable $e) {
            // \Throwable: เดิมจับแค่ \Exception แล้วเรียกคำสั่งที่ไม่มีอยู่ (\Error) → หลุดไปทั้งคำขอ ลูกค้าไม่ได้คำตอบเลย
            Log::error('FreshMarket: เก็บรูปจาก LINE ล้มเหลว', ['error' => $e->getMessage(), 'message_id' => $messageId]);

            return ['text' => 'ขอโทษครับ เปิดรูปนี้ไม่ได้ กรุณาส่งใหม่ หรือลองส่งรูปอื่นครับ 🙏'];
        }

        // ส่งหลายรูปพร้อมกัน LINE ยิงมาหลายคำขอพร้อมกันได้ → เพิ่มทีละรูปบนค่าล่าสุด ไม่งั้นรูปทับกันหาย
        $add = fn (): array => $this->dispatchByState($conversation->refresh(), 'image', $imageUrl, $extra);

        try {
            return Cache::lock("fm_listing_photo:{$conversation->id}", 20)->block(10, $add);
        } catch (LockTimeoutException $e) {
            return $add();
        }
    }

    /**
     * ประมวลผลพิกัด GPS
     */
    public function processLocation(string $lineUserId, float $lat, float $lng, array $extra = []): array
    {
        $conversation = FreshMarketConversation::getOrCreate($lineUserId);
        $replyToken = $extra['reply_token'] ?? null;

        // เช็ค timeout
        $timeoutResult = $this->checkAndHandleTimeout($conversation);
        if ($timeoutResult) {
            if ($replyToken) {
                $this->sendReply($replyToken, $timeoutResult);
            }

            return $timeoutResult;
        }

        $this->forgetCancelQuestion($conversation);

        // อัพเดทพิกัดเฉพาะ state ที่เกี่ยวข้องกับการค้นหา (ป้องกัน context pollution)
        $searchStates = [
            FreshMarketConversation::STATE_IDLE,
            FreshMarketConversation::STATE_SEARCH_LOCATION,
            FreshMarketConversation::STATE_SEARCH_BROWSING,
            FreshMarketConversation::STATE_ORDER_SELECT,
            FreshMarketConversation::STATE_ORDER_QUANTITY,
        ];
        if (in_array($conversation->conversation_state, $searchStates)) {
            $conversation->updateSearchLocation($lat, $lng);
        }

        // Dispatch ตาม state
        $result = $this->dispatchByState($conversation, 'location', ['lat' => $lat, 'lng' => $lng], $extra);

        if ($replyToken) {
            $this->sendReply($replyToken, $result);
        }

        return $result;
    }

    /**
     * ผู้ใช้เพิ่มเพื่อน (Follow) → สร้างบัญชีผู้ใช้ (ผู้ซื้อ) อัตโนมัติ
     *
     * (2026-09-25) ไม่สร้างร้านค้า/สมาชิก MLM ให้ทุกคนที่เพิ่มเพื่อนอีกแล้ว
     * - ร้านค้าสร้างเมื่อผู้ใช้เลือก "ลงขาย" เอง (หรือสมัครผู้ขายบนเว็บ/แอป)
     * - ระบบแนะนำเพื่อนใช้ค่าแนะนำคงที่แทนสายงาน MLM
     */
    public function handleFollow(string $lineUserId, array $extra = []): void
    {
        $replyToken = $extra['reply_token'] ?? null;

        // 1. ดึง LINE Profile
        $profile = $this->lineService->getUserProfile($lineUserId);
        $displayName = $profile['displayName'] ?? $profile['name'] ?? 'ผู้ใช้ใหม่';
        $pictureUrl = $profile['pictureUrl'] ?? $profile['picture_url'] ?? null;

        // 2. สร้าง/อัปเดตบัญชีผู้ใช้ (ไม่สร้างร้าน ไม่สร้าง MLM)
        $result = $this->autoRegisterUser($lineUserId, $displayName, $pictureUrl);

        // 3. สร้าง/อัพเดท conversation
        $conversation = FreshMarketConversation::getOrCreate($lineUserId);
        if ($result['user']) {
            $conversation->update([
                'user_id' => $result['user']->id,
                'seller_id' => $result['seller']?->id,
            ]);
        } elseif (! $result['is_new']) {
            // Auto-register ล้มเหลว — log แต่ยังส่ง welcome ได้
            Log::warning('FreshMarket: handleFollow - auto-register failed, sending welcome without account', [
                'line_user_id' => $lineUserId,
            ]);
        }

        // 4. มาจากลิงก์แนะนำ (ส่ง token มาก่อนเพิ่มเพื่อน) → ผูกบัญชีผู้ใช้ (ค่าแนะนำจ่ายตอนสั่งซื้อสำเร็จครั้งแรก)
        $referral = FreshMarketReferral::findByReferredLineUser($lineUserId);
        if ($referral && $result['user'] && (int) $referral->referrer_user_id !== (int) $result['user']->id) {
            $referral->update([
                'referred_user_id' => $referral->referred_user_id ?? $result['user']->id,
                'status' => 'followed',
            ]);
        }

        // 5. ส่ง welcome message พร้อมปุ่มเมนู (replyMessage = ฟรี!)
        $greeting = $displayName !== 'ผู้ใช้ใหม่' ? " คุณ{$displayName}" : '';
        $template = $this->settings->greeting_message_template
            ?? "สวัสดีครับ{name}! ยินดีต้อนรับสู่ตลาดไทยพร้อม 🏪\n\n✅ สมัครสมาชิกอัตโนมัติเรียบร้อยแล้วครับ\n\nเลือกสิ่งที่ต้องการได้เลยนะครับ:";
        // ข้อความที่แอดมินเก็บไว้อาจเป็นเสียงผู้หญิงของเดิม → พี่ตลาดพูดเป็นผู้ชายเสมอ (แปลงก่อนใส่ชื่อลูกค้า)
        $welcomeMessage = str_replace('{name}', $greeting, MaleVoice::guard($template));

        $welcomeResult = $this->buildGreetingWithButtons($conversation);
        $welcomeResult['text'] = $welcomeMessage;

        if ($replyToken) {
            $this->sendReply($replyToken, $welcomeResult);
        }

        Log::info('FreshMarket: Auto-registered on follow', [
            'line_user_id' => $lineUserId,
            'display_name' => $displayName,
            'user_id' => $result['user']?->id,
            'seller_id' => $result['seller']?->id,
            'is_new' => $result['is_new'],
        ]);
    }

    /**
     * Auto-register: สร้างบัญชีผู้ใช้จาก LINE (ผู้ซื้อ) — ร้านเดิม (ถ้ามี) แค่ดึงมาผูก ไม่สร้างใหม่
     *
     * @return array{user: ?User, seller: ?FreshMarketSeller, is_new: bool}
     */
    protected function autoRegisterUser(string $lineUserId, string $displayName, ?string $pictureUrl): array
    {
        // เช็คว่ามี User อยู่แล้ว
        $existingUser = User::where('line_user_id', $lineUserId)->first();
        if ($existingUser) {
            // อัพเดท LINE profile ล่าสุด
            $existingUser->update(array_filter([
                'line_display_name' => $displayName,
                'line_picture_url' => $pictureUrl,
            ]));

            $seller = FreshMarketSeller::where('user_id', $existingUser->id)->first()
                ?? FreshMarketSeller::findByLineUserId($lineUserId);

            return [
                'user' => $existingUser,
                'seller' => $seller,
                'is_new' => false,
            ];
        }

        try {
            // สร้างเฉพาะบัญชีผู้ใช้ (ผู้ซื้อ) — ร้านค้าสร้างเมื่อเลือก "ลงขาย" เอง
            $user = User::createBotProvisioned([
                'name' => $displayName,
                'email' => "line_{$lineUserId}@thaiprompt.local",
                'password' => Hash::make(Str::random(16)),
                'line_user_id' => $lineUserId,
                'line_display_name' => $displayName,
                'line_picture_url' => $pictureUrl,
                'line_verified' => true,
                'line_linked_at' => now(),
            ]);

            return [
                'user' => $user,
                'seller' => null,
                'is_new' => true,
            ];
        } catch (\Exception $e) {
            Log::error('FreshMarket: Auto-register failed', [
                'line_user_id' => $lineUserId,
                'error' => $e->getMessage(),
            ]);

            return ['user' => null, 'seller' => null, 'is_new' => false];
        }
    }

    /**
     * ผู้ใช้ลบเพื่อน (Unfollow)
     */
    public function handleUnfollow(string $lineUserId): void
    {
        Log::info('FreshMarket: User unfollowed', ['line_user_id' => $lineUserId]);
    }

    /**
     * จัดการ Postback (กดปุ่ม Flex)
     */
    public function handlePostback(string $lineUserId, string $data, array $extra = []): void
    {
        $replyToken = $extra['reply_token'] ?? null;
        $conversation = FreshMarketConversation::getOrCreate($lineUserId);

        parse_str($data, $params);
        $action = $params['action'] ?? '';

        // ปุ่มบนใบสรุปหมดเวลาเท่ากับการพิมพ์ตอบ (เดิมกดการ์ดค้างข้ามวันก็ยังสั่งได้)
        if (in_array($action, ['confirm_order', 'edit_order'], true)
            && $conversation->conversation_state === FreshMarketConversation::STATE_ORDER_REVIEW
            && ($expired = $this->checkAndHandleTimeout($conversation))) {
            if ($replyToken) {
                $this->sendReply($replyToken, $expired);
            }

            return;
        }

        $this->forgetCancelQuestion($conversation);

        $result = match ($action) {
            'menu' => $this->handleMenuPostback($lineUserId, $params, $conversation),
            'order' => $this->handleOrderSelectPostback($lineUserId, $params, $conversation),
            'confirm_listing' => $this->handleListingConfirmPostback($conversation),
            'edit_listing' => $this->handleListingEditPostback($conversation),
            'confirm_order' => $this->handleConfirmOrderPostback($lineUserId, $params, $conversation),
            'cancel_order' => $this->handleCancelOrderPostback($lineUserId, $params, $conversation),
            'edit_order' => $this->handleEditOrderPostback($conversation),
            'track_order' => $this->handleTrackOrderPostback($lineUserId, $params, $conversation),
            'buyer_cancel_order' => $this->handleBuyerCancelOrderPostback($params, $conversation),
            'sell_more' => $this->handleSellMorePostback($conversation),
            'seller_orders' => $this->buildSellerOrdersReply($conversation),
            'seller_order' => $this->handleSellerOrderPostback($params, $conversation),
            'shop_open' => $this->handleShopOpenPostback($conversation),
            'rider_accept_job' => $this->handleRiderAcceptJobPostback($lineUserId, $params),
            'rider_reject_job' => $this->handleRiderRejectJobPostback($lineUserId, $params),
            default => $this->buildGreetingWithButtons($conversation),
        };

        if ($replyToken && $result) {
            $this->sendReply($replyToken, $result);
        }
    }

    /**
     * จัดการ postback จากเมนูปุ่มหลัก
     */
    protected function handleMenuPostback(string $lineUserId, array $params, FreshMarketConversation $conversation): array
    {
        $choice = $params['choice'] ?? '';

        return match ($choice) {
            'buy' => $this->handleCommand('buy', $lineUserId, $conversation, []),
            'sell' => $this->handleCommand('sell', $lineUserId, $conversation, []),
            'rider' => $this->handleCommand('rider', $lineUserId, $conversation, []),
            // โหมดคุยกับ AI ทำงานในสถานะ idle เท่านั้น → ใช้ทางเดียวกับการพิมพ์ (เดิมกดตอนติดตามออเดอร์แล้วถามอะไรก็ได้แต่สถานะออเดอร์)
            'chat_ai' => $this->handleCommand('chat_ai', $lineUserId, $conversation, []),
            'help' => $this->handleCommand('help', $lineUserId, $conversation, []),
            'back_to_menu' => $this->backToMenu($conversation),

            // ===== Rider Registration: ประเภทไรเดอร์ =====
            'rider_type_delivery' => $this->handleRiderRegister_Text($conversation, '1', []),
            'rider_type_service' => $this->handleRiderRegister_Text($conversation, '2', []),
            'rider_type_both' => $this->handleRiderRegister_Text($conversation, '3', []),

            // ===== Rider Registration: หมวดหมู่งาน =====
            'rider_cat_fresh' => $this->handleRiderCategory_Text($conversation, '1', []),
            'rider_cat_food' => $this->handleRiderCategory_Text($conversation, '2', []),
            'rider_cat_doc' => $this->handleRiderCategory_Text($conversation, '3', []),
            'rider_cat_all' => $this->handleRiderCategory_Text($conversation, '4', []),

            default => $this->buildGreetingWithButtons($conversation),
        };
    }

    /**
     * ปุ่ม "กลับเมนู" — ออกจากโหมดคุยกับ AI ด้วย (เท่ากับการพิมพ์ "กลับเมนู")
     */
    protected function backToMenu(FreshMarketConversation $conversation): array
    {
        if ($conversation->getFlowContext('ai_chat') !== []) {
            $conversation->clearFlowContext('ai_chat');
        }

        return $this->buildGreetingWithButtons($conversation);
    }

    /**
     * เข้าสู่โหมด AI chat — AI ตอบ free text + สร้างปุ่มเอง
     */
    protected function enterAIChatMode(FreshMarketConversation $conversation): array
    {
        $conversation->setFlowContext('ai_chat', [
            'active' => true,
            'started_at' => now()->toIso8601String(),
        ]);

        $botName = $this->settings->bot_name ?? 'พี่ตลาด';

        return [
            'text' => "💬 เข้าสู่โหมดคุยกับ{$botName}ครับ!\n\nถามได้ทุกเรื่องของไทยพร้อมเลยครับ 😊\nซื้อของ เปิดร้าน ไรเดอร์ กระเป๋าเงิน แนะนำเพื่อน หรือให้ช่วยคิดเรื่องขายของก็ได้\n\nพิมพ์ \"กลับเมนู\" เพื่อกลับหน้าหลัก",
            'quick_replies' => [
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
        ];
    }

    // ╔══════════════════════════════════════════╗
    // ║  CORE DISPATCHER                         ║
    // ╚══════════════════════════════════════════╝

    /**
     * Dispatch ตาม {state}:{inputType}
     */
    protected function dispatchByState(FreshMarketConversation $conversation, string $inputType, mixed $inputData, array $extra): array
    {
        $state = $conversation->conversation_state ?? FreshMarketConversation::STATE_IDLE;

        return match ("{$state}:{$inputType}") {
            // === IDLE ===
            'idle:text' => $this->handleIdle_Text($conversation, $inputData, $extra),
            'idle:image' => $this->handleIdle_Image($conversation, $inputData, $extra),
            'idle:location' => $this->handleIdle_Location($conversation, $inputData['lat'], $inputData['lng'], $extra),

            // === SELLER OTP VERIFICATION ===
            'seller_phone:text' => $this->handleSellerPhone_Text($conversation, $inputData, $extra),
            'seller_otp:text' => $this->handleSellerOtp_Text($conversation, $inputData, $extra),

            // === LISTING FLOW ===
            'listing_photos:image' => $this->handleListingPhotos_Image($conversation, $inputData, $extra),
            'listing_photos:text' => $this->handleListingPhotos_Text($conversation, $inputData, $extra),
            'listing_photos:location' => $this->handleWrongInputType($conversation, 'location'),

            'listing_details:text' => $this->handleListingDetails_Text($conversation, $inputData, $extra),
            'listing_details:image' => $this->handleListingPhotos_Image($conversation, $inputData, $extra),
            'listing_details:location' => $this->handleWrongInputType($conversation, 'location'),

            'listing_location:location' => $this->handleListingLocation_Location($conversation, $inputData['lat'], $inputData['lng'], $extra),
            'listing_location:text' => $this->handleListingLocation_Text($conversation, $inputData, $extra),
            'listing_location:image' => $this->handleWrongInputType($conversation, 'image'),

            'listing_review:text' => $this->handleListingReview_Text($conversation, $inputData, $extra),
            'listing_review:image' => $this->handleWrongInputType($conversation, 'image'),
            'listing_review:location' => $this->handleWrongInputType($conversation, 'location'),

            // === SEARCH FLOW ===
            'search_location:location' => $this->handleSearchLocation_Location($conversation, $inputData['lat'], $inputData['lng'], $extra),
            'search_location:text' => $this->handleSearchLocation_Text($conversation, $inputData, $extra),
            'search_browsing:text' => $this->handleSearchBrowsing_Text($conversation, $inputData, $extra),
            'search_browsing:location' => $this->handleSearchLocation_Location($conversation, $inputData['lat'], $inputData['lng'], $extra),

            // === ORDER FLOW ===
            'order_select:text' => $this->handleOrderSelect_Text($conversation, $inputData, $extra),
            'order_select:image' => $this->handleWrongInputType($conversation, 'image'),
            'order_select:location' => $this->handleOrderQuantity_Location($conversation, $inputData['lat'] ?? 0, $inputData['lng'] ?? 0, $extra),
            'order_quantity:text' => $this->handleOrderQuantity_Text($conversation, $inputData, $extra),
            'order_quantity:location' => $this->handleOrderQuantity_Location($conversation, $inputData['lat'], $inputData['lng'], $extra),
            'order_quantity:image' => $this->handleWrongInputType($conversation, 'image'),
            'order_review:text' => $this->handleOrderReview_Text($conversation, $inputData, $extra),
            'order_review:image' => $this->handleWrongInputType($conversation, 'image'),
            'order_review:location' => $this->handleOrderReview_Location($conversation, $inputData['lat'], $inputData['lng'], $extra),
            'order_tracking:text' => $this->handleOrderTracking_Text($conversation, $inputData, $extra),
            'order_tracking:image' => $this->handleWrongInputType($conversation, 'image'),
            'order_tracking:location' => $this->handleWrongInputType($conversation, 'location'),

            // === SEARCH FLOW — ส่งรูประหว่าง search ===
            'search_location:image' => $this->handleWrongInputType($conversation, 'image'),
            'search_browsing:image' => $this->handleWrongInputType($conversation, 'image'),

            // === LISTING COMPLETE (ลงขายเสร็จ → กลับ idle อัตโนมัติ) ===
            'listing_complete:text' => $this->handleCompletedState_Text($conversation, $inputData, $extra),
            'listing_complete:image' => $this->handleCompletedState_Text($conversation, '', $extra),
            'listing_complete:location' => $this->handleCompletedState_Text($conversation, '', $extra),

            // === RIDER REGISTRATION FLOW ===
            'rider_register:text' => $this->handleRiderRegister_Text($conversation, $inputData, $extra),
            'rider_register:image' => $this->handleWrongInputType($conversation, 'image'),
            'rider_register:location' => $this->handleWrongInputType($conversation, 'location'),
            'rider_category:text' => $this->handleRiderCategory_Text($conversation, $inputData, $extra),
            'rider_category:image' => $this->handleWrongInputType($conversation, 'image'),
            'rider_category:location' => $this->handleWrongInputType($conversation, 'location'),

            // === RIDER COMPLETE (สมัครเสร็จ → กลับ idle อัตโนมัติ) ===
            'rider_complete:text' => $this->handleCompletedState_Text($conversation, $inputData, $extra),
            'rider_complete:image' => $this->handleCompletedState_Text($conversation, '', $extra),
            'rider_complete:location' => $this->handleCompletedState_Text($conversation, '', $extra),

            // === DEFAULT ===
            default => $this->handleWrongInputType($conversation, $inputType),
        };
    }

    // ╔══════════════════════════════════════════╗
    // ║  IDLE HANDLERS                           ║
    // ╚══════════════════════════════════════════╝

    /**
     * idle + text → พี่ตลาดตอบเลย (ค้นของ / ส่งต่อน้องอีฟ / ตอบคำถาม) — ตอบไม่ได้จริง ๆ ค่อยแสดงเมนู
     */
    protected function handleIdle_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $reply = $this->answerFreely($conversation, $message, $extra);
        if ($reply !== null) {
            return $reply;
        }

        // AI ปิดอยู่และไม่ใช่หัวข้อที่ระบบตอบเองได้ → บอกทางไปคุยกับ AI ไว้บนสุด ไม่ใช่เมนูซ้ำ ๆ เฉย ๆ
        $reply = $this->buildGreetingWithButtons($conversation);
        if ($this->looksLikeQuestion($message)) {
            $botName = $this->settings->bot_name ?? 'พี่ตลาด';
            $chatLabel = MaleVoice::guard(($this->settings->menu_button_labels ?? [])['chat_ai'] ?? '💬 คุยกับ AI');
            $reply['text'] = "ถ้าอยากถามคำถาม กดปุ่ม \"{$chatLabel}\" ด้านล่าง แล้วพิมพ์ถาม{$botName}ได้เลยครับ 😊\n\n"
                .$reply['text'];
        }

        return $reply;
    }

    /**
     * สมองของพี่ตลาดกับข้อความที่ลูกค้าพิมพ์เอง (หน้าหลัก + ระหว่างค้นหา)
     *
     * 1. เลขออเดอร์ → สถานะออเดอร์
     * 2. หาของในตลาดไทยพร้อม → ค้นเฉพาะตลาดไทยพร้อม (ไม่ใช้ AI)
     * 3. หาสินค้าในเว็บ → ส่งต่อน้องอีฟ (ไม่ค้นเอง)
     * 4. คำถาม → AI ตอบจากข้อมูลจริงของหัวข้อนั้น · AI ปิด/ล่ม → คำตอบของระบบ
     *
     * @param  bool  $searching  อยู่ในขั้นตอนค้นหา (พิมพ์ชื่อของลอย ๆ ได้)
     * @return array|null null = ไม่มีคำตอบ (ทักทาย ข้อความว่าง หรือ AI ปิดอยู่) ให้ผู้เรียกแสดงเมนูของตัวเอง
     */
    protected function answerFreely(FreshMarketConversation $conversation, string $message, array $extra, bool $searching = false): ?array
    {
        $orderReply = $this->replyForTypedOrderNumber($conversation, $message);
        if ($orderReply !== null) {
            return $orderReply;
        }

        $intent = app(MarketIntent::class)->classify($message, $searching);

        // ข้อความสั้นที่ตรงกับชื่อสินค้า/ชื่อร้านจริงในตลาดไทยพร้อม = หาของนั้น (ชนะคลังคำทุกแบบ)
        $finder = app(MarketProductFinder::class);
        $name = $intent['kind'] === MarketIntent::ONLINE && ! $this->mentionsOnlinePlace($message)
            ? $intent['query']
            : ($intent['probe'] ? app(MarketIntent::class)->cleanQuery(app(MarketIntent::class)->normalize($message)) : null);
        if ($name !== null && $finder->knows($name)) {
            $intent = array_merge($intent, ['kind' => MarketIntent::SEARCH, 'query' => $name, 'tokens' => []]);
        }

        switch ($intent['kind']) {
            case MarketIntent::SEARCH:
                return $this->marketSearchReply($conversation, $intent);

            case MarketIntent::ONLINE:
                return $this->replies()->handToEve($intent['query']);

            case MarketIntent::QUESTION:
                $inChat = ! empty($conversation->getFlowContext('ai_chat')['active']);
                if ($inChat || ($this->settings->ai_enabled_in_idle ?? false)) {
                    return $this->handleAIChatResponse($conversation, $message, $extra, $intent['topics']);
                }

                return $this->replies()->topic($intent['topics'], $this->linkStatus($conversation));
        }

        return null;
    }

    /** ลูกค้าพูดชัดว่าหมายถึงของในเว็บ/ออนไลน์ หรือเรียกน้องอีฟ */
    protected function mentionsOnlinePlace(string $message): bool
    {
        return preg_match('/เว็[บป]|ออนไลน์|lazada|ลาซาด้า|shopee|ช้?อปปี้|น้อง\s*(?:อี[ฟพ]|eve)/iu', $message) === 1;
    }

    /**
     * ค้นของในตลาดไทยพร้อมแล้วตอบ — ใช้ตำแหน่งที่ลูกค้าเพิ่งส่งมา (ถ้ามี) ไม่มีก็ค้นได้เลย
     *
     * @param  array{query: ?string, budget: ?float, tokens: array<int, string>}  $intent
     */
    protected function marketSearchReply(FreshMarketConversation $conversation, array $intent, ?array $near = null): array
    {
        $pin = $conversation->recentSearchPin();
        $near ??= $pin ? ['lat' => $pin[0], 'lng' => $pin[1]] : null;

        $result = $this->replies()->products($intent, $near);

        if ($intent['query'] !== null) {
            $conversation->update(['last_search_query' => mb_substr($intent['query'], 0, 190)]);
        }

        // ยังไม่รู้ตำแหน่ง → จำของที่หาไว้ ลูกค้ากด "หาใกล้ฉัน" แล้วค้นของเดิมให้ต่อ ไม่ต้องพิมพ์ใหม่
        if ($near === null) {
            $conversation->setFlowContext('want', [
                'query' => $intent['query'],
                'budget' => $intent['budget'] ?? null,
                'tokens' => array_values($intent['tokens'] ?? []),
                'at' => now()->toIso8601String(),
            ]);
        }

        // อยู่ในขั้นตอนค้นหา → อัปเดตผลล่าสุดของขั้นตอนนั้น (หน้าหลักอยู่หน้าหลักต่อ ไม่มี "หมดเวลา")
        if ($conversation->conversation_state !== FreshMarketConversation::STATE_IDLE && $result['listing_ids'] !== []) {
            $conversation->startFlow(FreshMarketConversation::STATE_SEARCH_BROWSING, [
                'search' => [
                    'latitude' => $near['lat'] ?? null,
                    'longitude' => $near['lng'] ?? null,
                    'result_count' => count($result['listing_ids']),
                    'result_listing_ids' => $result['listing_ids'],
                ],
            ]);
        }

        return $result['reply'];
    }

    /**
     * ของที่ลูกค้าหาไว้ก่อนส่งตำแหน่ง (หยิบแล้วลบ · เก่าเกิน 30 นาที = ไม่ใช้)
     */
    protected function takePendingWant(FreshMarketConversation $conversation): ?array
    {
        $want = $conversation->getFlowContext('want');
        if ($want === []) {
            return null;
        }

        $conversation->clearFlowContext('want');
        $fresh = ! empty($want['at']) && Carbon::parse($want['at'])->gt(now()->subMinutes(30));

        return $fresh && ! empty($want['query'])
            ? ['query' => (string) $want['query'], 'budget' => $want['budget'] ?? null, 'tokens' => (array) ($want['tokens'] ?? [])]
            : null;
    }

    protected function replies(): MarketReplies
    {
        return $this->replies ??= app(MarketReplies::class, ['line' => $this->lineService]);
    }

    /**
     * สถานะของคนที่คุยอยู่ (สมาชิก/ร้าน/ไรเดอร์) ใช้เลือกลิงก์ให้ถูกหน้า
     *
     * @return array{member: bool, shop: bool, store: bool, rider: bool}
     */
    protected function linkStatus(FreshMarketConversation $conversation): array
    {
        return app(MarketLinkGuide::class)->statusFor($this->lineBuyerFor($conversation), (string) $conversation->line_user_id);
    }

    /**
     * ข้อความที่พิมพ์มา "ดูเป็นคำถาม/ประโยค" หรือไม่ (ใช้ตัดสินว่าจะบอกทางไปคุยกับ AI ไหม)
     *
     * คำทักสั้นๆ เช่น "ดีจ้า" / สติกเกอร์ตัวอักษร ไม่นับ — ได้เมนูปกติพอ
     */
    protected function looksLikeQuestion(string $message): bool
    {
        $text = trim($message);
        if ($text === '') {
            return false;
        }

        if (preg_match('/[?？]|ไหม|มั้ย|หรือเปล่า|รึเปล่า|ยังไง|อย่างไร|เท่าไหร่|เท่าไร|กี่|ทำไม|ที่ไหน|เมื่อไหร่|เมื่อไร|อะไร|ได้ไหม|ช่วย/u', $text)) {
            return true;
        }

        // ประโยคยาวพอสมควร = น่าจะกำลังเล่าปัญหา/ถามอะไรอยู่
        return mb_strlen($text) >= 20;
    }

    /**
     * ลูกค้าพิมพ์เลขออเดอร์ (เช่น TSD261218AB12C) → ตอบสถานะออเดอร์
     *
     * คืน null ถ้าข้อความไม่มีเลขออเดอร์ (ให้ไหลต่อไปยังเมนู/AI ตามปกติ)
     *
     * 🔒 เห็นได้เฉพาะผู้ซื้อหรือร้านของออเดอร์นั้น — ไม่ใช่ของตัวเองตอบเหมือน "ไม่พบ"
     *    (ไม่ยืนยันว่ามีเลขนี้อยู่จริง กันคนไล่เดาเลขออเดอร์)
     */
    protected function replyForTypedOrderNumber(FreshMarketConversation $conversation, string $message): ?array
    {
        // ตัว i: ลูกค้าพิมพ์ตัวเล็ก (tsd...) ก็ต้องเจอ
        if (! preg_match('/TSD\s*\d{6}\s*[A-Za-z0-9]{5}(?![A-Za-z0-9])/iu', $message, $m)) {
            return null;
        }

        $orderNumber = strtoupper((string) preg_replace('/\s+/u', '', $m[0]));
        $lineUserId = (string) $conversation->line_user_id;

        $order = FreshMarketOrder::with('seller')->where('order_number', $orderNumber)->first();
        $viewer = $this->lineBuyerFor($conversation);

        $isBuyer = $order && $viewer && (int) $order->buyer_id === (int) $viewer->id;
        $isSeller = $order && $order->seller && (
            ($order->seller->line_user_id && $order->seller->line_user_id === $lineUserId)
            || ($viewer && (int) $order->seller->user_id === (int) $viewer->id)
        );

        if (! $isBuyer && ! $isSeller) {
            return [
                'text' => "📦 ไม่พบออเดอร์ #{$orderNumber} ในบัญชีของคุณครับ\n\nตรวจเลขอีกครั้ง หรือดูออเดอร์ทั้งหมดได้ที่:\n".url('/taladsod/orders'),
                'quick_replies' => [
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        }

        return $this->handleTrackOrderPostback($lineUserId, ['order_id' => $order->id], $conversation);
    }

    /**
     * สร้าง greeting message พร้อม Quick Reply buttons
     */
    protected function buildGreetingWithButtons(FreshMarketConversation $conversation): array
    {
        $labels = array_map(fn ($label) => is_string($label) ? MaleVoice::guard($label) : $label, $this->settings->menu_button_labels ?? []);
        $greeting = $this->settings->greeting_message_template
            ?? "สวัสดีครับ! พี่ตลาดพร้อมช่วยเหลือครับ 😊\n\nเลือกสิ่งที่ต้องการได้เลยนะครับ:";

        return [
            // {name} มีชื่อให้ใส่เฉพาะตอนเพิ่มเพื่อน (handleFollow)
            'text' => str_replace('{name}', '', MaleVoice::guard($greeting)),
            'quick_replies' => [
                ['label' => $labels['buy'] ?? '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                ['label' => $labels['sell'] ?? '🏷️ ลงขาย', 'postback' => 'action=menu&choice=sell', 'display_text' => 'ลงขาย'],
                ['label' => $labels['rider'] ?? '🏍️ ไรเดอร์', 'postback' => 'action=menu&choice=rider', 'display_text' => 'สมัครไรเดอร์'],
                ['label' => $labels['chat_ai'] ?? '💬 คุยกับ AI', 'postback' => 'action=menu&choice=chat_ai', 'display_text' => 'คุยกับพี่ตลาด'],
                ['label' => $labels['help'] ?? '📋 ช่วยเหลือ', 'postback' => 'action=menu&choice=help', 'display_text' => 'ช่วยเหลือ'],
            ],
        ];
    }

    /**
     * ส่งข้อความไป AI พร้อม parse structured response (JSON with buttons)
     *
     * AI ได้ข้อเท็จจริงของหัวข้อที่ถาม + รายการลิงก์ที่เลือกได้ · คำตอบผ่านด่านก่อนส่ง:
     * เสียงผู้ชาย ลิงก์จากสมุดลิงก์เท่านั้น และตัวเลขเงินต้องมีที่มา
     *
     * @param  array<int, string>  $topics  หัวข้อที่ MarketIntent จับได้
     */
    protected function handleAIChatResponse(FreshMarketConversation $conversation, string $message, array $extra, array $topics = []): array
    {
        try {
            // ระหว่างรอ AI (อาจถึง 15-30 วินาที) ให้ลูกค้าเห็น "กำลังพิมพ์..." — ฟรี ไม่กินโควตา ไม่กิน replyToken
            // ส่งเฉพาะตอนมี replyToken = มาจาก webhook จริง (เทสต์/เรียกตรงไม่ต้องยิง LINE)
            if (! empty($extra['reply_token'])) {
                $this->lineService->showLoadingAnimation((string) $conversation->line_user_id, 30);
            }

            $status = $this->linkStatus($conversation);
            $guide = app(MarketLinkGuide::class);
            $facts = app(MarketKnowledge::class)->factsForPrompt($topics, $status);
            $linkKeys = array_values(array_unique(array_merge(MarketTopics::links($topics), self::COMMON_LINKS)));

            $context = $this->buildContext($conversation) + [
                'topic_facts' => $facts,
                'link_menu' => $guide->menuForPrompt($linkKeys, $status),
            ];
            $maxMessages = min($this->settings->ai_max_context_messages ?? 6, 8);
            $aiResult = $this->aiService->generateResponse(
                $message,
                $conversation->getMessageHistory($maxMessages),
                $context
            );

            // AI ใช้ไม่ได้ (คีย์หมด/ล่ม/คนใช้เยอะ) แต่เป็นเรื่องที่ระบบรู้คำตอบอยู่แล้ว → ตอบจากข้อมูลจริงแทน
            if (! empty($aiResult['unavailable']) && ($known = $this->replies()->topic($topics, $status))) {
                return $known;
            }

            // พยายาม parse JSON (AI structured response with buttons)
            $parsed = $this->parseAIStructuredResponse((string) ($aiResult['response'] ?? ''));

            // AI ตอบว่าง/ตอบมาแต่โครง JSON ที่ไม่มีข้อความ → ห้ามเงียบ (sendReply ไม่ส่งข้อความว่าง = ลูกค้าเห็นเป็นบอทค้าง)
            if ($parsed['text'] === '') {
                Log::warning('FreshMarketChannelManager: AI ตอบว่าง → ใช้ข้อความสำรอง');

                return $this->replies()->topic($topics, $status) ?? $this->aiUnavailableReply();
            }

            // AI ฟังออกว่าลูกค้าหาของ (ตัวแยกเจตนาไม่รู้จักคำนั้น) → ค้น/ส่งต่อด้วยระบบจริง ไม่ใช้รายการที่ AI แต่ง
            if ($lookup = $this->replyForAiLookup($conversation, $parsed['text'])) {
                return $lookup;
            }

            // ตัวเลขเงิน/เปอร์เซ็นต์ที่ไม่มีในข้อมูลจริงหรือในคำพูดลูกค้า = AI แต่งเอง ห้ามส่ง
            $said = collect($conversation->getMessageHistory(8))->where('role', 'user')->pluck('content')->implode("\n");
            $source = implode("\n", [$facts, $said, $message, $context['nearby_listings'] ?? '', (string) $this->settings->ai_system_prompt]);
            if (! MarketKnowledge::moneyIsGrounded($parsed['text'], $source)) {
                Log::warning('FreshMarketChannelManager: AI ตอบตัวเลขเงินที่ไม่มีที่มา → ใช้คำตอบของระบบ', ['topics' => $topics]);

                return $this->replies()->topic($topics, $status) ?? $this->noNumberReply($guide->render(['market_home', 'contact'], $status));
            }

            // แท็กค้นของที่อ่านไม่ออก (ว่าง/ยาวเกิน/ไม่ปิดวงเล็บ) ห้ามหลุดไปถึงลูกค้า
            $clean = (string) preg_replace('/\[\s*(?:FIND|EVE)\b[^\]\n]*\]?/iu', '', $parsed['text']);
            $picked = $guide->extract($clean);
            $spoken = MaleVoice::speak($picked['text']);
            if ($spoken === '') {
                return $this->replies()->topic($topics, $status) ?? $this->aiUnavailableReply();
            }
            $links = $guide->render($picked['keys'] ?: MarketTopics::links(array_slice($topics, 0, 1)), $status);

            $result = [
                'text' => $spoken.($links !== '' ? "\n\n".$links : ''),
                'log_text' => $spoken,
                'metadata' => [
                    'tokens_used' => $aiResult['tokens_used'] ?? 0,
                    'ai_provider' => $aiResult['provider'] ?? null,
                    'ai_model' => $aiResult['model'] ?? null,
                ],
            ];

            // ปุ่มที่ AI แนะนำ → แปลงเป็น Quick Reply ที่ "กดแล้วทำงานจริง"
            $quickReplies = $this->buildAIQuickReplies($parsed['buttons']);
            if (! empty($quickReplies)) {
                $result['quick_replies'] = $quickReplies;
            }

            return $result;
        } catch (\Throwable $e) {
            // \Throwable (ไม่ใช่แค่ \Exception): TypeError จากคำตอบ AI รูปแบบแปลกๆ ต้องไม่ทำให้ลูกค้าเจอความเงียบ
            Log::error('FreshMarketChannelManager: AI chat error', [
                'error' => $e->getMessage(),
            ]);

            return $this->aiUnavailableReply();
        }
    }

    /**
     * AI ใส่แท็ก [FIND:ชื่อของ] (หาในตลาดไทยพร้อม) หรือ [EVE:ชื่อของ] (สินค้าในเว็บ) → ให้ระบบทำต่อ
     */
    protected function replyForAiLookup(FreshMarketConversation $conversation, string $text): ?array
    {
        if (! preg_match('/\[\s*(FIND|EVE)\s*:\s*([^\]\n]{1,80})\]/iu', $text, $m)) {
            return null;
        }

        $query = app(MarketIntent::class)->cleanQuery(mb_strtolower(trim($m[2])));
        if ($query === null) {
            return null;
        }

        // เชื่อคลังคำก่อน AI: ของในเว็บไม่ค้นในตลาดไทยพร้อม และกลับกัน
        $goods = app(GoodsLexicon::class)->scan($query);
        $online = $goods['online'] !== [] || ($goods['fresh'] === [] && strtoupper($m[1]) === 'EVE');

        return $online
            ? $this->replies()->handToEve($query)
            : $this->marketSearchReply($conversation, ['query' => $query, 'budget' => null, 'tokens' => $goods['fresh']]);
    }

    /** ถามเรื่องตัวเลขที่ระบบไม่มีข้อมูล → บอกตรง ๆ */
    protected function noNumberReply(string $links): array
    {
        $text = 'เรื่องตัวเลขนี้ผมไม่มีข้อมูลที่ยืนยันได้ครับ ไม่อยากเดาให้เข้าใจผิด ดูราคาจริงบนหน้าตลาดไทยพร้อม หรือถามทีมงานได้เลยครับ';

        return [
            'text' => $text.($links !== '' ? "\n\n".$links : ''),
            'log_text' => $text,
            'quick_replies' => $this->aiUnavailableReply()['quick_replies'],
        ];
    }

    /**
     * ข้อความสำรองเมื่อ AI ตอบไม่ได้ — แจ้งผู้ใช้ตรงๆ พร้อมปุ่มทางไปต่อ (ไม่ fallback เงียบๆ)
     */
    protected function aiUnavailableReply(): array
    {
        return [
            'text' => "⚠️ ขอโทษครับ ระบบ AI ไม่สามารถตอบได้ชั่วคราว\n\nกรุณาลองถามใหม่อีกครั้ง หรือเลือกจากเมนูด้านล่างครับ 🙏",
            'quick_replies' => [
                ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                ['label' => '🏷️ ลงขาย', 'postback' => 'action=menu&choice=sell', 'display_text' => 'ลงขาย'],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
        ];
    }

    /**
     * แปลงปุ่มที่ AI แนะนำเป็น Quick Reply
     *
     * กฎ LINE: "ป้ายปุ่ม = อินพุตจริง" — ปุ่มแบบ message จะส่งป้ายกลับมาเป็นข้อความของลูกค้า
     * เดิม AI แนะนำปุ่ม "🛒 ซื้อของ" แล้วลูกค้ากด ข้อความ "🛒 ซื้อของ" ไม่ตรงคำสั่งใดเลย (มีอีโมจินำหน้า)
     * → วนกลับไปถาม AI อีกรอบ ไม่เคยเข้า flow ซื้อของจริง
     *
     * ที่นี่จึง: (1) ปุ่มที่ตรงกับคำสั่งของระบบ → ผูก postback ตรงๆ (2) ปุ่มอื่น → ส่งเป็นคำถามต่อให้ AI
     * (3) ทิ้งปุ่มที่ไม่ใช่ข้อความ/ว่าง/ซ้ำ (4) จำกัดจำนวนตามที่แอดมินตั้ง + ปิดท้ายด้วย "กลับเมนู" เสมอ
     */
    protected function buildAIQuickReplies(array $buttons): array
    {
        $maxButtons = max(1, min((int) ($this->settings->ai_max_buttons ?? 4), 12));
        $backToMenu = ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'];

        // คำสั่งของระบบ → postback ที่ handlePostback รู้จักอยู่แล้ว
        $postbackByCommand = [
            'buy' => ['postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
            'search' => ['postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
            'sell' => ['postback' => 'action=menu&choice=sell', 'display_text' => 'ลงขาย'],
            'rider' => ['postback' => 'action=menu&choice=rider', 'display_text' => 'สมัครไรเดอร์'],
            'help' => ['postback' => 'action=menu&choice=help', 'display_text' => 'ช่วยเหลือ'],
            'seller_orders' => ['postback' => 'action=seller_orders', 'display_text' => 'ออเดอร์ร้าน'],
        ];

        $items = [];
        $seen = [];

        foreach ($buttons as $button) {
            if (! is_string($button)) {
                continue; // AI บางรุ่นส่งปุ่มเป็น object/ตัวเลข — ไม่ใช้
            }

            // ปุ่มต้องไม่มีแท็กหรือลิงก์ของ AI ติดมา
            $label = MaleVoice::guard(app(MarketLinkGuide::class)->extract($button)['text']);
            $label = trim((string) preg_replace(['/\[[^\]]*\]/u', '/\s+/u'], ['', ' '], $label));
            if ($label === '') {
                continue;
            }

            $command = $this->detectCommand($label);
            if ($command === 'menu' || str_contains($label, 'กลับเมนู')) {
                continue; // ใส่ปุ่มกลับเมนูเองตอนท้าย (กันซ้ำ)
            }

            $label = mb_substr($label, 0, 20);
            $key = mb_strtolower($label);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            if ($command !== null && isset($postbackByCommand[$command])) {
                $items[] = ['label' => $label] + $postbackByCommand[$command];
            } else {
                // ปุ่มคำถามต่อ / คำสั่งที่พิมพ์ได้ (เช่น "ออเดอร์") — detectCommand ตัดอีโมจินำหน้าให้แล้ว
                $items[] = ['label' => $label, 'text' => $label];
            }

            if (count($items) >= $maxButtons - 1) {
                break;
            }
        }

        $items[] = $backToMenu;

        return $items;
    }

    /**
     * Parse AI structured response (JSON with text + buttons)
     *
     * AI ตอบเป็น: {"text": "ข้อความ", "buttons": ["ปุ่ม1", "ปุ่ม2"]}
     *
     * โมเดลไม่ได้ตอบ JSON สะอาดเสมอ เคสที่ต้องรับให้ได้ (ไม่งั้นลูกค้าเห็น JSON ดิบ):
     * - ครอบด้วย ```json ... ``` หรือมีคำเกริ่นก่อน/หลัง JSON
     * - JSON ขาดท้าย (โดนตัดที่ max_tokens) → ดึงค่า "text" ออกมาเท่าที่ได้
     * - ตอบเป็นข้อความธรรมดา → ใช้ข้อความนั้นตรงๆ
     *
     * @return array{text: string, buttons: array<int, mixed>}
     */
    protected function parseAIStructuredResponse(string $response): array
    {
        $raw = trim($response);
        $defaultButtons = ['🔙 กลับเมนู'];

        if ($raw === '') {
            return ['text' => '', 'buttons' => $defaultButtons];
        }

        // ตัดรั้ว ```json / ``` ออก
        $stripped = preg_replace('/```[a-zA-Z]*\s*|```/u', '', $raw);
        $cleaned = trim(is_string($stripped) ? $stripped : $raw);

        // 1) JSON ทั้งก้อน หรือ JSON ที่ฝังอยู่กลางข้อความ (ตั้งแต่ { ตัวแรก ถึง } ตัวสุดท้าย)
        $candidates = [$cleaned];
        $open = strpos($cleaned, '{');
        $close = strrpos($cleaned, '}');
        if ($open !== false && $close !== false && $close > $open) {
            $candidates[] = substr($cleaned, $open, $close - $open + 1);
        }

        foreach ($candidates as $candidate) {
            $data = json_decode($candidate, true);
            if (is_array($data) && isset($data['text']) && is_string($data['text'])) {
                $buttons = isset($data['buttons']) && is_array($data['buttons']) ? $data['buttons'] : $defaultButtons;

                return ['text' => $this->cleanAIText($data['text']), 'buttons' => $buttons];
            }
        }

        // 2) หน้าตาเป็น JSON แต่ parse ไม่ผ่าน (ขาดท้าย) → ดึงค่า "text" ด้วย regex
        if (preg_match('/"text"\s*:\s*"((?:\\\\.|[^"\\\\])*)/su', $cleaned, $m)) {
            // ตัด backslash ค้างท้าย (โดนตัดกลาง escape) ก่อนถอดรหัส
            $fragment = (string) preg_replace('/\\\\+$/', '', $m[1]);
            $decoded = json_decode('"'.$fragment.'"');
            $text = is_string($decoded) ? $decoded : stripcslashes($fragment);

            return ['text' => $this->cleanAIText($text), 'buttons' => $defaultButtons];
        }

        // 3) ขึ้นต้นด้วย { แต่ไม่มี "text" เลย = โครง JSON เสีย → ถือว่าตอบว่าง (ผู้เรียกจะใช้ข้อความสำรอง)
        if (str_starts_with($cleaned, '{') || str_starts_with($cleaned, '[')) {
            return ['text' => '', 'buttons' => $defaultButtons];
        }

        // 4) ข้อความธรรมดา
        return ['text' => $this->cleanAIText($cleaned), 'buttons' => $defaultButtons];
    }

    /**
     * ล้างข้อความจาก AI ก่อนส่งเข้า LINE
     *
     * LINE ไม่แสดง markdown — **ตัวหนา** / ## หัวข้อ จะโผล่เป็นสัญลักษณ์ดิบให้ลูกค้าเห็น
     */
    protected function cleanAIText(string $text): string
    {
        $apply = static function (string $pattern, string $replacement, string $subject): string {
            $out = preg_replace($pattern, $replacement, $subject);

            // regex ล้ม (UTF-8 เพี้ยน) → คงข้อความเดิม ห้ามทำคำตอบหาย
            return is_string($out) ? $out : $subject;
        };

        $text = $apply('/\*\*(.+?)\*\*/su', '$1', $text);
        $text = $apply('/__(.+?)__/su', '$1', $text);
        $text = $apply('/^\s{0,3}#{1,6}\s+/mu', '', $text);
        $text = $apply('/`([^`\n]+)`/u', '$1', $text);
        $text = $apply('/\n{3,}/u', "\n\n", $text);

        return trim($text);
    }

    /**
     * idle + image → ร้านที่พร้อมขาย: เริ่ม listing flow อัตโนมัติ · คนอื่น: ถามก่อนว่าจะให้ช่วยเรื่องไหน
     *
     * ผู้ซื้อส่งรูปมาถามหรือส่งสลิปได้ ต้องไม่ถูกพาเข้าขั้นลงขาย และคนที่ยังไม่ยืนยันเบอร์ต้องผ่านด่านเดียวกับการพิมพ์ "ลงขาย"
     */
    protected function handleIdle_Image(FreshMarketConversation $conversation, string $imageUrl, array $extra): array
    {
        if ($imageUrl === '' || ! $this->canListRightAway($conversation)) {
            return [
                'text' => "📸 ได้รับรูปแล้วครับ อยากให้พี่ตลาดช่วยเรื่องไหนครับ\n\n"
                    ."• อยากขายของในรูป กด \"ลงขาย\" แล้วส่งรูปอีกครั้งตามขั้นตอน\n"
                    ."• อยากซื้อ พิมพ์ชื่อของมาได้เลยครับ พี่ตลาดค้นจากรูปยังไม่ได้\n"
                    .'• สลิปเติมเงิน แนบในแชทนี้ไม่ได้ครับ ส่งที่หน้าเติมเงินแทน'.$this->walletTopupLinkLine(),
                'quick_replies' => [
                    ['label' => '🏷️ ลงขาย', 'postback' => 'action=menu&choice=sell', 'display_text' => 'ลงขาย'],
                    ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                    ['label' => '📦 เช็คสถานะ', 'postback' => 'action=track_order', 'display_text' => 'สถานะ'],
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        }

        // ร้านพร้อมขาย → เริ่ม listing flow ทันทีเมื่อส่งรูปมา
        $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_PHOTOS, [
            'listing' => [
                'images' => [$imageUrl],
                'image_count' => 1,
                'started_at' => now()->toIso8601String(),
            ],
        ]);

        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\n📸 ได้รับรูปที่ 1 แล้วครับ! เริ่มลงขายสินค้าให้เลยนะครับ\n\nส่งรูปเพิ่มได้อีก 4 รูป\nหรือพิมพ์ \"เสร็จ\" เพื่อไปขั้นตอนถัดไปครับ\n\nพิมพ์ \"ยกเลิก\" ถ้าไม่ได้ต้องการลงขาย",
        ];
    }

    /**
     * idle + location → เริ่ม search flow อัตโนมัติ
     */
    protected function handleIdle_Location(FreshMarketConversation $conversation, float $lat, float $lng, array $extra): array
    {
        return $this->searchNearbyAndRespond($conversation, $lat, $lng);
    }

    // ╔══════════════════════════════════════════╗
    // ║  SELLER OTP VERIFICATION HANDLERS        ║
    // ╚══════════════════════════════════════════╝

    /**
     * seller_phone + text → รับเบอร์โทร ส่ง OTP ทาง SMS
     */
    protected function handleSellerPhone_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $phone = preg_replace('/[^0-9]/', '', trim($message));

        // ตรวจสอบรูปแบบเบอร์โทร (0xx-xxx-xxxx, 10 หลัก)
        if (strlen($phone) !== 10 || ! preg_match('/^0[689]\d{8}$/', $phone)) {
            return [
                'text' => "⚠️ เบอร์โทรไม่ถูกต้องครับ\n\nกรุณาพิมพ์เบอร์มือถือ 10 หลัก\nเช่น 0812345678\n\nพิมพ์ \"ยกเลิก\" ถ้าต้องการเริ่มใหม่",
            ];
        }

        // ส่ง OTP ทาง SMS
        try {
            $otpService = app(OtpService::class);

            if (! $otpService->isConfigured()) {
                // OTP ไม่พร้อม → ข้าม verify ไปลงขายเลย
                Log::warning('FreshMarket: OTP service ไม่พร้อม, ข้าม verification');

                $seller = FreshMarketSeller::findByLineUserId($conversation->line_user_id);
                if ($seller) {
                    $seller->update([
                        'phone' => $phone,
                        'phone_verified_at' => now(),
                    ]);
                }

                $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_PHOTOS, [
                    'listing' => [
                        'images' => [],
                        'image_count' => 0,
                        'started_at' => now()->toIso8601String(),
                    ],
                ]);

                $progress = $conversation->getProgressText();

                return [
                    'text' => "✅ บันทึกเบอร์โทรเรียบร้อยครับ\n\n{$progress}\n\n📸 ส่งรูปสินค้ามาเลยครับ (ได้สูงสุด 5 รูป)",
                ];
            }

            $result = $otpService->sendOTP($phone, 'phone_verification');

            if (! $result['success']) {
                return [
                    'text' => "⚠️ ส่ง OTP ไม่สำเร็จครับ: {$result['message']}\n\nกรุณาลองใหม่ หรือพิมพ์ \"ยกเลิก\"",
                ];
            }

            // บันทึกเบอร์โทรใน context + seller
            $conversation->setFlowContext('otp', ['phone' => $phone]);

            $seller = FreshMarketSeller::findByLineUserId($conversation->line_user_id);
            if ($seller) {
                $seller->update(['phone' => $phone]);
            }

            // ไป seller_otp state
            $conversation->transitionTo(FreshMarketConversation::STATE_SELLER_OTP);

            $formatted = substr($phone, 0, 3).'-'.substr($phone, 3, 3).'-'.substr($phone, 6);

            return [
                'text' => "📤 ส่งรหัส OTP ไปที่ {$formatted} แล้วครับ\n\nกรุณาพิมพ์รหัส 6 หลักที่ได้รับทาง SMS\n\nพิมพ์ \"ส่งใหม่\" ถ้าไม่ได้รับ\nพิมพ์ \"เปลี่ยนเบอร์\" ถ้าต้องการเปลี่ยน\nพิมพ์ \"ยกเลิก\" ถ้าต้องการเริ่มใหม่",
            ];

        } catch (\Exception $e) {
            Log::error('FreshMarket: OTP send error', ['error' => $e->getMessage()]);

            return [
                'text' => "⚠️ เกิดข้อผิดพลาดในการส่ง OTP ครับ\n\nกรุณาลองใหม่อีกครั้ง หรือพิมพ์ \"ยกเลิก\"",
            ];
        }
    }

    /**
     * seller_otp + text → รับรหัส OTP ยืนยันตัวตน
     */
    protected function handleSellerOtp_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $msg = mb_strtolower(trim($message));
        $otpCtx = $conversation->getFlowContext('otp');
        $phone = $otpCtx['phone'] ?? null;

        // "ส่งใหม่" → resend OTP
        if (in_array($msg, ['ส่งใหม่', 'resend', 'ส่งอีกครั้ง', 'ขอใหม่'])) {
            if (! $phone) {
                $conversation->transitionTo(FreshMarketConversation::STATE_SELLER_PHONE);

                return [
                    'text' => "📱 กรุณาพิมพ์เบอร์โทรมาใหม่ครับ\nเช่น 0812345678",
                ];
            }

            try {
                $otpService = app(OtpService::class);
                $result = $otpService->sendOTP($phone, 'phone_verification');

                if ($result['success']) {
                    $formatted = substr($phone, 0, 3).'-'.substr($phone, 3, 3).'-'.substr($phone, 6);

                    return [
                        'text' => "📤 ส่งรหัส OTP ใหม่ไปที่ {$formatted} แล้วครับ\n\nกรุณาพิมพ์รหัส 6 หลักที่ได้รับ",
                    ];
                }

                return [
                    'text' => "⚠️ {$result['message']}\n\nกรุณารอสักครู่แล้วลองใหม่ครับ",
                ];
            } catch (\Exception $e) {
                return [
                    'text' => '⚠️ ส่ง OTP ไม่สำเร็จครับ กรุณาลองใหม่อีกครั้ง',
                ];
            }
        }

        // "เปลี่ยนเบอร์" → กลับ seller_phone
        if (in_array($msg, ['เปลี่ยนเบอร์', 'เปลี่ยน', 'change'])) {
            $conversation->transitionTo(FreshMarketConversation::STATE_SELLER_PHONE);

            return [
                'text' => "📱 กรุณาพิมพ์เบอร์โทรใหม่ครับ\nเช่น 0812345678",
            ];
        }

        // ตรวจ OTP code (6 หลัก)
        $code = preg_replace('/[^0-9]/', '', $msg);
        if (strlen($code) !== 6) {
            return [
                'text' => "⚠️ กรุณาพิมพ์รหัส OTP 6 หลักครับ\n\nพิมพ์ \"ส่งใหม่\" ถ้าไม่ได้รับ\nพิมพ์ \"เปลี่ยนเบอร์\" ถ้าต้องการเปลี่ยน\nพิมพ์ \"ยกเลิก\" ถ้าต้องการเริ่มใหม่",
            ];
        }

        if (! $phone) {
            $conversation->transitionTo(FreshMarketConversation::STATE_SELLER_PHONE);

            return [
                'text' => "⚠️ ไม่พบข้อมูลเบอร์โทรครับ\n\n📱 กรุณาพิมพ์เบอร์โทรมาใหม่ครับ\nเช่น 0812345678",
            ];
        }

        // Verify OTP
        try {
            $otpService = app(OtpService::class);
            $result = $otpService->verifyOTP($phone, $code, 'phone_verification');

            if (! $result['success']) {
                return [
                    'text' => "❌ รหัส OTP ไม่ถูกต้องหรือหมดอายุครับ\n\nกรุณาพิมพ์รหัส 6 หลักอีกครั้ง\nหรือพิมพ์ \"ส่งใหม่\" เพื่อขอรหัสใหม่",
                ];
            }

            // OTP ถูกต้อง → อัพเดท seller
            $seller = FreshMarketSeller::findByLineUserId($conversation->line_user_id);
            if ($seller) {
                $seller->update(['phone_verified_at' => now()]);
            }

            // เริ่มลงขาย → listing_photos
            $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_PHOTOS, [
                'listing' => [
                    'images' => [],
                    'image_count' => 0,
                    'started_at' => now()->toIso8601String(),
                ],
            ]);

            $progress = $conversation->getProgressText();

            return [
                'text' => "✅ ยืนยันเบอร์โทรเรียบร้อยครับ!\n\n{$progress}\n\n📸 ส่งรูปสินค้ามาเลยครับ (ได้สูงสุด 5 รูป)\n\nพิมพ์ \"ยกเลิก\" ถ้าต้องการเริ่มใหม่",
            ];

        } catch (\Exception $e) {
            Log::error('FreshMarket: OTP verify error', ['error' => $e->getMessage()]);

            return [
                'text' => '⚠️ เกิดข้อผิดพลาดครับ กรุณาลองใหม่อีกครั้ง',
            ];
        }
    }

    // ╔══════════════════════════════════════════╗
    // ║  SELLER LISTING FLOW HANDLERS            ║
    // ╚══════════════════════════════════════════╝

    /**
     * listing_photos + image → รับรูป เก็บใน context
     */
    protected function handleListingPhotos_Image(FreshMarketConversation $conversation, string $imageUrl, array $extra): array
    {
        $ctx = $conversation->getFlowContext('listing');
        $images = $ctx['images'] ?? [];

        // ส่งรูปเพิ่มตอนอยู่ขั้นรายละเอียด: คำว่า "เสร็จ" ใช้ไม่ได้แล้ว (จะถูกอ่านเป็นชื่อสินค้า)
        $next = $conversation->conversation_state === FreshMarketConversation::STATE_LISTING_DETAILS
            ? 'พิมพ์ชื่อสินค้า ราคา และหน่วยได้เลยครับ เช่น "ผักบุ้งจีน 25 บาท/กำ"'
            : 'พิมพ์ "เสร็จ" เพื่อไปขั้นตอนถัดไปครับ';

        // ป้องกันรูปซ้ำ
        if (in_array($imageUrl, $images)) {
            return ['text' => '📸 รูปนี้มีอยู่แล้วครับ ส่งรูปอื่นมาเพิ่มได้เลยครับ'];
        }

        // จำกัด 5 รูป — เช็คก่อนเพิ่ม
        if (count($images) >= self::MAX_LISTING_PHOTOS) {
            $progress = $conversation->getProgressText();

            return [
                'text' => "{$progress}\n\n📸 รับได้สูงสุด 5 รูปครับ (ตอนนี้มี 5 รูปแล้ว)\n\n{$next}",
            ];
        }

        $images[] = $imageUrl;
        $imageCount = count($images);

        $conversation->setFlowContext('listing', [
            'images' => $images,
            'image_count' => $imageCount,
            'started_at' => $ctx['started_at'] ?? now()->toIso8601String(),
        ]);

        $progress = $conversation->getProgressText();

        // ครบ 5 รูป → auto-advance
        if ($imageCount >= self::MAX_LISTING_PHOTOS) {
            $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_DETAILS);
            $newProgress = $conversation->getProgressText();

            return [
                'text' => "{$newProgress}\n\n📸 ได้ 5 รูปครบแล้วครับ!\n\n📝 บอกรายละเอียดสินค้าได้เลยครับ\n• ชื่อสินค้า\n• ราคา\n• หน่วย (กก./ถุง/กำ/ชิ้น)\n\nเช่น \"มะม่วงน้ำดอกไม้ 120 บาท/กก.\"",
            ];
        }

        $remaining = self::MAX_LISTING_PHOTOS - $imageCount;

        return [
            'text' => "{$progress}\n\n📸 ได้รับรูปที่ {$imageCount} แล้วครับ!\n\nส่งรูปเพิ่มได้อีก {$remaining} รูป\nหรือ{$next}",
        ];
    }

    /**
     * listing_photos + text → "เสร็จ" ไป details หรือแนะนำ
     */
    protected function handleListingPhotos_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $msg = mb_strtolower(trim($message));
        $ctx = $conversation->getFlowContext('listing');
        $imageCount = $ctx['image_count'] ?? 0;

        // เช็คคำสั่ง "เสร็จ"/"done"/"ต่อ"
        if (in_array($msg, ['เสร็จ', 'done', 'ต่อ', 'ถัดไป', 'next', 'เสร็จแล้ว'])) {
            if ($imageCount === 0) {
                return [
                    'text' => "⚠️ ยังไม่มีรูปสินค้าเลยครับ\n\n📸 กรุณาส่งรูปสินค้าอย่างน้อย 1 รูปก่อนนะครับ",
                ];
            }

            $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_DETAILS);
            $progress = $conversation->getProgressText();

            return [
                'text' => "{$progress}\n\n📝 บอกรายละเอียดสินค้าได้เลยครับ\n• ชื่อสินค้า\n• ราคา\n• หน่วย (กก./ถุง/กำ/ชิ้น)\n\nเช่น \"ผักบุ้งจีน 25 บาท/กำ\"",
            ];
        }

        // ข้อความอื่น → แนะนำ
        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\nตอนนี้รอรูปสินค้าอยู่ครับ 📸\n".($imageCount > 0 ? "มีรูปแล้ว {$imageCount} รูป\n\n" : "\n")."• ส่งรูปมาได้เลยครับ (สูงสุด 5 รูป)\n• พิมพ์ \"เสร็จ\" เมื่อส่งรูปครบ\n• พิมพ์ \"ยกเลิก\" เพื่อเริ่มใหม่",
        ];
    }

    /**
     * listing_details + text → AI parse ชื่อ/ราคา/หน่วย
     */
    protected function handleListingDetails_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $ctx = $conversation->getFlowContext('listing');

        // ได้ชื่อ+ราคาแล้ว รอแค่จำนวนสต็อก → รับตัวเลขตรงๆ ได้เลย (ไม่ต้องเรียก AI)
        if (! empty($ctx['title']) && ! empty($ctx['price']) && empty($ctx['quantity'])) {
            $stock = $this->parseStockFromText($message, true);

            if ($stock !== null) {
                $conversation->setFlowContext('listing', ['quantity' => $stock]);

                return $this->goToListingLocation($conversation);
            }
        }

        // ราคาที่ระบบอ่านได้แต่ไม่พบในข้อความ (รอบก่อน) → ผู้ขายพิมพ์ยืนยัน = ใช้ราคานั้น
        $reply = mb_strtolower(trim($message));
        if (! empty($ctx['price_suggested']) && empty($ctx['price']) && in_array($reply, self::LISTING_CONFIRM_WORDS, true)) {
            $conversation->setFlowContext('listing', ['price' => (float) $ctx['price_suggested'], 'price_suggested' => null]);

            return $this->listingDetailsNextStep($conversation);
        }

        // 1) AI สกัดข้อมูลจากข้อความ (ล่ม/ติดโควต้า/ตอบผิดรูป = null → ใช้ตัวแยกแบบกฎแทน ไม่บอกผู้ขายว่าพิมพ์ผิด)
        try {
            $ai = $this->aiService->parseListingDetailsFromText($message, $ctx);
        } catch (\Throwable $e) {
            $ai = null;
        }
        $parsed = is_array($ai) ? $ai : [];

        // 2) ราคาจาก AI ต้องเป็นตัวเลขที่ผู้ขายพิมพ์เองจริง (กัน AI เดา/คิดเลขเอง) — ไม่พบ = ถามยืนยันก่อน ไม่บันทึก
        $price = self::listingNumber($parsed['price'] ?? null);
        $unverifiedPrice = null;
        if ($price !== null && ! self::priceAppearsInText($price, $message)) {
            $unverifiedPrice = $price;
            $price = null;
        }

        // 3) ตัวแยกแบบกฎ เติมส่วนที่ AI ไม่ได้ให้ (ราคาจากกฎมาจากข้อความโดยตรงเสมอ)
        $rx = $this->parseListingDetailsByPattern($message, $ctx);
        if ($price !== null && $rx['price'] !== null && abs($price - $rx['price']) >= 0.005) {
            // AI หยิบเลขอื่นในข้อความ (เช่น จำนวนสต็อก) ไม่ตรงกับเลขที่ร้านเขียนกำกับว่าเป็นราคา → ถามยืนยัน ไม่เดาเอง
            $unverifiedPrice = $price;
            $price = null;
        } elseif ($price === null && $rx['price'] !== null) {
            $price = $rx['price'];
            $unverifiedPrice = null;
        }

        $title = trim((string) ($parsed['title'] ?? ''));
        if ($title === '' && $rx['title'] !== null) {
            $title = $rx['title'];
        }
        $unit = trim((string) ($parsed['unit'] ?? '')) ?: ($rx['unit'] ?? '');
        $stock = isset($parsed['quantity']) && is_numeric($parsed['quantity']) && (int) $parsed['quantity'] > 0
            ? min(100000, (int) $parsed['quantity'])
            : ($rx['quantity'] ?? null);

        // 4) ตรวจเหมือนฟอร์มในแอป: ชื่อ ≤ 200 ตัวอักษร · ราคา 1–1,000,000 บาท
        $errors = [];
        if ($title !== '' && mb_strlen($title) > self::LISTING_TITLE_MAX) {
            $errors[] = 'ชื่อสินค้ายาวได้ไม่เกิน '.self::LISTING_TITLE_MAX.' ตัวอักษร กรุณาพิมพ์ชื่อให้สั้นลง';
            $title = '';
        }
        if ($price !== null && ($price < self::LISTING_PRICE_MIN || $price > self::LISTING_PRICE_MAX)) {
            $errors[] = 'ราคาต้องอยู่ระหว่าง 1 ถึง 1,000,000 บาท';
            $price = null;
        }
        if ($unverifiedPrice !== null && ($unverifiedPrice < self::LISTING_PRICE_MIN || $unverifiedPrice > self::LISTING_PRICE_MAX)) {
            $unverifiedPrice = null;
        }

        // 5) บันทึกเท่าที่ได้ (ข้อความนี้ทับค่าเดิม) — ราคาที่ยังไม่ยืนยันเก็บแยกไว้ ไม่ใช่ราคาขาย
        $update = array_filter([
            'title' => $title !== '' ? $title : null,
            'price' => $price,
            'unit' => $unit !== '' ? mb_substr($unit, 0, 30) : null,
            'description' => isset($parsed['description']) && is_string($parsed['description']) && trim($parsed['description']) !== ''
                ? mb_substr(trim($parsed['description']), 0, 2000) : null,
            'category_hint' => isset($parsed['category_hint']) && is_string($parsed['category_hint']) ? $parsed['category_hint'] : null,
            'is_organic' => isset($parsed['is_organic']) ? (bool) $parsed['is_organic'] : null,
            'quantity' => $stock,
        ], fn ($v) => $v !== null);

        if ($price !== null) {
            $update['price_suggested'] = null;
        } elseif ($unverifiedPrice !== null) {
            $update['price_suggested'] = $unverifiedPrice;
        }

        if ($update !== []) {
            $conversation->setFlowContext('listing', $update);
        }

        return $this->listingDetailsNextStep($conversation, $errors);
    }

    /** คำตอบที่ถือว่า "ยืนยันราคาที่ระบบอ่านได้" */
    private const LISTING_CONFIRM_WORDS = ['ยืนยัน', 'ใช่', 'ถูก', 'ถูกต้อง', 'ตกลง', 'โอเค', 'ok', 'yes'];

    /** กติกาเดียวกับฟอร์มลงขายในแอป (FreshMarketApiController::storeListing) */
    private const LISTING_TITLE_MAX = 200;

    private const LISTING_PRICE_MIN = 1.0;

    private const LISTING_PRICE_MAX = 1000000.0;

    /**
     * หน่วยขายที่รู้จัก (คำที่ผู้ขายพิมพ์ → หน่วยมาตรฐาน)
     *
     * @var array<string, string>
     */
    private const LISTING_UNITS = [
        'กิโลกรัม' => 'กก.', 'กิโล' => 'กก.', 'กก.' => 'กก.', 'กก' => 'กก.', 'โล' => 'กก.', 'kg' => 'กก.',
        'ขีด' => 'ขีด', 'ถุง' => 'ถุง', 'กำ' => 'กำ', 'ชิ้น' => 'ชิ้น', 'ลูก' => 'ลูก', 'แพ็ค' => 'แพ็ค', 'แพ็ก' => 'แพ็ค',
        'แพค' => 'แพ็ค', 'กล่อง' => 'กล่อง', 'ขวด' => 'ขวด', 'จาน' => 'จาน', 'ห่อ' => 'ห่อ', 'มัด' => 'มัด', 'หวี' => 'หวี',
        'ตัว' => 'ตัว', 'ไม้' => 'ไม้', 'ถ้วย' => 'ถ้วย', 'แก้ว' => 'แก้ว', 'กระปุก' => 'กระปุก', 'ชุด' => 'ชุด', 'หัว' => 'หัว',
        'ฟอง' => 'ฟอง', 'แผง' => 'แผง', 'ลัง' => 'ลัง', 'กระสอบ' => 'กระสอบ', 'แผ่น' => 'แผ่น', 'ซอง' => 'ซอง', 'ต้น' => 'ต้น',
    ];

    /**
     * ขั้นต่อไปของการกรอกรายละเอียดสินค้า (อ่านจาก context ล่าสุด)
     *
     * ครบชื่อ+ราคา → ถามจำนวน (ถ้ายังไม่รู้) → ไปปักหมุด · ราคายังไม่ยืนยัน → ถามยืนยัน · ไม่ครบ → บอกสิ่งที่ขาด
     *
     * @param  array<int, string>  $errors  ข้อผิดพลาดที่ต้องบอกผู้ขาย (ชื่อยาวเกิน/ราคาเกินช่วง)
     */
    protected function listingDetailsNextStep(FreshMarketConversation $conversation, array $errors = []): array
    {
        $ctx = $conversation->getFlowContext('listing');
        $progress = $conversation->getProgressText();
        $errorText = $errors !== [] ? "\n\n⚠️ ".implode("\n⚠️ ", $errors) : '';

        if ($errors === [] && ! empty($ctx['title']) && ! empty($ctx['price'])) {
            // ยังไม่รู้ว่ามีของกี่ชิ้น → ถามก่อน (สต็อก 0 = สินค้าไม่แสดง/สั่งไม่ได้)
            if (empty($ctx['quantity'])) {
                $unit = $ctx['unit'] ?? 'ชิ้น';

                return [
                    'text' => "{$progress}\n\n✅ {$ctx['title']} ฿".self::listingMoney($ctx['price'])."/{$unit}\n\n📦 มีสินค้าพร้อมขายกี่ {$unit} ครับ?\nพิมพ์ตัวเลขได้เลย เช่น \"20\"",
                ];
            }

            return $this->goToListingLocation($conversation);
        }

        if (empty($ctx['price']) && ! empty($ctx['price_suggested']) && $errors === []) {
            $suggested = self::listingMoney($ctx['price_suggested']);

            return [
                'text' => "{$progress}\n\n🤔 พี่ตลาดอ่านราคาได้ ฿{$suggested} แต่ยังไม่แน่ใจว่าตรงกับที่พิมพ์มาไหมครับ\n\nพิมพ์ \"ยืนยัน\" ถ้าราคา ฿{$suggested} ถูกต้อง\nหรือพิมพ์ราคาที่ถูกต้อง เช่น \"45 บาท\"",
            ];
        }

        $missing = [];
        if (empty($ctx['title'])) {
            $missing[] = '• ชื่อสินค้า';
        }
        if (empty($ctx['price'])) {
            $missing[] = '• ราคา';
        }
        if (empty($ctx['unit'])) {
            $missing[] = '• หน่วย (กก./ถุง/กำ/ชิ้น)';
        }
        $missingText = ! empty($missing) ? "\n\nยังขาด:\n".implode("\n", $missing) : '';

        return [
            'text' => "{$progress}{$errorText}\n\nพี่ตลาดต้องการข้อมูลเพิ่มครับ{$missingText}\n\nพิมพ์มาได้เลยครับ เช่น \"ผักบุ้งจีน 25 บาท/กำ มี 20 กำ\"",
        ];
    }

    /**
     * ตัวแยกชื่อ/ราคา/หน่วย/จำนวนแบบกฎ (ใช้ได้แม้ AI ล่ม) — ราคาต้องมีคำบอกราคากำกับ (บาท/฿/"/หน่วย"/"หน่วยละ")
     * หรือเป็นตัวเลขล้วนเมื่อมีชื่อสินค้าแล้วและกำลังรอราคา
     *
     * @param  array<string, mixed>  $ctx  context การลงขายตอนนี้
     * @return array{title: ?string, price: ?float, unit: ?string, quantity: ?int}
     */
    public function parseListingDetailsByPattern(string $message, array $ctx = []): array
    {
        $text = self::normalizeListingDigits(trim($message));
        $result = ['title' => null, 'price' => null, 'unit' => null, 'quantity' => null];

        if ($text === '') {
            return $result;
        }

        $units = array_keys(self::LISTING_UNITS);
        usort($units, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $unitRe = implode('|', array_map(fn ($u) => preg_quote($u, '/'), $units));
        $num = '(\d{1,7}(?:\.\d{1,2})?)';

        $match = null;
        $unitWord = null;
        $priceText = null;

        if (preg_match('/'.$num.'\s*(?:บาท|บ\.|฿)?\s*(?:\/|ต่อ)\s*('.$unitRe.')/iu', $text, $m, PREG_OFFSET_CAPTURE)) {
            // "120 บาท/กก." · "45/ถุง" · "25 บาทต่อกำ"
            [$match, $priceText, $unitWord] = [$m[0], $m[1][0], $m[2][0]];
        } elseif (preg_match('/('.$unitRe.')\s*ละ\s*'.$num.'/iu', $text, $m, PREG_OFFSET_CAPTURE)) {
            // "กิโลละ 120" · "ถุงละ 50 บาท"
            [$match, $unitWord, $priceText] = [$m[0], $m[1][0], $m[2][0]];
        } elseif (preg_match('/฿\s*'.$num.'|'.$num.'\s*(?:บาท|บ\.)/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            // "฿45" · "45 บาท" (ไม่บอกหน่วย)
            $match = $m[0];
            $priceText = ($m[1][0] ?? '') !== '' ? $m[1][0] : ($m[2][0] ?? null);
        } elseif (! empty($ctx['title']) && empty($ctx['price']) && preg_match('/^'.$num.'$/u', $text, $m)) {
            // กำลังรอราคา + พิมพ์ตัวเลขล้วน "45"
            $priceText = $m[1];
        }

        if ($priceText !== null && is_numeric($priceText)) {
            $result['price'] = round((float) $priceText, 2);
        }

        if ($unitWord !== null) {
            $result['unit'] = self::LISTING_UNITS[mb_strtolower($unitWord)] ?? self::LISTING_UNITS[$unitWord] ?? $unitWord;
        }

        // ชื่อ = ข้อความก่อนส่วนบอกราคา (ตัดคำว่า "ขาย"/"ราคา" และเครื่องหมายหัวท้าย)
        if ($match !== null) {
            $before = mb_strcut($text, 0, (int) $match[1]);
            $before = preg_replace('/^\s*(?:ขาย|มีขาย|ลงขาย)\s*/u', '', $before) ?? $before;
            $before = preg_replace('/\s*(?:ราคา|ขาย)\s*$/u', '', $before) ?? $before;
            $title = trim($before, " \t\n\r\0\x0B,.:;-–—|/");
            $result['title'] = $title !== '' ? $title : null;
        }

        $result['quantity'] = $this->parseStockFromText($text, false);

        return $result;
    }

    /**
     * ตัวเลขนี้อยู่ในข้อความของผู้ขายจริงไหม (เลขไทย/อารบิก · มีคอมมาหลักพันได้ · ติดคำว่า บาท/฿ ได้)
     */
    public static function priceAppearsInText(float $price, string $text): bool
    {
        $normalized = self::normalizeListingDigits($text);

        preg_match_all('/\d+(?:\.\d+)?/u', $normalized, $matches);
        foreach ($matches[0] as $number) {
            if (abs((float) $number - $price) < 0.005) {
                return true;
            }
        }

        return false;
    }

    /**
     * เลขไทย → เลขอารบิก + ตัดคอมมาหลักพัน ("๑,๒๐๐" → "1200")
     */
    public static function normalizeListingDigits(string $text): string
    {
        $text = strtr($text, ['๐' => '0', '๑' => '1', '๒' => '2', '๓' => '3', '๔' => '4', '๕' => '5', '๖' => '6', '๗' => '7', '๘' => '8', '๙' => '9']);

        return preg_replace('/(?<=\d),(?=\d{3}(?:\D|$))/u', '', $text) ?? $text;
    }

    /**
     * ราคาจาก AI → ตัวเลข (รับ "120", 120, "120 บาท", "๑๒๐") · อ่านไม่ได้ = null
     */
    private static function listingNumber(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }

        if (is_string($value) && preg_match('/\d+(?:\.\d+)?/u', self::normalizeListingDigits($value), $m)) {
            return round((float) $m[0], 2);
        }

        return null;
    }

    /**
     * ราคาในข้อความแชท: ทศนิยมเฉพาะเมื่อมีสตางค์ (12.50 → "12.50", 45 → "45", 1200 → "1,200")
     */
    public static function listingMoney(mixed $price): string
    {
        return \App\Support\RiderWebUi::money(is_numeric($price) ? (float) $price : 0.0);
    }

    /**
     * ข้อมูลสินค้าครบ → ไปขั้นตอนระบุพิกัดร้าน
     */
    protected function goToListingLocation(FreshMarketConversation $conversation): array
    {
        $ctx = $conversation->getFlowContext('listing');
        $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_LOCATION);
        $progress = $conversation->getProgressText();

        $title = $ctx['title'] ?? 'สินค้า';
        $price = self::listingMoney($ctx['price'] ?? 0);
        $unit = $ctx['unit'] ?? 'ชิ้น';
        $stock = (int) ($ctx['quantity'] ?? 0);

        return [
            'text' => "{$progress}\n\n✅ ข้อมูลสินค้า:\n• ชื่อ: {$title}\n• ราคา: ฿{$price}/{$unit}\n• มีขาย: {$stock} {$unit}\n\n📍 กดปุ่ม \"ส่งตำแหน่ง\" เพื่อระบุพิกัดร้านครับ\n\nหรือพิมพ์ \"ข้าม\" ถ้าจะใช้พิกัดเดิม",
        ];
    }

    /**
     * อ่านจำนวนสต็อกจากข้อความ
     *
     * @param  bool  $bareNumberAllowed  true = ข้อความที่เป็นตัวเลขล้วน (ตอบคำถาม "มีกี่ชิ้น") ถือเป็นจำนวน
     * @return int|null จำนวน (1-100000) หรือ null ถ้าไม่พบ
     *
     * @example parseStockFromText('ผักบุ้ง 25 บาท มี 20 กำ', false) // 20
     * @example parseStockFromText('15', true) // 15
     */
    protected function parseStockFromText(string $message, bool $bareNumberAllowed): ?int
    {
        $text = trim($message);

        if ($bareNumberAllowed && preg_match('/^(\d{1,6})\s*\S{0,10}$/u', $text, $m)) {
            $qty = (int) $m[1];

            return $qty > 0 && $qty <= 100000 ? $qty : null;
        }

        if (preg_match('/(?:มี|สต็อก|สต๊อก|stock|จำนวน|เหลือ|ทั้งหมด)\s*(\d{1,6})/iu', $text, $m)) {
            $qty = (int) $m[1];

            return $qty > 0 && $qty <= 100000 ? $qty : null;
        }

        return null;
    }

    /**
     * listing_location + location → รับพิกัด ไป review
     */
    protected function handleListingLocation_Location(FreshMarketConversation $conversation, float $lat, float $lng, array $extra): array
    {
        $conversation->setFlowContext('listing', [
            'latitude' => $lat,
            'longitude' => $lng,
        ]);

        return $this->showListingReview($conversation);
    }

    /**
     * listing_location + text → "ข้าม" ใช้พิกัดเดิม
     */
    protected function handleListingLocation_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $msg = mb_strtolower(trim($message));

        // "ข้าม" → ใช้พิกัดเดิมของ seller หรือพิกัดค้นหาล่าสุด
        if (in_array($msg, ['ข้าม', 'skip', 'ใช้เดิม', 'ใช้พิกัดเดิม'])) {
            $lat = $conversation->last_search_latitude;
            $lng = $conversation->last_search_longitude;

            // ลองหาจาก seller
            if (! $lat && $conversation->seller_id) {
                $seller = FreshMarketSeller::find($conversation->seller_id);
                $lat = $seller?->latitude;
                $lng = $seller?->longitude;
            }

            if ($lat && $lng) {
                $conversation->setFlowContext('listing', [
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lng,
                ]);

                return $this->showListingReview($conversation);
            }

            return [
                'text' => "⚠️ ยังไม่มีพิกัดที่บันทึกไว้ครับ\n\n📍 กรุณากดปุ่ม \"ส่งตำแหน่ง\" เพื่อระบุพิกัดร้านครับ",
            ];
        }

        // ข้อความอื่น → แนะนำ
        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\nตอนนี้รอพิกัดร้านครับ 📍\n\n• กดปุ่ม \"+\" → \"ส่งตำแหน่ง\" ใน LINE\n• หรือพิมพ์ \"ข้าม\" ถ้าจะใช้พิกัดเดิม\n• พิมพ์ \"ยกเลิก\" เพื่อเริ่มใหม่",
        ];
    }

    /**
     * listing_review + text → "ยืนยัน"/"แก้ไข"
     */
    protected function handleListingReview_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $msg = mb_strtolower(trim($message));

        // ยืนยัน
        if (in_array($msg, ['ยืนยัน', 'ตกลง', 'ok', 'confirm', 'ใช่', 'โอเค'])) {
            return $this->createListingFromContext($conversation);
        }

        // แก้ไข
        if (in_array($msg, ['แก้ไข', 'edit', 'แก้', 'เปลี่ยน'])) {
            return $this->handleListingEditPostback($conversation);
        }

        // ข้อความอื่น → แนะนำ
        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\nกรุณาพิมพ์:\n• \"ยืนยัน\" - ลงขายสินค้า\n• \"แก้ไข\" - กลับไปแก้ไขข้อมูล\n• \"ยกเลิก\" - ยกเลิกการลงขาย",
        ];
    }

    // ╔══════════════════════════════════════════╗
    // ║  BUYER SEARCH FLOW HANDLERS              ║
    // ╚══════════════════════════════════════════╝

    /**
     * search_location + location → ค้นหาสินค้าใกล้ตัว
     */
    protected function handleSearchLocation_Location(FreshMarketConversation $conversation, float $lat, float $lng, array $extra): array
    {
        return $this->searchNearbyAndRespond($conversation, $lat, $lng);
    }

    /**
     * search_location + text → พิมพ์ชื่อของมาก็ค้นให้ (ไม่บังคับส่งตำแหน่ง) · ถามเรื่องอื่นก็ตอบ
     */
    protected function handleSearchLocation_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $progress = $conversation->getProgressText();

        return $this->answerFreely($conversation, $message, $extra, true) ?? [
            'text' => "{$progress}\n\n📍 ส่งตำแหน่งมาให้พี่ตลาดก่อนนะครับ จะได้หาของใกล้บ้านให้\nกดปุ่ม \"+\" → \"ส่งตำแหน่ง\" ใน LINE\n\nหรือพิมพ์ชื่อของที่อยากได้มาเลยก็ได้ครับ เช่น \"ส้มตำ\"",
            'quick_replies' => [
                ['label' => '📍 ส่งตำแหน่ง', 'location' => true],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
        ];
    }

    /**
     * search_browsing + text → ค้นใหม่ หรือถามเรื่องอื่น
     */
    protected function handleSearchBrowsing_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        return $this->answerFreely($conversation, $message, $extra, true) ?? $this->buildGreetingWithButtons($conversation);
    }

    // ╔══════════════════════════════════════════╗
    // ║  BUYER ORDER FLOW HANDLERS               ║
    // ╚══════════════════════════════════════════╝

    /**
     * order_select + text → ผู้ใช้พิมพ์ข้อความขณะเลือกสินค้า
     *
     * ถ้าเป็นตัวเลข → พยายาม match กับ listing จากผลค้นหาล่าสุด
     * ถ้าเป็นข้อความ → ค้นหาใหม่ด้วย query
     */
    protected function handleOrderSelect_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $searchCtx = $conversation->getFlowContext('search');
        $listingIds = $searchCtx['result_listing_ids'] ?? [];

        // ถ้าพิมพ์ตัวเลข → ลอง match กับ listing
        $msg = trim($message);
        if (is_numeric($msg)) {
            $index = (int) $msg - 1;
            if (isset($listingIds[$index])) {
                $listing = FreshMarketListing::find($listingIds[$index]);
                if ($listing && $listing->isAvailableForPurchase()) {
                    // ร้านปิดอยู่ → บอกตั้งแต่ตอนเลือกสินค้า
                    if ($blocked = $this->shopClosedReply($listing)) {
                        return $blocked;
                    }

                    // เริ่ม order flow เหมือน postback
                    $conversation->startFlow(FreshMarketConversation::STATE_ORDER_QUANTITY, [
                        'order' => [
                            'listing_id' => $listing->id,
                            'listing_title' => $listing->title,
                            'listing_price' => $listing->price,
                            'listing_unit' => $listing->unit,
                            'seller_shop_name' => $listing->seller?->shop_name ?? 'ร้านค้า',
                            'started_at' => now()->toIso8601String(),
                        ],
                    ]);

                    $progress = $conversation->getProgressText();

                    return [
                        'text' => "{$progress}\n\n🛒 {$listing->title}\n💰 ".FreshMarketLineService::baht($listing->price)." / {$listing->unit}\n\nจะสั่งกี่ {$listing->unit} ครับ?\nนัดรับเองหรือให้ส่ง?",
                    ];
                }
            }
        }

        return $this->handleSearchBrowsing_Text($conversation, $message, $extra);
    }

    /**
     * order_quantity + text → AI parse จำนวนและวิธีรับ
     */
    protected function handleOrderQuantity_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $ctx = $conversation->getFlowContext('order');

        // ลอง parse จำนวนจากข้อความ
        $parsed = $this->parseOrderQuantityFromText($message, $ctx);

        if ($parsed && ! empty($parsed['quantity'])) {
            $quantity = (int) $parsed['quantity'];
            $deliveryType = $parsed['delivery_type'] ?? 'pickup';

            // เขียนได้เฉพาะเมื่อยังเป็นสินค้าที่กำลังคิดราคาอยู่ — ลูกค้ากดเลือกสินค้าอื่นระหว่างนี้ ใบสรุปจะเป็นของชิ้นใหม่ในราคาชิ้นเก่า
            $sameItem = ['listing_id' => $ctx['listing_id'] ?? null, 'started_at' => $ctx['started_at'] ?? null];

            // จำวิธีรับไว้ก่อนเสมอ — ขั้นถัดไปอาจหยุดกลางทาง (เงินไม่พอ/จำนวนผิด) แล้วลูกค้าตอบใหม่แค่ "2"
            // 🐛 เดิมบอกให้เติมเงิน พอเติมแล้วพิมพ์ "2" ออเดอร์ส่งถึงบ้านกลายเป็นนัดรับเอง
            if (! $conversation->setFlowContext('order', ['delivery_type' => $deliveryType], $sameItem)) {
                return $this->itemChangedReply($conversation);
            }

            // ราคาจริงจากตัวคำนวณเดียวกับตอนสร้างออเดอร์ (LINE ยังเลือกตัวเลือกไม่ได้ → กลุ่มบังคับใช้ตัวเลือกที่ถูกที่สุด)
            // ยอดที่ผู้ซื้อกด "ยืนยัน" ต้องตรงกับยอดที่ถูกเก็บจริง
            $pricedListing = FreshMarketListing::with('seller')->find($ctx['listing_id'] ?? 0);

            if (! $pricedListing || ! $pricedListing->isAvailableForPurchase()) {
                $conversation->resetToIdle();

                return ['text' => 'ขอโทษครับ สินค้านี้ไม่พร้อมขายแล้วครับ 😅'];
            }

            // ร้านเพิ่งปิด → จบตรงนี้ (เดิมแนะนำให้ไปรับเองที่ร้านที่ปิดอยู่)
            if ($closed = $this->shopClosedReply($pricedListing)) {
                $conversation->resetToIdle();

                return $closed;
            }

            try {
                // นัดรับ = ราคาร้าน (ไม่บวก GP) · ส่งไรเดอร์ = ราคาร้าน + GP — ช่องทางเดียวกับตอนสร้างออเดอร์
                $priced = app(FreshMarketOptionService::class)->resolveLine(
                    $pricedListing, [], $quantity, null, true, FreshMarketService::channelForDelivery($deliveryType)
                );
            } catch (FreshMarketException $e) {
                return ['text' => '⚠️ '.$e->getMessage()."\n\nพิมพ์จำนวนใหม่ หรือสั่งผ่านแอป/เว็บเพื่อเลือกตัวเลือกเองได้ครับ"];
            }

            $conversation->setFlowContext('order', ['quantity' => $quantity], $sameItem);

            $unitPrice = (float) $priced['unit_price'];
            $totalAmount = (float) $priced['line_total'];
            $optionsLabel = collect($priced['selected_options'])
                ->map(fn (array $o) => $o['group_name'].': '.$o['name'].($o['price_delta'] > 0 ? ' (+'.FreshMarketLineService::baht($o['price_delta']).')' : ''))
                ->implode(', ');

            // ค่าส่งไรเดอร์คำนวณฝั่งเซิร์ฟเวอร์จากร้าน → ตำแหน่งผู้ซื้อ (ตัวเลขเดียวกับตอนสร้างออเดอร์)
            $deliveryFee = 0;
            $dropOff = [];
            if ($deliveryType === 'rider') {
                // จุดส่ง = ตำแหน่งที่ส่งมาในขั้นสั่งซื้อ หรือพิกัดค้นหาที่เพิ่งส่ง (พิกัดเก่าห้ามใช้ — ของจะไปผิดที่)
                [$buyerLat, $buyerLng] = isset($ctx['buyer_latitude'], $ctx['buyer_longitude'])
                    ? [$ctx['buyer_latitude'], $ctx['buyer_longitude']]
                    : ($conversation->recentSearchPin() ?? [null, null]);

                if (! $buyerLat || ! $buyerLng) {
                    return [
                        'text' => "📍 ให้ไรเดอร์ไปส่งที่ไหนครับ?\n\nกดปุ่ม \"+\" → \"ส่งตำแหน่ง\" เพื่อปักหมุดจุดส่งของครับ",
                    ];
                }

                $listing = FreshMarketListing::with('seller')->find($ctx['listing_id'] ?? 0);
                // ส่งยอดสินค้า → ค่าส่งที่ร้านออก/โบนัสถูกจำกัดไม่ให้เกินรายได้ร้าน (ไรเดอร์รอบ 2 C1 — ตรงกับตอนสร้างออเดอร์)
                $quote = $listing
                    // รายได้ร้าน = ยอดราคาร้านของบรรทัด (GP บวกบนราคาร้าน 2026-12-19) — ไม่ถอด GP จากยอดออนไลน์ซ้ำ
                    ? $this->marketService->quoteDelivery($listing, (float) $buyerLat, (float) $buyerLng, $totalAmount, (float) ($priced['store_line_total'] ?? $totalAmount))
                    : ['available' => false, 'message' => 'ไม่พบสินค้านี้แล้วครับ'];

                if (! $quote['available']) {
                    $conversation->setFlowContext('order', ['delivery_type' => 'pickup'], $sameItem);

                    return [
                        'text' => '⚠️ '.($quote['message'] ?? 'ส่งด้วยไรเดอร์ไม่ได้ในขณะนี้')."\n\nพิมพ์ \"{$quantity} นัดรับ\" เพื่อไปรับเองที่ร้านได้ครับ",
                    ];
                }

                // ไรเดอร์รอบ 2: ผู้ซื้อจ่าย fee (= buyer_fee) — ร้านเลือกส่งฟรีได้
                $deliveryFee = (float) ($quote['fee'] ?? $quote['total_fee']);
                $dropOff = [
                    'buyer_latitude' => (float) $buyerLat,
                    'buyer_longitude' => (float) $buyerLng,
                    'buyer_address' => $ctx['buyer_address'] ?? null,
                ];
                $conversation->setFlowContext('order', $dropOff, $sameItem);
            }

            // 🚫 (2026-12-17) ไม่มีเก็บเงินปลายทางแล้ว — LINE หัก Wallet เสมอ ทั้งนัดรับและส่งด้วยไรเดอร์ (แสดงในสรุปก่อนกดยืนยัน)
            try {
                $paymentMethod = $this->marketService->resolvePaymentMethod(
                    null,
                    $this->marketService->defaultPaymentFor($deliveryType, 'wallet')
                );
            } catch (FreshMarketException $e) {
                $conversation->resetToIdle();

                return ['text' => '⚠️ '.$e->getMessage()];
            }

            // ยอด Wallet ไม่พอ → บอกให้เติมเงินตั้งแต่ขั้นสรุป (ข้อความนี้ถูกส่งกลับเป็น reply ของ event นี้ — ไม่ push)
            $prepaidProblem = $this->walletPrepaidProblem($conversation, round($totalAmount + $deliveryFee, 2));
            if ($prepaidProblem !== null) {
                return ['text' => $prepaidProblem];
            }

            // ใบสรุป + ไปขั้นตอน review ในก้อนเดียว (สินค้า จุดส่ง ราคา ต้องเป็นชุดเดียวกับที่คิดไว้ข้างบน)
            $reviewReady = DB::transaction(fn () => $conversation->setFlowContext('order', $dropOff + [
                'quantity' => $quantity,
                'delivery_type' => $deliveryType,
                'payment_method' => $paymentMethod,
                'unit_price' => $unitPrice,
                'options_label' => $optionsLabel !== '' ? $optionsLabel : null,
                // ตัวเลือกที่ระบบเลือกให้ในใบนี้ — ตอนสั่งต้องได้ตัวเดียวกับที่ผู้ซื้อเห็น (ห้ามเลือกใหม่เงียบ ๆ)
                'option_ids' => $priced['option_ids'],
                'total_amount' => $totalAmount,
                'delivery_fee' => $deliveryFee,
                // ใบสรุปใหม่ = รหัสใหม่ (ใบก่อนหน้าใช้ไม่ได้ทันที)
                'review_token' => Str::random(16),
            ], $sameItem) && $conversation->transitionTo(FreshMarketConversation::STATE_ORDER_REVIEW));

            return $reviewReady ? $this->showOrderReview($conversation) : $this->itemChangedReply($conversation);
        }

        // parse ไม่ได้ → ถามใหม่
        $progress = $conversation->getProgressText();
        $title = $ctx['listing_title'] ?? 'สินค้า';
        $unit = $ctx['listing_unit'] ?? 'ชิ้น';

        return [
            'text' => "{$progress}\n\nจะสั่ง {$title} กี่ {$unit} ครับ?\nแล้วจะนัดรับเองหรือให้ส่ง?\n\nเช่น \"3 {$unit} นัดรับ\" หรือ \"2 {$unit} ส่งให้\"",
        ];
    }

    /**
     * ระหว่างคิดราคา ลูกค้ากดเลือกสินค้าอื่น/ยกเลิกไปแล้ว → ไม่ออกใบสรุปของชิ้นเก่า ถามต่อจากสิ่งที่เลือกล่าสุด
     */
    protected function itemChangedReply(FreshMarketConversation $conversation): array
    {
        $conversation->refresh();
        $ctx = $conversation->getFlowContext('order');

        if ($conversation->conversation_state !== FreshMarketConversation::STATE_ORDER_QUANTITY || empty($ctx['listing_title'])) {
            return ['text' => "รายการก่อนหน้านี้เปลี่ยนไปแล้วครับ ยังไม่ได้สั่งซื้อจากข้อความล่าสุด\n\nมีอะไรให้พี่ตลาดช่วยพิมพ์มาได้เลยนะครับ 😊"];
        }

        $unit = $ctx['listing_unit'] ?? 'ชิ้น';

        return ['text' => "🛒 ตอนนี้เลือก {$ctx['listing_title']} อยู่ครับ\n\nจะสั่งกี่ {$unit} ครับ?\nนัดรับเองหรือให้ส่ง?"];
    }

    /**
     * order_quantity + location → บันทึกเป็นที่อยู่จัดส่ง
     */
    protected function handleOrderQuantity_Location(FreshMarketConversation $conversation, float $lat, float $lng, array $extra): array
    {
        // หมุดใหม่ไม่มีที่อยู่ = ล้างที่อยู่เดิมด้วย (ไม่งั้นไรเดอร์ได้หมุดใหม่คู่กับที่อยู่เก่า)
        $conversation->setFlowContext('order', [
            'buyer_latitude' => $lat,
            'buyer_longitude' => $lng,
            'buyer_address' => ! empty($extra['address']) ? mb_substr((string) $extra['address'], 0, 500) : null,
            'delivery_type' => 'rider',
        ]);

        $ctx = $conversation->getFlowContext('order');

        // บอกจำนวนไว้แล้ว (รอแค่พิกัด) → คำนวณค่าส่งแล้วไปหน้าสรุปเลย
        if (! empty($ctx['quantity'])) {
            return $this->handleOrderQuantity_Text($conversation, $ctx['quantity'].' ส่ง', $extra);
        }

        $progress = $conversation->getProgressText();
        $title = $ctx['listing_title'] ?? 'สินค้า';
        $unit = $ctx['listing_unit'] ?? 'ชิ้น';

        return [
            'text' => "{$progress}\n\n📍 บันทึกตำแหน่งจัดส่งแล้วครับ\n\nจะสั่ง {$title} กี่ {$unit} ครับ?",
        ];
    }

    /**
     * order_review + text → "ยืนยัน"/"ยกเลิก"
     */
    protected function handleOrderReview_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $msg = $this->plainAnswer($message);

        if (in_array($msg, ['ยืนยัน', 'ยืนยันสั่งซื้อ', 'ยืนยันคำสั่งซื้อ', 'ตกลง', 'ok', 'confirm', 'ใช่', 'โอเค', 'สั่ง', 'สั่งซื้อ'], true)) {
            return $this->createOrderFromContext($conversation);
        }

        if (in_array($msg, self::EDIT_REVIEW_WORDS, true)) {
            $conversation->transitionTo(FreshMarketConversation::STATE_ORDER_QUANTITY);
            $ctx = $conversation->getFlowContext('order');
            $title = $ctx['listing_title'] ?? 'สินค้า';
            $unit = $ctx['listing_unit'] ?? 'ชิ้น';

            return [
                'text' => "📝 จะสั่ง {$title} กี่ {$unit} ครับ?\nนัดรับเองหรือให้ส่ง?",
            ];
        }

        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\nกรุณาพิมพ์:\n• \"ยืนยัน\" - ยืนยันคำสั่งซื้อ\n• \"แก้ไข\" - เปลี่ยนจำนวน\n• \"ยกเลิก\" - ยกเลิก",
        ];
    }

    /**
     * order_review + location → เปลี่ยนจุดส่ง: ใบเดิมใช้ไม่ได้ทันที แล้วออกใบสรุปใหม่ของจุดใหม่
     */
    protected function handleOrderReview_Location(FreshMarketConversation $conversation, float $lat, float $lng, array $extra): array
    {
        if (($conversation->getFlowContext('order')['delivery_type'] ?? null) !== 'rider') {
            return $this->handleWrongInputType($conversation, 'location');
        }

        if ($this->claimReview($conversation) === null) {
            $this->dropDeadReview($conversation);

            return $this->staleReviewReply();
        }

        $conversation->transitionTo(FreshMarketConversation::STATE_ORDER_QUANTITY);
        $reply = $this->handleOrderQuantity_Location($conversation, $lat, $lng, $extra);
        $reply['text'] = "📍 ได้รับจุดส่งใหม่แล้วครับ\n\n".($reply['text'] ?? '');

        return $reply;
    }

    /**
     * order_tracking + text → แสดงสถานะ
     */
    protected function handleOrderTracking_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        $ctx = $conversation->getFlowContext('order');

        // ดึงสถานะล่าสุดจาก database (ไม่ใช่จาก context เก่า) — ออเดอร์ที่จำไว้จบแล้วแต่มีใบใหม่กว่าค้างอยู่ = ใบที่ค้าง
        $order = $this->orderToTrack($conversation);
        $orderId = $order?->id ?? $ctx['order_id'] ?? null;
        $orderNumber = $order?->order_number ?? $ctx['order_number'] ?? '-';
        $orderStatus = $order?->order_status ?? $ctx['order_status'] ?? 'pending';

        // อัพเดท context ให้ตรงกับ DB
        if ($order) {
            $conversation->setFlowContext('order', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'order_status' => $order->order_status,
            ]);
        }

        $statusLabels = [
            'pending' => '⏳ รอผู้ขายรับออเดอร์',
            'accepted' => '✅ ผู้ขายรับออเดอร์แล้ว',
            'preparing' => '👨‍🍳 กำลังเตรียมสินค้า',
            'ready' => '📦 สินค้าพร้อมรับ/ส่งแล้ว',
            'delivering' => '🚗 กำลังจัดส่ง',
            'delivered' => '🎉 ส่งถึงแล้ว',
            'completed' => '✅ สำเร็จ',
            'cancelled' => '❌ ยกเลิกแล้ว',
            'delivery_failed' => '⚠️ จัดส่งไม่สำเร็จ ทีมงานกำลังติดต่อกลับ',
        ];

        $statusText = $statusLabels[$orderStatus] ?? $orderStatus;

        // สร้าง quick replies ตาม status
        $quickReplies = [];

        if (in_array($orderStatus, ['completed', 'cancelled', 'delivered'])) {
            // ออเดอร์จบแล้ว → กลับ idle
            $conversation->resetToIdle();
            $quickReplies = [
                ['label' => '🛒 ซื้ออีก', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ];
        } else {
            // ออเดอร์ยังไม่จบ → ให้เช็คสถานะอีกได้
            $quickReplies = [
                ['label' => '🔄 เช็คสถานะ', 'postback' => 'action=track_order&order_id='.($orderId ?? ''), 'display_text' => 'สถานะ'],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ];
        }

        $text = "📦 ออเดอร์ #{$orderNumber}\n\nสถานะ: {$statusText}".($order ? $this->cancelledNote($order) : '');
        if ($order && $order->updated_at) {
            $text .= "\n\n🕐 อัพเดทล่าสุด: {$order->updated_at->diffForHumans()}";
        }

        return [
            'text' => $text,
            'quick_replies' => $quickReplies,
        ];
    }

    // ╔══════════════════════════════════════════╗
    // ║  POSTBACK HANDLERS                       ║
    // ╚══════════════════════════════════════════╝

    /**
     * Postback: เลือกสินค้าสั่งซื้อ
     */
    protected function handleOrderSelectPostback(string $lineUserId, array $params, FreshMarketConversation $conversation): array
    {
        $listingId = $params['listing_id'] ?? null;
        if (! $listingId) {
            return ['text' => 'ไม่พบข้อมูลสินค้าครับ'];
        }

        $listing = FreshMarketListing::find($listingId);
        if (! $listing || ! $listing->isAvailableForPurchase()) {
            return ['text' => 'ขอโทษครับ สินค้านี้ไม่พร้อมขายแล้วครับ 😅'];
        }

        // ร้านปิดอยู่ → บอกตั้งแต่ตอนเลือกสินค้า
        if ($blocked = $this->shopClosedReply($listing)) {
            return $blocked;
        }

        // เริ่ม order flow
        $conversation->startFlow(FreshMarketConversation::STATE_ORDER_QUANTITY, [
            'order' => [
                'listing_id' => $listing->id,
                'listing_title' => $listing->title,
                'listing_price' => $listing->price,
                'listing_unit' => $listing->unit,
                'seller_shop_name' => $listing->seller?->shop_name ?? 'ร้านค้า',
                'started_at' => now()->toIso8601String(),
            ],
        ]);

        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\n🛒 {$listing->title}\n💰 ".FreshMarketLineService::baht($listing->price)." / {$listing->unit}\n🏪 ".($listing->seller?->shop_name ?? 'ร้านค้า')."\n\nจะสั่งกี่ {$listing->unit} ครับ?\nนัดรับเองหรือให้ส่ง?\n\nเช่น \"3 {$listing->unit} นัดรับ\"",
        ];
    }

    /**
     * Postback: ยืนยัน listing
     */
    protected function handleListingConfirmPostback(FreshMarketConversation $conversation): array
    {
        return $this->createListingFromContext($conversation);
    }

    /**
     * Postback: แก้ไข listing → กลับไป details
     */
    protected function handleListingEditPostback(FreshMarketConversation $conversation): array
    {
        $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_DETAILS);
        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\n📝 บอกรายละเอียดใหม่ได้เลยครับ\n• ชื่อสินค้า\n• ราคา\n• หน่วย\n\nเช่น \"มะม่วง 150 บาท/กก.\"",
        ];
    }

    /**
     * Postback: ยืนยันออเดอร์
     */
    protected function handleConfirmOrderPostback(string $lineUserId, array $params, FreshMarketConversation $conversation): array
    {
        return $this->createOrderFromContext($conversation, (string) ($params['r'] ?? ''));
    }

    /**
     * ถือสิทธิ์ใบสรุปคำสั่งซื้อที่รอยืนยันอยู่ (ใช้ได้ครั้งเดียว) — คืนข้อมูลที่ผู้ซื้อเห็นในใบนั้น · null = ใช้ไม่ได้แล้ว
     *
     * 🔒 (2026-12-22) ล็อกแถวบทสนทนา: กดยืนยันรัว/กดพร้อมพิมพ์ "ยืนยัน" มาคนละคำขอ → สั่งได้ใบเดียว ตัดเงินครั้งเดียว
     *    และการ์ดเก่าในแชทต้องไม่ไปสั่ง/ยกเลิกสินค้าอื่นที่เพิ่งเลือก
     *
     * @param  string|null  $token  รหัสบนการ์ดที่กด (null = พิมพ์ตอบ → ใบปัจจุบัน)
     */
    protected function claimReview(FreshMarketConversation $conversation, ?string $token = null): ?array
    {
        $ctx = DB::transaction(function () use ($conversation, $token) {
            $row = FreshMarketConversation::whereKey($conversation->id)->lockForUpdate()->first();
            $ctx = $row?->getFlowContext('order') ?? [];
            $current = (string) ($ctx['review_token'] ?? '');

            if (! $row || $row->conversation_state !== FreshMarketConversation::STATE_ORDER_REVIEW
                || $current === '' || ($token !== null && ! hash_equals($current, $token))) {
                return null;
            }

            $row->setFlowContext('order', ['review_token' => null, 'review_claimed_at' => now()->toIso8601String()]);

            return $ctx;
        }, TransactionGuard::ATTEMPTS);

        $conversation->refresh();

        return $ctx;
    }

    /**
     * ใบสรุปที่ไม่มีวันยืนยันได้อีก (ใบก่อนมีระบบรหัส หรือกดยืนยันแล้วโปรแกรมล้มกลางทาง) → พาแชทกลับ idle
     *
     * ใบที่เพิ่งถูกยืนยันและกำลังสร้างออเดอร์อยู่ (ไม่ถึง 2 นาที) ไม่แตะ
     */
    protected function dropDeadReview(FreshMarketConversation $conversation): bool
    {
        $ctx = $conversation->getFlowContext('order');
        $claimedAt = $ctx['review_claimed_at'] ?? null;

        if ($conversation->conversation_state !== FreshMarketConversation::STATE_ORDER_REVIEW
            || ! empty($ctx['review_token'])
            || ($claimedAt && now()->subMinutes(2)->lt($claimedAt))) {
            return false;
        }

        $conversation->resetToIdle();

        return true;
    }

    /**
     * คำตอบเมื่อกดการ์ดสรุปที่ใช้ไม่ได้แล้ว (สั่งไปแล้ว / แก้ไข / เลือกสินค้าใหม่ / ยกเลิกไปแล้ว)
     */
    protected function staleReviewReply(): array
    {
        return [
            'text' => "⚠️ ใบสรุปคำสั่งซื้อนี้ใช้ไม่ได้แล้วครับ\nระบบไม่ได้สั่งเพิ่มและไม่ได้หักเงินเพิ่มครับ\n\nกด \"เช็คสถานะ\" เพื่อดูออเดอร์ล่าสุด หรือ \"ซื้อของ\" เพื่อเลือกสินค้าใหม่ได้เลยครับ",
            'quick_replies' => [
                ['label' => '📦 เช็คสถานะ', 'postback' => 'action=track_order', 'display_text' => 'สถานะ'],
                ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
            ],
        ];
    }

    /**
     * ออเดอร์ตลาดไทยพร้อมของผู้ซื้อที่ยังไม่จบ (ใหม่สุดก่อน)
     *
     * @return \Illuminate\Support\Collection<int, FreshMarketOrder>
     */
    protected function openBuyerOrders(FreshMarketConversation $conversation, int $limit = 5): \Illuminate\Support\Collection
    {
        $buyer = $this->lineBuyerFor($conversation);

        return $buyer
            ? FreshMarketOrder::where('buyer_id', $buyer->id)
                ->whereNotIn('order_status', [FreshMarketOrder::STATUS_DELIVERED, FreshMarketOrder::STATUS_COMPLETED, FreshMarketOrder::STATUS_CANCELLED])
                ->latest('id')->limit($limit)->get()
            : collect();
    }

    /**
     * ออเดอร์ที่ผู้ซื้อน่าจะถามถึงเมื่อพิมพ์/กด "สถานะ" (null = ไม่มีออเดอร์เลยในช่วงนี้)
     *
     * ออเดอร์ที่แชทจำไว้และยังไม่จบ → ออเดอร์ค้างใบล่าสุด → ออเดอร์ล่าสุดใน 7 วัน
     * 🐛 เดิมออเดอร์ที่ระบบยกเลิกและคืนเงินให้แล้ว ลูกค้าถามแล้วได้ "ไม่พบข้อมูลออเดอร์" ไม่รู้ว่าเงินกลับมาหรือยัง
     */
    protected function orderToTrack(FreshMarketConversation $conversation): ?FreshMarketOrder
    {
        $buyer = $this->lineBuyerFor($conversation);
        if (! $buyer) {
            return null;
        }

        $rememberedId = $conversation->getFlowContext('order')['order_id'] ?? null;
        $remembered = $rememberedId ? FreshMarketOrder::where('buyer_id', $buyer->id)->find($rememberedId) : null;
        $finished = [FreshMarketOrder::STATUS_DELIVERED, FreshMarketOrder::STATUS_COMPLETED, FreshMarketOrder::STATUS_CANCELLED];

        if ($remembered && ! in_array($remembered->order_status, $finished, true)) {
            return $remembered;
        }

        return $this->openBuyerOrders($conversation, 1)->first()
            ?? FreshMarketOrder::where('buyer_id', $buyer->id)->where('created_at', '>=', now()->subDays(7))->latest('id')->first()
            ?? $remembered;
    }

    /**
     * ออเดอร์ที่ถูกยกเลิก: บอกเหตุผลและเงินที่คืนแล้ว ('' = ไม่ได้ถูกยกเลิก)
     */
    protected function cancelledNote(FreshMarketOrder $order, bool $forBuyer = true): string
    {
        if ($order->order_status !== FreshMarketOrder::STATUS_CANCELLED) {
            return '';
        }

        $reason = trim((string) $order->cancel_reason);
        $refund = (float) $order->refunded_amount;

        return ($reason !== '' ? "\nเหตุผล: {$reason}" : '')
            .($refund > 0 ? "\n💰 คืนเงิน ฿".number_format($refund, 2).($forBuyer ? ' เข้า Wallet แล้ว' : ' ให้ผู้ซื้อแล้ว') : '');
    }

    /**
     * ร้านปิดอยู่ → บอกตามจริงก่อนถามจำนวน/ออกใบสรุป (null = ร้านเปิด)
     */
    protected function shopClosedReply(FreshMarketListing $listing): ?array
    {
        $shop = $listing->seller;
        if (! $shop || $shop->isOpenNow()) {
            return null;
        }

        return [
            'text' => "🏪 ร้าน{$shop->shop_name} ปิดอยู่ตอนนี้ครับ สั่งได้อีกครั้งเมื่อร้านเปิดนะครับ",
            'quick_replies' => [
                ['label' => '🛒 ดูสินค้าอื่น', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
        ];
    }

    /**
     * ผู้ซื้อพิมพ์ตอบคำถาม "ยืนยันยกเลิกออเดอร์ไหมคะ?" (null = ไม่ได้ถามไว้ หรือพิมพ์เรื่องอื่น)
     *
     * ถามหนึ่งครั้งตอบได้หนึ่งครั้ง · ถามไว้เกิน 5 นาทีแล้วเพิ่งตอบ หรือตอบกำกวม = ถามซ้ำก่อน (ยกเลิกแล้วย้อนไม่ได้)
     */
    protected function answerCancelQuestion(FreshMarketConversation $conversation, string $message): ?array
    {
        $asked = $conversation->getFlowContext('cancel_order');
        if (empty($asked['order_id'])) {
            return null;
        }

        $this->forgetCancelQuestion($conversation);
        $answer = str_replace(' ', '', $this->plainAnswer($message));

        if (in_array($answer, ['ไม่', 'ไม่ยกเลิก', 'ไม่ใช่', 'ไม่ต้อง', 'ไม่ต้องยกเลิก', 'ไม่ต้องการยกเลิก', 'ไม่อยากยกเลิก', 'ยังไม่ยกเลิก', 'ไม่เป็นไร', 'no'], true)) {
            $reply = $this->handleTrackOrderPostback((string) $conversation->line_user_id, ['order_id' => $asked['order_id']], $conversation);
        } elseif (preg_match('/^(?:ยืนยัน|ใช่|ตกลง|โอเค|ok|yes|confirm|(?:ยืนยัน|ใช่|ตกลง|ยืนยันการ)ยกเลิก(?:ออเดอร์|คำสั่งซื้อ)?)$/u', $answer)) {
            $fresh = now()->subMinutes(5)->lt($asked['asked_at'] ?? '2000-01-01');
            $reply = $this->handleBuyerCancelOrderPostback(['order_id' => $asked['order_id'], 'confirm' => $fresh ? '1' : ''], $conversation);
        } elseif ($this->isUnclearCancelAnswer($conversation, $message, $answer)) {
            // ห้ามปล่อยผ่าน: เดิมบอทเงียบเรื่องยกเลิก แล้ว "ยืนยัน" คำถัดไปกลายเป็นซื้อของอีกอย่าง
            $reply = $this->handleBuyerCancelOrderPostback(['order_id' => $asked['order_id']], $conversation);
        } else {
            return null;
        }

        return $this->withOpenReviewNote($conversation, $reply);
    }

    /**
     * น่าจะกำลังตอบคำถามยกเลิกอยู่แต่ไม่ชัด ("ขอยกเลิกค่ะ", "ได้ค่ะ", "ยืนยันยกเลิก?") → ต้องถามซ้ำ
     *
     * มีใบสรุปอีกใบรออยู่ = ถือว่าตอบเรื่องยกเลิกไว้ก่อนเสมอ ยกเว้นคำสั่งของใบสรุปเอง (เดาผิดทางนี้แค่ถูกถามซ้ำ อีกทางคือเสียเงิน)
     */
    protected function isUnclearCancelAnswer(FreshMarketConversation $conversation, string $message, string $answer): bool
    {
        if (preg_match('/ยกเลิก|คืนเงิน|cancel|refund/u', $answer)) {
            return true;
        }

        // พูดถึงการสั่งซื้อ/จำนวน ("ยืนยันสั่งซื้อ", "โอเค 2 นัดรับ") หรือเลิกทำรายการในแชท = ไม่ใช่คำตอบเรื่องยกเลิกออเดอร์
        if (preg_match('/สั่ง|\p{N}|^ref_/u', $answer) || $this->isCancel($message)) {
            return false;
        }

        if (preg_match('/^(?:ยืนยัน|ใช่|ตกลง|โอเค|ok|yes|confirm|ได้|แน่ใจ|ไม่เอา|ไม่ต้องการ)/u', $answer)
            || preg_match('/^'.self::POLITE_ENDINGS.'$/u', $answer)) {
            return true;
        }

        return $conversation->conversation_state === FreshMarketConversation::STATE_ORDER_REVIEW
            && ! in_array($answer, self::EDIT_REVIEW_WORDS, true)
            && $this->detectCommand($message) !== 'track_order';
    }

    /**
     * ลืมคำถามยกเลิก/ปฏิเสธออเดอร์ที่ถามไว้ — ตอบแล้ว หรือไปทำอย่างอื่นต่อ (กดปุ่ม/ส่งรูป/ส่งตำแหน่ง)
     *
     * "ยืนยัน" ต้องตอบสิ่งที่บอทถามล่าสุดเสมอ ไม่งั้นลูกค้ายืนยันสั่งของใหม่แต่ออเดอร์เก่าที่จ่ายแล้วถูกยกเลิก
     */
    protected function forgetCancelQuestion(FreshMarketConversation $conversation): void
    {
        foreach (['cancel_order', 'seller_decline'] as $question) {
            if ($conversation->getFlowContext($question) !== []) {
                $conversation->clearFlowContext($question);
            }
        }
    }

    /**
     * ตอบเรื่องยกเลิกจบแล้วแต่ยังมีใบสรุปของอีกรายการรออยู่ → บอกไว้ เพราะ "ยืนยัน" คำถัดไปคือสั่งซื้อใบนั้น
     */
    protected function withOpenReviewNote(FreshMarketConversation $conversation, array $reply): array
    {
        $ctx = $conversation->getFlowContext('order');

        if ($conversation->conversation_state === FreshMarketConversation::STATE_ORDER_REVIEW
            && ! empty($ctx['review_token'])
            && $conversation->getFlowContext('cancel_order') === []) {
            $reply['text'] = ($reply['text'] ?? '')."\n\n🛒 ใบสรุป ".($ctx['listing_title'] ?? 'สินค้า')." ยังรออยู่ครับ\nพิมพ์ \"ยืนยัน\" เพื่อสั่งซื้อ หรือ \"ยกเลิก\" ถ้าไม่เอาแล้ว";
        }

        return $reply;
    }

    /**
     * ผู้ซื้อบอก "ยกเลิก" หลังสั่งและจ่ายเงินไปแล้ว → ถามยืนยันยกเลิกออเดอร์จริง (null = ไม่มีออเดอร์ค้าง)
     *
     * 🐛 (2026-12-22) เดิมตอบ "ยกเลิกแล้ว" แต่ล้างแค่บทสนทนา ออเดอร์ยังอยู่และเงินยังถูกหัก
     */
    protected function cancelPlacedOrderReply(FreshMarketConversation $conversation): ?array
    {
        $orders = $this->openBuyerOrders($conversation);

        if ($orders->count() <= 1) {
            return $orders->isEmpty() ? null : $this->handleBuyerCancelOrderPostback(['order_id' => $orders->first()->id], $conversation);
        }

        return [
            'text' => "คุณมีออเดอร์ที่ยังไม่จบ {$orders->count()} รายการครับ ต้องการยกเลิกออเดอร์ไหนครับ?\n\n"
                .$orders->map(fn (FreshMarketOrder $o) => "• #{$o->order_number} ฿".number_format($o->grand_total, 2)." ({$o->status_label})")->implode("\n"),
            'quick_replies' => $orders->map(fn (FreshMarketOrder $o) => [
                'label' => '❌ #'.$o->order_number,
                'postback' => "action=buyer_cancel_order&order_id={$o->id}",
                'display_text' => 'ยกเลิก #'.$o->order_number,
            ])->push(['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'])->all(),
        ];
    }

    /**
     * พิมพ์ "ยกเลิก" / "เริ่มใหม่" — ยกเลิกสิ่งที่กำลังทำในแชท · ไม่มีอะไรค้างในแชทแต่มีออเดอร์จริง = ถามยกเลิกออเดอร์
     */
    protected function cancelByText(FreshMarketConversation $conversation, string $message): array
    {
        $state = $conversation->conversation_state;
        $cancelWord = in_array($this->plainAnswer($message), ['ยกเลิก', 'cancel'], true);

        // ใบสรุปถูกยืนยันไปแล้วจากอีกคำขอหนึ่ง (กดปุ่มพร้อมพิมพ์) → ห้ามตอบว่ายกเลิกแล้ว
        if ($state === FreshMarketConversation::STATE_ORDER_REVIEW && $this->claimReview($conversation) === null
            && ! $this->dropDeadReview($conversation)) {
            return ($cancelWord ? $this->cancelPlacedOrderReply($conversation) : null) ?? $this->staleReviewReply();
        }

        $nothingInChat = in_array($state, [FreshMarketConversation::STATE_IDLE, FreshMarketConversation::STATE_ORDER_TRACKING], true)
            && empty($conversation->getFlowContext('ai_chat')['active']);
        if ($nothingInChat && $cancelWord && ($placed = $this->cancelPlacedOrderReply($conversation))) {
            return $placed;
        }

        $conversation->resetToIdle();
        if ($nothingInChat) {
            return ['text' => 'มีอะไรให้พี่ตลาดช่วยครับ? 😊'];
        }

        $stillOpen = $this->openBuyerOrders($conversation, 1)->isNotEmpty()
            ? "\n(ออเดอร์ที่สั่งไปแล้วยังอยู่ครับ ถ้าต้องการยกเลิกออเดอร์ พิมพ์ \"ยกเลิก\" อีกครั้ง)"
            : '';

        return ['text' => "❌ ยกเลิกแล้วครับ{$stillOpen}\n\nมีอะไรให้พี่ตลาดช่วยพิมพ์มาได้เลยนะครับ 😊"];
    }

    /**
     * Postback: ยกเลิกออเดอร์
     */
    protected function handleCancelOrderPostback(string $lineUserId, array $params, FreshMarketConversation $conversation): array
    {
        // ยกเลิกได้เฉพาะใบสรุปที่ยังไม่ได้สั่ง — ใบที่สั่งไปแล้วต้องยกเลิกออเดอร์จริงของใบนั้น (ถามยืนยัน + คืนเงิน)
        // การ์ดเก่ากว่านั้น = บอกว่าใช้ไม่ได้แล้ว ห้ามชวนยกเลิกออเดอร์อื่นที่ลูกค้าไม่ได้พูดถึง
        $token = (string) ($params['r'] ?? '');
        if ($this->claimReview($conversation, $token) === null) {
            $this->dropDeadReview($conversation);
            $ctx = $conversation->getFlowContext('order');

            return $token !== '' && ! empty($ctx['placed_order_id']) && hash_equals((string) ($ctx['placed_token'] ?? ''), $token)
                ? $this->handleBuyerCancelOrderPostback(['order_id' => $ctx['placed_order_id']], $conversation)
                : $this->staleReviewReply();
        }

        $conversation->resetToIdle();

        return [
            'text' => '❌ ยกเลิกคำสั่งซื้อเรียบร้อยครับ ไว้มาอุดหนุนใหม่นะครับ 😊',
            'quick_replies' => [
                ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
        ];
    }

    /**
     * Postback: แก้ไขจำนวนสินค้าก่อนยืนยัน
     */
    protected function handleEditOrderPostback(FreshMarketConversation $conversation): array
    {
        if ($conversation->conversation_state !== FreshMarketConversation::STATE_ORDER_REVIEW) {
            return $this->staleReviewReply();
        }

        $conversation->transitionTo(FreshMarketConversation::STATE_ORDER_QUANTITY);
        $ctx = $conversation->getFlowContext('order');
        $title = $ctx['listing_title'] ?? 'สินค้า';
        $unit = $ctx['listing_unit'] ?? 'ชิ้น';
        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\n✏️ แก้ไขจำนวนสินค้า\n\nจะสั่ง {$title} กี่ {$unit} ครับ?\nแล้วจะนัดรับเองหรือให้ส่ง?\n\nเช่น \"3 {$unit} นัดรับ\" หรือ \"2 {$unit} ส่งให้\"",
        ];
    }

    /**
     * Postback: เช็คสถานะออเดอร์
     */
    protected function handleTrackOrderPostback(string $lineUserId, array $params, FreshMarketConversation $conversation): array
    {
        $orderId = $params['order_id'] ?? null;

        // ถ้ามี order_id → ดึงจาก DB โดยตรง
        if ($orderId) {
            $order = FreshMarketOrder::with('seller')->find($orderId);

            // 🔒 (2026-10-13) เห็นสถานะได้เฉพาะผู้ซื้อหรือร้านของออเดอร์นี้ — เดิมใครรู้เลขออเดอร์ (เรียงกัน) ก็กดดูได้
            //    ไม่ใช่ของตัวเอง = ตอบเหมือนไม่พบออเดอร์ (ไม่บอกว่ามีอยู่จริง)
            $viewer = $this->lineBuyerFor($conversation);
            $isOrderBuyer = $order && $viewer && (int) $order->buyer_id === (int) $viewer->id;
            $isOrderSeller = $order && $order->seller && (
                ($order->seller->line_user_id && $order->seller->line_user_id === $lineUserId)
                || ($viewer && (int) $order->seller->user_id === (int) $viewer->id)
            );
            if (! $isOrderBuyer && ! $isOrderSeller) {
                $order = null;
            }

            if ($order) {
                $statusLabels = [
                    'pending' => '⏳ รอผู้ขายรับออเดอร์',
                    'accepted' => '✅ ผู้ขายรับออเดอร์แล้ว',
                    'preparing' => '🔧 กำลังเตรียมสินค้า',
                    'ready' => '📦 พร้อมส่ง/รับแล้ว',
                    'delivering' => '🏍️ กำลังจัดส่ง',
                    'delivered' => '✅ ส่งถึงแล้ว',
                    'completed' => '🎉 เสร็จสมบูรณ์',
                    'cancelled' => '❌ ถูกยกเลิก',
                    'delivery_failed' => '⚠️ จัดส่งไม่สำเร็จ ทีมงานกำลังติดต่อกลับ',
                ];
                $statusText = $statusLabels[$order->order_status] ?? "📋 สถานะ: {$order->order_status}";
                $text = "📦 ออเดอร์ #{$order->order_number}\n\n{$statusText}".$this->cancelledNote($order, $isOrderBuyer)."\n\n🕐 อัพเดทล่าสุด: {$order->updated_at->diffForHumans()}";
                $quickReplies = [
                    ['label' => '🔄 เช็คอีกครั้ง', 'postback' => "action=track_order&order_id={$orderId}", 'display_text' => 'สถานะ'],
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ];

                // กติกาตัดเวลา (2026-10-13): ผู้ซื้อเจ้าของออเดอร์ยกเลิกได้ (ร้านยังไม่รับ / ร้านเตรียมช้า / หาไรเดอร์ไม่ได้เกินเวลา)
                if ($isOrderBuyer && $order->canBeCancelled('buyer')) {
                    $note = $order->buyerCancelNote(true);
                    $text .= $note ? "\n\n⏱️ {$note}" : '';
                    array_unshift($quickReplies, [
                        'label' => '❌ ยกเลิกออเดอร์',
                        'postback' => "action=buyer_cancel_order&order_id={$order->id}",
                        'display_text' => 'ยกเลิกออเดอร์',
                    ]);
                }

                return [
                    'text' => $text,
                    'quick_replies' => $quickReplies,
                ];
            }
        }

        // ไม่ได้ระบุออเดอร์ → ออเดอร์ที่ลูกค้าน่าจะถามถึง
        if (! $orderId && ($order = $this->orderToTrack($conversation))) {
            return $this->handleTrackOrderPostback($lineUserId, ['order_id' => $order->id], $conversation);
        }

        return [
            'text' => '📦 ไม่พบข้อมูลออเดอร์ครับ',
            'quick_replies' => [
                ['label' => '🛒 สั่งซื้อใหม่', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
        ];
    }

    /**
     * Postback: ผู้ซื้อยกเลิกออเดอร์ที่มีอยู่แล้ว (ตอบ reply เท่านั้น — ห้าม push)
     *
     * กติกาเดียวกับแอป/เว็บ (FreshMarketService::cancelOrder role buyer): ร้านยังไม่รับ หรือเกินเวลา
     * (ร้านเตรียมช้า / หาไรเดอร์ไม่ได้) → ยกเลิก + คืนเงินเต็มจำนวนเข้า Wallet
     * กดครั้งแรกถามยืนยัน (confirm=1 จึงยกเลิกจริง) · ยกเลิกได้เฉพาะเจ้าของออเดอร์
     */
    protected function handleBuyerCancelOrderPostback(array $params, FreshMarketConversation $conversation): array
    {
        $orderId = (int) ($params['order_id'] ?? 0);
        $buyer = $this->lineBuyerFor($conversation);
        $order = $orderId > 0 ? FreshMarketOrder::find($orderId) : null;

        if (! $buyer || ! $order || (int) $order->buyer_id !== (int) $buyer->id) {
            return ['text' => '⚠️ ไม่พบออเดอร์นี้ในบัญชีของคุณครับ'];
        }

        // กดครั้งแรก = ถามยืนยันก่อน (ยกเลิกแล้วย้อนไม่ได้)
        if (($params['confirm'] ?? '') !== '1') {
            if (! $order->canBeCancelled('buyer')) {
                return ['text' => '⚠️ ออเดอร์ #'.$order->order_number.' ยกเลิกไม่ได้ในตอนนี้ครับ ('.$order->status_label.')'];
            }

            $refundText = $order->payment_status === 'paid'
                ? "\n💰 ระบบจะคืนเงิน ฿".number_format($order->grand_total, 2).' เข้า Wallet ทันที'
                : '';

            // จำไว้ว่าถามถึงออเดอร์ไหน — ลูกค้าพิมพ์ตอบได้ (answerCancelQuestion)
            $conversation->setFlowContext('cancel_order', ['order_id' => $order->id, 'asked_at' => now()->toIso8601String()]);

            return [
                'text' => "❓ ยืนยันยกเลิกออเดอร์ #{$order->order_number} ไหมครับ?{$refundText}\n\nยกเลิกแล้วย้อนกลับไม่ได้นะครับ\nกดปุ่มด้านล่าง หรือพิมพ์ \"ยืนยันยกเลิก\" / \"ไม่ยกเลิก\"",
                'quick_replies' => [
                    ['label' => '✅ ยืนยันยกเลิก', 'postback' => "action=buyer_cancel_order&order_id={$order->id}&confirm=1", 'display_text' => 'ยืนยันยกเลิก'],
                    ['label' => '↩️ ไม่ยกเลิก', 'postback' => "action=track_order&order_id={$order->id}", 'display_text' => 'ไม่ยกเลิก'],
                ],
            ];
        }

        try {
            $cancelled = $this->marketService->cancelOrder($order, '', 'buyer', $buyer);
            $refund = (float) ($cancelled->refunded_amount ?? 0);
            $text = "✅ ยกเลิกออเดอร์ #{$cancelled->order_number} เรียบร้อยครับ"
                .($refund > 0 ? "\n💰 คืนเงิน ฿".number_format($refund, 2).' เข้า Wallet แล้ว' : '');
        } catch (FreshMarketException $e) {
            $text = '⚠️ '.$e->getMessage();
        } catch (\Throwable $e) {
            Log::error('FreshMarket LINE: ผู้ซื้อยกเลิกออเดอร์ล้มเหลว', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            $text = '⚠️ ยกเลิกไม่สำเร็จ กรุณาลองใหม่อีกครั้งครับ';
        }

        return [
            'text' => $text,
            'quick_replies' => [
                ['label' => '🔄 เช็คสถานะ', 'postback' => "action=track_order&order_id={$orderId}", 'display_text' => 'สถานะ'],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
        ];
    }

    /**
     * บัญชีผู้ซื้อของบทสนทนา LINE นี้ (ผูกไว้แล้ว หรือหาจาก line_user_id)
     */
    protected function lineBuyerFor(FreshMarketConversation $conversation): ?User
    {
        return $conversation->user_id
            ? User::find($conversation->user_id)
            : User::where('line_user_id', $conversation->line_user_id)->first();
    }

    /**
     * Postback: ลงขายเพิ่ม
     */
    protected function handleSellMorePostback(FreshMarketConversation $conversation): array
    {
        $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_PHOTOS, [
            'listing' => [
                'images' => [],
                'image_count' => 0,
                'started_at' => now()->toIso8601String(),
            ],
        ]);

        $progress = $conversation->getProgressText();

        return [
            'text' => "{$progress}\n\n📸 ส่งรูปสินค้ามาเลยครับ (ได้สูงสุด 5 รูป)\n\nพิมพ์ \"ยกเลิก\" ถ้าต้องการเริ่มใหม่",
        ];
    }

    // ╔══════════════════════════════════════════╗
    // ║  SELLER ORDER MANAGEMENT (reply เท่านั้น) ║
    // ╚══════════════════════════════════════════╝

    /**
     * รายการออเดอร์ร้านที่ต้องจัดการ + ปุ่มขั้นถัดไป (ตอบกลับใน event ที่ผู้ขายทักมา — ไม่ใช้ push)
     */
    protected function buildSellerOrdersReply(FreshMarketConversation $conversation, ?string $notice = null): array
    {
        $seller = $conversation->seller_id
            ? FreshMarketSeller::find($conversation->seller_id)
            : FreshMarketSeller::findByLineUserId($conversation->line_user_id);

        if (! $seller) {
            return [
                'text' => "🏪 คุณยังไม่มีร้านในตลาดไทยพร้อมครับ\n\nพิมพ์ \"ลงขาย\" เพื่อเปิดร้านได้เลย",
                'quick_replies' => [
                    ['label' => '🏷️ ลงขาย', 'postback' => 'action=menu&choice=sell', 'display_text' => 'ลงขาย'],
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        }

        $orders = FreshMarketOrder::where('seller_id', $seller->id)
            ->whereIn('order_status', [
                FreshMarketOrder::STATUS_PENDING, FreshMarketOrder::STATUS_ACCEPTED,
                FreshMarketOrder::STATUS_PREPARING, FreshMarketOrder::STATUS_READY,
            ])
            ->with('listing:id,title,unit')
            ->orderByRaw("CASE WHEN order_status = 'pending' THEN 0 ELSE 1 END")
            ->oldest()
            ->limit(4)
            ->get();

        $webUrl = url('/taladsod/seller/orders');
        $header = $notice ? "{$notice}\n\n" : '';

        // สถานะร้านที่ผู้ซื้อยังมองไม่เห็น (ถูกระงับ / ปิดใช้งาน / รอแอดมิน) — บอกทุกครั้งที่ดูออเดอร์ร้าน
        if ($statusMessage = $seller->sellingStatusMessage()) {
            $header .= "⏳ {$statusMessage}\n\n";
        }

        // 🚪 ร้านปิดอยู่ → บอกเจ้าของ + ปุ่มเปิดร้าน
        $closedNote = $seller->canOperate() ? $seller->ownerClosedMessage() : null;
        $showOpenButton = $closedNote !== null && ! $seller->isSwitchedOpen();
        if ($closedNote) {
            $header .= "🚪 {$closedNote}\n\n";
        }

        if ($orders->isEmpty()) {
            return [
                'text' => "{$header}🏪 ตอนนี้ไม่มีออเดอร์ที่ต้องจัดการครับ\n\nดูออเดอร์ทั้งหมด: {$webUrl}",
                'quick_replies' => [
                    ...($showOpenButton ? [self::SHOP_OPEN_BUTTON] : []),
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        }

        $lines = [];
        $quickReplies = [];

        foreach ($orders as $order) {
            $short = mb_substr((string) $order->order_number, -5);
            $pay = $order->payment_method === 'cod' ? 'รับเงินสดตอนมารับ' : 'จ่ายแล้ว';
            $ship = $order->delivery_type === 'rider' ? 'ไรเดอร์' : 'มารับเอง';
            $lines[] = "#{$short} {$order->riderItemsSummary()}\n   ฿".number_format((float) $order->total_amount, 0)
                ." • {$pay} • {$ship} • {$order->status_label}";

            // ปุ่มขั้นถัดไปของแต่ละออเดอร์
            $next = match ($order->order_status) {
                FreshMarketOrder::STATUS_PENDING => ['accept' => "✅ รับ {$short}", 'cancel' => "❌ ปฏิเสธ {$short}"],
                FreshMarketOrder::STATUS_ACCEPTED, FreshMarketOrder::STATUS_PREPARING => ['ready' => "📦 พร้อม {$short}"],
                FreshMarketOrder::STATUS_READY => $order->delivery_type === 'pickup' ? ['handover' => "🤝 ส่งมอบ {$short}"] : [],
                default => [],
            };

            foreach ($next as $op => $label) {
                $quickReplies[] = [
                    'label' => mb_substr($label, 0, 20),
                    'postback' => "action=seller_order&op={$op}&order_id={$order->id}",
                    'display_text' => $label,
                ];
            }
        }

        $quickReplies = array_slice($quickReplies, 0, $showOpenButton ? 11 : 12); // LINE รับได้ 13 ปุ่ม
        if ($showOpenButton) {
            $quickReplies[] = self::SHOP_OPEN_BUTTON;
        }
        $quickReplies[] = ['label' => '🔄 รีเฟรช', 'postback' => 'action=seller_orders', 'display_text' => 'ออเดอร์ร้าน'];

        return [
            'text' => $header."🏪 ออเดอร์ที่ต้องจัดการ\n\n".implode("\n\n", $lines)."\n\nจัดการทั้งหมดบนเว็บ: {$webUrl}",
            'quick_replies' => $quickReplies,
        ];
    }

    /** ปุ่มเปิดร้านในแชท (แสดงเฉพาะตอนร้านปิดอยู่) */
    protected const SHOP_OPEN_BUTTON = ['label' => '🟢 เปิดร้าน', 'postback' => 'action=shop_open', 'display_text' => 'เปิดร้าน'];

    /**
     * ผู้ขายกด "เปิดร้าน" ใน LINE (ร้านใหม่เริ่มแบบปิด 2026-12-23) — กติกาเดียวกับปุ่มเปิดร้านบนเว็บ/แอป ตอบกลับอย่างเดียว
     */
    protected function handleShopOpenPostback(FreshMarketConversation $conversation): array
    {
        $seller = $conversation->seller_id
            ? FreshMarketSeller::find($conversation->seller_id)
            : FreshMarketSeller::findByLineUserId($conversation->line_user_id);

        if (! $seller) {
            return $this->buildSellerOrdersReply($conversation);
        }

        try {
            $opened = app(FreshMarketShopPresenceService::class)->open($seller, [])['seller'];

            // นอกเวลาเปิด / ยังไม่ยืนยันตัวตน → หัวข้อความบอกเหตุผลให้อยู่แล้ว ไม่บอกว่าสั่งได้
            return $this->buildSellerOrdersReply($conversation, '✅ เปิดร้านแล้วครับ'.($opened->acceptsOrders() ? ' ลูกค้าสั่งได้เลย' : ''));
        } catch (FreshMarketException $e) {
            // เช่น ร้านรถเข็นต้องเปิดพร้อมตำแหน่ง → เปิดบนเว็บ/แอป
            return $this->buildSellerOrdersReply($conversation, '⚠️ '.$e->getMessage()."\nเปิดร้านบนเว็บ: ".url('/taladsod/seller-dashboard'));
        }
    }

    /**
     * ผู้ขายกดปุ่มจัดการออเดอร์ใน LINE (รับ / พร้อม / ส่งมอบ / ปฏิเสธ)
     */
    protected function handleSellerOrderPostback(array $params, FreshMarketConversation $conversation): array
    {
        $op = (string) ($params['op'] ?? '');
        $orderId = (int) ($params['order_id'] ?? 0);

        if (! in_array($op, ['accept', 'prepare', 'ready', 'handover', 'cancel'], true) || $orderId <= 0) {
            return $this->buildSellerOrdersReply($conversation);
        }

        $seller = $conversation->seller_id
            ? FreshMarketSeller::find($conversation->seller_id)
            : FreshMarketSeller::findByLineUserId($conversation->line_user_id);
        $order = FreshMarketOrder::find($orderId);

        if (! $seller || ! $order || (int) $order->seller_id !== (int) $seller->id) {
            return ['text' => '⚠️ ไม่พบออเดอร์นี้ในร้านของคุณครับ'];
        }

        // ปฏิเสธต้องบอกเหตุผลก่อนเสมอ (ปุ่มแรก = ถามเหตุผล ยังไม่ยกเลิกอะไร)
        if ($op === 'cancel') {
            return $this->declineSellerOrder($order, $seller, $params, $conversation);
        }

        $actor = $seller->user;

        try {
            $this->marketService->applyAction($order, $op, 'seller', $actor, ['channel' => 'line']);

            $notice = '✅ '.FreshMarketOrder::actionLabel($op).' #'.mb_substr((string) $order->order_number, -5).' เรียบร้อยครับ';
        } catch (FreshMarketException $e) {
            $notice = '⚠️ '.$e->getMessage();
        } catch (\Throwable $e) {
            Log::error('FreshMarket LINE: จัดการออเดอร์ร้านล้มเหลว', ['order_id' => $orderId, 'op' => $op, 'error' => $e->getMessage()]);
            $notice = '⚠️ ทำรายการไม่สำเร็จ กรุณาลองใหม่อีกครั้งครับ';
        }

        return $this->buildSellerOrdersReply($conversation, $notice);
    }

    /** ถามเหตุผลไว้เกินกี่นาทีถือว่าเลิกตอบแล้ว (ข้อความหลังจากนี้เป็นเรื่องอื่น) */
    protected const DECLINE_ANSWER_MINUTES = 15;

    /**
     * ร้านปฏิเสธออเดอร์: ถามเหตุผล → ได้เหตุผลแล้วจึงปฏิเสธจริง (ตอบ reply เท่านั้น — ห้าม push)
     *
     * params: reason = รหัสจาก ShopDeclineReasons (ไม่มี = ถาม, other = รอร้านพิมพ์เอง) · text = ข้อความที่ร้านพิมพ์
     *
     * @param  array<string, mixed>  $params
     */
    protected function declineSellerOrder(FreshMarketOrder $order, FreshMarketSeller $seller, array $params, FreshMarketConversation $conversation): array
    {
        $short = mb_substr((string) $order->order_number, -5);

        // ระหว่างถามเหตุผล ออเดอร์อาจถูกรับ/ยกเลิกไปแล้ว หรือร้านกดซ้ำ → ไม่ทำอะไรกับออเดอร์
        if ($order->order_status !== FreshMarketOrder::STATUS_PENDING) {
            return $this->buildSellerOrdersReply($conversation, "⚠️ ออเดอร์ #{$short} ปฏิเสธไม่ได้แล้วครับ ({$order->status_label})");
        }

        $code = (string) ($params['reason'] ?? '');
        $text = trim((string) ($params['text'] ?? ''));

        if (! ShopDeclineReasons::exists($code) || ($code === ShopDeclineReasons::OTHER && $text === '')) {
            return $this->askDeclineReason($order, $conversation, $code === ShopDeclineReasons::OTHER);
        }

        try {
            $cancelled = $this->marketService->applyAction($order, 'cancel', 'seller', $seller->user, [
                'reason_code' => $code,
                'reason' => $text,
                'channel' => 'line',
            ]);
            $notice = "✅ ปฏิเสธออเดอร์ #{$short} เรียบร้อยครับ\nเหตุผล: {$cancelled->cancel_reason}"
                .($cancelled->payment_status === 'refunded' ? "\n💰 คืนเงินลูกค้าแล้ว แอดมินจะตรวจเหตุผลอีกครั้ง" : '');
        } catch (FreshMarketException $e) {
            // เหตุผลสั้นไป/ใช้ไม่ได้ → ถามใหม่ ไม่ปล่อยให้ร้านคิดว่าปฏิเสธไปแล้ว
            if ($e->errorCode() === 'VALIDATION_ERROR') {
                return $this->askDeclineReason($order, $conversation, $code === ShopDeclineReasons::OTHER, '⚠️ '.$e->getMessage());
            }
            $notice = '⚠️ '.$e->getMessage();
        } catch (\Throwable $e) {
            Log::error('FreshMarket LINE: ร้านปฏิเสธออเดอร์ล้มเหลว', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            $notice = '⚠️ ทำรายการไม่สำเร็จ กรุณาลองใหม่อีกครั้งครับ';
        }

        return $this->buildSellerOrdersReply($conversation, $notice);
    }

    /**
     * ถามเหตุผลที่ปฏิเสธ + จำไว้ว่าถามถึงออเดอร์ไหน
     *
     * @param  bool  $typing  true = ร้านกด "พิมพ์เหตุผลเอง" แล้ว ข้อความถัดไปคือเหตุผล
     */
    protected function askDeclineReason(FreshMarketOrder $order, FreshMarketConversation $conversation, bool $typing, ?string $notice = null): array
    {
        $conversation->setFlowContext('seller_decline', [
            'order_id' => $order->id,
            'typing' => $typing,
            'asked_at' => now()->toIso8601String(),
        ]);

        $short = mb_substr((string) $order->order_number, -5);
        $postback = "action=seller_order&op=cancel&order_id={$order->id}";
        $back = ['label' => '↩️ ไม่ปฏิเสธ', 'postback' => 'action=seller_orders', 'display_text' => 'ไม่ปฏิเสธ'];
        $head = $notice ? "{$notice}\n\n" : '';

        if ($typing) {
            return [
                'text' => "{$head}✍️ พิมพ์เหตุผลที่ปฏิเสธออเดอร์ #{$short} ส่งมาได้เลยครับ\n(อย่างน้อย ".ShopDeclineReasons::MIN_TEXT.' ตัวอักษร ลูกค้าจะเห็นข้อความนี้)',
                'quick_replies' => [
                    ['label' => '📋 เลือกจากรายการ', 'postback' => $postback, 'display_text' => 'เลือกจากรายการ'],
                    $back,
                ],
            ];
        }

        $paid = $order->payment_status === 'paid' ? "\n\n💰 ".ShopDeclineReasons::PAID_WARNING : '';

        return [
            'text' => "{$head}❓ ปฏิเสธออเดอร์ #{$short} เพราะอะไรครับ?\nกดเลือกเหตุผลด้านล่างได้เลยครับ{$paid}",
            'quick_replies' => [
                ...array_map(fn (string $code) => [
                    'label' => ShopDeclineReasons::lineLabel($code),
                    'postback' => "{$postback}&reason={$code}",
                    'display_text' => ShopDeclineReasons::lineLabel($code),
                ], ShopDeclineReasons::codes()),
                $back,
            ],
        ];
    }

    /**
     * ร้านพิมพ์ตอบคำถาม "ปฏิเสธเพราะอะไร" (null = ไม่ได้ถามไว้ / ถามไว้นานแล้ว / พิมพ์คำสั่งอื่น)
     *
     * ข้อความอิสระใช้เป็นเหตุผลได้เฉพาะตอนกด "พิมพ์เหตุผลเอง" แล้ว — ปฏิเสธแล้วย้อนไม่ได้ จึงไม่เดาจากข้อความลอยๆ
     */
    protected function answerDeclineQuestion(FreshMarketConversation $conversation, string $message): ?array
    {
        $asked = $conversation->getFlowContext('seller_decline');
        if (empty($asked['order_id'])) {
            return null;
        }

        $this->forgetCancelQuestion($conversation);

        // เลิกตอบไปนานแล้ว หรือพิมพ์คำสั่งอื่น (ออเดอร์ร้าน, เมนู ฯลฯ) → ทำตามที่พิมพ์มา ออเดอร์ยังรอร้านเหมือนเดิม
        if (now()->subMinutes(self::DECLINE_ANSWER_MINUTES)->gte($asked['asked_at'] ?? '2000-01-01')
            || $this->detectCommand($message) !== null
            || preg_match('/^ref_[A-Za-z0-9]{32}$/i', trim($message))) {
            return null;
        }

        $answer = str_replace(' ', '', $this->plainAnswer($message));
        if ($this->isCancel($message) || in_array($answer, ['ไม่', 'ไม่ปฏิเสธ', 'ไม่ใช่', 'ไม่ต้อง', 'ไม่เป็นไร', 'กลับ', 'no'], true)) {
            return $this->buildSellerOrdersReply($conversation, '👌 ยังไม่ได้ปฏิเสธออเดอร์ครับ');
        }

        $code = ShopDeclineReasons::codeFor($message);
        $typing = ! empty($asked['typing']);
        $params = ['op' => 'cancel', 'order_id' => $asked['order_id']];

        // LINE บนคอมไม่มีปุ่มลัด ร้านพิมพ์ป้ายปุ่มมาเอง → ต้องได้ผลเหมือนกด ไม่ใช่เก็บป้ายปุ่มเป็นเหตุผล
        if ($answer === 'เลือกจากรายการ') {
            return $this->handleSellerOrderPostback($params, $conversation);
        }
        if (in_array($answer, array_map(fn (string $label) => str_replace(' ', '', $label), ShopDeclineReasons::otherLabels()), true)) {
            return $this->handleSellerOrderPostback($params + ['reason' => ShopDeclineReasons::OTHER], $conversation);
        }

        if ($code !== ShopDeclineReasons::OTHER) {
            $params['reason'] = $code;
        } elseif ($typing) {
            $params += ['reason' => ShopDeclineReasons::OTHER, 'text' => $message];
        }

        $reply = $this->handleSellerOrderPostback($params, $conversation);

        // ยังไม่ได้กด "พิมพ์เหตุผลเอง" แต่พิมพ์ข้อความอื่นมา → บอกวิธีตอบ
        if (! isset($params['reason']) && $conversation->getFlowContext('seller_decline') !== []) {
            $reply['text'] = '⚠️ ยังไม่ได้ปฏิเสธออเดอร์ครับ ถ้าจะพิมพ์เหตุผลเอง กดหรือพิมพ์ "'.ShopDeclineReasons::lineLabel(ShopDeclineReasons::OTHER)."\" ก่อนนะครับ\n\n".$reply['text'];
        }

        return $reply;
    }

    // ╔══════════════════════════════════════════╗
    // ║  RIDER REGISTRATION FLOW HANDLERS         ║
    // ╚══════════════════════════════════════════╝

    /**
     * rider_register + text → ส่งลิงก์สมัครไรเดอร์บนเว็บ/แอป
     *
     * (2026-09-25) เลิกสร้าง Rider ในแชท LINE — แถวที่สร้างจากแชทไม่มีชื่อจริง/เบอร์/เอกสาร
     * (เดิม insert พังทุกครั้งเพราะ full_name/phone เป็น NOT NULL) → ให้สมัครครบที่หน้าเว็บหรือแอปที่เดียว
     * ผู้ใช้ที่ค้างอยู่ใน state เก่าจะได้ลิงก์เดียวกันแล้วกลับเมนูหลัก
     */
    protected function handleRiderRegister_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        return $this->buildRiderSignupReply($conversation);
    }

    /**
     * ข้อความ "สมัครไรเดอร์" (reply เท่านั้น — ไม่ใช้ push)
     *
     * มี Rider อยู่แล้ว → บอกสถานะ + ลิงก์หน้าสถานะ / ยังไม่มี → ลิงก์หน้าสมัคร
     */
    protected function buildRiderSignupReply(FreshMarketConversation $conversation): array
    {
        $conversation->clearFlowContext('rider');
        $conversation->resetToIdle();

        $user = $conversation->user_id ? User::find($conversation->user_id) : null;
        $user ??= User::where('line_user_id', $conversation->line_user_id)->first();
        $rider = $user ? Rider::where('user_id', $user->id)->first() : null;

        $registerUrl = $this->riderWebUrl('user.rider.register', '/rider/register');
        $statusUrl = $this->riderWebUrl('user.rider.status', '/rider/status');

        if ($rider) {
            $statusLine = match ($rider->status) {
                'approved' => '✅ บัญชีไรเดอร์ของคุณอนุมัติแล้ว เปิดแอปไทยพร้อมแล้วกด "เริ่มรับงาน" ได้เลยครับ',
                'pending' => '⏳ ใบสมัครไรเดอร์ของคุณอยู่ระหว่างตรวจสอบครับ',
                'rejected' => '⚠️ ใบสมัครไม่ผ่าน'.($rider->rejection_reason ? " ({$rider->rejection_reason})" : '').' แก้ไขข้อมูลแล้วส่งใหม่ได้ครับ',
                'suspended' => '⛔ บัญชีไรเดอร์ถูกระงับชั่วคราว กรุณาติดต่อทีมงานครับ',
                default => 'ℹ️ สถานะบัญชีไรเดอร์: '.$rider->status_text,
            };

            return [
                'text' => "🏍️ ไรเดอร์ไทยพร้อม\n\n{$statusLine}\n\n📋 ดูสถานะ/เอกสาร: {$statusUrl}",
                'quick_replies' => [
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        }

        return [
            'text' => "🏍️ สมัครเป็นไรเดอร์ไทยพร้อม\n\n"
                ."กรอกข้อมูลได้ที่ลิงก์นี้ครับ (มอเตอร์ไซค์/รถยนต์ต้องอัปโหลดบัตรประชาชน ใบขับขี่ ทะเบียนรถ และรูปหน้าตรง จักรยาน/เดินเท้าไม่ต้อง)\n"
                ."👉 {$registerUrl}\n\n"
                ."หรือสมัครในแอปไทยพร้อม เมนู \"ไรเดอร์\"\n"
                .'ทีมงานตรวจเอกสารแล้วจะแจ้งผลในแอปครับ 🙏',
            'quick_replies' => [
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
        ];
    }

    /**
     * URL หน้าเว็บระบบไรเดอร์ (fallback เป็น path ถ้า route ยังไม่ถูกโหลด)
     */
    protected function riderWebUrl(string $routeName, string $fallbackPath): string
    {
        try {
            return route($routeName);
        } catch (\Throwable) {
            return url($fallbackPath);
        }
    }

    /**
     * rider_category + text → (flow เก่า) ส่งลิงก์สมัครบนเว็บ/แอปแทนการสร้าง Rider ในแชท
     */
    protected function handleRiderCategory_Text(FreshMarketConversation $conversation, string $message, array $extra): array
    {
        return $this->buildRiderSignupReply($conversation);
    }

    // ╔══════════════════════════════════════════╗
    // ║  RIDER JOB ACCEPT / REJECT               ║
    // ╚══════════════════════════════════════════╝

    /**
     * Postback: ไรเดอร์กดรับงานจากการ์ด LINE (ปุ่มเก่าที่ยังค้างในแชท)
     *
     * (2026-10-13) owner ตัดสิน: ไรเดอร์รับงานผ่านแอปเท่านั้น — LINE ไม่รับงานให้แล้ว ไม่แตะงานเลย
     * ตอบด้วย reply token เท่านั้น (handlePostback → sendReply) — ห้าม push (โควต้า LINE OA 300 ครั้ง/เดือน)
     */
    protected function handleRiderAcceptJobPostback(string $lineUserId, array $params): ?array
    {
        return $this->riderAppOnlyReply();
    }

    /**
     * Postback: ไรเดอร์กดปฏิเสธงานจากการ์ด LINE (ปุ่มเก่าที่ยังค้างในแชท)
     *
     * (2026-10-13) ปุ่มงานทั้งหมดอยู่ในแอปแล้ว — ไม่เลื่อนข้อเสนองานจากแชท (ไรเดอร์กดไม่สนใจในแอป หรือปล่อยให้ข้อเสนอหมดเวลาเอง)
     */
    protected function handleRiderRejectJobPostback(string $lineUserId, array $params): ?array
    {
        return $this->riderAppOnlyReply();
    }

    /**
     * ข้อความ reply "รับงาน/ทำงานส่งได้ในแอปเท่านั้น" + ลิงก์ดาวน์โหลดแอป (reply เท่านั้น ไม่ใช้ push)
     *
     * @return array{text: string}
     */
    protected function riderAppOnlyReply(): array
    {
        $downloadUrl = url((string) config('rider.app_download_path', '/app/download'));

        return [
            'text' => '🏍️ '.RiderJobException::APP_ONLY_MESSAGE."ครับ\n\n"
                ."เปิดแอป กด \"เริ่มรับงาน\" แล้วรับงานใกล้คุณได้เลย\n"
                ."📲 ดาวน์โหลดแอป: {$downloadUrl}",
        ];
    }

    // ╔══════════════════════════════════════════╗
    // ║  COMPLETED STATE HANDLER                  ║
    // ╚══════════════════════════════════════════╝

    /**
     * listing_complete / rider_complete + any input
     *
     * สถานะ "เสร็จ" เหล่านี้ควรถูก reset ไป idle แล้ว
     * แต่ถ้าเกิด race condition หรือผู้ใช้ส่งข้อความเร็วมาก
     * ก็ reset ให้อัตโนมัติแล้วเริ่มต้นใหม่
     */
    protected function handleCompletedState_Text(FreshMarketConversation $conversation, mixed $input, array $extra): array
    {
        $conversation->resetToIdle();

        // ถ้ามีข้อความ → ลอง dispatch ใหม่ใน idle
        if (is_string($input) && ! empty(trim($input))) {
            $command = $this->detectCommand($input);
            if ($command) {
                return $this->handleCommand($command, $conversation->line_user_id, $conversation, $extra);
            }
        }

        return $this->buildGreetingWithButtons($conversation);
    }

    // ╔══════════════════════════════════════════╗
    // ║  HELPER: LISTING CREATION                ║
    // ╚══════════════════════════════════════════╝

    /**
     * แสดงหน้า review ก่อนลงขาย
     */
    protected function showListingReview(FreshMarketConversation $conversation): array
    {
        $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_REVIEW);
        $ctx = $conversation->getFlowContext('listing');
        $progress = $conversation->getProgressText();

        $title = $ctx['title'] ?? 'สินค้า';
        $price = self::listingMoney($ctx['price'] ?? 0);
        $unit = $ctx['unit'] ?? 'ชิ้น';
        $description = $ctx['description'] ?? '-';
        $imageCount = $ctx['image_count'] ?? 0;

        $text = "{$progress}\n\n";
        $text .= "📦 สรุปข้อมูลสินค้า:\n";
        $text .= "━━━━━━━━━━━━━━━\n";
        $text .= "📝 ชื่อ: {$title}\n";
        $text .= "💰 ราคา: ฿{$price}/{$unit}\n";
        $text .= "📸 รูป: {$imageCount} รูป\n";
        if ($description && $description !== '-') {
            $text .= "📋 รายละเอียด: {$description}\n";
        }
        $text .= "📍 มีพิกัดร้าน\n";
        $text .= "━━━━━━━━━━━━━━━\n\n";
        $text .= "พิมพ์ \"ยืนยัน\" เพื่อลงขาย\n";
        $text .= "พิมพ์ \"แก้ไข\" เพื่อแก้ข้อมูล\n";
        $text .= 'พิมพ์ "ยกเลิก" เพื่อยกเลิก';

        // สร้าง Flex message (ถ้า LINE Service รองรับ)
        $flex = $this->lineService->buildListingReviewFlex($ctx);

        $result = ['text' => $text];
        if ($flex) {
            $result['flex'] = $flex;
            $result['flex_alt_text'] = "ตรวจสอบสินค้า: {$title}";
        }

        return $result;
    }

    /**
     * สร้าง listing จาก context
     */
    protected function createListingFromContext(FreshMarketConversation $conversation): array
    {
        $ctx = $conversation->getFlowContext('listing');

        // ตรวจสอบข้อมูลครบ
        if (empty($ctx['title']) || empty($ctx['price'])) {
            return ['text' => '⚠️ ข้อมูลไม่ครบครับ กรุณาบอกชื่อสินค้าและราคาก่อนนะครับ'];
        }

        try {
            // หา/สร้าง seller
            $seller = $this->resolveOrCreateSeller($conversation);

            if (! $seller) {
                return ['text' => '⚠️ ไม่สามารถสร้างร้านค้าได้ กรุณาลองใหม่ครับ'];
            }

            // ร้านยังไม่มีพิกัด → ใช้พิกัดที่ส่งมาตอนลงขายเป็นพิกัดร้าน (ใช้เรียกไรเดอร์)
            if (! $seller->hasPickupLocation() && ! empty($ctx['latitude']) && ! empty($ctx['longitude'])) {
                $seller->update(['latitude' => $ctx['latitude'], 'longitude' => $ctx['longitude']]);
            }

            // 🛡️ AI ตรวจข้อความ + รูปหลัก (ไม่ผ่าน = FreshMarketException → ตอบเหตุผลให้ผู้ขายด้านล่าง)
            //    กดยืนยันอีกครั้งด้วยรูปเดิมหลังได้คำเตือน = ยืนยันใช้รูปนี้ รอแอดมินอนุมัติ
            $mainImage = $ctx['images'][0] ?? null;
            $photoFlag = $this->marketService->assertListingContent($seller, 'line', [
                'title' => $ctx['title'],
                'description' => $ctx['description'] ?? '',
            ], $mainImage, confirmed: $mainImage !== null && ($ctx['photo_confirm'] ?? null) === $mainImage);

            // สร้าง listing ผ่าน service (created_via: คอลัมน์ varchar(10) → 'line')
            $listing = \Illuminate\Support\Facades\DB::transaction(fn () => tap($this->marketService->createListing($seller, [
                'title' => $ctx['title'],
                'price' => $ctx['price'],
                'unit' => $ctx['unit'] ?? 'ชิ้น',
                'description' => $ctx['description'] ?? '',
                'images' => $ctx['images'] ?? [],
                'main_image_url' => $ctx['images'][0] ?? null,
                'latitude' => $ctx['latitude'] ?? $seller->latitude,
                'longitude' => $ctx['longitude'] ?? $seller->longitude,
                'category_hint' => $ctx['category_hint'] ?? null,
                'quantity_available' => (int) ($ctx['quantity'] ?? 0),
                'is_organic' => $ctx['is_organic'] ?? false,
                'created_via' => 'line',
            ]), fn ($created) => app(\App\Services\ProductSafety\ProductPhotoReviewService::class)->settle($created, $photoFlag, (int) $seller->user_id)));

            // Transition ไป complete
            $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_COMPLETE, [
                'listing' => array_merge($ctx, ['listing_id' => $listing->id]),
            ]);

            $progress = $conversation->getProgressText();

            // Reset กลับ idle
            $conversation->resetToIdle();

            // ร้านยังขายไม่ได้ (รอแอดมิน / ถูกระงับ) → บอกสถานะร้าน
            $statusNote = $listing->photoHeld() ? "\n\n📷 รอแอดมินอนุมัติรูปก่อนขึ้นขายครับ" : '';
            if ($statusMessage = $seller->fresh()?->sellingStatusMessage()) {
                $statusNote .= "\n\n⏳ {$statusMessage}";
            }

            // 🚪 (2026-12-23) ร้านใหม่เริ่มแบบปิด → บอกเจ้าของ + ปุ่มเปิดร้านในแชท (ตอบกลับฟรี ไม่ใช้ push)
            $shopNow = $seller->fresh();
            if ($closedNote = $shopNow?->ownerClosedMessage()) {
                $statusNote .= "\n\n🚪 {$closedNote}";
            }

            return [
                'text' => "{$progress}\n\n🎉 ลงขายสินค้าเรียบร้อยแล้วครับ!\n\n📦 {$ctx['title']}\n💰 ฿".self::listingMoney($ctx['price']).'/'.($ctx['unit'] ?? 'ชิ้น')."\n\nดูรายการสินค้าของคุณได้ที่ แผงควบคุมผู้ขายครับ 😊".$statusNote,
                'quick_replies' => [
                    ...($shopNow && ! $shopNow->isSwitchedOpen() ? [self::SHOP_OPEN_BUTTON] : []),
                    ['label' => '🏷️ ลงขายเพิ่ม', 'postback' => 'action=sell_more', 'display_text' => 'ลงขาย'],
                    ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];

        } catch (FreshMarketException $e) {
            // รูปไม่ผ่านแต่ยืนยันใช้ได้ → เก็บข้อมูลที่กรอกไว้ ให้เลือกเปลี่ยนรูปหรือยืนยัน
            if ($e->data()['can_confirm'] ?? false) {
                $conversation->transitionTo(FreshMarketConversation::STATE_LISTING_REVIEW);
                $conversation->setFlowContext('listing', ['photo_confirm' => $ctx['images'][0] ?? null]);

                return [
                    'text' => '📷 '.$e->data()['photo_issue']."\n\nพิมพ์ \"ยืนยัน\" = ใช้รูปนี้ แล้วรอแอดมินอนุมัติก่อนขึ้นขาย\nพิมพ์ \"แก้ไข\" = กลับไปแก้ข้อมูลหรือเปลี่ยนรูป\n\n(ตรวจเฉพาะรูปแรกที่ใช้โชว์ครับ)",
                    'quick_replies' => [
                        ['label' => '✏️ แก้ไข', 'postback' => 'action=edit_listing', 'display_text' => 'แก้ไข'],
                        ['label' => '✅ ใช้รูปนี้', 'postback' => 'action=confirm_listing', 'display_text' => 'ยืนยัน'],
                    ],
                ];
            }

            // ข้อผิดพลาดที่ผู้ขายต้องรู้ (ลงขายเต็มโควต้า / ร้านถูกระงับ) → บอกตรงๆ
            $conversation->resetToIdle();

            return [
                'text' => '⚠️ '.$e->getMessage(),
                'quick_replies' => [
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        } catch (\Exception $e) {
            Log::error('FreshMarket: สร้าง listing ล้มเหลว', [
                'error' => $e->getMessage(),
                'context' => $ctx,
                'trace' => $e->getTraceAsString(),
            ]);

            $conversation->resetToIdle();

            return [
                'text' => '⚠️ เกิดข้อผิดพลาดในการลงขายครับ กรุณาลองใหม่นะครับ 🙏',
                'quick_replies' => [
                    ['label' => '🏷️ ลองใหม่', 'postback' => 'action=sell_more', 'display_text' => 'ลงขาย'],
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        }
    }

    /**
     * หา/สร้างร้านของผู้ใช้ LINE — เรียกเมื่อผู้ใช้เลือก "ลงขาย" เองเท่านั้น (ไม่สร้างตอนเพิ่มเพื่อน)
     *
     * ต้องมีบัญชีผู้ใช้ก่อน (fresh_market_sellers.user_id เป็น NOT NULL)
     */
    protected function resolveOrCreateSeller(FreshMarketConversation $conversation): ?FreshMarketSeller
    {
        if ($conversation->seller_id) {
            $existing = FreshMarketSeller::find($conversation->seller_id);

            if ($existing) {
                return $existing;
            }
        }

        $user = $conversation->user_id
            ? User::find($conversation->user_id)
            : User::where('line_user_id', $conversation->line_user_id)->first();

        if (! $user) {
            Log::warning('FreshMarket: ลงขายผ่าน LINE แต่ยังไม่มีบัญชีผู้ใช้', ['line_user_id' => $conversation->line_user_id]);

            return null;
        }

        $seller = FreshMarketSeller::where('user_id', $user->id)->first()
            ?? FreshMarketSeller::where('line_user_id', $conversation->line_user_id)->first();

        if (! $seller) {
            $profile = $this->lineService->getUserProfile($conversation->line_user_id);
            $displayName = $profile['displayName'] ?? $user->line_display_name ?? $user->name ?? 'ร้านค้า';

            try {
                $seller = $this->marketService->registerSeller($user, [
                    'shop_name' => "ร้าน {$displayName}",
                    'shop_description' => "ร้านค้าของ {$displayName}",
                    'shop_image' => $profile['pictureUrl'] ?? null,
                    'line_user_id' => $conversation->line_user_id,
                    'line_display_name' => $displayName,
                    'latitude' => $conversation->last_search_latitude,
                    'longitude' => $conversation->last_search_longitude,
                ]);
            } catch (FreshMarketException $e) {
                // สมัครพร้อมกันจากอีกช่องทาง → ใช้ร้านที่มีอยู่
                $seller = FreshMarketSeller::where('user_id', $user->id)->first();
            }
        }

        if (! $seller) {
            return null;
        }

        // ร้านที่สมัครผ่านเว็บ/แอปยังไม่ผูก LINE → ผูกไว้ (ขั้นยืนยันเบอร์/ลงขายในแชทหาร้านจาก line_user_id)
        if (empty($seller->line_user_id)) {
            $seller->update(['line_user_id' => $conversation->line_user_id]);
        }

        $conversation->update(['user_id' => $user->id, 'seller_id' => $seller->id, 'role' => 'seller']);

        return $seller;
    }

    // ╔══════════════════════════════════════════╗
    // ║  HELPER: ORDER CREATION                  ║
    // ╚══════════════════════════════════════════╝

    /**
     * แสดง order review
     */
    protected function showOrderReview(FreshMarketConversation $conversation): array
    {
        $ctx = $conversation->getFlowContext('order');
        $progress = $conversation->getProgressText();

        $title = $ctx['listing_title'] ?? 'สินค้า';
        $quantity = $ctx['quantity'] ?? 1;
        $unit = $ctx['listing_unit'] ?? 'ชิ้น';
        // ราคาต่อหน่วยรวมตัวเลือก (คำนวณด้วยตัวเดียวกับตอนสร้างออเดอร์) — context เก่าที่ยังไม่มีใช้ราคาสินค้า
        $unitPrice = $ctx['unit_price'] ?? ($ctx['listing_price'] ?? 0);
        $total = $ctx['total_amount'] ?? ($unitPrice * $quantity);
        $deliveryFee = $ctx['delivery_fee'] ?? 0;
        $deliveryLabel = ($ctx['delivery_type'] ?? 'pickup') === 'rider' ? '🚗 ให้ส่ง' : '🏪 นัดรับเอง';
        $optionsLabel = $ctx['options_label'] ?? null;
        $paymentMethod = $ctx['payment_method'] ?? null;

        $text = "{$progress}\n\n";
        $text .= "🧾 สรุปคำสั่งซื้อ:\n";
        $text .= "━━━━━━━━━━━━━━━\n";
        $text .= "📦 {$title} x{$quantity} {$unit}\n";
        if ($optionsLabel) {
            $text .= "🔸 ตัวเลือก: {$optionsLabel}\n";
            $text .= "   (ระบบเลือกให้อัตโนมัติ — อยากเลือกเองสั่งผ่านแอป/เว็บได้ครับ)\n";
        }
        // ยอดในใบสรุปต้องตรงกับยอดที่หักจริงทุกสตางค์
        $baht = FreshMarketLineService::baht(...);
        $text .= '💰 '.$baht($unitPrice)." x {$quantity} = ".$baht($total)."\n";
        if ($deliveryFee > 0) {
            $text .= '🚗 ค่าส่ง: '.$baht($deliveryFee)."\n";
            $text .= '💵 รวมทั้งหมด: '.$baht($total + $deliveryFee)."\n";
        }
        $text .= "📍 {$deliveryLabel}\n";
        // บอกจุดส่งให้ตรวจก่อนจ่ายเงินเสมอ (ที่อยู่ + ลิงก์แผนที่ของหมุด)
        if (($ctx['delivery_type'] ?? null) === 'rider' && isset($ctx['buyer_latitude'], $ctx['buyer_longitude'])) {
            $dropOff = '🏠 ส่งที่: '.($ctx['buyer_address'] ?? 'หมุดที่คุณส่งมา')."\n"
                .'🗺️ https://maps.google.com/?q='.round((float) $ctx['buyer_latitude'], 6).','.round((float) $ctx['buyer_longitude'], 6)."\n"
                ."   (จุดส่งไม่ถูก ส่งตำแหน่งใหม่มาได้เลย)\n";
            $text .= $dropOff;
        }
        if ($paymentMethod) {
            // 🚫 ไม่มีเก็บเงินปลายทางแล้ว — หัก Wallet เสมอ
            $text .= '💳 หักจาก Wallet '.$baht($total + $deliveryFee)." (ระบบถือเงินไว้จนคุณได้รับของ)\n";
        }
        $text .= "━━━━━━━━━━━━━━━\n\n";
        $text .= "พิมพ์ \"ยืนยัน\" เพื่อสั่งซื้อ\n";
        $text .= "พิมพ์ \"แก้ไข\" เพื่อเปลี่ยนจำนวน\n";
        $text .= 'พิมพ์ "ยกเลิก" เพื่อยกเลิก';

        // Flex message พร้อมรายละเอียดราคาครบถ้วน
        $flex = $this->lineService->buildOrderSummaryFlex([
            'title' => $optionsLabel ? mb_substr($title.' ('.$optionsLabel.')', 0, 120) : $title,
            'quantity' => $quantity,
            'unit' => $unit,
            'unit_price' => $unitPrice,
            'subtotal' => $total,
            'delivery_fee' => $deliveryFee,
            'total' => $total + $deliveryFee,
            'delivery_type_label' => $deliveryLabel,
            'id' => 0,
            'review_token' => $ctx['review_token'] ?? '',
        ]);

        $result = ['text' => $text, 'log_text' => str_replace($dropOff ?? '', '', $text)];
        if ($flex) {
            $result['flex'] = $flex;
            $result['flex_alt_text'] = "สรุปคำสั่งซื้อ: {$title}";
        }

        return $result;
    }

    /**
     * 🚫 (2026-12-17) ไม่มีเก็บเงินปลายทาง — สั่งผ่าน LINE ต้องจ่ายด้วย Wallet ก่อนทุกออเดอร์ (นัดรับ/ส่งด้วยไรเดอร์)
     *
     * บอกผู้ซื้อตั้งแต่ขั้นสรุป (ก่อนกดยืนยัน) ว่ายอดไม่พอ + ลิงก์เติมเงิน — null = สั่งได้
     * ข้อความนี้เป็นคำตอบ (reply) ของ event ที่ผู้ซื้อพิมพ์มาเท่านั้น ห้ามนำไป push
     */
    protected function walletPrepaidProblem(FreshMarketConversation $conversation, float $grandTotal): ?string
    {
        $buyer = $conversation->user_id
            ? User::find($conversation->user_id)
            : User::where('line_user_id', $conversation->line_user_id)->first();

        // ยังไม่ลงทะเบียน → ขั้นยืนยันจะแจ้งให้ลงทะเบียนก่อนอยู่แล้ว
        if (! $buyer) {
            return null;
        }

        $balance = round((float) (Wallet::personal()->where('user_id', $buyer->id)->value('balance') ?? 0), 2);
        if ($balance >= $grandTotal) {
            return null;
        }

        return "⚠️ ระบบไม่รับชำระเงินปลายทาง ต้องชำระผ่าน Wallet ก่อน (เงินพักไว้ปลอดภัยจนคุณได้รับของ)\n"
            .'ยอดที่ต้องชำระ ฿'.number_format($grandTotal, 2).' แต่ Wallet คงเหลือ ฿'.number_format($balance, 2)."\n\n"
            .'เติมเงินเข้า Wallet แล้วพิมพ์จำนวนอีกครั้งได้ครับ'.$this->walletTopupLinkLine();
    }

    /**
     * บรรทัดลิงก์เติมเงิน (LINE ทำลิงก์ให้กดได้เอง) — ไม่มี route = ไม่ใส่
     */
    protected function walletTopupLinkLine(): string
    {
        return \Illuminate\Support\Facades\Route::has('user.wallet.topup')
            ? "\n💰 เติมเงิน: ".route('user.wallet.topup')
            : '';
    }

    /**
     * สร้าง order จากใบสรุปที่ผู้ซื้อยืนยัน
     *
     * @param  string|null  $token  รหัสบนการ์ดที่กด (null = พิมพ์ "ยืนยัน")
     */
    protected function createOrderFromContext(FreshMarketConversation $conversation, ?string $token = null): array
    {
        $ctx = $this->claimReview($conversation, $token);
        if ($ctx === null) {
            $this->dropDeadReview($conversation);

            return $this->staleReviewReply();
        }

        try {
            $listing = FreshMarketListing::find($ctx['listing_id'] ?? 0);
            if (! $listing) {
                $conversation->resetToIdle();

                return ['text' => '⚠️ ไม่พบสินค้านี้แล้วครับ กรุณาค้นหาใหม่'];
            }

            $quantity = max(1, min((int) ($ctx['quantity'] ?? 1), 999));
            $deliveryType = in_array($ctx['delivery_type'] ?? '', ['pickup', 'rider']) ? $ctx['delivery_type'] : 'pickup';

            // ดึง buyer จาก user_id หรือสร้างจาก LINE user ID
            $buyer = $conversation->user_id
                ? User::find($conversation->user_id)
                : User::where('line_user_id', $conversation->line_user_id)->first();

            if (! $buyer) {
                $conversation->resetToIdle();

                return ['text' => '⚠️ กรุณาลงทะเบียนก่อนสั่งซื้อครับ'];
            }

            // จุดส่ง = จุดที่แสดงในใบสรุปเท่านั้น
            $buyerLat = $ctx['buyer_latitude'] ?? null;
            $buyerLng = $ctx['buyer_longitude'] ?? null;

            // 🚫 (2026-12-17) ไม่มีเก็บเงินปลายทางแล้ว — LINE ไม่มีขั้นเลือกวิธีจ่าย → หัก Wallet เสมอ
            // หักได้ไม่เกินยอดในใบสรุป — ราคา/ค่าส่งขึ้นหลังจากนั้น = PRICE_CHANGED (ให้ตรวจยอดใหม่ก่อน)
            $order = $this->marketService->createOrder($buyer, $listing, [
                'quantity' => $quantity,
                // ตัวเลือกที่แสดงในใบสรุป (null = ใบเก่าก่อนมีข้อมูลนี้ → ระบบเลือกให้)
                'option_ids' => $ctx['option_ids'] ?? null,
                'delivery_type' => $deliveryType,
                'buyer_latitude' => $buyerLat,
                'buyer_longitude' => $buyerLng,
                'delivery_address' => $ctx['buyer_address']
                    ?? ($buyerLat && $buyerLng ? 'พิกัดที่ส่งผ่าน LINE ('.round((float) $buyerLat, 5).', '.round((float) $buyerLng, 5).')' : null),
                'default_payment_method' => 'wallet',
                'channel' => 'line',
            ], round((float) ($ctx['total_amount'] ?? 0) + (float) ($ctx['delivery_fee'] ?? 0), 2));

            $totalAmount = (float) $order->total_amount;

            // Transition ไป order_tracking เพื่อติดตามสถานะ
            $conversation->transitionTo(FreshMarketConversation::STATE_ORDER_TRACKING, [
                'order' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'order_status' => 'pending',
                    // รหัสของใบสรุปที่กลายเป็นออเดอร์นี้ — กด "ยกเลิก" บนการ์ดใบนั้น = ยกเลิกออเดอร์นี้
                    'placed_token' => $ctx['review_token'] ?? null,
                    'placed_order_id' => $order->id,
                ],
            ]);

            $orderNumber = $order->order_number ?? 'TSD-NEW';
            $deliveryLabel = $deliveryType === 'rider' ? '🏍️ ส่งถึงที่' : '🏪 นัดรับเอง';
            $deliveryFee = (float) $order->delivery_fee;
            $grandTotal = $totalAmount + $deliveryFee;

            // สร้าง Flex สวยงามสำหรับยืนยันออเดอร์
            $flex = $this->lineService->buildOrderConfirmationFlex([
                'id' => $order->id,
                'order_number' => $orderNumber,
                'title' => $listing->title,
                'quantity' => $quantity,
                'unit' => $listing->unit ?? 'ชิ้น',
                'total' => $grandTotal,
                'delivery_type_label' => $deliveryLabel,
            ]);

            $payText = $order->payment_method === 'cod'
                ? 'ชำระเงินสดตอนรับสินค้า'
                : 'ชำระผ่าน Wallet แล้ว ระบบถือเงินไว้จนคุณได้รับของ';

            return [
                'text' => "✅ สั่งซื้อสำเร็จครับ! หมายเลข: {$orderNumber}\n💳 {$payText}\nรอผู้ขายรับออเดอร์นะครับ 😊",
                'flex' => $flex,
                'flex_alt_text' => "สั่งซื้อสำเร็จ: {$listing->title}",
                'quick_replies' => [
                    ['label' => '📦 เช็คสถานะ', 'postback' => 'action=track_order&order_id='.$order->id, 'display_text' => 'สถานะ'],
                    ['label' => '🛒 สั่งเพิ่ม', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];

        } catch (FreshMarketException $e) {
            // ราคา/ค่าส่งขึ้น หรือตัวเลือกหมด/ถูกแก้หลังใบสรุป → ยังไม่สั่ง ยังไม่หักเงิน แสดงใบสรุปใหม่ให้ยืนยันอีกครั้ง
            $optionChanged = in_array($e->errorCode(), ['OPTION_UNAVAILABLE', 'INVALID_OPTION', 'OPTION_REQUIRED', 'OPTION_LIMIT'], true);
            if ($optionChanged || $e->errorCode() === 'PRICE_CHANGED') {
                $conversation->transitionTo(FreshMarketConversation::STATE_ORDER_QUANTITY);
                $review = $this->handleOrderQuantity_Text($conversation, $quantity.($deliveryType === 'rider' ? ' ส่ง' : ' นัดรับ'), []);
                $review['text'] = '⚠️ '.($optionChanged ? 'ตัวเลือกของสินค้านี้' : 'ราคาหรือค่าส่ง')."เปลี่ยนหลังจากใบสรุปก่อนหน้า ยังไม่ได้สั่งและยังไม่หักเงินครับ กรุณาตรวจใบใหม่\n\n".($review['text'] ?? '');

                return $review;
            }

            // ข้อผิดพลาดที่ผู้ซื้อต้องรู้ (ของหมด / ซื้อของร้านตัวเอง / เงินไม่พอ / นอกพื้นที่ส่ง)
            $conversation->resetToIdle();

            $hint = $e->errorCode() === 'INSUFFICIENT_BALANCE'
                ? "\n\nเติมเงินเข้า Wallet แล้วสั่งใหม่ได้ครับ".$this->walletTopupLinkLine()
                : '';

            return [
                'text' => '⚠️ '.$e->getMessage().$hint,
                'quick_replies' => [
                    ['label' => '🛒 ดูสินค้าอื่น', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        } catch (\Exception $e) {
            Log::error('FreshMarket: สร้าง order ล้มเหลว', [
                'error' => $e->getMessage(),
                'line_user_id' => $conversation->line_user_id,
                'listing_id' => $ctx['listing_id'] ?? null,
                'trace' => $e->getTraceAsString(),
            ]);

            // กลับ idle เพื่อให้เริ่มใหม่ได้
            $conversation->resetToIdle();

            return [
                'text' => '⚠️ ขอโทษครับ ไม่สามารถสร้างคำสั่งซื้อได้ กรุณาลองใหม่นะครับ 🙏',
                'quick_replies' => [
                    ['label' => '🛒 ลองใหม่', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                    ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                ],
            ];
        }
    }

    // ╔══════════════════════════════════════════╗
    // ║  HELPER: SEARCH                          ║
    // ╚══════════════════════════════════════════╝

    /**
     * ค้นหาสินค้าใกล้ตัวและส่งผลลัพธ์
     */
    protected function searchNearbyAndRespond(FreshMarketConversation $conversation, float $lat, float $lng, array $filters = []): array
    {
        // หาของไว้ก่อนส่งตำแหน่ง → ค้นของนั้นใกล้บ้านต่อให้เลย
        if ($filters === [] && ($want = $this->takePendingWant($conversation))) {
            return $this->marketSearchReply($conversation, $want, ['lat' => $lat, 'lng' => $lng]);
        }

        $listings = $this->marketService->searchListings($lat, $lng, null, $filters);

        if ($listings->isEmpty()) {
            $radius = $this->settings->default_search_radius_km;
            $conversation->startFlow(FreshMarketConversation::STATE_SEARCH_BROWSING);

            return [
                'text' => "📍 ได้รับตำแหน่งแล้วครับ\n\nยังไม่มีสินค้าในรัศมี {$radius} กม. ครับ 😅\nลองบอกพี่ตลาดว่าอยากได้อะไร จะช่วยหาให้ครับ!",
            ];
        }

        // สร้าง Flex Carousel
        $listingData = $listings->take(5)->map(function ($listing) {
            return [
                'id' => $listing->id,
                'slug' => $listing->slug,
                'title' => $listing->title,
                'price' => $listing->price,
                'unit' => $listing->unit,
                'image' => $listing->primary_image,
                'distance' => number_format($listing->distance_km ?? 0, 1),
                'shop_name' => $listing->seller?->shop_name ?? 'ร้านค้า',
                'can_order' => $listing->seller?->acceptsOrders() ?? false,
            ];
        })->toArray();

        $flexCarousel = $this->lineService->buildListingsCarousel($listingData);

        $conversation->startFlow(FreshMarketConversation::STATE_SEARCH_BROWSING, [
            'search' => [
                'latitude' => $lat,
                'longitude' => $lng,
                'result_count' => $listings->count(),
                'result_listing_ids' => $listings->take(5)->pluck('id')->toArray(),
            ],
        ]);

        return [
            'text' => "📍 สินค้าใกล้คุณ ({$listings->count()} รายการ)\n\nกด \"สั่งซื้อ\" เพื่อสั่งซื้อได้เลยครับ",
            'flex' => $flexCarousel,
            'flex_alt_text' => "สินค้าใกล้ตัว {$listings->count()} รายการ",
        ];
    }

    // ╔══════════════════════════════════════════╗
    // ║  UTILITY METHODS                         ║
    // ╚══════════════════════════════════════════╝

    /**
     * ตรวจสอบและจัดการ timeout
     */
    protected function checkAndHandleTimeout(FreshMarketConversation $conversation): ?array
    {
        if (! $conversation->isExpired()) {
            return null;
        }

        $state = $conversation->conversation_state;
        $conversation->resetToIdle();

        // เลิกติดตามในแชทเฉย ๆ — ออเดอร์จ่ายเงินแล้วไม่มีวัน "หมดเวลา" (เดิมบอกว่าหมดเวลาแล้วชวนสั่งใหม่ ทั้งที่ร้านกำลังทำอยู่)
        // ค้นหาของค้างไว้ก็เหมือนกัน: ไม่มีอะไรหาย ตอบข้อความใหม่ของลูกค้าไปเลย ไม่ต้องให้พิมพ์ซ้ำ
        if ($state === FreshMarketConversation::STATE_ORDER_TRACKING || str_starts_with($state, 'search_')) {
            return null;
        }

        $flowName = match (true) {
            str_starts_with($state, 'seller_') => 'การยืนยันตัวตน',
            str_starts_with($state, 'listing_') => 'การลงขายสินค้า',
            str_starts_with($state, 'order_') => 'การสั่งซื้อ',
            default => 'รายการ',
        };

        return [
            'text' => "⏰ {$flowName}หมดเวลาแล้วครับ (ไม่มีการตอบกลับนาน)\n\nเริ่มใหม่ได้เลยนะครับ 😊",
            'quick_replies' => [
                ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                ['label' => '🏷️ ลงขาย', 'postback' => 'action=menu&choice=sell', 'display_text' => 'ลงขาย'],
                ['label' => '📋 ช่วยเหลือ', 'postback' => 'action=menu&choice=help', 'display_text' => 'ช่วยเหลือ'],
            ],
        ];
    }

    /**
     * ตรวจจับคำสั่งพิเศษ
     */
    protected function detectCommand(string $message): ?string
    {
        // ตัดอีโมจิ/สัญลักษณ์หัว-ท้ายก่อนเทียบ: ป้ายปุ่มอย่าง "🛒 ซื้อของ" ที่ลูกค้ากดจะกลับมาเป็นข้อความทั้งป้าย
        // (กฎ LINE "ป้ายปุ่ม = อินพุตจริง") เดิมเทียบทั้งสตริงเลยไม่ตรงคำสั่ง "ซื้อของ"
        $message = $this->normalizeCommandText($message);
        if ($message === '') {
            return null;
        }

        // ใช้ exact match เพื่อป้องกัน false positive
        // เช่น ผู้ใช้พิมพ์ "ผมไม่ได้จะซื้อ" จะไม่ trigger คำสั่ง "ซื้อ"
        $exactCommands = [
            'กลับเมนู' => 'menu',
            'เมนู' => 'menu',
            'menu' => 'menu',
            'ลงขาย' => 'sell',
            'ขายของ' => 'sell',
            'อยากขาย' => 'sell',
            'อยากซื้อ' => 'buy',
            'ซื้อของ' => 'buy',
            'ซื้อ' => 'buy',
            'หาของ' => 'buy',
            'ค้นหา' => 'search',
            'สมัครไรเดอร์' => 'rider',
            'ไรเดอร์' => 'rider',
            'rider' => 'rider',
            'ออเดอร์' => 'my_orders',
            'คำสั่งซื้อ' => 'my_orders',
            'ดูออเดอร์' => 'my_orders',
            'สถานะ' => 'track_order',
            'เช็คสถานะ' => 'track_order',
            'สถานะออเดอร์' => 'track_order',
            'ออเดอร์ร้าน' => 'seller_orders',
            'ออเดอร์ขาย' => 'seller_orders',
            'จัดการออเดอร์' => 'seller_orders',
            'ช่วยเหลือ' => 'help',
            'help' => 'help',
            'วิธีใช้' => 'help',
            'สวัสดี' => 'greeting',
            'หวัดดี' => 'greeting',
            'สวัสดีค่ะ' => 'greeting',
            'สวัสดีครับ' => 'greeting',
            // เมนูช่วยเหลือบอกให้พิมพ์ "คุยกับ AI" ได้ แต่เดิมไม่มีคำสั่งนี้ → พิมพ์ตามแล้วได้เมนูเดิมวนกลับมา
            'คุยกับ ai' => 'chat_ai',
            'คุยกับai' => 'chat_ai',
            'คุยกับเอไอ' => 'chat_ai',
            'ถาม ai' => 'chat_ai',
            'ถามai' => 'chat_ai',
            'คุยกับพี่ตลาด' => 'chat_ai',
            'ถามพี่ตลาด' => 'chat_ai',
        ];

        // ชื่อบอทที่แอดมินตั้งเอง (bot_name) ก็ต้องเรียกได้เหมือนกัน
        $botName = $this->normalizeCommandText((string) ($this->settings->bot_name ?? ''));
        if ($botName !== '') {
            $exactCommands['คุยกับ'.$botName] = 'chat_ai';
            $exactCommands['ถาม'.$botName] = 'chat_ai';
        }

        // exact match ก่อน (เร็วและแม่นยำ)
        if (isset($exactCommands[$message])) {
            return $exactCommands[$message];
        }

        return null;
    }

    /**
     * ทำข้อความให้พร้อมเทียบคำสั่ง: ตัวพิมพ์เล็ก + ตัดอีโมจิ/สัญลักษณ์/วรรคตอนหัว-ท้าย + ยุบช่องว่างซ้ำ
     *
     * ⚠️ ภาษาไทย: ท้ายคำห้ามตัด "สระ/วรรณยุกต์" (\p{M}) ไม่งั้น "เมนู" จะเหลือ "เมน"
     *    จึงลบตัวเลือกรูปอีโมจิ (U+FE0F) กับตัวเชื่อม (U+200D) ออกก่อน เพราะสองตัวนี้ก็เป็น \p{M}/\p{Cf}
     *    ที่จะบังไม่ให้ตัดอีโมจิท้ายข้อความออกได้
     */
    protected function normalizeCommandText(string $message): string
    {
        $text = mb_strtolower(trim($message));

        $steps = [
            '/[\x{FE0F}\x{200B}\x{200C}\x{200D}]/u' => '',
            '/^[^\p{L}\p{N}]+/u' => '',
            '/[^\p{L}\p{M}\p{N}]+$/u' => '',
            '/\s+/u' => ' ',
        ];

        foreach ($steps as $pattern => $replacement) {
            $out = preg_replace($pattern, $replacement, $text);
            if (! is_string($out)) {
                // UTF-8 เพี้ยน → ใช้เท่าที่ทำได้ (อย่าทำข้อความหาย)
                break;
            }
            $text = $out;
        }

        return trim($text);
    }

    /**
     * คำตอบสั้น ๆ ที่ตัดคำลงท้ายสุภาพออกแล้ว: "ยืนยันค่ะ" → "ยืนยัน", "ยกเลิกเลยครับ" → "ยกเลิก", "ใช่ๆ" → "ใช่"
     *
     * ลงท้ายด้วยเครื่องหมายคำถาม = ถาม ไม่ใช่ตอบ ("ยืนยัน?") → คืนข้อความเดิม จะได้ไม่ตรงกับคำสั่งไหน (ห้ามสั่งซื้อ/ยกเลิก/คืนเงิน)
     */
    protected function plainAnswer(string $message): string
    {
        if (preg_match('/[?？❓❔⁉⁈][^\p{L}\p{N}]*$/u', $message)) {
            return mb_strtolower(trim($message));
        }

        $text = $this->normalizeCommandText($message);
        $plain = preg_replace('/'.self::POLITE_ENDINGS.'$/u', '', $text);

        return is_string($plain) && trim($plain) !== '' ? trim($plain) : $text;
    }

    /**
     * จัดการคำสั่งพิเศษ
     */
    protected function handleCommand(string $command, string $lineUserId, FreshMarketConversation $conversation, array $extra): array
    {
        switch ($command) {
            case 'menu':
                // กลับเมนูหลัก + ออก AI chat mode
                $conversation->clearFlowContext('ai_chat');
                $conversation->transitionTo('idle');

                return $this->buildGreetingWithButtons($conversation);

            case 'chat_ai':
                // พิมพ์ "คุยกับ AI" → เข้าโหมดคุยกับ AI (เท่ากับกดปุ่ม 💬 ในเมนู)
                // โหมดนี้ทำงานในสถานะ idle เท่านั้น จึงต้องพากลับ idle ก่อน (เช่นพิมพ์มาจากหน้าผลค้นหา)
                $conversation->transitionTo('idle');

                return $this->enterAIChatMode($conversation);

            case 'rider':
                // สมัครไรเดอร์ = ส่งลิงก์หน้าสมัครบนเว็บ/แอป (ไม่สร้าง Rider ครึ่งๆ กลางๆ ในแชท)
                return $this->buildRiderSignupReply($conversation);

            case 'seller_orders':
                return $this->buildSellerOrdersReply($conversation);

            case 'sell':
                // ผู้ใช้เลือก "ลงขาย" เอง → สร้างร้านให้ตอนนี้ (ไม่สร้างตอนเพิ่มเพื่อน)
                $seller = $this->resolveOrCreateSeller($conversation);

                if (! $seller) {
                    return [
                        'text' => "🏷️ ลงขายสินค้า\n\nกรุณาสมัครเป็นผู้ขายที่หน้าเว็บก่อนนะครับ\n".url('/taladsod/register-seller'),
                    ];
                }

                if (! $seller->is_active || $seller->is_suspended) {
                    return ['text' => '⛔ ร้านของคุณถูกระงับชั่วคราว กรุณาติดต่อทีมงานครับ'];
                }

                if ($seller->phone_verified_at) {
                    // ยืนยันแล้ว → ไปลงขายเลย
                    $conversation->startFlow(FreshMarketConversation::STATE_LISTING_PHOTOS, [
                        'listing' => [
                            'images' => [],
                            'image_count' => 0,
                            'started_at' => now()->toIso8601String(),
                        ],
                    ]);

                    $progress = $conversation->getProgressText();

                    return [
                        'text' => "🏷️ ลงขายสินค้า\n\n{$progress}\n\n📸 ส่งรูปสินค้ามาเลยครับ (ได้สูงสุด 5 รูป)\n\nพิมพ์ \"ยกเลิก\" ถ้าต้องการเริ่มใหม่",
                    ];
                }

                // ยังไม่ verify → ต้อง OTP ก่อน
                $conversation->startFlow(FreshMarketConversation::STATE_SELLER_PHONE);

                return [
                    'text' => "🏷️ ลงขายสินค้า\n\n📱 ก่อนเริ่มลงขาย กรุณายืนยันเบอร์โทรศัพท์ครับ\n\nพิมพ์เบอร์โทรมาเลยครับ เช่น 0812345678\n\nพิมพ์ \"ยกเลิก\" ถ้าต้องการเริ่มใหม่",
                ];

            case 'buy':
            case 'search':
                // เริ่มหาของรอบใหม่ → ลืมของที่หาค้างไว้ ไม่งั้นส่งตำแหน่งแล้วได้แต่ของเดิม
                $conversation->clearFlowContext('want');
                $conversation->startFlow(FreshMarketConversation::STATE_SEARCH_LOCATION, [
                    'search' => ['started_at' => now()->toIso8601String()],
                ]);

                $progress = $conversation->getProgressText();

                return [
                    'text' => "🛒 ค้นหาสินค้า\n\n{$progress}\n\n📍 ส่งตำแหน่งมาให้พี่ตลาดเลยครับ\nจะได้หาของใกล้บ้านให้นะครับ\n\nกดปุ่ม \"+\" → \"ส่งตำแหน่ง\" ใน LINE",
                ];

            case 'track_order':
                return $this->handleTrackOrderPostback($lineUserId, [], $conversation);

            case 'my_orders':
                $myOrdersReply = [
                    'text' => "📦 ออเดอร์ของคุณ\n\nดูออเดอร์ทั้งหมดได้ที่:\n".url('/taladsod/orders')."\n\nหรือบอกเลขออเดอร์มาได้ครับ",
                ];

                // เป็นเจ้าของร้าน → เพิ่มปุ่มดูออเดอร์ร้าน
                if (FreshMarketSeller::findByLineUserId($conversation->line_user_id)) {
                    $myOrdersReply['quick_replies'] = [
                        ['label' => '🏪 ออเดอร์ร้าน', 'postback' => 'action=seller_orders', 'display_text' => 'ออเดอร์ร้าน'],
                        ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                    ];
                }

                return $myOrdersReply;

            case 'help':
                return [
                    'text' => "📋 วิธีใช้งาน\n\nกดปุ่มด้านล่างเพื่อเลือกสิ่งที่ต้องการได้เลยครับ\n\nหรือพิมพ์ข้อความเหล่านี้ก็ได้:\n🛒 \"ซื้อของ\" — ค้นหาสินค้าใกล้ตัว\n🏷️ \"ลงขาย\" — ลงขายสินค้า\n📦 \"ออเดอร์\" — ดูคำสั่งซื้อ\n💬 \"คุยกับ AI\" — ถามพี่ตลาด\n❌ \"ยกเลิก\" — ยกเลิกสิ่งที่ทำอยู่\n🔙 \"กลับเมนู\" — กลับหน้าหลัก",
                    'quick_replies' => [
                        ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                        ['label' => '🏷️ ลงขาย', 'postback' => 'action=menu&choice=sell', 'display_text' => 'ลงขาย'],
                        ['label' => '💬 คุยกับ AI', 'postback' => 'action=menu&choice=chat_ai', 'display_text' => 'คุยกับพี่ตลาด'],
                        ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
                    ],
                ];

            case 'greeting':
                return $this->buildGreetingWithButtons($conversation);

            default:
                return $this->buildGreetingWithButtons($conversation);
        }
    }

    /**
     * ตรวจจับคำสั่ง "ยกเลิก"
     */
    protected function isCancel(string $message): bool
    {
        return in_array($this->plainAnswer($message), ['ยกเลิก', 'cancel', 'เริ่มใหม่', 'reset', 'หยุด'], true);
    }

    /**
     * จัดการ input ผิดประเภทสำหรับ state ปัจจุบัน
     */
    protected function handleWrongInputType(FreshMarketConversation $conversation, string $inputType): array
    {
        $state = $conversation->conversation_state;
        $progress = $conversation->getProgressText();

        // คำอธิบาย input ที่ได้รับ
        $inputLabel = match ($inputType) {
            'text' => 'ข้อความ',
            'image' => 'รูปภาพ',
            'location' => 'ตำแหน่ง',
            default => $inputType,
        };

        $guidance = match ($state) {
            'seller_phone' => "📱 ตอนนี้รอเบอร์โทรครับ (ได้รับ{$inputLabel}มาครับ)\n\n• พิมพ์เบอร์โทร 10 หลัก\n• เช่น 0812345678",
            'seller_otp' => "🔑 ตอนนี้รอรหัส OTP ครับ\n\n• พิมพ์รหัส 6 หลักที่ได้รับทาง SMS\n• พิมพ์ \"ส่งใหม่\" ถ้าไม่ได้รับ",
            'listing_photos' => "📸 ตอนนี้รอรูปสินค้าครับ (ได้รับ{$inputLabel}มาครับ)\n\n• ส่ง \"รูปภาพ\" มาให้พี่ตลาดครับ\n• พิมพ์ \"เสร็จ\" เมื่อส่งรูปครบ",
            'listing_details' => "📝 ตอนนี้รอข้อมูลสินค้าครับ (ได้รับ{$inputLabel}มาครับ)\n\n• พิมพ์ชื่อสินค้า ราคา หน่วย\n• เช่น \"ผักบุ้ง 25 บาท/กำ\"",
            'listing_location' => "📍 ตอนนี้รอพิกัดร้านครับ\n\n• กดปุ่ม \"+\" ด้านล่าง → \"ส่งตำแหน่ง\"\n• หรือพิมพ์ \"ข้าม\" ใช้พิกัดเดิม",
            'listing_review' => "ได้รับ{$inputLabel}ครับ แต่ตอนนี้รอยืนยันการลงขายครับ",
            'order_quantity' => "ได้รับ{$inputLabel}ครับ แต่ตอนนี้รอจำนวนสินค้าครับ\n\nเช่น \"3 กก. นัดรับ\" หรือ \"2 ถุง ส่งให้\"",
            'order_review' => "ได้รับ{$inputLabel}ครับ แต่ตอนนี้รอยืนยันคำสั่งซื้อครับ"
                .($inputType === 'location' ? "\n\nใบนี้เป็นแบบนัดรับเอง ถ้าต้องการให้ส่ง กด \"แก้ไข\" แล้วพิมพ์จำนวนพร้อมคำว่า \"ส่ง\"" : ''),
            'order_tracking' => "ได้รับ{$inputLabel}ครับ แต่ตอนนี้กำลังติดตามออเดอร์ครับ\n\nพิมพ์ \"สถานะ\" เพื่อเช็คสถานะล่าสุด",
            'search_location' => "ได้รับ{$inputLabel}ครับ แต่ตอนนี้รอตำแหน่งครับ\n\n• กดปุ่ม \"+\" ด้านล่าง → \"ส่งตำแหน่ง\"\nเพื่อค้นหาสินค้าใกล้ตัวครับ",
            'search_browsing' => "ได้รับ{$inputLabel}ครับ แต่ตอนนี้กำลังดูรายการสินค้าครับ\n\nพิมพ์ชื่อสินค้าเพื่อค้นหา หรือส่งตำแหน่งมาใหม่ครับ",
            'rider_register' => "ได้รับ{$inputLabel}ครับ แต่ตอนนี้รอเลือกประเภทไรเดอร์ครับ\n\nพิมพ์ 1 (ส่งของ), 2 (บริการ) หรือ 3 (ทั้งสอง) ครับ",
            'rider_category' => "ได้รับ{$inputLabel}ครับ แต่ตอนนี้รอเลือกหมวดหมู่งานครับ\n\nพิมพ์ 1 (ตลาดไทยพร้อม), 2 (อาหาร), 3 (เอกสาร) หรือ 4 (ทั่วไป) ครับ",
            default => 'ขอโทษครับ พี่ตลาดไม่เข้าใจครับ 🤔',
        };

        // รูปที่ส่งมาระหว่างสั่งซื้อมักเป็นสลิป — บอกที่ที่ส่งได้จริง ไม่งั้นลูกค้าเข้าใจว่าส่งสลิปให้แล้ว
        if ($inputType === 'image' && str_starts_with((string) $state, 'order_')) {
            $guidance .= "\n\nถ้าเป็นสลิปเติมเงิน แนบในแชทนี้ไม่ได้ครับ ส่งที่หน้าเติมเงินแทน".$this->walletTopupLinkLine();
        }

        // ปุ่มของใบสรุปต้องมีรหัสใบเดียวกับการ์ด
        $review = '&r='.urlencode((string) ($conversation->getFlowContext('order')['review_token'] ?? ''));

        // Quick replies ตาม state เพื่อช่วยนำทาง (ปุ่ม "ยกเลิก" ส่งเป็นข้อความ = ยกเลิกขั้นตอนจริง ไม่ใช่แค่เปิดเมนู)
        $quickReplies = match ($state) {
            'listing_review' => [
                ['label' => '✅ ยืนยัน', 'postback' => 'action=confirm_listing', 'display_text' => 'ยืนยัน'],
                ['label' => '✏️ แก้ไข', 'postback' => 'action=edit_listing', 'display_text' => 'แก้ไข'],
                ['label' => '❌ ยกเลิก', 'text' => 'ยกเลิก'],
            ],
            'order_review' => [
                ['label' => '✅ ยืนยัน', 'postback' => 'action=confirm_order'.$review, 'display_text' => 'ยืนยัน'],
                ['label' => '✏️ แก้ไข', 'postback' => 'action=edit_order', 'display_text' => 'แก้ไข'],
                ['label' => '❌ ยกเลิก', 'postback' => 'action=cancel_order'.$review, 'display_text' => 'ยกเลิก'],
            ],
            'order_tracking' => [
                ['label' => '📦 เช็คสถานะ', 'postback' => 'action=track_order', 'display_text' => 'สถานะ'],
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
            'search_browsing' => [
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
            'search_location' => [
                ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
            ],
            'rider_register' => [
                ['label' => '🚚 ส่งของ', 'postback' => 'action=menu&choice=rider_type_delivery', 'display_text' => '1'],
                ['label' => '🔧 บริการ', 'postback' => 'action=menu&choice=rider_type_service', 'display_text' => '2'],
                ['label' => '🚚🔧 ทั้งสอง', 'postback' => 'action=menu&choice=rider_type_both', 'display_text' => '3'],
                ['label' => '❌ ยกเลิก', 'text' => 'ยกเลิก'],
            ],
            'rider_category' => [
                ['label' => '🥬 ตลาดไทยพร้อม', 'postback' => 'action=menu&choice=rider_cat_fresh', 'display_text' => '1'],
                ['label' => '🍜 อาหาร', 'postback' => 'action=menu&choice=rider_cat_food', 'display_text' => '2'],
                ['label' => '📄 เอกสาร', 'postback' => 'action=menu&choice=rider_cat_doc', 'display_text' => '3'],
                ['label' => '📦 ทั่วไป', 'postback' => 'action=menu&choice=rider_cat_all', 'display_text' => '4'],
            ],
            default => [
                ['label' => '❌ ยกเลิก', 'text' => 'ยกเลิก'],
            ],
        };

        $result = '';
        if ($progress) {
            $result .= "{$progress}\n\n";
        }
        $result .= $guidance;

        return [
            'text' => $result,
            'quick_replies' => $quickReplies,
        ];
    }

    /**
     * Parse จำนวนและวิธีรับจากข้อความ
     */
    protected function parseOrderQuantityFromText(string $message, array $orderCtx): ?array
    {
        // ลอง parse ด้วย regex ก่อน (เร็วกว่า AI)
        $quantity = null;
        // ไม่ได้บอกวิธีรับ = ใช้ที่เลือกไว้แล้ว (เช่นส่งตำแหน่งจัดส่งมาก่อน แล้วตอบแค่จำนวน)
        $deliveryType = null;

        // หาตัวเลข
        if (preg_match('/(\d+)/', $message, $matches)) {
            $quantity = (int) $matches[1];
        }

        // หาวิธีรับ
        $msg = mb_strtolower($message);
        if (str_contains($msg, 'ส่ง') || str_contains($msg, 'rider') || str_contains($msg, 'จัดส่ง') || str_contains($msg, 'delivery')) {
            $deliveryType = 'rider';
        } elseif (str_contains($msg, 'รับ') || str_contains($msg, 'นัด') || str_contains($msg, 'pickup') || str_contains($msg, 'ไปรับ')) {
            $deliveryType = 'pickup';
        }

        if ($quantity && $quantity > 0) {
            return [
                'quantity' => $quantity,
                'delivery_type' => $deliveryType ?? $orderCtx['delivery_type'] ?? 'pickup',
            ];
        }

        return null;
    }

    /**
     * จัดการ referral token
     */
    protected function handleReferralToken(string $lineUserId, string $token, FreshMarketConversation $conversation): array
    {
        $user = $conversation->user_id
            ? User::find($conversation->user_id)
            : User::where('line_user_id', $lineUserId)->first();

        // ลิงก์ใช้ซ้ำได้ — แต่ละคนได้แถวแนะนำของตัวเอง (ห้ามแนะนำตัวเอง / ถูกแนะนำได้ครั้งเดียว)
        $referral = FreshMarketReferral::claim($token, $lineUserId, $user);

        if (! $referral) {
            return ['text' => 'ลิงก์แนะนำนี้หมดอายุหรือไม่ถูกต้องครับ'];
        }

        $referrerSeller = $referral->referrerSeller;
        $referrerName = $referrerSeller?->shop_name ?? 'เพื่อน';

        return [
            'text' => "🎉 ยินดีต้อนรับครับ!\n\nคุณได้รับคำแนะนำจาก \"{$referrerName}\"\n\n".MaleVoice::guard((string) $this->settings->welcome_message),
        ];
    }

    /**
     * สร้างบริบทสำหรับ AI
     */
    protected function buildContext(FreshMarketConversation $conversation): array
    {
        $context = [
            'role' => $conversation->role,
            'conversation_state' => $conversation->conversation_state,
            'state_step' => $conversation->state_step,
            'state_total_steps' => $conversation->state_total_steps,
        ];

        // เพิ่ม flow context (เช็ค data access)
        if ($conversation->isInListingFlow()) {
            $context['listing_data'] = $conversation->getFlowContext('listing');
        }
        if ($conversation->isInOrderFlow() && ($this->settings->ai_can_access_orders ?? false)) {
            $context['order_data'] = $conversation->getFlowContext('order');
        }

        // สินค้าใกล้ตัว (เช็ค data access + cache 5 นาที)
        if ($conversation->last_search_latitude && ($this->settings->ai_can_access_listings ?? true)) {
            try {
                $lat = round((float) $conversation->last_search_latitude, 3);
                $lng = round((float) $conversation->last_search_longitude, 3);
                $cacheKey = "fm:nearby:{$lat}:{$lng}";

                $listingText = cache()->remember($cacheKey, 300, function () use ($lat, $lng) {
                    $listings = $this->marketService->searchListings($lat, $lng, 5);
                    if ($listings->isEmpty()) {
                        return null;
                    }

                    return $listings->take(5)->map(function ($l) {
                        $text = "- {$l->title}";
                        if ($this->settings->ai_can_access_pricing ?? true) {
                            $text .= " ฿{$l->price}/{$l->unit}";
                        }
                        $text .= " ({$l->distance_km}กม.)";

                        return $text;
                    })->implode("\n");
                });

                if ($listingText) {
                    $context['nearby_listings'] = $listingText;
                }
            } catch (\Exception $e) {
                // ไม่ต้อง error ถ้าหาสินค้าไม่ได้
            }
        }

        return $context;
    }

    /**
     * ส่งข้อความกลับทาง LINE
     */
    protected function sendReply(string $replyToken, array $result): void
    {
        try {
            $messages = [];
            $lastIndex = -1;

            if (! empty($result['text'])) {
                $messages[] = ['type' => 'text', 'text' => mb_substr($result['text'], 0, 5000)];
                $lastIndex = count($messages) - 1;
            }

            if (! empty($result['flex'])) {
                $messages[] = [
                    'type' => 'flex',
                    'altText' => $result['flex_alt_text'] ?? 'ตลาดไทยพร้อม',
                    'contents' => $result['flex'],
                ];
                $lastIndex = count($messages) - 1;
            }

            // Quick Reply ติดกับ message สุดท้าย (LINE API requirement)
            if (! empty($result['quick_replies']) && $lastIndex >= 0) {
                $quickItems = $this->buildQuickReplyItems($result['quick_replies']);
                if (! empty($quickItems)) {
                    $messages[$lastIndex]['quickReply'] = ['items' => $quickItems];
                }
            }

            if (empty($messages)) {
                return;
            }

            if ($this->lineService->replyMessage($replyToken, $messages)) {
                return;
            }

            // replyMessage คืน false (ไม่ throw) เมื่อส่งไม่สำเร็จ — เดิมไม่ได้ดูค่าที่คืนมา ลูกค้าจึงไม่ได้อะไรเลย
            // reply ฟรีไม่จำกัด จึงลองซ้ำได้ (ไม่ใช้ push ที่มีโควตา) ตามกฎ LINE_MESSAGING_RULES:
            //   - โทเคนตาย (Invalid reply token) → ส่งซ้ำไม่ได้ จบ
            //   - 400 อื่น = ข้อความผิดรูปแบบ (ปุ่ม/flex) → ส่งใหม่เป็นข้อความล้วน
            //   - 5xx / ต่อ LINE ไม่ติด → ส่งชุดเดิมอีกครั้ง
            $error = (string) $this->lineService->getLastError();
            if (str_contains($error, 'Invalid reply token')) {
                return;
            }

            if (str_contains($error, 'HTTP 400')) {
                $hadExtras = count($messages) > 1 || isset($messages[0]['quickReply']) || ($messages[0]['type'] ?? '') !== 'text';
                if ($hadExtras && ! empty($result['text'])) {
                    Log::warning('FreshMarket sendReply: LINE ปฏิเสธข้อความ → ส่งใหม่เป็นข้อความล้วน', [
                        'error' => mb_substr($error, 0, 200),
                    ]);
                    $this->lineService->replyMessage($replyToken, [
                        ['type' => 'text', 'text' => mb_substr($result['plain_text'] ?? $result['text'], 0, 5000)],
                    ]);
                }

                return;
            }

            if (str_contains($error, 'HTTP 5') || str_contains($error, 'ไม่สามารถเชื่อมต่อ')) {
                $this->lineService->replyMessage($replyToken, $messages);
            }
        } catch (\Throwable $e) {
            Log::error('FreshMarket sendReply error', ['error' => $e->getMessage()]);
            // Fallback: ส่ง text ธรรมดาไม่มีปุ่ม
            try {
                $fallbackText = $result['text'] ?? 'ขอโทษครับ เกิดข้อผิดพลาด กรุณาลองใหม่นะครับ 🙏';
                $this->lineService->replyMessage($replyToken, [
                    ['type' => 'text', 'text' => mb_substr($fallbackText, 0, 5000)],
                ]);
            } catch (\Throwable $e2) {
                Log::error('FreshMarket sendReply fallback error', ['error' => $e2->getMessage()]);
            }
        }
    }

    /**
     * สร้าง Quick Reply items จาก array (รองรับ text, postback, message)
     */
    protected function buildQuickReplyItems(array $quickReplies): array
    {
        $items = [];

        foreach ($quickReplies as $reply) {
            // ปุ่มป้ายว่าง = LINE ตอบ 400 ทั้งข้อความ (ลูกค้าไม่ได้อะไรเลย) → ข้ามปุ่มนั้นไป
            $labelCheck = is_string($reply) ? $reply : ($reply['label'] ?? $reply['text'] ?? '');
            if (! is_string($labelCheck) || trim($labelCheck) === '') {
                continue;
            }

            if (is_string($reply)) {
                // Simple text button
                $items[] = [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => mb_substr($reply, 0, 20),
                        'text' => $reply,
                    ],
                ];
            } elseif (! empty($reply['location'])) {
                // ปุ่มเปิดแผนที่ส่งตำแหน่งของ LINE
                $items[] = [
                    'type' => 'action',
                    'action' => ['type' => 'location', 'label' => mb_substr($reply['label'], 0, 20)],
                ];
            } elseif (isset($reply['postback'])) {
                // Postback button — routing ชัดเจน ไม่ต้อง text matching
                $items[] = [
                    'type' => 'action',
                    'action' => [
                        'type' => 'postback',
                        'label' => mb_substr($reply['label'], 0, 20),
                        'data' => $reply['postback'],
                        'displayText' => $reply['display_text'] ?? $reply['label'],
                    ],
                ];
            } else {
                // Message button with label/text
                $label = $reply['label'] ?? $reply['text'] ?? '';
                $items[] = [
                    'type' => 'action',
                    'action' => [
                        'type' => 'message',
                        'label' => mb_substr($label, 0, 20),
                        'text' => $reply['text'] ?? $label,
                    ],
                ];
            }
        }

        // LINE API: สูงสุด 13 Quick Reply items
        return array_slice($items, 0, 13);
    }
}
