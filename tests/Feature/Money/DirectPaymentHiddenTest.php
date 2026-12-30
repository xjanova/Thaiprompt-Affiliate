<?php

namespace Tests\Feature\Money;

use App\Models\SmsCheckerDevice;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Services\Classroom\ClassroomGuideCatalog;
use App\Services\Eve\EveActor;
use App\Services\Eve\EvePageContext;
use App\Services\Eve\EveTourCatalog;
use App\Services\MenuService;
use App\Support\DirectPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Js;
use Illuminate\Support\Str;

/**
 * รับชำระเงินตรงยังไม่เปิด → ซ่อนทุกจุด (เจ้าของสั่ง 2026-12-29)
 *
 * สวิตช์เดียวคือสิทธิ์ allow_direct_payment ของแพ็กเกจร้าน เปิดเมื่อไรทุกจุดต้องกลับมาเอง
 */
class DirectPaymentHiddenTest extends MoneyTestCase
{
    private const PAGES = ['seller.sms-gateway.index', 'seller.sms-gateway.devices', 'seller.sms-gateway.bank-accounts'];

    private const GUIDE = 'shop-start-money';

    private User $seller;

    private VendorStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        // ฐานเทสต์บางเครื่องมีแพ็กเกจจาก migration อยู่แล้ว เริ่มจากสถานะเดียวกับเว็บจริง
        VendorPackage::query()->update(['allow_direct_payment' => false]);

        $this->seller = $this->makeSeller();
        $this->store = VendorStore::where('user_id', $this->seller->id)->sole();
        $this->store->forceFill(['package_id' => $this->package(false)->id, 'subscription_status' => 'active'])->save();
        $this->seller->forceFill(['kyc_status' => 'approved'])->save();
        $this->seller = $this->seller->fresh();
    }

    private function package(bool $directPayment): VendorPackage
    {
        return VendorPackage::create([
            'package_name' => 'ทดสอบ', 'package_slug' => 'test-'.Str::random(6), 'display_name' => 'แพ็กเกจทดสอบ',
            'price' => 0, 'currency' => 'THB', 'commission_rate' => 5, 'trial_days' => 0, 'is_active' => true,
            'allow_direct_payment' => $directPayment,
        ]);
    }

    private function seesMenu(User $user): bool
    {
        return collect(app(MenuService::class)->getMenuForRole('seller', $user))->contains('id', 'direct-payment');
    }

    /** @return array<int,string> หน้าที่น้อง Eve เสนอเมื่อร้านถามเรื่องนี้ */
    private function eveSuggests(string $question): array
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => $this->seller);
        $this->app->forgetInstance(EvePageContext::class);

        return array_column(app(EvePageContext::class)->match(EveActor::fromRequest($request), $question), 'route');
    }

    /** @return array<int,string> หน้าที่คู่มือร้านในห้องเรียนสอน (อ่านจากสารบัญที่แคชไว้) */
    private function lessonPages(): array
    {
        $this->app->forgetInstance(ClassroomGuideCatalog::class);

        return collect(app(ClassroomGuideCatalog::class)->all())->firstWhere('slug', self::GUIDE)['pages'];
    }

    public function test_menu_eve_and_classroom_do_not_mention_it_while_closed(): void
    {
        $this->assertFalse(DirectPayment::offered());

        $this->assertFalse($this->seesMenu($this->seller), 'เมนูร้าน');
        $this->assertFalse($this->seesMenu(User::factory()->create(['role' => 'admin', 'is_super_admin' => true])), 'แอดมินที่ดูเมนูร้าน');

        $this->assertSame([], array_intersect(self::PAGES, $this->eveSuggests('รับชำระเงินตรงอยู่ตรงไหน')));
        $lessons = $this->lessonPages();
        $this->assertNotEmpty($lessons);
        $this->assertSame([], array_values(array_intersect(self::PAGES, $lessons)));
        foreach (self::PAGES as $page) {
            $this->assertNull(app(EvePageContext::class)->lookup($page), $page);
            $this->assertSame([], app(EveTourCatalog::class)->forRoute($page), $page);
            $this->assertNull(app(ClassroomGuideCatalog::class)->topicForRoute($page), $page);
        }

        $this->actingAs($this->seller)->get(route('user.classroom.guide', self::GUIDE))->assertOk()
            ->assertDontSee('รับชำระเงินตรง');
    }

    public function test_old_links_say_not_open_instead_of_selling_a_package(): void
    {
        $this->actingAs($this->seller);

        $this->get(route('seller.sms-gateway.index'))
            ->assertRedirect(route('seller.dashboard'))
            ->assertSessionHas('info', DirectPayment::CLOSED_MESSAGE);
        // เปลือกหน้าร้านแสดงข้อความผ่าน @js จึงเทียบรูปที่ถูกแปลงแล้ว
        $shown = 'message: '.Js::from(DirectPayment::CLOSED_MESSAGE);
        $this->followingRedirects()->get(route('seller.sms-gateway.devices'))->assertOk()
            ->assertSee($shown, false)
            ->assertDontSee(route('seller.sms-gateway.index'), false);
        $this->followingRedirects()->get(route('seller.sms-gateway.bank-accounts'))->assertOk()
            ->assertSee($shown, false);
    }

    public function test_old_forms_cannot_add_devices_or_accounts_while_closed(): void
    {
        $this->actingAs($this->seller);

        $this->post(route('seller.sms-gateway.devices.create'), ['device_name' => 'เครื่องที่ 1'])
            ->assertSessionHas('error', DirectPayment::CLOSED_MESSAGE);
        $this->post(route('seller.sms-gateway.bank-accounts.create'), [])
            ->assertSessionHas('error', DirectPayment::CLOSED_MESSAGE);

        $this->assertSame(0, SmsCheckerDevice::where('store_id', $this->store->id)->count());
    }

    public function test_opening_the_package_right_brings_everything_back(): void
    {
        $this->assertSame([], array_values(array_intersect(self::PAGES, $this->lessonPages())));   // ใส่แคชตอนที่ยังปิด

        $this->package(true);

        $this->assertTrue($this->seesMenu($this->seller));
        $this->assertContains('seller.sms-gateway.index', $this->eveSuggests('รับชำระเงินตรงอยู่ตรงไหน'));
        $this->assertSame(self::PAGES, array_values(array_intersect(self::PAGES, $this->lessonPages())));
        foreach (self::PAGES as $page) {
            $this->assertNotSame([], app(EveTourCatalog::class)->forRoute($page), $page);
        }

        // ร้านที่แพ็กเกจของตัวเองยังไม่มีสิทธิ์ เห็นหน้าชวนอัปเกรดเหมือนเดิม และยังเพิ่มอุปกรณ์ไม่ได้
        $this->actingAs($this->seller);
        $this->get(route('seller.sms-gateway.index'))->assertOk()->assertViewIs('seller.sms-gateway.upgrade-promo');
        $this->get(route('seller.sms-gateway.devices'))->assertRedirect(route('seller.sms-gateway.index'));
        $this->post(route('seller.sms-gateway.devices.create'), ['device_name' => 'เครื่องที่ 1'])
            ->assertSessionHas('error', fn (string $text) => str_contains($text, 'Enterprise'));
        $this->assertSame(0, SmsCheckerDevice::where('store_id', $this->store->id)->count());
    }

    public function test_package_seeder_neither_opens_nor_closes_it(): void
    {
        VendorPackage::where('package_slug', 'enterprise')->forceDelete();
        Artisan::call('db:seed', ['--class' => 'VendorPackageSeeder', '--force' => true]);

        $enterprise = VendorPackage::where('package_slug', 'enterprise')->sole();
        $this->assertFalse(DirectPayment::offered());
        $this->assertStringNotContainsString('รับชำระเงิน', json_encode($enterprise->features, JSON_UNESCAPED_UNICODE));

        // เจ้าของเปิดไว้แล้ว รัน seeder ซ้ำต้องไม่ปิดกลับ
        $enterprise->forceFill(['allow_direct_payment' => true])->save();
        Artisan::call('db:seed', ['--class' => 'VendorPackageSeeder', '--force' => true]);
        $this->assertTrue(DirectPayment::offered());
    }
}
