<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\OwnerConfirmationController;
use App\Models\LineLoginLog;
use App\Models\MlmMember;
use App\Models\User;
use App\Services\Auth\LineAccountLink;
use App\Services\Auth\MobileAppLogin;
use App\Services\LineService;
use App\Services\LineTokenService;
use App\Services\ReferralShareService;
use App\Services\Security\OwnerConfirmationService;
use App\Services\TwoFactorService;
use App\Support\LocalRedirect;
use App\Support\PendingReferral;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LineLoginController extends Controller
{
    /**
     * key ใน cache ของ state ที่ออกให้แอป (ใช้ครั้งเดียว — API mobile-callback ดึงออกตอนแลก token)
     */
    public const MOBILE_STATE_CACHE_PREFIX = 'line_mobile_login_state:';

    /**
     * อายุ state ของแอป — นานพอให้ผู้ใช้ล็อกอิน LINE / กดยินยอมเสร็จ
     */
    public const MOBILE_STATE_TTL_MINUTES = 15;

    /**
     * ยืนยันตัวแล้วต้องเลือกบัญชี LINE ให้เสร็จภายในกี่นาที
     */
    private const LINK_CONFIRM_MINUTES = 15;

    /** หน้าที่จะพากลับหลังเชื่อมต่อ LINE (จาก ?back= ของปุ่มที่กด) */
    private const LINK_BACK_SESSION = 'line_link_back';

    protected LineService $lineService;

    protected LineTokenService $tokenService;

    public function __construct(LineService $lineService, LineTokenService $tokenService)
    {
        $this->lineService = $lineService;
        $this->tokenService = $tokenService;
    }

    /**
     * Redirect to LINE Login
     *
     * รองรับทั้งการ login ปกติและ mobile app login
     */
    public function redirect(Request $request): RedirectResponse
    {
        if (! $this->lineService->isConfigured()) {
            // ถ้ามาจาก mobile auth flow ให้ redirect กลับไปหน้า error
            if ($request->has('mobile_token')) {
                return redirect()->route('mobile-login.show', [
                    'token' => $request->get('mobile_token'),
                    'state' => $request->get('state'),
                ])->with('error', 'LINE Login is not configured.');
            }

            return redirect()->route('login')
                ->with('error', 'LINE Login is not configured. Please contact administrator.');
        }

        // 🧹 ล้างค่า LINE ที่ค้างจากรอบก่อน (เช่น สมัครไม่ผ่านแล้วกดใหม่)
        // ไม่งั้น LINE ID / ref / ปลายทาง / โหมดเชื่อมบัญชีของรอบเก่าจะติดมากับรอบนี้
        Session::forget([
            'line_temp_profile',
            'line_login_referral',
            'line_login_member_type',
            'line_login_redirect',
            'line_login_origin',
            'line_mobile_token',
            'line_mobile_state',
            'line_link_state',
            'line_link_mode',
        ]);

        // Generate and store state for CSRF protection
        $state = Str::random(40);
        Session::put('line_login_state', $state);

        // Store intended URL for redirect after login
        if ($request->has('redirect')) {
            Session::put('line_login_redirect', $request->get('redirect'));
        } elseif ($meeting = LocalRedirect::meetingInvite()) {
            Session::put('line_login_redirect', $meeting);
        }

        // Store referral code if present
        // 🐛 Fix 2026-12-16: ล้างรหัสเก่าก่อนทุกครั้ง — เดิมรหัสจากลิงก์ก่อนหน้า (เครื่องที่ใช้ร่วมกัน /
        // คนเปิดลิงก์ชวนแล้วล็อกอินบัญชีเดิม) ค้างใน session แล้วไปติดคนถัดไปที่กดปุ่ม LINE เปล่าๆ
        Session::forget('line_login_referral');
        // 🐛 Fix 2026-12-18: ปุ่มที่ไม่มี ?ref (เช่น ปุ่ม LINE หน้าเข้าสู่ระบบ) → ใช้รหัสจากลิงก์เชิญที่เพิ่งเปิด
        // เดิมกดล็อกอิน LINE รอบสองแล้วรหัสผู้ชวนหาย ผู้สมัครไปอยู่ใต้ผู้แนะนำตั้งต้นแทน
        $ref = \App\Support\PendingReferral::resolve($request->query('ref'));
        if ($ref !== null) {
            Session::put('line_login_referral', $ref);
        }

        // 🧭 (2026-12-17) ประเภทสมาชิกที่เลือกในหน้าสมัครด้วย LINE (ผู้บริโภค/นักธุรกิจ) → ส่งต่อไปฟอร์ม /register
        $memberType = $request->query('member_type');
        if (in_array($memberType, \App\Models\MlmMember::TYPES, true)) {
            Session::put('line_login_member_type', $memberType);
        }

        // เก็บ origin page เพื่อ redirect กลับเมื่อเกิด error
        // ถ้ามาจากหน้า register จะกลับไปหน้า register แทนหน้า login
        $referer = $request->headers->get('referer', '');
        if (str_contains($referer, '/register')) {
            Session::put('line_login_origin', 'register');
        } else {
            Session::put('line_login_origin', 'login');
        }

        // เก็บ mobile auth token ถ้ามาจาก mobile app (สำหรับ LINE login)
        if ($request->has('mobile_token') && $request->has('state')) {
            Session::put('line_mobile_token', $request->get('mobile_token'));
            Session::put('line_mobile_state', $request->get('state'));

            Log::info('LINE Login from mobile app', [
                'mobile_token' => substr($request->get('mobile_token'), 0, 10).'...',
                'mobile_state' => $request->get('state'),
            ]);
        }

        $authUrl = $this->lineService->getAuthorizationUrl($state);

        return redirect($authUrl);
    }

    /**
     * Handle LINE Login callback
     *
     * ✅ รองรับทั้ง 2 flows:
     * 1. Login flow (guest) — ผู้ใช้ใหม่/เดิมเข้าสู่ระบบด้วย LINE
     * 2. Link flow (authenticated) — ผู้ใช้ที่ login แล้วต้องการเชื่อมต่อ LINE
     *    (เมื่อ link() redirect ไป LINE OAuth แล้ว LINE redirect กลับมาที่นี่)
     * 3. Mobile app flow — แอปขอ URL จาก API (MobileApiController::getLineLoginUrl)
     *    แอปใช้ callback เดียวกับเว็บ (LINE ลงทะเบียน callback ไว้แค่ตัวนี้) → ส่งต่อเข้าแอปผ่าน deep link
     * 4. ยืนยันตัวเจ้าของด้วย LINE ที่ผูกไว้ (OwnerConfirmationService)
     */
    public function callback(Request $request): RedirectResponse|View
    {
        // 📱 state ที่ API ออกให้แอป → ไม่ใช่ของเว็บ ส่ง code กลับเข้าแอป (แอปเป็นคนแลก token เอง)
        // เช็คก่อน link mode: เบราว์เซอร์ในแอปอาจมี session เว็บที่ค้าง line_link_mode อยู่
        $state = (string) $request->get('state', '');
        if ($state !== '' && Cache::has(self::MOBILE_STATE_CACHE_PREFIX.$state)) {
            return $this->mobileCallback($request);
        }

        // 🔒 ยืนยันตัวเจ้าของด้วย LINE ที่ผูกไว้ — เช็คก่อน link mode ที่อาจค้างอยู่ (ดูจาก state จึงไม่ปนกัน)
        if (Auth::check() && $state !== '' && app(OwnerConfirmationService::class)->isLineReturn($state)) {
            return app(OwnerConfirmationController::class)->lineReturn($request);
        }

        // ✅ ตรวจสอบว่าเป็น link mode หรือไม่ (มาจาก line-required page → link())
        // link() เก็บ state เป็น 'line_link_state' (ไม่ใช่ 'line_login_state')
        // ดังนั้นต้อง forward ไป linkCallback() เพื่อใช้ state key ที่ถูกต้อง
        if (Session::get('line_link_mode') && Auth::check()) {
            Log::info('LINE callback: detected link mode — forwarding to linkCallback()', [
                'user_id' => Auth::id(),
            ]);

            return $this->linkCallback($request);
        }

        // ดึง origin page เพื่อ redirect กลับเมื่อเกิด error
        $origin = Session::get('line_login_origin', 'login');
        $errorRoute = $origin === 'register' ? 'register' : 'login';
        $referralCode = Session::get('line_login_referral');

        // สร้าง redirect URL พร้อม referral code ถ้ามี
        $getErrorRedirect = function ($errorMessage) use ($errorRoute, $referralCode) {
            $redirect = redirect()->route($errorRoute);
            if ($errorRoute === 'register' && $referralCode) {
                $redirect = redirect()->route($errorRoute, ['ref' => $referralCode]);
            }

            return $redirect->with('error', $errorMessage);
        };

        // Verify state to prevent CSRF
        $state = Session::get('line_login_state');
        if (! $state || $state !== $request->get('state')) {
            Log::warning('LINE Login state mismatch', [
                'expected' => $state,
                'received' => $request->get('state'),
            ]);
            Session::forget('line_login_origin');

            return $getErrorRedirect('การยืนยันตัวตนไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง');
        }

        Session::forget('line_login_state');

        // Check for errors
        if ($request->has('error')) {
            $lineError = $request->get('error');
            $errorDesc = $request->get('error_description', 'Unknown error');

            Log::warning('LINE Login error', [
                'error' => $lineError,
                'error_description' => $errorDesc,
            ]);

            Session::forget('line_login_origin');

            // แปลง error message ให้เข้าใจง่าย
            $userMessage = match ($lineError) {
                'access_denied' => 'คุณยกเลิกการเข้าสู่ระบบด้วย LINE กรุณาลองใหม่อีกครั้ง',
                'invalid_request' => 'คำขอไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง',
                'unauthorized_client' => 'ระบบ LINE ยังไม่พร้อมใช้งาน กรุณาติดต่อผู้ดูแลระบบ',
                'server_error' => 'เกิดข้อผิดพลาดจาก LINE กรุณาลองใหม่ภายหลัง',
                default => 'เกิดข้อผิดพลาดในการเข้าสู่ระบบด้วย LINE: '.$errorDesc,
            };

            return $getErrorRedirect($userMessage);
        }

        // Get authorization code
        $code = $request->get('code');
        if (! $code) {
            Session::forget('line_login_origin');

            return $getErrorRedirect('ไม่ได้รับรหัสยืนยันจาก LINE กรุณาลองใหม่อีกครั้ง');
        }

        try {
            // Exchange code for access token
            $tokenData = $this->lineService->getAccessToken($code);
            $accessToken = $tokenData['access_token'];

            // Get user profile
            $profile = $this->lineService->getUserProfile($accessToken);
            $lineUserId = $profile['userId'];
            $displayName = $profile['displayName'] ?? 'LINE User';
            $pictureUrl = $profile['pictureUrl'] ?? null;
            $email = $profile['email'] ?? null;

            // Find existing user by LINE user ID
            $user = User::where('line_user_id', $lineUserId)->first();

            if ($user) {
                // Update LINE info (without token)
                $user->update([
                    'line_display_name' => $displayName,
                    'line_picture_url' => $pictureUrl,
                    'line_linked_at' => now(),
                    'line_verified' => true,
                ]);

                // Store encrypted access token securely
                $expiresIn = $tokenData['expires_in'] ?? null;
                $this->tokenService->storeAccessToken($user, $accessToken, $expiresIn);

                // Log action
                LineLoginLog::logAction($lineUserId, 'login', $user->id, [
                    'display_name' => $displayName,
                ]);

                // ตรวจสอบว่ามาจาก mobile app หรือไม่
                $mobileToken = Session::get('line_mobile_token');
                $mobileState = Session::get('line_mobile_state');

                if ($mobileToken && $mobileState) {
                    // ล้าง session
                    Session::forget('line_mobile_token');
                    Session::forget('line_mobile_state');
                    Session::forget('line_login_redirect');

                    // 📱 (2026-09-27) ไม่ล็อกอินเว็บในเบราว์เซอร์ของมือถือ — แอปใช้แค่ auth code
                    //    (Custom Tab แชร์ cookie กับ Chrome — ไม่ทิ้ง session เว็บค้างไว้ให้คนหยิบมือถือไปใช้ต่อ)
                    //    ผู้ใช้ LINE ใหม่ที่ต้องไปหน้าสมัคร ไม่ผ่านจุดนี้ (อยู่ด้านล่าง ใช้ session ตามเดิม)
                    return $this->authorizeMobileApp($user, $mobileToken, $mobileState, $tokenData['id_token'] ?? null);
                }

                // จำการเข้าสู่ระบบไว้เหมือน Google / Facebook — เดิมหลุดเมื่อไม่ได้ใช้ 2 ชั่วโมง ต้องล็อกอิน LINE ใหม่เรื่อยๆ
                Auth::login($user, true);

                // Regenerate session เพื่อป้องกัน session fixation + สร้าง CSRF token ใหม่
                $request->session()->regenerate();

                // Redirect to intended page (user home - App-Like Interface)
                // 🔐 ปลายทางต้องเป็นหน้าในเว็บเราเท่านั้น (กัน open redirect ผ่าน ?redirect=https://เว็บอื่น)
                $redirect = LocalRedirect::sanitize(Session::get('line_login_redirect')) ?? route('user.home');
                Session::forget('line_login_redirect');

                return redirect($redirect)
                    ->with('success', 'เข้าสู่ระบบด้วย LINE สำเร็จ!');
            }

            // ✨ (2026-12-18) ผู้ใช้ LINE ใหม่ → สมัครให้ทันทีแล้วเข้าระบบเลย ไม่ต้องกรอกอะไร (เจ้าของสั่ง)
            //    เดิมพาไปฟอร์มสมัคร (ชื่อ/อีเมล/รหัสผ่าน) — คนกรอกไม่จบ แล้วล็อกอิน LINE รอบถัดไปก็วนกลับมาฟอร์มเดิม
            //    อีเมลจริง + KYC ไปบังคับตอนถอนเงิน (WithdrawalService) · เปลี่ยนอีเมลได้ที่หน้าโปรไฟล์
            return $this->signUpNewLineUser($request, [
                'line_user_id' => $lineUserId,
                'line_display_name' => $displayName,
                'line_picture_url' => $pictureUrl,
                'line_access_token' => $accessToken,
            ], $getErrorRedirect);

        } catch (\Exception $e) {
            Log::error('LINE Login callback error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            Session::forget('line_login_origin');

            return $getErrorRedirect('เกิดข้อผิดพลาดในการเข้าสู่ระบบด้วย LINE กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * อีเมลแทนชั่วคราวของบัญชีที่สมัครด้วย LINE (LINE Login ไม่ส่งอีเมลมาให้)
     *
     * โดเมน @thaiprompt.local สงวนไว้ให้ระบบ (NotReservedEmailDomain) — ผู้ใช้ตั้งเองไม่ได้ จึงไม่ชนกับใคร
     * prefix "lineoauth_" แยกจากบัญชีที่บอทดูดวงสร้าง (line_{uid}@ — LINE ID คนละ provider)
     */
    public static function signupEmail(string $lineUserId): string
    {
        return 'lineoauth_'.$lineUserId.'@thaiprompt.local';
    }

    /**
     * สมัครสมาชิกให้ผู้ใช้ LINE ใหม่ทันที แล้วเข้าระบบ (กดล็อกอิน LINE ครั้งเดียวจบ)
     *
     * - ชื่อ = ชื่อ LINE · อีเมล = signupEmail() · รหัสผ่านสุ่ม (เข้าผ่าน LINE — ตั้งอีเมลจริงภายหลังได้ที่โปรไฟล์)
     * - ผู้แนะนำ: รหัสจากลิงก์เชิญ (line_login_referral) → ใช้ไม่ได้/ไม่มี = ผู้แนะนำตั้งต้น (เหมือน Facebook/Google)
     * - ประเภทสมาชิกที่เลือกไว้ก่อนกดปุ่ม LINE (line_login_member_type) — ไม่เลือก = ผู้บริโภค
     * - สร้าง user + สมาชิก MLM ด้วย RegisterController::createAccount ตัวเดียวกับฟอร์มสมัคร (ผังผู้บริโภค/binary/ผังผู้บริหารเหมือนเดิม)
     * - ไม่ push ข้อความต้อนรับทาง LINE: โควต้า push มีจำกัด (300/เดือน) และข้อความมี {email} ซึ่งตอนนี้เป็นอีเมลแทนชั่วคราว
     *
     * @param  array{line_user_id: string, line_display_name: ?string, line_picture_url: ?string, line_access_token: string}  $lineProfile
     * @param  \Closure(string): RedirectResponse  $fail  กลับหน้าเดิมพร้อมข้อความ error
     */
    protected function signUpNewLineUser(Request $request, array $lineProfile, \Closure $fail): RedirectResponse|View
    {
        $lineUserId = $lineProfile['line_user_id'];

        $referralCode = Session::get('line_login_referral');
        $sponsor = is_string($referralCode) && $referralCode !== ''
            ? app(ReferralShareService::class)->sponsorFromCode($referralCode)
            : null;
        if ($sponsor === null && is_string($referralCode) && $referralCode !== '') {
            Log::info('LINE one-tap signup: รหัสผู้แนะนำใช้ไม่ได้ → ใช้ผู้แนะนำตั้งต้น', ['ref' => $referralCode]);
        }

        $memberType = Session::pull('line_login_member_type');
        $memberType = in_array($memberType, MlmMember::TYPES, true) ? $memberType : null;

        $userData = [
            'name' => Str::limit(trim((string) ($lineProfile['line_display_name'] ?? '')) ?: 'LINE User', 250, ''),
            'email' => self::signupEmail($lineUserId),
            'password' => Hash::make(Str::random(40)),
        ] + RegisterController::newUserDefaults() + RegisterController::lineProfileFields($lineProfile);

        $registrar = app(RegisterController::class);

        try {
            [$user, $member, $sponsor] = $registrar->createAccount($request, $userData, $lineProfile, $sponsor, $memberType);
        } catch (\Throwable $e) {
            // กดซ้ำ/สองแท็บพร้อมกัน → อีกคำขอสร้างบัญชีไปก่อนแล้ว (line_user_id unique) → เข้าบัญชีนั้นแทน
            $existing = User::where('line_user_id', $lineUserId)->first();
            if (! $existing) {
                Log::error('LINE one-tap signup failed (rolled back)', [
                    'line_user_id' => $lineUserId,
                    'sponsor_id' => $sponsor?->id,
                    'error' => Str::limit($e->getMessage(), 300),
                ]);

                return $fail('สมัครสมาชิกด้วย LINE ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
            }

            return $this->finishLineSignIn($request, $existing, 'เข้าสู่ระบบด้วย LINE สำเร็จ!');
        }

        LineLoginLog::logAction($lineUserId, 'register', $user->id, [
            'display_name' => $lineProfile['line_display_name'] ?? null,
            'member_code' => $member->member_code,
            'sponsor_id' => $sponsor?->id,
            'one_tap' => true,
        ]);

        Session::forget(['line_temp_profile', 'line_login_referral', 'line_login_origin']);
        PendingReferral::forget();

        Log::info('LINE one-tap signup: สร้างบัญชีใหม่', [
            'user_id' => $user->id,
            'member_code' => $member->member_code,
            'sponsor_id' => $sponsor?->id,
            'member_type' => $member->member_type ?? null,
        ]);

        // ส่งไปเพิ่มเพื่อน LINE ตามที่มาของการสมัคร (เช่น ตลาดไทยพร้อม) — เหมือนฟอร์มสมัคร
        $addFriendUrl = $registrar->getAddFriendRedirectUrl($request);

        return $this->finishLineSignIn($request, $user, 'สมัครสมาชิกสำเร็จ! ยินดีต้อนรับ', $addFriendUrl, true);
    }

    /**
     * เข้าระบบบัญชีที่เพิ่งสมัครด้วย LINE (เว็บ หรือส่งต่อเข้าแอปมือถือ)
     *
     * @param  string|null  $addFriendUrl  มี = พาไปเพิ่มเพื่อน LINE OA ก่อน (ตลาดไทยพร้อม)
     * @param  bool  $isNewAccount  บัญชีใหม่ → แนบปุ่มเพิ่มเพื่อน LINE OA ให้หน้า home แสดง
     */
    protected function finishLineSignIn(Request $request, User $user, string $message, ?string $addFriendUrl = null, bool $isNewAccount = false): RedirectResponse|View
    {
        // 📱 มาจากแอปมือถือ → ส่ง auth code เข้าแอป ไม่ล็อกอินเว็บในเบราว์เซอร์ (เหมือนผู้ใช้เดิม)
        $mobileToken = Session::get('line_mobile_token');
        $mobileState = Session::get('line_mobile_state');
        if ($mobileToken && $mobileState) {
            Session::forget(['line_mobile_token', 'line_mobile_state', 'line_login_redirect']);

            return $this->authorizeMobileApp($user, $mobileToken, $mobileState);
        }

        Auth::login($user, true);

        // Regenerate session เพื่อป้องกัน session fixation + สร้าง CSRF token ใหม่
        $request->session()->regenerate();

        if ($addFriendUrl) {
            Session::forget('line_login_redirect');

            return redirect($addFriendUrl)->with('success', $message);
        }

        // 🔐 ปลายทางต้องเป็นหน้าในเว็บเราเท่านั้น (กัน open redirect ผ่าน ?redirect=https://เว็บอื่น)
        $redirect = redirect(LocalRedirect::sanitize(Session::pull('line_login_redirect')) ?? route('user.home'))
            ->with('success', $message);

        // บัญชีใหม่ → หน้า home แสดงการ์ดเพิ่มเพื่อน LINE OA ของ Thaiprompt (เหมือนฟอร์มสมัคร)
        if ($isNewAccount && ($oaAddFriendUrl = $this->lineService->getOaAddFriendUrl())) {
            $redirect->with('line_add_friend_url', $oaAddFriendUrl);
        }

        return $redirect;
    }

    /**
     * ขอยกเลิกการเชื่อมต่อ LINE — ต้องยืนยันตัวเจ้าของก่อนเสมอ (ยกเลิกจริงที่ OwnerConfirmationController)
     */
    public function unlink(Request $request): RedirectResponse
    {
        if ($blocked = app(LineAccountLink::class)->unlinkBlocked($request->user())) {
            return back()->with('error', $blocked);
        }

        return redirect()->route('account.confirm', OwnerConfirmationService::LINE_UNLINK);
    }

    /**
     * Link existing account with LINE
     */
    public function link(Request $request): RedirectResponse
    {
        if (! $this->lineService->isConfigured()) {
            return back()->with('error', 'ตอนนี้ยังเชื่อมต่อ LINE ไม่ได้ กรุณาลองใหม่ภายหลัง');
        }

        // หน้าที่กดปุ่มมา (?back=/user/dashboard) — จำไว้พากลับหลังผูกเสร็จ ผ่านหน้ายืนยันตัวแล้วก็ยังกลับถูกหน้า
        $back = LocalRedirect::sanitize($request->query('back'));
        if ($back) {
            Session::put(self::LINK_BACK_SESSION, $back);
            Session::forget('line_redirect_after');
        }

        // 🔒 (2026-12-23) บัญชีที่มีเจ้าของใช้อยู่แล้ว ต้องยืนยันตัวก่อนผูกหรือเปลี่ยน LINE
        //    (LINE ที่ผูกใช้เข้าสู่ระบบบัญชีนี้ได้ · สมัครใหม่ผ่าน LINE ไม่ผ่านที่นี่)
        $user = $request->user();
        $confirm = app(OwnerConfirmationService::class);
        $confirmed = $confirm->takeGrant($user, OwnerConfirmationService::LINE_LINK);
        if (! $confirmed && $confirm->needed($user, OwnerConfirmationService::LINE_LINK)) {
            return redirect()->route('account.confirm', array_filter([
                'purpose' => OwnerConfirmationService::LINE_LINK,
                'back' => $back,
            ]));
        }
        if (! $back && ! $confirmed) {
            Session::forget(self::LINK_BACK_SESSION); // เริ่มรอบใหม่จากหน้าอื่น ไม่ใช้ของรอบก่อน
        }

        // Generate state
        $state = Str::random(40);
        Session::put('line_link_state', $state);
        Session::put('line_link_mode', true);
        // ผลยืนยันผูกกับ state รอบนี้เท่านั้น (linkCallback ตรวจซ้ำ)
        Session::put('line_link_confirmed', $confirmed ? ['state' => $state, 'user_id' => $user->id, 'at' => now()->getTimestamp()] : null);

        $authUrl = $this->lineService->getAuthorizationUrl($state);

        return redirect($authUrl);
    }

    /**
     * Handle LINE linking callback
     */
    public function linkCallback(Request $request): RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('login')
                ->with('error', 'กรุณาเข้าสู่ระบบก่อนเชื่อมต่อบัญชี LINE');
        }

        $back = LocalRedirect::sanitize(Session::get(self::LINK_BACK_SESSION)) ?? route('user.profile');

        // Verify state
        $state = Session::get('line_link_state');
        if (! $state || $state !== $request->get('state')) {
            return redirect($back)
                ->with('error', 'หมดเวลาเชื่อมต่อ LINE กรุณากดเชื่อมต่อใหม่อีกครั้ง');
        }

        Session::forget('line_link_state');
        Session::forget('line_link_mode');
        $confirmation = (array) Session::pull('line_link_confirmed', []);
        $confirmed = ($confirmation['state'] ?? null) === $state
            && (int) ($confirmation['user_id'] ?? 0) === (int) Auth::id()
            && (int) ($confirmation['at'] ?? 0) >= now()->subMinutes(self::LINK_CONFIRM_MINUTES)->getTimestamp();

        $code = $request->get('code');
        if (! $code) {
            return redirect($back)
                ->with('info', 'ยังไม่ได้เชื่อมต่อ LINE กดเชื่อมต่อใหม่ได้ทุกเมื่อ');
        }

        try {
            Log::info('LINE linkCallback: เริ่มแลก code สำหรับ access token', [
                'user_id' => Auth::id(),
                'has_code' => ! empty($code),
            ]);

            // Exchange code for access token
            $tokenData = $this->lineService->getAccessToken($code);
            $accessToken = $tokenData['access_token'];

            Log::info('LINE linkCallback: แลก token สำเร็จ ดึง profile...', [
                'user_id' => Auth::id(),
            ]);

            // Get user profile
            $profile = $this->lineService->getUserProfile($accessToken);
            $lineUserId = $profile['userId'];
            $displayName = $profile['displayName'] ?? 'LINE User';
            $pictureUrl = $profile['pictureUrl'] ?? null;

            Log::info('LINE linkCallback: ได้ profile แล้ว', [
                'line_user_id' => $lineUserId,
                'display_name' => $displayName,
            ]);

            // Check if LINE account is already linked
            $existingUser = User::where('line_user_id', $lineUserId)
                ->where('id', '!=', Auth::id())
                ->first();

            if ($existingUser) {
                return redirect($back)
                    ->with('error', 'บัญชี LINE นี้ถูกเชื่อมต่อกับบัญชีอื่นอยู่แล้ว');
            }

            // Link LINE account
            $user = Auth::user();
            $previousLineId = $user->line_user_id;

            // 🔒 ตรวจซ้ำก่อนบันทึก: บัญชีอาจเพิ่งตั้ง PIN หรือผูก LINE ระหว่างนี้ · LINE เดิมของบัญชีผ่านได้ (ไม่ได้เปลี่ยนใคร)
            if (! $confirmed && $previousLineId !== $lineUserId
                && app(OwnerConfirmationService::class)->needed($user, OwnerConfirmationService::LINE_LINK)) {
                return redirect()->route('account.confirm', OwnerConfirmationService::LINE_LINK)
                    ->with('error', 'กรุณายืนยันตัวก่อนเชื่อมต่อบัญชี LINE');
            }

            $user->update([
                'line_user_id' => $lineUserId,
                'line_display_name' => $displayName,
                'line_picture_url' => $pictureUrl,
                'line_linked_at' => now(),
                'line_verified' => true,
            ]);

            Log::info('LINE linkCallback: อัพเดท user สำเร็จ เก็บ token...', [
                'user_id' => $user->id,
                'line_user_id' => $lineUserId,
            ]);

            // Store encrypted access token securely
            $expiresIn = $tokenData['expires_in'] ?? null;
            $this->tokenService->storeAccessToken($user, $accessToken, $expiresIn);

            // Log action
            LineLoginLog::logAction($lineUserId, 'link', $user->id, [
                'display_name' => $displayName,
            ]);

            // แจ้งเจ้าของ: LINE นี้เข้าบัญชีได้แล้ว
            if ($previousLineId !== $lineUserId) {
                app(LineAccountLink::class)->notifyLinked($user, (bool) $previousLineId);
            }

            // ✅ Redirect กลับไปหน้าที่ผู้ใช้ต้องการ (เช่น wallet)
            // RequireLineUid middleware เก็บ URL ไว้ใน 'line_redirect_after'
            $redirectAfter = session()->pull('line_redirect_after');

            Session::forget(self::LINK_BACK_SESSION);

            Log::info('LINE linkCallback: เชื่อมต่อสำเร็จ! redirect ไป '.($redirectAfter ?? $back), [
                'user_id' => $user->id,
            ]);

            return redirect($redirectAfter ?? $back)
                ->with('success', 'เชื่อมต่อบัญชี LINE สำเร็จ!');

        } catch (\Exception $e) {
            Log::error('LINE linking error — DETAILED', [
                'error' => $e->getMessage(),
                'exception_class' => get_class($e),
                'file' => $e->getFile(),
                'line_number' => $e->getLine(),
                'user_id' => Auth::id(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect($back)
                // 🔒 ห้ามต่อข้อความ exception ให้ผู้ใช้เห็น (QueryException มี SQL/อีเมลอยู่ข้างใน) — รายละเอียดอยู่ใน log แล้ว
                ->with('error', 'เกิดข้อผิดพลาดในการเชื่อมต่อบัญชี LINE กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * Handle LINE Login callback สำหรับ Mobile App
     *
     * รับ GET request จาก LINE OAuth แล้ว redirect ไป app deep link
     * เพราะ LINE OAuth รองรับแค่ HTTPS redirect URI ไม่รองรับ custom scheme
     */
    public function mobileCallback(Request $request): RedirectResponse|View
    {
        // รับ code และ state จาก LINE OAuth
        $code = $request->get('code');
        $state = $request->get('state');
        $error = $request->get('error');
        $errorDescription = $request->get('error_description');

        // ถ้า LINE ส่ง error กลับมา
        if ($error) {
            Log::warning('LINE Mobile Login error from LINE', [
                'error' => $error,
                'error_description' => $errorDescription,
            ]);

            // Redirect ไป app deep link พร้อม error
            $deepLink = 'thaiprompt://login?'.http_build_query([
                'error' => $error,
                'error_description' => $errorDescription ?? 'LINE Login failed',
            ]);

            return $this->renderMobileRedirectPage($deepLink, 'เกิดข้อผิดพลาดในการเข้าสู่ระบบ LINE');
        }

        // ตรวจสอบว่ามี code หรือไม่
        if (! $code) {
            Log::warning('LINE Mobile Login - missing code');

            $deepLink = 'thaiprompt://login?'.http_build_query([
                'error' => 'missing_code',
                'error_description' => 'Authorization code not received',
            ]);

            return $this->renderMobileRedirectPage($deepLink, 'ไม่ได้รับ authorization code');
        }

        Log::info('LINE Mobile Login callback received', [
            'has_code' => ! empty($code),
            'state' => $state,
        ]);

        // สร้าง deep link URL พร้อม code และ state
        $deepLink = 'thaiprompt://login?'.http_build_query([
            'code' => $code,
            'state' => $state ?? '',
        ]);

        return $this->renderMobileRedirectPage($deepLink, 'กำลังกลับสู่แอป...');
    }

    /**
     * แสดงหน้า redirect ไป mobile app
     *
     * @param  string  $deepLink  URL ของ deep link
     * @param  string  $message  ข้อความที่แสดง
     */
    protected function renderMobileRedirectPage(string $deepLink, string $message): View
    {
        return view('auth.line-mobile-redirect', [
            'deepLink' => $deepLink,
            'message' => $message,
        ]);
    }

    /**
     * Authorize mobile app หลังจาก LINE login สำเร็จ
     *
     * สร้าง auth_code และ redirect กลับไปแอพผ่าน deep link
     * — ใช้ตัวกลางเดียวกับ Facebook / Google (App\Services\Auth\MobileAppLogin) พฤติกรรมเหมือนเดิมทุกอย่าง
     *
     * @param  User  $user  ผู้ใช้ที่ login สำเร็จ
     * @param  string  $mobileToken  login_token จาก mobile app (raw, unhashed)
     * @param  string  $mobileState  state จาก mobile app
     * @param  string|null  $idToken  id_token ที่ LINE ออกให้ครั้งนี้ (บอกว่าล็อกอินด้วยวิธีไหน)
     */
    protected function authorizeMobileApp(User $user, string $mobileToken, string $mobileState, ?string $idToken = null): RedirectResponse|View
    {
        $mobileLogin = app(MobileAppLogin::class);
        $via = OwnerConfirmationService::lineLoginVia($idToken);

        if (app(TwoFactorService::class)->loginPassed($user)) {
            return $mobileLogin->authorize($user, $mobileToken, $mobileState, 'line', $via);
        }

        $pending = $mobileLogin->findPending($mobileToken, $mobileState);
        if (! $pending) {
            return $mobileLogin->expiredView();
        }

        // หน้าใส่รหัสต้องล็อกอินเว็บก่อน — ใส่เสร็จแล้วออกจากระบบเว็บให้เอง (เบราว์เซอร์ของมือถือไม่ค้าง session)
        Auth::login($user);
        Session::regenerate();

        return $mobileLogin->askTwoFactor($user, $pending, $mobileToken, app(OwnerConfirmationService::class)->provesOwner($user, $via), false);
    }
}
