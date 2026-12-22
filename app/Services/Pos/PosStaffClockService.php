<?php

namespace App\Services\Pos;

use App\Models\AttendanceRecord;
use App\Models\PosClockRecord;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosStaffAssignment;
use App\Models\WorkShift;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * ลงเวลาเข้า-ออกงานของพนักงานหน้าร้านด้วย PIN บนเครื่อง POS
 *
 * 🧭 กติกา:
 *  - พนักงาน + PIN + สิทธิ์ ตั้งที่หลังบ้านร้าน (/seller/staff) — PIN เก็บแบบ hash และสองคนตั้งเลขซ้ำกันได้
 *    จึงต้องเลือกชื่อก่อนแล้วค่อยตรวจ PIN ของคนนั้นคนเดียว
 *  - ใส่ PIN ผิดครบ MAX_PIN_ATTEMPTS ครั้ง → พักการตรวจของพนักงานคนนั้น PIN_LOCK_SECONDS วินาที (ร้านตั้ง PIN ใหม่ = ปลดทันที)
 *  - บันทึกเวลาลง pos_clock_records แล้วสรุปรายวันลง attendance_records (ที่หน้าข้อมูลพนักงานของร้านแสดง)
 *  - ออกงานแล้วกลับเข้ากะเดิมในวันเดียวกัน = ใช้แถวเดิม ช่วงที่หายไปนับเป็นเวลาพัก
 *  - ลืมลงเวลาออกเกิน STALE_HOURS ชั่วโมง → ปิดแถวเดิมโดยไม่เดาเวลาออก แล้วเริ่มแถวใหม่
 */
class PosStaffClockService
{
    /** จำนวนครั้งที่ใส่ PIN ผิดได้ก่อนถูกพัก */
    public const MAX_PIN_ATTEMPTS = 5;

    /** ระยะเวลาที่พักการตรวจ PIN (วินาที) */
    public const PIN_LOCK_SECONDS = 900;

    /** เข้างานค้างเกินกี่ชั่วโมงถือว่าลืมลงเวลาออก */
    public const STALE_HOURS = 18;

    /** ข้อความในบันทึกเวลาที่ระบบปิดให้ */
    public const FORGOT_CLOCK_OUT = 'ลืมลงเวลาออก';

    /**
     * พนักงานที่ลงเวลาบนเครื่องนี้ได้ (ร้านเดียวกัน · ยังทำงานอยู่ · ตั้ง PIN แล้ว)
     *
     * @return Collection<int, PosStaffAssignment>
     */
    public function staffForDevice(PosDevice $device): Collection
    {
        return PosStaffAssignment::forStore($device->store_id)
            ->forDevice($device->id)
            ->active()
            ->effective()
            ->whereNotNull('pin_code')
            ->whereHas('employee', fn ($q) => $q->whereNotIn('employment_status', ['resigned', 'terminated', 'retired']))
            ->with('employee')
            ->orderBy('staff_code')
            ->get();
    }

    /**
     * บันทึกเวลาเข้างานที่ยังเปิดอยู่ของพนักงานแต่ละคน (คีย์ = id ของ pos_staff_assignments)
     *
     * @param  array<int, int>  $staffIds
     * @return Collection<int, PosClockRecord>
     */
    public function openRecords(array $staffIds): Collection
    {
        return $this->openRecordQuery()
            ->whereIn('pos_staff_assignment_id', $staffIds)
            ->where('clock_in_at', '>=', now()->subHours(self::STALE_HOURS))
            ->get()
            ->keyBy('pos_staff_assignment_id');
    }

    /**
     * ตรวจ PIN — คืนข้อความแจ้งผู้ใช้ถ้าไม่ผ่าน · null = ผ่าน
     */
    public function pinError(PosStaffAssignment $staff, string $pin): ?string
    {
        // ผูกคีย์กับ PIN ปัจจุบัน — ร้านตั้ง PIN ใหม่แล้วพนักงานใช้ได้ทันที ไม่ต้องรอหมดเวลาพัก
        $key = 'pos-staff-pin:'.$staff->id.':'.sha1((string) $staff->pin_code);

        // นับก่อนตรวจ — ยิงหลายคำขอพร้อมกันก็ไม่ได้ลองเกินโควตา
        if (RateLimiter::tooManyAttempts($key, self::MAX_PIN_ATTEMPTS)
            || RateLimiter::hit($key, self::PIN_LOCK_SECONDS) > self::MAX_PIN_ATTEMPTS) {
            return $this->lockedMessage($key);
        }

        if ($staff->verifyPin($pin)) {
            RateLimiter::clear($key);

            return null;
        }

        $left = RateLimiter::remaining($key, self::MAX_PIN_ATTEMPTS);

        return $left > 0 ? "รหัส PIN ไม่ถูกต้อง (ลองได้อีก {$left} ครั้ง)" : $this->lockedMessage($key);
    }

    /**
     * ลงเวลาเข้างาน — เข้างานค้างอยู่แล้วคืนแถวเดิม (กดซ้ำได้ ไม่เกิดแถวซ้อน)
     *
     * @return array{0: PosClockRecord, 1: bool} [บันทึกเวลา, เพิ่งลงเวลาเข้าครั้งนี้หรือไม่]
     */
    public function clockIn(PosStaffAssignment $staff, PosDevice $device, ?PosSession $session = null): array
    {
        return DB::transaction(function () use ($staff, $device, $session) {
            $this->lock($staff);

            if ($open = $this->openRecords([$staff->id])->first()) {
                return [$open, false];
            }

            $this->closeForgottenRecords($staff);

            $shift = $staff->workShift;
            $record = PosClockRecord::createForDate($staff->id, $this->workDate($shift), $shift?->id);

            if ($record->clock_out_at) {
                $record->reopen();
            } else {
                $record->clockIn('pin');
            }

            if ($session) {
                $record->update(['pos_session_id' => $session->id]);
            }

            $staff->recordLogin();
            $this->syncAttendance($staff, $record, $device);

            return [$record, true];
        });
    }

    /**
     * ลงเวลาออกงาน — ไม่ได้เข้างานอยู่คืน null
     */
    public function clockOut(PosStaffAssignment $staff, PosDevice $device): ?PosClockRecord
    {
        return DB::transaction(function () use ($staff, $device) {
            $this->lock($staff);

            $record = $this->openRecords([$staff->id])->first();
            if (! $record) {
                return null;
            }

            $record->clockOut('pin');
            $this->syncAttendance($staff, $record, $device);

            return $record;
        });
    }

    /**
     * ล็อกแถวพนักงาน — กดปุ่มซ้ำ/ลงเวลาจากสองเครื่องพร้อมกันต้องทำทีละคำขอ
     */
    private function lock(PosStaffAssignment $staff): void
    {
        PosStaffAssignment::whereKey($staff->id)->lockForUpdate()->first();
    }

    private function openRecordQuery()
    {
        return PosClockRecord::whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->where('status', '!=', 'clocked_out');
    }

    /**
     * วันที่ทำงาน — กะข้ามคืนที่ลงเวลาหลังเที่ยงคืนยังเป็นงานของเมื่อวาน
     */
    private function workDate(?WorkShift $shift): string
    {
        $now = now();

        if ($shift?->crosses_midnight && $now->format('H:i:s') < $shift->end_time) {
            return $now->subDay()->toDateString();
        }

        return $now->toDateString();
    }

    /**
     * ปิดบันทึกที่ลืมลงเวลาออก — ไม่รู้เวลาออกจริงจึงไม่เดา (ชั่วโมงทำงาน = 0 ให้ร้านตรวจเอง)
     */
    private function closeForgottenRecords(PosStaffAssignment $staff): void
    {
        foreach ($this->openRecordQuery()->forStaff($staff->id)->get() as $record) {
            $record->update([
                'status' => 'clocked_out',
                'clock_out_method' => 'auto',
                'clock_out_notes' => self::FORGOT_CLOCK_OUT,
            ]);
            $this->syncAttendance($staff, $record);
        }
    }

    /**
     * สรุปการลงเวลาทั้งวันลง attendance_records (หนึ่งแถวต่อพนักงานต่อวัน)
     */
    private function syncAttendance(PosStaffAssignment $staff, PosClockRecord $record, ?PosDevice $device = null): void
    {
        $date = $record->work_date->toDateString();
        $records = PosClockRecord::forStaff($staff->id)
            ->where('work_date', $date)
            ->whereNotNull('clock_in_at')
            ->orderBy('clock_in_at')
            ->get();
        $first = $records->first();
        $last = $records->last();

        $attendance = AttendanceRecord::firstOrNew(['employee_id' => $staff->employee_id, 'date' => $date]);
        $location = $device ? mb_substr('POS: '.$device->device_name, 0, 255) : null;

        $attendance->fill([
            'check_in' => $first->clock_in_at,
            'check_out' => $last->clock_out_at,
            'check_in_location' => $attendance->check_in_location ?? $location,
            'check_out_location' => $last->clock_out_at ? $location : null,
            'work_hours' => round($records->sum('worked_minutes') / 60, 2),
            'overtime_hours' => round($records->sum('overtime_minutes') / 60, 2),
            'break_hours' => round($records->sum('break_minutes') / 60, 2),
            'status' => $first->late_minutes > 0 ? 'late' : 'present',
            'is_late' => $first->late_minutes > 0,
            'late_minutes' => $first->late_minutes,
            'is_early_leave' => $last->early_out_minutes > 0,
            'early_leave_minutes' => $last->early_out_minutes,
            'remarks' => $records->contains('clock_out_notes', self::FORGOT_CLOCK_OUT) ? self::FORGOT_CLOCK_OUT : null,
        ])->save();
    }

    private function lockedMessage(string $key): string
    {
        $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

        return "ใส่ PIN ผิดหลายครั้ง กรุณารออีก {$minutes} นาที หรือให้ร้านตั้ง PIN ใหม่";
    }
}
