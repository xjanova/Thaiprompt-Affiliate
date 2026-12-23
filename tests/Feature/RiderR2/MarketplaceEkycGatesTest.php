<?php

namespace Tests\Feature\RiderR2;

use App\Services\RiderDispatchService;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\RiderR2\Concerns\BuildsTimeoutFixtures;

/**
 * 🪪 ด่าน eKYC ที่เหลือ (2026-10-13 — ต้องใช้ MySQL)
 *
 * - การกระจายงานไม่เสนองานให้ไรเดอร์ที่ยังไม่ผ่าน eKYC (เมื่อเปิด ekyc.enforce) — ไรเดอร์เหล่านี้กดรับงานไม่ได้อยู่แล้ว
 */
#[Group('rider-r2')]
class MarketplaceEkycGatesTest extends HandoverTestCase
{
    use BuildsTimeoutFixtures;

    public function test_dispatch_skips_riders_without_ekyc_when_enforced(): void
    {
        [$order] = $this->makeDeferredShopOrder();
        $job = $this->makeOpenShopJob($order);

        $verified = $this->onlineRider();
        $unverified = $this->onlineRider();
        $unverified->user->forceFill(['kyc_status' => null, 'kyc_verified_at' => null])->save();

        $dispatch = app(RiderDispatchService::class);

        // ปิดบังคับ (สวิตช์ฉุกเฉิน) → เสนอได้ทั้งคู่
        config(['ekyc.enforce' => false]);
        $ids = $dispatch->findEligibleRiders($job->fresh(), 5)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $verified->id, $ids);
        $this->assertContains((int) $unverified->id, $ids);

        config(['ekyc.enforce' => true]);
        $ids = $dispatch->findEligibleRiders($job->fresh(), 5)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $verified->id, $ids);
        $this->assertNotContains((int) $unverified->id, $ids);

        // กระจายงานจริงแจ้งเฉพาะคนที่ผ่าน eKYC
        $dispatch->broadcast($job->fresh(), 5);
        $candidates = array_map('intval', $job->fresh()->candidate_riders ?? []);
        $this->assertContains((int) $verified->id, $candidates);
        $this->assertNotContains((int) $unverified->id, $candidates);
        $this->assertSame(0, $this->notificationCount($unverified->user_id, 'rider_job_offer'));
    }
}
