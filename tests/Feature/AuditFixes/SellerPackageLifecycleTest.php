<?php

namespace Tests\Feature\AuditFixes;

use App\Models\Product;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Models\VendorSubscription;
use App\Services\Seller\SellerPanelGate;
use App\Services\VendorSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * วงจรแพ็กเกจร้านค้า (ผลไล่เช็คฝั่งร้านค้า 2026-12-18)
 *
 * - ยกเลิกแพ็กเกจเสียเงิน = หยุดต่ออายุ ร้านยังใช้ได้ถึงวันหมดอายุของรอบที่จ่ายแล้ว (เดิมถูกล็อกทันที ไม่คืนเงิน)
 * - แพ็กเกจเสียเงินหมดอายุ → กลับเป็นแพ็กเกจฟรีและอัตรา GP ของแพ็กเกจฟรี (เดิมไม่มีงานตัดตอนหมดอายุ)
 * - จำนวนสินค้าสูงสุดของแพ็กเกจถูกบังคับตอนเพิ่มสินค้าใหม่ ทั้งเว็บและแอป (เดิมแสดงผลอย่างเดียว)
 *
 * ใช้ MySQL (RefreshDatabase)
 */
class SellerPackageLifecycleTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
        Storage::fake('public');
        $this->setGpRate(10);
    }

    private function package(string $slug, float $price, float $gp, array $extra = []): VendorPackage
    {
        return VendorPackage::create(array_merge([
            'package_name' => ucfirst($slug),
            'package_slug' => $slug.'-'.Str::lower(Str::random(4)),
            'display_name' => 'แพ็กเกจ '.$slug,
            'price' => $price,
            'yearly_price' => $price > 0 ? $price * 10 : null,
            'setup_fee' => 0,
            'currency' => 'THB',
            'commission_rate' => $gp,
            'trial_days' => 0,
            'sort_order' => 1,
            'is_active' => true,
        ], $extra));
    }

    /**
     * ผู้ขายผ่าน KYC + ร้านที่ใช้แพ็กเกจเสียเงิน (มีแถว subscription ที่จ่ายแล้ว)
     *
     * @return array{0: User, 1: VendorStore, 2: VendorSubscription}
     */
    private function paidStore(VendorPackage $package, \DateTimeInterface $expiresAt): array
    {
        [$seller, $store] = $this->makeSellerWithStore([
            'package_id' => $package->id,
            'subscription_status' => 'active',
            'subscription_started_at' => now()->subMonth(),
            'subscription_expires_at' => $expiresAt,
            'commission_rate' => $package->commission_rate,
        ]);
        $seller->forceFill(['kyc_status' => 'approved'])->save();

        $subscription = VendorSubscription::create([
            'store_id' => $store->id,
            'package_id' => $package->id,
            'subscription_type' => 'monthly',
            'amount' => $package->price,
            'currency' => 'THB',
            'started_at' => now()->subMonth(),
            'expires_at' => $expiresAt,
            'payment_status' => 'paid',
            'paid_at' => now()->subMonth(),
            'payment_method' => 'wallet',
            'status' => 'active',
            'auto_renew' => false,
        ]);

        return [$seller->fresh(), $store->fresh(), $subscription];
    }

    public function test_cancelling_a_paid_package_keeps_it_until_the_paid_period_ends(): void
    {
        $this->package('free', 0, 15, ['is_default' => true]);
        $premium = $this->package('premium', 500, 7);
        $expiresAt = now()->addDays(20);
        [$seller, $store, $subscription] = $this->paidStore($premium, $expiresAt);

        $this->actingAs($seller)
            ->post(route('seller.packages.cancel'), ['reason' => 'ไม่ใช้แล้ว'])
            ->assertRedirect(route('seller.dashboard'))
            ->assertSessionHas('success', fn ($message) => str_contains((string) $message, $expiresAt->format('d/m/Y')));

        // ร้านยังใช้แพ็กเกจที่จ่ายเงินไว้ได้ตามเดิม
        $store->refresh();
        $this->assertSame((int) $premium->id, (int) $store->package_id);
        $this->assertSame('active', $store->subscription_status);
        $this->assertEquals(7.0, (float) $store->commission_rate);
        $this->assertTrue(app(SellerPanelGate::class)->check($seller)['ok']);

        // แถว subscription จำไว้ว่ายกเลิกการต่ออายุแล้ว แต่ยังใช้งานอยู่
        $subscription->refresh();
        $this->assertNotNull($subscription->cancelled_at);
        $this->assertSame('active', $subscription->status);
        $this->assertSame('ไม่ใช้แล้ว', $subscription->cancellation_reason);
        $cancelledAt = $subscription->cancelled_at->toDateTimeString();

        // กดซ้ำ = ผลเดิม ไม่ล็อกร้าน
        $this->actingAs($seller)->post(route('seller.packages.cancel'))
            ->assertRedirect(route('seller.dashboard'))
            ->assertSessionHas('success');
        $this->assertSame($cancelledAt, $subscription->fresh()->cancelled_at->toDateTimeString());
        $this->assertSame('active', $store->fresh()->subscription_status);

        // ยังไม่ถึงวันหมดอายุ → งานตัดตอนหมดอายุไม่แตะร้านนี้
        $this->assertSame(0, app(VendorSubscriptionService::class)->expireDueStores());
        $this->assertSame((int) $premium->id, (int) $store->fresh()->package_id);
    }

    public function test_expired_paid_package_goes_back_to_the_free_package_and_its_gp_rate(): void
    {
        $free = $this->package('free', 0, 15, ['is_default' => true]);
        $premium = $this->package('premium', 500, 7);

        [$expiredSeller, $expiredStore, $expiredSub] = $this->paidStore($premium, now()->subDay());
        [, $liveStore, $liveSub] = $this->paidStore($premium, now()->addDay());
        [, $freeStore] = $this->makeSellerWithStore([
            'package_id' => $free->id, 'subscription_status' => 'active', 'commission_rate' => 15,
        ]);

        $this->artisan('seller:expire-packages')->assertSuccessful();

        // ร้านที่หมดอายุ → แพ็กเกจฟรี + อัตรา GP ของแพ็กเกจฟรี และยังเข้าแผงผู้ขายได้
        $expiredStore->refresh();
        $this->assertSame((int) $free->id, (int) $expiredStore->package_id);
        $this->assertSame('active', $expiredStore->subscription_status);
        $this->assertNull($expiredStore->subscription_expires_at);
        $this->assertEquals(15.0, (float) $expiredStore->commission_rate);
        $this->assertSame('expired', $expiredSub->fresh()->status);
        $this->assertTrue(app(SellerPanelGate::class)->check($expiredSeller)['ok']);

        // ร้านที่ยังไม่หมดอายุ และร้านแพ็กเกจฟรี ไม่ถูกแตะ
        $liveStore->refresh();
        $this->assertSame((int) $premium->id, (int) $liveStore->package_id);
        $this->assertEquals(7.0, (float) $liveStore->commission_rate);
        $this->assertSame('active', $liveSub->fresh()->status);
        $this->assertSame((int) $free->id, (int) $freeStore->fresh()->package_id);

        // รันซ้ำ = ไม่มีอะไรเปลี่ยน
        $this->assertSame(0, app(VendorSubscriptionService::class)->expireDueStores());
    }

    public function test_expired_store_is_marked_expired_when_there_is_no_free_package(): void
    {
        $premium = $this->package('premium', 500, 7);
        [, $store, $subscription] = $this->paidStore($premium, now()->subHour());

        $this->assertSame(1, app(VendorSubscriptionService::class)->expireDueStores());

        $store->refresh();
        $this->assertSame('expired', $store->subscription_status);
        $this->assertSame((int) $premium->id, (int) $store->package_id);
        $this->assertSame('expired', $subscription->fresh()->status);
    }

    public function test_package_product_limit_blocks_new_products_on_web_and_app(): void
    {
        $starter = $this->package('starter', 0, 15, ['max_products' => 2]);
        [$seller, $store] = $this->makeSellerWithStore(['package_id' => $starter->id]);
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        $seller = $seller->fresh();
        $category = $this->makeCategory();

        $first = $this->makeProduct($seller, $store);
        $this->makeProduct($seller, $store);

        $form = [
            'name' => 'สินค้าชิ้นที่สาม',
            'category_id' => $category->id,
            'price' => 199,
            'stock_quantity' => 5,
            'track_inventory' => '1',
            'short_description' => 'ทดสอบเพดานสินค้า',
            'description' => 'รายละเอียดสินค้า',
            'shipping_method' => 'store_default',
        ];

        // เว็บ: ทั้งหน้าเปิดฟอร์มและตอนบันทึก เด้งกลับพร้อมข้อความ
        $this->actingAs($seller)->get(route('seller.products.create'))
            ->assertRedirect(route('seller.products.index'))
            ->assertSessionHas('error');
        $this->actingAs($seller)->post(route('seller.products.store'), $form)
            ->assertRedirect(route('seller.products.index'))
            ->assertSessionHas('error');

        // แอป: 422 พร้อมรหัสให้แอปพาไปหน้าอัปเกรด
        Sanctum::actingAs($seller);
        $this->postJson('/api/v1/seller/products', $form)
            ->assertStatus(422)
            ->assertJsonPath('code', 'PRODUCT_LIMIT_REACHED')
            ->assertJsonPath('data.limit', 2)
            ->assertJsonPath('data.count', 2);

        $this->assertSame(2, Product::where('seller_id', $seller->id)->count());

        // ลบสินค้าเดิมออก 1 ชิ้น → เพิ่มได้อีกครั้ง
        $first->delete();
        $this->postJson('/api/v1/seller/products', $form)->assertCreated();
        $this->assertSame(2, Product::where('seller_id', $seller->id)->count());

        // แพ็กเกจที่ไม่จำกัดจำนวนสินค้า (max_products ว่าง) → เพิ่มได้ต่อ
        $starter->forceFill(['max_products' => null])->save();
        $this->postJson('/api/v1/seller/products', array_merge($form, ['name' => 'สินค้าชิ้นที่สี่']))->assertCreated();
        $this->assertSame(3, Product::where('seller_id', $seller->id)->count());
    }
}
