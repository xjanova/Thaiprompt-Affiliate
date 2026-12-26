<?php

namespace Tests\Feature\AuditFixes;

use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Models\VendorSubscription;
use App\Services\VendorSubscriptionService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: เปิดร้านค้า — ทดลองใช้ซ้ำ / ร้านที่แอดมินลบ / ยอดแพ็กเกจ
 */
class SellerOnboardingAuditTest extends TestCase
{
    use RefreshDatabase;

    private function package(array $extra = []): VendorPackage
    {
        $slug = 'pkg-'.Str::lower(Str::random(6));

        return VendorPackage::create(array_merge([
            'package_name' => $slug,
            'package_slug' => $slug,
            'display_name' => 'แพ็กเกจ '.$slug,
            'price' => 500,
            'yearly_price' => 5000,
            'setup_fee' => 0,
            'currency' => 'THB',
            'commission_rate' => 10,
            'trial_days' => 7,
            'sort_order' => 1,
            'is_active' => true,
            'features' => ['สินค้าไม่จำกัด'],
        ], $extra));
    }

    private function kycSeller(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'seller', 'kyc_status' => 'approved'])->save();

        return $user->fresh();
    }

    private function bareStore(User $user, string $slug): VendorStore
    {
        return VendorStore::create([
            'user_id' => $user->id,
            'store_name' => 'ร้าน '.$slug,
            'store_slug' => $slug.'-'.$user->id,
            'status' => 'active',
            'is_active' => true,
        ]);
    }

    public function test_create_store_twice_does_not_restart_the_trial(): void
    {
        $user = $this->kycSeller();
        $package = $this->package();

        $this->actingAs($user)->post(route('seller.onboarding.create-store'), [
            'store_name' => 'ร้านทดลอง', 'package_id' => $package->id,
        ])->assertRedirect();

        $store = VendorStore::where('user_id', $user->id)->firstOrFail();
        $firstTrialEnd = $store->trial_ends_at;
        $this->assertNotNull($firstTrialEnd);
        $this->assertSame(1, VendorSubscription::where('store_id', $store->id)->where('subscription_type', 'trial')->count());

        // ผ่านไป 3 วันแล้วกดสร้างร้านซ้ำ → ต้องไม่ได้ทดลองใหม่
        $this->travel(3)->days();
        $this->actingAs($user)->post(route('seller.onboarding.create-store'), [
            'store_name' => 'ร้านทดลอง', 'package_id' => $package->id,
        ])->assertRedirect();

        $store->refresh();
        $this->assertTrue($firstTrialEnd->equalTo($store->trial_ends_at), 'trial_ends_at ต้องไม่ถูกตั้งใหม่');
        $this->assertSame(1, VendorSubscription::where('store_id', $store->id)->where('subscription_type', 'trial')->count());
        $this->assertSame(1, VendorSubscription::where('store_id', $store->id)->where('status', 'pending')->count(), 'ต้องไปชำระเงินแทน');
    }

    public function test_trial_row_is_not_left_pending_payment(): void
    {
        $user = $this->kycSeller();
        $package = $this->package();

        $this->actingAs($user)->post(route('seller.onboarding.create-store'), [
            'store_name' => 'ร้านทดลอง', 'package_id' => $package->id,
        ]);

        $trial = VendorSubscription::where('subscription_type', 'trial')->firstOrFail();
        $this->assertSame('paid', $trial->payment_status);
        $this->assertEquals(0, (float) $trial->amount);
    }

    public function test_seller_whose_store_was_deleted_by_admin_cannot_create_a_new_one(): void
    {
        $user = $this->kycSeller();
        $package = $this->package();

        $this->actingAs($user)->post(route('seller.onboarding.create-store'), [
            'store_name' => 'ร้านเดิม', 'package_id' => $package->id,
        ]);
        VendorStore::where('user_id', $user->id)->firstOrFail()->delete(); // แอดมินลบร้าน

        $this->actingAs($user)->post(route('seller.onboarding.create-store'), [
            'store_name' => 'ร้านใหม่', 'package_id' => $package->id,
        ])->assertRedirect(route('seller.onboarding.index'))->assertSessionHas('error');

        $this->assertSame(0, VendorStore::where('user_id', $user->id)->count());
        $this->assertSame(1, VendorStore::onlyTrashed()->where('user_id', $user->id)->count());
    }

    public function test_skip_package_is_blocked_for_deleted_store_owner(): void
    {
        $user = $this->kycSeller();
        $this->package(['package_slug' => 'free', 'price' => 0, 'yearly_price' => null, 'trial_days' => 0]);
        $this->bareStore($user, 'old')->delete();

        $this->actingAs($user)->post(route('seller.onboarding.skip-package'))
            ->assertRedirect(route('seller.onboarding.index'))->assertSessionHas('error');

        $this->assertSame(0, VendorStore::where('user_id', $user->id)->count());
    }

    public function test_wallet_payment_records_the_amount_actually_charged_including_setup_fee(): void
    {
        $user = $this->kycSeller();
        $package = $this->package(['setup_fee' => 200, 'trial_days' => 0]);
        $store = $this->bareStore($user, 'a');

        $service = app(VendorSubscriptionService::class);
        $sub = $service->createPendingSubscription($store, $package, 'monthly');
        $this->assertEquals(700.0, $service->totalDue($sub));

        $wallets = app(WalletService::class);
        $wallets->deposit($wallets->getOrCreateShopWallet($user), 1000, 'topup');

        $paid = $service->payWithWallet($sub, $user);
        $this->assertSame('paid', $paid->payment_status);
        $this->assertEquals(700.0, (float) $paid->amount, 'amount ต้องตรงกับยอดที่หักจริง');
    }

    public function test_trial_row_does_not_waive_the_setup_fee(): void
    {
        $user = $this->kycSeller();
        $package = $this->package(['setup_fee' => 200, 'trial_days' => 0]);
        $store = $this->bareStore($user, 'b');
        VendorSubscription::create([
            'store_id' => $store->id, 'package_id' => $package->id, 'subscription_type' => 'trial',
            'amount' => 0, 'currency' => 'THB', 'status' => 'active', 'payment_status' => 'paid',
            'started_at' => now(), 'expires_at' => now()->addDays(7), 'auto_renew' => false,
        ]);

        $service = app(VendorSubscriptionService::class);
        $sub = $service->createPendingSubscription($store, $package, 'monthly');

        $this->assertEquals(700.0, $service->totalDue($sub));
    }
}
