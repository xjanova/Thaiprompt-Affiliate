<?php

namespace App\Services\Rider;

use App\Exceptions\RiderJobException;
use App\Models\FreshMarketOrder;
use App\Models\Order;
use App\Models\RiderJob;
use App\Models\User;
use App\Services\DeliveryFeeCalculator;
use App\Services\RiderDispatchService;
use App\Services\RiderNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ขนาดของ + โบนัสรายออเดอร์ที่ผู้ส่ง (ร้าน) เติมเอง (2026-12-16)
 *
 * เจ้าของ: "ถ้าเป็นของชิ้นใหญ่ ผู้ให้ส่งต้องกดเพิ่มโบนัสให้เอง ไม่งั้นอาจไม่มีไรเดอร์รับงาน"
 *
 * - ร้านเลือกขนาดของ (small|medium|large) + ตั้งโบนัสตอนเรียกไรเดอร์ (prepareSource) → คัดลอกลงงานตอนสร้าง
 * - ระหว่างรอไรเดอร์ ร้านกด "เพิ่มโบนัส" ได้ (boost) → งานถูกกระจายใหม่ แจ้งไรเดอร์ในรัศมีทุกคนด้วยรายได้ใหม่
 * - รอเกิน rider.boost_nudge_minutes แล้วยังไม่มีคนรับ → แจ้งร้านครั้งเดียว (nudgeIfWaiting · ผ่านแจ้งเตือนในแอป ไม่ใช่ LINE)
 *
 * เงินโบนัส: เขียนลงช่องเดิม — ออเดอร์ rider_bonus_amount + งาน shop_bonus
 * → ไรเดอร์ได้เต็มผ่าน RiderEarningService · หักจากรายได้ร้านตอนแบ่งเงิน (เฉพาะออเดอร์เงินพัก settlement_deferred)
 * ออเดอร์ที่ไม่ใช่เงินพักไม่มีทางหักเงินร้าน → ห้ามเพิ่มโบนัส (ไม่งั้นแพลตฟอร์มต้องออกแทน)
 *
 * เพดานโบนัสรวม = min(rider.max_order_bonus, รายได้สุทธิของร้านจากออเดอร์ − ค่าส่งที่ร้านออกให้) · ลดโบนัสต่ำกว่าเดิมไม่ได้
 */
class RiderSenderBoostService
{
    public function __construct(
        private readonly DeliveryFeeCalculator $fees,
        private readonly RiderNotificationService $notifier,
    ) {}

    // =====================================================
    // ก่อนสร้างงาน (ร้านกดเรียกไรเดอร์ / กดพร้อมส่ง)
    // =====================================================

    /**
     * บันทึกขนาดของ + โบนัส + น้ำหนักที่ร้านเลือกลงออเดอร์ ก่อน RiderDispatchService::createJobForSource
     *
     * ของหนัก (2026-12-20): น้ำหนัก = max(จากสินค้า, ที่ร้านกรอก) เกิน rider.weight_free_kg
     *   → โบนัสรวมต้องไม่ต่ำกว่าค่าของหนัก (required_bonus) — ไรเดอร์ได้เต็ม หักจากรายได้ร้านตอนแบ่งเงิน
     *   - ร้านส่งโบนัสมาต่ำกว่า = ปฏิเสธ (HEAVY_SURCHARGE_REQUIRED) ให้หน้าจอเตือน
     *   - ไม่ส่งโบนัสมาเลย (ช่องทางเก่า) = ตั้งค่าของหนักให้อัตโนมัติ (ไรเดอร์ต้องได้ค่าของหนักเสมอ)
     *   - ออเดอร์ที่ไม่ใช่เงินพัก (หักเงินร้านไม่ได้) = เตือนอย่างเดียว ไม่บังคับ
     *
     * @param  string|null  $size  null = ไม่เปลี่ยน
     * @param  float|null  $bonus  โบนัสรวมที่ต้องการ (บาท) · null = ไม่เปลี่ยน
     * @param  float|null  $weightKg  น้ำหนักรวมที่ร้านกรอก/ยืนยัน (กก.) · null = ใช้น้ำหนักจากสินค้า/ที่กรอกไว้เดิม
     *
     * @throws RiderJobException
     */
    public function prepareSource(Order|FreshMarketOrder $source, ?string $size, ?float $bonus, ?float $weightKg = null): void
    {
        DB::transaction(function () use ($source, $size, $bonus, $weightKg) {
            /** @var Order|FreshMarketOrder $locked */
            $locked = $source->newQuery()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();

            if ($size !== null) {
                $locked->rider_package_size = DeliveryFeeCalculator::normalizePackageSize($size);
            }

            if ($weightKg !== null) {
                if ($weightKg < 0 || $weightKg > RiderCargoService::MAX_INPUT_KG) {
                    throw RiderJobException::boostNotAllowed('น้ำหนักต้องอยู่ระหว่าง 0 – '.RiderCargoService::MAX_INPUT_KG.' กก.', 422);
                }
                $locked->rider_package_weight_kg = $weightKg > 0 ? round($weightKg, 2) : null;
            }

            // ค่าของหนักที่ร้านต้องจ่ายให้ไรเดอร์ (บังคับเฉพาะออเดอร์เงินพักที่หักเงินร้านได้)
            $required = 0.0;
            if ($this->canBoostSource($locked)) {
                $rule = $this->fees->weightRule($this->cargo()->resolveWeight($locked));
                $required = (float) $rule['required_bonus'];

                if ($required > 0) {
                    $current = round(max(0.0, (float) $locked->rider_bonus_amount), 2);

                    if ($bonus === null) {
                        $bonus = $current >= $required ? null : $required;
                    } elseif (round($bonus, 2) < $required) {
                        throw RiderJobException::heavySurchargeRequired($rule);
                    }

                    // รายได้ร้านจากออเดอร์นี้ไม่พอจ่ายค่าของหนัก → บอกชัด ๆ (ไม่ใช่ "โบนัสเกินเพดาน" ทั่วไป)
                    $max = $this->maxBonusFor($locked, $current, $required);
                    if ($max < $required) {
                        throw RiderJobException::heavySurchargeRequired($rule, $max);
                    }
                }
            }

            if ($bonus !== null) {
                $target = $this->resolveTargetBonus($locked, $bonus, null, $required);
                $locked->rider_bonus_amount = $target;
            }

            if ($locked->isDirty()) {
                $locked->save();
            }

            $source->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * ออเดอร์นี้มีเรื่องเงินที่ร้านต้องตัดสินใจเองก่อนเรียกไรเดอร์ไหม (2026-12-25)
     *
     * ของหนักที่ยังไม่ได้ตั้งค่าของหนัก = ใช่ → ระบบห้ามเรียกไรเดอร์ล่วงหน้าให้เอง (จะหักเงินร้านโดยร้านไม่รู้)
     */
    public function needsShopDecision(Order|FreshMarketOrder $source): bool
    {
        if (! $this->canBoostSource($source)) {
            return false;
        }

        $required = (float) $this->fees->weightRule($this->cargo()->resolveWeight($source))['required_bonus'];

        return $required > 0 && round(max(0.0, (float) $source->rider_bonus_amount), 2) < $required;
    }

    /**
     * บันทึกขนาด/โบนัสลงออเดอร์ แล้วสร้างงาน — สร้างงานไม่สำเร็จ (นอกพื้นที่ ฯลฯ) = คืนค่าเดิมให้ออเดอร์
     * (ไม่ให้โบนัสค้างบนออเดอร์ที่ไม่มีงาน แล้วไปหักรายได้ร้านทีหลัง)
     *
     * @template T
     *
     * @param  callable(): T  $createJob
     * @return T
     *
     * @throws RiderJobException
     */
    public function prepareThen(Order|FreshMarketOrder $source, ?string $size, ?float $bonus, callable $createJob, ?float $weightKg = null): mixed
    {
        $before = [
            'rider_package_size' => $source->getRawOriginal('rider_package_size'),
            'rider_bonus_amount' => $source->getRawOriginal('rider_bonus_amount'),
            'rider_package_weight_kg' => $source->getRawOriginal('rider_package_weight_kg'),
        ];

        $this->prepareSource($source, $size, $bonus, $weightKg);

        try {
            return $createJob();
        } catch (\Throwable $e) {
            // ค่าของหนักอาจถูกตั้งให้อัตโนมัติแม้ร้านไม่ได้ส่งโบนัส → คืนค่าเดิมทุกครั้งที่สร้างงานไม่สำเร็จ
            $source->newQuery()->whereKey($source->getKey())->update($before);
            $source->forceFill($before)->syncOriginal();

            throw $e;
        }
    }

    /**
     * อ่านน้ำหนักที่ร้านกรอกจากคำขอ (package_weight_kg) — ว่าง/ไม่ใช่ตัวเลข = null (ใช้น้ำหนักจากสินค้า)
     *
     * @param  array<string, mixed>  $data
     */
    public static function weightFrom(array $data): ?float
    {
        $value = $data['package_weight_kg'] ?? null;

        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    // =====================================================
    // ระหว่างรอไรเดอร์
    // =====================================================

    /**
     * ร้านเพิ่มโบนัส/เปลี่ยนขนาดของ ระหว่างที่งานยังไม่มีไรเดอร์รับ → กระจายงานใหม่
     *
     * กดซ้ำด้วยค่าเดิม = ไม่ทำอะไร (ไม่กระจายซ้ำ ไม่ error) — ปลอดภัยกับการกดสองครั้ง
     *
     * @param  float|null  $bonus  โบนัสรวมใหม่ (บาท) ต้องไม่ต่ำกว่าเดิม · null = ไม่เปลี่ยน
     *
     * @throws RiderJobException
     */
    public function boost(RiderJob $job, User $actor, ?string $size, ?float $bonus): RiderJob
    {
        if ($size === null && $bonus === null) {
            throw RiderJobException::boostNotAllowed('กรุณาระบุโบนัสหรือขนาดของ', 422);
        }

        $changed = DB::transaction(function () use ($job, $actor, $size, $bonus) {
            $source = $job->deliverableSource();
            if (! $source instanceof Order && ! $source instanceof FreshMarketOrder) {
                throw RiderJobException::boostNotAllowed('งานนี้ไม่ได้มาจากออเดอร์ร้านค้า จึงเพิ่มโบนัสไม่ได้', 422);
            }

            if (! in_array((int) $actor->id, $this->senderUserIds($source), true)) {
                throw RiderJobException::boostNotAllowed('เฉพาะร้านผู้ส่งของออเดอร์นี้เท่านั้นที่เพิ่มโบนัสได้', 403);
            }

            // ล็อกออเดอร์ก่อนงาน (ลำดับเดียวกับ RiderDispatchService::accept — กัน deadlock)
            /** @var Order|FreshMarketOrder $lockedSource */
            $lockedSource = $source->newQuery()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();
            /** @var RiderJob $locked */
            $locked = RiderJob::whereKey($job->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending' || $locked->rider_id !== null) {
                throw RiderJobException::boostNotAllowed('มีไรเดอร์รับงานนี้แล้ว หรืองานปิดไปแล้ว จึงเพิ่มโบนัสไม่ได้');
            }

            $newSize = $size !== null ? DeliveryFeeCalculator::normalizePackageSize($size) : $this->packageSizeOf($locked);
            $currentBonus = round(max(0.0, (float) $locked->shop_bonus, (float) $lockedSource->rider_bonus_amount), 2);
            $newBonus = $bonus !== null ? $this->resolveTargetBonus($lockedSource, $bonus, $currentBonus) : $currentBonus;

            $sizeChanged = $newSize !== $this->packageSizeOf($locked);
            $bonusRaised = $newBonus > $currentBonus;

            if (! $sizeChanged && ! $bonusRaised) {
                return false; // กดซ้ำด้วยค่าเดิม
            }

            $lockedSource->rider_package_size = $newSize;
            $lockedSource->rider_bonus_amount = $newBonus;
            $lockedSource->save();

            $attributes = ['package_size' => $newSize, 'shop_bonus' => $newBonus];
            if ($bonusRaised) {
                // แบบประกาศ: ไรเดอร์ที่เคยได้แจ้งได้แจ้งใหม่ด้วยรายได้ใหม่ (คนที่กดปฏิเสธไว้ยังถูกข้ามตาม dispatch_attempts)
                if (! in_array($locked->dispatch_type, ['cascade', 'locked'], true)) {
                    $attributes['candidate_riders'] = [];
                }
                $attributes['bonus_raised_at'] = now();
                $attributes['bonus_raise_count'] = (int) $locked->bonus_raise_count + 1;
            }

            $locked->forceFill($attributes)->save();

            Log::info('RiderBoost: sender updated job', [
                'job_id' => $locked->id,
                'actor_id' => $actor->id,
                'package_size' => $newSize,
                'bonus_from' => $currentBonus,
                'bonus_to' => $newBonus,
            ]);

            return $bonusRaised;
        });

        $job->refresh();

        if ($changed) {
            $this->redispatchAfterCommit((int) $job->id);
        }

        return $job;
    }

    /**
     * รอไรเดอร์นานเกิน rider.boost_nudge_minutes → แจ้งร้านให้เพิ่มโบนัส (ครั้งเดียวต่องาน)
     *
     * แจ้งผ่านกล่องแจ้งเตือน + push ของแอปเท่านั้น (ไม่ส่ง LINE — โควต้า push 300/เดือน)
     * ไม่แจ้งถ้าออเดอร์ไม่ใช่เงินพัก หรือโบนัสชนเพดานแล้ว (ร้านเพิ่มไม่ได้อยู่ดี)
     */
    public function nudgeIfWaiting(RiderJob $job): bool
    {
        if ($job->status !== 'pending' || $job->rider_id !== null || $job->boost_nudged_at !== null) {
            return false;
        }

        $minutes = $this->fees->intSetting('rider.boost_nudge_minutes');
        if ($minutes <= 0) {
            return false;
        }

        $startedAt = $job->searchStartedAt();
        if ($startedAt === null || $startedAt->gt(now()->subMinutes($minutes))) {
            return false;
        }

        // ตั้งธงแบบ atomic ก่อนแจ้ง → sweep ซ้อนกันไม่แจ้งซ้ำ · งานที่เพิ่มโบนัสไม่ได้ก็ตั้งธง (ไม่ต้องตรวจซ้ำทุกนาที)
        $claimed = RiderJob::whereKey($job->id)
            ->where('status', 'pending')
            ->whereNull('rider_id')
            ->whereNull('boost_nudged_at')
            ->update(['boost_nudged_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        $job->boost_nudged_at = now();

        $source = $job->deliverableSource();
        if (! $source instanceof Order && ! $source instanceof FreshMarketOrder) {
            return false;
        }

        $current = round(max(0.0, (float) $job->shop_bonus, (float) $source->rider_bonus_amount), 2);
        if (! $this->canBoostSource($source) || $this->maxBonusFor($source, $current) <= $current) {
            return false; // ร้านเพิ่มโบนัสไม่ได้อยู่ดี → ไม่รบกวน
        }

        $sellers = $this->senderUserIds($source);
        if ($sellers === []) {
            return true;
        }

        $hint = $this->fees->sizeBonusHint($this->packageSizeOf($job));
        $suggest = $hint > $current ? ' แนะนำโบนัส ฿'.number_format($hint, 0) : '';

        $this->notifier->notifyUsers(
            $sellers,
            'delivery_update',
            'ยังไม่มีไรเดอร์รับงาน',
            "งาน #{$job->job_number} รอไรเดอร์มา {$minutes} นาทีแล้ว ลองกดเพิ่มโบนัสให้ไรเดอร์ เพื่อให้มีคนรับเร็วขึ้น{$suggest}",
            [
                'type' => 'delivery_update',
                'event' => 'boost_suggest',
                'job_id' => (int) $job->id,
                'source' => RiderNotificationService::sourceKey($job),
                'order_id' => (int) $job->source_id,
                'role' => 'seller',
                'screen' => 'merchant-order',
            ],
            null,
            'high',
        );

        return true;
    }

    // =====================================================
    // ข้อมูลให้หน้าจอร้าน
    // =====================================================

    /**
     * ตัวเลือกขนาด/โบนัสสำหรับหน้าออเดอร์ของร้าน (ทั้งก่อนเรียกไรเดอร์ และระหว่างรอ)
     *
     * job_open = มีงานรอไรเดอร์อยู่ (แอปแสดงปุ่ม "เพิ่มโบนัส") · false + ไม่มีงาน = เลือกขนาด/โบนัสตอนเรียกไรเดอร์
     *
     * @return array{package_size: string, package_size_text: string, current_bonus: float, max_bonus: float, can_boost: bool, boost_reason: ?string, job_open: bool, sizes: array<int, array{value: string, label: string, suggested_bonus: float}>, bonus_raise_count: int, weight: array<string, mixed>}
     */
    public function optionsFor(Order|FreshMarketOrder $source, ?RiderJob $job = null): array
    {
        $size = $job !== null ? $this->packageSizeOf($job) : DeliveryFeeCalculator::normalizePackageSize($source->rider_package_size);
        $current = round(max(0.0, (float) ($job?->shop_bonus ?? 0), (float) $source->rider_bonus_amount), 2);

        $reason = null;
        if (! $this->canBoostSource($source)) {
            $reason = 'ออเดอร์นี้ไม่ได้ส่งด้วยไรเดอร์แบบชำระล่วงหน้า จึงเพิ่มโบนัสไม่ได้';
        } elseif ($job !== null && ($job->status !== 'pending' || $job->rider_id !== null)) {
            $reason = 'มีไรเดอร์รับงานแล้ว';
        }

        // น้ำหนักของ + ค่าของหนักที่ต้องจ่าย (2026-12-20) — หน้าจอร้านเตือน + เติมโบนัสขั้นต่ำให้
        $weight = $this->cargo()->shopQuote($source);
        // บังคับค่าของหนักเฉพาะออเดอร์ที่หักเงินร้านได้ (เงินพัก) — ที่เหลือเตือนอย่างเดียว
        $enforceable = $this->canBoostSource($source);
        $weight['enforceable'] = $enforceable;
        $weight['enforced'] = $enforceable && (float) $weight['required_bonus'] > 0;
        // งบโบนัสจากรายได้ร้าน (บาทเต็ม) — หน้าจอใช้เช็คว่าน้ำหนักที่ร้านกรอกใหม่ยังจ่ายค่าของหนักไหวไหม
        //   ไม่ไหว = server ปฏิเสธ HEAVY_SURCHARGE_REQUIRED อยู่แล้ว → บอกร้านก่อนกดเรียก
        $weight['budget_max'] = $enforceable ? round(max($current, floor($this->shopBudget($source))), 2) : null;
        $weight['blocked_text'] = $weight['enforced'] && $current < (float) $weight['required_bonus'] && (float) $weight['budget_max'] < (float) $weight['required_bonus']
            ? RiderJobException::heavySurchargeRequired($weight, (float) $weight['budget_max'])->getMessage()
            : null;

        $max = $reason === null ? $this->maxBonusFor($source, $current, (float) $weight['required_bonus']) : $current;

        // โบนัสที่ตั้งใหม่ต้องถึง ฿10 (resolveTargetBonus) — เพดานต่ำกว่านั้น = ตั้งเพิ่มไม่ได้จริง
        //   ถ้ายังเปิดช่องไว้ หน้าเว็บ/แอปเติมโบนัสแนะนำ (≤ เพดาน เช่น ฿7) แล้วกดเรียกไรเดอร์ไม่ผ่าน 422 วนซ้ำ
        if ($reason === null && $max > $current && $max < \App\Services\ShippingService::MIN_CHARGE_FEE) {
            $reason = 'รายได้ร้านจากออเดอร์นี้ไม่พอให้โบนัสขั้นต่ำ ฿'.number_format(\App\Services\ShippingService::MIN_CHARGE_FEE, 0).' เรียกไรเดอร์ได้ตามปกติโดยไม่ต้องเพิ่มโบนัส';
            $max = $current;
        }

        $sizes = [];
        foreach (DeliveryFeeCalculator::PACKAGE_SIZES as $value => $label) {
            $sizes[] = ['value' => $value, 'label' => $label, 'suggested_bonus' => $this->fees->sizeBonusHint($value)];
        }

        return [
            'package_size' => $size,
            'package_size_text' => DeliveryFeeCalculator::packageSizeLabel($size),
            'current_bonus' => $current,
            'max_bonus' => $max,
            'can_boost' => $reason === null && $max > $current,
            'boost_reason' => $reason ?? ($max <= $current ? 'โบนัสถึงเพดานของออเดอร์นี้แล้ว' : null),
            'job_open' => $job !== null && $job->isOpen(),
            'sizes' => $sizes,
            'bonus_raise_count' => (int) ($job?->bonus_raise_count ?? 0),
            'weight' => $weight,
        ];
    }

    /**
     * อ่าน package_size / rider_bonus จากคำขอ (ว่าง = ไม่เปลี่ยน)
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?float}
     */
    public static function inputFrom(array $data): array
    {
        $size = isset($data['package_size']) && is_string($data['package_size']) && $data['package_size'] !== ''
            ? $data['package_size']
            : null;
        $bonus = isset($data['rider_bonus']) && is_numeric($data['rider_bonus']) ? (float) $data['rider_bonus'] : null;

        return [$size, $bonus];
    }

    // =====================================================
    // กติกาเงิน
    // =====================================================

    /**
     * เพิ่มโบนัสให้ออเดอร์นี้ได้หรือไม่ — ต้องเป็นออเดอร์ไรเดอร์แบบเงินพัก (หักเงินร้านตอนแบ่งเงินได้)
     */
    public function canBoostSource(Order|FreshMarketOrder $source): bool
    {
        if (! (bool) $source->settlement_deferred) {
            return false;
        }

        return $source instanceof Order ? $source->isRiderDelivery() : $source->delivery_type === 'rider';
    }

    /**
     * โบนัสรวมสูงสุดที่ตั้งได้ = min(เพดานต่อออเดอร์, รายได้สุทธิร้าน − ต้นทุนไรเดอร์อื่นที่ร้านออก) · ไม่ต่ำกว่าโบนัสปัจจุบัน
     *
     * @param  float  $required  ค่าของหนักที่ต้องจ่าย (2026-12-20) — เพดานต่อออเดอร์ขยายให้ถึงยอดนี้ (ยังไม่เกินรายได้ร้าน)
     */
    public function maxBonusFor(Order|FreshMarketOrder $source, float $current = 0.0, float $required = 0.0): float
    {
        $budget = $this->shopBudget($source);
        $max = floor(min(max($this->fees->maxOrderBonus(), $required), $budget));

        return round(max($current, $max), 2);
    }

    /**
     * งบที่ร้านจ่ายโบนัสได้จากออเดอร์นี้ (บาท) — สูตรเดียวกับที่หักตอนแบ่งเงิน
     * (OrderDistributionService::riderCostsFor / FreshMarketService::sellerNetAfterRiderCosts) ไม่รวมโบนัส
     */
    public function shopBudget(Order|FreshMarketOrder $source): float
    {
        $net = round(max(0.0, (float) $source->seller_earning), 2);
        $costs = round(max(0.0, (float) $source->delivery_subsidy_amount), 2);

        if ($source instanceof Order && ($source->discount_funded_by ?? null) === 'store') {
            $costs += round(max(0.0, (float) $source->shipping_discount), 2);
        }

        return round(max(0.0, $net - $costs), 2);
    }

    /**
     * user_id ของผู้ส่ง (ร้าน) ของออเดอร์ — ไม่รวมผู้ซื้อ
     *
     * @return array<int, int>
     */
    public function senderUserIds(Order|FreshMarketOrder $source): array
    {
        if ($source instanceof Order) {
            return array_values(array_filter($source->sellerIds(), fn (int $id) => $id !== (int) $source->user_id));
        }

        $sellerUserId = (int) ($source->seller?->user_id ?? 0);

        return $sellerUserId > 0 && $sellerUserId !== (int) $source->buyer_id ? [$sellerUserId] : [];
    }

    /**
     * ตรวจโบนัสรวมที่ขอ → ค่าที่บันทึกได้ (ทศนิยม 2 ตำแหน่ง)
     *
     * @throws RiderJobException
     */
    private function resolveTargetBonus(Order|FreshMarketOrder $source, float $bonus, ?float $current = null, float $required = 0.0): float
    {
        $current ??= round(max(0.0, (float) $source->rider_bonus_amount), 2);
        $target = round($bonus, 2);

        if ($target < 0) {
            throw RiderJobException::boostNotAllowed('โบนัสต้องไม่ติดลบ', 422);
        }

        if ($target < $current) {
            throw RiderJobException::boostNotAllowed('ลดโบนัสให้ต่ำกว่าเดิม (฿'.number_format($current, 0).') ไม่ได้', 422);
        }

        if ($target === $current) {
            return $current;
        }

        // 2026-12-19 เจ้าของ: เงินที่ร้านตั้งเริ่มที่ ฿10 — เพิ่มโบนัสแล้วยอดรวมต้องถึง ฿10
        // (โบนัสเดิมที่ต่ำกว่านี้จากค่าประจำร้านยังคงไว้ได้ — ตรวจเฉพาะตอนเปลี่ยนยอด)
        if ($target < \App\Services\ShippingService::MIN_CHARGE_FEE) {
            throw RiderJobException::boostNotAllowed('ให้โบนัสไรเดอร์เริ่มที่ ฿'.\App\Services\ShippingService::MIN_CHARGE_FEE.' (ใส่ 0 ถ้าไม่ให้)', 422);
        }

        if (! $this->canBoostSource($source)) {
            throw RiderJobException::boostNotAllowed('ออเดอร์นี้ไม่ได้ส่งด้วยไรเดอร์แบบชำระล่วงหน้า จึงเพิ่มโบนัสไม่ได้', 422);
        }

        $max = $this->maxBonusFor($source, $current, $required);
        if ($target > $max) {
            throw RiderJobException::bonusOverLimit($max);
        }

        return $target;
    }

    private function cargo(): RiderCargoService
    {
        return app(RiderCargoService::class);
    }

    private function packageSizeOf(RiderJob $job): string
    {
        return DeliveryFeeCalculator::normalizePackageSize($job->package_size);
    }

    /**
     * แจ้งไรเดอร์ใหม่หลัง commit (ไรเดอร์เห็นรายได้ใหม่ทันที)
     */
    private function redispatchAfterCommit(int $jobId): void
    {
        $run = function () use ($jobId) {
            try {
                $fresh = RiderJob::find($jobId);
                if (! $fresh || ! $fresh->isOpen()) {
                    return;
                }

                // กระจายแบบประกาศ (รวมงานที่ส่งแอดมินแล้ว) → แจ้งไรเดอร์ในรัศมีปัจจุบันทุกคนใหม่ (ไม่หดรัศมีกลับไปค่าตั้งต้น)
                // เสนอทีละคน / ผู้ซื้อล็อกไรเดอร์ = ไม่แทรกคิวเดิม — คนถัดไปที่ระบบเสนอจะเห็นรายได้ใหม่เอง
                if (in_array($fresh->dispatch_type, ['cascade', 'locked'], true)) {
                    return;
                }

                $radius = max(
                    (float) $fresh->dispatch_radius_km,
                    $this->fees->floatSetting('rider.offer_radius_km'),
                );
                app(RiderDispatchService::class)->broadcast($fresh, $radius);
            } catch (\Throwable $e) {
                Log::error('RiderBoost: redispatch failed (sweep will retry)', ['job_id' => $jobId, 'error' => $e->getMessage()]);
            }
        };

        try {
            DB::afterCommit($run);
        } catch (\RuntimeException) {
            $run();
        }
    }
}
