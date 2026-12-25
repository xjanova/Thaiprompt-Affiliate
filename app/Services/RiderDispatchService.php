<?php

namespace App\Services;

use App\Contracts\RiderDeliverable;
use App\Events\Marketplace\NoRiderOrderCancelled;
use App\Exceptions\RiderJobException;
use App\Jobs\CascadeRiderDispatchJob;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Marketplace\MarketTimeouts;
use App\Services\Rider\CustomerRiderLockService;
use App\Services\Rider\RiderDepositService;
use App\Services\Rider\RiderPartyGuard;
use App\Services\Rider\RiderSenderBoostService;
use App\Support\RiderEta;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Rider Dispatch Service — สร้างงานไรเดอร์จากออเดอร์ และกระจายงานให้ไรเดอร์
 *
 * จุดเข้าเดียวสำหรับทุกระบบ (ตลาดไทยพร้อม, ร้านค้า e-commerce ฯลฯ):
 *   createJobForSource($order, 'fresh_market' | 'shop_delivery')
 *   cancelJobsForSource($order, 'buyer' | 'seller' | 'admin' | 'system', $reason)
 *
 * โหมดกระจายงาน (Setting rider.dispatch_mode):
 *   - broadcast (ค่าเริ่มต้น): แจ้งไรเดอร์ที่เข้าเงื่อนไขทุกคนในรัศมี คนแรกที่กดรับได้งาน (race-safe)
 *   - cascade: เสนอทีละคน รอ rider.offer_timeout_seconds แล้วเลื่อนไปคนถัดไป
 *
 * ไรเดอร์ที่เข้าเงื่อนไข: อนุมัติแล้ว + ไม่ถูกระงับ + online + พิกัดสดไม่เกิน 15 นาที + อยู่ในรัศมี
 * + ไม่มีงานค้าง + ไม่ใช่ผู้ซื้อ/ผู้ขายของออเดอร์ + วงเงิน COD พอ + (มัดจำ ถ้าเปิด rider.require_deposit)
 *
 * แจ้งเตือนไรเดอร์ผ่าน Expo push + in-app เท่านั้น ❗ ห้าม LINE push (โควต้า 300/เดือน)
 */
class RiderDispatchService
{
    public function __construct(
        private readonly DeliveryFeeCalculator $config,
        private readonly RiderNotificationService $notifier,
    ) {}

    // =====================================================
    // สร้าง / ยกเลิกงานจากออเดอร์ต้นทาง
    // =====================================================

    /**
     * สร้างงานไรเดอร์ (pending, ยังไม่มีไรเดอร์) จากออเดอร์ แล้วกระจายงาน
     *
     * idempotent: ถ้าออเดอร์นี้มีงานที่ยังไม่จบอยู่แล้ว → คืนงานเดิม ไม่สร้างซ้ำ
     *
     * ออเดอร์ต้นทางกำหนดเพิ่มได้ (ไม่บังคับ):
     *   - riderDeliveryFeeCharged(): ?float  ค่าส่งที่ลูกค้าจ่ายจริง → ใช้เป็น total_fee แทนการคำนวณใหม่
     *   - riderCustomerUserId(): ?int         user_id ผู้ซื้อ (ไม่มี → ใช้ buyer_id / user_id / customer_id)
     *   - key 'area' ใน riderDropoffPoint()   พื้นที่หยาบที่โชว์ไรเดอร์ก่อนรับงาน (เช่น "เขตบางรัก กรุงเทพฯ")
     *   - riderCanDispatch(): bool             ยังเรียกไรเดอร์ได้ไหม (ตรวจซ้ำหลังล็อกแถวออเดอร์ — กันงานของออเดอร์ที่ยกเลิกแล้ว)
     *   - onRiderCodSettled(RiderJob): void    RiderEarningService เรียกหลังหักเงิน COD จากไรเดอร์เข้าระบบสำเร็จ
     *
     * @param  string  $jobType  fresh_market | shop_delivery | delivery ...
     * @param  array{pick?: string, rider_id?: int|null, by_user_id?: int|null}  $options  ร้านเลือกวิธีเรียก (2026-12-19):
     *                                                                                     pick = nearby (ยิงหาไรเดอร์ว่างใกล้ร้านทุกคน) | rider (ให้สิทธิ์ rider_id รับก่อน)
     *
     * @throws RiderJobException SOURCE_NOT_DISPATCHABLE เมื่อออเดอร์ยกเลิก/คืนเงิน/ส่งถึงแล้ว/ยังไม่จ่าย
     * @throws RiderJobException INVALID_LOCATION|OUT_OF_SERVICE_AREA|COD_LIMIT_EXCEEDED
     */
    public function createJobForSource(RiderDeliverable&Model $source, string $jobType, array $options = []): RiderJob
    {
        $existing = RiderJob::forSource($source)->nonTerminal()->latest('id')->first();
        if ($existing) {
            return $existing;
        }

        // ตรวจก่อนคำนวณค่าส่ง (ตอบเร็ว) แล้วตรวจซ้ำหลังล็อกแถวออเดอร์ด้านล่าง
        if (! $this->sourceCanDispatch($source)) {
            throw RiderJobException::sourceNotDispatchable();
        }

        $pickup = $this->normalizePoint($source->riderPickupPoint(), 'จุดรับของ');
        $dropoff = $this->normalizePoint($source->riderDropoffPoint(), 'จุดส่งของ');

        $quote = $this->config->quote($pickup['latitude'], $pickup['longitude'], $dropoff['latitude'], $dropoff['longitude']);

        if (! $quote['within_service_area']) {
            // ไรเดอร์รอบ 2 (money-review L4): ออเดอร์ที่จ่ายแล้วผ่านด่านพื้นที่ตอนสั่ง + ล็อกค่าส่งไว้แล้ว
            // ระยะที่คำนวณใหม่อาจยาวขึ้นเพราะผู้ให้บริการเส้นทางเปลี่ยน (Valhalla ↔ Google ↔ เส้นตรง) → ห้ามปฏิเสธซ้ำ
            // ไม่งั้นเงินผู้ซื้อค้างอยู่กับออเดอร์ที่เรียกไรเดอร์ไม่ได้ · ค่างานใช้ค่าส่งที่ล็อกตอนสั่ง (applyChargedFee)
            if (! $this->hasPaidCheckoutSnapshot($source)) {
                throw RiderJobException::outOfServiceArea($quote['distance_km'], $quote['max_distance_km']);
            }

            Log::warning('RiderDispatch: paid order beyond service area on re-quote, using checkout snapshot', [
                'source' => $source->getMorphClass().'#'.$source->getKey(),
                'distance_km' => $quote['distance_km'],
                'max_distance_km' => $quote['max_distance_km'],
                'distance_source' => $quote['distance_source'] ?? null,
            ]);
        }

        $fees = $this->applyChargedFee($source, $quote);

        $cod = round(max(0.0, $source->riderCodAmount()), 2);
        if ($cod > $this->config->maxCodAmount()) {
            throw RiderJobException::codLimitExceeded($cod, $this->config->maxCodAmount());
        }

        $customerId = $this->resolveCustomerId($source);
        $orderRef = (string) (data_get($source, 'order_number') ?: '#'.$source->getKey());
        $jobType = trim($jobType) !== '' ? mb_substr(trim($jobType), 0, 30) : 'delivery';

        [$job, $created] = DB::transaction(function () use ($source, $jobType, $pickup, $dropoff, $quote, $fees, $cod, $customerId, $orderRef, $options) {
            // ล็อกแถวออเดอร์ต้นทาง → คำขอพร้อมกัน 2 ครั้งจะไม่สร้างงานซ้ำ
            $lockedSource = $source->newQuery()->whereKey($source->getKey())->lockForUpdate()->first();

            $existing = RiderJob::forSource($source)->nonTerminal()->latest('id')->first();
            if ($existing) {
                return [$existing, false];
            }

            // ตรวจซ้ำหลังล็อก: ออเดอร์อาจถูกยกเลิก/คืนเงิน/จ่ายเงินระหว่างทาง (race กับคำสั่งยกเลิก)
            if (! $lockedSource || ! $this->sourceCanDispatch($lockedSource)) {
                throw RiderJobException::sourceNotDispatchable();
            }

            // ยอด COD ล่าสุดหลังล็อก (เช่น ออเดอร์เพิ่งถูกตั้งจ่ายแล้ว → ไม่ต้องเก็บเงินสด)
            if ($lockedSource instanceof RiderDeliverable) {
                $cod = round(max(0.0, $lockedSource->riderCodAmount()), 2);
                if ($cod > $this->config->maxCodAmount()) {
                    throw RiderJobException::codLimitExceeded($cod, $this->config->maxCodAmount());
                }
            }

            $job = new RiderJob;
            $job->fill([
                'job_type' => $jobType,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'title' => mb_substr((new RiderJob(['job_type' => $jobType]))->job_type_text.' '.$orderRef, 0, 255),
                'description' => $source->riderItemsSummary(),
                'pickup_address' => $pickup['address'],
                'pickup_latitude' => $pickup['latitude'],
                'pickup_longitude' => $pickup['longitude'],
                'pickup_contact_name' => $pickup['name'],
                'pickup_contact_phone' => $pickup['phone'],
                'pickup_notes' => $pickup['notes'],
                'delivery_address' => $dropoff['address'],
                'delivery_latitude' => $dropoff['latitude'],
                'delivery_longitude' => $dropoff['longitude'],
                'delivery_contact_name' => $dropoff['name'],
                'delivery_contact_phone' => $dropoff['phone'],
                'delivery_notes' => $dropoff['notes'],
                'delivery_area' => $dropoff['area'] ?: RiderJob::deriveArea($dropoff['address']),
                'distance_km' => $quote['distance_km'],
                'estimated_duration_minutes' => $quote['estimated_duration_minutes'],
                'base_fee' => $fees['base_fee'],
                'distance_fee' => $fees['distance_fee'],
                'extra_fee' => 0,
                'total_fee' => $fees['total_fee'],
                'rider_earnings' => $fees['rider_earnings'],
                'platform_fee' => $fees['platform_fee'],
                'cod_amount' => $cod,
                'customer_id' => $customerId,
                'status' => 'pending',
                'dispatch_type' => $this->config->dispatchMode(),
                'dispatch_radius_km' => $this->config->floatSetting('rider.offer_radius_km'),
                'dispatch_round' => 0,
                'search_started_at' => now(), // กติกาตัดเวลา: เริ่มจับเวลาหาไรเดอร์
                'tracking_token' => Str::random(48),
                'tracking_expires_at' => now()->addHours(max(1, $this->config->intSetting('rider.tracking_expiry_hours'))),
                'gps_active' => true,
                'gps_warning_count' => 0,
            ]);
            $job->fill($this->routePricingAttributes($lockedSource, $quote)); // ไรเดอร์รอบ 2 (เลน pricing)
            $job->save();
            $this->applyBuyerLock($job, $lockedSource); // ไรเดอร์รอบ 2 (social): ผู้ซื้อล็อกเรียกไรเดอร์คนโปรด
            $this->applyStorePick($job, $options); // ร้านเลือกไรเดอร์เอง / ยิงหาทุกคนใกล้ร้าน (2026-12-19)

            return [$job, true];
        });

        if (! $created) {
            return $job;
        }

        Log::info('RiderDispatch: job created', [
            'job_id' => $job->id,
            'source' => $job->source_type.'#'.$job->source_id,
            'total_fee' => $fees['total_fee'],
            'cod' => $cod,
        ]);

        // กระจายงานหลัง commit (ถ้าผู้เรียกเปิด transaction ไว้ จะรอจน commit จริง)
        $jobId = $job->id;
        $initialDispatch = function () use ($jobId) {
            try {
                $fresh = RiderJob::find($jobId);
                if ($fresh) {
                    $this->dispatch($fresh);
                }
            } catch (\Throwable $e) {
                Log::error('RiderDispatch: initial dispatch failed (sweep will retry)', [
                    'job_id' => $jobId,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        try {
            DB::afterCommit($initialDispatch);
        } catch (\RuntimeException) {
            $initialDispatch();
        }

        return $job;
    }

    /**
     * ออเดอร์ต้นทางเรียกไรเดอร์ได้หรือไม่ — ใช้ hook เสริม riderCanDispatch(): bool ของออเดอร์ (ถ้ามี)
     *
     * ออเดอร์ที่ไม่ได้กำหนด hook ถือว่าเรียกได้ (เช่น ต้นทางทดสอบ) · ใช้ร่วมกับหน้าแอดมินเพื่อซ่อนปุ่ม "สร้างงานใหม่"
     */
    public function sourceCanDispatch(Model $source): bool
    {
        if (method_exists($source, 'riderCanDispatch')) {
            return (bool) $source->riderCanDispatch();
        }

        return true;
    }

    /**
     * ยกเลิกงานไรเดอร์ทั้งหมดของออเดอร์ (เรียกเมื่อออเดอร์ถูกยกเลิก)
     *
     * - ยังไม่รับของ → cancelled
     * - รับของแล้ว → failed (order_cancelled) + แจ้งไรเดอร์นำของคืนร้าน + แจ้งแอดมิน
     *
     * ไม่เรียก onRiderJobStatusChanged กลับไปที่ออเดอร์ (ออเดอร์เป็นคนสั่งเอง กันวนซ้ำ)
     *
     * @param  string  $cancelledBy  buyer|seller|admin|system|customer
     */
    public function cancelJobsForSource(Model $source, string $cancelledBy, string $reason): void
    {
        $jobs = RiderJob::forSource($source)->nonTerminal()->get();
        $service = app(RiderJobService::class);

        foreach ($jobs as $job) {
            try {
                if (in_array($job->status, ['pending', 'accepted', 'picking_up'], true)) {
                    try {
                        $service->cancel($job, $cancelledBy, $reason, false);
                    } catch (RiderJobException $e) {
                        // ไรเดอร์กดรับของพอดีระหว่างยกเลิกออเดอร์ → ยกเลิกแบบก่อนรับของไม่ได้แล้ว
                        // เดิมข้ามไปเฉยๆ งานจึงค้างเป็น "รับของแล้ว" ของออเดอร์ที่ยกเลิก → ปิดเป็นส่งไม่สำเร็จ (ให้นำของคืนร้าน) แทน
                        // อ่านสถานะแบบล็อกเพื่อเห็นค่าล่าสุดที่ commit แล้ว (อ่านธรรมดาใน transaction อาจเห็นค่าเก่า)
                        $current = RiderJob::whereKey($job->id)->lockForUpdate()->value('status');
                        if (! in_array($current, ['picked_up', 'delivering'], true)) {
                            throw $e;
                        }

                        $service->failForCancelledSource($job, $reason);
                    }
                } elseif ($job->status === RiderJob::STATUS_AWAITING_RELEASE) {
                    // ไรเดอร์รอบ 2 รอบแก้ 2 (B4): วางของแล้ว/ร้องเรียน = เงินพักรอแอดมินตัดสิน — การยกเลิกทางปกติถูกปฏิเสธก่อนถึงจุดนี้
                    // (HandoverService::cancelHoldMessage) · ถ้ายังหลุดมาถึง: ปิดงาน + ปิดเรื่องการส่งมอบ ไม่สั่งไรเดอร์ "นำของคืนร้าน"
                    // ถ้าของอยู่กับผู้ซื้อแล้ว และไม่จ่ายไรเดอร์
                    Log::error('RiderDispatch: source cancelled while handover money is held', ['job_id' => $job->id]);
                    app(\App\Services\Rider\HandoverService::class)->closeForCancelledSource($job, $reason);
                } elseif (in_array($job->status, ['picked_up', 'delivering'], true)) {
                    $service->failForCancelledSource($job, $reason);
                }
            } catch (RiderJobException $e) {
                // สถานะเปลี่ยนไประหว่างทาง (เช่น ส่งเสร็จพอดี) → ข้าม ไม่ล้มการยกเลิกออเดอร์
                Log::warning('RiderDispatch: cannot cancel job for source', [
                    'job_id' => $job->id,
                    'code' => $e->errorCode,
                ]);
            } catch (QueryException $e) {
                // deadlock/lock wait timeout ระหว่างอยู่ใน transaction ของผู้เรียก (เช่น Order::cancel ที่ล็อกออเดอร์ไว้)
                // = MySQL ย้อน transaction ทั้งก้อนไปแล้ว ล็อกออเดอร์หลุด → ห้ามกลืน ต้องโยนต่อให้ยกเลิกออเดอร์ล้มทั้งก้อน
                static::rethrowIfTransactionAborted($e);

                // error อื่น: transaction ย่อยของงานนี้ย้อนแค่ savepoint ของตัวเอง → ข้ามงานนี้ ยกเลิกงานที่เหลือต่อได้
                Log::error('RiderDispatch: cancel job for source failed (query)', [
                    'job_id' => $job->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * โยน exception ต่อ ถ้าเป็น deadlock/lock wait timeout ขณะอยู่ใน transaction ที่เปิดค้างไว้
     *
     * MySQL ย้อน transaction ทั้งก้อนเมื่อ deadlock (Laravel ไม่ย้อน savepoint ให้ในกรณีนี้)
     * → ถ้าผู้เรียกกลืน exception แล้วทำงานต่อ คำสั่งที่เหลือจะวิ่งแบบ autocommit นอกล็อก (ข้อมูลครึ่งๆ กลางๆ)
     * ใช้ใน catch ของผู้เรียก cancelJobsForSource ทุกที่ก่อน log แล้วไปต่อ
     */
    public static function rethrowIfTransactionAborted(\Throwable $e): void
    {
        \App\Support\TransactionGuard::rethrowIfAborted($e);
    }

    // =====================================================
    // กระจายงาน
    // =====================================================

    /**
     * กระจายงานตามโหมดของงาน
     *
     * @param  bool  $isRedispatch  true = ไรเดอร์คืนงาน/ถูกระงับ → เริ่มรอบใหม่ (ไม่นับรอบเดิม)
     */
    public function dispatch(RiderJob $job, bool $isRedispatch = false): int
    {
        if (! $job->isOpen()) {
            return 0;
        }

        // ไรเดอร์รอบ 2 (social): งานที่ผู้ซื้อล็อกเรียก → เสนอให้ไรเดอร์คนนั้นคนเดียวก่อน (หมดเวลา/คืนงาน → กระจายปกติต่อ)
        if ($job->dispatch_type === 'locked' && $this->handleLockedDispatch($job, $isRedispatch)) {
            return 1;
        }

        if ($isRedispatch) {
            RiderJob::whereKey($job->id)->open()->update([
                'dispatch_round' => 0,
                'dispatch_radius_km' => $this->config->floatSetting('rider.offer_radius_km'),
                'current_offer_rider_id' => null,
                'offer_expires_at' => null,
                // เริ่มรอบใหม่ = ล้างรายชื่อไรเดอร์ที่แจ้งไปแล้ว — เดิมไม่ล้าง broadcast จึงข้ามทุกคนที่เคยได้แจ้งเตือน
                // งานที่ถูกคืนกลับเข้าคิวเลยไม่มีใครได้แจ้งเตือนอีก (คนคืนงาน/คนปฏิเสธยังถูกกันจากประวัติการเสนองาน)
                'candidate_riders' => json_encode([]),
            ]);
            $job->refresh();
        }

        // ร้านเลือก "ทุกคนที่ว่างใกล้ร้าน" (หรือไรเดอร์ที่ร้านเลือกไม่ว่าง/หมดสิทธิ์) → แจ้งทุกคนพร้อมกัน
        //   แม้แอดมินตั้งโหมดเสนอทีละคน (cascade) — ตามที่หน้าเลือกไรเดอร์บอกร้านไว้
        $mode = match (true) {
            $job->dispatch_type === 'cascade' => 'cascade',
            $job->preferred_by_role === 'store' => 'broadcast',
            default => $this->config->dispatchMode(),
        };

        if ($mode === 'cascade') {
            return $this->cascadeOffer($job) ? 1 : 0;
        }

        return $this->broadcast($job);
    }

    /**
     * Broadcast: แจ้งไรเดอร์ที่เข้าเงื่อนไขทุกคนในรัศมี (ข้ามคนที่เคยแจ้งแล้ว)
     *
     * @return int จำนวนไรเดอร์ที่แจ้งรอบนี้
     */
    public function broadcast(RiderJob $job, ?float $radiusKm = null): int
    {
        $radiusKm ??= (float) ($job->dispatch_radius_km ?: $this->config->floatSetting('rider.offer_radius_km'));

        $riders = $this->findEligibleRiders($job, $radiusKm);
        $already = array_map('intval', $job->candidate_riders ?? []);
        $newRiders = $riders->reject(fn (Rider $r) => in_array((int) $r->id, $already, true))->values();

        $candidates = array_values(array_unique(array_merge($already, $newRiders->pluck('id')->map(fn ($id) => (int) $id)->all())));

        $updated = RiderJob::whereKey($job->id)->open()->update([
            'candidate_riders' => json_encode($candidates),
            'dispatch_radius_km' => round($radiusKm, 2),
            'dispatch_round' => (int) $job->dispatch_round + 1,
            'last_dispatched_at' => now(),
            'dispatch_type' => $job->dispatch_type === 'manual_needed' ? 'manual_needed' : 'broadcast',
        ]);

        if ($updated === 0) {
            return 0; // มีคนรับไปแล้วระหว่างค้นหา
        }

        $job->refresh();

        if ($newRiders->isNotEmpty()) {
            $this->notifier->notifyRidersNewJob($newRiders, $job);
        }

        Log::info('RiderDispatch: broadcast', [
            'job_id' => $job->id,
            'round' => $job->dispatch_round,
            'radius_km' => $radiusKm,
            'notified' => $newRiders->count(),
        ]);

        return $newRiders->count();
    }

    /**
     * Cascade: เสนองานให้ไรเดอร์ที่ใกล้ที่สุดที่ยังไม่เคยเสนอ 1 คน
     *
     * @return bool เสนอได้หรือไม่ (false = ไม่มีใครเหลือในรัศมีนี้ — sweep จะขยายรัศมี)
     */
    public function cascadeOffer(RiderJob $job, ?float $radiusKm = null): bool
    {
        $radiusKm ??= (float) ($job->dispatch_radius_km ?: $this->config->floatSetting('rider.offer_radius_km'));
        $timeout = max(30, $this->config->intSetting('rider.offer_timeout_seconds'));

        /** @var Rider|null $next */
        $next = null;

        $offered = DB::transaction(function () use ($job, &$next, $radiusKm, $timeout) {
            /** @var RiderJob|null $locked */
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isOpen()) {
                return false;
            }

            // มีข้อเสนอที่ยังไม่หมดเวลาอยู่ (อีกคำขอเพิ่งเสนอไป) → ไม่ทับข้อเสนอของไรเดอร์คนนั้น
            if ($locked->hasPendingOffer()) {
                return false;
            }

            // เลือกไรเดอร์คนถัดไปจากประวัติที่อ่านแบบล็อก (คืนงาน/ปฏิเสธ/หมดเวลา/เคยเสนอแล้ว)
            // → 2 คำขอพร้อมกัน (ปฏิเสธ + หมดเวลา + sweep) ไม่เสนอไรเดอร์คนเดิมซ้ำ หรือเสนอทับกัน
            $next = $this->findEligibleRiders($locked, $radiusKm, 1, $locked->notifiedRiderIds())->first();

            $locked->fill([
                'dispatch_type' => $locked->dispatch_type === 'manual_needed' ? 'manual_needed' : 'cascade',
                'dispatch_radius_km' => round($radiusKm, 2),
                'dispatch_round' => (int) $locked->dispatch_round + ($next ? 0 : 1),
                'last_dispatched_at' => now(),
            ]);

            if (! $next) {
                $locked->save();

                return false;
            }

            $attempts = $locked->dispatch_attempts ?? [];
            $attempts[] = ['rider_id' => (int) $next->id, 'sent_at' => now()->toIso8601String(), 'status' => 'pending'];

            $locked->fill([
                'current_offer_rider_id' => $next->id,
                'offer_sent_at' => now(),
                'offer_expires_at' => now()->addSeconds($timeout),
                'dispatch_attempts' => $attempts,
                'candidate_riders' => array_values(array_unique(array_merge(array_map('intval', $locked->candidate_riders ?? []), [(int) $next->id]))),
            ])->save();

            return true;
        });

        if (! $offered || ! $next) {
            return false;
        }

        $job->refresh();
        $this->notifier->notifyRidersNewJob([$next], $job);

        CascadeRiderDispatchJob::dispatch($job->id)->delay(now()->addSeconds($timeout + 2));

        Log::info('RiderDispatch: cascade offer', ['job_id' => $job->id, 'rider_id' => $next->id, 'timeout' => $timeout]);

        return true;
    }

    /**
     * offer (cascade) หมดเวลา → บันทึกว่าหมดเวลาแล้วเสนอคนถัดไป
     */
    public function handleOfferTimeout(RiderJob $job): void
    {
        $job->refresh();

        if ($job->dispatch_type === 'locked') { // ไรเดอร์รอบ 2 (social): สิทธิ์ล็อกเรียกหมดเวลา → กระจายปกติ
            $this->sweepBuyerLock($job);

            return;
        }

        if (! $job->isOpen() || $job->dispatch_type !== 'cascade' || ! $job->isOfferExpired()) {
            return;
        }

        // ตรวจซ้ำ + บันทึก "หมดเวลา" ใต้ล็อกแถวงาน (ไรเดอร์อาจเพิ่งกดรับ/ปฏิเสธ หรือมีข้อเสนอใหม่พอดี)
        $expired = DB::transaction(function () use ($job) {
            /** @var RiderJob|null $locked */
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isOpen() || $locked->dispatch_type !== 'cascade' || ! $locked->isOfferExpired()) {
                return false;
            }

            $this->markOfferResponseLocked($locked, $locked->current_offer_rider_id ? (int) $locked->current_offer_rider_id : null, 'expired');

            return true;
        });

        if ($expired) {
            $this->cascadeOffer($job->fresh());
        }
    }

    /**
     * ไรเดอร์ปฏิเสธงาน (จากปุ่มในแอปหรือ LINE postback)
     *
     * อ่าน/เขียนประวัติข้อเสนอ (dispatch_attempts) ใต้ล็อกแถวงาน — ปฏิเสธพร้อมกันหลายคนไม่ทับประวัติกัน
     * แล้วเลือกไรเดอร์คนถัดไปใน cascadeOffer (ใต้ล็อกอีกรอบ)
     */
    public function handleRiderReject(RiderJob $job, Rider $rider): void
    {
        $job->refresh();
        if (! $job->isOpen()) {
            return;
        }

        // ไรเดอร์รอบ 2 (social): ไรเดอร์ที่ผู้ซื้อล็อกเรียกปฏิเสธ → เลิกล็อกแถวงานแล้วกระจายปกติทันที (endBuyerLock ล็อกแถวเอง)
        if ($job->dispatch_type === 'locked' && (int) $job->preferred_rider_id === (int) $rider->id) {
            $this->endBuyerLock($job, 'rejected');
            $this->dispatch($job->fresh());

            return;
        }

        $outcome = DB::transaction(function () use ($job, $rider) {
            /** @var RiderJob|null $locked */
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isOpen()) {
                return null;
            }

            // cascade: ข้อเสนอปัจจุบันเป็นของไรเดอร์คนนี้ → ปิดข้อเสนอ แล้วเสนอคนถัดไป
            if ($locked->dispatch_type === 'cascade' && (int) $locked->current_offer_rider_id === (int) $rider->id) {
                $this->markOfferResponseLocked($locked, (int) $rider->id, 'rejected');

                return 'cascade';
            }

            // broadcast: จดไว้ว่าไม่สนใจ (ไม่แจ้งซ้ำรอบขยายรัศมี + ไม่แสดงในรายการงานที่รอรับ) — กดซ้ำไม่จดซ้ำ
            $attempts = $locked->dispatch_attempts ?? [];
            foreach ($attempts as $attempt) {
                if ((int) ($attempt['rider_id'] ?? 0) === (int) $rider->id && ($attempt['status'] ?? null) === 'rejected') {
                    return 'noted';
                }
            }

            $attempts[] = ['rider_id' => (int) $rider->id, 'status' => 'rejected', 'responded_at' => now()->toIso8601String()];
            $locked->forceFill(['dispatch_attempts' => $attempts])->save();

            return 'noted';
        });

        if ($outcome === 'cascade') {
            $this->cascadeOffer($job->fresh());
        }

        if ($outcome !== null) {
            Log::info('RiderDispatch: rider rejected job', ['job_id' => $job->id, 'rider_id' => $rider->id]);
        }
    }

    /**
     * บันทึกผลข้อเสนอ (rejected/expired) ของไรเดอร์ + ปิดข้อเสนอปัจจุบัน — ต้องเรียกกับแถวที่ล็อกแล้วเท่านั้น
     *
     * @param  int|null  $riderId  ไรเดอร์เจ้าของข้อเสนอ (null = ปิดข้อเสนออย่างเดียว)
     */
    private function markOfferResponseLocked(RiderJob $locked, ?int $riderId, string $status): void
    {
        $attempts = $locked->dispatch_attempts ?? [];

        if ($riderId !== null) {
            foreach ($attempts as &$attempt) {
                if ((int) ($attempt['rider_id'] ?? 0) === $riderId && ($attempt['status'] ?? null) === 'pending') {
                    $attempt['status'] = $status;
                    $attempt['responded_at'] = now()->toIso8601String();
                    break;
                }
            }
            unset($attempt);
        }

        $locked->forceFill([
            'dispatch_attempts' => $attempts,
            'current_offer_rider_id' => null,
            'offer_expires_at' => null,
        ])->save();
    }

    /**
     * งานที่ไรเดอร์คนนี้เห็นในหน้า "งานที่รอรับ" (กรองเงื่อนไขเดียวกับตอนกระจายงาน)
     *
     * @return Collection<int, RiderJob>
     */
    public function availableJobsFor(Rider $rider, ?float $latitude = null, ?float $longitude = null, int $limit = 20): Collection
    {
        $lat = $latitude ?? ($rider->last_latitude !== null ? (float) $rider->last_latitude : null);
        $lng = $longitude ?? ($rider->last_longitude !== null ? (float) $rider->last_longitude : null);

        if ($lat === null || $lng === null || ! DeliveryFeeCalculator::isValidCoordinate($lat, $lng)) {
            return new Collection;
        }

        $maxRadius = max(
            $this->config->floatSetting('rider.max_offer_radius_km'),
            $this->config->floatSetting('rider.offer_radius_km')
        );
        $latDelta = $maxRadius / 111.0;
        $lngDelta = $maxRadius / (111.0 * max(0.1, cos(deg2rad($lat))));

        $walletBalance = $rider->walletBalance();
        $hasUnsettledCod = RiderJob::riderHasUnsettledCod((int) $rider->id);
        $riderId = (int) $rider->id;

        $query = RiderJob::query()
            ->open()
            ->whereBetween('pickup_latitude', [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween('pickup_longitude', [$lng - $lngDelta, $lng + $lngDelta])
            ->where(function ($q) use ($rider) {
                // cascade: เห็นเฉพาะงานที่กำลังเสนอให้ตัวเอง
                $q->where('dispatch_type', '!=', 'cascade')
                    ->orWhereNull('current_offer_rider_id')
                    ->orWhere('current_offer_rider_id', $rider->id);
            })
            // ไรเดอร์รอบ 2 (social): งานที่ผู้ซื้อล็อกเรียกไรเดอร์คนอื่น → ไม่เห็นจนหมดเวลาสิทธิ์
            ->where(fn ($q) => $q->whereNull('preferred_until')->orWhere('preferred_until', '<=', now())->orWhere('preferred_rider_id', $rider->id))
            // งานที่ไรเดอร์คนนี้เคยคืน/กดปฏิเสธ → กรองใน SQL ก่อน limit (เดิมกรองใน PHP หลังตัด 200 แถว
            // → ไรเดอร์ที่ปฏิเสธงานใกล้ๆ ไว้เยอะ เห็นรายการว่างทั้งที่ยังมีงานอื่นในรัศมี)
            ->where(fn ($q) => $q->whereNull('dispatch_attempts')->orWhere(fn ($q2) => $q2
                ->whereJsonDoesntContain('dispatch_attempts', ['rider_id' => $riderId, 'status' => 'released'])
                ->whereJsonDoesntContain('dispatch_attempts', ['rider_id' => $riderId, 'status' => 'rejected'])));

        // งาน COD ที่วงเงินไม่พอแน่นอน (ยังค้างนำส่งเงินงานก่อน) → ไม่ต้องดึงมา
        if ($hasUnsettledCod) {
            $query->where(fn ($q) => $q->whereNull('cod_amount')->orWhere('cod_amount', '<=', 0));
        }

        // เรียงจากใกล้ไรเดอร์ที่สุดใน SQL ก่อน limit (ระยะประมาณแบบระนาบ — ระยะจริงคำนวณด้านล่าง)
        RiderEta::orderByApproxDistance($query, 'pickup_latitude', 'pickup_longitude', $lat, $lng);

        $jobs = $query->orderBy('id')->limit(200)->get();

        $deposits = app(RiderDepositService::class);
        $depositConfig = $deposits->config();
        // ร้าน/ผู้ซื้อที่แบนกันกับไรเดอร์คนนี้ (query เดียว) → ไม่เห็นงานของคนเหล่านั้น
        $blockedWith = app(RiderPartyGuard::class)->counterpartsBlockedWithRider((int) $rider->user_id);

        $filtered = $jobs->filter(function (RiderJob $job) use ($rider, $lat, $lng, $walletBalance, $hasUnsettledCod, $deposits, $depositConfig, $blockedWith) {
            // ชั้นกันซ้ำ: ข้อมูลเก่าที่ rider_id ใน JSON เป็นข้อความ (SQL ด้านบนเทียบเป็นตัวเลข)
            if (in_array((int) $rider->id, $job->releasedRiderIds(), true)) {
                return false;
            }

            $parties = $job->partyUserIds();
            if (in_array((int) $rider->user_id, $parties, true)) {
                return false;
            }

            if ($blockedWith !== [] && array_intersect(RiderPartyGuard::partyKeysOf($job), $blockedWith) !== []) {
                return false;
            }

            $radius = max((float) ($job->dispatch_radius_km ?? 0), $this->config->floatSetting('rider.offer_radius_km'));
            $distance = DeliveryFeeCalculator::haversineKm($lat, $lng, (float) $job->pickup_latitude, (float) $job->pickup_longitude);
            if ($distance > $radius) {
                return false;
            }

            // กติกาวงเงิน COD ชุดเดียวกับตอนกดรับงาน (RiderJob::codCreditProblem)
            if ($job->codCreditProblem($walletBalance, $hasUnsettledCod) !== null) {
                return false;
            }

            // 🛡️ บิลเกินวงเงินจากเงินประกัน → ไม่แสดง (กติกาเดียวกับตอนกดรับงาน)
            if ($deposits->jobBlockReason($rider, $job, $depositConfig) !== null) {
                return false;
            }

            $job->setAttribute('distance_to_rider_km', round($distance, 2));

            return true;
        });

        return $filtered
            ->sortBy(fn (RiderJob $job) => $job->getAttribute('distance_to_rider_km'))
            ->take($limit)
            ->values();
    }

    /**
     * รอบกวาดงานค้าง (rider:sweep-pending ทุกนาที)
     *
     * - งาน cascade ที่ offer หมดเวลา → เสนอคนถัดไป
     * - ยังไม่มีคนรับ → ทุก rider.rebroadcast_interval_minutes ขยายรัศมี ×1.5 (ไม่เกิน rider.max_offer_radius_km)
     *   ได้ไม่เกิน rider.max_dispatch_rounds รอบ
     * - รอเกิน rider.pending_timeout_minutes → dispatch_type = manual_needed + แจ้งแอดมิน/ผู้ซื้อ/ผู้ขาย (ครั้งเดียวต่อรอบหา)
     * - (2026-10-13) งาน manual_needed ยังเสนอให้ไรเดอร์ที่เพิ่งออนไลน์ทุก rebroadcast_interval (รัศมีสูงสุด แจ้งเฉพาะคนใหม่ ไม่แจ้งแอดมินซ้ำ)
     * - (2026-10-13) หาไรเดอร์ไม่ได้ครบ rider.no_rider_auto_cancel_minutes → ยกเลิกออเดอร์ต้นทาง + คืนเงิน (autoCancelNoRider)
     *   ทุกเวลานับจากรอบหาไรเดอร์ปัจจุบัน (RiderJob::searchStartedAt) ไม่ใช่ created_at
     *
     * @return array{rebroadcast: int, escalated: int, cascade_moved: int, reoffered: int, auto_cancelled: int}
     */
    public function sweepPending(int $limit = 100): array
    {
        $stats = ['rebroadcast' => 0, 'escalated' => 0, 'cascade_moved' => 0, 'reoffered' => 0, 'auto_cancelled' => 0];

        $interval = max(1, $this->config->intSetting('rider.rebroadcast_interval_minutes'));
        $maxRounds = max(1, $this->config->intSetting('rider.max_dispatch_rounds'));
        $timeout = max(1, $this->config->intSetting('rider.pending_timeout_minutes'));
        $baseRadius = max(0.5, $this->config->floatSetting('rider.offer_radius_km'));
        $maxRadius = max($baseRadius, $this->config->floatSetting('rider.max_offer_radius_km'));
        $timeouts = app(MarketTimeouts::class);

        // รวม manual_needed ด้วย — ยังต้องเสนอไรเดอร์ที่เพิ่งออนไลน์ และยังต้องนับเวลายกเลิกอัตโนมัติ
        $jobs = RiderJob::query()
            ->open()
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($jobs as $job) {
            try {
                // หาไรเดอร์ไม่ได้นานเกินกำหนด → ยกเลิกออเดอร์ต้นทาง + คืนเงิน (ก่อนกติกาอื่นทั้งหมด)
                // ยกเลิกไม่ได้ (ไม่มีออเดอร์ต้นทาง/คืนเงินล้ม) → ทำตามกติกาปกติต่อ งานยังเสนอไรเดอร์ได้ แล้วลองใหม่รอบหน้า
                if ($timeouts->noRiderAutoCancelDue($job) && $this->autoCancelNoRider($job)) {
                    $stats['auto_cancelled']++;

                    continue;
                }

                if ($job->dispatch_type === 'locked') { // ไรเดอร์รอบ 2 (social): ยังอยู่ในสิทธิ์ล็อก → ข้าม · หมดเวลา → กระจายปกติ
                    $this->sweepBuyerLock($job);

                    continue;
                }

                // ส่งแอดมินแล้ว: ไม่แจ้งแอดมินซ้ำ แต่ยังแจ้งไรเดอร์ที่เพิ่งออนไลน์ในรัศมีสูงสุด (broadcast ข้ามคนที่เคยแจ้งแล้วเอง)
                if ($job->dispatch_type === 'manual_needed') {
                    $due = $job->last_dispatched_at === null || $job->last_dispatched_at->lte(now()->subMinutes($interval));
                    if ($due && $this->broadcast($job, $maxRadius) > 0) {
                        $stats['reoffered']++;
                    }

                    continue;
                }

                // รอนานแล้วยังไม่มีคนรับ → แจ้งร้านให้เพิ่มโบนัส (ครั้งเดียวต่องาน · ไม่ข้ามกติกาด้านล่าง)
                try {
                    app(RiderSenderBoostService::class)->nudgeIfWaiting($job);
                } catch (\Throwable $e) {
                    Log::warning('RiderDispatch: boost nudge failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
                }

                $searchStartedAt = $job->searchStartedAt();
                if ($searchStartedAt && $searchStartedAt->lte(now()->subMinutes($timeout))) {
                    if ($this->escalateNoRider($job)) {
                        $stats['escalated']++;
                    }

                    continue;
                }

                if ($job->dispatch_type === 'cascade' && $job->current_offer_rider_id && $job->isOfferExpired()) {
                    $this->handleOfferTimeout($job);
                    $stats['cascade_moved']++;

                    continue;
                }

                $due = $job->last_dispatched_at === null || $job->last_dispatched_at->lte(now()->subMinutes($interval));
                if (! $due || (int) $job->dispatch_round >= $maxRounds) {
                    continue;
                }

                // รอบแรก (ยังไม่เคยกระจาย) ใช้รัศมีตั้งต้น รอบถัดไปขยาย ×1.5 (อย่างน้อย +1 กม.)
                $current = (float) ($job->dispatch_radius_km ?: $baseRadius);
                $radius = (int) $job->dispatch_round === 0
                    ? $current
                    : min($maxRadius, max($current * 1.5, $current + 1.0));

                if ($job->dispatch_type === 'cascade') {
                    if (! $job->hasPendingOffer()) {
                        $this->cascadeOffer($job, $radius);
                    }
                } else {
                    $this->broadcast($job, $radius);
                }

                $stats['rebroadcast']++;
            } catch (\Throwable $e) {
                Log::error('RiderDispatch: sweep error', ['job_id' => $job->id, 'error' => $e->getMessage()]);
            }
        }

        return $stats;
    }

    /**
     * หาไรเดอร์ไม่ได้ในเวลาที่กำหนด → ส่งต่อให้แอดมินจัดการเอง (ทำครั้งเดียวต่องาน)
     */
    public function escalateNoRider(RiderJob $job): bool
    {
        $updated = RiderJob::whereKey($job->id)
            ->open()
            ->where(function ($q) {
                $q->whereNull('dispatch_type')->orWhere('dispatch_type', '!=', 'manual_needed');
            })
            ->update([
                'dispatch_type' => 'manual_needed',
                'current_offer_rider_id' => null,
                'offer_expires_at' => null,
            ]);

        if ($updated === 0) {
            return false;
        }

        $job->refresh();

        Log::warning('RiderDispatch: no rider found, escalated to admin', ['job_id' => $job->id]);

        $this->notifier->notifyAdmins(
            'ไม่มีไรเดอร์รับงาน',
            "งาน #{$job->job_number} รอเกิน ".$this->config->intSetting('rider.pending_timeout_minutes').' นาที กรุณามอบหมายไรเดอร์',
            ['job_id' => (int) $job->id]
        );

        $this->notifier->notifyParties($job->partyUserIds(), $job, 'no_rider');

        return true;
    }

    /**
     * กติกาตัดเวลา (2026-10-13): หาไรเดอร์ไม่ได้ครบ rider.no_rider_auto_cancel_minutes (นับจากรอบหาปัจจุบัน)
     * → ยกเลิกออเดอร์ต้นทางผ่านทางยกเลิกปกติของออเดอร์นั้น (คืนเงินผู้ซื้อเต็มจำนวน · ร้านไม่ได้เงิน · ปิดงาน+แถวส่งมอบ)
     *   + แจ้งแอดมิน (ผู้ซื้อ/ร้านได้แจ้งเตือนจากทางยกเลิกของออเดอร์เอง) + ยิง NoRiderOrderCancelled
     *
     * ใช้ hook เสริมของออเดอร์ riderCancelForNoRider(RiderJob, string $reason): bool (FreshMarketOrder, Order)
     * งานที่ไม่มีออเดอร์ต้นทาง/ไม่มี hook (เช่น แอดมินสร้างเอง) → ไม่แตะ ให้แอดมินตัดสิน
     * idempotent: ออเดอร์ยกเลิกไปแล้ว/ไรเดอร์เพิ่งรับงาน → false
     */
    public function autoCancelNoRider(RiderJob $job): bool
    {
        $job->refresh();
        $timeouts = app(MarketTimeouts::class);

        if (! $timeouts->noRiderAutoCancelDue($job)) {
            return false;
        }

        $source = $job->deliverableSource();
        if (! $source || ! method_exists($source, 'riderCancelForNoRider')) {
            return false;
        }

        $minutes = MarketTimeouts::minutesSince($job->searchStartedAt());
        $reason = MarketTimeouts::REASON_NO_RIDER.'ภายใน '.$timeouts->noRiderAutoCancelMinutes().' นาที ระบบยกเลิกและคืนเงินเต็มจำนวนอัตโนมัติ';

        try {
            $cancelled = (bool) $source->riderCancelForNoRider($job, $reason);
        } catch (\Throwable $e) {
            Log::warning('RiderDispatch: no-rider auto cancel failed (will retry next sweep)', [
                'job_id' => $job->id,
                'source' => $job->source_type.'#'.$job->source_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $cancelled) {
            return false;
        }

        // ทางยกเลิกของออเดอร์ปิดงานให้แล้ว — กันไว้กรณีปิดไม่สำเร็จ (งานไม่ควรค้างในคิวของออเดอร์ที่ยกเลิกแล้ว)
        $job->refresh();
        if ($job->isOpen()) {
            try {
                app(RiderJobService::class)->cancel($job, 'system', $reason, false);
            } catch (RiderJobException $e) {
                Log::warning('RiderDispatch: cannot close job after no-rider cancel', ['job_id' => $job->id, 'code' => $e->errorCode]);
            }
        }

        $orderRef = (string) (data_get($source, 'order_number') ?: '#'.$job->source_id);

        Log::warning('RiderDispatch: no rider — source order auto-cancelled and refunded', [
            'job_id' => $job->id,
            'source' => $job->source_type.'#'.$job->source_id,
            'minutes' => $minutes,
        ]);

        $this->notifier->notifyAdmins(
            'ยกเลิกออเดอร์อัตโนมัติ: ไม่มีไรเดอร์รับงาน',
            "ออเดอร์ {$orderRef} (งาน #{$job->job_number}) หาไรเดอร์ไม่ได้ {$minutes} นาที ระบบยกเลิกและคืนเงินผู้ซื้อเต็มจำนวนแล้ว ร้านไม่ได้รับเงิน",
            ['job_id' => (int) $job->id, 'event' => 'no_rider_auto_cancelled']
        );

        try {
            NoRiderOrderCancelled::dispatch((int) $job->id, $job->source_type, $job->source_id ? (int) $job->source_id : null, $minutes, NoRiderOrderCancelled::BY_AUTO);
        } catch (\Throwable $e) {
            Log::warning('RiderDispatch: NoRiderOrderCancelled listener failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }

        return true;
    }

    /**
     * ไรเดอร์ที่เข้าเงื่อนไขรับงานนี้ เรียงจากใกล้จุดรับของที่สุด
     *
     * ไรเดอร์ที่คืน/ปฏิเสธ/ปล่อยข้อเสนอหมดเวลา + $excludeRiderIds กรองใน SQL และเรียงตามระยะใน SQL ก่อนตัด 300 แถว
     * (เดิมเรียงใน PHP หลังตัด → ไรเดอร์หนาแน่นเกิน 300 คนในกรอบ คนที่ใกล้ที่สุดอาจหลุด)
     * ส่งงานที่ล็อกแถวแล้วมา = ประวัติการปฏิเสธเป็นค่าล่าสุด (cascadeOffer)
     *
     * @param  array<int, int>  $excludeRiderIds  ไรเดอร์ที่ไม่ต้องการเพิ่ม (เช่น เคยเสนอแล้ว)
     * @return \Illuminate\Support\Collection<int, Rider>
     */
    public function findEligibleRiders(RiderJob $job, float $radiusKm, int $limit = 30, array $excludeRiderIds = [])
    {
        if ($job->pickup_latitude === null || $job->pickup_longitude === null) {
            return collect();
        }

        $lat = (float) $job->pickup_latitude;
        $lng = (float) $job->pickup_longitude;
        $radiusKm = max(0.1, $radiusKm);

        // กรองสี่เหลี่ยมคร่าวๆ ด้วย index ก่อน แล้วค่อยคำนวณระยะจริงใน PHP (ไม่ผูกกับ MySQL acos)
        $latDelta = $radiusKm / 111.0;
        $lngDelta = $radiusKm / (111.0 * max(0.1, cos(deg2rad($lat))));

        $excludeRiderIds = array_values(array_unique(array_map('intval', array_merge(
            $excludeRiderIds,
            $job->releasedRiderIds(),
            $this->rejectedRiderIds($job)
        ))));
        // คู่กรณีของงาน + ไรเดอร์ที่แบนกันกับร้าน/ผู้ซื้อ หรือถูกแบนจากแพลตฟอร์ม (2026-12-19)
        $partyUserIds = array_values(array_unique(array_merge(
            $job->partyUserIds(),
            app(RiderPartyGuard::class)->excludedRiderUserIds($job)
        )));

        $riderQuery = Rider::query()
            ->availableForDelivery($this->config)
            ->whereBetween('last_latitude', [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween('last_longitude', [$lng - $lngDelta, $lng + $lngDelta])
            ->when($excludeRiderIds !== [], fn ($q) => $q->whereNotIn('id', $excludeRiderIds))
            ->when($partyUserIds !== [], fn ($q) => $q->whereNotIn('user_id', $partyUserIds))
            ->whereHas('user', $this->dispatchableUser())
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('rider_jobs as active_jobs')
                    ->whereColumn('active_jobs.rider_id', 'riders.id')
                    ->whereIn('active_jobs.status', RiderJob::ACTIVE_STATUSES)
                    ->whereNull('active_jobs.deleted_at');
            });

        RiderEta::orderByApproxDistance($riderQuery, 'last_latitude', 'last_longitude', $lat, $lng);

        $riders = $riderQuery->orderBy('riders.id')->limit(300)->get();

        if ($riders->isEmpty()) {
            return collect();
        }

        // วงเงิน COD — กติกาเดียวกับตอนกดรับงาน (RiderJob::codCreditProblem) ดึงยอดวอลเลต/งานค้างนำส่งครั้งเดียวทั้งชุด
        $isCod = round((float) $job->cod_amount, 2) > 0;
        $balances = [];
        $unsettled = [];
        if ($isCod) {
            $unsettled = array_flip(RiderJob::ridersWithUnsettledCod($riders->pluck('id')->all()));

            if ($job->codCreditRequired() > 0) {
                $balances = Wallet::personal()->whereIn('user_id', $riders->pluck('user_id')->all())
                    ->pluck('balance', 'user_id')
                    ->map(fn ($b) => (float) $b)
                    ->all();
            }
        }

        // 🛡️ วงเงินจากเงินประกัน (2026-12-17) — คำนวณยอดบิลครั้งเดียวต่องาน
        $deposits = app(RiderDepositService::class);
        $depositConfig = $deposits->config();
        $billTotal = $depositConfig['required'] && $depositConfig['order_multiplier'] > 0
            ? $deposits->jobBillTotal($job)
            : 0.0;

        return $riders
            ->map(function (Rider $rider) use ($lat, $lng) {
                $rider->setAttribute('distance_to_pickup_km', round(DeliveryFeeCalculator::haversineKm(
                    (float) $rider->last_latitude,
                    (float) $rider->last_longitude,
                    $lat,
                    $lng
                ), 2));

                return $rider;
            })
            ->filter(function (Rider $rider) use ($radiusKm, $job, $isCod, $balances, $unsettled, $deposits, $depositConfig, $billTotal) {
                if ($rider->getAttribute('distance_to_pickup_km') > $radiusKm) {
                    return false;
                }

                // บิลเกินวงเงินจากเงินประกันของไรเดอร์คนนี้ → ไม่เสนอ (กติกาเดียวกับตอนกดรับงาน)
                if ($deposits->billBlockReason($rider, $billTotal, $depositConfig) !== null) {
                    return false;
                }

                // ค่าตอบแทนขั้นต่ำที่ไรเดอร์ตั้ง เทียบกับที่ไรเดอร์ได้จริงจากงานนี้ = ส่วนแบ่งค่าส่ง + โบนัสที่ร้านเติม
                // (เดิมเทียบแค่ส่วนแบ่งค่าส่ง → ร้านเติมโบนัสแล้วงานก็ยังไม่ถูกเสนอให้ไรเดอร์ที่ตั้งขั้นต่ำไว้)
                $riderPay = round((float) $job->rider_earnings + max(0.0, (float) $job->shop_bonus), 2);
                // รัศมีรับงานที่ไรเดอร์ตั้ง = ระยะ "จากตำแหน่งไรเดอร์ถึงจุดรับของ" (ตรงกับป้ายในแอป "รับงานไม่เกิน N กม. จากตำแหน่งคุณ")
                // (เดิมเทียบกับระยะร้าน→ลูกค้า → ตั้ง 3 กม. แล้วไม่ได้รับแจ้งงานของร้านที่อยู่ห่าง 500 ม. แต่ส่งไกล 4 กม.)
                if (! $rider->matchesJob((string) $job->job_type, (float) $rider->getAttribute('distance_to_pickup_km'), $riderPay)) {
                    return false;
                }

                if ($isCod && $job->codCreditProblem($balances[$rider->user_id] ?? 0.0, isset($unsettled[(int) $rider->id])) !== null) {
                    return false;
                }

                return true;
            })
            ->sortBy(fn (Rider $rider) => $rider->getAttribute('distance_to_pickup_km'))
            ->take($limit)
            ->values();
    }

    // =====================================================
    // ไรเดอร์รอบ 2 (เลน social): ผู้ซื้อล็อกเรียกไรเดอร์คนโปรด
    // =====================================================

    /**
     * งานใหม่ของออเดอร์ที่ผู้ซื้อล็อกเรียกไรเดอร์ (orders/fresh_market_orders.preferred_rider_id)
     * → ข้อเสนอเฉพาะไรเดอร์คนนั้น rider.lock_offer_seconds วินาที (dispatch_type = locked)
     *
     * เรียกใน transaction สร้างงาน (หลัง save) — ยังไม่แจ้งเตือน ให้ dispatch() หลัง commit เป็นคนแจ้ง
     * ล็อกได้เมื่อ: ผู้ซื้อยังให้หัวใจครบ + ไรเดอร์พร้อมรับงานจริงตอนนี้ (ดู lockableRider) · ล็อกได้ครั้งเดียวต่อออเดอร์
     * ไม่ผ่าน → ไม่ทำอะไร งานกระจายตามปกติ (การล็อกพังต้องไม่ทำให้การเรียกไรเดอร์ล้ม)
     */
    public function applyBuyerLock(RiderJob $job, ?Model $source): void
    {
        try {
            $riderId = $this->preferredRiderIdOf($source);
            if ($riderId === null || ! $job->isOpen()) {
                return;
            }

            // งานใหม่หลังยกเลิก/ส่งไม่สำเร็จของออเดอร์เดิมที่ผู้ซื้อเคยล็อกแล้ว → กระจายปกติ (ไม่ล็อกซ้ำ)
            //   (2026-12-20) นับเฉพาะงานที่ผู้ซื้อล็อก — งานเดิมที่ร้านเลือกไรเดอร์เองไม่ทำให้สิทธิ์ของลูกค้าหาย
            if (RiderJob::forSource($source)->whereKeyNot($job->id)->whereNotNull('preferred_rider_id')
                ->where(fn ($q) => $q->where('preferred_by_role', 'buyer')->orWhereNull('preferred_by_role'))->exists()) {
                app(CustomerRiderLockService::class)->markJobLock($job, 'released'); // สถานะบนออเดอร์ไม่ค้าง "รอตอบรับ" (ไม่แจ้งซ้ำ)

                return;
            }

            $buyerId = $job->customer_id ? (int) $job->customer_id : null;
            $rider = $buyerId ? $this->lockableRider($job, $riderId, $buyerId) : null;

            if (! $rider) {
                Log::info('RiderDispatch: buyer lock skipped (rider not available)', ['job_id' => $job->id, 'rider_id' => $riderId]);
                // (2026-12-20) ไรเดอร์ที่ลูกค้าล็อกไม่ว่างตอนร้านเรียก → ใช้วิธีของร้าน + แจ้งลูกค้าในแอป
                app(CustomerRiderLockService::class)->markJobLock($job, 'unavailable');

                return;
            }

            $until = now()->addSeconds(max(15, $this->config->intSetting('rider.lock_offer_seconds')));
            $attempts = $job->dispatch_attempts ?? [];
            $attempts[] = ['rider_id' => (int) $rider->id, 'sent_at' => now()->toIso8601String(), 'status' => 'pending', 'locked' => true];

            $job->forceFill([
                'dispatch_type' => 'locked',
                'preferred_rider_id' => $rider->id,
                'preferred_until' => $until,
                'preferred_by_user_id' => $buyerId,
                'preferred_by_role' => 'buyer',
                'current_offer_rider_id' => $rider->id,
                'offer_sent_at' => now(),
                'offer_expires_at' => $until,
                'dispatch_attempts' => $attempts,
                'candidate_riders' => [(int) $rider->id],
                // ไรเดอร์ที่ผู้ซื้อเลือกอาจอยู่ไกลกว่ารัศมีตั้งต้น → ใช้รัศมีสูงสุดระหว่างล็อก (หมดล็อกแล้วรีเซ็ต)
                'dispatch_radius_km' => $this->maxDispatchRadius(),
                'dispatch_round' => 0,
            ])->save();

            app(CustomerRiderLockService::class)->markJobLock($job, 'offered');
            Log::info('RiderDispatch: buyer lock', ['job_id' => $job->id, 'rider_id' => $rider->id, 'until' => $until->toIso8601String()]);
        } catch (\Illuminate\Database\QueryException $e) {
            throw $e; // ปัญหาฐานข้อมูล (เช่น deadlock) ต้องให้ transaction สร้างงานล้มตามปกติ
        } catch (\Throwable $e) {
            Log::warning('RiderDispatch: buyer lock failed (normal dispatch)', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ร้านเลือกวิธีเรียกไรเดอร์ (2026-12-19) — เรียกใน transaction สร้างงาน หลัง applyBuyerLock
     *
     * - pick = rider   : ให้สิทธิ์ไรเดอร์ที่ร้านเลือกรับก่อน rider.lock_offer_seconds วินาที (dispatch_type = locked, preferred_by_role = store)
     *                    ไม่ต้องใช้หัวใจ แต่ไรเดอร์ต้องว่างจริงตอนนี้ (lockableRider) — ไม่ว่าง/ไม่ผ่าน = ยิงหาทุกคนใกล้ร้านแทน
     *                    ผู้ซื้อล็อกไรเดอร์คนโปรดไว้แล้ว → สิทธิ์ผู้ซื้อมาก่อน (ไม่ทับ)
     * - pick = nearby  : ยิงหาไรเดอร์ว่างใกล้ร้านทุกคนพร้อมกัน (broadcast) แม้ระบบตั้งโหมดเสนอทีละคน
     *
     * การเลือกพังต้องไม่ทำให้การเรียกไรเดอร์ล้ม (เหมือน applyBuyerLock)
     *
     * @param  array{pick?: string, rider_id?: int|null, by_user_id?: int|null}  $options
     */
    public function applyStorePick(RiderJob $job, array $options): void
    {
        $pick = (string) ($options['pick'] ?? '');
        if (! in_array($pick, ['nearby', 'rider'], true) || ! $job->isOpen()) {
            return;
        }

        // 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์ไว้แล้ว (สิทธิ์ลูกค้ามาก่อน) → พักวิธีของร้านไว้ใช้ตอนล็อกตก (ปฏิเสธ/หมดเวลา/ออฟไลน์)
        if ($job->dispatch_type === 'locked') {
            if ($job->preferred_by_role === 'buyer') {
                $job->forceFill(['buyer_lock_fallback' => json_encode([
                    'pick' => $pick,
                    'rider_id' => isset($options['rider_id']) ? (int) $options['rider_id'] : null,
                    'by_user_id' => isset($options['by_user_id']) ? (int) $options['by_user_id'] : null,
                ])])->save();
            }

            return;
        }

        try {
            if ($pick === 'nearby') {
                // preferred_by_role = store โดยไม่มี preferred_rider_id = ร้านสั่ง "แจ้งทุกคนใกล้ร้าน" (dispatch() ใช้ broadcast เสมอ)
                $job->forceFill(['dispatch_type' => 'broadcast', 'preferred_by_role' => 'store'])->save();

                return;
            }

            $riderId = (int) ($options['rider_id'] ?? 0);
            $rider = $riderId > 0 ? $this->lockableRider($job, $riderId, null) : null;

            if (! $rider) {
                Log::info('RiderDispatch: store pick skipped (rider not available), broadcasting', ['job_id' => $job->id, 'rider_id' => $riderId]);
                $job->forceFill(['dispatch_type' => 'broadcast', 'preferred_by_role' => 'store'])->save();

                return;
            }

            $until = now()->addSeconds(max(15, $this->config->intSetting('rider.lock_offer_seconds')));
            $attempts = $job->dispatch_attempts ?? [];
            $attempts[] = ['rider_id' => (int) $rider->id, 'sent_at' => now()->toIso8601String(), 'status' => 'pending', 'locked' => true, 'by' => 'store'];

            $job->forceFill([
                'dispatch_type' => 'locked',
                'preferred_rider_id' => $rider->id,
                'preferred_until' => $until,
                'preferred_by_user_id' => isset($options['by_user_id']) ? (int) $options['by_user_id'] : null,
                'preferred_by_role' => 'store',
                'current_offer_rider_id' => $rider->id,
                'offer_sent_at' => now(),
                'offer_expires_at' => $until,
                'dispatch_attempts' => $attempts,
                'candidate_riders' => [(int) $rider->id],
                'dispatch_radius_km' => $this->maxDispatchRadius(),
                'dispatch_round' => 0,
            ])->save();

            Log::info('RiderDispatch: store pick lock', ['job_id' => $job->id, 'rider_id' => $rider->id, 'until' => $until->toIso8601String()]);
        } catch (\Illuminate\Database\QueryException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('RiderDispatch: store pick failed (normal dispatch)', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ผลของวิธีเรียกที่ร้านเลือก — ให้หน้าร้าน (แอป/เว็บ) บอกได้ว่างานไปหาใครจริง (2026-12-23)
     *
     * เดิมตอบข้อความเดียวกันเสมอ ทั้งที่ไรเดอร์ที่เลือกอาจไปรับงานอื่นแล้วและระบบยิงหาทุกคนแทน → ร้านนั่งรอผิดคน
     * อ่านจากงานจริงหลังสร้าง (ไม่ใช่จากคำขอ) → กดซ้ำ/กดจากสองเครื่องได้คำตอบตรงกับงานที่วิ่งอยู่
     *
     * @param  string|null  $pick  rider_pick ที่ร้านส่งมา (nearby|rider|null)
     * @return array{status: string, message: string}|null null = ร้านไม่ได้เลือกไรเดอร์ / ไม่มีงานไรเดอร์
     */
    public function storePickOutcome(Model $source, ?string $pick, mixed $riderId = null): ?array
    {
        if (! in_array($pick, ['nearby', 'rider'], true)) {
            return null;
        }

        /** @var RiderJob|null $job */
        $job = RiderJob::forSource($source)->latest('id')->first();
        if (! $job || $job->isTerminal()) {
            return null;
        }

        $locked = $job->dispatch_type === 'locked' && $job->preferred_rider_id !== null;

        if ($locked && $job->preferred_by_role === 'buyer') {
            return [
                'status' => 'buyer_locked_rider',
                'message' => 'ลูกค้าเลือกไรเดอร์ '.$this->pickedRiderName((int) $job->preferred_rider_id).' ไว้แล้ว ระบบส่งงานให้คนนั้นรับก่อน ถ้าไม่รับจะแจ้งไรเดอร์ใกล้ร้านต่อให้',
            ];
        }

        if ($pick !== 'rider') {
            return null;
        }

        if ($locked && $job->preferred_by_role === 'store') {
            return [
                'status' => 'sent',
                'message' => 'ส่งงานให้ '.$this->pickedRiderName((int) $job->preferred_rider_id).' รับก่อนแล้ว ถ้าไม่รับทันเวลาระบบจะแจ้งไรเดอร์ใกล้ร้านทุกคนต่อให้',
            ];
        }

        // ไรเดอร์ที่เลือกได้งานไปแล้ว (รับทันทีหลังระบบยิงหาทุกคน)
        if ($job->rider_id !== null && is_numeric($riderId) && (int) $job->rider_id === (int) $riderId) {
            return ['status' => 'sent', 'message' => $this->pickedRiderName((int) $job->rider_id).' รับงานนี้แล้ว'];
        }

        return [
            'status' => 'unavailable_opened_to_all',
            'message' => 'ไรเดอร์ที่เลือกไม่ว่างแล้ว ระบบแจ้งไรเดอร์ใกล้ร้านทุกคนแทน',
        ];
    }

    /**
     * ชื่อแบบย่อของไรเดอร์ที่ได้สิทธิ์รับก่อน (แบบเดียวกับในรายการเลือกไรเดอร์)
     */
    private function pickedRiderName(int $riderId): string
    {
        return \App\Services\Rider\RiderSocialService::displayName(Rider::whereKey($riderId)->value('full_name'));
    }

    /**
     * dispatch() ของงาน locked
     *
     * @return bool true = ยังอยู่ในสิทธิ์ล็อก (แจ้งไรเดอร์คนนั้นแล้ว จบแค่นี้) · false = เลิกล็อกแล้ว ให้กระจายปกติต่อ
     */
    public function handleLockedDispatch(RiderJob $job, bool $isRedispatch = false): bool
    {
        if ($job->dispatch_type !== 'locked') {
            return false;
        }

        if (! $isRedispatch && $job->preferred_until !== null && $job->preferred_until->isFuture()) {
            $this->sendLockedOffer($job);

            return true;
        }

        // หมดเวลา หรือไรเดอร์คนนั้นรับแล้วคืนงาน/ถูกระงับ → เลิกล็อก
        $this->endBuyerLock($job, $isRedispatch ? 'released' : 'expired');
        $job->refresh();

        // (2026-12-20) ล็อกของลูกค้าตกแล้วร้านเลือกไรเดอร์ไว้ (buyer_lock_fallback) → เสนอให้คนที่ร้านเลือกก่อน
        if ($job->isOpen() && $job->dispatch_type === 'locked' && $job->preferred_until !== null && $job->preferred_until->isFuture()) {
            $this->sendLockedOffer($job);

            return true;
        }

        return false;
    }

    /**
     * รอบกวาด/คิวหมดเวลาของงาน locked: ยังในเวลา → แจ้งไรเดอร์ถ้ายังไม่ได้แจ้ง · หมดเวลา → เลิกล็อก + กระจายปกติ
     */
    public function sweepBuyerLock(RiderJob $job): void
    {
        if (! $job->isOpen() || $job->dispatch_type !== 'locked') {
            return;
        }

        if ($job->preferred_until !== null && $job->preferred_until->isFuture()) {
            // (2026-12-20) ไรเดอร์ที่ลูกค้าล็อกออฟไลน์ / ไปรับงานอื่นระหว่างรอ → เลิกล็อกทันที ไม่ต้องรอจนหมดเวลา
            if ($job->preferred_by_role === 'buyer') {
                $riderId = (int) $job->preferred_rider_id;
                $gone = ! Rider::query()->availableForDelivery($this->config)->whereKey($riderId)->exists()
                    ? 'offline'
                    : (RiderJob::query()->where('rider_id', $riderId)->whereKeyNot($job->id)->whereIn('status', RiderJob::ACTIVE_STATUSES)->exists() ? 'unavailable' : null);

                if ($gone !== null) {
                    $this->endBuyerLock($job, $gone);
                    $this->dispatch($job->fresh());

                    return;
                }
            }

            if ((int) $job->dispatch_round === 0) {
                $this->sendLockedOffer($job); // แจ้งตอนสร้างงานไม่สำเร็จ → แจ้งซ้ำครั้งเดียว
            }

            return;
        }

        $this->dispatch($job);
    }

    /**
     * เลิกล็อก: งานกลับเป็นโหมดกระจายปกติ (รอบ 0 รัศมีตั้งต้น) · บันทึกผลข้อเสนอของไรเดอร์คนนั้น
     *
     * @param  string  $status  expired | rejected | released | offline | unavailable
     */
    public function endBuyerLock(RiderJob $job, string $status): void
    {
        $endedRole = DB::transaction(function () use ($job, $status) {
            /** @var RiderJob|null $locked */
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isOpen() || $locked->dispatch_type !== 'locked') {
                return null;
            }

            $attempts = $locked->dispatch_attempts ?? [];
            foreach ($attempts as &$attempt) {
                if ((int) ($attempt['rider_id'] ?? 0) === (int) $locked->preferred_rider_id && ($attempt['status'] ?? null) === 'pending') {
                    $attempt['status'] = $status;
                    $attempt['responded_at'] = now()->toIso8601String();
                }
            }
            unset($attempt);

            $locked->forceFill([
                // ร้านเลือกไรเดอร์แล้วไม่รับ/หมดเวลา → แจ้งทุกคนใกล้ร้านต่อทันที (ตามที่หน้าเลือกไรเดอร์บอกร้าน) แม้ระบบตั้งโหมดทีละคน
                'dispatch_type' => $locked->preferred_by_role === 'store' ? 'broadcast' : $this->config->dispatchMode(),
                // ปิดสิทธิ์ทันที (เก็บ preferred_rider_id ไว้เป็นประวัติว่าผู้ซื้อเคยล็อก)
                'preferred_until' => $locked->preferred_until !== null && $locked->preferred_until->isFuture() ? now() : $locked->preferred_until,
                'current_offer_rider_id' => null,
                'offer_expires_at' => null,
                'dispatch_attempts' => $attempts,
                'dispatch_round' => 0,
                'dispatch_radius_km' => $this->config->floatSetting('rider.offer_radius_km'),
                'last_dispatched_at' => null,
            ])->save();

            Log::info('RiderDispatch: buyer lock ended', ['job_id' => $locked->id, 'rider_id' => $locked->preferred_rider_id, 'status' => $status]);

            return (string) $locked->preferred_by_role;
        });

        // (2026-12-20) ล็อกของลูกค้าตกไปใช้วิธีของร้าน → บันทึกลงออเดอร์ + แจ้งลูกค้าในแอป
        if ($endedRole === 'buyer') {
            app(CustomerRiderLockService::class)->markJobLock($job, $status === 'rejected' ? 'declined' : $status);
            $this->applyBuyerLockFallback($job);
        }
    }

    /**
     * ล็อกของลูกค้าตกแล้ว → ใช้วิธีเรียกที่ร้านเลือกไว้ตอนเรียกไรเดอร์ (buyer_lock_fallback) ต่อ
     *
     * - nearby = ยิงหาไรเดอร์ว่างใกล้ร้านทุกคน · rider = ให้สิทธิ์ไรเดอร์ที่ร้านเลือกรับก่อน (ต้องว่างจริง ไม่งั้นยิงหาทุกคน)
     * - ร้านเลือกไรเดอร์คนเดียวกับที่ลูกค้าล็อก (เพิ่งปฏิเสธ/หมดเวลา) → ยิงหาทุกคนแทน ไม่วนกลับไปหาคนเดิม
     * - ไม่มีค่าที่พักไว้ = โหมดกระจายของระบบตามเดิม · พังต้องไม่ทำให้การกระจายงานล้ม
     */
    private function applyBuyerLockFallback(RiderJob $job): void
    {
        try {
            $fresh = RiderJob::find($job->id);
            $options = $fresh && $fresh->buyer_lock_fallback ? json_decode((string) $fresh->buyer_lock_fallback, true) : null;
            if (! $fresh || ! is_array($options) || ! $fresh->isOpen() || $fresh->dispatch_type === 'locked') {
                return;
            }

            if (($options['pick'] ?? null) === 'rider' && (int) ($options['rider_id'] ?? 0) === (int) $fresh->preferred_rider_id) {
                $options = ['pick' => 'nearby'];
            }

            $fresh->forceFill(['buyer_lock_fallback' => null])->save();
            $this->applyStorePick($fresh, $options);
        } catch (\Throwable $e) {
            Log::warning('RiderDispatch: buyer lock fallback failed (system mode)', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * แจ้งไรเดอร์ที่ผู้ซื้อล็อกเรียก (ครั้งเดียวต่องาน — dispatch_round 0 → 1 ได้คำขอเดียว)
     */
    private function sendLockedOffer(RiderJob $job): void
    {
        $updated = RiderJob::whereKey($job->id)
            ->open()
            ->where('dispatch_type', 'locked')
            ->where('dispatch_round', 0)
            ->update(['dispatch_round' => 1, 'last_dispatched_at' => now()]);

        if ($updated === 0) {
            return;
        }

        $job->refresh();

        $rider = $job->preferred_rider_id ? Rider::find($job->preferred_rider_id) : null;
        if (! $rider) {
            return;
        }

        $seconds = $job->preferred_until ? max(0, (int) now()->diffInSeconds($job->preferred_until, false)) : 0;

        if ($job->preferred_by_role === 'store') {
            // ร้านเลือกไรเดอร์คนนี้เอง → บอกชื่อร้าน (ชื่อจุดรับของ)
            $this->notifier->notifyRiderLockedOffer($rider, $job, $job->pickup_contact_name ?: null, $seconds, true);
        } else {
            $buyer = $job->preferred_by_user_id ? User::find($job->preferred_by_user_id) : null;
            $this->notifier->notifyRiderLockedOffer(
                $rider,
                $job,
                $buyer ? \App\Services\Rider\RiderSocialService::displayName($buyer->name) : null,
                $seconds
            );
        }

        // หมดสิทธิ์แล้วกระจายปกติทันที (ถ้าคิวไม่รัน rider:sweep-pending ทุกนาทีจะทำแทน)
        try {
            CascadeRiderDispatchJob::dispatch($job->id)->delay(($job->preferred_until ?? now())->copy()->addSeconds(2));
        } catch (\Throwable $e) {
            Log::warning('RiderDispatch: cannot queue lock expiry', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }

        Log::info('RiderDispatch: locked offer sent', ['job_id' => $job->id, 'rider_id' => $rider->id]);
    }

    /**
     * ไรเดอร์ที่ผู้ซื้อล็อกเรียกพร้อมรับงานนี้จริงตอนนี้หรือไม่
     *
     * อนุมัติ ไม่ถูกระงับ online พิกัดสด ยินยอมแชร์ตำแหน่ง ไม่มีงานค้าง ไม่ใช่ผู้ซื้อ/ผู้ขาย บัญชีไม่ถูกบล็อก
     * อยู่ในรัศมีสูงสุด วงเงิน COD พอ และผู้ซื้อยังให้หัวใจครบ rider.lock_min_hearts
     */
    private function lockableRider(RiderJob $job, int $riderId, ?int $buyerId): ?Rider
    {
        if ($job->pickup_latitude === null || $job->pickup_longitude === null) {
            return null;
        }

        /** @var Rider|null $rider */
        $rider = Rider::query()
            ->availableForDelivery($this->config)
            ->whereKey($riderId)
            ->whereHas('user', $this->dispatchableUser())
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('rider_jobs as active_jobs')
                    ->whereColumn('active_jobs.rider_id', 'riders.id')
                    ->whereIn('active_jobs.status', RiderJob::ACTIVE_STATUSES)
                    ->whereNull('active_jobs.deleted_at');
            })
            ->first();

        if (! $rider || in_array((int) $rider->user_id, $job->partyUserIds(), true)) {
            return null;
        }

        // แบนกันกับร้าน/ผู้ซื้อ หรือถูกแบนจากแพลตฟอร์ม → ล็อกไม่ได้
        if (app(RiderPartyGuard::class)->isExcluded($job, (int) $rider->user_id)) {
            return null;
        }

        // ผู้ซื้อล็อกต้องเป็นไรเดอร์คนโปรดหรือให้หัวใจครบ (2026-12-20) · ร้านเลือกเอง ($buyerId = null) ไม่ต้องใช้
        if ($buyerId !== null && ! app(\App\Services\Rider\RiderSocialService::class)->buyerMayLock($rider, $buyerId)) {
            return null;
        }

        $distance = DeliveryFeeCalculator::haversineKm(
            (float) $rider->last_latitude,
            (float) $rider->last_longitude,
            (float) $job->pickup_latitude,
            (float) $job->pickup_longitude
        );
        if ($distance > $this->maxDispatchRadius()) {
            return null;
        }

        // วงเงิน COD — กติกาเดียวกับตอนกดรับงาน
        if (round((float) $job->cod_amount, 2) > 0
            && $job->codCreditProblem($rider->walletBalance(), RiderJob::riderHasUnsettledCod((int) $rider->id)) !== null) {
            return null;
        }

        // วงเงินจากเงินประกัน — กติกาเดียวกับตอนกดรับงาน
        if (app(RiderDepositService::class)->jobBlockReason($rider, $job) !== null) {
            return null;
        }

        return $rider;
    }

    /**
     * ไรเดอร์ที่ผู้ซื้อล็อกเรียกจากออเดอร์ (hook riderPreferredRiderId() หรือคอลัมน์ preferred_rider_id)
     */
    private function preferredRiderIdOf(?Model $source): ?int
    {
        if (! $source) {
            return null;
        }

        $value = method_exists($source, 'riderPreferredRiderId')
            ? $source->riderPreferredRiderId()
            : $source->getAttribute('preferred_rider_id');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * เงื่อนไขบัญชีผู้ใช้ของไรเดอร์ที่เสนองานได้ (whereHas เดียว): ไม่ถูกบล็อก
     * + (2026-10-13) ยืนยันตัวตน eKYC แล้วเมื่อเปิด config('ekyc.enforce') — ไรเดอร์ที่ยังไม่ผ่านกดรับงานไม่ได้อยู่แล้ว
     *   (Rider::onlineBlockReason) จึงไม่ต้องแจ้ง/ล็อกเรียกให้เสียโอกาสไรเดอร์คนอื่น
     */
    private function dispatchableUser(): \Closure
    {
        $kycRequired = filter_var(config('ekyc.enforce', true), FILTER_VALIDATE_BOOL);

        return function ($q) use ($kycRequired) {
            $q->whereNull('blocked_at');

            if ($kycRequired) {
                $q->where('kyc_status', 'approved');
            }
        };
    }

    /**
     * รัศมีกระจายงานสูงสุด (กม.)
     */
    private function maxDispatchRadius(): float
    {
        return max(
            $this->config->floatSetting('rider.offer_radius_km'),
            $this->config->floatSetting('rider.max_offer_radius_km')
        );
    }

    // =====================================================
    // เครื่องมือเดิม (คงไว้ให้โค้ดเก่าเรียกได้)
    // =====================================================

    /**
     * คำนวณค่าส่งจากระยะทาง (กม.) — ใช้สูตรเดียวกับ DeliveryFeeCalculator
     */
    public function calculateDeliveryFee(float $distanceKm): float
    {
        return $this->config->quoteForDistance($distanceKm)['total_fee'];
    }

    /**
     * ระยะทางเส้นตรง (กม.) ปัด 2 ตำแหน่ง
     */
    public function calculateDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        return round(DeliveryFeeCalculator::haversineKm($lat1, $lng1, $lat2, $lng2), 2);
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ตรวจ/จัดรูปจุดรับ-ส่งจาก RiderDeliverable
     *
     * @return array{name: string, address: string, latitude: float, longitude: float, phone: ?string, notes: ?string, area: ?string}
     */
    private function normalizePoint(array $point, string $label): array
    {
        $lat = $point['latitude'] ?? null;
        $lng = $point['longitude'] ?? null;

        if (! DeliveryFeeCalculator::isValidCoordinate($lat, $lng)) {
            throw RiderJobException::invalidLocation($label);
        }

        $address = trim((string) ($point['address'] ?? ''));
        $phone = trim((string) ($point['phone'] ?? ''));
        $notes = trim((string) ($point['notes'] ?? ''));
        $area = trim((string) ($point['area'] ?? ''));

        return [
            'name' => mb_substr(trim((string) ($point['name'] ?? '')), 0, 255),
            'address' => $address !== '' ? mb_substr($address, 0, 255) : 'ตามหมุดบนแผนที่',
            'latitude' => round((float) $lat, 8),
            'longitude' => round((float) $lng, 8),
            'phone' => $phone !== '' ? mb_substr($phone, 0, 255) : null,
            'notes' => $notes !== '' ? $notes : null,
            'area' => $area !== '' ? mb_substr($area, 0, 255) : null,
        ];
    }

    /**
     * ใช้ค่าส่งที่ลูกค้าจ่ายจริง (ถ้าออเดอร์บอกมา) เพื่อให้ total_fee ตรงกับใบเสร็จ
     *
     * @param  array<string, mixed>  $quote
     * @return array{base_fee: float, distance_fee: float, total_fee: float, rider_earnings: float, platform_fee: float}
     */
    private function applyChargedFee(Model $source, array $quote): array
    {
        $charged = null;
        if (method_exists($source, 'riderDeliveryFeeCharged')) {
            $value = $source->riderDeliveryFeeCharged();
            $charged = is_numeric($value) ? round((float) $value, 2) : null;
        }

        if ($charged === null || $charged <= 0) {
            return [
                'base_fee' => (float) $quote['base_fee'],
                'distance_fee' => (float) $quote['distance_fee'],
                'total_fee' => (float) $quote['total_fee'],
                'rider_earnings' => (float) $quote['rider_earnings'],
                'platform_fee' => (float) $quote['platform_fee'],
            ];
        }

        $base = round(min((float) $quote['base_fee'], $charged), 2);
        $split = $this->config->split($charged);

        return [
            'base_fee' => $base,
            'distance_fee' => round($charged - $base, 2),
            'total_fee' => $charged,
            'rider_earnings' => $split['rider_earnings'],
            'platform_fee' => $split['platform_fee'],
        ];
    }

    /**
     * ไรเดอร์รอบ 2 (L4): ออเดอร์จ่ายเงินแล้ว + มีค่าส่งที่ล็อกไว้ตอนสั่ง (ผ่านด่านพื้นที่ให้บริการตอนสั่งมาแล้ว)
     */
    private function hasPaidCheckoutSnapshot(Model $source): bool
    {
        if ($source->getAttribute('payment_status') !== 'paid' || ! method_exists($source, 'riderDeliveryFeeCharged')) {
            return false;
        }

        $charged = $source->riderDeliveryFeeCharged();

        return is_numeric($charged) && (float) $charged > 0;
    }

    /**
     * ไรเดอร์รอบ 2: โบนัสที่ร้านจ่าย (ล็อกไว้บนออเดอร์ rider_bonus_amount) + ที่มาของระยะ + เส้นทางถนน → คอลัมน์ของงานใหม่
     *
     * @param  array<string, mixed>  $quote  ผลจาก DeliveryFeeCalculator::quote()
     * @return array{package_weight_kg: ?float, cargo: array<string, mixed>, shop_bonus: float, package_size: string, distance_source: ?string, route_polyline: ?string}
     */
    private function routePricingAttributes(Model $source, array $quote): array
    {
        $bonus = $source->getAttribute('rider_bonus_amount');

        // ของที่ต้องส่ง + น้ำหนัก (2026-12-20) — ไรเดอร์เห็นรายการ/รูป/ป้ายของหนักก่อนกดรับ
        $cargo = app(\App\Services\Rider\RiderCargoService::class)->snapshotFor($source);

        return [
            'package_weight_kg' => $cargo['package_weight_kg'],
            'cargo' => $cargo['cargo'],
            'shop_bonus' => is_numeric($bonus) ? round(max(0.0, (float) $bonus), 2) : 0.0,
            // ขนาดของที่ร้านเลือกตอนเรียกไรเดอร์ (2026-12-16) — ไรเดอร์เห็นก่อนกดรับ
            'package_size' => DeliveryFeeCalculator::normalizePackageSize($source->getAttribute('rider_package_size')),
            'distance_source' => isset($quote['distance_source']) ? mb_substr((string) $quote['distance_source'], 0, 20) : null,
            'route_polyline' => isset($quote['route_polyline']) && is_string($quote['route_polyline']) && $quote['route_polyline'] !== ''
                ? $quote['route_polyline']
                : null,
        ];
    }

    /**
     * user_id ผู้ซื้อของออเดอร์ (ต้องมีอยู่จริงในตาราง users — FK)
     */
    private function resolveCustomerId(Model $source): ?int
    {
        $id = null;

        if (method_exists($source, 'riderCustomerUserId')) {
            $id = $source->riderCustomerUserId();
        }

        if (! $id) {
            foreach (['buyer_id', 'user_id', 'customer_id'] as $column) {
                $value = $source->getAttribute($column);
                if (is_numeric($value) && (int) $value > 0) {
                    $id = (int) $value;
                    break;
                }
            }
        }

        if (! $id) {
            return null;
        }

        return User::whereKey((int) $id)->exists() ? (int) $id : null;
    }

    /**
     * ไรเดอร์ที่กดปฏิเสธงานนี้แล้ว (ไม่แจ้งซ้ำ)
     *
     * @return array<int, int>
     */
    private function rejectedRiderIds(RiderJob $job): array
    {
        $ids = [];
        foreach ($job->dispatch_attempts ?? [] as $attempt) {
            if (in_array($attempt['status'] ?? null, ['rejected', 'expired'], true) && isset($attempt['rider_id'])) {
                $ids[] = (int) $attempt['rider_id'];
            }
        }

        return $ids;
    }
}
