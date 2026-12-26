<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Auth\LineAccountLink;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\Security\AccountSecurityNotice;
use App\Services\Security\OwnerConfirmationService;
use App\Services\WalletService;
use App\Support\AccountEmail;
use App\Support\LocalRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 🔒 หน้ายืนยันตัวเจ้าของบัญชี ก่อนใช้ PIN ที่เพิ่งตั้ง เปลี่ยน LINE ที่ใช้เข้าสู่ระบบ ให้แอปเข้าบัญชี จับคู่แอปแอดมิน เพิ่มอีเมลแรก ตั้งรหัสผ่านแรก หรือเปิด 2FA ครั้งแรก
 *
 * @see OwnerConfirmationService กติกาว่าเมื่อไรต้องยืนยัน และใช้หลักฐานอะไรได้
 */
class OwnerConfirmationController extends Controller
{
    private const BACK_SESSION = 'owner_confirm.back.';

    public function __construct(private readonly OwnerConfirmationService $confirm) {}

    /**
     * GET /account/confirm/{purpose}
     */
    public function show(Request $request, string $purpose): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($back = LocalRedirect::sanitize($request->query('back'))) {
            $request->session()->put(self::BACK_SESSION.$purpose, $back);
        }

        if (! $this->confirm->needed($user, $purpose)) {
            return $purpose === OwnerConfirmationService::LINE_LINK
                ? redirect()->route('line.link')
                : redirect($this->back($request, $purpose));
        }

        $methods = $this->confirm->methods($user, $purpose);

        return view('user.owner-confirm', [
            'purpose' => $purpose,
            'label' => $this->confirm->label($purpose),
            'methods' => $methods,
            'method' => in_array(session('confirm_method'), $methods, true) ? session('confirm_method') : ($methods[0] ?? null),
            'emailMasked' => AccountEmail::mask((string) $user->email),
            'pinUsableAt' => $this->confirm->webPinUsableText($user),
            'backUrl' => $this->back($request, $purpose, false),
        ]);
    }

    /**
     * POST /account/confirm/{purpose} — ตรวจ PIN / รหัสผ่าน / รหัสอีเมล
     */
    public function confirm(Request $request, string $purpose): RedirectResponse
    {
        $method = (string) $request->input('method');
        // ใช้ชื่อช่องที่ระบบไม่เก็บกลับเข้าเซสชันอยู่แล้ว (dontFlash) แยกตามวิธี
        $secret = $request->input(match ($method) {
            OwnerConfirmationService::PASSWORD => 'password',
            OwnerConfirmationService::EMAIL => 'email_code',
            default => 'pin',
        });

        $error = $this->confirm->check($request->user(), $purpose, $method, is_string($secret) ? mb_substr($secret, 0, 255) : '');

        return $error
            ? $this->toForm($purpose, $method)->withErrors(['confirm' => $error])
            : $this->complete($request, $purpose);
    }

    /**
     * POST /account/confirm/{purpose}/code — ส่งรหัสไปอีเมลเดิมของบัญชี
     */
    public function sendCode(Request $request, string $purpose): RedirectResponse
    {
        $result = $this->confirm->sendEmailCode($request->user(), $purpose);
        $form = $this->toForm($purpose, OwnerConfirmationService::EMAIL);

        return $result['success']
            ? $form->with('confirm_code_sent', $result['message'])
            : $form->withErrors(['confirm' => $result['message']]);
    }

    /**
     * POST /account/confirm/{purpose}/line — ไปล็อกอิน LINE ที่ผูกไว้ใหม่
     */
    public function line(Request $request, string $purpose): RedirectResponse
    {
        $url = $this->confirm->lineLoginUrl($request->user(), $purpose);

        return $url
            ? redirect()->away($url)
            : $this->toForm($purpose, OwnerConfirmationService::LINE)->withErrors(['confirm' => 'บัญชีนี้ยืนยันผ่าน LINE ไม่ได้ กรุณาเลือกวิธีอื่น']);
    }

    /**
     * LINE ส่งกลับมาที่ callback เดียวกับการล็อกอิน แล้ว LineLoginController::callback ส่งต่อมาที่นี่
     */
    public function lineReturn(Request $request): RedirectResponse
    {
        $result = $this->confirm->finishLineLogin($request->user(), $request);

        return $result['error']
            ? $this->toForm($result['purpose'], OwnerConfirmationService::LINE)->withErrors(['confirm' => $result['error']])
            : $this->complete($request, $result['purpose']);
    }

    /**
     * ยืนยันผ่านแล้ว ทำรายการที่ขอไว้ต่อให้เลย
     */
    private function complete(Request $request, string $purpose): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($purpose === OwnerConfirmationService::LINE_LINK) {
            $this->confirm->grant($user, $purpose);

            return redirect()->route('line.link');
        }

        $back = redirect($this->back($request, $purpose));

        // APP_LOGIN: กลับไปหน้าอนุญาตของแอป ให้เจ้าของเห็นชื่อเครื่องแล้วกดอนุญาตเอง
        // ADMIN_PAIR: กลับไปหน้าจับคู่แอปแอดมิน ซึ่งออก QR ให้ทันที
        if (in_array($purpose, [OwnerConfirmationService::APP_LOGIN, OwnerConfirmationService::ADMIN_PAIR], true)) {
            $this->confirm->grant($user, $purpose);

            return $back;
        }

        if (in_array($purpose, [OwnerConfirmationService::EMAIL_ADD, OwnerConfirmationService::PASSWORD_SET, OwnerConfirmationService::TWO_FACTOR], true)) {
            $purpose === OwnerConfirmationService::TWO_FACTOR
                ? $this->confirm->grant($user, $purpose)
                : $this->confirm->grantLoginSetup($user);

            $next = match ($purpose) {
                OwnerConfirmationService::EMAIL_ADD => 'ใส่อีเมลใหม่ได้เลย',
                OwnerConfirmationService::PASSWORD_SET => 'ตั้งรหัสผ่านได้เลย',
                OwnerConfirmationService::TWO_FACTOR => 'ตั้งค่า 2FA ต่อได้เลย',
            };

            return $back->with('success', "ยืนยันตัวแล้ว {$next} ภายใน ".OwnerConfirmationService::LONG_GRANT_MINUTES.' นาที');
        }

        // อีกแท็บทำไปแล้ว หรือครบเวลารอพอดี
        if (! $this->confirm->needed($user, $purpose)) {
            return $back;
        }

        if ($purpose === OwnerConfirmationService::LINE_UNLINK) {
            $link = app(LineAccountLink::class);
            if ($blocked = $link->unlinkBlocked($user)) {
                return $back->with('error', $blocked);
            }
            $link->unlink($user);

            return $back->with('success', 'ยกเลิกการเชื่อมต่อบัญชี LINE เรียบร้อยแล้ว');
        }

        app(PosCurrentStaffService::class)->confirmWebPin(app(WalletService::class)->getOrCreateWallet($user));
        app(AccountSecurityNotice::class)->send($user, 'PIN กระเป๋าเงินใช้ได้แล้ว', 'มีการยืนยันตัวเจ้าของ ให้ใช้ PIN ที่เพิ่งตั้งโอนเงินได้ทันที');

        return $back->with('success', 'ยืนยันตัวแล้ว ใช้ PIN กระเป๋าเงินได้ทันที');
    }

    private function toForm(string $purpose, string $method): RedirectResponse
    {
        return redirect()->route('account.confirm', $purpose)->with('confirm_method', $method);
    }

    /** หน้าที่จะกลับไปหลังยืนยัน */
    private function back(Request $request, string $purpose, bool $forget = true): string
    {
        $back = $forget
            ? $request->session()->pull(self::BACK_SESSION.$purpose)
            : $request->session()->get(self::BACK_SESSION.$purpose);

        return is_string($back) ? $back : route(match ($purpose) {
            OwnerConfirmationService::WALLET_PIN => 'user.wallet.transfer',
            OwnerConfirmationService::ADMIN_PAIR => 'admin.mobile-pair.index',
            OwnerConfirmationService::TWO_FACTOR => 'user.two-factor.setup',
            default => 'user.profile',
        });
    }
}
