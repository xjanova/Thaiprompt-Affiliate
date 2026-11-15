<?php

namespace Tests\Feature;

use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\FortuneWebHandoff;
use App\Models\UniquePaymentAmount;
use App\Services\Fortune\FortuneBotMode;
use App\Services\Fortune\FortunePageContext;
use App\Services\Fortune\WebHandoffCopy;
use App\Services\Fortune\WebShortcut;
use App\Services\FortuneConversationService;
use App\Services\FortuneWebLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 🧭 (2026-11-15) ทางลัดพาลูกค้า FB ไปหน้าเว็บจันทราที่ตรงเรื่อง
 *
 * ล็อกกติกา:
 *  1. คำที่ลูกค้าพิมพ์ → ปลายทางถูกหน้า (ตัวเฉพาะชนะตัวกว้าง)
 *  2. ข้อความดูดวง/ราคาเดิม ไม่โดนทางลัดแย่ง
 *  3. ผ่าน processMessage จริง: ได้กล่อง ปุ่มแรกลิงก์เข้าระบบไปหน้านั้น + ปุ่มเข้าห้อง · ไม่มีบิล
 *  4. ข้อความกล่อง/ป้ายปุ่มไม่มีคำต้องห้าม · ป้ายปุ่ม ≤ 20 · path ผ่าน regex ของ token
 */
class FbWebShortcutTest extends TestCase
{
    use RefreshDatabase;

    private const PSID = '61550000000077';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        \App\Models\User::factory()->create()->forceFill(['facebook_psid' => self::PSID])->save();
    }

    protected function tearDown(): void
    {
        FortunePageContext::forget();
        FortuneTellingSetting::clearSettingsCache();

        parent::tearDown();
    }

    private function webOnly(): FortuneTellingSetting
    {
        FortuneTellingSetting::clearSettingsCache();
        $settings = FortuneTellingSetting::getSettings();
        $settings->forceFill([
            'fortune_bot_mode' => FortuneBotMode::MODE_DAILY,
            'facebook_web_only' => true,
            'enable_web_fortune_button' => false,
            'enable_ai_chat' => false,
        ])->save();
        FortuneTellingSetting::clearSettingsCache();

        return FortuneTellingSetting::getSettings();
    }

    private function tokenTo(string $url): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $payload = app(FortuneWebLinkService::class)->verifyToken($q['tk'] ?? null);
        $this->assertIsArray($payload, 'token ต้อง verify ผ่าน');

        return $payload['to'] ?? null;
    }

    public static function shortcutTexts(): array
    {
        return [
            'อ่านคำทำนายย้อนหลัง' => ['อยากอ่านคำทำนายย้อนหลังค่ะ', 'history'],
            'ดูดวงย้อนหลัง' => ['ดูดวงย้อนหลังได้ไหมคะ', 'history'],
            'ประวัติดูดวง' => ['ประวัติดูดวง', 'history'],
            'ผลทำนายเก่า' => ['ขอผลทำนายเก่าหน่อย', 'history'],
            'แชทเก่า' => ['ขอดูแชทย้อนหลัง', 'chats'],
            'สายงาน' => ['สายงาน', 'team'],
            'ดาวน์ไลน์ (มีคำว่าไลน์)' => ['ดูดาวน์ไลน์ของฉัน', 'team'],
            'ลิงก์แนะนำ' => ['ขอลิ้งค์แนะนำหน่อยค่ะ', 'team'],
            'ค่าคอม' => ['ค่าคอมเข้ายัง', 'commissions'],
            'เติมเงิน' => ['เติมเงิน', 'topup'],
            'เติมเครดิตยังไง' => ['เติมเครดิตยังไงคะ', 'topup'],
            'เติมแล้วไม่เข้า' => ['เติมเงินแล้วยังไม่เข้า', 'topups'],
            'ประวัติการเติม' => ['ประวัติการเติมเงิน', 'topups'],
            'ยอดเครดิต' => ['เครดิตเหลือเท่าไหร่', 'wallet'],
            'wallet' => ['wallet', 'wallet'],
            'แก้วันเกิด' => ['แก้วันเกิดค่ะ', 'profile'],
            'โหลดแอป' => ['มีแอปไหมคะ', 'app'],
        ];
    }

    #[DataProvider('shortcutTexts')]
    public function test_คำของลูกค้าได้ปลายทางถูกหน้า(string $text, string $key): void
    {
        $this->assertSame($key, WebShortcut::match($text)['key'] ?? null, $text);
    }

    public static function notShortcutTexts(): array
    {
        return [
            ['ดูดวง'], ['ราคาเท่าไหร่'], ['ขอเลขบัญชี'], ['โอนแล้วค่ะ'], ['ดูดวงความรัก'], ['สวัสดีค่ะ'], ['ขอไอดีไลน์'],
            // เล่าเรื่องยาว ๆ ที่บังเอิญมีคำว่า "ย้อนหลัง" ไม่ใช่การขอไปหน้าเว็บ
            ['ครั้งก่อนแม่หมอทักว่าจะเจอคนใหม่ ตอนนี้ย้อนหลังไปคิดแล้วก็จริงนะคะ แต่เขายังไม่ทักมาเลยค่ะ ทำยังไงดี'],
        ];
    }

    #[DataProvider('notShortcutTexts')]
    public function test_ข้อความอื่นไม่โดนทางลัดแย่ง(string $text): void
    {
        $this->assertNull(WebShortcut::match($text), $text);
    }

    public function test_ทุกปลายทาง_path_ผ่าน_token_ป้ายสั้น_และข้อความไม่มีคำต้องห้าม(): void
    {
        foreach (array_keys(WebShortcut::DESTINATIONS) as $key) {
            $dest = WebShortcut::get($key);
            $this->assertMatchesRegularExpression(FortuneWebLinkService::TO_PATH_REGEX, $dest['path'], $key);
            $this->assertLessThanOrEqual(WebShortcut::LABEL_MAX, mb_strlen($dest['label']), "ป้ายปุ่ม {$dest['label']} ยาวเกิน 20");
            $this->assertDoesNotMatchRegularExpression(WebHandoffCopy::REPLY_FORBIDDEN_REGEX, WebShortcut::boxText($dest), $key);
            $this->assertDoesNotMatchRegularExpression(WebHandoffCopy::REPLY_FORBIDDEN_REGEX, $dest['label'], $key);
        }
    }

    #[DataProvider('shortcutTexts')]
    public function test_ผ่านบอทจริง_ได้ปุ่มเข้าหน้านั้นและไม่มีบิล(string $text, string $key): void
    {
        $settings = $this->webOnly();
        $res = (new FortuneConversationService($settings))->setPlatform('facebook')
            ->processMessage(self::PSID, $text, ['name' => 'สมศรี']);

        $this->assertSame('transfer_box', $res['action'] ?? null, $text);
        $this->assertTrue((bool) ($res['web_only_gate'] ?? false));
        $this->assertSame($key, $res['web_shortcut'] ?? null, $text);

        $buttons = $res['fb_template']['attachment']['payload']['buttons'];
        $this->assertSame(WebShortcut::get($key)['path'], $this->tokenTo($buttons[0]['url']), "{$text}: ปุ่มแรกต้องไปหน้าที่ขอ");
        $this->assertSame(WebHandoffCopy::LABEL_WEB_ROOM, $buttons[1]['title']);
        $this->assertSame('/chat', $this->tokenTo($buttons[1]['url']));

        $this->assertSame(0, FortuneReading::count(), 'ห้ามสร้างบิล/reading');
        $this->assertSame(0, UniquePaymentAmount::count(), 'ห้ามจองยอดโอน');
        $this->assertSame(0, FortuneWebHandoff::count(), 'ทางลัดไม่ออกแถว handoff');
    }

    public function test_สร้างลิงก์ไม่ได้_ตกไปกล่องพาไปห้องแบบ_fail_closed(): void
    {
        $settings = $this->webOnly();
        $this->mock(FortuneWebLinkService::class, function ($m) {
            $m->shouldReceive('isEnabledFor')->andReturn(false);
        });

        $res = (new FortuneConversationService($settings))->setPlatform('facebook')
            ->processMessage(self::PSID, 'เติมเงิน', ['name' => 'สมศรี']);

        $this->assertSame('transfer_box', $res['action'] ?? null);
        $this->assertArrayNotHasKey('web_shortcut', $res);
        $this->assertTrue((bool) ($res['fail_closed'] ?? false));
        $this->assertSame(0, FortuneReading::count());
    }
}
