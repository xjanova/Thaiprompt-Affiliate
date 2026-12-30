<?php

namespace Tests\Feature\Services;

use App\Models\ServiceArea;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\ServiceTrades\ProviderSkills;
use App\Services\ServiceTrades\TradeCatalog;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Money\MoneyTestCase;

/**
 * ความถนัดของผู้รับงาน (2026-12-29) — ลูกค้าขออะไร งานต้องไปถึงคนที่ทำได้
 *
 * - ไม่ได้บอกความถนัด = รับทุกแบบ (ผู้รับงานเดิมได้งานเหมือนเดิม)
 * - ภาษา/ประเภทรถ/เรื่องที่ทำไม่ตรง หรือเพศไม่ตรงกับที่ลูกค้าขอ = ไม่ได้งานนั้น
 */
class ProviderSkillsTest extends MoneyTestCase
{
    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->withoutVite();
        $this->withoutMiddleware([\App\Http\Middleware\RequireTwoFactor::class, \Illuminate\Routing\Middleware\ThrottleRequests::class]);
        $this->buyer = $this->makeUser('ลูกค้าทดสอบ', 5000);
    }

    private function skills(): ProviderSkills
    {
        return app(ProviderSkills::class);
    }

    private function category(string $slug): ServiceCategory
    {
        return ServiceCategory::firstOrCreate(['slug' => $slug], ['name' => $slug, 'is_active' => true]);
    }

    private function provider(string $slug, array $pivot = [], array $fields = []): ServiceProvider
    {
        $user = $this->makeUser('ผู้รับงาน');
        $area = ServiceArea::firstOrCreate(['name' => 'สีลม'], [
            'owner_id' => $this->buyer->id, 'province' => 'กรุงเทพมหานคร',
            'center_latitude' => 13.7270, 'center_longitude' => 100.5340, 'radius_km' => 5, 'is_active' => true,
        ]);
        $provider = ServiceProvider::create($fields + [
            'user_id' => $user->id, 'owner_id' => $user->id, 'name' => 'ผู้รับงาน', 'display_name' => 'ผู้รับงาน',
            'phone' => '0812345678', 'status' => 'available', 'verification_status' => 'approved', 'is_active' => true,
        ]);
        $provider->categories()->attach($this->category($slug)->id, $pivot);
        $provider->areas()->attach($area->id);

        return $provider;
    }

    private function ask(string $slug, array $topics, array $answers): ServiceBooking
    {
        $this->actingAs($this->buyer)
            ->post(route('user.services.call', $this->category($slug)), [
                'topics' => $topics,
                'answers' => $answers,
                'urgency' => 'schedule',
                'scheduled_at' => now()->addHours(3)->format('Y-m-d H:i'),
                'customer_latitude' => 13.7280,
                'customer_longitude' => 100.5350,
                'customer_address' => '99/1 ถนนสีลม, เขตบางรัก, กรุงเทพมหานคร',
                'payment_method' => 'wallet',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return ServiceBooking::where('user_id', $this->buyer->id)->latest('id')->firstOrFail();
    }

    private function translate(array $languages): ServiceBooking
    {
        return $this->ask('translator', ['interpret'], ['language' => $languages, 'subject' => 'ประชุม', 'hours' => 'half']);
    }

    private function massage(string $gender): ServiceBooking
    {
        $trade = app(TradeCatalog::class)->forSlug('massage-spa');
        $answers = [];
        foreach ($trade['questions'] as $q) {
            if ($q['required']) {
                $answers[$q['key']] = $q['type'] === 'number' ? ($q['min'] ?? 1) : $q['options'][0]['key'];
            }
        }

        return $this->ask('massage-spa', [$trade['topic']['options'][0]['key']], ['gender' => $gender] + $answers);
    }

    // ── ฟอร์ม ──

    public function test_every_trade_gives_a_usable_skill_form(): void
    {
        foreach (app(TradeCatalog::class)->slugs() as $slug) {
            $form = $this->skills()->form(new ServiceCategory(['slug' => $slug, 'name' => $slug]));
            $this->assertGreaterThanOrEqual(3, count($form['topic']['options']), $slug);
            foreach ($form['match'] as $q) {
                $this->assertGreaterThanOrEqual(2, count($q['options']), "{$slug}.{$q['key']}");
                $keys = array_column($q['options'], 'key');
                $this->assertSame([], array_intersect($keys, ['any', 'unsure', 'talk', 'other', 'mixed', 'both']), "{$slug}.{$q['key']}");
            }
        }
    }

    public function test_customers_never_see_the_matching_notes(): void
    {
        $form = app(TradeCatalog::class)->publicForm($this->category('translator'));

        foreach ($form['questions'] as $q) {
            $this->assertArrayNotHasKey('match', $q);
        }
    }

    public function test_unknown_choices_are_dropped_and_nothing_picked_means_everything(): void
    {
        $category = $this->category('translator');

        $this->assertNull($this->skills()->clean($category, ['topics' => ['ไม่มีจริง'], 'match' => ['language' => ['klingon']]]));
        $this->assertSame(
            ['topics' => ['interpret'], 'match' => ['language' => ['en', 'zh']]],
            $this->skills()->clean($category, ['topics' => ['interpret', 'x'], 'match' => ['language' => ['zh', 'en'], 'hack' => ['y']]])
        );
    }

    // ── จับคู่ ──

    public function test_a_job_goes_to_someone_who_speaks_the_language(): void
    {
        $english = $this->provider('translator', ['skills' => ['topics' => [], 'match' => ['language' => ['en']]]], ['rating' => 5]);
        $chinese = $this->provider('translator', ['skills' => ['topics' => [], 'match' => ['language' => ['zh']]]], ['rating' => 1]);

        $booking = $this->translate(['zh']);

        $this->assertSame($chinese->id, $booking->provider_id);
        $this->assertSame('available', $english->fresh()->status);
    }

    public function test_a_provider_without_skills_still_gets_every_job(): void
    {
        $provider = $this->provider('translator');

        $this->assertSame($provider->id, $this->translate(['zh'])->provider_id);
    }

    public function test_nobody_with_the_skill_keeps_searching(): void
    {
        $this->provider('translator', ['skills' => ['topics' => ['document'], 'match' => []]]);

        $booking = $this->translate(['en']);

        $this->assertNull($booking->provider_id);
        $this->assertSame('paid', $booking->payment_status);
    }

    public function test_requested_gender_is_respected(): void
    {
        $man = $this->provider('massage-spa', [], ['gender' => 'male', 'rating' => 5]);
        $this->assertNull($this->massage('female')->provider_id);

        $woman = $this->provider('massage-spa', [], ['gender' => 'female', 'rating' => 1]);
        $this->assertSame($woman->id, $this->massage('female')->provider_id);
        $this->assertSame($man->id, $this->massage('any')->provider_id);
    }

    public function test_unknown_gender_must_accept_by_hand(): void
    {
        $this->provider('massage-spa', [], ['auto_accept_bookings' => true]);

        $booking = $this->massage('female');

        $this->assertNotNull($booking->provider_id);
        $this->assertSame('notifying_provider', $booking->status);
    }

    public function test_both_photo_and_video_needs_someone_who_does_both(): void
    {
        $intake = ['trade' => 'photography', 'topics' => [['key' => 'event']], 'answers' => [['key' => 'media', 'value' => 'both']]];

        $this->assertNull($this->skills()->fit($intake, ['topics' => [], 'match' => ['media' => ['photo']]], null));
        $this->assertGreaterThan(0, $this->skills()->fit($intake, ['topics' => [], 'match' => ['media' => ['photo', 'video']]], null));
        $this->assertSame(0.0, $this->skills()->fit($intake, null, null));
        $this->assertSame(0.0, $this->skills()->fit(null, ['topics' => ['event']], null));
    }

    // ── บันทึก ──

    public function test_provider_saves_skills_on_the_web_and_the_app_reads_them(): void
    {
        $provider = $this->provider('translator');
        $id = $this->category('translator')->id;

        $this->actingAs($provider->user)->get(route('provider.profile.edit'))->assertOk()
            ->assertSee('pv-trade-data', false)->assertSee('บอกความถนัด');
        $this->actingAs($provider->user)->put(route('provider.profile.update'), [
            'display_name' => 'ล่ามนก', 'phone' => '0812345678', 'gender' => 'female', 'categories' => [$id],
            'skills' => [$id => ['topics' => ['interpret'], 'match' => ['language' => ['ja']], 'years' => '7']],
        ])->assertSessionHasNoErrors();

        Sanctum::actingAs($provider->user);
        $this->getJson('/api/v1/provider/me')->assertOk()
            ->assertJsonPath('data.provider.gender', 'female')
            ->assertJsonPath('data.provider.categories.0.skills', ['topics' => ['interpret'], 'match' => ['language' => ['ja']], 'years' => 7, 'does' => null, 'not' => null]);
        $this->getJson('/api/v1/provider/registration-options')->assertOk()
            ->assertJsonStructure(['data' => ['categories' => [['skill_form' => ['topic' => ['label', 'options'], 'match', 'asks_gender']]]]]);

        // แอปรุ่นเก่าส่งแต่ประเภทงาน → ความถนัดเดิมต้องอยู่
        $this->postJson('/api/v1/provider/profile', ['categories' => [$id]])->assertOk();
        $this->assertSame(['ja'], $provider->categories()->first()->pivot->skills['match']['language']);

        // เอาความถนัดออกหมด = กลับไปรับทุกแบบ
        $this->postJson('/api/v1/provider/profile', ['categories' => [$id], 'skills' => [$id => ['years' => null]]])->assertOk();
        $this->assertNull($provider->categories()->first()->pivot->skills);
    }

    public function test_customer_sees_the_experience_and_introduction(): void
    {
        $provider = $this->provider('translator', ['experience_years' => 9], ['description' => 'แปลจีนมาเก้าปี']);
        $booking = $this->translate(['zh']);
        $this->assertSame($provider->id, $booking->provider_id);

        $this->actingAs($this->buyer)->get(route('user.bookings.show', $booking))->assertOk()
            ->assertSee('ประสบการณ์ 9 ปี')->assertSee('แปลจีนมาเก้าปี');
    }
}
