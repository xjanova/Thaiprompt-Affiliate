<?php

namespace App\Services\OrderChat;

use App\Models\OrderCall;
use App\Models\OrderConversation;
use App\Models\OrderConversationMessage;

/**
 * จุดเดียวที่ "ประกาศ" เหตุการณ์แชท/โทร — ตอนนี้ไคลเอนต์ดึงเอง (short polling) จึงไม่ต้องทำอะไร
 *
 * เปิดใช้ Reverb/WebSocket ภายหลัง: bind คลาสที่ implement ตัวนี้ใน service container
 * (เช่นยิง broadcast ไปช่อง private-order-chat.{conversation_id}) — โค้ดส่วนอื่นไม่ต้องแก้
 * ไคลเอนต์ยังดึงต่อได้เหมือนเดิมเป็นทางสำรอง
 */
interface OrderChatRealtime
{
    public function messageCreated(OrderConversation $conversation, OrderConversationMessage $message): void;

    public function conversationRead(OrderConversation $conversation, int $userId, int $lastReadMessageId): void;

    public function callChanged(OrderCall $call): void;
}
