<?php

namespace App\Http\Controllers;

use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;

/**
 * 📱 Web App Manifest — ทำให้เว็บติดตั้งเป็นแอปบนมือถือ/คอมได้ (PWA)
 *
 * มี 2 แอปแยกกัน:
 * - สมาชิก  /manifest.json        → เปิดแล้วเข้า /user/dashboard (scope ทั้งเว็บ)
 * - แอดมิน /manifest-admin.json  → เปิดแล้วเข้า /admin (scope เฉพาะ /admin)
 *
 * ⚠️ ห้ามย้ายไปไว้หลัง middleware auth — เบราว์เซอร์ดึง manifest แบบไม่ส่งคุกกี้
 * ⚠️ ห้ามเปลี่ยน start_url ของแอปสมาชิก — เครื่องที่ติดตั้งไปแล้วใช้ start_url เป็นตัวระบุแอป (id)
 */
class PwaManifestController extends Controller
{
    /** สีแบรนด์ Thai Prompt: กรมท่า */
    private const BRAND_NAVY = '#0C1A33';

    /**
     * manifest ของแอปสมาชิก
     */
    public function member(): JsonResponse
    {
        $site = SiteSetting::getSetting();
        $appName = $this->appName($site);

        return $this->respond([
            'name' => $appName.' - ระบบ Affiliate Marketing',
            'short_name' => $appName,
            'description' => $site->app_description ?: ($site->site_description ?: 'ระบบ Affiliate Marketing ครบวงจร'),
            'start_url' => '/user/dashboard?standalone=true',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => self::BRAND_NAVY,
            'theme_color' => self::BRAND_NAVY,
            'lang' => 'th',
            'dir' => 'ltr',
            'categories' => ['business', 'finance', 'shopping'],
            'icons' => $this->icons($site),
            'shortcuts' => [
                ['name' => 'แดชบอร์ด', 'short_name' => 'หน้าแรก', 'description' => 'เปิดหน้าแดชบอร์ด', 'url' => '/user/dashboard'],
                ['name' => 'กระเป๋าเงิน', 'short_name' => 'กระเป๋า', 'description' => 'ดูยอดเงินและประวัติ', 'url' => '/user/wallet'],
                ['name' => 'คอมมิชชั่น', 'short_name' => 'คอมมิชชั่น', 'description' => 'ดูรายได้คอมมิชชั่น', 'url' => '/user/commissions'],
            ],
            'related_applications' => [],
            'prefer_related_applications' => false,
            'launch_handler' => ['client_mode' => ['navigate-existing', 'auto']],
            'display_override' => ['standalone', 'minimal-ui'],
        ]);
    }

    /**
     * manifest ของแอปหลังบ้าน (แอดมิน) — ติดตั้งแยกจากแอปสมาชิกได้ ไอคอนเดียวกันแต่ชื่อต่าง
     */
    public function admin(): JsonResponse
    {
        $site = SiteSetting::getSetting();
        $appName = $this->appName($site);

        return $this->respond([
            'id' => '/admin',
            'name' => $appName.' - หลังบ้าน',
            'short_name' => 'หลังบ้าน '.$appName,
            'description' => 'จัดการระบบ '.$appName.' สำหรับผู้ดูแล',
            'start_url' => '/admin?standalone=true',
            'scope' => '/admin',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => self::BRAND_NAVY,
            'theme_color' => self::BRAND_NAVY,
            'lang' => 'th',
            'dir' => 'ltr',
            'categories' => ['business', 'productivity'],
            'icons' => $this->icons($site),
            'shortcuts' => [
                ['name' => 'แดชบอร์ดสายงาน', 'short_name' => 'สายงาน', 'url' => '/admin/mlm/reports/dashboard'],
                ['name' => 'ผังผู้บริหาร', 'short_name' => 'ผังผู้บริหาร', 'url' => '/admin/mlm/reports/management'],
            ],
            'launch_handler' => ['client_mode' => ['navigate-existing', 'auto']],
            'display_override' => ['standalone', 'minimal-ui'],
        ]);
    }

    /** ชื่อแอปจากการตั้งค่าเว็บ (ไม่ได้ตั้ง → ชื่อแบรนด์) */
    private function appName(SiteSetting $site): string
    {
        return $site->app_name ?: ($site->site_name ?: config('app.brand_name', 'Thai Prompt'));
    }

    /**
     * ไอคอนแอป: ที่แอดมินอัปโหลด (ถ้ามี) + ไอคอนแบรนด์ + ไอคอน maskable
     *
     * maskable = ไอคอนที่โลโก้อยู่ในเขตปลอดภัย 80% กลางภาพ — Android ครอบเป็นวงกลม/สี่เหลี่ยมมนได้
     * โดยไม่ตัดโลโก้ และไม่มีขอบขาว (ไฟล์ maskable-*.png ทำจาก thaiprompt-mark.png บนพื้นกรมท่า)
     */
    private function icons(SiteSetting $site): array
    {
        // ใช้เฉพาะไฟล์ที่แอดมินอัปโหลดเอง (accessor *_url คืนค่า default เสมอ จึงต้องเช็คคอลัมน์ดิบ)
        $appIcon = $site->app_icon ? $site->app_icon_url : null;
        $favicon = $site->favicon ? $site->favicon_url : null;

        return array_values(array_filter([
            $appIcon ? ['src' => $appIcon, 'sizes' => '512x512', 'type' => $this->mime($appIcon), 'purpose' => 'any'] : null,
            $favicon ? ['src' => $favicon, 'sizes' => '64x64', 'type' => $this->mime($favicon), 'purpose' => 'any'] : null,
            ['src' => asset('images/brand/android-chrome-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('images/brand/android-chrome-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('images/brand/maskable-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => asset('images/brand/maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ]));
    }

    /** ชนิดไฟล์ตามนามสกุลจริง (อัปโหลดผ่าน ImageUploadService ได้ .webp แต่เผื่อไฟล์อื่น) */
    private function mime(string $url): string
    {
        return match (strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            'ico' => 'image/x-icon',
            default => 'image/webp',
        };
    }

    private function respond(array $manifest): JsonResponse
    {
        return response()->json($manifest, 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
