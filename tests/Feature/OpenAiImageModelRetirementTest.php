<?php

namespace Tests\Feature;

use App\Models\AiApiKey;
use App\Models\AiGenProvider;
use App\Models\FortuneContentCampaign;
use App\Models\FortuneContentPost;
use App\Models\FortuneHoroscopeCampaign;
use App\Models\PersonalPostDraft;
use App\Models\Setting;
use App\Models\User;
use App\Services\AiGen\OpenaiProvider;
use App\Services\ContentCampaignAutoPostService;
use App\Services\PersonalPost\PersonalPostPrepService;
use App\Services\PersonalPost\TrendSourceService;
use Database\Seeders\AiGenSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use Tests\TestCase;

/**
 * ย้ายงานสร้างภาพออกจากรุ่นที่ OpenAI ปิด: ค่าเก่าที่บันทึกไว้ในตั้งค่า/แคมเปญต้องยังได้ภาพ
 * และหน้าแอดมินต้องแสดงชื่อรุ่นใหม่ (ไม่ยิง OpenAI จริง)
 */
class OpenAiImageModelRetirementTest extends TestCase
{
    use RefreshDatabase;

    private const SUNBURST = 'gpt-image-2.6-sunburst';

    private const FLARE = 'gpt-image-2.6-flare';

    /** รุ่นที่ OpenAI ปลอมตอบ 403 (คีย์ไม่มีสิทธิ์) */
    private array $blockedModels = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/v1/models' => Http::response(['data' => [['id' => 'gpt-6'], ['id' => self::SUNBURST], ['id' => self::FLARE]]]),
            'api.openai.com/v1/images/generations' => fn (Request $request) => in_array($request['model'], $this->blockedModels, true)
                ? Http::response(['error' => ['message' => 'no access']], 403)
                // เกิน 1,000 ไบต์ ให้ผ่านด่านไฟล์เสียของโพสต์ส่วนตัว
                : Http::response(['created' => 1, 'data' => [['b64_json' => base64_encode(str_repeat('P', 2048))]]]),
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function poolKey(): void
    {
        AiApiKey::create(['name' => 'test openai', 'provider' => 'openai', 'api_key' => 'sk-test', 'is_active' => true, 'priority' => 10])
            ->forceFill(['last_test_passed_at' => now()])->save();
    }

    private function openAiProvider(): AiGenProvider
    {
        $provider = AiGenProvider::create(['name' => 'OpenAI (gpt-image-2.6)', 'slug' => 'openai', 'type' => 'image', 'is_active' => true]);
        $provider->configs()->create(['config_key' => 'api_key', 'config_value' => 'sk-test', 'is_encrypted' => false]);

        return $provider->load('configs');
    }

    private function campaign(?string $choice): FortuneContentCampaign
    {
        return FortuneContentCampaign::create([
            'slug' => 'test-campaign',
            'name_th' => 'แคมเปญทดสอบ',
            'topic_source' => FortuneContentCampaign::SOURCE_INLINE,
            'image_options' => ['no_text'],
            'image_custom_prompt' => 'golden lotus',
            'image_provider_choice' => $choice,
        ]);
    }

    /** @return array<int, array<string, mixed>> body ทุกคำขอสร้างภาพตามลำดับ */
    private function imageBodies(): array
    {
        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/images/generations'))
            ->map(fn (array $pair) => $pair[0]->data())->values()->all();
    }

    private function assertImageBody(array $body, string $model, string $size = '1024x1024'): void
    {
        $this->assertSame(['model', 'prompt', 'n', 'size', 'quality'], array_keys($body), 'ห้ามมี response_format/style');
        $this->assertSame([$model, 1, $size, 'medium'], [$body['model'], $body['n'], $body['size'], $body['quality']]);
        $this->assertNotSame('', $body['prompt']);
    }

    private function makePersonalImage(): PersonalPostDraft
    {
        $draft = PersonalPostDraft::create([
            'post_date' => now()->toDateString(), 'slot' => 1, 'topic' => 'GTA 6', 'source_title' => 'GTA 6',
            'source_type' => 'tech_news', 'caption' => 'ข่าว', 'status' => PersonalPostDraft::STATUS_READY,
        ]);
        $service = new class(app(TrendSourceService::class)) extends PersonalPostPrepService
        {
            protected function generateText(string $prompt, string $context): array
            {
                return ['A futuristic gaming console glowing on a desk with purple neon lights', 'fake'];
            }
        };
        $error = (new ReflectionMethod(PersonalPostPrepService::class, 'makeImage'))->invoke($service, $draft);
        @unlink(storage_path('app/public/'.$draft->fresh()->image_path));
        $this->assertNull($error);

        return $draft->fresh();
    }

    private function runCampaignImage(FortuneContentCampaign $campaign): FortuneContentPost
    {
        $post = FortuneContentPost::create([
            'campaign_id' => $campaign->id, 'post_date' => now()->toDateString(), 'slot_time' => '09:00',
            'status' => FortuneContentPost::STATUS_GENERATING, 'caption' => 'ข้อความ',
        ]);
        (new ReflectionMethod(ContentCampaignAutoPostService::class, 'generateImage'))
            ->invoke(app(ContentCampaignAutoPostService::class), $campaign, $post);
        @unlink(storage_path('app/public/'.$post->fresh()->image_path));

        return $post->fresh();
    }

    // ── โพสต์ส่วนตัว ──────────────────────────────────────────────

    public function test_personal_post_with_saved_retired_model_uses_its_replacement(): void
    {
        $this->poolKey();
        Setting::set(PersonalPostPrepService::SETTING_IMAGE_MODEL, 'gpt-image-1-mini', 'string', 'personal_posts');

        $draft = $this->makePersonalImage();

        $this->assertCount(1, $this->imageBodies());
        $this->assertImageBody($this->imageBodies()[0], self::FLARE);
        $this->assertSame('openai:'.self::FLARE, $draft->image_provider);
    }

    public function test_personal_post_tries_the_other_new_model_when_the_key_has_no_access(): void
    {
        $this->poolKey();
        $this->blockedModels = [self::SUNBURST];
        Setting::set(PersonalPostPrepService::SETTING_IMAGE_MODEL, 'gpt-image-2', 'string', 'personal_posts');

        $draft = $this->makePersonalImage();

        $this->assertSame([self::SUNBURST, self::FLARE], array_column($this->imageBodies(), 'model'));
        $this->assertSame('openai:'.self::FLARE, $draft->image_provider);
    }

    public function test_personal_post_page_selects_the_replacement_and_hides_retired_models(): void
    {
        Setting::set(PersonalPostPrepService::SETTING_IMAGE_MODEL, 'gpt-image-2', 'string', 'personal_posts');

        $this->actingAs($this->admin())->get(route('admin.personal-posts.index'))->assertOk()
            ->assertSee('<option value="'.self::SUNBURST.'" selected>', false)
            ->assertSee('<option value="'.self::FLARE.'"', false)
            ->assertDontSee('value="gpt-image-2"', false)
            ->assertDontSee('gpt-image-1', false);
    }

    public function test_personal_post_settings_accept_new_models_and_convert_an_old_open_page(): void
    {
        $this->actingAs($this->admin());
        $form = ['profile_url' => PersonalPostPrepService::DEFAULT_PROFILE_URL, 'text_provider' => 'gemini', 'enabled' => 1];

        foreach ([self::FLARE => self::FLARE, 'gpt-image-2' => self::SUNBURST] as $sent => $saved) {
            $this->post(route('admin.personal-posts.settings'), $form + ['image_model' => $sent])->assertSessionHasNoErrors();
            $this->assertSame($saved, Setting::get(PersonalPostPrepService::SETTING_IMAGE_MODEL));
        }

        $this->post(route('admin.personal-posts.settings'), $form + ['image_model' => 'flux'])->assertSessionHasErrors('image_model');
        $this->post(route('admin.personal-posts.settings'), $form + ['image_model' => ['x']])->assertSessionHasErrors('image_model');
    }

    // ── แคมเปญคอนเทนต์ ────────────────────────────────────────────

    public function test_campaign_with_saved_retired_pool_model_uses_its_replacement(): void
    {
        $this->poolKey();

        $post = $this->runCampaignImage($this->campaign('pool-openai:gpt-image-1.5'));

        $this->assertCount(1, $this->imageBodies());
        $this->assertImageBody($this->imageBodies()[0], self::SUNBURST);
        $this->assertSame('pool-openai:'.self::SUNBURST, $post->image_provider);
    }

    public function test_campaign_with_saved_dalle_uses_its_replacement_through_ai_gen(): void
    {
        $this->openAiProvider();

        $post = $this->runCampaignImage($this->campaign('openai:dall-e-3'));

        $this->assertCount(1, $this->imageBodies());
        $this->assertImageBody($this->imageBodies()[0], self::SUNBURST);
        $this->assertSame('openai:'.self::SUNBURST, $post->image_provider);
    }

    public function test_other_providers_keep_their_saved_choice(): void
    {
        foreach (['', 'auto', 'pollinations:flux', 'pool-gemini:gemini-2.5-flash-image', 'cloudflare-ai:flux-1-schnell'] as $choice) {
            $this->assertSame($choice, ContentCampaignAutoPostService::currentImageChoice($choice));
        }
        $this->assertSame('', ContentCampaignAutoPostService::currentImageChoice(null));
    }

    public function test_campaign_page_offers_new_models_and_shows_the_replacement(): void
    {
        $this->poolKey();
        $this->openAiProvider();
        $this->campaign('pool-openai:gpt-image-2');

        $this->actingAs($this->admin())->get(route('admin.fortune.content-campaigns.index'))->assertOk()
            ->assertSee('<option value="pool-openai:'.self::SUNBURST.'" selected>', false)
            ->assertSee('value="pool-openai:'.self::FLARE.'"', false)
            ->assertSee('value="openai:'.self::SUNBURST.'"', false)
            ->assertSee('<dd>pool-openai:'.self::SUNBURST.'</dd>', false)
            ->assertDontSee('คีย์ใช้ไม่ได้แล้ว')
            ->assertDontSee('gpt-image-1', false)
            ->assertDontSee('pool-openai:gpt-image-2"', false)
            ->assertDontSee('dall-e', false);
        $this->assertSame([], $this->imageBodies(), 'เปิดหน้าต้องไม่สร้างภาพ');
    }

    // ── AiGen (ดวงรายวัน) ─────────────────────────────────────────

    public function test_ai_gen_provider_drops_dalle_parameters_and_keeps_the_chosen_size(): void
    {
        $provider = new OpenaiProvider($this->openAiProvider());

        // ค่าชุดเดียวกับที่ FortuneHoroscopeService ส่ง
        $result = $provider->generateImage('lotus', [
            'model' => 'dall-e-3', 'size' => '768x1024', 'style' => 'mystical', 'num_images' => 1, 'seed' => 5,
        ]);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertSame(self::SUNBURST, $result['data']['model']);
        $this->assertImageBody($this->imageBodies()[0], self::SUNBURST, '768x1024');
    }

    public function test_horoscope_form_shows_the_replacement(): void
    {
        $campaign = FortuneHoroscopeCampaign::create(['name' => 'ดวงรายวัน', 'ai_image_provider' => 'openai', 'ai_image_model' => 'dall-e-3']);

        $this->actingAs($this->admin())->get(route('admin.fortune.horoscope.edit', $campaign))->assertOk()
            ->assertSee('OpenAI (gpt-image-2.6)')
            ->assertSee('name="ai_image_model" value="'.self::SUNBURST.'"', false)
            ->assertDontSee('dall-e', false)
            ->assertDontSee('DALL-E', false);
    }

    public function test_migration_renames_only_the_seeded_provider_name(): void
    {
        $migration = require database_path('migrations/2026_12_25_170000_rename_openai_ai_gen_provider.php');
        $row = AiGenProvider::create([
            'name' => 'OpenAI (DALL-E 3)', 'slug' => 'openai', 'type' => 'image', 'is_active' => false,
            'description' => 'เจนภาพด้วย DALL-E 3 และ gpt-image-1 จาก OpenAI - คุณภาพสูง เข้าใจ prompt ได้ดี',
        ]);

        $migration->up();
        $renamed = $row->fresh();
        $this->seed(AiGenSeeder::class);
        $this->assertSame($row->fresh()->only('name', 'description'), $renamed->only('name', 'description'), 'ต้องตรงกับ seeder');
        $this->assertStringNotContainsString('DALL-E', $renamed->name.$renamed->description);

        $row->update(['name' => 'ภาพของร้าน']);
        $migration->up();
        $this->assertSame('ภาพของร้าน', $row->fresh()->name);
    }
}
