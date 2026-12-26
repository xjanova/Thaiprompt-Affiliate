<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\RefundException;
use App\Http\Controllers\Controller;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\OrderRefundRequest;
use App\Services\Refunds\FreshMarketRefundService;
use App\Services\Refunds\RefundRequestService;
use App\Services\Refunds\ShopRefundService;
use App\Support\SafeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * 💸 คืนเงิน (แอปผู้ซื้อ/ร้าน) — ตลาดไทยพร้อม + ร้านค้า
 *
 * ผู้ซื้อ:
 *  - POST /api/v1/refunds/requests            ยื่นคำขอคืนเงิน (multipart: channel, order_id, reason, photo?, lines[]?, amount?)
 *  - GET  /api/v1/refunds/requests            คำขอของฉัน
 *  - GET  /api/v1/refunds/requests/{id}/photo รูปประกอบ (เจ้าของคำขอ / ร้านของออเดอร์)
 * ร้าน:
 *  - GET  /api/v1/seller/refunds/requests                 คำขอที่รอร้านตรวจ
 *  - POST /api/v1/seller/refunds/requests/{id}/approve    อนุมัติ (ปล่อยเงินแล้ว = ส่งต่อแอดมิน)
 *  - POST /api/v1/seller/refunds/requests/{id}/reject     ไม่อนุมัติ {note}
 *  - GET  /api/v1/seller/refunds/{channel}/{orderId}      รายการที่คืนได้
 *  - POST /api/v1/seller/refunds/{channel}/{orderId}      คืนเงินเอง {lines[], all_remaining?, extra_amount?, restock?, reason, idempotency_key}
 *    → หลังปล่อยเงิน (นอกหน้าต่างเวลา) = สร้างคำขอให้แอดมินอนุมัติ ตอบ 202 {escalated: true}
 *
 * ตอบ { success, message, data } · ผิดพลาด { success: false, message, code } (ข้อความไทย ไม่ส่งข้อความ exception ดิบ)
 */
class OrderRefundApiController extends Controller
{
    public function __construct(
        private readonly RefundRequestService $requests,
        private readonly FreshMarketRefundService $fresh,
        private readonly ShopRefundService $shop,
    ) {}

    // ╔══════════════════════════════════════════╗
    // ║  ผู้ซื้อ                                   ║
    // ╚══════════════════════════════════════════╝

    public function storeRequest(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'channel' => 'required|in:'.implode(',', OrderRefund::CHANNELS),
            'order_id' => 'required|integer|min:1',
            'reason' => 'required|string|min:5|max:1000',
            'photo' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:5120',
            'lines' => 'nullable|array|max:50',
            'lines.*.item_id' => 'required|integer|min:1',
            'lines.*.quantity' => 'required|integer|min:1|max:9999',
            'amount' => 'nullable|numeric|min:0',
            'refund_delivery' => 'nullable|boolean',
        ], [
            'channel.required' => 'กรุณาระบุประเภทคำสั่งซื้อ',
            'channel.in' => 'ประเภทคำสั่งซื้อไม่ถูกต้อง',
            'order_id.required' => 'กรุณาระบุคำสั่งซื้อ',
            'reason.required' => 'กรุณาระบุเหตุผลที่ขอคืนเงิน',
            'reason.min' => 'เหตุผลต้องมีอย่างน้อย 5 ตัวอักษร',
            'reason.max' => 'เหตุผลยาวเกินไป (ไม่เกิน 1,000 ตัวอักษร)',
            'photo.image' => 'รูปประกอบต้องเป็นไฟล์รูปภาพ',
            'photo.mimes' => 'รูปประกอบรองรับเฉพาะไฟล์ JPG, PNG หรือ WEBP',
            'photo.max' => 'รูปประกอบต้องมีขนาดไม่เกิน 5 MB',
            'lines.*.item_id.required' => 'ระบุรายการสินค้าที่ขอคืนให้ครบ',
            'lines.*.quantity.min' => 'จำนวนที่ขอคืนต้องอย่างน้อย 1',
            'amount.numeric' => 'ยอดเงินที่ขอคืนไม่ถูกต้อง',
        ]);

        if ($validator->fails()) {
            return $this->error('VALIDATION_ERROR', (string) $validator->errors()->first(), 422, $validator->errors()->toArray());
        }

        return $this->handle(function () use ($request) {
            $created = $this->requests->createForBuyer(
                $request->user(),
                (string) $request->input('channel'),
                (int) $request->input('order_id'),
                $request->only(['reason', 'lines', 'amount', 'refund_delivery']),
                $request->file('photo')
            );

            return $this->ok($created->toApiArray(), 'ส่งคำขอคืนเงินแล้ว ร้านหรือเจ้าหน้าที่จะตรวจสอบโดยเร็ว', 201);
        });
    }

    public function myRequests(Request $request): JsonResponse
    {
        $page = OrderRefundRequest::where('buyer_id', $request->user()->id)
            ->latest('id')
            ->paginate(min(50, max(1, (int) $request->query('per_page', 20))));

        return $this->ok([
            'data' => $page->getCollection()->map(fn (OrderRefundRequest $r) => $r->toApiArray())->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ], 'ดึงคำขอคืนเงินสำเร็จ');
    }

    /**
     * รูปประกอบคำขอ — ผู้ยื่น / ร้านของออเดอร์เท่านั้น (ไฟล์อยู่ private disk)
     */
    public function photo(Request $request, int $id): Response
    {
        $refundRequest = OrderRefundRequest::find($id);
        $user = $request->user();

        if (! $refundRequest || ! $refundRequest->photo_path) {
            return $this->error('NOT_FOUND', 'ไม่พบรูปประกอบ', 404);
        }

        $allowed = (int) $refundRequest->buyer_id === (int) $user->id;
        if (! $allowed) {
            try {
                $this->requests->assertSellerOfOrder($this->requests->resolveOrder($refundRequest->channel, (int) $refundRequest->order_id), $user);
                $allowed = true;
            } catch (RefundException $e) {
                $allowed = false;
            }
        }

        if (! $allowed) {
            return $this->error('NOT_FOUND', 'ไม่พบรูปประกอบ', 404);
        }

        $disk = Storage::disk(RefundRequestService::PHOTO_DISK);
        if (! $disk->exists($refundRequest->photo_path)) {
            return $this->error('NOT_FOUND', 'ไม่พบรูปประกอบ', 404);
        }

        return $disk->response($refundRequest->photo_path, null, ['Cache-Control' => 'private, no-store']);
    }

    // ╔══════════════════════════════════════════╗
    // ║  ร้าน                                     ║
    // ╚══════════════════════════════════════════╝

    public function sellerRequests(Request $request): JsonResponse
    {
        $user = $request->user();
        $status = (string) $request->query('status', 'open');

        $query = OrderRefundRequest::query()
            ->where(function ($q) use ($user) {
                $q->where('seller_user_id', $user->id)
                    // ร้านค้าหลายร้านในออเดอร์เดียว (seller_user_id ว่าง) → เห็นคำขอของออเดอร์ที่มีสินค้าร้านตัวเอง
                    ->orWhere(fn ($s) => $s->where('channel', OrderRefund::CHANNEL_SHOP)->whereNull('seller_user_id')
                        ->whereIn('order_id', OrderItem::where('seller_id', $user->id)->select('order_id')));
            })
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(in_array($status, ['pending', 'escalated', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->latest('id');

        $page = $query->paginate(min(50, max(1, (int) $request->query('per_page', 20))));

        return $this->ok([
            'data' => $page->getCollection()->map(fn (OrderRefundRequest $r) => $r->toApiArray())->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ], 'ดึงคำขอคืนเงินสำเร็จ');
    }

    public function sellerApprove(Request $request, int $id): JsonResponse
    {
        $data = $this->validateRefundInput($request, false);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return $this->handle(function () use ($request, $id, $data) {
            $refundRequest = OrderRefundRequest::find($id) ?? throw RefundException::make('NOT_FOUND', 'ไม่พบคำขอคืนเงิน', 404);
            $result = $this->requests->approve($refundRequest, $request->user(), 'seller', array_filter([
                'lines' => $data['lines'] ?? null,
                'extra_amount' => $data['extra_amount'] ?? null,
                'all_remaining' => $data['all_remaining'] ?? null,
                'restock' => $data['restock'] ?? null,
                'note' => $data['note'] ?? null,
            ], fn ($v) => $v !== null));

            if ($result['escalated']) {
                return $this->ok(['escalated' => true, 'request' => $result['request']->toApiArray()],
                    'ออเดอร์นี้ปล่อยเงินให้ร้านแล้ว ส่งคำขอให้แอดมินอนุมัติแล้ว', 202);
            }

            return $this->ok([
                'escalated' => false,
                'request' => $result['request']->toApiArray(),
                'refund' => $result['refund']?->toApiArray(true),
            ], 'อนุมัติและคืนเงินให้ลูกค้าแล้ว');
        });
    }

    public function sellerReject(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), ['note' => 'required|string|min:3|max:1000'], [
            'note.required' => 'กรุณาระบุเหตุผลที่ไม่อนุมัติ',
            'note.min' => 'เหตุผลต้องมีอย่างน้อย 3 ตัวอักษร',
        ]);
        if ($validator->fails()) {
            return $this->error('VALIDATION_ERROR', (string) $validator->errors()->first(), 422, $validator->errors()->toArray());
        }

        return $this->handle(function () use ($request, $id) {
            $refundRequest = OrderRefundRequest::find($id) ?? throw RefundException::make('NOT_FOUND', 'ไม่พบคำขอคืนเงิน', 404);
            $rejected = $this->requests->reject($refundRequest, $request->user(), 'seller', (string) $request->input('note'));

            return $this->ok($rejected->toApiArray(), 'บันทึกไม่อนุมัติคำขอแล้ว');
        });
    }

    public function sellerPreview(Request $request, string $channel, int $orderId): JsonResponse
    {
        return $this->handle(function () use ($request, $channel, $orderId) {
            $order = $this->sellerOrder($request, $channel, $orderId);

            return $this->ok($order instanceof FreshMarketOrder
                ? $this->fresh->preview($order)
                : $this->shop->preview($order, (int) $request->user()->id), 'ดึงข้อมูลคืนเงินสำเร็จ');
        });
    }

    public function sellerRefund(Request $request, string $channel, int $orderId): JsonResponse
    {
        $data = $this->validateRefundInput($request, true);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return $this->handle(function () use ($request, $channel, $orderId, $data) {
            $order = $this->sellerOrder($request, $channel, $orderId);
            $user = $request->user();

            try {
                $refund = $order instanceof FreshMarketOrder
                    ? $this->fresh->refund($order, $data, 'seller', $user)
                    : $this->shop->refund($order, $data, 'seller', $user);
            } catch (RefundException $e) {
                if ($e->errorCode() !== 'SELLER_NEEDS_APPROVAL') {
                    throw $e;
                }

                // ปล่อยเงินแล้ว → ส่งคำขอให้แอดมินอนุมัติแทน (ไม่มีเงินขยับ)
                $escalation = $this->requests->createSellerEscalation($user, $channel, $order, $data);

                return $this->ok(['escalated' => true, 'request' => $escalation->toApiArray()],
                    'ออเดอร์นี้ปล่อยเงินให้ร้านแล้ว ส่งคำขอคืนเงินให้แอดมินอนุมัติแล้ว', 202);
            }

            return $this->ok(['escalated' => false, 'refund' => $refund->toApiArray(true)],
                $refund->replayed ? 'รายการนี้คืนเงินไปแล้ว' : 'คืนเงินให้ลูกค้าแล้ว');
        });
    }

    // ╔══════════════════════════════════════════╗
    // ║  Helpers                                 ║
    // ╚══════════════════════════════════════════╝

    /**
     * ออเดอร์ของร้านผู้ใช้ (ไม่ใช่ร้านของออเดอร์ = 403)
     *
     * @throws RefundException
     */
    private function sellerOrder(Request $request, string $channel, int $orderId): FreshMarketOrder|Order
    {
        $order = $this->requests->resolveOrder($channel, $orderId);
        $this->requests->assertSellerOfOrder($order, $request->user());

        return $order;
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    private function validateRefundInput(Request $request, bool $requireReason): array|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'lines' => 'nullable|array|max:50',
            'lines.*.item_id' => 'required|integer|min:1',
            'lines.*.quantity' => 'required|integer|min:1|max:9999',
            'all_remaining' => 'nullable|boolean',
            'extra_amount' => 'nullable|numeric|min:0',
            'restock' => 'nullable|boolean',
            'reason' => ($requireReason ? 'required' : 'nullable').'|string|min:3|max:500',
            'note' => 'nullable|string|max:1000',
            'idempotency_key' => 'nullable|string|max:100|regex:/^[A-Za-z0-9_\-:.]+$/',
        ], [
            'reason.required' => 'กรุณาระบุเหตุผลที่คืนเงิน',
            'reason.min' => 'เหตุผลต้องมีอย่างน้อย 3 ตัวอักษร',
            'lines.*.item_id.required' => 'ระบุรายการสินค้าที่จะคืนให้ครบ',
            'lines.*.quantity.min' => 'จำนวนที่คืนต้องอย่างน้อย 1',
            'extra_amount.numeric' => 'ยอดเงินชดเชยไม่ถูกต้อง',
            'idempotency_key.regex' => 'รหัสกันทำรายการซ้ำไม่ถูกต้อง',
        ]);

        if ($validator->fails()) {
            return $this->error('VALIDATION_ERROR', (string) $validator->errors()->first(), 422, $validator->errors()->toArray());
        }

        return $validator->validated();
    }

    private function handle(callable $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (RefundException $e) {
            return $this->error($e->errorCode(), $e->getMessage(), $e->httpStatus());
        } catch (\Throwable $e) {
            Log::error('RefundAPI: ทำรายการล้มเหลว', [
                'user_id' => auth()->id(),
                'path' => request()->path(),
                'error' => SafeLog::exceptionMessage($e),
                'exception' => class_basename($e),
            ]);

            return $this->error('SERVER_ERROR', 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง', 500);
        }
    }

    private function ok(mixed $data, string $message = 'สำเร็จ', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    private function error(string $code, string $message, int $status, ?array $errors = null): JsonResponse
    {
        $body = ['success' => false, 'message' => $message, 'code' => $code];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status);
    }
}
