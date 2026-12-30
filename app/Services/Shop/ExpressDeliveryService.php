<?php

namespace App\Services\Shop;

use App\Exceptions\ShopException;
use App\Models\Order;
use App\Models\OrderTrackingHistory;
use App\Models\Product;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Services\SellerPayoutService;
use App\Services\ServiceBookingNotificationService;
use App\Services\ServiceBookingService;
use App\Services\ServiceTrades\TradeCatalog;
use App\Services\TpixPay\TpixPriceService;
use App\Support\ProviderPanel;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 📦 ส่งของด่วน (เจ้าของสั่ง 2026-12-30) — ร้าน e-commerce เท่านั้น ตลาดไทยพร้อมและเครื่อง POS ใช้ไรเดอร์ตามเดิม
 *
 * ทางเดิน: ผู้ซื้อจ่ายค่าสินค้า → ร้านกด "ของพร้อมส่ง" → ผู้ซื้อเรียกคนส่งของ (งานช่าง หมวด parcel-delivery ค่าเรียก 30 บาท)
 * → คนส่งยื่นรหัสให้ร้านสแกน = ออเดอร์ "จัดส่งแล้ว" → คนส่งกดส่งถึง = "ส่งถึงแล้ว" → ผู้ซื้อยืนยัน = ร้านได้เงิน
 *
 * เงิน: ค่าสินค้าแบ่งและพักเหมือนพัสดุ (SellerPayoutService ปล่อยเมื่อผู้ซื้อยืนยัน) · ค่าเรียกและค่าวิ่งอยู่ที่งานเรียกคนส่งของ
 * ไม่มีสูตรค่าส่งไรเดอร์ ไม่มีการแบ่งค่ารอบ · ออเดอร์หนึ่งมีงานที่ยังเดินอยู่ได้งานเดียว
 *
 * ลำดับล็อก: ออเดอร์ก่อน แล้วจึงงานเรียกคนส่ง (ฝั่งงานปรับออเดอร์หลัง commit เท่านั้น)
 */
class ExpressDeliveryService
{
    /** หมวดงานช่างที่ใช้ */
    public const TRADE = 'parcel-delivery';

    public const NAME = 'ส่งของด่วน';

    /** ตอบแอป/หน้าเว็บรุ่นเก่าที่ยังส่ง delivery_method=rider มา */
    public const RIDER_REPLACED_MESSAGE = 'ร้านค้าเปลี่ยนจากส่งด้วยไรเดอร์เป็น "ส่งของด่วน" แล้ว กรุณาอัปเดตแอปเป็นรุ่นล่าสุด หรือเลือกส่งพัสดุแทน (ยังไม่มีการตัดเงิน)';

    /** สถานะออเดอร์ที่ยังเรียกคนส่งได้ (ของยังอยู่ที่ร้าน) */
    private const OPEN_STATUSES = ['paid', 'processing'];

    /** ผลตรวจร้านในคำขอเดียวกัน (ตะกร้าคิดหลายรอบ) */
    private array $coverage = [];

    private ServiceCategory|false|null $category = null;

    public function __construct(
        private readonly TradeCatalog $trades,
        private readonly ServiceBookingService $bookings,
        private readonly ShopOrderNotifier $notifier,
        private readonly ServiceBookingNotificationService $jobNotices,
    ) {}

    public function callFee(): float
    {
        return $this->trades->fee();
    }

    /** หมวดคนส่งของที่เปิดอยู่ (null = แอดมินปิดหมวดนี้) */
    public function category(): ?ServiceCategory
    {
        $this->category ??= ServiceCategory::where('is_active', true)->where('slug', self::TRADE)->first()
            ?? ServiceCategory::where('is_active', true)->get()
                ->first(fn (ServiceCategory $c) => $this->trades->slugFor($c->slug, $c->name) === self::TRADE)
            ?? false;

        return $this->category ?: null;
    }

    // =====================================================
    // ตะกร้า / หน้าชำระเงิน
    // =====================================================

    /**
     * ร้านนี้เลือกส่งของด่วนได้ไหม (คิดทุกครั้งเพื่อให้หน้าจอแสดงตัวเลือกพร้อมเหตุผล)
     *
     * @return array{available: bool, reason: ?string, call_fee: float, note: string}
     */
    public function quote(?VendorStore $store, bool $hasPhysical, bool $fromOutside, ?ShippingAddress $address): array
    {
        $reason = match (true) {
            ! $hasPhysical => 'สินค้าดิจิทัลไม่ต้องจัดส่ง',
            $fromOutside => 'สินค้าจาก Lazada ส่งเป็นพัสดุถึงบ้านเท่านั้น',
            ! $store || ! $store->canOfferExpress() => 'ร้านนี้ยังไม่เปิดส่งของด่วน',
            $this->category() === null => 'ส่งของด่วนปิดให้บริการชั่วคราว',
            // ไม่มีใครรับงานถึงร้านนี้เลย = สั่งไปของก็ไม่ออกจากร้าน → ไม่เปิดให้เลือก
            ! $this->hasCourierAt($store) => 'ยังไม่มีคนส่งของในย่านของร้านนี้',
            ! $address => 'กรุณาเลือกที่อยู่จัดส่ง',
            ! $address->hasLocation() => 'ที่อยู่นี้ยังไม่ได้ปักหมุดตำแหน่ง',
            default => null,
        };

        return [
            'available' => $reason === null,
            'reason' => $reason,
            'call_fee' => $this->callFee(),
            'note' => $this->priceNote(),
        ];
    }

    /**
     * ป้าย "ส่งของด่วน" บนหน้าร้าน/การ์ดสินค้า: ร้านเปิดไว้และมีคนส่งถึงร้านจริง (จำผล 5 นาที ป้ายไม่ต้องสดเท่าหน้าชำระเงิน)
     */
    public function offeredBy(?VendorStore $store): bool
    {
        return $store !== null && $store->canOfferExpress() && Cache::remember(
            'shop:express-offered:'.$store->id,
            now()->addMinutes(5),
            fn () => $this->category() !== null && $this->hasCourierAt($store)
        );
    }

    /** สินค้าชิ้นนี้ส่งของด่วนได้ (ของจาก Lazada ออกจากคลังต้นทาง ไม่ได้อยู่ที่ร้าน) */
    public function offeredFor(?Product $product, ?VendorStore $store): bool
    {
        return $product !== null && ! TpixPriceService::isExternalProduct($product) && $this->offeredBy($store);
    }

    public function priceNote(): string
    {
        return 'ค่าเรียกคนส่งของ '.$this->money($this->callFee()).' บาท จ่ายตอนเรียก ค่าวิ่งตกลงกับคนส่งเองก่อนไปรับของ';
    }

    /** มีคนส่งของที่รับงานถึงจุดรับของร้านนี้อย่างน้อยหนึ่งคน (ไม่ดูว่าว่างอยู่ไหม) */
    private function hasCourierAt(VendorStore $store): bool
    {
        return $this->coverage[$store->id] ??= $this->bookings->peopleFor(
            $this->category(),
            [],
            true,
            null,
            (float) $store->pickup_latitude,
            (float) $store->pickup_longitude,
            null,
            1
        ) !== [];
    }

    // =====================================================
    // ผู้ซื้อเรียกคนส่งของ
    // =====================================================

    /** งานเรียกคนส่งของออเดอร์นี้ที่ยังเดินอยู่ */
    public function liveBooking(Order $order): ?ServiceBooking
    {
        return ServiceBooking::where('order_id', $order->id)->live()->latest('id')->first();
    }

    /**
     * เหตุผลที่ยังเรียกคนส่งไม่ได้ (null = เรียกได้)
     */
    public function callBlockReason(Order $order): ?string
    {
        $store = $order->resolveStore();
        $to = $this->destination($order);

        return match (true) {
            ! $order->isExpressDelivery() => 'คำสั่งซื้อนี้ไม่ได้เลือกส่งของด่วน',
            in_array($order->status, Order::TERMINAL_STATUSES, true) => 'คำสั่งซื้อนี้จบไปแล้ว',
            ! $order->isPaid() => 'กรุณาชำระค่าสินค้าก่อน แล้วจึงเรียกคนส่งของ',
            $order->store_picked_up_at !== null || ! in_array($order->status, self::OPEN_STATUSES, true) => 'ของออกจากร้านไปแล้ว',
            $order->pickup_ready_at === null => 'รอร้านเตรียมของก่อน ร้านกดว่าของพร้อมแล้วจะเรียกคนส่งได้ทันที',
            ! $store || ! $store->hasPickupLocation() => 'ร้านยังไม่ได้ปักหมุดจุดรับของ กรุณาทักแชตถามร้าน',
            $to['latitude'] === null => 'ที่อยู่จัดส่งของคำสั่งซื้อนี้ยังไม่ได้ปักหมุด กรุณาติดต่อเจ้าหน้าที่',
            $this->category() === null => 'ส่งของด่วนปิดให้บริการชั่วคราว ไปรับของที่ร้านเองได้ด้วยรหัสรับของ',
            default => null,
        };
    }

    /**
     * เรียกคนส่งของให้ออเดอร์นี้: ล็อกค่าเรียก 30 บาทในกระเป๋าผู้ซื้อ แล้วเริ่มหาคนส่ง
     *
     * กดซ้ำ/สองเครื่องพร้อมกัน → ล็อกแถวออเดอร์ คนที่สองได้งานเดิม ไม่ตัดเงินซ้ำ
     * จุดรับ ปลายทาง และรายการของมาจากออเดอร์เท่านั้น (ไม่รับจากหน้าจอ)
     *
     * @param  array{weight?: ?string, vehicle?: ?string, note?: ?string, scheduled_at?: ?string}  $input
     * @return array{booking: ServiceBooking, already: bool, assigned: bool}
     *
     * @throws ShopException
     * @throws \Illuminate\Validation\ValidationException คำตอบไม่ครบ
     */
    public function call(Order $order, User $buyer, array $input): array
    {
        [$booking, $already] = DB::transaction(function () use ($order, $buyer, $input) {
            $locked = Order::whereKey($order->id)->where('user_id', $buyer->id)->lockForUpdate()->first();
            if (! $locked) {
                throw ShopException::make(ShopException::ORDER_NOT_FOUND, 'ไม่พบคำสั่งซื้อ', 404);
            }

            if ($live = $this->liveBooking($locked)) {
                return [$live, true];
            }
            if ($reason = $this->callBlockReason($locked)) {
                throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, $reason, 409);
            }
            $this->assertCanPayCallFee($buyer);

            $booking = $this->bookings->createCallBooking($buyer, $this->category(), $this->callData($locked, $input));
            try {
                $this->bookings->processPayment($booking, 'wallet');
            } catch (\Exception $e) {
                TransactionGuard::rethrowIfAborted($e);
                // ข้อความไทยของระบบจอง (กระเป๋าถูกระงับ ฯลฯ) — ธุรกรรมย้อน ไม่เหลืองานค้าง
                if (get_class($e) !== \Exception::class) {
                    throw $e;
                }
                throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, $e->getMessage(), 422);
            }

            OrderTrackingHistory::createEntry($locked, 'courier_requested', 'เรียกคนส่งของแล้ว', [
                'description' => 'กำลังหาคนส่งมารับของที่ร้าน',
                'created_by' => $buyer->id,
                'created_by_type' => 'customer',
            ]);

            return [$booking->fresh(), false];
        }, TransactionGuard::ATTEMPTS);

        // จ่ายแล้วห้ามตอบว่าผิดพลาดแม้ยังหาคนไม่ได้ — service-bookings:dispatch หาต่อทุกนาที ครบเวลาคืนค่าเรียกเต็ม
        $assigned = ! $already && $this->bookings->tryAssignProvider($booking);

        return ['booking' => $booking->fresh() ?? $booking, 'already' => $already, 'assigned' => $assigned];
    }

    /**
     * กติกาตรวจข้อมูลที่ผู้ซื้อเลือกเอง (เว็บและแอปใช้ชุดเดียวกัน)
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public function callRules(): array
    {
        $options = fn (string $key) => implode(',', array_column($this->question($key)['options'], 'key'));

        return [[
            'weight' => 'required|in:'.$options('weight'),
            'vehicle' => 'required|in:'.$options('vehicle'),
            'note' => 'nullable|string|max:300',
            'scheduled_at' => 'nullable|date|after:now|before:'.now()->addDays(7)->toDateTimeString(),
        ], [
            'weight.*' => 'กรุณาเลือกน้ำหนักของทั้งหมด',
            'vehicle.*' => 'กรุณาเลือกรถที่ใช้',
            'note.max' => 'หมายเหตุยาวเกิน 300 ตัวอักษร',
            'scheduled_at.*' => 'เลือกเวลานัดล่วงหน้าได้ไม่เกิน 7 วัน',
        ]];
    }

    /** คำถามของหมวดคนส่งของ (ตัวเลือกน้ำหนัก/รถ มาจากแบบฟอร์มงานช่างที่เดียว) */
    private function question(string $key): array
    {
        return array_column($this->trades->forSlug(self::TRADE)['questions'], null, 'key')[$key];
    }

    /** ข้อความหลังเรียกสำเร็จ (เว็บและแอปใช้ตัวเดียวกัน) */
    public function calledMessage(array $result): string
    {
        if ($result['already']) {
            return 'เรียกคนส่งของไว้แล้ว ไม่มีการตัดเงินเพิ่ม';
        }
        $later = $result['assigned'] ? null : $this->bookings->offHours($result['booking']);

        return 'ล็อกค่าเรียก '.$this->money($this->callFee()).' บาทแล้ว '
            .($later && $later['next_text'] ? 'ตอนนี้คนส่งอยู่นอกเวลาทำงาน เริ่มรับงาน'.$later['next_text'] : 'กำลังหาคนส่งมารับของ')
            .' ถ้าไม่มีคนรับ คืนเงินเต็มจำนวน';
    }

    /** ผู้ซื้อยกเลิกคำสั่งซื้อตอนนี้แล้วจะเสียค่าเรียกไหม (null = ไม่เสีย) */
    public function cancelNote(Order $order): ?string
    {
        return $this->liveBooking($order)?->keepsCallFeeWhenCancelledBy('customer')
            ? 'มีคนส่งรับงานแล้ว ถ้ายกเลิกตอนนี้จะไม่คืนค่าเรียก '.$this->money($this->callFee()).' บาท ค่าสินค้าคืนเต็มจำนวน'
            : null;
    }

    /** เงินไม่พอ → บอกยอดที่ขาดก่อนสร้างอะไร (ตรวจจริงอีกครั้งตอนล็อกเงิน) */
    private function assertCanPayCallFee(User $buyer): void
    {
        $fee = $this->callFee();
        $balance = round((float) (Wallet::personal()->where('user_id', $buyer->id)->value('balance') ?? 0), 2);
        if ($balance < $fee) {
            throw ShopException::make(
                ShopException::INSUFFICIENT_BALANCE,
                'เงินในกระเป๋าไม่พอจ่ายค่าเรียก '.$this->money($fee).' บาท (มี '.$this->money($balance).' บาท) กรุณาเติมเงินก่อน',
                422,
                ['required' => $fee, 'available' => $balance, 'shortfall' => round($fee - $balance, 2)]
            );
        }
    }

    /**
     * ข้อมูลงานที่กรอกให้จากออเดอร์ (รูปแบบเดียวกับหน้าเรียกบริการ)
     *
     * @return array<string, mixed>
     */
    private function callData(Order $order, array $input): array
    {
        $from = $order->resolveStore()->storePickupPoint();
        $to = $this->destination($order);
        $subtotal = (float) $order->subtotal;
        $scheduledAt = $input['scheduled_at'] ?? null;
        $note = trim((string) ($input['note'] ?? ''));

        return [
            'order_id' => (int) $order->id,
            'topics' => ['sale'],
            'answers' => [
                'weight' => $input['weight'] ?? null,
                'vehicle' => $input['vehicle'] ?? null,
                'stops' => 1,
                'value' => $subtotal <= 1000 ? 'v1' : ($subtotal <= 5000 ? 'v5' : 'over'),
                'drop' => 'hand',
                'cod' => 'no',
                'receiver' => trim($to['name'].' '.$to['phone']),
            ],
            'urgency' => $scheduledAt ? 'schedule' : 'now',
            'scheduled_at' => $scheduledAt,
            'destination' => ['address' => $to['address'], 'latitude' => $to['latitude'], 'longitude' => $to['longitude']],
            'customer_latitude' => $from['latitude'],
            'customer_longitude' => $from['longitude'],
            'customer_address' => mb_substr($from['address'], 0, 500),
            'building_name' => mb_substr($from['store_name'], 0, 255),
            'contact_name' => mb_substr($from['store_name'], 0, 255),
            // ร้านไม่ได้ใส่เบอร์ → ว่างไว้ (ไม่ให้เบอร์ผู้ซื้อไปโผล่เป็นเบอร์ร้าน)
            'contact_phone' => (string) $from['phone'],
            'customer_notes' => mb_substr(implode("\n", array_filter([
                "รับของคำสั่งซื้อ #{$order->order_number} ที่ร้าน {$from['store_name']}",
                'รายการ: '.$this->itemsText($order),
                $note !== '' ? 'หมายเหตุ: '.$note : null,
            ])), 0, 1000),
            'payment_method' => 'wallet',
        ];
    }

    // =====================================================
    // ร้านส่งมอบ / สถานะงานเปลี่ยน
    // =====================================================

    /**
     * ร้านยืนยันรหัสแล้ว (ในทรานแซกชันที่ล็อกออเดอร์ + บันทึก store_picked_up_at แล้ว) → งานของคนส่งเป็น "รับของแล้ว"
     *
     * @return ServiceBooking|null งานที่ยังไม่มีคนรับ (ผู้ซื้อมารับเอง) — ผู้เรียกปิดงานคืนค่าเรียกหลัง commit
     */
    public function handedOver(Order $locked): ?ServiceBooking
    {
        $booking = ServiceBooking::where('order_id', $locked->id)->live()->latest('id')->lockForUpdate()->first();
        if (! $booking || $booking->status === 'in_progress') {
            return null;
        }
        if (! $booking->isAccepted()) {
            return $booking;
        }

        $booking->startService();
        $booking->provider?->setBusy();

        return null;
    }

    /** ผู้ซื้อรับของเองไปแล้ว → ปิดงานที่ยังไม่มีคนรับ คืนค่าเรียกเต็ม (ล้ม = ระบบหาคนส่งยกเลิกให้เองเมื่อครบเวลา) */
    public function closeUnusedCall(ServiceBooking $booking): void
    {
        try {
            $this->bookings->cancelBooking($booking, 'ผู้ซื้อรับของที่ร้านไปแล้ว', 'system');
        } catch (\Throwable $e) {
            Log::warning('Express delivery: close unused call failed', ['booking_id' => $booking->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ออเดอร์ถูกยกเลิก (อยู่ในทรานแซกชันที่ล็อกออเดอร์) → ปิดงานเรียกคนส่ง
     *
     * ผู้ซื้อยกเลิกเองหลังมีคนรับงาน = ไม่คืนค่าเรียก (กติกางานช่าง) · ร้าน/แอดมิน/ระบบยกเลิก = คืนเต็ม
     */
    public function cancelForOrder(Order $order, string $cancelledBy): void
    {
        foreach (ServiceBooking::where('order_id', $order->id)->live()->get() as $booking) {
            // รับของจากร้านไปแล้ว: ปล่อยงานเดินต่อ (คนส่งต้องจบงานหรือแอดมินตัดสิน)
            if (! $booking->canCancel()) {
                continue;
            }
            $this->bookings->cancelBooking($booking, 'คำสั่งซื้อถูกยกเลิก', $cancelledBy === 'buyer' ? 'customer' : 'system');
        }
    }

    /**
     * สถานะงานเรียกคนส่งเปลี่ยน (เรียกจาก ServiceBooking หลัง commit) — ห้ามโยน exception ออกไป
     */
    public function bookingChanged(int $bookingId, string $from, string $to): void
    {
        try {
            $booking = ServiceBooking::with('provider')->find($bookingId);
            $order = $booking?->order;
            if (! $order || ! $order->isExpressDelivery()) {
                return;
            }
            $wasAccepted = in_array($from, ServiceBooking::ACCEPTED_STATUSES, true);

            if ($to === 'provider_accepted') {
                $this->track($order, 'courier_accepted', 'มีคนส่งรับงานแล้ว', $this->courierName($booking).' จะไปรับของที่ร้าน');
                $this->notifier->notifySellers($order, 'courier_accepted:'.$bookingId.':'.$booking->provider_id);
            } elseif ($to === 'completed') {
                $this->markDelivered($order);
            } elseif ($to === 'cancelled' || ($to === 'provider_rejected' && $wasAccepted)) {
                // คนส่งคนเดิมเคยเห็นรหัสแล้ว → เปลี่ยนรหัส ใช้มารับของไม่ได้อีก
                if ($wasAccepted) {
                    $this->renewPickupCode($order);
                    // ลูกค้ายกเลิกเอง ระบบงานช่างแจ้งคนส่งแล้ว · ร้าน/ระบบยกเลิก = ต้องบอกคนที่กำลังไปร้าน
                    if ($to === 'cancelled' && $booking->provider && ! in_array($booking->cancelled_by, ['customer', 'user'], true)) {
                        $this->jobNotices->pushToProvider($booking, $booking->provider, 'order_cancelled');
                    }
                }
                if ($order->store_picked_up_at === null && ! in_array($order->status, Order::TERMINAL_STATUSES, true)) {
                    $this->track($order, 'courier_left', $to === 'cancelled' ? 'ยกเลิกการเรียกคนส่งแล้ว' : 'คนส่งคืนงาน กำลังหาคนใหม่', $to === 'cancelled' ? 'เรียกใหม่หรือไปรับที่ร้านเองได้' : null);
                    if ($wasAccepted) {
                        $this->notifier->notifySellers($order, 'courier_left:'.$bookingId.':'.$booking->provider_id);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('Express delivery: order sync failed', ['booking_id' => $bookingId, 'to' => $to, 'error' => $e->getMessage()]);
        }
    }

    /** คนส่งกดส่งถึงแล้ว → ออเดอร์ "ส่งถึงแล้ว" รอผู้ซื้อยืนยัน (ผู้ซื้อยืนยันก่อนหน้านี้แล้ว = ไม่ทำอะไร) */
    private function markDelivered(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'shipped') {
                return;
            }
            $this->track($locked, 'delivered', 'คนส่งแจ้งว่าส่งของถึงแล้ว', 'ตรวจของแล้วกดยืนยันว่าได้รับสินค้า');
            $locked->markAsDelivered();
        }, TransactionGuard::ATTEMPTS);
    }

    private function renewPickupCode(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || $locked->store_picked_up_at !== null || in_array($locked->status, Order::TERMINAL_STATUSES, true)) {
                return;
            }
            $locked->forceFill([
                'pickup_code' => Order::newPickupCode(),
                'pickup_code_attempts' => 0,
                'pickup_code_locked_until' => null,
            ])->saveQuietly();
        }, TransactionGuard::ATTEMPTS);
    }

    private function track(Order $order, string $status, string $title, ?string $description = null): void
    {
        OrderTrackingHistory::createEntry($order, $status, $title, ['description' => $description, 'created_by' => null]);
    }

    // =====================================================
    // ข้อมูลสำหรับแสดงผล (เว็บ + แอปใช้ชุดเดียวกัน)
    // =====================================================

    /**
     * ฝั่งผู้ซื้อ (null = ออเดอร์ไม่ได้ส่งของด่วน)
     *
     * @return array<string, mixed>|null
     */
    public function forBuyer(Order $order): ?array
    {
        if (! $order->isExpressDelivery()) {
            return null;
        }

        $live = $this->liveBooking($order);
        $last = $live ?? ServiceBooking::where('order_id', $order->id)->latest('id')->first();
        $atShop = $this->stillAtShop($order);
        $isOwner = (int) auth()->id() === (int) $order->user_id;
        $showCode = $isOwner && $atShop && $order->pickup_ready_at !== null && (string) $order->pickup_code !== '';
        $blocked = $live ? null : $this->callBlockReason($order);
        $to = $this->destination($order);
        [$stage, $text] = $this->stage($order, $live, 'buyer');

        return [
            'name' => self::NAME,
            'stage' => $stage,
            'stage_text' => $text,
            'call_fee' => $this->callFee(),
            'price_note' => $this->priceNote(),
            'ready_at' => $order->pickup_ready_at?->toISOString(),
            'picked_up_at' => $order->store_picked_up_at?->toISOString(),
            'pickup' => $order->resolveStore()?->storePickupPoint(),
            'destination' => $to,
            'items_text' => $this->itemsText($order),
            'can_call' => $isOwner && $live === null && $blocked === null,
            'call_blocked_reason' => $blocked,
            'form' => $this->form($order),
            // รหัสให้ร้านสแกน: คนส่งที่รับงานเห็นเองในหน้างาน · ผู้ซื้อไปรับเองก็ใช้รหัสเดียวกัน
            'code' => $showCode ? (string) $order->pickup_code : null,
            'qr_payload' => $showCode ? 'tp-pickup:'.$order->id.':'.$order->pickup_code : null,
            'booking' => $live ? $this->bookingBrief($live) : null,
            // รอบล่าสุดไม่มีคนรับ (คืนค่าเรียกแล้ว) → หน้าจอบอกทางเลือกต่อ
            'nobody_found' => ! $live && $atShop && $last?->status === 'cancelled' && $last->cancelled_by === 'system',
            'last_booking' => ! $live && $last ? $this->bookingBrief($last) : null,
            'auto_confirm_at' => $order->status === 'delivered' && $order->delivered_at
                ? $order->delivered_at->copy()->addHours(app(SellerPayoutService::class)->expressConfirmHours())->toISOString()
                : null,
        ];
    }

    /**
     * ฝั่งร้าน (ไม่มีรหัสรับของเด็ดขาด — ร้านต้องได้จากคนส่งหรือผู้ซื้อที่หน้าร้าน)
     *
     * @return array<string, mixed>|null
     */
    public function forSeller(Order $order): ?array
    {
        if (! $order->isExpressDelivery()) {
            return null;
        }

        $live = $this->liveBooking($order);
        [$stage, $text] = $this->stage($order, $live, 'seller');

        return [
            'name' => self::NAME,
            'stage' => $stage,
            'stage_text' => $text,
            'ready_at' => $order->pickup_ready_at?->toISOString(),
            'picked_up_at' => $order->store_picked_up_at?->toISOString(),
            'code_locked_until' => $order->pickup_code_locked_until?->isFuture() ? $order->pickup_code_locked_until->toISOString() : null,
            'courier' => $live && $live->isAccepted() ? $this->courier($live) : null,
        ];
    }

    /**
     * ฝั่งคนส่ง: ต้องไปรับออเดอร์ไหน ที่ร้านไหน และรหัสที่ต้องยื่นให้ร้าน (เห็นรหัสเฉพาะคนที่รับงานอยู่)
     *
     * @return array<string, mixed>|null งานเรียกทั่วไป = null
     */
    public function forCourier(ServiceBooking $booking): ?array
    {
        $order = $booking->order_id ? $booking->order : null;
        if (! $order) {
            return null;
        }
        $showCode = $booking->isAccepted() && $this->stillAtShop($order) && (string) $order->pickup_code !== '';

        return [
            'order_number' => (string) $order->order_number,
            'store_name' => (string) ($order->resolveStore()?->store_name ?? 'ร้านค้า'),
            'items_count' => (int) $order->items()->sum('quantity'),
            'handed_over' => $order->store_picked_up_at !== null,
            'code' => $showCode ? (string) $order->pickup_code : null,
            'qr_payload' => $showCode ? 'tp-pickup:'.$order->id.':'.$order->pickup_code : null,
        ];
    }

    /**
     * ขั้นปัจจุบันของการส่ง + ข้อความตามคนดู
     *
     * @return array{0: string, 1: string}
     */
    private function stage(Order $order, ?ServiceBooking $live, string $viewer): array
    {
        $buyer = $viewer === 'buyer';
        $courier = $live?->isAccepted() ? $this->courierName($live) : 'คนส่ง';

        return match (true) {
            in_array($order->status, ['cancelled', 'refunded'], true) => ['cancelled', 'คำสั่งซื้อถูกยกเลิกแล้ว'],
            $order->status === 'completed' => ['completed', $buyer ? 'ได้รับของแล้ว' : 'ผู้ซื้อยืนยันว่าได้ของแล้ว'],
            $order->status === 'delivered' && ! $order->courierBookings()->where('status', 'completed')->exists() => ['delivered', $buyer ? 'รับของที่ร้านแล้ว ตรวจของแล้วกดยืนยัน' : 'ผู้ซื้อรับของที่ร้านแล้ว รอผู้ซื้อยืนยัน'],
            $order->status === 'delivered' => ['delivered', $buyer ? 'คนส่งแจ้งว่าส่งถึงแล้ว ตรวจของแล้วกดยืนยัน' : 'คนส่งแจ้งว่าส่งถึงแล้ว รอผู้ซื้อยืนยัน'],
            $order->store_picked_up_at !== null || $order->status === 'shipped' => ['with_courier', $live ? "{$courier} รับของแล้ว กำลังไปส่ง" : ($buyer ? 'รับของจากร้านแล้ว' : 'ส่งมอบของแล้ว รอผู้ซื้อยืนยัน')],
            ! $order->isPaid() => ['awaiting_payment', $buyer ? 'รอชำระค่าสินค้า' : 'รอผู้ซื้อชำระค่าสินค้า'],
            (bool) $live?->isAccepted() => ['courier_accepted', $live->status === 'provider_on_way' ? "{$courier} กำลังไปรับของที่ร้าน" : "{$courier} รับงานแล้ว".($buyer ? ' ตกลงค่าวิ่งกันได้เลย' : ' รอตกลงค่าวิ่งกับผู้ซื้อแล้วจะมารับของ')],
            $live !== null => ['searching', 'กำลังหาคนส่งมารับของ'],
            $order->pickup_ready_at !== null => ['ready_to_call', $buyer ? 'ของพร้อมแล้ว เรียกคนส่งของได้เลย' : 'แจ้งผู้ซื้อแล้ว รอผู้ซื้อเรียกคนส่ง'],
            default => ['preparing', $buyer ? 'ร้านกำลังเตรียมของ พร้อมแล้วจะแจ้งให้เรียกคนส่ง' : 'เตรียมของให้เสร็จ แล้วกด "ของพร้อมส่ง"'],
        };
    }

    /** ของยังอยู่ที่ร้านและออเดอร์ยังเดินอยู่ */
    private function stillAtShop(Order $order): bool
    {
        return $order->isPaid() && $order->store_picked_up_at === null && in_array($order->status, self::OPEN_STATUSES, true);
    }

    /**
     * ช่องที่ผู้ซื้อต้องเลือกเอง + ค่าที่เดาให้จากน้ำหนักสินค้า (ร้านไม่ได้ใส่น้ำหนัก = ให้ผู้ซื้อเลือก)
     *
     * @return array{weight: ?string, vehicle: string, weights: array, vehicles: array}
     */
    private function form(Order $order): array
    {
        $order->loadMissing('items.product');
        $kg = 0.0;
        $known = $order->items->isNotEmpty();
        foreach ($order->items as $item) {
            $each = (float) ($item->product?->shipping_weight_kg ?? 0);
            $known = $known && $each > 0;
            $kg += $each * (int) $item->quantity;
        }
        $weight = ! $known ? null : ($kg <= 1 ? 'k1' : ($kg <= 5 ? 'k5' : ($kg <= 20 ? 'k20' : 'over')));

        return [
            'weight' => $weight,
            'vehicle' => $weight === 'over' ? 'pickup' : 'motorcycle',
            'weights' => $this->question('weight')['options'],
            'vehicles' => $this->question('vehicle')['options'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingBrief(ServiceBooking $booking): array
    {
        return [
            'id' => (int) $booking->id,
            'booking_number' => (string) $booking->booking_number,
            'status' => (string) $booking->status,
            'status_text' => $booking->status_text,
            'fee_refunded' => $booking->payment_status === 'refunded',
            // ยกเลิกตอนนี้ค่าเรียกไม่คืน (มีคนรับงานแล้ว)
            'cancel_keeps_fee' => $booking->keepsCallFeeWhenCancelledBy('customer'),
            'can_cancel' => $booking->canCancel(),
            'courier' => $booking->isAccepted() ? $this->courier($booking) : null,
            'url' => route('user.bookings.show', $booking),
        ];
    }

    /**
     * @return array{name: string, photo: ?string, rating: float}|null
     */
    private function courier(ServiceBooking $booking): ?array
    {
        return $booking->provider ? [
            'name' => $this->courierName($booking),
            'photo' => ProviderPanel::photoUrl($booking->provider),
            'rating' => (float) $booking->provider->rating,
        ] : null;
    }

    private function courierName(ServiceBooking $booking): string
    {
        return (string) ($booking->provider?->display_name ?: $booking->provider?->name ?: 'คนส่งของ');
    }

    /**
     * ปลายทาง = ที่อยู่ที่บันทึกไว้กับออเดอร์ตอนสั่ง
     *
     * @return array{name: string, phone: string, address: string, latitude: ?float, longitude: ?float}
     */
    private function destination(Order $order): array
    {
        $a = is_array($order->shipping_address_snapshot) ? $order->shipping_address_snapshot : [];

        return [
            'name' => (string) ($a['recipient_name'] ?? $a['name'] ?? ''),
            'phone' => (string) ($a['phone_number'] ?? $a['phone'] ?? ''),
            'address' => (string) ($a['full_address'] ?? $a['address'] ?? ''),
            'latitude' => isset($a['latitude'], $a['longitude']) ? (float) $a['latitude'] : null,
            'longitude' => isset($a['latitude'], $a['longitude']) ? (float) $a['longitude'] : null,
        ];
    }

    private function itemsText(Order $order): string
    {
        $order->loadMissing('items');

        return mb_substr($order->items->map(fn ($i) => $i->product_name.' x'.(int) $i->quantity)->implode(', '), 0, 500);
    }

    private function money(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2), '0'), '.');
    }
}
