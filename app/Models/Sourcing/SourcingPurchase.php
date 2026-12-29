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
        'prepared_at', 'prepared_total', 'wallet_balance', 'approved_by', 'approved_at', 'placing_at', 'buy_tries', 'buy_note',
        'payment_method', 'worker_id', 'tracking_status', 'tracking_note', 'tracking_checked_at', 'parcel_delivered_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'expected_cost' => 'float',
        'current_cost' => 'float',
        'actual_cost' => 'float',
        'cost_checked_at' => 'datetime',
        'ordered_at' => 'datetime',
        'shipped_at' => 'datetime',
        'prepared_total' => 'float',
        'wallet_balance' => 'float',
        'buy_tries' => 'integer',
        'worker_id' => 'integer',
        'prepared_at' => 'datetime',
        'approved_at' => 'datetime',
        'placing_at' => 'datetime',
        'tracking_checked_at' => 'datetime',
        'parcel_delivered_at' => 'datetime',
    ];

    /** รายการที่ยังไม่ได้สั่งที่ต้นทาง (เครื่องกดสั่งไปแล้วแต่ยังไม่รู้ผล = ไม่นับ กันสั่งซ้ำ) */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('external_order_no')->whereNull('placing_at')->whereIn('status', [self::WAITING, self::ATTENTION]);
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

    /**
     * ที่อยู่แยกช่องสำหรับกรอกฟอร์มของต้นทาง (ช่องไหนไม่มีเป็นข้อความว่าง ส่วนขยายจะไม่เดาให้)
     *
     * @return array{name: string, phone: string, line: string, sub_district: string, district: string, province: string, postal_code: string}
     */
    public function shipTo(): array
    {
        $a = is_array($this->order?->shipping_address_snapshot) ? $this->order->shipping_address_snapshot : [];
        $get = fn (string ...$keys) => trim((string) collect($keys)->map(fn ($k) => $a[$k] ?? null)->first(fn ($v) => filled($v)));
        $phone = (string) preg_replace('/\D/', '', $get('phone_number', 'phone'));

        return [
            'name' => $get('recipient_name', 'name'),
            'phone' => (string) preg_replace('/^66(?=\d{9}$)/', '0', $phone),
            'line' => trim($get('address_line_1').' '.$get('address_line_2')),
            'sub_district' => $get('sub_district', 'subdistrict'),
            'district' => $get('district'),
            'province' => $get('province'),
            'postal_code' => $get('postal_code'),
        ];
    }

    /** สั่งแล้วและรู้เลขคำสั่งซื้อที่ใช้เปิดดูที่ Lazada ได้ */
    public function canTrack(): bool
    {
        return $this->platform === 'lazada' && in_array($this->status, [self::ORDERED, self::SHIPPED], true)
            && preg_match('/^\d{8,25}$/', (string) $this->external_order_no) === 1;
    }

    /** ลูกค้าจ่ายแล้วและยังไม่ยกเลิก */
    public function isPayable(): bool
    {
        return $this->order?->payment_status === 'paid' && ! in_array($this->order->status, ['cancelled', 'refunded'], true);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** เครื่องที่เตรียมหรือสั่งรายการนี้ (null = คนสั่งเอง หรือยังไม่มีเครื่องไหนเตรียม) */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(SourcingWorker::class, 'worker_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
