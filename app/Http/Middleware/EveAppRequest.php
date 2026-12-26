<?php

namespace App\Http\Middleware;

use App\Services\Eve\EveAppMode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * คำขอคุยกับน้อง Eve จากแอป: ล็อกอินหรือไม่ก็คุยได้ (Sanctum แบบไม่บังคับ) + เปิดโหมดแอป
 *
 * ส่ง token มาแต่ใช้ไม่ได้แล้ว → 401 ให้แอปพาไปเข้าสู่ระบบใหม่ ไม่ตอบแบบผู้เยี่ยมชมเงียบๆ
 * (บัญชีที่ถูกระงับ EnsureAccountActive ของกลุ่ม api กันไว้ก่อนถึงตรงนี้แล้ว)
 */
class EveAppRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        Auth::shouldUse('sanctum');
        if ($request->bearerToken() && ! $request->user()) {
            return response()->json(['success' => false, 'code' => 'UNAUTHENTICATED', 'message' => 'กรุณาเข้าสู่ระบบใหม่อีกครั้งค่ะ'], 401);
        }
        $request->attributes->set(EveAppMode::FLAG, true);

        return $next($request);
    }
}
