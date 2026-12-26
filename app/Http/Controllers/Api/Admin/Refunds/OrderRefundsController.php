<?php

namespace App\Http\Controllers\Api\Admin\Refunds;

use App\Exceptions\RefundException;
use App\Http\Controllers\Api\Admin\Approvals\Concerns\ApprovalResponses;
use App\Http\Controllers\Controller;
use App\Models\FreshMarketOrder;
use App\Models\OrderRefund;
use App\Models\OrderRefundRequest;
use App\Services\Refunds\FreshMarketRefundService;
use App\Services\Refunds\RefundRequestService;
use App\Services\Refunds\ShopRefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * 💸 แอปแอดมิน: คืนเงิน (บางรายการ / ส่วนที่เหลือทั้งหมด / หลังออเดอร์เสร็จ) + คิวคำขอคืนเงิน
 *
 * ทุก endpoint เขียนเคลื่อนเงินผ่าน FreshMarketRefundService / ShopRefundService / RefundRequestService เท่านั้น
 * (ตัวเดียวกับหน้าเว็บแอดมิน — ไม่มีตรรกะเงินในไฟล์นี้) · สิทธิ์: แอดมิน (admin.api — เว็บใช้ role:admin,super_admin)
 * สัญญา JSON: docs/ADMIN_APP_API.md หัวข้อ "Refunds"
 */
class OrderRefundsController extends Controller
{
    use ApprovalResponses;

    public const STATUS_FILTERS = ['open', 'pending', 'escalated', 'approved', 'rejected', 'all'];

    public function __construct(
        private readonly RefundRequestService $requests,
        private readonly FreshMarketRefundService $fresh,
        private readonly ShopRefundService $shop,
    ) {}

    /**
     * GET /api/admin/refunds/requests?status=open&channel=&page=&per_page=
     */
    public function requests(Request $request): JsonResponse
    {
        $data = $this->validateInput($request, [
            'status' => 'nullable|in:'.implode(',', self::STATUS_FILTERS),
            'channel' => 'nullable|in:'.implode(',', OrderRefund::CHANNELS),
        ] + $this->pagingRules(), [
            'status.in' => 'ตัวกรองสถานะไม่ถูกต้อง',
            'channel.in' => 'ประเภทคำสั่งซื้อไม่ถูกต้อง',
        ]);

        $status = (string) ($data['status'] ?? 'open');
        $query = OrderRefundRequest::query()
            ->with('buyer:id,name,member_number')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when(isset($data['channel']), fn ($q) => $q->where('channel', $data['channel']))
            ->orderBy('id');

        $page = $query->paginate((int) ($data['per_page'] ?? 20));

        return $this->paged($page, $page->getCollection()->map(fn (OrderRefundRequest $r) => $r->toApiArray() + [
            'buyer' => $this->personRef($r->buyer),
            'photo_url' => $r->photo_path ? route('api.admin.refunds.requests.photo', $r->id) : null,
            'waiting_minutes' => $this->minutesSince($r->escalated_at ?? $r->created_at),
        ])->all());
    }

    /**
     * GET /api/admin/refunds/requests/{id}
     */
    public function showRequest(int $id): JsonResponse
    {
        $refundRequest = OrderRefundRequest::with('buyer:id,name,member_number')->find($id);
        if (! $refundRequest) {
            return $this->notFound('ไม่พบคำขอคืนเงิน');
        }

        try {
            $order = $this->requests->resolveOrder($refundRequest->channel, (int) $refundRequest->order_id);
            $preview = $order instanceof FreshMarketOrder ? $this->fresh->preview($order) : $this->shop->preview($order);
        } catch (RefundException $e) {
            $preview = null;
        }

        return $this->ok($refundRequest->toApiArray() + [
            'buyer' => $this->personRef($refundRequest->buyer),
            'photo_url' => $refundRequest->photo_path ? route('api.admin.refunds.requests.photo', $refundRequest->id) : null,
            'order' => $preview,
        ]);
    }

    /**
     * GET /api/admin/refunds/requests/{id}/photo — รูปประกอบ (private disk)
     */
    public function photo(int $id): Response
    {
        $refundRequest = OrderRefundRequest::find($id);
        $disk = Storage::disk(RefundRequestService::PHOTO_DISK);

        if (! $refundRequest || ! $refundRequest->photo_path || ! $disk->exists($refundRequest->photo_path)) {
            return $this->notFound('ไม่พบรูปประกอบ');
        }

        return $disk->response($refundRequest->photo_path, null, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * POST /api/admin/refunds/requests/{id}/approve  body: { lines?, all_remaining?, extra_amount?, refund_delivery?, restock?, note? }
     */
    public function approve(Request $request, int $id): JsonResponse
    {
        $data = $this->validateInput($request, $this->refundRules(false), $this->refundMessages());
        $refundRequest = OrderRefundRequest::find($id);
        if (! $refundRequest) {
            return $this->notFound('ไม่พบคำขอคืนเงิน');
        }

        return $this->run(function () use ($request, $refundRequest, $data) {
            $result = $this->requests->approve($refundRequest, $request->user(), 'admin', array_filter([
                'lines' => $data['lines'] ?? null,
                'all_remaining' => $data['all_remaining'] ?? null,
                'extra_amount' => $data['extra_amount'] ?? null,
                'refund_delivery' => $data['refund_delivery'] ?? null,
                'restock' => $data['restock'] ?? null,
                'note' => $data['note'] ?? null,
            ], fn ($v) => $v !== null));

            return $this->ok([
                'request' => $result['request']->toApiArray(),
                'refund' => $result['refund']?->toApiArray(true),
            ], 'อนุมัติและคืนเงินแล้ว');
        }, 'refund_request_approve');
    }

    /**
     * POST /api/admin/refunds/requests/{id}/reject  body: { note }
     */
    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $this->validateInput($request, ['note' => 'required|string|min:3|max:1000'], [
            'note.required' => 'กรุณาระบุเหตุผลที่ไม่อนุมัติ',
            'note.min' => 'เหตุผลต้องมีอย่างน้อย 3 ตัวอักษร',
        ]);
        $refundRequest = OrderRefundRequest::find($id);
        if (! $refundRequest) {
            return $this->notFound('ไม่พบคำขอคืนเงิน');
        }

        return $this->run(fn () => $this->ok(
            $this->requests->reject($refundRequest, $request->user(), 'admin', (string) $data['note'])->toApiArray(),
            'บันทึกไม่อนุมัติคำขอแล้ว'
        ), 'refund_request_reject');
    }

    /**
     * GET /api/admin/refunds/orders/{channel}/{orderId} — รายการที่คืนได้ + เพดาน + ประวัติการคืน
     */
    public function preview(string $channel, int $orderId): JsonResponse
    {
        return $this->run(function () use ($channel, $orderId) {
            $order = $this->requests->resolveOrder($channel, $orderId);

            return $this->ok($order instanceof FreshMarketOrder ? $this->fresh->preview($order) : $this->shop->preview($order));
        }, 'refund_preview');
    }

    /**
     * POST /api/admin/refunds/orders/{channel}/{orderId}
     * body: { lines: [{item_id, quantity}], all_remaining?, extra_amount?, refund_delivery?, restock?, reason, idempotency_key }
     */
    public function refund(Request $request, string $channel, int $orderId): JsonResponse
    {
        $data = $this->validateInput($request, $this->refundRules(true), $this->refundMessages());

        return $this->run(function () use ($request, $channel, $orderId, $data) {
            $order = $this->requests->resolveOrder($channel, $orderId);
            $refund = $order instanceof FreshMarketOrder
                ? $this->fresh->refund($order, $data, 'admin', $request->user())
                : $this->shop->refund($order, $data, 'admin', $request->user());

            return $this->ok(['refund' => $refund->toApiArray(true), 'replayed' => $refund->replayed],
                $refund->replayed ? 'รายการนี้คืนเงินไปแล้ว (คำขอซ้ำ)' : 'คืนเงินแล้ว', $refund->replayed ? 200 : 201);
        }, 'refund_create');
    }

    /**
     * POST /api/admin/refunds/{refundId}/mark-paid  body: { reference } — บันทึกว่าโอนคืนเองแล้ว (วิธีคืน manual)
     */
    public function markPaid(Request $request, int $refundId): JsonResponse
    {
        $data = $this->validateInput($request, ['reference' => 'required|string|min:3|max:255'], [
            'reference.required' => 'กรุณาระบุเลขอ้างอิงการโอนเงินคืน',
        ]);
        $refund = OrderRefund::find($refundId);
        if (! $refund) {
            return $this->notFound('ไม่พบรายการคืนเงิน');
        }

        return $this->run(fn () => $this->ok(
            $this->requests->markManualPayout($refund, $request->user(), (string) $data['reference'])->toApiArray(true),
            'บันทึกการโอนเงินคืนแล้ว'
        ), 'refund_mark_paid');
    }

    /**
     * @return array<string, mixed>
     */
    private function refundRules(bool $requireReason): array
    {
        return [
            'lines' => 'nullable|array|max:50',
            'lines.*.item_id' => 'required|integer|min:1',
            'lines.*.quantity' => 'required|integer|min:1|max:9999',
            'all_remaining' => 'nullable|boolean',
            'extra_amount' => 'nullable|numeric|min:0',
            'refund_delivery' => 'nullable|boolean',
            'restock' => 'nullable|boolean',
            'reason' => ($requireReason ? 'required' : 'nullable').'|string|min:3|max:500',
            'note' => 'nullable|string|max:1000',
            'idempotency_key' => 'nullable|string|max:100|regex:/^[A-Za-z0-9_\-:.]+$/',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function refundMessages(): array
    {
        return [
            'reason.required' => 'กรุณาระบุเหตุผลที่คืนเงิน',
            'reason.min' => 'เหตุผลต้องมีอย่างน้อย 3 ตัวอักษร',
            'lines.array' => 'รายการที่คืนไม่ถูกต้อง',
            'lines.*.item_id.required' => 'ระบุรายการสินค้าที่จะคืนให้ครบ',
            'lines.*.quantity.min' => 'จำนวนที่คืนต้องอย่างน้อย 1',
            'extra_amount.numeric' => 'ยอดเงินชดเชยไม่ถูกต้อง',
            'idempotency_key.regex' => 'รหัสกันทำรายการซ้ำไม่ถูกต้อง',
        ];
    }

    /**
     * RefundException → envelope ของแอป (ข้อความไทย) · อื่นๆ → 500 ข้อความกลาง (log ผ่าน SafeLog)
     */
    private function run(callable $callback, string $action): JsonResponse
    {
        try {
            return $callback();
        } catch (RefundException $e) {
            return $this->fail($e->getMessage(), $e->errorCode(), $e->httpStatus());
        } catch (\Throwable $e) {
            return $this->serverError($action, $e);
        }
    }
}
