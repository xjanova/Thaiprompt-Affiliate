<?php

namespace App\Services\Chatbot;

use App\Models\AiBotProfile;
use App\Models\AiConversation;
use App\Models\AiUsageLog;
use App\Models\ChatbotKeywordResponse;
use App\Services\AI\ConversationManager;
use App\Services\LineHybridBotService;
use Illuminate\Support\Facades\Log;

/**
 * Hybrid Chatbot Engine
 *
 * วิธีตอบของบอทสมาชิก ใช้ร่วมกันทั้งแชท LINE จริง (BotLineResponder) และ API ทดสอบบอท (BotManagementController::test)
 *   1. คำตอบสำเร็จรูปตาม keyword ก่อน (เร็ว ไม่เสียค่า AI)
 *   2. ไม่มี keyword ที่ตรงจึงถาม AI — ค่า AI จ่ายจากคีย์กลางของเว็บ ผู้เรียกต้องเช็ค dailyLimitReached() ก่อนทุกครั้ง
 */
class HybridChatbotEngine
{
    /**
     * Check keyword-based responses
     */
    public function checkKeywordResponses(AiBotProfile $botProfile, string $message): ?array
    {
        $keywordResponses = ChatbotKeywordResponse::where('bot_profile_id', $botProfile->id)
            ->active()
            ->orderedByPriority()
            ->get();

        foreach ($keywordResponses as $keywordResponse) {
            if ($keywordResponse->matches($message)) {
                // Increment usage count
                $keywordResponse->incrementUsage();

                $fullResponse = $keywordResponse->getFullResponse();
                $fullResponse['keyword_id'] = $keywordResponse->id;

                return $fullResponse;
            }
        }

        return null;
    }

    /**
     * ถาม AI ด้วยค่าย โมเดล และคำสั่งของบอท — บันทึกบทสนทนาและการใช้งานให้ใน ConversationManager
     *
     * @return string|null null = AI ตอบไม่ได้ (สาเหตุอยู่ใน log ห้ามส่งให้ผู้ใช้)
     */
    public function askAi(AiBotProfile $bot, AiConversation $conversation, string $text, int $timeout): ?string
    {
        $maxTokens = config('chatbot.line.max_reply_tokens');

        try {
            $result = (new ConversationManager($bot))->sendMessage($conversation, $text, [
                'extra_system_prompt' => LineHybridBotService::plainChatRules(),
                'max_tokens' => min($bot->max_tokens ?: $maxTokens, $maxTokens),
                'context_size' => 10,
                'timeout' => $timeout,
            ]);
        } catch (\Throwable $e) {
            $result = ['success' => false, 'error' => $e->getMessage()];
        }

        if (! $result['success']) {
            Log::warning('Chatbot: AI ตอบไม่ได้', ['bot_id' => $bot->id, 'error' => $result['error']]);

            return null;
        }

        return LineHybridBotService::cleanForLine($result['message']) ?: null;
    }

    /**
     * เจ้าของบอทใช้ AI ครบจำนวนของวันนี้แล้วหรือยัง (แชท LINE และการทดสอบบอทนับรวมกัน)
     */
    public function dailyLimitReached(AiBotProfile $bot): bool
    {
        return $this->answersToday($bot) >= config('chatbot.line.per_owner_per_day');
    }

    /**
     * จำนวนคำตอบ AI ของวันนี้ รวมบอททุกตัวของเจ้าของ (รวมตัวที่ลบแล้ว สร้างบอทใหม่จึงไม่ได้โควต้าเพิ่ม)
     *
     * นับจากฐานข้อมูล ไม่ใช่ cache เพราะ cache ถูกล้างทุกครั้งที่ deploy
     */
    private function answersToday(AiBotProfile $bot): int
    {
        // บอทของแอดมินรวมถึงบอทของ LINE OA หลัก ซึ่งต้องไม่กินโควต้าของบอทตัวนี้
        $bots = $this->ownerIsAdmin($bot)
            ? [$bot->id]
            : AiBotProfile::withTrashed()->where('owner_id', $bot->owner_id)->select('id');

        return AiUsageLog::whereIn('bot_profile_id', $bots)
            ->where('created_at', '>=', today())
            ->where(fn ($query) => $query->where('status', 'success')->orWhere('total_tokens', '>', 0))
            ->count();
    }

    public function ownerIsAdmin(AiBotProfile $bot): bool
    {
        // เงื่อนไขเดียวกับ EnsureBotPackage
        return $bot->owner->is_super_admin || in_array($bot->owner->role, ['admin', 'super_admin'], true);
    }

    /**
     * Validate bot configuration
     */
    public function validateBotConfiguration(AiBotProfile $botProfile): array
    {
        $errors = [];

        // Check if has keyword responses or AI configured
        $hasKeywordResponses = ChatbotKeywordResponse::where('bot_profile_id', $botProfile->id)
            ->active()
            ->exists();

        $hasAiConfigured = $botProfile->provider_id && $botProfile->model_id;

        if (! $hasKeywordResponses && ! $hasAiConfigured) {
            $errors[] = 'บอทต้องมีการตั้งค่า Keyword Responses หรือ AI อย่างน้อย 1 อย่าง';
        }

        // Check AI configuration if exists
        if ($hasAiConfigured) {
            if (! $botProfile->provider->is_active) {
                $errors[] = 'AI Provider ไม่พร้อมใช้งาน';
            }

            if (! $botProfile->model->is_active) {
                $errors[] = 'AI Model ไม่พร้อมใช้งาน';
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'has_keyword_responses' => $hasKeywordResponses,
            'has_ai_configured' => $hasAiConfigured,
        ];
    }
}
