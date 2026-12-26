<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 🔗 (2026-11-16) ลูกค้ากด "อนุญาต" ในแอพ Thaiprompt ให้แอพจันทราเข้าสู่ระบบด้วยบัญชีนี้
 *
 *   POST /api/v1/juntra-link/approve {ticket: 64 hex} (Bearer ของแอพ Thaiprompt)
 *        200 {data: {expires_in}} · 409 = ตั๋วนี้ถูกอนุญาตไปแล้ว · 422 = ตั๋วผิดรูปแบบ
 *
 * ทั้งเส้นทาง (ไม่มีเบราว์เซอร์ ไม่มีรหัสผ่านผ่านแอพใด):
 *   1. แอพจันทราขอตั๋วจากเว็บจันทรา (ถือ PKCE verifier ไว้เอง)
 *   2. แอพจันทราเปิดแอพ Thaiprompt ด้วย explicit intent + แชร์ตัวตน (Android 14+)
 *      แอพ Thaiprompt ตรวจชื่อแพ็กเกจ + ลายเซ็นของผู้เรียกในโค้ดเนทีฟ — ไม่ใช่จันทราตัวจริง = ไม่ถึงหน้านี้
 *   3. ลูกค้ากดอนุญาต → เส้นนี้บันทึก sha256(ตั๋ว) คู่กับผู้ใช้
 *   4. เว็บจันทรามารับ code ที่ {@see \App\Http\Controllers\Api\Juntra\Server\AppLinkController::claim()}
 *      ด้วย token ของเซิร์ฟเวอร์จันทรา แล้วแลก token ตาม OAuth ปกติ
 *
 * เก็บแค่แฮชของตั๋ว — ตั๋วจริงไม่ถูกบันทึกที่นี่ · ตั๋วเดียวอนุญาตได้ครั้งเดียว (unique) กันสลับเจ้าของ
 */
class JuntraAppLinkController extends Controller
{
    /** อายุการอนุญาต (วินาที) — เท่ากับอายุตั๋วของเว็บจันทรา */
    public const TTL = 300;

    public function approve(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ticket' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ], [
            'ticket.*' => 'คำขอเข้าสู่ระบบไม่ถูกต้อง กรุณาเริ่มใหม่จากแอพจันทรา',
        ]);

        // บัญชีที่ถูกระงับ = ห้ามพาไปเข้าแอพอื่น (ด่านเดียวกับปลายทาง SSO)
        if (! empty($request->user()->blocked_at)) {
            return response()->json(['message' => 'บัญชีนี้ถูกระงับการใช้งาน'], 403);
        }

        try {
            DB::table('juntra_app_links')->insert([
                'ticket_hash' => hash('sha256', $data['ticket']),
                'user_id' => $request->user()->getAuthIdentifier(),
                'expires_at' => now()->addSeconds(self::TTL),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            // unique ชน = มีคนอนุญาตตั๋วนี้ไปแล้ว — ห้ามทับเจ้าของเดิม
            return response()->json(['message' => 'คำขอนี้ถูกใช้ไปแล้ว กรุณาเริ่มใหม่จากแอพจันทรา'], 409);
        }

        return response()->json(['data' => ['expires_in' => self::TTL]])
            ->header('Cache-Control', 'no-store');
    }
}
