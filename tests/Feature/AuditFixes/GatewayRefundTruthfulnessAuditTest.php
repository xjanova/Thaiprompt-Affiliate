<?php

namespace Tests\Feature\AuditFixes;

use App\Models\Notification;
use App\Models\PaymentTransaction;
use App\Models\ServiceBooking;
use App\Models\User;
use App\Services\Payment\CreditCardProvider;
use App\Services\Payment\PaymentService;
use App\Services\ServiceBookingService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: คืนเงินผ่าน gateway ต้องไม่บอกว่า "สำเร็จ" ทั้งที่ไม่ได้คืนจริง
 *  - CreditCardProvider::refund ตอบ manual_required (เดิม completed)
 *  - การจองที่จ่ายผ่าน gateway ถูกคืนเป็นเครดิตกระเป๋า → จดไว้ใน metadata + แจ้งแอดมิน
 *  - PaymentService::refundPayment (increment กระเป๋าตรง ไม่ล็อก ไม่มีผู้เรียก) ถูกลบ
 */
class GatewayRefundTruthfulnessAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function paidBooking(User $customer, string $method, float $total = 800.0): ServiceBooking
    {
        $categoryId = DB::table('service_categories')->insertGetId([
            'name' => 'ซ่อมแอร์', 'slug' => 'ac-'.Str::random(6), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $serviceId = DB::table('services')->insertGetId([
            'category_id' => $categoryId, 'owner_id' => User::factory()->create()->id, 'name' => 'ล้างแอร์',
            'slug' => 'ac-clean-'.Str::random(6), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $id = DB::table('service_bookings')->insertGetId([
            'booking_number' => 'SB-'.Str::random(8), 'user_id' => $customer->id, 'service_id' => $serviceId,
            'scheduled_at' => now()->addDays(5), 'total_amount' => $total, 'payment_method' => $method,
            'payment_status' => 'paid', 'status' => 'paid', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ServiceBooking::findOrFail($id);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }

    public function test_credit_card_refund_stub_never_reports_completed(): void
    {
        $result = (new CreditCardProvider)->refund(new PaymentTransaction(['transaction_id' => 'TX-1']), 100.0);

        $this->assertSame('manual_required', $result['status']);
        $this->assertNotSame('completed', $result['status']);
        $this->assertEquals(100.0, $result['refund_amount']);
    }

    public function test_dead_raw_increment_refund_method_is_gone(): void
    {
        $this->assertFalse(method_exists(PaymentService::class, 'refundPayment'));
    }

    public function test_card_booking_refund_credits_wallet_and_records_a_manual_gateway_refund_for_admin(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create();
        $booking = $this->paidBooking($customer, 'card');

        app(ServiceBookingService::class)->cancelBooking($booking, 'ลูกค้ายกเลิก');

        $this->assertEquals(800.0, (float) app(WalletService::class)->getOrCreateWallet($customer)->fresh()->balance);
        $fresh = $booking->fresh();
        $this->assertSame('refunded', $fresh->payment_status);
        $this->assertSame('manual_required', $fresh->metadata['gateway_refund']['status'] ?? null);
        $this->assertSame('wallet_credit', $fresh->metadata['gateway_refund']['refunded_as'] ?? null);

        $note = Notification::where('user_id', $admin->id)->where('type', 'service_booking_gateway_refund')->sole();
        $this->assertStringContainsString($booking->booking_number, $note->message);
        $this->assertStringContainsString('800.00', $note->message);
    }

    public function test_wallet_booking_refund_needs_no_gateway_action(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create();
        $booking = $this->paidBooking($customer, 'wallet');

        app(ServiceBookingService::class)->cancelBooking($booking, 'ลูกค้ายกเลิก');

        $this->assertArrayNotHasKey('gateway_refund', $booking->fresh()->metadata ?? []);
        $this->assertSame(0, Notification::where('user_id', $admin->id)->where('type', 'service_booking_gateway_refund')->count());
    }
}
