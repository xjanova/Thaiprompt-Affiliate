<?php

namespace Tests\Feature\AuditFixes;

use App\Models\EarningsLedger;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\MlmCommissionClawbackService;
use App\Services\RefundService;
use App\Services\RiderDispatchService;
use App\Services\RiderEarningService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Money\MoneyTestCase;

/**
 * audit: คืนเงิน/ไรเดอร์ — ล้มยกเลิกงานไรเดอร์ต้องไม่คืนเงินต่อ · รวมค่าส่งทุกงานที่ส่งสำเร็จ · COD ไม่นับรายได้ถ้ายังไม่เคลียร์ · clawback ครอบคลุม held
 */
class RefundRiderEarningAuditTest extends MoneyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
    }

    public function test_cod_job_does_not_count_total_earnings_until_the_money_is_settled(): void
    {
        [$order] = $this->makeCodRiderOrder();
        $rider = $this->makeRider(10); // เงินในวอลเลตไม่พอหัก COD
        $job = $this->makeJob($order, $rider, 'completed');
        $order->fresh()->onRiderJobStatusChanged($job, 'delivered');

        app(RiderEarningService::class)->settle($job);

        $this->assertNull($job->fresh()->cod_settled_at);
        $this->assertEquals(0.0, (float) $rider->fresh()->total_earnings, 'ยังไม่ได้เคลียร์ COD → ห้ามนับรายได้');
        $this->assertSame(0, (int) $rider->fresh()->completed_jobs);

        // เติมเงินแล้วเคลียร์ใหม่ → นับครั้งเดียว
        Wallet::where('user_id', $rider->user_id)->update(['balance' => 200]);
        app(RiderEarningService::class)->settle($job->fresh());
        app(RiderEarningService::class)->settle($job->fresh());

        $this->assertEquals(32.0, (float) $rider->fresh()->total_earnings);
        $this->assertSame(1, (int) $rider->fresh()->completed_jobs);
    }

    public function test_refund_withholds_the_fee_of_every_completed_job_not_only_the_latest(): void
    {
        [$order] = $this->makePrepaidRiderOrder();
        $rider = $this->makeRider(0);
        $this->makeJob($order, $rider, 'completed', ['cod_amount' => 0]);
        $this->makeJob($order, $rider, 'completed', ['cod_amount' => 0]);

        $report = app(RefundService::class)->processFullRefund($order->fresh(), null, 'ลูกค้าคืนสินค้า');

        $this->assertEqualsWithDelta(80.0, (float) $report['rider_fee_withheld'], 0.001);
        $this->assertEqualsWithDelta(60.0, (float) $report['customer_refund']['amount'], 0.001, '140 − ค่าส่งสองงาน 80');
    }

    public function test_refund_is_aborted_when_cancelling_the_rider_jobs_fails(): void
    {
        [$order] = $this->makePrepaidRiderOrder();
        $rider = $this->makeRider(0);
        $this->makeJob($order, $rider, 'accepted', ['cod_amount' => 0, 'completed_at' => null]);

        $this->mock(RiderDispatchService::class, function ($mock) {
            $mock->shouldReceive('cancelJobsForSource')->andThrow(new \RuntimeException('dispatch down'));
        });

        $threw = false;
        try {
            app(RefundService::class)->processFullRefund($order->fresh(), null, 'ร้านของหมด');
        } catch (\Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'ยกเลิกงานไรเดอร์ล้ม → ต้องไม่คืนเงินต่อ');
        $this->assertSame(0, WalletTransaction::where('reference_type', 'Order')->where('reference_id', $order->id)->where('type', 'refund')->count());
        $this->assertNotSame('refunded', $order->fresh()->status);
    }

    public function test_clawback_cancels_held_earnings_too(): void
    {
        $user = $this->makeUser('สมาชิก');
        $order = new Order;
        $order->forceFill(['id' => 9001, 'order_number' => 'ORD-9001']);

        // unique (source, type, user) → ใช้ผู้ใช้ต่างคนต่อสถานะ แต่ยกเลิกเฉพาะของ $user
        $make = fn (string $status, int $uid) => EarningsLedger::create([
            'user_id' => $uid, 'earning_type' => 'mlm_commission', 'source_type' => 'Order', 'source_id' => 9001,
            'gross_amount' => 10, 'net_amount' => 10, 'status' => $status,
        ]);
        $held = $make(EarningsLedger::STATUS_HELD, $user->id);
        $user2 = $this->makeUser('สมาชิก 2');
        $paid = $make(EarningsLedger::STATUS_PAID, $user2->id);

        $service = app(MlmCommissionClawbackService::class);
        $method = new \ReflectionMethod($service, 'cancelRelatedEarnings');
        $method->setAccessible(true);
        $method->invoke($service, $user->id, $order);
        $method->invoke($service, $user2->id, $order);

        $this->assertSame('cancelled', $held->fresh()->status);
        $this->assertSame('paid', $paid->fresh()->status, 'ที่จ่ายแล้วไม่แตะ');
    }

    /**
     * ออเดอร์ COD ส่งด้วยไรเดอร์: สินค้า 100 + ค่าส่ง 40 = 140 (ยังไม่จ่าย)
     *
     * @return array{0: Order, 1: User}
     */
    private function makeCodRiderOrder(): array
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ COD');
        $product = $this->makeProduct($seller, 100);

        $order = $this->makePaidOrder($buyer, [[$product, 1]], 40, [
            'status' => 'processing',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'paid_at' => null,
            'delivery_method' => 'rider',
        ]);

        return [$order, $seller];
    }

    /**
     * ออเดอร์จ่ายล่วงหน้าแล้ว ส่งด้วยไรเดอร์: 100 + ค่าส่ง 40
     *
     * @return array{0: Order, 1: User}
     */
    private function makePrepaidRiderOrder(): array
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 100);

        $order = $this->makePaidOrder($buyer, [[$product, 1]], 40, [
            'status' => 'processing',
            'payment_method' => 'wallet',
            'delivery_method' => 'rider',
        ]);

        return [$order, $seller];
    }

    private function makeRider(float $walletBalance): Rider
    {
        $user = $this->makeUser('ไรเดอร์');
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save(); // ไรเดอร์ต้องผ่าน eKYC ก่อนเปิดรับงาน/รับงาน (2026-10-13)
        Wallet::where('user_id', $user->id)->update(['balance' => $walletBalance]);

        $rider = new Rider;
        $rider->forceFill([
            'user_id' => $user->id,
            'full_name' => 'ไรเดอร์ทดสอบ '.$user->id,
            'phone' => '08'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT),
            'status' => 'approved',
            'availability' => 'offline',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'approved_at' => now(),
        ])->save();

        return $rider->fresh();
    }

    /**
     * งานไรเดอร์ของออเดอร์ (ค่าส่ง 40 = ไรเดอร์ 32 + แพลตฟอร์ม 8, COD 140 ตามค่าเริ่มต้น)
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makeJob(Order $order, Rider $rider, string $status, array $overrides = []): RiderJob
    {
        $job = new RiderJob;
        $job->forceFill(array_merge([
            'rider_id' => $rider->id,
            'job_type' => 'shop_delivery',
            'source_type' => $order->getMorphClass(),
            'source_id' => $order->id,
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
            'cod_amount' => 140,
            'status' => $status,
            'accepted_at' => now()->subHour(),
            'completed_at' => $status === 'completed' ? now() : null,
        ], $overrides))->save();

        return $job->fresh();
    }
}
