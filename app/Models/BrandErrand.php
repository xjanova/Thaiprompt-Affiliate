<?php

namespace App\Models;

use App\Contracts\RiderDeliverable;
use App\Exceptions\RiderJobException;
use App\Services\BrandErrandService;
use App\Services\DeliveryFeeCalculator;
use App\Support\ErrandItemRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * ฝากซื้อจากสาขาแบรนด์ — ไรเดอร์ออกเงินซื้อก่อน ผู้ซื้อจ่ายเต็มเข้าระบบ เงินพักไว้จนส่งถึงมือ
 *
 * สถานะ: searching → accepted → priced → buying → delivering → completed
 *        ทางแยก: cancelled (คืนเงินแล้ว) · review (ส่งไม่สำเร็จหลังซื้อของแล้ว รอแอดมินตัดสิน)
 *
 * เงินทุกขั้นอยู่ที่ BrandErrandService — โมเดลนี้แค่ขยับสถานะตามงานไรเดอร์
 *
 * @property int $id
 * @property string $order_number
 * @property string $status
 * @property float|null $item_price ราคาหน้าร้านทุกรายการรวมกัน
 * @property float $service_fee ค่าหิ้วที่ไรเดอร์ตั้ง (ยอดที่ลูกค้าจ่าย)
 * @property float $service_fee_platform ส่วนของระบบในค่าหิ้ว (ล็อกตอนแจ้งราคา)
 * @property array<int, array{name: string, qty: int, note: ?string}> $items
 */
class BrandErrand extends Model implements RiderDeliverable
{
    public const JOB_TYPE = 'brand_errand';

    public const STATUS_SEARCHING = 'searching';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_PRICED = 'priced';

    public const STATUS_BUYING = 'buying';

    public const STATUS_DELIVERING = 'delivering';

    public const STATUS_REVIEW = 'review';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const TERMINAL_STATUSES = [self::STATUS_COMPLETED, self::STATUS_CANCELLED];

    /** ก่อนไรเดอร์ถือของ */
    public const BEFORE_PICKUP_STATUSES = [self::STATUS_SEARCHING, self::STATUS_ACCEPTED, self::STATUS_PRICED, self::STATUS_BUYING];

    public const STATUS_TEXT = [
        self::STATUS_SEARCHING => 'กำลังหาไรเดอร์',
        self::STATUS_ACCEPTED => 'ไรเดอร์รับงานแล้ว รอแจ้งราคา',
        self::STATUS_PRICED => 'รอคุณยืนยันราคา',
        self::STATUS_BUYING => 'ไรเดอร์กำลังซื้อของ',
        self::STATUS_DELIVERING => 'ไรเดอร์กำลังไปส่ง',
        self::STATUS_REVIEW => 'ส่งไม่สำเร็จ ทีมงานกำลังตรวจสอบ',
        self::STATUS_COMPLETED => 'ส่งถึงแล้ว',
        self::STATUS_CANCELLED => 'ยกเลิกแล้ว',
    ];

    protected $table = 'brand_errands';

    protected $guarded = ['id'];

    protected $casts = [
        'items' => 'array',
        'delivery_latitude' => 'float',
        'delivery_longitude' => 'float',
        'budget_amount' => 'float',
        'trip_km' => 'float',
        'detour_km' => 'float',
        'trip_fee' => 'float',
        'detour_fee' => 'float',
        'delivery_fee' => 'float',
        'rider_bonus_amount' => 'float',
        'paid_amount' => 'float',
        'item_price' => 'float',
        'service_fee' => 'float',
        'service_fee_platform' => 'float',
        'rider_compensation' => 'float',
        'refunded_amount' => 'float',
        'rider_start_km' => 'float',
        'accepted_at' => 'datetime',
        'priced_at' => 'datetime',
        'approved_at' => 'datetime',
        'picked_up_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'stuck_alerted_at' => 'datetime',
    ];

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(ShopBrand::class, 'shop_brand_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ShopBrandBranch::class, 'shop_brand_branch_id');
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class, 'rider_id');
    }

    public function riderJob(): BelongsTo
    {
        return $this->belongsTo(RiderJob::class, 'rider_job_id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function getStatusTextAttribute(): string
    {
        return self::STATUS_TEXT[$this->status] ?? 'ไม่ทราบสถานะ';
    }

    /**
     * เงินที่ไรเดอร์ได้คืนจากงบ = ราคาหน้าร้าน + ค่าหิ้ว
     */
    public function goodsTotal(): float
    {
        return round((float) $this->item_price + (float) $this->service_fee, 2);
    }

    /**
     * ค่าหิ้วที่ไรเดอร์ได้จริง (หลังหักส่วนของระบบ)
     */
    public function riderServiceFee(): float
    {
        return round(max(0.0, (float) $this->service_fee - (float) $this->service_fee_platform), 2);
    }

    /**
     * ชื่อสาขาที่แสดง เช่น "KFC เซ็นทรัลเวิลด์"
     */
    public function branchName(): string
    {
        $branch = $this->branch;

        return trim(($this->brand?->name ?? '').' '.($branch?->label ?: ($branch?->landmark ?: $branch?->district)));
    }

    /**
     * รายการของแบบสั้น เช่น "ไก่ทอด x2 (น่อง), โค้ก x1"
     */
    public function itemsText(): string
    {
        return collect($this->items)
            ->map(fn (array $i) => $i['name'].' x'.$i['qty'].(! empty($i['note']) ? ' ('.$i['note'].')' : ''))
            ->implode(', ');
    }

    /**
     * ข้อมูลฝากซื้อที่แอปไรเดอร์ใช้ (แนบใน RiderJob::toApiDetail)
     *
     * @return array<string, mixed>
     */
    public function riderPayload(bool $isMine): array
    {
        return [
            'status' => $this->status,
            'status_text' => $this->status === self::STATUS_PRICED ? 'รอลูกค้ายืนยันราคา' : $this->status_text,
            'items' => $this->items,
            'buyer_note' => $isMine ? $this->buyer_note : null,
            'budget' => $this->budget_amount,
            'item_price' => $this->item_price,
            'service_fee' => (float) $this->service_fee,
            // ค่าหิ้วที่เข้ากระเป๋าไรเดอร์จริง + อัตราที่ใช้ตอนนี้ (แอปคำนวณตัวอย่างตอนพิมพ์)
            'service_fee_net' => $this->riderServiceFee(),
            'service_fee_share_percent' => app(DeliveryFeeCalculator::class)->split(100)['rider_earnings'],
            'tip' => $this->rider_bonus_amount,
            'can_set_price' => $isMine && in_array($this->status, [self::STATUS_ACCEPTED, self::STATUS_PRICED], true),
            'can_report_unavailable' => $isMine && in_array($this->status, [self::STATUS_ACCEPTED, self::STATUS_PRICED, self::STATUS_BUYING], true),
            'can_pick_up' => $isMine && $this->status === self::STATUS_BUYING,
        ];
    }

    // =====================================================
    // RiderDeliverable
    // =====================================================

    public function riderPickupPoint(): array
    {
        $branch = $this->branch;

        return [
            'name' => $this->branchName(),
            'address' => implode(' ', array_filter([$this->branchName(), $branch?->district, $branch?->province])),
            'latitude' => (float) ($branch?->latitude ?? 0),
            'longitude' => (float) ($branch?->longitude ?? 0),
            'phone' => null,
            'notes' => 'ซื้อแทนลูกค้า: แจ้งราคาหน้าร้านกับค่าหิ้วก่อน รอลูกค้ายืนยัน แล้วค่อยซื้อ และถ่ายรูปใบเสร็จตอนกดรับของ '.ErrandItemRules::NOTICE,
        ];
    }

    public function riderDropoffPoint(): array
    {
        return [
            'name' => $this->buyer?->name ?? 'ผู้ซื้อ',
            'address' => $this->delivery_address,
            'latitude' => (float) $this->delivery_latitude,
            'longitude' => (float) $this->delivery_longitude,
            'phone' => $this->buyer?->phone,
            'notes' => $this->buyer_note,
        ];
    }

    /** ผู้ซื้อจ่ายเข้าระบบครบก่อนเสมอ */
    public function riderCodAmount(): float
    {
        return 0.0;
    }

    public function riderDeliveryFeeCharged(): ?float
    {
        return $this->delivery_fee;
    }

    public function riderCustomerUserId(): ?int
    {
        return (int) $this->buyer_id;
    }

    /**
     * ไรเดอร์เห็นก่อนกดรับ: ต้องสำรองจ่ายเท่าไร (เลือกไม่รับงานมูลค่าสูงได้)
     */
    public function riderItemsSummary(): string
    {
        $text = 'ฝากซื้อ (สำรองจ่ายไม่เกิน ฿'.number_format($this->budget_amount).'): '.$this->itemsText();

        return mb_strlen($text) > 250 ? mb_substr($text, 0, 247).'...' : $text;
    }

    public function riderPartyUserIds(): array
    {
        return [(int) $this->buyer_id];
    }

    public function riderCanDispatch(): bool
    {
        return $this->status === self::STATUS_SEARCHING && $this->escrow_status === 'held';
    }

    public function riderSourceClosed(): bool
    {
        return $this->isTerminal();
    }

    /** สาขาแบรนด์ไม่ได้ใช้ระบบเรา จึงไม่มี QR ให้สแกนตอนรับของ — ใช้รูปใบเสร็จแทน */
    public function riderSkipsPickupScan(): bool
    {
        return true;
    }

    /** ลูกค้ายืนยันราคาแล้ว ไรเดอร์อาจออกเงินซื้อไปแล้ว → ห้ามระบบดึงงานคืนเองเพราะ GPS หายในห้าง */
    public function riderHoldsDuringGpsLoss(): bool
    {
        return $this->status === self::STATUS_BUYING;
    }

    public function riderCancelForNoRider(RiderJob $job, string $reason): bool
    {
        return app(BrandErrandService::class)->cancelForNoRider($this, $reason);
    }

    /**
     * งานไรเดอร์เปลี่ยนสถานะ (อยู่ใน transaction เดียวกับงาน) → ขยับสถานะใบฝากซื้อ
     *
     * @throws RiderJobException รับของก่อนลูกค้ายืนยันราคา หรือไม่มีรูปใบเสร็จ
     */
    public function onRiderJobStatusChanged(RiderJob $job, string $fromStatus): void
    {
        $errand = static::whereKey($this->id)->lockForUpdate()->first();

        if ($errand && ! $errand->isTerminal() && (! $errand->rider_job_id || (int) $errand->rider_job_id === (int) $job->id)) {
            $errand->applyJobStatus($job);
        }

        if ($errand) {
            $this->setRawAttributes($errand->getAttributes(), true);
        }
    }

    private function applyJobStatus(RiderJob $job): void
    {
        $this->rider_job_id = $job->id;

        switch ($job->status) {
            case 'accepted':
            case 'picking_up':
                // รับงานครั้งแรก หรือแอดมินเปลี่ยนไรเดอร์ → เริ่มรอบแจ้งราคาใหม่
                if ($this->status === self::STATUS_SEARCHING || (int) $this->rider_id !== (int) $job->rider_id) {
                    $this->resetPricing($job);
                    $this->status = self::STATUS_ACCEPTED;
                    $this->rider_id = $job->rider_id;
                    $this->accepted_at = now();
                    $this->rider_start_km = $this->riderDistanceKm(Rider::find($job->rider_id));
                }
                break;

            case 'pending':
                $this->resetPricing($job);
                $this->status = self::STATUS_SEARCHING;
                $this->rider_id = null;
                $this->accepted_at = null;
                $this->rider_start_km = null;
                break;

            case 'picked_up':
            case 'delivering':
                if ($this->status === self::STATUS_DELIVERING) {
                    break;
                }
                if ($this->status !== self::STATUS_BUYING) {
                    throw new RiderJobException(RiderJobException::INVALID_TRANSITION, 'ต้องแจ้งราคาและรอลูกค้ายืนยันก่อน จึงกดรับของได้', 409);
                }
                if (! $job->pickup_proof_image && $job->pickup_method !== 'admin') {
                    throw new RiderJobException(RiderJobException::PHOTO_REQUIRED, 'กรุณาถ่ายรูปใบเสร็จก่อนกดรับของ', 422);
                }
                $this->status = self::STATUS_DELIVERING;
                $this->picked_up_at = now();
                break;

            case 'completed':
                $this->status = self::STATUS_COMPLETED;
                $this->completed_at = now();
                $id = (int) $this->id;
                // จ่ายค่าสินค้าหลัง commit — ล้มได้ brand-errand:sweep เก็บตก (จ่ายครั้งเดียวเสมอ)
                DB::afterCommit(fn () => rescue(fn () => app(BrandErrandService::class)->settleCompleted($id)));
                break;

            case 'cancelled':
                app(BrandErrandService::class)->closeWithRefund($this, (string) ($job->cancelled_by ?: 'system'), (string) ($job->cancellation_reason ?: 'งานถูกยกเลิก'));

                return;

            case 'failed':
                if ($job->picked_up_at === null) {
                    app(BrandErrandService::class)->closeWithRefund($this, 'system', 'ไรเดอร์ทำงานต่อไม่ได้ก่อนรับของ');

                    return;
                }
                $this->status = self::STATUS_REVIEW;
                break;
        }

        $this->save();
    }

    private function resetPricing(RiderJob $job): void
    {
        RiderJob::whereKey($job->id)->update(['carry_fee' => 0]);
        $job->setAttribute('carry_fee', 0)->syncOriginalAttribute('carry_fee');
        $this->service_fee_platform = 0;
        $this->item_price = null;
        $this->service_fee = 0;
        $this->priced_at = null;
        $this->approved_at = null;
        $this->stuck_alerted_at = null;
    }

    /**
     * ระยะเส้นตรงจากตำแหน่งล่าสุดของไรเดอร์ถึงสาขา (กม.) — null = ไม่มีตำแหน่งสด
     */
    public function riderDistanceKm(?Rider $rider): ?float
    {
        $branch = $this->branch;
        if (! $rider || ! $branch || ! $rider->hasFreshLocation()
            || ! DeliveryFeeCalculator::isValidCoordinate($rider->last_latitude, $rider->last_longitude)) {
            return null;
        }

        return round(DeliveryFeeCalculator::haversineKm((float) $rider->last_latitude, (float) $rider->last_longitude, (float) $branch->latitude, (float) $branch->longitude), 2);
    }
}
