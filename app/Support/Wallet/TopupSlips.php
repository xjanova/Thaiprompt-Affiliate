<?php

namespace App\Support\Wallet;

/**
 * 🧾 สลิปทุกใบของบิลเติมเงินหนึ่งใบ (2026-12-26)
 *
 * ลูกค้าโอนผิดยอดแล้วโอนใหม่ หรือแนบผิดใบ → แนบสลิปเพิ่มในบิลเดิมได้
 *
 * รูปแบบใน payment_transactions.metadata
 *   - ใบล่าสุดอยู่ที่เดิม: slip_path / slip_disk / slip_sha256 / slip_original_name / slip_attached_at / slip_check
 *     (แอป SMS Checker, น้อง Eve และบิลเก่าที่มีใบเดียวจึงใช้งานได้เหมือนเดิม)
 *   - ใบก่อนหน้าอยู่ใน slip_history เรียงเก่า → ใหม่
 *
 * คลาสนี้อ่าน/จัดรูป array อย่างเดียว ไม่แตะฐานข้อมูล — ผู้เรียกต้องล็อกแถวบิลเองก่อนบันทึก
 */
final class TopupSlips
{
    /** จำนวนสลิปสูงสุดต่อบิล (กันไฟล์ท่วมและโควตา SlipOK หมด) */
    public const MAX = 5;

    private const HISTORY = 'slip_history';

    /**
     * สลิปทั้งหมดของบิล เรียงเก่า → ใหม่ (no เริ่มที่ 1)
     *
     * @return list<array{no:int, path:string, disk:string, sha256:?string, original_name:?string, attached_at:?string, check:array, latest:bool}>
     */
    public static function all(?array $metadata): array
    {
        $rows = array_values(array_filter((array) ($metadata[self::HISTORY] ?? []), 'is_array'));
        if (! empty($metadata['slip_path']) || ! empty($metadata['slip_check'])) {
            $rows[] = self::current($metadata);
        }

        $last = count($rows) - 1;

        return array_map(fn (int $i, array $row) => [
            'no' => $i + 1,
            'path' => (string) ($row['path'] ?? ''),
            'disk' => (string) ($row['disk'] ?? 'local'),
            'sha256' => $row['sha256'] ?? null,
            'original_name' => $row['original_name'] ?? null,
            'attached_at' => $row['attached_at'] ?? null,
            'check' => (array) ($row['check'] ?? []),
            'latest' => $i === $last,
        ], array_keys($rows), $rows);
    }

    /** สลิปใบที่ no (null = ใบล่าสุด) */
    public static function find(?array $metadata, ?int $no = null): ?array
    {
        $slips = self::all($metadata);

        return $no === null ? ($slips === [] ? null : $slips[count($slips) - 1]) : ($slips[$no - 1] ?? null);
    }

    /**
     * เพิ่มสลิปใบใหม่เป็นใบล่าสุด — ใบเดิมพร้อมผลตรวจย้ายไป slip_history
     *
     * @param  array{path:string, sha256:string, original_name:string}  $slip
     */
    public static function push(?array $metadata, array $slip): array
    {
        $metadata ??= [];
        if (! empty($metadata['slip_path'])) {
            $metadata[self::HISTORY] = array_values((array) ($metadata[self::HISTORY] ?? []));
            $metadata[self::HISTORY][] = self::current($metadata);
        }
        unset($metadata['slip_check']); // ผลตรวจเป็นของใบเดิม ใบใหม่ยังไม่ได้ตรวจ

        return array_merge($metadata, [
            'slip_path' => $slip['path'],
            'slip_disk' => 'local',
            'slip_sha256' => $slip['sha256'],
            'slip_original_name' => $slip['original_name'],
            'slip_attached_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * บันทึกผลตรวจลงสลิปใบที่ตรวจจริง — ลูกค้าอาจแนบใบใหม่ระหว่างที่รอผลของใบเดิม
     */
    public static function withCheck(array $metadata, string $path, array $check): array
    {
        if ((string) ($metadata['slip_path'] ?? '') !== $path) {
            foreach ((array) ($metadata[self::HISTORY] ?? []) as $i => $row) {
                if (is_array($row) && (string) ($row['path'] ?? '') === $path) {
                    $metadata[self::HISTORY][$i]['check'] = $check;

                    return $metadata;
                }
            }
        }
        $metadata['slip_check'] = $check;

        return $metadata;
    }

    /**
     * สลิปที่อาจเป็นเงินเข้าบริษัทจริง หนึ่งการโอนนับครั้งเดียว
     * ตัดออก: ใช้กับรายการอื่นไปแล้ว / SlipOK ยืนยันว่าโอนเข้าบัญชีอื่น (1014) / เลขอ้างอิงซ้ำกับใบก่อนหน้า
     *
     * @return list<array>
     */
    public static function possibleTransfers(?array $metadata): array
    {
        $seen = [];

        return array_values(array_filter(self::all($metadata), function (array $slip) use (&$seen) {
            if (($slip['check']['decision'] ?? null) === 'duplicate' || ($slip['check']['code'] ?? null) === 'slipok_1014') {
                return false;
            }
            $ref = self::ref($slip);
            if ($ref !== '' && isset($seen[$ref])) {
                return false;
            }
            $seen[$ref] = true;

            return true;
        }));
    }

    /**
     * ยอดสูงสุดที่แอดมินเติมให้บิลนี้ได้ = ยอดที่แจ้ง หรือยอดรวมตามสลิป แล้วแต่ยอดไหนมากกว่า
     * สลิปที่ระบบอ่านยอดไม่ได้นับเท่ายอดที่แจ้ง (บิลสลิปใบเดียวได้เพดานเท่าเดิม)
     */
    public static function creditCap(?array $metadata, float $requested): float
    {
        $sum = 0.0;
        foreach (self::possibleTransfers($metadata) as $slip) {
            $sum += self::amount($slip) ?? $requested;
        }

        return round(max($requested, (float) data_get($metadata, 'slip_check.slip_amount', 0), $sum), 2);
    }

    /**
     * สลิปที่ยังไม่มีใครจัดการหลังบิลเติมเงินไปแล้ว (อาจเป็นเงินอีกก้อนของลูกค้า) — null = ไม่มี
     *
     * ใบที่ถือว่าจ่ายบิลนี้: ใบที่ SlipOK ผ่าน → ใบที่ยอดตรงกับ SMS ธนาคาร → ใบล่าสุด (แอดมินดูในแอปแล้วกดอนุมัติ)
     * แอดมินอนุมัติบนเว็บเห็นสลิปครบทุกใบและใส่ยอดเอง → ไม่มีของค้าง
     *
     * @param  float|null  $smsAmount  ยอดใน SMS ธนาคารที่ใช้ตัดบิล (null = ไม่ได้ตัดด้วย SMS)
     * @return array{slips:int, amount:float}|null amount = ผลรวมเฉพาะใบที่ระบบอ่านยอดได้
     */
    public static function leftover(?array $metadata, ?float $smsAmount = null): ?array
    {
        if (! empty($metadata['admin_approval'])) {
            return null;
        }
        $slips = self::all($metadata);
        $settled = self::last($slips, fn (array $slip) => ($slip['check']['decision'] ?? null) === 'approved')
            ?? ($smsAmount === null
                ? self::last($slips, fn () => true)
                : self::last($slips, fn (array $slip) => self::amount($slip) !== null && abs(self::amount($slip) - $smsAmount) < 0.005));

        // ใบอื่นที่เลขอ้างอิงเดียวกับใบที่จ่ายแล้ว = รูปคนละภาพของการโอนครั้งเดียวกัน
        $others = array_filter(self::possibleTransfers($metadata), fn (array $slip) => $settled === null
            || ($slip['no'] !== $settled['no'] && (self::ref($slip) === '' || self::ref($slip) !== self::ref($settled))));

        return $others === [] ? null : [
            'slips' => count($others),
            'amount' => round(array_sum(array_map(fn (array $slip) => self::amount($slip) ?? 0.0, $others)), 2),
        ];
    }

    /** เลขอ้างอิงธนาคารที่ SlipOK อ่านได้ ('' = อ่านไม่ได้) */
    public static function ref(array $slip): string
    {
        return trim((string) ($slip['check']['trans_ref'] ?? ''));
    }

    /** ยอดในสลิปที่ระบบอ่านได้ (null = อ่านไม่ได้) */
    public static function amount(array $slip): ?float
    {
        $amount = $slip['check']['slip_amount'] ?? null;

        return $amount === null ? null : round((float) $amount, 2);
    }

    /** ใบใหม่สุดที่เข้าเงื่อนไข */
    private static function last(array $slips, callable $matches): ?array
    {
        $hits = array_values(array_filter($slips, $matches));

        return $hits === [] ? null : $hits[count($hits) - 1];
    }

    private static function current(array $metadata): array
    {
        return array_filter([
            'path' => (string) ($metadata['slip_path'] ?? ''),
            'disk' => $metadata['slip_disk'] ?? 'local',
            'sha256' => $metadata['slip_sha256'] ?? null,
            'original_name' => $metadata['slip_original_name'] ?? null,
            'attached_at' => $metadata['slip_attached_at'] ?? null,
            'check' => $metadata['slip_check'] ?? null,
        ], fn ($v) => $v !== null);
    }
}
