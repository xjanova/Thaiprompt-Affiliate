<?php

namespace Tests\Feature;

use App\Models\AiApiKey;
use App\Models\FortuneTellingSetting;
use App\Services\FortuneAIService;
use App\Services\LineAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * โควตา Gemini เต็มชั่วคราว = พักคีย์แป๊บเดียว ไม่ใช่เครดิตหมด
 *
 * เจอจริง 2026-12-27: คีย์ถูกปิดจนถึงรอบตรวจรายชั่วโมง และแอดมินได้แจ้งเตือน "billing error" ผิดเรื่อง
 *
 * ต้องใช้ MySQL (RefreshDatabase)
 */
class AiApiKeyTemporaryQuotaTest extends TestCase
{
    use RefreshDatabase;

    private const QUOTA = 'You exceeded your current quota, please check your plan and billing details. '
        .'For more information on this error, head to: https://aistudio.google.com/docs/rate-limits.';

    private const BUSY = 'This model is currently experiencing high demand. Spikes in demand are usually temporary. Please try again later.';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
    }

    private function key(string $provider, string $model, string $secret = 'secret'): AiApiKey
    {
        return AiApiKey::create([
            'name' => $provider.'-'.$secret,
            'provider' => $provider,
            'api_key' => $secret,
            'model' => $model,
            'is_active' => true,
            'priority' => 50,
            'purpose' => 'chat',
            'last_test_passed_at' => now(),
        ]);
    }

    private function expectAlerts(int $times): void
    {
        $alert = $this->mock(LineAlertService::class);
        $alert->shouldReceive('alertSystemError')->times($times);
    }

    private function assertOnlyPaused(AiApiKey $key, int $maxSeconds): void
    {
        $key->refresh();
        $this->assertTrue((bool) $key->is_active);
        $this->assertFalse((bool) $key->is_critical);
        $this->assertSame(0, (int) $key->error_check_attempts, 'ไม่นับเป็นความผิดของคีย์');
        $this->assertNotNull($key->disabled_until);
        $this->assertTrue($key->disabled_until->isFuture());
        $this->assertTrue($key->disabled_until->lte(now()->addSeconds($maxSeconds)));
    }

    public function test_gemini_quota_only_pauses_the_key_and_sends_no_alert(): void
    {
        $this->expectAlerts(0);
        $key = $this->key('gemini', 'gemini-3.5-flash-lite');

        $key->recordSmartError('Gemini Chat API Error: '.self::QUOTA, 'gemini-3.5-flash-lite');

        $this->assertOnlyPaused($key, 60);
    }

    public function test_gemini_quota_through_the_older_entry_point_is_a_pause_too(): void
    {
        $this->expectAlerts(0);
        $chat = $this->key('gemini', 'gemini-3.5-flash-lite', 'one');
        $image = $this->key('gemini', 'gemini-3.5-flash-lite', 'two');

        $chat->recordError('Gemini API Error: '.self::QUOTA);
        // ทางแชทส่งรูปแนบเลข HTTP มาด้วย
        $image->recordError('HTTP 429: {"error": {"code": 429, "message": "'.self::QUOTA.'"}}');

        $this->assertOnlyPaused($chat, 60);
        $this->assertOnlyPaused($image, 60);
    }

    public function test_a_busy_model_never_adds_a_strike(): void
    {
        $this->expectAlerts(0);
        $key = $this->key('gemini', 'gemini-3.5-flash-lite');

        foreach (range(1, 3) as $i) {
            $key->recordSmartError('Gemini Chat API Error: '.self::BUSY);
            $this->assertOnlyPaused($key, 90);
            $key->update(['disabled_until' => null]);
        }
    }

    public function test_openai_out_of_money_still_switches_the_key_off_and_alerts(): void
    {
        $this->expectAlerts(1);
        $key = $this->key('openai', 'gpt-6-luna');

        $key->recordSmartError('OpenAI API Error: '.self::QUOTA);

        $key->refresh();
        $this->assertFalse((bool) $key->is_active);
        $this->assertTrue((bool) $key->is_critical);
    }

    public function test_gemini_with_no_prepaid_credit_left_still_switches_the_key_off(): void
    {
        $this->expectAlerts(1);
        $key = $this->key('gemini', 'gemini-3.8-flash');

        $key->recordSmartError('Gemini API Error (429): Your prepayment credits are depleted. Please go to AI Studio to manage your project and billing.');

        $key->refresh();
        $this->assertFalse((bool) $key->is_active);
        $this->assertTrue((bool) $key->is_critical);
    }

    /** ทางที่ Eve ใช้จริง: คีย์แรกโควตาเต็ม → คีย์ถัดไปตอบ และคีย์แรกแค่พัก */
    public function test_eve_moves_to_the_next_key_and_keeps_the_first_one(): void
    {
        $this->expectAlerts(0);
        $first = $this->key('gemini', 'gemini-3.5-flash-lite', 'full-secret');
        $first->update(['priority' => 90]);
        $this->key('gemini', 'gemini-3.5-flash-lite', 'good-secret');

        Http::fake(fn ($request) => $request->hasHeader('x-goog-api-key', 'full-secret')
            ? Http::response(['error' => ['code' => 429, 'message' => self::QUOTA, 'status' => 'RESOURCE_EXHAUSTED']], 429)
            : Http::response(['candidates' => [['content' => ['parts' => [['text' => 'ได้'], ['text' => 'ค่ะ']]], 'finishReason' => 'STOP']]]));

        $result = (new FortuneAIService(new FortuneTellingSetting))->chatWithCustomSystemPrompt(
            systemMessage: 'คุณคือน้อง Eve',
            userMessage: 'สวัสดีค่ะ',
            config: ['max_tokens' => 320],
            providerOverride: 'gemini',
        );

        $this->assertSame('ได้ค่ะ', $result['response']);
        $this->assertOnlyPaused($first, 60);
    }
}
