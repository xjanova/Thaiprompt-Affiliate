<?php

namespace Tests\Unit\Pricing;

use App\Services\Pricing\PricingEngine;
use App\Services\Pricing\StrategyAdvisor;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * ที่ปรึกษากลยุทธ์ราคา 3 แบบ (เจาะตลาด / สมดุล / พรีเมียม)
 *
 * ไม่ใช้ DB: ฉีดค่าตั้งผ่าน closure — ตัวเลขทุกตัวมาจาก PricingEngine ชุดเดียวกับตอนตัดเงินจริง
 *
 * กติกาเจ้าของ 2026-12-19: ราคาในแผน = ราคาร้าน · ราคาออนไลน์ = ราคาร้าน × 1.15 (GP บวกเพิ่ม ไม่หักจากร้าน)
 * ตัวอย่างหลัก: ต้นทุน 100, GP 15%, ไม่จด VAT, ปิดระบบแนะนำ, เป้ากำไร 20% (กำไร % = กำไร ÷ ราคาร้าน)
 *  - ราคาคุ้มทุน = 100 (ร้านได้ราคาร้านเต็ม GP ไม่กินกำไร)
 *  - เจาะตลาด (กำไร 10%) = 100 ÷ 0.90 = 111.12 → ปัดเลขสวย 119 (ออนไลน์ 136.85)
 *  - สมดุล (กำไร 20%) = 100 ÷ 0.80 = 125 → 129 (ออนไลน์ 148.35)
 *  - พรีเมียม (กำไร 30%) = 100 ÷ 0.70 = 142.86 → 149 (ออนไลน์ 171.35)
 */
class StrategyAdvisorTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $settings
     */
    private function advisor(array $settings = []): StrategyAdvisor
    {
        $engine = new PricingEngine(
            fn (string $key, mixed $default) => array_key_exists($key, $settings) ? $settings[$key] : $default,
            fn () => 999,
        );

        return new StrategyAdvisor($engine);
    }

    /**
     * @return array<string, mixed>
     */
    private function baseInput(array $overrides = []): array
    {
        return array_merge([
            'cost' => 100,
            'target_margin_percent' => 20,
            'gp_rate' => 15,
            'mlm_enabled' => false,
            'vat_registered' => false,
            'delivery' => 'none',
        ], $overrides);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function byKey(array $plan): array
    {
        $out = [];
        foreach ($plan['strategies'] as $strategy) {
            $out[$strategy['key']] = $strategy;
        }

        return $out;
    }

    private function hasWarning(array $plan, string $code): bool
    {
        return in_array($code, array_column($plan['warnings'], 'code'), true);
    }

    public function test_three_strategies_with_charm_prices_and_target_margins(): void
    {
        $plan = $this->advisor()->plan($this->baseInput());
        $s = $this->byKey($plan);

        $this->assertSame(['penetration', 'balanced', 'premium'], array_column($plan['strategies'], 'key'));
        $this->assertSame(119.0, $s['penetration']['price']);
        $this->assertSame(129.0, $s['balanced']['price']);
        $this->assertSame(149.0, $s['premium']['price']);

        // ราคาออนไลน์ = ราคาร้าน + GP 15%
        $this->assertSame(136.85, $s['penetration']['online_price']);
        $this->assertSame(148.35, $s['balanced']['online_price']);
        $this->assertSame(171.35, $s['premium']['online_price']);

        $this->assertSame(125.0, $plan['min_price_for_target']);
        $this->assertSame(100.0, $plan['breakeven_price']);

        $this->assertGreaterThanOrEqual(10.0, $s['penetration']['margin_percent']);
        $this->assertGreaterThanOrEqual(20.0, $s['balanced']['margin_percent']);
        $this->assertGreaterThanOrEqual(30.0, $s['premium']['margin_percent']);

        // ทุกกลยุทธ์มีการแบ่งเงินครบ: breakdown คิดที่ราคาออนไลน์แบบ GP บวกเพิ่ม และร้านได้ราคาร้านเต็ม
        foreach ($s as $strategy) {
            $this->assertIsArray($strategy['breakdown']);
            $this->assertSame($strategy['online_price'], $strategy['breakdown']['unit_price']);
            $this->assertSame($strategy['price'], $strategy['seller_net_per_unit'], 'GP บวกบนราคาลูกค้า ร้านได้ราคาร้านเต็ม');
            $this->assertSame($strategy['profit_per_unit'], $strategy['breakdown']['profit']);
            $this->assertSame(0, $strategy['breakeven_units'], 'ไม่มีค่าใช้จ่ายคงที่ = ขายชิ้นแรกก็มีกำไร');
        }

        $this->assertSame(29.0, $s['balanced']['profit_per_unit']);
        $this->assertSame(22.48, $s['balanced']['margin_percent'], '29 ÷ 129');
        $this->assertSame('balanced', $plan['recommended']);
    }

    public function test_each_strategy_shows_every_sales_channel(): void
    {
        $plan = $this->advisor()->plan($this->baseInput(['shop_vat_registered' => true]));
        $channels = array_column($this->byKey($plan)['balanced']['channels'], null, 'channel');

        $this->assertSame(['online', 'pickup', 'pos'], array_keys($channels));

        // ออนไลน์ (ร้านจด VAT): ป้ายราคา 148.35 + VAT 7% = 158.73 ไม่บวกเพิ่มตอนชำระ · ร้านได้ 129
        $this->assertSame(158.73, $channels['online']['unit_price']);
        $this->assertSame(0.0, $channels['online']['buyer_vat']);
        $this->assertSame(10.38, $channels['online']['vat_included']);
        $this->assertSame(158.73, $channels['online']['customer_pays']);
        $this->assertSame(19.35, $channels['online']['gp_amount']);
        $this->assertSame(129.0, $channels['online']['seller_net']);

        // รับที่ร้าน: ราคาร้าน + VAT · ไม่มี GP
        $this->assertSame(138.03, $channels['pickup']['unit_price']);
        $this->assertSame(138.03, $channels['pickup']['customer_pays']);
        $this->assertSame(0.0, $channels['pickup']['gp_amount']);
        $this->assertSame(129.0, $channels['pickup']['seller_net']);

        // POS: ลูกค้าจ่ายราคาร้าน ไม่บวก VAT · หัก 7/107 จากเงินร้าน
        $this->assertSame(129.0, $channels['pos']['customer_pays']);
        $this->assertSame(8.44, $channels['pos']['vat_withheld']);
        $this->assertSame(120.56, $channels['pos']['seller_net']);
        $this->assertSame(20.56, $channels['pos']['profit']);
    }

    public function test_breakeven_units_cover_fixed_monthly_cost(): void
    {
        $plan = $this->advisor()->plan($this->baseInput(['fixed_monthly_cost' => 1000, 'monthly_volume' => 100]));
        $s = $this->byKey($plan);

        $this->assertSame(35, $s['balanced']['breakeven_units'], '1000 ÷ 29 = 34.48 → 35 ชิ้น');
        $this->assertSame(130, $s['penetration']['monthly']['volume']);
        $this->assertSame(100, $s['balanced']['monthly']['volume']);
        $this->assertSame(70, $s['premium']['monthly']['volume']);
        $this->assertSame(round(29.0 * 100 - 1000, 2), $s['balanced']['monthly']['profit']);
    }

    public function test_competitor_above_our_cost_gives_undercut_penetration(): void
    {
        // คู่แข่งขายออนไลน์ 250 = ราคาร้านเทียบเท่า 217.39 (ถอด GP 15%)
        $plan = $this->advisor()->plan($this->baseInput(['competitor_price' => 250]));
        $s = $this->byKey($plan);

        $this->assertSame(199.0, $s['penetration']['price']);
        $this->assertSame(228.85, $s['penetration']['online_price']);
        $this->assertSame(-8.46, $s['penetration']['vs_competitor_percent'], 'เทียบราคาออนไลน์กับราคาคู่แข่ง');
        $this->assertSame(209.0, $s['balanced']['price']);
        $this->assertLessThan(0, $s['balanced']['vs_competitor_percent']);
        $this->assertSame(259.0, $s['premium']['price']);
        $this->assertLessThan($s['balanced']['price'], $s['penetration']['price']);
        $this->assertLessThan($s['premium']['price'], $s['balanced']['price']);
    }

    public function test_competitor_below_breakeven_warns_and_recommends_premium(): void
    {
        // คู่แข่งออนไลน์ 110 < ราคาออนไลน์ที่คุ้มทุน 115 (ราคาร้าน 100 + GP)
        $plan = $this->advisor()->plan($this->baseInput(['competitor_price' => 110]));

        $this->assertTrue($this->hasWarning($plan, 'COMPETITOR_BELOW_BREAKEVEN'));
        $this->assertSame('premium', $plan['recommended']);

        // ราคาเจาะตลาดต้องไม่ต่ำกว่าราคาที่ยังมีกำไรขั้นต่ำ แม้คู่แข่งจะถูกกว่า
        $s = $this->byKey($plan);
        $this->assertGreaterThan(0, $s['penetration']['profit_per_unit']);
    }

    public function test_rider_delivery_free_threshold(): void
    {
        $plan = $this->advisor()->plan($this->baseInput(['delivery' => 'rider']));

        // ค่าเริ่มต้น (2026-12-20) 10 บาท (1 กม.แรก) + 10 บาท/กม. × (3 − 1) = 30 บาท
        $this->assertSame(30.0, $plan['delivery']['estimated_fee']);
        // 2 × 30 ÷ 22.48% ≈ 266.9 (ราคาร้าน) × 1.15 ≈ 306.9 (ยอดบิลออนไลน์) → ปัดขึ้นทีละ 50 = 350
        $this->assertSame(350.0, $plan['delivery']['free_delivery_threshold']);
        // 350 ÷ 148.35 (ราคาออนไลน์ต่อชิ้น) = 2.36 → 3 ชิ้น
        $this->assertSame(3, $plan['delivery']['units_for_free_delivery']);

        $joined = implode("\n", $plan['recommendations']);
        $this->assertStringContainsString('ส่งฟรีเมื่อซื้อครบ 350', $joined);
    }

    public function test_rider_fee_follows_settings(): void
    {
        $plan = $this->advisor(['rider.base_fee' => '25', 'rider.per_km_fee' => '8', 'rider.free_km' => '1', 'rider.min_fee' => '25'])
            ->plan($this->baseInput(['delivery' => 'rider', 'avg_distance_km' => 4]));

        $this->assertSame(49.0, $plan['delivery']['estimated_fee'], '25 + 8 × (4 − 1)');
    }

    public function test_parcel_uses_given_fee(): void
    {
        $plan = $this->advisor()->plan($this->baseInput(['delivery' => 'parcel', 'delivery_fee' => 60]));

        $this->assertSame('parcel', $plan['delivery']['mode']);
        $this->assertSame(60.0, $plan['delivery']['estimated_fee']);
        $this->assertNotNull($plan['delivery']['free_delivery_threshold']);
    }

    public function test_high_gp_does_not_eat_seller_margin(): void
    {
        // GP 60% บวกบนราคาลูกค้าทั้งหมด → กำไรร้านไม่ลด เป้า 20% ทำได้ปกติ แต่ราคาออนไลน์สูงขึ้น
        $plan = $this->advisor()->plan($this->baseInput(['gp_rate' => 60]));
        $s = $this->byKey($plan);

        $this->assertFalse($this->hasWarning($plan, 'TARGET_MARGIN_UNREACHABLE'));
        $this->assertSame(129.0, $s['balanced']['price']);
        $this->assertSame(206.4, $s['balanced']['online_price']);
        $this->assertSame(29.0, $s['balanced']['profit_per_unit']);
    }

    public function test_unreachable_target_is_capped_with_warning(): void
    {
        // ค่าธรรมเนียมรับชำระ 50% ของยอดออนไลน์ (= 57.5% ของราคาร้าน) → กำไรสูงสุดราว 42.5%
        $plan = $this->advisor()->plan($this->baseInput(['payment_fee_rate' => 50, 'target_margin_percent' => 50]));

        $this->assertTrue($this->hasWarning($plan, 'TARGET_MARGIN_UNREACHABLE'));
        $this->assertLessThan(43.0, $plan['max_margin_percent']);
        $this->assertGreaterThan(42.0, $plan['max_margin_percent']);
        foreach ($plan['strategies'] as $strategy) {
            $this->assertNotNull($strategy['price']);
            $this->assertGreaterThan(0, $strategy['profit_per_unit']);
        }
    }

    public function test_no_profitable_price_when_fees_exceed_revenue(): void
    {
        $plan = $this->advisor()->plan($this->baseInput(['payment_fee_rate' => 95]));

        $this->assertTrue($this->hasWarning($plan, 'NO_PROFITABLE_PRICE'));
        foreach ($plan['strategies'] as $strategy) {
            $this->assertNull($strategy['price']);
            $this->assertNull($strategy['online_price']);
        }
    }

    public function test_referral_pv_is_deducted_in_every_strategy(): void
    {
        $plan = $this->advisor()->plan($this->baseInput(['mlm_enabled' => true, 'pv' => 10, 'commission_per_pv' => 1]));

        foreach ($plan['strategies'] as $strategy) {
            $this->assertSame(10.0, $strategy['breakdown']['referral_pool_amount']);
            $this->assertGreaterThanOrEqual($strategy['target_margin_percent'], $strategy['margin_percent']);
        }
        $this->assertSame(110.0, $plan['breakeven_price'], 'ต้นทุน 100 + ค่าแนะนำ 10');
    }

    public function test_bundle_offer_keeps_minimum_margin(): void
    {
        $plan = $this->advisor()->plan($this->baseInput());

        $this->assertNotNull($plan['bundle']);
        $this->assertSame(3, $plan['bundle']['quantity']);
        // 129 × 3 × 0.95 = 367.65 → ปัดลงเลขสวย 359 (ราคาร้าน) · ออนไลน์ 412.85
        $this->assertSame(359.0, $plan['bundle']['price']);
        $this->assertSame(412.85, $plan['bundle']['online_price']);
        $this->assertSame(412.85, $plan['bundle']['breakdown']['unit_price']);
        $this->assertGreaterThanOrEqual(10.0, $plan['bundle']['margin_percent']);
        $this->assertSame(300.0, $plan['bundle']['breakdown']['cost_total']);
    }

    public function test_gp_comparison_across_packages(): void
    {
        $plan = $this->advisor()->plan($this->baseInput([
            'monthly_volume' => 100,
            'compare_gp_rates' => [
                ['key' => 'free', 'label' => 'แพ็กเกจ Free', 'gp_rate' => 15],
                ['key' => 'premium', 'label' => 'แพ็กเกจ Premium', 'gp_rate' => 7],
            ],
        ]));

        $this->assertCount(2, $plan['gp_comparison']);
        $this->assertSame('premium', $plan['gp_comparison'][0]['key'], 'GP ต่ำสุด ลูกค้าจ่ายออนไลน์ถูกสุด ขึ้นก่อน');
        // ที่ราคาร้านสมดุล 129: GP 7% → ออนไลน์ 138.03 แทน 148.35 (ถูกลง 10.32) · กำไรร้านเท่าเดิม
        $this->assertSame(138.03, $plan['gp_comparison'][0]['online_price']);
        $this->assertSame(-10.32, $plan['gp_comparison'][0]['online_price_diff']);
        $this->assertSame(0.0, $plan['gp_comparison'][0]['extra_profit_per_unit']);
        $this->assertSame(0.0, $plan['gp_comparison'][1]['extra_profit_per_unit']);
        $this->assertStringContainsString('แพ็กเกจ Premium', implode("\n", $plan['recommendations']));

        $empty = $this->advisor()->plan($this->baseInput(['payment_fee_rate' => 95]));
        $this->assertSame([], $empty['gp_comparison']);
    }

    public function test_current_price_loss_is_flagged(): void
    {
        $plan = $this->advisor()->plan($this->baseInput(['current_price' => 90]));

        $this->assertTrue($this->hasWarning($plan, 'CURRENT_PRICE_LOSS'));
        $this->assertLessThan(0, $plan['current']['profit_per_unit']);
        $this->assertSame(103.5, $plan['current']['online_price']);

        // ราคาร้าน 110 ไม่ขาดทุน (ร้านได้ 110 เต็ม) แต่กำไร 9.09% ต่ำกว่าเป้า → แนะนำให้ขยับราคา
        $low = $this->advisor()->plan($this->baseInput(['current_price' => 110]));
        $this->assertFalse($this->hasWarning($low, 'CURRENT_PRICE_LOSS'));
        $this->assertSame(10.0, $low['current']['profit_per_unit']);
        $this->assertSame(9.09, $low['current']['margin_percent']);
        $this->assertStringContainsString('ราคาร้านปัจจุบัน 110', implode("\n", $low['recommendations']));
    }

    public function test_recommendations_are_actionable_thai(): void
    {
        $plan = $this->advisor()->plan($this->baseInput(['competitor_price' => 250, 'delivery' => 'rider']));

        $this->assertNotEmpty($plan['recommendations']);
        foreach ($plan['recommendations'] as $text) {
            $this->assertIsString($text);
            $this->assertMatchesRegularExpression('/[\x{0E00}-\x{0E7F}]/u', $text);
        }
        foreach ($plan['warnings'] as $warning) {
            $this->assertMatchesRegularExpression('/^[A-Z_]+$/', $warning['code']);
        }

        $joined = implode("\n", $plan['recommendations']);
        $this->assertStringContainsString('ลงท้ายด้วยเลข 9', $joined);
        $this->assertStringContainsString('ราคาคุ้มทุน', $joined);
        $this->assertStringContainsString('ราคาที่เคยขายจริง', $joined, 'ต้องเตือนเรื่องราคาก่อนลดต้องเป็นราคาจริง');
        $this->assertStringContainsString('จด VAT', $joined);
        $this->assertStringContainsString('ลูกค้าเห็นออนไลน์ 240.35', $joined, 'ต้องบอกราคาออนไลน์ที่ระบบบวก GP ให้');
        $this->assertStringContainsString('หักภาษี ณ ที่จ่ายตอนถอนเงิน', $joined, 'ร้านไม่จด VAT ต้องรู้ว่าถูกหักตอนถอน');
        $this->assertStringNotContainsString('หัก 7/107', $joined, 'ร้านไม่จด VAT ไม่ถูกหัก VAT ที่หน้าร้าน');
        $vatShop = implode("\n", $this->advisor()->plan($this->baseInput(['shop_vat_registered' => true]))['recommendations']);
        $this->assertStringContainsString('หัก 7/107', $vatShop, 'ร้านจด VAT ต้องรู้ว่าขายหน้าร้านถูกหัก VAT');
        $this->assertStringNotContainsString('GP '.'15% กิน', $joined, 'GP ไม่กินกำไรร้านแล้ว');
        $this->assertNotEmpty($plan['formula_steps']);
    }

    public function test_cost_only_or_competitor_only_inputs(): void
    {
        $competitorOnly = $this->advisor()->plan(['cost' => 0, 'competitor_price' => 120, 'gp_rate' => 10, 'mlm_enabled' => false]);
        $this->assertTrue($this->hasWarning($competitorOnly, 'COST_MISSING'));
        $prices = array_column($competitorOnly['strategies'], 'price');
        $this->assertLessThan($prices[1], $prices[0]);
        $this->assertLessThan($prices[2], $prices[1]);
        // ราคาสมดุล: ราคาร้าน 109 → ออนไลน์ 119.90 ไม่เกินราคาคู่แข่ง 120
        $this->assertSame(109.0, $prices[1]);
        $this->assertLessThanOrEqual(120.0, $competitorOnly['strategies'][1]['online_price']);
    }

    public function test_missing_cost_and_competitor_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->advisor()->plan(['cost' => 0]);
    }

    public function test_negative_cost_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->advisor()->plan(['cost' => -5, 'competitor_price' => 100]);
    }

    public function test_charm_pricing_rounding(): void
    {
        $advisor = $this->advisor();

        // [ราคาเข้า, ผลที่คาด] — ใช้คู่ค่าเพราะ key ของ array PHP เป็นทศนิยมไม่ได้
        $up = [[12.3, 13.0], [23, 25.0], [26, 29.0], [29.5, 35.0], [30, 35.0], [99.5, 109.0], [243, 249.0], [249, 249.0],
            [250, 259.0], [1234, 1239.0], [1999.5, 2090.0], [2345, 2390.0]];
        foreach ($up as [$input, $expected]) {
            $this->assertSame($expected, $advisor->charmUp((float) $input), "charmUp({$input})");
        }

        $down = [[485.5, 479.0], [23, 19.0], [26, 25.0], [100.5, 99.0], [2345, 2290.0], [15.7, 15.0]];
        foreach ($down as [$input, $expected]) {
            $this->assertSame($expected, $advisor->charmDown((float) $input), "charmDown({$input})");
        }
    }

    public function test_market_price_summary(): void
    {
        $summary = StrategyAdvisor::summarizeMarketPrices([400, '100', 300, 200, 'abc', 0, -5]);

        $this->assertSame(4, $summary['count']);
        $this->assertSame(100.0, $summary['min']);
        $this->assertSame(175.0, $summary['p25']);
        $this->assertSame(250.0, $summary['median']);
        $this->assertSame(325.0, $summary['p75']);
        $this->assertSame(400.0, $summary['max']);

        $this->assertSame(0, StrategyAdvisor::summarizeMarketPrices([])['count']);
    }
}
