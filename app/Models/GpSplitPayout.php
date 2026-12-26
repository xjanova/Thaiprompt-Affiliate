<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ส่วนแบ่งค่า GP ของออเดอร์ 1 ก้อน (GpSplitService)
 *
 * @property int $id
 * @property int|null $order_id null = ออเดอร์ถูกลบไปแล้ว (ประวัติยังอยู่)
 * @property string $role platform | ceo | keyman | management | central
 * @property int $level ชั้นของผังบริหารสายงาน (role = management)
 * @property int|null $user_id ผู้รับเงิน (null = แพลตฟอร์ม/กระเป๋ากลาง)
 * @property int|null $mlm_member_id
 * @property float $percentage
 * @property float $gp_amount ค่า GP ทั้งออเดอร์ ณ ตอนแบ่ง
 * @property float $amount จำนวนเงินของก้อนนี้
 * @property string $status paid | retained | central | reversed
 * @property string|null $note
 * @property int|null $wallet_transaction_id
 * @property \Carbon\Carbon|null $reversed_at
 */
class GpSplitPayout extends Model
{
    public const ROLE_PLATFORM = 'platform';

    public const ROLE_CEO = 'ceo';

    public const ROLE_KEYMAN = 'keyman';

    public const ROLE_MANAGEMENT = 'management';

    public const ROLE_CENTRAL = 'central';

    public const STATUS_PAID = 'paid';

    public const STATUS_RETAINED = 'retained';

    public const STATUS_CENTRAL = 'central';

    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'order_id',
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
        'reversed_at',
    ];

    protected $casts = [
        'level' => 'integer',
        'percentage' => 'decimal:4',
        'gp_amount' => 'decimal:2',
        'amount' => 'decimal:2',
        'reversed_at' => 'datetime',
    ];

    /**
     * ออเดอร์ที่มาของ GP
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * ออเดอร์อาหาร/ตลาดไทยพร้อมที่มาของ GP — มีเฉพาะแถวที่อ่านผ่าน App\Support\GpPayoutLedger (คอลัมน์ food_order_id)
     */
    public function foodOrder(): BelongsTo
    {
        return $this->belongsTo(FreshMarketOrder::class, 'food_order_id');
    }

    /**
     * เลขออเดอร์สำหรับแสดงผล (ร้านค้า อาหาร หรืองานที่คิดค่าเที่ยว/ค่าหิ้ว) — null = ออเดอร์ถูกลบไปแล้ว
     */
    public function displayOrderNumber(): ?string
    {
        $number = $this->order?->order_number ?? $this->foodOrder?->order_number ?? $this->fee_order_number;

        return (string) ($number ?? $this->order_id ?? $this->food_order_id ?? $this->fee_source_id ?? '') ?: null;
    }

    /**
     * ผู้รับเงิน
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ชื่อบทบาทภาษาไทย
     */
    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_PLATFORM => 'แพลตฟอร์ม',
            self::ROLE_CEO => 'CEO',
            self::ROLE_KEYMAN => 'คีย์แมน / ผู้จัดการเขต',
            self::ROLE_MANAGEMENT => 'ค่าบริหารสายงาน ชั้น '.$this->level,
            self::ROLE_CENTRAL => 'กระเป๋ากลาง (ไม่มีผู้รับ)',
            default => $this->role,
        };
    }
}
