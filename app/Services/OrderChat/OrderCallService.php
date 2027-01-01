<?php

namespace App\Services\OrderChat;

use App\Models\OrderCall;
use App\Models\OrderCallCandidate;
use App\Models\OrderConversation;
use App\Models\OrderConversationMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 📞 สายโทรเสียงในระบบ (WebRTC) — signaling ผ่าน API ของเรา (ดึงเอง/polling) · บันทึกเสียงดู CallRecordingService
 *
 * ขั้นตอน:
 *   1. ผู้โทร: GET ice-servers → สร้าง offer → POST calls {callee_user_id, offer_sdp} (สถานะ ringing + push สายเข้า)
 *   2. ผู้รับ: GET calls/{id} ได้ offer → สร้าง answer → POST accept {answer_sdp} (accepted)
 *   3. ทั้งคู่: POST candidates ทุก ICE candidate · GET calls/{id}?candidate_after= ดึงของอีกฝั่ง (= heartbeat ด้วย)
 *   4. วาง: POST hangup (ringing: ผู้โทร = cancelled / ผู้รับ = declined · accepted = ended) · POST decline
 *
 * ตัดสายอัตโนมัติ (ตรวจแบบขี้เกียจทุกครั้งที่มีคนแตะสาย — ไม่ต้องมี cron):
 *   - ringing เกิน ring_seconds = missed (+ แจ้งเตือน "โทรไม่ได้รับ")
 *   - accepted ครบ max_call_minutes = ended (max_duration)
 *   - accepted แล้วฝั่งใดหายไป (ไม่ดึงสถานะ) เกิน heartbeat_timeout_seconds = ended (connection_lost)
 *
 * ห้องหนึ่งมีได้ครั้งละสายเดียว · คนหนึ่งอยู่ได้ครั้งละสายเดียว (ทั้งระบบ)
 * จบสายทุกครั้ง → บันทึกในแชท ("โทร 3:24 นาที" / "โทรไม่ได้รับ" / "ปฏิเสธสาย" / "ยกเลิกการโทร")
 */
class OrderCallService
{
    public const MAX_SDP_BYTES = 20000;

    public const MAX_CANDIDATES_PER_SIDE = 60;

    public const STATUS_TEXT = [
        OrderCall::STATUS_RINGING => 'กำลังเรียกสาย',
        OrderCall::STATUS_ACCEPTED => 'กำลังคุย',
        OrderCall::STATUS_ENDED => 'วางสายแล้ว',
        OrderCall::STATUS_DECLINED => 'ปฏิเสธสาย',
        OrderCall::STATUS_CANCELLED => 'ยกเลิกการโทร',
        OrderCall::STATUS_MISSED => 'ไม่มีผู้รับสาย',
        OrderCall::STATUS_FAILED => 'เชื่อมต่อไม่สำเร็จ',
    ];

    public function __construct(
        private readonly OrderChatService $chat,
        private readonly OrderChatResolver $resolver,
        private readonly OrderChatSettings $settings,
        private readonly OrderChatNotifier $notifier,
        private readonly TurnCredentialService $turn,
        private readonly CallRecordingService $recordings,
    ) {}

    // =====================================================
    // เริ่มสาย
    // =====================================================

    /**
     * @throws OrderChatException
     */
    public function start(OrderChatContext $context, User $caller, int $calleeUserId, string $offerSdp): OrderCall
    {
        $callerId = (int) $caller->id;

        if (! $this->settings->callsEnabled()) {
            throw OrderChatException::make(OrderChatException::CALLS_DISABLED, 'ระบบโทรผ่านแอปปิดอยู่ชั่วคราว ส่งข้อความแทนได้นะ', 503);
        }
        // โทรได้เฉพาะตอนออเดอร์ยังเปิดอยู่ (แชทยังพิมพ์ต่อได้อีกระยะหลังจบ แต่โทรไม่ได้แล้ว)
        if (! $context->callable()) {
            throw OrderChatException::make(OrderChatException::CALL_ORDER_CLOSED, $context->noun().'นี้จบแล้ว โทรผ่านระบบไม่ได้ ส่งข้อความในแชทแทนได้นะ', 409);
        }
        if ($calleeUserId === $callerId || ! $context->isParticipant($calleeUserId)) {
            throw OrderChatException::make(OrderChatException::INVALID_CALLEE, 'เลือกคนที่จะโทรหาไม่ถูกต้อง', 422);
        }
        if (! $this->chat->canCallBetween($context, $callerId, $calleeUserId)) {
            throw OrderChatException::make(OrderChatException::CALL_BLOCKED, 'โทรหาคนนี้ผ่านระบบไม่ได้ ส่งข้อความในแชทแทนนะ', 403);
        }

        $offerSdp = $this->cleanSdp($offerSdp);

        $this->chat->hitRateLimit(
            "order-call:start:{$context->conversation->id}:{$callerId}",
            (int) config('order_chat.limits.calls_per_10_minutes', 6),
            600
        );

        // เคลียร์สายค้างของทั้งสองคนก่อน (หมดเวลาเรียก/หายไป)
        $this->expireStaleFor([$callerId, $calleeUserId]);

        $call = DB::transaction(function () use ($context, $callerId, $calleeUserId, $offerSdp) {
            // ล็อกห้อง → สองคนกดโทรพร้อมกันได้สายเดียว
            OrderConversation::query()->whereKey($context->conversation->id)->lockForUpdate()->first();

            if (OrderCall::query()->where('conversation_id', $context->conversation->id)->whereIn('status', OrderCall::ACTIVE_STATUSES)->exists()) {
                throw OrderChatException::make(
                    OrderChatException::CALL_BUSY,
                    $context->isInquiry() ? 'สายก่อนหน้ากับร้านนี้ยังไม่จบ รอสักครู่แล้วลองใหม่นะ' : 'มีสายของ'.$context->noun().'นี้กำลังคุยอยู่',
                    409
                );
            }

            $busy = OrderCall::query()
                ->whereIn('status', OrderCall::ACTIVE_STATUSES)
                ->where(function ($q) use ($callerId, $calleeUserId) {
                    $q->whereIn('caller_user_id', [$callerId, $calleeUserId])->orWhereIn('callee_user_id', [$callerId, $calleeUserId]);
                })
                ->get(['caller_user_id', 'callee_user_id']);
            foreach ($busy as $row) {
                if (in_array($callerId, [(int) $row->caller_user_id, (int) $row->callee_user_id], true)) {
                    throw OrderChatException::make(OrderChatException::CALL_BUSY, 'คุณมีสายอื่นค้างอยู่ วางสายเดิมก่อนนะ', 409);
                }
                throw OrderChatException::make(OrderChatException::CALL_BUSY, 'ปลายสายกำลังคุยสายอื่นอยู่ ลองใหม่อีกครั้งนะ', 409);
            }

            return OrderCall::create([
                'conversation_id' => $context->conversation->id,
                'caller_user_id' => $callerId,
                'caller_role' => (string) $context->roleOf($callerId),
                'callee_user_id' => $calleeUserId,
                'callee_role' => (string) $context->roleOf($calleeUserId),
                'status' => OrderCall::STATUS_RINGING,
                'offer_sdp' => $offerSdp,
                'ring_expires_at' => now()->addSeconds((int) config('order_chat.calls.ring_seconds', 45)),
                'caller_seen_at' => now(),
                // จดไว้ตอนเริ่มสาย: จอของทั้งสองฝั่งขึ้นป้ายตามค่านี้ และเซิร์ฟเวอร์รับเสียงเฉพาะสายที่ขึ้นป้ายแล้ว
                'recording_notice' => $this->recordings->enabled(),
            ]);
        });

        $this->notifier->callRinging($context, $call);
        PollingOrderChatRealtime::resolve()->callChanged($call);

        return $call;
    }

    // =====================================================
    // ดู / heartbeat
    // =====================================================

    /**
     * โหลดสายของผู้ใช้ (ไม่ใช่คู่สาย = 404) + ตรวจตัดสายอัตโนมัติ + จดว่ายังอยู่ (heartbeat)
     *
     * @return array{0: OrderCall, 1: OrderChatContext}
     *
     * @throws OrderChatException
     */
    public function load(User $user, int $callId, bool $heartbeat = true): array
    {
        $call = OrderCall::query()->find($callId);
        if (! $call || ! $call->involves((int) $user->id)) {
            throw OrderChatException::make(OrderChatException::CALL_NOT_FOUND, 'ไม่พบสายนี้', 404);
        }

        $context = $this->contextFor($call);

        if ($heartbeat && $call->isActive()) {
            $column = $call->caller_user_id === (int) $user->id ? 'caller_seen_at' : 'callee_seen_at';
            OrderCall::query()->whereKey($call->id)->update([$column => now()]);
            $call->setAttribute($column, now());
        }

        $call = $this->refresh($call, $context);

        return [$call, $context];
    }

    /**
     * สายที่กำลังเรียกเข้าหาผู้ใช้คนนี้
     *
     * $inquiry = false: สายของออเดอร์ (หน้าแชทออเดอร์ใช้โชว์จอรับสาย) · true: สายสอบถามร้าน (หน้าเว็บร้าน/จอรับสายของแอป)
     * แยกกัน เพราะสองจอเปิดอยู่หน้าเดียวกันได้ — ไม่ให้สายเดียวขึ้นสองจอ
     */
    public function incomingFor(User $user, bool $inquiry = false): ?OrderCall
    {
        $this->expireStaleFor([(int) $user->id]);

        return OrderCall::query()
            ->where('callee_user_id', $user->id)
            ->where('status', OrderCall::STATUS_RINGING)
            ->whereHas('conversation', fn ($q) => $q->where('order_type', $inquiry ? '=' : '!=', OrderConversation::TYPE_INQUIRY))
            ->latest('id')
            ->first();
    }

    /**
     * สายที่ยังไม่จบของห้องนี้ ที่ผู้ใช้เป็นคู่สาย
     */
    public function activeInConversation(OrderChatContext $context, User $user): ?OrderCall
    {
        $call = OrderCall::query()
            ->where('conversation_id', $context->conversation->id)
            ->whereIn('status', OrderCall::ACTIVE_STATUSES)
            ->latest('id')
            ->first();

        if (! $call) {
            return null;
        }

        $call = $this->refresh($call, $context);

        return $call->isActive() && $call->involves((int) $user->id) ? $call : null;
    }

    // =====================================================
    // เปลี่ยนสถานะ
    // =====================================================

    /**
     * @throws OrderChatException
     */
    public function accept(User $user, int $callId, string $answerSdp): OrderCall
    {
        [$call, $context] = $this->load($user, $callId);

        if ($call->callee_user_id !== (int) $user->id) {
            throw OrderChatException::make(OrderChatException::CALL_INVALID_STATE, 'รับสายนี้ไม่ได้', 403);
        }
        // ออเดอร์จบระหว่างที่สายเรียกเข้า — load() วางสายให้แล้ว แจ้งเหตุผลให้ชัด
        if (! $context->callable()) {
            throw OrderChatException::make(OrderChatException::CALL_ORDER_CLOSED, $context->noun().'นี้จบแล้ว รับสายผ่านระบบไม่ได้ ส่งข้อความในแชทแทนได้นะ', 409);
        }

        $answerSdp = $this->cleanSdp($answerSdp);

        $accepted = $this->transition($call, $context, OrderCall::STATUS_ACCEPTED, null, (int) $user->id, [
            'answer_sdp' => $answerSdp,
            'accepted_at' => now(),
            'callee_seen_at' => now(),
            'caller_seen_at' => now(),
        ]);

        // ผู้รับเปิดไว้หลายเครื่อง (แอป + เว็บ) กดรับพร้อมกัน: เครื่องแรกได้สาย เครื่องอื่นต้องรู้ว่าไม่ได้คุย
        // SDP ของแต่ละเครื่องไม่ซ้ำกัน — เครื่องเดิมส่งซ้ำ (เน็ตสะดุด/กดสองที) จึงยังผ่าน
        if ($accepted->status === OrderCall::STATUS_ACCEPTED && $accepted->answer_sdp !== $answerSdp) {
            throw OrderChatException::make(OrderChatException::CALL_TAKEN, 'รับสายจากอีกเครื่องไปแล้ว', 409);
        }

        return $accepted;
    }

    /**
     * @throws OrderChatException
     */
    public function decline(User $user, int $callId): OrderCall
    {
        [$call, $context] = $this->load($user, $callId, false);

        if ($call->callee_user_id !== (int) $user->id) {
            throw OrderChatException::make(OrderChatException::CALL_INVALID_STATE, 'ปฏิเสธสายนี้ไม่ได้', 403);
        }

        return $this->transition($call, $context, OrderCall::STATUS_DECLINED, 'declined', (int) $user->id);
    }

    /**
     * วางสาย (failed = เชื่อมต่อเสียงไม่สำเร็จ ฝั่งแอป/เบราว์เซอร์แจ้งมา) — สายจบแล้ว = คืนสายเดิม (กดซ้ำได้)
     *
     * @throws OrderChatException
     */
    public function hangup(User $user, int $callId, bool $failed = false): OrderCall
    {
        [$call, $context] = $this->load($user, $callId, false);

        if (! $call->isActive()) {
            return $call;
        }

        $userId = (int) $user->id;
        if ($failed) {
            return $this->transition($call, $context, OrderCall::STATUS_FAILED, 'connection_failed', $userId);
        }

        if ($call->status === OrderCall::STATUS_RINGING) {
            return $call->caller_user_id === $userId
                ? $this->transition($call, $context, OrderCall::STATUS_CANCELLED, 'caller_cancelled', $userId)
                : $this->transition($call, $context, OrderCall::STATUS_DECLINED, 'declined', $userId);
        }

        return $this->transition($call, $context, OrderCall::STATUS_ENDED, 'hangup', $userId);
    }

    /**
     * แอดมินวางสายที่ยังไม่จบ (สายก่อกวน/สายค้าง) — ผู้เรียกต้องตรวจสิทธิ์แอดมินมาก่อน · จบไปแล้ว = คืนสายเดิม
     *
     * @throws OrderChatException
     */
    public function endByAdmin(User $admin, int $callId): OrderCall
    {
        $call = OrderCall::query()->find($callId);
        if (! $call) {
            throw OrderChatException::make(OrderChatException::CALL_NOT_FOUND, 'ไม่พบสายนี้', 404);
        }
        if (! $call->isActive()) {
            return $call;
        }

        $to = $call->status === OrderCall::STATUS_RINGING ? OrderCall::STATUS_CANCELLED : OrderCall::STATUS_ENDED;

        return $this->transition($call, $this->contextFor($call), $to, 'admin_ended', (int) $admin->id);
    }

    /**
     * รับ ICE candidate จากฝั่งหนึ่ง
     *
     * @param  array<int, mixed>  $candidates
     *
     * @throws OrderChatException
     */
    public function addCandidates(User $user, int $callId, array $candidates): int
    {
        [$call] = $this->load($user, $callId);

        if (! $call->isActive()) {
            throw OrderChatException::make(OrderChatException::CALL_INVALID_STATE, 'สายนี้จบแล้ว', 409);
        }

        $userId = (int) $user->id;
        $existing = OrderCallCandidate::query()->where('call_id', $call->id)->where('from_user_id', $userId)->count();
        $room = max(0, self::MAX_CANDIDATES_PER_SIDE - $existing);

        $added = 0;
        foreach (array_slice($candidates, 0, 20) as $candidate) {
            if ($added >= $room) {
                break;
            }
            $json = $this->cleanCandidate($candidate);
            if ($json === null) {
                continue;
            }
            OrderCallCandidate::create(['call_id' => $call->id, 'from_user_id' => $userId, 'candidate' => $json]);
            $added++;
        }

        return $added;
    }

    // =====================================================
    // แสดงผล
    // =====================================================

    /**
     * ข้อมูลสายสำหรับคู่สาย (SDP ของอีกฝั่ง + candidate ของอีกฝั่งหลัง $candidateAfter)
     *
     * @return array<string, mixed>
     */
    public function present(OrderCall $call, OrderChatContext $context, User $viewer, int $candidateAfter = 0): array
    {
        $viewerId = (int) $viewer->id;
        $isCaller = $call->caller_user_id === $viewerId;
        $otherId = $call->otherPartyOf($viewerId);

        // เครื่องที่ยังดังอยู่ยังไม่ได้เปิดสาย จึงยังไม่มีที่เก็บ candidate ของผู้โทร — ถ้าส่งไปตอนนี้หน้าเว็บ/แอปจะข้ามทิ้ง
        // แล้วขอเฉพาะตัวใหม่ (candidate_after) ทำให้คนละเครือข่ายต่อกันไม่ติด → ส่งทั้งหมดให้หลังรับสายแล้ว
        $ready = $isCaller || $call->status !== OrderCall::STATUS_RINGING;
        $candidates = $ready && $call->isActive()
            ? OrderCallCandidate::query()
                ->where('call_id', $call->id)
                ->where('from_user_id', $otherId)
                ->where('id', '>', max(0, $candidateAfter))
                ->orderBy('id')
                ->limit(60)
                ->get(['id', 'candidate'])
            : collect();

        $maxSeconds = $this->settings->maxCallMinutes() * 60;

        $peerRole = $isCaller ? $call->callee_role : $call->caller_role;
        $peerLabel = $context->roleLabel($peerRole);
        $peerName = $context->nameOf($otherId) ?? $peerLabel;
        // แอปที่ติดตั้งไปแล้วไม่มีช่องป้าย "บันทึกเสียง" แต่จอสายโชว์ role_label ทั้งก่อนรับและระหว่างคุย
        // จึงต่อข้อความตรงนี้ให้ทุกรุ่นเห็นโดยไม่ต้องอัปเดต (หน้าเว็บมีป้ายของตัวเองจาก recorded)
        if ($call->recording_notice && request()->is('api/*')) {
            $peerLabel .= ' · '.CallRecordingService::NOTICE_SHORT;
        }

        return [
            'id' => (int) $call->id,
            'status' => $call->status,
            'status_text' => self::STATUS_TEXT[$call->status] ?? $call->status,
            'is_caller' => $isCaller,
            'order' => ['type' => $context->orderType, 'id' => $context->orderId(), 'number' => $context->orderNumber()],
            'peer' => [
                'user_id' => $otherId,
                'role' => $peerRole,
                'role_label' => $peerLabel,
                'name' => $peerName,
            ],
            'recorded' => (bool) $call->recording_notice,
            // ผู้รับได้ offer · ผู้โทรได้ answer หลังรับสาย — SDP ไม่ถูกส่งหลังสายจบ
            'offer_sdp' => ! $isCaller && $call->isActive() ? $call->offer_sdp : null,
            'answer_sdp' => $isCaller && $call->status === OrderCall::STATUS_ACCEPTED ? $call->answer_sdp : null,
            'candidates' => $candidates->map(fn ($c) => ['id' => (int) $c->id, 'candidate' => json_decode((string) $c->candidate, true)])->values()->all(),
            'ring_expires_at' => $call->ring_expires_at?->toIso8601String(),
            'accepted_at' => $call->accepted_at?->toIso8601String(),
            'ended_at' => $call->ended_at?->toIso8601String(),
            'end_reason' => $call->end_reason,
            'duration_seconds' => (int) $call->duration_seconds,
            'max_seconds' => $maxSeconds,
            'server_time' => now()->toIso8601String(),
            'poll_ms' => (int) config('order_chat.poll.call_ms', 1500),
        ];
    }

    /**
     * ICE servers ของผู้ใช้ (STUN + TURN ถ้าตั้งค่า)
     *
     * @return array{ice_servers: array<int, array<string, mixed>>, turn: bool}
     */
    public function iceServersFor(User $user): array
    {
        $ice = $this->turn->iceServersFor((int) $user->id);
        $ice['ice_servers'] = $this->recordings->attachUploadUrl($ice['ice_servers'], (int) $user->id);

        return $ice;
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ตรวจตัดสายอัตโนมัติ (คืนสายสถานะล่าสุด)
     */
    public function refresh(OrderCall $call, OrderChatContext $context): OrderCall
    {
        if (! $call->isActive()) {
            return $call;
        }

        // ออเดอร์จบ (ส่งถึง/ยกเลิก) ระหว่างเรียกสายหรือคุยอยู่ = วางสายทันที — โทรได้เฉพาะตอนออเดอร์เปิดอยู่
        if (! $context->callable()) {
            return $call->status === OrderCall::STATUS_RINGING
                ? $this->transition($call, $context, OrderCall::STATUS_CANCELLED, 'order_closed', null)
                : $this->transition($call, $context, OrderCall::STATUS_ENDED, 'order_closed', null);
        }

        if ($call->status === OrderCall::STATUS_RINGING && $call->ring_expires_at && $call->ring_expires_at->isPast()) {
            return $this->transition($call, $context, OrderCall::STATUS_MISSED, 'no_answer', null);
        }

        if ($call->status === OrderCall::STATUS_ACCEPTED) {
            $max = $this->settings->maxCallMinutes() * 60;
            if ($call->accepted_at && $call->accepted_at->copy()->addSeconds($max)->isPast()) {
                return $this->transition($call, $context, OrderCall::STATUS_ENDED, 'max_duration', null);
            }

            $timeout = (int) config('order_chat.calls.heartbeat_timeout_seconds', 30);
            $stale = fn ($at) => $at === null || $at->copy()->addSeconds($timeout)->isPast();
            if ($stale($call->caller_seen_at) || $stale($call->callee_seen_at)) {
                return $this->transition($call, $context, OrderCall::STATUS_ENDED, 'connection_lost', null);
            }
        }

        return $call;
    }

    /**
     * เปลี่ยนสถานะแบบล็อกแถว (ทุกเส้นทางผ่านที่นี่ — กันรับสายชนกับหมดเวลาพร้อมกัน)
     *
     * @param  array<string, mixed>  $extra
     *
     * @throws OrderChatException
     */
    private function transition(OrderCall $call, OrderChatContext $context, string $to, ?string $reason, ?int $byUserId, array $extra = []): OrderCall
    {
        [$updated, $changed, $wasRinging] = DB::transaction(function () use ($call, $to, $reason, $byUserId, $extra) {
            /** @var OrderCall $locked */
            $locked = OrderCall::query()->whereKey($call->id)->lockForUpdate()->firstOrFail();

            $wasRinging = $locked->status === OrderCall::STATUS_RINGING;

            if ($locked->status === $to) {
                return [$locked, false, $wasRinging];
            }

            if (! OrderCall::canTransition($locked->status, $to)) {
                if (! $locked->isActive()) {
                    return [$locked, false, $wasRinging]; // จบไปแล้วจากอีกเส้นทาง — ไม่ใช่ข้อผิดพลาดของผู้ใช้
                }

                throw OrderChatException::make(OrderChatException::CALL_INVALID_STATE, 'สายนี้อยู่ในสถานะที่ทำรายการนี้ไม่ได้', 409);
            }

            $fill = $extra + ['status' => $to];
            if (! in_array($to, OrderCall::ACTIVE_STATUSES, true)) {
                $endedAt = now();
                $duration = 0;
                if ($locked->accepted_at) {
                    $duration = (int) min(
                        $this->settings->maxCallMinutes() * 60,
                        max(0, $locked->accepted_at->diffInSeconds($endedAt, true))
                    );
                }
                $fill += [
                    'ended_at' => $endedAt,
                    'end_reason' => $reason,
                    'ended_by_user_id' => $byUserId,
                    'duration_seconds' => $duration,
                ];
            }

            $locked->forceFill($fill)->save();

            return [$locked, true, $wasRinging];
        });

        if ($changed) {
            PollingOrderChatRealtime::resolve()->callChanged($updated);

            if (! $updated->isActive()) {
                $this->logCall($updated, $context);
            }

            // สายสอบถาม: ลูกค้าวางก่อนร้านรับ = สายที่ไม่ได้รับ (ไม่มีห้องแชทให้ร้านย้อนดูแบบสายออเดอร์)
            $unanswered = $updated->status === OrderCall::STATUS_MISSED
                || ($context->isInquiry() && $updated->status === OrderCall::STATUS_CANCELLED);

            if ($unanswered) {
                $this->notifier->callMissed($context, $updated);
            } elseif ($wasRinging && $context->isInquiry()) {
                $this->notifier->callSettled($context, $updated);
            }
        }

        return $updated;
    }

    /**
     * บันทึกการโทรลงแชท (ครั้งเดียวต่อสาย)
     */
    private function logCall(OrderCall $call, OrderChatContext $context): void
    {
        // สายสอบถามร้านไม่มีห้องแชทให้อ่าน — ร้านดูจากหน้ารายการสาย (ShopInquiryCallService::recentFor)
        if ($call->log_message_id || ! $context->conversation || $context->isInquiry()) {
            return;
        }

        $body = match ($call->status) {
            OrderCall::STATUS_ENDED => $call->duration_seconds > 0
                ? 'โทร '.intdiv($call->duration_seconds, 60).':'.str_pad((string) ($call->duration_seconds % 60), 2, '0', STR_PAD_LEFT).' นาที'
                : 'โทรสั้นๆ (ไม่ถึง 1 วินาที)',
            OrderCall::STATUS_MISSED => 'โทรไม่ได้รับ',
            OrderCall::STATUS_DECLINED => 'ปฏิเสธสาย',
            OrderCall::STATUS_CANCELLED => 'ยกเลิกการโทร',
            default => 'โทรไม่สำเร็จ (สัญญาณไม่พอ)',
        };

        try {
            $message = $this->chat->postLog(
                $context->conversation,
                OrderConversationMessage::TYPE_CALL,
                $call->caller_user_id,
                $call->caller_role,
                $body,
                [
                    'call_id' => (int) $call->id,
                    'status' => $call->status,
                    'duration_seconds' => (int) $call->duration_seconds,
                    'callee_user_id' => (int) $call->callee_user_id,
                ]
            );
            OrderCall::query()->whereKey($call->id)->update(['log_message_id' => $message->id]);
            $call->log_message_id = (int) $message->id;
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * กวาดสายค้างทั้งระบบ (เรียกจาก order-chat:sweep-calls ทุกนาที) — ไม่มีใครแตะสายแล้ว
     * แจ้งเตือน "โทรไม่ได้รับ" / บันทึกการโทรต้องยังเกิด
     *
     * @return int จำนวนสายที่จบในรอบนี้
     */
    public function sweep(int $limit = 100): int
    {
        $ringCut = now();
        $heartbeatCut = now()->subSeconds((int) config('order_chat.calls.heartbeat_timeout_seconds', 30));
        $maxCut = now()->subMinutes($this->settings->maxCallMinutes());

        $calls = OrderCall::query()
            ->whereIn('status', OrderCall::ACTIVE_STATUSES)
            ->where(function ($q) use ($ringCut, $heartbeatCut, $maxCut) {
                $q->where(fn ($r) => $r->where('status', OrderCall::STATUS_RINGING)->where('ring_expires_at', '<', $ringCut))
                    ->orWhere(fn ($a) => $a->where('status', OrderCall::STATUS_ACCEPTED)->where(function ($w) use ($heartbeatCut, $maxCut) {
                        $w->where('accepted_at', '<', $maxCut)
                            ->orWhere('caller_seen_at', '<', $heartbeatCut)
                            ->orWhere('callee_seen_at', '<', $heartbeatCut);
                    }));
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $ended = 0;
        foreach ($calls as $call) {
            try {
                if (! $this->refresh($call, $this->contextFor($call))->isActive()) {
                    $ended++;
                }
            } catch (OrderChatException) {
                // ออเดอร์หาย/ไม่มีห้องแล้ว — ปิดสายตรงๆ ไม่ต้องบันทึกในแชท
                OrderCall::query()->whereKey($call->id)->whereIn('status', OrderCall::ACTIVE_STATUSES)->update([
                    'status' => OrderCall::STATUS_FAILED,
                    'end_reason' => 'order_gone',
                    'ended_at' => now(),
                ]);
                $ended++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $ended;
    }

    /**
     * ตัดสายค้างของผู้ใช้เหล่านี้ (หมดเวลาเรียก/หายไป) ก่อนตรวจว่าไม่ว่าง
     *
     * @param  array<int, int>  $userIds
     */
    private function expireStaleFor(array $userIds): void
    {
        $calls = OrderCall::query()
            ->whereIn('status', OrderCall::ACTIVE_STATUSES)
            ->where(fn ($q) => $q->whereIn('caller_user_id', $userIds)->orWhereIn('callee_user_id', $userIds))
            ->limit(10)
            ->get();

        foreach ($calls as $call) {
            try {
                $this->refresh($call, $this->contextFor($call));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function contextFor(OrderCall $call): OrderChatContext
    {
        $conversation = OrderConversation::query()->findOrFail($call->conversation_id);
        $context = $this->resolver->context($conversation->order_type, (int) $conversation->order_id);
        if (! $context) {
            throw OrderChatException::make(OrderChatException::CALL_NOT_FOUND, 'ไม่พบสายนี้', 404);
        }
        $context->conversation = $conversation;

        return $context;
    }

    /**
     * @throws OrderChatException
     */
    private function cleanSdp(string $sdp): string
    {
        $sdp = str_replace("\0", '', $sdp);
        if (strlen($sdp) < 20 || strlen($sdp) > self::MAX_SDP_BYTES || ! str_starts_with(ltrim($sdp), 'v=0')) {
            throw OrderChatException::make(OrderChatException::INVALID_MESSAGE, 'ข้อมูลเชื่อมต่อสายไม่ถูกต้อง ลองโทรใหม่อีกครั้งนะ');
        }

        // middleware TrimStrings ตัด CRLF ท้าย SDP ทิ้ง — SDP ทุกบรรทัดต้องจบด้วย CRLF (Safari/libwebrtc บางรุ่นไม่ยอมรับถ้าขาด)
        return rtrim($sdp, "\r\n")."\r\n";
    }

    /**
     * RTCIceCandidateInit → JSON ที่ปลอดภัย (null = ไม่ถูกต้อง)
     */
    private function cleanCandidate(mixed $candidate): ?string
    {
        if (is_string($candidate)) {
            $candidate = json_decode($candidate, true);
        }
        if (! is_array($candidate) || ! isset($candidate['candidate']) || ! is_string($candidate['candidate'])) {
            return null;
        }

        $line = (string) $candidate['candidate'];
        // candidate ว่าง = สัญญาณ "หมดแล้ว" (end-of-candidates) ส่งต่อได้
        if ($line !== '' && (! str_starts_with($line, 'candidate:') || strlen($line) > 600)) {
            return null;
        }

        $clean = [
            'candidate' => $line,
            'sdpMid' => isset($candidate['sdpMid']) && is_scalar($candidate['sdpMid']) ? mb_substr((string) $candidate['sdpMid'], 0, 32) : null,
            'sdpMLineIndex' => isset($candidate['sdpMLineIndex']) && is_numeric($candidate['sdpMLineIndex']) ? (int) $candidate['sdpMLineIndex'] : null,
        ];
        if (isset($candidate['usernameFragment']) && is_string($candidate['usernameFragment'])) {
            $clean['usernameFragment'] = mb_substr($candidate['usernameFragment'], 0, 64);
        }

        return json_encode($clean, JSON_UNESCAPED_SLASHES);
    }
}
