<?php

namespace App\Models\Sourcing;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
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
        'handled_by', 'cost_checked_at', 'ordered_at', 'shipped_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'expected_cost' => 'float',
        'current_cost' => 'float',
        'actual_cost' => 'float',
        'cost_checked_at' => 'datetime',
        'ordered_at' => 'datetime',
        'shipped_at' => 'datetime',
    ];

    /** รายการที่ยังไม่ได้สั่งที่ต้นทาง */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('external_order_no')->whereIn('status', [self::WAITING, self::ATTENTION]);
    }

    /** ลิงก์ที่เปิดมาเป็นตัวเลือกที่ลูกค้าซื้อเลย กันสั่งผิดสีผิดขนาด */
    public function buyUrl(): string
    {
        return $this->platform === 'lazada' && ctype_digit((string) $this->sku_id)
            ? (string) preg_replace('/(-i\d+)\.html$/', '$1-s'.$this->sku_id.'.html', $this->url)
            : $this->url;
    }

    /**
     * ชื่อ เบอร์ และที่อยู่ผู้รับ (ออเดอร์เก่าเก็บที่อยู่แยกช่อง ออเดอร์ใหม่มี full_address)
     *
     * @return array{name: string, phone: string, address: string, notes: string}
     */
    public static function recipient(?Order $order): array
    {
        $a = is_array($order?->shipping_address_snapshot) ? $order->shipping_address_snapshot : [];
        $parts = array_filter(array_map(fn ($key) => trim((string) ($a[$key] ?? '')), ['address_line_1', 'address_line_2', 'sub_district', 'district', 'province', 'postal_code']));

        return [
            'name' => trim((string) ($a['recipient_name'] ?? $a['name'] ?? '')),
            'phone' => trim((string) ($a['phone_number'] ?? $a['phone'] ?? '')),
            'address' => trim((string) ($a['full_address'] ?? '')) ?: (implode(' ', $parts) ?: trim((string) ($a['address'] ?? ''))),
            'notes' => trim((string) ($a['notes'] ?? '')),
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
