<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Hive\HiveCardService;
use App\Support\HiveLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🐝 (2027-01-02) รังไทยพร้อมถามข้อมูลการ์ดที่สมาชิกแนบ — POST /api/hive/cards (เซิร์ฟเวอร์ถึงเซิร์ฟเวอร์)
 *
 * ลายเซ็น: X-TP-Time + X-TP-Signature = HMAC-SHA256("cards.{time}.{body}") ด้วยกุญแจเดียวกับ webhook ลบบัญชี
 * คำนำหน้า "cards." กันเอาลายเซ็นของ webhook มาใช้ที่นี่
 *
 * body (อย่างใดอย่างหนึ่ง): {"url": "..."} · {"refs": ["product:12"]} · {"q": "คำค้น"} · {"sub": "รหัสผู้ใช้"}
 */
class HiveCardController extends Controller
{
    public function __invoke(Request $request, HiveCardService $cards): JsonResponse
    {
        abort_unless(HiveLink::signed($request, 'cards'), 404);

        $data = $request->validate([
            'url' => 'nullable|string|max:2000',
            'refs' => 'nullable|array|max:60',
            'refs.*' => 'string|max:40',
            'q' => 'nullable|string|max:80',
            'sub' => 'nullable|string|max:20',
        ]);

        $list = match (true) {
            filled($data['url'] ?? null) => collect([$cards->fromUrl($data['url'])])->filter(),
            ! empty($data['refs']) => $cards->fromRefs($data['refs']),
            filled($data['q'] ?? null) => $cards->search($data['q']),
            default => $cards->ownedBy((int) ($data['sub'] ?? 0)),
        };

        return response()->json(['cards' => $list->values()])->header('Cache-Control', 'no-store');
    }
}
