<?php

namespace Tests\Feature\Services;

use App\Models\OrderConversation;
use App\Models\ServiceArea;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\OrderChat\OrderChatSettings;
use App\Services\ServiceBookingService;
use App\Services\ServiceTrades\TradeCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Money\MoneyTestCase;

/**
 * เรียกบริการตามอาชีพ + ค่าธรรมเนียม 30 บาทต่อบิล (2026-12-27)
 *
 * - ทุกอาชีพเรียกได้ด้วยคำตอบของตัวเอง ตัดกระเป๋าเฉพาะค่าธรรมเนียม
 * - คืนเต็มจำนวนถ้ายังไม่มีคนรับ/ผู้ให้บริการถอนตัว · ลูกค้ายกเลิกหลังมีคนรับ = ไม่คืน
 * - ข้อมูลส่วนตัวของลูกค้าเปิดให้ผู้ให้บริการหลังรับงาน · แชต/โทรเปิดหลังรับงาน
 */
class TradeCallFlowTest extends MoneyTestCase
{
    private const LAT = 13.7280;

    private const LNG = 100.5350;

    protected User $buyer;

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
    }

    // ── ตัวช่วย ──

    private function category(string $slug): ServiceCategory
    {
        return ServiceCategory::firstOrCreate(['slug' => $slug], ['name' => $slug, 'is_active' => true]);
    }

    private function provider(ServiceCategory $category, string $name = 'คนรับงาน'): ServiceProvider
    {
        $user = $this->makeUser($name);
        $area = ServiceArea::firstOrCreate(['name' => 'สีลม'], [
            'owner_id' => $this->buyer->id, 'province' => 'กรุงเทพมหานคร',
            'center_latitude' => 13.7270, 'center_longitude' => 100.5340, 'radius_km' => 5, 'is_active' => true,
        ]);
        $provider = ServiceProvider::create([
            'user_id' => $user->id, 'owner_id' => $user->id, 'name' => $name, 'display_name' => $name,
            'phone' => '0812345678', 'status' => 'available', 'verification_status' => 'approved', 'is_active' => true,
        ]);
        $provider->categories()->attach($category->id);
        $provider->areas()->attach($area->id);

        return $provider;
    }

    /** คำตอบที่ถูกต้องของอาชีพ (เลือกตัวเลือกแรก + ตอบทุกข้อที่เกี่ยวข้อง) */
    private function answersFor(string $slug): array
    {
        $trade = app(TradeCatalog::class)->forSlug($slug);
        $topic = $trade['topic']['options'][0]['key'];
        $answers = [];
        foreach ($trade['questions'] as $q) {
            if ($q['for'] !== [] && ! in_array($topic, $q['for'], true)) {
                continue;
            }
            $answers[$q['key']] = match ($q['type']) {
                'choice' => $q['options'][0]['key'],
                'multi' => [$q['options'][0]['key']],
                'number' => $q['min'] ?? 1,
                default => 'คำตอบทดสอบ',
            };
        }

        return [
            'topics' => [$topic],
            'answers' => $answers,
            'urgency' => $trade['now'] ? 'now' : 'schedule',
            'scheduled_at' => $trade['now'] ? null : now()->addHours(3)->format('Y-m-d H:i'),
            'customer_latitude' => self::LAT,
            'customer_longitude' => self::LNG,
            'customer_address' => '99/1 ถนนสีลม, แขวงสุริยวงศ์, เขตบางรัก, กรุงเทพมหานคร',
            'landmark' => 'หน้าธนาคาร',
            'contact_name' => 'คุณลูกค้า',
            'contact_phone' => '0899999999',
            'destination' => ['address' => 'สนามบินดอนเมือง', 'latitude' => 13.91, 'longitude' => 100.6],
            'customer_notes' => 'บ้านมีสุนัข',
            'payment_method' => 'wallet',
        ];
    }

    private function placeCall(string $slug, array $extra = []): ServiceBooking
    {
        $category = $this->category($slug);
        $this->actingAs($this->buyer)
            ->post(route('user.services.call', $category), array_merge($this->answersFor($slug), $extra))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return ServiceBooking::where('user_id', $this->buyer->id)->latest('id')->firstOrFail();
    }

    private function balance(): float
    {
        return (float) $this->buyer->wallet->fresh()->balance;
    }

    // ── การเรียก ──

    public function test_every_trade_can_be_called_and_costs_only_the_fee(): void
    {
        foreach (app(TradeCatalog::class)->slugs() as $slug) {
            $before = $this->balance();
            $booking = $this->placeCall($slug);

            $this->assertSame('paid', $booking->payment_status, $slug);
            $this->assertSame(30.0, (float) $booking->total_amount, $slug);
            $this->assertSame(0.0, (float) $booking->provider_earnings, $slug);
            $this->assertEqualsWithDelta($before - 30, $this->balance(), 0.001, $slug);
            $this->assertSame($slug, $booking->intake['trade']);
            $this->assertNotEmpty($booking->intake['answers'], $slug);
        }
    }

    public function test_every_trade_form_page_renders(): void
    {
        foreach (app(TradeCatalog::class)->slugs() as $slug) {
            $trade = app(TradeCatalog::class)->forSlug($slug);
            $this->actingAs($this->buyer)->get(route('user.services.category', $this->category($slug)))
                ->assertOk()
                ->assertSee($trade['topic']['label'])
                ->assertSee($trade['call'])
                ->assertSee('name="payment_method" value="wallet"', false);
        }
    }

    public function test_index_page_groups_trades_and_matches_symptoms(): void
    {
        $category = $this->category('roadside-assist');

        $this->actingAs($this->buyer)->get(route('user.services.index', ['q' => 'ยางแตก']))
            ->assertOk()
            ->assertSee('เรียกได้เลย')
            ->assertSee(route('user.services.category', $category), false);
    }

    public function test_missing_pin_or_required_answer_takes_no_money(): void
    {
        $category = $this->category('roadside-assist');
        $before = $this->balance();

        $this->actingAs($this->buyer)
            ->post(route('user.services.call', $category), array_merge($this->answersFor('roadside-assist'), ['customer_latitude' => null, 'customer_longitude' => null]))
            ->assertSessionHasErrors('customer_latitude');
        $this->actingAs($this->buyer)
            ->post(route('user.services.call', $category), array_merge($this->answersFor('roadside-assist'), ['answers' => []]))
            ->assertSessionHasErrors('answers.vehicle');

        $this->assertSame(0, ServiceBooking::count());
        $this->assertSame($before, $this->balance());
    }

    public function test_online_lesson_needs_no_location(): void
    {
        $booking = $this->placeCall('tutoring', ['mode' => 'online', 'customer_latitude' => null, 'customer_longitude' => null, 'customer_address' => null]);

        $this->assertSame('online', $booking->intake['mode']);
        $this->assertSame(0, $booking->locations()->count());
    }

    public function test_photos_open_only_through_the_signed_link(): void
    {
        $booking = $this->placeCall('plumber', ['photos' => [UploadedFile::fake()->image('leak.jpg', 300, 200)]]);
        $this->assertCount(1, $booking->intake['photos']);

        auth()->logout();
        $this->get('/service-calls/'.$booking->id.'/photo/0')->assertForbidden();

        Sanctum::actingAs($this->buyer);
        $url = $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk()->json('data.job.photos.0');
        $this->get($url)->assertOk();
    }

    // ── ค่าธรรมเนียม ──

    public function test_fee_comes_back_when_cancelled_before_anyone_accepts(): void
    {
        $this->provider($this->category('massage-spa'));
        $before = $this->balance();
        $booking = $this->placeCall('massage-spa');
        $this->assertSame('notifying_provider', $booking->status);

        $this->actingAs($this->buyer)->post(route('user.bookings.cancel', $booking), ['reason' => 'เปลี่ยนใจ']);

        $this->assertSame('refunded', $booking->fresh()->payment_status);
        $this->assertEqualsWithDelta($before, $this->balance(), 0.001);
    }

    public function test_fee_is_kept_when_customer_cancels_after_acceptance(): void
    {
        $this->provider($this->category('massage-spa'));
        $before = $this->balance();
        $booking = $this->placeCall('massage-spa');
        app(ServiceBookingService::class)->acceptBooking($booking->fresh());

        $this->actingAs($this->buyer)->get(route('user.bookings.show', $booking))->assertOk()->assertSee('ไม่คืนค่าธรรมเนียม');
        $this->actingAs($this->buyer)->post(route('user.bookings.cancel', $booking), ['reason' => 'เปลี่ยนใจ']);

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertEqualsWithDelta($before - 30, $this->balance(), 0.001);
        $this->assertSame(1, DB::table('platform_transactions')->where('sub_type', 'service_call_fee')->count());
    }

    public function test_withdrawing_provider_hands_the_job_on_and_nobody_left_refunds(): void
    {
        $category = $this->category('air-conditioner');
        $first = $this->provider($category, 'ช่างคนแรก');
        $before = $this->balance();
        $booking = $this->placeCall('air-conditioner');
        $svc = app(ServiceBookingService::class);
        $svc->acceptBooking($booking->fresh());
        $second = $this->provider($category, 'ช่างคนที่สอง');

        $this->actingAs($first->user)->post(route('provider.bookings.withdraw', $booking), ['reason' => 'รถเสีย'])->assertRedirect(route('provider.bookings.index'));
        $booking->refresh();
        $this->assertSame($second->id, (int) $booking->provider_id);
        $this->assertNull($booking->provider_accepted_at);
        $this->assertSame('available', $first->fresh()->status);

        // คนที่สองไม่รับ และไม่เหลือใคร → คืนเต็มจำนวน
        $svc->rejectBooking($booking->fresh(), 'ไม่ว่าง');
        $booking->refresh()->forceFill(['search_started_at' => now()->subHours(3), 'created_at' => now()->subHours(3)])->save();
        $svc->dispatchPendingBookings(30);
        $this->assertSame('refunded', $booking->fresh()->payment_status);
        $this->assertEqualsWithDelta($before, $this->balance(), 0.001);
    }

    public function test_finished_job_pays_the_provider_nothing_through_the_system(): void
    {
        $provider = $this->provider($this->category('tutoring'));
        $booking = $this->placeCall('tutoring');
        $svc = app(ServiceBookingService::class);
        $svc->acceptBooking($booking->fresh());
        $svc->startService($booking->fresh());
        $svc->completeService($booking->fresh());
        $svc->completeService($booking->fresh());

        $this->assertSame('completed', $booking->fresh()->status);
        $this->assertSame(0.0, (float) $provider->user->wallet->fresh()->balance);
        $this->assertSame(1, DB::table('platform_transactions')->where('sub_type', 'service_call_fee')->count());
    }

    // ── ฝั่งผู้ให้บริการ ──

    public function test_private_details_open_only_after_accepting(): void
    {
        $provider = $this->provider($this->category('roadside-assist'));
        $booking = $this->placeCall('roadside-assist');

        foreach (['provider.bookings.pending', 'provider.bookings.index'] as $page) {
            $this->actingAs($provider->user)->get(route($page))->assertOk()
                ->assertDontSee('99/1')->assertDontSee('0899999999')->assertDontSee('บ้านมีสุนัข');
        }
        $this->actingAs($provider->user)->get(route('provider.bookings.show', $booking))->assertOk()
            ->assertSee('สตาร์ตไม่ติด')->assertDontSee('99/1')->assertDontSee('0899999999')->assertDontSee('บ้านมีสุนัข');

        Sanctum::actingAs($provider->user);
        $json = $this->getJson("/api/v1/provider/bookings/{$booking->id}")->assertOk();
        $json->assertJsonPath('data.job.has_hidden_notes', true)->assertJsonPath('data.job.notes', null);
        $this->assertStringNotContainsString('0899999999', $json->getContent());

        $this->postJson("/api/v1/provider/bookings/{$booking->id}/accept")->assertOk();
        $this->getJson("/api/v1/provider/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.job.notes', 'บ้านมีสุนัข')
            ->assertJsonPath('data.job.can_withdraw', true);
        $this->actingAs($provider->user)->get(route('provider.bookings.show', $booking))->assertOk()
            ->assertSee('99/1')->assertSee('บ้านมีสุนัข');
        $this->actingAs($provider->user)->get(route('provider.bookings.track', $booking))->assertOk();
    }

    public function test_agreement_goes_back_and_forth_until_both_say_yes(): void
    {
        $provider = $this->provider($this->category('renovation'));
        $booking = $this->placeCall('renovation');
        app(ServiceBookingService::class)->acceptBooking($booking->fresh());

        $this->actingAs($provider->user)->post(route('provider.bookings.agreement', $booking), ['price' => 1500, 'note' => 'รวมค่าสี'])->assertSessionHas('success');
        $booking->refresh();
        $this->assertSame('proposed', $booking->agreement['status']);
        $this->assertNull($booking->agreed_price);

        // คนเสนอยืนยันแทนอีกฝ่ายไม่ได้
        $this->actingAs($provider->user)->post(route('provider.bookings.agreement.respond', $booking), ['accept' => 1])->assertSessionHas('error');
        $this->actingAs($this->buyer)->get(route('user.bookings.show', $booking))->assertOk()->assertSee('1,500');
        $this->actingAs($this->buyer)->post(route('user.bookings.agreement.respond', $booking), [
            'accept' => 1, 'proposed_at' => $booking->agreement['proposed_at'],
        ])->assertSessionHas('success');

        $this->assertSame(1500.0, (float) $booking->fresh()->agreed_price);
        $this->actingAs($provider->user)->get(route('provider.bookings.show', $booking))->assertOk()->assertSee('ตกลงกันแล้ว');
    }

    public function test_chat_and_call_open_after_acceptance_and_close_for_a_provider_who_left(): void
    {
        $provider = $this->provider($this->category('electrician'));
        $booking = $this->placeCall('electrician');
        $url = "/api/v1/order-chat/service/{$booking->id}";

        Sanctum::actingAs($this->buyer);
        $this->getJson($url)->assertNotFound();

        app(ServiceBookingService::class)->acceptBooking($booking->fresh());
        $this->getJson($url)->assertOk()->assertJsonPath('data.order.number', $booking->booking_number);
        $this->postJson("{$url}/messages", ['body' => 'มากี่โมงครับ', 'client_uuid' => (string) \Illuminate\Support\Str::uuid()])->assertSuccessful();
        $this->assertSame(1, OrderConversation::where('order_type', 'service')->count());

        Sanctum::actingAs($provider->user);
        $this->getJson($url)->assertOk();
        $this->postJson("/api/v1/provider/bookings/{$booking->id}/withdraw", ['reason' => 'ติดงาน'])->assertOk();
        $this->getJson($url)->assertNotFound();
    }

    public function test_app_form_endpoint_and_multipart_free_json_call(): void
    {
        $category = $this->category('hair-salon');
        $this->category('roadside-assist');
        Sanctum::actingAs($this->buyer);

        // แอปค้นด้วยอาการได้: รายการหมวดมีคำค้นและกลุ่มมาด้วย
        $row = collect($this->getJson('/api/v1/service-categories')->assertOk()->json('data'))->firstWhere('slug', 'roadside-assist');
        $this->assertStringContainsString('ยาง', $row['keywords']);
        $this->assertNotEmpty($row['group']);

        $this->getJson("/api/v1/service-categories/{$category->id}/form")->assertOk()
            ->assertJsonPath('data.slug', 'hair-salon')
            ->assertJsonPath('data.fee', 30)
            ->assertJsonMissingPath('data.check');

        $this->postJson('/api/v1/bookings', ['category_id' => $category->id] + $this->answersFor('hair-salon'))
            ->assertCreated()
            ->assertJsonPath('data.job.trade', 'hair-salon')
            ->assertJsonPath('data.job.fee', 30);
    }

    public function test_migration_adds_new_trades_once_and_leaves_existing_names_alone(): void
    {
        ServiceCategory::withTrashed()->whereIn('slug', ['roadside-assist', 'locksmith'])->forceDelete();
        // แอดมินเคยสร้างหมวดกุญแจไว้เองด้วย slug อื่น
        $own = ServiceCategory::create(['slug' => 'my-keys', 'name' => 'ช่างกุญแจ', 'is_active' => true]);

        $migration = require database_path('migrations/2026_12_28_100000_add_call_fee_intake_to_service_bookings.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, ServiceCategory::where('slug', 'roadside-assist')->where('is_active', true)->count());
        $this->assertSame(0, ServiceCategory::where('slug', 'locksmith')->count());
        $this->assertTrue($own->fresh()->is_active);
    }

    public function test_admin_booking_page_shows_what_the_customer_asked_for(): void
    {
        $booking = $this->placeCall('pest-control');
        $admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);

        $this->actingAs($admin)->get(route('admin.service-bookings.show', $booking))
            ->assertOk()
            ->assertSee('สิ่งที่ลูกค้าแจ้งตอนเรียก');
    }
}
