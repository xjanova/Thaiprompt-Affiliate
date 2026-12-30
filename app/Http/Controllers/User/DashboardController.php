<?php

namespace App\Http\Controllers\User;

use App\Helpers\MlmRetentionHelper;
use App\Http\Controllers\Controller;
use App\Models\VendorStore;
use App\Rules\NotReservedEmailDomain;
use App\Services\AccountEmailChangeService;
use App\Services\Analytics\MemberIncome;
use App\Services\IdCardService;
use App\Services\ImageUploadService;
use App\Services\RiderAccountService;
use App\Services\Security\AccountPassword;
use App\Support\AccountEmail;
use App\Support\GpPayoutLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class DashboardController extends Controller
{
    /**
     * แสดงหน้า Dashboard ของ User
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $user = Auth::user();

        // ===============================================
        // 1. ข้อมูลพื้นฐาน
        // ===============================================

        // ดึงข้อมูล MLM member ของ user
        $mlmMember = $user->mlmMembers()->first();

        // ===============================================
        // 2. สถิติ Wallet
        // ===============================================

        // ⚠️ ยอดจริงอยู่ที่ตาราง wallets — users ไม่มีคอลัมน์ wallet_balance
        //    (เดิมอ่าน $user->wallet_balance ได้ null ตลอด → ยอดเงินขึ้น ฿0 ให้ทุกคน)
        //    ไม่สร้างกระเป๋าให้ตอนเปิดหน้า — ยังไม่มีก็แสดง 0 ไปก่อน
        $walletBalance = (float) ($user->wallet?->balance ?? 0);

        // ===============================================
        // 3. รายได้จากการแนะนำและดูแลทีม (ทุกแหล่ง — นิยามอยู่ที่ MemberIncome)
        // ===============================================

        $income = app(MemberIncome::class);
        $incomeMonth = $income->month($user);
        $lifetime = $income->totals($user);

        $pendingCommission = $lifetime['pending'];
        $totalEarnings = $lifetime['earned'];
        $thisMonthCommission = $incomeMonth['now']['earned'];

        // null = เดือนก่อนยังไม่มีรายได้ให้เทียบ (เดิมขึ้น +100% เสมอ)
        $commissionGrowth = $incomeMonth['change'];

        // ===============================================
        // 4. สถิติ Referrals / Team
        // ===============================================

        // คนที่แนะนำตรง (ไม่ใช่ทั้งทีม) · "ใช้งานอยู่" เดิมนับทุกคนเพราะธงที่ใช้เป็นจริงตั้งแต่สมัคร จึงเอาออก
        $totalReferrals = $mlmMember ? ($mlmMember->total_direct_referrals ?? 0) : 0;

        // Referrals เดือนนี้
        $thisMonthReferrals = 0;
        $lastMonthReferrals = 0;

        if ($mlmMember) {
            $thisMonthReferrals = $mlmMember->directReferrals()
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->count();

            $lastMonthReferrals = $mlmMember->directReferrals()
                ->whereYear('created_at', now()->subMonthNoOverflow()->year)
                ->whereMonth('created_at', now()->subMonthNoOverflow()->month)
                ->count();
        }

        // อัตราการเติบโตของ referrals
        $referralsGrowth = 0;
        if ($lastMonthReferrals > 0) {
            $referralsGrowth = (($thisMonthReferrals - $lastMonthReferrals) / $lastMonthReferrals) * 100;
        } elseif ($thisMonthReferrals > 0) {
            $referralsGrowth = 100;
        }

        // ===============================================
        // 5. Rank System
        // ===============================================

        $currentRank = $user->currentRank;
        $nextRank = null;
        $rankProgress = 0;
        $pointsNeeded = 0;

        if ($currentRank) {
            // หา rank ถัดไป
            $nextRank = \App\Models\Rank::where('level', '>', $currentRank->level)
                ->where('is_active', true)
                ->orderBy('level', 'asc')
                ->first();

            if ($nextRank) {
                $currentPoints = $user->rank_points ?? 0;
                $currentRankPoints = $currentRank->min_points ?? 0;
                $nextRankPoints = $nextRank->min_points ?? 0;

                $totalPointsNeeded = $nextRankPoints - $currentRankPoints;
                $pointsProgress = max(0, $currentPoints - $currentRankPoints);

                $rankProgress = $totalPointsNeeded > 0
                    ? min(100, ($pointsProgress / $totalPointsNeeded) * 100)
                    : 0;

                $pointsNeeded = max(0, $nextRankPoints - $currentPoints);
            }
        } else {
            // ยังไม่มี rank - หา rank แรก
            $nextRank = \App\Models\Rank::where('is_active', true)
                ->orderBy('level', 'asc')
                ->first();

            if ($nextRank) {
                $currentPoints = $user->rank_points ?? 0;
                $nextRankPoints = $nextRank->min_points ?? 0;

                $rankProgress = $nextRankPoints > 0
                    ? min(100, ($currentPoints / $nextRankPoints) * 100)
                    : 0;

                $pointsNeeded = max(0, $nextRankPoints - $currentPoints);
            }
        }

        // ขั้นระดับทั้งหมด — ใช้วาดแถบขั้นบนการ์ดระดับสมาชิก
        $rankLadder = \App\Models\Rank::where('is_active', true)
            ->orderBy('level', 'asc')
            ->get(['id', 'level', 'name', 'name_th']);

        // ===============================================
        // 6. กิจกรรมล่าสุด (Recent Activity)
        // ===============================================

        // ⚠️ MlmCommission ไม่มี relation ชื่อ mlmMember (มีแค่ member / fromMember)
        //    เดิม ->with('mlmMember.user') ทำให้หน้านี้ 500 ทันทีที่ผู้ใช้มีคอมมิชชั่นสักรายการ
        //    รายการนี้ไม่ได้ใช้ข้อมูล relation เลย จึงไม่ต้อง eager load
        $recentActivities = $user->mlmCommissions()
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($commission) {
                return [
                    'type' => 'commission',
                    'status' => $commission->status,
                    'amount' => $commission->commission_amount,
                    'commission_type' => $commission->type ?? 'general',
                    'created_at' => $commission->created_at,
                ];
            });

        // ===============================================
        // 7. ข้อมูลกราฟ - รายได้ 12 เดือนย้อนหลัง
        // ===============================================

        $monthlyIncome = $income->monthly($user);
        $chartValues = array_values($monthlyIncome);
        $chartLabels = array_map(fn (string $month) => Carbon::parse($month.'-01')->locale('th')->translatedFormat('M Y'), array_keys($monthlyIncome));

        // ===============================================
        // 8. สถิติสำหรับการ์ด (Stats Cards)
        // ===============================================

        $stats = [
            'wallet_balance' => (float) $walletBalance,

            'pending_commission' => (float) $pendingCommission,

            'total_referrals' => (int) $totalReferrals,
            'referrals_change' => round($referralsGrowth, 1),

            'rank_points' => (int) ($user->rank_points ?? 0),
            'points_change' => 0, // TODO: คำนวณจากประวัติ

            'total_earnings' => (float) $totalEarnings,
        ];

        // ===============================================
        // 9. ข้อมูลกราฟสำหรับ frontend
        // ===============================================

        $chartData = [
            'labels' => $chartLabels,
            'values' => $chartValues,
        ];

        // ===============================================
        // 10. Commission ล่าสุดสำหรับแสดงในตาราง
        // ===============================================

        $recentCommissions = $user->mlmCommissions()
            ->with('fromMember.user')
            ->latest()
            ->limit(5)
            ->get();

        // ===============================================
        // 11. ข้อมูล KYC สำหรับแจ้งเตือน
        // ===============================================

        // ตรวจสอบ KYC status จาก KycVerification record (ข้อมูลที่ถูกต้องที่สุด)
        // 🪪 (2026-10-04) ไม่นับรอบ AI eKYC ที่ทำค้าง (draft) / ให้ถ่ายใหม่ (retake) / คำขอที่ถูกแทนแล้ว (superseded)
        //    ไม่งั้นการ sync ด้านล่างจะทับสถานะจริง (เช่น pending ของคำขอแบบเดิม) เป็น not_submitted
        $latestKyc = \App\Models\KycVerification::where('user_id', $user->id)
            ->whereNotIn('status', [\App\Models\KycVerification::STATUS_RETAKE, \App\Models\KycVerification::STATUS_SUPERSEDED])
            ->where(function ($q) {
                $q->where('method', '!=', \App\Models\KycVerification::METHOD_EKYC)
                    ->orWhereNull('method')
                    ->orWhere('status', '!=', 'draft');
            })
            ->latest()
            ->first();

        // กำหนด kycStatus จาก KycVerification หรือ User
        if ($latestKyc) {
            $kycStatus = $latestKyc->status; // draft, pending, approved, rejected

            // ⚠️ ถ้า status เป็น 'draft' ให้แสดงเป็น 'not_submitted' (ยังไม่ได้ส่งเอกสารครบ)
            // เพราะ 'draft' หมายถึงกำลัง upload รูปอยู่ ยังไม่ submit
            $displayStatus = ($kycStatus === 'draft') ? 'not_submitted' : $kycStatus;

            // Sync kyc_status ถ้าไม่ตรงกัน (แก้ไขข้อมูลเก่าที่ไม่ได้ถูก sync)
            // ⚠️ ไม่ sync 'draft' เพราะ users.kyc_status ไม่รองรับค่านี้
            $validStatuses = ['pending', 'approved', 'rejected', 'not_submitted'];
            if (in_array($displayStatus, $validStatuses) && $user->kyc_status !== $displayStatus) {
                $user->forceFill(['kyc_status' => $displayStatus])->save();
            }

            // ใช้ displayStatus สำหรับแสดงผล
            $kycStatus = $displayStatus;
        } else {
            $kycStatus = $user->kyc_status ?? 'not_submitted';
        }

        // ===============================================
        // 12. สถานะรักษายอด (Volume Retention)
        // ===============================================

        $retentionStatus = $mlmMember
            ? MlmRetentionHelper::getRetentionStatus($mlmMember)
            : null;

        // ===============================================
        // 13. ลิงก์ชวนเพื่อน (ชุดเดียวกับ MlmDashboardController::referral)
        // ===============================================

        // หน้าสมัครแบบบังคับเพิ่มเพื่อน LINE OA — อ่าน ?ref= เป็น member_code เพื่อผูกผู้แนะนำ
        $referralUrl = ($mlmMember && $mlmMember->member_code && \Illuminate\Support\Facades\Route::has('line.registration.register'))
            ? route('line.registration.register', ['ref' => $mlmMember->member_code])
            : null;

        // ===============================================
        // 14. บัตรสมาชิก + บัตรไรเดอร์ (เฉพาะที่อนุมัติแล้ว)
        // ===============================================

        // บัตรมีปัญหาต้องไม่ทำให้แดชบอร์ดล่ม — null = หน้าแสดงชื่อกับรหัสแทนรูปบัตร
        $idCards = app(IdCardService::class);
        $rider = app(RiderAccountService::class)->findForUser($user);
        $memberCard = rescue(fn () => $idCards->memberBundle($user));
        $riderCard = $rider?->status === 'approved' ? rescue(fn () => $idCards->riderBundle($rider)) : null;
        $cardFontsUrl = $idCards->fontsUrl();

        // ===============================================
        // Return View พร้อมข้อมูลทั้งหมด
        // ===============================================

        return view('user.dashboard', compact(
            // User & MLM Member
            'user',
            'mlmMember',

            // Wallet
            'walletBalance',

            // Commission
            'pendingCommission',
            'incomeMonth',
            'totalEarnings',
            'thisMonthCommission',
            'commissionGrowth',

            // Referrals
            'totalReferrals',
            'referralsGrowth',
            'thisMonthReferrals',
            'referralUrl',

            // Rank
            'currentRank',
            'nextRank',
            'rankProgress',
            'pointsNeeded',
            'rankLadder',

            // Activities
            'recentActivities',
            'recentCommissions',

            // Charts & Stats
            'stats',
            'chartData',

            // บัตร
            'memberCard',
            'riderCard',
            'cardFontsUrl',

            // KYC
            'kycStatus',

            // Retention
            'retentionStatus'
        ));
    }

    /**
     * แสดงหน้า Home แบบ App-Like Interface
     *
     * หน้าหลักหลังล็อกอินที่มี Hub Navigation Cards
     * เหมือนกับ mobile app
     *
     * @return \Illuminate\View\View
     */
    public function home()
    {
        $user = Auth::user();

        // ===============================================
        // 1. ข้อมูล Wallet
        // ===============================================
        // ⚠️ ยอดจริงอยู่ที่ตาราง wallets — users ไม่มีคอลัมน์ wallet_balance
        //    (เดิมอ่าน $user->wallet_balance ได้ null ตลอด → ยอดเงินขึ้น ฿0 ให้ทุกคน)
        //    ไม่สร้างกระเป๋าให้ตอนเปิดหน้า — ยังไม่มีก็แสดง 0 ไปก่อน
        $walletBalance = (float) ($user->wallet?->balance ?? 0);

        // รายได้เดือนนี้เทียบเดือนก่อนถึงวันเดียวกัน (null = เดือนก่อนยังไม่มีรายได้ให้เทียบ)
        $income = app(MemberIncome::class);
        $incomeMonth = $income->month($user);

        // ===============================================
        // 2. ข้อมูล Commission & Referrals
        // ===============================================
        $pendingCommission = $income->totals($user)['pending'];

        $mlmMember = $user->mlmMembers()->first();
        $totalReferrals = $mlmMember ? ($mlmMember->total_direct_referrals ?? 0) : 0;

        // ===============================================
        // 3. Notifications
        // ===============================================
        $unreadNotifications = $user->unreadNotifications()->count();

        // ===============================================
        // 4. Hub Items (8 รายการ)
        // ===============================================
        // 🤖 การ์ด AI Bot เห็นเฉพาะคนที่ซื้อแพ็กเกจที่มีบอท (กติกาเดียวกับเมนู)
        $hubs = array_values(array_filter(
            $this->getHubItems(),
            fn (array $hub) => $hub['id'] !== 'aibot' || VendorStore::userHasBotPackage($user)
        ));

        // ===============================================
        // 5. กิจกรรมล่าสุด (5 รายการ)
        // ===============================================
        $recentActivities = $user->mlmCommissions()
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($commission) {
                return [
                    'type' => 'commission',
                    'status' => $commission->status,
                    'amount' => $commission->commission_amount,
                    'description' => $commission->description ?? 'คอมมิชชั่น',
                    'created_at' => $commission->created_at,
                ];
            });

        return view('user.home', compact(
            'user',
            'mlmMember',
            'walletBalance',
            'incomeMonth',
            'pendingCommission',
            'totalReferrals',
            'unreadNotifications',
            'hubs',
            'recentActivities'
        ));
    }

    /**
     * สร้างรายการ Hub Items ทั้งหมด (index() เป็นคนกรองการ์ดที่ต้องมีแพ็กเกจออก)
     */
    private function getHubItems(): array
    {
        return [
            // 1. ช้อปปิ้ง & บริการ
            [
                'id' => 'shopping',
                'icon' => '🛒',
                'title' => 'ช้อปปิ้ง & บริการ',
                'subtitle' => 'สั่งอาหาร, จองโรงแรม, E-commerce',
                'route' => route('user.services.index'),
                'gradient_start' => '#F59E0B',
                'gradient_end' => '#EF4444',
                'badge' => null,
            ],
            // 2. กระเป๋าเงิน
            [
                'id' => 'wallet',
                'icon' => '💰',
                'title' => 'กระเป๋าเงิน',
                'subtitle' => 'เติมเงิน, ถอนเงิน, โอนเงิน',
                'route' => route('user.wallet.index'),
                'gradient_start' => '#10B981',
                'gradient_end' => '#059669',
                'badge' => null,
            ],
            // 3. ลงทุน & Trade
            [
                'id' => 'invest',
                'icon' => '📈',
                'title' => 'ลงทุน & Trade',
                'subtitle' => 'Crypto, TPIX Token, Staking',
                'route' => route('user.crypto-wallet.index'),
                'gradient_start' => '#3B82F6',
                'gradient_end' => '#1D4ED8',
                'badge' => null,
            ],
            // 4. MLM & Affiliate
            [
                'id' => 'mlm',
                'icon' => '🤝',
                'title' => 'Network & Affiliate',
                'subtitle' => 'Commission, Referral, Team',
                'route' => route('user.mlm.dashboard'),
                'gradient_start' => '#8B5CF6',
                'gradient_end' => '#6D28D9',
                'badge' => 'HOT',
            ],
            // 5. เป็นไรเดอร์
            [
                'id' => 'rider',
                'icon' => '🚴',
                'title' => 'เป็นไรเดอร์',
                'subtitle' => 'รับงานส่งของ, บริการ',
                'route' => '#',
                'gradient_start' => '#06B6D4',
                'gradient_end' => '#0891B2',
                'badge' => 'เร็วๆ นี้',
            ],
            // 6. AI Bot
            [
                'id' => 'aibot',
                'icon' => '🤖',
                'title' => 'AI Bot',
                'subtitle' => 'LINE Bot, Chatbot, Automation',
                'route' => route('chatbot.index'),
                'gradient_start' => '#EC4899',
                'gradient_end' => '#BE185D',
                'badge' => 'NEW',
            ],
            // 7. Academy
            [
                'id' => 'academy',
                'icon' => '🎓',
                'title' => 'Academy',
                'subtitle' => 'เรียนรู้, หลักสูตร, Certificate',
                'route' => '#',
                'gradient_start' => '#14B8A6',
                'gradient_end' => '#0D9488',
                'badge' => 'เร็วๆ นี้',
            ],
        ];
    }

    /**
     * แสดงหน้าโปรไฟล์ของ User
     *
     * @return \Illuminate\View\View
     */
    public function profile(AccountEmailChangeService $emailChange)
    {
        $user = Auth::user();

        // วิธียืนยันเมื่อเปลี่ยนอีเมล (รหัสผ่าน/รหัสทางอีเมลเดิม หรือ รหัสทางอีเมลใหม่) — ฟอร์มแสดงช่องตามนี้
        $emailChangeMode = $emailChange->mode($user);
        $emailIsReal = AccountEmail::isDeliverable($user->email);
        $currentEmailMasked = $emailIsReal ? AccountEmail::mask((string) $user->email) : null;
        $emailNeedsConfirm = $emailChange->needsOwnerConfirm($user);

        return view('user.profile', compact('user', 'emailChangeMode', 'emailIsReal', 'currentEmailMasked', 'emailNeedsConfirm'));
    }

    /**
     * อัปเดตโปรไฟล์ของ User
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateProfile(Request $request, ImageUploadService $imageUploadService, AccountEmailChangeService $emailChange)
    {
        $user = Auth::user();

        // 🔒 (2026-10-29) เปลี่ยนอีเมล = ต้องยืนยันตัวตน (ดู AccountEmailChangeService)
        $oldEmail = (string) $user->email;
        $emailMode = $emailChange->mode($user);
        $emailChanging = $emailChange->isChange($user, $request->input('email'));

        $emailRules = ['bail', 'required', 'email', 'max:255', 'unique:users,email,'.$user->id];
        // กันตั้งอีเมลโดเมนสงวน/อีเมลระบบเฉพาะตอนเปลี่ยน — บัญชี LINE/FB ที่ระบบตั้งอีเมลให้ ต้องแก้ชื่อ/เบอร์ได้โดยไม่ถูกบังคับเปลี่ยนอีเมล
        if ($emailChanging) {
            $emailRules[] = new NotReservedEmailDomain;
            $emailRules[] = AccountEmail::deliverableRule();
        }

        $rules = [
            // ข้อมูลส่วนตัว
            'name' => ['required', 'string', 'max:255'],
            'email' => $emailRules,
            'phone' => ['nullable', 'string', 'regex:/^(\+66|66|0)[0-9]{9}$/'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:male,female,other,prefer_not_to_say'],

            // ที่อยู่หลัก (Billing Address)
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:2'],

            // รูปโปรไฟล์ (จะแปลงเป็น WebP อัตโนมัติ)
            'profile_picture' => ['nullable', 'image', 'mimes:jpeg,png,gif,webp', 'max:5120'], // 5MB max
        ];

        // 🔒 (2026-10-29) เดิมรับ current_password/new_password ในฟอร์มนี้ด้วย → เปลี่ยนรหัสผ่านผ่าน PUT /profile
        //    ได้โดยไม่ผ่าน turnstile:password_change + two-factor:password_change ที่ route update-password ตั้งไว้
        //    และถ้ากรอกรหัสใหม่แต่ไม่กรอกรหัสเดิม ระบบเงียบ ลูกค้านึกว่าเปลี่ยนแล้ว → ตอนนี้เปลี่ยนรหัสผ่านได้ทางเดียว
        if ($request->filled('new_password')) {
            return back()->withInput($request->except(['current_password', 'new_password', 'new_password_confirmation']))
                ->with('error', 'เปลี่ยนรหัสผ่านที่การ์ด "เปลี่ยนรหัสผ่าน" แยกต่างหาก ข้อมูลโปรไฟล์ยังไม่ถูกบันทึก');
        }

        $validated = $request->validate($rules);

        // ตรวจก่อนอัปโหลดรูป — ไม่ผ่านแล้วต้องไม่มีอะไรเปลี่ยน (รวมถึงรูปเดิมที่จะถูกลบหลังอัปโหลดใหม่)
        if ($emailChanging) {
            $error = $emailChange->confirmationError($user, $validated['email'], $request->input('email_password'), $request->input('email_code'));

            if ($error !== null) {
                return back()->withInput($request->except(['email_password', 'email_code']))
                    ->withErrors([$error['field'] => $error['message']]);
            }
        } else {
            // ต่างแค่ตัวพิมพ์เล็ก/ใหญ่ = กล่องเดิม → เก็บค่าเดิมไว้ตรงตัว
            $validated['email'] = $oldEmail;
        }

        // Handle profile picture upload
        if ($request->hasFile('profile_picture')) {
            // อัปโหลดรูปใหม่ก่อน (WebP, สูงสุด 800x800, quality 90) แล้วค่อยลบรูปเดิม
            // 🐛 (2026-10-29) เดิมลบรูปเดิมก่อน → ถ้าอัปโหลดใหม่พัง ลูกค้าเสียรูปโปรไฟล์ไปเลย
            $oldPicture = $user->profile_picture;
            try {
                $validated['profile_picture'] = $imageUploadService->uploadImage(
                    $request->file('profile_picture'),
                    'avatars',
                    800,
                    800,
                    90
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Profile picture upload failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

                return back()->withInput()->with('error', $e instanceof \Illuminate\Validation\ValidationException
                    ? $e->getMessage()
                    : 'อัปโหลดรูปโปรไฟล์ไม่สำเร็จ ลองใช้รูปอื่นหรือลดขนาดไฟล์ แล้วบันทึกอีกครั้ง');
            }

            // 🔒 แก้ 2026-12-18: ลบเฉพาะไฟล์ในโฟลเดอร์ avatars/ — ค่าเก่าที่ชี้ไปไฟล์อื่นต้องไม่ถูกลบ
            if ($oldPicture && $oldPicture !== $validated['profile_picture']) {
                $imageUploadService->deleteAvatar($oldPicture);
            }
        }

        // เบอร์เปลี่ยน (รวมถึงลบเบอร์ทิ้ง) → ต้องยืนยันเบอร์ใหม่
        // 🐛 (2026-10-29) เดิมใช้ isset() → ลบเบอร์ (null) แล้วสถานะ "ยืนยันแล้ว" ยังค้างอยู่
        if (array_key_exists('phone', $validated) && $validated['phone'] !== $user->phone) {
            // Phone changed - reset verification status
            $validated['phone_verified'] = false;
            $validated['phone_verified_at'] = null;
        }

        // ⚠️ SECURITY: ป้องกันไม่ให้แก้ไข ID Card fields ผ่าน profile update
        // ID Card fields สามารถแก้ไขได้โดย Admin เท่านั้น (ผ่าน Support Ticket)
        $protectedIdCardFields = [
            'id_card_number',
            'thai_first_name',
            'thai_last_name',
            'english_first_name',
            'english_last_name',
            'id_card_birth_date',
            'id_card_religion',
            'id_card_address',
            'id_card_issue_date',
            'id_card_expiry_date',
        ];

        foreach ($protectedIdCardFields as $field) {
            unset($validated[$field]);
        }

        $user->update($validated);

        if ($emailChanging) {
            $emailChange->completeChange($user, $oldEmail, $emailMode);

            return redirect()->route('user.profile')->with('success', $emailMode === AccountEmailChangeService::MODE_PASSWORD
                ? 'อัปเดตโปรไฟล์เรียบร้อยแล้ว เราส่งลิงก์ยืนยันไปที่อีเมลใหม่ (กรุณากดยืนยันภายใน 24 ชั่วโมง) และแจ้งเตือนไปที่อีเมลเดิมแล้ว'
                : 'อัปเดตโปรไฟล์และยืนยันอีเมลใหม่เรียบร้อยแล้ว');
        }

        return redirect()->route('user.profile')
            ->with('success', 'อัปเดตโปรไฟล์เรียบร้อยแล้ว');
    }

    /**
     * ส่งรหัส 6 หลักสำหรับเปลี่ยนอีเมล (route: user.profile.email.send-code — เรียกด้วย fetch จากหน้าโปรไฟล์)
     *
     * บัญชีที่มีอีเมลจริง → ส่งไปอีเมลเดิม ; บัญชีอีเมลระบบ (LINE/FB) → ส่งไปอีเมลใหม่
     */
    public function sendEmailChangeCode(Request $request, AccountEmailChangeService $emailChange)
    {
        $user = Auth::user();

        $request->validate([
            'new_email' => ['bail', 'required', 'email', 'max:255', 'unique:users,email,'.$user->id, new NotReservedEmailDomain, AccountEmail::deliverableRule()],
        ], [], ['new_email' => 'อีเมลใหม่']);

        if (! $emailChange->isChange($user, $request->input('new_email'))) {
            return response()->json(['success' => false, 'message' => 'อีเมลใหม่ต้องไม่ซ้ำกับอีเมลปัจจุบัน'], 422);
        }

        // หน้าโปรไฟล์เปิดค้างจนการยืนยันตัวหมดเวลา → หน้าเดิมเปลี่ยนเป็นปุ่มยืนยันตัว
        if ($emailChange->needsOwnerConfirm($user)) {
            return response()->json(['success' => false, 'code' => 'OWNER_CONFIRM_REQUIRED', 'message' => AccountEmailChangeService::OWNER_CONFIRM_MESSAGE], 403);
        }

        $result = $emailChange->sendCode($user, (string) $request->input('new_email'));
        $sent = (bool) ($result['success'] ?? false);

        return response()->json([
            'success' => $sent,
            'message' => $result['message'] ?? 'ส่งรหัสไม่สำเร็จ กรุณาลองใหม่',
            'retry_after' => $result['retry_after'] ?? null,
        ], $sent ? 200 : (isset($result['retry_after']) ? 429 : 503));
    }

    /**
     * ส่งลิงก์ยืนยันอีเมลอีกครั้ง (route: user.profile.email.resend-verification)
     */
    public function resendEmailVerification(AccountEmailChangeService $emailChange)
    {
        $user = Auth::user();

        if ($user->email_verified_at) {
            return back()->with('success', 'อีเมลนี้ยืนยันแล้ว');
        }

        if (! AccountEmail::isDeliverable($user->email)) {
            return back()->with('error', 'บัญชีนี้ยังไม่มีอีเมลจริง กรุณาเปลี่ยนเป็นอีเมลของคุณก่อน');
        }

        return $emailChange->sendVerificationLink($user)
            ? back()->with('success', 'ส่งลิงก์ยืนยันไปที่ '.AccountEmail::mask((string) $user->email).' แล้ว')
            : back()->with('error', 'ส่งอีเมลไม่สำเร็จ กรุณาลองใหม่อีกครั้งในภายหลัง');
    }

    /**
     * แสดงรายการ Commissions ของ User
     *
     * ยอดรวมมาจาก MemberIncome (ทุกแหล่ง) · รายการด้านล่างแสดงแหล่งที่เลือก
     *
     * @return \Illuminate\View\View
     */
    public function commissions(Request $request, MemberIncome $income)
    {
        $user = Auth::user();
        $lifetime = $income->totals($user);
        $source = $request->query('source');
        $source = is_string($source) && isset(MemberIncome::SOURCES[$source]) ? $source : null;

        // ทุกแหล่งต้องมีคอลัมน์เท่ากันและเรียงเหมือนกัน เพราะเอาไป UNION
        $parts = [
            'network' => fn () => DB::table('mlm_commissions')->whereNull('deleted_at')->where('user_id', $user->id)
                ->selectRaw("'network' as source, id, type, commission_amount as amount, COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(calculation_details, '$.clawback_amount')) AS DECIMAL(15,2)), 0) as taken_back, percentage, status, notes, created_at"),
            'fortune' => fn () => DB::table('fortune_commissions')->whereNull('deleted_at')->where('user_id', $user->id)
                ->selectRaw("'fortune' as source, id, CASE WHEN level = 1 THEN 'fortune_1' ELSE 'fortune_2' END as type, amount, 0 as taken_back, CASE WHEN commission_type = 'percent' THEN commission_rate END as percentage, status, NULL as notes, created_at"),
            'management' => fn () => GpPayoutLedger::query(fn ($q) => $q->where('user_id', $user->id))->toBase()
                ->selectRaw("'management' as source, id, CONCAT('gp_', source) as type, amount, 0 as taken_back, percentage, status, NULL as notes, created_at"),
            'marketplace' => fn () => DB::table('marketplace_commissions')->where('user_id', $user->id)
                ->selectRaw("'marketplace' as source, id, commission_type as type, net_commission as amount, 0 as taken_back, commission_rate as percentage, status, notes, created_at"),
        ];
        $union = null;
        foreach ($source ? [$source] : array_keys($parts) as $key) {
            $union = $union ? $union->unionAll($parts[$key]()) : $parts[$key]();
        }
        $commissions = DB::query()->fromSub($union, 'c')->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString();

        return view('user.commissions', [
            'commissions' => $commissions,
            'lifetime' => $lifetime,
            'month' => $income->month($user),
            'source' => $source,
        ]);
    }

    /**
     * อัปเดตรหัสผ่านของ User
     *
     * สมัครผ่าน LINE และยังไม่เคยตั้งรหัสผ่าน = ไม่ต้องกรอกรหัสเดิม (AccountPassword)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updatePassword(Request $request, AccountPassword $passwords)
    {
        $user = Auth::user();
        $neverSet = $passwords->neverSet($user);

        if ($neverSet && $passwords->needsOwnerConfirm($user)) {
            return redirect($passwords->confirmUrl());
        }

        $request->validate([
            'current_password' => $neverSet ? ['nullable'] : ['required', 'string'],
            'new_password' => ['required', 'string', Password::min(8)->mixedCase()->numbers(), 'confirmed'],
        ], [
            'current_password.required' => 'กรุณากรอกรหัสผ่านปัจจุบัน',
            'new_password.required' => 'กรุณากรอกรหัสผ่านใหม่',
            'new_password.min' => 'รหัสผ่านต้องมีความยาวอย่างน้อย 8 ตัวอักษร',
            'new_password.confirmed' => 'รหัสผ่านไม่ตรงกัน',
        ]);

        if ($neverSet) {
            $passwords->setFirst($user, $request->new_password);

            return back()->with('success', AccountEmail::isDeliverable($user->email)
                ? 'ตั้งรหัสผ่านสำเร็จ ครั้งต่อไปเข้าสู่ระบบด้วยอีเมลกับรหัสผ่านนี้ หรือ LINE ก็ได้'
                : 'ตั้งรหัสผ่านสำเร็จ เพิ่มอีเมลจริงในโปรไฟล์ด้วย จึงจะใช้รหัสผ่านนี้เข้าสู่ระบบได้');
        }

        // แสดงข้อผิดพลาดที่ฟอร์มรหัสผ่าน (หน้าเลื่อนไปหาให้เอง)
        if (! Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง']);
        }

        if (Hash::check($request->new_password, $user->password)) {
            return back()->withErrors(['new_password' => 'รหัสผ่านใหม่ต้องไม่เหมือนกับรหัสผ่านเดิม']);
        }

        // Update password
        $user->password = Hash::make($request->new_password);
        $user->save();

        return back()->with('success', 'เปลี่ยนรหัสผ่านสำเร็จ');
    }
}
