<?php

namespace App\Services\Shop;

use App\Exceptions\RiderJobException;
use App\Exceptions\ShopException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderTrackingHistory;
use App\Models\RiderJob;
use App\Models\ShippingProvider;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Rider\RiderSenderBoostService;
use App\Services\RiderDispatchService;
use App\Services\SellerPayoutService;
use App\Support\Shop\ShopDeclineReasons;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * งานฝั่งร้านค้ากับออเดอร์ (ใช้ร่วมกันทั้งเว็บ /seller/orders และ API แอป /api/v1/seller/orders)
 *
 * กติกา (SELLER-14 / SHOP-13):
 * - ร้านเห็น/แก้ได้เฉพาะออเดอร์ที่มีสินค้าของตัวเอง และแก้ได้เฉพาะรายการสินค้าของตัวเอง
 * - เริ่มเตรียม/ส่งของได้เมื่อออเดอร์จ่ายแล้ว หรือเป็น COD เท่านั้น (ออเดอร์ค้างจ่ายห้ามส่ง)
 * - ออเดอร์เก่าที่มีหลายร้าน: สถานะ/เลขพัสดุระดับออเดอร์ไม่ถูกเขียนทับโดยร้านใดร้านหนึ่ง
 *   (บันทึกเลขพัสดุของร้านไว้ในประวัติการจัดส่ง · ออเดอร์เปลี่ยนสถานะเมื่อทุกร้านถึงขั้นเดียวกัน)
 * - ส่งด้วยไรเดอร์: ร้านกด "เรียกไรเดอร์" → RiderDispatchService::createJobForSource($order, 'shop_delivery')
 */
class SellerOrderService
{
    public const ACTIONS = ['confirm', 'request_rider', 'boost_rider', 'ship', 'deliver', 'pickup_ready', 'pickup_complete', 'cancel'];

    /** นำหน้าเหตุผลใน orders.cancellation_reason เมื่อร้านเป็นคนยกเลิก (ShopOrderNotifier ใช้แยกว่าต้องบอกเหตุผลลูกค้า) */
    public const CANCEL_PREFIX = 'ร้านยกเลิก: ';

    /** 🏪 กรอกรหัสรับของผิดติดกันได้กี่ครั้งก่อนล็อก */
    public const PICKUP_CODE_MAX_ATTEMPTS = 5;

    /** 🏪 ล็อกการกรอกรหัสรับของกี่นาที */
    public const PICKUP_CODE_LOCK_MINUTES = 10;

    public function __construct(
        private readonly RiderDispatchService $dispatch,
        private readonly RiderSenderBoostService $boost,
    ) {}

    /**
     * ปุ่มที่ร้านกดได้ตอนนี้
     *
     * @return array<int, string>
     */
    public function allowedActions(Order $order, int $sellerId): array
    {
        $actions = [];
        $items = $this->sellerItems($order, $sellerId);
        if ($items->isEmpty() || in_array($order->status, Order::TERMINAL_STATUSES, true)) {
            return $actions;
        }

        $ready = $order->isReadyForFulfilment();
        $itemStatuses = $items->pluck('status')->unique()->all();
        $activeJob = $order->isRiderDelivery() ? $order->activeRiderJob() : null;

        if ($ready && in_array('pending', $itemStatuses, true)) {
            $actions[] = 'confirm';
        }

        if ($ready && $order->isRiderDelivery() && ! $activeJob
            && in_array($order->status, ['pending', 'paid', 'processing'], true)
            && $this->storeCanDispatch($order)) {
            $actions[] = 'request_rider';
        }

        // ขนาดของ + โบนัสร้าน (2026-12-16): งานยังรอไรเดอร์ → ร้านเพิ่มโบนัส/เปลี่ยนขนาดของได้
        if ($activeJob && $activeJob->status === 'pending' && $activeJob->rider_id === null
            && $this->boost->canBoostSource($order)) {
            $actions[] = 'boost_rider';
        }

        $handsOver = Order::usesPickupCode($order->delivery_method);
        $parcel = ! $order->isRiderDelivery() && ! $handsOver;

        if ($ready && $parcel
            && array_intersect($itemStatuses, ['pending', 'processing']) !== []) {
            $actions[] = 'ship';
        }

        if ($parcel && in_array('shipped', $itemStatuses, true)) {
            $actions[] = 'deliver';
        }

        // 🏪 รับที่ร้าน: เตรียมของเสร็จ → "พร้อมให้รับ" (แจ้งผู้ซื้อ) · ผู้ซื้อมาถึง → ร้านสแกน QR/กรอกรหัสผู้ซื้อ = ส่งมอบ
        //    ต้องจ่ายเงินแล้ว หรือเลือกจ่ายเงินสดที่ร้าน · ออเดอร์หลายร้านไม่รองรับ (สร้างได้เฉพาะออเดอร์ร้านเดียวอยู่แล้ว)
        // 📦 ส่งของด่วน: ปุ่มชุดเดียวกัน — "ของพร้อมส่ง" แจ้งผู้ซื้อให้เรียกคนส่ง · สแกนรหัสของคนส่ง = ของออกจากร้าน
        if ($handsOver && $this->canHandOver($order) && ! $order->isMultiSeller()) {
            if ($order->pickup_ready_at === null) {
                $actions[] = 'pickup_ready';
            }
            $actions[] = 'pickup_complete';
        }

        if (! $order->isMultiSeller()
            && in_array($order->status, ['pending', 'paid', 'processing'], true)
            && $order->shipped_at === null
            && ! $order->hasRiderPastPickup()
            && ($ready || $order->status === 'pending')) {
            $actions[] = 'cancel';
        }

        return $actions;
    }

    /**
     * 🏪 ร้านให้ของลูกค้าได้หรือยัง: จ่ายแล้ว หรือเป็นบิลเงินสดที่ร้านซึ่งเก็บเงินตอนให้ของ
     */
    private function canHandOver(Order $order): bool
    {
        return $order->isCashAtShop()
            ? $order->payment_status === 'pending' && in_array($order->status, ['pending', 'processing'], true)
            : $order->isPaid() && in_array($order->status, ['paid', 'processing'], true);
    }

    /**
     * ทำตาม action ที่ร้านกด
     *
     * @param  array<string, mixed>  $data  ship: tracking_number, shipping_provider_id|provider, estimated_delivery_at?
     *                                      · cancel: reason_code และ/หรือ reason, channel (web | app — ผู้เรียกใส่เอง ไม่รับจากผู้ใช้)
     *                                      · request_rider / boost_rider: package_size?, rider_bonus? (โบนัสรวมที่ต้องการ)
     * @return Order ออเดอร์ล่าสุดหลังทำ
     *
     * @throws ShopException
     */
    public function perform(Order $order, User $seller, string $action, array $data = []): Order
    {
        $sellerId = (int) $seller->id;

        if ($this->sellerItems($order, $sellerId)->isEmpty()) {
            throw ShopException::make(ShopException::ORDER_NOT_FOUND, 'ไม่พบคำสั่งซื้อ', 404);
        }

        // ร้านที่ถูกระงับ/ปิด ทำรายการกับออเดอร์ไม่ได้ (ส่งของ/ยืนยันส่งถึง = เริ่มนับวันปล่อยเงิน)
        // ด่านเดียวกันทั้งเว็บและแอป — กันช่องทางที่ข้าม middleware
        // ร้านปัจจุบันตัวเดียวกับ SellerPanelGate (ร้านล่าสุด)
        $store = VendorStore::currentFor($sellerId);
        if ($store && $store->isBlockedFromSelling()) {
            throw ShopException::make(ShopException::STORE_SUSPENDED, 'ร้านค้าของคุณถูกระงับการใช้งาน จึงจัดการคำสั่งซื้อไม่ได้ กรุณาติดต่อเจ้าหน้าที่', 403);
        }

        if (! in_array($action, $this->allowedActions($order, $sellerId), true)) {
            throw ShopException::make(
                ShopException::ACTION_NOT_ALLOWED,
                $this->notAllowedMessage($order, $action),
                409,
                ['allowed_actions' => $this->allowedActions($order, $sellerId)]
            );
        }

        $updated = match ($action) {
            'confirm' => $this->confirm($order, $sellerId),
            'request_rider' => $this->requestRider($order, $sellerId, $data),
            'boost_rider' => $this->boostRider($order, $seller, $data),
            'ship' => $this->ship($order, $sellerId, $data),
            'deliver' => $this->deliver($order, $sellerId),
            'pickup_ready' => $this->pickupReady($order, $sellerId),
            'pickup_complete' => $this->pickupComplete($order, $sellerId, (string) ($data['code'] ?? '')),
            'cancel' => $this->cancel($order, $sellerId, $data),
        };

        // ร้านเริ่มทำออเดอร์ที่เคยปล่อยไว้ไม่กดรับ → จดว่ารับช้าไปกี่นาที (ให้แอดมินเห็นประกอบการพิจารณา)
        if ($action !== 'cancel') {
            app(ShopOrderCaseService::class)->markAccepted($updated, $sellerId);
        }

        return $updated;
    }

    /**
     * 🏪 ร้านเตรียมของเสร็จ → พร้อมให้ผู้ซื้อมารับที่ร้าน (ผู้ซื้อได้แจ้งเตือนจากประวัติ/สถานะ)
     * 📦 ส่งของด่วน → ผู้ซื้อเรียกคนส่งของได้แล้ว
     */
    private function pickupReady(Order $order, int $sellerId): Order
    {
        $updated = DB::transaction(function () use ($order, $sellerId) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->pickup_ready_at !== null) {
                return [$locked->fresh(), false];
            }

            OrderItem::where('order_id', $locked->id)
                ->where('seller_id', $sellerId)
                ->where('status', 'pending')
                ->update(['status' => 'processing']);

            $locked->pickup_ready_at = now();
            if (in_array($locked->status, ['pending', 'paid'], true)) {
                $locked->status = 'processing';
            }
            // แจ้งผู้ซื้อเองครั้งเดียวด้านล่าง ("พร้อมให้รับ") ไม่ให้ซ้ำกับ "ร้านยืนยันแล้ว"
            $locked->suppressStatusNotification = true;
            $locked->save();

            $express = $locked->isExpressDelivery();
            OrderTrackingHistory::createEntry($locked, 'ready_for_pickup', $express ? 'ร้านเตรียมของเสร็จแล้ว' : 'สินค้าพร้อมให้รับที่ร้านแล้ว', [
                'description' => $express ? 'ผู้ซื้อเรียกคนส่งของมารับที่ร้านได้เลย' : 'เปิดรหัสรับของในแอปแล้วยื่นให้ร้านสแกนเมื่อไปถึงร้าน',
                'created_by' => $sellerId,
                'created_by_type' => 'seller',
                'meta_data' => ['seller_id' => $sellerId],
            ]);

            return [$locked->fresh(), true];
        });

        [$fresh, $changed] = $updated;

        if ($changed) {
            // กล่องแจ้งเตือนในแอป + Expo push (ไม่ใช้ LINE push) · notifier ไม่โยน exception
            app(ShopOrderNotifier::class)->notifyBuyer($fresh, $fresh->isExpressDelivery() ? 'ready_to_call' : 'ready_for_pickup');
        }

        return $fresh;
    }

    /**
     * 🏪 ผู้ซื้อมารับที่ร้าน: ร้านสแกน QR หรือกรอกรหัส 6 หลักของผู้ซื้อ → ส่งมอบสำเร็จ ออเดอร์จบ
     *
     * - รหัสถูก → สินค้า "ส่งถึงแล้ว" → OrderObserver แบ่ง GP/จ่ายเงินคืน + ตั้งเวลาปล่อยเงินร้าน (รับที่ร้าน = พร้อมทันที)
     *   → ออเดอร์ completed → ปล่อยเงินเข้ากระเป๋าร้านทันทีหลัง commit
     * - รหัสผิด → นับครั้ง ครบ 5 ครั้งล็อก 10 นาที (กันร้านเดารหัสเพื่อปิดออเดอร์เองโดยผู้ซื้อไม่ได้มารับ)
     * - 📦 ส่งของด่วน: รหัสของคนส่งถูก → ออเดอร์ "จัดส่งแล้ว" (ยังไม่จบ เงินร้านรอผู้ซื้อยืนยัน)
     *   ไม่มีคนส่งรับงานอยู่ = ผู้ซื้อมารับเอง → "ส่งถึงแล้ว" รอผู้ซื้อยืนยัน
     *
     * @throws ShopException
     */
    private function pickupComplete(Order $order, int $sellerId, string $code): Order
    {
        $code = $this->normalizePickupCode($code, (int) $order->id);
        if ($code === '') {
            throw ShopException::make(ShopException::PICKUP_CODE_INVALID, 'กรุณาสแกน QR หรือกรอกรหัสรับของ 6 หลักของลูกค้า', 422);
        }

        // ผิด = นับครั้งแล้ว commit (ห้ามโยนในทรานแซกชันเดียวกัน ไม่งั้นตัวนับถูก rollback)
        $outcome = DB::transaction(function () use ($order, $sellerId, $code) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->store_picked_up_at !== null && ($locked->status === 'completed' || $locked->isExpressDelivery())) {
                return ['done', $locked->fresh(), 0];
            }

            if (! $this->canHandOver($locked)) {
                return ['not_allowed', $locked, 0];
            }

            if ($locked->pickup_code_locked_until !== null && $locked->pickup_code_locked_until->isFuture()) {
                return ['locked', $locked, 0];
            }

            $expected = (string) $locked->pickup_code;
            if ($expected === '' || ! hash_equals($expected, $code)) {
                $attempts = (int) $locked->pickup_code_attempts + 1;
                $lock = $attempts >= self::PICKUP_CODE_MAX_ATTEMPTS;
                Order::whereKey($locked->id)->update([
                    'pickup_code_attempts' => $lock ? 0 : $attempts,
                    'pickup_code_locked_until' => $lock ? now()->addMinutes(self::PICKUP_CODE_LOCK_MINUTES) : null,
                ]);

                return [$lock ? 'locked' : 'wrong', $locked, max(0, self::PICKUP_CODE_MAX_ATTEMPTS - $attempts)];
            }

            if ($locked->isExpressDelivery()) {
                return ['handed_over', ...$this->handToCourier($locked, $sellerId)];
            }

            OrderItem::where('order_id', $locked->id)
                ->whereIn('status', ['pending', 'processing'])
                ->update(['status' => 'delivered']);

            $locked->forceFill([
                'pickup_code_attempts' => 0,
                'pickup_code_locked_until' => null,
                'store_picked_up_at' => now(),
                'pickup_ready_at' => $locked->pickup_ready_at ?? now(),
            ]);

            OrderTrackingHistory::createEntry($locked, 'picked_up', 'ลูกค้ารับสินค้าที่ร้านแล้ว', [
                'description' => $locked->isCashAtShop()
                    ? 'ร้านยืนยันรหัสรับของถูกต้อง และรับเงินสด '.number_format((float) $locked->total_amount, 2).' บาทแล้ว'
                    : 'ร้านยืนยันรหัสรับของของลูกค้าถูกต้อง',
                'created_by' => $sellerId,
                'created_by_type' => 'seller',
                'meta_data' => ['seller_id' => $sellerId],
            ]);

            // ส่งถึงแล้ว (Observer: GP/เงินคืน/ตั้งเวลาปล่อยเงิน) → จบออเดอร์ทันที (ผู้ซื้อรับของต่อหน้าร้านแล้ว)
            // ข้อความ "ส่งถึงแล้ว กดยืนยันรับ" ไม่ตรงกับรับที่ร้าน → ปิด แล้วแจ้ง "รับสินค้าแล้ว" ครั้งเดียวหลัง commit
            $locked->suppressStatusNotification = true;
            $locked->markAsDelivered();
            $locked->markAsCompleted();

            return ['completed', $locked->fresh(), 0];
        });

        [$state, $fresh, $left] = $outcome;

        // ผู้ซื้อมารับเองระหว่างที่ระบบยังหาคนส่งอยู่ → ปิดงานนั้น คืนค่าเรียก (นอกทรานแซกชันของออเดอร์)
        if ($state === 'handed_over' && $left instanceof \App\Models\ServiceBooking) {
            app(ExpressDeliveryService::class)->closeUnusedCall($left);
        }

        return match ($state) {
            'completed' => $this->afterStorePickup($fresh),
            'handed_over' => $fresh,
            'done' => $fresh,
            'locked' => throw ShopException::make(
                ShopException::PICKUP_CODE_INVALID,
                'กรอกรหัสผิดหลายครั้ง ระบบล็อกไว้ '.self::PICKUP_CODE_LOCK_MINUTES.' นาที กรุณาให้ลูกค้าเปิด QR ใหม่แล้วลองอีกครั้ง',
                429
            ),
            'wrong' => throw ShopException::make(
                ShopException::PICKUP_CODE_INVALID,
                "รหัสรับของไม่ถูกต้อง (ลองได้อีก {$left} ครั้ง)",
                422,
                ['attempts_left' => $left]
            ),
            default => throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'คำสั่งซื้อนี้ยังส่งมอบที่ร้านไม่ได้', 409),
        };
    }

    /**
     * 📦 ส่งของด่วน: รหัสถูกต้อง → ของออกจากร้าน (อยู่ในทรานแซกชันที่ล็อกออเดอร์แล้ว)
     *
     * @return array{0: Order, 1: \App\Models\ServiceBooking|null} ออเดอร์ล่าสุด + งานเรียกคนส่งที่ไม่ได้ใช้
     */
    private function handToCourier(Order $locked, int $sellerId): array
    {
        $locked->forceFill([
            'pickup_code_attempts' => 0,
            'pickup_code_locked_until' => null,
            'store_picked_up_at' => now(),
            'pickup_ready_at' => $locked->pickup_ready_at ?? now(),
            'status' => 'shipped',
            'shipped_at' => now(),
        ]);
        $locked->suppressStatusNotification = true;
        $locked->save();
        OrderItem::where('order_id', $locked->id)
            ->whereIn('status', ['pending', 'processing'])
            ->update(['status' => 'shipped']);

        $unused = app(ExpressDeliveryService::class)->handedOver($locked);
        $byCourier = $locked->courierBookings()->where('status', 'in_progress')->exists();

        OrderTrackingHistory::createEntry($locked, $byCourier ? 'shipped' : 'picked_up', $byCourier ? 'คนส่งรับของจากร้านแล้ว' : 'รับของที่ร้านแล้ว', [
            'description' => $byCourier ? 'กำลังนำของไปส่งให้ผู้ซื้อ' : 'ร้านยืนยันรหัสรับของของผู้ซื้อถูกต้อง',
            'created_by' => $sellerId,
            'created_by_type' => 'seller',
            'meta_data' => ['seller_id' => $sellerId],
        ]);

        if (! $byCourier) {
            $locked->markAsDelivered();
        }
        app(ShopOrderNotifier::class)->notifyBuyer($locked, $byCourier ? 'courier_picked_up' : 'collected_express');

        return [$locked->fresh(), $unused];
    }

    /**
     * 🏪 หลังส่งมอบที่ร้าน (นอกทรานแซกชัน): ปล่อยเงินร้านทันที — ล้ม = cron earnings:release-pending เก็บตกให้
     */
    private function afterStorePickup(Order $order): Order
    {
        try {
            // 💵 เงินสดอยู่กับร้านแล้ว ไม่มีเงินในระบบให้ปล่อย
            if (! $order->isCashAtShop()) {
                app(SellerPayoutService::class)->releaseStorePickupOrder($order);
            }
        } catch (\Throwable $e) {
            Log::warning('Store pickup payout release failed, cron will retry', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        app(ShopOrderNotifier::class)->notifyBuyer($order, 'picked_up');

        return $order->fresh() ?? $order;
    }

    /**
     * 🏪 รหัสจาก QR (tp-pickup:{order_id}:{code}) หรือที่ร้านพิมพ์เอง → เหลือแต่ตัวเลข 6 หลัก
     * QR ของออเดอร์อื่น = ไม่รับ (คืนค่าว่าง)
     */
    private function normalizePickupCode(string $raw, int $orderId): string
    {
        $raw = trim($raw);
        if (str_starts_with($raw, 'tp-pickup:')) {
            return preg_match('/^tp-pickup:(\d+):(\d{6})$/', $raw, $m) && (int) $m[1] === $orderId ? $m[2] : '';
        }

        $digits = (string) preg_replace('/\D/', '', $raw);

        return strlen($digits) === 6 ? $digits : '';
    }

    /**
     * ร้านยืนยันรับออเดอร์ → กำลังเตรียมสินค้า
     */
    private function confirm(Order $order, int $sellerId): Order
    {
        return DB::transaction(function () use ($order, $sellerId) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureNotEnded($locked, 'confirm');

            OrderItem::where('order_id', $locked->id)
                ->where('seller_id', $sellerId)
                ->where('status', 'pending')
                ->update(['status' => 'processing']);

            if (in_array($locked->status, ['pending', 'paid'], true)) {
                $locked->status = 'processing';
                $locked->save();
            }

            OrderTrackingHistory::createEntry($locked, 'processing', 'ร้านยืนยันคำสั่งซื้อแล้ว', [
                'description' => 'กำลังเตรียมสินค้า',
                'created_by' => $sellerId,
                'created_by_type' => 'seller',
                'meta_data' => ['seller_id' => $sellerId],
            ]);

            return $locked->fresh();
        });
    }

    /**
     * เรียกไรเดอร์ของแพลตฟอร์มมารับของ
     *
     * @throws ShopException เมื่อระบบไรเดอร์ปฏิเสธ (นอกพื้นที่, พิกัดไม่ครบ, COD เกินวงเงิน)
     */
    private function requestRider(Order $order, int $sellerId, array $data = []): Order
    {
        // 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์ที่ว่างอยู่ไว้แล้ว → ร้านเลือกไรเดอร์คนอื่นไม่ได้ (สิทธิ์ลูกค้าเหนือกว่าร้าน)
        //    ตอบรหัส CUSTOMER_RIDER_LOCKED (409) ตรงๆ ให้แอป/เว็บรู้ว่าต้องเรียกแบบไม่เลือกไรเดอร์
        try {
            app(\App\Services\Rider\CustomerRiderLockService::class)->assertShopPickAllowed($order, self::riderPickOptions($data, $sellerId));
        } catch (RiderJobException $e) {
            throw ShopException::make($e->errorCode, $e->getMessage(), $e->httpStatus, $e->context);
        }

        try {
            // ขนาดของ + โบนัสที่ร้านเลือก → ล็อกลงออเดอร์ก่อนสร้างงาน (งานคัดลอกไปให้ไรเดอร์เห็น)
            //   สร้างงานไม่สำเร็จ = คืนค่าเดิม (prepareThen)
            [$size, $bonus] = RiderSenderBoostService::inputFrom($data);
            $job = $this->boost->prepareThen(
                $order,
                $size,
                $bonus,
                fn () => $this->dispatch->createJobForSource($order, 'shop_delivery', self::riderPickOptions($data, $sellerId)),
                RiderSenderBoostService::weightFrom($data), // ⚖️ น้ำหนักที่ร้านกรอก → บังคับค่าของหนัก (2026-12-20)
            );
        } catch (RiderJobException $e) {
            // context (เช่น required_bonus ของค่าของหนัก) ส่งกลับให้แอปเติมโบนัสขั้นต่ำได้
            throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, $e->getMessage(), 422, ['rider_code' => $e->errorCode] + $e->context);
        }

        return DB::transaction(function () use ($order, $sellerId, $job, $data) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            OrderItem::where('order_id', $locked->id)
                ->where('seller_id', $sellerId)
                ->where('status', 'pending')
                ->update(['status' => 'processing']);

            if (in_array($locked->status, ['pending', 'paid'], true)) {
                $locked->status = 'processing';
                $locked->save();
            }

            // ร้านเลือกไรเดอร์เองสำเร็จ = งานล็อกให้ไรเดอร์คนนั้นก่อน · ไม่ว่าง = ยิงหาทุกคนใกล้ร้านแทน
            $pickedRider = $job->dispatch_type === 'locked' && $job->preferred_by_role === 'store';
            // 💛 ผู้ซื้อล็อกเรียกไรเดอร์คนโปรดไว้แล้ว → สิทธิ์ผู้ซื้อมาก่อน (applyStorePick ไม่ทับ) ไม่ใช่ "ไรเดอร์ที่ร้านเลือกไม่ว่าง"
            $buyerLocked = $job->dispatch_type === 'locked' && $job->preferred_by_role !== 'store';
            $wantedRider = ($data['rider_pick'] ?? null) === 'rider';
            OrderTrackingHistory::createEntry($locked, 'rider_requested', 'ร้านเรียกไรเดอร์แล้ว', [
                'description' => $buyerLocked
                    ? 'ลูกค้าเลือกไรเดอร์คนโปรดไว้แล้ว ระบบส่งงานให้ไรเดอร์คนนั้นก่อน ถ้าไม่รับทันเวลาจะหาไรเดอร์ใกล้ร้านต่อให้'
                    : ($pickedRider
                        ? 'ส่งงานให้ไรเดอร์ที่ร้านเลือกรับก่อน ถ้าไม่รับทันเวลาระบบจะหาไรเดอร์ใกล้ร้านต่อให้'
                        : ($wantedRider ? 'ไรเดอร์ที่เลือกไม่ว่างตอนนี้ ระบบจึงแจ้งไรเดอร์ว่างใกล้ร้านทุกคนแทน' : 'กำลังหาไรเดอร์ใกล้ร้าน')),
                'created_by' => $sellerId,
                'created_by_type' => 'seller',
                'meta_data' => ['rider_job_id' => $job->id, 'seller_id' => $sellerId],
            ]);

            return $locked->fresh();
        });
    }

    /**
     * ตัวเลือกวิธีเรียกไรเดอร์ของร้าน → options ของ RiderDispatchService::createJobForSource
     *
     * @param  array<string, mixed>  $data  rider_pick (nearby|rider), pick_rider_id
     * @return array{pick?: string, rider_id?: int|null, by_user_id?: int|null}
     */
    public static function riderPickOptions(array $data, int $sellerId): array
    {
        $pick = $data['rider_pick'] ?? null;
        if (! in_array($pick, ['nearby', 'rider'], true)) {
            return [];
        }

        return [
            'pick' => $pick,
            'rider_id' => $pick === 'rider' && is_numeric($data['pick_rider_id'] ?? null) ? (int) $data['pick_rider_id'] : null,
            'by_user_id' => $sellerId,
        ];
    }

    /**
     * ร้านเพิ่มโบนัส/เปลี่ยนขนาดของ ระหว่างที่งานยังรอไรเดอร์ → ระบบกระจายงานใหม่ด้วยรายได้ใหม่
     *
     * @param  array<string, mixed>  $data  package_size?, rider_bonus?
     */
    private function boostRider(Order $order, User $seller, array $data): Order
    {
        $job = $order->activeRiderJob();
        if (! $job) {
            throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'ออเดอร์นี้ยังไม่ได้เรียกไรเดอร์', 409);
        }

        [$size, $bonus] = RiderSenderBoostService::inputFrom($data);

        try {
            $this->boost->boost($job, $seller, $size, $bonus);
        } catch (RiderJobException $e) {
            throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, $e->getMessage(), $e->httpStatus, ['rider_code' => $e->errorCode] + $e->context);
        }

        return $order->fresh() ?? $order;
    }

    /**
     * ตัวเลือกขนาดของ/โบนัสสำหรับหน้าออเดอร์ของร้าน (ก่อนเรียกไรเดอร์ และระหว่างรอไรเดอร์)
     *
     * @return array<string, mixed>
     */
    public function riderBoostOptions(Order $order): array
    {
        $job = $order->activeRiderJob();

        return $this->boost->optionsFor($order, $job);
    }

    /**
     * บันทึกเลขพัสดุ → สินค้าของร้านนี้ "จัดส่งแล้ว"
     *
     * @param  array<string, mixed>  $data
     */
    private function ship(Order $order, int $sellerId, array $data): Order
    {
        $tracking = trim((string) ($data['tracking_number'] ?? ''));
        if ($tracking === '') {
            throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'กรุณากรอกหมายเลขพัสดุ', 422);
        }

        $provider = null;
        if (! empty($data['shipping_provider_id'])) {
            $provider = ShippingProvider::find((int) $data['shipping_provider_id']);
            if (! $provider) {
                throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'ไม่พบบริษัทขนส่งที่เลือก', 422);
            }
        }
        $providerName = $provider?->name ?? trim((string) ($data['provider'] ?? ''));
        if ($providerName === '') {
            throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'กรุณาเลือกบริษัทขนส่ง', 422);
        }

        return DB::transaction(function () use ($order, $sellerId, $tracking, $provider, $providerName, $data) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureStillAllowed($locked, $sellerId, 'ship');

            OrderItem::where('order_id', $locked->id)
                ->where('seller_id', $sellerId)
                ->whereIn('status', ['pending', 'processing'])
                ->update(['status' => 'shipped']);

            // ออเดอร์ร้านเดียว (หรือทุกร้านส่งครบแล้ว) → สถานะ/เลขพัสดุระดับออเดอร์
            $allShipped = ! OrderItem::where('order_id', $locked->id)
                ->whereIn('status', ['pending', 'processing'])
                ->exists();

            if (! $locked->isMultiSeller()) {
                $locked->tracking_number = $tracking;
                $locked->shipping_provider = $providerName;
                $locked->shipping_provider_id = $provider?->id;
                if (! empty($data['estimated_delivery_at'])) {
                    $locked->estimated_delivery_at = $data['estimated_delivery_at'];
                }
            }

            if ($allShipped && ! in_array($locked->status, ['shipped', 'delivered'], true)) {
                $locked->status = 'shipped';
                $locked->shipped_at = $locked->shipped_at ?? now();
            }

            if ($locked->isDirty()) {
                $locked->save();
            }

            OrderTrackingHistory::createEntry($locked, 'shipped', 'จัดส่งสินค้าแล้ว', [
                'description' => "หมายเลขพัสดุ: {$tracking} ({$providerName})",
                'tracking_number' => $tracking,
                'shipping_provider' => $providerName,
                'created_by' => $sellerId,
                'created_by_type' => 'seller',
                'meta_data' => ['seller_id' => $sellerId, 'shipping_provider_id' => $provider?->id],
            ]);

            return $locked->fresh();
        });
    }

    /**
     * ร้านยืนยันว่าพัสดุส่งถึงแล้ว (ส่งพัสดุเท่านั้น — ไรเดอร์อัปเดตเองอัตโนมัติ)
     */
    private function deliver(Order $order, int $sellerId): Order
    {
        return DB::transaction(function () use ($order, $sellerId) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureStillAllowed($locked, $sellerId, 'deliver');

            OrderItem::where('order_id', $locked->id)
                ->where('seller_id', $sellerId)
                ->where('status', 'shipped')
                ->update(['status' => 'delivered']);

            $allDelivered = ! OrderItem::where('order_id', $locked->id)
                ->whereIn('status', ['pending', 'processing', 'shipped'])
                ->exists();

            OrderTrackingHistory::createEntry($locked, 'delivered', 'ร้านยืนยันว่าสินค้าส่งถึงแล้ว', [
                'created_by' => $sellerId,
                'created_by_type' => 'seller',
                'meta_data' => ['seller_id' => $sellerId],
            ]);

            if ($allDelivered && $locked->status !== 'delivered') {
                $locked->markAsDelivered();
            }

            return $locked->fresh();
        });
    }

    /**
     * ร้านยกเลิก (สินค้าหมด/ส่งไม่ได้) → คืนเงินผู้ซื้อถ้าจ่ายแล้ว + คืนสต็อก
     *
     * ต้องมีเหตุผลเสมอ · ออเดอร์ที่จ่ายเงินแล้วเปิดเรื่องให้แอดมินพิจารณาในธุรกรรมเดียวกัน (ShopOrderCaseService)
     *
     * @param  array<string, mixed>  $data  reason_code?, reason?, channel?
     */
    private function cancel(Order $order, int $sellerId, array $data): Order
    {
        $reason = ShopDeclineReasons::resolve(
            isset($data['reason_code']) ? (string) $data['reason_code'] : null,
            isset($data['reason']) ? (string) $data['reason'] : null
        );
        if ($reason['error'] !== null) {
            throw ShopException::make('VALIDATION_ERROR', $reason['error'], 422);
        }

        return DB::transaction(function () use ($order, $sellerId, $reason, $data) {
            // ตรวจซ้ำหลังล็อกแถว: ร้านกดส่งของ/ลูกค้ากดยกเลิก/กดปุ่มนี้ซ้ำพร้อมกัน → ใช้สถานะล่าสุดเท่านั้น
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureStillAllowed($locked, $sellerId, 'cancel');

            $wasPaid = $locked->isPaid();
            $accepted = $this->sellerItems($locked, $sellerId)->contains(fn (OrderItem $item) => $item->status !== 'pending');

            $result = $locked->cancel(self::CANCEL_PREFIX.mb_substr($reason['display'], 0, 450), null, 'seller', $sellerId);

            if ($wasPaid && ! $result['already']) {
                app(ShopOrderCaseService::class)->recordOrderDecline($locked, $sellerId, $accepted, $reason, (string) ($data['channel'] ?? ''));
            }

            return $locked->fresh();
        }, TransactionGuard::ATTEMPTS);
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * รายการสินค้าของร้านนี้ในออเดอร์
     *
     * @return \Illuminate\Support\Collection<int, OrderItem>
     */
    public function sellerItems(Order $order, int $sellerId)
    {
        $items = $order->relationLoaded('items') ? $order->items : $order->items()->get();

        return $items->filter(fn (OrderItem $item) => (int) $item->seller_id === $sellerId)->values();
    }

    /**
     * ตรวจซ้ำบนแถวออเดอร์ที่ล็อกแล้วว่ายังทำ action นี้ได้อยู่
     *
     * 🐛 แก้ 2026-12-18: perform() ตรวจ allowedActions บนออเดอร์ที่ยังไม่ล็อก — ถ้าออเดอร์ถูกยกเลิก/คืนเงิน
     *    แทรกเข้ามาก่อนได้ล็อก ship()/deliver() จะตั้งสถานะจาก cancelled/refunded กลับเป็น shipped/delivered
     *    (ไม่เหลือสินค้า pending/processing → เข้าใจว่า "ส่งครบแล้ว") ทั้งที่คืนเงินลูกค้าไปแล้ว
     *
     * @throws ShopException
     */
    private function ensureStillAllowed(Order $locked, int $sellerId, string $action): void
    {
        $this->ensureNotEnded($locked, $action);

        $allowed = $this->allowedActions($locked, $sellerId);
        if (! in_array($action, $allowed, true)) {
            throw ShopException::make(
                ShopException::ACTION_NOT_ALLOWED,
                $this->notAllowedMessage($locked, $action),
                409,
                ['allowed_actions' => $allowed]
            );
        }
    }

    /**
     * ออเดอร์ (แถวที่ล็อกแล้ว) จบไปแล้ว = ยกเลิก/คืนเงิน/เสร็จสมบูรณ์ → ทำรายการต่อไม่ได้
     *
     * @throws ShopException
     */
    private function ensureNotEnded(Order $locked, string $action): void
    {
        if (in_array($locked->status, Order::TERMINAL_STATUSES, true)) {
            throw ShopException::make(
                ShopException::ACTION_NOT_ALLOWED,
                $this->notAllowedMessage($locked, $action),
                409,
                ['allowed_actions' => []]
            );
        }
    }

    /**
     * เหตุผลที่ปุ่ม "เรียกไรเดอร์" ไม่ขึ้นทั้งที่ถึงขั้นเรียกไรเดอร์แล้ว (ตั้งค่าร้านไม่พร้อม) · null = ไม่ติดเรื่องนี้
     *
     * allowedActions() ซ่อนปุ่มเงียบๆ เมื่อร้านปิดส่งด้วยไรเดอร์/ยังไม่ปักหมุดจุดรับของ/ร้านถูกระงับ
     * → แอปเหลือแค่ปุ่มยกเลิกและไม่มีคำอธิบาย · ส่งเหตุผลไปให้ร้านรู้ว่าต้องแก้ตรงไหน
     */
    public function riderRequestBlockedReason(Order $order, int $sellerId): ?string
    {
        if (! $order->isRiderDelivery()
            || ! in_array($order->status, ['pending', 'paid', 'processing'], true)
            || ! $order->isReadyForFulfilment()
            || $this->sellerItems($order, $sellerId)->isEmpty()
            || $order->activeRiderJob() !== null) {
            return null;
        }

        $store = $order->resolveStore();
        if ($store === null) {
            return 'ไม่พบร้านของออเดอร์นี้ จึงเรียกไรเดอร์ไม่ได้ กรุณาติดต่อแอดมิน';
        }
        if ($store->canUseRiderDelivery()) {
            return null;
        }
        if (! (bool) $store->rider_delivery_enabled) {
            return 'ร้านปิดตัวเลือก "ส่งด้วยไรเดอร์" อยู่ เปิดได้ที่ตั้งค่าร้าน แล้วกลับมากดเรียกไรเดอร์';
        }
        if (! $store->hasPickupLocation()) {
            return 'ร้านยังไม่ได้ปักหมุดจุดรับของ ปักหมุดได้ที่ตั้งค่าร้าน แล้วกลับมากดเรียกไรเดอร์';
        }

        return 'ร้านถูกปิดหรือระงับอยู่ จึงเรียกไรเดอร์ไม่ได้ กรุณาติดต่อแอดมิน';
    }

    private function storeCanDispatch(Order $order): bool
    {
        $store = $order->resolveStore();

        return $store !== null && $store->canUseRiderDelivery();
    }

    private function notAllowedMessage(Order $order, string $action): string
    {
        if (in_array($order->status, Order::TERMINAL_STATUSES, true)) {
            return 'คำสั่งซื้อนี้จบไปแล้ว ทำรายการนี้ไม่ได้';
        }

        if (in_array($action, ['confirm', 'ship', 'request_rider'], true) && ! $order->isReadyForFulfilment()) {
            return 'คำสั่งซื้อนี้ยังไม่ได้ชำระเงิน รอลูกค้าชำระก่อน';
        }

        // 🏪 รับที่ร้าน
        if ($order->isStorePickup() && in_array($action, ['ship', 'deliver', 'request_rider'], true)) {
            return 'ลูกค้าเลือกมารับสินค้าที่ร้าน ไม่ต้องจัดส่ง เมื่อลูกค้ามาถึงให้สแกน QR หรือกรอกรหัสรับของของลูกค้า';
        }
        // 📦 ส่งของด่วน
        if ($order->isExpressDelivery() && in_array($action, ['ship', 'deliver', 'request_rider', 'boost_rider'], true)) {
            return 'คำสั่งซื้อนี้ส่งของด่วน เตรียมของเสร็จให้กด "ของพร้อมส่ง" ผู้ซื้อจะเรียกคนส่งของมารับ แล้วสแกนรหัสของคนส่งก่อนให้ของ';
        }
        if (in_array($action, ['pickup_ready', 'pickup_complete'], true)) {
            if (! Order::usesPickupCode($order->delivery_method)) {
                return 'คำสั่งซื้อนี้ไม่ได้เลือกรับสินค้าที่ร้าน';
            }
            if (! $order->isPaid() && ! $order->isCashAtShop()) {
                return 'คำสั่งซื้อนี้ยังไม่ได้ชำระเงิน รอลูกค้าชำระก่อน';
            }

            return $action === 'pickup_ready' ? 'แจ้งลูกค้าว่าของพร้อมไปแล้ว' : 'คำสั่งซื้อนี้ส่งมอบที่ร้านไม่ได้แล้ว';
        }

        return match ($action) {
            'request_rider' => ! $order->isRiderDelivery()
                ? 'ลูกค้าเลือกส่งพัสดุ ไม่ได้เลือกส่งด้วยไรเดอร์'
                : ($order->activeRiderJob() ? 'เรียกไรเดอร์ไปแล้ว' : 'ร้านยังไม่ได้เปิดส่งด้วยไรเดอร์หรือยังไม่ได้ตั้งจุดรับของ'),
            'ship' => $order->isRiderDelivery() ? 'ออเดอร์นี้ส่งด้วยไรเดอร์ กรุณากดเรียกไรเดอร์' : 'สินค้าของร้านถูกจัดส่งไปแล้ว',
            'deliver' => 'ยังไม่มีสินค้าที่จัดส่งแล้ว',
            'cancel' => $order->isMultiSeller()
                ? 'คำสั่งซื้อนี้มีสินค้าหลายร้าน กรุณาติดต่อแอดมินเพื่อยกเลิก'
                : 'ยกเลิกไม่ได้ เพราะสินค้าถูกจัดส่งแล้ว',
            'confirm' => 'ยืนยันคำสั่งซื้อไปแล้ว',
            'boost_rider' => $order->activeRiderJob()
                ? 'มีไรเดอร์รับงานแล้ว หรือออเดอร์นี้เพิ่มโบนัสไม่ได้'
                : 'ออเดอร์นี้ยังไม่ได้เรียกไรเดอร์',
            default => 'ทำรายการนี้ไม่ได้',
        };
    }

    /**
     * ออเดอร์ที่รอร้านจัดส่ง: จ่ายแล้วหรือเก็บเงินปลายทาง และยังไม่มีเลขพัสดุ (ใช้ทั้งแดชบอร์ดร้านและรายงานเช้า)
     *
     * @return \Illuminate\Database\Eloquent\Builder<Order>
     */
    public static function waitingToShip(int $sellerId): \Illuminate\Database\Eloquent\Builder
    {
        return Order::whereHas('items', fn ($q) => $q->where('seller_id', $sellerId))
            ->where(fn ($q) => $q->where('payment_status', 'paid')
                ->orWhere(fn ($cod) => $cod->where('payment_method', \App\Support\Shop\PaymentMethod::COD)->where('payment_status', 'pending')))
            ->whereIn('status', ['pending', 'paid', 'processing'])
            ->whereNull('tracking_number');
    }

    /**
     * กรองเฉพาะออเดอร์ที่มีข้อความ "จากลูกค้า" ที่ร้านยังไม่อ่าน
     *
     * orders.has_unread_messages เป็นธงรวมสองฝั่ง (ข้อความร้านที่ลูกค้ายังไม่เปิดก็เป็น true) → ใช้บอกงานค้างของร้านไม่ได้
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Order>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Order>
     */
    public static function whereCustomerUnread($query)
    {
        return $query->whereHas('unreadMessages', fn ($q) => $q->where('sender_type', 'customer'));
    }

    /**
     * จำนวนข้อความจากลูกค้าที่ร้านยังไม่อ่าน ต่อออเดอร์ → $order->unread_customer_messages_count (ชื่อเดียวกับ API แอป)
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Order>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Order>
     */
    public static function withCustomerUnreadCount($query)
    {
        return $query->withCount(['unreadMessages as unread_customer_messages_count' => fn ($q) => $q->where('sender_type', 'customer')]);
    }

    /**
     * ยอดที่ร้านได้รับจริงของออเดอร์ (สูตรเดียวกับแอปและการแบ่งเงินจริง) — คำนวณไม่ได้ = null ไม่ให้หน้าออเดอร์พัง
     *
     * @return array<string, mixed>|null
     */
    public function payoutFor(Order $order, int $sellerId): ?array
    {
        try {
            return app(\App\Services\OrderDistributionService::class)->sellerPayoutFor($order, $sellerId);
        } catch (\Throwable $e) {
            Log::warning('Seller order payout preview failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * ยอดที่ร้านได้รับของหลายออเดอร์ (หน้ารายการ)
     *
     * แบ่งเงินแล้ว = อ่านแถวรายได้ทีเดียวทั้งหน้า · ยังไม่แบ่ง (ไรเดอร์ยังไม่ส่งมอบ/ยังไม่จ่าย) = ประมาณการทีละออเดอร์ · ยกเลิก/คืนเงิน = null
     *
     * @param  iterable<Order>  $orders
     * @return array<int, array{net: float, final: bool}|null>
     */
    public function payoutsFor(iterable $orders, int $sellerId): array
    {
        $orders = collect($orders);

        $ledgers = \App\Models\EarningsLedger::query()
            ->where('source_type', 'Order')
            ->whereIn('source_id', $orders->pluck('id'))
            ->where('user_id', $sellerId)
            ->where('earning_type', \App\Models\EarningsLedger::TYPE_SELLER_SALE)
            ->where('status', '!=', \App\Models\EarningsLedger::STATUS_CANCELLED)
            ->orderBy('id')
            ->pluck('net_amount', 'source_id'); // แถวล่าสุดชนะ (ลำดับเดียวกับ sellerPayoutFor)

        $out = [];
        foreach ($orders as $order) {
            $id = (int) $order->id;

            if (in_array($order->status, ['cancelled', 'refunded'], true)) {
                $out[$id] = null;
            } elseif ($ledgers->has($id)) {
                $out[$id] = ['net' => round((float) $ledgers->get($id), 2), 'final' => true];
            } else {
                $payout = $this->payoutFor($order, $sellerId);
                $out[$id] = $payout ? ['net' => (float) $payout['net_payout'], 'final' => (bool) $payout['final']] : null;
            }
        }

        return $out;
    }

    /**
     * สรุปงานของร้าน (หน้าแรกฝั่งร้านในแอป)
     *
     * @return array<string, mixed>
     */
    public function summary(User $seller): array
    {
        $sellerId = (int) $seller->id;
        $base = fn () => Order::forSeller($sellerId);

        $toConfirm = $base()->whereIn('status', ['pending', 'paid'])
            ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('payment_method', 'cod'))
            ->count();
        $toShip = $base()->where('status', 'processing')->count();
        $shipping = $base()->where('status', 'shipped')->count();
        $awaitingPayment = $base()->where('status', 'pending')->where('payment_status', 'pending')
            ->where('payment_method', '!=', 'cod')->count();

        $paidItems = fn () => OrderItem::where('seller_id', $sellerId)
            ->whereHas('order', fn ($q) => $q->where('payment_status', 'paid')->whereNotIn('status', ['cancelled', 'refunded']));

        // ร้านปัจจุบันตัวเดียวกับหน้าสินค้า/ตั้งค่าร้าน (เดิมหยิบร้านแรกสุด — คนที่มีร้านเก่าค้างเห็นข้อมูลผิดร้าน)
        $store = VendorStore::currentFor($sellerId);

        return [
            'store' => $store ? ShopPresenter::storeBrief($store) + [
                'status' => $store->status,
                'is_active' => (bool) $store->is_active,
                'has_pickup_location' => $store->hasPickupLocation(),
                'rider_delivery_enabled' => (bool) $store->rider_delivery_enabled,
            ] : null,
            'counts' => [
                'to_confirm' => $toConfirm,
                'to_ship' => $toShip,
                'shipping' => $shipping,
                'awaiting_payment' => $awaitingPayment,
                'rider_active' => RiderJob::query()
                    ->where('source_type', (new Order)->getMorphClass())
                    ->whereIn('source_id', $base()->select('id'))
                    ->whereIn('status', RiderJob::ACTIVE_STATUSES)
                    ->count(),
            ],
            'sales' => [
                'today' => round((float) $paidItems()->whereDate('created_at', today())->sum('total'), 2),
                'month' => round((float) $paidItems()->where('created_at', '>=', now()->startOfMonth())->sum('total'), 2),
                'month_net_earning' => round((float) $paidItems()->where('created_at', '>=', now()->startOfMonth())->sum('seller_earning'), 2),
                'month_gp' => round((float) $paidItems()->where('created_at', '>=', now()->startOfMonth())->sum('commission_amount'), 2),
            ],
        ];
    }
}
