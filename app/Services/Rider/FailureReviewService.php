<?php

namespace App\Services\Rider;

use App\Exceptions\RiderJobException;
use App\Models\DeliveryHandover;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\OrderCall;
use App\Models\OrderConversation;
use App\Models\PlatformTransaction;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use App\Services\RiderEarningService;
use App\Services\RiderNotificationService;
use App\Support\TransactionGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🛡️ (เจ้าของตัดสิน 2026-12-27) ตรวจหลักฐานงานที่ส่งไม่สำเร็จ ก่อนจ่ายค่าวิ่งครึ่งหนึ่ง
 *
 * "กันไรเดอร์มั่ว แล้วแพลตฟอร์มต้องมาจ่ายเอง ต้องมีหลักฐานชัดทุกเคส เคสไหนตัดสินไม่ได้รอแอดมินกดอนุมัติ"
 *
 *   evidence_ok  หลักฐานครบ (เฉพาะ "ติดต่อลูกค้าไม่ได้" ที่จ่ายล่วงหน้า) → ระบบอนุมัติเองเมื่อครบ 2 ข้อ
 *                (1) ร้านยืนยันเรื่องของคืนแล้ว (2) หักส่วนนี้จากเงินคืนลูกค้าได้จริงแล้ว
 *                ครบ RETURN_WAIT_HOURS แล้วยังไม่ครบ 2 ข้อ → pending
 *   pending      ระบบตัดสินไม่ได้ → รอแอดมิน · ระหว่างนี้พักการคืนเงินของออเดอร์ที่อาจต้องหักลูกค้า
 *   approved     จ่ายได้ (RiderEarningService::settleFailed) · rejected = ไม่จ่าย และนับเป็นงานที่ไรเดอร์ส่งไม่สำเร็จ
 *
 * ⇒ ระบบไม่มีทางจ่ายจากเงินแพลตฟอร์มเอง ทุกเคสที่แพลตฟอร์มต้องออกเงินต้องมีแอดมินกด
 */
class FailureReviewService
{
    public const EVIDENCE_OK = 'evidence_ok';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const RETURN_RECEIVED = 'received';

    public const RETURN_NOT_NEEDED = 'not_needed';

    public const RETURN_PROBLEM = 'problem';

    public const RETURN_LABELS = [
        self::RETURN_RECEIVED => 'ร้านได้รับของคืนแล้ว',
        self::RETURN_NOT_NEEDED => 'ร้านแจ้งว่าไม่ต้องนำของคืน',
        self::RETURN_PROBLEM => 'ร้านแจ้งว่าของไม่กลับมา หรือเสียหาย',
    ];

    /** หลักฐานครบแล้วแต่ร้านไม่ยืนยันของคืน/ยังไม่ได้หักเงินลูกค้า ภายในกี่ชั่วโมงจึงส่งให้แอดมิน */
    public const RETURN_WAIT_HOURS = 48;

    /** พิกัดที่บันทึกระหว่างทางต้องเคยเข้าใกล้จุดส่งไม่เกินกี่เมตร (หักค่าคลาดเคลื่อนของ GPS แล้ว) */
    public const NEAR_DOOR_M = 300;

    public function __construct(
        private readonly DeliveryFeeCalculator $config,
        private readonly RiderNotificationService $notifier,
    ) {}

    // =====================================================
    // ตรวจหลักฐานตอนงานล้ม
    // =====================================================

    /**
     * ตั้งผลตรวจลงงาน (เรียกใน transaction ที่กำลังเปลี่ยนงานเป็น failed — ยังไม่ save)
     *
     * @param  bool  $byRider  false = แอดมิน/ระบบปิดงาน → ไม่มีคำแจ้งของไรเดอร์ให้ตรวจ ส่งแอดมินเสมอ
     */
    public function assess(RiderJob $job, bool $byRider): void
    {
        if (! RiderEarningService::failedHalfFeeApplies($job)) {
            return;
        }

        $evidence = $this->collectEvidence($job, $byRider);
        $auto = $this->canAutoDecide($job, $byRider, $evidence);

        $job->failure_evidence = $evidence;
        $job->failure_review_status = $auto ? self::EVIDENCE_OK : self::PENDING;
        $job->failure_customer_fault = $auto ? true : null;
    }

    /**
     * ระบบตัดสินเองได้เฉพาะเรื่องที่มีบันทึกของระบบยืนยันครบ — "ลูกค้าไม่รับ/ที่อยู่ผิด/ของเสียหาย" ระบบพิสูจน์เองไม่ได้
     *
     * @param  array<int, array{key: string, ok: ?bool, text: string}>  $evidence
     */
    private function canAutoDecide(RiderJob $job, bool $byRider, array $evidence): bool
    {
        return $byRider
            && $job->failure_reason === 'customer_unreachable'
            && round((float) $job->cod_amount, 2) <= 0
            && $this->hasShop($job)
            && ! $job->failure_gps_far
            && collect($evidence)->every(fn (array $item) => $item['ok'] === true);
    }

    /**
     * @return array<int, array{key: string, ok: ?bool, text: string}> ok: true = ผ่าน · false = ขาด/ขัดกัน · null = ตรวจไม่ได้
     */
    private function collectEvidence(RiderJob $job, bool $byRider): array
    {
        $failedAt = $job->failed_at ?? now();
        $handover = DeliveryHandover::where('rider_job_id', $job->id)->first();
        $geofence = max(10, $this->config->intSetting('rider.handover_geofence_m'));

        $arrivedAt = $handover?->arrival_photo_at;
        $distance = $handover?->arrival_distance_m;
        $atDoor = $arrivedAt !== null && $distance !== null && $distance <= $geofence;

        $items = [[
            'key' => 'door_photo',
            'ok' => $atDoor,
            'text' => match (true) {
                $atDoor => 'ถ่ายรูปที่จุดส่ง ห่าง '.$distance.' ม. เวลา '.$arrivedAt->format('H:i').' น.',
                $arrivedAt !== null => 'มีรูปถึงจุดส่ง แต่ยืนยันระยะไม่ได้',
                filled($job->failure_proof_image) => 'มีรูปแนบ แต่ไม่ได้กดถ่ายรูปถึงจุดส่งในแอป จึงยืนยันสถานที่ไม่ได้',
                default => 'ไม่มีรูปถึงจุดส่ง',
            },
        ]];

        $nearest = $this->nearestTrackedMeters($job, $failedAt);
        $items[] = [
            'key' => 'gps_track',
            'ok' => $nearest === null ? null : $nearest <= self::NEAR_DOOR_M,
            'text' => $nearest === null
                ? 'ไม่มีพิกัดระหว่างทางให้ตรวจ'
                : 'พิกัดระหว่างทางเข้าใกล้จุดส่งที่สุด '.number_format(max(0, $nearest)).' ม.',
        ];

        if (! $byRider || $job->failure_reason !== 'customer_unreachable') {
            return $items;
        }

        $waited = $handover?->wait_until !== null && $handover->wait_until->lte($failedAt);
        $items[] = [
            'key' => 'waited',
            'ok' => $waited,
            'text' => $waited
                ? 'รอที่จุดส่ง '.max(1, (int) $arrivedAt->diffInMinutes($failedAt, true)).' นาที ครบเวลาที่กำหนด'
                : 'รอไม่ครบเวลาที่กำหนด หรือไม่ได้เริ่มจับเวลาในแอป',
        ];

        [$called, $replied] = $this->contactAttempts($job, $arrivedAt, $failedAt);
        $items[] = [
            'key' => 'called',
            'ok' => $called > 0,
            'text' => $called > 0 ? 'โทรในแอปหลังถึงจุดส่ง '.$called.' ครั้ง ไม่มีคนรับ' : 'ไม่มีบันทึกการโทรในแอปหลังถึงจุดส่ง',
        ];
        $items[] = [
            'key' => 'no_reply',
            'ok' => ! $replied,
            'text' => $replied ? 'ลูกค้ารับสายหรือตอบแชทในช่วงนั้น ขัดกับที่แจ้งว่าติดต่อไม่ได้' : 'ลูกค้าไม่ได้รับสายหรือตอบแชทในช่วงนั้น',
        ];

        return $items;
    }

    /**
     * จุดที่ใกล้จุดส่งที่สุดตลอดเที่ยว (เมตร) — ใช้พิกัดที่แอปส่งต่อเนื่อง ไม่ใช่พิกัดที่แนบมากับการกดปุ่ม
     */
    private function nearestTrackedMeters(RiderJob $job, \DateTimeInterface $until): ?int
    {
        if (! DeliveryFeeCalculator::isValidCoordinate($job->delivery_latitude, $job->delivery_longitude) || $job->picked_up_at === null) {
            return null;
        }

        $nearest = null;
        $points = RiderLocation::where('rider_id', $job->rider_id)
            ->whereBetween('recorded_at', [$job->picked_up_at, $until])
            ->toBase()
            ->get(['latitude', 'longitude', 'accuracy']);

        foreach ($points as $point) {
            $meters = HandoverService::distanceMeters(
                (float) $point->latitude,
                (float) $point->longitude,
                (float) $job->delivery_latitude,
                (float) $job->delivery_longitude
            ) - (int) min(100, max(0.0, (float) $point->accuracy));
            $nearest = $nearest === null ? $meters : min($nearest, $meters);
        }

        return $nearest;
    }

    /**
     * @return array{0: int, 1: bool} [จำนวนสายที่ไรเดอร์โทรแล้วไม่มีคนรับ, ลูกค้าเคยรับสาย/ตอบแชทหลังไรเดอร์ถึง]
     */
    private function contactAttempts(RiderJob $job, ?\DateTimeInterface $arrivedAt, \DateTimeInterface $failedAt): array
    {
        $type = match (true) {
            $job->deliverableSource() instanceof Order => OrderConversation::TYPE_SHOP,
            $job->deliverableSource() instanceof FreshMarketOrder => OrderConversation::TYPE_FRESH_MARKET,
            default => null,
        };
        $riderUserId = (int) ($job->rider?->user_id ?? 0);
        $buyerId = (int) ($job->customer_id ?? 0);
        $conversation = $type && $arrivedAt
            ? OrderConversation::where('order_type', $type)->where('order_id', $job->source_id)->first()
            : null;

        if (! $conversation || $riderUserId <= 0 || $buyerId <= 0) {
            return [0, false];
        }

        $calls = $conversation->calls()->whereBetween('created_at', [$arrivedAt, $failedAt])->get();

        // สายที่ไรเดอร์วางเองก่อนหมดเวลา (cancelled) ไม่นับ — กดโทรแล้ววางทันทีไม่ใช่การติดต่อจริง
        $missed = $calls->filter(fn (OrderCall $call) => (int) $call->caller_user_id === $riderUserId
            && (int) $call->callee_user_id === $buyerId
            && in_array($call->status, [OrderCall::STATUS_MISSED, OrderCall::STATUS_DECLINED], true))->count();

        $talked = $calls->contains(fn (OrderCall $call) => $call->accepted_at !== null
            && in_array($buyerId, [(int) $call->caller_user_id, (int) $call->callee_user_id], true)
            && in_array($riderUserId, [(int) $call->caller_user_id, (int) $call->callee_user_id], true));

        $wrote = $conversation->messages()
            ->where('sender_user_id', $buyerId)
            ->whereNotIn('type', ['call', 'system'])
            ->whereBetween('created_at', [$arrivedAt, $failedAt])
            ->exists();

        return [$missed, $talked || $wrote];
    }

    private function hasShop(RiderJob $job): bool
    {
        $source = $job->deliverableSource();

        return $source instanceof Order || $source instanceof FreshMarketOrder;
    }

    // =====================================================
    // ของคืนร้าน
    // =====================================================

    /** งานส่งไม่สำเร็จล่าสุดของออเดอร์นี้ที่ร้านยังไม่ได้ยืนยันเรื่องของคืน */
    public function awaitingReturnFor(Model $order): ?RiderJob
    {
        return RiderJob::forSource($order)
            ->where('status', 'failed')
            ->whereNotNull('failure_review_status')
            ->whereNull('failure_return_status')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * ร้านยืนยันเรื่องของคืน (ผู้เรียกตรวจแล้วว่าเป็นร้านของออเดอร์นี้)
     *
     * @throws RiderJobException
     */
    public function confirmReturn(RiderJob $job, User $shop, string $status, ?string $note = null): RiderJob
    {
        if (! isset(self::RETURN_LABELS[$status])) {
            throw new RiderJobException('INVALID_RETURN', 'ตัวเลือกเรื่องของคืนไม่ถูกต้อง', 422);
        }

        $fresh = DB::transaction(function () use ($job, $shop, $status, $note) {
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'failed' || $locked->failure_review_status === null || $locked->failure_return_status !== null) {
                throw new RiderJobException('RETURN_CLOSED', 'เรื่องของคืนของงานนี้ถูกบันทึกไปแล้ว', 409);
            }

            $locked->forceFill([
                'failure_return_status' => $status,
                'failure_return_at' => now(),
                'failure_return_by' => $shop->id,
                'failure_return_note' => filled($note) ? mb_substr(trim($note), 0, 500) : null,
            ]);

            // ของไม่กลับมา = ระบบตัดสินเองไม่ได้แล้ว
            if ($status === self::RETURN_PROBLEM && $locked->failure_review_status === self::EVIDENCE_OK) {
                $locked->failure_review_status = self::PENDING;
            }
            $locked->save();

            return $locked;
        }, TransactionGuard::ATTEMPTS);

        Log::info('RiderFailure: shop confirmed return', ['job_id' => $fresh->id, 'user_id' => $shop->id, 'status' => $status]);

        if ($status === self::RETURN_PROBLEM) {
            $this->notifyAdminsPending($fresh, self::RETURN_LABELS[$status].($fresh->failure_return_note ? ' — '.$fresh->failure_return_note : ''));
        } else {
            $this->advance($fresh);
        }

        return $fresh->fresh();
    }

    // =====================================================
    // เดินเรื่อง / ตัดสิน
    // =====================================================

    /**
     * งานที่หลักฐานครบ: ครบเงื่อนไขแล้ว → อนุมัติ + จ่าย · รอนานเกิน → ส่งแอดมิน (sweep เรียกทุกนาที)
     */
    public function advance(RiderJob $job): void
    {
        $result = DB::transaction(function () use ($job) {
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'failed' || $locked->failure_review_status !== self::EVIDENCE_OK) {
                return null;
            }

            $returned = in_array($locked->failure_return_status, [self::RETURN_RECEIVED, self::RETURN_NOT_NEEDED], true);
            if ($returned && self::withheldFor($locked) >= $locked->failedHalfFee()) {
                $locked->forceFill([
                    'failure_review_status' => self::APPROVED,
                    'failure_reviewed_at' => now(),
                    'failure_review_note' => 'ระบบอนุมัติ: หลักฐานครบ ร้านยืนยันเรื่องของคืน และหักจากเงินคืนลูกค้าแล้ว',
                ])->save();

                return self::APPROVED;
            }

            if ($locked->failed_at !== null && $locked->failed_at->lte(now()->subHours(self::RETURN_WAIT_HOURS))) {
                $locked->forceFill(['failure_review_status' => self::PENDING])->save();

                return self::PENDING;
            }

            return null;
        }, TransactionGuard::ATTEMPTS);

        if ($result === self::APPROVED) {
            app(RiderEarningService::class)->settleFailed($job->fresh());
        } elseif ($result === self::PENDING) {
            $fresh = $job->fresh();
            $this->notifyAdminsPending($fresh, $fresh->failure_return_status === null
                ? 'ร้านยังไม่ยืนยันเรื่องของคืนภายใน '.self::RETURN_WAIT_HOURS.' ชั่วโมง'
                : 'ออเดอร์ยังไม่ได้คืนเงินลูกค้า จึงยังไม่มีเงินส่วนที่หักมาจ่าย');
        }
    }

    /** เดินเรื่องงานที่หลักฐานครบทั้งหมด (ล้มงานเดียวไม่กระทบงานอื่น) */
    public function advanceDue(int $limit = 50): void
    {
        RiderJob::where('status', 'failed')
            ->where('failure_review_status', self::EVIDENCE_OK)
            ->where(fn ($q) => $q->whereNotNull('failure_return_status')
                ->orWhere('failed_at', '<=', now()->subHours(self::RETURN_WAIT_HOURS)))
            ->orderBy('failed_at')
            ->limit($limit)
            ->get()
            ->each(function (RiderJob $job) {
                try {
                    $this->advance($job);
                } catch (\Throwable $e) {
                    Log::error('RiderFailure: advance failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
                }
            });
    }

    /**
     * แอดมินตัดสิน (กดซ้ำ/กดพร้อมกันสองคน = คนที่สองได้ ALREADY_DECIDED เงินขยับครั้งเดียว)
     *
     * @param  bool  $chargeCustomer  อนุมัติแล้วหักจากเงินคืนลูกค้า (เฉพาะเหตุจากลูกค้าที่จ่ายล่วงหน้า) · false = แพลตฟอร์มจ่าย
     *
     * @throws RiderJobException
     */
    public function decide(RiderJob $job, User $admin, bool $approve, string $note, bool $chargeCustomer = false): RiderJob
    {
        $note = trim($note);
        if (mb_strlen($note) < 3) {
            throw new RiderJobException('NOTE_REQUIRED', 'กรุณาระบุเหตุผลให้ชัดเจน', 422);
        }

        $fresh = DB::transaction(function () use ($job, $admin, $approve, $note, $chargeCustomer) {
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'failed' || ! in_array($locked->failure_review_status, [self::PENDING, self::EVIDENCE_OK], true)) {
                throw new RiderJobException('ALREADY_DECIDED', 'งานนี้ตัดสินไปแล้ว', 409);
            }
            if ($approve && $chargeCustomer && ! self::mayChargeCustomer($locked)) {
                throw new RiderJobException('CANNOT_CHARGE', 'งานนี้หักจากเงินคืนลูกค้าไม่ได้', 422);
            }

            $locked->forceFill([
                'failure_review_status' => $approve ? self::APPROVED : self::REJECTED,
                'failure_customer_fault' => $approve && $chargeCustomer,
                'failure_reviewed_at' => now(),
                'failure_reviewed_by' => $admin->id,
                'failure_review_note' => mb_substr($note, 0, 1000),
            ])->save();

            return $locked;
        }, TransactionGuard::ATTEMPTS);

        Log::info('RiderFailure: admin decided', [
            'job_id' => $fresh->id, 'admin_id' => $admin->id, 'approve' => $approve, 'charge_customer' => $chargeCustomer,
        ]);

        RiderDeliveryStats::forget((int) $fresh->rider_id);

        if ($approve) {
            try {
                app(RiderEarningService::class)->settleFailed($fresh);
            } catch (\Throwable $e) {
                // อนุมัติแล้ว จ่ายไม่ผ่านรอบนี้ → rider:sweep-pending จ่ายให้เอง
                Log::warning('RiderFailure: approved but not paid yet', ['job_id' => $fresh->id, 'error' => $e->getMessage()]);
            }
        } else {
            $this->notifier->notifyRider($fresh->rider, $fresh, 'ไม่อนุมัติค่าวิ่งครึ่งหนึ่ง',
                "งาน #{$fresh->job_number}: ".$fresh->failure_review_note, 'failure_rejected');
        }

        return $fresh->fresh();
    }

    // =====================================================
    // ตัวช่วยที่จุดอื่นเรียก
    // =====================================================

    public static function mayChargeCustomer(RiderJob $job): bool
    {
        return $job->failedByCustomer() && round((float) $job->cod_amount, 2) <= 0;
    }

    /** เงินที่หักจากลูกค้ามาชดเชยงานนี้แล้วจริง */
    public static function withheldFor(RiderJob $job): float
    {
        return round((float) PlatformTransaction::where('source_type', RiderEarningService::REF_EARNING)
            ->where('source_id', $job->id)
            ->where('sub_type', RiderEarningService::PLATFORM_FAILED_HALF_RECOVERED)
            ->sum('amount'), 2);
    }

    /**
     * ออเดอร์นี้ต้องพักการยกเลิก/คืนเงินไว้ก่อนไหม → ข้อความไทย (null = ไม่พัก)
     *
     * คืนเงินไปก่อนแอดมินตัดสิน = หักจากลูกค้าไม่ได้อีก แพลตฟอร์มต้องออกเอง · เรียกไรเดอร์ใหม่ยังทำได้ตามปกติ
     */
    public function refundHoldMessage(Model $source): ?string
    {
        if (! $source->exists) {
            return null;
        }

        $job = RiderJob::forSource($source)
            ->where('status', 'failed')
            ->where('failure_review_status', self::PENDING)
            ->whereIn('failure_reason', RiderJob::CUSTOMER_FAULT_REASONS)
            ->where('cod_amount', '<=', 0)
            ->orderBy('id')
            ->get()
            ->first(fn (RiderJob $job) => self::withheldFor($job) <= 0);

        return $job
            ? "ทีมงานกำลังตรวจหลักฐานการส่งไม่สำเร็จของงาน #{$job->job_number} ยกเลิกหรือคืนเงินได้หลังแอดมินตัดสินที่หน้างานไรเดอร์"
            : null;
    }

    /** ข้อความบอกไรเดอร์ว่าค่าวิ่งครึ่งหนึ่งอยู่ขั้นไหน (null = งานนี้ไม่เข้าเกณฑ์) */
    public static function riderNotice(RiderJob $job): ?string
    {
        $amount = '฿'.number_format($job->failedHalfFee(), 2);

        return match ($job->failure_review_status) {
            self::PENDING => "ค่าวิ่งครึ่งหนึ่ง {$amount} รอทีมงานตรวจหลักฐานก่อนโอน",
            self::EVIDENCE_OK => "หลักฐานครบแล้ว ค่าวิ่งครึ่งหนึ่ง {$amount} จะเข้ากระเป๋าหลังร้านยืนยันเรื่องของคืนและปิดเรื่องคืนเงินลูกค้า",
            self::APPROVED => "ระบบจะโอนค่าวิ่งครึ่งหนึ่ง {$amount} เข้ากระเป๋าไรเดอร์ให้อัตโนมัติ",
            self::REJECTED => 'ทีมงานตรวจแล้ว ไม่อนุมัติค่าวิ่งครึ่งหนึ่งของงานนี้'.($job->failure_review_note ? ': '.$job->failure_review_note : ''),
            default => null,
        };
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            self::PENDING => 'รอแอดมินตัดสิน',
            self::EVIDENCE_OK => 'หลักฐานครบ รอของคืนและคืนเงินลูกค้า',
            self::APPROVED => 'อนุมัติแล้ว',
            self::REJECTED => 'ไม่อนุมัติ',
            default => '-',
        };
    }

    /** ประวัติ 90 วันของไรเดอร์ ให้แอดมินเห็นว่าแจ้งส่งไม่สำเร็จบ่อยผิดปกติไหม */
    public function riderHistory(int $riderId): array
    {
        $rows = RiderJob::where('rider_id', $riderId)
            ->where('created_at', '>=', now()->subDays(90))
            ->whereNotNull('picked_up_at')
            ->selectRaw("SUM(status = 'completed') as completed, SUM(status = 'failed') as failed, SUM(status = 'failed' AND failure_review_status = 'rejected') as rejected")
            ->first();

        return ['completed' => (int) $rows?->completed, 'failed' => (int) $rows?->failed, 'rejected' => (int) $rows?->rejected];
    }

    private function notifyAdminsPending(RiderJob $job, string $why): void
    {
        $this->notifier->notifyAdmins(
            'งานส่งไม่สำเร็จ รอแอดมินตัดสิน',
            "งาน #{$job->job_number}: {$why}",
            ['job_id' => (int) $job->id, 'rider_id' => $job->rider_id, 'event' => 'failure_review'],
            route('admin.rider-jobs.show', $job),
        );
    }
}
