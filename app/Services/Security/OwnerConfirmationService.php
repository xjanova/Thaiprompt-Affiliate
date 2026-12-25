<?php

namespace App\Services\Security;

use App\Models\LineLoginLog;
use App\Models\User;
use App\Models\Wallet;
use App\Services\EmailOtpService;
use App\Services\LineService;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\WalletService;
use App\Support\AccountEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * 🔒 ยืนยันว่าคนที่ใช้เครื่องอยู่เป็นเจ้าของบัญชีจริง ก่อนทำเรื่องที่ทำให้คนอื่นเข้าถึงบัญชีหรือเงินได้ (2026-12-23)
 *
 * เครื่องหน้าร้านมักล็อกอินบัญชีเจ้าของค้างไว้ แค่ล็อกอินอยู่จึงไม่พอสำหรับ
 *   - ใช้ PIN แรกที่เพิ่งตั้งโอนเงินทันที (WALLET_PIN — ไม่ยืนยันก็รอครบเวลาได้)
 *   - ผูก เปลี่ยน หรือยกเลิกบัญชี LINE ที่ใช้เข้าสู่ระบบ (LINE_LINK, LINE_UNLINK)
 *   - ให้แอปเข้าบัญชีจากเบราว์เซอร์ที่ล็อกอินอยู่แล้ว (APP_LOGIN)
 *   - ออก QR จับคู่แอปแอดมิน (ADMIN_PAIR — แอดมินที่ใช้ 2FA อยู่ ยืนยันด้วยรหัส 2FA ในแอปแทน)
 *   - เพิ่มอีเมลแรกให้บัญชีที่ระบบตั้งอีเมลให้ (EMAIL_ADD)
 *   - ตั้งรหัสผ่านแรกให้บัญชีที่สมัครผ่าน LINE (PASSWORD_SET)
 *   - เปิด 2FA ครั้งแรก (TWO_FACTOR — คนที่เปิดก่อนจะเป็นคนถือรหัส เจ้าของจริงถอนเงินไม่ได้)
 *
 * หลักฐานที่ใช้ได้ (แสดงเฉพาะที่บัญชีนั้นมี):
 *   pin      PIN กระเป๋าเงินที่พ้นช่วงรอแล้ว
 *   password รหัสผ่านของบัญชี (ยกเว้นรหัสที่ระบบสุ่มให้ตอนสมัครผ่าน LINE)
 *   email    รหัส 6 หลักที่ส่งไปอีเมลเดิมของบัญชี
 *   line     ล็อกอิน LINE ที่ผูกไว้ใหม่อีกครั้ง (ไม่ใช่การล็อกอินอัตโนมัติ)
 *
 * ผู้ใช้ใหม่ที่สมัครผ่าน LINE ไม่ผ่านที่นี่เลย (LineLoginController::signUpNewLineUser)
 */
class OwnerConfirmationService
{
    public const LINE_LINK = 'line-link';

    public const LINE_UNLINK = 'line-unlink';

    public const WALLET_PIN = 'wallet-pin';

    public const APP_LOGIN = 'app-login';

    public const EMAIL_ADD = 'email-add';

    public const ADMIN_PAIR = 'admin-pair';

    public const PASSWORD_SET = 'password-set';

    public const TWO_FACTOR = 'two-factor';

    public const PURPOSES = [self::LINE_LINK, self::LINE_UNLINK, self::WALLET_PIN, self::APP_LOGIN, self::EMAIL_ADD, self::ADMIN_PAIR, self::PASSWORD_SET, self::TWO_FACTOR];

    public const PIN = 'pin';

    public const PASSWORD = 'password';

    public const EMAIL = 'email';

    public const LINE = 'line';

    /** เข้าแอปผ่านเบราว์เซอร์ที่บอกไม่ได้ว่าคนล็อกอินใส่ความลับอะไรไหม (Facebook, Google, LINE ที่ค้างอยู่) */
    public const BROWSER = 'browser';

    /**
     * ability ของ token แอปที่ยังไม่พิสูจน์ตัวเจ้าของ — ใช้แอปได้ตามปกติ แต่ PIN แรกที่ตั้งต้องรอก่อนโอนเงิน
     * (เก็บใน token เอง จึงติดไปตลอดอายุ token ไม่หายตอนล้างแคช)
     */
    private const UNPROVEN_TOKEN = 'first-pin-wait';

    /** บัญชี อีเมล หรือ LINE ที่อายุยังไม่ถึงเท่านี้ ถือว่าเพิ่งเพิ่ม */
    private const RECENT_HOURS = 24;

    /** ยืนยันผิดได้กี่ครั้งต่อช่วง (รหัสผ่านกับรหัสอีเมลนับรวมกัน · PIN ใช้ตัวนับของกระเป๋าเงิน) */
    private const MAX_FAILURES = 5;

    private const FAILURE_DECAY_SECONDS = 900;

    /** ยืนยันแล้วต้องทำต่อให้เสร็จภายในกี่นาที */
    public const GRANT_MINUTES = 10;

    /** เพิ่มอีเมลต้องรอรหัสจากกล่องใหม่ (ตั้งรหัสผ่านทำต่อกันในหน้าเดียว) เปิด 2FA ต้องติดตั้งแอปและสแกน QR จึงให้เวลานานกว่า */
    public const LONG_GRANT_MINUTES = 30;

    /** ล็อกอิน LINE ใหม่ต้องกลับมาภายในกี่นาที */
    private const LINE_RETURN_MINUTES = 10;

    /** วิธีล็อกอิน LINE ที่คนล็อกอินต้องมีความลับหรือโทรศัพท์ของเจ้าของ */
    private const STRONG_LINE_METHODS = ['pwd', 'lineqr'];

    /** ล็อกอินผ่านแอป LINE ในเครื่องเดียวกัน — พอสำหรับเข้าแอป แต่ไม่พอสำหรับยืนยันตัว */
    private const LINE_APP_LOGIN = 'lineautologin';

    /** กดต่อจากเซสชัน LINE ที่ค้างอยู่ในเบราว์เซอร์ */
    private const LINE_BROWSER_SESSION = 'linesso';

    private const LINE_SESSION = 'owner_confirm.line';

    public function __construct(
        private readonly WalletService $wallets,
        private readonly PosCurrentStaffService $webPin,
        private readonly EmailOtpService $otp,
        private readonly LineService $line,
    ) {}

    /**
     * ต้องยืนยันตัวก่อนทำเรื่องนี้ไหม
     */
    public function needed(User $user, string $purpose): bool
    {
        return match ($purpose) {
            self::WALLET_PIN => $this->webPinWaiting($user),
            self::LINE_UNLINK => (bool) $user->line_user_id,
            self::LINE_LINK => $this->lineLinkNeedsConfirm($user),
            self::APP_LOGIN => ! $this->isRecent($user->created_at),
            self::EMAIL_ADD => $this->emailAddNeedsConfirm($user),
            self::ADMIN_PAIR => ! $this->twoFactorInUse($user),
            self::PASSWORD_SET => $this->passwordSetNeedsConfirm($user),
            self::TWO_FACTOR => $this->twoFactorNeedsConfirm($user),
        };
    }

    // ── เข้าแอป ─────────────────────────────────────────────

    /**
     * การเข้าแอปครั้งนี้พิสูจน์ตัวเจ้าของแล้วไหม (ไม่ = token ที่ออกให้ ตั้ง PIN แรกแล้วต้องรอ)
     *
     * บัญชีที่เพิ่งสมัครผ่านเสมอ: ผู้ใช้ใหม่ตั้ง PIN ในแอปแล้วใช้ได้ทันที
     *
     * @param  string  $via  self::PASSWORD | self::LINE | self::BROWSER
     */
    public function provesOwner(User $user, string $via): bool
    {
        return $this->isRecent($user->created_at) || match ($via) {
            // รหัสผ่านรีเซ็ตผ่านอีเมลที่เพิ่งเพิ่มได้
            self::PASSWORD => ! $this->isRecent($user->email_added_at),
            self::LINE => ! $this->lineJustLinked($user),
            default => false,
        };
    }

    /**
     * ล็อกอิน LINE ผ่านเบราว์เซอร์ครั้งนี้ ใช้รหัส, QR หรือแอป LINE ในเครื่อง (ไม่ใช่เซสชัน LINE ที่ค้างในเบราว์เซอร์)
     *
     * @param  mixed  $idToken  id_token ที่ได้จากการแลก code กับ LINE โดยตรงเท่านั้น (จึงไม่ต้องตรวจลายเซ็นซ้ำ)
     */
    public static function lineLoginVia(mixed $idToken): string
    {
        $payload = is_string($idToken) ? (explode('.', $idToken)[1] ?? '') : '';
        $claims = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        $amr = (array) ($claims['amr'] ?? []);

        return array_intersect($amr, [...self::STRONG_LINE_METHODS, self::LINE_APP_LOGIN]) !== []
            && ! in_array(self::LINE_BROWSER_SESSION, $amr, true)
                ? self::LINE
                : self::BROWSER;
    }

    /**
     * abilities ของ token แอปที่จะออกให้
     *
     * @param  list<string>  $abilities
     * @return list<string>
     */
    public static function tokenAbilities(bool $ownerProven, array $abilities = ['*']): array
    {
        return $ownerProven ? $abilities : [...$abilities, self::UNPROVEN_TOKEN];
    }

    /** คำขอนี้มาจาก token แอปที่ยังไม่พิสูจน์ตัวเจ้าของไหม */
    public static function tokenUnproven(User $user): bool
    {
        return in_array(self::UNPROVEN_TOKEN, (array) ($user->currentAccessToken()?->abilities ?? []), true);
    }

    /**
     * บัญชีที่มี LINE หรือ PIN อยู่แล้ว ต้องยืนยันเสมอ
     * บัญชีที่ยังไม่มีทั้งสองอย่าง: ยืนยันเมื่อทำได้ เว้นแต่เพิ่งสมัคร
     * (บัญชีที่ไม่มีหลักฐานอะไรให้ตรวจเลย ผูกครั้งแรกได้ และเจ้าของได้แจ้งเตือน)
     */
    private function lineLinkNeedsConfirm(User $user): bool
    {
        if ($user->line_user_id || $this->wallet($user)?->hasPIN()) {
            return true;
        }

        return ! $this->isRecent($user->created_at) && $this->methods($user, self::LINE_LINK) !== [];
    }

    /**
     * อีเมลแรกใช้รีเซ็ตรหัสผ่านได้ จึงยืนยันเมื่อทำได้ เว้นแต่เพิ่งสมัคร
     * (บัญชีที่ไม่มีหลักฐานอะไรให้ตรวจเลย เพิ่มได้ แต่อีเมลนั้นใช้ยืนยันตัวไม่ได้ช่วงแรก และเจ้าของได้แจ้งเตือน)
     */
    private function emailAddNeedsConfirm(User $user): bool
    {
        return ! AccountEmail::isDeliverable($user->email)
            && ! $this->isRecent($user->created_at)
            && $this->methods($user, self::EMAIL_ADD) !== [];
    }

    /**
     * รหัสผ่านแรกเปิดทางเข้าบัญชีเพิ่มอีกทาง จึงใช้กติกาเดียวกับการเพิ่มอีเมลแรก
     * (บัญชีที่ตั้งรหัสเองแล้วไม่ผ่านที่นี่ — กรอกรหัสผ่านเดิมแทน)
     */
    private function passwordSetNeedsConfirm(User $user): bool
    {
        return $user->password_is_random
            && ! $this->isRecent($user->created_at)
            && $this->methods($user, self::PASSWORD_SET) !== [];
    }

    /**
     * เปิด 2FA ครั้งแรก: บัญชีที่มี PIN หรือ LINE หรือยืนยันทางอื่นได้ ต้องยืนยันก่อน เว้นแต่เพิ่งสมัคร
     * (เปิดอยู่แล้วแล้วเปลี่ยนวิธี ใช้รหัส 2FA ปัจจุบันยืนยันแทน — TwoFactorController::requireFreshVerification)
     */
    private function twoFactorNeedsConfirm(User $user): bool
    {
        if ($user->twoFactorSettings?->enabled || $this->isRecent($user->created_at)) {
            return false;
        }

        return $user->line_user_id || $this->wallet($user)?->hasPIN() || $this->methods($user, self::TWO_FACTOR) !== [];
    }

    /**
     * ใช้ 2FA อยู่ก่อนแล้ว (ที่เพิ่งเปิดยังไม่นับ เหมือนอีเมลและ LINE ที่เพิ่งเพิ่ม)
     * รหัสกู้คืนถูกสร้างทุกครั้งที่เปิด 2FA จึงใช้เป็นเวลาที่เปิด
     */
    private function twoFactorInUse(User $user): bool
    {
        $twoFactor = $user->twoFactorSettings;

        return (bool) $twoFactor?->enabled && ! $this->isRecent($twoFactor->recovery_codes_generated_at);
    }

    /**
     * วิธียืนยันที่บัญชีนี้ใช้ได้ตอนนี้ เรียงจากง่ายไปยาก
     *
     * @return list<string>
     */
    public function methods(User $user, string $purpose): array
    {
        $methods = [];

        // PIN ที่กำลังขอให้ใช้ได้ ยืนยันตัวเองไม่ได้
        if ($purpose !== self::WALLET_PIN && $this->wallet($user)?->hasPIN() && ! $this->webPinWaiting($user)) {
            $methods[] = self::PIN;
        }

        // อีเมลที่เพิ่งเพิ่มให้บัญชีซึ่งไม่เคยมีอีเมล ยังไม่พิสูจน์ว่าเป็นของเจ้าของ
        // (และรหัสผ่านรีเซ็ตผ่านอีเมลนั้นได้ จึงนับไม่ได้เหมือนกัน)
        if (AccountEmail::isDeliverable($user->email) && ! $this->isRecent($user->email_added_at)) {
            // รหัสผ่านที่ระบบสุ่มให้ตอนสมัครผ่าน LINE ไม่มีใครรู้ ขอไปก็กรอกไม่ได้
            if (! $user->password_is_random) {
                $methods[] = self::PASSWORD;
            }
            $methods[] = self::EMAIL;
        }

        if ($user->line_user_id && $this->line->isConfigured() && ! $this->lineJustLinked($user)) {
            $methods[] = self::LINE;
        }

        return $methods;
    }

    /**
     * เวลาที่ PIN ซึ่งเพิ่งตั้งจะใช้ได้เองโดยไม่ต้องยืนยัน (null = ไม่ได้รออยู่)
     */
    public function webPinUsableText(User $user): ?string
    {
        $wallet = $this->wallet($user);
        $usableAt = $wallet?->hasPIN() ? $this->webPin->webPinUsableAt($wallet) : null;

        return $usableAt ? PosCurrentStaffService::webPinTimeText($usableAt) : null;
    }

    /**
     * ตรวจหลักฐานที่กรอก (PIN / รหัสผ่าน / รหัสอีเมล) — ห้ามเรียกใน DB transaction (ตัวนับ PIN ผิดจะถูก rollback)
     *
     * @return string|null ข้อความผิดพลาด · null = ผ่าน
     */
    public function check(User $user, string $purpose, string $method, #[\SensitiveParameter] string $secret): ?string
    {
        if ($method === self::LINE || ! in_array($method, $this->methods($user, $purpose), true)) {
            return 'บัญชีนี้ใช้วิธียืนยันนี้ไม่ได้ กรุณาเลือกวิธีอื่น';
        }

        if ($secret === '') {
            return 'กรุณากรอกข้อมูลเพื่อยืนยันตัว';
        }

        if ($method === self::PIN) {
            return $this->wallets->pinError($this->wallet($user), $secret, 'Invalid PIN attempt (owner confirm)');
        }

        $limiter = 'owner-confirm:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiter, self::MAX_FAILURES)) {
            return 'ยืนยันผิดหลายครั้งเกินไป กรุณารอ '.(int) ceil(RateLimiter::availableIn($limiter) / 60).' นาทีแล้วลองใหม่';
        }

        $error = $method === self::PASSWORD
            ? (Hash::check($secret, (string) $user->getAuthPassword()) ? null : 'รหัสผ่านไม่ถูกต้อง')
            : $this->emailCodeError($user, $purpose, $secret);

        $error === null
            ? RateLimiter::clear($limiter)
            : RateLimiter::hit($limiter, self::FAILURE_DECAY_SECONDS);

        return $error;
    }

    /**
     * ส่งรหัส 6 หลักไปอีเมลเดิมของบัญชี
     *
     * @return array{success: bool, message: string}
     */
    public function sendEmailCode(User $user, string $purpose): array
    {
        if (! in_array(self::EMAIL, $this->methods($user, $purpose), true)) {
            return ['success' => false, 'message' => 'บัญชีนี้ใช้วิธียืนยันนี้ไม่ได้ กรุณาเลือกวิธีอื่น'];
        }

        $result = $this->otp->sendOtp((string) $user->email, $this->emailPurpose($user, $purpose), [
            'รายการ: '.$this->label($purpose).' ของบัญชี '.$user->name,
            'ถ้าคุณไม่ได้ทำรายการนี้ อย่าบอกรหัสกับใคร และเปลี่ยนรหัสผ่านทันที',
        ]);

        return [
            'success' => (bool) ($result['success'] ?? false),
            'message' => ($result['success'] ?? false)
                ? 'ส่งรหัสไปที่ '.AccountEmail::mask((string) $user->email).' แล้ว ใช้ได้ 10 นาที'
                : (string) ($result['message'] ?? 'ส่งรหัสไม่สำเร็จ กรุณาลองใหม่'),
        ];
    }

    /** ชื่อรายการที่กำลังยืนยัน (ใช้ในอีเมลและหน้าจอ) */
    public function label(string $purpose): string
    {
        return match ($purpose) {
            self::WALLET_PIN => 'ใช้ PIN ที่เพิ่งตั้งทันที',
            self::APP_LOGIN => 'ให้แอปเข้าสู่ระบบบัญชีนี้',
            self::ADMIN_PAIR => 'จับคู่แอปแอดมินกับบัญชีนี้',
            self::EMAIL_ADD => 'เพิ่มอีเมลของบัญชี',
            self::PASSWORD_SET => 'ตั้งรหัสผ่านของบัญชี',
            self::TWO_FACTOR => 'เปิดความปลอดภัย 2 ชั้น (2FA)',
            self::LINE_UNLINK => 'ยกเลิกการเชื่อมต่อ LINE',
            self::LINE_LINK => 'เชื่อมต่อหรือเปลี่ยนบัญชี LINE',
        };
    }

    // ── ล็อกอิน LINE ที่ผูกไว้ใหม่ ──────────────────────────────

    /**
     * ลิงก์ไปหน้าล็อกอิน LINE ที่บังคับใส่รหัสหรือสแกน QR ใหม่ (null = บัญชีนี้ใช้วิธีนี้ไม่ได้)
     */
    public function lineLoginUrl(User $user, string $purpose): ?string
    {
        if (! in_array(self::LINE, $this->methods($user, $purpose), true)) {
            return null;
        }

        $pending = [
            'state' => Str::random(40),
            'nonce' => Str::random(40),
            'purpose' => $purpose,
            'user_id' => $user->id,
            'started_at' => now()->getTimestamp(),
        ];
        Session::put(self::LINE_SESSION, $pending);

        return $this->line->getAuthorizationUrl($pending['state'], null, [
            'prompt' => 'login',
            'nonce' => $pending['nonce'],
            'max_age' => self::LINE_RETURN_MINUTES * 60, // ให้ ID token มี auth_time
        ]);
    }

    /** callback นี้เป็นของการยืนยันตัวที่เริ่มจากที่นี่ไหม (LINE มี callback เดียวใช้ร่วมกับการล็อกอิน) */
    public function isLineReturn(string $state): bool
    {
        $expected = (string) Session::get(self::LINE_SESSION.'.state', '');

        return $expected !== '' && hash_equals($expected, $state);
    }

    /**
     * ตรวจผลที่ LINE ส่งกลับ (ใช้ได้ครั้งเดียว)
     *
     * เบราว์เซอร์แก้ลิงก์ก่อนส่งไป LINE ได้ (เช่น ตัด prompt=login ออก) จึงเชื่อเฉพาะสิ่งที่อยู่ใน ID token
     *
     * @return array{purpose: string, error: string|null}
     */
    public function finishLineLogin(User $user, Request $request): array
    {
        $pending = (array) Session::pull(self::LINE_SESSION, []);
        $purpose = (string) ($pending['purpose'] ?? self::LINE_LINK);
        $fail = fn (string $error) => ['purpose' => $purpose, 'error' => $error];

        $startedAt = (int) ($pending['started_at'] ?? 0);
        if ((int) ($pending['user_id'] ?? 0) !== (int) $user->id
            || $startedAt < now()->subMinutes(self::LINE_RETURN_MINUTES)->getTimestamp()) {
            return $fail('หมดเวลายืนยันผ่าน LINE กรุณาลองใหม่');
        }

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return $fail('ยกเลิกการยืนยันผ่าน LINE แล้ว');
        }

        try {
            $token = $this->line->getAccessToken($code);
            $claims = $this->line->verifyIdToken((string) ($token['id_token'] ?? ''), (string) $pending['nonce']);
        } catch (\Throwable $e) {
            Log::warning('Owner confirm via LINE failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            $claims = null;
        }

        if (! $claims) {
            return $fail('ยืนยันผ่าน LINE ไม่สำเร็จ กรุณาลองใหม่ หรือเลือกวิธีอื่น');
        }

        if (! $user->line_user_id || ! hash_equals((string) $user->line_user_id, (string) ($claims['sub'] ?? ''))) {
            return $fail('บัญชี LINE นี้ไม่ใช่บัญชีที่ผูกไว้ กรุณาล็อกอินด้วย LINE ที่ผูกกับบัญชีนี้');
        }

        $amr = array_map('strval', (array) ($claims['amr'] ?? []));
        $freshLogin = (int) ($claims['auth_time'] ?? 0) >= $startedAt - 30 // เผื่อนาฬิกาเครื่องต่างกันเล็กน้อย
            && array_intersect($amr, self::STRONG_LINE_METHODS) !== []
            && array_intersect($amr, [self::LINE_APP_LOGIN, self::LINE_BROWSER_SESSION]) === [];

        if (! $freshLogin) {
            Log::warning('Owner confirm via LINE: not a fresh login', ['user_id' => $user->id, 'amr' => $amr, 'has_auth_time' => isset($claims['auth_time'])]);

            return $fail('ต้องล็อกอิน LINE ใหม่ด้วยอีเมลและรหัสผ่าน LINE หรือสแกน QR ด้วยมือถือที่ใช้ LINE นี้');
        }

        return ['purpose' => $purpose, 'error' => null];
    }

    // ── ผลยืนยันที่รอใช้ (ใช้ได้ครั้งเดียว) ──────────────────────

    public function grant(User $user, string $purpose): void
    {
        Session::put('owner_confirm.grant.'.$purpose, [
            'user_id' => $user->id,
            'until' => now()->addMinutes(in_array($purpose, [self::EMAIL_ADD, self::PASSWORD_SET, self::TWO_FACTOR], true) ? self::LONG_GRANT_MINUTES : self::GRANT_MINUTES)->getTimestamp(),
        ]);
    }

    /**
     * ยืนยันครั้งเดียวใช้ได้ทั้งเพิ่มอีเมลและตั้งรหัสผ่าน (อยู่หน้าเดียวกัน และต้องใช้คู่กันตอนเข้าสู่ระบบ)
     */
    public function grantLoginSetup(User $user): void
    {
        foreach ([self::EMAIL_ADD, self::PASSWORD_SET] as $purpose) {
            if ($this->needed($user, $purpose)) {
                $this->grant($user, $purpose);
            }
        }
    }

    public function takeGrant(User $user, string $purpose): bool
    {
        $granted = $this->hasGrant($user, $purpose);
        Session::forget('owner_confirm.grant.'.$purpose);

        return $granted;
    }

    /** ยืนยันไว้แล้วและยังไม่ได้ใช้ (ดูเฉยๆ ไม่ใช้สิทธิ์) */
    public function hasGrant(User $user, string $purpose): bool
    {
        $grant = (array) Session::get('owner_confirm.grant.'.$purpose, []);

        return (int) ($grant['user_id'] ?? 0) === (int) $user->id
            && (int) ($grant['until'] ?? 0) >= now()->getTimestamp();
    }

    // ── ภายใน ───────────────────────────────────────────────

    private function emailCodeError(User $user, string $purpose, string $code): ?string
    {
        $result = $this->otp->verifyOtp((string) $user->email, (string) preg_replace('/\D/', '', $code), $this->emailPurpose($user, $purpose));

        return match (true) {
            (bool) ($result['valid'] ?? false) => null,
            ($result['reason'] ?? null) === 'purpose_mismatch' => 'รหัสนี้ขอไว้สำหรับรายการอื่น กรุณาส่งรหัสใหม่',
            default => (string) ($result['message'] ?? 'รหัสไม่ถูกต้อง'),
        };
    }

    private function emailPurpose(User $user, string $purpose): string
    {
        return "owner_confirm:{$user->id}:{$purpose}";
    }

    private function webPinWaiting(User $user): bool
    {
        return $this->webPinUsableText($user) !== null;
    }

    /**
     * LINE ที่เพิ่งผูกจากบัญชีที่ล็อกอินอยู่ ยังไม่พิสูจน์ว่าเป็นของเจ้าของ
     * ดูจากประวัติ เพราะ line_linked_at ถูกเขียนใหม่ทุกครั้งที่ล็อกอิน · สมัครผ่าน LINE ไม่นับเป็นเพิ่งผูก
     */
    private function lineJustLinked(User $user): bool
    {
        return LineLoginLog::where('user_id', $user->id)
            ->where('action', 'link')
            ->where('created_at', '>', now()->subHours(self::RECENT_HOURS))
            ->exists();
    }

    private function wallet(User $user): ?Wallet
    {
        return Wallet::personal()->where('user_id', $user->id)->first();
    }

    private function isRecent(?\DateTimeInterface $at): bool
    {
        return $at !== null && $at > now()->subHours(self::RECENT_HOURS);
    }
}
