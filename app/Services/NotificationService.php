<?php

namespace App\Services;

use App\Jobs\SendNotificationPush;
use App\Models\CryptoTransaction;
use App\Models\Notification;
use App\Models\OwnerPayout;
use App\Models\User;
use App\Support\SafeLog;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * ผู้ใช้ที่ปิดแจ้งเตือนไว้ชั่วคราว (เฉพาะระหว่าง muteUsersDuring) — [user_id => true]
     *
     * @var array<int, bool>
     */
    private static array $mutedUserIds = [];

    /**
     * ปิดแจ้งเตือน (กล่องแจ้งเตือน + push) ของผู้ใช้กลุ่มนี้ชั่วคราวระหว่างรัน $callback
     *
     * ใช้กับขั้นตอนใหญ่ที่เรียกหลายระบบย่อยซึ่งต่างคนต่างแจ้ง (เช่น แอดมินตัดสินคืนเงินการส่งมอบ:
     * งานส่งไม่สำเร็จ + ยกเลิกออเดอร์ + คืนเงิน) แล้วผู้เรียกแจ้งข้อความเดียวที่ตรงเหตุการณ์เองหลังจบ
     * แจ้งเตือนที่รอ commit (DB::afterCommit) ของ transaction ที่อยู่ข้างใน $callback ก็ถูกปิดด้วย
     *
     * @param  array<int, int|null>  $userIds
     *
     * @example NotificationService::muteUsersDuring([$buyerId], fn () => $order->cancel($reason, $adminId, 'admin'));
     */
    public static function muteUsersDuring(array $userIds, callable $callback): mixed
    {
        $previous = self::$mutedUserIds;

        foreach ($userIds as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                self::$mutedUserIds[(int) $id] = true;
            }
        }

        try {
            return $callback();
        } finally {
            self::$mutedUserIds = $previous;
        }
    }

    /**
     * ส่งแจ้งเตือนหลัง transaction ชั้นนอกสุด commit แล้ว (ไม่มี transaction = ส่งทันที)
     *
     * จำผู้ใช้ที่ถูกปิดแจ้งเตือน "ตอนนี้" ไว้ด้วย — muteUsersDuring จบไปก่อน commit ได้
     * (เช่น ยกเลิกออเดอร์ค้างเก่าแบบเงียบ) ใช้ DB::afterCommit ตรงๆ แล้วแจ้งเตือนที่ตั้งใจปิดจะหลุดออกไป
     */
    public static function sendAfterCommit(callable $send): void
    {
        $muted = array_keys(self::$mutedUserIds);

        DB::afterCommit(fn () => self::muteUsersDuring($muted, $send));
    }

    /**
     * ผู้ใช้คนนี้ถูกปิดแจ้งเตือนชั่วคราวอยู่หรือไม่
     */
    public static function isMuted(int $userId): bool
    {
        return isset(self::$mutedUserIds[$userId]);
    }

    /**
     * Create a notification
     *
     * ผู้ใช้ที่ถูกปิดแจ้งเตือนชั่วคราว (muteUsersDuring) → คืน Notification ที่ไม่ได้บันทึก ไม่ส่ง push
     */
    public function create(
        User $user,
        string $type,
        string $title,
        string $message,
        array $data = [],
        ?string $actionUrl = null,
        ?string $actionText = null,
        string $priority = 'normal',
        bool $isImportant = false,
        bool $showImmediately = false,
        ?string $icon = null,
        ?string $color = null
    ): Notification {
        if (self::isMuted((int) $user->id)) {
            Log::info('Notification muted during a combined operation', ['user_id' => $user->id, 'type' => $type]);

            return new Notification([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => $data,
            ]);
        }

        try {
            $notification = Notification::create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => $data,
                'action_url' => $actionUrl,
                'action_text' => $actionText,
                'priority' => $priority,
                'is_important' => $isImportant,
                'show_immediately' => $showImmediately,
                'icon' => $icon ?? $this->getDefaultIcon($type),
                'color' => $color ?? $this->getDefaultColor($type),
            ]);
        } catch (Exception $e) {
            Log::error('Failed to create notification: '.SafeLog::withoutUserData($e));
            throw $e;
        }

        // 🔔 (2026-09-25) CC-07: ส่งต่อเข้ามือถือ (กล่องแจ้งเตือนของแอป + Expo push) ผ่านคิว
        //    push เฉพาะ priority normal ขึ้นไป · ตัวงานกันส่งซ้ำเอง · เข้าคิวไม่ได้ก็ไม่ทำให้ตรงนี้ล้ม
        //    ⚠️ ผู้เรียกไม่ต้องยิง ExpoPushService::sendToUser ซ้ำสำหรับเหตุการณ์เดียวกัน
        //       (ถ้ายิงไปแล้ว หัวข้อ+ข้อความตรงกัน ตัวงานจะข้าม push ให้เอง)
        SendNotificationPush::dispatchFor($notification);

        return $notification;
    }

    /**
     * Create notification with notifiable model
     */
    public function createForModel(
        User $user,
        $model,
        string $type,
        string $title,
        string $message,
        array $data = [],
        ?string $actionUrl = null,
        ?string $actionText = null
    ): Notification {
        $notification = $this->create($user, $type, $title, $message, $data, $actionUrl, $actionText);

        $notification->update([
            'notifiable_type' => get_class($model),
            'notifiable_id' => $model->id,
        ]);

        return $notification;
    }

    /**
     * Notify about deposit
     */
    public function notifyDeposit(User $user, float $amount, string $currency = 'THB'): Notification
    {
        return $this->create(
            $user,
            'deposit',
            'เติมเงินสำเร็จ',
            'คุณได้เติมเงินเข้ากระเป๋าเงินจำนวน '.number_format($amount, 2)." $currency",
            ['amount' => $amount, 'currency' => $currency],
            route('user.wallet.index'),
            'ดูกระเป๋าเงิน',
            'normal',
            false,
            '💵',
            'green'
        );
    }

    /**
     * Notify about withdrawal request
     */
    public function notifyWithdrawalRequest(User $user, $withdrawalRequest): Notification
    {
        return $this->createForModel(
            $user,
            $withdrawalRequest,
            'withdrawal',
            'คำขอถอนเงินถูกส่งแล้ว',
            "คำขอถอนเงินจำนวน {$withdrawalRequest->formatted_amount} ของคุณกำลังรอการอนุมัติจากแอดมิน".($withdrawalRequest->payout_date_text ? ' รอบโอน'.$withdrawalRequest->payout_date_text : ''),
            [
                'request_id' => $withdrawalRequest->request_id,
                'amount' => $withdrawalRequest->amount,
                'net_amount' => $withdrawalRequest->net_amount,
            ],
            route('user.wallet.withdrawals'),
            'ดูคำขอถอนเงิน',
            'normal',
            false,
            '💸',
            'blue'
        );
    }

    /**
     * Notify about withdrawal approved
     */
    public function notifyWithdrawalApproved(User $user, $withdrawalRequest): Notification
    {
        return $this->createForModel(
            $user,
            $withdrawalRequest,
            'withdrawal',
            'คำขอถอนเงินได้รับการอนุมัติ',
            "คำขอถอนเงินจำนวน {$withdrawalRequest->formatted_net_amount} ของคุณได้รับการอนุมัติแล้ว ".($withdrawalRequest->payout_date_text ? 'รอบโอน'.$withdrawalRequest->payout_date_text : 'กรุณารอการโอนเงิน'),
            [
                'request_id' => $withdrawalRequest->request_id,
                'amount' => $withdrawalRequest->net_amount,
            ],
            route('user.wallet.withdrawals'),
            'ดูคำขอถอนเงิน',
            'high',
            true,
            '✅',
            'green'
        );
    }

    /**
     * Notify about withdrawal rejected
     */
    public function notifyWithdrawalRejected(User $user, $withdrawalRequest, string $reason): Notification
    {
        return $this->createForModel(
            $user,
            $withdrawalRequest,
            'withdrawal',
            'คำขอถอนเงินถูกปฏิเสธ',
            "คำขอถอนเงินจำนวน {$withdrawalRequest->formatted_amount} ของคุณถูกปฏิเสธ เหตุผล: $reason",
            [
                'request_id' => $withdrawalRequest->request_id,
                'reason' => $reason,
            ],
            route('user.wallet.withdrawals'),
            'ดูคำขอถอนเงิน',
            'high',
            true,
            '❌',
            'red'
        );
    }

    /**
     * Notify about withdrawal completed with transfer slip
     */
    public function notifyWithdrawalCompleted(User $user, $withdrawalRequest): Notification
    {
        return $this->createForModel(
            $user,
            $withdrawalRequest,
            'withdrawal',
            'การถอนเงินเสร็จสมบูรณ์',
            "การถอนเงินจำนวน {$withdrawalRequest->formatted_net_amount} เสร็จสมบูรณ์แล้ว กรุณาตรวจสอบบัญชีของคุณ",
            [
                'request_id' => $withdrawalRequest->request_id,
                'amount' => $withdrawalRequest->net_amount,
                'transfer_slip' => $withdrawalRequest->transfer_slip_url,
            ],
            route('user.wallet.withdrawals'),
            'ดูสลิปการโอน',
            'urgent',
            true,
            '🎉',
            'green'
        );
    }

    /**
     * แจ้งเจ้าของบอทว่าคำขอถอนรายได้โอนแล้วหรือถูกยกเลิก (กล่องแจ้งเตือนและแอป ไม่ส่ง LINE)
     */
    public function notifyOwnerPayoutReviewed(OwnerPayout $payout): void
    {
        if (! $payout->owner) {
            return;
        }

        $paid = $payout->status === 'paid';
        $amount = number_format($payout->amount, 2).' บาท';

        $this->create(
            $payout->owner,
            'withdrawal',
            $paid ? 'โอนรายได้จากบอทแล้ว' : 'คำขอถอนรายได้จากบอทถูกยกเลิก',
            $paid
                ? 'โอน '.number_format($payout->net_amount, 2)." บาท เข้า {$payout->account_label} แล้ว (ขอถอน {$amount} หักภาษี ".number_format($payout->tax, 2).' บาท)'
                : "คำขอถอน {$amount} ถูกยกเลิก ยอดนี้กลับไปถอนได้แล้ว เหตุผล: {$payout->cancel_reason}",
            ['owner_payout_id' => $payout->id, 'status' => $payout->status],
            route('owner-dashboard.payouts'),
            'ดูคำขอถอนเงิน',
            'high',
            true,
            false,
            $paid ? '🎉' : '❌',
            $paid ? 'green' : 'red'
        );
    }

    /**
     * Notify about transfer received
     */
    public function notifyTransferReceived(User $user, float $amount, User $fromUser, string $currency = 'THB'): Notification
    {
        return $this->create(
            $user,
            'transfer',
            'รับเงินโอน',
            "คุณได้รับเงินโอนจาก {$fromUser->name} จำนวน ".number_format($amount, 2)." $currency",
            [
                'amount' => $amount,
                'currency' => $currency,
                'from_user_id' => $fromUser->id,
                'from_user_name' => $fromUser->name,
            ],
            route('user.wallet.transactions'),
            'ดูธุรกรรม',
            'normal',
            false,
            '📥',
            'blue'
        );
    }

    /**
     * Notify about commission earned
     */
    public function notifyCommissionEarned(User $user, float $amount, string $currency = 'THB'): Notification
    {
        return $this->create(
            $user,
            'commission',
            'ได้รับคอมมิชชั่น',
            'คุณได้รับคอมมิชชั่นจำนวน '.number_format($amount, 2)." $currency",
            ['amount' => $amount, 'currency' => $currency],
            route('user.wallet.transactions'),
            'ดูธุรกรรม',
            'high',
            true,
            '💰',
            'green'
        );
    }

    /**
     * ผู้รับแจ้งเตือนฝั่งแอดมิน — ตัวเลือกเดียวกับ AdminApiMiddleware / AdminMiddleware
     * (super admin หรือ role admin/super_admin) + ผู้มีสิทธิ์ตามที่ระบุ · เฉพาะบัญชีที่ไม่ถูกระงับ
     *
     * ⚠️ ตาราง users ไม่มีคอลัมน์ is_admin (มีแค่ role + is_super_admin) — ห้าม query is_admin
     *
     * @param  array<int, string>  $permissions  สิทธิ์ (คอลัมน์ permissions เดิม) ที่ทำให้ได้รับแจ้งเตือนด้วย
     * @param  array<int, string>  $extraRoles  role อื่นที่ได้รับด้วย เช่น moderator
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    private function adminRecipients(array $permissions = [], array $extraRoles = [])
    {
        $roles = array_values(array_unique(array_merge(['admin', 'super_admin'], $extraRoles)));

        return User::query()
            ->where(function ($q) use ($roles, $permissions) {
                $q->where('is_super_admin', true)->orWhereIn('role', $roles);
                foreach ($permissions as $permission) {
                    $q->orWhereJsonContains('permissions', $permission);
                }
            })
            ->whereNull('blocked_at')
            ->limit(50)
            ->get();
    }

    /**
     * Notify admin about new withdrawal request
     */
    public function notifyAdminNewWithdrawal($withdrawalRequest): void
    {
        // Get all admins with withdrawal approval permission
        $admins = User::where('is_super_admin', true)
            ->orWhereJsonContains('permissions', 'approve_withdrawals')
            ->get();

        foreach ($admins as $admin) {
            $this->createForModel(
                $admin,
                $withdrawalRequest,
                'withdrawal',
                'คำขอถอนเงินใหม่',
                "มีคำขอถอนเงินใหม่จาก {$withdrawalRequest->user->name} จำนวน {$withdrawalRequest->formatted_amount}",
                [
                    'request_id' => $withdrawalRequest->request_id,
                    'user_name' => $withdrawalRequest->user->name,
                    'amount' => $withdrawalRequest->amount,
                ],
                route('admin.withdrawals.show', $withdrawalRequest->id),
                'ดูและอนุมัติ',
                'high',
                true,
                true, // Show immediately
                '🔔',
                'orange'
            );
        }
    }

    /**
     * แจ้งแอดมินว่ามีคำขอถอน TPIX เข้าคิว ไม่มีตัวส่งเหรียญอัตโนมัติ ถ้าแอดมินไม่รู้รายการจะค้างอยู่เฉยๆ
     */
    public function notifyAdminTpixWithdrawal(CryptoTransaction $withdrawal): void
    {
        foreach ($this->adminRecipients(['approve_withdrawals']) as $admin) {
            $this->create(
                $admin,
                'withdrawal',
                'คำขอถอน TPIX ใหม่',
                'มีคำขอถอน '.rtrim(rtrim((string) $withdrawal->amount, '0'), '.').' TPIX รอดำเนินการ',
                ['crypto_transaction_id' => $withdrawal->id],
                route('admin.tpix.withdrawals.index'),
                'เปิดคิวถอน',
                'high',
                true,
                true,
                '🔔',
                'orange'
            );
        }
    }

    /**
     * 🏦 (2026-12-21) แจ้งแอดมินว่าการโอนเงินถอนผ่าน SCB API มีปัญหา (ล้ม / รอผลนาน / สถานะไม่ตรง)
     * แจ้งในกล่องแจ้งเตือนเท่านั้น ไม่ส่ง LINE (โควต้า push)
     */
    public function notifyAdminPayoutProblem($withdrawalRequest, string $message): void
    {
        foreach ($this->adminRecipients(['approve_withdrawals']) as $admin) {
            $this->create(
                $admin,
                'withdrawal',
                'โอนเงินถอนผ่าน SCB ต้องตรวจ',
                'คำขอ '.$withdrawalRequest->request_id.' — '.$message,
                ['withdrawal_request_id' => $withdrawalRequest->id],
                route('admin.withdrawals.show', $withdrawalRequest->id),
                'เปิดคำขอ',
                'high',
                true,
                true,
                '🏦',
                'orange'
            );
        }
    }

    /**
     * 💳 (F12) แจ้งแอดมินในระบบว่าบิลดูดวงที่จ่ายด้วยบัตรถูกคืนเงินบางส่วน/ถูกโต้แย้ง — ต้องตรวจเอง
     *
     * ระบบไม่ยกเลิกบิลอัตโนมัติในเคสนี้ (คืนเต็มจำนวนเท่านั้นที่ void อัตโนมัติ) · แจ้งในกล่องแจ้งเตือนเท่านั้น ไม่ส่ง LINE
     *
     * @param  string  $kind  partial_refund | dispute | full_refund_void_failed | full_refund_during_generation
     * @param  array<string, mixed>  $details
     */
    public function notifyAdminFortuneStripeReview(\App\Models\FortuneReading $reading, string $kind, array $details = []): void
    {
        $bill = $reading->bill_reference ?: '#'.$reading->id;
        $amount = isset($details['amount']) ? ' '.number_format((float) $details['amount'], 2).' บาท' : '';
        [$title, $message] = match ($kind) {
            'partial_refund' => ['คืนเงินบัตรบางส่วน — ต้องตรวจค่าแนะนำ', "บิลดูดวง {$bill} ถูกคืนเงินบัตรบางส่วน{$amount} ระบบไม่ได้ยกเลิกบิลหรือดึงค่าแนะนำคืน กรุณาตรวจและตัดสินใจเอง"],
            'dispute' => ['ลูกค้าโต้แย้งรายการบัตร — ต้องตรวจ', "บิลดูดวง {$bill} มีการโต้แย้งรายการบัตร{$amount} (".($details['status'] ?? '-').') ถ้าแพ้การโต้แย้งให้กดยกเลิกการอนุมัติบิลเอง'],
            'full_refund_during_generation' => ['คืนเงินบัตรระหว่างสร้างคำทำนาย — ต้องตรวจ', "บิลดูดวง {$bill} ถูกคืนเงินบัตรเต็มจำนวนขณะระบบกำลังสร้าง/ส่งคำทำนาย ระบบยกเลิกการอนุมัติและดึงค่าแนะนำคืนแล้ว กรุณาตรวจว่าสถานะบิลยังเป็นยกเลิกอยู่"],
            default => ['คืนเงินบัตรแล้วแต่ยกเลิกบิลไม่สำเร็จ', "บิลดูดวง {$bill} ถูกคืนเงินบัตรเต็มจำนวน แต่ระบบยกเลิกการอนุมัติไม่สำเร็จ กรุณากดยกเลิกการอนุมัติเอง"],
        };

        foreach ($this->adminRecipients() as $admin) {
            $this->create(
                $admin,
                'fortune_stripe_review',
                $title,
                $message,
                array_merge(['reading_id' => $reading->id, 'bill_reference' => $reading->bill_reference, 'kind' => $kind], $details),
                route('admin.fortune.bills.index', ['search' => $reading->bill_reference]),
                'เปิดบิล',
                'high',
                true,
                true,
                '💳',
                'orange'
            );
        }
    }

    /**
     * 💳 (2026-12-22) เงินเข้าแล้วแต่ใช้กับออเดอร์ไม่ได้ (ออเดอร์ยกเลิกแล้ว/จ่ายซ้ำ) — บอกลูกค้าเมื่อคืนให้แล้ว + บอกแอดมินทุกครั้ง
     *
     * กล่องแจ้งเตือน + push แอปเท่านั้น ไม่ใช้ LINE push · แจ้งไม่ได้ = log ไม่กระทบเงิน
     *
     * @param  string  $why  cancelled | duplicate
     * @param  bool  $credited  true = คืนเข้ากระเป๋าลูกค้าแล้ว · false = แอดมินต้องตรวจและคืนเอง
     */
    public function notifyUnusableOrderPayment(\App\Models\Order $order, \App\Models\PaymentTransaction $transaction, float $amount, string $why, bool $credited): void
    {
        $baht = number_format($amount, 2);
        $orderLabel = '#'.($order->order_number ?: $order->id);
        $cause = $why === 'cancelled' ? "คำสั่งซื้อ {$orderLabel} ถูกยกเลิกไปแล้ว" : "คำสั่งซื้อ {$orderLabel} ชำระเงินไปแล้วก่อนหน้านี้";
        $data = [
            'order_id' => $order->id,
            'payment_transaction_id' => $transaction->id,
            'bill_reference' => $transaction->transaction_id,
            'amount' => $amount,
            'why' => $why,
            'credited' => $credited,
        ];

        try {
            $buyer = $credited ? User::find($order->user_id) : null;
            if ($buyer) {
                $this->create($buyer, 'order_payment_refunded', "คืนเงิน ฿{$baht} เข้ากระเป๋าแล้ว", "{$cause} ระบบจึงคืนเงินที่คุณจ่ายเข้ากระเป๋าเงินให้เต็มจำนวน", $data, null, null, 'high', true, true, '💳', 'green');
            }

            foreach ($this->adminRecipients() as $admin) {
                $this->create(
                    $admin,
                    'order_payment_review',
                    $credited ? "คืนเงินที่จ่ายเข้าบิลปิดแล้ว ฿{$baht}" : "เงินเข้าบิลที่ใช้ไม่ได้ ฿{$baht} — ต้องตรวจ",
                    $cause.($credited
                        ? " มีเงินเข้าบิล {$transaction->transaction_id} ระบบคืนเข้ากระเป๋าลูกค้าให้แล้ว"
                        : " แต่บิล {$transaction->transaction_id} ถูกยืนยันว่าได้รับเงิน กรุณาตรวจสอบและคืนเงินลูกค้า"),
                    $data,
                    null,
                    null,
                    $credited ? 'normal' : 'high',
                    ! $credited,
                    ! $credited,
                    '💳',
                    $credited ? 'blue' : 'red'
                );
            }
        } catch (\Throwable $e) {
            Log::warning('NotificationService: notifyUnusableOrderPayment failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 📦 (2026-12-22) ลูกค้าจ่ายเงินแล้วแต่ของในสต็อกไม่พอ → แจ้งร้านให้เติมของ/ยกเลิกคืนเงิน + แจ้งแอดมิน
     *
     * เดิมบันทึก log อย่างเดียว ร้านเห็นเป็นออเดอร์ปกติ ลูกค้ารอของที่ไม่มี (กล่องแจ้งเตือน + push แอป ไม่ใช้ LINE)
     *
     * @param  array<int, array{product_id: int, name: string, ordered: int, short: int}>  $shortages
     */
    public function notifyOrderStockShort(\App\Models\Order $order, array $shortages): void
    {
        try {
            $label = '#'.($order->order_number ?: $order->id);
            $items = collect($shortages)->map(fn ($s) => "{$s['name']} (สั่ง {$s['ordered']} ขาด {$s['short']})")->implode(', ');
            $data = ['type' => 'shop_order', 'event' => 'stock_short', 'order_id' => $order->id, 'order_number' => $order->order_number, 'shortages' => $shortages];

            foreach (User::whereIn('id', $order->sellerIds())->get() as $seller) {
                $this->create(
                    $seller,
                    'shop_order',
                    "ของไม่พอส่ง: คำสั่งซื้อ {$label}",
                    "ลูกค้าจ่ายเงินแล้วแต่สต็อกไม่พอ: {$items} กรุณาเติมของให้ครบ หรือยกเลิกคำสั่งซื้อเพื่อคืนเงินลูกค้าเต็มจำนวน",
                    $data + ['role' => 'seller'],
                    url('/seller/orders/'.$order->id),
                    'ดูคำสั่งซื้อ',
                    'high'
                );
            }

            foreach ($this->adminRecipients() as $admin) {
                $this->create(
                    $admin,
                    'shop_order',
                    "ขายเกินสต็อก: คำสั่งซื้อ {$label}",
                    "ลูกค้าจ่ายเงินแล้วแต่สต็อกไม่พอ: {$items} แจ้งร้านให้เติมของหรือยกเลิกคืนเงินแล้ว",
                    $data + ['role' => 'admin'],
                    null,
                    null,
                    'normal'
                );
            }
        } catch (\Throwable $e) {
            Log::warning('NotificationService: notifyOrderStockShort failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Notify admin about new commission pending approval
     */
    public function notifyAdminNewCommission($commission): void
    {
        // แอดมิน + ผู้มีสิทธิ์อนุมัติคอมมิชชัน (เดิม query users.is_admin ที่ไม่มีอยู่จริง → SQL error ทุกครั้ง)
        $admins = $this->adminRecipients(['approve_commissions']);

        foreach ($admins as $admin) {
            $this->createForModel(
                $admin,
                $commission,
                'commission',
                'คอมมิชชันรออนุมัติ',
                "มีคอมมิชชันใหม่รออนุมัติจาก {$commission->user->name} จำนวน ".number_format($commission->amount, 2).' บาท',
                [
                    'user_name' => $commission->user->name,
                    'amount' => $commission->amount,
                    'type' => $commission->type,
                ],
                route('admin.mlm.commissions.show', $commission->id),
                'ดูและอนุมัติ',
                'high',
                true,
                true, // Show immediately
                '💰',
                'green'
            );
        }
    }

    /**
     * แจ้งแอดมินว่ามีคำขอยืนยันตัวตนรอตรวจ (แบบเดิม + AI eKYC ที่ส่งให้คนตรวจ)
     *
     * 🪪 (2026-10-04) แก้บั๊ก: เดิม query users.is_admin ซึ่งไม่มีคอลัมน์นี้ → SQL error ทุกครั้ง แอดมินไม่เคยได้แจ้งเตือน
     * ผู้รับ = super admin / role admin, super_admin / ผู้มีสิทธิ์ approve_kyc (เฉพาะบัญชีที่ไม่ถูกระงับ)
     */
    public function notifyAdminNewKyc($kycVerification): void
    {
        $admins = $this->adminRecipients(['approve_kyc']);

        $isEkyc = ($kycVerification->method ?? null) === 'ekyc';
        $name = $kycVerification->user->name ?? 'ผู้ใช้';

        // คนที่ยังมีแจ้งเตือนของคำขอนี้ค้างอยู่ → ไม่ส่งซ้ำ (KYC ทาง LINE ส่งรูปสองรอบต่อหนึ่งคำขอ เลขกระดิ่งจะเกินงานจริง)
        $alreadyTold = Notification::query()
            ->where('notifiable_type', get_class($kycVerification))
            ->where('notifiable_id', $kycVerification->id)
            ->where('type', 'kyc')
            ->unread()
            ->pluck('user_id')
            ->flip();

        foreach ($admins as $admin) {
            if ($alreadyTold->has($admin->id)) {
                continue;
            }

            $this->createForModel(
                $admin,
                $kycVerification,
                'kyc',
                $isEkyc ? 'AI ส่งเคสยืนยันตัวตนให้ตรวจ' : 'ยืนยันตัวตนใหม่รออนุมัติ',
                $isEkyc
                    ? "AI ยังไม่มั่นใจในการยืนยันตัวตนของ {$name} กรุณาตรวจรูปบัตรกับใบหน้า"
                    : "มีคำขอยืนยันตัวตนใหม่จาก {$name}",
                [
                    'user_name' => $name,
                    'type' => $isEkyc ? 'ekyc' : ($kycVerification->verification_type ?? 'standard'),
                ],
                route('admin.kyc.show', $kycVerification->id),
                'ดูและอนุมัติ',
                'high',
                true,
                true, // Show immediately
                '🆔',
                'blue'
            );
        }
    }

    /**
     * Notify admin about new support ticket
     */
    public function notifyAdminNewTicket($ticket): void
    {
        // แอดมิน + ทีมซัพพอร์ต (moderator / สิทธิ์ manage_tickets)
        // 🎫 (2026-10-06) แก้บั๊ก: เดิม query users.is_admin ที่ไม่มีอยู่จริง → SQL error ถูก TicketObserver กลืน แอดมินไม่เคยได้แจ้งเตือนตั๋วใหม่
        $admins = $this->adminRecipients(['manage_tickets'], ['moderator']);

        foreach ($admins as $admin) {
            $this->createForModel(
                $admin,
                $ticket,
                'ticket',
                'ตั๋วซัพพอร์ตใหม่',
                "มีตั๋วซัพพอร์ตใหม่จาก {$ticket->user->name}: {$ticket->subject}",
                [
                    'user_name' => $ticket->user->name,
                    'subject' => $ticket->subject,
                    // ชื่อหมวดเท่านั้น (เดิมเก็บทั้งโมเดล TicketCategory ลง JSON)
                    'category' => $ticket->category?->name,
                    'priority' => $ticket->priority,
                ],
                route('admin.tickets.show', $ticket->id),
                'ดูและตอบ',
                $ticket->priority === 'critical' || $ticket->priority === 'high' ? 'urgent' : 'normal',
                $ticket->priority === 'critical' || $ticket->priority === 'high',
                $ticket->priority === 'critical' || $ticket->priority === 'high', // Show immediately for high/critical
                '🎫',
                $ticket->priority === 'critical' ? 'red' : ($ticket->priority === 'high' ? 'orange' : 'blue')
            );
        }
    }

    /**
     * แจ้งทีมงานเมื่อลูกค้าตอบกลับตั๋ว
     *
     * 🐛 (2026-10-29) เดิมไม่มีใครได้แจ้งเตือนเลย (TicketService::notifyAdmins แค่เขียน log) → ลูกค้าตอบแล้วเงียบ
     * - มีผู้รับผิดชอบ → แจ้งคนนั้นคนเดียว · ยังไม่มี → แอดมิน/ทีมซัพพอร์ต (ชุดเดียวกับตั๋วใหม่)
     * - คนที่ยังมีแจ้งเตือนของตั๋วนี้ที่ยังไม่อ่าน → ไม่ส่งซ้ำ (ลูกค้าตอบรัวๆ ไม่ท่วมกล่อง/push)
     */
    public function notifyStaffTicketReply($ticket, $reply): void
    {
        $recipients = $ticket->assigned_to
            ? User::whereKey($ticket->assigned_to)->whereNull('blocked_at')->get()
            : $this->adminRecipients(['manage_tickets'], ['moderator']);

        foreach ($recipients as $staff) {
            if ($staff->id === $reply->user_id) {
                continue;
            }

            $alreadyUnread = Notification::where('user_id', $staff->id)
                ->where('notifiable_type', get_class($ticket))
                ->where('notifiable_id', $ticket->id)
                ->where('is_read', false)
                ->exists();
            if ($alreadyUnread) {
                continue;
            }

            $this->createForModel(
                $staff,
                $ticket,
                'ticket',
                'ลูกค้าตอบกลับตั๋ว',
                "#{$ticket->ticket_number} {$ticket->subject}: ".\Illuminate\Support\Str::limit((string) $reply->message, 80),
                ['ticket_number' => $ticket->ticket_number, 'subject' => $ticket->subject],
                route('admin.tickets.show', $ticket->id),
                'ดูและตอบ'
            );
        }
    }

    /**
     * Notify admin about unassigned high priority ticket
     */
    public function notifyAdminUnassignedTicket($ticket): void
    {
        // แอดมินทุกคน (แก้บั๊กเดียวกับ notifyAdminNewTicket — เดิม query users.is_admin ที่ไม่มีอยู่จริง)
        $admins = $this->adminRecipients();

        foreach ($admins as $admin) {
            $this->createForModel(
                $admin,
                $ticket,
                'ticket',
                'ตั๋วยังไม่มีผู้รับผิดชอบ',
                "ตั๋วลำดับความสำคัญสูง #{$ticket->ticket_number} ยังไม่มีผู้รับผิดชอบ",
                [
                    'ticket_number' => $ticket->ticket_number,
                    'subject' => $ticket->subject,
                    'priority' => $ticket->priority,
                ],
                route('admin.tickets.show', $ticket->id),
                'มอบหมายงาน',
                'urgent',
                true,
                true,
                '⚠️',
                'red'
            );
        }
    }

    /**
     * Notify user about commission approved
     */
    public function notifyCommissionApproved(User $user, $commission): Notification
    {
        return $this->createForModel(
            $user,
            $commission,
            'commission',
            'คอมมิชชันได้รับการอนุมัติ',
            'คอมมิชชันของคุณจำนวน '.number_format($commission->amount, 2).' บาท ได้รับการอนุมัติแล้ว',
            [
                'amount' => $commission->amount,
                'type' => $commission->type,
            ],
            route('user.commissions'),
            'ดูคอมมิชชัน',
            'high',
            true,
            true,
            '✅',
            'green'
        );
    }

    /**
     * Notify user about commission rejected
     */
    public function notifyCommissionRejected(User $user, $commission, string $reason): Notification
    {
        return $this->createForModel(
            $user,
            $commission,
            'commission',
            'คอมมิชชันถูกปฏิเสธ',
            "คอมมิชชันของคุณถูกปฏิเสธ เหตุผล: $reason",
            [
                'amount' => $commission->amount,
                'reason' => $reason,
            ],
            route('user.commissions'),
            'ดูรายละเอียด',
            'high',
            true,
            true,
            '❌',
            'red'
        );
    }

    /**
     * Notify user about KYC approved
     */
    public function notifyKycApproved(User $user, $kycVerification): Notification
    {
        return $this->createForModel(
            $user,
            $kycVerification,
            'kyc',
            'การยืนยันตัวตนสำเร็จ',
            'การยืนยันตัวตนของคุณได้รับการอนุมัติแล้ว บัญชีของคุณได้รับการยืนยันแล้ว',
            [
                'verification_type' => $kycVerification->verification_type ?? 'standard',
            ],
            route('user.profile'),
            'ดูโปรไฟล์',
            'urgent',
            true,
            true,
            '✅',
            'green'
        );
    }

    /**
     * Notify user about KYC rejected
     */
    public function notifyKycRejected(User $user, $kycVerification, string $reason): Notification
    {
        return $this->createForModel(
            $user,
            $kycVerification,
            'kyc',
            'การยืนยันตัวตนถูกปฏิเสธ',
            "การยืนยันตัวตนของคุณถูกปฏิเสธ เหตุผล: $reason กรุณาอัพโหลดเอกสารใหม่",
            [
                'reason' => $reason,
            ],
            route('user.kyc.create'),
            'ยืนยันตัวตนใหม่',
            'urgent',
            true,
            true,
            '❌',
            'red'
        );
    }

    /**
     * Notify user about ticket reply
     */
    public function notifyTicketReply(User $user, $ticket, $reply): Notification
    {
        // ทีมงาน = นิยามเดียวกับ TicketReply::isFromStaff() (เดิมอ่าน users.is_admin ที่ไม่มีอยู่จริง → แอดมินธรรมดาไม่ถูกนับ)
        $isFromAdmin = $reply->isFromStaff();

        return $this->createForModel(
            $user,
            $ticket,
            'ticket',
            $isFromAdmin ? 'แอดมินตอบกลับตั๋วซัพพอร์ตของคุณ' : 'มีการตอบกลับในตั๋วซัพพอร์ต',
            "มีการตอบกลับใหม่ในตั๋ว: {$ticket->subject}",
            [
                'ticket_number' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                // mb_substr: substr ตัดไบต์กลางตัวอักษรไทย → UTF-8 เสีย → บันทึก JSON ไม่ได้ แจ้งเตือนหายเงียบ
                'reply_preview' => mb_substr(strip_tags((string) $reply->message), 0, 100),
            ],
            route('user.tickets.show', $ticket->id),
            'ดูการตอบกลับ',
            'high',
            true,
            $isFromAdmin, // Show immediately if from admin
            '💬',
            'blue'
        );
    }

    /**
     * แจ้งเจ้าของตั๋วว่าทีมงานเปลี่ยนสถานะตั๋ว (ข้อความตามสถานะปัจจุบันของตั๋ว)
     *
     * แอปหาเลขตั๋วจากลิงก์ /user/tickets/{id} — ห้ามเปลี่ยนลิงก์นี้
     * ห้ามแนบ resolution_notes: เป็นบันทึกของทีมงาน หน้าตั๋วของลูกค้าไม่ได้แสดง
     */
    public function notifyTicketStatusChanged(User $user, $ticket): Notification
    {
        [$title, $nextStep] = match ($ticket->status) {
            'open' => ['ตั๋วซัพพอร์ตของคุณเปิดอยู่', 'ทีมงานเปิดตั๋วนี้ไว้เพื่อดูแลต่อ'],
            'in_progress' => ['ทีมงานกำลังดำเนินการตั๋วของคุณ', 'กำลังตรวจสอบและแก้ไขปัญหาของคุณ'],
            'waiting_customer' => ['ทีมงานรอข้อมูลจากคุณ', 'ตอบกลับในตั๋วเพื่อให้ทีมงานช่วยต่อได้'],
            'resolved' => ['ตั๋วซัพพอร์ตของคุณแก้ไขแล้ว', 'ถ้ายังมีปัญหา ตอบกลับในตั๋วได้เลย ระบบจะเปิดตั๋วให้ใหม่'],
            'closed' => ['ตั๋วซัพพอร์ตของคุณปิดแล้ว', 'ถ้ายังต้องการความช่วยเหลือ สร้างตั๋วใหม่ได้ทุกเมื่อ'],
            default => ['สถานะตั๋วซัพพอร์ตของคุณเปลี่ยนแล้ว', 'เปิดดูสถานะล่าสุดได้ในตั๋ว'],
        };

        return $this->createForModel(
            $user,
            $ticket,
            'ticket',
            $title,
            "ตั๋ว: {$ticket->subject} · {$nextStep}",
            [
                'ticket_number' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                'ticket_status' => $ticket->status,
            ],
            route('user.tickets.show', $ticket->id),
            'ดูตั๋ว'
        );
    }

    /**
     * Get default icon for notification type
     */
    protected function getDefaultIcon(string $type): string
    {
        return match ($type) {
            'deposit' => '💵',
            'withdrawal' => '💸',
            'transfer' => '📤',
            'commission' => '💰',
            'wallet' => '👛',
            'team_transfer', 'team_transfer_request' => '🔄',
            'team_transfer_approval' => '✅',
            'team_transfer_completed' => '🎉',
            'system' => '⚙️',
            'alert' => '⚠️',
            'announcement' => '📢',
            'debt' => '🔴',
            'seller_application' => '🏪',
            default => '🔔',
        };
    }

    /**
     * Get default color for notification type
     */
    protected function getDefaultColor(string $type): string
    {
        return match ($type) {
            'deposit' => 'green',
            'withdrawal' => 'blue',
            'transfer' => 'blue',
            'commission' => 'green',
            'wallet' => 'purple',
            'team_transfer_request' => 'yellow',
            'team_transfer_approval', 'team_transfer_completed' => 'green',
            'team_transfer' => 'blue',
            'system' => 'gray',
            'alert' => 'red',
            'announcement' => 'blue',
            'debt' => 'red',
            default => 'blue',
        };
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(Notification $notification): void
    {
        $notification->markAsRead();
    }

    /**
     * Mark all user notifications as read
     */
    public function markAllAsRead(User $user): void
    {
        $user->notifications()->unread()->update([
            'is_read' => true,
            'read_at' => now(),
        ]);
    }

    /**
     * Get user's unread notifications
     */
    public function getUnreadNotifications(User $user, int $limit = 10)
    {
        return $user->notifications()
            ->unread()
            ->notExpired()
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    /**
     * Get user's all notifications
     *
     * @param  string|null  $filter  'unread' = ยังไม่อ่าน, 'important' = สำคัญ, null = ทั้งหมด
     */
    public function getAllNotifications(User $user, int $perPage = 20, ?string $filter = null)
    {
        return $user->notifications()
            ->active()
            ->notExpired()
            ->when($filter === 'unread', fn ($q) => $q->unread())
            ->when($filter === 'important', fn ($q) => $q->important())
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Delete old notifications
     */
    public function deleteOldNotifications(int $days = 90): int
    {
        return Notification::where('created_at', '<', now()->subDays($days))
            ->where('is_important', false)
            ->delete();
    }

    /**
     * Delete expired notifications
     */
    public function deleteExpiredNotifications(): int
    {
        return Notification::where('expires_at', '<', now())
            ->delete();
    }

    /**
     * Broadcast notification to all users
     */
    public function broadcast(
        string $type,
        string $title,
        string $message,
        array $data = [],
        ?string $actionUrl = null,
        ?string $actionText = null,
        string $priority = 'normal',
        bool $isImportant = false,
        bool $showImmediately = false,
        ?string $icon = null,
        ?string $color = null,
        ?array $userIds = null,
        $scheduledAt = null
    ): int {
        try {
            $isScheduled = $scheduledAt && \Carbon\Carbon::parse($scheduledAt)->isFuture();

            // 🔔 (2026-10-16) เลือกผู้ใช้เอง → ติดธง targeted ให้สะพาน SendNotificationPush ส่งเข้ามือถือรายคน
            //    (broadcast ถึงทุกคน ยังถูกข้ามในสะพาน — ส่งเป็น push campaign ก้อนเดียวด้านล่างแทน)
            $targeted = $userIds !== null;
            if ($targeted) {
                $data['targeted'] = true;
            }

            $query = $targeted ? User::whereIn('id', $userIds) : User::query();

            $count = 0;
            // chunkById → ผู้ใช้หลักหมื่นไม่โหลดเข้าหน่วยความจำทีเดียว
            $query->select('id')->chunkById(500, function ($users) use (
                $type, $title, $message, $data, $actionUrl, $actionText, $priority, $isImportant,
                $showImmediately, $icon, $color, $scheduledAt, $isScheduled, $targeted, &$count
            ) {
                foreach ($users as $user) {
                    $notification = Notification::create([
                        'user_id' => $user->id,
                        'type' => $type,
                        'title' => $title,
                        'message' => $message,
                        'data' => $data,
                        'action_url' => $actionUrl,
                        'action_text' => $actionText,
                        'priority' => $priority,
                        'is_important' => $isImportant,
                        'show_immediately' => $showImmediately,
                        'is_broadcast' => true,
                        'icon' => $icon ?? $this->getDefaultIcon($type),
                        'color' => $color ?? $this->getDefaultColor($type),
                        'scheduled_at' => $scheduledAt,
                        'is_scheduled' => $isScheduled,
                        'is_sent' => ! $isScheduled,
                    ]);
                    $count++;

                    // ตั้งเวลา → notifications:send-scheduled ส่งต่อให้ตอนถึงเวลา
                    if ($targeted && ! $isScheduled) {
                        SendNotificationPush::dispatchFor($notification);
                    }
                }
            });

            if (! $targeted && $count > 0) {
                $this->queueBroadcastPush($type, $title, $message, $actionUrl, $priority, $isScheduled ? $scheduledAt : null);
            }

            return $count;
        } catch (Exception $e) {
            Log::error('Failed to broadcast notification: '.$e->getMessage());
            throw $e;
        }
    }

    /**
     * 🔔 (2026-10-16) ประกาศถึง "ทุกคน" → push ก้อนเดียวถึงทุกเครื่องที่ลงทะเบียน (mobile_push_notifications)
     *
     * ไม่ยิงรายคน (ผู้ใช้หลักหมื่น = งานหลักหมื่นในคิว) · ExpoPushService แบ่งก้อนละ 100 เอง
     * ตั้งเวลา → แถว scheduled ให้ mobile-push:send-scheduled ส่ง · ส่งทันที → เข้าคิว SendMobilePushCampaign
     * priority low / เรื่องสายงาน-คอมมิชชั่น (เว็บเท่านั้น) → ไม่ push · พลาดห้ามทำให้ประกาศล้ม
     */
    protected function queueBroadcastPush(
        string $type,
        string $title,
        string $message,
        ?string $actionUrl,
        string $priority,
        $scheduledAt = null
    ): ?\App\Models\MobilePushNotification {
        if (! in_array($priority, SendNotificationPush::PUSH_PRIORITIES, true) || SendNotificationPush::isWebOnlyType($type)) {
            return null;
        }

        try {
            $campaign = \App\Models\MobilePushNotification::create([
                'title' => mb_substr($title, 0, 100),
                'body' => $message,
                'data' => [
                    'action_url' => $actionUrl,
                    'type' => $type,
                    'channel' => SendNotificationPush::channelFor($type, $priority),
                    'source' => 'admin_notifications',
                ],
                'target_platform' => 'all',
                'scheduled_at' => $scheduledAt,
                'status' => $scheduledAt ? 'scheduled' : 'pending',
                'created_by' => auth()->id(),
            ]);

            if (! $scheduledAt) {
                if (config('queue.default') === 'sync') {
                    app()->runningInConsole()
                        ? \App\Jobs\SendMobilePushCampaign::dispatchSync($campaign->id)
                        : \App\Jobs\SendMobilePushCampaign::dispatchAfterResponse($campaign->id);
                } else {
                    \App\Jobs\SendMobilePushCampaign::dispatch($campaign->id)->onQueue('default')->afterCommit();
                }
            }

            return $campaign;
        } catch (\Throwable $e) {
            Log::warning('broadcast: queue push campaign failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Get immediate notifications for user
     */
    public function getImmediateNotifications(User $user)
    {
        return $user->notifications()
            ->immediate()
            ->unread()
            ->whereNull('shown_at')
            ->notExpired()
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Mark notification as shown
     */
    public function markAsShown(Notification $notification): void
    {
        $notification->markAsShown();
    }

    /* ================================
     * Team Transfer Notifications
     * ================================ */

    /**
     * แจ้งเตือน: มีคำขอย้ายทีมใหม่ (ถึงแม่ทีมเดิม)
     *
     * @param  User  $sponsor  แม่ทีมเดิม
     * @param  array  $requestData  ข้อมูลคำขอ
     */
    public function notifyTeamTransferRequest(User $sponsor, array $requestData): Notification
    {
        return $this->create(
            $sponsor,
            'team_transfer_request',
            '🔔 มีคำขอย้ายทีมใหม่',
            sprintf(
                '%s ขอย้ายไปยังแม่ทีมใหม่ กรุณาพิจารณาอนุมัติ',
                $requestData['member_name'] ?? 'สมาชิก'
            ),
            $requestData,
            $requestData['action_url'] ?? route('user.team-transfer.approvals'),
            'ดูคำขอ',
            'high',
            true,
            false,
            '🔄',
            'yellow'
        );
    }

    /**
     * แจ้งเตือน: คำขออนุมัติแล้ว (ถึงสมาชิก)
     *
     * @param  User  $member  สมาชิก
     */
    public function notifyTeamTransferApproved(User $member, array $requestData): Notification
    {
        return $this->create(
            $member,
            'team_transfer_approval',
            '✅ คำขอย้ายทีมได้รับการอนุมัติ',
            'แม่ทีมเดิมอนุมัติคำขอแล้ว กรุณาชำระค่าธรรมเนียม เพื่อดำเนินการต่อ',
            $requestData,
            $requestData['action_url'] ?? null,
            'ชำระเงิน',
            'high',
            true,
            false,
            '✅',
            'green'
        );
    }

    /**
     * แจ้งเตือน: คำขอถูกปฏิเสธ (ถึงสมาชิก)
     *
     * @param  User  $member  สมาชิก
     */
    public function notifyTeamTransferRejected(User $member, array $requestData): Notification
    {
        return $this->create(
            $member,
            'team_transfer',
            '❌ คำขอย้ายทีมถูกปฏิเสธ',
            sprintf(
                'แม่ทีมเดิมปฏิเสธคำขอของคุณ เหตุผล: %s',
                $requestData['rejection_reason'] ?? 'ไม่ระบุ'
            ),
            $requestData,
            $requestData['action_url'] ?? null,
            'ดูรายละเอียด',
            'normal',
            false,
            false,
            '❌',
            'red'
        );
    }

    /**
     * แจ้งเตือน: ชำระเงินแล้ว (ถึง Admin)
     *
     * @param  array  $admins  รายการ admin users
     * @return int จำนวนการแจ้งเตือนที่ส่ง
     */
    public function notifyTeamTransferPaid(array $admins, array $requestData): int
    {
        $count = 0;
        foreach ($admins as $admin) {
            $this->create(
                $admin,
                'team_transfer',
                '💰 มีคำขอย้ายทีมชำระเงินแล้ว',
                sprintf(
                    '%s ชำระค่าธรรมเนียมแล้ว กรุณาดำเนินการย้ายทีม',
                    $requestData['member_name'] ?? 'สมาชิก'
                ),
                $requestData,
                $requestData['action_url'] ?? null,
                'ดำเนินการ',
                'high',
                true,
                false,
                '💰',
                'blue'
            );
            $count++;
        }

        return $count;
    }

    /**
     * แจ้งเตือน: ย้ายทีมสำเร็จ (ถึงสมาชิก)
     *
     * @param  User  $member  สมาชิก
     */
    public function notifyTeamTransferCompletedToMember(User $member, array $requestData): Notification
    {
        return $this->create(
            $member,
            'team_transfer_completed',
            '🎉 ย้ายทีมสำเร็จ!',
            sprintf(
                'คุณได้ย้ายไปยังแม่ทีม %s เรียบร้อยแล้ว',
                $requestData['new_sponsor_name'] ?? 'แม่ทีมใหม่'
            ),
            $requestData,
            $requestData['action_url'] ?? null,
            'ดูรายละเอียด',
            'normal',
            true,
            false,
            '🎉',
            'green'
        );
    }

    /**
     * แจ้งเตือน: ลูกทีมย้ายออก (ถึงแม่ทีมเดิม)
     *
     * @param  User  $oldSponsor  แม่ทีมเดิม
     */
    public function notifyTeamMemberLeft(User $oldSponsor, array $requestData): Notification
    {
        return $this->create(
            $oldSponsor,
            'team_transfer',
            '📤 ลูกทีมย้ายออก',
            sprintf(
                '%s ได้ย้ายไปยังแม่ทีมใหม่แล้ว',
                $requestData['member_name'] ?? 'สมาชิก'
            ),
            $requestData,
            null,
            null,
            'low',
            false,
            false,
            '📤',
            'gray'
        );
    }

    /**
     * แจ้งเตือน: ลูกทีมใหม่เข้าร่วม (ถึงแม่ทีมใหม่)
     *
     * @param  User  $newSponsor  แม่ทีมใหม่
     */
    public function notifyNewTeamMember(User $newSponsor, array $requestData): Notification
    {
        return $this->create(
            $newSponsor,
            'team_transfer',
            '📥 ลูกทีมใหม่เข้าร่วม',
            sprintf(
                '%s ได้ย้ายเข้ามาเป็นลูกทีมของคุณแล้ว',
                $requestData['member_name'] ?? 'สมาชิก'
            ),
            $requestData,
            null,
            null,
            'normal',
            false,
            false,
            '📥',
            'green'
        );
    }

    /**
     * แจ้งเตือน: คำขอถูกยกเลิก (ถึงสมาชิก + แม่ทีม)
     *
     * @param  User  $member  สมาชิก
     * @param  User  $sponsor  แม่ทีมเดิม
     */
    public function notifyTeamTransferCancelled(User $member, User $sponsor, array $requestData): array
    {
        $notifications = [];

        // แจ้งเตือนสมาชิก
        $notifications['member'] = $this->create(
            $member,
            'team_transfer',
            '🚫 คำขอย้ายทีมถูกยกเลิก',
            'คำขอย้ายทีมของคุณถูกยกเลิกแล้ว',
            $requestData,
            $requestData['action_url'] ?? null,
            null,
            'low',
            false,
            false,
            '🚫',
            'gray'
        );

        // แจ้งเตือนแม่ทีมเดิม
        $notifications['sponsor'] = $this->create(
            $sponsor,
            'team_transfer',
            '🚫 คำขอย้ายทีมถูกยกเลิก',
            sprintf(
                '%s ยกเลิกคำขอย้ายทีมแล้ว',
                $requestData['member_name'] ?? 'สมาชิก'
            ),
            $requestData,
            null,
            null,
            'low',
            false,
            false,
            '🚫',
            'gray'
        );

        return $notifications;
    }

    // ========================================
    // Debt Notifications — แจ้งเตือนเกี่ยวกับหนี้
    // ========================================

    /**
     * แจ้งเตือน: มีหนี้ค้างชำระใหม่
     */
    public function notifyDebtCreated(User $user, \App\Models\WalletDebt $debt): Notification
    {
        return $this->createForModel(
            $user,
            $debt,
            'debt',
            'มีหนี้ค้างชำระใหม่',
            'คุณมีหนี้ค้างชำระจำนวน ฿'.number_format($debt->original_amount, 2).' เหตุผล: '.($debt->reason ?? 'ไม่ระบุ'),
            [
                'debt_id' => $debt->id,
                'amount' => $debt->original_amount,
                'source_type' => $debt->source_type,
            ],
            route('user.wallet.debts'),
            'ดูรายการหนี้',
            'high',
            true,
            true,
            '🔴',
            'red'
        );
    }

    /**
     * แจ้งเตือน: หักหนี้จากรายได้
     */
    public function notifyDebtCollected(User $user, float $amountCollected, float $remaining): Notification
    {
        return $this->create(
            $user,
            'debt',
            'หักหนี้จากรายได้',
            'ระบบหักหนี้จำนวน ฿'.number_format($amountCollected, 2).' จากรายได้ของคุณ ยอดหนี้คงเหลือ ฿'.number_format($remaining, 2),
            [
                'collected' => $amountCollected,
                'remaining' => $remaining,
            ],
            route('user.wallet.debts'),
            'ดูรายละเอียด',
            'normal',
            false,
            false,
            '💳',
            'orange'
        );
    }

    /**
     * แจ้งเตือน: ชำระหนี้ครบแล้ว
     */
    public function notifyDebtFullyPaid(User $user, \App\Models\WalletDebt $debt): Notification
    {
        return $this->createForModel(
            $user,
            $debt,
            'debt',
            'ชำระหนี้ครบแล้ว!',
            'หนี้จำนวน ฿'.number_format($debt->original_amount, 2).' ได้ชำระครบแล้ว ขอบคุณ',
            [
                'debt_id' => $debt->id,
                'original_amount' => $debt->original_amount,
            ],
            route('user.wallet.debts'),
            'ดูประวัติ',
            'normal',
            false,
            false,
            '✅',
            'green'
        );
    }

    /**
     * แจ้งเตือน: หนี้ได้รับการยกเว้น
     */
    public function notifyDebtWaived(User $user, \App\Models\WalletDebt $debt): Notification
    {
        return $this->createForModel(
            $user,
            $debt,
            'debt',
            'หนี้ได้รับการยกเว้น',
            'หนี้จำนวน ฿'.number_format($debt->remaining_amount, 2).' ได้รับการยกเว้น'.($debt->waive_reason ? ' เหตุผล: '.$debt->waive_reason : ''),
            [
                'debt_id' => $debt->id,
                'waived_amount' => $debt->remaining_amount,
            ],
            route('user.wallet.debts'),
            'ดูรายละเอียด',
            'normal',
            false,
            false,
            '🟡',
            'yellow'
        );
    }
}
