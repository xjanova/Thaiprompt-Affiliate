<?php

namespace App\Services\Gifts;

use App\Events\Gifts\GiftSent;
use App\Exceptions\GiftException;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\GiftItem;
use App\Models\GiftSend;
use App\Models\LiveComment;
use App\Models\LiveCommentBan;
use App\Models\LiveSession;
use App\Models\Order;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Services\DebtCollectionService;
use App\Services\Live\LiveCommentService;
use App\Services\Live\LiveRealtime;
use App\Services\Live\LiveSettings;
use App\Services\NotificationService;
use App\Services\WalletService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * 🎁 ส่งทิป / สติ๊กเกอร์ของขวัญ ให้ไรเดอร์ ร้านค้า หรือผู้ไลฟ์
 *
 * กติกาเงิน (ทั้งหมดอยู่ใน DB transaction เดียว + lockForUpdate กระเป๋าทั้งสองใบเรียงตาม id กัน deadlock):
 *   ผู้ส่ง  −amount_total  (wallet_transactions.type = transfer_out, reference_type = gift_send)
 *   ผู้รับ  +recipient_amount (transfer_in, reference_type = gift_send)
 *   แพลตฟอร์ม +platform_fee (กระเป๋า fee, sub_type = gift_platform_fee)
 *   amount_total = platform_fee + recipient_amount เสมอ (คิดเป็นสตางค์จำนวนเต็ม)
 *
 * ความปลอดภัย:
 *   - ราคาคิดจากแคตตาล็อกเสมอ ไม่รับราคาจากเครื่องลูกข่าย · ทิปเงินเปล่าปัด 2 ตำแหน่ง ต้อง ≥ ขั้นต่ำ
 *   - ผู้รับหาเองจากบริบท (ออเดอร์/งาน/ไลฟ์) ไม่เชื่อ recipient_user_id ที่ส่งมา (ส่งมาแล้วไม่ตรง = ปฏิเสธ)
 *   - idempotency_key ไม่ซ้ำทั้งระบบ — กดซ้ำ/เน็ตหลุดแล้วส่งใหม่ = ได้รายการเดิม ไม่ตัดเงินซ้ำ
 *   - จำกัดความถี่ต่อคน + เพดานต่อครั้ง + เพดานต่อวัน (ตรวจหลังล็อกกระเป๋าผู้ส่ง)
 *   - ไม่ส่งข้อความ LINE ใดๆ — แจ้งผู้รับผ่านกล่องแจ้งเตือนในแอป + Expo push เท่านั้น
 */
class GiftService
{
    public const REFERENCE_TYPE = 'gift_send';

    public const PLATFORM_SUB_TYPE = 'gift_platform_fee';

    public const MESSAGE_MAX = 140;

    /** สถานะงานไรเดอร์ที่ทิปได้ (มีไรเดอร์รับงานแล้ว และยังไม่ล้ม/ยกเลิก) */
    private const RIDER_JOB_TIPPABLE = ['accepted', 'picking_up', 'picked_up', 'delivering', RiderJob::STATUS_AWAITING_RELEASE, 'delivered', 'completed'];

    /** สถานะออเดอร์ร้านค้าที่ทิปได้ (จ่ายแล้ว ยังไม่ยกเลิก/คืนเงิน) */
    private const ORDER_TIPPABLE = ['paid', 'processing', 'shipped', 'delivered', 'completed'];

    private const ORDER_FINISHED = ['delivered', 'completed'];

    /** สถานะออเดอร์ตลาดสดที่ทิปได้ */
    private const FM_TIPPABLE = ['accepted', 'preparing', 'ready', 'delivering', 'delivered', 'completed'];

    private const FM_FINISHED = ['delivered', 'completed'];

    public function __construct(
        private readonly GiftSettings $settings,
        private readonly WalletService $wallets,
        private readonly LiveRealtime $realtime,
    ) {}

    /**
     * ส่งทิป/สติ๊กเกอร์ 1 ครั้ง
     *
     * @param  array{recipient_role?: string, recipient_user_id?: int|string|null, context_type?: string, context_id?: int|string, gift_code?: string|null, gift_item_id?: int|string|null, quantity?: int|string|null, tip_amount?: float|int|string|null, message?: string|null, idempotency_key?: string}  $payload
     *
     * @throws GiftException
     */
    public function send(User $sender, array $payload): GiftSend
    {
        if (! $this->settings->enabled()) {
            throw GiftException::make(GiftException::GIFTS_DISABLED, 'ระบบทิปและสติ๊กเกอร์ปิดอยู่ชั่วคราว', 403);
        }

        $key = trim((string) ($payload['idempotency_key'] ?? ''));
        if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key)) {
            throw GiftException::make(GiftException::VALIDATION_ERROR, 'คำขอไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง', 422);
        }
        // ผูกคีย์กับผู้ส่ง — คีย์เดียวกันของคนละคนไม่ชนกัน และเดาคีย์คนอื่นไม่ได้ผล
        $storedKey = $sender->id.':'.$key;

        // ส่งซ้ำด้วยคีย์เดิม → คืนรายการเดิม (ไม่นับความถี่ ไม่ตัดเงิน)
        if ($existing = GiftSend::where('idempotency_key', $storedKey)->first()) {
            return $existing;
        }

        $role = (string) ($payload['recipient_role'] ?? '');
        $contextType = (string) ($payload['context_type'] ?? '');
        $contextId = (int) ($payload['context_id'] ?? 0);
        if (! in_array($role, GiftSend::ROLES, true) || ! in_array($contextType, GiftSend::CONTEXTS, true) || $contextId <= 0) {
            throw GiftException::make(GiftException::VALIDATION_ERROR, 'ไม่พบผู้รับของขวัญนี้', 422);
        }

        // ---- ราคา (คิดเป็นสตางค์) ----
        [$item, $unitCents, $quantity] = $this->resolvePrice($payload);
        $amountCents = $unitCents * $quantity;
        if ($amountCents > self::cents($this->settings->maxPerSend())) {
            throw GiftException::make(GiftException::LIMIT_EXCEEDED, 'ยอดต่อครั้งต้องไม่เกิน ฿'.number_format($this->settings->maxPerSend(), 2), 422);
        }

        // ---- ผู้รับ (หาเองจากบริบท) ----
        [$recipient] = $this->resolveRecipient($sender, $role, $contextType, $contextId);
        $claimed = $payload['recipient_user_id'] ?? null;
        if ($claimed !== null && $claimed !== '' && (int) $claimed !== (int) $recipient->id) {
            throw GiftException::make(GiftException::NOT_ELIGIBLE, 'ผู้รับไม่ตรงกับออเดอร์นี้ กรุณาเปิดหน้าใหม่แล้วลองอีกครั้ง', 422);
        }

        // ---- ข้อความ ----
        $message = $this->cleanMessage((string) ($payload['message'] ?? ''));

        // ---- ค่าธรรมเนียม ----
        $feePercent = ($item !== null || $contextType === GiftSend::CONTEXT_LIVE_SESSION)
            ? $this->settings->stickerFeePercent()
            : $this->settings->tipFeePercent();
        $feeCents = (int) round($amountCents * $feePercent / 100, 0, PHP_ROUND_HALF_UP);
        $recipientCents = $amountCents - $feeCents;
        if ($recipientCents <= 0) {
            throw GiftException::make(GiftException::VALIDATION_ERROR, 'ยอดน้อยเกินไป', 422);
        }

        // ---- ความถี่ (นับเฉพาะคำขอจริงที่ผ่านการตรวจข้อมูลแล้ว) ----
        $rateKey = 'gift-send:'.$sender->id;
        if (RateLimiter::tooManyAttempts($rateKey, $this->settings->ratePerMinute())) {
            throw GiftException::make(GiftException::TOO_FAST, 'ส่งถี่เกินไป กรุณารอสักครู่', 429, [
                'retry_after' => RateLimiter::availableIn($rateKey),
            ]);
        }
        RateLimiter::hit($rateKey, 60);

        try {
            $send = DB::transaction(fn () => $this->commit(
                $sender, $recipient, $role, $contextType, $contextId, $item, $unitCents, $quantity,
                $amountCents, $feePercent, $feeCents, $recipientCents, $message, $storedKey
            ));
        } catch (QueryException $e) {
            // คำขอคู่ขนานคีย์เดียวกัน: อีกคำขอบันทึกไปก่อน (unique index) → คืนรายการนั้น
            if ($existing = GiftSend::where('idempotency_key', $storedKey)->first()) {
                return $existing;
            }

            Log::error('Gift send failed (db)', ['sender_id' => $sender->id, 'context' => $contextType, 'error' => $e->getMessage()]);
            throw GiftException::make(GiftException::VALIDATION_ERROR, 'ส่งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        } catch (GiftException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // ข้อผิดพลาดจากกระเป๋า (เช่น ยอดถูกใช้ไประหว่างรอ) — transaction rollback แล้ว ไม่มีเงินขยับ
            Log::warning('Gift send failed', ['sender_id' => $sender->id, 'context' => $contextType, 'error' => $e->getMessage()]);
            throw GiftException::make(GiftException::VALIDATION_ERROR, 'ส่งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 409);
        }

        if ($send->wasRecentlyCreated) {
            $this->afterSent($send, $sender, $recipient);
        }

        return $send;
    }

    /**
     * ผู้ที่ผู้ใช้นี้ทิปได้ในบริบทนี้ (ใช้แสดงปุ่มบนหน้าออเดอร์/ไลฟ์)
     *
     * @return array<int, array{recipient_role: string, recipient_user_id: int, name: string, avatar_url: string|null}>
     */
    public function targets(User $user, string $contextType, int $contextId): array
    {
        if (! $this->settings->enabled() || ! in_array($contextType, GiftSend::CONTEXTS, true) || $contextId <= 0) {
            return [];
        }

        $roles = match ($contextType) {
            GiftSend::CONTEXT_LIVE_SESSION => [GiftSend::ROLE_HOST],
            GiftSend::CONTEXT_RIDER_JOB => [GiftSend::ROLE_RIDER],
            default => [GiftSend::ROLE_RIDER, GiftSend::ROLE_STORE],
        };

        $targets = [];
        foreach ($roles as $role) {
            try {
                [$recipient, $displayName] = $this->resolveRecipient($user, $role, $contextType, $contextId);
            } catch (GiftException) {
                continue;
            }

            $targets[] = [
                'recipient_role' => $role,
                'recipient_user_id' => (int) $recipient->id,
                'name' => $displayName,
                'avatar_url' => null,
            ];
        }

        return $targets;
    }

    /**
     * แปลงรายการเป็นข้อมูลแสดงผล — ยอดที่ผู้รับได้/ค่าธรรมเนียม แสดงเฉพาะผู้รับและแอดมิน
     *
     * @return array<string, mixed>
     */
    public function present(GiftSend $send, ?int $viewerId = null, bool $admin = false): array
    {
        $snapshot = $send->gift_snapshot;
        $isRecipient = $viewerId !== null && (int) $send->recipient_user_id === $viewerId;
        $showSplit = $admin || $isRecipient;

        return [
            'id' => (int) $send->id,
            'kind' => $snapshot ? 'gift' : 'tip',
            'gift' => $snapshot ?: null,
            'quantity' => (int) $send->quantity,
            'amount_total' => round((float) $send->amount_total, 2),
            'recipient_amount' => $showSplit ? round((float) $send->recipient_amount, 2) : null,
            'platform_fee' => $showSplit ? round((float) $send->platform_fee, 2) : null,
            'message' => $send->message,
            'sender_name' => self::shortName($send->sender?->name, 'ผู้ใช้'),
            'recipient_name' => self::shortName($send->recipient?->name, 'ผู้รับ'),
            'recipient_role' => (string) $send->recipient_role,
            'context_type' => (string) $send->context_type,
            'context_id' => (int) $send->context_id,
            'created_at' => $send->created_at?->toIso8601String(),
        ];
    }

    /**
     * แคตตาล็อก + ขีดจำกัด (ตอบแอป/เว็บ)
     *
     * @return array<string, mixed>
     */
    public function catalog(?User $user = null): array
    {
        $balance = null;
        if ($user) {
            $balance = round((float) (Wallet::where('user_id', $user->id)->value('balance') ?? 0), 2);
        }

        return [
            'enabled' => $this->settings->enabled(),
            'items' => GiftItem::active()->get()->map(fn (GiftItem $item) => [
                'id' => (int) $item->id,
                'code' => (string) $item->code,
                'name_th' => (string) $item->name_th,
                'emoji' => (string) $item->emoji,
                'animation' => (string) $item->animation,
                'price_thb' => round((float) $item->price_thb, 2),
                'tier' => (string) $item->tier,
            ])->values()->all(),
            'tip' => [
                'min' => $this->settings->tipMin(),
                'max_per_send' => $this->settings->maxPerSend(),
            ],
            'limits' => [
                'max_quantity' => $this->settings->maxQuantity(),
                'max_message_length' => self::MESSAGE_MAX,
                'max_per_day' => $this->settings->maxPerDay(),
            ],
            'fee' => [
                'sticker_percent' => $this->settings->stickerFeePercent(),
                'tip_percent' => $this->settings->tipFeePercent(),
            ],
            'wallet_balance' => $balance,
        ];
    }

    /**
     * ยอดรวมที่ได้รับ (ไว้แสดงบนการ์ด)
     *
     * @return array{count: int, amount: float}
     */
    public function receivedTotals(int $userId, ?string $role = null): array
    {
        $query = GiftSend::receivedBy($userId)->when($role, fn ($q) => $q->where('recipient_role', $role));

        return [
            'count' => (int) (clone $query)->count(),
            'amount' => round((float) (clone $query)->sum('recipient_amount'), 2),
        ];
    }

    /**
     * @return array{count: int, amount: float}
     */
    public function sentTotals(int $userId): array
    {
        $query = GiftSend::sentBy($userId);

        return [
            'count' => (int) (clone $query)->count(),
            'amount' => round((float) (clone $query)->sum('amount_total'), 2),
        ];
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * งานเงินทั้งหมด (เรียกภายใน DB transaction)
     */
    private function commit(
        User $sender,
        User $recipient,
        string $role,
        string $contextType,
        int $contextId,
        ?GiftItem $item,
        int $unitCents,
        int $quantity,
        int $amountCents,
        float $feePercent,
        int $feeCents,
        int $recipientCents,
        ?string $message,
        string $storedKey,
    ): GiftSend {
        $senderWallet = $this->wallets->getOrCreateWallet($sender);
        $recipientWallet = $this->wallets->getOrCreateWallet($recipient);

        // ล็อกทั้งสองใบเรียงตาม id (กัน deadlock เวลาสองคนส่งหากันพร้อมกัน)
        $locked = Wallet::whereIn('id', [$senderWallet->id, $recipientWallet->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $senderWallet = $locked[$senderWallet->id];
        $recipientWallet = $locked[$recipientWallet->id];

        // หลังล็อก: คีย์เดิมถูกบันทึกไประหว่างรอ → คืนรายการเดิม
        if ($existing = GiftSend::where('idempotency_key', $storedKey)->first()) {
            return $existing;
        }

        if (! $senderWallet->isActive()) {
            throw GiftException::make(GiftException::WALLET_INACTIVE, 'กระเป๋าเงินของคุณใช้งานไม่ได้ในขณะนี้', 403);
        }
        if (! $recipientWallet->isActive()) {
            throw GiftException::make(GiftException::WALLET_INACTIVE, 'ผู้รับยังรับของขวัญไม่ได้ในขณะนี้', 409);
        }
        if ($blocked = DebtCollectionService::withdrawalBlockedMessage((int) $sender->id)) {
            throw GiftException::make(GiftException::NOT_ELIGIBLE, $blocked, 403);
        }

        $amount = $amountCents / 100;

        // เพดานต่อวัน — นับหลังล็อกกระเป๋าผู้ส่ง (คำขอของคนเดียวกันเข้าคิวกันที่นี่)
        // ต้องเป็น locking read: snapshot ของ transaction ถูกจับไว้ตั้งแต่ getOrCreateWallet ด้านบน
        // อ่านธรรมดาจะไม่เห็นรายการที่คำขอพร้อมกันเพิ่ง commit → ข้ามเพดานได้
        $todayCents = self::cents(GiftSend::sentBy((int) $sender->id)->where('created_at', '>=', now()->startOfDay())->lockForUpdate()->sum('amount_total'));
        if ($todayCents + $amountCents > self::cents($this->settings->maxPerDay())) {
            throw GiftException::make(GiftException::LIMIT_EXCEEDED, 'วันนี้ส่งครบเพดาน ฿'.number_format($this->settings->maxPerDay(), 2).' แล้ว', 422);
        }

        if (self::cents($senderWallet->balance) < $amountCents) {
            throw GiftException::make(GiftException::INSUFFICIENT_BALANCE, 'ยอดเงินในกระเป๋าไม่พอ กรุณาเติมเงินก่อน', 422, [
                'required' => round($amount, 2),
            ]);
        }

        // ไรเดอร์ที่ถือเงิน COD อยู่ ใช้ได้เฉพาะยอดที่ไม่ติดภาระนำส่ง (กติกาเดียวกับถอน/โอน)
        $reserve = RiderJob::codReserveForUser((int) $sender->id);
        if ($reserve > 0 && self::cents($senderWallet->balance) - self::cents($reserve) < $amountCents) {
            throw GiftException::make(GiftException::INSUFFICIENT_BALANCE, 'ยอด ฿'.number_format($reserve, 2).' ถูกกันไว้สำหรับนำส่งเงินเก็บปลายทาง จึงใช้ส่งของขวัญไม่ได้', 422);
        }

        $snapshot = $item?->snapshot();
        $send = GiftSend::create([
            'sender_user_id' => $sender->id,
            'recipient_user_id' => $recipient->id,
            'recipient_role' => $role,
            'gift_item_id' => $item?->id,
            'quantity' => $quantity,
            'unit_price' => $unitCents / 100,
            'amount_total' => $amount,
            'fee_percent' => $feePercent,
            'platform_fee' => $feeCents / 100,
            'recipient_amount' => $recipientCents / 100,
            'context_type' => $contextType,
            'context_id' => $contextId,
            'message' => $message,
            'idempotency_key' => $storedKey,
            'status' => GiftSend::STATUS_COMPLETED,
            'gift_snapshot' => $snapshot,
        ]);

        $label = $snapshot ? $snapshot['emoji'].' '.$snapshot['name_th'].' x'.$quantity : 'ทิป';
        $meta = [
            'gift_send_id' => (int) $send->id,
            'gift_code' => $snapshot['code'] ?? null,
            'quantity' => $quantity,
            'context_type' => $contextType,
            'context_id' => $contextId,
            'recipient_role' => $role,
        ];

        $out = $this->wallets->deductForService(
            $senderWallet,
            $amount,
            'ส่ง'.$label.' ให้'.(GiftSend::ROLE_LABELS[$role] ?? 'ผู้รับ'),
            self::REFERENCE_TYPE,
            (int) $send->id,
            $meta,
            'transfer_out'
        );

        $in = $this->wallets->deposit(
            $recipientWallet,
            $recipientCents / 100,
            'ได้รับ'.$label.' จากลูกค้า'.($feeCents > 0 ? ' (หักค่าธรรมเนียม ฿'.number_format($feeCents / 100, 2).')' : ''),
            self::REFERENCE_TYPE,
            (int) $send->id,
            $meta,
            'transfer_in'
        );

        $platformTxId = null;
        if ($feeCents > 0) {
            $platformTxId = PlatformWallet::getFeeWallet()->addFunds($feeCents / 100, self::PLATFORM_SUB_TYPE, self::REFERENCE_TYPE, (int) $send->id, $meta)->id;
        }

        $send->forceFill([
            'sender_wallet_transaction_id' => $out->id,
            'recipient_wallet_transaction_id' => $in->id,
            'platform_transaction_id' => $platformTxId,
        ])->save();

        // ของขวัญในไลฟ์ → เป็นบรรทัดคอมเมนต์ คนดูทุกคนเห็นผ่าน polling เดิม (ใน transaction เดียวกับเงิน)
        if ($contextType === GiftSend::CONTEXT_LIVE_SESSION) {
            $this->postLiveGiftLine($send, $sender);
        }

        return $send;
    }

    /**
     * @return array{0: GiftItem|null, 1: int, 2: int} [สติ๊กเกอร์|null, ราคาต่อชิ้น (สตางค์), จำนวน]
     */
    private function resolvePrice(array $payload): array
    {
        $code = trim((string) ($payload['gift_code'] ?? ''));
        $itemId = (int) ($payload['gift_item_id'] ?? 0);

        if ($code !== '' || $itemId > 0) {
            $item = GiftItem::where('is_active', true)
                ->when($code !== '', fn ($q) => $q->where('code', $code), fn ($q) => $q->whereKey($itemId))
                ->first();
            if (! $item) {
                throw GiftException::make(GiftException::VALIDATION_ERROR, 'ไม่พบสติ๊กเกอร์นี้ หรือปิดขายแล้ว', 422);
            }

            $rawQty = $payload['quantity'] ?? 1;
            if (! is_numeric($rawQty) || (int) $rawQty != $rawQty) {
                throw GiftException::make(GiftException::VALIDATION_ERROR, 'จำนวนไม่ถูกต้อง', 422);
            }
            $quantity = (int) $rawQty;
            if ($quantity < 1 || $quantity > $this->settings->maxQuantity()) {
                throw GiftException::make(GiftException::VALIDATION_ERROR, 'จำนวนต้องอยู่ระหว่าง 1–'.$this->settings->maxQuantity(), 422);
            }

            $unit = self::cents($item->price_thb);
            if ($unit < self::cents(GiftSettings::MIN_AMOUNT)) {
                throw GiftException::make(GiftException::VALIDATION_ERROR, 'สติ๊กเกอร์นี้ยังไม่พร้อมขาย', 422);
            }

            return [$item, $unit, $quantity];
        }

        $raw = $payload['tip_amount'] ?? null;
        if (! is_numeric($raw) || ! is_finite((float) $raw)) {
            throw GiftException::make(GiftException::VALIDATION_ERROR, 'กรุณาระบุจำนวนเงินทิป', 422);
        }
        $cents = self::cents($raw);
        if ($cents < self::cents($this->settings->tipMin())) {
            throw GiftException::make(GiftException::VALIDATION_ERROR, 'ทิปขั้นต่ำ ฿'.number_format($this->settings->tipMin(), 2), 422);
        }

        return [null, $cents, 1];
    }

    /**
     * หาผู้รับจากบริบท + ตรวจสิทธิ์ผู้ส่ง
     *
     * @return array{0: User, 1: string} [ผู้รับ, ชื่อที่แสดง]
     *
     * @throws GiftException NOT_ELIGIBLE
     */
    private function resolveRecipient(User $sender, string $role, string $contextType, int $contextId): array
    {
        $deny = fn (string $message = 'คุณส่งของขวัญในรายการนี้ไม่ได้') => GiftException::make(GiftException::NOT_ELIGIBLE, $message, 403);

        [$recipient, $name] = match ($contextType) {
            GiftSend::CONTEXT_LIVE_SESSION => $this->liveRecipient($sender, $role, $contextId, $deny),
            GiftSend::CONTEXT_RIDER_JOB => $this->riderJobRecipient($sender, $role, $contextId, $deny),
            GiftSend::CONTEXT_ORDER => $this->orderRecipient($sender, $role, $contextId, $deny),
            GiftSend::CONTEXT_FRESH_MARKET_ORDER => $this->freshMarketRecipient($sender, $role, $contextId, $deny),
        };

        if ((int) $recipient->id === (int) $sender->id) {
            throw $deny('ส่งของขวัญให้ตัวเองไม่ได้');
        }
        if (method_exists($recipient, 'trashed') && $recipient->trashed()) {
            throw $deny('ผู้รับปิดบัญชีแล้ว');
        }

        return [$recipient, self::shortName($name, GiftSend::ROLE_LABELS[$role] ?? 'ผู้รับ')];
    }

    /**
     * @return array{0: User, 1: string|null}
     */
    private function liveRecipient(User $sender, string $role, int $sessionId, \Closure $deny): array
    {
        $session = LiveSession::with('store:id,store_name')->find($sessionId);
        // ระบบไลฟ์ถูกปิด = ไลฟ์ทั้งหมดกำลังถูกจบ → ไม่รับของขวัญ
        if ($role !== GiftSend::ROLE_HOST || ! $session || ! $session->isLive() || ! app(LiveSettings::class)->enabled()) {
            throw $deny('ไลฟ์นี้ไม่ได้ออกอากาศอยู่');
        }
        if (LiveCommentBan::where('store_id', $session->store_id)->where('user_id', $sender->id)->exists()) {
            throw $deny('คุณถูกร้านนี้ระงับในห้องไลฟ์');
        }

        $host = User::find($session->user_id);
        if (! $host) {
            throw $deny();
        }

        return [$host, $session->store?->store_name ?: $host->name];
    }

    /**
     * @return array{0: User, 1: string|null}
     */
    private function riderJobRecipient(User $sender, string $role, int $jobId, \Closure $deny): array
    {
        $job = RiderJob::find($jobId);
        if ($role !== GiftSend::ROLE_RIDER || ! $job) {
            throw $deny();
        }

        $isBuyer = (int) $job->customer_id === (int) $sender->id;
        if (! $isBuyer) {
            try {
                $source = $job->source;
            } catch (\Throwable) {
                $source = null; // source_type ที่ระบบไม่รู้จัก = ไม่ใช่ผู้ซื้อ
            }
            $isBuyer = $source instanceof Model && $this->sourceBuyerId($source) === (int) $sender->id;
        }
        if (! $isBuyer) {
            throw $deny();
        }

        return $this->riderOfJob($job, $deny);
    }

    /**
     * @return array{0: User, 1: string|null}
     */
    private function orderRecipient(User $sender, string $role, int $orderId, \Closure $deny): array
    {
        $order = Order::find($orderId);
        if (! $order || (int) $order->user_id !== (int) $sender->id) {
            throw $deny();
        }
        if (! in_array((string) $order->status, self::ORDER_TIPPABLE, true)) {
            throw $deny('ออเดอร์นี้ยังทิปไม่ได้ (ต้องชำระเงินแล้วและไม่ถูกยกเลิก)');
        }
        if (in_array((string) $order->status, self::ORDER_FINISHED, true)) {
            $this->assertWithinWindow($order->delivered_at ?? $order->updated_at, $deny);
        }

        if ($role === GiftSend::ROLE_STORE) {
            $ownerId = null;
            $storeName = null;
            if ($order->store_id && ($store = VendorStore::find($order->store_id))) {
                $ownerId = (int) $store->user_id;
                $storeName = $store->store_name;
            }
            if (! $ownerId) {
                // ออเดอร์เก่าไม่มี store_id → ใช้ผู้ขายถ้ามีคนเดียว (หลายร้าน = ไม่รู้ว่าจะให้ใคร)
                $sellerIds = $order->sellerIds();
                $ownerId = count($sellerIds) === 1 ? $sellerIds[0] : null;
            }
            $owner = $ownerId ? User::find($ownerId) : null;
            if (! $owner) {
                throw $deny('ไม่พบร้านของออเดอร์นี้');
            }

            return [$owner, $storeName ?: $owner->name];
        }

        if ($role === GiftSend::ROLE_RIDER) {
            $job = RiderJob::forSource($order)->whereNotNull('rider_id')->whereIn('status', self::RIDER_JOB_TIPPABLE)->latest('id')->first();
            if (! $job) {
                throw $deny('ออเดอร์นี้ยังไม่มีไรเดอร์');
            }

            return $this->riderOfJob($job, $deny);
        }

        throw $deny();
    }

    /**
     * @return array{0: User, 1: string|null}
     */
    private function freshMarketRecipient(User $sender, string $role, int $orderId, \Closure $deny): array
    {
        $order = FreshMarketOrder::find($orderId);
        if (! $order || (int) $order->buyer_id !== (int) $sender->id) {
            throw $deny();
        }
        if (! in_array((string) $order->status, self::FM_TIPPABLE, true)) {
            throw $deny('ออเดอร์นี้ยังทิปไม่ได้');
        }
        if (in_array((string) $order->status, self::FM_FINISHED, true)) {
            $this->assertWithinWindow($order->completed_at ?? $order->delivered_at ?? $order->updated_at, $deny);
        }

        if ($role === GiftSend::ROLE_STORE) {
            $seller = FreshMarketSeller::find($order->seller_id);
            $owner = $seller ? User::find($seller->user_id) : null;
            if (! $owner) {
                throw $deny('ไม่พบร้านของออเดอร์นี้');
            }

            return [$owner, $seller->shop_name ?: $owner->name];
        }

        if ($role === GiftSend::ROLE_RIDER) {
            $job = $order->rider_job_id ? RiderJob::find($order->rider_job_id) : null;
            if (! $job || ! $job->rider_id || ! in_array((string) $job->status, self::RIDER_JOB_TIPPABLE, true)) {
                $job = RiderJob::forSource($order)->whereNotNull('rider_id')->whereIn('status', self::RIDER_JOB_TIPPABLE)->latest('id')->first();
            }
            if (! $job) {
                throw $deny('ออเดอร์นี้ยังไม่มีไรเดอร์');
            }

            return $this->riderOfJob($job, $deny);
        }

        throw $deny();
    }

    /**
     * ไรเดอร์ของงาน (ต้องรับงานแล้ว และงานยังไม่ล้ม/ยกเลิก · งานจบแล้วต้องอยู่ในช่วงวันที่กำหนด)
     *
     * @return array{0: User, 1: string|null}
     */
    private function riderOfJob(RiderJob $job, \Closure $deny): array
    {
        if (! $job->rider_id || ! in_array((string) $job->status, self::RIDER_JOB_TIPPABLE, true)) {
            throw $deny('งานนี้ยังทิปไรเดอร์ไม่ได้');
        }
        if ($job->status === 'completed') {
            $this->assertWithinWindow($job->completed_at ?? $job->updated_at, $deny);
        }

        $rider = Rider::find($job->rider_id);
        $user = $rider ? User::find($rider->user_id) : null;
        if (! $user) {
            throw $deny('ไม่พบไรเดอร์ของงานนี้');
        }

        return [$user, $user->name];
    }

    private function assertWithinWindow(mixed $at, \Closure $deny): void
    {
        $days = $this->settings->tipWindowDays();
        if ($at === null || now()->subDays($days)->gt($at)) {
            throw $deny('เลยเวลาให้ทิปแล้ว (ภายใน '.$days.' วันหลังส่งสำเร็จ)');
        }
    }

    private function sourceBuyerId(Model $source): ?int
    {
        return match (true) {
            $source instanceof Order => (int) $source->user_id,
            $source instanceof FreshMarketOrder => (int) $source->buyer_id,
            default => isset($source->user_id) ? (int) $source->user_id : null,
        };
    }

    /**
     * บรรทัดของขวัญในห้องไลฟ์ + นับคอมเมนต์
     */
    private function postLiveGiftLine(GiftSend $send, User $sender): void
    {
        $session = LiveSession::find($send->context_id);
        if (! $session) {
            return;
        }

        $snapshot = $send->gift_snapshot;
        $gift = [
            'code' => $snapshot['code'] ?? 'tip',
            'emoji' => $snapshot['emoji'] ?? '💸',
            'name_th' => $snapshot['name_th'] ?? 'ทิป',
            'animation' => $snapshot['animation'] ?? 'tip',
            'tier' => $snapshot['tier'] ?? $this->tierForAmount((float) $send->amount_total),
            'quantity' => (int) $send->quantity,
            'amount_total' => round((float) $send->amount_total, 2),
            // ให้หน้าดูรู้ว่าบรรทัดไหนเป็นของที่ตัวเองเพิ่งส่ง (เล่นแอนิเมชันไปแล้ว ไม่เล่นซ้ำ)
            'send_id' => (int) $send->id,
        ];

        $body = $gift['emoji'].' ส่ง'.$gift['name_th'].($gift['quantity'] > 1 ? ' x'.$gift['quantity'] : '');
        if ($send->message) {
            // ข้อความในห้องไลฟ์ผ่านตัวกรองเดียวกับคอมเมนต์ (คำต้องห้ามของร้าน)
            $clean = app(LiveCommentService::class)->clean($send->message);
            if ($clean !== '') {
                $body .= ' · '.$clean;
            }
        }

        LiveComment::create([
            'live_session_id' => $session->id,
            'user_id' => $sender->id,
            'body' => mb_substr($body, 0, 300),
            'is_seller' => false,
            'gift_send_id' => $send->id,
            'gift' => $gift,
        ]);

        LiveSession::whereKey($session->id)->increment('comments_count');
    }

    /**
     * หลังเงินเข้าแล้ว (หลัง commit): แจ้งผู้รับ + แจ้งห้องไลฟ์ + ยิงอีเวนต์ GiftSent
     */
    private function afterSent(GiftSend $send, User $sender, User $recipient): void
    {
        try {
            event(new GiftSent($send));
        } catch (\Throwable $e) {
            Log::warning('GiftSent listeners failed', ['gift_send_id' => $send->id, 'error' => $e->getMessage()]);
        }

        if ($send->context_type === GiftSend::CONTEXT_LIVE_SESSION) {
            $comment = LiveComment::where('gift_send_id', $send->id)->first();
            if ($comment) {
                $this->realtime->push((int) $send->context_id, 'gift.sent', [
                    'comment_id' => (int) $comment->id,
                    'name' => self::shortName($sender->name, 'ผู้ชม'),
                    'gift' => $comment->gift,
                ], false);
            }
        }

        try {
            $snapshot = $send->gift_snapshot;
            $what = $snapshot ? $snapshot['emoji'].' '.$snapshot['name_th'].($send->quantity > 1 ? ' x'.$send->quantity : '') : '💸 ทิป';
            $body = self::shortName($sender->name, 'ลูกค้า').' ส่ง'.$what.' ให้คุณ · ได้รับ ฿'.number_format((float) $send->recipient_amount, 2).' เข้ากระเป๋าแล้ว';
            if ($send->message) {
                $body .= ' — "'.$send->message.'"';
            }

            app(NotificationService::class)->create(
                $recipient,
                'gift_received',
                '🎁 คุณได้รับของขวัญ!',
                $body,
                [
                    'type' => 'gift_received',
                    'gift_send_id' => (int) $send->id,
                    'recipient_role' => $send->recipient_role,
                    'context_type' => $send->context_type,
                    'context_id' => (int) $send->context_id,
                    'amount' => round((float) $send->recipient_amount, 2),
                    'screen' => $send->recipient_role === GiftSend::ROLE_RIDER ? 'rider-earnings' : 'wallet',
                ],
            );
        } catch (\Throwable $e) {
            // แจ้งเตือนล้มต้องไม่ทำให้การส่ง (ที่เงินเข้าแล้ว) ล้มตาม
            Log::warning('Gift notify failed', ['gift_send_id' => $send->id, 'error' => $e->getMessage()]);
        }
    }

    private function tierForAmount(float $amount): string
    {
        return match (true) {
            $amount >= 1000 => 'legendary',
            $amount >= 300 => 'large',
            $amount >= 50 => 'medium',
            default => 'small',
        };
    }

    /**
     * ตัดแท็ก/อักขระควบคุม ยุบช่องว่าง จำกัด 140 ตัวอักษร (ว่าง = null)
     */
    private function cleanMessage(string $message): ?string
    {
        $text = strip_tags($message);
        $text = (string) preg_replace('/[\x{0000}-\x{001F}\x{007F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $text = mb_substr($text, 0, self::MESSAGE_MAX);

        return $text === '' ? null : $text;
    }

    private static function shortName(?string $name, string $fallback): string
    {
        $name = trim((string) $name);

        return $name !== '' ? mb_substr($name, 0, 30) : $fallback;
    }

    /**
     * บาท → สตางค์จำนวนเต็ม (ปัดครึ่งขึ้น) — ไม่บวกลบทศนิยมตรงๆ
     */
    public static function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100, 0, PHP_ROUND_HALF_UP);
    }
}
