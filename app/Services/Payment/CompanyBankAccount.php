<?php

namespace App\Services\Payment;

use App\Models\PaymentBankAccount;
use App\Models\PaymentGateway;
use App\Models\SmsCheckerDevice;
use App\Models\SmsPaymentNotification;
use App\Models\WalletSetting;
use Illuminate\Support\Facades\Log;

/**
 * 🏦 บัญชีรับโอนของบริษัท (บริษัท เอ็กแมน เอนเตอร์ไพรส์ จำกัด) — แหล่งเดียวของ "ลูกค้าต้องโอนเข้าบัญชีไหน"
 *
 * ใช้ร่วมกันทุกที่ที่โชว์/ตรวจบัญชีรับเงินเติมกระเป๋า:
 *   - หน้าเว็บ /wallet/deposit (ส่วนโอนธนาคาร) และหน้าสถานะเติมเงิน
 *   - API มือถือ (bank_info ผ่าน BankTransferProvider)
 *   - ด่าน "บัญชีปลายทางในสลิปตรงกับบัญชีบริษัท" ของ WalletSlipAutoApprover
 *
 * ลำดับการหา (ห้าม hardcode เลขบัญชีในโค้ด — แอดมินตั้งเองในหน้า Admin → บัญชีธนาคาร):
 *   1. แถว payment_bank_accounts ที่เปิดใช้ (บัญชีหลักก่อน แล้วตาม sort_order) และมีเลขบัญชี
 *   2. credentials ของเกตเวย์ bank_transfer (bank_name / account_number / account_name)
 *   ไม่เจอเลย = null → ซ่อนช่องทางโอนธนาคาร (ห้ามโชว์บัญชีตัวอย่าง/ข้อความ placeholder ให้ลูกค้า)
 */
class CompanyBankAccount
{
    /** ค่าตัวอย่างที่ระบบเก่าเคยใส่แทนเลขบัญชีจริง — เจอแล้วถือว่า "ยังไม่ได้ตั้งค่า" */
    private const PLACEHOLDERS = ['ไม่ได้ระบุเลขบัญชี', 'ไม่ได้ระบุธนาคาร', '-', 'xxx', 'XXX'];

    /** มือถือ SMS Checker เงียบเกินกี่นาที = ถือว่าไม่ได้ฟังอยู่ */
    private const PHONE_OFFLINE_MINUTES = 30;

    /** @var array<string, mixed>|null|false false = ยังไม่ได้หา (memo ต่อ instance) */
    private array|null|false $resolved = false;

    /**
     * บัญชีรับโอนของบริษัท (null = ยังไม่ได้ตั้งค่า)
     *
     * @return array{source:string, id:int|null, bank_code:string|null, bank_name:string, account_number:string,
     *               account_name:string, branch:string|null, promptpay_id:string|null, promptpay_type:string|null,
     *               qr_image_url:string|null}|null
     */
    public function resolve(): ?array
    {
        if ($this->resolved !== false) {
            return $this->resolved;
        }

        return $this->resolved = $this->fromBankAccounts() ?? $this->fromGateway();
    }

    /** มีบัญชีรับโอนให้ลูกค้าเห็นแล้วหรือยัง */
    public function isConfigured(): bool
    {
        return $this->resolve() !== null;
    }

    /**
     * เปิดรับ "โอนธนาคาร" ให้ลูกค้าได้จริงไหม = แอดมินเปิดสวิตช์ + ตั้งบัญชีรับโอนแล้ว
     */
    public function bankTransferAvailable(): bool
    {
        return (bool) WalletSetting::get('bank_transfer_enabled', false) && $this->isConfigured();
    }

    /**
     * ช่องทางเติมเงินนี้เปิดตามสวิตช์ใน Wallet Settings ไหม
     *
     * - promptpay      → promptpay_enabled (ไม่มีแถว = เปิด ตามค่าเริ่มต้นของ migration)
     *                    + บัญชีหลักต้องมีเลขพร้อมเพย์ (ไม่มี = ซ่อน ห้ามสลับไปใช้พร้อมเพย์ของบัญชีอื่น)
     * - bank_transfer* → bank_transfer_enabled (ไม่มีแถว = ปิด) + ต้องตั้งบัญชีรับโอนแล้ว
     * - ช่องทางอื่น    → ให้ตาราง payment_gateways ตัดสินอย่างเดียว (ไม่มีสวิตช์ในกระเป๋า)
     */
    public function topupMethodEnabled(string $code): bool
    {
        return match ($code) {
            'promptpay' => (bool) WalletSetting::get('promptpay_enabled', true) && ! $this->promptPayMissing(),
            'bank_transfer', \App\Services\PaymentGatewayService::BANK_SLIP_METHOD => $this->bankTransferAvailable(),
            default => true,
        };
    }

    /**
     * บัญชีหลักจากหน้า Admin → บัญชีธนาคาร ยังไม่ได้ใส่เลขพร้อมเพย์
     *
     * 🐛 (2026-12-25) เดิม PromptPayProvider เลือก "บัญชีไหนก็ได้ที่มีพร้อมเพย์" → ตั้งบัญชีบริษัทเป็นบัญชีหลักแล้ว
     *    QR เติมเงินยังพาเงินไปเข้าบัญชีอื่น · ระบบเดิมที่ตั้งพร้อมเพย์ไว้ในเกตเวย์อย่างเดียวไม่กระทบ
     */
    public function promptPayMissing(): bool
    {
        $account = $this->resolve();

        return $account !== null
            && $account['source'] === 'payment_bank_accounts'
            && empty($account['promptpay_id']);
    }

    /**
     * พร้อมเพย์ของบัญชีหลัก (null = ไม่มี)
     *
     * @return array{id:string, type:string, name:string}|null
     */
    public function promptPayReceiver(): ?array
    {
        $account = $this->resolve();
        if (! $account || empty($account['promptpay_id'])) {
            return null;
        }

        return [
            'id' => (string) $account['promptpay_id'],
            'type' => $this->promptPayType((string) $account['promptpay_id'], $account['promptpay_type'] ?? null),
            'name' => (string) $account['account_name'],
        ];
    }

    /**
     * ประเภทพร้อมเพย์จากจำนวนหลัก — นิติบุคคลใช้เลขผู้เสียภาษี 13 หลัก ถ้าไม่ได้เลือกประเภทไว้
     * แล้วถือเป็นเบอร์โทร QR จะสแกนจ่ายไม่ได้
     */
    private function promptPayType(string $id, ?string $type): string
    {
        $digits = preg_replace('/\D/', '', $id);

        return match (true) {
            strlen($digits) === 13 && ! str_starts_with($digits, '0066') => 'citizen_id',
            strlen($digits) === 15 => 'ewallet',
            default => $type ?: 'phone',
        };
    }

    /**
     * กรองรายการรหัสช่องทางเติมเงินด้วยสวิตช์ของกระเป๋า (ใช้ทั้งเว็บและ API มือถือ)
     *
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    public function filterTopupMethods(array $codes): array
    {
        return array_values(array_filter($codes, fn ($code) => $this->topupMethodEnabled((string) $code)));
    }

    /**
     * QR พร้อมเพย์ของบัญชีบริษัท ฝังยอดเงิน (data URI) — '' = บัญชีนี้ไม่มีพร้อมเพย์/สร้างไม่ได้
     */
    public function promptPayQr(float $amount): string
    {
        $receiver = $this->promptPayReceiver();
        if (! $receiver || $amount <= 0) {
            return '';
        }

        try {
            return app(PromptPayProvider::class)->generateQrDataUriFor(
                $receiver['id'],
                $receiver['type'],
                round($amount, 2)
            );
        } catch (\Throwable $e) {
            Log::warning('CompanyBankAccount: สร้าง QR พร้อมเพย์ไม่สำเร็จ', ['error' => $e->getMessage()]);

            return '';
        }
    }

    /**
     * 📲 (2026-12-29) โอนยอดตรงแล้วเงินเข้าเองได้ตอนนี้ไหม (ไม่ต้องแนบสลิป)
     *
     * = มือถือ SMS Checker ของแพลตฟอร์มที่เคยส่งแจ้งเงินของธนาคารนี้ยังติดต่อกับเว็บอยู่
     * มือถือดับ/เน็ตหลุด/ปิดการยืนยันอัตโนมัติ = false → หน้าบิลต้องกลับไปขอสลิป ห้ามบอกให้ลูกค้ารอเงินที่ไม่มีใครเห็น
     */
    public function smsListening(): bool
    {
        $bank = $this->resolve()['bank_code'] ?? null;
        if (! $bank || ! config('smschecker.enabled', true) || ! config('smschecker.auto_confirm_matched', true)) {
            return false;
        }

        try {
            // แอปซิงก์ทุก ~5 นาที เผื่อมือถือพักหน้าจอ
            $online = SmsCheckerDevice::active()
                ->where('last_active_at', '>=', now()->subMinutes(self::PHONE_OFFLINE_MINUTES))
                ->get()
                ->filter(fn (SmsCheckerDevice $device) => $device->isAdminDevice())
                ->pluck('device_id');

            return $online->isNotEmpty() && SmsPaymentNotification::whereIn('device_id', $online)
                ->where('bank', $bank)
                ->where('created_at', '>=', now()->subDays(30))
                ->exists();
        } catch (\Throwable $e) {
            Log::debug('CompanyBankAccount: เช็คมือถือ SMS ไม่ได้ - '.$e->getMessage());

            return false;
        }
    }

    /**
     * เลขบัญชี/พร้อมเพย์ของบริษัทเป็นตัวเลขล้วน (ใช้เทียบกับบัญชีปลายทางในสลิป)
     *
     * @return array<int, string>
     */
    public function receivingNumbers(): array
    {
        $account = $this->resolve();
        if (! $account) {
            return [];
        }

        $numbers = [];
        foreach ([$account['account_number'] ?? null, $account['promptpay_id'] ?? null] as $value) {
            $digits = preg_replace('/\D/', '', (string) $value);
            if (strlen($digits) < 4) {
                continue;
            }
            $numbers[] = $digits;

            // เบอร์มือถือพร้อมเพย์ 0812345678 ⇄ 66812345678 (สลิปบางธนาคารแสดงแบบรหัสประเทศ)
            if (strlen($digits) === 10 && $digits[0] === '0') {
                $numbers[] = '66'.substr($digits, 1);
            }
        }

        return array_values(array_unique($numbers));
    }

    /**
     * บัญชีจากหน้า Admin → บัญชีธนาคาร (payment_bank_accounts)
     */
    private function fromBankAccounts(): ?array
    {
        try {
            $rows = PaymentBankAccount::active()
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        } catch (\Throwable $e) {
            Log::debug('CompanyBankAccount: อ่าน payment_bank_accounts ไม่ได้ - '.$e->getMessage());

            return null;
        }

        foreach ($rows as $row) {
            if (! $this->isAccountNumber($row->account_number) || ! $this->isReal($row->account_name)) {
                continue;
            }

            return [
                'source' => 'payment_bank_accounts',
                'id' => (int) $row->id,
                'bank_code' => $row->bank_code ?: null,
                'bank_name' => (string) ($row->bank_name ?: (PaymentBankAccount::supportedBanks()[$row->bank_code] ?? $row->bank_code)),
                'account_number' => trim((string) $row->account_number),
                'account_name' => trim((string) $row->account_name),
                'branch' => $row->branch ?: null,
                'promptpay_id' => $row->promptpay_id ?: null,
                'promptpay_type' => $row->promptpay_type ?: null,
                'qr_image_url' => $row->qr_image_url,
            ];
        }

        return null;
    }

    /**
     * บัญชีจาก credentials ของเกตเวย์ bank_transfer (ระบบเดิม)
     */
    private function fromGateway(): ?array
    {
        try {
            $gateway = PaymentGateway::findByCode('bank_transfer');
        } catch (\Throwable $e) {
            return null;
        }
        if (! $gateway) {
            return null;
        }

        $number = $gateway->getCredential('account_number');
        $name = $gateway->getCredential('account_name');
        $bank = $gateway->getCredential('bank_name');
        if (! $this->isAccountNumber($number) || ! $this->isReal($name) || ! $this->isReal($bank)) {
            return null;
        }

        return [
            'source' => 'gateway',
            'id' => null,
            'bank_code' => $gateway->getCredential('bank_code') ?: null,
            'bank_name' => trim((string) $bank),
            'account_number' => trim((string) $number),
            'account_name' => trim((string) $name),
            'branch' => $gateway->getCredential('branch') ?: null,
            'promptpay_id' => null,
            'promptpay_type' => null,
            'qr_image_url' => null,
        ];
    }

    /** เลขบัญชีจริงต้องมีตัวเลขอย่างน้อย 4 หลัก (ไว้เทียบกับสลิปได้) */
    private function isAccountNumber(mixed $value): bool
    {
        return $this->isReal($value) && strlen(preg_replace('/\D/', '', (string) $value)) >= 4;
    }

    private function isReal(mixed $value): bool
    {
        $value = trim((string) $value);

        return $value !== '' && ! in_array($value, self::PLACEHOLDERS, true);
    }
}
