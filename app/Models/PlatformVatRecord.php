<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * VAT ที่แพลตฟอร์มนำส่งแทนร้าน 1 รายการขาย
 *
 * ร้านที่จด VAT ขอใบกำกับภาษีที่ชำระแล้วได้ — แถวที่มี tax_invoice_request_id แล้วขอซ้ำไม่ได้ (กันเคลมซ้ำ)
 *
 * @property int $id
 * @property int $seller_id
 * @property int|null $store_id
 * @property string $source_type pos|order
 * @property int $source_id
 * @property string $sale_amount ยอดขายรวม VAT
 * @property string $base_amount มูลค่าก่อน VAT
 * @property string $vat_rate
 * @property string $vat_amount
 * @property string $collected_from buyer|seller
 * @property \Carbon\Carbon $tax_period วันแรกของเดือนภาษี
 * @property int|null $tax_invoice_request_id
 */
class PlatformVatRecord extends Model
{
    public const SOURCE_POS = 'pos';

    public const SOURCE_ORDER = 'order';

    public const FROM_BUYER = 'buyer';

    public const FROM_SELLER = 'seller';

    protected $fillable = [
        'seller_id',
        'store_id',
        'source_type',
        'source_id',
        'sale_amount',
        'base_amount',
        'vat_rate',
        'vat_amount',
        'collected_from',
        'tax_period',
        'tax_invoice_request_id',
    ];

    protected $casts = [
        'sale_amount' => 'decimal:2',
        'base_amount' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'tax_period' => 'date',
    ];

    /**
     * บันทึก VAT ของรายการขาย 1 รายการ (เรียกซ้ำได้ — แหล่งเดิมจะไม่ถูกบันทึกซ้ำ)
     *
     * @param  float  $saleAmount  ยอดขายรวม VAT (POS = ราคาหน้าร้าน · ออเดอร์ = ยอดที่ต้องเสียภาษี + VAT)
     */
    public static function recordOnce(
        int $sellerId,
        ?int $storeId,
        string $sourceType,
        int $sourceId,
        float $saleAmount,
        float $vatAmount,
        float $vatRate,
        string $collectedFrom,
        \DateTimeInterface $soldAt,
    ): ?self {
        if ($vatAmount <= 0 || $sellerId <= 0 || $sourceId <= 0) {
            return null;
        }

        return static::firstOrCreate(
            ['source_type' => $sourceType, 'source_id' => $sourceId],
            [
                'seller_id' => $sellerId,
                'store_id' => $storeId,
                'sale_amount' => round($saleAmount, 2),
                'base_amount' => round($saleAmount - $vatAmount, 2),
                'vat_rate' => round($vatRate, 2),
                'vat_amount' => round($vatAmount, 2),
                'collected_from' => $collectedFrom,
                'tax_period' => \Illuminate\Support\Carbon::instance($soldAt)->startOfMonth()->toDateString(),
            ]
        );
    }

    /**
     * ร้านผู้ขาย
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * แถวที่ยังไม่ถูกขอใบกำกับภาษี
     */
    public function scopeUnclaimed(Builder $query): Builder
    {
        return $query->whereNull('tax_invoice_request_id');
    }

    /**
     * แถวที่รายการขายต้นทางยังมีผลอยู่ — ออเดอร์ที่คืนเงิน/ยกเลิก หรือบิล POS ที่ยกเลิก/คืนเงินแล้ว
     * ไม่นับ (ผู้ซื้อได้ VAT คืนไปแล้ว ห้ามออกใบกำกับภาษีให้ร้านเคลม)
     */
    public function scopeStillValid(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $q) use ($table) {
            $q->where(function (Builder $o) use ($table) {
                $o->where("{$table}.source_type", self::SOURCE_ORDER)
                    ->whereExists(fn ($s) => $s->selectRaw('1')->from('orders')
                        ->whereColumn('orders.id', "{$table}.source_id")
                        ->whereNotIn('orders.payment_status', ['refunded'])
                        ->whereNotIn('orders.status', ['cancelled', 'refunded']));
            })->orWhere(function (Builder $p) use ($table) {
                $p->where("{$table}.source_type", self::SOURCE_POS)
                    ->whereExists(fn ($s) => $s->selectRaw('1')->from('pos_transactions')
                        ->whereColumn('pos_transactions.id', "{$table}.source_id")
                        ->where('pos_transactions.status', 'completed'));
            });
        });
    }
}
