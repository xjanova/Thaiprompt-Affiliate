<?php

namespace App\Services\Payment;

use App\Models\PaymentBankAccount;
use App\Models\SmsCheckerDevice;
use App\Models\SmsPaymentNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 👂 (2026-12-30) บัญชีรับเงินแต่ละบัญชี มีมือถือ SMS Checker ได้ยินเงินเข้าจริงไหม
 *
 * เดิมดูแค่ "ธนาคาร" → มีสองบัญชีในธนาคารเดียวกัน แต่มือถือได้รับแจ้งเตือนของบัญชีเดียว
 * เว็บก็บอกลูกค้าทั้งสองบัญชีว่ารอได้เลย เงินเข้าอีกบัญชีจึงไม่มีใครเห็น และแอดมินไม่รู้ว่าบัญชีนั้นเงียบ
 *
 * หลักฐาน = แจ้งเตือนที่มือถือของแพลตฟอร์มส่งเข้าเว็บใน 30 วัน และหลักท้ายของบัญชีเราที่อยู่ในนั้น
 * แจ้งเตือนที่ไม่บอกเลขบัญชี (แอปรุ่นเก่า/บางธนาคาร) แยกไม่ได้ว่าของบัญชีไหน จึงนับให้ทุกบัญชีของธนาคารนั้น
 */
class ReceivingAccountWatch
{
    /** ได้ยินเงินเข้า และมือถือยังติดต่อกับเว็บอยู่ */
    public const OK = 'ok';

    /** มือถืออยู่ แต่ไม่มีแจ้งเตือนของบัญชีนี้มาหลายวัน */
    public const QUIET = 'quiet';

    /** มือถือที่ได้ยินบัญชีนี้ขาดการติดต่อ */
    public const OFFLINE = 'offline';

    /** ไม่มีแจ้งเตือนของบัญชีนี้เลย */
    public const NEVER = 'never';

    private const EVIDENCE_DAYS = 30;

    /** แอปซิงก์ทุก ~5 นาที เผื่อมือถือพักหน้าจอ */
    private const PHONE_OFFLINE_MINUTES = 30;

    /** เตือนแอดมินเมื่อมือถือหายไปนานขนาดนี้ (สั้นกว่านี้ = มือถือหลับแล้วตื่น เตือนไปก็รำคาญเปล่า) */
    private const PHONE_ALERT_MINUTES = 120;

    /**
     * other_accounts = ธนาคารนี้มีแจ้งเตือนเข้ามา แต่เป็นของบัญชีอื่นทั้งหมด
     *
     * @return array{state: string, heard_at: CarbonInterface|null, phone_at: CarbonInterface|null, other_accounts: bool}
     */
    public function check(?string $bank, ?string $accountNumber, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $phones = SmsCheckerDevice::active()->get()
            ->filter(fn (SmsCheckerDevice $device) => $device->isAdminDevice())
            ->keyBy('device_id');

        $rows = ! $bank || $phones->isEmpty() ? collect() : SmsPaymentNotification::query()->toBase()
            ->where('bank', $bank)
            ->whereIn('device_id', $phones->keys()->all())
            ->where('created_at', '>=', $now->copy()->subDays(self::EVIDENCE_DAYS))
            ->groupBy('device_id', 'type', 'account_number', 'sender_or_receiver')
            ->selectRaw('device_id, type, account_number, sender_or_receiver, MAX(created_at) AS heard_at')
            ->get();

        $heard = $rows->reject(fn ($row) => $this->isOtherAccount((string) $accountNumber, $row));
        if ($heard->isEmpty()) {
            return ['state' => self::NEVER, 'heard_at' => null, 'phone_at' => null, 'other_accounts' => $rows->isNotEmpty()];
        }

        $heardAt = Carbon::parse((string) $heard->max('heard_at'));
        $phoneAt = $heard->map(fn ($row) => $phones[$row->device_id]->last_active_at)->filter()->max();

        return [
            'state' => match (true) {
                $phoneAt === null || $phoneAt->lt($now->copy()->subMinutes(self::PHONE_OFFLINE_MINUTES)) => self::OFFLINE,
                $heardAt->lt($now->copy()->subDays((int) config('smschecker.quiet_account_days', 7))) => self::QUIET,
                default => self::OK,
            },
            'heard_at' => $heardAt,
            'phone_at' => $phoneAt,
            'other_accounts' => false,
        ];
    }

    /**
     * บัญชีที่แพลตฟอร์มหวังให้มือถือได้ยินเงินเข้า พร้อมสถานะ (คีย์ = id บัญชี)
     *
     * @return Collection<int, array{state: string, heard_at: CarbonInterface|null, phone_at: CarbonInterface|null, other_accounts: bool}>
     */
    public function accounts(?CarbonInterface $now = null): Collection
    {
        if (! config('smschecker.enabled', true)) {
            return collect();
        }

        return PaymentBankAccount::active()
            ->where(fn ($q) => $q->where('sms_checker_enabled', true)->orWhere('is_default', true))
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (PaymentBankAccount $a) => [$a->id => $this->check($a->bank_code, $a->account_number, $now)]);
    }

    /**
     * id ของบัญชีที่ต้องให้แอดมินไปดู (ไม่เคยได้ยิน / เงียบหลายวัน / มือถือหายไปนาน)
     *
     * @return array<int, int>
     */
    public function needsAttention(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $lostSince = $now->copy()->subMinutes(self::PHONE_ALERT_MINUTES);

        return $this->accounts($now)
            ->filter(fn (array $watch) => match ($watch['state']) {
                self::OK => false,
                self::OFFLINE => $watch['phone_at'] === null || $watch['phone_at']->lt($lostSince),
                default => true,
            })
            ->keys()
            ->all();
    }

    /**
     * แจ้งเตือนนี้บอกเลขบัญชีของเรา และไม่ใช่บัญชีนี้
     */
    private function isOtherAccount(string $accountNumber, object $row): bool
    {
        $account = preg_replace('/\D/', '', $accountNumber);
        $seen = self::ownDigits((string) $row->type, (string) $row->account_number, (string) $row->sender_or_receiver);
        if ($seen === '' || $account === '') {
            return false;
        }

        // ธนาคารปิดหลักสุดท้ายบ่อย เช่น xxx-x-x5678-x → เทียบทั้งแบบเห็นหลักท้ายและแบบถูกปิดไว้
        return ! str_ends_with($account, $seen) && ! str_ends_with(substr($account, 0, -1), $seen);
    }

    /**
     * หลักของบัญชีเราที่เห็นในแจ้งเตือน ('' = ไม่บอก)
     *
     * แอปรุ่นเก่าอ่าน "จาก KTB / xxxxxx1234 เข้าบัญชี xxxxxx5678" แล้วใส่เลขของผู้โอนเป็นบัญชีเรา
     * ส่วนบัญชีเราไปอยู่ท้ายชื่อผู้โอน → เงินเข้าให้เชื่อเลขหลังคำว่า "เข้า" ก่อน
     */
    private static function ownDigits(string $type, string $accountNumber, string $party): string
    {
        if ($type === 'credit' && preg_match('/เข้า(?:บัญชี|บช\.?|บ\/ช)?\s*([xX*\d][xX*\d-]*)/u', $party, $m)) {
            $accountNumber = $m[1];
        }
        $digits = preg_replace('/\D/', '', $accountNumber);

        return strlen($digits) >= 3 ? $digits : '';
    }
}
