<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LeadLock;
use App\Models\LineLoginLog;
use App\Models\LineOaSetting;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\RecruitCustomization;
use App\Models\Setting;
use App\Models\User;
use App\Rules\NotReservedEmailDomain;
use App\Services\LineService;
use App\Services\LineTokenService;
use App\Services\ManagementTreeService;
use App\Services\MlmBinaryService;
use App\Services\MlmUnilevelService;
use App\Services\ReferralShareService;
use App\Support\SignupIntent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    /**
     * แสดงฟอร์มสมัครสมาชิก
     *
     * รองรับทั้ง LINE Registration และ Standard Registration
     * - ถ้า require_line_registration = true: แสดงแค่ปุ่ม LINE + QR code
     * - ถ้า require_line_registration = false: แสดงฟอร์มสมัครปกติ + ตัวเลือก LINE
     *
     * @return \Illuminate\View\View
     */
    public function showRegistrationForm(Request $request)
    {
        // ดึงรหัสแนะนำจาก URL — ไม่มีใน URL ใช้รหัสจากลิงก์เชิญที่เพิ่งเปิด (🐛 2026-12-18 ผู้ชวนหายหลังล็อกอิน LINE รอบสอง)
        $referralCode = \App\Support\PendingReferral::resolve($request->query('ref'));

        // ค้นหาข้อมูลผู้แนะนำ
        $referrer = null;
        $referrerName = null;
        $referrerPicture = null;

        if (is_string($referralCode) && trim($referralCode) !== '') {
            // ลิงก์ที่พิมพ์รหัสแบบสั้นจากแอป (ไม่มี "MLM") ต้องขึ้นชื่อผู้แนะนำเหมือนรหัสเต็ม (2026-12-18)
            $referrerMember = MlmMember::where('member_code', ReferralShareService::fullMemberCode($referralCode))->first();
            if ($referrerMember) {
                $referrer = $referrerMember->user;
                if ($referrer) {
                    $referrerName = $referrer->name;
                    // ใช้ accessor ที่แปลงพาธเป็น URL เต็ม (เดิมส่งพาธดิบ เช่น avatars/x.webp → รูปไม่ขึ้น)
                    // ไม่มีรูปเลยจะได้รูปตัวอักษรย่อชื่อแทน
                    $referrerPicture = $referrer->profile_picture_url;
                }
            }
        }

        // ดึงชื่อ default sponsor (ถ้าไม่มี referral code)
        $defaultSponsorName = null;
        if (empty($referralCode)) {
            $defaultSponsorCode = Setting::get('default_sponsor_member_code');
            if ($defaultSponsorCode) {
                $defaultSponsorMember = MlmMember::where('member_code', $defaultSponsorCode)->first();
                if ($defaultSponsorMember) {
                    $defaultSponsorName = $defaultSponsorMember->user?->name;
                }
            }
        }

        return view('auth.register', [
            'referralCode' => $referralCode,
            'referrerName' => $referrerName,
            'referrerPicture' => $referrerPicture,
            'defaultSponsorName' => $defaultSponsorName,
            'signupRewards' => collect(), // ระบบรางวัลสมัครถูกลบแล้ว
        ]);
    }

    /**
     * Handle registration request
     */
    public function register(Request $request)
    {
        // Check if LINE registration is required
        $lineRequired = LineOaSetting::isRequired();
        $lineProfile = Session::get('line_temp_profile');

        if ($lineRequired && ! $lineProfile) {
            return redirect()->route('register')
                ->with('error', 'กรุณาเข้าสู่ระบบด้วย LINE ก่อนสมัครสมาชิก');
        }

        // Validate basic fields
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users', new NotReservedEmailDomain],
            'password' => ['required', 'confirmed', Password::defaults()],
            // ตรวจว่ารหัสมีจริงด้านล่างด้วย sponsorFromCode (รับ member_code + รหัสเก่าใน users.referral_code
            // และไม่นับสมาชิกที่ถูกลบ — เดิม exists:mlm_members ผ่านรหัสของสมาชิกที่ถูกลบ แล้วสมาชิกใหม่กลายเป็นรากไม่มีสายบน)
            'referral_code' => ['nullable', 'string', 'max:64'],
            // 🧭 (2026-12-17) ผู้บริโภค (ค่าเริ่มต้น) | นักธุรกิจ (ต่อเข้าผังผู้บริหารใต้ผู้แนะนำจริง)
            'member_type' => ['nullable', 'in:'.implode(',', MlmMember::TYPES)],
            // 🧭 (2026-12-20) อยากใช้ทำอะไร: ผู้ใช้ทั่วไป | ร้านค้า | ไรเดอร์ → บอกว่าสมัครเสร็จพาไปหน้าไหนต่อ
            'signup_intent' => ['nullable', 'in:'.implode(',', SignupIntent::ALL)],
        ];

        $validated = $request->validate($rules, [
            'member_type.in' => 'กรุณาเลือกประเภทสมาชิก: ผู้บริโภค หรือ นักธุรกิจ',
            'signup_intent.in' => 'กรุณาเลือกว่าจะใช้งานเป็น ผู้ใช้ทั่วไป ร้านค้า หรือ ไรเดอร์',
        ]);
        $memberType = $validated['member_type'] ?? MlmMember::TYPE_CONSUMER;

        $referralShare = app(ReferralShareService::class);
        $parentMember = null;
        $referralCode = trim((string) ($validated['referral_code'] ?? ''));
        if ($referralCode !== '') {
            $parentMember = $referralShare->sponsorFromCode($referralCode);
            if (! $parentMember) {
                throw ValidationException::withMessages([
                    'referral_code' => $referralShare->isBlockedCode($referralCode)
                        ? 'รหัสผู้แนะนำนี้ใช้สมัครไม่ได้แล้ว กรุณาใช้รหัสอื่น หรือเว้นว่างไว้'
                        : 'ไม่พบรหัสผู้แนะนำนี้ในระบบ กรุณาตรวจสอบรหัสอีกครั้ง',
                ]);
            }
        }

        // If LINE profile exists, check for duplicate LINE user
        if ($lineProfile) {
            $existingLineUser = User::where('line_user_id', $lineProfile['line_user_id'])->first();
            if ($existingLineUser) {
                Session::forget('line_temp_profile');

                return redirect()->route('login')
                    ->with('error', 'บัญชี LINE นี้ถูกใช้งานแล้ว กรุณาเข้าสู่ระบบ');
            }
        }

        // Create user with LINE info if available
        $userData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ] + self::newUserDefaults() + ($lineProfile ? self::lineProfileFields($lineProfile) : []);

        try {
            [$user, $mlmMember, $parentMember] = $this->createAccount($request, $userData, $lineProfile, $parentMember, $memberType);
        } catch (\Throwable $e) {
            \Log::error('Registration failed (user + MLM member rolled back)', [
                'email' => $validated['email'],
                'sponsor_id' => $parentMember?->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', 'เกิดข้อผิดพลาดในการสร้างบัญชี กรุณาลองใหม่อีกครั้ง');
        }

        // Log LINE registration if applicable (หลัง commit — ไม่ให้ข้อความ LINE ออกไปก่อนบัญชีถูกบันทึกจริง)
        if ($lineProfile) {
            LineLoginLog::logAction(
                $lineProfile['line_user_id'],
                'register',
                $user->id,
                [
                    'display_name' => $lineProfile['line_display_name'],
                    'member_code' => $mlmMember->member_code,
                    'sponsor_id' => $parentMember?->id,
                ]
            );

            // Send LINE welcome message
            try {
                app(LineService::class)->sendRegistrationSuccessMessage($user);
            } catch (\Exception $e) {
                \Log::error('Failed to send LINE registration message', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // Clear LINE temp profile from session
            Session::forget('line_temp_profile');
        }
        Session::forget('line_login_referral');
        \App\Support\PendingReferral::forget();

        // Log the user in
        Auth::login($user);

        // Regenerate session เพื่อป้องกัน session fixation + สร้าง CSRF token ใหม่
        $request->session()->regenerate();

        // ส่งไปเพิ่มเพื่อน LINE OA ตามที่มาของการสมัคร
        $addFriendUrl = $this->getAddFriendRedirectUrl($request);
        if ($addFriendUrl) {
            return redirect($addFriendUrl)
                ->with('success', 'ลงทะเบียนสำเร็จ! กดเพิ่มเพื่อน LINE เพื่อเริ่มใช้งาน');
        }

        // เข้าแดชบอร์ดทันที + แนบปุ่มเพิ่มเพื่อน LINE OA ของ Thaiprompt (หน้า home แสดงการ์ดให้กด)
        // ใช้ basicId จริงจาก Messaging token — ไม่ใช่ OA ที่ผูกกับ Login channel (ซึ่งตอนนี้เป็นของจันทรา)
        // 🧭 เลือกร้านค้า/ไรเดอร์ไว้ → พาไปหน้ายื่นขอเปิดร้าน / ใบสมัครไรเดอร์ต่อเลย ไม่ต้องหาเมนูเอง
        $intent = $validated['signup_intent'] ?? null;
        app(\App\Services\Classroom\ClassroomFirstVisit::class)->rememberIntent($user, $intent);
        $nextStep = SignupIntent::nextStepPath($intent);
        $redirect = ($nextStep ? redirect($nextStep) : redirect()->route('user.home'))
            ->with('success', SignupIntent::welcomeMessage($intent) ?? 'ลงทะเบียนสำเร็จ! ยินดีต้อนรับสู่ระบบสายงาน');

        $oaAddFriendUrl = app(LineService::class)->getOaAddFriendUrl();
        if ($oaAddFriendUrl) {
            $redirect->with('line_add_friend_url', $oaAddFriendUrl);
        }

        return $redirect;
    }

    /**
     * ค่าตั้งต้นของบัญชีใหม่ (role + ธีม) — ใช้ร่วมกันระหว่างฟอร์มสมัครและสมัครด้วย LINE กดครั้งเดียว
     *
     * ⚠️ บังคับใช้ Arrow X Theme v.3 โหมด Classic สำหรับ User ใหม่
     */
    public static function newUserDefaults(): array
    {
        return [
            'role' => 'user',
            'menu_theme_preference' => 'arrow-x',
            'arrow_x_mode' => 'classic',
            'theme_settings' => [
                'glassOpacity' => 0,
                'glassBlur' => 0,
                'borderOpacity' => 30,
                'shadowIntensity' => 50,
                'glowIntensity' => 60,
                'textShadow' => true,
                'animationSpeed' => 500,
                'hoverScale' => 105,
                'cardRoundness' => 16,
                'buttonRoundness' => 12,
                'primaryHue' => 260,
                'accentHue' => 340,
                'contrast' => 100,
                'backdropSaturate' => 100,
                'perspectiveDepth' => 1000,
            ],
        ];
    }

    /**
     * ข้อมูล LINE ที่บันทึกลงบัญชีใหม่ (ไม่รวม access token — token เก็บแบบเข้ารหัสแยกใน createAccount)
     *
     * @param  array{line_user_id: string, line_display_name: ?string, line_picture_url: ?string}  $lineProfile
     */
    public static function lineProfileFields(array $lineProfile): array
    {
        $fields = [
            'line_user_id' => $lineProfile['line_user_id'],
            'line_display_name' => $lineProfile['line_display_name'] ?? null,
            'line_picture_url' => $lineProfile['line_picture_url'] ?? null,
            'line_linked_at' => now(),
            'line_verified' => true,
        ];

        // ใช้รูป LINE เป็นรูปโปรไฟล์
        if (! empty($lineProfile['line_picture_url'])) {
            $fields['profile_picture'] = $lineProfile['line_picture_url'];
        }

        return $fields;
    }

    /**
     * สร้าง user + สมาชิก MLM ใน transaction เดียว (ฟอร์มสมัคร และสมัครด้วย LINE กดครั้งเดียว ใช้ตัวนี้ตัวเดียว)
     *
     * 🐛 Fix 2026-12-16: เดิมสร้าง user ก่อนเปิด transaction → สร้างสมาชิกล้มแล้วเหลือ user ไม่มีสมาชิก
     * (อีเมล/LINE ถูกจอง สมัครใหม่ไม่ได้ ผู้แนะนำหาย และค่าบริหารสายงานของออเดอร์คนนี้เข้ากระเป๋ากลางทั้งหมด)
     *
     * @param  array  $userData  ฟิลด์ของ users (newUserDefaults + ชื่อ/อีเมล/รหัสผ่าน + ข้อมูล LINE)
     * @param  array|null  $lineProfile  มี line_access_token → เก็บแบบเข้ารหัส
     * @param  MlmMember|null  $parentMember  ผู้แนะนำ — null = ผู้แนะนำตั้งต้นตัวเดียวกับทุกช่องทาง
     * @param  string|null  $memberType  ผู้บริโภค | นักธุรกิจ (null = ผู้บริโภค)
     * @return array{0: User, 1: MlmMember, 2: MlmMember|null} [user, สมาชิก MLM, ผู้แนะนำที่ใช้จริง]
     *
     * @throws \Throwable ล้มทั้งก้อน (rollback) — ผู้เรียกจัดการข้อความเอง
     */
    public function createAccount(Request $request, array $userData, ?array $lineProfile, ?MlmMember $parentMember, ?string $memberType): array
    {
        return DB::transaction(function () use ($request, $userData, $lineProfile, $parentMember, $memberType) {
            $user = User::create($userData);

            // ⚠️ CRITICAL: ตั้งค่า role หลัง create เพราะ role อยู่ใน guarded
            // ถ้าไม่ตั้งค่า role จะเป็น null ใน memory ทำให้ middleware role:user fail
            $user->role = 'user';
            $user->save();

            // เก็บ LINE access token แบบเข้ารหัส
            if ($lineProfile && ! empty($lineProfile['line_access_token'])) {
                app(LineTokenService::class)->storeAccessToken($user, $lineProfile['line_access_token']);
            }

            // ไม่มีรหัสผู้แนะนำ → ผู้แนะนำตั้งต้นตัวเดียวกับทุกช่องทาง (ค่าตั้งค่า default_sponsor_member_code → Super Admin)
            $parentMember ??= app(ReferralShareService::class)->defaultSponsor();

            $mlmMember = $this->createMlmMember($request, $user, $parentMember);

            // เลือกนักธุรกิจ → ต่อเข้าผังผู้บริหารใต้ผู้แนะนำจริง (ไม่ใช่นักธุรกิจ → ไล่ขึ้นหานักธุรกิจคนแรก → รากกลาง)
            $mlmMember = app(ManagementTreeService::class)->applySignupChoice($mlmMember, $memberType);

            return [$user, $mlmMember, $parentMember];
        });
    }

    /**
     * สร้างสมาชิก MLM ของ user ใหม่ใต้ผู้แนะนำ (เรียกใน transaction ของ register)
     *
     * - original_sponsor_id = คนที่เป็นเจ้าของรหัส (ค่าแนะนำตรง)
     * - unilevel_sponsor_id = ตำแหน่งในผัง (อาจล้นลงไปใต้คนอื่นตามกติกาความกว้าง) — ผังผู้บริโภคไล่สายจากคอลัมน์นี้ (ผังผู้บริหารใช้ management_sponsor_id — ManagementTreeService)
     * - $sponsor = null เกิดได้เฉพาะระบบที่ยังไม่มีสมาชิกเลย (สมาชิกคนแรกเป็นราก)
     */
    protected function createMlmMember(Request $request, User $user, ?MlmMember $sponsor): MlmMember
    {
        // Get default MLM plan
        $defaultPlan = \App\Models\MlmPlan::where('is_default', true)->first()
            ?? \App\Models\MlmPlan::first(); // Fallback to any plan

        // ⚠️ CRITICAL: ถ้าไม่มี MlmPlan ให้สร้างอันใหม่ เพราะ mlm_members.mlm_plan_id เป็น NOT NULL
        if (! $defaultPlan) {
            $defaultPlan = \App\Models\MlmPlan::create([
                'name' => 'Default Plan',
                'name_th' => 'แผนมาตรฐาน',
                'slug' => 'default-plan',
                'description' => 'Default commission plan',
                'description_th' => 'แผนคอมมิชชันมาตรฐาน',
                'type' => 'hybrid',
                'is_active' => true,
                'is_default' => true,
                'color' => '#6366f1',
                'icon' => 'fa-crown',
                'sort_order' => 1,
                'joining_fee' => 0,
                'requires_joining_fee' => false,
            ]);
            \Log::info('Created default MlmPlan automatically during registration');
        }

        // หาตำแหน่งใน Unilevel Tree (รองรับ width/depth limits และ spillover)
        $unilevelPlacement = $this->findUnilevelPlacementForMember($sponsor);

        $mlmMember = MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $defaultPlan->id,
            'original_sponsor_id' => $sponsor?->id,
            'unilevel_sponsor_id' => $unilevelPlacement['sponsor_id'],
            'unilevel_level' => $unilevelPlacement['level'],
            'unilevel_path' => $unilevelPlacement['path'],
            'binary_sponsor_id' => $sponsor?->id,
            'member_code' => MlmMember::generateMemberCode(),
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now(),
        ]);

        if ($sponsor) {
            // total_direct_referrals นับที่ผู้แนะนำตรง (original_sponsor) ไม่ใช่ตำแหน่งที่ล้นลงไป
            $sponsor->increment('total_direct_referrals');

            // บันทึกผู้ชวนไว้ที่ users.sponsor_id ด้วย (ReferralShareService ใช้ซ่อมสายถ้าสมาชิกหาย)
            if ($sponsor->user_id && (int) $sponsor->user_id !== (int) $user->id) {
                $user->forceFill(['sponsor_id' => $sponsor->user_id])->save();
            }
        }

        // จัดวางใน Binary Tree (ใช้การจัดวางที่ตั้งค่าได้แบบเดิม)
        $this->placeMemberInBinaryTree($mlmMember, $sponsor);

        // Handle Recruit Page Lead Conversion Tracking
        $this->handleLeadConversion($request, $sponsor, $mlmMember);

        return $mlmMember;
    }

    /**
     * หาตำแหน่งใน Unilevel Tree สำหรับสมาชิกใหม่
     *
     * รองรับ width/depth limits และ auto spillover:
     * - ถ้าผู้แนะนำมีลูกตรงถึง max_width แล้ว → ล้นไปชั้นถัดไปอัตโนมัติ
     * - ใช้ BFS เพื่อเติมเต็มชั้นก่อนไปชั้นถัดไป
     *
     * @param  MlmMember|null  $sponsor  ผู้แนะนำที่ลูกค้าใช้รหัส
     * @return array ['sponsor_id' => int, 'level' => int, 'path' => string]
     */
    protected function findUnilevelPlacementForMember(?MlmMember $sponsor): array
    {
        // ถ้าไม่มี sponsor → คืนค่าเริ่มต้น
        if (! $sponsor) {
            return [
                'sponsor_id' => null,
                'level' => 1,
                'path' => '/',
            ];
        }

        try {
            $unilevelService = new MlmUnilevelService;
            $placement = $unilevelService->findUnilevelPlacement($sponsor);

            if ($placement) {
                \Log::info('Unilevel placement found', [
                    'original_sponsor_id' => $sponsor->id,
                    'actual_sponsor_id' => $placement['sponsor_id'],
                    'level' => $placement['level'],
                    'is_spillover' => $placement['sponsor_id'] !== $sponsor->id,
                ]);

                return $placement;
            }
        } catch (\Exception $e) {
            \Log::error('Unilevel placement error', [
                'sponsor_id' => $sponsor->id,
                'error' => $e->getMessage(),
            ]);
        }

        // Fallback: วางเป็นลูกตรงของ sponsor เดิม
        return [
            'sponsor_id' => $sponsor->id,
            'level' => $sponsor->unilevel_level + 1,
            'path' => $sponsor->unilevel_path.'/'.$sponsor->id,
        ];
    }

    /**
     * จัดวางสมาชิกใหม่ใน Binary Tree
     *
     * ใช้ algorithm ตาม auto_placement_strategy ที่ตั้งค่าไว้:
     * - fill_level: เรียงเต็มชั้นก่อนไปชั้นถัดไป (BFS - Breadth First Search)
     * - balanced: วางในขาที่มีสมาชิกน้อยกว่า
     * - weak_leg: วางในขาที่มี PV น้อยกว่า
     * - left_first: วางซ้ายก่อนขวา
     * - right_first: วางขวาก่อนซ้าย
     *
     * @param  MlmMember  $newMember  สมาชิกใหม่
     * @param  MlmMember|null  $sponsor  ผู้แนะนำ (sponsor)
     */
    protected function placeMemberInBinaryTree(MlmMember $newMember, ?MlmMember $sponsor): void
    {
        // ตรวจสอบว่าเปิดใช้การจัดวาง Binary อัตโนมัติหรือไม่
        $autoPlaceOnRegister = MlmGlobalSetting::get('binary_auto_place_on_register', true);

        if (! $autoPlaceOnRegister || ! $sponsor) {
            return;
        }

        try {
            // 🐛 Fix 2026-07-24: ใช้ placeNewMember (ศูนย์กลาง) แทนโค้ด placement เดิม
            // เดิมถ้า placement คืน null (depth เต็ม) จะ return เฉยๆ → สมาชิกหลุดผัง binary
            // placeNewMember มี fallback BFS + retry กัน race + อัพเดทสถิติครบในตัว
            $binaryService = new MlmBinaryService;
            $result = $binaryService->placeNewMember($newMember, $sponsor);

            if (! $result) {
                \Log::warning('Binary placement failed - no position found (หลัง fallback)', [
                    'member_id' => $newMember->id,
                    'sponsor_id' => $sponsor->id,
                ]);
            }
        } catch (\Exception $e) {
            // Log error แต่ไม่ให้กระทบการสมัครสมาชิก
            \Log::error('Binary placement error', [
                'member_id' => $newMember->id,
                'sponsor_id' => $sponsor->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * จัดการ Lead Conversion Tracking จากหน้า Recruit
     *
     * เมื่อผู้ใช้สมัครสมาชิกผ่านหน้า Recruit จะทำการ:
     * - Mark LeadLock เป็น "converted"
     * - Increment total_conversions ของ RecruitCustomization
     * - Update conversion rate
     *
     * @param  MlmMember|null  $parentMember  แม่ทีมที่แนะนำ
     * @param  MlmMember  $newMember  สมาชิกใหม่ที่สมัคร
     */
    protected function handleLeadConversion(Request $request, ?MlmMember $parentMember, MlmMember $newMember): void
    {
        try {
            // สร้าง visitor identifier แบบเดียวกับ RecruitController
            $visitorIdentifier = hash('sha256', $request->ip().'|'.($request->userAgent() ?? ''));

            // หา LeadLock ที่ active สำหรับ visitor นี้
            $leadLock = LeadLock::getActiveLock($visitorIdentifier);

            if ($leadLock) {
                // Mark LeadLock as converted
                $leadLock->markAsConverted($newMember->id);

                // Increment conversions ของ RecruitCustomization
                if ($leadLock->teamLeader) {
                    $customization = RecruitCustomization::where('user_id', $leadLock->team_leader_id)->first();
                    if ($customization) {
                        $customization->incrementConversions();
                    }
                }

                \Log::info('Lead conversion tracked successfully', [
                    'lead_lock_id' => $leadLock->id,
                    'team_leader_id' => $leadLock->team_leader_id,
                    'new_member_id' => $newMember->id,
                    'visitor_identifier' => $visitorIdentifier,
                ]);
            }

        } catch (\Exception $e) {
            // Don't fail registration if conversion tracking fails
            \Log::error('Failed to track lead conversion', [
                'error' => $e->getMessage(),
                'new_member_id' => $newMember->id,
                'parent_member_id' => $parentMember?->id,
            ]);
        }
    }

    /**
     * ดึง URL เพิ่มเพื่อน LINE OA ตามที่มาของการสมัคร
     *
     * @return string|null URL สำหรับ redirect ไปเพิ่มเพื่อน LINE หรือ null ถ้าไม่มี
     */
    public function getAddFriendRedirectUrl(Request $request): ?string
    {
        // ถ้ามาจากหน้าตลาดไทยพร้อม → ส่งไปเพิ่มเพื่อน LINE ตลาดไทยพร้อม
        $origin = $request->session()->pull('register_origin', null);
        if ($origin === 'taladsod') {
            // ตลาดไทยพร้อมใช้ Messaging channel เดียวกับ Thaiprompt Online → ถ้าไม่ได้ตั้ง env ให้ใช้ basicId จริงจาก API
            $url = config('services.line.fresh_market_add_friend_url')
                ?: app(LineService::class)->getOaAddFriendUrl();

            return $url ?: null;
        }

        // สมัครปกติ → เข้าแดชบอร์ดทันที (2026-12-17)
        // การเพิ่มเพื่อน OA ทำบนหน้ายินยอมของ LINE Login แล้ว (bot_prompt) ไม่ต้องพาออกนอกเว็บอีก
        // เดิมพาไป LINE_THAIPROMPT_ADD_FRIEND_URL (@thaiprompt) ซึ่งบน LINE ตอบ 404 — ผู้ใช้ค้างนอกเว็บ ไม่ถึงแดชบอร์ด
        return null;
    }
}
