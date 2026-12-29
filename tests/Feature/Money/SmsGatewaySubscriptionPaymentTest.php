<?php

namespace Tests\Feature\Money;

use App\Models\PlatformTransaction;
use App\Models\SmsGatewayPricing;
use App\Models\SmsGatewaySubscription;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\SmsGatewaySubscriptionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * แพ็กเกจ SMS Gateway ของร้าน — ต้องหักเงินจากกระเป๋าร้านก่อนเปิดใช้เสมอ
 *
 * เดิม subscribe() ตั้ง active + paid ทันทีโดยไม่หักเงินและไม่มีรายการเงิน
 */
class SmsGatewaySubscriptionPaymentTest extends MoneyTestCase
{
    private User $seller;

    private VendorStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = $this->makeSeller();
        $this->store = VendorStore::where('user_id', $this->seller->id)->sole();
    }

    private function plan(float $price = 299, array $extra = []): SmsGatewayPricing
    {
        return SmsGatewayPricing::create(array_merge([
            'name' => 'แพ็กเกจทดสอบ '.Str::random(4),
            'plan_type' => 'monthly',
            'price' => $price,
            'currency' => 'THB',
            'max_devices' => 1,
            'trial_days' => 7,
            'is_active' => true,
        ], $extra));
    }

    private function subscribe(SmsGatewayPricing $plan, ?string $pin = null): SmsGatewaySubscription
    {
        return app(SmsGatewaySubscriptionService::class)->subscribe($this->store->id, $this->seller->id, $plan->id, $pin);
    }

    private function trial(SmsGatewayPricing $plan): SmsGatewaySubscription
    {
        return app(SmsGatewaySubscriptionService::class)->startTrial($this->store->id, $this->seller->id, $plan->id);
    }

    private function charges(): int
    {
        return WalletTransaction::where('reference_type', SmsGatewaySubscriptionService::WALLET_REFERENCE_TYPE)->count();
    }

    private function hasAccess(): bool
    {
        return SmsGatewaySubscription::storeHasAccess($this->store->id);
    }

    /** ต้องถูกปฏิเสธด้วยข้อความที่มีคำที่กำหนด */
    private function assertRefused(string $needle, callable $action): void
    {
        try {
            $action();
        } catch (\DomainException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());

            return;
        }

        $this->fail("ต้องถูกปฏิเสธ ({$needle})");
    }

    public function test_paid_plan_is_charged_to_the_shop_wallet_before_it_opens(): void
    {
        $plan = $this->plan(299);
        $this->setShopBalance($this->seller, 1000);
        // ผลเช็คสิทธิ์เก่าที่จำไว้ว่า "ไม่มีสิทธิ์" ต้องถูกล้างหลังจ่าย
        Cache::put('sms_gateway_access:'.$this->store->id, false, 300);

        $subscription = $this->subscribe($plan)->fresh();

        $this->assertSame('active', $subscription->status);
        $this->assertSame('paid', $subscription->payment_status);
        $this->assertFalse($subscription->auto_renew, 'ไม่มีการหักเงินต่ออายุอัตโนมัติ');
        $this->assertTrue($subscription->expires_at->isSameDay(now()->addMonth()));
        $this->assertTrue($this->hasAccess());
        $this->assertNull(Cache::get('sms_gateway_access:'.$this->store->id));

        $this->assertEqualsWithDelta(701.00, $this->shopBalance($this->seller), 0.001);
        $this->assertEqualsWithDelta(0.00, $this->walletBalance($this->seller), 0.001, 'ไม่แตะกระเป๋าส่วนตัว');

        $charge = WalletTransaction::where('reference_type', SmsGatewaySubscriptionService::WALLET_REFERENCE_TYPE)->sole();
        $this->assertSame((int) $subscription->id, (int) $charge->reference_id);
        $this->assertEqualsWithDelta(299.00, (float) $charge->amount, 0.001);

        $income = PlatformTransaction::where('source_type', 'SmsGatewaySubscription')->sole();
        $this->assertSame((int) $subscription->id, (int) $income->source_id);
        $this->assertEqualsWithDelta(299.00, $this->platformBalance('fee'), 0.001);
    }

    public function test_short_balance_opens_nothing_and_keeps_the_current_plan(): void
    {
        $basic = $this->plan(299);
        $pro = $this->plan(599);

        $this->setShopBalance($this->seller, 298.99);
        $this->assertRefused('ไม่พอ', fn () => $this->subscribe($basic));
        $this->assertSame(0, SmsGatewaySubscription::count());
        $this->assertFalse($this->hasAccess());

        $this->setShopBalance($this->seller, 299);
        $current = $this->subscribe($basic);

        // เปลี่ยนแพ็กเกจแต่เงินไม่พอ → แพ็กเกจเดิมต้องอยู่ครบ
        $this->assertRefused('ไม่พอ', fn () => $this->subscribe($pro));
        $this->assertSame('active', $current->fresh()->status);
        $this->assertNull($current->fresh()->cancelled_at);
        $this->assertSame(1, SmsGatewaySubscription::count());
        $this->assertSame(1, $this->charges());
        $this->assertEqualsWithDelta(0.00, $this->shopBalance($this->seller), 0.001);
    }

    public function test_pressing_twice_charges_once(): void
    {
        $plan = $this->plan(299);
        $this->setShopBalance($this->seller, 1000);

        $first = $this->subscribe($plan);
        $again = $this->subscribe($plan);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($again->wasRecentlyCreated);
        $this->assertSame((int) $first->id, (int) $again->id);
        $this->assertSame(1, $this->charges());
        $this->assertEqualsWithDelta(701.00, $this->shopBalance($this->seller), 0.001);
        $this->assertEqualsWithDelta(299.00, $this->platformBalance('fee'), 0.001);
    }

    public function test_renewal_is_charged_and_extends_from_the_old_expiry(): void
    {
        $plan = $this->plan(299);
        $this->setShopBalance($this->seller, 1000);
        $first = $this->subscribe($plan);
        $oldExpiry = now()->addDays(3)->startOfSecond();
        $first->forceFill(['expires_at' => $oldExpiry])->save();

        $renewed = $this->subscribe($plan);
        $again = $this->subscribe($plan);

        $this->assertNotSame((int) $first->id, (int) $renewed->id);
        $this->assertSame((int) $renewed->id, (int) $again->id, 'กดต่ออายุซ้ำต้องไม่หักอีก');
        $this->assertTrue($renewed->fresh()->expires_at->equalTo($oldExpiry->copy()->addMonth()));
        $this->assertSame('cancelled', $first->fresh()->status);
        $this->assertSame(2, $this->charges());
        $this->assertEqualsWithDelta(402.00, $this->shopBalance($this->seller), 0.001);
    }

    public function test_expired_plan_gives_no_access_without_a_new_payment(): void
    {
        $plan = $this->plan(299);
        $this->setShopBalance($this->seller, 299);
        $this->subscribe($plan);

        $this->travelTo(now()->addMonths(2));

        $this->assertFalse($this->hasAccess());
        $this->assertRefused('ไม่พอ', fn () => $this->subscribe($plan));
        $this->assertFalse($this->hasAccess());
    }

    public function test_changing_plan_closes_the_old_one_after_payment(): void
    {
        $basic = $this->plan(299);
        $pro = $this->plan(5990, ['plan_type' => 'yearly', 'max_devices' => 3]);
        $this->setShopBalance($this->seller, 7000);

        $old = $this->subscribe($basic);
        $new = $this->subscribe($pro)->fresh();

        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertSame('active', $new->status);
        $this->assertTrue($new->expires_at->isSameDay(now()->addYear()));
        $this->assertEqualsWithDelta(711.00, $this->shopBalance($this->seller), 0.001);
    }

    public function test_closed_or_zero_price_plan_cannot_be_bought(): void
    {
        $this->setShopBalance($this->seller, 1000);

        $this->assertRefused('ปิดรับสมัคร', fn () => $this->subscribe($this->plan(1, ['is_active' => false])));
        $this->assertRefused('ยอดชำระ', fn () => $this->subscribe($this->plan(0)));

        $this->assertSame(0, SmsGatewaySubscription::count());
        $this->assertEqualsWithDelta(1000.00, $this->shopBalance($this->seller), 0.001);
    }

    public function test_wallet_pin_is_required_and_a_locked_wallet_cannot_pay(): void
    {
        $plan = $this->plan(299);
        $this->setShopBalance($this->seller, 1000);
        $personal = Wallet::where('user_id', $this->seller->id)->where('type', Wallet::TYPE_PERSONAL)->sole();
        $personal->forceFill(['pin_hash' => Hash::make('482915'), 'failed_attempts' => 0])->save();

        for ($i = 1; $i <= 5; $i++) {
            $this->assertRefused('PIN', fn () => $this->subscribe($plan, $i === 1 ? null : '000000'));
        }
        $this->assertRefused('ระงับ', fn () => $this->subscribe($plan, '482915'));
        $this->assertSame(0, $this->charges());

        Wallet::whereKey($personal->id)->update(['locked_until' => now()->subMinute()]);
        $this->assertSame('paid', $this->subscribe($plan, '482915')->payment_status);
        $this->assertSame(1, $this->charges());
    }

    public function test_only_the_store_owner_can_pay_for_the_store(): void
    {
        $plan = $this->plan(299);
        $other = $this->makeSeller();
        $this->setShopBalance($other, 1000);

        $this->assertRefused('ไม่พบร้านค้า', fn () => app(SmsGatewaySubscriptionService::class)
            ->subscribe($this->store->id, $other->id, $plan->id));
        $this->assertEqualsWithDelta(1000.00, $this->shopBalance($other), 0.001);
    }

    public function test_free_trial_still_works_once_and_costs_nothing(): void
    {
        $plan = $this->plan(299);

        $trial = $this->trial($plan)->fresh();

        $this->assertSame('trial', $trial->status);
        $this->assertSame('free_trial', $trial->payment_status);
        $this->assertTrue($trial->expires_at->isSameDay(now()->addDays(7)));
        $this->assertTrue($this->hasAccess());
        $this->assertSame(0, $this->charges());

        // ยกเลิกแล้วเริ่มทดลองใหม่ไม่ได้
        app(SmsGatewaySubscriptionService::class)->cancel($trial->id);
        $this->assertRefused('เคยทดลองใช้ฟรีแล้ว', fn () => $this->trial($plan));

        // ซื้อจริงระหว่างทดลอง → หักเงิน ปิดช่วงทดลอง และกลับมาทดลองอีกไม่ได้
        $this->setShopBalance($this->seller, 299);
        $this->assertSame('paid', $this->subscribe($plan)->payment_status);
        $this->assertSame('cancelled', $trial->fresh()->status);
        $this->assertRefused('เคยทดลองใช้ฟรีแล้ว', fn () => $this->trial($plan));
    }

    public function test_cancelled_plan_stays_usable_until_the_paid_period_ends(): void
    {
        $this->setShopBalance($this->seller, 299);
        $subscription = $this->subscribe($this->plan(299));

        app(SmsGatewaySubscriptionService::class)->cancel($subscription->id, 'ทดสอบ');

        $this->assertNotNull($subscription->fresh()->cancelled_at);
        $this->assertTrue($this->hasAccess());
        $this->travelTo(now()->addMonths(2));
        $this->assertFalse($this->hasAccess());
    }

    public function test_subscribe_route_charges_the_wallet_and_reports_in_thai(): void
    {
        $package = VendorPackage::create([
            'package_name' => 'Free', 'package_slug' => 'free-'.Str::random(4), 'display_name' => 'ฟรี',
            'price' => 0, 'currency' => 'THB', 'commission_rate' => 15, 'trial_days' => 0, 'is_active' => true,
        ]);
        $this->store->forceFill(['package_id' => $package->id, 'subscription_status' => 'active'])->save();
        $this->seller->forceFill(['kyc_status' => 'approved'])->save();
        $plan = $this->plan(299);
        $url = route('seller.sms-gateway.subscribe');
        $this->actingAs($this->seller->fresh());

        $this->post($url, ['pricing_id' => $plan->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'ไม่พอ'));
        $this->assertSame(0, SmsGatewaySubscription::count());

        $this->setShopBalance($this->seller, 1000);
        $this->post($url, ['pricing_id' => $plan->id])->assertSessionHas('success', fn ($m) => str_contains($m, '299.00'));
        $this->post($url, ['pricing_id' => $plan->id])->assertSessionHas('info', fn ($m) => str_contains($m, 'ไม่มีการหักเงินเพิ่ม'));

        $this->assertSame(1, $this->charges());
        $this->assertEqualsWithDelta(701.00, $this->shopBalance($this->seller), 0.001);
    }
}
