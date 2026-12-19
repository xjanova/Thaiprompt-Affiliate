<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 🛡️ รายการเงินประกันไรเดอร์ที่แอดมินบันทึก (เงินก้อนนอกระบบ / คืนเงินประกัน)
 *
 * @property int $id
 * @property int $rider_id
 * @property string $type lump_sum|refund
 * @property string $method cash|transfer|wallet
 * @property string $amount
 * @property string $collected_before
 * @property string $collected_after
 * @property string $withheld
 * @property string|null $reference
 * @property string|null $note
 * @property int|null $wallet_transaction_id
 * @property int|null $created_by
 */
class RiderDepositRecord extends Model
{
    public const TYPE_LUMP_SUM = 'lump_sum';

    public const TYPE_REFUND = 'refund';

    public const METHOD_CASH = 'cash';

    public const METHOD_TRANSFER = 'transfer';

    public const METHOD_WALLET = 'wallet';

    protected $fillable = [
        'rider_id',
        'type',
        'method',
        'amount',
        'collected_before',
        'collected_after',
        'withheld',
        'reference',
        'note',
        'wallet_transaction_id',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'collected_before' => 'decimal:2',
        'collected_after' => 'decimal:2',
        'withheld' => 'decimal:2',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTypeTextAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_LUMP_SUM => 'รับเงินประกันก้อน',
            self::TYPE_REFUND => 'คืนเงินประกัน',
            default => $this->type,
        };
    }

    public function getMethodTextAttribute(): string
    {
        return match ($this->method) {
            self::METHOD_CASH => 'เงินสด',
            self::METHOD_TRANSFER => 'โอนเงิน',
            self::METHOD_WALLET => 'เข้ากระเป๋าในระบบ',
            default => $this->method,
        };
    }
}
