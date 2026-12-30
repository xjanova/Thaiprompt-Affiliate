<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ห้องแชทของออเดอร์ (ผู้ซื้อ · ร้าน · ไรเดอร์) — 1 ห้องต่อออเดอร์
 *
 * ผู้ร่วมห้องไม่เก็บในตาราง — คำนวณสดจากออเดอร์ + งานไรเดอร์ปัจจุบันทุกครั้ง (App\Services\OrderChat\OrderChatResolver)
 * ไรเดอร์คืนงาน = ออกจากห้องทันที · ไรเดอร์คนใหม่รับงาน = เห็นประวัติแชททั้งห้อง
 *
 * @property int $id
 * @property string $order_type shop | fresh-market | service | inquiry
 * @property int $order_id
 * @property int|null $last_message_id
 * @property \Illuminate\Support\Carbon|null $last_message_at
 * @property int $message_count
 */
class OrderConversation extends Model
{
    public const TYPE_SHOP = 'shop';

    public const TYPE_FRESH_MARKET = 'fresh-market';

    /** งานเรียกบริการ (ลูกค้า ↔ ผู้ให้บริการที่รับงาน) */
    public const TYPE_SERVICE = 'service';

    /** สายสอบถามร้านที่ยังไม่มีออเดอร์ (order_id = shop_inquiries.id) — โทรอย่างเดียว ไม่มีห้องแชท จึงไม่อยู่ใน ORDER_TYPES */
    public const TYPE_INQUIRY = 'inquiry';

    public const ORDER_TYPES = [self::TYPE_SHOP, self::TYPE_FRESH_MARKET, self::TYPE_SERVICE];

    protected $table = 'order_conversations';

    protected $fillable = [
        'order_type',
        'order_id',
        'last_message_id',
        'last_message_at',
        'message_count',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'last_message_id' => 'integer',
        'last_message_at' => 'datetime',
        'message_count' => 'integer',
    ];

    /**
     * ข้อความในห้อง
     */
    public function messages(): HasMany
    {
        return $this->hasMany(OrderConversationMessage::class, 'conversation_id');
    }

    /**
     * ตัวชี้การอ่านของแต่ละคน
     */
    public function reads(): HasMany
    {
        return $this->hasMany(OrderConversationRead::class, 'conversation_id');
    }

    /**
     * สายโทรของห้องนี้
     */
    public function calls(): HasMany
    {
        return $this->hasMany(OrderCall::class, 'conversation_id');
    }
}
