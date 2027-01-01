<?php

namespace App\Models;

use App\Services\Rider\VehicleSpec;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอเปลี่ยนรถของไรเดอร์ที่อนุมัติแล้ว — รอแอดมินอนุมัติ ระหว่างนี้ใช้คันเดิม
 *
 * @property int $id
 * @property int $rider_id
 * @property string $status pending|approved|rejected|cancelled
 * @property array<string, mixed> $current ข้อมูลรถตอนยื่นคำขอ
 * @property array<string, mixed> $requested ข้อมูลรถที่ขอเปลี่ยน
 * @property string|null $vehicle_registration_image
 * @property string|null $driver_license_image
 * @property string|null $reject_reason
 * @property int|null $reviewed_by
 * @property \Carbon\Carbon|null $reviewed_at
 */
class RiderVehicleRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /** เอกสารที่แนบกับคำขอได้ → คอลัมน์ (ชื่อเดียวกับตาราง riders) */
    public const DOCUMENT_COLUMNS = [
        'vehicle_registration' => 'vehicle_registration_image',
        'vehicle_insurance' => 'vehicle_insurance_image',
        'vehicle_tax' => 'vehicle_tax_image',
        'driver_license' => 'driver_license_image',
        'vehicle_front' => 'vehicle_front_image',
        'vehicle_rear' => 'vehicle_rear_image',
    ];

    protected $table = 'rider_vehicle_requests';

    protected $fillable = [
        'rider_id', 'status', 'current', 'requested', 'vehicle_registration_image', 'driver_license_image',
        'reject_reason', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'vehicle_insurance_expires_at' => 'date',
        'vehicle_tax_expires_at' => 'date',
        'current' => 'array',
        'requested' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * ตารางเทียบคันเดิม/คันใหม่ (เฉพาะช่องที่มีข้อมูลอย่างน้อยหนึ่งฝั่ง)
     *
     * @return array<int, array{field: string, label: string, from: ?string, to: ?string, changed: bool}>
     */
    public function comparison(): array
    {
        $rows = [];
        foreach (VehicleSpec::FIELD_LABELS as $field => $label) {
            $from = VehicleSpec::valueText($field, $this->current[$field] ?? null);
            $to = VehicleSpec::valueText($field, $this->requested[$field] ?? null);
            if ($from === null && $to === null) {
                continue;
            }
            $rows[] = ['field' => $field, 'label' => $label, 'from' => $from, 'to' => $to, 'changed' => $from !== $to];
        }

        return $rows;
    }
}
