<?php

namespace Tests\Feature\AuditFixes;

use App\Exceptions\ShopException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Shop\SellerOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * audit 2026-12-18: สถานะออเดอร์ร้านค้าตอนชนกับการยกเลิก/คืนเงิน (ต้องใช้ MySQL — รันบน CI)
 *
 * บั๊กที่เทสต์นี้ตรึง:
 *   1. ร้านกดส่งของ/ยืนยันส่งถึง ชนกับการยกเลิก/คืนเงิน → สถานะ cancelled/refunded ถูกเขียนทับเป็น shipped/delivered
 *   2. ผู้ซื้อกด "ได้รับสินค้าแล้ว" บนเว็บ ต้องทำได้เฉพาะออเดอร์ที่ส่งถึงแล้ว (ตรวจบนแถวที่ล็อก)
 *   3. แอดมินตั้งสถานะ "คืนเงิน" ให้ออเดอร์ที่จ่ายแล้วแต่ยังไม่จัดส่ง → ได้เงินคืนแต่สต็อกไม่กลับ
 *      และรายการสินค้ายังค้าง pending
 */
class ShopOrderRaceFixesTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();

        [$this->seller, $this->store] = $this->makeSellerWithStore();
    }

    // =====================================================
    // 1. ร้านส่งของ/ยืนยันส่งถึง ชนกับการยกเลิก
    // =====================================================

    public function test_ship_does_not_overwrite_an_order_cancelled_in_the_meantime(): void
    {
        $product = $this->makeProduct($this->seller, $this->store);
        $stale = $this->paidOrder($product, 1);

        // ออเดอร์ถูกยกเลิก+คืนเงินไปแล้ว หลังจากที่หน้าร้านโหลดออเดอร์ (ตัว $stale ยังเห็นเป็น paid)
        Order::whereKey($stale->id)->update(['status' => 'refunded', 'payment_status' => 'refunded']);
        OrderItem::where('order_id', $stale->id)->update(['status' => 'refunded']);

        try {
            app(SellerOrderService::class)->perform($stale, $this->seller, 'ship', [
                'tracking_number' => 'TH-RACE-0001',
                'provider' => 'Flash',
            ]);
            $this->fail('ร้านส่งของออเดอร์ที่คืนเงินแล้วได้');
        } catch (ShopException $e) {
            $this->assertSame(ShopException::ACTION_NOT_ALLOWED, $e->errorCode);
        }

        $fresh = Order::findOrFail($stale->id);
        $this->assertSame('refunded', $fresh->status, 'สถานะคืนเงินถูกเขียนทับ');
        $this->assertNull($fresh->shipped_at);
        $this->assertNull($fresh->tracking_number);
        $this->assertSame('refunded', OrderItem::where('order_id', $stale->id)->value('status'));
    }

    public function test_deliver_does_not_overwrite_an_order_refunded_in_the_meantime(): void
    {
        $product = $this->makeProduct($this->seller, $this->store);
        $order = $this->paidOrder($product, 1, ['status' => 'shipped', 'shipped_at' => now()]);
        OrderItem::where('order_id', $order->id)->update(['status' => 'shipped']);
        $stale = Order::with('items')->findOrFail($order->id);

        Order::whereKey($order->id)->update(['status' => 'refunded', 'payment_status' => 'refunded']);
        OrderItem::where('order_id', $order->id)->update(['status' => 'refunded']);

        try {
            app(SellerOrderService::class)->perform($stale, $this->seller, 'deliver');
            $this->fail('ร้านยืนยันส่งถึงออเดอร์ที่คืนเงินแล้วได้');
        } catch (ShopException $e) {
            $this->assertSame(ShopException::ACTION_NOT_ALLOWED, $e->errorCode);
        }

        $fresh = Order::findOrFail($order->id);
        $this->assertSame('refunded', $fresh->status, 'สถานะคืนเงินถูกเขียนทับ');
        $this->assertNull($fresh->delivered_at);
        $this->assertSame('refunded', OrderItem::where('order_id', $order->id)->value('status'));
    }

    // =====================================================
    // 2. ผู้ซื้อยืนยันรับสินค้าบนเว็บ
    // =====================================================

    public function test_web_confirm_received_only_completes_a_delivered_order(): void
    {
        $product = $this->makeProduct($this->seller, $this->store);

        $refunded = $this->paidOrder($product, 1, ['status' => 'refunded', 'payment_status' => 'refunded']);
        $buyer = User::findOrFail($refunded->user_id);

        $this->actingAs($buyer)->post(route('orders.confirm-received', $refunded->id))->assertNotFound();
        $this->assertSame('refunded', $refunded->fresh()->status);

        $delivered = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], [
            'store_id' => $this->store->id,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'payment_method' => 'wallet',
            'paid_at' => now(),
            'shipped_at' => now(),
            'delivered_at' => now(),
        ]);
        OrderItem::where('order_id', $delivered->id)->update(['status' => 'delivered']);

        $this->actingAs($buyer)->post(route('orders.confirm-received', $delivered->id))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('completed', $delivered->fresh()->status);
        $this->assertSame('completed', OrderItem::where('order_id', $delivered->id)->value('status'));
    }

    // =====================================================
    // 3. แอดมินตั้งสถานะ "คืนเงิน"
    // =====================================================

    public function test_admin_refund_of_an_unshipped_paid_order_restores_stock_and_closes_items(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'stock_quantity' => 10]);
        $order = $this->paidOrder($product, 3);
        $buyer = User::findOrFail($order->user_id);
        $this->assertTrue($order->deductStockOnce(true));
        $this->assertSame(7, (int) $product->fresh()->stock_quantity);

        $this->actingAs($this->superAdmin())
            ->post(route('admin.ecommerce.orders.status.update', $order), ['status' => 'refunded', 'admin_notes' => 'ลูกค้าขอคืนเงินก่อนจัดส่ง'])
            ->assertSessionHas('success');

        $fresh = Order::findOrFail($order->id);
        $this->assertSame('refunded', $fresh->status);
        $this->assertSame('refunded', $fresh->payment_status);
        $this->assertSame(10, (int) $product->fresh()->stock_quantity, 'ของยังไม่ออกจากร้าน สต็อกต้องกลับมา');
        $this->assertSame('refunded', OrderItem::where('order_id', $order->id)->value('status'), 'รายการสินค้ายังค้าง pending');
        $this->assertEqualsWithDelta(300.00, $this->walletBalance($buyer), 0.001);
    }

    public function test_admin_payment_status_refund_of_an_unshipped_paid_order_restores_stock(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'stock_quantity' => 10]);
        $order = $this->paidOrder($product, 2);
        $buyer = User::findOrFail($order->user_id);
        $this->assertTrue($order->deductStockOnce(true));
        $this->assertSame(8, (int) $product->fresh()->stock_quantity);

        $this->actingAs($this->superAdmin())
            ->post(route('admin.ecommerce.orders.payment-status.update', $order), ['payment_status' => 'refunded', 'reason' => 'ลูกค้าขอคืนเงินก่อนจัดส่ง'])
            ->assertSessionHas('success');

        $fresh = Order::findOrFail($order->id);
        $this->assertSame('refunded', $fresh->status);
        $this->assertSame('refunded', $fresh->payment_status);
        $this->assertSame(10, (int) $product->fresh()->stock_quantity);
        $this->assertSame('refunded', OrderItem::where('order_id', $order->id)->value('status'));
        $this->assertEqualsWithDelta(200.00, $this->walletBalance($buyer), 0.001);
    }

    public function test_admin_refund_of_a_shipped_order_does_not_restore_stock(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'stock_quantity' => 10]);
        $order = $this->paidOrder($product, 3);
        $buyer = User::findOrFail($order->user_id);
        $this->assertTrue($order->deductStockOnce(true));

        // ร้านส่งของไปแล้ว → คืนเงินทางเดิม (ของออกจากร้านไปแล้ว ไม่คืนสต็อก)
        Order::whereKey($order->id)->update(['status' => 'shipped', 'shipped_at' => now()]);
        OrderItem::where('order_id', $order->id)->update(['status' => 'shipped']);

        $this->actingAs($this->superAdmin())
            ->post(route('admin.ecommerce.orders.status.update', $order->fresh()), ['status' => 'refunded', 'admin_notes' => 'ของเสียหายระหว่างส่ง'])
            ->assertSessionHas('success');

        $this->assertSame('refunded', Order::findOrFail($order->id)->payment_status);
        $this->assertSame(7, (int) $product->fresh()->stock_quantity);
        $this->assertEqualsWithDelta(300.00, $this->walletBalance($buyer), 0.001);
    }

    // =====================================================
    // 4. แอดมินยืนยันรับเงินด้วยมือ ต้องตัดสต็อก (ครั้งเดียว)
    // =====================================================

    public function test_admin_marking_an_order_paid_deducts_stock_once(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'stock_quantity' => 10]);
        $order = $this->paidOrder($product, 4, [
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_method' => 'bank_transfer',
            'paid_at' => null,
        ]);
        $this->assertSame(10, (int) $product->fresh()->stock_quantity, 'ออเดอร์ที่ยังไม่จ่าย (ไม่ใช่วอลเลต) ยังไม่ตัดสต็อก');

        $this->actingAs($this->superAdmin())
            ->post(route('admin.ecommerce.orders.payment-status.update', $order), [
                'payment_status' => 'paid',
                'reason' => 'ตรวจสลิปแล้ว ยอดเข้าบัญชีจริง',
                'payment_reference' => 'SLIP-TEST-0001',
            ])
            ->assertSessionHas('success');

        $fresh = Order::findOrFail($order->id);
        $this->assertSame('paid', $fresh->payment_status);
        $this->assertNotNull($fresh->stock_deducted_at, 'ต้องบันทึกว่าตัดสต็อกแล้ว');
        $this->assertSame(6, (int) $product->fresh()->stock_quantity, 'ยืนยันรับเงินแล้วสต็อกต้องลด');

        // ตัดซ้ำไม่ได้ (ครั้งเดียวต่อออเดอร์)
        $this->assertFalse($fresh->deductStockOnce(false));
        $this->assertSame(6, (int) $product->fresh()->stock_quantity);
    }

    /**
     * ออเดอร์ส่งพัสดุที่จ่ายแล้ว (ยังไม่จัดส่ง) ของร้านทดสอบ
     */
    private function paidOrder(Product $product, int $qty, array $overrides = []): Order
    {
        return $this->makeOrder($this->makeBuyer(), [['product' => $product, 'qty' => $qty]], array_merge([
            'store_id' => $this->store->id,
            'status' => 'paid',
            'payment_status' => 'paid',
            'payment_method' => 'wallet',
            'paid_at' => now(),
        ], $overrides));
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }
}
