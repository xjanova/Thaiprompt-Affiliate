<?php

namespace App\Services\OrderChat;

use App\Models\OrderCall;
use App\Models\OrderConversation;
use App\Models\OrderConversationMessage;

/**
 * realtime แบบดึงเอง (ค่าเริ่มต้น) — ไม่ต้องประกาศอะไร ไคลเอนต์ดึง /poll ทุก 3 วินาที (โทร 1.5 วินาที)
 */
class PollingOrderChatRealtime implements OrderChatRealtime
{
    public function messageCreated(OrderConversation $conversation, OrderConversationMessage $message): void {}

    public function conversationRead(OrderConversation $conversation, int $userId, int $lastReadMessageId): void {}

    public function callChanged(OrderCall $call): void {}

    /**
     * ตัวที่ใช้จริง (มีการ bind ไว้ = ใช้ตัวนั้น)
     */
    public static function resolve(): OrderChatRealtime
    {
        return app()->bound(OrderChatRealtime::class) ? app(OrderChatRealtime::class) : new self;
    }
}
