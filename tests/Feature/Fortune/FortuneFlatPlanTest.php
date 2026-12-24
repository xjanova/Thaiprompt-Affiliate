<?php

namespace Tests\Feature\Fortune;

use App\Models\FortuneCommission;
use App\Models\FortuneReading;
use App\Models\MlmGenealogy;
use App\Models\MlmMember;
use App\Services\FortuneAIService;
use App\Services\FortuneCommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * แผนอัตราเดียว (2026-12-24): บิล 99 ขึ้นไป สายตรง 20 / ชั้นสอง 2 · ต่ำกว่า 99 ไม่ปัน · ทุกช่องทาง
 */
class FortuneFlatPlanTest extends TestCase
{
    use BuildsFortuneCommissionChain;
    use RefreshDatabase;

    public static function bills(): array
    {
        return [
            'celtic 99' => [FortuneReading::READING_TYPE_CELTIC_CROSS, 99.47, 20.0, 2.0],
            'celtic โอนขาดไม่ถึงบาท' => [FortuneReading::READING_TYPE_CELTIC_CROSS, 98.5, 20.0, 2.0],
            'deep 39' => [FortuneReading::READING_TYPE_DEEP, 39.2, 0.0, 0.0],
            'deep 39 โอนเกิน' => [FortuneReading::READING_TYPE_DEEP, 100, 0.0, 0.0],
            'จันทรา 129' => [FortuneReading::READING_TYPE_JUNTRA, 129, 20.0, 2.0],
            'จันทรา 99' => [FortuneReading::READING_TYPE_JUNTRA, 99, 20.0, 2.0],
            'จันทรา 98.99' => [FortuneReading::READING_TYPE_JUNTRA, 98.99, 0.0, 0.0],
            'จันทรา 9' => [FortuneReading::READING_TYPE_JUNTRA, 9, 0.0, 0.0],
        ];
    }

    #[DataProvider('bills')]
    public function test_pays_flat_baht_only_from_the_minimum_bill(string $type, float $paid, float $l1, float $l2): void
    {
        $this->setUpFortuneChain(['fortune_flat_plan_enabled' => true]);
        [$gUser, $g] = $this->makeChainMember();
        [$sUser, $s] = $this->makeChainMember($g);
        [$buyer, $member] = $this->makeChainMember($s);
        $bill = $this->makeBill($buyer->id, $type, $paid);

        app(FortuneCommissionService::class)->distributeCommissions($bill, $member, $this->settings);

        $this->assertSame([$l1, $l2], [$this->balanceOf($sUser->id), $this->balanceOf($gUser->id)]);
        $this->assertSame($l1 > 0 ? ['fixed', 'fixed'] : [], FortuneCommission::orderBy('level')->pluck('commission_type')->all());
    }

    public function test_every_text_quotes_the_flat_plan(): void
    {
        $this->setUpFortuneChain(['fortune_flat_plan_enabled' => true]);

        $this->assertSame('20 บาท (บิล 99 บาทขึ้นไป)', $this->settings->fortuneLevel1Text(true));
        $this->assertSame('20 บาท/บิล (บิล 99 บาทขึ้นไป)', $this->settings->fortuneLevel1Text(true, '/คน'));
        $lines = (new \ReflectionMethod(FortuneAIService::class, 'buildAffiliatePlanLines'))->invoke(app(FortuneAIService::class), 'static', '20', '2');
        $this->assertStringContainsString('บิลต่ำกว่า 99 บาทไม่มีค่าแนะนำ', $lines);
    }

    public function test_gathers_every_line_head_under_one_member(): void
    {
        $this->setUpFortuneChain();
        [, $root] = $this->makeChainMember(null, [], false);
        [, $oldAdmin] = $this->makeChainMember(null, [], false);
        [, $head] = $this->makeChainMember($root);
        [, $a] = $this->makeChainMember($root, [], false);
        [, $child] = $this->makeChainMember($a);
        [, $fortuneCustomer] = $this->makeChainMember($oldAdmin);
        [, $shopMember] = $this->makeChainMember($oldAdmin, [], false);
        $args = ['--root' => $root->member_code, '--head' => $head->member_code, '--also-from' => [$oldAdmin->member_code]];
        $tree = fn () => MlmMember::orderBy('id')->pluck('unilevel_sponsor_id', 'id')->all();

        $before = $tree();
        $this->artisan('fortune:gather-heads', $args)->assertSuccessful();
        $this->assertSame($before, $tree()); // จำลอง = ไม่เขียน

        $this->artisan('fortune:gather-heads', $args + ['--apply' => true])->assertSuccessful();
        $expected = [$head->id => $root->id, $a->id => $head->id, $child->id => $a->id, $fortuneCustomer->id => $head->id, $shopMember->id => $oldAdmin->id];
        $this->assertEquals($expected, array_intersect_key($tree(), $expected));
        $this->assertStringEndsWith("{$head->id}/{$a->id}", $child->fresh()->unilevel_path);

        // ตารางผัง + ระดับของลูกทีมต้องตรงกับสายใหม่ (ย้ายแบบชุด ไม่ผ่านตัวย้ายทีละคน)
        $this->assertSame($head->fresh()->unilevel_level + 2, $child->fresh()->unilevel_level);
        $this->assertEquals(
            [$a->id => 1, $head->id => 2, $root->id => 3],
            MlmGenealogy::where('mlm_member_id', $child->id)->where('tree_type', 'unilevel')->pluck('depth', 'ancestor_id')->all()
        );
    }
}
