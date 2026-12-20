<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ตัวชี้ "อ่านถึงข้อความไหนแล้ว" ของผู้ใช้หนึ่งคนในห้องแชทออเดอร์
 *
 * ใช้ทำป้ายยังไม่อ่าน (ข้อความของคนอื่นที่ id > last_read_message_id) และเครื่องหมาย "อ่านแล้ว"
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $user_id
 * @property int $last_read_message_id
 * @property \Illuminate\Support\Carbon|null $read_at
 */
class OrderConversationRead extends Model
{
    protected $table = 'order_conversation_reads';

    protected $fillable = [
        'conversation_id',
        'user_id',
        'last_read_message_id',
        'read_at',
    ];

    protected $casts = [
        'conversation_id' => 'integer',
        'user_id' => 'integer',
        'last_read_message_id' => 'integer',
        'read_at' => 'datetime',
    ];
}
