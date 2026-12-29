<?php

namespace Tests\Feature;

use App\Models\FortuneTellingSetting;
use App\Models\LineBotAiSetting;
use App\Services\AI\GoogleGeminiService;
use App\Services\FortuneAIService;
use App\Services\LineBotAiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ทุกจุดที่คุยกับ Gemini ต้องส่งคำตอบครบทุกชิ้น ไม่ใช่แค่ชิ้นแรก
 *
 * ต้องใช้ MySQL (RefreshDatabase)
 */
class GeminiWholeAnswerTest extends TestCase
{
    use RefreshDatabase;

    private const WHOLE = 'การเปิดร้าน e-commerce เริ่มที่เมนูร้านค้าค่ะ';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [
                ['text' => 'คิดในใจก่อนตอบ', 'thought' => true],
                ['text' => 'การเปิดร้าน e'],
                ['text' => '-commerce เริ่มที่เมนูร้านค้าค่ะ'],
            ]], 'finishReason' => 'STOP']],
            'usageMetadata' => ['totalTokenCount' => 15],
        ])]);
    }

    #[DataProvider('callers')]
    public function test_every_caller_returns_the_whole_answer(\Closure $ask): void
    {
        $this->assertSame(self::WHOLE, $ask());
        Http::assertSentCount(1);
    }

    /** @return array<string, array{0: \Closure}> */
    public static function callers(): array
    {
        $model = 'gemini-3.5-flash-lite';
        $call = fn (object $service, string $method, array $args): array => (new \ReflectionMethod($service, $method))->invokeArgs($service, $args);
        $fortune = function () use ($model): FortuneAIService {
            $service = new FortuneAIService(new FortuneTellingSetting);
            foreach (['provider' => 'gemini', 'model' => $model, 'apiKey' => 'secret'] as $name => $value) {
                (new \ReflectionProperty(FortuneAIService::class, $name))->setValue($service, $value);
            }

            return $service;
        };

        return [
            'คำทำนาย' => [fn () => $call($fortune(), 'callGemini', ['ถาม'])['response']],
            'แชทที่มีประวัติ' => [fn () => $call($fortune(), 'callChatGeminiWithHistory', ['ถาม', 'ระบบ', 'secret', $model, [], []])['response']],
            'แชทส่งรูป' => [fn () => $fortune()->chatWithImageGemini('data:image/png;base64,iVBORw0KGgo=', 'ระบบ', 'ถาม', 'secret', $model, ['bypass_vision_gate' => true])['response']],
            'หน้าทดลองของแอดมิน' => [fn () => $call($fortune(), 'playgroundGemini', [[['role' => 'user', 'content' => 'ถาม']], []])['response']],
            'บอท LINE OA' => [fn () => $call(
                new LineBotAiService((new LineBotAiSetting)->forceFill(['model' => $model, 'api_key' => 'secret', 'temperature' => 0.7, 'max_tokens' => 300])),
                'callGemini',
                [[['role' => 'user', 'content' => 'ถาม']]],
            )['message']],
            'บริการ AI กลาง' => [function () use ($model) {
                config(['services.google.api_key' => 'secret']);

                return (new GoogleGeminiService)->generate('ถาม', ['model' => $model])['content'];
            }],
        ];
    }
}
