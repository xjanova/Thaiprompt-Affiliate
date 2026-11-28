<?php

namespace App\Http\Controllers\Api\Juntra\Server;

use App\Http\Controllers\Controller;
use App\Services\Fortune\WebBirthProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🎂 (2026-11-15) ข้อมูลเกิดที่ลูกค้าเคยให้ไว้ในแชทเพจ/LINE — ให้เว็บจันทรา.online เติมในช่องกรอกวันเกิด
 *
 *   POST /api/v1/juntra/server/fortune/birth-profile {user_ref, thaiprompt_user_id?}
 *        200 {success: true, data: {birth_date: Y-m-d|null, birth_time: H:i|null, birth_province: ชื่อจังหวัด|null,
 *                                   birth_date_source: paid_reading|reading|daily_dm|account|null, must_confirm: true}}
 *
 * - ทางเซิร์ฟเวอร์ของเว็บเท่านั้น (juntra.server) — ตัวตนลูกค้าใช้กติกาเดียวกับความจำแชท (WebBirthProfileService)
 * - ไม่รู้จักลูกค้า / ไม่มีข้อมูล = 200 ทุกช่อง null (ไม่ใช่ 404 — เว็บแค่ให้ลูกค้ากรอกเอง)
 * - must_confirm = true เสมอ: เว็บต้องแสดงให้ลูกค้าตรวจและกดบันทึกเอง ห้ามบันทึกเข้าโปรไฟล์อัตโนมัติ
 * - ไม่คิดเงิน ไม่ใช้ AI ไม่เขียนข้อมูล
 */
class BirthProfileController extends Controller
{
    public function __invoke(Request $request, WebBirthProfileService $birth): JsonResponse
    {
        $data = $request->validate([
            'user_ref' => 'required|string|max:64|regex:/^[A-Za-z0-9_-]+$/',
            'thaiprompt_user_id' => 'sometimes|nullable|integer|min:1',
        ]);

        return response()->json([
            'success' => true,
            'data' => $birth->lookup(
                $data['user_ref'],
                isset($data['thaiprompt_user_id']) ? (int) $data['thaiprompt_user_id'] : null,
            ),
        ]);
    }
}
