<?php

namespace App\Services\VoiceAlerts;

use App\Jobs\SendNotificationPush;
use App\Models\FreshMarketOrder;
use App\Models\Notification;
use App\Models\Order;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use App\Services\NotificationService;
use App\Services\RiderNotificationService;
use App\Support\Shop\StoreHours;
use Carbon\CarbonInterface;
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
 * 2) ร้านยังไม่กดรับออเดอร์ที่จ่ายเงินแล้ว (คำสั่ง voice-alerts:remind-unaccepted ทุกนาที)
 *    (2026-12-23) ร้านเปิดอยู่ → เตือนทุก 1 นาทีใน 15 นาทีแรก แล้วทุก 3 นาที จนครบ 2 ชั่วโมง หยุดทันทีเมื่อรับ/ปฏิเสธ/ยกเลิก
 *    เกิน 2 ชั่วโมงแล้วยังไม่รับ → เตือนร้านละครั้งทุก 60 นาทีขณะร้านเปิด จนออเดอร์อายุ 72 ชั่วโมง
 *    (ร้านที่ไม่เคยตั้งเวลาเปิด-ปิด = เปิดตลอด → ช่วงนี้เตือนเฉพาะ 08:00-20:00 เวลาไทย)
 *    ร้านปิด/พัก/นอกเวลาเปิด → ไม่เตือน · กลับมาเปิดแล้วออเดอร์ยังรออยู่ → เริ่มเตือนใหม่
 *    ร้านที่มีหลายออเดอร์รออยู่ = ดังครั้งเดียวต่อนาที (ออเดอร์ที่ด่วนสุด + บอกจำนวนที่รอ)
 *    ใกล้หมดเวลา: เตือนด่วน + บอกผู้ซื้อว่ากำลังตามร้าน → ครบเวลา: แจ้งผู้ซื้อให้เลือกรอต่อ/ยกเลิก
 *    ตลาดไทยพร้อมมีระบบยกเลิกอัตโนมัติเมื่อครบเวลาอยู่แล้ว (fresh-market:sweep-orders) → ไม่มีขั้น "ครบเวลา" ซ้ำ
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

    /** เตือนร้านทุกนาทีในช่วงแรกนานเท่านี้ (นาที) */
    public const EVERY_MINUTE_UNTIL = 15;

    /** หลังจากนั้นเตือนทุกกี่นาที */
    public const SLOW_INTERVAL_MINUTES = 3;

    /** เลิกเตือนถี่หลังร้านเปิดรออยู่นานเท่านี้ (นาที) แล้วเปลี่ยนเป็นช่วงเตือนช้า — ร้านปิดแล้วเปิดใหม่ = นับใหม่ */
    public const REMIND_WINDOW_MINUTES = 120;

    /** ช่วงเตือนช้า (เกิน 2 ชั่วโมง): เตือนทุกกี่นาที — เครื่องที่เพิ่งกลับมาออนไลน์ต้องได้ยินเสมอ */
    public const TAIL_INTERVAL_MINUTES = 60;

    /** ร้านที่ไม่เคยตั้งเวลาเปิด-ปิด: ช่วงเตือนช้าทำงานเฉพาะเวลานี้ (ชั่วโมง เวลาไทย — ตั้งแต่ FROM ถึงก่อน TO) */
    public const TAIL_DAY_FROM = 8;

    public const TAIL_DAY_TO = 20;

    /** ออเดอร์ที่จ่ายเงินมาเกินนี้ (ชั่วโมง) ไม่ตามแล้ว แม้ร้านเพิ่งกลับมาเปิด (ครอบคลุมร้านหยุดเสาร์-อาทิตย์) */
    public const LOOKBACK_HOURS = 72;

    /** หลังครบเวลาแล้วเลิกแจ้งผู้ซื้อ (นาที) — ออเดอร์ค้างเก่าไม่โดนแจ้งย้อนหลัง */
    public const FOLLOW_UP_WINDOW_MINUTES = 30;

    private const DEDUPE_HOURS = 12;

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly ShopOpenState $shops,
    ) {}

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
     * ตามร้านที่ยังไม่กดรับ (ร้านค้า + ตลาดไทยพร้อม)
     *
     * @return array{shop: int, fresh_market: int}
     */
    public function remindUnacceptedOrders(int $limit = 500): array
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
     * นาทีที่ต้องเตือนร้านรอบปัจจุบัน — ทุกนาทีใน 15 นาทีแรก แล้วทุก 3 นาที จนครบ 2 ชั่วโมง จากนั้นทุก 60 นาที
     *
     * คืน "ช่อง" ล่าสุดที่ถึงแล้ว (ไม่ใช่เฉพาะนาทีที่ตรงพอดี) → ตัวตั้งเวลาสะดุดไป 1 นาที รอบถัดไปยังเตือน
     *
     * @param  int  $minutes  นาทีที่ร้านเปิดรออยู่ (นับจากจ่ายเงิน หรือจากร้านกลับมาเปิด แล้วแต่อันไหนหลังกว่า)
     * @param  bool  $reopened  ร้านเพิ่งกลับมาเปิด → เตือนทันทีตั้งแต่นาทีที่ 0
     * @param  int|null  $tailFrom  ช่วงเตือนช้าเริ่มนับจากนาทีไหน (ดู tailFrom) · null = ตอนนี้งดเตือนช่วงช้า
     */
    public static function reminderSlot(int $minutes, bool $reopened = false, ?int $tailFrom = self::REMIND_WINDOW_MINUTES): ?int
    {
        if ($minutes < 0 || ($minutes === 0 && ! $reopened)) {
            return null;
        }

        if ($minutes > self::REMIND_WINDOW_MINUTES) {
            return $tailFrom === null || $minutes < $tailFrom || $minutes > self::LOOKBACK_HOURS * 60
                ? null
                : $tailFrom + intdiv($minutes - $tailFrom, self::TAIL_INTERVAL_MINUTES) * self::TAIL_INTERVAL_MINUTES;
        }

        return $minutes <= self::EVERY_MINUTE_UNTIL
            ? $minutes
            : self::EVERY_MINUTE_UNTIL + intdiv($minutes - self::EVERY_MINUTE_UNTIL, self::SLOW_INTERVAL_MINUTES) * self::SLOW_INTERVAL_MINUTES;
    }

    /**
     * ช่วงเตือนช้าของรอบนี้เริ่มนับจากนาทีไหน (นาทีนับจาก $from) — null = ตอนนี้งดเตือน
     *
     * ร้านที่ไม่เคยตั้งเวลาเปิด-ปิดถือว่าเปิดตลอด 24 ชม. → เตือนเฉพาะ 08:00-20:00 และเริ่มนับใหม่ทุกเช้า 08:00
     * (เครื่องที่ปิดไว้ข้ามคืนได้ยินตั้งแต่ 08:00 แล้วทุก 60 นาทีพอดี)
     */
    public static function tailFrom(CarbonInterface $from, bool $hasHours): ?int
    {
        if ($hasHours) {
            return self::REMIND_WINDOW_MINUTES;
        }

        $now = now()->setTimezone('Asia/Bangkok');
        if ($now->hour < self::TAIL_DAY_FROM || $now->hour >= self::TAIL_DAY_TO) {
            return null;
        }

        $morning = (int) floor(($now->copy()->setTime(self::TAIL_DAY_FROM, 0)->getTimestamp() - $from->getTimestamp()) / 60);

        // ช่วงเตือนถี่เพิ่งจบไม่ถึง 60 นาทีก่อน 08:00 → นับต่อจากช่วงเตือนถี่ ไม่ดังซ้อนตอน 08:00
        return $morning >= self::REMIND_WINDOW_MINUTES + self::TAIL_INTERVAL_MINUTES ? $morning : self::REMIND_WINDOW_MINUTES;
    }

    /**
     * ขั้นของการเตือนร้าน: reminder → urgent (3 นาทีสุดท้าย) → timeout (เพิ่งครบเวลา) → late (เลยเวลาแล้ว ลูกค้ายังรอ)
     */
    public static function sellerStage(int $waitedMinutes, int $deadlineMinutes): string
    {
        $deadlineMinutes = max(4, $deadlineMinutes);

        return match (true) {
            $waitedMinutes < $deadlineMinutes - 3 => 'reminder',
            $waitedMinutes < $deadlineMinutes => 'urgent',
            $waitedMinutes < $deadlineMinutes + self::SLOW_INTERVAL_MINUTES => 'timeout',
            default => 'late',
        };
    }

    /**
     * ขั้นที่ต้องบอกผู้ซื้อ (ขั้นล่าสุดที่ถึงแล้ว): ใกล้หมดเวลา = urgent · ครบเวลา = timeout
     *
     * @param  bool  $withTimeout  false = ระบบยกเลิกเองเมื่อครบเวลา (ตลาดไทยพร้อม) ไม่มีขั้น timeout
     * @return array{stage: string, minute: int}|null null = ยังไม่ถึง / เลยช่วงติดตามแล้ว
     */
    public static function buyerStage(int $waitedMinutes, int $deadlineMinutes, bool $withTimeout): ?array
    {
        $deadlineMinutes = max(4, $deadlineMinutes);
        $giveUpAt = $withTimeout ? $deadlineMinutes + self::FOLLOW_UP_WINDOW_MINUTES : $deadlineMinutes - 1;

        return match (true) {
            $waitedMinutes < $deadlineMinutes - 3, $waitedMinutes > $giveUpAt => null,
            $withTimeout && $waitedMinutes >= $deadlineMinutes => ['stage' => 'timeout', 'minute' => $deadlineMinutes],
            default => ['stage' => 'urgent', 'minute' => $deadlineMinutes - 3],
        };
    }

    private function remindShopOrders(int $limit): int
    {
        $deadline = $this->shopDeadline();
        $since = now()->subHours(self::LOOKBACK_HOURS);

        // ใหม่สุดก่อน: ออเดอร์ค้างเก่าต้องไม่เบียดออเดอร์ที่เพิ่งเข้าออกจากโควต้ารอบนี้
        $orders = Order::query()
            ->whereIn('status', ['pending', 'paid'])
            ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('payment_method', 'cod'))
            ->where(fn ($q) => $q->where('paid_at', '>=', $since)
                ->orWhere(fn ($q) => $q->whereNull('paid_at')->where('created_at', '>=', $since)))
            ->whereHas('items', fn ($q) => $q->where('status', 'pending'))
            ->with(['items' => fn ($q) => $q->select(['id', 'order_id', 'seller_id', 'status'])])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $waiting = [];
        $states = [];
        foreach ($orders as $order) {
            $start = $order->paid_at ?? $order->created_at;
            if (! $start || ! $order->isReadyForFulfilment()) {
                continue;
            }

            $sellerIds = $order->items->where('status', 'pending')->pluck('seller_id')->map(fn ($id) => (int) $id)->filter()->unique();
            foreach ($sellerIds as $sellerId) {
                $shopKey = $this->shopKey($order, $sellerId);
                $states[$shopKey] ??= $this->openState($shopKey, $this->shops->market($this->shops->storeOf($order, $sellerId)));
                if ($states[$shopKey]['open']) {
                    $waiting[$sellerId][] = $this->waitingRow($order->id, $order->order_number, $start, $states[$shopKey], $deadline);
                }
            }

            $this->tellBuyerIfDue('shop', $order->id, $order->order_number, (int) $order->user_id,
                self::buyerStage($this->elapsedMinutes($start), $deadline, true), $deadline, false);
        }

        return $this->remindSellers('shop', $waiting, $deadline, false);
    }

    /**
     * ร้าน e-commerce (ที่เปิดอยู่) ปล่อยออเดอร์นี้รอมากี่นาทีแล้ว — นับเฉพาะเวลาที่ร้านเปิด · null = ร้านปิดอยู่ตอนนี้
     *
     * ใช้ที่ ShopOrderCaseService ตัดสินว่าร้าน "ไม่กดรับออเดอร์" แล้วหรือยัง
     * สถานะเปิด/ปิดตัวเดียวกับการเตือนซ้ำ ต่างกันที่:
     *  - นาทีที่เปิดสะสมข้ามช่วงปิด/พัก ไม่เริ่มนับใหม่ (พักร้านสั้นๆ ทุกชั่วโมงต้องไม่ล้างเวลาที่ปล่อยลูกค้ารอ)
     *  - ร้านที่ไม่เคยตั้งเวลาเปิด-ปิด นับเฉพาะ 08:00-20:00 เหมือนช่วงเตือนช้า (ลูกค้าจ่ายตอนดึก ร้านนอนอยู่)
     */
    public function shopWaitingMinutes(Order $order, int $sellerId): ?int
    {
        $start = $order->paid_at ?? $order->created_at;
        if (! $start) {
            return null;
        }

        $shopKey = $this->shopKey($order, $sellerId);
        $store = $this->shops->storeOf($order, $sellerId);
        $state = $this->openState($shopKey, $this->shops->market($store));
        if (! $state['open']) {
            return null;
        }

        $hours = $state['has_hours'] ? $store?->opening_hours : array_fill_keys(StoreHours::DAYS, [
            'open' => true,
            'from' => sprintf('%02d:00', self::TAIL_DAY_FROM),
            'to' => sprintf('%02d:00', self::TAIL_DAY_TO),
        ]);

        return StoreHours::openMinutesBetween($hours, $start, now(), $this->shops->pauses($shopKey));
    }

    private function shopKey(Order $order, int $sellerId): string
    {
        return 'shop:'.($order->store_id ?: 0).':'.$sellerId;
    }

    private function remindFreshMarketOrders(int $limit): int
    {
        // ตรงกับ FreshMarketService::expirePendingOrders (ครบเวลา = ระบบยกเลิก + คืนเงินเอง → หลังจากนั้นไม่ต้องเตือน)
        $deadline = max(5, (int) Setting::get('fresh_market.pending_expiry_minutes', 30));

        $orders = FreshMarketOrder::query()
            ->where('order_status', FreshMarketOrder::STATUS_PENDING)
            ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('payment_method', 'cod'))
            ->where('created_at', '>', now()->subMinutes($deadline))
            // โหลดร้านทั้งแถว — เลือกบางคอลัมน์แล้ว isOpenNow() จะถือว่าเปิดเสมอ
            ->with('seller')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $waiting = [];
        $states = [];
        foreach ($orders as $order) {
            $seller = $order->seller;
            $sellerId = (int) ($seller?->user_id ?? 0);
            if ($sellerId <= 0) {
                continue;
            }

            $shopKey = 'fresh-market:'.$seller->id;
            $states[$shopKey] ??= $this->openState($shopKey, $this->shops->food($seller));
            if ($states[$shopKey]['open']) {
                $waiting[$sellerId][] = $this->waitingRow($order->id, $order->order_number, $order->created_at, $states[$shopKey], $deadline);
            }

            $this->tellBuyerIfDue('fresh-market', $order->id, $order->order_number, (int) $order->buyer_id,
                self::buyerStage($this->elapsedMinutes($order->created_at), $deadline, false), $deadline, true);
        }

        return $this->remindSellers('fresh-market', $waiting, $deadline, true);
    }

    /**
     * สถานะร้าน + เวลาที่ร้านกลับมาเปิด (ตามตาราง / กดเปิด / เลิกพักร้าน — เอาอันล่าสุด)
     *
     * @param  array{open: bool, since: ?CarbonInterface, has_hours: bool}  $state
     * @return array{open: bool, since: ?CarbonInterface, has_hours: bool}
     */
    private function openState(string $shopKey, array $state): array
    {
        $resumed = $this->shops->noteAndResumedAt($shopKey, $state['open']);

        return ['since' => $this->shops->latest($state['since'], $resumed)] + $state;
    }

    /**
     * ออเดอร์ที่ร้าน (เปิดอยู่) ยังไม่รับ 1 ใบ: รอมากี่นาที ขั้นไหน และช่องเวลาที่ต้องเตือน
     *
     * @param  array{open: bool, since: ?CarbonInterface, has_hours: bool}  $shop
     * @return array{order_id: int, number: ?string, waited: int, stage: string, slot: ?int, tail: bool, claim: string}
     */
    private function waitingRow(int $orderId, ?string $orderNumber, CarbonInterface $start, array $shop, int $deadline): array
    {
        $reopened = $shop['since'] !== null && $shop['since']->greaterThan($start);
        $from = $reopened ? $shop['since'] : $start;
        $slot = self::reminderSlot($this->elapsedMinutes($from), $reopened, self::tailFrom($from, $shop['has_hours']));
        $waited = $this->elapsedMinutes($start);

        return [
            'order_id' => $orderId,
            'number' => $orderNumber,
            'waited' => $waited,
            'stage' => self::sellerStage($waited, $deadline),
            'slot' => $slot,
            'tail' => $slot !== null && $this->elapsedMinutes($from) > self::REMIND_WINDOW_MINUTES,
            // เวลาเริ่มนับอยู่ในคีย์ → ร้านปิดแล้วเปิดใหม่ นาทีเดิมเตือนได้อีก
            'claim' => $orderId.':'.$from->getTimestamp().':'.$slot,
        ];
    }

    /**
     * เตือนร้านละ 1 ครั้งต่อรอบ (ออเดอร์ด่วนสุดก่อน แล้วใบที่รอนานสุด) — ไม่มีทางดังสองครั้งในนาทีเดียวกัน
     * เหลือแต่ออเดอร์ช่วงเตือนช้า → ร้านละครั้งต่อ 60 นาที ไม่ว่าจะค้างกี่ใบ (ข้อความบอกจำนวนที่ค้างทั้งหมด)
     *
     * @param  array<int, array<int, array{order_id: int, number: ?string, waited: int, stage: string, slot: ?int, tail: bool, claim: string}>>  $waiting
     */
    private function remindSellers(string $source, array $waiting, int $deadline, bool $autoCancel): int
    {
        $rank = ['urgent' => 0, 'timeout' => 1, 'reminder' => 2, 'late' => 3];
        $sent = 0;

        foreach ($waiting as $sellerId => $rows) {
            $due = array_values(array_filter($rows, fn (array $row) => $row['slot'] !== null
                && ! $this->isClaimed("accept:{$source}:{$sellerId}:{$row['claim']}")));

            $tailKey = "accept:{$source}:{$sellerId}:tail";
            $tailOnly = $due !== [] && ! in_array(false, array_column($due, 'tail'), true);

            if ($due === [] || ($tailOnly && $this->isClaimed($tailKey))
                || ! $this->claimKey("accept:{$source}:{$sellerId}:at:".now()->format('YmdHi'))) {
                continue;
            }

            if ($tailOnly) {
                // สั้นกว่า 60 นาทีเล็กน้อย: รอบถัดไปที่ครบ 60 นาทีพอดีต้องไม่ถูกบัง แม้ตัวตั้งเวลาเริ่มช้าไปไม่กี่วินาที
                $this->claimKey($tailKey, self::TAIL_INTERVAL_MINUTES * 60 - 30);
            }

            foreach ($due as $row) {
                $this->claimKey("accept:{$source}:{$sellerId}:{$row['claim']}");
            }

            usort($due, fn (array $a, array $b) => [$rank[$a['stage']], -$a['waited']] <=> [$rank[$b['stage']], -$b['waited']]);

            $this->remindSeller($source, $sellerId, $due[0], count($rows), $deadline, $autoCancel);
            $sent++;
        }

        return $sent;
    }

    /**
     * @param  array{order_id: int, number: ?string, waited: int, stage: string, slot: ?int, tail: bool, claim: string}  $row
     */
    private function remindSeller(string $source, int $sellerId, array $row, int $waitingCount, int $deadline, bool $autoCancel): void
    {
        $orderId = $row['order_id'];
        $no = '#'.($row['number'] ?: $orderId);
        $left = max(0, $deadline - $row['waited']);
        $waitedText = $this->minutesText($row['waited']);

        [$title, $message, $voice] = match ($row['stage']) {
            'reminder' => [
                "⏰ ออเดอร์ {$no} ยังรอร้านกดรับ",
                "ลูกค้ารอมา {$waitedText}แล้ว กดรับออเดอร์ในแอปได้เลย (เหลือเวลาอีก {$left} นาที)",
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
                "ลูกค้ารอมา {$waitedText}แล้ว ยังกดรับออเดอร์ได้ถ้าลูกค้ายังไม่ยกเลิก",
                $row['stage'] === 'timeout' ? 'seller_order_urgent' : 'seller_order_reminder',
            ],
        };

        if ($waitingCount > 1) {
            $message .= " · มีออเดอร์รอร้านกดรับทั้งหมด {$waitingCount} รายการ";
        }

        $type = $source === 'fresh-market' ? 'fresh_market_order' : 'shop_order';
        $this->send($sellerId, $type, $title, $message, [
            'type' => $type,
            'role' => 'seller',
            'event' => 'accept_'.$row['stage'],
            'source' => $source,
            'order_id' => $orderId,
            'order_number' => $row['number'],
            'screen' => 'merchant-order',
        ], $voice, $source === 'fresh-market' ? $this->safeRoute('taladsod.seller.orders.show', $orderId) : url('/seller/orders/'.$orderId),
            "{$source}:{$orderId}:{$sellerId}");
    }

    private function minutesText(int $minutes): string
    {
        if ($minutes < 60) {
            return "{$minutes} นาที";
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return "{$hours} ชั่วโมง".($rest > 0 ? " {$rest} นาที" : '');
    }

    /**
     * ผู้ซื้อ: ขั้นด่วน → "กำลังตามร้านให้" · ขั้นครบเวลา → "ร้านยังไม่รับ เลือกรอต่อ/ยกเลิก" (ครั้งเดียวต่อออเดอร์ต่อขั้น)
     *
     * @param  array{stage: string, minute: int}|null  $stage
     */
    private function tellBuyerIfDue(string $source, int $orderId, ?string $orderNumber, int $buyerId, ?array $stage, int $deadline, bool $autoCancel): void
    {
        if ($buyerId <= 0 || $stage === null) {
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
     * @param  string|null  $repeatKey  เตือนเรื่องเดิมซ้ำ → ปรับแถวเดิมในกล่องแจ้งเตือนแล้วส่ง push ใหม่
     *                                  (เตือนถี่นาน 2 ชั่วโมง ถ้าสร้างแถวใหม่ทุกครั้งกล่องแจ้งเตือนของร้านจะเต็ม)
     */
    private function send(?int $userId, string $type, string $title, string $message, array $data, string $voice, ?string $url = null, ?string $repeatKey = null): void
    {
        if (! $userId || $userId <= 0) {
            return;
        }

        try {
            $user = User::find($userId);
            if (! $user) {
                return;
            }

            $data = array_merge($data, ['voice' => $voice, 'channel' => 'orders']);
            if ($repeatKey !== null && $this->repeatNotification($user, $repeatKey, $title, $message, $data)) {
                return;
            }

            $notification = $this->notifications->create(
                $user,
                $type,
                $title,
                $message,
                $data,
                $url,
                'ดูรายละเอียด',
                'high',
            );

            if ($repeatKey !== null && $notification->exists) {
                Cache::put('voice_alert:note:'.$repeatKey, (int) $notification->id, now()->addHours(self::LOOKBACK_HOURS));
            }
        } catch (\Throwable $e) {
            Log::warning('VoiceAlert: send failed', ['user_id' => $userId, 'type' => $type, 'error' => $e->getMessage()]);
        }
    }

    /**
     * มีแจ้งเตือนของออเดอร์นี้อยู่แล้ว → ปรับข้อความในแถวเดิม (ขึ้นเป็นยังไม่อ่าน) แล้วส่ง push รอบใหม่
     *
     * @param  array<string, mixed>  $data
     * @return bool false = ไม่มีแถวเดิม (หรือร้านเก็บถาวร/ลบไปแล้ว) ให้สร้างใหม่
     */
    private function repeatNotification(User $user, string $repeatKey, string $title, string $message, array $data): bool
    {
        $id = (int) Cache::get('voice_alert:note:'.$repeatKey, 0);
        $notification = $id > 0 ? Notification::where('user_id', $user->id)->find($id) : null;
        if (! $notification || $notification->is_archived || NotificationService::isMuted((int) $user->id)) {
            return false;
        }

        $notification->update([
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'is_read' => false,
            'read_at' => null,
            'push_sent' => false,
            'push_sent_at' => null,
        ]);

        SendNotificationPush::dispatchFor($notification);

        return true;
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

    /**
     * ไรเดอร์ที่กำลังมารับของที่ร้านอยู่ขั้นไหน ตามที่ตัดสินไปแล้วใน riderMoved (หน้าเว็บร้านใช้ขึ้นเสียงให้ตรงกับแอป)
     *
     * @return 'arrived'|'near'|null
     */
    public function announcedPickupStage(RiderJob $job): ?string
    {
        if (! $job->rider_id || ! in_array($job->status, ['accepted', 'picking_up'], true)) {
            return null;
        }

        $prefix = "voice_alert:prox:{$job->id}:{$job->rider_id}:pickup_";
        try {
            return match (true) {
                Cache::has($prefix.'arrived') => 'arrived',
                Cache::has($prefix.'near') => 'near',
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }
    }

    /** จองขั้นของงานนี้ (ต่อไรเดอร์ — เปลี่ยนไรเดอร์แล้วแจ้งใหม่ได้) */
    private function claim(RiderJob $job, string $stage): bool
    {
        return $this->claimKey("prox:{$job->id}:{$job->rider_id}:{$stage}");
    }

    private function claimKey(string $key, ?int $seconds = null): bool
    {
        try {
            return Cache::add('voice_alert:'.$key, 1, now()->addSeconds($seconds ?? self::DEDUPE_HOURS * 3600));
        } catch (\Throwable) {
            // แคชใช้ไม่ได้ → ไม่แจ้ง ดีกว่าแจ้งรัวทุกพิกัด
            return false;
        }
    }

    private function isClaimed(string $key): bool
    {
        try {
            return Cache::has('voice_alert:'.$key);
        } catch (\Throwable) {
            return true;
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
