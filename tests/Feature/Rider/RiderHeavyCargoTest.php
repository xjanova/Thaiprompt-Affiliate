<?php

namespace Tests\Feature\Rider;

use App\Models\Order;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ของหนัก + รายการของให้ไรเดอร์ + ค่าส่งขั้นต่ำ ฿10 (2026-12-20)
 *
 * เจ้าของ: "ของหนักร้านต้องเพิ่มค่าไรเดอร์ ระบบต้องเตือน" · "ไรเดอร์ต้องรู้ว่าส่งอะไร มีรูปด้วย" · "ค่าส่งขั้นต่ำ 10 บาท"
 *
 * ค่าเริ่มต้น: ไม่คิดค่าของหนัก 1 กก. · กิโลละ ฿5 (นับเศษเป็นกิโลเต็ม · ขั้นต่ำ ฿10) · มอเตอร์ไซค์รับได้ 20 กก.
 */
#[Group('rider')]
class RiderHeavyCargoTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Notification::fake();
        Cache::flush();
    }

    /**
     * ออเดอร์ไรเดอร์แบบเงินพัก จ่ายแล้ว รายได้ร้าน 300 · สินค้า 1 รายการ
     *
     * @param  array<string, mixed>  $product  ค่าสินค้า (เช่น shipping_weight_kg)
     * @return array{0: User, 1: Order}
     */
    private function makeRiderOrder(array $product = [], int $qty = 1, array $overrides = []): array
    {
        [$seller, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $item = $this->makeProduct($seller, $store, array_merge(['price' => 300, 'name' => 'ข้าวสาร 5 กก.'], $product));
        $buyer = $this->makeBuyer();
        $address = $this->makeAddress($buyer, true);

        $order = $this->makeOrder($buyer, [['product' => $item, 'qty' => $qty]], array_merge([
            'store_id' => $store->id,
            'status' => 'paid',
            'payment_status' => 'paid',
            'payment_method' => 'wallet',
            'paid_at' => now(),
            'delivery_method' => 'rider',
            'shipping_fee' => 45,
            'total_amount' => 345,
            'shipping_address_id' => $address->id,
            'shipping_address_snapshot' => $address->toSnapshot(),
            'settlement_deferred' => true,
            'seller_earning' => 300,
            'rider_bonus_amount' => 0,
            'delivery_subsidy_amount' => 0,
        ], $overrides));

        return [$seller, $order];
    }

    public function test_heavy_order_requires_surcharge_bonus_and_rider_sees_cargo(): void
    {
        // 2.4 กก. × 2 = 4.8 กก. → เกิน 1 กก. = 3.8 → 4 กิโล × ฿5 = ฿20
        [$seller, $order] = $this->makeRiderOrder(['shipping_weight_kg' => 2.4, 'main_image_url' => 'https://cdn.example.com/rice.jpg'], 2);
        Sanctum::actingAs($seller);

        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.weight.computed_weight_kg', 4.8)
            ->assertJsonPath('data.rider_boost.weight.required_bonus', 20)
            ->assertJsonPath('data.rider_boost.weight.is_heavy', true)
            ->assertJsonPath('data.rider_boost.weight.enforced', true)
            ->assertJsonPath('data.rider_boost.weight.budget_max', 300)
            ->assertJsonPath('data.rider_boost.weight.blocked_text', null);

        // โบนัสต่ำกว่าค่าของหนัก → ปฏิเสธ ไม่สร้างงาน
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_bonus' => 10,
        ])->assertStatus(422)
            ->assertJsonPath('data.rider_code', 'HEAVY_SURCHARGE_REQUIRED')
            ->assertJsonPath('data.required_bonus', 20);
        $this->assertSame(0, RiderJob::forSource($order)->count());
        $this->assertEquals(0.0, (float) $order->fresh()->rider_bonus_amount, 'ปฏิเสธแล้วไม่ค้างโบนัสบนออเดอร์');

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'rider_bonus' => 20,
        ])->assertOk();

        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertEquals(20.0, (float) $job->shop_bonus, 'ค่าของหนักไปถึงไรเดอร์ผ่านโบนัสร้าน');
        $this->assertEquals(4.8, (float) $job->package_weight_kg);

        // ไรเดอร์เห็นรายการ + รูป + ป้ายของหนักก่อนกดรับ (summary ใช้ตอนเสนองาน)
        $cargo = $job->fresh()->toApiSummary()['cargo'];
        $this->assertTrue($cargo['is_heavy']);
        $this->assertFalse($cargo['is_overweight']);
        $this->assertEquals(20.0, $cargo['heavy_surcharge']);
        $this->assertEquals(4.8, $cargo['weight_kg']);
        $this->assertSame(1, $cargo['item_count']);
        $this->assertSame('ข้าวสาร 5 กก.', $cargo['items'][0]['name']);
        $this->assertSame(2, $cargo['items'][0]['quantity']);
        $this->assertSame('https://cdn.example.com/rice.jpg', $cargo['items'][0]['image_url']);
        $this->assertNotNull($cargo['heavy_text']);
    }

    public function test_client_without_bonus_field_gets_surcharge_applied_automatically(): void
    {
        [$seller, $order] = $this->makeRiderOrder(['shipping_weight_kg' => 3.0]); // 3 กก. → 2 กิโล × 5 = 10
        Sanctum::actingAs($seller);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider'])->assertOk();

        $this->assertEquals(10.0, (float) RiderJob::forSource($order)->firstOrFail()->shop_bonus);
        $this->assertEquals(10.0, (float) $order->fresh()->rider_bonus_amount);
    }

    public function test_shop_entered_weight_for_unknown_items_and_overweight_warning(): void
    {
        // สินค้าไม่มีน้ำหนัก (ของตลาด) → ร้านกรอก 25 กก. = เกินมอเตอร์ไซค์ 20 กก. · 24 กิโล × 5 = ฿120
        [$seller, $order] = $this->makeRiderOrder();
        Sanctum::actingAs($seller);

        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.weight.weight_known', false)
            ->assertJsonPath('data.rider_boost.weight.missing_weight_count', 1)
            ->assertJsonPath('data.rider_boost.weight.required_bonus', 0);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'package_weight_kg' => 25,
            'rider_bonus' => 100,
        ])->assertStatus(422)->assertJsonPath('data.required_bonus', 120);
        $this->assertNull($order->fresh()->rider_package_weight_kg, 'สร้างงานไม่สำเร็จ = คืนน้ำหนักเดิม');

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'package_weight_kg' => 25,
            'rider_bonus' => 120,
        ])->assertOk();

        $this->assertEquals(25.0, (float) $order->fresh()->rider_package_weight_kg);
        $cargo = RiderJob::forSource($order)->firstOrFail()->toApiDetail()['cargo'];
        $this->assertTrue($cargo['is_overweight']);
        $this->assertTrue($cargo['weight_known'], 'ร้านกรอกเอง = น้ำหนักเชื่อได้');
        $this->assertStringContainsString('หนักมาก', (string) $cargo['heavy_text']);
    }

    public function test_entered_weight_cannot_go_below_product_weight(): void
    {
        [$seller, $order] = $this->makeRiderOrder(['shipping_weight_kg' => 4.0]); // ฿15
        Sanctum::actingAs($seller);

        // กรอก 0.5 กก. เพื่อเลี่ยงค่าของหนัก → ยังคิดจาก 4 กก. ของสินค้า
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", [
            'action' => 'request_rider',
            'package_weight_kg' => 0.5,
            'rider_bonus' => 0,
        ])->assertStatus(422)->assertJsonPath('data.rider_code', 'HEAVY_SURCHARGE_REQUIRED');
    }

    public function test_light_and_non_deferred_orders_are_not_forced(): void
    {
        // เบา 0.8 กก. → ไม่มีค่าของหนัก
        [$seller, $order] = $this->makeRiderOrder(['shipping_weight_kg' => 0.8]);
        Sanctum::actingAs($seller);
        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider', 'rider_bonus' => 0])->assertOk();
        $job = RiderJob::forSource($order)->firstOrFail();
        $this->assertEquals(0.0, (float) $job->shop_bonus);
        $this->assertFalse($job->toApiSummary()['cargo']['is_heavy']);

        // ไม่ใช่เงินพัก (หักเงินร้านไม่ได้) → เตือนอย่างเดียว แต่ไรเดอร์ยังเห็นป้ายของหนัก
        [$seller2, $order2] = $this->makeRiderOrder(['shipping_weight_kg' => 6.0], 1, ['settlement_deferred' => false]);
        Sanctum::actingAs($seller2);
        $this->getJson("/api/v1/seller/orders/{$order2->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.weight.enforced', false)
            ->assertJsonPath('data.rider_boost.weight.required_bonus', 25);
        $this->postJson("/api/v1/seller/orders/{$order2->id}/action", ['action' => 'request_rider'])->assertOk();
        $this->assertTrue(RiderJob::forSource($order2)->firstOrFail()->toApiSummary()['cargo']['is_heavy']);
    }

    public function test_surcharge_over_shop_budget_is_rejected_with_clear_message(): void
    {
        // รายได้ร้าน 15 แต่ค่าของหนัก ฿20
        [$seller, $order] = $this->makeRiderOrder(['shipping_weight_kg' => 5.0], 1, ['seller_earning' => 15]);
        Sanctum::actingAs($seller);

        // หน้าจอร้านรู้ก่อนกดเรียก: งบโบนัส ฿15 ไม่พอค่าของหนัก ฿20 → ข้อความเตือน (แอปปิดปุ่ม · เว็บขึ้นกล่องแดง)
        $this->getJson("/api/v1/seller/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_boost.weight.enforceable', true)
            ->assertJsonPath('data.rider_boost.weight.budget_max', 15)
            ->assertJsonPath('data.rider_boost.weight.required_bonus', 20)
            ->assertJsonPath('data.rider_boost.can_boost', true);
        $this->assertStringContainsString('สูงสุด ฿15', (string) $this->getJson("/api/v1/seller/orders/{$order->id}")->json('data.rider_boost.weight.blocked_text'));

        // หน้าเว็บร้าน (ฟอร์มเรียกไรเดอร์) มีช่องน้ำหนัก + กล่องเตือนงบไม่พอ
        $html = view('seller.orders.partials.rider-boost-fields', [
            'boost' => app(\App\Services\Rider\RiderSenderBoostService::class)->optionsFor($order->fresh()),
        ])->render();
        $this->assertStringContainsString('name="package_weight_kg"', $html);
        $this->assertStringContainsString('ไม่พอจ่ายค่าของหนัก', $html);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider', 'rider_bonus' => 20])
            ->assertStatus(422)
            ->assertJsonPath('data.rider_code', 'HEAVY_SURCHARGE_REQUIRED')
            ->assertJsonPath('data.max_bonus', 15);
        $this->assertSame(0, RiderJob::forSource($order)->count());
    }

    public function test_surcharge_above_order_bonus_cap_is_still_allowed(): void
    {
        // เพดานโบนัสต่อออเดอร์ 100 แต่ของ 30 กก. ต้องจ่าย 29 × 5 = ฿145 (รายได้ร้าน 300 พอ)
        Setting::set('rider.max_order_bonus', '100', 'float', 'rider');
        [$seller, $order] = $this->makeRiderOrder(['shipping_weight_kg' => 30.0]);
        Sanctum::actingAs($seller);

        $this->postJson("/api/v1/seller/orders/{$order->id}/action", ['action' => 'request_rider', 'rider_bonus' => 145])->assertOk();
        $this->assertEquals(145.0, (float) RiderJob::forSource($order)->firstOrFail()->shop_bonus);
    }

    public function test_migration_lowers_old_fee_floor_to_ten(): void
    {
        foreach (['rider.min_fee' => '30', 'rider.base_fee' => '30', 'rider.free_km' => '2'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'type' => 'float', 'group' => 'rider']);
        }

        $migration = require database_path('migrations/2026_12_20_090000_add_rider_cargo_weight_and_lower_min_fee.php');
        $migration->up();

        $calc = new DeliveryFeeCalculator;
        $this->assertSame(10.0, $calc->floatSetting('rider.min_fee'));
        $this->assertSame(10.0, $calc->floatSetting('rider.base_fee'));
        $this->assertSame(1.0, $calc->floatSetting('rider.free_km'));
        $this->assertSame(10.0, $calc->quoteForDistance(0.5)['total_fee'], 'ระยะสั้นเริ่มที่ ฿10');
        $this->assertSame(5.0, $calc->floatSetting('rider.weight_fee_per_kg'));
    }
}
