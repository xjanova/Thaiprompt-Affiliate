<?php

namespace App\Services\AI;

use App\Models\AiConversation;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;

abstract class BaseAiService
{
    protected AiProvider $provider;

    protected AiModel $model;

    protected array $config;

    public function __construct(AiProvider $provider, AiModel $model)
    {
        $this->provider = $provider;
        $this->model = $model;
        $this->config = $provider->config ?? [];
    }

    /**
     * ส่ง chat completion request
     *
     * @param  array  $messages  รูปแบบ [['role' => 'user', 'content' => '...'], ...]
     * @param  array  $options  ตัวเลือกเพิ่มเติม (temperature, max_tokens, etc.)
     * @return array ['content' => string, 'tokens' => int, 'finish_reason' => string]
     */
    abstract public function chat(array $messages, array $options = []): array;

    /**
     * ส่ง completion request แบบ streaming
     *
     * @param  callable  $callback  function($chunk) - เรียกทุกครั้งที่ได้ chunk ใหม่
     */
    abstract public function chatStream(array $messages, array $options, callable $callback): array;

    /**
     * สร้าง embeddings
     *
     * @return array vector embeddings
     */
    abstract public function createEmbedding(string $text): array;

    /**
     * ทดสอบการเชื่อมต่อ
     *
     * @return array ['success' => bool, 'message' => string, 'details' => array]
     */
    abstract public function testConnection(): array;

    /**
     * บันทึก usage log
     *
     * 🩹 (2026-12-16) เปลี่ยนเป็น public — ConversationManager เรียกเมธอดนี้จากภายนอก
     *   ตอนเป็น protected PHP โยน Error (ไม่ใช่ Exception) ทุกครั้งหลัง AI ตอบเสร็จ
     *   → catch (\Exception) ไม่ดัก → webhook LINE ตอบ 500 และลูกค้าไม่ได้รับคำตอบเลย
     */
    public function logUsage(
        AiConversation $conversation,
        array $request,
        array $response,
        float $responseTimeMs,
        string $status = 'success',
        ?string $errorMessage = null
    ): AiUsageLog {
        $promptTokens = $response['usage']['prompt_tokens'] ?? 0;
        $completionTokens = $response['usage']['completion_tokens'] ?? 0;
        $totalTokens = $response['usage']['total_tokens'] ?? ($promptTokens + $completionTokens);

        // คำนวณ cost
        $cost = $this->calculateCost($promptTokens, $completionTokens);

        return AiUsageLog::create([
            // ลูกค้า LINE ที่ไม่มีบัญชีในเว็บไม่มี user_id (คอลัมน์นี้ห้ามว่าง) → นับเป็นการใช้งานของเจ้าของบอท
            'user_id' => $conversation->user_id ?? $conversation->botProfile?->owner_id,
            'bot_profile_id' => $conversation->bot_profile_id,
            'conversation_id' => $conversation->id,
            'rental_id' => $conversation->rental_id,
            'provider_id' => $this->provider->id,
            'model_id' => $this->model->id,
            'request_type' => 'chat_completion',
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'cost' => $cost,
            'response_time_ms' => $responseTimeMs,
            'status' => $status,
            'error_message' => $errorMessage,
            'metadata' => [
                'request' => $request,
                'response' => $response,
            ],
        ]);
    }

    /**
     * คำนวณ cost จาก tokens
     */
    protected function calculateCost(int $promptTokens, int $completionTokens): float
    {
        $pricing = $this->model->pricing ?? [];

        $inputCost = ($promptTokens / 1000) * ($pricing['input'] ?? 0);
        $outputCost = ($completionTokens / 1000) * ($pricing['output'] ?? 0);

        return round($inputCost + $outputCost, 6);
    }

    /**
     * จัดรูปแบบ messages ให้เข้ากับ provider
     */
    protected function formatMessages(array $messages): array
    {
        return array_map(function ($message) {
            return [
                'role' => $message['role'],
                'content' => $message['content'],
            ];
        }, $messages);
    }

    /**
     * ตรวจสอบว่ามี API key หรือไม่
     */
    protected function hasApiKey(): bool
    {
        return $this->getApiKey() !== null;
    }

    /**
     * ดึง API key
     */
    protected function getApiKey(): ?string
    {
        // อ่านจาก config ของ provider → pool คีย์ → .env (ดู ProviderCredentials)
        $key = ProviderCredentials::apiKey($this->provider);

        return $key !== '' ? $key : null;
    }

    /**
     * ดึง API endpoint
     */
    protected function getEndpoint(): string
    {
        return ProviderCredentials::endpoint($this->provider);
    }

    /**
     * สร้าง headers สำหรับ HTTP request
     */
    protected function getHeaders(): array
    {
        return [
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * จัดการ HTTP error
     */
    protected function handleHttpError(\Throwable $e): array
    {
        return [
            'error' => true,
            'message' => $e->getMessage(),
            'code' => $e->getCode(),
        ];
    }
}
