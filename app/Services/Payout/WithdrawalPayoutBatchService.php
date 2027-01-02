<?php

namespace App\Services\Payout;

use App\Models\BankPayoutSetting;
use App\Models\User;
use App\Models\WithdrawalPayout;
use App\Models\WithdrawalPayoutBatch;
use App\Models\WithdrawalRequest;
use App\Services\KycAutoCheckService;
use App\Services\PayoutAccountVerificationService;
use App\Support\AdminErrorText;
use App\Support\ThaiBankCodes;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * 🏦 โอนเงินถอนเป็นรอบด้วยไฟล์ผ่าน SCB Business Anywhere (2027-01-02)
 *
 * เส้นทาง: เลือกคำขอที่อนุมัติแล้ว → ตรวจบัญชีทุกแถว → ได้ไฟล์แยกตามบริการโอน → อัปโหลดให้ธนาคาร → บันทึกผลรายแถว
 *
 * กติกาเงิน (ห้ามโอนซ้ำ):
 *   - อยู่ในไฟล์แล้ว = มีแถว withdrawal_payouts ที่ล็อกคำขอไว้ → เข้าไฟล์อื่น / โอนผ่าน API / แนบสลิป / ตีกลับ ไม่ได้
 *   - ไฟล์สร้างจากข้อมูลที่บันทึกตอนสร้างรอบเท่านั้น ดาวน์โหลดกี่ครั้งก็ได้ข้อมูลเดิม
 *   - ดาวน์โหลดแล้ว = ไฟล์อาจถึงธนาคารแล้ว → ยกเลิกทั้งรอบไม่ได้ ต้องบันทึกผลรายแถวตามรายงานธนาคาร
 */
class WithdrawalPayoutBatchService
{
    public const PROVIDER = 'scb_file';

    /** จำนวนรายการต่อการสร้างหนึ่งครั้ง (เพดานของเราเอง — คู่มือ SCB ไม่ได้ระบุเพดานต่อไฟล์) */
    public const MAX_ITEMS = 200;

    /** SCB โอนต่างธนาคาร/พร้อมเพย์ได้ไม่เกินนี้ต่อรายการ */
    public const INTERBANK_MAX = 2000000;

    /** แถวแรกของผู้รับเงินในชีท Payment ของเทมเพลต SCB */
    public const FIRST_ROW = 9;

    /**
     * ชื่อธนาคารในช่อง "เลือกธนาคาร" ของเทมเพลต SCB
     * คู่มือแสดงตัวอย่างไว้แค่ "กรุงเทพ" กับ "กสิกรไทย" — ชื่ออื่นใช้รูปแบบเดียวกัน ต้องเทียบกับเทมเพลตจริงก่อนใช้รอบแรก
     */
    private const TEMPLATE_BANKS = [
        '002' => 'กรุงเทพ',
        '004' => 'กสิกรไทย',
        '006' => 'กรุงไทย',
        '011' => 'ทหารไทยธนชาต',
        '014' => 'ไทยพาณิชย์',
        '022' => 'ซีไอเอ็มบีไทย',
        '024' => 'ยูโอบี',
        '025' => 'กรุงศรีอยุธยา',
        '030' => 'ออมสิน',
        '033' => 'อาคารสงเคราะห์',
        '034' => 'เพื่อการเกษตรและสหกรณ์การเกษตร',
        '066' => 'อิสลามแห่งประเทศไทย',
        '067' => 'ทิสโก้',
        '069' => 'เกียรตินาคินภัทร',
        '070' => 'ไอซีบีซี (ไทย)',
        '071' => 'ไทยเครดิต',
        '073' => 'แลนด์ แอนด์ เฮ้าส์',
    ];

    public function __construct(
        protected WithdrawalPayoutService $payouts,
        protected PayoutAccountVerificationService $accounts,
    ) {}

    /**
     * คำขอที่อนุมัติแล้ว ถึงวันโอน และยังไม่มีการโอนค้างอยู่ — เรียงตามลำดับที่ยื่น
     *
     * @return Collection<int, WithdrawalRequest>
     */
    public function candidates(): Collection
    {
        return WithdrawalRequest::approved()
            ->due()
            ->whereNotIn('id', WithdrawalPayout::query()->whereNotNull('active_withdrawal_id')->select('active_withdrawal_id'))
            ->with(['user', 'wallet', 'paymentMethod'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::MAX_ITEMS)
            ->get();
    }

    /**
     * ตรวจคำขอก่อนเข้าไฟล์ — คืนปลายทาง หรือเหตุผลที่เข้าไม่ได้
     *
     * @return array{ok: bool, reason?: string, product?: string, number?: string, bank_code?: string|null, name?: string}
     */
    public function check(WithdrawalRequest $withdrawal, User $admin): array
    {
        $no = fn (string $reason): array => ['ok' => false, 'reason' => $reason];

        if (! $withdrawal->isApproved()) {
            return $no('คำขอไม่ได้อยู่ในสถานะ "อนุมัติแล้ว รอโอน"');
        }
        if (! $withdrawal->isDue()) {
            return $no('ยังไม่ถึงวันโอนของรอบ');
        }
        // 🛡️ แยกหน้าที่: แอดมินห้ามโอนคำขอของตัวเอง
        if ((int) $withdrawal->user_id === (int) $admin->id) {
            return $no('เป็นคำขอของคุณเอง ต้องให้แอดมินคนอื่นโอน');
        }
        if ($reason = PayoutAccountVerificationService::approvalBlockedReason($withdrawal->paymentMethod, $withdrawal)) {
            return $no($reason);
        }

        $amount = round((float) $withdrawal->net_amount, 2);
        if ($amount <= 0) {
            return $no('ยอดโอนสุทธิเป็นศูนย์');
        }
        if (strtoupper((string) $withdrawal->currency) !== 'THB') {
            return $no('ไฟล์นี้โอนได้เฉพาะเงินบาท');
        }

        $details = is_array($withdrawal->payment_details) ? $withdrawal->payment_details : [];
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($details['account_name'] ?? '')));
        if ($name === '') {
            return $no('ไม่มีชื่อบัญชีผู้รับเงิน');
        }
        $kycName = $withdrawal->user ? $this->accounts->kycName($withdrawal->user) : null;
        if (blank($kycName)) {
            return $no('ไม่มีชื่อ KYC ให้เทียบกับชื่อบัญชี ตรวจแล้วโอนเองในหน้าคำขอ');
        }
        if ($this->plainName($name) !== $this->plainName($kycName)) {
            return $no('ชื่อบัญชีไม่ตรงกับ KYC ตรวจแล้วโอนเองในหน้าคำขอ');
        }

        $target = $this->target($withdrawal, $details);
        if (! $target['ok']) {
            return $target;
        }
        if ($target['product'] !== WithdrawalPayoutBatch::PRODUCT_SCB && $amount > self::INTERBANK_MAX) {
            return $no('ยอดเกิน 2,000,000 บาทต่อรายการ');
        }

        return $target + ['name' => $name];
    }

    /**
     * สร้างรอบโอนจากคำขอที่เลือก — แยกไฟล์ตามบริการโอน เพราะเทมเพลต SCB เลือกได้ไฟล์ละหนึ่งบริการ
     * มีรายการใดไม่ผ่าน = ไม่สร้างเลยทั้งชุด (แอดมินเห็นยอดรวมตรงกับที่เลือกเสมอ)
     *
     * @param  array<int, int|string>  $ids
     * @return Collection<int, WithdrawalPayoutBatch>
     *
     * @throws Exception
     */
    public function create(array $ids, User $admin, string $payerAccount, \DateTimeInterface $valueDate): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === [] || count($ids) > self::MAX_ITEMS) {
            throw new Exception('เลือกได้ครั้งละ 1 ถึง '.self::MAX_ITEMS.' รายการ');
        }
        if (! preg_match('/^\d{10}$/', $payerAccount)) {
            throw new Exception('เลขบัญชีบริษัทต้องเป็นตัวเลข 10 หลัก');
        }

        try {
            return DB::transaction(function () use ($ids, $admin, $payerAccount, $valueDate) {
                // ล็อกเรียงตาม id เสมอ กันสองรอบล็อกไขว้กัน
                $rows = WithdrawalRequest::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                if ($rows->count() !== count($ids)) {
                    throw new Exception('ไม่พบคำขอบางรายการ กรุณาเปิดหน้าใหม่แล้วเลือกอีกครั้ง');
                }
                $rows->load(['user', 'paymentMethod']);

                $groups = [];
                foreach ($rows->sortBy([['created_at', 'asc'], ['id', 'asc']]) as $row) {
                    if (WithdrawalPayout::blocksWithdrawal((int) $row->id)) {
                        throw new Exception($row->request_id.': อยู่ในไฟล์โอนหรือกำลังโอนผ่าน SCB อยู่แล้ว');
                    }
                    $check = $this->check($row, $admin);
                    if (! $check['ok']) {
                        throw new Exception($row->request_id.': '.$check['reason']);
                    }
                    $groups[$check['product']][] = [$row, $check];
                }

                $batches = collect();
                foreach (array_keys(WithdrawalPayoutBatch::PRODUCTS) as $product) {
                    if (isset($groups[$product])) {
                        $batches->push($this->createOne($product, $groups[$product], $admin, $payerAccount, $valueDate));
                    }
                }

                return $batches;
            });
        } catch (UniqueConstraintViolationException) {
            throw new Exception('มีรายการที่ถูกสั่งโอนพร้อมกันจากอีกหน้าจอ กรุณาเปิดหน้าใหม่แล้วเลือกอีกครั้ง');
        }
    }

    /**
     * ไฟล์ Excel ที่ตำแหน่งช่องตรงกับชีท Payment ของเทมเพลต SCB (ผู้รับเริ่มแถว 9 คอลัมน์ B–G)
     * ข้อความทุกช่องเขียนเป็น string ตรง ๆ — เลข 0 นำหน้าไม่หาย และชื่อที่ขึ้นต้นด้วย = ไม่กลายเป็นสูตร
     */
    public function spreadsheet(WithdrawalPayoutBatch $batch): string
    {
        $product = WithdrawalPayoutBatch::PRODUCTS[$batch->product];
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Payment');
        $text = fn (string $cell, string $value) => $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);

        $text('A2', 'อ้างอิงไฟล์รายการ (เทมเพลตสร้างให้)');
        $text('D2', 'อ้างอิงกลุ่มรายการ');
        $text('E2', $batch->batch_ref);
        $text('A3', 'เลขที่บัญชีตัดเงิน');
        $text('C3', $batch->payer_account_no);
        $text('D3', 'เลือกบริการโอน/ชำระเงิน');
        $text('E3', $product[1]);
        $text('A4', 'เลขที่บัญชีหักค่าธรรมเนียม');
        $text('C4', $batch->payer_account_no);
        $text('E4', (string) $product[2]);
        $text('A5', 'วันที่รายการมีผล');
        $text('C5', $batch->value_date->format('d/m/Y'));

        foreach (['A' => 'ลำดับที่', 'B' => 'เลือกธนาคาร', 'C' => 'เลขที่บัญชี / หมายเลขพร้อมเพย์', 'D' => 'ชื่อผู้รับเงิน', 'E' => 'จำนวนเงิน', 'F' => 'อ้างอิงรายการ', 'G' => 'หักค่าธรรมเนียมจาก'] as $col => $label) {
            $text($col.'8', $label);
        }

        $r = self::FIRST_ROW;
        foreach ($batch->payouts as $i => $p) {
            $text('A'.$r, (string) ($i + 1));
            $text('B'.$r, $this->templateBank($p));
            $text('C'.$r, (string) ($p->payee_account_no ?: $p->payee_proxy_id));
            $text('D'.$r, (string) $p->payee_name);
            $sheet->setCellValueExplicit('E'.$r, (string) $p->amount, DataType::TYPE_NUMERIC);
            $text('F'.$r, $p->partner_transaction_id);
            $text('G'.$r, 'Payer (OUR)');
            $r++;
        }

        $sheet->getStyle('E'.self::FIRST_ROW.':E'.max(self::FIRST_ROW, $r - 1))->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle('A8:G8')->getFont()->setBold(true);
        foreach (['A' => 12, 'B' => 30, 'C' => 30, 'D' => 34, 'E' => 26, 'F' => 22, 'G' => 20] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        ob_start();
        try {
            (new Xlsx($book))->save('php://output');

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            $book->disconnectWorksheets();
        }
    }

    /**
     * จดว่าดาวน์โหลดแล้ว (ต้องเรียกก่อนส่งไฟล์ออก — หลังจากนี้ยกเลิกทั้งรอบไม่ได้)
     *
     * @throws Exception
     */
    public function markDownloaded(WithdrawalPayoutBatch $batch, User $admin): WithdrawalPayoutBatch
    {
        return DB::transaction(function () use ($batch, $admin) {
            $locked = $this->lockOpen($batch);
            $locked->update([
                'download_count' => $locked->download_count + 1,
                'first_downloaded_at' => $locked->first_downloaded_at ?? now(),
            ]);
            Log::info('withdrawal-batch: ดาวน์โหลดไฟล์โอน', ['batch' => $locked->batch_ref, 'admin_id' => $admin->id, 'times' => $locked->download_count]);

            return $locked;
        });
    }

    /**
     * ยกเลิกรอบที่ยังไม่เคยดาวน์โหลด → คำขอทุกรายการกลับไปรอโอน
     *
     * @throws Exception
     */
    public function cancel(WithdrawalPayoutBatch $batch, User $admin): void
    {
        DB::transaction(function () use ($batch, $admin) {
            $locked = $this->lockOpen($batch);
            if ($locked->first_downloaded_at !== null) {
                throw new Exception('ไฟล์นี้ถูกดาวน์โหลดแล้ว อาจถึงธนาคารแล้ว ให้บันทึกผลรายรายการแทนการยกเลิก');
            }
            foreach ($locked->payouts()->get() as $payout) {
                $this->payouts->settleFilePayout($payout, 'failed', $admin, 'ยกเลิกไฟล์ก่อนดาวน์โหลด');
            }
            $locked->update(['status' => WithdrawalPayoutBatch::STATUS_CANCELLED, 'closed_at' => now()]);
        });
    }

    /**
     * บันทึกผลจากรายงานธนาคาร — ใส่เฉพาะรายการที่รู้ผลแล้ว ที่เหลือรอต่อได้
     *
     * แต่ละรายการมี transaction ของตัวเอง: รายการหนึ่งพลาด ต้องไม่ย้อนผลของรายการที่เงินออกไปแล้ว
     *
     * @param  array<int|string, string|null>  $results  payout id => completed | failed
     * @return array{completed: int, failed: int, open: int, errors: list<string>}
     *
     * @throws Exception
     */
    public function recordResults(WithdrawalPayoutBatch $batch, array $results, User $admin, string $note): array
    {
        $batch->refresh();
        if (! $batch->isOpen()) {
            throw new Exception('รอบโอนนี้ปิดหรือยกเลิกไปแล้ว');
        }
        if ($batch->first_downloaded_at === null) {
            throw new Exception('ยังไม่ได้ดาวน์โหลดไฟล์นี้ จึงยังไม่มีผลโอนให้บันทึก');
        }

        $count = ['completed' => 0, 'failed' => 0];
        $errors = [];
        foreach ($batch->payouts()->whereIn('status', WithdrawalPayout::OPEN_STATUSES)->get() as $payout) {
            $outcome = $results[$payout->id] ?? null;
            if (! is_string($outcome) || ! isset($count[$outcome])) {
                continue;
            }
            try {
                DB::transaction(function () use ($batch, $payout, $outcome, $admin, $note) {
                    $this->lockOpen($batch);
                    $this->payouts->settleFilePayout($payout->refresh(), $outcome, $admin, $note);
                });
                $count[$outcome]++;
            } catch (\Throwable $e) {
                $errors[] = $payout->partner_transaction_id.': '.AdminErrorText::from($e);
            }
        }
        if (array_sum($count) === 0 && $errors === []) {
            throw new Exception('ยังไม่ได้เลือกผลของรายการใด');
        }

        $open = DB::transaction(function () use ($batch) {
            $locked = WithdrawalPayoutBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $open = $locked->payouts()->whereIn('status', WithdrawalPayout::OPEN_STATUSES)->count();
            if ($open === 0 && $locked->isOpen()) {
                $locked->update(['status' => WithdrawalPayoutBatch::STATUS_CLOSED, 'closed_at' => now()]);
            }

            return $open;
        });

        return $count + ['open' => $open, 'errors' => $errors];
    }

    /**
     * @param  array<int, array{0: WithdrawalRequest, 1: array<string, mixed>}>  $items
     */
    private function createOne(string $product, array $items, User $admin, string $payerAccount, \DateTimeInterface $valueDate): WithdrawalPayoutBatch
    {
        $batch = WithdrawalPayoutBatch::create([
            'batch_ref' => $this->newBatchRef(),
            'product' => $product,
            'status' => WithdrawalPayoutBatch::STATUS_OPEN,
            'payer_account_no' => $payerAccount,
            'value_date' => $valueDate->format('Y-m-d'),
            'items_count' => count($items),
            'created_by' => $admin->id,
        ]);

        $satang = 0;
        foreach ($items as [$row, $target]) {
            $satang += (int) round((float) $row->net_amount * 100);
            $promptpay = $product === WithdrawalPayoutBatch::PRODUCT_PROMPTPAY;
            WithdrawalPayout::create([
                'withdrawal_request_id' => $row->id,
                'active_withdrawal_id' => $row->id,
                'batch_id' => $batch->id,
                'provider' => self::PROVIDER,
                'environment' => BankPayoutSetting::ENV_PRODUCTION,
                // เลขอ้างอิงสั้น ๆ ที่ตามกลับมาหาคำขอและรอบได้
                'partner_transaction_id' => 'W'.$row->id.'B'.$batch->id,
                'status' => WithdrawalPayout::STATUS_PROCESSING,
                'amount' => $row->net_amount,
                'currency' => 'THB',
                'payee_name' => $target['name'],
                'payee_bank_code' => $target['bank_code'],
                'payee_account_no' => $promptpay ? null : $target['number'],
                'payee_proxy_type' => $promptpay ? (strlen($target['number']) === 13 ? 'CID' : 'MSISDN') : null,
                'payee_proxy_id' => $promptpay ? $target['number'] : null,
                'initiated_at' => now(),
                'trigger' => 'manual',
                'triggered_by' => $admin->id,
            ]);
        }
        $batch->update(['total_amount' => number_format($satang / 100, 2, '.', '')]);

        return $batch;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{ok: bool, reason?: string, product?: string, number?: string, bank_code?: string|null}
     */
    private function target(WithdrawalRequest $withdrawal, array $details): array
    {
        $number = (string) preg_replace('/\D+/', '', (string) ($details['account_number'] ?? ''));
        $type = (string) ($withdrawal->payment_type ?: ($details['type'] ?? ''));

        if ($type === 'promptpay') {
            $ok = strlen($number) === 13 || (strlen($number) === 10 && $number[0] === '0');

            return $ok
                ? ['ok' => true, 'product' => WithdrawalPayoutBatch::PRODUCT_PROMPTPAY, 'number' => $number, 'bank_code' => null]
                : ['ok' => false, 'reason' => 'หมายเลขพร้อมเพย์ไม่ถูกต้อง'];
        }
        if ($type !== 'bank_transfer') {
            return ['ok' => false, 'reason' => 'ช่องทางรับเงินนี้โอนด้วยไฟล์ธนาคารไม่ได้'];
        }

        $code = ThaiBankCodes::resolve($details['bank_code'] ?? null, $details['bank_name'] ?? null);
        if ($code === null || ! isset(self::TEMPLATE_BANKS[$code])) {
            return ['ok' => false, 'reason' => 'ระบุธนาคารปลายทางไม่ได้ ("'.($details['bank_name'] ?? '-').'")'];
        }
        $scb = $code === ThaiBankCodes::CODES['SCB'];
        if ($scb ? strlen($number) !== 10 : (strlen($number) < 10 || strlen($number) > 15)) {
            return ['ok' => false, 'reason' => 'เลขบัญชีปลายทางไม่ถูกต้อง ('.strlen($number).' หลัก)'];
        }

        return ['ok' => true, 'product' => $scb ? WithdrawalPayoutBatch::PRODUCT_SCB : WithdrawalPayoutBatch::PRODUCT_ORFT, 'number' => $number, 'bank_code' => $code];
    }

    private function templateBank(WithdrawalPayout $payout): string
    {
        return $payout->payee_proxy_id ? 'พร้อมเพย์' : self::TEMPLATE_BANKS[$payout->payee_bank_code];
    }

    private function plainName(string $name): string
    {
        return str_replace(' ', '', KycAutoCheckService::normalizeName($name));
    }

    /**
     * yymmddHHiiss เวลาไทย — ชนกัน (หลายไฟล์ในวินาทีเดียว) ให้เลื่อนไปวินาทีถัดไป
     */
    private function newBatchRef(): string
    {
        $at = now('Asia/Bangkok');
        while (WithdrawalPayoutBatch::where('batch_ref', $at->format('ymdHis'))->exists()) {
            $at = $at->addSecond();
        }

        return $at->format('ymdHis');
    }

    /**
     * @throws Exception
     */
    private function lockOpen(WithdrawalPayoutBatch $batch): WithdrawalPayoutBatch
    {
        $locked = WithdrawalPayoutBatch::whereKey($batch->id)->lockForUpdate()->first();
        if (! $locked || ! $locked->isOpen()) {
            throw new Exception('รอบโอนนี้ปิดหรือยกเลิกไปแล้ว');
        }

        return $locked;
    }
}
