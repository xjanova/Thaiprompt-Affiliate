<?php

namespace Tests\Feature\Money;

use App\Http\Middleware\VerifySmsGatewayAccess;
use App\Models\SmsCheckerDevice;
use App\Models\SmsGatewayPricing;
use App\Models\SmsGatewaySubscription;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * แพ็กเกจ SMS Gateway แยกขายเลิกขายแล้ว (เจ้าของสั่ง 2026-12-29)
 *
 * ช่องสมัคร ทดลองใช้ และยกเลิกถูกเอาออก ตารางเดิมยังเก็บไว้
 * ร้านที่แพ็กเกจร้านเปิดสิทธิ์รับชำระเงินตรง (Enterprise) ต้องใช้งานได้เหมือนเดิม
 */
class SmsGatewayPlansRetiredTest extends MoneyTestCase
{
    private User $seller;

    private VendorStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = $this->makeSeller();
        $this->store = VendorStore::where('user_id', $this->seller->id)->sole();
        $this->seller->forceFill(['kyc_status' => 'approved'])->save();
    }

    /** ให้ร้านใช้แพ็กเกจร้านที่มี/ไม่มีสิทธิ์รับชำระเงินตรง แล้วเข้าสู่ระบบเป็นผู้ขาย */
    private function actAsSeller(bool $directPayment): void
    {
        $package = VendorPackage::create([
            'package_name' => 'ทดสอบ', 'package_slug' => 'test-'.Str::random(6), 'display_name' => 'แพ็กเกจทดสอบ',
            'price' => 0, 'currency' => 'THB', 'commission_rate' => 5, 'trial_days' => 0, 'is_active' => true,
            'allow_direct_payment' => $directPayment,
        ]);
        $this->store->forceFill(['package_id' => $package->id, 'subscription_status' => 'active'])->save();
        $this->actingAs($this->seller->fresh());
    }

    private function plan(array $extra = []): SmsGatewayPricing
    {
        return SmsGatewayPricing::create(array_merge([
            'name' => 'แพ็กเกจเดิม '.Str::random(4), 'plan_type' => 'monthly', 'price' => 299, 'currency' => 'THB',
            'max_devices' => 1, 'trial_days' => 7, 'is_active' => true,
        ], $extra));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function removedActions(): array
    {
        return ['สมัคร' => ['subscribe'], 'ทดลองใช้' => ['trial'], 'ยกเลิก' => ['cancel']];
    }

    #[DataProvider('removedActions')]
    public function test_plan_actions_are_gone(string $action): void
    {
        $this->actAsSeller(false);
        $this->setShopBalance($this->seller, 5000);

        $this->post('/seller/sms-gateway/'.$action, ['pricing_id' => $this->plan()->id])->assertNotFound();

        $this->assertFalse(Route::has('seller.sms-gateway.'.$action));
        $this->assertSame(0, SmsGatewaySubscription::count());
        $this->assertEqualsWithDelta(5000, $this->shopBalance($this->seller), 0.001);
    }

    public function test_migration_closes_every_plan_and_keeps_the_rows(): void
    {
        $this->plan(['is_featured' => true]);
        $this->plan(['plan_type' => 'yearly', 'price' => 9990]);
        $this->plan(['is_active' => false]);
        $before = SmsGatewayPricing::count();

        $migration = require database_path('migrations/2026_12_29_230000_retire_sms_gateway_plans.php');
        $migration->up();
        $migration->up();

        $this->assertSame($before, SmsGatewayPricing::count());
        $this->assertSame(0, SmsGatewayPricing::where('is_active', true)->orWhere('is_featured', true)->count());
    }

    /** seeder เดิมใช้ updateOrCreate + is_active = true — ถ้ายังอยู่ การรัน db:seed จะเปิดขายกลับมา */
    public function test_seeding_cannot_put_the_plans_back_on_sale(): void
    {
        $this->assertFileDoesNotExist(database_path('seeders/SmsGatewayPricingSeeder.php'));
        $this->assertStringNotContainsString('SmsGatewayPricingSeeder', file_get_contents(database_path('seeders/DatabaseSeeder.php')));
    }

    public function test_direct_payment_shop_still_uses_every_page_and_adds_devices(): void
    {
        $this->actAsSeller(true);

        $this->get(route('seller.sms-gateway.index'))->assertOk()->assertViewIs('seller.sms-gateway.index');
        $this->get(route('seller.sms-gateway.devices'))->assertOk()->assertSee('เพิ่มอุปกรณ์ใหม่');
        $this->get(route('seller.sms-gateway.bank-accounts'))->assertOk();

        // ไม่จำกัดจำนวนอุปกรณ์ — เดิมถูกปฏิเสธว่า "เต็ม" ตั้งแต่เครื่องแรก
        foreach (['เครื่องที่ 1', 'เครื่องที่ 2'] as $name) {
            $this->post(route('seller.sms-gateway.devices.create'), ['device_name' => $name])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');
        }
        $this->assertSame(2, SmsCheckerDevice::where('store_id', $this->store->id)->where('status', 'active')->count());
    }

    public function test_other_shops_see_the_upgrade_page_and_cannot_add_devices(): void
    {
        $this->actAsSeller(false);

        $this->get(route('seller.sms-gateway.index'))->assertOk()->assertViewIs('seller.sms-gateway.upgrade-promo');
        $this->get(route('seller.sms-gateway.devices'))->assertRedirect(route('seller.sms-gateway.index'));
        $this->post(route('seller.sms-gateway.devices.create'), ['device_name' => 'เครื่องที่ 1'])->assertSessionHas('error');

        $this->assertSame(0, SmsCheckerDevice::where('store_id', $this->store->id)->count());
    }

    public function test_device_api_follows_the_shop_package(): void
    {
        $device = new SmsCheckerDevice(['store_id' => $this->store->id]);
        $call = function () use ($device) {
            Cache::flush();
            $request = Request::create('/');
            $request->attributes->set('sms_checker_device', $device);

            return (new VerifySmsGatewayAccess)->handle($request, fn () => response('ok'));
        };

        $this->actAsSeller(false);
        $refused = $call();
        $this->assertSame(403, $refused->getStatusCode());
        $this->assertSame('subscription_required', $refused->getData(true)['error_code']);

        $this->actAsSeller(true);
        $this->assertSame(200, $call()->getStatusCode());
    }
}
