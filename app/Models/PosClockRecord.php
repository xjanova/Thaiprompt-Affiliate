<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * PosClockRecord Model
 *
 * บันทึกการลงเวลาเข้า-ออกของพนักงาน POS
 *
 * @property int $id
 * @property int $pos_staff_assignment_id
 * @property int|null $pos_session_id
 * @property int|null $work_shift_id
 * @property string $work_date วันที่ทำงาน
 * @property \Carbon\Carbon|null $clock_in_at เวลาเข้า
 * @property \Carbon\Carbon|null $clock_out_at เวลาออก
 * @property \Carbon\Carbon|null $break_start_at เริ่มพัก
 * @property \Carbon\Carbon|null $break_end_at สิ้นสุดพัก
 * @property string|null $clock_in_method วิธีลงเวลาเข้า
 * @property string|null $clock_out_method วิธีลงเวลาออก
 * @property string $status สถานะ
 * @property int $scheduled_minutes เวลาตามกะ
 * @property int $worked_minutes เวลาทำงานจริง
 * @property int $overtime_minutes OT
 * @property int $late_minutes มาสาย
 * @property int $early_out_minutes ออกก่อน
 * @property int $break_minutes พักเกิน
 * @property int $transactions_count จำนวนรายการ
 * @property float $sales_amount ยอดขาย
 * @property float $cash_handled เงินสดที่รับ
 * @property float $tips_received ทิป
 */
class PosClockRecord extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'pos_staff_assignment_id',
        'pos_session_id',
        'work_shift_id',
        'work_date',
        'clock_in_at',
        'clock_out_at',
        'break_start_at',
        'break_end_at',
        'clock_in_method',
        'clock_out_method',
        'status',
        'scheduled_minutes',
        'worked_minutes',
        'overtime_minutes',
        'late_minutes',
        'early_out_minutes',
        'break_minutes',
        'transactions_count',
        'sales_amount',
        'cash_handled',
        'tips_received',
        'notes',
        'clock_in_notes',
        'clock_out_notes',
        'clock_in_latitude',
        'clock_in_longitude',
        'clock_out_latitude',
        'clock_out_longitude',
        'is_modified',
        'modified_by',
        'modified_at',
        'modification_reason',
    ];

    protected $casts = [
        'work_date' => 'date',
        'clock_in_at' => 'datetime',
        'clock_out_at' => 'datetime',
        'break_start_at' => 'datetime',
        'break_end_at' => 'datetime',
        'modified_at' => 'datetime',
        'sales_amount' => 'decimal:2',
        'cash_handled' => 'decimal:2',
        'tips_received' => 'decimal:2',
        'is_modified' => 'boolean',
        'clock_in_latitude' => 'decimal:7',
        'clock_in_longitude' => 'decimal:7',
        'clock_out_latitude' => 'decimal:7',
        'clock_out_longitude' => 'decimal:7',
    ];

    /**
     * ความสัมพันธ์กับ PosStaffAssignment
     */
    public function staffAssignment(): BelongsTo
    {
        return $this->belongsTo(PosStaffAssignment::class, 'pos_staff_assignment_id');
    }

    /**
     * ความสัมพันธ์กับ PosSession
     */
    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    /**
     * ความสัมพันธ์กับ WorkShift
     */
    public function workShift(): BelongsTo
    {
        // กะที่ร้านลบไปแล้วยังต้องใช้คำนวณเวลาสาย/OT ของบันทึกเก่า
        return $this->belongsTo(WorkShift::class)->withTrashed();
    }

    /**
     * ความสัมพันธ์กับ User (ผู้แก้ไข)
     */
    public function modifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modified_by');
    }

    /**
     * Clock In
     */
    public function clockIn(string $method = 'pin', array $options = []): void
    {
        $now = now();

        $this->update([
            'clock_in_at' => $now,
            'clock_in_method' => $method,
            'status' => 'clocked_in',
            'clock_in_notes' => $options['notes'] ?? null,
            'clock_in_latitude' => $options['latitude'] ?? null,
            'clock_in_longitude' => $options['longitude'] ?? null,
        ]);

        // คำนวณความล่าช้า
        $lateMinutes = $this->lateMinutesFor($now);
        if ($lateMinutes > 0) {
            $this->update([
                'late_minutes' => $lateMinutes,
                'status' => 'late',
            ]);
        }
    }

    /**
     * เวลามาสาย (นาที) ถ้าเข้างานเวลานี้
     *
     * ⚠️ Carbon 3 คืนค่าติดลบเมื่อสลับลำดับ — ต้องเรียก diffInMinutes จากเวลาที่มาก่อนเสมอ
     */
    private function lateMinutesFor(Carbon $clockIn): int
    {
        if (! $this->workShift) {
            return 0;
        }

        $scheduledStart = Carbon::parse($this->work_date->format('Y-m-d').' '.$this->workShift->start_time);

        return $clockIn->gt($scheduledStart) ? (int) $scheduledStart->diffInMinutes($clockIn) : 0;
    }

    /**
     * ชั่วโมงทำงาน / OT / ออกก่อน (นาที) ของช่วงเวลาที่กำหนด
     *
     * @return array{worked_minutes: int, overtime_minutes: int, early_out_minutes: int}
     */
    private function minutesFor(?Carbon $clockIn, Carbon $clockOut): array
    {
        $overtime = 0;
        $earlyOut = 0;

        if ($this->workShift) {
            $scheduledEnd = Carbon::parse($this->work_date->format('Y-m-d').' '.$this->workShift->end_time);

            if ($this->workShift->crosses_midnight) {
                $scheduledEnd->addDay();
            }

            if ($clockOut->gt($scheduledEnd)) {
                $overtime = (int) $scheduledEnd->diffInMinutes($clockOut);
            } else {
                $earlyOut = (int) $clockOut->diffInMinutes($scheduledEnd);
            }
        }

        $present = $clockIn ? max(0, (int) $clockIn->diffInMinutes($clockOut)) : 0;
        $break = (int) $this->break_minutes > 0 ? (int) $this->break_minutes : $this->shiftBreakFor($present);

        return [
            'worked_minutes' => max(0, $present - $break),
            'overtime_minutes' => $overtime,
            'early_out_minutes' => $earlyOut,
        ];
    }

    /**
     * เวลาพักของกะ (นาที) ที่ต้องหักเมื่อพนักงานไม่ได้ลงเวลาพักเอง
     *
     * อยู่ครบกะ → หักเต็มตามที่กะตั้งไว้ · อยู่ไม่ครบ → หักเฉพาะส่วนที่เกินชั่วโมงงานจริงของกะ
     * (ไม่มีขั้นกระโดด: มาสาย 1 นาทีต้องไม่ได้ชั่วโมงมากกว่าคนที่มาตรงเวลา และคนที่ทำไม่ถึงชั่วโมงงานไม่ถูกหัก)
     *
     * @example กะ 08:00-17:00 พัก 60: อยู่ 540 นาที → 60 · อยู่ 530 → 50 · อยู่ 480 → 0
     */
    private function shiftBreakFor(int $presentMinutes): int
    {
        $break = (int) ($this->workShift?->break_duration_minutes ?? 0);
        if ($break <= 0) {
            return 0;
        }

        $day = $this->work_date->format('Y-m-d');
        $start = Carbon::parse($day.' '.$this->workShift->start_time);
        $end = Carbon::parse($day.' '.$this->workShift->end_time);
        if ($this->workShift->crosses_midnight) {
            $end->addDay();
        }

        $planned = (int) $start->diffInMinutes($end) - $break;

        // กะตั้งเวลาไว้ผิด (พักนานกว่ากะ) → ไม่เดาหัก
        return $planned > 0 ? min($break, max(0, $presentMinutes - $planned)) : 0;
    }

    /**
     * แก้เวลาเข้า-ออกย้อนหลังโดยผู้มีสิทธิ์ของร้าน — ต่อประวัติใน notes ทุกครั้ง เวลาเดิมไม่หาย
     */
    public function correct(Carbon $clockIn, ?Carbon $clockOut, User $by, string $reason): void
    {
        $show = fn (?Carbon $time) => $time?->format('d/m/Y H:i') ?? 'ไม่มี';
        // ฟอร์มส่งมาละเอียดแค่นาที — ช่องที่ไม่ได้แก้ให้คงวินาทีเดิมไว้
        $keep = fn (?Carbon $new, ?Carbon $old) => $show($new) === $show($old) ? $old : $new;
        $newIn = $keep($clockIn, $this->clock_in_at);
        $newOut = $keep($clockOut, $this->clock_out_at);

        $history = sprintf(
            '%s แก้โดย %s (#%d) · เข้า %s → %s · ออก %s → %s · เหตุผล: %s',
            $show(now()), $by->name, $by->id,
            $show($this->clock_in_at), $show($newIn), $show($this->clock_out_at), $show($newOut), $reason,
        );
        $late = $this->lateMinutesFor($newIn);

        $this->update([
            'clock_in_at' => $newIn,
            'clock_in_method' => $show($newIn) === $show($this->clock_in_at) ? $this->clock_in_method : 'manual',
            'clock_out_at' => $newOut,
            'clock_out_method' => $newOut === null ? null : ($show($newOut) === $show($this->clock_out_at) ? $this->clock_out_method : 'manual'),
            'clock_out_notes' => null,
            'status' => $newOut ? 'clocked_out' : ($late > 0 ? 'late' : 'clocked_in'),
            'late_minutes' => $late,
            ...($newOut ? $this->minutesFor($newIn, $newOut) : []),
            'is_modified' => true,
            'modified_by' => $by->id,
            'modified_at' => now(),
            'modification_reason' => $reason,
            'notes' => trim($this->notes."\n".$history),
        ]);
    }

    /**
     * Clock Out
     */
    public function clockOut(string $method = 'pin', array $options = []): void
    {
        $now = now();

        $this->update([
            'clock_out_at' => $now,
            'clock_out_method' => $method,
            'status' => 'clocked_out',
            ...$this->minutesFor($this->clock_in_at, $now),
            'clock_out_notes' => $options['notes'] ?? null,
            'clock_out_latitude' => $options['latitude'] ?? null,
            'clock_out_longitude' => $options['longitude'] ?? null,
        ]);
    }

    /**
     * กลับเข้างานต่อหลังลงเวลาออกไปแล้ว (กะเดิม วันเดิม) — ช่วงที่ออกไปนับเป็นเวลาพัก
     */
    public function reopen(): void
    {
        $awayMinutes = (int) $this->clock_out_at->diffInMinutes(now());

        $this->update([
            'break_minutes' => (int) $this->break_minutes + $awayMinutes,
            'clock_out_at' => null,
            'clock_out_method' => null,
            'status' => $this->late_minutes > 0 ? 'late' : 'clocked_in',
            'worked_minutes' => 0,
            'overtime_minutes' => 0,
            'early_out_minutes' => 0,
        ]);
    }

    /**
     * Start Break
     */
    public function startBreak(): void
    {
        $this->update([
            'break_start_at' => now(),
            'status' => 'on_break',
        ]);
    }

    /**
     * End Break
     */
    public function endBreak(): void
    {
        $breakMinutes = 0;

        if ($this->break_start_at) {
            $breakMinutes = (int) $this->break_start_at->diffInMinutes(now());
        }

        $this->update([
            'break_end_at' => now(),
            'break_minutes' => $this->break_minutes + $breakMinutes,
            'status' => 'clocked_in',
        ]);
    }

    /**
     * อัพเดทสถิติยอดขาย
     */
    public function updateSalesStats(float $amount, float $cash = 0): void
    {
        $this->increment('transactions_count');
        $this->increment('sales_amount', $amount);

        if ($cash > 0) {
            $this->increment('cash_handled', $cash);
        }
    }

    /**
     * เวลาทำงานจริง (ชั่วโมง)
     */
    public function getWorkedHoursAttribute(): float
    {
        return round($this->worked_minutes / 60, 2);
    }

    /**
     * เวลาพักที่หักออกจากชั่วโมงทำงานของบันทึกนี้ (นาที) — ทั้งที่ลงเวลาเองและที่หักตามกะ
     */
    public function getBreakTakenMinutesAttribute(): int
    {
        if (! $this->clock_in_at || ! $this->clock_out_at) {
            return (int) $this->break_minutes;
        }

        return max(0, (int) $this->clock_in_at->diffInMinutes($this->clock_out_at) - (int) $this->worked_minutes);
    }

    /**
     * สถานะภาษาไทย
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'clocked_in' => 'กำลังทำงาน',
            'on_break' => 'พักเบรก',
            'clocked_out' => 'ออกงานแล้ว',
            'absent' => 'ขาดงาน',
            'late' => 'มาสาย',
            'early_out' => 'ออกก่อนเวลา',
            default => $this->status,
        };
    }

    /**
     * สีสถานะ
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'clocked_in' => 'green',
            'on_break' => 'yellow',
            'clocked_out' => 'gray',
            'absent' => 'red',
            'late' => 'orange',
            'early_out' => 'orange',
            default => 'gray',
        };
    }

    /**
     * Scope: For staff
     */
    public function scopeForStaff($query, $staffId)
    {
        return $query->where('pos_staff_assignment_id', $staffId);
    }

    /**
     * Scope: For date range
     */
    public function scopeForDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('work_date', [$startDate, $endDate]);
    }

    /**
     * Scope: Today
     */
    public function scopeToday($query)
    {
        return $query->where('work_date', now()->toDateString());
    }

    /**
     * Scope: Currently clocked in
     */
    public function scopeClockedIn($query)
    {
        return $query->whereIn('status', ['clocked_in', 'on_break', 'late']);
    }

    /**
     * สร้าง record สำหรับวันนี้
     */
    public static function createForToday(int $staffId, ?int $shiftId = null): self
    {
        return static::createForDate($staffId, now()->toDateString(), $shiftId);
    }

    /**
     * หาหรือสร้าง record ของวันที่กำหนด (หนึ่งแถวต่อพนักงานต่อวันต่อกะ)
     */
    public static function createForDate(int $staffId, string $workDate, ?int $shiftId = null): self
    {
        return static::firstOrCreate(
            [
                'pos_staff_assignment_id' => $staffId,
                'work_date' => $workDate,
                'work_shift_id' => $shiftId,
            ],
            [
                'status' => 'clocked_in',
            ]
        );
    }
}
