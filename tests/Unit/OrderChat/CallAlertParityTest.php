<?php

namespace Tests\Unit\OrderChat;

use App\Services\OrderChat\ShopCallReach;
use PHPUnit\Framework\TestCase;

/**
 * ช่องแจ้งเตือนสายเข้าต้องสะกดตรงกันทั้งเซิร์ฟเวอร์และแอป
 *
 * ไม่ตรง = Android ไม่รู้จักช่อง → สายเข้าเงียบ หรือเครื่องอื่นดังต่อหลังมีคนรับแล้ว โดยไม่มีข้อผิดพลาดให้เห็น
 */
class CallAlertParityTest extends TestCase
{
    public function test_app_and_server_use_the_same_call_channels(): void
    {
        $root = dirname(__DIR__, 3);
        $app = (string) file_get_contents($root.'/thaiprompt/constants/callAlert.ts');

        $this->assertStringContainsString("CALL_CHANNEL_ID = '".ShopCallReach::RINGTONE['channel']."'", $app);
        $this->assertStringContainsString("CALL_DONE_CHANNEL_ID = '".ShopCallReach::SILENT['channel']."'", $app);
        $this->assertStringContainsString('`'.str_replace('7', '${callId}', ShopCallReach::pushTag(7)).'`', $app);

        // ไฟล์เสียงของช่องต้องอยู่ในตัวแอป (app.json ฝังไฟล์ตอน build)
        $this->assertSame(1, preg_match("/CALL_SOUND = '([\w.]+)'/", $app, $sound));
        $this->assertSame(ShopCallReach::RINGTONE['sound'], $sound[1]);
        $this->assertFileExists($root.'/thaiprompt/assets/sounds/'.$sound[1]);
        $this->assertStringContainsString('./assets/sounds/'.$sound[1], (string) file_get_contents($root.'/thaiprompt/app.json'));
    }
}
