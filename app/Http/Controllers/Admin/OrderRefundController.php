<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\RefundException;
use App\Http\Controllers\Controller;
use App\Models\FreshMarketOrder;
use App\Models\OrderRefund;
use App\Models\OrderRefundRequest;
use App\Services\Refunds\FreshMarketRefundService;
use App\Services\Refunds\RefundRequestService;
use App\Services\Refunds\ShopRefundService;
use App\Support\SafeLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * 💸 หลังบ้านเว็บ: คืนเงินบางรายการ / ส่วนที่เหลือ / หลังออเดอร์เสร็จ + ตัดสินคำขอคืนเงิน
 *
 * ฟอร์มอยู่ที่ resources/views/admin/refunds/partials/order-panel.blade.php (แทรกในหน้ารายละเอียดออเดอร์ตลาดไทยพร้อม + ร้านค้า)
 * เงินขยับผ่านบริการตัวเดียวกับแอปแอดมินเท่านั้น — สิทธิ์: กลุ่ม route admin (auth + role:admin,super_admin)
 */
class OrderRefundController extends Controller
{
    public function __construct(
        private readonly RefundRequestService $requests,
        private readonly FreshMarketRefundService $fresh,
        private readonly ShopRefundService $shop,
    ) {}

    /**
     * POST admin/refunds/orders/{channel}/{orderId}
     */
    public function store(Request $request, string $channel, int $orderId): RedirectResponse
    {
        $validated = $request->validate([
            'qty' => 'nullable|array',
            'qty.*' => 'nullable|integer|min:0|max:9999',
            'all_remaining' => 'nullable|boolean',
            'extra_amount' => 'nullable|numeric|min:0',
            'refund_delivery' => 'nullable|boolean',
            'restock' => 'nullable|boolean',
            'reason' => 'required|string|min:3|max:500',
            'idempotency_key' => 'nullable|string|max:100|regex:/^[A-Za-z0-9_\-:.]+$/',
        ], [
            'reason.required' => 'กรุณาระบุเหตุผลที่คืนเงิน',
            'reason.min' => 'เหตุผลต้องมีอย่างน้อย 3 ตัวอักษร',
            'qty.*.integer' => 'จำนวนที่คืนต้องเป็นจำนวนเต็ม',
            'extra_amount.numeric' => 'ยอดเงินชดเชยไม่ถูกต้อง',
        ]);

        // ฟอร์มส่งจำนวนต่อรายการ qty[item_id] = จำนวน (0 = ไม่คืน)
        $lines = [];
        foreach ((array) ($validated['qty'] ?? []) as $itemId => $qty) {
            if ((int) $qty > 0) {
                $lines[] = ['item_id' => (int) $itemId, 'quantity' => (int) $qty];
            }
        }

        $input = [
            'lines' => $lines,
            'all_remaining' => (bool) ($validated['all_remaining'] ?? false),
            'extra_amount' => $validated['extra_amount'] ?? 0,
            'refund_delivery' => (bool) ($validated['refund_delivery'] ?? false),
            'restock' => (bool) ($validated['restock'] ?? false),
            'reason' => $validated['reason'],
            'idempotency_key' => $validated['idempotency_key'] ?? null,
        ];

        return $this->run(function () use ($channel, $orderId, $input) {
            $order = $this->requests->resolveOrder($channel, $orderId);
            $refund = $order instanceof FreshMarketOrder
                ? $this->fresh->refund($order, $input, 'admin', auth()->user())
                : $this->shop->refund($order, $input, 'admin', auth()->user());

            return $refund->replayed
                ? 'รายการนี้คืนเงินไปแล้ว (กดซ้ำ — ไม่มีการคืนเงินซ้ำ)'
                : 'คืนเงิน ฿'.number_format((float) $refund->total_amount, 2).($refund->refund_method === OrderRefund::METHOD_MANUAL ? ' (รอแอดมินโอนเอง)' : ' เข้ากระเป๋าผู้ซื้อแล้ว');
        }, ['channel' => $channel, 'order_id' => $orderId]);
    }

    /**
     * POST admin/refunds/requests/{id}/approve
     */
    public function approve(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'note' => 'nullable|string|max:1000',
            'refund_delivery' => 'nullable|boolean',
            'restock' => 'nullable|boolean',
        ]);

        return $this->run(function () use ($id, $validated) {
            $refundRequest = OrderRefundRequest::find($id) ?? throw RefundException::make('NOT_FOUND', 'ไม่พบคำขอคืนเงิน', 404);
            $result = $this->requests->approve($refundRequest, auth()->user(), 'admin', array_filter([
                'note' => $validated['note'] ?? null,
                'restock' => isset($validated['restock']) ? (bool) $validated['restock'] : null,
                'refund_delivery' => isset($validated['refund_delivery']) ? (bool) $validated['refund_delivery'] : null,
            ], fn ($v) => $v !== null));

            return 'อนุมัติคำขอและคืนเงิน ฿'.number_format((float) ($result['refund']?->total_amount ?? 0), 2).' แล้ว';
        }, ['request_id' => $id]);
    }

    /**
     * POST admin/refunds/requests/{id}/reject
     */
    public function reject(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate(['note' => 'required|string|min:3|max:1000'], [
            'note.required' => 'กรุณาระบุเหตุผลที่ไม่อนุมัติ',
        ]);

        return $this->run(function () use ($id, $validated) {
            $refundRequest = OrderRefundRequest::find($id) ?? throw RefundException::make('NOT_FOUND', 'ไม่พบคำขอคืนเงิน', 404);
            $this->requests->reject($refundRequest, auth()->user(), 'admin', (string) $validated['note']);

            return 'บันทึกไม่อนุมัติคำขอคืนเงินแล้ว';
        }, ['request_id' => $id]);
    }

    /**
     * POST admin/refunds/{refundId}/mark-paid
     */
    public function markPaid(Request $request, int $refundId): RedirectResponse
    {
        $validated = $request->validate(['reference' => 'required|string|min:3|max:255'], [
            'reference.required' => 'กรุณาระบุเลขอ้างอิงการโอนเงินคืน',
        ]);

        return $this->run(function () use ($refundId, $validated) {
            $refund = OrderRefund::find($refundId) ?? throw RefundException::make('NOT_FOUND', 'ไม่พบรายการคืนเงิน', 404);
            $this->requests->markManualPayout($refund, auth()->user(), (string) $validated['reference']);

            return 'บันทึกการโอนเงินคืนแล้ว';
        }, ['refund_id' => $refundId]);
    }

    /**
     * GET admin/refunds/requests/{id}/photo
     */
    public function photo(int $id): Response
    {
        $refundRequest = OrderRefundRequest::find($id);
        $disk = Storage::disk(RefundRequestService::PHOTO_DISK);

        abort_if(! $refundRequest || ! $refundRequest->photo_path || ! $disk->exists($refundRequest->photo_path), 404);

        return $disk->response($refundRequest->photo_path, null, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * ทำรายการ → กลับหน้าเดิมพร้อมข้อความไทย (ข้อผิดพลาดที่ไม่คาดคิด = ข้อความกลาง ไม่มีเงินขยับเพราะ rollback แล้ว)
     *
     * @param  callable(): string  $callback
     */
    private function run(callable $callback, array $context): RedirectResponse
    {
        try {
            return redirect()->back()->with('success', $callback());
        } catch (RefundException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Admin refund failed', $context + ['admin_id' => auth()->id(), 'error' => SafeLog::exceptionMessage($e)]);

            return redirect()->back()->withInput()->with('error', 'คืนเงินไม่สำเร็จ ระบบยกเลิกรายการทั้งหมดแล้ว (ยังไม่มีเงินเคลื่อนไหว) กรุณาลองใหม่');
        }
    }
}
