<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * เงินที่พักไว้ระหว่างสมาชิกสองฝ่าย 1 ก้อน — เปลี่ยนสถานะผ่าน App\Services\Escrow\EscrowService เท่านั้น
 *
 * @property int $id
 * @property string $kind
 * @property int $reference_id
 * @property string|null $open_key
 * @property string $number
 * @property int $payer_user_id
 * @property int $payee_user_id
 * @property string $amount
 * @property string $gp_percent
 * @property string|null $gp_amount
 * @property string|null $payee_amount
 * @property string|null $refunded_amount
 * @property string $status
 * @property int|null $wallet_hold_id
 * @property int|null $payee_transaction_id
 * @property \Carbon\Carbon|null $release_due_at
 * @property \Carbon\Carbon|null $settled_at
 * @property string|null $settled_reason
 */
class EscrowPayment extends Model
{
    public const HELD = 'held';

    public const DISPUTED = 'disputed';

    /** จ่ายผู้รับแล้ว (อาจคืนผู้จ่ายบางส่วนตามผลตัดสิน) */
    public const RELEASED = 'released';

    /** คืนผู้จ่ายเต็มจำนวน */
    public const REFUNDED = 'refunded';

    /** ยังพักอยู่ */
    public const OPEN = [self::HELD, self::DISPUTED];

    protected $fillable = [
        'kind', 'reference_id', 'open_key', 'number', 'payer_user_id', 'payee_user_id', 'amount', 'gp_percent', 'gp_amount',
        'payee_amount', 'refunded_amount', 'status', 'wallet_hold_id', 'payee_transaction_id', 'release_due_at', 'settled_at', 'settled_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'gp_percent' => 'decimal:2',
        'gp_amount' => 'decimal:2',
        'payee_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'release_due_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }

    public function payee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payee_user_id');
    }

    public function hold(): BelongsTo
    {
        return $this->belongsTo(WalletHold::class, 'wallet_hold_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
