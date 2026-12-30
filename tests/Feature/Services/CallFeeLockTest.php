<?php

namespace Tests\Feature\Services;

use App\Models\ServiceBooking;
use App\Models\WalletHold;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletHoldService;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * ล็อกค่าธรรมเนียม 30 บาทตอนเรียก ตัดเมื่อมีคนรับงาน (2026-12-30)
 *
 * - ล็อกแล้วใช้ซ้ำไม่ได้ แสดงแยกจากยอดที่ใช้ได้ · ไม่มีคนรับ/ยกเลิกก่อนมีคนรับ = คืนเต็ม
 * - ค่าธรรมเนียมเป็นของแพลตฟอร์มทั้งก้อน ไม่แบ่งใคร
 */
class CallFeeLockTest extends ServiceCallTestCase
{
    private function hold(ServiceBooking $booking): WalletHold
    {
        return WalletHold::where('reference_type', 'service_booking')->where('reference_id', $booking->id)->latest('id')->firstOrFail();
    }

    /** รายได้สุทธิของแพลตฟอร์มจากค่าธรรมเนียมเรียก */
    private function feeIncome(): float
    {
        $sum = fn (string $sub) => (float) DB::table('platform_transactions')->where('sub_type', $sub)->sum('amount');

        return $sum('service_call_fee') - $sum('service_call_fee_return');
    }

    public function test_calling_locks_the_fee_and_accepting_takes_it_once(): void
    {
        $this->provider();
        $booking = $this->placeCall();
        $wallet = $this->buyer->wallet->fresh();

        // ล็อกแล้ว: ยอดใช้ได้ลด ยอดล็อกแสดงแยก แพลตฟอร์มยังไม่ได้เงิน ยังไม่นับเป็นรายจ่าย
        $this->assertSame(4970.0, $wallet->availableAmount());
        $this->assertSame(30.0, $wallet->heldAmount());
        $this->assertSame(0.0, $this->feeIncome());
        $this->assertSame(0.0, app(WalletService::class)->periodTotals($wallet, now()->subDay())['expense']);
        $this->assertSame('ล็อกไว้', WalletTransaction::find($this->hold($booking)->hold_transaction_id)->status_label);
        $this->get(route('user.bookings.show', $booking))->assertOk()->assertSee('ล็อกไว้ ยังไม่ตัด');
        $this->get(route('user.wallet.index'))->assertOk()->assertSee('ล็อกไว้');

        $this->bookings()->acceptBooking($booking);
        $this->assertSame('captured', $this->hold($booking)->status);
        $this->assertSame(4970.0, $this->balance());
        $this->assertSame(0.0, $wallet->heldAmount());
        $this->assertSame(30.0, $this->feeIncome());
        $this->assertSame('จ่ายแล้ว', WalletTransaction::find($this->hold($booking)->hold_transaction_id)->status_label);

        // กดรับซ้ำ (สองเครื่องพร้อมกัน) → ไม่ตัดซ้ำ
        try {
            $this->bookings()->acceptBooking($booking->fresh());
        } catch (\Throwable) {
        }
        $this->bookings()->startService($booking->fresh());
        $this->bookings()->completeService($booking->fresh());
        $this->assertSame(30.0, $this->feeIncome());
        $this->assertSame(4970.0, $this->balance());
        // ไม่แบ่งใครเลย
        $this->assertSame(0, DB::table('mlm_commissions')->count());
        $this->assertSame(0, WalletTransaction::where('user_id', '!=', $this->buyer->id)->count());
    }

    public function test_cancel_before_anyone_accepts_unlocks_in_full(): void
    {
        $this->provider();
        $booking = $this->placeCall();
        $this->post(route('user.bookings.cancel', $booking), ['reason' => 'เปลี่ยนใจ']);
        $this->post(route('user.bookings.cancel', $booking), ['reason' => 'กดซ้ำ']);

        $this->assertSame(5000.0, $this->balance());
        $this->assertSame('released', $this->hold($booking)->status);
        $this->assertNull($this->hold($booking)->open_key);
        $this->assertSame(0.0, $this->feeIncome());
        $rows = WalletTransaction::where('user_id', $this->buyer->id)->where('reference_id', $booking->id)->orderBy('id')->get();
        $this->assertSame(['คืนแล้ว', 'สำเร็จ'], $rows->pluck('status_label')->all());
        $this->assertSame('ปลดล็อกเงิน', $rows[1]->type_label);
        // ยอดรวมรายการยังตรงกับยอดคงเหลือ
        $this->assertNotSame('merged', app(WalletService::class)->lifetimeTotals($this->buyer->wallet->fresh())['skip']);
        $this->assertSame(0.0, app(WalletService::class)->periodTotals($this->buyer->wallet->fresh(), now()->subDay())['expense']);
    }

    public function test_nobody_accepts_in_time_unlocks_in_full(): void
    {
        $booking = $this->placeCall();
        $this->travel(45)->minutes();
        $this->bookings()->dispatchPendingBookings(30);

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(5000.0, $this->balance());
        $this->assertSame(0.0, $this->buyer->wallet->fresh()->heldAmount());
    }

    public function test_customer_cancelling_after_acceptance_gets_nothing_back(): void
    {
        $this->provider();
        $booking = $this->placeCall();
        $this->bookings()->acceptBooking($booking);
        $this->actingAs($this->buyer)->post(route('user.bookings.cancel', $booking), ['reason' => 'เปลี่ยนใจ']);

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(4970.0, $this->balance());
        $this->assertSame(30.0, $this->feeIncome());
    }

    public function test_provider_dropping_out_locks_it_again_and_returns_it_when_nobody_is_left(): void
    {
        $provider = $this->provider();
        $booking = $this->placeCall();
        $this->bookings()->acceptBooking($booking);
        $this->bookings()->withdrawBooking($booking, 'รถเสีย', $provider->id);

        $this->assertSame('held', $this->hold($booking)->status);
        $this->assertSame(0.0, $this->feeIncome());
        $this->assertSame(4970.0, $this->balance());

        // คนใหม่รับ = ตัดครั้งเดียว ไม่เก็บเพิ่ม
        $second = $this->provider('คนที่สอง');
        $this->bookings()->tryAssignProvider($booking->fresh());
        $this->bookings()->acceptBooking($booking->fresh());
        $this->assertSame(30.0, $this->feeIncome());
        $this->assertSame(4970.0, $this->balance());

        // คนที่สองถอนตัวอีก ไม่เหลือใคร → คืนเต็ม
        $this->bookings()->withdrawBooking($booking->fresh(), 'ป่วย', $second->id);
        $this->travel(45)->minutes();
        $this->bookings()->dispatchPendingBookings(30);
        $this->assertSame('refunded', $booking->fresh()->payment_status);
        $this->assertSame(5000.0, $this->balance());
        $this->assertSame(0.0, $this->feeIncome());
    }

    public function test_staff_cancelling_after_acceptance_returns_the_fee_and_the_income(): void
    {
        $this->provider();
        $booking = $this->placeCall();
        $this->bookings()->acceptBooking($booking);
        $this->bookings()->cancelBooking($booking->fresh(), 'ทีมงานยกเลิก', 'admin');

        $this->assertSame(5000.0, $this->balance());
        $this->assertSame(0.0, $this->feeIncome());
    }

    public function test_calls_paid_before_the_lock_existed_still_settle_and_refund(): void
    {
        $this->provider();
        $old = $this->placeCall();
        WalletHold::query()->delete();
        $this->bookings()->acceptBooking($old->fresh());
        $this->assertSame(30.0, $this->feeIncome());
        $this->bookings()->cancelBooking($old->fresh(), 'ทีมงานยกเลิก', 'admin');
        $this->assertSame(5000.0, $this->balance());
    }

    public function test_locked_money_cannot_be_spent_twice(): void
    {
        $wallet = $this->buyer->wallet;
        $holds = app(WalletHoldService::class);
        $hold = $holds->hold($wallet, 4990, 'test', 'thing', 1, 'ล็อกทดสอบ');

        try {
            $holds->hold($wallet->fresh(), 5, 'test', 'thing', 1, 'ซ้ำเรื่องเดิม');
            $this->fail('เรื่องเดิมล็อกซ้ำไม่ได้');
        } catch (\Throwable) {
        }
        $this->assertSame(10.0, $this->balance());
        $this->actingAs($this->buyer)->post(route('user.services.call', $this->trade), $this->callData())->assertSessionHas('error');
        $this->assertSame(0, ServiceBooking::where('payment_status', 'paid')->count());

        $this->assertTrue($holds->capture($hold));
        $this->assertFalse($holds->capture($hold));
        $this->assertNotNull($holds->release($hold, 'คืนทดสอบ', 'thing_refund'));
        $this->assertNull($holds->release($hold, 'คืนซ้ำ', 'thing_refund'));
        $this->assertSame(5000.0, $this->balance());
        // คืนแล้วเรื่องเดิมล็อกใหม่ได้
        $this->assertSame('held', $holds->hold($wallet->fresh(), 5, 'test', 'thing', 1, 'ล็อกใหม่')->status);
    }

    public function test_app_wallet_shows_locked_money_apart(): void
    {
        $this->provider();
        $booking = $this->placeCall();
        Sanctum::actingAs($this->buyer);

        $this->getJson('/api/v1/wallet')->assertOk()
            ->assertJsonPath('data.availableBalance', 4970)
            ->assertJsonPath('data.heldBalance', 30)
            ->assertJsonPath('data.thisMonthExpense', 0);
        $this->getJson('/api/v1/wallet/transactions')->assertOk()->assertJsonPath('data.items.0.holdState', 'held');
        $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk()->assertJsonPath('data.job.fee_state', 'held');
    }
}
