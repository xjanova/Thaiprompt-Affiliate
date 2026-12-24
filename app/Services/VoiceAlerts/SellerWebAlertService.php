<?php

namespace App\Services\VoiceAlerts;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RiderJob;
use App\Models\User;

/**
 * 🔔 เรื่องที่ต้องส่งเสียงบนหน้าเว็บของร้าน (2026-12-23) — ร้านที่เปิดเว็บทิ้งไว้ต้องรู้เท่ากับร้านที่ใช้แอป
 *
 * - ออเดอร์จ่ายเงินแล้วที่ร้านยังไม่รับ (เงื่อนไขเดียวกับ OrderVoiceAlertService)
 * - ไรเดอร์ใกล้ถึง/ถึงร้านแล้ว (ขั้นที่ตัดสินไว้แล้วใน riderMoved)
 *
 * ร้านปิดอยู่ (ShopOpenState) = ไม่ส่งอะไรเลย → เงียบ · อ่านอย่างเดียว ไม่เขียนอะไร
 */
class SellerWebAlertService
{
    public const KIND_NEW_ORDER = 'new_order';

    public const KIND_RIDER_NEAR = 'rider_near';

    public const KIND_RIDER_ARRIVED = 'rider_arrived';

    private const LIMIT = 30;

    public function __construct(
        private readonly ShopOpenState $shops,
        private readonly OrderVoiceAlertService $voice,
    ) {}

    /**
     * @return array<int, array{key: string, source: string, kind: string, order_number: string, url: string}>
     */
    public function forUser(User $user): array
    {
        return array_merge($this->marketAlerts((int) $user->id), $this->foodAlerts((int) $user->id));
    }

    /** @return array<int, array<string, string>> */
    private function marketAlerts(int $sellerId): array
    {
        $since = now()->subHours(OrderVoiceAlertService::LOOKBACK_HOURS);

        $orders = Order::query()
            ->whereIn('status', ['pending', 'paid'])
            ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('payment_method', 'cod'))
            ->where(fn ($q) => $q->where('paid_at', '>=', $since)
                ->orWhere(fn ($q) => $q->whereNull('paid_at')->where('created_at', '>=', $since)))
            ->whereIn('id', OrderItem::where('seller_id', $sellerId)->where('status', 'pending')->select('order_id'))
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->filter(fn (Order $order) => $order->isReadyForFulfilment());

        $jobs = $this->incomingJobs((new Order)->getMorphClass(), OrderItem::where('seller_id', $sellerId)->select('order_id'));
        $jobOrders = $jobs->isEmpty() ? collect() : Order::whereIn('id', $jobs->pluck('source_id'))->get()->keyBy('id');

        $open = [];
        $isOpen = function (Order $order) use (&$open, $sellerId): bool {
            return $open[(int) $order->store_id] ??= $this->shops->isOpenForOrder($order, $sellerId);
        };

        $alerts = [];
        foreach ($orders as $order) {
            if ($isOpen($order)) {
                $alerts[] = $this->row('shop', self::KIND_NEW_ORDER, (int) $order->id, $order->order_number, route('seller.orders.show', $order));
            }
        }
        foreach ($jobs as $job) {
            $order = $jobOrders->get($job->source_id);
            $kind = $this->riderKind($job);
            if ($order && $kind && $isOpen($order)) {
                $alerts[] = $this->row('shop', $kind, (int) $job->id, $order->order_number, route('seller.orders.show', $order));
            }
        }

        return $alerts;
    }

    /** @return array<int, array<string, string>> */
    private function foodAlerts(int $userId): array
    {
        $shop = FreshMarketSeller::where('user_id', $userId)->first();
        if (! $shop || ! $this->shops->food($shop)['open']) {
            return [];
        }

        $alerts = FreshMarketOrder::where('seller_id', $shop->id)
            ->where('order_status', FreshMarketOrder::STATUS_PENDING)
            ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('payment_method', 'cod'))
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get(['id', 'order_number'])
            ->map(fn (FreshMarketOrder $order) => $this->row('food', self::KIND_NEW_ORDER, (int) $order->id, $order->order_number, route('taladsod.seller.orders.show', $order->id)))
            ->all();

        $jobs = $this->incomingJobs((new FreshMarketOrder)->getMorphClass(), FreshMarketOrder::where('seller_id', $shop->id)->select('id'));
        $numbers = $jobs->isEmpty() ? collect() : FreshMarketOrder::whereIn('id', $jobs->pluck('source_id'))->pluck('order_number', 'id');
        foreach ($jobs as $job) {
            if ($kind = $this->riderKind($job)) {
                $alerts[] = $this->row('food', $kind, (int) $job->id, $numbers->get($job->source_id), route('taladsod.seller.orders.show', $job->source_id));
            }
        }

        return $alerts;
    }

    /**
     * งานไรเดอร์ที่กำลังมารับของของออเดอร์ชุดนี้
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $orderIds
     * @return \Illuminate\Support\Collection<int, RiderJob>
     */
    private function incomingJobs(string $sourceType, $orderIds)
    {
        return RiderJob::query()
            ->whereIn('status', ['accepted', 'picking_up'])
            ->whereNotNull('rider_id')
            ->where('source_type', $sourceType)
            ->whereIn('source_id', $orderIds)
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get(['id', 'rider_id', 'status', 'source_type', 'source_id']);
    }

    private function riderKind(RiderJob $job): ?string
    {
        return match ($this->voice->announcedPickupStage($job)) {
            'arrived' => self::KIND_RIDER_ARRIVED,
            'near' => self::KIND_RIDER_NEAR,
            default => null,
        };
    }

    /** @return array{key: string, source: string, kind: string, order_number: string, url: string} */
    private function row(string $source, string $kind, int $id, ?string $number, string $url): array
    {
        return ['key' => "{$source}:{$kind}:{$id}", 'source' => $source, 'kind' => $kind, 'order_number' => (string) $number, 'url' => $url];
    }
}
