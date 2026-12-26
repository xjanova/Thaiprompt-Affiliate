<?php

namespace Tests\Feature\Shop;

use App\Http\Controllers\Api\V1\SmsPaymentController;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\SmsCheckerDevice;
use App\Models\SmsPaymentNotification;
use App\Models\UniquePaymentAmount;
use App\Services\Payment\PaymentService;
use App\Services\SmsPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🔍 (2026-12-18) ตรวจระบบชำระเงิน QR พร้อมเพย์ + SMS checker
 *
 * บั๊กที่ล็อกไว้:
 *   1. ยอดฐานมีสตางค์ (เช่น 105.93) → generate() ตัดเศษทิ้ง → QR ขอเงินน้อยกว่าบิล (105.01-105.92)
 *      และเติมวอลเล็ตยอดมีสตางค์ได้เงินเกินที่โอน
 *   2. มือถือรับเงินของร้านค้า ดู/ตัดบิลดูดวงของแพลตฟอร์มได้ (deviceCanAccessFortuneReading คืน true เสมอ)
 *   3. ลูกค้าโอนตาม QR เก่าที่ระบบเพิ่งออกใหม่ให้ (ครบ 30 นาที/กดชำระใหม่) ทั้งที่ออเดอร์ยังรอจ่าย
 *      → เงินตกคิวคืนเงินของแอดมิน และออเดอร์ถูกยกเลิกอัตโนมัติ ทั้งที่ลูกค้าจ่ายแล้ว
 *   4. แอพตัดบิลผ่าน /orders/match ก่อน SMS ใบจริงมาถึง → SMS ค้างเป็น "เงินหาบิลไม่เจอ" หลอกแอดมิน
 */
#[Group('shop')]
class PaymentQrSmsAuditTest extends TestCase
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
        Cache::flush();

        config([
            'smschecker.enabled' => true,
            'smschecker.unique_amount_expiry' => 1440,
            'smschecker.auto_confirm_matched' => true,
        ]);
        $this->setGpRate(10);

        // มือถือรับ SMS ของแพลตฟอร์ม (store_id ว่าง = เครื่องแอดมิน)
        $this->device = SmsCheckerDevice::create([
            'device_id' => 'SMSCHK-AUDIT01',
            'device_name' => 'มือถือรับเงินแพลตฟอร์ม',
            'api_key' => SmsCheckerDevice::generateApiKey(),
            'secret_key' => SmsCheckerDevice::generateSecretKey(),
            'platform' => 'android',
            'status' => 'active',
        ]);
    }

    // =====================================================
    // 1) ยอดฐานมีสตางค์ ห้ามได้ยอดจองต่ำกว่าบิล
    // =====================================================

    public function test_fractional_base_amount_never_reserves_less_than_the_bill(): void
    {
        $upa = UniquePaymentAmount::generate(105.93, 900001, 'order_payment', 30);

        $this->assertNotNull($upa);
        $this->assertGreaterThanOrEqual(105.93, (float) $upa->unique_amount, 'QR ต้องขอเงินไม่น้อยกว่ายอดบิล');
        $this->assertLessThan(107.0, (float) $upa->unique_amount);
    }

    public function test_fractional_base_moves_to_next_baht_when_upper_suffixes_are_taken(): void
    {
        // ยอด 105.93-105.99 ถูกจองหมดแล้ว
        foreach (range(93, 99) as $suffix) {
            UniquePaymentAmount::unguarded(fn () => UniquePaymentAmount::create([
                'base_amount' => 105,
                'unique_amount' => 105 + $suffix / 100,
                'decimal_suffix' => $suffix,
                'transaction_id' => 800000 + $suffix,
                'transaction_type' => 'order_payment',
                'status' => 'reserved',
                'expires_at' => now()->addMinutes(30),
            ]));
        }

        $upa = UniquePaymentAmount::generate(105.93, 900002, 'order_payment', 30);

        $this->assertNotNull($upa);
        $this->assertGreaterThanOrEqual(106.0, (float) $upa->unique_amount, 'ต้องปัดขึ้นบาทถัดไป ห้ามถอยไปยอดที่ต่ำกว่าบิล');
        $this->assertLessThan(107.0, (float) $upa->unique_amount);
    }

    public function test_whole_baht_base_amount_still_gets_a_suffix_of_that_baht(): void
    {
        $upa = UniquePaymentAmount::generate(200, 900003, 'order_payment', 30);

        $this->assertNotNull($upa);
        $this->assertSame(200, (int) floor((float) $upa->unique_amount));
        $this->assertGreaterThan(200.0, (float) $upa->unique_amount);
    }

    // =====================================================
    // 2) มือถือรับเงินของร้านค้า ห้ามเห็น/ตัดบิลดูดวงของแพลตฟอร์ม
    // =====================================================

    public function test_seller_device_cannot_access_platform_fortune_bills(): void
    {
        [, $store] = $this->makeSellerWithStore();
        $sellerDevice = SmsCheckerDevice::create([
            'device_id' => 'SMSCHK-SELLER01',
            'device_name' => 'มือถือร้านค้า',
            'api_key' => SmsCheckerDevice::generateApiKey(),
            'secret_key' => SmsCheckerDevice::generateSecretKey(),
            'platform' => 'android',
            'status' => 'active',
            'store_id' => $store->id,
        ]);

        $check = new \ReflectionMethod(SmsPaymentController::class, 'deviceCanAccessFortuneReading');
        $check->setAccessible(true);
        $controller = app(SmsPaymentController::class);

        $this->assertFalse($check->invoke($controller, $sellerDevice->fresh()), 'เครื่องร้านค้าห้ามเข้าถึงบิลดูดวง');
        $this->assertTrue($check->invoke($controller, $this->device->fresh()), 'เครื่องแพลตฟอร์มยังเข้าถึงได้ตามเดิม');
    }

    // =====================================================
    // 3) โอนตาม QR เก่าของออเดอร์ที่ยังรอจ่าย → รับเงินเข้าออเดอร์
    // =====================================================

    public function test_paying_the_old_qr_after_pay_again_completes_the_order_and_closes_the_new_qr(): void
    {
        [$buyer, $order] = $this->pendingOrder();
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/payment/order', ['order_id' => $order->id, 'payment_method' => 'promptpay'])
            ->assertOk()->assertJsonPath('success', true);
        $oldQr = PaymentTransaction::where('order_id', $order->id)->latest('id')->firstOrFail();
        $oldUpa = $this->amountOf($oldQr);

        // ลูกค้ากดชำระใหม่ → ระบบปิด QR เดิมและปล่อยยอดเดิม
        $this->travel(31)->minutes();
        $this->postJson('/api/v1/payment/order', ['order_id' => $order->id, 'payment_method' => 'promptpay'])
            ->assertOk()->assertJsonPath('success', true);
        $newQr = PaymentTransaction::where('order_id', $order->id)->latest('id')->firstOrFail();
        $newUpa = $this->amountOf($newQr);
        $this->assertSame('cancelled', $oldQr->fresh()->status);
        $this->assertSame('cancelled', $oldUpa->fresh()->status);

        // แต่ลูกค้าสแกน QR เดิมที่บันทึกไว้แล้วโอน
        $result = $this->notify((float) $oldQr->amount, 'pay-old-qr');

        $this->assertTrue($result['data']['matched'], 'เงินตามยอด QR เดิมต้องเข้าออเดอร์');
        $sms = SmsPaymentNotification::findOrFail($result['data']['notification_id']);
        $this->assertSame((int) $oldQr->id, (int) $sms->matched_transaction_id);

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('completed', $oldQr->fresh()->status);
        $this->assertSame('used', $oldUpa->fresh()->status);
        $this->assertSame('cancelled', $newQr->fresh()->status, 'QR ใหม่ต้องถูกปิด จะได้ไม่จ่ายซ้ำ');
        $this->assertSame('cancelled', $newUpa->fresh()->status);
    }

    public function test_paying_the_old_qr_after_web_timeout_completes_the_order(): void
    {
        [, $order] = $this->pendingOrder();

        // หน้าเว็บ: QR ครบ 30 นาที → markAsFailed แล้วออก QR ใหม่ (ยอดเดิมยังค้าง reserved)
        $oldQr = $this->openQr($order);
        $oldQr->markAsFailed('QR หมดอายุ');
        $newQr = $this->openQr($order);
        $this->assertNotEquals((float) $oldQr->amount, (float) $newQr->amount);

        $result = $this->notify((float) $oldQr->amount, 'pay-old-web-qr');

        $this->assertTrue($result['data']['matched']);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('completed', $oldQr->fresh()->status);
        $this->assertSame('cancelled', $newQr->fresh()->status);
        $this->assertSame(1, PaymentTransaction::where('order_id', $order->id)->where('status', 'completed')->count());
    }

    public function test_old_qr_payment_after_the_order_was_already_paid_still_goes_to_admin_review(): void
    {
        [, $order] = $this->pendingOrder();

        $oldQr = $this->openQr($order);
        $oldQr->markAsFailed('QR หมดอายุ');
        $newQr = $this->openQr($order);

        $this->assertTrue($this->notify((float) $newQr->amount, 'pay-new')['data']['matched']);
        $this->assertSame('paid', $order->fresh()->payment_status);

        // โอนซ้ำตามยอด QR เดิม = จ่ายเกิน → ต้องให้แอดมินตรวจ/คืนเงิน ห้ามตัดซ้ำ
        $result = $this->notify((float) $oldQr->amount, 'pay-old-too');

        $this->assertFalse($result['data']['matched']);
        $sms = SmsPaymentNotification::findOrFail($result['data']['notification_id']);
        $this->assertSame('requires_admin_review', $sms->status);
        $this->assertNotSame('completed', $oldQr->fresh()->status);
        $this->assertSame(1, PaymentTransaction::where('order_id', $order->id)->where('status', 'completed')->count());
    }

    // =====================================================
    // 4) บิลถูกตัดก่อน SMS มาถึง → ผูก SMS เป็นหลักฐาน ไม่ค้างเป็นเงินกำพร้า
    // =====================================================

    public function test_sms_arriving_after_the_app_already_cut_the_bill_is_linked_not_orphaned(): void
    {
        [, $order] = $this->pendingOrder();
        $qr = $this->openQr($order);
        $upa = $this->amountOf($qr);

        // แอพเรียก /orders/match ก่อน /notify → ตัดบิลไปก่อน (จำลองผลของเส้นนั้น)
        $upa->update(['status' => 'used', 'matched_at' => now()]);
        app(PaymentService::class)->completePayment($qr->fresh());
        $this->assertSame('paid', $order->fresh()->payment_status);

        $result = $this->notify((float) $qr->amount, 'late-real-sms');

        $sms = SmsPaymentNotification::findOrFail($result['data']['notification_id']);
        $this->assertSame('matched', $sms->status, 'SMS ใบจริงห้ามค้างเป็นเงินหาบิลไม่เจอ');
        $this->assertSame((int) $qr->id, (int) $sms->matched_transaction_id);
        $this->assertSame(1, PaymentTransaction::where('order_id', $order->id)->where('status', 'completed')->count());

        // SMS ใบที่สองยอดเดียวกัน (จ่ายซ้ำ) ต้องไม่ถูกผูกเงียบ ๆ
        $second = $this->notify((float) $qr->amount, 'second-sms');
        $secondSms = SmsPaymentNotification::findOrFail($second['data']['notification_id']);
        $this->assertNotSame('matched', $secondSms->status);
    }

    // =====================================================
    // helpers
    // =====================================================

    /** @return array{0: \App\Models\User, 1: Order} */
    private function pendingOrder(): array
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $product = $this->makeProduct($seller, $store, ['price' => 100, 'stock_quantity' => 10]);
        $buyer = $this->makeBuyer(0);

        $order = $this->makeOrder($buyer, [['product' => $product, 'qty' => 2]], [
            'store_id' => $store->id,
            'payment_method' => 'promptpay',
        ]);

        return [$buyer, $order];
    }

    private function openQr(Order $order): PaymentTransaction
    {
        $service = app(PaymentService::class);
        $transaction = $service->createOrderPayment($order, 'promptpay');
        $result = $service->processPayment($transaction->fresh(), []);
        $this->assertTrue($result['success'], 'สร้าง QR ไม่สำเร็จ: '.($result['message'] ?? ''));

        return $transaction->fresh();
    }

    private function amountOf(PaymentTransaction $transaction): UniquePaymentAmount
    {
        return UniquePaymentAmount::where('transaction_id', $transaction->id)
            ->where('transaction_type', 'order_payment')
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function notify(float $amount, string $tag): array
    {
        return app(SmsPaymentService::class)->processNotification([
            'bank' => 'KBANK',
            'type' => 'credit',
            'amount' => $amount,
            'account_number' => 'xxx-x-x1234-x',
            'sender_or_receiver' => 'นาย ผู้ซื้อ ทดสอบ',
            'reference_number' => '',
            'sms_timestamp' => now()->getTimestampMs(),
            'nonce' => $tag.'-'.Str::random(8),
        ], $this->device, '127.0.0.1');
    }
}
