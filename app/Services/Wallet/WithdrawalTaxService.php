<?php

namespace App\Services\Wallet;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\DeliveryFeeCalculator;
use Illuminate\Support\Facades\DB;

/**
 * ภาษีหัก ณ ที่จ่ายตอนถอนเงิน — สูตรเดียวของทุกหน้า (เว็บสมาชิก ร้านค้า แอป แอดมิน และตอนสร้างคำขอจริง)
 *
 * กติกา (เจ้าของสั่ง 2026-12-23):
 *  - หักทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ (ซอยถอนทีละน้อยก็เสียเท่าถอนก้อนเดียว)
 *  - อัตราตามที่มาของเงิน: อัตราหลัก (tax_percentage) · ไรเดอร์ (tax_rate_rider)
 *    · ยอดขายร้าน e-commerce (tax_rate_shop) · เงินที่เติมเอง/ได้คืน (tax_rate_own)
 *  - รายได้ไรเดอร์ = อัตราหลัก 3% เท่ารายได้อื่น (เจ้าของสั่ง 2026-12-29 แทน 1.5% ที่แพลตฟอร์มออกให้ครึ่งหนึ่ง)
 *    ถ้าแอดมินตั้งต่ำกว่าอัตราหลัก ส่วนต่างแพลตฟอร์มยังออกให้และข้อความทุกหน้าบอกตามจริง
 *  - ยอดขายของร้านที่ไม่จด VAT = อัตราหลัก (เจ้าของสั่ง 2026-12-25: ไม่คิด VAT กับลูกค้า แต่หัก ณ ที่จ่าย 3% ของร้าน)
 *
 * วิธีหาที่มา: ไล่รายการในกระเป๋าตั้งแต่แรกจนถึงปัจจุบัน เงินเข้าเติมถังของที่มานั้น
 * เงินออกหักทุกถังตามสัดส่วน (ยกเว้นรายการที่ผูกกับรายได้แบบใดแบบหนึ่ง) เงินคืนกลับเข้าถังเดิมที่จ่ายออกไป
 * คิดเป็นสตางค์ (จำนวนเต็ม) ทั้งหมด — ผลเท่าเดิมทุกครั้งที่คิดจากข้อมูลชุดเดียวกัน
 */
class WithdrawalTaxService
{
    private const CHUNK = 5000;

    /** หน่วยย่อยของอัตรา: 1% = 10,000 หน่วย */
    private const RATE_UNITS = 10000;

    /**
     * ยอดในกระเป๋าแยกตามที่มา (บาท) — ผลรวมเท่ากับยอดคงเหลือเสมอ
     *
     * @return array<string, float>
     */
    public function sourceBalances(Wallet $wallet): array
    {
        return array_map(fn (int $satang): float => $satang / 100, $this->balancesInSatang($wallet));
    }

    /**
     * แยกยอดที่จะย้ายออกตามสัดส่วนที่มาของเงินในกระเป๋าตอนนี้ (ที่มา → สตางค์)
     *
     * @return array<string, int>
     */
    public function sourcesFor(Wallet $wallet, float $amount): array
    {
        return $this->split($this->satang($amount), $this->balancesInSatang($wallet));
    }

    /**
     * คิดภาษีของยอดถอนนี้จากที่มาของเงินในกระเป๋าตอนนี้
     */
    public function quote(Wallet $wallet, float $amount): WithdrawalTaxQuote
    {
        $rates = $this->rates();
        if ($rates === null || $this->satang($amount) <= 0) {
            return new WithdrawalTaxQuote(round($amount, 2));
        }

        return $this->calculate($this->split($this->satang($amount), $this->balancesInSatang($wallet)), $rates);
    }

    /**
     * คิดภาษีของเงินที่มาจากแหล่งเดียวทั้งก้อน ไม่ผูกกระเป๋าใคร — เครื่องคิดเลขของแอดมิน และการถอนรายได้ของเจ้าของบอท (ไม่ผ่านกระเป๋า)
     */
    public function quoteForSource(string $source, float $amount): WithdrawalTaxQuote
    {
        $rates = $this->rates();
        if ($rates === null || $this->satang($amount) <= 0) {
            return new WithdrawalTaxQuote(round($amount, 2));
        }

        $source = in_array($source, WalletIncomeSource::ALL, true) ? $source : WalletIncomeSource::GENERAL;

        return $this->calculate([$source => $this->satang($amount)], $rates);
    }

    /**
     * กติกาภาษีเป็นข้อความ (หนึ่งรายการต่อที่มาของเงิน) — ใส่ผู้ใช้มา = ที่มาที่ผู้ใช้มีเงินอยู่จริงขึ้นก่อน
     *
     * @return array<int, array{source: string, label: string, rate: float, platform_rate: float, reason: string, is_yours: bool}>
     */
    public function policy(?User $user = null, ?Wallet $wallet = null): array
    {
        $rates = $this->rates();
        if ($rates === null) {
            return [];
        }

        $wallet ??= $user ? Wallet::personal()->where('user_id', $user->id)->first() : null;
        $balances = $wallet && (float) $wallet->balance > 0 ? $this->balancesInSatang($wallet) : [];

        $yours = $others = [];
        foreach ([WalletIncomeSource::GENERAL, WalletIncomeSource::FRESH, WalletIncomeSource::RIDER, WalletIncomeSource::SHOP, WalletIncomeSource::SHOP_NO_VAT, WalletIncomeSource::OWN] as $source) {
            $mine = ($balances[$source] ?? 0) > 0;
            $entry = [
                'source' => $source,
                'label' => WalletIncomeSource::label($source),
                'rate' => $rates[$source],
                'platform_rate' => $this->platformRate($source, $rates),
                'reason' => $this->reason($source, $rates),
                'is_yours' => $mine,
            ];
            $mine ? $yours[] = $entry : $others[] = $entry;
        }

        return array_merge($yours, $others);
    }

    /**
     * ข้อความกติกาของที่มาเดียว (null = ปิดการหักภาษี)
     */
    public function reasonFor(string $source): ?string
    {
        $rates = $this->rates();

        return $rates === null ? null : $this->reason($source, $rates);
    }

    /**
     * ข้อความเมื่อเงินในกระเป๋ามาจากหลายทาง
     */
    public function mixedNote(): string
    {
        return 'เงินในกระเป๋ามาจากหลายทาง ระบบจึงแยกยอดถอนตามที่มาของเงิน แล้วคิดภาษีแต่ละส่วนตามอัตราของส่วนนั้น';
    }

    /**
     * กติกาภาษีแบบบรรทัดเดียว สำหรับหน้าคู่มือที่ไม่รู้ว่าเงินของผู้อ่านมาจากไหน (null = ปิดการหักภาษี)
     */
    public function summary(): ?string
    {
        $rates = $this->rates();
        if ($rates === null) {
            return null;
        }

        $text = fn (string $source): string => $rates[$source] > 0 ? $this->pct($rates[$source]).'%' : 'ไม่หัก';

        return 'หักภาษี ณ ที่จ่ายทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ: รายได้ทั่วไป '.$text(WalletIncomeSource::GENERAL)
            .' · รายได้ไรเดอร์ '.$text(WalletIncomeSource::RIDER)
            .' · ยอดขายร้าน e-commerce ที่คิด VAT แล้ว '.$text(WalletIncomeSource::SHOP)
            .' · ยอดขายร้าน e-commerce ที่ไม่จด VAT '.$text(WalletIncomeSource::SHOP_NO_VAT);
    }

    /**
     * อัตราภาษีต่อที่มา (%) — null = ไม่หักภาษี
     *
     * อัตราแยกถูกจำกัดไม่ให้เกินอัตราหลักเสมอ ส่วนที่แพลตฟอร์มออกให้จึงไม่มีวันติดลบ
     *
     * @return array<string, float>|null
     */
    public function rates(): ?array
    {
        if (! (bool) WalletSetting::get('tax_enabled', false)) {
            return null;
        }

        $base = $this->clamp((float) WalletSetting::get('tax_percentage', 0), 100.0);
        if ($base <= 0) {
            return null;
        }

        return [
            WalletIncomeSource::GENERAL => $base,
            WalletIncomeSource::FRESH => $base,
            WalletIncomeSource::OWN => $this->clamp((float) WalletSetting::get('tax_rate_own', $base), $base),
            WalletIncomeSource::RIDER => $this->clamp((float) WalletSetting::get('tax_rate_rider', $base), $base),
            WalletIncomeSource::SHOP => $this->clamp((float) WalletSetting::get('tax_rate_shop', 0), $base),
            WalletIncomeSource::SHOP_NO_VAT => $base,
        ];
    }

    /**
     * คิดภาษีจากยอดที่แยกที่มาแล้ว — ปัดเศษภาษีรวมครั้งเดียว แล้วกระจายลงแต่ละบรรทัดให้ผลรวมตรงกัน
     *
     * @param  array<string, int>  $amounts  ที่มา → สตางค์
     * @param  array<string, float>  $rates
     */
    private function calculate(array $amounts, array $rates): WithdrawalTaxQuote
    {
        $amounts = array_filter($amounts, fn (int $satang) => $satang > 0);
        $divisor = 100 * self::RATE_UNITS;

        $floors = $remainders = [];
        $sumRemainder = 0;
        foreach ($amounts as $source => $satang) {
            [$floors[$source], $remainders[$source]] = $this->mulDiv($satang, $this->rateUnits($rates[$source]), $divisor);
            $sumRemainder += $remainders[$source];
        }
        $taxes = $this->spreadRemainder($floors, $remainders, intdiv(2 * $sumRemainder + $divisor, 2 * $divisor));

        $lines = [];
        $total = array_sum($amounts);
        $platformTotal = 0;
        foreach ($amounts as $source => $satang) {
            $platform = 0;
            if ($this->platformRate($source, $rates) > 0) {
                [$whole, $rest] = $this->mulDiv($satang, $this->rateUnits($rates[WalletIncomeSource::GENERAL]), $divisor);
                $platform = max(0, $whole + (2 * $rest >= $divisor ? 1 : 0) - $taxes[$source]);
            }
            $platformTotal += $platform;

            $lines[] = [
                'source' => $source,
                'label' => WalletIncomeSource::label($source),
                'amount' => (float) ($satang / 100),
                'rate' => $rates[$source],
                'tax' => (float) ($taxes[$source] / 100),
                'platform_share' => (float) ($platform / 100),
                'reason' => $this->reason($source, $rates),
            ];
        }

        $tax = array_sum($taxes);

        return new WithdrawalTaxQuote(
            amount: $total / 100,
            tax: $tax / 100,
            platformShare: $platformTotal / 100,
            lines: $lines,
            effectiveRate: round($tax / $total * 100, 2),
            note: count($lines) > 1 ? $this->mixedNote() : ($lines[0]['reason'] ?? ''),
        );
    }

    /**
     * อัตราที่แพลตฟอร์มออกให้ (%) — มีเฉพาะรายได้ไรเดอร์
     * ร้าน e-commerce กับเงินที่เติมเองเป็นแค่อัตราต่ำกว่า แพลตฟอร์มไม่ได้จ่ายแทน
     *
     * @param  array<string, float>  $rates
     */
    private function platformRate(string $source, array $rates): float
    {
        return $source === WalletIncomeSource::RIDER
            ? round(max(0.0, $rates[WalletIncomeSource::GENERAL] - $rates[$source]), 4)
            : 0.0;
    }

    /**
     * เหตุผลของอัตรานี้เป็นภาษาไทย (ตัวเลขมาจากค่าตั้งจริงทุกตัว)
     *
     * @param  array<string, float>  $rates
     */
    private function reason(string $source, array $rates): string
    {
        $rate = $rates[$source];

        if ($source === WalletIncomeSource::RIDER && ($platform = $this->platformRate($source, $rates)) > 0) {
            $share = $this->platformDeliveryShare();

            return ($rate > 0
                    ? 'ไรเดอร์จ่ายภาษีเพียง '.$this->pct($rate).'% อีก '.$this->pct($platform).'% แพลตฟอร์มออกให้'
                    : 'ไรเดอร์ไม่ต้องจ่ายภาษี แพลตฟอร์มออกให้ทั้งหมด '.$this->pct($platform).'%')
                .($share > 0 ? ' เพราะแพลตฟอร์มหักส่วนแบ่งค่าส่ง '.$this->pct($share).'% ไปแล้ว' : '');
        }

        if ($rate <= 0) {
            return $source === WalletIncomeSource::SHOP
                ? 'ยอดขายจากร้าน e-commerce ไม่ถูกหักภาษีตอนถอน เพราะแต่ละออเดอร์คิดค่า GP และ VAT เรียบร้อยตั้งแต่ตอนขายแล้ว ระบบจึงไม่หักซ้ำ รายได้ของร้านให้ร้านยื่นภาษีเอง'
                : 'ไม่หักภาษีตอนถอน';
        }

        if ($source === WalletIncomeSource::SHOP_NO_VAT) {
            return 'ร้านไม่ได้จด VAT ระบบจึงไม่คิด VAT กับลูกค้า แต่หักภาษี ณ ที่จ่าย '.$this->pct($rate).'% ทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ';
        }

        return 'หักภาษี ณ ที่จ่าย '.$this->pct($rate).'% ทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ';
    }

    /**
     * ส่วนแบ่งค่าส่งที่แพลตฟอร์มหักไว้ (%) จากค่าตั้งไรเดอร์
     */
    private function platformDeliveryShare(): float
    {
        return $this->clamp(100.0 - app(DeliveryFeeCalculator::class)->floatSetting('rider.rider_share_percent'), 100.0);
    }

    /**
     * ไล่รายการในกระเป๋าแล้วคืนยอดคงเหลือแยกตามที่มา (สตางค์) ผลรวม = ยอดคงเหลือ
     *
     * @return array<string, int>
     */
    private function balancesInSatang(Wallet $wallet): array
    {
        $balance = max(0, $this->satang((float) $wallet->balance));
        $buckets = array_fill_keys(WalletIncomeSource::ALL, 0);
        if ($balance === 0) {
            return $buckets;
        }

        // ยอดที่ไม่มีรายการรองรับ (กระเป๋าเก่า/ปรับยอดตรง) ถือเป็นยอดยกมาแบบ general ตั้งแต่ต้น
        // ใส่ก่อนไล่รายการ ไม่ใช่เติมตอนท้าย — ไม่งั้นถอนหลายครั้งจะเสียภาษีไม่เท่าถอนก้อนเดียว
        $buckets[WalletIncomeSource::GENERAL] = max(0, $balance - $this->netOfRows($wallet));

        // รายการเดิมที่แอดมินคืน/ย้อนอ้างด้วย id → จำที่มาเฉพาะตัวที่ถูกอ้างจริง
        $wanted = $this->baseQuery($wallet)
            ->whereIn('reference_type', WalletIncomeSource::BY_TRANSACTION_ID)
            ->pluck('reference_id')->filter()->flip()->all();

        /** @var array<string, array<string, int>> $paid ที่มาของเงินที่จ่ายออกไป ต่อกุญแจของรายการจ่าย */
        $paid = [];
        /** @var array<int, array<string, int>> $byId */
        $byId = [];
        /** @var array<int, array<string, int>> $deposits ที่มาของเงินประกันไรเดอร์ที่หักจากกระเป๋า ต่อครั้งที่หัก */
        $deposits = [];

        $rows = $this->baseQuery($wallet)
            ->select(['id', 'type', 'amount', 'reference_type', 'reference_id'])
            ->selectRaw('CASE WHEN balance_after > balance_before THEN 1 ELSE 0 END as went_up')
            // metadata ก้อนใหญ่ — ดึงเฉพาะแถวที่ต้องใช้ตัดสินจริง
            ->selectRaw(
                'CASE WHEN reference_type IS NULL OR reference_type IN ('
                    .implode(',', array_fill(0, count(WalletIncomeSource::METADATA_REFERENCES), '?')).') THEN metadata END as metadata',
                WalletIncomeSource::METADATA_REFERENCES
            )
            ->lazyById(self::CHUNK);

        foreach ($rows as $row) {
            $amount = $this->satang((float) $row->amount);
            if ($amount <= 0) {
                continue;
            }

            $type = (string) $row->type;
            $ref = $row->reference_type;
            $refId = $row->reference_id === null ? null : (int) $row->reference_id;
            $meta = $row->metadata ? json_decode($row->metadata, true) : null;
            $meta = is_array($meta) ? $meta : null;
            $byOriginal = in_array($ref, WalletIncomeSource::BY_TRANSACTION_ID, true) && $refId !== null;

            if ($this->isIncoming($type, (bool) $row->went_up)) {
                $added = $this->credit($type, $ref, $refId, $meta, $amount, $byOriginal, $paid, $byId, $deposits);
                foreach ($added as $source => $satang) {
                    $buckets[$source] += $satang;
                }
                if (isset($wanted[$row->id])) {
                    $byId[$row->id] = $added;
                }

                continue;
            }

            // ย้อนรายการเงินเข้าของแอดมิน → หักจากที่มาที่เคยเติมไว้ก่อน
            $first = $byOriginal ? ($byId[$refId] ?? null) : WalletIncomeSource::transferSources($ref, $meta);
            if ($first === null && ($linked = WalletIncomeSource::forDebit($ref, $meta)) !== null) {
                $first = [$linked => $amount];
            }

            $taken = $this->debit($buckets, $amount, $first);

            if (($key = WalletIncomeSource::paymentKey($ref, $refId, $meta)) !== null) {
                $paid[$key] = $this->add($paid[$key] ?? [], $taken);
            }
            if (in_array($ref, WalletIncomeSource::RIDER_DEPOSIT_DEBITS, true)) {
                $deposits[] = $taken;
            }
            if (isset($wanted[$row->id])) {
                $byId[$row->id] = $taken;
            }
        }

        return $this->reconcile($buckets, $balance);
    }

    /**
     * เงินเข้า 1 รายการ → แยกตามที่มา (เงินคืนกลับไปที่มาเดิมของเงินที่จ่ายออกไป ส่วนเกินนับเป็นเงินของตัวเอง)
     *
     * @return array<string, int>
     */
    private function credit(string $type, ?string $ref, ?int $refId, ?array $meta, int $amount, bool $byOriginal, array &$paid, array &$byId, array &$deposits): array
    {
        if ($ref === WalletIncomeSource::RIDER_DEPOSIT_REFUND) {
            $restored = $this->restoreRiderDeposit($deposits, $amount, $meta);
            // คืนเงินประกันทีเดียวจบ (ส่วนที่ไม่คืนถูกยึด) → เริ่มสะสมรอบใหม่
            $deposits = [];

            return $restored;
        }

        // ย้ายจากกระเป๋าอีกใบของตัวเอง → ที่มาเดิมตามมาด้วย (ย้ายไปมาแล้วอัตราภาษีต้องไม่เปลี่ยน)
        if (($moved = WalletIncomeSource::transferSources($ref, $meta)) !== null) {
            return $this->split($amount, $moved);
        }

        if ($byOriginal && isset($byId[$refId])) {
            return $this->restore($byId[$refId], $amount);
        }

        foreach (WalletIncomeSource::refundKeys($type, $ref, $refId, $meta) as $key) {
            if (isset($paid[$key])) {
                return $this->restore($paid[$key], $amount);
            }
        }

        return [WalletIncomeSource::forCredit($type, $ref, $meta) => $amount];
    }

    /**
     * คืนเงินประกันไรเดอร์เข้ากระเป๋า → กลับที่มาเดิมเฉพาะส่วนที่รอบนี้หักจากกระเป๋าจริง (metadata.wallet_paid_amount)
     * ส่วนที่วางเป็นเงินสด/โอน = เงินของไรเดอร์เอง
     *
     * รอบก่อนอาจคืนนอกระบบ (เงินสด/โอน) ซึ่งไม่มีรายการในกระเป๋าให้รู้ว่าจบรอบ → ไล่จากครั้งที่หักล่าสุดย้อนไป
     * ให้พอยอดของรอบนี้ เงินรอบเก่าจึงไม่ปนเข้ามา · รายการเก่าที่ไม่ได้จดยอดไว้ → ใช้ทุกครั้งที่หักหลังคืนเข้ากระเป๋าครั้งก่อน
     *
     * @param  array<int, array<string, int>>  $deposits
     * @return array<string, int>
     */
    private function restoreRiderDeposit(array $deposits, int $amount, ?array $meta): array
    {
        $noted = $meta['wallet_paid_amount'] ?? null;
        $fromWallet = is_numeric($noted) ? min($amount, max(0, $this->satang((float) $noted))) : null;

        $round = [];
        foreach (array_reverse($deposits) as $taken) {
            if ($fromWallet !== null && array_sum($round) >= $fromWallet) {
                break;
            }
            $round = $this->add($round, $taken);
        }

        $restored = $this->restore($round, $fromWallet ?? $amount);
        $cash = $amount - ($fromWallet ?? $amount);

        return $cash > 0 ? $this->add($restored, [WalletIncomeSource::OWN => $cash]) : $restored;
    }

    /**
     * คืนเงินกลับที่มาเดิมจากยอดที่จ่ายไป (คืนบางส่วน = ตามสัดส่วนที่เหลือ) — ตัดยอดที่คืนแล้วออกจาก $allocation
     *
     * @param  array<string, int>  $allocation
     * @return array<string, int>
     */
    private function restore(array &$allocation, int $amount): array
    {
        $left = array_sum($allocation);
        $back = $left > 0 ? $this->split(min($amount, $left), $allocation) : [];
        foreach ($back as $source => $satang) {
            $allocation[$source] -= $satang;
        }

        // คืนมากกว่าที่เคยจ่ายจากกระเป๋า (เช่น จ่ายส่วนหนึ่งด้วยพร้อมเพย์) → เงินของลูกค้าเอง
        return $amount > $left ? $this->add($back, [WalletIncomeSource::OWN => $amount - $left]) : $back;
    }

    /**
     * หักเงินออกจากถัง: ที่มาที่ผูกไว้ก่อน แล้วที่เหลือหักทุกถังตามสัดส่วน (ไม่มีถังไหนติดลบ)
     *
     * @param  array<string, int>  $buckets
     * @param  array<string, int>|null  $first  หักจากที่มาเหล่านี้ก่อน (ที่มา → ไม่เกินเท่าไร)
     * @return array<string, int> ยอดที่หักจากแต่ละที่มา (ผลรวม = $amount เสมอ)
     */
    private function debit(array &$buckets, int $amount, ?array $first): array
    {
        $taken = [];
        $left = $amount;

        foreach ($first ?? [] as $source => $limit) {
            $take = min($left, $limit, $buckets[$source]);
            if ($take > 0) {
                $buckets[$source] -= $take;
                $taken[$source] = $take;
                $left -= $take;
            }
        }

        $rest = min($left, array_sum($buckets));
        if ($rest > 0) {
            $parts = $this->split($rest, $buckets);
            foreach ($parts as $source => $satang) {
                $buckets[$source] -= $satang;
            }
            $taken = $this->add($taken, $parts);
            $left -= $rest;
        }

        // รายการในอดีตหักเกินยอดที่ไล่ได้ (ข้อมูลเก่าไม่ครบ) → ถ้าได้เงินคืนภายหลังให้นับเป็น general
        return $left > 0 ? $this->add($taken, [WalletIncomeSource::GENERAL => $left]) : $taken;
    }

    /**
     * ปรับผลรวมให้เท่ายอดคงเหลือจริง: ขาด → เติม general · เกิน → ลดทุกถังตามสัดส่วน
     *
     * @param  array<string, int>  $buckets
     * @return array<string, int>
     */
    private function reconcile(array $buckets, int $balance): array
    {
        $total = array_sum($buckets);
        if ($total < $balance) {
            $buckets[WalletIncomeSource::GENERAL] += $balance - $total;
        } elseif ($total > $balance) {
            $buckets = $this->split($balance, $buckets) + array_fill_keys(WalletIncomeSource::ALL, 0);
        }

        return $buckets;
    }

    /**
     * แบ่งจำนวนเต็มตามน้ำหนัก (largest remainder) — ผลรวมเท่า $amount เสมอ
     * คืนเฉพาะที่มาที่ได้ส่วนแบ่ง · น้ำหนักเป็นศูนย์ทั้งหมด (กระเป๋าว่าง) → general ทั้งก้อน
     *
     * @param  array<string, int>  $weights
     * @return array<string, int>
     */
    private function split(int $amount, array $weights): array
    {
        // เรียงตามลำดับคงที่ก่อน เพื่อให้เศษสตางค์ลงที่เดิมทุกครั้ง
        $ordered = [];
        foreach (WalletIncomeSource::ALL as $source) {
            $ordered[$source] = max(0, $weights[$source] ?? 0);
        }
        $total = array_sum($ordered);
        if ($total <= 0) {
            return [WalletIncomeSource::GENERAL => $amount];
        }

        $floors = $remainders = [];
        foreach ($ordered as $source => $weight) {
            [$floors[$source], $remainders[$source]] = $this->mulDiv($amount, $weight, $total);
        }

        return array_filter($this->spreadRemainder($floors, $remainders, $amount - array_sum($floors)));
    }

    /**
     * แจกหน่วยที่เหลือให้ตัวที่เศษมากสุดก่อน (เศษเท่ากัน = ตามลำดับเดิม)
     *
     * @param  array<string, int>  $floors
     * @param  array<string, int>  $remainders
     * @return array<string, int>
     */
    private function spreadRemainder(array $floors, array $remainders, int $left): array
    {
        if ($left > 0) {
            arsort($remainders); // PHP 8: เรียงแบบ stable เศษเท่ากันคงลำดับเดิม
            foreach (array_slice(array_keys($remainders), 0, $left) as $source) {
                $floors[$source]++;
            }
        }

        return $floors;
    }

    /**
     * a × b ÷ c แบบจำนวนเต็ม → [ผลหาร, เศษ] (กันล้น int64 เมื่อยอดใหญ่มาก)
     *
     * @return array{0: int, 1: int}
     */
    private function mulDiv(int $a, int $b, int $c): array
    {
        if ($b === 0 || $a <= intdiv(PHP_INT_MAX, $b)) {
            return [intdiv($a * $b, $c), ($a * $b) % $c];
        }

        $product = bcmul((string) $a, (string) $b, 0);

        return [(int) bcdiv($product, (string) $c, 0), (int) bcmod($product, (string) $c, 0)];
    }

    /**
     * @param  array<string, int>  $into
     * @param  array<string, int>  $more
     * @return array<string, int>
     */
    private function add(array $into, array $more): array
    {
        foreach ($more as $source => $satang) {
            $into[$source] = ($into[$source] ?? 0) + $satang;
        }

        return $into;
    }

    /**
     * ผลรวมเข้า−ออกของทุกรายการที่สำเร็จ (สตางค์)
     */
    private function netOfRows(Wallet $wallet): int
    {
        $in = implode(',', array_fill(0, count(WalletTransaction::INCOMING_TYPES), '?'));
        $out = implode(',', array_fill(0, count(WalletTransaction::OUTGOING_TYPES), '?'));

        $net = $this->baseQuery($wallet)->selectRaw(
            "SUM(CASE WHEN type IN ({$in}) THEN amount WHEN type IN ({$out}) THEN -amount WHEN balance_after > balance_before THEN amount ELSE -amount END) as net",
            array_merge(WalletTransaction::INCOMING_TYPES, WalletTransaction::OUTGOING_TYPES)
        )->value('net');

        return $this->satang((float) $net);
    }

    /**
     * รายการที่กระทบยอดเงินจริง (รวมแถวที่ถูกซ่อนด้วย soft delete — เงินเคยขยับไปแล้ว)
     */
    private function baseQuery(Wallet $wallet): \Illuminate\Database\Query\Builder
    {
        return DB::table('wallet_transactions')->where('wallet_id', $wallet->id)->where('status', 'completed');
    }

    /**
     * กติกาเดียวกับ WalletTransaction::isIncoming()
     */
    private function isIncoming(string $type, bool $wentUp): bool
    {
        if (in_array($type, WalletTransaction::INCOMING_TYPES, true)) {
            return true;
        }

        return ! in_array($type, WalletTransaction::OUTGOING_TYPES, true) && $wentUp;
    }

    private function satang(float $baht): int
    {
        return (int) round($baht * 100);
    }

    private function rateUnits(float $rate): int
    {
        return (int) round($rate * self::RATE_UNITS);
    }

    private function clamp(float $value, float $max): float
    {
        return min($max, max(0.0, $value));
    }

    private function pct(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2), '0'), '.');
    }
}
