<?php

namespace App\Services;

use App\Models\CryptoTransaction;
use App\Models\DeliveryHandover;
use App\Models\FreshMarketOrder;
use App\Models\KycVerification;
use App\Models\MlmTeamTransferRequest;
use App\Models\Notification;
use App\Models\PartyReport;
use App\Models\RankBonusPayout;
use App\Models\RankPromotion;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderVehicleRequest;
use App\Models\ShopOrderCase;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\VendorStore;
use App\Models\WithdrawalRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ปิดแจ้งเตือนแอดมินของงานที่เคลียร์แล้ว (ตัวเลขกระดิ่งต้องตรงกับงานที่ยังรอจริง)
 *
 * แจ้งเตือนหนึ่งเรื่องส่งให้แอดมินทุกคน คนละแถว — คนหนึ่งอนุมัติไปแล้ว อีกคนต้องไม่เห็นเลขค้าง
 * ดูจาก "สถานะจริงของงาน" ตอนโหลดกระดิ่ง ไม่ผูกกับ event ของ model เพราะหลายจุดเปลี่ยนสถานะด้วย query ตรงๆ
 * (event ไม่ยิง) และแบบนี้แจ้งเตือนเก่าที่ค้างอยู่ก่อนแล้วก็หายเองด้วย
 *
 * ปิด = ทำเครื่องหมายอ่านแล้ว (ยังเปิดดูย้อนหลังได้ ไม่ลบ)
 * เรื่องที่ไม่มีสถานะ "เสร็จ" ให้ตรวจ (แจ้งให้ทราบ / คืนเงินช่องทางเดิม) ไม่ยุ่ง — แอดมินกดอ่านเอง
 */
class AdminNotificationSettler
{
    /** ประเภทแจ้งเตือนที่มีงานให้แอดมินทำ */
    private const TYPES = [
        'withdrawal', 'kyc', 'ticket', 'seller_application', 'team_transfer', 'rank_approval_needed', RankBonusPayoutService::NOTIFY_TYPE,
        'shop_order_case', 'party_report', 'handover_disputed', 'rider_admin', FreshMarketOrderNotifier::TYPE,
    ];

    /** ออเดอร์ตลาดไทยพร้อมที่เดินต่อหรือจบแล้ว = ไม่ต้องหาไรเดอร์ให้แล้ว */
    private const FRESH_MOVED_ON = [
        FreshMarketOrder::STATUS_DELIVERING, FreshMarketOrder::STATUS_DELIVERED,
        FreshMarketOrder::STATUS_COMPLETED, FreshMarketOrder::STATUS_CANCELLED,
    ];

    /**
     * ปิดแจ้งเตือนของงานที่เคลียร์แล้วให้ผู้ใช้คนนี้ (เรียกก่อนนับ/แสดงกระดิ่ง)
     *
     * บัญชีที่ไม่ใช่ทีมงาน = ไม่ query อะไรเลย · ตรวจไม่สำเร็จ = ไม่ปิด (กระดิ่งต้องไม่พังเพราะส่วนนี้)
     *
     * @return int จำนวนแจ้งเตือนที่ปิด
     */
    public function settle(?User $user): int
    {
        if (! $user || ! $this->isStaff($user)) {
            return 0;
        }

        try {
            $done = [];
            Notification::query()
                ->where('user_id', $user->id)
                ->unread()
                ->whereIn('type', self::TYPES)
                ->select(['id', 'type', 'data', 'notifiable_type', 'notifiable_id', 'action_url', 'action_text', 'created_at'])
                ->chunkById(500, function (Collection $rows) use (&$done) {
                    $done = array_merge($done, $this->finishedIds($rows));
                });

            foreach (array_chunk($done, 500) as $ids) {
                Notification::query()->whereIn('id', $ids)->unread()->update(['is_read' => true, 'read_at' => now()]);
            }

            return count($done);
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    /**
     * กล่องแจ้งเตือนในแอปเป็นสำเนาคนละตาราง (user_notifications) → ตามสถานะอ่านของต้นฉบับ เฉพาะเรื่องงานแอดมิน
     */
    public function settleAppInbox(?User $user): void
    {
        if (! $user || ! $this->isStaff($user)) {
            return;
        }

        $this->settle($user);

        try {
            $copies = UserNotification::query()
                ->where('user_id', $user->id)
                ->unread()
                ->whereIn('data->source_type', self::TYPES)
                ->get(['id', 'data'])
                ->mapWithKeys(fn (UserNotification $n) => [$n->id => (int) ($n->data['source_notification_id'] ?? 0)]);

            foreach ($copies->filter()->chunk(500) as $chunk) {
                $read = Notification::query()->whereIn('id', $chunk->values())->read()->pluck('id')->flip();
                $ids = $chunk->filter(fn (int $sourceId) => $read->has($sourceId))->keys();
                if ($ids->isNotEmpty()) {
                    UserNotification::query()->whereIn('id', $ids)->update(['is_read' => true, 'read_at' => now()]);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** คนที่ได้รับแจ้งเตือนงานแอดมิน: ทีมงาน หรือคนที่ได้สิทธิ์เฉพาะเรื่อง (คอลัมน์ permissions เดิม) */
    private function isStaff(User $user): bool
    {
        return $user->isStaffAccount() || ! empty($user->permissions);
    }

    /**
     * @param  Collection<int, Notification>  $rows
     * @return array<int, int>
     */
    private function finishedIds(Collection $rows): array
    {
        $done = [];
        foreach ($rows->groupBy(fn (Notification $n) => $this->kindOf($n)) as $kind => $items) {
            $finished = match ($kind) {
                'withdrawal' => $this->gone($items, fn ($n) => $n->notifiable_id, WithdrawalRequest::pending()),
                'withdrawal_payout' => $this->gone($items, fn ($n) => $this->ref($n, 'withdrawal_request_id'), WithdrawalRequest::open()),
                'withdrawal_tpix' => $this->gone($items, fn ($n) => $this->ref($n, 'crypto_transaction_id'), CryptoTransaction::query()->where('status', 'pending')),
                'kyc' => $this->gone($items, fn ($n) => $n->notifiable_id, KycVerification::pending()),
                'seller_application' => $this->gone($items, fn ($n) => $this->ref($n, 'store_id'), VendorStore::query()->where('status', 'pending')),
                'team_transfer' => $this->gone($items, fn ($n) => $this->ref($n, 'request_id'), MlmTeamTransferRequest::query()->whereIn('status', [MlmTeamTransferRequest::STATUS_PAID, MlmTeamTransferRequest::STATUS_PROCESSING])),
                'rank' => $this->gone($items, fn ($n) => $this->ref($n, 'promotion_id'), RankPromotion::pending()),
                'rank_bonus' => $this->gone($items, fn ($n) => $this->ref($n, 'payout_id'), RankBonusPayout::pending()),
                'shop_case' => $this->gone($items, fn ($n) => $this->ref($n, 'case_id'), ShopOrderCase::query()->awaitingDecision()),
                'party_report' => $this->gone($items, fn ($n) => $this->ref($n, 'report_id'), PartyReport::query()->where('status', 'open')),
                'handover' => $this->gone($items, fn ($n) => $this->ref($n, 'job_id'), DeliveryHandover::query()->where('status', DeliveryHandover::STATUS_DISPUTED), 'rider_job_id'),
                'rider_application' => $this->gone($items, fn ($n) => $this->ref($n, 'rider_id'), Rider::query()->where('status', 'pending')),
                'rider_recheck' => $this->gone($items, fn ($n) => $this->ref($n, 'rider_id'), Rider::query()->whereNotNull('documents_changed_at')),
                'rider_vehicle' => $this->gone($items, fn ($n) => $this->ref($n, 'request_id'), RiderVehicleRequest::pending()),
                'rider_cod' => $this->gone($items, fn ($n) => $this->ref($n, 'job_id'), RiderJob::query()->whereNull('cod_settled_at')),
                'ticket' => $this->answeredTickets($items),
                'shop_case_batch' => $this->finishedCaseBatches($items),
                'rider_job' => $this->movedOnJobs($items),
                'fresh_order' => $this->movedOnFreshOrders($items),
                default => [],
            };
            $done = array_merge($done, $finished);
        }

        return $done;
    }

    /**
     * แจ้งเตือนนี้เป็นงานแบบไหน ('' = ไม่ใช่งานที่ตรวจได้ ไม่ยุ่ง)
     *
     * แอดมินก็เป็นผู้ใช้คนหนึ่ง: ผลถอนเงิน/KYC/ตั๋วของตัวเองใช้ type เดียวกัน → แยกด้วยลิงก์ที่ชี้ไปหน้า /admin/
     */
    private function kindOf(Notification $n): string
    {
        $type = (string) $n->type;
        $data = $this->data($n);

        if ($type === RankBonusPayoutService::NOTIFY_TYPE) {
            return 'rank_bonus';
        }

        if ($type === 'rank_approval_needed') {
            return 'rank';
        }

        if ($type === FreshMarketOrderNotifier::TYPE) {
            // ยกเลิกไปแล้วตั้งแต่ตอนแจ้ง = แจ้งให้ทราบเฉยๆ
            return ($data['role'] ?? null) === 'admin' && ($data['status'] ?? null) !== FreshMarketOrder::STATUS_CANCELLED ? 'fresh_order' : '';
        }

        if ($type === 'rider_admin') {
            return match (true) {
                in_array($data['event'] ?? null, ['rider_application', 'rider_documents_complete'], true) => 'rider_application',
                in_array($data['event'] ?? null, ['rider_document_changed', 'rider_vehicle_changed'], true) => 'rider_recheck',
                ($data['event'] ?? null) === 'rider_vehicle_request' => 'rider_vehicle',
                isset($data['shortfall']) => 'rider_cod',
                // แจ้งผลที่ระบบ/แอดมินทำไปแล้ว ไม่มีงานให้ทำต่อ
                isset($data['resolution']), ($data['event'] ?? null) === 'no_rider_auto_cancelled' => '',
                isset($data['job_id']) => 'rider_job',
                default => '',
            };
        }

        if (! str_contains((string) parse_url((string) $n->action_url, PHP_URL_PATH), '/admin/')) {
            return '';
        }

        return match ($type) {
            'withdrawal' => match (true) {
                isset($data['withdrawal_request_id']) => 'withdrawal_payout',
                isset($data['crypto_transaction_id']) => 'withdrawal_tpix',
                $n->notifiable_type === WithdrawalRequest::class => 'withdrawal',
                default => '',
            },
            'kyc' => $n->notifiable_type === KycVerification::class ? 'kyc' : '',
            'ticket' => $n->notifiable_type === Ticket::class ? 'ticket' : '',
            'seller_application' => empty($data['auto_approved']) ? 'seller_application' : '',
            'team_transfer' => 'team_transfer',
            'shop_order_case' => isset($data['case_id']) ? 'shop_case' : 'shop_case_batch',
            'party_report' => 'party_report',
            'handover_disputed' => 'handover',
            default => '',
        };
    }

    /**
     * งานที่ไม่อยู่ในคิว "ยังรอ" แล้ว (เปลี่ยนสถานะหรือถูกลบ)
     *
     * @param  Collection<int, Notification>  $items
     * @param  callable(Notification): ?int  $refOf
     * @param  Builder  $stillOpen  query ของงานที่ยังรออยู่
     * @return array<int, int>
     */
    private function gone(Collection $items, callable $refOf, Builder $stillOpen, string $column = 'id'): array
    {
        $refs = $items->mapWithKeys(fn (Notification $n) => [$n->id => (int) $refOf($n)])->filter();
        if ($refs->isEmpty()) {
            return [];
        }

        $open = $stillOpen->whereIn($column, $refs->unique()->values())->pluck($column)->flip();

        return $refs->reject(fn (int $ref) => $open->has($ref))->keys()->all();
    }

    /**
     * ตั๋วที่ปิดแล้ว หรือทีมงานตอบลูกค้าไปแล้ว · "ยังไม่มีผู้รับผิดชอบ" = มีคนรับแล้ว
     *
     * @param  Collection<int, Notification>  $items
     * @return array<int, int>
     */
    private function answeredTickets(Collection $items): array
    {
        $waiting = Ticket::awaitingStaff()->whereIn('id', $items->pluck('notifiable_id')->unique()->values())->pluck('assigned_to', 'id');

        return $items->filter(fn (Notification $n) => ! $waiting->has($n->notifiable_id)
            || ($n->action_text === 'มอบหมายงาน' && $waiting->get($n->notifiable_id) !== null))->pluck('id')->all();
    }

    /**
     * แจ้งรวมหลายเรื่อง ("มี 5 เรื่องที่ร้านปฏิเสธ…") — ปิดเมื่อเรื่องที่แจ้งถึงรอบนั้นตัดสินครบแล้ว
     *
     * @param  Collection<int, Notification>  $items
     * @return array<int, int>
     */
    private function finishedCaseBatches(Collection $items): array
    {
        $oldestOpen = ShopOrderCase::query()->awaitingDecision()->whereNotNull('admin_notified_at')->min('admin_notified_at');

        return $items->filter(fn (Notification $n) => $oldestOpen === null || $this->after($oldestOpen, $n->created_at))->pluck('id')->all();
    }

    /**
     * งานส่งที่มีไรเดอร์รับใหม่ หรือจบไปแล้วหลังแจ้งเตือน
     *
     * งานที่จบก่อนแจ้ง (เช่น "ส่งไม่สำเร็จ ต้องประสานคืนของ") ไม่ปิดให้ — ระบบไม่รู้ว่าคืนของแล้วหรือยัง
     *
     * @param  Collection<int, Notification>  $items
     * @return array<int, int>
     */
    private function movedOnJobs(Collection $items): array
    {
        $refs = $items->mapWithKeys(fn (Notification $n) => [$n->id => (int) $this->ref($n, 'job_id')]);
        $jobs = RiderJob::query()->whereIn('id', $refs->unique()->values())
            ->get(['id', 'accepted_at', 'completed_at', 'cancelled_at', 'failed_at'])->keyBy('id');

        return $items->filter(function (Notification $n) use ($refs, $jobs) {
            $job = $jobs->get($refs[$n->id]);

            return ! $job || collect([$job->accepted_at, $job->completed_at, $job->cancelled_at, $job->failed_at])
                ->contains(fn ($at) => $this->after($at, $n->created_at));
        })->pluck('id')->all();
    }

    /**
     * ออเดอร์ตลาดไทยพร้อมที่แก้ปัญหาแล้ว (เรียกไรเดอร์ใหม่ได้ / ยกเลิกคืนเงิน / ส่งสำเร็จ)
     *
     * @param  Collection<int, Notification>  $items
     * @return array<int, int>
     */
    private function movedOnFreshOrders(Collection $items): array
    {
        $refs = $items->mapWithKeys(fn (Notification $n) => [$n->id => (int) $this->ref($n, 'order_id')])->filter();
        $status = FreshMarketOrder::query()->whereIn('id', $refs->unique()->values())->pluck('order_status', 'id');

        return $items->filter(function (Notification $n) use ($refs, $status) {
            if (! $refs->has($n->id)) {
                return false;
            }
            $now = $status->get($refs[$n->id]);
            $then = $this->data($n)['status'] ?? null;

            return $now === null
                || in_array($now, self::FRESH_MOVED_ON, true)
                || ($then === FreshMarketOrder::STATUS_DELIVERY_FAILED && $now !== FreshMarketOrder::STATUS_DELIVERY_FAILED);
        })->pluck('id')->all();
    }

    private function after(CarbonInterface|string|null $moment, ?CarbonInterface $notifiedAt): bool
    {
        return $moment !== null && $notifiedAt !== null && Carbon::parse($moment)->gt($notifiedAt);
    }

    private function ref(Notification $n, string $key): ?int
    {
        $value = $this->data($n)[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * ข้อมูลแนบ — RankingService บันทึกเป็น JSON ซ้อนสองชั้น จึงอาจอ่านได้เป็นข้อความ
     *
     * @return array<string, mixed>
     */
    private function data(Notification $n): array
    {
        $data = $n->data;
        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        return is_array($data) ? $data : [];
    }
}
