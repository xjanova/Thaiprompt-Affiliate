<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MobileAuthToken;
use App\Models\User;
use App\Services\Auth\MobileAppLogin;
use App\Services\Security\OwnerConfirmationService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Mobile Authentication Controller
 *
 * ระบบ Web-Based Authentication สำหรับ Mobile App
 * ใช้ PKCE (Proof Key for Code Exchange) เพื่อความปลอดภัย
 *
 * Flow:
 * 1. App เรียก /init → ได้ login_token
 * 2. App เปิด WebBrowser → /mobile-login?token={login_token}
 * 3. User login ที่เว็บ
 * 4. เว็บ redirect กลับ → thaiprompt://auth?code={auth_code}
 * 5. App เรียก /exchange → ได้ access_token
 */
class MobileAuthController extends Controller
{
    /**
     * Token expiry times (seconds)
     */
    // 15 นาที — เข้าสู่ระบบด้วย Google/Facebook อาจต้องพิมพ์รหัสผ่าน + ยืนยัน 2 ขั้นตอนของผู้ให้บริการ (5 นาทีไม่พอ)
    private const LOGIN_TOKEN_EXPIRY = 900;

    private const AUTH_CODE_EXPIRY = 60;        // 1 นาที

    /**
     * Rate limiting
     */
    private const MAX_INIT_ATTEMPTS = 10;       // 10 ครั้งต่อนาที

    private const MAX_EXCHANGE_ATTEMPTS = 5;   // 5 ครั้งต่อนาที

    /**
     * Step 1: Initialize mobile login
     *
     * สร้าง login_token สำหรับเปิด WebBrowser
     */
    public function init(Request $request): JsonResponse
    {
        // Rate limiting
        $key = 'mobile-auth-init:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_INIT_ATTEMPTS)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many attempts. Please try again later.',
            ], 429);
        }
        RateLimiter::hit($key, 60);

        $validator = Validator::make($request->all(), [
            'device_id' => 'required|string|max:255',
            'device_name' => 'nullable|string|max:255',
            'code_verifier' => 'required|string|min:43|max:128',
            // 📱 (2026-09-27) กระโดดไปผู้ให้บริการเลย (ปุ่ม LINE/Facebook/Google ในแอป) — whitelist เท่านั้น
            'provider' => ['nullable', 'string', 'in:'.implode(',', MobileAppLogin::PROVIDERS)],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // สร้าง code_challenge จาก code_verifier (PKCE S256)
            $codeChallenge = $this->generateCodeChallenge($request->code_verifier);

            // สร้าง login_token
            $loginToken = Str::random(64);
            $state = Str::random(32);

            // บันทึก token
            $mobileAuthToken = MobileAuthToken::create([
                'login_token' => hash('sha256', $loginToken),
                'code_challenge' => $codeChallenge,
                'device_id' => $request->device_id,
                'device_name' => $request->device_name ?? 'Unknown Device',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'state' => $state,
                'login_token_expires_at' => now()->addSeconds(self::LOGIN_TOKEN_EXPIRY),
            ]);

            // สร้าง login URL
            $provider = $request->input('provider');
            $loginUrl = url('/mobile-login').'?'.http_build_query(array_filter([
                'token' => $loginToken,
                'state' => $state,
                'provider' => MobileAppLogin::isSupportedProvider($provider) ? $provider : null,
                // 🎁 (2026-12-16) รหัสชวนเพื่อนที่ผู้ใช้กรอกในแอป → ส่งต่อไปปุ่ม Facebook/Google (?ref=)
                //    ใช้เฉพาะตอนสร้างบัญชีใหม่ · รูปแบบผิด = ตัดทิ้งเงียบๆ (แอปรุ่นเก่าไม่ส่งมา = เหมือนเดิม)
                'ref' => MobileAppLogin::referralCode($request->input('referral_code')),
            ]));

            Log::info('Mobile auth init', [
                'device_id' => $request->device_id,
                'provider' => $provider,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => true,
                'data' => [
                    'login_url' => $loginUrl,
                    'login_token' => $loginToken,
                    'state' => $state,
                    'expires_in' => self::LOGIN_TOKEN_EXPIRY,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Mobile auth init error', [
                'error' => $e->getMessage(),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to initialize login',
            ], 500);
        }
    }

    /**
     * Step 5: Exchange auth_code for access_token
     */
    public function exchange(Request $request): JsonResponse
    {
        // Rate limiting
        $key = 'mobile-auth-exchange:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_EXCHANGE_ATTEMPTS)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many attempts. Please try again later.',
            ], 429);
        }
        RateLimiter::hit($key, 60);

        $validator = Validator::make($request->all(), [
            'auth_code' => 'required|string',
            'code_verifier' => 'required|string|min:43|max:128',
            'state' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // ค้นหา token
            $authCodeHash = hash('sha256', $request->auth_code);
            $mobileAuthToken = MobileAuthToken::where('auth_code', $authCodeHash)
                ->where('state', $request->state)
                ->whereNotNull('user_id')
                ->whereNull('used_at')
                ->first();

            if (! $mobileAuthToken) {
                Log::warning('Mobile auth exchange: invalid auth_code', [
                    'ip' => $request->ip(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired auth code',
                ], 401);
            }

            // ตรวจสอบ expiry
            if ($mobileAuthToken->auth_code_expires_at < now()) {
                $mobileAuthToken->delete();

                return response()->json([
                    'success' => false,
                    'message' => 'Auth code expired',
                ], 401);
            }

            // ตรวจสอบ PKCE code_verifier
            $expectedChallenge = $this->generateCodeChallenge($request->code_verifier);
            if (! hash_equals($mobileAuthToken->code_challenge, $expectedChallenge)) {
                Log::warning('Mobile auth exchange: PKCE verification failed', [
                    'ip' => $request->ip(),
                    'device_id' => $mobileAuthToken->device_id,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid code verifier',
                ], 401);
            }

            // Mark as used — แบบ atomic: คำขอแลกซ้ำที่เข้ามาพร้อมกัน (deep link + auth session) ได้ token แค่ครั้งเดียว
            $claimed = MobileAuthToken::whereKey($mobileAuthToken->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            if ($claimed !== 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired auth code',
                ], 401);
            }

            // ดึง user
            $user = User::find($mobileAuthToken->user_id);
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found',
                ], 404);
            }

            // สร้าง API token
            $tokenName = 'mobile-app-'.substr($mobileAuthToken->device_id, 0, 8);
            $apiToken = $user->createToken($tokenName, TwoFactorService::tokenAbilities(
                (bool) $mobileAuthToken->two_factor_passed,
                OwnerConfirmationService::tokenAbilities((bool) $mobileAuthToken->owner_proven)
            ))->plainTextToken;

            Log::info('Mobile auth exchange success', [
                'user_id' => $user->id,
                'device_id' => $mobileAuthToken->device_id,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => true,
                'data' => [
                    'token' => $apiToken,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'avatar_url' => $user->avatar_url,
                        'referral_code' => $user->referral_code,
                        'rank_id' => $user->rank_id,
                        'rank_name' => $user->rank?->name,
                        // ยอดจริงอยู่ที่ตาราง wallets (users ไม่มีคอลัมน์ wallet_balance)
                        'wallet_balance' => (float) ($user->wallet?->balance ?? 0),
                        'line_user_id' => $user->line_user_id,
                        'line_display_name' => $user->line_display_name,
                        'is_verified' => $user->is_verified ?? false,
                        'kyc_status' => $user->kyc_status ?? 'pending',
                    ],
                ],
                'message' => 'เข้าสู่ระบบสำเร็จ',
            ]);
        } catch (\Exception $e) {
            Log::error('Mobile auth exchange error', [
                'error' => $e->getMessage(),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to exchange token',
            ], 500);
        }
    }

    /**
     * Check login status (for polling)
     *
     * แอพสามารถเรียกเพื่อเช็คว่า user login สำเร็จหรือยัง
     */
    public function status(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'login_token' => 'required|string',
            'state' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
            ], 422);
        }

        $loginTokenHash = hash('sha256', $request->login_token);
        $mobileAuthToken = MobileAuthToken::where('login_token', $loginTokenHash)
            ->where('state', $request->state)
            ->first();

        if (! $mobileAuthToken) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid token',
            ], 404);
        }

        // ตรวจสอบ expiry
        if ($mobileAuthToken->login_token_expires_at < now()) {
            $mobileAuthToken->delete();

            return response()->json([
                'success' => false,
                'status' => 'expired',
                'message' => 'Token expired',
            ]);
        }

        // ตรวจสอบว่า login แล้วหรือยัง
        if ($mobileAuthToken->user_id && $mobileAuthToken->auth_code) {
            return response()->json([
                'success' => true,
                'status' => 'authenticated',
                'message' => 'User authenticated',
            ]);
        }

        return response()->json([
            'success' => true,
            'status' => 'pending',
            'message' => 'Waiting for user to login',
        ]);
    }

    /**
     * Cancel mobile login
     */
    public function cancel(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'login_token' => 'required|string',
            'state' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
            ], 422);
        }

        $loginTokenHash = hash('sha256', $request->login_token);
        MobileAuthToken::where('login_token', $loginTokenHash)
            ->where('state', $request->state)
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Login cancelled',
        ]);
    }

    /**
     * ปุ่มเข้าสู่ระบบด้วยบัญชีภายนอกที่แอปควรแสดง
     *
     * GET /api/v1/auth/social/status → { success, data: { line, facebook, google } }
     * true = เปิดใช้งานและตั้งค่าครบ (ยังไม่ตั้งค่า Google = false → แอปซ่อนปุ่ม)
     */
    public function socialStatus(MobileAppLogin $mobileLogin): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $mobileLogin->providerStatus(),
        ]);
    }

    /**
     * Generate PKCE code challenge (S256)
     */
    private function generateCodeChallenge(string $codeVerifier): string
    {
        $hash = hash('sha256', $codeVerifier, true);

        return rtrim(strtr(base64_encode($hash), '+/', '-_'), '=');
    }
}
