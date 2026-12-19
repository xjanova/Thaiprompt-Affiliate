<?php

namespace Tests\Feature\Money;

use App\Exceptions\RiderJobException;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderDepositRecord;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Rider\RiderDepositService;
use App\Services\RiderEarningService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * 🛡️ เงินประกันไรเดอร์: แอดมินบันทึกเงินก้อน / คืนเงินประกันตอนเลิก (2026-12-19)
 *
 * - บันทึกเงินก้อนนอกระบบ: บวกยอดสะสม ไม่ขยับกระเป๋า · ครบยอด = paid
 * - คืนเงินประกัน: เฉพาะคนที่สะสมครบยอดแล้ว · แอดมินใส่ยอดเอง (ไม่เกินยอดที่วาง · คืนไม่เต็มต้องมีเหตุผล)
 *   เข้ากระเป๋า = มีรายการเงินเข้าจริง · นอกระบบ = บันทึกอย่างเดียว · มีงานค้าง = คืนไม่ได้
 *
 * ยอดในเทสต์เป็นค่าทดสอบเท่านั้น — ต้องใช้ MySQL รันบน CI
 */
class RiderDepositAdminTest extends MoneyTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();

        Setting::set('rider.deposit_installment_enabled', '1', 'boolean', 'rider');
        Setting::set('rider.deposit_target_amount', '500', 'float', 'rider');
        Setting::set('rider.deposit_min_per_bill', '0', 'float', 'rider');
        Setting::set('rider.deposit_max_per_bill', '0', 'float', 'rider');
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');

        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    // =====================================================
    // บันทึกเงินก้อน
    // =====================================================

    public function test_partial_lump_sum_adds_to_collected_without_touching_wallet(): void
    {
        $rider = $this->makeRider(walletBalance: 100);

        $record = app(RiderDepositService::class)->recordLumpSum($rider, 200, 'transfer', 'SLIP-1', null, $this->admin->id);

        $fresh = $rider->fresh();
        $this->assertSame('collecting', $fresh->deposit_status);
        $this->assertEqualsWithDelta(200.0, (float) $fresh->deposit_amount, 0.001);
        $this->assertEqualsWithDelta(500.0, (float) $fresh->deposit_target, 0.001, 'ล็อกยอดรวมตอนบันทึก');
        $this->assertEqualsWithDelta(100.0, $this->walletBalance($rider->user), 0.001, 'ไม่ขยับเงินในกระเป๋า');

        $this->assertSame(RiderDepositRecord::TYPE_LUMP_SUM, $record->type);
        $this->assertEqualsWithDelta(0.0, (float) $record->collected_before, 0.001);
        $this->assertEqualsWithDelta(200.0, (float) $record->collected_after, 0.001);
        $this->assertSame('SLIP-1', $record->reference);
        $this->assertSame((int) $this->admin->id, (int) $record->created_by);
    }

    public function test_lump_sum_reaching_target_marks_paid(): void
    {
        $rider = $this->makeRider();
        $service = app(RiderDepositService::class);

        $service->recordLumpSum($rider, 300, 'cash');
        $service->recordLumpSum($rider, 200, 'transfer');

        $fresh = $rider->fresh();
        $this->assertSame('paid', $fresh->deposit_status);
        $this->assertEqualsWithDelta(500.0, (float) $fresh->deposit_amount, 0.001);
        $this->assertNotNull($fresh->deposit_paid_at);
        $this->assertSame(2, RiderDepositRecord::where('rider_id', $rider->id)->count());
    }

    public function test_lump_sum_rejects_bad_method_and_tiny_amount(): void
    {
        $rider = $this->makeRider();
        $service = app(RiderDepositService::class);

        $this->assertSame('DEPOSIT_METHOD_INVALID', $this->blockCode(fn () => $service->recordLumpSum($rider, 100, 'wallet')));
        $this->assertSame('DEPOSIT_AMOUNT_INVALID', $this->blockCode(fn () => $service->recordLumpSum($rider, 0.5, 'cash')));
        $this->assertSame(0, RiderDepositRecord::count());
    }

    public function test_lump_sum_after_refund_starts_counting_again_from_zero(): void
    {
        $rider = $this->makeRider();
        $service = app(RiderDepositService::class);
        $service->recordLumpSum($rider, 500, 'cash');
        $service->refund($rider->fresh(), 500, 'cash');

        $record = $service->recordLumpSum($rider->fresh(), 100, 'transfer');

        $fresh = $rider->fresh();
        $this->assertSame('collecting', $fresh->deposit_status);
        $this->assertEqualsWithDelta(100.0, (float) $fresh->deposit_amount, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $record->collected_before, 0.001);
    }

    // =====================================================
    // คืนเงินประกัน
    // =====================================================

    public function test_refund_to_wallet_credits_real_money_and_closes_the_deposit(): void
    {
        Setting::set('rider.deposit_target_amount', '120', 'float', 'rider');
        $rider = $this->makeRider(walletBalance: 50);
        $this->collectByInstallment($rider, 120);
        $this->assertSame('paid', $rider->fresh()->deposit_status);
        // 4 บิล × ค่าวิ่ง 32 = 128 เข้ากระเป๋า − หักเงินประกัน 120 → 58
        $before = $this->walletBalance($rider->user);
        $this->assertEqualsWithDelta(58.0, $before, 0.001);

        $record = app(RiderDepositService::class)->refund($rider->fresh(), 120, 'wallet', null, null, $this->admin->id);

        $fresh = $rider->fresh();
        $this->assertSame('refunded', $fresh->deposit_status);
        $this->assertEqualsWithDelta(0.0, (float) $fresh->deposit_amount, 0.001);
        $this->assertNull($fresh->deposit_per_bill);
        $this->assertEqualsWithDelta($before + 120.0, $this->walletBalance($rider->user), 0.001, 'คืน 120 เข้ากระเป๋า');

        $txn = WalletTransaction::find($record->wallet_transaction_id);
        $this->assertNotNull($txn);
        $this->assertSame(RiderDepositService::REF_REFUND, $txn->reference_type);
        $this->assertSame((int) $record->id, (int) $txn->reference_id);
        $this->assertSame('refund', $txn->type);
        $this->assertEqualsWithDelta(120.0, (float) $txn->amount, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $record->withheld, 0.001);
    }

    public function test_refund_paid_outside_only_records_and_leaves_wallet(): void
    {
        $rider = $this->makeRider(walletBalance: 50);
        app(RiderDepositService::class)->recordLumpSum($rider, 500, 'cash');

        $record = app(RiderDepositService::class)->refund($rider->fresh(), 500, 'transfer', 'TR-9');

        $this->assertNull($record->wallet_transaction_id);
        $this->assertEqualsWithDelta(50.0, $this->walletBalance($rider->user), 0.001);
        $this->assertSame('refunded', $rider->fresh()->deposit_status);
    }

    public function test_partial_refund_needs_a_reason_and_records_the_withheld_part(): void
    {
        $rider = $this->makeRider();
        $service = app(RiderDepositService::class);
        $service->recordLumpSum($rider, 500, 'cash');

        $this->assertSame('DEPOSIT_REFUND_NOTE_REQUIRED', $this->blockCode(fn () => $service->refund($rider->fresh(), 400, 'wallet')));
        $this->assertSame('DEPOSIT_REFUND_TOO_MUCH', $this->blockCode(fn () => $service->refund($rider->fresh(), 600, 'wallet')));
        $this->assertSame('paid', $rider->fresh()->deposit_status, 'ล้มแล้วต้องไม่เปลี่ยนอะไร');

        $record = $service->refund($rider->fresh(), 400, 'wallet', null, 'ค่ากล่องส่งของที่ไม่คืน');

        $this->assertEqualsWithDelta(100.0, (float) $record->withheld, 0.001);
        $this->assertEqualsWithDelta(400.0, $this->walletBalance($rider->user), 0.001);
    }

    public function test_refund_is_blocked_while_a_job_is_running_or_money_not_settled(): void
    {
        $rider = $this->makeRider();
        app(RiderDepositService::class)->recordLumpSum($rider, 500, 'cash');
        $job = $this->makeJob($rider, 'picked_up');

        $this->assertSame('DEPOSIT_JOB_IN_PROGRESS', $this->blockCode(fn () => app(RiderDepositService::class)->refund($rider->fresh(), 500, 'wallet')));

        // ส่งเสร็จแล้วแต่ค่าวิ่งยังไม่เคลียร์ → ยังคืนไม่ได้
        $job->forceFill(['status' => 'completed', 'completed_at' => now(), 'earnings_settled_at' => null])->save();
        $this->assertSame('DEPOSIT_JOB_IN_PROGRESS', $this->blockCode(fn () => app(RiderDepositService::class)->refund($rider->fresh(), 500, 'wallet')));

        $job->forceFill(['earnings_settled_at' => now()])->save();
        app(RiderDepositService::class)->refund($rider->fresh(), 500, 'wallet');
        $this->assertSame('refunded', $rider->fresh()->deposit_status);
    }

    public function test_refund_is_refused_until_the_deposit_is_complete(): void
    {
        // กติกาเจ้าของ (2026-12-19): คืนเฉพาะไรเดอร์ที่สะสมครบยอดแล้ว
        $rider = $this->makeRider(walletBalance: 20);
        $service = app(RiderDepositService::class);
        $service->recordLumpSum($rider, 300, 'transfer');

        $this->assertFalse($service->isComplete($rider->fresh()));
        $this->assertSame('DEPOSIT_NOT_COMPLETE', $this->blockCode(fn () => $service->refund($rider->fresh(), 300, 'wallet')));
        $this->assertSame('collecting', $rider->fresh()->deposit_status, 'ไม่เปลี่ยนอะไร');
        $this->assertEqualsWithDelta(20.0, $this->walletBalance($rider->user), 0.001);
        $this->assertSame(0, RiderDepositRecord::where('type', RiderDepositRecord::TYPE_REFUND)->count());

        // วางเพิ่มจนครบ → คืนได้
        $service->recordLumpSum($rider->fresh(), 200, 'cash');
        $this->assertTrue($service->isComplete($rider->fresh()));
        $service->refund($rider->fresh(), 500, 'wallet');
        $this->assertSame('refunded', $rider->fresh()->deposit_status);
    }

    public function test_refund_twice_or_with_nothing_collected_is_refused(): void
    {
        $rider = $this->makeRider();
        $service = app(RiderDepositService::class);

        $this->assertSame('DEPOSIT_NOTHING_TO_REFUND', $this->blockCode(fn () => $service->refund($rider, 10, 'wallet')));

        $service->recordLumpSum($rider, 500, 'cash');
        $service->refund($rider->fresh(), 500, 'wallet');

        $this->assertSame('DEPOSIT_ALREADY_REFUNDED', $this->blockCode(fn () => $service->refund($rider->fresh(), 500, 'wallet')));
        $this->assertSame(1, WalletTransaction::where('reference_type', RiderDepositService::REF_REFUND)->count());
    }

    public function test_no_more_installments_are_taken_after_refund(): void
    {
        Setting::set('rider.deposit_target_amount', '10', 'float', 'rider');
        $rider = $this->makeRider();
        $this->collectByInstallment($rider, 10);
        app(RiderDepositService::class)->refund($rider->fresh(), 10, 'wallet');
        $before = $this->walletBalance($rider->user);

        app(RiderEarningService::class)->settle($this->makeJob($rider->fresh(), 'completed'));

        $this->assertEqualsWithDelta($before + 32.0, $this->walletBalance($rider->user), 0.001, 'ได้ค่าวิ่งเต็ม ไม่ถูกหักต่อ');
    }

    // =====================================================
    // หน้าแอดมิน
    // =====================================================

    public function test_admin_routes_record_and_refund(): void
    {
        $rider = $this->makeRider();

        $this->actingAs($this->admin)
            ->postJson(route('admin.riders.deposit.record', $rider), ['amount' => 500])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->actingAs($this->admin)
            ->postJson(route('admin.riders.deposit.record', $rider), ['amount' => 500, 'method' => 'transfer', 'reference' => 'SLIP-2'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'paid');

        $this->actingAs($this->admin)
            ->postJson(route('admin.riders.deposit.refund', $rider), ['amount' => 300, 'method' => 'wallet'])
            ->assertStatus(403)
            ->assertJsonPath('success', false);

        $this->actingAs($this->admin)
            ->postJson(route('admin.riders.deposit.refund', $rider), ['amount' => 500, 'method' => 'wallet'])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->actingAs($this->admin)->get(route('admin.riders.show', $rider))->assertOk()->assertSee('คืนเงินประกัน');
    }

    public function test_non_admin_cannot_record_or_refund(): void
    {
        $rider = $this->makeRider();
        $user = User::factory()->create(['role' => 'user']);

        $status = $this->actingAs($user)
            ->postJson(route('admin.riders.deposit.record', $rider), ['amount' => 500, 'method' => 'cash'])
            ->status();

        $this->assertContains($status, [302, 401, 403]);
        $this->assertSame(0, RiderDepositRecord::count());
    }

    // =====================================================
    // fixtures
    // =====================================================

    private function blockCode(callable $fn): ?string
    {
        try {
            $fn();
        } catch (RiderJobException $e) {
            return $e->toArray()['data']['block_code'] ?? null;
        }

        return null;
    }

    /**
     * สะสมเงินประกันด้วยการหักงวดจากค่าวิ่งจริง (บิลละ ≤ 32)
     */
    private function collectByInstallment(Rider $rider, float $amount): void
    {
        app(RiderDepositService::class)->setPlan($rider, min(32, $amount));

        $left = $amount;
        while ($left > 0.001) {
            if ($left < 32) {
                app(RiderDepositService::class)->setPlan($rider->fresh(), $left);
            }
            app(RiderEarningService::class)->settle($this->makeJob($rider->fresh(), 'completed'));
            $left = round($amount - (float) $rider->fresh()->deposit_amount, 2);
        }

        $this->assertEqualsWithDelta($amount, (float) $rider->fresh()->deposit_amount, 0.001);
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
     * งานส่งของของออเดอร์จ่ายล่วงหน้า 1 ใบ (ค่าส่ง 40 = ไรเดอร์ 32 + แพลตฟอร์ม 8)
     */
    private function makeJob(Rider $rider, string $status): RiderJob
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
            'status' => $status,
            'accepted_at' => now()->subHour(),
            'completed_at' => $status === 'completed' ? now() : null,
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
