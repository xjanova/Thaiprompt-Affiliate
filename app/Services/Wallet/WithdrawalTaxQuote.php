<?php

namespace App\Services\Wallet;

/**
 * ผลคิดภาษีหัก ณ ที่จ่ายของยอดถอนหนึ่งยอด (อ่านอย่างเดียว)
 *
 * lines = ยอดถอนแยกตามที่มาของเงิน: {source, label, amount, rate, tax, platform_share, reason}
 */
final class WithdrawalTaxQuote
{
    /**
     * @param  array<int, array{source: string, label: string, amount: float, rate: float, tax: float, platform_share: float, reason: string}>  $lines
     */
    public function __construct(
        public readonly float $amount,
        public readonly float $tax = 0.0,
        public readonly float $platformShare = 0.0,
        public readonly array $lines = [],
        public readonly float $effectiveRate = 0.0,
        public readonly string $note = '',
    ) {}

    /**
     * ฟิลด์ที่ส่งให้หน้าเว็บและแอป (ชื่อเดียวกันทุก endpoint)
     */
    public function toArray(): array
    {
        return [
            'tax' => $this->tax,
            'tax_platform_share' => $this->platformShare,
            'tax_breakdown' => $this->lines,
            'tax_effective_rate' => $this->effectiveRate,
            'tax_note' => $this->note,
        ];
    }
}
