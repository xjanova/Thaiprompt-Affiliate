<?php

namespace Tests\Feature\Mlm;

use App\Models\GpSplitPayout;
use App\Models\Order;
use App\Models\PayoutSetting;
use App\Models\PlatformWallet;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpSplitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⏳ (เจ้าของตัดสิน 2026-12-19 ข้อ 1) แบ่ง GP หลังพ้นระยะคืนสินค้า เหมือนเงินร้าน
 *
 * - ส่งถึงแล้วแต่ยังไม่ครบวันพักเงินร้าน → ยังไม่แบ่ง (ไม่มีแถว ไม่ถือว่าล้ม)
 * - ครบวันพักเงินร้าน → แบ่งได้ · cron ตามแบ่งให้
 * - รับที่ร้านแล้ว (ปล่อยเงินร้านทันที) → แบ่งได้ทันที
 */
class GpSplitReturnWindowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Setting::set(GpSplitService::KEY_ENABLED, '1', 'boolean', 'gp_split');
        Setting::set(GpSplitService::KEY_PLATFORM_PERCENT, '20', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_CEO_PERCENT, '10', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_KEYMEN_PERCENT, '20', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_MANAGEMENT_PERCENT, '50', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_CEO_USER_ID, '', 'string', 'gp_split');
        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode([]), 'json', 'gp_split');
        Setting::set(GpSplitService::KEY_MANAGEMENT_LEVELS, json_encode(GpSplitService::defaultLevels()), 'json', 'gp_split');

        PayoutSetting::getSellerSetting()->update(['holding_days' => 7]);
    }

    /** ออเดอร์ส่งถึงแล้ว + ชำระแล้ว (ไม่ยิง observer) */
    private function order(int $deliveredDaysAgo, array $extra = []): Order
    {
        $buyer = User::factory()->create();

        $order = Order::withoutEvents(fn () => Order::create(array_merge([
            'user_id' => $buyer->id,
            'order_number' => 'GPRW-'.Str::upper(Str::random(8)),
            'status' => 'delivered',
            'payment_method' => 'promptpay',
            'payment_status' => 'paid',
            'paid_at' => now()->subDays($deliveredDaysAgo + 1),
            'delivered_at' => now()->subDays($deliveredDaysAgo),
            'subtotal' => 300,
            'shipping_fee' => 0,
            'total_amount' => 300,
        ], $extra)));

        PlatformWallet::getFeeWallet()->addFunds(30.0, 'order_fee', 'Order', (int) $order->id);

        return $order;
    }

    public function test_gp_waits_until_the_return_window_has_passed(): void
    {
        $order = $this->order(2);

        $res = app(GpSplitService::class)->splitOrder($order);

        $this->assertSame('skipped', $res['status']);
        $this->assertSame('in_return_window', $res['reason']);
        $this->assertFalse(GpSplitPayout::where('order_id', $order->id)->exists());
        $this->assertSame(0, DB::table('gp_split_orders')->where('order_id', $order->id)->count());
    }

    public function test_gp_splits_once_the_seller_holding_days_are_over(): void
    {
        $order = $this->order(8);

        $res = app(GpSplitService::class)->splitOrder($order);

        $this->assertSame('split', $res['status']);
        $this->assertEqualsWithDelta(30.0, (float) GpSplitPayout::where('order_id', $order->id)->sum('amount'), 0.001);
    }

    public function test_cron_splits_only_orders_past_the_return_window(): void
    {
        $early = $this->order(1);
        $ready = $this->order(10);

        $this->assertSame(1, app(GpSplitService::class)->processPending());

        $this->assertTrue(GpSplitPayout::where('order_id', $ready->id)->exists());
        $this->assertFalse(GpSplitPayout::where('order_id', $early->id)->exists());
        // ยังไม่ถึงเวลา ≠ ล้ม — ไม่บันทึกการลองที่ล้ม
        $this->assertSame(0, DB::table('gp_split_attempts')->where('order_id', $early->id)->count());
    }

    public function test_store_pickup_order_splits_right_away_like_the_seller_money(): void
    {
        $order = $this->order(0, [
            'delivery_method' => Order::DELIVERY_PICKUP,
            'store_picked_up_at' => now(),
        ]);

        $this->assertSame('split', app(GpSplitService::class)->splitOrder($order)['status']);
    }
}
