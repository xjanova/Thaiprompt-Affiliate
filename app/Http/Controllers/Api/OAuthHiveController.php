<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Rider\RiderSocialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🐝 (2027-01-02) ข้อมูลที่ชุมชน "รังไทยพร้อม" (tphive.thaiprompt.online) ใช้ตอนล็อกอิน — GET /api/oauth/hive
 *
 * auth: Passport guard 'api-oauth' + scope `hive`
 *
 * เจ้าของสั่ง (2027-01-02): กดจากไทยพร้อมแล้วเข้ารังด้วยโปรไฟล์เดิมทันที จึงส่งชื่อย่อกับรูปไปตั้งต้นให้ (สมาชิกเปลี่ยนในรังได้)
 *
 * 🔒 PDPA — ส่งเท่าที่ใช้ตั้งโปรไฟล์:
 *   ✗ นามสกุลเต็ม / เบอร์ / อีเมล / รหัสสมาชิก / ตำแหน่ง / รายได้
 *   ✓ ชื่อต้น + อักษรแรกของนามสกุล · รูปโปรไฟล์ (เฉพาะที่ตั้งไว้จริง)
 *   ✓ รหัสผู้ใช้ · มีหลักฐานว่าเป็นคนจริงไหม (ยืนยันเบอร์ หรือผูก LINE หรือผ่าน eKYC — ใช้ตอนตั้งกลุ่ม) · เป็นทีมงานไหม · บัญชีใช้งานได้ไหม
 */
class OAuthHiveController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        // OAuthUser ไม่มีเมธอดของ User (ห้ามสืบทอด — ดูหัวไฟล์ OAuthUser) จึงอ่านแถวเต็มผ่าน User
        $user = User::query()->find($request->user()->getKey());

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $picture = filled($user->profile_picture) || filled($user->line_picture_url) ? $user->profile_picture_url : null;

        return response()->json([
            'sub' => (string) $user->id,
            'verified' => $user->phone_verified_at !== null
                || filled($user->line_user_id)
                || $user->kyc_status === 'approved',
            'is_staff' => $user->isSuperAdmin(),
            'active' => ! $user->isSuspended() && ! $user->isAnonymized(),
            'name' => filled($user->name) ? RiderSocialService::displayName($user->name) : null,
            'picture' => $picture !== null && ! str_contains($picture, 'ui-avatars.com') ? $picture : null,
        ]);
    }
}
