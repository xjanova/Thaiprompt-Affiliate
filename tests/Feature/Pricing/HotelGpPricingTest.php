<?php

namespace Tests\Feature\Pricing;

use App\Models\Hotel;
use App\Models\RoomType;
use App\Models\Setting;
use App\Services\HotelPricingService;
use App\Services\Pricing\PricingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * โรงแรม (เจ้าของสั่ง 2026-12-19): ไม่มีค่าบริการแยก — GP คือส่วนที่บวกบนราคาห้องให้อัตโนมัติ
 * แขกเห็นแค่ราคาห้อง + VAT · โรงแรมได้ราคาห้องเต็ม
 */
class HotelGpPricingTest extends TestCase
{
    use RefreshDatabase;

    private function hotel(?float $gpRate): Hotel
    {
        return Hotel::create([
            'name' => 'โรงแรมทดสอบ',
            'slug' => 'test-hotel-'.uniqid(),
            'address' => '1 ถนนทดสอบ',
            'city' => 'เชียงใหม่',
            'commission_rate' => 5,
            'gp_rate' => $gpRate,
        ]);
    }

    private function room(Hotel $hotel, float $price): RoomType
    {
        return RoomType::create([
            'hotel_id' => $hotel->id,
            'name' => 'ห้องมาตรฐาน',
            'slug' => 'std-'.uniqid(),
            'base_price' => $price,
            'max_adults' => 2,
            'max_children' => 1,
            'is_active' => true,
        ]);
    }

    private function service(): HotelPricingService
    {
        app()->forgetInstance(PricingEngine::class);

        return new HotelPricingService;
    }

    public function test_gp_is_added_on_top_and_there_is_no_service_charge(): void
    {
        Setting::set(PricingEngine::KEY_GP_FREE, '0', 'boolean', 'pricing');
        $room = $this->room($this->hotel(10), 1000);

        // 2 คืน (วันธรรมดา) × 1 ห้อง = ราคาโรงแรม 2,000
        $p = $this->service()->calculateBookingPrice($room, '2027-01-04', '2027-01-06', 1, 2, 0);

        $this->assertSame(0.0, $p['service_charge']);
        $this->assertSame(2000.0, $p['hotel_subtotal']);
        $this->assertSame(2200.0, $p['subtotal'], 'ราคาที่แขกเห็น = ราคาห้อง + GP 10%');
        $this->assertSame(154.0, $p['tax_amount'], 'VAT 7% ของราคาที่แขกเห็น');
        $this->assertSame(2354.0, $p['total_amount']);
        $this->assertSame(200.0, $p['platform_gp_amount']);
        $this->assertSame(2000.0, $p['hotel_net_amount'], 'โรงแรมได้ราคาห้องเต็ม');
        $this->assertSame(1100.0, $p['room_price']);
        $this->assertSame(1100.0, (float) $p['breakdown']['nights'][0]['price_per_room']);
    }

    public function test_hotel_without_own_rate_uses_default_gp_and_promo_makes_it_free(): void
    {
        Setting::set(PricingEngine::KEY_GP_FREE, '0', 'boolean', 'pricing');
        Setting::set(PricingEngine::KEY_DEFAULT_GP_RATE, '15', 'float', 'pricing');
        Setting::set(PricingEngine::KEY_MIN_GP_RATE, '0', 'float', 'pricing');
        $room = $this->room($this->hotel(null), 1000);

        $this->assertSame(1150.0, $room->fresh()->guest_price);

        Setting::set(PricingEngine::KEY_GP_FREE, '1', 'boolean', 'pricing');
        app()->forgetInstance(PricingEngine::class);
        $p = $this->service()->calculateBookingPrice($room->fresh(), '2027-01-04', '2027-01-05', 1, 2, 0);

        $this->assertSame(1000.0, $p['subtotal']);
        $this->assertSame(0.0, $p['platform_gp_amount']);
        $this->assertSame(1000.0, $p['hotel_net_amount']);
    }

    public function test_price_preview_for_hotel_owner(): void
    {
        Setting::set(PricingEngine::KEY_GP_FREE, '0', 'boolean', 'pricing');
        $hotel = $this->hotel(10);

        $preview = $this->service()->pricePreview(1000, $hotel);

        $this->assertSame(1100.0, $preview['guest_price']);
        $this->assertSame(77.0, $preview['buyer_vat']);
        $this->assertSame(1177.0, $preview['guest_pays']);
        $this->assertSame(100.0, $preview['gp_amount']);
        $this->assertSame(1000.0, $preview['hotel_net']);
    }
}
