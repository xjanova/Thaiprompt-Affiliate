<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * สินค้าที่ร้านนำมาขายในไลฟ์ พร้อมราคาไลฟ์และโควตา
 *
 * @property int $id
 * @property int $live_session_id
 * @property int $product_id
 * @property string|null $live_price ราคาพิเศษตอนไลฟ์ (null = ราคาปกติ)
 * @property int|null $quota จำนวนที่ขายราคาไลฟ์ได้ (null = ไม่จำกัด)
 * @property int $sold_qty จำนวนที่สั่งไปแล้วระหว่างไลฟ์
 * @property int|null $per_buyer_limit จำกัดต่อผู้ซื้อ 1 คน
 */
class LiveSessionProduct extends Model
{
    protected $table = 'live_session_products';

    protected $fillable = [
        'live_session_id',
        'product_id',
        'live_price',
        'quota',
        'per_buyer_limit',
        'sort_order',
    ];

    protected $casts = [
        'live_price' => 'decimal:2',
        'quota' => 'integer',
        'sold_qty' => 'integer',
        'per_buyer_limit' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * ไลฟ์ที่สินค้านี้อยู่
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }

    /**
     * สินค้าจริงในร้าน
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * จำนวนที่ยังขายราคาไลฟ์ได้ (null = ไม่จำกัด)
     */
    public function remainingQuota(): ?int
    {
        if ($this->quota === null) {
            return null;
        }

        return max(0, (int) $this->quota - (int) $this->sold_qty);
    }

    /**
     * ราคาไลฟ์ที่ใช้ได้กับสินค้านี้ — ต้องมากกว่า 0 และถูกกว่าราคาปกติ ไม่งั้นถือว่าไม่มีราคาไลฟ์
     */
    public function effectiveLivePrice(float $normalPrice): ?float
    {
        if ($this->live_price === null) {
            return null;
        }

        $price = round((float) $this->live_price, 2);

        return $price > 0 && $price < round($normalPrice, 2) ? $price : null;
    }
}
