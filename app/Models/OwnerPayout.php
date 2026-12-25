<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอถอนรายได้ของเจ้าของบอท
 *
 * @property int $owner_id
 * @property string $request_key รหัสประจำฟอร์ม กันการส่งซ้ำ
 * @property string $amount ยอดที่ขอถอน (บาท)
 * @property string $status processing = รอโอน, paid = โอนแล้ว, cancelled = ยกเลิก (ยอดกลับไปถอนได้)
 * @property string $payout_method bank_transfer หรือ promptpay
 * @property string|null $bank_name
 * @property string $account_number
 * @property string $account_name
 */
class OwnerPayout extends Model
{
    protected $table = 'ai_owner_payouts';

    protected $fillable = [
        'owner_id',
        'request_key',
        'amount',
        'status',
        'payout_method',
        'bank_name',
        'account_number',
        'account_name',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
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
