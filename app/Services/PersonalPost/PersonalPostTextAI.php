<?php

namespace App\Services\PersonalPost;

use App\Models\AiApiKey;
use App\Services\FortuneAIService;
use App\Support\SafeLog;
use Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * เรียก AI เขียนข้อความให้โพสต์ส่วนตัว — ใช้คีย์จาก AI Pool เดิม แต่ส่ง system message ของงานเขียนเอง
 *
 * 🚨 ห้ามย้ายกลับไปเรียกผ่าน {@see FortuneAIService::generateWithRetryAndFallback()}
 *    ทางนั้นห่อทุกคำสั่งด้วยบท "แม่หมอจันทรา" + เทมเพลตดูดวง ซึ่งมีกฎว่างานนอกเรื่อง
 *    ("แปลภาษา/สรุปให้/เขียนให้") ห้ามให้เนื้อหา ต้องดึงกลับเรื่องดวง
 *    ผลจริงบน prod 2026-11-12 ถึง 2026-12-25: บทความ 176 จาก 176 โพสต์เป็นคำพูดแม่หมอ
 *    ("แม่หมอช่วยเขียนโพสต์ข่าวให้ไม่ได้ … บอกวันเดือนปีเกิดมาได้เลย") เลือกหัวข้อไม่ได้ JSON
 *    และ prompt ภาพ 150 จาก 176 ใบตกไปใช้ prompt ตายตัว
 *    อีกทั้งตัวกรองคำตอบของแม่หมอแก้ "ครับ/ผมว่า" เป็น "ค่ะ/แม่หมอว่า" และทิ้งคำตอบที่มีคำว่า prompt
 */
class PersonalPostTextAI
{
    /** purpose ของคีย์ที่ใช้ได้ — คีย์สงวน (sensitive / บิล 39-99 / chat_paid / tts) ห้ามหยิบ */
    protected const KEY_PURPOSES = ['chat', 'prediction'];

    protected const KEYS_PER_PROVIDER = 3;

    /** เผื่อ token ที่โมเดลใช้คิดก่อนตอบด้วย (บทความจริงใช้ราว 1,500) */
    protected const MAX_OUTPUT_TOKENS = 4000;

    /** วินาทีต่อครั้ง — ปกติตอบใน 5-15 วิ และงานจากหน้าเว็บมีเพดาน 20 นาทีต่อ 4 ช่อง */
    protected const TIMEOUT = 60;

    /**
     * ถาม AI — ลองผู้ให้บริการที่เลือกก่อน คีย์ล้มก็ไล่คีย์ถัดไป แล้วข้ามไปอีกค่าย
     *
     * @param  string  $system  บทบาทและกติกาของงาน
     * @param  string  $prompt  คำสั่งงาน
     * @param  string  $preferredProvider  gemini | openai
     * @param  string  $context  ชื่องาน (ลง log การใช้คีย์)
     * @return array{0:string, 1:string} [ข้อความ, provider]
     *
     * @throws Exception เมื่อไม่มีคีย์ไหนตอบได้
     */
    public function ask(string $system, string $prompt, string $preferredProvider, string $context): array
    {
        $providers = array_values(array_unique([$preferredProvider, 'openai', 'gemini']));
        $errors = [];

        foreach ($providers as $provider) {
            foreach ($this->keysFor($provider) as $key) {
                $startedAt = microtime(true);
                try {
                    $answer = $provider === 'openai'
                        ? $this->callOpenAi($key, $system, $prompt)
                        : $this->callGemini($key, $system, $prompt);
                } catch (Throwable $e) {
                    // ไม่นับเป็น error ของคีย์: คีย์ชุดนี้บอทดูดวงใช้ร่วมอยู่ งานโพสต์ต้องไม่ทำให้คีย์ถูกพัก
                    $error = SafeLog::redactSecrets($e->getMessage());
                    $errors[] = "{$provider}#{$key->id}: ".mb_substr($error, 0, 150);
                    Log::info('PersonalPost: คีย์ AI ข้อความล้ม → ลองคีย์ถัดไป', [
                        'context' => $context,
                        'provider' => $provider,
                        'key_id' => $key->id,
                        'error' => mb_substr($error, 0, 200),
                    ]);

                    continue;
                }

                $this->recordUsage($key, $answer, $startedAt, $context);

                return [$answer['text'], $provider];
            }
        }

        throw new Exception($errors === []
            ? 'ไม่มีคีย์ AI ข้อความที่พร้อมใช้ (OpenAI/Gemini) — เพิ่มหรือทดสอบคีย์ใน AI Key Pool'
            : 'AI ข้อความล้มทุกคีย์: '.implode(' | ', $errors));
    }

    /**
     * คีย์ที่พร้อมใช้ของค่ายนั้น (เปิดอยู่ + เทสต์ผ่าน + ไม่ติดพัก)
     *
     * @return iterable<AiApiKey>
     */
    protected function keysFor(string $provider): iterable
    {
        return AiApiKey::forProvider($provider)
            ->available()
            ->where(fn ($q) => $q->whereNull('purpose')->orWhereIn('purpose', self::KEY_PURPOSES))
            ->orderByDesc('priority')
            ->orderBy('id')
            ->limit(self::KEYS_PER_PROVIDER)
            ->get();
    }

    /**
     * OpenAI Responses API
     *
     * @return array{text:string, model:string, input:int, output:int}
     */
    protected function callOpenAi(AiApiKey $key, string $system, string $prompt): array
    {
        $model = (string) $key->resolveModel();
        $payload = [
            'model' => $model,
            'instructions' => $system,
            'input' => $prompt,
            'max_output_tokens' => self::MAX_OUTPUT_TOKENS,
        ];
        // รุ่นที่คิดก่อนตอบเท่านั้นที่รับ reasoning (gpt-4o ส่งไปจะโดน 400)
        if (preg_match('/^(gpt-[5-9]|o[1-9])/i', $model) === 1) {
            $payload['reasoning'] = ['effort' => 'low'];
        }

        $baseUrl = rtrim($key->resolveBaseUrl() ?: 'https://api.openai.com/v1', '/');
        $response = Http::timeout(self::TIMEOUT)
            ->withToken($key->api_key)
            ->post("{$baseUrl}/responses", $payload);
        $this->assertOk($response);

        // ตัดจบกลางคัน = บทความขาดท่อน / JSON ไม่ครบ → ใช้ไม่ได้
        if ($response->json('status') === 'incomplete') {
            throw new Exception('คำตอบไม่จบ ('.$response->json('incomplete_details.reason', 'ไม่ทราบสาเหตุ').')');
        }

        $text = '';
        foreach ((array) $response->json('output', []) as $item) {
            foreach ((array) ($item['content'] ?? []) as $part) {
                if (($part['type'] ?? '') === 'output_text') {
                    $text .= (string) ($part['text'] ?? '');
                }
            }
        }

        return [
            'text' => $this->requireText($text),
            'model' => $model,
            'input' => (int) $response->json('usage.input_tokens', 0),
            'output' => (int) $response->json('usage.output_tokens', 0),
        ];
    }

    /**
     * Gemini generateContent — คีย์ส่งทาง header ไม่ฝังใน URL
     *
     * @return array{text:string, model:string, input:int, output:int}
     */
    protected function callGemini(AiApiKey $key, string $system, string $prompt): array
    {
        $model = (string) $key->resolveModel();
        $baseUrl = rtrim($key->resolveBaseUrl() ?: 'https://generativelanguage.googleapis.com/v1beta', '/');
        $response = Http::timeout(self::TIMEOUT)
            ->withHeaders(['x-goog-api-key' => $key->api_key])
            ->post("{$baseUrl}/models/{$model}:generateContent", [
                'system_instruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['maxOutputTokens' => self::MAX_OUTPUT_TOKENS],
            ]);
        $this->assertOk($response);

        if ($response->json('candidates.0.finishReason') === 'MAX_TOKENS') {
            throw new Exception('คำตอบไม่จบ (MAX_TOKENS)');
        }

        $text = '';
        foreach ((array) $response->json('candidates.0.content.parts', []) as $part) {
            // ส่วนที่เป็นความคิดของโมเดลไม่ใช่คำตอบ
            if (empty($part['thought'])) {
                $text .= (string) ($part['text'] ?? '');
            }
        }

        return [
            'text' => $this->requireText($text),
            'model' => $model,
            'input' => (int) $response->json('usageMetadata.promptTokenCount', 0),
            'output' => (int) $response->json('usageMetadata.candidatesTokenCount', 0)
                + (int) $response->json('usageMetadata.thoughtsTokenCount', 0),
        ];
    }

    protected function assertOk(Response $response): void
    {
        if (! $response->successful()) {
            throw new Exception('HTTP '.$response->status().' '.$response->json('error.message', 'ไม่ทราบสาเหตุ'));
        }
    }

    protected function requireText(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            throw new Exception('AI ไม่ตอบข้อความ');
        }

        return $text;
    }

    /**
     * ลงยอดใช้คีย์ — บันทึกไม่ได้ก็ไม่ทิ้งคำตอบที่จ่ายเงินไปแล้ว
     *
     * @param  array{text:string, model:string, input:int, output:int}  $answer
     */
    protected function recordUsage(AiApiKey $key, array $answer, float $startedAt, string $context): void
    {
        try {
            $key->recordUsage(
                $answer['input'],
                $answer['output'],
                $answer['model'],
                (int) round((microtime(true) - $startedAt) * 1000),
                $context
            );
        } catch (Throwable $e) {
            Log::info('PersonalPost: บันทึกยอดใช้คีย์ไม่สำเร็จ', ['key_id' => $key->id, 'error' => $e->getMessage()]);
        }
    }
}
