<?php

namespace App\Services\Chatbot;

use App\Models\AiBotProfile;
use App\Models\AiConversation;
use App\Models\AiUsageLog;
use App\Models\ChatbotPlatformIntegration;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\AI\ConversationManager;
use App\Services\LineHybridBotService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * 🤖 ตอบแชท LINE OA ของสมาชิกด้วยบอทที่เขาสร้างเอง
 *
 * กติกา:
 *   - ส่งด้วย reply token เท่านั้น ห้าม push (โควต้า push เป็นของ OA ร้าน — .claude/LINE_MESSAGING_RULES.md)
 *   - ค่า AI จ่ายจากคีย์กลางของเว็บ จึงมีเพดานต่อลูกค้า ต่อบอท และต่อเจ้าของบอท (config/chatbot.php)
 *   - ตอบเฉพาะแชทตัวต่อตัว ในกลุ่มบทสนทนาของคนหนึ่งจะไปโผล่ให้คนอื่นเห็น
 */
class BotLineResponder
{
    /** reply token ใช้ได้ 1 นาทีหลังรับ webhook — เผื่อเวลาส่งคำตอบไว้ */
    private const DEADLINE_SECONDS = 50;

    private const AI_TIMEOUT_SECONDS = 40;

    /** เวลาที่กันไว้ส่งคำตอบ และเวลาน้อยสุดที่คุ้มจะเรียก AI */
    private const REPLY_RESERVE_SECONDS = 5;

    /** LINE รับข้อความละไม่เกิน 5,000 ตัวอักษร และไม่เกิน 5 ข้อความต่อ reply */
    private const MESSAGE_CHARS = 4500;

    private const MESSAGES_PER_REPLY = 5;

    private const BUSY = 'ตอนนี้มีข้อความเข้ามามาก กรุณารอประมาณ 1 นาทีแล้วส่งใหม่อีกครั้ง';

    private const DAILY_LIMIT = 'วันนี้บอทตอบครบจำนวนที่กำหนดแล้ว พรุ่งนี้ส่งข้อความมาใหม่ได้เลย';

    private const SORRY = 'ขออภัย ตอนนี้ยังตอบไม่ได้ กรุณาส่งข้อความใหม่อีกครั้งในอีกสักครู่';

    public function __construct(private HybridChatbotEngine $keywords) {}

    /**
     * บอทของการเชื่อมต่อนี้ตอบได้ไหม — ปิดบอท ลบบอท หรือแพ็กเกจหมดอายุ = เงียบ
     */
    public function canAnswer(ChatbotPlatformIntegration $line): bool
    {
        $bot = $line->botProfile;
        $owner = $bot?->owner;

        return $line->is_active
            && $line->auto_reply_enabled
            && filled($line->line_channel_access_token)
            && $bot?->is_active
            && $owner
            && ! $owner->isSuspended()
            && ($this->isAdmin($owner) || VendorStore::userHasBotPackage($owner));
    }

    /**
     * ตอบ event เดียว — พังแล้วต้องไม่ลามไป event อื่นใน webhook เดียวกัน
     *
     * @param  float  $receivedAt  เวลาที่รับ webhook (microtime) ใช้นับอายุ reply token
     */
    public function handle(ChatbotPlatformIntegration $line, array $event, float $receivedAt): void
    {
        try {
            $this->answer($line, $event, $receivedAt);
        } catch (\Throwable $e) {
            Log::error('BotLineResponder: ตอบแชทไม่สำเร็จ', [
                'integration_id' => $line->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function answer(ChatbotPlatformIntegration $line, array $event, float $receivedAt): void
    {
        $customerId = $event['source']['userId'] ?? null;
        $replyToken = $event['replyToken'] ?? null;
        $text = $event['message']['text'] ?? null;
        $eventId = $event['webhookEventId'] ?? $event['message']['id'] ?? null;

        // mode standby = มีระบบอื่นคุมแชทอยู่ บอทห้ามตอบ
        if (($event['type'] ?? null) !== 'message'
            || ($event['message']['type'] ?? null) !== 'text'
            || ($event['source']['type'] ?? null) !== 'user'
            || ($event['mode'] ?? 'active') !== 'active'
            || ! is_string($customerId) || ! is_string($replyToken) || ! is_string($text) || ! is_string($eventId)
            || trim($text) === ''
        ) {
            return;
        }

        // LINE ส่ง event เดิมมาซ้ำได้ (webhookEventId เดิม) — ตอบครั้งเดียว
        if (! Cache::add("chatbot_line_event:{$line->id}:{$eventId}", 1, now()->addDay())) {
            return;
        }

        $bot = $line->botProfile;
        $limits = config('chatbot.line');

        if (! $this->allow("customer:{$line->id}:{$customerId}", $limits['per_customer_per_minute'])) {
            $this->notifyOnce($line, $customerId, $replyToken, self::BUSY, 'busy', 60);

            return;
        }

        $line->incrementMessageReceived();

        // คำตอบสำเร็จรูปไม่เสียค่า AI จึงตอบได้แม้ถึงเพดานของวันแล้ว
        $keyword = $line->keyword_matching_enabled ? $this->keywords->checkKeywordResponses($bot, $text) : null;
        $keywordText = trim((string) ($keyword['text'] ?? ''));
        if ($keywordText !== '') {
            $conversation = $this->conversation($bot, $customerId);
            $conversation->addMessage('user', $text);
            $conversation->addMessage('assistant', $keywordText);
            $this->sendAnswer($line, $replyToken, $keywordText);

            return;
        }

        if (! $line->ai_fallback_enabled) {
            return;
        }

        if ($this->answersToday($bot) >= $limits['per_owner_per_day']) {
            $this->notifyOnce($line, $customerId, $replyToken, self::DAILY_LIMIT, 'daily', (int) now()->diffInSeconds(now()->endOfDay()) + 1);

            return;
        }

        if (! $this->allow("bot:{$bot->id}", $limits['per_bot_per_minute'])) {
            $this->notifyOnce($line, $customerId, $replyToken, self::BUSY, 'busy', 60);

            return;
        }

        // หลาย event ใน webhook เดียวใช้เวลาร่วมกัน ตัวท้ายอาจเหลือเวลาไม่พอให้ AI คิด
        $secondsForAi = (int) floor($receivedAt + self::DEADLINE_SECONDS - self::REPLY_RESERVE_SECONDS - microtime(true));
        if ($secondsForAi < self::REPLY_RESERVE_SECONDS) {
            $this->reply($line, $replyToken, self::BUSY);

            return;
        }

        $this->showLoading($line, $customerId);

        $answer = $this->askAi($bot, $customerId, $text, min(self::AI_TIMEOUT_SECONDS, $secondsForAi));

        if ($answer === null) {
            $this->reply($line, $replyToken, self::SORRY);

            return;
        }

        $this->sendAnswer($line, $replyToken, $answer);
    }

    /**
     * ถาม AI ด้วยค่าย โมเดล และคำสั่งของบอท — บันทึกบทสนทนาและการใช้งานให้ใน ConversationManager
     *
     * @return string|null null = AI ตอบไม่ได้
     */
    private function askAi(AiBotProfile $bot, string $customerId, string $text, int $timeout): ?string
    {
        $maxTokens = config('chatbot.line.max_reply_tokens');

        try {
            $result = (new ConversationManager($bot))->sendMessage($this->conversation($bot, $customerId), $text, [
                'extra_system_prompt' => LineHybridBotService::plainChatRules(),
                'max_tokens' => min($bot->max_tokens ?: $maxTokens, $maxTokens),
                'context_size' => 10,
                'timeout' => $timeout,
            ]);
        } catch (\Throwable $e) {
            $result = ['success' => false, 'error' => $e->getMessage()];
        }

        if (! $result['success']) {
            Log::warning('BotLineResponder: AI ตอบไม่ได้', ['bot_id' => $bot->id, 'error' => $result['error']]);

            return null;
        }

        return LineHybridBotService::cleanForLine($result['message']) ?: null;
    }

    /**
     * บทสนทนาของลูกค้าคนนี้กับบอทตัวนี้
     *
     * ห้ามใส่ user_id เป็นเจ้าของบอท ไม่งั้นแชทของลูกค้าจะไปปนกับแชทของเจ้าของเอง
     */
    private function conversation(AiBotProfile $bot, string $customerId): AiConversation
    {
        return AiConversation::firstOrCreate(
            ['bot_profile_id' => $bot->id, 'line_user_id' => $customerId, 'status' => 'active'],
            ['started_at' => now()],
        );
    }

    /**
     * จำนวนคำตอบ AI ของวันนี้ รวมบอททุกตัวของเจ้าของ (รวมตัวที่ลบแล้ว สร้างบอทใหม่จึงไม่ได้โควต้าเพิ่ม)
     *
     * นับจากฐานข้อมูล ไม่ใช่ cache เพราะ cache ถูกล้างทุกครั้งที่ deploy
     */
    private function answersToday(AiBotProfile $bot): int
    {
        // บอทของแอดมินรวมถึงบอทของ LINE OA หลัก ซึ่งต้องไม่กินโควต้าของบอทตัวนี้
        $bots = $this->isAdmin($bot->owner)
            ? [$bot->id]
            : AiBotProfile::withTrashed()->where('owner_id', $bot->owner_id)->select('id');

        return AiUsageLog::whereIn('bot_profile_id', $bots)
            ->where('created_at', '>=', today())
            ->where(fn ($query) => $query->where('status', 'success')->orWhere('total_tokens', '>', 0))
            ->count();
    }

    private function isAdmin(User $user): bool
    {
        // เงื่อนไขเดียวกับ EnsureBotPackage
        return $user->is_super_admin || in_array($user->role, ['admin', 'super_admin'], true);
    }

    private function allow(string $key, int $perMinute): bool
    {
        return (bool) RateLimiter::attempt("chatbot_line:{$key}", $perMinute, fn () => true);
    }

    /**
     * บอกลูกค้าว่าถึงเพดานแล้วครั้งเดียวต่อช่วงเวลา ข้อความถัดไปเงียบ
     */
    private function notifyOnce(ChatbotPlatformIntegration $line, string $customerId, string $replyToken, string $text, string $reason, int $seconds): void
    {
        if (Cache::add("chatbot_line_notice:{$reason}:{$line->id}:{$customerId}", 1, $seconds)) {
            $this->reply($line, $replyToken, $text);
        }
    }

    private function sendAnswer(ChatbotPlatformIntegration $line, string $replyToken, string $text): void
    {
        if ($this->reply($line, $replyToken, $text)) {
            $line->incrementMessageSent();
        }
    }

    /**
     * ส่งคำตอบด้วย reply token (ฟรี ไม่นับโควต้า) — คำตอบยาวแบ่งเป็นหลายข้อความในครั้งเดียว
     */
    private function reply(ChatbotPlatformIntegration $line, string $replyToken, string $text): bool
    {
        $messages = array_map(
            fn (string $part) => ['type' => 'text', 'text' => $part],
            array_slice(mb_str_split($text, self::MESSAGE_CHARS), 0, self::MESSAGES_PER_REPLY),
        );

        try {
            $response = Http::withToken($line->line_channel_access_token)
                ->connectTimeout(3)
                ->timeout(8)
                // 4xx = token หมดอายุหรือใช้ไปแล้ว ส่งซ้ำก็ไม่ผ่าน
                ->retry(2, 300, fn (\Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()), throw: false)
                ->post('https://api.line.me/v2/bot/message/reply', compact('replyToken', 'messages'));
        } catch (ConnectionException $e) {
            Log::warning('BotLineResponder: ติดต่อ LINE ไม่ได้', ['integration_id' => $line->id]);

            return false;
        }

        if ($response->failed()) {
            Log::warning('BotLineResponder: LINE ไม่รับคำตอบ', [
                'integration_id' => $line->id,
                'status' => $response->status(),
                'message' => $response->json('message'),
            ]);
        }

        return $response->successful();
    }

    /**
     * แสดงจุดกำลังพิมพ์ระหว่างรอ AI (ฟรี) — พลาดก็ไม่กระทบคำตอบ
     */
    private function showLoading(ChatbotPlatformIntegration $line, string $customerId): void
    {
        try {
            Http::withToken($line->line_channel_access_token)
                ->connectTimeout(2)
                ->timeout(3)
                ->post('https://api.line.me/v2/bot/chat/loading/start', ['chatId' => $customerId, 'loadingSeconds' => 40]);
        } catch (ConnectionException) {
            // ไม่มีจุดกำลังพิมพ์ แต่ยังตอบได้
        }
    }
}
