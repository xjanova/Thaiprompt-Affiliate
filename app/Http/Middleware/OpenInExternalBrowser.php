<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🌐 หน้าเข้าสู่ระบบ/สมัคร ที่เปิดในเบราว์เซอร์ของแอป LINE → เด้งไปเปิดใน Chrome/Safari ของเครื่อง
 *
 * ทำไม (เจ้าของสั่ง 2026-12-18 หลังเคสจริงบน prod):
 * - เบราว์เซอร์ในแอป LINE เก็บคุกกี้แยกจาก Chrome/Safari → ล็อกอินใน LINE แล้วเปิดเว็บจาก Chrome ก็ไม่ได้ล็อกอิน
 *   ต้องล็อกอินซ้ำ/สมัครซ้ำ และรหัสผู้ชวนที่จำไว้ใน session ของ LINE หายระหว่างทาง
 * - ติดตั้งเว็บเป็นแอป (PWA) จากเบราว์เซอร์ของ LINE ไม่ได้
 *
 * วิธี: LINE รองรับพารามิเตอร์ openExternalBrowser=1 — ลิงก์ที่มีพารามิเตอร์นี้ LINE จะส่งไปเปิดในเบราว์เซอร์หลักของเครื่อง
 * (ทั้ง iOS และ Android) เรา redirect ไป URL เดิม + พารามิเตอร์นี้ · query เดิม (เช่น ?ref=) ติดไปด้วย
 *
 * ใช้เฉพาะหน้าเข้าสู่ระบบ/สมัคร/ลิงก์ชวน — หน้าที่ตั้งใจให้เปิดใน LINE (LIFF, ดูดวง, callback) ไม่ใส่
 * ไม่วนซ้ำ: ถ้ามี openExternalBrowser อยู่แล้ว (LINE รุ่นเก่าที่ไม่รู้จักพารามิเตอร์) ปล่อยผ่าน
 */
class OpenInExternalBrowser
{
    public const PARAM = 'openExternalBrowser';

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldBounce($request)) {
            $query = $request->query();
            $query[self::PARAM] = 1;

            return redirect()->to($request->url().'?'.http_build_query($query));
        }

        return $next($request);
    }

    private function shouldBounce(Request $request): bool
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return false; // ส่งฟอร์มอยู่ — ห้ามเด้ง (ข้อมูลหาย)
        }

        if ($request->query->has(self::PARAM) || $request->expectsJson()) {
            return false;
        }

        return self::isLineInAppBrowser((string) $request->userAgent());
    }

    /** เบราว์เซอร์ในแอป LINE (UA มี "Line/<เวอร์ชัน>") */
    public static function isLineInAppBrowser(string $userAgent): bool
    {
        return (bool) preg_match('#\bLine/\d#i', $userAgent);
    }
}
