<?php

namespace Tests\Feature\Mlm;

use App\Models\GpSplitPayout;
use App\Models\Order;
use App\Models\PlatformTransaction;
use App\Models\User;
use App\Services\GpSplitService;
use App\Services\PlatformExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\Concerns\SplitsGpByZone;
use Tests\TestCase;

/**
 * 🧾 (เจ้าของสั่ง 2026-12-25) GP ร้านออนไลน์: หักแคชแบ็กและคูปองที่แพลตฟอร์มออกให้ก่อน แล้วค่อยแบ่ง 20/10/20/50
 */
class GpSplitPromoCostTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase, SplitsGpByZone;

    private User $keyman;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpZoneSplit();
        $this->keyman = User::factory()->create();
        $this->approveKeymen([$this->keyman->id]);
        $this->claimZone($this->keyman);
    }

    private function promo(Order $order, float $amount, string $subType): PlatformTransaction
    {
        return app(PlatformExpenseService::class)->recordPromoExpense('fee', $amount, $subType, 'Order', (int) $order->id, 'โปรทดสอบ', [], (int) $order->user_id);
    }

    public function test_cashback_and_platform_coupons_come_off_the_gp_before_the_split(): void
    {
        $order = $this->paidOrder($this->store(), 100.0);
        $this->promo($order, 15, 'cashback_expense');
        $this->promo($order, 5, 'order_discount');
        $other = $this->paidOrder($this->store(), 50.0); // โปรของออเดอร์อื่นไม่เกี่ยว

        $split = $this->split($order);
        $this->assertSame([$this->keyman->id => 16.0], $split['keyman'], '20% ของ 80');
        $this->assertSame(80.0, (float) GpSplitPayout::where('order_id', $order->id)->sum('amount'));
        $this->assertSame(16.0, (float) GpSplitPayout::where('order_id', $order->id)->where('role', GpSplitPayout::ROLE_PLATFORM)->value('amount'));

        $this->assertSame([$this->keyman->id => 10.0], $this->split($other)['keyman']);
    }

    public function test_promo_the_fee_wallet_could_not_pay_yet_still_counts_and_a_cancelled_one_does_not(): void
    {
        $order = $this->paidOrder($this->store(), 100.0);
        $expense = $this->promo($order, 100000, 'cashback_expense');
        $this->assertSame('pending', $expense->status, 'กระเป๋า fee ไม่พอ = ค้างจ่าย');
        $this->assertSame(0.0, app(GpSplitService::class)->splittableGp((int) $order->id));

        $expense->update(['status' => 'cancelled']);
        $this->assertSame(100.0, app(GpSplitService::class)->splittableGp((int) $order->id));
    }

    public function test_an_order_whose_promo_used_all_the_gp_closes_once_and_leaves_the_queue(): void
    {
        $order = $this->paidOrder($this->store(), 20.0);
        $this->promo($order, 20, 'cashback_expense');

        $gp = app(GpSplitService::class);
        $this->assertSame('gp_used_by_promo', $gp->splitOrder($order)['reason'] ?? null);
        $this->assertSame('already_split', $gp->splitOrder($order)['reason'] ?? null);
        $this->artisan('gp:split-pending')->assertSuccessful();

        $rows = GpSplitPayout::where('order_id', $order->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame([GpSplitPayout::ROLE_PLATFORM, 0.0], [$rows[0]->role, (float) $rows[0]->amount]);
        $this->assertSame(1, DB::table('gp_split_orders')->where('order_id', $order->id)->count());
        $this->assertSame(0.0, $this->balance($this->keyman));

        $this->actingAs($this->admin())->get(route('admin.pricing.gp-split.payouts', ['order' => $order->order_number]))->assertOk()->assertSee($order->order_number);
    }
}
