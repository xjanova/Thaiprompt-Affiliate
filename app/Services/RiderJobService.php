<?php

namespace App\Services;

use App\Events\Marketplace\RiderAbandonedJob;
use App\Exceptions\RiderJobException;
use App\Models\DeliveryHandover;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Rider\RiderDepositService;
use App\Support\TransactionGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * จุดเดียวที่เปลี่ยนสถานะงานไรเดอร์ได้ (state machine ตาม RiderJob::TRANSITIONS)
 *
 * ทุกการเปลี่ยนสถานะ:
 *   1. DB::transaction + lockForUpdate แถวงาน
 *   2. ตรวจ RiderJob::TRANSITIONS (ผิด → RiderJobException INVALID_TRANSITION 409)
 *   3. ถ้าอยู่สถานะปลายทางอยู่แล้ว → คืนงานเดิม ไม่ทำซ้ำ (กดซ้ำ/เน็ตหลุดแล้วส่งใหม่ได้)
 *   4. เรียก $job->source->onRiderJobStatusChanged($job, $from) ใน transaction เดียวกัน
 *   5. หลัง commit แจ้งผู้ซื้อ/ผู้ขาย/ไรเดอร์ (in-app + Expo push — ไม่ใช้ LINE push)
 *
 * รับงานเป็น race-safe: UPDATE ... WHERE id=? AND status='pending' AND rider_id IS NULL
 * + ล็อกแถวไรเดอร์ กันไรเดอร์คนเดียวถือ 2 งานพร้อมกัน
 */
class RiderJobService
{
    /** กดออกเดินทางภายในกี่วินาทีหลังรับงาน = ถือว่าต่อเนื่องกัน ไม่แจ้ง "กำลังไปรับของ" ซ้ำ */
    private const PICKING_UP_NOTICE_GAP_SECONDS = 60;

    public function __construct(
        private readonly DeliveryFeeCalculator $config,
        private readonly RiderEarningService $earnings,
        private readonly RiderNotificationService $notifier,
    ) {}

    // =====================================================
    // รับงาน / คืนงาน
    // =====================================================

    /**
     * ไรเดอร์กดรับงาน
     *
     * ไรเดอร์รอบ 2: ตัดสินตอนนี้ว่างานต้อง "สแกนส่งมอบ" หรือไม่ (RiderJob::handoverRequiredOnAccept — ไม่ขึ้นกับ build แอปแล้ว)
     * (2026-10-13) ไรเดอร์รับงานได้ผ่านแอปเท่านั้น — หน้าเว็บ/LINE ถูกปิดที่ช่องทางของตัวเอง, API บังคับ X-App-Build ≥ rider.min_app_build
     * ด่าน eKYC อยู่ใน Rider::onlineBlockReason → ยังไม่ยืนยันตัวตน = 422 KYC_REQUIRED ทุกช่องทาง
     *
     * ออเดอร์ต้นทางถูกยกเลิก/คืนเงินแล้ว → 409 SOURCE_NOT_DISPATCHABLE (ตรวจหลังล็อกแถวออเดอร์)
     *
     * @throws RiderJobException JOB_TAKEN|NOT_ELIGIBLE|KYC_REQUIRED|HAS_ACTIVE_JOB|INSUFFICIENT_COD_CREDIT|SELF_ORDER|SOURCE_NOT_DISPATCHABLE
     */
    public function accept(RiderJob $job, Rider $rider): RiderJob
    {
        $rider->refresh();
        $job->refresh();

        // กดซ้ำหลังรับสำเร็จแล้ว → คืนงานเดิม
        if ((int) $job->rider_id === (int) $rider->id && $job->status !== 'pending' && ! $job->isTerminal()) {
            return $job;
        }

        if (! $job->isOpen()) {
            throw RiderJobException::jobTaken();
        }

        // ไรเดอร์ที่คืนงานนี้ไปแล้วรับซ้ำไม่ได้ — หน้ารายการงาน/หน้ารายละเอียดซ่อนงานนี้จากเขาอยู่แล้ว
        // แต่ปุ่มรับงานเรียก service ตรงๆ เดิมจึงยิงรับซ้ำได้ (รับ → คืน → รับ วนจนงานค้าง)
        if (in_array((int) $rider->id, $job->releasedRiderIds(), true)) {
            throw RiderJobException::jobTaken();
        }

        $this->assertRiderCanAccept($rider);

        // 🛡️ วงเงินจากเงินประกัน (2026-12-17): บิลรวมเกิน N เท่าของเงินประกันที่วางแล้วรับไม่ได้ (บิลเล็กรับได้ทุกคน)
        app(RiderDepositService::class)->assertCanTakeJob($rider, $job);

        if (in_array((int) $rider->user_id, $job->partyUserIds(), true)) {
            throw RiderJobException::selfOrder();
        }

        if ($job->dispatch_type === 'cascade'
            && $job->current_offer_rider_id !== null
            && (int) $job->current_offer_rider_id !== (int) $rider->id) {
            throw RiderJobException::jobTaken();
        }

        if ($job->lockedAwayFrom($rider)) { // ไรเดอร์รอบ 2 (social): ช่วงที่ผู้ซื้อล็อกเรียกไรเดอร์คนอื่น
            throw RiderJobException::jobTaken();
        }

        $this->assertWithinPickupRadius($job, $rider);

        $accepted = DB::transaction(function () use ($job, $rider) {
            // ล็อกออเดอร์ต้นทางเป็นอันดับแรก (ออเดอร์ → ไรเดอร์ → วอลเลต → งาน) ให้ลำดับตรงกับทางยกเลิกออเดอร์
            // (Order::cancel ล็อกออเดอร์ → cancelJobsForSource ล็อกงาน → refreshAvailabilityAfterJob เขียนแถวไรเดอร์)
            // ล็อกไรเดอร์ก่อนแล้วค่อยรอออเดอร์ = ล็อกไขว้กัน → deadlock
            // ออเดอร์ต้นทางถูกยกเลิก/คืนเงินไปแล้ว (เช่น ยกเลิกพร้อมกับที่ไรเดอร์กดรับ หรือปิดงานค้างไม่สำเร็จ)
            // → ห้ามรับงาน ไม่งั้นไรเดอร์วิ่งไปรับของของออเดอร์ที่คืนเงินผู้ซื้อแล้ว
            if ($this->sourceClosedLocked($job)) {
                Log::warning('RiderJob: accept refused, source order closed', ['job_id' => $job->id, 'rider_id' => $rider->id]);

                throw RiderJobException::sourceClosed();
            }

            /** @var Rider $lockedRider */
            $lockedRider = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();

            if ($reason = $lockedRider->onlineBlockReason()) {
                throw RiderJobException::fromBlockReason($reason, $lockedRider);
            }

            // อ่านแบบล็อก (เห็นข้อมูลล่าสุดที่ commit แล้ว) → กดรับ 2 งานพร้อมกันจะผ่านได้งานเดียว
            $activeId = RiderJob::where('rider_id', $lockedRider->id)
                ->whereIn('status', RiderJob::ACTIVE_STATUSES)
                ->lockForUpdate()
                ->value('id');
            if ($activeId) {
                throw RiderJobException::hasActiveJob((int) $activeId);
            }

            // ระหว่างรอ lock ระบบอาจปิดรับงานให้แล้ว (auto-offline)
            if ($lockedRider->availability !== 'online') {
                throw RiderJobException::notEligible('กรุณาเปิดรับงานก่อน', 'OFFLINE');
            }

            $this->assertCodCredit($job, $lockedRider);

            // อ่านประวัติการเสนองานแบบล็อก (แถวเดียวกับที่ UPDATE ด้านล่างล็อกอยู่แล้ว — ลำดับล็อกไม่เปลี่ยน)
            // เดิมใช้ค่าที่อ่านไว้ก่อนเข้า transaction: ถ้ามีการคืนงาน/เสนองานรอบใหม่แทรกเข้ามา
            // UPDATE จะเขียนทับประวัติด้วยค่าเก่า ทำให้รายการ "คืนงานแล้ว" หาย
            /** @var RiderJob|null $lockedJob */
            $lockedJob = RiderJob::whereKey($job->id)->lockForUpdate()->first();
            if (! $lockedJob || in_array((int) $lockedRider->id, $lockedJob->releasedRiderIds(), true)) {
                throw RiderJobException::jobTaken();
            }

            $attempts = $lockedJob->dispatch_attempts ?? [];
            $marked = false;
            foreach ($attempts as &$attempt) {
                if ((int) ($attempt['rider_id'] ?? 0) === (int) $lockedRider->id && ($attempt['status'] ?? null) === 'pending') {
                    $attempt['status'] = 'accepted';
                    $attempt['responded_at'] = now()->toIso8601String();
                    $marked = true;
                    break;
                }
            }
            unset($attempt);
            if (! $marked) {
                $attempts[] = ['rider_id' => (int) $lockedRider->id, 'status' => 'accepted', 'responded_at' => now()->toIso8601String()];
            }

            // ✅ Race-safe: มีแค่คนเดียวที่ UPDATE ผ่าน
            $query = RiderJob::whereKey($job->id)
                ->where('status', 'pending')
                ->whereNull('rider_id');

            if ($job->dispatch_type === 'cascade') {
                $query->where(function ($q) use ($lockedRider) {
                    $q->whereNull('current_offer_rider_id')
                        ->orWhere('current_offer_rider_id', $lockedRider->id);
                });
            }

            // ไรเดอร์รอบ 2 (social): ตรวจซ้ำตอน UPDATE — ช่วงล็อกรับได้เฉพาะไรเดอร์ที่ผู้ซื้อเลือก
            $query->where(fn ($q) => $q->whereNull('preferred_until')->orWhere('preferred_until', '<=', now())->orWhere('preferred_rider_id', $lockedRider->id));

            $updated = $query->update([
                // ไรเดอร์รอบ 2: งานที่มีออเดอร์ต้นทาง + เปิด rider.handover_enabled = ต้องสแกนส่งมอบเสมอ
                // (ผู้ซื้อที่ไม่มีแอปใช้ทางสำรองรูป 2 รอบ + ปลดเงินอัตโนมัติ)
                'handover_required' => $job->handoverRequiredOnAccept(),
                'rider_id' => $lockedRider->id,
                'status' => 'accepted',
                'accepted_at' => now(),
                'current_offer_rider_id' => null,
                'offer_expires_at' => null,
                'dispatch_attempts' => json_encode($attempts),
                'tracking_token' => $job->tracking_token ?: Str::random(48),
                'tracking_expires_at' => now()->addHours(max(1, $this->config->intSetting('rider.tracking_expiry_hours'))),
                'gps_active' => true,
                'gps_lost_at' => null,
                'gps_warning_count' => 0,
            ]);

            if ($updated === 0) {
                throw RiderJobException::jobTaken();
            }

            $lockedRider->forceFill(['availability' => 'busy'])->save();
            $lockedRider->increment('total_jobs');

            /** @var RiderJob $fresh */
            $fresh = RiderJob::whereKey($job->id)->firstOrFail();
            $this->callSourceHook($fresh, 'pending');

            return $fresh;
        });

        Log::info('RiderJob: accepted', ['job_id' => $accepted->id, 'rider_id' => $rider->id]);

        $this->notifier->notifyParties($accepted->partyUserIds(), $accepted, 'accepted');

        return $accepted;
    }

    /**
     * ไรเดอร์คืนงาน (ก่อนรับของเท่านั้น) → งานกลับเป็น pending แล้วกระจายใหม่
     *
     * นับเป็นการยกเลิกงานของไรเดอร์ (riders.cancelled_jobs) + ยิง RiderAbandonedJob หลัง commit
     *
     * @param  string  $abandonReason  RiderAbandonedJob::REASON_* (released = ไรเดอร์กดเอง · gps_lost = ระบบคืนให้เพราะ GPS หาย)
     */
    public function release(RiderJob $job, Rider $rider, string $reason, string $abandonReason = RiderAbandonedJob::REASON_RELEASED): RiderJob
    {
        $reason = trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : 'ไรเดอร์คืนงาน';

        [$fresh, $changed] = $this->transition(
            $job,
            'pending',
            $rider,
            function (RiderJob $locked) use ($rider, $reason) {
                $attempts = $locked->dispatch_attempts ?? [];
                $attempts[] = [
                    'rider_id' => (int) $rider->id,
                    'status' => 'released',
                    'reason' => $reason,
                    'at' => now()->toIso8601String(),
                ];

                // คืนงาน = ไม่มีไรเดอร์แล้ว → หยุดแชร์ตำแหน่งลูกค้า (ลูกค้าต้องเปิดแชร์ใหม่กับไรเดอร์คนถัดไปเอง)
                $locked->fill(array_merge([
                    'rider_id' => null,
                    'accepted_at' => null,
                    'release_count' => (int) $locked->release_count + 1,
                    'dispatch_attempts' => $attempts,
                    'current_offer_rider_id' => null,
                    'offer_expires_at' => null,
                    'gps_active' => true,
                    'gps_lost_at' => null,
                    'gps_warning_count' => 0,
                ], $this->stopCustomerSharing()));

                Rider::whereKey($rider->id)->increment('cancelled_jobs');
            },
            fn (RiderJob $locked) => $locked->status === 'pending'
                && in_array((int) $rider->id, $locked->releasedRiderIds(), true),
            afterSave: fn () => Rider::find($rider->id)?->refreshAvailabilityAfterJob(),
        );

        if (! $changed) {
            return $fresh;
        }

        Log::info('RiderJob: released', ['job_id' => $fresh->id, 'rider_id' => $rider->id, 'reason' => $reason, 'by' => $abandonReason]);

        $this->afterBackToQueue($fresh, $abandonReason === RiderAbandonedJob::REASON_GPS_LOST ? 'gps_released' : 'released');

        // ระบบคะแนนไรเดอร์ (รอบหน้า) ฟัง event นี้ — ห้ามให้ listener ทำการคืนงานล้ม
        try {
            RiderAbandonedJob::dispatch((int) $fresh->id, (int) $rider->id, $abandonReason);
        } catch (\Throwable $e) {
            Log::warning('RiderJob: RiderAbandonedJob listener failed', ['job_id' => $fresh->id, 'error' => $e->getMessage()]);
        }

        return $fresh->fresh();
    }

    /**
     * กติกาตัดเวลา (2026-10-13): ไรเดอร์รับงานแล้ว GPS หายเกิน rider.gps_lost_release_minutes ก่อนรับของ
     * → ระบบคืนงานเข้าคิวแทนไรเดอร์ (ทางเดียวกับไรเดอร์กดคืนงาน: นับ cancelled_jobs · ไม่เสนองานนี้ให้คนเดิมอีก)
     * แจ้งไรเดอร์ + ผู้ซื้อ + ร้าน (in-app/Expo push — ห้าม LINE push)
     *
     * ตรวจซ้ำหลังล็อก: ไรเดอร์รับของไปแล้ว/งานจบ/ไม่ใช่ไรเดอร์คนเดิม → ไม่ทำอะไร (คืน null)
     */
    public function releaseForGpsLoss(RiderJob $job, int $minutes): ?RiderJob
    {
        $job->refresh();
        $rider = $job->rider_id ? Rider::find($job->rider_id) : null;

        if (! $rider || ! in_array($job->status, ['accepted', 'picking_up'], true)) {
            return null;
        }

        // ไรเดอร์อาจออกเงินซื้อของไปแล้ว (ฝากซื้อ) → ไม่ดึงงานคืนเอง แอดมินได้แจ้งเตือนเมื่อค้างนาน
        $source = $job->deliverableSource();
        if ($source && method_exists($source, 'riderHoldsDuringGpsLoss') && $source->riderHoldsDuringGpsLoss()) {
            return null;
        }

        // ตรวจซ้ำด้วยข้อมูลล่าสุด: ตำแหน่งเพิ่งเข้ามา / เพิ่งรับงาน → GPS ไม่ได้หายครบเวลา
        $cutoff = now()->subMinutes($minutes);
        foreach ([$rider->last_location_update, $job->accepted_at] as $signal) {
            if ($signal !== null && $signal->gt($cutoff)) {
                return null;
            }
        }

        $releasesBefore = (int) $job->release_count;

        try {
            $fresh = $this->release(
                $job,
                $rider,
                "GPS ขาดการเชื่อมต่อเกิน {$minutes} นาทีก่อนรับของ ระบบคืนงานอัตโนมัติ",
                RiderAbandonedJob::REASON_GPS_LOST
            );
        } catch (RiderJobException $e) {
            // ไรเดอร์เพิ่งกดรับของ/งานถูกยกเลิกพอดี → ไม่ต้องคืนงาน
            Log::info('RiderJob: GPS release skipped', ['job_id' => $job->id, 'code' => $e->errorCode]);

            return null;
        }

        // คำขออื่นคืนงานไปก่อนแล้ว (ไม่ได้เปลี่ยนจริงรอบนี้) → ไม่แจ้งซ้ำ
        if ($fresh->status !== 'pending' || $fresh->rider_id !== null || (int) $fresh->release_count <= $releasesBefore) {
            return null;
        }

        // GPS ยังไม่กลับ → ปิดรับงานไว้ก่อน (ไม่ให้ระบบเสนองานอื่นให้ไรเดอร์ที่ติดต่อไม่ได้) ไรเดอร์เปิดรับงานใหม่เองในแอป
        Rider::whereKey($rider->id)->where('availability', 'online')->update(['availability' => 'offline']);

        $this->notifier->notifyRider(
            $rider,
            $fresh,
            'งานถูกคืนอัตโนมัติ',
            "ระบบไม่ได้รับตำแหน่งของคุณเกิน {$minutes} นาที งาน #{$fresh->job_number} จึงถูกส่งต่อให้ไรเดอร์คนอื่น และนับเป็นการยกเลิกงาน เปิด GPS แล้วกดเปิดรับงานใหม่ในแอปได้เลย",
            'gps_released'
        );

        return $fresh;
    }

    // =====================================================
    // ระหว่างทาง
    // =====================================================

    /**
     * ไรเดอร์กำลังเดินทางไปรับของ
     */
    public function markPickingUp(RiderJob $job, Rider $rider): RiderJob
    {
        [$fresh, $changed] = $this->transition($job, 'picking_up', $rider);

        // แอปรุ่นใหม่รับงานแล้วเปิดแผนที่ไปร้านทันที (picking_up ตามหลัง accepted ไม่กี่วินาที)
        // ข้อความ "รับงานแล้ว กำลังไปรับของ" เพิ่งส่งไป → ไม่แจ้งซ้ำ (เสียงแจ้งเตือนอันที่สองจะทับเสียงน้องพร้อมของร้าน)
        $justAccepted = $fresh->accepted_at?->gt(now()->subSeconds(self::PICKING_UP_NOTICE_GAP_SECONDS)) ?? false;

        if ($changed && ! $justAccepted) {
            $this->notifier->notifyParties($fresh->partyUserIds(), $fresh, 'picking_up');
        }

        return $fresh;
    }

    /**
     * ไรเดอร์รับของแล้ว (รูปยืนยันไม่บังคับ) — ปุ่ม "รับของแล้ว" แบบเดิม
     *
     * (2026-12-17) งานที่ต้องสแกนรับของที่ร้าน (RiderJob::pickupScanRequired) → 409 PICKUP_SCAN_REQUIRED
     * ไรเดอร์ต้องสแกน QR/กรอกรหัสของร้านผ่าน PickupScanService แทน
     *
     * @throws RiderJobException PICKUP_SCAN_REQUIRED|INVALID_TRANSITION|NOT_YOUR_JOB
     */
    public function markPickedUp(RiderJob $job, Rider $rider, ?UploadedFile $photo = null): RiderJob
    {
        $job->refresh();
        if ($job->status === 'picked_up' && (int) $job->rider_id === (int) $rider->id) {
            return $job;
        }

        // ตรวจเจ้าของงานก่อน (ไรเดอร์คนอื่นได้ NOT_YOUR_JOB เหมือนเดิม ไม่ใช่ข้อความให้ไปสแกน)
        if ((int) $job->rider_id !== (int) $rider->id) {
            throw RiderJobException::notYourJob();
        }

        if ($job->pickupScanRequired()) {
            throw RiderJobException::pickupScanRequired();
        }

        $path = $this->storePhoto($photo, $job, 'pickup_proof', false);

        try {
            [$fresh, $changed] = $this->transition($job, 'picked_up', $rider, function (RiderJob $locked) use ($path) {
                $locked->picked_up_at = now();
                $locked->pickup_method = 'button';
                if ($path) {
                    $locked->pickup_proof_image = $path;
                }
            });
        } catch (\Throwable $e) {
            $this->deletePhoto($path);
            throw $e;
        }

        if (! $changed) {
            $this->deletePhoto($path);
        } else {
            $this->notifier->notifyParties($fresh->partyUserIds(), $fresh, 'picked_up');
            $this->ensureHandoverQuietly($fresh);
        }

        return $fresh;
    }

    /**
     * รับของแล้วหลังยืนยันตัวตนกับร้านสำเร็จ (สแกน QR/กรอกรหัสของร้าน) หรือแอดมินบังคับรับของแทน (2026-12-17)
     *
     * ผู้เรียก (PickupScanService) ตรวจ QR/รหัส/รัศมีมาแล้ว — ที่นี่เปลี่ยนสถานะแบบเดียวกับ markPickedUp
     * (ล็อกแถวงาน · picked_up_at · hook ออเดอร์ · แจ้งทุกฝ่าย · สร้างแถวส่งมอบ) กดซ้ำ = ได้ผลเดิม
     *
     * @param  Rider|null  $rider  ไรเดอร์ผู้สแกน (null = แอดมินบังคับ ข้ามการตรวจเจ้าของงาน)
     * @param  string  $method  qr | code | admin
     * @param  int|null  $distanceM  ระยะไรเดอร์ถึงจุดรับของตอนสแกน (เมตร)
     * @param  callable(RiderJob): void|null  $assertLocked  ตรวจซ้ำหลังล็อกแถวงาน (เช่น สถานะยังรับของได้)
     * @return array{0: RiderJob, 1: bool} [งานล่าสุด, เปลี่ยนจริงหรือไม่]
     *
     * @throws RiderJobException INVALID_TRANSITION|NOT_YOUR_JOB
     */
    public function markPickedUpVerified(RiderJob $job, ?Rider $rider, string $method, ?int $distanceM = null, ?callable $assertLocked = null): array
    {
        [$fresh, $changed] = $this->transition(
            $job,
            'picked_up',
            $rider,
            function (RiderJob $locked) use ($method, $distanceM, $assertLocked) {
                if ($assertLocked) {
                    $assertLocked($locked);
                }

                $locked->picked_up_at = now();
                $locked->pickup_method = $method;
                $locked->pickup_distance_m = $distanceM;
                // ใช้รหัส/QR รอบนี้แล้ว → ล้างตัวนับครั้งผิด
                $locked->pickup_code_attempts = 0;
                $locked->pickup_code_locked_until = null;
            },
            // กดซ้ำหลังรับของแล้ว (ไรเดอร์คนเดิม) → ไม่ทำซ้ำ
            fn (RiderJob $locked) => $locked->status === 'picked_up'
                && ($rider === null || (int) $locked->rider_id === (int) $rider->id),
        );

        if ($changed) {
            $this->notifier->notifyParties($fresh->partyUserIds(), $fresh, 'picked_up');
            $this->ensureHandoverQuietly($fresh);
        }

        return [$fresh, $changed];
    }

    /**
     * ไรเดอร์ออกเดินทางไปส่ง
     */
    public function markDelivering(RiderJob $job, Rider $rider): RiderJob
    {
        [$fresh, $changed] = $this->transition($job, 'delivering', $rider);

        if ($changed) {
            $this->notifier->notifyParties($fresh->partyUserIds(), $fresh, 'delivering');
            $this->ensureHandoverQuietly($fresh);
        }

        return $fresh;
    }

    /**
     * ส่งของถึงมือลูกค้า → delivered → completed (ในคำขอเดียว) + เคลียร์เงินไรเดอร์
     *
     * @param  bool  $codCollected  ต้องเป็น true เมื่องานเก็บเงินปลายทาง
     *
     * @throws RiderJobException PHOTO_REQUIRED|COD_CONFIRM_REQUIRED|INVALID_TRANSITION|NOT_YOUR_JOB
     */
    public function deliver(RiderJob $job, Rider $rider, UploadedFile $photo, ?float $lat, ?float $lng, bool $codCollected): RiderJob
    {
        $job->refresh();

        // กดซ้ำหลังส่งสำเร็จ → คืนงานเดิม (และลองเคลียร์เงินซ้ำแบบ idempotent)
        if (in_array($job->status, ['delivered', 'completed'], true) && (int) $job->rider_id === (int) $rider->id) {
            $this->settleQuietly($job);

            return $job->fresh();
        }

        // ไรเดอร์รอบ 2: งานที่ต้องสแกนส่งมอบ ห้ามปิดด้วยปุ่มส่งของแบบเดิม (เงินผู้ซื้อพักไว้จนส่งมอบครบ)
        if ($job->handover_required) {
            throw RiderJobException::handoverRequired();
        }

        $cod = round((float) $job->cod_amount, 2);
        if ($cod > 0 && ! $codCollected) {
            throw RiderJobException::codConfirmRequired($cod);
        }

        $path = $this->storePhoto($photo, $job, 'delivery_proof', true);
        $graceMinutes = max(1, $this->config->intSetting('rider.tracking_grace_minutes'));
        $validPoint = $lat !== null && $lng !== null && DeliveryFeeCalculator::isValidCoordinate($lat, $lng);

        try {
            $completed = DB::transaction(function () use ($job, $rider, $path, $cod, $validPoint, $lat, $lng, $graceMinutes) {
                // ล็อกออเดอร์ต้นทางก่อนแถวงาน (ลำดับเดียวกับ accept และทางยกเลิกออเดอร์: ออเดอร์ → งาน)
                // ออเดอร์ถูกยกเลิก/คืนเงินไปแล้ว (เช่น ยกเลิกพร้อมกับที่ไรเดอร์กดรับของ งานจึงไม่ถูกปิดตาม)
                // → ห้ามปิดงานเป็นส่งสำเร็จ ไม่งั้นไรเดอร์ได้ค่าวิ่งและออเดอร์ที่คืนเงินแล้วถูกเปลี่ยนเป็นส่งถึง
                $sourceClosed = $this->sourceClosedLocked($job);

                $locked = $this->lockJob($job);

                if ((int) $locked->rider_id !== (int) $rider->id) {
                    throw RiderJobException::notYourJob();
                }

                // ตรวจซ้ำหลังล็อกแถวงาน — ปุ่มส่งของแบบเดิมต้องไม่ปิดงานที่ต้องสแกนส่งมอบได้ไม่ว่าทางไหน
                if ($locked->handover_required) {
                    throw RiderJobException::handoverRequired();
                }

                $from = (string) $locked->status;
                if (! RiderJob::canTransition($from, 'delivered')) {
                    throw RiderJobException::invalidTransition($from, 'delivered');
                }

                // ตรวจหลังยืนยันว่าเป็นเจ้าของงานและงานอยู่ในสถานะที่ส่งได้ (คนอื่น/สถานะอื่นได้ error เดิม ไม่แตะงาน)
                if ($sourceClosed) {
                    return null;
                }

                // ขั้นที่ 1: delivered
                $locked->fill([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                    'delivery_proof_image' => $path,
                    'delivered_latitude' => $validPoint ? $lat : null,
                    'delivered_longitude' => $validPoint ? $lng : null,
                    'cod_collected_at' => $cod > 0 ? now() : null,
                ])->save();
                $this->callSourceHook($locked, $from);

                // ขั้นที่ 2: completed ทันที (ปิดลิงก์ติดตาม + หยุดแชร์ตำแหน่งลูกค้า)
                $locked->fill(array_merge([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'tracking_expires_at' => now()->addMinutes($graceMinutes),
                ], $this->stopCustomerSharing()))->save();
                $this->callSourceHook($locked, 'delivered');

                Rider::find($rider->id)?->refreshAvailabilityAfterJob();

                return $locked;
            });
        } catch (\Throwable $e) {
            $this->deletePhoto($path);
            throw $e;
        }

        if ($completed === null) {
            // ออเดอร์ปิดไปแล้ว: ปิดงานเป็นส่งไม่สำเร็จ (แจ้งไรเดอร์นำของคืนร้าน + แจ้งแอดมิน) แล้วบอกไรเดอร์ว่าปิดงานไม่ได้
            $this->deletePhoto($path);
            Log::warning('RiderJob: deliver refused, source order closed', ['job_id' => $job->id, 'rider_id' => $rider->id]);

            try {
                $this->failForCancelledSource($job, 'ออเดอร์ถูกยกเลิกหรือคืนเงินไปแล้วก่อนส่งสำเร็จ');
            } catch (RiderJobException $e) {
                // สถานะงานเปลี่ยนไปแล้ว (เช่น ถูกปิดจากทางอื่นพอดี) → ไม่ต้องปิดซ้ำ
                Log::warning('RiderJob: cannot fail job of closed source', ['job_id' => $job->id, 'code' => $e->errorCode]);
            }

            throw RiderJobException::sourceClosedForDelivery();
        }

        Log::info('RiderJob: delivered+completed', ['job_id' => $completed->id, 'rider_id' => $rider->id, 'cod' => $cod]);

        $this->settleQuietly($completed);
        $this->notifier->notifyParties($completed->partyUserIds(), $completed, 'completed');

        return $completed->fresh();
    }

    /**
     * ส่งไม่สำเร็จ (หลังรับของแล้ว) → failed + แจ้งแอดมินจัดการคืนของ
     *
     * @throws RiderJobException INVALID_REASON|INVALID_TRANSITION|NOT_YOUR_JOB
     */
    public function fail(RiderJob $job, Rider $rider, string $reasonCode, ?string $note, ?UploadedFile $photo = null): RiderJob
    {
        if (! in_array($reasonCode, RiderJob::RIDER_FAILURE_REASONS, true)) {
            throw RiderJobException::invalidReason();
        }

        $note = $note !== null ? trim($note) : null;
        if ($reasonCode === 'other' && ($note === null || $note === '')) {
            throw new RiderJobException(RiderJobException::INVALID_REASON, 'กรุณาระบุรายละเอียดที่ส่งไม่สำเร็จ', 422);
        }

        $job->refresh();
        if ($job->status === 'failed' && (int) $job->rider_id === (int) $rider->id) {
            return $job;
        }

        // ไรเดอร์รอบ 2: วางของแล้ว (รอปลดเงิน) หรือผู้ซื้อร้องเรียนแล้ว → ทีมงานเป็นคนตัดสิน ไรเดอร์แจ้งส่งไม่สำเร็จเองไม่ได้
        $this->assertRiderMayFail($job);

        $path = $this->storePhoto($photo, $job, 'failure_proof', false);

        try {
            [$fresh, $changed] = $this->markFailed($job, $rider, $reasonCode, $note, $path);
        } catch (\Throwable $e) {
            $this->deletePhoto($path);
            throw $e;
        }

        if ($changed) {
            $this->afterFailed($fresh, $rider);
        }

        return $fresh;
    }

    // =====================================================
    // ส่งมอบของ (ไรเดอร์รอบ 2 — เรียกจาก App\Services\Rider\HandoverService เท่านั้น)
    // =====================================================

    /**
     * ส่งมอบสำเร็จ: picked_up|delivering → delivered → completed (สแกนครบ/แอดมินปล่อย)
     *            หรือ awaiting_release → completed (ปลดเงินอัตโนมัติ/แอดมินปล่อย)
     *
     * ⚠️ ต้องเรียกภายใน DB::transaction ที่ล็อกแถวงาน ($locked) แล้วเท่านั้น
     * เรียก hook ออเดอร์ต้นทางทุกขั้นเหมือน deliver() → ออเดอร์เป็น delivered ใน transaction เดียวกัน
     * (เคลียร์เงินไรเดอร์ + แจ้งเตือน ทำหลัง commit โดยผู้เรียก)
     *
     * @param  bool  $adminOverride  แอดมินตัดสิน "ปล่อยเงิน" งานที่ถูกปิดเป็น failed ไปแล้ว (ของถึงผู้ซื้อจริง) → failed → completed
     * @return bool true = เปลี่ยนสถานะจริง / false = เสร็จไปแล้ว
     *
     * @throws RiderJobException INVALID_TRANSITION
     */
    public function completeHandoverLocked(RiderJob $locked, ?float $lat = null, ?float $lng = null, bool $adminOverride = false): bool
    {
        $from = (string) $locked->status;
        if ($from === 'completed') {
            return false;
        }

        // ไรเดอร์ยังถือของอยู่จริงเฉพาะตอนเริ่มจาก picked_up/delivering — งานรอปลดเงิน/งานที่ปิดไปแล้ว
        // ไรเดอร์ว่างไปนานแล้ว ห้ามแตะสถานะรับงาน (ไรเดอร์ที่ปิดรับงานอยู่ต้องไม่ถูกเปิดเป็น online เอง)
        $riderWasBusy = in_array($from, ['picked_up', 'delivering'], true);

        $graceMinutes = max(1, $this->config->intSetting('rider.tracking_grace_minutes'));

        if ($from === 'failed' && $adminOverride) {
            Log::warning('RiderJob: admin released a failed handover job', ['job_id' => $locked->id, 'rider_id' => $locked->rider_id]);
        } elseif (in_array($from, ['picked_up', 'delivering'], true)) {
            $validPoint = $lat !== null && $lng !== null && DeliveryFeeCalculator::isValidCoordinate($lat, $lng);

            // ขั้นที่ 1: delivered
            $locked->fill([
                'status' => 'delivered',
                'delivered_at' => now(),
                'delivered_latitude' => $validPoint ? $lat : null,
                'delivered_longitude' => $validPoint ? $lng : null,
                'cod_collected_at' => (float) $locked->cod_amount > 0 ? now() : null,
            ])->save();
            $this->callSourceHook($locked, $from);
            $from = 'delivered';
        } elseif (! in_array($from, ['delivered', RiderJob::STATUS_AWAITING_RELEASE], true)) {
            throw RiderJobException::invalidTransition($from, 'completed');
        }

        // ขั้นที่ 2: completed (ปิดลิงก์ติดตามหลังช่วงผ่อนผัน + หยุดแชร์ตำแหน่งลูกค้า)
        $locked->fill(array_merge([
            'status' => 'completed',
            'completed_at' => now(),
            'delivered_at' => $locked->delivered_at ?? now(),
            'tracking_expires_at' => now()->addMinutes($graceMinutes),
        ], $this->stopCustomerSharing()))->save();
        $this->callSourceHook($locked, $from);

        if ($riderWasBusy && $locked->rider_id) {
            Rider::find($locked->rider_id)?->refreshAvailabilityAfterJob();
        }

        Log::info('RiderJob: handover completed', ['job_id' => $locked->id, 'rider_id' => $locked->rider_id, 'from' => $from]);

        return true;
    }

    /**
     * ไรเดอร์วางของไว้ที่จุดส่งแล้ว (ถ่ายรูปครบ 2 รอบ) → awaiting_release — ไรเดอร์ว่างรับงานใหม่ได้ทันที
     *
     * ⚠️ ต้องเรียกภายใน DB::transaction ที่ล็อกแถวงานแล้วเท่านั้น
     * ลิงก์ติดตามของผู้ซื้อใช้ได้ถึง $trackingUntil (เวลาปลดเงินอัตโนมัติ + ช่วงผ่อนผัน)
     *
     * @param  bool  $callSource  false = ไม่บันทึกประวัติ "วางของแล้ว" ที่ออเดอร์ (ใช้ตอนผู้ซื้อร้องเรียนระหว่างส่ง → ปล่อยไรเดอร์ไปรับงานอื่น)
     *
     * @throws RiderJobException INVALID_TRANSITION
     */
    public function markAwaitingReleaseLocked(RiderJob $locked, \DateTimeInterface $trackingUntil, bool $callSource = true): bool
    {
        $from = (string) $locked->status;
        if ($from === RiderJob::STATUS_AWAITING_RELEASE) {
            return false;
        }

        if (! RiderJob::canTransition($from, RiderJob::STATUS_AWAITING_RELEASE)) {
            throw RiderJobException::invalidTransition($from, RiderJob::STATUS_AWAITING_RELEASE);
        }

        $locked->fill(array_merge([
            'status' => RiderJob::STATUS_AWAITING_RELEASE,
            'delivered_at' => now(),
            'tracking_expires_at' => $trackingUntil,
        ], $this->stopCustomerSharing()))->save();

        if ($callSource) {
            $this->callSourceHook($locked, $from);
        }

        if ($locked->rider_id) {
            Rider::find($locked->rider_id)?->refreshAvailabilityAfterJob();
        }

        Log::info('RiderJob: awaiting release', ['job_id' => $locked->id, 'rider_id' => $locked->rider_id]);

        return true;
    }

    /**
     * เคลียร์เงินไรเดอร์หลังส่งมอบสำเร็จ (ไม่ throw — ล้มเหลว sweep ลองใหม่)
     */
    /**
     * @param  bool  $notifyRider  false = ผู้เรียกแจ้งไรเดอร์เรื่องเงินเข้าเอง (ไม่ให้ push ซ้ำ)
     * @return bool true = รอบนี้เครดิตเงินเข้าวอลเลตไรเดอร์
     */
    public function settleEarnings(RiderJob $job, bool $notifyRider = true): bool
    {
        return $this->settleQuietly($job, $notifyRider);
    }

    /**
     * สร้างแถวส่งมอบเมื่อไรเดอร์รับของ (ไม่ให้ล้มขั้นตอนหลัก — หน้าส่งมอบสร้างให้อีกทีตอนเปิดครั้งแรก)
     */
    private function ensureHandoverQuietly(RiderJob $job): void
    {
        if (! $job->handover_required) {
            return;
        }

        try {
            app(\App\Services\Rider\HandoverService::class)->ensureFor($job);
        } catch (\Throwable $e) {
            Log::warning('RiderJob: ensure handover failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }
    }

    // =====================================================
    // ยกเลิก / แอดมิน
    // =====================================================

    /**
     * ยกเลิกงาน (ก่อนรับของเท่านั้น — หลังรับของต้องใช้ fail/adminFail)
     *
     * @param  string  $by  admin|seller|buyer|customer|rider|system
     * @param  bool  $notifySource  false เมื่อออเดอร์ต้นทางเป็นคนสั่งยกเลิกเอง (กันวนกลับ)
     *
     * @throws RiderJobException INVALID_TRANSITION
     */
    public function cancel(RiderJob $job, string $by, string $reason, bool $notifySource = true): RiderJob
    {
        $by = $this->normalizeCancelledBy($by);
        $reason = trim($reason) !== '' ? mb_substr(trim($reason), 0, 1000) : 'ยกเลิกงาน';
        $previousRiderId = $job->rider_id;
        $graceMinutes = max(1, $this->config->intSetting('rider.tracking_grace_minutes'));

        [$fresh, $changed] = $this->transition(
            $job,
            'cancelled',
            null,
            function (RiderJob $locked) use ($by, $reason, $graceMinutes, &$previousRiderId) {
                $previousRiderId = $locked->rider_id;

                $locked->fill(array_merge([
                    'cancelled_by' => $by,
                    'cancellation_reason' => $reason,
                    'cancelled_at' => now(),
                    'current_offer_rider_id' => null,
                    'offer_expires_at' => null,
                    'tracking_expires_at' => now()->addMinutes($graceMinutes),
                ], $this->stopCustomerSharing()));

                if ($by === 'rider' && $locked->rider_id) {
                    Rider::whereKey($locked->rider_id)->increment('cancelled_jobs');
                }

                // กติกาตัดเวลา (2026-10-13): งานถูกยกเลิกก่อนรับของ → ปิดแถวส่งมอบที่ค้างอยู่ (เช่น ไรเดอร์คนก่อนรับงานแล้วคืน
                // หรือผู้ซื้อเปิดหน้าส่งมอบไว้) ไม่ให้ผู้ซื้อเห็น QR ของงานที่ตายแล้ว · ยังไม่มีเงินเคลื่อน (ไรเดอร์ยังไม่ได้รับของ)
                DeliveryHandover::where('rider_job_id', $locked->id)
                    ->whereNotIn('status', DeliveryHandover::FINAL_STATUSES)
                    ->update([
                        'status' => DeliveryHandover::STATUS_REFUNDED,
                        'resolution' => 'cancelled',
                        'resolution_note' => mb_substr('ระบบปิดเรื่อง: งานถูกยกเลิกก่อนรับของ — '.$reason, 0, 1000),
                        'resolved_at' => now(),
                        'updated_at' => now(),
                    ]);
            },
            null,
            $notifySource,
            afterSave: function (RiderJob $locked) {
                if ($locked->rider_id) {
                    Rider::find($locked->rider_id)?->refreshAvailabilityAfterJob();
                }
            },
        );

        if (! $changed) {
            return $fresh;
        }

        Log::info('RiderJob: cancelled', ['job_id' => $fresh->id, 'by' => $by]);

        if ($previousRiderId) {
            $this->notifier->notifyRider(
                Rider::find($previousRiderId),
                $fresh,
                'งานถูกยกเลิก',
                "งาน #{$fresh->job_number} ถูกยกเลิกแล้ว ไม่ต้องไปรับของ",
                'cancelled'
            );
        }

        if ($notifySource) {
            $this->notifier->notifyParties($fresh->partyUserIds(), $fresh, 'cancelled');
        }

        return $fresh;
    }

    /**
     * แอดมินปิดงานที่รับของไปแล้วเป็น "ส่งไม่สำเร็จ" (เช่น ไรเดอร์หายไปพร้อมของ)
     *
     * @param  bool  $notify  false = ผู้เรียกแจ้งทุกฝ่ายเอง (เช่น แอดมินตัดสินคืนเงินการส่งมอบ — ข้อความ "ส่งไม่สำเร็จ" ไม่ตรงเหตุการณ์)
     */
    public function adminFail(RiderJob $job, User $admin, string $reason, bool $notify = true): RiderJob
    {
        [$fresh, $changed] = $this->markFailed($job, null, 'admin_intervention', mb_substr(trim($reason), 0, 1000)." (แอดมิน #{$admin->id})", null);

        if ($changed && $notify) {
            $this->afterFailed($fresh, $fresh->rider);
        }

        return $fresh;
    }

    /**
     * ออเดอร์ถูกยกเลิกหลังไรเดอร์รับของแล้ว → failed (order_cancelled) + ให้ไรเดอร์นำของคืนร้าน
     *
     * ไม่เรียก hook กลับไปที่ออเดอร์ (ออเดอร์เป็นคนสั่งยกเลิกเอง)
     */
    public function failForCancelledSource(RiderJob $job, string $reason): RiderJob
    {
        [$fresh, $changed] = $this->markFailed($job, null, 'order_cancelled', mb_substr(trim($reason), 0, 1000), null, false);

        if ($changed) {
            $rider = $fresh->rider;

            $this->notifier->notifyRider(
                $rider,
                $fresh,
                'ออเดอร์ถูกยกเลิก กรุณานำของคืนร้าน',
                "ออเดอร์ของงาน #{$fresh->job_number} ถูกยกเลิกระหว่างจัดส่ง กรุณานำสินค้าคืนร้านค้า "
                    .(RiderEarningService::failedHalfFeeNotice($fresh) ?? 'ทีมงานจะติดต่อเรื่องค่าวิ่ง'),
                'order_cancelled'
            );

            $this->notifier->notifyAdmins(
                'ออเดอร์ถูกยกเลิกระหว่างไรเดอร์ถือของ',
                "งาน #{$fresh->job_number}: {$reason} — ประสานไรเดอร์นำของคืนร้าน",
                ['job_id' => (int) $fresh->id, 'rider_id' => $rider?->id]
            );
        }

        return $fresh;
    }

    /**
     * รอบแก้ 2 (B5): ปิดงานเป็น failed (order_cancelled) แบบเงียบ — ออเดอร์ถูกยกเลิก/คืนเงินไปแล้วขณะเงินยังพักรอส่งมอบ
     *
     * ไม่เรียก hook กลับออเดอร์ ไม่แจ้งเตือน (HandoverService แจ้งไรเดอร์/แอดมินเองด้วยข้อความที่ตรงว่าของอยู่กับใคร)
     * เรียกได้ทั้งใน/นอก transaction (ล็อกแถวงานซ้ำในธุรกรรมเดียวกันได้)
     */
    public function failQuietlyForClosedSource(RiderJob $job, string $reason): RiderJob
    {
        [$fresh] = $this->markFailed($job, null, 'order_cancelled', mb_substr(trim($reason), 0, 1000), null, false);

        return $fresh;
    }

    /**
     * แอดมินมอบหมายงานให้ไรเดอร์คนใหม่ (คงสถานะเดิม — pending จะกลายเป็น accepted)
     *
     * @throws RiderJobException NOT_ELIGIBLE|HAS_ACTIVE_JOB|SELF_ORDER|INSUFFICIENT_COD_CREDIT|INVALID_TRANSITION
     */
    public function adminReassign(RiderJob $job, Rider $newRider, User $admin): RiderJob
    {
        $job->refresh();
        $newRider->refresh();

        if ($job->isTerminal() || in_array($job->status, ['delivered', RiderJob::STATUS_AWAITING_RELEASE], true)) {
            throw RiderJobException::invalidTransition((string) $job->status, (string) $job->status);
        }

        if ((int) $job->rider_id === (int) $newRider->id) {
            return $job;
        }

        if ($reason = $newRider->onlineBlockReason()) {
            // ข้อความสำหรับแอดมิน (ไม่ใช่ข้อความชวนไรเดอร์ยืนยันตัวตน)
            throw RiderJobException::notEligible(
                $reason['code'] === RiderJobException::KYC_REQUIRED ? 'ไรเดอร์คนนี้ยังไม่ได้ยืนยันตัวตน (KYC) จึงมอบหมายงานไม่ได้' : $reason['message'],
                $reason['code']
            );
        }

        if (in_array((int) $newRider->user_id, $job->partyUserIds(), true)) {
            throw RiderJobException::selfOrder();
        }

        $oldRiderId = null;

        $fresh = DB::transaction(function () use ($job, $newRider, $admin, &$oldRiderId) {
            $job->lockSourceForUpdate(); // ออเดอร์ก่อนงาน (callSourceHook ด้านล่างแตะออเดอร์) กัน deadlock กับการยกเลิก
            $locked = $this->lockJob($job);

            if ($locked->isTerminal() || in_array($locked->status, ['delivered', RiderJob::STATUS_AWAITING_RELEASE], true)) {
                throw RiderJobException::invalidTransition((string) $locked->status, (string) $locked->status);
            }

            /** @var Rider $lockedRider */
            $lockedRider = Rider::whereKey($newRider->id)->lockForUpdate()->firstOrFail();

            $activeId = RiderJob::where('rider_id', $lockedRider->id)
                ->whereIn('status', RiderJob::ACTIVE_STATUSES)
                ->where('id', '!=', $locked->id)
                ->value('id');
            if ($activeId) {
                throw RiderJobException::hasActiveJob((int) $activeId);
            }

            $this->assertCodCredit($locked, $lockedRider);

            $from = (string) $locked->status;
            $oldRiderId = $locked->rider_id;

            $attempts = $locked->dispatch_attempts ?? [];
            $attempts[] = [
                'rider_id' => (int) $lockedRider->id,
                'status' => 'admin_assigned',
                'by_admin_id' => (int) $admin->id,
                'replaced_rider_id' => $oldRiderId ? (int) $oldRiderId : null,
                'at' => now()->toIso8601String(),
            ];

            // เปลี่ยนไรเดอร์ = ลูกค้ายังไม่ได้ยินยอมแชร์ตำแหน่งกับไรเดอร์คนใหม่ → หยุดแชร์ (ลูกค้าต้องเปิดใหม่เอง เหมือนตอนไรเดอร์คืนงาน)
            $locked->fill(array_merge([
                // (2026-10-13) แอดมินมอบหมายต้องไม่ปลดการสแกนส่งมอบ (เดิมตั้ง false ก่อนรับของ = ช่องให้ส่งของแบบเดิมได้)
                // ไรเดอร์คนใหม่ทำงานได้ผ่านแอปเท่านั้นอยู่แล้ว → งานที่รับไปแล้วคงค่าเดิม
                // งานที่ยังรอไรเดอร์ (pending → accepted ตรงนี้) ยังไม่เคยตัดสิน → ตัดสินแบบเดียวกับตอนไรเดอร์กดรับเอง
                'handover_required' => $from === 'pending'
                    ? ((bool) $locked->handover_required || $locked->handoverRequiredOnAccept())
                    : (bool) $locked->handover_required,
                'rider_id' => $lockedRider->id,
                'status' => $from === 'pending' ? 'accepted' : $from,
                // ก่อนรับของ: เริ่มนับเวลารับงานใหม่ให้ไรเดอร์คนใหม่ — เดิมคงเวลาของคนเก่าไว้
                // ตัวตรวจ GPS ขาดหาย (เทียบ accepted_at กับเวลาที่กำหนด) จึงดึงงานคืน + นับยกเลิกให้คนใหม่ทันทีที่เพิ่งได้งาน
                // หลังรับของแล้ว: คงเวลาเดิมไว้ (ตัวตรวจ GPS ใช้ picked_up_at แทน)
                'accepted_at' => in_array($from, ['pending', 'accepted', 'picking_up'], true) ? now() : ($locked->accepted_at ?? now()),
                'current_offer_rider_id' => null,
                'offer_expires_at' => null,
                'dispatch_attempts' => $attempts,
                'tracking_token' => $locked->tracking_token ?: Str::random(48),
                'tracking_expires_at' => now()->addHours(max(1, $this->config->intSetting('rider.tracking_expiry_hours'))),
                'gps_active' => true,
                'gps_lost_at' => null,
                'gps_warning_count' => 0,
            ], $this->stopCustomerSharing()))->save();

            $lockedRider->forceFill(['availability' => 'busy'])->save();
            $lockedRider->increment('total_jobs');

            if ($oldRiderId) {
                Rider::find($oldRiderId)?->refreshAvailabilityAfterJob();
            }

            $this->callSourceHook($locked, $from);

            return $locked;
        });

        Log::info('RiderJob: admin reassigned', [
            'job_id' => $fresh->id,
            'from_rider' => $oldRiderId,
            'to_rider' => $newRider->id,
            'admin_id' => $admin->id,
        ]);

        if ($oldRiderId) {
            $this->notifier->notifyRider(
                Rider::find($oldRiderId),
                $fresh,
                'งานถูกย้ายให้ไรเดอร์คนอื่น',
                "ทีมงานย้ายงาน #{$fresh->job_number} ให้ไรเดอร์คนอื่นแล้ว",
                'reassigned_away'
            );
        }

        $this->notifier->notifyRider(
            $newRider,
            $fresh,
            'ได้รับมอบหมายงานใหม่',
            "ทีมงานมอบหมายงาน #{$fresh->job_number} ให้คุณ เปิดแอปเพื่อดูรายละเอียด",
            'assigned'
        );

        $this->notifier->notifyParties($fresh->partyUserIds(), $fresh, 'reassigned');

        return $fresh;
    }

    /**
     * จัดการงานค้างหลังระงับไรเดอร์
     *
     * - ยังไม่รับของ (accepted/picking_up) → คืนเข้าคิวให้ไรเดอร์คนอื่น
     * - รับของแล้ว → แจ้งแอดมินให้มอบหมายใหม่ (ของอยู่กับไรเดอร์ ย้ายเองไม่ได้)
     */
    public function handleRiderSuspended(Rider $rider): ?RiderJob
    {
        $job = $rider->activeJob();
        if (! $job) {
            $rider->refreshAvailabilityAfterJob();

            return null;
        }

        if (in_array($job->status, ['accepted', 'picking_up'], true)) {
            [$fresh, $changed] = $this->transition(
                $job,
                'pending',
                $rider,
                function (RiderJob $locked) use ($rider) {
                    $attempts = $locked->dispatch_attempts ?? [];
                    $attempts[] = [
                        'rider_id' => (int) $rider->id,
                        'status' => 'released',
                        'reason' => 'ไรเดอร์ถูกระงับ',
                        'at' => now()->toIso8601String(),
                    ];
                    // ไม่มีไรเดอร์แล้ว → หยุดแชร์ตำแหน่งลูกค้า (ไรเดอร์คนถัดไปจะเห็นเมื่อลูกค้ายินยอมใหม่เท่านั้น)
                    $locked->fill(array_merge([
                        'rider_id' => null,
                        'accepted_at' => null,
                        'dispatch_attempts' => $attempts,
                        'gps_active' => true,
                        'gps_lost_at' => null,
                        'gps_warning_count' => 0,
                    ], $this->stopCustomerSharing()));
                },
                afterSave: fn () => Rider::find($rider->id)?->refreshAvailabilityAfterJob(),
            );

            if ($changed) {
                $this->afterBackToQueue($fresh, 'released');
            }

            return $fresh;
        }

        $this->notifier->notifyAdmins(
            'ไรเดอร์ที่ถูกระงับยังถือของอยู่',
            "งาน #{$job->job_number} สถานะ {$job->status_text} — กรุณามอบหมายไรเดอร์ใหม่หรือปิดงาน",
            ['job_id' => (int) $job->id, 'rider_id' => (int) $rider->id]
        );

        return $job;
    }

    /**
     * ปุ่มที่ไรเดอร์คนนี้กดได้ตอนนี้
     *
     * @return array<int, string>
     */
    public function allowedActions(RiderJob $job, ?Rider $rider): array
    {
        return $job->allowedActionsFor($rider);
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * เปลี่ยนสถานะแบบมาตรฐาน
     *
     * @param  callable(RiderJob, string): void|null  $mutate  แก้ฟิลด์เพิ่มก่อน save
     * @param  callable(RiderJob): bool|null  $alreadyDone  true = ทำไปแล้ว ไม่ต้องทำซ้ำ
     * @param  callable(RiderJob): void|null  $afterSave  ทำต่อหลัง save (ใน transaction)
     * @return array{0: RiderJob, 1: bool} [งานล่าสุด, เปลี่ยนจริงหรือไม่]
     */
    private function transition(
        RiderJob $job,
        string $to,
        ?Rider $actor,
        ?callable $mutate = null,
        ?callable $alreadyDone = null,
        bool $notifySource = true,
        ?callable $afterSave = null,
    ): array {
        return DB::transaction(function () use ($job, $to, $actor, $mutate, $alreadyDone, $notifySource, $afterSave) {
            // hook ของออเดอร์จะล็อกออเดอร์ต่อ → ล็อกออเดอร์ก่อนงาน (ลำดับเดียวกับยกเลิกออเดอร์/กดรับงาน) กัน deadlock
            if ($notifySource) {
                $job->lockSourceForUpdate();
            }
            $locked = $this->lockJob($job);

            if ($alreadyDone && $alreadyDone($locked)) {
                return [$locked, false];
            }

            if ($actor && (int) $locked->rider_id !== (int) $actor->id) {
                throw RiderJobException::notYourJob();
            }

            $from = (string) $locked->status;
            if ($from === $to) {
                return [$locked, false];
            }

            if (! RiderJob::canTransition($from, $to)) {
                throw RiderJobException::invalidTransition($from, $to);
            }

            $locked->status = $to;

            // กติกาตัดเวลา (2026-10-13): งานกลับเข้าคิว (ไรเดอร์คืนงาน / GPS หาย / ถูกระงับ) = เริ่มรอบหาไรเดอร์ใหม่
            // → จับเวลาใหม่ (ส่งแอดมิน / ผู้ซื้อยกเลิกได้ / ระบบยกเลิก) และกระจายงานแบบปกติอีกครั้ง
            //   (คืนงานบ่อยเกิน rider.max_release_count → afterBackToQueue ตั้ง manual_needed + แจ้งแอดมินเอง)
            if ($to === 'pending') {
                $locked->search_started_at = now();

                if ($locked->dispatch_type === 'manual_needed') {
                    $locked->dispatch_type = $this->config->dispatchMode();
                }
            }

            if ($mutate) {
                $mutate($locked, $from);
            }
            $locked->save();

            if ($afterSave) {
                $afterSave($locked);
            }

            if ($notifySource) {
                $this->callSourceHook($locked, $from);
            }

            return [$locked, true];
        });
    }

    /**
     * ล็อกแถวงาน (ต้องอยู่ใน transaction)
     */
    private function lockJob(RiderJob $job): RiderJob
    {
        /** @var RiderJob|null $locked */
        $locked = RiderJob::whereKey($job->id)->lockForUpdate()->first();

        if (! $locked) {
            throw RiderJobException::jobNotFound();
        }

        return $locked;
    }

    /**
     * เปลี่ยนเป็น failed (ใช้ร่วมกันระหว่างไรเดอร์/แอดมิน/ออเดอร์ถูกยกเลิก)
     *
     * @return array{0: RiderJob, 1: bool}
     */
    private function markFailed(RiderJob $job, ?Rider $actor, string $reasonCode, ?string $note, ?string $photoPath, bool $notifySource = true): array
    {
        $graceMinutes = max(1, $this->config->intSetting('rider.tracking_grace_minutes'));
        $fromStatus = null;

        return $this->transition(
            $job,
            'failed',
            $actor,
            function (RiderJob $locked, string $from) use ($actor, $reasonCode, $note, $photoPath, $graceMinutes, &$fromStatus) {
                // ไรเดอร์แจ้งเอง: ตรวจซ้ำหลังล็อกแถวงาน (ผู้ซื้ออาจร้องเรียน/ไรเดอร์อาจวางของพอดี)
                if ($actor !== null) {
                    $this->assertRiderMayFail($locked, $from);
                }

                $fromStatus = $from;
                $locked->fill(array_merge([
                    'failed_at' => now(),
                    'failure_reason' => $reasonCode,
                    'failure_note' => $note !== null ? mb_substr($note, 0, 1000) : null,
                    'failure_proof_image' => $photoPath,
                    'tracking_expires_at' => now()->addMinutes($graceMinutes),
                ], $this->stopCustomerSharing()));

                // 🛡️ (2026-12-22) อ้างว่าเป็นเพราะลูกค้า → เทียบกับ GPS ตอนนี้เลย (พิกัดและรูปจุดส่งถูกลบ/ล้างทีหลังได้)
                $locked->failure_gps_far = $actor !== null && $locked->failedByCustomer()
                    ? app(RiderEarningService::class)->customerFaultContradictedByGps($locked)
                    : null;

                // 🛡️ (2026-12-27) ตรวจหลักฐานทันที → จ่ายได้เมื่อหลักฐานครบหรือแอดมินอนุมัติเท่านั้น
                app(\App\Services\Rider\FailureReviewService::class)->assess($locked, $actor !== null);
            },
            null,
            $notifySource,
            afterSave: function (RiderJob $locked) use (&$fromStatus) {
                // ไรเดอร์รอบ 2: งานรอปลดเงิน (awaiting_release) ไรเดอร์ว่างไปแล้ว — ห้ามเปิดรับงานให้ไรเดอร์ที่ปิดรับงานอยู่
                if ($locked->rider_id && $fromStatus !== null && RiderJob::isActiveStatus($fromStatus)) {
                    Rider::find($locked->rider_id)?->refreshAvailabilityAfterJob();
                }
            },
        );
    }

    /**
     * ไรเดอร์รอบ 2: ไรเดอร์แจ้ง "ส่งไม่สำเร็จ" ได้เฉพาะงานที่ยังถือของอยู่และยังไม่มีเรื่องร้องเรียน
     *
     * - awaiting_release: วางของ (รูปครบ 2 รอบ) ไปแล้ว รอปลดเงิน — ปิดได้ทางแอดมิน/ยกเลิกเท่านั้น
     * - การส่งมอบถูกร้องเรียน: ทีมงานตัดสิน (ปล่อยเงิน/คืนเงิน)
     *
     * @param  string|null  $fromStatus  สถานะงานก่อนเปลี่ยน (เรียกจากใน transaction หลัง transition ตั้ง status ใหม่แล้ว)
     *
     * @throws RiderJobException INVALID_TRANSITION
     */
    private function assertRiderMayFail(RiderJob $job, ?string $fromStatus = null): void
    {
        $status = $fromStatus ?? (string) $job->status;

        if ($status === RiderJob::STATUS_AWAITING_RELEASE) {
            throw new RiderJobException(
                RiderJobException::INVALID_TRANSITION,
                'งานนี้วางของไว้ที่จุดส่งแล้ว รอระบบปลดเงิน แจ้งส่งไม่สำเร็จไม่ได้ หากมีปัญหากรุณาติดต่อทีมงาน',
                409,
                ['from' => $status, 'to' => 'failed']
            );
        }

        if (! $job->handover_required) {
            return;
        }

        // อ่านจากตารางตรงๆ (ไม่ใช้ relation ที่อาจโหลดค้างไว้) — การร้องเรียน/การยืนยันของผู้ซื้อเขียนภายใต้ล็อกแถวงานเดียวกัน
        $handover = DeliveryHandover::where('rider_job_id', $job->id)->first(['id', 'status', 'buyer_confirmed_at']);

        if ($handover?->status === DeliveryHandover::STATUS_DISPUTED) {
            throw new RiderJobException(
                RiderJobException::INVALID_TRANSITION,
                'ผู้รับแจ้งร้องเรียนการส่งมอบงานนี้แล้ว ทีมงานกำลังตรวจสอบ แจ้งส่งไม่สำเร็จไม่ได้',
                409,
                ['from' => $status, 'to' => 'failed']
            );
        }

        // รอบแก้ 2 (B3): ผู้ซื้อสแกนยืนยันรับของแล้ว = ของถึงมือผู้ซื้อ → แจ้งส่งไม่สำเร็จไม่ได้
        // (เดิมออเดอร์ย้อนเป็นกำลังเตรียม ร้านเรียกไรเดอร์ใหม่ได้ ทั้งที่ผู้ซื้อได้ของแล้ว)
        // ไรเดอร์ปิดงานได้ด้วยการสแกน QR/กรอกรหัสของผู้ซื้อ หรือรอระบบปลดเงินอัตโนมัติ
        if ($handover && $handover->buyer_confirmed_at !== null && ! $handover->isFinal()) {
            throw new RiderJobException(
                RiderJobException::INVALID_TRANSITION,
                'ผู้รับยืนยันรับของแล้ว แจ้งส่งไม่สำเร็จไม่ได้ กรุณาสแกน QR หรือกรอกรหัสของผู้รับเพื่อปิดงาน ถ้าทำไม่ได้ ระบบจะปิดงานและโอนรายได้ให้อัตโนมัติ',
                409,
                ['from' => $status, 'to' => 'failed']
            );
        }
    }

    /**
     * แจ้งทุกฝ่ายหลังงานล้มเหลว
     */
    private function afterFailed(RiderJob $job, ?Rider $rider): void
    {
        Log::warning('RiderJob: failed', ['job_id' => $job->id, 'reason' => $job->failure_reason]);

        $this->notifier->notifyParties($job->partyUserIds(), $job, 'failed');

        $this->notifier->notifyAdmins(
            $job->failure_review_status === \App\Services\Rider\FailureReviewService::PENDING
                ? 'งานส่งไม่สำเร็จ รอตัดสินค่าวิ่ง + ประสานคืนของ'
                : 'งานส่งไม่สำเร็จ ต้องประสานคืนของ',
            "งาน #{$job->job_number}: ".(RiderJob::FAILURE_REASONS[$job->failure_reason] ?? $job->failure_reason)
                .($job->failure_note ? " — {$job->failure_note}" : '')
                .($rider ? " (ไรเดอร์ {$rider->full_name})" : ''),
            ['job_id' => (int) $job->id, 'rider_id' => $rider?->id],
            route('admin.rider-jobs.show', $job),
        );
    }

    /**
     * หลังงานกลับเข้าคิว (คืนงาน/ไรเดอร์ถูกระงับ): กระจายใหม่ หรือส่งให้แอดมินถ้าคืนบ่อยเกิน
     */
    private function afterBackToQueue(RiderJob $job, string $event): void
    {
        $this->notifier->notifyParties($job->partyUserIds(), $job, $event);

        $maxReleases = max(1, $this->config->intSetting('rider.max_release_count'));

        if ((int) $job->release_count >= $maxReleases) {
            RiderJob::whereKey($job->id)->where('status', 'pending')->update(['dispatch_type' => 'manual_needed']);

            $this->notifier->notifyAdmins(
                'งานถูกคืนหลายครั้ง ต้องจัดไรเดอร์เอง',
                "งาน #{$job->job_number} ถูกคืน {$job->release_count} ครั้ง กรุณามอบหมายไรเดอร์",
                ['job_id' => (int) $job->id]
            );

            return;
        }

        try {
            app(RiderDispatchService::class)->dispatch($job->fresh(), true);
        } catch (\Throwable $e) {
            Log::error('RiderJob: re-dispatch failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * เรียก hook ของออเดอร์ต้นทาง (อยู่ใน transaction เดียวกับการเปลี่ยนสถานะ)
     */
    private function callSourceHook(RiderJob $job, string $from): void
    {
        $source = $job->deliverableSource();

        if ($source) {
            $source->onRiderJobStatusChanged($job, $from);
        }
    }

    /**
     * ตรวจสิทธิ์รับงานของไรเดอร์ (แปลงเป็น exception ที่ตรงรหัส)
     */
    private function assertRiderCanAccept(Rider $rider): void
    {
        $reason = $rider->acceptBlockReason();
        if ($reason === null) {
            return;
        }

        if ($reason['code'] === 'HAS_ACTIVE_JOB') {
            throw RiderJobException::hasActiveJob($rider->activeJob()?->id);
        }

        throw RiderJobException::fromBlockReason($reason, $rider);
    }

    /**
     * ไรเดอร์ต้องอยู่ในรัศมีกระจายงาน (+2 กม. เผื่อ GPS คลาดเคลื่อน)
     */
    private function assertWithinPickupRadius(RiderJob $job, Rider $rider): void
    {
        if ($rider->last_latitude === null || $rider->last_longitude === null
            || $job->pickup_latitude === null || $job->pickup_longitude === null) {
            return;
        }

        // รัศมีของงาน = รัศมีกระจายรอบล่าสุด (sweep ขยายได้ถึง rider.max_offer_radius_km) แต่ไม่ต่ำกว่าค่าตั้งต้น
        $radius = max(
            (float) ($job->dispatch_radius_km ?? 0),
            $this->config->floatSetting('rider.offer_radius_km')
        );

        $distance = DeliveryFeeCalculator::haversineKm(
            (float) $rider->last_latitude,
            (float) $rider->last_longitude,
            (float) $job->pickup_latitude,
            (float) $job->pickup_longitude
        );

        if ($distance > $radius + 2.0) {
            throw RiderJobException::notEligible(
                'คุณอยู่ห่างจุดรับของ '.number_format($distance, 1).' กม. ไกลเกินกว่าจะรับงานนี้',
                'TOO_FAR'
            );
        }
    }

    /**
     * งาน COD: ตรวจวงเงินด้วยกติกาชุดเดียว RiderJob::codCreditProblem() (ใช้ร่วมกับการเสนองาน/รายการงาน)
     *
     * - ต้องไม่มีงาน COD เก่าที่ส่งแล้วแต่ยังนำส่งเงินไม่ได้ (cod_settled_at ว่าง)
     * - วอลเลต ≥ cod_amount − rider_earnings − โบนัสร้าน (ตรงกับสูตรตอนเคลียร์เงินจริง)
     * ตรงนี้อ่านยอดวอลเลตแบบล็อกแถว กันไรเดอร์ถอนเงินระหว่างเช็ค (เรียกภายใน DB::transaction เสมอ)
     */
    private function assertCodCredit(RiderJob $job, Rider $rider): void
    {
        if (round((float) $job->cod_amount, 2) <= 0) {
            return;
        }

        $hasUnsettled = RiderJob::riderHasUnsettledCod((int) $rider->id);

        // ล็อกแถววอลเลตเฉพาะเมื่อต้องใช้ยอด (งาน COD ที่ต้องนำส่งเงินคืนระบบ)
        $available = ! $hasUnsettled && $job->codCreditRequired() > 0
            ? round((float) (Wallet::rider()->where('user_id', $rider->user_id)->lockForUpdate()->value('balance') ?? 0), 2)
            : 0.0;

        if ($problem = $job->codCreditProblem($available, $hasUnsettled)) {
            throw $problem;
        }
    }

    /**
     * ออเดอร์ต้นทางถูกยกเลิก/คืนเงินแล้วหรือไม่ (อ่านแบบล็อกแถวออเดอร์ — เรียกภายใน DB::transaction)
     *
     * accept() เรียกเมธอดนี้เป็นล็อกแรกของ transaction (ก่อนล็อกไรเดอร์/วอลเลต/อัปเดตงาน)
     * → ลำดับ ออเดอร์ → ไรเดอร์ → งาน ตรงกับทางยกเลิกออเดอร์ (ล็อกออเดอร์ → cancelJobsForSource ล็อกงาน → เขียนแถวไรเดอร์)
     * → ยกเลิกที่ commit ก่อน = รับงานไม่ได้ · รับงานก่อน = ทางยกเลิกเห็นงาน accepted แล้วยกเลิกตามปกติ
     * (ห้ามย้ายไปเรียกหลังล็อกไรเดอร์ — ล็อกไขว้กับทางยกเลิกออเดอร์ = deadlock)
     *
     * ออเดอร์กำหนด hook เสริม riderSourceClosed(): bool ได้ · ไม่มี hook → ดู status/order_status = cancelled|refunded
     * หรือ payment_status = refunded · หาแถวออเดอร์ไม่เจอ (ถูกลบ) = ปิดแล้ว
     */
    private function sourceClosedLocked(RiderJob $job): bool
    {
        $source = $job->deliverableSource();
        if (! $source instanceof \Illuminate\Database\Eloquent\Model) {
            return false; // งานที่ไม่มีออเดอร์ต้นทาง (เช่น แอดมินสร้างเอง)
        }

        $locked = $source->newQuery()->whereKey($source->getKey())->lockForUpdate()->first();
        if (! $locked) {
            return true;
        }

        if (method_exists($locked, 'riderSourceClosed')) {
            return (bool) $locked->riderSourceClosed();
        }

        foreach (['status', 'order_status'] as $column) {
            if (in_array($locked->getAttribute($column), ['cancelled', 'refunded'], true)) {
                return true;
            }
        }

        return $locked->getAttribute('payment_status') === 'refunded';
    }

    /**
     * เคลียร์เงินแบบไม่ให้ล้มคำขอ (ล้มเหลว → sweep ลองใหม่)
     */
    private function settleQuietly(RiderJob $job, bool $notifyRider = true): bool
    {
        try {
            return $this->earnings->settle($job, $notifyRider);
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::error('RiderJob: settle failed (will retry in sweep)', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * ฟิลด์ที่ต้องล้างเมื่องานจบ (หยุดแชร์ตำแหน่งลูกค้าอัตโนมัติ)
     *
     * @return array<string, mixed>
     */
    private function stopCustomerSharing(): array
    {
        return [
            'customer_share_location' => false,
            'customer_last_latitude' => null,
            'customer_last_longitude' => null,
            'customer_location_at' => null,
        ];
    }

    /**
     * เก็บรูปยืนยัน (public disk, ชื่อไฟล์สุ่มยาว)
     */
    private function storePhoto(?UploadedFile $photo, RiderJob $job, string $kind, bool $required): ?string
    {
        if (! $photo) {
            if ($required) {
                throw RiderJobException::photoRequired();
            }

            return null;
        }

        $mime = (string) $photo->getMimeType();
        if (! $photo->isValid() || ! str_starts_with($mime, 'image/')) {
            throw new RiderJobException(RiderJobException::PHOTO_REQUIRED, 'ไฟล์รูปไม่ถูกต้อง กรุณาถ่ายรูปใหม่', 422);
        }

        $path = $photo->store("rider_jobs/{$job->id}/{$kind}", 'public');

        if (! $path) {
            Log::error('RiderJob: cannot store photo', ['job_id' => $job->id, 'kind' => $kind]);
            throw new RiderJobException(RiderJobException::PHOTO_REQUIRED, 'บันทึกรูปไม่สำเร็จ กรุณาลองใหม่', 422);
        }

        return $path;
    }

    private function deletePhoto(?string $path): void
    {
        if ($path) {
            try {
                Storage::disk('public')->delete($path);
            } catch (\Throwable) {
                // ลบไม่ได้ก็ไม่เป็นไร (ไฟล์กำพร้า ไม่กระทบข้อมูล)
            }
        }
    }

    /**
     * ค่าที่ใส่คอลัมน์ cancelled_by ได้
     */
    private function normalizeCancelledBy(string $by): string
    {
        $by = strtolower(trim($by));

        return in_array($by, ['rider', 'customer', 'system', 'admin', 'seller', 'buyer'], true) ? $by : 'system';
    }
}
