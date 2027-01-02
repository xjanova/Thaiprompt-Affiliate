<?php

namespace Tests\Feature;

use App\Models\FreshMarketCategory;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\MenuService;
use App\Support\HiveLink;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Money\MoneyTestCase;

/**
 * 🐝 (2027-01-02) การ์ดสินค้า/ร้านที่แนบในรังไทยพร้อม + ปุ่มเข้ารังบนเว็บหลัก
 *
 * ห้ามหลุด: ของที่ปิดขาย ร้านที่ถูกระงับ ข้อมูลเจ้าของร้าน · ไม่มีลายเซ็น = 404
 */
class HiveCardsTest extends MoneyTestCase
{
    private const SECRET = 'ssssssssssssssssssssssssssssssssssssssss';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hive.url' => 'https://hive.test', 'services.hive.webhook_secret' => self::SECRET, 'app.url' => 'http://localhost']);
    }

    private function ask(array $body, ?string $prefix = 'cards.', ?int $time = null, string $path = 'cards'): TestResponse
    {
        $json = json_encode($body);
        $time = (string) ($time ?? time());

        return $this->call('POST', '/api/hive/'.$path, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TP_TIME' => $time,
            'HTTP_X_TP_SIGNATURE' => hash_hmac('sha256', $prefix.$time.'.'.$json, self::SECRET),
        ], $json);
    }

    private function refs(array $body): array
    {
        return array_column($this->ask($body)->assertOk()->json('cards'), 'ref');
    }

    public function test_only_the_community_server_can_ask(): void
    {
        $this->postJson('/api/hive/cards', ['q' => 'ข้าว'])->assertNotFound();
        $this->ask(['q' => 'ข้าว'], '')->assertNotFound(); // ลายเซ็นของ webhook ลบบัญชีใช้ที่นี่ไม่ได้
        $this->ask(['q' => 'ข้าว'], 'cards.', time() - 900)->assertNotFound();
        $this->ask(['q' => 'ข้าว'])->assertOk()->assertJson(['cards' => []]);

        config(['services.hive.webhook_secret' => '']);
        $this->ask(['q' => 'ข้าว'])->assertNotFound();
    }

    public function test_staff_list_follows_main_site_roles(): void
    {
        [$boss, $admin, $mod, $plain, $gone] = User::factory()->count(5)->create()->all();
        $boss->forceFill(['is_super_admin' => true])->save();
        $admin->forceFill(['role' => 'admin'])->save();
        $mod->forceFill(['role' => 'moderator'])->save();
        $gone->forceFill(['role' => 'admin', 'blocked_at' => now()])->save();

        $this->ask([], 'cards.', null, 'staff')->assertNotFound(); // ลายเซ็นของการ์ดใช้ที่นี่ไม่ได้
        $staff = $this->ask([], 'staff.', null, 'staff')->assertOk()->json('staff');

        $this->assertSame([2, 1, 1], [$staff[$boss->id], $staff[$admin->id], $staff[$mod->id]]);
        $this->assertArrayNotHasKey($plain->id, $staff);
        $this->assertArrayNotHasKey($gone->id, $staff);
    }

    public function test_product_and_store_cards_follow_the_public_page_rules(): void
    {
        $seller = $this->makeSeller(10.0);
        $product = $this->makeProduct($seller, 250);
        $product->forceFill(['name' => 'กระเป๋าสานบ้านนา', 'published_at' => now()->subDay()])->save();
        $store = VendorStore::where('user_id', $seller->id)->firstOrFail();
        $ref = 'product:'.$product->id;

        $card = $this->ask(['url' => route('shop.show', $product->slug ?: $product->id).'?ref=MLM12345'])->assertOk()->json('cards.0');
        $this->assertSame($ref, $card['ref']);
        $this->assertEquals(250, $card['price']);
        $this->assertSame($store->store_name, $card['shop']);
        $this->assertStringNotContainsString('MLM12345', $card['url']);
        $this->assertSame(['ref', 'title', 'image', 'url', 'price', 'price_from', 'shop', 'state'], array_keys($card));

        $this->assertSame(['store:'.$store->id], $this->refs(['url' => route('store.show', $store->store_slug)]));
        $this->assertSame([$ref], $this->refs(['q' => 'กระเป๋าสาน']));
        $this->assertEqualsCanonicalizing([$ref, 'store:'.$store->id], $this->refs(['sub' => (string) $seller->id]));
        $this->assertSame([], $this->refs(['sub' => (string) $this->makeUser('คนอื่น')->id]));

        // ร้านถูกระงับ → หายทั้งร้านและสินค้า ไม่ว่าถามทางไหน
        $store->forceFill(['status' => 'suspended'])->saveQuietly();
        $this->assertSame([], $this->refs(['refs' => [$ref, 'store:'.$store->id]]));
        $this->assertSame([], $this->refs(['url' => route('shop.show', $product->slug ?: $product->id)]));
        $this->assertSame([], $this->refs(['sub' => (string) $seller->id]));
    }

    public function test_fresh_market_cards_hide_closed_listings(): void
    {
        $owner = $this->makeUser('ป้าแจ๋ว');
        $shop = FreshMarketSeller::query()->forceCreate(['user_id' => $owner->id, 'shop_name' => 'ข้าวแกงป้าแจ๋ว', 'phone' => '0811112222',
            'latitude' => 13.7, 'longitude' => 100.5, 'is_active' => true, 'is_verified' => true, 'is_suspended' => false]);
        $category = FreshMarketCategory::query()->first() ?? FreshMarketCategory::query()->forceCreate(['name' => 'อาหาร', 'slug' => 'food-t', 'is_active' => true]);
        $listing = FreshMarketListing::query()->forceCreate(['seller_id' => $shop->id, 'category_id' => $category->id, 'title' => 'แกงส้มชะอมกุ้ง', 'slug' => 'kaeng-som-t',
            'price' => 60, 'unit' => 'ถุง', 'quantity_available' => 5, 'status' => 'active', 'is_available' => true, 'latitude' => 13.7, 'longitude' => 100.5]);

        $response = $this->ask(['q' => 'แกง'])->assertOk();
        $this->assertSame(['fresh:'.$listing->id, 'stall:'.$shop->id], array_column($response->json('cards'), 'ref'));
        $this->assertStringNotContainsString('0811112222', $response->getContent());
        $this->assertSame(['stall:'.$shop->id], $this->refs(['url' => route('taladsod.seller', $shop->id)]));
        $this->assertSame(['fresh:'.$listing->id], $this->refs(['url' => route('taladsod.listing', $listing->slug)]));

        $listing->forceFill(['status' => 'inactive'])->saveQuietly();
        $this->assertSame([], $this->refs(['refs' => ['fresh:'.$listing->id]]));
    }

    public function test_other_links_are_refused(): void
    {
        foreach (['https://evil.test/shop/x', 'http://localhost/admin', 'http://localhost/shop', 'javascript:alert(1)', 'http://localhost/ไม่มีหน้า/นี้', 'ข้อความ'] as $url) {
            $this->assertSame([], $this->refs(['url' => $url]), $url);
        }
        $this->assertSame([], $this->refs(['refs' => ['user:1', 'product:0', "product:1' or 1=1"]]));
    }

    public function test_button_shows_to_super_admins_first_then_to_everyone_once_open(): void
    {
        Cache::forget('hive:open');
        $user = $this->makeUser('สมาชิก');
        $admin = $this->makeUser('แอดมิน');
        $admin->forceFill(['is_super_admin' => true])->save();
        $has = fn ($who) => collect(app(MenuService::class)->getMenuForRole('user', $who))->contains('id', 'hive');

        $this->assertFalse($has($user));
        $this->assertTrue($has($admin->fresh()));
        $this->assertFalse(HiveLink::visibleTo(null));

        $open = true;
        Http::fake(['hive.test/api/status' => function () use (&$open) {
            return $open === null ? Http::response('พัง', 502) : Http::response(['open' => $open]);
        }]);
        $this->artisan('hive:status')->assertSuccessful();
        $this->assertTrue($has($user));
        $this->assertStringContainsString('รังไทยพร้อม', $this->blade('<x-nova.header />')->__toString());

        $open = null; // รังล่มชั่วคราว ปุ่มต้องไม่หาย
        $this->artisan('hive:status')->assertSuccessful();
        $this->assertTrue($has($user));

        $open = false;
        $this->artisan('hive:status')->assertSuccessful();
        $this->assertFalse($has($user));
        $this->assertStringNotContainsString('รังไทยพร้อม', $this->blade('<x-nova.header />')->__toString());

        $this->get('/hive')->assertRedirect('https://hive.test/login?next=/');
    }
}
