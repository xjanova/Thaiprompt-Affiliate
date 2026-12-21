<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Eve\EveTourCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🎓 บทสอนการใช้งานของน้อง Eve สำหรับแอป (และไคลเอนต์อื่น)
 *
 * GET /api/v1/eve/tours?platform=app
 *   → บทสอนทุกเรื่องที่มีขั้นสำหรับแพลตฟอร์มนั้น (ข้อความชุดเดียวกับเว็บ, target เป็นของแพลตฟอร์มนั้น)
 *
 * public + แคชได้ — ไม่มีข้อมูลส่วนตัว ไม่เรียก AI (แอปเก็บไว้ใช้ออฟไลน์ได้ ตรวจ version ก่อนโหลดใหม่)
 */
class EveTourApiController extends Controller
{
    public function index(Request $request, EveTourCatalog $catalog): JsonResponse
    {
        $platform = $request->query('platform', 'app');
        if (! in_array($platform, EveTourCatalog::PLATFORMS, true)) {
            $platform = 'app';
        }

        $tours = $catalog->forPlatform($platform);
        $version = substr(md5(json_encode($tours)), 0, 12);

        return response()->json([
            'success' => true,
            'data' => [
                'platform' => $platform,
                'version' => $version,
                'groups' => EveTourCatalog::GROUPS,
                'tours' => $tours,
            ],
        ])->header('Cache-Control', 'public, max-age=600');
    }
}
