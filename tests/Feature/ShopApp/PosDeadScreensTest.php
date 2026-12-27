<?php

namespace Tests\Feature\ShopApp;

use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\MenuService;
use App\Services\Pos\PosSaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * หน้า/สวิตช์/ปุ่มของ POS ที่ไม่เคยทำงาน ต้องไม่หลอกร้านอีก (pos-11, pos-12, pos-18, pos-20, reports-15 · 2026-12-23)
 */
class PosDeadScreensTest extends TestCase
{
    use BuildsShopFixtures, RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        $this->withoutVite();
        Http::fake();

        [$this->seller, $this->store] = $this->makeSellerWithStore();
        $this->seller->forceFill(['kyc_status' => 'approved'])->save();
        // ไม่บังคับนับเงินเปิดกะ → หน้าขายเปิดกะให้เองทันที
        PosSetting::create(['store_id' => $this->store->id, 'require_cash_management' => false]);
    }

    public function test_old_offline_pages_lead_to_working_pages(): void
    {
        foreach ([
            '/pos/app' => 'seller.pos.terminal',
            '/pos/offline' => 'seller.pos.terminal',
            '/pos/reports' => 'seller.pos.analytics',
            '/pos/reports/today' => 'seller.pos.analytics',
            '/pos/inventory' => 'seller.products.index',
        ] as $old => $route) {
            $this->actingAs($this->seller)->get($old)->assertRedirect(route($route));
            $this->actingAs($this->seller)->get(route($route))->assertOk();
        }

        // ลูกค้าทั่วไปยังเข้าไม่ได้เหมือนเดิม
        $buyer = User::factory()->create(['role' => 'user']);
        $this->assertNotSame(route('seller.pos.terminal'), $this->actingAs($buyer)->get('/pos/app')->headers->get('Location'));
    }

    public function test_old_service_worker_file_only_removes_itself(): void
    {
        $code = file_get_contents(public_path('pos-sw.js'));

        $this->assertStringContainsString('registration.unregister()', $code);
        $this->assertStringNotContainsString("addEventListener('fetch'", $code);
    }

    public function test_settings_only_offer_switches_that_work(): void
    {
        $dead = ['offline_mode_enabled', 'real_time_stock_sync', 'low_stock_warning', 'low_stock_threshold', 'prevent_negative_stock',
            'require_manager_approval', 'manager_approval_threshold', 'receipt_copies', 'theme_color'];
        // ร้านที่เคยปิด "ห้ามสต็อกติดลบ" ไว้
        PosSetting::where('store_id', $this->store->id)->update(['prevent_negative_stock' => false]);

        $page = $this->actingAs($this->seller)->get(route('seller.pos.settings'))->assertOk();
        foreach ($dead as $key) {
            $page->assertDontSee('name="'.$key.'"', false);
        }

        // หน้าขายต้องตรงกับเซิร์ฟเวอร์ที่ไม่ให้ขายเกินสต็อกเสมอ
        $this->actingAs($this->seller)->get(route('seller.pos.terminal'))->assertOk()
            ->assertSee('preventNegative\\u0022:true', false);

        // ฟอร์มเก่าที่เปิดค้างไว้ยังบันทึกได้ และค่าที่ไม่มีผลไม่ถูกแตะ
        $this->actingAs($this->seller)->put(route('seller.pos.settings.update'), [
            'offline_mode_enabled' => '0', 'prevent_negative_stock' => '1', 'low_stock_threshold' => 3, 'receipt_footer' => 'ขอบคุณค่ะ',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $settings = PosSetting::where('store_id', $this->store->id)->sole();
        $this->assertSame('ขอบคุณค่ะ', $settings->receipt_footer);
        $this->assertFalse((bool) $settings->prevent_negative_stock);
    }

    public function test_api_key_page_is_hidden_and_cannot_create_keys(): void
    {
        $labels = collect(app(MenuService::class)->getMenuForRole('seller'))->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('ขายสินค้า', $labels);
        $this->assertStringNotContainsString('API Key', $labels);

        config(['classroom.user_manual_enabled' => true]);
        $terminals = route('seller.pos.terminals');
        foreach (['seller.pos.index', 'seller.pos.devices', 'seller.pos.settings', 'seller.user-guide.index'] as $name) {
            $this->actingAs($this->seller)->get(route($name))->assertOk()->assertDontSee('href="'.$terminals.'"', false);
        }

        $this->actingAs($this->seller)->get($terminals)->assertOk()
            ->assertSee('ยังไม่เปิดให้เชื่อมโปรแกรม POS')
            ->assertDontSee('action="'.route('seller.pos.api-keys.store').'"', false);
    }

    public function test_cashier_page_has_no_fake_drawer_button_and_errors_are_plain_thai(): void
    {
        $device = PosDevice::create([
            'store_id' => $this->store->id, 'device_name' => 'หน้าร้าน', 'device_code' => 'POS-'.Str::upper(Str::random(8)),
            'device_type' => 'web', 'subscription_status' => 'active', 'is_active' => true,
        ]);
        $session = PosSession::create([
            'pos_device_id' => $device->id, 'user_id' => $this->seller->id, 'session_code' => 'S-'.Str::random(8),
            'opened_at' => now(), 'opening_cash' => 0, 'status' => 'open',
        ]);
        $product = $this->makeProduct($this->seller, $this->store, ['price' => 100, 'store_price' => 100, 'stock_quantity' => 1]);

        $this->actingAs($this->seller)->get(route('pos.cashier', ['device_code' => $device->device_code]))->assertOk()
            ->assertDontSee('openCashDrawer', false);

        $sale = [
            'device_id' => $device->id, 'session_id' => $session->id, 'payment_method' => 'cash', 'amount_paid' => 500,
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'price' => 100]],
        ];
        $short = $this->actingAs($this->seller)->postJson(route('pos.checkout'), $sale)->assertStatus(422);
        $this->assertMatchesRegularExpression('/[ก-๙]/u', $short->json('message'));
        $this->assertStringNotContainsString('failed', strtolower($short->getContent()));

        // ฐานข้อมูลล้ม → ข้อความกลาง ไม่มี SQL หลุดออกไป
        $this->mock(PosSaleService::class)->shouldReceive('sell')->andThrow(new \RuntimeException('SQLSTATE[HY000] insert into pos_transactions'));
        $broken = $this->actingAs($this->seller)->postJson(route('pos.checkout'), $sale)->assertStatus(500);
        $this->assertStringNotContainsString('SQLSTATE', $broken->getContent());
        $this->assertMatchesRegularExpression('/[ก-๙]/u', $broken->json('message'));
    }
}
