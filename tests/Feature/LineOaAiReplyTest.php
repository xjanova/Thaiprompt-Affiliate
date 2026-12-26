<?php

namespace Tests\Feature;

use App\Models\AiBotProfile;
use App\Models\AiConversation;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\AI\ClaudeService;
use App\Services\AI\ConversationManager;
use App\Services\AI\EmbeddingService;
use App\Services\AI\OpenAiService;
use App\Services\LineHybridBotService;
use App\Services\LineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * บอท AI ตอบแชทใน LINE OA หลัก (/api/webhook/line → LineHybridBotService → ConversationManager)
 *
 * เคสที่เคยพัง:
 *   - เรียก logUsage (protected) จากนอกคลาส → Error หลุด catch (\Exception) → ลูกค้าไม่ได้คำตอบเลย
 *   - ClaudeService ทิ้ง system prompt
 *   - EmbeddingService อ่านคีย์จากคอลัมน์ที่ไม่มี → คลังความรู้ว่างเสมอ
 *   - webhook หยิบบอทตัวแรกที่เปิดอยู่ของใครก็ได้ (รวมบอทของสมาชิก)
 *   - gpt-6-luna เป็นรุ่น reasoning: ส่ง max_tokens / temperature ไปแล้วโดน 400
 *   - AI ได้ข้อความเก่าสุดเรียงกลับหลัง คุยยาวแล้วไม่ได้คำถามล่าสุด
 */
class LineOaAiReplyTest extends TestCase
{
    use RefreshDatabase;

    private const OPENAI_KEY = 'sk-test-line-oa-abcdefghijklmnop';

    private User $admin;

    private AiProvider $openai;

    private AiModel $luna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);

        $this->openai = AiProvider::create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'api_endpoint' => 'https://api.openai.com/v1',
            'is_active' => true,
            'config' => ['api_key' => self::OPENAI_KEY],
        ]);

        $this->luna = AiModel::create([
            'provider_id' => $this->openai->id,
            'model_identifier' => 'gpt-6-luna',
            'display_name' => 'GPT-6 Luna',
            'context_window' => 1050000,
            'is_active' => true,
            'pricing' => ['input' => 0.0001, 'output' => 0.0005],
        ]);
    }

    private function makeBot(User $owner, array $attributes = []): AiBotProfile
    {
        return AiBotProfile::create(array_merge([
            'owner_id' => $owner->id,
            'provider_id' => $this->openai->id,
            'model_id' => $this->luna->id,
            'name' => 'บอทไทยพร้อม',
            'system_prompt' => 'คุณคือผู้ช่วยของไทยพร้อม',
            'is_active' => true,
        ], $attributes));
    }

    private function fakeOpenAiReply(string $text): void
    {
        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => $text],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 12, 'total_tokens' => 42],
            ]),
        ]);
    }

    public function test_gpt_6_luna_payload_uses_reasoning_parameters(): void
    {
        $payload = (new OpenAiService($this->openai, $this->luna))->buildChatPayload(
            [['role' => 'user', 'content' => 'สวัสดี']],
            ['max_tokens' => 500, 'temperature' => 0.7, 'top_p' => 1]
        );

        $this->assertSame('gpt-6-luna', $payload['model']);
        $this->assertSame(2000, $payload['max_completion_tokens']);
        $this->assertSame('low', $payload['reasoning_effort']);
        $this->assertArrayNotHasKey('max_tokens', $payload);
        $this->assertArrayNotHasKey('temperature', $payload);
        $this->assertArrayNotHasKey('top_p', $payload);
    }

    public function test_older_openai_model_keeps_classic_parameters(): void
    {
        $classic = AiModel::create([
            'provider_id' => $this->openai->id,
            'model_identifier' => 'gpt-4o-mini',
            'display_name' => 'GPT-4o mini',
            'is_active' => true,
        ]);

        $payload = (new OpenAiService($this->openai, $classic))->buildChatPayload(
            [['role' => 'user', 'content' => 'สวัสดี']],
            ['max_tokens' => 500, 'temperature' => 0.3]
        );

        $this->assertSame(500, $payload['max_tokens']);
        $this->assertSame(0.3, $payload['temperature']);
        $this->assertArrayNotHasKey('reasoning_effort', $payload);
    }

    public function test_reply_comes_back_and_usage_is_logged(): void
    {
        $this->fakeOpenAiReply('ยินดีให้บริการค่ะ');

        $customer = User::factory()->create();
        $manager = new ConversationManager($this->makeBot($this->admin));
        $conversation = $manager->startConversation($customer, 'U-line-1');

        $result = $manager->sendMessage($conversation, 'สินค้าส่งกี่วัน');

        $this->assertTrue($result['success']);
        $this->assertSame('ยินดีให้บริการค่ะ', $result['message']);
        $this->assertSame(1, AiUsageLog::where('conversation_id', $conversation->id)->count());

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer '.self::OPENAI_KEY)
                && $request['model'] === 'gpt-6-luna'
                && $request['reasoning_effort'] === 'low'
                && $request['messages'][0]['role'] === 'system';
        });
    }

    public function test_reply_still_returned_when_usage_log_cannot_be_saved(): void
    {
        // บันทึก usage log ไม่ได้ต้องไม่ขวางคำตอบที่ส่งให้ลูกค้า
        AiUsageLog::creating(fn () => throw new \RuntimeException('บันทึกไม่ได้'));
        $this->fakeOpenAiReply('ตอบได้ตามปกติค่ะ');

        $manager = new ConversationManager($this->makeBot($this->admin));
        $conversation = $manager->startConversation(null, 'U-line-guest');

        $result = $manager->sendMessage($conversation, 'สอบถามหน่อยค่ะ');

        $this->assertTrue($result['success']);
        $this->assertSame('ตอบได้ตามปกติค่ะ', $result['message']);
        $this->assertSame(0, AiUsageLog::count());
    }

    public function test_usage_of_a_line_guest_is_logged_under_the_bot_owner(): void
    {
        // ลูกค้า LINE ที่ยังไม่ผูกบัญชี → conversation ไม่มี user_id แต่ ai_usage_logs.user_id ห้ามว่าง
        $this->fakeOpenAiReply('สวัสดีค่ะ');

        $manager = new ConversationManager($this->makeBot($this->admin));
        $manager->sendMessage($manager->startConversation(null, 'U-line-guest'), 'สวัสดี');

        $this->assertSame($this->admin->id, AiUsageLog::sole()->user_id);
    }

    /**
     * คุยกันหลายรอบ ห่างกันรอบละ 1 นาที — ข้อความที่บันทึกในวินาทีเดียวกันจะไม่เห็นว่าเรียงผิด
     */
    private function chat(ConversationManager $manager, AiConversation $conversation, int $rounds, array $options = []): void
    {
        for ($i = 1; $i <= $rounds; $i++) {
            $this->travel(1)->minutes();
            $manager->sendMessage($conversation, "คำถามที่ {$i}", $options);
        }
    }

    public function test_ai_reads_the_latest_messages_in_the_order_they_were_sent(): void
    {
        $this->fakeOpenAiReply('คำตอบ');
        $manager = new ConversationManager($this->makeBot($this->admin));
        $conversation = $manager->startConversation(null, 'U-line-long');

        $this->chat($manager, $conversation, 3, ['context_size' => 4]);

        $second = Http::recorded()[1][0]['messages'];
        $this->assertSame(['คำถามที่ 1', 'คำตอบ', 'คำถามที่ 2'], array_column(array_slice($second, 1), 'content'), 'ต้องเรียงถูกตั้งแต่ข้อความที่ 2');

        $sent = Http::recorded()->last()[0]['messages'];
        $this->assertSame(['คำถามที่ 2', 'คำตอบ', 'คำถามที่ 3'], array_column(array_slice($sent, 1), 'content'));
        $this->assertSame(['system', 'user', 'assistant', 'user'], array_column($sent, 'role'), 'ต้องเริ่มที่คำถาม ไม่ใช่คำตอบที่คำถามถูกตัดไปแล้ว');
    }

    public function test_ai_still_gets_the_new_question_in_a_long_chat(): void
    {
        $this->fakeOpenAiReply('คำตอบ');
        $manager = new ConversationManager($this->makeBot($this->admin));
        $conversation = $manager->startConversation(null, 'U-line-longer');

        $this->chat($manager, $conversation, 12); // เกินเพดาน 20 ข้อความย้อนหลัง

        $sent = Http::recorded()->last()[0]['messages'];
        $this->assertSame(['role' => 'user', 'content' => 'คำถามที่ 12'], end($sent));
        $this->assertNotContains('คำถามที่ 1', array_column($sent, 'content'));
        $this->assertSame(['คำตอบ', 'คำถามที่ 12', 'คำตอบ'], array_column($conversation->getContext(3), 'content'));
    }

    public function test_pruning_keeps_the_latest_messages(): void
    {
        $this->fakeOpenAiReply('คำตอบ');
        $manager = new ConversationManager($this->makeBot($this->admin));
        $conversation = $manager->startConversation(null, 'U-line-prune');
        $this->chat($manager, $conversation, 3);

        $this->assertSame(4, $manager->pruneOldMessages($conversation, 2));

        $this->assertSame(['คำถามที่ 3', 'คำตอบ'], $conversation->messages()->orderBy('id')->pluck('content')->all());
    }

    public function test_hybrid_bot_pushes_ai_reply_to_customer(): void
    {
        $this->fakeOpenAiReply('สินค้าจัดส่งภายใน 2 วันค่ะ');

        $this->mock(LineService::class, function ($mock) {
            $mock->shouldReceive('sendPushMessage')
                ->once()
                ->with('U-line-2', 'สินค้าจัดส่งภายใน 2 วันค่ะ');
        });

        $result = app(LineHybridBotService::class)->processMessage(
            'U-line-2',
            'ส่งของกี่วันคะ',
            null,
            $this->makeBot($this->admin)
        );

        $this->assertTrue($result['success']);
        $this->assertSame('ai_bot', $result['type']);
    }

    public function test_main_line_oa_bot_ignores_member_bots(): void
    {
        $member = User::factory()->create(['role' => 'user', 'is_super_admin' => false]);
        $this->makeBot($member, ['name' => 'บอทของสมาชิก']); // id น้อยกว่า แต่ไม่ใช่ของแอดมิน
        $adminBot = $this->makeBot($this->admin, ['name' => 'บอทของแอดมิน']);

        $this->assertSame($adminBot->id, AiBotProfile::mainLineOaBot()?->id);
    }

    public function test_main_line_oa_bot_follows_configured_id(): void
    {
        $this->makeBot($this->admin, ['name' => 'บอทแรก']);
        $chosen = $this->makeBot($this->admin, ['name' => 'บอทที่ตั้งไว้']);

        config(['services.line.main_ai_bot_id' => $chosen->id]);

        $this->assertSame($chosen->id, AiBotProfile::mainLineOaBot()?->id);
    }

    public function test_main_line_oa_bot_is_null_when_only_member_bots_exist(): void
    {
        $member = User::factory()->create(['role' => 'user', 'is_super_admin' => false]);
        $this->makeBot($member);

        $this->assertNull(AiBotProfile::mainLineOaBot());
    }

    public function test_claude_receives_system_prompt(): void
    {
        $anthropic = AiProvider::create([
            'name' => 'anthropic',
            'display_name' => 'Anthropic',
            'api_endpoint' => 'https://api.anthropic.com/v1',
            'is_active' => true,
            'config' => ['api_key' => 'sk-ant-test-abcdefghijklmnop'],
        ]);
        $model = AiModel::create([
            'provider_id' => $anthropic->id,
            'model_identifier' => 'claude-sonnet-5-5',
            'display_name' => 'Claude Sonnet',
            'is_active' => true,
        ]);

        Http::fake([
            'api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'text', 'text' => 'สวัสดีค่ะ']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]);

        $result = (new ClaudeService($anthropic, $model))->chat([
            ['role' => 'system', 'content' => 'คุณคือผู้ช่วยของไทยพร้อม'],
            ['role' => 'system', 'content' => 'ข้อมูลจากคลังความรู้'],
            ['role' => 'user', 'content' => 'สวัสดี'],
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('สวัสดีค่ะ', $result['content']);

        Http::assertSent(function (Request $request) {
            $roles = array_column($request['messages'], 'role');

            return str_contains($request['system'] ?? '', 'คุณคือผู้ช่วยของไทยพร้อม')
                && str_contains($request['system'] ?? '', 'ข้อมูลจากคลังความรู้')
                && ! in_array('system', $roles, true);
        });
    }

    public function test_embedding_uses_provider_key(): void
    {
        Http::fake([
            'api.openai.com/v1/embeddings' => Http::response([
                'data' => [['embedding' => [0.1, 0.2, 0.3]]],
                'usage' => ['total_tokens' => 3],
            ]),
        ]);

        $result = (new EmbeddingService($this->openai))->createEmbedding('สินค้าขายดี');

        $this->assertTrue($result['success']);
        $this->assertSame(3, $result['dimension']);

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.self::OPENAI_KEY));
    }
}
