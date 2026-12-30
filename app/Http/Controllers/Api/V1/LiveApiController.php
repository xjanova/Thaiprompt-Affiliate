<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Models\VendorStore;
use App\Services\Live\LiveCommentService;
use App\Services\Live\LiveViewerService;
use App\Services\Live\LiveWatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API ไลฟ์สดฝั่งคนดูในแอป (ดู / คอมเมนต์ / กดหัวใจ / เปิดแจ้งเตือนร้าน)
 *
 * สั่งซื้อใช้ตะกร้าเดิม: POST /api/v1/cart/items แล้ว POST /api/v1/cart/checkout — ราคาไลฟ์คิดที่เซิร์ฟเวอร์
 * ข้อผิดพลาดทางธุรกิจ (LiveException) ถูกแปลงเป็น JSON {success:false, code, message} เอง
 */
class LiveApiController extends Controller
{
    use SellerAppResponses;

    public function __construct(
        private readonly LiveWatchService $watch,
        private readonly LiveCommentService $comments,
        private readonly LiveViewerService $viewers,
    ) {}

    /**
     * รายการไลฟ์ (กำลังไลฟ์ / กำลังจะมา / ย้อนหลัง)
     */
    public function index(Request $request): JsonResponse
    {
        return $this->ok($this->watch->listing($request->user()), 'ดึงรายการไลฟ์สำเร็จ');
    }

    /**
     * รายละเอียดไลฟ์สำหรับเปิดหน้าดู
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $session = $this->watch->findVisible($id);

        return $this->ok($this->watch->detail($session, $request), 'ดึงข้อมูลไลฟ์สำเร็จ');
    }

    /**
     * ถามสถานะซ้ำ + คอมเมนต์ใหม่ (แอปเรียกทุก 2–3 วินาที)
     */
    public function state(Request $request, int $id): JsonResponse
    {
        $session = $this->watch->findVisible($id);

        return $this->ok($this->watch->poll($session, $request, (int) $request->query('after', 0)));
    }

    /**
     * ส่งคอมเมนต์
     */
    public function comment(Request $request, int $id): JsonResponse
    {
        $data = $this->validateOrFail($request, ['body' => 'required|string|max:1000'], [
            'body.required' => 'กรุณาพิมพ์ข้อความ',
            'body.max' => 'ข้อความยาวเกินไป',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $session = $this->watch->findVisible($id);

        return $this->ok($this->comments->post($session, $request->user(), (string) $data['body']), 'ส่งคอมเมนต์แล้ว', 201);
    }

    /**
     * กดหัวใจ
     */
    public function like(Request $request, int $id): JsonResponse
    {
        $session = $this->watch->findVisible($id);
        $likes = $this->viewers->like($session, $this->viewers->viewerKey($request), (int) $request->input('count', 1));

        return $this->ok(['likes_count' => $likes]);
    }

    /**
     * เปิด/ปิดแจ้งเตือนเมื่อร้านนี้ไลฟ์
     */
    public function notify(Request $request, int $storeId): JsonResponse
    {
        $store = VendorStore::whereKey($storeId)->where('is_active', true)->first();
        if (! $store) {
            return $this->fail('STORE_NOT_FOUND', 'ไม่พบร้านค้านี้', 404);
        }

        $result = $this->watch->setNotify($request->user(), $store, $request->boolean('enabled', true));

        return $this->ok($result, $result['notify_live'] ? 'จะแจ้งเตือนเมื่อร้านนี้ไลฟ์' : 'ปิดแจ้งเตือนไลฟ์ของร้านนี้แล้ว');
    }
}
