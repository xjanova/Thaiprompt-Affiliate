<?php

namespace Tests\Feature\SellerApp;

use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Seller\SellerProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * 🔒 ตั้งสต็อกจากแอปผู้ขาย — ล็อกแถว + ตรวจค่าก่อนหน้า (B4) · ใช้ MySQL (RefreshDatabase)
 *
 * เดิมเขียนทับจากค่าที่อ่านไว้ก่อน → มีคนซื้อระหว่างผู้ขายแก้สต็อก แล้วผู้ขายกดบันทึก = ยอดที่ขายไปหายกลับมา
 */
class SellerProductStockUpdateTest extends TestCase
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
        $this->setGpRate(10);
    }

    /**
     * @return array{0: User, 1: VendorStore}
     */
    private function readySeller(): array
    {
        [$seller, $store] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();

        return [$seller->fresh(), $store];
    }

    public function test_stale_expected_stock_is_rejected_without_overwriting(): void
    {
        [$seller, $store] = $this->readySeller();
        $product = $this->makeProduct($seller, $store, ['stock_quantity' => 10]);
        Sanctum::actingAs($seller);

        // ผู้ขายเปิดหน้าเห็น 10 → ระหว่างนั้นขายไป 3
        Product::whereKey($product->id)->update(['stock_quantity' => 7]);

        $this->postJson("/api/v1/seller/products/{$product->id}/stock", [
            'stock_quantity' => 15,
            'expected_stock_quantity' => 10,
        ])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'STOCK_CHANGED')
            ->assertJsonPath('data.stock_quantity', 7);

        $this->assertSame(7, (int) $product->fresh()->stock_quantity, 'ห้ามเขียนทับยอดที่ขายไปแล้ว');
    }

    public function test_matching_expected_stock_updates(): void
    {
        [$seller, $store] = $this->readySeller();
        $product = $this->makeProduct($seller, $store, ['stock_quantity' => 10]);
        Sanctum::actingAs($seller);

        $this->postJson("/api/v1/seller/products/{$product->id}/stock", [
            'stock_quantity' => 0,
            'expected_stock_quantity' => 10,
        ])
            ->assertOk()
            ->assertJsonPath('data.stock_quantity', 0)
            ->assertJsonPath('data.stock_status', 'out_of_stock');

        $this->assertSame(0, (int) $product->fresh()->stock_quantity);
    }

    public function test_old_app_without_expected_value_still_sets_stock(): void
    {
        [$seller, $store] = $this->readySeller();
        $product = $this->makeProduct($seller, $store, ['stock_quantity' => 10]);
        Sanctum::actingAs($seller);

        $this->postJson("/api/v1/seller/products/{$product->id}/stock", ['stock_quantity' => 4])
            ->assertOk()
            ->assertJsonPath('data.stock_quantity', 4);

        $this->postJson("/api/v1/seller/products/{$product->id}/stock", [
            'stock_quantity' => 4,
            'expected_stock_quantity' => 'abc',
        ])->assertStatus(422);
    }

    public function test_service_writes_from_locked_row_not_stale_instance(): void
    {
        [$seller, $store] = $this->readySeller();
        $product = $this->makeProduct($seller, $store, ['stock_quantity' => 10]);

        // instance เก่าที่อ่านไว้ก่อน (stock 10) — แถวจริงถูกแก้เป็น 6
        Product::whereKey($product->id)->update(['stock_quantity' => 6]);

        $result = app(SellerProductService::class)->setStock($product, 6, 10);
        $this->assertFalse($result['ok']);
        $this->assertSame(6, $result['current']);

        $result = app(SellerProductService::class)->setStock($product, 9, 6);
        $this->assertTrue($result['ok']);
        $this->assertSame(9, (int) $product->fresh()->stock_quantity);
        $this->assertSame(9, (int) $product->stock_quantity, 'instance ของผู้เรียกต้องได้ค่าล่าสุด');
    }
}
