<?php

namespace App\Services\Wallet;

use App\Models\FortuneTellingSetting;
use App\Models\PaymentTransaction;
use App\Models\SlipVerification;
use App\Models\SmsPaymentNotification;
use App\Models\UniquePaymentAmount;
use App\Models\User;
use App\Models\WalletSetting;
use App\Services\Fortune\SlipOkService;
use App\Services\Fortune\SlipUsageRegistry;
use App\Services\Payment\CompanyBankAccount;
use App\Services\Payment\PaymentService;
use App\Services\PaymentGatewayService;
use App\Support\Wallet\TopupSlips;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * 🧾 ตรวจสลิปเติมกระเป๋า (โอนธนาคาร + แนบสลิป) ด้วย SlipOK แล้วเติมเงินให้เอง ถ้าผ่านครบทุกด่าน
 *
 * ใช้ SlipOK ก้อนเดียวกับบอทแม่หมอและเว็บจันทรา (SlipOkService: pool/โควตา/flood guard/ถอด QR เอง)
 * และทะเบียนสลิปกลาง slip_verifications — บัญชีบริษัทบัญชีเดียวรับเงินทั้งสามระบบ
 * สลิปหนึ่งใบจึงต้องใช้ได้ครั้งเดียวข้ามทุกระบบ
 *
 * ด่าน (กติกาเดียวกับ juntraweb SlipAutoVerifier):
 *   0. สวิตช์ topup_auto_approve_slip เปิด (ปิด = ไม่ยิง SlipOK ให้แอดมินตรวจเอง) · SlipOK เปิดใช้ · ไม่เกินเพดานต่อคน
 *   1. สลิปยังไม่เคยถูกใช้ — ทะเบียนกลาง / ถอด QR เอง / ยอด+เวลาตรงกับ SMS ที่ตัดบิลอื่นไปแล้ว
 *   2. SlipOK อ่านได้ + ยืนยันว่าเป็นรายการจริง + มีเลขอ้างอิง
 *   3. บัญชีปลายทางในสลิป = บัญชีรับโอนของบริษัท (CompanyBankAccount)
 *   4. สลิปอายุไม่เกิน SlipOkService::MAX_SLIP_AGE_DAYS วัน (เวลาไทย)
 *   5. ยอด: ≥ ยอดที่แจ้ง → เติมตามยอดที่แจ้ง (เกิน ≥ ฿1 ตั้งธงให้แอดมินจัดการส่วนเกิน)
 *           ขาดไม่ถึง ฿1 → เติมตามยอดในสลิป · ขาดตั้งแต่ ฿1 → รอแอดมิน
 *   5.6 ยอดในสลิปไม่ใช่ยอดเฉพาะของบิลอื่น — บิลนั้น SMS ตัดให้เองแล้ว/กำลังจะตัด (โอนครั้งเดียวได้เงินครั้งเดียว)
 *   6. จองเลขอ้างอิงในทะเบียนกลาง (unique) + เติมเงินผ่าน PaymentService::completePayment
 *      ในทรานแซกชันเดียวกัน ล็อกแถวบิล แล้วเช็คซ้ำว่ายังรออยู่ (แอดมิน/แอป SMS Checker อาจอนุมัติไปก่อน)
 * ไม่ผ่านด่านใด / ตรวจไม่ได้ / หมดเวลา = บิลค้าง pending ให้แอดมิน พร้อมเหตุผลใน metadata.slip_check
 * ⚠️ "ตรวจไม่ได้" ห้ามตีความว่าลูกค้าผิด — แค่ส่งต่อให้คนตรวจ
 */
class WalletSlipAutoApprover
{
    public const APPROVED = 'approved';

    public const REVIEW = 'review';

    public const DUPLICATE = 'duplicate';

    public const ALREADY_DONE = 'already_done';

    public const SKIPPED = 'skipped';

    /** แพลตฟอร์มที่บันทึกในทะเบียนสลิป + ใช้นับ flood guard ของ SlipOK */
    public const PLATFORM = 'wallet_topup';

    /** ส่วนต่างยอดที่ยอมให้ผ่านเอง (บาท) — ลูกค้าโอนขาดเศษสตางค์ */
    private const SHORT_TOLERANCE = 1.0;

    public function __construct(private CompanyBankAccount $company) {}

    /**
     * ตรวจสลิปของบิลนี้ (เรียกได้ซ้ำ — บิลที่จบแล้วไม่ถูกแตะ)
     *
     * @param  string  $trigger  'auto' (หลังลูกค้าส่งสลิป) | 'admin' (แอดมินกดตรวจซ้ำ — ข้าม flood guard)
     * @param  int|null  $slipNo  สลิปใบที่เท่าไร (บิลที่แนบหลายใบ) · null = ใบล่าสุด
     * @return array{decision:string, code:string, reason:string}
     */
    public function check(PaymentTransaction $transaction, string $trigger = 'auto', ?User $admin = null, ?int $slipNo = null): array
    {
        $txn = PaymentTransaction::find($transaction->id);
        if (! $txn || $txn->type !== 'wallet_topup' || $txn->payment_method !== PaymentGatewayService::BANK_SLIP_METHOD) {
            return $this->result(self::SKIPPED, 'not_slip_bill', 'ไม่ใช่บิลเติมเงินแบบโอนธนาคาร + สลิป');
        }
        if ($txn->isCompleted()) {
            return $this->result(self::ALREADY_DONE, 'already_completed', 'บิลนี้เติมเงินไปแล้ว');
        }
        if (! in_array($txn->status, ['pending', 'processing'], true)) {
            return $this->result(self::SKIPPED, 'not_pending', 'บิลนี้ปิดไปแล้ว (สถานะ '.$txn->status.')');
        }

        // จำว่ากำลังตรวจใบไหน — ลูกค้าแนบใบใหม่ระหว่างรอ SlipOK ได้ ผลต้องลงใบที่ตรวจจริง
        $target = TopupSlips::find($txn->metadata, $slipNo);
        $path = $target['path'] ?? '';
        $disk = $target['disk'] ?? 'local';

        // ตรวจอัตโนมัติไปแล้วครั้งหนึ่ง → ไม่ยิงซ้ำเอง (เปลืองโควตา) · แอดมินกด "ตรวจซ้ำ" ได้เสมอ
        if ($trigger === 'auto' && ! empty($target['check']['decision'])) {
            return $this->result(self::SKIPPED, 'already_checked', 'ตรวจอัตโนมัติไปแล้ว');
        }

        $userKey = (string) $txn->user_id;
        $autoOn = (bool) WalletSetting::get('topup_auto_approve_slip', true);

        // ── ด่าน 0: สวิตช์ / SlipOK / สลิป / เพดาน ────────────────────────────────
        if (! $autoOn && $trigger === 'auto') {
            return $this->review($txn, $path, 'auto_off', 'ปิดการอนุมัติอัตโนมัติด้วยสลิปไว้ (ตั้งค่ากระเป๋าเงิน) — ตรวจสลิปแล้วกดอนุมัติได้เลย');
        }

        $account = $this->company->resolve();
        if (! $account) {
            return $this->review($txn, $path, 'no_company_account', 'ยังไม่ได้ตั้งบัญชีรับโอนของบริษัท — เทียบบัญชีปลายทางในสลิปไม่ได้');
        }

        if ($path === '' || ! Storage::disk($disk)->exists($path)) {
            return $this->review($txn, $path, 'slip_missing', 'ไม่พบไฟล์สลิปของบิลนี้');
        }

        try {
            // อ่านค่าตั้ง SlipOK ล่าสุดจาก DB (job/worker อาจถือแคชค้าง)
            FortuneTellingSetting::clearSettingsCache();
            $slipok = app(SlipOkService::class);
        } catch (\Throwable $e) {
            Log::warning('WalletSlipAutoApprover: เปิด SlipOkService ไม่ได้', ['transaction_id' => $txn->transaction_id, 'error' => $e->getMessage()]);

            return $this->review($txn, $path, 'slipok_error', 'ระบบตรวจสลิป SlipOK ใช้งานไม่ได้ชั่วคราว');
        }

        if (! $slipok->isEnabled()) {
            return $this->review($txn, $path, 'slipok_disabled', 'ระบบตรวจสลิป SlipOK ปิดอยู่หรือยังไม่ได้ตั้งค่า — ตรวจด้วยตา');
        }

        if ($trigger === 'auto' && ! $slipok->canSpendForUser(self::PLATFORM, $userKey)) {
            $slipok->registerOverflowStrike(self::PLATFORM, $userKey);

            return $this->review($txn, $path, 'flood_guard', 'ลูกค้าส่งสลิปตรวจถี่เกินเพดาน (กันโควตา SlipOK หมด) — ตรวจด้วยตา');
        }

        try {
            $verify = $slipok->verifyByFile(Storage::disk($disk)->path($path), self::PLATFORM, $userKey);
        } catch (\Throwable $e) {
            Log::warning('WalletSlipAutoApprover: SlipOK ล้ม', ['transaction_id' => $txn->transaction_id, 'error' => $e->getMessage()]);

            return $this->review($txn, $path, 'slipok_error', 'ตรวจสลิปกับ SlipOK ไม่สำเร็จชั่วคราว');
        }

        $slip = $this->slipFacts($verify);
        $registry = new SlipUsageRegistry($slipok);

        // ── ด่าน 1: สลิปถูกใช้ไปแล้วหรือยัง (หลักฐานเชิงบวกเท่านั้น) ─────────────────
        $usage = $registry->usageFor($verify);
        if ($usage['used'] && ! $this->isOwnClaim($slip['trans_ref'], $txn)) {
            return $this->review($txn, $path, 'used', 'สลิปนี้ถูกใช้ไปแล้วที่ '.$this->whereUsed($usage), $slip + ['used_source' => $usage['used_source']], self::DUPLICATE);
        }

        // ── ด่าน 2: SlipOK ยืนยันรายการ ────────────────────────────────────────────
        if (empty($verify['ok'])) {
            $code = (int) ($verify['error_code'] ?? 0);
            $detail = trim((string) ($verify['message'] ?? ''));
            $why = match (true) {
                $code === 1012 => 'SlipOK แจ้งว่าสลิปนี้เคยถูกส่งตรวจแล้ว (ยังไม่พบว่าใช้กับรายการไหน)',
                $code === 1014 => 'ปลายทางในสลิปไม่ใช่บัญชีของบริษัท (SlipOK 1014)',
                in_array($code, [1007, 1008, 1011], true) => 'อ่าน QR ในสลิปไม่ได้ (อาจไม่ใช่สลิป หรือรูปไม่ชัด)',
                in_array($code, [1009, 1010], true) => 'ธนาคารยังไม่ยืนยันรายการ (ลองตรวจซ้ำภายหลังได้)',
                in_array($code, [1003, 1004, 1015], true) => 'โควตาตรวจสลิป SlipOK หมด',
                default => 'SlipOK ตรวจไม่ผ่าน'.($code ? " (โค้ด {$code})" : '').($detail !== '' ? ': '.mb_substr($detail, 0, 120) : ''),
            };

            return $this->review($txn, $path, 'slipok_'.($code ?: 'error'), $why, $slip);
        }
        if ($slip['trans_ref'] === '') {
            return $this->review($txn, $path, 'no_trans_ref', 'สลิปไม่มีเลขอ้างอิงธนาคาร', $slip);
        }

        // ── ด่าน 3: บัญชีปลายทาง = บัญชีบริษัท ────────────────────────────────────
        if (! $this->receiverMatchesCompany($slip, (bool) (FortuneTellingSetting::getSettings()->slipok_use_log ?? false))) {
            return $this->review($txn, $path, 'receiver_mismatch', 'บัญชีปลายทางในสลิป ('.($slip['receiver_account'] ?? '-').') ไม่ตรงกับบัญชีรับโอนของบริษัท', $slip);
        }

        // ── ด่าน 4: อายุสลิป ───────────────────────────────────────────────────────
        if (! $slipok->slipAgeOk($verify)) {
            return $this->review($txn, $path, 'stale', 'สลิปเก่าเกิน '.SlipOkService::MAX_SLIP_AGE_DAYS.' วัน ('.($slip['trans_timestamp'] ?? '-').')', $slip);
        }

        // ── ด่าน 5: ยอดเงิน ───────────────────────────────────────────────────────
        $requested = round((float) data_get($txn->metadata, 'original_amount', $txn->amount), 2);
        $paid = round((float) ($slip['amount'] ?? 0), 2);
        if ($paid + 0.005 >= $requested) {
            $credit = $requested;
        } elseif ($requested - $paid < self::SHORT_TOLERANCE) {
            $credit = $paid;
        } else {
            return $this->review($txn, $path, 'amount_short', sprintf('ยอดในสลิป ฿%s น้อยกว่ายอดที่แจ้ง ฿%s', number_format($paid, 2), number_format($requested, 2)), $slip);
        }
        $overpaid = round($paid - $requested, 2);

        // สวิตช์ปิด + แอดมินกดตรวจเอง = บอกผลอย่างเดียว ไม่เติมเงินให้ (ยังไม่จองเลขอ้างอิง)
        if (! $autoOn) {
            return $this->review($txn, $path, 'passed_manual', 'สลิปผ่านครบทุกด่าน แต่ปิดการอนุมัติอัตโนมัติไว้ — ตรวจแล้วกดอนุมัติได้เลย', $slip);
        }

        // ── ด่าน 5.5: บิลที่แอดมินอนุมัติมือโดยไม่มีเลขอ้างอิง (SlipOK อ่านไม่ได้ตอนนั้น) ─────
        //    ไม่ได้ลงทะเบียนกลาง → ลูกค้าแคปสลิปรายการเดิมใหม่ (ไฟล์ไม่ซ้ำ) อาจได้เงินซ้ำ
        //    ยอดตรงกับบิลแบบนั้นของคนเดียวกันในช่วงอายุสลิป = ให้แอดมินดูก่อน
        if ($other = $this->unclaimedManualApprovalLike($txn, $paid)) {
            return $this->review($txn, $path, 'possible_manual_duplicate', 'ยอดตรงกับบิล '.$other->transaction_id.' ที่แอดมินอนุมัติไปโดยไม่มีเลขอ้างอิงสลิป — ตรวจว่าเป็นการโอนคนละครั้งก่อนอนุมัติ', $slip);
        }

        // ── ด่าน 5.6 (2026-12-29): เงินก้อนนี้เป็นของบิลอื่นที่ SMS ตัดให้เอง ─────────────────
        //    โอนตามยอดบิล ก แล้วเอาสลิปมาแนบบิล ข ก่อน SMS มาถึง = บิล ข ได้จากสลิป บิล ก ได้จาก SMS
        //    ด่าน 1 จับได้เฉพาะ SMS ที่มาแล้วและเวลาห่างกันไม่เกิน 2 นาที
        if ($owner = $this->otherBillOwningTransfer($txn, $slip)) {
            return $this->review($txn, $path, 'other_bill_amount', 'ยอดในสลิปตรงกับ'.$owner.' — ตรวจว่าเป็นการโอนคนละครั้งก่อนอนุมัติ ไม่งั้นจะได้เงินซ้ำ', $slip);
        }

        // ── ด่าน 6: จองเลขอ้างอิง + เติมเงิน (ล็อกบิล) ────────────────────────────────
        return $this->claimAndCredit($txn, $path, $slip, $credit, $overpaid, $trigger, $admin, $slipok, $userKey);
    }

    /**
     * ข้อความที่ลูกค้าเห็นในหน้าสถานะ (ไม่เปิดเผยรายละเอียดภายใน)
     */
    public static function customerMessage(?array $check): ?string
    {
        if (empty($check['decision'])) {
            return null;
        }

        return match ($check['decision']) {
            self::APPROVED => 'ตรวจสลิปผ่านแล้ว เงินเข้ากระเป๋าเรียบร้อย',
            self::DUPLICATE => 'สลิปนี้ถูกใช้ไปแล้ว — ถ้าโอนใหม่แล้ว กรุณาแนบสลิปใบใหม่ หรือติดต่อฝ่ายสนับสนุน',
            default => match ($check['code'] ?? '') {
                'amount_short' => 'ยอดในสลิปน้อยกว่ายอดที่แจ้ง แอดมินจะตรวจสอบให้ภายใน 24 ชั่วโมง',
                'receiver_mismatch', 'slipok_1014' => 'สลิปนี้ไม่ได้โอนเข้าบัญชีของบริษัท แอดมินจะตรวจสอบให้ภายใน 24 ชั่วโมง',
                'other_bill_amount' => 'ยอดในสลิปตรงกับบิลอีกใบ แอดมินจะตรวจสอบให้ภายใน 24 ชั่วโมง',
                'stale' => 'สลิปนี้เก่าเกินกว่าที่ระบบตรวจอัตโนมัติได้ แอดมินจะตรวจสอบให้ภายใน 24 ชั่วโมง',
                default => 'ได้รับสลิปแล้ว แอดมินจะตรวจสอบและเติมเงินให้ภายใน 24 ชั่วโมง',
            },
        };
    }

    /**
     * จองเลขอ้างอิง + เติมเงิน — ทั้งหมดในทรานแซกชันเดียว (ล้ม = ไม่มีอะไรค้าง)
     */
    private function claimAndCredit(PaymentTransaction $txn, string $path, array $slip, float $credit, float $overpaid, string $trigger, ?User $admin, SlipOkService $slipok, string $userKey): array
    {
        try {
            $outcome = DB::transaction(function () use ($txn, $path, $slip, $credit, $overpaid, $trigger, $admin) {
                $locked = PaymentTransaction::whereKey($txn->id)->lockForUpdate()->first();
                if (! $locked) {
                    return $this->result(self::SKIPPED, 'not_found', 'ไม่พบบิล');
                }

                // แอดมิน/แอป SMS Checker อนุมัติไปก่อนระหว่างที่รอ SlipOK → ไม่เติมซ้ำ แค่จดว่าสลิปใช้กับบิลนี้
                if ($locked->isCompleted()) {
                    $this->tryClaim($locked, $slip);

                    return $this->result(self::ALREADY_DONE, 'already_completed', 'บิลนี้ถูกอนุมัติไปแล้วก่อน SlipOK ตรวจเสร็จ');
                }
                if (! in_array($locked->status, ['pending', 'processing'], true)) {
                    return $this->result(self::SKIPPED, 'not_pending', 'บิลนี้ปิดไปแล้ว (สถานะ '.$locked->status.')');
                }

                $claim = $this->tryClaim($locked, $slip);
                if ($claim === 'taken') {
                    return $this->result(self::DUPLICATE, 'used', 'เลขอ้างอิงสลิปถูกจองโดยรายการอื่นพร้อมกัน');
                }

                $now = now()->toIso8601String();
                $metadata = $locked->metadata ?? [];
                $metadata['original_amount'] = $credit; // completeWalletTopup เติมตามยอดนี้
                $metadata = TopupSlips::withCheck($metadata, $path, $this->checkRecord(self::APPROVED, 'approved', 'ผ่านครบทุกด่าน', $slip, [
                    'credited_amount' => $credit,
                    'requested_amount' => round((float) data_get($locked->metadata, 'original_amount', $locked->amount), 2),
                    'overpaid_amount' => $overpaid >= 1 ? $overpaid : null,
                    'trigger' => $trigger,
                ]));
                $metadata['auto_approved'] = ['by' => 'slipok', 'at' => $now, 'trigger' => $trigger, 'admin_id' => $admin?->id];
                $metadata['requires_admin_review'] = false;
                if ($overpaid >= 1) {
                    // โอนเกิน: เติมตามยอดที่แจ้ง ส่วนเกินให้แอดมินติดต่อเติม/คืน
                    $metadata['overpay'] = ['amount' => $overpaid, 'resolved_at' => null];
                }
                $locked->update([
                    'metadata' => $metadata,
                    'gateway_response' => array_merge($locked->gateway_response ?? [], ['slipok_trans_ref' => $slip['trans_ref']]),
                ]);

                if (! app(PaymentService::class)->completePayment($locked)) {
                    throw new \RuntimeException('completePayment returned false');
                }

                return $this->result(self::APPROVED, 'approved', 'ตรวจสลิปผ่าน เติมเงิน ฿'.number_format($credit, 2));
            });
        } catch (\Throwable $e) {
            Log::error('WalletSlipAutoApprover: เติมเงินหลังตรวจสลิปไม่สำเร็จ', [
                'transaction_id' => $txn->transaction_id,
                'error' => $e->getMessage(),
            ]);

            return $this->review($txn, $path, 'credit_failed', 'สลิปผ่านแต่เติมเงินอัตโนมัติไม่สำเร็จ — ตรวจแล้วกดอนุมัติได้', $slip);
        }

        if ($outcome['decision'] === self::APPROVED) {
            // จ่ายจริงแล้ว → เคลียร์ตัวนับ flood (ลูกค้าประจำไม่ติดเพดาน) เหมือนบอท/จันทรา
            $slipok->clearFloodCounters(self::PLATFORM, $userKey);

            Log::info('WalletSlipAutoApprover: เติมเงินอัตโนมัติด้วยสลิป', [
                'transaction_id' => $txn->transaction_id,
                'trans_ref' => $slip['trans_ref'],
                'credited' => $credit,
                'overpaid' => $overpaid,
            ]);
        } elseif ($outcome['decision'] === self::DUPLICATE) {
            return $this->review($txn, $path, 'used', $outcome['reason'], $slip, self::DUPLICATE);
        }

        return $outcome;
    }

    /**
     * แอดมินอนุมัติด้วยมือ: จองเลขอ้างอิงของสลิปทุกใบในบิล (ใบที่ SlipOK อ่านได้) กันนำไปใช้ซ้ำในระบบอื่น
     * เรียกภายในทรานแซกชันที่ล็อกบิลไว้แล้ว
     *
     * บิลที่แนบหลายใบ: ใบหนึ่งถูกใช้ไปแล้วไม่ทำให้ใบอื่นใช้ไม่ได้ แต่ต้องมีอย่างน้อยหนึ่งใบที่ยังใช้ได้
     *
     * @param  bool  $sawEverySlip  true = แอดมินเห็นสลิปครบทุกใบก่อนกด (หน้าเว็บ) · false = เห็นเฉพาะใบล่าสุด (แอป SMS Checker)
     * @return string 'claimed' | 'none' (ใบที่ยังใช้ได้ไม่มีเลขอ้างอิงให้จอง) | 'taken' (ไม่มีใบที่ใช้ได้ — ห้ามอนุมัติ)
     */
    public function claimSlipReferences(PaymentTransaction $txn, bool $sawEverySlip = false): string
    {
        $claimed = false;
        $unread = false;
        $taken = false;

        // ใบล่าสุดก่อน — ถ้าต้องปฏิเสธ จะได้ไม่จองเลขของใบอื่นค้างไว้
        foreach (array_reverse(TopupSlips::all($txn->metadata)) as $slip) {
            $ref = TopupSlips::ref($slip);
            if ($ref === '') {
                $unread = $unread || $slip['latest'] || $sawEverySlip;

                continue;
            }

            $check = $slip['check'];
            $outcome = $this->tryClaim($txn, [
                'trans_ref' => $ref,
                'amount' => TopupSlips::amount($slip),
                'sender_name' => $check['sender_name'] ?? null,
                'receiver_account' => $check['receiver_account'] ?? null,
                'receiver_name' => $check['receiver_name'] ?? null,
                'sending_bank' => null,
                'receiving_bank' => null,
                'trans_timestamp' => $check['trans_timestamp'] ?? null,
            ]);
            if ($outcome === 'taken' && $slip['latest'] && ! $sawEverySlip) {
                return 'taken';
            }
            $claimed = $claimed || $outcome !== 'taken';
            $taken = $taken || $outcome === 'taken';
        }

        return match (true) {
            $claimed => 'claimed',
            $taken && ! $unread => 'taken',
            default => 'none',
        };
    }

    /**
     * จองเลขอ้างอิงลงทะเบียนกลาง — insert ตรงๆ ให้ unique index ตัดสิน (สองระบบส่งพร้อมกันชนะได้ใบเดียว)
     *
     * @return string 'claimed' | 'own' (เคยจองให้บิลนี้แล้ว) | 'taken' (ของคนอื่น)
     */
    private function tryClaim(PaymentTransaction $txn, array $slip): string
    {
        if ($slip['trans_ref'] === '') {
            return 'claimed';
        }

        try {
            // savepoint — insert ชนแล้วทรานแซกชันหลักยังใช้ต่อได้ (Postgres/SQLite ต้องการ)
            DB::transaction(fn () => SlipVerification::create([
                'trans_ref' => $slip['trans_ref'],
                'fortune_reading_id' => null,
                'consumed_by_platform' => self::PLATFORM,
                'consumed_by_user_id' => (string) $txn->user_id,
                'amount' => $slip['amount'],
                'sending_bank' => $slip['sending_bank'],
                'receiving_bank' => $slip['receiving_bank'],
                'receiver_account' => $slip['receiver_account'] !== null ? mb_substr((string) $slip['receiver_account'], 0, 64) : null,
                'sender_name' => $slip['sender_name'] !== null ? mb_substr((string) $slip['sender_name'], 0, 120) : null,
                'status' => 'verified',
                'flagged_review' => false,
                'raw' => [
                    'source' => self::PLATFORM,
                    'payment_transaction_id' => $txn->id,
                    'topup_ref' => $txn->transaction_id,
                    'trans_timestamp' => $slip['trans_timestamp'],
                ],
                'verified_at' => now(),
            ]));

            return 'claimed';
        } catch (UniqueConstraintViolationException $e) {
            return $this->isOwnClaim($slip['trans_ref'], $txn) ? 'own' : 'taken';
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                return $this->isOwnClaim($slip['trans_ref'], $txn) ? 'own' : 'taken';
            }
            throw $e;
        }
    }

    /**
     * บิลสลิปอื่นของผู้ใช้คนเดียวกันที่เติมเงินแล้วโดยไม่มีเลขอ้างอิงในทะเบียนกลาง และยอดเท่ากับสลิปนี้
     */
    private function unclaimedManualApprovalLike(PaymentTransaction $txn, float $paid): ?PaymentTransaction
    {
        return PaymentTransaction::query()
            ->where('user_id', $txn->user_id)
            ->where('type', 'wallet_topup')
            ->where('payment_method', PaymentGatewayService::BANK_SLIP_METHOD)
            ->where('status', 'completed')
            ->whereKeyNot($txn->id)
            ->where('created_at', '>=', now()->subDays(SlipOkService::MAX_SLIP_AGE_DAYS + 1))
            ->latest()
            ->limit(50)
            ->get()
            ->first(function (PaymentTransaction $other) use ($paid) {
                $slips = TopupSlips::all($other->metadata);
                $unread = array_filter($slips, fn (array $slip) => TopupSlips::ref($slip) === '');
                $hasRef = ! empty(data_get($other->gateway_response, 'slipok_trans_ref')) || count($unread) < count($slips);
                if ($hasRef && (count($slips) <= 1 || $unread === [])) {
                    return false; // ทุกใบมีเลขอ้างอิง = ทะเบียนกลางกันซ้ำให้แล้ว
                }

                $amounts = [data_get($other->metadata, 'original_amount'), $other->amount, ...array_map(fn (array $slip) => TopupSlips::amount($slip), $unread)];
                foreach ($amounts as $amount) {
                    if ($amount !== null && abs(round((float) $amount, 2) - $paid) < 0.005) {
                        return true;
                    }
                }

                return false;
            });
    }

    /**
     * เงินที่โอนตามสลิปนี้เป็นของบิลอื่นหรือไม่ (ทุกบิลมียอดเฉพาะเป็นเศษสตางค์ ยอดตรงเป๊ะ = เงินของบิลนั้น)
     *
     * ลำดับสำคัญ: ดูยอดที่ยังจองอยู่ก่อน แล้วค่อยดู SMS ที่ตัดไปแล้ว — SMS ที่เข้ามาระหว่างสองคำถามจึงไม่หลุด
     *
     * @param  array<string, mixed>  $slip  ผลจาก slipFacts()
     * @return string|null ข้อความให้แอดมินรู้ว่าเป็นของบิลไหน · null = ไม่ใช่ของบิลอื่น
     */
    private function otherBillOwningTransfer(PaymentTransaction $txn, array $slip): ?string
    {
        $paid = round((float) ($slip['amount'] ?? 0), 2);
        // เวลาใน SMS และยอดจองเก็บเป็นเวลาไทย · สลิปไม่มีเวลา = ถอยไปเท่าอายุสลิปที่รับ
        $at = empty($slip['trans_timestamp']) ? null : Carbon::parse($slip['trans_timestamp'])->setTimezone('Asia/Bangkok');
        $from = $at?->copy()->subMinutes(2) ?? now()->subDays(SlipOkService::MAX_SLIP_AGE_DAYS);

        // ยอดที่เพิ่งหมดเวลายังตัดด้วย SMS ที่มาช้าได้ (ช่วงผ่อนผันเดียวกับ SmsPaymentNotification)
        $grace = (int) config('smschecker.orphan.match_window_minutes', 60);
        $reserved = UniquePaymentAmount::whereBetween('unique_amount', [$paid - 0.001, $paid + 0.001])
            ->whereIn('status', ['reserved', 'expired'])
            ->where('expires_at', '>', $from->copy()->subMinutes($grace)->toDateTimeString())
            ->where('created_at', '<=', ($at?->copy()->addMinutes(2) ?? now())->toDateTimeString())
            ->get()
            ->first(fn (UniquePaymentAmount $row) => ! ($row->transaction_type === 'wallet_topup' && (int) $row->transaction_id === (int) $txn->id));
        if ($reserved) {
            $bill = $reserved->transaction_type === 'wallet_topup' ? PaymentTransaction::find($reserved->transaction_id) : null;

            return $bill ? 'ยอดเฉพาะของบิลเติมเงิน '.$bill->transaction_id.' ที่ยังรอเงินเข้า' : 'ยอดเฉพาะของบิลอื่นที่ยังรอเงินเข้า';
        }

        $sms = SmsPaymentNotification::where('type', 'credit')
            ->whereBetween('amount', [$paid - 0.001, $paid + 0.001])
            ->whereBetween('sms_timestamp', [$from->toDateTimeString(), ($at?->copy()->addDay() ?? now())->toDateTimeString()])
            ->where(fn ($q) => $q
                ->where(fn ($m) => $m->whereNotNull('matched_transaction_id')->where('matched_transaction_id', '!=', $txn->id))
                ->orWhere('status', 'external'))
            ->first();

        return $sms ? 'เงินที่ SMS ธนาคาร #'.$sms->id.' ตัดให้บิลอื่นไปแล้ว' : null;
    }

    /** เลขอ้างอิงนี้ถูกจองให้บิลนี้เอง (ตรวจซ้ำบิลเดิม ไม่ใช่การใช้ซ้ำ) */
    private function isOwnClaim(string $transRef, PaymentTransaction $txn): bool
    {
        if ($transRef === '') {
            return false;
        }
        $row = SlipVerification::where('trans_ref', $transRef)->first();

        return $row !== null
            && $row->consumed_by_platform === self::PLATFORM
            && (int) data_get($row->raw, 'payment_transaction_id') === (int) $txn->id;
    }

    /**
     * บัญชีปลายทางในสลิปตรงกับบัญชีบริษัทไหม
     *
     * SlipOK ปิดเลขบางหลัก (เช่น "xxx-x-x5514-x") → เทียบทีละตำแหน่ง ต้องยาวเท่ากันและเลขที่เห็น ≥4 หลักตรงทุกตัว
     * ความยาวไม่เท่า = ถือว่าไม่ตรง (ส่งแอดมิน)
     * สลิปที่มีเลขแต่ไม่ตรง = บัญชีอื่นแน่นอน · ไม่มีตัวเลขเลย (proxy เป็นชื่อ) → เชื่อได้เฉพาะตอน
     * SlipOK เปิด log (SlipOK เช็คบัญชีผู้รับเองแล้วตอบ 1014 ถ้าไม่ใช่) — กติกาเดียวกับบอท/จันทรา
     */
    private function receiverMatchesCompany(array $slip, bool $slipokChecksReceiver): bool
    {
        $mine = $this->company->receivingNumbers();
        if (empty($mine)) {
            return false;
        }

        foreach ([$slip['receiver_account'] ?? null, $slip['receiver_name'] ?? null] as $value) {
            $raw = (string) $value;
            if (strlen(preg_replace('/\D/', '', $raw)) < 4) {
                continue;
            }
            foreach ($mine as $number) {
                if (self::maskedNumberMatches($raw, $number)) {
                    return true;
                }
            }

            return false;
        }

        return $slipokChecksReceiver;
    }

    /** เลขบัญชีที่ปิดบางหลักตรงกับเลขเต็มไหม (น้อง Eve ใช้ร่วม) */
    public static function maskedNumberMatches(string $masked, string $number): bool
    {
        $pattern = strtolower(preg_replace('/[^0-9xX*]/', '', $masked));
        $pattern = str_replace('*', 'x', $pattern);

        if (strlen($pattern) === strlen($number)) {
            $matched = 0;
            for ($i = 0, $n = strlen($pattern); $i < $n; $i++) {
                if ($pattern[$i] === 'x') {
                    continue;
                }
                if ($pattern[$i] !== $number[$i]) {
                    return false;
                }
                $matched++;
            }

            return $matched >= 4;
        }

        // ความยาวไม่เท่า (ธนาคารปิดเลขคนละแบบ) → ไม่เดา: ชุดเลข 4 หลักที่บังเอิญอยู่ในเลขเรา
        // หรือ 4 หลักท้ายตรงกัน อาจเป็นบัญชีคนอื่นได้ → ให้แอดมินดูเอง (เงินเข้าช้าลง ดีกว่าเติมผิด)
        return false;
    }

    /** @return array{trans_ref:string, amount:?float, sender_name:?string, receiver_account:?string, receiver_name:?string, sending_bank:?string, receiving_bank:?string, trans_timestamp:?string} */
    private function slipFacts(array $verify): array
    {
        return [
            'trans_ref' => trim((string) ($verify['transRef'] ?? '')),
            'amount' => isset($verify['amount']) ? round((float) $verify['amount'], 2) : null,
            'sender_name' => $verify['sender_name'] ?? null,
            'receiver_account' => $verify['receiver_account'] ?? null,
            'receiver_name' => $verify['receiver_name'] ?? null,
            'sending_bank' => $verify['sending_bank'] ?? null,
            'receiving_bank' => $verify['receiving_bank'] ?? null,
            'trans_timestamp' => $verify['trans_timestamp'] ?? null,
        ];
    }

    private function whereUsed(array $usage): string
    {
        $by = (array) ($usage['used_by'] ?? []);

        return match (true) {
            ($usage['used_source'] ?? null) === SlipUsageRegistry::SOURCE_SMS_PAYMENT => 'บิลอื่นที่ SMS ธนาคารยืนยันไปแล้ว',
            ($by['platform'] ?? null) === self::PLATFORM => 'การเติมกระเป๋าอีกรายการ',
            ($by['platform'] ?? null) === 'juntraweb' => 'เว็บจันทรา.online',
            ! empty($by['reading_id']) => 'บิลดูดวง #'.$by['reading_id'],
            default => 'ระบบอื่นของบริษัท',
        };
    }

    /**
     * บันทึกผล "รอแอดมิน" ลงบิล — ไม่เขียนทับบิลที่จบไปแล้ว (เช่นแอดมินอนุมัติระหว่างรอ SlipOK)
     */
    private function review(PaymentTransaction $txn, string $path, string $code, string $reason, array $slip = [], string $decision = self::REVIEW): array
    {
        try {
            DB::transaction(function () use ($txn, $path, $code, $reason, $slip, $decision) {
                $locked = PaymentTransaction::whereKey($txn->id)->lockForUpdate()->first();
                if (! $locked || ! in_array($locked->status, ['pending', 'processing'], true)) {
                    return;
                }
                $metadata = $locked->metadata ?? [];
                $metadata = TopupSlips::withCheck($metadata, $path, $this->checkRecord($decision, $code, $reason, $slip));
                $metadata['requires_admin_review'] = true;
                $locked->update(['metadata' => $metadata]);
            });
        } catch (\Throwable $e) {
            Log::warning('WalletSlipAutoApprover: บันทึกผลตรวจไม่สำเร็จ', ['transaction_id' => $txn->transaction_id, 'error' => $e->getMessage()]);
        }

        Log::info('WalletSlipAutoApprover: ส่งให้แอดมินตรวจ', [
            'transaction_id' => $txn->transaction_id,
            'code' => $code,
            'trans_ref' => $slip['trans_ref'] ?? null,
        ]);

        return $this->result($decision, $code, $reason);
    }

    private function checkRecord(string $decision, string $code, string $reason, array $slip, array $extra = []): array
    {
        return array_filter(array_merge([
            'decision' => $decision,
            'code' => $code,
            'reason' => mb_substr($reason, 0, 250),
            'trans_ref' => ($slip['trans_ref'] ?? '') ?: null,
            'slip_amount' => $slip['amount'] ?? null,
            'sender_name' => $slip['sender_name'] ?? null,
            'receiver_account' => $slip['receiver_account'] ?? null,
            'receiver_name' => $slip['receiver_name'] ?? null,
            'trans_timestamp' => $slip['trans_timestamp'] ?? null,
            'used_source' => $slip['used_source'] ?? null,
            'checked_at' => now()->toIso8601String(),
        ], $extra), fn ($v) => $v !== null && $v !== '');
    }

    /** @return array{decision:string, code:string, reason:string} */
    private function result(string $decision, string $code, string $reason): array
    {
        return ['decision' => $decision, 'code' => $code, 'reason' => $reason];
    }
}
