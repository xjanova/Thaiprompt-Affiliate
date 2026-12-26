<?php

namespace Tests\Feature;

use App\Models\AiBotProfile;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\LineBotKeyword;
use App\Models\LineOaSetting;
use App\Models\User;
use App\Services\LineVoiceMessageService;
use App\Services\MlmProspectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * LINE OA หลัก: ลูกค้าพิมพ์มาแล้วต้อง "ได้คำตอบที่ตรงคำถาม" เสมอ
 * (/api/webhook/line → LineWebhookController → LineHybridBotService → ConversationManager)
 *
 * เคสที่เคยพัง:
 *   - ตอบทุกข้อความด้วย push (โควตารายเดือนจำกัด) ทั้งที่มี replyToken ให้ตอบฟรี → โควตาหมดแล้วบอทเงียบทั้งเดือน
 *   - มี keyword ที่แอดมินตั้งเปิดอยู่ → json_decode(array) โยน TypeError → webhook 500 ลูกค้าไม่ได้คำตอบ
 *   - คำถามที่มีคำว่า "ข้อมูล" / "ยืนยัน" / "เริ่มใหม่" / "สมัคร" ปนอยู่ ถูกดึงไปเป็นคำสั่งแทนที่จะได้คำตอบ
 *   - AI ตอบว่าง → ส่งข้อความว่างเข้า LINE → โดนปฏิเสธ ลูกค้าเห็นเป็นบอทเงียบ
 *   - LINE ส่ง event ซ้ำ → ตอบสองรอบ / event หนึ่งพังแล้ว event ที่เหลือหายทั้งชุด
 */
class LineOaReplyFirstTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNEL_SECRET = 'test-line-oa-secret';

    private const OPENAI_URL = 'api.openai.com/v1/chat/completions';

    private const REPLY_URL = 'https://api.line.me/v2/bot/message/reply';

    private const PUSH_URL = 'https://api.line.me/v2/bot/message/push';

    private User $admin;

    private AiBotProfile $bot;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        // ห้ามมีคำขอจริงหลุดออกไป (LINE / OpenAI) — เทสต์ไหนลืม fake จะพังทันที
        Http::preventStrayRequests();

        LineOaSetting::create([
            'login_channel_id' => '1650000000',
            'channel_secret' => self::CHANNEL_SECRET,
            'channel_access_token' => 'test-channel-access-token',
            'redirect_uri' => 'https://example.test/auth/line/callback',
            'welcome_message' => 'ยินดีต้อนรับ',
            'enable_line_messaging' => true,
            'require_line_registration' => false,
            'is_active' => true,
        ]);
        Cache::forget('line_oa_settings');

        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);

        $openai = AiProvider::create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'api_endpoint' => 'https://api.openai.com/v1',
            'is_active' => true,
            'config' => ['api_key' => 'sk-test-line-oa-reply-first-abcdef'],
        ]);

        $model = AiModel::create([
            'provider_id' => $openai->id,
            'model_identifier' => 'gpt-6-luna',
            'display_name' => 'GPT-6 Luna',
            'context_window' => 1050000,
            'is_active' => true,
            'pricing' => ['input' => 0.0001, 'output' => 0.0005],
        ]);

        $this->bot = AiBotProfile::create([
            'owner_id' => $this->admin->id,
            'provider_id' => $openai->id,
            'model_id' => $model->id,
            'name' => 'บอทไทยพร้อม',
            'system_prompt' => 'คุณคือผู้ช่วยของไทยพร้อม',
            'is_active' => true,
        ]);
    }

    /**
     * fake ปลายทางทั้งหมดในครั้งเดียว (Http::fake ซ้อนหลายรอบ ตัวแรกที่ตรงจะชนะเสมอ)
     *
     * @param  string|null  $aiText  คำตอบของ AI (null = ไม่ควรมีการเรียก AI)
     * @param  int  $replyStatus  สถานะที่ LINE ตอบกลับเมื่อใช้ Reply API
     */
    private function fakeApis(?string $aiText, int $replyStatus = 200): void
    {
        $fakes = [
            'api.line.me/v2/bot/message/reply' => Http::response($replyStatus === 200 ? [] : ['message' => 'Invalid reply token'], $replyStatus),
            'api.line.me/v2/bot/message/push' => Http::response([], 200),
            'api.line.me/v2/bot/chat/loading/start' => Http::response([], 202),
        ];

        if ($aiText !== null) {
            $fakes[self::OPENAI_URL] = Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => $aiText],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 12, 'total_tokens' => 42],
            ]);
        }

        Http::fake($fakes);
    }

    /** สร้าง event ข้อความตัวอักษร */
    private function textEvent(string $lineUserId, string $text, ?string $eventId = null): array
    {
        return [
            'type' => 'message',
            'webhookEventId' => $eventId ?? 'evt-'.uniqid('', true),
            'timestamp' => now()->getTimestampMs(),
            'source' => ['type' => 'user', 'userId' => $lineUserId],
            'replyToken' => 'reply-token-'.uniqid(),
            'message' => ['id' => (string) random_int(100000, 999999), 'type' => 'text', 'text' => $text],
        ];
    }

    /** ส่ง events เข้า webhook พร้อมลายเซ็นที่ถูกต้อง */
    private function postWebhook(array $events): TestResponse
    {
        $body = json_encode(['destination' => 'Uxxxxxxxx', 'events' => $events]);
        $signature = base64_encode(hash_hmac('sha256', $body, self::CHANNEL_SECRET, true));

        return $this->call('POST', '/api/webhook/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => $signature,
        ], $body);
    }

    /** คำขอที่ส่งไปปลายทางนี้ทั้งหมด */
    private function requestsTo(string $urlPart): array
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), $urlPart))
            ->map(fn (array $pair) => $pair[0])
            ->values()
            ->all();
    }

    /** ข้อความตัวอักษรทั้งหมดที่ตอบลูกค้าผ่าน Reply API */
    private function repliedTexts(): array
    {
        $texts = [];
        foreach ($this->requestsTo('/v2/bot/message/reply') as $request) {
            foreach ($request['messages'] ?? [] as $message) {
                $texts[] = $message['text'] ?? '';
            }
        }

        return $texts;
    }

    public function test_question_is_answered_with_free_reply_not_push(): void
    {
        $this->fakeApis('จัดส่งภายใน 2 วันทำการค่ะ');
        $event = $this->textEvent('U-reply-1', 'ส่งของกี่วันคะ');

        $this->postWebhook([$event])->assertOk();

        $replies = $this->requestsTo('/v2/bot/message/reply');
        $this->assertCount(1, $replies);
        $this->assertSame($event['replyToken'], $replies[0]['replyToken']);
        $this->assertSame('จัดส่งภายใน 2 วันทำการค่ะ', $replies[0]['messages'][0]['text']);
        $this->assertCount(0, $this->requestsTo('/v2/bot/message/push'), 'มี replyToken แล้วต้องไม่ใช้โควตา push');
    }

    public function test_ai_gets_bot_prompt_plus_line_rules_in_one_system_message(): void
    {
        $this->fakeApis('ได้ค่ะ');

        $this->postWebhook([$this->textEvent('U-reply-2', 'ส่งของกี่วันคะ')])->assertOk();

        $requests = $this->requestsTo(self::OPENAI_URL);
        $this->assertCount(1, $requests);

        $messages = $requests[0]['messages'];
        $systemMessages = array_values(array_filter($messages, fn ($m) => $m['role'] === 'system'));

        $this->assertCount(1, $systemMessages, 'ต้องมี system message เดียว (บางผู้ให้บริการรับได้แค่ตัวเดียว)');
        $this->assertStringContainsString('คุณคือผู้ช่วยของไทยพร้อม', $systemMessages[0]['content']);
        $this->assertStringContainsString('ห้ามแต่งตัวเลขราคา รายได้ ค่าคอมมิชชัน', $systemMessages[0]['content']);
        $this->assertArrayNotHasKey('extra_system_prompt', $requests[0]->data(), 'ตัวเลือกภายในต้องไม่หลุดไปถึงผู้ให้บริการ AI');
        $this->assertSame('ส่งของกี่วันคะ', end($messages)['content']);
    }

    public function test_falls_back_to_push_when_reply_token_is_dead(): void
    {
        $this->fakeApis('จัดส่งภายใน 2 วันทำการค่ะ', 400);

        $this->postWebhook([$this->textEvent('U-reply-3', 'ส่งของกี่วันคะ')])->assertOk();

        $this->assertCount(1, $this->requestsTo('/v2/bot/message/reply'));
        $pushes = $this->requestsTo('/v2/bot/message/push');
        $this->assertCount(1, $pushes, 'reply ใช้ไม่ได้ต้อง push แทน ไม่ปล่อยให้ลูกค้าเงียบ');
        $this->assertSame('U-reply-3', $pushes[0]['to']);
        $this->assertSame('จัดส่งภายใน 2 วันทำการค่ะ', $pushes[0]['messages'][0]['text']);
    }

    public function test_redelivered_event_is_answered_only_once(): void
    {
        $this->fakeApis('จัดส่งภายใน 2 วันทำการค่ะ');
        $event = $this->textEvent('U-reply-4', 'ส่งของกี่วันคะ', 'evt-same-id');

        $this->postWebhook([$event])->assertOk();
        $this->postWebhook([$event])->assertOk();

        $this->assertCount(1, $this->requestsTo(self::OPENAI_URL));
        $this->assertCount(1, $this->requestsTo('/v2/bot/message/reply'));
    }

    public function test_one_broken_event_does_not_drop_the_rest(): void
    {
        $this->fakeApis('จัดส่งภายใน 2 วันทำการค่ะ');

        // event แรกพังกลางทาง (Error ของ PHP ไม่ใช่แค่ Exception) — event ที่สองต้องยังได้คำตอบ และ webhook ต้องตอบ 200
        $this->mock(MlmProspectService::class, function ($mock) {
            $mock->shouldReceive('getProspectByLineUserId')->with('U-broken')->andThrow(new \Error('boom'));
            $mock->shouldReceive('getProspectByLineUserId')->with('U-reply-5')->andReturn(null);
        });

        $this->postWebhook([
            $this->textEvent('U-broken', 'สวัสดีค่ะ'),
            $this->textEvent('U-reply-5', 'ส่งของกี่วันคะ'),
        ])->assertOk();

        $this->assertSame(['จัดส่งภายใน 2 วันทำการค่ะ'], $this->repliedTexts());
    }

    public function test_active_custom_keyword_no_longer_crashes_and_answers(): void
    {
        LineBotKeyword::factory()->create([
            'keyword' => 'opening_hours',
            'trigger_words' => ['เวลาทำการ', 'เปิดกี่โมง'],
            'response_type' => 'text',
            'response_text' => "🕘 **เวลาทำการ**\nจันทร์-ศุกร์ 9:00-18:00",
            'priority' => 50,
            'is_active' => true,
        ]);
        $this->fakeApis('จัดส่งภายใน 2 วันทำการค่ะ');

        // ข้อความที่ตรง keyword → ได้ข้อความที่แอดมินตั้ง (ไม่มี ** ที่ LINE ไม่แสดง) และไม่เรียก AI
        $this->postWebhook([$this->textEvent('U-kw-1', 'ร้านเปิดกี่โมงคะ')])->assertOk();
        $this->assertSame(["🕘 เวลาทำการ\nจันทร์-ศุกร์ 9:00-18:00"], $this->repliedTexts());
        $this->assertCount(0, $this->requestsTo(self::OPENAI_URL));

        // ข้อความที่ไม่ตรง keyword → เดิมพังเพราะ json_decode(array) ตอนนี้ต้องไปถึง AI
        $this->postWebhook([$this->textEvent('U-kw-2', 'ส่งของกี่วันคะ')])->assertOk();
        $this->assertCount(1, $this->requestsTo(self::OPENAI_URL));
        $this->assertContains('จัดส่งภายใน 2 วันทำการค่ะ', $this->repliedTexts());
    }

    public function test_higher_priority_custom_keyword_wins(): void
    {
        LineBotKeyword::factory()->create([
            'keyword' => 'low', 'trigger_words' => ['ค่าส่ง'], 'response_type' => 'text',
            'response_text' => 'คำตอบลำดับรอง', 'priority' => 10, 'is_active' => true,
        ]);
        LineBotKeyword::factory()->create([
            'keyword' => 'high', 'trigger_words' => ['ค่าส่ง'], 'response_type' => 'text',
            'response_text' => 'คำตอบลำดับแรก', 'priority' => 90, 'is_active' => true,
        ]);
        $this->fakeApis(null);

        $this->postWebhook([$this->textEvent('U-kw-3', 'ค่าส่งเท่าไหร่')])->assertOk();

        $this->assertSame(['คำตอบลำดับแรก'], $this->repliedTexts());
    }

    public function test_question_that_only_contains_a_command_word_goes_to_ai(): void
    {
        $member = User::factory()->create(['line_user_id' => 'U-member-1']);
        $this->fakeApis('ตอบคำถามให้แล้วค่ะ');

        $questions = [
            'ขอข้อมูลค่าจัดส่งของร้านหน่อยค่ะ ส่งกี่วันถึง',
            'ต้องยืนยันออเดอร์ภายในกี่วันคะ',
            'ถ้าอยากเริ่มใหม่อีกรอบต้องทำยังไงบ้างคะ',
            'มีคู่มือการใช้งานสำหรับร้านค้าไหมคะ',
        ];

        foreach ($questions as $question) {
            $this->postWebhook([$this->textEvent($member->line_user_id, $question)])->assertOk();
        }

        $this->assertCount(count($questions), $this->requestsTo(self::OPENAI_URL), 'คำถามทั่วไปต้องไปถึง AI ไม่ใช่ถูกดึงเป็นคำสั่ง');
        $this->assertSame(array_fill(0, count($questions), 'ตอบคำถามให้แล้วค่ะ'), $this->repliedTexts());
    }

    public function test_typed_commands_still_work_without_calling_ai(): void
    {
        $this->fakeApis(null);

        foreach (['help', 'ช่วยเหลือค่ะ', '❓ Help'] as $i => $command) {
            $this->postWebhook([$this->textEvent('U-cmd-'.$i, $command)])->assertOk();
        }

        $texts = $this->repliedTexts();
        $this->assertCount(3, $texts);
        foreach ($texts as $text) {
            $this->assertStringContainsString('คำสั่งที่พิมพ์ได้ในแชทนี้', $text);
            $this->assertStringNotContainsString('**', $text, 'LINE ไม่แสดง markdown');
        }
        $this->assertCount(0, $this->requestsTo(self::OPENAI_URL));
    }

    public function test_unregistered_user_command_reply_has_real_line_breaks(): void
    {
        $this->fakeApis(null);

        $this->postWebhook([$this->textEvent('U-cmd-kyc', 'kyc')])->assertOk();

        $texts = $this->repliedTexts();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString("คุณยังไม่ได้ลงทะเบียน\n\n", $texts[0]);
        $this->assertStringNotContainsString('\n', $texts[0], 'ต้องไม่มีตัวอักษร \n ดิบในข้อความ');
    }

    public function test_empty_ai_answer_becomes_an_apology_not_silence(): void
    {
        $this->fakeApis('   ');

        $this->postWebhook([$this->textEvent('U-empty-1', 'ส่งของกี่วันคะ')])->assertOk();

        $texts = $this->repliedTexts();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('ขออภัยค่ะ', $texts[0]);
    }

    public function test_markdown_from_ai_is_removed_before_sending(): void
    {
        $this->fakeApis("## สรุป\n**ส่งฟรี** เมื่อซื้อครบตามเงื่อนไขของร้าน");

        $this->postWebhook([$this->textEvent('U-md-1', 'มีส่งฟรีไหมคะ')])->assertOk();

        $this->assertSame(["สรุป\nส่งฟรี เมื่อซื้อครบตามเงื่อนไขของร้าน"], $this->repliedTexts());
    }

    public function test_non_member_long_question_mentioning_signup_goes_to_ai(): void
    {
        $this->fakeApis('ตอบคำถามให้แล้วค่ะ');

        $this->postWebhook([$this->textEvent('U-new-1', 'ถ้าสมัครแล้วจะขายของในระบบได้เลยไหมคะ ต้องเตรียมเอกสารอะไรบ้าง')])->assertOk();

        $this->assertCount(1, $this->requestsTo(self::OPENAI_URL));
        $this->assertSame(['ตอบคำถามให้แล้วค่ะ'], $this->repliedTexts());
    }

    public function test_non_member_short_signup_message_gets_register_link_by_reply(): void
    {
        $this->fakeApis(null);

        $this->postWebhook([$this->textEvent('U-new-2', 'อยากสมัครสมาชิกค่ะ')])->assertOk();

        $texts = $this->repliedTexts();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('/register', $texts[0]);
        $this->assertCount(0, $this->requestsTo('/v2/bot/message/push'));
        $this->assertCount(0, $this->requestsTo(self::OPENAI_URL));
    }

    public function test_new_follower_gets_welcome_and_app_message_in_one_free_reply(): void
    {
        $this->fakeApis(null);

        $this->postWebhook([[
            'type' => 'follow',
            'webhookEventId' => 'evt-follow-1',
            'timestamp' => now()->getTimestampMs(),
            'source' => ['type' => 'user', 'userId' => 'U-follow-1'],
            'replyToken' => 'reply-token-follow',
        ]])->assertOk();

        $replies = $this->requestsTo('/v2/bot/message/reply');
        $this->assertCount(1, $replies);
        $this->assertSame('reply-token-follow', $replies[0]['replyToken']);
        $this->assertCount(2, $replies[0]['messages']);
        $this->assertSame('ยินดีต้อนรับ', $replies[0]['messages'][0]['text']);
        $this->assertCount(0, $this->requestsTo('/v2/bot/message/push'), 'เดิมใช้ push 2 ข้อความต่อผู้ติดตามใหม่ 1 คน');
    }

    public function test_voice_message_is_confirmed_and_answered_in_one_reply(): void
    {
        $this->fakeApis('จัดส่งภายใน 2 วันทำการค่ะ');
        $this->mock(LineVoiceMessageService::class, function ($mock) {
            $mock->shouldReceive('processVoiceMessage')
                ->once()
                ->andReturn(['success' => true, 'text' => 'ส่งของกี่วัน', 'confidence' => 0.95]);
        });

        $event = $this->textEvent('U-voice-1', '');
        $event['message'] = ['id' => '555001', 'type' => 'audio', 'duration' => 3000];

        $this->postWebhook([$event])->assertOk();

        $replies = $this->requestsTo('/v2/bot/message/reply');
        $this->assertCount(1, $replies);
        $this->assertSame('🎧 คุณพูดว่า: "ส่งของกี่วัน"', $replies[0]['messages'][0]['text']);
        $this->assertSame('จัดส่งภายใน 2 วันทำการค่ะ', $replies[0]['messages'][1]['text']);
        $this->assertCount(0, $this->requestsTo('/v2/bot/message/push'), 'เดิมใช้ push 3 ข้อความต่อข้อความเสียง 1 ครั้ง');
    }
}
