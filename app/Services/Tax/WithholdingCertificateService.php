<?php

namespace App\Services\Tax;

use App\Models\KycVerification;
use App\Models\OwnerPayout;
use App\Models\TaxPayeeProfile;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Models\WithholdingCertificate;
use App\Services\NotificationService;
use App\Services\Wallet\WalletIncomeSource;
use App\Support\Tax\ThaiTaxId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * 🧾 หนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ) — เจ้าของสั่ง 2026-12-27
 *
 * โอนเงินถอนสำเร็จและมีภาษี → สร้างใบทันที (WithholdingCertificateObserver) · ตกหล่นมี tax:sync-certificates เก็บทุกวัน
 * ออกเลขที่ได้เมื่อครบสองอย่าง: ข้อมูลบริษัท (WithholdingPayer) และข้อมูลผู้รับเงิน (TaxPayeeProfile) · ขาดอย่างใด = รอไว้ก่อน
 * ตัวเลขมาจากที่บันทึกไว้ตอนยื่นคำขอถอน ไม่คิดใหม่
 */
class WithholdingCertificateService
{
    public const WITHDRAWAL = 'withdrawal';

    public const OWNER_PAYOUT = 'owner_payout';

    public function __construct(private readonly WithholdingPayer $payer) {}

    /**
     * สร้างใบของรายการโอนนี้ (มีแล้ว = คืนใบเดิม · ไม่มีภาษี/ยังไม่โอน = null) แล้วออกเลขที่ถ้าข้อมูลครบ
     */
    public function record(WithdrawalRequest|OwnerPayout $source): ?WithholdingCertificate
    {
        $data = $source instanceof OwnerPayout ? $this->fromOwnerPayout($source) : $this->fromWithdrawal($source);
        if ($data === null) {
            return null;
        }

        $certificate = WithholdingCertificate::firstOrCreate(
            ['active_key' => $data['source_type'].':'.$data['source_id']],
            $data + ['status' => WithholdingCertificate::AWAITING]
        );

        $fresh = $certificate->wasRecentlyCreated;
        $certificate = $this->issueIfReady($certificate);
        if ($fresh) {
            $this->notify($certificate);
        }

        return $certificate;
    }

    /**
     * ออกเลขที่และสำเนาข้อมูลลงใบ เมื่อข้อมูลสองฝั่งครบ
     */
    public function issueIfReady(WithholdingCertificate $certificate): WithholdingCertificate
    {
        if ($certificate->status !== WithholdingCertificate::AWAITING || ! $this->payer->ready()) {
            return $certificate;
        }

        $profile = TaxPayeeProfile::where('user_id', $certificate->user_id)->where('kind', $certificate->payee_kind)->first();
        if (! $profile) {
            return $certificate;
        }

        // เลขที่ต้องเรียงและไม่ซ้ำ → ออกทีละใบทั้งระบบ
        return Cache::lock('withholding-certificate-number', 20)->block(15, fn () => DB::transaction(function () use ($certificate, $profile) {
            $locked = WithholdingCertificate::whereKey($certificate->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== WithholdingCertificate::AWAITING) {
                return $locked;
            }

            $payer = $this->payer->get();
            $locked->update([
                'status' => WithholdingCertificate::ISSUED,
                'certificate_number' => $this->nextNumber(),
                'payer' => array_diff_key($payer, ['texts' => true]),
                'lines' => array_map(fn (array $line) => ['text' => $payer['texts'][$line['source']] ?? $line['text']] + $line, $locked->lines),
                'payee_name' => $profile->name,
                'payee_tax_id' => $profile->tax_id,
                'payee_address' => $profile->address,
                'issued_at' => now(),
            ]);

            return $locked;
        }));
    }

    /**
     * ผู้รับเงินบันทึกข้อมูลของตัวเอง → ออกใบที่รออยู่ให้ทันที
     *
     * @param  array{name: string, tax_id: string, address: string}  $data
     * @return int จำนวนใบที่ออกได้รอบนี้
     *
     * @throws RuntimeException ข้อความไทยสำหรับแสดงผู้ใช้
     */
    public function saveProfile(User $user, string $kind, array $data): int
    {
        $taxId = ThaiTaxId::normalize($data['tax_id']);
        if (! ThaiTaxId::isValid($taxId)) {
            throw new RuntimeException('เลขประจำตัวผู้เสียภาษีไม่ถูกต้อง ตรวจให้ครบ 13 หลักอีกครั้ง');
        }

        $defaults = $this->profileDefaults($user, $kind);
        if ($kind === TaxPayeeProfile::INDIVIDUAL) {
            if ($defaults['kyc_tax_id'] !== null && $defaults['kyc_tax_id'] !== $taxId) {
                throw new RuntimeException('เลขประจำตัวผู้เสียภาษีไม่ตรงกับบัตรที่ยืนยันตัวตนไว้');
            }
            // ชื่อต้องเป็นชื่อเดียวกับที่ยืนยันตัวตน
            $data['name'] = $defaults['kyc_name'] ?? $data['name'];
        }

        TaxPayeeProfile::updateOrCreate(['user_id' => $user->id, 'kind' => $kind], [
            'name' => trim($data['name']),
            'tax_id' => $taxId,
            'address' => trim((string) preg_replace('/\s+/u', ' ', $data['address'])),
        ]);

        return WithholdingCertificate::where('user_id', $user->id)->where('payee_kind', $kind)
            ->where('status', WithholdingCertificate::AWAITING)->orderBy('paid_on')->orderBy('id')->get()
            ->filter(fn (WithholdingCertificate $c) => $this->issueIfReady($c)->isIssued())
            ->count();
    }

    /**
     * ค่าตั้งต้นในฟอร์มของผู้รับเงิน
     *
     * @return array{name: string, tax_id: string, address: string, kyc_name: ?string, kyc_tax_id: ?string}
     */
    public function profileDefaults(User $user, string $kind): array
    {
        $profile = TaxPayeeProfile::where('user_id', $user->id)->where('kind', $kind)->first();

        if ($kind === TaxPayeeProfile::COMPANY) {
            $store = VendorStore::currentFor($user);

            return [
                'name' => $profile?->name ?? (string) $store?->company_name,
                'tax_id' => $profile?->tax_id ?? (string) $store?->tax_id,
                'address' => $profile?->address ?? trim(implode(' ', array_filter([$store?->store_address, $store?->store_city, $store?->store_state, $store?->store_postal_code]))),
                'kyc_name' => null,
                'kyc_tax_id' => null,
            ];
        }

        $kyc = KycVerification::where('user_id', $user->id)->where('status', 'approved')->latest('id')->first();
        $kycName = trim($user->thai_first_name.' '.$user->thai_last_name) ?: trim((string) $kyc?->name_th);
        // ถอดรหัสไม่ได้ (เปลี่ยน APP_KEY) = ถือว่าไม่มีเลขให้เทียบ
        $kycTaxId = ThaiTaxId::normalize(rescue(fn () => $kyc?->id_number_encrypted, null, false) ?: (string) $user->id_card_number);
        $kycTaxId = ThaiTaxId::isValid($kycTaxId) ? $kycTaxId : null;

        return [
            'name' => $kycName ?: (string) ($profile?->name ?? $user->name),
            'tax_id' => $profile?->tax_id ?? (string) $kycTaxId,
            'address' => $profile?->address ?? (string) ($user->id_card_address ?: ''),
            'kyc_name' => $kycName ?: null,
            'kyc_tax_id' => $kycTaxId,
        ];
    }

    /**
     * ประเภทผู้รับเงินที่คนนี้ต้องมีข้อมูล (บุคคลธรรมดาเสมอ · เพิ่มนิติบุคคลถ้าร้าน e-commerce เปิดในนามบริษัท)
     *
     * @return array<int, string>
     */
    public function kindsFor(User $user): array
    {
        return VendorStore::currentFor($user)?->business_type === 'company'
            ? [TaxPayeeProfile::INDIVIDUAL, TaxPayeeProfile::COMPANY]
            : [TaxPayeeProfile::INDIVIDUAL];
    }

    /**
     * แอดมินยกเลิกใบที่ข้อมูลผิด แล้วออกใบใหม่จากรายการโอนเดิม (เลขที่เดิมไม่ใช้ซ้ำ)
     *
     * @throws RuntimeException
     */
    public function cancelAndReissue(WithholdingCertificate $certificate, User $admin, string $reason): ?WithholdingCertificate
    {
        $source = $certificate->source_type === self::OWNER_PAYOUT
            ? OwnerPayout::find($certificate->source_id)
            : WithdrawalRequest::withTrashed()->find($certificate->source_id);
        if (! $source) {
            throw new RuntimeException('ไม่พบรายการโอนของใบนี้ จึงออกใบใหม่แทนไม่ได้');
        }

        DB::transaction(function () use ($certificate, $admin, $reason) {
            $locked = WithholdingCertificate::whereKey($certificate->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isIssued()) {
                throw new RuntimeException('ใบนี้ไม่ได้อยู่ในสถานะออกแล้ว');
            }
            $locked->update([
                'status' => WithholdingCertificate::CANCELLED,
                'active_key' => null,
                'cancelled_at' => now(),
                'cancelled_by' => $admin->id,
                'cancel_reason' => $reason,
            ]);
        });
        Log::info('Withholding certificate cancelled', ['certificate_id' => $certificate->id, 'admin_id' => $admin->id]);

        return $this->record($source);
    }

    /**
     * เก็บรายการโอนที่ยังไม่มีใบ และออกใบที่ข้อมูลครบแล้ว (รันซ้ำได้)
     *
     * @return array{created: int, issued: int}
     */
    public function sync(int $limit = 500): array
    {
        $created = 0;
        $missing = fn (Builder $query, string $type): Builder => $query->whereNotIn('id', WithholdingCertificate::query()
            ->where('source_type', $type)->whereNotNull('active_key')->select('source_id'))->orderBy('id')->limit($limit);

        $sources = $missing(WithdrawalRequest::query()->where('status', 'completed')
            ->where(fn ($q) => $q->where('tax', '>', 0)->orWhere('tax_platform_share', '>', 0)), self::WITHDRAWAL)->get()
            ->concat($missing(OwnerPayout::query()->where('status', 'paid')->where('tax', '>', 0), self::OWNER_PAYOUT)->get());
        foreach ($sources as $source) {
            $created += rescue(fn () => $this->record($source), null) !== null ? 1 : 0;
        }

        $issued = 0;
        if ($this->payer->ready()) {
            WithholdingCertificate::where('status', WithholdingCertificate::AWAITING)
                ->whereExists(fn ($q) => $q->from('tax_payee_profiles')
                    ->whereColumn('tax_payee_profiles.user_id', 'withholding_certificates.user_id')
                    ->whereColumn('tax_payee_profiles.kind', 'withholding_certificates.payee_kind'))
                ->orderBy('paid_on')->orderBy('id')->limit($limit)->get()
                ->each(function (WithholdingCertificate $certificate) use (&$issued) {
                    $issued += rescue(fn () => $this->issueIfReady($certificate)->isIssued(), false) ? 1 : 0;
                });
        }

        return ['created' => $created, 'issued' => $issued];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fromWithdrawal(WithdrawalRequest $withdrawal): ?array
    {
        if (! $withdrawal->isCompleted()) {
            return null;
        }

        $lines = [];
        foreach (array_filter((array) $withdrawal->tax_breakdown, 'is_array') as $line) {
            $lines[] = $this->line((string) ($line['source'] ?? WalletIncomeSource::GENERAL), (float) ($line['amount'] ?? 0), (float) ($line['tax'] ?? 0), (float) ($line['platform_share'] ?? 0));
        }
        // คำขอรุ่นเก่าไม่มีรายละเอียดแยกที่มา
        $lines = $lines ?: [$this->line(WalletIncomeSource::GENERAL, (float) $withdrawal->amount, (float) $withdrawal->tax, (float) $withdrawal->tax_platform_share)];

        $company = $withdrawal->wallet?->type === Wallet::TYPE_SHOP
            && VendorStore::currentFor((int) $withdrawal->user_id)?->business_type === 'company';

        return $this->attributes(self::WITHDRAWAL, (int) $withdrawal->id, (int) $withdrawal->user_id,
            $company ? TaxPayeeProfile::COMPANY : TaxPayeeProfile::INDIVIDUAL, $withdrawal->transfer_completed_at ?? $withdrawal->updated_at, $lines);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fromOwnerPayout(OwnerPayout $payout): ?array
    {
        if ($payout->status !== 'paid') {
            return null;
        }

        return $this->attributes(self::OWNER_PAYOUT, (int) $payout->id, (int) $payout->owner_id, TaxPayeeProfile::INDIVIDUAL,
            $payout->reviewed_at ?? $payout->updated_at, [$this->line(WithholdingPayer::BOT_RENTAL, (float) $payout->amount, (float) $payout->tax, 0.0)]);
    }

    /**
     * tax = ภาษีที่นำส่งทั้งหมดของบรรทัดนี้ (รวมส่วนที่แพลตฟอร์มออกให้ไรเดอร์)
     *
     * @return array{source: string, text: string, amount: float, tax: float, platform_tax: float}
     */
    private function line(string $source, float $amount, float $tax, float $platform): array
    {
        return ['source' => $source, 'text' => $this->payer->text($source), 'amount' => round($amount, 2), 'tax' => round($tax + $platform, 2), 'platform_tax' => round($platform, 2)];
    }

    /**
     * @param  array<int, array{source: string, text: string, amount: float, tax: float, platform_tax: float}>  $lines
     * @return array<string, mixed>|null
     */
    private function attributes(string $type, int $id, int $userId, string $kind, ?Carbon $paidAt, array $lines): ?array
    {
        // เงินส่วนที่ไม่ถูกหักภาษีไม่ต้องอยู่ในหนังสือรับรอง
        $lines = array_values(array_filter($lines, fn (array $line) => $line['tax'] > 0));
        if ($lines === []) {
            return null;
        }

        return [
            'source_type' => $type,
            'source_id' => $id,
            'user_id' => $userId,
            'payee_kind' => $kind,
            'paid_on' => ($paidAt ?? now())->toDateString(),
            'lines' => $lines,
            'income_total' => round(array_sum(array_column($lines, 'amount')), 2),
            'tax_total' => round(array_sum(array_column($lines, 'tax')), 2),
            'platform_tax' => round(array_sum(array_column($lines, 'platform_tax')), 2),
        ];
    }

    /**
     * เลขที่เรียงต่อปี พ.ศ. ที่ออก เช่น 2569-000001
     */
    private function nextNumber(): string
    {
        $prefix = (now()->year + 543).'-';
        $last = WithholdingCertificate::where('certificate_number', 'like', $prefix.'%')->orderByDesc('certificate_number')->value('certificate_number');

        return $prefix.str_pad((string) (($last ? (int) substr($last, strlen($prefix)) : 0) + 1), 6, '0', STR_PAD_LEFT);
    }

    /**
     * แจ้งผู้รับเงินครั้งเดียวต่อใบ — บริษัทยังไม่ตั้งค่า = ไม่แจ้ง เพราะผู้รับยังทำอะไรไม่ได้
     */
    private function notify(WithholdingCertificate $certificate): void
    {
        $needsProfile = ! TaxPayeeProfile::where('user_id', $certificate->user_id)->where('kind', $certificate->payee_kind)->exists();
        if (! $certificate->isIssued() && ! $needsProfile) {
            return;
        }

        try {
            app(NotificationService::class)->create(
                $certificate->user,
                'withholding_certificate',
                $certificate->isIssued() ? 'หนังสือรับรอง 50 ทวิ พร้อมแล้ว' : 'กรอกข้อมูลรับหนังสือรับรอง 50 ทวิ',
                $certificate->isIssued()
                    ? 'เลขที่ '.$certificate->certificate_number.' ภาษีที่หัก '.number_format((float) $certificate->tax_total, 2).' บาท เปิดดูและพิมพ์ได้เลย'
                    : 'การถอนเงินครั้งนี้ถูกหักภาษี ณ ที่จ่าย กรอกเลขผู้เสียภาษีและที่อยู่ครั้งเดียว ระบบจะออกหนังสือรับรองให้ทุกครั้ง',
                ['certificate_id' => $certificate->id],
                route('user.wallet.tax-certificates.index'),
                $certificate->isIssued() ? 'ดูหนังสือรับรอง' : 'กรอกข้อมูล'
            );
        } catch (\Throwable $e) {
            Log::warning('Withholding certificate notify failed', ['certificate_id' => $certificate->id, 'error' => $e->getMessage()]);
        }
    }
}
