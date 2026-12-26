<?php

namespace App\Services;

use App\Jobs\SendRiderPushJob;
use App\Models\BrandErrand;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * แจ้งเตือนของระบบไรเดอร์ = in-app notification + Expo push (ผ่านคิว)
 *
 * ❗ ไม่ใช้ LINE push เด็ดขาด (โควต้า OA 300 ครั้ง/เดือน — ดู .claude/LINE_MESSAGING_RULES.md)
 *
 * เส้นทาง push:
 *   - มีสะพานกลาง App\Jobs\SendNotificationPush (NotificationService::create → กล่องแจ้งเตือนแอป + Expo push)
 *     → ให้สะพานส่งเอง (payload = data ของแจ้งเตือน: type, job_id, screen ...) ไม่ยิงซ้ำ
 *   - ไม่มีสะพาน → ยิงเองผ่าน SendRiderPushJob (ExpoPushService::sendToUser) และตั้ง push_sent ไว้
 *
 * ทุกเมธอดในคลาสนี้ห้าม throw — การแจ้งเตือนล้มเหลวต้องไม่ทำให้งานหลักพัง
 */
class RiderNotificationService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * แจ้งผู้ใช้หลายคนด้วยข้อความเดียวกัน
     *
     * @param  array<int, int|User|null>  $users
     * @param  array<string, mixed>  $data  payload ให้แอปเลือกหน้าจอ (type, job_id ...)
     */
    public function notifyUsers(
        array $users,
        string $type,
        string $title,
        string $message,
        array $data = [],
        ?string $actionUrl = null,
        string $priority = 'normal',
        bool $push = true,
    ): void {
        // ส่งหลัง transaction ที่เปิดอยู่ commit แล้วเท่านั้น (rollback = ไม่แจ้ง ไม่มี push หลอก)
        $send = function () use ($users, $type, $title, $message, $data, $actionUrl, $priority, $push) {
            $this->sendNow($users, $type, $title, $message, $data, $actionUrl, $priority, $push);
        };

        try {
            DB::afterCommit($send);
        } catch (\RuntimeException) {
            $send();
        }
    }

    /**
     * ส่งทันที (ภายใน — เรียกผ่าน notifyUsers เพื่อให้รอ commit ก่อน)
     *
     * @param  array<int, int|User|null>  $users
     * @param  array<string, mixed>  $data
     */
    private function sendNow(
        array $users,
        string $type,
        string $title,
        string $message,
        array $data,
        ?string $actionUrl,
        string $priority,
        bool $push,
    ): void {
        // ผู้ใช้ที่ถูกปิดแจ้งเตือนชั่วคราว (NotificationService::muteUsersDuring) → ไม่สร้าง ไม่ push
        $userModels = array_values(array_filter(
            $this->resolveUsers($users),
            fn (User $u) => ! NotificationService::isMuted((int) $u->id)
        ));
        if ($userModels === []) {
            return;
        }

        $data = array_merge(['type' => $type], $data, ['push_channel' => 'rider']);
        $selfPush = $push && ! $this->bridgeHandlesPush();
        $notificationIds = [];

        foreach ($userModels as $user) {
            try {
                $notification = $this->notifications->create(
                    $user,
                    $type,
                    $title,
                    $message,
                    $data,
                    $actionUrl,
                    null,
                    $push ? $priority : 'low',
                    in_array($priority, ['high', 'urgent'], true),
                );

                // ยิง push เอง → ตั้ง push_sent ไว้ก่อน กันระบบอื่นยิงซ้ำ (push_sent_at = เวลาที่ส่งสำเร็จจริง)
                if ($selfPush) {
                    $notification->forceFill(['push_sent' => true, 'push_sent_at' => null])->saveQuietly();
                }

                $notificationIds[] = $notification->id;
            } catch (\Throwable $e) {
                Log::warning('RiderNotification: in-app notification failed', [
                    'user_id' => $user->id,
                    'type' => $type,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (! $selfPush) {
            return;
        }

        try {
            SendRiderPushJob::dispatch(
                array_map(fn (User $u) => (int) $u->id, $userModels),
                $title,
                $message,
                $this->pushPayload($data),
                $notificationIds,
            );
        } catch (\Throwable $e) {
            Log::warning('RiderNotification: push dispatch failed', ['type' => $type, 'error' => $e->getMessage()]);
        }
    }

    /**
     * แจ้งผู้ใช้คนเดียว
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyUser(
        int|User|null $user,
        string $type,
        string $title,
        string $message,
        array $data = [],
        ?string $actionUrl = null,
        string $priority = 'normal',
    ): void {
        $this->notifyUsers([$user], $type, $title, $message, $data, $actionUrl, $priority);
    }

    /**
     * สะพานกลาง NotificationService → มือถือ มีอยู่หรือไม่ (ถ้ามี ให้สะพานส่ง push แทน)
     */
    public function bridgeHandlesPush(): bool
    {
        return class_exists(\App\Jobs\SendNotificationPush::class);
    }

    /**
     * แจ้งแอดมินทุกคน (in-app + push ระดับ high — เรื่องที่ต้องลงมือจัดการ)
     *
     * @param  array<string, mixed>  $data
     * @param  string  $type  ประเภทแจ้งเตือน (ค่าเดิม rider_admin · ไรเดอร์รอบ 2 ใช้ handover_disputed)
     */
    public function notifyAdmins(string $title, string $message, array $data = [], ?string $actionUrl = null, string $type = 'rider_admin'): void
    {
        try {
            $adminIds = User::query()
                ->where(function ($q) {
                    $q->whereIn('role', ['admin', 'super_admin'])->orWhere('is_super_admin', true);
                })
                ->whereNull('blocked_at')
                ->limit(50)
                ->pluck('id')
                ->all();
        } catch (\Throwable $e) {
            Log::warning('RiderNotification: cannot load admins', ['error' => $e->getMessage()]);

            return;
        }

        $this->notifyUsers($adminIds, $type, $title, $message, array_merge($data, ['type' => $type]), $actionUrl, 'high');
    }

    // =====================================================
    // ข้อความสำเร็จรูป
    // =====================================================

    /**
     * แจ้งไรเดอร์หลายคนว่ามีงานใหม่ใกล้ตัว
     *
     * @param  iterable<Rider>  $riders
     */
    public function notifyRidersNewJob(iterable $riders, RiderJob $job): void
    {
        $userIds = [];
        foreach ($riders as $rider) {
            if ($rider->user_id) {
                $userIds[] = (int) $rider->user_id;
            }
        }

        if ($userIds === []) {
            return;
        }

        // รายได้รวมโบนัสร้าน (2026-12-16) — ร้านเพิ่มโบนัสระหว่างรอ = หัวข้อบอกว่าเพิ่มแล้ว · ของใหญ่บอกตั้งแต่แจ้งเตือน
        $bonus = round(max(0.0, (float) $job->shop_bonus), 2);
        $earn = number_format((float) $job->rider_earnings + $bonus, 0);
        $distance = number_format((float) $job->distance_km, 1);
        $cod = (float) $job->cod_amount > 0 ? ' • เก็บเงินปลายทาง ฿'.number_format((float) $job->cod_amount, 0) : '';
        $size = DeliveryFeeCalculator::normalizePackageSize($job->package_size);
        $sizeText = $size !== DeliveryFeeCalculator::DEFAULT_PACKAGE_SIZE ? ' • '.DeliveryFeeCalculator::packageSizeLabel($size) : '';
        $bonusText = $bonus > 0 ? ' (รวมโบนัส ฿'.number_format($bonus, 0).')' : '';
        $title = $job->bonus_raised_at !== null ? "ร้านเพิ่มโบนัส! รายได้ ฿{$earn}" : "งานใหม่ รายได้ ฿{$earn}";

        $this->notifyUsers(
            $userIds,
            'rider_job_offer',
            $title,
            "{$job->job_type_text} ระยะ {$distance} กม.{$sizeText}{$cod}{$bonusText} — กดรับงานก่อนคนอื่น",
            ['type' => 'rider_job_offer', 'job_id' => (int) $job->id, 'screen' => 'rider-jobs', 'voice' => 'rider_new_job'],
            null,
            'high',
        );
    }

    /**
     * ไรเดอร์รอบ 2 (social): ผู้ซื้อล็อกเรียกไรเดอร์คนนี้ → ข้อเสนอเฉพาะตัว (data.locked = true · ความสำคัญสูง)
     *
     * @param  string|null  $buyerName  ชื่อย่อผู้ซื้อ (ชื่อต้น + อักษรแรกนามสกุล)
     * @param  int  $seconds  เหลือเวลาสิทธิ์รับงานก่อนคนอื่นกี่วินาที
     */
    public function notifyRiderLockedOffer(Rider $rider, RiderJob $job, ?string $buyerName, int $seconds, bool $fromStore = false): void
    {
        if (! $rider->user_id) {
            return;
        }

        // รายได้ที่ไรเดอร์ได้จริง = ส่วนแบ่งค่าส่ง + โบนัสที่ร้านเติม
        $earn = number_format((float) $job->rider_earnings + max(0.0, (float) $job->shop_bonus), 0);
        $distance = number_format((float) $job->distance_km, 1);
        // $fromStore = ร้านเลือกไรเดอร์คนนี้เอง (2026-12-19) · ไม่งั้นผู้ซื้อล็อกด้วยหัวใจ
        $who = $fromStore
            ? ($buyerName ? "ร้าน {$buyerName}" : 'ร้านค้า')
            : ($buyerName ? "ลูกค้าประจำ {$buyerName}" : 'ลูกค้าประจำของคุณ');

        $this->notifyUser(
            (int) $rider->user_id,
            'rider_job_offer',
            "{$who} เรียกคุณ รายได้ ฿{$earn}",
            "{$job->job_type_text} ระยะ {$distance} กม. — คุณรับงานนี้ได้คนเดียวภายใน {$seconds} วินาที",
            [
                'type' => 'rider_job_offer',
                'job_id' => (int) $job->id,
                'screen' => 'rider-job-detail',
                'locked' => true,
                'offer_expires_at' => $job->preferred_until?->toIso8601String(),
                'voice' => 'rider_new_job',
            ],
            null,
            'high',
        );
    }

    /**
     * แจ้งไรเดอร์ของงานเรื่องสถานะงาน (ยกเลิก/มอบหมายใหม่ ฯลฯ)
     */
    public function notifyRider(?Rider $rider, RiderJob $job, string $title, string $message, string $event): void
    {
        if (! $rider || ! $rider->user_id) {
            return;
        }

        $this->notifyUser(
            (int) $rider->user_id,
            'rider_job_update',
            $title,
            $message,
            ['type' => 'rider_job_update', 'event' => $event, 'job_id' => (int) $job->id, 'screen' => 'rider-job-detail'],
            null,
            'high',
        );
    }

    /**
     * แจ้งผู้ซื้อ/ผู้ขายของออเดอร์ต้นทางเมื่อสถานะงานไรเดอร์เปลี่ยน
     *
     * ไรเดอร์รอบ 2: ส่ง payload แยกตามผู้รับ — role (buyer|seller) + screen (order|merchant-order)
     * + source (shop|fresh-market) + order_id + job_id ให้แอปเปิดหน้าที่ถูกต้อง (ร้านต้องไม่ถูกพาไปหน้าออเดอร์ผู้ซื้อ)
     *
     * @param  array<int, int>  $userIds
     */
    public function notifyParties(array $userIds, RiderJob $job, string $event): void
    {
        [$title, $message] = match ($event) {
            'accepted' => ['ไรเดอร์รับงานแล้ว', "ไรเดอร์กำลังไปรับของ งาน #{$job->job_number}"],
            'picking_up' => ['ไรเดอร์กำลังไปรับของ', "ไรเดอร์กำลังเดินทางไปรับของ งาน #{$job->job_number}"],
            'picked_up' => ['ไรเดอร์รับของแล้ว', "ไรเดอร์รับของเรียบร้อย กำลังออกเดินทาง งาน #{$job->job_number}"],
            'delivering' => ['กำลังจัดส่ง', "ไรเดอร์กำลังนำส่งถึงคุณ งาน #{$job->job_number}"],
            'completed' => ['ส่งของสำเร็จ', "ไรเดอร์ส่งของเรียบร้อยแล้ว งาน #{$job->job_number}"],
            'released' => ['กำลังหาไรเดอร์ใหม่', "ไรเดอร์คนเดิมคืนงาน ระบบกำลังหาไรเดอร์คนใหม่ให้ งาน #{$job->job_number}"],
            'gps_released' => ['กำลังหาไรเดอร์ใหม่', "ไรเดอร์คนเดิมขาดการติดต่อ ระบบกำลังหาไรเดอร์คนใหม่ให้ งาน #{$job->job_number}"],
            'reassigned' => ['เปลี่ยนไรเดอร์แล้ว', "ทีมงานเปลี่ยนไรเดอร์ผู้ส่งให้แล้ว งาน #{$job->job_number}"],
            'failed' => ['ส่งของไม่สำเร็จ', "ไรเดอร์ส่งของไม่สำเร็จ ทีมงานจะติดต่อกลับ งาน #{$job->job_number}"],
            'cancelled' => ['งานส่งถูกยกเลิก', "งานส่งของ #{$job->job_number} ถูกยกเลิกแล้ว"],
            'no_rider' => ['ยังหาไรเดอร์ไม่ได้', "ตอนนี้ยังไม่มีไรเดอร์ว่างใกล้ร้าน ทีมงานกำลังช่วยจัดหา งาน #{$job->job_number}"],
            default => ['อัปเดตการจัดส่ง', "สถานะงานส่งของ #{$job->job_number}: {$job->status_text}"],
        };

        // ข้อความฝั่งร้าน (ข้อความผู้ซื้อพูดว่า "ถึงคุณ" — ร้านต้องเห็นมุมของร้าน)
        [$sellerTitle, $sellerMessage] = match ($event) {
            'accepted' => ['ไรเดอร์รับงานแล้ว', "ไรเดอร์กำลังมารับสินค้าที่ร้าน งาน #{$job->job_number}"],
            'picking_up' => ['ไรเดอร์กำลังมารับของ', "ไรเดอร์กำลังเดินทางมาที่ร้าน งาน #{$job->job_number}"],
            'picked_up' => ['ไรเดอร์รับของแล้ว', "ไรเดอร์รับสินค้าจากร้านแล้ว งาน #{$job->job_number}"],
            'delivering' => ['กำลังจัดส่ง', "ไรเดอร์กำลังนำส่งถึงลูกค้า งาน #{$job->job_number}"],
            'completed' => ['ส่งของสำเร็จ', "ไรเดอร์ส่งของถึงลูกค้าแล้ว งาน #{$job->job_number}"],
            'failed' => ['ส่งของไม่สำเร็จ', "ไรเดอร์ส่งของไม่สำเร็จ ทีมงานจะติดต่อเรื่องคืนสินค้า งาน #{$job->job_number}"],
            default => [$title, $message],
        };

        // 🥬 ตลาดไทยพร้อม (2026-12-23): ข้อความที่เดิมส่งแยกอีกชุดจาก FreshMarketOrderNotifier::riderEvent รวมไว้ที่นี่ — เหตุการณ์ละ 1 แจ้งเตือน
        if (self::sourceKey($job) === 'fresh-market') {
            // งานที่ส่งมอบด้วยรหัส/QR ระบบปิดออเดอร์ให้เอง → ไม่ต้องขอให้กดยืนยัน
            if ($event === 'completed' && ! $job->handover_required) {
                $message .= ' กรุณากดยืนยันรับสินค้าและให้คะแนนร้านกับไรเดอร์';
                $sellerMessage .= ' รอลูกค้ายืนยันรับสินค้า ระบบจะโอนเงินให้หลังยืนยัน';
            } elseif ($event === 'cancelled') {
                $sellerMessage .= ' ทีมงานจะเรียกไรเดอร์ให้ใหม่';
            }
        }

        $base = [
            'type' => 'delivery_update',
            'event' => $event,
            'job_id' => (int) $job->id,
            'source_type' => $job->source_type ? class_basename($job->source_type) : null,
            'source_id' => $job->source_id ? (int) $job->source_id : null,
            'source' => self::sourceKey($job),
            'order_id' => self::appOrderId($job),
            ...self::errandKey($job),
        ];

        $trackingUrl = $job->tracking_url;
        if ($trackingUrl && in_array($event, ['accepted', 'picking_up', 'picked_up', 'delivering'], true)) {
            $base['tracking_url'] = $trackingUrl;
        }

        // แยกผู้รับ: ผู้ซื้อของออเดอร์ = buyer · ที่เหลือ (ร้าน/ผู้ขาย) = seller
        $buyerId = $this->buyerUserIdOf($job);
        $buyers = [];
        $sellers = [];
        foreach (array_unique(array_map('intval', $userIds)) as $id) {
            if ($id <= 0) {
                continue;
            }

            if ($buyerId !== null && $id === $buyerId) {
                $buyers[] = $id;
            } else {
                $sellers[] = $id;
            }
        }

        // 🔊 เสียงน้องพร้อม (ที่เดียวสำหรับทั้งร้านค้าและตลาดไทยพร้อม — FreshMarketOrderNotifier::riderEvent ไม่ติดเสียงซ้ำ)
        $buyerVoice = match ($event) {
            'accepted' => ['voice' => 'buyer_rider_assigned'],
            'picked_up' => ['voice' => 'buyer_rider_picked_up'],
            'completed' => ['voice' => 'buyer_delivered'],
            default => [],
        };
        $sellerVoice = $event === 'accepted' ? ['voice' => 'seller_rider_coming'] : [];

        if ($buyers !== []) {
            $source = $job->deliverableSource();
            $buyerUrl = $source instanceof BrandErrand ? route('taladsod.errands.show', $source) : $trackingUrl;
            $this->notifyUsers($buyers, 'delivery_update', $title, $message, array_merge($base, ['role' => 'buyer', 'screen' => 'order'], $buyerVoice), $buyerUrl);
        }

        if ($sellers !== []) {
            $this->notifyUsers($sellers, 'delivery_update', $sellerTitle, $sellerMessage, array_merge($base, ['role' => 'seller', 'screen' => 'merchant-order'], $sellerVoice), $trackingUrl);
        }
    }

    /**
     * เลขออเดอร์ให้แอปเปิดหน้า — งานฝากซื้อไม่มีหน้าออเดอร์ในแอป (ส่งเลขไปแอปจะเปิดออเดอร์ร้านค้าเลขเดียวกันผิดใบ)
     */
    public static function appOrderId(RiderJob $job): ?int
    {
        return $job->source_id && $job->job_type !== BrandErrand::JOB_TYPE ? (int) $job->source_id : null;
    }

    /**
     * เลขใบฝากซื้อ — แอปผู้ซื้อใช้เปิดหน้ารายการฝากซื้อ (งานแบบอื่น = ไม่มีคีย์นี้)
     *
     * @return array{errand_id?: int}
     */
    public static function errandKey(RiderJob $job): array
    {
        return $job->source_id && $job->job_type === BrandErrand::JOB_TYPE ? ['errand_id' => (int) $job->source_id] : [];
    }

    /**
     * ชนิดออเดอร์ต้นทางสำหรับแอป: shop (ร้านค้า) | fresh-market (ตลาดไทยพร้อม) | null
     */
    public static function sourceKey(RiderJob $job): ?string
    {
        $source = $job->deliverableSource();

        return match (true) {
            $source instanceof FreshMarketOrder => 'fresh-market',
            $source instanceof Order => 'shop',
            default => null,
        };
    }

    /**
     * ผู้ซื้อของงาน = ผู้ซื้อของออเดอร์ต้นทาง (ไม่มีออเดอร์ = customer_id ของงาน)
     */
    private function buyerUserIdOf(RiderJob $job): ?int
    {
        try {
            $id = $job->deliverableSource()?->riderCustomerUserId() ?? $job->customer_id;
        } catch (\Throwable) {
            $id = $job->customer_id;
        }

        return $id ? (int) $id : null;
    }

    /**
     * สร้าง payload push (ตัดค่าที่ไม่ใช่ scalar ออก — Expo รับ JSON เล็กๆ)
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function pushPayload(array $data): array
    {
        return array_filter($data, fn ($v) => is_scalar($v) || $v === null);
    }

    /**
     * @param  array<int, int|User|null>  $users
     * @return array<int, User>
     */
    private function resolveUsers(array $users): array
    {
        $models = [];
        $ids = [];

        foreach ($users as $user) {
            if ($user instanceof User) {
                $models[$user->id] = $user;
            } elseif (is_numeric($user) && (int) $user > 0) {
                $ids[] = (int) $user;
            }
        }

        $ids = array_values(array_diff(array_unique($ids), array_keys($models)));
        if ($ids !== []) {
            try {
                foreach (User::whereIn('id', $ids)->get() as $user) {
                    $models[$user->id] = $user;
                }
            } catch (\Throwable $e) {
                Log::warning('RiderNotification: cannot load users', ['error' => $e->getMessage()]);
            }
        }

        return array_values($models);
    }
}
