<?php

namespace App\Services\Eve;

use App\Models\FortuneTellingSetting;
use App\Models\PaymentTransaction;
use App\Models\SlipVerification;
use App\Models\SmsPaymentNotification;
use App\Models\User;
use App\Services\Fortune\SlipOkService;
use App\Services\Fortune\SlipQrReader;
use App\Services\Payment\CompanyBankAccount;
use App\Services\PaymentGatewayService;
use App\Services\Wallet\WalletSlipAutoApprover;
use App\Support\Wallet\TopupSlips;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * 🧾 น้อง Eve ตรวจสลิปที่สมาชิกส่งมาในแชท แล้วเทียบกับบิลที่ใกล้เคียงที่สุดของ "เจ้าตัว"
 *
 * - ดูอย่างเดียว: ไม่จองเลขอ้างอิง ไม่เติมเงิน ไม่ปิดบิล (งานนั้นเป็นของ WalletSlipAutoApprover และทีมงาน)
 * - ถาม SlipOK แบบ log=false: ถ้าให้ SlipOK จำสลิปไว้ พอลูกค้าแนบใบเดิมในหน้าเติมเงินจริงจะโดนตีว่าซ้ำ
 * - คำตอบเรื่องเงินเขียนจากผลตรวจฝั่งเซิร์ฟเวอร์ทั้งหมด ไม่ใช้คำของ AI (ยอดที่ AI อ่านได้ใช้แค่เทียบบิลตอนถามธนาคารไม่ได้)
 * - 🔒 บิลทุกใบกรองด้วยผู้ใช้ที่ล็อกอิน · สลิปที่คนอื่นใช้ไปแล้วไม่บอกว่าใครหรือบิลไหน
 */
class EveSlipCheck
{
    private const PLATFORM = 'eve';

    /** โควตา SlipOK ใช้ร่วมกับลูกค้าที่จ่ายเงินจริง → น้อง Eve มีเพดานของตัวเอง */
    private const BANK_CHECKS_PER_USER = 3;

    private const BANK_CHECKS_PER_DAY = 30;

    private const LOOKBACK_DAYS = 45;

    /** ชำระด้วยการโอนเท่านั้นที่มีสลิป (บัตร/กระเป๋า/เหรียญ ไม่เกี่ยว) */
    private const TRANSFER_METHODS = ['promptpay', 'bank_transfer', PaymentGatewayService::BANK_SLIP_METHOD, 'pending'];

    private const OPEN = ['pending', 'processing'];

    public function __construct(
        private readonly SlipQrReader $qr,
        private readonly CompanyBankAccount $company,
    ) {}

    /** ข้อความใน QR ของรูป ถ้าเป็น QR ท้ายสลิป (QR รับเงินพร้อมเพย์ขึ้นต้น 000201 จึงไม่นับ) · null = ไม่ใช่หรืออ่านไม่ออก */
    public function slipQr(string $bytes): ?string
    {
        $payload = $this->qr->payloadFromBytes($bytes);

        return $payload !== null && preg_match('/^00\d{2}0006000001/', $payload) === 1 ? $payload : null;
    }

    /**
     * แยกแท็ก [SLIP: ยอด | วันเวลา] ที่ AI ใส่เมื่อเห็นว่าเป็นสลิป ออกจากคำตอบ
     *
     * @return array{0:string,1:array{amount:?float,at:?Carbon}|null}
     */
    public static function pullTag(string $reply): array
    {
        if (! preg_match('/\[SLIP:\s*([^|\]]*)(?:\|([^\]]*))?\]/iu', $reply, $m)) {
            return [$reply, null];
        }
        $amount = (float) preg_replace('/[^\d.]/', '', $m[1]);
        $at = null;
        if (preg_match('/(\d{4})-(\d{1,2})-(\d{1,2})[ T]+(\d{1,2}):(\d{2})/', $m[2] ?? '', $d) && checkdate((int) $d[2], (int) $d[3], 2000)) {
            $year = (int) $d[1] > 2400 ? (int) $d[1] - 543 : (int) $d[1]; // เผื่อ AI ลอก พ.ศ. มา
            $at = Carbon::create($year, (int) $d[2], (int) $d[3], (int) $d[4], (int) $d[5]);
        }

        return [trim(str_replace($m[0], '', $reply)), ['amount' => $amount > 0 ? round($amount, 2) : null, 'at' => $at]];
    }

    /**
     * @param  array{amount:?float,at:?Carbon}  $seen  ค่าที่ AI อ่านจากรูป (ยังไม่ได้ยืนยัน)
     * @return array{reply:string,mood:string,actions:array<int,array{label:string,url:string}>}
     */
    public function answer(User $user, string $path, ?string $qrPayload, array $seen): array
    {
        $bills = $this->bills($user);
        $refs = $this->qr->candidateRefs($qrPayload);
        $slip = $this->fromRecords($refs, $bills) ?? $this->askBank($user, $path);

        $verified = $slip['verified'];
        $amount = $slip['amount'] ?? ($verified ? null : $seen['amount']);
        $at = $slip['at'] ?? ($verified ? null : $seen['at']);

        $claim = $slip['ref'] !== '' ? SlipVerification::where('trans_ref', $slip['ref'])->first() : null;
        $ownBill = $this->billOf($slip['ref'], $claim, $user, $bills);
        $usedElsewhere = $claim !== null && $ownBill === null;
        // เงินเข้าจริงไหม: ดูจาก SMS ธนาคาร เฉพาะเมื่อสลิปยืนยันแล้ว (ไม่ให้เดายอดเพื่อสืบเงินเข้าของคนอื่น)
        $sms = $verified && $amount !== null && $at !== null ? $this->bankSms($amount, $at) : null;
        $ownBill ??= $sms?->matched_transaction_id
            ? $bills->first(fn ($b) => $b->id === (int) $sms->matched_transaction_id && $this->sameAmount($b, $amount))
            : null;

        $lines = [$this->slipLine($slip, $amount, $at)];
        if ($verified && $slip['ours'] === false) {
            $lines[] = 'บัญชีปลายทางในสลิปไม่ใช่บัญชีของบริษัท เงินก้อนนี้จึงไม่ได้เข้าระบบของเรา ลองดูชื่อผู้รับในสลิปอีกครั้งนะคะ';
        } elseif ($sms !== null) {
            $lines[] = 'ธนาคารแจ้งแล้วว่าเงินยอดนี้เข้าบัญชีบริษัทเรียบร้อย';
        } elseif ($verified && $ownBill === null && ! $usedElsewhere) {
            $lines[] = $slip['ours'] === true
                ? 'บัญชีปลายทางตรงกับบัญชีบริษัท แต่ในระบบยังไม่เห็นข้อความเงินเข้าจากธนาคารค่ะ'
                : 'ส่วนบัญชีปลายทาง ดูจากสลิปแล้วยังยืนยันไม่ได้ว่าเป็นบัญชีบริษัทค่ะ';
        }

        if ($usedElsewhere) {
            $lines[] = 'สลิปใบนี้ถูกใช้กับรายการอื่นในระบบไปแล้ว จึงใช้ซ้ำไม่ได้ ถ้าคิดว่าไม่ถูกต้อง ให้ทีมงานตรวจให้ได้ค่ะ';

            return $this->result($lines, 'concerned', null, true);
        }
        if ($ownBill !== null) {
            [$text, $done] = $this->billState($ownBill);
            $lines[] = 'สลิปใบนี้ใช้กับ'.$this->billName($ownBill).' '.$text;

            return $this->result($lines, $done ? 'happy' : 'calm', $ownBill, ! $done);
        }
        if ($amount === null) {
            $lines[] = 'ส่งรูปสลิปเต็มใบที่เห็น QR และยอดเงินชัดๆ มาอีกครั้งได้เลยค่ะ';

            return $this->result($lines, 'concerned', null, true);
        }

        $nearest = $this->nearest($bills, $amount, $at);
        if ($nearest === null) {
            $lines[] = 'ในบัญชีของคุณยังไม่มีบิลโอนเงินช่วง '.self::LOOKBACK_DAYS.' วันนี้ ถ้าโอนมาเพื่อจ่ายรายการไหน แจ้งทีมงานพร้อมสลิปนี้ได้เลยค่ะ';

            return $this->result($lines, 'concerned', null, true);
        }

        if (! $this->sameAmount($nearest, $amount) || ! $this->sameOccasion($nearest, $at)) {
            $diff = round($amount - $this->closestAmount($nearest, $amount), 2);
            $lines[] = 'บิลที่ใกล้เคียงที่สุดของคุณคือ'.$this->billName($nearest).' สร้างเมื่อ '.$this->when($nearest->created_at)
                .($diff == 0.0 ? ($at === null ? ' ยอดตรงกัน แต่ไม่เห็นเวลาโอนจากสลิป' : ' ยอดตรงกันแต่คนละช่วงเวลา') : ' ยอดในสลิป'.($diff > 0 ? 'มากกว่า' : 'น้อยกว่า').'บิล '.$this->baht(abs($diff)))
                .' จึงยังสรุปไม่ได้ว่าเป็นบิลเดียวกัน บิลนี้'.$this->billState($nearest)[0];

            return $this->result($lines, 'concerned', $nearest, true);
        }

        [$text, $done] = $this->billState($nearest);
        $lines[] = 'ยอดตรงกับ'.$this->billName($nearest).' ของคุณ '.$text;
        if (! $done && $slip['ours'] !== false && $this->takesOrderSlip($nearest)) {
            $lines[] = 'กดปุ่ม แนบสลิปนี้ แล้วเลือกรูปเดิมได้เลยค่ะ ตรวจผ่านแล้วเงินเข้ากระเป๋า และระบบหักจ่ายคำสั่งซื้อให้เอง ไม่ต้องโอนซ้ำนะคะ';
        } elseif (! $done && $verified && $slip['ours'] !== false && $nearest->payment_method !== PaymentGatewayService::BANK_SLIP_METHOD) {
            $lines[] = 'ถ้าโอนมาเกิน 10 นาทีแล้วบิลยังไม่เปลี่ยน แจ้งทีมงานพร้อมสลิปนี้ได้เลย ไม่ต้องโอนซ้ำนะคะ';
        }

        return $this->result($lines, $done ? 'happy' : 'calm', $nearest, ! $done);
    }

    // ───────────────────────────── ข้อมูลสลิป ─────────────────────────────

    /** เคยตรวจสลิปใบนี้แล้ว → ใช้ผลเดิม ไม่เสียโควตา */
    private function fromRecords(array $refs, Collection $bills): ?array
    {
        if ($refs === []) {
            return null;
        }
        if ($row = SlipVerification::whereIn('trans_ref', $refs)->first()) {
            return $this->slip(true, (string) $row->trans_ref, $row->amount, data_get($row->raw, 'trans_timestamp'), true);
        }
        foreach ($bills as $bill) {
            foreach (TopupSlips::all($bill->metadata) as ['check' => $check]) {
                if (isset($check['slip_amount']) && in_array($check['trans_ref'] ?? null, $refs, true)) {
                    return $this->slip(true, $check['trans_ref'], $check['slip_amount'], $check['trans_timestamp'] ?? null,
                        $this->isOurs($check['receiver_account'] ?? null));
                }
            }
        }

        return null;
    }

    private function askBank(User $user, string $path): array
    {
        try {
            $settings = clone FortuneTellingSetting::getSettings();
            $settings->slipok_use_log = false; // เฉพาะสำเนานี้ ห้าม save
            $slipok = new SlipOkService($settings);
            if (! $slipok->isEnabled()) {
                return $this->unverified('ตอนนี้ระบบตรวจสลิปกับธนาคารยังไม่เปิดใช้งานค่ะ');
            }

            $dayKey = 'eve:slip:bank:'.now()->format('Ymd');
            if ($slipok->checksUsed(self::PLATFORM, (string) $user->id) >= self::BANK_CHECKS_PER_USER
                || (int) Cache::get($dayKey, 0) >= self::BANK_CHECKS_PER_DAY) {
                return $this->unverified('วันนี้ตรวจสลิปกับธนาคารครบจำนวนแล้วค่ะ');
            }
            Cache::add($dayKey, 0, now()->endOfDay());
            Cache::increment($dayKey);

            $verify = $slipok->verifyByFile($path, self::PLATFORM, (string) $user->id);
        } catch (Throwable $e) {
            Log::warning('Eve slip: bank check failed', ['error' => mb_substr($e->getMessage(), 0, 200)]);

            return $this->unverified('ตอนนี้ตรวจกับธนาคารไม่ได้ชั่วคราวค่ะ');
        }

        if (! empty($verify['ok'])) {
            return $this->slip(true, (string) $verify['transRef'], $verify['amount'], $verify['trans_timestamp'],
                $this->isOurs($verify['receiver_account'] ?? null));
        }

        return $this->unverified(match (true) {
            in_array((int) $verify['error_code'], [1009, 1010], true) => 'ธนาคารยังไม่ยืนยันรายการนี้ค่ะ บางธนาคารใช้เวลาสักครู่ รอประมาณ 10 นาทีแล้วส่งสลิปมาใหม่ได้เลย',
            in_array((int) $verify['error_code'], [1007, 1008, 1011], true) => 'อ่าน QR ในสลิปไม่ได้ค่ะ จึงยังยืนยันกับธนาคารไม่ได้',
            default => 'ตอนนี้ตรวจกับธนาคารไม่ได้ค่ะ',
        });
    }

    private function unverified(string $why): array
    {
        return $this->slip(false, '', null, null, null) + ['why' => $why];
    }

    /** @return array{verified:bool,ref:string,amount:?float,at:?Carbon,ours:?bool} */
    private function slip(bool $verified, string $ref, mixed $amount, ?string $at, ?bool $ours): array
    {
        try {
            $time = $at ? Carbon::parse($at)->setTimezone(config('app.timezone')) : null;
        } catch (Throwable) {
            $time = null;
        }

        return ['verified' => $verified, 'ref' => trim($ref), 'amount' => $amount !== null ? round((float) $amount, 2) : null, 'at' => $time, 'ours' => $ours];
    }

    /** บัญชีปลายทาง (ปิดเลขบางหลัก) เป็นของบริษัทไหม · null = เทียบไม่ได้ ห้ามบอกลูกค้าว่าโอนผิด */
    private function isOurs(?string $account): ?bool
    {
        $mine = $this->company->receivingNumbers();
        $masked = preg_replace('/[^0-9xX*]/', '', (string) $account);
        if ($mine === [] || strlen(preg_replace('/\D/', '', $masked)) < 4) {
            return null;
        }
        $comparable = false;
        foreach ($mine as $number) {
            if (WalletSlipAutoApprover::maskedNumberMatches($masked, $number)) {
                return true;
            }
            $comparable = $comparable || strlen($masked) === strlen($number);
        }

        return $comparable ? false : null;
    }

    private function bankSms(float $amount, Carbon $at): ?SmsPaymentNotification
    {
        return SmsPaymentNotification::credit()
            ->whereBetween('amount', [$amount - 0.001, $amount + 0.001])
            ->whereBetween('sms_timestamp', [$at->copy()->subMinutes(2), $at->copy()->addMinutes(2)])
            ->orderByRaw('matched_transaction_id is null')
            ->first();
    }

    // ───────────────────────────── บิลของเจ้าตัว ─────────────────────────────

    /** @return Collection<int,PaymentTransaction> */
    private function bills(User $user): Collection
    {
        return PaymentTransaction::with('order')
            ->where('user_id', $user->id)
            ->whereIn('type', ['order_payment', 'wallet_topup'])
            ->whereIn('payment_method', self::TRANSFER_METHODS)
            ->where('created_at', '>=', now()->subDays(self::LOOKBACK_DAYS))
            ->latest('id')
            ->limit(200)
            ->get();
    }

    private function billOf(string $ref, ?SlipVerification $claim, User $user, Collection $bills): ?PaymentTransaction
    {
        if ($ref === '') {
            return null;
        }
        if ($claim !== null) {
            $id = (int) data_get($claim->raw, 'payment_transaction_id');

            return $claim->consumed_by_platform === WalletSlipAutoApprover::PLATFORM && $id > 0
                ? PaymentTransaction::where('user_id', $user->id)->find($id)
                : null;
        }

        return $bills->first(fn ($b) => in_array($ref, array_map(TopupSlips::ref(...), TopupSlips::all($b->metadata)), true));
    }

    /** ยอดใกล้ที่สุดก่อน แล้วค่อยเวลาใกล้ที่สุด */
    private function nearest(Collection $bills, float $amount, ?Carbon $at): ?PaymentTransaction
    {
        $at ??= now();

        return $bills->sortBy([
            fn ($a, $b) => $this->gap($a, $amount) <=> $this->gap($b, $amount),
            fn ($a, $b) => $this->sameOccasion($b, $at) <=> $this->sameOccasion($a, $at),
            fn ($a, $b) => abs($at->diffInSeconds($a->created_at)) <=> abs($at->diffInSeconds($b->created_at)),
        ])->first();
    }

    /** บิลมีสองยอด: ยอดจริง กับยอดที่เติมเศษสตางค์ให้จับคู่ — ใช้ตัวที่ใกล้สลิปกว่า */
    private function closestAmount(PaymentTransaction $bill, float $amount): float
    {
        $withSatang = round((float) $bill->amount, 2);
        $plain = $bill->billAmount();

        return abs($withSatang - $amount) <= abs($plain - $amount) ? $withSatang : $plain;
    }

    private function gap(PaymentTransaction $bill, float $amount): float
    {
        return round(abs($this->closestAmount($bill, $amount) - $amount), 2);
    }

    private function sameAmount(PaymentTransaction $bill, float $amount): bool
    {
        return $this->gap($bill, $amount) < 0.005;
    }

    /** เวลาเข้ากันได้ว่าเป็นการโอนครั้งเดียวกัน (บิลแนบสลิปสร้างหลังโอนได้ไม่เกินอายุสลิป) · ไม่รู้เวลาโอน = ไม่สรุปว่าตรง */
    private function sameOccasion(PaymentTransaction $bill, ?Carbon $at): bool
    {
        if ($at === null) {
            return false;
        }
        $latest = $at->copy()->addDays(SlipOkService::MAX_SLIP_AGE_DAYS);
        if (! $bill->created_at->between($at->copy()->subDays(2), $latest)) {
            return false;
        }

        return ! $bill->isCompleted() || $bill->paid_at === null || $bill->paid_at->gte($at->copy()->subMinutes(10));
    }

    /** @return array{0:string,1:bool} สถานะเป็นประโยค + จบเรียบร้อยแล้วไหม */
    private function billState(PaymentTransaction $bill): array
    {
        $topup = $bill->type === 'wallet_topup';
        if ($bill->isCompleted()) {
            $paid = $bill->paid_at ? 'เมื่อ '.$this->when($bill->paid_at) : 'แล้ว';

            return [$topup ? "เติมเงินเข้ากระเป๋าสำเร็จ{$paid}ค่ะ" : "ชำระเงินสำเร็จ{$paid}ค่ะ", true];
        }
        if (! in_array($bill->status, self::OPEN, true)) {
            return [$bill->status === 'refunded'
                ? 'คืนเงินไปแล้วค่ะ'
                : 'ปิดหรือหมดเวลาไปแล้วโดยยังไม่ได้รับเงิน ถ้าโอนแล้วให้ทีมงานตรวจและจัดการยอดให้ค่ะ', false];
        }
        if ($bill->payment_method === PaymentGatewayService::BANK_SLIP_METHOD) {
            $check = data_get($bill->metadata, 'slip_check');

            return ['ยังรอตรวจอยู่ค่ะ '.(WalletSlipAutoApprover::customerMessage(is_array($check) ? $check : null) ?? 'ระบบกำลังตรวจสลิปให้'), false];
        }

        return ['ยังรอชำระอยู่ ระบบยังไม่ได้ตัดบิลให้ค่ะ', false];
    }

    // ───────────────────────────── ข้อความ ─────────────────────────────

    private function slipLine(array $slip, ?float $amount, ?Carbon $at): string
    {
        $facts = ($amount !== null ? ' ยอด '.$this->baht($amount) : '').($at !== null ? ' โอนเมื่อ '.$this->when($at) : '');
        if ($slip['verified']) {
            return 'สลิปนี้เป็นรายการโอนจริงค่ะ'.$facts;
        }

        return $slip['why'].($facts !== '' ? ' จากรูปอ่านได้ว่า'.$facts.' แต่ยังไม่ได้ยืนยันกับธนาคารนะคะ' : '');
    }

    private function billName(PaymentTransaction $bill): string
    {
        $name = $bill->type === 'wallet_topup' ? 'บิลเติมเงิน '.$bill->transaction_id
            : ($bill->order ? 'คำสั่งซื้อ '.$bill->order->order_number : 'บิล '.$bill->transaction_id);

        return $name.' ยอด '.$this->baht((float) $bill->amount);
    }

    /** บิลคำสั่งซื้อใบนี้ยังแนบสลิปได้ไหม */
    private function takesOrderSlip(PaymentTransaction $bill): bool
    {
        return $bill->type === 'order_payment' && $bill->order
            && app(PaymentGatewayService::class)->orderBillsForSlip($bill->order)->contains('id', $bill->id);
    }

    private function baht(float $amount): string
    {
        return number_format($amount, 2).' บาท';
    }

    private function when(Carbon $at): string
    {
        return $at->format('d/m/').($at->year + 543).' เวลา '.$at->format('H:i').' น.';
    }

    private function result(array $lines, string $mood, ?PaymentTransaction $bill, bool $ticket): array
    {
        $actions = [];
        if ($bill?->type === 'wallet_topup' && Route::has('user.wallet.topup.status')) {
            $actions[] = ['label' => 'ดูบิลเติมเงิน', 'url' => route('user.wallet.topup.status', $bill->transaction_id)];
        } elseif ($bill?->order && Route::has('orders.show')) {
            if ($this->takesOrderSlip($bill)) {
                $actions[] = ['label' => 'แนบสลิปนี้', 'url' => route('checkout.slip', $bill->order_id)];
            }
            $actions[] = ['label' => 'ดูคำสั่งซื้อ', 'url' => route('orders.show', $bill->order_id)];
        }
        if ($ticket && Route::has('user.tickets.create')) {
            $actions[] = ['label' => EvePageContext::TICKET_LABEL, 'url' => route('user.tickets.create')];
        }

        return ['reply' => implode("\n\n", array_map('trim', $lines)), 'mood' => $mood, 'actions' => $actions];
    }
}
