<?php

namespace App\Services\Shop;

use App\Exceptions\ShopException;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\ShopOrderCase;
use App\Models\StoreRating;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\RiderNotificationService;
use App\Services\VoiceAlerts\OrderVoiceAlertService;
use App\Services\VoiceAlerts\ShopOpenState;
use App\Support\Shop\ShopDeclineReasons;
use App\Support\TransactionGuard;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * เรื่องที่ร้านปฏิเสธ/ยกเลิก/ไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว (2026-12-23)
 *
 * ลำดับงาน:
 *  1) ร้านปฏิเสธ (ทุกช่องทาง) → เปิดเรื่องในธุรกรรมเดียวกับการยกเลิก+คืนเงิน พร้อมเหตุผล → เข้าคิวแอดมินทันที
 *  2) ร้านปล่อยไว้ไม่กดรับ → เปิดเรื่อง "รอร้านชี้แจง" แจ้งร้านครั้งเดียว
 *     → เข้าคิวแอดมินเมื่อร้านเขียนเหตุผล หรือครบ 24 ชม. โดยไม่ชี้แจง
 *  3) แอดมินตัดสิน: เหตุผลสมควร / ตักเตือน / ลดดาวร้าน (นับเป็นรีวิว N ดาวเพิ่ม 1 รายการ) — ยกเลิกผลได้
 *
 * การยกเลิกโดยผู้ซื้อ/แอดมินไม่เปิดเรื่อง · ออเดอร์ที่ยังไม่จ่ายเงินไม่เปิดเรื่อง
 */
class ShopOrderCaseService
{
    public const CHANNELS = ['web', 'app', 'line', 'admin', 'system'];

    public const DEFAULT_NOT_ACCEPTED_MINUTES = 60;

    /** ร้านมีเวลาชี้แจงกี่ชั่วโมงก่อนเรื่องเข้าคิวแอดมินเอง */
    public const REASON_HOURS = 24;

    /** นับประวัติของร้านย้อนหลังกี่วัน */
    public const HISTORY_DAYS = 90;

    /** ตรวจออเดอร์ค้างได้สูงสุดกี่รายการต่อรอบ */
    private const SCAN_PAIRS = 2000;

    /** สถานะสินค้าที่แปลว่าร้านเจ้าของรับออเดอร์ไปแล้ว */
    private const ACCEPTED_ITEM_STATUSES = ['processing', 'shipped', 'delivered', 'completed'];

    /** ผลตัดสินของแอดมิน => สถานะเรื่อง */
    public const DECISIONS = [
        'accept' => ShopOrderCase::STATUS_ACCEPTED_REASON,
        'warn' => ShopOrderCase::STATUS_WARNED,
        'penalize' => ShopOrderCase::STATUS_PENALIZED,
    ];

    public function __construct(private readonly RiderNotificationService $notifications) {}

    // =====================================================
    // 1) ร้านปฏิเสธ/ยกเลิก — เรียกในธุรกรรมที่ล็อกออเดอร์แล้ว
    // =====================================================

    /**
     * ร้าน e-commerce ยกเลิกออเดอร์ที่จ่ายเงินแล้ว
     *
     * @param  bool  $accepted  ร้านกดรับไปแล้วหรือยัง ณ ตอนยกเลิก
     * @param  array{code: ?string, text: ?string}  $reason  ผลของ ShopDeclineReasons::resolve()
     */
    public function recordOrderDecline(Order $order, int $sellerId, bool $accepted, array $reason, string $channel): ?ShopOrderCase
    {
        return $this->recordDecline($this->orderIdentity($order, $sellerId), $accepted, $reason, $channel, fn () => $this->orderSnapshot($order, $sellerId));
    }

    /**
     * ร้านตลาดไทยพร้อมยกเลิกออเดอร์ที่จ่ายเงินแล้ว
     *
     * @param  bool  $accepted  ร้านกดรับไปแล้วหรือยัง ณ ตอนยกเลิก
     * @param  array{code: ?string, text: ?string}  $reason  ผลของ ShopDeclineReasons::resolve()
     */
    public function recordFreshDecline(FreshMarketOrder $order, bool $accepted, array $reason, string $channel): ?ShopOrderCase
    {
        return $this->recordDecline($this->freshIdentity($order), $accepted, $reason, $channel, fn () => $this->freshSnapshot($order));
    }

    /**
     * ออเดอร์ตลาดไทยพร้อมถูกระบบยกเลิกเพราะร้านไม่กดรับ (เรียกในธุรกรรมที่ยกเลิก) → ให้ร้านชี้แจง
     */
    public function openFreshNotAccepted(FreshMarketOrder $order): ?ShopOrderCase
    {
        $case = $this->guarded(function () use ($order) {
            $identity = $this->freshIdentity($order) + ['kind' => ShopOrderCase::KIND_NOT_ACCEPTED];

            return ShopOrderCase::query()->where($identity)->exists()
                ? null
                : $this->insert($identity, $this->freshSnapshot($order) + ['channel' => 'system', 'status' => ShopOrderCase::STATUS_WAITING_REASON]);
        }, ['order' => $order->order_number, 'kind' => ShopOrderCase::KIND_NOT_ACCEPTED]);

        if ($case) {
            $this->askForReason([$case]);
        }

        return $case;
    }

    // =====================================================
    // 2) ร้าน e-commerce ไม่กดรับออเดอร์ (คำสั่ง shop-cases:sweep ทุก 5 นาที)
    // =====================================================

    /**
     * ออเดอร์ที่จ่ายเงินแล้วแต่สินค้าของร้านยัง "รอรับ" เกินเวลา → เปิดเรื่อง (ไม่ยกเลิกออเดอร์)
     *
     * แยกตามร้านในออเดอร์ · นับเฉพาะเวลาที่ร้านเปิด (OrderVoiceAlertService::shopWaitingMinutes)
     *
     * ไม่เปิดเรื่องให้: ออเดอร์ก่อนวันเริ่มระบบ · สินค้าของแพลตฟอร์มเอง (Official Shop ไม่มีร้านให้ตัดสิน)
     * · ออเดอร์ที่แอดมินเปลี่ยนเป็น "กำลังเตรียม" เอง (ดู awaitsShop)
     *
     * ออเดอร์ที่เพิ่งจ่ายก็ตรวจด้วย: ต้องเห็นร้านพักตั้งแต่ก่อนครบเวลา ไม่งั้นเวลาที่พักถูกนับเป็นความผิดร้าน
     * เมื่อปิดการเตือนซ้ำ (ปกติคำสั่งเตือนซ้ำทุกนาทีเป็นคนจดให้)
     *
     * @return int จำนวนเรื่องที่เปิด
     */
    public function openNotAccepted(int $limit = 200): int
    {
        $startedAt = $this->startedAt();
        if ($startedAt === null) {
            return 0;
        }

        $minutes = $this->notAcceptedMinutes();
        $officialSellerId = $this->officialSellerId();
        $pairs = Order::query()
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->where(fn ($status) => $status->whereIn('orders.status', ['pending', 'paid'])
                ->orWhere(fn ($taken) => $taken->where('orders.status', 'processing')
                    ->whereExists(fn ($query) => $query->selectRaw('1')
                        ->from('order_items as other_items')
                        ->whereColumn('other_items.order_id', 'orders.id')
                        ->whereColumn('other_items.seller_id', '!=', 'order_items.seller_id')
                        ->whereIn('other_items.status', self::ACCEPTED_ITEM_STATUSES))))
            ->where('orders.payment_status', 'paid')
            ->where('orders.created_at', '>=', $startedAt)
            ->where('order_items.status', 'pending')
            ->whereNotNull('order_items.seller_id')
            ->when($officialSellerId !== null, fn ($query) => $query->where('order_items.seller_id', '!=', $officialSellerId))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('shop_order_cases')
                ->where('shop_order_cases.source_type', ShopOrderCase::SOURCE_ORDER)
                ->whereColumn('shop_order_cases.source_id', 'orders.id')
                ->whereColumn('shop_order_cases.seller_user_id', 'order_items.seller_id')
                ->where('shop_order_cases.kind', ShopOrderCase::KIND_NOT_ACCEPTED))
            ->select(['orders.id as order_id', 'order_items.seller_id'])
            ->distinct()
            ->orderBy('orders.id')
            ->limit(self::SCAN_PAIRS)
            ->toBase()
            ->get();

        $opened = [];
        $closedShops = [];

        foreach ($pairs->chunk(200) as $chunk) {
            $orders = Order::query()->whereIn('id', $chunk->pluck('order_id')->unique()->all())->get()->keyBy('id');

            foreach ($chunk as $pair) {
                if (count($opened) >= $limit) {
                    break 2;
                }

                $order = $orders->get($pair->order_id);
                $sellerId = (int) $pair->seller_id;
                $shopKey = ($order?->store_id ?? 0).':'.$sellerId;
                if (! $order || $order->isCod() || isset($closedShops[$shopKey])) {
                    continue;
                }

                try {
                    $waited = app(OrderVoiceAlertService::class)->shopWaitingMinutes($order, $sellerId);
                    if ($waited === null) {
                        $closedShops[$shopKey] = true;

                        continue;
                    }

                    if ($waited >= $minutes && ($case = $this->openOrderNotAccepted((int) $order->id, $sellerId))) {
                        $opened[] = $case;
                    }
                } catch (\Throwable $e) {
                    Log::warning('ShopOrderCase: ตรวจออเดอร์ที่ร้านไม่กดรับไม่สำเร็จ', [
                        'order_id' => $pair->order_id,
                        'seller_id' => $sellerId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $this->askForReason($opened);

        return count($opened);
    }

    /** ตรวจซ้ำบนออเดอร์ที่ล็อกแล้ว (ร้านเพิ่งกดรับ/ออเดอร์เพิ่งถูกยกเลิก = ไม่เปิดเรื่อง) */
    private function openOrderNotAccepted(int $orderId, int $sellerId): ?ShopOrderCase
    {
        return DB::transaction(function () use ($orderId, $sellerId) {
            $order = Order::whereKey($orderId)->lockForUpdate()->first();
            if ($order === null || ! $this->awaitsShop($order, $sellerId)) {
                return null;
            }

            $identity = $this->orderIdentity($order, $sellerId) + ['kind' => ShopOrderCase::KIND_NOT_ACCEPTED];
            if (ShopOrderCase::query()->where($identity)->exists()) {
                return null;
            }

            return $this->insert($identity, $this->orderSnapshot($order, $sellerId)
                + ['channel' => 'system', 'status' => ShopOrderCase::STATUS_WAITING_REASON]);
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * ออเดอร์นี้ยังรอร้านนี้กดรับอยู่จริงไหม (เงื่อนไขเดียวกับ query ใน openNotAccepted)
     *
     * สถานะ "กำลังเตรียม" ทั้งที่สินค้าของร้านยังรอรับ เกิดได้ 2 ทาง:
     *  - ออเดอร์หลายร้าน อีกร้านกดรับไปแล้ว → ร้านนี้ยังต้องรับ
     *  - แอดมินเปลี่ยนสถานะออเดอร์เอง (สินค้าไม่ขยับตาม ระบบหยุดเตือนร้านแล้ว) → ไม่ใช่ความผิดร้าน
     */
    private function awaitsShop(Order $order, int $sellerId): bool
    {
        if (! $order->isPaid() || ! in_array($order->status, ['pending', 'paid', 'processing'], true)) {
            return false;
        }

        $items = OrderItem::where('order_id', $order->id)->get(['id', 'seller_id', 'status']);

        return $items->contains(fn (OrderItem $item) => (int) $item->seller_id === $sellerId && $item->status === 'pending')
            && ($order->status !== 'processing' || $items->contains(fn (OrderItem $item) => $item->seller_id !== null
                && (int) $item->seller_id !== $sellerId
                && in_array($item->status, self::ACCEPTED_ITEM_STATUSES, true)));
    }

    /**
     * บัญชีผู้ขายของแพลตฟอร์มเอง (null = ยังไม่มี)
     *
     * ไม่ใช้ Product::getOfficialSellerId() — ตัวนั้นสร้างบัญชีให้เมื่อยังไม่มี คำสั่งตั้งเวลาต้องไม่สร้างผู้ใช้
     */
    private function officialSellerId(): ?int
    {
        $id = User::withTrashed()->where('email', config('shop.official_shop.seller_email', 'official-shop@thaiprompt.com'))->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * ร้านกดรับ/เริ่มทำออเดอร์ที่เคยปล่อยไว้ → จดว่ารับช้าไปกี่นาทีนับจากลูกค้าจ่าย (เรื่องยังอยู่ให้แอดมินดู)
     */
    public function markAccepted(Order $order, int $sellerId): void
    {
        try {
            if (OrderItem::where('order_id', $order->id)->where('seller_id', $sellerId)->where('status', 'pending')->exists()) {
                return;
            }

            ShopOrderCase::query()
                ->where($this->orderIdentity($order, $sellerId))
                ->where('kind', ShopOrderCase::KIND_NOT_ACCEPTED)
                ->whereNull('accepted_after_minutes')
                ->update(['accepted_after_minutes' => $this->minutesSince($order->paid_at ?? $order->created_at)]);
        } catch (\Throwable $e) {
            TransactionGuard::rethrowIfAborted($e);
            Log::warning('ShopOrderCase: จดเวลาที่ร้านรับออเดอร์ไม่สำเร็จ', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ร้านไม่ชี้แจงครบ 24 ชม. → ส่งเข้าคิวแอดมิน ("ร้านไม่ชี้แจง")
     */
    public function escalateOverdue(int $limit = 500): int
    {
        $ids = ShopOrderCase::query()
            ->where('status', ShopOrderCase::STATUS_WAITING_REASON)
            ->where('created_at', '<=', now()->subHours(self::REASON_HOURS))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        return $ids->isEmpty() ? 0 : ShopOrderCase::query()
            ->whereIn('id', $ids)
            ->where('status', ShopOrderCase::STATUS_WAITING_REASON)
            ->update(['status' => ShopOrderCase::STATUS_OPEN, 'opened_at' => now(), 'updated_at' => now()]);
    }

    /**
     * แจ้งแอดมินว่ามีเรื่องใหม่ให้พิจารณา — รวมเป็นข้อความเดียวต่อรอบ ไม่แจ้งทีละเรื่อง
     *
     * @return int จำนวนเรื่องที่อยู่ในข้อความรอบนี้
     */
    public function notifyAdminsOfNew(int $limit = 500): int
    {
        $ids = ShopOrderCase::query()->awaitingDecision()->whereNull('admin_notified_at')->orderBy('id')->limit($limit)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }

        $claimed = ShopOrderCase::query()->whereIn('id', $ids)->whereNull('admin_notified_at')->update(['admin_notified_at' => now()]);
        if ($claimed === 0) {
            return 0;
        }

        $first = $ids->count() === 1 ? ShopOrderCase::with(['vendorStore', 'freshMarketSeller', 'sellerUser'])->find($ids->first()) : null;
        $message = $first
            ? "{$first->shopName()} · {$first->kindLabel()} #{$first->order_no} · เหตุผล: {$first->reasonLabel()}"
            : "มี {$claimed} เรื่องที่ร้านปฏิเสธหรือไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว รอแอดมินพิจารณา";

        $this->notifications->notifyAdmins(
            'ร้านปฏิเสธ/ไม่รับออเดอร์',
            $message,
            ['event' => 'admin_review', 'role' => 'admin', 'count' => $claimed] + ($first ? ['case_id' => (int) $first->id] : []),
            $first ? route('admin.shop-order-cases.show', $first->id) : route('admin.shop-order-cases.index'),
            'shop_order_case'
        );

        return $claimed;
    }

    // =====================================================
    // ร้านชี้แจง
    // =====================================================

    /**
     * ร้านเขียนเหตุผลของเรื่อง "ไม่กดรับออเดอร์" (เขียนได้ครั้งเดียว ก่อนแอดมินตัดสิน)
     *
     * @throws ShopException CASE_NOT_FOUND | CASE_CLOSED | REASON_ALREADY_GIVEN | VALIDATION_ERROR
     */
    public function giveReason(int $caseId, User $seller, ?string $code, ?string $text): ShopOrderCase
    {
        $reason = ShopDeclineReasons::resolve($code, $text);

        return DB::transaction(function () use ($caseId, $seller, $reason) {
            // เรื่องของร้านอื่น = ไม่พบ (ไม่บอกว่ามีอยู่)
            $case = ShopOrderCase::query()->ownedBy((int) $seller->id)->whereKey($caseId)->lockForUpdate()->first();
            if (! $case) {
                throw ShopException::make('CASE_NOT_FOUND', 'ไม่พบเรื่องนี้', 404);
            }

            if ($case->reason_code !== null) {
                throw ShopException::make('REASON_ALREADY_GIVEN', 'ส่งเหตุผลไปแล้ว แก้ไขไม่ได้', 409);
            }

            if (! $case->canGiveReason()) {
                throw ShopException::make('CASE_CLOSED', 'แอดมินพิจารณาเรื่องนี้แล้ว ส่งเหตุผลเพิ่มไม่ได้', 409);
            }

            if ($reason['error'] !== null) {
                throw ShopException::make('VALIDATION_ERROR', $reason['error'], 422);
            }

            $case->forceFill([
                'reason_code' => $reason['code'],
                'reason_text' => $reason['text'],
                'reason_given_at' => now(),
                'status' => ShopOrderCase::STATUS_OPEN,
                'opened_at' => $case->opened_at ?? now(),
            ])->save();

            return $case;
        }, TransactionGuard::ATTEMPTS);
    }

    // =====================================================
    // 3) แอดมินตัดสิน
    // =====================================================

    /**
     * ตัดสินเรื่อง (กดซ้ำผลเดิม = สำเร็จ ไม่ทำซ้ำ)
     *
     * @param  string  $decision  accept | warn | penalize
     * @param  int|null  $stars  penalize: นับเป็นรีวิวกี่ดาว (1–4 · 1 = แรงที่สุด)
     * @return array{case: ShopOrderCase, already: bool}
     *
     * @throws ShopException
     */
    public function decide(int $caseId, User $admin, string $decision, ?int $stars = null, ?string $note = null): array
    {
        $status = self::DECISIONS[$decision] ?? throw ShopException::make('VALIDATION_ERROR', 'กรุณาเลือกผลพิจารณา', 422);
        $note = $this->cleanNote($note);

        if ($decision !== 'accept' && $note === null) {
            throw ShopException::make('VALIDATION_ERROR', 'กรุณาเขียนหมายเหตุถึงร้าน', 422);
        }
        if ($decision === 'penalize' && ($stars === null || $stars < 1 || $stars > 4)) {
            throw ShopException::make('VALIDATION_ERROR', 'กรุณาเลือกจำนวนดาว 1 ถึง 4', 422);
        }
        $stars = $decision === 'penalize' ? $stars : null;

        $result = $this->withLockedCase($caseId, function (ShopOrderCase $case, FreshMarketSeller|VendorStore|null $shop) use ($admin, $status, $stars, $note) {
            if ($case->status === $status && $case->penalty_stars === $stars) {
                return ['case' => $case, 'already' => true];
            }
            if ($case->isDecided()) {
                throw ShopException::make('ALREADY_DECIDED', 'เรื่องนี้พิจารณาไปแล้ว ('.$case->statusLabel().') ถ้าต้องการเปลี่ยนให้ยกเลิกผลพิจารณาก่อน', 409);
            }
            if (! $case->canBeDecided()) {
                throw ShopException::make('WAITING_REASON', 'ร้านยังอยู่ในเวลาชี้แจง (ครบ '.self::REASON_HOURS.' ชั่วโมงแล้วจึงพิจารณาได้)', 409);
            }

            if ($status === ShopOrderCase::STATUS_PENALIZED) {
                if ($this->orderAlreadyPenalized($case)) {
                    throw ShopException::make('ALREADY_PENALIZED', 'ออเดอร์นี้ลดดาวร้านไปแล้วในอีกเรื่องหนึ่ง ลดซ้ำไม่ได้ เลือกเหตุผลสมควรหรือตักเตือนแทน', 409);
                }
                $this->assertPenaltyLowersRating($shop, (int) $stars);
            }

            $this->applyDecision($case, $admin, $status, $stars, $note);
            if ($status === ShopOrderCase::STATUS_PENALIZED) {
                $this->recomputeRating($shop);
            }

            return ['case' => $case, 'already' => false];
        });

        if (! $result['already']) {
            $this->audit($result['case'], $admin, 'shop_order_case_'.$decision);
            $this->tellSellerDecision($result['case']);
        }

        return $result;
    }

    /**
     * ยกเลิกผลพิจารณา → คืนดาวที่ลดไป (คำนวณค่าเฉลี่ยใหม่จากข้อมูลจริง จึงกลับมาเท่าเดิมพอดี)
     *
     * @return array{case: ShopOrderCase, already: bool}
     *
     * @throws ShopException
     */
    public function void(int $caseId, User $admin, ?string $note = null): array
    {
        $note = $this->cleanNote($note);

        $result = $this->withLockedCase($caseId, function (ShopOrderCase $case, FreshMarketSeller|VendorStore|null $shop) use ($admin, $note) {
            if ($case->status === ShopOrderCase::STATUS_VOIDED) {
                return ['case' => $case, 'already' => true, 'restored' => false];
            }
            if (! $case->isDecided()) {
                throw ShopException::make('NOT_DECIDED', 'เรื่องนี้ยังไม่มีผลพิจารณาให้ยกเลิก', 409);
            }

            $penalized = $case->status === ShopOrderCase::STATUS_PENALIZED;
            $this->applyDecision($case, $admin, ShopOrderCase::STATUS_VOIDED, null, $note);
            if ($penalized && $shop) {
                $this->recomputeRating($shop);
            }

            return ['case' => $case, 'already' => false, 'restored' => $penalized];
        });

        if (! $result['already']) {
            $this->audit($result['case'], $admin, 'shop_order_case_void');
            $this->tellSellerVoided($result['case'], $result['restored']);
        }

        return ['case' => $result['case'], 'already' => $result['already']];
    }

    /**
     * รายการเรื่องของแอดมิน (หน้าเว็บกับแอปแอดมินใช้ตัวเดียวกัน)
     *
     * @param  array{status?: ?string, kind?: ?string, shop_type?: ?string, search?: ?string}  $filters
     * @return Builder<ShopOrderCase>
     */
    public function adminQuery(array $filters): Builder
    {
        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        return ShopOrderCase::query()
            ->with(['vendorStore:id,store_name', 'freshMarketSeller:id,shop_name', 'sellerUser:id,name', 'buyer:id,name,member_number', 'admin:id,name'])
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($filters['kind'] ?? null, fn (Builder $query, string $kind) => $query->where('kind', $kind))
            ->when($filters['shop_type'] ?? null, fn (Builder $query, string $type) => $query->where('source_type', $type))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%'.addcslashes(ltrim($search, '#'), '%_\\').'%';

                $query->where(fn (Builder $any) => $any
                    ->where('order_no', 'like', $like)
                    ->orWhereHas('vendorStore', fn ($shop) => $shop->where('store_name', 'like', $like))
                    ->orWhereHas('freshMarketSeller', fn ($shop) => $shop->where('shop_name', 'like', $like))
                    ->orWhereHas('sellerUser', fn ($owner) => $owner->where('name', 'like', $like))
                    ->orWhereHas('buyer', fn ($buyer) => $buyer->where('name', 'like', $like)));
            })
            // คิวรอพิจารณา = รอนานสุดมาก่อน · อื่นๆ = ล่าสุดก่อน
            ->when(
                $status === ShopOrderCase::STATUS_OPEN,
                fn (Builder $query) => $query->orderBy('opened_at')->orderBy('id'),
                fn (Builder $query) => $query->orderByDesc('id')
            );
    }

    /**
     * คะแนนร้านตอนนี้ + คะแนนที่จะเป็นถ้าลดแต่ละระดับ (ให้แอดมินเห็นผลก่อนกด)
     *
     * @return array{average: float, count: int, after: array<int, float>}|null null = ร้านถูกลบไปแล้ว/ไม่มีหน้าร้าน
     *                                                                          · after ว่าง = ออเดอร์นี้ลดดาวไปแล้ว ลดซ้ำไม่ได้
     */
    public function ratingPreview(ShopOrderCase $case): ?array
    {
        $shop = $case->isFreshMarket() ? $case->freshMarketSeller : $case->vendorStore;
        if (! $shop) {
            return null;
        }

        $totals = $this->totalsOf($shop);
        $after = [];
        foreach ($this->orderAlreadyPenalized($case) ? [] : [1, 2, 3, 4] as $stars) {
            if ($this->penaltyLowers($totals, $stars)) {
                $after[$stars] = ShopOrderCase::averageOf($totals['sum'] + $stars, $totals['count'] + 1);
            }
        }

        return [
            'average' => ShopOrderCase::averageOf($totals['sum'], $totals['count']),
            'count' => $totals['count'],
            'after' => $after,
        ];
    }

    /**
     * ร้านเดียวกันมีเรื่องแบบนี้กี่ครั้งใน 90 วัน (คีย์ = seller_user_id:source_type)
     *
     * @param  iterable<ShopOrderCase>  $cases
     * @return array<string, int>
     */
    public function recentCounts(iterable $cases): array
    {
        $sellerIds = collect($cases)->pluck('seller_user_id')->filter()->unique()->values()->all();
        if ($sellerIds === []) {
            return [];
        }

        return ShopOrderCase::query()
            ->whereIn('seller_user_id', $sellerIds)
            ->where('created_at', '>=', now()->subDays(self::HISTORY_DAYS))
            ->groupBy('seller_user_id', 'source_type')
            ->selectRaw('seller_user_id, source_type, COUNT(*) as total')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($row) => [$row->seller_user_id.':'.$row->source_type => (int) $row->total])
            ->all();
    }

    /**
     * เรื่องของออเดอร์ใบนี้ที่ร้านคนนี้เป็นเจ้าของ (ลิงก์จากหน้าออเดอร์)
     *
     * @return Collection<int, ShopOrderCase>
     */
    public function casesForOrder(string $sourceType, int $orderId, ?int $sellerUserId = null): Collection
    {
        return ShopOrderCase::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $orderId)
            ->when($sellerUserId !== null, fn ($query) => $query->ownedBy((int) $sellerUserId))
            ->orderBy('id')
            ->get();
    }

    /**
     * รายการเรื่องของร้าน (เว็บทั้งสองธีมและแอปใช้ตัวเดียวกัน) — เรื่องที่ยังไม่เขียนเหตุผลขึ้นก่อน
     *
     * @param  string|null  $filter  needs_reason | reviewing | decided (อื่นๆ = ทั้งหมด)
     * @return Builder<ShopOrderCase>
     */
    public function sellerQuery(int $sellerUserId, ?string $filter = null): Builder
    {
        return ShopOrderCase::query()
            ->ownedBy($sellerUserId)
            ->with(['vendorStore:id,store_name', 'freshMarketSeller:id,shop_name', 'sellerUser:id,name'])
            ->when($filter === 'needs_reason', fn (Builder $query) => $query->needsReason())
            ->when($filter === 'reviewing', fn (Builder $query) => $query->awaitingDecision()->whereNotNull('reason_code'))
            ->when($filter === 'decided', fn (Builder $query) => $query->whereNotNull('resolved_at'))
            ->orderByRaw('CASE WHEN reason_code IS NULL AND status IN (?, ?) THEN 0 ELSE 1 END', [ShopOrderCase::STATUS_WAITING_REASON, ShopOrderCase::STATUS_OPEN])
            ->orderByDesc('id');
    }

    /** กี่เรื่องที่ร้านยังต้องเขียนเหตุผล */
    public function needsReasonCount(int $sellerUserId): int
    {
        return ShopOrderCase::query()->ownedBy($sellerUserId)->needsReason()->count();
    }

    /** ลิงก์หน้าเว็บของร้านตามชนิดร้าน */
    public function sellerUrl(ShopOrderCase $case): string
    {
        return route($case->isFreshMarket() ? 'taladsod.seller.order-cases' : 'seller.order-cases.index').'#case-'.$case->id;
    }

    // =====================================================
    // การตั้งค่า
    // =====================================================

    public function notAcceptedMinutes(): int
    {
        return max(5, (int) Setting::get('shop_cases.not_accepted_minutes', self::DEFAULT_NOT_ACCEPTED_MINUTES));
    }

    /** เวลาเริ่มใช้ระบบ (null = ยังไม่เริ่ม ตัวตรวจไม่ทำงาน) */
    private function startedAt(): ?CarbonInterface
    {
        $value = (string) Setting::get('shop_cases.started_at', '');

        try {
            return $value !== '' ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * @param  array<string, mixed>  $identity
     * @param  array{code: ?string, text: ?string}  $reason
     * @param  callable(): array<string, mixed>  $snapshot
     */
    private function recordDecline(array $identity, bool $accepted, array $reason, string $channel, callable $snapshot): ?ShopOrderCase
    {
        $kind = $accepted ? ShopOrderCase::KIND_CANCELLED_AFTER_ACCEPT : ShopOrderCase::KIND_DECLINED;

        return $this->guarded(function () use ($identity, $kind, $reason, $channel, $snapshot) {
            $existing = ShopOrderCase::query()->where($identity + ['kind' => $kind])->first();
            if ($existing) {
                return $existing;
            }

            $values = [
                'reason_code' => $reason['code'],
                'reason_text' => $reason['text'],
                'reason_given_at' => now(),
                'channel' => in_array($channel, self::CHANNELS, true) ? $channel : 'system',
                'status' => ShopOrderCase::STATUS_OPEN,
                'opened_at' => now(),
            ] + $snapshot();

            // ร้านปล่อยไว้จนมีเรื่อง "ไม่กดรับ" แล้วค่อยปฏิเสธ (หลังเขียนเหตุผล หรือหลังครบ 24 ชม. ก็ใช่) → เป็นเรื่องเดียวกัน
            // แอดมินยังไม่ตัดสิน = ใช้แถวเดิม ไม่เปิดเรื่องที่สอง · ตัดสินไปแล้ว = เปิดเรื่องใหม่ให้แอดมินเห็นการปฏิเสธ
            // แต่ลดดาวซ้ำไม่ได้ (orderAlreadyPenalized)
            $undecided = ShopOrderCase::query()
                ->where($identity + ['kind' => ShopOrderCase::KIND_NOT_ACCEPTED])
                ->whereIn('status', [ShopOrderCase::STATUS_WAITING_REASON, ShopOrderCase::STATUS_OPEN])
                ->lockForUpdate()
                ->first();

            if ($undecided) {
                $undecided->forceFill([
                    'kind' => $kind,
                    'reason_text' => $this->withEarlierReason($undecided, $reason),
                    'opened_at' => $undecided->opened_at ?? now(),
                ] + $values)->save();

                return $undecided;
            }

            return $this->insert($identity + ['kind' => $kind], $values);
        }, ['order' => $identity['source_type'].'#'.$identity['source_id'], 'kind' => $kind]);
    }

    /**
     * ร้านเขียนเหตุผลที่ไม่กดรับไว้แล้ว แต่ปฏิเสธด้วยเหตุผลอื่น → เก็บคำชี้แจงเดิมต่อท้าย แอดมินต้องเห็นครบ
     *
     * @param  array{code: ?string, text: ?string}  $reason
     */
    private function withEarlierReason(ShopOrderCase $case, array $reason): ?string
    {
        $earlier = $case->reasonDisplay();
        if ($earlier === null || $earlier === ShopDeclineReasons::describe($reason['code'], $reason['text'])) {
            return $reason['text'];
        }

        $note = 'ชี้แจงก่อนยกเลิก: '.$earlier;

        return mb_substr($reason['text'] === null ? $note : $reason['text'].' · '.$note, 0, ShopDeclineReasons::MAX_TEXT);
    }

    /**
     * บันทึกเรื่องใน savepoint ของธุรกรรมยกเลิก: บันทึกไม่ได้ = ลูกค้ายังต้องได้เงินคืน (จด log ไว้ตามแก้)
     * ยกเว้นชนล็อก — ฐานข้อมูลย้อนทั้งก้อนไปแล้ว ต้องโยนให้เริ่มใหม่
     *
     * @param  callable(): ?ShopOrderCase  $work
     * @param  array<string, mixed>  $context
     */
    private function guarded(callable $work, array $context): ?ShopOrderCase
    {
        try {
            return DB::transaction(fn () => $work());
        } catch (\Throwable $e) {
            TransactionGuard::rethrowIfAborted($e);
            Log::critical('ShopOrderCase: เปิดเรื่องไม่สำเร็จ (ออเดอร์ถูกยกเลิก/คืนเงินตามปกติ)', $context + ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $values
     */
    private function insert(array $identity, array $values): ShopOrderCase
    {
        $case = new ShopOrderCase;
        $case->forceFill($identity + $values)->save();

        return $case;
    }

    /**
     * @return array{source_type: string, source_id: int, seller_user_id: int}
     */
    private function orderIdentity(Order $order, int $sellerId): array
    {
        return ['source_type' => ShopOrderCase::SOURCE_ORDER, 'source_id' => (int) $order->id, 'seller_user_id' => $sellerId];
    }

    /**
     * @return array{source_type: string, source_id: int, seller_user_id: int|null}
     */
    private function freshIdentity(FreshMarketOrder $order): array
    {
        $sellerUserId = (int) FreshMarketSeller::withTrashed()->whereKey($order->seller_id)->value('user_id');

        return ['source_type' => ShopOrderCase::SOURCE_FRESH, 'source_id' => (int) $order->id, 'seller_user_id' => $sellerUserId ?: null];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderSnapshot(Order $order, int $sellerId): array
    {
        // ออเดอร์หลายร้าน: ยอดของร้านนี้ร้านเดียว · ร้านเดียว = ยอดที่ลูกค้าจ่ายทั้งใบ
        $amount = $order->isMultiSeller()
            ? (float) OrderItem::where('order_id', $order->id)->where('seller_id', $sellerId)->sum('total')
            : (float) $order->total_amount;

        return [
            'order_no' => (string) ($order->order_number ?: $order->id),
            'vendor_store_id' => app(ShopOpenState::class)->storeOf($order, $sellerId)?->id,
            'buyer_id' => $order->user_id,
            'was_paid' => true,
            'amount' => round($amount, 2),
            'waited_minutes' => $this->minutesSince($order->paid_at ?? $order->created_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function freshSnapshot(FreshMarketOrder $order): array
    {
        return [
            'order_no' => (string) ($order->order_number ?: $order->id),
            'fresh_market_seller_id' => $order->seller_id,
            'buyer_id' => $order->buyer_id,
            'was_paid' => true,
            'amount' => round((float) $order->grand_total, 2),
            'waited_minutes' => $this->minutesSince($order->created_at),
        ];
    }

    private function minutesSince(?CarbonInterface $start): int
    {
        return $start ? max(0, (int) floor((now()->getTimestamp() - $start->getTimestamp()) / 60)) : 0;
    }

    /**
     * ล็อกร้านก่อนแล้วค่อยล็อกเรื่อง (ลำดับเดียวกับตอนคำนวณคะแนนร้านจากรีวิว — กันชนล็อก)
     *
     * @template T
     *
     * @param  callable(ShopOrderCase, FreshMarketSeller|VendorStore|null): T  $work
     * @return T
     */
    private function withLockedCase(int $caseId, callable $work)
    {
        $shopRef = ShopOrderCase::query()->whereKey($caseId)->first(['id', 'source_type', 'vendor_store_id', 'fresh_market_seller_id']);
        if (! $shopRef) {
            throw ShopException::make('CASE_NOT_FOUND', 'ไม่พบเรื่องนี้', 404);
        }

        return DB::transaction(function () use ($caseId, $shopRef, $work) {
            $shop = match (true) {
                $shopRef->isFreshMarket() && $shopRef->fresh_market_seller_id !== null => FreshMarketSeller::withTrashed()->whereKey($shopRef->fresh_market_seller_id)->lockForUpdate()->first(),
                ! $shopRef->isFreshMarket() && $shopRef->vendor_store_id !== null => VendorStore::withTrashed()->whereKey($shopRef->vendor_store_id)->lockForUpdate()->first(),
                default => null,
            };

            $case = ShopOrderCase::query()->whereKey($caseId)->lockForUpdate()->first();
            if (! $case) {
                throw ShopException::make('CASE_NOT_FOUND', 'ไม่พบเรื่องนี้', 404);
            }

            return $work($case, $shop);
        }, TransactionGuard::ATTEMPTS);
    }

    private function applyDecision(ShopOrderCase $case, User $admin, string $status, ?int $stars, ?string $note): void
    {
        $case->forceFill([
            'status' => $status,
            'penalty_stars' => $stars,
            'admin_id' => $admin->id,
            'admin_note' => $note,
            'resolved_at' => now(),
            'decisions' => [...($case->decisions ?? []), [
                'status' => $status,
                'stars' => $stars,
                'note' => $note,
                'admin_id' => (int) $admin->id,
                'admin_name' => (string) $admin->name,
                'at' => now()->toIso8601String(),
            ]],
        ])->save();
    }

    /**
     * ออเดอร์ใบเดียวลดดาวร้านเดียวกันได้ครั้งเดียว — มีเรื่องอื่นของออเดอร์นี้ที่ลดดาวอยู่แล้วหรือยัง
     *
     * ตอนตัดสินเรียกหลังล็อกร้านแล้ว แอดมินสองคนลดดาวสองเรื่องพร้อมกันจึงเห็นผลของกัน
     */
    private function orderAlreadyPenalized(ShopOrderCase $case): bool
    {
        return ShopOrderCase::query()
            ->where('source_type', $case->source_type)
            ->where('source_id', $case->source_id)
            ->where('seller_user_id', $case->seller_user_id)
            ->where('status', ShopOrderCase::STATUS_PENALIZED)
            ->whereKeyNot($case->id)
            ->exists();
    }

    /**
     * @throws ShopException
     */
    private function assertPenaltyLowersRating(FreshMarketSeller|VendorStore|null $shop, int $stars): void
    {
        if (! $shop) {
            throw ShopException::make('SHOP_NOT_FOUND', 'ไม่พบหน้าร้านของผู้ขายรายนี้ จึงลดดาวไม่ได้ เลือกตักเตือนแทนได้', 409);
        }

        $totals = $this->totalsOf($shop);
        if (! $this->penaltyLowers($totals, $stars)) {
            throw ShopException::make(
                'STARS_TOO_HIGH',
                'คะแนนร้านตอนนี้ '.number_format(ShopOrderCase::averageOf($totals['sum'], $totals['count']), 2).' ดาว เลือก '.$stars.' ดาวจะไม่ทำให้คะแนนลดลง กรุณาเลือกดาวที่น้อยกว่านี้',
                422
            );
        }
    }

    /**
     * ร้านที่คะแนนต่ำอยู่แล้ว: เลือกดาวสูงกว่าค่าเฉลี่ยจะกลายเป็นเพิ่มคะแนนให้ร้าน → ใช้ไม่ได้
     * (1 ดาว = แรงที่สุด ใช้ได้เสมอ · ร้านที่ยังไม่มีคะแนนใช้ได้ทุกระดับ)
     *
     * @param  array{sum: float, count: int}  $totals
     */
    private function penaltyLowers(array $totals, int $stars): bool
    {
        return $stars === 1 || $totals['count'] === 0 || $stars * $totals['count'] < $totals['sum'];
    }

    /**
     * @return array{sum: float, count: int}
     */
    private function totalsOf(FreshMarketSeller|VendorStore $shop): array
    {
        return $shop instanceof FreshMarketSeller ? $shop->ratingTotals() : StoreRating::storeTotals((int) $shop->id);
    }

    private function recomputeRating(FreshMarketSeller|VendorStore $shop): void
    {
        $shop instanceof FreshMarketSeller ? $shop->updateRating() : StoreRating::updateStoreAverages($shop);
    }

    private function cleanNote(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : mb_substr($note, 0, 500);
    }

    private function audit(ShopOrderCase $case, User $admin, string $event): void
    {
        activity()->performedOn($case)->causedBy($admin)->withProperties([
            'order' => $case->source_type.'#'.$case->source_id,
            'seller_user_id' => $case->seller_user_id,
            'status' => $case->status,
            'stars' => $case->penalty_stars,
            'note' => $case->admin_note,
        ])->log($event);
    }

    // =====================================================
    // แจ้งร้าน (กล่องแจ้งเตือน + push ในแอป — ห้าม LINE push)
    // =====================================================

    /**
     * ขอให้ร้านเขียนเหตุผล — ร้านเดียวหลายออเดอร์ในรอบเดียวกันรวมเป็นข้อความเดียว
     *
     * @param  array<int, ShopOrderCase>  $cases
     */
    private function askForReason(array $cases): void
    {
        foreach (collect($cases)->filter(fn (ShopOrderCase $case) => $case->seller_user_id !== null)->groupBy('seller_user_id') as $group) {
            /** @var ShopOrderCase $case */
            $case = $group->first();
            $tail = 'เขียนเหตุผลภายใน '.self::REASON_HOURS.' ชั่วโมง แอดมินจะตรวจเหตุผล ถ้าไม่สมควร ดาวของร้านอาจลดลง';

            $message = match (true) {
                $group->count() > 1 => "มี {$group->count()} ออเดอร์ที่ลูกค้าจ่ายเงินแล้วแต่ร้านยังไม่กดรับ กรุณากดรับออเดอร์ และ{$tail}",
                $case->isFreshMarket() => "ออเดอร์ #{$case->order_no} ถูกยกเลิกและคืนเงินลูกค้า เพราะร้านไม่กดรับออเดอร์ กรุณา{$tail}",
                default => "ออเดอร์ #{$case->order_no} ลูกค้าจ่ายเงินมาแล้ว {$case->waitedLabel()} แต่ร้านยังไม่กดรับ กรุณากดรับออเดอร์ และ{$tail}",
            };

            $this->tellSeller($case, 'reason_needed', 'ออเดอร์ที่ต้องชี้แจง', $message, 'high');
        }
    }

    private function tellSellerDecision(ShopOrderCase $case): void
    {
        $note = $case->admin_note !== null ? ' หมายเหตุจากแอดมิน: '.$case->admin_note : '';

        [$title, $message] = match ($case->status) {
            ShopOrderCase::STATUS_ACCEPTED_REASON => [
                'เหตุผลของร้านสมควร',
                "แอดมินตรวจออเดอร์ #{$case->order_no} แล้ว เหตุผลสมควร ไม่มีผลต่อดาวของร้าน{$note}",
            ],
            ShopOrderCase::STATUS_WARNED => [
                'แอดมินตักเตือนร้าน',
                "แอดมินตรวจออเดอร์ #{$case->order_no} แล้ว เหตุผลไม่สมควร ครั้งนี้ตักเตือน ยังไม่ลดดาว{$note}",
            ],
            default => [
                'ดาวของร้านลดลง',
                "แอดมินตรวจออเดอร์ #{$case->order_no} แล้ว เหตุผลไม่สมควร จึงนับเป็นรีวิว {$case->penalty_stars} ดาว 1 รายการ คะแนนเฉลี่ยลดลง และอันดับร้านในรายการร้านลดลงตามคะแนน{$note}",
            ],
        };

        $this->tellSeller($case, 'decided', $title, $message, $case->status === ShopOrderCase::STATUS_ACCEPTED_REASON ? 'normal' : 'high');
    }

    private function tellSellerVoided(ShopOrderCase $case, bool $restored): void
    {
        $this->tellSeller(
            $case,
            'voided',
            'แอดมินยกเลิกผลพิจารณา',
            "แอดมินยกเลิกผลพิจารณาออเดอร์ #{$case->order_no} แล้ว".($restored ? ' ดาวที่ลดไปคืนให้ร้านแล้ว' : '')
                .($case->admin_note !== null ? ' หมายเหตุจากแอดมิน: '.$case->admin_note : ''),
            'normal'
        );
    }

    private function tellSeller(ShopOrderCase $case, string $event, string $title, string $message, string $priority): void
    {
        if ($case->seller_user_id === null) {
            return;
        }

        try {
            $this->notifications->notifyUser((int) $case->seller_user_id, 'shop_order_case', $title, $message, [
                'type' => 'shop_order_case',
                'role' => 'seller',
                'event' => $event,
                'case_id' => (int) $case->id,
                'source' => $case->sourceAlias(),
                'order_id' => (int) $case->source_id,
                'order_number' => $case->order_no,
                'status' => $case->status,
            ], $this->sellerUrl($case), $priority);
        } catch (\Throwable $e) {
            Log::warning('ShopOrderCase: แจ้งร้านไม่สำเร็จ', ['case_id' => $case->id, 'error' => $e->getMessage()]);
        }
    }
}
