<?php

namespace Tests\Feature\Services;

use App\Models\ServiceArea;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\OrderChat\OrderChatSettings;
use App\Services\ServiceBookingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ฐานของเทสต์เรียกบริการ: ลูกค้า 1 คน (มีเงิน 5,000) ช่างกุญแจในพื้นที่สีลม และตัวช่วยเรียกงาน
 */
abstract class ServiceCallTestCase extends MoneyTestCase
{
    protected const LAT = 13.7280;

    protected const LNG = 100.5350;

    protected User $buyer;

    protected ServiceCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->withoutVite();
        $this->withoutMiddleware([\App\Http\Middleware\RequireTwoFactor::class, \Illuminate\Routing\Middleware\ThrottleRequests::class]);
        app(OrderChatSettings::class)->forget();

        $this->buyer = $this->makeUser('ลูกค้าทดสอบ', 5000);
        $this->category = ServiceCategory::firstOrCreate(['slug' => 'locksmith'], ['name' => 'ช่างกุญแจ', 'is_active' => true]);
    }

    protected function provider(string $name = 'ช่างกุญแจ', array $fields = [], array $pivot = []): ServiceProvider
    {
        $user = $this->makeUser($name);
        $area = ServiceArea::firstOrCreate(['name' => 'สีลม'], [
            'owner_id' => $this->buyer->id, 'province' => 'กรุงเทพมหานคร',
            'center_latitude' => 13.7270, 'center_longitude' => 100.5340, 'radius_km' => 5, 'is_active' => true,
        ]);
        $provider = ServiceProvider::create($fields + [
            'user_id' => $user->id, 'owner_id' => $user->id, 'name' => $name, 'display_name' => $name,
            'phone' => '0812345678', 'status' => 'available', 'verification_status' => 'approved', 'is_active' => true,
        ]);
        $provider->categories()->attach($this->category->id, $pivot);
        $provider->areas()->attach($area->id);

        return $provider->fresh();
    }

    /** ข้อมูลเรียกช่างกุญแจที่ถูกต้อง (at = null → ตอนนี้เลย) */
    protected function callData(?string $at = null, array $extra = []): array
    {
        return array_merge([
            'topics' => ['replace'],
            'answers' => ['owner' => 'owner'],
            'urgency' => $at === null ? 'now' : 'schedule',
            'scheduled_at' => $at,
            'customer_latitude' => self::LAT,
            'customer_longitude' => self::LNG,
            'customer_address' => '99/1 ถนนสีลม, แขวงสุริยวงศ์, เขตบางรัก, กรุงเทพมหานคร',
            'payment_method' => 'wallet',
        ], $extra);
    }

    protected function placeCall(?string $at = null, array $extra = []): ServiceBooking
    {
        $this->actingAs($this->buyer)
            ->post(route('user.services.call', $this->category), $this->callData($at, $extra))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return ServiceBooking::where('user_id', $this->buyer->id)->latest('id')->firstOrFail();
    }

    protected function bookings(): ServiceBookingService
    {
        return app(ServiceBookingService::class);
    }

    protected function balance(?User $user = null): float
    {
        return (float) ($user ?? $this->buyer)->wallet->fresh()->balance;
    }
}
