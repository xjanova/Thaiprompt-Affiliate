<?php

namespace App\Services\OrderChat;

use App\Models\FreshMarketSeller;
use App\Models\OrderCall;
use App\Models\OrderConversation;
use App\Models\PartyBlock;
use App\Models\ShopInquiry;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Moderation\PartyBlockService;
use App\Services\Moderation\PartyCatalog;
use App\Services\Moderation\PartyModerationService;
use App\Services\Moderation\PartyResolver;
use App\Support\Shop\StoreHours;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * 📞 ลูกค้าโทรสอบถามร้านผ่านระบบได้ตลอดเวลาที่ร้านเปิด โดยยังไม่ต้องมีออเดอร์ (เจ้าของ 2026-12-30)
 *
 * - ใช้ได้กับร้านตลาดไทยพร้อมและร้าน e-commerce (ร้านลิงก์ Lazada/AliExpress ไม่มีคนรับสาย จึงไม่มีปุ่ม)
 * - โทรทางเดียว: ลูกค้า → ร้าน · ตัวสาย/สัญญาณ/รีเลย์ใช้ OrderCallService ตัวเดียวกับสายของออเดอร์
 * - เซิร์ฟเวอร์ตรวจเองทุกครั้งที่กดโทร: ร้านเปิดอยู่ + ร้านรับสายได้จริง (ShopCallReach) + ไม่ถูกบล็อก + ไม่โทรถี่เกิน
 * - เวลาปิดร้านตรวจตอนเริ่มโทรเท่านั้น สายที่คุยอยู่คุยต่อจนจบได้
 * - ไม่เปิดเผยเบอร์โทรของฝ่ายใด · ลูกค้าที่ถูกบล็อกเห็นแค่ "ร้านยังไม่พร้อมรับสาย" (ไม่บอกว่าถูกบล็อก)
 */
class ShopInquiryCallService
{
    private const UNREACHABLE_TEXT = 'ร้านยังไม่พร้อมรับสายผ่านระบบตอนนี้ ลองใหม่อีกครั้งภายหลังนะ';

    public function __construct(
        private readonly OrderCallService $calls,
        private readonly OrderChatResolver $resolver,
        private readonly OrderChatSettings $settings,
        private readonly ShopCallReach $reach,
        private readonly PartyModerationService $moderation,
        private readonly PartyBlockService $blocks,
        private readonly PartyResolver $parties,
    ) {}

    // =====================================================
    // ฝั่งลูกค้า
    // =====================================================

    /**
     * สถานะปุ่มโทรของร้าน — available = แสดงปุ่มไหม · can_call = กดโทรได้ตอนนี้ไหม (ไม่ได้ = reason บอกเหตุผล)
     *
     * ยังไม่ล็อกอิน ($viewer = null) เห็นปุ่มตามสภาพร้าน กดแล้วพาไปล็อกอินก่อน
     *
     * @return array{available: bool, can_call: bool, code: string|null, reason: string|null, shop: array{type: string, id: int, name: string}|null}
     */
    public function status(FreshMarketSeller|VendorStore|null $shop, ?User $viewer): array
    {
        $problem = $this->problem($shop, $viewer);

        return [
            'available' => $problem === null || $problem->errorCode !== OrderChatException::SHOP_CALL_NOT_AVAILABLE,
            'can_call' => $problem === null,
            'code' => $problem?->errorCode,
            'reason' => $problem?->getMessage(),
            'shop' => $shop ? ['type' => ShopInquiry::typeOf($shop), 'id' => (int) $shop->id, 'name' => ShopInquiry::nameOf($shop)] : null,
        ];
    }

    /**
     * ICE servers ก่อนเริ่มโทร — ให้เฉพาะคนที่โทรหาร้านนี้ได้จริงตอนนี้ (รหัสรีเลย์ไม่แจกฟรี)
     *
     * @return array{ice_servers: array<int, array<string, mixed>>, turn: bool}
     *
     * @throws OrderChatException
     */
    public function iceServers(User $caller, string $shopType, int $shopId): array
    {
        $this->shopFor($caller, $shopType, $shopId);

        return $this->calls->iceServersFor($caller);
    }

    /**
     * ลูกค้ากดโทรหาร้าน
     *
     * @return array{0: OrderCall, 1: OrderChatContext}
     *
     * @throws OrderChatException
     */
    public function start(User $caller, string $shopType, int $shopId, string $offerSdp): array
    {
        $shop = $this->shopFor($caller, $shopType, $shopId);

        $limits = [
            "shop-call:shop:{$shopType}:{$shopId}:{$caller->id}" => [(int) config('order_chat.limits.shop_calls_per_10_minutes', 3), 600, 'โทรหาร้านนี้หลายครั้งแล้ว'],
            "shop-call:user:{$caller->id}" => [(int) config('order_chat.limits.shop_calls_per_hour', 10), 3600, 'โทรหาร้านต่างๆ หลายครั้งแล้ว'],
        ];
        foreach ($limits as $key => [$max, , $text]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = RateLimiter::availableIn($key);
                throw OrderChatException::make(
                    OrderChatException::RATE_LIMITED,
                    $text.' รออีก '.max(1, (int) ceil($wait / 60)).' นาทีแล้วลองใหม่นะ',
                    429,
                    ['retry_after' => $wait]
                );
            }
        }

        $inquiry = $this->inquiryFor($caller, $shopType, $shopId);
        $context = $this->resolver->context(OrderConversation::TYPE_INQUIRY, (int) $inquiry->id);
        if (! $context) {
            throw OrderChatException::make(OrderChatException::SHOP_CALL_NOT_AVAILABLE, 'โทรหาร้านนี้ผ่านระบบไม่ได้', 404);
        }
        $this->resolver->ensureConversation($context);

        $call = $this->calls->start($context, $caller, (int) $shop->user_id, $offerSdp);

        // นับเฉพาะสายที่ดังที่ร้านจริง (สายไม่ว่างไม่กินโควตา)
        foreach ($limits as $key => [, $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
        $inquiry->forceFill(['last_called_at' => now()])->save();

        return [$call, $context];
    }

    // =====================================================
    // ฝั่งร้าน
    // =====================================================

    /**
     * หน้าเว็บร้าน/แอปร้านถามว่ามีสายสอบถามเรียกเข้าไหม
     *
     * @param  bool  $web  true = หน้าเว็บที่รับสายได้ → จดว่าร้านเปิดหน้าเว็บอยู่
     * @return array<string, mixed>|null
     */
    public function listen(User $user, bool $web): ?array
    {
        if ($web && $this->settings->shopCallsEnabled() && $this->reach->ownsShop((int) $user->id)) {
            $this->reach->markWebOpen((int) $user->id);
        }

        $incoming = $this->calls->incomingFor($user, true);
        if (! $incoming) {
            return null;
        }

        [$call, $context] = $this->calls->load($user, (int) $incoming->id, false);

        return $call->status === OrderCall::STATUS_RINGING ? $this->calls->present($call, $context, $user) : null;
    }

    /**
     * รายการสายสอบถามที่โทรเข้ามาหาร้านของผู้ใช้คนนี้ (ใหม่สุดก่อน)
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentFor(User $owner, int $limit = 50): array
    {
        $rows = OrderCall::query()
            ->join('order_conversations', 'order_conversations.id', '=', 'order_calls.conversation_id')
            ->where('order_conversations.order_type', OrderConversation::TYPE_INQUIRY)
            ->where('order_calls.callee_user_id', $owner->id)
            ->orderByDesc('order_calls.id')
            ->limit($limit)
            ->get(['order_calls.*', 'order_conversations.order_id as inquiry_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $inquiries = ShopInquiry::query()->whereIn('id', $rows->pluck('inquiry_id')->unique())->get()->keyBy('id');
        $shopNames = $this->shopNames($inquiries->values());
        $callerIds = $rows->pluck('caller_user_id')->unique()->values()->all();
        $names = $this->parties->displayNames($callerIds, PartyCatalog::ROLE_BUYER);
        $blocked = PartyBlock::query()
            ->where('blocker_user_id', $owner->id)->where('blocker_role', PartyCatalog::ROLE_STORE)
            ->where('blocked_role', PartyCatalog::ROLE_BUYER)->whereIn('blocked_user_id', $callerIds)
            ->pluck('blocked_user_id')->map(fn ($id) => (int) $id)->all();

        return $rows->map(function (OrderCall $call) use ($inquiries, $shopNames, $names, $blocked) {
            $inquiry = $inquiries->get((int) $call->getAttribute('inquiry_id'));
            $seconds = (int) $call->duration_seconds;

            return [
                'id' => (int) $call->id,
                'caller_name' => (string) ($names[$call->caller_user_id] ?? 'ลูกค้า'),
                'shop_name' => $inquiry ? ($shopNames[$inquiry->shop_type.':'.$inquiry->shop_id] ?? '') : '',
                'status' => $call->status,
                'status_text' => match ($call->status) {
                    OrderCall::STATUS_RINGING => 'กำลังเรียกสาย',
                    OrderCall::STATUS_ACCEPTED => 'กำลังคุย',
                    OrderCall::STATUS_ENDED => 'คุย '.intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).' นาที',
                    OrderCall::STATUS_DECLINED => 'ร้านปฏิเสธสาย',
                    OrderCall::STATUS_CANCELLED => 'ไม่ได้รับ ลูกค้าวางก่อน',
                    OrderCall::STATUS_MISSED => 'ไม่ได้รับ',
                    default => 'ต่อสายไม่สำเร็จ',
                },
                'missed' => in_array($call->status, [OrderCall::STATUS_MISSED, OrderCall::STATUS_CANCELLED], true),
                'blocked' => in_array($call->caller_user_id, $blocked, true),
                'called_at' => $call->created_at?->toIso8601String(),
            ];
        })->all();
    }

    /**
     * ร้านบล็อกคนที่โทรมาก่อกวน (จากจอสายเข้าหรือรายการสาย) — สายที่ยังดังอยู่ถูกปฏิเสธให้ด้วย
     *
     * บล็อกชุดเดียวกับหน้า "บล็อก & รายงาน" → คนนี้โทรหาและสั่งของจากร้านไม่ได้จนกว่าร้านจะปลดบล็อก
     *
     * @throws OrderChatException
     * @throws \App\Services\Moderation\ModerationException
     */
    public function blockCaller(User $owner, int $callId): void
    {
        [$call, $context] = $this->calls->load($owner, $callId, false);
        if (! $context->isInquiry() || $call->callee_user_id !== (int) $owner->id) {
            throw OrderChatException::make(OrderChatException::CALL_NOT_FOUND, 'ไม่พบสายนี้', 404);
        }

        $this->blocks->block($owner, PartyCatalog::ROLE_STORE, $call->caller_user_id, PartyCatalog::ROLE_BUYER, 'โทรสอบถามก่อกวน');

        if ($call->isActive()) {
            $this->calls->hangup($owner, (int) $call->id);
        }
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ร้านที่ลูกค้าคนนี้โทรหาได้ตอนนี้
     *
     * @throws OrderChatException
     */
    private function shopFor(User $caller, string $shopType, int $shopId): FreshMarketSeller|VendorStore
    {
        $shop = ShopInquiry::findShop($shopType, $shopId);
        $problem = $this->problem($shop, $caller);
        if ($problem) {
            throw $problem;
        }

        return $shop;
    }

    /**
     * เหตุผลที่โทรหาร้านนี้ไม่ได้ตอนนี้ (null = โทรได้)
     */
    private function problem(FreshMarketSeller|VendorStore|null $shop, ?User $viewer): ?OrderChatException
    {
        $hidden = OrderChatException::make(OrderChatException::SHOP_CALL_NOT_AVAILABLE, 'โทรหาร้านนี้ผ่านระบบไม่ได้', 404);

        if (! $shop || (int) $shop->user_id <= 0 || ! $this->shopIsPublic($shop) || $viewer?->id === (int) $shop->user_id) {
            return $hidden;
        }
        if (! $this->settings->shopCallsEnabled()) {
            return $hidden;
        }

        $closed = $this->closedReason($shop);
        if ($closed !== null) {
            return OrderChatException::make(OrderChatException::SHOP_CLOSED, $closed, 409);
        }

        if ($viewer && $this->moderation->orderBlockReason((int) $viewer->id, (int) $shop->user_id) !== null) {
            return OrderChatException::make(OrderChatException::SHOP_UNREACHABLE, self::UNREACHABLE_TEXT, 409);
        }
        if (! $this->reach->canReceive((int) $shop->user_id)) {
            return OrderChatException::make(OrderChatException::SHOP_UNREACHABLE, self::UNREACHABLE_TEXT, 409);
        }

        return null;
    }

    private function shopIsPublic(FreshMarketSeller|VendorStore $shop): bool
    {
        if ($shop instanceof FreshMarketSeller) {
            return $shop->isVisibleToBuyers();
        }

        return ! $shop->isAffiliateStore() && (bool) $shop->is_active && $shop->status === 'active';
    }

    /**
     * ร้านปิดอยู่ = ข้อความบอกว่าโทรได้อีกทีเมื่อไร (null = ร้านเปิด)
     */
    private function closedReason(FreshMarketSeller|VendorStore $shop): ?string
    {
        if ($shop instanceof FreshMarketSeller) {
            if ($shop->isOpenNow()) {
                return null;
            }
            $scheduled = $shop->isSwitchedOpen();
        } else {
            if ($shop->orderBlockReason() === null) {
                return null;
            }
            $scheduled = $shop->accepting_orders !== false;
        }

        // ร้านกดปิดเอง = ไม่รู้ว่าจะเปิดเมื่อไร · ปิดตามเวลา = บอกรอบถัดไป
        $next = $scheduled ? StoreHours::nextOpenText($shop->opening_hours) : null;

        return 'ร้านปิดอยู่ โทรได้ตอนร้านเปิด'.($next ? ' ('.$next.')' : '');
    }

    private function inquiryFor(User $caller, string $shopType, int $shopId): ShopInquiry
    {
        $identity = ['shop_type' => $shopType, 'shop_id' => $shopId, 'buyer_user_id' => (int) $caller->id];

        try {
            return ShopInquiry::query()->firstOrCreate($identity);
        } catch (QueryException $e) {
            // กดพร้อมกันสองเครื่อง → ชน unique → ใช้แถวที่อีกคำขอสร้างไว้
            return ShopInquiry::query()->where($identity)->first() ?? throw $e;
        }
    }

    /**
     * ชื่อร้านของสายแต่ละชุด ("ชนิด:id" => ชื่อ) — ดึงทีเดียวต่อชนิดร้าน
     *
     * @param  \Illuminate\Support\Collection<int, ShopInquiry>  $inquiries
     * @return array<string, string>
     */
    private function shopNames($inquiries): array
    {
        $out = [];
        foreach ([ShopInquiry::SHOP_FRESH_MARKET => FreshMarketSeller::class, ShopInquiry::SHOP_STORE => VendorStore::class] as $type => $model) {
            $ids = $inquiries->where('shop_type', $type)->pluck('shop_id')->unique()->values()->all();
            if ($ids !== []) {
                foreach ($model::query()->whereIn('id', $ids)->get() as $shop) {
                    $out[$type.':'.$shop->id] = ShopInquiry::nameOf($shop);
                }
            }
        }

        return $out;
    }
}
