<?php

namespace App\Services;

use App\Models\MlmMember;
use App\Models\Notification;
use App\Models\PlatformWallet;
use App\Models\RankBonus;
use App\Models\RankBonusPayout;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * โบนัสยศที่เป็นเงิน: สร้างคำขอ → แอดมินอนุมัติ → จ่ายจากกองโบนัสยศ
 *
 * กติกา (เจ้าของสั่ง 2027-01-02):
 *  - ไม่มีทางจ่ายอัตโนมัติ ทุกก้อนต้องมีแอดมินกดอนุมัติ
 *  - จ่ายจากกระเป๋า rank_bonus เท่านั้น เงินในกองไม่พอ = ไม่จ่าย คำขอยังรออยู่
 *  - เติมกองได้จากกระเป๋าค่าธรรมเนียมของแพลตฟอร์ม โดยผู้ดูแลสูงสุดเท่านั้น
 */
class RankBonusPayoutService
{
    public const NOTIFY_TYPE = 'rank_bonus_approval';

    /** ประเภทรายการในสมุดเงินแพลตฟอร์ม (PlatformIncome นับเป็นต้นทุน) */
    public const PLATFORM_SUB_TYPE = 'rank_bonus_payout';

    public function __construct(
        private WalletService $wallets,
        private PlatformRevenueService $revenue,
    ) {}

    /**
     * สร้างคำขอจ่ายโบนัส — หนึ่งคนต่อหนึ่งโบนัสครั้งเดียว (รายเดือน = เดือนละครั้ง) แม้คำขอเดิมถูกปฏิเสธแล้ว
     *
     * @param  string|null  $period  'Y-m' สำหรับโบนัสรายเดือน
     * @return bool true = สร้างคำขอใหม่ครั้งนี้
     */
    public function request(RankBonus $bonus, User $user, ?string $period = null): bool
    {
        $amount = round((float) $bonus->amount, 2);
        if ($amount <= 0) {
            return false;
        }

        $payout = RankBonusPayout::firstOrCreate(
            ['dedupe_key' => $bonus->id.':'.$user->id.':'.($period ?? 'once')],
            [
                'user_id' => $user->id,
                'rank_bonus_id' => $bonus->id,
                'rank_id' => $bonus->rank_id,
                'bonus_name' => $bonus->name_th ?: $bonus->name,
                'bonus_type' => $bonus->bonus_type,
                'amount' => $amount,
                'period' => $period,
                'status' => RankBonusPayout::PENDING,
            ]
        );
        if (! $payout->wasRecentlyCreated) {
            return false;
        }

        $this->notify(
            User::where('is_super_admin', true)->pluck('id')->all(),
            self::NOTIFY_TYPE,
            'มีโบนัสยศรออนุมัติ',
            ($user->name ?? 'สมาชิก').' · '.$payout->bonus_name.' ฿'.number_format($amount, 2),
            ['payout_id' => $payout->id, 'user_id' => $user->id],
            route('admin.ranks.bonus-payouts.index', ['status' => RankBonusPayout::PENDING])
        );

        return true;
    }

    /**
     * อนุมัติและจ่ายทันที: หักกองโบนัสยศ + เติมกระเป๋าสมาชิกในธุรกรรมเดียว
     *
     * @throws DomainException ข้อความภาษาไทยที่แสดงให้แอดมินได้ (ไม่มีเงินขยับ)
     */
    public function approve(int $payoutId, User $admin): RankBonusPayout
    {
        $paid = DB::transaction(function () use ($payoutId, $admin) {
            $payout = RankBonusPayout::whereKey($payoutId)->lockForUpdate()->first();
            if (! $payout || $payout->status !== RankBonusPayout::PENDING) {
                throw new DomainException('คำขอนี้ไม่ได้รออนุมัติแล้ว');
            }

            $user = User::find($payout->user_id);
            if (! $user) {
                throw new DomainException('ไม่พบบัญชีผู้รับ จ่ายไม่ได้');
            }
            if ($user->isSuspended() || MlmMember::where('user_id', $user->id)->where('status', 'suspended')->exists()) {
                throw new DomainException('บัญชีผู้รับถูกระงับอยู่ จ่ายไม่ได้');
            }

            $wallet = $this->wallets->getOrCreateWallet($user);
            if (! $wallet->isActive()) {
                throw new DomainException('กระเป๋าเงินของผู้รับปิดอยู่ จ่ายไม่ได้');
            }

            // ล็อกกองก่อนอ่านยอด → อนุมัติหลายรายการพร้อมกันจ่ายเกินกองไม่ได้
            $fund = PlatformWallet::whereKey(PlatformWallet::getRankBonusWallet()->id)->lockForUpdate()->first();
            $amount = round((float) $payout->amount, 2);
            if (round((float) $fund->balance, 2) < $amount) {
                throw new DomainException('เงินในกองโบนัสยศไม่พอ (มี ฿'.number_format((float) $fund->balance, 2).' ต้องใช้ ฿'.number_format($amount, 2).') เติมกองก่อนแล้วอนุมัติใหม่');
            }

            $out = $fund->deductFunds($amount, self::PLATFORM_SUB_TYPE, RankBonusPayout::class, (int) $payout->id);
            $out->update([
                'related_user_id' => $user->id,
                'processed_by' => $admin->id,
                'description' => "จ่ายโบนัสยศ: {$payout->bonus_name}",
            ]);

            $in = $this->wallets->deposit(
                $wallet,
                $amount,
                "โบนัสยศ: {$payout->bonus_name}",
                RankBonus::class,
                $payout->rank_bonus_id,
                array_filter([
                    'rank_bonus_payout_id' => $payout->id,
                    'rank_id' => $payout->rank_id,
                    'bonus_type' => $payout->bonus_type,
                    'period' => $payout->period,
                    'approved_by' => $admin->id,
                ], fn ($v) => $v !== null),
                'bonus'
            );

            $payout->update([
                'status' => RankBonusPayout::PAID,
                'decided_by' => $admin->id,
                'decided_at' => now(),
                'wallet_transaction_id' => $in->id,
                'platform_transaction_id' => $out->id,
            ]);

            return $payout;
        });

        $this->notify(
            [$paid->user_id],
            'rank_bonus_paid',
            'โบนัสยศเข้ากระเป๋าแล้ว',
            $paid->bonus_name.' ฿'.number_format((float) $paid->amount, 2),
            ['payout_id' => $paid->id],
            null
        );

        return $paid;
    }

    /**
     * ไม่จ่ายโบนัสก้อนนี้ (ไม่มีเงินขยับ)
     *
     * @return bool false = ตัดสินไปแล้ว
     */
    public function reject(int $payoutId, User $admin, string $reason): bool
    {
        return RankBonusPayout::whereKey($payoutId)->pending()->update([
            'status' => RankBonusPayout::REJECTED,
            'decided_by' => $admin->id,
            'decided_at' => now(),
            'reject_reason' => $reason,
        ]) > 0;
    }

    /**
     * เติมกองจากกระเป๋าค่าธรรมเนียม หรือคืนเงินที่ไม่ได้ใช้กลับไป
     *
     * @throws DomainException เงินต้นทางไม่พอ
     */
    public function moveFund(float $amount, bool $intoFund, User $admin, ?string $note = null): void
    {
        $fee = PlatformWallet::getFeeWallet();
        $fund = PlatformWallet::getRankBonusWallet();
        [$from, $to] = $intoFund ? [$fee, $fund] : [$fund, $fee];

        DB::transaction(function () use ($from, $to, $amount, $admin, $note, $intoFund) {
            // ล็อกสองกระเป๋าตามลำดับ id เสมอ → เติมกับคืนพร้อมกันไม่ล็อกไขว้กัน
            $locked = PlatformWallet::whereIn('id', [$from->id, $to->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if (round((float) $locked[$from->id]->balance, 2) < $amount) {
                throw new DomainException('เงินใน'.$from->name.'ไม่พอ (มี ฿'.number_format((float) $locked[$from->id]->balance, 2).')');
            }

            $this->revenue->transferBetweenWallets(
                $from,
                $to,
                $amount,
                ($intoFund ? 'เติมกองโบนัสยศ' : 'คืนเงินจากกองโบนัสยศ').($note ? ": {$note}" : ''),
                $admin->id
            );
        });
    }

    /**
     * แจ้งเตือน — ส่งไม่สำเร็จต้องไม่ทำให้การเลื่อนยศหรือการจ่ายเงินล้ม
     *
     * @param  array<int, int>  $userIds
     */
    private function notify(array $userIds, string $type, string $title, string $message, array $data, ?string $url): void
    {
        foreach ($userIds as $userId) {
            try {
                DB::transaction(fn () => Notification::create([
                    'user_id' => $userId,
                    'type' => $type,
                    'title' => $title,
                    'message' => $message,
                    'data' => $data,
                    'action_url' => $url,
                ]));
            } catch (\Throwable $e) {
                Log::warning('Rank bonus notification failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        }
    }
}
