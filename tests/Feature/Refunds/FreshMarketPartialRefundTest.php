<?php

namespace Tests\Feature\Refunds;

use App\Exceptions\RefundException;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketReferral;
use App\Models\OrderRefund;
use App\Models\PlatformTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\FreshMarketService;
use App\Services\GpSplitService;
use App\Services\Refunds\FreshMarketRefundService;
use App\Services\Refunds\RefundMath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Refunds\Concerns\BuildsFreshMarketRefundWorld;
use Tests\TestCase;

/**
 * 💸 คืนเงินบางรายการ — ตลาดสด (ต้องใช้ MySQL)
 *
 * ครอบคลุม: ก่อน/หลังปล่อยเงิน · คืนหลายครั้งจนครบ (ครั้งสุดท้ายได้เศษพอดี) · เกินเพดาน/เกินจำนวน = ปฏิเสธ ไม่มีเงินขยับ
 * · กดซ้ำ (key เดิม) = คืนครั้งเดียว · คืนครบออเดอร์ที่เสร็จแล้ว · เรียกแคชแบ็คคืน · ย้อน GP · ร้านเงินไม่พอ = หนี้
 * · ค่าแนะนำออเดอร์แรกเรียกคืนเมื่อคืนครบ · COD นัดรับ (ร้านถือเงินสด / GP เป็นหนี้) · คืนครบก่อนส่งมอบ = ยกเลิกออเดอร์
 */
#[Group('refunds')]
class FreshMarketPartialRefundTest extends TestCase
{
    use BuildsFreshMarketRefundWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFreshMarketRefundWorld();
    }

    public function test_rounding_helper_gives_exact_remainder_on_last_portion(): void
    {
        $this->assertSame(3.33, RefundMath::portion(10.00, 3, 0, 0.0, 1));
        $this->assertSame(3.33, RefundMath::portion(10.00, 3, 1, 3.33, 1));
        $this->assertSame(3.34, RefundMath::portion(10.00, 3, 2, 6.66, 1));
        $this->assertSame(0.0, RefundMath::portion(10.00, 3, 3, 10.00, 1));
        $this->assertSame(['a' => 3.33, 'b' => 3.33, 'c' => 3.34], RefundMath::allocate(10.0, ['a' => 1, 'b' => 1, 'c' => 1]));
    }

    public function test_partial_refund_before_release_reduces_held_amounts_and_completion_pays_the_rest(): void
    {
        $a = $this->makeListing(50);
        $b = $this->makeListing(30);
        $order = $this->placeOrder([[$a, 2], [$b, 1]]); // 130 · GP 10 + 3

        $this->assertSame(870.0, $this->balanceOf($this->buyer));
        $this->assertEqualsWithDelta(13.0, (float) $order->platform_fee, 0.001);

        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 1]]);

        $this->assertSame(OrderRefund::PHASE_BEFORE_RELEASE, $refund->phase);
        $this->assertFalse($refund->is_full);
        $this->assertEqualsWithDelta(50.0, (float) $refund->total_amount, 0.001);
        $this->assertEqualsWithDelta(5.0, (float) $refund->gp_reversed, 0.001);
        $this->assertEqualsWithDelta(45.0, (float) $refund->seller_held_reduced, 0.001);
        $this->assertSame(920.0, $this->balanceOf($this->buyer));

        $order->refresh();
        $this->assertEqualsWithDelta(8.0, (float) $order->platform_fee, 0.001);
        $this->assertEqualsWithDelta(72.0, (float) $order->seller_earning, 0.001);
        $this->assertEqualsWithDelta(50.0, (float) $order->refunded_amount, 0.001);
        $this->assertSame('partial', $order->refund_status);
        $this->assertSame('paid', $order->payment_status, 'คืนบางส่วน = ยังชำระแล้ว (ไม่เปลี่ยนสถานะเดิม)');
        $this->assertSame(1, (int) $order->items->values()[0]->refunded_quantity);
        $this->assertTrue($order->toApiArray('buyer')['partially_refunded']);
        $this->assertSame(1, $order->toApiArray('buyer')['items'][0]['refunded_quantity']);

        // เงินพักที่เหลือ = รายได้ร้าน 72 + GP 8
        $this->assertBooks(80.0);

        $feeBefore = $this->fee();
        $this->complete($this->handOver($order));

        $this->assertSame(72.0, $this->balanceOf($this->sellerUser));
        $this->assertEqualsWithDelta($feeBefore + 8.0, $this->fee(), 0.001);
        $this->assertBooks();
    }

    public function test_multiple_partial_refunds_up_to_the_cap_take_the_exact_remainder_and_over_cap_is_rejected(): void
    {
        // 3 × 33.33 = 99.99 → GP 10.00 (ปัดแล้วหาร 3 ไม่ลงตัว: 3.33 + 3.33 + 3.34)
        $listing = $this->makeListing(33.33);
        $order = $this->handOver($this->placeOrder([[$listing, 3]]));
        $itemId = $this->itemId($order, 0);

        $r1 = $this->refundLines($order, [[$itemId, 1]]);
        $r2 = $this->refundLines($order, [[$itemId, 1]]);

        // เงินชดเชยเพิ่มเกินที่ผู้ซื้อจ่าย → ปฏิเสธ (เหลือ 33.33 · ขอคืนรายการสุดท้าย 33.33 + ชดเชย 1)
        try {
            $this->refundLines($order, [[$itemId, 1]], ['extra_amount' => 1]);
            $this->fail('ต้องปฏิเสธยอดเกินที่ผู้ซื้อจ่าย');
        } catch (RefundException $e) {
            $this->assertSame('OVER_CAP', $e->errorCode());
        }

        $r3 = $this->refundLines($order, [[$itemId, 1]]);

        $this->assertEqualsWithDelta(3.33, (float) $r1->gp_reversed, 0.001);
        $this->assertEqualsWithDelta(3.33, (float) $r2->gp_reversed, 0.001);
        $this->assertEqualsWithDelta(3.34, (float) $r3->gp_reversed, 0.001, 'ครั้งสุดท้ายได้ GP ส่วนที่เหลือพอดี');
        $this->assertEqualsWithDelta(99.99, (float) OrderRefund::where('order_id', $order->id)->sum('total_amount'), 0.001);
        $this->assertTrue($r3->is_full);

        $order->refresh();
        $this->assertSame('full', $order->refund_status);
        $this->assertEqualsWithDelta(0.0, (float) $order->platform_fee, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $order->seller_earning, 0.001);
        $this->assertSame(1000.0, $this->balanceOf($this->buyer));

        // คืนครบแล้ว → คืนอีกไม่ได้
        try {
            $this->refundLines($order, [[$itemId, 1]]);
            $this->fail('คืนครบแล้วต้องคืนอีกไม่ได้');
        } catch (RefundException $e) {
            $this->assertSame('ALREADY_REFUNDED', $e->errorCode());
        }

        // ปิดออเดอร์ภายหลัง → ร้านได้ 0 · GP 0 (ไม่มีเงินงอก)
        $feeBefore = $this->fee();
        $this->complete($order);
        $this->assertSame(0.0, $this->balanceOf($this->sellerUser));
        $this->assertEqualsWithDelta($feeBefore, $this->fee(), 0.001);
        $this->assertBooks();
    }

    public function test_over_quantity_and_unknown_item_are_rejected_without_moving_money(): void
    {
        $listing = $this->makeListing(40);
        $order = $this->handOver($this->placeOrder([[$listing, 2]]));
        $money = $this->totalMoney();

        foreach ([[[$this->itemId($order, 0), 3]], [[999999, 1]]] as $lines) {
            try {
                $this->refundLines($order, $lines);
                $this->fail('ต้องปฏิเสธ');
            } catch (RefundException $e) {
                $this->assertContains($e->errorCode(), ['OVER_QUANTITY', 'ITEM_NOT_FOUND']);
            }
        }

        $this->assertSame(0, OrderRefund::count());
        $this->assertSame($money, $this->totalMoney());
        $this->assertSame(920.0, $this->balanceOf($this->buyer));
    }

    public function test_idempotent_retry_with_same_key_refunds_once(): void
    {
        $listing = $this->makeListing(50);
        $order = $this->handOver($this->placeOrder([[$listing, 2]]));
        $input = ['lines' => [['item_id' => $this->itemId($order, 0), 'quantity' => 1]], 'reason' => 'ของเสีย', 'idempotency_key' => 'app-retry-001'];

        $first = $this->refunds->refund($order->fresh(), $input, 'admin', $this->admin);
        $second = $this->refunds->refund($order->fresh(), $input, 'admin', $this->admin);

        $this->assertSame($first->id, $second->id);
        $this->assertFalse($first->replayed);
        $this->assertTrue($second->replayed);
        $this->assertSame(1, OrderRefund::count());
        $this->assertSame(1, WalletTransaction::where('reference_type', FreshMarketService::REF_REFUND)->where('reference_id', $order->id)->count());
        $this->assertSame(950.0, $this->balanceOf($this->buyer));
    }

    public function test_full_refund_of_completed_order_reverses_gp_and_claws_back_seller_and_cashback(): void
    {
        FreshMarketSettingCashback::enable();
        $listing = $this->makeListing(100, ['cashback_percentage' => 5]);
        $order = $this->complete($this->handOver($this->placeOrder([[$listing, 1]])));

        // ปิดแล้ว: ร้าน 90 · GP 10 · แคชแบ็ค 5 (จ่ายจาก GP)
        $this->assertSame(90.0, $this->balanceOf($this->sellerUser));
        $this->assertSame(905.0, $this->balanceOf($this->buyer));
        $feeAfterComplete = $this->fee();

        $refund = $this->refunds->refund($order, ['all_remaining' => true, 'reason' => 'ลูกค้าคืนของ', 'idempotency_key' => 'full-1'], 'admin', $this->admin);

        $this->assertTrue($refund->is_full);
        $this->assertSame(OrderRefund::PHASE_AFTER_RELEASE, $refund->phase);
        $this->assertEqualsWithDelta(100.0, (float) $refund->total_amount, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $refund->gp_reversed, 0.001);
        $this->assertEqualsWithDelta(5.0, (float) $refund->cashback_clawback, 0.001);
        $this->assertEqualsWithDelta(90.0, (float) $refund->seller_wallet_clawback, 0.001);

        // ผู้ซื้อ: 905 + 100 − แคชแบ็ค 5 = 1000 · ร้าน 90 − 90 = 0 · กระเป๋า fee: −GP 10 + แคชแบ็คที่เรียกคืน 5
        $this->assertSame(1000.0, $this->balanceOf($this->buyer));
        $this->assertSame(0.0, $this->balanceOf($this->sellerUser));
        $this->assertEqualsWithDelta($feeAfterComplete - 10.0 + 5.0, $this->fee(), 0.001);

        $order->refresh();
        $this->assertSame(FreshMarketOrder::STATUS_COMPLETED, $order->order_status, 'สถานะออเดอร์จริงยังเป็นเสร็จสิ้น');
        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame('full', $order->refund_status);
        $this->assertEqualsWithDelta(0.0, (float) $order->cashback_amount, 0.001);
        $this->assertBooks();
    }

    public function test_after_release_refund_when_seller_spent_the_money_creates_seller_debt(): void
    {
        $a = $this->makeListing(60);
        $b = $this->makeListing(40);
        $order = $this->complete($this->handOver($this->placeOrder([[$a, 1], [$b, 1]])));
        $this->assertSame(90.0, $this->balanceOf($this->sellerUser));

        // ร้านถอนไปแล้วเหลือ 10 (เงินออกนอกระบบ → ตั้งยอดเริ่มใหม่ของสมการ)
        Wallet::where('user_id', $this->sellerUser->id)->update(['balance' => 10]);
        $this->initialMoney = $this->totalMoney();

        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 1]]); // 60 · GP 6 → ร้าน 54

        $this->assertEqualsWithDelta(60.0, (float) $refund->total_amount, 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $refund->gp_reversed, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $refund->seller_wallet_clawback, 0.001);
        $this->assertEqualsWithDelta(44.0, (float) $refund->seller_debt, 0.001);
        $this->assertSame(0.0, $this->balanceOf($this->sellerUser));

        $debt = WalletDebt::where('user_id', $this->sellerUser->id)->where('source_type', FreshMarketRefundService::DEBT_SOURCE_REFUND)->sole();
        $this->assertEqualsWithDelta(44.0, (float) $debt->remaining_amount, 0.001);

        $order->refresh();
        $this->assertEqualsWithDelta(4.0, (float) $order->platform_fee, 0.001);
        $this->assertEqualsWithDelta(36.0, (float) $order->seller_earning, 0.001);
        $this->assertSame('partial', $order->refund_status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertBooks();
    }

    public function test_referral_fee_is_clawed_back_only_when_the_first_order_becomes_fully_refunded(): void
    {
        Setting::set('fresh_market.referral_fee_amount', '5', 'float', 'fresh_market');
        $referrer = User::factory()->create(['name' => 'ผู้แนะนำ']);
        Wallet::create(['user_id' => $referrer->id, 'balance' => 0, 'currency' => 'THB', 'status' => 'active']);
        $referral = FreshMarketReferral::create([
            'referrer_user_id' => $referrer->id,
            'referred_user_id' => $this->buyer->id,
            'referral_token' => Str::random(20),
            'status' => 'followed',
            'commission_earned' => 0,
        ]);
        $this->initialMoney = $this->totalMoney();

        $a = $this->makeListing(50);
        $b = $this->makeListing(50);
        $order = $this->complete($this->handOver($this->placeOrder([[$a, 1], [$b, 1]])));
        $this->assertSame(5.0, $this->balanceOf($referrer), 'ออเดอร์แรกสำเร็จ → ผู้แนะนำได้ค่าแนะนำ');

        // คืนบางส่วน → ไม่เรียกค่าแนะนำคืน
        $partial = $this->refundLines($order, [[$this->itemId($order, 0), 1]]);
        $this->assertEqualsWithDelta(0.0, (float) $partial->referral_clawback, 0.001);
        $this->assertSame(5.0, $this->balanceOf($referrer));

        // คืนส่วนที่เหลือจนครบ → เรียกค่าแนะนำคืน
        $rest = $this->refunds->refund($order->fresh(), ['all_remaining' => true, 'reason' => 'คืนทั้งหมด', 'idempotency_key' => 'rest-1'], 'admin', $this->admin);
        $this->assertTrue($rest->is_full);
        $this->assertEqualsWithDelta(5.0, (float) $rest->referral_clawback, 0.001);
        $this->assertSame(0.0, $this->balanceOf($referrer));
        $this->assertEqualsWithDelta(0.0, (float) $referral->fresh()->commission_earned, 0.001);
        $this->assertSame(1, PlatformTransaction::where('sub_type', FreshMarketRefundService::PLATFORM_REFERRAL_CLAWBACK)->count());
        $this->assertSame(1000.0, $this->balanceOf($this->buyer));
        $this->assertBooks();
    }

    public function test_cod_pickup_refund_while_seller_holds_cash_then_gp_charged_on_the_rest(): void
    {
        $a = $this->makeListing(70);
        $b = $this->makeListing(30);
        $order = $this->handOver($this->placeOrder([[$a, 1], [$b, 1]], 'cod')); // ร้านรับเงินสด 100 แล้ว
        Wallet::where('user_id', $this->sellerUser->id)->update(['balance' => 50]);

        $refund = $this->refundLines($order, [[$this->itemId($order, 1), 1]]); // คืน 30 · GP 3

        $this->assertSame(OrderRefund::PHASE_SELLER_CASH, $refund->phase);
        $this->assertSame(1030.0, $this->balanceOf($this->buyer), 'COD: ผู้ซื้อได้เงินคืนเข้ากระเป๋า');
        $this->assertSame(20.0, $this->balanceOf($this->sellerUser), 'ร้านถือเงินสดเต็ม → หักกระเป๋าร้าน 30');
        $this->assertEqualsWithDelta(7.0, (float) $order->fresh()->platform_fee, 0.001);

        $feeBefore = $this->fee();
        $this->complete($order);

        // ปิดออเดอร์: เก็บ GP เฉพาะส่วนที่เหลือ 7
        $this->assertSame(13.0, $this->balanceOf($this->sellerUser));
        $this->assertEqualsWithDelta($feeBefore + 7.0, $this->fee(), 0.001);
    }

    public function test_cod_pickup_completed_with_gp_debt_reduces_the_debt_instead_of_paying_from_fee_wallet(): void
    {
        $a = $this->makeListing(80);
        $b = $this->makeListing(20);
        $order = $this->complete($this->handOver($this->placeOrder([[$a, 1], [$b, 1]], 'cod')));

        $gpDebt = WalletDebt::where('source_type', FreshMarketService::DEBT_SOURCE_GP)->where('source_id', $order->id)->sole();
        $this->assertEqualsWithDelta(10.0, (float) $gpDebt->remaining_amount, 0.001);
        $feeBefore = $this->fee();

        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 1]]); // คืน 80 · GP 8

        $this->assertEqualsWithDelta(2.0, (float) $gpDebt->fresh()->remaining_amount, 0.001, 'หนี้ GP ลดตาม GP ของรายการที่คืน');
        $this->assertEqualsWithDelta($feeBefore, $this->fee(), 0.001, 'แพลตฟอร์มไม่เคยได้ GP ก้อนนี้ → ไม่คืนจากกระเป๋า fee');
        $this->assertSame(1080.0, $this->balanceOf($this->buyer));
        $this->assertEqualsWithDelta(80.0, (float) $refund->seller_debt, 0.001, 'ร้านถือเงินสด (กระเป๋า 0) → หนี้ 80');
    }

    public function test_refunding_every_line_before_handover_cancels_the_order_and_restores_stock(): void
    {
        $listing = $this->makeListing(25);
        $order = $this->placeOrder([[$listing, 2]]);
        $this->assertSame(98, (int) $listing->fresh()->quantity_available);

        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 2]], [], 'seller');

        $order->refresh();
        $this->assertSame(FreshMarketOrder::STATUS_CANCELLED, $order->order_status);
        $this->assertSame('refunded', $order->payment_status);
        $this->assertTrue($refund->is_full);
        $this->assertTrue((bool) data_get($refund->ledger, 'via_cancel'));
        $this->assertEqualsWithDelta(50.0, (float) $refund->total_amount, 0.001);
        $this->assertSame(1000.0, $this->balanceOf($this->buyer));
        $this->assertSame(100, (int) $listing->fresh()->quantity_available);
        $this->assertBooks();
    }

    public function test_unpaid_cod_order_cannot_be_refunded_and_is_not_cancelled_by_a_refund_attempt(): void
    {
        $listing = $this->makeListing(25);
        $order = $this->placeOrder([[$listing, 2]], 'cod');

        try {
            $this->refundLines($order, [[$this->itemId($order, 0), 2]], [], 'seller');
            $this->fail('COD ที่ยังไม่จ่ายต้องคืนเงินไม่ได้');
        } catch (RefundException $e) {
            $this->assertSame('PAYMENT_NOT_COLLECTED', $e->errorCode());
        }

        $this->assertSame(FreshMarketOrder::STATUS_PENDING, $order->fresh()->order_status);
        $this->assertSame(0, OrderRefund::count());
    }

    public function test_seller_of_another_shop_and_seller_after_release_are_refused(): void
    {
        $listing = $this->makeListing(50);
        $order = $this->handOver($this->placeOrder([[$listing, 2]]));
        $stranger = User::factory()->create();

        try {
            $this->refundLines($order, [[$this->itemId($order, 0), 1]], [], 'seller', $stranger);
            $this->fail('ร้านอื่นต้องคืนเงินไม่ได้');
        } catch (RefundException $e) {
            $this->assertSame('FORBIDDEN', $e->errorCode());
            $this->assertSame(403, $e->httpStatus());
        }

        // ร้านเจ้าของ: ก่อนปล่อยเงินคืนเองได้
        $this->refundLines($order, [[$this->itemId($order, 0), 1]], [], 'seller');

        // ปล่อยเงินแล้ว (ค่าเริ่มต้น หน้าต่าง 0 ชม.) → ต้องให้แอดมินอนุมัติ · คืนค่าส่งได้เฉพาะแอดมิน
        $this->complete($order);
        foreach ([[[], 'SELLER_NEEDS_APPROVAL'], [['refund_delivery' => true], 'FORBIDDEN']] as [$extra, $code]) {
            try {
                $this->refundLines($order, [[$this->itemId($order, 0), 1]], $extra, 'seller');
                $this->fail('ต้องปฏิเสธ '.$code);
            } catch (RefundException $e) {
                $this->assertSame($code, $e->errorCode());
            }
        }

        // ตั้งหน้าต่าง 24 ชม. → ร้านคืนเองได้หลังปล่อยเงิน
        Setting::set('refunds.seller_direct_window_hours', '24', 'integer', 'refunds');
        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 1]], [], 'seller');
        $this->assertSame(OrderRefund::PHASE_AFTER_RELEASE, $refund->phase);
    }
}

/**
 * ตัวช่วยเปิดแคชแบ็คในเทสต์ (ค่าตั้งตลาดสดถูก cache)
 */
final class FreshMarketSettingCashback
{
    public static function enable(): void
    {
        \App\Models\FreshMarketSetting::query()->update(['cashback_enabled' => true]);
        \App\Models\FreshMarketSetting::clearCache();
    }

    public function test_gp_shares_are_clawed_back_in_proportion_when_lines_are_refunded(): void
    {
        $ceo = User::factory()->create();
        foreach ([
            GpSplitService::KEY_ENABLED => ['1', 'boolean'],
            GpSplitService::KEY_PLATFORM_PERCENT => ['20', 'float'],
            GpSplitService::KEY_CEO_PERCENT => ['10', 'float'],
            GpSplitService::KEY_KEYMEN_PERCENT => ['20', 'float'],
            GpSplitService::KEY_MANAGEMENT_PERCENT => ['50', 'float'],
            GpSplitService::KEY_CEO_USER_ID => [(string) $ceo->id, 'string'],
            GpSplitService::KEY_KEYMEN_USER_IDS => ['[]', 'json'],
            GpSplitService::KEY_MANAGEMENT_LEVELS => [json_encode(GpSplitService::defaultLevels()), 'json'],
            GpSplitService::KEY_FRESH_MARKET_SINCE => [now()->subMinute()->toDateTimeString(), 'string'],
        ] as $key => [$value, $type]) {
            Setting::set($key, $value, $type, 'gp_split');
        }

        $listing = $this->makeListing(50);
        $order = $this->complete($this->handOver($this->placeOrder([[$listing, 4]])));
        $this->assertSame(2.0, $this->balanceOf($ceo), 'GP 20 → CEO 10%');
        $this->assertBooks();

        $refund = $this->refundLines($order, [[$this->itemId($order, 0), 1]]);
        $this->assertSame(1.5, $this->balanceOf($ceo), 'คืน 1 ใน 4 → เรียกคืน 1 ใน 4');
        $this->assertGreaterThanOrEqual(0.5, (float) $refund->share_clawback);
        $this->assertBooks();

        $this->refundLines($order, [[$this->itemId($order, 0), 3]]);
        $this->assertSame(0.0, $this->balanceOf($ceo));
        $this->assertBooks();
    }

    public function test_admin_goodwill_is_paid_by_the_platform_and_returns_when_the_order_is_cancelled(): void
    {
        $listing = $this->makeListing(50);
        $order = $this->placeOrder([[$listing, 2]]);
        $feeBefore = $this->fee();

        $refund = $this->refundLines($order, [], ['extra_amount' => 20]);
        $this->assertSame(OrderRefund::PAYER_PLATFORM, $refund->extra_funded_by);
        $this->assertEqualsWithDelta($feeBefore - 20, $this->fee(), 0.001);

        $this->market->cancelOrder($order->fresh(), 'ของหมด', 'admin', $this->admin);
        $this->assertEqualsWithDelta($feeBefore, $this->fee(), 0.001);
        $this->assertSame(1000.0, $this->balanceOf($this->buyer));
        $this->assertBooks();
    }

    public function test_shop_refund_debt_is_taken_from_the_next_sale(): void
    {
        $listing = $this->makeListing(50);
        $first = $this->complete($this->handOver($this->placeOrder([[$listing, 2]])));
        Wallet::where('user_id', $this->sellerUser->id)->update(['balance' => 0]);
        $this->initialMoney = $this->totalMoney();

        $this->refundLines($first, [[$this->itemId($first, 0), 1]], ['restock' => true]);
        $debt = WalletDebt::where('user_id', $this->sellerUser->id)->where('status', WalletDebt::STATUS_ACTIVE);
        $this->assertEqualsWithDelta(45.0, (float) $debt->sum('remaining_amount'), 0.001);
        $this->assertSame(99, (int) $listing->fresh()->quantity_available, 'เลือกคืนสต็อก 1 ชิ้น');

        $this->complete($this->handOver($this->placeOrder([[$listing, 2]])));
        $this->assertSame(45.0, $this->balanceOf($this->sellerUser), 'ยอดขาย 90 หักหนี้ 45');
        $this->assertSame(0, $debt->count());
        $this->assertBooks();
    }
}
