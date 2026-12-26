<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\StoreRating;
use App\Models\VendorStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * StoreRatingController
 *
 * จัดการการให้คะแนนร้านค้าโดยผู้ใช้
 * - ให้คะแนนร้านค้า
 * - ดูประวัติการให้คะแนน
 * - แก้ไขคะแนนที่ให้ไป
 */
class StoreRatingController extends Controller
{
    /**
     * บันทึกคะแนนร้านค้า
     *
     * ให้ได้เฉพาะลูกค้าที่จ่ายเงินและได้รับของจากร้านนี้แล้ว (1 ออเดอร์ = 1 คะแนน) — ดาวที่แอดมินหักจากการปฏิเสธออเดอร์
     * คิดรวมในค่าเฉลี่ยเดียวกัน ถ้าเจ้าของร้านให้ดาวร้านตัวเองได้ จะลบล้างผลการพิจารณาได้ทันที
     *
     * @return JsonResponse|RedirectResponse
     */
    public function store(Request $request, VendorStore $store)
    {
        $user = $request->user();

        if ((int) $store->user_id === (int) $user->id) {
            return $this->refuse($request, 'ให้คะแนนร้านของตัวเองไม่ได้');
        }

        // ตรวจสอบข้อมูล
        $validator = Validator::make($request->all(), [
            'rating' => 'required|integer|min:1|max:5',
            'service_rating' => 'nullable|integer|min:1|max:5',
            'shipping_rating' => 'nullable|integer|min:1|max:5',
            'communication_rating' => 'nullable|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
            'images' => 'nullable|array|max:5',
            'images.*' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
            'is_anonymous' => 'boolean',
            'order_id' => 'required|integer',
        ], [
            'order_id.required' => 'ให้คะแนนได้จากออเดอร์ที่ได้รับสินค้าแล้วเท่านั้น',
            'order_id.integer' => 'คำสั่งซื้อไม่ถูกต้อง',
            'rating.required' => 'กรุณาให้คะแนนร้านค้า',
            'rating.min' => 'คะแนนต้องอยู่ระหว่าง 1-5',
            'rating.max' => 'คะแนนต้องอยู่ระหว่าง 1-5',
            'comment.max' => 'ความคิดเห็นต้องไม่เกิน 1000 ตัวอักษร',
            'images.max' => 'อัพโหลดรูปได้สูงสุด 5 รูป',
        ]);

        if ($validator->fails()) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'ข้อมูลไม่ถูกต้อง',
                    'errors' => $validator->errors(),
                ], 422);
            }

            return back()->withErrors($validator)->withInput();
        }

        // ต้องเป็นออเดอร์ของผู้ให้คะแนนเอง จ่ายเงินแล้ว ได้รับของแล้ว และมีสินค้าของร้านนี้อยู่ในออเดอร์
        $orderId = (int) $request->input('order_id');
        $received = Order::whereKey($orderId)
            ->where('user_id', $user->id)
            ->whereIn('status', ['delivered', 'completed'])
            ->where('payment_status', 'paid')
            // ออเดอร์รุ่นเก่าไม่มี store_id บนหัวออเดอร์ → ดูจากผู้ขายของรายการแทน
            ->where(fn ($q) => $q
                ->where('store_id', $store->id)
                ->orWhere(fn ($old) => $old->whereNull('store_id')
                    ->whereHas('items', fn ($i) => $i->where('seller_id', $store->user_id))))
            ->exists();
        if (! $received) {
            return $this->refuse($request, 'ให้คะแนนได้จากออเดอร์ของร้านนี้ที่ได้รับสินค้าแล้วเท่านั้น');
        }

        // อัพโหลดรูปภาพ
        $images = [];
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $image) {
                $path = app(\App\Services\ImageUploadService::class)->storeCompressed($image, 'store-ratings');
                $images[] = $path;
            }
        }

        // สร้างหรืออัพเดทคะแนน
        $rating = StoreRating::rateStore($store, $user, [
            'order_id' => $orderId,
            'rating' => $request->input('rating'),
            'service_rating' => $request->input('service_rating'),
            'shipping_rating' => $request->input('shipping_rating'),
            'communication_rating' => $request->input('communication_rating'),
            'comment' => $request->input('comment'),
            'images' => ! empty($images) ? $images : null,
            'is_anonymous' => $request->boolean('is_anonymous'),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'ให้คะแนนร้านค้าสำเร็จ',
                'rating' => $rating,
            ]);
        }

        return back()->with('success', 'ให้คะแนนร้านค้าสำเร็จ');
    }

    /**
     * ไม่มีสิทธิ์ให้คะแนน — ตอบตามชนิดคำขอ (JSON 403 / กลับหน้าเดิมพร้อมข้อความ)
     */
    private function refuse(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->wantsJson()
            ? response()->json(['success' => false, 'message' => $message], 403)
            : back()->with('error', $message);
    }

    /**
     * ลบคะแนนที่ตัวเองให้
     *
     * @return JsonResponse|RedirectResponse
     */
    public function destroy(Request $request, StoreRating $rating)
    {
        $user = $request->user();

        // ตรวจสอบว่าเป็นเจ้าของคะแนน
        if ($rating->user_id !== $user->id) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่มีสิทธิ์ลบคะแนนนี้',
                ], 403);
            }

            return back()->with('error', 'ไม่มีสิทธิ์ลบคะแนนนี้');
        }

        $store = $rating->store;
        $rating->delete();

        // อัพเดทคะแนนเฉลี่ยร้าน
        StoreRating::updateStoreAverages($store);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'ลบคะแนนสำเร็จ',
            ]);
        }

        return back()->with('success', 'ลบคะแนนสำเร็จ');
    }

    /**
     * กด helpful ให้รีวิว
     */
    public function markHelpful(Request $request, StoreRating $rating): JsonResponse
    {
        // เพิ่ม helpful count
        $rating->incrementHelpful();

        return response()->json([
            'success' => true,
            'message' => 'ขอบคุณที่ให้ความเห็น',
            'helpful_count' => $rating->helpful_count,
        ]);
    }
}
