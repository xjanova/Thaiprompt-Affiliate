<?php

namespace App\Http\Middleware;

use App\Models\SecurityLog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ThrottleLogin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('ratelimit.enabled')) {
            return $next($request);
        }

        $ip = $request->ip();
        // 🐛 แก้ 2026-12-18: email[]=x (array) เดิมทำให้ต่อ string พังเป็น 500 — รับเฉพาะข้อความ
        //    และนับรวมตัวพิมพ์เล็ก/ใหญ่เป็นอีเมลเดียวกัน (ฐานข้อมูลเทียบอีเมลแบบไม่สนตัวพิมพ์)
        $email = $request->input('email');
        $email = is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email)) : null;

        // Create cache keys
        $ipKey = "login_attempts:ip:{$ip}";
        $emailKey = $email ? "login_attempts:email:{$email}" : null;

        $maxAttempts = config('ratelimit.login.max_attempts', 5);
        $decayMinutes = config('ratelimit.login.decay_minutes', 15);
        $lockoutMinutes = config('ratelimit.login.lockout_minutes', 30);

        // Check if IP is locked out
        if (Cache::has("login_lockout:ip:{$ip}")) {
            $remainingTime = Cache::get("login_lockout:ip:{$ip}");

            Log::warning('Login attempt blocked: IP locked out', [
                'ip' => $ip,
                'email' => $email,
                'remaining_minutes' => round($remainingTime / 60),
            ]);

            return $this->buildLockoutResponse($remainingTime, $request, $email);
        }

        // Check if email is locked out
        if ($emailKey && Cache::has("login_lockout:email:{$email}")) {
            $remainingTime = Cache::get("login_lockout:email:{$email}");

            Log::warning('Login attempt blocked: Email locked out', [
                'ip' => $ip,
                'email' => $email,
                'remaining_minutes' => round($remainingTime / 60),
            ]);

            return $this->buildLockoutResponse($remainingTime, $request, $email);
        }

        // Get current attempt counts
        $ipAttempts = Cache::get($ipKey, 0);
        $emailAttempts = $emailKey ? Cache::get($emailKey, 0) : 0;

        // Check if max attempts exceeded
        if ($ipAttempts >= $maxAttempts || $emailAttempts >= $maxAttempts) {
            // Lock out the IP and email
            $lockoutSeconds = $lockoutMinutes * 60;

            Cache::put("login_lockout:ip:{$ip}", $lockoutSeconds, $lockoutSeconds);

            if ($emailKey) {
                Cache::put("login_lockout:email:{$email}", $lockoutSeconds, $lockoutSeconds);
            }

            Log::warning('Login attempts exceeded: Account locked', [
                'ip' => $ip,
                'email' => $email,
                'ip_attempts' => $ipAttempts,
                'email_attempts' => $emailAttempts,
                'lockout_minutes' => $lockoutMinutes,
            ]);

            // Log to security logs
            SecurityLog::logRateLimitExceeded(
                ipAddress: $ip,
                endpoint: '/login',
                email: $email,
                userAgent: $request->userAgent()
            );

            return $this->buildLockoutResponse($lockoutSeconds, $request, $email);
        }

        // Process the request
        $response = $next($request);

        // 🐛 แก้ 2026-12-18: ตัดสินจากผลจริง ไม่ใช่แค่ status
        //    เดิมนับว่าผิดเฉพาะ 401/422 และถือว่า 302 = สำเร็จ (ล้างตัวนับ) — แต่ฟอร์มเว็บที่กรอกผิดตอบ 302
        //    กลับหน้าเดิมพร้อม error → หน้าเว็บ POST /login เดารหัสผ่านได้ไม่จำกัด และทุกครั้งที่ผิดยังล้างตัวนับให้ด้วย
        //    - ผิด = 401/422 (ลูกค้า JSON เหมือนเดิม) หรือ redirect ทั้งที่ยังไม่ได้ล็อกอิน
        //    - สำเร็จ = จบคำขอแล้วล็อกอินอยู่ หรือ API ตอบ JSON 200 (ออก token — ไม่มี session ให้เช็ค)
        $status = $response->getStatusCode();
        $authenticated = Auth::check();
        $failed = $status === 401 || $status === 422 || ($response->isRedirection() && ! $authenticated);
        $succeeded = ! $failed && ($authenticated || ($status === 200 && $response instanceof JsonResponse));

        // If login failed (401, validation error or redirect back as guest), increment attempts
        if ($failed) {
            $attempts = Cache::get($ipKey, 0) + 1;
            Cache::put($ipKey, $attempts, $decayMinutes * 60);

            if ($emailKey) {
                $emailAttempts = Cache::get($emailKey, 0) + 1;
                Cache::put($emailKey, $emailAttempts, $decayMinutes * 60);
            }

            $remainingAttempts = $maxAttempts - $attempts;

            if ($remainingAttempts > 0) {
                Log::info('Failed login attempt', [
                    'ip' => $ip,
                    'email' => $email,
                    'attempts' => $attempts,
                    'remaining_attempts' => $remainingAttempts,
                ]);

                // Log to security logs
                SecurityLog::logFailedLogin(
                    ipAddress: $ip,
                    email: $email,
                    reason: "Failed login attempt ({$attempts}/{$maxAttempts})",
                    userAgent: $request->userAgent()
                );
            }
        } elseif ($succeeded) {
            // Login successful, clear attempts
            Cache::forget($ipKey);
            if ($emailKey) {
                Cache::forget($emailKey);
            }

            // Log successful login
            if ($request->user()) {
                SecurityLog::logSuccessfulLogin(
                    ipAddress: $ip,
                    userId: $request->user()->id,
                    userAgent: $request->userAgent()
                );
            }
        }

        return $response;
    }

    /**
     * Build a lockout response.
     *
     * ลูกค้า JSON (แอป / fetch) ได้ 429 รูปแบบเดิม · ฟอร์มหน้าเว็บถูกพากลับหน้าเดิมพร้อมข้อความไทยใต้ช่องอีเมล
     * (ตั้งแต่ 2026-12-18 ฟอร์มเว็บถูกนับด้วย — ไม่ให้ลูกค้าเจอ JSON ดิบเต็มหน้าจอ)
     */
    protected function buildLockoutResponse(int $remainingSeconds, ?Request $request = null, ?string $email = null): Response
    {
        $minutes = ceil($remainingSeconds / 60);

        if ($request && ! $request->expectsJson() && ! $request->is('api/*')) {
            return back()
                ->withInput(array_filter(['email' => $email]))
                ->withErrors(['email' => "พยายามเข้าสู่ระบบผิดหลายครั้งเกินไป กรุณารอประมาณ {$minutes} นาทีแล้วลองใหม่"]);
        }

        return response()->json([
            'message' => __('Too many login attempts. Please try again in :minutes minutes.', ['minutes' => $minutes]),
            'error' => 'too_many_attempts',
            'retry_after' => $remainingSeconds,
        ], 429)->header('Retry-After', $remainingSeconds);
    }
}
