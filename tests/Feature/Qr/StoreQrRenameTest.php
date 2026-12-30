<?php

namespace Tests\Feature\Qr;

use App\Models\QrBarcode;
use App\Models\VendorStore;
use App\Models\VendorStoreOldSlug;
use App\Services\Seller\SellerStoreSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * QR หน้าร้าน e-commerce จากสตูดิโอ QR ต้องยังเข้าร้านได้หลังร้านแก้ชื่อ (slug เปลี่ยน)
 */
#[Group('qr')]
class StoreQrRenameTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake();
        Cache::flush();
    }

    /** เปลี่ยนชื่อร้านด้วยทางเดียวกับที่แอปใช้ — ได้ slug ใหม่จริง */
    private function rename(VendorStore $store, string $name): VendorStore
    {
        $renamed = app(SellerStoreSettingsService::class)->update($store->owner, $store->fresh(), ['store_name' => $name]);
        $this->assertNotSame($store->store_slug, $renamed->store_slug);

        return $renamed;
    }

    private function saveStoreCode(VendorStore $store, bool $tracked): QrBarcode
    {
        $id = $this->actingAs($store->owner)->postJson(route('qr-barcode.store'), [
            'type' => 'qrcode', 'format' => 'shop', 'source_type' => 'store', 'source_id' => $store->id, 'is_dynamic' => $tracked,
        ])->assertOk()->json('data.id');

        return QrBarcode::findOrFail($id);
    }

    /** QR ที่รุ่นก่อนเก็บไว้: ฝังลิงก์ตาม slug ตรง ๆ */
    private function oldCode(VendorStore $store, string $slug): QrBarcode
    {
        $code = new QrBarcode(['type' => 'qrcode', 'format' => 'shop', 'content' => route('store.show', $slug), 'source_type' => 'store', 'source_id' => $store->id]);
        $code->user_id = $store->user_id;
        $code->save();

        return $code->fresh();
    }

    public function test_studio_store_qr_still_opens_the_shop_after_it_is_renamed(): void
    {
        [$owner, $store] = $this->makeSellerWithStore();

        // สิ่งที่หน้าสตูดิโอส่งให้ตัววาด QR
        $links = app(\App\Services\Qr\QrSourceService::class)->linksFor($owner);
        $this->assertSame(route('qr.shop', $store->id), collect($links)->firstWhere('type', 'store')['url']);

        $printed = $this->saveStoreCode($store, false)->encoded;
        $this->assertSame(route('qr.shop', $store->id), $printed);

        $renamed = $this->rename($store, 'Brand New Name');
        auth()->logout();

        $this->get($printed)->assertRedirect(route('store.show', $renamed->store_slug));
        $this->get(route('store.show', $renamed->store_slug))->assertOk();
    }

    public function test_tracked_store_link_goes_straight_to_the_current_page(): void
    {
        [, $store] = $this->makeSellerWithStore();
        $code = $this->saveStoreCode($store, true);
        $renamed = $this->rename($store, 'Another Name');
        auth()->logout();

        $this->withHeader('User-Agent', self::PHONE)->get('/q/'.$code->short_url)
            ->assertRedirect(route('store.show', $renamed->store_slug));
    }

    public function test_a_code_saved_before_the_fix_is_redrawn_with_the_stable_link(): void
    {
        [$owner, $store] = $this->makeSellerWithStore();
        $code = $this->oldCode($store, $store->store_slug);

        $this->assertSame(route('qr.shop', $store->id), $code->encoded);
        $this->actingAs($owner)->get(route('qr-barcode.show', $code->id))->assertOk()
            ->assertSee(route('qr.shop', $store->id), false);
    }

    public function test_links_printed_with_the_old_name_follow_the_shop(): void
    {
        [$owner, $store] = $this->makeSellerWithStore(['store_slug' => 'ร้านป้าแดง-เก่า']);
        $product = $this->makeProduct($owner, $store);
        $first = route('store.show', 'ร้านป้าแดง-เก่า');
        $second = $this->rename($store, 'Second Name');
        $third = $this->rename($second, 'Third Name');

        $this->get($first)->assertStatus(302)->assertRedirect(route('store.show', $third->store_slug));
        $this->get(route('store.show', $second->store_slug))->assertRedirect(route('store.show', $third->store_slug));
        $this->get(route('vendor.stores.show', $second->store_slug))->assertRedirect(route('store.show', $second->store_slug));
        $this->get($first.'?sort=price_low')->assertRedirect(route('store.show', ['slug' => $third->store_slug, 'sort' => 'price_low']));
        $this->get(route('store.product', ['storeSlug' => 'ร้านป้าแดง-เก่า', 'productSlug' => $product->slug]))
            ->assertRedirect(route('store.product', ['storeSlug' => $third->store_slug, 'productSlug' => $product->slug]));
        $this->get(route('store.show', 'never-existed'))->assertNotFound();

        // เปลี่ยนกลับมาใช้ชื่อเดิม: เปิดได้ตรง ๆ ไม่วนลูป
        $back = $this->rename($third, 'Second Name');
        $this->assertSame($second->store_slug, $back->store_slug);
        $this->get(route('store.show', $back->store_slug))->assertOk();
        $this->get(route('store.show', $third->store_slug))->assertRedirect(route('store.show', $back->store_slug));

        $back->delete();
        $this->get($first)->assertNotFound();
    }

    public function test_another_shop_cannot_take_a_retired_name(): void
    {
        [, $store] = $this->makeSellerWithStore(['store_slug' => 'corner-cafe']);
        $this->rename($store, 'Moved Cafe');

        $this->assertNotSame('corner-cafe', VendorStore::generateUniqueSlug('Corner Cafe'));
        // เจ้าของชื่อเดิมกลับมาใช้ได้
        $this->assertSame('corner-cafe', VendorStore::generateUniqueSlug('Corner Cafe', $store->id));
    }

    public function test_migration_recovers_old_names_from_saved_codes(): void
    {
        [, $store] = $this->makeSellerWithStore(['store_slug' => 'ครัวแม่-เดิม']);
        $code = $this->oldCode($store, 'ครัวแม่-เดิม');
        $code->delete(); // ลบจากคลังแล้วแต่อาจพิมพ์ไปแล้ว
        // ร้านแก้ชื่อไปตั้งแต่ก่อนมีตารางจำชื่อเดิม
        DB::table('vendor_stores')->where('id', $store->id)->update(['store_slug' => 'krua-mae']);
        $this->assertSame(0, VendorStoreOldSlug::count());

        $migration = require database_path('migrations/2026_12_30_150000_create_vendor_store_old_slugs_table.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['ครัวแม่-เดิม'], VendorStoreOldSlug::where('vendor_store_id', $store->id)->pluck('slug')->all());
        $this->get(route('store.show', 'ครัวแม่-เดิม'))->assertRedirect(route('store.show', 'krua-mae'));
    }
}
