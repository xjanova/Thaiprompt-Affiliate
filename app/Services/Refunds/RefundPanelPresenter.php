<?php

namespace App\Services\Refunds;

use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\OrderRefundRequest;
use Illuminate\Support\Facades\Log;

/**
 * ข้อมูลกล่อง "คืนเงิน" ในหน้ารายละเอียดออเดอร์ของแอดมิน (อ่านอย่างเดียว — partial เรียกเอง ไม่ต้องแก้ controller หน้าออเดอร์)
 */
class RefundPanelPresenter
{
    public function __construct(
        private readonly FreshMarketRefundService $fresh,
        private readonly ShopRefundService $shop,
    ) {}

    /**
     * @return array{channel: string, order_id: int, preview: ?array, requests: \Illuminate\Support\Collection, refunds: \Illuminate\Support\Collection}
     */
    public function forOrder(FreshMarketOrder|Order $order): array
    {
        $channel = $order instanceof FreshMarketOrder ? OrderRefund::CHANNEL_FRESH_MARKET : OrderRefund::CHANNEL_SHOP;
        $preview = null;

        try {
            $preview = $order instanceof FreshMarketOrder ? $this->fresh->preview($order) : $this->shop->preview($order);
        } catch (\Throwable $e) {
            Log::warning('RefundPanel: preview failed', ['channel' => $channel, 'order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        return [
            'channel' => $channel,
            'order_id' => (int) $order->id,
            'preview' => $preview,
            'requests' => OrderRefundRequest::where('channel', $channel)->where('order_id', $order->id)->latest('id')->limit(20)->get(),
            'refunds' => OrderRefund::forOrder($channel, (int) $order->id)->get(),
        ];
    }
}
