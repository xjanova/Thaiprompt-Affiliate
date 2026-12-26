<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ข้อความของออเดอร์แบบ JSON (แอดมิน / ผู้ขาย) — หน้าแรกต้องเป็นข้อความล่าสุด เหมือน API ฝั่งลูกค้า
 *
 * Order::messages() เรียงเก่า→ใหม่มาในตัว orderBy desc ต่อท้ายไม่มีผล แชทเกิน 50 ข้อความจึงไม่เห็นข้อความใหม่ในหน้าแรก
 */
class OrderMessagePagesTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private Order $order;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Queue::fake();
        Notification::fake();

        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        $this->seller = $seller->fresh();
        $buyer = $this->makeBuyer();
        $this->order = $this->makeOrder($buyer, [['product' => $this->makeProduct($seller, $store), 'qty' => 1]], ['store_id' => $store->id]);

        // ข้อความ 1-60 ห่างกันนาทีละข้อความ ยกเว้น 59 กับ 60 ที่มาในวินาทีเดียวกัน
        $start = now()->subHours(3)->startOfMinute();
        OrderMessage::insert(array_map(fn (int $i) => [
            'order_id' => $this->order->id,
            'sender_id' => $buyer->id,
            'sender_type' => 'customer',
            'message' => "ข้อความที่ {$i}",
            'created_at' => $start->copy()->addMinutes(min($i, 59)),
            'updated_at' => $start,
        ], range(1, 60)));
    }

    /** @return array<int, string> */
    private function messagesFrom(int $newest, int $oldest): array
    {
        return array_map(fn (int $i) => "ข้อความที่ {$i}", range($newest, $oldest));
    }

    private function assertNewestFirst(User $user, string $url): void
    {
        $this->actingAs($user);

        $this->assertSame($this->messagesFrom(60, 11), $this->getJson($url)->assertOk()->json('data.data.*.message'));
        $this->assertSame($this->messagesFrom(10, 1), $this->getJson($url.'?page=2')->assertOk()->json('data.data.*.message'));
    }

    public function test_admin_gets_the_latest_messages_on_the_first_page(): void
    {
        $this->assertNewestFirst(User::factory()->create(['role' => 'admin']), route('admin.ecommerce.orders.messages', $this->order));
    }

    public function test_seller_gets_the_latest_messages_on_the_first_page(): void
    {
        $this->assertNewestFirst($this->seller, route('seller.orders.messages', $this->order->id));
    }
}
