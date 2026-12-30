<?php

namespace App\Services\OrderChat;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\OrderConversation;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\ServiceBooking;
use App\Models\ShopInquiry;
use App\Services\Moderation\PartyCatalog;
use App\Services\Moderation\PartyResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

/**
 * หาออเดอร์ + ผู้ร่วมห้องแชท (ผู้ซื้อ · ร้าน · ไรเดอร์ปัจจุบัน) + ห้องเปิด/ปิด
 *
 * ออเดอร์ที่มีห้องแชท:
 *   - ร้านค้า (shop)        : เฉพาะออเดอร์ส่งด้วยไรเดอร์ (delivery_method = rider) หรือมีงานไรเดอร์แล้ว
 *                             ออเดอร์พัสดุ/รับเองที่ร้านใช้แชทผู้ซื้อ↔ร้านแบบเดิม (order_messages) — ไม่ทำห้องซ้อนสองห้อง
 *   - ตลาดไทยพร้อม (fresh-market) : ทุกออเดอร์ (เดิมไม่มีแชทเลย)
 *   - เรียกบริการ (service)  : หลังมีผู้ให้บริการรับงานแล้ว (คืนงาน = ห้องหายจนกว่าจะมีคนใหม่รับ)
 *
 * ไรเดอร์ = ไรเดอร์ของงานล่าสุดของออเดอร์ที่ไม่ถูกยกเลิกและมีคนรับ — คืนงาน (rider_id = null) = ออกจากห้องทันที
 * ห้องอ่านอย่างเดียวหลังออเดอร์ส่งถึง/ยกเลิกเกิน read_only_after_hours ชั่วโมง
 */
class OrderChatResolver
{
    public function __construct(
        private readonly PartyResolver $parties,
        private readonly OrderChatSettings $settings,
    ) {}

    /**
     * โหลดออเดอร์จากชนิด + id (ไม่รู้จัก/ไม่พบ = null)
     */
    public function loadOrder(string $orderType, int $orderId): ?Model
    {
        if ($orderId <= 0) {
            return null;
        }

        return match ($orderType) {
            OrderConversation::TYPE_SHOP => Order::query()->find($orderId),
            OrderConversation::TYPE_FRESH_MARKET => FreshMarketOrder::query()->find($orderId),
            OrderConversation::TYPE_SERVICE => ServiceBooking::query()->find($orderId),
            OrderConversation::TYPE_INQUIRY => ShopInquiry::query()->find($orderId),
            default => null,
        };
    }

    /**
     * สร้าง context ของออเดอร์ (ยังไม่สร้างห้อง) — ออเดอร์ไม่มีห้องแชท = null
     */
    public function context(string $orderType, int $orderId): ?OrderChatContext
    {
        $order = $this->loadOrder($orderType, $orderId);
        if ($order instanceof ShopInquiry) {
            return $this->inquiryContext($order);
        }
        if (! $order || ! $this->eligible($order)) {
            return null;
        }

        $job = $this->currentRiderJob($order);

        return new OrderChatContext(
            $orderType,
            $order,
            $this->participantsFor($order, $job),
            $job,
            $this->endedAt($order),
            $this->settings->readOnlyAfterHours(),
            OrderConversation::query()->where('order_type', $orderType)->where('order_id', $order->getKey())->first(),
            // ผู้ให้บริการเห็นแชตตั้งแต่ตัวเองรับงาน (ไม่เห็นที่ลูกค้าคุยกับคนก่อนหน้าที่คืนงานไป)
            $order instanceof ServiceBooking && $order->provider_accepted_at ? Carbon::instance($order->provider_accepted_at) : null,
        );
    }

    /**
     * สายสอบถามร้าน: คู่สายคือลูกค้ากับเจ้าของร้าน (ร้านหายไปแล้ว = null)
     *
     * ใช้ชื่อของร้านที่ลูกค้ากดโทร — เจ้าของคนเดียวมีได้ทั้งร้านตลาดไทยพร้อมและร้าน e-commerce
     */
    private function inquiryContext(ShopInquiry $inquiry): ?OrderChatContext
    {
        $shop = ShopInquiry::findShop($inquiry->shop_type, $inquiry->shop_id);
        $ownerId = (int) $shop?->user_id;
        $buyerId = $inquiry->buyer_user_id;
        if (! $shop || $ownerId <= 0 || $buyerId <= 0 || $ownerId === $buyerId) {
            return null;
        }

        $buyerName = $this->parties->displayNames([$buyerId], PartyCatalog::ROLE_BUYER)[$buyerId] ?? 'ลูกค้า';

        return new OrderChatContext(
            OrderConversation::TYPE_INQUIRY,
            $inquiry,
            [
                $buyerId => ['user_id' => $buyerId, 'role' => PartyCatalog::ROLE_BUYER, 'name' => (string) $buyerName],
                $ownerId => ['user_id' => $ownerId, 'role' => PartyCatalog::ROLE_STORE, 'name' => ShopInquiry::nameOf($shop)],
            ],
            null,
            null,
            $this->settings->readOnlyAfterHours(),
            OrderConversation::query()->where('order_type', OrderConversation::TYPE_INQUIRY)->where('order_id', $inquiry->id)->first(),
        );
    }

    /**
     * context + สร้างห้องถ้ายังไม่มี (กดพร้อมกันสองเครื่อง = ได้ห้องเดียว)
     */
    public function ensureConversation(OrderChatContext $context): OrderConversation
    {
        if ($context->conversation) {
            return $context->conversation;
        }

        $identity = ['order_type' => $context->orderType, 'order_id' => $context->orderId()];

        try {
            $conversation = OrderConversation::query()->firstOrCreate($identity, ['message_count' => 0]);
        } catch (QueryException $e) {
            $conversation = OrderConversation::query()->where($identity)->first();
            if (! $conversation) {
                throw $e;
            }
        }

        $context->conversation = $conversation;

        return $conversation;
    }

    /**
     * ชนิดออเดอร์ของโมเดล (shop | fresh-market)
     */
    public static function typeOf(Model $order): ?string
    {
        return match (true) {
            $order instanceof Order => OrderConversation::TYPE_SHOP,
            $order instanceof FreshMarketOrder => OrderConversation::TYPE_FRESH_MARKET,
            $order instanceof ServiceBooking => OrderConversation::TYPE_SERVICE,
            default => null,
        };
    }

    /**
     * ออเดอร์นี้มีห้องแชทหรือไม่
     */
    public function eligible(Model $order): bool
    {
        if ($order instanceof FreshMarketOrder) {
            return true;
        }

        if ($order instanceof ServiceBooking) {
            return $order->provider_id !== null && $order->provider_accepted_at !== null;
        }

        if ($order instanceof Order) {
            return $order->delivery_method === Order::DELIVERY_RIDER
                || RiderJob::query()->forSource($order)->exists();
        }

        return false;
    }

    /**
     * งานไรเดอร์ปัจจุบันของออเดอร์ (งานล่าสุดที่มีคนรับและไม่ถูกยกเลิก)
     */
    public function currentRiderJob(Model $order): ?RiderJob
    {
        if ($order instanceof ServiceBooking) {
            return null;
        }

        $query = RiderJob::query()->forSource($order);

        if ($order instanceof FreshMarketOrder && $order->rider_job_id) {
            $query = RiderJob::query()->where(function ($q) use ($order) {
                $q->whereKey($order->rider_job_id)
                    ->orWhere(fn ($w) => $w->where('source_type', $order->getMorphClass())->where('source_id', $order->getKey()));
            });
        }

        return $query->whereNotNull('rider_id')
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * ผู้ร่วมห้อง
     *
     * @return array<int, array{user_id: int, role: string, name: string}>
     */
    public function participantsFor(Model $order, ?RiderJob $job): array
    {
        $roles = []; // user_id => role (ไรเดอร์ > ร้าน > ผู้ซื้อ)

        $buyerId = $order instanceof FreshMarketOrder ? (int) $order->getAttribute('buyer_id') : (int) $order->getAttribute('user_id');
        if ($buyerId > 0) {
            $roles[$buyerId] = PartyCatalog::ROLE_BUYER;
        }

        $storeIds = match (true) {
            $order instanceof Order => $order->sellerIds(),
            $order instanceof FreshMarketOrder => [(int) FreshMarketSeller::query()->whereKey($order->getAttribute('seller_id'))->value('user_id')],
            default => [],
        };
        foreach ($storeIds as $storeId) {
            if ((int) $storeId > 0) {
                $roles[(int) $storeId] = PartyCatalog::ROLE_STORE;
            }
        }

        if ($order instanceof ServiceBooking) {
            $providerUserId = (int) $order->provider?->user_id;
            if ($providerUserId > 0) {
                $roles[$providerUserId] = PartyCatalog::ROLE_PROVIDER;
            }
        }

        if ($job && $job->rider_id) {
            $riderUserId = (int) Rider::withTrashed()->whereKey($job->rider_id)->value('user_id');
            if ($riderUserId > 0) {
                $roles[$riderUserId] = PartyCatalog::ROLE_RIDER;
            }
        }

        $byRole = [];
        foreach ($roles as $userId => $role) {
            $byRole[$role][] = $userId;
        }

        $names = [];
        foreach ($byRole as $role => $ids) {
            $names += $this->parties->displayNames($ids, $role);
        }

        $out = [];
        foreach ($roles as $userId => $role) {
            $out[$userId] = [
                'user_id' => $userId,
                'role' => $role,
                'name' => (string) ($names[$userId] ?? PartyCatalog::roleLabel($role)),
            ];
        }

        return $out;
    }

    /**
     * เวลาที่ออเดอร์จบ (ส่งถึง/เสร็จ/ยกเลิก/คืนเงิน/ส่งไม่สำเร็จ) — null = ยังไม่จบ
     */
    public function endedAt(Model $order): ?Carbon
    {
        $at = function (string ...$columns) use ($order): Carbon {
            foreach ($columns as $column) {
                $value = $order->getAttribute($column);
                if ($value instanceof \DateTimeInterface) {
                    return Carbon::instance($value);
                }
                if (is_string($value) && $value !== '') {
                    return Carbon::parse($value);
                }
            }

            return Carbon::instance($order->getAttribute('updated_at') ?? now());
        };

        if ($order instanceof Order) {
            return match ((string) $order->status) {
                'delivered', 'completed' => $at('delivered_at', 'store_picked_up_at'),
                'cancelled', 'refunded' => $at('cancelled_at', 'refunded_at'),
                default => null,
            };
        }

        if ($order instanceof ServiceBooking) {
            return match ((string) $order->status) {
                'completed' => $at('completed_at'),
                'cancelled' => $at('cancelled_at'),
                default => null,
            };
        }

        if ($order instanceof FreshMarketOrder) {
            return match ((string) $order->order_status) {
                FreshMarketOrder::STATUS_DELIVERED, FreshMarketOrder::STATUS_COMPLETED => $at('delivered_at', 'completed_at'),
                FreshMarketOrder::STATUS_CANCELLED => $at('cancelled_at'),
                FreshMarketOrder::STATUS_DELIVERY_FAILED => $at('updated_at'),
                default => null,
            };
        }

        return null;
    }
}
