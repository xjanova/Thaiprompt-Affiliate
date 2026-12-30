<?php

namespace Tests\Feature\Shop;

use App\Exceptions\ShopException;
use App\Models\EarningsLedger;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Product;
use App\Models\RiderJob;
use App\Models\ServiceBooking;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Services\SellerPayoutService;
use App\Services\ServiceBookingService;
use App\Services\ServiceTrades\BookingIntakePresenter;
use App\Services\Shop\ExpressDeliveryService;
use App\Services\Shop\SellerOrderService;
use App\Services\Shop\ShopCartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 📦 ส่งของด่วน (2026-12-30) — ร้าน e-commerce เรียกคนส่งของแบบงานช่าง ไม่ใช่ไรเดอร์สูตรส่งอาหาร
 *
 * ครอบคลุม: เลือกตอนสั่งซื้อ · เรียก (ล็อก 30 บาท ครั้งเดียว) · ส่งมอบ · ถึงผู้ซื้อ · เงินเข้าร้าน
 *          · ยกเลิก/คืนเงิน · ไม่มีคนรับ · แอปรุ่นเก่าที่ยังส่ง rider · เครื่อง POS ใช้สูตรเดิม
 */
#[Group('shop')]
class ExpressDeliveryTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    private Product $product;

    private User $buyer;

    private ShippingAddress $address;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Notification::fake();
        Cache::flush();
        $this->withoutVite();
        $this->withoutMiddleware([\App\Http\Middleware\RequireTwoFactor::class, \Illuminate\Routing\Middleware\ThrottleRequests::class]);

        $this->setGpRate(10);
        [$this->seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $this->store = $this->endFreeGpMonth($store);
        $this->product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'stock_quantity' => 10]);
        $this->buyer = $this->makeBuyer(1000);
        $this->address = $this->makeAddress($this->buyer);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    private function express(): ExpressDeliveryService
    {
        return app(ExpressDeliveryService::class);
    }

    private function bookings(): ServiceBookingService
    {
        return app(ServiceBookingService::class);
    }

    /** สั่งซื้อจริงผ่าน API แล้วจ่ายด้วยกระเป๋า */
    private function checkout(string $method = 'express'): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($this->buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $this->product->id, 'quantity' => 2])->assertOk();

        return $this->postJson('/api/v1/cart/checkout', [
            'address_id' => $this->address->id,
            'payment_method' => 'wallet',
            'delivery_method' => $method,
        ]);
    }

    private function paidOrder(bool $ready = true): Order
    {
        $this->checkout()->assertSuccessful();
        $order = Order::where('user_id', $this->buyer->id)->latest('id')->firstOrFail();

        return $ready ? $this->sellerDoes($order, 'pickup_ready') : $order;
    }

    private function sellerDoes(Order $order, string $action, array $data = []): Order
    {
        return app(SellerOrderService::class)->perform($order->fresh(), $this->seller, $action, $data)->fresh();
    }

    private function callCourier(Order $order): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($this->buyer);

        return $this->postJson("/api/v1/orders/{$order->id}/courier", ['weight' => 'k5', 'vehicle' => 'motorcycle']);
    }

    private function bookingOf(Order $order): ServiceBooking
    {
        return ServiceBooking::where('order_id', $order->id)->latest('id')->firstOrFail();
    }

    /** เรียกแล้วมีคนรับงาน */
    private function acceptedOrder(): Order
    {
        $order = $this->paidOrder();
        $this->callCourier($order)->assertSuccessful();
        $this->bookings()->acceptBooking($this->bookingOf($order));

        return $order->fresh();
    }

    private function deliveredOrder(): Order
    {
        $order = $this->acceptedOrder();
        $order = $this->sellerDoes($order, 'pickup_complete', ['code' => $order->pickup_code]);
        $this->bookings()->completeService($this->bookingOf($order));

        return $order->fresh();
    }

    private function sellerNet(): float
    {
        // เงินขายของร้าน e-commerce เข้ากระเป๋าร้าน (แยกจากกระเป๋าส่วนตัว)
        return round((float) Wallet::where('user_id', $this->seller->id)->where('type', Wallet::TYPE_SHOP)->value('balance'), 2);
    }

    private function callFeeIncome(): float
    {
        $sum = fn (string $sub) => (float) DB::table('platform_transactions')->where('sub_type', $sub)->sum('amount');

        return $sum('service_call_fee') - $sum('service_call_fee_return');
    }

    // =====================================================
    // เลือกตอนสั่งซื้อ
    // =====================================================

    public function test_checkout_offers_express_with_the_call_fee_and_charges_goods_only(): void
    {
        $this->makeCourier();
        Sanctum::actingAs($this->buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $this->product->id, 'quantity' => 2])->assertOk();

        $cart = $this->getJson('/api/v1/cart?delivery_method=express&address_id='.$this->address->id)->assertOk();
        $cart->assertJsonPath('data.stores.0.express.available', true)
            ->assertJsonPath('data.stores.0.express.call_fee', 30)
            ->assertJsonPath('data.stores.0.rider.available', false)
            ->assertJsonPath('data.summary.shipping_fee', 0)
            ->assertJsonPath('data.summary.grand_total', 200);
        $this->assertStringContainsString('ค่าวิ่งตกลงกับคนส่งเอง', $cart->json('data.stores.0.express.note'));

        $this->postJson('/api/v1/cart/checkout', [
            'address_id' => $this->address->id, 'payment_method' => 'wallet', 'delivery_method' => 'express',
        ])->assertSuccessful();

        $order = Order::where('user_id', $this->buyer->id)->firstOrFail();
        $this->assertSame('express', $order->delivery_method);
        $this->assertSame(200.0, (float) $order->total_amount);
        $this->assertSame(0.0, (float) $order->shipping_fee);
        $this->assertNotEmpty($order->pickup_code);
        $this->assertSame(800.0, $this->walletBalance($this->buyer));
        // ไม่มีงานไรเดอร์ ไม่มีการแบ่งค่ารอบ
        $this->assertSame(0, RiderJob::count());
        $this->assertSame(0, ServiceBooking::count());
    }

    public function test_express_is_refused_with_a_reason_when_it_cannot_work(): void
    {
        // ยังไม่มีคนส่งในย่าน
        $this->checkout()->assertStatus(422)->assertJsonPath('code', ShopException::EXPRESS_NOT_AVAILABLE);
        $this->assertSame(0, Order::count());

        // ร้านปิดสวิตช์
        $this->makeCourier();
        $this->store->update(['rider_delivery_enabled' => false]);
        $this->checkout()->assertStatus(422)->assertJsonPath('code', ShopException::EXPRESS_NOT_AVAILABLE);

        // ที่อยู่ไม่มีหมุด
        $this->store->update(['rider_delivery_enabled' => true]);
        $this->address->update(['latitude' => null, 'longitude' => null]);
        $this->checkout()->assertStatus(422);

        $this->assertSame(0, Order::count());
        $this->assertSame(1000.0, $this->walletBalance($this->buyer));
    }

    public function test_old_app_sending_rider_gets_a_clear_message_and_no_charge(): void
    {
        $this->makeCourier();
        $this->checkout('rider')->assertStatus(422)
            ->assertJsonPath('code', ShopException::RIDER_NOT_AVAILABLE)
            ->assertJsonPath('message', ExpressDeliveryService::RIDER_REPLACED_MESSAGE);

        $this->assertSame(0, Order::count());
        $this->assertSame(1000.0, $this->walletBalance($this->buyer));
        $this->assertSame(10, (int) $this->product->fresh()->stock_quantity);
    }

    public function test_pos_and_ordinary_quotes_differ_only_for_the_counter(): void
    {
        app(ShopCartService::class)->addItem($this->buyer, $this->product->id, 1);
        $opts = ['address_id' => $this->address->id, 'delivery_method' => 'rider'];
        $web = app(ShopCartService::class)->quote($this->buyer, $opts);
        $pos = app(ShopCartService::class)->quote($this->buyer, $opts + ['pos' => true]);

        $this->assertFalse($web['stores'][0]['rider']['available']);
        $this->assertTrue($pos['stores'][0]['rider']['available'], (string) ($pos['stores'][0]['rider']['reason'] ?? ''));
        $this->assertGreaterThan(0, $pos['summary']['shipping_fee']);
    }

    // =====================================================
    // เรียกคนส่ง
    // =====================================================

    public function test_buyer_calls_once_and_the_job_is_filled_in_from_the_order(): void
    {
        $this->makeCourier();
        $order = $this->paidOrder(false);

        // ร้านยังไม่กดของพร้อม → เรียกไม่ได้ ไม่ตัดเงิน
        $this->callCourier($order)->assertStatus(409);
        $this->assertSame(800.0, $this->walletBalance($this->buyer));

        $this->sellerDoes($order, 'pickup_ready');
        $this->callCourier($order)->assertCreated()->assertJsonPath('data.express.stage', 'searching');
        // กดซ้ำ/อีกเครื่อง → งานเดิม ไม่ตัดเพิ่ม
        $this->callCourier($order)->assertOk();

        $this->assertSame(1, ServiceBooking::where('order_id', $order->id)->count());
        $this->assertSame(770.0, $this->walletBalance($this->buyer));
        $this->assertSame(30.0, $this->buyer->wallet->fresh()->heldAmount());

        $booking = $this->bookingOf($order);
        $this->assertSame($this->buyer->id, (int) $booking->user_id);
        $this->assertSame(ExpressDeliveryService::TRADE, $booking->category->slug);
        $this->assertStringContainsString($order->order_number, $booking->customer_notes);
        $this->assertStringContainsString($this->product->name.' x2', $booking->customer_notes);
        $this->assertEqualsWithDelta(self::STORE_LAT, (float) $booking->customer_latitude, 0.0001);
        $this->assertEqualsWithDelta(self::STORE_LAT + 0.01, (float) $booking->intake['destination']['latitude'], 0.0001);
        $this->assertSame(0, RiderJob::count());
    }

    public function test_calling_without_enough_money_creates_nothing(): void
    {
        $this->makeCourier();
        $order = $this->paidOrder();
        $this->buyer->wallet->forceFill(['balance' => 12.5])->save();

        $this->callCourier($order)->assertStatus(422)
            ->assertJsonPath('code', ShopException::INSUFFICIENT_BALANCE)
            ->assertJsonPath('data.shortfall', 17.5);

        $this->assertSame(0, ServiceBooking::count());
        $this->assertSame(12.5, $this->walletBalance($this->buyer));
    }

    public function test_only_the_buyer_of_the_order_can_call(): void
    {
        $this->makeCourier();
        $order = $this->paidOrder();
        Sanctum::actingAs($this->makeBuyer(500));
        $this->postJson("/api/v1/orders/{$order->id}/courier", ['weight' => 'k5', 'vehicle' => 'motorcycle'])->assertNotFound();
        $this->assertSame(0, ServiceBooking::count());
    }

    // =====================================================
    // ส่งมอบ → ถึงผู้ซื้อ → เงินเข้าร้าน
    // =====================================================

    public function test_full_trip_pays_the_shop_only_after_the_buyer_confirms(): void
    {
        $this->makeCourier();
        $order = $this->acceptedOrder();
        $booking = $this->bookingOf($order);
        $this->assertSame(30.0, $this->callFeeIncome());

        // คนส่งเห็นรหัส ร้านไม่เห็น
        $job = app(BookingIntakePresenter::class)->present($booking, BookingIntakePresenter::PROVIDER);
        $this->assertSame($order->pickup_code, $job['order']['code']);
        $this->assertStringNotContainsString((string) $order->pickup_code, json_encode($this->express()->forSeller($order)));

        // ข้ามขั้น: คนส่งกดรับของเองไม่ได้ ต้องให้ร้านยืนยันรหัส
        try {
            $this->bookings()->startService($booking->fresh());
            $this->fail('คนส่งกดรับของเองได้ก่อนร้านยืนยันรหัส');
        } catch (\Exception $e) {
            $this->assertStringContainsString('รหัสรับของ', $e->getMessage());
        }

        $order = $this->sellerDoes($order, 'pickup_complete', ['code' => 'tp-pickup:'.$order->id.':'.$order->pickup_code]);
        $this->assertSame('shipped', $order->status);
        $this->assertSame('in_progress', $booking->fresh()->status);
        $this->assertNull($this->express()->forBuyer($order)['code']);
        $this->assertSame(0.0, $this->sellerNet());

        $this->bookings()->completeService($booking->fresh());
        $order->refresh();
        $this->assertSame('delivered', $order->status);
        app(SellerPayoutService::class)->releaseEligible();
        $this->assertSame(0.0, $this->sellerNet(), 'ร้านได้เงินก่อนผู้ซื้อยืนยัน');

        Sanctum::actingAs($this->buyer);
        // หน้าเว็บ: ปุ่มยืนยันรับของมีปุ่มเดียว และอยู่ในการ์ดส่งของด่วน
        $page = $this->get(route('orders.show', $order))->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, route('orders.confirm-received', $order->id)));
        $this->assertGreaterThan(strpos($page, 'id="courier"'), strpos($page, route('orders.confirm-received', $order->id)));

        $this->postJson("/api/v1/orders/{$order->id}/confirm-received")->assertOk();
        $paid = $this->sellerNet();
        // ได้เท่ากับขายแบบพัสดุ: ค่าสินค้าหลังหัก GP ไม่มีค่าวิ่งหรือค่าเรียกมาหัก
        $this->assertSame(round((float) $order->items()->sum('seller_earning'), 2), $paid);
        $this->assertGreaterThan(0, $paid);

        // จ่ายครั้งเดียว ไม่มีค่าส่งไรเดอร์ปน
        app(SellerPayoutService::class)->releaseEligible();
        $this->assertSame($paid, $this->sellerNet());
        $this->assertSame(0, RiderJob::count());
        $this->assertSame(770.0, $this->walletBalance($this->buyer));
    }

    public function test_shop_is_paid_a_day_after_delivery_when_the_buyer_stays_silent(): void
    {
        $this->makeCourier();
        $order = $this->deliveredOrder();

        $this->travel(23)->hours();
        app(SellerPayoutService::class)->releaseEligible();
        $this->assertSame(0.0, $this->sellerNet());

        // แจ้งปัญหาไว้ → เงินยังค้าง
        $this->travel(2)->hours();
        $case = OrderRefundRequest::create([
            'channel' => 'shop', 'order_id' => $order->id, 'order_number' => $order->order_number,
            'buyer_id' => $this->buyer->id, 'seller_user_id' => $this->seller->id, 'requested_role' => 'buyer', 'requested_by' => $this->buyer->id,
            'reason' => 'ของแตก', 'requested_lines' => [], 'requested_amount' => 200, 'status' => OrderRefundRequest::OPEN_STATUSES[0],
        ]);
        app(SellerPayoutService::class)->releaseEligible();
        $this->assertSame(0.0, $this->sellerNet());

        $case->delete();
        app(SellerPayoutService::class)->releaseEligible();
        $this->assertGreaterThan(0, $this->sellerNet());
    }

    public function test_buyer_collecting_in_person_needs_no_courier_and_gets_the_call_fee_back(): void
    {
        $this->makeCourier();
        $order = $this->paidOrder();
        $this->callCourier($order)->assertSuccessful();

        $order = $this->sellerDoes($order, 'pickup_complete', ['code' => $order->fresh()->pickup_code]);

        $this->assertSame('delivered', $order->status);
        $this->assertSame('cancelled', $this->bookingOf($order)->status);
        $this->assertSame(800.0, $this->walletBalance($this->buyer));
        $this->assertSame(0.0, $this->sellerNet());
    }

    // =====================================================
    // ยกเลิก / คืนเงิน / ไม่มีคนรับ
    // =====================================================

    public function test_nobody_accepts_returns_the_call_fee_and_the_buyer_can_call_again(): void
    {
        $this->makeCourier()->update(['status' => 'offline']);
        $order = $this->paidOrder();
        $this->callCourier($order)->assertCreated();
        $this->travel(45)->minutes();
        $this->bookings()->dispatchPendingBookings(30);

        $this->assertSame('cancelled', $this->bookingOf($order)->status);
        $this->assertSame(800.0, $this->walletBalance($this->buyer));
        $this->assertSame(0.0, $this->callFeeIncome());

        Sanctum::actingAs($this->buyer);
        $state = $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->json('data.express');
        $this->assertTrue($state['nobody_found']);
        $this->assertTrue($state['can_call']);

        $this->callCourier($order)->assertCreated();
        $this->assertSame(770.0, $this->walletBalance($this->buyer));
        $this->assertSame(2, ServiceBooking::where('order_id', $order->id)->count());
    }

    public function test_cancelling_before_anyone_accepts_returns_goods_and_fee(): void
    {
        $this->makeCourier();
        $order = $this->paidOrder();
        $this->callCourier($order)->assertSuccessful();
        $order->fresh()->cancel('เปลี่ยนใจ', null, 'buyer');

        $this->assertSame('cancelled', $this->bookingOf($order)->status);
        $this->assertSame(1000.0, $this->walletBalance($this->buyer));
        $this->assertSame(0.0, $this->callFeeIncome());
    }

    public function test_buyer_cancelling_after_acceptance_loses_only_the_call_fee(): void
    {
        $this->makeCourier();
        $order = $this->acceptedOrder();
        $this->assertStringContainsString('ไม่คืนค่าเรียก 30 บาท', (string) $order->buyerCancelNote());
        $order->cancel('เปลี่ยนใจ', null, 'buyer');

        $this->assertSame('cancelled', $this->bookingOf($order)->status);
        $this->assertSame(970.0, $this->walletBalance($this->buyer));
        $this->assertSame(30.0, $this->callFeeIncome());
    }

    public function test_shop_cancelling_after_acceptance_returns_everything(): void
    {
        $this->makeCourier();
        $order = $this->acceptedOrder();
        $order->cancel('ของหมด', $this->seller->id, 'seller');

        $this->assertSame('cancelled', $this->bookingOf($order)->status);
        $this->assertSame(1000.0, $this->walletBalance($this->buyer));
        $this->assertSame(0.0, $this->callFeeIncome());
        $this->assertSame(0.0, (float) EarningsLedger::where('user_id', $this->seller->id)->where('status', 'pending')->sum('net_amount'));
    }

    public function test_courier_giving_the_job_back_changes_the_code(): void
    {
        $first = $this->makeCourier();
        $order = $this->acceptedOrder();
        $old = (string) $order->pickup_code;
        $this->bookings()->withdrawBooking($this->bookingOf($order), 'รถเสีย', $first->id);

        $order->refresh();
        $this->assertNotSame($old, (string) $order->pickup_code);
        $this->assertSame(770.0, $this->walletBalance($this->buyer));

        try {
            $this->sellerDoes($order, 'pickup_complete', ['code' => $old]);
            $this->fail('รหัสเดิมยังใช้รับของได้');
        } catch (ShopException $e) {
            $this->assertSame(ShopException::PICKUP_CODE_INVALID, $e->errorCode);
        }
        $this->assertNull($order->fresh()->store_picked_up_at);
    }

    // =====================================================
    // หน้าเว็บ
    // =====================================================

    public function test_buyer_can_call_from_the_order_page(): void
    {
        $this->makeCourier();
        $order = $this->paidOrder();
        $this->actingAs($this->buyer);

        $this->get(route('orders.show', $order))->assertOk()->assertSee('ส่งของด่วน')->assertSee(route('orders.courier', $order), false);
        $this->post(route('orders.courier', $order), ['weight' => 'k5', 'vehicle' => 'motorcycle'])->assertRedirect()->assertSessionHas('success');
        $this->post(route('orders.courier', $order), ['weight' => 'k5', 'vehicle' => 'motorcycle'])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, ServiceBooking::where('order_id', $order->id)->count());
        $this->assertSame(770.0, $this->walletBalance($this->buyer));
    }

    public function test_every_side_sees_its_own_part_and_only_buyer_and_courier_see_the_code(): void
    {
        $courier = $this->makeCourier('ส่งไว');
        $order = $this->acceptedOrder();
        $booking = $this->bookingOf($order);
        $code = (string) $order->pickup_code;

        // ร้าน: เห็นชื่อคนส่ง ไม่เห็นรหัส ไม่มีช่องเลขพัสดุ
        $this->seller->forceFill(['kyc_status' => 'approved'])->save();
        $this->actingAs($this->seller->fresh());
        foreach ([route('seller.orders.show', $order), route('seller.orders.tracking', $order->id), route('seller.orders.index'), route('seller.orders.pending-shipping')] as $url) {
            $page = $this->get($url);
            $this->assertSame(200, $page->status(), $url.' → '.$page->headers->get('Location'));
            $page->assertSee('ส่งของด่วน')->assertDontSee($code);
        }
        $this->get(route('seller.orders.show', $order))->assertSee('ส่งไว')->assertDontSee('data-tour="shop.order.ship-form"', false);
        $this->get(route('seller.store.settings'))->assertOk()->assertSee('ส่งของด่วน');
        $this->get(route('seller.riders.index'))->assertOk()->assertSee('เครื่อง POS');

        // คนส่ง: ชื่อร้าน + รหัสที่ต้องยื่น
        $this->actingAs($courier->user);
        $this->get(route('provider.bookings.show', $booking))->assertOk()->assertSee($this->store->store_name)->assertSee($code);

        // ผู้ซื้อ: รหัส + ลิงก์จากหน้างานกลับมาที่คำสั่งซื้อ
        $this->actingAs($this->buyer);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('ส่งไว')->assertSee($code);
        $this->get(route('orders.index'))->assertOk()->assertSee('ส่งของด่วน');
        $this->get(route('checkout.success', $order))->assertOk()->assertSee('ส่งของด่วน');
        $this->get(route('user.bookings.show', $booking))->assertOk()->assertSee(route('orders.show', $order->id), false);

        // แอดมิน: เห็นงานเรียกคนส่งของออเดอร์ ไม่เห็นรหัส
        $admin = User::factory()->create(['role' => 'super_admin']);
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($admin);
        $this->get(route('admin.ecommerce.orders.show', $order))->assertOk()->assertSee($booking->booking_number)->assertDontSee($code);
        $this->get(route('admin.ecommerce.orders.index', ['delivery_method' => 'express']))->assertOk()->assertSee($order->order_number);
    }

    public function test_badges_show_only_when_the_shop_can_really_send_express(): void
    {
        $url = route('shop.show', $this->product->slug);
        $this->get($url)->assertOk()->assertDontSee('ส่งของด่วน');
        $this->makeCourier();
        Cache::flush();
        $this->get($url)->assertOk()->assertSee('ส่งของด่วน');
        $this->get(route('store.show', $this->store->store_slug))->assertOk()->assertSee('ส่งของด่วน');
    }
}
