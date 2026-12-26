<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class PosSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'pos_device_id',
        'user_id',
        'session_code',
        'opened_at',
        'closed_at',
        'status',
        'opening_cash',
        'closing_cash',
        'expected_cash',
        'cash_difference',
        'total_transactions',
        'total_sales',
        'total_cash_sales',
        'total_card_sales',
        'total_other_sales',
        'total_refunds',
        'total_refund_amount',
        'opening_notes',
        'closing_notes',
        // พนักงานที่ลงเวลาใช้เครื่องอยู่ตอนเปิด/ปิดกะ (null = บัญชีร้าน)
        'opened_staff_assignment_id',
        'closed_staff_assignment_id',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_cash' => 'decimal:2',
        'closing_cash' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'cash_difference' => 'decimal:2',
        'total_sales' => 'decimal:2',
        'total_cash_sales' => 'decimal:2',
        'total_card_sales' => 'decimal:2',
        'total_other_sales' => 'decimal:2',
        'total_refund_amount' => 'decimal:2',
    ];

    /**
     * Relationships
     */
    public function posDevice(): BelongsTo
    {
        return $this->belongsTo(PosDevice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PosTransaction::class);
    }

    /**
     * บิลที่จ่ายเงินคืนในกะนี้ (บิลอาจขายไว้ตั้งแต่กะก่อน)
     */
    public function refundedTransactions(): HasMany
    {
        return $this->hasMany(PosTransaction::class, 'refund_session_id');
    }

    /**
     * เงินสดที่ใส่เข้า/หยิบออกจากลิ้นชักระหว่างกะ
     */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(PosCashMovement::class);
    }

    public function openedStaff(): BelongsTo
    {
        return $this->belongsTo(PosStaffAssignment::class, 'opened_staff_assignment_id')->withTrashed();
    }

    public function closedStaff(): BelongsTo
    {
        return $this->belongsTo(PosStaffAssignment::class, 'closed_staff_assignment_id')->withTrashed();
    }

    /**
     * Scopes
     */
    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function scopeClosed($query)
    {
        return $query->where('status', 'closed');
    }

    public function scopeForDevice($query, $deviceId)
    {
        return $query->where('pos_device_id', $deviceId);
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Helper Methods
     */
    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed' || $this->status === 'forced_close';
    }

    /**
     * เงินสดที่ควรมีในลิ้นชักตอนนี้ = เงินเริ่มต้น + ขายเงินสด − คืนเงินสด + ใส่เพิ่ม − หยิบออก
     *
     * กะที่ปิดแล้วใช้ค่าที่บันทึกไว้ตอนปิด (รายงานกะเก่าต้องไม่เปลี่ยน)
     */
    public function expectedCash(): float
    {
        if ($this->isClosed() && $this->expected_cash !== null) {
            return (float) $this->expected_cash;
        }

        $moves = $this->cashMovementTotals();
        $satang = fn ($amount): int => (int) round((float) $amount * 100);

        return ($satang($this->opening_cash)
            + $satang($this->total_cash_sales)
            - $satang($this->total_refund_amount)
            + $satang($moves['in'])
            - $satang($moves['out'])) / 100;
    }

    /**
     * ยอดเงินที่ใส่เข้า/หยิบออกระหว่างกะ
     *
     * @return array{in: float, out: float}
     */
    public function cashMovementTotals(): array
    {
        $totals = $this->cashMovements()->toBase()
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return [
            'in' => round((float) ($totals[PosCashMovement::TYPE_IN] ?? 0), 2),
            'out' => round((float) ($totals[PosCashMovement::TYPE_OUT] ?? 0), 2),
        ];
    }

    /**
     * ปิดกะด้วยเงินสดที่นับได้จริง — ปิดได้ครั้งเดียว
     *
     * ล็อกแถวก่อนอ่านยอด: บิลที่กำลังบันทึกอยู่ต้องลงยอดเสร็จก่อน และกดปิดซ้ำต้องไม่ทับยอดที่นับไว้
     *
     * @return bool false = กะนี้ปิดไปแล้ว ไม่มีอะไรเปลี่ยน
     */
    public function closeSession(float $closingCash, ?string $notes = null, ?int $staffAssignmentId = null): bool
    {
        return DB::transaction(function () use ($closingCash, $notes, $staffAssignmentId) {
            $locked = static::whereKey($this->getKey())->lockForUpdate()->first();
            $closed = (bool) $locked?->isOpen();

            if ($closed) {
                $expectedCash = $locked->expectedCash();

                $locked->update([
                    'closed_at' => now(),
                    'status' => 'closed',
                    'closing_cash' => $closingCash,
                    'expected_cash' => $expectedCash,
                    'cash_difference' => round($closingCash - $expectedCash, 2),
                    'closing_notes' => $notes,
                    'closed_staff_assignment_id' => $staffAssignmentId,
                ]);
            }

            $this->refresh();

            return $closed;
        });
    }

    public function forceClose(?string $reason = null): void
    {
        $this->update([
            'closed_at' => now(),
            'status' => 'forced_close',
            'closing_notes' => $reason ?? 'ระบบปิดกะให้',
        ]);
    }

    public function updateTransactionStats(PosTransaction $transaction): void
    {
        $this->increment('total_transactions');
        $this->increment('total_sales', $transaction->total_amount);

        // Update payment method totals
        switch ($transaction->payment_method) {
            case 'cash':
                $this->increment('total_cash_sales', $transaction->total_amount);
                break;
            case 'card':
                $this->increment('total_card_sales', $transaction->total_amount);
                break;
            default:
                $this->increment('total_other_sales', $transaction->total_amount);
                break;
        }

        // Handle refunds
        if ($transaction->payment_status === 'refunded') {
            $this->increment('total_refunds');
            $this->increment('total_refund_amount', $transaction->total_amount);
        }
    }

    public function generateSessionCode(): string
    {
        return 'SES-'.date('Ymd').'-'.strtoupper(substr(md5(uniqid()), 0, 6));
    }

    /**
     * Boot method
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($session) {
            if (empty($session->session_code)) {
                $session->session_code = $session->generateSessionCode();
            }
            if (empty($session->opened_at)) {
                $session->opened_at = now();
            }
        });
    }
}
