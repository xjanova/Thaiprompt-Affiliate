<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\LeadLock;
use App\Models\MlmMember;
use App\Models\RecruitCustomization;
use App\Models\RecruitPageVisit;
use App\Models\RecruitTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * User Controller สำหรับจัดการหน้า Recruit
 *
 * แม่ทีมสามารถ:
 * - แก้ไขข้อมูลส่วนตัว (ชื่อ, เบอร์, รูป, คำชักชวน)
 * - ดู QR Code และลิงก์แนะนำ
 * - ดูรายการผู้มุ่งหวัง (Leads)
 * - ดูสถิติการตลาด
 */
class RecruitPageController extends Controller
{
    /**
     * แสดงหน้าจัดการ Recruit Page
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $user = Auth::user();

        // ดึงหรือสร้าง customization
        $customization = RecruitCustomization::firstOrCreate(
            ['user_id' => $user->id],
            [
                'template_id' => RecruitTemplate::getDefault()?->id,
                'is_active' => true,
            ]
        );

        $customization->load('template');

        // ดึงข้อมูล MLM Member
        $mlmMember = MlmMember::where('user_id', $user->id)->first();

        // สร้าง URL หน้า recruit
        $recruitUrl = $customization->getRecruitUrl();

        // สถิติ 7 วันล่าสุด
        $sevenDaysAgo = now()->subDays(7);

        // คำนวณ views_last_7_days (เช็คว่าตารางมีอยู่หรือไม่)
        $viewsLast7Days = 0;
        if (Schema::hasTable('recruit_page_visits')) {
            $viewsLast7Days = RecruitPageVisit::where('team_leader_id', $user->id)
                ->where('visited_at', '>=', $sevenDaysAgo)
                ->distinct()
                ->count();
        }

        // คำนวณ leads_last_7_days (เช็คว่าตารางมีอยู่หรือไม่)
        $leadsLast7Days = 0;
        if (Schema::hasTable('lead_locks')) {
            $leadsLast7Days = LeadLock::where('team_leader_id', $user->id)
                ->where('locked_at', '>=', $sevenDaysAgo)
                ->count();
        }

        $stats = [
            'total_views' => $customization->total_views,
            'total_leads' => $customization->total_leads,
            'total_conversions' => $customization->total_conversions,
            'conversion_rate' => $customization->conversion_rate,
            'views_last_7_days' => $viewsLast7Days,
            'leads_last_7_days' => $leadsLast7Days,
        ];

        return view('user.recruit.index', [
            'customization' => $customization,
            'mlmMember' => $mlmMember,
            'recruitUrl' => $recruitUrl,
            'stats' => $stats,
            'pageTitle' => 'หน้าแนะนำสมาชิก',
        ]);
    }

    /**
     * อัพเดทข้อมูลส่วนตัว
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request)
    {
        $user = Auth::user();

        // Validate ข้อมูล
        $validated = $request->validate([
            'custom_name' => 'nullable|string|max:255',
            'custom_phone' => 'nullable|string|max:20',
            'custom_address' => 'nullable|string',
            'custom_pitch' => 'nullable|string|max:1000',
            'custom_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'is_active' => 'boolean',
        ]);

        try {
            // ดึงหรือสร้าง customization
            $customization = RecruitCustomization::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'template_id' => RecruitTemplate::getDefault()?->id,
                    'is_active' => true,
                ]
            );

            // จัดการอัพโหลดรูปภาพ
            if ($request->hasFile('custom_image')) {
                // อัพโหลดรูปใหม่
                $path = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('custom_image'), 'recruit-images', format: 'jpg');
                $validated['custom_image'] = $path;

                // ลบรูปเก่า (ถ้ามี และไม่ใช่ URL)
                if ($customization->custom_image && ! filter_var($customization->custom_image, FILTER_VALIDATE_URL)) {
                    Storage::disk('public')->delete($customization->custom_image);
                }
            }

            // อัพเดทข้อมูล
            $customization->update($validated);

            return back()->with('success', 'อัพเดทข้อมูลสำเร็จ');

        } catch (\Exception $e) {
            \Log::error('Failed to update recruit customization', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            // ไม่ส่งข้อความ exception ดิบให้สมาชิกเห็น (อาจมีพาธ/ข้อมูลภายในระบบ) — รายละเอียดอยู่ใน log แล้ว
            return back()
                ->withInput()
                ->with('error', 'บันทึกข้อมูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * แสดงรายการผู้มุ่งหวัง (Leads)
     *
     * @return \Illuminate\View\View
     */
    public function leads(Request $request)
    {
        $user = Auth::user();

        // Filter
        $status = $request->get('status', 'all');

        $query = LeadLock::where('team_leader_id', $user->id)
            ->with('mlmMember.user');

        // หมดอายุ = ถูกตั้งสถานะ expired แล้ว หรือยังล็อกอยู่แต่เลยเวลาหมดอายุ
        // 🐛 (2026-11-02) เดิมใช้ scope expired() ซึ่งนับแค่แบบหลัง → ลีดที่ระบบตั้ง status=expired แล้วหายจากทุกแท็บ
        $expiredScope = function ($q) {
            $q->where('status', LeadLock::STATUS_EXPIRED)
                ->orWhere(function ($q2) {
                    $q2->where('status', LeadLock::STATUS_LOCKED)
                        ->where('expires_at', '<=', now());
                });
        };

        if ($status === 'active') {
            $query->locked();
        } elseif ($status === 'converted') {
            $query->converted();
        } elseif ($status === 'expired') {
            $query->where($expiredScope);
        } else {
            $status = 'all';
        }

        // withQueryString: กดหน้าถัดไปแล้วตัวกรองสถานะไม่หลุด
        $leads = $query->latest('locked_at')->paginate(20)->withQueryString();

        // สถิติ
        $stats = [
            'total' => LeadLock::where('team_leader_id', $user->id)->count(),
            'active' => LeadLock::where('team_leader_id', $user->id)->locked()->count(),
            'converted' => LeadLock::where('team_leader_id', $user->id)->converted()->count(),
            'expired' => LeadLock::where('team_leader_id', $user->id)
                ->where($expiredScope)
                ->count(),
        ];

        return view('user.recruit.leads', [
            'leads' => $leads,
            'stats' => $stats,
            'currentStatus' => $status,
            'pageTitle' => 'ผู้มุ่งหวัง (Leads)',
        ]);
    }

    /**
     * แสดงสถิติการตลาด
     *
     * @return \Illuminate\View\View
     */
    public function analytics(Request $request)
    {
        $user = Auth::user();

        // ระยะเวลา (default: 30 วัน) — รับเฉพาะ 7/30/90
        // 🐛 (2026-11-02) เดิมส่งค่าจาก URL เข้า subDays() ตรงๆ → ?days=abc = TypeError (500), ?days=100000 = คิวรีหนัก
        $days = (int) $request->get('days', 30);
        if (! in_array($days, [7, 30, 90], true)) {
            $days = 30;
        }
        $startDate = now()->subDays($days - 1)->startOfDay(); // นับรวมวันนี้ (7 วัน = 7 วัน ไม่ใช่ 8)

        // Visits per day
        $visitsPerDay = RecruitPageVisit::where('team_leader_id', $user->id)
            ->where('visited_at', '>=', $startDate)
            ->unique()
            ->selectRaw('DATE(visited_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // คนที่กดปุ่มสมัครต่อวัน (นับเฉพาะการเข้าชมไม่ซ้ำ จะได้ไม่เกินจำนวนคนเข้าชม)
        $clicksPerDay = RecruitPageVisit::where('team_leader_id', $user->id)
            ->where('visited_at', '>=', $startDate)
            ->unique()->clickedRegister()
            ->selectRaw('DATE(visited_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Device breakdown
        $deviceBreakdown = RecruitPageVisit::where('team_leader_id', $user->id)
            ->where('visited_at', '>=', $startDate)
            ->unique()
            ->selectRaw('device_type, COUNT(*) as count')
            ->groupBy('device_type')
            ->get();

        // Top referrers
        $topReferrers = RecruitPageVisit::where('team_leader_id', $user->id)
            ->where('visited_at', '>=', $startDate)
            ->whereNotNull('referrer_url')
            ->selectRaw('referrer_url, COUNT(*) as count')
            ->groupBy('referrer_url')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        // Conversion funnel
        $totalVisits = RecruitPageVisit::where('team_leader_id', $user->id)
            ->where('visited_at', '>=', $startDate)
            ->unique()
            ->count();

        $clickedRegister = RecruitPageVisit::where('team_leader_id', $user->id)
            ->where('visited_at', '>=', $startDate)
            ->unique()->clickedRegister()
            ->count();

        $readToEnd = RecruitPageVisit::where('team_leader_id', $user->id)
            ->where('visited_at', '>=', $startDate)
            ->unique()->scrolledToBottom()
            ->count();

        $totalLeads = LeadLock::where('team_leader_id', $user->id)
            ->where('locked_at', '>=', $startDate)
            ->count();

        $totalConversions = LeadLock::where('team_leader_id', $user->id)
            ->where('locked_at', '>=', $startDate)
            ->converted()
            ->count();

        // ชุดข้อมูลรายวันครบทุกวันในช่วง (วันที่ไม่มีข้อมูล = 0)
        // 🐛 (2026-11-02) เดิมกราฟใช้แกนวันจาก "การเข้าชม" อย่างเดียว → ลีดในวันที่ไม่มีคนเข้าชมหายจากกราฟ
        $visitsByDate = $visitsPerDay->pluck('count', 'date');
        $clicksByDate = $clicksPerDay->pluck('count', 'date');
        $daily = [];
        for ($d = $startDate->copy(); $d->lte(now()); $d->addDay()) {
            $key = $d->toDateString();
            $daily[] = [
                'date' => $d->copy(),
                'visits' => (int) ($visitsByDate[$key] ?? 0),
                'clicks' => (int) ($clicksByDate[$key] ?? 0),
            ];
        }

        $funnel = [
            'visits' => $totalVisits,
            'read_to_end' => $readToEnd,
            'clicked_register' => $clickedRegister,
            'leads' => $totalLeads,
            'conversions' => $totalConversions,
        ];

        return view('user.recruit.analytics', [
            'visitsPerDay' => $visitsPerDay,
            'daily' => $daily,
            'deviceBreakdown' => $deviceBreakdown,
            'topReferrers' => $topReferrers,
            'funnel' => $funnel,
            'days' => $days,
            'pageTitle' => 'สถิติการตลาด',
        ]);
    }
}
