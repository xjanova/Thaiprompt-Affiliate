<?php

namespace App\Services\Rider;

use App\Exceptions\RiderJobException;
use App\Models\Rider;
use App\Models\RiderVehicleViolation;
use App\Models\User;
use App\Services\RiderNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🚫 ไรเดอร์ใช้รถไม่ตรงกับคันที่ลงทะเบียน (เจ้าของสั่ง 2027-01-01)
 *
 * แอดมินเป็นคนบันทึกเมื่อตรวจพบ: ครั้งแรกปิดรับงาน 3 วัน (ครบแล้วเปิดเอง) · ทำอีก = แบนบัญชีไรเดอร์
 * แบน = ระงับบัญชีไรเดอร์ไม่มีกำหนด บัญชีสมาชิกและเงินในกระเป๋าไม่ถูกแตะ · บันทึกผิดยกเลิกได้
 */
class VehicleViolationService
{
    public const BLOCK_DAYS = 3;

    /** ข้อความเตือนชุดเดียวที่ทุกหน้าเว็บใช้ (แอป: SAME_VEHICLE_RULE ใน riderHelpers.ts) */
    public const RULE = 'รับงานด้วยรถคันที่ลงทะเบียนไว้เท่านั้น ตรวจพบใช้รถคันอื่นครั้งแรก ปิดรับงาน '.self::BLOCK_DAYS.' วัน หากทำอีก แบนบัญชีไรเดอร์';

    public function __construct(
        private readonly RiderNotificationService $notifier,
        private readonly VehicleRequestService $vehicleRequests,
    ) {}

    /** โทษของครั้งถัดไป */
    public function nextPenalty(Rider $rider): string
    {
        return RiderVehicleViolation::counted()->where('rider_id', $rider->id)->exists()
            ? RiderVehicleViolation::PENALTY_BAN
            : RiderVehicleViolation::PENALTY_BLOCK;
    }

    /**
     * บันทึกว่าตรวจพบ + ลงโทษทันที (งานที่ค้างอยู่ตอนแบน ผู้เรียกจัดการด้วย RiderJobService::handleRiderSuspended)
     *
     * @throws RiderJobException INVALID_STATUS|ALREADY_BLOCKED
     */
    public function record(Rider $rider, User $admin, string $note): RiderVehicleViolation
    {
        $violation = DB::transaction(function () use ($rider, $admin, $note) {
            $locked = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'approved') {
                throw new RiderJobException('INVALID_STATUS', 'บันทึกได้เฉพาะไรเดอร์ที่อนุมัติแล้วและไม่ถูกระงับ', 409);
            }
            // กดซ้ำ หรือแอดมินสองคนบันทึกเรื่องเดียวกัน ต้องไม่กลายเป็นครั้งที่สองแล้วแบน
            if ($locked->isWorkBlocked()) {
                throw new RiderJobException('ALREADY_BLOCKED', 'ไรเดอร์คนนี้ถูกปิดรับงานจากเรื่องนี้อยู่แล้ว', 409);
            }

            $penalty = $this->nextPenalty($locked);
            $until = $penalty === RiderVehicleViolation::PENALTY_BLOCK ? now()->addDays(self::BLOCK_DAYS) : null;
            $row = RiderVehicleViolation::create([
                'rider_id' => $locked->id,
                'penalty' => $penalty,
                'registered_vehicle' => $this->vehicleRequests->describe(VehicleSpec::fromRider($locked)),
                'note' => $note,
                'blocked_until' => $until,
                'recorded_by' => $admin->id,
            ]);

            if ($until) {
                $locked->forceFill([
                    'work_blocked_until' => $until,
                    // มีงานค้าง = ส่งงานเดิมให้จบก่อน แล้ว refreshAvailabilityAfterJob() ปิดรับงานให้เอง
                    'availability' => $locked->hasActiveJob() ? 'busy' : 'offline',
                ])->save();
            } else {
                $locked->suspend($admin, $this->banReason($row));
            }

            return $row;
        });

        Log::warning('Admin: rider used unregistered vehicle', ['rider_id' => $rider->id, 'violation_id' => $violation->id, 'penalty' => $violation->penalty, 'admin_id' => $admin->id]);

        if ($violation->blocked_until) {
            $this->notifier->notifyUser(
                (int) $rider->user_id,
                'rider_account',
                'ปิดรับงาน '.self::BLOCK_DAYS.' วัน: ใช้รถไม่ตรงกับที่ลงทะเบียน',
                "ตรวจพบ: {$note} — รับงานได้อีกครั้งหลัง {$violation->blocked_until->thaidate('j M Y H:i')} น. หากทำอีก บัญชีไรเดอร์จะถูกแบน เปลี่ยนรถให้ส่งคำขอในหน้าตั้งค่าไรเดอร์ก่อนใช้",
                ['type' => 'rider_account', 'event' => 'vehicle_mismatch_blocked', 'screen' => 'rider'],
                null,
                'high',
            );
        }

        return $violation;
    }

    /**
     * ยกเลิกรายการล่าสุดที่บันทึกผิด + คืนสิทธิ์รับงาน
     *
     * @throws RiderJobException INVALID_STATUS
     */
    public function cancel(RiderVehicleViolation $violation, User $admin): Rider
    {
        $rider = DB::transaction(function () use ($violation, $admin) {
            $rider = Rider::whereKey($violation->rider_id)->lockForUpdate()->firstOrFail();
            $latest = RiderVehicleViolation::counted()->where('rider_id', $rider->id)->latest('id')->first();
            if (! $latest || $latest->id !== $violation->id) {
                throw new RiderJobException('INVALID_STATUS', 'ยกเลิกได้เฉพาะรายการล่าสุดที่ยังนับโทษอยู่', 409);
            }

            $latest->update(['cancelled_at' => now(), 'cancelled_by' => $admin->id]);

            if ($latest->penalty === RiderVehicleViolation::PENALTY_BLOCK) {
                $rider->forceFill(['work_blocked_until' => null])->save();
            } elseif ($rider->status === 'suspended' && $rider->suspension_reason === $this->banReason($latest)) {
                // ถูกระงับด้วยเหตุผลอื่นอยู่ = ไม่ปลดให้
                $rider->unsuspend($admin);
            }

            return $rider;
        });

        Log::info('Admin: rider vehicle violation cancelled', ['rider_id' => $rider->id, 'violation_id' => $violation->id, 'admin_id' => $admin->id]);

        if ($violation->penalty === RiderVehicleViolation::PENALTY_BLOCK) {
            $this->notifier->notifyUser(
                (int) $rider->user_id,
                'rider_account',
                'ยกเลิกการปิดรับงานแล้ว',
                'ทีมงานยกเลิกรายการใช้รถไม่ตรงกับที่ลงทะเบียน คุณกด "เริ่มรับงาน" ได้ตามปกติ',
                ['type' => 'rider_account', 'event' => 'vehicle_mismatch_cancelled', 'screen' => 'rider'],
            );
        }

        return $rider->fresh();
    }

    private function banReason(RiderVehicleViolation $violation): string
    {
        return 'แบนบัญชีไรเดอร์ เพราะใช้รถไม่ตรงกับที่ลงทะเบียนซ้ำ: '.$violation->note;
    }
}
