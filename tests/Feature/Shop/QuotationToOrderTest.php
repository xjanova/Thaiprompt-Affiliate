<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\PlatformWallet;
use App\Models\Product;
use App\Models\SoftwareProduct;
use App\Models\SoftwareProductOption;
use App\Models\SoftwareProductOptionValue;
use App\Models\SoftwareQuotation;
use App\Models\SoftwareQuotationItem;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Payment\PaymentService;
use App\Services\Shop\QuotationOrderService;
use App\Support\Shop\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * แปลงใบเสนอราคาซอฟต์แวร์ที่ยอมรับแล้วเป็นคำสั่งซื้อ และจ่ายเงินต่อได้จริง (ต้องใช้ MySQL — enum/foreign key ของจริง)
 *
 * บั๊กเดิม: payment_method = 'pending' ไม่อยู่ใน enum ของ orders → SQL 1265 ทุกครั้ง
 * และ product_id ของรายการชี้ software_products ทั้งที่ foreign key ชี้ products
 */
class QuotationToOrderTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Cache::flush();
        $this->setGpRate(10);

        // getOfficialSellerId() จำ id ไว้ใน static ข้ามเทสต์ (แถวผู้ใช้ถูก rollback ไปแล้ว) → สร้างผู้ใช้ด้วย id นั้นถ้ายังไม่มี
        $officialId = Product::getOfficialSellerId();
        User::find($officialId) ?? User::factory()->create([
            'id' => $officialId,
            'email' => 'official-shop-'.$officialId.'@thaiprompt.test',
        ]);
    }

    // =====================================================================
    // แปลงสำเร็จ + จ่ายเงินต่อได้
    // =====================================================================

    public function test_accepted_quotation_becomes_a_payable_order(): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer, ['subtotal' => 1000, 'discount_amount' => 100, 'discount_percentage' => 10, 'tax_amount' => 63, 'total_amount' => 963]);
        $software = $quotation->softwareProduct;

        $response = $this->convert($buyer, $quotation, 'wallet');

        $order = Order::where('user_id', $buyer->id)->sole();
        $response->assertRedirect(route('checkout.payment', $order->id));

        $this->assertSame('pending', $order->status);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('wallet', $order->payment_method);
        $this->assertSame('1000.00', (string) $order->subtotal);
        $this->assertSame('100.00', (string) $order->discount_amount);
        $this->assertSame('63.00', (string) $order->tax_amount);
        $this->assertSame('963.00', (string) $order->total_amount);

        $item = $order->items()->sole();
        $this->assertNull($item->product_id);
        $this->assertSame($software->id, (int) $item->software_product_id);
        $this->assertSame(Product::getOfficialSellerId(), (int) $item->seller_id);
        $this->assertSame('SW-'.$software->id, $item->product_sku);
        $this->assertSame('1000.00', (string) $item->subtotal);
        $this->assertSame('100.00', (string) $item->discount_amount);
        $this->assertSame('900.00', (string) $item->total);
        $this->assertSame('900.00', (string) $item->seller_earning);
        $this->assertSame($quotation->quotation_number, $item->product_attributes['ใบเสนอราคา']);

        $quotation->refresh();
        $this->assertSame('converted', $quotation->status);
        $this->assertSame($order->id, (int) $quotation->order_id);
        $this->assertNotNull($quotation->converted_at);

        // แปลงอย่างเดียวยังไม่ตัดเงิน
        $this->assertSame(5000.0, $this->walletBalance($buyer));
    }

    /**
     * เดินครบทั้งเส้น: ขอใบเสนอราคา → ยอมรับ → สั่งซื้อ → จ่ายด้วยกระเป๋า → เงินแบ่งครบทุกบาท
     */
    public function test_customer_can_request_accept_order_and_pay_with_wallet(): void
    {
        $buyer = $this->makeBuyer(5000);
        $software = $this->makeSoftware(1000);
        [$option, $value] = $this->makeOption($software, 'จำนวนผู้ใช้งาน', '10 คน', 500);

        // สินค้าร้านค้าที่ id ตรงกับซอฟต์แวร์พอดี — ต้องไม่ถูกตัดสต็อก/นับยอดขาย
        [$seller, $store] = $this->makeSellerWithStore();
        $lookalike = $this->makeProduct($seller, $store, ['stock_quantity' => 10]);
        if ($lookalike->id !== $software->id) {
            Product::whereKey($software->id)->forceDelete();
            Product::whereKey($lookalike->id)->update(['id' => $software->id]);
        }

        $this->actingAs($buyer)->post(route('quotations.store', $software), [
            'selections' => [$option->id => [$value->id]],
            'customer_name' => 'สมชาย ทดสอบ',
            'customer_email' => 'somchai@example.com',
        ])->assertSessionHasNoErrors();

        $quotation = SoftwareQuotation::where('user_id', $buyer->id)->sole();
        $this->assertSame('1605.00', (string) $quotation->total_amount);

        $this->actingAs($buyer)->post(route('quotations.accept', $quotation))->assertSessionHas('success');
        $this->actingAs($buyer)->get(route('quotations.show', $quotation))
            ->assertOk()
            ->assertSee('เลือกวิธีชำระเงิน')
            ->assertSee('value="wallet"', false)
            ->assertDontSee('value="cod"', false);

        $this->convert($buyer, $quotation, 'wallet');
        $order = Order::where('user_id', $buyer->id)->sole();
        $this->assertSame('10 คน', $order->items()->sole()->product_attributes['จำนวนผู้ใช้งาน']);

        $this->actingAs($buyer)->get(route('checkout.payment', $order->id))->assertOk()->assertSee($software->name);
        $this->actingAs($buyer)->post(route('checkout.payment.process', $order->id));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->stock_deducted_at);
        $this->assertSame(3395.0, $this->walletBalance($buyer));

        // เงินที่ลูกค้าจ่าย 1,605 = รายได้ร้านทางการ 1,500 + ภาษี 105
        $this->assertSame(1500.0, $this->platformBalance('admin_shop'));
        $this->assertSame(105.0, $this->platformBalance('vat'));

        $sameId = Product::findOrFail($software->id);
        $this->assertSame(10, (int) $sameId->stock_quantity);
        $this->assertSame(0, (int) $sameId->sales_count);

        $this->actingAs($buyer)->get(route('orders.show', $order->id))->assertOk()->assertSee($software->name);
        $this->actingAs($buyer)->get(route('quotations.show', $quotation))
            ->assertOk()
            ->assertSee(route('orders.show', $order->id), false)
            ->assertDontSee('เลือกวิธีชำระเงิน');
    }

    public function test_promptpay_is_accepted_only_when_the_gateway_is_ready(): void
    {
        $buyer = $this->makeBuyer(0);
        $quotation = $this->makeQuotation($buyer);

        $this->fakePromptPay(false);
        $this->convert($buyer, $quotation, 'promptpay')->assertSessionHas('error');
        $this->assertNotConverted($buyer, $quotation);

        $this->fakePromptPay(true);
        $this->convert($buyer, $quotation, 'promptpay');

        $order = Order::where('user_id', $buyer->id)->sole();
        $this->assertSame('promptpay', $order->payment_method);
        $this->assertSame('pending', $order->payment_status);
    }

    /**
     * ใบเสนอราคาปัดสตางค์แต่ละช่องแยกกัน → ออเดอร์ต้องยังบวกลบลงตัว ไม่งั้นเงินที่แบ่งไม่เท่าเงินที่รับ
     */
    public function test_rounded_quotation_amounts_still_add_up_in_the_order(): void
    {
        $buyer = $this->makeBuyer(5000);
        // 100.50 − 1.005 = 99.495 · ภาษี 6.96465 · สุทธิ 106.45965 → ช่องที่ปัดแล้วรวมกันไม่ลงตัว
        $quotation = $this->makeQuotation($buyer, [
            'subtotal' => 100.50, 'discount_percentage' => 1, 'discount_amount' => 1.01,
            'tax_amount' => 6.96, 'total_amount' => 106.46,
        ]);

        $this->convert($buyer, $quotation, 'wallet');

        $order = Order::where('user_id', $buyer->id)->sole();
        $this->assertSame('106.46', (string) $order->total_amount);
        $this->assertEqualsWithDelta(
            (float) $order->total_amount,
            (float) $order->subtotal - (float) $order->discount_amount + (float) $order->tax_amount,
            0.001
        );
        $this->assertEqualsWithDelta(
            (float) $order->total_amount,
            (float) $order->items()->sum('total') + (float) $order->tax_amount,
            0.001
        );
    }

    public function test_cancelling_a_paid_order_refunds_the_full_amount(): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer);
        $this->convert($buyer, $quotation, 'wallet');
        $order = Order::where('user_id', $buyer->id)->sole();
        $this->actingAs($buyer)->get(route('checkout.payment', $order->id));
        $this->actingAs($buyer)->post(route('checkout.payment.process', $order->id));
        $this->assertSame(3930.0, $this->walletBalance($buyer));

        $result = $order->fresh()->cancel('ทดสอบยกเลิก');

        $this->assertTrue($result['refunded']);
        $this->assertSame(5000.0, $this->walletBalance($buyer));
        $this->assertSame(0.0, $this->platformBalance('admin_shop'));
        $this->assertSame(0.0, $this->platformBalance('vat'));
    }

    // =====================================================================
    // ใบเดียวได้ออเดอร์เดียว
    // =====================================================================

    public function test_pressing_again_returns_the_same_order(): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer);

        $this->convert($buyer, $quotation, 'wallet');
        $order = Order::where('user_id', $buyer->id)->sole();

        $this->convert($buyer, $quotation, 'wallet')
            ->assertRedirect(route('orders.show', $order->id))
            ->assertSessionHas('info');

        $this->assertSame(1, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(1, OrderItem::where('order_id', $order->id)->count());
    }

    /**
     * คำขอที่สองอ่านใบเสนอราคาไว้ก่อนคำขอแรกเสร็จ (ในหน่วยความจำยังเป็น accepted) → ต้องอ่านใหม่หลังได้ล็อก
     */
    public function test_a_stale_second_request_gets_the_first_order(): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer);
        $stale = SoftwareQuotation::findOrFail($quotation->id);
        $service = app(QuotationOrderService::class);

        $first = $service->convert($buyer, $quotation, 'wallet');
        $this->assertTrue($first->wasRecentlyCreated);

        $this->assertSame('accepted', $stale->status);
        $second = $service->convert($buyer, $stale, 'wallet');

        $this->assertSame($first->id, $second->id);
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertSame(1, Order::where('user_id', $buyer->id)->count());
    }

    // =====================================================================
    // กรณีที่ต้องปฏิเสธ
    // =====================================================================

    public function test_another_user_cannot_convert_the_quotation(): void
    {
        $quotation = $this->makeQuotation($this->makeBuyer(5000));
        $stranger = $this->makeBuyer(5000);

        $this->convert($stranger, $quotation, 'wallet')->assertForbidden();

        $this->assertSame(0, Order::count());
        $this->assertSame('accepted', $quotation->fresh()->status);
    }

    #[DataProvider('unacceptedStatuses')]
    public function test_quotation_that_is_not_accepted_cannot_be_converted(string $status): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer, ['status' => $status]);

        $this->convert($buyer, $quotation, 'wallet')
            ->assertSessionHas('error', 'กรุณายอมรับใบเสนอราคาก่อนสั่งซื้อ');

        $this->assertSame(0, Order::count());
        $this->assertSame($status, $quotation->fresh()->status);
    }

    /** @return array<string, array{string}> */
    public static function unacceptedStatuses(): array
    {
        return [
            'ร่าง' => ['draft'],
            'รอตรวจสอบ' => ['pending'],
            'ส่งแล้ว' => ['sent'],
            'ปฏิเสธแล้ว' => ['rejected'],
        ];
    }

    public function test_cash_on_delivery_is_refused(): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer);

        foreach (['cod', 'cash_on_delivery'] as $method) {
            $this->convert($buyer, $quotation, $method)->assertSessionHas('error', PaymentMethod::COD_DISABLED_MESSAGE);
        }

        $this->assertNotConverted($buyer, $quotation);
    }

    #[DataProvider('unusablePaymentMethods')]
    public function test_missing_or_unsupported_payment_method_is_refused(mixed $method): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer);

        $this->convert($buyer, $quotation, $method)->assertSessionHas('error');

        $this->assertNotConverted($buyer, $quotation);
    }

    /** @return array<string, array{mixed}> */
    public static function unusablePaymentMethods(): array
    {
        return [
            'ไม่ได้เลือก' => [null],
            'ค่าเดิมที่ทำให้พัง' => ['pending'],
            'โอนธนาคาร' => ['bank_transfer'],
            'ส่งมาเป็น array' => [['wallet']],
        ];
    }

    public function test_wallet_without_enough_money_keeps_the_quotation_usable(): void
    {
        $buyer = $this->makeBuyer(1069.99);
        $quotation = $this->makeQuotation($buyer);

        $this->convert($buyer, $quotation, 'wallet')->assertSessionHas('error');
        $this->assertNotConverted($buyer, $quotation);

        // เติมเงินแล้วสั่งใบเดิมต่อได้
        Wallet::where('user_id', $buyer->id)->update(['balance' => 1070]);
        $this->convert($buyer, $quotation, 'wallet');
        $this->assertSame(1, Order::where('user_id', $buyer->id)->count());
    }

    #[DataProvider('unpayableAmounts')]
    public function test_quotation_with_unpayable_amounts_is_refused(array $quotationData, ?float $itemSubtotal): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer, $quotationData, $itemSubtotal);

        $this->convert($buyer, $quotation, 'wallet')->assertSessionHas('error');

        $this->assertNotConverted($buyer, $quotation);
    }

    /** @return array<string, array{array<string, mixed>, float|null}> */
    public static function unpayableAmounts(): array
    {
        return [
            'ยอดสุทธิ 0 บาท' => [['discount_percentage' => 100, 'discount_amount' => 1000, 'tax_amount' => 0, 'total_amount' => 0], 1000.0],
            'ไม่มีรายการสินค้า' => [[], null],
            'ยอดรายการไม่ตรงกับยอดรวม' => [[], 400.0],
            'ยอดสุทธิไม่ตรงกับส่วนลด' => [['total_amount' => 500], 1000.0],
        ];
    }

    /**
     * ลูกค้ายอมรับใบเสนอราคาเองได้ → ถ้าตั้งส่วนลดเองได้ด้วย จะซื้อซอฟต์แวร์ได้ในราคาที่ตัวเองกำหนด
     */
    public function test_customer_cannot_set_their_own_discount_or_tax(): void
    {
        $buyer = $this->makeBuyer(0);
        $software = $this->makeSoftware(1000);
        [$option, $value] = $this->makeOption($software, 'แพ็กเกจ', 'มาตรฐาน', 0);

        $this->actingAs($buyer)->post(route('quotations.store', $software), [
            'selections' => [$option->id => [$value->id]],
            'customer_name' => 'สมชาย ทดสอบ',
            'customer_email' => 'somchai@example.com',
            'discount_percentage' => 99,
            'tax_rate' => 0,
        ]);

        $quotation = SoftwareQuotation::where('user_id', $buyer->id)->sole();
        $this->assertSame('0.00', (string) $quotation->discount_amount);
        $this->assertSame('1070.00', (string) $quotation->total_amount);
    }

    /**
     * product_reviews.product_id ชี้ products → รายการซอฟต์แวร์รีวิวไม่ได้ ต้องไม่พัง 500
     */
    public function test_software_items_do_not_offer_a_product_review(): void
    {
        $buyer = $this->makeBuyer(5000);
        $quotation = $this->makeQuotation($buyer);
        $this->convert($buyer, $quotation, 'wallet');

        $order = Order::where('user_id', $buyer->id)->sole();
        $item = $order->items()->sole();
        Order::whereKey($order->id)->update(['status' => 'completed', 'payment_status' => 'paid']);
        OrderItem::whereKey($item->id)->update(['status' => 'completed']);
        $reviewForm = route('orders.review.form', [$order->id, $item->id]);

        $this->actingAs($buyer)->get(route('orders.show', $order->id))->assertOk()->assertDontSee($reviewForm, false);
        $this->actingAs($buyer)->get($reviewForm)->assertRedirect(route('orders.show', $order->id));
        $this->actingAs($buyer)
            ->post(route('orders.review.submit', [$order->id, $item->id]), ['rating' => 5, 'comment' => 'ดีมาก'])
            ->assertRedirect(route('orders.show', $order->id));
        $this->assertSame(0, $item->reviews()->count());
    }

    // =====================================================================
    // ตัวช่วย
    // =====================================================================

    private function convert(User $user, SoftwareQuotation $quotation, mixed $method)
    {
        return $this->actingAs($user)
            ->from(route('quotations.show', $quotation))
            ->post(route('quotations.convert', $quotation), $method === null ? [] : ['payment_method' => $method]);
    }

    private function assertNotConverted(User $buyer, SoftwareQuotation $quotation): void
    {
        $this->assertSame(0, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(0, PaymentTransaction::where('user_id', $buyer->id)->count());
        $this->assertSame('accepted', $quotation->fresh()->status);
        $this->assertNull($quotation->fresh()->order_id);
    }

    private function makeSoftware(float $price): SoftwareProduct
    {
        return SoftwareProduct::create([
            'name' => 'ระบบทดสอบ '.Str::random(5),
            'slug' => 'test-software-'.Str::lower(Str::random(8)),
            'base_price' => $price,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0: SoftwareProductOption, 1: SoftwareProductOptionValue}
     */
    private function makeOption(SoftwareProduct $software, string $name, string $label, float $price): array
    {
        $option = SoftwareProductOption::create([
            'software_product_id' => $software->id,
            'name' => $name,
            'display_name' => $name,
            'input_type' => 'select',
            'is_active' => true,
        ]);
        $value = SoftwareProductOptionValue::create([
            'software_product_option_id' => $option->id,
            'value' => $label,
            'display_label' => $label,
            'price_modifier' => $price,
            'price_type' => 'fixed',
            'is_active' => true,
        ]);

        return [$option, $value];
    }

    /**
     * ใบเสนอราคาที่ยอมรับแล้ว ยอด 1,000 + ภาษี 7% = 1,070 (ค่าเริ่มต้น)
     *
     * @param  float|null|false  $itemSubtotal  false = เท่ากับ subtotal ของใบ · null = ไม่มีรายการ
     */
    private function makeQuotation(User $buyer, array $overrides = [], float|null|false $itemSubtotal = false): SoftwareQuotation
    {
        $software = $this->makeSoftware(1000);
        $quotation = SoftwareQuotation::create(array_merge([
            'user_id' => $buyer->id,
            'software_product_id' => $software->id,
            'customer_name' => 'สมชาย ทดสอบ',
            'customer_email' => 'somchai@example.com',
            'subtotal' => 1000,
            'discount_amount' => 0,
            'discount_percentage' => 0,
            'tax_rate' => 7,
            'tax_amount' => 70,
            'total_amount' => 1070,
            'status' => 'accepted',
        ], $overrides));

        if ($itemSubtotal !== null) {
            SoftwareQuotationItem::create([
                'software_quotation_id' => $quotation->id,
                'software_product_id' => $software->id,
                'item_name' => $software->name,
                'quantity' => 1,
                'unit_price' => 1000,
                'subtotal' => $itemSubtotal === false ? $quotation->subtotal : $itemSubtotal,
            ]);
        }

        return $quotation;
    }

    private function fakePromptPay(bool $enabled): void
    {
        $this->instance(PaymentService::class, Mockery::mock(PaymentService::class, function ($mock) use ($enabled) {
            $mock->shouldReceive('getAvailablePaymentMethods')->andReturn([
                ['id' => 'wallet', 'enabled' => true],
                ['id' => 'promptpay', 'enabled' => $enabled],
            ]);
        }));
    }

    private function walletBalance(User $user): float
    {
        return round((float) Wallet::where('user_id', $user->id)->value('balance'), 2);
    }

    private function platformBalance(string $slug): float
    {
        return round((float) (PlatformWallet::where('slug', $slug)->value('balance') ?? 0), 2);
    }
}
