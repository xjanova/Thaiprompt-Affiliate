<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PublicStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ตัวเลขที่โชว์ให้คนทั่วไปเห็นต้องมาจากฐานข้อมูลจริง (เจ้าของสั่ง 2026-12-26)
 *
 * เดิมหน้าสมัครฝังเลขตั้งต้น 8,547 คน / ฿2.8 ล้าน แล้วสุ่มบวกในเบราว์เซอร์ทุก 5 วินาที
 */
class PublicStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // หน้าแรก/หน้ารู้จักเราต้องมีผู้ดูแลระบบก่อน ไม่งั้นเด้งไปหน้าติดตั้ง
        User::factory()->create(['is_super_admin' => true, 'created_at' => now()->subDays(30)]);
        User::factory()->count(4)->create(['created_at' => now()->subDays(3)]);
        User::factory()->count(2)->create(['created_at' => now()->startOfDay()]);

        Cache::forget(PublicStats::CACHE_KEY);

        // คู่มือปิดอยู่ แต่ถ้าเปิดคืนต้องไม่มีเลขแต่งขึ้นกลับมา
        config(['classroom.user_manual_enabled' => true]);
    }

    public function test_counts_come_from_the_database(): void
    {
        $stats = PublicStats::all();

        $this->assertSame(User::count(), $stats['members']);
        $this->assertSame(User::where('created_at', '>=', now()->startOfDay())->count(), $stats['signups_today']);
        $this->assertSame(2, $stats['signups_today']);
        $this->assertSame(6, $stats['signups_7d']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function signupPages(): array
    {
        return [
            'หน้าสมัครปกติ' => ['register'],
            'หน้าสมัครด้วย LINE' => ['line.registration.register'],
        ];
    }

    #[DataProvider('signupPages')]
    public function test_signup_page_shows_the_same_real_numbers_every_time(string $route): void
    {
        $members = number_format(User::count());

        foreach ([1, 2] as $round) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/data-signup-stats.*?สมาชิกทั้งหมด<\/p>\s*<p[^>]*>'.$members.' <span.*?สมัครวันนี้<\/p>\s*<p[^>]*>2 <span/su', $html, "รอบที่ {$round}");
        }

        foreach (['8547', '2847653', 'baseMembers', 'totalEarnings', 'สูงสุดในตลาด', 'ปลอดภัย 100%', '24/7'] as $invented) {
            $this->assertStringNotContainsString($invented, $html);
        }
    }

    public function test_about_page_shows_real_numbers_without_an_unmeasured_uptime(): void
    {
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('สมาชิกใหม่ 7 วันล่าสุด')
            ->assertSee('ร้านค้าที่เปิดอยู่')
            ->assertDontSee('99.9%')
            ->assertDontSee('24/7')
            ->assertDontSee(number_format(User::count()).'+');
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function inventedWikiNumbers(): array
    {
        return [
            'อีคอมเมิร์ซ' => ['ecommerce', ['1,250+', '50,000+', '25,000+', '฿50M+']],
            'ร้านค้า' => ['vendor', ['>847<', '฿12.4M', '18,542']],
            'ความปลอดภัย' => ['security', ['99.99%', '99.97%', '2.4M+', '18,500', '24/7']],
            'นักลงทุน' => ['investor', ['85%+', '>99.9%<', 'Guaranteed']],
            'เทคโนโลยี' => ['technology', ['1,590+', '99.9%']],
            'API' => ['api', ['&lt;100', 'ms average', '>1000<']],
        ];
    }

    /**
     * @param  list<string>  $invented
     */
    #[DataProvider('inventedWikiNumbers')]
    public function test_wiki_does_not_claim_invented_results(string $category, array $invented): void
    {
        $content = $this->getJson(route('wiki.content', ['category' => $category]))->assertOk()->json('content');

        foreach ($invented as $number) {
            $this->assertStringNotContainsString($number, $content);
        }

        if (in_array($category, ['ecommerce', 'vendor'], true)) {
            $this->assertMatchesRegularExpression('/data-wiki-real-stats.*?สมาชิกทั้งหมด<\/div>\s*<h4[^>]*>'.User::count().'<\/h4>/su', $content);
        }
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function sampleDashboards(): array
    {
        return [
            'ซัพพอร์ต' => ['support', 6],
            'โรงแรม' => ['hotel', 3],
            'POS' => ['pos', 2],
            'บัญชี' => ['accounting', 1],
            'ผังสายงาน' => ['mlm-affiliate', 1],
            'ร้านค้า' => ['vendor', 1],
        ];
    }

    #[DataProvider('sampleDashboards')]
    public function test_wiki_sample_dashboards_are_labelled(string $category, int $labels): void
    {
        $content = $this->getJson(route('wiki.content', ['category' => $category]))->assertOk()->json('content');

        $this->assertSame($labels, substr_count($content, 'data-wiki-sample'));
    }
}
