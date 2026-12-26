<?php

namespace Tests\Feature\Shop;

use App\Models\Setting;
use App\Support\IntroClip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 🎬 (2026-09-27) คลิปแนะนำแอป (น้องพร้อม) — แอปเปิด /app/intro ใน WebView ครั้งเดียวต่อ version
 *
 * owner: "ทำคลิปวิดีโอแนะนำแอป ไว้สำหรับคนล็อกอินเข้าครั้งแรก" + "นำคลิปไปไว้หน้าเว็บแรกด้วย"
 * แอปอ่านค่าจาก GET /api/v1/settings → data.intro_video แล้วเปิด page_url
 */
class IntroVideoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('public'); // ไฟล์คลิปอยู่นอก git ผลเทสต้องไม่ขึ้นกับเครื่องที่รัน
    }

    public function test_settings_api_tells_the_app_which_intro_to_play(): void
    {
        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.intro_video.enabled', true)
            ->assertJsonPath('data.intro_video.version', 'v1')
            ->assertJsonPath('data.intro_video.page_url', route('app.intro'));
    }

    public function test_admin_can_switch_the_intro_off_or_bump_its_version(): void
    {
        Setting::set('intro_video_enabled', '0');
        Setting::set('intro_video_version', 'v2');
        Cache::flush();

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.intro_video.enabled', false)
            ->assertJsonPath('data.intro_video.version', 'v2');
    }

    public function test_player_page_plays_the_stored_clip_and_reports_back_to_the_app(): void
    {
        $html = $this->get('/app/intro')->assertOk()->getContent();

        $this->assertStringContainsString('storage/videos/intro/thaiprompt-intro-v1.mp4', $html);
        $this->assertStringContainsString('playsinline', $html);
        $this->assertStringContainsString("post('ended')", $html);
    }

    /** คลิปรุ่นใหม่ใช้ก็ต่อเมื่อทั้งคลิปและภาพปกขึ้นเซิร์ฟเวอร์แล้ว — โค้ดขึ้นก่อนไฟล์ก็ยังเล่นรุ่นเดิมได้ */
    public function test_new_clip_is_used_only_after_its_files_are_on_the_server(): void
    {
        Storage::disk('public')->put('videos/intro/thaiprompt-intro-v2.mp4', 'x');
        $this->assertStringContainsString('thaiprompt-intro-v1.mp4', IntroClip::current()['url']);

        Storage::disk('public')->put('videos/intro/intro_poster_v2.jpg', 'x');
        $clip = IntroClip::current();
        $this->assertStringContainsString('storage/videos/intro/thaiprompt-intro-v2.mp4', $clip['url']);
        $this->assertStringContainsString('storage/videos/intro/intro_poster_v2.jpg', $clip['poster']);
        $this->assertSame('1 นาที', $clip['minutes']);

        $this->get('/app/intro')->assertOk()->assertSee('thaiprompt-intro-v2.mp4', false);
        // หน้าเดียวกับ / แต่ไม่เด้งไปหน้าติดตั้งตอนฐานข้อมูลทดสอบยังไม่มีแอดมิน
        $this->withoutVite()->get(route('storefront.index'))->assertOk()->assertSee('thaiprompt-intro-v2.mp4', false)->assertSee('ดูคลิปแนะนำ 1 นาที');
    }

    public function test_player_page_follows_the_configured_clip(): void
    {
        Setting::set('intro_video_url', 'https://cdn.example.test/intro-v2.mp4');
        Cache::flush();

        $this->get('/app/intro')->assertOk()->assertSee('https://cdn.example.test/intro-v2.mp4', false);
        $this->assertNull(IntroClip::current()['minutes'], 'คลิปที่หลังบ้านตั้งเอง ห้ามเดาความยาวบอกคนดู');
    }
}
