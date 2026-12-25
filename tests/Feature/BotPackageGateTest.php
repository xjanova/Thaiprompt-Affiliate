<?php

namespace Tests\Feature;

use App\Models\AiBotProfile;
use App\Models\AiBotRental;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBotPackageSellers;
use Tests\TestCase;

/**
 * 🤖 หน้าบอทแชทและตลาดบอทเปิดได้เฉพาะคนที่มีแพ็กเกจที่รวมบอท (เจ้าของสั่ง 2026-12-25)
 *
 * ซ่อนเมนูอย่างเดียวไม่พอ — พิมพ์ URL เอง กดเช่า หรือยิง API ก็ต้องเข้าไม่ได้ด้วย
 */
class BotPackageGateTest extends TestCase
{
    use MakesBotPackageSellers, RefreshDatabase;

    private const PAGES = ['chatbot.index', 'chatbot.create', 'chatbot.marketplace.index'];

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin->fresh();
    }

    private function bot(User $owner, array $attributes = []): AiBotProfile
    {
        $provider = AiProvider::firstOrCreate(['name' => 'openai'], [
            'display_name' => 'OpenAI', 'api_endpoint' => 'https://api.openai.com/v1', 'is_active' => true,
        ]);
        $model = AiModel::firstOrCreate(['model_identifier' => 'gpt-4o-mini'], [
            'provider_id' => $provider->id, 'display_name' => 'GPT-4o mini', 'is_active' => true,
        ]);

        return AiBotProfile::create($attributes + [
            'owner_id' => $owner->id, 'provider_id' => $provider->id, 'model_id' => $model->id,
            'name' => 'บอทร้านกาแฟ', 'description' => 'ตอบเมนูและเวลาเปิดร้าน',
            'is_active' => true, 'is_public' => true, 'is_rentable' => true, 'rental_price_per_month' => 299,
        ]);
    }

    private function assertSentTo(string $route, User $user, string $page): void
    {
        $response = $this->actingAs($user)->get(route($page));
        $response->assertRedirect(route($route))->assertSessionHas('warning');
        $message = session('warning');

        // หน้าปลายทางต้องเปิดได้จริงและโชว์ข้อความนั้น ไม่ใช่เด้งต่อจนข้อความหาย
        $this->assertMatchesRegularExpression('/^บอทแชทใช้ได้/u', $message);
        $this->get(route($route))->assertOk()->assertSee((string) Js::from($message), false);
    }

    public function test_buyer_opens_every_bot_page(): void
    {
        $buyer = $this->sellerOn($this->botPackage());

        foreach (self::PAGES as $page) {
            $this->actingAs($buyer)->get(route($page))->assertOk();
        }
    }

    public function test_admin_opens_every_bot_page_without_a_store(): void
    {
        $admin = $this->admin();

        foreach (self::PAGES as $page) {
            $this->actingAs($admin)->get(route($page))->assertOk();
        }
    }

    public function test_guest_is_asked_to_log_in(): void
    {
        foreach (self::PAGES as $page) {
            $this->get(route($page))->assertRedirect(route('login'));
        }
    }

    public function test_seller_with_an_expired_package_goes_to_the_package_page(): void
    {
        $seller = $this->sellerOn($this->botPackage(), ['subscription_expires_at' => now()->subDay()]);

        foreach (self::PAGES as $page) {
            $this->assertSentTo('seller.packages', $seller, $page);
        }
    }

    public function test_seller_without_a_bot_package_goes_to_the_package_page(): void
    {
        foreach ([$this->sellerOn(null), $this->sellerOn($this->botPackage(false))] as $seller) {
            foreach (self::PAGES as $page) {
                $this->assertSentTo('seller.packages', $seller, $page);
            }
        }
    }

    public function test_member_goes_to_the_open_a_shop_page(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        foreach (self::PAGES as $page) {
            $this->assertSentTo('user.seller-apply.index', $member, $page);
        }
    }

    /**
     * ร้านที่เปิดหน้าแพ็กเกจไม่ได้ ต้องไม่ถูกส่งไปชนหน้า 403 หรือโดนเด้งต่อจนข้อความหาย
     */
    public function test_seller_whose_shop_is_not_ready_goes_to_onboarding(): void
    {
        $noKyc = $this->sellerOn(null);
        $noKyc->forceFill(['kyc_status' => 'pending'])->save();
        $noStore = User::factory()->create();
        $noStore->forceFill(['role' => 'seller', 'kyc_status' => 'approved'])->save();

        $sellers = [
            $noKyc->fresh(),
            $noStore->fresh(),
            $this->sellerOn(null, ['status' => 'pending']),
            $this->sellerOn(null, ['status' => 'suspended']),
        ];

        foreach ($sellers as $seller) {
            $this->assertSentTo('seller.onboarding.index', $seller, 'chatbot.index');
        }
    }

    public function test_bots_stay_locked_after_expiry_and_come_back_on_renewal(): void
    {
        $seller = $this->sellerOn($this->botPackage());
        $bot = $this->bot($seller);
        $store = VendorStore::currentFor($seller);

        $store->forceFill(['subscription_expires_at' => now()->subMinute()])->save();
        foreach (['show', 'edit', 'keywords', 'integrations', 'auto-content', 'analytics', 'playground'] as $page) {
            $this->actingAs($seller)->get(route("chatbot.{$page}", $bot->id))->assertRedirect(route('seller.packages'));
        }
        $this->put(route('chatbot.update', $bot->id), ['name' => 'changed'])->assertRedirect(route('seller.packages'));
        $this->delete(route('chatbot.destroy', $bot->id))->assertRedirect(route('seller.packages'));
        $this->post(route('chatbot.store'), ['name' => 'new-bot'])->assertRedirect(route('seller.packages'));
        $this->assertSame(['บอทร้านกาแฟ'], AiBotProfile::pluck('name')->all());

        $store->forceFill(['subscription_expires_at' => now()->addMonth()])->save();
        $this->get(route('chatbot.edit', $bot->id))->assertOk()->assertSee('บอทร้านกาแฟ');
    }

    public function test_marketplace_lists_bots_and_opens_the_detail_page(): void
    {
        $bot = $this->bot($this->admin());
        $hidden = $this->bot($this->admin(), ['name' => 'บอทส่วนตัว', 'is_public' => false]);
        $buyer = $this->sellerOn($this->botPackage());

        $this->actingAs($buyer)->get(route('chatbot.marketplace.index'))->assertOk()
            ->assertSee('บอทร้านกาแฟ')->assertSee(route('chatbot.marketplace.show', $bot->id), false)
            ->assertDontSee('บอทส่วนตัว')->assertDontSee('4.8 (125)');
        $this->get(route('chatbot.marketplace.index', ['search' => 'กาแฟ', 'sort_by' => 'price']))->assertOk()->assertSee('บอทร้านกาแฟ');
        $this->get(route('chatbot.marketplace.index', ['search' => 'ไม่มีจริง']))->assertOk()->assertSee('ไม่พบบอทที่ตรงกับคำค้น');

        foreach (['popular', 'no_such_column', 'id;drop'] as $sort) {
            $this->get(route('chatbot.marketplace.index', ['sort_by' => $sort]))->assertOk();
        }
        $this->get('/chatbot/marketplace?sort_by[]=x&search[]=y')->assertOk();

        foreach (['chatbot.marketplace.show', 'marketplace.bots.show'] as $detail) {
            $this->get(route($detail, $bot->id))->assertRedirect(route('marketplace.show', $bot->id));
            $this->get(route($detail, $hidden->id))->assertNotFound();
        }
        $this->get(route('marketplace.show', $bot->id))->assertOk()->assertSee('฿299.00');
    }

    public function test_my_rentals_and_my_earnings_lead_to_working_pages(): void
    {
        $buyer = $this->sellerOn($this->botPackage());

        $this->actingAs($buyer)->get(route('chatbot.marketplace.my-rentals'))->assertRedirect(route('my-rentals.index'));
        $this->get(route('my-rentals.index'))->assertOk();
        $this->get(route('chatbot.marketplace.my-earnings'))->assertRedirect(route('owner-dashboard.earnings'));
        $this->get(route('owner-dashboard.earnings'))->assertOk();
    }

    public function test_bot_detail_and_renting_need_the_package_too(): void
    {
        $bot = $this->bot($this->admin());
        $form = ['rental_type' => 'monthly', 'payment_method' => 'wallet', 'accept_terms' => '1'];
        $this->get(route('marketplace.show', $bot->id))->assertRedirect(route('login'));

        $member = User::factory()->create(['role' => 'user']);
        $this->actingAs($member)->get(route('marketplace.show', $bot->id))->assertRedirect(route('user.seller-apply.index'));
        $this->get(route('marketplace.bots.show', $bot->id))->assertRedirect(route('user.seller-apply.index'));
        $this->post(route('marketplace.rent', $bot->id), $form)->assertRedirect(route('user.seller-apply.index'));
        $this->assertSame(0, AiBotRental::count());

        // /marketplace/search ไม่ใช่หน้าบอท ต้องไม่ติดด่านนี้
        $this->get('/marketplace/search?q=x')->assertRedirect(route('storefront.index', ['q' => 'x']));
    }

    public function test_chatbot_api_follows_the_same_rule(): void
    {
        $this->getJson('/api/v1/chatbot/bots')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(['role' => 'user']));
        foreach (['/api/v1/chatbot/bots', '/api/v1/chatbot/marketplace'] as $url) {
            $this->getJson($url)->assertForbidden()->assertJson(['success' => false, 'code' => 'BOT_PACKAGE_REQUIRED']);
        }
        // ไม่ส่ง Accept: application/json ก็ต้องได้ JSON ไม่ใช่ redirect ไปหน้าเว็บ
        $this->post('/api/v1/chatbot/bots', ['name' => 'x'])->assertForbidden()->assertJson(['code' => 'BOT_PACKAGE_REQUIRED']);
        $this->assertSame(0, AiBotProfile::count());

        Sanctum::actingAs($this->sellerOn($this->botPackage()));
        $this->getJson('/api/v1/chatbot/bots')->assertOk();
        $this->getJson('/api/v1/chatbot/marketplace')->assertOk();
    }

    public function test_public_about_page_no_longer_advertises_the_bot_marketplace(): void
    {
        $this->get(route('about'))->assertOk()
            ->assertDontSee('ตลาด AI Bot')
            ->assertDontSee('/chatbot/marketplace', false)
            ->assertSee('ห้าเสาหลักของเรา');
    }
}
