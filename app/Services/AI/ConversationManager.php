<?php

namespace App\Services\AI;

use App\Models\AiBotProfile;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class ConversationManager
{
    private BaseAiService $aiService;

    private AiBotProfile $bot;

    private ?RagService $ragService;

    public function __construct(AiBotProfile $bot)
    {
        $this->bot = $bot;
        $this->aiService = AiServiceFactory::createFromBot($bot);

        // Initialize RAG service if knowledge base is enabled
        // 🩹 (2026-12-16) สร้าง RagService ไม่ได้ (เช่น ไม่มี provider OpenAI สำหรับ embedding)
        //   ต้องไม่ทำให้แชททั้งหมดล้ม → ตอบต่อแบบไม่มีคลังความรู้ และเขียน log ไว้
        $this->ragService = null;
        if ($bot->enable_knowledge_base) {
            try {
                $this->ragService = new RagService;
            } catch (\Throwable $e) {
                Log::warning('ConversationManager: เปิดคลังความรู้ไม่ได้ ตอบต่อโดยไม่ใช้คลังความรู้', [
                    'bot_id' => $bot->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * จำนวนข้อความย้อนหลังสูงสุดที่ส่งให้ AI ต่อครั้ง
     *
     * 🩹 (2026-12-16) เดิมคิดจาก context window ของโมเดล (70% / 200 tokens)
     *   โมเดลใหม่ context 1M tokens → ส่งย้อนหลังได้ ~3,600 ข้อความ ค่าใช้จ่ายโตไม่หยุด
     */
    private const MAX_CONTEXT_MESSAGES = 20;

    /**
     * เริ่มบทสนทนาใหม่
     */
    public function startConversation(?User $user = null, ?string $lineUserId = null): AiConversation
    {
        return AiConversation::create([
            'bot_profile_id' => $this->bot->id,
            'user_id' => $user?->id,
            'line_user_id' => $lineUserId,
            'status' => 'active',
            'started_at' => now(),
        ]);
    }

    /**
     * ส่งข้อความและรับคำตอบ
     */
    public function sendMessage(
        AiConversation $conversation,
        string $userMessage,
        array $options = []
    ): array {
        // บันทึกข้อความจากผู้ใช้
        $userMessageModel = $conversation->addMessage('user', $userMessage);

        // ดึง context (ข้อความล่าสุด)
        $messages = $this->buildContext($conversation, $options);

        // RAG: Search and inject context if enabled
        $ragResult = null;
        if ($this->ragService && $this->bot->enable_knowledge_base) {
            $ragResult = $this->ragService->getContextForMessage(
                $this->bot,
                $userMessage,
                $options['rag_max_tokens'] ?? 2000
            );

            // Inject RAG context before user message if found
            if (! empty($ragResult['context'])) {
                // Insert RAG context as system message before the last user message
                array_splice($messages, -1, 0, [[
                    'role' => 'system',
                    'content' => $ragResult['context'],
                ]]);
            }
        }

        // ส่ง request ไปยัง AI
        $startTime = microtime(true);
        $response = $this->aiService->chat($messages, $this->getAiOptions($options));
        $responseTime = (microtime(true) - $startTime) * 1000;

        if (! $response['success']) {
            // บันทึก error
            $this->safeLogUsage(
                $conversation,
                ['messages' => $messages],
                $response,
                $responseTime,
                'error',
                $response['error'] ?? 'Unknown error'
            );

            return [
                'success' => false,
                'error' => $response['error'] ?? 'AI request failed',
            ];
        }

        // AI ตอบกลับมา "สำเร็จ" แต่เนื้อหาว่าง (เกิดได้กับโมเดล reasoning ที่ใช้โควตา token ไปกับการคิดจนหมด)
        // ถือเป็นความล้มเหลว: ไม่บันทึกข้อความว่างลงประวัติ (รอบถัดไปผู้ให้บริการบางรายปฏิเสธประวัติที่มีข้อความว่าง)
        // และให้ผู้เรียกส่งข้อความขออภัยแทนการส่งข้อความว่างให้ลูกค้า
        if (trim((string) ($response['content'] ?? '')) === '') {
            $this->safeLogUsage(
                $conversation,
                ['messages' => $messages],
                $response,
                $responseTime,
                'error',
                'AI returned an empty reply'
            );

            return [
                'success' => false,
                'error' => 'AI returned an empty reply',
            ];
        }

        // บันทึกคำตอบจาก AI
        $assistantMessage = $conversation->addMessage('assistant', $response['content'], [
            'tokens_used' => $response['usage']['total_tokens'] ?? 0,
            'model_used' => $this->bot->model->model_identifier,
            'provider_used' => $this->bot->provider->display_name,
            'response_time_ms' => $responseTime,
        ]);

        // บันทึก usage log
        $this->safeLogUsage(
            $conversation,
            ['messages' => $messages],
            $response,
            $responseTime,
            'success'
        );

        // Log RAG usage if applicable
        if ($ragResult && ! empty($ragResult['chunks_used']) && $ragResult['chunks_used']->isNotEmpty()) {
            try {
                $this->ragService->logUsage(
                    $conversation,
                    $assistantMessage,
                    $userMessage,
                    $ragResult
                );
            } catch (\Throwable $e) {
                Log::warning('ConversationManager: บันทึกการใช้คลังความรู้ไม่สำเร็จ', [
                    'conversation_id' => $conversation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'success' => true,
            'message' => $response['content'],
            'tokens_used' => $response['usage']['total_tokens'] ?? 0,
            'finish_reason' => $response['finish_reason'] ?? 'stop',
            'rag_used' => $ragResult && ! empty($ragResult['context']),
            'rag_chunks' => $ragResult ? $ragResult['stats']['chunks_retrieved'] : 0,
        ];
    }

    /**
     * บันทึก usage log โดยไม่ให้ความผิดพลาดของการบันทึกไปขวางการส่งคำตอบให้ลูกค้า
     *
     * 🩹 (2026-12-16) การบันทึกเป็นงานเสริม ถ้าพัง (DB/คอลัมน์/สิทธิ์เมธอด) ต้องเขียน log แล้วไปต่อ
     */
    private function safeLogUsage(
        AiConversation $conversation,
        array $request,
        array $response,
        float $responseTimeMs,
        string $status = 'success',
        ?string $errorMessage = null
    ): void {
        try {
            $this->aiService->logUsage($conversation, $request, $response, $responseTimeMs, $status, $errorMessage);
        } catch (\Throwable $e) {
            Log::warning('ConversationManager: บันทึก AI usage log ไม่สำเร็จ', [
                'conversation_id' => $conversation->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * สร้าง context สำหรับส่งไปยัง AI
     */
    private function buildContext(AiConversation $conversation, array $options): array
    {
        $messages = [];

        // เพิ่ม system prompt
        // extra_system_prompt = กติกาเฉพาะช่องทาง (เช่น LINE ไม่แสดง markdown) ที่ผู้เรียกแนบมา
        // ต่อท้ายคำสั่งของบอทเป็นข้อความ system ก้อนเดียว (ผู้ให้บริการบางรายรับ system ได้ก้อนเดียว)
        $systemPrompt = trim((string) ($this->bot->system_prompt ?? ''));
        $extraSystemPrompt = trim((string) ($options['extra_system_prompt'] ?? ''));
        if ($extraSystemPrompt !== '') {
            $systemPrompt = $systemPrompt === '' ? $extraSystemPrompt : $systemPrompt."\n\n".$extraSystemPrompt;
        }

        if ($systemPrompt !== '') {
            $messages[] = [
                'role' => 'system',
                'content' => $systemPrompt,
            ];
        }

        // ดึงข้อความล่าสุด (จำกัดจำนวนตาม context_size)
        $contextSize = $options['context_size'] ?? $this->getOptimalContextSize();
        $contextSize = max(1, min((int) $contextSize, self::MAX_CONTEXT_MESSAGES));

        $recentMessages = $conversation->messages()
            // messages() เรียงเก่า→ใหม่มาแล้ว ต้องใช้ reorder() ไม่งั้นได้ข้อความเก่าสุดแทนข้อความล่าสุด
            ->reorder('created_at', 'desc')
            // คำถามกับคำตอบมักถูกบันทึกในวินาทีเดียวกัน — เรียงด้วย created_at อย่างเดียวลำดับจะสลับได้
            // (AI เห็นคำตอบมาก่อนคำถาม หรือข้อความล่าสุดไม่ใช่ของลูกค้า) จึงต้องเรียง id กำกับ
            ->orderBy('id', 'desc')
            ->limit($contextSize)
            ->get()
            ->reverse()
            // ตัดหัวตรงคำตอบพอดี = AI เห็นคำตอบที่ไม่มีคำถาม → เริ่มที่ข้อความของลูกค้าเสมอ
            ->skipUntil(fn (AiMessage $message) => $message->role === 'user')
            ->values();

        foreach ($recentMessages as $message) {
            if (in_array($message->role, ['user', 'assistant'])) {
                $messages[] = [
                    'role' => $message->role,
                    'content' => $message->content,
                ];
            }
        }

        // ถ้ามี RAG context ให้เพิ่มเข้าไป
        if ($this->bot->enable_knowledge_base && ! empty($options['rag_context'])) {
            $messages[] = [
                'role' => 'system',
                'content' => "Context from knowledge base:\n".$options['rag_context'],
            ];
        }

        return $messages;
    }

    /**
     * รับ AI options จาก bot profile
     */
    private function getAiOptions(array $overrides = []): array
    {
        // ตัวเลือกที่ใช้ภายใน ConversationManager เอง ไม่ใช่พารามิเตอร์ของโมเดล → ไม่ส่งต่อให้ผู้ให้บริการ AI
        unset($overrides['extra_system_prompt']);

        return array_merge([
            'temperature' => $this->bot->temperature ?? 0.7,
            'max_tokens' => $this->bot->max_tokens ?? 2000,
            'top_p' => $this->bot->top_p ?? 1,
            'frequency_penalty' => $this->bot->frequency_penalty ?? 0,
            'presence_penalty' => $this->bot->presence_penalty ?? 0,
        ], $overrides);
    }

    /**
     * คำนวณ context size ที่เหมาะสม
     */
    private function getOptimalContextSize(): int
    {
        $contextWindow = $this->bot->model->context_window ?? 4096;

        // ใช้ 70% ของ context window สำหรับ history
        // ที่เหลือเผื่อไว้สำหรับ response
        return (int) floor(($contextWindow * 0.7) / 200); // สมมติแต่ละข้อความใช้ ~200 tokens
    }

    /**
     * สรุปบทสนทนา (สำหรับ title)
     */
    public function summarizeConversation(AiConversation $conversation): ?string
    {
        $firstMessages = $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->limit(2)
            ->get();

        if ($firstMessages->isEmpty()) {
            return null;
        }

        $summary = $firstMessages->pluck('content')->implode(' ');

        return mb_substr($summary, 0, 50).(mb_strlen($summary) > 50 ? '...' : '');
    }

    /**
     * ล้าง context เก่า (prune old messages)
     */
    public function pruneOldMessages(AiConversation $conversation, int $keepLast = 50): int
    {
        $allMessages = $conversation->messages()->reorder('created_at', 'desc')->orderBy('id', 'desc')->get();

        if ($allMessages->count() <= $keepLast) {
            return 0;
        }

        $messagesToDelete = $allMessages->skip($keepLast)->pluck('id');

        return AiMessage::whereIn('id', $messagesToDelete)->delete();
    }

    /**
     * Archive conversation
     */
    public function archiveConversation(AiConversation $conversation): void
    {
        $conversation->archive();
    }

    /**
     * ดึงสถิติของบทสนทนา
     */
    public function getConversationStats(AiConversation $conversation): array
    {
        return [
            'total_messages' => $conversation->total_messages,
            'total_tokens' => $conversation->total_tokens,
            'total_cost' => $conversation->total_cost,
            'duration_minutes' => $conversation->started_at
                ? $conversation->started_at->diffInMinutes($conversation->last_message_at ?? now())
                : 0,
            'avg_response_time' => $conversation->getAverageResponseTime(),
            'user_messages' => $conversation->userMessages()->count(),
            'assistant_messages' => $conversation->assistantMessages()->count(),
        ];
    }

    /**
     * ค้นหาบทสนทนาที่มี user_id หรือ line_user_id
     */
    public function findActiveConversation(?int $userId, ?string $lineUserId): ?AiConversation
    {
        $query = AiConversation::where('bot_profile_id', $this->bot->id)
            ->where('status', 'active');

        if ($userId) {
            $query->where('user_id', $userId);
        } elseif ($lineUserId) {
            $query->where('line_user_id', $lineUserId);
        } else {
            return null;
        }

        return $query->orderBy('last_message_at', 'desc')->first();
    }

    /**
     * สร้างหรือหาบทสนทนาที่มีอยู่
     */
    public function findOrCreateConversation(?User $user = null, ?string $lineUserId = null): AiConversation
    {
        $existing = $this->findActiveConversation($user?->id, $lineUserId);

        if ($existing) {
            return $existing;
        }

        return $this->startConversation($user, $lineUserId);
    }
}
