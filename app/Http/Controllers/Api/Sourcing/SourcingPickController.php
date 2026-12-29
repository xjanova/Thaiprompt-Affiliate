<?php

namespace App\Http\Controllers\Api\Sourcing;

use App\Http\Controllers\Controller;
use App\Models\ProductCategory;
use App\Models\Sourcing\SourcingWorker;
use App\Services\Sourcing\SourcingException;
use App\Services\Sourcing\SourcingPicker;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * คนเลือกสินค้าเข้าร้านจากหน้าเว็บต้นทาง ผ่านส่วนขยาย Chrome (ใช้โทเคนของเครื่องเหมือนกัน)
 *
 * ห้ามบันทึกเวลาออนไลน์ของเครื่องที่นี่: Chrome ที่ใช้เลือกของอย่างเดียวไม่ได้รับงาน
 * ถ้านับว่าออนไลน์ Eve จะรับปากลูกค้าว่าหาของให้ทั้งที่ไม่มีเครื่องทำ
 */
class SourcingPickController extends Controller
{
    public function __construct(private readonly SourcingPicker $picker) {}

    public function check(Request $request): JsonResponse
    {
        $this->worker($request);
        $data = $request->validate([
            'platform' => 'required|string|in:lazada',
            'item_ids' => 'present|array|max:100',
            'item_ids.*' => 'required|string|regex:/^\d{5,20}$/',
        ]);

        return response()->json([
            'ok' => true,
            'items' => (object) $this->picker->status($data['platform'], $data['item_ids']),
            'categories' => ProductCategory::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->worker($request);
        $data = $request->validate(['platform' => 'required|string|in:lazada', 'data' => 'required|array']);

        return $this->answer(fn () => ['quote' => $this->picker->preview($data['platform'], $data['data'])]);
    }

    public function add(Request $request): JsonResponse
    {
        $worker = $this->worker($request);
        $data = $request->validate([
            'platform' => 'required|string|in:lazada',
            'data' => 'required|array',
            'category_id' => 'nullable|integer|exists:product_categories,id',
        ]);

        return $this->answer(function () use ($worker, $data) {
            $source = $this->picker->add($worker, $data['platform'], $data['data'], $data['category_id'] ?? null);

            return ['item' => $this->picker->status($data['platform'], [$source->item_id])[$source->item_id] ?? null];
        });
    }

    public function queue(Request $request): JsonResponse
    {
        $this->worker($request);
        $data = $request->validate([
            'urls' => 'required|array|max:'.SourcingPicker::MAX_ITEMS,
            'urls.*' => 'required|string|max:500',
            'category_id' => 'nullable|integer|exists:product_categories,id',
        ]);

        return response()->json(['ok' => true] + $this->picker->queue($data['urls'], $data['category_id'] ?? null) + [
            'minutes' => $this->picker->minutesLeft(),
            'machine' => SourcingWorker::anyReady(),
        ]);
    }

    /** สินค้าที่ไม่รับ (ของต้องห้าม ของหมด คิดค่าส่งไม่ได้) ไม่ใช่ความผิดพลาดของระบบ บอกเหตุผลให้คนเลือกเห็น */
    private function answer(\Closure $work): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $work());
        } catch (SourcingException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }
    }

    private function worker(Request $request): SourcingWorker
    {
        return SourcingWorker::findByToken($request->bearerToken())
            ?? throw new HttpResponseException(response()->json(['ok' => false, 'message' => 'โทเคนไม่ถูกต้องหรือถูกยกเลิกแล้ว'], 401));
    }
}
