<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ร้านของผู้ใช้ (2026-11-19): พักร้าน · เวลาเปิด-ปิด · รายชื่อร้านทั้งหมดให้ผู้ซื้อหาเจอ
 */
class StoreOpeningHoursTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();

        $this->setGpRate(10);
        Setting::set('rider.max_distance_km', '15', 'float', 'rider');
    }

    public function test_paused_store_blocks_checkout_with_thai_reason_and_charges_nothing(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id])->assertOk();

        $store->forceFill(['accepting_orders' => false, 'closed_message' => 'พักร้าน 3 วัน'])->save();

        $this->postJson('/api/v1/cart/checkout', ['address_id' => $address->id, 'payment_method' => 'wallet'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'STORE_CLOSED')
            ->assertJsonFragment(['message' => "ร้าน {$store->store_name}: พักร้าน 3 วัน"]);

        $this->assertSame(0, Order::where('user_id', $buyer->id)->count());
        $this->assertEquals(1000.0, $this->walletBalance($buyer));
    }

    public function test_store_outside_opening_hours_is_closed_and_reopens_on_time(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $this->makeProduct($seller, $store, ['price' => 100]);
        $store->forceFill(['opening_hours' => array_fill_keys(
            ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'],
            ['open' => true, 'from' => '08:00', 'to' => '20:00']
        )])->save();

        Sanctum::actingAs($this->makeBuyer(0));

        // 22:00 เวลาไทย
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-19 22:00:00', 'Asia/Bangkok'));
        $this->getJson("/api/v1/mobile/stores/{$store->id}")->assertOk()
            ->assertJsonPath('data.is_open', false)
            ->assertJsonPath('data.closed_reason', 'ร้านปิดอยู่ เปิดอีกครั้ง พรุ่งนี้ 08:00 น.');

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-20 09:00:00', 'Asia/Bangkok'));
        $this->getJson("/api/v1/mobile/stores/{$store->id}")->assertOk()->assertJsonPath('data.is_open', true);
    }

    public function test_all_stores_lists_new_unverified_store_and_searches_by_name(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $store->forceFill(['store_name' => 'ร้านป้าแดงข้าวมันไก่', 'is_verified' => false])->save();
        $this->makeProduct($seller, $store, ['price' => 50]);

        // ร้านไม่มีสินค้า → ไม่แสดง
        [, $empty] = $this->makeSellerWithStore();
        $empty->forceFill(['store_name' => 'ร้านว่างเปล่า'])->save();

        Sanctum::actingAs($this->makeBuyer(0));
        $ids = collect($this->getJson('/api/v1/mobile/stores')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains((string) $store->id, $ids);
        $this->assertNotContains((string) $empty->id, $ids);

        $this->getJson('/api/v1/mobile/stores?search='.urlencode('ป้าแดง'))->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'ร้านป้าแดงข้าวมันไก่');
    }

    public function test_seller_can_pause_store_and_set_hours_from_app(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        // ผู้ขายที่ผ่าน KYC แล้ว (เหมือน SellerStoreApiTest::readySeller)
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        Sanctum::actingAs($seller->fresh());

        $this->putJson('/api/v1/seller/store', [
            'accepting_orders' => false,
            'closed_message' => '  ไปต่างจังหวัด  ',
            'opening_hours' => ['mon' => ['open' => true, 'from' => '09:00', 'to' => '18:00']],
        ])->assertOk()
            ->assertJsonPath('data.accepting_orders', false)
            ->assertJsonPath('data.closed_message', 'ไปต่างจังหวัด')
            ->assertJsonPath('data.opening_hours.mon.from', '09:00')
            ->assertJsonPath('data.opening_hours.tue.open', false)
            ->assertJsonPath('data.order_block_reason', 'ไปต่างจังหวัด');

        $this->putJson('/api/v1/seller/store', ['opening_hours' => ['mon' => ['open' => true, 'from' => '9 โมง']]])
            ->assertStatus(422);

        $this->putJson('/api/v1/seller/store', ['accepting_orders' => true, 'opening_hours' => null])->assertOk()
            ->assertJsonPath('data.opening_hours', null)
            ->assertJsonPath('data.order_block_reason', null);
    }
}
