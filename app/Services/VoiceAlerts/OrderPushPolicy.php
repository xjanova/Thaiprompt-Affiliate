<?php

namespace App\Services\VoiceAlerts;

use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\OrderConversation;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Services\Marketplace\MarketTimeouts;
use App\Services\OrderChat\OrderChatNotifier;
use App\Services\OrderChat\ShopCallReach;
use App\Support\NongPromptVoice;
use Illuminate\Support\Facades\Log;

/**
 * 🚦 ตัดสินก่อนส่ง push ของออเดอร์/งานไรเดอร์ (2026-12-23) — เรียกจาก SendNotificationPush ทันทีก่อนยิง
 *
 * ตอบ 4 เรื่อง:
 *   send  = ยังควรส่งไหม (ออเดอร์ถูกรับ/ยกเลิกแล้ว · งานมีคนรับแล้ว · ข้อเสนอหมดเวลา · ร้านปิดแล้ว = ไม่เตือนซ้ำ)
 *   alarm = ใช้ช่องเสียงปลุกได้ไหม (ร้านปิดอยู่ = ไม่ — ได้แจ้งเตือนธรรมดาที่เงียบตามเครื่อง)
 *   ttl   = อายุข้อความ (วินาที) เครื่องที่ออฟไลน์นานกว่านี้ไม่ต้องได้รับ (null = ค่าเดิม 24 ชม.)
 *   tag   = ป้ายของออเดอร์/งาน แจ้งเตือนใหม่ที่ป้ายเดียวกันแทนที่อันเก่าบนเครื่อง
 *
 * ❌ ไม่ใช้ collapse_key ของ FCM: เครื่องออฟไลน์เก็บได้แค่ 4 คีย์ ร้านที่มีหลายออเดอร์จะทำออเดอร์หาย
 * ตรวจไม่ได้ (ฐานข้อมูลสะดุด) = ส่งตามปกติ — ออเดอร์จ่ายเงินแล้ว ดังเกินดีกว่าเงียบ
 */
class OrderPushPolicy
{
    /**
     * อายุแจ้งเตือนออเดอร์ใหม่ของร้านค้า (วินาที) — ออเดอร์ร้านค้าที่ไม่กดรับไม่ถูกยกเลิกเอง
     * เครื่องที่ดับ/ไม่มีเน็ตข้ามคืนต้องยังได้รับตอนกลับมา · ตลาดไทยพร้อมใช้เวลาที่เหลือก่อนระบบยกเลิกแทน
     */
    public const NEW_ORDER_TTL = 86400;

    /**
     * อายุการเตือนซ้ำ — สั้นเสมอ แม้ช่วงที่เตือนห่างกัน 60 นาที
     * เครื่องที่กลับมาออนไลน์จึงได้แค่ "ออเดอร์ใหม่" ใบละครั้ง + การเตือนซ้ำล่าสุดไม่เกินช่วง 2 นาที ไม่ดังย้อนหลังเป็นชุด
     */
    public const REMINDER_TTL = 120;

    /** อายุข้อเสนองานแบบแจ้งทุกคน: อย่างน้อย/อย่างมาก (วินาที) — ข้อเสนอเฉพาะตัวใช้เวลาที่เหลือจริง */
    public const RIDER_OFFER_MIN_TTL = 60;

    public const RIDER_OFFER_MAX_TTL = 3600;

    public const RIDER_NEAR_TTL = 180;

    public const RIDER_ARRIVED_TTL = 600;

    public function __construct(
        private readonly ShopOpenState $shops,
        private readonly MarketTimeouts $timeouts,
    ) {}

    /**
     * @param  array<string, mixed>  $data  notifications.data
     * @return array{send: bool, alarm: bool, ttl: ?int, tag: ?string}
     */
    public function decide(int $userId, string $type, array $data): array
    {
        $voice = is_string($data['voice'] ?? null) ? $data['voice'] : null;
        $plain = ['send' => true, 'alarm' => NongPromptVoice::isAlarm($voice), 'ttl' => null, 'tag' => $this->tag($type, $data, $voice)];

        try {
            return match ($voice) {
                'seller_new_order' => $this->newOrder($userId, $type, $data, $plain),
                'seller_order_reminder', 'seller_order_urgent' => $this->reminder($userId, $type, $data, $plain),
                'seller_rider_near', 'seller_rider_arrived' => $this->riderAtShop($userId, $data, $voice, $plain),
                'rider_new_job' => $this->riderOffer($userId, $data, $plain),
                default => $plain,
            };
        } catch (\Throwable $e) {
            Log::warning('OrderPushPolicy: cannot check state, sending anyway', [
                'user_id' => $userId,
                'voice' => $voice,
                'error' => $e->getMessage(),
            ]);

            return $plain;
        }
    }

    /**
     * ออเดอร์ใหม่: ยกเลิก/คืนเงินแล้ว = ไม่ส่ง · รับไปแล้วหรือร้านปิดอยู่ = แจ้งธรรมดา · รออยู่ + ร้านเปิด = เสียงปลุก
     */
    private function newOrder(int $userId, string $type, array $data, array $decision): array
    {
        $order = $this->order($type, $data);
        if (! $order) {
            return $decision;
        }

        if ($this->isDead($order)) {
            return ['send' => false] + $decision;
        }

        $decision['alarm'] = $this->isWaitingFor($order, $userId) && $this->shops->isOpenForOrder($order, $userId);
        $decision['ttl'] = max(60, $this->acceptWindowSeconds($order) - (int) max(0, now()->getTimestamp() - ($this->startedAt($order) ?? now())->getTimestamp()));

        return $decision;
    }

    /**
     * เตือนซ้ำ: ร้านรับ/ปฏิเสธ/ออเดอร์ถูกยกเลิกแล้ว หรือร้านปิดแล้ว = ไม่ส่ง
     */
    private function reminder(int $userId, string $type, array $data, array $decision): array
    {
        $decision['ttl'] = self::REMINDER_TTL;

        if (! isset($data['order_id'])) {
            return $decision;
        }

        $order = $this->order($type, $data);
        $decision['send'] = $order !== null
            && ! $this->isDead($order)
            && $this->isWaitingFor($order, $userId)
            && $this->shops->isOpenForOrder($order, $userId);

        return $decision;
    }

    /**
     * ไรเดอร์ใกล้/ถึงร้าน: รับของไปแล้วหรืองานถูกยกเลิก = ไม่ส่ง · ร้านปิดอยู่ = แจ้งธรรมดา
     */
    private function riderAtShop(int $userId, array $data, string $voice, array $decision): array
    {
        $decision['ttl'] = $voice === 'seller_rider_near' ? self::RIDER_NEAR_TTL : self::RIDER_ARRIVED_TTL;

        $job = isset($data['job_id']) ? RiderJob::find((int) $data['job_id']) : null;
        if (! $job) {
            return $decision;
        }

        if (! in_array($job->status, ['accepted', 'picking_up'], true)) {
            return ['send' => false] + $decision;
        }

        $source = $job->deliverableSource();
        if ($source instanceof Order || $source instanceof FreshMarketOrder) {
            $decision['alarm'] = $this->shops->isOpenForOrder($source, $userId);
        }

        return $decision;
    }

    /**
     * งานใหม่ของไรเดอร์: มีคนรับแล้ว / ข้อเสนอเฉพาะตัวหมดเวลาหรือย้ายไปคนอื่น = ไม่ส่ง
     */
    private function riderOffer(int $userId, array $data, array $decision): array
    {
        $decision['ttl'] = self::RIDER_OFFER_MIN_TTL;

        $job = isset($data['job_id']) ? RiderJob::find((int) $data['job_id']) : null;
        if (! $job) {
            return $decision;
        }

        if (! $job->isOpen()) {
            return ['send' => false] + $decision;
        }

        $decision['ttl'] = $this->broadcastOfferSeconds($job);

        $locked = $job->preferred_until !== null && $job->preferred_until->isFuture();
        [$onlyRiderId, $until] = match (true) {
            $locked || ! empty($data['locked']) => [(int) $job->preferred_rider_id, $job->preferred_until],
            $job->dispatch_type === 'cascade' => [(int) $job->current_offer_rider_id, $job->offer_expires_at],
            default => [0, null],
        };

        if ($until === null && empty($data['locked'])) {
            return $decision;
        }

        $riderId = (int) Rider::where('user_id', $userId)->value('id');
        $seconds = $until ? (int) floor(now()->diffInSeconds($until, false)) : 0;
        if ($seconds <= 0 || $onlyRiderId !== $riderId) {
            return ['send' => false] + $decision;
        }

        $decision['ttl'] = $seconds;

        return $decision;
    }

    /**
     * งานที่แจ้งทุกคนยังเปิดรับได้อีกกี่วินาที (รอบหาไรเดอร์นี้ → เวลาที่ระบบยกเลิกเมื่อไม่มีคนรับ)
     *
     * แต่ละคนได้แจ้งเตือนงานนี้ครั้งเดียว → คนที่ไม่มีสัญญาณอยู่ชั่วครู่ต้องยังได้รับตอนสัญญาณกลับมา
     * ไม่รู้เวลาเริ่มหา / งานที่ระบบไม่ยกเลิกเอง (เช่น แอดมินสร้าง) = ค่าสูงสุด · เลยเวลายกเลิกแล้วแต่งานยังเปิดอยู่ = ค่าต่ำสุด
     */
    private function broadcastOfferSeconds(RiderJob $job): int
    {
        $startedAt = $job->searchStartedAt();
        if ($startedAt === null) {
            return self::RIDER_OFFER_MAX_TTL;
        }

        $left = $startedAt->getTimestamp() + $this->timeouts->noRiderAutoCancelMinutes() * 60 - now()->getTimestamp();

        if ($left < self::RIDER_OFFER_MAX_TTL) {
            // เงื่อนไขเดียวกับ RiderDispatchService::autoCancelNoRider
            $source = $job->deliverableSource();
            if (! $source || ! method_exists($source, 'riderCancelForNoRider')) {
                return self::RIDER_OFFER_MAX_TTL;
            }
        }

        return max(self::RIDER_OFFER_MIN_TTL, min(self::RIDER_OFFER_MAX_TTL, $left));
    }

    /**
     * ป้ายของออเดอร์/งาน — ใช้กับเสียงของร้าน, งานใหม่ของไรเดอร์ และข่าวยกเลิกออเดอร์ (แทนที่ "มีออเดอร์ใหม่" ที่ค้างบนจอ)
     */
    private function tag(string $type, array $data, ?string $voice): ?string
    {
        // สายสอบถามร้านที่ไม่ได้รับ → แทนที่แจ้งเตือนสายเข้าที่ยังดังอยู่บนเครื่อง
        if ($type === OrderChatNotifier::TYPE_MISSED_CALL && ($data['order_type'] ?? null) === OrderConversation::TYPE_INQUIRY && ! empty($data['call_id'])) {
            return ShopCallReach::pushTag((int) $data['call_id']);
        }

        if ($voice === 'rider_new_job') {
            return isset($data['job_id']) ? 'rider-job-'.(int) $data['job_id'] : null;
        }

        $sellerVoice = $voice !== null && (NongPromptVoice::CLIPS[$voice]['role'] ?? null) === 'seller';
        $cancelled = ($data['role'] ?? null) === 'seller' && str_starts_with((string) ($data['event'] ?? ''), 'cancelled');

        if ((! $sellerVoice && ! $cancelled) || empty($data['order_id'])) {
            return null;
        }

        return 'order-'.$this->source($type, $data).'-'.(int) $data['order_id'].'-seller';
    }

    private function source(string $type, array $data): string
    {
        return ($data['source'] ?? null) === 'fresh-market' || $type === 'fresh_market_order' ? 'fresh-market' : 'shop';
    }

    private function order(string $type, array $data): Order|FreshMarketOrder|null
    {
        if (empty($data['order_id'])) {
            return null;
        }

        return $this->source($type, $data) === 'fresh-market'
            ? FreshMarketOrder::with('seller')->find((int) $data['order_id'])
            : Order::with('items')->find((int) $data['order_id']);
    }

    private function isDead(Order|FreshMarketOrder $order): bool
    {
        return $order instanceof FreshMarketOrder
            ? $order->order_status === FreshMarketOrder::STATUS_CANCELLED
            : in_array($order->status, ['cancelled', 'refunded', 'failed'], true);
    }

    /** ยังรอผู้ขายคนนี้กดรับอยู่ไหม (เงื่อนไขเดียวกับ OrderVoiceAlertService ที่ไล่เตือน) */
    private function isWaitingFor(Order|FreshMarketOrder $order, int $sellerUserId): bool
    {
        if ($order instanceof FreshMarketOrder) {
            return $order->order_status === FreshMarketOrder::STATUS_PENDING
                && (int) ($order->seller?->user_id ?? 0) === $sellerUserId;
        }

        return in_array($order->status, ['pending', 'paid'], true)
            && $order->isReadyForFulfilment()
            && $order->items->contains(fn ($item) => (int) $item->seller_id === $sellerUserId && $item->status === 'pending');
    }

    private function startedAt(Order|FreshMarketOrder $order): ?\DateTimeInterface
    {
        return $order instanceof FreshMarketOrder ? $order->created_at : ($order->paid_at ?? $order->created_at);
    }

    private function acceptWindowSeconds(Order|FreshMarketOrder $order): int
    {
        return $order instanceof FreshMarketOrder
            ? min(self::NEW_ORDER_TTL, max(5, (int) Setting::get('fresh_market.pending_expiry_minutes', 30)) * 60)
            : self::NEW_ORDER_TTL;
    }
}
