<?php

namespace Tests\Feature\AuditFixes;

use App\Models\CashbackSetting;
use App\Services\CashbackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * เงินคืนลูกค้า (Cash Back) คิดจากยอดที่ลูกค้าจ่ายจริงของแต่ละบรรทัด
 *
 * เดิมคิดจาก ราคา × จำนวน โดยไม่หักส่วนลดคูปองร้าน → แพลตฟอร์มจ่ายเงินคืนบนเงินที่ลูกค้าไม่ได้จ่าย
 *
 * ใช้ MySQL (RefreshDatabase)
 */
class CashbackAfterStoreCouponTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
    }

    public function test_cashback_is_based_on_the_line_amount_after_the_store_coupon(): void
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $discounted = $this->makeProduct($seller, $store, ['price' => 100]);
        $fullPrice = $this->makeProduct($seller, $store, ['price' => 100]);
        $buyer = $this->makeBuyer();

        $order = $this->makeOrder($buyer, [
            ['product' => $discounted, 'qty' => 2],
            ['product' => $fullPrice, 'qty' => 2],
        ]);

        // บรรทัดแรกใช้คูปองร้านลด 50 บาท → ลูกค้าจ่ายจริง 150 จาก 200
        $discountedItem = $order->items->firstWhere('product_id', $discounted->id);
        $discountedItem->update(['discount_amount' => 50, 'total' => 150]);
        $fullPriceItem = $order->items->firstWhere('product_id', $fullPrice->id);

        $setting = CashbackSetting::create([
            'type' => 'global',
            'value_type' => 'percentage',
            'value' => 10,
            'is_active' => true,
        ]);

        $service = app(CashbackService::class);

        // 10% ของ 150 = 15 (เดิมได้ 20) · บรรทัดที่ไม่มีส่วนลดได้เท่าเดิม
        $this->assertEquals(15.0, $service->calculateItemCashback($discountedItem->fresh()));
        $this->assertEquals(20.0, $service->calculateItemCashback($fullPriceItem->fresh()));
        $this->assertEquals(35.0, $service->calculateOrderCashback($order->fresh(['items'])));

        // ยอดขั้นต่ำของโปรก็เทียบกับยอดหลังหักคูปองร้าน
        $setting->update(['min_order_amount' => 180]);
        $this->assertEquals(0.0, $service->calculateItemCashback($discountedItem->fresh()));
        $this->assertEquals(20.0, $service->calculateItemCashback($fullPriceItem->fresh()));
    }
}
