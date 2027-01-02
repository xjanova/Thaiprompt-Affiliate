<?php

namespace App\Services;

use App\Exceptions\WalletAdminException;
use App\Models\FreshMarketSeller;
use App\Models\Rider;
use App\Models\RiderDepositRecord;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletAdminAdjustment;
use App\Models\WalletHold;
use App\Models\WalletLog;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\Rider\RiderDepositService;
use App\Services\Wallet\WalletFeeLedger;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;
use App\Support\TableSort;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WalletService
{
    /** ข้อความเมื่อกระเป๋าผู้โอนยังไม่มี PIN — API จับข้อความนี้เป็นรหัส PIN_NOT_SET */
    public const PIN_NOT_SET_MESSAGE = 'กรุณาตั้ง PIN กระเป๋าเงินก่อนโอนเงิน';

    /**
     * Create a new wallet for user
     */
    public function createWallet(User $user, string $currency = 'THB'): Wallet
    {
        try {
            $wallet = Wallet::create([
                'user_id' => $user->id,
                'currency' => $currency,
                'balance' => 0.00,
                'status' => 'active',
            ]);

            $this->logAction($wallet, 'settings_changed', 'Wallet created', 'info');

            return $wallet;
        } catch (Exception $e) {
            Log::error('Failed to create wallet: '.$e->getMessage());
            throw $e;
        }
    }

    /**
     * Get or create wallet for user
     */
    public function getOrCreateWallet(User $user): Wallet
    {
        $wallet = $user->wallet ?? Wallet::personal()->where('user_id', $user->id)->first();

        if (! $wallet) {
            $wallet = $this->createWallet($user);
        }

        return $wallet;
    }

    /**
     * กระเป๋าร้าน e-commerce ของสมาชิก (ยอดขาย ค่า GP ค่าแพ็กเกจร้าน) — แยกจากกระเป๋าส่วนตัว
     */
    public function getOrCreateShopWallet(User $user): Wallet
    {
        return $this->getOrCreateTypedWallet($user, Wallet::TYPE_SHOP);
    }

    /**
     * กระเป๋าร้านตลาดไทยพร้อมของสมาชิก — แยกจากทั้งกระเป๋าส่วนตัวและร้าน e-commerce
     */
    public function getOrCreateMarketWallet(User $user): Wallet
    {
        return $this->getOrCreateTypedWallet($user, Wallet::TYPE_MARKET);
    }

    /**
     * กระเป๋าไรเดอร์ของสมาชิก (ค่าส่ง ค่าหิ้ว เงินประกัน นำส่ง COD) — แยกจากกระเป๋าส่วนตัว
     */
    public function getOrCreateRiderWallet(User $user): Wallet
    {
        return $this->getOrCreateTypedWallet($user, Wallet::TYPE_RIDER);
    }

    private function getOrCreateTypedWallet(User $user, string $type): Wallet
    {
        $existing = Wallet::where('user_id', $user->id)->where('type', $type)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($user, $type) {
            // ล็อกกระเป๋าส่วนตัวก่อน: เปิดกระเป๋าพร้อมกันสองคำขอต้องได้ใบเดียว
            Wallet::whereKey($this->getOrCreateWallet($user)->id)->lockForUpdate()->first(['id']);
            $wallet = Wallet::where('user_id', $user->id)->where('type', $type)->lockForUpdate()->first();
            if ($wallet) {
                return $wallet;
            }

            $wallet = Wallet::create([
                'user_id' => $user->id,
                'type' => $type,
                'currency' => 'THB',
                'balance' => 0.00,
                'status' => 'active',
            ]);
            $this->logAction($wallet, 'settings_changed', ucfirst($type).' wallet created', 'info');

            return $wallet;
        });
    }

    /**
     * กระเป๋าตามชนิด (ค่าที่ไม่รู้จัก = กระเป๋าส่วนตัว)
     */
    public function walletOfType(User $user, ?string $type): Wallet
    {
        $type = Wallet::normalizeType($type);

        return $type === Wallet::TYPE_PERSONAL ? $this->getOrCreateWallet($user) : $this->getOrCreateTypedWallet($user, $type);
    }

    /**
     * ยอดในกระเป๋าร้าน e-commerce (ยังไม่มีกระเป๋า = 0 · ไม่สร้างใหม่)
     */
    public function shopBalance(int $userId): float
    {
        return round((float) (Wallet::shop()->where('user_id', $userId)->value('balance') ?? 0), 2);
    }

    /**
     * ยอดในกระเป๋าร้านตลาดไทยพร้อม (ยังไม่มีกระเป๋า = 0 · ไม่สร้างใหม่)
     */
    public function marketBalance(int $userId): float
    {
        return round((float) (Wallet::market()->where('user_id', $userId)->value('balance') ?? 0), 2);
    }

    /**
     * การ์ดกระเป๋าของสมาชิก: ส่วนตัวเสมอ · กระเป๋าร้านขึ้นเมื่อมีร้านแบบนั้น หรือยังมีเงินค้างอยู่ในใบนั้น
     *
     * @return array<int, array{type: string, label: string, description: string, balance: float, pending: float, held: float}>
     */
    public function ownWalletCards(User $user): array
    {
        $wallets = Wallet::where('user_id', $user->id)->whereIn('type', array_keys(Wallet::TYPE_LABELS))
            ->orderByDesc('id')->get()->keyBy('type'); // มีใบซ้ำ (ข้อมูลเก่า) → ใช้ใบแรกสุดเหมือน walletOfType
        $has = [
            Wallet::TYPE_PERSONAL => true,
            Wallet::TYPE_MARKET => FreshMarketSeller::where('user_id', $user->id)->exists(),
            Wallet::TYPE_SHOP => $user->hasRole(['seller']),
            Wallet::TYPE_RIDER => Rider::where('user_id', $user->id)->exists(),
        ];
        $descriptions = [
            Wallet::TYPE_PERSONAL => 'เติมเงิน ซื้อของ โอนให้สมาชิกอื่น ค่าแนะนำและโบนัส',
            Wallet::TYPE_MARKET => 'ยอดขายจากร้านในตลาดไทยพร้อม',
            Wallet::TYPE_SHOP => 'ยอดขายจากร้านที่มี POS และไลฟ์สด',
            Wallet::TYPE_RIDER => 'ค่าส่ง ค่าหิ้ว และเงินประกันไรเดอร์',
        ];

        $cards = [];
        foreach (Wallet::TYPE_LABELS as $type => $label) {
            $wallet = $wallets->get($type);
            $balance = $wallet ? $wallet->availableAmount() : 0.0;
            $pending = $wallet ? $wallet->pendingWithdrawalAmount() : 0.0;
            $held = $wallet ? $wallet->heldAmount() : 0.0;
            if ($has[$type] || $balance > 0 || $pending > 0 || $held > 0) {
                $cards[] = ['type' => $type, 'label' => $label, 'description' => $descriptions[$type], 'balance' => $balance, 'pending' => $pending, 'held' => $held];
            }
        }

        return $cards;
    }

    /**
     * แยกยอดขายตลาดไทยพร้อมที่ปนอยู่ในกระเป๋าร้านใบเดิม ไปกระเป๋าร้านตลาดไทยพร้อม (ทำซ้ำได้ ไม่ย้ายซ้ำ — รอบสองไม่เหลือยอดของตลาดแล้ว)
     *
     * @return float ยอดที่ย้าย
     */
    public function splitMarketMoney(User $user): float
    {
        return DB::transaction(function () use ($user) {
            $shop = Wallet::shop()->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $shop || (float) $shop->balance <= 0) {
                return 0.0;
            }

            $amount = round(min(app(WithdrawalTaxService::class)->sourceBalances($shop)[WalletIncomeSource::FRESH], (float) $shop->balance), 2);
            if ($amount <= 0) {
                return 0.0;
            }

            $market = $this->getOrCreateMarketWallet($user);
            // ใบเดิมถูกทีมงานระงับไว้ → ใบใหม่ต้องระงับด้วย ไม่งั้นเงินที่กันไว้จะถอนได้
            if ($shop->status !== 'active') {
                $market->update(['status' => $shop->status]);
            }
            $this->writeOwnMove($shop, $market, $amount, [WalletIncomeSource::FRESH => (int) round($amount * 100)], 'แยกยอดขายตลาดไทยพร้อมไปกระเป๋าร้านตลาดไทยพร้อม');

            return $amount;
        });
    }

    /**
     * แยกยอดขายร้านที่ค้างอยู่ในกระเป๋าส่วนตัวไปกระเป๋าร้าน — ใช้ครั้งเดียวตอนเริ่มแยกกระเป๋า (ทำซ้ำได้ ไม่ย้ายซ้ำ)
     *
     * ย้ายเฉพาะส่วนที่ระบบพิสูจน์ได้ว่ามาจากยอดขายร้าน e-commerce/ตลาดไทยพร้อม และไม่แตะยอดที่กันไว้นำส่ง COD
     *
     * @return float ยอดที่ย้าย (หรือยอดที่จะย้ายเมื่อ $dryRun)
     */
    public function splitShopMoney(User $user, bool $dryRun = false): float
    {
        return DB::transaction(function () use ($user, $dryRun) {
            $personal = Wallet::personal()->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $personal || (float) $personal->balance <= 0) {
                return 0.0;
            }

            $done = WalletTransaction::where('wallet_id', $personal->id)
                ->where('reference_type', WalletIncomeSource::OWN_TRANSFER)
                ->exists();
            if ($done) {
                return 0.0;
            }

            $balances = app(WithdrawalTaxService::class)->sourceBalances($personal);
            $fresh = $balances[WalletIncomeSource::FRESH];
            $sales = $balances[WalletIncomeSource::SHOP];
            $free = round((float) $personal->balance - \App\Models\RiderJob::codReserveForUser((int) $user->id), 2);
            $amount = round(min($fresh + $sales, max(0.0, $free)), 2);
            if ($amount <= 0 || $dryRun) {
                return max(0.0, $amount);
            }

            $fromSales = min($sales, $amount);
            $this->writeOwnMove($personal, $this->getOrCreateShopWallet($user), $amount, array_filter([
                WalletIncomeSource::SHOP => (int) round($fromSales * 100),
                WalletIncomeSource::FRESH => (int) round(($amount - $fromSales) * 100),
            ]), 'แยกยอดขายเดิมไปกระเป๋าร้าน');

            return $amount;
        });
    }

    /**
     * แยกรายได้ไรเดอร์ที่ค้างอยู่ในกระเป๋าส่วนตัวไปกระเป๋าไรเดอร์ — ใช้ครั้งเดียวตอนเริ่มแยกกระเป๋า (ทำซ้ำได้ ไม่ย้ายซ้ำ)
     *
     * ย้ายรายได้ไรเดอร์ที่พิสูจน์ได้ และอย่างน้อยเท่ายอดที่ต้องกันไว้นำส่ง COD (ไม่งั้นงานที่วิ่งอยู่จะหักเงินไม่ได้)
     *
     * @return float ยอดที่ย้าย
     */
    public function splitRiderMoney(User $user): float
    {
        return DB::transaction(function () use ($user) {
            $personal = Wallet::personal()->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $personal || (float) $personal->balance <= 0) {
                return 0.0;
            }

            $rider = $this->getOrCreateRiderWallet($user);
            if (WalletTransaction::where('wallet_id', $rider->id)->where('reference_type', WalletIncomeSource::OWN_TRANSFER)->exists()) {
                return 0.0;
            }

            $balances = app(WithdrawalTaxService::class)->sourceBalances($personal);
            $amount = round(min(
                (float) $personal->balance,
                max($balances[WalletIncomeSource::RIDER], \App\Models\RiderJob::codReserveForUser((int) $user->id))
            ), 2);
            if ($amount <= 0) {
                return 0.0;
            }

            // ที่มาเดิมของเงินต้องตามไปด้วย: รายได้ไรเดอร์ก่อน แล้วเงินที่เติมเอง แล้วที่เหลือ
            $left = (int) round($amount * 100);
            $sources = [];
            foreach (array_unique([WalletIncomeSource::RIDER, WalletIncomeSource::OWN, ...WalletIncomeSource::ALL]) as $source) {
                $take = min($left, (int) round(($balances[$source] ?? 0) * 100));
                if ($take > 0) {
                    $sources[$source] = $take;
                    $left -= $take;
                }
            }

            $this->writeOwnMove($personal, $rider, $amount, $sources, 'แยกรายได้ไรเดอร์เดิมไปกระเป๋าไรเดอร์');

            return $amount;
        });
    }

    /**
     * เขียนรายการย้ายเงินคู่เข้า-ออก พร้อมที่มาของเงิน (ล็อกทั้งสองใบเรียงตาม id)
     *
     * ⚠️ ไม่ตรวจ PIN หนี้ และเงินนำส่ง COD — สมาชิกย้ายเองต้องผ่าน OwnWalletTransferService เท่านั้น
     *
     * @param  array<string, int>  $sources  ที่มา → สตางค์
     * @param  bool  $byMember  สมาชิกย้ายเอง = ไม่นับเป็นรายรับ/รายจ่ายสะสม (false = ระบบแยกเงินเก่าเข้ากระเป๋าที่ถูกใบ)
     */
    public function writeOwnMove(Wallet $from, Wallet $to, float $amount, array $sources, string $description, bool $byMember = false): WalletTransaction
    {
        return DB::transaction(function () use ($from, $to, $amount, $sources, $description, $byMember) {
            $locked = Wallet::whereIn('id', [$from->id, $to->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $locked[$from->id];
            $to = $locked[$to->id];

            if (round((float) $from->balance, 2) < $amount) {
                throw new \DomainException('ยอดใน'.$from->type_label.'ไม่พอ มีอยู่ '.number_format((float) $from->balance, 2).' บาท');
            }

            $write = function (Wallet $wallet, Wallet $other, string $type, float $signed) use ($amount, $sources, $description, $byMember) {
                $before = round((float) $wallet->balance, 2);
                $after = round($before + $signed, 2);
                $row = WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'user_id' => $wallet->user_id,
                    'type' => $type,
                    'amount' => $amount,
                    'balance_before' => $before,
                    'balance_after' => $after,
                    'currency' => $wallet->currency,
                    'description' => $description,
                    'reference_type' => WalletIncomeSource::OWN_TRANSFER,
                    'reference_id' => $other->id,
                    'related_wallet_id' => $other->id,
                    'status' => 'completed',
                    'metadata' => ['sources' => $sources] + ($byMember ? ['moved_by' => 'member'] : []),
                    'completed_at' => now(),
                ]);
                $total = $signed > 0 ? 'total_income' : 'total_expense';
                $wallet->update([
                    'balance' => $after,
                    'last_transaction_at' => now(),
                ] + ($byMember ? [] : [$total => round((float) ($wallet->{$total} ?? 0) + $amount, 2)]));
                $this->logAction($wallet, 'transaction_success', $description, 'info', ['transaction_id' => $row->id]);

                return $row;
            };

            $out = $write($from, $to, 'transfer_out', -$amount);
            $write($to, $from, 'transfer_in', $amount);

            return $out;
        });
    }

    /**
     * ประเภทรายการที่ใช้กับ "เงินเข้า" ได้ (ตรงกับ enum wallet_transactions.type)
     */
    public const CREDIT_TYPES = ['deposit', 'commission', 'refund', 'bonus', 'transfer_in'];

    /**
     * ประเภทรายการที่ใช้กับ "เงินออกโดยระบบ" ได้ (ตรงกับ enum wallet_transactions.type)
     */
    public const DEBIT_TYPES = ['fee', 'withdrawal', 'transfer_out'];

    /**
     * Deposit money to wallet
     *
     * @param  string  $type  ประเภทรายการ (deposit|commission|refund|bonus|transfer_in) — ค่าเริ่มต้น deposit
     *                        (2026-09-25) เพิ่มเพื่อให้คืนเงิน/จ่ายคอมบันทึกประเภทถูกต้องโดยไม่ต้อง insert เอง
     * @param  bool  $allowInactiveWallet  true = ข้ามด่าน "กระเป๋าต้องใช้งานได้" (ล็อกแถว + บันทึกยอดเหมือนเดิมทุกอย่าง)
     *                                     🐛 แก้ 2026-12-18: ใช้เฉพาะการ "คืนเงินที่ระบบกันไว้" (เช่น ปฏิเสธ/ยกเลิกคำขอถอน)
     *                                     เดิมกระเป๋าที่ถูกระงับ/ล็อก PIN คืนเงินไม่ได้ คำขอถอนจึงค้าง pending ตลอด
     *
     * 💰 (2026-12-23) เงินคืน (WalletTransaction::isRefundEntry) ไม่นับเป็นรายรับสะสม
     *    → ลดรายจ่ายสะสมแทน เฉพาะเงินที่เคยจ่ายออกจากกระเป๋านี้จริง (กติกาเดียวกับ getWalletStatistics)
     */
    public function deposit(
        Wallet $wallet,
        float $amount,
        string $description = 'Deposit',
        ?string $referenceType = null,
        ?int $referenceId = null,
        array $metadata = [],
        string $type = 'deposit',
        bool $allowInactiveWallet = false
    ): WalletTransaction {
        if ($amount <= 0) {
            throw new Exception('Amount must be greater than 0');
        }

        if (! in_array($type, self::CREDIT_TYPES, true)) {
            throw new Exception('Invalid credit transaction type');
        }

        if (! $allowInactiveWallet && ! $wallet->isActive()) {
            throw new Exception('Wallet is not active');
        }

        return DB::transaction(function () use ($wallet, $amount, $description, $referenceType, $referenceId, $metadata, $type) {
            // Lock wallet เพื่อป้องกัน race condition: อ่าน balance ล่าสุดจาก DB
            $wallet = Wallet::lockForUpdate()->find($wallet->id);
            $balanceBefore = $wallet->balance;
            $balanceAfter = round((float) $balanceBefore + $amount, 2);

            // Create transaction
            $transaction = WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $wallet->user_id,
                'type' => $type,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'currency' => $wallet->currency,
                'description' => $description,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'status' => 'completed',
                'metadata' => $metadata,
                'completed_at' => now(),
            ]);

            // Update wallet balance
            $wallet->update(array_merge(
                ['balance' => $balanceAfter, 'last_transaction_at' => now()],
                $this->totalsAfterCredit($wallet, $transaction)
            ));

            // Log action
            $this->logAction(
                $wallet,
                'transaction_success',
                "Deposit of {$amount} {$wallet->currency}",
                'info',
                ['transaction_id' => $transaction->id]
            );

            return $transaction;
        });
    }

    /**
     * 💰 (2026-12-29) เงินที่ลูกค้าจ่ายตรงเพื่อซื้อของ: เข้ากระเป๋าก่อน แล้วตัดชำระทันที (เจ้าของสั่ง)
     *
     * เขียนสองรายการภายใต้การล็อกกระเป๋าครั้งเดียว — ไม่มีจังหวะให้หนี้หรือรายการอื่นมาตัดเงินก้อนนี้ไปก่อน
     * และไม่สนว่ากระเป๋าถูกระงับ/ล็อก PIN อยู่ เพราะเงินก้อนนี้ลูกค้าจ่ายมาเพื่อของชิ้นนี้ ยอดเดิมในกระเป๋าไม่ถูกแตะ
     *
     * @param  float  $received  เงินที่ได้รับจริง (รวมเศษสตางค์ยืนยันยอด)
     * @param  float  $charge  ค่าสินค้า — ต้องไม่เกินเงินที่ได้รับ ส่วนต่างเหลือเป็นเงินของลูกค้า
     * @param  array{description:string, reference_type:string, reference_id:int, metadata?:array}  $in  รายการเงินเข้า
     * @param  array{description:string, reference_type:string, reference_id:int, metadata?:array}  $out  รายการตัดชำระ
     * @return array{in: WalletTransaction, out: WalletTransaction}
     *
     * @throws Exception ยอดไม่ถูกต้อง
     */
    public function depositAndCharge(Wallet $wallet, float $received, float $charge, array $in, array $out): array
    {
        $received = round($received, 2);
        $charge = round($charge, 2);

        if ($charge <= 0 || $received < $charge) {
            throw new Exception('Charge must be positive and not exceed the received amount');
        }

        return DB::transaction(function () use ($wallet, $received, $charge, $in, $out) {
            $wallet = Wallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            $before = round((float) $wallet->balance, 2);
            $credited = round($before + $received, 2);
            $after = round($credited - $charge, 2);

            $write = fn (string $type, float $amount, float $from, float $to, array $entry) => WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $wallet->user_id,
                'type' => $type,
                'amount' => $amount,
                'balance_before' => $from,
                'balance_after' => $to,
                'currency' => $wallet->currency,
                'description' => $entry['description'],
                'reference_type' => $entry['reference_type'],
                'reference_id' => $entry['reference_id'],
                'status' => 'completed',
                'metadata' => $entry['metadata'] ?? [],
                'completed_at' => now(),
            ]);

            $credit = $write('deposit', $received, $before, $credited, $in);
            // type เดียวกับการจ่ายออเดอร์ด้วยกระเป๋า (WalletPaymentProvider) — แอดมินคืนเงินซ้ำจากหน้ากระเป๋าไม่ได้
            $debit = $write('withdrawal', $charge, $credited, $after, $out);

            $wallet->update([
                'balance' => $after,
                'total_income' => round((float) ($wallet->total_income ?? 0) + $received, 2),
                'total_expense' => round((float) ($wallet->total_expense ?? 0) + $charge, 2),
                'last_transaction_at' => now(),
            ]);

            $this->logAction(
                $wallet,
                'transaction_success',
                "Direct payment passed through wallet: in {$received}, out {$charge} {$wallet->currency}",
                'info',
                ['deposit_id' => $credit->id, 'charge_id' => $debit->id]
            );

            return ['in' => $credit, 'out' => $debit];
        });
    }

    /**
     * ยอดสะสมที่ต้องอัปเดตหลังมีเงินเข้า 1 รายการ (กระเป๋าต้องถูกล็อกแล้ว · รายการถูกสร้างแล้ว)
     *
     * - เงินเข้าทั่วไป → total_income เพิ่ม
     * - เงินคืนของเงินที่จ่ายจากกระเป๋านี้ → total_expense ลด (ไม่ต่ำกว่า 0)
     * - เงินคืนของเงินที่จ่ายช่องทางอื่น (พร้อมเพย์/บัตร/เหรียญ) → ไม่แตะทั้งสองยอด
     *
     * @return array<string, float>
     */
    public function totalsAfterCredit(Wallet $wallet, WalletTransaction $transaction): array
    {
        $amount = (float) $transaction->amount;

        if (! $transaction->isRefund()) {
            return ['total_income' => round((float) ($wallet->total_income ?? 0) + $amount, 2)];
        }

        $walletPaid = $this->walletPaidRefundTotal(collect([$transaction]));

        return $walletPaid > 0
            ? ['total_expense' => $wallet->totalExpenseAfterRefund($walletPaid)]
            : [];
    }

    /**
     * ยอดเงินคืนเฉพาะส่วนที่ "เคยจ่ายออกจากกระเป๋าใบเดียวกัน"
     *
     * ออเดอร์ที่จ่ายด้วยพร้อมเพย์/บัตร แล้วคืนเข้ากระเป๋า ไม่เคยเป็นรายจ่ายของกระเป๋า → เอาไปลดรายจ่ายไม่ได้
     * เงินประกันไรเดอร์วางได้หลายทาง (หักจากกระเป๋า + เงินสด/โอน) → นับเฉพาะส่วนที่หักจากกระเป๋า
     *
     * @param  \Illuminate\Support\Collection<int, WalletTransaction>  $refunds
     */
    public function walletPaidRefundTotal(\Illuminate\Support\Collection $refunds): float
    {
        // เงินคืนที่ต้องหารายการจ่ายคู่กัน: "กระเป๋า|reference ฝั่งจ่าย|id"
        $keyOf = function (WalletTransaction $tx): ?string {
            $payRef = WalletTransaction::REFUND_PAYMENT_REFERENCES[$tx->reference_type] ?? null;

            return $payRef && $tx->reference_id ? "{$tx->wallet_id}|{$payRef}|{$tx->reference_id}" : null;
        };

        $needed = $refunds->filter(fn (WalletTransaction $tx) => $keyOf($tx) !== null);
        $paid = [];

        foreach ($needed->groupBy(fn (WalletTransaction $tx) => $tx->wallet_id.'|'.WalletTransaction::REFUND_PAYMENT_REFERENCES[$tx->reference_type]) as $group => $rows) {
            [$walletId, $payRef] = explode('|', $group, 2);

            foreach ($rows->pluck('reference_id')->unique()->chunk(500) as $ids) {
                $debits = fn () => WalletTransaction::where('wallet_id', $walletId)->outgoing()->where('status', 'completed');

                $found = $debits()->where('reference_type', $payRef)->whereIn('reference_id', $ids->all())->pluck('reference_id');

                // รายการจ่ายออเดอร์เก่า (ก่อน 2026-10-04) ไม่มี reference — เลขออเดอร์อยู่ใน metadata
                if ($payRef === 'order' && $found->unique()->count() < $ids->count()) {
                    $found = $found->concat(
                        $debits()->whereNull('reference_type')->whereIn('metadata->order_id', $ids->all())
                            ->get(['id', 'metadata'])->map(fn (WalletTransaction $tx) => $tx->metadata['order_id'] ?? null)
                    );
                }

                foreach ($found->filter() as $id) {
                    $paid["{$group}|{$id}"] = true;
                }
            }
        }

        return round((float) $refunds->sum(function (WalletTransaction $tx) use ($keyOf, $paid): float {
            if (in_array($tx->reference_type, WalletTransaction::EXTERNAL_REFUND_REFERENCES, true)) {
                return 0.0;
            }

            if ($tx->reference_type === RiderDepositService::REF_REFUND) {
                return $this->depositRefundPaidFromWallet($tx);
            }

            $key = $keyOf($tx);

            return $key === null || isset($paid[$key]) ? (float) $tx->amount : 0.0;
        }), 2);
    }

    /**
     * ส่วนของเงินประกันไรเดอร์ที่คืน ซึ่งเคยหักจากกระเป๋าใบนี้จริง
     *
     * รายการเก่าที่ไม่ได้จดยอดนี้ไว้ → ย้อนคำนวณจาก rider_deposit_records · ไม่มีบันทึก = ไม่ถือว่าจ่ายจากกระเป๋า
     */
    private function depositRefundPaidFromWallet(WalletTransaction $tx): float
    {
        $paid = $tx->metadata['wallet_paid_amount']
            ?? RiderDepositRecord::find($tx->reference_id)?->collectedFromWallet((int) $tx->wallet_id, (int) $tx->id)
            ?? 0;

        return max(0.0, min((float) $tx->amount, (float) $paid));
    }

    /**
     * Withdraw money from wallet
     */
    public function withdraw(
        Wallet $wallet,
        float $amount,
        string $pin,
        string $description = 'Withdrawal',
        ?string $referenceType = null,
        ?int $referenceId = null,
        array $metadata = []
    ): WalletTransaction {
        if ($amount <= 0) {
            throw new Exception('Amount must be greater than 0');
        }

        if (! $wallet->isActive()) {
            throw new Exception('Wallet is not active');
        }

        if ($wallet->balance < $amount) {
            $this->logAction($wallet, 'transaction_failed', 'Insufficient balance', 'warning');
            throw new Exception('Insufficient balance');
        }

        // Verify PIN
        if ($wallet->hasPIN() && ! $wallet->verifyPIN($pin)) {
            $wallet->incrementFailedAttempts();
            $this->logAction($wallet, 'pin_failed', 'Invalid PIN attempt', 'warning');
            throw new Exception('Invalid PIN');
        }

        $wallet->resetFailedAttempts();

        return DB::transaction(function () use ($wallet, $amount, $description, $referenceType, $referenceId, $metadata) {
            // Lock wallet เพื่อป้องกัน race condition: อ่าน balance ล่าสุดจาก DB
            $wallet = Wallet::lockForUpdate()->find($wallet->id);

            // Re-check balance หลัง lock (balance อาจเปลี่ยนระหว่าง pre-check กับ lock)
            if ($wallet->balance < $amount) {
                throw new Exception('ยอดเงินไม่เพียงพอ (ถูกใช้ไประหว่างรอ)');
            }

            // ไรเดอร์ที่ถือเงินสด COD อยู่ ถอนออกได้เฉพาะส่วนที่ไม่ติดภาระนำส่ง
            $this->assertCodReserveAllows($wallet, $amount);

            $balanceBefore = $wallet->balance;
            $balanceAfter = round((float) $balanceBefore - $amount, 2);

            // Create transaction
            $transaction = WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $wallet->user_id,
                'type' => 'withdrawal',
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'currency' => $wallet->currency,
                'description' => $description,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'status' => 'completed',
                'metadata' => $metadata,
                'completed_at' => now(),
            ]);

            // Update wallet balance
            $wallet->update([
                'balance' => $balanceAfter,
                'total_expense' => round((float) ($wallet->total_expense ?? 0) + $amount, 2),
                'last_transaction_at' => now(),
            ]);

            // Log action
            $this->logAction(
                $wallet,
                'transaction_success',
                "Withdrawal of {$amount} {$wallet->currency}",
                'info',
                ['transaction_id' => $transaction->id]
            );

            return $transaction;
        });
    }

    /**
     * หักเงินจาก wallet สำหรับบริการของระบบ (ไม่ต้องใช้ PIN)
     *
     * ใช้สำหรับ: AI Gen, Service Booking ฯลฯ ที่ผู้ใช้ยืนยันแล้วผ่านหน้า UI
     *
     * @param  Wallet  $wallet  กระเป๋าเงิน
     * @param  float  $amount  จำนวนเงิน
     * @param  string  $description  คำอธิบาย
     * @param  string|null  $referenceType  ประเภทอ้างอิง (เช่น ai_gen, service_booking)
     * @param  int|null  $referenceId  ID อ้างอิง
     * @param  array  $metadata  ข้อมูลเพิ่มเติม
     *
     * @throws Exception
     */
    public function deductForService(
        Wallet $wallet,
        float $amount,
        string $description = 'Service payment',
        ?string $referenceType = null,
        ?int $referenceId = null,
        array $metadata = [],
        string $type = 'fee',
        bool $allowPinLocked = false
    ): WalletTransaction {
        if ($amount <= 0) {
            throw new Exception('Amount must be greater than 0');
        }

        if (! in_array($type, self::DEBIT_TYPES, true)) {
            throw new Exception('Invalid debit transaction type');
        }

        // $allowPinLocked = ระบบเรียกเงินคืนเอง (คืนเงินออเดอร์) — ล็อก PIN กันเจ้าของถอน/จ่าย ไม่ใช่กันระบบหักกลับ
        if (! ($allowPinLocked ? $wallet->status === 'active' : $wallet->isActive())) {
            throw new Exception('Wallet is not active');
        }

        if ($wallet->balance < $amount) {
            throw new Exception('Insufficient balance');
        }

        return DB::transaction(function () use ($wallet, $amount, $description, $referenceType, $referenceId, $metadata, $type) {
            // Lock wallet เพื่อป้องกัน race condition
            $wallet = Wallet::lockForUpdate()->find($wallet->id);

            if ($wallet->balance < $amount) {
                throw new Exception('ยอดเงินไม่เพียงพอ (ถูกใช้ไประหว่างรอ)');
            }

            $balanceBefore = $wallet->balance;
            $balanceAfter = round((float) $balanceBefore - $amount, 2);

            // สร้างรายการธุรกรรม
            $transaction = WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $wallet->user_id,
                'type' => $type,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'currency' => $wallet->currency,
                'description' => $description,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'status' => 'completed',
                'metadata' => $metadata,
                'completed_at' => now(),
            ]);

            // อัพเดทยอดเงินใน wallet
            $wallet->update([
                'balance' => $balanceAfter,
                'total_expense' => round((float) ($wallet->total_expense ?? 0) + $amount, 2),
                'last_transaction_at' => now(),
            ]);

            $this->logAction(
                $wallet,
                'transaction_success',
                "Service deduction: {$amount} {$wallet->currency} - {$description}",
                'info',
                ['transaction_id' => $transaction->id]
            );

            return $transaction;
        });
    }

    /**
     * สมาชิกโอนได้เฉพาะกระเป๋าส่วนตัว → กระเป๋าส่วนตัวของสมาชิกอื่น (เจ้าของสั่ง 2026-12-25)
     *
     * @throws Exception
     */
    private function assertPersonalTransfer(Wallet $from, Wallet $to): void
    {
        if (! $from->isPersonal() || ! $to->isPersonal()) {
            throw new Exception('โอนได้เฉพาะระหว่างกระเป๋าส่วนตัวเท่านั้น เงินในกระเป๋าร้านค้าและกระเป๋าไรเดอร์ให้ย้ายเข้ากระเป๋าส่วนตัวก่อน หรือถอนเข้าบัญชี');
        }
    }

    /**
     * Transfer money between wallets
     *
     * @param  bool  $pinVerified  true = ผู้เรียกตรวจ PIN ไปแล้วด้วย verifyPinOrCountFailure() (นอก DB transaction)
     *                             จึงไม่ตรวจ/นับซ้ำในนี้ — ค่าเริ่มต้น false = ตรวจ PIN ที่นี่เหมือนเดิม
     */
    public function transfer(
        Wallet $fromWallet,
        Wallet $toWallet,
        float $amount,
        string $pin,
        string $description = 'Transfer',
        bool $pinVerified = false
    ): array {
        // 🐛 แก้ 2026-12-18: ปัดยอดเป็น 2 ตำแหน่งก่อนทำรายการ — เดิมยอดอย่าง 1.005 หักผู้โอน 1.00
        //    แต่เข้าผู้รับ 1.01 (ฐานข้อมูลปัดยอดคงเหลือแต่ละฝั่งคนละทาง) = เงินงอกทีละสตางค์
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw new Exception('Amount must be greater than 0');
        }

        if (! $fromWallet->isActive() || ! $toWallet->isActive()) {
            throw new Exception('One or both wallets are not active');
        }

        if ($fromWallet->id === $toWallet->id) {
            throw new Exception('Cannot transfer to the same wallet');
        }

        $this->assertPersonalTransfer($fromWallet, $toWallet);

        // 🧾 F14/M7: ผู้โอนมีหนี้ค้าง (ดึงคืนคอม/คืนเงิน) → ห้ามโอนออก (กันเลี่ยงด่านห้ามถอนด้วยการโอนให้บัญชีอื่นไปถอนแทน)
        if ($fromWallet->user_id && ($blocked = DebtCollectionService::withdrawalBlockedMessage((int) $fromWallet->user_id))) {
            throw new Exception($blocked);
        }

        if ($fromWallet->balance < $amount) {
            $this->logAction($fromWallet, 'transaction_failed', 'Insufficient balance for transfer', 'warning');
            throw new Exception('Insufficient balance');
        }

        // Verify PIN (ข้ามเมื่อผู้เรียกตรวจไปแล้วนอก DB transaction)
        if (! $pinVerified) {
            $this->verifyPinOrCountFailure($fromWallet, $pin, 'Invalid PIN attempt for transfer');
        }

        return DB::transaction(function () use ($fromWallet, $toWallet, $amount, $description) {
            // Lock ทั้ง 2 wallets ตามลำดับ ID เพื่อป้องกัน deadlock
            $lockIds = [$fromWallet->id, $toWallet->id];
            sort($lockIds);
            $lockedWallets = Wallet::whereIn('id', $lockIds)->lockForUpdate()->get()->keyBy('id');
            $fromWallet = $lockedWallets[$fromWallet->id];
            $toWallet = $lockedWallets[$toWallet->id];

            // Re-check balance หลัง lock
            if ($fromWallet->balance < $amount) {
                throw new Exception('ยอดเงินไม่เพียงพอ (ถูกใช้ไประหว่างรอ)');
            }

            // ไรเดอร์ที่ถือเงินสด COD อยู่ โอนออกได้เฉพาะส่วนที่ไม่ติดภาระนำส่ง
            $this->assertCodReserveAllows($fromWallet, $amount);

            // Deduct from sender
            $fromBalanceBefore = $fromWallet->balance;
            $fromBalanceAfter = $fromBalanceBefore - $amount;

            $outTransaction = WalletTransaction::create([
                'wallet_id' => $fromWallet->id,
                'user_id' => $fromWallet->user_id,
                'type' => 'transfer_out',
                'amount' => $amount,
                'balance_before' => $fromBalanceBefore,
                'balance_after' => $fromBalanceAfter,
                'currency' => $fromWallet->currency,
                'description' => $description,
                'related_wallet_id' => $toWallet->id,
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            $fromWallet->update([
                'balance' => $fromBalanceAfter,
                'total_expense' => ($fromWallet->total_expense ?? 0) + $amount,
                'last_transaction_at' => now(),
            ]);

            // Add to receiver
            $toBalanceBefore = $toWallet->balance;
            $toBalanceAfter = $toBalanceBefore + $amount;

            $inTransaction = WalletTransaction::create([
                'wallet_id' => $toWallet->id,
                'user_id' => $toWallet->user_id,
                'type' => 'transfer_in',
                'amount' => $amount,
                'balance_before' => $toBalanceBefore,
                'balance_after' => $toBalanceAfter,
                'currency' => $toWallet->currency,
                'description' => $description,
                'related_wallet_id' => $fromWallet->id,
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            $toWallet->update([
                'balance' => $toBalanceAfter,
                'total_income' => ($toWallet->total_income ?? 0) + $amount,
                'last_transaction_at' => now(),
            ]);

            // Log actions
            $this->logAction($fromWallet, 'transaction_success', "Transfer out of {$amount} {$fromWallet->currency}", 'info');
            $this->logAction($toWallet, 'transaction_success', "Transfer in of {$amount} {$toWallet->currency}", 'info');

            return [
                'out_transaction' => $outTransaction,
                'in_transaction' => $inTransaction,
            ];
        });
    }

    /**
     * ตรวจ PIN ของกระเป๋า — ผิด = นับจำนวนครั้ง (ครบ 5 ครั้งล็อก 30 นาที) + บันทึก log แล้ว throw 'Invalid PIN'
     *
     * 🐛 แก้ 2026-12-18: ต้องเรียก "นอก" DB transaction เสมอ — เดิมโอนเงิน (transferWithFee / โอน QR)
     *    ตรวจ PIN ข้างใน transaction พอ throw ตัวนับ failed_attempts ถูก rollback ไปด้วย
     *    = เดา PIN ได้ไม่จำกัด กระเป๋าไม่เคยล็อก (แบบเดียวกับที่ WithdrawalService แก้ไปแล้ว)
     *    กระเป๋าที่ไม่ได้ตั้ง PIN ข้ามการตรวจ (ลูกค้าบอทไม่มี PIN)
     *
     * @throws Exception 'Wallet is not active' เมื่อกระเป๋าถูกล็อก/ระงับ (ไม่นับเป็นกรอก PIN ผิด) · 'Invalid PIN' เมื่อ PIN ผิด
     */
    public function verifyPinOrCountFailure(Wallet $wallet, string $pin, string $logDescription = 'Invalid PIN attempt'): void
    {
        if (! $wallet->isActive()) {
            throw new Exception('Wallet is not active');
        }

        if ($wallet->hasPIN() && ! $wallet->verifyPIN($pin)) {
            $wallet->incrementFailedAttempts();
            $this->logAction($wallet, 'pin_failed', $logDescription, 'warning');
            throw new Exception('Invalid PIN');
        }

        $wallet->resetFailedAttempts();
    }

    /**
     * ตรวจ PIN แล้วคืนข้อความที่แสดงผู้ใช้ได้ (null = ถูกต้อง) — นับครั้งที่ผิดและล็อกเหมือน verifyPinOrCountFailure
     *
     * ⚠️ ต้องเรียกนอก DB transaction (เหตุผลเดียวกัน: ตัวนับจะถูก rollback)
     *
     * @throws Exception เมื่อระบบขัดข้อง (ไม่ใช่ใส่ PIN ผิดหรือกระเป๋าถูกล็อก)
     */
    public function pinError(Wallet $wallet, #[\SensitiveParameter] string $pin, string $logDescription): ?string
    {
        try {
            $this->verifyPinOrCountFailure($wallet, mb_substr($pin, 0, 20), $logDescription);

            return null;
        } catch (Exception $e) {
            $wallet->refresh();
            if ($wallet->isActive() && $e->getMessage() !== 'Invalid PIN') {
                throw $e;
            }

            return $wallet->lockMessage()
                ?? 'PIN กระเป๋าเงินไม่ถูกต้อง ใส่ผิดได้อีก '.max(0, Wallet::MAX_PIN_ATTEMPTS - (int) $wallet->failed_attempts).' ครั้ง';
        }
    }

    /**
     * PIN แรกที่ตั้งบนเว็บ หรือในแอปที่ยังไม่พิสูจน์ตัวเจ้าของ ยังโอนเงินออกไม่ได้ช่วงแรก (null = ใช้ได้แล้ว)
     *
     * กลไกช่วงรอเดียวกับเครื่องขายหน้าร้าน (PosCurrentStaffService::rememberWebPin)
     */
    public function webPinWaitMessage(Wallet $wallet): ?string
    {
        $usableAt = app(PosCurrentStaffService::class)->webPinUsableAt($wallet);

        return $usableAt
            ? 'PIN ที่เพิ่งตั้งใช้โอนเงินได้ตั้งแต่ '.PosCurrentStaffService::webPinTimeText($usableAt)
                .' ถ้าต้องการใช้ทันที ให้ยืนยันตัวที่หน้าโอนเงินบนเว็บ'
            : null;
    }

    /**
     * ไรเดอร์ที่ถือเงินเก็บปลายทาง (COD) ของลูกค้าอยู่ ถอน/โอนออกได้ไม่เกินยอดที่ไม่ติดภาระนำส่ง
     *
     * ภาระ = RiderJob::codReserveForUser() (งาน COD ที่ยังวิ่งอยู่ + ส่งแล้วแต่ยังหักไม่ได้)
     * ผู้ใช้ที่ไม่ใช่ไรเดอร์ได้ภาระ 0 → ไม่กระทบ · ต้องเรียกหลังล็อกแถววอลเลตแล้วเท่านั้น
     *
     * @throws Exception ข้อความภาษาไทยบอกยอดที่ถอน/โอนได้
     */
    protected function assertCodReserveAllows(Wallet $wallet, float $amount): void
    {
        if ($message = $this->codReserveBlocks($wallet, $amount)) {
            $this->logAction($wallet, 'transaction_failed', 'Blocked by rider COD reserve', 'warning', [
                'reserve' => $this->codReserve($wallet),
                'amount' => round($amount, 2),
            ]);

            throw new Exception($message);
        }
    }

    /**
     * เงินที่กันไว้นำส่งเงินเก็บปลายทาง — หักจากกระเป๋าไรเดอร์เท่านั้น กระเป๋าอื่น = 0
     */
    public function codReserve(Wallet $wallet): float
    {
        return $wallet->isRider() ? max(0.0, round((float) \App\Models\RiderJob::codReserveForUser((int) $wallet->user_id), 2)) : 0.0;
    }

    /**
     * เหตุผลที่ถอน/โอนยอดนี้ไม่ได้เพราะติดเงินนำส่ง (null = ไม่ติด) — หน้าถอนใช้บอกก่อนกดส่ง
     */
    public function codReserveBlocks(Wallet $wallet, float $amount): ?string
    {
        $reserve = $this->codReserve($wallet);
        $free = round((float) $wallet->balance - $reserve, 2);
        if ($reserve <= 0 || round($amount, 2) <= $free) {
            return null;
        }

        return 'ยอด '.number_format($reserve, 2).' บาท ถูกกันไว้สำหรับนำส่งเงินเก็บปลายทางของงานไรเดอร์ '
            .'ตอนนี้ถอน/โอนได้สูงสุด '.number_format(max(0.0, $free), 2).' บาท';
    }

    /**
     * Add commission to wallet
     */
    public function addCommission(
        Wallet $wallet,
        float $amount,
        int $commissionId,
        string $description = 'Commission'
    ): WalletTransaction {
        return $this->deposit(
            $wallet,
            $amount,
            $description,
            'commission',
            $commissionId,
            ['type' => 'affiliate_commission']
        );
    }

    /**
     * แอดมินรีเซ็ต PIN กระเป๋าเงิน → ล้าง PIN + ปลดล็อกจากการกรอกผิด (ผู้ใช้ตั้ง PIN ใหม่เองได้) + บันทึก log ระดับ warning
     *
     * ใช้ร่วมกันระหว่างหลังบ้านเว็บ (Admin\WalletController::resetUserPin) และแอปแอดมิน
     * ⚠️ ผู้เรียกต้องตรวจสิทธิ์เอง (super admin เท่านั้น — ตามหน้าเว็บ)
     */
    public function adminResetPin(Wallet $wallet, User $admin): void
    {
        // กระเป๋าร้าน/ไรเดอร์ใช้ PIN ของกระเป๋าส่วนตัว — ล้างที่ใบนั้น (เดิมล้างใบที่เปิดอยู่ = PIN ไม่ถูกรีเซ็ตจริง)
        $wallet->pinWallet()->update([
            'pin_hash' => null,
            'failed_attempts' => 0,
            'locked_until' => null,
        ]);

        $this->logAction(
            $wallet,
            'pin_changed',
            'PIN ถูกรีเซ็ตโดยแอดมิน: '.$admin->name,
            'warning'
        );
    }

    /**
     * Log wallet action
     */
    public function logAction(
        Wallet $wallet,
        string $action,
        string $description,
        string $severity = 'info',
        array $metadata = []
    ): WalletLog {
        return WalletLog::create([
            'wallet_id' => $wallet->id,
            'user_id' => $wallet->user_id,
            'action' => $action,
            'description' => $description,
            'severity' => $severity,
            'metadata' => $metadata,
        ]);
    }

    /**
     * สรุปสถิติกระเป๋าเงิน
     *
     * ⚠️ ห้ามคืน Eloquent model ดิบในอาเรย์นี้เด็ดขาด
     *    ผู้เรียกบางรายส่งค่าไปให้ Blade echo ตรงๆ (`{{ $stat }}`) และบางรายส่งลง JSON API
     *    ถ้าเป็น model จะถูกแปลงเป็น JSON ทั้งก้อน → หลุด `ip_address` / `user_agent`
     *    ของลูกค้าขึ้นหน้าจอ (เคยเกิดจริงที่การ์ด "Last Transaction" หน้ากระเป๋าเงิน)
     *    คืนเป็นอาเรย์ที่คัดเฉพาะฟิลด์ที่ปลอดภัยเท่านั้น
     *
     * @return array<string, mixed>
     */
    public function getWalletStatistics(Wallet $wallet): array
    {
        // 💰 (2026-12-23) กติกาเดียวทั้ง 30 วันและเดือนนี้: เงินคืนลดรายจ่าย (ไม่ต่ำกว่า 0) ไม่นับเป็นรายรับ
        $last30Days = $this->periodTotals($wallet, now()->subDays(30));
        $thisMonth = $this->periodTotals($wallet, now()->startOfMonth());

        $latest = $wallet->transactions()->latest()->first();

        return [
            'balance' => $wallet->balance,
            'total_income' => $wallet->total_income,
            // เงินที่ล็อกอยู่ยังไม่ใช่รายจ่าย (คอลัมน์นับไว้ตั้งแต่ตอนล็อก เพื่อให้ยอดรวมรายการตรงกับยอดคงเหลือเสมอ)
            'total_expense' => round(max(0.0, (float) $wallet->total_expense - $wallet->heldAmount()), 2),
            'transactions_count' => $wallet->transactions()->count(),
            'last_30_days_income' => $last30Days['income'],
            'last_30_days_expense' => $last30Days['expense'],
            'last_30_days_refund' => $last30Days['refund'],
            // เดือนนี้ — MobileApiController::getWallet() อ่านคีย์เหล่านี้อยู่
            'this_month_income' => $thisMonth['income'],
            'this_month_expense' => $thisMonth['expense'],
            'this_month_refund' => $thisMonth['refund'],
            // สรุปธุรกรรมล่าสุดแบบย่อ (ไม่มี ip_address / user_agent / metadata)
            'last_transaction' => $latest ? [
                'transaction_id' => $latest->transaction_id,
                'type' => $latest->type,
                'type_label' => $latest->type_label,
                'amount' => $latest->amount,
                'formatted_amount' => $latest->formatted_amount,
                'status' => $latest->status,
                'status_label' => $latest->status_label,
                'created_at' => $latest->created_at?->toDateTimeString(),
            ] : null,
        ];
    }

    /**
     * กติกาค่าธรรมเนียม/เพดานการโอน ให้หน้าเว็บและแอปแสดงก่อนกด (ตัวจริงคำนวณ/ตรวจใน transferWithFee)
     *
     * @return array{daily_limit: float|null, daily_remaining: float|null, fee_type: string, fee_amount: float, fee_min: float, fee_max: float, min_amount: float}
     */
    public function transferFeePolicy(?Wallet $wallet = null): array
    {
        return [
            // เพดานโอนต่อวัน (null = ไม่จำกัด)
            'daily_limit' => WalletSetting::transferDailyLimit() ?: null,
            'daily_remaining' => $wallet ? $this->transferRemainingToday($wallet) : null,
            'fee_type' => (string) WalletSetting::get('transfer_fee_type', 'fixed'),
            'fee_amount' => (float) WalletSetting::get('transfer_fee_amount', 0),
            'fee_min' => (float) WalletSetting::get('transfer_fee_min', 0),
            'fee_max' => (float) WalletSetting::get('transfer_fee_max', 999999),
            'min_amount' => (float) WalletSetting::get('transfer_min_amount', 0),
        ];
    }

    /** รายการดึงคืนค่าแนะนำดูดวง — ทุกทางเขียนยอดสะสมแบบ "ลดรายรับ" ไม่ใช่เพิ่มรายจ่าย */
    private const INCOME_REVERSAL_MODES = ['fortune_commission_reversal', 'fortune_clawback_debt_collect'];

    /**
     * 🧮 (2026-12-23) คำนวณยอดสะสมตลอดอายุกระเป๋าใหม่จากรายการที่สำเร็จ (อ่านอย่างเดียว — ใช้โดย wallet:recompute-totals)
     *
     * กติกาเดียวกับที่เขียนยอดสะสมทุกวันนี้:
     * - income  = เงินเข้าที่ไม่ใช่เงินคืน − ค่าแนะนำที่ถูกดึงคืน (ทั้งส่วนที่หักได้และส่วนที่กลายเป็นหนี้)
     * - expense = เงินออก − เงินคืนของเงินที่จ่ายจากกระเป๋านี้ (ไม่ต่ำกว่า 0)
     *
     * skip ≠ null = คำนวณจากรายการไม่ได้ครบ ห้ามเขียนทับ:
     * - 'merged'     กระเป๋ารวมมาจากบัญชีจันทรา (ยอดสะสมเดิมยกมาทั้งก้อน ไม่มีรายการย้อนหลัง)
     * - 'incomplete' ผลรวมรายการไม่เท่ากับยอดคงเหลือ (มีเงินที่เข้า/ออกโดยไม่มีรายการ)
     *
     * @return array{income: float, expense: float, skip: string|null}
     */
    public function lifetimeTotals(Wallet $wallet): array
    {
        $base = fn () => WalletTransaction::where('wallet_id', $wallet->id)->where('status', 'completed');

        $in = round((float) $base()->incoming()->sum('amount'), 2);
        $out = round((float) $base()->outgoing()->sum('amount'), 2);
        $refunds = $base()->refunds()->get(['id', 'wallet_id', 'type', 'amount', 'reference_type', 'reference_id', 'metadata']);
        // สมาชิกย้ายเงินระหว่างกระเป๋าของตัวเอง ไม่ใช่รายรับหรือรายจ่าย (writeOwnMove ไม่บวกยอดสะสม)
        $moved = fn (string $type): float => round((float) $base()->where('type', $type)->where('metadata->moved_by', 'member')->sum('amount'), 2);

        // ค่าแนะนำที่ถูกดึงคืน: ส่วนที่หักจากกระเป๋าทันที + ส่วนที่ตั้งเป็นหนี้ (หักเก็บทีหลังไม่ลดรายรับซ้ำ)
        $reversedNow = round((float) $base()->outgoing()->where('metadata->mode', self::INCOME_REVERSAL_MODES[0])->sum('amount'), 2);
        $reversalRows = round((float) $base()->outgoing()->whereIn('metadata->mode', self::INCOME_REVERSAL_MODES)->sum('amount'), 2);
        $reversedAsDebt = round((float) \App\Models\WalletDebt::where('user_id', $wallet->user_id)
            ->where('source_type', 'FortuneClawback')->sum('original_amount'), 2);

        $skip = match (true) {
            $base()->where('metadata->mode', 'juntra_account_merge')->exists() => 'merged',
            abs(round($in - $out - (float) $wallet->balance, 2)) >= 0.01 => 'incomplete',
            default => null,
        };

        return [
            'income' => round(max(0.0, $in - $moved('transfer_in') - (float) $refunds->sum('amount') - $reversedNow - $reversedAsDebt), 2),
            'expense' => round(max(0.0, $out - $moved('transfer_out') - $reversalRows - $this->walletPaidRefundTotal($refunds)), 2),
            'skip' => $skip,
        ];
    }

    /**
     * รายรับ / รายจ่าย / เงินคืน ของกระเป๋าตั้งแต่วันที่กำหนด
     *
     * - income  = เงินเข้า ไม่รวมเงินคืน
     * - expense = เงินออก − เงินคืนของเงินที่จ่ายจากกระเป๋านี้ − เงินที่ยังล็อกอยู่ (ไม่ต่ำกว่า 0)
     * - refund  = เงินคืนทั้งหมดในช่วงนั้น (ไว้แสดงแยกบรรทัด)
     *
     * @return array{income: float, expense: float, refund: float}
     */
    public function periodTotals(Wallet $wallet, \DateTimeInterface $since): array
    {
        // ย้ายเงินระหว่างกระเป๋าของตัวเอง (กระเป๋าร้าน ไรเดอร์ ส่วนตัว) ไม่ใช่รายรับหรือรายจ่าย
        $base = fn () => WalletTransaction::where('wallet_id', $wallet->id)->where('created_at', '>=', $since)
            ->where(fn ($q) => $q->whereNull('reference_type')->orWhere('reference_type', '!=', WalletIncomeSource::OWN_TRANSFER));

        $refunds = $base()->refunds()->get(['id', 'wallet_id', 'type', 'amount', 'reference_type', 'reference_id', 'metadata']);
        $spent = (float) $base()->outgoing()->sum('amount');
        $held = (float) WalletHold::where('wallet_id', $wallet->id)->where('status', WalletHold::HELD)->where('created_at', '>=', $since)->sum('amount');

        return [
            'income' => round((float) $base()->incoming()->notRefunds()->sum('amount'), 2),
            'expense' => round(max(0.0, $spent - $held - $this->walletPaidRefundTotal($refunds)), 2),
            'refund' => round((float) $refunds->sum('amount'), 2),
        ];
    }

    /**
     * Get all wallets for admin
     */
    public function getAllWallets(array $filters = [], int $perPage = 20)
    {
        $query = Wallet::with(['user', 'transactions' => function ($q) {
            $q->latest()->limit(5);
        }]);

        // Filter by user
        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        // Filter by status
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // Filter by balance
        if (! empty($filters['min_balance'])) {
            $query->where('balance', '>=', $filters['min_balance']);
        }

        if (! empty($filters['max_balance'])) {
            $query->where('balance', '<=', $filters['max_balance']);
        }

        // Search by wallet address or user name
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('wallet_address', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Get system-wide wallet statistics
     */
    public function getSystemStatistics(): array
    {
        $totalWallets = Wallet::count();
        $activeWallets = Wallet::where('status', 'active')->count();
        $totalBalance = Wallet::sum('balance');
        $totalIncome = Wallet::sum('total_income');
        $totalExpense = Wallet::sum('total_expense');

        $today = today();
        $todayTransactions = WalletTransaction::whereDate('created_at', $today)->count();
        $todayVolume = WalletTransaction::whereDate('created_at', $today)
            ->where('status', 'completed')
            ->sum('amount');

        $last30Days = now()->subDays(30);
        $monthlyTransactions = WalletTransaction::where('created_at', '>=', $last30Days)->count();
        $monthlyVolume = WalletTransaction::where('created_at', '>=', $last30Days)
            ->where('status', 'completed')
            ->sum('amount');

        return [
            'total_wallets' => $totalWallets,
            'active_wallets' => $activeWallets,
            'suspended_wallets' => Wallet::where('status', 'suspended')->count(),
            'locked_wallets' => Wallet::where('status', 'locked')->count(),
            'total_balance' => $totalBalance,
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'today_transactions' => $todayTransactions,
            'today_volume' => $todayVolume,
            'monthly_transactions' => $monthlyTransactions,
            'monthly_volume' => $monthlyVolume,
            'average_balance' => $totalWallets > 0 ? $totalBalance / $totalWallets : 0,
        ];
    }

    /**
     * ยอดที่โอนให้สมาชิกคนอื่นไปแล้ววันนี้ (ไม่รวมของขวัญ/แอดมินย้ายยอด ซึ่งมี reference_type และเพดานของตัวเอง)
     */
    public function transferredToday(Wallet $wallet): float
    {
        return round((float) WalletTransaction::where('wallet_id', $wallet->id)
            ->where('type', 'transfer_out')
            ->where('status', 'completed')
            ->whereNull('reference_type')
            ->where('created_at', '>=', today())
            ->sum('amount'), 2);
    }

    /**
     * ยอดที่ยังโอนได้วันนี้ตามเพดาน (null = ไม่จำกัด)
     */
    public function transferRemainingToday(Wallet $wallet): ?float
    {
        $limit = WalletSetting::transferDailyLimit();

        return $limit > 0 ? round(max(0.0, $limit - $this->transferredToday($wallet)), 2) : null;
    }

    /**
     * เพดานโอนต่อวัน — จำกัดความเสียหายถ้าบัญชีถูกยึด
     *
     * @throws Exception ข้อความไทยบอกยอดที่ยังโอนได้
     */
    protected function assertDailyTransferLimit(Wallet $wallet, float $amount): void
    {
        $remaining = $this->transferRemainingToday($wallet);
        if ($remaining !== null && round($amount, 2) > $remaining) {
            throw new Exception(
                'เกินเพดานโอนต่อวัน '.number_format(WalletSetting::transferDailyLimit(), 2)
                .' บาท (วันนี้ยังโอนได้อีก '.number_format($remaining, 2).' บาท)'
            );
        }
    }

    /**
     * Transfer with fee calculation
     *
     * @param  bool  $pinVerified  true = ผู้เรียกตรวจ PIN ไปแล้วด้วย verifyPinOrCountFailure() ก่อนเปิด DB transaction ของตัวเอง
     *                             (เช่น หน้าโอน QR ที่ครอบ transaction ไว้อีกชั้น) — ค่าเริ่มต้น false = ตรวจที่นี่
     */
    public function transferWithFee(
        Wallet $fromWallet,
        Wallet $toWallet,
        float $amount,
        string $pin,
        string $description = 'Transfer',
        bool $pinVerified = false
    ): array {
        // 🐛 แก้ 2026-12-18: ปัดยอดเป็น 2 ตำแหน่ง (ค่าธรรมเนียม/ยอดรวมคิดจากยอดที่ปัดแล้วตัวเดียวกับที่โอนจริง)
        $amount = round($amount, 2);

        $this->assertPersonalTransfer($fromWallet, $toWallet);

        // 🧾 F14/M7: ผู้โอนมีหนี้ค้าง → ห้ามโอนออก (ตรวจก่อนคิดค่าธรรมเนียม)
        if ($fromWallet->user_id && ($blocked = DebtCollectionService::withdrawalBlockedMessage((int) $fromWallet->user_id))) {
            throw new Exception($blocked);
        }

        // Calculate transfer fee
        $fee = \App\Models\WalletSetting::calculateTransferFee($amount);
        $totalAmount = $amount + $fee;

        // Validate amount
        $errors = \App\Models\WalletSetting::validateTransferAmount($amount);
        if (! empty($errors)) {
            throw new Exception(implode(', ', $errors));
        }

        if ($fromWallet->balance < $totalAmount) {
            throw new Exception('ยอดเงินไม่เพียงพอ (รวมค่าธรรมเนียม '.number_format($fee, 2).' บาท)');
        }

        // 🔐 (2026-12-22) โอนออกต้องมี PIN ทุกกระเป๋า — เดิมกระเป๋าที่ไม่ได้ตั้ง PIN ข้ามด่านนี้
        //    ใครได้เครื่อง/เซสชันที่ล็อกอินค้างไว้ก็โอนเงินออกหมดได้เลย
        if (! $fromWallet->hasPIN()) {
            throw new Exception(self::PIN_NOT_SET_MESSAGE);
        }

        // 🔐 (2026-12-23) PIN แรกที่ตั้งบนเว็บต้องรอ หรือยืนยันตัวก่อน จึงโอนออกได้
        if ($wait = $this->webPinWaitMessage($fromWallet)) {
            throw new Exception($wait);
        }

        // 🐛 แก้ 2026-12-18: ตรวจ PIN + นับครั้งที่ผิด "ก่อน" เปิด DB transaction
        //    เดิม transfer() ข้างล่างตรวจ PIN ใน transaction นี้ → throw แล้วตัวนับ failed_attempts
        //    และ log pin_failed ถูก rollback ทั้งหมด = เดา PIN ได้ไม่จำกัด กระเป๋าไม่เคยล็อก
        //    (ด่านก่อนหน้า PIN เรียงเหมือน transfer(): ยอด > 0 → กระเป๋าใช้งานได้ → ไม่ใช่ใบเดียวกัน)
        if (! $pinVerified) {
            if ($amount <= 0) {
                throw new Exception('Amount must be greater than 0');
            }

            if (! $fromWallet->isActive() || ! $toWallet->isActive()) {
                throw new Exception('One or both wallets are not active');
            }

            if ($fromWallet->id === $toWallet->id) {
                throw new Exception('Cannot transfer to the same wallet');
            }

            $this->verifyPinOrCountFailure($fromWallet, $pin, 'Invalid PIN attempt for transfer');
        }

        return DB::transaction(function () use ($fromWallet, $toWallet, $amount, $fee, $totalAmount, $pin, $description) {
            // ล็อกทั้งสองใบเรียงตาม id (ลำดับเดียวกับ transfer()) แล้วค่อยรวมยอดวันนี้ — โอนพร้อมกันหลายรายการต้องไม่หลุดเพดาน
            Wallet::whereIn('id', [$fromWallet->id, $toWallet->id])->orderBy('id')->lockForUpdate()->get(['id']);
            $this->assertDailyTransferLimit($fromWallet, $amount);

            // Transfer main amount (PIN ตรวจแล้วข้างบน/โดยผู้เรียก — ไม่ตรวจซ้ำใน transaction)
            $result = $this->transfer($fromWallet, $toWallet, $amount, $pin, $description, true);

            // Deduct fee if applicable
            if ($fee > 0) {
                $feeTransaction = $this->withdraw(
                    $fromWallet,
                    $fee,
                    $pin,
                    'ค่าธรรมเนียมการโอน',
                    'transfer_fee',
                    $result['out_transaction']->id
                );

                // 🧾 ค่าธรรมเนียมเป็นรายได้แพลตฟอร์ม → ลงบัญชีระบบใน transaction เดียวกัน
                app(WalletFeeLedger::class)->recordTransferFee($feeTransaction);

                $result['fee_transaction'] = $feeTransaction;
                $result['total_amount'] = $totalAmount;
                $result['fee'] = $fee;
            }

            return $result;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | 🛡️ แอดมินจัดการยอดเงินในกระเป๋า (เติม / หัก / คืนเงิน / ย้อนรายการ / โอน)
    |--------------------------------------------------------------------------
    | (2026-11-04) เขียนใหม่ทั้งชุด — ของเดิมมีปัญหา:
    |  - หักเงิน / ย้อนรายการ / โอนโดยแอดมิน อ่านยอดจาก model เก่า ไม่ lock แถว
    |    → แอดมิน 2 คนกดพร้อมกัน หรือผู้ใช้จ่ายเงินระหว่างนั้น ยอดเพี้ยน/ทับกัน
    |  - ไม่มีกันกดซ้ำ — กดยืนยัน 2 ที = เติม/หัก 2 รอบ
    |  - ย้อนรายการเดิมซ้ำได้ไม่จำกัด และ log action 'transaction_rollback' ไม่อยู่ใน enum → พังบน MySQL
    |  - ไม่มีบันทึกตรวจสอบว่าแอดมินคนไหนทำ ยอดก่อน/หลังเท่าไร
    |
    | กติกาใหม่ (ทุกเส้นทางผ่าน writeAdminEntry()):
    |  1. DB transaction + lockForUpdate แถวกระเป๋า (โอน = lock ทั้งสองใบเรียงตาม id กัน deadlock)
    |  2. idempotency_key ต่อกระเป๋า — ส่งซ้ำได้ผลเดิม ไม่แตะเงินซ้ำ (เช็คหลัง lock + unique index สำรอง)
    |  3. expected_balance — ยอดที่แอดมินเห็นตอนกดยืนยัน ถ้ายอดจริงเปลี่ยนไปแล้วให้ยืนยันใหม่
    |  4. ทุกรายการลง wallet_admin_adjustments (ใคร/เมื่อไร/ยอดก่อน-หลัง/เหตุผล/IP)
    |  5. แอดมินแตะกระเป๋าตัวเองไม่ได้ — รวม super admin ด้วย (2026-11-06 รีวิว PR 2662)
    |  6. ย้อนรายการได้เฉพาะรายการที่แอดมินสร้างเอง (ADMIN_ROLLBACKABLE_REFERENCES) และไม่ใช่การคืนเงิน
    |     รายการของระบบอื่น (ถอนเงิน/ชำระออเดอร์/คอมมิชชั่น/จ่ายผู้ขาย) มีขั้นตอนกลับรายการของตัวเอง
    |     ถ้าย้อนจากตรงนี้ ระบบนั้นยังคิดว่ารายการยังอยู่ → จ่ายซ้ำ (เช่น ย้อนรายการถอนที่รออนุมัติ แล้วปฏิเสธ = ได้เงินคืน 2 รอบ)
    |  7. คืนเงินต้องอ้างรายการหักเงินจริงของกระเป๋าใบเดียวกัน คืนรวมไม่เกินยอดที่หักไป (ตรวจหลัง lock)
    |     และบันทึก reference_type = admin_refund เสมอ (ไม่รับค่าจากฟอร์ม)
    */

    /** ยอดสูงสุดต่อการทำรายการหนึ่งครั้งโดยแอดมิน (กันพิมพ์เลขศูนย์เกิน) */
    public const ADMIN_MAX_AMOUNT = 1000000;

    /**
     * reference_type ของรายการที่ "แอดมินสร้างเอง" — ย้อนรายการได้เฉพาะกลุ่มนี้
     * (admin_deposit = ฟอร์มฝากเงินแบบเก่าก่อน 2026-11-04)
     */
    public const ADMIN_ROLLBACKABLE_REFERENCES = ['admin_adjustment', 'admin_deposit'];

    /**
     * ประเภทรายการหักเงินที่แอดมินคืนเงินอ้างอิงได้
     *
     * ไม่รวม withdrawal (ถอนเข้าบัญชีธนาคาร / ชำระออเดอร์ด้วยกระเป๋า / แลกคริปโต / NFC) — ทุกเส้นทางนั้น
     * มีขั้นตอนคืนเงินของตัวเอง (ปฏิเสธคำขอถอน / คืนเงินออเดอร์) คืนจากตรงนี้ซ้ำอีกรอบ = จ่ายซ้ำ
     * และไม่รวม transfer_out (อีกฝั่งยังถือเงินอยู่ — คืนฝั่งเดียว = เสกเงิน)
     */
    public const ADMIN_REFUNDABLE_DEBIT_TYPES = ['fee'];

    /**
     * แอดมินเติมเงิน (credit) หรือหักเงิน (debit) กระเป๋าผู้ใช้
     *
     * @param  string  $direction  credit = เติมเงิน · debit = หักเงิน
     * @param  string|null  $idempotencyKey  โทเคนฟอร์ม (UUID) — ส่งซ้ำจะได้ธุรกรรมเดิมกลับมา (wasRecentlyCreated = false)
     * @param  float|null  $expectedBalance  ยอดที่แอดมินเห็นตอนยืนยัน (null = ไม่ตรวจ)
     *
     * @throws WalletAdminException
     */
    public function adminAdjust(
        Wallet $wallet,
        string $direction,
        float $amount,
        string $reason,
        User $admin,
        ?string $idempotencyKey = null,
        ?float $expectedBalance = null
    ): WalletTransaction {
        if (! in_array($direction, ['credit', 'debit'], true)) {
            throw new WalletAdminException('ประเภทรายการไม่ถูกต้อง');
        }

        $amount = $this->normalizeAdminAmount($amount);
        $reason = $this->normalizeAdminReason($reason);

        return $this->runAdminChange($idempotencyKey, function () use ($wallet, $direction, $amount, $reason, $admin, $idempotencyKey, $expectedBalance) {
            $locked = $this->lockWalletForAdmin($wallet->id);

            if ($replay = $this->findAdminReplay($locked->id, $idempotencyKey)) {
                return $replay;
            }

            $this->assertAdminMayTouch($locked, $admin);
            $this->assertExpectedBalance($locked, $expectedBalance);

            $isCredit = $direction === 'credit';

            return $this->writeAdminEntry($locked, $admin, [
                'action' => $direction,
                'tx_type' => $isCredit ? 'deposit' : 'fee',
                'amount' => $amount,
                'reason' => $reason,
                'description' => ($isCredit ? 'แอดมินเติมเงิน: ' : 'แอดมินหักเงิน: ').$reason,
                'reference_type' => 'admin_adjustment',
                'idempotency_key' => $idempotencyKey,
            ]);
        });
    }

    /**
     * ปรับยอดแบบเดิม (จำนวนบวก = เติม · ลบ = หัก) — คงไว้ให้แอปแอดมิน (API) เรียกได้เหมือนเดิม
     *
     * @throws WalletAdminException
     */
    public function adjustBalance(
        Wallet $wallet,
        float $amount,
        string $reason,
        User $admin,
        ?string $idempotencyKey = null,
        ?float $expectedBalance = null
    ): WalletTransaction {
        if ($amount == 0) {
            throw new WalletAdminException('จำนวนเงินต้องไม่เป็น 0');
        }

        return $this->adminAdjust(
            $wallet,
            $amount > 0 ? 'credit' : 'debit',
            abs($amount),
            $reason,
            $admin,
            $idempotencyKey,
            $expectedBalance
        );
    }

    /**
     * แอดมินคืนเงินเข้ากระเป๋า (บันทึกเป็นประเภท refund) — ต้องอ้างรายการหักเงินของกระเป๋าใบเดียวกัน
     *
     * - คืนได้เฉพาะรายการหักประเภท ADMIN_REFUNDABLE_DEBIT_TYPES ที่สำเร็จแล้ว และไม่ใช่รายการย้อน
     * - คืนรวมทุกครั้งไม่เกินยอดที่หักไป (คำนวณหลัง lock กระเป๋า — กดพร้อมกัน 2 คนก็ไม่เกิน)
     * - reference_type = admin_refund · reference_id = รายการหักที่อ้าง (ค่าคงที่ ไม่รับจากฟอร์ม
     *   — เดิมรับจากฟอร์ม แอดมินส่ง reference_type=rollback แล้วทำให้รายการอื่น "ย้อนไม่ได้" ได้)
     * - รายการคืนเงินย้อนไม่ได้ (rollbackTransaction ปฏิเสธ)
     *
     * @param  int  $originalTransactionId  รายการหักเงินที่คืนให้
     *
     * @throws WalletAdminException
     */
    public function refund(
        Wallet $wallet,
        int $originalTransactionId,
        float $amount,
        string $reason,
        User $admin,
        ?string $idempotencyKey = null,
        ?float $expectedBalance = null
    ): WalletTransaction {
        $amount = $this->normalizeAdminAmount($amount);
        $reason = $this->normalizeAdminReason($reason);

        return $this->runAdminChange($idempotencyKey, function () use ($wallet, $originalTransactionId, $amount, $reason, $admin, $idempotencyKey, $expectedBalance) {
            $locked = $this->lockWalletForAdmin($wallet->id);

            if ($replay = $this->findAdminReplay($locked->id, $idempotencyKey)) {
                return $replay;
            }

            $this->assertAdminMayTouch($locked, $admin);
            $this->assertExpectedBalance($locked, $expectedBalance);

            $original = WalletTransaction::whereKey($originalTransactionId)
                ->where('wallet_id', $locked->id)
                ->first();
            if (! $original) {
                throw new WalletAdminException('ไม่พบรายการหักเงินที่อ้างอิงในกระเป๋าใบนี้');
            }

            if ($block = $this->refundBlockReason($original)) {
                throw new WalletAdminException($block);
            }

            $remaining = $this->adminRefundableRemaining($original);
            if ($remaining < 0.005) {
                throw new WalletAdminException('รายการนี้คืนเงินครบแล้ว (หรือถูกย้อนไปแล้ว) — คืนเพิ่มไม่ได้');
            }
            if ($amount - $remaining >= 0.005) {
                throw new WalletAdminException(
                    'คืนเงินได้สูงสุด ฿'.number_format($remaining, 2).' (หักไป ฿'.number_format((float) $original->amount, 2)
                    .' คืนไปแล้ว ฿'.number_format(round((float) $original->amount - $remaining, 2), 2).')'
                );
            }

            return $this->writeAdminEntry($locked, $admin, [
                'action' => 'refund',
                'tx_type' => 'refund',
                'amount' => $amount,
                'reason' => $reason,
                'description' => "คืนเงิน: {$reason} (รายการที่หัก: {$original->transaction_id})",
                'reference_type' => 'admin_refund',
                'reference_id' => $original->id,
                'original_transaction_id' => $original->id,
                'idempotency_key' => $idempotencyKey,
                'metadata' => ['refunded_by' => $admin->id, 'original_transaction_id' => $original->id, 'original_type' => $original->type],
            ]);
        });
    }

    /**
     * รายการนี้เป็นรายการที่แอดมินสร้างเองและย้อนได้หรือไม่ (ตรวจจากตัวรายการเท่านั้น ไม่ดูว่าย้อน/คืนไปแล้วหรือยัง)
     * ใช้ทั้งใน service (บังคับฝั่งเซิร์ฟเวอร์) และหน้าจอ (ซ่อนปุ่ม "ย้อน")
     */
    public function isAdminRollbackable(WalletTransaction $transaction): bool
    {
        return $this->rollbackBlockReason($transaction) === null;
    }

    /**
     * เหตุผลที่ย้อนรายการนี้ไม่ได้ (null = ย้อนได้ ในแง่ประเภทรายการ)
     */
    public function rollbackBlockReason(WalletTransaction $transaction): ?string
    {
        // เงินที่ล็อกไว้มีทางตัดและทางคืนของตัวเอง คืนจากตรงนี้จะจ่ายซ้ำ
        if (in_array($transaction->holdState(), [WalletHold::HELD, WalletHold::RELEASED], true)) {
            return 'รายการนี้เป็นเงินที่ล็อกไว้ ระบบตัดหรือคืนให้เองเมื่อเรื่องนั้นจบ';
        }

        if ($transaction->status !== 'completed') {
            return 'ย้อนได้เฉพาะรายการที่สำเร็จแล้วเท่านั้น';
        }

        if ($transaction->type === 'refund' || $transaction->reference_type === 'admin_refund') {
            return 'รายการคืนเงินย้อนไม่ได้';
        }

        if (in_array($transaction->type, ['transfer_in', 'transfer_out'], true)) {
            return 'รายการโอนย้อนฝั่งเดียวไม่ได้ (เงินจะเกิด/หายฝั่งเดียว) — ใช้ "โอนเงินโดยแอดมิน" โอนกลับแทน';
        }

        if ($transaction->reference_type === 'rollback') {
            return 'รายการนี้เป็นการย้อนรายการอยู่แล้ว ย้อนซ้ำไม่ได้';
        }

        if (! in_array($transaction->reference_type, self::ADMIN_ROLLBACKABLE_REFERENCES, true)) {
            return 'ย้อนได้เฉพาะรายการที่แอดมินเติม/หักเอง — รายการนี้เป็นของระบบอื่น (เช่น ถอนเงิน ชำระออเดอร์ คอมมิชชั่น)'
                .' ต้องกลับรายการผ่านขั้นตอนของระบบนั้น ไม่งั้นจะจ่ายเงินซ้ำ';
        }

        if (! in_array($transaction->type, array_merge(self::CREDIT_TYPES, self::DEBIT_TYPES), true)) {
            return 'ประเภทรายการนี้ย้อนไม่ได้';
        }

        return null;
    }

    /**
     * เหตุผลที่แอดมินคืนเงินอ้างรายการนี้ไม่ได้ (null = อ้างได้ ในแง่ประเภทรายการ)
     */
    public function refundBlockReason(WalletTransaction $transaction): ?string
    {
        if ($transaction->status !== 'completed') {
            return 'คืนเงินได้เฉพาะรายการหักเงินที่สำเร็จแล้ว';
        }

        // เงินที่ล็อกไว้มีทางตัดและทางคืนของตัวเอง คืนจากตรงนี้จะจ่ายซ้ำ
        if (in_array($transaction->holdState(), [WalletHold::HELD, WalletHold::RELEASED], true)) {
            return 'รายการนี้เป็นเงินที่ล็อกไว้ ระบบตัดหรือคืนให้เองเมื่อเรื่องนั้นจบ';
        }

        if ($transaction->reference_type === 'rollback') {
            return 'รายการนี้เป็นการย้อนรายการ คืนเงินอ้างรายการนี้ไม่ได้';
        }

        if (! in_array($transaction->type, self::ADMIN_REFUNDABLE_DEBIT_TYPES, true)) {
            return 'คืนเงินได้เฉพาะรายการหักค่าบริการ/หักโดยแอดมิน — รายการถอนเงิน ชำระออเดอร์ หรือโอน'
                .' มีขั้นตอนคืนเงินของตัวเอง (คืนจากตรงนี้จะจ่ายซ้ำ)';
        }

        return null;
    }

    /**
     * ยอดที่แอดมินยังคืนได้สำหรับรายการหักนี้ = ยอดที่หัก − ที่แอดมินคืนไปแล้ว − ที่ระบบเจ้าของรายการคืนไปแล้ว
     * (ถูกย้อนไปแล้ว = 0) — เรียกหลัง lock กระเป๋าเมื่อใช้ตัดสินจริง
     */
    public function adminRefundableRemaining(WalletTransaction $transaction): float
    {
        if ($this->refundBlockReason($transaction) !== null) {
            return 0.0;
        }

        $rolledBack = WalletTransaction::where('wallet_id', $transaction->wallet_id)
            ->where('reference_type', 'rollback')
            ->where('reference_id', $transaction->id)
            ->exists();
        if ($rolledBack) {
            return 0.0;
        }

        $refunded = (float) WalletAdminAdjustment::where('action', 'refund')
            ->where('original_transaction_id', $transaction->id)
            ->sum('amount');

        // ระบบเจ้าของรายการ (เช่น บริการที่ยกเลิก) คืนเงินอ้างสิ่งเดียวกันไปแล้ว → นับด้วย
        if ($transaction->reference_type && $transaction->reference_id
            && ! str_starts_with((string) $transaction->reference_type, 'admin_')) {
            $refunded += (float) WalletTransaction::where('wallet_id', $transaction->wallet_id)
                ->where('type', 'refund')
                ->where('status', 'completed')
                ->where('reference_type', $transaction->reference_type)
                ->where('reference_id', $transaction->reference_id)
                ->sum('amount');
        }

        return max(0.0, round((float) $transaction->amount - $refunded, 2));
    }

    /**
     * รายการหักเงินล่าสุดของกระเป๋าที่แอดมินคืนเงินอ้างอิงได้ (ยอดคงเหลือที่คืนได้ใน refundable_remaining)
     *
     * @return \Illuminate\Support\Collection<int, WalletTransaction>
     */
    public function adminRefundableDebits(Wallet $wallet, int $limit = 30)
    {
        return WalletTransaction::where('wallet_id', $wallet->id)
            ->where('status', 'completed')
            ->whereIn('type', self::ADMIN_REFUNDABLE_DEBIT_TYPES)
            ->where(fn ($q) => $q->whereNull('reference_type')->orWhere('reference_type', '!=', 'rollback'))
            ->latest('id')
            ->take($limit)
            ->get()
            ->each(fn (WalletTransaction $tx) => $tx->setAttribute('refundable_remaining', $this->adminRefundableRemaining($tx)))
            ->filter(fn (WalletTransaction $tx) => $tx->refundable_remaining >= 0.01)
            ->values();
    }

    /**
     * แอดมินย้อนรายการ (สร้างรายการกลับทิศ ไม่ลบรายการเดิม)
     *
     * - ย้อนได้เฉพาะรายการที่แอดมินเติม/หักเอง (ADMIN_ROLLBACKABLE_REFERENCES) — ดู rollbackBlockReason()
     * - ย้อนได้ครั้งเดียวต่อรายการ · รายการคืนเงิน/รายการย้อน/รายการโอน ย้อนไม่ได้
     * - รายการหักที่มีการคืนเงินอ้างอยู่แล้ว ย้อนไม่ได้ (จะได้เงินคืน 2 ทาง)
     *
     * @throws WalletAdminException
     */
    public function rollbackTransaction(
        WalletTransaction $transaction,
        string $reason,
        User $admin,
        ?string $idempotencyKey = null,
        ?float $expectedBalance = null
    ): WalletTransaction {
        $reason = $this->normalizeAdminReason($reason);

        return $this->runAdminChange($idempotencyKey, function () use ($transaction, $reason, $admin, $idempotencyKey, $expectedBalance) {
            $locked = $this->lockWalletForAdmin($transaction->wallet_id);

            if ($replay = $this->findAdminReplay($locked->id, $idempotencyKey)) {
                return $replay;
            }

            $this->assertAdminMayTouch($locked, $admin);
            $this->assertExpectedBalance($locked, $expectedBalance);

            // อ่านรายการเดิมใหม่หลัง lock (สถานะอาจเปลี่ยนระหว่างรอ)
            $original = WalletTransaction::whereKey($transaction->id)->where('wallet_id', $locked->id)->first();
            if (! $original) {
                throw new WalletAdminException('ย้อนได้เฉพาะรายการที่สำเร็จแล้วเท่านั้น');
            }

            if ($block = $this->rollbackBlockReason($original)) {
                throw new WalletAdminException($block);
            }

            $alreadyRolledBack = WalletAdminAdjustment::where('action', 'rollback')
                ->where('original_transaction_id', $original->id)
                ->exists()
                || WalletTransaction::where('reference_type', 'rollback')
                    ->where('reference_id', $original->id)
                    ->exists();
            if ($alreadyRolledBack) {
                throw new WalletAdminException('รายการนี้ถูกย้อนไปแล้ว');
            }

            $alreadyRefunded = WalletAdminAdjustment::where('action', 'refund')
                ->where('original_transaction_id', $original->id)
                ->exists();
            if ($alreadyRefunded) {
                throw new WalletAdminException('รายการนี้มีการคืนเงินอ้างอิงไปแล้ว — ย้อนไม่ได้ (เจ้าของกระเป๋าจะได้เงินคืน 2 ทาง)');
            }

            // รายการเงินเข้า → ย้อนด้วยการหัก · รายการเงินออก → ย้อนด้วยการคืน
            $wasCredit = in_array($original->type, self::CREDIT_TYPES, true);

            return $this->writeAdminEntry($locked, $admin, [
                'action' => 'rollback',
                'direction' => $wasCredit ? 'debit' : 'credit',
                'tx_type' => $wasCredit ? 'fee' : 'refund',
                'amount' => round((float) $original->amount, 2),
                'reason' => $reason,
                'description' => "ย้อนรายการ: {$reason} (ธุรกรรมเดิม: {$original->transaction_id})",
                'reference_type' => 'rollback',
                'reference_id' => $original->id,
                'original_transaction_id' => $original->id,
                'idempotency_key' => $idempotencyKey,
                'metadata' => ['original_transaction_id' => $original->id, 'original_type' => $original->type],
            ]);
        });
    }

    /**
     * โอนเงินระหว่างกระเป๋าโดย Admin (ไม่ต้องใช้ PIN)
     *
     * @return array{out_transaction: WalletTransaction, in_transaction: WalletTransaction|null, from_wallet: Wallet, to_wallet: Wallet, replayed: bool}
     *
     * @throws WalletAdminException
     */
    public function adminTransfer(
        Wallet $fromWallet,
        Wallet $toWallet,
        float $amount,
        string $reason,
        User $admin,
        ?string $idempotencyKey = null,
        ?float $expectedBalance = null
    ): array {
        if ($fromWallet->id === $toWallet->id) {
            throw new WalletAdminException('ไม่สามารถโอนเข้ากระเป๋าใบเดียวกันได้');
        }

        $amount = $this->normalizeAdminAmount($amount);
        $reason = $this->normalizeAdminReason($reason);

        return $this->runAdminChange($idempotencyKey, function () use ($fromWallet, $toWallet, $amount, $reason, $admin, $idempotencyKey, $expectedBalance) {
            // lock ทั้งสองใบเรียงตาม id เสมอ กัน deadlock กับการโอนสวนทาง
            $ids = [$fromWallet->id, $toWallet->id];
            sort($ids);
            $lockedWallets = Wallet::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $lockedWallets->get($fromWallet->id);
            $to = $lockedWallets->get($toWallet->id);
            if (! $from || ! $to) {
                throw new WalletAdminException('ไม่พบกระเป๋าเงิน');
            }

            if ($replay = $this->findAdminReplay($from->id, $idempotencyKey)) {
                $inTx = WalletAdminAdjustment::where('idempotency_key', $idempotencyKey)
                    ->where('wallet_id', $to->id)->first()?->walletTransaction;

                return ['out_transaction' => $replay, 'in_transaction' => $inTx, 'from_wallet' => $from, 'to_wallet' => $to, 'replayed' => true];
            }

            $this->assertAdminMayTouch($from, $admin);
            $this->assertAdminMayTouch($to, $admin);
            $this->assertExpectedBalance($from, $expectedBalance);

            $common = ['amount' => $amount, 'reason' => $reason, 'reference_type' => 'admin_transfer', 'idempotency_key' => $idempotencyKey];

            $out = $this->writeAdminEntry($from, $admin, $common + [
                'action' => 'transfer_out',
                'tx_type' => 'transfer_out',
                'description' => "โอนเงินโดยแอดมิน: {$reason}",
                'related_wallet_id' => $to->id,
            ]);

            $in = $this->writeAdminEntry($to, $admin, $common + [
                'action' => 'transfer_in',
                'tx_type' => 'transfer_in',
                'description' => "รับโอนเงินโดยแอดมิน: {$reason}",
                'related_wallet_id' => $from->id,
            ]);

            return ['out_transaction' => $out, 'in_transaction' => $in, 'from_wallet' => $from->fresh(), 'to_wallet' => $to->fresh(), 'replayed' => false];
        });
    }

    /**
     * รัน closure ใน DB transaction — ถ้าชน unique index ของ idempotency_key (กดซ้ำพร้อมกันเป๊ะ)
     * ให้ถือว่าเป็นการส่งซ้ำ แล้วคืนผลของรายการแรก
     */
    private function runAdminChange(?string $idempotencyKey, callable $work)
    {
        try {
            return DB::transaction($work);
        } catch (QueryException $e) {
            $isDuplicate = in_array((string) ($e->errorInfo[1] ?? ''), ['1062', '19'], true)
                || str_contains($e->getMessage(), 'waa_idem_wallet_unique');
            if ($idempotencyKey && $isDuplicate) {
                $first = WalletAdminAdjustment::where('idempotency_key', $idempotencyKey)->orderBy('id')->first();
                if ($first?->walletTransaction) {
                    return $first->walletTransaction;
                }
            }
            throw $e;
        }
    }

    /**
     * lock แถวกระเป๋า (ต้องเรียกภายใน DB transaction)
     */
    private function lockWalletForAdmin(int $walletId): Wallet
    {
        $wallet = Wallet::whereKey($walletId)->lockForUpdate()->first();
        if (! $wallet) {
            throw new WalletAdminException('ไม่พบกระเป๋าเงิน');
        }

        return $wallet;
    }

    /**
     * หา "ผลเดิม" ของโทเคนนี้บนกระเป๋านี้ (เรียกหลัง lock แล้ว) — ใช้ locking read ให้เห็นแถวที่เพิ่ง commit
     */
    private function findAdminReplay(int $walletId, ?string $idempotencyKey): ?WalletTransaction
    {
        if (! $idempotencyKey) {
            return null;
        }

        $existing = WalletAdminAdjustment::where('idempotency_key', $idempotencyKey)
            ->where('wallet_id', $walletId)
            ->lockForUpdate()
            ->first();

        return $existing?->walletTransaction;
    }

    /**
     * แอดมินห้ามแตะกระเป๋าตัวเอง (กันเติมเงินให้ตัวเอง) — ใช้กับ super admin ด้วย (2026-11-06)
     * ต้องให้แอดมินอีกคนทำ จะได้มีคนที่สองเห็นรายการเสมอ
     */
    private function assertAdminMayTouch(Wallet $wallet, User $admin): void
    {
        if ((int) $wallet->user_id === (int) $admin->id) {
            throw new WalletAdminException('แอดมินจัดการยอดเงินในกระเป๋าของตัวเองไม่ได้ (รวมถึง Super Admin) — ให้แอดมินคนอื่นทำแทน');
        }
    }

    /**
     * ยอดจริงต้องตรงกับยอดที่แอดมินเห็นตอนกดยืนยัน (ป้องกันยืนยันจากตัวเลขเก่า)
     */
    private function assertExpectedBalance(Wallet $locked, ?float $expectedBalance): void
    {
        if ($expectedBalance === null) {
            return;
        }

        if (abs(round((float) $locked->balance, 2) - round($expectedBalance, 2)) >= 0.005) {
            throw new WalletAdminException(
                'ยอดเงินในกระเป๋าเปลี่ยนไประหว่างที่คุณกำลังยืนยัน (ตอนนี้ ฿'.number_format((float) $locked->balance, 2)
                .') — ยังไม่ได้ทำรายการ กรุณาตรวจสอบแล้วยืนยันใหม่'
            );
        }
    }

    private function normalizeAdminAmount(float $amount): float
    {
        $amount = round($amount, 2);

        if (! is_finite($amount) || $amount <= 0) {
            throw new WalletAdminException('จำนวนเงินต้องมากกว่า 0');
        }

        if ($amount > self::ADMIN_MAX_AMOUNT) {
            throw new WalletAdminException('จำนวนเงินเกินเพดานต่อครั้ง (฿'.number_format(self::ADMIN_MAX_AMOUNT, 2).')');
        }

        return $amount;
    }

    private function normalizeAdminReason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new WalletAdminException('กรุณาระบุเหตุผล');
        }

        return mb_substr($reason, 0, 500);
    }

    /**
     * เขียนรายการเงิน 1 ขา บนกระเป๋าที่ lock แล้ว: ธุรกรรม + ยอดกระเป๋า + log + audit
     *
     * @param  array{action: string, tx_type: string, amount: float, reason: string, description: string, direction?: string, reference_type?: string, reference_id?: int|null, related_wallet_id?: int|null, original_transaction_id?: int|null, idempotency_key?: string|null, metadata?: array}  $entry
     */
    private function writeAdminEntry(Wallet $locked, User $admin, array $entry): WalletTransaction
    {
        $amount = (float) $entry['amount'];
        $isCredit = ($entry['direction'] ?? null) === 'credit'
            || (! isset($entry['direction']) && in_array($entry['action'], WalletAdminAdjustment::CREDIT_ACTIONS, true));

        $balanceBefore = round((float) $locked->balance, 2);
        $balanceAfter = round($isCredit ? $balanceBefore + $amount : $balanceBefore - $amount, 2);

        if ($balanceAfter < 0) {
            throw new WalletAdminException(
                'ยอดเงินไม่พอ (คงเหลือ ฿'.number_format($balanceBefore, 2).' · ต้องการหัก ฿'.number_format($amount, 2).') — ไม่ยอมให้ยอดติดลบ'
            );
        }

        $metadata = array_merge($entry['metadata'] ?? [], [
            'admin_id' => $admin->id,
            'admin_name' => $admin->name,
            'reason' => $entry['reason'],
            'admin_action' => $entry['action'],
        ]);

        $transaction = WalletTransaction::create([
            'wallet_id' => $locked->id,
            'user_id' => $locked->user_id,
            'type' => $entry['tx_type'],
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'currency' => $locked->currency,
            'description' => $entry['description'],
            'reference_type' => $entry['reference_type'] ?? 'admin_adjustment',
            'reference_id' => $entry['reference_id'] ?? $admin->id,
            'related_wallet_id' => $entry['related_wallet_id'] ?? null,
            'status' => 'completed',
            'metadata' => $metadata,
            'completed_at' => now(),
        ]);

        $locked->update(array_merge(
            ['balance' => $balanceAfter, 'last_transaction_at' => now()],
            // เงินคืนโดยแอดมินลดรายจ่ายสะสม (กติกาเดียวกับ deposit())
            $isCredit
                ? $this->totalsAfterCredit($locked, $transaction)
                : ['total_expense' => round((float) ($locked->total_expense ?? 0) + $amount, 2)]
        ));

        $this->logAction(
            $locked,
            'transaction_success',
            (WalletAdminAdjustment::ACTION_LABELS[$entry['action']] ?? $entry['action'])
                .' ฿'.number_format($amount, 2).' โดยแอดมิน '.$admin->name.': '.$entry['reason'],
            'warning',
            ['transaction_id' => $transaction->id, 'admin_id' => $admin->id]
        );

        WalletAdminAdjustment::create([
            'wallet_id' => $locked->id,
            'user_id' => $locked->user_id,
            'admin_id' => $admin->id,
            'admin_name' => $admin->name,
            'action' => $entry['action'],
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'reason' => $entry['reason'],
            'wallet_transaction_id' => $transaction->id,
            'original_transaction_id' => $entry['original_transaction_id'] ?? null,
            'idempotency_key' => $entry['idempotency_key'] ?? null,
            'ip_address' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 1000) ?: null,
            'metadata' => $entry['metadata'] ?? null,
        ]);

        // ให้ผู้เรียกแยกได้ว่า "ทำรายการใหม่" (true) หรือ "ส่งซ้ำได้ผลเดิม" (false)
        $transaction->wasRecentlyCreated = true;

        return $transaction;
    }

    /**
     * ระงับการใช้งานกระเป๋า (Suspend)
     *
     * @param  Wallet  $wallet  กระเป๋าที่ต้องการระงับ
     * @param  string  $reason  เหตุผล
     * @param  User  $admin  แอดมินที่ทำรายการ
     */
    public function suspendWallet(Wallet $wallet, string $reason, User $admin): Wallet
    {
        $wallet->update(['status' => 'suspended']);

        $this->logAction(
            $wallet,
            'wallet_locked',
            "กระเป๋าถูกระงับโดยแอดมิน: {$reason}",
            'critical',
            ['admin_id' => $admin->id, 'reason' => $reason]
        );

        return $wallet->fresh();
    }

    /**
     * ยกเลิกการระงับกระเป๋า (Unsuspend)
     *
     * @param  Wallet  $wallet  กระเป๋าที่ต้องการยกเลิกการระงับ
     * @param  string  $reason  เหตุผล
     * @param  User  $admin  แอดมินที่ทำรายการ
     */
    public function unsuspendWallet(Wallet $wallet, string $reason, User $admin): Wallet
    {
        $wallet->unlock(keepPinLock: (int) $wallet->user_id === (int) $admin->id);

        $this->logAction(
            $wallet,
            'wallet_unlocked',
            "ยกเลิกการระงับกระเป๋าโดยแอดมิน: {$reason}",
            'info',
            ['admin_id' => $admin->id, 'reason' => $reason]
        );

        return $wallet->fresh();
    }

    /**
     * ดึงธุรกรรมทั้งหมดในระบบ
     *
     * @param  array  $filters  ตัวกรอง
     * @param  int  $perPage  จำนวนต่อหน้า
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function getAllTransactions(array $filters = [], int $perPage = 20, ?TableSort $sort = null)
    {
        $query = $this->transactionsQuery($filters);

        return ($sort ? $sort->apply($query, 'id') : $query->orderBy('created_at', 'desc'))->paginate($perPage);
    }

    /**
     * query ธุรกรรมตามตัวกรอง (ยังไม่เรียง) — หน้าเว็บและไฟล์ส่งออกใช้ชุดเดียวกัน
     */
    public function transactionsQuery(array $filters = [])
    {
        // เจ้าของที่ลบบัญชีแล้วยังต้องเห็นชื่อในประวัติเงิน
        $owner = fn ($q) => $q->withTrashed();
        $query = WalletTransaction::with(['wallet.user' => $owner, 'relatedWallet.user' => $owner]);

        // กรองตาม wallet_id
        if (! empty($filters['wallet_id'])) {
            $query->where('wallet_id', $filters['wallet_id']);
        }

        // กรองตาม user_id
        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        // กรองตามชนิดกระเป๋า
        if (in_array($filters['wallet_type'] ?? null, Wallet::TYPES, true)) {
            $query->whereHas('wallet', fn ($q) => $q->where('type', $filters['wallet_type']));
        }

        // กรองตามทิศทางเงิน
        match ($filters['direction'] ?? null) {
            'in' => $query->incoming(),
            'out' => $query->outgoing(),
            default => null,
        };

        // กรองตามประเภท
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        // กรองตามสถานะ
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // กรองตามวันที่
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        // กรองตามจำนวนเงิน
        if (! empty($filters['min_amount'])) {
            $query->where('amount', '>=', $filters['min_amount']);
        }

        if (! empty($filters['max_amount'])) {
            $query->where('amount', '<=', $filters['max_amount']);
        }

        // ค้นหา
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('transaction_id', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('wallet.user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        return $query;
    }

    /**
     * ดึง logs ทั้งหมดในระบบ
     *
     * @param  array  $filters  ตัวกรอง
     * @param  int  $perPage  จำนวนต่อหน้า
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function getAllLogs(array $filters = [], int $perPage = 20, ?TableSort $sort = null)
    {
        $query = WalletLog::with(['wallet.user' => fn ($q) => $q->withTrashed()]);

        // กรองตาม user_id
        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        // กรองตาม wallet_id
        if (! empty($filters['wallet_id'])) {
            $query->where('wallet_id', $filters['wallet_id']);
        }

        // กรองตาม action
        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        // กรองตาม severity
        if (! empty($filters['severity'])) {
            $query->where('severity', $filters['severity']);
        }

        // กรองตามวันที่
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        // ค้นหา
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhereHas('wallet.user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        return ($sort ? $sort->apply($query, 'id') : $query->orderBy('created_at', 'desc'))->paginate($perPage);
    }

    /**
     * ดึงรายการกระเป๋าสำหรับ dropdown
     *
     * @param  string|null  $exclude  Wallet ID ที่ต้องการยกเว้น
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getWalletsForDropdown(?int $excludeId = null)
    {
        $query = Wallet::with('user:id,name,email')
            ->where('status', 'active')
            ->select(['id', 'user_id', 'type', 'wallet_address', 'balance', 'currency']);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->orderBy('created_at', 'desc')->get();
    }
}
