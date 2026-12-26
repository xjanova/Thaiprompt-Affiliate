<?php

namespace Tests\Feature;

use App\Models\AiBotProfile;
use App\Models\AiConversation;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\ChatbotKeywordResponse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBotPackageSellers;
use Tests\TestCase;

/**
 * 🧪 (2026-12-25) API ทดสอบบอท POST /api/v1/chatbot/bots/{id}/test
 *
 * สิ่งที่ห้ามหลุด:
 *   1. ได้คำตอบจาก AI ด้วยค่าย โมเดล และคำสั่งของบอทตัวนั้น
 *   2. ค่า AI ถูกบันทึกในชื่อเจ้าของบอท และนับรวมในโควต้ารายวันเดียวกับแชท LINE
 *   3. AI ตอบไม่ได้ = success false พร้อมข้อความไทย ไม่มีรายละเอียดภายในหลุดออกไป
 *
 * @group chatbot
 */
class ChatbotTestBotApiTest extends TestCase
{
    use MakesBotPackageSellers, RefreshDatabase;

    private const AI = 'https://api.openai.com/v1/chat/completions';

    private User $seller;

    private AiBotProfile $bot;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seller = $this->sellerOn($this->botPackage());
        $this->bot = $this->makeBot($this->seller);
        Sanctum::actingAs($this->seller);
    }

    private function makeBot(User $owner): AiBotProfile
    {
        $provider = AiProvider::firstOrCreate(['name' => 'openai'], [
            'display_name' => 'OpenAI', 'api_endpoint' => 'https://api.openai.com/v1', 'is_active' => true,
            'config' => ['api_key' => 'sk-test-member-bot-abcdefghij'],
        ]);
        $model = AiModel::firstOrCreate(['provider_id' => $provider->id, 'model_identifier' => 'gpt-4o-mini'], [
            'display_name' => 'GPT-4o mini', 'is_active' => true,
        ]);

        return AiBotProfile::create([
            'owner_id' => $owner->id, 'provider_id' => $provider->id, 'model_id' => $model->id,
            'name' => 'coffee-bot-'.uniqid(), 'system_prompt' => 'คุณคือผู้ช่วยร้านกาแฟดอยคำ', 'max_tokens' => 4000, 'is_active' => true,
        ]);
    }

    /** @param  mixed  $ai  คำตอบของ AI (ข้อความ) หรือ response ปลอม */
    private function fakeAi($ai = 'เปิด 8 โมงเช้าทุกวันค่ะ'): void
    {
        Http::preventStrayRequests();
        Http::fake([self::AI => is_string($ai) ? Http::response([
            'choices' => [['message' => ['role' => 'assistant', 'content' => $ai], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 12, 'total_tokens' => 42],
        ]) : $ai]);
    }

    private function ask(string $message = 'ร้านเปิดกี่โมง', ?AiBotProfile $bot = null): TestResponse
    {
        return $this->postJson('/api/v1/chatbot/bots/'.($bot ?? $this->bot)->id.'/test', ['message' => $message]);
    }

    /** คำขอที่ส่งไปหา AI เรียงตามลำดับ */
    private function aiRequests(): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0])->values()->all();
    }

    public function test_ai_answers_with_the_bots_own_model_and_prompt(): void
    {
        $this->fakeAi('เปิด **8 โมงเช้า** ทุกวันค่ะ');

        $this->ask()->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', 'ai')
            ->assertJsonPath('data.response', 'เปิด 8 โมงเช้า ทุกวันค่ะ')
            ->assertJsonPath('data.provider', 'openai')
            ->assertJsonPath('data.model', 'gpt-4o-mini')
            ->assertJsonPath('data.tokens_used', 42);

        [$ai] = $this->aiRequests();
        $this->assertSame('gpt-4o-mini', $ai['model']);
        $this->assertStringStartsWith('คุณคือผู้ช่วยร้านกาแฟดอยคำ', $ai['messages'][0]['content']);
        $this->assertSame(['role' => 'user', 'content' => 'ร้านเปิดกี่โมง'], $ai['messages'][1]);
        $this->assertSame(1500, $ai['max_tokens'], 'ความยาวคำตอบต้องไม่เกินเพดานของเว็บ');

        $usage = AiUsageLog::sole();
        $this->assertSame([$this->seller->id, $this->bot->id, 42, 'success'], [$usage->user_id, $usage->bot_profile_id, $usage->total_tokens, $usage->status]);
        $this->assertSame('archived', AiConversation::sole()->status, 'แชทจริงต้องไม่มาต่อจากบทสนทนาทดสอบ');
    }

    public function test_each_test_message_stands_alone(): void
    {
        $this->fakeAi();

        $this->ask('มีลาเต้ไหม')->assertOk();
        $this->ask('ราคาเท่าไร')->assertOk();

        $this->assertSame(['system', 'user'], array_column($this->aiRequests()[1]['messages'], 'role'));
        $this->assertSame('ราคาเท่าไร', $this->aiRequests()[1]['messages'][1]['content']);
    }

    public function test_keyword_answer_costs_no_ai(): void
    {
        $this->fakeAi();
        config(['chatbot.line.per_owner_per_day' => 0]); // ใช้ AI ครบโควต้าแล้วก็ยังทดสอบคำสำเร็จรูปได้
        ChatbotKeywordResponse::create([
            'bot_profile_id' => $this->bot->id, 'keywords' => ['เมนู'], 'match_type' => 'partial',
            'response_text' => 'เมนูวันนี้: ลาเต้ 60 บาท', 'quick_replies' => ['สั่งเลย'], 'is_active' => true,
        ]);

        $this->ask('ขอดูเมนูหน่อย')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', 'keyword')
            ->assertJsonPath('data.response', 'เมนูวันนี้: ลาเต้ 60 บาท')
            ->assertJsonPath('data.quick_replies', ['สั่งเลย'])
            ->assertJsonPath('data.tokens_used', 0);

        Http::assertNothingSent();
        $this->assertSame(0, AiUsageLog::count());
    }

    public function test_ai_failure_is_reported_in_thai_without_internal_details(): void
    {
        $this->fakeAi(Http::response(['error' => ['message' => 'Incorrect API key provided: sk-test']], 401));

        $response = $this->ask()->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'BOT_AI_UNAVAILABLE');

        $this->assertStringContainsString('ลองใหม่', $response->json('message'));
        $this->assertSame(['success', 'code', 'message'], array_keys($response->json()));
        $this->assertStringNotContainsString('API key', $response->getContent());
        $this->assertSame('error', AiUsageLog::sole()->status);
    }

    public function test_unreachable_or_disabled_provider_is_an_error_too(): void
    {
        $calls = 0; // Http::recorded() ไม่เก็บคำขอที่ต่อไม่ติด จึงนับเอง
        $this->fakeAi(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: timed out');
        });
        $this->assertStringNotContainsString('cURL', $this->ask()->assertStatus(503)->getContent());

        $this->bot->provider->update(['is_active' => false]);
        $this->assertStringNotContainsString('not active', $this->ask()->assertStatus(503)->getContent());
        $this->assertSame(1, $calls, 'ค่ายที่ปิดอยู่ต้องไม่ถูกเรียก');
    }

    public function test_daily_limit_covers_all_bots_of_the_owner(): void
    {
        $this->fakeAi();
        config(['chatbot.line.per_owner_per_day' => 1]);

        $this->ask()->assertOk();
        Cache::flush(); // deploy ล้าง cache แต่เพดานของวันต้องไม่เริ่มใหม่

        $this->ask('อีกข้อ', $this->makeBot($this->seller))->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'BOT_DAILY_LIMIT');
        $this->assertCount(1, $this->aiRequests());

        Sanctum::actingAs($other = $this->sellerOn($this->botPackage()));
        $this->ask('ร้านอื่น', $this->makeBot($other))->assertOk();
    }

    public function test_failed_answers_do_not_use_up_the_daily_limit(): void
    {
        $this->fakeAi(Http::sequence()->push(['error' => ['message' => 'server down']], 500)->push([
            'choices' => [['message' => ['content' => 'ตอบได้แล้ว'], 'finish_reason' => 'stop']],
            'usage' => ['total_tokens' => 10],
        ]));
        config(['chatbot.line.per_owner_per_day' => 1]);

        $this->ask()->assertStatus(503);
        $this->ask()->assertOk();
    }

    public function test_another_members_bot_cannot_be_tested(): void
    {
        $this->fakeAi();

        $this->ask('สวัสดี', $this->makeBot($this->sellerOn($this->botPackage())))->assertNotFound();

        Http::assertNothingSent();
        $this->assertSame([0, 0], [AiUsageLog::count(), AiConversation::count()]);
    }

    public function test_one_member_can_test_ten_times_a_minute(): void
    {
        $this->fakeAi();

        for ($i = 0; $i < 10; $i++) {
            $this->ask()->assertOk();
        }
        $this->ask()->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS');
        $this->assertCount(10, $this->aiRequests());

        Sanctum::actingAs($other = $this->sellerOn($this->botPackage()));
        $this->ask('คนอื่นยังใช้ได้', $this->makeBot($other))->assertOk();
    }

    public function test_empty_or_very_long_message_is_rejected(): void
    {
        $this->fakeAi();

        $this->ask('   ')->assertUnprocessable()->assertJsonPath('errors.message.0', 'กรุณาพิมพ์ข้อความที่จะทดสอบ');
        $this->ask(str_repeat('ก', 5001))->assertUnprocessable()->assertJsonValidationErrors('message');

        Http::assertNothingSent();
    }
}
