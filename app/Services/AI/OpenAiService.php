<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAiService extends BaseAiService
{
    /**
     * ส่ง chat completion request
     */
    public function chat(array $messages, array $options = []): array
    {
        $startTime = microtime(true);

        try {
            $response = Http::timeout($options['timeout'] ?? 120)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$this->getApiKey(),
                    'Content-Type' => 'application/json',
                ])
                ->post($this->getEndpoint().'/chat/completions', $this->buildChatPayload($messages, $options));

            $responseTime = (microtime(true) - $startTime) * 1000;

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'success' => true,
                    'content' => $data['choices'][0]['message']['content'] ?? '',
                    'finish_reason' => $data['choices'][0]['finish_reason'] ?? 'stop',
                    'usage' => $data['usage'] ?? [],
                    'response_time_ms' => $responseTime,
                    'raw_response' => $data,
                ];
            } else {
                $error = $response->json();

                return [
                    'success' => false,
                    'error' => $error['error']['message'] ?? 'Unknown error',
                    'error_type' => $error['error']['type'] ?? 'api_error',
                    'response_time_ms' => $responseTime,
                ];
            }
        } catch (\Exception $e) {
            Log::error('OpenAI API Error', [
                'error' => $e->getMessage(),
                'model' => $this->model->model_identifier,
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'error_type' => 'exception',
                'response_time_ms' => (microtime(true) - $startTime) * 1000,
            ];
        }
    }

    /**
     * จำนวน token ขั้นต่ำของรุ่น reasoning — token ที่ใช้คิดนับรวมใน max_completion_tokens
     * ถ้าให้น้อย (เช่น 500 ตามค่าบอทเดิม) โมเดลอาจคิดจนหมดโควต้าแล้วตอบกลับมาเป็นข้อความว่าง
     */
    private const REASONING_MIN_COMPLETION_TOKENS = 2000;

    /**
     * สร้าง body ของ /chat/completions ให้ตรงกับชนิดโมเดล
     *
     * 🩹 (2026-12-16) รุ่น reasoning ของ OpenAI (GPT-5/GPT-6 เช่น gpt-6-luna, o-series)
     *   ปฏิเสธ max_tokens และ temperature ≠ 1 (400) — ต้องส่ง max_completion_tokens + reasoning_effort
     *   แบบเดียวกับ AiConversationService ที่ใช้ gpt-6-luna บน production อยู่แล้ว
     */
    public function buildChatPayload(array $messages, array $options = []): array
    {
        $payload = [
            'model' => $this->model->model_identifier,
            'messages' => $this->formatMessages($messages),
        ];

        if ($this->isReasoningModel()) {
            $payload['max_completion_tokens'] = max(
                (int) ($options['max_tokens'] ?? 0),
                self::REASONING_MIN_COMPLETION_TOKENS
            );
            $payload['reasoning_effort'] = $this->config['reasoning_effort'] ?? 'low';

            return $payload;
        }

        return $payload + [
            'temperature' => $options['temperature'] ?? 0.7,
            'max_tokens' => $options['max_tokens'] ?? 2000,
            'top_p' => $options['top_p'] ?? 1,
            'frequency_penalty' => $options['frequency_penalty'] ?? 0,
            'presence_penalty' => $options['presence_penalty'] ?? 0,
        ];
    }

    /**
     * เป็นรุ่น reasoning ของ OpenAI หรือไม่ (เฉพาะ provider openai — deepseek/google/meta ที่ใช้คลาสนี้ไม่เกี่ยว)
     */
    private function isReasoningModel(): bool
    {
        if ($this->provider->name !== 'openai') {
            return false;
        }

        $model = strtolower((string) $this->model->model_identifier);

        return (bool) preg_match('/^(gpt-5|gpt-6|o1|o3|o4)/', $model);
    }

    /**
     * ส่ง chat แบบ streaming
     */
    public function chatStream(array $messages, array $options, callable $callback): array
    {
        // TODO: Implement streaming
        // OpenAI supports Server-Sent Events (SSE)

        return [
            'success' => false,
            'error' => 'Streaming not implemented yet',
        ];
    }

    /**
     * สร้าง embeddings
     */
    public function createEmbedding(string $text): array
    {
        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$this->getApiKey(),
                    'Content-Type' => 'application/json',
                ])
                ->post($this->getEndpoint().'/embeddings', [
                    'model' => 'text-embedding-3-small', // หรือ text-embedding-ada-002
                    'input' => $text,
                ]);

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'success' => true,
                    'embedding' => $data['data'][0]['embedding'] ?? [],
                    'tokens' => $data['usage']['total_tokens'] ?? 0,
                ];
            } else {
                return [
                    'success' => false,
                    'error' => $response->json()['error']['message'] ?? 'Unknown error',
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * ทดสอบการเชื่อมต่อ
     */
    public function testConnection(): array
    {
        if (! $this->hasApiKey()) {
            return [
                'success' => false,
                'message' => 'ไม่พบ API Key',
            ];
        }

        try {
            // ทดสอบด้วยการ list models
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$this->getApiKey(),
                ])
                ->get($this->getEndpoint().'/models');

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'เชื่อมต่อ OpenAI สำเร็จ',
                    'details' => [
                        'models_available' => count($response->json()['data'] ?? []),
                    ],
                ];
            } else {
                $error = $response->json();

                return [
                    'success' => false,
                    'message' => $error['error']['message'] ?? 'Connection failed',
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด: '.$e->getMessage(),
            ];
        }
    }
}
