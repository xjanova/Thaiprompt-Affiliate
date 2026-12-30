<?php

namespace App\Services\AdminApp\WorkAlerts;

use App\Http\Controllers\Api\Admin\Approvals\RiderJobsController;
use App\Http\Controllers\Api\Admin\OpsSummaryController;
use App\Models\FortuneReading;
use App\Models\KycVerification;
use App\Models\MlmCommission;
use App\Models\OrderRefundRequest;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderVehicleRequest;
use App\Models\ShopOrderCase;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WithdrawalRequest;
use App\Services\AdminApp\CustomerRequestQueue;
use App\Services\AdminApp\FortuneBillBuckets;
use App\Services\AdminApp\StuckReadingFinder;
use App\Services\AdminWorkQueueService;
use App\Services\Payment\ReceivingAccountWatch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * 📋 รายชื่องานที่แอปแอดมินเตือน — ที่เดียวของ "งานไหนดัง งานไหนแค่แจ้ง" + คิวรีของแต่ละงาน
 *
 * - alarm  = ดัง 1 นาทีจนกว่าจะมีคนกดจัดการ (ลูกค้ารอเงิน/รอคำตอบอยู่ตอนนี้)
 * - notice = แจ้งเตือนธรรมดา (งานที่รอได้เป็นชั่วโมง)
 *   แต่ละเครื่องเปลี่ยนระดับเองได้ในหน้าตั้งค่าเสียงเตือนของแอป (เก็บในเครื่อง)
 * - นิยามของแต่ละงานใช้คิวรีชุดเดียวกับหน้าคิวจริง — ห้ามเขียนเงื่อนไขใหม่ที่นี่
 * - permission: คนไม่มีสิทธิ์นี้จัดการงานไม่ได้ → without = 'none' ไม่ส่งเลย · 'notice' ลดเหลือแจ้งธรรมดา
 */
class WorkAlertCatalog
{
    public const LEVEL_ALARM = 'alarm';

    public const LEVEL_NOTICE = 'notice';

    public const LEVEL_NONE = 'none';

    /** ดึงงานต่อชนิดไม่เกินนี้ (เกินแล้วยังนับจำนวนจริงให้) */
    private const LIMIT = 500;

    private const MONEY = 'approve_withdrawals';

    /**
     * route = หน้าในแอปรุ่นใหม่ · legacy_route = หน้าที่แอปรุ่นเก่า (ก่อนมีเสียงเตือน) เปิดได้
     *
     * @var array<string, array{label: string, hint: string, level: string, route: string, legacy_route: string, emoji: string, permission?: string, without?: string}>
     */
    public const TYPES = [
        'customer_requests' => [
            'label' => 'ลูกค้าขอคุยกับแอดมิน', 'hint' => 'ลูกค้าพิมพ์ขอคุยกับคนและยังไม่มีใครตอบ',
            'level' => self::LEVEL_ALARM, 'route' => '/chat', 'legacy_route' => '/chat', 'emoji' => '🙋',
        ],
        'bills_awaiting' => [
            'label' => 'บิลดูดวงรอตรวจการโอน', 'hint' => 'ลูกค้าแจ้งโอนหรือส่งสลิปแล้ว รอแอดมินยืนยัน',
            'level' => self::LEVEL_ALARM, 'route' => '/work?tab=bills', 'legacy_route' => '/work?tab=bills', 'emoji' => '🧾',
        ],
        'topup_slips' => [
            'label' => 'สลิปเติมเงินรอตรวจ', 'hint' => 'โอนเข้าบัญชีบริษัทแล้ว ระบบตรวจสลิปเองไม่ผ่าน',
            'level' => self::LEVEL_ALARM, 'route' => '/finance/topup-slips', 'legacy_route' => '/home', 'emoji' => '💵',
            'permission' => self::MONEY, 'without' => self::LEVEL_NONE,
        ],
        'withdrawals_pending' => [
            'label' => 'คำขอถอนเงินใหม่', 'hint' => 'รออนุมัติก่อนโอน',
            'level' => self::LEVEL_ALARM, 'route' => '/work?tab=withdrawals', 'legacy_route' => '/work?tab=withdrawals', 'emoji' => '🏦',
            'permission' => self::MONEY, 'without' => self::LEVEL_NOTICE,
        ],
        'stuck_readings' => [
            'label' => 'บิลจ่ายแล้วค้าง', 'hint' => 'ลูกค้าจ่ายแล้วยังไม่ได้คำทำนาย',
            'level' => self::LEVEL_ALARM, 'route' => '/work?tab=stuck', 'legacy_route' => '/work?tab=stuck', 'emoji' => '⚠️',
        ],
        'shop_order_cases' => [
            'label' => 'ร้านไม่รับออเดอร์ที่จ่ายแล้ว', 'hint' => 'ลูกค้าจ่ายแล้วแต่ร้านปฏิเสธหรือเงียบ รอแอดมินตัดสิน',
            'level' => self::LEVEL_ALARM, 'route' => '/approvals/shop-cases', 'legacy_route' => '/approvals', 'emoji' => '🏪',
        ],
        'rider_jobs' => [
            'label' => 'งานไรเดอร์รอตัดสิน', 'hint' => 'หาไรเดอร์ไม่ได้ หรือลูกค้าแจ้งว่าไม่ได้รับของ',
            'level' => self::LEVEL_ALARM, 'route' => '/approvals/rider-jobs', 'legacy_route' => '/approvals/rider-jobs', 'emoji' => '🛵',
        ],
        'refund_requests' => [
            'label' => 'คำขอคืนเงินรอแอดมิน', 'hint' => 'ร้านตัดสินเองไม่ได้ ส่งต่อให้แอดมิน',
            'level' => self::LEVEL_NOTICE, 'route' => '/refunds', 'legacy_route' => '/approvals', 'emoji' => '↩️',
        ],
        'sms_unmatched' => [
            'label' => 'เงินเข้ายังไม่ผูกบิล', 'hint' => 'SMS ธนาคารที่จับคู่บิลเองไม่ได้',
            'level' => self::LEVEL_NOTICE, 'route' => '/work?tab=sms', 'legacy_route' => '/work?tab=sms', 'emoji' => '💬',
        ],
        'bank_alerts_silent' => [
            'label' => 'บัญชีรับเงินไม่มีแจ้งเตือน', 'hint' => 'ลูกค้าโอนเข้าแล้วเว็บอาจไม่เห็น ดูที่เว็บแอดมิน หน้าบัญชีธนาคาร',
            'level' => self::LEVEL_NOTICE, 'route' => '/work?tab=sms', 'legacy_route' => '/work?tab=sms', 'emoji' => '🔕',
        ],
        'withdrawals_approved' => [
            'label' => 'อนุมัติถอนแล้วรอโอน', 'hint' => 'อนุมัติแล้วแต่ยังไม่ได้โอนเงินจริง',
            'level' => self::LEVEL_NOTICE, 'route' => '/work?tab=withdrawals&sub=approved', 'legacy_route' => '/work?tab=withdrawals', 'emoji' => '🏦',
            'permission' => self::MONEY, 'without' => self::LEVEL_NONE,
        ],
        'payout_accounts' => [
            'label' => 'บัญชีรับเงินรอยืนยัน', 'hint' => 'ตรวจหน้าสมุดบัญชีก่อนให้ถอนเงินได้',
            'level' => self::LEVEL_NOTICE, 'route' => '/finance/payout-accounts', 'legacy_route' => '/home', 'emoji' => '🏦',
            'permission' => self::MONEY, 'without' => self::LEVEL_NONE,
        ],
        'store_vat_requests' => [
            'label' => 'คำขอสถานะ VAT ของร้าน', 'hint' => 'ร้านขอเป็นผู้จดทะเบียนภาษีมูลค่าเพิ่ม',
            'level' => self::LEVEL_NOTICE, 'route' => '/approvals/vat', 'legacy_route' => '/home', 'emoji' => '🧾',
            'permission' => self::MONEY, 'without' => self::LEVEL_NONE,
        ],
        'tickets' => [
            'label' => 'ตั๋วซัพพอร์ตรอตอบ', 'hint' => 'สมาชิกเปิดตั๋วหรือตอบกลับมา',
            'level' => self::LEVEL_NOTICE, 'route' => '/approvals/tickets', 'legacy_route' => '/approvals/tickets', 'emoji' => '🎫',
        ],
        'seller_applications' => [
            'label' => 'คำขอเปิดร้าน', 'hint' => 'ร้านใหม่รออนุมัติ',
            'level' => self::LEVEL_NOTICE, 'route' => '/approvals/sellers', 'legacy_route' => '/approvals/sellers', 'emoji' => '🏪',
        ],
        'rider_applications' => [
            'label' => 'ใบสมัครไรเดอร์', 'hint' => 'ไรเดอร์ใหม่รออนุมัติ',
            'level' => self::LEVEL_NOTICE, 'route' => '/approvals/riders', 'legacy_route' => '/approvals/riders', 'emoji' => '🛵',
        ],
        'rider_documents' => [
            'label' => 'เอกสารไรเดอร์ที่ส่งใหม่', 'hint' => 'ไรเดอร์เปลี่ยนเอกสาร รอตรวจซ้ำ',
            'level' => self::LEVEL_NOTICE, 'route' => '/approvals/riders?status=documents_changed', 'legacy_route' => '/approvals/riders', 'emoji' => '📄',
        ],
        'rider_vehicle_requests' => [
            'label' => 'ไรเดอร์ขอเปลี่ยนรถ', 'hint' => 'เทียบคันเดิมกับคันใหม่แล้วอนุมัติที่เว็บแอดมิน หน้าไรเดอร์',
            'level' => self::LEVEL_NOTICE, 'route' => '/approvals/riders', 'legacy_route' => '/approvals/riders', 'emoji' => '🛵',
        ],
        'ekyc' => [
            'label' => 'ยืนยันตัวตนรอตรวจ', 'hint' => 'ระบบอ่านบัตรแล้วไม่มั่นใจ รอคนดู',
            'level' => self::LEVEL_NOTICE, 'route' => '/approvals/ekyc', 'legacy_route' => '/approvals/ekyc', 'emoji' => '🪪',
        ],
    ];

    /**
     * งานที่ขึ้นใน "ต้องจัดการตอนนี้" ของแอปแต่ไม่ส่งการเตือน (ทำเป็นรอบ ไม่มีใครรออยู่ตรงหน้า)
     *
     * @var array<string, array{label: string, hint: string, route: string, permission?: string}>
     */
    public const QUIET_TYPES = [
        'owner_payouts' => [
            'label' => 'เจ้าของบอทขอถอนรายได้', 'hint' => 'โอนจากแอปธนาคารแล้วกดยืนยัน',
            'route' => '/finance/owner-payouts', 'permission' => self::MONEY,
        ],
        'mlm_commissions' => [
            'label' => 'คอมมิชชันสายงานรออนุมัติ', 'hint' => 'ตรวจแล้วอนุมัติจ่าย', 'route' => '/approvals/mlm',
        ],
    ];

    public function __construct(private readonly AdminWorkQueueService $queues) {}

    /**
     * งานค้างของชนิดนี้ตอนนี้
     *
     * items: คีย์งาน → id ที่ใช้เปิดหน้างานนั้นตรง ๆ (คีย์ต้องคงที่ตลอดที่งานยังค้าง)
     *
     * oldest: เวลาที่ชิ้นเก่าสุดเริ่มรอ (คอลัมน์เดียวกับหน้าคิวของแต่ละงาน)
     *
     * @return array{items: array<string, string>, count: int, amount: float|null, oldest: CarbonInterface|null}
     */
    public function read(string $type, CarbonInterface $now): array
    {
        return match ($type) {
            // คีย์ = คำขอแรกที่ยังไม่มีใครรับ: แอดมินตอบแล้วลูกค้าขอใหม่ = งานใหม่ · พิมพ์ย้ำระหว่างรอ = งานเดิม
            'customer_requests' => $this->customerRequests($now),
            'stuck_readings' => $this->stuckReadings($now),
            'bills_awaiting' => $this->fromQuery(
                FortuneBillBuckets::applyStatus(FortuneBillBuckets::billedScope(FortuneReading::query()), 'awaiting', $now),
                FortuneBillBuckets::billAmountSql(),
                'COALESCE(slip_received_at, transfer_reported_at, paid_at, updated_at)'
            ),
            'withdrawals_pending' => $this->fromQuery(WithdrawalRequest::query()->pending(), 'amount'),
            'withdrawals_approved' => $this->fromQuery(WithdrawalRequest::query()->approved(), 'net_amount', 'COALESCE(approved_at, created_at)'),
            'sms_unmatched' => $this->fromQuery(OpsSummaryController::smsUnmatchedQuery($now), 'amount'),
            'bank_alerts_silent' => $this->fromIds(app(ReceivingAccountWatch::class)->needsAttention($now)) + ['oldest' => null],
            'rider_jobs' => $this->fromQuery(RiderJobsController::applyFilter(RiderJob::query(), 'needs_decision'), null, 'rider_jobs.created_at'),
            'refund_requests' => $this->fromQuery(
                OrderRefundRequest::query()->where('status', OrderRefundRequest::STATUS_ESCALATED),
                null,
                'COALESCE(escalated_at, created_at)'
            ),
            'shop_order_cases' => $this->fromQuery(ShopOrderCase::query()->awaitingDecision(), null, 'opened_at'),
            'seller_applications' => $this->fromQuery(VendorStore::query()->where('status', 'pending'), null, 'updated_at'),
            'rider_applications' => $this->fromQuery(Rider::query()->where('status', 'pending')),
            'rider_documents' => $this->fromQuery(Rider::query()->whereNotNull('documents_changed_at'), null, 'documents_changed_at'),
            'rider_vehicle_requests' => $this->fromQuery(RiderVehicleRequest::pending()),
            'ekyc' => $this->fromQuery(KycVerification::query()->ekyc()->where('status', 'pending'), null, 'COALESCE(processed_at, submitted_at, created_at)'),
            // ชุดเดียวกับตัวเลขบนแดชบอร์ดเว็บ
            'topup_slips', 'store_vat_requests' => $this->fromQuery($this->queues->queries()[$type]),
            'payout_accounts' => $this->fromQuery($this->queues->queries()[$type], null, 'verification_submitted_at'),
            'tickets' => $this->fromQuery($this->queues->queries()[$type], null, 'COALESCE(last_reply_at, created_at)'),
            'owner_payouts' => $this->fromQuery($this->queues->queries()[$type], 'amount - tax'),
            'mlm_commissions' => $this->fromQuery(MlmCommission::query()->where('status', 'pending'), 'commission_amount'),
        };
    }

    /**
     * ระดับการเตือนของผู้ใช้คนนี้ (ก่อนค่าที่ตั้งในเครื่อง)
     */
    public static function levelFor(string $type, User $user): string
    {
        $def = self::TYPES[$type] ?? null;
        if ($def === null) {
            return self::LEVEL_NONE;
        }

        return isset($def['permission']) && ! $user->hasPermission($def['permission'])
            ? ($def['without'] ?? self::LEVEL_NONE)
            : $def['level'];
    }

    /**
     * ข้อความ + หน้าที่เปิด ของการเตือนรอบนี้
     *
     * ⚠️ ข้อความขึ้นบนหน้าจอล็อก — ห้ามใส่ชื่อลูกค้า/เลขบัญชี
     *
     * @param  array{items: array<string, string>, count: int, amount: float|null}  $box
     * @param  array<int, string>  $fresh  คีย์งานใหม่
     * @return array{title: string, body: string, route: string}
     */
    public static function message(string $type, array $box, array $fresh): array
    {
        $count = $box['count'];
        $new = max(1, count($fresh));
        $amount = $box['amount'] !== null && $box['amount'] > 0 ? ' ('.number_format($box['amount'], 2).' บาท)' : '';

        $body = match ($type) {
            'customer_requests' => "มีคำขอใหม่ {$new} ราย รอแอดมินตอบทั้งหมด {$count} ราย",
            'bills_awaiting' => "ลูกค้าแจ้งโอนหรือส่งสลิปแล้ว รอตรวจ {$count} บิล{$amount}",
            'topup_slips' => "รอตรวจสลิป {$count} บิล ลูกค้ารอเงินเข้ากระเป๋า",
            'withdrawals_pending' => "รออนุมัติ {$count} รายการ{$amount}",
            'withdrawals_approved' => "อนุมัติแล้วรอโอน {$count} รายการ{$amount}",
            'stuck_readings' => "ลูกค้าจ่ายแล้วยังไม่ได้คำทำนาย {$count} บิล เปิดดูแล้วเลือกวิธีกู้",
            'shop_order_cases' => "ลูกค้าจ่ายแล้วแต่ร้านไม่รับ รอตัดสิน {$count} เรื่อง",
            'rider_jobs' => "งานส่งที่ระบบไปต่อเองไม่ได้ {$count} งาน",
            'refund_requests' => "รอแอดมินตัดสิน {$count} คำขอ",
            'sms_unmatched' => "SMS เงินเข้ารอจับคู่ {$count} รายการ{$amount}",
            'bank_alerts_silent' => "บัญชีรับเงิน {$count} บัญชีไม่ส่งแจ้งเตือนเข้าเว็บ เช็กมือถือที่ลง SMS Checker",
            'payout_accounts' => "รอตรวจหน้าสมุดบัญชี {$count} บัญชี",
            'store_vat_requests' => "รอตรวจทะเบียน VAT {$count} ร้าน",
            'tickets' => "รอทีมงานตอบ {$count} เรื่อง",
            'seller_applications' => "รออนุมัติ {$count} ร้าน",
            'rider_applications' => "รออนุมัติ {$count} คน",
            'rider_documents' => "รอตรวจเอกสาร {$count} คน",
            'rider_vehicle_requests' => "รออนุมัติรถคันใหม่ {$count} คน เปิดเว็บแอดมินเพื่อตรวจ",
            'ekyc' => "รอตรวจ {$count} ราย",
            default => "มีงานรอ {$count} รายการ",
        };

        return ['title' => self::TYPES[$type]['label'], 'body' => $body, 'route' => self::routeFor($type, $box['items'])];
    }

    /**
     * งานเหลือชิ้นเดียว → เปิดเข้าไปที่ชิ้นนั้นเลย (เฉพาะชนิดที่แอปมีหน้ารายชิ้น)
     *
     * @param  array<string, string>  $items
     */
    public static function routeFor(string $type, array $items): string
    {
        $only = count($items) === 1 ? (string) reset($items) : null;

        return match (true) {
            $only !== null && $type === 'customer_requests' => '/chat/'.$only,
            $only !== null && $type === 'tickets' => '/approvals/tickets/'.$only,
            default => self::TYPES[$type]['route'],
        };
    }

    /**
     * @return array{items: array<string, string>, count: int, amount: null, oldest: CarbonInterface|null}
     */
    private function customerRequests(CarbonInterface $now): array
    {
        $rows = CustomerRequestQueue::openRequestRows($now)
            ->groupBy('req.fortune_reading_id')
            ->selectRaw('req.fortune_reading_id AS rid, MIN(req.id) AS first_id, MIN(req.created_at) AS first_at')
            ->orderBy('first_id')
            ->limit(self::LIMIT)
            ->get();

        $items = [];
        foreach ($rows as $row) {
            $items['r'.$row->first_id] = (string) $row->rid;
        }

        return ['items' => $items, 'count' => count($items), 'amount' => null, 'oldest' => self::time($rows->min('first_at'))];
    }

    /**
     * @return array{items: array<string, string>, count: int, amount: null, oldest: CarbonInterface|null}
     */
    private function stuckReadings(CarbonInterface $now): array
    {
        $rows = OpsSummaryController::stuckReadingRows($now);

        return $this->fromIds($rows->pluck('id')->all())
            + ['oldest' => $rows->map(fn (FortuneReading $r) => StuckReadingFinder::stuckSince($r))->filter()->min()];
    }

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @return array{items: array<string, string>, count: int, amount: float|null, oldest: CarbonInterface|null}
     */
    private function fromQuery(Builder $query, ?string $amountSql = null, string $sinceSql = 'created_at'): array
    {
        $table = $query->getModel()->getTable();
        $totals = (clone $query)->toBase()
            ->selectRaw('COUNT(*) AS c, MIN('.$sinceSql.') AS oldest'.($amountSql !== null ? ', COALESCE(SUM('.$amountSql.'), 0) AS amt' : ''))
            ->first();
        $count = (int) ($totals->c ?? 0);

        return [
            'items' => $count === 0 ? [] : $this->fromIds(
                $query->toBase()->reorder($table.'.id', 'desc')->limit(self::LIMIT)->pluck($table.'.id')->all()
            )['items'],
            'count' => $count,
            'amount' => $amountSql !== null ? round((float) ($totals->amt ?? 0), 2) : null,
            'oldest' => self::time($totals->oldest ?? null),
        ];
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array{items: array<string, string>, count: int, amount: null}
     */
    private function fromIds(array $ids): array
    {
        $items = [];
        foreach ($ids as $id) {
            $items['i'.$id] = (string) $id;
        }

        return ['items' => $items, 'count' => count($items), 'amount' => null];
    }

    private static function time(mixed $at): ?CarbonInterface
    {
        return empty($at) ? null : Carbon::parse((string) $at);
    }
}
