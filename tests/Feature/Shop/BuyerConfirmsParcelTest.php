<?php

namespace Tests\Feature\Shop;

use App\Models\GpSplitPayout;
use App\Models\Order;
use App\Models\PayoutSetting;
use App\Models\PlatformWallet;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpSplitService;
use App\Services\SellerPayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 📦 (2026-12-22) พัสดุที่ร้านไม่เคยกด "ส่งถึง": ผู้ซื้อยืนยันรับเองได้ และส่วนแบ่ง GP ออกพร้อมเงินร้าน
 */
class BuyerConfirmsParcelTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
        $this->setGpRate(0);
        foreach ([GpSplitService::KEY_PLATFORM_PERCENT => 100, GpSplitService::KEY_CEO_PERCENT => 0, GpSplitService::KEY_KEYMEN_PERCENT => 0, GpSplitService::KEY_MANAGEMENT_PERCENT => 0] as $key => $percent) {
            Setting::set($key, (string) $percent, 'float', 'gp_split');
        }
        Setting::set(GpSplitService::KEY_ENABLED, '1', 'boolean', 'gp_split');
        PayoutSetting::getSellerSetting()->update(['holding_days' => 7]);
        $this->buyer = $this->makeBuyer(0);
    }

    private function order(array $overrides = [], array $product = []): Order
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $item = $this->makeProduct($seller, $store, $product);

        return Order::withoutEvents(fn () => $this->makeOrder(
            $this->buyer,
            [['product' => $item, 'qty' => 1]],
            $overrides + ['order_number' => 'BCP-'.uniqid(), 'status' => 'shipped', 'payment_status' => 'paid', 'paid_at' => now(), 'shipped_at' => now()]
        ));
    }

    /** GP 30 บาทเข้ากองกลางตอนจ่ายเงิน */
    private function withGp(Order $order): Order
    {
        PlatformWallet::getFeeWallet()->addFunds(30.0, 'order_fee', 'Order', (int) $order->id);

        return $order;
    }

    private function split(Order $order): float
    {
        return round((float) GpSplitPayout::where('order_id', $order->id)->sum('amount'), 2);
    }

    public function test_buyer_can_confirm_a_shipped_parcel_in_the_app_and_on_the_web(): void
    {
        Sanctum::actingAs($this->buyer);
        $order = $this->order();
        $this->getJson('/api/v1/orders/'.$order->id)->assertOk()->assertJsonPath('data.can_confirm_received', true);
        $this->postJson('/api/v1/orders/'.$order->id.'/confirm-received')->assertOk();
        $this->assertSame('completed', $order->fresh()->status);
        $deliveredAt = $order->fresh()->delivered_at;
        $this->assertNotNull($deliveredAt, 'วันพักเงินร้านนับจากตอนนี้');
        $this->assertSame(1, $this->receivedNotices($order), 'ร้านต้องรู้ว่าลูกค้าได้ของแล้ว');
        // กดซ้ำ = ตอบสำเร็จเหมือนเดิม ไม่ขยับวันส่งถึง
        $this->travel(1)->days();
        $this->postJson('/api/v1/orders/'.$order->id.'/confirm-received')->assertOk();
        $this->assertTrue($deliveredAt->equalTo($order->fresh()->delivered_at));
        $this->assertSame(1, $this->receivedNotices($order), 'กดซ้ำไม่แจ้งซ้ำ');

        $web = $this->order();
        $this->actingAs($this->buyer)->get(route('orders.show', $web->id))->assertOk()->assertSee(route('orders.confirm-received', $web->id));
        $this->post(route('orders.confirm-received', $web->id))->assertRedirect();
        $this->assertSame('completed', $web->fresh()->status);
        $this->assertSame(1, $this->receivedNotices($web));
    }

    /** จำนวนแจ้งเตือน "ลูกค้าได้รับของแล้ว" ที่ร้านของออเดอร์นี้ได้รับ */
    private function receivedNotices(Order $order): int
    {
        return \App\Models\Notification::whereIn('user_id', $order->sellerIds())
            ->where('type', 'shop_order')
            ->where('data->event', 'buyer_received')
            ->where('data->order_id', $order->id)
            ->count();
    }

    public function test_orders_with_their_own_handover_or_no_money_cannot_be_confirmed_this_way(): void
    {
        Sanctum::actingAs($this->buyer);
        $cases = [
            'ไรเดอร์' => ['delivery_method' => 'rider'],
            'รับที่ร้าน' => ['delivery_method' => 'pickup'],
            'พักเงินรอส่งมอบ' => ['settlement_deferred' => true],
            'ยังไม่จ่าย' => ['payment_status' => 'pending', 'paid_at' => null],
            'ยังไม่ส่ง' => ['status' => 'processing', 'shipped_at' => null],
        ];
        foreach ($cases as $name => $overrides) {
            $order = $this->order($overrides);
            $this->postJson('/api/v1/orders/'.$order->id.'/confirm-received')->assertStatus(409);
            $this->actingAs($this->buyer)->post(route('orders.confirm-received', $order->id))->assertNotFound();
            $this->assertNotSame('completed', $order->fresh()->status, $name);
        }

        // คนอื่นยืนยันแทนไม่ได้
        $order = $this->order();
        Sanctum::actingAs($this->makeBuyer(0));
        $this->postJson('/api/v1/orders/'.$order->id.'/confirm-received')->assertNotFound();
        $this->assertSame('shipped', $order->fresh()->status);
    }

    /** ออเดอร์เก่าที่รวมหลายร้านในใบเดียว: ร้านหนึ่งส่งแล้วแต่อีกร้านยังไม่ส่ง */
    public function test_an_old_mixed_order_waits_until_every_store_has_shipped(): void
    {
        $order = $this->order();
        [$sellerB, $storeB] = $this->makeSellerWithStore();
        $b = $this->makeProduct($sellerB, $storeB);
        $order->items()->update(['status' => 'shipped']);
        $waiting = $order->items()->firstOrFail()->replicate()->fill(['product_id' => $b->id, 'seller_id' => $sellerB->id]);
        $waiting->forceFill(['status' => 'processing'])->save();

        Sanctum::actingAs($this->buyer);
        $this->getJson('/api/v1/orders/'.$order->id)->assertOk()->assertJsonPath('data.can_confirm_received', false);
        $this->postJson('/api/v1/orders/'.$order->id.'/confirm-received')->assertStatus(409);
        $this->assertSame('shipped', $order->fresh()->status);

        $waiting->forceFill(['status' => 'shipped'])->save();
        $this->postJson('/api/v1/orders/'.$order->id.'/confirm-received')->assertOk();
        $this->assertSame('completed', $order->fresh()->status);
    }

    /** แอดมินตั้งเวลาปล่อยเงินได้ถึง 60 วัน — ช่วงค้นหาของ GP ต้องยาวตาม */
    public function test_gp_is_still_split_when_the_auto_release_is_set_to_the_maximum(): void
    {
        Setting::set(SellerPayoutService::SETTING_SHIPPED_AUTO_RELEASE_DAYS, '60', 'integer', 'money');
        $order = $this->withGp($this->order());

        $this->travel(66)->days();
        $this->assertSame(0, app(GpSplitService::class)->processPending());

        $this->travel(2)->days();
        $this->assertTrue(app(SellerPayoutService::class)->isOrderReleasable($order->fresh()));
        $this->assertSame(1, app(GpSplitService::class)->processPending(30), 'เรียกด้วยช่วงสั้นก็ต้องเจอ');
        $this->assertSame(30.0, $this->split($order));
    }

    public function test_gp_of_a_parcel_never_marked_delivered_is_split_with_the_seller_money(): void
    {
        $order = $this->withGp($this->order());
        $payouts = app(SellerPayoutService::class);

        $this->travel($payouts->holdingDays() + $payouts->shippedAutoReleaseDays() - 1)->days();
        $this->assertFalse($payouts->isOrderReleasable($order->fresh()));
        $this->assertSame(0, app(GpSplitService::class)->processPending());

        $this->travel(2)->days();
        $this->assertTrue($payouts->isOrderReleasable($order->fresh()));
        $this->assertSame(1, app(GpSplitService::class)->processPending());
        $this->assertSame(30.0, $this->split($order));
        $this->assertSame(0, app(GpSplitService::class)->processPending(), 'แบ่งครั้งเดียว');
    }

    public function test_gp_of_a_digital_only_order_is_split_but_a_physical_unshipped_one_is_not(): void
    {
        $digital = $this->withGp($this->order(['status' => 'processing', 'shipped_at' => null], ['is_virtual' => true]));
        $physical = $this->withGp($this->order(['status' => 'processing', 'shipped_at' => null]));

        $this->travel(8)->days();
        app(GpSplitService::class)->processPending();

        $this->assertSame(30.0, $this->split($digital));
        $this->assertSame(0.0, $this->split($physical));
        $this->assertSame('not_completed', app(GpSplitService::class)->splitOrder($physical->fresh())['reason']);
    }

    public function test_gp_of_a_parcel_delivered_long_after_payment_is_still_split(): void
    {
        $order = $this->withGp($this->order());

        $this->travel(70)->days();
        Order::whereKey($order->id)->update(['status' => 'delivered', 'delivered_at' => now()]);
        $this->travel(8)->days();

        $this->assertSame(1, app(GpSplitService::class)->processPending());
        $this->assertSame(30.0, $this->split($order));
    }
}
