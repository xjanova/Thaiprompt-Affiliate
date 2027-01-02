<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🐝 (2027-01-02) ข้อมูลที่ชุมชน "รังไทยพร้อม" (tphive.thaiprompt.online) ใช้ตอนล็อกอิน — GET /api/oauth/hive
 *
 * auth: Passport guard 'api-oauth' + scope `hive`
 *
 * 🔒 PDPA — ชุมชนให้สมาชิกตั้งชื่อเล่นเอง จึงไม่ต้องรู้ว่าเป็นใคร:
 *   ✗ ชื่อ / เบอร์ / อีเมล / รูป / รหัสสมาชิก / ตำแหน่ง / รายได้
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

        return response()->json([
            'sub' => (string) $user->id,
            'verified' => $user->phone_verified_at !== null
                || filled($user->line_user_id)
                || $user->kyc_status === 'approved',
            'is_staff' => $user->isSuperAdmin(),
            'active' => ! $user->isSuspended() && ! $user->isAnonymized(),
        ]);
    }
}
