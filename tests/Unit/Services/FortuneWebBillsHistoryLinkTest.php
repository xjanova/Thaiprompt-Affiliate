<?php

namespace Tests\Unit\Services;

use App\Models\FortuneTellingSetting;
use App\Services\FacebookWebhookService;
use App\Services\FortuneWebLinkService;
use App\Services\LineFortuneService;
use Tests\TestCase;

/**
 * 📚 (2026-11-15) ปุ่ม "ประวัติบนเว็บจันทรา" ในกล่องบิลของบอท
 *
 * เจ้าของสั่ง: "มันควรเห็นบิลกันหมด … ถามในแพลตฟอร์มอื่น ก็มีปุ่มเด้งให้ไปดูที่เว็บก็ได้"
 * บิลที่ซื้อบนเว็บจันทราอยู่คนละฐานข้อมูล บอทมองไม่เห็น — เคสจริง: ลูกค้า LINE ขอบิล
 * ได้บิลเก่าเดือน ก.ค. แล้วบอกว่า "อันนี้ไม่ใช่ของวันนี้"
 *
 * ใช้ settings ที่ยังไม่ save — ไม่แตะฐานข้อมูล
 */
class FortuneWebBillsHistoryLinkTest extends TestCase
{
    private const LINE_USER = 'Ub6363e128463d3ea8178629fff510067';

    private const PSID = '24680135792468013';

    private const WEB = 'https://xn--82c4af5bzdj.online';

    private function settings(array $attributes = []): FortuneTellingSetting
    {
        $model = new FortuneTellingSetting;
        $model->forceFill($attributes);

        return $model;
    }

    private function service(array $attributes = []): FortuneWebLinkService
    {
        return new FortuneWebLinkService($this->settings($attributes));
    }

    public function test_history_path_is_accepted_by_the_gateway_path_rule(): void
    {
        // path ที่ไม่ผ่าน regex นี้จะถูกตัดทิ้งเงียบ ๆ ตอนสร้าง token แล้วลูกค้าไปโผล่หน้าอื่น
        $this->assertMatchesRegularExpression(
            FortuneWebLinkService::TO_PATH_REGEX,
            FortuneWebLinkService::WEB_HISTORY_PATH,
        );
    }

    public function test_line_gets_a_plain_link_while_the_web_button_switch_is_off(): void
    {
        // prod ตอนนี้: enable_web_fortune_button = false → gateway ปฏิเสธ Magic Link ของ LINE
        //   ถ้าแจก Magic Link ไป ลูกค้ากดแล้วเจอหน้า error — ต้องเป็น URL ตรง
        $url = $this->service(['enable_web_fortune_button' => false, 'facebook_web_only' => true])
            ->billsHistoryUrl('line', self::LINE_USER);

        $this->assertSame(self::WEB.'/account/history', $url);
    }

    public function test_line_gets_a_magic_link_once_the_switch_is_on(): void
    {
        $svc = $this->service(['enable_web_fortune_button' => true]);

        $url = $svc->billsHistoryUrl('line', self::LINE_USER);

        $this->assertStringStartsWith(url('/web-fortune/go').'?tk=', $url);
        $payload = $svc->verifyToken(substr($url, strpos($url, '?tk=') + 4));
        $this->assertSame('line', $payload['p']);
        $this->assertSame(self::LINE_USER, $payload['u']);
        $this->assertSame('/account/history', $payload['to']);
    }

    public function test_facebook_gets_a_magic_link_under_web_only_mode(): void
    {
        $svc = $this->service(['enable_web_fortune_button' => false, 'facebook_web_only' => true]);

        $url = $svc->billsHistoryUrl('facebook', self::PSID, 7);

        $payload = $svc->verifyToken(substr($url, strpos($url, '?tk=') + 4));
        $this->assertSame('facebook', $payload['p']);
        $this->assertSame(self::PSID, $payload['u']);
        $this->assertSame('/account/history', $payload['to']);
        $this->assertSame(7, $payload['pg']);
    }

    public function test_unknown_platform_or_missing_id_never_gets_a_magic_link(): void
    {
        $svc = $this->service(['enable_web_fortune_button' => true, 'facebook_web_only' => true]);

        // Telegram ไม่อยู่ใน ALLOWED_PLATFORMS — token ที่ออกให้จะ verify ไม่ผ่าน
        $this->assertSame(self::WEB.'/account/history', $svc->billsHistoryUrl('telegram', 'tg_12345'));
        $this->assertSame(self::WEB.'/account/history', $svc->billsHistoryUrl('line', ''));
    }

    public function test_web_base_url_follows_the_configured_sso_url(): void
    {
        $this->assertSame(self::WEB, $this->service()->webBaseUrl());

        $this->assertSame(
            'https://staging.example.test:8443',
            $this->service(['web_fortune_sso_url' => 'https://staging.example.test:8443/auth/thaiprompt/redirect'])->webBaseUrl(),
        );
    }

    public function test_web_base_url_falls_back_when_the_setting_is_not_a_web_url(): void
    {
        foreach (['javascript:alert(1)', 'not a url', '//evil.example/x', 'ftp://files.example/x'] as $bad) {
            $this->assertSame(self::WEB, $this->service(['web_fortune_sso_url' => $bad])->webBaseUrl(), $bad);
        }
    }

    public function test_line_bill_list_carries_a_web_history_button(): void
    {
        $line = new LineFortuneService($this->settings());
        $bills = [[
            'ref' => 'FTU-260725-U2195',
            'date' => '25/07/2026 10:11',
            'amount' => '99.42',
            'type_label' => '👑 ไพ่เต็มสำรับ Celtic',
            'question_preview' => '',
        ]];
        $url = self::WEB.'/account/history';

        $bubble = $line->buildMyBillsFlexMessage($bills, $url);

        $this->assertSame($url, $this->footerUri($bubble));
        // ไม่มีลิงก์ = กล่องเดิมทุกอย่าง (ไม่มี footer)
        $this->assertArrayNotHasKey('footer', $line->buildMyBillsFlexMessage($bills));
        $this->assertSame($line->buildMyBillsFlexMessage($bills)['body'], $bubble['body']);
    }

    public function test_line_empty_bill_box_carries_a_web_history_button(): void
    {
        $line = new LineFortuneService($this->settings());
        $url = self::WEB.'/account/history';

        $bubble = $line->buildMyBillsEmptyFlexMessage('📚 ยังไม่มีบิลคำทำนายในประวัติของคุณค่ะ', $url);

        $this->assertSame($url, $this->footerUri($bubble));
        $this->assertSame('📚 ยังไม่มีบิลคำทำนายในประวัติของคุณค่ะ', $bubble['body']['contents'][0]['text']);
    }

    public function test_line_drops_the_button_for_links_line_would_reject(): void
    {
        $line = new LineFortuneService($this->settings());

        // uri action ที่ไม่ใช่ http(s) หรือยาวเกิน 1000 ตัว ทำให้ LINE ปฏิเสธ Flex ทั้งกล่อง
        foreach (['', 'javascript:alert(1)', 'line://nv/chat', self::WEB.'/'.str_repeat('a', 1000)] as $bad) {
            $this->assertArrayNotHasKey('footer', $line->buildMyBillsFlexMessage([], $bad), $bad);
        }
    }

    public function test_button_wording_is_not_treated_as_money_talk_on_facebook(): void
    {
        // ด่าน FB web-only บล็อกทั้งการ์ดถ้าข้อความ/ป้ายปุ่มมีคำเรื่องเงิน — ปุ่มนี้ต้องผ่าน
        $manager = file_get_contents(app_path('Services/FortuneChannelManager.php'));
        $this->assertSame(1, preg_match("/\\\$hint = '([^']+)';/u", $manager, $hint));
        $this->assertSame(1, preg_match("/'type' => 'web_url', 'title' => '([^']+)'/u", $manager, $title));

        $this->assertFalse(FacebookWebhookService::containsMoneyText($hint[1]));
        $this->assertFalse(FacebookWebhookService::containsMoneyText($title[1]));
        // ป้ายปุ่มของ Facebook ยาวได้ไม่เกิน 20 ตัว
        $this->assertLessThanOrEqual(20, mb_strlen($title[1]));
        // URL ปลายทางต้องไม่เข้าข่ายลิงก์จ่ายเงิน
        $this->assertSame(0, preg_match(FacebookWebhookService::FB_WEB_ONLY_MONEY_URL_PATTERN, self::WEB.'/account/history'));
    }

    /** ดึง uri ของปุ่มท้ายกล่อง Flex */
    private function footerUri(array $bubble): ?string
    {
        foreach ($bubble['footer']['contents'] ?? [] as $node) {
            if (($node['action']['type'] ?? null) === 'uri') {
                return $node['action']['uri'];
            }
        }

        return null;
    }
}
