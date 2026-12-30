<?php

namespace Tests\Feature\AuditFixes;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RiderJob;
use App\Models\User;
use App\Services\Shop\SellerOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * audit ฝั่งร้านค้า 2026-12-18 (ต้องใช้ MySQL — รันบน CI)
 *
 * - ไรเดอร์ส่งไม่สำเร็จ → ออเดอร์กลับมา "กำลังเตรียม" จริง: ร้านยกเลิก/เรียกไรเดอร์ใหม่ได้ (เดิมค้าง ยกเลิกไม่ได้)
 * - แอดมินยืนยันการชำระเงินเอง (SMS checker) → ตัดสต็อก + บันทึกเวลาจ่าย เหมือนการจ่ายเงินปกติ
 * - แดชบอร์ดร้าน: "เดือนก่อน" และกราฟ 12 เดือนต้องถูกแม้เปิดดูวันที่ 29-31
 */
class SellerShopFlowAuditTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Mail::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * งานไรเดอร์ของออเดอร์ร้านค้า (ไม่ใช้ระบบสแกนส่งมอบ) — สร้างตรงๆ เพื่อทดสอบ hook ของออเดอร์
     */
    private function riderJobFor(Order $order, string $status): RiderJob
    {
        $job = new RiderJob;
        $job->forceFill([
            'rider_id' => null,
            'job_type' => 'shop_delivery',
            'source_type' => $order->getMorphClass(),
            'source_id' => $order->id,
            'customer_id' => $order->user_id,
            'title' => 'ส่งสินค้า '.$order->order_number,
            'pickup_address' => 'ร้านทดสอบ สีลม',
            'pickup_latitude' => 13.7291,
            'pickup_longitude' => 100.5210,
            'delivery_address' => 'บ้านลูกค้า บางรัก',
            'delivery_latitude' => 13.7300,
            'delivery_longitude' => 100.5300,
            'base_fee' => 30,
            'distance_fee' => 10,
            'total_fee' => 40,
            'rider_earnings' => 32,
            'platform_fee' => 8,
            'cod_amount' => 0,
            'status' => $status,
            'handover_required' => false,
            'tracking_token' => Str::random(48),
            'tracking_expires_at' => now()->addDay(),
        ])->save();

        return $job->fresh();
    }

    public function test_failed_rider_delivery_puts_the_order_back_so_the_store_can_cancel_it(): void
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $product = $this->makeProduct($seller, $store, ['price' => 120]);
        $buyer = $this->makeBuyer();

        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], [
            'store_id' => $store->id,
            'status' => 'processing',
            'payment_status' => 'paid',
            'payment_method' => 'wallet',
            'paid_at' => now(),
            'delivery_method' => 'rider',
            'shipping_fee' => 40,
            'total_amount' => 160,
        ]);

        // ไรเดอร์รับของ → ออเดอร์ "จัดส่งแล้ว" ยกเลิกไม่ได้
        $job = $this->riderJobFor($order, 'picked_up');
        $order->fresh()->onRiderJobStatusChanged($job, 'accepted');

        $order->refresh();
        $this->assertSame('shipped', $order->status);
        $this->assertNotNull($order->shipped_at);
        $this->assertSame('shipped', OrderItem::where('order_id', $order->id)->value('status'));
        $this->assertFalse($order->canBeCancelled());

        // ไรเดอร์แจ้งส่งไม่สำเร็จ → ออเดอร์กลับมา "กำลังเตรียม" ทั้งออเดอร์และรายการสินค้า
        $job->forceFill(['status' => 'failed', 'failed_at' => now(), 'failure_reason' => 'customer_unreachable'])->save();
        $order->fresh()->onRiderJobStatusChanged($job, 'picked_up');

        $order->refresh();
        $this->assertSame('processing', $order->status);
        $this->assertNull($order->shipped_at, 'ของไม่ถึงผู้ซื้อ ต้องไม่ค้างเวลาจัดส่งไว้');
        $this->assertSame('processing', OrderItem::where('order_id', $order->id)->value('status'));

        // เดิม: shipped_at + รายการ shipped ค้าง → ร้าน/ผู้ซื้อยกเลิกไม่ได้ ระบบคืนเงินอัตโนมัติก็ไม่ทำงาน
        $this->assertTrue($order->canBeCancelled(), 'ส่งไม่สำเร็จแล้วต้องยกเลิกออเดอร์ได้');
        $this->assertContains('cancel', app(SellerOrderService::class)->allowedActions($order->fresh(), (int) $seller->id));

        // เรียกซ้ำด้วยสถานะเดิม → ไม่เปลี่ยนอะไร
        $order->fresh()->onRiderJobStatusChanged($job, 'failed');
        $this->assertSame('processing', $order->fresh()->status);
        $this->assertNull($order->fresh()->shipped_at);
    }

    public function test_admin_manual_payment_confirm_deducts_stock_once_and_records_paid_time(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer();

        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 2]], ['store_id' => $store->id]);
        $this->assertNull($order->stock_deducted_at);

        $this->actingAs($admin->fresh())
            ->post(route('admin.smschecker.order-confirm', $order))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('processing', $order->status);
        $this->assertNotNull($order->paid_at, 'ยืนยันจ่ายเองต้องบันทึกเวลาจ่าย');
        $this->assertNotNull($order->stock_deducted_at, 'ยืนยันจ่ายเองต้องตัดสต็อก (เดิมไม่ตัด → ขายเกินของที่มี)');
        $this->assertSame(8, (int) Product::whereKey($product->id)->value('stock_quantity'));

        // กดซ้ำ → ปฏิเสธ และไม่ตัดสต็อกซ้ำ
        $this->actingAs($admin->fresh())
            ->post(route('admin.smschecker.order-confirm', $order))
            ->assertSessionHas('error');
        $this->assertSame(8, (int) Product::whereKey($product->id)->value('stock_quantity'));
    }

    public function test_seller_dashboard_month_figures_are_right_on_the_31st(): void
    {
        // 31 มี.ค.: subMonth() ล้นเป็น 3 มี.ค. → เดิม "เดือนก่อน" = มี.ค. เอง และ ก.พ. หายจากกราฟ
        $this->travelTo(Carbon::parse('2026-03-31 12:00:00'));

        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 50]);
        $buyer = $this->makeBuyer();

        $paid = ['store_id' => $store->id, 'status' => 'paid', 'payment_status' => 'paid', 'payment_method' => 'wallet', 'paid_at' => now()];

        $february = $this->makeOrder($buyer, [['product' => $product, 'qty' => 2]], $paid);
        Order::whereKey($february->id)->update(['created_at' => '2026-02-10 10:00:00', 'paid_at' => '2026-02-10 10:00:00']);

        $march = $this->makeOrder($buyer, [['product' => $product, 'qty' => 3]], $paid);
        Order::whereKey($march->id)->update(['created_at' => '2026-03-15 10:00:00', 'paid_at' => '2026-03-15 10:00:00']);

        $response = $this->actingAs($seller->fresh())->get(route('seller.dashboard'))->assertOk();

        // ก.พ. 200 → มี.ค. 300 = โต 50%
        $this->assertEqualsWithDelta(50.0, (float) $response->viewData('salesGrowth'), 0.001);

        $monthly = collect($response->viewData('monthlyRevenue'));
        $this->assertCount(12, $monthly->pluck('month')->unique(), 'กราฟ 12 เดือนต้องไม่มีเดือนซ้ำ');
        $this->assertEqualsWithDelta(200.0, (float) $monthly->firstWhere('month', 'Feb 2026')['total'], 0.001);
        $this->assertEqualsWithDelta(300.0, (float) $monthly->firstWhere('month', 'Mar 2026')['total'], 0.001);
    }

    /**
     * ดีไซน์ v5 (2026-12-20): กราฟรายวัน 30 วัน + "สิ่งที่ต้องทำวันนี้" ต้องนับจากข้อมูลจริงของร้านนี้เท่านั้น
     * และหน้าใหม่ (ธีมโนวา) เรนเดอร์ได้ทั้งตอนมีออเดอร์
     */
    public function test_seller_dashboard_v5_daily_revenue_and_todo_counts(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));

        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 2, 'low_stock_threshold' => 5]);
        $buyer = $this->makeBuyer();

        $paid = ['store_id' => $store->id, 'status' => 'paid', 'payment_status' => 'paid', 'payment_method' => 'wallet', 'paid_at' => now()];

        // วันนี้ 2 ชิ้น = 200 (ยังไม่มีเลขพัสดุ → นับเป็น "รอจัดส่ง") · 3 วันก่อน 1 ชิ้น = 100 · 40 วันก่อน (นอกกรอบ 30 วัน)
        $this->makeOrder($buyer, [['product' => $product, 'qty' => 2]], $paid);
        $old = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], $paid + ['tracking_number' => 'TH123']);
        Order::whereKey($old->id)->update(['created_at' => '2026-12-17 09:00:00', 'paid_at' => '2026-12-17 09:00:00']);
        $outside = $this->makeOrder($buyer, [['product' => $product, 'qty' => 5]], $paid + ['tracking_number' => 'TH456']);
        Order::whereKey($outside->id)->update(['created_at' => '2026-11-10 09:00:00', 'paid_at' => '2026-11-10 09:00:00']);
        // ยังไม่จ่าย (ไม่ใช่ COD) → ไม่นับรายได้ ไม่นับรอจัดส่ง
        $this->makeOrder($buyer, [['product' => $product, 'qty' => 9]], ['store_id' => $store->id]);

        // ร้านอื่นต้องไม่ปนเข้ามา
        [$other, $otherStore] = $this->makeSellerWithStore();
        $otherProduct = $this->makeProduct($other, $otherStore, ['price' => 999]);
        $this->makeOrder($buyer, [['product' => $otherProduct, 'qty' => 1]], ['store_id' => $otherStore->id] + $paid);

        $response = $this->actingAs($seller->fresh())->get(route('seller.dashboard'))
            ->assertOk()
            ->assertSee('สิ่งที่ต้องทำวันนี้')
            ->assertSee('คำสั่งซื้อล่าสุด')
            ->assertSee('theme-nova/member/seller-dashboard.css', false);

        $daily = collect($response->viewData('dailyRevenue'));
        $this->assertCount(30, $daily);
        $this->assertSame('2026-11-21', $daily->first()['date']);
        $this->assertSame('2026-12-20', $daily->last()['date']);
        $this->assertEqualsWithDelta(200.0, $daily->firstWhere('date', '2026-12-20')['total'], 0.001);
        $this->assertEqualsWithDelta(100.0, $daily->firstWhere('date', '2026-12-17')['total'], 0.001);
        $this->assertEqualsWithDelta(300.0, $daily->sum('total'), 0.001, 'นอกกรอบ 30 วัน / ยังไม่จ่าย / ร้านอื่น ต้องไม่ถูกนับ');

        $todo = $response->viewData('todo');
        $this->assertSame(1, $todo['ship']);
        $this->assertSame(1, $todo['stock']);
        $this->assertSame(0, $todo['reviews']);
        $this->assertSame(0, $todo['chats']);
    }
}
