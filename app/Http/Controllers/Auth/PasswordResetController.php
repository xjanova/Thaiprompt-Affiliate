<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountEmail;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * ลืมรหัสผ่าน (เว็บ) — ข้อ 13 เจ้าของตัดสิน 2026-12-19
 *
 * 1) กรอกอีเมล → ส่งลิงก์ตั้งรหัสผ่านใหม่ (Password broker ของ Laravel, ตาราง password_reset_tokens)
 * 2) เปิดลิงก์ → ตั้งรหัสผ่านใหม่ → กลับไปหน้าเข้าสู่ระบบ
 *
 * - ตอบข้อความเดียวกันเสมอ ไม่ว่ามีบัญชีหรือไม่ (ไม่ให้ใช้หน้านี้เช็คว่าอีเมลไหนสมัครไว้)
 * - อีเมลชั่วคราวของบัญชีที่สมัครด้วย LINE/โซเชียล (AccountEmail::isDeliverable = false) ไม่ส่ง
 * - หน้า views อยู่ที่ auth/passwords/email + reset (ทำไว้แล้ว รอ route)
 */
class PasswordResetController extends Controller
{
    public const SENT_MESSAGE = 'ถ้าอีเมลนี้ตรงกับบัญชีในระบบ เราส่งลิงก์ตั้งรหัสผ่านใหม่ไปให้แล้ว กรุณาตรวจกล่องจดหมาย (รวมถึงจดหมายขยะ)';

    public function showLinkRequestForm(): View
    {
        return view('auth.passwords.email');
    }

    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            ['email' => ['required', 'string', 'email', 'max:255']],
            [
                'email.required' => 'กรุณากรอกอีเมล',
                'email.email' => 'รูปแบบอีเมลไม่ถูกต้อง',
            ]
        );

        $email = mb_strtolower(trim($validated['email']));

        if (AccountEmail::isDeliverable($email)) {
            try {
                // ผลลัพธ์ (ไม่พบผู้ใช้ / ขอถี่เกิน / ส่งแล้ว) ไม่บอกผู้ขอ — ตอบข้อความเดียวกัน
                $status = Password::sendResetLink(['email' => $email]);
                if ($status !== Password::RESET_LINK_SENT) {
                    Log::info('PasswordReset: link not sent', ['status' => $status]);
                }
            } catch (\Throwable $e) {
                Log::error('PasswordReset: send failed', ['error' => $e->getMessage()]);
            }
        }

        return back()->with('status', self::SENT_MESSAGE);
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.passwords.reset', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ], [
            'token.required' => 'ลิงก์ไม่ถูกต้อง กรุณาขอลิงก์ใหม่',
            'email.required' => 'กรุณากรอกอีเมล',
            'email.email' => 'รูปแบบอีเมลไม่ถูกต้อง',
            'password.required' => 'กรุณากรอกรหัสผ่านใหม่',
            'password.confirmed' => 'ยืนยันรหัสผ่านไม่ตรงกัน',
        ]);

        $status = Password::reset(
            [
                'email' => mb_strtolower(trim((string) $request->input('email'))),
                'password' => (string) $request->input('password'),
                'password_confirmation' => (string) $request->input('password_confirmation'),
                'token' => (string) $request->input('token'),
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('success', 'ตั้งรหัสผ่านใหม่เรียบร้อย เข้าสู่ระบบด้วยรหัสผ่านใหม่ได้เลย');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'ลิงก์ตั้งรหัสผ่านไม่ถูกต้องหรือหมดอายุแล้ว กรุณาขอลิงก์ใหม่อีกครั้ง']);
    }
}
