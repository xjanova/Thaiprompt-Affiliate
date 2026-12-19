<?php

namespace App\Services\VoiceAlerts;

use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use App\Services\NotificationService;
use App\Services\RiderNotificationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 🔊 แจ้งเตือนเสียงน้องพร้อมตามสถานการณ์จริงของออเดอร์ (แอปเท่านั้น — เว็บได้แค่แจ้งเตือนในกล่อง)
 *
 * 1) ไรเดอร์ใกล้/ถึง (เรียกทุกครั้งที่แอปไรเดอร์ส่งพิกัด — RiderGpsTrackingService::recordRiderLocation)
 *    ช่วงไปรับของ:  ใกล้ร้าน → ร้าน "เตรียมของ" + ไรเดอร์ "ใกล้ถึงร้าน" · ถึงร้าน → ร้าน "ส่งของให้ไรเดอร์" (+ เปิด QR รับของ)
 *    ช่วงไปส่ง:     ใกล้ผู้ซื้อ → ผู้ซื้อ "เตรียมรับของ" + ไรเดอร์ "เตรียมปิดงาน (รหัส/QR)"
 *                   ถึงผู้ซื้อ → ผู้ซื้อ "สแกน QR ของไรเดอร์ / บอกรหัส 6 หลัก" (งานที่ต้องส่งมอบด้วยรหัส) หรือ "ออกไปรับของ"
 *
 * 2) ร้านยังไม่กดรับออเดอร์ (คำสั่ง voice-alerts:remind-unaccepted ทุกนาที)
 *    เตือนร้านเป็นระยะ → ใกล้หมดเวลา: เตือนด่วน + บอกผู้ซื้อว่ากำลังตามร้าน → ครบเวลา: แจ้งผู้ซื้อให้เลือกรอต่อ/ยกเลิก
 *    ตลาดสดมีระบบยกเลิกอัตโนมัติเมื่อครบเวลาอยู่แล้ว (fresh-market:sweep-orders) → ไม่มีขั้น "ครบเวลา" ซ้ำ
 *
 * ทุกข้อความไปทาง NotificationService::create (กล่องแจ้งเตือน + push ผ่าน SendNotificationPush)
 * data.voice = คลิปน้องพร้อม → ExpoPushService เลือกช่องเสียงเฉพาะเครื่องที่รองรับ
 * ❌ ไม่ใช้ LINE push (โควต้า 300/เดือน) · ทุกเมธอดห้าม throw (งานหลักต้องไม่พังเพราะแจ้งเตือน)
 * กันซ้ำด้วย Cache::add ต่อ (งาน/ออเดอร์ × ขั้น) — แคชถูกล้าง = อย่างมากแจ้งขั้นปัจจุบันซ้ำ 1 ครั้ง
 */
class OrderVoiceAlertService
{
    /** ค่าเริ่มต้นระยะ "ใกล้ถึง" / "ถึงแล้ว" (เมตร) */
    public const DEFAULT_NEAR_METERS = 800;

    public const DEFAULT_ARRIVED_METERS = 120;

    /** พิกัดที่คลาดเคลื่อนเกินนี้ (เมตร) ไม่ใช้ตัดสินว่าใกล้/ถึง */
    public const MAX_ACCURACY_METERS = 150;

    /** ค่าเริ่มต้นเวลาที่ร้านต้องกดรับออเดอร์ร้านค้า (นาที) */
    public const DEFAULT_ACCEPT_DEADLINE_MINUTES = 15;

    /** เตือนร้านเป็นระยะที่นาทีเหล่านี้ (นับจากจ่ายเงิน/สั่งแบบเก็บปลายทาง) */
    public const REMINDER_MINUTES = [2, 5, 9];

    /** หลังครบเวลาแล้วเลิกตาม (นาที) — ออเดอร์ค้างเก่าไม่โดนเตือนรัว */
    public const FOLLOW_UP_WINDOW_MINUTES = 30;

    private const DEDUPE_HOURS = 12;

    public function __construct(private readonly NotificationService $notifications) {}

    // =====================================================
    // 1) ไรเดอร์ใกล้/ถึง
    // =====================================================

    /**
     * ไรเดอร์ส่งพิกัดใหม่ระหว่างทำงาน
     *
     * @return array<int, string> ขั้นที่แจ้งไปในรอบนี้ (ไว้ทดสอบ/บันทึก)
     */
    public function riderMoved(RiderJob $job, float $latitude, float $longitude, ?float $accuracy = null): array
    {
        try {
            if (! $this->proximityEnabled() || ! $job->rider_id) {
                return [];
            }

            if ($accuracy !== null && $accuracy > self::MAX_ACCURACY_METERS) {
                return [];
            }

            if (in_array($job->status, ['accepted', 'picking_up'], true)) {
                return $this->checkLeg($job, 'pickup', $job->pickup_latitude, $job->pickup_longitude, $latitude, $longitude);
            }

            if (in_array($job->status, ['picked_up', 'delivering'], true)) {
                return $this->checkLeg($job, 'drop', $job->delivery_latitude, $job->delivery_longitude, $latitude, $longitude);
            }
        } catch (\Throwable $e) {
            Log::warning('VoiceAlert: riderMoved failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }

        return [];
    }

    /**
     * ระยะถึงเป้าหมายของช่วงนี้ → แจ้งขั้น near / arrived ครั้งเดียวต่อไรเดอร์ต่องาน
     *
     * @return array<int, string>
     */
    private function checkLeg(RiderJob $job, string $leg, mixed $targetLat, mixed $targetLng, float $lat, float $lng): array
    {
        if ($targetLat === null || $targetLng === null || ((float) $targetLat == 0.0 && (float) $targetLng == 0.0)) {
            return [];
        }

        $meters = DeliveryFeeCalculator::haversineKm($lat, $lng, (float) $targetLat, (float) $targetLng) * 1000;
        [$near, $arrived] = $this->radii();

        $fired = [];
        if ($meters <= $arrived) {
            // ถึงแล้ว = ข้ามขั้น "ใกล้ถึง" (ไม่แจ้งสองเสียงติดกัน)
            $this->claim($job, "{$leg}_near");
            if ($this->claim($job, "{$leg}_arrived")) {
                $leg === 'pickup' ? $this->pickupArrived($job) : $this->dropArrived($job);
                $fired[] = "{$leg}_arrived";
            }
        } elseif ($meters <= $near) {
            if ($this->claim($job, "{$leg}_near")) {
                $leg === 'pickup' ? $this->pickupNear($job, $meters) : $this->dropNear($job, $meters);
                $fired[] = "{$leg}_near";
            }
        }

        return $fired;
    }

    private function pickupNear(RiderJob $job, float $meters): void
    {
        $no = $this->orderNumber($job);
        $distance = $this->distanceText($meters);

        foreach ($this->sellerUserIds($job) as $sellerId) {
            $this->send($sellerId, 'rider_nearby', "🛵 ไรเดอร์ใกล้ถึงร้านแล้ว ({$distance})",
                "ออเดอร์ {$no} — แพ็กของให้พร้อมส่งได้เลย".($job->pickupScanRequired() ? ' แล้วเปิด QR รับของรอไว้' : ''),
                $this->jobData($job, 'seller', 'pickup_near', 'merchant-order'), 'seller_rider_near', $this->sellerUrl($job));
        }

        $this->send($this->riderUserId($job), 'rider_nearby', "ใกล้ถึงร้านแล้ว ({$distance})",
            "ออเดอร์ {$no} — เตรียมรับของจากร้าน".($job->pickupScanRequired() ? ' และสแกน QR รับของที่ร้าน' : ''),
            $this->jobData($job, 'rider', 'pickup_near', 'rider-job-detail'), 'rider_near_shop');
    }

    private function pickupArrived(RiderJob $job): void
    {
        $no = $this->orderNumber($job);

        foreach ($this->sellerUserIds($job) as $sellerId) {
            $this->send($sellerId, 'rider_nearby', '🛵 ไรเดอร์มาถึงร้านแล้ว',
                "ออเดอร์ {$no} — ส่งของให้ไรเดอร์ได้เลย".($job->pickupScanRequired() ? ' (เปิด QR รับของให้ไรเดอร์สแกน)' : ''),
                $this->jobData($job, 'seller', 'pickup_arrived', 'merchant-order'), 'seller_rider_arrived', $this->sellerUrl($job));
        }
    }

    private function dropNear(RiderJob $job, float $meters): void
    {
        $no = $this->orderNumber($job);
        $distance = $this->distanceText($meters);
        $handover = (bool) $job->handover_required;

        $this->send($this->buyerUserId($job), 'rider_nearby', "🛵 ไรเดอร์ใกล้ถึงแล้ว ({$distance})",
            "ออเดอร์ {$no} — เตรียมตัวออกไปรับของได้เลย".($handover ? ' เปิดหน้ารับของในแอปไว้สแกน QR หรือบอกรหัส 6 หลัก' : ''),
            $this->jobData($job, 'buyer', 'drop_near', 'order'), 'buyer_rider_near', $this->buyerUrl($job));

        $this->send($this->riderUserId($job), 'rider_nearby', "ใกล้ถึงจุดส่งแล้ว ({$distance})",
            $handover
                ? "ออเดอร์ {$no} — ให้ลูกค้าสแกน QR หรือขอรหัส 6 หลักจากลูกค้าเพื่อปิดงาน"
                : "ออเดอร์ {$no} — โทรหาลูกค้าแล้วเตรียมส่งของ",
            $this->jobData($job, 'rider', 'drop_near', 'rider-job-detail'), $handover ? 'rider_handover_ready' : 'rider_near_customer');
    }

    private function dropArrived(RiderJob $job): void
    {
        $no = $this->orderNumber($job);
        $handover = (bool) $job->handover_required;

        $this->send($this->buyerUserId($job), $handover ? 'handover_nearby' : 'rider_nearby', '🛵 ไรเดอร์มาถึงแล้ว',
            $handover
                ? "ออเดอร์ {$no} — เปิดหน้ารับของ สแกน QR ของไรเดอร์ หรือบอกรหัส 6 หลักให้ไรเดอร์เพื่อยืนยันรับของ"
                : "ออเดอร์ {$no} — ออกไปรับของได้เลย",
            $this->jobData($job, 'buyer', 'drop_arrived', $handover ? 'order-handover' : 'order'),
            $handover ? 'buyer_handover_ready' : 'buyer_rider_arrived', $this->buyerUrl($job));
    }

    // =====================================================
    // 2) ร้านยังไม่กดรับออเดอร์
    // =====================================================

    /**
     * ตามร้านที่ยังไม่กดรับ (ร้านค้า + ตลาดสด)
     *
     * @return array{shop: int, fresh_market: int}
     */
    public function remindUnacceptedOrders(int $limit = 200): array
    {
        $stats = ['shop' => 0, 'fresh_market' => 0];
        if (! $this->acceptRemindersEnabled()) {
            return $stats;
        }

        try {
            $stats['shop'] = $this->remindShopOrders($limit);
        } catch (\Throwable $e) {
            Log::warning('VoiceAlert: shop reminders failed', ['error' => $e->getMessage()]);
        }

        try {
            $stats['fresh_market'] = $this->remindFreshMarketOrders($limit);
        } catch (\Throwable $e) {
            Log::warning('VoiceAlert: fresh-market reminders failed', ['error' => $e->getMessage()]);
        }

        return $stats;
    }

    /**
     * ขั้นปัจจุบันของการตามร้าน (ขั้นล่าสุดที่ถึงเวลาแล้ว) — ส่งรอบละขั้นเดียว ไม่ไล่ส่งขั้นที่ผ่านไปแล้ว
     *
     * @return array{stage: string, minute: int}|null null = ยังไม่ถึงขั้นแรก / เลยช่วงติดตามแล้ว
     */
    public static function acceptStage(int $elapsedMinutes, int $deadlineMinutes, bool $withTimeout): ?array
    {
        $deadlineMinutes = max(4, $deadlineMinutes);
        if ($elapsedMinutes < 0 || $elapsedMinutes > $deadlineMinutes + self::FOLLOW_UP_WINDOW_MINUTES) {
            return null;
        }

        $urgentAt = $deadlineMinutes - 3;
        $stages = [];
        foreach (self::REMINDER_MINUTES as $minute) {
            if ($minute < $urgentAt) {
                $stages[$minute] = 'reminder';
            }
        }
        $stages[$urgentAt] = 'urgent';
        if ($withTimeout) {
            $stages[$deadlineMinutes] = 'timeout';
        }
        ksort($stages);

        $current = null;
        foreach ($stages as $minute => $stage) {
            if ($elapsedMinutes >= $minute) {
                $current = ['stage' => $stage, 'minute' => (int) $minute];
            }
        }

        return $current;
    }

    private function remindShopOrders(int $limit): int
    {
        $deadline = $this->shopDeadline();
        $since = now()->subMinutes($deadline + self::FOLLOW_UP_WINDOW_MINUTES);

        $orders = Order::query()
            ->whereIn('status', ['pending', 'paid'])
            ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('payment_method', 'cod'))
            ->where(fn ($q) => $q->where('paid_at', '>=', $since)
                ->orWhere(fn ($q) => $q->whereNull('paid_at')->where('created_at', '>=', $since)))
            ->whereHas('items', fn ($q) => $q->where('status', 'pending'))
            ->with(['items' => fn ($q) => $q->select(['id', 'order_id', 'seller_id', 'status'])])
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $sent = 0;
        foreach ($orders as $order) {
            if (! $order->isReadyForFulfilment()) {
                continue;
            }

            $start = $order->paid_at ?? $order->created_at;
            if (! $start) {
                continue;
            }

            $stage = self::acceptStage($this->elapsedMinutes($start), $deadline, true);
            if ($stage === null) {
                continue;
            }

            $sellerIds = $order->items->where('status', 'pending')->pluck('seller_id')->map(fn ($id) => (int) $id)->filter()->unique();
            foreach ($sellerIds as $sellerId) {
                if ($this->claimKey("accept:shop:{$order->id}:{$sellerId}:{$stage['stage']}@{$stage['minute']}")) {
                    $this->remindSeller('shop', $order->id, $order->order_number, $sellerId, $stage, $deadline, false);
                    $sent++;
                }
            }

            $this->tellBuyerIfDue('shop', $order->id, $order->order_number, (int) $order->user_id, $stage, $deadline, false);
        }

        return $sent;
    }

    private function remindFreshMarketOrders(int $limit): int
    {
        // ตรงกับ FreshMarketService::expirePendingOrders (ครบเวลา = ระบบยกเลิก + คืนเงินเอง)
        $deadline = max(5, (int) Setting::get('fresh_market.pending_expiry_minutes', 30));
        $since = now()->subMinutes($deadline + self::FOLLOW_UP_WINDOW_MINUTES);

        $orders = FreshMarketOrder::query()
            ->where('order_status', FreshMarketOrder::STATUS_PENDING)
            ->where('created_at', '>=', $since)
            ->with('seller:id,user_id')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $sent = 0;
        foreach ($orders as $order) {
            $stage = self::acceptStage($this->elapsedMinutes($order->created_at), $deadline, false);
            $sellerId = (int) ($order->seller?->user_id ?? 0);
            if ($stage === null || $sellerId <= 0) {
                continue;
            }

            if ($this->claimKey("accept:fm:{$order->id}:{$stage['stage']}@{$stage['minute']}")) {
                $this->remindSeller('fresh-market', $order->id, $order->order_number, $sellerId, $stage, $deadline, true);
                $sent++;
            }

            $this->tellBuyerIfDue('fresh-market', $order->id, $order->order_number, (int) $order->buyer_id, $stage, $deadline, true);
        }

        return $sent;
    }

    /**
     * @param  array{stage: string, minute: int}  $stage
     */
    private function remindSeller(string $source, int $orderId, ?string $orderNumber, int $sellerId, array $stage, int $deadline, bool $autoCancel): void
    {
        $no = '#'.($orderNumber ?: $orderId);
        $left = max(0, $deadline - $stage['minute']);

        [$title, $message, $voice] = match ($stage['stage']) {
            'reminder' => [
                "⏰ ออเดอร์ {$no} ยังรอร้านกดรับ",
                "ลูกค้ารอมา {$stage['minute']} นาทีแล้ว กดรับออเดอร์ในแอปได้เลย (เหลือเวลาอีก {$left} นาที)",
                'seller_order_reminder',
            ],
            'urgent' => [
                "🚨 ด่วน! ออเดอร์ {$no} ใกล้หมดเวลารับ",
                "เหลือเวลาอีก {$left} นาที".($autoCancel
                    ? ' ถ้ายังไม่กดรับ ระบบจะยกเลิกและคืนเงินลูกค้าอัตโนมัติ'
                    : ' ถ้ายังไม่กดรับ ระบบจะแจ้งลูกค้าว่าร้านยังไม่รับออเดอร์'),
                'seller_order_urgent',
            ],
            default => [
                "ออเดอร์ {$no} เลยเวลารับแล้ว",
                'ลูกค้าได้รับแจ้งแล้ว ยังกดรับออเดอร์ได้ถ้าลูกค้ายังไม่ยกเลิก',
                'seller_order_urgent',
            ],
        };

        $type = $source === 'fresh-market' ? 'fresh_market_order' : 'shop_order';
        $this->send($sellerId, $type, $title, $message, [
            'type' => $type,
            'role' => 'seller',
            'event' => 'accept_'.$stage['stage'],
            'source' => $source,
            'order_id' => $orderId,
            'order_number' => $orderNumber,
            'screen' => 'merchant-order',
        ], $voice, $source === 'fresh-market' ? $this->safeRoute('taladsod.seller.orders.show', $orderId) : url('/seller/orders/'.$orderId));
    }

    /**
     * ผู้ซื้อ: ขั้นด่วน → "กำลังตามร้านให้" · ขั้นครบเวลา → "ร้านยังไม่รับ เลือกรอต่อ/ยกเลิก" (ครั้งเดียวต่อออเดอร์ต่อขั้น)
     *
     * @param  array{stage: string, minute: int}  $stage
     */
    private function tellBuyerIfDue(string $source, int $orderId, ?string $orderNumber, int $buyerId, array $stage, int $deadline, bool $autoCancel): void
    {
        if ($buyerId <= 0 || ! in_array($stage['stage'], ['urgent', 'timeout'], true)) {
            return;
        }

        if (! $this->claimKey("accept:buyer:{$source}:{$orderId}:{$stage['stage']}")) {
            return;
        }

        $no = '#'.($orderNumber ?: $orderId);
        $left = max(0, $deadline - $stage['minute']);

        [$title, $message, $voice] = $stage['stage'] === 'urgent'
            ? [
                "ร้านยังไม่ได้กดรับออเดอร์ {$no}",
                'น้องพร้อมกำลังตามร้านให้อยู่ค่ะ'.($autoCancel
                    ? " ถ้าร้านไม่รับภายใน {$left} นาที ระบบจะยกเลิกและคืนเงินให้อัตโนมัติ"
                    : ' รออีกนิดนะคะ'),
                'buyer_shop_slow',
            ]
            : [
                "ร้านยังไม่รับออเดอร์ {$no}",
                "เลยเวลา {$deadline} นาทีแล้ว คุณเลือกรอร้านต่อ หรือยกเลิกคำสั่งซื้อ (คืนเงินเข้ากระเป๋า) ได้ในหน้ารายละเอียดคำสั่งซื้อค่ะ",
                'buyer_shop_timeout',
            ];

        $type = $source === 'fresh-market' ? 'fresh_market_order' : 'shop_order';
        $this->send($buyerId, $type, $title, $message, [
            'type' => $type,
            'role' => 'buyer',
            'event' => 'accept_'.$stage['stage'],
            'source' => $source,
            'order_id' => $orderId,
            'order_number' => $orderNumber,
            'screen' => 'order',
        ], $voice, $source === 'fresh-market' ? $this->safeRoute('taladsod.orders.show', $orderId) : url('/orders/'.$orderId));
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ส่งแจ้งเตือน 1 คน (กล่องแจ้งเตือน + push เสียงน้องพร้อม)
     *
     * @param  array<string, mixed>  $data
     */
    private function send(?int $userId, string $type, string $title, string $message, array $data, string $voice, ?string $url = null): void
    {
        if (! $userId || $userId <= 0) {
            return;
        }

        try {
            $user = User::find($userId);
            if (! $user) {
                return;
            }

            $this->notifications->create(
                $user,
                $type,
                $title,
                $message,
                array_merge($data, ['voice' => $voice, 'channel' => 'orders']),
                $url,
                'ดูรายละเอียด',
                'high',
            );
        } catch (\Throwable $e) {
            Log::warning('VoiceAlert: send failed', ['user_id' => $userId, 'type' => $type, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function jobData(RiderJob $job, string $role, string $event, string $screen): array
    {
        return [
            'role' => $role,
            'event' => $event,
            'screen' => $screen,
            'job_id' => (int) $job->id,
            'source' => RiderNotificationService::sourceKey($job),
            'order_id' => $job->source_id ? (int) $job->source_id : null,
        ];
    }

    /** จองขั้นของงานนี้ (ต่อไรเดอร์ — เปลี่ยนไรเดอร์แล้วแจ้งใหม่ได้) */
    private function claim(RiderJob $job, string $stage): bool
    {
        return $this->claimKey("prox:{$job->id}:{$job->rider_id}:{$stage}");
    }

    private function claimKey(string $key): bool
    {
        try {
            return Cache::add('voice_alert:'.$key, 1, now()->addHours(self::DEDUPE_HOURS));
        } catch (\Throwable) {
            // แคชใช้ไม่ได้ → ไม่แจ้ง ดีกว่าแจ้งรัวทุกพิกัด
            return false;
        }
    }

    /** @return array<int, int> */
    private function sellerUserIds(RiderJob $job): array
    {
        $source = $job->deliverableSource();

        $ids = match (true) {
            $source instanceof Order => $source->sellerIds(),
            $source instanceof FreshMarketOrder => [(int) ($source->seller?->user_id ?? 0)],
            default => [],
        };

        return array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
    }

    private function buyerUserId(RiderJob $job): ?int
    {
        try {
            $id = $job->deliverableSource()?->riderCustomerUserId() ?? $job->customer_id;
        } catch (\Throwable) {
            $id = $job->customer_id;
        }

        return $id ? (int) $id : null;
    }

    private function riderUserId(RiderJob $job): ?int
    {
        $id = $job->rider?->user_id;

        return $id ? (int) $id : null;
    }

    private function orderNumber(RiderJob $job): string
    {
        $source = $job->deliverableSource();
        $number = $source instanceof Order || $source instanceof FreshMarketOrder ? $source->order_number : null;

        return '#'.($number ?: $job->job_number);
    }

    private function buyerUrl(RiderJob $job): ?string
    {
        $source = $job->deliverableSource();

        return match (true) {
            $source instanceof Order => url('/orders/'.$source->id),
            $source instanceof FreshMarketOrder => $this->safeRoute('taladsod.orders.show', $source->id),
            default => null,
        };
    }

    private function sellerUrl(RiderJob $job): ?string
    {
        $source = $job->deliverableSource();

        return match (true) {
            $source instanceof Order => url('/seller/orders/'.$source->id),
            $source instanceof FreshMarketOrder => $this->safeRoute('taladsod.seller.orders.show', $source->id),
            default => null,
        };
    }

    private function safeRoute(string $name, mixed $params): ?string
    {
        try {
            return route($name, $params);
        } catch (\Throwable) {
            return null;
        }
    }

    private function distanceText(float $meters): string
    {
        return $meters >= 1000
            ? number_format($meters / 1000, 1).' กม.'
            : (string) (int) (round($meters / 50) * 50 ?: 50).' ม.';
    }

    private function elapsedMinutes(\DateTimeInterface $start): int
    {
        return (int) floor((now()->getTimestamp() - $start->getTimestamp()) / 60);
    }

    /** @return array{0: float, 1: float} [ใกล้ถึง, ถึงแล้ว] (เมตร) */
    private function radii(): array
    {
        $near = (float) Setting::get('voice_alerts.near_meters', self::DEFAULT_NEAR_METERS);
        $arrived = (float) Setting::get('voice_alerts.arrived_meters', self::DEFAULT_ARRIVED_METERS);

        $arrived = min(max($arrived, 30.0), 500.0);
        $near = min(max($near, $arrived + 50.0), 5000.0);

        return [$near, $arrived];
    }

    private function shopDeadline(): int
    {
        return min(max((int) Setting::get('voice_alerts.accept_deadline_minutes', self::DEFAULT_ACCEPT_DEADLINE_MINUTES), 4), 240);
    }

    private function proximityEnabled(): bool
    {
        return (bool) Setting::get('voice_alerts.proximity_enabled', true);
    }

    private function acceptRemindersEnabled(): bool
    {
        return (bool) Setting::get('voice_alerts.accept_reminders_enabled', true);
    }
}
