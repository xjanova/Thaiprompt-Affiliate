<?php

namespace App\Services\Rider;

use App\Exceptions\RiderJobException;
use App\Models\Rider;
use App\Models\RiderVehicleRequest;
use App\Models\User;
use App\Services\RiderAccountService;
use App\Services\RiderNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * 🛵 คำขอเปลี่ยนรถของไรเดอร์ที่อนุมัติแล้ว (2026-12-28)
 *
 * ระหว่างรอ: ข้อมูลรถเดิมไม่เปลี่ยน ไรเดอร์รับงานด้วยคันเดิมต่อได้ · มีคำขอที่รออยู่ได้ครั้งละ 1 รายการต่อคน
 * เปลี่ยนเป็นจักรยาน/เดินเท้า ไม่ต้องใช้เอกสาร → ระบบอนุมัติเอง (autoApprove)
 * อนุมัติได้เมื่อเอกสารที่ต้องใช้ครบ และไรเดอร์ไม่มีงานค้าง (ร้านกับลูกค้าต้องเห็นรถคันที่มาจริง)
 */
class VehicleRequestService
{
    /** แสดงผลปฏิเสธล่าสุดให้ไรเดอร์เห็นกี่วัน */
    private const SHOW_REJECTED_DAYS = 14;

    public function __construct(private readonly RiderNotificationService $notifier) {}

    public function pendingFor(Rider $rider): ?RiderVehicleRequest
    {
        return RiderVehicleRequest::pending()->where('rider_id', $rider->id)->latest('id')->first();
    }

    /**
     * ยื่นคำขอ / แก้คำขอที่รออยู่
     *
     * @param  array<string, mixed>  $requested  จาก VehicleSpec::normalize()
     */
    public function submit(Rider $rider, array $requested): RiderVehicleRequest
    {
        $orphans = [];

        [$row, $changed] = DB::transaction(function () use ($rider, $requested, &$orphans) {
            // ล็อกแถวไรเดอร์: กดซ้ำพร้อมกันต้องได้คำขอเดียว
            $locked = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();
            $current = VehicleSpec::fromRider($locked);
            $row = $this->pendingFor($locked);

            if (! $row) {
                return [RiderVehicleRequest::create([
                    'rider_id' => $locked->id,
                    'status' => RiderVehicleRequest::STATUS_PENDING,
                    'current' => $current,
                    'requested' => $requested,
                ]), true];
            }

            $changes = VehicleSpec::gatedChanges($row->requested, $requested);
            // คนละคันกับที่ขอไว้ → รูปเดิมใช้ไม่ได้
            if (array_intersect($changes, ['vehicle_type', 'vehicle_plate']) !== []) {
                foreach (RiderVehicleRequest::DOCUMENT_COLUMNS as $column) {
                    $orphans[] = $row->{$column};
                    $row->{$column} = null;
                }
                $row->forceFill(array_fill_keys(VehicleDocuments::EXPIRY_COLUMNS, null));
            }
            $row->fill(['current' => $current, 'requested' => $requested])->save();

            return [$row, $changes !== []];
        });

        $this->deleteFiles($orphans);

        if ($this->autoApprove($row)) {
            return $row->fresh();
        }

        if ($changed) {
            $missing = $this->missingDocuments($row, $rider);
            Log::info('Rider: vehicle change requested', ['rider_id' => $rider->id, 'request_id' => $row->id]);
            $this->notifyAdmins($rider, $row, 'ไรเดอร์ขอเปลี่ยนรถ รออนุมัติ', $missing === [] ? 'เอกสารครบ พร้อมตรวจ' : 'รอไรเดอร์แนบ'.$this->labels($missing));
        }

        return $row->fresh();
    }

    /**
     * เอกสารของคันใหม่ที่ต้องแนบก่อนอนุมัติ
     *
     * @return array<int, string>
     */
    public function requiredDocuments(RiderVehicleRequest $row, Rider $rider): array
    {
        $type = $row->requested['vehicle_type'] ?? null;
        if (! VehicleSpec::isMotor($type)) {
            return [];
        }

        $changes = VehicleSpec::gatedChanges(VehicleSpec::fromRider($rider), $row->requested);
        $typeChanged = in_array('vehicle_type', $changes, true);

        $newVehicle = $typeChanged || in_array('vehicle_plate', $changes, true);
        $currentMissing = VehicleDocuments::missing($rider);
        $required = [];
        if ($newVehicle || in_array('vehicle_registration', $currentMissing, true)) {
            $required[] = VehicleDocuments::valid($row, 'vehicle_tax') ? 'vehicle_tax' : 'vehicle_registration';
        }
        if ($newVehicle || in_array('vehicle_insurance', $currentMissing, true)) {
            $required[] = 'vehicle_insurance';
        }
        foreach (VehicleDocuments::PHOTO_TYPES as $photo) {
            if ($newVehicle || in_array($photo, $currentMissing, true)) {
                $required[] = $photo;
            }
        }
        // ใบขับขี่มอเตอร์ไซค์กับรถยนต์เป็นคนละใบ
        if ($typeChanged || ! $rider->driver_license_image) {
            $required[] = 'driver_license';
        }

        return $required;
    }

    /**
     * @return array<int, string>
     */
    public function missingDocuments(RiderVehicleRequest $row, Rider $rider): array
    {
        return array_values(array_filter(
            $this->requiredDocuments($row, $rider),
            fn (string $type) => isset(VehicleDocuments::EXPIRY_COLUMNS[$type])
                ? ! VehicleDocuments::valid($row, $type)
                : empty($row->{RiderVehicleRequest::DOCUMENT_COLUMNS[$type]})
        ));
    }

    /**
     * แนบรูปที่เก็บไฟล์แล้วเข้ากับคำขอ — false = คำขอไม่ได้รออยู่แล้ว (ผู้เรียกใช้เส้นทางปกติต่อ)
     */
    public function attach(RiderVehicleRequest $row, Rider $rider, string $type, string $path, ?string $expiresAt = null): bool
    {
        $column = RiderVehicleRequest::DOCUMENT_COLUMNS[$type];

        $result = DB::transaction(function () use ($row, $rider, $type, $column, $path, $expiresAt) {
            $locked = RiderVehicleRequest::whereKey($row->id)->lockForUpdate()->first();
            if (! $locked?->isPending() || VehicleSpec::gatedChanges($row->requested, $locked->requested) !== []) {
                return null;
            }

            $wasMissing = $this->missingDocuments($locked, $rider) !== [];
            $old = $locked->{$column};
            $locked->forceFill(VehicleDocuments::proof($type, $path, $expiresAt))->save();

            return ['old' => $old, 'completed' => $wasMissing && $this->missingDocuments($locked, $rider) === [], 'row' => $locked];
        });

        if ($result === null) {
            return false;
        }

        $this->deleteFiles([$result['old']]);
        if ($result['completed']) {
            $this->notifyAdmins($rider, $result['row'], 'คำขอเปลี่ยนรถเอกสารครบแล้ว', 'พร้อมตรวจอนุมัติ');
        }

        return true;
    }

    /**
     * 🚲 (เจ้าของตัดสิน 2026-12-28) อนุมัติคำขอเปลี่ยนเป็นจักรยาน/เดินเท้าอัตโนมัติ
     *
     * false = ต้องรอ (ใช้รถเครื่องยนต์ · ถูกระงับอยู่ · มีงานค้าง — rider:auto-approve เก็บให้หลังส่งงานเสร็จ)
     */
    public function autoApprove(RiderVehicleRequest $row): bool
    {
        if (! in_array($row->requested['vehicle_type'] ?? null, RiderAccountService::NO_DOCUMENT_VEHICLES, true)
            || Rider::whereKey($row->rider_id)->value('status') !== 'approved') {
            return false;
        }

        try {
            $this->approve($row, null);

            return true;
        } catch (RiderJobException) {
            return false;
        }
    }

    /**
     * @throws RiderJobException REQUEST_NOT_PENDING|HAS_ACTIVE_JOB|DOCUMENTS_INCOMPLETE
     */
    public function approve(RiderVehicleRequest $row, ?User $admin): Rider
    {
        $orphans = [];

        $rider = DB::transaction(function () use ($row, $admin, &$orphans) {
            // ลำดับล็อกเดียวกับ submit(): ไรเดอร์ → คำขอ
            $rider = Rider::whereKey($row->rider_id)->lockForUpdate()->firstOrFail();
            $locked = $this->lockPending($row);

            if ($rider->activeJob()) {
                throw new RiderJobException('HAS_ACTIVE_JOB', 'ไรเดอร์กำลังส่งงานด้วยรถคันเดิม อนุมัติได้หลังส่งงานเสร็จ', 409);
            }

            $missing = $this->missingDocuments($locked, $rider);
            if ($missing !== []) {
                throw new RiderJobException('DOCUMENTS_INCOMPLETE', 'อนุมัติไม่ได้ ยังขาด'.$this->labels($missing).'ของรถคันใหม่', 422, ['missing' => $missing]);
            }

            $fill = array_intersect_key($locked->requested, array_flip(VehicleSpec::FIELDS));
            $changes = VehicleSpec::gatedChanges(VehicleSpec::fromRider($rider), $locked->requested);
            $newVehicle = array_intersect($changes, ['vehicle_type', 'vehicle_plate']) !== [];
            foreach (RiderVehicleRequest::DOCUMENT_COLUMNS as $type => $column) {
                $expiryColumn = VehicleDocuments::EXPIRY_COLUMNS[$type] ?? null;
                $clearOld = $newVehicle && ($type !== 'driver_license' || in_array('vehicle_type', $changes, true));
                $useNew = $expiryColumn ? VehicleDocuments::valid($locked, $type) : (bool) $locked->{$column};
                if ($useNew || $clearOld) {
                    $orphans[] = $rider->{$column};
                    $fill[$column] = $useNew ? $locked->{$column} : null;
                    if (! $useNew) {
                        $orphans[] = $locked->{$column};
                    }
                    $locked->{$column} = null;
                    if ($expiryColumn) {
                        $fill[$expiryColumn] = $useNew ? $locked->{$expiryColumn} : null;
                        $locked->{$expiryColumn} = null;
                    }
                }
            }

            $rider->forceFill($fill)->save();
            $locked->fill(['status' => RiderVehicleRequest::STATUS_APPROVED, 'reviewed_by' => $admin?->id, 'reviewed_at' => now()])->save();

            return $rider;
        });

        $this->deleteFiles($orphans);
        Log::info('Admin: rider vehicle change approved', ['rider_id' => $rider->id, 'request_id' => $row->id, 'admin_id' => $admin?->id]);

        $this->notifier->notifyUser(
            (int) $rider->user_id,
            'rider_account',
            'อนุมัติรถคันใหม่แล้ว',
            'ใช้'.$this->describe(VehicleSpec::fromRider($rider)).' รับงานได้เลย',
            ['type' => 'rider_account', 'event' => 'vehicle_request_approved', 'screen' => 'rider'],
        );

        return $rider->fresh();
    }

    /**
     * @throws RiderJobException REQUEST_NOT_PENDING
     */
    public function reject(RiderVehicleRequest $row, ?User $admin, string $reason): void
    {
        $locked = $this->close($row, [
            'status' => RiderVehicleRequest::STATUS_REJECTED,
            'reject_reason' => $reason,
            'reviewed_by' => $admin?->id,
            'reviewed_at' => now(),
        ]);

        Log::info('Admin: rider vehicle change rejected', ['rider_id' => $locked->rider_id, 'request_id' => $row->id, 'admin_id' => $admin?->id]);

        if ($rider = $locked->rider) {
            $this->notifier->notifyUser(
                (int) $rider->user_id,
                'rider_account',
                'คำขอเปลี่ยนรถไม่ผ่าน',
                "เหตุผล: {$reason} · ใช้รถคันเดิมรับงานต่อได้ และส่งคำขอใหม่ได้ในหน้าตั้งค่าไรเดอร์",
                ['type' => 'rider_account', 'event' => 'vehicle_request_rejected', 'screen' => 'rider'],
            );
        }
    }

    /**
     * ไรเดอร์ยกเลิกคำขอเอง / สมัครใหม่ (ไม่มีคำขอรออยู่ = ไม่ทำอะไร)
     */
    public function cancelFor(Rider $rider): bool
    {
        $row = $this->pendingFor($rider);
        if (! $row) {
            return false;
        }

        $this->close($row, ['status' => RiderVehicleRequest::STATUS_CANCELLED]);

        return true;
    }

    /**
     * สถานะคำขอสำหรับแอป/เว็บ: รออนุมัติ หรือเพิ่งถูกปฏิเสธ — นอกนั้น null
     *
     * @return array<string, mixed>|null
     */
    public function payload(Rider $rider): ?array
    {
        $row = RiderVehicleRequest::where('rider_id', $rider->id)->latest('id')->first();
        $visible = $row && ($row->isPending() || ($row->status === RiderVehicleRequest::STATUS_REJECTED
            && $row->reviewed_at?->gt(now()->subDays(self::SHOW_REJECTED_DAYS))));

        if (! $visible) {
            return null;
        }

        $pending = $row->isPending();
        $missing = $pending ? $this->missingDocuments($row, $rider) : [];

        return [
            'id' => (int) $row->id,
            'status' => $row->status,
            'status_text' => match (true) {
                ! $pending => 'ไม่ผ่านการอนุมัติ',
                $missing !== [] => 'รอแนบเอกสารของรถคันใหม่',
                default => 'รอแอดมินอนุมัติ',
            },
            'requested' => $row->requested,
            'requested_text' => $this->describe($row->requested),
            'comparison' => $row->comparison(),
            'documents_required' => $pending ? $this->requiredDocuments($row, $rider) : [],
            'documents_missing' => $missing,
            'documents_missing_text' => $missing === [] ? null : $this->labels($missing),
            'reject_reason' => $pending ? null : $row->reject_reason,
            'submitted_at' => $row->created_at?->toIso8601String(),
        ];
    }

    /**
     * เช่น "มอเตอร์ไซค์ Honda Click125i ทะเบียน 1กก 1234"
     *
     * @param  array<string, mixed>  $spec
     */
    public function describe(array $spec): string
    {
        return implode(' ', array_filter([
            VehicleSpec::valueText('vehicle_type', $spec['vehicle_type'] ?? null),
            $spec['vehicle_brand'] ?? null,
            ! empty($spec['vehicle_plate']) ? 'ทะเบียน '.$spec['vehicle_plate'] : null,
        ]));
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /** @throws RiderJobException REQUEST_NOT_PENDING */
    private function lockPending(RiderVehicleRequest $row): RiderVehicleRequest
    {
        $locked = RiderVehicleRequest::whereKey($row->id)->lockForUpdate()->first();
        if (! $locked?->isPending()) {
            throw new RiderJobException('REQUEST_NOT_PENDING', 'คำขอนี้ถูกจัดการไปแล้ว', 409);
        }

        return $locked;
    }

    /**
     * ปิดคำขอโดยไม่ใช้รถคันใหม่ + ลบรูปที่แนบ (PDPA: ไม่เก็บเอกสารที่ไม่ได้ใช้)
     *
     * @param  array<string, mixed>  $values
     */
    private function close(RiderVehicleRequest $row, array $values): RiderVehicleRequest
    {
        $orphans = [];

        $locked = DB::transaction(function () use ($row, $values, &$orphans) {
            $locked = $this->lockPending($row);
            foreach (RiderVehicleRequest::DOCUMENT_COLUMNS as $column) {
                $orphans[] = $locked->{$column};
                $values[$column] = null;
            }
            $locked->forceFill($values + array_fill_keys(VehicleDocuments::EXPIRY_COLUMNS, null))->save();

            return $locked;
        });

        $this->deleteFiles($orphans);

        return $locked;
    }

    private function notifyAdmins(Rider $rider, RiderVehicleRequest $row, string $title, string $suffix): void
    {
        try {
            $url = route('admin.riders.show', $rider->id);
        } catch (\Throwable) {
            $url = null;
        }

        $this->notifier->notifyAdmins(
            $title,
            "{$rider->full_name} ขอเปลี่ยนเป็น{$this->describe($row->requested)} ({$suffix})",
            ['rider_id' => (int) $rider->id, 'request_id' => (int) $row->id, 'event' => 'rider_vehicle_request'],
            $url,
        );
    }

    /** @param  array<int, string>  $types */
    private function labels(array $types): string
    {
        return implode(', ', array_map(fn (string $t) => $t === 'vehicle_registration' ? 'หน้าเล่มทะเบียนรถหรือป้ายภาษีที่ยังใช้ได้' : (RiderAccountService::DOCUMENT_TYPES[$t]['label'] ?? $t), $types));
    }

    /** @param  array<int, string|null>  $paths */
    private function deleteFiles(array $paths): void
    {
        foreach (array_unique(array_filter($paths)) as $path) {
            if (str_contains($path, '..')) {
                continue;
            }
            foreach ([RiderAccountService::DOCUMENT_DISK, 'public'] as $disk) {
                try {
                    Storage::disk($disk)->delete($path);
                } catch (\Throwable) {
                    // ไฟล์กำพร้าไม่กระทบข้อมูล
                }
            }
        }
    }
}
