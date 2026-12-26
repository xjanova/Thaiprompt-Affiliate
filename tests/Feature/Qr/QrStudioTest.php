<?php

namespace Tests\Feature\Qr;

use App\Models\FreshMarketCategory;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Product;
use App\Models\QrBarcode;
use App\Models\QrBarcodeScan;
use App\Models\User;
use App\Models\VendorStore;
use App\Support\PendingReferral;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * สตูดิโอ QR: สร้าง เก็บเข้าคลัง ลิงก์จากสินค้าในร้าน ลิงก์ติดตาม และสิทธิ์ของเจ้าของ
 */
#[Group('qr')]
class QrStudioTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    private User $seller;

    private VendorStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake();
        Cache::flush();
        [$this->seller, $this->store] = $this->makeSellerWithStore();
    }

    private function product(array $extra = []): Product
    {
        return $this->makeProduct($this->seller, $this->store, $extra + ['name' => 'กล้วยตาก', 'price' => 120.5]);
    }

    private function listing(User $owner, array $extra = []): FreshMarketListing
    {
        $shop = FreshMarketSeller::create([
            'user_id' => $owner->id, 'shop_name' => 'แผงป้าแดง', 'phone' => '0812345678', 'address' => '99', 'province' => 'กรุงเทพมหานคร',
            'latitude' => 13.72, 'longitude' => 100.52, 'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
        $category = FreshMarketCategory::create(['name' => 'ผัก', 'slug' => 'veg-'.Str::lower(Str::random(5)), 'icon' => 'x', 'is_active' => true]);

        return FreshMarketListing::create($extra + [
            'seller_id' => $shop->id, 'category_id' => $category->id, 'title' => 'ผักบุ้งจีน', 'description' => 'สด', 'price' => 25, 'unit' => 'กำ',
            'quantity_available' => 0, 'track_stock' => false, 'latitude' => 13.72, 'longitude' => 100.52, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ]);
    }

    private function joinLine(User $user): MlmMember
    {
        $plan = MlmPlan::first() ?? MlmPlan::create(['name' => 'Test', 'name_th' => 'ทดสอบ', 'slug' => 'qr-plan', 'type' => 'unilevel', 'is_active' => true, 'is_default' => true]);

        return MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'TM'.strtoupper(Str::random(7)),
            'unilevel_level' => 0, 'unilevel_path' => '', 'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);
    }

    /** เก็บ QR ผ่านหน้าเว็บจริง แล้วคืนแถวจากฐานข้อมูล */
    private function saveCode(array $data, ?User $user = null): QrBarcode
    {
        $id = $this->actingAs($user ?? $this->seller)->postJson(route('qr-barcode.store'), $data + ['type' => 'qrcode', 'format' => 'url'])
            ->assertOk()->assertJson(['success' => true])->json('data.id');

        return QrBarcode::findOrFail($id);
    }

    private function scan(QrBarcode $code, string $agent = self::PHONE)
    {
        return $this->withHeader('User-Agent', $agent)->get('/q/'.$code->short_url);
    }

    // ------------------------------------------------------------------ หน้าเว็บ

    public function test_guest_can_open_the_studio_and_scanner_but_not_the_library(): void
    {
        $this->get(route('qr-barcode.index'))->assertOk()->assertSee('qr-studio.js', false)->assertSee('"loggedIn":false', false);
        $this->get(route('qr-barcode.scanner'))->assertOk()->assertSee('qr-scan.js', false)->assertDontSee('@latest', false);

        $this->get(route('qr-barcode.library'))->assertRedirect(route('login'));
        $this->getJson(route('qr-barcode.products', ['source' => 'product']))->assertUnauthorized();
        $this->postJson(route('qr-barcode.store'), ['type' => 'qrcode', 'format' => 'text', 'content' => 'x'])->assertUnauthorized();
    }

    public function test_member_pages_open_and_are_never_cached(): void
    {
        $product = $this->product();
        $code = $this->saveCode(['format' => 'product', 'source_type' => 'product', 'source_id' => $product->id, 'title' => 'ป้ายกล้วยตาก', 'is_dynamic' => true]);

        foreach ([route('qr-barcode.index', ['source' => 'product', 'id' => $product->id]), route('qr-barcode.library'), route('qr-barcode.show', $code->id)] as $url) {
            $response = $this->actingAs($this->seller)->get($url)->assertOk();
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $url);
        }
        $this->get(route('qr-barcode.library'))->assertSee('ป้ายกล้วยตาก');
        // กลับมาจากหน้าล็อกอินที่กดจากหน้าสร้าง
        $this->get(route('qr-barcode.library', ['to' => 'studio']))->assertRedirect(route('qr-barcode.index'));
    }

    // ------------------------------------------------------------------ สินค้าในร้าน

    public function test_product_list_shows_only_my_products(): void
    {
        $mine = $this->product();
        $this->product(['name' => 'ตัวเลือกสีแดง', 'parent_product_id' => $mine->id]);
        [$other, $otherStore] = $this->makeSellerWithStore();
        $this->makeProduct($other, $otherStore, ['name' => 'ของร้านอื่น']);

        $items = $this->actingAs($this->seller)->getJson(route('qr-barcode.products', ['source' => 'product']))->assertOk()->json('items');

        $this->assertSame([$mine->id], array_column($items, 'id'));
        $this->assertSame(route('shop.show', $mine->slug ?: $mine->id), $items[0]['url']);
        $this->assertEquals(120.5, $items[0]['price']);
        $this->assertTrue($items[0]['live']);
        // เครื่องหมาย % ต้องเป็นตัวอักษร ไม่ใช่ตัวแทนทุกคำ
        $this->assertSame([], $this->getJson(route('qr-barcode.products', ['source' => 'product', 'q' => '%']))->json('items'));
    }

    public function test_fresh_market_sign_shows_the_price_buyers_really_see(): void
    {
        $listing = $this->listing($this->seller);
        FreshMarketListing::withoutEvents(fn () => $listing->forceFill(['price' => 27.5, 'store_price' => 25])->save());

        $item = $this->actingAs($this->seller)->getJson(route('qr-barcode.products', ['source' => 'listing']))->assertOk()->json('items.0');

        $this->assertEquals(27.5, $item['price']);
        $this->assertSame(route('taladsod.listing', $listing->fresh()->slug), $item['url']);
    }

    public function test_cannot_make_a_code_from_another_shops_product(): void
    {
        [$other, $otherStore] = $this->makeSellerWithStore();
        $foreign = $this->makeProduct($other, $otherStore);

        $this->actingAs($this->seller)->postJson(route('qr-barcode.store'), [
            'type' => 'qrcode', 'format' => 'product', 'source_type' => 'product', 'source_id' => $foreign->id, 'content' => 'https://evil.test',
        ])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->postJson(route('qr-barcode.batch-generate'), ['items' => [['type' => 'product', 'id' => $foreign->id]]])->assertUnprocessable();

        $this->assertSame(0, QrBarcode::count());
    }

    public function test_product_link_is_built_by_the_server_not_taken_from_the_browser(): void
    {
        $product = $this->product();
        $code = $this->saveCode(['format' => 'product', 'source_type' => 'product', 'source_id' => $product->id, 'content' => 'https://evil.test/x']);

        $this->assertSame(route('shop.show', $product->slug ?: $product->id), $code->content);
    }

    public function test_batch_reuses_the_tracked_link_a_product_already_has(): void
    {
        [$a, $b] = [$this->product(), $this->product(['name' => 'มะม่วงกวน'])];
        $payload = ['items' => [['type' => 'product', 'id' => $a->id], ['type' => 'product', 'id' => $b->id]], 'settings' => ['card' => ['layout' => 'tag']]];

        $first = $this->actingAs($this->seller)->postJson(route('qr-barcode.batch-generate'), $payload)->assertOk()->json('data');
        $again = $this->postJson(route('qr-barcode.batch-generate'), $payload)->assertOk()->json('data');

        $this->assertCount(2, $first);
        $this->assertSame(array_column($first, 'encoded'), array_column($again, 'encoded'));
        $this->assertSame(2, QrBarcode::count());
        $this->assertStringContainsString('/q/', $first[0]['encoded']);
    }

    // ------------------------------------------------------------------ เนื้อหา

    /** @return array<string, array{0: string, 1: string}> */
    public static function badContent(): array
    {
        return [
            'javascript' => ['url', 'javascript:alert(1)'],
            'data' => ['url', 'data:text/html,<b>x</b>'],
            'ปลอมชื่อเว็บด้วย @' => ['url', 'https://bank.co.th@evil.test/'],
            'มีช่องว่าง' => ['url', 'https://example.com/a b'],
            'ไม่มีจุด' => ['url', 'https://example'],
            'เบอร์ผิดแบบ' => ['phone', 'tel:abc'],
            'WiFi ผิดแบบ' => ['wifi', 'ชื่อร้าน'],
            'ว่าง' => ['text', '   '],
        ];
    }

    #[DataProvider('badContent')]
    public function test_unsafe_or_broken_content_is_refused(string $format, string $content): void
    {
        $this->actingAs($this->seller)->postJson(route('qr-barcode.store'), ['type' => 'qrcode', 'format' => $format, 'content' => $content])->assertUnprocessable();
        $this->assertSame(0, QrBarcode::count());
    }

    public function test_good_content_is_kept_and_only_links_can_be_tracked(): void
    {
        $this->assertSame('https://example.com/%E0%B8%A3%E0%B9%89%E0%B8%B2%E0%B8%99', $this->saveCode(['content' => 'example.com/ร้าน'])->content);
        $wifi = $this->saveCode(['format' => 'wifi', 'content' => 'WIFI:T:WPA;S:cafe;P:12345678;;', 'is_dynamic' => true]);

        $this->assertFalse($wifi->is_dynamic);
        $this->assertSame($wifi->content, $wifi->encoded);
        $this->assertSame('8850123456789', $this->saveCode(['type' => 'barcode', 'format' => 'EAN13', 'content' => '8850123456789'])->content);
        $this->postJson(route('qr-barcode.store'), ['type' => 'barcode', 'format' => 'EAN13', 'content' => '12'])->assertUnprocessable();
    }

    public function test_style_settings_keep_only_known_values(): void
    {
        $code = $this->saveCode(['content' => 'https://example.com', 'settings' => [
            'style' => ['body' => 'dots', 'c1' => 'red;background:url(x)', 'c2' => '#AABBCC', 'logoSize' => 999, 'logoData' => 'https://evil.test/x.png', 'hack' => '<script>'],
            'card' => ['layout' => 'nope', 'poster' => '../../etc', 'cta' => str_repeat('ก', 90)],
        ]]);

        $style = $code->settings['style'];
        $this->assertSame('dots', $style['body']);
        $this->assertSame('#0d1b3d', $style['c1']);
        $this->assertSame('#aabbcc', $style['c2']);
        $this->assertLessThanOrEqual(28, $style['logoSize']);
        $this->assertEmpty($style['logoData']);
        $this->assertArrayNotHasKey('hack', $style);
        $this->assertSame('qr', $code->settings['card']['layout']);
        $this->assertSame('royal', $code->settings['card']['poster']);
        $this->assertLessThanOrEqual(40, mb_strlen($code->settings['card']['cta']));
    }

    public function test_library_has_a_limit(): void
    {
        config(['qr_studio.max_saved' => 1]);
        $this->saveCode(['content' => 'https://example.com']);
        $this->postJson(route('qr-barcode.store'), ['type' => 'qrcode', 'format' => 'url', 'content' => 'https://example.org'])->assertUnprocessable();
    }

    // ------------------------------------------------------------------ ลิงก์ติดตาม

    public function test_product_link_follows_the_product_and_counts_scans(): void
    {
        $product = $this->product();
        $code = $this->saveCode(['format' => 'product', 'source_type' => 'product', 'source_id' => $product->id, 'is_dynamic' => true]);
        $this->app['auth']->forgetGuards();

        $this->scan($code)->assertRedirect(route('shop.show', $product->slug ?: $product->id))->assertHeader('Cache-Control', 'no-store, private');
        $this->scan($code)->assertRedirect(); // โหลดซ้ำทันทีไม่นับเพิ่ม
        $this->assertSame(1, $code->fresh()->scan_count);

        $scan = QrBarcodeScan::sole();
        $this->assertSame('mobile', $scan->device_type);
        $this->assertStringNotContainsString('127.0.0.1', (string) $scan->ip_address);
        $this->assertNull($scan->user_agent);

        // บอทดึงพรีวิวลิงก์ไม่ใช่คนสแกน
        $this->scan($code, 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)')->assertRedirect();
        $this->assertSame(1, $code->fresh()->scan_count);
        // ลิงก์แบบเดิมยังใช้ได้
        $this->withHeader('User-Agent', self::PHONE)->get('/qr-barcode/r/'.$code->short_url)->assertRedirect(route('shop.show', $product->slug ?: $product->id));
    }

    public function test_closed_product_sends_customers_to_the_shop_instead_of_an_error(): void
    {
        $product = $this->product();
        $code = $this->saveCode(['format' => 'product', 'source_type' => 'product', 'source_id' => $product->id, 'is_dynamic' => true]);
        $product->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();

        $this->scan($code)->assertStatus(410)->assertSee(route('store.show', $this->store->store_slug), false);
        $this->assertSame(0, $code->fresh()->scan_count);
    }

    public function test_unknown_website_is_shown_before_leaving(): void
    {
        $outside = $this->saveCode(['content' => 'https://somewhere-else.example/menu', 'is_dynamic' => true]);
        $line = $this->saveCode(['format' => 'line', 'content' => 'https://lin.ee/abc', 'is_dynamic' => true]);
        $this->app['auth']->forgetGuards();

        $this->scan($outside)->assertOk()->assertSee('somewhere-else.example')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->scan($line)->assertRedirect('https://lin.ee/abc');
    }

    public function test_owner_can_change_the_destination_and_close_the_link(): void
    {
        $code = $this->saveCode(['format' => 'product', 'source_type' => 'product', 'source_id' => $this->product()->id, 'is_dynamic' => true]);
        $short = $code->short_url;

        $this->putJson(route('qr-barcode.update', $code->id), ['content' => 'https://lin.ee/new', 'format' => 'url', 'source_type' => null])->assertOk();
        $this->assertSame($short, $code->fresh()->short_url);
        $this->assertNull($code->fresh()->source_type);
        $this->scan($code)->assertRedirect('https://lin.ee/new');

        $this->putJson(route('qr-barcode.update', $code->id), ['is_active' => false])->assertOk();
        $this->scan($code)->assertStatus(410);
        $this->get('/q/zzzzzzzz')->assertNotFound();
    }

    public function test_plain_code_cannot_change_its_content(): void
    {
        $code = $this->saveCode(['content' => 'https://example.com']);
        $this->putJson(route('qr-barcode.update', $code->id), ['content' => 'https://example.org'])->assertUnprocessable();
        $this->putJson(route('qr-barcode.update', $code->id), ['title' => 'ชื่อใหม่'])->assertOk();
        $this->assertSame(['https://example.com', 'ชื่อใหม่'], [$code->fresh()->content, $code->fresh()->title]);
    }

    public function test_link_of_a_suspended_owner_stops_working(): void
    {
        $code = $this->saveCode(['content' => 'https://lin.ee/abc', 'format' => 'line', 'is_dynamic' => true]);
        $this->mock(\App\Services\Qr\QrSourceService::class);
        $owner = \Mockery::mock($this->seller)->makePartial();
        $owner->shouldReceive('isSuspended')->andReturn(true);
        $code->setRelation('user', $owner);

        $this->assertSame('closed', app(\App\Services\Qr\QrStudioService::class)->destination($code)['state']);
    }

    // ------------------------------------------------------------------ สายงาน

    public function test_scan_joins_the_owners_line_only_when_nobody_invited_first(): void
    {
        $product = $this->product();
        $payload = ['format' => 'product', 'source_type' => 'product', 'source_id' => $product->id, 'is_dynamic' => true, 'with_referral' => true];

        // ยังไม่อยู่ในสายงาน เปิดสวิตช์ไม่ได้
        $this->assertFalse($this->saveCode($payload)->with_referral);

        $member = $this->joinLine($this->seller);
        $code = $this->saveCode($payload);
        $this->assertTrue($code->with_referral);

        // เจ้าของหรือคนที่ล็อกอินอยู่แล้วสแกนเอง ไม่ต้องจำ
        $this->scan($code)->assertRedirect();
        $this->assertNull(session(PendingReferral::SESSION_KEY));

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->scan($code)->assertRedirect()->assertSessionHas(PendingReferral::SESSION_KEY.'.code', $member->member_code);

        // มีรหัสของคนชวนก่อนหน้าค้างอยู่ → ไม่ทับ
        $this->withSession([PendingReferral::SESSION_KEY => ['code' => 'TMFIRST01', 'at' => now()->timestamp]]);
        $this->scan($code)->assertRedirect()->assertSessionHas(PendingReferral::SESSION_KEY.'.code', 'TMFIRST01');
    }

    // ------------------------------------------------------------------ สิทธิ์

    public function test_other_members_cannot_see_change_or_delete_my_code(): void
    {
        $code = $this->saveCode(['content' => 'https://example.com', 'title' => 'ป้ายลับเฉพาะร้าน']);
        $stranger = User::factory()->create(['role' => 'user']);
        $this->actingAs($stranger);

        $this->get(route('qr-barcode.show', $code->id))->assertNotFound();
        $this->putJson(route('qr-barcode.update', $code->id), ['title' => 'แย่ง'])->assertNotFound();
        $this->postJson(route('qr-barcode.favorite', $code->id))->assertNotFound();
        $this->deleteJson(route('qr-barcode.destroy', $code->id))->assertNotFound();
        $this->get(route('qr-barcode.index', ['edit' => $code->id]))->assertOk()->assertSee('"editing":null', false);
        $this->get(route('qr-barcode.library'))->assertOk()->assertDontSee('ป้ายลับเฉพาะร้าน');
        $this->assertSame('ป้ายลับเฉพาะร้าน', $code->fresh()->title);
    }

    public function test_owner_can_star_and_delete(): void
    {
        $code = $this->saveCode(['content' => 'https://lin.ee/abc', 'is_dynamic' => true]);
        $this->postJson(route('qr-barcode.favorite', $code->id))->assertOk()->assertJson(['is_favorite' => true]);
        $this->deleteJson(route('qr-barcode.destroy', $code->id))->assertOk();
        $this->assertSoftDeleted($code);
        $this->get('/q/'.$code->short_url)->assertNotFound();
    }

    // ------------------------------------------------------------------ ทางเข้า

    public function test_shop_pages_link_to_the_studio(): void
    {
        $product = $this->product();
        $this->seller->forceFill(['kyc_status' => 'approved'])->save();
        $this->actingAs($this->seller->fresh())->get(route('seller.products.index'))->assertOk()
            ->assertSee(e(route('qr-barcode.index', ['source' => 'product', 'id' => $product->id])), false);
    }
}
