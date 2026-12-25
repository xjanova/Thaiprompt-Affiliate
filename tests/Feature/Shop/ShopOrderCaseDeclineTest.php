<?php

namespace Tests\Feature\Shop;

use App\Exceptions\ShopException;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderTrackingHistory;
use App\Models\ShopOrderCase;
use App\Models\User;
use App\Services\FreshMarketService;
use App\Services\Shop\SellerOrderService;
use App\Support\Shop\ShopDeclineReasons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsDeclineWorld;
use Tests\TestCase;

/**
 * ⚖️ ร้านปฏิเสธ/ยกเลิกออเดอร์ที่ลูกค้าจ่ายเงินแล้ว (2026-12-23) — ต้องใช้ MySQL
 *
 * - ทุกช่องทาง (เว็บ 2 · แอป 2 · endpoint ตลาดไทยพร้อมรุ่นเก่า) ไม่มีเหตุผล = ยกเลิกไม่ได้ ออเดอร์/เงินไม่เปลี่ยน
 * - มีเหตุผล = ยกเลิก + คืนเงินเต็ม + เปิดเรื่องให้แอดมิน 1 เรื่อง · กดซ้ำไม่คืนซ้ำ ไม่เปิดเรื่องซ้ำ
 * - ยังไม่จ่าย / ผู้ซื้อยกเลิก / แอดมินยกเลิก = ไม่เปิดเรื่อง
 * - บันทึกเรื่องไม่ได้ = ลูกค้ายังได้เงินคืน
 */
#[Group('shop')]
class ShopOrderCaseDeclineTest extends TestCase
{
    use BuildsDeclineWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Cache::flush();
        $this->declineWorld();
    }

    // =====================================================
    // ร้าน e-commerce
    // =====================================================

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function badReasons(): array
    {
        return [
            'ไม่ส่งอะไรเลย' => [[], 'กรุณาระบุเหตุผลที่ยกเลิก'],
            'ช่องว่าง' => [['reason' => '   '], 'กรุณาระบุเหตุผลที่ยกเลิก'],
            'รหัสแปลก' => [['reason_code' => 'because'], 'เหตุผลที่เลือกไม่ถูกต้อง กรุณาเลือกใหม่'],
            'เหตุผลอื่นแต่ไม่พิมพ์' => [['reason_code' => 'other'], 'กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร'],
            'เหตุผลอื่นสั้นไป' => [['reason_code' => 'other', 'reason' => 'งด'], 'กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร'],
            'แอปรุ่นเก่าส่งแต่ป้าย' => [['reason' => 'เหตุผลอื่น'], 'กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร'],
        ];
    }

    /**
     * @param  array<string, string>  $body
     */
    #[DataProvider('badReasons')]
    public function test_no_channel_declines_a_paid_order_without_a_real_reason(array $body, string $message): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $shop = $this->freshShop();
        $fresh = $this->freshOrder($shop);
        $body += ['action' => 'cancel'];

        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", $body)->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonPath('message', $message);
        $this->app['auth']->forgetGuards();
        $this->actingAs($seller)->from(route('seller.orders.show', $order->id))->post(route('seller.orders.action', $order->id), $body)
            ->assertRedirect(route('seller.orders.show', $order->id));

        Sanctum::actingAs($shop->user);
        $this->postJson("/api/v1/fresh-market/seller/orders/{$fresh->id}/action", $body)->assertStatus(422)->assertJsonPath('message', $message);
        $this->putJson("/api/v1/fresh-market/orders/{$fresh->id}/status", $body)->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->actingAs($shop->user)->from(route('taladsod.seller.orders.show', $fresh))->put(route('taladsod.seller.orders.status', $fresh), $body)
            ->assertRedirect(route('taladsod.seller.orders.show', $fresh));

        $this->assertSame(['paid', 'paid'], [$order->fresh()->status, $order->fresh()->payment_status]);
        $this->assertSame([FreshMarketOrder::STATUS_PENDING, 'paid'], [$fresh->fresh()->order_status, $fresh->fresh()->payment_status]);
        $this->assertSame(0, ShopOrderCase::count());
    }

    public function test_app_decline_refunds_in_full_opens_one_case_and_a_second_tap_changes_nothing(): void
    {
        [$seller, $store] = $this->onlineShop();
        $buyer = $this->makeBuyer(50);
        $order = $this->paidOrder($seller, $store, $buyer, ['paid_at' => now()->subMinutes(12)]);

        Sanctum::actingAs($seller);
        $body = ['action' => 'cancel', 'reason_code' => 'out_of_stock', 'reason' => 'เหลือชิ้นเดียว แตก'];
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", $body)->assertOk();
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", $body)->assertStatus(409);

        $order->refresh();
        $this->assertSame(['refunded', 'refunded'], [$order->status, $order->payment_status]);
        $this->assertSame(250.0, $this->balanceOf($buyer), 'คืนเต็ม 200 ครั้งเดียว');

        $case = $this->caseOf($order);
        $this->assertSame([ShopOrderCase::KIND_DECLINED, ShopOrderCase::STATUS_OPEN, 'app'], [$case->kind, $case->status, $case->channel]);
        $this->assertSame(['out_of_stock', 'เหลือชิ้นเดียว แตก', 'สินค้าหมด - เหลือชิ้นเดียว แตก'], [$case->reason_code, $case->reason_text, $case->reasonDisplay()]);
        $this->assertSame([(int) $seller->id, (int) $store->id, (int) $buyer->id, 200.0, 12], [
            (int) $case->seller_user_id, (int) $case->vendor_store_id, (int) $case->buyer_id, (float) $case->amount, (int) $case->waited_minutes,
        ]);
        $this->assertNotNull($case->opened_at);

        // ลูกค้าเห็นเหตุผล และประวัติออเดอร์บอกว่าใครยกเลิก
        $notice = $this->lastNotice($buyer, 'shop_order');
        $this->assertNotNull($notice);
        $this->assertStringContainsString('เหตุผลจากร้าน: สินค้าหมด - เหลือชิ้นเดียว แตก', $notice->message);
        $this->assertSame((int) $seller->id, (int) OrderTrackingHistory::where('order_id', $order->id)->where('status', 'refunded')->where('created_by_type', 'seller')->value('created_by'));
    }

    public function test_web_form_shows_the_warning_and_the_shared_list_then_opens_a_case(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $url = route('seller.orders.show', $order->id);

        $this->actingAs($seller)->get($url)->assertOk()
            ->assertSee(ShopDeclineReasons::PAID_WARNING)
            ->assertSee('value="cannot_deliver"', false)
            ->assertSee('name="reason_code"', false);

        // พิมพ์สั้นไป → กลับมาหน้าเดิม ข้อความผิดอยู่ที่ช่อง ค่าที่กรอกยังอยู่
        $this->from($url)->post(route('seller.orders.action', $order->id), ['action' => 'cancel', 'reason_code' => 'other', 'reason' => 'งด'])
            ->assertRedirect($url)->assertSessionHasErrors('reason');
        $this->get($url)->assertSee('กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร')->assertSee('งด</textarea>', false);

        $this->from($url)->post(route('seller.orders.action', $order->id), ['action' => 'cancel', 'reason_code' => 'other', 'reason' => '<b>ไฟดับทั้งซอย</b>'])
            ->assertRedirect($url)->assertSessionHas('success');

        $case = $this->caseOf($order);
        $this->assertSame(['web', 'other', '<b>ไฟดับทั้งซอย</b>'], [$case->channel, $case->reason_code, $case->reason_text]);

        // หน้าออเดอร์ลิงก์ไปเรื่อง + ข้อความของร้านไม่กลายเป็น HTML
        $this->get($url)->assertOk()->assertSee(route('seller.order-cases.index').'#case-'.$case->id, false)->assertDontSee('<b>ไฟดับ', false);
    }

    public function test_unpaid_buyer_and_admin_cancellations_open_no_case(): void
    {
        [$seller, $store] = $this->onlineShop();
        $unpaid = $this->paidOrder($seller, $store, null, ['status' => 'pending', 'payment_status' => 'pending', 'payment_method' => 'cod', 'paid_at' => null]);
        $byBuyer = $this->paidOrder($seller, $store);
        $byAdmin = $this->paidOrder($seller, $store);

        // หน้าออเดอร์ที่ยังไม่จ่ายไม่ขู่เรื่องดาว แต่ยังต้องมีเหตุผล
        $this->actingAs($seller)->get(route('seller.orders.show', $unpaid->id))->assertOk()->assertDontSee(ShopDeclineReasons::PAID_WARNING);
        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$unpaid->id}/action", ['action' => 'cancel'])->assertStatus(422);
        $this->postJson("/api/v1/seller/orders/{$unpaid->id}/action", ['action' => 'cancel', 'reason_code' => 'out_of_stock'])->assertOk();
        $this->assertSame('cancelled', $unpaid->fresh()->status);

        $byBuyer->cancel('เปลี่ยนใจ');
        $byAdmin->cancel('แอดมินยกเลิกให้', $this->admin()->id);

        $fresh = $this->freshOrder($this->freshShop());
        app(FreshMarketService::class)->cancelOrder($fresh, 'แอดมินยกเลิก', 'admin', $this->admin());

        $this->assertSame('refunded', $byAdmin->fresh()->payment_status);
        $this->assertSame(0, ShopOrderCase::count());
    }

    public function test_cancel_after_accepting_is_a_different_kind_and_a_shipped_order_cannot_be_cancelled(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $service = app(SellerOrderService::class);

        $service->perform($order, $seller, 'confirm', ['channel' => 'app']);
        $service->perform($order->fresh(), $seller, 'cancel', ['reason_code' => 'customer_asked', 'channel' => 'app']);
        $this->assertSame(ShopOrderCase::KIND_CANCELLED_AFTER_ACCEPT, $this->caseOf($order)->kind);

        // หน้าจอเก่าค้างอยู่: ออเดอร์ในมือยังเป็น "จ่ายแล้ว" แต่ในฐานข้อมูลส่งของไปแล้ว → ตรวจซ้ำหลังล็อก ไม่คืนเงิน
        $buyer = $this->makeBuyer(0);
        $stale = $this->paidOrder($seller, $store, $buyer);
        Order::whereKey($stale->id)->update(['status' => 'shipped']);
        OrderItem::where('order_id', $stale->id)->update(['status' => 'shipped']);

        try {
            $service->perform($stale, $seller, 'cancel', ['reason_code' => 'out_of_stock']);
            $this->fail('ออเดอร์ที่ส่งของแล้วต้องยกเลิกไม่ได้');
        } catch (ShopException $e) {
            $this->assertSame(409, $e->httpStatus);
        }
        $this->assertSame([0.0, 'paid', 1], [$this->balanceOf($buyer), $stale->fresh()->payment_status, ShopOrderCase::count()]);
    }

    public function test_refund_goes_through_even_when_the_case_cannot_be_saved(): void
    {
        [$seller, $store] = $this->onlineShop();
        $buyer = $this->makeBuyer(0);
        $order = $this->paidOrder($seller, $store, $buyer);
        $shop = $this->freshShop();
        $freshBuyer = $this->verified($this->makeBuyer(500));
        $fresh = $this->freshOrder($shop, $freshBuyer);
        ShopOrderCase::creating(fn () => throw new \RuntimeException('เขียนเรื่องไม่ได้'));

        try {
            app(SellerOrderService::class)->perform($order, $seller, 'cancel', ['reason_code' => 'out_of_stock', 'channel' => 'app']);
            app(FreshMarketService::class)->applyAction($fresh, 'cancel', 'seller', $shop->user, ['reason_code' => 'too_busy', 'channel' => 'app']);
        } finally {
            ShopOrderCase::flushEventListeners();
        }

        $this->assertSame(['refunded', 200.0], [$order->fresh()->payment_status, $this->balanceOf($buyer)]);
        $this->assertSame(['refunded', 500.0], [$fresh->fresh()->payment_status, $this->balanceOf($freshBuyer)]);
        $this->assertSame(0, ShopOrderCase::count());
    }

    // =====================================================
    // ตลาดไทยพร้อม
    // =====================================================

    public function test_fresh_market_channels_decline_with_a_reason_and_refund_in_full(): void
    {
        $shop = $this->freshShop();
        $decline = [
            'app' => function (FreshMarketOrder $order) use ($shop) {
                Sanctum::actingAs($shop->user);
                $url = "/api/v1/fresh-market/seller/orders/{$order->id}/action";
                $this->postJson($url, ['action' => 'cancel', 'reason_code' => 'too_busy'])->assertOk();
                $this->postJson($url, ['action' => 'cancel', 'reason_code' => 'too_busy']); // กดซ้ำ
                $this->app['auth']->forgetGuards();
            },
            // แอปรุ่นเก่า: ส่งแต่ข้อความของปุ่มเดิม
            'legacy' => function (FreshMarketOrder $order) use ($shop) {
                Sanctum::actingAs($shop->user);
                $this->putJson("/api/v1/fresh-market/orders/{$order->id}/status", ['action' => 'cancel', 'cancel_reason' => 'ของหมด'])->assertOk();
                $this->app['auth']->forgetGuards();
            },
            'web' => function (FreshMarketOrder $order) use ($shop) {
                $this->actingAs($shop->user)->put(route('taladsod.seller.orders.status', $order), ['action' => 'cancel', 'reason_code' => 'closing_soon', 'reason' => 'ฝนตกหนัก', 'return_to' => 'list'])
                    ->assertRedirect(route('taladsod.seller.orders'));
            },
        ];
        $expected = ['app' => ['too_busy', 'ออเดอร์เยอะ ทำไม่ทัน'], 'legacy' => ['out_of_stock', 'ของหมด'], 'web' => ['closing_soon', 'ร้านปิดหรือใกล้ปิดแล้ว - ฝนตกหนัก']];

        foreach ($decline as $channel => $act) {
            $buyer = $this->verified($this->makeBuyer(500));
            $order = $this->freshOrder($shop, $buyer);
            $this->assertSame(400.0, $this->balanceOf($buyer));

            $act($order);

            $order->refresh();
            $this->assertSame([FreshMarketOrder::STATUS_CANCELLED, 'refunded', 'seller', $expected[$channel][1]], [
                $order->order_status, $order->payment_status, $order->cancelled_by, $order->cancel_reason,
            ], $channel);
            $this->assertSame(500.0, $this->balanceOf($buyer), $channel);

            $case = $this->caseOf($order);
            $this->assertSame([ShopOrderCase::STATUS_OPEN, ShopOrderCase::KIND_DECLINED, $expected[$channel][0], 100.0, (int) $shop->id], [
                $case->status, $case->kind, $case->reason_code, (float) $case->amount, (int) $case->fresh_market_seller_id,
            ], $channel);
            $this->assertStringContainsString($expected[$channel][1], (string) $this->lastNotice($buyer, 'fresh_market_order')?->message, $channel);
        }
        $this->assertSame(3, ShopOrderCase::count());
    }

    public function test_fresh_market_pages_use_the_shared_list_and_link_the_case(): void
    {
        $shop = $this->freshShop();
        $order = $this->freshOrder($shop);
        $detail = route('taladsod.seller.orders.show', $order);
        $this->actingAs($shop->user);

        foreach ([$detail, route('taladsod.seller.orders')] as $url) {
            $this->get($url)->assertOk()->assertSee(ShopDeclineReasons::PAID_WARNING)->assertSee('value="customer_unreachable"', false);
        }

        // เหตุผลสั้นไป: หน้ารายละเอียดเปิดกล่องเดิมให้แก้ต่อ
        $this->from($detail)->put(route('taladsod.seller.orders.status', $order), ['action' => 'cancel', 'reason_code' => 'other', 'reason' => 'งด'])
            ->assertRedirect($detail)->assertSessionHasErrors('reason');
        $this->get($detail)->assertSee('กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร')->assertSee('งด</textarea>', false)->assertSee('cancelOpen', false);

        $this->from($detail)->put(route('taladsod.seller.orders.status', $order), ['action' => 'cancel', 'reason_code' => 'technical'])->assertSessionHasNoErrors();
        $this->get($detail)->assertOk()->assertSee(route('taladsod.seller.order-cases').'#case-'.$this->caseOf($order)->id, false);
    }

    public function test_only_the_shop_that_owns_the_order_can_decline_it(): void
    {
        [$seller, $store] = $this->onlineShop();
        $order = $this->paidOrder($seller, $store);
        $fresh = $this->freshOrder($this->freshShop());
        [$otherSeller] = $this->onlineShop();
        $otherShop = $this->freshShop();
        $body = ['action' => 'cancel', 'reason_code' => 'out_of_stock'];

        Sanctum::actingAs($otherSeller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", $body)->assertStatus(404);
        Sanctum::actingAs($otherShop->user);
        $this->assertContains($this->postJson("/api/v1/fresh-market/seller/orders/{$fresh->id}/action", $body)->status(), [403, 404]);
        Sanctum::actingAs(User::factory()->create());
        $this->assertContains($this->postJson("/api/v1/fresh-market/seller/orders/{$fresh->id}/action", $body)->status(), [403, 404]);

        $this->assertSame(['paid', 'paid', 0], [$order->fresh()->payment_status, $fresh->fresh()->payment_status, ShopOrderCase::count()]);
    }
}
