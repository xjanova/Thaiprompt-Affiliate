<?php

namespace App\Http\Controllers;

use App\Models\ProductFavorite;
use App\Services\Shop\HomeProductRanker;
use App\Support\HomeRankSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * แถวสินค้าแนะนำหน้าแรก: จัดใหม่เมื่อรู้ตำแหน่งลูกค้า และนับว่าแถวนี้ถูกเห็น/ถูกกดเท่าไร
 */
class HomePicksController extends Controller
{
    /**
     * GET /storefront/picks?lat&lng — ไม่ส่งตำแหน่ง = จัดโดยไม่ใช้ระยะ
     */
    public function index(Request $request, HomeProductRanker $ranker): JsonResponse
    {
        $data = $request->validate([
            'lat' => 'nullable|required_with:lng|numeric|between:-90,90',
            'lng' => 'nullable|required_with:lat|numeric|between:-180,180',
        ]);

        if (! HomeRankSettings::all()['enabled']) {
            return response()->json(['success' => false])->header('Cache-Control', 'no-store, private');
        }

        try {
            $point = isset($data['lat'], $data['lng']) ? [(float) $data['lat'], (float) $data['lng']] : null;
            $picks = $ranker->picks($request->user(), $request->session()->getId(), $point);
            $favIds = $request->user()
                ? ProductFavorite::where('user_id', $request->user()->id)->whereIn('product_id', $picks->pluck('id'))->pluck('product_id')->map(fn ($id) => (int) $id)->all()
                : [];
            $html = view('storefront.nova.shop-picks', compact('picks', 'favIds'))->render();
        } catch (\Throwable $e) {
            // ข้อความข้อผิดพลาดอาจมีพิกัดลูกค้าติดมา จึงเก็บแค่ชนิดกับจุดที่พัง
            Log::error('หน้าแรก: จัดสินค้าแนะนำไม่สำเร็จ', ['error' => $e::class, 'at' => basename($e->getFile()).':'.$e->getLine()]);

            return response()->json(['success' => false], 500);
        }

        return response()->json(['success' => true, 'html' => $html])->header('Cache-Control', 'no-store, private');
    }

    /**
     * POST /storefront/picks/seen — ตัวเลขนี้ใช้ดูผลในหลังบ้านเท่านั้น ไม่ย้อนไปเพิ่มคะแนน จึงปั่นอันดับไม่ได้
     */
    public function seen(Request $request, HomeProductRanker $ranker): Response
    {
        $data = $request->validate([
            'what' => 'required|in:views,clicks',
            'ids' => 'required|array|min:1|max:'.HomeProductRanker::RAIL,
            'ids.*' => 'integer|min:1',
        ]);

        // เฉพาะสินค้าที่อยู่ในระบบแนะนำจริง · เรียง id กันสองคำขอล็อกแถวไขว้กัน
        $known = array_column($ranker->pool()['items'], 'id', 'id');
        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->unique()->filter(fn (int $id) => isset($known[$id]))->sort()->values();
        if ($ids->isNotEmpty()) {
            $day = now()->toDateString();
            $column = $data['what'];
            DB::table('home_rank_stats')->upsert(
                $ids->map(fn (int $id) => ['day' => $day, 'product_id' => $id, $column => 1])->all(),
                ['day', 'product_id'],
                [$column => DB::raw("{$column} + 1")],
            );
        }

        return response()->noContent();
    }
}
