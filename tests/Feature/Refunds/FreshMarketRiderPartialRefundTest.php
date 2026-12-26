<?php

namespace Tests\Feature\Refunds;

use App\Exceptions\RefundException;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSetting;
use App\Models\OrderRefund;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\DeliveryFeeCalculator;
use App\Services\FreshMarketService;
use App\Services\Refunds\FreshMarketRefundService;
use App\Services\RiderEarningService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Refunds\Concerns\BuildsFreshMarketRefundWorld;
use Tests\TestCase;

/**
 * 💸 คืนเงินบางรายการ — ตลาดสดส่งด้วยไรเดอร์ (ต้องใช้ MySQL)
 *
 * - ค่าส่งไม่คืนตามรายการสินค้า · แอดมินติ๊ก "คืนค่าส่ง" = แพลตฟอร์มรับภาระ (ไรเดอร์ได้ค่าส่งครบ ไม่ถูกเรียกคืน)
 * - โบนัสไรเดอร์ที่ร้านออก: เงินพักไม่พอหลังคืน → หักร้านส่วนต่าง · ยกเลิกภายหลังไม่หักซ้ำ · ไรเดอร์ยังไม่ส่ง → คืนส่วนต่างให้ร้าน
 */
#[Group('refunds')]
class FreshMarketRiderPartialRefundTest extends TestCase
{
    use BuildsFreshMarketRefundWorld;
    use RefreshDatabase;

    private const DROP_LAT = 13.7591;

    private const DROP_LNG = 100.5210;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-10-05 09:00:00', 'Asia/Bangkok'));

        $this->setUpFreshMarketRefundWorld();

        FreshMarketSetting::query()->update(['rider_enabled' => true]);
        FreshMarketSetting::clearCache();
        Setting::set('rider.max_distance_km', '15', 'float', 'rider');
        Setting::set('rider.require_deposit', '0', 'boolean', 'rider');
        $this->seller->update(['latitude' => 13.7291, 'longitude' => 100.5210]);
        $this->market = new FreshMarketService;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function riderOrder(FreshMarketListing $listing, int $qty): FreshMarketOrder
    {
        $order = $this->market->createOrderFromItems($this->buyer, (int) $this->seller->id, [
            ['listing_id' => $listing->id, 'quantity' => $qty],
        ], [
            'delivery_type' => 'rider',
            'payment_method' => 'wallet',
            'buyer_latitude' => self::DROP_LAT,
            'buyer_longitude' => self::DROP_LNG,
            'delivery_address' => '99 ถนนทดสอบ',
            'channel' => 'api',
        ]);

        return FreshMarketOrder::with('items')->findOrFail($order->id);
    }

    /** ไรเดอร์ส่งสำเร็จ + เคลียร์เงินไรเดอร์ + ออเดอร์ "ส่งถึงแล้ว" (เงินร้านยังพัก) */
    private function deliveredByRider(FreshMarketOrder $order): RiderJob
    {
        $riderUser = User::factory()->create();
        Wallet::create(['user_id' => $riderUser->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);
        $rider = new Rider;
        $rider->forceFill([
            'user_id' => $riderUser->id, 'full_name' => 'ไรเดอร์ ทดสอบ', 'phone' => '08'.str_pad((string) $riderUser->id, 8, '0', STR_PAD_LEFT),
            'status' => 'approved', 'availability' => 'busy', 'rider_type' => 'delivery', 'vehicle_type' => 'motorcycle', 'approved_at' => now(),
        ])->save();

        $fee = (float) $order->riderDeliveryFeeCharged();
        $split = (new DeliveryFeeCalculator)->split($fee);
        $job = new RiderJob;
        $job->forceFill([
            'rider_id' => $rider->id, 'job_type' => 'fresh_market', 'source_type' => $order->getMorphClass(), 'source_id' => $order->id,
            'customer_id' => $order->buyer_id, 'title' => 'ส่งของตลาดสด '.$order->order_number,
            'pickup_address' => 'ร้านผัก', 'pickup_latitude' => 13.7291, 'pickup_longitude' => 100.5210,
            'delivery_address' => '99 ถนนทดสอบ', 'delivery_latitude' => self::DROP_LAT, 'delivery_longitude' => self::DROP_LNG,
            'total_fee' => $fee, 'rider_earnings' => $split['rider_earnings'], 'platform_fee' => $split['platform_fee'],
            'shop_bonus' => (float) $order->rider_bonus_amount, 'cod_amount' => 0, 'status' => 'completed',
            'accepted_at' => now(), 'picked_up_at' => now(), 'completed_at' => now(),
            'tracking_token' => Str::random(48), 'tracking_expires_at' => now()->addDay(),
        ])->save();

        FreshMarketOrder::whereKey($order->id)->update([
            'rider_job_id' => $job->id, 'rider_id' => $rider->id,
            'order_status' => FreshMarketOrder::STATUS_DELIVERED, 'delivered_at' => now(),
        ]);
        app(RiderEarningService::class)->settle($job->fresh());

        return $job->fresh();
    }

    private function riderCredits(RiderJob $job): float
    {
        return round((float) WalletTransaction::where('reference_type', 'rider_job')->where('reference_id', $job->id)->where('type', 'deposit')->sum('amount'), 2);
    }

    public function test_delivery_fee_refund_is_admin_only_platform_borne_and_never_clawed_from_rider(): void
    {
        $listing = $this->makeListing(100);
        $order = $this->riderOrder($listing, 2);
        $deliveryFee = (float) $order->delivery_fee;
        $this->assertGreaterThan(0, $deliveryFee);

        // ไรเดอร์ยังไม่ส่ง → คืนค่าส่งไม่ได้
        try {
            $this->refundLines($order, [[$this->itemId($order, 0), 1]], ['refund_delivery' => true]);
            $this->fail('ยังไม่ส่ง ต้องคืนค่าส่งไม่ได้');
        } catch (RefundException $e) {
            $this->assertSame('DELIVERY_NOT_REFUNDABLE', $e->errorCode());
        }

        $job = $this->deliveredByRider($order);
        $riderGot = $this->riderCredits($job);
        $buyerBefore = $this->balanceOf($this->buyer);
        $feeBefore = $this->fee();

        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 1]], ['refund_delivery' => true]);

        $this->assertEqualsWithDelta(110.0 + $deliveryFee, (float) $refund->total_amount, 0.001);
        $this->assertEqualsWithDelta($deliveryFee, (float) $refund->delivery_amount, 0.001);
        $this->assertEqualsWithDelta($deliveryFee, (float) $refund->platform_borne, 0.001);
        $this->assertEqualsWithDelta($buyerBefore + 110.0 + $deliveryFee, $this->balanceOf($this->buyer), 0.001);
        $this->assertEqualsWithDelta($feeBefore - $deliveryFee, $this->fee(), 0.001, 'แพลตฟอร์มรับภาระค่าส่ง');
        $this->assertEqualsWithDelta($riderGot, $this->riderCredits($job), 0.001, 'ไม่เรียกค่าส่งคืนจากไรเดอร์');
        $this->assertSame(1, WalletTransaction::where('reference_type', FreshMarketRefundService::REF_REFUND_DELIVERY)->count());

        // คืนค่าส่งซ้ำไม่ได้
        try {
            $this->refundLines($order, [[$this->itemId($order, 0), 1]], ['refund_delivery' => true]);
            $this->fail('คืนค่าส่งซ้ำไม่ได้');
        } catch (RefundException $e) {
            $this->assertSame('DELIVERY_ALREADY_REFUNDED', $e->errorCode());
        }

        $this->complete($order);
        $this->assertSame(100.0, $this->balanceOf($this->sellerUser), 'ราคาร้าน 100 (GP บวกบนราคาร้าน)');
        $this->assertBooks();
    }

    public function test_rider_bonus_shortfall_is_charged_once_even_when_the_order_is_cancelled_later(): void
    {
        $this->seller->update(['rider_bonus' => 100]);
        $listing = $this->makeListing(45); // ราคาร้าน 45 → ลูกค้าจ่าย 49.50 (GP 4.50)
        $order = $this->riderOrder($listing, 3); // 148.50 · GP 13.50 · ร้าน 135 · โบนัสไรเดอร์ 100
        $this->assertEqualsWithDelta(100.0, (float) $order->rider_bonus_amount, 0.001);
        $this->deliveredByRider($order);

        // คืน 1 ชิ้น: ส่วนของร้าน 45 แต่เงินพักเหลือได้แค่ 135 − โบนัส 100 = 35 → หักร้านส่วนต่าง 10 (กระเป๋า 0 = หนี้)
        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 1]]);
        $this->assertEqualsWithDelta(35.0, (float) $refund->seller_held_reduced, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $refund->seller_debt, 0.001);
        $this->assertEqualsWithDelta(100.0, (float) $order->fresh()->seller_earning, 0.001, 'เงินพักร้านไม่ต่ำกว่าต้นทุนไรเดอร์');

        // แอดมินยกเลิกจาก "ส่งถึงแล้ว" → คืนผู้ซื้อส่วนที่เหลือ 99 · เรียกต้นทุนไรเดอร์จากร้านแค่ 100 − 10 = 90 (ไม่หักซ้ำ)
        $this->market->cancelOrder($order->fresh(), 'ลูกค้าไม่รับของ', 'admin', $this->admin);

        $this->assertSame(1000.0 - (float) $order->delivery_fee, $this->balanceOf($this->buyer));
        $sellerDebts = round((float) WalletDebt::where('user_id', $this->sellerUser->id)->where('status', 'active')->sum('remaining_amount'), 2);
        $this->assertEqualsWithDelta(100.0, $sellerDebts, 0.001, 'ร้านรับภาระโบนัสไรเดอร์ครั้งเดียว = 100');
        $this->assertEqualsWithDelta(148.5, (float) $order->fresh()->refunded_amount, 0.001);
        $this->assertBooks();
    }

    public function test_rider_bonus_shortfall_then_completion_pays_seller_nothing_and_gp_on_the_rest(): void
    {
        $this->seller->update(['rider_bonus' => 100]);
        $listing = $this->makeListing(45); // ราคาร้าน 45 → ลูกค้าจ่าย 49.50 (GP 4.50)
        $order = $this->riderOrder($listing, 3);
        $this->deliveredByRider($order);

        $this->refundLines($order, [[$this->itemId($order, 0), 1]]);
        $feeBefore = $this->fee();
        $this->complete($order);

        $this->assertSame(0.0, $this->balanceOf($this->sellerUser));
        $this->assertEqualsWithDelta($feeBefore + 9.0, $this->fee(), 0.001, 'GP เหลือ 13.50 − 4.50 = 9');
        $this->assertBooks();
    }

    public function test_shortfall_taken_before_the_rider_delivers_is_returned_when_the_order_is_cancelled(): void
    {
        $this->seller->update(['rider_bonus' => 100]);
        Wallet::where('user_id', $this->sellerUser->id)->update(['balance' => 50]);
        $this->initialMoney = $this->totalMoney();

        $listing = $this->makeListing(45); // ราคาร้าน 45 → ลูกค้าจ่าย 49.50 (GP 4.50)
        $order = $this->riderOrder($listing, 3);
        $this->market->applyAction($order, 'accept', 'seller', $this->sellerUser);

        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 1]]);
        $this->assertEqualsWithDelta(10.0, (float) $refund->seller_wallet_clawback, 0.001);
        $this->assertSame(40.0, $this->balanceOf($this->sellerUser));

        // ส่งไม่ทัน → แอดมินยกเลิก (ไรเดอร์ไม่ได้โบนัส) → คืนเงินที่หักร้านไว้
        $this->market->cancelOrder($order->fresh(), 'ไม่มีไรเดอร์รับงาน', 'admin', $this->admin);

        $this->assertSame(50.0, $this->balanceOf($this->sellerUser));
        $this->assertSame(1000.0, $this->balanceOf($this->buyer));
        $this->assertSame(OrderRefund::PHASE_BEFORE_RELEASE, $refund->phase);
        $this->assertBooks();
    }
}
