<?php

namespace Tests\Feature\Shop;

use App\Models\EarningsLedger;
use App\Models\LiveSession;
use App\Models\LiveSessionProduct;
use App\Models\MlmGlobalSetting;
use App\Models\Order;
use App\Models\PlatformWallet;
use App\Models\Product;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Services\OrderDistributionService;
use App\Services\Pos\PosPlatformVatService;
use App\Services\Pricing\OnlinePriceSync;
use App\Services\Pricing\PricingEngine;
use App\Services\RefundService;
use App\Services\RiderDispatchService;
use App\Services\Seller\SellerProductService;
use App\Services\SellerPayoutService;
use App\Services\Shop\ShopPresenter;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;
use App\Services\WalletService;
use App\Support\Shop\ShopVatNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RunsDataMigrations;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * กติกา VAT ของร้าน e-commerce (เจ้าของสั่ง 2026-12-25) — ต้องใช้ MySQL (RefreshDatabase)
 *
 * - ร้านจด VAT: ราคาและค่าส่งที่ลูกค้าเห็นรวม VAT แล้ว ไม่บวกเพิ่มตอนชำระ ร้านได้ราคาร้านเต็ม
 * - ร้านไม่จด VAT: ไม่มี VAT และไม่แสดง VAT · หัก ณ ที่จ่ายตอนร้านถอนเงิน · ขายหน้าร้านไม่หัก 7/107
 * - ออเดอร์ที่สั่งก่อนหน้านี้คิดเงินแบบเดิมจนจบ
 *
 * ตัวเลขชุดหลัก: ราคาร้าน 105 · GP 10% · ค่าส่ง 40 → ไม่จด VAT 115.50 + 40 = 155.50 · จด VAT 123.59 + 42.80 = 166.39
 */
class ShopVatRuleTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;
    use RunsDataMigrations;

    private const ROLLOUT = '2026_12_25_170100_put_vat_into_vat_shop_prices.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
        $this->setGpRate(10);
        Setting::set('pricing.referral_pool_percent', '0', 'float', 'pricing');
        MlmGlobalSetting::set('mlm_enabled', false);
        // ค่าเดียวกับที่ migration ใส่บนเครื่องจริง (ฐานเทสต์จาก dump มีแต่โครงตาราง)
        foreach (['tax_enabled' => ['1', 'boolean'], 'tax_percentage' => ['3', 'percentage']] as $key => [$value, $type]) {
            WalletSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'label' => $key, 'group' => 'tax', 'is_active' => true]);
        }
        Cache::flush();
    }

    /**
     * ร้านที่หมดเดือนฟรีค่า GP แล้ว + สินค้าราคาร้าน 105 ค่าส่งเหมา 40 (ราคาออนไลน์คิดจากตัวกลาง)
     *
     * @return array{0: User, 1: VendorStore, 2: Product}
     */
    private function shop(bool $vatRegistered, array $product = [], array $store = []): array
    {
        [$seller, $shop] = $this->makeSellerWithStore(array_merge(['vat_registered' => $vatRegistered], $store));
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        $shop = $this->endFreeGpMonth($shop);
        $item = $this->makeProduct($seller->fresh(), $shop, array_merge([
            'price' => 105, 'store_price' => 105, 'shipping_method' => 'flat_rate',
        ], $product));
        $item->forceFill(['shipping_fee' => $product['shipping_fee'] ?? 40])->save();
        app(SellerProductService::class)->syncOnlinePrice($item);

        return [$seller->fresh(), $shop, $item->fresh()];
    }

    /**
     * ผู้ซื้อสั่งผ่านแอปด้วยกระเป๋าเงิน 1 ชิ้น
     */
    private function buy(Product $product, string $delivery = 'parcel'): Order
    {
        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $this->postJson('/api/v1/cart/checkout', [
            'address_id' => $address->id, 'payment_method' => 'wallet', 'delivery_method' => $delivery,
        ])->assertCreated();

        return Order::where('user_id', $buyer->id)->sole();
    }

    private function ledger(Order $order): EarningsLedger
    {
        return EarningsLedger::where('source_type', 'Order')->where('source_id', $order->id)->sole();
    }

    private function vatWallet(): float
    {
        return round((float) PlatformWallet::where('slug', 'vat')->value('balance'), 2);
    }

    /**
     * ส่งของแล้วครบวันพักเงิน → เงินเข้ากระเป๋าร้าน
     */
    private function payOut(Order $order): void
    {
        $order->forceFill(['status' => 'completed', 'delivered_at' => now()->subDays(30)])->saveQuietly();
        EarningsLedger::where('source_id', $order->id)->where('source_type', 'Order')->update(['available_at' => now()->subDay()]);
        $this->assertSame(1, app(SellerPayoutService::class)->releaseEligible()['credited']);
    }

    // ── ลูกค้าจ่าย / ร้านได้ ────────────────────────────────────────

    public function test_vat_shop_shows_one_price_with_vat_inside_and_every_baht_is_accounted_for(): void
    {
        [$seller, , $product] = $this->shop(true);
        $this->assertEquals(123.59, (float) $product->price);

        $buyer = $this->makeBuyer(1000);
        $address = $this->makeAddress($buyer);
        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $summary = $this->getJson('/api/v1/cart?address_id='.$address->id)->assertOk()->json('data.summary');
        $this->assertEquals([123.59, 42.80, 0, 10.89, 7, 166.39], [
            $summary['subtotal'], $summary['shipping_fee'], $summary['vat'], $summary['vat_included'], $summary['vat_rate'], $summary['grand_total'],
        ]);

        $order = $this->buy($product);
        $this->assertTrue($order->vat_included);
        $this->assertEquals([123.59, 42.80, 10.89, 166.39], [
            (float) $order->subtotal, (float) $order->shipping_fee, (float) $order->tax_amount, (float) $order->total_amount,
        ]);
        $this->assertSame([0.0, 10.89], [$order->addedVatAmount(), $order->includedVatAmount()]);

        // แบ่งเงิน: ร้าน 105 + ค่าส่ง 40 · GP 10.50 · VAT 10.89 = 166.39 พอดี (ไม่มีเงินงอก/หาย)
        app(OrderDistributionService::class)->processOrderDistribution($order);
        $ledger = $this->ledger($order);
        $this->assertEquals(145.0, (float) $ledger->net_amount);
        $this->assertEquals(10.50, (float) $ledger->platform_fee);
        $this->assertSame(10.89, $this->vatWallet());
        $this->assertEqualsWithDelta((float) $order->total_amount, (float) $ledger->net_amount + (float) $ledger->platform_fee + $this->vatWallet(), 0.001);

        // VAT จ่ายไปแล้วในราคา → ถอนไม่ถูกหักซ้ำ
        $this->payOut($order);
        $wallet = Wallet::shop()->where('user_id', $seller->id)->sole();
        $this->assertEquals([WalletIncomeSource::SHOP => 145.0], array_filter(app(WithdrawalTaxService::class)->sourceBalances($wallet)));
        $this->assertSame(0.0, app(WithdrawalTaxService::class)->quote($wallet, 100)->tax);
    }

    public function test_shop_without_vat_never_charges_vat_and_is_withheld_three_percent_at_withdrawal(): void
    {
        [$seller, , $product] = $this->shop(false);
        $this->assertEquals(115.50, (float) $product->price);

        $order = $this->buy($product);
        $this->assertFalse($order->vat_included);
        $this->assertEquals([115.50, 40.0, 0.0, 155.50], [
            (float) $order->subtotal, (float) $order->shipping_fee, (float) $order->tax_amount, (float) $order->total_amount,
        ]);

        app(OrderDistributionService::class)->processOrderDistribution($order);
        $ledger = $this->ledger($order);
        $this->assertEquals([145.0, 10.50, 0.0], [(float) $ledger->net_amount, (float) $ledger->platform_fee, $this->vatWallet()]);

        $this->payOut($order);
        $wallet = Wallet::shop()->where('user_id', $seller->id)->sole();
        $this->assertEquals([WalletIncomeSource::SHOP_NO_VAT => 145.0], array_filter(app(WithdrawalTaxService::class)->sourceBalances($wallet)));
        $this->assertSame(3.0, app(WithdrawalTaxService::class)->quote($wallet, 100)->tax);

        // ย้ายไปกระเป๋าส่วนตัวแล้วยังรู้ว่าเป็นยอดขายร้านที่ไม่จด VAT (อัตราไม่เปลี่ยน)
        app(WalletService::class)->moveBetweenOwnWallets($seller, Wallet::TYPE_PERSONAL, 145);
        $personal = Wallet::personal()->where('user_id', $seller->id)->sole();
        $this->assertEquals([WalletIncomeSource::SHOP_NO_VAT => 145.0], array_filter(app(WithdrawalTaxService::class)->sourceBalances($personal)));
        $this->assertSame(3.0, app(WithdrawalTaxService::class)->quote($personal, 100)->tax);
    }

    public function test_order_placed_before_the_change_keeps_vat_on_top_and_is_not_withheld(): void
    {
        [$seller, , $product] = $this->shop(false);
        $buyer = $this->makeBuyer(0);
        // ออเดอร์เก่า: 115.50 + VAT 8.09 บวกตอนชำระ (vat_included ไม่มีค่า = แบบเดิม)
        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], [
            'status' => 'paid', 'payment_status' => 'paid', 'paid_at' => now(),
            'tax_amount' => 8.09, 'vat_percentage' => 7, 'total_amount' => 123.59,
        ]);
        DB::table('order_items')->where('order_id', $order->id)->update(['gp_mode' => PricingEngine::GP_MODE_MARKUP, 'commission_rate' => 10]);

        $this->assertSame([8.09, 0.0], [$order->fresh()->addedVatAmount(), $order->fresh()->includedVatAmount()]);
        app(OrderDistributionService::class)->processOrderDistribution($order->fresh());
        $this->assertEquals(105.0, (float) $this->ledger($order)->net_amount);
        $this->assertSame(8.09, $this->vatWallet());

        // ลูกค้าจ่าย VAT ไปแล้ว → เงินก้อนนี้ไม่ถูกหัก 3% ตอนถอน
        $this->payOut($order->fresh());
        $wallet = Wallet::shop()->where('user_id', $seller->id)->sole();
        $this->assertSame(0.0, app(WithdrawalTaxService::class)->quote($wallet, 100)->tax);

        $this->actingAs($buyer)->get(route('orders.show', $order))->assertOk()->assertSee('฿8.09')->assertDontSee('รวม VAT');
    }

    public function test_full_refund_of_a_vat_shop_order_returns_everything(): void
    {
        [$seller, , $product] = $this->shop(true);
        $order = $this->buy($product);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        app(RefundService::class)->processFullRefund($order->fresh(), null, 'สินค้าหมด');

        $this->assertSame(1000.0, $this->walletBalance(User::findOrFail($order->user_id)));
        $this->assertSame(0.0, $this->vatWallet());
        $this->assertEquals(0.0, (float) Wallet::shop()->where('user_id', $seller->id)->value('balance'));
        $this->assertEqualsWithDelta(0.0, (float) PlatformWallet::whereIn('slug', ['escrow', 'platform_fee', 'vat'])->sum('balance'), 0.001);
    }

    public function test_changing_vat_status_reprices_products_but_not_orders_already_placed(): void
    {
        [, $store, $product] = $this->shop(false);
        $order = $this->buy($product);

        $store->update(['vat_registered' => true]);
        $this->assertEquals(123.59, (float) $product->fresh()->price);
        $this->assertEquals(105.0, (float) $product->fresh()->store_price);

        app(OrderDistributionService::class)->processOrderDistribution($order->fresh());
        $this->assertEquals([145.0, 10.50], [(float) $this->ledger($order)->net_amount, (float) $this->ledger($order)->platform_fee]);
        $this->assertSame(0.0, $this->vatWallet());

        $store->fresh()->update(['vat_registered' => false]);
        $this->assertEquals(115.50, (float) $product->fresh()->price);
    }

    public function test_rider_trip_is_paid_from_the_fee_before_vat(): void
    {
        $fees = [];
        foreach ([false, true] as $registered) {
            [, , $product] = $this->shop($registered, [], ['rider_delivery_enabled' => true]);
            $order = $this->buy($product, 'rider');
            $job = app(RiderDispatchService::class)->createJobForSource($order->fresh(), 'shop_delivery');
            $this->assertInstanceOf(RiderJob::class, $job);
            $fees[] = [(float) $order->shipping_fee, (float) $job->total_fee];
        }

        // ระยะเดียวกัน: ลูกค้าร้านจด VAT จ่ายค่าส่งรวม VAT · ค่าวิ่งของไรเดอร์เท่ากันทั้งสองร้าน
        $this->assertSame($fees[0][1], $fees[1][1]);
        $this->assertSame(round($fees[0][0] * 1.07, 2), $fees[1][0]);
    }

    public function test_pos_withholds_vat_only_from_vat_shops(): void
    {
        [, $plain] = $this->shop(false);
        [, $vatShop] = $this->shop(true);
        $service = app(PosPlatformVatService::class);

        $off = $service->displayConfig((int) $plain->id);
        $this->assertSame([false, ''], [$off['tax_enabled'], $off['vat_note_th']]);
        $on = $service->displayConfig((int) $vatShop->id);
        $this->assertTrue($on['tax_enabled']);
        $this->assertNotSame('', $on['vat_note_th']);
    }

    // ── ราคาก่อนลด ───────────────────────────────────────────────

    public function test_price_before_discount_is_shown_on_the_price_the_buyer_sees(): void
    {
        // ราคาร้าน 105 ก่อนลด 110: เดิมเทียบ 110 กับราคาออนไลน์ 115.50 ลูกค้าจึงไม่เห็นส่วนลด
        [, , $plain] = $this->shop(false, ['compare_at_price' => 110]);
        [, , $vat] = $this->shop(true, ['compare_at_price' => 110]);
        $this->assertSame([121.0, 5.0], [$plain->shown_compare_at_price, (float) $plain->discount_percentage]);
        $this->assertSame([129.48, 5.0], [$vat->shown_compare_at_price, (float) $vat->discount_percentage]);
        $this->assertEqualsCanonicalizing([$plain->id, $vat->id], Product::discounted()->pluck('id')->all());

        $this->get(route('shop.show', $plain->slug ?: $plain->id))->assertOk()->assertSee('121');

        $plain->forceFill(['compare_at_price' => 105])->save();
        $this->assertNull($plain->fresh()->shown_compare_at_price);
        $this->assertFalse(Product::discounted()->whereKey($plain->id)->exists());
    }

    // ── หน้าจอ ───────────────────────────────────────────────────

    public function test_seller_pages_explain_the_rule_of_that_shop_only(): void
    {
        [$plainSeller, $plainStore, $plain] = $this->shop(false);
        [$vatSeller, , $vat] = $this->shop(true);

        foreach (['seller.products.edit' => true, 'seller.pricing.planner' => false] as $route => $needsProduct) {
            $this->actingAs($plainSeller)->get(route($route, $needsProduct ? $plain : []))->assertOk()
                ->assertSee('ร้านไม่ได้จด VAT')->assertSee('หักภาษี ณ ที่จ่าย 3%')->assertDontSee('รวมในราคาที่ลูกค้าเห็นแล้ว');
            $this->actingAs($vatSeller)->get(route($route, $needsProduct ? $vat : []))->assertOk()
                ->assertSee('VAT 7% รวมในราคาที่ลูกค้าเห็นแล้ว')->assertDontSee('ร้านไม่ได้จด VAT');
        }

        // ตัวคิดราคาสดในฟอร์ม: ราคาที่ลูกค้าเห็นตรงกับหน้าร้าน และไม่มีแถว VAT บวกเพิ่ม
        $quote = $this->actingAs($vatSeller)->postJson(route('seller.pricing.quote'), [
            'price' => 105, 'product_id' => $vat->id, 'shipping_method' => 'flat_rate', 'shipping_fee' => 40,
        ])->assertOk()->json();
        $this->assertEquals(123.59, data_get($quote, 'data.online_price'));

        // ปิดการหักภาษีทั้งระบบ → ไม่บอกว่าจะหัก
        WalletSetting::where('key', 'tax_enabled')->update(['value' => '0']);
        Cache::flush();
        $this->assertSame('ระบบไม่คิด VAT กับลูกค้า', ShopVatNote::for((bool) $plainStore->vat_registered)['note']);
    }

    public function test_buyer_order_pages_mention_vat_only_for_vat_shops(): void
    {
        foreach ([true, false] as $registered) {
            [, , $product] = $this->shop($registered);
            $order = $this->buy($product);
            $buyer = User::findOrFail($order->user_id);
            $payload = app(ShopPresenter::class)->order($order->fresh());
            $this->assertEquals([0, $registered ? 10.89 : 0], [$payload['vat'], $payload['vat_included']]);

            $page = $this->actingAs($buyer)->get(route('orders.show', $order))->assertOk();
            $registered ? $page->assertSee('รวม VAT 7% แล้ว')->assertSee('฿10.89') : $page->assertDontSee('VAT');
        }
    }

    public function test_listing_cards_show_the_shipping_fee_the_buyer_really_pays(): void
    {
        foreach (['฿42.80' => true, '฿40' => false] as $shown => $registered) {
            [, , $product] = $this->shop($registered);
            foreach (['theme-v4.product-card :product="$items[0]"', 'shop.product-card :product="$items[0]"', 'storefront.product-grid-aliexpress :products="$items"'] as $card) {
                $html = $this->blade('<x-'.$card.' />', ['items' => collect([$product])]);
                $html->assertSee('ค่าส่ง '.$shown);
                $registered ? $html->assertDontSee('ค่าส่ง ฿40') : $html->assertDontSee('฿42.80');
            }
        }
    }

    public function test_admin_order_page_counts_the_vat_of_the_whole_bill(): void
    {
        [, , $product] = $this->shop(true);
        $order = $this->buy($product);
        app(OrderDistributionService::class)->processOrderDistribution($order);

        $html = $this->actingAs(User::factory()->create(['role' => 'super_admin']))
            ->get(route('admin.ecommerce.orders.show', $order))->assertOk()->assertSee('รวม VAT 7% แล้ว')->getContent();
        $this->assertMatchesRegularExpression('/VAT ที่เก็บ<.{0,300}?฿10\.89/su', $html, 'ต้องรวม VAT ของค่าส่งด้วย');
    }

    // ── วันอัปเดต ─────────────────────────────────────────────────

    public function test_rollout_moves_vat_into_prices_once_and_leaves_other_shops_alone(): void
    {
        [$vatSeller, $vatStore, $vat] = $this->shop(true);
        [, , $plain] = $this->shop(false);
        $noStorePrice = $this->makeProduct($vatSeller, $vatStore, ['price' => 200]);
        $affiliate = $this->makeProduct($vatSeller, $vatStore, ['price' => 300, 'is_affiliate' => true]);
        $officialSeller = User::findOrFail(Product::getOfficialSellerId());
        $official = $this->makeProduct($officialSeller, null, ['price' => 100, 'compare_at_price' => 150]);
        $stale = $this->makeProduct($officialSeller, null, ['price' => 115.5, 'store_price' => 105]);

        // ย้อนเป็นสภาพก่อนอัปเดต: ราคาออนไลน์ยังไม่รวม VAT
        DB::table('products')->where('id', $vat->id)->update(['price' => 115.50]);
        DB::table('products')->where('id', $noStorePrice->id)->update(['price' => 200, 'store_price' => null]);
        DB::table('products')->where('id', $official->id)->update(['price' => 100, 'store_price' => null]);
        DB::table('products')->where('id', $stale->id)->update(['price' => 115.50, 'store_price' => 105]);
        DB::table('settings')->where('key', 'pricing.vat_in_shop_prices_done')->delete();
        $live = LiveSession::create(['store_id' => $vatStore->id, 'user_id' => $vatSeller->id, 'title' => 'ไลฟ์', 'status' => LiveSession::STATUS_SCHEDULED]);
        $listing = LiveSessionProduct::create(['live_session_id' => $live->id, 'product_id' => $vat->id, 'live_price' => 100, 'sold_qty' => 0]);
        Cache::flush();

        // รันสองรอบ = ผลเท่ารอบเดียว
        foreach ([1, 2] as $round) {
            $this->runDataMigration(self::ROLLOUT);
            $price = fn (Product $p): array => array_map(fn ($v) => $v === null ? null : (float) $v, array_values((array) DB::table('products')->where('id', $p->id)->first(['price', 'store_price'])));
            $this->assertSame([123.59, 105.0], $price($vat), "รอบ {$round}");
            $this->assertSame([115.50, 105.0], $price($plain), "รอบ {$round}");
            $this->assertSame([235.40, 200.0], $price($noStorePrice), "รอบ {$round}");
            $this->assertSame(300.0, $price($affiliate)[0], "รอบ {$round}");
            $this->assertSame([107.0, null], $price($official), "รอบ {$round}");
            $this->assertSame([112.35, null], $price($stale), "รอบ {$round}");
            $this->assertEquals(160.50, (float) $official->fresh()->compare_at_price);
            $this->assertEquals(107.0, (float) $listing->fresh()->live_price);
        }

        // ซิงก์ราคารอบถัดไปได้ค่าเดิม
        app(OnlinePriceSync::class)->syncAll((int) $vatSeller->id);
        $this->assertEquals(123.59, (float) $vat->fresh()->price);
    }
}
