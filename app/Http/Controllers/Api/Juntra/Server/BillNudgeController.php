<?php

namespace App\Http\Controllers\Api\Juntra\Server;

use App\Http\Controllers\Controller;
use App\Services\Fortune\WebBillNudgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🧾 (2026-11-17) เว็บจันทราขอให้แม่หมอทักตามบิลเว็บที่ยังไม่จ่าย ทาง Messenger ของเพจ
 *
 *   POST /api/v1/juntra/server/bills/fb-nudge {thaiprompt_user_id, bill_ref, stage: 1|2}
 *        200 {success: true, data: {status: sent|disabled|no_customer|taken_over|no_window|duplicate|failed}}
 *
 * - ทางเซิร์ฟเวอร์ของเว็บเท่านั้น (juntra.server) — เว็บเป็นคนตัดสินว่าบิลไหนควรทวงเมื่อไร
 * - ไม่ส่งยอดเงิน/ลิงก์จ่ายเงินใน Messenger — ข้อความชวนกลับห้อง ปุ่มพาไปหน้าห้องที่เปิดบิลเดิมให้
 * - ทุกกรณีที่ไม่ส่ง = 200 พร้อมเหตุผล (ไม่ใช่ error) เว็บใช้เหตุผลตัดสินว่าจะลองใหม่ไหม
 */
class BillNudgeController extends Controller
{
    public function __invoke(Request $request, WebBillNudgeService $nudges): JsonResponse
    {
        $data = $request->validate([
            'thaiprompt_user_id' => 'required|integer|min:1',
            'bill_ref' => 'required|string|max:32|regex:/^[A-Za-z0-9_-]+$/',
            'stage' => 'required|integer|in:1,2',
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $nudges->nudge((int) $data['thaiprompt_user_id'], (string) $data['bill_ref'], (int) $data['stage']),
            ],
        ]);
    }
}
