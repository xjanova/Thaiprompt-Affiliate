<?php

namespace Tests\Feature\AuditFixes;

use App\Models\EarningsLedger;
use App\Models\MlmGlobalSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\OrderDistributionService;
use App\Services\Pricing\PricingEngine;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Money\MoneyTestCase;

/**
 * แบ่งเงินด้วยค่า GP และ PV ที่บันทึกตอนสั่งซื้อ (กติกา 2026-12-18)
 *
 * - บรรทัดที่สร้างผ่าน PricingEngine::itemSnapshot (มี pv_per_unit) → ใช้ GP/PV ณ เวลาสั่งซื้อ
 *   ร้านเปลี่ยนแพ็กเกจ แอดมินแก้ GP หรือแก้ PV ภายหลัง ไม่กระทบออเดอร์ที่สั่งไปแล้ว
 * - บรรทัดเก่าที่ไม่มี snapshot (pv_per_unit = null) → ใช้ค่าปัจจุบันเหมือนเดิม
 */
class SettleWithOrderSnapshotTest extends MoneyTestCase
{
    /** ออเดอร์จ่ายแล้วที่บรรทัดสินค้าบันทึก snapshot แบบเดียวกับ checkout จริง */
    private function makeSnapshotOrder(User $buyer, Product $product, int $qty): Order
    {
        $snapshot = app(PricingEngine::class)->itemSnapshot($product, $qty, (float) $product->price);

        $order = Order::create([
            'user_id' => $buyer->id,
            'status' => 'paid',
            'payment_method' => 'promptpay',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'subtotal' => $snapshot['total'],
            'shipping_fee' => 0,
            'total_amount' => $snapshot['total'],
        ]);

        OrderItem::create(array_merge($snapshot, [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'seller_id' => $product->seller_id,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'status' => 'pending',
        ]));

        return $order->fresh();
    }

    /** ล้างค่าที่ PricingEngine จำไว้ แล้วแบ่งเงินออเดอร์ */
    private function distribute(Order $order): void
    {
        Cache::flush();
        app()->forgetInstance(PricingEngine::class);
        app()->forgetInstance(OrderDistributionService::class);

        app(OrderDistributionService::class)->processOrderDistribution($order->fresh());
    }

    private function ledgerOf(Order $order): EarningsLedger
    {
        return EarningsLedger::where('source_type', 'Order')->where('source_id', $order->id)->sole();
    }

    public function test_gp_changed_after_the_order_does_not_change_settlement(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 500);

        $order = $this->makeSnapshotOrder($buyer, $product, 2);

        $item = OrderItem::where('order_id', $order->id)->sole();
        $this->assertEqualsWithDelta(10.00, (float) $item->commission_rate, 0.001);
        $this->assertNotNull($item->pv_per_unit, 'checkout ต้องบันทึก PV ต่อชิ้นไว้ (0 ก็ต้องบันทึก)');

        // หลังสั่งซื้อ GP ของร้านขึ้นเป็น 30% (เช่น แพ็กเกจหมดอายุกลับไปแพ็กเกจฟรี)
        VendorStore::where('user_id', $seller->id)->update(['commission_rate' => 30]);

        $this->distribute($order);

        $ledger = $this->ledgerOf($order);
        // ออเดอร์ใหม่ GP บวกเพิ่ม (gp_mode = markup): 1,000 × 10/110
        $this->assertEqualsWithDelta(90.91, (float) $ledger->platform_fee, 0.001, 'ต้องคิด GP 10% ตามตอนสั่งซื้อ ไม่ใช่ 30% ปัจจุบัน');
        $this->assertEqualsWithDelta(909.09, (float) $ledger->net_amount, 0.001);
        $this->assertSame('order_item_snapshot', data_get($ledger->breakdown, 'items.0.gp_source'));
    }

    public function test_legacy_line_without_snapshot_still_uses_current_gp(): void
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 500);

        // ออเดอร์แบบเก่า: commission_rate = 0 และไม่มี pv_per_unit
        $order = $this->makePaidOrder($buyer, [[$product, 2]]);
        $this->assertNull(OrderItem::where('order_id', $order->id)->sole()->pv_per_unit);

        VendorStore::where('user_id', $seller->id)->update(['commission_rate' => 30]);

        $this->distribute($order);

        $ledger = $this->ledgerOf($order);
        $this->assertEqualsWithDelta(300.00, (float) $ledger->platform_fee, 0.001, 'บรรทัดเก่าไม่มี snapshot ต้องใช้ GP ปัจจุบัน');
        $this->assertEqualsWithDelta(700.00, (float) $ledger->net_amount, 0.001);
    }

    public function test_pv_changed_after_the_order_does_not_change_settlement(): void
    {
        MlmGlobalSetting::set('mlm_enabled', true);
        MlmGlobalSetting::set('commission_per_pv', 1);
        Cache::flush();
        app()->forgetInstance(PricingEngine::class);

        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 1000);
        $product->forceFill(['pv_value' => 50])->save();
        $product = $product->fresh();

        $order = $this->makeSnapshotOrder($buyer, $product, 1);
        $this->assertEqualsWithDelta(50.00, (float) OrderItem::where('order_id', $order->id)->sole()->pv_per_unit, 0.001);

        // หลังสั่งซื้อ แอดมิน/ร้านแก้ PV ของสินค้าเป็น 200
        Product::whereKey($product->id)->update(['pv_value' => 200]);

        $this->distribute($order);

        $ledger = $this->ledgerOf($order);
        $this->assertEqualsWithDelta(50.00, (float) data_get($ledger->breakdown, 'calculations.pv_total'), 0.001, 'ต้องใช้ PV 50 ตามตอนสั่งซื้อ ไม่ใช่ 200 ปัจจุบัน');
        $this->assertEqualsWithDelta(50.00, (float) $ledger->mlm_commission, 0.001);
        $this->assertEqualsWithDelta(90.91, (float) $ledger->platform_fee, 0.001);
        $this->assertEqualsWithDelta(859.09, (float) $ledger->net_amount, 0.001);
    }

    public function test_hard_deleted_product_settles_with_the_snapshot_too(): void
    {
        MlmGlobalSetting::set('mlm_enabled', true);
        MlmGlobalSetting::set('commission_per_pv', 1);
        Cache::flush();
        app()->forgetInstance(PricingEngine::class);

        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ');
        $product = $this->makeProduct($seller, 1000);
        $product->forceFill(['pv_value' => 50])->save();

        $order = $this->makeSnapshotOrder($buyer, $product->fresh(), 1);

        // จำลองสินค้าที่หายไปจากระบบก่อนแบ่งเงิน: ชี้บรรทัดไปยังสินค้าที่ไม่มีอยู่ (ปิดตรวจ FK ชั่วคราว)
        Schema::disableForeignKeyConstraints();
        OrderItem::where('order_id', $order->id)->update(['product_id' => $product->id + 100000]);
        Schema::enableForeignKeyConstraints();

        $this->distribute($order);

        $ledger = $this->ledgerOf($order);
        $this->assertEqualsWithDelta(90.91, (float) $ledger->platform_fee, 0.001);
        $this->assertEqualsWithDelta(50.00, (float) $ledger->mlm_commission, 0.001, 'สินค้าหายจากระบบแล้วก็ยังต้องได้ PV ตามตอนสั่งซื้อ (เดิมเป็น 0)');
        $this->assertEqualsWithDelta(859.09, (float) $ledger->net_amount, 0.001);
    }
}
