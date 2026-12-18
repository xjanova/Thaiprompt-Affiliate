<?php

namespace Tests\Feature\AuditFixes;

use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosTransaction;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * audit 2026-12-18: POS (/pos/*) ต้องจำกัดข้อมูลตามร้านของผู้เรียก + หน้าขายของผู้ขายต้องเช็กสต็อกก่อนขาย
 *
 * บั๊กที่เทสต์นี้ตรึง:
 *   1. /pos/api/stock/movement และ /pos/api/stock/sync เพิ่ม/ลดสต็อกสินค้าร้านไหนก็ได้ตาม product_id ที่ส่งมา
 *      ไม่ล็อกแถว และตัดจนสต็อกติดลบได้
 *   2. /pos/api/products/{id} และ /pos/products/{product} ดึงสินค้าร้านอื่นได้
 *   3. /pos/checkout รับเครื่อง/เซสชัน/สินค้าของร้านอื่น (ตรวจแค่ว่า id มีอยู่) → ตัดสต็อกร้านอื่นได้
 *   4. ใบเสร็จ / รายงานเซสชัน / ปิดเซสชัน ของ /pos/* เปิดได้ทุกร้าน
 *   5. /seller/pos/transaction ตัดสต็อกโดยไม่เช็กว่าพอไหม → stock_quantity ติดลบ
 */
class PosStoreScopeFixesTest extends TestCase
{
    use BuildsShopFixtures, RefreshDatabase;

    private User $sellerA;

    private VendorStore $storeA;

    private User $sellerB;

    private VendorStore $storeB;

    protected function setUp(): void
    {
        parent::setUp();

        // .env.testing มี APP_KEY ความยาวผิด — session/cookie ของเว็บต้องใช้ encrypter จริง
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Notification::fake();

        [$this->sellerA, $this->storeA] = $this->makeSellerWithStore();
        [$this->sellerB, $this->storeB] = $this->makeSellerWithStore();
    }

    // =====================================================
    // 1. การเคลื่อนไหวสต็อก
    // =====================================================

    public function test_seller_cannot_move_stock_of_another_stores_product(): void
    {
        $foreign = $this->makeProduct($this->sellerB, $this->storeB, ['stock_quantity' => 10]);

        foreach (['in', 'out', 'sale', 'adjustment', 'return'] as $type) {
            $this->actingAs($this->sellerA)
                ->postJson('/pos/api/stock/movement', ['product_id' => $foreign->id, 'type' => $type, 'quantity' => 4])
                ->assertForbidden()
                ->assertJsonPath('success', false);
        }

        // เส้น sync หลายรายการ: ข้ามสินค้าร้านอื่น ไม่นับว่า sync แล้ว
        $this->actingAs($this->sellerA)
            ->postJson('/pos/api/stock/sync', ['movements' => [
                ['product_id' => $foreign->id, 'type' => 'sale', 'quantity' => -3],
                ['product_id' => $foreign->id, 'type' => 'adjustment', 'quantity' => 7],
            ]])
            ->assertOk()
            ->assertJsonPath('data.synced', 0);

        $this->assertSame(10, (int) $foreign->fresh()->stock_quantity, 'สต็อกของร้านอื่นต้องไม่เปลี่ยน');
    }

    public function test_seller_can_move_stock_of_their_own_product(): void
    {
        $product = $this->makeProduct($this->sellerA, $this->storeA, ['stock_quantity' => 10]);

        $this->actingAs($this->sellerA)
            ->postJson('/pos/api/stock/movement', ['product_id' => $product->id, 'type' => 'in', 'quantity' => 5])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(15, (int) $product->fresh()->stock_quantity);

        $this->actingAs($this->sellerA)
            ->postJson('/pos/api/stock/movement', ['product_id' => $product->id, 'type' => 'out', 'quantity' => 3])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(12, (int) $product->fresh()->stock_quantity);

        $this->actingAs($this->sellerA)
            ->postJson('/pos/api/stock/sync', ['movements' => [
                ['product_id' => $product->id, 'type' => 'sale', 'quantity' => -2],
                ['product_id' => $product->id, 'type' => 'adjustment', 'quantity' => 1],
            ]])
            ->assertOk()
            ->assertJsonPath('data.synced', 2);
        $this->assertSame(11, (int) $product->fresh()->stock_quantity);
    }

    public function test_stock_movement_never_drives_stock_below_zero(): void
    {
        $product = $this->makeProduct($this->sellerA, $this->storeA, ['stock_quantity' => 2]);

        $this->actingAs($this->sellerA)
            ->postJson('/pos/api/stock/movement', ['product_id' => $product->id, 'type' => 'out', 'quantity' => 5])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame(2, (int) $product->fresh()->stock_quantity);

        $this->actingAs($this->sellerA)
            ->postJson('/pos/api/stock/sync', ['movements' => [
                ['product_id' => $product->id, 'type' => 'sale', 'quantity' => -5],
            ]])
            ->assertOk()
            ->assertJsonPath('data.synced', 0);
        $this->assertSame(2, (int) $product->fresh()->stock_quantity);

        // ตัดพอดีหมด → ผ่าน และสต็อกเป็น 0 (ไม่ติดลบ)
        $this->actingAs($this->sellerA)
            ->postJson('/pos/api/stock/movement', ['product_id' => $product->id, 'type' => 'sale', 'quantity' => 2])
            ->assertOk();
        $this->assertSame(0, (int) $product->fresh()->stock_quantity);
    }

    public function test_admin_can_still_move_stock_of_any_store(): void
    {
        $product = $this->makeProduct($this->sellerA, $this->storeA, ['stock_quantity' => 10]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->postJson('/pos/api/stock/movement', ['product_id' => $product->id, 'type' => 'in', 'quantity' => 1])
            ->assertOk();

        $this->assertSame(11, (int) $product->fresh()->stock_quantity);
    }

    // =====================================================
    // 2. ดึงสินค้าเดี่ยว
    // =====================================================

    public function test_seller_cannot_fetch_another_stores_product(): void
    {
        $mine = $this->makeProduct($this->sellerA, $this->storeA);
        $foreign = $this->makeProduct($this->sellerB, $this->storeB);

        $this->actingAs($this->sellerA)->getJson('/pos/api/products/'.$foreign->id)->assertNotFound();
        $this->actingAs($this->sellerA)->getJson('/pos/products/'.$foreign->id)->assertNotFound();

        $this->actingAs($this->sellerA)
            ->getJson('/pos/api/products/'.$mine->id)
            ->assertOk()
            ->assertJsonPath('data.id', $mine->id);
        $this->actingAs($this->sellerA)
            ->getJson('/pos/products/'.$mine->id)
            ->assertOk()
            ->assertJsonPath('id', $mine->id);
    }

    // =====================================================
    // 3. /pos/checkout
    // =====================================================

    public function test_cashier_checkout_refuses_foreign_device_session_or_product(): void
    {
        $mine = $this->makeProduct($this->sellerA, $this->storeA, ['stock_quantity' => 5]);
        $foreign = $this->makeProduct($this->sellerB, $this->storeB, ['stock_quantity' => 5]);
        [$deviceA, $sessionA] = $this->posDeviceAndSession($this->storeA, $this->sellerA);
        [$deviceB, $sessionB] = $this->posDeviceAndSession($this->storeB, $this->sellerB);

        $attempts = [
            'เครื่องและเซสชันของร้านอื่น' => [$deviceB->id, $sessionB->id, $mine->id],
            'สินค้าของร้านอื่น' => [$deviceA->id, $sessionA->id, $foreign->id],
            'เซสชันของเครื่องร้านอื่น' => [$deviceA->id, $sessionB->id, $mine->id],
            'ทุกอย่างของร้านอื่น' => [$deviceB->id, $sessionB->id, $foreign->id],
        ];

        foreach ($attempts as $label => [$deviceId, $sessionId, $productId]) {
            $response = $this->actingAs($this->sellerA)->postJson(route('pos.checkout'), [
                'device_id' => $deviceId,
                'session_id' => $sessionId,
                'items' => [['product_id' => $productId, 'quantity' => 2, 'price' => 100]],
                'payment_method' => 'cash',
                'amount_paid' => 200,
            ]);

            $this->assertSame(403, $response->getStatusCode(), $label);
            $response->assertJsonPath('success', false);
        }

        $this->assertSame(0, PosTransaction::count(), 'ต้องไม่มีรายการขายถูกสร้าง');
        $this->assertSame(5, (int) $foreign->fresh()->stock_quantity, 'สต็อกของร้านอื่นต้องไม่ถูกตัด');
        $this->assertSame(5, (int) $mine->fresh()->stock_quantity);

        // ของร้านตัวเองทั้งหมด → ขายได้ตามเดิม
        $this->actingAs($this->sellerA)->postJson(route('pos.checkout'), [
            'device_id' => $deviceA->id,
            'session_id' => $sessionA->id,
            'items' => [['product_id' => $mine->id, 'quantity' => 2, 'price' => 100]],
            'payment_method' => 'cash',
            'amount_paid' => 200,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(3, (int) $mine->fresh()->stock_quantity);
        $this->assertSame(1, PosTransaction::where('store_id', $this->storeA->id)->count());
    }

    // =====================================================
    // 4. ใบเสร็จ / รายงานเซสชัน / ปิดเซสชัน
    // =====================================================

    public function test_cashier_receipt_and_session_pages_are_limited_to_the_own_store(): void
    {
        [$deviceB, $sessionB] = $this->posDeviceAndSession($this->storeB, $this->sellerB);
        $transactionB = PosTransaction::create([
            'store_id' => $this->storeB->id,
            'pos_device_id' => $deviceB->id,
            'pos_session_id' => $sessionB->id,
            'user_id' => $this->sellerB->id,
            'transaction_code' => 'POS-'.Str::upper(Str::random(8)),
            'receipt_number' => 'RCP-T-'.Str::upper(Str::random(8)),
            'transaction_date' => now(),
            'subtotal' => 200,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 200,
            'payment_method' => 'cash',
            'amount_paid' => 500,
            'change_amount' => 300,
            'payment_status' => 'completed',
            'status' => 'completed',
            'total_items' => 1,
            'total_quantity' => 2,
        ]);

        $this->actingAs($this->sellerA)->get(route('pos.receipt', $transactionB))->assertForbidden();
        $this->actingAs($this->sellerA)->get(route('pos.session.report', $sessionB))->assertForbidden();
        $this->actingAs($this->sellerA)->get(route('pos.session.close', $sessionB))->assertForbidden();
        $this->actingAs($this->sellerA)
            ->post(route('pos.session.close.post', $sessionB), ['closing_cash' => 0])
            ->assertForbidden();

        $this->assertSame('open', $sessionB->fresh()->status, 'เซสชันของร้านอื่นต้องไม่ถูกปิด');

        // เจ้าของร้านปิดเซสชันของตัวเองได้ตามเดิม
        $this->actingAs($this->sellerB)
            ->post(route('pos.session.close.post', $sessionB), ['closing_cash' => 700])
            ->assertRedirect(route('pos.session.report', $sessionB));

        $this->assertSame('closed', $sessionB->fresh()->status);
    }

    // =====================================================
    // 5. หน้าขายของผู้ขาย (/seller/pos/transaction) — เช็กสต็อกก่อนขาย
    // =====================================================

    public function test_seller_web_pos_refuses_a_sale_larger_than_stock(): void
    {
        $this->sellerA->forceFill(['kyc_status' => 'approved'])->save();
        $product = $this->makeProduct($this->sellerA, $this->storeA, ['price' => 100, 'stock_quantity' => 3]);
        $untracked = $this->makeProduct($this->sellerA, $this->storeA, [
            'price' => 100, 'stock_quantity' => 0, 'track_inventory' => false,
        ]);
        [$device, $session] = $this->posDeviceAndSession($this->storeA, $this->sellerA);

        $payload = fn (int $productId, array $quantities) => [
            'device_id' => $device->id,
            'session_id' => $session->id,
            'items' => array_map(
                fn (int $qty) => ['product_id' => $productId, 'quantity' => $qty, 'unit_price' => 100],
                $quantities,
            ),
            'subtotal' => 100 * array_sum($quantities),
            'total_amount' => 100 * array_sum($quantities),
            'payment_method' => 'cash',
            'payment_amount' => 100 * array_sum($quantities),
        ];

        // ขาย 4 ชิ้น (2 บรรทัด บรรทัดละ 2) แต่มีสต็อก 3 → ไม่ผ่าน ไม่ตัดสต็อก ไม่สร้างรายการขาย
        $this->actingAs($this->sellerA)
            ->postJson(route('seller.pos.create-transaction'), $payload($product->id, [2, 2]))
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame(3, (int) $product->fresh()->stock_quantity);
        $this->assertSame(0, PosTransaction::count());

        // ขายพอดีสต็อก → ผ่าน
        $this->actingAs($this->sellerA)
            ->postJson(route('seller.pos.create-transaction'), $payload($product->id, [3]))
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(0, (int) $product->fresh()->stock_quantity);

        // สินค้าที่ไม่ติดตามสต็อก → ขายได้เสมอ ไม่แตะสต็อก
        $this->actingAs($this->sellerA)
            ->postJson(route('seller.pos.create-transaction'), $payload($untracked->id, [5]))
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(0, (int) $untracked->fresh()->stock_quantity);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * @return array{0: PosDevice, 1: PosSession}
     */
    private function posDeviceAndSession(VendorStore $store, User $seller): array
    {
        $device = PosDevice::create([
            'store_id' => $store->id, 'device_name' => 'เครื่องหน้าร้าน', 'device_type' => 'web',
            'subscription_status' => 'active', 'is_active' => true, 'is_online' => true,
        ]);
        $session = PosSession::create([
            'pos_device_id' => $device->id, 'user_id' => $seller->id, 'status' => 'open',
            'opened_at' => now()->subHour(), 'opening_cash' => 500,
        ]);

        return [$device, $session];
    }
}
