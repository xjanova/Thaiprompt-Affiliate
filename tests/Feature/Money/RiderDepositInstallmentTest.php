<?php

namespace Tests\Feature\Money;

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

/**
 * 🛡️ เงินประกันไรเดอร์แบบผ่อนหักจากค่าวิ่ง (2026-12-17)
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

    public function test_default_settings_never_deduct_anything(): void
    {
        $rider = $this->makeRider();
        $job = $this->makeCompletedJob($rider);

        app(RiderEarningService::class)->settle($job);

        $this->assertEqualsWithDelta(32.0, $this->walletBalance($rider->user), 0.001);
        $this->assertSame(0, $this->depositRows($rider));
        $this->assertSame('pending', $rider->fresh()->deposit_status);
    }

    public function test_fixed_amount_is_deducted_per_job_until_target_is_reached(): void
    {
        $this->enableInstallments(target: 25, mode: 'fixed', value: 10);
        $rider = $this->makeRider();

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $fresh = $rider->fresh();
        $this->assertEqualsWithDelta(22.0, $this->walletBalance($rider->user), 0.001, '32 − 10');
        $this->assertEqualsWithDelta(10.0, (float) $fresh->deposit_amount, 0.001);
        $this->assertEqualsWithDelta(25.0, (float) $fresh->deposit_target, 0.001, 'ล็อกยอดเป้าหมายตอนหักงวดแรก');
        $this->assertSame('collecting', $fresh->deposit_status);
        $this->assertNull($fresh->deposit_paid_at);

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));
        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $fresh = $rider->fresh();
        $this->assertEqualsWithDelta(25.0, (float) $fresh->deposit_amount, 0.001, 'งวดสุดท้ายหักแค่ส่วนที่ขาด 5');
        $this->assertSame('paid', $fresh->deposit_status);
        $this->assertNotNull($fresh->deposit_paid_at);
        $this->assertEqualsWithDelta(96.0 - 25.0, $this->walletBalance($rider->user), 0.001);

        // ครบแล้ว → งานต่อไปไม่หักอีก
        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));
        $this->assertSame(3, $this->depositRows($rider));
        $this->assertEqualsWithDelta(128.0 - 25.0, $this->walletBalance($rider->user), 0.001);
    }

    public function test_settling_the_same_job_twice_deducts_once(): void
    {
        $this->enableInstallments(target: 500, mode: 'fixed', value: 10);
        $rider = $this->makeRider();
        $job = $this->makeCompletedJob($rider);

        app(RiderEarningService::class)->settle($job);
        app(RiderEarningService::class)->settle($job);

        $this->assertSame(1, $this->depositRows($rider));
        $this->assertEqualsWithDelta(10.0, (float) $rider->fresh()->deposit_amount, 0.001);
    }

    public function test_percent_mode_takes_a_share_of_the_job_earnings(): void
    {
        $this->enableInstallments(target: 500, mode: 'percent', value: 25);
        $rider = $this->makeRider();

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $this->assertEqualsWithDelta(8.0, (float) $rider->fresh()->deposit_amount, 0.001, '25% ของ 32');
        $this->assertEqualsWithDelta(24.0, $this->walletBalance($rider->user), 0.001);
    }

    public function test_deduction_never_exceeds_the_job_earnings(): void
    {
        $this->enableInstallments(target: 500, mode: 'fixed', value: 50);
        $rider = $this->makeRider(100);

        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $this->assertEqualsWithDelta(32.0, (float) $rider->fresh()->deposit_amount, 0.001, 'หักได้ไม่เกินรายได้ของงาน');
        $this->assertEqualsWithDelta(100.0, $this->walletBalance($rider->user), 0.001, 'เงินเดิมในกระเป๋าไม่ถูกแตะ');
    }

    public function test_target_is_locked_once_collection_starts(): void
    {
        $this->enableInstallments(target: 100, mode: 'fixed', value: 10);
        $rider = $this->makeRider();
        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        // แอดมินขึ้นยอดทีหลัง → คนที่เริ่มผ่อนแล้วยังใช้ยอดเดิม
        Setting::set('rider.deposit_target_amount', '300', 'float', 'rider');
        $summary = app(RiderDepositService::class)->summary($rider->fresh());

        $this->assertEqualsWithDelta(100.0, $summary['target'], 0.001);
        $this->assertEqualsWithDelta(90.0, $summary['remaining'], 0.001);
    }

    public function test_riders_still_collecting_can_work_only_when_installments_are_on(): void
    {
        Setting::set('rider.require_deposit', '1', 'boolean', 'rider');
        $rider = $this->makeRider();

        $this->assertSame('DEPOSIT_REQUIRED', $rider->fresh()->onlineBlockReason()['code'] ?? null);

        $this->enableInstallments(target: 500, mode: 'fixed', value: 10);
        $this->assertNull($rider->fresh()->onlineBlockReason(), 'ผ่อนจากค่าวิ่ง → ยังไม่ครบก็รับงานได้');

        $rider->forceFill(['deposit_status' => 'refunded'])->save();
        $this->assertSame('DEPOSIT_REQUIRED', $rider->fresh()->onlineBlockReason()['code'] ?? null, 'คืนเงินประกันไปแล้วต้องให้ทีมงานเปิดใหม่');
    }

    public function test_status_payload_shows_progress(): void
    {
        $this->enableInstallments(target: 25, mode: 'fixed', value: 10);
        $rider = $this->makeRider();
        app(RiderEarningService::class)->settle($this->makeCompletedJob($rider));

        $deposit = app(RiderAccountService::class)->statusPayload($rider->fresh())['deposit'];

        $this->assertSame('collecting', $deposit['status']);
        $this->assertEqualsWithDelta(10.0, $deposit['amount'], 0.001);
        $this->assertEqualsWithDelta(25.0, $deposit['target'], 0.001);
        $this->assertEqualsWithDelta(15.0, $deposit['remaining'], 0.001);
        $this->assertTrue($deposit['installment']['enabled']);
    }

    public function test_admin_settings_validate_installment_values(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // เปิดแต่ยังไม่ตั้งยอด
        $this->actingAs($admin)
            ->postJson(route('admin.riders.settings.update'), ['settings' => ['deposit_installment_enabled' => 1]])
            ->assertStatus(422);

        // โหมด % เกิน 100
        $this->actingAs($admin)
            ->postJson(route('admin.riders.settings.update'), ['settings' => [
                'deposit_installment_mode' => 'percent',
                'deposit_installment_value' => 150,
            ]])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson(route('admin.riders.settings.update'), ['settings' => [
                'deposit_installment_enabled' => 1,
                'deposit_target_amount' => 300,
                'deposit_installment_mode' => 'percent',
                'deposit_installment_value' => 20,
            ]])
            ->assertOk()
            ->assertJsonPath('success', true);

        $config = app(RiderDepositService::class)->config();
        $this->assertTrue($config['enabled']);
        $this->assertEqualsWithDelta(300.0, $config['target'], 0.001);
        $this->assertSame('percent', $config['mode']);
        $this->assertEqualsWithDelta(20.0, $config['value'], 0.001);
    }

    // =====================================================
    // fixtures
    // =====================================================

    private function enableInstallments(float $target, string $mode, float $value): void
    {
        Setting::set('rider.deposit_installment_enabled', '1', 'boolean', 'rider');
        Setting::set('rider.deposit_target_amount', (string) $target, 'float', 'rider');
        Setting::set('rider.deposit_installment_mode', $mode, 'string', 'rider');
        Setting::set('rider.deposit_installment_value', (string) $value, 'float', 'rider');
    }

    private function depositRows(Rider $rider): int
    {
        $walletId = Wallet::where('user_id', $rider->user_id)->value('id');

        return WalletTransaction::where('wallet_id', $walletId)
            ->where('reference_type', RiderDepositService::REF)
            ->count();
    }

    private function makeRider(float $walletBalance = 0): Rider
    {
        $user = $this->makeUser('ไรเดอร์');
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();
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
            'deposit_status' => 'pending',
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
