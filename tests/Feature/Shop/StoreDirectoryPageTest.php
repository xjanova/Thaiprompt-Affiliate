<?php

namespace Tests\Feature\Shop;

use App\Models\FreshMarketCategory;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * หน้า /storefront/stores — แยกตลาดไทยพร้อมกับ e-commerce, หมวด, ร้านแนะนำ, ติดดาว, การเรียง (ต้องใช้ MySQL)
 */
#[Group('shop')]
class StoreDirectoryPageTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake();
        Queue::fake();
    }

    private function market(string $name, array $seller = [], ?int $categoryId = null, bool $withListing = true): FreshMarketSeller
    {
        $shop = new FreshMarketSeller;
        $shop->forceFill(array_merge([
            'user_id' => User::factory()->create()->id,
            'shop_name' => $name,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'subscription_type' => 'free',
        ], $seller))->save();

        if ($withListing) {
            FreshMarketListing::create([
                'seller_id' => $shop->id,
                'category_id' => $categoryId,
                'title' => 'เมนู '.$name,
                'price' => 50,
                'unit' => 'จาน',
                'quantity_available' => 0,
                'track_stock' => false,
                'status' => 'active',
                'is_available' => true,
                'created_via' => 'web',
            ]);
        }

        return $shop;
    }

    private function ecommerce(string $name, array $store = []): VendorStore
    {
        [$seller, $row] = $this->makeSellerWithStore(array_merge(['store_name' => $name], $store));
        $this->makeProduct($seller, $row);

        return $row;
    }

    /** ชื่อร้านในหน้า ตามลำดับ */
    private function names(array $query, string $type): array
    {
        return $this->get(route('storefront.stores', $query))->assertOk()
            ->viewData('sections')[$type]['shops']->getCollection()
            ->map(fn ($s) => $s->shop_name ?? $s->store_name)->all();
    }

    public function test_both_kinds_are_shown_in_separate_sections_and_type_filters(): void
    {
        $this->market('ร้านส้มตำ');
        $this->ecommerce('ร้านเสื้อผ้า');

        $this->get(route('storefront.stores'))->assertOk()
            ->assertSeeInOrder(['id="st-h-market"', 'ร้านส้มตำ', 'id="st-h-ecommerce"', 'ร้านเสื้อผ้า'], false);

        $this->get(route('storefront.stores', ['type' => 'market']))->assertOk()
            ->assertSee('ร้านส้มตำ')->assertDontSee('ร้านเสื้อผ้า');
        $this->get(route('storefront.stores', ['type' => 'ecommerce']))->assertOk()
            ->assertSee('ร้านเสื้อผ้า')->assertDontSee('ร้านส้มตำ');
    }

    public function test_empty_ecommerce_store_of_a_market_owner_and_hidden_shops_are_not_listed(): void
    {
        [$owner] = $this->makeSellerWithStore(['store_name' => 'ร้านว่างซ้ำ']);
        $this->market('ร้านตัวจริง', ['user_id' => $owner->id]);
        $this->market('ร้านระงับ', ['is_suspended' => true]);
        $this->market('ร้านรอยืนยัน', ['is_verified' => false]);
        $this->ecommerce('ร้านถูกระงับ', ['status' => 'suspended']);

        $this->assertSame(['ร้านตัวจริง'], $this->names([], 'market'));
        $this->assertSame([], $this->names([], 'ecommerce'));
    }

    public function test_category_filter_includes_children(): void
    {
        $food = FreshMarketCategory::create(['name' => 'หมวดแม่ทดสอบ', 'slug' => 'dir-parent', 'is_active' => true]);
        $child = FreshMarketCategory::create(['name' => 'หมวดลูกทดสอบ', 'slug' => 'dir-child', 'parent_id' => $food->id, 'is_active' => true]);
        $this->market('ร้านในหมวด', [], $child->id);
        $this->market('ร้านนอกหมวด');
        $shirt = $this->ecommerce('ร้านเสื้อ');
        $this->ecommerce('ร้านกล้อง');

        $this->assertSame(['ร้านในหมวด'], $this->names(['type' => 'market', 'category' => 'dir-parent'], 'market'));
        $this->assertSame([], $this->names(['type' => 'market', 'category' => 'no-such'], 'market'));
        $this->assertSame(['ร้านเสื้อ'], $this->names(['type' => 'ecommerce', 'category' => $shirt->products()->first()->category->slug], 'ecommerce'));
        $this->get(route('storefront.stores'))->assertSee('หมวดแม่ทดสอบ');
    }

    public function test_recommended_first_and_recommended_only(): void
    {
        $this->market('ทั่วไป', ['is_open' => false]);
        $this->market('แอดมินเลือก', ['is_open' => false, 'promo_type' => 'pick']);
        $this->market('โฆษณาหมดเวลา', ['is_open' => false, 'promo_type' => 'ad', 'promo_ends_at' => now()->subDay()]);
        $this->market('ยังไม่มีสินค้า', ['is_open' => false, 'promo_type' => 'pick'], null, false);
        $this->ecommerce('อีคอมทั่วไป', ['rating_average' => 5]);
        $this->ecommerce('อีคอมแนะนำ', ['is_featured_home' => true, 'featured_home_order' => 1]);

        $market = $this->names([], 'market');
        $this->assertSame('แอดมินเลือก', $market[0]);
        $this->assertSame('ยังไม่มีสินค้า', end($market));
        $this->assertSame(['แอดมินเลือก', 'ยังไม่มีสินค้า'], $this->names(['featured' => 1], 'market'));
        $this->assertSame(['อีคอมแนะนำ', 'อีคอมทั่วไป'], $this->names([], 'ecommerce'));
        $this->assertSame(['อีคอมทั่วไป', 'อีคอมแนะนำ'], $this->names(['sort_by' => 'rating'], 'ecommerce'));
        $this->assertSame(['อีคอมแนะนำ'], $this->names(['featured' => 1], 'ecommerce'));
    }

    public function test_star_and_starred_filter_for_both_kinds(): void
    {
        $shop = $this->market('ตลาดติดดาว');
        $this->market('ตลาดอื่น');
        $store = $this->ecommerce('อีคอมติดดาว');
        $this->ecommerce('อีคอมอื่น');

        $this->get(route('storefront.stores', ['starred' => 1]))->assertOk()->assertSee('เข้าสู่ระบบเพื่อดูร้านที่ติดดาว');

        $this->actingAs($this->makeBuyer());
        $this->postJson(route('taladsod.shop.follow', $shop->id))->assertOk();
        $this->postJson(route('user.interactions.stores.follow', $store->id))->assertOk()->assertJson(['following' => true]);

        $this->assertSame(['ตลาดติดดาว'], $this->names(['starred' => 1], 'market'));
        $this->assertSame(['อีคอมติดดาว'], $this->names(['starred' => 1], 'ecommerce'));
        $this->get(route('storefront.stores'))->assertSee('data-kind="market" data-on="1"', false);

        $this->deleteJson(route('taladsod.shop.unfollow', $shop->id))->assertOk();
        $this->assertSame([], $this->names(['starred' => 1], 'market'));
    }

    public function test_odd_input_does_not_break_the_page(): void
    {
        $this->market('ร้านหนึ่ง');
        $this->get('/storefront/stores?search[]=a&type[]=x&category[]=y&sort_by=zzz')->assertOk()->assertSee('ร้านหนึ่ง');
        $this->assertSame([], $this->names(['search' => '%'], 'market'));
        foreach (['recommended', 'rating', 'newest', 'products', 'name'] as $sort) {
            $this->assertSame(['ร้านหนึ่ง'], $this->names(['sort_by' => $sort], 'market'));
        }
    }
}
