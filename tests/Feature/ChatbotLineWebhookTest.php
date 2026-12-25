<?php

namespace Tests\Feature;

use App\Models\AiBotProfile;
use App\Models\AiConversation;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\ChatbotKeywordResponse;
use App\Models\ChatbotPlatformIntegration;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesBotPackageSellers;
use Tests\TestCase;

/**
 * 🤖 (2026-12-25) บอทของสมาชิกต้องตอบแชทใน LINE OA ของร้านได้จริง
 *
 * สิ่งที่ห้ามหลุด:
 *   1. ตอบด้วย reply token เท่านั้น ห้าม push
 *   2. ลายเซ็นตรวจด้วย Channel Secret ของการเชื่อมต่อนั้นเอง
 *   3. บอทปิด ลบการเชื่อมต่อ หรือแพ็กเกจหมดอายุ = เงียบ และไม่เสียค่า AI
 *   4. มีเพดานการใช้ AI ต่อลูกค้า ต่อบอท และต่อเจ้าของ
 *
 * @group chatbot
 */
class ChatbotLineWebhookTest extends TestCase
{
    use MakesBotPackageSellers, RefreshDatabase;

    private const SECRET = 'line-secret-0123456789abcdef';

    private const TOKEN = 'line-token-abcdefghijklmnopqrstuvwxyz';

    private const REPLY = 'https://api.line.me/v2/bot/message/reply';

    private const AI = 'https://api.openai.com/v1/chat/completions';

    private User $seller;

    private AiBotProfile $bot;

    private ChatbotPlatformIntegration $line;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seller = $this->sellerOn($this->botPackage());
        $this->bot = $this->makeBot($this->seller);
        $this->line = $this->connect($this->bot);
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

    private function connect(AiBotProfile $bot, array $attributes = []): ChatbotPlatformIntegration
    {
        return ChatbotPlatformIntegration::create($attributes + [
            'bot_profile_id' => $bot->id, 'platform_type' => 'line', 'is_active' => true,
            'line_channel_id' => '1650000001', 'line_channel_secret' => self::SECRET, 'line_channel_access_token' => self::TOKEN,
        ])->fresh();
    }

    /** @param  mixed  $ai  คำตอบของ AI (ข้อความ) หรือ response ปลอม */
    private function fakeHttp($ai = 'เปิด 8 โมงเช้าทุกวันค่ะ', $reply = null): void
    {
        Http::preventStrayRequests();
        Http::fake([
            self::AI => is_string($ai) ? Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => $ai], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 12, 'total_tokens' => 42],
            ]) : $ai,
            self::REPLY => $reply ?? Http::response([]),
            'https://api.line.me/v2/bot/chat/loading/start' => Http::response([], 202),
        ]);
    }

    private function message(string $text = 'ร้านเปิดกี่โมง', array $changes = []): array
    {
        return array_replace_recursive([
            'type' => 'message',
            'mode' => 'active',
            'webhookEventId' => 'evt-'.uniqid('', true),
            'replyToken' => 'reply-'.uniqid('', true),
            'source' => ['type' => 'user', 'userId' => 'U-customer-1'],
            'message' => ['id' => uniqid(), 'type' => 'text', 'text' => $text],
        ], $changes);
    }

    private function webhook(array $events, ?string $secret = self::SECRET, ?string $url = null): TestResponse
    {
        $body = json_encode(['destination' => 'U-bot', 'events' => $events], JSON_UNESCAPED_UNICODE);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($secret !== null) {
            $headers['HTTP_X_LINE_SIGNATURE'] = base64_encode(hash_hmac('sha256', $body, $secret, true));
        }

        return $this->call('POST', $url ?? $this->line->getWebhookUrl(), [], [], [], $headers, $body);
    }

    private function sentTo(string $url): array
    {
        return Http::recorded(fn (Request $request) => $request->url() === $url)->map(fn ($pair) => $pair[0])->values()->all();
    }

    /** ข้อความที่ลูกค้าได้รับ เรียงตามลำดับที่ส่ง */
    private function replies(): array
    {
        return array_map(fn (Request $request) => $request['messages'][0]['text'], $this->sentTo(self::REPLY));
    }

    private function assertSilent(): void
    {
        Http::assertNothingSent();
        $this->assertSame(0, AiConversation::count());
        $this->assertSame(0, AiUsageLog::count());
    }

    public function test_customer_message_is_answered_with_the_reply_token(): void
    {
        $this->fakeHttp('เปิด **8 โมงเช้า** ทุกวันค่ะ');
        $event = $this->message();

        $this->webhook([$event])->assertOk();

        [$ai] = $this->sentTo(self::AI);
        $this->assertSame('gpt-4o-mini', $ai['model']);
        $this->assertStringStartsWith('คุณคือผู้ช่วยร้านกาแฟดอยคำ', $ai['messages'][0]['content']);
        $this->assertSame('ร้านเปิดกี่โมง', $ai['messages'][1]['content']);
        $this->assertSame(1500, $ai['max_tokens'], 'ความยาวคำตอบต้องไม่เกินเพดานของเว็บ');

        [$reply] = $this->sentTo(self::REPLY);
        $this->assertTrue($reply->hasHeader('Authorization', 'Bearer '.self::TOKEN));
        $this->assertSame($event['replyToken'], $reply['replyToken']);
        $this->assertSame([['type' => 'text', 'text' => 'เปิด 8 โมงเช้า ทุกวันค่ะ']], $reply['messages']);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/message/push'));

        $conversation = AiConversation::sole();
        $this->assertSame('U-customer-1', $conversation->line_user_id);
        $this->assertNull($conversation->user_id);
        $this->assertSame(['user', 'assistant'], $conversation->messages()->orderBy('id')->pluck('role')->all());

        $usage = AiUsageLog::sole();
        $this->assertSame([$this->seller->id, $this->bot->id, 42, 'success'], [$usage->user_id, $usage->bot_profile_id, $usage->total_tokens, $usage->status]);

        $this->line->refresh();
        $this->assertSame([1, 1], [$this->line->total_messages_received, $this->line->total_messages_sent]);
    }

    public function test_next_message_continues_the_same_conversation(): void
    {
        $this->fakeHttp();

        $this->webhook([$this->message('มีลาเต้ไหม')]);
        $this->webhook([$this->message('ราคาเท่าไร')]);
        $this->webhook([$this->message('สวัสดี', ['source' => ['userId' => 'U-customer-2']])]);

        $this->assertSame(2, AiConversation::count());
        $this->assertSame(['system', 'user', 'assistant', 'user'], array_column($this->sentTo(self::AI)[1]['messages'], 'role'));
        $this->assertCount(2, $this->sentTo(self::AI)[2]['messages'], 'ลูกค้าคนอื่นต้องไม่เห็นบทสนทนาของคนแรก');
    }

    public function test_wrong_or_missing_signature_is_rejected(): void
    {
        $this->fakeHttp();
        $other = $this->connect($this->makeBot($this->seller), ['line_channel_secret' => 'secret-of-another-bot']);

        $this->webhook([$this->message()], 'wrong-secret')->assertForbidden();
        $this->webhook([$this->message()], null)->assertForbidden();
        $this->webhook([$this->message()], self::SECRET, $other->getWebhookUrl())->assertForbidden();

        $this->assertSilent();
    }

    public function test_repeated_event_is_answered_once(): void
    {
        $this->fakeHttp();
        $event = $this->message();

        $this->webhook([$event])->assertOk();
        $this->webhook([['deliveryContext' => ['isRedelivery' => true]] + $event])->assertOk();

        $this->assertCount(1, $this->sentTo(self::AI));
        $this->assertCount(1, $this->replies());
    }

    public function test_inactive_bot_stays_silent(): void
    {
        $this->fakeHttp();
        $this->bot->update(['is_active' => false]);

        $this->webhook([$this->message()])->assertOk();

        $this->assertSilent();
    }

    public function test_deleted_bot_or_disabled_connection_stays_silent(): void
    {
        $this->fakeHttp();

        $this->line->update(['auto_reply_enabled' => false]);
        $this->webhook([$this->message()])->assertOk();

        $this->line->update(['auto_reply_enabled' => true, 'is_active' => false]);
        $this->webhook([$this->message()])->assertOk();

        $this->line->update(['is_active' => true]);
        $this->bot->delete();
        $this->webhook([$this->message()])->assertOk();

        $this->assertSilent();
    }

    public function test_deleted_integration_is_not_accepted(): void
    {
        $this->fakeHttp();
        $url = $this->line->getWebhookUrl();
        $this->line->delete();

        $this->webhook([$this->message()], self::SECRET, $url)->assertForbidden();

        $this->assertSilent();
    }

    public function test_owner_without_a_valid_package_stays_silent(): void
    {
        $this->fakeHttp();
        $store = VendorStore::where('user_id', $this->seller->id)->first();

        $store->forceFill(['subscription_expires_at' => now()->subDay()])->save();
        $this->webhook([$this->message()])->assertOk();

        $store->forceFill(['subscription_expires_at' => now()->addMonth(), 'package_id' => $this->botPackage(false)->id])->save();
        $this->webhook([$this->message()])->assertOk();

        $this->assertSilent();
    }

    public function test_ai_failure_apologises_without_counting_as_an_answer(): void
    {
        $this->fakeHttp(Http::response(['error' => ['message' => 'server down']], 500));

        $this->webhook([$this->message()])->assertOk();

        $this->assertStringStartsWith('ขออภัย', $this->replies()[0]);
        $this->assertSame('error', AiUsageLog::sole()->status);
        $this->assertSame(0, $this->line->fresh()->total_messages_sent);
    }

    public function test_provider_turned_off_apologises(): void
    {
        $this->fakeHttp();
        $this->bot->provider->update(['is_active' => false]);

        $this->webhook([$this->message()])->assertOk();

        $this->assertStringStartsWith('ขออภัย', $this->replies()[0]);
        $this->assertCount(0, $this->sentTo(self::AI));
    }

    public function test_used_reply_token_is_not_sent_again_or_pushed(): void
    {
        $this->fakeHttp('ตอบแล้ว', Http::response(['message' => 'Invalid reply token'], 400));

        $this->webhook([$this->message()])->assertOk();

        $this->assertCount(1, $this->replies());
        $this->assertSame(0, $this->line->fresh()->total_messages_sent);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/message/push'));
    }

    public function test_line_server_error_is_retried_once(): void
    {
        $this->fakeHttp('ตอบแล้ว', Http::sequence()->push([], 500)->push([]));

        $this->webhook([$this->message()])->assertOk();

        $this->assertCount(2, $this->replies());
        $this->assertSame(1, $this->line->fresh()->total_messages_sent);
    }

    public function test_long_answer_is_split_into_one_reply(): void
    {
        $this->fakeHttp(str_repeat('ก', 6000));

        $this->webhook([$this->message()])->assertOk();

        [$reply] = $this->sentTo(self::REPLY);
        $this->assertSame([4500, 1500], array_map(fn ($message) => mb_strlen($message['text']), $reply['messages']));
    }

    public function test_only_private_text_messages_are_answered(): void
    {
        $this->fakeHttp();

        $this->webhook([
            $this->message('ในกลุ่ม', ['source' => ['type' => 'group', 'groupId' => 'C-1']]),
            $this->message('ระบบอื่นคุมอยู่', ['mode' => 'standby']),
            $this->message('   '),
            ['type' => 'follow', 'webhookEventId' => 'evt-follow', 'replyToken' => 'r', 'source' => ['type' => 'user', 'userId' => 'U-1']],
            ['type' => 'message', 'webhookEventId' => 'evt-sticker', 'replyToken' => 'r', 'source' => ['type' => 'user', 'userId' => 'U-1'], 'message' => ['id' => '1', 'type' => 'sticker']],
        ])->assertOk();

        $this->assertSilent();
    }

    public function test_verify_button_gets_ok(): void
    {
        $this->fakeHttp();

        $this->webhook([])->assertOk();
        $this->webhook([], 'wrong-secret')->assertForbidden();

        $this->assertSilent();
    }

    public function test_other_platforms_are_not_found(): void
    {
        $this->fakeHttp();

        $this->webhook([$this->message()], self::SECRET, url("/api/webhook/chatbot/facebook/{$this->line->id}"))->assertNotFound();
        $this->webhook([$this->message()], self::SECRET, url('/api/webhook/chatbot/line/abc'))->assertNotFound();

        $this->assertSilent();
    }

    public function test_keyword_answer_costs_no_ai(): void
    {
        $this->fakeHttp();
        config(['chatbot.line.per_owner_per_day' => 0]); // ถึงเพดาน AI แล้วก็ยังตอบคำสำเร็จรูปได้
        ChatbotKeywordResponse::create([
            'bot_profile_id' => $this->bot->id, 'keywords' => ['เมนู'], 'match_type' => 'partial',
            'response_text' => 'เมนูวันนี้: ลาเต้ 60 บาท', 'is_active' => true,
        ]);

        $this->webhook([$this->message('ขอดูเมนูหน่อย')])->assertOk();

        $this->assertSame(['เมนูวันนี้: ลาเต้ 60 บาท'], $this->replies());
        $this->assertCount(0, $this->sentTo(self::AI));
        $this->assertSame(2, AiConversation::sole()->total_messages);
        $this->assertSame(1, ChatbotKeywordResponse::sole()->usage_count, 'หน้า Analytics ใช้ยอดนี้จัดอันดับ keyword');
    }

    /** @return array<string, array{string, bool}> [ค่าในคอลัมน์ keywords, ต้องตอบด้วยคำสำเร็จรูปหรือไม่] */
    public static function unusualKeywordColumns(): array
    {
        return [
            'null' => ['null', false],
            'ลิสต์ว่าง' => ['[]', false],
            'มีแต่คำว่าง' => ['[null, "", "  "]', false],
            'คำว่างปนกับคำจริง' => ['["", "เมนู"]', true],
            'ข้อความเดี่ยว' => ['"เมนู"', true],
        ];
    }

    #[DataProvider('unusualKeywordColumns')]
    public function test_unusual_keyword_rows_never_silence_the_bot(string $keywords, bool $matches): void
    {
        $this->fakeHttp();
        // เขียนตรงที่ตาราง เพราะ API ไม่รับค่าแบบนี้
        DB::table('chatbot_keyword_responses')->insert([
            'bot_profile_id' => $this->bot->id, 'keywords' => $keywords, 'match_type' => 'partial',
            'response_text' => 'เมนูวันนี้: ลาเต้ 60 บาท', 'priority' => 10,
        ]);
        ChatbotKeywordResponse::create([
            'bot_profile_id' => $this->bot->id, 'keywords' => ['ที่จอดรถ'], 'match_type' => 'partial',
            'response_text' => 'จอดหลังร้านได้ค่ะ', 'is_active' => true,
        ]);

        foreach (['ร้านเปิดกี่โมง', 'มีที่จอดรถไหม', 'ขอดูเมนูหน่อย'] as $text) {
            $this->webhook([$this->message($text)])->assertOk();
        }

        $ai = 'เปิด 8 โมงเช้าทุกวันค่ะ';
        $this->assertSame([$ai, 'จอดหลังร้านได้ค่ะ', $matches ? 'เมนูวันนี้: ลาเต้ 60 บาท' : $ai], $this->replies());
        $this->assertSame([(int) $matches, 1], ChatbotKeywordResponse::orderBy('id')->pluck('usage_count')->all());
    }

    public function test_one_customer_cannot_flood_the_bot(): void
    {
        $this->fakeHttp();
        config(['chatbot.line.per_customer_per_minute' => 2]);

        for ($i = 0; $i < 5; $i++) {
            $this->webhook([$this->message("ข้อความที่ {$i}")])->assertOk();
        }
        $this->webhook([$this->message('คนอื่นยังใช้ได้', ['source' => ['userId' => 'U-customer-2']])]);

        $this->assertCount(3, $this->sentTo(self::AI));
        $this->assertCount(4, $this->replies(), 'บอกว่าส่งถี่เกินไปครั้งเดียวแล้วเงียบ');
    }

    public function test_one_bot_cannot_run_up_ai_calls_in_a_minute(): void
    {
        $this->fakeHttp();
        config(['chatbot.line.per_bot_per_minute' => 2]);

        for ($i = 0; $i < 4; $i++) {
            $this->webhook([$this->message('สวัสดี', ['source' => ['userId' => "U-{$i}"]])])->assertOk();
        }

        $this->assertCount(2, $this->sentTo(self::AI));
        $this->assertStringContainsString('1 นาที', $this->replies()[2]);
    }

    public function test_daily_limit_is_shared_by_all_bots_of_the_owner(): void
    {
        $this->fakeHttp();
        config(['chatbot.line.per_owner_per_day' => 1]);
        $second = $this->connect($this->makeBot($this->seller));
        $stranger = $this->connect($this->makeBot($this->sellerOn($this->botPackage())));

        $this->webhook([$this->message()]);
        Cache::flush(); // deploy ล้าง cache แต่เพดานของวันต้องไม่เริ่มใหม่
        $this->webhook([$this->message()], self::SECRET, $second->getWebhookUrl())->assertOk();
        $this->webhook([$this->message()], self::SECRET, $second->getWebhookUrl())->assertOk();

        $this->assertCount(1, $this->sentTo(self::AI));
        $this->assertCount(2, $this->replies(), 'บอกว่าครบจำนวนของวันครั้งเดียว');
        $this->assertStringContainsString('พรุ่งนี้', $this->replies()[1]);

        $this->webhook([$this->message()], self::SECRET, $stranger->getWebhookUrl());
        $this->assertCount(2, $this->sentTo(self::AI), 'ร้านอื่นต้องไม่ถูกตัด');

        $this->travelTo(now()->addDay());
        $this->webhook([$this->message()]);
        $this->assertCount(3, $this->sentTo(self::AI));
    }

    public function test_testing_the_bot_uses_the_same_daily_limit_as_line(): void
    {
        $this->fakeHttp();
        config(['chatbot.line.per_owner_per_day' => 2]);
        Sanctum::actingAs($this->seller);
        $test = "/api/v1/chatbot/bots/{$this->bot->id}/test";

        $this->postJson($test, ['message' => 'ร้านเปิดกี่โมง'])->assertOk();
        $this->webhook([$this->message()])->assertOk();
        $this->assertCount(2, $this->sentTo(self::AI));

        $this->postJson($test, ['message' => 'ร้านเปิดกี่โมง'])->assertStatus(429)->assertJsonPath('code', 'BOT_DAILY_LIMIT');
        $this->webhook([$this->message()])->assertOk();
        $this->assertStringContainsString('พรุ่งนี้', $this->replies()[1]);
        $this->assertCount(2, $this->sentTo(self::AI));
    }

    public function test_webhook_address_is_shown_only_when_line_is_connected(): void
    {
        $page = $this->actingAs($this->seller)->get(route('chatbot.integrations', $this->bot))->assertOk()
            ->assertSee($this->line->getWebhookUrl())
            ->assertDontSee(self::SECRET)->assertDontSee(self::TOKEN);
        $this->assertStringNotContainsString(url('/webhook/chatbot/'), $page->getContent());

        $this->line->update(['line_channel_access_token' => null]);
        $this->get(route('chatbot.integrations', $this->bot))->assertOk()
            ->assertDontSee('/webhook/chatbot/')
            ->assertSee(route('chatbot.edit', $this->bot).'#line')
            ->assertSee('กรอกค่าเชื่อมต่อ LINE');

        $this->line->delete();
        $this->get(route('chatbot.integrations', $this->bot))->assertOk()->assertDontSee('/webhook/chatbot/');
    }
}
