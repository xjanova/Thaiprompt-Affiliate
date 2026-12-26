<?php

namespace App\Console\Commands;

use App\Models\PlatformWallet;
use App\Models\WalletDebt;
use App\Services\Pos\PosPlatformVatService;
use Illuminate\Console\Command;

/**
 * 🧾 คืน VAT ขายหน้าร้านที่หักไปแล้วของบิลที่ถูกยกเลิก เข้ากระเป๋าร้าน (2026-12-23)
 *
 * ปกติระบบคืนให้ทันทีตอนยกเลิกบิล (PosPlatformVatService::reverse) คำสั่งนี้ไล่จ่ายเฉพาะก้อนที่ยังค้าง
 * (บิลที่ยกเลิกก่อนมีระบบคืนอัตโนมัติ หรือกระเป๋าแพลตฟอร์มเงินไม่พอตอนนั้น)
 *
 * - ค่าเริ่มต้น = แสดงรายการอย่างเดียว ไม่แตะเงิน · ใส่ --apply จึงจ่ายจริง
 * - รันซ้ำได้: หนี้ 1 ก้อนจ่ายครั้งเดียว · ก้อนที่จ่ายไม่ได้ไม่กินโควต้า --limit
 */
class RefundVoidedPosVatCommand extends Command
{
    protected $signature = 'platform:refund-voided-pos-vat
        {--apply : คืนเงินจริง (ไม่ใส่ = แสดงรายการอย่างเดียว)}
        {--limit=500 : จำนวนก้อนสูงสุดต่อรอบ}';

    protected $description = 'คืน VAT ขายหน้าร้านของบิลที่ยกเลิกซึ่งยังค้างคืนร้าน (ค่าเริ่มต้นแสดงอย่างเดียว)';

    private const WALLET_NAMES = ['vat' => 'กระเป๋า VAT', 'refund_pool' => 'กองทุนคืนเงิน'];

    public function handle(PosPlatformVatService $vat): int
    {
        $apply = (bool) $this->option('apply');
        $limit = max(1, (int) $this->option('limit'));
        $count = 0;
        $blocked = 0;
        $satang = 0;
        // ยอดที่ยังใช้ได้ของแต่ละกระเป๋า — รอบแสดงผลหักลบไปเรื่อย ๆ ให้ตรงกับที่จะเกิดตอนจ่ายจริง
        $left = PlatformWallet::whereIn('slug', array_keys(self::WALLET_NAMES))->pluck('balance', 'slug')->map(fn ($b) => (float) $b)->all();

        $debts = WalletDebt::where('source_type', PosPlatformVatService::DEBT_SOURCE)->whereNotNull('metadata->refund_due_to_seller');

        foreach ($debts->lazyById(200) as $debt) {
            if ($count >= $limit) {
                break;
            }

            $due = round((float) $debt->metadata['refund_due_to_seller'], 2);
            if ($due <= 0) {
                continue;
            }

            $sources = $vat->voidedVatWallets($debt);
            $short = collect($sources ?? [])->filter(fn (float $amount, string $slug) => round($left[$slug] ?? 0, 2) < $amount)->keys();
            $status = match (true) {
                $sources === null => 'unknown_wallet',
                $short->isNotEmpty() => 'short',
                $apply => $vat->payBackVoidedVat((int) $debt->id)['status'],
                default => 'ready',
            };

            $this->line(sprintf(
                'หนี้ #%d · ร้าน (ผู้ใช้ #%d) · ใบเสร็จ %s · คืน %.2f บาท%s%s',
                $debt->id,
                $debt->user_id,
                $debt->metadata['receipt_number'] ?? '#'.$debt->source_id,
                $due,
                $sources ? ' จาก'.collect($sources)->map(fn (float $amount, string $slug) => self::WALLET_NAMES[$slug].' '.number_format($amount, 2))->implode(' + ') : '',
                match ($status) {
                    'unknown_wallet' => ' — ข้าม: ไม่พบว่าเงินก้อนนี้อยู่กระเป๋าไหน ให้แอดมินตรวจ',
                    'short' => ' — ข้าม: ยอดใน'.(self::WALLET_NAMES[$short->first()] ?? 'กระเป๋าแพลตฟอร์ม').'ไม่พอ',
                    'failed' => ' — คืนไม่สำเร็จ ลองรันใหม่ (รายละเอียดอยู่ใน log)',
                    'nothing' => ' — คืนไปแล้ว',
                    default => '',
                }
            ));

            if ($status === 'nothing') {
                continue;
            }
            if (! in_array($status, ['paid', 'ready'], true)) {
                $blocked++;

                continue;
            }

            $count++;
            $satang += (int) round($due * 100);
            foreach ($sources as $slug => $amount) {
                $left[$slug] -= $amount;
            }
        }

        $this->info(sprintf('%s %d ก้อน · %.2f บาท', $apply ? 'คืนร้านแล้ว' : 'จะคืน', $count, $satang / 100));
        if ($blocked > 0) {
            $this->error("ยังคืนไม่ได้ {$blocked} ก้อน — ดูเหตุผลท้ายแต่ละบรรทัด");
        }
        if (! $apply && $count > 0) {
            $this->warn('ยังไม่ได้คืนเงิน — ตรวจรายการแล้วรันอีกครั้งพร้อม --apply');
        }

        return $blocked > 0 ? self::FAILURE : self::SUCCESS;
    }
}
