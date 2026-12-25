<?php

namespace Tests\Feature\FoodPassport;

use App\Models\ConsumerScan;
use App\Models\FoodProduct;
use App\Models\ProductJourney;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้าสแกน QR ของ Food Passport — GET /api/v1/food-passport/scan/{passportId}
 *
 * เส้นทางนี้อยู่ฝั่ง API จึงไม่มี session และต้องส่ง 5 ขั้นล่าสุดของการเดินทาง เรียงต้นทาง→ปลายทาง
 */
class ScanPassportTest extends TestCase
{
    use RefreshDatabase;

    private function productWithStages(int $count): FoodProduct
    {
        $product = FoodProduct::withoutEvents(fn () => FoodProduct::create([
            'food_passport_id' => 'FP-TEST-'.uniqid(),
            'farmer_id' => User::factory()->create()->id,
            'product_type' => 'vegetables',
            'variety' => 'ผักสลัด',
            'harvest_date' => now()->subDays(10)->toDateString(),
            'batch_number' => 'B-1',
            'estimated_quantity' => 10,
            'unit' => 'kg',
        ]));

        foreach ($count > 0 ? range(1, $count) : [] as $order) {
            ProductJourney::withoutEvents(fn () => ProductJourney::create([
                'food_product_id' => $product->id,
                'stage' => $order === 1 ? 'farm' : 'distribution',
                'stage_name' => 'ขั้นที่ '.$order,
                'sequence_order' => $order,
                'location_name' => 'จุดที่ '.$order,
                'arrived_at' => now()->subDays(10 - $order),
                'handler_name' => 'ผู้ดูแลทดสอบ',
                'handler_type' => 'transporter',
            ]));
        }

        return $product;
    }

    public function test_scan_works_without_a_session_and_is_recorded(): void
    {
        $product = $this->productWithStages(1);

        $this->getJson("/api/v1/food-passport/scan/{$product->food_passport_id}?lat=13.75&lng=100.5&device_type=mobile")
            ->assertOk()
            ->assertJsonPath('data.food_passport_id', $product->food_passport_id);

        $scan = ConsumerScan::sole();
        $this->assertSame($product->id, $scan->food_product_id);
        $this->assertNull($scan->session_id);
        $this->assertNull($scan->user_id);
        $this->assertEquals(['lat' => '13.75', 'lng' => '100.5'], $scan->scan_location);
        $this->assertSame('mobile', $scan->device_info['type']);
    }

    public function test_scan_returns_the_latest_five_stages_from_origin_to_destination(): void
    {
        $product = $this->productWithStages(7);

        $response = $this->getJson("/api/v1/food-passport/scan/{$product->food_passport_id}")->assertOk();

        $this->assertSame([3, 4, 5, 6, 7], array_column($response->json('data.journey.stages'), 'sequence_order'));
        // ขั้นสุดท้ายในรายการต้องตรงกับตำแหน่งปัจจุบันที่ส่งไปในคำตอบเดียวกัน
        $response->assertJsonPath('data.journey.current_location.sequence_order', 7);
    }

    public function test_scan_of_a_product_without_stages_returns_an_empty_journey(): void
    {
        $product = $this->productWithStages(0);

        $this->getJson("/api/v1/food-passport/scan/{$product->food_passport_id}")
            ->assertOk()
            ->assertJsonPath('data.journey.stages', []);
    }

    public function test_unknown_passport_is_not_found_and_not_recorded(): void
    {
        $this->getJson('/api/v1/food-passport/scan/FP-NOT-EXIST')->assertNotFound();

        $this->assertSame(0, ConsumerScan::count());
    }
}
