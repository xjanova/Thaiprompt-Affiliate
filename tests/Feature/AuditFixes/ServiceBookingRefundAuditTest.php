<?php

namespace Tests\Feature\AuditFixes;

use App\Models\ServiceBooking;
use App\Models\ServiceBookingPenalty;
use App\Models\User;
use App\Services\AntiAbuseService;
use App\Services\ServiceBookingService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * audit: ยกเลิกการจอง — คืนเงินทุกช่องทางชำระ + หักค่าปรับยกเลิกออกจากยอดคืน
 */
class ServiceBookingRefundAuditTest extends TestCase
{
    use RefreshDatabase;

    private function paidBooking(User $customer, string $method, $scheduledAt, float $total = 1000.0, string $status = 'provider_accepted'): ServiceBooking
    {
        $categoryId = DB::table('service_categories')->insertGetId([
            'name' => 'ทำความสะอาด', 'slug' => 'cleaning-'.Str::random(6), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $serviceId = DB::table('services')->insertGetId([
            'category_id' => $categoryId, 'owner_id' => User::factory()->create()->id, 'name' => 'ทำความสะอาดบ้าน',
            'slug' => 'home-'.Str::random(6), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $id = DB::table('service_bookings')->insertGetId([
            'booking_number' => 'SB-'.Str::random(8),
            'user_id' => $customer->id,
            'service_id' => $serviceId,
            'scheduled_at' => $scheduledAt,
            'total_amount' => $total,
            'payment_method' => $method,
            'payment_status' => 'paid',
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ServiceBooking::findOrFail($id);
    }

    private function balance(User $user): float
    {
        return (float) app(WalletService::class)->getOrCreateWallet($user)->fresh()->balance;
    }

    public function test_promptpay_paid_booking_is_refunded_to_wallet_when_cancelled(): void
    {
        $customer = User::factory()->create();
        $booking = $this->paidBooking($customer, 'promptpay', now()->addDays(5));

        $result = app(AntiAbuseService::class)->cancelBooking($booking, 'user', 'เปลี่ยนใจ');

        $this->assertTrue($result['success']);
        $this->assertSame('refunded', $booking->fresh()->payment_status);
        $this->assertEquals(1000.0, $this->balance($customer));
    }

    public function test_card_paid_booking_cancelled_via_booking_service_is_refunded_once(): void
    {
        $customer = User::factory()->create();
        $booking = $this->paidBooking($customer, 'card', now()->addDays(5), 800.0, 'paid');

        $service = app(ServiceBookingService::class);
        $service->cancelBooking($booking, 'ลูกค้ายกเลิก');
        $this->assertSame('refunded', $booking->fresh()->payment_status);
        $this->assertEquals(800.0, $this->balance($customer));

        // เรียกซ้ำต้องไม่คืนซ้ำ
        $service->refundPayment($booking->fresh());
        $this->assertEquals(800.0, $this->balance($customer));
    }

    public function test_customer_late_cancellation_fee_is_deducted_from_the_refund(): void
    {
        $customer = User::factory()->create();
        // ยกเลิกก่อนนัด ~3 ชม. → ค่าปรับ 30%
        $booking = $this->paidBooking($customer, 'wallet', now()->addHours(3));

        $result = app(AntiAbuseService::class)->cancelBooking($booking, 'user', 'ยกเลิกกระทันหัน');

        $this->assertTrue($result['success']);
        $this->assertEquals(300.0, (float) $result['fee']);
        $this->assertEquals(700.0, $this->balance($customer), 'ยอดคืน = 1000 - ค่าปรับ 300');
        $penalty = ServiceBookingPenalty::where('service_booking_id', $booking->id)->firstOrFail();
        $this->assertSame('charged', $penalty->status, 'หักจากยอดคืนแล้ว ไม่ต้องเรียกเก็บซ้ำ');
    }

    public function test_provider_cancellation_refunds_the_customer_in_full(): void
    {
        $customer = User::factory()->create();
        $booking = $this->paidBooking($customer, 'wallet', now()->addHours(3));

        app(AntiAbuseService::class)->cancelBooking($booking, 'provider', 'ผู้ให้บริการติดธุระ');

        $this->assertEquals(1000.0, $this->balance($customer));
    }

    /** ใส่ PIN ผิดจนล็อกชั่วคราว = ยังรับเงินคืนได้ · ถูกระงับจริง = บอกเหตุผล ไม่ปิดการจองแบบไม่ได้เงิน */
    public function test_refund_reaches_a_pin_locked_wallet_but_not_a_suspended_one(): void
    {
        $customer = User::factory()->create();
        $wallet = app(WalletService::class)->getOrCreateWallet($customer);
        $booking = $this->paidBooking($customer, 'wallet', now()->addDays(5), 800.0);

        $wallet->forceFill(['status' => 'suspended'])->save();
        try {
            app(ServiceBookingService::class)->refundPayment($booking);
            $this->fail('ต้องปฏิเสธ');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('ระงับ', $e->getMessage());
        }
        $this->assertSame('paid', $booking->fresh()->payment_status);
        $this->assertEquals(0.0, $this->balance($customer));

        // ยกเลิกผ่านแอป (มีค่าปรับ) = ตอบเหตุผล ไม่ใช่ error 500 และการจองยังอยู่
        Sanctum::actingAs($customer);
        $response = $this->postJson("/api/v1/bookings/{$booking->id}/cancel-with-penalty", ['reason' => 'เปลี่ยนใจ']);
        $this->assertSame(400, $response->status(), (string) $response->getContent());
        $this->assertStringContainsString('ระงับ', (string) $response->json('message'));
        $this->assertSame('provider_accepted', $booking->fresh()->status);

        $wallet->forceFill(['status' => 'active'])->save();
        $wallet->lockTemporary(30);
        app(ServiceBookingService::class)->cancelBooking($booking->fresh(), 'ลูกค้ายกเลิก');
        $this->assertSame('refunded', $booking->fresh()->payment_status);
        $this->assertEquals(800.0, $this->balance($customer));
    }
}
