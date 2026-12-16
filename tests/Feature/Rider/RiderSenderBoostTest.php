<?php

namespace Tests\Feature\Rider;

use App\Models\Notification as InAppNotification;
use App\Models\Order;
use App\Models\RiderJob;
use App\Models\User;
use App\Services\RiderDispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ขนาดของ + โบนัสรายออเดอร์ที่ร้านเติมเอง (2026-12-16)
 *
 * เจ้าของ: "ถ้าเป็นของชิ้นใหญ่ ผู้ให้ส่งต้องกดเพิ่มโบนัสให้เอง ไม่งั้นอาจไม่มีไรเดอร์รับงาน"
 *
 *   - เรียกไรเดอร์พร้อมขนาด + โบนัส → งานได้ขนาด/โบนัส ไรเดอร์เห็นใน API
 *   - เพิ่มโบนัสระหว่างรอ → งาน + ออเดอร์อัปเดต · แจ้งไรเดอร์ใหม่ (ล้าง candidate) · กดซ้ำค่าเดิมไม่ทำซ้ำ
 *   - เพดาน: ไม่เกิน rider.max_order_bonus และรายได้สุทธิร้าน · ลดโบนัสไม่ได้
 *   - ออเดอร์ที่ไม่ใช่เงินพัก (หักเงินร้านไม่ได้) → เพิ่มโบนัสไม่ได้
 *   - คนอื่น (ผู้ซื้อ) เพิ่มโบนัสไม่ได้ · มีไรเดอร์รับแล้วเพิ่มไม่ได้
 *   - รอเกินกำหนด → แจ้งร้านครั้งเดียว
 */
#[Group('rider')]
class RiderSenderBoostTest extends TestCase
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
    }

    /**
     * ออเดอร์ไรเดอร์แบบเงินพัก จ่ายแล้ว รายได้ร้าน 300
     *
     * @return array{0: User, 1: Order, 2: User}
     */
    private function makeDeferredRiderOrder(array $overrides = []): array
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $product = $this->makeProduct($seller, $store, ['price' => 300]);
        $buyer = $this->makeBuyer();
        $address = $this->makeAddress($buyer, true);

        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], array_merge([
            'store_id' => $store->id,
            'status' => 'paid',
            'payment_status' => 'paid',
            'payment_method' => 'wallet',
            'paid_at' => now(),
            'delivery_method' => 'rider',
            'shipping_fee' => 45,
            'total_amount' => 345,
            'shipping_address_id' => $address->id,
            'shipping_address_snapshot' => $address->toSnapshot(),
            'settlement_deferred' => true,
            'seller_earning' => 300,
            'rider_bonus_amount' => 0,
            'delivery_subsidy_amount' => 0,
        ], $overrides));

        return [$seller, $order, $buyer];
    }

    public function test_request_rider_with_size_and_bonus_reaches_rider_api(): void
    {
        [$seller, $order] = $this->makeDeferredRiderOrder();
        Sanctum::actingAs($seller);

        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.can_boost', true)
            ->assertJsonPath('data.rider_boost.max_bonus', 200)
            ->assertJsonPath('data.rider_boost.job_open', false);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'package_size' => 'large',
            'rider_bonus' => 50,
        ])->assertOk()->assertJsonPath('data.rider.status', 'pending');

        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('large', $job->package_size);
        $this->assertEquals(50.0, (float) $job->shop_bonus);
        $this->assertEquals(50.0, (float) $order->fresh()->rider_bonus_amount);
        $this->assertSame('large', $order->fresh()->rider_package_size);

        $summary = $job->fresh()->toApiSummary();
        $this->assertSame('large', $summary['package_size']);
        $this->assertSame('ของชิ้นใหญ่/หนัก', $summary['package_size_text']);
        $this->assertFalse($summary['bonus_raised']);
        $this->assertEquals(50.0, (float) $summary['earnings_breakdown']['shop_bonus']);
    }

    public function test_boost_raises_bonus_rebroadcasts_and_is_idempotent(): void
    {
        [$seller, $order] = $this->makeDeferredRiderOrder();
        Sanctum::actingAs($seller);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider'])->assertOk();
        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('small', $job->package_size);

        // จำลองว่าเคยแจ้งไรเดอร์ไปแล้ว → เพิ่มโบนัสต้องล้างรายชื่อให้แจ้งใหม่
        $job->forceFill(['candidate_riders' => [999001], 'dispatch_type' => 'broadcast'])->save();
        $roundBefore = (int) $job->fresh()->dispatch_round;

        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.job_open', true)
            ->assertJsonFragment(['boost_rider']);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'boost_rider',
            'package_size' => 'medium',
            'rider_bonus' => 30,
        ])->assertOk();

        $job->refresh();
        $this->assertEquals(30.0, (float) $job->shop_bonus);
        $this->assertSame('medium', $job->package_size);
        $this->assertSame(1, (int) $job->bonus_raise_count);
        $this->assertNotNull($job->bonus_raised_at);
        $this->assertNotContains(999001, array_map('intval', $job->candidate_riders ?? []), 'ล้างรายชื่อเดิม ให้แจ้งไรเดอร์ใหม่');
        $this->assertSame($roundBefore + 1, (int) $job->dispatch_round, 'กระจายงานใหม่ 1 รอบ');
        $this->assertEquals(30.0, (float) $order->fresh()->rider_bonus_amount, 'ออเดอร์ล็อกโบนัสเดียวกับงาน (หักร้านตอนแบ่งเงิน)');

        // กดซ้ำค่าเดิม → ไม่นับเพิ่ม ไม่กระจายซ้ำ
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'boost_rider',
            'rider_bonus' => 30,
        ])->assertOk();
        $job->refresh();
        $this->assertSame(1, (int) $job->bonus_raise_count);
        $this->assertSame($roundBefore + 1, (int) $job->dispatch_round);

        // ลดโบนัสไม่ได้
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'boost_rider',
            'rider_bonus' => 10,
        ])->assertStatus(422);
        $this->assertEquals(30.0, (float) $job->fresh()->shop_bonus);
    }

    public function test_boost_is_capped_by_order_limit_and_shop_net(): void
    {
        // รายได้ร้าน 300 แต่เพดานต่อออเดอร์ 200
        [$seller, $order] = $this->makeDeferredRiderOrder();
        Sanctum::actingAs($seller);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_bonus' => 250,
        ])->assertStatus(422)->assertJsonPath('code', 'ACTION_NOT_ALLOWED');
        $this->assertSame(0, RiderJob::forSource($order)->count(), 'เกินเพดาน = ไม่สร้างงาน');

        // รายได้ร้านแค่ 60 (หักค่าส่งที่ร้านออกให้ 20) → งบโบนัส 40
        [$seller2, $order2] = $this->makeDeferredRiderOrder(['seller_earning' => 60, 'delivery_subsidy_amount' => 20]);
        Sanctum::actingAs($seller2);

        $this->getJson("/api/v1/seller/orders/{$order2->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.max_bonus', 40);

        $this->postJson("/api/v1/seller/orders/{$order2->id}/action", ['action' => 'request_rider'])->assertOk();
        $this->postJson("/api/v1/seller/orders/{$order2->id}/action", [
            'action' => 'boost_rider',
            'rider_bonus' => 41,
        ])->assertStatus(422);
        $this->postJson("/api/v1/seller/orders/{$order2->id}/action", [
            'action' => 'boost_rider',
            'rider_bonus' => 40,
        ])->assertOk();
        $this->assertEquals(40.0, (float) RiderJob::forSource($order2)->firstOrFail()->shop_bonus);
    }

    public function test_non_deferred_order_cannot_add_bonus_but_can_set_size(): void
    {
        // COD = ไม่ใช่เงินพัก → ระบบหักเงินร้านไม่ได้ แพลตฟอร์มต้องออกแทน → ห้ามเพิ่มโบนัส
        [$seller, $order] = $this->makeDeferredRiderOrder([
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_method' => 'cod',
            'paid_at' => null,
            'settlement_deferred' => false,
        ]);
        Sanctum::actingAs($seller);

        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.can_boost', false);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'package_size' => 'large',
            'rider_bonus' => 20,
        ])->assertStatus(422);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'package_size' => 'large',
        ])->assertOk();

        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertSame('large', $job->package_size);
        $this->assertEquals(0.0, (float) $job->shop_bonus);

        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonMissing(['boost_rider']);
    }

    public function test_only_sender_can_boost_and_not_after_rider_accepted(): void
    {
        [$seller, $order, $buyer] = $this->makeDeferredRiderOrder();
        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider'])->assertOk();
        $job = RiderJob::forSource($order)->firstOrFail();

        $boost = app(\App\Services\Rider\RiderSenderBoostService::class);

        try {
            $boost->boost($job, $buyer, null, 30);
            $this->fail('ผู้ซื้อต้องเพิ่มโบนัสไม่ได้');
        } catch (\App\Exceptions\RiderJobException $e) {
            $this->assertSame('BOOST_NOT_ALLOWED', $e->errorCode);
            $this->assertSame(403, $e->httpStatus);
        }

        // ไรเดอร์รับงานแล้ว → เพิ่มไม่ได้
        RiderJob::whereKey($job->id)->update(['status' => 'accepted']);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'boost_rider',
            'rider_bonus' => 30,
        ])->assertStatus(409);

        try {
            $boost->boost($job->fresh(), $seller, null, 30);
            $this->fail('มีไรเดอร์รับแล้วต้องเพิ่มโบนัสไม่ได้');
        } catch (\App\Exceptions\RiderJobException $e) {
            $this->assertSame('BOOST_NOT_ALLOWED', $e->errorCode);
        }
        $this->assertEquals(0.0, (float) $job->fresh()->shop_bonus);
    }

    public function test_failed_dispatch_restores_previous_size_and_bonus(): void
    {
        [$seller, $order] = $this->makeDeferredRiderOrder(['rider_bonus_amount' => 10]);
        Sanctum::actingAs($seller);

        // สร้างงานไม่สำเร็จ (เช่น นอกพื้นที่) → โบนัส/ขนาดที่เพิ่งตั้งต้องไม่ค้างบนออเดอร์
        $this->partialMock(RiderDispatchService::class, function ($mock) {
            $mock->shouldReceive('createJobForSource')->andThrow(\App\Exceptions\RiderJobException::sourceNotDispatchable());
        });

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'package_size' => 'large',
            'rider_bonus' => 60,
        ])->assertStatus(422);

        $fresh = $order->fresh();
        $this->assertEquals(10.0, (float) $fresh->rider_bonus_amount);
        $this->assertNull($fresh->rider_package_size);
    }

    public function test_sweep_nudges_sender_once_after_waiting(): void
    {
        [$seller, $order, $buyer] = $this->makeDeferredRiderOrder();
        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'package_size' => 'large',
        ])->assertOk();
        $job = RiderJob::forSource($order)->firstOrFail();

        $countNudges = fn () => InAppNotification::query()
            ->where('type', 'delivery_update')
            ->where('data', 'like', '%boost_suggest%')
            ->get();

        // ยังไม่ครบเวลา → ไม่แจ้ง
        app(RiderDispatchService::class)->sweepPending();
        $this->assertCount(0, $countNudges());

        // รอครบ 6 นาที → แจ้งร้าน (ไม่ใช่ผู้ซื้อ) ครั้งเดียว
        RiderJob::whereKey($job->id)->update(['search_started_at' => now()->subMinutes(6), 'created_at' => now()->subMinutes(6)]);
        app(RiderDispatchService::class)->sweepPending();
        app(RiderDispatchService::class)->sweepPending();

        $nudges = $countNudges();
        $this->assertCount(1, $nudges);
        $this->assertSame((int) $seller->id, (int) $nudges->first()->user_id);
        $this->assertStringContainsString('แนะนำโบนัส ฿50', $nudges->first()->message);
        $this->assertNotNull($job->fresh()->boost_nudged_at);
    }
}
