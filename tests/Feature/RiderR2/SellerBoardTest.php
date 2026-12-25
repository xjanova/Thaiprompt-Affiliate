<?php

namespace Tests\Feature\RiderR2;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;

/**
 * 📋 (2026-12-25) กระดานออเดอร์รวม ร้าน e-commerce + ตลาดไทยพร้อม (GET /seller/board) — ต้องใช้ MySQL
 */
#[Group('rider-r2')]
class SellerBoardTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freshMarketWorld();
    }

    private function board(User $user): array
    {
        Sanctum::actingAs($user);

        return $this->getJson('/api/v1/seller/board')->assertOk()->json('data');
    }

    /** @param  array<int, array<string, mixed>>  $cards */
    private function columns(array $cards): array
    {
        return collect($cards)->pluck('column', 'id')->all();
    }

    /** เปิดร้านตลาดไทยพร้อมให้ผู้ใช้ที่มีร้าน e-commerce อยู่แล้ว */
    private function openFreshShopFor(User $user): FreshMarketListing
    {
        $seller = FreshMarketSeller::create([
            'user_id' => $user->id, 'shop_name' => 'ร้านสองระบบ', 'phone' => '0812345678', 'address' => 'ตลาดทดสอบ',
            'latitude' => 13.7291, 'longitude' => 100.5210, 'is_active' => true, 'is_suspended' => false, 'is_verified' => true,
            'subscription_type' => 'free',
        ]);

        return FreshMarketListing::create([
            'seller_id' => $seller->id, 'title' => 'กะเพราไก่', 'price' => 100, 'unit' => 'จาน', 'quantity_available' => 50,
            'status' => 'active', 'is_available' => true, 'created_via' => 'web',
        ]);
    }

    public function test_both_shops_come_back_in_one_call_sorted_into_columns(): void
    {
        [$new, $buyer, $owner] = $this->makeDeferredShopOrder();
        $listing = $this->openFreshShopFor($owner);
        $rich = $this->makeUser('ผู้ซื้อหลายจาน', 5000);

        $fresh = collect(['pending', 'preparing', 'ready', 'cancelled', 'completed'])->map(function (string $status) use ($rich, $listing) {
            $order = $this->placeFreshRiderOrder($rich, $listing);
            FreshMarketOrder::whereKey($order->id)->update(['order_status' => $status]);

            return $order->id;
        });

        $board = $this->board($owner);

        $this->assertSame([$new->id => 'new'], $this->columns($board['online']));
        $this->assertSame([$fresh[0] => 'new', $fresh[1] => 'doing', $fresh[2] => 'ready'], $this->columns($board['fresh_market']));
        $this->assertContains('confirm', $board['online'][0]['allowed_actions']);
        $this->assertSame(1, $board['online'][0]['items'][0]['quantity']);
        $this->assertSame('กะเพราไก่', $board['fresh_market'][0]['items'][0]['title']);
        $this->assertNotEmpty($board['server_time']);
    }

    public function test_online_order_moves_to_ready_once_a_rider_is_called(): void
    {
        [$order, , $owner] = $this->makeDeferredShopOrder();
        Order::whereKey($order->id)->update(['status' => 'processing']);
        $order->items()->update(['status' => 'processing']);
        $this->assertSame('doing', $this->board($owner)['online'][0]['column']);

        $job = $this->makeOpenShopJob($order);
        $card = $this->board($owner)['online'][0];
        $this->assertSame('ready', $card['column']);
        $this->assertSame('pending', $card['rider']['status']);

        // งานถูกยกเลิก = ร้านต้องกดเรียกใหม่ → กลับมาช่องกำลังทำ
        $job->forceFill(['status' => 'cancelled'])->save();
        $this->assertSame('doing', $this->board($owner)['online'][0]['column']);

        Order::whereKey($order->id)->update(['status' => 'shipped']);
        $this->assertSame([], $this->board($owner)['online'], 'ของออกจากร้านแล้วไม่อยู่บนกระดาน');
    }

    public function test_a_shop_of_one_kind_only_sees_its_own_side(): void
    {
        [, $freshUser, $listing] = $this->makeFreshShop();
        $this->placeFreshRiderOrder($this->makeUser('ผู้ซื้อ', 1000), $listing);
        [, , $onlineUser] = $this->makeDeferredShopOrder();

        $fresh = $this->board($freshUser);
        $this->assertNull($fresh['online']);
        $this->assertSame('NOT_A_SELLER', $fresh['blocked']['online']);
        $this->assertCount(1, $fresh['fresh_market']);
        $this->assertTrue($fresh['fresh_market_open']);

        $online = $this->board($onlineUser);
        $this->assertNull($online['fresh_market']);
        $this->assertNull($online['fresh_market_open']);
        $this->assertSame('NOT_SELLER', $online['blocked']['fresh_market']);
        $this->assertCount(1, $online['online'], 'ไม่เห็นออเดอร์ของร้านอื่น');
    }

    public function test_people_without_a_shop_and_guests_are_refused(): void
    {
        $this->getJson('/api/v1/seller/board')->assertStatus(401);

        Sanctum::actingAs($this->makeUser('ลูกค้าธรรมดา'));
        $this->getJson('/api/v1/seller/board')->assertStatus(403)->assertJsonPath('code', 'NOT_A_SELLER');
    }
}
