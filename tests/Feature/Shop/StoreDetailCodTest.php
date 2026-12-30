<?php

namespace Tests\Feature\Shop;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * หน้าร้านในแอป (GET /api/v1/mobile/stores/{id}) — ป้าย "เก็บเงินปลายทาง" ต้องตรงกับที่หน้าชำระเงินมีให้เลือกจริง
 *
 * 🚫 (2026-12-17) ยกเลิกเก็บเงินปลายทางทุกช่องทาง → cod_available = false เสมอ (คงคีย์ไว้ให้แอปรุ่นเก่า)
 * แม้ค่าเก่า rider.allow_cod ยังเปิดค้างอยู่ก็ไม่โฆษณา COD
 * 📦 (2026-12-30) ร้านค้าไม่ส่งด้วยไรเดอร์แล้ว → rider_delivery = false เสมอ · express_delivery = เปิดส่งของด่วนและมีคนส่งในย่านของร้าน
 */
#[Group('shop')]
class StoreDetailCodTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    public function test_cod_badge_hidden_when_rider_cod_is_off_by_default(): void
    {
        [, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        $this->makeCourier();
        Sanctum::actingAs($this->makeBuyer());

        $this->getJson("/api/v1/mobile/stores/{$store->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_delivery', false)
            ->assertJsonPath('data.express_delivery', true)
            ->assertJsonPath('data.cod_available', false);
    }

    public function test_cod_badge_stays_hidden_even_when_legacy_rider_cod_setting_is_on(): void
    {
        Setting::set('rider.allow_cod', '1', 'boolean', 'rider');
        [, $store] = $this->makeSellerWithStore(['rider_delivery_enabled' => true]);
        [, $noRider] = $this->makeSellerWithStore(['rider_delivery_enabled' => false]);
        Sanctum::actingAs($this->makeBuyer());

        $this->getJson("/api/v1/mobile/stores/{$store->id}")
            ->assertOk()
            ->assertJsonPath('data.rider_delivery', false)
            ->assertJsonPath('data.express_delivery', false)
            ->assertJsonPath('data.cod_available', false);

        // ร้านไม่ส่งด้วยไรเดอร์ = ไม่มี COD
        $this->getJson("/api/v1/mobile/stores/{$noRider->id}")
            ->assertOk()
            ->assertJsonPath('data.cod_available', false);

        // วงเงิน COD = 0 = ปิดรับเก็บเงินปลายทาง
        Setting::set('rider.max_cod_amount', '0', 'float', 'rider');
        $this->getJson("/api/v1/mobile/stores/{$store->id}")
            ->assertOk()
            ->assertJsonPath('data.cod_available', false);
    }
}
