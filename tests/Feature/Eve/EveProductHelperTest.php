<?php

namespace Tests\Feature\Eve;

use App\Models\EveProductDraft;
use App\Models\FreshMarketCategory;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\MlmGlobalSetting;
use App\Models\MlmPlan;
use App\Models\MlmProductPv;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Eve\EveConfig;
use App\Services\Eve\EveKnowledge;
use App\Services\Eve\EveProductHelper;
use App\Services\Eve\Product\EveProductBilling;
use App\Services\Eve\Product\EveProductMaker;
use App\Services\Eve\Product\ProductPhotoStudio;
use App\Services\FortuneAIService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * น้อง Eve ลงสินค้าจากรูปถ่าย ครั้งละ 5 บาท (เจ้าของสั่ง 2026-12-25)
 *
 * OpenAI ในเทสต์เป็นตัวจำลองทั้งหมด (Http::fake) — คำขอที่ไม่ได้จำลองไว้ = เทสต์ตก
 */
class EveProductHelperTest extends TestCase
{
    use BuildsEveMembers;
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const OPENAI = 'https://api.openai.com/v1/images/edits';

    private const BRIEF = 'กะเพราหมูสับ ต้นทุน 35 กำไร 20 ใส่ไข่ +10 เพิ่มท็อปปิ้งชีส +15 พิเศษ +20 มี 30 กล่อง';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Cache::flush();
        Notification::fake();
        Storage::fake('public');
        Storage::fake('local');
        config(['services.openai.api_key' => 'sk-test-only']);
        $this->setGpRate(10);
        FreshMarketSetting::clearCache();
        FreshMarketSetting::getSettings()->refresh(); // เว็บจริงมีแถวนี้แล้ว (แถวที่เพิ่งสร้างยังไม่มีค่าเริ่มต้นจากฐานข้อมูล)
        $this->mock(FortuneAIService::class, function (MockInterface $mock) {
            $mock->shouldReceive('chatWithCustomSystemPrompt')->andReturn(['response' => 'ตอบตามปกติ'])->byDefault();
        });
    }

    // ───────────────────────── ตัวช่วย ─────────────────────────

    private function fakeOpenAi(int $status = 200, array $body = []): void
    {
        Http::preventStrayRequests();
        Http::fake([self::OPENAI => fn () => Http::response($status === 200 ? ['data' => [['b64_json' => base64_encode($this->picture(40, 160, 90))]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 20]] : $body, $status)]);
    }

    private function picture(int $r, int $g, int $b): string
    {
        $image = imagecreatetruecolor(320, 320);
        imagefill($image, 0, 0, imagecolorallocate($image, $r, $g, $b));
        ob_start();
        imagewebp($image);

        return (string) ob_get_clean();
    }

    private function wallet(User $user, float $balance): Wallet
    {
        $wallet = app(WalletService::class)->getOrCreateWallet($user);
        $wallet->forceFill(['balance' => $balance])->save();

        return $wallet->fresh();
    }

    private function freshShop(float $balance = 100, array $attrs = []): User
    {
        $user = $this->eveUser(['name' => 'แม่ค้าตลาด']);
        $seller = FreshMarketSeller::create($attrs + [
            'user_id' => $user->id, 'shop_name' => 'ครัวป้าแดง', 'phone' => '0800000000', 'address' => 'x',
            'latitude' => 13.7, 'longitude' => 100.5, 'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
        // หมดเดือนฟรีค่า GP แล้ว — ราคาที่เสนอต้องรวม GP จริง
        $seller->forceFill(['gp_free_until' => now()->subDay()->endOfDay()->startOfSecond()])->saveQuietly();
        FreshMarketCategory::firstOrCreate(['name' => 'อาหารจานเดียว'], ['slug' => 'one-dish', 'is_active' => true, 'sort_order' => 1]);
        $this->wallet($user, $balance);

        return $user;
    }

    private function onlineShop(float $balance = 100): User
    {
        [$user, $store] = $this->makeSellerWithStore(['store_name' => 'ร้าน e-commerce ทดสอบ']);
        $user->forceFill(['kyc_status' => 'approved'])->save();
        $this->endFreeGpMonth($store->fresh());
        ProductCategory::create(['name' => 'อาหารพร้อมทาน', 'slug' => 'ready-meal', 'is_active' => true, 'sort_order' => 0]);
        $this->wallet($user, $balance);

        return $user->fresh();
    }

    private function say(User $user, string $message, bool $card = true): array
    {
        return $this->actingAs($user)->postJson('/eve/chat', ['message' => $message, 'product_card' => $card])
            ->assertOk()->assertJsonPath('success', true)->json('data');
    }

    private function snap(User $user): array
    {
        return $this->actingAs($user)->post('/eve/product/photo', ['photo' => UploadedFile::fake()->image('dish.jpg', 900, 700)], ['Accept' => 'application/json'])
            ->assertOk()->json('draft');
    }

    /** ร่างที่ครบทุกช่อง พร้อมกด OK */
    private function readyDraft(User $user, string $brief = self::BRIEF, string $category = 'อาหารจานเดียว'): array
    {
        $this->snap($user);
        $draft = $this->say($user, $brief)['product_draft'];
        if (in_array('pv', [$draft['question']['key'] ?? null], true)) {
            $draft = $this->say($user, 'PV 2')['product_draft'];
        }
        if (($draft['question']['key'] ?? null) === 'category') {
            $draft = $this->say($user, $category)['product_draft'];
        }
        $this->assertNull($draft['question'], 'ยังถามต่อ: '.json_encode($draft['question'], JSON_UNESCAPED_UNICODE));
        $this->assertTrue($draft['ready'], json_encode($draft['problems'], JSON_UNESCAPED_UNICODE));

        return $draft;
    }

    private function ok(User $user, array $draft): TestResponse
    {
        return $this->actingAs($user)->postJson('/eve/product/confirm', ['draft' => $draft['id'], 'revision' => $draft['revision']]);
    }

    private function balance(User $user): float
    {
        return (float) Wallet::where('user_id', $user->id)->value('balance');
    }

    private function moves(User $user): array
    {
        return WalletTransaction::where('user_id', $user->id)->orderBy('id')->pluck('reference_type')->all();
    }

    private function recap(array $draft): array
    {
        return array_column($draft['recap']['rows'], 'value', 'label');
    }

    // ───────────────────────── เส้นทางเต็ม ─────────────────────────

    public function test_fresh_market_shop_lists_a_dish_from_a_photo_for_five_baht(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop(100);

        $start = $this->say($user, 'ช่วยลงสินค้าให้หน่อย', false);
        $this->assertStringContainsString('5 บาท', $start['reply']);
        $this->assertSame('photo', $start['product_draft']['question']['key']);

        $draft = $this->readyDraft($user);

        // ทวนครบก่อน OK: ร้าน ชื่อ ราคา ต้นทุน กำไร ตัวเลือก จำนวน + ค่าบริการและยอดเงิน
        $recap = $this->recap($draft);
        $this->assertSame('ครัวป้าแดง', $recap['ร้าน']);
        $this->assertSame('กะเพราหมูสับ', $recap['ชื่อสินค้า']);
        $this->assertSame('35 บาท', $recap['ต้นทุน']);
        $this->assertSame('30 กล่อง', $recap['จำนวน']);
        $this->assertSame('ไข่ +10 · ชีส +15 · พิเศษ +20', $recap['ตัวเลือกเสริม']);
        $this->assertSame(['5 บาท', '100 บาท', true], [$draft['fee_text'], $draft['balance_text'], $draft['enough']]);

        // ยังไม่กด OK = ไม่หักเงิน ไม่เรียก AI ทำรูป ไม่มีสินค้า
        Http::assertNothingSent();
        $this->assertSame([100.0, 0, []], [$this->balance($user), FreshMarketListing::count(), $this->moves($user)]);

        $this->ok($user, $draft)->assertOk()->assertJsonPath('draft.status', 'processing');

        $row = EveProductDraft::where('uuid', $draft['id'])->firstOrFail();
        $this->assertSame('done', $row->status, (string) $row->failure_message);
        $this->assertSame(95.0, $this->balance($user));
        $charge = WalletTransaction::findOrFail($row->charge_tx_id);
        $this->assertStringContainsString('น้อง Eve ช่วยลงสินค้า: กะเพราหมูสับ', $charge->description);

        $listing = FreshMarketListing::with('optionGroups.options')->findOrFail($row->listing_id);
        $this->assertSame(['กะเพราหมูสับ', 'กล่อง', 30], [$listing->title, $listing->unit, (int) $listing->quantity_available]);
        $this->assertCount(2, $listing->images, 'รูปที่ Eve แต่ง + รูปต้นฉบับ');
        $this->assertSame($listing->images[0], $listing->main_image_url);
        $groups = $listing->optionGroups->mapWithKeys(fn ($g) => [$g->name => $g->options->pluck('price_delta', 'name')->map(fn ($v) => (float) $v)->all()])->all();
        $this->assertEquals(['ขนาด' => ['ธรรมดา' => 0.0, 'พิเศษ' => 20.0], 'เพิ่มท็อปปิ้ง' => ['ไข่' => 10.0, 'ชีส' => 15.0]], $groups);

        $state = $this->getJson('/eve/product?draft='.$draft['id'])->assertOk()->json('draft');
        $this->assertSame(['done', route('taladsod.listing.edit', $listing->id)], [$state['status'], $state['edit_url']]);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $request) {
            $fields = collect($request->data())->pluck('contents', 'name');
            $this->assertSame('gpt-image-2.6-sunburst', $fields['model']);
            $this->assertTrue($request->hasFile('image[]'), 'ต้องทำจากรูปจริงของร้าน');
            $this->assertStringContainsString('กะเพราหมูสับ', $fields['prompt']);
            $this->assertStringContainsString('Do not add, remove or replace any food', $fields['prompt']);
            $this->assertFalse($fields->has('response_format') || $fields->has('input_fidelity'));

            return true;
        });
    }

    public function test_online_shop_gets_a_product_with_pv_variants_and_the_shared_price_calculator(): void
    {
        $this->fakeOpenAi();
        MlmGlobalSetting::set('mlm_enabled', true);
        $this->evePlan = MlmPlan::create(['name' => 'P', 'slug' => 'p-'.uniqid(), 'type' => 'unilevel', 'is_active' => true, 'is_default' => true]);
        $user = $this->onlineShop();

        $this->snap($user);
        $asked = $this->say($user, self::BRIEF)['product_draft'];
        $this->assertSame('pv', $asked['question']['key'], 'ร้าน e-commerce ต้องถามว่าจะให้ PV เท่าไหร่');
        $draft = $this->readyDraft($user, 'PV 2', 'อาหารพร้อมทาน');
        $this->assertSame('2 ต่อกล่อง', $this->recap($draft)['PV']);

        $this->ok($user, $draft)->assertOk();
        $row = EveProductDraft::where('uuid', $draft['id'])->firstOrFail();
        $this->assertSame('done', $row->status, (string) $row->failure_message);

        $product = Product::findOrFail($row->product_id);
        $this->assertSame($user->id, (int) $product->seller_id);
        $this->assertSame(35.0, (float) $product->cost_price);
        $this->assertGreaterThan(55.0, (float) $product->store_price, 'ราคาร้าน = ต้นทุน + กำไร + เงินที่กัน PV ออก');
        $this->assertGreaterThan((float) $product->store_price, (float) $product->price, 'ราคาออนไลน์บวก GP จากตัวคำนวณกลาง');
        $this->assertSame(2.0, (float) MlmProductPv::where('product_id', $product->id)->value('pv_value'));
        $this->assertSame(1, ProductImage::where('product_id', $product->id)->count(), 'รูปต้นฉบับอยู่ในแกลเลอรี');
        $variants = Product::where('parent_product_id', $product->id)->get();
        $this->assertCount(8, $variants);
        $this->assertSame(30, (int) $variants->sum('stock_quantity'));
        $this->assertSame(95.0, $this->balance($user));
    }

    /** ไม่มีแผนให้เก็บ PV → ห้ามถามและห้ามทวนตัวเลขที่บันทึกไม่ได้ */
    public function test_pv_is_not_offered_when_there_is_no_plan_to_store_it(): void
    {
        MlmGlobalSetting::set('mlm_enabled', true);
        MlmGlobalSetting::set('default_mlm_plan_id', 0);
        MlmPlan::query()->update(['is_active' => false, 'is_default' => false]);
        $user = $this->onlineShop();

        $this->snap($user);
        $draft = $this->readyDraft($user, self::BRIEF, 'อาหารพร้อมทาน');
        $this->assertFalse($draft['uses_pv']);
        $this->assertArrayNotHasKey('PV', $this->recap($draft));
    }

    /** ระหว่างทำรูปการ์ดถามสถานะทุก 3 วินาที — ต้องไม่ไปกินโควต้าของปุ่ม OK รอบถัดไป */
    public function test_polling_does_not_use_up_the_limit_of_the_ok_button(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop();
        $this->snap($user);
        $draft = $this->readyDraft($user, self::BRIEF, 'อาหารจานเดียว');
        for ($i = 0; $i < 25; $i++) {
            $this->actingAs($user)->getJson(route('eve.product.show', ['draft' => $draft['id']]))->assertOk();
        }
        $this->ok($user, $draft)->assertOk();
    }

    /** แถบชวนใช้งาน: เห็นเฉพาะตอนเปิดฟีเจอร์ และเป็นร้านที่ลงสินค้าได้ */
    public function test_entry_banner_follows_the_switch(): void
    {
        $user = $this->freshShop();
        $page = fn () => $this->actingAs($user)->get(route('taladsod.listing.create'));
        $page()->assertOk()->assertSee('eve-product:start', false)->assertSee('ครั้งละ 5 บาท');
        $this->assertStringContainsString('ค่าบริการครั้งละ 5 บาท หักจากกระเป๋าหลังทวนข้อมูล', app(EveKnowledge::class)->buildBlockFor('อยากเปิดร้านต้องทำยังไง'));

        EveConfig::save(['product_helper_enabled' => false]);
        $page()->assertOk()->assertDontSee('evp-entry', false);
        $this->assertStringNotContainsString('ช่วยลงสินค้าให้หน่อย', app(EveKnowledge::class)->buildBlockFor('อยากเปิดร้านต้องทำยังไง'));
    }

    /** กำไรจริงหลังหัก GP ต้องไม่ต่ำกว่าที่ร้านขอ และอัตราเปลี่ยน = ราคาที่เสนอเปลี่ยนตาม */
    public function test_suggested_price_follows_the_real_gp_rate(): void
    {
        $user = $this->freshShop();
        $draft = $this->readyDraft($user, 'ข้าวผัด ต้นทุน 40 กำไร 25 ทำตามสั่ง');
        $row = EveProductDraft::where('uuid', $draft['id'])->firstOrFail();
        $quote = app(\App\Services\Eve\Product\ProductPricing::class)->quote($row);

        $this->assertTrue($quote['suggested']);
        $this->assertGreaterThanOrEqual(25.0, round($quote['seller_net'] - 40, 2));
        $this->assertLessThan(26.0, round($quote['seller_net'] - 40, 2), 'ไม่บวกเกินที่ร้านขอ');
        $this->assertGreaterThan($quote['store_price'], $quote['customer_pays'], 'ลูกค้าออนไลน์จ่ายรวม GP');
        $this->assertGreaterThan(0.0, $quote['gp_amount']);
        $this->assertSame('ทำตามสั่ง ไม่นับสต็อก', $this->recap($draft)['จำนวน']);
    }

    /** ร้าน e-commerce: ราคาที่ Eve ทวนต้องเท่ากับราคาที่ลงขายจริง และพูดถึง VAT เฉพาะร้านที่จด VAT */
    public function test_online_price_in_the_recap_includes_vat_only_for_vat_shops(): void
    {
        $user = $this->onlineShop();
        $draft = $this->readyDraft($user, category: 'อาหารพร้อมทาน');
        $row = EveProductDraft::where('uuid', $draft['id'])->firstOrFail();
        $store = \App\Models\VendorStore::where('user_id', $user->id)->firstOrFail();
        $engine = app(\App\Services\Pricing\PricingEngine::class);

        foreach ([false, true] as $registered) {
            $store->update(['vat_registered' => $registered]);
            $quote = app(\App\Services\Eve\Product\ProductPricing::class)->quote($row->fresh());
            $gp = $engine->gpRateForProduct((new \App\Models\Product)->forceFill(['seller_id' => $user->id, 'store_id' => $store->id]));
            $this->assertSame($engine->onlinePrice($quote['store_price'], $gp, $registered ? $engine->buyerVatRate() : 0.0), $quote['customer_pays']);

            $recap = app(\App\Services\Eve\Product\EveProductDesk::class)->present($row->fresh())['recap']['rows'];
            $note = array_column($recap, 'note', 'label')['ลูกค้าสั่งออนไลน์จ่าย'];
            $this->assertSame($registered, str_contains($note, 'VAT'), $note);
        }
    }

    // ───────────────────────── เงิน ─────────────────────────

    public function test_pressing_ok_many_times_charges_once(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);

        $this->ok($user, $draft)->assertOk();
        $this->ok($user, $draft)->assertOk()->assertJsonPath('draft.status', 'done');
        $this->ok($user, $draft)->assertOk();

        $this->assertSame([95.0, ['eve_product_fee'], 1], [$this->balance($user), $this->moves($user), FreshMarketListing::count()]);
        Http::assertSentCount(1);
    }

    /** สองแท็บกดพร้อมกัน: คำขอที่สองผ่านด่านตรวจแรกไปแล้ว แต่ต้องหยุดที่ล็อกแถว */
    public function test_second_tab_that_passed_the_first_checks_does_not_charge_again(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);
        $first = true;
        $this->partialMock(\App\Services\Eve\Product\EveProductPublisher::class, function (MockInterface $mock) use ($draft, &$first) {
            $mock->shouldReceive('assertAllowed')->andReturnUsing(function () use ($draft, &$first) {
                if ($first) {
                    $first = false;
                    // อีกแท็บกด OK สำเร็จระหว่างที่แท็บนี้กำลังตรวจสินค้า
                    EveProductDraft::where('uuid', $draft['id'])->update(['status' => 'processing', 'attempt' => 1, 'processing_at' => now()]);
                }
            });
        });

        $this->ok($user, $draft)->assertOk()->assertJsonPath('draft.status', 'processing');
        $this->assertSame([100.0, []], [$this->balance($user), $this->moves($user)]);
        Http::assertNothingSent();
    }

    public function test_not_enough_money_keeps_everything_and_points_to_the_top_up_page(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop(3.5);
        $draft = $this->readyDraft($user);
        $this->assertSame([false, '1.50 บาท', route('user.wallet.deposit')], [$draft['enough'], $draft['short_text'], $draft['topup_url']]);

        $this->ok($user, $draft)->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_BALANCE')->assertJsonPath('data.short', 1.5);
        $this->assertSame([3.5, 0, []], [$this->balance($user), FreshMarketListing::count(), $this->moves($user)]);
        Http::assertNothingSent();

        // เติมเงินแล้วกลับมา ข้อมูลยังอยู่ครบ กด OK ได้เลย
        $this->wallet($user, 5);
        $again = $this->getJson('/eve/product')->assertOk()->json('draft');
        $this->assertSame([$draft['id'], 'กะเพราหมูสับ', true], [$again['id'], $again['fields']['name'], $again['enough']]);
        $this->ok($user, $again)->assertOk();
        $this->assertSame([0.0, 1], [$this->balance($user), FreshMarketListing::count()]);
    }

    /** @return array<string, array{0: callable|int, 1: array<string, mixed>}> */
    public static function imageFailures(): array
    {
        return [
            'OpenAI ล่ม' => [500, []],
            'คีย์ผิด' => [401, ['error' => ['code' => 'invalid_api_key']]],
            'รูปไม่ผ่านนโยบาย' => [400, ['error' => ['code' => 'moderation_blocked']]],
        ];
    }

    #[DataProvider('imageFailures')]
    public function test_failed_picture_refunds_once_and_says_so(int $status, array $body): void
    {
        $this->fakeOpenAi($status, $body);
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);
        $this->ok($user, $draft)->assertOk();

        $this->assertSame([100.0, ['eve_product_fee', 'eve_product_refund'], 0], [$this->balance($user), $this->moves($user), FreshMarketListing::count()]);
        $state = $this->getJson('/eve/product?draft='.$draft['id'])->json('draft');
        $this->assertSame('failed', $state['status']);
        $this->assertStringContainsString('คืนเงิน 5 บาท', $state['message']);
        $this->assertTrue($state['ready'], 'ข้อมูลยังอยู่ กด OK ใหม่ได้');

        // งานเดิมถูกเรียกซ้ำ / ตัวกวาดมาเจอ → ไม่คืนซ้ำ
        app(EveProductMaker::class)->run(EveProductDraft::first()->id, 1);
        $this->artisan('eve:product-sweep');
        $this->assertSame(100.0, $this->balance($user));

        // ลองใหม่สำเร็จ = หักอีกครั้งเดียว
        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeOpenAi();
        $this->ok($user, $state)->assertOk();
        $this->assertSame([95.0, 1], [$this->balance($user), FreshMarketListing::count()]);
    }

    public function test_timeout_does_not_retry_openai_and_refunds(): void
    {
        Http::preventStrayRequests();
        $calls = 0;
        Http::fake([self::OPENAI => function () use (&$calls) {
            $calls++;
            throw new ConnectionException('timed out');
        }]);
        $user = $this->freshShop();
        $this->ok($user, $this->readyDraft($user))->assertOk();

        $this->assertSame([1, 100.0, 'failed'], [$calls, $this->balance($user), EveProductDraft::first()->status]);
    }

    /** สร้างสินค้าไม่สำเร็จหลังทำรูปแล้ว (ร้านถูกระงับระหว่างรอ) → คืนเงิน ไม่มีสินค้าและไฟล์ค้าง */
    public function test_shop_suspended_while_the_picture_is_made_refunds(): void
    {
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);
        Http::preventStrayRequests();
        Http::fake([self::OPENAI => function () use ($user) {
            FreshMarketSeller::where('user_id', $user->id)->update(['is_suspended' => true]);

            return Http::response(['data' => [['b64_json' => base64_encode($this->picture(1, 2, 3))]]]);
        }]);
        $this->ok($user, $draft)->assertOk();

        $this->assertSame([100.0, 0, 'failed'], [$this->balance($user), FreshMarketListing::count(), EveProductDraft::first()->status]);
        $this->assertSame([], Storage::disk('public')->allFiles('fresh-market'));
        $this->assertCount(1, Storage::disk('local')->allFiles('eve-products'), 'เหลือเฉพาะรูปต้นฉบับ');
    }

    /** งานใน CLI (คิว/เทสต์) ต้องไม่ตั้งเพดานเวลาให้ทั้งโปรเซส ไม่งั้นชุดเทสต์ทั้งหมดใน CI ตายกลางทาง */
    public function test_job_in_cli_leaves_the_process_time_limit_alone(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);
        $before = ini_get('max_execution_time');

        $this->ok($user, $draft)->assertOk();

        $this->assertSame('done', EveProductDraft::where('uuid', $draft['id'])->value('status'));
        $this->assertSame($before, ini_get('max_execution_time'));
    }

    /** เซิร์ฟเวอร์ตายกลางทาง → ตัวกวาดคืนเงิน และงานที่ฟื้นมาทีหลังต้องไม่สร้างสินค้าให้ฟรี */
    public function test_sweeper_refunds_a_dead_job_and_a_late_job_creates_nothing(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);
        $row = EveProductDraft::where('uuid', $draft['id'])->firstOrFail();
        \Illuminate\Support\Facades\DB::transaction(function () use ($row, $user) {
            $row->attempt = 1;
            $row->forceFill(['charge_tx_id' => app(EveProductBilling::class)->charge($row, $user, 5.0), 'fee_amount' => 5, 'status' => 'processing', 'processing_at' => now()->subMinutes(4)])->save();
        });

        $this->artisan('eve:product-sweep')->assertSuccessful();
        $this->assertSame([95.0, 'processing'], [$this->balance($user), $row->fresh()->status], 'ยังไม่นานพอ ห้ามแตะงานที่กำลังทำ');

        $row->forceFill(['processing_at' => now()->subMinutes(EveProductMaker::STUCK_MINUTES + 1)])->save();
        $this->artisan('eve:product-sweep')->assertSuccessful();
        $this->artisan('eve:product-sweep')->assertSuccessful();
        $this->assertSame([100.0, 'failed'], [$this->balance($user), $row->fresh()->status]);

        app(EveProductMaker::class)->run($row->id, 1);
        $this->assertSame(0, FreshMarketListing::count());
    }

    public function test_changed_data_or_fee_after_the_recap_needs_a_new_ok(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop();
        $old = $this->readyDraft($user);
        $new = $this->say($user, 'เปลี่ยนกำไรเป็น 30')['product_draft'];
        $this->assertNotSame($old['revision'], $new['revision']);
        $this->ok($user, $old)->assertStatus(409)->assertJsonPath('code', 'REVIEW_CHANGED');

        EveConfig::save(['product_helper_fee' => '7.50']);
        $this->ok($user, $new)->assertStatus(409);
        $this->assertSame([100.0, []], [$this->balance($user), $this->moves($user)]);

        $latest = $this->getJson('/eve/product')->json('draft');
        $this->assertSame('7.50 บาท', $latest['fee_text']);
        $this->ok($user, $latest)->assertOk();
        $this->assertSame(92.5, $this->balance($user));
    }

    public function test_free_when_the_admin_sets_zero_and_blocked_when_no_key_or_switched_off(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop(0);
        $draft = $this->readyDraft($user);

        config(['services.openai.api_key' => null]);
        EveConfig::save(['product_helper_fee' => '0']);
        $free = $this->getJson('/eve/product')->json('draft');
        $this->ok($user, $free)->assertStatus(503)->assertJsonPath('code', 'STUDIO_UNAVAILABLE');

        config(['services.openai.api_key' => 'sk-test-only']);
        EveConfig::save(['product_helper_enabled' => false]);
        $this->ok($user, $free)->assertStatus(403)->assertJsonPath('code', 'DISABLED');
        $this->assertNull($this->say($user, 'ช่วยลงสินค้าให้หน่อย')['product_draft'] ?? null, 'ปิดแล้ว Eve ไม่เสนอ');

        EveConfig::save(['product_helper_enabled' => true]);
        $this->ok($user, $free)->assertOk();
        $this->assertSame([0.0, [], 1], [$this->balance($user), $this->moves($user), FreshMarketListing::count()]);
        $this->assertNotNull($draft);
    }

    // ───────────────────────── สิทธิ์ ─────────────────────────

    public function test_nobody_can_touch_another_shops_draft(): void
    {
        $this->fakeOpenAi();
        $owner = $this->freshShop();
        $draft = $this->readyDraft($owner);
        $thief = $this->freshShop(100);

        $this->ok($thief, $draft)->assertNotFound();
        $this->getJson('/eve/product?draft='.$draft['id'])->assertNotFound();
        $this->patchJson('/eve/product', ['draft' => $draft['id'], 'fields' => ['name' => 'แก้ของคนอื่น']])->assertNotFound();
        $this->postJson('/eve/product/cancel', ['draft' => $draft['id']])->assertNotFound();
        $this->get('/eve/product/'.$draft['id'].'/photo/original')->assertNotFound();
        $this->actingAs($owner)->get('/eve/product/'.$draft['id'].'/photo/original')->assertOk()->assertHeader('Content-Type', 'image/webp');

        // ส่งรหัสผู้ใช้/ร้านมาเองก็ไม่มีผล — ร้านมาจากบัญชีที่ล็อกอิน
        $mine = $this->actingAs($thief)->postJson('/eve/product/start', ['user_id' => $owner->id, 'shop_id' => 1, 'channel' => 'fresh'])->assertOk()->json('draft');
        $this->assertSame((int) FreshMarketSeller::where('user_id', $thief->id)->value('id'), (int) EveProductDraft::where('uuid', $mine['id'])->value('shop_id'));
        $this->assertSame([100.0, 100.0], [$this->balance($owner), $this->balance($thief)]);
    }

    public function test_guests_and_members_without_a_shop_get_directions_only(): void
    {
        $guest = $this->postJson('/eve/chat', ['message' => 'ช่วยลงสินค้าให้หน่อย'])->assertOk()->json('data');
        $this->assertContains(route('login'), array_column($guest['actions'], 'url'));
        $this->postJson('/eve/product/start')->assertUnauthorized();

        $member = $this->eveUser(['name' => 'ไม่มีร้าน']);
        $data = $this->say($member, 'ช่วยลงสินค้าให้หน่อย', false);
        $this->assertNull($data['product_draft']);
        $this->assertEqualsCanonicalizing([route('taladsod.register-seller'), route('seller.onboarding.index')], array_column($data['actions'], 'url'));
        $this->postJson('/eve/product/start')->assertForbidden();
        $this->assertSame(0, EveProductDraft::count());

        $suspended = $this->freshShop(100, ['is_suspended' => true]);
        $this->assertStringContainsString(FreshMarketSeller::SUSPENDED_ACTION_MESSAGE, $this->say($suspended, 'ช่วยลงสินค้าให้หน่อย', false)['reply']);
    }

    public function test_mobile_app_cannot_pay_inside_the_app(): void
    {
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);
        $this->withHeader('X-App-Build', '999')->ok($user, $draft)->assertForbidden()->assertJsonPath('code', 'WEB_ONLY');
        $this->assertSame(100.0, $this->balance($user));
    }

    // ───────────────────────── บทสนทนา ─────────────────────────

    public function test_typing_ok_never_charges_and_cancel_clears_the_draft(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop();
        $this->readyDraft($user);

        $reply = $this->say($user, 'ตกลงค่ะ');
        $this->assertStringContainsString('กดปุ่ม OK', $reply['reply']);
        $this->say($user, 'ok');
        $this->assertSame([100.0, []], [$this->balance($user), $this->moves($user)]);
        Http::assertNothingSent();

        $this->assertSame('cancelled', $this->say($user, 'ยกเลิก')['product_draft']['status']);
        $this->assertNull($this->getJson('/eve/product')->json('draft'));
        $this->assertSame([], Storage::disk('local')->allFiles('eve-products'));
    }

    public function test_never_guesses_the_cost_and_accepts_a_shop_that_does_not_know_it(): void
    {
        $user = $this->freshShop();
        $this->snap($user);
        $draft = $this->say($user, 'ข้าวผัดกุ้ง')['product_draft'];
        $this->assertSame(['cost', null], [$draft['question']['key'], $draft['fields']['cost']]);
        $draft = $this->say($user, 'ไม่รู้ต้นทุน')['product_draft'];
        $this->assertStringContainsString('ราคาขาย', $draft['question']['text']);
        $draft = $this->say($user, '60')['product_draft'];
        $this->assertSame([60, null], [(int) $draft['fields']['price'], $draft['fields']['cost']]);
    }

    /** ถามเรื่องอื่นระหว่างลงสินค้า → Eve ตอบเรื่องนั้น ร่างไม่ถูกแก้ */
    public function test_other_questions_still_go_to_the_normal_brain(): void
    {
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);
        $data = $this->say($user, 'ค่าส่งคิดยังไง');
        $this->assertSame('ตอบตามปกติ', $data['reply']);
        $this->assertSame($draft['revision'], $this->getJson('/eve/product')->json('draft.revision'));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function startMessages(): array
    {
        $yes = ['ช่วยลงสินค้าให้หน่อย', 'อยากลงสินค้าใหม่', 'ลงสินค้าให้หน่อยได้ไหมคะ', 'เพิ่มเมนูใหม่ให้หน่อย', 'ถ่ายรูปลงขายให้หน่อย', 'ลงสินค้า กะเพราหมูสับ ต้นทุน 35', 'น้อง Eve ช่วยเพิ่มสินค้าให้ที'];
        $no = ['ลงสินค้ายังไง', 'เพิ่มสินค้าตรงไหน', 'ลงสินค้าไม่ได้', 'วิธีลงสินค้า', 'เพิ่มสินค้าลงตะกร้าให้หน่อย', 'หาสินค้าให้หน่อย', 'ลูกค้าอยากเพิ่มสินค้าในออเดอร์', 'ลงสินค้าแล้ว', 'พาไปหน้าลงสินค้า', 'ลงสินค้าเสียเงินไหม'];

        return array_combine([...$yes, ...$no], array_map(fn ($m) => [$m, in_array($m, $yes, true)], [...$yes, ...$no]));
    }

    #[DataProvider('startMessages')]
    public function test_only_a_request_starts_the_helper(string $message, bool $starts): void
    {
        $this->assertSame($starts, app(EveProductHelper::class)->wantsToStart($message));
    }

    /** AI ช่วยได้แค่ชื่อ/หมวด/รายละเอียด — ใส่ตัวเลขเงินหรือแต่งข้อมูลมาต้องไม่ถูกใช้ */
    public function test_ai_cannot_set_money_or_invent_details(): void
    {
        $user = $this->freshShop();
        $category = FreshMarketCategory::first();
        $this->mock(FortuneAIService::class, function (MockInterface $mock) use ($category) {
            $mock->shouldReceive('chatWithCustomSystemPrompt')->andReturn(['response' => json_encode([
                'name' => 'พิซซ่าทรัฟเฟิล', 'category_id' => $category->id, 'cost' => 1, 'price' => 9999, 'profit' => 500, 'description' => 'ลด 50% รักษาโรคได้',
            ], JSON_UNESCAPED_UNICODE)]);
        });
        $this->snap($user);
        $fields = $this->say($user, 'ข้าวไข่เจียว กำไร 15')['product_draft']['fields'];

        $this->assertSame(['ข้าวไข่เจียว', null, null, null], [$fields['name'], $fields['cost'], $fields['price'], $fields['description']]);
        $this->assertSame($category->id, $fields['category_id']);
    }

    // ───────────────────────── ฟอร์ม / รูป / แอดมิน ─────────────────────────

    public function test_the_card_form_edits_every_field_and_rejects_bad_numbers(): void
    {
        $user = $this->freshShop();
        $draft = $this->readyDraft($user);
        $edited = $this->patchJson('/eve/product', ['draft' => $draft['id'], 'fields' => [
            'name' => '<b>กะเพราไก่</b>', 'price' => 79, 'unit' => 'จาน', 'addons' => [['name' => 'ไข่ดาว', 'price' => 12, 'kind' => 'topping']],
        ]])->assertOk()->json('draft');
        $this->assertSame(['กะเพราไก่', 79, 'จาน'], [$edited['fields']['name'], (int) $edited['fields']['price'], $edited['fields']['unit']]);
        $this->assertSame('ไข่ดาว +12', $this->recap($edited)['ตัวเลือกเสริม']);

        $bad = $this->patchJson('/eve/product', ['draft' => $draft['id'], 'fields' => ['price' => -5, 'quantity' => 1.5, 'category_id' => 999999]])->assertOk();
        $this->assertCount(2, $bad->json('notes'));
        $this->assertSame('category', $bad->json('draft.question.key'), 'หมวดที่ไม่มีจริง = ถามใหม่');

        $loss = $this->patchJson('/eve/product', ['draft' => $draft['id'], 'fields' => ['price' => 20, 'category_id' => FreshMarketCategory::first()->id]])->json('draft');
        $this->assertStringContainsString('ขาดทุน', $loss['recap']['warnings'][0]);
    }

    public function test_bad_files_are_rejected_and_the_original_can_become_the_main_photo(): void
    {
        $this->fakeOpenAi();
        $user = $this->freshShop();
        $this->actingAs($user)->post('/eve/product/photo', ['photo' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')], ['Accept' => 'application/json'])->assertStatus(422);

        $draft = $this->readyDraft($user);
        $this->ok($user, $draft)->assertOk();
        $before = FreshMarketListing::first();
        $this->postJson('/eve/product/main-photo', ['draft' => $draft['id'], 'kind' => 'original'])->assertOk()->assertJsonPath('draft.main_photo', 'original');
        $this->assertSame($before->images[1], $before->fresh()->main_image_url);
        $this->postJson('/eve/product/main-photo', ['draft' => $draft['id'], 'kind' => 'studio'])->assertOk();
        $this->assertSame($before->images[0], $before->fresh()->main_image_url);
    }

    public function test_admin_sets_the_switch_fee_and_model(): void
    {
        $admin = $this->eveUser(['name' => 'แอดมิน', 'role' => 'super_admin', 'is_super_admin' => true]);
        $this->assertSame('5', EveConfig::get('product_helper_fee'), 'ค่าเริ่มต้น 5 บาท');
        $this->actingAs($admin)->get(route('admin.eve.settings.index'))->assertOk()->assertSee('product_helper_fee');

        $form = ['product_helper_enabled' => '0', 'product_helper_fee' => '8', 'product_helper_image_model' => array_key_last(ProductPhotoStudio::MODELS), 'product_helper_image_quality' => 'low'] + EveConfig::all();
        $this->post(route('admin.eve.settings.update'), $form)->assertSessionHasNoErrors();
        $this->assertSame([false, '8', 'low'], [EveConfig::get('product_helper_enabled'), EveConfig::get('product_helper_fee'), EveConfig::get('product_helper_image_quality')]);
        $this->post(route('admin.eve.settings.update'), ['product_helper_fee' => '-1'] + $form)->assertSessionHasErrors('product_helper_fee');
        $this->post(route('admin.eve.settings.update'), ['product_helper_image_model' => 'gpt-image-2'] + $form)->assertSessionHasErrors('product_helper_image_model');
    }
}
