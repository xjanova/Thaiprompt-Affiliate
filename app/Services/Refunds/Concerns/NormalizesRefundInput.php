<?php

namespace App\Services\Refunds\Concerns;

use App\Exceptions\RefundException;
use App\Models\OrderRefund;
use Illuminate\Support\Str;

/**
 * ตรวจ/จัดรูปข้อมูลคำขอคืนเงิน (ใช้ร่วมกันทั้งตลาดไทยพร้อมและร้านค้า)
 */
trait NormalizesRefundInput
{
    /** จำนวนบรรทัดสูงสุดต่อคำขอ */
    protected int $maxRefundLines = 50;

    /**
     * รายการที่ขอคืน → [item_id => จำนวน] (รวมบรรทัดซ้ำ)
     *
     * @param  mixed  $lines  [{item_id, quantity}, ...]
     * @return array<int, int>
     *
     * @throws RefundException INVALID_LINES
     */
    protected function normalizeLines(mixed $lines): array
    {
        if ($lines === null || $lines === '' || $lines === []) {
            return [];
        }

        if (! is_array($lines) || count($lines) > $this->maxRefundLines) {
            throw RefundException::make('INVALID_LINES', 'รายการที่ขอคืนไม่ถูกต้อง', 422);
        }

        $out = [];
        foreach ($lines as $line) {
            if (! is_array($line)) {
                throw RefundException::make('INVALID_LINES', 'รายการที่ขอคืนไม่ถูกต้อง', 422);
            }

            $itemId = filter_var($line['item_id'] ?? null, FILTER_VALIDATE_INT);
            $qty = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT);

            if ($itemId === false || $itemId < 1 || $qty === false || $qty < 1 || $qty > 9999) {
                throw RefundException::make('INVALID_LINES', 'ระบุรายการสินค้าและจำนวนที่ขอคืนให้ถูกต้อง (จำนวนต้องเป็นจำนวนเต็มตั้งแต่ 1)', 422);
            }

            $out[(int) $itemId] = ($out[(int) $itemId] ?? 0) + (int) $qty;
        }

        ksort($out);

        return $out;
    }

    /**
     * ยอดเงินจากคำขอ (ไม่ติดลบ ปัดสตางค์) — ไม่ใช่ตัวเลข = 422
     */
    protected function normalizeMoney(mixed $value, string $label): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 10_000_000) {
            throw RefundException::make('INVALID_AMOUNT', "{$label}ไม่ถูกต้อง", 422);
        }

        return round((float) $value, 2);
    }

    /**
     * ใครออกเงินชดเชย (เจ้าของตัดสิน 2026-12-26): ร้านกด = ร้าน · แอดมิน/ระบบกด = แพลตฟอร์ม
     * RefundRequestService ส่ง extra_payer = seller เมื่อแอดมินอนุมัติเงินชดเชยที่ "ร้านยื่นเอง" (controller ไม่รับค่านี้จากผู้ใช้)
     */
    protected function extraPayer(array $input, string $role): string
    {
        return $role === 'seller' || ($input['extra_payer'] ?? null) === OrderRefund::PAYER_SELLER
            ? OrderRefund::PAYER_SELLER
            : OrderRefund::PAYER_PLATFORM;
    }

    protected function normalizeReason(mixed $reason, string $fallback = 'คืนเงินบางรายการ'): string
    {
        $reason = is_scalar($reason) ? trim((string) $reason) : '';

        return $reason !== '' ? mb_substr($reason, 0, 500) : $fallback;
    }

    /**
     * idempotency key — ไม่ส่งมา = สร้างให้ (คำขอนั้นจึงไม่กันซ้ำ) · ตัวอักษรนอกชุดที่อนุญาต = 422
     */
    protected function normalizeIdempotencyKey(mixed $key): string
    {
        if ($key === null || $key === '') {
            return 'auto-'.Str::uuid()->toString();
        }

        $key = is_scalar($key) ? trim((string) $key) : '';

        if ($key === '' || mb_strlen($key) > 100 || ! preg_match('/^[A-Za-z0-9_\-:.]+$/', $key)) {
            throw RefundException::make('INVALID_IDEMPOTENCY_KEY', 'รหัสกันทำรายการซ้ำ (idempotency key) ไม่ถูกต้อง', 422);
        }

        return $key;
    }
}
