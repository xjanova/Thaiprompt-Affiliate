<?php

namespace Tests\Feature\Mlm;

use App\Models\EarningsLedger;
use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmPoolBonusPeriod;
use App\Models\MlmPoolBonusShare;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\GpSplitService;
use App\Services\MlmCalculationService;
use App\Services\MlmCommissionClawbackService;
use App\Services\MlmPoolBonusService;
use App\Services\OrderDistributionService;
use App\Services\Pricing\PricingEngine;
use App\Services\RankTeamVolumeService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ระบบ MLM (ค่าแนะนำ / คอมสายงาน / ยศ / Pool Bonus) ภายใต้กติกาช่องทางขาย 2026-12-19
 *
 * เจ้าของกำชับ: "อย่าลืมระบบ ยศ แรงค์ โบนัส ในการปันผล ระวังให้ดี"
 * - ออนไลน์: ราคา = ราคาร้าน × (1 + GP%) · GP = ส่วนที่บวกเพิ่ม · ร้านได้ราคาร้านเต็ม (ลบค่าแนะนำที่ร้านออก)
 * - รับที่ร้าน: ราคาร้าน GP 0
 * - ออเดอร์เก่า (gp_mode = null) แบ่งเงินแบบ inclusive เหมือนเดิมทุกบาท
 * - คอมทุกชนิดจ่ายไม่เกินเงินที่ออเดอร์เก็บเข้ากอง mlm_pool จริง
 * - ฐานยอดขายของ MLM (ค่าแนะนำแบบ %, Pool Bonus) ไม่รวม VAT ผู้ซื้อ · ยศนับจาก PV ไม่ใช่ยอดเงิน
 *
 * ร้าน GP 10% · สินค้าราคาร้าน 1,000 → ออนไลน์ 1,100 (GP 100) · VAT ผู้ซื้อ 7% ของ 1,100 = 77
 * สายงาน: U4 → U3 → U2 → U1 → S (ผู้แนะนำ) → buyer · unilevel 5/3/2/1/1 (12%) · 1 PV = 1 บาท · เพดาน 50%
 */
class ChannelPricingMlmTest extends MoneyTestCase
{
    protected MlmPlan $plan;

    /** @var array<string, MlmMember> */
    protected array $m = [];

    protected User $buyer;

    protected User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->settings([
            'mlm_enabled' => ['1', 'boolean'],
            'unilevel_enabled' => ['1', 'boolean'],
            'unilevel_levels' => [json_encode([
                ['level' => 1, 'percentage' => 5], ['level' => 2, 'percentage' => 3], ['level' => 3, 'percentage' => 2],
                ['level' => 4, 'percentage' => 1], ['level' => 5, 'percentage' => 1],
            ]), 'json'],
            'unilevel_max_depth' => ['10', 'integer'],
            'commission_per_pv' => ['1', 'decimal'],
            'max_commission_percentage' => ['50.00', 'decimal'],
            'rollup_enabled' => ['0', 'boolean'],
            'volume_retention_enabled' => ['0', 'boolean'],
            'binary_enabled' => ['0', 'boolean'],
            'genealogy_enabled' => ['1', 'boolean'],
            'direct_referral_bonus_enabled' => ['0', 'boolean'],
            'direct_referral_bonus_type' => ['percentage', 'string'],
            'direct_referral_bonus_percentage' => ['5', 'decimal'],
            'direct_referral_bonus_min_order' => ['0', 'decimal'],
            'direct_referral_bonus_max_per_order' => [null, 'decimal'],
            'direct_referral_bonus_first_order_only' => ['0', 'boolean'],
        ]);
        DB::table('mlm_global_settings')->where('key', 'unilevel_max_commission_per_level')->delete();
        Cache::flush();

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);

        $prev = null;
        foreach (['U4', 'U3', 'U2', 'U1', 'S', 'buyer'] as $tag) {
            $user = $this->makeUser('สมาชิก '.$tag);
            $this->m[$tag] = MlmMember::create([
                'user_id' => $user->id,
                'mlm_plan_id' => $this->plan->id,
                'member_code' => 'CP-'.$tag.'-'.Str::random(4),
                'original_sponsor_id' => $prev?->id,
                'unilevel_sponsor_id' => $prev?->id,
                'status' => 'active',
                'is_qualified' => true,
                'joined_at' => now()->subMonth(),
            ]);
            $prev = $this->m[$tag];
        }
        $this->buyer = User::find($this->m['buyer']->user_id);
        $this->seller = $this->makeSeller(10, false);
    }

    /** ตั้งค่า MLM ตรงๆ ใน DB แล้วล้าง cache */
    protected function settings(array $map): void
    {
        foreach ($map as $key => [$value, $type]) {
            DB::table('mlm_global_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'type' => $type]);
        }
        Cache::flush();
    }

    /** สินค้าราคาร้าน $storePrice พร้อม PV ต่อชิ้น — price (ราคาออนไลน์) = ราคาร้าน + GP ตามที่ OnlinePriceSync ตั้ง */
    protected function product(float $storePrice, float $pv): Product
    {
        $product = $this->makeProduct($this->seller, $storePrice);
        $product->forceFill(['store_price' => $storePrice, 'pv_value' => $pv])->save();
        $product = $product->fresh();
        $product->forceFill(['price' => app(PricingEngine::class)->onlinePriceForProduct($product)])->save();

        return $product->fresh();
    }

    /**
     * ออเดอร์ที่ชำระแล้วแบบที่ checkout ใหม่สร้าง: บรรทัดจาก PricingEngine::itemSnapshot (gp_mode = markup)
     * + VAT ผู้ซื้อบวกบนยอดสินค้า (ตลาดไทยพร้อมไม่มี — ที่นี่เป็นสินค้าทั่วไป)
     */
    protected function channelOrder(Product $product, int $qty, string $channel): Order
    {
        $engine = app(PricingEngine::class);
        $unit = $engine->productUnitPrice($product, $channel);
        $snap = $engine->itemSnapshot($product, $qty, $unit, $channel);
        $vat = $engine->buyerVat($snap['total']);

        $order = Order::create([
            'user_id' => $this->buyer->id,
            'status' => 'paid',
            'payment_method' => 'promptpay',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'delivery_method' => $channel === PricingEngine::CHANNEL_PICKUP ? Order::DELIVERY_PICKUP : Order::DELIVERY_PARCEL,
            'subtotal' => $snap['total'],
            'shipping_fee' => 0,
            'tax_amount' => $vat,
            'vat_percentage' => $engine->buyerVatRate(),
            'total_amount' => round($snap['total'] + $vat, 2),
        ]);

        OrderItem::create(array_merge($snap, [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'seller_id' => $product->seller_id,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'status' => 'pending',
        ]));

        return $order->fresh();
    }

    protected function distribute(Order $order): array
    {
        return app(OrderDistributionService::class)->processOrderDistribution($order->fresh());
    }

    protected function commissions(Order $order)
    {
        return MlmCommission::where('source_type', Order::class)->where('source_id', $order->id)->get();
    }

    protected function liveCommissionTotal(Order $order): float
    {
        return round((float) $this->commissions($order)->whereNotIn('status', ['cancelled', 'rejected'])->sum('commission_amount'), 2);
    }

    protected function sellerLedger(Order $order): EarningsLedger
    {
        return EarningsLedger::where('source_type', 'Order')->where('source_id', $order->id)
            ->where('user_id', $this->seller->id)->firstOrFail();
    }

    /** อนุมัติ + จ่ายคอมทั้งหมดของออเดอร์ แล้วคืนยอดที่จ่ายจริง */
    protected function approveAndPayAll(Order $order): float
    {
        MlmCommission::where('source_type', Order::class)->where('source_id', $order->id)
            ->where('status', 'pending')->get()->each->approve();
        (new MlmCalculationService)->payApprovedCommissions();

        return round((float) MlmCommission::where('source_type', Order::class)->where('source_id', $order->id)
            ->where('status', 'paid')->sum('commission_amount'), 2);
    }

    // ------------------------------------------------------------------ ออนไลน์ (GP บวกเพิ่ม)

    public function test_markup_online_order_pool_comes_from_store_price_and_gp_is_the_markup(): void
    {
        $order = $this->channelOrder($this->product(1000, 200), 1, PricingEngine::CHANNEL_ONLINE);
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->assertSame(PricingEngine::GP_MODE_MARKUP, $item->gp_mode);
        $this->assertEqualsWithDelta(1100.00, (float) $item->total, 0.001, 'ราคาออนไลน์ = 1,000 × 1.10');
        $this->assertEqualsWithDelta(1177.00, (float) $order->total_amount, 0.001);

        $this->distribute($order);

        $order->refresh();
        // GP = ส่วนที่บวกเพิ่ม 100 (ไม่ใช่ 10% ของ 1,100 = 110) · ค่าแนะนำ = 200 PV × 1 บาท
        $this->assertEqualsWithDelta(100.00, $this->platformBalance('fee'), 0.001);
        $this->assertEqualsWithDelta(77.00, $this->platformBalance('vat'), 0.001);
        $this->assertEqualsWithDelta(200.00, $this->platformBalance('mlm_pool'), 0.001);
        $this->assertEqualsWithDelta(200.00, (float) $order->mlm_commission_total, 0.001);
        $this->assertEqualsWithDelta(200.00, (float) $order->mlm_pv_total, 0.001);
        // ร้านได้ราคาร้านเต็ม 1,000 ลบค่าแนะนำที่ร้านออก 200
        $this->assertEqualsWithDelta(800.00, (float) $this->sellerLedger($order)->net_amount, 0.001);

        // คอมสายงานจาก PV (ไม่ขึ้นกับ GP/VAT) = 200 × 12% และไม่เกินกองของออเดอร์
        $this->assertEqualsWithDelta(24.00, $this->liveCommissionTotal($order), 0.001);
        $this->assertEqualsWithDelta(24.00, $this->approveAndPayAll($order), 0.001);
        $this->assertEqualsWithDelta(176.00, $this->platformBalance('mlm_pool'), 0.001);

        // GP ที่นำไปแบ่ง (ปันผล GP) = GP ที่เก็บจริง 100
        $this->assertEqualsWithDelta(100.00, app(GpSplitService::class)->collectedGp((int) $order->id), 0.001);
    }

    public function test_markup_order_with_heavy_pv_is_capped_and_never_pays_more_than_collected(): void
    {
        $this->settings(['direct_referral_bonus_enabled' => ['1', 'boolean']]);
        $order = $this->channelOrder($this->product(1000, 1000), 1, PricingEngine::CHANNEL_ONLINE);

        $this->distribute($order);

        $order->refresh();
        // กอง = min(1,000 PV, 50% ของ 1,100 = 550, 1,100 − GP 100 = 1,000) = 550
        $this->assertEqualsWithDelta(550.00, (float) $order->mlm_commission_total, 0.001);
        $this->assertEqualsWithDelta(550.00, $this->platformBalance('mlm_pool'), 0.001);
        $this->assertEqualsWithDelta(100.00, $this->platformBalance('fee'), 0.001);
        $this->assertEqualsWithDelta(450.00, (float) $this->sellerLedger($order)->net_amount, 0.001);

        // budget = min(1,000 × 50%, 550) = 500 → unilevel 120 + ค่าแนะนำ 5% ของ 1,100 (ไม่รวม VAT) = 55
        $this->assertEqualsWithDelta(55.00, (float) $this->commissions($order)->firstWhere('type', 'direct_referral')->commission_amount, 0.001);
        $total = $this->liveCommissionTotal($order);
        $this->assertEqualsWithDelta(175.00, $total, 0.001);
        $this->assertLessThanOrEqual(550.00, $total);

        $paid = $this->approveAndPayAll($order);
        $this->assertEqualsWithDelta($total, $paid, 0.001);
        $this->assertGreaterThanOrEqual(0.0, $this->platformBalance('mlm_pool'));
        $this->assertSame(0, MlmCommission::where('status', 'approved')->count(), 'จ่ายครบ ไม่มีแถวค้าง');
    }

    // ------------------------------------------------------------------ รับที่ร้าน (GP 0)

    public function test_pickup_order_has_no_gp_and_pool_never_exceeds_store_price(): void
    {
        $this->settings(['direct_referral_bonus_enabled' => ['1', 'boolean']]);
        $order = $this->channelOrder($this->product(1000, 1000), 1, PricingEngine::CHANNEL_PICKUP);
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->assertEqualsWithDelta(1000.00, (float) $item->total, 0.001, 'รับที่ร้าน = ราคาร้าน');
        $this->assertEqualsWithDelta(0.0, (float) $item->commission_rate, 0.001);

        $this->distribute($order);

        $order->refresh();
        // ไม่มี GP เข้า fee เลย → ปันผล GP ไม่มีอะไรให้แบ่ง
        $this->assertEqualsWithDelta(0.0, $this->platformBalance('fee'), 0.001);
        $this->assertEqualsWithDelta(0.0, app(GpSplitService::class)->collectedGp((int) $order->id), 0.001);
        // กอง = min(1,000, 50% ของ 1,000) = 500 · ร้านได้ 500 ไม่ติดลบ
        $this->assertEqualsWithDelta(500.00, $this->platformBalance('mlm_pool'), 0.001);
        $this->assertEqualsWithDelta(500.00, (float) $this->sellerLedger($order)->net_amount, 0.001);

        // unilevel 120 + ค่าแนะนำ 5% ของ 1,000 = 50 → 170 ≤ กอง 500
        $total = $this->liveCommissionTotal($order);
        $this->assertEqualsWithDelta(170.00, $total, 0.001);
        $this->assertEqualsWithDelta($total, $this->approveAndPayAll($order), 0.001);
        $this->assertEqualsWithDelta(330.00, $this->platformBalance('mlm_pool'), 0.001);
    }

    // ------------------------------------------------------------------ ออเดอร์เก่า

    public function test_legacy_inclusive_order_splits_exactly_as_before(): void
    {
        // บรรทัดเก่า: gp_mode = null, pv_per_unit = null, ไม่มี VAT ผู้ซื้อ — GP 10% ของ 1,100 แบบเดิม
        $product = $this->makeProduct($this->seller, 1100);
        $product->forceFill(['pv_value' => 200])->save();
        $order = $this->makePaidOrder($this->buyer, [[$product->fresh(), 1]]);
        $this->assertNull(OrderItem::where('order_id', $order->id)->value('gp_mode'));

        $this->distribute($order);

        $this->assertEqualsWithDelta(110.00, $this->platformBalance('fee'), 0.001);
        $this->assertEqualsWithDelta(200.00, $this->platformBalance('mlm_pool'), 0.001);
        $this->assertEqualsWithDelta(790.00, (float) $this->sellerLedger($order)->net_amount, 0.001);
        $this->assertEqualsWithDelta(24.00, $this->liveCommissionTotal($order), 0.001);
        // ปันผล GP ของออเดอร์เก่าแบ่งจาก GP แบบเดิม 110
        $this->assertEqualsWithDelta(110.00, app(GpSplitService::class)->collectedGp((int) $order->id), 0.001);
    }

    // ------------------------------------------------------------------ ฐานยอดขายไม่รวม VAT

    public function test_percentage_referral_base_and_minimum_exclude_buyer_vat(): void
    {
        $this->settings([
            'direct_referral_bonus_enabled' => ['1', 'boolean'],
            // ยอดที่ผู้ซื้อจ่ายรวม VAT = 1,177 แต่ยอดขายจริง 1,100 → ไม่ถึงขั้นต่ำ
            'direct_referral_bonus_min_order' => ['1150', 'decimal'],
        ]);
        $order = $this->channelOrder($this->product(1000, 200), 1, PricingEngine::CHANNEL_ONLINE);
        $this->assertEqualsWithDelta(1100.00, $order->mlmSalesAmount(), 0.001);

        $this->distribute($order);

        $this->assertNull($this->commissions($order)->firstWhere('type', 'direct_referral'), 'VAT ห้ามช่วยให้ถึงยอดขั้นต่ำ');
        $this->assertEqualsWithDelta(24.00, $this->liveCommissionTotal($order), 0.001);
    }

    public function test_pool_bonus_period_sales_exclude_buyer_vat_and_refund_reverses_the_same_base(): void
    {
        $paidAt = now()->startOfWeek()->addDay()->setTime(12, 0);
        // ออเดอร์ใหม่: สินค้า 1,100 + VAT 77 · ออเดอร์เก่า: 1,000 ไม่มี VAT
        $online = Order::create([
            'user_id' => $this->buyer->id, 'status' => 'paid', 'payment_method' => 'promptpay', 'payment_status' => 'paid',
            'paid_at' => $paidAt, 'subtotal' => 1100, 'shipping_fee' => 0, 'tax_amount' => 77, 'total_amount' => 1177,
        ]);
        Order::create([
            'user_id' => $this->buyer->id, 'status' => 'paid', 'payment_method' => 'promptpay', 'payment_status' => 'paid',
            'paid_at' => $paidAt, 'subtotal' => 1000, 'shipping_fee' => 0, 'total_amount' => 1000,
        ]);

        $period = MlmPoolBonusPeriod::create([
            'period_type' => 'weekly',
            'period_start' => now()->startOfWeek(),
            'period_end' => now()->endOfWeek(),
            'pool_percentage' => 5,
            'status' => 'pending',
        ]);

        $sales = (new MlmPoolBonusService)->calculatePeriodSales($period);
        $this->assertEqualsWithDelta(2100.00, $sales['total_sales'], 0.001, 'VAT 77 ต้องไม่ถูกนับเป็นยอดขายของกองปันผล');

        // รอบคำนวณแล้ว (กอง 5% × 2,100 = 105) → คืนเงินออเดอร์ออนไลน์ตัดตามสัดส่วน 1,100 / 2,100
        $period->update(['total_sales' => 2100, 'pool_amount' => 105, 'calculated_at' => now()]);
        $share = MlmPoolBonusShare::create([
            'pool_period_id' => $period->id, 'mlm_member_id' => $this->m['S']->id, 'user_id' => $this->m['S']->user_id,
            'shares' => 1, 'share_amount' => 105, 'total_amount' => 105, 'personal_pv' => 0, 'team_pv' => 0, 'status' => 'pending',
        ]);

        (new MlmCommissionClawbackService)->clawbackOrderCommissions($online->fresh());

        // ตัด 105 × 1,100 / 2,100 = 55 → เหลือ 50 (ถ้านับ VAT จะตัด 105 × 1,177 / 2,100 = 58.85)
        $this->assertEqualsWithDelta(50.00, (float) $share->fresh()->total_amount, 0.001);
    }

    // ------------------------------------------------------------------ ยศ

    public function test_rank_team_volume_counts_pv_not_gp_or_vat(): void
    {
        $order = $this->channelOrder($this->product(1000, 200), 1, PricingEngine::CHANNEL_ONLINE);

        $this->distribute($order);

        // ยอดทีมของผู้แนะนำ = PV ของลูกทีม 200 — ไม่ใช่ 1,100 (รวม GP) หรือ 1,177 (รวม VAT)
        $this->assertEqualsWithDelta(200.00, app(RankTeamVolumeService::class)->teamPv($this->m['S']->fresh()), 0.001);
        $this->assertEqualsWithDelta(200.00, app(RankTeamVolumeService::class)->teamPv($this->m['U4']->fresh()), 0.001);
    }
}
