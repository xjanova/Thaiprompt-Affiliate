<?php

namespace App\Models\Sourcing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * งาน 1 ชิ้นที่ส่วนขยายใน Chrome มารับไปทำ
 */
class SourcingJob extends Model
{
    public const SEARCH = 'search';

    public const PRODUCT = 'product';

    /** สั่งซื้อที่ต้นทาง (payload: purchase_id, place) */
    public const ORDER = 'order';

    /** เช็กสถานะและเลขพัสดุของที่สั่งไปแล้ว (payload: order_no) */
    public const TRACK = 'track';

    public const ORIGIN_AUTO = 'auto';

    public const ORIGIN_EVE = 'eve';

    public const ORIGIN_MANUAL = 'manual';

    public const ORIGIN_REFRESH = 'refresh';

    public const ORIGIN_BUY = 'buy';

    /** ค้นหาของลดราคาให้ Flash Deals หน้าแรก: เก็บผลไว้กับงาน ไม่นำสินค้าเข้าร้านทางการ (LazadaDealFinds) */
    public const ORIGIN_DEAL = 'deal';

    public const OPEN = ['queued', 'leased', 'processing'];

    /** เลขน้อยทำก่อน */
    public const PRIORITY_CUSTOMER = 10;

    public const PRIORITY_PURCHASE = 20;

    public const PRIORITY_MANUAL = 30;

    /** ราคาน่าจะขยับหรือลูกค้ากำลังจะซื้อ: แซงงานเบื้องหลัง แต่ยังเว้นจังหวะเปิดหน้าเหมือนกัน */
    public const PRIORITY_SOON = 40;

    /** คนติ๊กเลือกมาทีละหลายชิ้น: มาก่อนของที่ระบบหาเอง แต่เว้นจังหวะเปิดหน้าเหมือนกัน */
    public const PRIORITY_PICK = 45;

    public const PRIORITY_AUTO = 50;

    public const PRIORITY_REFRESH = 70;

    protected $fillable = [
        'public_id', 'platform', 'type', 'origin', 'status', 'priority', 'payload', 'result', 'parent_id', 'keyword_id',
        'category_id', 'worker_id', 'for_worker_id', 'query_key', 'lease', 'leased_until', 'attempts', 'error_code', 'error_message', 'finished_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'result' => 'array',
        'attempts' => 'integer',
        'worker_id' => 'integer',
        'for_worker_id' => 'integer',
        'leased_until' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
