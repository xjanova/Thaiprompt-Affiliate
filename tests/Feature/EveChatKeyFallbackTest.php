<?php

namespace Tests\Feature;

use App\Models\AiApiKey;
use App\Models\FortuneTellingSetting;
use App\Services\FortuneAIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * น้อง Eve หน้าเว็บขัดข้อง (2026-12-19) — chatWithCustomSystemPrompt(providerOverride: 'gemini')
 *
 * prod: แชทหลักตั้งเป็น anthropic/claude-haiku (คีย์เครดิตหมด) · Eve override เป็น gemini ไม่ระบุ model
 *   - เดิมหยิบ first() ของ gemini แบบไม่ดู purpose → ได้คีย์ tts หรือคีย์ที่ Google ตัด free tier (403)
 *     แล้วยอมแพ้ทันที → Eve ถอยไปพูลหลัก = anthropic เครดิตหมด → "ระบบขัดข้องชั่วคราว"
 *   - เดิมไม่ระบุ model → ใช้ claude-haiku ของแชทหลักยิงเข้า Gemini (พังต่อให้คีย์ดี)
 *
 * ต้องใช้ MySQL (RefreshDatabase)
 */
class EveChatKeyFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
    }

    /** แชทหลักแบบ prod: anthropic + claude-haiku */
    private function settings(): FortuneTellingSetting
    {
        return new class extends FortuneTellingSetting
        {
            public function getChatAIProvider(): string
            {
                return 'anthropic';
            }

            public function getChatAIModel(): string
            {
                return 'claude-haiku-5-5';
            }

            public function getChatAIApiKey(): ?string
            {
                return 'anthropic-key-no-credit';
            }
        };
    }

    private function key(string $name, string $purpose, int $priority, string $secret, ?string $model = 'gemini-3.5-flash-lite'): AiApiKey
    {
        return AiApiKey::create([
            'name' => $name,
            'provider' => 'gemini',
            'model' => $model,
            'api_key' => $secret,
            'is_active' => true,
            'priority' => $priority,
            'purpose' => $purpose,
            'last_test_passed_at' => now(),
        ]);
    }

    private function geminiOk(string $text): array
    {
        return [
            'candidates' => [['content' => ['parts' => [['text' => $text]]], 'finishReason' => 'STOP']],
            'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5, 'totalTokenCount' => 15],
        ];
    }

    public function test_override_skips_tts_key_and_moves_past_a_key_google_refuses(): void
    {
        // คีย์ tts priority สูงสุด — ห้ามถูกหยิบมาแชท
        $this->key('tts', 'tts', 90, 'tts-secret', 'gemini-3.8-flash-tts');
        // คีย์แชทที่ Google ตัด free tier (มาก่อนเพราะ priority สูงกว่า)
        $refused = $this->key('refused', 'chat', 60, 'refused-secret');
        $this->key('good', 'chat', 50, 'good-secret');

        Http::fake(function (Request $request) {
            if (! str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                return Http::response([], 500);
            }

            return match ($request->header('x-goog-api-key')[0] ?? '') {
                'refused-secret' => Http::response(['error' => [
                    'code' => 403,
                    'message' => 'The Gemini API free tier is not available for this project.',
                    'status' => 'PERMISSION_DENIED',
                ]], 403),
                'good-secret' => Http::response($this->geminiOk('สวัสดีค่ะ น้อง Eve เองค่ะ')),
                default => Http::response(['error' => ['code' => 400, 'message' => 'wrong key used']], 400),
            };
        });

        $result = (new FortuneAIService($this->settings()))->chatWithCustomSystemPrompt(
            systemMessage: 'คุณคือน้อง Eve',
            userMessage: 'สวัสดีค่ะ',
            config: ['temperature' => 0.6, 'max_tokens' => 320],
            providerOverride: 'gemini',
        );

        $this->assertStringContainsString('น้อง Eve', (string) ($result['response'] ?? ''));

        // ไม่เคยใช้คีย์ tts · ไม่ยิง anthropic · model ที่ยิงเป็นของคีย์ ไม่ใช่ claude-haiku ของแชทหลัก
        Http::assertNotSent(fn (Request $r) => ($r->header('x-goog-api-key')[0] ?? '') === 'tts-secret');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'api.anthropic.com'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'claude-haiku'));
        Http::assertSent(fn (Request $r) => ($r->header('x-goog-api-key')[0] ?? '') === 'good-secret'
            && str_contains($r->url(), '/models/gemini-3.5-flash-lite:generateContent'));

        // คีย์ที่ถูกปฏิเสธถูกบันทึก error ให้ Pool รู้
        $this->assertNotNull($refused->fresh()->last_error_at);
    }

    public function test_every_candidate_failing_still_throws_so_the_caller_can_fall_back(): void
    {
        $this->key('refused', 'chat', 50, 'refused-secret');

        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => [
            'code' => 403,
            'message' => 'The Gemini API free tier is not available for this project.',
        ]], 403)]);

        $this->expectException(\Throwable::class);

        (new FortuneAIService($this->settings()))->chatWithCustomSystemPrompt(
            systemMessage: 'คุณคือน้อง Eve',
            userMessage: 'สวัสดีค่ะ',
            providerOverride: 'gemini',
        );
    }

    public function test_explicit_api_key_override_still_uses_that_key_once(): void
    {
        $this->key('pool', 'chat', 50, 'pool-secret');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiOk('ได้ค่ะ'))]);

        (new FortuneAIService($this->settings()))->chatWithCustomSystemPrompt(
            systemMessage: 'คุณคือน้อง Eve',
            userMessage: 'สวัสดีค่ะ',
            providerOverride: 'gemini',
            modelOverride: 'gemini-3.8-flash',
            apiKeyOverride: 'admin-secret',
        );

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => ($r->header('x-goog-api-key')[0] ?? '') === 'admin-secret'
            && str_contains($r->url(), '/models/gemini-3.8-flash:generateContent'));
    }

    /**
     * คำตอบขาดกลางประโยค ("การเปิดร้าน e") เจอจริงบนเว็บ 2026-12-27
     * Gemini 3+ ปิด thinking ไม่ได้ และส่วนที่คิดนับรวมในเพดานเดียวกับคำตอบ
     */
    public function test_eve_keeps_room_for_the_answer_when_the_model_thinks_first(): void
    {
        $expected = [
            'gemini-3.8-flash' => ['thinkingLevel' => 'low'],
            'gemini-3.5-flash-lite' => ['thinkingLevel' => 'minimal'],
        ];
        foreach ($expected as $model => $thinking) {
            Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiOk('ได้ค่ะ'))]);
            $this->chatWith($model, ['max_tokens' => 700, 'short_thinking' => true]);

            Http::assertSent(fn (Request $r) => str_contains($r->url(), "/models/{$model}:")
                && $r['generationConfig']['thinkingConfig'] === $thinking
                && $r['generationConfig']['maxOutputTokens'] > 700);
        }
    }

    /** Gemini ส่งคำตอบมาหลายชิ้น — เคยอ่านแค่ชิ้นแรก ลูกค้าเห็นแค่ "การเปิดร้าน e" */
    public function test_answer_sent_in_several_parts_reaches_the_customer_whole(): void
    {
        $answer = $this->geminiOk('');
        $answer['candidates'][0]['content']['parts'] = [
            ['text' => 'ผู้ใช้ถามเรื่องเปิดร้าน', 'thought' => true],
            ['text' => 'การเปิดร้าน e'],
            ['text' => '-commerce ให้ไปที่หน้าเปิดร้านค่ะ', 'thoughtSignature' => 'abc'],
            ['text' => '', 'thoughtSignature' => 'def'],
        ];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($answer)]);

        $result = $this->chatWith('gemini-3.5-flash-lite', ['max_tokens' => 700, 'short_thinking' => true]);

        $this->assertSame('การเปิดร้าน e-commerce ให้ไปที่หน้าเปิดร้านค่ะ', $result['response']);
    }

    /** แชทดูดวงใช้ฟังก์ชันเดียวกัน ไม่ได้ขอ short_thinking → คำขอต้องเหมือนเดิมทุกอย่าง */
    public function test_other_callers_send_the_same_request_as_before(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiOk('ได้ค่ะ'))]);
        $this->chatWith('gemini-3.8-flash', ['max_tokens' => 700]);

        Http::assertSent(fn (Request $r) => $r['generationConfig']['maxOutputTokens'] === 700
            && ! isset($r['generationConfig']['thinkingConfig']));
    }

    /** @param  array<string,mixed>  $config */
    private function chatWith(string $model, array $config): array
    {
        return (new FortuneAIService($this->settings()))->chatWithCustomSystemPrompt(
            systemMessage: 'คุณคือน้อง Eve',
            userMessage: 'อยากเปิดร้าน e-commerce ต้องทำยังไง',
            config: $config,
            providerOverride: 'gemini',
            modelOverride: $model,
            apiKeyOverride: 'admin-secret',
        );
    }
}
