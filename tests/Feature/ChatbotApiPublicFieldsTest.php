<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Chatbot\MarketplaceController;
use App\Models\AiBotProfile;
use App\Models\AiBotRental;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBotPackageSellers;
use Tests\TestCase;

/**
 * API บอทส่งออกเฉพาะข้อมูลที่ผู้เรียกควรเห็น
 */
class ChatbotApiPublicFieldsTest extends TestCase
{
    use MakesBotPackageSellers, RefreshDatabase;

    private const PROMPT = 'คำสั่งภายในของบอททดสอบ';

    private const PROVIDER_KEY = 'fake-provider-key';

    private User $owner;

    private User $member;

    private AiBotProfile $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->sellerOn($this->botPackage());
        $this->owner->forceFill(['phone' => '0800000001'])->save();
        $this->member = $this->sellerOn($this->botPackage());
        $this->member->forceFill(['phone' => '0800000002'])->save();

        $provider = AiProvider::create([
            'name' => 'openai', 'display_name' => 'OpenAI', 'api_endpoint' => 'https://example.test/v1', 'is_active' => true,
            'config' => ['api_key' => self::PROVIDER_KEY],
        ]);
        $model = AiModel::create(['provider_id' => $provider->id, 'model_identifier' => 'gpt-4o-mini', 'display_name' => 'GPT-4o mini', 'is_active' => true]);
        $this->bot = $this->bot('บอทร้านกาแฟ', self::PROMPT, $provider->id, $model->id);
    }

    private function bot(string $name, string $prompt, int $providerId, int $modelId): AiBotProfile
    {
        return AiBotProfile::create([
            'owner_id' => $this->owner->id, 'provider_id' => $providerId, 'model_id' => $modelId, 'name' => $name, 'display_name' => $name,
            'description' => 'ตอบเมนู', 'system_prompt' => $prompt, 'is_active' => true, 'is_public' => true, 'is_rentable' => true,
            'rental_price_per_month' => 299, 'rental_price_per_message' => 0.5,
        ]);
    }

    /**
     * ค่าที่ต้องไม่อยู่ใน JSON (ถอดรหัสก่อนเทียบ เพราะภาษาไทยใน JSON เป็น \uXXXX)
     */
    private function assertHasNone(array $values, string $json, string $where): void
    {
        $plain = json_encode(json_decode($json, true, 512, JSON_THROW_ON_ERROR), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach ($values as $value) {
            $this->assertStringNotContainsString($value, $plain, $where);
        }
    }

    public function test_market_returns_only_the_public_fields_of_a_bot(): void
    {
        Sanctum::actingAs($this->member);
        $private = [$this->owner->email, $this->owner->phone, self::PROVIDER_KEY, self::PROMPT];

        $list = $this->getJson('/api/v1/chatbot/marketplace')->assertOk()->assertJsonPath('data.total', 1);
        $show = $this->getJson("/api/v1/chatbot/marketplace/{$this->bot->id}")->assertOk()->assertJsonPath('data.stats.active_rentals', 0);

        foreach (['list' => [$list, $list->json('data.data.0')], 'show' => [$show, $show->json('data.bot')]] as $where => [$response, $bot]) {
            $this->assertHasNone($private, $response->getContent(), $where);
            $this->assertEqualsCanonicalizing([
                'id', 'name', 'display_name', 'description', 'enable_knowledge_base', 'enable_web_search', 'is_rentable',
                'rental_price_per_month', 'rental_price_per_message', 'created_at', 'owner', 'provider', 'model',
                'rental_price_per_month_tpix', 'rental_price_per_message_tpix', 'tpix', ...($where === 'show' ? ['active_rentals_count'] : []),
            ], array_keys($bot), $where);
            $this->assertSame(['name' => $this->owner->name], $bot['owner']);
            $this->assertEquals(['id' => $this->bot->provider_id, 'name' => 'openai', 'display_name' => 'OpenAI'], $bot['provider']);
            $this->assertEquals(['id' => $this->bot->model_id, 'model_identifier' => 'gpt-4o-mini', 'display_name' => 'GPT-4o mini'], $bot['model']);
            $this->assertSame('299.00', $bot['rental_price_per_month']);
        }
    }

    public function test_market_still_opens_after_the_owner_account_is_deleted(): void
    {
        $this->owner->delete();
        Sanctum::actingAs($this->member);

        $this->getJson('/api/v1/chatbot/marketplace')->assertOk()->assertJsonPath('data.data.0.owner', null);
        $this->getJson("/api/v1/chatbot/marketplace/{$this->bot->id}")->assertOk()->assertJsonPath('data.bot.owner', null);
    }

    public function test_market_sorts_only_by_fields_it_returns(): void
    {
        $this->bot->forceFill(['created_at' => now()->subDay(), 'system_prompt' => 'z', 'rental_price_per_month' => 500])->save();
        $new = $this->bot('บอทใหม่', 'a', $this->bot->provider_id, $this->bot->model_id);
        Sanctum::actingAs($this->member);

        $order = fn (string $query) => array_column($this->getJson("/api/v1/chatbot/marketplace?$query")->assertOk()->json('data.data'), 'id');
        foreach (['', 'sort_by=system_prompt', 'sort_by=no_such_column', 'sort_by[]=price'] as $query) {
            $this->assertSame([$new->id, $this->bot->id], $order($query), $query);
        }
        $this->assertSame([$this->bot->id, $new->id], $order('sort_by=price&sort_order=desc'));
        $this->assertSame([$new->id, $this->bot->id], $order('sort_by=price&sort_order=asc'));
        $this->assertCount(2, $order('sort_by=popular'));
    }

    public function test_owner_reads_their_own_bot_without_the_provider_settings(): void
    {
        Sanctum::actingAs($this->owner);
        $bots = '/api/v1/chatbot/bots';
        $new = ['name' => 'บอทจากแอป', 'provider_id' => $this->bot->provider_id, 'model_id' => $this->bot->model_id, 'system_prompt' => self::PROMPT];

        $responses = [
            'index' => [$this->getJson($bots)->assertOk(), 'data.data.0'],
            'show' => [$this->getJson("$bots/{$this->bot->id}")->assertOk(), 'data'],
            'update' => [$this->putJson("$bots/{$this->bot->id}", ['description' => 'ใหม่'])->assertOk(), 'data'],
            'clone' => [$this->postJson("$bots/{$this->bot->id}/clone")->assertOk(), 'data'],
            'store' => [$this->postJson($bots, $new)->assertCreated(), 'data'],
        ];
        foreach ($responses as $where => [$response, $path]) {
            $this->assertHasNone([self::PROVIDER_KEY], $response->getContent(), $where);
            $this->assertSame('OpenAI', $response->json("$path.provider.display_name"), $where);
            $this->assertSame(self::PROMPT, $response->json("$path.system_prompt"), $where);
        }
        // ซ่อนเฉพาะตอนแปลงเป็น JSON ฝั่งเซิร์ฟเวอร์ยังอ่านได้
        $this->assertSame(self::PROVIDER_KEY, $this->bot->provider->config['api_key']);
    }

    public function test_renter_and_owner_see_only_each_others_name(): void
    {
        // รายการใหม่สุดเป็นบอทที่ถูกลบแล้ว รายการถัดไปต้องยังถูกจำกัดข้อมูลเหมือนเดิม
        $deleted = $this->bot('บอทที่ถูกลบ', 'x', $this->bot->provider_id, $this->bot->model_id);
        foreach ([[$this->bot, 2], [$deleted, 1]] as [$bot, $daysAgo]) {
            AiBotRental::create([
                'bot_profile_id' => $bot->id, 'renter_id' => $this->member->id, 'rental_type' => 'monthly', 'price' => 299,
                'commission_rate' => 20, 'start_date' => now(), 'end_date' => now()->addMonth(), 'status' => 'active',
            ])->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }
        $deleted->delete();

        // เรียกตรงที่คอนโทรลเลอร์ เพราะเส้นทาง /{id} ที่ประกาศก่อนรับ URL ของสองหน้านี้ไป
        $this->actingAs($this->member);
        $rentals = app(MarketplaceController::class)->myRentals();
        $this->assertHasNone([$this->owner->email, $this->owner->phone, self::PROMPT], $rentals->getContent(), 'my-rentals');
        $this->assertNull($rentals->getData(true)['data']['data'][0]['bot_profile']);
        $this->assertSame(['name' => $this->owner->name], $rentals->getData(true)['data']['data'][1]['bot_profile']['owner']);

        $this->actingAs($this->owner);
        $earnings = app(MarketplaceController::class)->myEarnings();
        $this->assertHasNone([$this->member->email, $this->member->phone], $earnings->getContent(), 'my-earnings');
        $this->assertSame(['name' => $this->member->name], $earnings->getData(true)['data']['rentals']['data'][0]['renter']);
    }
}
