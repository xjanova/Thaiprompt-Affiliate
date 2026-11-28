<?php

namespace Tests\Unit;

use App\Models\SiteSetting;
use PHPUnit\Framework\TestCase;

/**
 * ลิงก์ดาวน์โหลดแอป SmsChecker ที่แอดมินและร้านค้าเห็น
 *
 * 2026-11-21 repo SmsChecker เป็น private: ลิงก์ github.com/xjanova/SmsChecker/releases ตอบ 404
 * ค่าเริ่มต้นจึงเป็น APK ที่ xman4289.com ส่งให้ และค่าเดิมที่บันทึกเป็นลิงก์ GitHub ถือว่าไม่ได้ตั้ง
 *
 * ไม่บูตแอป ไม่แตะ DB
 */
class SmsCheckerAppDownloadUrlTest extends TestCase
{
    public function test_nothing_set_gives_the_xman4289_apk(): void
    {
        $this->assertSame(SiteSetting::SMSCHECKER_APP_DOWNLOAD_URL, $this->urlFor(null));
        $this->assertSame(SiteSetting::SMSCHECKER_APP_DOWNLOAD_URL, $this->urlFor(''));
        $this->assertSame(SiteSetting::SMSCHECKER_APP_DOWNLOAD_URL, $this->urlFor('   '));
        $this->assertStringStartsWith('https://xman4289.com/', SiteSetting::SMSCHECKER_APP_DOWNLOAD_URL);
    }

    public function test_a_saved_github_link_is_treated_as_not_set(): void
    {
        $this->assertSame(SiteSetting::SMSCHECKER_APP_DOWNLOAD_URL, $this->urlFor('https://github.com/xjanova/SmsChecker/releases/latest'));
        $this->assertSame(SiteSetting::SMSCHECKER_APP_DOWNLOAD_URL, $this->urlFor('http://www.github.com/xjanova/SmsChecker/releases'));
    }

    public function test_a_link_the_admin_chose_is_kept(): void
    {
        $this->assertSame('https://cdn.example.com/smschecker.apk', $this->urlFor(' https://cdn.example.com/smschecker.apk '));
    }

    private function urlFor(?string $saved): string
    {
        $setting = new SiteSetting;
        $setting->setRawAttributes(['smschecker_app_download_url' => $saved]);

        return $setting->smsCheckerAppDownloadUrl();
    }
}
