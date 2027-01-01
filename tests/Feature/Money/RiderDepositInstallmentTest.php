<?php

namespace Tests\Feature\Money;

use App\Exceptions\RiderJobException;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Rider\RiderDepositService;
use App\Services\RiderAccountService;
use App\Services\RiderEarningService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

/**
 * 🛡️ เงินประกันไรเดอร์แบบผ่อนหักจากค่าวิ่ง (2026-12-17)
 *
 * ไรเดอร์เลือกยอดหักต่อบิลเอง · หักทุกบิลจนครบ ไม่หักเกิน · ครบ = สีเขียว
 * บิลรวมเกิน 2 เท่าของเงินประกันที่วางแล้วรับไม่ได้ (บิลต่ำกว่า 200 รับได้ทุกคน) · เติมเงินประกันเองได้
 *
 * งานทดสอบ: ค่าส่ง 40 = ไรเดอร์ 32 + แพลตฟอร์ม 8 (จ่ายล่วงหน้าแล้ว)
 * ยอดในเทสต์เป็นค่าทดสอบเท่านั้น — ระบบจริงไม่มียอดตายตัว แอดมินตั้งเอง
 *
 * ต้องใช้ MySQL — รันบน CI
 */
class RiderDepositInstallmentTest extends MoneyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
    }

    public function test_no_deduction_until_the_rider_picks_a_per_bill_amount(): void
    {
        $this->enable(target: 500);
        $rider = $this->makeRider();

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $this->assertEqualsWithDelta(32.0, $this->riderBalance($rider->user), 0.001);
        $this->assertSame(0, $this->depositRows($rider));
        $this->assertSame('pending', $rider->fresh()->deposit_status);
    }

    public function test_installments_off_never_deduct_even_with_a_plan(): void
    {
        $rider = $this->makeRider();
        $rider->forceFill(['deposit_per_bill' => 10])->save();
        Setting::set('rider.deposit_installment_enabled', '0', 'boolean', 'rider');

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $this->assertSame(0, $this->depositRows($rider));
        $this->assertEqualsWithDelta(32.0, $this->riderBalance($rider->user), 0.001);
    }

    public function test_rider_chosen_amount_is_deducted_every_bill_until_complete_and_never_over(): void
    {
        $this->enable(target: 25);
        $rider = $this->makeRider();
        app(RiderDepositService::class)->setPlan($rider, 10);
        $this->assertSame('collecting', $rider->fresh()->deposit_status);

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $fresh = $rider->fresh();
        $this->assertEqualsWithDelta(22.0, $this->riderBalance($rider->user), 0.001, '32 − 10');
        $this->assertEqualsWithDelta(10.0, (float) $fresh->deposit_amount, 0.001);
        $this->assertEqualsWithDelta(25.0, (float) $fresh->deposit_target, 0.001, 'ล็อกยอดเป้าหมายตอนหักงวดแรก');
        $this->assertSame('collecting', $fresh->deposit_status);

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));
        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $fresh = $rider->fresh();
        $this->assertEqualsWithDelta(25.0, (float) $fresh->deposit_amount, 0.001, 'งวดสุดท้ายหักแค่ส่วนที่ขาด 5 ไม่หักเกิน');
        $this->assertSame('paid', $fresh->deposit_status);
        $this->assertNotNull($fresh->deposit_paid_at);
        $this->assertTrue(app(RiderDepositService::class)->summary($fresh)['complete'], 'ครบแล้ว = สีเขียว');

        // ครบแล้ว → บิลต่อไปไม่หักอีก
        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));
        $this->assertSame(3, $this->depositRows($rider));
        $this->assertEqualsWithDelta(128.0 - 25.0, $this->riderBalance($rider->user), 0.001);
    }

    public function test_settling_the_same_job_twice_deducts_once(): void
    {
        $this->enable(target: 500);
        $rider = $this->makeRider();
        app(RiderDepositService::class)->setPlan($rider, 10);
        $job = $this->makeCompletedJob($rider);

        app(RiderEarningService::class)->settle($job);
        app(RiderEarningService::class)->settle($job);

        $this->assertSame(1, $this->depositRows($rider));
        $this->assertEqualsWithDelta(10.0, (float) $rider->fresh()->deposit_amount, 0.001);
    }

    public function test_deduction_never_exceeds_the_bill_earnings(): void
    {
        $this->enable(target: 500);
        $rider = $this->makeRider(100);
        app(RiderDepositService::class)->setPlan($rider, 50);

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $this->assertEqualsWithDelta(32.0, (float) $rider->fresh()->deposit_amount, 0.001, 'หักได้ไม่เกินรายได้ของบิล');
        $this->assertEqualsWithDelta(100.0, $this->riderBalance($rider->user), 0.001, 'เงินเดิมในกระเป๋าไม่ถูกแตะ');
    }

    public function test_target_is_locked_once_collection_starts(): void
    {
        $this->enable(target: 100);
        $rider = $this->makeRider();
        app(RiderDepositService::class)->setPlan($rider, 10);
        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        // แอดมินขึ้นยอดทีหลัง → คนที่เริ่มผ่อนแล้วยังใช้ยอดเดิม
        Setting::set('rider.deposit_target_amount', '300', 'float', 'rider');
        $summary = app(RiderDepositService::class)->summary($rider->fresh());

        $this->assertEqualsWithDelta(100.0, $summary['target'], 0.001);
        $this->assertEqualsWithDelta(90.0, $summary['remaining'], 0.001);
    }

    public function test_per_bill_amount_must_stay_within_admin_bounds(): void
    {
        $this->enable(target: 500, minPerBill: 5, maxPerBill: 50);
        $deposits = app(RiderDepositService::class);
        $rider = $this->makeRider();

        $this->assertSame('DEPOSIT_PLAN_INVALID', $this->blockCode(fn () => $deposits->setPlan($rider, 4)));
        $this->assertSame('DEPOSIT_PLAN_INVALID', $this->blockCode(fn () => $deposits->setPlan($rider, 51)));

        $deposits->setPlan($rider, 20);
        $this->assertEqualsWithDelta(20.0, (float) $rider->fresh()->deposit_per_bill, 0.001);

        // เปลี่ยนยอดได้
        $deposits->setPlan($rider->fresh(), 30);
        $this->assertEqualsWithDelta(30.0, (float) $rider->fresh()->deposit_per_bill, 0.001);

        $rider->forceFill(['deposit_status' => 'paid'])->save();
        $this->assertSame('DEPOSIT_COMPLETE', $this->blockCode(fn () => $deposits->setPlan($rider->fresh(), 10)));

        Setting::set('rider.deposit_installment_enabled', '0', 'boolean', 'rider');
        $this->assertSame('DEPOSIT_INSTALLMENT_OFF', $this->blockCode(fn () => $deposits->setPlan($this->makeRider(), 10)));
    }

    public function test_riders_must_pick_a_plan_before_going_online_when_deposit_is_required(): void
    {
        $this->enable(target: 500);
        $rider = $this->makeRider();

        $this->assertNull($rider->fresh()->onlineBlockReason(), 'ยังไม่บังคับวางเงินประกัน → ไม่ติด');

        Setting::set('rider.require_deposit', '1', 'boolean', 'rider');
        $this->assertSame('DEPOSIT_PLAN_REQUIRED', $rider->fresh()->onlineBlockReason()['code'] ?? null);

        app(RiderDepositService::class)->setPlan($rider, 20);
        $this->assertNull($rider->fresh()->onlineBlockReason(), 'เลือกยอดหักแล้ว → ยังไม่ครบก็รับงานได้');

        $rider->forceFill(['deposit_status' => 'refunded'])->save();
        $this->assertSame('DEPOSIT_REQUIRED', $rider->fresh()->onlineBlockReason()['code'] ?? null, 'คืนเงินประกันไปแล้วต้องให้ทีมงานเปิดใหม่');

        Setting::set('rider.deposit_installment_enabled', '0', 'boolean', 'rider');
        $this->assertSame('DEPOSIT_REQUIRED', $this->makeRider()->onlineBlockReason()['code'] ?? null, 'ปิดผ่อน = ต้องวางก้อนเดียวแบบเดิม');
    }

    public function test_bill_total_is_capped_at_twice_the_deposit_except_small_bills(): void
    {
        $this->enable(target: 500);
        Setting::set('rider.require_deposit', '1', 'boolean', 'rider');
        $deposits = app(RiderDepositService::class);
        $rider = $this->makeRider();

        // ยังไม่ได้วางเลย → บิลต่ำกว่า 200 รับได้ บิล 200 ขึ้นไปรับไม่ได้
        $this->assertNull($deposits->billBlockReason($rider, 199.99));
        $this->assertSame(RiderDepositService::ORDER_CAP_CODE, $deposits->billBlockReason($rider, 200)['code'] ?? null);

        // วางแล้ว 300 → รับบิลได้ถึง 600
        $rider->forceFill(['deposit_amount' => 300, 'deposit_status' => 'collecting'])->save();
        $rider = $rider->fresh();
        $this->assertEqualsWithDelta(600.0, $deposits->orderCapFor($rider), 0.001);
        $this->assertNull($deposits->billBlockReason($rider, 600));
        $this->assertSame(RiderDepositService::ORDER_CAP_CODE, $deposits->billBlockReason($rider, 600.01)['code'] ?? null);

        // คืนเงินประกันแล้ว = วงเงิน 0 → เหลือแค่บิลเล็ก
        $rider->forceFill(['deposit_status' => 'refunded'])->save();
        $this->assertNotNull($deposits->billBlockReason($rider->fresh(), 300));
        $this->assertNull($deposits->billBlockReason($rider->fresh(), 150));

        // ปิดบังคับวางเงินประกัน → ไม่จำกัด
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        $this->assertNull($deposits->orderCapFor($rider->fresh()));
        $this->assertNull($deposits->billBlockReason($rider->fresh(), 5000));
    }

    public function test_job_bill_total_uses_the_order_total_the_buyer_pays(): void
    {
        $rider = $this->makeRider();
        $job = $this->makeCompletedJob($rider);
        $order = $job->deliverableSource();

        $this->assertInstanceOf(Order::class, $order);
        $this->assertEqualsWithDelta((float) $order->total_amount, app(RiderDepositService::class)->jobBillTotal($job), 0.001);
    }

    public function test_assert_can_take_job_blocks_a_bill_over_the_cap(): void
    {
        $this->enable(target: 500, freeOrderLimit: 50);
        Setting::set('rider.require_deposit', '1', 'boolean', 'rider');
        $rider = $this->makeRider();
        $job = $this->makeCompletedJob($rider);

        $this->assertSame(
            RiderDepositService::ORDER_CAP_CODE,
            $this->blockCode(fn () => app(RiderDepositService::class)->assertCanTakeJob($rider, $job))
        );

        $rider->forceFill(['deposit_amount' => 500, 'deposit_status' => 'paid'])->save();
        app(RiderDepositService::class)->assertCanTakeJob($rider->fresh(), $job);
        $this->addToAssertionCount(1);
    }

    public function test_rider_can_top_up_the_deposit_from_the_wallet(): void
    {
        $this->enable(target: 500);
        $deposits = app(RiderDepositService::class);
        $rider = $this->makeRider(1000);

        $deposits->topUp($rider, 200);
        $fresh = $rider->fresh();
        $this->assertEqualsWithDelta(200.0, (float) $fresh->deposit_amount, 0.001);
        $this->assertSame('collecting', $fresh->deposit_status);
        $this->assertEqualsWithDelta(800.0, $this->riderBalance($rider->user), 0.001);

        $deposits->topUp($fresh, 300);
        $fresh = $rider->fresh();
        $this->assertSame('paid', $fresh->deposit_status, 'ครบ 500 → สีเขียว');
        $this->assertNotNull($fresh->deposit_paid_at);

        // เติมเกินยอดรวมได้ เพื่อเพิ่มวงเงินรับงาน
        $deposits->topUp($fresh, 100);
        $this->assertEqualsWithDelta(600.0, (float) $rider->fresh()->deposit_amount, 0.001);
        $this->assertEqualsWithDelta(400.0, $this->riderBalance($rider->user), 0.001);

        $this->assertSame('DEPOSIT_TOPUP_INSUFFICIENT', $this->blockCode(fn () => $deposits->topUp($rider->fresh(), 401)));
        $this->assertEqualsWithDelta(400.0, $this->riderBalance($rider->user), 0.001, 'เติมไม่สำเร็จ = ไม่หักเงิน');
    }

    public function test_api_endpoints_save_plan_and_top_up(): void
    {
        $this->enable(target: 500);
        $rider = $this->makeRider(300);
        Sanctum::actingAs($rider->user);

        $this->postJson(route('api.v1.rider.deposit-plan'), ['per_bill' => 15])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertEqualsWithDelta(15.0, (float) $rider->fresh()->deposit_per_bill, 0.001);

        $this->postJson(route('api.v1.rider.deposit-plan'), ['per_bill' => 0])->assertStatus(422);

        $this->postJson(route('api.v1.rider.deposit-topup'), ['amount' => 100])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertEqualsWithDelta(100.0, (float) $rider->fresh()->deposit_amount, 0.001);

        $this->postJson(route('api.v1.rider.deposit-topup'), ['amount' => 500])
            ->assertStatus(403)
            ->assertJsonPath('data.block_code', 'DEPOSIT_TOPUP_INSUFFICIENT');
    }

    public function test_status_payload_shows_progress(): void
    {
        $this->enable(target: 25);
        Setting::set('rider.require_deposit', '1', 'boolean', 'rider');
        $rider = $this->makeRider();
        app(RiderDepositService::class)->setPlan($rider, 10);
        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $deposit = app(RiderAccountService::class)->statusPayload($rider->fresh())['deposit'];

        $this->assertSame('collecting', $deposit['status']);
        $this->assertEqualsWithDelta(10.0, $deposit['collected'], 0.001);
        $this->assertEqualsWithDelta(25.0, $deposit['target'], 0.001);
        $this->assertEqualsWithDelta(15.0, $deposit['remaining'], 0.001);
        $this->assertEqualsWithDelta(10.0, $deposit['per_bill'], 0.001);
        $this->assertFalse($deposit['complete']);
        $this->assertFalse($deposit['needs_plan']);
        $this->assertEqualsWithDelta(20.0, $deposit['order_cap'], 0.001);
        $this->assertTrue($deposit['installment']['enabled']);
    }

    public function test_admin_settings_validate_deposit_values(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // ยอดสูงสุดต่อบิลน้อยกว่าขั้นต่ำ
        $this->actingAs($admin)
            ->postJson(route('admin.riders.settings.update'), ['settings' => [
                'deposit_min_per_bill' => 50,
                'deposit_max_per_bill' => 20,
            ]])
            ->assertStatus(422);

        // เปิดผ่อนแต่ยอดรวมเป็น 0
        $this->actingAs($admin)
            ->postJson(route('admin.riders.settings.update'), ['settings' => [
                'deposit_installment_enabled' => 1,
                'deposit_target_amount' => 0,
            ]])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson(route('admin.riders.settings.update'), ['settings' => [
                'deposit_installment_enabled' => 1,
                'deposit_target_amount' => 500,
                'deposit_min_per_bill' => 5,
                'deposit_max_per_bill' => 100,
                'deposit_order_multiplier' => 2,
                'deposit_free_order_limit' => 200,
            ]])
            ->assertOk()
            ->assertJsonPath('success', true);

        $config = app(RiderDepositService::class)->config();
        $this->assertTrue($config['enabled']);
        $this->assertEqualsWithDelta(500.0, $config['target'], 0.001);
        $this->assertEqualsWithDelta(5.0, $config['min_per_bill'], 0.001);
        $this->assertEqualsWithDelta(100.0, $config['max_per_bill'], 0.001);
        $this->assertEqualsWithDelta(2.0, $config['order_multiplier'], 0.001);
        $this->assertEqualsWithDelta(200.0, $config['free_order_limit'], 0.001);
    }

    // =====================================================
    // fixtures
    // =====================================================

    private function enable(
        float $target,
        float $minPerBill = 0,
        float $maxPerBill = 0,
        float $multiplier = 2,
        float $freeOrderLimit = 200,
    ): void {
        Setting::set('rider.deposit_installment_enabled', '1', 'boolean', 'rider');
        Setting::set('rider.deposit_target_amount', (string) $target, 'float', 'rider');
        Setting::set('rider.deposit_min_per_bill', (string) $minPerBill, 'float', 'rider');
        Setting::set('rider.deposit_max_per_bill', (string) $maxPerBill, 'float', 'rider');
        Setting::set('rider.deposit_order_multiplier', (string) $multiplier, 'float', 'rider');
        Setting::set('rider.deposit_free_order_limit', (string) $freeOrderLimit, 'float', 'rider');
    }

    private function blockCode(callable $fn): ?string
    {
        try {
            $fn();
        } catch (RiderJobException $e) {
            return $e->toArray()['data']['block_code'] ?? null;
        }

        return null;
    }

    private function depositRows(Rider $rider): int
    {
        $walletId = Wallet::where('user_id', $rider->user_id)->rider()->value('id');

        return WalletTransaction::where('wallet_id', $walletId)
            ->where('reference_type', RiderDepositService::REF)
            ->count();
    }

    private function makeRider(float $walletBalance = 0): Rider
    {
        $user = $this->makeUser('ไรเดอร์');
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
        $this->setRiderBalance($user, $walletBalance);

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
            'deposit_status' => 'pending',
            'vehicle_registration_image' => 'riders/test/registration.jpg',
            'vehicle_insurance_image' => 'riders/test/insurance.jpg',
            'vehicle_insurance_expires_at' => today()->addYear(), 'vehicle_front_image' => 'riders/test/front.jpg', 'vehicle_rear_image' => 'riders/test/rear.jpg',
        ])->save();

        return $rider->fresh();
    }

    /**
     * งานส่งของที่ส่งเสร็จแล้ว (จ่ายล่วงหน้า) ของออเดอร์ใหม่ 1 ใบ
     */
    private function makeCompletedJob(Rider $rider): RiderJob
    {
        $order = $this->makePrepaidRiderOrder();

        $job = new RiderJob;
        $job->forceFill([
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
            'cod_amount' => 0,
            'status' => 'completed',
            'accepted_at' => now()->subHour(),
            'completed_at' => now(),
        ])->save();

        return $job->fresh();
    }

    private function makePrepaidRiderOrder(): Order
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 100);

        return $this->makePaidOrder($buyer, [[$product, 1]], 40, [
            'status' => 'processing',
            'payment_method' => 'wallet',
            'delivery_method' => 'rider',
        ]);
    }
}
