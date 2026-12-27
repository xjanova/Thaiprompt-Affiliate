<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * บัญชีที่ต้องใส่รหัส 2 ชั้นตอนเข้าสู่ระบบ ใช้หน้าเว็บได้หลังใส่รหัสแล้วเท่านั้น
 *
 * ต่อท้ายกลุ่ม web จึงครอบทุกหน้าและทุกวิธีเข้าสู่ระบบที่ใช้ session (ตรวจที่ session ไม่ใช่ที่หน้าเข้าสู่ระบบ)
 * วิธีเข้าใหม่ที่เพิ่มภายหลังจึงผ่านด่านนี้เอง · บัญชีที่ไม่ได้เปิด 2FA หรือระบบไม่ได้บังคับ = ไม่มีผล
 */
class EnsureTwoFactorLogin
{
    /** หน้าที่ต้องใช้ระหว่างรอใส่รหัส */
    private const OPEN_ROUTES = [
        'logout',
        'mobile-login.switch-account',
        'user.two-factor.verify',
        'user.two-factor.send-code',
        'user.two-factor.verify-code',
        'user.two-factor.verify-recovery-code',
    ];

    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || $request->routeIs(...self::OPEN_ROUTES)) {
            return $next($request);
        }

        $user = Auth::guard('web')->user();

        if (! $user instanceof User || $this->twoFactor->loginPassed($user)) {
            return $next($request);
        }

        $verifyUrl = route('user.two-factor.verify', [
            'action' => 'login',
            'redirect' => $request->isMethod('GET') && ! $request->expectsJson() ? $request->fullUrl() : url()->previous(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'code' => 'TWO_FACTOR_REQUIRED',
                'message' => 'กรุณาใส่รหัส 2 ชั้นเพื่อเข้าสู่ระบบให้เสร็จก่อน',
                'verify_url' => $verifyUrl,
            ], 403);
        }

        return redirect()->to($verifyUrl);
    }
}
