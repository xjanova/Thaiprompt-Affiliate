<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * เงินที่ล็อกไว้ในกระเป๋า 1 ก้อน — สร้างและเปลี่ยนสถานะผ่าน App\Services\Wallet\WalletHoldService เท่านั้น
 *
 * @property int $id
 * @property int $wallet_id
 * @property int $user_id
 * @property string $amount
 * @property string $purpose
 * @property string $reference_type
 * @property int $reference_id
 * @property string|null $open_key
 * @property string $status held = ล็อกอยู่ | captured = ตัดจริงแล้ว | released = คืนเข้ายอดใช้ได้แล้ว
 * @property int|null $hold_transaction_id
 * @property int|null $release_transaction_id
 * @property \Carbon\Carbon|null $captured_at
 * @property \Carbon\Carbon|null $released_at
 */
class WalletHold extends Model
{
    public const HELD = 'held';

    public const CAPTURED = 'captured';

    public const RELEASED = 'released';

    protected $fillable = [
        'wallet_id', 'user_id', 'amount', 'purpose', 'reference_type', 'reference_id', 'open_key', 'status',
        'hold_transaction_id', 'release_transaction_id', 'captured_at', 'released_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'captured_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class, 'hold_transaction_id');
    }

    public function isHeld(): bool
    {
        return $this->status === self::HELD;
    }

    public function isReleased(): bool
    {
        return $this->status === self::RELEASED;
    }
}
