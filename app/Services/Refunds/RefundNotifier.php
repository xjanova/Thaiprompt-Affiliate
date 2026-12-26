<?php

namespace App\Services\Refunds;

use App\Models\OrderRefund;
use App\Models\OrderRefundRequest;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * แจ้งเตือนเรื่องคืนเงิน (ผู้ซื้อ / ร้าน) — ภาษาไทย
 *
 * ช่องทาง: แจ้งเตือนในระบบ → NotificationService ส่งต่อเป็น Expo push เข้าแอปเอง
 * 🚫 ห้าม LINE push (โควต้า 300/เดือน — .claude/LINE_MESSAGING_RULES.md) · ส่งหลัง transaction commit เท่านั้น
 */
class RefundNotifier
{
    public const TYPE_REFUNDED = 'order_refunded';

    public const TYPE_REQUEST = 'order_refund_request';

    /**
     * คืนเงินสำเร็จ → แจ้งผู้ซื้อ + ร้านที่ถูกหักรายได้
     *
     * @param  array<int, int>  $sellerUserIds
     */
    public function refunded(OrderRefund $refund, array $sellerUserIds = []): void
    {
        $amount = number_format((float) $refund->total_amount, 2);
        $order = (string) $refund->order_number;
        $data = [
            'refund_id' => (int) $refund->id,
            'channel' => $refund->channel,
            'order_id' => (int) $refund->order_id,
            'order_number' => $order,
            'amount' => round((float) $refund->total_amount, 2),
        ];

        if ($refund->buyer_id && (float) $refund->total_amount > 0) {
            $message = $refund->refund_method === OrderRefund::METHOD_MANUAL
                ? "อนุมัติคืนเงิน ฿{$amount} ของคำสั่งซื้อ #{$order} แล้ว เจ้าหน้าที่จะโอนเงินให้คุณโดยตรง"
                : "คืนเงิน ฿{$amount} ของคำสั่งซื้อ #{$order} เข้ากระเป๋าเงินของคุณแล้ว";

            $this->send((int) $refund->buyer_id, self::TYPE_REFUNDED, 'คืนเงินคำสั่งซื้อแล้ว', $message, $data, '/user/wallet');
        }

        // แพลตฟอร์มออกเงินชดเชยเองล้วน ๆ = ร้านไม่ได้ถูกหักอะไร
        $shopUntouched = (float) $refund->items_amount <= 0 && $refund->extra_funded_by === OrderRefund::PAYER_PLATFORM;
        $shopNote = $shopUntouched ? 'แพลตฟอร์มเป็นผู้ออกเงิน รายได้ร้านไม่ถูกหัก' : 'รายได้ร้านจากรายการที่คืนถูกหักตามสัดส่วนแล้ว';

        foreach (array_unique(array_filter($sellerUserIds)) as $sellerId) {
            $this->send(
                (int) $sellerId,
                self::TYPE_REFUNDED,
                'มีการคืนเงินให้ลูกค้า',
                "คำสั่งซื้อ #{$order} คืนเงินลูกค้า ฿{$amount} — {$shopNote}",
                $data
            );
        }
    }

    /**
     * มีคำขอคืนเงินใหม่ → แจ้งร้าน (คำขอของผู้ซื้อ) / แจ้งผู้ซื้อว่ารับเรื่องแล้ว
     */
    public function requestCreated(OrderRefundRequest $request): void
    {
        $order = (string) $request->order_number;
        $data = ['request_id' => (int) $request->id, 'channel' => $request->channel, 'order_id' => (int) $request->order_id, 'order_number' => $order];

        if ($request->requested_role === 'buyer') {
            $this->send((int) $request->buyer_id, self::TYPE_REQUEST, 'ส่งคำขอคืนเงินแล้ว', "ระบบได้รับคำขอคืนเงินของคำสั่งซื้อ #{$order} แล้ว ร้านหรือเจ้าหน้าที่จะตรวจสอบโดยเร็ว", $data);

            if ($request->seller_user_id) {
                $this->send((int) $request->seller_user_id, self::TYPE_REQUEST, 'ลูกค้าขอคืนเงิน', "ลูกค้าขอคืนเงินคำสั่งซื้อ #{$order}: ".mb_substr((string) $request->reason, 0, 120), $data, null, 'high');
            }
        }
    }

    /**
     * คำขอถูกตัดสิน (อนุมัติ/ไม่อนุมัติ/ส่งต่อแอดมิน)
     */
    public function requestDecided(OrderRefundRequest $request): void
    {
        $order = (string) $request->order_number;
        $data = ['request_id' => (int) $request->id, 'channel' => $request->channel, 'order_id' => (int) $request->order_id, 'order_number' => $order, 'status' => $request->status];

        [$title, $message] = match ($request->status) {
            OrderRefundRequest::STATUS_APPROVED => ['อนุมัติคำขอคืนเงินแล้ว', "คำขอคืนเงินคำสั่งซื้อ #{$order} ได้รับการอนุมัติแล้ว"],
            OrderRefundRequest::STATUS_REJECTED => ['คำขอคืนเงินไม่ได้รับการอนุมัติ', "คำขอคืนเงินคำสั่งซื้อ #{$order} ไม่ได้รับการอนุมัติ".($request->review_note ? ': '.mb_substr($request->review_note, 0, 160) : '')],
            OrderRefundRequest::STATUS_ESCALATED => ['ส่งคำขอคืนเงินให้เจ้าหน้าที่แล้ว', "คำขอคืนเงินคำสั่งซื้อ #{$order} อยู่ระหว่างรอเจ้าหน้าที่อนุมัติ"],
            default => [null, null],
        };

        if ($title === null) {
            return;
        }

        $this->send((int) $request->buyer_id, self::TYPE_REQUEST, $title, $message, $data);

        // ร้านยื่นเอง (หลังปล่อยเงิน) → แจ้งร้านผลการอนุมัติด้วย
        if ($request->requested_role === 'seller' && $request->requested_by && $request->status !== OrderRefundRequest::STATUS_ESCALATED) {
            $this->send((int) $request->requested_by, self::TYPE_REQUEST, $title, $message, $data);
        }
    }

    protected function send(int $userId, string $type, string $title, string $message, array $data, ?string $url = null, string $priority = 'normal'): void
    {
        $callback = function () use ($userId, $type, $title, $message, $data, $url, $priority) {
            try {
                $user = User::find($userId);
                if ($user) {
                    app(NotificationService::class)->create($user, $type, $title, $message, $data + ['channel_hint' => 'orders'], $url, 'ดูรายละเอียด', $priority);
                }
            } catch (\Throwable $e) {
                Log::warning('RefundNotifier: สร้างแจ้งเตือนล้มเหลว', ['user_id' => $userId, 'type' => $type, 'error' => $e->getMessage()]);
            }
        };

        try {
            DB::afterCommit($callback);
        } catch (\Throwable $e) {
            $callback();
        }
    }
}
