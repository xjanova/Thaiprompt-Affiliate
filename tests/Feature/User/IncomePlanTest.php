<?php

namespace Tests\Feature\User;

use App\Models\GpSplitPayout;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletSetting;
use App\Services\DeliveryFeeCalculator;
use App\Services\GpSplitService;
use App\Services\IncomePlanAudience;
use App\Services\IncomePlanRates;
use App\Services\Pricing\PricingEngine;
use App\Services\Seller\SellerProductService;
use App\Services\Wallet\WithdrawalTaxService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * หน้าจำลองรายได้/ปันผล — อัตราต้องมาจากค่าตั้งจริง และสูตรใน JS ต้องได้เลขเดียวกับตัวที่จ่ายเงินจริง
 */
class IncomePlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        MlmGlobalSetting::updateOrCreate(['key' => 'unilevel_levels'], [
            'value' => json_encode([['level' => 1, 'percentage' => 5], ['level' => 2, 'percentage' => 3], ['level' => 3, 'percentage' => 2], ['level' => 4, 'percentage' => 1], ['level' => 5, 'percentage' => 1]]),
            'type' => 'json', 'group' => 'unilevel',
        ]);
        foreach (['withdrawal_fee_type' => 'percentage', 'withdrawal_fee_amount' => '2.5', 'withdrawal_fee_min' => '10', 'withdrawal_fee_max' => '500', 'tax_enabled' => '1', 'tax_percentage' => '3'] as $key => $value) {
            DB::table('wallet_settings')->updateOrInsert(['key' => $key], [
                'value' => $value, 'type' => $key === 'withdrawal_fee_type' ? 'string' : ($key === 'tax_enabled' ? 'boolean' : 'number'),
                'group' => 'withdrawal', 'label' => $key, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // CI สร้างฐานจาก schema dump ที่มีแต่โครงตาราง จึงไม่มีแถวที่ migration ใส่ไว้ — ตั้งวันเริ่มแบ่งค่าส่งเอง
        Setting::set(GpSplitService::KEY_RIDER_FEE_SINCE, now()->subMinute()->toDateTimeString(), 'string', 'gp_split');
        Cache::flush();
    }

    private function user(): User
    {
        return User::factory()->create(['role' => 'user']);
    }

    private function member(User $user, array $attrs = []): MlmMember
    {
        $plan = MlmPlan::firstOrCreate(['slug' => 'income-plan-test'], ['name' => 'Test', 'name_th' => 'แผนทดสอบ', 'type' => 'unilevel', 'is_active' => true]);

        return MlmMember::create($attrs + [
            'user_id' => $user->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'T'.Str::upper(Str::random(8)),
            'status' => 'active', 'member_type' => MlmMember::TYPE_CONSUMER, 'joined_at' => now(),
        ]);
    }

    private function rates(): array
    {
        return app(IncomePlanRates::class)->all();
    }

    /** เรียกเครื่องคำนวณตัวจริงของหน้าเว็บผ่าน node แล้วคืนผลเป็น array */
    private function js(string $expression, ?array $rates = null): mixed
    {
        $node = (new ExecutableFinder)->find('node');
        if (! $node) {
            $this->markTestSkipped('เครื่องนี้ไม่มี node จึงเทียบสูตรใน JS ไม่ได้');
        }

        // รันไฟล์แบบสคริปต์ธรรมดาเหมือนที่เบราว์เซอร์ทำ (require ไม่ได้ เพราะโปรเจกต์ตั้ง type: module)
        $script = "require('vm').runInThisContext(require('fs').readFileSync(process.argv[1], 'utf8'));"
            .'const p = globalThis.NvmPlan, r = JSON.parse(process.argv[2]);'
            .'process.stdout.write(JSON.stringify('.$expression.'));';
        $process = new Process([$node, '-e', $script, public_path('theme-nova/member/income-plan.js'), json_encode($rates ?? $this->rates())]);
        $process->mustRun();

        return json_decode($process->getOutput(), true);
    }

    public function test_both_pages_render_with_live_rates_and_no_income_promise(): void
    {
        $user = $this->user();

        foreach (['user.mlm.income-simulator', 'user.mlm.dividend-simulator'] as $route) {
            $this->actingAs($user)->get(route($route))
                ->assertOk()
                ->assertSee('ไม่ใช่การรับประกันรายได้')
                ->assertSee('ยังไม่เปิดจ่าย')
                ->assertDontSee('CEO')
                ->assertDontSee('staking');
        }
    }

    public function test_rates_follow_the_settings_that_pay_money(): void
    {
        $before = $this->rates();
        $this->assertSame([5.0, 3.0, 2.0, 1.0, 1.0], array_column($before['pv']['levels'], 'percentage'));
        $this->assertSame(['general' => 3.0, 'fresh' => 3.0, 'rider' => 3.0, 'shop' => 0.0, 'shop_no_vat' => 3.0], $before['withdraw']['tax']);
        $this->assertSame(PricingEngine::FRESH_MARKET_GP_RATE, $before['shop']['fresh_rate']);
        $this->assertSame(['call_fee' => 30.0, 'job_gp' => 10.0, 'release_hours' => 24, 'platform_pay' => true], $before['service']);

        Setting::set('rider.rider_share_percent', 75);
        Setting::set(GpSplitService::KEY_PLATFORM_PERCENT, 30);
        Setting::set(GpSplitService::KEY_MANAGEMENT_PERCENT, 40);
        app()->forgetInstance(DeliveryFeeCalculator::class);

        $after = $this->rates();
        $this->assertSame(75.0, $after['rider']['share']);
        $this->assertSame(40.0, $after['gp']['system']);
        $this->assertSame(40.0, $after['gp']['team']);
    }

    public function test_each_audience_gets_only_the_shares_it_may_see(): void
    {
        $gp = fn (string $audience) => app(IncomePlanRates::class)->forAudience($audience)['gp'];

        $member = $gp(IncomePlanAudience::MEMBER);
        $this->assertEqualsCanonicalizing(['enabled', 'team', 'system', 'levels'], array_keys($member));
        $this->assertSame([50.0, 50.0], [$member['team'], $member['system']]);

        $keyman = $gp(IncomePlanAudience::KEYMAN);
        $this->assertEqualsCanonicalizing(['enabled', 'team', 'zone', 'system', 'levels'], array_keys($keyman));
        $this->assertSame([20.0, 30.0], [$keyman['zone'], $keyman['system']]);

        $lead = $gp(IncomePlanAudience::LEAD);
        $this->assertSame([50.0, 20.0, 10.0, 20.0], [$lead['team'], $lead['zone'], $lead['lead'], $lead['system']]);

        $this->assertCount(GpSplitService::MAX_LEVELS, $member['levels']);
        $this->assertEqualsWithDelta(100, array_sum(array_column($member['levels'], 'share')), 0.001);
    }

    public function test_pages_hide_zone_and_ceo_shares_from_people_without_the_right(): void
    {
        [$claimedOnly, $keyman, $ceo] = [$this->user(), $this->user(), $this->user()];
        $admin = User::factory()->create(['role' => 'admin']);
        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode([$keyman->id]));
        Setting::set(GpSplitService::KEY_CEO_USER_ID, $ceo->id);
        // เปิดให้ทุกคนจองเขตได้ ไม่ได้แปลว่าทุกคนมีสิทธิ์เห็นส่วนแบ่งผู้จัดการเขต
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ

        // [ผู้ใช้, ?as=, เห็นส่วนผู้จัดการเขต, เห็นส่วน CEO]
        $cases = [
            [$claimedOnly, null, false, false],
            [$claimedOnly, 'keyman', false, false],
            [$claimedOnly, 'lead', false, false],
            [$keyman, null, true, false],
            [$keyman, 'lead', true, false],
            [$keyman, 'member', false, false],
            [$ceo, null, true, true],
            [$ceo, 'keyman', true, false],
            [$admin, null, true, true],
        ];

        foreach ($cases as $i => [$user, $as, $zone, $lead]) {
            foreach (['user.mlm.dividend-simulator', 'user.mlm.income-simulator'] as $route) {
                $where = "แถว {$i} {$route}";
                $response = $this->actingAs($user)->get(route($route, array_filter(['as' => $as])))->assertOk();
                $gp = $response->viewData('rates')['gp'];
                $this->assertSame([$zone, $lead], [isset($gp['zone']), isset($gp['lead'])], $where);

                // เนื้อหาของหน้านี้เท่านั้น ไม่รวมเมนูของเปลือกหน้าและแถบเลือกมุมมองของคนที่มีสิทธิ์สูงกว่า
                $this->assertSame(1, preg_match('/<div class="nvm-stack nvm-pl".*<button type="button" class="nvm-pl-dock"/s', $response->getContent(), $body), $where);
                $html = preg_replace('/<nav class="nvm-pl-as".*?<\/nav>/s', '', $body[0]);
                $this->assertSame($zone, preg_match('/ผู้จัดการเขต|คีย์แมน/u', $html) === 1, $where);
                if (! $lead) {
                    $this->assertStringNotContainsString('CEO', $html, $where);
                }
                $this->assertStringContainsString('ไรเดอร์', $html, $where);
            }
        }

        $this->actingAs($ceo)->get(route('user.mlm.dividend-simulator'))->assertSee('CEO และภาพรวมทั้งระบบ');

        // ลิงก์จากบทเรียนผู้จัดการเขต: คนที่ยังไม่มีสิทธิ์ได้คำอธิบายแทนหน้าที่ไม่ตรงกับปุ่ม
        $notice = 'แบบจำลองของผู้จัดการเขตเปิดให้ผู้ที่บริษัทอนุมัติแล้ว';
        $this->actingAs($claimedOnly)->get(route('user.mlm.income-simulator', ['role' => 'zone']))->assertOk()->assertSee($notice);
        $this->actingAs($keyman)->get(route('user.mlm.income-simulator', ['role' => 'zone']))->assertOk()->assertDontSee($notice);

        // ผังผู้บริหาร: ทุกคนเห็นส่วนผู้ดูแลเขต (ตรงกับบทเรียน) แต่ส่วน CEO เห็นเฉพาะ CEO/แอดมิน
        foreach ([[$claimedOnly, false], [$keyman, false], [$ceo, true]] as [$user, $seesCeo]) {
            $this->member($user);
            $page = $this->actingAs($user)->get(route('user.mlm.management'))->assertOk()->assertSee('ผู้ดูแลเขตของร้าน');
            $seesCeo ? $page->assertSee('</i>CEO', false) : $page->assertSee('แพลตฟอร์ม 30%')->assertDontSee('</i>CEO', false);
        }
    }

    /** สูตรแบ่งค่าส่งใน JS ต้องได้เลขเดียวกับตัวที่จ่ายจริง และรวมทุกก้อนเท่าค่าส่งพอดี ไม่ว่าดูด้วยสิทธิ์ไหน */
    public function test_trip_split_matches_the_engine_that_pays_and_keeps_every_satang(): void
    {
        $service = app(GpSplitService::class);
        [$ceo, $manager] = [$this->user(), $this->user()];
        $config = ['ceo_user_id' => $ceo->id] + $service->config();
        $zone = ['amp_code' => null, 'label' => null, 'user_id' => $manager->id, 'problem' => null];
        $delivery = app(DeliveryFeeCalculator::class);
        $fees = [20, 25, 33, 57.5, 99.99, 100, 340];

        foreach (IncomePlanAudience::ALL as $audience) {
            $rates = app(IncomePlanRates::class)->forAudience($audience);
            $this->assertTrue($rates['trip']['enabled']);
            $out = $this->js(json_encode($fees).'.map(f => p.splitTrip(r, f))', $rates);

            foreach ($fees as $i => $fee) {
                $split = $delivery->split($fee);
                $pool = intdiv((int) round($split['platform_fee'] * 100) * GpSplitService::RIDER_FEE_POOL_PERCENT, 100) / 100;
                $paid = collect($service->planForBuyer(null, $pool, $config, $zone))->pluck('amount', 'role');
                $where = "{$audience} ค่าส่ง {$fee}";

                $this->assertEqualsWithDelta($split['rider_earnings'], $out[$i]['rider'], 0.0001, $where);
                $this->assertEqualsWithDelta($pool, $out[$i]['pool'], 0.0001, $where);
                $this->assertEqualsWithDelta($audience === IncomePlanAudience::MEMBER ? 0 : (float) $paid[GpSplitPayout::ROLE_KEYMAN], $out[$i]['zone'], 0.0001, $where);
                $this->assertEqualsWithDelta($audience === IncomePlanAudience::LEAD ? (float) $paid[GpSplitPayout::ROLE_CEO] : 0, $out[$i]['lead'], 0.0001, $where);
                $this->assertEqualsWithDelta($fee, $out[$i]['rider'] + $out[$i]['team'] + $out[$i]['zone'] + $out[$i]['lead'] + $out[$i]['system'], 0.0001, $where);
            }
        }

        // กติกาเจ้าของ: ค่าส่ง 100 = ไรเดอร์ 80 · แพลตฟอร์ม 12 · CEO 1 · คีย์แมน 2 · 20 ชั้น 5
        $lead = fn () => app(IncomePlanRates::class)->forAudience(IncomePlanAudience::LEAD);
        $hundred = $this->js('p.splitTrip(r, 100)', $lead());
        $this->assertEquals([80, 12, 1, 2, 5], [$hundred['rider'], $hundred['system'], $hundred['lead'], $hundred['zone'], $hundred['team']]);

        // ยังไม่เปิดแบ่งค่าส่ง → ส่วนที่หักอยู่กับแพลตฟอร์มทั้งก้อน
        Setting::where('key', GpSplitService::KEY_RIDER_FEE_SINCE)->delete();
        Cache::flush();
        $off = $this->js('p.splitTrip(r, 100)', $lead());
        $this->assertEquals([80, 20, 0], [$off['rider'], $off['system'], $off['team']]);
    }

    /** ออเดอร์ตัวอย่าง: เงินเข้าต้องเท่าเงินออก และแต่ละประเภทมีเฉพาะก้อนที่เกิดจริง */
    public function test_order_flow_is_balanced_for_every_order_kind(): void
    {
        $rates = app(IncomePlanRates::class)->forAudience(IncomePlanAudience::LEAD);
        $rates['shop']['packages'][0]['rate'] = 10.0; // ฐานข้อมูลทดสอบไม่มีแพ็กเกจร้าน
        $base = ['pkg' => $rates['shop']['packages'][0]['slug'], 'firstMonth' => false, 'price' => 333.33, 'promo' => 3, 'pv' => 47, 'rider' => true, 'km' => 4.5, 'fee' => 35];
        $flow = fn (array $order) => $this->js('p.orderFlow(r, '.json_encode($order + $base).')', $rates);

        // ร้าน e-commerce ใช้ส่งของด่วน ค่าวิ่งจ่ายกันเอง จึงไม่มีก้อนค่าส่งแม้หน้าเว็บส่ง rider = true มา
        foreach (['online' => ['gp', 'pv'], 'fresh' => ['gp', 'trip'], 'errand' => ['errand', 'trip']] as $kind => $expected) {
            $out = $flow(['kind' => $kind]);
            $this->assertEqualsCanonicalizing($expected, array_keys(array_filter($out['from'])), $kind);
            $this->assertEqualsWithDelta(array_sum($out['from']), array_sum($out['to']), 0.0001, $kind);
            $this->assertCount(GpSplitService::MAX_LEVELS, $out['levels']);
        }

        // เดือนแรก GP 0% ยังมีส่วนแบ่งจากค่าส่ง · โปรมากกว่า GP ต้องไม่ติดลบ
        $free = $flow(['kind' => 'fresh', 'firstMonth' => true]);
        $this->assertEquals(0, $free['from']['gp']);
        $this->assertGreaterThan(0, $free['to']['team']);
        $this->assertEquals(0, $flow(['kind' => 'fresh', 'promo' => 9999])['from']['gp']);

        // PV ไม่เกินเพดานที่ร้านตั้งได้จริง เงินร้านจึงไม่ติดลบแม้ราคาต่ำหรือเลื่อน PV สุด
        foreach ([[20, 30], [20, 300], [333.33, 500], [0, 50]] as [$price, $pv]) {
            $out = $flow(['kind' => 'online', 'price' => $price, 'pv' => $pv]);
            $this->assertEqualsWithDelta(SellerProductService::maxSellerPv($price), $out['pv'], 0.0001);
            $this->assertEqualsWithDelta($price - $out['pv'], $out['shopGets'], 0.0051);
        }

        // แอดมินปิดการแบ่ง = ไม่มีใครได้ส่วนแบ่ง ทั้ง GP และค่าส่ง
        $off = $rates;
        $off['gp']['enabled'] = $off['trip']['enabled'] = false;
        $out = $this->js('p.orderFlow(r, '.json_encode(['kind' => 'online'] + $base).')', $off);
        $this->assertEquals([0, 0, 0], [$out['to']['team'], $out['to']['zone'], $out['to']['lead']]);
        $this->assertEqualsWithDelta(array_sum($out['from']), array_sum($out['to']), 0.0001);

        // ช่องว่างทุกช่องต้องไม่ทำให้แผนภาพพัง
        $this->assertEquals(62, $this->js("p.flowPaths(p.orderFlow(r, {kind: 'online', price: '', km: null}), [], [], 62)", $rates)['height']);
    }

    public function test_calculator_matches_the_rider_fee_and_withdrawal_engines(): void
    {
        $distances = [0.5, 1, 1.2, 2.5, 4, 9.9, 15];
        $jobs = $this->js(json_encode($distances).'.map(km => p.riderJob(r.rider, km))');
        $delivery = app(DeliveryFeeCalculator::class);
        foreach ($distances as $i => $km) {
            $quote = $delivery->quoteForDistance($km);
            $this->assertEquals([$quote['total_fee'], $quote['rider_earnings']], [$jobs[$i]['fee'], $jobs[$i]['rider']], "ระยะ {$km} กม.");
        }

        $tax = app(WithdrawalTaxService::class);
        foreach (['general', 'fresh', 'rider', 'shop', 'shop_no_vat'] as $source) {
            foreach ([100, 399.5, 1000, 30000] as $amount) {
                $out = $this->js("p.withdraw(r.withdraw, { {$source}: {$amount} }, 1)");
                $this->assertEquals(WalletSetting::calculateWithdrawalFee($amount, \App\Services\Wallet\WalletIncomeSource::walletType($source)), $out['fee'], "ค่าธรรมเนียม {$source} {$amount}");
                $this->assertEqualsWithDelta($tax->quoteForSource($source, $amount)->tax, $out['tax'], 0.001, "ภาษี {$source} {$amount}");
            }
        }
    }

    public function test_calculator_matches_the_gp_split_engine_for_every_level(): void
    {
        // สาย 20 ชั้นเหนือผู้ซื้อ — ให้ตัวแบ่งเงินจริงคิดบิลเดียว แล้วเทียบทุกชั้นกับ JS
        $parent = null;
        for ($i = 0; $i < 20; $i++) {
            $parent = $this->member($this->user(), ['member_type' => MlmMember::TYPE_BUSINESS, 'management_sponsor_id' => $parent?->id, 'unilevel_sponsor_id' => $parent?->id, 'original_sponsor_id' => $parent?->id]);
        }
        $buyer = $this->user();
        $this->member($buyer, ['member_type' => MlmMember::TYPE_BUSINESS, 'management_sponsor_id' => $parent->id, 'unilevel_sponsor_id' => $parent->id, 'original_sponsor_id' => $parent->id]);

        $service = app(GpSplitService::class);
        foreach ([20.0, 137.55] as $gp) {
            $rows = collect($service->planForBuyer($buyer->id, $gp, $service->config(), ['amp_code' => null, 'label' => null, 'user_id' => null, 'problem' => 'ทดสอบ']))
                ->where('role', \App\Models\GpSplitPayout::ROLE_MANAGEMENT)->pluck('amount', 'level');
            $js = $this->js("p.splitGp(r.gp, {$gp})");

            $this->assertCount(20, $rows);
            foreach ($js['levels'] as $level) {
                $this->assertEqualsWithDelta((float) $rows[$level['level']], $level['amount'], 0.0001, "GP {$gp} ชั้น {$level['level']}");
            }
            $this->assertEqualsWithDelta($gp, $js['team'] + $js['zone'] + $js['system'], 0.001);
        }
    }

    public function test_calculator_matches_published_examples(): void
    {
        // เพื่อน 3 คน คนละ 200 PV ยศสำริด = 600 × 5% = 30 บาท · ยศทองคูณ 1.5
        $this->assertEquals(30, $this->js('p.teamPv(r.pv, [3], 200, 1)')['total']);
        $this->assertEquals(45, $this->js('p.teamPv(r.pv, [3], 200, 1.5)')['total']);
        // ร้านตลาดไทยพร้อม 200 บาท GP 10% → ลูกค้าเห็น 220 · ชั้น 1 ได้ 1.60 ชั้น 2 ได้ 1.10
        $this->assertEquals(220, $this->js('p.shopPrice(r.shop, 200, 10, false)')['online']);
        $this->assertEquals([1.6, 1.1], array_column(array_slice($this->js('p.splitGp(r.gp, 20)')['levels'], 0, 2), 'amount'));
        // ช่องว่าง ค่าติดลบ และตัวเลขมหาศาล ต้องไม่ทำให้หน้าพัง
        $this->assertEquals(0, $this->js("p.teamSizes('', -5, null, 20)")['total']);
        $huge = $this->js('p.teamSizes(100, 10, 20, 20)');
        $this->assertSame([10000, true], [$huge['total'], $huge['capped']]);
    }

    /** ราคาที่ลูกค้าเห็นในหน้าจำลองต้องเท่ากับราคาที่ระบบตั้งจริง ทั้งร้านที่จด VAT และไม่ได้จด */
    public function test_shop_price_matches_the_pricing_engine_for_vat_and_non_vat_shops(): void
    {
        $engine = app(PricingEngine::class);
        $prices = [1, 9.99, 33.33, 99, 105, 120, 350, 1234.55, 2999];

        foreach ([0, 5, 10, 15] as $gp) {
            foreach (['true' => $engine->buyerVatRate(), 'false' => 0.0] as $vatShop => $vat) {
                $out = $this->js(json_encode($prices).".map(v => p.shopPrice(r.shop, v, {$gp}, {$vatShop}))");
                foreach ($prices as $i => $price) {
                    $online = $engine->onlinePrice($price, $gp, $vat);
                    $this->assertEqualsWithDelta($online, $out[$i]['online'], 0.0001, "ราคา {$price} GP {$gp}% VAT {$vat}%");
                    $this->assertEqualsWithDelta($online - $engine->onlinePrice($price, $gp), $out[$i]['vat'], 0.0001);
                }
            }
        }
        // ร้านจด VAT ราคาร้าน 105 GP 10% → 123.59 · ร้านไม่ได้จด 115.50
        $this->assertEquals([123.59, 115.5], [$this->js('p.shopPrice(r.shop, 105, 10, true)')['online'], $this->js('p.shopPrice(r.shop, 105, 10, false)')['online']]);
    }

    public function test_team_counts_are_only_my_own_and_contain_no_personal_data(): void
    {
        $me = $this->user();
        $this->actingAs($me)->getJson(route('user.mlm.plan-team'))->assertNotFound();

        $mine = $this->member($me, ['member_type' => MlmMember::TYPE_BUSINESS]);
        $child = $this->member($this->user(), ['member_type' => MlmMember::TYPE_BUSINESS, 'management_sponsor_id' => $mine->id, 'unilevel_sponsor_id' => $mine->id]);
        $this->member($this->user(), ['unilevel_sponsor_id' => $child->id]);
        $this->member($this->user(), ['member_type' => MlmMember::TYPE_BUSINESS]);

        // ส่ง user_id ของคนอื่นมาก็ต้องได้ทีมของตัวเอง
        $data = $this->actingAs($me)->getJson(route('user.mlm.plan-team', ['user_id' => $child->user_id]))
            ->assertOk()
            ->assertJsonPath('is_business', true)
            ->json();

        $this->assertSame(['success', 'is_business', 'business', 'consumer'], array_keys($data));
        $this->assertSame([1, 0], array_slice($data['business'], 0, 2));
        $this->assertSame([1, 1, 0, 0, 0], $data['consumer']);
    }

    public function test_retired_simulators_redirect_to_the_new_page(): void
    {
        $this->actingAs($this->user());

        foreach (['/user/mlm/scenario-simulator', '/user/mlm/income-comparison'] as $old) {
            $this->get($old)->assertRedirect('/user/mlm/income-simulator');
        }
    }
}
