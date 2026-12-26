<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LineLoginLog;
use App\Models\LineOaSetting;
use App\Models\User;
use App\Services\Security\OwnerConfirmationService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Mobile LINE Auth Controller
 *
 * จัดการ LINE Login สำหรับ Mobile App แบบ Native
 * ใช้ LINE SDK ใน Mobile App โดยตรง ไม่ต้องเปิด Web Browser
 *
 * Flow:
 * 1. แอพเรียก GET /config เพื่อดึง Channel ID
 * 2. แอพใช้ LINE SDK login และได้ access_token
 * 3. แอพส่ง access_token มาที่ POST /verify
 * 4. Server ตรวจสอบ token กับ LINE API และ issue app token
 */
class MobileLineAuthController extends Controller
{
    /**
     * ดึง LINE Login configuration สำหรับ Mobile App
     */
    public function config(): JsonResponse
    {
        try {
            $settings = LineOaSetting::getActive();

            if (! $settings || ! $settings->isMobileLineLoginConfigured()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mobile LINE Login ยังไม่ถูกตั้งค่า',
                    'data' => null,
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'ดึงข้อมูล LINE config สำเร็จ',
                'data' => [
                    'channel_id' => $settings->mobile_login_channel_id,
                    // ไม่ส่ง secret - LINE SDK ไม่ต้องการ
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile LINE config error', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการดึงข้อมูล',
            ], 500);
        }
    }

    /**
     * ตรวจสอบ LINE Access Token จาก Mobile App และ issue app token
     */
    public function verify(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'access_token' => 'required|string',
            'id_token' => 'nullable|string',
            'device_id' => 'required|string',
            'device_name' => 'nullable|string|max:255',
            'referral_code' => 'nullable|string|max:50',
            // 🧭 (2026-12-17) ผู้บริโภค | นักธุรกิจ — แอปรุ่นเก่าไม่ส่งมา = ผู้บริโภค
            'member_type' => 'nullable|in:consumer,business',
        ], [
            'member_type.in' => 'กรุณาเลือกประเภทสมาชิก: ผู้บริโภค หรือ นักธุรกิจ',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $settings = LineOaSetting::getActive();

            if (! $settings || ! $settings->isMobileLineLoginConfigured()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mobile LINE Login ยังไม่ถูกตั้งค่า',
                ], 400);
            }

            // ตรวจสอบ access_token กับ LINE API
            $lineProfile = $this->verifyLineAccessToken($request->access_token, (string) $settings->mobile_login_channel_id);

            if (! $lineProfile) {
                return response()->json([
                    'success' => false,
                    'message' => 'LINE Access Token ไม่ถูกต้องหรือหมดอายุ',
                ], 401);
            }

            $lineUserId = $lineProfile['userId'];
            $displayName = $lineProfile['displayName'] ?? 'LINE User';
            $pictureUrl = $lineProfile['pictureUrl'] ?? null;

            // ค้นหา user ที่มี LINE ID นี้
            $user = User::where('line_user_id', $lineUserId)->first();

            if ($user && app(TwoFactorService::class)->neededAtLogin($user)) {
                return TwoFactorService::appSignInRefused();
            }

            if ($user) {
                // มี user อยู่แล้ว - login
                return $this->loginExistingUser($user, $request, $displayName, $pictureUrl);
            }

            // ไม่มี user - สร้างใหม่
            return $this->registerNewUser($lineUserId, $displayName, $pictureUrl, $request);

        } catch (\Exception $e) {
            Log::error('Mobile LINE verify error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                // 🔒 ไม่ส่งข้อความ exception กลับไปหาแอป (อาจมีรายละเอียดภายในระบบ) — ดูรายละเอียดใน log แทน
                'message' => 'เกิดข้อผิดพลาดในการตรวจสอบ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }
    }

    /**
     * ตรวจสอบ LINE Access Token กับ LINE API
     *
     * 🔒 (2026-12-16) ต้องเช็คก่อนว่า token นี้ออกให้ channel ของเราจริง
     *    เดิมเรียกแค่ /v2/profile ซึ่งตอบได้กับ token ของ "ทุก" LINE channel
     *    → ใครมี access token ของเหยื่อจากแอป/เว็บอื่นที่ใช้ LINE Login
     *      ก็เอามายิง /auth/line-native/verify แล้วได้ Bearer token ของบัญชีเหยื่อ (ยึดบัญชี)
     *    ตอนนี้: เรียก /oauth2/v2.1/verify ก่อน → client_id ต้องตรง mobile_login_channel_id
     *    และ token ต้องยังไม่หมดอายุ จึงค่อยดึง profile
     *
     * @param  string  $accessToken  access token ที่แอปได้จาก LINE SDK
     * @param  string  $channelId  Channel ID ของ Mobile LINE Login ที่ตั้งค่าไว้
     * @return array|null ข้อมูล profile (userId, displayName, pictureUrl) หรือ null ถ้าไม่ผ่าน
     */
    protected function verifyLineAccessToken(string $accessToken, string $channelId): ?array
    {
        try {
            // ไม่มี channel id ให้เทียบ = เทียบไม่ได้ → ไม่ยอมรับ token (fail closed)
            if (trim($channelId) === '') {
                Log::warning('Mobile LINE verify: ยังไม่ได้ตั้ง mobile_login_channel_id');

                return null;
            }

            // ขั้นที่ 1: ถาม LINE ว่า token นี้ออกให้ channel ไหน และยังใช้ได้อยู่ไหม
            $verify = Http::timeout(10)->get('https://api.line.me/oauth2/v2.1/verify', [
                'access_token' => $accessToken,
            ]);

            if (! $verify->successful()) {
                Log::warning('LINE token verify failed', [
                    'status' => $verify->status(),
                ]);

                return null;
            }

            $tokenClientId = (string) ($verify->json('client_id') ?? '');
            $expiresIn = (int) ($verify->json('expires_in') ?? 0);

            if (! hash_equals(trim($channelId), $tokenClientId)) {
                // token ของ channel อื่น — ห้ามใช้ล็อกอินเด็ดขาด
                Log::warning('LINE token ออกให้ channel อื่น — ปฏิเสธ', [
                    'token_client_id' => $tokenClientId,
                ]);

                return null;
            }

            if ($expiresIn <= 0) {
                Log::warning('LINE token หมดอายุแล้ว');

                return null;
            }

            // ขั้นที่ 2: token เป็นของเราแน่แล้ว → ดึงข้อมูล profile
            $response = Http::timeout(10)->withToken($accessToken)
                ->get('https://api.line.me/v2/profile');

            if ($response->successful() && ! empty($response->json('userId'))) {
                return $response->json();
            }

            Log::warning('LINE profile API failed', [
                'status' => $response->status(),
            ]);

            return null;

        } catch (\Exception $e) {
            Log::error('LINE API error', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Login user ที่มีอยู่แล้ว
     */
    protected function loginExistingUser(User $user, Request $request, string $displayName, ?string $pictureUrl): JsonResponse
    {
        // อัพเดทข้อมูล LINE
        $user->update([
            'line_display_name' => $displayName,
            'line_picture_url' => $pictureUrl,
            'line_linked_at' => now(),
            'line_verified' => true,
        ]);

        // สร้าง API token
        $deviceName = $request->device_name ?? 'Mobile App';
        $proven = app(OwnerConfirmationService::class)->provesOwner($user, OwnerConfirmationService::LINE);
        $token = $user->createToken($deviceName, OwnerConfirmationService::tokenAbilities($proven))->plainTextToken;

        // Log action
        LineLoginLog::logAction($user->line_user_id, 'mobile_login', $user->id, [
            'display_name' => $displayName,
            'device_id' => $request->device_id,
            'device_name' => $deviceName,
        ]);

        Log::info('Mobile LINE login successful', [
            'user_id' => $user->id,
            'device_id' => $request->device_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'เข้าสู่ระบบสำเร็จ',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'profile_picture' => $user->profile_picture ?? $user->line_picture_url,
                    'member_code' => $user->mlmMember?->member_code,
                ],
                'access_token' => $token,
                'token_type' => 'Bearer',
                'is_new_user' => false,
            ],
        ]);
    }

    /**
     * สร้าง user ใหม่จาก LINE Login
     */
    protected function registerNewUser(string $lineUserId, string $displayName, ?string $pictureUrl, Request $request): JsonResponse
    {
        // สร้าง email แบบ unique
        $email = 'line_'.Str::random(10).'@line.local';

        // สร้าง user
        $user = User::create([
            'name' => $displayName,
            'email' => $email,
            'password' => Hash::make(Str::random(32)),
            'role' => 'user',
            'line_user_id' => $lineUserId,
            'line_display_name' => $displayName,
            'line_picture_url' => $pictureUrl,
            'line_linked_at' => now(),
            'line_verified' => true,
            'profile_picture' => $pictureUrl,
            // Default theme settings
            'menu_theme_preference' => 'arrow-x',
            'arrow_x_mode' => 'classic',
        ]);

        // ตั้งค่า role หลัง create
        $user->role = 'user';
        $user->save();

        // สร้าง MLM Member
        $this->createMlmMember($user, $request->referral_code, $request->input('member_type'));

        // สร้าง API token
        $deviceName = $request->device_name ?? 'Mobile App';
        $token = $user->createToken($deviceName, ['*'])->plainTextToken;

        // Log action
        LineLoginLog::logAction($lineUserId, 'mobile_register', $user->id, [
            'display_name' => $displayName,
            'device_id' => $request->device_id,
            'referral_code' => $request->referral_code,
        ]);

        Log::info('Mobile LINE registration successful', [
            'user_id' => $user->id,
            'device_id' => $request->device_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'สมัครสมาชิกสำเร็จ',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'profile_picture' => $user->profile_picture,
                    'member_code' => $user->mlmMember?->member_code,
                ],
                'access_token' => $token,
                'token_type' => 'Bearer',
                'is_new_user' => true,
            ],
        ]);
    }

    /**
     * สร้าง MLM Member สำหรับ user ใหม่
     *
     * 🐛 Fix 2026-12-16: ใช้แกนเดียวกับแอป/Google/Facebook (ReferralShareService)
     * เดิม path นี้หา sponsor เอง ไม่ใช้กติกาล้นผัง ไม่มีผู้แนะนำสำรองเป็น Super Admin (ได้รากไม่มีสายบน)
     * และไม่ล็อกกันกดซ้ำ — ตอนนี้: รหัส (member_code หรือรหัสเก่า) → ผู้แนะนำตั้งต้นตัวเดียวกับทุกช่องทาง
     */
    protected function createMlmMember(User $user, ?string $referralCode, ?string $memberType = null): void
    {
        $referralShare = app(\App\Services\ReferralShareService::class);
        $sponsor = $referralShare->sponsorFromCode($referralCode);

        // 🐛 Fix 2026-12-16: จดผู้ชวนไว้ที่ users.sponsor_id ก่อนต่อสาย แบบเดียวกับสมัครด้วยอีเมลในแอป
        // (MobileApiController::register) — ถ้าต่อสายรอบนี้ไม่สำเร็จ หน้า "ชวนเพื่อน" จะต่อสายใต้คนที่ชวนจริง
        // ไม่ใช่ผู้แนะนำตั้งต้น
        if ($sponsor && $sponsor->user_id && ! $user->sponsor_id && (int) $sponsor->user_id !== (int) $user->id) {
            $user->forceFill(['sponsor_id' => $sponsor->user_id])->save();
        }

        $member = $referralShare->enroll($user, $sponsor);
        // เลือกนักธุรกิจ → ต่อเข้าผังผู้บริหารใต้ผู้แนะนำจริง (ล้มไม่กระทบการสมัคร)
        $member = app(\App\Services\ManagementTreeService::class)->applySignupChoice($member, $memberType);

        if (! $member) {
            Log::error('Mobile LINE: สร้าง MLM member ไม่สำเร็จ', [
                'user_id' => $user->id,
                'referral_code' => $referralCode,
                'sponsor_id' => $sponsor?->id,
            ]);
        }
    }
}
