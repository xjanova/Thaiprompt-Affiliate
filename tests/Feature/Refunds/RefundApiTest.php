<?php

namespace Tests\Feature\Refunds;

use App\Models\OrderRefund;
use App\Models\OrderRefundRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Services\OrderDistributionService;
use App\Services\Refunds\RefundRequestService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\Feature\Money\MoneyTestCase;
use Tests\Feature\Refunds\Concerns\BuildsFreshMarketRefundWorld;

/**
 * 💸 คืนเงินผ่าน HTTP: แอปแอดมิน (/api/admin/refunds/*) + แอปผู้ซื้อ/ร้าน (/api/v1/refunds/*, /api/v1/seller/refunds/*)
 *
 * สิทธิ์: ไม่ใช่แอดมิน = 403 · ร้านอื่น = 403 · ผู้ซื้ออนุมัติเอง/แอดมินอนุมัติคำขอของตัวเองไม่ได้
 * ร้านคืนเองหลังปล่อยเงิน = ส่งคำขอให้แอดมิน (202) · รูปประกอบรับเฉพาะ jpg/png/webp
 */
#[Group('refunds')]
class RefundApiTest extends MoneyTestCase
{
    use BuildsAdminAppWorld;
    use BuildsFreshMarketRefundWorld;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->setUpFreshMarketRefundWorld();
    }

    public function test_admin_api_preview_and_idempotent_partial_refund(): void
    {
        $listing = $this->makeListing(50);
        $order = $this->handOver($this->placeOrder([[$listing, 2]]));
        $this->actAs($this->makeAdmin());

        $this->getJson('/api/admin/refunds/orders/fresh_market/'.$order->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.refundable', true)
            ->assertJsonPath('data.lines.0.remaining_quantity', 2)
            ->assertJsonPath('data.goods_remaining', 100.0);

        $body = ['lines' => [['item_id' => $this->itemId($order, 0), 'quantity' => 1]], 'reason' => 'ผักเน่า 1 กำ', 'idempotency_key' => 'admin-app-1'];
        $first = $this->postJson('/api/admin/refunds/orders/fresh_market/'.$order->id, $body)
            ->assertCreated()
            ->assertJsonPath('data.refund.total_amount', 50.0)
            ->assertJsonPath('data.refund.money.gp_reversed', 5.0)
            ->assertJsonPath('data.replayed', false);

        $this->postJson('/api/admin/refunds/orders/fresh_market/'.$order->id, $body)
            ->assertOk()
            ->assertJsonPath('data.refund.id', $first->json('data.refund.id'))
            ->assertJsonPath('data.replayed', true);

        $this->assertSame(950.0, $this->balanceOf($this->buyer));

        // เกินจำนวน → 422 ข้อความไทย
        $this->postJson('/api/admin/refunds/orders/fresh_market/'.$order->id, ['lines' => [['item_id' => $this->itemId($order, 0), 'quantity' => 5]], 'reason' => 'ทดสอบเกิน'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'OVER_QUANTITY');
    }

    public function test_non_admin_cannot_use_admin_refund_api(): void
    {
        $listing = $this->makeListing(50);
        $order = $this->handOver($this->placeOrder([[$listing, 1]]));

        $this->actAs($this->makeMember());
        $this->postJson('/api/admin/refunds/orders/fresh_market/'.$order->id, ['lines' => [['item_id' => $this->itemId($order, 0), 'quantity' => 1]], 'reason' => 'ลองคืน'])
            ->assertForbidden();

        $this->assertSame(0, OrderRefund::count());
    }

    public function test_buyer_request_with_photo_is_approved_by_the_seller_before_release(): void
    {
        $listing = $this->makeListing(40);
        $order = $this->handOver($this->placeOrder([[$listing, 2]]));

        Sanctum::actingAs($this->buyer);
        $created = $this->post('/api/v1/refunds/requests', [
            'channel' => 'fresh_market',
            'order_id' => $order->id,
            'reason' => 'ผักเหี่ยว 1 ถุง',
            'lines' => [['item_id' => $this->itemId($order, 0), 'quantity' => 1]],
            'photo' => UploadedFile::fake()->image('wilted.jpg', 400, 300),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.has_photo', true);
        $requestId = (int) $created->json('data.id');

        // ยื่นซ้ำระหว่างรอ → 409
        $this->postJson('/api/v1/refunds/requests', ['channel' => 'fresh_market', 'order_id' => $order->id, 'reason' => 'ขอซ้ำอีกครั้ง'])
            ->assertStatus(409)->assertJsonPath('code', 'REQUEST_EXISTS');

        // ผู้ซื้อกดอนุมัติเองไม่ได้ (ไม่ใช่ร้าน)
        $this->postJson('/api/v1/seller/refunds/requests/'.$requestId.'/approve')->assertForbidden();

        $photoPath = OrderRefundRequest::findOrFail($requestId)->photo_path;
        Storage::disk(RefundRequestService::PHOTO_DISK)->assertExists($photoPath);

        Sanctum::actingAs($this->sellerUser);
        $this->getJson('/api/v1/seller/refunds/requests')->assertOk()->assertJsonPath('data.total', 1);
        $this->get('/api/v1/refunds/requests/'.$requestId.'/photo')->assertOk();
        $this->postJson('/api/v1/seller/refunds/requests/'.$requestId.'/approve', ['note' => 'ขออภัยครับ'])
            ->assertOk()
            ->assertJsonPath('data.escalated', false)
            ->assertJsonPath('data.request.status', 'approved')
            ->assertJsonPath('data.refund.total_amount', 40.0);

        $this->assertSame(960.0, $this->balanceOf($this->buyer));

        // คนอื่นเปิดรูปไม่ได้
        Sanctum::actingAs(User::factory()->create());
        $this->get('/api/v1/refunds/requests/'.$requestId.'/photo', ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_non_image_photo_is_rejected(): void
    {
        $listing = $this->makeListing(40);
        $order = $this->handOver($this->placeOrder([[$listing, 1]]));

        Sanctum::actingAs($this->buyer);
        $this->post('/api/v1/refunds/requests', [
            'channel' => 'fresh_market',
            'order_id' => $order->id,
            'reason' => 'ส่งไฟล์ผิดประเภท',
            'photo' => UploadedFile::fake()->create('evidence.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->assertSame(0, OrderRefundRequest::count());
    }

    public function test_seller_refund_after_release_escalates_to_admin_who_approves(): void
    {
        $listing = $this->makeListing(50);
        $order = $this->complete($this->handOver($this->placeOrder([[$listing, 2]])));
        $this->assertSame(90.0, $this->balanceOf($this->sellerUser));

        Sanctum::actingAs($this->sellerUser);
        $escalated = $this->postJson('/api/v1/seller/refunds/fresh_market/'.$order->id, [
            'lines' => [['item_id' => $this->itemId($order, 0), 'quantity' => 1]],
            'reason' => 'ลูกค้าแจ้งของเสีย',
        ])->assertStatus(202)->assertJsonPath('data.escalated', true)->assertJsonPath('data.request.status', 'escalated');
        $this->assertSame(0, OrderRefund::count(), 'ยังไม่มีเงินขยับจนแอดมินอนุมัติ');

        $admin = $this->actAs($this->makeAdmin());
        $this->getJson('/api/admin/refunds/requests?status=open')->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.requested_role', 'seller');

        $this->postJson('/api/admin/refunds/requests/'.$escalated->json('data.request.id').'/approve', ['note' => 'ตรวจแล้ว'])
            ->assertOk()
            ->assertJsonPath('data.request.status', 'approved')
            ->assertJsonPath('data.refund.total_amount', 50.0)
            ->assertJsonPath('data.refund.phase', OrderRefund::PHASE_AFTER_RELEASE);

        $this->assertSame(950.0, $this->balanceOf($this->buyer), '1000 − 100 + คืน 50');
        $this->assertSame(45.0, $this->balanceOf($this->sellerUser), '90 − (50 − GP 5)');
        $this->assertSame('approved', OrderRefundRequest::where('requested_role', 'seller')->value('status'));
        $this->assertNotNull($admin);

        // รายได้ร้านในแอป: net หักส่วนที่คืนแล้ว + บล็อก refunds
        Sanctum::actingAs($this->sellerUser);
        $this->getJson('/api/v1/fresh-market/seller/earnings')->assertOk()
            ->assertJsonPath('data.periods.all.net', 45)
            ->assertJsonPath('data.refunds.orders', 1)
            ->assertJsonPath('data.refunds.refunded_all', 50)
            ->assertJsonPath('data.recent_completed.0.refund_status', 'partial');
        $this->getJson('/api/v1/fresh-market/seller/orders/'.$order->id)->assertOk()
            ->assertJsonPath('data.partially_refunded', true)
            ->assertJsonPath('data.items.0.refunded_quantity', 1);
    }

    public function test_seller_of_another_store_gets_403_and_admin_cannot_approve_own_request(): void
    {
        $listing = $this->makeListing(50);
        $order = $this->handOver($this->placeOrder([[$listing, 1]]));

        $otherSeller = User::factory()->create();
        Sanctum::actingAs($otherSeller);
        $this->getJson('/api/v1/seller/refunds/fresh_market/'.$order->id)->assertForbidden();
        $this->postJson('/api/v1/seller/refunds/fresh_market/'.$order->id, ['lines' => [['item_id' => $this->itemId($order, 0), 'quantity' => 1]], 'reason' => 'แอบคืน'])
            ->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

        // ผู้ซื้อที่เป็นแอดมินด้วย → อนุมัติคำขอของตัวเองไม่ได้
        $this->buyer->forceFill(['role' => 'admin'])->save();
        $request = app(RefundRequestService::class)->createForBuyer($this->buyer, 'fresh_market', (int) $order->id, ['reason' => 'ขอคืนเงินทั้งหมด']);
        $this->actAs($this->buyer->fresh());
        $this->postJson('/api/admin/refunds/requests/'.$request->id.'/approve')->assertForbidden()->assertJsonPath('error_code', 'SELF_APPROVAL');

        $this->assertSame(0, OrderRefund::count());
    }

    public function test_admin_web_form_refunds_lines_once_and_order_page_shows_history(): void
    {
        $listing = $this->makeListing(50);
        $order = $this->handOver($this->placeOrder([[$listing, 2]]));
        $admin = $this->makeAdmin();
        $itemId = $this->itemId($order, 0);

        $this->actingAs($admin)->get(route('admin.fresh-market.orders.show', $order))
            ->assertOk()->assertSee('คืนเงินบางรายการ / คืนส่วนที่เหลือ')->assertSee('name="qty['.$itemId.']"', false);

        $form = ['qty' => [$itemId => 1], 'reason' => 'ผักช้ำ 1 กำ', 'idempotency_key' => 'web-form-1'];
        $this->actingAs($admin)->post(route('admin.refunds.store', ['fresh_market', $order->id]), $form)
            ->assertRedirect()->assertSessionHas('success');
        // กดส่งฟอร์มซ้ำ (key เดิม) → ไม่คืนซ้ำ
        $this->actingAs($admin)->post(route('admin.refunds.store', ['fresh_market', $order->id]), $form)
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, OrderRefund::count());
        $this->assertSame(950.0, $this->balanceOf($this->buyer));

        $this->actingAs($admin)->get(route('admin.fresh-market.orders.show', $order))
            ->assertOk()->assertSee('ประวัติการคืนเงิน');

        // สมาชิกทั่วไปเข้า route แอดมินไม่ได้ (เว็บเด้งไปแดชบอร์ดของตัวเอง · ไม่มีเงินขยับ)
        $this->actingAs($this->makeMember())->post(route('admin.refunds.store', ['fresh_market', $order->id]), ['qty' => [$itemId => 1], 'reason' => 'แอบคืน', 'idempotency_key' => 'web-form-2'])
            ->assertSessionMissing('success');
        $this->assertSame(1, OrderRefund::count());
    }

    public function test_admin_api_partial_refund_of_shop_order(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อร้านค้า');
        $order = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 300), 1], [$this->makeProduct($seller, 50), 2]]);
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $itemId = (int) $order->items()->orderBy('id')->skip(1)->value('id');

        $this->actAs($this->makeAdmin());
        $this->postJson('/api/admin/refunds/orders/shop/'.$order->id, [
            'lines' => [['item_id' => $itemId, 'quantity' => 1]],
            'reason' => 'สินค้าแตก',
            'idempotency_key' => 'shop-admin-1',
        ])->assertCreated()->assertJsonPath('data.refund.total_amount', 50.0)->assertJsonPath('data.refund.money.gp_reversed', 5.0);

        $this->assertEqualsWithDelta(50.0, (float) Wallet::where('user_id', $buyer->id)->value('balance'), 0.001);
        $this->getJson('/api/admin/refunds/orders/shop/'.$order->id)->assertOk()->assertJsonPath('data.goods_refunded', 50.0);
    }
}
