<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Analytics\MemberIncome;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Get dashboard statistics
     */
    public function statistics(Request $request)
    {
        $user = $request->user();
        $mlmMember = $user->mlmMembers()->first();

        // นิยามเดียวกับหน้าเว็บ (เดิมนับเฉพาะ approved ยอดจึงลดลงเองทุกครั้งที่จ่ายเข้ากระเป๋า)
        $income = app(MemberIncome::class)->totals($user);
        $totalEarnings = $income['earned'];
        $pendingEarnings = $income['pending'];

        $totalReferrals = $mlmMember ? $mlmMember->total_direct_referrals : 0;

        $recentCommissions = $user->mlmCommissions()
            ->latest()
            ->limit(10)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'total_earnings' => $totalEarnings,
                'pending_earnings' => $pendingEarnings,
                'total_referrals' => $totalReferrals,
                'recent_commissions' => $recentCommissions,
            ],
        ]);
    }

    /**
     * Get commissions
     */
    public function commissions(Request $request)
    {
        $user = $request->user();
        $commissions = $user->mlmCommissions()
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $commissions,
        ]);
    }

    /**
     * Get referrals
     */
    public function referrals(Request $request)
    {
        $user = $request->user();
        $mlmMember = $user->mlmMembers()->first();

        if (! $mlmMember) {
            return response()->json([
                'success' => true,
                'data' => [
                    'referrals' => [],
                    'referral_link' => null,
                ],
            ]);
        }

        // 🔒 แก้ 2026-12-23: เดิมส่งแถว users ของคนที่ถูกชวนทั้งแถว (เบอร์ ที่อยู่ เลขบัญชี วันเกิด LINE ID)
        //    → ส่งเฉพาะช่องที่หน้ารายชื่อต้องใช้ ระบุทีละช่อง (คอลัมน์ใหม่ในอนาคตจะไม่หลุดตามไปด้วย)
        $referrals = $mlmMember->directReferrals()->with('user')->get()
            ->map(fn (\App\Models\MlmMember $child) => [
                'id' => $child->id,
                'user_id' => $child->user_id,
                'member_code' => $child->member_code,
                'status' => $child->status,
                'joined_at' => ($child->joined_at ?? $child->created_at)?->toIso8601String(),
                'user' => $child->user ? [
                    'id' => $child->user->id,
                    'name' => $child->user->name,
                    'avatar' => $child->user->avatar,
                ] : null,
            ])
            ->values();
        $referralLink = url('/register?ref='.$mlmMember->member_code);

        return response()->json([
            'success' => true,
            'data' => [
                'referrals' => $referrals,
                'referral_link' => $referralLink,
            ],
        ]);
    }

    /**
     * Get app settings
     */
    public function settings()
    {
        $logo = \App\Models\Setting::get('logo');
        $favicon = \App\Models\Setting::get('favicon');
        $primaryStart = \App\Models\Setting::get('theme_primary_start', '#3B82F6');
        $primaryEnd = \App\Models\Setting::get('theme_primary_end', '#1D4ED8');
        $secondaryStart = \App\Models\Setting::get('theme_secondary_start', '#10B981');
        $secondaryEnd = \App\Models\Setting::get('theme_secondary_end', '#059669');
        $accentStart = \App\Models\Setting::get('theme_accent_start', '#8B5CF6');
        $accentEnd = \App\Models\Setting::get('theme_accent_end', '#6D28D9');

        // คลิปแนะนำแอป (น้องพร้อม) — แอปเปิดหน้า page_url ใน WebView ครั้งเดียวต่อ version (เปลี่ยน version = ขึ้นใหม่อีกรอบ)
        $introVideo = [
            'enabled' => filter_var(\App\Models\Setting::get('intro_video_enabled', true), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
            'version' => (string) (\App\Models\Setting::get('intro_video_version') ?: 'v1'),
            'page_url' => route('app.intro'),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'intro_video' => $introVideo,
                'branding' => [
                    'logo' => $logo ? url($logo) : null,
                    'favicon' => $favicon ? url($favicon) : null,
                ],
                'theme' => [
                    'primary' => [
                        'start' => $primaryStart,
                        'end' => $primaryEnd,
                    ],
                    'secondary' => [
                        'start' => $secondaryStart,
                        'end' => $secondaryEnd,
                    ],
                    'accent' => [
                        'start' => $accentStart,
                        'end' => $accentEnd,
                    ],
                ],
            ],
        ]);
    }
}
