<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Eve\EveActor;
use App\Services\Eve\EvePageContext;
use App\Services\Eve\EveTourCatalog;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * คู่มือการใช้งานแบบเก่าปิดอยู่ ใช้ห้องเรียนแทน (เจ้าของสั่ง 2026-12-26)
 *
 * ลิงก์เก่าต้องพาไปห้องเรียน ไม่ใช่หน้าเสีย และไม่มีเมนูไหนชวนไปหน้าที่ปิดแล้ว
 */
class UserManualClosedTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        // หน้าสาธารณะต้องมีผู้ดูแลระบบก่อน ไม่งั้นเด้งไปหน้าติดตั้ง
        User::factory()->create(['is_super_admin' => true]);
    }

    private function person(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    /** ผู้ขายที่เปิดร้านแล้ว (ยังไม่เปิดร้านจะถูกพาไปหน้าสมัครร้านก่อนเสมอ) */
    private function openShop(): User
    {
        [$seller] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();

        return $seller;
    }

    public function test_guest_is_told_why_and_reaches_the_classroom_after_login(): void
    {
        $this->get('/wiki')
            ->assertRedirect(route('login'))
            ->assertSessionHas('info')
            ->assertSessionHas('url.intended', route('user.classroom.index'));

        $this->get(route('login'))->assertOk()->assertSee('คู่มือการใช้งานย้ายไปอยู่ในห้องเรียนแล้ว');
    }

    public function test_old_links_take_members_and_shops_to_the_classroom(): void
    {
        $member = $this->person('user');
        $this->actingAs($member)->get('/wiki')->assertRedirect(route('user.classroom.index'));
        $this->actingAs($member)->get(route('user.user-guide.index'))->assertRedirect('/user/classroom');
        $this->actingAs($member)->followingRedirects()->get('/platform-wiki')->assertOk()->assertSee('ห้องเรียน');

        $seller = $this->openShop();
        $this->actingAs($seller)->get(route('seller.user-guide.index'))
            ->assertRedirect(route('user.classroom.guide', 'seller-shop'));
        $this->actingAs($seller)->followingRedirects()->get(route('seller.user-guide.index'))->assertOk();
    }

    public function test_content_endpoints_say_closed_instead_of_sending_a_page(): void
    {
        $this->get(route('wiki.content', ['category' => 'story']))->assertNotFound()->assertJson(['success' => false]);
        $this->get(route('wiki.search', ['q' => 'ร้าน']))->assertNotFound()->assertJson(['success' => false]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publicPages(): array
    {
        return [
            'หน้าแรก' => ['home'],
            'ติดต่อเรา' => ['contact'],
            'คำถามที่พบบ่อย' => ['faq'],
            'รู้จักเรา' => ['about'],
            'หน้ารวมสินค้า' => ['storefront.index'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_public_pages_do_not_link_to_the_closed_manual(string $route): void
    {
        $this->get(route($route))->assertOk()
            ->assertDontSee('href="'.route('wiki.index').'"', false)
            ->assertSee('href="'.route('user.classroom.index').'"', false);
    }

    public function test_seller_menu_offers_the_classroom(): void
    {
        $menu = collect(app(MenuService::class)->getMenuForRole('seller'))->toJson(JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('ห้องเรียน', $menu);
        $this->assertStringNotContainsString('คู่มือผู้ขาย', $menu);
    }

    public function test_eve_does_not_teach_or_suggest_closed_pages(): void
    {
        $actor = function (?User $user): EveActor {
            $request = Request::create('/');
            $request->setUserResolver(fn () => $user);

            return EveActor::fromRequest($request);
        };
        $eve = app(EvePageContext::class);

        foreach (['คู่มือร้านอยู่ไหน', 'วิกิอยู่ตรงไหน', 'ขอดูคู่มือการใช้งาน'] as $question) {
            foreach ([null, $this->person('user'), $this->person('seller')] as $user) {
                $routes = array_column($eve->match($actor($user), $question), 'route');
                $this->assertContains('user.classroom.index', $routes, $question);
                $this->assertNotContains('wiki.index', $routes, $question);
                $this->assertNotContains('seller.user-guide.index', $routes, $question);
            }
        }
        $this->assertNull($eve->lookup('wiki.index'));

        $catalog = app(EveTourCatalog::class);
        $this->assertSame([], $catalog->forRoute('wiki.index'));
        $this->assertSame([], $catalog->forRoute('seller.user-guide.index'));
        $this->assertSame([], $catalog->forRoute('wiki', 'app'));
    }

    public function test_switch_brings_the_manual_back(): void
    {
        config(['classroom.user_manual_enabled' => true]);

        $this->get('/wiki')->assertOk();
        $seller = $this->openShop();
        $this->actingAs($seller)->get(route('seller.user-guide.index'))->assertOk();
        $this->assertNotSame([], app(EveTourCatalog::class)->forRoute('wiki.index'));
    }

    public function test_admin_guide_stays_open(): void
    {
        $this->actingAs($this->person('admin'))->get(route('admin.user-guide.index'))->assertOk();
    }
}
