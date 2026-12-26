<?php

namespace App\Services;

use App\Models\AiBotProfile;
use App\Models\LineBotKeyword;
use Illuminate\Support\Facades\Log;

class LineHybridBotService
{
    /**
     * Hybrid Mode Bot Service
     *
     * วิธีการทำงาน:
     * 1. ตรวจสอบ keyword ที่ตั้งค่าไว้ก่อน (keyword matching)
     * 2. ถ้าเจอ keyword → ตอบด้วยบอทพื้นฐาน
     * 3. ถ้าไม่เจอ → ส่งให้ AI provider ที่ตั้งค่าไว้
     *
     * Keyword Examples:
     * - "info" / "ข้อมูล" → Show user profile card
     * - "kyc" / "ยืนยันตัวตน" → Start KYC process
     * - "reset" / "รีเซ็ต" → Reset signup flow
     */
    private LineService $lineService;

    private LineBotKeyword $keywordModel;

    private KeywordActivityLogService $activityLogService;

    /**
     * replyToken ของข้อความที่กำลังประมวลผล (ใช้ได้ครั้งเดียว — ใช้แล้วล้างทิ้ง)
     */
    private ?string $replyToken = null;

    /**
     * ข้อความนำที่ต้องส่งไปพร้อมคำตอบแรก (เช่น "คุณพูดว่า: ..." ของข้อความเสียง)
     */
    private ?string $preface = null;

    public function __construct(LineService $lineService, KeywordActivityLogService $activityLogService)
    {
        $this->lineService = $lineService;
        $this->keywordModel = new LineBotKeyword;
        $this->activityLogService = $activityLogService;
    }

    /**
     * ประมวลผลข้อความตาม Hybrid Mode
     *
     * @param  string  $lineUserId  LINE User ID
     * @param  string  $messageText  ข้อความที่ผู้ใช้ส่งมา
     * @param  User|null  $user  User model (if registered)
     * @param  AiBotProfile|null  $aiBot  AI Bot to use as fallback
     * @param  string|null  $replyToken  replyToken จาก webhook — มีแล้วตอบด้วย Reply API (ฟรี) ก่อน
     *                                   ไม่มี/ใช้ไม่ได้จึงค่อย push (มีโควตารายเดือน หมดแล้วลูกค้าไม่ได้คำตอบทั้งเดือน)
     * @param  string|null  $preface  ข้อความนำที่ส่งรวมไปกับคำตอบแรกในคำขอเดียว
     */
    public function processMessage(
        string $lineUserId,
        string $messageText,
        ?object $user = null,
        ?AiBotProfile $aiBot = null,
        ?string $replyToken = null,
        ?string $preface = null
    ): array {
        $this->replyToken = ($replyToken !== null && $replyToken !== '') ? $replyToken : null;
        $this->preface = ($preface !== null && trim($preface) !== '') ? $preface : null;

        // Step 1: ตรวจสอบ keyword ก่อน
        $keywordMatch = $this->matchKeyword($messageText, $user);

        if ($keywordMatch) {
            // พบ keyword → ใช้บอทพื้นฐาน
            Log::info('Hybrid Bot: Keyword matched', [
                'line_user_id' => $lineUserId,
                'keyword' => $keywordMatch['keyword'],
                'response_type' => 'basic_bot',
            ]);

            return $this->handleKeywordResponse($lineUserId, $keywordMatch, $user, $messageText);
        }

        // Step 2: ไม่พบ keyword → ส่งให้ AI
        Log::info('Hybrid Bot: No keyword match, using AI', [
            'line_user_id' => $lineUserId,
            'ai_bot_id' => $aiBot?->id,
        ]);

        // บันทึก no match event (งานเสริม — พังแล้วต้องไม่ขวางคำตอบ)
        try {
            $this->activityLogService->logNoMatch($messageText, $lineUserId);
        } catch (\Throwable $e) {
            Log::warning('Hybrid Bot: บันทึก no-match ไม่สำเร็จ', ['error' => $e->getMessage()]);
        }

        return $this->handleAiResponse($lineUserId, $messageText, $user, $aiBot);
    }

    /**
     * ส่งข้อความตอบลูกค้า: reply ก่อน (ฟรี) ถ้าไม่มี/ใช้ไม่ได้จึง push
     *
     * replyToken ใช้ได้ครั้งเดียว ข้อความถัดไปในรอบเดียวกันจึงไป push เอง
     */
    private function send(string $lineUserId, string $text): bool
    {
        $token = $this->replyToken;
        $preface = $this->preface;
        $this->replyToken = null;
        $this->preface = null;

        if ($token === null && $preface === null) {
            return $this->lineService->sendPushMessage($lineUserId, LineService::fitLineText($text));
        }

        return $this->lineService->sendTextsReplyFirst(
            $lineUserId,
            $token,
            $preface !== null ? [$preface, $text] : [$text]
        );
    }

    /**
     * ทำข้อความให้พร้อมเทียบคำสั่ง: ตัวพิมพ์เล็ก ตัดอีโมจิ/วรรคตอนหัวท้าย ยุบช่องว่างซ้ำ
     *
     * ⚠️ ภาษาไทย: ท้ายคำห้ามตัดสระ/วรรณยุกต์ (\p{M}) ไม่งั้น "เมนู" จะเหลือ "เมน"
     */
    private function normalizeCommandText(string $text): string
    {
        $text = mb_strtolower(trim($text));

        $steps = [
            '/[\x{FE0F}\x{200B}\x{200C}\x{200D}]/u' => '',
            '/^[^\p{L}\p{N}]+/u' => '',
            '/[^\p{L}\p{M}\p{N}]+$/u' => '',
            '/\s+/u' => ' ',
        ];

        foreach ($steps as $pattern => $replacement) {
            $out = preg_replace($pattern, $replacement, $text);
            if (! is_string($out)) {
                break; // UTF-8 เพี้ยน → ใช้เท่าที่ทำได้
            }
            $text = $out;
        }

        return trim($text);
    }

    /**
     * คำเติมที่พิมพ์คู่กับคำสั่งได้โดยยังนับเป็นคำสั่ง ("ขอดูข้อมูลหน่อยค่ะ", "my info please")
     * เรียงคำยาวก่อน เพื่อไม่ให้คำสั้นไปตัดกลางคำยาว
     */
    private const COMMAND_FILLERS = [
        'ต้องการ', 'ของฉัน', 'ของหนู', 'ของผม', 'please', 'หน่อย', 'ครับ', 'อยาก', 'เช็ค', 'เช็ก', 'เปิด', 'ด้วย',
        'show', 'want', 'need', 'ค่ะ', 'คับ', 'จ้า', 'จ้ะ', 'ฉัน', 'pls', 'the', 'ขอ', 'ดู', 'คะ', 'นะ', 'ผม', 'ทำ', 'my', 'me', 'i',
    ];

    /**
     * ข้อความนี้ "เป็นคำสั่ง" ของคำ trigger หรือไม่
     *
     * เดิมใช้ str_contains ทั้งข้อความ → คำถามทั่วไปที่มีคำว่า "ข้อมูล" / "ยืนยัน" / "เริ่มใหม่" ปนอยู่
     * ถูกดึงไปเป็นคำสั่ง (แสดงโปรไฟล์ / เริ่ม KYC / ล้างข้อมูลการสมัคร) แทนที่จะได้คำตอบ
     *
     * กติกาใหม่:
     * - ตรงทั้งข้อความ = คำสั่งแน่นอน
     * - คำสั่ง + คำเติมสุภาพเท่านั้น ("ขอ kyc หน่อย", "ช่วยเหลือค่ะ") = คำสั่ง
     * - มีคำอื่นปนอยู่ ("ขอข้อมูลสินค้า", "ยืนยันออเดอร์ยังไง") = ไม่ใช่คำสั่ง ปล่อยให้ AI ตอบ
     * - $exactOnly (คำสั่งที่แก้ข้อมูล) = ต้องตรงทั้งข้อความเท่านั้น
     */
    private function isCommandFor(string $normalized, string $trigger, bool $exactOnly): bool
    {
        $trigger = mb_strtolower(trim($trigger));
        if ($trigger === '' || $normalized === '') {
            return false;
        }

        if ($normalized === $trigger) {
            return true;
        }

        if ($exactOnly) {
            return false;
        }

        $position = mb_strpos($normalized, $trigger);
        if ($position === false) {
            return false;
        }

        // ตัดคำสั่งออก (แทนด้วยช่องว่าง กันคำหน้า-หลังมาต่อกันเป็นคำใหม่) แล้วดูว่าที่เหลือเป็นคำเติมล้วนหรือไม่
        $rest = mb_substr($normalized, 0, $position).' '.mb_substr($normalized, $position + mb_strlen($trigger));
        $rest = str_replace(self::COMMAND_FILLERS, ' ', $rest);

        return trim($rest) === '';
    }

    /**
     * ตรวจสอบ keyword ที่ตรงกับข้อความ
     */
    private function matchKeyword(string $messageText, ?object $user): ?array
    {
        $normalized = $this->normalizeCommandText($messageText);
        $lowerText = mb_strtolower(trim($messageText));

        // Built-in keywords (ตั้งค่าไว้เสมอ)
        // exact = ต้องพิมพ์ตรงทั้งข้อความ (คำสั่งที่แก้ข้อมูลของลูกค้า ห้ามทำงานเพราะคำบังเอิญปนในประโยค)
        $builtInKeywords = [
            // User Info Command
            ['keyword' => 'info', 'type' => 'info', 'trigger_words' => ['info', 'ข้อมูล', 'profile', 'โปรไฟล์']],

            // KYC Command
            ['keyword' => 'kyc', 'type' => 'kyc', 'trigger_words' => ['kyc', 'ยืนยันตัวตน', 'verify', 'verification', 'ยืนยัน']],

            // Reset Command
            ['keyword' => 'reset', 'type' => 'reset', 'exact' => true, 'trigger_words' => ['reset', 'รีเซ็ต', 'restart', 'เริ่มใหม่']],

            // Help Command
            ['keyword' => 'help', 'type' => 'help', 'trigger_words' => ['help', 'ช่วยเหลือ', 'guide', 'คู่มือ']],
        ];

        // ตรวจสอบ built-in keywords
        foreach ($builtInKeywords as $keyword) {
            foreach ($keyword['trigger_words'] as $trigger) {
                if ($this->isCommandFor($normalized, $trigger, (bool) ($keyword['exact'] ?? false))) {
                    return $keyword;
                }
            }
        }

        // ตรวจสอบ custom keywords จากฐานข้อมูล (แอดมินตั้งเอง — คงการเทียบแบบ "มีคำนี้อยู่ในข้อความ" ตามเดิม)
        // ตารางคำสำคัญมีปัญหา ต้องไม่ทำให้ลูกค้าไม่ได้คำตอบ → ข้ามไปให้ AI ตอบ
        try {
            $customKeywords = LineBotKeyword::where('is_active', true)
                ->orderByDesc('priority')
                ->orderBy('id')
                ->get()
                ->first(function ($k) use ($lowerText) {
                    foreach ($this->triggerWordsOf($k) as $trigger) {
                        if ($trigger !== '' && str_contains($lowerText, $trigger)) {
                            return true;
                        }
                    }

                    return false;
                });
        } catch (\Throwable $e) {
            Log::warning('Hybrid Bot: อ่าน custom keyword ไม่สำเร็จ', ['error' => $e->getMessage()]);
            $customKeywords = null;
        }

        if ($customKeywords) {
            return [
                'keyword' => $customKeywords->keyword,
                'type' => $customKeywords->response_type,
                'response' => $customKeywords->response_text,
                'is_custom' => true,
                'model' => $customKeywords, // ใช้สำหรับ logging
            ];
        }

        return null;
    }

    /**
     * คำ trigger ของ keyword (ตัวพิมพ์เล็ก)
     *
     * โมเดล cast trigger_words เป็น array อยู่แล้ว — เดิมโค้ดเอาไป json_decode() ซ้ำ
     * PHP 8 โยน TypeError ทันทีที่มี keyword เปิดใช้งานอยู่ → ทุกข้อความที่ไม่ใช่คำสั่งในตัว
     * ล้มทั้ง webhook ลูกค้าไม่ได้คำตอบเลย จึงรับทั้งแบบ array และสตริง JSON (ข้อมูลเก่า)
     *
     * @return array<int, string>
     */
    private function triggerWordsOf(LineBotKeyword $keyword): array
    {
        $triggers = $keyword->trigger_words;

        if (is_string($triggers)) {
            $decoded = json_decode($triggers, true);
            $triggers = is_array($decoded) ? $decoded : [$triggers];
        }

        if (! is_array($triggers)) {
            return [];
        }

        $words = [];
        foreach ($triggers as $trigger) {
            if (is_string($trigger) || is_numeric($trigger)) {
                $words[] = mb_strtolower(trim((string) $trigger));
            }
        }

        return $words;
    }

    /**
     * ตอบสนองต่อ keyword ที่ตรงกัน (Built-in Bot)
     *
     * @param  string|null  $messageText  ข้อความต้นฉบับสำหรับ logging
     */
    private function handleKeywordResponse(string $lineUserId, array $keyword, ?object $user, ?string $messageText = null): array
    {
        $type = $keyword['type'];

        switch ($type) {
            case 'info':
                return $this->handleInfoCommand($lineUserId, $user);

            case 'kyc':
                return $this->handleKycCommand($lineUserId, $user);

            case 'reset':
                return $this->handleResetCommand($lineUserId);

            case 'help':
                return $this->handleHelpCommand($lineUserId);

            case 'custom':
            case 'text':
            case 'flex_message':
            case 'quick_reply':
                return $this->handleCustomKeyword($lineUserId, $keyword, $messageText);

            default:
                // keyword ที่แอดมินตั้งเองแต่เป็นชนิดที่โค้ดไม่รู้จัก — เดิมจบเงียบๆ ลูกค้าไม่ได้อะไรเลย
                if (! empty($keyword['is_custom'])) {
                    return $this->handleCustomKeyword($lineUserId, $keyword, $messageText);
                }

                return [
                    'success' => false,
                    'message' => 'Unknown keyword type',
                ];
        }
    }

    /**
     * Handle: info / ข้อมูล
     */
    private function handleInfoCommand(string $lineUserId, ?object $user): array
    {
        if (! $user) {
            // เดิมใช้ '...\n\n' ในเครื่องหมายคำพูดเดี่ยว → ลูกค้าเห็นตัวอักษร \n จริงๆ ในข้อความ
            $this->send(
                $lineUserId,
                "❌ คุณยังไม่ได้ลงทะเบียน\n\nสมัครสมาชิกได้ที่:\n".url('/register')
            );

            return ['success' => true, 'type' => 'basic_bot', 'handler' => 'info'];
        }

        // Send user info card
        $this->lineService->sendUserInfoCard($user);

        return ['success' => true, 'type' => 'basic_bot', 'handler' => 'info'];
    }

    /**
     * Handle: kyc / ยืนยันตัวตน
     */
    private function handleKycCommand(string $lineUserId, ?object $user): array
    {
        if (! $user) {
            $this->send(
                $lineUserId,
                "❌ คุณยังไม่ได้ลงทะเบียน\n\nกรุณาสมัครสมาชิกก่อน แล้วจึงทำ KYC ได้ค่ะ\n".url('/register')
            );

            return ['success' => true, 'type' => 'basic_bot', 'handler' => 'kyc'];
        }

        $kycService = app(\App\Services\LineKycService::class);
        $kycService->startKycProcess($lineUserId, $user);

        return ['success' => true, 'type' => 'basic_bot', 'handler' => 'kyc'];
    }

    /**
     * Handle: reset / รีเซ็ต
     */
    private function handleResetCommand(string $lineUserId): array
    {
        $prospectService = app(\App\Services\MlmProspectService::class);
        $prospect = $prospectService->getProspectByLineUserId($lineUserId);

        if (! $prospect) {
            $this->send(
                $lineUserId,
                '⚠️ ไม่พบข้อมูลการสมัครสมาชิก'
            );

            return ['success' => true, 'type' => 'basic_bot', 'handler' => 'reset'];
        }

        // รีเซ็ต prospect status (ระบบ LineSignupService เดิมถูกลบแล้ว)
        $prospect->update([
            'status' => 'expired',
            'conversation_expired' => true,
        ]);

        $this->send(
            $lineUserId,
            "🔄 รีเซ็ตข้อมูลเรียบร้อยแล้วค่ะ\n\nหากต้องการสมัครสมาชิก กรุณาสมัครผ่านหน้าเว็บ:\n🔗 ".url('/register')
        );

        return ['success' => true, 'type' => 'basic_bot', 'handler' => 'reset'];
    }

    /**
     * Handle: help / ช่วยเหลือ
     */
    private function handleHelpCommand(string $lineUserId): array
    {
        // LINE ไม่แสดง markdown — เดิมมี ** ครอบคำสั่ง ลูกค้าเห็นดอกจันดิบทั้งข้อความ
        $message = <<<'HELP'
📚 คำสั่งที่พิมพ์ได้ในแชทนี้

💬 ถามได้เลย
พิมพ์คำถามเป็นประโยคปกติ ระบบ AI จะตอบให้

📋 ข้อมูล (หรือ info)
ดูข้อมูลบัญชีของคุณ

🔐 kyc (หรือ ยืนยันตัวตน)
เริ่มยืนยันตัวตนด้วยบัตรประชาชนและรูปถ่าย

🔄 รีเซ็ต (หรือ reset)
ล้างข้อมูลการสมัครที่ค้างอยู่ แล้วสมัครใหม่ผ่านหน้าเว็บ

❓ ช่วยเหลือ (หรือ help)
แสดงรายการคำสั่งนี้อีกครั้ง
HELP;

        $this->send($lineUserId, $message);

        return ['success' => true, 'type' => 'basic_bot', 'handler' => 'help'];
    }

    /**
     * Handle custom keyword
     *
     * @param  string|null  $messageText  ข้อความต้นฉบับจากผู้ใช้
     */
    private function handleCustomKeyword(string $lineUserId, array $keyword, ?string $messageText = null): array
    {
        // ข้อความที่แอดมินตั้งไว้มักมี **ตัวหนา** แบบ markdown ซึ่ง LINE ไม่แสดง → ตัดเครื่องหมายออก
        $response = self::cleanForLine((string) ($keyword['response'] ?? ''));
        if ($response === '') {
            // keyword ที่ไม่มีข้อความตอบ (เช่นตั้งเป็น flex อย่างเดียว) — ส่งข้อความว่างไป LINE จะถูกปฏิเสธ ลูกค้าไม่ได้อะไรเลย
            $response = 'ขอโทษค่ะ ไม่มีคำตอบสำหรับคำสั่งนี้';
        }

        $this->send($lineUserId, $response);

        // บันทึก custom keyword match (งานเสริม — พังแล้วต้องไม่ทำให้ webhook ล้ม)
        if (isset($keyword['model']) && $keyword['model'] instanceof LineBotKeyword) {
            try {
                $this->activityLogService->logKeywordMatch(
                    $keyword['model'],
                    $messageText ?? '',
                    $lineUserId
                );
            } catch (\Throwable $e) {
                Log::warning('Hybrid Bot: บันทึก keyword match ไม่สำเร็จ', ['error' => $e->getMessage()]);
            }
        }

        return [
            'success' => true,
            'type' => 'basic_bot',
            'handler' => 'custom_keyword',
            'keyword' => $keyword['keyword'],
        ];
    }

    /**
     * ส่งไปให้ AI เมื่อไม่พบ keyword
     */
    private function handleAiResponse(
        string $lineUserId,
        string $messageText,
        ?object $user,
        ?AiBotProfile $aiBot
    ): array {
        // ถ้าไม่มี AI bot ที่ configured ให้ส่งข้อความค่าเริ่มต้น
        if (! $aiBot || ! $aiBot->is_active) {
            $this->send(
                $lineUserId,
                "ขอโทษค่ะ ขณะนี้ AI Bot ยังไม่พร้อมใช้งาน\n\n".
                "พิมพ์ 'help' เพื่อดูรายการคำสั่งที่พร้อมใช้ 📋"
            );

            return [
                'success' => true,
                'type' => 'fallback',
                'message' => 'AI bot not available',
            ];
        }

        try {
            // ระหว่างรอ AI ให้ลูกค้าเห็น "กำลังพิมพ์..." (ฟรี ไม่กินโควตา ไม่กิน replyToken)
            // ทำเฉพาะตอนมี replyToken = มาจาก webhook จริง
            if ($this->replyToken !== null) {
                $this->lineService->showLoadingAnimation($lineUserId, 30);
            }

            // ส่งไปให้ AI provider ที่ตั้งค่าไว้
            $manager = new \App\Services\AI\ConversationManager($aiBot);
            $conversation = $manager->findOrCreateConversation($user, $lineUserId);
            $result = $manager->sendMessage($conversation, $messageText, [
                'extra_system_prompt' => $this->lineChannelRules(),
            ]);

            if ($result['success']) {
                $reply = self::cleanForLine((string) ($result['message'] ?? ''));
                if ($reply === '') {
                    // AI ตอบว่าง — ส่งข้อความว่างไป LINE จะถูกปฏิเสธ ลูกค้าเห็นเป็นบอทเงียบ → ไปข้อความขออภัยแทน
                    throw new \RuntimeException('AI returned an empty reply');
                }

                // ส่งข้อความจาก AI กลับไปยัง LINE
                $this->send($lineUserId, $reply);

                Log::info('Hybrid Bot: AI response sent', [
                    'line_user_id' => $lineUserId,
                    'ai_bot_id' => $aiBot->id,
                    'tokens_used' => $result['tokens_used'] ?? 0,
                ]);

                return [
                    'success' => true,
                    'type' => 'ai_bot',
                    'ai_provider' => $aiBot->provider->name ?? 'Unknown',
                    'ai_bot_id' => $aiBot->id,
                ];
            } else {
                throw new \Exception($result['error'] ?? 'AI error');
            }

        } catch (\Throwable $e) {
            // 🩹 (2026-12-16) ดัก \Throwable (ไม่ใช่แค่ \Exception) — Error ของ PHP เคยหลุดออกไป
            //   ทำให้ webhook ตอบ 500 และลูกค้าไม่ได้แม้แต่ข้อความขออภัย
            Log::error('Hybrid Bot: AI error', [
                'error' => $e->getMessage(),
                'line_user_id' => $lineUserId,
            ]);

            // Fallback message
            $this->send(
                $lineUserId,
                "ขออภัยค่ะ ขณะนี้ AI ประสบปัญหาชั่วคราว\n\n".
                'กรุณาลองใหม่อีกครั้งในภายหลัง 🙏'
            );

            return [
                'success' => false,
                'type' => 'ai_bot',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * กติกาการตอบเฉพาะช่องทาง LINE — แนบท้ายคำสั่งของบอททุกครั้ง
     *
     * เป็นกติกาเรื่อง "รูปแบบ" กับ "ห้ามแต่งข้อมูล" เท่านั้น ไม่ได้กำหนดนโยบายหรือตัวเลขใดๆ
     * (เนื้อหาธุรกิจยังมาจาก system prompt ของบอทและคลังความรู้ที่แอดมินตั้ง)
     */
    private function lineChannelRules(): string
    {
        $registerUrl = url('/register');

        return self::plainChatRules()."\n".<<<RULES
- คำสั่งที่ผู้ใช้พิมพ์ในแชทนี้ได้: "ข้อมูล" ดูบัญชี, "kyc" ยืนยันตัวตน, "ช่วยเหลือ" ดูคำสั่งทั้งหมด
- ลิงก์สมัครสมาชิกของระบบ: {$registerUrl} (ให้เมื่อผู้ใช้ถามวิธีสมัคร ห้ามแต่งลิงก์อื่น)
RULES;
    }

    /**
     * กติกาที่ใช้ได้กับบอท LINE ทุกตัว (OA หลักของเว็บและบอทของสมาชิก)
     */
    public static function plainChatRules(): string
    {
        $now = now()->timezone('Asia/Bangkok')->format('Y-m-d H:i');

        return <<<RULES
## กติกาการตอบในแชท LINE (ระบบแนบให้อัตโนมัติ)
- วันเวลาปัจจุบัน: {$now} น. (เวลาประเทศไทย)
- ตอบเป็นข้อความธรรมดา ห้ามใช้ markdown (เช่น ** หรือ #) เพราะ LINE ไม่แสดงผล
- ตอบให้ตรงคำถามก่อน กระชับ อ่านจบได้ในหน้าจอเดียว ถ้าคำถามกำกวมให้ถามกลับสั้นๆ 1 คำถาม
- ถ้าคำสั่งหรือคลังความรู้ไม่มีข้อมูลเรื่องนั้น ให้บอกตรงๆ ว่ายังไม่มีข้อมูล ห้ามแต่งตัวเลขราคา รายได้ ค่าคอมมิชชัน โปรโมชัน หรือเงื่อนไขขึ้นเอง
- คุณทำรายการแทนผู้ใช้ไม่ได้ และส่งเรื่องต่อให้เจ้าหน้าที่ไม่ได้ ห้ามบอกว่าทำให้แล้วหรือแจ้งทีมงานแล้ว ให้บอกวิธีที่ผู้ใช้ทำเองได้
RULES;
    }

    /**
     * ล้างคำตอบของ AI ก่อนส่งเข้า LINE (ตัด markdown ที่ LINE ไม่แสดง)
     */
    public static function cleanForLine(string $text): string
    {
        $apply = static function (string $pattern, string $replacement, string $subject): string {
            $out = preg_replace($pattern, $replacement, $subject);

            // regex ล้ม (UTF-8 เพี้ยน) → คงข้อความเดิม ห้ามทำคำตอบหาย
            return is_string($out) ? $out : $subject;
        };

        $text = $apply('/\*\*(.+?)\*\*/su', '$1', $text);
        $text = $apply('/__(.+?)__/su', '$1', $text);
        $text = $apply('/^[ \t]{0,3}#{1,6}[ \t]+/mu', '', $text);
        $text = $apply('/`([^`\n]+)`/u', '$1', $text);
        $text = $apply('/\n{3,}/u', "\n\n", $text);

        return trim($text);
    }

    /**
     * ได้รับสรุป mode ของข้อความที่ส่งมา
     *
     * @return string 'keyword' | 'ai' | 'hybrid'
     */
    public function getMode(): string
    {
        return 'hybrid';
    }
}
