<?php

namespace Tests\Feature;

use App\Models\AiBotProfile;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\ChatbotPlatformIntegration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBotPackageSellers;
use Tests\TestCase;

/**
 * 🤖 (2026-12-25) ลูกค้าที่ซื้อแพ็กเกจบอทต้องสร้าง ดู และแก้ไขบอทบนเว็บได้จริง
 *
 * เดิม POST/PUT /chatbot ได้ 500 ทุกครั้ง เพราะเขียนคอลัมน์ที่ ai_bot_profiles ไม่มี (display_name, line_oa_*)
 *
 * สิ่งที่ห้ามหลุด:
 *   1. ค่าลับของ LINE อยู่ใน chatbot_platform_integrations ที่เดียว เข้ารหัส และไม่ถูกพิมพ์กลับลงหน้าหรือ session
 *   2. บอทเดิมที่ไม่มีชื่อแสดง เปิด แก้ และบันทึกได้
 *   3. แก้ช่องหนึ่งแล้วช่องอื่นไม่ถูกรีเซ็ต
 *
 * @group chatbot
 */
class ChatbotManageBotTest extends TestCase
{
    use MakesBotPackageSellers, RefreshDatabase;

    private const SECRET = 'line-secret-0123456789abcdef';

    private const TOKEN = 'line-token-abcdefghijklmnopqrstuvwxyz';

    private User $seller;

    private AiProvider $provider;

    private AiModel $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = $this->sellerOn($this->botPackage());
        $this->provider = $this->provider('openai', 'OpenAI');
        $this->model = $this->model($this->provider, 'gpt-4o-mini', 'GPT-4o mini');
    }

    private function provider(string $name, string $label, bool $active = true): AiProvider
    {
        return AiProvider::create([
            'name' => $name, 'display_name' => $label, 'api_endpoint' => 'https://example.test/v1', 'is_active' => $active,
            'config' => ['api_key' => 'sk-must-not-reach-the-page'],
        ]);
    }

    private function model(AiProvider $provider, string $identifier, string $label, bool $active = true): AiModel
    {
        return AiModel::create([
            'provider_id' => $provider->id, 'model_identifier' => $identifier, 'display_name' => $label, 'is_active' => $active,
        ]);
    }

    /** ค่าที่ฟอร์มส่งจริง: ช่องติ๊กเป็น 0/1 และช่อง LINE ว่างก็ถูกส่งมาด้วย */
    private function form(array $changes = []): array
    {
        return $changes + [
            'name' => 'coffee-bot',
            'display_name' => 'ผู้ช่วยร้านกาแฟ',
            'description' => 'ตอบเมนูและเวลาเปิดร้าน',
            'provider_id' => (string) $this->provider->id,
            'model_id' => (string) $this->model->id,
            'system_prompt' => 'ตอบสั้นและสุภาพ',
            'temperature' => '0.55',
            'max_tokens' => '1234',
            'top_p' => '0.9',
            'frequency_penalty' => '0.25',
            'presence_penalty' => '-0.5',
            'is_public' => '0',
            'enable_knowledge_base' => '1',
            'line_oa_channel_id' => '',
            'line_oa_channel_secret' => '',
            'line_oa_access_token' => '',
        ];
    }

    private function lineFields(array $changes = []): array
    {
        return $changes + [
            'line_oa_channel_id' => '1650000001',
            'line_oa_channel_secret' => self::SECRET,
            'line_oa_access_token' => self::TOKEN,
        ];
    }

    /** บอทแบบเดียวกับที่มีอยู่ใน production: ชื่อเว้นวรรค มีอีโมจิ ไม่มีชื่อแสดง */
    private function oldBot(array $attributes = []): AiBotProfile
    {
        return AiBotProfile::create($attributes + [
            'owner_id' => $this->seller->id, 'provider_id' => $this->provider->id, 'model_id' => $this->model->id,
            'name' => '💰 Thaiprompt Affiliate Bot', 'is_active' => true,
        ])->fresh();
    }

    private function save(AiBotProfile $bot, array $form): TestResponse
    {
        return $this->actingAs($this->seller)->from(route('chatbot.edit', $bot))->put(route('chatbot.update', $bot), $form);
    }

    public function test_every_fillable_column_exists(): void
    {
        $columns = Schema::getColumnListing('ai_bot_profiles');

        $this->assertSame([], array_values(array_diff((new AiBotProfile)->getFillable(), $columns)));
        $this->assertSame([], preg_grep('/^line_/', $columns), 'ค่า LINE ต้องอยู่ใน chatbot_platform_integrations ที่เดียว');
    }

    public function test_create_form_offers_only_models_that_can_be_used(): void
    {
        $this->model($this->provider, 'old-model', 'โมเดลที่ปิดแล้ว', false);
        $this->provider('empty', 'ค่ายที่ไม่มีโมเดล');
        $this->model($this->provider('off', 'ค่ายที่ปิดแล้ว', false), 'x', 'โมเดลของค่ายที่ปิด');

        $response = $this->actingAs($this->seller)->get(route('chatbot.create'))->assertOk()
            ->assertSee('OpenAI')
            ->assertDontSee('ค่ายที่ไม่มีโมเดล')->assertDontSee('ค่ายที่ปิดแล้ว')
            ->assertDontSee('sk-must-not-reach-the-page');

        $this->assertContains(
            ['id' => (string) $this->model->id, 'provider' => (string) $this->provider->id, 'label' => 'GPT-4o mini'],
            $response->viewData('modelOptions'),
        );
        $this->assertNotContains('โมเดลที่ปิดแล้ว', array_column($response->viewData('modelOptions'), 'label'));
        // เดิมฟอร์มไปโหลดโมเดลจาก route ที่ไม่มีอยู่จริง จึงเลือกโมเดลไม่ได้
        $response->assertDontSee('/api/v1/ai-bots/');
    }

    public function test_create_form_says_so_when_no_ai_is_available(): void
    {
        $this->provider->update(['is_active' => false]);

        $this->actingAs($this->seller)->get(route('chatbot.create'))->assertOk()->assertSee('ยังไม่มีผู้ให้บริการ AI ที่เปิดใช้งาน');
    }

    public function test_seller_creates_and_views_a_bot(): void
    {
        $response = $this->actingAs($this->seller)->post(route('chatbot.store'), $this->form());

        $bot = AiBotProfile::sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('chatbot.show', $bot->id));

        $this->assertDatabaseHas('ai_bot_profiles', [
            'id' => $bot->id, 'owner_id' => $this->seller->id, 'name' => 'coffee-bot', 'display_name' => 'ผู้ช่วยร้านกาแฟ',
            'description' => 'ตอบเมนูและเวลาเปิดร้าน', 'provider_id' => $this->provider->id, 'model_id' => $this->model->id,
            'system_prompt' => 'ตอบสั้นและสุภาพ', 'temperature' => 0.55, 'max_tokens' => 1234, 'top_p' => 0.9,
            'frequency_penalty' => 0.25, 'presence_penalty' => -0.5,
            'is_public' => 0, 'enable_knowledge_base' => 1, 'is_active' => 1,
        ]);
        $this->assertDatabaseCount('chatbot_platform_integrations', 0);

        $this->get(route('chatbot.show', $bot))->assertOk()
            ->assertSee('สร้าง Bot สำเร็จ!')->assertSee('ผู้ช่วยร้านกาแฟ')->assertDontSee('LINE OA Integration');
        $this->get(route('chatbot.index'))->assertOk()->assertSee('ผู้ช่วยร้านกาแฟ');
    }

    public function test_blank_optional_fields_use_defaults(): void
    {
        $blank = array_fill_keys(['description', 'system_prompt', 'temperature', 'max_tokens', 'top_p', 'frequency_penalty', 'presence_penalty'], '');

        $this->actingAs($this->seller)->post(route('chatbot.store'), $blank + $this->form())->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ai_bot_profiles', [
            'description' => null, 'system_prompt' => 'You are a helpful AI assistant.', 'temperature' => 0.7,
            'max_tokens' => 2000, 'top_p' => 1, 'frequency_penalty' => 0, 'presence_penalty' => 0,
        ]);
    }

    public function test_line_credentials_go_encrypted_to_the_integration_table_only(): void
    {
        $this->actingAs($this->seller)->post(route('chatbot.store'), $this->form($this->lineFields()))->assertSessionHasNoErrors();

        $bot = AiBotProfile::sole();
        $line = ChatbotPlatformIntegration::sole();
        $this->assertSame([$bot->id, 'line', '1650000001'], [$line->bot_profile_id, $line->platform_type, $line->line_channel_id]);
        $this->assertSame([self::SECRET, self::TOKEN], [$line->line_channel_secret, $line->line_channel_access_token]);
        $this->assertTrue($line->is_verified);
        $this->assertTrue($bot->hasLineOaConfigured());

        $raw = json_encode(DB::table('chatbot_platform_integrations')->first()).json_encode(DB::table('ai_bot_profiles')->first());
        $this->assertStringNotContainsString(self::SECRET, $raw);
        $this->assertStringNotContainsString(self::TOKEN, $raw);

        foreach (['show', 'edit', 'integrations'] as $page) {
            $this->get(route("chatbot.$page", $bot))->assertOk()->assertDontSee(self::SECRET)->assertDontSee(self::TOKEN);
        }
        $this->get(route('chatbot.show', $bot))->assertSee('1650000001');
        $this->get(route('chatbot.edit', $bot))->assertSee('1650000001')->assertSee('บันทึกไว้แล้ว เว้นว่างเพื่อใช้ค่าเดิม');
        $this->get(route('chatbot.integrations', $bot))->assertSee('เชื่อมต่อแล้ว');
    }

    public function test_wrong_input_gives_thai_errors_and_saves_nothing(): void
    {
        $otherModel = $this->model($this->provider('gemini', 'Gemini'), 'gemini-flash', 'Gemini Flash');
        $this->actingAs($this->seller);

        $cases = [
            'name' => [['name' => 'บอท ของฉัน'], 'ชื่อภายในใช้ได้เฉพาะตัวอักษรภาษาอังกฤษ ตัวเลข ขีดกลาง (-) และขีดล่าง (_) ห้ามเว้นวรรค'],
            'display_name' => [['display_name' => ''], 'กรุณากรอก ชื่อแสดง'],
            'provider_id' => [['provider_id' => ''], 'กรุณาเลือกผู้ให้บริการ AI'],
            'model_id' => [['model_id' => (string) $otherModel->id], 'โมเดลที่เลือกไม่ใช่ของผู้ให้บริการ AI นี้ กรุณาเลือกโมเดลใหม่'],
            'temperature' => [['temperature' => 'abc'], 'ความสร้างสรรค์ ต้องเป็นตัวเลข'],
            'max_tokens' => [['max_tokens' => '9000'], 'ความยาวคำตอบสูงสุด ต้องไม่เกิน 8000'],
            'is_public' => [['is_public' => 'on'], null],
            'line_oa_channel_secret' => [$this->lineFields(['line_oa_channel_secret' => '']), 'กรุณากรอก LINE Channel Secret ของ Channel นี้'],
            'line_oa_channel_id' => [$this->lineFields(['line_oa_channel_id' => '']), null],
        ];

        foreach ($cases as $field => [$changes, $message]) {
            $response = $this->from(route('chatbot.create'))->post(route('chatbot.store'), $this->form($changes));
            $response->assertRedirect(route('chatbot.create'))->assertSessionHasErrors($message ? [$field => $message] : [$field]);
            foreach (session('errors')->all() as $text) {
                $this->assertMatchesRegularExpression('/\p{Thai}/u', $text, $field);
            }
            $this->assertNull(session('_old_input.line_oa_channel_secret'));
            $this->assertNull(session('_old_input.line_oa_access_token'));
        }

        // หน้าฟอร์มหลังพลาด: เห็นข้อความ ค่าที่กรอกยังอยู่ แต่ค่าลับไม่กลับมา และค่าที่ผิดไม่ทำให้สคริปต์พัง
        $this->from(route('chatbot.create'))->followingRedirects()
            ->post(route('chatbot.store'), $this->form($this->lineFields(['display_name' => '', 'temperature' => 'abc);alert(1'])))
            ->assertOk()->assertSee('กรุณากรอก ชื่อแสดง')->assertSee('coffee-bot')->assertSee('1650000001')
            ->assertSee('กรุณากรอกใหม่อีกครั้ง')
            ->assertDontSee(self::SECRET)->assertDontSee(self::TOKEN)->assertDontSee(': abc);alert(1', false);

        $this->assertDatabaseCount('ai_bot_profiles', 0);
        $this->assertDatabaseCount('chatbot_platform_integrations', 0);
    }

    public function test_seller_edits_and_saves_a_bot(): void
    {
        $this->actingAs($this->seller)->post(route('chatbot.store'), $this->form($this->lineFields()));
        $bot = AiBotProfile::sole();

        $this->get(route('chatbot.edit', $bot))->assertOk()
            ->assertSee('value="ผู้ช่วยร้านกาแฟ"', false)->assertSee('value="0.25"', false)->assertSee('value="-0.50"', false)
            ->assertViewHas('modelOptions', fn (array $options) => in_array((string) $this->model->id, array_column($options, 'id'), true));

        $this->save($bot, $this->form(['display_name' => 'บอทชื่อใหม่', 'description' => '', 'is_active' => '0', 'line_oa_channel_id' => '1650000001']))
            ->assertSessionHasNoErrors()->assertRedirect(route('chatbot.show', $bot->id));

        $this->assertDatabaseHas('ai_bot_profiles', [
            'id' => $bot->id, 'display_name' => 'บอทชื่อใหม่', 'description' => null, 'is_active' => 0, 'enable_knowledge_base' => 1, 'frequency_penalty' => 0.25,
        ]);
        $this->get(route('chatbot.show', $bot))->assertOk()->assertSee('อัปเดต Bot สำเร็จ!')->assertSee('บอทชื่อใหม่');

        // เว้นช่องลับว่าง = ใช้ค่าเดิม
        $line = ChatbotPlatformIntegration::sole();
        $this->assertSame([self::SECRET, self::TOKEN], [$line->line_channel_secret, $line->line_channel_access_token]);
    }

    public function test_fields_missing_from_the_request_keep_their_values(): void
    {
        $this->actingAs($this->seller)->post(route('chatbot.store'), $this->form($this->lineFields(['is_public' => '1'])));
        $bot = AiBotProfile::sole();
        $before = $bot->only(['description', 'system_prompt', 'temperature', 'max_tokens', 'top_p', 'frequency_penalty', 'presence_penalty', 'is_public', 'is_active', 'enable_knowledge_base']);

        $this->save($bot, array_intersect_key($this->form(['display_name' => 'ใหม่']), array_flip(['name', 'display_name', 'provider_id', 'model_id'])))
            ->assertSessionHasNoErrors();

        $this->assertSame($before, $bot->fresh()->only(array_keys($before)));
        $this->assertSame('ใหม่', $bot->fresh()->display_name);
        $this->assertTrue($bot->fresh()->hasLineOaConfigured());
    }

    public function test_changing_or_removing_the_line_channel(): void
    {
        $this->actingAs($this->seller)->post(route('chatbot.store'), $this->form($this->lineFields()));
        $bot = AiBotProfile::sole();

        // เปลี่ยน Channel แต่ไม่ใส่ค่าลับใหม่ = ค่าลับเดิมเป็นของ Channel เก่า ห้ามผสมกัน
        $this->save($bot, $this->form(['line_oa_channel_id' => '1650000002']))
            ->assertSessionHasErrors(['line_oa_channel_secret', 'line_oa_access_token']);
        $this->save($bot, $this->form(['line_oa_channel_id' => '']))->assertSessionHasErrors(['line_oa_channel_id']);
        $this->assertSame('1650000001', ChatbotPlatformIntegration::sole()->line_channel_id);

        $this->save($bot, $this->form($this->lineFields(['line_oa_channel_id' => '1650000002', 'line_oa_access_token' => 'new-token'])))->assertSessionHasNoErrors();
        $line = ChatbotPlatformIntegration::sole();
        $this->assertSame(['1650000002', 'new-token'], [$line->line_channel_id, $line->line_channel_access_token]);

        $this->save($bot, $this->form(['line_oa_channel_id' => '1650000002', 'clear_line_credentials' => '1']))->assertSessionHasNoErrors();
        $this->assertFalse($bot->fresh()->hasLineOaConfigured());
        $row = DB::table('chatbot_platform_integrations')->sole();
        $this->assertNotNull($row->deleted_at);
        $this->assertNull($row->line_channel_secret);
        $this->assertNull($row->line_channel_access_token);

        // ลบแล้วเชื่อมใหม่ได้
        $this->save($bot, $this->form($this->lineFields()))->assertSessionHasNoErrors();
        $this->assertTrue($bot->fresh()->hasLineOaConfigured());
    }

    public function test_bots_without_a_display_name_keep_working(): void
    {
        $this->model->update(['is_active' => false]);
        $bot = $this->oldBot(['max_tokens' => 16000, 'is_public' => true, 'is_rentable' => true, 'rental_price_per_month' => 299]);
        $this->assertNull($bot->getRawOriginal('display_name'));

        foreach (['show', 'edit', 'keywords', 'integrations', 'auto-content', 'analytics', 'playground'] as $page) {
            $this->actingAs($this->seller)->get(route("chatbot.$page", $bot))->assertOk()->assertSee('💰 Thaiprompt Affiliate Bot');
        }
        $this->get(route('chatbot.marketplace.index', ['search' => 'Affiliate']))->assertOk()->assertSee('💰 Thaiprompt Affiliate Bot');
        $this->get(route('marketplace.show', $bot))->assertOk()->assertSee('💰 Thaiprompt Affiliate Bot');

        // บันทึกโดยไม่เปลี่ยนชื่อ โมเดลที่ถูกปิด และ max_tokens ที่เกินช่วงของฟอร์ม ต้องผ่านและค่าไม่เพี้ยน
        $this->save($bot, $this->form(['name' => $bot->name, 'display_name' => 'ผู้ช่วยหลัก', 'max_tokens' => '16000']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ai_bot_profiles', ['id' => $bot->id, 'name' => '💰 Thaiprompt Affiliate Bot', 'display_name' => 'ผู้ช่วยหลัก', 'max_tokens' => 16000]);

        $this->get(route('chatbot.marketplace.index', ['search' => 'ผู้ช่วยหลัก']))->assertOk()->assertSee('ผู้ช่วยหลัก');
    }

    public function test_keywords_page_shows_what_the_api_saved(): void
    {
        $bot = $this->oldBot();
        $long = str_repeat('a', 300);
        Sanctum::actingAs($this->seller);
        foreach ([
            ['keywords' => ['สวัสดี', 'hello', '0'], 'match_type' => 'exact', 'response_text' => 'ยินดีต้อนรับค่ะ'],
            ['keywords' => ['<b>ลด&แถม</b>'], 'match_type' => 'partial', 'response_text' => '<script>alert(1)</script>'],
            ['keywords' => ['/^(ราคา|price)\s*\d+$/iu', $long], 'match_type' => 'regex', 'response_text' => str_repeat('b', 80)],
        ] as $row) {
            $this->postJson("/api/v1/chatbot/bots/{$bot->id}/keywords", $row)->assertCreated();
        }

        $this->actingAs($this->seller)->get(route('chatbot.keywords', $bot))->assertOk()
            ->assertSeeInOrder(['>สวัสดี</code>', '>hello</code>', '>0</code>', 'ยินดีต้อนรับค่ะ', 'ตรงทุกตัว'], false)
            ->assertSeeInOrder(['<b>ลด&แถม</b>', '<script>alert(1)</script>', 'มีคำนี้'])
            ->assertDontSee('<b>ลด', false)->assertDontSee('<script>alert(1)', false)
            ->assertSeeInOrder(['/^(ราคา|price)\s*\d+$/iu', $long, str_repeat('b', 50).'...', 'รูปแบบ (Regex)'])
            ->assertDontSee(str_repeat('b', 51));
    }

    public function test_keywords_page_opens_when_a_row_has_no_words_or_answer(): void
    {
        $bot = $this->oldBot();
        foreach (['null', '[]', '[null, ""]', '"คำเดียว"'] as $json) {
            DB::table('chatbot_keyword_responses')->insert(['bot_profile_id' => $bot->id, 'keywords' => $json, 'response_text' => '']);
        }

        $page = $this->actingAs($this->seller)->get(route('chatbot.keywords', $bot))->assertOk()->assertSee('>คำเดียว</code>', false);
        $this->assertSame(1, substr_count($page->getContent(), '</code>'), 'แถวที่ไม่มีคำต้องไม่มีกล่องว่าง');
    }

    public function test_marketplace_page_shows_the_stored_model_and_no_made_up_values(): void
    {
        $bot = $this->oldBot(['is_public' => true, 'is_rentable' => true, 'system_prompt' => 'คำสั่งลับของเจ้าของบอท']);
        $visitor = $this->sellerOn($this->botPackage());

        $this->actingAs($visitor)->get(route('marketplace.show', $bot))->assertOk()
            ->assertSeeInOrder(['<strong>Model:</strong> GPT-4o mini', 'ผู้เช่าปัจจุบัน', 'เช่าทั้งหมด'], false)
            ->assertSee('ไม่มีคำอธิบาย')->assertSee($this->seller->name)->assertDontSee($this->seller->email)
            ->assertDontSee('⭐')->assertDontSee('ฟีเจอร์:')->assertDontSee('คำสั่งลับของเจ้าของบอท');

        $other = $this->model($this->provider, 'long', '<i>'.str_repeat('โมเดลชื่อยาว', 10).'</i>');
        $bot->update(['model_id' => $other->id, 'description' => 'ตอบเรื่องกาแฟ', 'enable_web_search' => true]);
        $this->get(route('marketplace.show', $bot))->assertOk()
            ->assertSee($other->display_name)->assertDontSee('<i>โมเดล', false)
            ->assertSee('ตอบเรื่องกาแฟ')->assertSee('Web Search')->assertDontSee('RAG Knowledge Base');
    }

    public function test_marketplace_page_opens_after_the_owner_account_is_deleted(): void
    {
        $bot = $this->oldBot(['is_public' => true, 'is_rentable' => true]);
        $visitor = $this->sellerOn($this->botPackage());
        $this->seller->delete();

        $this->actingAs($visitor)->get(route('marketplace.show', $bot))->assertOk()
            ->assertSee('ไม่ระบุเจ้าของ');
    }

    public function test_seller_cannot_touch_someone_elses_bot(): void
    {
        $bot = $this->oldBot(['owner_id' => $this->sellerOn($this->botPackage())->id]);

        $this->actingAs($this->seller)->get(route('chatbot.show', $bot))->assertNotFound();
        $this->get(route('chatbot.edit', $bot))->assertNotFound();
        $this->save($bot, $this->form($this->lineFields()))->assertNotFound();
        $this->assertDatabaseCount('chatbot_platform_integrations', 0);
    }

    public function test_analytics_shows_measured_numbers_only(): void
    {
        $bot = $this->oldBot();
        $this->actingAs($this->seller)->get(route('chatbot.analytics', $bot))->assertOk()
            ->assertSee('ยังไม่มีข้อมูล')->assertDontSee('98.5%')->assertDontSee('4.5/5')
            ->assertSeeInOrder(['กราฟบทสนทนา', 'กราฟการใช้ Token', 'ยังไม่มีข้อมูล Keywords'])->assertDontSee('ดูเป็นตาราง');

        $conversation = DB::table('ai_conversations')->insertGetId(['bot_profile_id' => $bot->id, 'user_id' => $this->seller->id, 'started_at' => now()]);
        foreach (['success' => 100, 'error' => 300] as $status => $ms) {
            DB::table('ai_usage_logs')->insert([
                'user_id' => $this->seller->id, 'bot_profile_id' => $bot->id, 'conversation_id' => $conversation,
                'total_tokens' => 4321, 'response_time_ms' => $ms, 'status' => $status, 'created_at' => now(),
            ]);
        }

        $this->get(route('chatbot.analytics', $bot))->assertOk()->assertSee('8,642')->assertSee('200 ms')->assertSee('50.0%');
    }

    public function test_analytics_counts_only_the_chosen_period(): void
    {
        $bot = $this->oldBot();
        $busy = $this->oldBot(['name' => 'บอทอื่น']);
        // บทสนทนาแรกเริ่มนานแล้วแต่ยังคุยอยู่ อันที่สองเงียบไปแล้ว อันสุดท้ายเป็นของบอทอื่น
        foreach ([[$bot, [100 => 1, 60 => 20, 20 => 300, 2 => 4000]], [$bot, [60 => 50000]], [$busy, [1 => 900000]]] as [$owner, $history]) {
            $conversation = DB::table('ai_conversations')->insertGetId([
                'bot_profile_id' => $owner->id, 'user_id' => $this->seller->id, 'started_at' => now()->subDays(100), 'total_messages' => 999,
            ]);
            foreach ($history as $daysAgo => $tokens) {
                $at = now()->subDays($daysAgo);
                DB::table('ai_messages')->insert(['conversation_id' => $conversation, 'role' => 'user', 'content' => 'x', 'created_at' => $at]);
                DB::table('ai_usage_logs')->insert([
                    'user_id' => $this->seller->id, 'bot_profile_id' => $owner->id, 'conversation_id' => $conversation, 'total_tokens' => $tokens,
                    'cost' => $daysAgo / 1000, 'response_time_ms' => $daysAgo * 10, 'status' => $daysAgo === 20 ? 'error' : 'success', 'created_at' => $at,
                ]);
            }
        }

        $expected = [
            7 => [1, 1, 4000, 0.002, 20, 100],
            30 => [1, 2, 4300, 0.022, 110, 50],
            90 => [2, 4, 54320, 0.142, 355, 75],
        ];
        $this->actingAs($this->seller);
        foreach (['?days=7' => 7, '?days=30' => 30, '?days=90' => 90, '' => 30, '?days=365' => 30, '?days=abc' => 30, '?days[]=7' => 30] as $query => $days) {
            $page = $this->get(route('chatbot.analytics', $bot).$query)->assertOk()
                ->assertSee('<option value="'.$days.'" selected>', false)->assertSee(number_format($expected[$days][2]));
            $this->assertEqualsWithDelta($expected[$days], array_values(array_map('floatval', $page->viewData('stats'))), 0.0001, "$query");
            $this->assertSame(1, substr_count($page->getContent(), ' selected>'));
        }
    }

    public function test_analytics_daily_charts_match_the_stored_rows(): void
    {
        // 00:30 ของไทยยังเป็นเมื่อวานในเวลา UTC ถ้าแบ่งวันผิดเขตเวลา ตัวเลขจะเลื่อนไปอยู่ผิดวัน
        $this->travelTo(now()->addDay()->startOfDay()->addMinutes(30));
        $bot = $this->oldBot();
        $conversations = [];
        // [บทสนทนา, กี่วันก่อน, เวลา, tokens] เวลา 00:00:00 กับ 23:59:59 คือขอบของช่วง 7, 30 และ 90 วัน
        foreach ([
            ['a', 0, '00:00:00', 10], ['a', 0, '00:10:00', 5], ['b', 0, '00:20:00', 1], ['a', 1, '23:59:59', 20],
            ['a', 6, '00:00:00', 40], ['a', 7, '23:59:59', 80],
            ['b', 29, '00:00:00', 160], ['b', 30, '23:59:59', 320],
            ['c', 89, '00:00:00', 640], ['c', 90, '23:59:59', 1280],
            ['บอทอื่น', 0, '00:05:00', 99999],
        ] as [$name, $daysAgo, $time, $tokens]) {
            $owner = $name === 'บอทอื่น' ? $this->oldBot(['name' => $name]) : $bot;
            $conversations[$name] ??= DB::table('ai_conversations')->insertGetId(['bot_profile_id' => $owner->id, 'user_id' => $this->seller->id, 'started_at' => now()]);
            $at = today()->subDays($daysAgo)->setTimeFromTimeString($time);
            DB::table('ai_messages')->insert(['conversation_id' => $conversations[$name], 'role' => 'user', 'content' => 'x', 'created_at' => $at]);
            DB::table('ai_usage_logs')->insert([
                'user_id' => $this->seller->id, 'bot_profile_id' => $owner->id, 'conversation_id' => $conversations[$name], 'total_tokens' => $tokens, 'created_at' => $at,
            ]);
        }

        // กี่วันก่อน => [บทสนทนา, tokens] วันอื่นต้องเป็น 0
        $week = [0 => [2, 16], 1 => [1, 20], 6 => [1, 40]];
        $month = $week + [7 => [1, 80], 29 => [1, 160]];
        $quarter = $month + [30 => [1, 320], 89 => [1, 640]];

        foreach ([7 => [$week, 2], 30 => [$month, 2], 90 => [$quarter, 3]] as $days => [$filled, $totalConversations]) {
            $page = $this->actingAs($this->seller)->get(route('chatbot.analytics', [$bot, 'days' => $days]))->assertOk()
                ->assertSee('ดูเป็นตาราง')->assertSee('นับทุกวันที่คุย')->assertDontSee('99,999')->assertDontSee('กราฟการใช้ Token</p>', false);

            $expected = [];
            for ($ago = $days - 1; $ago >= 0; $ago--) {
                $expected[today()->subDays($ago)->toDateString()] = $filled[$ago] ?? [0, 0];
            }
            $daily = $page->viewData('daily');
            $this->assertSame($expected, $daily->mapWithKeys(fn (array $day) => [$day['date'] => [$day['conversations'], $day['tokens']]])->all(), "$days วัน");

            $stats = $page->viewData('stats');
            $this->assertSame($totalConversations, $stats['total_conversations']);
            $this->assertSame((int) $stats['total_tokens'], $daily->sum('tokens'), 'ผลรวมของแท่งต้องเท่ากับยอดด้านบน');
        }
    }

    public function test_analytics_top_keywords_are_all_time_and_escaped(): void
    {
        $bot = $this->oldBot();
        $other = $this->oldBot(['name' => 'บอทอื่น']);
        foreach ([
            [$bot, '["สวัสดี", "hello"]', 5], [$bot, '["<b>ลด&แถม</b>", "\');alert(1)//"]', 1200], [$bot, '"คำเดียว"', 30], [$bot, 'null', 20], [$bot, '[]', 10],
            [$bot, '["อันดับหก"]', 4], [$bot, '["ไม่เคยใช้"]', 0], [$other, '["ของบอทอื่น"]', 9999],
        ] as [$owner, $keywords, $count]) {
            DB::table('chatbot_keyword_responses')->insert([
                'bot_profile_id' => $owner->id, 'keywords' => $keywords, 'response_text' => 'x', 'usage_count' => $count, 'last_used_at' => now()->subDays(200),
            ]);
        }

        foreach ([7, 90] as $days) {
            $this->actingAs($this->seller)->get(route('chatbot.analytics', [$bot, 'days' => $days]))->assertOk()
                ->assertSee('นับสะสมทั้งหมด ไม่เปลี่ยนตามช่วงเวลาที่เลือก')
                ->assertSeeInOrder(["<b>ลด&แถม</b>, ');alert(1)//", '1,200 ครั้ง', 'คำเดียว', '30 ครั้ง', 'ไม่ได้ระบุคำ', '20 ครั้ง', 'ไม่ได้ระบุคำ', '10 ครั้ง', 'สวัสดี, hello', '5 ครั้ง'])
                ->assertDontSee('<b>ลด', false)->assertDontSee("');alert(1)", false)
                ->assertDontSee('อันดับหก')->assertDontSee('ไม่เคยใช้')->assertDontSee('ของบอทอื่น')->assertDontSee('ยังไม่มีข้อมูล Keywords');
        }
    }

    public function test_bot_api_accepts_the_display_name_and_rejects_values_the_table_cannot_hold(): void
    {
        Sanctum::actingAs($this->seller);
        $new = ['name' => 'บอทจากแอป', 'provider_id' => $this->provider->id, 'model_id' => $this->model->id];

        $id = $this->postJson('/api/v1/chatbot/bots', $new)->assertCreated()->json('data.id');
        $this->getJson("/api/v1/chatbot/bots/$id")->assertOk()->assertJsonPath('data.display_name', 'บอทจากแอป');

        $this->postJson('/api/v1/chatbot/bots', $new + ['top_p' => 50])->assertUnprocessable()->assertJsonValidationErrors('top_p');
        $this->putJson("/api/v1/chatbot/bots/$id", ['temperature' => null])->assertUnprocessable()->assertJsonValidationErrors('temperature');
        $this->putJson("/api/v1/chatbot/bots/$id", ['display_name' => 'ชื่อใหม่', 'top_p' => 0.4])->assertOk()->assertJsonPath('data.display_name', 'ชื่อใหม่');

        $this->postJson("/api/v1/chatbot/bots/$id/clone")->assertOk()->assertJsonPath('data.display_name', 'ชื่อใหม่ (Copy)');
    }

    public function test_a_copied_bot_keeps_its_keywords_but_starts_counting_from_zero(): void
    {
        Sanctum::actingAs($this->seller);
        $bot = $this->oldBot();
        $original = $bot->keywordResponses()->create([
            'keywords' => ['เมนู', 'ราคา'], 'match_type' => 'exact', 'response_text' => 'ลาเต้ 60 บาท', 'priority' => 3,
            'usage_count' => 1200, 'last_used_at' => now()->subHour(),
        ]);

        $copy = AiBotProfile::findOrFail($this->postJson("/api/v1/chatbot/bots/{$bot->id}/clone")->assertOk()->json('data.id'));

        $keyword = $copy->keywordResponses()->sole();
        $this->assertSame([['เมนู', 'ราคา'], 'exact', 'ลาเต้ 60 บาท', 3], [$keyword->keywords, $keyword->match_type, $keyword->response_text, $keyword->priority]);
        $this->assertSame([0, null], [$keyword->usage_count, $keyword->last_used_at]);
        $this->assertSame(1200, $original->fresh()->usage_count, 'ยอดของบอทต้นฉบับต้องไม่ถูกล้าง');
        $this->actingAs($this->seller)->get(route('chatbot.analytics', $copy))->assertOk()->assertSee('ยังไม่มีข้อมูล Keywords');
    }

    public function test_admin_form_saves_through_the_same_line_storage(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();
        $this->actingAs($admin->fresh());

        $this->post(route('admin.ai-bots.store'), $this->form($this->lineFields(['name' => 'บอทแอดมิน', 'max_tokens' => ''])))->assertSessionHasNoErrors();
        $bot = AiBotProfile::sole();
        $this->assertSame([2000, self::TOKEN], [$bot->max_tokens, $bot->lineIntegration->line_channel_access_token]);

        foreach (['show', 'edit'] as $page) {
            $this->get(route("admin.ai-bots.$page", $bot))->assertOk()->assertSee('1650000001')->assertDontSee(self::SECRET)->assertDontSee(self::TOKEN);
        }

        $this->put(route('admin.ai-bots.update', $bot), $this->form(['display_name' => 'ชื่อใหม่', 'line_oa_channel_id' => '1650000001', 'top_p' => '']))->assertSessionHasNoErrors();
        $this->assertSame('ชื่อใหม่', $bot->fresh()->display_name);
        $this->assertSame(self::SECRET, $bot->fresh()->lineIntegration->line_channel_secret);

        $this->post(route('admin.ai-bots.duplicate', $bot));
        $copy = AiBotProfile::latest('id')->first();
        $this->assertSame('ชื่อใหม่ (Copy)', $copy->display_name);
        $this->assertNull($copy->lineIntegration);

        Sanctum::actingAs($admin->fresh(), ['admin']);
        $this->getJson('/api/admin/ai/bots?search='.urlencode('ชื่อใหม่'))->assertOk()
            ->assertSee('1650000001')->assertDontSee(self::SECRET)->assertDontSee(self::TOKEN);
    }
}
