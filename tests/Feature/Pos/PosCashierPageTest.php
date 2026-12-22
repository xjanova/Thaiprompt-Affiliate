<?php

namespace Tests\Feature\Pos;

use App\Models\PosCategory;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Pos\PosPlatformVatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Js;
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

    // =====================================================
    // เปิดเซสชัน
    // =====================================================

    public function test_opening_a_session_is_limited_to_the_own_store(): void
    {
        [$otherSeller, $otherStore] = $this->makeSellerWithStore();
        $foreignDevice = $this->makeDevice($otherStore);
        $url = route('pos.session.open', ['device_code' => $foreignDevice->device_code]);

        $this->actingAs($this->seller)->get($url)->assertForbidden();
        $this->actingAs($this->seller)->post($url, ['opening_cash' => 100])->assertForbidden();

        // ผู้ใช้ที่ไม่มีร้านเลย — middleware ของกลุ่ม /pos กันไว้ก่อนถึง controller
        $this->actingAs(User::factory()->create())->post($url, ['opening_cash' => 100])->assertRedirect();
        // บัญชีผู้ขายที่ยังไม่มีร้าน ผ่าน middleware ได้ → controller ต้องกันเอง
        $this->actingAs($this->makeUserWithRole('seller'))->post($url, ['opening_cash' => 100])->assertForbidden();

        $this->assertSame(0, PosSession::count(), 'ต้องไม่มีเซสชันถูกสร้างบนเครื่องของร้านอื่น');

        // เจ้าของร้านและแอดมินเปิดได้
        $this->actingAs($otherSeller)->post($url, ['opening_cash' => 100])
            ->assertRedirect(route('pos.cashier', ['device_code' => $foreignDevice->device_code]));
        $this->actingAs($this->makeUserWithRole('admin'))->get($url)->assertOk();
    }

    public function test_opening_a_session_twice_keeps_the_first_one(): void
    {
        $device = $this->makeDevice($this->store);
        $url = route('pos.session.open', ['device_code' => $device->device_code]);
        $cashier = route('pos.cashier', ['device_code' => $device->device_code]);

        $this->actingAs($this->seller)->post($url, ['opening_cash' => 500])->assertRedirect($cashier);

        // กดปุ่มซ้ำ / แท็บเก่าส่งฟอร์มอีกรอบ → ใช้เซสชันเดิม ยอดเงินสดเดิมไม่ถูกทับ และบอกผู้ใช้
        $this->actingAs($this->seller)->post($url, ['opening_cash' => 900])
            ->assertRedirect($cashier)
            ->assertSessionHas('info', fn (string $message) => str_contains($message, '฿500.00'));
        $this->actingAs($this->seller)->get($url)->assertRedirect($cashier)->assertSessionHas('info');

        $session = PosSession::sole();
        $this->assertEquals(500, $session->opening_cash);

        // ปิดเซสชันแล้วเปิดรอบใหม่ได้
        $session->closeSession(500);
        $this->actingAs($this->seller)->get($url)->assertOk();
        $this->actingAs($this->seller)->post($url, ['opening_cash' => 900])->assertRedirect($cashier);
        $this->assertSame(2, PosSession::count());
        $this->assertEquals(900, PosSession::open()->sole()->opening_cash);
    }

    public function test_open_session_of_another_cashier_or_device_is_not_reused(): void
    {
        $device = $this->makeDevice($this->store);
        $this->openSession($device, $this->makeUserWithRole('admin'));
        $this->openSession($this->makeDevice($this->store), $this->seller);

        $this->actingAs($this->seller)
            ->post(route('pos.session.open', ['device_code' => $device->device_code]), ['opening_cash' => 300])
            ->assertRedirect();

        $this->assertEquals(300, PosSession::forDevice($device->id)->forUser($this->seller->id)->open()->sole()->opening_cash);
    }

    // =====================================================
    // ค้นหาสินค้า
    // =====================================================

    public function test_product_search_is_limited_to_the_own_store(): void
    {
        [$otherSeller, $otherStore] = $this->makeSellerWithStore();
        $mine = $this->makeProduct($this->seller, $this->store, ['name' => 'ชาเขียวของฉัน']);
        $foreign = $this->makeProduct($otherSeller, $otherStore, ['name' => 'ชาเขียวร้านอื่น']);

        $search = fn (User $user, array $query = []) => $this->actingAs($user)
            ->getJson(route('pos.products.search', ['q' => 'ชาเขียว'] + $query))
            ->assertOk()
            ->collect()->pluck('id')->sort()->values()->all();

        $this->assertSame([$mine->id], $search($this->seller));
        $this->assertSame([$mine->id], $search($this->seller, ['store_id' => $otherStore->id]), 'store_id ที่ส่งมาต้องไม่มีผลกับผู้ขาย');
        $this->assertSame([], $search($this->makeUserWithRole('seller'), ['store_id' => $otherStore->id]), 'ผู้ขายที่ยังไม่มีร้านต้องไม่เห็นสินค้าร้านไหน');
        $this->actingAs(User::factory()->create())
            ->getJson(route('pos.products.search', ['q' => 'ชาเขียว', 'store_id' => $otherStore->id]))
            ->assertForbidden();

        // แอดมิน: ทุกร้าน หรือเลือกร้านเอง
        $admin = $this->makeUserWithRole('admin');
        $this->assertSame([$mine->id, $foreign->id], $search($admin));
        $this->assertSame([$foreign->id], $search($admin, ['store_id' => $otherStore->id]));
    }

    // =====================================================
    // ชื่อร้าน (VendorStore มีแต่ store_name ไม่มี name)
    // =====================================================

    public function test_pos_pages_show_the_real_store_name(): void
    {
        // เครื่องหมายคำพูดในชื่อต้องไม่ทำให้สคริปต์ของจอลูกค้าพัง
        $name = "ร้านป้า'แดง \\ สาขา 2";
        $this->store->update(['store_name' => $name]);
        $device = $this->makeDevice($this->store);

        $this->actingAs($this->seller)
            ->get(route('pos.session.open', ['device_code' => $device->device_code]))
            ->assertOk()->assertSee($name);

        $session = $this->openSession($device, $this->seller);
        $transaction = PosTransaction::create([
            'pos_device_id' => $device->id, 'pos_session_id' => $session->id, 'store_id' => $this->store->id,
            'user_id' => $this->seller->id, 'subtotal' => 100, 'total_amount' => 100, 'amount_paid' => 100,
            'payment_method' => 'cash',
        ]);

        $this->get(route('pos.receipt', $transaction))->assertOk()->assertSee($name);
        $this->get(route('pos.session.report', $session))->assertOk()->assertSee($name);
        $this->get(route('pos.customer-display', ['device_code' => $device->device_code]))
            ->assertOk()->assertSee('name: '.Js::from($name).',', false);
        $this->getJson(route('pos.api.display.settings', ['device_code' => $device->device_code]))
            ->assertOk()->assertJsonPath('data.store.name', $name);
    }

    /**
     * โลโก้ ที่อยู่ เบอร์ร้าน ต้องอ่านจาก store_logo / store_address / store_phone (ไม่มีคอลัมน์ logo/address/phone)
     */
    public function test_receipt_and_customer_display_show_the_store_contact_info(): void
    {
        // เครื่องหมายคำพูด ขึ้นบรรทัดใหม่ และ </script> ต้องไม่ทำให้สคริปต์ของจอลูกค้าพัง
        $address = "99/1 ซอยป้า'แดง \\ ชั้น 2\nเขตบางรัก </script><b>";
        $this->store->update([
            'store_logo' => 'storage/stores/logos/shop.webp',
            'store_address' => $address,
            'store_phone' => '02-123-4567',
        ]);
        $logoUrl = url('/storage/stores/logos/shop.webp');
        $device = $this->makeDevice($this->store, "เครื่อง 'หน้าร้าน'");
        $transaction = $this->makeTransaction($device);

        $this->actingAs($this->seller)->get(route('pos.receipt', $transaction))
            ->assertOk()
            ->assertSee('<img src="'.$logoUrl.'"', false)
            ->assertSee($address)
            ->assertSee('โทร: 02-123-4567');

        $this->get(route('pos.customer-display', ['device_code' => $device->device_code]))
            ->assertOk()
            ->assertSee('logo: '.Js::from($logoUrl).',', false)
            ->assertSee('phone: '.Js::from('02-123-4567').',', false)
            ->assertSee('address: '.Js::from($address).',', false)
            ->assertSee('name: '.Js::from("เครื่อง 'หน้าร้าน'").',', false)
            ->assertDontSee('</script><b>', false);

        $this->getJson(route('pos.api.display.settings', ['device_code' => $device->device_code]))
            ->assertOk()
            ->assertJsonPath('data.store.logo', $logoUrl)
            ->assertJsonPath('data.store.phone', '02-123-4567')
            ->assertJsonPath('data.store.address', $address);
    }

    public function test_receipt_and_customer_display_open_when_store_info_is_missing(): void
    {
        $this->store->update(['store_logo' => null, 'store_address' => null, 'store_phone' => null]);
        $device = $this->makeDevice($this->store);
        $transaction = $this->makeTransaction($device);

        $this->actingAs($this->seller)->get(route('pos.receipt', $transaction))
            ->assertOk()
            ->assertSee($this->store->store_name)
            ->assertDontSee('class="logo"', false)
            ->assertDontSee('โทร:');
        $this->assertDisplayHasNoStoreInfo($device);

        // เครื่องที่ยังไม่ผูกร้าน หรือร้านถูกลบไปแล้ว → จอลูกค้าต้องยังเปิดได้
        $device->update(['store_id' => null]);
        $this->assertDisplayHasNoStoreInfo($device);
        $this->get(route('pos.customer-display', ['device_code' => $device->device_code]))
            ->assertOk()->assertSee('name: '.Js::from('ร้านค้า').',', false);
    }

    /**
     * ชื่อที่แสดง เลขผู้เสียภาษี และข้อความท้ายใบเสร็จ ต้องมาจากหน้าตั้งค่า POS ของร้าน (pos_settings)
     */
    public function test_receipt_shows_the_name_tax_id_and_footer_from_pos_settings(): void
    {
        $this->store->update(['store_name' => 'ชื่อร้านในระบบ', 'tax_id' => '1111111111111']);
        PosSetting::create([
            'store_id' => $this->store->id,
            'store_display_name' => "ครัวป้า'แดง <สาขา 2>",
            'tax_id_number' => '2222222222222',
            'receipt_footer' => 'เปลี่ยนสินค้าได้ใน 7 วัน <b>',
        ]);
        $transaction = $this->makeTransaction($this->makeDevice($this->store));

        $this->actingAs($this->seller)->get(route('pos.receipt', $transaction))
            ->assertOk()
            ->assertSee("ครัวป้า'แดง <สาขา 2>")
            ->assertDontSee('ชื่อร้านในระบบ')
            ->assertSee('เลขประจำตัวผู้เสียภาษี: 2222222222222')
            ->assertDontSee('1111111111111')
            ->assertSee('เปลี่ยนสินค้าได้ใน 7 วัน <b>')
            ->assertDontSee('ขอบคุณที่ใช้บริการ');
    }

    public function test_receipt_falls_back_to_store_info_without_pos_settings(): void
    {
        $this->store->update(['store_name' => 'ชื่อร้านในระบบ', 'tax_id' => '1111111111111']);
        $transaction = $this->makeTransaction($this->makeDevice($this->store));
        $assertDefaults = fn () => $this->actingAs($this->seller)->get(route('pos.receipt', $transaction))
            ->assertOk()
            ->assertSee('ชื่อร้านในระบบ')
            ->assertSee('เลขประจำตัวผู้เสียภาษี: 1111111111111')
            ->assertSee('ขอบคุณที่ใช้บริการ')
            ->assertSee('โปรดเก็บใบเสร็จไว้เป็นหลักฐาน');

        $this->assertDatabaseMissing('pos_settings', ['store_id' => $this->store->id]);
        $assertDefaults();

        // มีแถวตั้งค่าแล้วแต่ร้านยังไม่ได้กรอก → ใช้ค่าเริ่มต้นเหมือนกัน
        PosSetting::create(['store_id' => $this->store->id]);
        $assertDefaults();

        // ไม่มีเลขผู้เสียภาษีเลย → ไม่แสดงบรรทัดนี้
        $this->store->update(['tax_id' => null]);
        $this->get(route('pos.receipt', $transaction))->assertOk()->assertDontSee('เลขประจำตัวผู้เสียภาษี');
    }

    /**
     * หัวใบเสร็จ ขนาดกระดาษ และพิมพ์อัตโนมัติ ต้องเป็นไปตามหน้าตั้งค่า POS
     */
    public function test_receipt_follows_the_print_settings_of_the_store(): void
    {
        $transaction = $this->makeTransaction($this->makeDevice($this->store));
        $receipt = fn () => $this->actingAs($this->seller)->get(route('pos.receipt', $transaction))->assertOk();
        $autoPrint = "window.addEventListener('load', () => setTimeout(() => window.print(), 300));";

        // ไม่มีแถวตั้งค่า → กระดาษ 80 มม. และไม่เปิดหน้าต่างพิมพ์เอง
        $receipt()
            ->assertSee('size: 80mm auto;', false)
            ->assertDontSee('58mm')
            ->assertDontSee($autoPrint, false);

        $settings = PosSetting::create([
            'store_id' => $this->store->id,
            'receipt_header' => 'สาขาตลาดเช้า <b>',
            'receipt_size' => '58mm',
            'auto_print_receipt' => true,
        ]);
        $receipt()
            ->assertSee('สาขาตลาดเช้า <b>')
            ->assertSee('size: 58mm auto;', false)
            ->assertSee('width: 58mm;', false)
            ->assertDontSee('80mm')
            ->assertSee($autoPrint, false);

        $settings->update(['receipt_header' => null, 'receipt_size' => '80mm', 'auto_print_receipt' => false]);
        $receipt()
            ->assertDontSee('สาขาตลาดเช้า')
            ->assertSee('size: 80mm auto;', false)
            ->assertDontSee($autoPrint, false);
    }

    /**
     * มีระบบ PIN จริงแล้ว (PosStaffClockTest) → ปุ่มลงเวลากลับมา · ร้านที่ไม่ใช้พนักงานยังขายได้ตามเดิม
     */
    public function test_staff_pin_clock_is_shown_and_selling_works_without_staff(): void
    {
        $device = $this->makeDevice($this->store);
        $session = $this->openSession($device, $this->seller);
        $product = $this->makeProduct($this->seller, $this->store, ['store_price' => 120, 'stock_quantity' => 5]);
        $this->makePosCategory('เครื่องดื่ม', [$product]);

        $this->actingAs($this->seller)
            ->get(route('pos.cashier', ['device_code' => $device->device_code]))
            ->assertOk()
            ->assertSee('x-show="showClockModal"', false)
            ->assertSee('pos-clock-button', false)
            // เมนูต้องไม่ชี้ไปหน้าแอดมินที่ผู้ขายเปิดไม่ได้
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

    private function assertDisplayHasNoStoreInfo(PosDevice $device): void
    {
        $this->get(route('pos.customer-display', ['device_code' => $device->device_code]))
            ->assertOk()
            ->assertSee("logo: '',", false)
            ->assertSee("phone: '',", false)
            ->assertSee("address: '',", false);

        $this->getJson(route('pos.api.display.settings', ['device_code' => $device->device_code]))
            ->assertOk()
            ->assertJsonPath('data.store.logo', null)
            ->assertJsonPath('data.store.phone', null)
            ->assertJsonPath('data.store.address', null);
    }

    private function makeTransaction(PosDevice $device): PosTransaction
    {
        return PosTransaction::create([
            'pos_device_id' => $device->id, 'pos_session_id' => $this->openSession($device, $this->seller)->id,
            'store_id' => $this->store->id, 'user_id' => $this->seller->id, 'subtotal' => 100, 'total_amount' => 100,
            'amount_paid' => 100, 'payment_method' => 'cash',
        ]);
    }

    private function makeDevice(VendorStore $store, string $name = 'เครื่องหน้าร้าน'): PosDevice
    {
        return PosDevice::create([
            'store_id' => $store->id, 'device_name' => $name, 'device_type' => 'web',
            'subscription_status' => 'active', 'is_active' => true,
        ]);
    }

    private function makeUserWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->save();

        return $user->fresh();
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
