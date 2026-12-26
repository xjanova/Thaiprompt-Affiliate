<?php

namespace App\Services\Refunds;

use App\Exceptions\RefundException;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketOrderItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\OrderRefundRequest;
use App\Models\User;
use App\Support\TransactionGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ขั้นตอนคำขอคืนเงิน: ผู้ซื้อยื่น → ร้าน/แอดมินตรวจ → อนุมัติ (คืนเงินจริงผ่านบริการคืนเงินตัวเดียวกับปุ่มคืนเงิน) / ไม่อนุมัติ
 *
 * กติกาสิทธิ์:
 *  - ผู้ซื้อ: ยื่นได้เฉพาะออเดอร์ของตัวเอง (ทีละคำขอต่อออเดอร์) · อนุมัติ/ไม่อนุมัติเองไม่ได้
 *  - ร้าน: ตัดสินคำขอของผู้ซื้อในออเดอร์ร้านตัวเอง · หลังปล่อยเงินแล้ว (นอกหน้าต่างเวลา) อนุมัติ = ส่งต่อแอดมิน
 *  - แอดมิน: ตัดสินได้ทุกคำขอ (รวมคำขอที่ร้านยื่นเอง) · ห้ามอนุมัติคำขอของตัวเอง
 * อนุมัติ = idempotency key "request-{id}" → กดซ้ำ/สองคนกดพร้อมกันก็คืนเงินครั้งเดียว
 */
class RefundRequestService
{
    use Concerns\NormalizesRefundInput;

    /** ไฟล์รูปประกอบ: private disk (เปิดผ่าน endpoint ที่ตรวจสิทธิ์เท่านั้น) */
    public const PHOTO_DISK = 'local';

    public const PHOTO_DIR = 'refund-requests';

    public function __construct(
        protected ?FreshMarketRefundService $fresh = null,
        protected ?ShopRefundService $shop = null,
        protected ?RefundNotifier $notifier = null,
        protected ?RefundPolicy $policy = null,
    ) {
        $this->fresh ??= app(FreshMarketRefundService::class);
        $this->shop ??= app(ShopRefundService::class);
        $this->notifier ??= new RefundNotifier;
        $this->policy ??= new RefundPolicy;
    }

    /**
     * ผู้ซื้อยื่นคำขอคืนเงิน (เหตุผล + รูป jpg/png/webp ไม่บังคับ + รายการ/ยอดที่ขอ ไม่บังคับ)
     *
     * @param  array{reason: string, lines?: array, amount?: mixed, refund_delivery?: bool}  $data
     *
     * @throws RefundException
     */
    public function createForBuyer(User $buyer, string $channel, int $orderId, array $data, ?UploadedFile $photo = null): OrderRefundRequest
    {
        $order = $this->resolveOrder($channel, $orderId);

        if ((int) $this->buyerIdOf($order) !== (int) $buyer->id) {
            throw RefundException::make('ORDER_NOT_FOUND', 'ไม่พบคำสั่งซื้อนี้', 404);
        }

        $this->assertOrderRefundable($order);

        if (! $this->policy->buyerMayRequest($this->deliveredAtOf($order))) {
            throw RefundException::make('REQUEST_WINDOW_CLOSED', 'เลยระยะเวลาขอคืนเงินแล้ว ('.$this->policy->buyerRequestDays().' วันหลังได้รับสินค้า) กรุณาติดต่อเจ้าหน้าที่', 422);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5) {
            throw RefundException::make('REASON_REQUIRED', 'กรุณาระบุเหตุผลที่ขอคืนเงินอย่างน้อย 5 ตัวอักษร', 422);
        }

        $lines = $this->normalizeLines($data['lines'] ?? []);
        $this->assertLinesBelong($order, $lines);
        $amount = $this->normalizeMoney($data['amount'] ?? null, 'ยอดเงินที่ขอคืน');

        $path = $photo ? $this->storePhoto($photo) : null;

        try {
            $request = DB::transaction(function () use ($order, $channel, $buyer, $reason, $lines, $amount, $path, $data) {
                // ล็อกแถวออเดอร์ → กันยื่นซ้อนสองคำขอพร้อมกัน
                $order->newQuery()->whereKey($order->getKey())->lockForUpdate()->first();

                if (OrderRefundRequest::where('channel', $channel)->where('order_id', $order->getKey())->open()->exists()) {
                    throw RefundException::make('REQUEST_EXISTS', 'คำสั่งซื้อนี้มีคำขอคืนเงินที่รอตรวจอยู่แล้ว', 409);
                }

                return OrderRefundRequest::create([
                    'channel' => $channel,
                    'order_id' => (int) $order->getKey(),
                    'order_number' => (string) $order->order_number,
                    'buyer_id' => (int) $buyer->id,
                    'seller_user_id' => $this->sellerUserIdOf($order),
                    'requested_role' => 'buyer',
                    'requested_by' => (int) $buyer->id,
                    'status' => OrderRefundRequest::STATUS_PENDING,
                    'reason' => mb_substr($reason, 0, 1000),
                    'photo_path' => $path,
                    'requested_lines' => $lines !== [] ? $this->linesToList($lines) : null,
                    'requested_amount' => $amount > 0 ? $amount : null,
                    'refund_delivery' => filter_var($data['refund_delivery'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ]);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk(self::PHOTO_DISK)->delete($path);
            }

            throw $e;
        }

        $this->notifier->requestCreated($request);

        return $request;
    }

    /**
     * ร้านขอคืนเงินหลังปล่อยเงินแล้ว (นอกหน้าต่างเวลา) → คำขอรอแอดมินอนุมัติ
     *
     * @param  array{lines?: array, extra_amount?: mixed, reason?: string, all_remaining?: bool}  $input
     */
    public function createSellerEscalation(User $seller, string $channel, Model $order, array $input): OrderRefundRequest
    {
        $lines = ! empty($input['all_remaining'])
            ? ($channel === OrderRefund::CHANNEL_SHOP ? $this->shop->remainingLines($order, (int) $seller->id) : $this->fresh->remainingLines($order))
            : $this->normalizeLines($input['lines'] ?? []);
        $extra = $this->normalizeMoney($input['extra_amount'] ?? null, 'ยอดเงินชดเชยเพิ่ม');

        return DB::transaction(function () use ($seller, $channel, $order, $input, $lines, $extra) {
            $order->newQuery()->whereKey($order->getKey())->lockForUpdate()->first();

            $existing = OrderRefundRequest::where('channel', $channel)->where('order_id', $order->getKey())
                ->where('requested_role', 'seller')->where('requested_by', $seller->id)->open()->first();
            if ($existing) {
                return $existing;
            }

            $request = OrderRefundRequest::create([
                'channel' => $channel,
                'order_id' => (int) $order->getKey(),
                'order_number' => (string) $order->order_number,
                'buyer_id' => (int) $this->buyerIdOf($order),
                'seller_user_id' => (int) $seller->id,
                'requested_role' => 'seller',
                'requested_by' => (int) $seller->id,
                'status' => OrderRefundRequest::STATUS_ESCALATED,
                'reason' => $this->normalizeReason($input['reason'] ?? null, 'ร้านขอคืนเงินลูกค้า'),
                'requested_lines' => $lines !== [] ? $this->linesToList($lines) : null,
                'requested_amount' => $extra > 0 ? $extra : null,
                'escalated_at' => now(),
            ]);

            $this->notifier->requestDecided($request);

            return $request;
        });
    }

    /**
     * อนุมัติคำขอ → คืนเงินจริง (ร้านอนุมัติหลังปล่อยเงิน = ส่งต่อแอดมินแทน)
     *
     * @param  string  $role  seller | admin
     * @param  array{lines?: array, extra_amount?: mixed, refund_delivery?: bool, note?: string, all_remaining?: bool}  $override
     * @return array{request: OrderRefundRequest, refund: ?OrderRefund, escalated: bool}
     *
     * @throws RefundException
     */
    public function approve(OrderRefundRequest $request, User $actor, string $role, array $override = []): array
    {
        if (! in_array($role, ['seller', 'admin'], true)) {
            throw RefundException::make('FORBIDDEN', 'ผู้ซื้ออนุมัติคำขอคืนเงินเองไม่ได้', 403);
        }

        if ((int) $request->buyer_id === (int) $actor->id) {
            throw RefundException::make('SELF_APPROVAL', 'อนุมัติคำขอคืนเงินของตัวเองไม่ได้', 403);
        }

        $note = isset($override['note']) ? mb_substr(trim((string) $override['note']), 0, 1000) : null;

        $result = DB::transaction(function () use ($request, $actor, $role, $override, $note) {
            /** @var OrderRefundRequest $locked */
            $locked = OrderRefundRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            // อนุมัติไปแล้ว (กดซ้ำ / อีกคนกดพร้อมกัน) → คืนผลเดิม
            if ($locked->status === OrderRefundRequest::STATUS_APPROVED) {
                return ['request' => $locked, 'refund' => $locked->refund, 'escalated' => false, 'already' => true];
            }

            if (! $locked->isOpen()) {
                throw RefundException::make('REQUEST_CLOSED', 'คำขอนี้ถูกตัดสินไปแล้ว ('.$locked->status_label.')', 409);
            }

            $order = $this->resolveOrder($locked->channel, (int) $locked->order_id);

            if ($role === 'seller') {
                $this->assertSellerOfOrder($order, $actor);
                if ($locked->status !== OrderRefundRequest::STATUS_PENDING || $locked->requested_role !== 'buyer') {
                    throw RefundException::make('FORBIDDEN', 'คำขอนี้รอแอดมินอนุมัติ', 403);
                }
            }

            $input = [
                'reason' => 'คำขอคืนเงิน #'.$locked->id.': '.mb_substr($locked->reason, 0, 400),
                'idempotency_key' => 'request-'.$locked->id,
                'request_id' => (int) $locked->id,
            ];

            // ผู้อนุมัติแก้รายการ/ยอดได้ · ไม่แก้ = ตามคำขอ (ผู้ซื้อระบุยอดอย่างเดียว = คืนเป็นยอดเงิน · ร้านยื่น = ยอดชดเชยเพิ่มจากรายการ)
            $lines = $override['lines'] ?? $locked->requested_lines;
            if (array_key_exists('extra_amount', $override) && $override['extra_amount'] !== null && $override['extra_amount'] !== '') {
                $extra = $override['extra_amount'];
            } elseif ($locked->requested_amount !== null && ($locked->requested_role === 'seller' || empty($lines))) {
                $extra = (float) $locked->requested_amount;
            } else {
                $extra = null;
            }
            if (! empty($override['all_remaining']) || (empty($lines) && ($extra === null || (float) $extra <= 0))) {
                $input['all_remaining'] = true;
            } else {
                $input['lines'] = $lines ?? [];
                $input['extra_amount'] = $extra ?? 0;
            }
            $input['restock'] = ! empty($override['restock']);
            // ร้านเป็นคนยื่นเงินชดเชยเอง → ร้านออกเงิน (แอดมินแค่อนุมัติ) แก้ยอดเกินที่ร้านยื่นไม่ได้
            if ($role === 'admin' && $locked->requested_role === 'seller') {
                $input['extra_payer'] = OrderRefund::PAYER_SELLER;
                if (round((float) ($input['extra_amount'] ?? 0), 2) > round((float) $locked->requested_amount, 2)) {
                    throw RefundException::make('OVER_SELLER_REQUEST', 'เงินชดเชยต้องไม่เกินที่ร้านยื่นไว้ ฿'.number_format((float) $locked->requested_amount, 2).' (ร้านเป็นผู้ออกเงินส่วนนี้)', 422);
                }
            }
            if ($role === 'admin') {
                $input['refund_delivery'] = (bool) ($override['refund_delivery'] ?? $locked->refund_delivery);
            }

            try {
                $refund = $locked->channel === OrderRefund::CHANNEL_SHOP
                    ? $this->shop->refund($order, $input, $role, $actor)
                    : $this->fresh->refund($order, $input, $role, $actor);
            } catch (RefundException $e) {
                if ($role === 'seller' && $e->errorCode() === 'SELLER_NEEDS_APPROVAL') {
                    $locked->forceFill([
                        'status' => OrderRefundRequest::STATUS_ESCALATED,
                        'escalated_at' => now(),
                        'review_note' => $note,
                        'reviewed_by' => (int) $actor->id,
                        'reviewed_role' => 'seller',
                    ])->save();

                    return ['request' => $locked, 'refund' => null, 'escalated' => true, 'already' => false];
                }

                throw $e;
            }

            $locked->forceFill([
                'status' => OrderRefundRequest::STATUS_APPROVED,
                'reviewed_by' => (int) $actor->id,
                'reviewed_role' => $role,
                'reviewed_at' => now(),
                'review_note' => $note,
                'refund_id' => (int) $refund->id,
            ])->save();

            return ['request' => $locked, 'refund' => $refund, 'escalated' => false, 'already' => false];
        }, TransactionGuard::ATTEMPTS);

        if (! $result['already']) {
            $this->notifier->requestDecided($result['request']);
        }

        unset($result['already']);

        return $result;
    }

    /**
     * ไม่อนุมัติคำขอ
     *
     * @throws RefundException
     */
    public function reject(OrderRefundRequest $request, User $actor, string $role, string $note): OrderRefundRequest
    {
        if (! in_array($role, ['seller', 'admin'], true)) {
            throw RefundException::make('FORBIDDEN', 'ไม่มีสิทธิ์ตัดสินคำขอนี้', 403);
        }

        $note = trim($note);
        if (mb_strlen($note) < 3) {
            throw RefundException::make('NOTE_REQUIRED', 'กรุณาระบุเหตุผลที่ไม่อนุมัติ', 422);
        }

        $rejected = DB::transaction(function () use ($request, $actor, $role, $note) {
            $locked = OrderRefundRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw RefundException::make('REQUEST_CLOSED', 'คำขอนี้ถูกตัดสินไปแล้ว ('.$locked->status_label.')', 409);
            }

            if ($role === 'seller') {
                $this->assertSellerOfOrder($this->resolveOrder($locked->channel, (int) $locked->order_id), $actor);
                if ($locked->status !== OrderRefundRequest::STATUS_PENDING || $locked->requested_role !== 'buyer') {
                    throw RefundException::make('FORBIDDEN', 'คำขอนี้รอแอดมินตัดสิน', 403);
                }
            }

            $locked->forceFill([
                'status' => OrderRefundRequest::STATUS_REJECTED,
                'reviewed_by' => (int) $actor->id,
                'reviewed_role' => $role,
                'reviewed_at' => now(),
                'review_note' => mb_substr($note, 0, 1000),
            ])->save();

            return $locked;
        });

        $this->notifier->requestDecided($rejected);

        return $rejected;
    }

    /**
     * แอดมินบันทึกว่าโอนเงินคืนเอง (วิธีคืน manual — เช่น จ่ายด้วยเหรียญ) แล้ว
     *
     * @throws RefundException
     */
    public function markManualPayout(OrderRefund $refund, User $admin, string $reference): OrderRefund
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw RefundException::make('REFERENCE_REQUIRED', 'กรุณาระบุเลขอ้างอิงการโอนเงินคืน', 422);
        }

        return DB::transaction(function () use ($refund, $admin, $reference) {
            $locked = OrderRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($locked->payout_status === OrderRefund::PAYOUT_MANUAL_PAID) {
                return $locked;
            }

            if ($locked->payout_status !== OrderRefund::PAYOUT_PENDING_MANUAL) {
                throw RefundException::make('NOT_MANUAL', 'การคืนเงินนี้คืนเข้ากระเป๋าอัตโนมัติแล้ว ไม่ต้องโอนเอง', 409);
            }

            $locked->forceFill([
                'payout_status' => OrderRefund::PAYOUT_MANUAL_PAID,
                'payout_reference' => mb_substr($reference, 0, 255),
                'payout_marked_by' => (int) $admin->id,
                'payout_marked_at' => now(),
            ])->save();

            Log::info('Refund: manual payout marked', ['refund_id' => $locked->id, 'admin_id' => $admin->id]);

            return $locked;
        });
    }

    // ╔══════════════════════════════════════════╗
    // ║  Helpers                                 ║
    // ╚══════════════════════════════════════════╝

    /**
     * @throws RefundException ORDER_NOT_FOUND / INVALID_CHANNEL
     */
    public function resolveOrder(string $channel, int $orderId): Model
    {
        $order = match ($channel) {
            OrderRefund::CHANNEL_FRESH_MARKET => FreshMarketOrder::find($orderId),
            OrderRefund::CHANNEL_SHOP => Order::find($orderId),
            default => throw RefundException::make('INVALID_CHANNEL', 'ประเภทคำสั่งซื้อไม่ถูกต้อง', 422),
        };

        if (! $order) {
            throw RefundException::make('ORDER_NOT_FOUND', 'ไม่พบคำสั่งซื้อนี้', 404);
        }

        return $order;
    }

    public function buyerIdOf(Model $order): int
    {
        return (int) ($order instanceof FreshMarketOrder ? $order->buyer_id : $order->user_id);
    }

    /**
     * ผู้ขายที่ต้องตรวจคำขอ — ร้านค้าหลายร้านในออเดอร์เดียว = null (แอดมินตัดสิน)
     */
    public function sellerUserIdOf(Model $order): ?int
    {
        if ($order instanceof FreshMarketOrder) {
            return $order->seller?->user_id ? (int) $order->seller->user_id : null;
        }

        $sellers = OrderItem::where('order_id', $order->getKey())->distinct()->pluck('seller_id')->filter()->values();

        return $sellers->count() === 1 ? (int) $sellers->first() : null;
    }

    /**
     * @throws RefundException FORBIDDEN
     */
    public function assertSellerOfOrder(Model $order, User $actor): void
    {
        $ok = $order instanceof FreshMarketOrder
            ? (int) ($order->seller?->user_id ?? 0) === (int) $actor->id
            : OrderItem::where('order_id', $order->getKey())->where('seller_id', $actor->id)->exists();

        if (! $ok) {
            throw RefundException::make('FORBIDDEN', 'คุณไม่ใช่ผู้ขายของคำสั่งซื้อนี้', 403);
        }
    }

    /**
     * @throws RefundException
     */
    protected function assertOrderRefundable(Model $order): void
    {
        if ($order instanceof FreshMarketOrder) {
            $this->fresh->phaseOf($order);

            return;
        }

        $this->shop->assertRefundable($order);
    }

    protected function deliveredAtOf(Model $order): ?\Carbon\CarbonInterface
    {
        if ($order instanceof FreshMarketOrder) {
            return $order->completed_at ?? $order->delivered_at;
        }

        return $order->delivered_at;
    }

    /**
     * @param  array<int, int>  $lines
     *
     * @throws RefundException ITEM_NOT_FOUND
     */
    protected function assertLinesBelong(Model $order, array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $ids = $order instanceof FreshMarketOrder
            ? FreshMarketOrderItem::where('order_id', $order->getKey())->pluck('id')
            : OrderItem::where('order_id', $order->getKey())->pluck('id');

        foreach (array_keys($lines) as $itemId) {
            if (! $ids->contains($itemId)) {
                throw RefundException::make('ITEM_NOT_FOUND', 'ไม่พบรายการสินค้านี้ในคำสั่งซื้อ', 422);
            }
        }
    }

    /**
     * @param  array<int, int>  $lines
     * @return array<int, array{item_id: int, quantity: int}>
     */
    protected function linesToList(array $lines): array
    {
        $out = [];
        foreach ($lines as $itemId => $qty) {
            $out[] = ['item_id' => (int) $itemId, 'quantity' => (int) $qty];
        }

        return $out;
    }

    protected function storePhoto(UploadedFile $photo): string
    {
        $ext = strtolower($photo->getClientOriginalExtension() ?: $photo->extension() ?: 'jpg');
        $ext = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? $ext : 'jpg';

        return $photo->storeAs(self::PHOTO_DIR.'/'.now()->format('Y/m'), Str::uuid()->toString().'.'.$ext, self::PHOTO_DISK);
    }
}
