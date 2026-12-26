<?php

namespace App\Http\Controllers;

use App\Models\MobileAuthToken;
use App\Models\User;
use App\Services\Auth\MobileAppLogin;
use App\Services\Security\AccountSecurityNotice;
use App\Services\Security\OwnerConfirmationService;
use App\Services\TwoFactorService;
use App\Support\InAppBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Mobile Login Controller
 *
 * จัดการหน้าเว็บสำหรับ Mobile App Login
 * Flow: แอพเปิด browser → user login → redirect กลับแอพ
 */
class MobileLoginController extends Controller
{
    /**
     * Auth code expiry (seconds)
     */
    private const AUTH_CODE_EXPIRY = 60;

    /** สถานะปุ่มบนหน้าอนุญาต (ดู approvalState) */
    private const APPROVAL_READY = 'ready';

    private const APPROVAL_CONFIRM = 'confirm';

    private const APPROVAL_SIGN_IN = 'sign-in';

    /**
     * แสดงหน้า Mobile Login
     */
    public function show(Request $request): View|RedirectResponse
    {
        // ต้องเป็นข้อความเท่านั้น (?token[]= ส่งมาเป็น array → เดิมระเบิด 500 ที่ hash())
        $loginToken = MobileAppLogin::text($request->get('token'));
        $state = MobileAppLogin::text($request->get('state'));

        if ($loginToken === '' || $state === '') {
            return view('auth.mobile-login-error', [
                'error' => 'invalid_request',
                'message' => 'ลิงก์ไม่ถูกต้อง กรุณาเปิดจากแอพใหม่อีกครั้ง',
            ]);
        }

        // ค้นหา token
        $loginTokenHash = hash('sha256', $loginToken);
        $mobileAuthToken = MobileAuthToken::where('login_token', $loginTokenHash)
            ->where('state', $state)
            ->whereNull('used_at')
            ->first();

        if (! $mobileAuthToken) {
            return view('auth.mobile-login-error', [
                'error' => 'invalid_token',
                'message' => 'Token ไม่ถูกต้องหรือหมดอายุ กรุณาลองใหม่',
            ]);
        }

        // ตรวจสอบ expiry
        if ($mobileAuthToken->isLoginTokenExpired()) {
            $mobileAuthToken->delete();

            return view('auth.mobile-login-error', [
                'error' => 'expired',
                'message' => 'ลิงก์หมดอายุแล้ว กรุณาเปิดจากแอพใหม่อีกครั้ง',
            ]);
        }

        // เพิ่งใส่รหัส 2 ชั้นของการล็อกอินรอบนี้เสร็จ → เข้าแอปต่อเลย
        if (Auth::check() && ($signIn = app(MobileAppLogin::class)->takeTwoFactor(Auth::user(), $mobileAuthToken))) {
            $response = $this->issueAuthCode($request, $mobileAuthToken, $signIn['owner_proven']);

            if (! $signIn['keep_web']) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $response;
        }

        // ถ้า user login อยู่แล้ว → ไปหน้า confirm
        if (Auth::check()) {
            return view('auth.mobile-login-confirm', [
                'user' => Auth::user(),
                'token' => $loginToken,
                'state' => $state,
                'deviceName' => $mobileAuthToken->device_name,
                'approval' => $this->approvalState(Auth::user()),
            ]);
        }

        // 📱 (2026-09-27) ปุ่ม LINE/Facebook/Google ในแอป → กระโดดไปหน้าอนุญาตของผู้ให้บริการเลย
        //    provider ต้องอยู่ใน whitelist (ค่าอื่น = แสดงหน้าเข้าสู่ระบบปกติ) และต้องตั้งค่าไว้แล้ว
        $provider = $request->query('provider');
        if (MobileAppLogin::isSupportedProvider($provider)) {
            if ($provider === 'google' && InAppBrowser::current()) {
                // เบราว์เซอร์ฝังในแอป → Google ตอบ 403 disallowed_useragent (แอป Thai Prompt ใช้ Custom Tab จึงไม่เข้าเคสนี้)
                session()->now('error', InAppBrowser::GOOGLE_HINT);
            } elseif (app(MobileAppLogin::class)->isProviderReady($provider)) {
                // 🎁 (2026-12-16) ส่งรหัสชวนเพื่อนต่อให้ผู้ให้บริการ (ใช้ตอนสร้างบัญชีใหม่เท่านั้น)
                return redirect()->route($provider.'.login', array_filter([
                    'mobile_token' => $loginToken,
                    'state' => $state,
                    'ref' => MobileAppLogin::referralCode($request->query('ref')),
                ]));
            } else {
                session()->now('error', 'ยังไม่เปิดให้เข้าสู่ระบบด้วยช่องทางนี้ — กรุณาเลือกวิธีอื่น');
            }
        }

        // แสดงหน้า login
        return view('auth.mobile-login', [
            'token' => $loginToken,
            'state' => $state,
            'deviceName' => $mobileAuthToken->device_name,
        ]);
    }

    /**
     * ดำเนินการ Login
     */
    public function login(Request $request): View|RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'token' => 'required|string',
            'state' => 'required|string',
        ]);

        // 🔒 แก้ 2026-12-18: ตรวจ token/state ของแอปก่อนตรวจรหัสผ่าน
        //    เดิม Auth::attempt ทำงานก่อน → ใครก็ยิงเส้นนี้ด้วย token มั่วๆ เพื่อไล่เดารหัสผ่านได้
        //    (และรหัสถูกก็ได้ session เว็บไปทั้งที่ลิงก์จากแอปใช้ไม่ได้แล้ว)
        $mobileAuthToken = MobileAuthToken::where('login_token', hash('sha256', $request->token))
            ->where('state', $request->state)
            ->whereNull('used_at')
            ->first();

        if (! $mobileAuthToken || $mobileAuthToken->isLoginTokenExpired()) {
            return view('auth.mobile-login-error', [
                'error' => 'invalid_token',
                'message' => 'Token ไม่ถูกต้องหรือหมดอายุ กรุณาลองใหม่',
            ]);
        }

        // ตรวจสอบ credentials
        if (! Auth::attempt([
            'email' => $request->email,
            'password' => $request->password,
        ])) {
            Log::warning('Mobile login failed - invalid credentials', [
                'email' => $request->email,
                'ip' => $request->ip(),
            ]);

            // Redirect กลับไปหน้า login พร้อม token และ state (preserve query params)
            return redirect()->route('mobile-login.show', [
                'token' => $request->token,
                'state' => $request->state,
            ])
                ->withInput(['email' => $request->email])
                ->withErrors(['email' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง']);
        }

        Log::info('Mobile login successful - proceeding to authorize', [
            'user_id' => Auth::id(),
            'email' => $request->email,
        ]);

        // Regenerate session to prevent session fixation
        $request->session()->regenerate();

        // เพิ่งใส่รหัสผ่านถูก จึงไม่ต้องยืนยันตัวซ้ำ
        $user = Auth::user();
        $proven = app(OwnerConfirmationService::class)->provesOwner($user, OwnerConfirmationService::PASSWORD);

        return app(TwoFactorService::class)->loginPassed($user)
            ? $this->issueAuthCode($request, $mobileAuthToken, $proven)
            : app(MobileAppLogin::class)->askTwoFactor($user, $mobileAuthToken, $request->token, $proven, true);
    }

    /**
     * อนุมัติให้แอพเข้าถึง จากเบราว์เซอร์ที่ login อยู่แล้ว
     *
     * 🔒 บัญชีที่ไม่ได้เพิ่งสมัคร ต้องยืนยันตัวเจ้าของก่อน (OwnerConfirmationService)
     *
     * 🩹 (2026-05-08) เปลี่ยนชื่อ authorize() → authorizeApp()
     *   เหตุผล: PHP Fatal Error — signature ขัดกับ Controller::authorize($ability, $arguments)
     *   ที่ inherit มาจาก AuthorizesRequests trait → autoload fail → 500 ทุก route
     */
    public function authorizeApp(Request $request): View|RedirectResponse
    {
        $request->validate([
            'token' => 'required|string',
            'state' => 'required|string',
        ]);

        $loginToken = $request->token;
        $state = $request->state;

        Log::info('Mobile authorize - starting', [
            'token_prefix' => substr($loginToken, 0, 10).'...',
            'state' => $state,
            'user_id' => Auth::id(),
            'is_authenticated' => Auth::check(),
        ]);

        // ค้นหา token
        $loginTokenHash = hash('sha256', $loginToken);
        $mobileAuthToken = MobileAuthToken::where('login_token', $loginTokenHash)
            ->where('state', $state)
            ->whereNull('used_at')
            ->first();

        if (! $mobileAuthToken) {
            Log::warning('Mobile authorize - token not found', [
                'token_hash_prefix' => substr($loginTokenHash, 0, 10).'...',
                'state' => $state,
            ]);

            return view('auth.mobile-login-error', [
                'error' => 'invalid_token',
                'message' => 'Token ไม่ถูกต้อง กรุณาเริ่มต้นใหม่จากแอพ',
            ]);
        }

        if ($mobileAuthToken->isLoginTokenExpired()) {
            Log::warning('Mobile authorize - token expired', [
                'token_id' => $mobileAuthToken->id,
                'expires_at' => $mobileAuthToken->login_token_expires_at,
            ]);

            return view('auth.mobile-login-error', [
                'error' => 'expired',
                'message' => 'Session หมดอายุ กรุณาลองใหม่',
            ]);
        }

        /** @var User $user */
        $user = Auth::user();
        $approval = $this->approvalState($user);

        if ($approval === self::APPROVAL_CONFIRM) {
            return redirect()->route('account.confirm', [
                'purpose' => OwnerConfirmationService::APP_LOGIN,
                'back' => route('mobile-login.show', ['token' => $loginToken, 'state' => $state], false),
            ]);
        }

        // บัญชีนี้ไม่มีอะไรให้ยืนยัน → หน้าเดิมบอกให้เข้าสู่ระบบใหม่
        if ($approval === self::APPROVAL_SIGN_IN) {
            return redirect()->route('mobile-login.show', ['token' => $loginToken, 'state' => $state]);
        }

        $confirmed = app(OwnerConfirmationService::class)->takeGrant($user, OwnerConfirmationService::APP_LOGIN);
        $response = $this->issueAuthCode($request, $mobileAuthToken, true);

        // ผู้ใช้ที่เพิ่งสมัครไม่ต้องแจ้ง (กำลังเข้าแอปครั้งแรก)
        if ($confirmed) {
            $device = Str::limit(trim((string) $mobileAuthToken->device_name), 40);
            app(AccountSecurityNotice::class)->send($user, 'แอปเข้าสู่ระบบบัญชีของคุณ',
                'มีการอนุญาตให้แอปเข้าสู่ระบบจากเว็บ'.($device !== '' ? ' (เครื่อง '.$device.')' : ''));
        }

        return $response;
    }

    /**
     * หน้าอนุญาตของบัญชีนี้ทำอะไรได้ตอนนี้: อนุญาตได้เลย / ต้องยืนยันตัวก่อน / ต้องเข้าสู่ระบบใหม่
     */
    private function approvalState(User $user): string
    {
        $confirm = app(OwnerConfirmationService::class);

        return match (true) {
            ! $confirm->needed($user, OwnerConfirmationService::APP_LOGIN),
            $confirm->hasGrant($user, OwnerConfirmationService::APP_LOGIN) => self::APPROVAL_READY,
            $confirm->methods($user, OwnerConfirmationService::APP_LOGIN) !== [] => self::APPROVAL_CONFIRM,
            default => self::APPROVAL_SIGN_IN,
        };
    }

    /**
     * ออก auth_code ให้แอปแลก token แล้วพากลับแอป
     */
    private function issueAuthCode(Request $request, MobileAuthToken $mobileAuthToken, bool $ownerProven): View
    {
        $state = $request->state;

        // สร้าง auth_code
        $authCode = Str::random(64);

        // อัพเดท token
        $mobileAuthToken->update([
            'auth_code' => hash('sha256', $authCode),
            'auth_code_expires_at' => now()->addSeconds(self::AUTH_CODE_EXPIRY),
            'user_id' => Auth::id(),
            'owner_proven' => $ownerProven,
            'two_factor_passed' => app(TwoFactorService::class)->loginProven(Auth::user()),
        ]);

        Log::info('Mobile login authorized successfully', [
            'user_id' => Auth::id(),
            'device_id' => $mobileAuthToken->device_id,
            'device_name' => $mobileAuthToken->device_name,
            'ip' => $request->ip(),
        ]);

        // Redirect กลับแอพ
        $redirectUrl = 'thaiprompt://auth?'.http_build_query([
            'code' => $authCode,
            'state' => $state,
        ]);

        return view('auth.mobile-login-redirect', [
            'redirectUrl' => $redirectUrl,
            'authCode' => $authCode,
            'state' => $state,
        ]);
    }

    /**
     * "ใช้บัญชีอื่น" บนหน้ายืนยัน — ออกจากระบบเว็บในเบราว์เซอร์นี้ แล้วกลับหน้าเข้าสู่ระบบของแอปด้วย token เดิม
     *
     * ใช้เมื่อเบราว์เซอร์ในมือถือค้าง session ของบัญชีอื่น (หรือของคนอื่นที่เคยใช้เครื่อง)
     * POST + CSRF เท่านั้น (กันเว็บอื่นสั่งออกจากระบบ) · ปลายทางเป็น route ของเราเสมอ (ไม่มี open redirect)
     */
    public function switchAccount(Request $request): RedirectResponse
    {
        $loginToken = MobileAppLogin::text($request->input('token'));
        $state = MobileAppLogin::text($request->input('state'));

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($loginToken === '' || $state === '') {
            return redirect()->route('login');
        }

        return redirect()->route('mobile-login.show', [
            'token' => $loginToken,
            'state' => $state,
        ]);
    }

    /**
     * ปฏิเสธการ authorize
     */
    public function deny(Request $request): RedirectResponse
    {
        // 🐛 แก้ 2026-12-18: ต้องเป็นข้อความเท่านั้น (token[]=x ส่งมาเป็น array → เดิมระเบิด 500 ที่ hash())
        $loginToken = MobileAppLogin::text($request->input('token'));
        $state = MobileAppLogin::text($request->input('state'));

        if ($loginToken !== '' && $state !== '') {
            $loginTokenHash = hash('sha256', $loginToken);
            MobileAuthToken::where('login_token', $loginTokenHash)
                ->where('state', $state)
                ->delete();
        }

        // Redirect กลับแอพพร้อม error
        $redirectUrl = 'thaiprompt://auth?'.http_build_query([
            'error' => 'access_denied',
            'state' => $state !== '' ? $state : null,
        ]);

        return redirect($redirectUrl);
    }
}
