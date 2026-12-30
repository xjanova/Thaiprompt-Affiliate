<?php

namespace Tests\Feature\Qr;

use App\Models\FreshMarketSeller;
use App\Models\User;
use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ป้ายไวนิลหน้าร้าน: เจ้าของร้านได้ป้ายของร้านตัวเองเท่านั้น และ QR ที่พิมพ์ไปแล้วต้องยังเข้าร้านได้
 */
#[Group('qr')]
class VinylBannerTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
    }

    private function marketShop(User $owner, array $extra = []): FreshMarketSeller
    {
        return FreshMarketSeller::create($extra + [
            'user_id' => $owner->id, 'shop_name' => 'แผงป้าแดง', 'phone' => '0812345678', 'address' => '99', 'province' => 'กรุงเทพมหานคร',
            'latitude' => 13.72, 'longitude' => 100.52, 'is_active' => true, 'is_suspended' => false, 'is_verified' => true, 'subscription_type' => 'free',
        ]);
    }

    /** ร้านที่หน้าเว็บจะวาดลงป้าย (อ่านจาก JSON ในหน้า) */
    private function signs(User $user, array $query = []): array
    {
        $html = $this->actingAs($user)->get(route('qr-barcode.vinyl', $query))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $this->assertSame(1, preg_match('~<script type="application/json" id="vinyl-config">(.*?)</script>~s', $html, $m), 'ไม่พบข้อมูลร้านในหน้า');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('qr-barcode.vinyl'))->assertRedirect(route('login'));
    }

    public function test_member_without_a_shop_is_offered_to_open_one(): void
    {
        $this->actingAs(User::factory()->create())->get(route('qr-barcode.vinyl'))
            ->assertOk()
            ->assertSee(route('taladsod.register-seller'), false)
            ->assertSee(route('user.seller-apply.index'), false)
            ->assertDontSee('vinyl-config', false)
            ->assertDontSee('vinyl-banner.js', false);
    }

    public function test_owner_gets_only_their_own_shops(): void
    {
        [$owner, $store] = $this->makeSellerWithStore(['store_name' => 'ครัวของฉัน']);
        $market = $this->marketShop($owner);
        [, $other] = $this->makeSellerWithStore(['store_name' => 'ร้านคนอื่น']);
        $this->marketShop(User::factory()->create(), ['shop_name' => 'แผงคนอื่น']);

        $config = $this->signs($owner);

        $this->assertSame(['ครัวของฉัน', 'แผงป้าแดง'], array_column($config['shops'], 'name'));
        $this->assertSame([route('qr.shop', $store->id), route('taladsod.seller', $market->id)], array_column($config['shops'], 'url'));
        $this->assertSame([true, true], array_column($config['shops'], 'live'));
        $this->assertSame(0, $config['pick']);
        $this->assertStringNotContainsString((string) $other->store_slug, json_encode($config));

        // ปุ่มในแผงร้านตลาดฯ เปิดมาที่ร้านตลาดของตัวเองเลย
        $this->assertSame(1, $this->signs($owner, ['shop' => 'market'])['pick']);

        foreach ($config['assets'] as $url) {
            $this->assertFileExists(public_path(ltrim((string) parse_url($url, PHP_URL_PATH), '/')));
        }
    }

    public function test_a_shop_buyers_cannot_see_is_flagged_so_it_cannot_download(): void
    {
        $owner = User::factory()->create();
        $this->marketShop($owner, ['is_suspended' => true]);

        $shop = $this->signs($owner)['shops'][0];

        $this->assertFalse($shop['live']);
        $this->assertNotSame('', $shop['hint']);
    }

    public function test_printed_qr_still_opens_the_shop_after_it_is_renamed(): void
    {
        [$owner, $store] = $this->makeSellerWithStore();
        $printed = $this->signs($owner)['shops'][0]['url'];

        $this->get($printed)->assertRedirect(route('store.show', $store->store_slug));

        $store->forceFill(['store_name' => 'ชื่อใหม่', 'store_slug' => 'new-name-'.$store->id])->save();
        auth()->logout();

        $this->get($printed)->assertRedirect(route('store.show', 'new-name-'.$store->id));
        $this->head($printed)->assertRedirect(route('store.show', 'new-name-'.$store->id));
        $this->get('/s/999999999')->assertNotFound();
        $this->get('/s/abc')->assertNotFound();
    }

    public function test_live_courses_get_the_new_lesson_once(): void
    {
        $this->seed(ClassroomCurriculumSeeder::class);
        $titles = ['ป้ายไวนิลหน้าร้าน: ดาวน์โหลดแล้วส่งร้านพิมพ์', 'ป้ายหน้าร้าน: ให้ลูกค้าสแกนเข้าร้าน e-commerce'];
        $count = fn () => DB::table('classroom_lessons')->whereIn('title', $titles)->count();
        $this->assertSame(2, $count());

        // เว็บที่ลงหลักสูตรไปก่อนแล้ว ยังไม่มีบทนี้
        DB::table('classroom_lessons')->whereIn('title', $titles)->delete();
        $migration = require database_path('migrations/2026_12_30_120000_add_vinyl_banner_lessons.php');
        $migration->up();
        $migration->up();

        $this->assertSame(2, $count());

        foreach (['market-shop' => 'market-shop', 'seller-tools' => 'shop-marketing'] as $course => $book) {
            $lesson = \App\Models\ClassroomLesson::query()->whereIn('title', $titles)
                ->where('course_id', DB::table('classroom_courses')->where('seed_key', $course)->value('id'))->firstOrFail();
            $screen = $lesson->screen();
            $this->assertNotNull($screen, "บทของ {$course} ไม่มีภาพหน้าจอ");

            // บทเรียนต้องพาไปคู่มือของร้านแบบเดียวกัน
            $topic = app(\App\Services\Classroom\ClassroomGuideCatalog::class)->topicForRoute($screen['route'], $screen['guide']);
            $this->assertSame($book, $topic['guide'] ?? null);
        }
    }
}
