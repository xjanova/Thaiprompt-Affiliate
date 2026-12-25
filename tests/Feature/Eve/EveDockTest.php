<?php

namespace Tests\Feature\Eve;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * ปิดปุ่มลอยน้อง Eve แล้วย้ายไปอยู่บนแถบเมนูด้านบน (เจ้าของสั่ง 2026-12-24: ตัวลอยบังเนื้อหา)
 * ไม่ใช้ฐานข้อมูล
 */
class EveDockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** ปุ่มลอยมีปุ่มปิดที่แยกจากปุ่มเปิดแชท พร้อมป้ายภาษาไทย และมีทางกลับไปลอย */
    public function test_floating_button_can_be_closed_and_restored(): void
    {
        $html = Blade::render('<x-eve.widget surface="storefront" />');

        $this->assertMatchesRegularExpression('/<button[^>]*class="eve-fab-x"[^>]*aria-label="ปิดปุ่มลอยของ [^"]+"/u', $html);
        $this->assertStringContainsString('EveDock.set(true)', $html);
        $this->assertStringContainsString('EveDock.set(false)', $html);
        $this->assertStringContainsString('class="eve-edge"', $html, 'หน้าที่ไม่มีแถบบนต้องยังมีแท็บให้กดเรียก');

        // ปุ่มซ้อนปุ่มไม่ได้ — กดปิดแล้วแชทจะเปิดด้วย
        preg_match('/<button[^>]*class="eve-fab".*?<\/button>/su', $html, $fab);
        $this->assertNotEmpty($fab);
        $this->assertStringNotContainsString('eve-fab-x', $fab[0]);
    }

    /** เจ้าของสั่ง 2026-12-25: ไม่มีเสียงผู้หญิงจากเซิร์ฟเวอร์ = เงียบ ห้ามใช้เสียงสังเคราะห์ในเครื่อง (ไทยบน Windows เป็นผู้ชาย) */
    public function test_eve_never_uses_the_device_voice(): void
    {
        // สคริปต์ของวิดเจ็ตอยู่ใน stack ของ layout จึงตรวจจากไฟล์ต้นทาง
        $source = file_get_contents(resource_path('views/components/eve/widget.blade.php'));

        $this->assertStringContainsString("route('eve.tts')", $source);
        $this->assertDoesNotMatchRegularExpression('/speechSynthesis|SpeechSynthesisUtterance/i', $source);
    }

    /** หลังบ้านมีไอคอนบนแถบบนถาวรอยู่แล้ว จึงไม่มีปุ่มลอยและปุ่มกลับไปลอย */
    public function test_admin_has_no_floating_button(): void
    {
        $html = Blade::render('<x-eve.widget surface="admin" />');

        $this->assertStringNotContainsString('class="eve-fab', $html);
        $this->assertStringNotContainsString('EveDock.set(', $html);
        $this->assertStringContainsString("'eve-open'", file_get_contents(resource_path('views/components/theme-v4/topbar.blade.php')));
    }

    /** แถบบนของหน้าร้านและของสมาชิก/ผู้ขายมีไอคอน และซ่อนไว้จนกว่าวิดเจ็ตจะเปิดให้เห็น */
    public function test_top_bars_carry_the_icon_hidden_by_default(): void
    {
        foreach (['header', 'member-topbar'] as $bar) {
            $this->assertStringContainsString('<x-eve.dock', file_get_contents(resource_path("views/components/nova/{$bar}.blade.php")), $bar);
        }

        $icon = Blade::render('<x-eve.dock class="nv-ibtn" />');
        $this->assertStringContainsString('style="display:none"', $icon);
        $this->assertStringContainsString('eve-open', $icon);
        $this->assertMatchesRegularExpression('/aria-label="เปิดแชต [^"]+"/u', $icon);
    }
}
