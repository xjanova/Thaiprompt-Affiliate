<?php

namespace Tests\Feature;

use App\Models\LabelTemplate;
use App\Models\User;
use App\Models\Wallet;
use App\Policies\WalletPolicy;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ระบบ Food Passport ถูกตัดออกจากเว็บทั้งหมด (เจ้าของสั่ง 2026-12-25)
 *
 * รวมคาร์บอนเครดิต ใบรับรองอาหาร และจุดตรวจคุณภาพ ซึ่งใช้กับระบบนี้เท่านั้น
 * ตารางเดิมในฐานข้อมูลยังเก็บไว้ และ FoodPassport ของโปรเจกต์ TPIX เป็นคนละระบบ
 */
class FoodPassportRemovedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function removedUrls(): array
    {
        return [
            'รายการสินค้า' => ['/api/v1/food-passport/products'],
            'สแกน QR' => ['/api/v1/food-passport/scan/FP-0001'],
            'ตลาดคาร์บอนเครดิต' => ['/api/v1/food-passport/carbon/marketplace'],
            'ใบรับรอง' => ['/api/v1/food-passport/certifications'],
            'สถิติคุณภาพ' => ['/api/v1/food-passport/quality/statistics'],
        ];
    }

    #[DataProvider('removedUrls')]
    public function test_removed_endpoints_return_not_found(string $url): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson($url)->assertNotFound();
    }

    public function test_no_food_passport_route_is_left(): void
    {
        $left = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_contains($route->uri(), 'food-passport')
                || collect($route->gatherMiddleware())->filter(fn ($name) => is_string($name))->contains(fn ($name) => str_contains($name, 'food-passport')))
            ->map(fn ($route) => $route->uri());

        $this->assertSame([], $left->values()->all());
    }

    /**
     * ไฟล์ลงทะเบียน policy และ event ใช้ร่วมกับระบบอื่น ของระบบอื่นต้องยังอยู่ครบ
     */
    public function test_shared_registrations_still_work(): void
    {
        $this->assertInstanceOf(WalletPolicy::class, Gate::getPolicyFor(Wallet::class));
        $this->assertTrue(Event::hasListeners(Registered::class));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publicPages(): array
    {
        return [
            'หน้าแนะนำระบบรวม' => ['/documents/all-in-one'],
            'wiki' => ['/wiki'],
            'wiki เรื่องราวของเรา' => ['/wiki/content/story'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_public_pages_no_longer_offer_food_passport(string $url): void
    {
        config(['classroom.user_manual_enabled' => true]);
        $this->get($url)->assertOk()->assertDontSee('Food Passport');
    }

    /**
     * whitepaper เป็นเอกสารของ TPIX จึงยังอยู่ แต่ห้ามมีปุ่มไปหน้าที่ไม่มีจริง
     */
    public function test_whitepaper_has_no_link_to_a_missing_page(): void
    {
        $this->get(route('tpix.whitepaper.index'))->assertOk()->assertDontSee('href="/foodpassport"', false);
    }

    /**
     * เทมเพลตฉลากของระบบถูกซ่อน แต่ของที่ร้านสร้างเองห้ามโดนด้วย และย้อนกลับได้
     */
    public function test_migration_hides_only_the_system_label_template(): void
    {
        $base = ['name' => 'Food Passport Label', 'category' => 'food', 'paper_width' => 70, 'paper_height' => 50, 'elements' => []];
        $system = LabelTemplate::create($base + ['is_system' => true, 'is_public' => true]);
        $own = LabelTemplate::create($base + ['is_system' => false, 'user_id' => User::factory()->create()->id]);

        $migration = require database_path('migrations/2026_12_25_190000_hide_food_passport_label_template.php');

        $migration->up();
        $this->assertSoftDeleted($system);
        $this->assertNotSoftDeleted($own);

        $migration->down();
        $this->assertNotSoftDeleted($system);
    }
}
