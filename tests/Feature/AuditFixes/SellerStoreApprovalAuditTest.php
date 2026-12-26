<?php

namespace Tests\Feature\AuditFixes;

use App\Models\Notification;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Services\Seller\SellerApplicationService;
use App\Services\Seller\SellerPanelGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: ผ่าน KYC = ร้านอนุมัติทันที · หน้ารออนุมัติ (ไม่ใช่ 403 ระงับ) · อนุมัติแล้วคงสิทธิ์ทดลองเดิม
 *        · "ร้านปัจจุบัน" ตัวเดียว · ยกเลิกแพ็กเกจฟรีไม่ 404 · อนุมัติโดยยังไม่ผ่าน KYC = เตือนแอดมิน
 */
class SellerStoreApprovalAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function package(array $extra = []): VendorPackage
    {
        $slug = $extra['package_slug'] ?? 'pkg-'.Str::lower(Str::random(6));

        return VendorPackage::create(array_merge([
            'package_name' => $slug, 'package_slug' => $slug, 'display_name' => 'แพ็กเกจ '.$slug,
            'price' => 500, 'yearly_price' => 5000, 'setup_fee' => 0, 'currency' => 'THB',
            'commission_rate' => 10, 'trial_days' => 7, 'sort_order' => 1, 'is_active' => true,
            'features' => ['สินค้าไม่จำกัด'],
        ], $extra));
    }

    private function freePackage(): VendorPackage
    {
        return $this->package(['package_slug' => 'free', 'price' => 0, 'yearly_price' => null, 'trial_days' => 0, 'commission_rate' => 15]);
    }

    private function kycSeller(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'seller', 'kyc_status' => 'approved'])->save();

        return $user->fresh();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin->fresh();
    }

    public function test_store_created_from_onboarding_opens_immediately_for_kyc_owner(): void
    {
        $admin = $this->admin();
        $this->freePackage();
        $user = $this->kycSeller();

        $this->actingAs($user)->post(route('seller.onboarding.skip-package'))
            ->assertRedirect(route('seller.dashboard'));

        $store = VendorStore::where('user_id', $user->id)->sole();
        $this->assertSame('active', $store->status);
        $this->assertTrue((bool) $store->is_active);
        $this->assertTrue(app(SellerPanelGate::class)->check($user->fresh())['ok']);
        $this->assertTrue(Notification::where('user_id', $admin->id)->where('type', 'seller_application')->exists(), 'ต้องแจ้งแอดมิน');
    }

    public function test_pending_store_shows_waiting_page_until_admin_approves(): void
    {
        $admin = $this->admin();
        $free = $this->freePackage();
        $user = $this->kycSeller();

        // คำขอค้างจากก่อนหน้านี้ (สร้างตรงๆ — ไม่ผ่านฟอร์มที่อนุมัติทันที)
        $store = VendorStore::create([
            'user_id' => $user->id, 'store_name' => 'ร้านค้าง', 'store_slug' => 'w-'.$user->id,
            'status' => 'pending', 'is_active' => false, 'package_id' => $free->id, 'subscription_status' => 'active',
        ]);

        // หลังร้าน → หน้ารออนุมัติ ไม่ใช่หน้า "ถูกระงับ"
        $this->actingAs($user)->get(route('seller.dashboard'))
            ->assertStatus(403)
            ->assertSee('ร้านของคุณกำลังรอทีมงานอนุมัติ')
            ->assertDontSee('ถูกระงับ');

        $this->actingAs($user)->getJson(route('seller.dashboard'))
            ->assertStatus(403)->assertJson(['code' => 'STORE_PENDING']);

        $gate = app(SellerPanelGate::class)->check($user);
        $this->assertFalse($gate['ok']);
        $this->assertSame('STORE_PENDING', $gate['code']);

        // แอดมินอนุมัติ → เปิดร้าน
        $result = app(SellerApplicationService::class)->approve($store, $admin);
        $this->assertTrue($result['ok']);
        $this->assertSame('active', $store->fresh()->status);
        $this->assertTrue((bool) $store->fresh()->is_active);
        $this->assertTrue(app(SellerPanelGate::class)->check($user->fresh())['ok']);
    }

    public function test_create_store_with_trial_opens_immediately_and_keeps_the_trial(): void
    {
        $package = $this->package();
        $user = $this->kycSeller();

        $this->actingAs($user)->post(route('seller.onboarding.create-store'), [
            'store_name' => 'ร้านทดลอง', 'package_id' => $package->id,
        ])->assertRedirect(route('seller.dashboard'));

        $store = VendorStore::where('user_id', $user->id)->sole();
        $this->assertSame('active', $store->status);
        $this->assertSame('trial', $store->subscription_status, 'อนุมัติต้องไม่เปลี่ยนสิทธิ์ทดลองเป็นแพ็กเกจถาวร');
        $this->assertNotNull($store->trial_ends_at);
        $this->assertTrue($store->trial_ends_at->isFuture());
        $this->assertSame($package->id, (int) $store->package_id);
    }

    public function test_existing_active_store_is_untouched(): void
    {
        $free = $this->freePackage();
        $user = $this->kycSeller();
        $store = VendorStore::create([
            'user_id' => $user->id, 'store_name' => 'ร้านเดิม', 'store_slug' => 'old-'.$user->id,
            'status' => 'active', 'is_active' => true, 'package_id' => $free->id, 'subscription_status' => 'active',
        ]);

        $this->actingAs($user)->post(route('seller.onboarding.skip-package'))->assertRedirect(route('seller.dashboard'));

        $this->assertSame('active', $store->fresh()->status);
        $this->assertTrue((bool) $store->fresh()->is_active);
        $this->assertTrue(app(SellerPanelGate::class)->check($user)['ok']);
    }

    public function test_current_store_is_the_newest_non_deleted_row_everywhere(): void
    {
        $user = $this->kycSeller();
        $older = VendorStore::create(['user_id' => $user->id, 'store_name' => 'A', 'store_slug' => 'a-'.$user->id, 'status' => 'suspended', 'is_active' => false]);
        $newer = VendorStore::create(['user_id' => $user->id, 'store_name' => 'B', 'store_slug' => 'b-'.$user->id, 'status' => 'active', 'is_active' => true]);
        $deleted = VendorStore::create(['user_id' => $user->id, 'store_name' => 'C', 'store_slug' => 'c-'.$user->id, 'status' => 'active', 'is_active' => true]);
        $deleted->delete();

        $this->assertSame($newer->id, VendorStore::currentFor($user)->id);
        $this->assertSame($newer->id, app(SellerApplicationService::class)->latestStore($user)->id);
        $this->assertNotSame($older->id, VendorStore::currentFor($user->id)->id);
    }

    public function test_cancelling_a_free_package_without_subscription_row_returns_a_thai_message(): void
    {
        $free = $this->freePackage();
        $user = $this->kycSeller();
        $store = VendorStore::create([
            'user_id' => $user->id, 'store_name' => 'ร้านฟรี', 'store_slug' => 'free-'.$user->id,
            'status' => 'active', 'is_active' => true, 'package_id' => $free->id, 'subscription_status' => 'active',
        ]);

        $this->actingAs($user)->from(route('seller.packages'))
            ->post(route('seller.packages.cancel'), ['reason' => 'ไม่ใช้แล้ว'])
            ->assertRedirect(route('seller.packages'))
            ->assertSessionHas('error', 'ร้านของคุณไม่มีแพ็กเกจแบบชำระเงินที่ใช้งานอยู่ จึงไม่มีแพ็กเกจให้ยกเลิก');

        $this->assertSame('active', $store->fresh()->subscription_status);
    }

    public function test_approval_warns_when_owner_has_not_passed_kyc(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $store = VendorStore::create([
            'user_id' => $owner->id, 'store_name' => 'ร้านใหม่', 'store_slug' => 'n-'.$owner->id,
            'status' => 'pending', 'is_active' => false,
        ]);

        $result = app(SellerApplicationService::class)->approve($store);

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['kyc_approved']);
        $this->assertStringContainsString('ยังไม่ผ่านการยืนยันตัวตน (KYC)', $result['message']);

        $kycOwner = $this->kycSeller();
        $store2 = VendorStore::create([
            'user_id' => $kycOwner->id, 'store_name' => 'ร้าน KYC', 'store_slug' => 'k-'.$kycOwner->id,
            'status' => 'pending', 'is_active' => false,
        ]);
        $ok = app(SellerApplicationService::class)->approve($store2);
        $this->assertTrue($ok['kyc_approved']);
        $this->assertStringNotContainsString('ยังไม่ผ่านการยืนยันตัวตน', $ok['message']);
    }
}
