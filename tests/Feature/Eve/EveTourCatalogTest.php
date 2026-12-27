<?php

namespace Tests\Feature\Eve;

use App\Http\Controllers\EveAssistantController;
use App\Services\Eve\EveActor;
use App\Services\Eve\EveConfig;
use App\Services\Eve\EveTourCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * 🎓 บทสอนการใช้งานของน้อง Eve (สปอตไลต์) + กฎ "ห้ามอีโมจิ" (เจ้าของสั่ง 2026-12-20)
 *
 * ตรวจทุกไฟล์ใน resources/eve-tours:
 *   - รูปแบบถูก, id ไม่ซ้ำ, หน้าเว็บที่อ้างมีอยู่จริง (ชื่อ route)
 *   - เป้าบนเว็บ (target.web) มี data-tour="..." อยู่ใน view จริง — บทสอนชี้ไปจุดที่ไม่มี = มือใหม่หลงทาง
 *   - ไม่มีอีโมจิในข้อความใดๆ
 * ไม่ใช้ฐานข้อมูล
 */
class EveTourCatalogTest extends TestCase
{
    private const EMOJI = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}]/u';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** @return array<string,array<string,mixed>> ชื่อไฟล์ => บทสอนดิบ */
    private function tourFiles(): array
    {
        $out = [];
        foreach (glob(resource_path('eve-tours').'/*/*.json') ?: [] as $file) {
            $rel = str_replace(resource_path().'/', '', $file);
            $json = json_decode((string) file_get_contents($file), true);
            $this->assertIsArray($json, "{$rel}: JSON อ่านไม่ได้");
            $out[$rel] = $json;
        }

        return $out;
    }

    /** data-tour ทุกตัวที่มีอยู่ใน view */
    private function viewTargets(): array
    {
        $keys = [];
        foreach (File::allFiles(resource_path('views')) as $f) {
            if (! str_ends_with($f->getFilename(), '.blade.php')) {
                continue;
            }
            if (preg_match_all('/data-tour="([^"]+)"/', $f->getContents(), $m)) {
                foreach ($m[1] as $k) {
                    $keys[$k] = true;
                }
            }
        }

        return $keys;
    }

    public function test_every_tour_file_is_valid_and_ids_are_unique(): void
    {
        $files = $this->tourFiles();
        $this->assertNotEmpty($files, 'ต้องมีบทสอนอย่างน้อย 1 เรื่อง');

        $ids = [];
        foreach ($files as $rel => $tour) {
            $this->assertSame([], EveTourCatalog::problems($tour), "{$rel}: ".implode(', ', EveTourCatalog::problems($tour)));
            $this->assertArrayNotHasKey($tour['id'], $ids, "{$rel}: id ซ้ำกับ ".($ids[$tour['id']] ?? ''));
            $ids[$tour['id']] = $rel;
            // โฟลเดอร์ = กลุ่ม (หาไฟล์ง่าย)
            $this->assertSame(explode('/', $rel)[1], $tour['group'], "{$rel}: group ต้องตรงกับชื่อโฟลเดอร์");
        }

        // โหลดผ่าน service แล้วต้องได้ครบทุกไฟล์ (ไม่มีไฟล์ไหนถูกข้ามเงียบๆ)
        $this->assertCount(count($files), app(EveTourCatalog::class)->all());
    }

    public function test_web_pages_named_by_tours_are_real_routes(): void
    {
        foreach ($this->tourFiles() as $rel => $tour) {
            foreach ($tour['pages']['web'] ?? [] as $name) {
                $this->assertTrue(Route::has($name), "{$rel}: ไม่มี route ชื่อ {$name}");
            }
        }
    }

    public function test_every_web_target_exists_in_a_view(): void
    {
        $have = $this->viewTargets();
        $missing = [];
        foreach ($this->tourFiles() as $rel => $tour) {
            foreach ($tour['steps'] as $step) {
                $key = $step['target']['web'] ?? null;
                $platforms = $step['platforms'] ?? EveTourCatalog::PLATFORMS;
                if ($key && in_array('web', $platforms, true) && ! isset($have[$key])) {
                    $missing[] = "{$rel} > {$step['id']} > {$key}";
                }
            }
        }
        $this->assertSame([], $missing, "เป้าที่ไม่มี data-tour ในหน้าเว็บ:\n".implode("\n", $missing));
    }

    public function test_every_app_target_exists_in_the_app_code(): void
    {
        // แอป (thaiprompt/) ชี้เป้าด้วย <TourTarget id="..."> — บทสอนชี้ไปจุดที่ไม่มีในแอป = การ์ดลอยกลางจอ ไม่มีสปอตไลต์
        $have = [];
        // ไม่เข้า node_modules ตั้งแต่แรก (ไล่ทั้งโฟลเดอร์แล้วค่อยคัดทิ้ง = ช้าเป็นนาที) · จุดชี้จำลองใน __tests__ ไม่นับ
        $files = Finder::create()->files()->name('*.tsx')->in(base_path('thaiprompt'))->exclude(['node_modules', '__tests__']);
        foreach ($files as $f) {
            if (preg_match_all('/<TourTarget[^>]*?\bid="([^"]+)"/s', $f->getContents(), $m)) {
                foreach ($m[1] as $k) {
                    $have[$k] = true;
                }
            }
        }

        $missing = [];
        foreach ($this->tourFiles() as $rel => $tour) {
            $runsInApp = ! empty($tour['pages']['app'] ?? []);
            foreach ($tour['steps'] as $step) {
                $platforms = $step['platforms'] ?? EveTourCatalog::PLATFORMS;
                $key = $step['target']['app'] ?? null;
                if ($key && in_array('app', $platforms, true) && ! isset($have[$key])) {
                    $missing[] = "{$rel} > {$step['id']} > {$key}";
                }
                // ขั้นที่มีเป้าบนเว็บแต่ไม่มีเป้าในแอป ต้องระบุว่าเป็นของเว็บเท่านั้น
                if ($runsInApp && ! $key && ! empty($step['target']['web']) && in_array('app', $platforms, true)) {
                    $missing[] = "{$rel} > {$step['id']}: web-only step needs \"platforms\": [\"web\"] or target.app";
                }
            }
        }
        $this->assertSame([], $missing, implode("\n", $missing));
    }

    public function test_tour_text_has_no_emoji(): void
    {
        foreach ($this->tourFiles() as $rel => $tour) {
            $texts = [$tour['title'], $tour['summary'] ?? ''];
            foreach ($tour['steps'] as $s) {
                $texts[] = $s['title'];
                $texts[] = $s['body'];
                foreach ([...array_values($s['override'] ?? []), $s['training'] ?? [], $s['training']['app'] ?? []] as $o) {
                    $texts[] = $o['title'] ?? '';
                    $texts[] = $o['body'] ?? '';
                }
            }
            foreach ($texts as $t) {
                $this->assertDoesNotMatchRegularExpression(self::EMOJI, $t, "{$rel}: มีอีโมจิใน \"{$t}\"");
            }
        }
    }

    public function test_platform_filter_keeps_shared_text_and_uses_platform_targets(): void
    {
        $dir = sys_get_temp_dir().'/eve-tours-'.uniqid();
        mkdir($dir.'/order', 0777, true);
        file_put_contents($dir.'/order/cart.json', json_encode([
            'id' => 'order.cart', 'group' => 'order', 'title' => 'ตะกร้า', 'summary' => 's',
            'pages' => ['web' => ['cart.index'], 'app' => ['cart']],
            'steps' => [
                ['id' => 'a', 'title' => 'ร่วม', 'body' => 'ข้อความเดียวกัน', 'target' => ['web' => 'cart.list', 'app' => 'cart.list']],
                ['id' => 'b', 'title' => 'เว็บเท่านั้น', 'body' => 'x', 'target' => ['web' => 'cart.coupon'], 'platforms' => ['web'], 'action' => 'input'],
                ['id' => 'c', 'title' => 'ปุ่ม', 'body' => 'เว็บ', 'target' => ['web' => 'cart.pay', 'app' => 'cart.pay'], 'action' => 'click',
                    'override' => ['app' => ['body' => 'แอป']]],
            ],
        ], JSON_UNESCAPED_UNICODE));

        $catalog = new EveTourCatalog($dir);

        $web = $catalog->forPlatform('web');
        $this->assertCount(3, $web[0]['steps']);
        $this->assertSame('cart.coupon', $web[0]['steps'][1]['target']);
        $this->assertSame('เว็บ', $web[0]['steps'][2]['body']);

        $app = $catalog->forPlatform('app');
        $this->assertSame(['a', 'c'], array_column($app[0]['steps'], 'id'));
        $this->assertSame('ข้อความเดียวกัน', $app[0]['steps'][0]['body'], 'ข้อความต้องใช้ชุดเดียวกับเว็บ');
        $this->assertSame('แอป', $app[0]['steps'][1]['body']);
        $this->assertSame(['cart'], $app[0]['pages']);

        $this->assertCount(1, $catalog->forRoute('cart.index'));
        $this->assertSame([], $catalog->forRoute('checkout.index'));
        $this->assertSame([], $catalog->forRoute(null));
        $this->assertSame([], $catalog->forPlatform('desktop'));

        File::deleteDirectory($dir);
    }

    public function test_broken_tour_file_is_skipped_not_fatal(): void
    {
        $dir = sys_get_temp_dir().'/eve-tours-'.uniqid();
        mkdir($dir.'/shop', 0777, true);
        file_put_contents($dir.'/shop/bad.json', '{not json');
        file_put_contents($dir.'/shop/nosteps.json', json_encode(['id' => 'x', 'group' => 'shop', 'title' => 't', 'pages' => ['web' => ['a']], 'steps' => []]));

        $this->assertSame([], (new EveTourCatalog($dir))->all());
        File::deleteDirectory($dir);

        $ok = ['id' => 'x', 'group' => 'signup', 'title' => 't', 'pages' => ['web' => ['register']], 'steps' => [['id' => 'a', 'title' => 't', 'body' => 'b']]];
        $this->assertSame([], EveTourCatalog::problems($ok + ['autostart' => 'referral']));
        $this->assertContains('bad autostart', EveTourCatalog::problems($ok + ['autostart' => 'sometimes']));
    }

    public function test_referral_signup_pages_start_teaching_by_themselves(): void
    {
        // เจ้าของสั่ง: หน้าสมัครจากลิงก์แนะนำ น้อง Eve สอนเองเสมอ (กดยกเลิกได้)
        $auto = collect(app(EveTourCatalog::class)->forPlatform('web'))->pluck('autostart', 'id');
        $this->assertSame('always', $auto['signup.line-invite'] ?? null);
        $this->assertSame('referral', $auto['signup.register'] ?? null);
        // แอปไม่ได้รับค่านี้ (แอปตัดสินเองตอนทำชั้นสอนของแอป)
        $this->assertNull(collect(app(EveTourCatalog::class)->forPlatform('app'))->firstWhere('id', 'signup.register')['autostart'] ?? null);
    }

    public function test_api_serves_tours_for_the_app(): void
    {
        $res = $this->getJson('/api/v1/eve/tours?platform=app')->assertOk()->assertJsonPath('success', true);
        $res->assertJsonPath('data.platform', 'app');
        $this->assertIsString($res->json('data.version'));
        $this->assertSame(EveTourCatalog::GROUPS, $res->json('data.groups'));

        $web = $this->getJson('/api/v1/eve/tours?platform=web')->assertOk();
        $this->assertSame(count(app(EveTourCatalog::class)->forPlatform('web')), count($web->json('data.tours')));

        // แพลตฟอร์มแปลก → ถือเป็นแอป
        $this->getJson('/api/v1/eve/tours?platform=hack')->assertOk()->assertJsonPath('data.platform', 'app');
    }

    public function test_tour_component_embeds_catalog_and_engine(): void
    {
        $html = (string) $this->blade('<x-eve.tour />');
        $this->assertStringContainsString('window.__EVE_TOURS__', $html);
        $this->assertStringContainsString('eve/eve-tour.js', $html);
        $this->assertStringContainsString('id="eve-tour-ava"', $html);
        $this->assertFileExists(public_path('eve/eve-tour.js'));

        // ผู้เยี่ยมชม/ลูกค้า ไม่เห็นเมนูหลังร้านในสารบัญ (เช่น POS / API Key)
        $this->assertStringNotContainsString('"shop.dashboard"', $html);
        $this->assertStringNotContainsString('API Key', $html);
    }

    public function test_widget_keeps_avatar_styles_outside_the_tour_template(): void
    {
        // prod 2026-12-20: x-eve.tour มาก่อนอวาตาร์ตัวแรก → <style> แบบ @once ของอวาตาร์ไปอยู่ใน <template>
        // เบราว์เซอร์ไม่ใช้สไตล์ใน template → ไอคอน Eve ใหญ่ผิดรูป ตาหายทุกหน้า
        $html = (string) $this->blade('<x-eve.widget surface="storefront" />');
        $style = strpos($html, '.eve-ava{');
        $tplOpen = strpos($html, '<template id="eve-tour-ava">');
        $this->assertNotFalse($style, 'ต้องมีสไตล์อวาตาร์');
        $this->assertNotFalse($tplOpen, 'ต้องมี template อวาตาร์ของโหมดสอน');
        $this->assertLessThan($tplOpen, $style, 'สไตล์อวาตาร์ต้องอยู่ก่อนและนอก template ของโหมดสอน');
        $tplBody = substr($html, $tplOpen, strpos($html, '</template>', $tplOpen) - $tplOpen);
        $this->assertStringNotContainsString('<style', $tplBody);
    }

    public function test_strip_emoji_removes_pictographs_and_keeps_thai(): void
    {
        $this->assertSame('ได้เลยค่ะ เจอ 3 รายการ', EveAssistantController::stripEmoji('ได้เลยค่ะ 😊 เจอ 3 รายการ ✨🛍️'));
        $this->assertSame("บรรทัดแรก\nบรรทัดสอง", EveAssistantController::stripEmoji("บรรทัดแรก 🌸\nบรรทัดสอง 🙏"));
        $this->assertSame('ราคา ฿1,250 (ลด 10%)', EveAssistantController::stripEmoji('ราคา ฿1,250 (ลด 10%)'));
    }

    public function test_persona_forbids_emoji_and_filler_for_every_style(): void
    {
        foreach (array_keys(EveConfig::PERSONALITIES) as $style) {
            Cache::put('eve:config:v1', ['eve_personality' => $style], 60);
            foreach ([EveActor::TIER_CUSTOMER, EveActor::TIER_SELLER, EveActor::TIER_ADMIN] as $tier) {
                $block = EveConfig::personaBlock($tier);
                $this->assertStringContainsString('ห้ามใช้อีโมจิ', $block, "{$style}/{$tier}");
                $this->assertStringContainsString('คำฟุ่มเฟือย', $block, "{$style}/{$tier}");
                $this->assertDoesNotMatchRegularExpression(self::EMOJI, $block, "{$style}/{$tier}: persona ต้องไม่มีอีโมจิเป็นตัวอย่าง");
                $this->assertStringNotContainsString('อิโมจิไม่เกิน', $block);
            }
        }
    }

    /**
     * เจ้าของสั่ง 2026-12-21: ระหว่างโหมดสอนหน้าสมัคร ต้องกดปุ่มสมัครด้วย LINE ได้เสมอ
     * ปุ่มติด data-tour-pass → ตัวขับส่งการกดบนฉากมืดต่อให้ปุ่มนั้น
     */
    public function test_line_signup_buttons_stay_clickable_during_a_tour(): void
    {
        $register = file_get_contents(resource_path('views/auth/register.blade.php'));
        $this->assertStringContainsString('data-tour="signup.line-button" data-tour-pass', $register);
        $this->assertStringContainsString('data-tour="signup.line-alt" data-tour-pass', $register);
        $this->assertStringContainsString('onclick="addLineFriend(event)" data-tour-pass', $register);

        $invite = file_get_contents(resource_path('views/line/registration/register.blade.php'));
        $this->assertStringContainsString('data-tour="signup.line-invite.line-button" data-tour-pass', $invite);
        $this->assertStringContainsString('<a href="{{ $addFriendUrl }}" data-tour-pass', $invite);

        $engine = file_get_contents(public_path('eve/eve-tour.js'));
        $this->assertStringContainsString("closest('[data-tour-pass]')", $engine);
        $this->assertStringContainsString('passAt: function', $engine);
        // ขั้นไม่บังคับที่หน้านั้นไม่มี ต้องถูกตัดก่อนเริ่ม ไม่ให้ผู้เรียนรอขั้นละ 2.5 วิ
        $this->assertStringContainsString('tour = fitToPage(tour);', $engine);
    }
}
