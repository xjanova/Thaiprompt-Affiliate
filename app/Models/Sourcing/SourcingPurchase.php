<?php

namespace App\Models\Sourcing;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ของ 1 บรรทัดที่ลูกค้าจ่ายแล้ว และต้องสั่งต่อที่ต้นทาง
 */
class SourcingPurchase extends Model
{
    public const WAITING = 'waiting';

    public const ATTENTION = 'attention';

    public const ORDERED = 'ordered';

    public const SHIPPED = 'shipped';

    public const CANCELLED = 'cancelled';

    public const LABELS = [
        self::WAITING => 'รอสั่งซื้อ',
        self::ATTENTION => 'ต้องตรวจสอบ',
        self::ORDERED => 'สั่งแล้ว รอเลขพัสดุ',
        self::SHIPPED => 'ส่งแล้ว',
        self::CANCELLED => 'ยกเลิก',
    ];

    protected $fillable = [
        'order_id', 'order_item_id', 'product_id', 'platform', 'item_id', 'sku_id', 'variant_label', 'url', 'quantity',
        'expected_cost', 'current_cost', 'actual_cost', 'status', 'external_order_no', 'tracking_number', 'carrier', 'note',
        'handled_by', 'ordered_at', 'shipped_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'expected_cost' => 'float',
        'current_cost' => 'float',
        'actual_cost' => 'float',
        'ordered_at' => 'datetime',
        'shipped_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
