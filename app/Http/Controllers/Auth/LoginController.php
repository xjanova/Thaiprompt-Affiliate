<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAccountActive;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    protected $twoFactorService;

    public function __construct(TwoFactorService $twoFactorService)
    {
        $this->twoFactorService = $twoFactorService;
    }

    /**
     * Show the login form
     */
    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * Handle login request
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->filled('remember'))) {
            // Get authenticated user
            $user = Auth::user();

            // 🔒 (2026-09-25) บัญชีที่ถูกระงับ → ออกจากระบบทันที ไม่ให้ผ่านเข้าไป
            //    (เช็คหลังรหัสผ่านถูกเท่านั้น — คนเดารหัสจะไม่รู้ว่าบัญชีถูกระงับ)
            if ($user && $user->isSuspended()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw ValidationException::withMessages([
                    'email' => EnsureAccountActive::SUSPENDED_MESSAGE,
                ]);
            }

            $request->session()->regenerate();

            // Redirect based on user role
            $home = match (true) {
                $user->is_super_admin || $user->role === 'admin' || $user->role === 'super_admin' => route('admin.dashboard'),
                $user->role === 'seller' => route('seller.dashboard'),
                // Default to user home (App-Like Interface) for regular users
                default => route('user.home'),
            };

            // ต้องใส่รหัส 2 ชั้นก่อน (EnsureTwoFactorLogin กันทุกหน้าไว้จนกว่าจะใส่) แล้วค่อยพาไปหน้าที่ตั้งใจเปิด
            if (! $this->twoFactorService->loginPassed($user)) {
                return redirect()->route('user.two-factor.verify', [
                    'action' => 'login',
                    'redirect' => $request->session()->pull('url.intended', $home),
                ]);
            }

            return redirect()->intended($home);
        }

        throw ValidationException::withMessages([
            'email' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง',
        ]);
    }

    /**
     * Handle logout request
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
