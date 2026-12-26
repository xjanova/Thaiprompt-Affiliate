<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShopCheckoutIdempotencyKey;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🔁 Idempotency-Key ของ checkout อยู่ใน DB + 🧮 คืนสต็อกเท่าที่ตัดจริง (ต้องใช้ MySQL — รันบน CI)
 *
 *   B6: เดิมจำผลไว้ใน cache อย่างเดียว → cache หาย แล้วแอปส่งซ้ำ = ออเดอร์ซ้ำ ตัดเงินซ้ำ
 *   B5: เดิมคืนสต็อกตามจำนวนที่สั่ง → ขายเกิน/รายการที่ยกเลิก/สินค้าไม่นับสต็อก ทำให้สต็อกบวม
 */
#[Group('shop')]
class CheckoutIdempotencyStockRestoreTest extends TestCase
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
    }

    // =====================================================
    // B6 — Idempotency-Key ใน DB
    // =====================================================

    public function test_retry_with_same_key_after_cache_loss_returns_original_order_and_charges_once(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 2])->assertOk();

        $headers = ['Idempotency-Key' => 'checkout-retry-001'];
        $payload = ['address_id' => $address->id, 'payment_method' => 'wallet'];

        $first = $this->postJson('/api/v1/cart/checkout', $payload, $headers)->assertCreated();
        $orderId = $first->json('data.orderId');
        $this->assertNotNull($orderId);

        $row = ShopCheckoutIdempotencyKey::where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame(hash('sha256', 'checkout-retry-001'), $row->key_hash);
        $this->assertNotNull($row->response, 'ต้องบันทึกผลตอบกลับลงตาราง');

        // cache หาย (รีสตาร์ต/หมดอายุ) + ผู้ซื้อใส่ของลงตะกร้าใหม่ แล้วแอปส่งคำขอเดิมซ้ำ
        Cache::flush();
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();

        $this->postJson('/api/v1/cart/checkout', $payload, $headers)
            ->assertSuccessful()
            ->assertJsonPath('data.orderId', $orderId);

        $this->assertSame(1, Order::where('user_id', $buyer->id)->count(), 'ห้ามสร้างออเดอร์ซ้ำ');
        $this->assertSame(1, WalletTransaction::where('reference_type', 'order')->where('reference_id', $orderId)->count());
        // ร้านไม่จด VAT จ่าย 200 พอดี → เหลือ 800
        $this->assertEquals(800.0, $this->walletBalance($buyer), 'ห้ามตัดเงินซ้ำ');
        $this->assertSame(8, (int) $product->fresh()->stock_quantity, 'ห้ามตัดสต็อกซ้ำ');
    }

    public function test_replay_rebuilds_from_orders_when_saved_response_is_missing(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id])->assertOk();

        $headers = ['Idempotency-Key' => 'checkout-crash-002'];
        $payload = ['address_id' => $address->id, 'payment_method' => 'wallet'];
        $orderId = $this->postJson('/api/v1/cart/checkout', $payload, $headers)->assertCreated()->json('data.orderId');

        // โปรเซสตายหลัง commit ก่อนบันทึกผล → แถวคีย์มีแต่ไม่มี response
        DB::table('shop_checkout_idempotency_keys')->update(['response' => null]);
        Cache::flush();

        $this->postJson('/api/v1/cart/checkout', $payload, $headers)
            ->assertSuccessful()
            ->assertJsonPath('data.orderId', $orderId)
            ->assertJsonPath('data.payment_status', 'paid');

        $this->assertSame(1, Order::where('user_id', $buyer->id)->count());
    }

    public function test_failed_checkout_does_not_burn_the_key(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(50);
        $address = $this->makeAddress($buyer);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id])->assertOk();

        $headers = ['Idempotency-Key' => 'checkout-fail-003'];
        $payload = ['address_id' => $address->id, 'payment_method' => 'wallet'];

        $this->postJson('/api/v1/cart/checkout', $payload, $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'INSUFFICIENT_BALANCE');
        $this->assertSame(0, ShopCheckoutIdempotencyKey::count(), 'ล้มใน transaction → แถวคีย์ rollback ไปด้วย');

        // เติมเงินแล้วลองใหม่ด้วยคีย์เดิม → สั่งได้จริง
        $buyer->wallet()->update(['balance' => 1000]);
        $this->postJson('/api/v1/cart/checkout', $payload, $headers)->assertCreated();
        $this->assertSame(1, Order::where('user_id', $buyer->id)->count());
    }

    public function test_different_keys_create_separate_orders(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);
        $payload = ['address_id' => $address->id, 'payment_method' => 'wallet'];

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id])->assertOk();
        $this->postJson('/api/v1/cart/checkout', $payload, ['Idempotency-Key' => 'k-a'])->assertCreated();
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id])->assertOk();
        $this->postJson('/api/v1/cart/checkout', $payload, ['Idempotency-Key' => 'k-b'])->assertCreated();

        $this->assertSame(2, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(2, ShopCheckoutIdempotencyKey::where('user_id', $buyer->id)->count());
    }

    // =====================================================
    // B5 — คืนสต็อกเท่าที่ตัดจริง
    // =====================================================

    public function test_oversold_after_payment_restores_only_what_was_actually_deducted(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 1]);
        $buyer = $this->makeBuyer();

        // รับเงินแล้ว (non-strict) แต่ของเหลือ 1 สั่ง 3 → ตัดได้จริง 1 (เหลือ 0)
        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 3]], ['store_id' => $store->id]);
        $this->assertTrue($order->deductStockOnce(false));
        $this->assertSame(0, (int) $product->fresh()->stock_quantity);
        $this->assertSame(['stock' => 1, 'sales' => 3], $order->fresh()->stockDeductionsMap()[$product->id]);

        $this->assertTrue($order->restoreStockOnce());

        $fresh = $product->fresh();
        $this->assertSame(1, (int) $fresh->stock_quantity, 'เดิมคืน 3 ทั้งที่ตัดไปแค่ 1 → สต็อกบวม');
        $this->assertSame(0, (int) $fresh->sales_count);
        $this->assertSame('in_stock', $fresh->stock_status);
        $this->assertNull($order->fresh()->stock_deducted_at);
        $this->assertNull($order->fresh()->stockDeductionsMap());

        // ครั้งเดียวเท่านั้น
        $this->assertFalse($order->restoreStockOnce());
        $this->assertSame(1, (int) $product->fresh()->stock_quantity);
    }

    public function test_items_cancelled_before_deduction_are_not_restored(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $kept = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $dropped = $this->makeProduct($seller, $store, ['price' => 50, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer();

        $order = $this->makeOrder($buyer, [
            ['product' => $kept, 'qty' => 2],
            ['product' => $dropped, 'qty' => 4],
        ], ['store_id' => $store->id]);
        OrderItem::where('order_id', $order->id)->where('product_id', $dropped->id)->update(['status' => 'cancelled']);

        $order->deductStockOnce(true);
        $this->assertSame(8, (int) $kept->fresh()->stock_quantity);
        $this->assertSame(10, (int) $dropped->fresh()->stock_quantity, 'รายการที่ยกเลิกไม่ถูกตัด');

        $order->restoreStockOnce();
        $this->assertSame(10, (int) $kept->fresh()->stock_quantity);
        $this->assertSame(10, (int) $dropped->fresh()->stock_quantity, 'เดิมคืน 4 ชิ้นที่ไม่เคยตัด');
    }

    public function test_product_switched_to_tracked_after_deduction_gets_no_phantom_stock(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 5, 'track_inventory' => false]);
        $buyer = $this->makeBuyer();

        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 2]], ['store_id' => $store->id]);
        $order->deductStockOnce(true);
        $this->assertSame(5, (int) $product->fresh()->stock_quantity, 'ไม่นับสต็อก → ไม่ตัด');

        // ร้านเปิดนับสต็อกระหว่างทาง แล้วออเดอร์ถูกยกเลิก
        Product::whereKey($product->id)->update(['track_inventory' => true]);
        $order->restoreStockOnce();

        $this->assertSame(5, (int) $product->fresh()->stock_quantity, 'ไม่เคยตัด ห้ามบวกคืน');
        $this->assertSame(0, (int) $product->fresh()->sales_count);
    }

    public function test_legacy_order_without_deduction_record_skips_cancelled_items(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $kept = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 8]);
        $dropped = $this->makeProduct($seller, $store, ['price' => 50, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer();

        // ออเดอร์ที่ตัดสต็อกก่อนมีคอลัมน์ stock_deductions
        $order = $this->makeOrder($buyer, [
            ['product' => $kept, 'qty' => 2],
            ['product' => $dropped, 'qty' => 4],
        ], ['store_id' => $store->id]);
        OrderItem::where('order_id', $order->id)->where('product_id', $dropped->id)->update(['status' => 'cancelled']);
        DB::table('orders')->where('id', $order->id)->update(['stock_deducted_at' => now(), 'stock_deductions' => null]);

        $this->assertTrue($order->fresh()->restoreStockOnce());
        $this->assertSame(10, (int) $kept->fresh()->stock_quantity);
        $this->assertSame(10, (int) $dropped->fresh()->stock_quantity);
    }

    public function test_cancel_paid_wallet_order_restores_recorded_stock(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 3])->assertOk();
        $this->postJson('/api/v1/cart/checkout', ['address_id' => $address->id, 'payment_method' => 'wallet'])->assertCreated();

        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame(['stock' => 3, 'sales' => 3], $order->stockDeductionsMap()[$product->id]);

        $this->postJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'สั่งผิด'])->assertOk();
        $this->assertSame(10, (int) $product->fresh()->stock_quantity);
    }
}
