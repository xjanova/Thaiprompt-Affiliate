<?php

namespace Tests\Feature\AuditFixes;

use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Services\Seller\SellerApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: อนุมัติผู้ขาย ต้องไม่ทับค่าคอมที่แอดมินตั้งไว้ และไม่ตั้ง subscription active ถ้าไม่มีแพ็กเกจ
 */
class SellerApprovalKeepsAdminSettingsAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function pendingStore(array $attrs = []): VendorStore
    {
        $owner = User::factory()->create(['role' => 'user']);

        return VendorStore::create(array_merge([
            'user_id' => $owner->id,
            'store_name' => 'ร้านทดสอบ '.Str::random(4),
            'store_slug' => 'shop-'.$owner->id.'-'.Str::lower(Str::random(6)),
            'status' => 'pending',
            'is_active' => false,
        ], $attrs));
    }

    private function freePackage(float $rate): VendorPackage
    {
        return VendorPackage::create([
            'package_name' => 'Free', 'package_slug' => 'free', 'display_name' => 'ฟรี',
            'price' => 0, 'setup_fee' => 0, 'currency' => 'THB', 'commission_rate' => $rate,
            'trial_days' => 0, 'sort_order' => 1, 'is_active' => true, 'features' => ['x'],
        ]);
    }

    public function test_admin_set_commission_rate_is_kept_on_approval(): void
    {
        $this->freePackage(15);
        $store = $this->pendingStore(['commission_rate' => 7.5]);

        $result = app(SellerApplicationService::class)->approve($store);

        $this->assertTrue($result['ok']);
        $this->assertEquals(7.5, (float) $store->fresh()->commission_rate, 'ค่าคอมที่แอดมินตั้งไว้ต้องไม่ถูกทับ');
    }

    public function test_untouched_default_rate_takes_the_free_package_rate(): void
    {
        $free = $this->freePackage(15);
        $store = $this->pendingStore(); // ค่าเริ่มต้น 10.00

        app(SellerApplicationService::class)->approve($store);

        $fresh = $store->fresh();
        $this->assertEquals(15.0, (float) $fresh->commission_rate);
        $this->assertSame($free->id, (int) $fresh->package_id);
        $this->assertSame('active', $fresh->subscription_status);
    }

    public function test_no_free_package_does_not_fake_an_active_subscription(): void
    {
        $store = $this->pendingStore();
        $before = $store->fresh()->subscription_status;

        $result = app(SellerApplicationService::class)->approve($store);

        $this->assertTrue($result['ok']);
        $fresh = $store->fresh();
        $this->assertNull($fresh->package_id);
        $this->assertSame($before, $fresh->subscription_status, 'ไม่มีแพ็กเกจ → ห้ามตั้ง active');
        $this->assertSame('active', $fresh->status);
    }
}
