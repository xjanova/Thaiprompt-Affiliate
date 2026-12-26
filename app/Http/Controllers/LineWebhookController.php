<?php

namespace App\Http\Controllers;

use App\Models\AiBotProfile;
use App\Models\LineOaSetting;
use App\Models\LineRegistrationSession;
use App\Models\MlmProspect;
use App\Models\User;
use App\Services\AI\ConversationManager;
use App\Services\LineHybridBotService;
use App\Services\LineKycService;
use App\Services\LineService;

use App\Services\LineVoiceMessageService;
use App\Services\MlmProspectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class LineWebhookController extends Controller
{
    /**
     * Handle LINE webhook events
     *
     * รองรับ LINE webhook verification และ event handling
     * - LINE จะส่ง verify request โดยมี events เป็น array ว่าง
     * - ต้อง return 200 OK เพื่อให้ LINE verify สำเร็จ
     */
    public function handle(Request $request)
    {
        // ดึง request info สำหรับ logging
        $signature = $request->header('X-Line-Signature');
        $body = $request->getContent();
        $events = $request->input('events', []);

        Log::info('LINE webhook received', [
            'has_signature' => ! empty($signature),
            'body_length' => strlen($body),
            'events_count' => count($events),
            'ip' => $request->ip(),
        ]);

        // ✅ กรณี LINE Verify Webhook (events ว่าง)
        // LINE ส่ง POST request เปล่าๆ เพื่อ verify webhook URL
        // ต้อง return 200 OK เพื่อให้ verify ผ่าน
        if (empty($events)) {
            Log::info('LINE webhook verification request - returning 200 OK');

            return response()->json(['status' => 'ok']);
        }

        // ตรวจสอบ settings
        $settings = LineOaSetting::getActive();

        if (! $settings) {
            Log::warning('LINE webhook received but settings not configured');

            return response()->json(['status' => 'error', 'message' => 'Settings not configured'], 400);
        }

        // ✅ Handle null signature - return 403 with logging
        if (empty($signature)) {
            Log::warning('LINE webhook missing X-Line-Signature header', [
                'ip' => $request->ip(),
                'events_count' => count($events),
            ]);

            return response()->json(['status' => 'error', 'message' => 'Missing signature'], 403);
        }

        // ✅ Handle null/empty channel_secret
        if (empty($settings->channel_secret)) {
            Log::error('LINE webhook channel_secret not configured in settings');

            return response()->json(['status' => 'error', 'message' => 'Channel secret not configured'], 500);
        }

        // Verify webhook signature
        if (! $this->verifySignature($signature, $body, $settings->channel_secret)) {
            Log::warning('LINE webhook signature verification failed', [
                'ip' => $request->ip(),
                'signature_received' => substr($signature, 0, 20).'...',
            ]);

            return response()->json(['status' => 'error', 'message' => 'Invalid signature'], 403);
        }

        // ประมวลผล events
        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            // LINE ส่ง event เดิมซ้ำได้ (redelivery เมื่อเราตอบช้า/ตอบไม่ทัน) → ถ้าประมวลผลซ้ำ
            // ลูกค้าได้คำตอบสองรอบและเสียค่า AI สองเท่า จึงจำ webhookEventId ไว้ช่วงสั้นๆ
            $eventId = $event['webhookEventId'] ?? null;
            if (is_string($eventId) && $eventId !== '' && $this->alreadyHandled($eventId)) {
                Log::info('LINE webhook: ข้าม event ที่เคยประมวลผลแล้ว', ['webhook_event_id' => $eventId]);

                continue;
            }

            // event หนึ่งพัง ต้องไม่ทำให้ event อื่นในชุดเดียวกันหาย และต้องตอบ 200 เสมอ
            // (ตอบ 500 แล้ว LINE จะส่งทั้งชุดมาใหม่ → event ที่ตอบไปแล้วถูกตอบซ้ำ)
            try {
                $this->handleEvent($event, $settings);
            } catch (\Throwable $e) {
                Log::error('LINE webhook: ประมวลผล event ไม่สำเร็จ', [
                    'type' => $event['type'] ?? null,
                    'webhook_event_id' => $eventId,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile().':'.$e->getLine(),
                ]);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * event นี้เคยประมวลผลไปแล้วหรือยัง (จำไว้ 10 นาที)
     *
     * cache มีปัญหา = ถือว่ายังไม่เคย — ยอมตอบซ้ำดีกว่าไม่ตอบลูกค้าเลย
     */
    private function alreadyHandled(string $eventId): bool
    {
        try {
            return ! Cache::add('line_webhook_event:'.$eventId, 1, now()->addMinutes(10));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Verify LINE webhook signature
     */
    private function verifySignature(string $signature, string $body, string $channelSecret): bool
    {
        $hash = hash_hmac('sha256', $body, $channelSecret, true);
        $calculatedSignature = base64_encode($hash);

        return hash_equals($calculatedSignature, $signature);
    }

    /**
     * Handle individual LINE event
     */
    private function handleEvent(array $event, LineOaSetting $settings): void
    {
        $type = $event['type'] ?? null;

        switch ($type) {
            case 'message':
                $this->handleMessageEvent($event, $settings);
                break;

            case 'follow':
                $this->handleFollowEvent($event, $settings);
                break;

            case 'unfollow':
                $this->handleUnfollowEvent($event);
                break;

            default:
                Log::info('Unhandled LINE event type', ['type' => $type]);
        }
    }

    /**
     * Handle message event
     *
     * รองรับการรับข้อความทั้ง text, image, และ audio
     * - Text: commands (KYC, info, reset) และ AI chat
     * - Image: KYC verification (ID card และ Selfie)
     * - Audio: Speech-to-Text แล้วส่งต่อไปยัง AI Bot
     */
    private function handleMessageEvent(array $event, LineOaSetting $settings): void
    {
        $lineUserId = $event['source']['userId'] ?? null;
        $message = $event['message'] ?? [];
        $messageType = $message['type'] ?? null;
        $messageText = $message['text'] ?? null;
        $messageId = $message['id'] ?? null;
        // replyToken = ตอบกลับได้ฟรีไม่จำกัด (push มีโควตารายเดือน) → ส่งต่อให้ทุกเส้นทางที่ตอบลูกค้า
        $replyToken = is_string($event['replyToken'] ?? null) ? $event['replyToken'] : null;

        if (! $lineUserId) {
            return;
        }

        // ไม่เก็บเนื้อหาที่ลูกค้าพิมพ์ลง log (ข้อมูลส่วนตัว) — เก็บแค่ความยาวพอใช้ไล่ปัญหา
        Log::info('LINE message received', [
            'line_user_id' => $lineUserId,
            'type' => $messageType,
            'message_length' => is_string($messageText) ? mb_strlen($messageText) : 0,
        ]);

        // Find user by LINE user ID
        $user = User::where('line_user_id', $lineUserId)->first();

        // ✅ Handle IMAGE messages for KYC
        if ($messageType === 'image') {
            $this->handleKycImageMessage($messageId, $lineUserId, $user);

            return;
        }

        // ✅ Handle AUDIO/VOICE messages
        if ($messageType === 'audio') {
            $this->handleVoiceMessage($messageId, $lineUserId, $user, $replyToken);

            return;
        }

        // ⚠️ Only text messages from here on
        if ($messageType !== 'text' || ! is_string($messageText) || trim($messageText) === '') {
            Log::info('Unhandled message type', ['type' => $messageType]);

            return;
        }

        // Step 1: Check if user is in signup process
        $prospectService = app(MlmProspectService::class);
        $prospect = $prospectService->getProspectByLineUserId($lineUserId);

        if ($prospect && in_array($prospect->status, ['pending', 'in_progress'])) {
            // ระบบ LINE Signup Flow เดิมถูกลบแล้ว → แจ้งให้สมัครผ่านหน้าเว็บ
            $lineService = app(LineService::class);
            $lineService->sendTextsReplyFirst(
                $lineUserId,
                $replyToken,
                ["📝 กรุณาสมัครสมาชิกผ่านหน้าเว็บไซต์ค่ะ\n\n🔗 ".url('/register')]
            );

            return;
        }

        // Step 1.5: Check if user wants to signup (without invitation link)
        if (! $user && $this->isSignupRequest($messageText)) {
            // ระบบ LINE Signup Flow เดิมถูกลบแล้ว → แจ้งให้สมัครผ่านหน้าเว็บ
            $lineService = app(LineService::class);
            $lineService->sendTextsReplyFirst(
                $lineUserId,
                $replyToken,
                ["📝 สมัครสมาชิกได้ง่ายๆ ผ่านหน้าเว็บไซต์ค่ะ\n\n🔗 ".url('/register')."\n\nหรือกด Login with LINE ได้เลย!"]
            );

            return;
        }

        // Step 2: Use Hybrid Bot (Keyword matching + AI fallback)
        $hybridBot = app(LineHybridBotService::class);
        // 🩹 (2026-12-16) ใช้เฉพาะบอทของระบบหลัก (แอดมิน/ที่ตั้งใน config) ไม่หยิบบอทของสมาชิก
        $aiBot = AiBotProfile::mainLineOaBot();

        $result = $hybridBot->processMessage($lineUserId, $messageText, $user, $aiBot, $replyToken);

        Log::info('Hybrid Bot processed message', [
            'line_user_id' => $lineUserId,
            'result' => $result,
        ]);
    }

    /**
     * ข้อความนี้คือ "ขอสมัครสมาชิก" หรือไม่ (ใช้กับคนที่ยังไม่เป็นสมาชิก)
     *
     * เดิมแค่มีคำว่า "สมัคร" / "เริ่ม" / "start" อยู่ตรงไหนของข้อความก็ตอบลิงก์สมัครทันที
     * → คนที่ยังไม่เป็นสมาชิกถามอะไรยาวๆ ("สมัครแล้วได้อะไรบ้าง ต้องเริ่มยังไง") ไม่เคยได้คำตอบ ได้แต่ลิงก์
     *
     * กติกาใหม่:
     * - "เริ่ม" / "เริ่มต้น" / "start" ต้องพิมพ์มาแค่คำนั้น
     * - "สมัคร..." / "register" / "signup" นับเฉพาะข้อความสั้น (ไม่เกิน 25 ตัวอักษร) เช่น "อยากสมัครสมาชิก", "สมัครยังไง"
     * - ข้อความยาวกว่านั้นปล่อยให้ AI ตอบคำถาม (AI รู้ลิงก์สมัครจากกติกาที่ระบบแนบให้)
     */
    private function isSignupRequest(string $messageText): bool
    {
        $text = mb_strtolower(trim($messageText));
        $bare = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{M}\p{N}]+$/u', '', $text);
        $bare = is_string($bare) ? $bare : $text;

        if (in_array($bare, ['เริ่ม', 'เริ่มต้น', 'start'], true)) {
            return true;
        }

        if (mb_strlen($bare) > 25) {
            return false;
        }

        foreach (['สมัคร', 'register', 'signup', 'sign up'] as $keyword) {
            if (str_contains($bare, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Handle AI Bot chat (New version with ConversationManager)
     */
    private function handleAiBotChat(
        string $lineUserId,
        string $messageText,
        ?User $user,
        AiBotProfile $bot
    ): void {
        try {
            // Create Conversation Manager
            $manager = new ConversationManager($bot);

            // Find or create conversation
            $conversation = $manager->findOrCreateConversation($user, $lineUserId);

            // Send message to AI and get response
            $result = $manager->sendMessage($conversation, $messageText);

            if ($result['success']) {
                // Send AI response to LINE
                $lineService = app(LineService::class);
                $lineService->sendPushMessage($lineUserId, $result['message']);

                Log::info('AI response sent to LINE', [
                    'line_user_id' => $lineUserId,
                    'bot_id' => $bot->id,
                    'tokens_used' => $result['tokens_used'],
                ]);
            } else {
                // Error occurred
                throw new \Exception($result['error']);
            }

        } catch (\Exception $e) {
            Log::error('AI Bot chat error', [
                'error' => $e->getMessage(),
                'line_user_id' => $lineUserId,
                'bot_id' => $bot->id,
            ]);

            // Send fallback message
            $lineService = app(LineService::class);
            $lineService->sendPushMessage(
                $lineUserId,
                'ขออภัยค่ะ ขณะนี้ระบบ AI ประสบปัญหาชั่วคราว กรุณาลองใหม่อีกครั้งในภายหลัง 🙏'
            );
        }
    }

    /**
     * Handle follow event (user adds bot as friend)
     *
     * เมื่อผู้ใช้เพิ่มเพื่อน LINE OA:
     * 1. ตรวจสอบว่ามี LineRegistrationSession ที่รออยู่หรือไม่
     * 2. ถ้ามี → อัพเดทสถานะเป็น followed
     * 3. ส่งข้อความต้อนรับ
     * 4. แนะนำให้ดาวน์โหลดแอพ TP UltraAPP
     */
    private function handleFollowEvent(array $event, LineOaSetting $settings): void
    {
        $lineUserId = $event['source']['userId'] ?? null;
        $replyToken = is_string($event['replyToken'] ?? null) ? $event['replyToken'] : null;

        if (! $lineUserId) {
            return;
        }

        Log::info('LINE follow event', ['line_user_id' => $lineUserId]);

        $lineService = app(LineService::class);

        // ✅ อัพเดท LineRegistrationSession (ถ้ามี)
        // สำหรับหน้าเว็บที่กำลัง polling อยู่
        $this->updateRegistrationSessionOnFollow($lineUserId);

        // Check if user exists
        $user = User::where('line_user_id', $lineUserId)->first();

        // ข้อมูลแอพสำหรับแนะนำ
        $appDownloadMessage = $this->getAppDownloadMessage();

        if ($user) {
            // Existing user followed again
            $welcomeMessage = "ยินดีต้อนรับกลับมา {$user->name}! 🎉\n\n";
            $welcomeMessage .= "📱 เปิดแอพ TP UltraAPP เพื่อประสบการณ์ที่ดีกว่า:\n";
            $welcomeMessage .= "thaiprompt://\n\n";
            $welcomeMessage .= $appDownloadMessage;

            // follow event มี replyToken → ตอบด้วย reply (ฟรี) ก่อน ไม่ได้จึง push
            $lineService->sendTextsReplyFirst($lineUserId, $replyToken, [$welcomeMessage]);
        } else {
            // New follower - ส่ง welcome message ตามด้วยแนะนำแอพ (ยังเป็น 2 ข้อความแยกเหมือนเดิม)
            $appMessage = "📱 ดาวน์โหลดแอพ TP UltraAPP\n";
            $appMessage .= "เพื่อประสบการณ์การใช้งานที่ดีที่สุด!\n\n";
            $appMessage .= $appDownloadMessage;

            // เดิม push 2 ครั้ง = กินโควตา 2 ข้อความต่อผู้ติดตามใหม่ 1 คน → รวมเป็น reply ครั้งเดียว (ฟรี)
            $lineService->sendTextsReplyFirst(
                $lineUserId,
                $replyToken,
                [$settings->welcome_message, $appMessage]
            );
        }
    }

    /**
     * สร้างข้อความแนะนำดาวน์โหลดแอพ
     */
    private function getAppDownloadMessage(): string
    {
        // ดึง URL จาก config หรือใช้ค่า default
        $iosUrl = config('app.ios_app_url', 'https://apps.apple.com/app/tp-ultraapp/id0000000000');
        $androidUrl = config('app.android_app_url', 'https://play.google.com/store/apps/details?id=com.thaiprompt.affiliate');
        $webUrl = config('app.url', 'https://thaiprompt.com');

        $message = "🍎 iOS (App Store):\n{$iosUrl}\n\n";
        $message .= "🤖 Android (Play Store):\n{$androidUrl}\n\n";
        $message .= "🌐 หรือใช้งานผ่านเว็บ:\n{$webUrl}";

        return $message;
    }

    /**
     * อัพเดท LineRegistrationSession เมื่อผู้ใช้ follow LINE OA
     *
     * 🔐 (2026-12-16) ผูกเฉพาะ session ที่รู้อยู่แล้วว่าเป็นของ LINE User คนนี้
     * เดิมถ้าไม่เจอ จะหยิบ session pending ล่าสุด "ของใครก็ได้" ที่ยังไม่มี line_user_id มาผูก
     * → คนที่กดเพิ่มเพื่อน OA (จากที่ไหนก็ได้) ถูกผูกกับหน้าสมัครของคนอื่นที่เปิดค้างไว้
     *   ผู้แนะนำผิดคน และหน้าของอีกคนขึ้นว่า "เพิ่มเพื่อนแล้ว" ทั้งที่เขายังไม่ได้ทำ
     * follow event ไม่มีข้อมูลอะไรบอกได้ว่ามาจากหน้าสมัครไหน จึงห้ามเดา
     * (การสมัครจริงให้ไปทางปุ่ม "สมัครด้วย LINE" ที่ส่งรหัสผู้แนะนำไปกับ LINE Login แทน)
     */
    private function updateRegistrationSessionOnFollow(string $lineUserId): void
    {
        try {
            // ตรวจสอบว่า table มีอยู่หรือไม่
            if (! \Illuminate\Support\Facades\Schema::hasTable('line_registration_sessions')) {
                return;
            }

            // หาเฉพาะ session ที่ผูกกับ LINE User ID นี้ไว้แล้วเท่านั้น
            $session = LineRegistrationSession::where('line_user_id', $lineUserId)
                ->where('status', LineRegistrationSession::STATUS_PENDING)
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->orderBy('created_at', 'desc')
                ->first();

            if ($session) {
                // อัพเดทสถานะเป็น followed
                $session->markAsFollowed($lineUserId);

                Log::info('LineRegistrationSession updated to followed', [
                    'session_id' => $session->id,
                    'session_token' => $session->session_token,
                    'line_user_id' => $lineUserId,
                ]);
            }
        } catch (\Exception $e) {
            Log::warning('Failed to update LineRegistrationSession on follow', [
                'line_user_id' => $lineUserId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Handle unfollow event (user removes bot)
     */
    private function handleUnfollowEvent(array $event): void
    {
        $lineUserId = $event['source']['userId'] ?? null;

        if (! $lineUserId) {
            return;
        }

        Log::info('LINE unfollow event', ['line_user_id' => $lineUserId]);

        // Optionally mark user as unfollowed
        // User::where('line_user_id', $lineUserId)->update(['line_verified' => false]);
    }

    /**
     * Handle KYC image message from LINE
     *
     * รองรับการรับรูปภาพจาก LINE สำหรับการยืนยันตัวตน (KYC)
     * - รูปภาพแรก: บัตรประชาชน (ID Card)
     * - รูปภาพที่สอง: รูปถ่ายตัวเอง (Selfie)
     *
     * ระบบจะตรวจสอบสถานะ KYC ของผู้ใช้เพื่อกำหนดว่ารูปที่ส่งมาคือประเภทใด
     *
     * @param  string  $messageId  LINE Message ID ของรูปภาพ
     * @param  string  $lineUserId  LINE User ID
     * @param  User|null  $user  User model
     */
    private function handleKycImageMessage(string $messageId, string $lineUserId, ?User $user): void
    {
        $lineService = app(LineService::class);

        // 1. ตรวจสอบว่าผู้ใช้ลงทะเบียนแล้วหรือยัง
        if (! $user) {
            $lineService->sendPushMessage(
                $lineUserId,
                "❌ คุณยังไม่ได้ลงทะเบียนในระบบ\n\n".
                "กรุณาสมัครสมาชิกที่เว็บไซต์ของเราก่อน\n".
                'แล้วจึงสามารถทำ KYC ได้'
            );

            return;
        }

        // 2. ตรวจสอบสถานะ KYC เพื่อกำหนดประเภทรูปภาพ
        $kycService = app(LineKycService::class);
        $kyc = \App\Models\KycVerification::where('user_id', $user->id)->first();

        // กำหนดประเภทรูปภาพ
        $imageType = 'id_card'; // default: บัตรประชาชน

        if ($kyc && $kyc->id_card_image) {
            // ถ้ามีรูปบัตรแล้ว แสดงว่ารูปนี้คือ Selfie
            $imageType = 'selfie';
        }

        // 3. แจ้งผู้ใช้ว่ากำลังประมวลผล
        $lineService->sendPushMessage(
            $lineUserId,
            "⏳ กำลังประมวลผลรูปภาพของคุณ...\n\nโปรดรอสักครู่"
        );

        // 4. ประมวลผลรูปภาพ
        $result = $kycService->processImageFromLine(
            $messageId,
            $lineUserId,
            $user,
            $imageType
        );

        // 5. บันทึก log ผลลัพธ์
        Log::info('LINE KYC: Image processed', [
            'user_id' => $user->id,
            'line_user_id' => $lineUserId,
            'image_type' => $imageType,
            'success' => $result['success'],
        ]);

        // ข้อความ response ถูกส่งโดย LineKycService แล้ว
        // ไม่ต้องส่งซ้ำที่นี่
    }

    /**
     * จัดการ Voice Message
     *
     * ขั้นตอน:
     * 1. Download voice message จาก LINE
     * 2. แปลง voice เป็น text ด้วย Speech-to-Text
     * 3. ส่งต่อไปยัง Hybrid Bot (เหมือน text message)
     * 4. ตอบกลับผู้ใช้
     */
    private function handleVoiceMessage(string $messageId, string $lineUserId, ?User $user, ?string $replyToken = null): void
    {
        Log::info('🎤 Processing voice message', [
            'message_id' => $messageId,
            'line_user_id' => $lineUserId,
        ]);

        $lineService = app(LineService::class);
        $voiceService = app(LineVoiceMessageService::class);

        try {
            // ระหว่างแปลงเสียงให้ลูกค้าเห็น "กำลังพิมพ์..." (ฟรี ไม่กินโควตา ไม่กิน replyToken)
            // เดิม push "กำลังฟัง..." 1 ข้อความ + "คุณพูดว่า..." อีก 1 + คำตอบอีก 1 = 3 push ต่อข้อความเสียง 1 ครั้ง
            if ($replyToken !== null) {
                $lineService->showLoadingAnimation($lineUserId, 40);
            } else {
                $lineService->sendPushMessage(
                    $lineUserId,
                    '🎤 กำลังฟังและแปลงเสียงของคุณ... กรุณารอสักครู่ค่ะ'
                );
            }

            // Step 1: Process voice message (download + speech-to-text)
            $result = $voiceService->processVoiceMessage($messageId, 'th-TH');

            if (! $result['success']) {
                // แปลงไม่สำเร็จ
                // เดิมใช้ '\n' ในเครื่องหมายคำพูดเดี่ยว (ลูกค้าเห็นตัวอักษร \n) และส่งข้อความ error ภายในระบบให้ลูกค้าตรงๆ
                $errorMsg = "😔 ขออภัยค่ะ ไม่สามารถแปลงเสียงเป็นข้อความได้\n\n";

                if (str_contains((string) ($result['error'] ?? ''), 'not configured')) {
                    $errorMsg .= "ระบบยังไม่ได้ตั้งค่า Speech-to-Text\nรบกวนพิมพ์เป็นข้อความแทนนะคะ";
                } else {
                    $errorMsg .= 'รบกวนลองส่งใหม่ หรือพิมพ์เป็นข้อความแทนนะคะ';
                }

                $lineService->sendTextsReplyFirst($lineUserId, $replyToken, [$errorMsg]);

                Log::error('Voice-to-Text failed', [
                    'message_id' => $messageId,
                    'error' => $result['error'] ?? null,
                ]);

                return;
            }

            $transcribedText = trim((string) ($result['text'] ?? ''));
            $confidence = (float) ($result['confidence'] ?? 0);

            // ไม่เก็บสิ่งที่ลูกค้าพูดลง log (ข้อมูลส่วนตัว) — เก็บแค่ความยาว
            Log::info('✅ Voice-to-Text successful', [
                'message_id' => $messageId,
                'text_length' => mb_strlen($transcribedText),
                'confidence' => round($confidence * 100, 2).'%',
            ]);

            if ($transcribedText === '') {
                $lineService->sendTextsReplyFirst(
                    $lineUserId,
                    $replyToken,
                    ["😔 ฟังเสียงไม่ชัดค่ะ\n\nรบกวนลองส่งใหม่ หรือพิมพ์เป็นข้อความแทนนะคะ"]
                );

                return;
            }

            // Step 2: ข้อความที่แปลงได้ ให้ผู้ใช้เห็นเป็น confirmation
            $confirmationMsg = '🎧 คุณพูดว่า: "'.$transcribedText.'"';

            if ($confidence < 0.8) {
                $confirmationMsg .= "\n\n⚠️ ระบบไม่แน่ใจกับการแปลง (".round($confidence * 100).'%)';
            }

            // Step 3: ส่งต่อไปยัง Hybrid Bot (เหมือน text message)
            // - ใช้บอทของระบบหลักตัวเดียวกับข้อความตัวอักษร (เดิมหยิบบอท active ตัวแรก "ของใครก็ได้" รวมถึงบอทของสมาชิก)
            // - ไม่มีบอท: เดิมเงียบไปเลย ตอนนี้ Hybrid Bot จะแจ้งลูกค้าว่า AI ยังไม่พร้อม
            // - confirmation กับคำตอบไปใน reply เดียวกัน (ฟรี) แทน push แยก
            $hybridBot = app(LineHybridBotService::class);
            $aiBot = AiBotProfile::mainLineOaBot();

            $hybridBot->processMessage($lineUserId, $transcribedText, $user, $aiBot, $replyToken, $confirmationMsg);

            Log::info('📨 Voice message forwarded to Hybrid Bot', [
                'line_user_id' => $lineUserId,
                'bot_id' => $aiBot?->id,
            ]);

        } catch (\Throwable $e) {
            Log::error('❌ Voice message handling error', [
                'message_id' => $messageId,
                'line_user_id' => $lineUserId,
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            // แจ้งผู้ใช้
            $lineService->sendPushMessage(
                $lineUserId,
                '😔 เกิดข้อผิดพลาดในการประมวลผลเสียง กรุณาลองใหม่อีกครั้งค่ะ'
            );
        }
    }
}
