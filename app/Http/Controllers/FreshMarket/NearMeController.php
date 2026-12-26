<?php

namespace App\Http\Controllers\FreshMarket;

use App\Http\Controllers\Controller;
use App\Services\FreshMarketHomeFeed;
use App\Services\ThaiAmphoeLocator;
use App\Services\ZoneMapService;
use App\Services\ZoneSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * "ใกล้บ้านคุณ" บนหน้าแรกไทยพร้อม
 *
 * ตำแหน่งมาได้ 2 ทาง: GPS ของเครื่อง หรือเลือกอำเภอเอง (คนที่ไม่อยากเปิดตำแหน่ง/คอมพิวเตอร์ที่ไม่มี GPS)
 * 🔒 ใช้พิกัดคำนวณครั้งนี้เท่านั้น ไม่บันทึกและไม่เขียนลง log
 */
class NearMeController extends Controller
{
    /**
     * GET /taladsod/api/near-me?lat&lng&radius หรือ ?amp&radius
     *
     * ตอบเป็นการ์ด HTML ที่เรนเดอร์ฝั่งเซิร์ฟเวอร์ (การ์ดชุดเดียวกับทั้งเว็บ ชื่อร้าน/สินค้าผ่าน escape แล้ว)
     */
    public function feed(Request $request, FreshMarketHomeFeed $feed, ZoneSuggestionService $zones, ThaiAmphoeLocator $locator): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'lat' => 'required_without:amp|numeric|between:-90,90',
            'lng' => 'required_without:amp|numeric|between:-180,180',
            'amp' => 'nullable|string|regex:/^\d{4}$/',
            'radius' => 'nullable|numeric|min:0.5|max:50',
        ]);

        if ($validator->fails()) {
            return $this->fail('VALIDATION_ERROR', 'ตำแหน่งไม่ถูกต้อง กรุณาลองใหม่ หรือเลือกอำเภอเอง', 422);
        }

        try {
            if ($request->filled('amp')) {
                $code = (string) $request->input('amp');
                $center = $zones->centers()[$code] ?? null;
                if (! $center) {
                    return $this->fail('PLACE_NOT_FOUND', 'ไม่พบอำเภอนี้ กรุณาเลือกใหม่', 422);
                }
                [$lat, $lng] = $center;
            } else {
                [$lat, $lng] = [(float) $request->input('lat'), (float) $request->input('lng')];
                $code = rescue(fn () => $locator->fromPoint($lat, $lng), null, false);
            }

            $radius = $request->filled('radius') ? (float) $request->input('radius') : (float) $feed->radius()['default'];
            $near = $feed->near($lat, $lng, $radius, $request->user());
        } catch (\Throwable $e) {
            // ข้อความจากฐานข้อมูลมีพิกัดผู้ใช้ติดมาด้วย → เก็บแค่ชนิดกับจุดที่พัง
            Log::error('หน้าแรก: ค้นหาของใกล้ตัวไม่สำเร็จ', ['error' => $e::class, 'at' => basename($e->getFile()).':'.$e->getLine()]);

            return $this->fail('SERVER_ERROR', 'ค้นหาร้านใกล้คุณไม่สำเร็จ กรุณาลองใหม่', 500);
        }

        $riderKm = $feed->riderMaxKm();

        return response()->json([
            'success' => true,
            'data' => [
                'place' => $code ? $locator->label($code) : null,
                // พิกัดที่ใช้จริง — หน้าแรกส่งต่อให้ช่องค้นหาในตลาด (เลือกอำเภอ = จุดกลางอำเภอ)
                'lat' => round($lat, 4),
                'lng' => round($lng, 4),
                'radius_km' => $radius,
                'shops' => count($near['shops']),
                'listings' => $near['listings']->count(),
                'open_listings' => $near['open_listings'],
                'nearest_km' => $near['nearest_km'],
                'rider_max_km' => $riderKm > 0 && $radius > $riderKm ? $riderKm : null,
                'shops_html' => view('storefront.nova.near-shops', ['shops' => $near['shops']])->render(),
                'listings_html' => view('storefront.nova.near-listings', ['listings' => $near['listings']])->render(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * GET /taladsod/api/places — รายชื่อจังหวัด/อำเภอสำหรับเลือกเอง (โหลดเมื่อผู้ใช้กดเลือกเท่านั้น)
     */
    public function places(ZoneMapService $zones): JsonResponse
    {
        $provinces = [];
        foreach ($zones->amphoeIndex() as $code => [$district, , $province]) {
            $provinces[$province][] = [(string) $code, $district];
        }

        // เรียงตามพจนานุกรมไทย (ข้ามสระหน้า) ถ้าเครื่องมี intl · กรุงเทพฯ อยู่บนสุดเพราะคนใช้มากสุด
        $collator = class_exists(\Collator::class) ? new \Collator('th_TH') : null;
        $compare = fn (string $a, string $b) => $collator ? $collator->compare($a, $b) : strcmp($a, $b);
        foreach ($provinces as &$districts) {
            usort($districts, fn (array $a, array $b) => $compare($a[1], $b[1]));
        }
        unset($districts);
        uksort($provinces, fn (string $a, string $b) => [$a !== 'กรุงเทพมหานคร', 0] <=> [$b !== 'กรุงเทพมหานคร', 0] ?: $compare($a, $b));

        return response()->json(['success' => $provinces !== [], 'data' => $provinces])
            ->header('Cache-Control', 'public, max-age=86400');
    }

    private function fail(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'code' => $code, 'message' => $message], $status);
    }
}
