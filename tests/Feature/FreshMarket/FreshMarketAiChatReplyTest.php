<?php

namespace Tests\Feature\FreshMarket;

use App\Models\AiApiKey;
use App\Models\FreshMarketConversation;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Services\FreshMarketChannelManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * การตอบของ "พี่ตลาด" (AI ใน LINE OA ตลาดไทยพร้อม) — ต้องใช้ MySQL
 *
 * ครอบคลุมจุดที่ลูกค้าเคยถามแล้ว "ไม่ได้คำตอบ / ได้คำตอบผิดรูป":
 * - พิมพ์ "คุยกับ AI" ตามที่เมนูช่วยเหลือบอก แล้วไม่เข้าโหมดคุย
 * - กดปุ่มที่ AI แนะนำ (เช่น "🛒 ซื้อของ") แล้วไม่เข้าขั้นตอนซื้อ เพราะป้ายปุ่มมีอีโมจินำหน้า
 * - AI ตอบ JSON ไม่สะอาด (ครอบ ``` / ขาดท้าย) แล้วลูกค้าเห็น JSON ดิบ
 * - AI ตอบว่าง แล้วบอทเงียบ
 * - คำถามเดียวกันถูกส่งให้ AI สองครั้ง · AI ไม่มีข้อเท็จจริงของระบบ (เช่น ไม่มีเก็บเงินปลายทาง)
 * - พิมพ์เลขออเดอร์ตามที่เมนูบอก แล้วได้เมนูหลักกลับมา
 * - ถามคำถามตอน AI ปิดอยู่ แล้วได้เมนูเดิมโดยไม่บอกว่าต้องกดปุ่มไหน
 * - LINE ปฏิเสธข้อความที่มีปุ่ม (400) แล้วลูกค้าไม่ได้อะไรเลย
 *
 * หมายเหตุ: ไม่เรียก Http::fake() เปล่าๆ ใน setUp — Laravel ใช้ stub ตัวแรกที่ตอบได้
 * ถ้าดักทุก URL ไว้ก่อน stub ของแต่ละเทสต์จะไม่ถูกใช้เลย
 */
class FreshMarketAiChatReplyTest extends TestCase
{
    use RefreshDatabase;

    private const LINE_USER_ID = 'Uaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();

        // ห้ามยิงออกเน็ตจริง — เทสต์ไหนลืมดัก HTTP จะพังทันที
        Http::preventStrayRequests();
        Cache::flush();
        $this->makeSettings();
        Setting::set('fresh_market.auto_approve_sellers', '1', 'boolean', 'fresh_market');
        // บริการ AI ไม่ยิงออกไปด้วยคีย์ว่างแล้ว → ต้องมีคีย์แชทใน Pool ให้ค่ายที่ตั้งไว้ (groq)
        $this->makeKey('groq');
    }

    private function makeKey(string $provider, array $overrides = []): AiApiKey
    {
        return AiApiKey::create(array_merge([
            'name' => "เทส {$provider}",
            'provider' => $provider,
            'api_key' => "test-{$provider}-key",
            'is_active' => true,
            'priority' => 50,
            'purpose' => 'chat',
            'last_test_passed_at' => now(),
        ], $overrides));
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    private function makeSettings(array $overrides = []): void
    {
        // โทเคน LINE เป็นฟิลด์ที่ห้าม mass-assign (create() จะทิ้งค่าไปเงียบๆ) → ต้องตั้งผ่าน setLineCredentials()
        $accessToken = $overrides['line_channel_access_token'] ?? null;
        unset($overrides['line_channel_access_token']);

        FreshMarketSetting::query()->delete();
        FreshMarketSetting::clearCache();
        $settings = FreshMarketSetting::create(array_merge([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ',
            'ai_provider' => 'groq',
            'ai_model' => 'llama-3.3-70b-versatile',
            'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage',
            'escrow_enabled' => true,
            'cod_enabled' => true,
            'rider_enabled' => false,
            'cashback_enabled' => false,
            'mlm_commission_enabled' => false,
        ], $overrides));

        if ($accessToken !== null) {
            $settings->setLineCredentials(null, $accessToken);
        }

        FreshMarketSetting::clearCache();
    }

    /**
     * ดักคำตอบจาก AI (groq) — แต่ละค่าคือข้อความที่โมเดลตอบกลับมา เรียงตามลำดับการเรียก
     *
     * ต้องเรียกครั้งเดียวต่อเทสต์ (stub ตัวแรกชนะ) — หลายคำตอบให้ส่งมาหลายค่า
     */
    private function fakeAi(?string ...$contents): void
    {
        $sequence = Http::sequence();
        foreach ($contents as $content) {
            $sequence->push([
                'choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']],
                'usage' => ['total_tokens' => 42],
            ]);
        }

        Http::fake([
            'api.groq.com/*' => $sequence,
            '*' => Http::response(),
        ]);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        Wallet::create(['user_id' => $user->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);

        return $user;
    }

    private function makeShop(User $owner): FreshMarketSeller
    {
        return FreshMarketSeller::create([
            'user_id' => $owner->id,
            'shop_name' => 'ร้านทดสอบ',
            'phone' => '0812345678',
            'address' => 'ตลาดทดสอบ',
            'latitude' => 13.75,
            'longitude' => 100.5,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'subscription_type' => 'free',
        ]);
    }

    private function makeOrder(FreshMarketSeller $shop, User $buyer, string $orderNumber): FreshMarketOrder
    {
        return FreshMarketOrder::create([
            'order_number' => $orderNumber,
            'buyer_id' => $buyer->id,
            'seller_id' => $shop->id,
            'quantity' => 1,
            'unit_price' => 100,
            'total_amount' => 100,
            'platform_fee' => 10,
            'gp_rate' => 10,
            'seller_earning' => 90,
            'delivery_type' => 'pickup',
            'delivery_fee' => 0,
            'payment_method' => 'wallet',
            'payment_status' => 'paid',
            'order_status' => 'completed',
        ]);
    }

    private function makeConversation(?User $user = null, bool $aiChat = false, string $lineUserId = self::LINE_USER_ID): FreshMarketConversation
    {
        return FreshMarketConversation::create([
            'line_user_id' => $lineUserId,
            'user_id' => $user?->id,
            'role' => 'buyer',
            'conversation_state' => FreshMarketConversation::STATE_IDLE,
            'state_updated_at' => now(),
            'context' => $aiChat ? ['ai_chat' => ['active' => true]] : null,
        ]);
    }

    private function callProtected(FreshMarketChannelManager $manager, string $method, mixed ...$args): mixed
    {
        return (new \ReflectionMethod($manager, $method))->invoke($manager, ...$args);
    }

    // =====================================================
    // คำสั่งที่พิมพ์/กดปุ่ม
    // =====================================================

    public function test_typing_chat_with_ai_enters_ai_chat_mode(): void
    {
        Http::fake();
        $this->makeConversation();
        $manager = new FreshMarketChannelManager;

        // ทั้งแบบพิมพ์เอง และแบบป้ายปุ่มที่มีอีโมจินำหน้า (กดปุ่มแบบ message จะส่งป้ายกลับมาทั้งป้าย)
        foreach (['คุยกับ AI', '💬 คุยกับ AI', 'ถามพี่ตลาด'] as $typed) {
            FreshMarketConversation::where('line_user_id', self::LINE_USER_ID)->update(['context' => null]);

            $reply = $manager->processMessage(self::LINE_USER_ID, $typed);

            $conversation = FreshMarketConversation::where('line_user_id', self::LINE_USER_ID)->firstOrFail();
            $this->assertTrue(
                (bool) ($conversation->getFlowContext('ai_chat')['active'] ?? false),
                "พิมพ์ \"{$typed}\" ต้องเข้าโหมดคุยกับ AI"
            );
            $this->assertStringContainsString('โหมดคุยกับ', $reply['text']);
        }
    }

    public function test_button_label_with_emoji_runs_the_command(): void
    {
        Http::fake();
        $this->makeConversation(null, true);
        $manager = new FreshMarketChannelManager;

        $reply = $manager->processMessage(self::LINE_USER_ID, '🛒 ซื้อของ');

        $conversation = FreshMarketConversation::where('line_user_id', self::LINE_USER_ID)->firstOrFail();
        $this->assertSame(FreshMarketConversation::STATE_SEARCH_LOCATION, $conversation->conversation_state);
        $this->assertStringContainsString('ส่งตำแหน่ง', $reply['text']);
        // เข้าขั้นตอนซื้อแล้วต้องไม่ถาม AI
        Http::assertNothingSent();
    }

    public function test_sentence_containing_a_command_word_is_not_hijacked(): void
    {
        Http::fake();
        $manager = new FreshMarketChannelManager;

        $this->assertNull($this->callProtected($manager, 'detectCommand', 'ผมไม่ได้จะซื้อ'));
        $this->assertNull($this->callProtected($manager, 'detectCommand', '👍'));
        $this->assertSame('menu', $this->callProtected($manager, 'detectCommand', '🔙 กลับเมนู'));
        $this->assertSame('sell', $this->callProtected($manager, 'detectCommand', '🏷️ ลงขาย'));
        $this->assertSame('my_orders', $this->callProtected($manager, 'detectCommand', 'ออเดอร์?'));
    }

    // =====================================================
    // คำตอบจาก AI
    // =====================================================

    public function test_ai_suggested_buttons_become_working_quick_replies(): void
    {
        $this->fakeAi(json_encode([
            'text' => '**ส่งถึงบ้านได้ค่ะ** ถ้าพื้นที่นั้นมีไรเดอร์',
            'buttons' => ['🛒 ซื้อของ', 'ส่งถึงบ้านยังไง', 123, '🛒 ซื้อของ', '🔙 กลับเมนู'],
        ], JSON_UNESCAPED_UNICODE));
        $this->makeConversation(null, true);

        $reply = (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'ส่งถึงบ้านไหมคะ');

        // markdown ถูกล้างออก (LINE ไม่แสดงตัวหนา)
        // AI ตอบเป็นผู้หญิงก็ต้องออกเป็นผู้ชาย และมีลิงก์หน้าที่ควรไปต่อท้าย
        $this->assertStringStartsWith('ส่งถึงบ้านได้ครับ ถ้าพื้นที่นั้นมีไรเดอร์', $reply['text']);
        $this->assertStringContainsString(route('taladsod.home'), $reply['text']);

        $this->assertSame([
            // ปุ่มที่ตรงคำสั่งระบบ → postback พาเข้าขั้นตอนซื้อจริง
            ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
            // ปุ่มอื่น → ส่งเป็นคำถามต่อ
            ['label' => 'ส่งถึงบ้านยังไง', 'text' => 'ส่งถึงบ้านยังไง'],
            // ปุ่มที่ไม่ใช่ข้อความ/ซ้ำ ถูกทิ้ง · ปิดท้ายด้วยกลับเมนูหนึ่งปุ่มเสมอ
            ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'],
        ], $reply['quick_replies']);
    }

    public function test_ai_reply_is_never_shown_as_raw_json(): void
    {
        Http::fake();
        $manager = new FreshMarketChannelManager;
        $parse = fn (string $raw): array => $this->callProtected($manager, 'parseAIStructuredResponse', $raw);

        // ครอบด้วย ```json
        $fenced = $parse("```json\n{\"text\":\"สวัสดีค่ะ\",\"buttons\":[\"ซื้อของ\"]}\n```");
        $this->assertSame('สวัสดีค่ะ', $fenced['text']);
        $this->assertSame(['ซื้อของ'], $fenced['buttons']);

        // มีคำเกริ่นก่อน JSON
        $embedded = $parse('ได้เลยค่ะ {"text":"กดปุ่มซื้อของได้เลยค่ะ","buttons":[]} ขอบคุณค่ะ');
        $this->assertSame('กดปุ่มซื้อของได้เลยค่ะ', $embedded['text']);

        // JSON ขาดท้าย (โดนตัดที่ max_tokens) → ได้ข้อความเท่าที่มี ไม่มีวงเล็บปีกกา
        $truncated = $parse('{"text":"จ่ายผ่าน Wallet ก่อนสั่งค่ะ\nเงินพักไว้จน');
        $this->assertStringStartsWith('จ่ายผ่าน Wallet ก่อนสั่งค่ะ', $truncated['text']);
        $this->assertStringNotContainsString('{', $truncated['text']);
        $this->assertStringNotContainsString('"text"', $truncated['text']);

        // โครง JSON ที่ไม่มีข้อความ → ถือว่าตอบว่าง (ผู้เรียกใช้ข้อความสำรอง)
        $this->assertSame('', $parse('{"buttons":["ซื้อของ"]}')['text']);
        $this->assertSame('', $parse('{"text": 5}')['text']);
        $this->assertSame('', $parse('   ')['text']);

        // ข้อความธรรมดา → ใช้ตรงๆ
        $this->assertSame('ได้ค่ะ', $parse('ได้ค่ะ')['text']);
    }

    public function test_empty_ai_answer_gets_a_fallback_instead_of_silence(): void
    {
        // ตอบ null / ตอบว่าง / ตอบมาแต่โครง JSON ไม่มีข้อความ
        $this->fakeAi(null, '', '{"buttons":["ซื้อของ"]}');

        foreach (['c', 'd', 'e'] as $suffix) {
            $lineUserId = 'U'.str_repeat($suffix, 32);
            $this->makeConversation(null, true, $lineUserId);

            $reply = (new FreshMarketChannelManager)->processMessage($lineUserId, 'แกงจืดทำยังไงให้อร่อยคะ');

            $this->assertStringContainsString('ไม่สามารถตอบได้ชั่วคราว', $reply['text']);
            $this->assertNotEmpty($reply['quick_replies']);
        }
    }

    public function test_ai_request_carries_platform_facts_and_the_question_only_once(): void
    {
        $this->fakeAi('{"text":"ไม่มีเก็บเงินปลายทางค่ะ","buttons":["🔙 กลับเมนู"]}');
        $this->makeConversation(null, true);

        (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'เก็บเงินปลายทางได้ไหมคะ');

        Http::assertSent(function (Request $request) {
            if (! str_contains($request->url(), 'api.groq.com')) {
                return false;
            }

            $messages = $request->data()['messages'] ?? [];
            $system = (string) ($messages[0]['content'] ?? '');
            $sameQuestion = array_filter(
                $messages,
                fn ($m) => ($m['role'] ?? '') === 'user' && ($m['content'] ?? '') === 'เก็บเงินปลายทางได้ไหมคะ'
            );

            return ($messages[0]['role'] ?? '') === 'system'
                // ข้อเท็จจริงของระบบ + กฎห้ามเดา ต้องอยู่ในคำสั่งตั้งต้นทุกครั้ง
                && str_contains($system, 'ไม่มีเก็บเงินปลายทาง')
                && str_contains($system, 'ห้ามแต่งหรือเดา')
                // คำถามเดียวกันต้องไปถึงโมเดลครั้งเดียว (เดิมซ้ำ 2 ครั้ง)
                && count($sameQuestion) === 1;
        });
    }

    // =====================================================
    // เลขออเดอร์ที่พิมพ์มา
    // =====================================================

    public function test_typed_order_number_shows_status_to_its_owner_only(): void
    {
        Http::fake();
        $buyer = $this->makeUser();
        $shop = $this->makeShop($this->makeUser());
        $this->makeOrder($shop, $buyer, 'TSD261217AB12C');

        // เจ้าของออเดอร์ (พิมพ์ตัวเล็ก/มีคำอื่นปนก็ต้องเจอ)
        $this->makeConversation($buyer);
        $own = (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'เช็คออเดอร์ tsd261217ab12c หน่อยค่ะ');
        $this->assertStringContainsString('ออเดอร์ #TSD261217AB12C', $own['text']);
        $this->assertStringContainsString('เสร็จสมบูรณ์', $own['text']);

        // คนอื่นพิมพ์เลขเดียวกัน → ตอบเหมือนไม่พบ (ไม่บอกสถานะ ไม่ยืนยันว่ามีเลขนี้)
        $otherLineId = 'U'.str_repeat('b', 32);
        $this->makeConversation($this->makeUser(), false, $otherLineId);
        $other = (new FreshMarketChannelManager)->processMessage($otherLineId, 'TSD261217AB12C');
        $this->assertStringContainsString('ไม่พบออเดอร์ #TSD261217AB12C', $other['text']);
        $this->assertStringNotContainsString('เสร็จสมบูรณ์', $other['text']);

        Http::assertNothingSent();
    }

    // =====================================================
    // ถามตอน AI ปิดอยู่
    // =====================================================

    public function test_question_while_ai_is_off_points_to_the_chat_button(): void
    {
        Http::fake();
        $this->makeConversation();
        $manager = new FreshMarketChannelManager;

        // เรื่องของไทยพร้อม → ระบบตอบจากข้อมูลจริงได้เลย ไม่ต้องรอ AI
        $known = $manager->processMessage(self::LINE_USER_ID, 'ส่งถึงบ้านไหมคะ');
        $this->assertStringContainsString('ค่าส่งเริ่มต้น', $known['text']);
        $this->assertStringNotContainsString('กดปุ่ม "💬 คุยกับ AI"', $known['text']);

        // เรื่องที่ต้องใช้ AI → บอกทางไปคุยกับ AI ไว้บนสุด + เมนู 5 ปุ่มเดิม
        $question = $manager->processMessage(self::LINE_USER_ID, 'แกงจืดทำยังไงให้อร่อยคะ');
        $this->assertStringContainsString('กดปุ่ม "💬 คุยกับ AI"', $question['text']);
        $this->assertCount(5, $question['quick_replies']);

        // คำทักสั้นๆ → เมนูปกติ ไม่ต้องมีคำแนะนำเพิ่ม
        $greeting = $manager->processMessage(self::LINE_USER_ID, 'ดีจ้า');
        $this->assertStringNotContainsString('กดปุ่ม "💬 คุยกับ AI"', $greeting['text']);
        $this->assertCount(5, $greeting['quick_replies']);

        // AI ปิดอยู่ = ไม่เรียก AI
        Http::assertNothingSent();
    }

    public function test_question_is_answered_directly_when_admin_enables_ai_in_idle(): void
    {
        $this->makeSettings(['ai_enabled_in_idle' => true]);
        $this->fakeAi('{"text":"ได้ค่ะ ถ้าพื้นที่นั้นมีไรเดอร์","buttons":["🔙 กลับเมนู"]}');
        $this->makeConversation();

        $reply = (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'ส่งถึงบ้านไหมคะ');

        $this->assertStringStartsWith('ได้ครับ ถ้าพื้นที่นั้นมีไรเดอร์', $reply['text']);
    }

    // =====================================================
    // ส่งกลับ LINE
    // =====================================================

    public function test_reply_falls_back_to_plain_text_when_line_rejects_buttons(): void
    {
        $this->makeSettings(['line_channel_access_token' => 'test-token']);
        Http::fake([
            'api.line.me/v2/bot/message/reply' => Http::sequence()
                ->push(['message' => 'The request body has 1 error(s)'], 400)
                ->push([], 200),
            '*' => Http::response(),
        ]);
        $this->makeConversation();

        (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'ช่วยเหลือ', ['reply_token' => 'reply-token-1']);

        $replies = Http::recorded(fn (Request $request) => str_contains($request->url(), '/message/reply'))->values();
        $this->assertCount(2, $replies, 'LINE ตอบ 400 ต้องส่งใหม่อีกครั้งเป็นข้อความล้วน');

        $first = $replies[0][0]->data();
        $second = $replies[1][0]->data();
        $this->assertArrayHasKey('quickReply', $first['messages'][0]);
        $this->assertCount(1, $second['messages']);
        $this->assertSame('text', $second['messages'][0]['type']);
        $this->assertArrayNotHasKey('quickReply', $second['messages'][0]);
        $this->assertSame($first['messages'][0]['text'], $second['messages'][0]['text']);
        // ใช้ reply (ฟรี) เท่านั้น ห้ามหนีไป push ที่มีโควตา
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/message/push'));
    }

    public function test_dead_reply_token_is_not_retried(): void
    {
        $this->makeSettings(['line_channel_access_token' => 'test-token']);
        Http::fake([
            'api.line.me/v2/bot/message/reply' => Http::response(['message' => 'Invalid reply token'], 400),
            '*' => Http::response(),
        ]);
        $this->makeConversation();

        (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'ช่วยเหลือ', ['reply_token' => 'expired-token']);

        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), '/message/reply')));
    }

    // =====================================================
    // คีย์ AI ใน Pool (2026-12-19: คีย์ groq ถูกปิดหมด → 401 ทุกครั้ง พี่ตลาดตอบไม่ได้)
    // =====================================================

    public function test_falls_back_to_gemini_when_configured_provider_has_no_usable_key(): void
    {
        // สภาพเดียวกับ prod: ตั้ง groq + llama ไว้ แต่คีย์ groq ทุกตัวถูกปิด · Gemini มีคีย์แชทเปิดอยู่
        AiApiKey::query()->update(['is_active' => false]);
        $this->makeKey('gemini', ['model' => 'gemini-3.5-flash-lite']);
        // คีย์สงวนของงานอื่น ห้ามถูกหยิบมาใช้แชท
        $this->makeKey('openai', ['purpose' => 'sensitive', 'priority' => 100]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '{"text":"ใส่รากผักชีค่ะ","buttons":[]}']]], 'finishReason' => 'STOP']],
                'usageMetadata' => ['totalTokenCount' => 30],
            ]),
            '*' => Http::response(),
        ]);
        $this->makeConversation(null, true);

        $reply = (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'แกงจืดทำยังไงให้อร่อยคะ');

        $this->assertSame('ใส่รากผักชีครับ', $reply['text']);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.groq.com'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.openai.com'));
        Http::assertSent(function (Request $request) {
            if (! str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                return false;
            }
            $data = $request->data();

            // ใช้โมเดลของคีย์ (llama ของ groq ใช้กับ Gemini ไม่ได้) · คำสั่งระบบไปอยู่ systemInstruction
            return str_contains($request->url(), '/models/gemini-3.5-flash-lite:generateContent')
                && $request->hasHeader('x-goog-api-key', 'test-gemini-key')
                && str_contains((string) ($data['systemInstruction']['parts'][0]['text'] ?? ''), 'ไม่มีเก็บเงินปลายทาง')
                && ($data['contents'][0]['role'] ?? '') === 'user'
                && end($data['contents'])['parts'][0]['text'] === 'แกงจืดทำยังไงให้อร่อยคะ';
        });
    }

    public function test_no_usable_key_anywhere_replies_with_fallback_without_calling_out(): void
    {
        AiApiKey::query()->update(['is_active' => false]);
        Http::fake(['*' => Http::response()]);
        $this->makeConversation(null, true);

        $reply = (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'มีผักอะไรบ้างคะ');

        // ลูกค้าได้คำตอบเสมอ ไม่เงียบ และไม่ยิงไปหาค่าย AI ด้วยคีย์ว่าง (เดิมได้ 401)
        $this->assertNotSame('', trim((string) $reply['text']));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.groq.com')
            || str_contains($request->url(), 'generativelanguage.googleapis.com'));
    }

    public function test_retired_model_on_configured_provider_uses_the_key_model(): void
    {
        // ค่ายเดิม groq มีคีย์ใช้ได้ แต่ llama-3.3-70b ถูกค่ายปิดแล้ว → ใช้โมเดลของคีย์
        AiApiKey::query()->update(['model' => 'openai/gpt-oss-120b']);
        $this->fakeAi('{"text":"ได้ค่ะ","buttons":[]}');
        $this->makeConversation(null, true);

        (new FreshMarketChannelManager)->processMessage(self::LINE_USER_ID, 'ส่งถึงบ้านไหมคะ');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.groq.com')
            && ($request->data()['model'] ?? null) === 'openai/gpt-oss-120b'
            && ($request->data()['reasoning_effort'] ?? null) === 'low');
    }

    public function test_redelivered_line_event_is_processed_once(): void
    {
        $this->makeSettings(['line_channel_id' => '1234567890', 'line_channel_access_token' => 'test-token']);
        FreshMarketSetting::getSettings()->setLineCredentials('test-secret', null);
        FreshMarketSetting::clearCache();
        Http::fake(['*' => Http::response()]);

        $body = json_encode(['destination' => 'Uxxx', 'events' => [[
            'type' => 'message',
            'webhookEventId' => '01JTESTEVENT0000000000000',
            'deliveryContext' => ['isRedelivery' => false],
            'replyToken' => 'reply-token-1',
            'source' => ['type' => 'user', 'userId' => self::LINE_USER_ID],
            'message' => ['type' => 'sticker', 'id' => '1', 'packageId' => '1', 'stickerId' => '1'],
        ]]]);
        $headers = [
            'X-Line-Signature' => base64_encode(hash_hmac('sha256', $body, 'test-secret', true)),
            'Content-Type' => 'application/json',
        ];

        // LINE ส่ง event เดิมซ้ำ (redelivery) — ตอบ 200 ทั้งสองครั้ง แต่ตอบลูกค้าครั้งเดียว
        $this->call('POST', route('webhook.line.taladsod'), [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();
        $this->call('POST', route('webhook.line.taladsod'), [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();

        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), '/message/reply')));
    }
}
