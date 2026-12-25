<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VendorFeatureUsage;
use App\Models\VendorPackage;
use App\Models\VendorPackageFeature;
use App\Models\VendorStore;
use App\Services\Eve\EveActor;
use App\Services\Eve\EveKnowledge;
use App\Services\Eve\EvePageContext;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * 🤖 ระบบบอทแชท/ตลาดบอท ต้องเห็นเฉพาะคนที่ซื้อแพ็กเกจที่มีบอท (เจ้าของสั่ง 2026-12-25)
 */
class BotMenuPackageTest extends TestCase
{
    use RefreshDatabase;

    private function package(bool $withBot): VendorPackage
    {
        $slug = 'p-'.uniqid();

        return VendorPackage::create([
            'package_name' => $slug, 'package_slug' => $slug, 'display_name' => $withBot ? 'พรีเมียมมีบอท' : 'พื้นฐาน',
            'price' => 990, 'commission_rate' => 5, 'allow_ai_bot' => $withBot, 'is_active' => true,
        ]);
    }

    private function seller(?VendorPackage $package, array $store = []): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'seller', 'kyc_status' => 'approved'])->save();
        VendorStore::create(['user_id' => $user->id, 'store_name' => 'ร้านทดสอบ', 'store_slug' => 's-'.uniqid(), 'status' => 'active', 'is_active' => true])
            ->forceFill($store + ['package_id' => $package?->id, 'subscription_status' => 'active', 'subscription_expires_at' => now()->addMonth()])->save();

        return $user->fresh();
    }

    private function seesBotMenu(User $user): bool
    {
        return collect(app(MenuService::class)->getMenuForRole('seller', $user))->contains('id', 'chatbot');
    }

    private function eveOffersBot(User $user): bool
    {
        $request = Request::create('/eve/chat', 'POST');
        $request->setUserResolver(fn () => $user);
        $this->app->forgetInstance(EvePageContext::class);

        return collect(app(EvePageContext::class)->match(EveActor::fromRequest($request), 'ตั้งค่าบอทตรงไหน', ['bot']))
            ->contains('route', 'chatbot.index');
    }

    public function test_bot_menu_follows_the_package(): void
    {
        $withBot = $this->package(true);

        $cases = [
            'แพ็กเกจมีบอท' => [$this->seller($withBot), true],
            'ทดลองใช้แพ็กเกจมีบอท' => [$this->seller($withBot, ['subscription_status' => 'trial', 'trial_ends_at' => now()->addWeek(), 'subscription_expires_at' => null]), true],
            'แพ็กเกจไม่มีบอท' => [$this->seller($this->package(false)), false],
            'ไม่มีแพ็กเกจ' => [$this->seller(null), false],
            'แพ็กเกจมีบอทแต่หมดอายุ' => [$this->seller($withBot, ['subscription_expires_at' => now()->subDay()]), false],
            'ทดลองใช้ครบแล้ว' => [$this->seller($withBot, ['subscription_status' => 'trial', 'trial_ends_at' => now()->subDay(), 'subscription_expires_at' => null]), false],
        ];

        foreach ($cases as $label => [$user, $expected]) {
            $this->assertSame($expected, $this->seesBotMenu($user), $label.' (เมนู)');
            $this->assertSame($expected, $this->eveOffersBot($user), $label.' (น้อง Eve)');
        }
    }

    public function test_bot_addon_opens_the_menu_until_it_expires(): void
    {
        $user = $this->seller($this->package(false));
        $feature = VendorPackageFeature::create([
            'feature_name' => 'AI ChatBot', 'feature_slug' => 'ai-chatbot', 'display_name' => 'AI ChatBot',
            'feature_type' => 'recurring', 'price' => 499, 'billing_cycle' => 'monthly', 'category' => 'ai', 'is_active' => true,
        ]);
        $usage = VendorFeatureUsage::create([
            'store_id' => VendorStore::currentFor($user)->id, 'feature_id' => $feature->id,
            'activated_at' => now(), 'expires_at' => now()->addMonth(), 'is_active' => true,
        ]);
        $this->assertTrue($this->seesBotMenu($user));

        $usage->update(['expires_at' => now()->subMinute()]);
        $this->assertFalse($this->seesBotMenu($user));
    }

    public function test_member_home_hides_the_bot_card_without_a_package(): void
    {
        $member = User::factory()->create(['role' => 'user']);
        $this->actingAs($member)->get(route('user.home'))->assertOk()
            ->assertDontSee(route('chatbot.index'), false)
            ->assertSee(route('user.wallet.index'), false);

        $this->actingAs($this->seller($this->package(true)))->get(route('user.home'))->assertOk()
            ->assertSee(route('chatbot.index'), false);
    }

    public function test_eve_explains_who_can_use_bots(): void
    {
        $this->package(true);
        $block = app(EveKnowledge::class)->buildBlockFor('อยากสร้างบอทตอบแชท ต้องทำยังไง');

        $this->assertStringContainsString('เฉพาะร้าน e-commerce ที่ซื้อแพ็กเกจ', $block);
        $this->assertStringContainsString('พรีเมียมมีบอท', $block);
    }
}
