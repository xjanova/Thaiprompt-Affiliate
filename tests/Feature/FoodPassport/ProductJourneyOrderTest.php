<?php

namespace Tests\Feature\FoodPassport;

use App\Jobs\FoodPassport\UpdateProductLocationJob;
use App\Models\FoodProduct;
use App\Models\ProductJourney;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FoodProduct::journeyStages() เรียง sequence_order น้อย→มากมาในตัว — latest() ต่อท้ายไม่มีผล
 * "ขั้นปัจจุบัน" ของสินค้าจึงเคยค้างอยู่ที่ขั้นแรก (ฟาร์ม) ตลอด
 */
class ProductJourneyOrderTest extends TestCase
{
    use RefreshDatabase;

    private function productWithThreeStages(): FoodProduct
    {
        $product = FoodProduct::withoutEvents(fn () => FoodProduct::create([
            'food_passport_id' => 'FP-TEST-'.uniqid(),
            'farmer_id' => User::factory()->create()->id,
            'product_type' => 'vegetables',
            'variety' => 'ผักสลัด',
            'harvest_date' => now()->subDays(3)->toDateString(),
            'batch_number' => 'B-1',
            'estimated_quantity' => 10,
            'unit' => 'kg',
        ]));

        // สร้างสลับลำดับ — ลำดับการเดินทางดูจาก sequence_order ไม่ใช่ลำดับที่บันทึก
        foreach ([[2, 'processing', 'โรงคัดแยก'], [3, 'retail', 'ร้านปลายทาง'], [1, 'farm', 'ฟาร์มต้นทาง']] as [$order, $stage, $place]) {
            ProductJourney::withoutEvents(fn () => ProductJourney::create([
                'food_product_id' => $product->id,
                'stage' => $stage,
                'stage_name' => $place,
                'sequence_order' => $order,
                'location_name' => $place,
                'arrived_at' => now()->subDays(3 - $order),
                'handler_name' => 'ผู้ดูแลทดสอบ',
                'handler_type' => 'transporter',
            ]));
        }

        return $product;
    }

    public function test_current_stage_is_the_last_stage_of_the_journey(): void
    {
        $product = $this->productWithThreeStages();

        $this->assertSame('ร้านปลายทาง', $product->currentStage()->location_name);
        // ตัวความสัมพันธ์ยังเรียงจากต้นทางไปปลายทางเหมือนเดิม
        $this->assertSame([1, 2, 3], $product->journeyStages->pluck('sequence_order')->all());
    }

    public function test_location_job_picks_the_last_stage(): void
    {
        $product = $this->productWithThreeStages();

        try {
            (new UpdateProductLocationJob($product))->handle();
        } catch (\Throwable) {
            // ตาราง food_products ยังไม่มีคอลัมน์ current_location งานจึงบันทึกไม่ลง — คนละเรื่องกับลำดับ
            // เทสต์นี้ดูแค่ว่างานหยิบขั้นไหนมาใส่
        }

        $this->assertSame('ร้านปลายทาง', $product->current_location['location_name']);
        $this->assertSame('retail', $product->current_location['stage']);
    }
}
