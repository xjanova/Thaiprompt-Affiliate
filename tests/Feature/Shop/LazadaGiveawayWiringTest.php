<?php

namespace Tests\Feature\Shop;

use App\Models\LazadaCategoryMap;
use App\Models\MarketplaceAccount;
use App\Models\MarketplacePlatform;
use App\Models\MarketplaceProduct;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Marketplace\MuPickContext;
use App\Services\Marketplace\MuProductPicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * หน้าของแถมที่ซื้อไม่ได้ต้องไม่เข้าแคตตาล็อก ไม่ขึ้นหน้าร้าน และบอทไม่ส่งในแชท
 *
 * ชื่อสินค้าคัดมาจากแคตตาล็อกจริง · ของแถมตั้งค่าคอมและยอดขายสูงกว่าของจริงเสมอ เหมือนที่ฟีดส่งมา
 */
class LazadaGiveawayWiringTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const GIVEAWAY = '900001';

    private const REAL = '900002';

    /** ชื่อไทยในหน้ารายการไม่บอกว่าเป็นของแถม แต่ชื่อในฟีดบอก */
    private const GIVEAWAY_IN_FEED_ONLY = '900003';

    private const NAMES = [
        self::GIVEAWAY => '(ของแถม ห้ามกดสั่ง) MEGAMAN หลอดไฟ Bulb A60 5W แสง Cool White',
        self::REAL => "PGM GOLF | Limited Edition Premium Gift Men's Carbon Fiber Golf Clubs",
        self::GIVEAWAY_IN_FEED_ONLY => '[Gwp] Butterbear Rainy Umbrella, the Cutest Butter Bear Umbrella.',
    ];

    private User $seller;

    private VendorStore $store;

    private MarketplacePlatform $platform;

    private MarketplaceAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->seller, $this->store] = $this->makeSellerWithStore(['store_slug' => 'lazada-affiliate']);
        $this->platform = MarketplacePlatform::firstOrCreate(['slug' => 'lazada'], ['name' => 'Lazada', 'is_active' => true]);
        $this->account = MarketplaceAccount::forceCreate(['user_id' => $this->seller->id, 'platform_id' => $this->platform->id, 'account_name' => 'ทดสอบ',
            'app_key' => 'k', 'app_secret' => 's', 'status' => 'active', 'additional_credentials' => ['user_token' => 't']]);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/marketing/product/link')) {
                return Http::response(['code' => '0', 'result' => ['data' => ['trackingLink' => 'https://s.lazada.co.th/s.x']]]);
            }
            if (! str_contains($request->url(), '/marketing/product/feed')) {
                return Http::response(['mods' => ['listItems' => collect(self::NAMES)->map(fn (string $name, int|string $id) => [
                    'itemId' => (string) $id, 'name' => (string) $id === self::GIVEAWAY_IN_FEED_ONLY ? 'ร่มกันฝนลายหมีเนย' : $name,
                    'price' => '500', 'originalPrice' => '1000', 'image' => 'https://img.example/x.jpg', 'inStock' => true,
                    'ratingScore' => '5', 'review' => '900', 'itemSoldCntShow' => '900 sold',
                ])->values()->all()]]);
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $asked = array_map('strval', json_decode((string) ($query['productIds'] ?? '[]'), true) ?: array_keys(self::NAMES));

            return Http::response(['code' => '0', 'result' => ['data' => (int) ($query['page'] ?? 1) > 1 ? [] : collect(self::NAMES)
                ->filter(fn (string $name, int|string $id) => in_array((string) $id, $asked, true))
                ->map(fn (string $name, int|string $id) => [
                    'productId' => (string) $id, 'productName' => $name, 'discountPrice' => 500, 'stock' => 9, 'outOfStock' => false,
                    'pictures' => ['https://img.example/x.jpg'], 'categoryL1' => 42, 'sales7d' => (string) $id === self::REAL ? 1 : 99,
                    'totalCommissionRate' => 0.2, 'totalCommissionAmount' => (string) $id === self::REAL ? 1 : 9999,
                ])->values()->all()]]);
        });
    }

    /** @return array<int, string> */
    private function catalogue(): array
    {
        return MarketplaceProduct::orderBy('external_product_id')->pluck('external_product_id')->all();
    }

    /** @return array<int, string> */
    private function shop(): array
    {
        return Product::where('is_affiliate', true)->orderBy('external_product_id')->pluck('external_product_id')->all();
    }

    /** @param  array<string, mixed>  $extra */
    private function row(string $id, string $name, array $extra = []): MarketplaceProduct
    {
        return MarketplaceProduct::create($extra + [
            'platform_id' => $this->platform->id, 'fulfillment_mode' => 'affiliate', 'external_product_id' => $id, 'name' => $name, 'price' => 100, 'stock_quantity' => 9,
            'affiliate_url' => 'https://s.lazada.co.th/s.'.$id, 'main_image_url' => 'https://img.example/x.jpg', 'is_active' => true, 'commission_rate' => 10,
        ]);
    }

    public function test_curated_list_import_leaves_giveaways_out_and_names_them(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'lzd');
        file_put_contents($file, json_encode(['products' => array_map(fn (int|string $id) => ['id' => (string) $id, 'group' => 'charm'], array_keys(self::NAMES))]));

        $this->artisan('lazada:mu-import', ['account' => $this->account->id, '--file' => $file])
            ->expectsOutputToContain('ข้ามหน้าของแถม 2 ชิ้น')
            ->assertSuccessful();
        unlink($file);

        $this->assertSame([self::REAL], $this->shop());
        $this->assertSame([self::REAL], $this->catalogue());
    }

    public function test_paste_import_rejects_giveaways_with_a_reason(): void
    {
        $this->artisan('lazada:mu-paste', ['--account' => $this->account->id, '--ids' => implode(',', array_keys(self::NAMES)), '--no-link' => true])
            ->expectsOutputToContain('หน้าของแถม ชื่อบอกว่าไม่ได้ขาย — 2 ชิ้น')
            ->assertSuccessful();

        $this->assertSame([self::REAL], $this->catalogue());
    }

    public function test_category_import_and_sync_do_not_spend_the_category_quota_on_giveaways(): void
    {
        $category = $this->makeProduct($this->seller, $this->store, ['is_affiliate' => false])->category_id;
        LazadaCategoryMap::create(['lazada_category_l1' => '42', 'product_category_id' => $category]);

        $this->artisan('lazada:category-import', ['--account' => $this->account->id, '--category' => '42', '--per-category' => 1, '--no-link' => true])->assertSuccessful();
        $this->assertSame([self::REAL], $this->catalogue());

        MarketplaceProduct::query()->forceDelete();
        $this->artisan('lazada:affiliate-sync', ['account' => $this->account->id, '--categories' => '42', '--per-category' => 1, '--no-link' => true])
            ->expectsOutputToContain('ข้ามของแถม: 2')
            ->assertSuccessful();
        $this->assertSame([self::REAL], $this->catalogue());
    }

    public function test_publishing_skips_giveaways_and_never_reopens_one_that_was_hidden(): void
    {
        $this->row(self::GIVEAWAY, self::NAMES[self::GIVEAWAY]);
        $this->row(self::REAL, self::NAMES[self::REAL]);
        $this->row('900004', '(ของแถม) DEWALT แบตเตอรี่ 20V 2.0Ah รุ่น DCB183P');
        $hidden = $this->makeProduct($this->seller, $this->store, [
            'name' => self::NAMES[self::GIVEAWAY], 'slug' => 'gift', 'sku' => 'LZDAFF-'.self::GIVEAWAY, 'is_affiliate' => true, 'is_hidden' => true,
            'external_platform' => 'lazada', 'external_product_id' => self::GIVEAWAY,
        ]);

        $this->artisan('lazada:publish-storefront', ['account' => $this->account->id, '--visible' => true])
            ->expectsOutputToContain('ไม่ขึ้นร้านเพราะเป็นของแถม 2')
            ->assertSuccessful();

        $this->assertSame([self::GIVEAWAY, self::REAL], $this->shop());
        $this->assertTrue((bool) $hidden->fresh()->is_hidden);
    }

    public function test_deal_scan_checks_both_the_listing_name_and_the_feed_name(): void
    {
        config(['lazada_deals.limits.listing_sleep_us' => 0, 'lazada_deals.limits.link_sleep_us' => 0]);

        $this->artisan('lazada:scan-deals', ['--account' => $this->account->id, '--keyword' => 'ไม้กอล์ฟ', '--pages' => 1])->assertSuccessful();

        $this->assertSame([self::REAL], $this->catalogue());
        $this->assertSame([self::REAL], $this->shop());
    }

    public function test_chat_never_sends_giveaways_even_when_they_fill_the_top_of_the_commission_list(): void
    {
        // มากกว่าจำนวนผู้เข้ารอบ (60) และค่าคอมสูงกว่าของจริงทุกชิ้น
        for ($i = 0; $i < 61; $i++) {
            $this->row('91'.$i, '!!ของแถม!! หลอดไฟ สุ่มสี', ['price' => 100000, 'commission_amount' => 10000]);
        }
        $real = $this->row(self::REAL, 'หลอดไฟ LED 5W แสงขาว', ['commission_amount' => 10]);

        $picker = app(MuProductPicker::class);
        $sent = fn (MuPickContext $ctx) => collect($picker->pick($ctx)['items'])->pluck('product.id')->unique()->values()->all();

        $this->assertSame([$real->id], $sent(MuPickContext::customerAsk('facebook', 'u1', 'หลอดไฟ')));

        MarketplaceProduct::query()->update(['mu_group' => 'charm', 'price' => 100]);
        $this->assertSame([$real->id], $sent(MuPickContext::proactive('facebook', 'u1')));
    }

    public function test_pausing_what_is_already_there_can_be_undone_and_leaves_the_rest_alone(): void
    {
        $shopRow = fn (string $id, string $name, bool $hidden = false) => $this->makeProduct($this->seller, $this->store, [
            'name' => $name, 'slug' => 'p-'.$id, 'sku' => 'LZDAFF-'.$id, 'is_affiliate' => true, 'is_hidden' => $hidden, 'external_platform' => 'lazada', 'external_product_id' => $id,
        ]);
        $gift = $shopRow(self::GIVEAWAY, self::NAMES[self::GIVEAWAY]);
        $real = $shopRow(self::REAL, self::NAMES[self::REAL]);
        $hiddenByAdmin = $shopRow('900004', '(ของแถม) DEWALT แบตเตอรี่ 20V 2.0Ah รุ่น DCB183P', true);
        $giftRow = $this->row(self::GIVEAWAY, self::NAMES[self::GIVEAWAY]);
        $realRow = $this->row(self::REAL, self::NAMES[self::REAL]);

        $state = fn () => [
            Product::whereIn('id', [$gift->id, $real->id, $hiddenByAdmin->id])->orderBy('id')->pluck('is_hidden')->all(),
            MarketplaceProduct::whereIn('id', [$giftRow->id, $realRow->id])->orderBy('id')->pluck('is_active')->all(),
        ];
        $before = [[false, false, true], [true, true]];
        $paused = [[true, false, true], [false, true]];
        $this->assertSame($before, $state());

        $this->artisan('lazada:pause-giveaways')->expectsOutputToContain('จะพัก ในร้าน 1 ชิ้น · ในแคตตาล็อก 1 ชิ้น')->assertSuccessful();
        $this->assertSame($before, $state(), 'ไม่ใส่ --apply ต้องไม่แก้อะไร');

        $this->artisan('lazada:pause-giveaways', ['--apply' => true])->assertSuccessful();
        $this->assertSame($paused, $state());

        // ทำซ้ำต้องไม่ลืมชิ้นที่พักไปรอบแรก และตัวเอาขึ้นร้านต้องไม่เปิดกลับ
        $this->artisan('lazada:pause-giveaways', ['--apply' => true])->assertSuccessful();
        $this->artisan('lazada:publish-storefront', ['account' => $this->account->id, '--visible' => true])->assertSuccessful();
        $this->artisan('lazada:pause-giveaways', ['--undo' => true])->expectsOutputToContain('จะคืน ในร้าน 1 ชิ้น · ในแคตตาล็อก 1 ชิ้น')->assertSuccessful();
        $this->assertSame($paused, $state());

        $this->artisan('lazada:pause-giveaways', ['--undo' => true, '--apply' => true])->assertSuccessful();
        $this->assertSame($before, $state(), 'คืนเฉพาะชิ้นที่คำสั่งนี้พัก ชิ้นที่แอดมินซ่อนเองต้องซ่อนต่อ');

        $this->artisan('lazada:pause-giveaways', ['--undo' => true, '--apply' => true])->expectsOutputToContain('คืนแล้ว ในร้าน 0 ชิ้น')->assertSuccessful();
    }
}
