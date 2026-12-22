<?php

namespace Tests\Feature\Pos;

use App\Models\PosCategory;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Pos\PosPlatformVatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * หน้าแคชเชียร์ POS (/pos/cashier) ต้องเปิดได้จริงและมีข้อมูลสินค้าให้สแกนบาร์โค้ด
 *
 * 🐛 บั๊กที่ตรึง (2026-12-22): `@json(... => [ ...หลายบรรทัด... ])` ใน view compile ออกมาเป็น PHP ผิดไวยากรณ์
 *    (Blade แยก argument ของ @json ด้วยจุลภาค) → หน้านี้ตอบ 500 ทุกครั้งตั้งแต่ 2025-11-27 โดยไม่มีเทสต์ไหนเปิดหน้านี้เลย
 */
class PosCashierPageTest extends TestCase
{
    use BuildsShopFixtures, RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        // .env.testing มี APP_KEY ความยาวผิด — session/cookie ของเว็บต้องใช้ encrypter จริง
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $this->withoutVite();
        Http::fake();

        [$this->seller, $this->store] = $this->makeSellerWithStore();
    }

    public function test_cashier_page_opens_with_product_data_for_barcode_lookup(): void
    {
        $device = $this->makeDevice($this->store);
        $this->openSession($device, $this->seller);

        // ชื่อมีเครื่องหมายคำพูดและ </script> — ต้องไม่ทำให้สคริปต์ของหน้าพัง
        $product = $this->makeProduct($this->seller, $this->store, [
            'name' => 'กาแฟ "คั่วเข้ม" 100% </script><b>',
            'sku' => 'COF-001',
            'barcode' => '8850001112223',
            'price' => 135,
            'store_price' => 120,
            'image_urls' => ['images/coffee.png'],
            'stock_quantity' => 7,
        ]);
        $noBarcode = $this->makeProduct($this->seller, $this->store, ['sku' => 'TEA-002', 'barcode' => null]);

        // สินค้าชิ้นเดียวกันอยู่ 2 หมวด → ข้อมูลสำหรับสแกนต้องมีแถวเดียว
        $this->makePosCategory('เครื่องดื่ม', [$product, $noBarcode]);
        $this->makePosCategory('ขายดี', [$product]);

        $response = $this->actingAs($this->seller)
            ->get(route('pos.cashier', ['device_code' => $device->device_code]))
            ->assertOk()
            ->assertSee('COF-001')
            ->assertSee(route('pos.cashier', ['device_code' => $device->device_code]), false);

        $rows = collect($this->scannableProducts($response->getContent()));

        $this->assertCount(2, $rows);
        $this->assertSame([
            'id' => $product->id,
            'name' => 'กาแฟ "คั่วเข้ม" 100% </script><b>',
            'sku' => 'COF-001',
            'barcode' => '8850001112223',
            // ราคาหน้าร้าน = ราคาร้าน (ไม่มี GP)
            'price' => 120,
            'image' => 'images/coffee.png',
            'stock_quantity' => 7,
            'track_inventory' => true,
            'pv' => 0,
            'points' => 1,
        ], $rows->firstWhere('id', $product->id));
        $this->assertEquals(
            app(PosPlatformVatService::class)->unitPrice($product->fresh()),
            $rows->firstWhere('id', $product->id)['price'],
        );

        // ไม่มีบาร์โค้ด → ใช้ SKU แทน
        $this->assertSame('TEA-002', $rows->firstWhere('id', $noBarcode->id)['barcode']);
    }

    public function test_cashier_page_opens_when_the_store_has_no_products(): void
    {
        $device = $this->makeDevice($this->store);
        $this->openSession($device, $this->seller);

        $response = $this->actingAs($this->seller)
            ->get(route('pos.cashier', ['device_code' => $device->device_code]))
            ->assertOk();

        $this->assertSame([], $this->scannableProducts($response->getContent()));
    }

    public function test_cashier_without_an_open_session_is_sent_to_open_one(): void
    {
        // ร้านนี้ยังไม่มีแถว pos_settings → ใช้ค่าเริ่มต้น (ต้องเปิดเซสชัน)
        $device = $this->makeDevice($this->store);

        $this->actingAs($this->seller)
            ->get(route('pos.cashier', ['device_code' => $device->device_code]))
            ->assertRedirect(route('pos.session.open', ['device_code' => $device->device_code]));

        // ร้านที่ปิดการจัดการเงินสดไว้ → เปิดหน้าขายได้เลย
        PosSetting::create(['store_id' => $this->store->id, 'require_cash_management' => false]);

        $this->actingAs($this->seller)
            ->get(route('pos.cashier', ['device_code' => $device->device_code]))
            ->assertOk();
    }

    public function test_cashier_page_is_limited_to_the_own_store(): void
    {
        [, $otherStore] = $this->makeSellerWithStore();
        $foreignDevice = $this->makeDevice($otherStore);

        $this->actingAs($this->seller)
            ->get(route('pos.cashier', ['device_code' => $foreignDevice->device_code]))
            ->assertForbidden();

        $this->assertFalse((bool) $foreignDevice->fresh()->is_online, 'สถานะเครื่องของร้านอื่นต้องไม่เปลี่ยน');
    }

    /**
     * เจ้าของสั่ง 2026-12-22: ซ่อนการลงเวลาด้วย PIN จนกว่าจะมีระบบจริง — การขายต้องใช้ได้ตามเดิม
     */
    public function test_staff_pin_clock_is_hidden_but_selling_still_works(): void
    {
        $device = $this->makeDevice($this->store);
        $session = $this->openSession($device, $this->seller);
        $product = $this->makeProduct($this->seller, $this->store, ['store_price' => 120, 'stock_quantity' => 5]);
        $this->makePosCategory('เครื่องดื่ม', [$product]);

        $this->actingAs($this->seller)
            ->get(route('pos.cashier', ['device_code' => $device->device_code]))
            ->assertOk()
            ->assertDontSee('x-show="showClockModal"', false)
            ->assertDontSee('showClockModal = true', false)
            ->assertDontSee('handleNumpad(num)', false)
            ->assertDontSee('ยังไม่ได้ลงเวลา')
            // เมนูที่ปลดล็อกได้ด้วย PIN เท่านั้นต้องไม่ค้างเป็นปุ่มที่กดไม่ได้
            ->assertDontSee("? window.location.href = '/admin", false)
            // PIN ตัวอย่างต้องไม่ฝังอยู่ในหน้า
            ->assertDontSee("pin === '", false)
            ->assertSee('checkout()', false);

        $this->actingAs($this->seller)->get(route('pos.app'))
            ->assertOk()
            ->assertDontSee('Clock-In')
            ->assertDontSee('ลงเวลา');

        $this->actingAs($this->seller)->postJson(route('pos.checkout'), [
            'device_id' => $device->id,
            'session_id' => $session->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'price' => 120]],
            'payment_method' => 'cash',
            'amount_paid' => 240,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(3, (int) $product->fresh()->stock_quantity);
    }

    /**
     * ทุก view ของ POS ต้อง compile เป็น PHP ที่ถูกไวยากรณ์ (กันบั๊ก @json หลายบรรทัดกลับมาในหน้าอื่น)
     */
    public function test_every_pos_view_compiles_to_valid_php(): void
    {
        $broken = [];

        foreach (['pos', 'seller/pos'] as $directory) {
            foreach (File::allFiles(resource_path('views/'.$directory)) as $file) {
                try {
                    token_get_all(app('blade.compiler')->compileString($file->getContents()), TOKEN_PARSE);
                } catch (\ParseError $e) {
                    $broken[] = $directory.'/'.$file->getRelativePathname().': '.$e->getMessage();
                }
            }
        }

        $this->assertSame([], $broken);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * แกะข้อมูลสินค้าที่ handleBarcodeInput() ใช้ค้นออกจากสคริปต์ของหน้า
     */
    private function scannableProducts(string $html): array
    {
        $this->assertSame(1, preg_match('/const productsData = (.*);\R/', $html, $match), 'ไม่พบข้อมูลสินค้าในหน้า');

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function makeDevice(VendorStore $store): PosDevice
    {
        return PosDevice::create([
            'store_id' => $store->id, 'device_name' => 'เครื่องหน้าร้าน', 'device_type' => 'web',
            'subscription_status' => 'active', 'is_active' => true,
        ]);
    }

    private function openSession(PosDevice $device, User $user): PosSession
    {
        return PosSession::create([
            'pos_device_id' => $device->id, 'user_id' => $user->id, 'status' => 'open',
            'opened_at' => now()->subHour(), 'opening_cash' => 500,
        ]);
    }

    /**
     * @param  array<int, Product>  $products
     */
    private function makePosCategory(string $name, array $products): PosCategory
    {
        $category = PosCategory::create([
            'store_id' => $this->store->id, 'name' => $name, 'slug' => 'pos-cat-'.uniqid(),
            'is_active' => true, 'show_in_pos' => true,
        ]);
        $category->products()->attach(collect($products)->pluck('id'));

        return $category;
    }
}
