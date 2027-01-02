<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * FortuneCommission Model
 *
 * บันทึกคอมมิชชั่นจากบิลดูดวง (แยกจาก mlm_commissions)
 * รองรับ Level 1 (สายตรง) และ Level 2 (ชั้นหลาน)
 *
 * @property int $id
 * @property int $user_id ผู้รับคอมมิชชั่น
 * @property int $from_user_id ผู้จ่ายค่าดูดวง (คนดูดวง)
 * @property int $fortune_reading_id บิลดูดวง
 * @property int|null $mlm_member_id MLM member ผู้รับ
 * @property int|null $from_mlm_member_id MLM member ผู้จ่าย
 * @property int $level ชั้น (1=สายตรง, 2=หลาน)
 * @property string $commission_type ประเภท (fixed/percent)
 * @property float $commission_rate อัตราที่ใช้คำนวณ
 * @property float $amount จำนวนเงินจริงที่ได้
 * @property float $reading_price ราคาดูดวง ณ ตอนนั้น
 * @property string $status สถานะ (pending/approved/paid/rejected)
 * @property \Carbon\Carbon|null $approved_at
 * @property \Carbon\Carbon|null $paid_at
 * @property \Carbon\Carbon|null $rejected_at
 * @property int|null $wallet_transaction_id
 * @property string|null $notes
 */
class FortuneCommission extends Model
{
    // 🏬 (2026-08-10) ระบบสาขา — รู้ว่าค่าแนะนำใบนี้เกิดที่เพจไหน
    use \App\Models\Concerns\BelongsToFortunePage;
    use SoftDeletes;

    /** สถานะคงที่ */
    const STATUS_PENDING = 'pending';

    const STATUS_APPROVED = 'approved';

    const STATUS_PAID = 'paid';

    const STATUS_REJECTED = 'rejected';

    /**
     * สถานะที่นับเป็นรายได้ — rejected = ถูกดึงคืน/ยกเลิกแล้ว เงินไม่อยู่ในกระเป๋า
     * ทุกหน้าที่รวมยอด "รายได้" ต้องใช้ชุดนี้ (ผ่าน scopeEarned) ตัวเลขทุกที่จึงตรงกัน
     */
    const EARNED_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_PAID,
    ];

    /**
     * ♻️ (F24) ข้อความที่ FortuneReading::reverseCommissionRow ใส่ใน notes ตอนดึงค่าแนะนำคืนเพราะ void บิล
     * ใช้แยก "ถูกดึงคืนตอน void" ออกจาก "แอดมินกดปฏิเสธเอง" (reject ตั้ง rejected_at — void ไม่ตั้ง)
     * ⚠️ ห้ามเปลี่ยนข้อความ — แถวเก่าบน prod ใช้ข้อความนี้อยู่แล้ว
     */
    const VOID_REVERSAL_NOTE = 'REVERSED: void approval';

    /**
     * ชื่อตาราง
     */
    protected $table = 'fortune_commissions';

    /**
     * คอลัมน์ที่สามารถ mass assign ได้
     */
    protected $fillable = [
        'fortune_page_id',   // 🏬 สาขา/เพจต้นทาง
        'user_id',
        'from_user_id',
        'fortune_reading_id',
        'mlm_member_id',
        'from_mlm_member_id',
        'level',
        'commission_type',
        'commission_rate',
        'amount',
        'reading_price',
        'status',
        'approved_at',
        'paid_at',
        'rejected_at',
        'wallet_transaction_id',
        'notes',
        'chat_notified_at',
    ];

    /**
     * การ cast ประเภทข้อมูล
     */
    protected $casts = [
        'level' => 'integer',
        'commission_rate' => 'decimal:2',
        'amount' => 'decimal:2',
        'reading_price' => 'decimal:2',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
        'rejected_at' => 'datetime',
        'chat_notified_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // ===== Relationships =====

    /**
     * ผู้รับคอมมิชชั่น
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * ผู้จ่ายค่าดูดวง (คนดูดวง)
     */
    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /**
     * บิลดูดวงที่เกี่ยวข้อง
     */
    public function reading(): BelongsTo
    {
        return $this->belongsTo(FortuneReading::class, 'fortune_reading_id');
    }

    /**
     * MLM member ผู้รับคอมมิชชั่น
     */
    public function mlmMember(): BelongsTo
    {
        return $this->belongsTo(MlmMember::class, 'mlm_member_id');
    }

    /**
     * MLM member ผู้จ่ายค่าดูดวง
     */
    public function fromMlmMember(): BelongsTo
    {
        return $this->belongsTo(MlmMember::class, 'from_mlm_member_id');
    }

    // ===== Scopes =====

    /**
     * กรองเฉพาะสถานะ pending
     */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * กรองเฉพาะสถานะ approved
     */
    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    /**
     * กรองเฉพาะสถานะ paid
     */
    public function scopePaid($query)
    {
        return $query->where('status', self::STATUS_PAID);
    }

    /**
     * กรองเฉพาะ Level 1 (สายตรง)
     */
    public function scopeLevel1($query)
    {
        return $query->where('level', 1);
    }

    /**
     * กรองเฉพาะ Level 2 (หลาน)
     */
    public function scopeLevel2($query)
    {
        return $query->where('level', 2);
    }

    /**
     * กรองเฉพาะ user ที่ระบุ
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * กรองเฉพาะรายการที่นับเป็นรายได้ (ไม่รวมที่ถูกดึงคืน/ยกเลิก)
     */
    public function scopeEarned($query)
    {
        return $query->whereIn('status', self::EARNED_STATUSES);
    }

    /**
     * กรองเฉพาะสถานะ rejected
     */
    public function scopeRejected($query)
    {
        return $query->where('status', self::STATUS_REJECTED);
    }

    /**
     * ♻️ (F24) แถวที่ถูกดึงคืนเพราะ void บิล (ไม่ใช่แอดมินปฏิเสธเอง) — นำกลับมาจ่ายใหม่ได้เมื่อบิลถูกจ่ายรอบใหม่
     */
    public function scopeReversedByVoid($query)
    {
        return $query->where('status', self::STATUS_REJECTED)
            ->whereNull('rejected_at')
            ->where('notes', 'like', '%'.self::VOID_REVERSAL_NOTE.'%');
    }

    // ===== Helper Methods =====

    /**
     * ตรวจสอบว่าเป็น Level 1 (สายตรง) หรือไม่
     */
    public function isLevel1(): bool
    {
        return $this->level === 1;
    }

    /**
     * ตรวจสอบว่าเป็น Level 2 (หลาน) หรือไม่
     */
    public function isLevel2(): bool
    {
        return $this->level === 2;
    }

    /**
     * ชื่อชั้นภาษาไทย
     */
    public function getLevelNameAttribute(): string
    {
        return match ($this->level) {
            1 => 'สายตรง',
            2 => 'ชั้นหลาน',
            default => "ชั้น {$this->level}",
        };
    }

    /**
     * ชื่อสถานะภาษาไทย
     */
    public function getStatusNameAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'รอดำเนินการ',
            self::STATUS_APPROVED => 'อนุมัติแล้ว',
            self::STATUS_PAID => 'จ่ายแล้ว',
            self::STATUS_REJECTED => 'ปฏิเสธ',
            default => $this->status,
        };
    }

    /**
     * รหัสเหตุผลที่ยอดเข้ากระเป๋ากลางแทนผู้แนะนำ (null = จ่ายให้ผู้แนะนำตามปกติ)
     *
     * อ่านจาก [CENTRAL_FALLBACK:...] ที่ FortuneCommissionService::payToCentralWallet ใส่ใน notes
     */
    public function getCentralReasonCodeAttribute(): ?string
    {
        return preg_match('/\[CENTRAL_FALLBACK:([a-z_]+)\]/', (string) $this->notes, $m) ? $m[1] : null;
    }

    /**
     * เหตุผลที่เข้ากระเป๋ากลาง ภาษาที่แอดมินอ่านเข้าใจ (null = ไม่ใช่รายการกระเป๋ากลาง)
     */
    public function getCentralReasonAttribute(): ?string
    {
        $code = $this->central_reason_code;

        return match ($code) {
            null => null,
            'no_referrer' => 'ลูกค้าไม่มีผู้แนะนำ',
            'sponsor_missing' => 'ไม่พบบัญชีผู้แนะนำ',
            'sponsor_inactive' => 'ตำแหน่งผู้แนะนำถูกปิดหรือไม่มีสิทธิ์รับ',
            'sponsor_no_paid_bill' => 'ผู้แนะนำยังไม่เคยมีบิลที่ชำระแล้ว',
            'no_grandparent' => 'ผู้แนะนำไม่มีผู้แนะนำชั้นบน',
            'grandparent_missing' => 'ไม่พบบัญชีผู้แนะนำชั้นบน',
            'grandparent_inactive' => 'ตำแหน่งผู้แนะนำชั้นบนถูกปิดหรือไม่มีสิทธิ์รับ',
            'grandparent_no_paid_bill' => 'ผู้แนะนำชั้นบนยังไม่เคยมีบิลที่ชำระแล้ว',
            default => "ไม่มีผู้มีสิทธิ์รับ ({$code})",
        };
    }

    /**
     * ชื่อผู้รับสำหรับแสดงผล — กระเป๋ากลางขึ้นว่า "กระเป๋ากลาง", บัญชีที่ไม่ได้ตั้งชื่อใช้เลขผู้ใช้แทนช่องว่าง
     */
    public function getRecipientNameAttribute(): string
    {
        if ($this->central_reason_code !== null) {
            return 'กระเป๋ากลาง';
        }

        return trim((string) $this->user?->name) ?: "ผู้ใช้ #{$this->user_id}";
    }

    // ===== สถานะ Management Methods =====

    /**
     * อนุมัติคอมมิชชั่น (pending → approved)
     *
     * @return bool สำเร็จหรือไม่
     */
    public function approve(): bool
    {
        return $this->transitionFromPending([
            'status' => self::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
    }

    /**
     * ปฏิเสธคอมมิชชั่น (pending → rejected)
     *
     * @param  string|null  $reason  เหตุผลที่ปฏิเสธ
     * @return bool สำเร็จหรือไม่
     */
    public function reject(?string $reason = null): bool
    {
        if ($this->status !== self::STATUS_PENDING) {
            return false;
        }

        $data = [
            'status' => self::STATUS_REJECTED,
            'rejected_at' => now(),
        ];

        if ($reason) {
            $data['notes'] = $reason;
        }

        return $this->transitionFromPending($data);
    }

    /**
     * 🔒 (2026-09-21) เปลี่ยนสถานะเฉพาะตอนแถวยังเป็น pending จริงใน DB
     *
     * เดิมเช็คสถานะจากสำเนาในหน่วยความจำแล้วค่อย update — ชนกับการกดจ่าย (payOut) จาก
     * หลังบ้านอีกที่ (แม่หมอ/จันทรา) แล้วพลิกแถวที่จ่ายแล้วกลับเป็น approved (จ่ายซ้ำได้)
     * หรือเป็น rejected ทั้งที่เงินอยู่ในกระเป๋า → ให้ UPDATE ... WHERE status = pending ตัดสินแทน
     */
    protected function transitionFromPending(array $data): bool
    {
        $changed = static::whereKey($this->getKey())
            ->where('status', self::STATUS_PENDING)
            ->update($data);

        if ($changed !== 1) {
            return false;
        }

        $this->refresh();

        return true;
    }

    /**
     * จ่ายคอมมิชชั่นแล้ว (approved/pending → paid)
     *
     * @param  int|null  $walletTransactionId  ID ของ wallet transaction
     * @return bool สำเร็จหรือไม่
     */
    public function markPaid(?int $walletTransactionId = null): bool
    {
        if (! in_array($this->status, [self::STATUS_PENDING, self::STATUS_APPROVED])) {
            return false;
        }

        $data = [
            'status' => self::STATUS_PAID,
            'paid_at' => now(),
        ];

        if ($walletTransactionId) {
            $data['wallet_transaction_id'] = $walletTransactionId;
        }

        return $this->update($data);
    }

    // ===== สถิติ =====

    /**
     * คำนวณสถิติคอมมิชชั่นดูดวง
     *
     * @param  array  $filters  ตัวกรอง (date_from, date_to, status, level)
     * @return array สถิติรวม — ยอดเงินรวมและยอดราย level ไม่นับรายการที่ถูกปฏิเสธ/ดึงคืน (total_count นับทุกสถานะ)
     */
    public static function getStats(array $filters = []): array
    {
        $query = static::query();

        // ใช้ filter วันที่ถ้ามี
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        // clone query สำหรับแต่ละ stat
        $baseQuery = $query->clone();

        return [
            'total_count' => $baseQuery->clone()->count(),
            'total_amount' => (float) $baseQuery->clone()->earned()->sum('amount'),

            'l1_count' => $baseQuery->clone()->earned()->where('level', 1)->count(),
            'l1_amount' => (float) $baseQuery->clone()->earned()->where('level', 1)->sum('amount'),

            'l2_count' => $baseQuery->clone()->earned()->where('level', 2)->count(),
            'l2_amount' => (float) $baseQuery->clone()->earned()->where('level', 2)->sum('amount'),

            'pending_count' => $baseQuery->clone()->where('status', self::STATUS_PENDING)->count(),
            'pending_amount' => (float) $baseQuery->clone()->where('status', self::STATUS_PENDING)->sum('amount'),

            'approved_count' => $baseQuery->clone()->where('status', self::STATUS_APPROVED)->count(),
            'approved_amount' => (float) $baseQuery->clone()->where('status', self::STATUS_APPROVED)->sum('amount'),

            'paid_count' => $baseQuery->clone()->where('status', self::STATUS_PAID)->count(),
            'paid_amount' => (float) $baseQuery->clone()->where('status', self::STATUS_PAID)->sum('amount'),

            'rejected_count' => $baseQuery->clone()->where('status', self::STATUS_REJECTED)->count(),
            'rejected_amount' => (float) $baseQuery->clone()->where('status', self::STATUS_REJECTED)->sum('amount'),
        ];
    }
}
