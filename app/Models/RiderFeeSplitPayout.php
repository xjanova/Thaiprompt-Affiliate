<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ส่วนแบ่งจากค่าเที่ยวไรเดอร์และค่าหิ้ว (เจ้าของสั่ง 2026-12-25) — role/status ใช้ค่าเดียวกับ GpSplitPayout
 *
 * @property int $id
 * @property string $source_type trip = ค่าเที่ยว (rider_jobs.id) | errand = ค่าหิ้ว (brand_errands.id) | service = GP ค่างาน (escrow_payments.id)
 * @property int $source_id
 * @property string|null $order_number
 * @property string $role
 * @property int $level
 * @property int|null $user_id
 * @property float $gp_amount ยอดที่นำมาแบ่ง (ครึ่งหนึ่งของส่วนที่ระบบหัก)
 * @property float $amount
 * @property string $status
 */
class RiderFeeSplitPayout extends Model
{
    public const SOURCE_TRIP = 'trip';

    public const SOURCE_ERRAND = 'errand';

    /** GP ค่างานบริการที่จ่ายผ่านระบบ (escrow_payments.id) — นำมาแบ่งทั้งก้อน ไม่ใช่ครึ่งเดียวแบบค่าเที่ยว · คอลัมน์ยาวได้ 10 ตัว */
    public const SOURCE_SERVICE = 'service';

    protected $table = 'rider_fee_split_payouts';

    protected $fillable = [
        'source_type',
        'source_id',
        'order_number',
        'role',
        'level',
        'user_id',
        'mlm_member_id',
        'percentage',
        'gp_amount',
        'amount',
        'status',
        'note',
        'wallet_transaction_id',
    ];

    protected $casts = [
        'level' => 'integer',
        'percentage' => 'decimal:4',
        'gp_amount' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
