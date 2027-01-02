<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ShopException;
use App\Http\Controllers\Controller;
use App\Models\EarningsLedger;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderMessage;
use App\Models\OrderTrackingHistory;
use App\Models\RiderJob;
use App\Models\ShippingProvider;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\OrderDistributionService;
use App\Services\Shop\OrderChatIdempotency;
use App\Services\Shop\OrderChatNotifier;
use App\Services\Shop\SellerOrderService;
use App\Services\Shop\ShopPresenter;
use App\Support\Shop\PaymentMethod;
use App\Support\Shop\ShopDeclineReasons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * API ฝั่งร้านค้าในแอป (SHOP-13 / SELLER-14) — แทน getSellerOrders/... เดิมใน MobileApiController
 * ที่ select คอลัมน์ที่ไม่มีจริง (products.image, users.avatar) จนพังทุกครั้ง
 *
 * สิทธิ์: ร้านเห็นเฉพาะออเดอร์ที่มีสินค้าของตัวเอง และเห็นเฉพาะรายการสินค้าของตัวเอง
 * (ออเดอร์ของร้านอื่น = 404 เหมือนไม่มีอยู่ — กัน IDOR)
 *
 * 💬 (2026-09-26) แชทกับลูกค้าในแอป (order_messages) — messages / sendMessage / markMessagesRead
 *    สิทธิ์เดียวกับหน้าเว็บ /seller/orders/{id}/messages (มีสินค้าของร้านในออเดอร์) · แจ้งเตือนผ่าน OrderChatNotifier
 */
class SellerOrderApiController extends Controller
{
    /** ตัวกรองรายการที่แอปใช้ → เงื่อนไข */
    private const FILTERS = ['all', 'to_confirm', 'to_ship', 'shipping', 'delivered', 'completed', 'cancelled', 'awaiting_payment', 'unread_chat'];

    /** กระดานรวม: ออเดอร์ที่ยังทำไม่เสร็จ ร้านละไม่เกินกี่ใบ (เก่าสุดก่อน) */
    private const BOARD_LIMIT = 40;

    /** ออเดอร์สถานะนี้ปิดแชท (เหมือนฝั่งผู้ซื้อ OrderApiController::sendMessage) */
    private const CHAT_CLOSED_STATUSES = ['cancelled', 'refunded'];

    /**
     * ยอดที่จ่ายจริงของออเดอร์ในหน้ารายการปัจจุบัน (order_id => net_amount) — เติมใน index()
     *
     * @var array<int, float>
     */
    private array $paidOut = [];

    public function __construct(private readonly SellerOrderService $service) {}

    /**
     * GET /api/v1/seller/orders?status=all|to_confirm|to_ship|shipping|delivered|completed|cancelled|awaiting_payment|unread_chat&page=&per_page=
     * แต่ละออเดอร์มี unread_messages (ข้อความจากลูกค้าที่ร้านยังไม่อ่าน) · counts.unread_chat = จำนวนออเดอร์ที่มีข้อความใหม่
     */
    public function index(Request $request): JsonResponse
    {
        $seller = $request->user();
        if ($denied = $this->denySeller($seller)) {
            return $denied;
        }

        $sellerId = (int) $seller->id;
        $status = (string) $request->input('status', 'all');
        if (! in_array($status, self::FILTERS, true)) {
            $status = 'all';
        }

        // โหลดสินค้าทั้งออเดอร์ (ใช้ตรวจว่าเป็นออเดอร์หลายร้าน) แต่แสดงเฉพาะของร้านนี้
        $query = Order::forSeller($sellerId)
            ->with(['items', 'user:id,name'])
            ->withCount(['unreadMessages as unread_customer_messages_count' => fn ($q) => $q->where('sender_type', 'customer')])
            ->latest('id');

        $this->applyFilter($query, $status);

        $perPage = max(1, min(50, (int) $request->input('per_page', 20)));
        $orders = $query->paginate($perPage);
        // 🎓 ป้ายผ่านการอบรมผู้ซื้อของทุกแถวในหน้านี้ — query เดียว (กัน N+1 ใน presentListItem)
        \App\Services\Classroom\TrainingBadge::prime($orders->getCollection()->pluck('user_id'));
        // 💰 ยอดที่ร้านได้รับจริงของออเดอร์ที่แบ่งเงินแล้ว — query เดียวทั้งหน้า (ออเดอร์ที่ยังไม่แบ่ง = null ดูยอดประมาณการในหน้ารายละเอียด)
        $this->paidOut = EarningsLedger::query()
            ->where('source_type', 'Order')
            ->whereIn('source_id', $orders->getCollection()->pluck('id'))
            ->where('user_id', $sellerId)
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->where('status', '!=', EarningsLedger::STATUS_CANCELLED)
            ->orderBy('id')
            ->pluck('net_amount', 'source_id')
            ->map(fn ($amount) => round((float) $amount, 2))
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'ดึงคำสั่งซื้อของร้านสำเร็จ',
            'data' => [
                'orders' => $orders->getCollection()->map(fn (Order $o) => $this->presentListItem($o, $sellerId))->values(),
                'pagination' => ShopPresenter::pagination($orders),
                'counts' => $this->service->summary($seller)['counts'] + [
                    'unread_chat' => Order::forSeller($sellerId)->whereHas('unreadMessages', fn ($q) => $q->where('sender_type', 'customer'))->count(),
                ],
            ],
        ]);
    }

    /**
     * 📋 (2026-12-25) GET /api/v1/seller/board — กระดานออเดอร์ที่ยังทำไม่เสร็จของทั้งสองร้านในคำขอเดียว
     *
     * แอปแสดงเป็น 3 ช่อง (column): new = รอรับ · doing = กำลังทำ · ready = เสร็จแล้ว รอไรเดอร์/ลูกค้ามารับ
     * เก่าสุดขึ้นก่อน (ทำตามคิว) · ของออกจากร้านแล้วไม่อยู่บนกระดาน (ดูต่อในหน้ารายการของแต่ละร้าน)
     *
     * online / fresh_market = null เมื่อบัญชีนี้ไม่มีร้านแบบนั้นหรือร้านใช้งานไม่ได้ (เหตุผลอยู่ใน blocked.*)
     */
    public function board(Request $request): JsonResponse
    {
        $user = $request->user();
        $denied = $this->denySeller($user);
        $freshSeller = FreshMarketSeller::where('user_id', $user->id)->first();

        if ($denied && ! $freshSeller) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'message' => 'ดึงกระดานออเดอร์สำเร็จ',
            'data' => [
                'online' => $denied ? null : $this->onlineBoard((int) $user->id),
                'fresh_market' => $freshSeller ? $this->freshMarketBoard($freshSeller) : null,
                // ร้านตลาดไทยพร้อมปิดอยู่ = ลูกค้าสั่งไม่ได้ (เปิดกระดานค้างไว้ต้องรู้)
                'fresh_market_open' => $freshSeller?->isOpenNow(),
                'blocked' => [
                    'online' => $denied ? ($denied->getData(true)['code'] ?? null) : null,
                    'fresh_market' => $freshSeller ? null : 'NOT_SELLER',
                ],
                // แอปนับถอยหลังจากเวลาเครื่องร้าน — นาฬิกาเครื่องเพี้ยนก็ยังตรง
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function onlineBoard(int $sellerId): array
    {
        $orders = Order::forSeller($sellerId)
            ->with(['items', 'user:id,name'])
            ->withCount(['unreadMessages as unread_customer_messages_count' => fn ($q) => $q->where('sender_type', 'customer')])
            ->where(fn ($q) => $q
                ->where(fn ($new) => $this->applyFilter($new, 'to_confirm'))
                ->orWhere('status', 'processing'))
            ->oldest('id')
            ->limit(self::BOARD_LIMIT)
            ->get();

        \App\Services\Classroom\TrainingBadge::prime($orders->pluck('user_id'));

        return $orders->map(function (Order $order) use ($sellerId) {
            $rider = ShopPresenter::riderSummary($order);
            // ยังไม่ได้เรียก / งานเก่าจบไปแล้ว = ของยังอยู่ขั้นทำ ร้านต้องกดเรียกไรเดอร์ (อีกครั้ง)
            if ($rider !== null && ($rider['status'] === 'not_requested' || in_array($rider['status'], RiderJob::TERMINAL_STATUSES, true))) {
                $rider = null;
            }
            $actions = $this->service->allowedActions($order, $sellerId);

            return $this->presentListItem($order, $sellerId) + [
                'column' => match (true) {
                    // เรียกไรเดอร์แล้ว / แจ้งลูกค้ามารับแล้ว = ของเสร็จแล้ว รอคนมาเอา
                    $rider !== null || $order->pickup_ready_at !== null => 'ready',
                    in_array('confirm', $actions, true) => 'new',
                    default => 'doing',
                },
                'items' => $order->items->where('seller_id', $sellerId)->map(fn (OrderItem $item) => [
                    'name' => (string) $item->product_name,
                    'quantity' => (int) $item->quantity,
                ])->values(),
                'note' => $order->customer_notes,
                'rider' => $rider,
                'allowed_actions' => $actions,
            ];
        })->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function freshMarketBoard(FreshMarketSeller $seller): array
    {
        $columns = [
            FreshMarketOrder::STATUS_PENDING => 'new',
            FreshMarketOrder::STATUS_ACCEPTED => 'doing',
            FreshMarketOrder::STATUS_PREPARING => 'doing',
            FreshMarketOrder::STATUS_READY => 'ready',
        ];

        return FreshMarketOrder::where('seller_id', $seller->id)
            ->whereIn('order_status', array_keys($columns))
            ->with(['buyer', 'listing', 'seller', 'riderJob.rider', 'items'])
            ->oldest('id')
            ->limit(self::BOARD_LIMIT)
            ->get()
            ->map(fn (FreshMarketOrder $order) => $order->toApiArray('seller') + ['column' => $columns[$order->order_status]])
            ->values()
            ->all();
    }

    /**
     * GET /api/v1/seller/orders/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $seller = $request->user();
        if ($denied = $this->denySeller($seller)) {
            return $denied;
        }

        $order = $this->findForSeller((int) $seller->id, $id);
        if (! $order) {
            return $this->notFound();
        }

        return response()->json([
            'success' => true,
            'message' => 'ดึงรายละเอียดคำสั่งซื้อสำเร็จ',
            'data' => $this->presentDetail($order, (int) $seller->id),
        ]);
    }

    /**
     * POST /api/v1/seller/orders/{id}/action
     * body: {action: confirm|request_rider|boost_rider|ship|deliver|pickup_ready|pickup_complete|cancel, code? (pickup_complete), tracking_number?, shipping_provider_id?, provider?, estimated_delivery_at?, reason?,
     *        package_size? (small|medium|large), rider_bonus? (โบนัสรวมที่ต้องการ — request_rider/boost_rider)}
     */
    public function action(Request $request, int $id): JsonResponse
    {
        $seller = $request->user();
        if ($denied = $this->denySeller($seller)) {
            return $denied;
        }

        $validator = Validator::make($request->all(), [
            'action' => 'required|in:'.implode(',', SellerOrderService::ACTIONS),
            'tracking_number' => 'required_if:action,ship|nullable|string|max:100',
            'shipping_provider_id' => 'nullable|integer|exists:shipping_providers,id',
            'provider' => 'nullable|string|max:100',
            'estimated_delivery_at' => 'nullable|date|after_or_equal:today',
            // ขนาดของ + โบนัสร้าน (2026-12-16): ใช้กับ request_rider / boost_rider
            'package_size' => 'nullable|in:small,medium,large',
            'rider_bonus' => 'nullable|numeric|min:0|max:100000',
            'package_weight_kg' => 'nullable|numeric|min:0|max:500', // ⚖️ น้ำหนักของที่ร้านกรอก (2026-12-20)
            // 🛵 (2026-12-19) ร้านเลือกไรเดอร์: nearby = ยิงหาไรเดอร์ว่างใกล้ร้านทุกคน · rider = ให้สิทธิ์ไรเดอร์ที่เลือก (pick_rider_id) รับก่อน
            'rider_pick' => 'nullable|in:nearby,rider',
            'pick_rider_id' => 'nullable|required_if:rider_pick,rider|integer|min:1',
            // 🏪 รับที่ร้าน/ส่งของด่วน: ข้อความจาก QR ของผู้ซื้อหรือคนส่ง (tp-pickup:{order_id}:{code}) หรือรหัส 6 หลักที่พิมพ์เอง
            'code' => 'required_if:action,pickup_complete|nullable|string|max:64',
        ] + ShopDeclineReasons::rules($request->input('action') === 'cancel'), [
            'package_size.in' => 'ขนาดของไม่ถูกต้อง',
            'rider_bonus.numeric' => 'โบนัสต้องเป็นตัวเลข',
            'rider_bonus.min' => 'โบนัสต้องไม่ติดลบ',
            'package_weight_kg.*' => 'น้ำหนักต้องเป็นตัวเลข 0 – 500 กก.',
            'rider_pick.in' => 'รูปแบบการเรียกไรเดอร์ไม่ถูกต้อง',
            'pick_rider_id.required_if' => 'กรุณาเลือกไรเดอร์',
            'code.required_if' => 'กรุณาสแกน QR หรือกรอกรหัสรับของ 6 หลัก',
            'action.required' => 'กรุณาระบุคำสั่ง',
            'action.in' => 'คำสั่งไม่ถูกต้อง',
            'tracking_number.required_if' => 'กรุณากรอกหมายเลขพัสดุ',
            'shipping_provider_id.exists' => 'ไม่พบบริษัทขนส่งที่เลือก',
        ] + ShopDeclineReasons::messages());

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'code' => 'VALIDATION_ERROR',
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $order = $this->findForSeller((int) $seller->id, $id);
        if (! $order) {
            return $this->notFound();
        }

        try {
            $updated = $this->service->perform($order, $seller, (string) $request->input('action'), $request->only([
                'tracking_number', 'shipping_provider_id', 'provider', 'estimated_delivery_at', 'reason', 'reason_code', 'code',
                'package_size', 'rider_bonus', 'rider_pick', 'pick_rider_id', 'package_weight_kg',
            ]) + ['channel' => 'app']);

            $fresh = $this->findForSeller((int) $seller->id, $updated->id) ?? $updated;

            // 🛵 (2026-12-23) บอกร้านตรงๆ ว่างานไปหาไรเดอร์ที่เลือกจริงไหม (null = ไม่ได้เลือกไรเดอร์)
            $pickOutcome = $request->input('action') === 'request_rider'
                ? app(\App\Services\RiderDispatchService::class)->storePickOutcome($fresh, $request->input('rider_pick'), $request->input('pick_rider_id'))
                : null;

            return response()->json([
                'success' => true,
                'message' => match ((string) $request->input('action')) {
                    'confirm' => 'ยืนยันคำสั่งซื้อแล้ว',
                    'request_rider' => $pickOutcome['message'] ?? 'เรียกไรเดอร์แล้ว ระบบกำลังหาไรเดอร์ใกล้ร้าน',
                    'boost_rider' => 'อัปเดตโบนัสแล้ว ระบบแจ้งไรเดอร์ใกล้ร้านอีกรอบ',
                    'ship' => 'บันทึกการจัดส่งแล้ว',
                    'deliver' => 'ยืนยันส่งถึงแล้ว',
                    'pickup_ready' => 'แจ้งลูกค้าว่าสินค้าพร้อมให้รับแล้ว',
                    'pickup_complete' => $fresh->isCashAtShop()
                        ? 'ส่งมอบสินค้าที่ร้านสำเร็จ บิลนี้ร้านรับเงินสดจากลูกค้าเอง'
                        : 'ส่งมอบสินค้าที่ร้านสำเร็จ เงินเข้ากระเป๋าร้านแล้ว',
                    'cancel' => 'ยกเลิกคำสั่งซื้อแล้ว',
                    default => 'ดำเนินการแล้ว',
                },
                'pick_outcome' => $pickOutcome,
                'data' => $this->presentDetail($fresh, (int) $seller->id) + ['pick_outcome' => $pickOutcome],
            ]);
        } catch (ShopException $e) {
            return $e->toJsonResponse();
        } catch (\Throwable $e) {
            Log::error('Seller order action failed', [
                'order_id' => $id,
                'seller_id' => $seller->id,
                'action' => $request->input('action'),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'code' => 'ACTION_FAILED',
                'message' => 'ทำรายการไม่สำเร็จ กรุณาลองใหม่',
            ], 500);
        }
    }

    /**
     * POST /api/v1/seller/orders/{id}/tracking {shipping_provider_id, tracking_number, estimated_delivery_at?}
     * (เส้นทางเดิมของแอป → ใช้ action ship ตัวเดียวกัน)
     */
    public function updateTracking(Request $request, int $id): JsonResponse
    {
        $request->merge(['action' => 'ship']);

        return $this->action($request, $id);
    }

    /**
     * POST /api/v1/seller/orders/{id}/tracking-history {status: in_transit|out_for_delivery, description, location?}
     * บันทึกความคืบหน้าของพัสดุ (ไม่เปลี่ยนสถานะออเดอร์ — ส่งถึงแล้วใช้ action deliver)
     */
    public function addTrackingHistory(Request $request, int $id): JsonResponse
    {
        $seller = $request->user();
        if ($denied = $this->denySeller($seller)) {
            return $denied;
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:in_transit,out_for_delivery',
            'description' => 'required|string|max:500',
            'location' => 'nullable|string|max:255',
        ], [
            'status.required' => 'กรุณาเลือกสถานะ',
            'status.in' => 'สถานะไม่ถูกต้อง',
            'description.required' => 'กรุณากรอกรายละเอียด',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'code' => 'VALIDATION_ERROR',
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $order = $this->findForSeller((int) $seller->id, $id);
        if (! $order) {
            return $this->notFound();
        }

        $hasShipped = $order->items->contains(fn (OrderItem $i) => $i->status === 'shipped');
        if (! $hasShipped) {
            return ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'ต้องบันทึกการจัดส่งก่อนจึงเพิ่มความคืบหน้าได้', 409)->toJsonResponse();
        }

        $labels = ['in_transit' => 'อยู่ระหว่างขนส่ง', 'out_for_delivery' => 'กำลังนำส่ง'];

        $history = OrderTrackingHistory::createEntry($order, (string) $request->input('status'), $labels[$request->input('status')], [
            'description' => $request->input('description'),
            'location' => $request->input('location'),
            'created_by' => $seller->id,
            'created_by_type' => 'seller',
            'meta_data' => ['seller_id' => (int) $seller->id],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกความคืบหน้าการจัดส่งแล้ว',
            'data' => [
                'id' => (int) $history->id,
                'status' => $history->status,
                'title' => $history->title,
                'description' => $history->description,
                'location' => $history->location,
                'tracked_at' => $history->tracked_at?->toISOString(),
            ],
        ]);
    }

    /**
     * GET /api/v1/seller/summary — ตัวเลขหน้าแรกของร้าน (งานค้าง + ยอดขาย + GP)
     */
    public function summary(Request $request): JsonResponse
    {
        $seller = $request->user();
        if ($denied = $this->denySeller($seller)) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'message' => 'ดึงสรุปร้านค้าสำเร็จ',
            'data' => $this->service->summary($seller),
        ]);
    }

    /**
     * GET /api/v1/seller/shipping-providers
     */
    public function shippingProviders(): JsonResponse
    {
        $providers = ShippingProvider::active()
            ->ordered()
            ->get()
            ->map(fn (ShippingProvider $p) => [
                'id' => (int) $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'name_en' => $p->name_en,
                'logo' => ShopPresenter::imageUrl($p->logo),
                'hotline' => $p->hotline,
            ])
            ->values();

        return response()->json(['success' => true, 'data' => $providers]);
    }

    // =====================================================
    // 💬 แชทกับลูกค้า (order_messages)
    // =====================================================

    /**
     * GET /api/v1/seller/orders/{id}/messages?page=&per_page=
     * หน้าแรก = ข้อความล่าสุด เรียงใหม่ → เก่า (สัญญาเดียวกับฝั่งผู้ซื้อ GET /orders/{id}/messages — แอปใช้รายการกลับหัว)
     * เปิดอ่าน = ข้อความจากลูกค้าถือว่าอ่านแล้ว (เหมือนฝั่งผู้ซื้อ)
     */
    public function messages(Request $request, int $id): JsonResponse
    {
        $seller = $request->user();
        if ($denied = $this->denySeller($seller)) {
            return $denied;
        }

        $order = $this->findChatOrder((int) $seller->id, $id);
        if (! $order) {
            return $this->notFound();
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 50)));

        $messages = OrderMessage::where('order_id', $order->id)
            ->with('sender')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $this->markCustomerMessagesRead($order, (int) $seller->id);
        // ร้านกำลังเปิดแชทนี้ → ข้อความลูกค้าช่วงนี้ไม่ต้อง push ซ้อนหน้าแชท
        OrderChatNotifier::markViewing((int) $order->id, (int) $seller->id);

        return response()->json([
            'success' => true,
            'message' => 'ดึงข้อความสำเร็จ',
            'data' => [
                'messages' => $messages->getCollection()
                    ->map(fn (OrderMessage $m) => $this->presentMessage($m, (int) $seller->id))
                    ->values(),
                'pagination' => [
                    'current_page' => $messages->currentPage(),
                    'last_page' => $messages->lastPage(),
                    'per_page' => $messages->perPage(),
                    'total' => $messages->total(),
                ],
                'chat' => [
                    'can_send' => $this->chatOpen($order),
                    'customer_name' => $order->user?->name ?? 'ลูกค้า',
                    // 🎓 (2026-10-16) ลูกค้าผ่านการอบรมผู้ซื้อ (ยังไม่ผ่าน = null)
                    'customer_training_badge' => $order->user_id ? \App\Services\Classroom\TrainingBadge::for((int) $order->user_id, 'buyer') : null,
                ],
            ],
        ]);
    }

    /**
     * POST /api/v1/seller/orders/{id}/messages {message?, attachment? (รูป jpg/png/webp ≤ 5MB), client_message_id?}
     * client_message_id = กันส่งซ้ำเมื่อแอปส่งใหม่หลังเน็ตหลุด (รหัสเดิม → คืนข้อความเดิม ไม่สร้างซ้ำ)
     */
    public function sendMessage(Request $request, int $id): JsonResponse
    {
        $seller = $request->user();
        if ($denied = $this->denySeller($seller)) {
            return $denied;
        }

        $validator = Validator::make($request->all(), [
            'message' => 'nullable|required_without:attachment|string|max:2000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'client_message_id' => OrderChatIdempotency::RULES,
        ], [
            'message.required_without' => 'กรุณาพิมพ์ข้อความหรือแนบรูป',
            'message.string' => 'ข้อความไม่ถูกต้อง',
            'message.max' => 'ข้อความต้องไม่เกิน 2000 ตัวอักษร',
            'attachment.file' => 'ไฟล์แนบไม่ถูกต้อง',
            'attachment.mimes' => 'แนบได้เฉพาะรูป JPG, PNG หรือ WEBP',
            'attachment.max' => 'รูปต้องไม่เกิน 5MB',
            'client_message_id.*' => 'รหัสข้อความไม่ถูกต้อง',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'code' => 'VALIDATION_ERROR',
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $order = $this->findChatOrder((int) $seller->id, $id);
        if (! $order) {
            return $this->notFound();
        }

        if (! $this->chatOpen($order)) {
            return response()->json([
                'success' => false,
                'code' => 'CHAT_CLOSED',
                'message' => 'คำสั่งซื้อนี้ปิดแล้ว ส่งข้อความเพิ่มไม่ได้',
            ], 409);
        }

        // กันส่งซ้ำ: จองคีย์ก่อนสร้าง — ส่งซ้ำด้วยรหัสเดิม = คืนข้อความเดิม
        $idemKey = OrderChatIdempotency::key((int) $order->id, 'seller', (int) $seller->id, $request->input('client_message_id'));
        [$claim, $existing] = OrderChatIdempotency::claim($idemKey, (int) $order->id);
        if ($claim !== 'new') {
            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'ส่งข้อความสำเร็จ',
                    'data' => $this->presentMessage($existing, (int) $seller->id),
                ]);
            }

            return response()->json([
                'success' => false,
                'code' => 'MESSAGE_IN_FLIGHT',
                'message' => 'ข้อความนี้กำลังส่งอยู่ รอสักครู่นะ',
            ], 409);
        }

        try {
            $attachmentPath = null;
            if ($request->hasFile('attachment')) {
                $attachmentPath = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('attachment'), 'order-messages/'.$order->id);
            }

            $message = OrderMessage::send(
                $order,
                (int) $seller->id,
                'seller',
                trim((string) $request->input('message', '')),
                [
                    'attachment' => $attachmentPath,
                    'attachment_type' => $attachmentPath ? 'image' : null,
                ]
            );

            OrderChatIdempotency::complete($idemKey, (int) $message->id);

            // ร้านตอบแล้ว = อ่านข้อความลูกค้าก่อนหน้าแล้ว
            $this->markCustomerMessagesRead($order, (int) $seller->id);

            return response()->json([
                'success' => true,
                'message' => 'ส่งข้อความสำเร็จ',
                'data' => $this->presentMessage($message->load('sender'), (int) $seller->id),
            ], 201);
        } catch (\Throwable $e) {
            OrderChatIdempotency::release($idemKey);

            Log::error('Seller order message send failed', [
                'order_id' => $order->id,
                'seller_id' => $seller->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'code' => 'SEND_FAILED',
                'message' => 'ส่งข้อความไม่สำเร็จ กรุณาลองใหม่',
            ], 500);
        }
    }

    /**
     * POST /api/v1/seller/orders/{id}/messages/read — อ่านข้อความลูกค้าทั้งหมดแล้ว
     */
    public function markMessagesRead(Request $request, int $id): JsonResponse
    {
        $seller = $request->user();
        if ($denied = $this->denySeller($seller)) {
            return $denied;
        }

        $order = $this->findChatOrder((int) $seller->id, $id);
        if (! $order) {
            return $this->notFound();
        }

        $marked = $this->markCustomerMessagesRead($order, (int) $seller->id);

        return response()->json([
            'success' => true,
            'message' => 'อ่านข้อความแล้ว',
            'data' => ['marked' => $marked, 'unread' => 0],
        ]);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * ออเดอร์สำหรับแชท — เงื่อนไขเดียวกับ findForSeller (มีสินค้าของร้านนี้) แต่โหลดน้อยกว่า
     */
    private function findChatOrder(int $sellerId, int $orderId): ?Order
    {
        return Order::forSeller($sellerId)
            ->with(['items:id,order_id,seller_id', 'user:id,name'])
            ->find($orderId);
    }

    private function chatOpen(Order $order): bool
    {
        return ! in_array((string) $order->status, self::CHAT_CLOSED_STATUSES, true);
    }

    /** ข้อความจากลูกค้าที่ร้านยังไม่อ่าน */
    private function unreadCustomerMessages(Order $order): int
    {
        return OrderMessage::where('order_id', $order->id)
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->count();
    }

    /**
     * ทำเครื่องหมายข้อความลูกค้าว่าอ่านแล้ว + คำนวณ orders.has_unread_messages ใหม่
     * (ความหมายเดิม = ยังมีข้อความที่ใครสักฝั่งยังไม่อ่าน — เหมือน Seller\OrderManagementController::markMessagesRead)
     * เขียนผ่าน query builder: ไม่แตะ updated_at (ใช้ตัดสินซ่อนเบอร์ลูกค้าของออเดอร์เก่า) และไม่ยิง observer ของออเดอร์
     *
     * @return int จำนวนข้อความที่เพิ่งอ่าน
     */
    private function markCustomerMessagesRead(Order $order, int $sellerId): int
    {
        $marked = OrderMessage::where('order_id', $order->id)
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
                'read_by' => $sellerId,
            ]);

        if ($marked > 0) {
            $hasUnread = OrderMessage::where('order_id', $order->id)->where('is_read', false)->exists();
            Order::whereKey($order->id)->toBase()->update(['has_unread_messages' => $hasUnread]);
        }

        return (int) $marked;
    }

    /**
     * รูปแบบข้อความเดียวกับฝั่งผู้ซื้อ + is_read (ฟองของฉัน: ลูกค้าอ่านแล้วหรือยัง)
     *
     * @return array<string, mixed>
     */
    private function presentMessage(OrderMessage $message, int $sellerId): array
    {
        return [
            'id' => (int) $message->id,
            'sender_type' => (string) $message->sender_type,
            'sender_name' => $message->sender_name,
            'sender_avatar' => $message->sender_avatar,
            'message' => (string) $message->message,
            'attachment' => $message->attachment_url,
            'attachment_type' => $message->attachment_type,
            'is_system_message' => (bool) $message->is_system_message,
            'is_mine' => $message->sender_type === 'seller' && (int) $message->sender_id === $sellerId,
            'is_read' => (bool) $message->is_read,
            'created_at' => $message->created_at?->toISOString(),
        ];
    }

    private function isSeller(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return VendorStore::where('user_id', $user->id)->exists()
            || $user->hasRole(['seller', 'admin', 'super_admin']);
    }

    private function findForSeller(int $sellerId, int $orderId): ?Order
    {
        return Order::forSeller($sellerId)
            ->with(['items', 'user:id,name', 'store', 'trackingHistory', 'shippingProviderRelation'])
            ->find($orderId);
    }

    private function applyFilter($query, string $status): void
    {
        match ($status) {
            'to_confirm' => $query->whereIn('status', ['pending', 'paid'])
                ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('payment_method', PaymentMethod::COD)),
            'awaiting_payment' => $query->where('status', 'pending')->where('payment_status', 'pending')
                ->where('payment_method', '!=', PaymentMethod::COD),
            'to_ship' => $query->where('status', 'processing'),
            'shipping' => $query->where('status', 'shipped'),
            'delivered' => $query->where('status', 'delivered'),
            'completed' => $query->where('status', 'completed'),
            'cancelled' => $query->whereIn('status', ['cancelled', 'refunded']),
            // มีข้อความจากลูกค้าที่ยังไม่อ่าน (เรียงตามข้อความล่าสุด)
            'unread_chat' => $query->whereHas('unreadMessages', fn ($q) => $q->where('sender_type', 'customer'))
                ->reorder()->orderByDesc('last_message_at')->orderByDesc('id'),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function presentListItem(Order $order, int $sellerId): array
    {
        $items = $order->items->where('seller_id', $sellerId);
        $first = $items->first();

        return [
            'id' => (int) $order->id,
            'order_number' => (string) $order->order_number,
            'status' => (string) $order->status,
            'status_label' => $order->status_label,
            'payment_status' => (string) $order->payment_status,
            'payment_method' => $order->payment_method,
            'payment_method_label' => PaymentMethod::labelTh($order->payment_method),
            'delivery_method' => $order->delivery_method ?? Order::DELIVERY_PARCEL,
            'customer_name' => $order->user?->name ?? 'ลูกค้า',
            // 🎓 (2026-10-16) ลูกค้าผ่านการอบรมผู้ซื้อ (ยังไม่ผ่าน = null · index() เรียก TrainingBadge::prime ไว้แล้ว)
            'customer_training_badge' => $order->user_id ? \App\Services\Classroom\TrainingBadge::for((int) $order->user_id, 'buyer') : null,
            'items_count' => (int) $items->sum('quantity'),
            'first_item' => $first ? [
                'product_name' => (string) $first->product_name,
                'product_image' => ShopPresenter::imageUrl($first->product_image),
            ] : null,
            'seller_total' => round((float) $items->sum('total'), 2),
            // seller_earning = ค่าสินค้าหลังหัก GP (ยังไม่ใช่เงินที่เข้าร้าน) · net_payout = ยอดที่ร้านได้รับจริงหลังแบ่งเงิน (ยังไม่แบ่ง = null)
            'seller_earning' => round((float) $items->sum('seller_earning'), 2),
            'net_payout' => $this->paidOut[(int) $order->id] ?? null,
            'is_multi_seller' => $order->isMultiSeller(),
            'unread_messages' => (int) ($order->unread_customer_messages_count ?? 0),
            'last_message_at' => $order->last_message_at?->toISOString(),
            'created_at' => $order->created_at?->toISOString(),
        ];
    }

    /**
     * ยอดที่ร้านได้รับจริงของออเดอร์ (ล้ม = null ไม่ให้หน้ารายละเอียดออเดอร์พังเพราะตัวเลขเสริม)
     *
     * @return array<string, mixed>|null
     */
    private function payoutFor(Order $order, int $sellerId): ?array
    {
        try {
            return app(OrderDistributionService::class)->sellerPayoutFor($order, $sellerId);
        } catch (\Throwable $e) {
            Log::warning('SellerOrderApi: payout preview failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDetail(Order $order, int $sellerId): array
    {
        $items = $order->items->where('seller_id', $sellerId)->values();
        $shipping = ShopPresenter::shipping($order);
        $orderOver = in_array($order->status, ['completed', 'cancelled', 'refunded'], true)
            && $order->updated_at && $order->updated_at->lt(now()->subDays(7));

        // ข้อมูลติดต่อลูกค้าให้ร้านใช้ส่งของ — ซ่อนเบอร์เมื่อออเดอร์จบเกิน 7 วัน
        if ($shipping !== null && $orderOver) {
            $shipping['phone'] = null;
        }

        $single = ! $order->isMultiSeller();

        return [
            'order' => [
                'id' => (int) $order->id,
                'order_number' => (string) $order->order_number,
                'status' => (string) $order->status,
                'status_label' => $order->status_label,
                'payment_status' => (string) $order->payment_status,
                'payment_status_label' => ShopPresenter::orderPaymentLabel($order),
                'payment_method' => $order->payment_method,
                'payment_method_label' => PaymentMethod::labelTh($order->payment_method),
                'delivery_method' => $order->delivery_method ?? Order::DELIVERY_PARCEL,
                'is_multi_seller' => ! $single,
                'note' => $order->customer_notes,
                'created_at' => $order->created_at?->toISOString(),
                'paid_at' => $order->paid_at?->toISOString(),
                'shipped_at' => $order->shipped_at?->toISOString(),
                'delivered_at' => $order->delivered_at?->toISOString(),
                'cancellation_reason' => $order->cancellation_reason,
            ],
            'customer' => [
                'name' => $order->user?->name ?? 'ลูกค้า',
                // 🎓 (2026-10-13) ผู้ซื้อผ่านการอบรมผู้ซื้อ (ยังไม่ผ่าน = null)
                'training_badge' => $order->user_id ? \App\Services\Classroom\TrainingBadge::for((int) $order->user_id, 'buyer') : null,
            ],
            'shipping' => $shipping,
            'items' => $items->map(fn (OrderItem $item) => ShopPresenter::orderItem($item) + [
                'gp_rate' => round((float) $item->commission_rate, 2),
                'gp_amount' => round((float) $item->commission_amount, 2),
                'seller_earning' => round((float) $item->seller_earning, 2),
            ])->values(),
            'totals' => [
                'items_total' => round((float) $items->sum('total'), 2),
                'discount' => round((float) $items->sum('discount_amount'), 2),
                'gp_amount' => round((float) $items->sum('commission_amount'), 2),
                'seller_earning' => round((float) $items->sum('seller_earning'), 2),
                // ค่าส่งของออเดอร์ร้านเดียว (ลูกค้าจ่าย) — ออเดอร์หลายร้านไม่แสดง
                'shipping_fee' => $single ? round((float) $order->shipping_fee, 2) : null,
                'order_total' => $single ? round((float) $order->total_amount, 2) : null,
                // 💰 ยอดที่ร้านได้รับจริง (หักโบนัสไรเดอร์/ค่าส่งที่ร้านออกแทน/VAT/ค่าแนะนำ + ค่าส่งพัสดุที่ร้านได้)
                //    final = true: จ่ายแล้วตามนี้ · false: ประมาณการจากอัตราปัจจุบัน · null: ออเดอร์ยกเลิก/คำนวณไม่ได้
                'payout' => $this->payoutFor($order, $sellerId),
            ],
            'tracking' => [
                'tracking_number' => $single ? $order->tracking_number : null,
                'shipping_provider' => $single ? $order->shipping_provider : null,
                'tracking_url' => $single ? $order->tracking_url : null,
                'estimated_delivery_at' => $order->estimated_delivery_at?->toISOString(),
            ],
            'rider' => ShopPresenter::riderSummary($order),
            // 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด — pick_disabled = ร้านเลือกไรเดอร์คนอื่นไม่ได้
            'customer_rider_lock' => app(\App\Services\Rider\CustomerRiderLockService::class)->presentFor($order, 'store'),
            // 🏪 รับที่ร้าน (ไม่มีรหัสของผู้ซื้อ — ร้านต้องได้จาก QR/การบอกของผู้ซื้อที่หน้าร้านเท่านั้น)
            'pickup' => ShopPresenter::sellerPickup($order),
            // 📦 ส่งของด่วน: ขั้นตอน + คนส่งที่รับงาน (ไม่มีรหัสรับของเช่นกัน)
            'express' => app(\App\Services\Shop\ExpressDeliveryService::class)->forSeller($order),
            'tracking_history' => $order->trackingHistory
                ->filter(function (OrderTrackingHistory $h) use ($sellerId, $single) {
                    if ($single) {
                        return true;
                    }
                    $meta = is_array($h->meta_data) ? $h->meta_data : [];

                    return ! isset($meta['seller_id']) || (int) $meta['seller_id'] === $sellerId;
                })
                ->map(fn (OrderTrackingHistory $h) => [
                    'id' => (int) $h->id,
                    'status' => $h->status,
                    'title' => $h->title,
                    'description' => $h->description,
                    'location' => $h->location,
                    'tracking_number' => $h->tracking_number,
                    'shipping_provider' => $h->shipping_provider,
                    'tracked_at' => $h->tracked_at?->toISOString(),
                ])
                ->values(),
            'allowed_actions' => $this->service->allowedActions($order, $sellerId),
            // ปุ่มเรียกไรเดอร์ถูกซ่อนเพราะตั้งค่าร้านไม่พร้อม → บอกเหตุผล (null = ไม่ติด)
            'rider_request_blocked_reason' => $this->service->riderRequestBlockedReason($order, $sellerId),
            // ขนาดของ + โบนัสร้าน (2026-12-16): ตัวเลือกให้แอปตอนกดเรียกไรเดอร์ / เพิ่มโบนัสระหว่างรอ · null = ไม่ได้ส่งด้วยไรเดอร์
            'rider_boost' => $order->isRiderDelivery() && $single
                ? $this->service->riderBoostOptions($order)
                : null,
            'chat' => [
                'unread' => $this->unreadCustomerMessages($order),
                'can_send' => $this->chatOpen($order),
                'last_message_at' => $order->last_message_at?->toISOString(),
            ],
        ];
    }

    /**
     * ด่านสิทธิ์ของทุก endpoint ฝั่งร้าน: ต้องเป็นผู้ขาย และร้านต้องไม่ถูกระงับ/ปิด
     * (เงื่อนไขเดียวกับ EnsureHasVendorStore ของหน้าเว็บ /seller/* — เดิม API แอปเช็คแค่ว่ามีร้าน)
     *
     * @return JsonResponse|null null = ผ่าน
     */
    private function denySeller(?User $user): ?JsonResponse
    {
        if (! $this->isSeller($user)) {
            return $this->notSeller();
        }

        // แอดมินไม่ต้องมีร้าน
        if ($user->is_super_admin || in_array($user->role, ['admin', 'super_admin'], true)) {
            return null;
        }

        // ร้านปัจจุบันตัวเดียวกับ SellerPanelGate (ร้านล่าสุด) — เดิมหยิบร้านแรกสุด ผลจึงไม่ตรงกับหน้าอื่น
        $store = VendorStore::currentFor($user);

        // ร้านใหม่รอทีมงานอนุมัติ → บอกตรงๆ (เดิมตอบว่า "ถูกระงับ" ทำให้ผู้ขายใหม่ตกใจ)
        if ($store && $store->isPendingApproval()) {
            return response()->json([
                'success' => false,
                'code' => 'STORE_PENDING',
                'message' => 'ร้านค้าของคุณกำลังรอทีมงานอนุมัติ',
                'data' => ['application_state' => 'pending'],
            ], 403);
        }

        if ($store && $store->isBlockedFromSelling()) {
            return response()->json([
                'success' => false,
                'code' => ShopException::STORE_SUSPENDED,
                'message' => 'ร้านค้าของคุณถูกระงับการใช้งาน กรุณาติดต่อเจ้าหน้าที่',
                'data' => ['reason' => $store->suspension_reason],
            ], 403);
        }

        return null;
    }

    private function notSeller(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => ShopException::NOT_A_SELLER,
            'message' => 'บัญชีนี้ยังไม่ได้เปิดร้าน e-commerce',
        ], 403);
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => ShopException::ORDER_NOT_FOUND,
            'message' => 'ไม่พบคำสั่งซื้อ',
        ], 404);
    }
}
