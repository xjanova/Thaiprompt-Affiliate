<?php

namespace Tests\Feature\Eve;

use App\Services\Eve\EveTourCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * น้อง Eve ต้องสอนได้ทุกหน้าของผู้ใช้ ร้านค้า และไรเดอร์
 *
 * เพิ่มหน้าใหม่ใน config/eve_pages.php แล้วเทสต์นี้แดง = เขียนบทสอนใน resources/eve-tours (วิธีเขียนอยู่ใน README.md ที่นั่น)
 */
class EveTourCoverageTest extends TestCase
{
    use BuildsEveMembers;
    use RefreshDatabase;

    /** อยู่ในสมุดแผนที่ แต่เปิดแล้วไม่มีหน้าให้สอน */
    private const NOTHING_TO_TEACH = [
        'app.download',                       // กดแล้วโหลดไฟล์ทันที (สอนอยู่ในบทหน้าแรก)
        'seller.analytics.export',            // โหลดไฟล์ CSV (สอนอยู่ในบทวิเคราะห์ร้าน)
        'chatbot.marketplace.my-rentals',     // พาไป my-rentals.index
        'chatbot.marketplace.my-earnings',    // พาไป owner-dashboard.earnings
        'taladsod.followed-shops',            // ข้อมูลดิบ หน้าจริงอยู่ที่ตลาดไทยพร้อมหน้าแรก
    ];

    /** จอในแอปที่ไม่มีบทสอน พร้อมเหตุผล */
    private const APP_WITHOUT_LESSON = [
        'index',                              // ชื่อนี้มีสองจอ (ต้อนรับ / หน้าหลัก) สอนรวมกันไม่ได้
        'auth', 'agreement', 'terms', 'privacy',   // ทางผ่านและหน้าอ่านอย่างเดียว
        'intro-video', 'webview', 'app-update',    // เต็มจอ ไม่มีปุ่มสอน
        'live', 'live/index', 'live/[id]', 'handover/[source]/[id]', 'tarot', 'tarot/index', 'tarot/reading', 'tarot/select-cards',
        'ekyc', 'ekyc/index', 'ekyc/capture', 'ekyc/face', 'ekyc/processing', 'ekyc/result', 'ekyc/review',
        'wallet-transfer', 'tpix-pay/[reference]', // ปิดไว้ในแอป (นโยบายสโตร์)
        'provider', 'provider/index', 'provider/earnings', 'provider/profile', 'provider/register', 'provider/job/[id]',   // ผู้ให้บริการ ไม่ใช่ผู้ใช้ ร้านค้า หรือไรเดอร์
    ];

    /** คำที่แอปบนสโตร์ห้ามมี (ชุดเดียวกับ thaiprompt/utils/storePolicy.ts) */
    private const APP_FORBIDDEN = '/คอมมิชชั่น|คอมมิชชัน|คอมมิสชั่น|ค่าคอม|ดาวน์ไลน์|ดาวไลน์|อัพไลน์|อัปไลน์|สายงาน|ลูกทีม|แม่ทีม|สร้างทีม|รายได้ไม่จำกัด|เลื่อนขั้น|เลื่อนตำแหน่ง|โบนัสทีม|โบนัสจับคู่|คะแนน\s*PV|คริปโต|โทเคน|โทเค็น|staking|commission|downline|upline|\bMLM\b|\bPV\b|\bTPIX\b/iu';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** @return array<string,true> ชื่อหน้าหรือจอที่มีบทสอน */
    private function taught(string $platform): array
    {
        $out = [];
        foreach (app(EveTourCatalog::class)->forPlatform($platform) as $tour) {
            foreach ($tour['pages'] as $page) {
                $out[$page] = true;
            }
        }

        return $out;
    }

    public function test_every_member_shop_and_rider_page_has_a_lesson(): void
    {
        $taught = $this->taught('web');
        $missing = [];
        foreach (config('eve_pages.pages') as $name => $page) {
            if (empty($page['closed']) && ! isset($taught[$name]) && ! in_array($name, self::NOTHING_TO_TEACH, true)) {
                $missing[] = $name.' ('.$page['title'].')';
            }
        }

        $this->assertSame([], $missing, "หน้าเหล่านี้ยังไม่มีบทสอนใน resources/eve-tours:\n".implode("\n", $missing));
    }

    public function test_every_app_screen_has_a_lesson_or_a_reason(): void
    {
        $taught = $this->taught('app');
        $root = str_replace('\\', '/', base_path('thaiprompt/app')).'/';
        $missing = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace($root, '', str_replace('\\', '/', $file->getPathname()));   // Windows ใช้ \ ปนกับ /
            if (! str_ends_with($path, '.tsx') || preg_match('~(^|/)(_layout|\+not-found)\.tsx$|__tests__~', $path)) {
                continue;
            }
            $screen = preg_replace('~\([^)]*\)/~', '', substr($path, 0, -4));
            if (! isset($taught[$screen]) && ! in_array($screen, self::APP_WITHOUT_LESSON, true)) {
                $missing[] = $screen;
            }
        }

        $this->assertSame([], $missing, "จอเหล่านี้ในแอปยังไม่มีบทสอน:\n".implode("\n", $missing));
    }

    public function test_every_taught_web_page_is_known_to_eve(): void
    {
        $known = config('eve_pages.pages');
        $unknown = array_filter(array_keys($this->taught('web')), fn (string $name) => ! isset($known[$name]) && ! str_ends_with($name, '.html'));

        $this->assertSame([], array_values($unknown), 'มีบทสอนแต่ไม่อยู่ใน config/eve_pages.php แชทของน้อง Eve จะไม่รู้ว่าลูกค้าอยู่หน้าไหน');
    }

    public function test_app_lessons_follow_the_store_policy(): void
    {
        foreach (app(EveTourCatalog::class)->forPlatform('app') as $tour) {
            foreach ($tour['steps'] as $step) {
                $this->assertDoesNotMatchRegularExpression(self::APP_FORBIDDEN, $step['title'].' '.$step['body'], "{$tour['id']} > {$step['id']}");
            }
        }
    }

    public function test_lessons_never_ask_people_to_press_money_or_delete_buttons_for_practice(): void
    {
        // ขั้นแบบ click บังคับให้กดจริงถึงจะไปต่อ → ห้ามใช้กับปุ่มที่ตัดเงิน ลบ หรือส่งคำขอ
        foreach (app(EveTourCatalog::class)->all() as $tour) {
            foreach ($tour['steps'] as $step) {
                if (($step['action'] ?? 'info') === 'click') {
                    $this->assertDoesNotMatchRegularExpression('/^(ลบ|ถอนเงิน|ยืนยันการ|ยืนยันสั่งซื้อ|ชำระเงิน|จ่ายเงิน|ส่งคำขอ)/u', $step['title'], "{$tour['id']} > {$step['id']}");
                }
            }
        }
    }

    public function test_lesson_text_gives_only_the_asked_page_and_stops_at_a_whole_step(): void
    {
        $catalog = app(EveTourCatalog::class);

        $full = $catalog->lessonText('user.wallet.withdraw', 100000);
        $this->assertStringStartsWith('บทสอน: ', $full);
        $this->assertStringContainsString("\n1. ", $full);

        $short = $catalog->lessonText('user.wallet.withdraw', 400);
        $this->assertLessThanOrEqual(400, mb_strlen($short));
        $this->assertStringStartsWith($short."\n", $full, 'ต้องตัดที่ท้ายขั้น ไม่ใช่กลางประโยค');

        $this->assertSame('', $catalog->lessonText('no.such.page'));
        $this->assertSame('', $catalog->lessonText(null));
    }

    public function test_eve_is_on_pages_whose_layout_did_not_have_her(): void
    {
        foreach (['login', 'password.request', 'contact', 'faq', 'about', 'taladsod.home'] as $name) {
            $html = $this->get(route($name))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'x-data="eveWidget()"'), "{$name}: ต้องมีน้อง Eve หนึ่งตัว");
            $this->assertSame(1, substr_count($html, 'function eveWidget()'), "{$name}: ไม่มีสคริปต์ของน้อง Eve กล่องแชทจะค้างเปิดและปิดไม่ได้");
        }

        // หน้าที่ใส่วิดเจ็ตเองอยู่แล้ว ต้องไม่ได้สองตัว
        $this->actingAs($this->eveUser());
        $this->assertSame(1, substr_count($this->get(route('cart.index'))->getContent(), 'x-data="eveWidget()"'));
        $this->assertSame(1, substr_count($this->get(route('gifts.wardrobe'))->getContent(), 'x-data="eveWidget()"'));
    }

    public function test_page_widget_always_comes_before_the_scripts_stack(): void
    {
        // สคริปต์ของน้อง Eve อยู่ใน @push('scripts') ถ้าวางวิดเจ็ตหลัง @stack สคริปต์จะหายเงียบๆ และกล่องแชทค้างเปิด
        $checked = 0;
        foreach (File::allFiles(resource_path('views')) as $file) {
            $blade = $file->getContents();
            $widget = strrpos($blade, '<x-eve.page-widget');
            if ($widget === false) {
                continue;
            }
            $checked++;
            $stack = strrpos($blade, "@stack('scripts')");
            $this->assertTrue($stack !== false && $stack > $widget, $file->getRelativePathname().': <x-eve.page-widget> ต้องอยู่ก่อน @stack(\'scripts\')');
        }
        $this->assertGreaterThanOrEqual(7, $checked);
    }

    public function test_page_with_its_own_lesson_does_not_carry_the_whole_index(): void
    {
        $this->actingAs($this->eveUser());
        $html = $this->get(route('user.wallet.index'))->assertOk()->getContent();

        $this->assertStringContainsString('wallet.index', $html);
        $this->assertStringNotContainsString('order.my-orders', $html);
    }
}
