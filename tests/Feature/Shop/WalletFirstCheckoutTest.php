<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\PaymentBankAccount;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Models\SmsCheckerDevice;
use App\Models\SmsGatewayBankAccount;
use App\Models\SmsPaymentNotification;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\Payment\DirectPaymentWallet;
use App\Services\Payment\PaymentService;
use App\Services\PaymentGatewayService;
use App\Services\SmsPaymentService;
use App\Services\Wallet\WithdrawalTaxService;
use App\Services\WalletService;
use Database\Seeders\PaymentGatewaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 👛 (2026-12-29) ทุกการซื้อผ่านกระเป๋าเงิน + แนบสลิปของออเดอร์ + เปลี่ยนวิธีจ่ายจากหน้าชำระเงิน
 *
 * - สแกน/โอนจ่ายออเดอร์ตรงๆ → เงินเข้ากระเป๋าก่อน แล้วหักค่าสินค้าทันที เศษสตางค์เหลือเป็นของลูกค้า
 * - ธนาคารไม่ส่งแจ้งเตือน → แนบสลิปกับออเดอร์ได้ ตรวจผ่านแล้วเงินเข้ากระเป๋าและระบบจ่ายออเดอร์ให้
 * - เงินก้อนเดียวเข้ากระเป๋าได้ครั้งเดียว ไม่ว่าสลิปกับแจ้งเตือนธนาคารจะมาถึงก่อนหลังอย่างไร
 */
#[Group('shop')]
class WalletFirstCheckoutTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private SmsCheckerDevice $device;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Storage::fake('local');
        Cache::flush();
        config([
            'smschecker.enabled' => true,
            'smschecker.unique_amount_expiry' => 1440,
            'smschecker.auto_confirm_matched' => true,
            'smschecker.local_qr_precheck' => false,
        ]);
        $this->setGpRate(10);

        $this->seed(PaymentGatewaySeeder::class);
        $this->bankMinimum(1);
        PaymentGateway::findByCode('promptpay')->forceFill([
            'is_active' => true, 'credentials' => ['promptpay_id' => '0812345678', 'promptpay_name' => 'บริษัท ทดสอบ จำกัด'],
        ])->save();
        PaymentBankAccount::create([
            'bank_code' => 'KBANK', 'bank_name' => 'ธนาคารกสิกรไทย', 'account_number' => '123-4-55514-6', 'account_name' => 'บริษัท ทดสอบ จำกัด',
            'promptpay_id' => '0812345678', 'promptpay_type' => 'phone', 'is_active' => true, 'is_default' => true,
        ]);
        PaymentBankAccount::create([
            'bank_code' => 'SCB', 'bank_name' => 'ธนาคารไทยพาณิชย์', 'account_number' => '999-0-04769-0', 'account_name' => 'บัญชีเก่า',
            'is_active' => true, 'is_default' => false,
        ]);
        WalletSetting::updateOrCreate(
            ['key' => 'topup_auto_approve_slip'],
            ['group' => 'payment_methods', 'value' => '0', 'type' => 'boolean', 'label' => 'x', 'is_active' => true]
        );

        $this->device = SmsCheckerDevice::create([
            'device_id' => 'SMSCHK-WFIRST', 'device_name' => 'มือถือรับเงิน', 'api_key' => SmsCheckerDevice::generateApiKey(),
            'secret_key' => SmsCheckerDevice::generateSecretKey(), 'platform' => 'android', 'status' => 'active', 'last_active_at' => now(),
        ]);
    }

    // ───────────────────────────── helpers ─────────────────────────────

    private function bankMinimum(int $min): void
    {
        PaymentGateway::findByCode('bank_transfer')->forceFill(['is_active' => true, 'limits' => ['min_deposit' => $min, 'max_deposit' => 500000]])->save();
        $this->app->forgetInstance(PaymentService::class);
    }

    /** @return array{0: User, 1: Order} ออเดอร์ 99 บาท ส่งพัสดุ ยังไม่จ่าย */
    private function order(string $method = 'bank_transfer', float $balance = 0, array $overrides = [], array $store = []): array
    {
        [$seller, $shop] = $this->makeSellerWithStore($store);
        $product = $this->makeProduct($seller, $shop, ['price' => 99]);
        $buyer = $this->makeBuyer($balance);

        return [$buyer, $this->makeOrder($buyer, [['product' => $product, 'qty' => 1]], $overrides + [
            'store_id' => $shop->id,
            'payment_method' => $method,
            'shipping_address_id' => $this->makeAddress($buyer)->id,
        ])];
    }

    private function openBill(Order $order): PaymentTransaction
    {
        $service = app(PaymentService::class);
        $bill = $service->createOrderPayment($order, (string) $order->payment_method);
        $result = $service->processPayment($bill->fresh(), []);
        $this->assertTrue($result['success'], (string) ($result['message'] ?? ''));
        $bill->refresh();
        $this->assertGreaterThan(99.0, (float) $bill->amount, 'บิลต้องมีเศษสตางค์');

        return $bill;
    }

    private function sms(float $amount): array
    {
        return app(SmsPaymentService::class)->processNotification([
            'bank' => 'KBANK', 'type' => 'credit', 'amount' => $amount, 'account_number' => 'xxx-x-x5514-x',
            'sender_or_receiver' => 'นาย ผู้ซื้อ', 'reference_number' => '', 'sms_timestamp' => now()->getTimestampMs(),
            'nonce' => 'wf-'.Str::random(10),
        ], $this->device->fresh(), '127.0.0.1');
    }

    private function slip(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('slip.png', UploadedFile::fake()->image('slip.png', 40, 40)->getContent().Str::random(12));
    }

    private function approve(PaymentTransaction $bill): void
    {
        $this->assertTrue(app(PaymentGatewayService::class)->approveBankTransfer($bill->fresh(), User::factory()->create(['role' => 'admin'])));
    }

    /** @return array<int, array{0:string, 1:?string, 2:float}> รายการกระเป๋าเรียงตามเวลา */
    private function rows(User $user): array
    {
        return WalletTransaction::where('user_id', $user->id)->orderBy('id')->get()
            ->map(fn ($row) => [$row->type, $row->reference_type, round((float) $row->amount, 2)])->all();
    }

    // ───────────────────────────── เงินเข้ากระเป๋าก่อนแล้วหัก ─────────────────────────────

    public function test_a_direct_transfer_enters_the_wallet_first_and_pays_the_order_from_it(): void
    {
        foreach (['bank_transfer', 'promptpay'] as $method) {
            [$buyer, $order] = $this->order($method, 50);
            $bill = $this->openBill($order);
            $paid = round((float) $bill->amount, 2);

            $this->assertTrue($this->sms($paid)['data']['matched'], $method);

            $this->assertSame('paid', $order->fresh()->payment_status, $method);
            $this->assertSame([
                ['deposit', 'order_payment_topup', $paid],
                ['withdrawal', 'order', 99.0],
            ], array_map(fn ($row) => [$row[0], $row[1], abs($row[2])], $this->rows($buyer)), $method);
            $this->assertSame(round(50 + $paid - 99, 2), $this->walletBalance($buyer), 'เศษสตางค์เหลือเป็นของลูกค้า');
            $this->assertEquals(['received' => $paid, 'charged' => 99.0, 'kept' => round($paid - 99, 2)], $bill->fresh()->metadata['wallet_flow']);

            // ตัดบิลซ้ำ = ไม่มีอะไรเพิ่ม
            app(PaymentService::class)->completePayment($bill->fresh());
            $this->assertCount(2, $this->rows($buyer));

            $this->actingAs($buyer)->get(route('checkout.success', $order->id))->assertOk()
                ->assertSee('ผ่านกระเป๋าเงินของคุณ')->assertSee('+฿'.number_format($paid, 2))->assertSee('-฿99.00');
        }
    }

    public function test_income_already_in_the_wallet_stays_taxable_after_a_direct_purchase(): void
    {
        foreach (['tax_enabled' => ['1', 'boolean'], 'tax_percentage' => ['3', 'float'], 'tax_rate_own' => ['0', 'float']] as $key => [$value, $type]) {
            WalletSetting::updateOrCreate(['key' => $key], ['group' => 'tax', 'value' => $value, 'type' => $type, 'label' => $key, 'is_active' => true]);
        }
        Cache::flush();
        [$buyer, $order] = $this->order('bank_transfer', 0);
        app(WalletService::class)->deposit($buyer->wallet, 500, 'คอมมิชชั่น', 'commission');
        $this->assertSame(15.0, app(WithdrawalTaxService::class)->quote($buyer->wallet->fresh(), 500)->tax);

        $paid = round((float) $this->openBill($order)->amount, 2);
        $this->sms($paid);

        $this->assertSame('paid', $order->fresh()->payment_status);
        // ค่าสินค้าหักจากเงินที่เพิ่งโอน รายได้ 500 ยังครบ (ถ้าหักจากรายได้ = ถอนส่วนนั้นแบบไม่เสียภาษีได้)
        $balances = app(WithdrawalTaxService::class)->sourceBalances($buyer->wallet->fresh());
        $this->assertSame([500.0, round($paid - 99, 2)], [$balances['general'], $balances['own']]);
    }

    public function test_an_alert_matched_to_a_fortune_reading_with_the_same_id_does_not_set_the_amount(): void
    {
        [$buyer, $order] = $this->order();
        $bill = $this->openBill($order);
        SmsPaymentNotification::create([
            'device_id' => $this->device->device_id, 'bank' => 'KBANK', 'type' => 'credit', 'amount' => 999.55, 'sms_timestamp' => now(),
            'nonce' => Str::random(12), 'status' => 'confirmed', 'matched_transaction_id' => $bill->id,
        ]);

        app(PaymentService::class)->completePayment($bill);

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(0.0, $this->walletBalance($buyer), 'ยอดของบิลดูดวงห้ามเข้ากระเป๋าผู้ซื้อ');
    }

    public function test_a_transfer_to_the_shops_own_account_never_touches_the_wallet(): void
    {
        $package = VendorPackage::query()->first() ?? VendorPackage::create(['package_name' => 'Enterprise', 'package_slug' => 'ent-'.Str::random(5), 'display_name' => 'Enterprise', 'price' => 0]);
        $package->forceFill(['allow_direct_payment' => true])->save();
        [$buyer, $order] = $this->order('bank_transfer', 0, [], ['package_id' => $package->id]);
        SmsGatewayBankAccount::create([
            'store_id' => $order->store_id, 'bank_code' => 'BBL', 'bank_name' => 'ธนาคารกรุงเทพ', 'account_name' => 'ร้านเอง',
            'account_number' => '555-0-11111-1', 'is_active' => true, 'is_primary' => true,
        ]);
        $this->assertTrue(VendorStore::receivesTransfersDirectly($order->store_id));
        $bill = $this->openBill($order);

        $this->actingAs($buyer)->get(route('checkout.processing', $order->id))->assertOk()
            ->assertSee('555-0-11111-1')->assertDontSee('123-4-55514-6')->assertDontSee('เงินเข้ากระเป๋าของคุณก่อน')->assertDontSee('ส่งสลิปให้ตรวจ');
        $this->assertCount(0, app(PaymentGatewayService::class)->orderBillsForSlip($order));

        app(PaymentService::class)->completePayment($bill->fresh());
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame([], $this->rows($buyer));
        $this->assertTrue(DirectPaymentWallet::appliesTo('promptpay', $order->store_id), 'QR พร้อมเพย์เป็นของบริษัทเสมอ');
    }

    // ───────────────────────────── แนบสลิปกับออเดอร์ ─────────────────────────────

    public function test_a_slip_on_an_order_goes_through_the_wallet_and_pays_the_order(): void
    {
        [$buyer, $order] = $this->order();
        $bill = $this->openBill($order);
        $paid = round((float) $bill->amount, 2);

        // บิลหมดเวลา 30 นาทีแล้ว ระบบยังไม่เห็นเงิน
        $this->travel(45)->minutes();
        $this->actingAs($buyer)->post(route('checkout.slip.store', $order->id), ['slip' => $this->slip(), 'bill' => $bill->transaction_id])
            ->assertRedirect(route('checkout.slip', $order->id))->assertSessionMissing('error');

        $bill->refresh();
        $this->assertSame(['wallet_topup', 'bank_transfer_slip', 'pending', null], [$bill->type, $bill->payment_method, $bill->status, $bill->order_id]);

        // ระหว่างรอตรวจ: ทุกหน้าพามาที่ผลตรวจ ไม่ออกยอดใหม่ให้โอนซ้ำ และออเดอร์ไม่ถูกยกเลิกเอง
        $this->get(route('checkout.slip', $order->id))->assertOk()->assertSee('ไม่ต้องโอนซ้ำ')->assertSee('ระบบหักจ่ายคำสั่งซื้อนี้ให้เอง');
        foreach (['checkout.payment', 'checkout.processing'] as $page) {
            $this->get(route($page, $order->id))->assertRedirect(route('checkout.slip', $order->id));
        }
        $this->post(route('checkout.payment.process', $order->id), ['payment_method' => 'promptpay'])->assertRedirect(route('checkout.slip', $order->id));
        $this->get(route('orders.show', $order->id))->assertOk()->assertSee('ได้รับสลิปแล้ว กำลังตรวจสอบ')->assertDontSee(route('orders.retry-payment', $order->id));
        $this->travel(2)->days();
        app(SmsPaymentService::class)->cleanup();
        $this->assertSame('pending', $order->fresh()->status, 'รอตรวจสลิปอยู่ห้ามยกเลิก');

        $this->approve($bill);

        $order->refresh();
        $this->assertSame(['paid', 'wallet'], [$order->payment_status, $order->payment_method]);
        $this->assertSame('paid', $bill->fresh()->metadata['pay_order_outcome']);
        $this->assertSame(round($paid - 99, 2), $this->walletBalance($buyer));
        $this->assertCount(2, $this->rows($buyer));
        $this->get(route('checkout.slip', $order->id))->assertRedirect(route('checkout.success', $order->id));
        $this->get(route('checkout.success', $order->id))->assertOk()->assertSee('+฿'.number_format($paid, 2));

        // เงินที่เหลือเป็นเงินของตัวเอง ไม่ใช่รายได้
        $this->assertSame(0.0, (float) app(WithdrawalTaxService::class)->quote($buyer->wallet->fresh(), $this->walletBalance($buyer))->tax);
    }

    public function test_a_late_bank_alert_after_the_slip_credits_once(): void
    {
        [$buyer, $order] = $this->order();
        $bill = $this->openBill($order);
        $this->actingAs($buyer)->post(route('checkout.slip.store', $order->id), ['slip' => $this->slip()])->assertSessionMissing('error');

        $this->assertTrue($this->sms((float) $bill->amount)['data']['matched']);

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertCount(2, $this->rows($buyer));
        $this->approve($bill); // แอดมินกดอนุมัติสลิปตามหลัง
        $this->assertCount(2, $this->rows($buyer), 'เงินก้อนเดียวเข้ากระเป๋าครั้งเดียว');
    }

    public function test_a_slip_is_refused_when_the_bank_already_reported_the_money(): void
    {
        [$buyer, $order] = $this->order();
        $bill = $this->openBill($order);
        $order->cancel('เปลี่ยนใจ', $buyer->id);
        $this->sms((float) $bill->amount); // เข้าคิวแอดมิน เพราะออเดอร์ปิดแล้ว
        $this->assertSame(1, SmsPaymentNotification::where('status', 'requires_admin_review')->count());

        $this->actingAs($buyer)->post(route('checkout.slip.store', $order->id), ['slip' => $this->slip()])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'ระบบเห็นเงินก้อนนี้เข้าแล้ว'));
        $this->assertSame('order_payment', $bill->fresh()->type);
        $this->assertSame([], Storage::disk('local')->allFiles(), 'ไฟล์ที่ไม่รับต้องไม่ค้าง');
    }

    public function test_a_slip_for_a_cancelled_order_leaves_the_money_in_the_wallet(): void
    {
        [$buyer, $order] = $this->order();
        $bill = $this->openBill($order);
        $order->cancel('หมดเวลา', $buyer->id);

        $this->actingAs($buyer)->get(route('orders.show', $order->id))->assertOk()->assertSee(route('checkout.slip', $order->id), false);
        $this->get(route('checkout.slip', $order->id))->assertOk()->assertSee('คำสั่งซื้อนี้ถูกยกเลิกแล้ว');
        $this->post(route('checkout.slip.store', $order->id), ['slip' => $this->slip()])->assertSessionMissing('error');
        $this->approve($bill);

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(round((float) $bill->amount, 2), $this->walletBalance($buyer));
        $this->assertSame('order_closed', $bill->fresh()->metadata['pay_order_outcome']);
        $this->get(route('checkout.slip', $order->id))->assertOk()->assertSee('เงินเข้ากระเป๋าแล้ว');
    }

    public function test_a_short_transfer_stays_in_the_wallet_and_the_order_waits(): void
    {
        [$buyer, $order] = $this->order('bank_transfer', 500);
        $bill = $this->openBill($order);
        $this->actingAs($buyer)->post(route('checkout.slip.store', $order->id), ['slip' => $this->slip()])->assertSessionMissing('error');
        $bill->refresh()->update(['metadata' => array_merge($bill->metadata, ['original_amount' => 98.50])]); // ตรวจแล้วโอนมาแค่นี้

        $this->approve($bill);

        $this->assertSame('pending', $order->fresh()->payment_status, 'ไม่เอาเงินเดิมในกระเป๋ามาโปะโดยลูกค้าไม่ได้สั่ง');
        $this->assertSame(598.5, $this->walletBalance($buyer));
        $this->get(route('checkout.payment', $order->id))->assertOk()->assertSee('98.50')->assertSee('ไม่ต้องโอนใหม่');
        $this->post(route('checkout.payment.process', $order->id), ['payment_method' => 'wallet'])->assertRedirect(route('checkout.success', $order->id));
        $this->assertSame(499.5, $this->walletBalance($buyer));
    }

    public function test_an_older_amount_can_be_picked_and_strangers_cannot_attach(): void
    {
        [$buyer, $order] = $this->order();
        $old = $this->openBill($order);
        $this->travel(31)->minutes();
        $this->actingAs($buyer)->get(route('checkout.processing', $order->id))->assertOk(); // ออกยอดใหม่
        $new = PaymentTransaction::where('order_id', $order->id)->latest('id')->first();
        $this->assertNotSame($old->id, $new->id);

        $this->get(route('checkout.slip', $order->id))->assertOk()
            ->assertSee('โอนยอดไหน')->assertSee(number_format((float) $old->amount, 2))->assertSee(number_format((float) $new->amount, 2));

        $this->actingAs(User::factory()->create())->post(route('checkout.slip.store', $order->id), ['slip' => $this->slip()])->assertNotFound();
        $this->get(route('checkout.slip', $order->id))->assertNotFound();

        [$other, $otherOrder] = $this->order();
        $this->openBill($otherOrder);
        $this->actingAs($other)->post(route('checkout.slip.store', $otherOrder->id), ['slip' => $this->slip(), 'bill' => $old->transaction_id])->assertSessionHas('error');
        $this->assertSame('order_payment', $old->fresh()->type);

        $this->actingAs($buyer)->post(route('checkout.slip.store', $order->id), ['slip' => $this->slip(), 'bill' => $old->transaction_id])->assertSessionMissing('error');
        $this->assertSame('wallet_topup', $old->fresh()->type);
        $this->post(route('checkout.slip.store', $order->id), [])->assertSessionHasErrors('slip');

        // แอดมินยืนยันออเดอร์ตรงๆ ระหว่างมีสลิปรอตรวจไม่ได้ (เงินจะเข้าสองรอบ)
        $admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->actingAs($admin)->post(route('admin.smschecker.order-confirm', $order->id))->assertSessionHas('error', fn ($m) => str_contains($m, 'สลิปรอตรวจ'));
        $this->assertSame('pending', $order->fresh()->payment_status);

        // จ่ายสำเร็จจากสลิป → ยอดใหม่ที่ยังเปิดอยู่ถูกปิด
        $this->approve($old);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('cancelled', $new->fresh()->status);
    }

    // ───────────────────────────── หน้าชำระเงิน ─────────────────────────────

    public function test_the_buyer_can_change_the_payment_method_on_the_payment_page(): void
    {
        [$buyer, $order] = $this->order('bank_transfer', 100);
        $bill = $this->openBill($order);

        $this->actingAs($buyer)->get(route('checkout.payment', $order->id))->assertOk()
            ->assertSee('กระเป๋าเงินไทยพร้อม')->assertSee('พร้อมเพย์ (สแกน QR)')->assertSee('โอนผ่านธนาคาร')->assertSee('จ่ายได้ทันที')
            ->assertDontSee('PaySolutions');

        $this->post(route('checkout.payment.process', $order->id), ['payment_method' => 'promptpay'])->assertRedirect(route('checkout.processing', $order->id));
        $this->assertSame('promptpay', $order->fresh()->payment_method);
        $this->assertSame('cancelled', $bill->fresh()->status, 'ยอดเดิมต้องถูกปิด');
        $this->get(route('checkout.processing', $order->id))->assertOk()->assertSee('สแกน QR พร้อมเพย์')->assertSee('จากกระเป๋า');

        $this->post(route('checkout.payment.process', $order->id), ['payment_method' => 'wallet'])->assertRedirect(route('checkout.success', $order->id));
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1.0, $this->walletBalance($buyer));
        $this->assertSame([['withdrawal', 99.0]], array_map(fn ($row) => [$row[0], abs($row[2])], $this->rows($buyer)));
    }

    public function test_changing_to_a_method_that_cannot_pay_leaves_the_open_bill_alone(): void
    {
        [$buyer, $order] = $this->order('promptpay', 20);
        $bill = $this->openBill($order);
        $this->actingAs($buyer)->get(route('checkout.payment', $order->id))->assertOk()
            ->assertSee('ขาดอีก ฿79.00')->assertSee(route('user.wallet.topup', ['amount' => 100]), false);
        $this->get(route('user.wallet.topup', ['amount' => 100]))->assertOk()->assertSee("amount: '100'", false);
        $this->get(route('user.wallet.topup').'?amount[]=x')->assertOk();

        foreach (['wallet', 'cod', 'credit_card', 'coins', 'xx'] as $method) {
            $this->post(route('checkout.payment.process', $order->id), ['payment_method' => $method])
                ->assertRedirect(route('checkout.payment', $order->id))->assertSessionHas('error');
        }
        $this->assertSame(['promptpay', 'processing'], [$order->fresh()->payment_method, $bill->fresh()->status]);

        // ยอดไม่ถึงขั้นต่ำของช่องทาง → ไม่แสดงให้เลือกและเลือกไม่ได้
        $this->bankMinimum(100);
        $this->get(route('checkout.payment', $order->id))->assertOk()->assertDontSee('โอนผ่านธนาคาร');
        $this->post(route('checkout.payment.process', $order->id), ['payment_method' => 'bank_transfer'])->assertSessionHas('error');
        $this->bankMinimum(1);

        // ส่งด้วยไรเดอร์ใช้โอนธนาคารไม่ได้ (กฎเดียวกับหน้าสั่งซื้อ)
        [$rider, $riderOrder] = $this->order('promptpay', 0, ['delivery_method' => 'rider']);
        $this->openBill($riderOrder);
        $this->actingAs($rider)->post(route('checkout.payment.process', $riderOrder->id), ['payment_method' => 'bank_transfer'])->assertSessionHas('error');
        $this->assertSame('promptpay', $riderOrder->fresh()->payment_method);
    }

    public function test_the_waiting_page_shows_one_company_account_and_asks_for_a_slip_when_nobody_is_listening(): void
    {
        [$buyer, $order] = $this->order();
        $this->openBill($order);

        $this->actingAs($buyer)->get(route('checkout.processing', $order->id))->assertOk()
            ->assertSee('123-4-55514-6')->assertDontSee('999-0-04769-0')
            ->assertSee('โอนแล้วแนบสลิปด้านล่าง')->assertSee('เงินเข้ากระเป๋าของคุณก่อน');

        // มือถือเคยส่งแจ้งเงินของธนาคารนี้และยังออนไลน์ → บอกให้รอเอง สลิปเป็นทางสำรอง
        SmsPaymentNotification::create([
            'device_id' => $this->device->device_id, 'bank' => 'KBANK', 'type' => 'credit', 'amount' => 5, 'sms_timestamp' => now(),
            'nonce' => Str::random(12), 'status' => 'pending',
        ]);
        $this->get(route('checkout.processing', $order->id))->assertOk()
            ->assertSee('ระบบยืนยันให้เอง')->assertSee('โอนไปแล้วแต่หน้านี้ยังไม่เปลี่ยน? แนบสลิป');
    }

    public function test_the_waiting_page_asks_about_the_account_the_qr_really_pays(): void
    {
        // บัญชีหลักไม่มีพร้อมเพย์ → QR ออเดอร์เป็นของอีกบัญชี ซึ่งไม่มีมือถือได้ยิน
        PaymentBankAccount::where('bank_code', 'KBANK')->update(['promptpay_id' => null, 'promptpay_type' => null]);
        PaymentBankAccount::where('bank_code', 'SCB')->update(['promptpay_id' => '0899999999', 'promptpay_type' => 'phone']);
        $hears = fn (string $bank, string $account) => SmsPaymentNotification::create([
            'device_id' => $this->device->device_id, 'bank' => $bank, 'type' => 'credit', 'amount' => 5, 'account_number' => $account,
            'sms_timestamp' => now(), 'nonce' => Str::random(12), 'status' => 'pending',
        ]);
        $hears('KBANK', '5514');
        $hears('SCB', '1111');
        [$buyer, $order] = $this->order('promptpay');
        $this->openBill($order);

        $this->actingAs($buyer)->get(route('checkout.processing', $order->id))->assertOk()
            ->assertSee('โอนแล้วแนบสลิปด้านล่าง')->assertDontSee('ระบบยืนยันให้เอง');

        $hears('SCB', '4769');
        $this->get(route('checkout.processing', $order->id))->assertOk()
            ->assertSee('ระบบยืนยันให้เอง')->assertSee('ยังไม่เห็นยอดเข้า');
    }

    // ───────────────────────────── ห้องเรียนและน้อง Eve ─────────────────────────────

    public function test_live_lessons_are_corrected_to_match_the_seeder(): void
    {
        $this->seed([\Database\Seeders\ClassroomSeeder::class, \Database\Seeders\ClassroomCurriculumSeeder::class]);
        $migration = require database_path('migrations/2026_12_29_210000_update_order_payment_lessons.php');
        $lessons = (fn () => $this->lessons())->call($migration);
        $source = str_replace("\r\n", "\n", serialize(\Database\Seeders\ClassroomCurriculumSeeder::curricula()));
        $row = fn (string $key, string $text) => DB::table('classroom_lessons')
            ->whereIn('course_id', DB::table('classroom_courses')->where('seed_key', $key)->select('id'))->where('content', 'like', '%'.$text.'%');

        // ย้อนให้เป็นเหมือนบนเว็บก่อนแก้ (ไฟล์บน Windows ขึ้นบรรทัดด้วย CRLF)
        DB::update("update classroom_lessons set content = replace(content, '\r\n', '\n')");
        foreach ($lessons as $key => [$old, $new]) {
            $this->assertStringContainsString($new, $source, $key.' ต้นฉบับใน seeder ต้องเป็นข้อความใหม่แล้ว');
            $this->assertStringNotContainsString($old, $source, $key);
            foreach ($row($key, $new)->get() as $lesson) {
                DB::table('classroom_lessons')->where('id', $lesson->id)->update(['content' => str_replace($new, $old, $lesson->content)]);
            }
            $this->assertSame(1, $row($key, $old)->count(), $key);
        }
        $oldChoices = ['รอระบบตรวจยอด หรือกดตรวจสอบอีกครั้ง', 'กดจ่ายด้วยกระเป๋าเงินซ้ำทันที', 'โอนซ้ำอีกรอบ', 'ยกเลิกบัญชี'];
        $question = fn () => DB::table('classroom_questions')->where('question', 'โอนพร้อมเพย์ไปแล้ว แต่สถานะยังไม่เปลี่ยน ควรทำอย่างไร');
        $question()->update(['choices' => json_encode($oldChoices, JSON_UNESCAPED_UNICODE)]);

        $migration->up();
        $migration->up(); // รันซ้ำได้

        foreach ($lessons as $key => [$old, $new]) {
            $this->assertSame(1, $row($key, $new)->count(), $key);
            $this->assertSame(0, $row($key, $old)->count(), $key);
        }
        $this->assertSame(['รอระบบตรวจยอด ถ้ายังไม่เปลี่ยนให้แนบสลิปในคำสั่งซื้อ'] + $oldChoices, json_decode((string) $question()->value('choices'), true));
    }

    public function test_eve_offers_to_attach_the_slip_to_the_order(): void
    {
        [$buyer, $order] = $this->order();
        $bill = $this->openBill($order);
        $answer = app(\App\Services\Eve\EveSlipCheck::class)->answer($buyer, __FILE__, null, ['amount' => (float) $bill->amount, 'at' => now()]);

        $this->assertStringContainsString('แนบสลิปนี้', $answer['reply']);
        $this->assertContains(route('checkout.slip', $order->id), array_column($answer['actions'], 'url'));
    }
}
