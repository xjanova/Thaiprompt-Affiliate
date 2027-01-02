<?php

namespace App\Services;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * แจ้งเตือนออเดอร์ตลาดไทยพร้อม (ผู้ขาย / ผู้ซื้อ / แอดมิน)
 *
 * ช่องทาง: แจ้งเตือนในระบบ (notifications) → NotificationService ส่งต่อเป็น Expo push เข้าแอปมือถือให้เอง
 * 🚫 ห้าม LINE push (โควต้า 300/เดือน) — LINE ตอบได้เฉพาะ reply ภายใน event ที่ลูกค้าทักมาเท่านั้น
 *    (FreshMarketChannelManager เป็นคนตอบ reply เอง)
 *
 * ทุกการส่งรอให้ transaction commit ก่อน (DB::afterCommit) — ถ้าธุรกรรมถูก rollback จะไม่มีแจ้งเตือนหลุดออกไป
 * และทุกจุดห้าม throw: แจ้งเตือนพังต้องไม่ทำให้ธุรกรรมเงิน/สถานะล้ม
 */
class FreshMarketOrderNotifier
{
    /** ประเภท notification ของตลาดไทยพร้อม */
    public const TYPE = 'fresh_market_order';

    /**
     * ร้านได้รับออเดอร์ใหม่
     */
    public function sellerNewOrder(FreshMarketOrder $order): void
    {
        $order->loadMissing(['seller.user', 'listing']);
        $sellerUser = $order->seller?->user;

        if (! $sellerUser) {
            return;
        }

        $item = $order->riderItemsSummary();
        $payment = $order->payment_method === 'cod' ? 'ยังไม่จ่าย รับเงินสดตอนมารับของ' : 'ชำระผ่าน Wallet แล้ว';
        $delivery = $order->delivery_type === 'rider' ? 'ส่งด้วยไรเดอร์' : 'ลูกค้ามารับเอง';

        $this->send(
            $sellerUser,
            'มีออเดอร์ใหม่ #'.$order->order_number,
            "{$item} • ฿".number_format((float) $order->total_amount, 2)." • {$payment} • {$delivery}\nกรุณากดรับออเดอร์ภายใน "
                .(int) \App\Models\Setting::get('fresh_market.pending_expiry_minutes', 30).' นาที',
            $this->sellerUrl($order),
            $this->payload($order, 'seller', 'new_order') + ['voice' => 'seller_new_order'],
            'high'
        );
    }

    /**
     * สถานะออเดอร์เปลี่ยนจากการกระทำของคน/ระบบ
     *
     * @param  string  $action  accept|prepare|ready|handover|confirm|complete|cancel|refund
     * @param  string  $byRole  buyer|seller|admin|system
     */
    public function statusChanged(FreshMarketOrder $order, string $action, string $byRole, array $extra = []): void
    {
        $order->loadMissing(['seller.user', 'buyer', 'listing']);
        $buyer = $order->buyer;
        $sellerUser = $order->seller?->user;
        $shop = $order->seller?->shop_name ?? 'ร้านค้า';
        $num = $order->order_number;

        switch ($action) {
            case 'accept':
                $due = $order->prep_due_at ? ' น่าจะเสร็จประมาณ '.$order->prep_due_at->format('H:i').' น.' : '';
                $this->toBuyer($order, $buyer, "ร้านรับออเดอร์ #{$num} แล้ว", "{$shop} กำลังเตรียมสินค้าให้คุณ{$due}", 'buyer_shop_accepted');
                break;

            case 'prepare':
                $this->toBuyer($order, $buyer, "ออเดอร์ #{$num} กำลังจัดเตรียม", "{$shop} กำลังจัดเตรียมสินค้า");
                break;

            case 'ready':
                $rider = $this->riderBeforePickup($order);
                $msg = match (true) {
                    $order->delivery_type !== 'rider' => "สินค้าพร้อมให้มารับที่ {$shop} แล้ว",
                    // เรียกไรเดอร์ล่วงหน้าแล้วมีคนรับงาน (2026-12-25)
                    $rider !== null => 'สินค้าพร้อมแล้ว ไรเดอร์กำลังไปรับสินค้า',
                    default => 'สินค้าพร้อมแล้ว กำลังหาไรเดอร์ไปรับสินค้า',
                };
                $this->toBuyer($order, $buyer, "ออเดอร์ #{$num} พร้อมแล้ว", $msg);
                $this->toRider($rider, 'ของพร้อมแล้ว', "ออเดอร์ #{$num} ของ {$shop} ทำเสร็จแล้ว ไปรับได้เลย", 'food_ready');
                break;

            case 'handover':
                $this->toBuyer($order, $buyer, "ส่งมอบสินค้า #{$num} แล้ว", 'ได้รับสินค้าครบแล้ว กรุณากดยืนยันรับสินค้าในหน้าออเดอร์');
                break;

            case 'confirm':
            case 'complete':
                $net = number_format((float) $order->seller_earning, 2);
                // ค่า GP บวกเพิ่มบนราคาร้านแล้ว ไม่ได้หักจากเงินร้าน — ห้ามเขียนว่า "หลังหัก GP"
                $gpInCash = (float) $order->platform_fee;
                $sellerMsg = match (true) {
                    ! ($order->payment_method === 'cod' && $order->escrow_status === null) => "ออเดอร์เสร็จสมบูรณ์ ระบบโอนเงินค่าสินค้าส่วนของร้าน ฿{$net} เข้า Wallet ของคุณแล้ว",
                    $gpInCash > 0 => 'ออเดอร์เสร็จสมบูรณ์ (รับเงินสดแล้ว) ค่า GP ฿'.number_format($gpInCash, 2).' ที่ลูกค้าจ่ายรวมมากับเงินสด ระบบเก็บจาก Wallet ของร้าน',
                    default => 'ออเดอร์เสร็จสมบูรณ์ ร้านรับเงินสดจากลูกค้าแล้ว',
                };
                $this->toSeller($order, $sellerUser, "ออเดอร์ #{$num} เสร็จสมบูรณ์", $sellerMsg);

                if ($action === 'complete') {
                    $this->toBuyer($order, $buyer, "ออเดอร์ #{$num} เสร็จสมบูรณ์", 'ระบบปิดออเดอร์ให้อัตโนมัติ ขอบคุณที่อุดหนุนค่ะ');
                }

                if ((float) ($extra['cashback_paid'] ?? 0) > 0) {
                    $this->toBuyer(
                        $order,
                        $buyer,
                        'ได้รับแคชแบ็ค ฿'.number_format((float) $extra['cashback_paid'], 2),
                        "แคชแบ็คจากออเดอร์ #{$num} เข้า Wallet แล้ว"
                    );
                }
                break;

            case 'cancel':
                $reason = $order->cancel_reason ? " (เหตุผล: {$order->cancel_reason})" : '';
                $refund = (float) ($extra['refunded'] ?? 0);
                $refundText = $refund > 0 ? "\nคืนเงิน ฿".number_format($refund, 2).' เข้า Wallet แล้ว' : '';

                if ($byRole !== 'buyer') {
                    $title = $byRole === 'system' ? "ออเดอร์ #{$num} ถูกยกเลิกอัตโนมัติ" : "ออเดอร์ #{$num} ถูกยกเลิก";
                    $this->toBuyer($order, $buyer, $title, 'ออเดอร์ถูกยกเลิก'.$reason.$refundText);
                } elseif ($refund > 0) {
                    $this->toBuyer($order, $buyer, "ยกเลิกออเดอร์ #{$num} แล้ว", 'คืนเงิน ฿'.number_format($refund, 2).' เข้า Wallet แล้ว');
                }

                if ($byRole !== 'seller') {
                    // ระบบยกเลิกได้หลายเหตุ (ร้านไม่รับ / ร้านเตรียมช้า / ไม่มีไรเดอร์) → บอกเหตุผลจริงที่บันทึกไว้
                    $sellerMsg = match ($byRole) {
                        'buyer' => 'ลูกค้ายกเลิกออเดอร์'.$reason,
                        'system' => 'ระบบยกเลิกออเดอร์อัตโนมัติ'.($order->cancel_reason ? ": {$order->cancel_reason}" : ''),
                        default => 'แอดมินยกเลิกออเดอร์'.$reason,
                    };
                    $this->toSeller($order, $sellerUser, "ออเดอร์ #{$num} ถูกยกเลิก", $sellerMsg);
                }
                break;
        }
    }

    /**
     * ⏱️ ร้านขอเวลาทำเพิ่ม (2026-12-25) → บอกผู้ซื้อ + ไรเดอร์ที่รับงานไปแล้ว (จะได้ไม่ไปยืนรอ)
     */
    public function prepExtended(FreshMarketOrder $order): void
    {
        $order->loadMissing(['seller', 'buyer']);
        $shop = $order->seller?->shop_name ?? 'ร้านค้า';
        $due = $order->prep_due_at?->format('H:i').' น.';

        $this->toBuyer($order, $order->buyer, "ออเดอร์ #{$order->order_number} ขอเวลาอีกนิด", "{$shop} ขอเวลาทำเพิ่ม น่าจะเสร็จประมาณ {$due}");
        $this->toRider($this->riderBeforePickup($order), 'ร้านขอเวลาเพิ่ม', "ออเดอร์ #{$order->order_number} ของ {$shop} น่าจะเสร็จประมาณ {$due}", 'food_delayed');
    }

    /**
     * งานไรเดอร์ที่มีคนรับแล้วและยังไม่ได้รับของ (null = ยังไม่มีไรเดอร์ / รับของไปแล้ว)
     */
    private function riderBeforePickup(FreshMarketOrder $order): ?\App\Models\RiderJob
    {
        if ($order->delivery_type !== 'rider' || ! $order->rider_job_id) {
            return null;
        }

        $job = \App\Models\RiderJob::with('rider')->find($order->rider_job_id);

        return $job && $job->rider && in_array($job->status, ['accepted', 'picking_up'], true) ? $job : null;
    }

    private function toRider(?\App\Models\RiderJob $job, string $title, string $message, string $event): void
    {
        if (! $job) {
            return;
        }

        try {
            app(RiderNotificationService::class)->notifyRider($job->rider, $job, $title, $message, $event);
        } catch (\Throwable $e) {
            Log::warning('FreshMarketNotifier: แจ้งไรเดอร์ล้มเหลว', ['job_id' => $job->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * เหตุการณ์จากงานไรเดอร์ (เรียกจาก FreshMarketOrder::onRiderJobStatusChanged)
     *
     * (2026-12-23) ผู้ซื้อ/ร้านได้แจ้งเตือนของเหตุการณ์เดียวกันจาก RiderNotificationService::notifyParties อยู่แล้ว
     * (RiderJobService เรียกทุกครั้งที่สถานะงานเปลี่ยน พร้อมเสียงน้องพร้อม) → ที่นี่ไม่แจ้งซ้ำ เหลือแค่เรื่องที่แอดมินต้องตัดสินใจ
     *
     * @param  string  $event  rider_accepted|rider_released|delivering|delivered|delivery_failed|rider_job_cancelled
     */
    public function riderEvent(FreshMarketOrder $order, string $event): void
    {
        if ($event !== 'delivery_failed') {
            return;
        }

        $num = $order->order_number;
        $this->toAdmins($order, "ตลาดไทยพร้อม: จัดส่ง #{$num} ไม่สำเร็จ", 'ต้องตัดสินใจ: เรียกไรเดอร์ใหม่ หรือยกเลิกพร้อมคืนเงิน');
    }

    /**
     * เรียกไรเดอร์ไม่สำเร็จ → แจ้งร้าน + แอดมิน (ไม่ให้ออเดอร์ค้างเงียบ)
     */
    public function riderDispatchFailed(FreshMarketOrder $order, string $reason): void
    {
        $order->loadMissing(['seller.user']);
        $num = $order->order_number;

        $this->toSeller($order, $order->seller?->user, "เรียกไรเดอร์ #{$num} ไม่สำเร็จ", $reason.' ทีมงานได้รับแจ้งแล้ว');
        $this->toAdmins($order, "ตลาดไทยพร้อม: เรียกไรเดอร์ #{$num} ไม่สำเร็จ", $reason);
    }

    /**
     * กติกาตัดเวลา (2026-10-13): ระบบยกเลิกออเดอร์ที่ร้านรับแล้วไม่กด "พร้อม" เกินเวลา → แจ้งแอดมิน
     * (ผู้ซื้อ/ร้านได้แจ้งเตือนการยกเลิกจาก statusChanged แล้ว)
     */
    public function prepTimeoutCancelled(FreshMarketOrder $order, int $minutes): void
    {
        $order->loadMissing(['seller']);
        $shop = $order->seller?->shop_name ?? 'ร้านค้า';
        $refund = (float) ($order->refunded_amount ?? 0);

        $this->toAdmins(
            $order,
            "ตลาดไทยพร้อม: ยกเลิกออเดอร์ #{$order->order_number} อัตโนมัติ (ร้านเตรียมช้า)",
            "{$shop} รับออเดอร์แล้วไม่กดพร้อมภายใน {$minutes} นาที ระบบยกเลิกและคืนเงินผู้ซื้อ"
                .($refund > 0 ? ' ฿'.number_format($refund, 2) : '').' แล้ว'
        );
    }

    /**
     * (2026-12-22) อาหารพร้อมแล้วแต่ไม่มีงานไรเดอร์เกินเวลา ระบบยกเลิก + คืนเงิน → แจ้งแอดมิน
     * (ผู้ซื้อ/ร้านได้แจ้งเตือนการยกเลิกจาก statusChanged แล้ว)
     */
    public function noRiderCancelled(FreshMarketOrder $order, int $minutes): void
    {
        $order->loadMissing(['seller']);
        $shop = $order->seller?->shop_name ?? 'ร้านค้า';
        $refund = (float) ($order->refunded_amount ?? 0);

        $this->toAdmins(
            $order,
            "ตลาดไทยพร้อม: ยกเลิกออเดอร์ #{$order->order_number} อัตโนมัติ (ไม่มีไรเดอร์)",
            "{$shop} ทำอาหารเสร็จแล้วแต่ไม่มีไรเดอร์มารับนาน {$minutes} นาที ระบบยกเลิกและคืนเงินผู้ซื้อ"
                .($refund > 0 ? ' ฿'.number_format($refund, 2) : '').' แล้ว'
        );
    }

    /**
     * แจ้งร้านเรื่องสถานะร้าน (ยืนยัน/ระงับ/เปิดใช้งาน)
     */
    public function sellerAccountEvent(FreshMarketSeller $seller, string $title, string $message): void
    {
        $user = $seller->user;

        if (! $user) {
            return;
        }

        $this->send($user, $title, $message, $this->safeRoute('taladsod.seller.dashboard'), [
            'type' => self::TYPE,
            'event' => 'seller_account',
            'seller_id' => (int) $seller->id,
            'channel' => 'orders',
        ]);
    }

    // ===== ภายใน =====

    /**
     * @param  string|null  $voice  คลิปเสียงน้องพร้อม (App\Support\NongPromptVoice) — null = แจ้งเตือนข้อความปกติ
     */
    protected function toBuyer(FreshMarketOrder $order, ?User $buyer, string $title, string $message, ?string $voice = null): void
    {
        if ($buyer) {
            $data = $this->payload($order, 'buyer', $order->order_status) + ($voice !== null ? ['voice' => $voice] : []);
            $this->send($buyer, $title, $message, $this->buyerUrl($order), $data);
        }
    }

    protected function toSeller(FreshMarketOrder $order, ?User $seller, string $title, string $message): void
    {
        if ($seller) {
            $this->send($seller, $title, $message, $this->sellerUrl($order), $this->payload($order, 'seller', $order->order_status));
        }
    }

    protected function toAdmins(FreshMarketOrder $order, string $title, string $message): void
    {
        try {
            $admins = User::whereIn('role', ['admin', 'super_admin'])->limit(20)->get();
        } catch (\Throwable $e) {
            Log::warning('FreshMarketNotifier: โหลดรายชื่อแอดมินล้มเหลว', ['error' => $e->getMessage()]);

            return;
        }

        foreach ($admins as $admin) {
            $this->send(
                $admin,
                $title,
                $message,
                $this->safeRoute('admin.fresh-market.orders.show', $order),
                $this->payload($order, 'admin', $order->order_status),
                'high'
            );
        }
    }

    /**
     * ข้อมูลแนบ push (แอปใช้เปิดหน้าออเดอร์)
     */
    protected function payload(FreshMarketOrder $order, string $role, ?string $event): array
    {
        return [
            'type' => self::TYPE,
            'event' => $event,
            'role' => $role,
            'order_id' => (int) $order->id,
            'order_number' => $order->order_number,
            'status' => $order->order_status,
            'channel' => 'orders',
        ];
    }

    protected function buyerUrl(FreshMarketOrder $order): ?string
    {
        return $this->safeRoute('taladsod.orders.show', $order);
    }

    protected function sellerUrl(FreshMarketOrder $order): ?string
    {
        return $this->safeRoute('taladsod.seller.orders.show', $order);
    }

    protected function safeRoute(string $name, mixed $params = []): ?string
    {
        try {
            return route($name, $params);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * ส่งแจ้งเตือนในระบบหลัง transaction commit
     *
     * Expo push เข้ามือถือ: NotificationService::create ส่งต่อให้ App\Jobs\SendNotificationPush เอง
     * (priority normal ขึ้นไป, กันส่งซ้ำด้วย push_sent) — ที่นี่จึงไม่ยิง ExpoPushService ซ้ำ
     * data['channel'] = 'orders' ใช้เลือกช่องแจ้งเตือน Android และให้แอปเปิดหน้าออเดอร์จาก order_id
     */
    protected function send(User $user, string $title, string $message, ?string $url, array $data, string $priority = 'normal'): void
    {
        $callback = function () use ($user, $title, $message, $url, $data, $priority) {
            try {
                app(NotificationService::class)->create(
                    $user,
                    self::TYPE,
                    $title,
                    $message,
                    $data,
                    $url,
                    'ดูออเดอร์',
                    $priority,
                    $priority === 'high',
                    false,
                    '🥬',
                    'green'
                );
            } catch (\Throwable $e) {
                Log::warning('FreshMarketNotifier: สร้างแจ้งเตือนล้มเหลว', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        try {
            DB::afterCommit($callback);
        } catch (\Throwable $e) {
            // ไม่มี transaction manager (เช่น บาง context ของ console) → ส่งทันที
            $callback();
        }
    }
}
