<?php

namespace App\Services\OrderChat;

use App\Jobs\SendOrderCallPush;
use App\Models\OrderCall;
use App\Models\OrderConversationMessage;
use App\Models\ShopInquiry;
use App\Models\User;
use App\Services\Moderation\PartyBlockService;
use App\Services\Moderation\PartyCatalog;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * แจ้งเตือนแชท/โทรออเดอร์ = กล่องแจ้งเตือนเว็บ + แอป + push มือถือ (Expo / FCM ตรง) — ❌ ห้าม LINE push
 *
 * - ข้อความใหม่ → ผู้ร่วมห้องคนอื่น (type order_chat_message · ช่อง Android "messages")
 *     ข้าม: คนที่เปิดหน้าแชทนี้อยู่ (ดึง /poll ภายใน viewing_seconds) · ผู้รับที่บล็อกกับผู้ส่ง (ทางใดทางหนึ่ง)
 *     กันเด้งรัว: ผู้รับคนเดียวกันในห้องเดียวกัน ≤ 1 ครั้ง / notify_throttle_seconds (ข้อความต่อๆ ไปเห็นจากป้ายยังไม่อ่าน)
 * - สายเข้า → push ความสำคัญสูงทันที (SendOrderCallPush หลังส่ง response) · ไม่รับสาย → แจ้งเตือน "โทรไม่ได้รับ"
 *
 * ห้าม throw — แจ้งเตือนล้มต้องไม่ทำให้การส่งข้อความ/โทรล้ม
 */
class OrderChatNotifier
{
    public const TYPE_MESSAGE = 'order_chat_message';

    public const TYPE_CALL = 'order_call';

    public const TYPE_MISSED_CALL = 'order_call_missed';

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly PartyBlockService $blocks,
    ) {}

    /**
     * ผู้ใช้กำลังเปิดหน้าแชทของห้องนี้ (เรียกทุกครั้งที่ดึงข้อความ)
     */
    public static function markViewing(int $conversationId, int $userId): void
    {
        try {
            Cache::put(self::viewingKey($conversationId, $userId), 1, (int) config('order_chat.poll.viewing_seconds', 12));
        } catch (\Throwable) {
            // cache ล่ม = แค่ได้ push เพิ่ม
        }
    }

    public static function isViewing(int $conversationId, int $userId): bool
    {
        try {
            return Cache::has(self::viewingKey($conversationId, $userId));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * มีข้อความใหม่ → แจ้งผู้ร่วมห้องคนอื่น (หลัง transaction commit)
     */
    public function messageSent(OrderChatContext $context, OrderConversationMessage $message): void
    {
        $run = function () use ($context, $message) {
            try {
                $this->sendMessageNotifications($context, $message);
            } catch (\Throwable $e) {
                Log::warning('OrderChatNotifier: message notify failed', ['message_id' => $message->id, 'error' => $e->getMessage()]);
            }
        };

        try {
            DB::afterCommit($run);
        } catch (\RuntimeException) {
            $run();
        }
    }

    /**
     * สายเข้า → push ทันที
     */
    public function callRinging(OrderChatContext $context, OrderCall $call): void
    {
        try {
            $callerName = $context->nameOf($call->caller_user_id) ?? 'ผู้ติดต่อ';
            $roleLabel = $context->roleLabel($call->caller_role);

            $data = [
                'type' => self::TYPE_CALL,
                'event' => 'ringing',
                'call_id' => (int) $call->id,
                'order_type' => $context->orderType,
                'order_id' => $context->orderId(),
                'caller_name' => $callerName,
                'caller_role' => $call->caller_role,
                'role' => $call->callee_role,
                'channel' => 'important',
                'ring_expires_at' => $call->ring_expires_at?->toIso8601String(),
            ];

            $job = new SendOrderCallPush(
                (int) $call->id,
                (int) $call->callee_user_id,
                "📞 {$roleLabel} {$callerName} กำลังโทรหาคุณ",
                $context->isInquiry()
                    ? 'โทรสอบถาม '.$context->orderNumber().' · แตะเพื่อรับสาย (โทรฟรีผ่านแอป)'
                    : $context->noun().' '.$context->orderNumber().' · แตะเพื่อรับสาย (โทรฟรีผ่านแอป)',
                $data,
                $context->isInquiry(),
            );

            $this->sendCallPush($job);
        } catch (\Throwable $e) {
            Log::warning('OrderChatNotifier: ring push failed', ['call_id' => $call->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * สายสอบถามที่รับหรือปฏิเสธไปแล้ว → เครื่องอื่นของร้านเลิกดัง (สายที่ไม่ได้รับใช้ callMissed ซึ่งแทนที่ให้เอง)
     */
    public function callSettled(OrderChatContext $context, OrderCall $call): void
    {
        try {
            $answered = $call->status === OrderCall::STATUS_ACCEPTED;

            $this->sendCallPush(new SendOrderCallPush(
                (int) $call->id,
                (int) $call->callee_user_id,
                $answered ? '📞 รับสายแล้ว' : '📞 สายนี้จบแล้ว',
                $context->orderNumber(),
                $this->payload($context, self::TYPE_CALL, $call->callee_role) + ['event' => 'settled', 'call_id' => (int) $call->id],
                true,
                true,
            ));
        } catch (\Throwable $e) {
            Log::warning('OrderChatNotifier: settle push failed', ['call_id' => $call->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ส่งหลังตอบกลับผู้ใช้แล้ว — ไม่รอคิว (เรื่องสายต้องถึงเร็ว)
     */
    private function sendCallPush(SendOrderCallPush $job): void
    {
        if (app()->runningInConsole()) {
            dispatch_sync($job);
        } else {
            dispatch($job)->afterResponse();
        }
    }

    /**
     * สายที่ไม่ได้รับ → แจ้งเตือนผู้รับสาย (กล่องแจ้งเตือน + push ปกติ)
     */
    public function callMissed(OrderChatContext $context, OrderCall $call): void
    {
        try {
            $callee = User::query()->find($call->callee_user_id);
            if (! $callee) {
                return;
            }

            $callerName = $context->nameOf($call->caller_user_id) ?? 'ผู้ติดต่อ';
            $inquiry = $context->isInquiry();

            $this->notifications->create(
                $callee,
                self::TYPE_MISSED_CALL,
                '📞 โทรไม่ได้รับจาก '.$context->roleLabel($call->caller_role).' '.$callerName,
                $inquiry
                    ? 'โทรสอบถาม '.$context->orderNumber().' · แตะเพื่อดูรายการสาย'
                    : $context->noun().' '.$context->orderNumber().' · แตะเพื่อเปิดแชทแล้วโทรกลับ',
                $this->payload($context, self::TYPE_MISSED_CALL, $call->callee_role) + ['call_id' => (int) $call->id],
                $this->webUrl($context),
                $inquiry ? 'ดูรายการสาย' : 'เปิดแชท',
                'normal',
            );
        } catch (\Throwable $e) {
            Log::warning('OrderChatNotifier: missed call notify failed', ['call_id' => $call->id, 'error' => $e->getMessage()]);
        }
    }

    private function sendMessageNotifications(OrderChatContext $context, OrderConversationMessage $message): void
    {
        if ($message->type === OrderConversationMessage::TYPE_SYSTEM || ! $context->conversation) {
            return;
        }

        $senderId = (int) $message->sender_user_id;
        $senderRole = (string) $message->sender_role;
        $senderName = $context->nameOf($senderId) ?? $context->roleLabel($senderRole);
        $conversationId = (int) $context->conversation->id;

        $recipients = User::query()->whereIn('id', $context->otherUserIds($senderId))->get();
        foreach ($recipients as $user) {
            $recipientRole = (string) $context->roleOf((int) $user->id);

            if (self::isViewing($conversationId, (int) $user->id)) {
                continue;
            }

            if ($senderId > 0 && $this->blockedEitherWay((int) $user->id, $recipientRole, $senderId, $senderRole)) {
                continue;
            }

            if (! Cache::add("order_chat:{$conversationId}:notify:{$user->id}", 1, (int) config('order_chat.limits.notify_throttle_seconds', 45))) {
                continue;
            }

            $this->notifications->create(
                $user,
                self::TYPE_MESSAGE,
                '💬 '.$context->roleLabel($senderRole).' '.$senderName,
                $context->noun().' '.$context->orderNumber().': '.$this->preview($message),
                $this->payload($context, self::TYPE_MESSAGE, $recipientRole) + ['message_id' => (int) $message->id],
                $this->webUrl($context),
                'เปิดแชท',
                'normal',
            );
        }
    }

    /**
     * payload ของ push — แอปเปิดหน้า /order-chat/{order_type}/{order_id}
     *
     * @return array<string, mixed>
     */
    private function payload(OrderChatContext $context, string $type, string $role): array
    {
        return [
            'type' => $type,
            'role' => $role,
            'order_type' => $context->orderType,
            'order_id' => $context->orderId(),
            'order_number' => $context->orderNumber(),
            'conversation_id' => (int) ($context->conversation?->id ?? 0),
            'screen' => $context->isInquiry() ? 'shop-calls' : 'order-chat',
            'channel' => 'messages',
        ];
    }

    /**
     * ลิงก์เว็บ: /order-chat/{type}/{id}/open พาไปหน้าออเดอร์ที่ถูกต้องตามบทบาทแล้วเปิดแชทให้
     */
    private function webUrl(OrderChatContext $context): string
    {
        // สายสอบถามไม่มีห้องแชท → หน้ารายการสายของร้านชนิดนั้น
        if ($context->order instanceof ShopInquiry) {
            return route($context->order->shop_type === ShopInquiry::SHOP_STORE ? 'seller.calls.index' : 'taladsod.seller.calls');
        }

        return url('/order-chat/'.$context->orderType.'/'.$context->orderId().'/open');
    }

    private function preview(OrderConversationMessage $message): string
    {
        return match ($message->type) {
            OrderConversationMessage::TYPE_IMAGE => '📷 ส่งรูปภาพ'.($message->body ? ': '.Str::limit((string) $message->body, 60) : ''),
            OrderConversationMessage::TYPE_VOICE => '🎤 ส่งข้อความเสียง',
            OrderConversationMessage::TYPE_LOCATION => '📍 ส่งตำแหน่ง',
            OrderConversationMessage::TYPE_CALL => (string) $message->body,
            default => Str::limit(trim(preg_replace('/\s+/u', ' ', (string) $message->body) ?? ''), 100),
        };
    }

    private function blockedEitherWay(int $userA, string $roleA, int $userB, string $roleB): bool
    {
        if (! PartyCatalog::isRole($roleA) || ! PartyCatalog::isRole($roleB)) {
            return false;
        }

        try {
            return $this->blocks->isBlockedEitherWay($userA, $roleA, $userB, $roleB);
        } catch (\Throwable) {
            return false; // ระบบบล็อกยังไม่พร้อม = ไม่กัน
        }
    }

    private static function viewingKey(int $conversationId, int $userId): string
    {
        return "order_chat:{$conversationId}:viewing:{$userId}";
    }
}
