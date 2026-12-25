<?php

namespace App\Models;

use App\Services\KycAutoCheckService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอถอนรายได้ของเจ้าของบอท
 *
 * @property int $owner_id
 * @property string $request_key รหัสประจำฟอร์ม กันการส่งซ้ำ
 * @property string $amount ยอดที่ขอถอน (บาท)
 * @property string $tax ภาษีหัก ณ ที่จ่าย คิดตอนส่งคำขอ (บาท)
 * @property-read float $net_amount ยอดที่ต้องโอนจริงหลังหักภาษี (บาท)
 * @property string $status processing = รอโอน, paid = โอนแล้ว, cancelled = ยกเลิก (ยอดกลับไปถอนได้)
 * @property string $payout_method bank_transfer หรือ promptpay
 * @property string|null $bank_name
 * @property string $account_number
 * @property string $account_name
 * @property int|null $reviewed_by แอดมินที่กดโอนแล้วหรือยกเลิก
 * @property \Illuminate\Support\Carbon|null $reviewed_at เวลาที่กด
 * @property string|null $cancel_reason เหตุผลที่ยกเลิก
 */
class OwnerPayout extends Model
{
    protected $table = 'ai_owner_payouts';

    protected $fillable = [
        'owner_id',
        'request_key',
        'amount',
        'tax',
        'status',
        'payout_method',
        'bank_name',
        'account_number',
        'account_name',
        'reviewed_by',
        'reviewed_at',
        'cancel_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'tax' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    /** ชื่อสถานะ => ข้อความที่แสดง */
    public const STATUSES = [
        'processing' => 'กำลังดำเนินการ',
        'paid' => 'จ่ายแล้ว',
        'cancelled' => 'ยกเลิก',
    ];

    /**
     * เจ้าของบอทที่ขอถอน
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * แอดมินที่กดโอนแล้วหรือยกเลิก
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * ยอดที่ต้องโอนจริงหลังหักภาษี
     */
    public function getNetAmountAttribute(): float
    {
        return round((float) $this->amount - (float) $this->tax, 2);
    }

    /**
     * ชื่อบัญชีปลายทางเป็นชื่อเดียวกับที่ยืนยันตัวตน (KYC) หรือไม่ (null = ไม่มีชื่อให้เทียบ)
     */
    public function accountNameMatchesKyc(): ?bool
    {
        $normalize = fn (string $name): string => str_replace(' ', '', KycAutoCheckService::normalizeName($name));
        $kycName = $normalize($this->owner?->thai_first_name.' '.$this->owner?->thai_last_name);

        return $kycName === '' ? null : $kycName === $normalize($this->account_name);
    }

    /**
     * สีป้ายสถานะ (tone ของ x-chatbot.badge)
     */
    public function getStatusColorAttribute(): string
    {
        return ['processing' => 'info', 'paid' => 'success', 'cancelled' => 'danger'][$this->status] ?? 'secondary';
    }

    /**
     * บัญชีปลายทางแบบปิดเลข ให้เห็นแค่ 4 ตัวท้าย
     */
    public function getAccountLabelAttribute(): string
    {
        return ($this->bank_name ?? 'พร้อมเพย์').' •••• '.substr($this->account_number, -4);
    }
}
