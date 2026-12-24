<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\StoreRating;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Shop\ShopOrderCaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsDeclineWorld;
use Tests\TestCase;

/**
 * 🚫 สิ่งที่เจ้าของร้านทำกับร้านตัวเองไม่ได้ (2026-12-23) — ต้องใช้ MySQL
 *
 * - ให้ดาวร้านตัวเอง = ลบล้างดาวที่แอดมินหักจากการปฏิเสธออเดอร์
 * - ซื้อของร้านตัวเอง = ย้ายเงินในกระเป๋าเป็น "ยอดขายร้าน" เพื่อเลี่ยงภาษีตอนถอน + ปั้นยอดขาย
 */
#[Group('shop')]
class OwnShopRulesTest extends TestCase
{
    use BuildsDeclineWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Cache::flush();
        $this->declineWorld();
    }

    private function rate(User $user, VendorStore $store, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->postJson(route('user.store-rating.store', $store->id), $data + ['rating' => 5]);
    }

    public function test_owner_cannot_lift_the_stars_the_admin_took_away(): void
    {
        [$owner, $store] = $this->onlineShop();
        $case = $this->makeCase($store);
        app(ShopOrderCaseService::class)->decide((int) $case->id, $this->admin(), 'penalize', 1, 'เหตุผลไม่สมควร');
        $this->assertSame(1.0, (float) $store->fresh()->rating_average);

        [$otherOwner, $otherStore] = $this->onlineShop();
        $elsewhere = $this->paidOrder($otherOwner, $otherStore, $owner, ['status' => 'delivered']);

        $this->rate($owner, $store, [])->assertStatus(403);
        $this->rate($owner, $store, ['order_id' => $elsewhere->id])->assertStatus(403);

        $this->assertSame(1.0, (float) $store->fresh()->rating_average);
        $this->assertSame(0, StoreRating::where('store_id', $store->id)->count());
    }

    public function test_only_a_buyer_who_received_an_order_of_that_shop_can_rate_it_once(): void
    {
        [$owner, $store] = $this->onlineShop();
        [$otherOwner, $otherStore] = $this->onlineShop();
        $buyer = $this->makeBuyer();

        $this->rate($buyer, $store, [])->assertStatus(422)->assertJsonPath('message', 'ข้อมูลไม่ถูกต้อง');

        $waiting = $this->paidOrder($owner, $store, $buyer);
        $this->rate($buyer, $store, ['order_id' => $waiting->id])->assertStatus(403);

        $unpaid = $this->paidOrder($owner, $store, $buyer, ['status' => 'delivered', 'payment_status' => 'pending']);
        $this->rate($buyer, $store, ['order_id' => $unpaid->id])->assertStatus(403);

        $elsewhere = $this->paidOrder($otherOwner, $otherStore, $buyer, ['status' => 'completed']);
        $this->rate($buyer, $store, ['order_id' => $elsewhere->id])->assertStatus(403);

        $received = $this->paidOrder($owner, $store, $buyer, ['status' => 'delivered']);
        $this->rate($this->makeBuyer(), $store, ['order_id' => $received->id])->assertStatus(403);
        $this->assertSame(0, StoreRating::count());

        $this->rate($buyer, $store, ['order_id' => $received->id, 'rating' => 4])->assertOk();
        // ให้ซ้ำจากออเดอร์เดิม = แก้คะแนนเดิม ไม่ใช่เพิ่มอีกรีวิว
        $this->rate($buyer, $store, ['order_id' => $received->id, 'rating' => 3])->assertOk();
        $this->assertSame([3], StoreRating::where('store_id', $store->id)->pluck('rating')->map(fn ($r) => (int) $r)->all());

        // ออเดอร์รุ่นเก่าที่หัวออเดอร์ไม่มี store_id → ดูจากผู้ขายของรายการ
        $old = $this->paidOrder($owner, $store, $buyer, ['status' => 'completed']);
        Order::whereKey($old->id)->update(['store_id' => null]);
        $this->rate($buyer, $store, ['order_id' => $old->id])->assertOk();
    }

    public function test_owner_cannot_put_own_product_in_the_cart_or_check_it_out(): void
    {
        [$owner, $store] = $this->onlineShop();
        $product = $this->makeProduct($owner, $store);
        Sanctum::actingAs($owner->fresh());

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])
            ->assertStatus(403)->assertJsonPath('code', 'SELF_PURCHASE');

        // ของที่ค้างอยู่ในตะกร้าก่อนมีกติกานี้ → หยุดที่หน้าสั่งซื้อ ไม่มีออเดอร์ ไม่มีเงินขยับ
        $cart = \App\Models\Cart::firstOrCreate(['user_id' => $owner->id]);
        \App\Models\CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 1, 'price' => $product->price]);
        $address = $this->makeAddress($owner);
        $before = $this->walletBalance($owner);

        $this->postJson('/api/v1/cart/checkout', ['payment_method' => 'wallet', 'address_id' => $address->id])
            ->assertStatus(403)->assertJsonPath('code', 'SELF_PURCHASE');

        $this->assertSame(0, Order::where('user_id', $owner->id)->count());
        $this->assertSame($before, $this->walletBalance($owner));

        // คนอื่นยังซื้อได้ตามปกติ
        Sanctum::actingAs($this->makeBuyer(1000));
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertSuccessful();
    }
}
