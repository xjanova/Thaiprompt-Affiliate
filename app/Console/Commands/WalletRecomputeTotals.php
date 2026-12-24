<?php

namespace App\Console\Commands;

use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🧮 คำนวณ "รายรับทั้งหมด / รายจ่ายทั้งหมด" ของกระเป๋าใหม่จากรายการที่สำเร็จ
 *
 * เหตุผล (2026-12-23): การจ่ายออเดอร์ด้วยกระเป๋าเดิมหักแต่ยอดคงเหลือ ไม่นับรายจ่ายสะสม
 * และเงินคืนถูกนับเป็นรายรับ → ยอดสะสมเก่าของบางกระเป๋าจึงไม่ตรง (ยอดคงเหลือและรายการถูกต้องอยู่แล้ว)
 *
 * - ค่าเริ่มต้น = แสดงผลอย่างเดียว ไม่เขียนอะไร · ใส่ --apply จึงบันทึก
 * - แก้เฉพาะ total_income / total_expense ไม่แตะยอดคงเหลือและรายการ
 * - กระเป๋าที่คำนวณจากรายการไม่ได้ครบถูกข้ามเสมอ (WalletService::lifetimeTotals)
 */
class WalletRecomputeTotals extends Command
{
    protected $signature = 'wallet:recompute-totals
                            {--user= : เฉพาะผู้ใช้คนเดียว (user id)}
                            {--apply : บันทึกจริง (ไม่ใส่ = แสดงผลอย่างเดียว)}
                            {--limit=50 : จำนวนแถวที่แสดงในตาราง}';

    protected $description = 'คำนวณรายรับ/รายจ่ายสะสมของกระเป๋าเงินใหม่จากรายการจริง (แสดงผลอย่างเดียว ใส่ --apply เพื่อบันทึก)';

    /** เหตุผลที่ข้าม */
    private const SKIP_LABELS = [
        'merged' => 'รวมมาจากบัญชีจันทรา',
        'incomplete' => 'ผลรวมรายการไม่ตรงยอดคงเหลือ',
    ];

    public function handle(WalletService $wallets): int
    {
        $apply = (bool) $this->option('apply');
        $limit = max(0, (int) $this->option('limit'));
        $user = $this->option('user');

        if ($user !== null && ! ctype_digit((string) $user)) {
            $this->error('--user ต้องเป็นเลข user id');

            return self::FAILURE;
        }

        $rows = [];
        $count = ['checked' => 0, 'changed' => 0, 'skipped' => 0];

        Wallet::query()
            ->when($user !== null, fn ($q) => $q->where('user_id', (int) $user))
            ->select('id')
            ->chunkById(200, function ($chunk) use ($wallets, $apply, $limit, &$rows, &$count) {
                foreach ($chunk as $row) {
                    $result = $this->recompute($wallets, (int) $row->id, $apply);
                    if (! $result) {
                        continue;
                    }

                    $count['checked']++;
                    if ($result['status'] === 'ตรงแล้ว') {
                        continue;
                    }
                    $count[$result['skipped'] ? 'skipped' : 'changed']++;

                    if (count($rows) < $limit) {
                        $rows[] = [$result['wallet_id'], $result['user_id'], $result['income'], $result['expense'], $result['status']];
                    }
                }
            });

        if ($rows !== []) {
            $this->table(['กระเป๋า', 'ผู้ใช้', 'รายรับสะสม (เดิม → ใหม่)', 'รายจ่ายสะสม (เดิม → ใหม่)', 'ผล'], $rows);
        }

        $this->info("ตรวจ {$count['checked']} กระเป๋า · ".($apply ? 'แก้แล้ว' : 'ต้องแก้')." {$count['changed']} · ข้าม {$count['skipped']}");
        if (! $apply && $count['changed'] > 0) {
            $this->warn('ยังไม่ได้บันทึกอะไร — ตรวจตารางแล้วรันซ้ำพร้อม --apply เพื่อบันทึก');
        }

        return self::SUCCESS;
    }

    /**
     * คำนวณ 1 กระเป๋าโดยล็อกแถวไว้ — เงินที่เข้า/ออกระหว่างคำนวณต้องไม่ถูกเขียนทับ
     *
     * @return array{wallet_id: int, user_id: int, income: string, expense: string, status: string, skipped: bool}|null
     */
    private function recompute(WalletService $wallets, int $walletId, bool $apply): ?array
    {
        return DB::transaction(function () use ($wallets, $walletId, $apply) {
            $wallet = Wallet::whereKey($walletId)->lockForUpdate()->first();
            if (! $wallet) {
                return null;
            }

            $old = ['income' => round((float) $wallet->total_income, 2), 'expense' => round((float) $wallet->total_expense, 2)];
            $new = $wallets->lifetimeTotals($wallet);
            $same = abs($old['income'] - $new['income']) < 0.01 && abs($old['expense'] - $new['expense']) < 0.01;
            $skipped = ! $same && $new['skip'] !== null;

            if (! $same && ! $skipped && $apply) {
                $wallet->update(['total_income' => $new['income'], 'total_expense' => $new['expense']]);

                // เก็บค่าเดิมไว้ใน log — ย้อนกลับได้
                Log::info('wallet:recompute-totals', [
                    'wallet_id' => $wallet->id,
                    'old' => $old,
                    'new' => ['income' => $new['income'], 'expense' => $new['expense']],
                ]);
            }

            $show = fn (string $key) => number_format($old[$key], 2).' → '.number_format($new[$key], 2);

            return [
                'wallet_id' => (int) $wallet->id,
                'user_id' => (int) $wallet->user_id,
                'income' => $show('income'),
                'expense' => $show('expense'),
                'status' => match (true) {
                    $same => 'ตรงแล้ว',
                    $skipped => 'ข้าม: '.(self::SKIP_LABELS[$new['skip']] ?? $new['skip']),
                    $apply => 'แก้แล้ว',
                    default => 'ต้องแก้',
                },
                'skipped' => $skipped,
            ];
        });
    }
}
