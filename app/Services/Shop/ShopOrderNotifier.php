<?php

namespace App\Services\Shop;

use App\Models\Order;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Services\NotificationService;
use App\Support\Shop\PaymentMethod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * แจ้งเตือนของระบบร้านค้า (CC-08 / SHOP-12)
 *
 * - ผู้ขาย: มีออเดอร์ที่ต้องทำ (จ่ายแล้ว / COD) · ผู้ซื้อยกเลิก · ผู้ซื้อยืนยันรับของแล้ว
 * - ผู้ซื้อ: สถานะออเดอร์เปลี่ยน (ร้านยืนยัน, จัดส่ง, ส่งถึง, ยกเลิก, คืนเงิน, ชำระเงินสำเร็จ)
 *
 * ทุกแจ้งเตือนเขียนกล่องแจ้งเตือนในระบบผ่าน NotificationService::create ซึ่งส่งต่อเข้าแอป + Expo push ให้เอง
 * (App\Jobs\SendNotificationPush) → ที่นี่ไม่ยิง push ซ้ำ ❌ ห้ามใช้ LINE push (โควต้า 300/เดือน)
 * ผู้ขายได้อีเมลเพิ่มผ่าน NewOrderNotification (เข้าคิว)
 *
 * ห้ามโยน exception ออกไป — แจ้งเตือนล้มต้องไม่ทำให้ออเดอร์/การจ่ายเงินล้ม
 * ส่งหลัง commit เสมอ (2026-12-22) — ถ้าส่งกลาง transaction แล้วชนล็อก การจ่ายเงินทั้งก้อนหาย
 * หรือลองใหม่สำเร็จแต่ร้านไม่ได้รับแจ้ง เพราะคีย์กันซ้ำใน cache ไม่ได้ย้อนตามฐานข้อมูล
 */
class ShopOrderNotifier
{
    /** กันแจ้งผู้ขายซ้ำสำหรับออเดอร์+เหตุการณ์เดียวกัน (วินาที) */
    private const DEDUPE_TTL = 86400;

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * เรียกจาก Order::updated — ตัดสินใจเองว่าต้องแจ้งใคร
     */
    public function orderUpdated(Order $order): void
    {
        // ผู้เรียกจัดการแจ้งเตือนเอง (checkout, ไรเดอร์, ผู้ซื้อกดเอง)
        if ($order->suppressStatusNotification) {
            return;
        }

        // จ่ายเงินสำเร็จ (เช่น พร้อมเพย์ที่ระบบ SMS ยืนยัน) → ร้านมีงานต้องทำ + แจ้งผู้ซื้อ
        if ($order->wasChanged('payment_status') && $order->payment_status === 'paid' && ! $order->isCod()) {
            $this->notifySellers($order, 'paid');
            $this->notifyBuyer($order, 'paid');

            return;
        }

        if (! $order->wasChanged('status')) {
            return;
        }

        $event = match ($order->status) {
            'processing' => 'processing',
            'shipped' => 'shipped',
            'delivered' => 'delivered',
            'cancelled' => 'cancelled',
            'refunded' => 'refunded',
            default => null,
        };

        if ($event !== null) {
            $this->notifyBuyer($order, $event);
        }
    }

    /**
     * หลังสร้างออเดอร์ (commit แล้ว): แจ้งร้านเมื่อออเดอร์พร้อมให้ร้านทำ (จ่ายแล้วหรือ COD)
     * ผู้ซื้อได้กล่องแจ้งเตือนในแอป (ไม่ push เพราะกำลังอยู่ในแอป)
     */
    public function orderPlaced(Order $order): void
    {
        try {
            if ($order->isPaid() || $order->isCod()) {
                $this->notifySellers($order, 'new');
            }

            $buyer = $this->buyer($order);
            if ($buyer) {
                $pending = ! $order->isPaid() && ! $order->isCod();
                $this->notifications->create(
                    $buyer,
                    'shop_order',
                    $pending ? 'สร้างคำสั่งซื้อแล้ว รอชำระเงิน' : 'สั่งซื้อสำเร็จ',
                    $pending
                        ? "คำสั่งซื้อ #{$order->order_number} ยอด ".$this->money($order->total_amount).' บาท กรุณาชำระเงินภายในเวลาที่กำหนด'
                        : "คำสั่งซื้อ #{$order->order_number} ยอด ".$this->money($order->total_amount).' บาท ร้านได้รับออเดอร์แล้ว',
                    $this->buyerData($order, 'placed'),
                    url('/orders/'.$order->id),
                    'ดูคำสั่งซื้อ',
                    'low'
                );
            }
        } catch (\Throwable $e) {
            Log::warning('ShopOrderNotifier: orderPlaced failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ผู้ซื้อยกเลิกออเดอร์ที่ร้านต้องทำอยู่ → แจ้งร้านให้หยุดเตรียม/ส่ง
     */
    public function buyerCancelled(Order $order): void
    {
        $this->notifySellers($order, 'cancelled_by_buyer');
    }

    /**
     * แจ้งผู้ขายทุกคนในออเดอร์ (ครั้งเดียวต่อเหตุการณ์)
     *
     * @param  string  $kind  new | paid | cancelled_by_buyer | cancelled_no_rider | courier_accepted | courier_left | buyer_received
     *                        (ต่อท้ายด้วย ":อะไรก็ได้" = นับเป็นคนละครั้ง เช่น courier_accepted:{booking})
     */
    public function notifySellers(Order $order, string $kind): void
    {
        NotificationService::sendAfterCommit(fn () => $this->sendToSellers($order, $kind));
    }

    private function sendToSellers(Order $order, string $kind): void
    {
        try {
            // new กับ paid คือเหตุการณ์เดียวกันสำหรับร้าน ("มีออเดอร์ให้ทำ") → ใช้คีย์เดียวกัน
            $dedupeKind = in_array($kind, ['new', 'paid'], true) ? 'actionable' : $kind;
            $kind = \Illuminate\Support\Str::before($kind, ':');
            if (! Cache::add("shop:order:{$order->id}:sellers:{$dedupeKind}", 1, self::DEDUPE_TTL)) {
                return;
            }

            $sellerIds = $order->sellerIds();
            if ($sellerIds === []) {
                return;
            }

            [$title, $message] = match ($kind) {
                'cancelled_by_buyer' => [
                    'ลูกค้ายกเลิกคำสั่งซื้อ',
                    "คำสั่งซื้อ #{$order->order_number} ถูกลูกค้ายกเลิกแล้ว กรุณาหยุดเตรียม/จัดส่งสินค้า",
                ],
                // กติกาตัดเวลา (2026-10-13): หาไรเดอร์ไม่ได้ครบเวลา ระบบยกเลิก + คืนเงินผู้ซื้อ (ร้านไม่ได้เงิน)
                'cancelled_no_rider' => [
                    'ยกเลิกคำสั่งซื้อ: ไม่มีไรเดอร์รับงาน',
                    "คำสั่งซื้อ #{$order->order_number} ถูกระบบยกเลิกเพราะหาไรเดอร์ไม่ได้ตามเวลาที่กำหนด คืนเงินลูกค้าแล้ว กรุณาหยุดเตรียม/จัดส่งสินค้า",
                ],
                // ผู้ซื้อกดยืนยันรับของ → งานของร้านจบแล้ว
                'buyer_received' => [
                    'ลูกค้าได้รับของแล้ว',
                    "คำสั่งซื้อ #{$order->order_number} สำเร็จแล้ว ลูกค้ากดยืนยันรับสินค้าเรียบร้อย ดูยอดที่ร้านได้รับในหน้าคำสั่งซื้อ",
                ],
                // 📦 ส่งของด่วน
                'courier_accepted' => [
                    'มีคนส่งรับงานแล้ว',
                    "คนส่งของจะมารับคำสั่งซื้อ #{$order->order_number} ที่ร้าน สแกนรหัสของคนส่งก่อนให้ของทุกครั้ง",
                ],
                'courier_left' => [
                    'คนส่งคนเดิมไม่มารับแล้ว',
                    "คำสั่งซื้อ #{$order->order_number} กำลังหาคนส่งใหม่หรือรอผู้ซื้อเรียกอีกครั้ง เก็บของไว้ก่อน อย่าให้ของกับคนที่ไม่มีรหัส",
                ],
                default => [
                    'มีคำสั่งซื้อใหม่',
                    "คำสั่งซื้อ #{$order->order_number} ยอด ".$this->money($order->total_amount).' บาท'
                        .' · '.PaymentMethod::labelTh($order->payment_method)
                        .($order->isRiderDelivery() ? ' · ส่งด้วยไรเดอร์' : '')
                        .($order->isStorePickup() ? ' · ลูกค้ามารับที่ร้าน' : '')
                        .($order->isExpressDelivery() ? ' · ส่งของด่วน' : '')
                        .' กรุณายืนยันและเตรียมสินค้า',
                ],
            };

            foreach (User::whereIn('id', $sellerIds)->get() as $seller) {
                try {
                    $this->notifications->create(
                        $seller,
                        'shop_order',
                        $title,
                        $message,
                        [
                            'type' => 'shop_order',
                            'role' => 'seller',
                            'event' => $kind,
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                        ] + ($dedupeKind === 'actionable' ? ['voice' => 'seller_new_order'] : []),
                        url('/seller/orders/'.$order->id),
                        'ดูคำสั่งซื้อ',
                        // งานจบแล้ว ร้านไม่ต้องรีบทำอะไร
                        $kind === 'buyer_received' ? 'normal' : 'high'
                    );

                    // อีเมลแจ้งร้าน (เข้าคิว) เฉพาะออเดอร์ใหม่
                    if (in_array($kind, ['new', 'paid'], true) && $this->hasDeliverableEmail($seller)) {
                        $seller->notify(new NewOrderNotification($order, 'seller'));
                    }
                } catch (\Throwable $e) {
                    Log::warning('ShopOrderNotifier: notify seller failed', [
                        'order_id' => $order->id,
                        'seller_id' => $seller->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ShopOrderNotifier: notifySellers failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * แจ้งผู้ซื้อตามเหตุการณ์
     *
     * @param  string  $event  paid | processing | shipped | delivered | cancelled | refunded | ready_for_pickup | picked_up
     *                         | ready_to_call | courier_picked_up | collected_express (ส่งของด่วน)
     */
    public function notifyBuyer(Order $order, string $event): void
    {
        NotificationService::sendAfterCommit(fn () => $this->sendToBuyer($order, $event));
    }

    private function sendToBuyer(Order $order, string $event): void
    {
        try {
            $buyer = $this->buyer($order);
            if (! $buyer) {
                return;
            }

            $no = $order->order_number;

            [$title, $message] = match ($event) {
                'paid' => ['ชำระเงินสำเร็จ', "เราได้รับชำระเงินคำสั่งซื้อ #{$no} แล้ว ร้านจะเตรียมสินค้าให้เร็วที่สุด"],
                'processing' => ['ร้านยืนยันคำสั่งซื้อแล้ว', "คำสั่งซื้อ #{$no} กำลังเตรียมสินค้า"],
                'shipped' => ['จัดส่งสินค้าแล้ว', $order->tracking_number
                    ? "คำสั่งซื้อ #{$no} จัดส่งแล้ว เลขพัสดุ {$order->tracking_number}"
                    : "คำสั่งซื้อ #{$no} ออกจากร้านแล้ว กำลังนำส่ง"],
                'delivered' => $order->isExpressDelivery() ? ['คนส่งแจ้งว่าส่งของถึงแล้ว', "คำสั่งซื้อ #{$no} ตรวจของให้ครบแล้วกดยืนยันว่าได้รับสินค้า ถ้ายังไม่ได้ของหรือของเสียหาย กดแจ้งปัญหาได้ในหน้าคำสั่งซื้อ"]
                    : ['สินค้าส่งถึงแล้ว', "คำสั่งซื้อ #{$no} ส่งถึงแล้ว กดยืนยันรับสินค้าและรีวิวได้ในแอป"],
                // 🏪 รับที่ร้าน
                'ready_for_pickup' => ['สินค้าพร้อมให้รับที่ร้านแล้ว', "คำสั่งซื้อ #{$no} พร้อมแล้ว ไปที่ร้านแล้วเปิดรหัสรับของในแอปให้ร้านสแกน"],
                'picked_up' => ['รับสินค้าที่ร้านเรียบร้อย', "คำสั่งซื้อ #{$no} รับสินค้าแล้ว ขอบคุณที่อุดหนุน รีวิวสินค้าได้ในแอป"],
                // 📦 ส่งของด่วน
                'ready_to_call' => ['ของพร้อมส่งแล้ว เรียกคนส่งได้เลย', "คำสั่งซื้อ #{$no} ร้านเตรียมเสร็จแล้ว เปิดหน้าคำสั่งซื้อแล้วกดเรียกคนส่งของ"],
                'courier_picked_up' => ['คนส่งรับของแล้ว', "คำสั่งซื้อ #{$no} ออกจากร้านแล้ว ได้ของแล้วตรวจให้ครบและกดยืนยันรับสินค้า"],
                'collected_express' => ['รับของที่ร้านแล้ว', "คำสั่งซื้อ #{$no} ร้านส่งมอบของแล้ว ตรวจของให้ครบแล้วกดยืนยันรับสินค้า"],
                'cancelled' => ['คำสั่งซื้อถูกยกเลิก', "คำสั่งซื้อ #{$no} ถูกยกเลิก".($order->cancellation_reason ? ": {$order->cancellation_reason}" : '')],
                'refunded' => ['คืนเงินแล้ว', "คำสั่งซื้อ #{$no} ถูกยกเลิกและคืนเงิน ".$this->money($order->total_amount).' บาทเข้ากระเป๋าเงินแล้ว'.$this->shopDeclineReason($order)],
                default => [null, null],
            };

            if ($title === null) {
                return;
            }

            $this->notifications->create(
                $buyer,
                'shop_order',
                $title,
                $message,
                $this->buyerData($order, $event),
                url('/orders/'.$order->id),
                'ดูคำสั่งซื้อ',
                'normal'
            );
        } catch (\Throwable $e) {
            Log::warning('ShopOrderNotifier: notifyBuyer failed', [
                'order_id' => $order->id,
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buyerData(Order $order, string $event): array
    {
        // 🔊 เสียงน้องพร้อม — ส่งถึงด้วยไรเดอร์ได้เสียงจาก RiderNotificationService::notifyParties แล้ว (ไม่ดังซ้ำ)
        $voice = match (true) {
            $event === 'processing' => 'buyer_shop_accepted',
            $event === 'delivered' && ! $order->isRiderDelivery() => 'buyer_delivered',
            default => null,
        };

        return [
            'type' => 'shop_order',
            'role' => 'buyer',
            'event' => $event,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
        ] + ($voice !== null ? ['voice' => $voice] : []);
    }

    /**
     * ร้านเป็นคนยกเลิกออเดอร์ที่จ่ายแล้ว → บอกลูกค้าด้วยว่าร้านให้เหตุผลอะไร (ยกเลิกจากทางอื่น = ค่าว่าง)
     *
     * อ่านจากฐานข้อมูลใหม่: ข้อความนี้ถูกตั้งคิวตอน RefundService คืนเงิน ซึ่ง Order::cancel ยังไม่ได้บันทึกเหตุผลลงแถว
     * (ส่งจริงหลัง commit — ตอนนั้นเหตุผลอยู่ในฐานข้อมูลแล้ว แต่ $order ที่ถืออยู่ยังเป็นค่าเก่า)
     */
    private function shopDeclineReason(Order $order): string
    {
        $reason = (string) Order::withTrashed()->whereKey($order->id)->value('cancellation_reason');

        return str_starts_with($reason, SellerOrderService::CANCEL_PREFIX)
            ? ' เหตุผลจากร้าน: '.mb_substr($reason, mb_strlen(SellerOrderService::CANCEL_PREFIX))
            : '';
    }

    private function buyer(Order $order): ?User
    {
        $buyer = $order->relationLoaded('user') ? $order->user : User::withTrashed()->find($order->user_id);

        // บัญชีที่ลบไปแล้วไม่ต้องแจ้ง
        if (! $buyer || (method_exists($buyer, 'trashed') && $buyer->trashed())) {
            return null;
        }

        return $buyer;
    }

    private function hasDeliverableEmail(User $user): bool
    {
        $email = (string) ($user->email ?? '');

        return $email !== ''
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && ! str_ends_with(strtolower($email), '@invalid')
            && ! str_ends_with(strtolower($email), '.invalid');
    }

    private function money($amount): string
    {
        return number_format((float) $amount, 2);
    }
}
