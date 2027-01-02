<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Auth\LineLoginController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\NotReservedEmailDomain;
use App\Services\ImageUploadService;
use App\Services\Kyc\KycDocumentStorage;
use App\Services\Kyc\KycImageConverter;
use App\Services\Kyc\KycImageTooLargeException;
use App\Services\ReferralShareService;
use App\Services\Security\AccountPassword;
use App\Services\Security\OwnerConfirmationService;
use App\Support\BoardVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * MobileApiController
 *
 * API endpoints สำหรับ Mobile App
 * รองรับ: Register, Profile, Products, Cart, Orders
 */
class MobileApiController extends Controller
{
    // =====================================================
    // Authentication
    // =====================================================

    /**
     * ข้อความรหัสชวนเพื่อนที่ใช้ไม่ได้ — ฟอร์มสมัครกับ checkReferralCode ใช้ชุดเดียวกัน
     */
    private const REFERRAL_CODE_MESSAGES = [
        'blocked' => 'รหัสแนะนำนี้ใช้สมัครไม่ได้แล้ว ใช้รหัสอื่นหรือเว้นว่างไว้นะ',
        'not_found' => 'ไม่พบรหัสแนะนำนี้ ตรวจสอบอีกครั้งนะ',
    ];

    /**
     * สมัครสมาชิกใหม่
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users', new NotReservedEmailDomain],
            'password' => 'required|string|min:8|confirmed',
            'phone' => 'nullable|string|max:20',
            // รับทั้ง member_code (รหัสที่หน้า "ชวนเพื่อน" แชร์) และ users.referral_code รหัสเก่า
            'referral_code' => ['nullable', 'string', 'max:50', function ($attribute, $value, $fail) {
                $status = app(ReferralShareService::class)->typedCodeStatus($value);
                if ($status !== 'ok') {
                    $fail(self::REFERRAL_CODE_MESSAGES[$status]);
                }
            }],
            // 🧭 (2026-12-17) ผู้บริโภค | นักธุรกิจ — แอปรุ่นเก่าไม่ส่งมา = ผู้บริโภค
            'member_type' => 'nullable|in:consumer,business',
        ], [
            'member_type.in' => 'กรุณาเลือกประเภทสมาชิก: ผู้บริโภค หรือ นักธุรกิจ',
            'name.required' => 'กรุณากรอกชื่อ',
            'email.required' => 'กรุณากรอกอีเมล',
            'email.unique' => 'อีเมลนี้ถูกใช้งานแล้ว',
            'password.required' => 'กรุณากรอกรหัสผ่าน',
            'password.min' => 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร',
            'password.confirmed' => 'รหัสผ่านไม่ตรงกัน',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            // หา sponsor จาก referral code — รับทั้ง member_code (รหัสที่หน้า "ชวนเพื่อน" แชร์) และรหัสเก่า
            $sponsorId = null;
            $sponsorMember = null;
            if ($request->referral_code) {
                $sponsorMember = app(ReferralShareService::class)->sponsorFromCode($request->referral_code);
                // รหัสของสมาชิกที่ถูกระงับไม่ถูกจดเป็นผู้ชวน (2026-12-16)
                $sponsorId = app(ReferralShareService::class)->sponsorUserIdFromCode($request->referral_code);
            }

            // สร้าง referral code ใหม่
            $referralCode = $this->generateReferralCode();

            // สร้าง user
            // หมายเหตุ: ไม่ต้องใส่ role เพราะ database default เป็น 'user' อยู่แล้ว
            // และ role อยู่ใน $guarded เพื่อป้องกัน privilege escalation
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'phone' => $request->phone,
                'referral_code' => $referralCode,
                'sponsor_id' => $sponsorId,
            ]);

            // สร้าง token
            $token = $user->createToken('mobile-app')->plainTextToken;

            DB::commit();

            // ต่อสายงานให้เลย (เหมือนสมัครผ่าน LINE ในแอป) — มีรหัสแนะนำของตัวเองไปชวนเพื่อนได้ทันที
            // ล้มก็ไม่กระทบการสมัคร หน้า "ชวนเพื่อน" จะต่อสายให้อีกรอบ
            $member = app(ReferralShareService::class)->enroll($user, $sponsorMember);
            // เลือกนักธุรกิจ → ต่อเข้าผังผู้บริหารใต้ผู้แนะนำจริง (ล้มไม่กระทบการสมัคร อัปเกรดเองทีหลังได้)
            app(\App\Services\ManagementTreeService::class)->applySignupChoice($member, $request->input('member_type'));

            return response()->json([
                'success' => true,
                'message' => 'สมัครสมาชิกสำเร็จ',
                'data' => [
                    'token' => $token,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                        'referralCode' => app(ReferralShareService::class)->codeFor($user),
                        'avatar' => $user->avatar,
                        'permissions' => [],
                        'createdAt' => $user->created_at->toISOString(),
                    ],
                ],
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();

            // Log error สำหรับ debugging
            \Log::error('Mobile Register Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'email' => $request->email,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการสมัครสมาชิก',
                // แสดง error detail เฉพาะใน debug mode
                'debug' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * สร้าง referral code ใหม่
     */
    private function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (User::where('referral_code', $code)->exists());

        return $code;
    }

    // =====================================================
    // Profile
    // =====================================================

    /**
     * ดึงข้อมูลโปรไฟล์
     */
    public function getProfile(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'address' => $user->address,
                'bio' => $user->bio,
                'bank_name' => $user->bank_name,
                'bank_account' => $user->bank_account,
                'bank_account_name' => $user->bank_account_name,
                'role' => $user->role,
                'referralCode' => $code = app(ReferralShareService::class)->codeFor($user),
                'referralLink' => app(ReferralShareService::class)->linkFor($code),
                'wallet_address' => $user->wallet?->wallet_address ?? null,
                'createdAt' => $user->created_at->toISOString(),
                // 🪪 (2026-10-04) ป้ายทอง "ยืนยันตัวตนแล้ว" + สถานะ KYC แบบที่แอปใช้ (none|pending|approved|rejected)
                'verified' => $user->isKycVerified(),
                'kyc_status' => $user->isKycVerified() ? 'approved' : \App\Services\Ekyc\EkycService::publicStatus($user),
                // 🎓 (2026-10-13) ป้าย "ผ่านการอบรม" ต่อบทบาท {seller, rider, buyer} (ยังไม่ผ่าน = null)
                'training_badges' => \App\Services\Classroom\TrainingBadge::allFor($user),
                // 🐝 เห็นปุ่มเข้ารังไทยพร้อมไหม (กติกาเดียวกับเว็บ)
                'hive' => \App\Support\HiveLink::visibleTo($user),
            ],
        ]);
    }

    /**
     * อัพเดทโปรไฟล์
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|nullable|string|max:20',
            'avatar' => 'sometimes|nullable|string',
            'address' => 'sometimes|nullable|string|max:500',
            'bio' => 'sometimes|nullable|string|max:1000',
            'bank_name' => 'sometimes|nullable|string|max:100',
            'bank_account' => 'sometimes|nullable|string|max:50',
            'bank_account_name' => 'sometimes|nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        // รับ fields ที่อนุญาต
        $allowedFields = ['name', 'phone', 'address', 'bio', 'bank_name', 'bank_account', 'bank_account_name'];
        $updateData = $request->only($allowedFields);

        // 🔒 แก้ 2026-12-18: ไม่รับค่า avatar จาก endpoint นี้แล้ว (ยังปล่อยผ่าน validation ไว้ ไม่ให้แอปรุ่นเก่าที่แนบมาด้วยได้ 422)
        //    เดิมเขียนค่าที่ส่งมาลง profile_picture ตรงๆ → สมาชิกตั้งเป็น path ไฟล์อะไรก็ได้ (เช่นรูปสินค้าของร้านอื่น)
        //    แล้วสั่งลบรูปโปรไฟล์/ลบบัญชี เพื่อลบไฟล์นั้นทิ้ง — เปลี่ยนรูปต้องอัปโหลดผ่าน POST /profile/avatar เท่านั้น

        // กรอง null values
        $updateData = array_filter($updateData, function ($value) {
            return $value !== null;
        });

        // 🐛 แก้ 2026-12-18: เบอร์เปลี่ยน → ต้องยืนยันเบอร์ใหม่ (เหมือนหน้าโปรไฟล์บนเว็บ)
        //    เดิมเปลี่ยนเบอร์ผ่านแอปแล้วสถานะ "ยืนยันเบอร์แล้ว" ของเบอร์เก่ายังติดอยู่กับเบอร์ใหม่
        if (array_key_exists('phone', $updateData) && $updateData['phone'] !== $user->phone) {
            $updateData['phone_verified'] = false;
            $updateData['phone_verified_at'] = null;
        }

        $user->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'อัพเดทโปรไฟล์สำเร็จ',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'address' => $user->address,
                'bio' => $user->bio,
                'bank_name' => $user->bank_name,
                'bank_account' => $user->bank_account,
                'bank_account_name' => $user->bank_account_name,
                'role' => $user->role,
                'referralCode' => app(ReferralShareService::class)->codeFor($user),
                // 🪪 (2026-10-04) ป้ายทอง "ยืนยันตัวตนแล้ว" (แอปเก็บโปรไฟล์จากคำตอบนี้ด้วย)
                'verified' => $user->isKycVerified(),
                // 🎓 (2026-10-13) ป้าย "ผ่านการอบรม" ต่อบทบาท (แอปเก็บโปรไฟล์จากคำตอบนี้ — ต้องมีให้ครบเหมือน GET)
                'training_badges' => \App\Services\Classroom\TrainingBadge::allFor($user),
                // 🐝 เห็นปุ่มเข้ารังไทยพร้อมไหม (กติกาเดียวกับเว็บ)
                'hive' => \App\Support\HiveLink::visibleTo($user),
            ],
        ]);
    }

    /**
     * อัพโหลดรูปโปรไฟล์ (Avatar)
     */
    public function uploadAvatar(Request $request, ImageUploadService $imageUploadService): JsonResponse
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif,webp,heic,heif|max:5120', // max 5MB, รองรับ iPhone HEIC/HEIF
        ], [
            'avatar.required' => 'กรุณาเลือกรูปภาพ',
            'avatar.image' => 'ไฟล์ต้องเป็นรูปภาพ',
            'avatar.mimes' => 'รองรับเฉพาะไฟล์ jpeg, png, jpg, gif, webp, heic, heif',
            'avatar.max' => 'ขนาดไฟล์ต้องไม่เกิน 5MB',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // อัพโหลดรูปใหม่ด้วย ImageUploadService
            // จะแปลงเป็น WebP และ resize อัตโนมัติ
            $path = $imageUploadService->uploadImage(
                $request->file('avatar'),
                'avatars',  // directory
                800,        // max width
                800,        // max height
                90          // quality
            );
            // Return: 'avatars/xxx.webp' (RELATIVE PATH)

            // ลบรูปเดิมหลังรูปใหม่ผ่านแล้วเท่านั้น (รูปใหม่ใช้ไม่ได้ รูปเดิมต้องยังอยู่)
            // 🔒 แก้ 2026-12-18: ลบเฉพาะไฟล์ในโฟลเดอร์ avatars/ — ค่าเก่าที่ชี้ไปไฟล์อื่นต้องไม่ถูกลบ
            if ($user->profile_picture) {
                $imageUploadService->deleteAvatar($user->profile_picture);
            }

            // อัพเดทข้อมูลผู้ใช้ - บันทึก PATH (ไม่ใช่ URL!)
            $user->profile_picture = $path;
            $user->save();

            // อวาตาร์ใหม่ต้องเป็นรูปที่คนอื่นเห็น — เลิกใช้รูปถ่ายสดเก่า (ProfilePhotoService::urlFor ใช้รูปถ่ายสดก่อน)
            try {
                app(\App\Services\Media\ProfilePhotoService::class)->forget($user);
            } catch (\Throwable $e) {
                \Log::warning('Avatar upload: cannot clear live photo', ['user_id' => $user->id, 'error' => class_basename($e)]);
            }

            // สร้าง URL สำหรับ response
            $avatarUrl = \Storage::disk('public')->url($path);

            return response()->json([
                'success' => true,
                'message' => 'อัพโหลดรูปโปรไฟล์สำเร็จ',
                'data' => [
                    'avatarUrl' => $avatarUrl,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'avatar' => $user->avatar,
                        'profile_picture_url' => $user->profile_picture_url,
                    ],
                ],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // พิกเซลเกินที่เปิดได้ = ผู้ใช้แก้เองได้ ไม่ใช่ระบบล้ม
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => ['avatar' => [$e->getMessage()]],
            ], 422);
        } catch (\Exception $e) {
            \Log::error('Avatar Upload Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการอัพโหลดรูป: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * ลบรูปโปรไฟล์ (Avatar)
     */
    public function deleteAvatar(ImageUploadService $imageUploadService): JsonResponse
    {
        $user = Auth::user();

        try {
            // ลบรูปถ้ามี (ใช้ ImageUploadService)
            // 🔒 แก้ 2026-12-18: ลบเฉพาะไฟล์ในโฟลเดอร์ avatars/ — ค่าเก่าที่ชี้ไปไฟล์อื่นต้องไม่ถูกลบ
            if ($user->profile_picture) {
                $imageUploadService->deleteAvatar($user->profile_picture);
            }

            // อัพเดทข้อมูลผู้ใช้
            $user->profile_picture = null;
            $user->save();

            return response()->json([
                'success' => true,
                'message' => 'ลบรูปโปรไฟล์สำเร็จ',
            ]);
        } catch (\Exception $e) {
            \Log::error('Avatar Delete Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการลบรูป',
            ], 500);
        }
    }

    /**
     * เปลี่ยนรหัสผ่าน
     */
    public function changePassword(Request $request): JsonResponse
    {
        // 🔑 สมัครผ่าน LINE ไม่เคยรู้รหัสเดิม: ตั้งรหัสผ่านแรกที่เว็บ (มีขั้นยืนยันตัวเจ้าของ)
        if (app(AccountPassword::class)->neverSet(Auth::user())) {
            return response()->json(['success' => false, 'code' => 'PASSWORD_NOT_SET', 'message' => AccountPassword::APP_MESSAGE], 422);
        }

        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'current_password.required' => 'กรุณากรอกรหัสผ่านปัจจุบัน',
            'password.required' => 'กรุณากรอกรหัสผ่านใหม่',
            'password.min' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร',
            'password.confirmed' => 'รหัสผ่านใหม่ไม่ตรงกัน',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();

        // ตรวจสอบรหัสผ่านปัจจุบัน
        if (! Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง',
            ], 400);
        }

        // อัพเดทรหัสผ่าน
        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'เปลี่ยนรหัสผ่านสำเร็จ',
        ]);
    }

    /**
     * ตรวจรหัสชวนเพื่อนก่อนสมัคร (public) — แอปเรียกก่อนพาไปหน้า LINE / Facebook / Google
     *
     * ทางปุ่มเหล่านั้นรหัสที่ใช้ไม่ได้จะถูกข้ามเงียบๆ (ไปใต้ผู้แนะนำตั้งต้น) แอปจึงตรวจก่อน
     * ให้ผู้ใช้แก้รหัสได้ เหมือนฟอร์มสมัครด้วยอีเมล (2026-12-16)
     * ไม่บอกชื่อ/ข้อมูลเจ้าของรหัส — บอกแค่ใช้ได้หรือไม่ (เท่ากับที่ฟอร์มสมัครบอกอยู่แล้ว)
     */
    public function checkReferralCode(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|max:50',
        ], [
            'code.required' => 'กรุณาใส่รหัสชวนเพื่อน',
            'code.max' => 'รหัสชวนเพื่อนยาวเกินไป',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $status = app(ReferralShareService::class)->typedCodeStatus((string) $request->input('code'));

        return response()->json([
            'success' => true,
            'data' => [
                'valid' => $status === 'ok',
                'reason' => $status === 'ok' ? null : $status,
                'message' => $status === 'ok' ? null : self::REFERRAL_CODE_MESSAGES[$status],
            ],
        ]);
    }

    /**
     * ดึง Referral Code
     */
    public function getReferralCode(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'success' => true,
            'data' => [
                'referralCode' => $code = app(ReferralShareService::class)->ensureCodeFor($user),
                'referralLink' => app(ReferralShareService::class)->linkFor($code),
            ],
        ]);
    }

    // =====================================================
    // สินค้า / ตะกร้า / checkout / ร้านค้า / ออเดอร์ฝั่งร้าน
    // 🛒 (2026-09-25) ย้ายไป MobileShopController, SellerOrderApiController และ AddressApiController
    //    (ของเดิมในไฟล์นี้พังทุกเส้น: คอลัมน์ไม่มีจริง, checkout ไม่ครบคอลัมน์ NOT NULL, โค้ดส่วนลดฝังค่า)
    // =====================================================

    // =====================================================
    // Dashboard Charts
    // =====================================================

    /**
     * ดึงข้อมูล charts สำหรับ Dashboard
     */
    public function getDashboardCharts(): JsonResponse
    {
        $user = Auth::user();

        // ข้อมูล 7 วันล่าสุด
        $last7Days = collect(range(6, 0))->map(function ($daysAgo) {
            $date = now()->subDays($daysAgo)->format('Y-m-d');
            $dayName = now()->subDays($daysAgo)->locale('th')->dayName;

            // นับรายได้วันนั้น (ถ้ามี Commission model)
            $earnings = 0; // Commission::where('user_id', $user->id)->whereDate('created_at', $date)->sum('amount');

            return [
                'date' => $date,
                'day' => $dayName,
                'earnings' => $earnings,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'earnings_chart' => $last7Days,
                'summary' => [
                    'total_this_week' => $last7Days->sum('earnings'),
                    'average_per_day' => $last7Days->avg('earnings'),
                ],
            ],
        ]);
    }

    // =====================================================
    // Referral
    // =====================================================

    /**
     * ดึง Referral Link และ Stats
     */
    public function getReferralLink(): JsonResponse
    {
        $user = Auth::user();

        // นับจำนวน referrals
        $totalReferrals = User::where('sponsor_id', $user->id)->count();
        $activeReferrals = User::where('sponsor_id', $user->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'referralCode' => $code = app(ReferralShareService::class)->ensureCodeFor($user),
                'referralLink' => app(ReferralShareService::class)->linkFor($code),
                'totalReferrals' => $totalReferrals,
                'activeReferrals' => $activeReferrals,
                'pendingReferrals' => 0,
                'totalEarnings' => 0, // คำนวณจาก Commission model
                'monthlyEarnings' => 0,
            ],
        ]);
    }

    // =====================================================
    // LINE Login (Mobile)
    // =====================================================

    /**
     * ตรวจสอบสถานะ LINE Login สำหรับ Mobile App
     */
    public function lineStatus(): JsonResponse
    {
        try {
            $lineService = app(\App\Services\LineService::class);

            // ตรวจสอบว่า LINE Login ถูก configure และ enabled หรือไม่
            $isConfigured = $lineService->isConfigured();
            $settings = $lineService->getSettings();

            // ตรวจสอบว่ามี settings และ is_active
            $isEnabled = $settings && $settings->is_active;

            return response()->json([
                'success' => true,
                'data' => [
                    'enabled' => $isEnabled,
                    'configured' => $isConfigured,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'data' => [
                    'enabled' => false,
                    'configured' => false,
                ],
                'message' => 'ไม่สามารถตรวจสอบสถานะ LINE Login ได้',
            ]);
        }
    }

    /**
     * ดึง LINE Login URL สำหรับ Mobile App
     */
    public function getLineLoginUrl(Request $request): JsonResponse
    {
        $lineService = app(\App\Services\LineService::class);

        if (! $lineService->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'LINE Login ยังไม่ได้ตั้งค่า',
            ], 400);
        }

        // สร้าง state สำหรับ CSRF protection
        $state = Str::random(40);

        // จำ state ไว้ฝั่ง server — หน้า callback ของเว็บใช้แยกว่าเป็นคำขอจากแอป
        // และ mobile-callback ใช้ยืนยันว่า state นี้เราออกให้จริง (ใช้ได้ครั้งเดียว)
        // (2026-12-23) เก็บรหัสชวนเพื่อนไว้คู่กับ state ด้วย — Android อาจปิดแอประหว่างอยู่หน้า LINE แล้วแอปลืมรหัส
        Cache::put(
            LineLoginController::MOBILE_STATE_CACHE_PREFIX.$state,
            ['referral_code' => \App\Services\Auth\MobileAppLogin::referralCode($request->query('referral_code'))],
            now()->addMinutes(LineLoginController::MOBILE_STATE_TTL_MINUTES)
        );

        $authUrl = $lineService->getAuthorizationUrl($state, $this->lineMobileRedirectUri());

        return response()->json([
            'success' => true,
            'data' => [
                'authUrl' => $authUrl,
                'state' => $state,
            ],
        ]);
    }

    /**
     * redirect URI ของ LINE Login ฝั่งแอป
     *
     * ใช้ค่าเดียวกับเว็บ (LineOaSetting.redirect_uri → /auth/line/callback) เพราะช่อง LINE Login
     * ลงทะเบียน callback ไว้แค่ตัวนั้น — ส่ง URL อื่นไป LINE จะปฏิเสธตั้งแต่หน้าแรก
     * หน้า callback ของเว็บเห็น state ของแอปแล้วส่ง code ต่อเข้าแอปเอง
     *
     * null = ให้ LineService ใช้ค่าของเว็บ · ตั้ง services.line.mobile_redirect_uri เพื่อแยกเส้นได้ (ต้องลงทะเบียนใน LINE ก่อน)
     */
    private function lineMobileRedirectUri(): ?string
    {
        return config('services.line.mobile_redirect_uri') ?: null;
    }

    /**
     * LINE Login callback สำหรับ Mobile App
     */
    public function lineLoginCallback(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string',
            'state' => 'required|string',
            'referral_code' => 'nullable|string',
            'member_type' => 'nullable|in:consumer,business',
        ], [
            'member_type.in' => 'กรุณาเลือกประเภทสมาชิก: ผู้บริโภค หรือ นักธุรกิจ',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ครบถ้วน',
                'errors' => $validator->errors(),
            ], 422);
        }

        // state ต้องเป็นตัวที่ getLineLoginUrl ออกให้ และยังไม่เคยใช้
        // (กัน code ถูกแลกซ้ำ เช่น deep link กับ auth session ยิงเข้ามาพร้อมกัน)
        $issuedState = Cache::pull(LineLoginController::MOBILE_STATE_CACHE_PREFIX.$request->state);
        if (! $issuedState) {
            return response()->json([
                'success' => false,
                'message' => 'ลิงก์เข้าสู่ระบบหมดอายุแล้ว กดเข้าสู่ระบบด้วย LINE ใหม่อีกครั้งนะ',
            ], 400);
        }

        // รหัสที่แอปส่งมาก่อน → ไม่มี = รหัสที่จำไว้ตอนขอลิงก์ (state เก่าก่อน 2026-12-23 เก็บแค่ true)
        $referralInput = $request->input('referral_code')
            ?: (is_array($issuedState) ? ($issuedState['referral_code'] ?? null) : null);

        $lineService = app(\App\Services\LineService::class);
        $tokenService = app(\App\Services\LineTokenService::class);

        try {
            // แลก code เป็น access token — redirect URI ต้องตรงกับตอนขอ auth URL
            $tokenData = $lineService->getAccessToken($request->code, $this->lineMobileRedirectUri());
            $accessToken = $tokenData['access_token'];

            // ดึงข้อมูล profile
            $profile = $lineService->getUserProfile($accessToken);
            $lineUserId = $profile['userId'];
            $displayName = $profile['displayName'] ?? 'LINE User';
            $pictureUrl = $profile['pictureUrl'] ?? null;

            // ค้นหา user ด้วย LINE User ID
            $user = User::where('line_user_id', $lineUserId)->first();

            if ($user && app(\App\Services\TwoFactorService::class)->neededAtLogin($user)) {
                return \App\Services\TwoFactorService::appSignInRefused();
            }

            if ($user) {
                // User มีอยู่แล้ว - อัพเดทข้อมูล LINE
                $user->update([
                    'line_display_name' => $displayName,
                    'line_picture_url' => $pictureUrl,
                    'line_linked_at' => now(),
                    'line_verified' => true,
                ]);

                // เก็บ access token
                $expiresIn = $tokenData['expires_in'] ?? null;
                $tokenService->storeAccessToken($user, $accessToken, $expiresIn);

                // สร้าง API token
                $proven = app(OwnerConfirmationService::class)->provesOwner($user, OwnerConfirmationService::lineLoginVia($tokenData['id_token'] ?? null));
                $apiToken = $user->createToken('mobile-app-line', OwnerConfirmationService::tokenAbilities($proven))->plainTextToken;

                return response()->json([
                    'success' => true,
                    'message' => 'เข้าสู่ระบบด้วย LINE สำเร็จ',
                    'data' => [
                        'isNewUser' => false,
                        'token' => $apiToken,
                        'user' => [
                            'id' => $user->id,
                            'name' => $user->name,
                            'email' => $user->email,
                            'role' => $user->role,
                            'referralCode' => app(ReferralShareService::class)->codeFor($user),
                            'avatar' => $user->avatar ?? $pictureUrl,
                            'lineDisplayName' => $displayName,
                            'linePictureUrl' => $pictureUrl,
                        ],
                    ],
                ]);
            }

            // User ใหม่ - สร้างบัญชี
            DB::beginTransaction();

            // หา sponsor จาก referral code — รับทั้ง member_code (รหัสที่หน้า "ชวนเพื่อน" แชร์) และรหัสเก่า
            $sponsorId = null;
            $sponsorMember = null;
            if ($referralInput) {
                $sponsorMember = app(ReferralShareService::class)->sponsorFromCode($referralInput);
                // รหัสของสมาชิกที่ถูกระงับไม่ถูกจดเป็นผู้ชวน (2026-12-16)
                $sponsorId = app(ReferralShareService::class)->sponsorUserIdFromCode($referralInput);
            }

            // สร้าง referral code
            $referralCode = $this->generateReferralCode();

            // สร้าง user ใหม่
            $user = User::create([
                'name' => $displayName,
                'email' => $lineUserId.'@line.user', // email placeholder
                'password' => Hash::make(Str::random(32)), // random password
                'referral_code' => $referralCode,
                'sponsor_id' => $sponsorId,
                'role' => 'user',
                'line_user_id' => $lineUserId,
                'line_display_name' => $displayName,
                'line_picture_url' => $pictureUrl,
                'line_linked_at' => now(),
                'line_verified' => true,
            ]);

            // เก็บ access token
            $expiresIn = $tokenData['expires_in'] ?? null;
            $tokenService->storeAccessToken($user, $accessToken, $expiresIn);

            // สร้าง API token
            $apiToken = $user->createToken('mobile-app-line')->plainTextToken;

            DB::commit();

            // ต่อสายงานให้เลย (เหมือนสมัครผ่าน LINE ในแอป) — มีรหัสแนะนำของตัวเองไปชวนเพื่อนได้ทันที
            // ล้มก็ไม่กระทบการสมัคร หน้า "ชวนเพื่อน" จะต่อสายให้อีกรอบ
            $member = app(ReferralShareService::class)->enroll($user, $sponsorMember);
            app(\App\Services\ManagementTreeService::class)->applySignupChoice($member, $request->input('member_type'));

            return response()->json([
                'success' => true,
                'message' => 'สร้างบัญชีและเข้าสู่ระบบด้วย LINE สำเร็จ',
                'data' => [
                    'isNewUser' => true,
                    'token' => $apiToken,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                        'referralCode' => app(ReferralShareService::class)->codeFor($user),
                        'avatar' => $pictureUrl,
                        'lineDisplayName' => $displayName,
                        'linePictureUrl' => $pictureUrl,
                    ],
                ],
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('LINE Login Mobile Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการเข้าสู่ระบบด้วย LINE',
            ], 500);
        }
    }

    // =====================================================
    // Wallet API (Mobile)
    // =====================================================

    /**
     * ดึงข้อมูลกระเป๋าเงิน
     */
    public function getWallet(): JsonResponse
    {
        $user = Auth::user();

        try {
            $walletService = app(\App\Services\WalletService::class);
            $wallet = $walletService->getOrCreateWallet($user);
            $statistics = $walletService->getWalletStatistics($wallet);

            return response()->json([
                'success' => true,
                'data' => [
                    // 💰 (2026-12-23) ส่งเป็นตัวเลขเสมอ — เดิมคอลัมน์ decimal ออกมาเป็นข้อความ แอปเอาไปบวกแล้วกลายเป็นต่อสตริง
                    'balance' => $wallet->availableAmount(),
                    // คำขอถอนถูกหักจาก balance ตั้งแต่ตอนส่งคำขอ → ใช้ได้ = balance · รอดำเนินการ = คำขอที่ยังไม่จบ
                    'availableBalance' => $wallet->availableAmount(),
                    'pendingBalance' => $wallet->pendingWithdrawalAmount(),
                    // ล็อกไว้ เช่น ค่าธรรมเนียมเรียกบริการระหว่างรอคนรับงาน (หักจาก balance แล้ว)
                    'heldBalance' => $wallet->heldAmount(),
                    'totalIncome' => round((float) ($statistics['total_income'] ?? 0), 2),
                    'totalExpense' => round((float) ($statistics['total_expense'] ?? 0), 2),
                    'thisMonthIncome' => $statistics['this_month_income'],
                    'thisMonthExpense' => $statistics['this_month_expense'],
                    // เงินคืนเดือนนี้ (ไม่ใช่รายรับ — ลดรายจ่ายไปแล้ว)
                    'thisMonthRefund' => $statistics['this_month_refund'],
                    // 🏪 การ์ดกระเป๋าแยกใบ: ส่วนตัว / ร้านตลาดไทยพร้อม / ร้าน e-commerce
                    'wallets' => $walletService->ownWalletCards($user),
                    'currency' => $wallet->currency ?? 'THB',
                    'walletAddress' => $wallet->wallet_address ?? null,
                    // กติกาค่าธรรมเนียมโอน (ชุดเดียวกับหน้าเว็บ) — แอปห้ามคิดค่าธรรมเนียมเอง
                    'transferPolicy' => $walletService->transferFeePolicy($wallet),
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('Get Wallet Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลกระเป๋าเงินได้',
            ], 500);
        }
    }

    /**
     * ดึงยอดคงเหลือกระเป๋าเงิน (แบบ lightweight สำหรับ topbar)
     */
    public function getWalletBalance(): JsonResponse
    {
        $user = Auth::user();

        try {
            $walletService = app(\App\Services\WalletService::class);
            $wallet = $walletService->getOrCreateWallet($user);

            return response()->json([
                'success' => true,
                'balance' => (float) ($wallet->balance ?? 0),
                'currency' => $wallet->currency ?? 'THB',
            ]);
        } catch (\Exception $e) {
            \Log::error('Get Wallet Balance Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'balance' => 0,
                'message' => 'ไม่สามารถดึงยอดคงเหลือได้',
            ], 500);
        }
    }

    /**
     * ดึงประวัติธุรกรรม
     */
    public function getWalletTransactions(Request $request): JsonResponse
    {
        $user = Auth::user();
        $perPage = max(1, min((int) $request->get('per_page', 15), 50));
        $type = $request->get('type'); // in, out, all

        try {
            $walletService = app(\App\Services\WalletService::class);
            $wallet = $walletService->getOrCreateWallet($user);

            $query = $wallet->transactions()
                ->with('relatedWallet.user:id,name')
                ->latest()
                ->latest('id');

            // กรองทิศทางจากประเภทรายการ — amount เป็นค่าบวกทุกแถว ใช้เครื่องหมายไม่ได้ (WalletTransaction::isIncoming)
            if ($type === 'in') {
                $query->incoming();
            } elseif ($type === 'out') {
                $query->outgoing();
            }

            $transactions = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => [
                    'items' => $transactions->map(function ($tx) {
                        return [
                            'id' => $tx->id,
                            'type' => $tx->isIncoming() ? 'in' : 'out',
                            'isRefund' => $tx->isRefund(),
                            'amount' => round(abs((float) $tx->amount), 2),
                            'title' => $tx->description ?? $this->getTransactionTitle($tx),
                            'status' => $tx->status ?? 'completed',
                            // held | captured | released (null = รายการทั่วไป)
                            'holdState' => $tx->holdState(),
                            'statusLabel' => $tx->status_label,
                            'date' => $tx->created_at->format('d M Y H:i'),
                            'dateRelative' => $tx->created_at->diffForHumans(),
                            'referenceType' => $tx->reference_type,
                            'referenceId' => $tx->reference_id,
                        ];
                    }),
                    'pagination' => [
                        'currentPage' => $transactions->currentPage(),
                        'lastPage' => $transactions->lastPage(),
                        'perPage' => $transactions->perPage(),
                        'total' => $transactions->total(),
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('Get Wallet Transactions Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงประวัติธุรกรรมได้',
            ], 500);
        }
    }

    /**
     * แปลงประเภท transaction เป็นชื่อภาษาไทย
     */
    private function getTransactionTitle($transaction): string
    {
        // ซื้อของไม่ใช่ "ถอนเงิน"/"เติมเงิน"
        if ($label = \App\Models\WalletTransaction::PURCHASE_LABELS[$transaction->reference_type] ?? null) {
            return $label;
        }

        $types = [
            'commission' => 'คอมมิชชัน',
            'bonus' => 'โบนัส',
            'withdrawal' => 'ถอนเงิน',
            'deposit' => 'เติมเงิน',
            'transfer_in' => 'รับโอนเงิน',
            'transfer_out' => 'โอนเงิน',
            'purchase' => 'ซื้อสินค้า',
            'refund' => 'คืนเงิน',
            'cashback' => 'เงินคืน',
            'admin_adjustment' => 'ปรับยอดโดยแอดมิน',
        ];

        return $types[$transaction->type] ?? ($transaction->description ?? 'ธุรกรรม');
    }

    // =====================================================
    // KYC API (Mobile)
    // =====================================================

    /**
     * ดึงสถานะ KYC
     */
    public function getKycStatus(): JsonResponse
    {
        $user = Auth::user();

        $kyc = \App\Models\KycVerification::where('user_id', $user->id)
            ->latest()
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $user->kyc_status ?? 'not_submitted',
                'verifiedAt' => $user->kyc_verified_at?->format('Y-m-d H:i:s'),
                'submission' => $kyc ? [
                    'id' => $kyc->id,
                    'status' => $kyc->status,
                    'submittedAt' => $kyc->submitted_at?->format('Y-m-d H:i:s'),
                    'reviewedAt' => $kyc->reviewed_at?->format('Y-m-d H:i:s'),
                    'rejectionReason' => $kyc->rejection_reason,
                    'hasIdCard' => ! empty($kyc->id_card_image),
                    'hasSelfie' => ! empty($kyc->selfie_image),
                ] : null,
            ],
        ]);
    }

    /**
     * ส่ง KYC verification
     */
    public function submitKyc(Request $request): JsonResponse
    {
        $user = Auth::user();

        // ตรวจสอบว่ามี KYC ที่รออนุมัติอยู่หรือไม่
        $existingKyc = \App\Models\KycVerification::where('user_id', $user->id)
            ->where('status', 'pending')
            ->first();

        if ($existingKyc) {
            return response()->json([
                'success' => false,
                'message' => 'คุณมีคำขอ KYC ที่รอการตรวจสอบอยู่แล้ว',
            ], 400);
        }

        // ถ้าได้รับการอนุมัติแล้ว
        if ($user->kyc_status === 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'บัญชีของคุณได้รับการยืนยันตัวตนแล้ว',
            ], 400);
        }

        $validator = Validator::make($request->all(), [
            // รองรับ heic/heif สำหรับ iPhone และ webp สำหรับ Android
            'id_card_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp,heic,heif|max:5120', // 5MB max
            'selfie_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp,heic,heif|max:5120',
        ], [
            'id_card_image.required' => 'กรุณาอัพโหลดรูปบัตรประชาชน',
            'id_card_image.image' => 'ไฟล์ต้องเป็นรูปภาพ',
            'id_card_image.mimes' => 'รองรับเฉพาะไฟล์ jpeg, png, jpg, gif, webp, heic',
            'id_card_image.max' => 'ขนาดไฟล์ต้องไม่เกิน 5MB',
            'selfie_image.required' => 'กรุณาอัพโหลดรูปถ่ายคู่บัตร',
            'selfie_image.image' => 'ไฟล์ต้องเป็นรูปภาพ',
            'selfie_image.mimes' => 'รองรับเฉพาะไฟล์ jpeg, png, jpg, gif, webp, heic',
            'selfie_image.max' => 'ขนาดไฟล์ต้องไม่เกิน 5MB',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        $documents = app(KycDocumentStorage::class);
        $idCardPath = null;
        $selfiePath = null;

        try {
            DB::beginTransaction();

            // 🔒 (2026-10-29) เก็บบน private disk (kyc-private/{user_id}) — เดิมอยู่ public disk เปิดจาก /storage/… ได้ทุกคน
            //    แอดมินดูผ่าน admin.kyc.image (ตรวจสิทธิ์ + บันทึกการเปิดดู)
            $kycPath = $documents->directoryFor($user->id);

            // อัพโหลดรูปบัตรประชาชน
            $idCardPath = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('id_card_image'), $kycPath, KycDocumentStorage::DISK, 2400);

            // อัพโหลดรูปถ่ายคู่บัตร
            $selfiePath = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('selfie_image'), $kycPath, KycDocumentStorage::DISK, 2400);

            // สร้าง KYC verification record
            $kyc = \App\Models\KycVerification::create([
                'user_id' => $user->id,
                'id_card_image' => $idCardPath,
                'selfie_image' => $selfiePath,
                'status' => 'pending',
                'submitted_at' => now(),
            ]);

            // อัพเดทสถานะ KYC ของ user (ใช้ direct assignment เพราะ kyc_status อยู่ใน $guarded)
            $user->kyc_status = 'pending';
            $user->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'ส่งเอกสารยืนยันตัวตนเรียบร้อย รอการตรวจสอบภายใน 24-48 ชั่วโมง',
                'data' => [
                    'kycId' => $kyc->id,
                    'status' => 'pending',
                    'submittedAt' => $kyc->submitted_at->format('Y-m-d H:i:s'),
                ],
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            // แถวไม่ถูกสร้าง → รูปที่เพิ่งเก็บเป็นไฟล์กำพร้า ลบทิ้ง
            $documents->delete($idCardPath ?: null);
            $documents->delete($selfiePath ?: null);
            \Log::error('KYC Submit Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการส่งเอกสาร กรุณาลองใหม่',
            ], 500);
        }
    }

    /**
     * 🐛 แก้ 2026-12-18: ด่านเดียวกับ submitKyc() สำหรับเส้นอัพโหลดทีละรูป + ยืนยันส่ง
     *
     * เดิม uploadKycImage() เขียนทับรูปของคำขอที่ "รอตรวจ" ได้ (แอดมินอนุมัติรูปที่ถูกสลับทีหลัง)
     * และ confirmKycSubmission() ดันผู้ใช้ที่ยืนยันตัวตนแล้วกลับไปเป็น pending ได้
     *
     * @return JsonResponse|null คำตอบ 400 เมื่อมีคำขอรอตรวจอยู่/ยืนยันตัวตนแล้ว · null = ทำต่อได้
     */
    private function kycSubmissionBlockedResponse(User $user): ?JsonResponse
    {
        // ตรวจสอบว่ามี KYC ที่รออนุมัติอยู่หรือไม่
        $hasPending = \App\Models\KycVerification::where('user_id', $user->id)
            ->where('status', 'pending')
            ->exists();

        if ($hasPending) {
            return response()->json([
                'success' => false,
                'message' => 'คุณมีคำขอ KYC ที่รอการตรวจสอบอยู่แล้ว',
            ], 400);
        }

        // ถ้าได้รับการอนุมัติแล้ว
        if ($user->kyc_status === 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'บัญชีของคุณได้รับการยืนยันตัวตนแล้ว',
            ], 400);
        }

        return null;
    }

    /**
     * อัพโหลดรูปภาพ KYC แบบแยกทีละรูป (สำหรับ mobile app)
     */
    public function uploadKycImage(Request $request, KycImageConverter $images): JsonResponse
    {
        $user = Auth::user();

        // 🔒 มีคำขอรอตรวจอยู่ / ยืนยันตัวตนแล้ว → ห้ามแก้รูป (คำตอบเดียวกับ submitKyc)
        if ($blocked = $this->kycSubmissionBlockedResponse($user)) {
            return $blocked;
        }

        $validator = Validator::make($request->all(), [
            // รองรับ heic/heif สำหรับ iPhone และ webp สำหรับ Android
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp,heic,heif|max:5120',
            'type' => 'required|in:id_card,selfie',
        ], [
            'image.required' => 'กรุณาอัพโหลดรูปภาพ',
            'image.image' => 'ไฟล์ต้องเป็นรูปภาพ',
            'image.mimes' => 'รองรับเฉพาะไฟล์ jpeg, png, jpg, gif, webp, heic',
            'image.max' => 'ขนาดไฟล์ต้องไม่เกิน 5MB',
            'type.required' => 'กรุณาระบุประเภทเอกสาร',
            'type.in' => 'ประเภทเอกสารไม่ถูกต้อง',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $type = $request->type;

            $documents = app(KycDocumentStorage::class);

            // ย่อ + แปลง WebP แบบคุมหน่วยความจำ (ชุดเดียวกับหน้าเว็บ)
            // 🔒 (2026-10-29) private disk — เดิม public disk เปิดจาก /storage/… ได้ทุกคน
            $imagePath = $images->store(
                $request->file('image'),
                $documents->directoryFor($user->id),  // directory
                1600,                 // ด้านยาวสุด (KYC ต้องการความละเอียดสูง)
                95                    // quality (สูงเพื่อให้อ่าน ID card ชัดเจน)
            );

            // หา or สร้าง KYC draft
            // 🪪 (2026-10-04) เฉพาะแถวแบบเดิม — ห้ามหยิบรอบ AI eKYC (รูปเข้ารหัสบน private disk) มาใช้ต่อ
            // 🐛 แก้ 2026-12-18: แก้ได้เฉพาะแถว draft — เดิมรวม pending ทำให้สลับรูปของคำขอที่ส่งตรวจไปแล้วได้
            $kyc = \App\Models\KycVerification::where('user_id', $user->id)
                ->where('status', 'draft')
                ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', \App\Models\KycVerification::METHOD_EKYC))
                ->latest()
                ->first();

            if (! $kyc) {
                // สร้าง draft ใหม่
                $kyc = \App\Models\KycVerification::create([
                    'user_id' => $user->id,
                    'status' => 'draft',
                    'id_card_image' => $type === 'id_card' ? $imagePath : null,
                    'selfie_image' => $type === 'selfie' ? $imagePath : null,
                ]);
            } else {
                // อัพเดท existing
                $column = $type === 'id_card' ? 'id_card_image' : 'selfie_image';
                $previousPath = $kyc->{$column};
                $kyc->update([$column => $imagePath]);

                // 🔒 รูปเดิมที่ถูกแทนที่ = สำเนาบัตรกำพร้า ลบทิ้ง (เดิมค้างบน public disk ถาวร)
                //    เว้นไว้ถ้าแถวอื่นยังชี้ไฟล์เดียวกัน (ไฟล์เก่าบางไฟล์ใช้ร่วมกันหลายแถว)
                if ($previousPath && $previousPath !== $imagePath) {
                    $documents->deleteIfUnreferenced($previousPath, $kyc->id);
                }
            }

            // สร้าง URL สำหรับแสดงรูป — 🔒 signed URL อายุสั้น (คีย์เดิม แอปไม่ต้องแก้) แทน /storage/… ที่ใครก็เปิดได้
            $idCardUrl = $documents->signedUrl($kyc, 'id_card');
            $selfieUrl = $documents->signedUrl($kyc, 'selfie');
            $imageUrl = $type === 'id_card' ? $idCardUrl : $selfieUrl;

            return response()->json([
                'success' => true,
                'message' => 'อัพโหลดรูปภาพสำเร็จ',
                'data' => [
                    'kycId' => $kyc->id,
                    'type' => $type,
                    'imageUrl' => $imageUrl,  // URL ของรูปที่อัพโหลด (สำหรับ preview)
                    'hasIdCard' => ! empty($kyc->id_card_image),
                    'hasSelfie' => ! empty($kyc->selfie_image),
                    'idCardUrl' => $idCardUrl,   // URL รูปบัตรประชาชน
                    'selfieUrl' => $selfieUrl,   // URL รูป selfie
                    'canSubmit' => ! empty($kyc->id_card_image) && ! empty($kyc->selfie_image),
                ],
            ]);

        } catch (KycImageTooLargeException $e) {
            // พิกเซลเกินที่เปิดได้ = ผู้ใช้แก้เองได้ ตอบ 422 พร้อมวิธีแก้ (ไม่ใช่ 500)
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => ['image' => [$e->getMessage()]],
            ], 422);
        } catch (\Exception $e) {
            \Log::error('KYC Image Upload Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการอัพโหลด กรุณาลองใหม่',
            ], 500);
        }
    }

    /**
     * 🔒 GET /api/v1/kyc/image/{kycVerification}/{kind} — รูปเอกสาร KYC แบบเดิมของตัวเอง (signed URL เท่านั้น)
     *
     * ลิงก์ออกให้เฉพาะเจ้าของใน POST /kyc/upload (อายุ 30 นาที) · ไม่ต้องแนบ token เพราะ <img> ในแอปแนบไม่ได้
     * ลายเซ็นผิด/หมดอายุ = 403 จาก middleware signed · แถว eKYC / ไม่มีไฟล์ = 404
     */
    public function kycImageFile(\App\Models\KycVerification $kycVerification, string $kind)
    {
        return app(KycDocumentStorage::class)->response($kycVerification, $kind);
    }

    /**
     * ยืนยันส่ง KYC (หลังจาก upload รูปครบแล้ว)
     */
    public function confirmKycSubmission(): JsonResponse
    {
        $user = Auth::user();

        // 🔒 มีคำขอรอตรวจอยู่ / ยืนยันตัวตนแล้ว → ห้ามส่งซ้ำ (คำตอบเดียวกับ submitKyc)
        //    เดิมผู้ใช้ที่อนุมัติแล้วซึ่งมี draft ค้างอยู่ กดยืนยันแล้ว kyc_status ถูกลดกลับเป็น pending
        if ($blocked = $this->kycSubmissionBlockedResponse($user)) {
            return $blocked;
        }

        // หา KYC draft ที่มีเอกสารครบ (เฉพาะแบบเดิม — ไม่ใช่รอบ AI eKYC ที่ทำค้าง)
        $kyc = \App\Models\KycVerification::where('user_id', $user->id)
            ->whereIn('status', ['draft'])
            ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', \App\Models\KycVerification::METHOD_EKYC))
            ->whereNotNull('id_card_image')
            ->whereNotNull('selfie_image')
            ->latest()
            ->first();

        if (! $kyc) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาอัพโหลดเอกสารให้ครบถ้วนก่อน',
            ], 400);
        }

        // อัพเดทสถานะเป็น pending
        $kyc->update([
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        // อัพเดทสถานะ user (ใช้ direct assignment เพราะ kyc_status อยู่ใน $guarded)
        $user->kyc_status = 'pending';
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'ส่งเอกสารยืนยันตัวตนเรียบร้อย รอการตรวจสอบภายใน 24-48 ชั่วโมง',
            'data' => [
                'kycId' => $kyc->id,
                'status' => 'pending',
                'submittedAt' => $kyc->submitted_at->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    // =====================================================
    // Rider APIs → ย้ายไป App\Http\Controllers\Api\V1\RiderApiController แล้ว (2026-09-25)
    // (สมัคร/เอกสาร/สิทธิ์/เปิดรับงาน/ตำแหน่ง/งาน/รายได้ — ใช้ RiderJobService เป็นจุดเดียวที่เปลี่ยนสถานะงาน)
    // =====================================================

    // =====================================================
    // Support Tickets
    // =====================================================

    /**
     * ดึงรายการ tickets ของผู้ใช้
     */
    public function getTickets(Request $request): JsonResponse
    {
        $user = Auth::user();

        $tickets = \App\Models\SupportTicket::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => [
                'tickets' => $tickets->map(function ($ticket) {
                    return [
                        'id' => $ticket->id,
                        'ticketNumber' => $ticket->ticket_number,
                        'subject' => $ticket->subject,
                        'category' => $ticket->category,
                        'categoryText' => $ticket->category_text,
                        'priority' => $ticket->priority,
                        'priorityText' => $ticket->priority_text,
                        'status' => $ticket->status,
                        'statusText' => $ticket->status_text,
                        'hasUnreadAdminMessage' => $ticket->has_unread_admin_message,
                        'messageCount' => $ticket->message_count,
                        'createdAt' => $ticket->created_at->format('Y-m-d H:i:s'),
                        'lastMessageAt' => $ticket->last_message_at?->format('Y-m-d H:i:s'),
                    ];
                }),
                'pagination' => [
                    'total' => $tickets->total(),
                    'currentPage' => $tickets->currentPage(),
                    'lastPage' => $tickets->lastPage(),
                ],
            ],
        ]);
    }

    /**
     * สร้าง ticket ใหม่
     */
    public function createTicket(Request $request): JsonResponse
    {
        $user = Auth::user();

        // Validate
        $validator = Validator::make($request->all(), [
            'subject' => 'required|string|max:255',
            'category' => 'nullable|in:general,account,payment,rider,technical,complaint,suggestion,other',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'message' => 'required|string|max:5000',
        ], [
            'subject.required' => 'กรุณากรอกหัวข้อ',
            'message.required' => 'กรุณากรอกข้อความ',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            // สร้าง ticket
            $ticket = \App\Models\SupportTicket::create([
                'user_id' => $user->id,
                'subject' => $request->subject,
                'category' => $request->category ?? 'general',
                'priority' => $request->priority ?? 'medium',
            ]);

            // เพิ่มข้อความแรก
            $ticket->addMessage($user->id, $request->message, false);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'สร้าง Ticket สำเร็จ',
                'data' => [
                    'ticketId' => $ticket->id,
                    'ticketNumber' => $ticket->ticket_number,
                ],
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถสร้าง Ticket ได้: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * ดูรายละเอียด ticket
     */
    public function getTicket(int $ticketId): JsonResponse
    {
        $user = Auth::user();

        $ticket = \App\Models\SupportTicket::where('id', $ticketId)
            ->where('user_id', $user->id)
            ->with('messages.user')
            ->first();

        if (! $ticket) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบ Ticket นี้',
            ], 404);
        }

        // อ่านข้อความจากแอดมินทั้งหมด
        $ticket->messages()
            ->where('is_from_admin', true)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        return response()->json([
            'success' => true,
            'data' => [
                'ticket' => [
                    'id' => $ticket->id,
                    'ticketNumber' => $ticket->ticket_number,
                    'subject' => $ticket->subject,
                    'category' => $ticket->category,
                    'categoryText' => $ticket->category_text,
                    'priority' => $ticket->priority,
                    'priorityText' => $ticket->priority_text,
                    'status' => $ticket->status,
                    'statusText' => $ticket->status_text,
                    'satisfactionRating' => $ticket->satisfaction_rating,
                    'createdAt' => $ticket->created_at->format('Y-m-d H:i:s'),
                    'resolvedAt' => $ticket->resolved_at?->format('Y-m-d H:i:s'),
                    'closedAt' => $ticket->closed_at?->format('Y-m-d H:i:s'),
                ],
                'messages' => $ticket->messages->map(function ($message) {
                    return [
                        'id' => $message->id,
                        'message' => $message->message,
                        'isFromAdmin' => $message->is_from_admin,
                        'userName' => $message->user->name ?? 'Admin',
                        'attachments' => $message->attachments,
                        'isRead' => $message->is_read,
                        'createdAt' => $message->created_at->format('Y-m-d H:i:s'),
                    ];
                }),
            ],
        ]);
    }

    /**
     * ส่งข้อความใน ticket
     */
    public function replyTicket(Request $request, int $ticketId): JsonResponse
    {
        $user = Auth::user();

        $ticket = \App\Models\SupportTicket::where('id', $ticketId)
            ->where('user_id', $user->id)
            ->first();

        if (! $ticket) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบ Ticket นี้',
            ], 404);
        }

        if ($ticket->status === 'closed') {
            return response()->json([
                'success' => false,
                'message' => 'Ticket นี้ปิดแล้ว ไม่สามารถตอบกลับได้',
            ], 400);
        }

        // Validate
        $request->validate([
            'message' => 'required|string|max:5000',
        ]);

        // เพิ่มข้อความ
        $message = $ticket->addMessage($user->id, $request->message, false);

        // ถ้าสถานะเป็น waiting ให้เปลี่ยนเป็น open
        if ($ticket->status === 'waiting') {
            $ticket->update(['status' => 'open']);
        }

        return response()->json([
            'success' => true,
            'message' => 'ส่งข้อความสำเร็จ',
            'data' => [
                'messageId' => $message->id,
                'createdAt' => $message->created_at->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    /**
     * ให้คะแนนความพึงพอใจ
     */
    public function rateTicket(Request $request, int $ticketId): JsonResponse
    {
        $user = Auth::user();

        $ticket = \App\Models\SupportTicket::where('id', $ticketId)
            ->where('user_id', $user->id)
            ->whereIn('status', ['resolved', 'closed'])
            ->first();

        if (! $ticket) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบ Ticket นี้หรือยังไม่ได้แก้ไข',
            ], 404);
        }

        // Validate
        $request->validate([
            'rating' => 'required|integer|between:1,5',
            'comment' => 'nullable|string|max:1000',
        ]);

        $ticket->rate($request->rating, $request->comment);

        return response()->json([
            'success' => true,
            'message' => 'ขอบคุณสำหรับการให้คะแนน',
        ]);
    }

    // =====================================================
    // Notifications
    // =====================================================

    /**
     * ดึงรายการการแจ้งเตือน
     */
    public function getNotifications(Request $request): JsonResponse
    {
        $user = Auth::user();
        app(\App\Services\AdminNotificationSettler::class)->settleAppInbox($user);

        $notifications = \App\Models\UserNotification::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        $unreadCount = \App\Models\UserNotification::where('user_id', $user->id)
            ->where('is_read', false)
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'unreadCount' => $unreadCount,
                'notifications' => $notifications->map(function ($notification) {
                    return [
                        'id' => $notification->id,
                        'title' => $notification->title,
                        'body' => $notification->body,
                        'type' => $notification->type,
                        'typeText' => $notification->type_text,
                        'icon' => $notification->icon,
                        'image' => $notification->image,
                        'actionUrl' => $notification->action_url,
                        'isRead' => $notification->is_read,
                        'data' => $notification->data,
                        'createdAt' => $notification->created_at->format('Y-m-d H:i:s'),
                        'timeAgo' => $notification->time_ago,
                    ];
                }),
                'pagination' => [
                    'total' => $notifications->total(),
                    'currentPage' => $notifications->currentPage(),
                    'lastPage' => $notifications->lastPage(),
                ],
            ],
        ]);
    }

    /**
     * ทำเครื่องหมายว่าอ่านแล้ว
     */
    public function markNotificationRead(Request $request, int $notificationId): JsonResponse
    {
        $user = Auth::user();

        $notification = \App\Models\UserNotification::where('id', $notificationId)
            ->where('user_id', $user->id)
            ->first();

        if (! $notification) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบการแจ้งเตือนนี้',
            ], 404);
        }

        $notification->markAsRead();

        return response()->json([
            'success' => true,
            'message' => 'ทำเครื่องหมายว่าอ่านแล้ว',
        ]);
    }

    /**
     * ทำเครื่องหมายทั้งหมดว่าอ่านแล้ว
     */
    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        $user = Auth::user();

        \App\Models\UserNotification::where('user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'ทำเครื่องหมายทั้งหมดว่าอ่านแล้ว',
        ]);
    }

    /**
     * ลบการแจ้งเตือน
     */
    public function deleteNotification(Request $request, int $notificationId): JsonResponse
    {
        $user = Auth::user();

        $notification = \App\Models\UserNotification::where('id', $notificationId)
            ->where('user_id', $user->id)
            ->first();

        if (! $notification) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบการแจ้งเตือนนี้',
            ], 404);
        }

        $notification->delete();

        return response()->json([
            'success' => true,
            'message' => 'ลบการแจ้งเตือนสำเร็จ',
        ]);
    }

    // =====================================================
    // Push Notification Token
    // =====================================================

    /**
     * บันทึก Push Token
     */
    public function registerPushToken(Request $request): JsonResponse
    {
        $user = Auth::user();

        // Validate
        $request->validate([
            'token' => 'required|string',
            'platform' => 'nullable|in:android,ios,web',
            'device_id' => 'nullable|string',
            'device_name' => 'nullable|string',
            'app_version' => 'nullable|string',
        ]);

        $token = \App\Models\UserNotificationToken::registerToken($user->id, $request->token, [
            'provider' => Str::startsWith($request->token, 'ExponentPushToken') ? 'expo' : 'fcm',
            'platform' => $request->platform ?? 'android',
            'device_id' => $request->device_id,
            'device_name' => $request->device_name,
            'app_version' => $request->app_version,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'บันทึก Push Token สำเร็จ',
            'data' => [
                'tokenId' => $token->id,
            ],
        ]);
    }

    /**
     * ลบ Push Token ของผู้ใช้ปัจจุบัน (เรียกตอนออกจากระบบ)
     *
     * 🔔 (2026-09-25) CC-21: เดิมลบแค่ตาราง user_notification_tokens แต่ push จริงส่งผ่าน
     *   mobile_devices.push_token (ExpoPushService::sendToUser) → เครื่องที่ logout แล้วยังได้
     *   แจ้งเตือนแชทออเดอร์/งานไรเดอร์ของบัญชีเดิม ตอนนี้ถอดทั้งสองที่
     *   - mobile_devices: ปลด user_id ออก (คงแถวเครื่องไว้ทำสถิติ/broadcast ทั่วไป)
     *   - แตะได้เฉพาะแถวที่ผูกกับผู้ใช้คนนี้เท่านั้น (กันถอด token ของคนอื่น)
     *
     * รับได้ทั้ง DELETE /push/token, DELETE /mobile/push-token และ POST /push/token/remove
     * body: { token: string, device_id?: string } — token ว่างแต่มี device_id ก็ได้
     */
    public function removePushToken(Request $request): JsonResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'token' => 'required_without:device_id|nullable|string|max:500',
            'device_id' => 'required_without:token|nullable|string|max:100',
        ], [
            'token.required_without' => 'กรุณาระบุ token หรือ device_id',
            'device_id.required_without' => 'กรุณาระบุ token หรือ device_id',
        ]);

        $removed = \App\Services\PushTokenService::detachForUser(
            (int) $user->id,
            $validated['token'] ?? null,
            $validated['device_id'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'ลบ Push Token สำเร็จ',
            'data' => [
                'removed' => $removed,
            ],
        ]);
    }

    /**
     * จำนวนการแจ้งเตือนที่ยังไม่อ่าน
     */
    public function getUnreadNotificationCount(): JsonResponse
    {
        $user = Auth::user();
        app(\App\Services\AdminNotificationSettler::class)->settleAppInbox($user);

        $count = \App\Models\UserNotification::where('user_id', $user->id)
            ->where('is_read', false)
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'unreadCount' => $count,
            ],
        ]);
    }

    // =====================================================
    // Rank System
    // =====================================================

    /**
     * ดึงรายการ Rank ทั้งหมด
     */
    public function getRanks(): JsonResponse
    {
        $ranks = \App\Models\Rank::with('activeBonuses')->where('is_active', true)
            ->orderBy('level', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'ranks' => $ranks->map(function ($rank) {
                    return [
                        'id' => $rank->id,
                        'name' => $rank->name,
                        'nameTh' => $rank->name_th ?? $rank->name,
                        'description' => $rank->description,
                        'descriptionTh' => $rank->description_th ?? $rank->description,
                        'level' => $rank->level,
                        'icon' => $rank->icon,
                        'color' => $rank->color,
                        'badgeIcon' => $rank->badge_icon,
                        'avatarFrame' => $rank->avatar_frame,
                        'commissionRate' => $rank->commission_rate,
                        'bonusMultiplier' => $rank->bonus_multiplier,
                        'promotionBonus' => $rank->activePromotionBonus(),
                        'minPoints' => $rank->min_points,
                        'minReferrals' => $rank->min_referrals,
                        'minSales' => $rank->min_sales,
                        'privileges' => $rank->privileges ?? [],
                        'isDefault' => $rank->is_default,
                        'isTopTier' => $rank->is_top_tier,
                    ];
                }),
            ],
        ]);
    }

    /**
     * ดึงรายละเอียด Rank
     */
    public function getRankDetail(int $rankId): JsonResponse
    {
        $rank = \App\Models\Rank::with(['requirements', 'bonuses'])
            ->find($rankId);

        if (! $rank) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบข้อมูล Rank',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'rank' => [
                    'id' => $rank->id,
                    'name' => $rank->name,
                    'nameTh' => $rank->name_th ?? $rank->name,
                    'description' => $rank->description,
                    'descriptionTh' => $rank->description_th ?? $rank->description,
                    'level' => $rank->level,
                    'icon' => $rank->icon,
                    'color' => $rank->color,
                    'badgeIcon' => $rank->badge_icon,
                    'avatarFrame' => $rank->avatar_frame,
                    'frameAnimation' => $rank->frame_animation,
                    'commissionRate' => $rank->commission_rate,
                    'bonusMultiplier' => $rank->bonus_multiplier,
                    'promotionBonus' => $rank->activePromotionBonus(),
                    'maxDownlineLevelBonus' => $rank->max_downline_level_bonus,
                    'unilevelCommissionLevels' => $rank->unilevel_commission_levels,
                    'privileges' => $rank->privileges ?? [],
                    'minPoints' => $rank->min_points,
                    'minReferrals' => $rank->min_referrals,
                    'minSales' => $rank->min_sales,
                    'monthlyMaintenancePv' => $rank->monthly_maintenance_pv,
                    'withdrawalFeeDiscount' => $rank->withdrawal_fee_discount,
                    'maxWithdrawalsPerMonth' => $rank->max_withdrawals_per_month,
                ],
                'requirements' => $rank->requirements->map(function ($req) {
                    return [
                        'id' => $req->id,
                        'type' => $req->type,
                        'typeText' => $this->getRequirementTypeText($req->type),
                        'value' => $req->value,
                        'operator' => $req->operator,
                        'description' => $req->description,
                    ];
                }),
                'bonuses' => $rank->bonuses->map(function ($bonus) {
                    return [
                        'id' => $bonus->id,
                        'type' => $bonus->type,
                        'rewardType' => $bonus->reward_type,
                        'amount' => $bonus->amount,
                        'percentage' => $bonus->percentage,
                        'description' => $bonus->description,
                    ];
                }),
            ],
        ]);
    }

    /**
     * ดึงความคืบหน้า Rank ของผู้ใช้
     */
    public function getUserRankProgress(): JsonResponse
    {
        $user = Auth::user();

        // ดึง current rank
        $currentRank = $user->currentRank;
        if (! $currentRank) {
            $currentRank = \App\Models\Rank::where('is_default', true)->first()
                ?? \App\Models\Rank::orderBy('level', 'asc')->first();
        }

        // ดึง next rank
        $nextRank = \App\Models\Rank::where('level', '>', $currentRank->level ?? 0)
            ->where('is_active', true)
            ->orderBy('level', 'asc')
            ->first();

        // คำนวณสถิติของผู้ใช้
        $totalReferrals = \App\Models\User::where('sponsor_id', $user->id)->count();
        $activeReferrals = \App\Models\User::where('sponsor_id', $user->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        // ดึง rank points (ถ้ามี)
        $rankPoints = $user->rank_points ?? 0;
        $totalSales = $user->total_sales ?? 0;
        $teamSales = $user->team_sales ?? 0;

        // คำนวณ progress ไปยัง rank ถัดไป
        $progressData = [];
        if ($nextRank) {
            $requirements = $nextRank->requirements ?? collect();
            foreach ($requirements as $req) {
                $currentValue = $this->getRequirementValue($user, $req->type, $totalReferrals, $rankPoints, $totalSales, $teamSales);
                $progressData[] = [
                    'type' => $req->type,
                    'typeText' => $this->getRequirementTypeText($req->type),
                    'currentValue' => $currentValue,
                    'requiredValue' => $req->value,
                    'progress' => $req->value > 0 ? min(100, round(($currentValue / $req->value) * 100)) : 100,
                    'completed' => $this->checkRequirementMet($currentValue, $req->value, $req->operator),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'currentRank' => $currentRank ? [
                    'id' => $currentRank->id,
                    'name' => $currentRank->name,
                    'nameTh' => $currentRank->name_th ?? $currentRank->name,
                    'level' => $currentRank->level,
                    'icon' => $currentRank->icon,
                    'color' => $currentRank->color,
                    'badgeIcon' => $currentRank->badge_icon,
                    'avatarFrame' => $currentRank->avatar_frame,
                    'commissionRate' => $currentRank->commission_rate,
                    'privileges' => $currentRank->privileges ?? [],
                ] : null,
                'nextRank' => $nextRank ? [
                    'id' => $nextRank->id,
                    'name' => $nextRank->name,
                    'nameTh' => $nextRank->name_th ?? $nextRank->name,
                    'level' => $nextRank->level,
                    'icon' => $nextRank->icon,
                    'color' => $nextRank->color,
                    'promotionBonus' => $nextRank->activePromotionBonus(),
                ] : null,
                'statistics' => [
                    'rankPoints' => $rankPoints,
                    'totalReferrals' => $totalReferrals,
                    'activeReferrals' => $activeReferrals,
                    'totalSales' => $totalSales,
                    'teamSales' => $teamSales,
                ],
                'progress' => $progressData,
                'overallProgress' => count($progressData) > 0
                    ? round(collect($progressData)->avg('progress'))
                    : 100,
                'isMaxRank' => is_null($nextRank),
            ],
        ]);
    }

    /**
     * ดึง Leaderboard
     */
    public function getLeaderboard(Request $request): JsonResponse
    {
        $type = $request->get('type', 'referrals'); // referrals, sales, earnings
        $period = $request->get('period', 'all'); // all, month, week
        $limit = min($request->get('limit', 20), 100);

        $query = \App\Models\User::query()
            ->select('users.id', 'users.name', 'users.avatar', 'users.rank_id')
            ->with('currentRank:id,name,name_th,icon,color');
        BoardVisibility::exclude($query, 'users.id');

        // กรองตามช่วงเวลา
        if ($period === 'month') {
            $startDate = now()->startOfMonth();
        } elseif ($period === 'week') {
            $startDate = now()->startOfWeek();
        } else {
            $startDate = null;
        }

        // เรียงลำดับตามประเภท
        switch ($type) {
            case 'sales':
                $query->orderBy('total_sales', 'desc');
                break;
            case 'earnings':
                $query->orderBy('total_earnings', 'desc');
                break;
            case 'referrals':
            default:
                $query->withCount(['referrals as referral_count' => function ($q) use ($startDate) {
                    if ($startDate) {
                        $q->where('created_at', '>=', $startDate);
                    }
                }])->orderBy('referral_count', 'desc');
                break;
        }

        $leaders = $query->limit($limit)->get();

        // หาตำแหน่งของผู้ใช้ปัจจุบัน
        $user = Auth::user();
        $userRank = null;
        foreach ($leaders as $index => $leader) {
            if ($leader->id === $user->id) {
                $userRank = $index + 1;
                break;
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'type' => $type,
                'period' => $period,
                'leaders' => $leaders->map(function ($leader, $index) {
                    return [
                        'position' => $index + 1,
                        'userId' => $leader->id,
                        'name' => $leader->name,
                        'avatar' => $leader->avatar,
                        'rank' => $leader->currentRank ? [
                            'name' => $leader->currentRank->name,
                            'nameTh' => $leader->currentRank->name_th ?? $leader->currentRank->name,
                            'icon' => $leader->currentRank->icon,
                            'color' => $leader->currentRank->color,
                        ] : null,
                        'value' => $leader->referral_count ?? $leader->total_sales ?? $leader->total_earnings ?? 0,
                    ];
                }),
                'currentUserPosition' => $userRank,
            ],
        ]);
    }

    /**
     * แปลงประเภท requirement เป็นภาษาไทย
     */
    private function getRequirementTypeText(string $type): string
    {
        $types = [
            'points' => 'คะแนนสะสม',
            'referrals' => 'จำนวนคนแนะนำ',
            'sales' => 'ยอดขายส่วนตัว',
            'active_referrals' => 'คนแนะนำที่ active',
            'team_sales' => 'ยอดขายทั้งทีม',
            'consecutive_months' => 'เดือนต่อเนื่อง',
            'diamond_legs' => 'ลูกทีมระดับ Diamond',
            'crown_legs' => 'ลูกทีมระดับ Crown',
            'royal_legs' => 'ลูกทีมระดับ Royal',
        ];

        return $types[$type] ?? $type;
    }

    /**
     * ดึงค่าปัจจุบันของ requirement
     */
    private function getRequirementValue($user, string $type, int $totalReferrals, float $rankPoints, float $totalSales, float $teamSales)
    {
        switch ($type) {
            case 'points':
                return $rankPoints;
            case 'referrals':
                return $totalReferrals;
            case 'sales':
                return $totalSales;
            case 'team_sales':
                return $teamSales;
            case 'active_referrals':
                return \App\Models\User::where('sponsor_id', $user->id)
                    ->where('created_at', '>=', now()->subDays(30))
                    ->count();
            default:
                return 0;
        }
    }

    /**
     * ตรวจสอบว่าผ่านเงื่อนไขหรือไม่
     */
    private function checkRequirementMet($currentValue, $requiredValue, $operator = '>='): bool
    {
        switch ($operator) {
            case '>=':
                return $currentValue >= $requiredValue;
            case '>':
                return $currentValue > $requiredValue;
            case '=':
                return $currentValue == $requiredValue;
            case '<=':
                return $currentValue <= $requiredValue;
            case '<':
                return $currentValue < $requiredValue;
            default:
                return $currentValue >= $requiredValue;
        }
    }

    // =====================================================
    // MLM / Affiliate Network
    // =====================================================

    /**
     * ผังผู้บริหาร (นักธุรกิจ) ของผู้ใช้ — GET /api/v1/mobile/mlm/management
     * รูปแบบ data = ManagementTreeService::summaryFor · ส่ง ?level=N(&page=) เพื่อขอรายชื่อนักธุรกิจชั้น N (levelMembers)
     */
    public function getManagementTree(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'level' => 'nullable|integer|between:1,'.\App\Services\ManagementTreeService::MAX_LEVELS,
            'page' => 'nullable|integer|min:1',
        ], [
            'level.integer' => 'ชั้นต้องเป็นตัวเลข',
            'level.between' => 'ชั้นต้องอยู่ระหว่าง 1 ถึง '.\App\Services\ManagementTreeService::MAX_LEVELS,
            'page.integer' => 'หน้าต้องเป็นตัวเลข',
            'page.min' => 'หน้าต้องมากกว่า 0',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $member = \App\Models\MlmMember::where('user_id', Auth::id())->first();
        if (! $member) {
            return response()->json(['success' => false, 'message' => 'บัญชีนี้ยังไม่ได้เป็นสมาชิกสายงาน'], 404);
        }

        $tree = app(\App\Services\ManagementTreeService::class);
        $data = $tree->summaryFor($member);
        if ($request->filled('level')) {
            $data['level_members'] = $tree->levelMembers($member, (int) $request->input('level'), (int) $request->input('page', 1));
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * ผู้บริโภคอัปเกรดเป็นนักธุรกิจ — POST /api/v1/mobile/mlm/management/upgrade { referral_code?: string }
     */
    public function upgradeToBusiness(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'referral_code' => 'nullable|string|max:64',
        ], [
            'referral_code.string' => 'รหัสผู้แนะนำไม่ถูกต้อง',
            'referral_code.max' => 'รหัสผู้แนะนำยาวเกินไป',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        try {
            $result = app(\App\Services\ManagementTreeService::class)
                ->upgradeToBusiness(Auth::user(), $request->input('referral_code'));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'success' => true,
            'status' => $result['status'],
            'message' => $result['message'],
            'data' => app(\App\Services\ManagementTreeService::class)->summaryFor($result['member']),
        ]);
    }

    /**
     * ดึงข้อมูล Affiliate ของผู้ใช้
     */
    public function getMyAffiliate(): JsonResponse
    {
        $user = Auth::user();

        // ⚠️ (2026-11-11) เดิม query ตาราง affiliates ตรงนี้ (แล้วไม่ได้ใช้ค่า) — prod ไม่มีตารางนี้แล้ว
        // → SQLSTATE 1146 → endpoint นี้ 500 ทุกครั้ง · สายงานจริงอยู่ที่ mlm_members.unilevel_sponsor_id

        // ดึงสถิติ (ผัง MLM ก่อน — บน prod ไม่มี user คนไหนมี users.sponsor_id แล้ว)
        $directReferrals = $this->countDirectReferrals($user->id);
        $totalTeamMembers = $this->countTotalTeam($user->id);

        // ดึงรายได้
        $totalEarnings = \App\Models\MlmCommission::where('user_id', $user->id)
            ->where('status', 'paid')
            ->sum('commission_amount') ?? 0;

        $thisMonthEarnings = \App\Models\MlmCommission::where('user_id', $user->id)
            ->where('status', 'paid')
            ->whereMonth('paid_at', now()->month)
            ->whereYear('paid_at', now()->year)
            ->sum('commission_amount') ?? 0;

        $pendingEarnings = \App\Models\MlmCommission::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved'])
            ->sum('commission_amount') ?? 0;

        return response()->json([
            'success' => true,
            'data' => [
                'referralCode' => $code = app(ReferralShareService::class)->ensureCodeFor($user),
                'referralLink' => app(ReferralShareService::class)->linkFor($code),
                'statistics' => [
                    'directReferrals' => $directReferrals,
                    'totalTeamMembers' => $totalTeamMembers,
                    'activeMembers' => $this->countActiveMembers($user->id),
                ],
                'earnings' => [
                    'total' => $totalEarnings,
                    'thisMonth' => $thisMonthEarnings,
                    'pending' => $pendingEarnings,
                ],
                'rank' => $user->currentRank ? [
                    'id' => $user->currentRank->id,
                    'name' => $user->currentRank->name,
                    'nameTh' => $user->currentRank->name_th ?? $user->currentRank->name,
                    'icon' => $user->currentRank->icon,
                    'color' => $user->currentRank->color,
                    'commissionRate' => $user->currentRank->commission_rate,
                ] : null,
            ],
        ]);
    }

    /**
     * ดึงรายชื่อลูกทีมโดยตรง
     *
     * ⚠️ (2026-11-11) ใช้ผัง MLM จริง (mlm_members.unilevel_sponsor_id) ก่อน — บน prod users.sponsor_id
     * ว่างทุกคน เดิมเลยได้รายการว่างเสมอ · fallback users.sponsor_id เฉพาะ user ที่ยังไม่เป็นสมาชิก MLM
     */
    public function getDirectReferrals(Request $request): JsonResponse
    {
        $user = Auth::user();
        // กัน per_page=0 / ติดลบ / ไม่ใช่ตัวเลข (เดิม paginate(0) หารศูนย์ → 500)
        $perPage = max(1, min((int) $request->query('per_page', 20) ?: 20, 50));

        $member = \App\Models\MlmMember::where('user_id', $user->id)->first();

        if ($member) {
            return $this->mlmDirectReferralsResponse($member, $perPage);
        }

        $referrals = \App\Models\User::where('sponsor_id', $user->id)
            ->with('currentRank:id,name,name_th,icon,color')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => [
                'referrals' => $referrals->map(function ($referral) {
                    return [
                        'id' => $referral->id,
                        'name' => $referral->name,
                        // ปกปิดอีเมลบางส่วน (คนชวนไม่จำเป็นต้องเห็นอีเมลเต็ม)
                        'email' => \App\Support\WebSessionRedirect::maskEmail($referral->email) ?: null,
                        'avatar' => $referral->avatar,
                        'rank' => $referral->currentRank ? [
                            'name' => $referral->currentRank->name,
                            'nameTh' => $referral->currentRank->name_th ?? $referral->currentRank->name,
                            'icon' => $referral->currentRank->icon,
                            'color' => $referral->currentRank->color,
                        ] : null,
                        'totalReferrals' => \App\Models\User::where('sponsor_id', $referral->id)->count(),
                        'isActive' => $referral->created_at >= now()->subDays(30),
                        'joinedAt' => $referral->created_at->format('Y-m-d'),
                        'daysAgo' => $referral->created_at->diffInDays(now()),
                    ];
                }),
                'pagination' => [
                    'total' => $referrals->total(),
                    'currentPage' => $referrals->currentPage(),
                    'lastPage' => $referrals->lastPage(),
                    'perPage' => $referrals->perPage(),
                ],
            ],
        ]);
    }

    /**
     * รายชื่อลูกทีมตรงจากผัง MLM (shape เดียวกับ legacy — แอปใช้ TeamMember เดิม)
     *
     * isActive = เข้าร่วมภายใน 30 วัน (ความหมายเดียวกับ activeMembers ในหน้าสรุป)
     */
    private function mlmDirectReferralsResponse(\App\Models\MlmMember $member, int $perPage): JsonResponse
    {
        $since = now()->subDays(30);

        $children = \App\Models\MlmMember::where('unilevel_sponsor_id', $member->id)
            ->with(['user.currentRank:id,name,name_th,icon,color'])
            ->withCount('unilevelChildren')
            ->orderByRaw('COALESCE(joined_at, created_at) DESC')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => [
                'referrals' => $children->getCollection()->map(function ($child) use ($since) {
                    $childUser = $child->user;
                    $rank = $childUser?->currentRank;
                    $joined = $child->joined_at ?? $child->created_at;

                    return [
                        'id' => $child->user_id,
                        'name' => $childUser->name ?? 'Unknown',
                        // ปกปิดอีเมลแบบเดียวกับผลค้นหาทีม (คนชวนไม่จำเป็นต้องเห็นอีเมลเต็ม)
                        'email' => \App\Support\WebSessionRedirect::maskEmail($childUser?->email) ?: null,
                        'avatar' => $childUser->avatar ?? null,
                        'rank' => $rank ? [
                            'name' => $rank->name,
                            'nameTh' => $rank->name_th ?? $rank->name,
                            'icon' => $rank->icon,
                            'color' => $rank->color,
                        ] : null,
                        'totalReferrals' => (int) $child->unilevel_children_count,
                        'isActive' => $joined ? $joined->gte($since) : false,
                        'joinedAt' => $joined?->format('Y-m-d'),
                        'daysAgo' => $joined ? (int) $joined->diffInDays(now()) : null,
                    ];
                })->values(),
                'pagination' => [
                    'total' => $children->total(),
                    'currentPage' => $children->currentPage(),
                    'lastPage' => $children->lastPage(),
                    'perPage' => $children->perPage(),
                ],
            ],
        ]);
    }

    /**
     * ดึงผังทีม (Unilevel Tree)
     */
    public function getTeamTree(Request $request): JsonResponse
    {
        $user = Auth::user();
        $depth = min($request->get('depth', 3), 5);

        $tree = $this->buildTeamTree($user->id, $depth);

        return response()->json([
            'success' => true,
            'data' => [
                'root' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'avatar' => $user->avatar,
                    'profile_picture_url' => $user->profile_picture_url,
                    'rank' => $user->currentRank ? [
                        'name' => $user->currentRank->name,
                        'nameTh' => $user->currentRank->name_th ?? $user->currentRank->name,
                        'icon' => $user->currentRank->icon,
                        'color' => $user->currentRank->color,
                    ] : null,
                ],
                'children' => $tree,
                'totalMembers' => $this->countTotalTeam($user->id),
                'depth' => $depth,
            ],
        ]);
    }

    /**
     * สร้างผังทีมแบบ recursive
     *
     * ⚠️ ใช้ผัง MLM จริง (mlm_members.unilevel_sponsor_id — สายที่คอมมิชชั่นวิ่งจริง)
     * เพื่อให้ผังในแอปตรงกับผังบนเว็บและการจ่ายคอม
     * fallback เป็น users.sponsor_id เฉพาะ user ที่ยังไม่เป็นสมาชิก MLM
     */
    private function buildTeamTree(int $userId, int $depth, int $currentDepth = 0): array
    {
        $member = \App\Models\MlmMember::where('user_id', $userId)->first();

        if ($member) {
            return $this->buildMlmTeamTree($member, $depth, $currentDepth);
        }

        return $this->buildLegacyTeamTree($userId, $depth, $currentDepth);
    }

    /**
     * สร้างผังทีมจากตาราง mlm_members (unilevel tree — แหล่งเดียวกับ engine จ่ายคอม)
     */
    private function buildMlmTeamTree(\App\Models\MlmMember $member, int $depth, int $currentDepth = 0): array
    {
        if ($currentDepth >= $depth) {
            return [];
        }

        // ⚠️ ห้าม eager-load 'rank' บน MlmMember (ไม่มี relation นี้) — ใช้ user.currentRank
        $children = $member->unilevelChildren()
            ->with(['user.currentRank:id,name,name_th,icon,color'])
            ->withCount('unilevelChildren')
            ->get();

        return $children->map(function ($child) use ($depth, $currentDepth) {
            $childUser = $child->user;
            $rank = $childUser?->currentRank;

            return [
                'id' => $child->user_id,
                'name' => $childUser->name ?? 'Unknown',
                'avatar' => $childUser->avatar ?? null,
                'profile_picture_url' => $childUser->profile_picture_url ?? null,
                'level' => $currentDepth + 1,
                'rank' => $rank ? [
                    'name' => $rank->name,
                    'nameTh' => $rank->name_th ?? $rank->name,
                    'icon' => $rank->icon,
                    'color' => $rank->color,
                ] : null,
                'childrenCount' => $child->unilevel_children_count,
                'isActive' => $child->status === 'active',
                'joinedAt' => $child->created_at->format('Y-m-d'),
                'children' => $this->buildMlmTeamTree($child, $depth, $currentDepth + 1),
            ];
        })->toArray();
    }

    /**
     * สร้างผังทีมจาก users.sponsor_id (legacy — เฉพาะ user ที่ไม่มี mlm_member)
     */
    private function buildLegacyTeamTree(int $userId, int $depth, int $currentDepth = 0): array
    {
        if ($currentDepth >= $depth) {
            return [];
        }

        $children = \App\Models\User::where('sponsor_id', $userId)
            ->with('currentRank:id,name,name_th,icon,color')
            ->get();

        return $children->map(function ($child) use ($depth, $currentDepth) {
            $childrenCount = \App\Models\User::where('sponsor_id', $child->id)->count();

            return [
                'id' => $child->id,
                'name' => $child->name,
                'avatar' => $child->avatar,
                'profile_picture_url' => $child->profile_picture_url,
                'level' => $currentDepth + 1,
                'rank' => $child->currentRank ? [
                    'name' => $child->currentRank->name,
                    'nameTh' => $child->currentRank->name_th ?? $child->currentRank->name,
                    'icon' => $child->currentRank->icon,
                    'color' => $child->currentRank->color,
                ] : null,
                'childrenCount' => $childrenCount,
                'isActive' => $child->created_at >= now()->subDays(30),
                'joinedAt' => $child->created_at->format('Y-m-d'),
                'children' => $this->buildLegacyTeamTree($child->id, $depth, $currentDepth + 1),
            ];
        })->toArray();
    }

    /**
     * นับสมาชิกทั้งหมดในทีม (ใช้ mlm_members ถ้าเป็นสมาชิก MLM)
     */
    private function countTotalTeam(int $userId, int $maxDepth = 10): int
    {
        $member = \App\Models\MlmMember::where('user_id', $userId)->first();

        $total = 0;

        if ($member) {
            // BFS บน mlm_members.unilevel_sponsor_id
            $currentLevel = [$member->id];
            for ($i = 0; $i < $maxDepth && ! empty($currentLevel); $i++) {
                $children = \App\Models\MlmMember::whereIn('unilevel_sponsor_id', $currentLevel)->pluck('id')->toArray();
                $total += count($children);
                $currentLevel = $children;
            }

            return $total;
        }

        $currentLevel = [$userId];
        for ($i = 0; $i < $maxDepth && ! empty($currentLevel); $i++) {
            $children = \App\Models\User::whereIn('sponsor_id', $currentLevel)->pluck('id')->toArray();
            $total += count($children);
            $currentLevel = $children;
        }

        return $total;
    }

    /**
     * เช็คว่า target อยู่ใต้สายงานของ ancestor หรือไม่ (เดินขึ้นจาก target — O(depth))
     *
     * 🔐 ใช้กัน IDOR: ผู้เรียกดูข้อมูลได้เฉพาะ downline ของตัวเองเท่านั้น
     * เดินตาม mlm_members.unilevel_sponsor_id ก่อน (สายจริง) แล้ว fallback users.sponsor_id
     */
    private function isInDownline(int $ancestorUserId, int $targetUserId, int $maxDepth = 30): bool
    {
        if ($ancestorUserId === $targetUserId) {
            return true;
        }

        // ─── เดินขึ้นตามผัง MLM ───
        $targetMember = \App\Models\MlmMember::where('user_id', $targetUserId)->first();

        if ($targetMember) {
            $visited = [];
            $current = $targetMember;

            for ($i = 0; $i < $maxDepth; $i++) {
                $sponsorId = $current->unilevel_sponsor_id;
                if (! $sponsorId || isset($visited[$sponsorId])) {
                    break; // ถึงราก หรือเจอ cycle
                }
                $visited[$sponsorId] = true;

                $current = \App\Models\MlmMember::find($sponsorId);
                if (! $current) {
                    break;
                }
                if ((int) $current->user_id === $ancestorUserId) {
                    return true;
                }
            }

            return false;
        }

        // ─── fallback: เดินขึ้นตาม users.sponsor_id ───
        $visited = [];
        $currentId = $targetUserId;

        for ($i = 0; $i < $maxDepth; $i++) {
            $sponsorId = \App\Models\User::where('id', $currentId)->value('sponsor_id');
            if (! $sponsorId || isset($visited[$sponsorId])) {
                break;
            }
            if ((int) $sponsorId === $ancestorUserId) {
                return true;
            }
            $visited[$sponsorId] = true;
            $currentId = $sponsorId;
        }

        return false;
    }

    /**
     * รวบรวม user_id ของ downline ทั้งหมดในสายงาน (BFS จำกัดความลึก)
     *
     * ใช้สำหรับ scope การค้นหาสมาชิกให้อยู่ในทีมตัวเองเท่านั้น
     *
     * @return array<int> รายการ user_id ของ downline (ไม่รวมตัวเอง)
     */
    private function collectDownlineUserIds(int $userId, int $maxDepth = 10): array
    {
        $member = \App\Models\MlmMember::where('user_id', $userId)->first();

        $userIds = [];

        if ($member) {
            // BFS บน mlm_members แล้ว map เป็น user_id
            $currentLevel = [$member->id];
            for ($i = 0; $i < $maxDepth && ! empty($currentLevel); $i++) {
                $children = \App\Models\MlmMember::whereIn('unilevel_sponsor_id', $currentLevel)
                    ->get(['id', 'user_id']);
                if ($children->isEmpty()) {
                    break;
                }
                $userIds = array_merge($userIds, $children->pluck('user_id')->all());
                $currentLevel = $children->pluck('id')->all();
            }

            return array_values(array_unique($userIds));
        }

        // fallback: BFS บน users.sponsor_id
        $currentLevel = [$userId];
        for ($i = 0; $i < $maxDepth && ! empty($currentLevel); $i++) {
            $children = \App\Models\User::whereIn('sponsor_id', $currentLevel)->pluck('id')->all();
            if (empty($children)) {
                break;
            }
            $userIds = array_merge($userIds, $children);
            $currentLevel = $children;
        }

        return array_values(array_unique($userIds));
    }

    /**
     * นับสมาชิกที่ active
     */
    private function countActiveMembers(int $userId): int
    {
        $since = now()->subDays(30);
        $member = \App\Models\MlmMember::where('user_id', $userId)->first();

        if ($member) {
            // ลูกทีมตรงในผัง MLM ที่เข้าร่วมภายใน 30 วัน (ใช้ joined_at ถ้ามี ไม่งั้นใช้ created_at)
            return \App\Models\MlmMember::where('unilevel_sponsor_id', $member->id)
                ->where(function ($q) use ($since) {
                    $q->where('joined_at', '>=', $since)
                        ->orWhere(fn ($q2) => $q2->whereNull('joined_at')->where('created_at', '>=', $since));
                })
                ->count();
        }

        // fallback: user ที่ยังไม่เป็นสมาชิก MLM
        return \App\Models\User::where('sponsor_id', $userId)
            ->where('created_at', '>=', $since)
            ->count();
    }

    /**
     * นับลูกทีมตรง (ชั้นที่ 1)
     *
     * ใช้ผัง MLM จริง (mlm_members.unilevel_sponsor_id) ก่อน — แหล่งเดียวกับ countTotalTeam / ผังทีม
     * fallback users.sponsor_id เฉพาะ user ที่ยังไม่เป็นสมาชิก MLM
     */
    private function countDirectReferrals(int $userId): int
    {
        $member = \App\Models\MlmMember::where('user_id', $userId)->first();

        if ($member) {
            return \App\Models\MlmMember::where('unilevel_sponsor_id', $member->id)->count();
        }

        return \App\Models\User::where('sponsor_id', $userId)->count();
    }

    /**
     * ดึง children ของ member ใน MLM tree
     */
    public function getTeamTreeChildren(int $userId): JsonResponse
    {
        $user = Auth::user();

        // 🔐 กัน IDOR: ดูได้เฉพาะ subtree ของตัวเองหรือ downline ในสายตัวเองเท่านั้น
        // (เดิมเช็คแค่ "target มี sponsor" → ใครก็ดึง subtree ของคนอื่นได้ทั้งระบบ)
        if (! $this->isInDownline($user->id, $userId)) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบสมาชิกในสายงานของคุณ',
            ], 404);
        }

        $children = $this->buildTeamTree($userId, 2);

        return response()->json([
            'success' => true,
            'data' => [
                'children' => $children,
            ],
        ]);
    }

    /**
     * ค้นหาสมาชิกในทีม
     */
    public function searchTeamMember(Request $request): JsonResponse
    {
        $user = Auth::user();
        $query = $request->get('q', '');
        $limit = min($request->get('limit', 20), 50);

        if (strlen($query) < 2) {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        // 🔐 กัน IDOR: ค้นหาได้เฉพาะสมาชิกในสายงานของตัวเองเท่านั้น
        // (เดิมค้น user ทั้งระบบ + คืนอีเมลเต็ม = PII รั่วทั้งฐาน)
        $downlineUserIds = $this->collectDownlineUserIds($user->id);

        if (empty($downlineUserIds)) {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        $members = \App\Models\User::whereIn('id', $downlineUserIds)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('email', 'like', "%{$query}%")
                    ->orWhere('id', 'like', "%{$query}%");
            })
            ->with('currentRank:id,name,name_th,icon,color')
            ->limit($limit)
            ->get()
            ->map(function ($member) {
                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => \App\Support\WebSessionRedirect::maskEmail($member->email) ?: null,
                    'avatar' => $member->avatar,
                    'profile_picture_url' => $member->profile_picture_url,
                    'rank' => $member->currentRank ? [
                        'name' => $member->currentRank->name,
                        'nameTh' => $member->currentRank->name_th ?? $member->currentRank->name,
                        'icon' => $member->currentRank->icon,
                        'color' => $member->currentRank->color,
                    ] : null,
                    'joinedAt' => $member->created_at->format('Y-m-d'),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $members,
        ]);
    }

    /**
     * ดึงข้อมูล profile ของสมาชิกในทีม
     */
    public function getMemberProfile(int $userId): JsonResponse
    {
        $user = Auth::user();

        // 🔐 กัน IDOR: ดูโปรไฟล์ได้เฉพาะตัวเองหรือสมาชิกในสายงานตัวเองเท่านั้น
        // (เดิมไม่มีการตรวจสิทธิ์ → ไล่ id ดึงชื่อ+อีเมลของ user ทั้งระบบได้)
        if (! $this->isInDownline($user->id, $userId)) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบสมาชิกในสายงานของคุณ',
            ], 404);
        }

        $member = \App\Models\User::with('currentRank:id,name,name_th,icon,color')
            ->find($userId);

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบสมาชิก',
            ], 404);
        }

        $directReferrals = \App\Models\User::where('sponsor_id', $userId)->count();
        $totalTeam = $this->countTotalTeam($userId);

        // อีเมลเต็มเห็นได้เฉพาะตัวเอง — ลูกทีมเห็นแบบปกปิดบางส่วน (ลด PII รั่ว)
        $email = $member->email;
        if ($userId !== $user->id && $email) {
            $email = \Illuminate\Support\Str::mask($email, '*', 2, max(1, strpos($email, '@') - 4));
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $email,
                'avatar' => $member->avatar,
                'profile_picture_url' => $member->profile_picture_url,
                'rank' => $member->currentRank ? [
                    'id' => $member->currentRank->id,
                    'name' => $member->currentRank->name,
                    'nameTh' => $member->currentRank->name_th ?? $member->currentRank->name,
                    'icon' => $member->currentRank->icon,
                    'color' => $member->currentRank->color,
                ] : null,
                'statistics' => [
                    'directReferrals' => $directReferrals,
                    'totalTeamMembers' => $totalTeam,
                ],
                'joinedAt' => $member->created_at->format('Y-m-d'),
                'isActive' => $member->created_at >= now()->subDays(30),
            ],
        ]);
    }

    // =====================================================
    // Commission System
    // =====================================================

    /**
     * ดึงรายการคอมมิชชัน
     */
    public function getCommissions(Request $request): JsonResponse
    {
        $user = Auth::user();
        $status = $request->get('status'); // pending, approved, paid, rejected
        $type = $request->get('type'); // unilevel_direct, unilevel_indirect, binary_pair, etc.
        $perPage = min($request->get('per_page', 20), 50);

        $query = \App\Models\MlmCommission::where('user_id', $user->id);

        if ($status) {
            $query->where('status', $status);
        }

        if ($type) {
            $query->where('type', $type);
        }

        $commissions = $query->orderBy('created_at', 'desc')->paginate($perPage);

        // สรุปตามสถานะ
        $summary = [
            'pending' => \App\Models\MlmCommission::where('user_id', $user->id)->where('status', 'pending')->sum('commission_amount'),
            'approved' => \App\Models\MlmCommission::where('user_id', $user->id)->where('status', 'approved')->sum('commission_amount'),
            'paid' => \App\Models\MlmCommission::where('user_id', $user->id)->where('status', 'paid')->sum('commission_amount'),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => $summary,
                'commissions' => $commissions->map(function ($commission) {
                    return [
                        'id' => $commission->id,
                        'type' => $commission->type,
                        'typeText' => $this->getCommissionTypeText($commission->type),
                        'level' => $commission->level,
                        'amount' => $commission->commission_amount,
                        'pvAmount' => $commission->pv_amount,
                        'salesAmount' => $commission->sales_amount,
                        'percentage' => $commission->percentage,
                        'status' => $commission->status,
                        'statusText' => $this->getCommissionStatusText($commission->status),
                        'fromMember' => $commission->fromMember ? [
                            'id' => $commission->fromMember->id,
                            'name' => $commission->fromMember->user->name ?? 'N/A',
                        ] : null,
                        'approvedAt' => $commission->approved_at?->format('Y-m-d H:i:s'),
                        'paidAt' => $commission->paid_at?->format('Y-m-d H:i:s'),
                        'createdAt' => $commission->created_at->format('Y-m-d H:i:s'),
                    ];
                }),
                'pagination' => [
                    'total' => $commissions->total(),
                    'currentPage' => $commissions->currentPage(),
                    'lastPage' => $commissions->lastPage(),
                ],
            ],
        ]);
    }

    /**
     * ดึงสรุปรายได้
     */
    public function getEarningsSummary(): JsonResponse
    {
        $user = Auth::user();

        // รายได้รวมทั้งหมด (จ่ายแล้ว)
        $totalEarnings = \App\Models\MlmCommission::where('user_id', $user->id)
            ->where('status', 'paid')
            ->sum('commission_amount');

        // รายได้เดือนนี้
        $thisMonthEarnings = \App\Models\MlmCommission::where('user_id', $user->id)
            ->where('status', 'paid')
            ->whereMonth('paid_at', now()->month)
            ->whereYear('paid_at', now()->year)
            ->sum('commission_amount');

        // รายได้เดือนที่แล้ว
        $lastMonthEarnings = \App\Models\MlmCommission::where('user_id', $user->id)
            ->where('status', 'paid')
            ->whereMonth('paid_at', now()->subMonth()->month)
            ->whereYear('paid_at', now()->subMonth()->year)
            ->sum('commission_amount');

        // รายได้รอดำเนินการ
        $pendingEarnings = \App\Models\MlmCommission::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved'])
            ->sum('commission_amount');

        // รายได้ตามประเภท
        $earningsByType = \App\Models\MlmCommission::where('user_id', $user->id)
            ->where('status', 'paid')
            ->selectRaw('type, SUM(commission_amount) as total')
            ->groupBy('type')
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->type => $item->total];
            });

        // รายได้ 7 วันล่าสุด
        $last7Days = collect(range(6, 0))->map(function ($daysAgo) use ($user) {
            $date = now()->subDays($daysAgo);
            $amount = \App\Models\MlmCommission::where('user_id', $user->id)
                ->where('status', 'paid')
                ->whereDate('paid_at', $date->format('Y-m-d'))
                ->sum('commission_amount');

            return [
                'date' => $date->format('Y-m-d'),
                'day' => $date->locale('th')->dayName,
                'amount' => $amount ?? 0,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'totalEarnings' => $totalEarnings,
                'thisMonthEarnings' => $thisMonthEarnings,
                'lastMonthEarnings' => $lastMonthEarnings,
                'pendingEarnings' => $pendingEarnings,
                'growthPercent' => $lastMonthEarnings > 0
                    ? round((($thisMonthEarnings - $lastMonthEarnings) / $lastMonthEarnings) * 100, 2)
                    : 0,
                'earningsByType' => [
                    'unilevelDirect' => $earningsByType['unilevel_direct'] ?? 0,
                    'unilevelIndirect' => $earningsByType['unilevel_indirect'] ?? 0,
                    'binaryPair' => $earningsByType['binary_pair'] ?? 0,
                    'sponsorBonus' => $earningsByType['sponsor_bonus'] ?? 0,
                    'rankBonus' => $earningsByType['rank_bonus'] ?? 0,
                    'leadershipBonus' => $earningsByType['leadership_bonus'] ?? 0,
                ],
                'chart' => $last7Days,
            ],
        ]);
    }

    /**
     * แปลงประเภทคอมมิชชันเป็นภาษาไทย
     */
    private function getCommissionTypeText(string $type): string
    {
        $types = [
            'unilevel_direct' => 'คอมมิชชันลูกตรง',
            'unilevel_indirect' => 'คอมมิชชันลูกของลูก',
            'binary_pair' => 'คอมมิชชัน Binary',
            'sponsor_bonus' => 'โบนัสผู้แนะนำ',
            'rank_bonus' => 'โบนัสระดับ',
            'leadership_bonus' => 'โบนัสผู้นำ',
            'pool_bonus' => 'โบนัส Pool',
        ];

        return $types[$type] ?? $type;
    }

    /**
     * แปลงสถานะคอมมิชชันเป็นภาษาไทย
     */
    private function getCommissionStatusText(string $status): string
    {
        $statuses = [
            'pending' => 'รอดำเนินการ',
            'approved' => 'อนุมัติแล้ว',
            'paid' => 'จ่ายแล้ว',
            'rejected' => 'ปฏิเสธ',
        ];

        return $statuses[$status] ?? $status;
    }

    // =====================================================
    // Wallet Lookup & Transfer API (Mobile)
    // =====================================================

    /**
     * ค้นหา Wallet Address
     */
    public function lookupWalletAddress(Request $request): JsonResponse
    {
        $user = Auth::user();
        $address = $request->query('address');

        if (empty($address) || strlen($address) < 10) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาระบุ Wallet Address ที่ถูกต้อง',
            ], 422);
        }

        try {
            // ค้นหา Wallet จาก address
            $wallet = \App\Models\Wallet::personal()->where('wallet_address', $address)
                ->where('status', 'active')
                ->first();

            if (! $wallet) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบ Wallet นี้ในระบบ',
                ], 404);
            }

            // ตรวจสอบว่าไม่ใช่ตัวเอง
            if ($wallet->user_id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่สามารถโอนเงินให้ตัวเองได้',
                ], 400);
            }

            // ดึงข้อมูล User เจ้าของ Wallet
            $recipient = $wallet->user;

            if (! $recipient) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบผู้ใช้เจ้าของ Wallet นี้',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'user_id' => $recipient->id,
                    'name' => $recipient->name,
                    'avatar' => $recipient->avatar_url ?? null,
                    'wallet_address' => $wallet->wallet_address,
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('Wallet Lookup Error', [
                'user_id' => $user->id,
                'address' => $address,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการค้นหา Wallet',
            ], 500);
        }
    }

    /**
     * โอนเงินไปยัง Wallet อื่น
     */
    public function transferMoney(Request $request): JsonResponse
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'wallet_address' => 'required|string|min:10',
            'amount' => 'required|numeric|min:10|decimal:0,2',
            'pin' => 'required|string|size:6',
            'note' => 'nullable|string|max:200',
        ], [
            'wallet_address.required' => 'กรุณาระบุ Wallet Address ผู้รับ',
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.min' => 'โอนขั้นต่ำ 10 บาท',
            'amount.decimal' => 'จำนวนเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
            'pin.required' => 'กรุณาระบุ PIN',
            'pin.size' => 'PIN ต้องเป็น 6 หลัก',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        // 🐛 แก้ 2026-12-18: เดิมเขียนยอด/ธุรกรรมเองในนี้ — WalletTransaction::create() ไม่ใส่ balance_before (NOT NULL)
        //    → 500 ทุกครั้ง และข้ามด่านของเว็บทั้งหมด (นับ PIN ผิด/ล็อกกระเป๋า, กระเป๋าถูกระงับ, หนี้ค้าง, ยอดโอนขั้นต่ำ)
        //    ตอนนี้โอนผ่าน WalletService::transferWithFee() เส้นเดียวกับหน้าเว็บ (ค่าธรรมเนียมตาม WalletSetting ชุดเดียวกัน)
        //    รูปแบบ JSON ที่ตอบกลับคงเดิมเพื่อให้แอปมือถือใช้ต่อได้
        $walletService = app(\App\Services\WalletService::class);

        // ดึง Wallet ผู้โอน
        $senderWallet = $walletService->getOrCreateWallet($user);

        // ยังไม่ได้ตั้ง PIN → โอนผ่านแอปไม่ได้ (ด่านเดิมของ endpoint นี้)
        if (! $senderWallet->hasPIN()) {
            return response()->json([
                'success' => false,
                'code' => 'PIN_NOT_SET',
                'message' => \App\Services\WalletService::PIN_NOT_SET_MESSAGE,
            ], 403);
        }

        // PIN แรกที่ยังอยู่ในช่วงรอ โอนไม่ได้
        if ($wait = $walletService->webPinWaitMessage($senderWallet)) {
            return response()->json(['success' => false, 'code' => 'PIN_WAITING', 'message' => $wait], 403);
        }

        // กระเป๋าถูกระงับ หรือถูกล็อกชั่วคราวเพราะกรอก PIN ผิดหลายครั้ง
        if (! $senderWallet->isActive()) {
            return response()->json([
                'success' => false,
                'code' => 'WALLET_LOCKED',
                'message' => $senderWallet->lockMessage() ?? 'กระเป๋าเงินใช้งานไม่ได้ชั่วคราว กรุณาลองใหม่',
            ], 403);
        }

        // ปัดยอดเป็น 2 ตำแหน่งก่อนทำรายการ (ยอดในกระเป๋าเก็บ 2 ตำแหน่ง)
        $amount = round((float) $request->amount, 2);

        try {
            // ตรวจสอบ PIN ก่อนด่านอื่น (ลำดับเดิมของ endpoint นี้) — PIN ผิดนับครั้ง ครบ 5 ครั้งกระเป๋าล็อก 30 นาที
            //    ตรวจนอก DB transaction เพื่อให้ตัวนับไม่ถูก rollback
            $walletService->verifyPinOrCountFailure($senderWallet, (string) $request->pin, 'Invalid PIN attempt for transfer');

            // ค้นหา Wallet ผู้รับ
            $recipientWallet = \App\Models\Wallet::personal()->where('wallet_address', $request->wallet_address)
                ->where('status', 'active')
                ->first();

            if (! $recipientWallet) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบ Wallet ผู้รับ',
                ], 404);
            }

            // ตรวจสอบว่าไม่ใช่ตัวเอง
            if ((int) $recipientWallet->user_id === (int) $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่สามารถโอนเงินให้ตัวเองได้',
                ], 400);
            }

            $result = $walletService->transferWithFee(
                $senderWallet,
                $recipientWallet,
                $amount,
                (string) $request->pin,
                $request->note ?: 'โอนเงิน',
                true
            );
        } catch (\Exception $e) {
            return $this->transferMoneyErrorResponse($e, $user, $request);
        }

        $fee = round((float) ($result['fee'] ?? 0), 2);

        return response()->json([
            'success' => true,
            'message' => 'โอนเงินสำเร็จ',
            'data' => [
                'amount' => $amount,
                'fee' => $fee,
                'total_deduction' => round($amount + $fee, 2),
                'new_balance' => (float) $senderWallet->fresh()->balance,
                'recipient' => [
                    'name' => $recipientWallet->user->name ?? 'Unknown',
                    'wallet_address' => $recipientWallet->wallet_address,
                ],
            ],
        ]);
    }

    /**
     * แปลง exception จาก WalletService::transferWithFee() เป็น JSON รูปแบบเดิมของ transferMoney()
     *
     * ข้อความที่ service ตั้งใจให้ผู้ใช้เห็น (PIN ผิด / ยอดไม่พอ / กระเป๋าถูกระงับ / หนี้ค้าง / ภาระ COD) ตอบ 4xx
     * ส่วน error อื่น (เช่น ฐานข้อมูล) บันทึก log แล้วตอบ 500 ข้อความกลาง ๆ เหมือนเดิม — ไม่ส่งรายละเอียดภายในออกไป
     */
    private function transferMoneyErrorResponse(\Exception $e, $user, Request $request): JsonResponse
    {
        $message = $e->getMessage();

        // service โยน \Exception ธรรมดาเท่านั้นสำหรับ error ที่ผู้ใช้แก้เองได้ — subclass (QueryException ฯลฯ) = ระบบขัดข้อง
        if ($e::class === \Exception::class && $message !== '') {
            if ($message === 'Invalid PIN') {
                return response()->json([
                    'success' => false,
                    'message' => 'PIN ไม่ถูกต้อง',
                ], 403);
            }

            // 🛵 ไรเดอร์ที่ถือเงินสด COD อยู่ โอนออกได้เฉพาะส่วนที่ไม่ติดภาระนำส่ง (WalletService::assertCodReserveAllows)
            if (str_contains($message, 'เงินเก็บปลายทาง')) {
                return response()->json([
                    'success' => false,
                    'code' => 'COD_RESERVED',
                    'message' => $message,
                ], 409);
            }

            return response()->json([
                'success' => false,
                'message' => match ($message) {
                    'Insufficient balance' => 'ยอดเงินไม่เพียงพอ',
                    'One or both wallets are not active', 'Wallet is not active' => 'กระเป๋าเงินต้นทางหรือปลายทางถูกระงับ ทำรายการไม่ได้',
                    'Cannot transfer to the same wallet' => 'ไม่สามารถโอนเงินให้ตัวเองได้',
                    'Amount must be greater than 0' => 'จำนวนเงินต้องมากกว่า 0',
                    default => $message,
                },
            ], 400);
        }

        \Log::error('Wallet Transfer Error', [
            'user_id' => $user->id,
            'recipient_address' => $request->wallet_address,
            'amount' => $request->amount,
            'error' => $message,
        ]);

        return response()->json([
            'success' => false,
            'message' => 'เกิดข้อผิดพลาดในการโอนเงิน กรุณาลองใหม่',
        ], 500);
    }

    // =====================================================
    // GPS Sharing - แชร์ตำแหน่ง GPS ให้ Admin ดู
    // =====================================================

    /**
     * แชร์ตำแหน่ง GPS
     */
    public function shareGpsLocation(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาเข้าสู่ระบบ',
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'altitude' => 'nullable|numeric',
            'accuracy' => 'nullable|numeric',
            'speed' => 'nullable|numeric',
            'heading' => 'nullable|numeric',
            'battery_level' => 'nullable|integer|between:0,100',
            'device_model' => 'nullable|string|max:100',
            'os_version' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // บันทึกหรืออัพเดทตำแหน่ง GPS
            $gpsData = [
                'user_id' => $user->id,
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'altitude' => $request->altitude,
                'accuracy' => $request->accuracy,
                'speed' => $request->speed,
                'heading' => $request->heading,
                'battery_level' => $request->battery_level,
                'device_model' => $request->device_model,
                'os_version' => $request->os_version,
                'is_sharing' => true,
                'last_update' => now(),
            ];

            // ใช้ updateOrCreate เพื่อบันทึก GPS
            DB::table('user_gps_locations')->updateOrInsert(
                ['user_id' => $user->id],
                array_merge($gpsData, [
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
            );

            return response()->json([
                'success' => true,
                'message' => 'อัพเดทตำแหน่งสำเร็จ',
            ]);
        } catch (\Exception $e) {
            \Log::error('Share GPS Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการอัพเดทตำแหน่ง',
            ], 500);
        }
    }

    /**
     * หยุดแชร์ตำแหน่ง GPS
     */
    public function stopGpsSharing(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาเข้าสู่ระบบ',
            ], 401);
        }

        try {
            // อัพเดทสถานะเป็นหยุดแชร์
            DB::table('user_gps_locations')
                ->where('user_id', $user->id)
                ->update([
                    'is_sharing' => false,
                    'updated_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'message' => 'หยุดแชร์ตำแหน่งสำเร็จ',
            ]);
        } catch (\Exception $e) {
            \Log::error('Stop GPS Sharing Error', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด',
            ], 500);
        }
    }

    // =====================================================
    // Watch & Earn - ดูคลิปได้เงิน
    // =====================================================

    /**
     * คลิปจากช่อง YouTube ของไทยพร้อม (ชุดเดียวกับคลังในเมนูเครื่องมือการตลาด)
     *
     * (2026-12-23) เดิมส่งคลิปสมมติ รายได้สมมติ และข้อความ "ได้รับ ฿" ที่ไม่มีเงินเข้าจริง
     * ตอนนี้ส่งคลิปจริง และรางวัลเป็น 0 เพราะยังไม่มีการจ่ายเงินจากการดูคลิป
     */
    public function getVideos(Request $request, \App\Services\MarketingLibraryService $library): JsonResponse
    {
        $categories = config('marketing_library.clip_categories');
        $wanted = (string) $request->query('category', 'all');

        $videos = $library->visibleTo($request->user())
            ->filter(fn ($m) => $m->isClip() && in_array('member', $library->allowedAudiences($m), true))
            ->map(fn ($m) => [
                'id' => (string) $m->id,
                'title' => $m->title,
                // แอปรุ่นเก่าพิมพ์ thumbnail เป็นตัวหนังสือ (เดิมเป็นอีโมจิ) รูปจริงอยู่ใน thumbnail_url
                'thumbnail' => '🎬',
                'thumbnail_url' => $m->thumbnailUrl(),
                'duration' => $m->durationLabel() ?? '',
                'reward' => 0,
                'platform' => 'youtube',
                'views' => '-',
                'isWatched' => false,
                'category' => $categories[$m->category] ?? $m->category,
                'url' => $m->youtubeUrl(),
            ])
            ->filter(fn ($v) => in_array($wanted, ['', 'all', $v['category']], true))
            ->values();

        return response()->json(['success' => true, 'data' => $videos]);
    }

    /**
     * รายได้จากการดูวิดีโอ — ยังไม่มีการจ่ายเงินส่วนนี้ จึงเป็น 0 ทั้งหมด
     */
    public function getVideoEarnings(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ['totalEarned' => 0, 'todayEarned' => 0, 'videosWatched' => 0, 'dailyGoal' => 0, 'dailyBonus' => 0],
        ]);
    }

    /**
     * รับแจ้งว่าดูคลิปจบ — ไม่มีรางวัล และไม่บอกว่าได้เงิน
     */
    public function submitVideoWatch(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'video_id' => 'required|string',
            'watch_duration' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'ขอบคุณที่ดูคลิปของไทยพร้อม',
            'data' => ['reward' => 0, 'newTotal' => 0],
        ]);
    }

    // =====================================================
    // Web Session API (สำหรับเปิดหน้าเว็บจากแอพ)
    // =====================================================

    /**
     * สร้าง one-time token สำหรับเปิดหน้าเว็บพร้อม authentication
     *
     * ใช้สำหรับ: Wallet topup, Payment pages, Profile settings, หน้าร้าน/เครือข่ายที่อยู่บนเว็บ
     *
     * 🔐 (2026-09-25) ปิดช่อง open redirect + login CSRF (audit PLAY-16 / SHOP-15):
     *   - redirect_path ต้องเป็น path ภายในใต้ prefix ที่อนุญาต (App\Support\WebSessionRedirect)
     *     ไม่ผ่าน → 422 INVALID_REDIRECT_PATH (ไม่ fallback เงียบ ให้แอปรู้ว่าส่งผิด)
     *   - query_params ถูกกรองแล้วเก็บไว้ฝั่ง server คู่กับ token — URL ที่ได้มีแค่ ?token=
     *     (ฝั่งรับ token ไม่เชื่อ query string ที่ติดมากับลิงก์อีกต่อไป)
     *   - token ใช้ได้ครั้งเดียว อายุ 5 นาที · การล็อกอินจริงเกิดตอน POST (มี CSRF) บนหน้ายืนยัน
     */
    public function generateWebSessionToken(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();

            $rawPath = $request->input('redirect_path');
            if ($rawPath !== null && ! is_string($rawPath)) {
                $rawPath = '';
            }

            $redirectPath = \App\Support\WebSessionRedirect::sanitizePath(
                $rawPath === null ? \App\Support\WebSessionRedirect::DEFAULT_PATH : $rawPath
            );

            if ($redirectPath === null) {
                return response()->json([
                    'success' => false,
                    'code' => 'INVALID_REDIRECT_PATH',
                    'message' => 'ปลายทางที่ต้องการเปิดไม่ได้รับอนุญาต',
                    'data' => [
                        'allowed_prefixes' => \App\Support\WebSessionRedirect::ALLOWED_PREFIXES,
                    ],
                ], 422);
            }

            $queryParams = \App\Support\WebSessionRedirect::sanitizeQuery($request->input('query_params'));

            // สร้าง one-time token (เก็บเฉพาะ hash ใน cache — token ดิบอยู่แค่ใน URL ที่ส่งให้แอป)
            $token = Str::random(64);
            $tokenHash = hash('sha256', $token);
            $ttl = \App\Support\WebSessionRedirect::TTL_SECONDS;

            \Cache::put('web_session_token:'.$tokenHash, [
                'user_id' => $user->id,
                'redirect_path' => $redirectPath,
                'query' => $queryParams,
                'created_at' => now()->toISOString(),
                'expires_at' => now()->addSeconds($ttl)->getTimestamp(),
                'ip' => $request->ip(),
                // แอปที่ใส่รหัส 2 ชั้นตอนเข้าสู่ระบบแล้ว เปิดหน้าเว็บได้โดยไม่ต้องใส่ซ้ำ
                'two_factor' => \App\Services\TwoFactorService::tokenPassed($user),
            ], now()->addSeconds($ttl));

            $webUrl = rtrim(config('app.url'), '/').'/mobile-web-session?token='.$token;

            return response()->json([
                'success' => true,
                'message' => 'สร้าง session token สำเร็จ',
                'data' => [
                    'url' => $webUrl,
                    'expires_in' => $ttl,
                    'redirect_path' => $redirectPath,
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('Generate Web Session Token Error', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถสร้าง session token ได้',
            ], 500);
        }
    }
}
