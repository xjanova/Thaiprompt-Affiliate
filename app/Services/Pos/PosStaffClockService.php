<?php

namespace App\Services\Pos;

use App\Models\AttendanceRecord;
use App\Models\PosClockRecord;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosStaffAssignment;
use App\Models\User;
use App\Models\WorkShift;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * ลงเวลาเข้า-ออกงานของพนักงานหน้าร้านด้วย PIN บนเครื่อง POS
 *
 * 🧭 กติกา:
 *  - พนักงาน + PIN + สิทธิ์ ตั้งที่หลังบ้านร้าน (/seller/staff) — PIN เก็บแบบ hash และสองคนตั้งเลขซ้ำกันได้
 *    จึงต้องเลือกชื่อก่อนแล้วค่อยตรวจ PIN ของคนนั้นคนเดียว
 *  - ใส่ PIN ผิดครบ MAX_PIN_ATTEMPTS ครั้ง → พักการตรวจของพนักงานคนนั้น PIN_LOCK_SECONDS วินาที (ร้านตั้ง PIN ใหม่ = ปลดทันที)
 *    และนับรวมต่อเครื่อง/ต่อร้านอีกชั้น กันไล่เดาทีละคนไปเรื่อย ๆ
 *  - บันทึกเวลาลง pos_clock_records แล้วสรุปรายวันลง attendance_records (ที่หน้าข้อมูลพนักงานของร้านแสดง)
 *  - ออกงานแล้วกลับเข้ากะเดิมในวันเดียวกัน = ใช้แถวเดิม ช่วงที่หายไปนับเป็นเวลาพัก
 *  - ลืมลงเวลาออกเกิน STALE_HOURS ชั่วโมง → ปิดแถวเดิมโดยไม่เดาเวลาออก แล้วเริ่มแถวใหม่
 *  - ร้านแก้เวลาย้อนหลังได้ที่หน้าข้อมูลพนักงาน — เก็บผู้แก้ เวลาเดิม และเหตุผลไว้ทุกครั้ง
 */
class PosStaffClockService
{
    /** จำนวนครั้งที่ใส่ PIN ผิดได้ก่อนถูกพัก */
    public const MAX_PIN_ATTEMPTS = 5;

    /** จำนวนครั้งที่ใส่ PIN ผิดได้รวมทุกคนต่อเครื่อง / ต่อร้าน */
    public const MAX_DEVICE_ATTEMPTS = 15;

    public const MAX_STORE_ATTEMPTS = 30;

    /** ระยะเวลาที่พักการตรวจ PIN (วินาที) */
    public const PIN_LOCK_SECONDS = 900;

    /** เข้างานค้างเกินกี่ชั่วโมงถือว่าลืมลงเวลาออก */
    public const STALE_HOURS = 18;

    /** ข้อความในบันทึกเวลาที่ระบบปิดให้ */
    public const FORGOT_CLOCK_OUT = 'ลืมลงเวลาออก';

    /** หมายเหตุของวันที่ร้านแก้เวลาให้ */
    public const CORRECTED = 'ร้านแก้เวลา';

    /**
     * พนักงานที่ลงเวลาบนเครื่องนี้ได้ (ร้านเดียวกัน · ยังทำงานอยู่ · ตั้ง PIN แล้ว)
     *
     * @return Collection<int, PosStaffAssignment>
     */
    public function staffForDevice(PosDevice $device): Collection
    {
        return $this->pinStaffQuery((int) $device->store_id)
            ->forDevice($device->id)
            ->effective()
            ->with('employee')
            ->orderBy('staff_code')
            ->get();
    }

    /**
     * ร้านนี้มีพนักงานที่ตั้ง PIN และยังทำงานอยู่ไหม (เครื่องไหนก็ได้)
     */
    public function storeHasPinStaff(int $storeId): bool
    {
        return $this->pinStaffQuery($storeId)->exists();
    }

    /**
     * @return Builder<PosStaffAssignment>
     */
    private function pinStaffQuery(int $storeId): Builder
    {
        return PosStaffAssignment::forStore($storeId)
            ->active()
            ->whereNotNull('pin_code')
            ->whereHas('employee', fn ($q) => $q->whereNotIn('employment_status', ['resigned', 'terminated', 'retired']));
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
    public function pinError(PosStaffAssignment $staff, string $pin, PosDevice $device): ?string
    {
        // ผูกคีย์กับ PIN ปัจจุบัน — ร้านตั้ง PIN ใหม่แล้วพนักงานใช้ได้ทันที ไม่ต้องรอหมดเวลาพัก
        $staffKey = 'pos-staff-pin:'.$staff->id.':'.sha1((string) $staff->pin_code);
        $sharedLimits = [
            'pos-staff-pin-device:'.$device->id => self::MAX_DEVICE_ATTEMPTS,
            'pos-staff-pin-store:'.$device->store_id => self::MAX_STORE_ATTEMPTS,
        ];
        $limits = [$staffKey => self::MAX_PIN_ATTEMPTS] + $sharedLimits;

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return $this->lockedMessage($key, $key === $staffKey);
            }
        }

        // นับก่อนตรวจ — ยิงหลายคำขอพร้อมกันก็ไม่ได้ลองเกินโควตา
        foreach ($limits as $key => $max) {
            if (RateLimiter::hit($key, self::PIN_LOCK_SECONDS) > $max) {
                return $this->lockedMessage($key, $key === $staffKey);
            }
        }

        if ($staff->verifyPin($pin)) {
            RateLimiter::clear($staffKey);
            // ใส่ถูกไม่นับเป็นครั้งที่ผิด — ช่วงเปลี่ยนกะลงเวลากันหลายคนต้องไม่ถูกพัก
            foreach (array_keys($sharedLimits) as $key) {
                RateLimiter::decrement($key, self::PIN_LOCK_SECONDS);
            }

            return null;
        }

        $left = RateLimiter::remaining($staffKey, self::MAX_PIN_ATTEMPTS);

        return $left > 0 ? "รหัส PIN ไม่ถูกต้อง (ลองได้อีก {$left} ครั้ง)" : $this->lockedMessage($staffKey, true);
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
     * เวลาออกงานล่าสุดในรอบ STALE_HOURS ชั่วโมง — ใช้ตอบคนที่กดออกงานซ้ำ
     */
    public function lastClockOut(PosStaffAssignment $staff): ?Carbon
    {
        return PosClockRecord::forStaff($staff->id)
            ->where('clock_out_at', '>=', now()->subHours(self::STALE_HOURS))
            ->latest('clock_out_at')
            ->first()?->clock_out_at;
    }

    /**
     * ร้านแก้เวลาเข้า-ออกของพนักงาน (เช่น ลืมลงเวลาออก) — เก็บผู้แก้ เวลาเดิม และเหตุผล
     *
     * @throws ValidationException เวลาที่ใส่เป็นไปไม่ได้
     */
    public function correct(PosClockRecord $record, Carbon $clockIn, ?Carbon $clockOut, User $by, string $reason): PosClockRecord
    {
        return DB::transaction(function () use ($record, $clockIn, $clockOut, $by, $reason) {
            $staff = $record->staffAssignment;
            $this->lock($staff);
            $record = $record->fresh(); // พนักงานอาจลงเวลาออกไประหว่างเปิดฟอร์มค้างไว้

            $this->assertPossibleTimes($record, $clockIn, $clockOut);
            $record->correct($clockIn, $clockOut, $by, $reason);
            $this->syncAttendance($staff, $record);

            return $record;
        });
    }

    /**
     * ตรวจเวลาที่ร้านแก้
     */
    private function assertPossibleTimes(PosClockRecord $record, Carbon $clockIn, ?Carbon $clockOut): void
    {
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message]);

        // วันที่ทำงานเดิมต้องไม่เปลี่ยน (กะข้ามคืนเข้างานหลังเที่ยงคืนได้)
        $lastDay = $record->work_date->copy()->addDays($record->workShift?->crosses_midnight ? 1 : 0);
        if (! $clockIn->betweenIncluded($record->work_date->copy()->startOfDay(), $lastDay->endOfDay())) {
            $fail('clock_in_at', 'เวลาเข้างานต้องอยู่ในวันที่ทำงาน '.$record->work_date->format('d/m/Y'));
        }
        if ($clockIn->isFuture()) {
            $fail('clock_in_at', 'เวลาเข้างานต้องไม่เป็นเวลาในอนาคต');
        }

        if (! $clockOut) {
            // เว้นเวลาออกได้เฉพาะคนที่ยังทำงานอยู่จริง
            $stillWorking = $record->clock_out_at === null
                && $record->status !== 'clocked_out'
                && $clockIn->gte(now()->subHours(self::STALE_HOURS));

            $stillWorking || $fail('clock_out_at', 'กรุณาใส่เวลาออกงาน');
        } elseif ($clockOut->lte($clockIn)) {
            $fail('clock_out_at', 'เวลาออกงานต้องอยู่หลังเวลาเข้างาน');
        } elseif ($clockOut->isFuture()) {
            $fail('clock_out_at', 'เวลาออกงานต้องไม่เป็นเวลาในอนาคต');
        } elseif ($clockIn->diffInMinutes($clockOut) > 24 * 60) {
            $fail('clock_out_at', 'ทำงานต่อเนื่องได้ไม่เกิน 24 ชั่วโมง กรุณาตรวจวันที่');
        }

        $overlaps = PosClockRecord::forStaff($record->pos_staff_assignment_id)
            ->whereKeyNot($record->id)
            ->where('clock_in_at', '<', $clockOut ?? now())
            ->where(fn ($q) => $q->where('clock_out_at', '>', $clockIn)
                ->orWhere(fn ($open) => $open->whereNull('clock_out_at')->where('clock_in_at', '>', $clockIn)))
            ->exists();
        $overlaps && $fail('clock_in_at', 'เวลานี้ซ้อนกับการลงเวลารอบอื่นของพนักงานคนเดียวกัน');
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
            'check_out_location' => $last->clock_out_at ? ($location ?? $attendance->check_out_location) : null,
            'work_hours' => round($records->sum('worked_minutes') / 60, 2),
            'overtime_hours' => round($records->sum('overtime_minutes') / 60, 2),
            'break_hours' => round($records->sum('break_taken_minutes') / 60, 2),
            'status' => $first->late_minutes > 0 ? 'late' : 'present',
            'is_late' => $first->late_minutes > 0,
            'late_minutes' => $first->late_minutes,
            'is_early_leave' => $last->early_out_minutes > 0,
            'early_leave_minutes' => $last->early_out_minutes,
            'remarks' => match (true) {
                $records->contains('clock_out_notes', self::FORGOT_CLOCK_OUT) => self::FORGOT_CLOCK_OUT,
                $records->contains('is_modified', true) => self::CORRECTED,
                default => null,
            },
        ])->save();
    }

    private function lockedMessage(string $key, bool $staffOnly): string
    {
        $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

        return $staffOnly
            ? "ใส่ PIN ผิดหลายครั้ง กรุณารออีก {$minutes} นาที หรือให้ร้านตั้ง PIN ใหม่"
            : "มีการใส่ PIN ผิดหลายครั้งที่ร้านนี้ กรุณารออีก {$minutes} นาที";
    }
}
