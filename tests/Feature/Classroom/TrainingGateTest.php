<?php

namespace Tests\Feature\Classroom;

use App\Exceptions\FreshMarketException;
use App\Models\FreshMarketSeller;
use App\Models\Rider;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Classroom\ClassroomCertifier;
use App\Services\Classroom\TrainingGate;
use App\Services\FreshMarketShopPresenceService;
use App\Services\Seller\SellerApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * 🎓 ร้านใหม่ / ไรเดอร์ใหม่ต้องสอบผ่านคอร์สเบื้องต้นก่อนเปิดร้าน / รับงาน (2026-12-25)
 */
class TrainingGateTest extends TestCase
{
    use BuildsClassroomFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['classroom.gate.enabled' => true]);
        $this->resetClassroom();
    }

    private function rider(array $overrides = []): Rider
    {
        $user = User::factory()->create();
        $user->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()])->save();

        $rider = new Rider;
        $rider->forceFill(array_merge([
            'user_id' => $user->id,
            'full_name' => 'ไรเดอร์ '.$user->id,
            'phone' => '08'.str_pad((string) $user->id, 8, '0', STR_PAD_LEFT),
            'status' => 'approved',
            'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle',
            'approved_at' => now(),
        ], $overrides))->save();

        return $rider->fresh();
    }

    private function shop(): FreshMarketSeller
    {
        return FreshMarketSeller::create([
            'user_id' => User::factory()->create()->id,
            'shop_name' => 'แผงทดสอบ',
            'phone' => '0812345678',
            'address' => 'ตลาดทดสอบ',
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'is_open' => false,
        ]);
    }

    private function pendingStore(): VendorStore
    {
        $user = User::factory()->create();

        return VendorStore::create([
            'user_id' => $user->id,
            'store_name' => 'ร้าน e-commerce '.$user->id,
            'store_slug' => 'gate-'.$user->id,
            'business_type' => 'individual',
            'status' => 'pending',
            'is_active' => false,
        ]);
    }

    public function test_new_rider_cannot_work_until_the_rider_course_is_passed(): void
    {
        [$course] = $this->readyCourse('rider');
        $rider = $this->rider();

        $this->assertSame(TrainingGate::CODE, $rider->onlineBlockReason()['code'] ?? null);

        app(ClassroomCertifier::class)->certify($rider->user, $course);

        $this->assertNull($rider->fresh()->onlineBlockReason());
    }

    public function test_rider_who_was_already_working_is_not_asked_to_take_the_exam(): void
    {
        $this->readyCourse('rider');

        $rider = $this->rider();
        $rider->forceFill(['training_required' => false])->save();

        $this->assertNull($rider->fresh()->onlineBlockReason());
    }

    public function test_nobody_is_locked_out_when_the_course_cannot_be_taken(): void
    {
        $rider = $this->rider();
        $this->assertNull($rider->onlineBlockReason(), 'ไม่มีคอร์ส = ไม่บังคับ');

        $this->makeLesson($this->makeCourse('rider'));
        $this->assertNull($rider->onlineBlockReason(), 'ไม่มีข้อสอบ = ไม่บังคับ');
    }

    public function test_new_fresh_market_shop_cannot_open_until_the_seller_course_is_passed(): void
    {
        [$course] = $this->readyCourse('seller');
        $shop = $this->shop();
        $presence = app(FreshMarketShopPresenceService::class);

        try {
            $presence->open($shop, []);
            $this->fail('ร้านที่ยังไม่สอบต้องเปิดไม่ได้');
        } catch (FreshMarketException $e) {
            $this->assertStringContainsString($course->title, $e->getMessage());
        }
        $this->assertFalse((bool) $shop->fresh()->is_open);
        $this->assertStringContainsString($course->title, (string) $shop->fresh()->ownerClosedMessage());

        app(ClassroomCertifier::class)->certify($shop->user, $course);

        $this->assertTrue((bool) $presence->open($shop->fresh(), [])['seller']->is_open);
    }

    public function test_new_online_store_is_not_approved_before_passing_and_is_approved_after(): void
    {
        [$course] = $this->readyCourse('seller');
        $store = $this->pendingStore();
        $service = app(SellerApplicationService::class);

        $this->assertSame(TrainingGate::CODE, $service->approve($store)['code']);
        $this->assertSame('pending', $store->fresh()->status);

        app(ClassroomCertifier::class)->certify($store->user, $course);

        // สอบผ่านแล้ว: เข้ากติกาอนุมัติเดิม (อัตโนมัติถ้าเข้าเงื่อนไข ไม่งั้นแอดมินกดได้)
        if ($store->fresh()->status === 'pending') {
            $this->assertTrue($service->approve($store->fresh())['ok']);
        }
        $this->assertSame('active', $store->fresh()->status);
    }
}
