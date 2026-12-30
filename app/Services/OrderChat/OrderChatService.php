<?php

namespace App\Services\OrderChat;

use App\Models\OrderCall;
use App\Models\OrderConversation;
use App\Models\OrderConversationMessage;
use App\Models\OrderConversationRead;
use App\Models\User;
use App\Services\Moderation\ModerationException;
use App\Services\Moderation\PartyBlockService;
use App\Services\Moderation\PartyCatalog;
use App\Services\Moderation\PartyModerationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * 💬 แชทออเดอร์ (ผู้ซื้อ · ร้าน · ไรเดอร์) และงานเรียกบริการ (ลูกค้า · ผู้ให้บริการ) — จุดเดียวของการอ่าน/ส่ง/อ่านแล้ว/รายงานข้อความ
 *
 * สิทธิ์: เฉพาะผู้ร่วมห้อง (คำนวณสดจากออเดอร์) — คนอื่นได้ 404 เหมือนไม่มีห้อง (กัน IDOR)
 * ห้องอ่านอย่างเดียวหลังออเดอร์ส่งถึง/ยกเลิกเกิน N ชั่วโมง (ตั้งได้ในหน้าแอดมิน)
 *
 * 🚫 การบล็อก (PartyBlockService) — ตัดสินใจ 2026-12-20:
 *   ระบบกระจายงานกันไรเดอร์ที่บล็อกกับร้าน/ผู้ซื้อไม่ให้ได้งานอยู่แล้ว คู่ที่บล็อกกันจึงมาเจอกันในห้องได้
 *   เฉพาะกรณีบล็อก "ระหว่าง" ออเดอร์ที่กำลังวิ่ง — ตอนนั้นของยังต้องส่งให้ถึง
 *   ⇒ ข้อความในห้องยังส่งได้ (ติดต่อเรื่องส่งของต้องไม่ขาด และทุกข้อความอยู่ในห้องที่แอดมินตรวจได้)
 *   ⇒ แต่ผู้ที่บล็อกไม่ได้รับ push จากอีกฝ่าย และ **โทรหากันไม่ได้** (โทร = ช่องทางคุกคามที่ตรวจย้อนหลังไม่ได้)
 */
class OrderChatService
{
    public const PAGE_SIZE = 40;

    /** ข้อความตอบเร็วตามบทบาท */
    public const QUICK_REPLIES = [
        PartyCatalog::ROLE_RIDER => [
            'ถึงแล้วนะครับ/ค่ะ',
            'อีก 5 นาทีถึงนะครับ/ค่ะ',
            'รอสักครู่นะครับ/ค่ะ',
            'อยู่หน้าบ้านแล้ว',
            'กำลังไปรับของที่ร้าน',
            'รับของแล้ว กำลังไปส่ง',
            'หาที่อยู่ไม่เจอ ช่วยส่งหมุดให้หน่อย',
        ],
        PartyCatalog::ROLE_STORE => [
            'กำลังเตรียมของ',
            'อีก 5 นาทีเสร็จนะครับ/ค่ะ',
            'ของพร้อมแล้ว',
            'ของหมด เปลี่ยนเป็นอันนี้ได้ไหม',
            'รอสักครู่นะครับ/ค่ะ',
        ],
        PartyCatalog::ROLE_BUYER => [
            'รอสักครู่นะครับ/ค่ะ',
            'กำลังลงไปรับ',
            'ฝากไว้หน้าบ้านได้เลย',
            'ถึงแล้วโทรหาได้เลย',
        ],
        PartyCatalog::ROLE_PROVIDER => [
            'สวัสดีครับ/ค่ะ รับงานแล้วนะ',
            'ขอโทรคุยรายละเอียดหน่อยได้ไหม',
            'ช่วยส่งรูปเพิ่มให้หน่อย',
            'กำลังออกเดินทาง',
            'อีก 10 นาทีถึงนะครับ/ค่ะ',
            'ถึงแล้วนะครับ/ค่ะ',
            'ส่งสรุปราคาและเวลาให้แล้ว ดูในหน้างานได้เลย',
        ],
    ];

    /** ลูกค้าของงานเรียกบริการ (คนละเรื่องกับผู้ซื้อที่รอของมาส่ง) */
    public const SERVICE_CUSTOMER_REPLIES = [
        'สะดวกคุยตอนนี้ โทรมาได้เลย',
        'ค่างานประมาณเท่าไร',
        'มาถึงได้กี่โมง',
        'ส่งรูปเพิ่มให้นะ',
        'มีที่จอดรถหน้าบ้าน',
        'ถึงแล้วโทรหาได้เลย',
    ];

    /** ชนิดไฟล์รูปที่รับ → นามสกุล */
    public const IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'image/heif' => 'heic',
    ];

    /** ชนิดไฟล์เสียงที่รับ → นามสกุล (m4a ถูกตรวจเป็น video/mp4 · webm เสียงล้วนถูกตรวจเป็น video/webm บ่อย) */
    public const VOICE_MIMES = [
        'audio/mp4' => 'm4a',
        'audio/m4a' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/aac' => 'aac',
        'audio/x-hx-aac-adts' => 'aac',
        'audio/mpeg' => 'mp3',
        'audio/webm' => 'webm',
        'audio/ogg' => 'ogg',
        'video/mp4' => 'm4a',
        'video/webm' => 'webm',
        'video/3gpp' => '3gp',
        'audio/3gpp' => '3gp',
    ];

    public function __construct(
        private readonly OrderChatResolver $resolver,
        private readonly OrderChatSettings $settings,
        private readonly OrderChatMediaStorage $media,
        private readonly OrderChatNotifier $notifier,
        private readonly PartyBlockService $blocks,
    ) {}

    // =====================================================
    // เข้าห้อง
    // =====================================================

    /**
     * เปิดห้องของออเดอร์สำหรับผู้ใช้คนนี้ (สร้างห้องถ้ายังไม่มี)
     *
     * @throws OrderChatException
     */
    public function open(User $user, string $orderType, int $orderId): OrderChatContext
    {
        if (! $this->settings->enabled()) {
            throw OrderChatException::make(OrderChatException::DISABLED, 'ระบบแชทออเดอร์ปิดปรับปรุงชั่วคราว', 503);
        }

        $context = $this->resolver->context($orderType, $orderId);
        if (! $context || ! $context->isParticipant((int) $user->id)) {
            throw OrderChatException::make(OrderChatException::NOT_FOUND, 'ยังไม่มีห้องแชทนี้ หรือคุณไม่ได้อยู่ในห้องแล้ว', 404);
        }

        $this->resolver->ensureConversation($context);

        return $context;
    }

    /**
     * สรุปป้ายบนหน้าออเดอร์ (ไม่สร้างห้อง) — ไม่ใช่ผู้ร่วมห้อง/ไม่มีห้อง = available false
     *
     * @return array{available: bool, unread: int, writable: bool, calls_enabled: bool}
     */
    public function badge(User $user, string $orderType, int $orderId): array
    {
        $none = ['available' => false, 'unread' => 0, 'writable' => false, 'calls_enabled' => false];
        if (! $this->settings->enabled()) {
            return $none;
        }

        $context = $this->resolver->context($orderType, $orderId);
        if (! $context || ! $context->isParticipant((int) $user->id)) {
            return $none;
        }

        return [
            'available' => true,
            'unread' => $context->conversation ? $this->unreadCount($context->conversation, (int) $user->id, $context->visibleSince((int) $user->id)) : 0,
            'writable' => $context->writable(),
            'calls_enabled' => $this->callsOpen($context),
        ];
    }

    /**
     * ห้องนี้โทรผ่านระบบได้ตอนนี้ไหม — สวิตช์แอดมินเปิด + ออเดอร์ยังไม่จบ (โทรนอกออเดอร์ไม่ได้)
     */
    public function callsOpen(OrderChatContext $context): bool
    {
        return $this->settings->callsEnabled() && $context->callable();
    }

    // =====================================================
    // อ่าน
    // =====================================================

    /**
     * ข้อมูลห้องเต็ม (เปิดหน้าแชทครั้งแรก)
     *
     * @return array<string, mixed>
     */
    public function present(OrderChatContext $context, User $viewer, ?OrderCall $activeCall = null): array
    {
        $conversation = $context->conversation;
        $viewerId = (int) $viewer->id;
        $role = (string) $context->roleOf($viewerId);

        $visible = $this->visibleMessages($context, $viewerId);
        $messages = (clone $visible)
            ->orderByDesc('id')
            ->limit(self::PAGE_SIZE)
            ->get()
            ->reverse()
            ->values();

        $participants = [];
        foreach ($context->participants as $p) {
            $participants[] = [
                'user_id' => $p['user_id'],
                'role' => $p['role'],
                'role_label' => $context->roleLabel($p['role']),
                'name' => $p['name'],
                'is_me' => $p['user_id'] === $viewerId,
                'can_call' => $p['user_id'] !== $viewerId && $this->callsOpen($context) && $this->canCallBetween($context, $viewerId, $p['user_id']),
            ];
        }

        return [
            'conversation_id' => (int) $conversation->id,
            'order' => [
                'type' => $context->orderType,
                'id' => $context->orderId(),
                'number' => $context->orderNumber(),
            ],
            'me' => ['user_id' => $viewerId, 'role' => $role, 'role_label' => $context->roleLabel($role)],
            'participants' => $participants,
            'writable' => $context->writable(),
            'closes_at' => $context->closesAt()?->toIso8601String(),
            'calls_enabled' => $this->callsOpen($context),
            'max_call_minutes' => $this->settings->maxCallMinutes(),
            'quick_replies' => $context->isService() && $role === PartyCatalog::ROLE_BUYER
                ? self::SERVICE_CUSTOMER_REPLIES
                : (self::QUICK_REPLIES[$role] ?? []),
            'limits' => [
                'max_text_length' => (int) config('order_chat.limits.max_text_length', 1000),
                'max_voice_seconds' => (int) config('order_chat.limits.max_voice_seconds', 60),
                'max_image_kb' => (int) config('order_chat.limits.max_image_kb', 8192),
            ],
            'poll_ms' => (int) config('order_chat.poll.chat_ms', 3000),
            'call_poll_ms' => (int) config('order_chat.poll.call_ms', 1500),
            'messages' => $this->presentMessages($context, $messages, $viewerId),
            'has_more' => $visible->count() > $messages->count(),
            'reads' => $this->reads($context, $viewerId),
            'unread' => $this->unreadCount($conversation, $viewerId, $context->visibleSince($viewerId)),
            'active_call' => $activeCall,
        ];
    }

    /**
     * ข้อความเก่ากว่า before_id (เลื่อนขึ้น)
     *
     * @return array{messages: array<int, array<string, mixed>>, has_more: bool}
     */
    public function older(OrderChatContext $context, User $viewer, int $beforeId): array
    {
        $rows = $this->visibleMessages($context, (int) $viewer->id)
            ->when($beforeId > 0, fn ($q) => $q->where('id', '<', $beforeId))
            ->orderByDesc('id')
            ->limit(self::PAGE_SIZE + 1)
            ->get();

        $hasMore = $rows->count() > self::PAGE_SIZE;

        return [
            'messages' => $this->presentMessages($context, $rows->take(self::PAGE_SIZE)->reverse()->values(), (int) $viewer->id),
            'has_more' => $hasMore,
        ];
    }

    /**
     * ดึงของใหม่หลัง after_id (เรียกทุก 3 วินาทีขณะเปิดหน้าแชท)
     *
     * @return array<string, mixed>
     */
    public function poll(OrderChatContext $context, User $viewer, int $afterId): array
    {
        $viewerId = (int) $viewer->id;
        OrderChatNotifier::markViewing((int) $context->conversation->id, $viewerId);

        $messages = $this->visibleMessages($context, $viewerId)
            ->where('id', '>', max(0, $afterId))
            ->orderBy('id')
            ->limit(100)
            ->get();

        return [
            'messages' => $this->presentMessages($context, $messages, $viewerId),
            'reads' => $this->reads($context, $viewerId),
            'unread' => $this->unreadCount($context->conversation, $viewerId, $context->visibleSince($viewerId)),
            'writable' => $context->writable(),
            'closes_at' => $context->closesAt()?->toIso8601String(),
            'calls_enabled' => $this->callsOpen($context),
        ];
    }

    /**
     * ข้อความที่ผู้ใช้คนนี้เห็นได้ (ไม่ซ่อน + ไม่เก่ากว่าตอนที่ตัวเองเข้ามาในห้อง)
     */
    private function visibleMessages(OrderChatContext $context, int $viewerId): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        $since = $context->visibleSince($viewerId);

        return $context->conversation->messages()
            ->whereNull('hidden_at')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));
    }

    /**
     * ลงข้อความระบบในแชตของงานเมื่อมีข้อเสนอ/ตกลงราคาและเวลา (ยังไม่มีใครรับงาน = ไม่ทำอะไร)
     */
    public function postBookingAgreement(\App\Models\ServiceBooking $booking, string $event): void
    {
        $context = $this->resolver->context(OrderConversation::TYPE_SERVICE, (int) $booking->id);
        $agreement = $booking->agreement;
        if (! $context || ! is_array($agreement)) {
            return;
        }

        $terms = [];
        if (($agreement['price'] ?? null) !== null) {
            $terms[] = 'ค่างาน '.number_format((float) $agreement['price'], 0).' บาท';
        }
        if (! empty($agreement['scheduled_at'])) {
            $terms[] = 'นัด '.\Illuminate\Support\Carbon::parse($agreement['scheduled_at'])->setTimezone(config('app.timezone'))->format('d/m/Y H:i').' น.';
        }
        $who = $context->roleLabel(($agreement['by'] ?? '') === 'provider' ? PartyCatalog::ROLE_PROVIDER : PartyCatalog::ROLE_BUYER);
        $other = $context->roleLabel(($agreement['by'] ?? '') === 'provider' ? PartyCatalog::ROLE_BUYER : PartyCatalog::ROLE_PROVIDER);
        $detail = implode(' · ', $terms);

        $body = match ($event) {
            'agreement_accepted' => "ตกลงกันแล้ว: {$detail}",
            'agreement_declined' => "{$other}ขอคุยเพิ่มเรื่อง: {$detail}",
            default => "{$who}ส่งสรุปให้ยืนยัน: {$detail}",
        };

        $this->postLog(
            $this->resolver->ensureConversation($context),
            OrderConversationMessage::TYPE_SYSTEM,
            null,
            'system',
            $body
        );
    }

    /** ข้อความของระบบในแชตของงานบริการ (เช่น เรื่องค่างานที่พักไว้) — ห้องปิดแล้ว = ไม่ลง */
    public function postBookingLine(\App\Models\ServiceBooking $booking, string $body): void
    {
        $context = $this->resolver->context(OrderConversation::TYPE_SERVICE, (int) $booking->id);
        if ($context) {
            $this->postLog($this->resolver->ensureConversation($context), OrderConversationMessage::TYPE_SYSTEM, null, 'system', $body);
        }
    }

    /**
     * ETag ของสถานะห้อง (ไม่มีอะไรเปลี่ยน = 304 ประหยัดเน็ต)
     */
    public function version(OrderChatContext $context, int $afterId, ?OrderCall $call): string
    {
        $reads = OrderConversationRead::query()
            ->where('conversation_id', $context->conversation->id)
            ->max('updated_at');

        return sha1(implode('|', [
            $context->conversation->last_message_id,
            $afterId,
            (string) $reads,
            $call ? $call->id.':'.$call->status.':'.$call->updated_at?->timestamp : '-',
            implode(',', array_keys($context->participants)),
            $context->writable() ? 'w' : 'r',
            $this->callsOpen($context) ? 'c' : 'n',
        ]));
    }

    // =====================================================
    // ส่ง
    // =====================================================

    /**
     * ส่งข้อความ (ส่งซ้ำด้วย client_uuid เดิม = ได้ข้อความเดิม ไม่สร้างใหม่)
     *
     * @param  array{type: string, body?: ?string, client_uuid?: ?string, latitude?: mixed, longitude?: mixed, duration_ms?: mixed}  $input
     *
     * @throws OrderChatException
     */
    public function send(OrderChatContext $context, User $sender, array $input, ?UploadedFile $file = null): OrderConversationMessage
    {
        $senderId = (int) $sender->id;
        $role = (string) $context->roleOf($senderId);
        $type = (string) ($input['type'] ?? OrderConversationMessage::TYPE_TEXT);

        if (! $context->writable()) {
            throw OrderChatException::make(OrderChatException::READ_ONLY, 'ห้องแชทนี้ปิดแล้ว ('.$context->noun().'จบไปแล้ว) ดูข้อความเก่าได้อย่างเดียว', 409);
        }

        if (! in_array($type, OrderConversationMessage::USER_TYPES, true)) {
            throw OrderChatException::make(OrderChatException::INVALID_MESSAGE, 'ชนิดข้อความไม่ถูกต้อง');
        }

        $clientUuid = $this->cleanClientUuid($input['client_uuid'] ?? null);
        if ($clientUuid !== null) {
            $existing = $this->findByClientUuid($context->conversation, $senderId, $clientUuid);
            if ($existing) {
                return $existing;
            }
        }

        // ตรวจโควตาก่อน แต่ "นับ" หลังสร้างข้อความสำเร็จ — ข้อความที่ถูกปฏิเสธ (ตำแหน่งผิด/ไฟล์ผิด) ไม่กินโควตา
        $msgKey = "order-chat:msg:{$context->conversation->id}:{$senderId}";
        $this->ensureNotRateLimited($msgKey, (int) config('order_chat.limits.messages_per_minute', 20));

        $attributes = $this->buildAttributes($context, $type, $input, $file, $senderId);

        $message = DB::transaction(function () use ($context, $senderId, $role, $type, $attributes, $clientUuid) {
            /** @var OrderConversation $conversation */
            $conversation = OrderConversation::query()->whereKey($context->conversation->id)->lockForUpdate()->firstOrFail();

            try {
                $message = $conversation->messages()->create($attributes + [
                    'sender_user_id' => $senderId,
                    'sender_role' => $role,
                    'type' => $type,
                    'client_uuid' => $clientUuid,
                ]);
            } catch (QueryException $e) {
                // ส่งพร้อมกันสองครั้งด้วยรหัสเดิม → ชน unique → คืนข้อความที่อีกคำขอสร้าง
                $again = $clientUuid ? $this->findByClientUuid($conversation, $senderId, $clientUuid) : null;
                if ($again) {
                    return $again;
                }
                throw $e;
            }

            $this->touchConversation($conversation, $message);
            $this->advanceRead($conversation, $senderId, (int) $message->id);
            $context->conversation = $conversation;

            return $message;
        });

        if ($message->wasRecentlyCreated) {
            RateLimiter::hit($msgKey, 60);
            if ($message->hasMedia()) {
                RateLimiter::hit($this->mediaLimitKey($context, $senderId), 600);
            }
            PollingOrderChatRealtime::resolve()->messageCreated($context->conversation, $message);
            $this->notifier->messageSent($context, $message);
        }

        return $message;
    }

    /**
     * ข้อความจากระบบ/บันทึกการโทร (ไม่ผ่านด่านอ่านอย่างเดียว/จำกัดความถี่)
     *
     * @param  array<string, mixed>  $meta
     */
    public function postLog(OrderConversation $conversation, string $type, ?int $senderId, string $senderRole, string $body, array $meta = []): OrderConversationMessage
    {
        return DB::transaction(function () use ($conversation, $type, $senderId, $senderRole, $body, $meta) {
            $locked = OrderConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $message = $locked->messages()->create([
                'sender_user_id' => $senderId,
                'sender_role' => $senderRole,
                'type' => $type,
                'body' => $body,
                'meta' => $meta ?: null,
            ]);
            $this->touchConversation($locked, $message);
            $conversation->setRawAttributes($locked->getAttributes(), true);

            return $message;
        });
    }

    // =====================================================
    // อ่านแล้ว
    // =====================================================

    /**
     * ทำเครื่องหมายอ่านถึงข้อความ $messageId (ไม่ถอยหลัง · ไม่เกินข้อความล่าสุดของห้อง)
     */
    public function markRead(OrderChatContext $context, User $user, int $messageId): int
    {
        $conversation = $context->conversation;
        $target = min(max(0, $messageId), (int) $conversation->last_message_id);
        $pointer = $this->advanceRead($conversation, (int) $user->id, $target);

        PollingOrderChatRealtime::resolve()->conversationRead($conversation, (int) $user->id, $pointer);

        return $pointer;
    }

    /**
     * จำนวนข้อความของคนอื่นที่ยังไม่อ่าน (ไม่นับข้อความระบบ)
     */
    public function unreadCount(OrderConversation $conversation, int $userId, ?\Illuminate\Support\Carbon $since = null): int
    {
        $lastRead = (int) OrderConversationRead::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $userId)
            ->value('last_read_message_id');

        if ((int) $conversation->last_message_id <= $lastRead) {
            return 0;
        }

        return OrderConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '>', $lastRead)
            ->whereNull('hidden_at')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->where('type', '!=', OrderConversationMessage::TYPE_SYSTEM)
            ->where(fn ($q) => $q->whereNull('sender_user_id')->orWhere('sender_user_id', '!=', $userId))
            ->count();
    }

    // =====================================================
    // รายงานข้อความ → ระบบรายงานกลาง (PartyModerationService)
    // =====================================================

    /**
     * @throws OrderChatException|ModerationException
     */
    public function report(OrderChatContext $context, User $reporter, int $messageId, string $category, ?string $detail, bool $alsoBlock = false): \App\Models\PartyReport
    {
        $message = $context->conversation->messages()->whereKey($messageId)->first();
        if (! $message || ! $message->sender_user_id || ! PartyCatalog::isRole($message->sender_role)) {
            throw OrderChatException::make(OrderChatException::INVALID_MESSAGE, 'รายงานข้อความนี้ไม่ได้', 422);
        }
        if ((int) $message->sender_user_id === (int) $reporter->id) {
            throw OrderChatException::make(OrderChatException::INVALID_MESSAGE, 'รายงานข้อความของตัวเองไม่ได้', 422);
        }

        $quote = match ($message->type) {
            OrderConversationMessage::TYPE_IMAGE => '[รูปภาพ] '.($message->body ?? ''),
            OrderConversationMessage::TYPE_VOICE => '[ข้อความเสียง '.round(((int) $message->media_duration_ms) / 1000).' วินาที]',
            OrderConversationMessage::TYPE_LOCATION => '[ตำแหน่ง] '.$message->latitude.','.$message->longitude,
            default => (string) $message->body,
        };

        return app(PartyModerationService::class)->report(
            $reporter,
            (string) $context->roleOf((int) $reporter->id),
            (int) $message->sender_user_id,
            (string) $message->sender_role,
            $category,
            $detail,
            $context->orderType,
            $context->orderId(),
            ['แชท'.$context->noun().' ข้อความ #'.$message->id.' ('.$message->created_at?->format('d/m/Y H:i').'): '.Str::limit($quote, 400)],
            $alsoBlock,
        );
    }

    // =====================================================
    // การโทร — กติกาที่ใช้ร่วมกับ OrderCallService
    // =====================================================

    /**
     * สองคนนี้โทรหากันได้ไหม (ทั้งคู่อยู่ในห้อง + ไม่บล็อกกัน)
     */
    public function canCallBetween(OrderChatContext $context, int $fromUserId, int $toUserId): bool
    {
        if ($fromUserId === $toUserId || ! $context->isParticipant($fromUserId) || ! $context->isParticipant($toUserId)) {
            return false;
        }

        return ! $this->blockedEitherWay($fromUserId, (string) $context->roleOf($fromUserId), $toUserId, (string) $context->roleOf($toUserId));
    }

    public function blockedEitherWay(int $userA, string $roleA, int $userB, string $roleB): bool
    {
        if (! PartyCatalog::isRole($roleA) || ! PartyCatalog::isRole($roleB)) {
            return false;
        }

        try {
            return $this->blocks->isBlockedEitherWay($userA, $roleA, $userB, $roleB);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * นับครั้ง + เกินโควตา = 429
     *
     * @throws OrderChatException
     */
    public function hitRateLimit(string $key, int $max, int $decaySeconds): void
    {
        $this->ensureNotRateLimited($key, $max);

        RateLimiter::hit($key, $decaySeconds);
    }

    /**
     * เกินโควตาแล้ว = 429 (ไม่นับครั้ง — ผู้เรียกนับเองหลังทำสำเร็จ)
     *
     * @throws OrderChatException
     */
    public function ensureNotRateLimited(string $key, int $max): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            $wait = RateLimiter::availableIn($key);

            throw OrderChatException::make(
                OrderChatException::RATE_LIMITED,
                'ส่งถี่เกินไป รออีก '.max(1, $wait).' วินาทีแล้วลองใหม่นะ',
                429,
                ['retry_after' => $wait]
            );
        }
    }

    // =====================================================
    // แสดงผล
    // =====================================================

    /**
     * @param  iterable<OrderConversationMessage>  $messages
     * @return array<int, array<string, mixed>>
     */
    public function presentMessages(OrderChatContext $context, iterable $messages, int $viewerId): array
    {
        $maxOtherRead = (int) OrderConversationRead::query()
            ->where('conversation_id', $context->conversation->id)
            ->where('user_id', '!=', $viewerId)
            ->max('last_read_message_id');

        $out = [];
        foreach ($messages as $message) {
            $out[] = $this->presentMessage($context, $message, $viewerId, $maxOtherRead);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentMessage(OrderChatContext $context, OrderConversationMessage $message, int $viewerId, ?int $maxOtherRead = null): array
    {
        $senderId = $message->sender_user_id ? (int) $message->sender_user_id : null;
        $mine = $senderId !== null && $senderId === $viewerId;
        $name = $senderId ? ($context->nameOf($senderId) ?? $context->roleLabel($message->sender_role)) : 'ระบบ';

        $media = null;
        if (in_array($message->type, [OrderConversationMessage::TYPE_IMAGE, OrderConversationMessage::TYPE_VOICE], true)) {
            $media = [
                'url' => $this->media->url($message),
                'mime' => $message->media_mime,
                'size' => $message->media_size,
                'duration_ms' => $message->media_duration_ms,
                'expired' => $message->media_deleted_at !== null,
            ];
        }

        $location = null;
        if ($message->type === OrderConversationMessage::TYPE_LOCATION && $message->latitude !== null) {
            $lat = (float) $message->latitude;
            $lng = (float) $message->longitude;
            $location = [
                'latitude' => $lat,
                'longitude' => $lng,
                'maps_url' => 'https://www.google.com/maps/search/?api=1&query='.$lat.','.$lng,
            ];
        }

        $meta = is_array($message->meta) ? $message->meta : [];

        return [
            'id' => (int) $message->id,
            'type' => $message->type,
            'body' => $message->body,
            'is_mine' => $mine,
            'sender' => [
                'user_id' => $senderId,
                'role' => $message->sender_role,
                'role_label' => $senderId ? $context->roleLabel($message->sender_role) : 'ระบบ',
                'name' => $name,
                'in_room' => $senderId ? $context->isParticipant($senderId) : true,
            ],
            'media' => $media,
            'location' => $location,
            'call' => $message->type === OrderConversationMessage::TYPE_CALL ? [
                'call_id' => (int) ($meta['call_id'] ?? 0),
                'status' => (string) ($meta['status'] ?? ''),
                'duration_seconds' => (int) ($meta['duration_seconds'] ?? 0),
            ] : null,
            'read' => $mine && $maxOtherRead !== null ? $maxOtherRead >= (int) $message->id : null,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * ตัวชี้การอ่านของผู้ร่วมห้องคนอื่น (ใช้ทำ "อ่านแล้ว")
     *
     * @return array<int, array{user_id: int, role: string, name: string, last_read_message_id: int}>
     */
    public function reads(OrderChatContext $context, int $viewerId): array
    {
        $pointers = OrderConversationRead::query()
            ->where('conversation_id', $context->conversation->id)
            ->whereIn('user_id', $context->otherUserIds($viewerId))
            ->pluck('last_read_message_id', 'user_id');

        $out = [];
        foreach ($context->otherUserIds($viewerId) as $userId) {
            $out[] = [
                'user_id' => $userId,
                'role' => (string) $context->roleOf($userId),
                'name' => (string) $context->nameOf($userId),
                'last_read_message_id' => (int) ($pointers[$userId] ?? 0),
            ];
        }

        return $out;
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ตรวจ + เตรียมคอลัมน์ของข้อความตามชนิด
     *
     * @return array<string, mixed>
     *
     * @throws OrderChatException
     */
    private function buildAttributes(OrderChatContext $context, string $type, array $input, ?UploadedFile $file, int $senderId): array
    {
        $maxText = (int) config('order_chat.limits.max_text_length', 1000);
        $body = $this->cleanText($input['body'] ?? null, $maxText);

        switch ($type) {
            case OrderConversationMessage::TYPE_TEXT:
            case OrderConversationMessage::TYPE_QUICK:
                if ($body === null) {
                    throw OrderChatException::make(OrderChatException::INVALID_MESSAGE, 'พิมพ์ข้อความก่อนส่งนะ');
                }

                return ['body' => $body];

            case OrderConversationMessage::TYPE_LOCATION:
                $lat = $input['latitude'] ?? null;
                $lng = $input['longitude'] ?? null;
                if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180
                    || ((float) $lat === 0.0 && (float) $lng === 0.0)) {
                    throw OrderChatException::make(OrderChatException::INVALID_MESSAGE, 'ตำแหน่งไม่ถูกต้อง ลองปักหมุดใหม่อีกครั้งนะ');
                }

                return ['body' => $body, 'latitude' => round((float) $lat, 7), 'longitude' => round((float) $lng, 7)];

            case OrderConversationMessage::TYPE_IMAGE:
                [$mime, $ext] = $this->checkFile($file, self::IMAGE_MIMES, (int) config('order_chat.limits.max_image_kb', 8192), 'รูปภาพ (JPG, PNG, WEBP, HEIC)');
                $this->hitMediaLimit($context, $senderId);
                $stored = $this->media->store($file, 'img', (int) $context->conversation->id, $ext, $mime);

                return ['body' => $body] + $this->mediaColumns($stored);

            case OrderConversationMessage::TYPE_VOICE:
                [$mime, $ext] = $this->checkFile($file, self::VOICE_MIMES, (int) config('order_chat.limits.max_voice_kb', 3072), 'ไฟล์เสียง');
                $duration = (int) ($input['duration_ms'] ?? 0);
                $maxMs = ((int) config('order_chat.limits.max_voice_seconds', 60) + 1) * 1000;
                if ($duration < 300 || $duration > $maxMs) {
                    throw OrderChatException::make(
                        OrderChatException::INVALID_MEDIA,
                        'ข้อความเสียงต้องยาว 1-'.config('order_chat.limits.max_voice_seconds', 60).' วินาที',
                    );
                }
                $this->hitMediaLimit($context, $senderId);
                $stored = $this->media->store($file, 'voice', (int) $context->conversation->id, $ext, $mime);

                return $this->mediaColumns($stored) + ['media_duration_ms' => $duration];
        }

        throw OrderChatException::make(OrderChatException::INVALID_MESSAGE, 'ชนิดข้อความไม่ถูกต้อง');
    }

    /**
     * ตรวจไฟล์: มีจริง · ชนิดจากเนื้อไฟล์ (ไม่เชื่อนามสกุล/ชนิดที่ผู้ส่งบอก) · ขนาด
     *
     * @param  array<string, string>  $allowed
     * @return array{0: string, 1: string} [mime, ext]
     *
     * @throws OrderChatException
     */
    private function checkFile(?UploadedFile $file, array $allowed, int $maxKb, string $label): array
    {
        if (! $file || ! $file->isValid()) {
            throw OrderChatException::make(OrderChatException::INVALID_MEDIA, 'ไม่พบไฟล์ที่แนบมา ลองเลือกใหม่อีกครั้งนะ');
        }

        // ตรวจชนิดจากเนื้อไฟล์จริงด้วย finfo (ไม่เชื่อนามสกุล/Content-Type ที่ผู้ส่งบอก)
        $mime = $this->sniffMime($file);
        if (! isset($allowed[$mime])) {
            throw OrderChatException::make(OrderChatException::INVALID_MEDIA, 'ส่งได้เฉพาะ'.$label);
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > $maxKb * 1024) {
            throw OrderChatException::make(OrderChatException::INVALID_MEDIA, 'ไฟล์ใหญ่เกินไป (สูงสุด '.round($maxKb / 1024, 1).' MB)');
        }

        return [$mime, $allowed[$mime]];
    }

    /**
     * ชนิดไฟล์จากเนื้อไฟล์ (magic bytes) — อ่านไม่ได้ = สตริงว่าง (ถูกปฏิเสธ)
     */
    private function sniffMime(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        if (! is_string($path) || $path === '' || ! is_file($path)) {
            return '';
        }

        try {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        } catch (\Throwable) {
            return '';
        }

        return is_string($mime) ? strtolower($mime) : '';
    }

    /**
     * @throws OrderChatException
     */
    private function hitMediaLimit(OrderChatContext $context, int $senderId): void
    {
        // ตรวจก่อนเก็บไฟล์ · นับใน send() หลังสร้างข้อความสำเร็จ
        $this->ensureNotRateLimited(
            $this->mediaLimitKey($context, $senderId),
            (int) config('order_chat.limits.media_per_10_minutes', 12)
        );
    }

    private function mediaLimitKey(OrderChatContext $context, int $senderId): string
    {
        return 'order-chat:media:'.$context->conversation->id.':'.$senderId;
    }

    /**
     * @param  array{disk: string, path: string, mime: string, size: int}  $stored
     * @return array<string, mixed>
     */
    private function mediaColumns(array $stored): array
    {
        return [
            'media_disk' => $stored['disk'],
            'media_path' => $stored['path'],
            'media_mime' => $stored['mime'],
            'media_size' => $stored['size'],
        ];
    }

    private function touchConversation(OrderConversation $conversation, OrderConversationMessage $message): void
    {
        $conversation->forceFill([
            'last_message_id' => (int) $message->id,
            'last_message_at' => $message->created_at ?? now(),
            'message_count' => (int) $conversation->message_count + 1,
        ])->save();
    }

    /**
     * เลื่อนตัวชี้อ่านไปข้างหน้า (ไม่ถอย) → ค่าปัจจุบัน
     */
    private function advanceRead(OrderConversation $conversation, int $userId, int $messageId): int
    {
        $read = OrderConversationRead::query()->firstOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $userId],
            ['last_read_message_id' => 0]
        );

        if ($messageId > (int) $read->last_read_message_id) {
            OrderConversationRead::query()
                ->whereKey($read->id)
                ->where('last_read_message_id', '<', $messageId)
                ->update(['last_read_message_id' => $messageId, 'read_at' => now(), 'updated_at' => now()]);

            return $messageId;
        }

        return (int) $read->last_read_message_id;
    }

    private function findByClientUuid(OrderConversation $conversation, int $senderId, string $clientUuid): ?OrderConversationMessage
    {
        return OrderConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_user_id', $senderId)
            ->where('client_uuid', $clientUuid)
            ->first();
    }

    private function cleanClientUuid(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return preg_match('/^[A-Za-z0-9_\-]{6,64}$/', $value) ? $value : null;
    }

    /**
     * ตัด tag/อักขระควบคุม + ตัดความยาว (ว่าง = null)
     */
    private function cleanText(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = strip_tags($value);
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text) ?? '';
        $text = trim(preg_replace("/\n{4,}/", "\n\n\n", $text) ?? '');

        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, $max);
    }
}
