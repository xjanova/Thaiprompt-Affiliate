<?php

namespace Tests\Feature\Mlm;

use App\Models\EarningsLedger;
use App\Models\MlmCommission;
use App\Models\MlmCommissionFailure;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmPvTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\Rank;
use App\Models\User;
use App\Services\MlmCommissionService;
use App\Services\MlmPoolBonusService;
use App\Services\OrderDistributionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ผังบริโภค (PV): ตัวคูณยศตามผู้รับจริง, ปัดลงเป็นสตางค์, คอมที่ล้มต้องลองใหม่ได้,
 * แถว PV ของผู้ซื้อทุกสถานะ, แบ่ง Pool Bonus เป็นสตางค์ไม่เกินกอง
 *
 * ค่าตั้งเหมือน RollupPoolAndLevelCapTest (แบบ prod): unilevel 5/3/2/1/1, commission_per_pv 1, max 50%,
 * rollup เปิด + ส่งเข้ากอง, เกณฑ์รักษายอดปิด (active ดูจาก status)
 *
 * สายงาน: U4 → U3 → U2 → U1 → S (ผู้แนะนำ) → buyer
 */
class ConsumerTreeCommissionTest extends MoneyTestCase
{
    /** เปิดเพื่อให้การสร้างแถว unilevel ล้ม (จำลอง engine error) */
    public static bool $failUnilevelInserts = false;

    protected MlmPlan $plan;

    /** @var array<string, MlmMember> */
    protected array $m = [];

    protected User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        self::$failUnilevelInserts = false;

        $this->settings([
            'mlm_enabled' => ['1', 'boolean'],
            'unilevel_enabled' => ['1', 'boolean'],
            'unilevel_levels' => [json_encode([
                ['level' => 1, 'percentage' => 5], ['level' => 2, 'percentage' => 3], ['level' => 3, 'percentage' => 2],
                ['level' => 4, 'percentage' => 1], ['level' => 5, 'percentage' => 1],
            ]), 'json'],
            'unilevel_max_depth' => ['10', 'integer'],
            'unilevel_max_commission_per_level' => [null, 'decimal'],
            'commission_per_pv' => ['1', 'decimal'],
            'max_commission_percentage' => ['50.00', 'decimal'],
            'max_rank_bonus_multiplier' => ['5', 'decimal'],
            'rollup_enabled' => ['1', 'boolean'],
            'rollup_prevent_duplicate' => ['1', 'boolean'],
            'rollup_max_levels' => ['10', 'integer'],
            'rollup_max_per_member' => ['1', 'integer'],
            'rollup_to_pool_enabled' => ['1', 'boolean'],
            'volume_retention_enabled' => ['0', 'boolean'],
            'binary_enabled' => ['0', 'boolean'],
            'genealogy_enabled' => ['1', 'boolean'],
            'direct_referral_bonus_enabled' => ['0', 'boolean'],
        ]);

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
                'member_code' => 'CT-'.$tag.'-'.Str::random(4),
                'original_sponsor_id' => $prev?->id,
                'unilevel_sponsor_id' => $prev?->id,
                'status' => 'active',
                'is_qualified' => true,
                'joined_at' => now()->subMonth(),
            ]);
            $prev = $this->m[$tag];
        }
        $this->buyer = User::find($this->m['buyer']->user_id);

        MlmCommission::creating(function (MlmCommission $c) {
            if (self::$failUnilevelInserts && str_starts_with((string) $c->type, 'unilevel')) {
                throw new \RuntimeException('simulated engine failure');
            }
        });
    }

    protected function tearDown(): void
    {
        self::$failUnilevelInserts = false;
        parent::tearDown();
    }

    protected function settings(array $map): void
    {
        foreach ($map as $key => [$value, $type]) {
            DB::table('mlm_global_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'type' => $type]);
        }
        Cache::flush();
    }

    protected function giveRank(string $tag, float $multiplier): void
    {
        $rank = Rank::create([
            'name' => 'R'.$tag, 'name_th' => 'ยศ '.$tag, 'level' => 900 + count(Rank::all()),
            'bonus_multiplier' => $multiplier, 'commission_rate' => 0, 'is_active' => true, 'sort_order' => 90,
        ]);
        User::whereKey($this->m[$tag]->user_id)->update(['current_rank_id' => $rank->id]);
    }

    protected function product(float $price, float $pv): Product
    {
        $product = $this->makeProduct($this->makeSeller(10, true), $price);
        $product->forceFill(['pv_value' => $pv])->save();

        return $product->fresh();
    }

    protected function paidOrder(float $price, float $pv): Order
    {
        $order = $this->makePaidOrder($this->buyer, [[$this->product($price, $pv), 1]]);
        app(OrderDistributionService::class)->processOrderDistribution($order->fresh());

        return $order->fresh();
    }

    protected function rows(Order $order)
    {
        return MlmCommission::where('source_type', Order::class)->where('source_id', $order->id)->get();
    }

    protected function amountTo(Order $order, string $tag, ?string $type = null): float
    {
        return round((float) $this->rows($order)
            ->where('mlm_member_id', $this->m[$tag]->id)
            ->when($type, fn ($c) => $c->where('type', $type))
            ->sum('commission_amount'), 2);
    }

    // ============================================================ ตัวคูณยศตามผู้รับจริง

    /** S ไม่ active แต่มียศ x2 → U1 ได้ rollup ชั้น 1 ตามอัตราของตัวเอง (53.50) ไม่ใช่ตัวคูณของ S (107.00) */
    public function test_rollup_recipient_gets_its_own_multiplier_not_the_skipped_members(): void
    {
        $this->giveRank('S', 2.0);
        $this->m['S']->forceFill(['status' => 'inactive'])->save();

        $order = $this->paidOrder(1070, 1070);

        $this->assertEqualsWithDelta(53.50, $this->amountTo($order, 'U1', 'unilevel_rollup'), 0.001);
        $this->assertEqualsWithDelta(32.10, $this->amountTo($order, 'U1', 'unilevel_indirect'), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->amountTo($order, 'S'), 0.001);
    }

    /** ผู้รับ rollup ที่มียศ x2 → ได้ตัวคูณของตัวเอง */
    public function test_rollup_recipient_with_a_rank_gets_its_multiplier(): void
    {
        $this->giveRank('U1', 2.0);
        $this->m['S']->forceFill(['status' => 'inactive'])->save();

        $order = $this->paidOrder(1070, 1070);

        $this->assertEqualsWithDelta(107.00, $this->amountTo($order, 'U1', 'unilevel_rollup'), 0.001);
        $this->assertEqualsWithDelta(64.20, $this->amountTo($order, 'U1', 'unilevel_indirect'), 0.001);
    }

    /** ไม่มีผู้รับ → แถวเงินกองไม่มีเจ้าของ จึงไม่มีตัวคูณยศ (เดิมถูกคูณด้วยยศของคนที่ไม่ active) */
    public function test_pooled_rows_carry_no_rank_multiplier(): void
    {
        $this->giveRank('S', 2.0);
        foreach (['U4', 'U3', 'U2', 'U1', 'S'] as $tag) {
            $this->m[$tag]->forceFill(['status' => 'inactive'])->save();
        }

        $order = $this->paidOrder(1070, 1070);
        $pooled = $this->rows($order)->where('type', 'pool_bonus');

        $this->assertSame(5, $pooled->count());
        $this->assertEqualsWithDelta(53.50, (float) $pooled->firstWhere('level', 1)->commission_amount, 0.001);
        $this->assertEqualsWithDelta(128.40, round((float) $pooled->sum('commission_amount'), 2), 0.001);
    }

    /** ผู้รับปกติที่มียศ → ยังได้ตัวคูณเหมือนเดิม */
    public function test_active_recipient_keeps_its_multiplier(): void
    {
        $this->giveRank('S', 1.5);

        $order = $this->paidOrder(1070, 1070);

        $this->assertEqualsWithDelta(80.25, $this->amountTo($order, 'S', 'unilevel_direct'), 0.001);
    }

    // ============================================================ ปัดลงเป็นสตางค์

    /** PV 33.33: ชั้น 2 = 0.9999 → 0.99 (ปัดปกติได้ 1.00 — หลายชั้นรวมกันเกินงบได้) */
    public function test_each_level_is_floored_to_the_satang(): void
    {
        $result = app(MlmCommissionService::class)
            ->calculateCommissionsWithRollup($this->m['buyer'], 33.33, 'manual_test', null);

        $this->assertTrue($result['success']);
        $byLevel = collect($result['commissions'])->keyBy('level');
        $this->assertSame(1.66, (float) $byLevel[1]['commission_amount']);
        $this->assertSame(0.99, (float) $byLevel[2]['commission_amount']);
        $this->assertSame(0.66, (float) $byLevel[3]['commission_amount']);
        $this->assertSame(0.33, (float) $byLevel[4]['commission_amount']);
    }

    // ============================================================ คอมที่ล้มต้องลองใหม่ได้

    /** engine ล้ม → เงินผู้ขายยังแบ่ง, ออเดอร์ถูกจำไว้, คำสั่งลองใหม่สร้างคอมครบและไม่ซ้ำ */
    public function test_failed_commissions_are_recorded_and_retried_once(): void
    {
        self::$failUnilevelInserts = true;
        $order = $this->paidOrder(1070, 1070);
        self::$failUnilevelInserts = false;

        $this->assertTrue(EarningsLedger::where('source_type', 'Order')->where('source_id', $order->id)->exists(),
            'เงินผู้ขายต้องถูกแบ่งแม้คอม MLM ล้ม');
        $this->assertSame(0, $this->rows($order)->count());

        $failure = MlmCommissionFailure::where('order_id', $order->id)->first();
        $this->assertNotNull($failure);
        $this->assertNull($failure->resolved_at);
        $this->assertEqualsWithDelta(1070, (float) $failure->pv_data['total_pv'], 0.001);

        $this->artisan('mlm:retry-order-commissions')->assertSuccessful();

        $this->assertEqualsWithDelta(53.50, $this->amountTo($order, 'S', 'unilevel_direct'), 0.001);
        $this->assertEqualsWithDelta(10.70, $this->amountTo($order, 'U4'), 0.001);
        $this->assertSame('retried', $failure->fresh()->resolution);
        $this->assertNotNull($failure->fresh()->resolved_at);
        $count = $this->rows($order)->count();

        // รันซ้ำ = ไม่มีอะไรเปลี่ยน
        $this->artisan('mlm:retry-order-commissions')->assertSuccessful();
        $this->assertSame($count, $this->rows($order)->count());
        $this->assertSame(1, MlmPvTransaction::where('order_id', $order->id)->where('transaction_type', 'purchase')->count(),
            'ลองใหม่ต้องไม่ลงแถว PV ของผู้ซื้อซ้ำ');
    }

    /**
     * PV 200 → budget 100 · รอบแรก unilevel ล้ม ค่าแนะนำได้เต็ม 100 (เทียบกับ unilevel 0)
     * ลองใหม่ต้องเหลือให้ unilevel 0 บาท — รวมแล้วไม่เกิน 100 (เดิม unilevel ได้อีก 24 รวม 124)
     */
    public function test_retry_does_not_pay_unilevel_past_what_the_referral_left(): void
    {
        $this->settings([
            'direct_referral_bonus_enabled' => ['1', 'boolean'],
            'direct_referral_bonus_type' => ['fixed', 'string'],
            'direct_referral_bonus_amount' => ['100.00', 'decimal'],
            'direct_referral_bonus_min_order' => ['0', 'decimal'],
            'direct_referral_bonus_max_per_order' => [null, 'decimal'],
            'direct_referral_bonus_first_order_only' => ['1', 'boolean'],
        ]);

        self::$failUnilevelInserts = true;
        $order = $this->paidOrder(200, 200);
        self::$failUnilevelInserts = false;

        $this->assertEqualsWithDelta(100.00, $this->amountTo($order, 'S', 'direct_referral'), 0.001);

        $this->artisan('mlm:retry-order-commissions')->assertSuccessful();

        $live = $this->rows($order)->whereNotIn('status', ['cancelled', 'rejected']);
        $this->assertLessThanOrEqual(100.00 + 0.0001, round((float) $live->sum('commission_amount'), 2));
        $this->assertEqualsWithDelta(0.0, round((float) $live
            ->filter(fn ($c) => str_starts_with((string) $c->type, 'unilevel'))->sum('commission_amount'), 2), 0.001);
        $this->assertSame('retried', MlmCommissionFailure::where('order_id', $order->id)->value('resolution'));
    }

    /** ออเดอร์ที่ถูกยกเลิกก่อนลองใหม่ → ปิดรายการโดยไม่จ่ายคอม */
    public function test_retry_skips_orders_cancelled_meanwhile(): void
    {
        self::$failUnilevelInserts = true;
        $order = $this->paidOrder(1070, 1070);
        self::$failUnilevelInserts = false;

        Order::whereKey($order->id)->update(['status' => 'cancelled']);
        $this->artisan('mlm:retry-order-commissions')->assertSuccessful();

        $this->assertSame(0, $this->rows($order)->count());
        $this->assertSame('order_cancelled', MlmCommissionFailure::where('order_id', $order->id)->value('resolution'));
    }

    // ============================================================ แถว PV ของผู้ซื้อ

    /** ผู้ซื้อถูกระงับ → ยังมีแถว PV ของออเดอร์ (ใช้จดว่าลง PV ขาให้ใคร + ย้อนตอนคืนเงิน) แบบเดียวกับ engine */
    public function test_suspended_buyer_still_gets_a_pv_row(): void
    {
        $this->m['buyer']->forceFill(['status' => 'suspended'])->save();

        $order = $this->paidOrder(1070, 1070);

        $this->assertTrue(MlmPvTransaction::where('order_id', $order->id)
            ->where('mlm_member_id', $this->m['buyer']->id)
            ->where('transaction_type', 'purchase')
            ->exists());
    }

    // ============================================================ Pool Bonus เป็นสตางค์

    public function test_pool_bonus_split_sums_to_the_pool_and_never_overpays(): void
    {
        $this->assertSame([33.34, 33.33, 33.33], MlmPoolBonusService::allocateBySatang(100, [1, 1, 1]));

        // เดิม: ต่อหุ้น round(0.10/7, 2) = 0.02 → หกคนแรกรวม 0.12 เกินกอง คนสุดท้ายได้ -0.02
        $seven = MlmPoolBonusService::allocateBySatang(0.10, [1, 1, 1, 1, 1, 1, 1]);
        $this->assertSame([0.02, 0.02, 0.02, 0.01, 0.01, 0.01, 0.01], $seven);
        $this->assertEqualsWithDelta(0.10, array_sum($seven), 0.0001);

        // เดิม: ต่อหุ้น round(10/6, 2) = 1.67 → คนแรก 5 หุ้นได้ 8.35 เกินสิทธิ์ 8.33 และคนสุดท้ายรับส่วนที่เหลือ 1.65
        $this->assertSame([8.33, 1.67], MlmPoolBonusService::allocateBySatang(10, [5, 1]));

        $this->assertSame([0.0, 10.0], MlmPoolBonusService::allocateBySatang(10, [0, 3]));
        $this->assertSame([0.0, 0.0], MlmPoolBonusService::allocateBySatang(10, [0, 0]));
    }
}
