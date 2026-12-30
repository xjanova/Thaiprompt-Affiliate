<?php

namespace App\Models\Sourcing;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ต้นทางของสินค้าในร้านทางการที่ดึงมาจากแพลตฟอร์มอื่น (ต้นทุน ค่าส่ง รอบตรวจราคา)
 *
 * status: active ขายอยู่ · unavailable ต้นทางหมด/ปิด · stale ตรวจราคาไม่ได้นานเกินกำหนด (สองอย่างหลังระบบซ่อนสินค้าให้เอง)
 */
class SourcedProduct extends Model
{
    public const ACTIVE = 'active';

    public const UNAVAILABLE = 'unavailable';

    public const STALE = 'stale';

    protected $fillable = [
        'product_id', 'platform', 'item_id', 'url', 'seller_name', 'origin', 'keyword_id', 'markup_percent', 'cost',
        'shipping_cost', 'profit', 'sold_count', 'status', 'status_note', 'fail_count', 'checked_at', 'next_check_at',
        'price_until', 'feed_price', 'feed_checked_at',
    ];

    protected $casts = [
        'markup_percent' => 'float',
        'cost' => 'float',
        'shipping_cost' => 'float',
        'profit' => 'float',
        'checked_at' => 'datetime',
        'next_check_at' => 'datetime',
        'price_until' => 'datetime', // ราคา Flash Sale จบเมื่อไร
        'feed_price' => 'float',
        'feed_checked_at' => 'datetime',
    ];

    /** เช็กกับต้นทางตั้งแต่เวลานี้แล้ว และราคา Flash Sale ที่เห็นตอนนั้นยังไม่จบ */
    public function checkedSince(\DateTimeInterface $since): bool
    {
        return $this->checked_at !== null && $this->checked_at->gte($since)
            && ! ($this->price_until?->isPast() && $this->checked_at->lt($this->price_until));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
