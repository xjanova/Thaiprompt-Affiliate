<?php

namespace App\Services;

use App\Models\TwoFactorSetting;
use App\Models\TwoFactorUserSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * TwoFactorService - บริการจัดการ Two-Factor Authentication
 *
 * รองรับการยืนยันตัวตนผ่าน:
 * - Google Authenticator (TOTP) - หลัก
 * - SMS OTP - สำรอง
 * - LINE OTP - สำรอง
 */
class TwoFactorService
{
    /** session: id ผู้ใช้ที่ผ่านขั้นรหัสตอนเข้าสู่ระบบแล้ว (อยู่จนออกจากระบบ ไม่ขึ้นกับช่วงผ่อนผัน) */
    private const LOGIN_SESSION = '2fa_login_user';

    /** ability ของ token แอปที่ผ่านขั้นรหัสตอนเข้าสู่ระบบแล้ว */
    private const TOKEN_PASSED = '2fa-passed';

    /** คุกกี้ของอุปกรณ์ที่ผู้ใช้เลือกให้จำ (ต่อท้ายด้วย id ผู้ใช้) */
    private const DEVICE_COOKIE = 'tp_2fa_device_';

    private OtpService $otpService;

    public function __construct(OtpService $otpService)
    {
        $this->otpService = $otpService;
    }

    /**
     * Check if 2FA is required for specific action
     */
    public function isRequired(string $action, User $user, ?float $amount = null): bool
    {
        // ผู้ใช้ที่ยังไม่เปิด 2FA ไม่ต้องยืนยัน
        $userSettings = $this->settingsNeeding($action, $user, $amount);

        return $userSettings !== null && ! $this->provenOnThisBrowser($user, $userSettings);
    }

    /**
     * บัญชีนี้ต้องใส่รหัสตอนเข้าสู่ระบบไหม (ดูจากการตั้งค่าอย่างเดียว ไม่ดู session หรืออุปกรณ์ — ใช้กับ API ของแอป)
     */
    public function neededAtLogin(User $user): bool
    {
        return $this->settingsNeeding('login', $user) !== null;
    }

    /**
     * session นี้ใช้งานเป็นผู้ใช้คนนี้ได้หรือยัง (EnsureTwoFactorLogin เรียกทุกหน้า)
     */
    public function loginPassed(User $user): bool
    {
        if ((int) Session::get(self::LOGIN_SESSION) === (int) $user->id) {
            return true;
        }

        $userSettings = $this->settingsNeeding('login', $user);
        if ($userSettings === null) {
            return true;
        }

        if (! $this->provenOnThisBrowser($user, $userSettings)) {
            return false;
        }

        // จำไว้ทั้ง session จะได้ไม่ถามซ้ำกลางทาง และไม่ต้องบันทึกอุปกรณ์ทุกหน้า
        $this->markLoginPassed($user);

        return true;
    }

    /** session นี้ผ่านขั้นรหัสมาจริง (บัญชีที่ไม่ต้องใส่รหัส = false) */
    public function loginProven(User $user): bool
    {
        return $this->loginPassed($user) && (int) Session::get(self::LOGIN_SESSION) === (int) $user->id;
    }

    public function markLoginPassed(User $user): void
    {
        Session::put(self::LOGIN_SESSION, (int) $user->id);
    }

    /**
     * @param  list<string>  $abilities
     * @return list<string>
     */
    public static function tokenAbilities(bool $passed, array $abilities): array
    {
        return $passed ? [...$abilities, self::TOKEN_PASSED] : $abilities;
    }

    /** คำขอนี้มาจาก token แอปที่ผ่านขั้นรหัสมาแล้วไหม */
    public static function tokenPassed(User $user): bool
    {
        return in_array(self::TOKEN_PASSED, (array) ($user->currentAccessToken()?->abilities ?? []), true);
    }

    /**
     * API ของแอปที่ออก token ตรงๆ ไม่มีหน้าให้ใส่รหัส → แอปต้องพาไปเข้าสู่ระบบผ่านหน้าเว็บแทน
     * (แอปรุ่นที่ไม่รู้จัก code นี้จะแสดงข้อความ)
     */
    public static function appSignInRefused(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => 'TWO_FACTOR_REQUIRED',
            'message' => 'บัญชีนี้ต้องใส่รหัส 2 ชั้น กรุณาอัปเดตแอปเป็นรุ่นล่าสุดแล้วเข้าสู่ระบบอีกครั้ง',
        ], 403);
    }

    /** การตั้งค่า 2FA ของผู้ใช้ ถ้าเรื่องนี้ต้องใช้รหัสและผู้ใช้เปิด 2FA ไว้ */
    private function settingsNeeding(string $action, User $user, ?float $amount = null): ?TwoFactorUserSetting
    {
        if (! TwoFactorSetting::isRequiredFor($action, $user, $amount)) {
            return null;
        }

        return TwoFactorUserSetting::where('user_id', $user->id)->where('enabled', true)->first();
    }

    private function provenOnThisBrowser(User $user, TwoFactorUserSetting $userSettings): bool
    {
        // ยืนยันไปแล้วใน session นี้ภายในช่วงผ่อนผัน → ไม่ถามซ้ำ (ครอบคลุมทุก action ใน session เดียวกัน)
        // 🔒 (2026-10-29) เดิมใช้ last_verified_at ในฐานข้อมูล → ยืนยันบนเครื่องหนึ่งครั้ง ทุก session ทุกเครื่อง
        //    (รวมถึงเครื่องที่ถูกขโมย session) ข้าม 2FA ได้ 15 นาที
        // ต้องเป็นการยืนยันของผู้ใช้คนนี้เท่านั้น (เช็คก่อนล็อกอิน เช่น OAuth callback ผู้ใช้ยังไม่ใช่ Auth::user())
        if ($this->isVerified(null, $user->id)) {
            return true;
        }

        $deviceFingerprint = $this->getDeviceFingerprint($user);

        return $deviceFingerprint !== null && $userSettings->isTrustedDevice($deviceFingerprint);
    }

    /**
     * Verify 2FA code - รองรับทั้ง Google Authenticator และ OTP
     */
    public function verifyCode(User $user, string $code, string $action = 'verification', bool $rememberDevice = false): array
    {
        $userSettings = TwoFactorUserSetting::where('user_id', $user->id)->first();

        if (! $userSettings || ! $userSettings->enabled) {
            return [
                'success' => false,
                'message' => '2FA ยังไม่ได้เปิดใช้งาน',
            ];
        }

        // ตรวจสอบตามวิธีที่เลือก
        $preferredMethod = $userSettings->preferred_method;
        $isValid = false;

        if ($preferredMethod === 'authenticator') {
            // ใช้ Google Authenticator (TOTP)
            $isValid = $userSettings->verifyGoogle2FACode($code);
        } else {
            // ใช้ OTP (SMS/LINE/Email)
            $result = $this->otpService->verifyOTPForUser($user, $code, '2fa_'.$action);
            $isValid = $result['success'] ?? false;
        }

        if (! $isValid) {
            // Record failed attempt
            $userSettings->recordFailedVerification();

            return [
                'success' => false,
                'message' => 'รหัสยืนยันไม่ถูกต้อง กรุณาลองใหม่',
            ];
        }

        // Record successful verification
        $userSettings->recordSuccessfulVerification();

        // Remember device if requested
        if ($rememberDevice && TwoFactorSetting::canRememberDevice()) {
            $userSettings->addTrustedDevice($this->rememberDevice($user), $this->getDeviceName());
        }

        // Clear verification session
        Session::forget('2fa_verification_pending');

        // Mark as verified in session
        $this->markSessionVerified($user, $action);

        return [
            'success' => true,
            'message' => 'ยืนยันตัวตนสำเร็จ',
        ];
    }

    /**
     * Send 2FA code to user (สำหรับ OTP methods เท่านั้น)
     */
    public function sendCode(User $user, string $action = 'verification'): array
    {
        $userSettings = TwoFactorUserSetting::getOrCreateForUser($user);

        if (! $userSettings->enabled) {
            return [
                'success' => false,
                'message' => '2FA ยังไม่ได้เปิดใช้งาน',
            ];
        }

        // ถ้าใช้ Google Authenticator ไม่ต้องส่ง code
        if ($userSettings->preferred_method === 'authenticator') {
            return [
                'success' => true,
                'message' => 'กรุณากรอกรหัสจากแอป Google Authenticator',
                'method' => 'authenticator',
            ];
        }

        // Check if user has at least one verified method
        $availableMethods = $userSettings->getAvailableMethods();

        if (empty($availableMethods)) {
            return [
                'success' => false,
                'message' => 'ไม่มีวิธี 2FA ที่ใช้ได้ กรุณาตั้งค่า 2FA ก่อน',
            ];
        }

        // Use preferred method
        $channel = $userSettings->preferred_method;

        // Fallback to first available method if preferred is not available
        if (! in_array($channel, $availableMethods)) {
            $channel = $availableMethods[0];
        }

        // Send OTP
        $result = $this->otpService->sendOTPToUser($user, '2fa_'.$action, $channel);

        if ($result['success']) {
            // Store verification session
            Session::put('2fa_verification_pending', [
                'user_id' => $user->id,
                'action' => $action,
                'channel' => $channel,
                'expires_at' => now()->addMinutes(15)->toDateTimeString(),
            ]);
        }

        return $result;
    }

    /**
     * Verify recovery code
     */
    public function verifyRecoveryCode(User $user, string $code, string $action = 'verification'): array
    {
        $userSettings = TwoFactorUserSetting::where('user_id', $user->id)->first();

        if (! $userSettings) {
            return [
                'success' => false,
                'message' => '2FA ยังไม่ได้ตั้งค่า',
            ];
        }

        if (! $userSettings->verifyRecoveryCode($code)) {
            return [
                'success' => false,
                'message' => 'รหัสกู้คืนไม่ถูกต้อง',
            ];
        }

        // Record successful verification
        $userSettings->recordSuccessfulVerification();

        // Clear verification session
        Session::forget('2fa_verification_pending');

        // Mark as verified in session
        $this->markSessionVerified($user, $action);

        return [
            'success' => true,
            'message' => 'ยืนยันด้วยรหัสกู้คืนสำเร็จ',
            'warning' => 'รหัสกู้คืนนี้ถูกใช้แล้วและไม่สามารถใช้ได้อีก',
        ];
    }

    /**
     * Enable 2FA for user with Google Authenticator
     */
    public function enable(User $user, string $preferredMethod = 'authenticator'): array
    {
        $userSettings = TwoFactorUserSetting::getOrCreateForUser($user);

        // ถ้าเลือก Google Authenticator
        if ($preferredMethod === 'authenticator') {
            // สร้าง secret key ถ้ายังไม่มี
            if (! $userSettings->hasGoogle2FASecret()) {
                $secret = $userSettings->generateGoogle2FASecret();
            }

            $userSettings->enabled = true;
            $userSettings->preferred_method = 'authenticator';

            // Generate recovery codes
            $recoveryCodes = $userSettings->generateRecoveryCodes();

            $userSettings->save();

            return [
                'success' => true,
                'message' => 'เปิดใช้งาน 2FA สำเร็จ',
                'recovery_codes' => $recoveryCodes,
                'secret' => $userSettings->getGoogle2FASecret(),
                'qr_code_svg' => $userSettings->getGoogle2FAQRCodeSVG(),
            ];
        }

        // วิธีอื่น (SMS, LINE, Email)
        if (! $userSettings->isMethodAvailable($preferredMethod)) {
            return [
                'success' => false,
                'message' => 'กรุณายืนยัน '.$preferredMethod.' ก่อนเปิดใช้งาน 2FA',
            ];
        }

        $userSettings->enabled = true;
        $userSettings->preferred_method = $preferredMethod;

        // Generate recovery codes
        $recoveryCodes = $userSettings->generateRecoveryCodes();

        $userSettings->save();

        return [
            'success' => true,
            'message' => 'เปิดใช้งาน 2FA สำเร็จ',
            'recovery_codes' => $recoveryCodes,
        ];
    }

    /**
     * Generate Google Authenticator setup data
     */
    public function generateAuthenticatorSetup(User $user): array
    {
        $userSettings = TwoFactorUserSetting::getOrCreateForUser($user);

        // สร้าง secret key ใหม่
        $secret = $userSettings->generateGoogle2FASecret();

        return [
            'success' => true,
            'secret' => $secret,
            'qr_code_svg' => $userSettings->getGoogle2FAQRCodeSVG(),
            'qr_code_url' => $userSettings->getGoogle2FAQRCodeUrl(),
        ];
    }

    /**
     * Verify initial setup code (ใช้ตอนเปิดใช้งาน 2FA ครั้งแรก)
     */
    public function verifySetupCode(User $user, string $code): array
    {
        $userSettings = TwoFactorUserSetting::getOrCreateForUser($user);

        if (! $userSettings->hasGoogle2FASecret()) {
            return [
                'success' => false,
                'message' => 'กรุณาสร้าง QR Code ก่อน',
            ];
        }

        if (! $userSettings->verifyGoogle2FACode($code)) {
            return [
                'success' => false,
                'message' => 'รหัสไม่ถูกต้อง กรุณาตรวจสอบรหัสจากแอป Google Authenticator',
            ];
        }

        return [
            'success' => true,
            'message' => 'รหัสถูกต้อง',
        ];
    }

    /**
     * Disable 2FA for user
     */
    public function disable(User $user): array
    {
        $userSettings = TwoFactorUserSetting::where('user_id', $user->id)->first();

        if (! $userSettings) {
            return [
                'success' => false,
                'message' => '2FA ยังไม่ได้เปิดใช้งาน',
            ];
        }

        $userSettings->enabled = false;
        $userSettings->trusted_devices = [];
        $userSettings->recovery_codes = null;
        $userSettings->removeGoogle2FASecret();
        $userSettings->save();

        return [
            'success' => true,
            'message' => 'ปิดใช้งาน 2FA สำเร็จ',
        ];
    }

    /**
     * ลายนิ้วมือของอุปกรณ์ที่จำไว้ = hash ของรหัสสุ่มในคุกกี้ (ไม่ซ้ำกันทุกเบราว์เซอร์ และไม่เปลี่ยนตามเครือข่าย)
     */
    private function getDeviceFingerprint(User $user): ?string
    {
        $token = request()->cookie(self::DEVICE_COOKIE.$user->id);

        return is_string($token) && strlen($token) === 64 ? hash('sha256', $token) : null;
    }

    /**
     * ฝากรหัสสุ่มไว้ในเบราว์เซอร์นี้ คืนลายนิ้วมือที่ต้องเก็บในบัญชี
     */
    private function rememberDevice(User $user): string
    {
        $token = Str::random(64);
        $days = TwoFactorSetting::getActive()->remember_device_days ?? 30;
        Cookie::queue(Cookie::make(self::DEVICE_COOKIE.$user->id, $token, $days * 24 * 60, httpOnly: true, sameSite: 'lax'));

        return hash('sha256', $token);
    }

    /**
     * Get device name from user agent
     */
    private function getDeviceName(): string
    {
        $userAgent = request()->userAgent();

        if (! $userAgent) {
            return 'อุปกรณ์ที่ไม่รู้จัก';
        }

        // Simple device detection
        if (stripos($userAgent, 'iPhone') !== false) {
            return 'iPhone';
        } elseif (stripos($userAgent, 'iPad') !== false) {
            return 'iPad';
        } elseif (stripos($userAgent, 'Android') !== false) {
            return 'อุปกรณ์ Android';
        } elseif (stripos($userAgent, 'Windows') !== false) {
            return 'คอมพิวเตอร์ Windows';
        } elseif (stripos($userAgent, 'Mac') !== false) {
            return 'Mac';
        } elseif (stripos($userAgent, 'Linux') !== false) {
            return 'คอมพิวเตอร์ Linux';
        }

        return 'อุปกรณ์ที่ไม่รู้จัก';
    }

    /**
     * บันทึกใน session ว่าผู้ใช้คนนี้ยืนยัน 2FA แล้ว (ผูกกับ user id)
     */
    private function markSessionVerified(User $user, string $action): void
    {
        Session::put('2fa_verified_at', now()->toDateTimeString());
        Session::put('2fa_verified_for', $action);
        Session::put('2fa_verified_user', (int) $user->id);
        $this->markLoginPassed($user);
    }

    /**
     * Check if current session has passed 2FA
     *
     * 🔒 (2026-10-29) สถานะยืนยันผูกกับ user id — ล็อกอินบัญชีอื่นในเบราว์เซอร์เดิม (session ย้ายข้อมูลตามมา)
     *    ต้องไม่ได้สถานะ "ยืนยันแล้ว" ของบัญชีก่อนหน้าไปด้วย
     *
     * @param  int|null  $userId  ผู้ใช้ที่จะเช็ค (ค่าเริ่มต้น = ผู้ใช้ที่ล็อกอินอยู่)
     */
    public function isVerified(?string $action = null, ?int $userId = null): bool
    {
        $verifiedAt = Session::get('2fa_verified_at');
        $userId ??= Auth::id();

        if (! $verifiedAt || ! $userId || (int) Session::get('2fa_verified_user') !== (int) $userId) {
            return false;
        }

        // Check if verification has expired
        $gracePeriod = TwoFactorSetting::getGracePeriod();
        $verifiedTime = \Carbon\Carbon::parse($verifiedAt);

        if ($verifiedTime->addMinutes($gracePeriod)->isPast()) {
            Session::forget(['2fa_verified_at', '2fa_verified_for', '2fa_verified_user']);

            return false;
        }

        // Check if verified for specific action
        if ($action) {
            $verifiedFor = Session::get('2fa_verified_for');

            return $verifiedFor === $action;
        }

        return true;
    }

    /**
     * Clear 2FA verification from session
     */
    public function clearVerification(): void
    {
        Session::forget(['2fa_verified_at', '2fa_verified_for', '2fa_verified_user', '2fa_verification_pending', self::LOGIN_SESSION]);
    }

    /**
     * Get user's 2FA status
     */
    public function getStatus(User $user): array
    {
        $userSettings = TwoFactorUserSetting::where('user_id', $user->id)->first();

        if (! $userSettings) {
            return [
                'enabled' => false,
                'preferred_method' => 'authenticator',
                'methods' => [],
                'has_recovery_codes' => false,
                'has_authenticator' => false,
                'trusted_devices' => [],
            ];
        }

        return [
            'enabled' => $userSettings->enabled,
            'preferred_method' => $userSettings->preferred_method,
            'available_methods' => $userSettings->getAvailableMethods(),
            'has_recovery_codes' => $userSettings->hasRecoveryCodes(),
            'recovery_codes_count' => $userSettings->recovery_codes ? count($userSettings->recovery_codes) : 0,
            'has_authenticator' => $userSettings->hasGoogle2FASecret(),
            'trusted_devices' => $userSettings->trusted_devices ?? [],
            'total_verifications' => $userSettings->total_verifications,
            'last_verified_at' => $userSettings->last_verified_at?->toDateTimeString(),
        ];
    }

    /**
     * Regenerate recovery codes
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $userSettings = TwoFactorUserSetting::where('user_id', $user->id)->first();

        if (! $userSettings || ! $userSettings->enabled) {
            return [
                'success' => false,
                'message' => 'กรุณาเปิดใช้งาน 2FA ก่อน',
            ];
        }

        $codes = $userSettings->generateRecoveryCodes();

        return [
            'success' => true,
            'message' => 'สร้างรหัสกู้คืนใหม่สำเร็จ',
            'recovery_codes' => $codes,
        ];
    }
}
