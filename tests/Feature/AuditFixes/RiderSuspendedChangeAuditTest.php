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

    public function test_suspended_rider_vehicle_change_is_flagged_for_review_and_survives_unsuspend(): void
    {
        $rider = $this->makeSuspendedRider();
        Sanctum::actingAs($rider->user);

        $this->putJson('/api/v1/rider/profile', [
            'phone' => $rider->phone,
            'vehicle_type' => 'motorcycle',
            'vehicle_plate' => '1กข 999',
        ])->assertOk()->assertJsonPath('data.vehicle_changed', true);

        $fresh = $rider->fresh();
        $this->assertNotNull($fresh->documents_changed_at, 'ต้องถูกตั้งธงให้แอดมินตรวจเอกสารใหม่');

        // แอดมินยกเลิกการระงับ → ยังออนไลน์ไม่ได้จนกว่าจะตรวจเอกสาร
        $fresh->unsuspend(User::factory()->create());
        $after = $fresh->fresh();
        $this->assertSame('approved', $after->status);
        $this->assertSame('DOCUMENTS_REVIEW_PENDING', $after->onlineBlockReason()['code'] ?? null);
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
