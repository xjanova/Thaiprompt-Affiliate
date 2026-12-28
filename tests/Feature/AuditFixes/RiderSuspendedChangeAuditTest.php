<?php

namespace Tests\Feature\AuditFixes;

use App\Models\Rider;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * audit: ไรเดอร์ที่ถูกระงับเปลี่ยนยานพาหนะ/เอกสารได้โดยไม่ถูกตรวจ แล้ว unsuspend แล้วออนไลน์เลย
 */
class RiderSuspendedChangeAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        $this->withHeader('X-App-Build', (string) config('rider.min_app_build'));
    }

    private function makeSuspendedRider(): Rider
    {
        $user = User::factory()->create();
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();

        $rider = new Rider;
        $rider->forceFill([
            'user_id' => $user->id,
            'full_name' => 'ไรเดอร์ '.$user->id,
            'phone' => '08'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT),
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspension_reason' => 'ทดสอบ',
            'availability' => 'offline',
            'rider_type' => 'delivery',
            'vehicle_type' => 'bicycle',
            'gps_permission_granted' => true,
            'approved_at' => now()->subMonth(), // เคยผ่านการอนุมัติ
        ])->save();
        app(WalletService::class)->getOrCreateWallet($user);

        return $rider->fresh();
    }

    public function test_suspended_rider_vehicle_change_waits_for_admin_and_survives_unsuspend(): void
    {
        $rider = $this->makeSuspendedRider();
        Sanctum::actingAs($rider->user);

        $this->putJson('/api/v1/rider/profile', [
            'phone' => $rider->phone,
            'vehicle_type' => 'motorcycle',
            'vehicle_plate' => '1กข 999',
        ])->assertOk()->assertJsonPath('data.vehicle_requested', true);

        $before = $rider->vehicle_type;
        $this->assertSame($before, $rider->fresh()->vehicle_type, 'รถใหม่ต้องไม่ถูกใช้ก่อนแอดมินอนุมัติ');

        // ยกเลิกการระงับไม่ได้ทำให้รถคันใหม่ผ่านไปด้วย
        $rider->fresh()->unsuspend(User::factory()->create());
        $after = $rider->fresh();
        $this->assertSame('approved', $after->status);
        $this->assertSame($before, $after->vehicle_type);
        $this->assertTrue(\App\Models\RiderVehicleRequest::pending()->where('rider_id', $rider->id)->exists());
    }

    public function test_never_approved_rider_is_not_flagged(): void
    {
        $rider = $this->makeSuspendedRider();
        $rider->forceFill(['approved_at' => null])->save();
        Sanctum::actingAs($rider->user);

        $this->putJson('/api/v1/rider/profile', [
            'phone' => $rider->phone,
            'vehicle_type' => 'motorcycle',
            'vehicle_plate' => '1กข 999',
        ])->assertOk();

        $this->assertNull($rider->fresh()->documents_changed_at);
    }
}
