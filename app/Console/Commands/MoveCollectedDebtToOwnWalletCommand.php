<?php

namespace App\Console\Commands;

use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\WalletDebt;
use App\Services\FreshMarketService;
use App\Services\SellerPayoutService;
use App\Support\TransactionGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 🧾 ย้ายเงินหักหนี้เก่าที่เข้ากองทุนคืนเงินผิดกระเป๋า (2026-12-23)
 *
 * ก่อนวันนั้น SellerPayoutService ลงเงินหักหนี้ทุกก้อนเข้ากองทุนคืนเงิน รวม VAT ขายหน้าร้านและค่า GP ตลาดไทยพร้อม
 * → กระเป๋า VAT ขาด กองทุนคืนเงินเกิน · คำสั่งนี้ย้ายเฉพาะก้อนที่มีหลักฐานในประวัติหักหนี้ (wallet_debts.metadata.deduction_history)
 *
 * - ค่าเริ่มต้น = แสดงรายการอย่างเดียว ไม่แตะเงิน · ใส่ --apply จึงย้ายจริง
 * - รันซ้ำได้: แถวที่ย้ายแล้วถูกจดใน metadata.moved_to_own_wallet · แถวของโค้ดใหม่ (มี debt_by_source) ไม่ถูกแตะ
 * - VAT ของบิลที่ถูกยกเลิกแล้วไม่ย้าย (เงินก้อนนั้นต้องคืนร้าน ไม่ใช่นำส่งภาษี) — นับแยก ไม่กินโควต้า --limit
 *   จ่ายคืนร้านด้วย platform:refund-voided-pos-vat · คืนแล้วไม่แสดงอีก
 */
class MoveCollectedDebtToOwnWalletCommand extends Command
{
    protected $signature = 'platform:move-collected-debt
        {--apply : ย้ายเงินจริง (ไม่ใส่ = แสดงรายการอย่างเดียว)}
        {--limit=500 : จำนวนแถวสูงสุดต่อรอบ}';

    protected $description = 'ย้าย VAT หน้าร้าน/GP ตลาดไทยพร้อมที่หักจากรายได้ร้านแล้วเข้ากองทุนคืนเงินผิดกระเป๋า (ค่าเริ่มต้นแสดงอย่างเดียว)';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $limit = max(1, (int) $this->option('limit'));
        $refundPool = PlatformWallet::where('slug', 'refund_pool')->first();

        if (! $refundPool) {
            $this->info('ยังไม่มีกองทุนคืนเงิน — ไม่มีอะไรต้องย้าย');

            return self::SUCCESS;
        }

        $sum = ['vat' => 0, 'fee' => 0, 'voided' => 0];
        $rows = 0;
        $voidedRows = 0;
        $failed = 0;

        $candidates = PlatformTransaction::query()
            ->where('platform_wallet_id', $refundPool->id)
            ->where('type', PlatformTransaction::TYPE_INCOME)
            ->where('sub_type', SellerPayoutService::DEBT_COLLECTED_SUB_TYPE)
            ->where('source_type', SellerPayoutService::WALLET_REFERENCE_TYPE);

        foreach ($candidates->lazyById(200) as $tx) {
            if ($rows >= $limit) {
                break;
            }

            $split = $this->splitOf($tx);
            if ($split === null) {
                continue;
            }

            $this->line(sprintf(
                '#%d รายได้ร้าน #%d · เข้ากองทุนคืนเงิน %.2f → VAT %.2f · ค่าธรรมเนียม %.2f%s',
                $tx->id,
                $tx->source_id,
                (float) $tx->amount,
                $split['vat'],
                $split['fee'],
                $split['voided'] > 0 ? sprintf(' · บิลยกเลิกแล้ว %.2f (ต้องคืนร้าน ไม่ย้าย)', $split['voided']) : ''
            ));

            if ($split['voided'] > 0) {
                $voidedRows++;
                $sum['voided'] += (int) round($split['voided'] * 100);
            }
            // มีแต่ยอดของบิลที่ยกเลิก = ไม่มีอะไรให้ย้าย ห้ามนับรวม (ไม่งั้นแถวพวกนี้ขึ้นก่อนทุกรอบและกันแถวจริง)
            if ($split['vat'] + $split['fee'] <= 0) {
                continue;
            }

            $rows++;
            if ($apply && ! $this->move((int) $tx->id)) {
                $failed++;

                continue;
            }

            $sum['vat'] += (int) round($split['vat'] * 100);
            $sum['fee'] += (int) round($split['fee'] * 100);
        }

        $this->info(sprintf(
            '%s %d แถว · VAT %.2f บาท · ค่าธรรมเนียม %.2f บาท',
            $apply ? 'ย้ายแล้ว' : 'จะย้าย',
            $rows - $failed,
            $sum['vat'] / 100,
            $sum['fee'] / 100
        ));
        if ($voidedRows > 0) {
            $this->warn(sprintf(
                'ต้องคืนร้าน %d แถว · %.2f บาท (VAT ของบิลที่ยกเลิก ไม่ย้าย) — จ่ายคืนด้วย platform:refund-voided-pos-vat',
                $voidedRows,
                $sum['voided'] / 100
            ));
        }
        if ($failed > 0) {
            $this->error("ย้ายไม่ได้ {$failed} แถว (ยอดในกองทุนคืนเงินไม่พอ หรือแถวถูกล็อก) — ตรวจแล้วรันใหม่ได้");
        }
        if (! $apply && $rows > 0) {
            $this->warn('ยังไม่ได้ย้ายเงิน — ตรวจรายการแล้วรันอีกครั้งพร้อม --apply');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * ยอดของแถวนี้ที่ควรอยู่กระเป๋าอื่น (null = ไม่ต้องทำอะไร)
     *
     * voided = VAT ของบิลที่ยกเลิกซึ่งยังไม่ได้คืนร้าน · debt_ids = หนี้ที่ยอดถูกนับเป็นยอดย้าย
     *
     * @return array{vat: float, fee: float, voided: float, debt_ids: array<int, int>}|null
     */
    private function splitOf(PlatformTransaction $tx): ?array
    {
        $meta = (array) ($tx->metadata ?? []);
        if (array_key_exists('debt_by_source', $meta) || array_key_exists('moved_to_own_wallet', $meta)) {
            return null;
        }

        $sellerId = (int) ($tx->related_user_id ?: ($meta['seller_id'] ?? 0));
        if ($sellerId <= 0) {
            return null;
        }

        $bySource = [];
        $debtIds = [];
        $voided = 0.0;
        $debts = WalletDebt::withTrashed()
            ->where('user_id', $sellerId)
            ->whereIn('source_type', array_keys(SellerPayoutService::DEBT_SOURCE_WALLETS))
            ->where('deducted_amount', '>', 0)
            ->get();

        foreach ($debts as $debt) {
            foreach ((array) ($debt->metadata['deduction_history'] ?? []) as $entry) {
                if ((int) ($entry['from_earning_id'] ?? 0) !== (int) $tx->source_id) {
                    continue;
                }
                $amount = round((float) ($entry['amount'] ?? 0), 2);
                if (isset($debt->metadata['reversed_at'])) {
                    $voided = round($voided + (isset($debt->metadata['refunded_to_seller']) ? 0 : $amount), 2);
                } else {
                    $bySource[$debt->source_type] = round(($bySource[$debt->source_type] ?? 0) + $amount, 2);
                    $debtIds[] = (int) $debt->id;
                }
            }
        }

        if ($bySource === [] && $voided <= 0) {
            return null;
        }

        $split = SellerPayoutService::platformWalletSplit((float) $tx->amount, $bySource);

        return ['vat' => $split['vat'], 'fee' => $split['fee'], 'voided' => $voided, 'debt_ids' => array_values(array_unique($debtIds))];
    }

    /**
     * ย้ายเงินของแถวเดียว — ล็อกแถวเดิมก่อน แล้วคิดยอดใหม่ภายใต้ล็อก (สองเครื่องรันพร้อมกันก็ย้ายครั้งเดียว)
     */
    private function move(int $txId): bool
    {
        try {
            return DB::transaction(function () use ($txId) {
                $tx = PlatformTransaction::whereKey($txId)->lockForUpdate()->first();
                $split = $tx ? $this->splitOf($tx) : null;
                if ($split === null || $split['vat'] + $split['fee'] <= 0) {
                    return true; // เครื่องอื่นย้ายไปแล้ว หรือบิลเพิ่งถูกยกเลิก (ยอดต้องคืนร้าน)
                }

                $meta = ['original_transaction_id' => $tx->id, 'reason' => 'move_collected_debt'];
                foreach ([
                    'vat' => ['vat_collection', 'VAT ขายหน้าร้านที่เคยลงกองทุนคืนเงิน'],
                    'fee' => [FreshMarketService::PLATFORM_GP_DEBT, 'ค่า GP / ค่าไรเดอร์ตลาดไทยพร้อมที่เคยลงกองทุนคืนเงิน'],
                ] as $wallet => [$subType, $label]) {
                    if ($split[$wallet] <= 0) {
                        continue;
                    }
                    $target = $wallet === 'vat' ? PlatformWallet::getVatWallet() : PlatformWallet::getFeeWallet();
                    PlatformWallet::getRefundPoolWallet()
                        ->deductFunds($split[$wallet], 'debt_moved_to_own_wallet', $tx->source_type, (int) $tx->source_id, $meta + ['to' => $wallet])
                        ->update(['related_user_id' => $tx->related_user_id, 'description' => "ย้ายออก: {$label}"]);
                    $target
                        ->addFunds($split[$wallet], $subType, $tx->source_type, (int) $tx->source_id, $meta + ['from' => 'refund_pool'])
                        ->update(['related_user_id' => $tx->related_user_id, 'description' => "ย้ายเข้า: {$label}"]);
                }

                $tx->update(['metadata' => array_merge((array) $tx->metadata, [
                    // debt_ids: บิลที่ยกเลิกหลังย้าย ต้องคืนร้านจากกระเป๋า VAT ไม่ใช่กองทุนคืนเงิน (PosPlatformVatService::voidedVatWallets)
                    'moved_to_own_wallet' => ['vat' => $split['vat'], 'fee' => $split['fee'], 'debt_ids' => $split['debt_ids'], 'at' => now()->toIso8601String()],
                ])]);

                return true;
            }, TransactionGuard::ATTEMPTS);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
