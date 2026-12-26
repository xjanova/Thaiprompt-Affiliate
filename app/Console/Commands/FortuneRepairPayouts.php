<?php

namespace App\Console\Commands;

use App\Models\FortuneCommission;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\MlmMember;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Services\FortuneAffiliateService;
use App\Services\FortuneCommissionService;
use App\Services\Juntra\JuntraMlmReadService;
use App\Services\MlmTeamTransferService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 🔧 (2026-12-23) ซ่อมสายงาน + จ่ายค่าแนะนำดูดวงใหม่ให้ตรงผังและอัตราปัจจุบัน ตั้งแต่วันที่กำหนด
 *
 * เจ้าของสั่ง: ให้มีหัวสายคนเดียวสำหรับคนที่ไม่มีผู้เชิญ ทุกช่องทางจ่ายอัตราเดียวกับเว็บจันทรา
 * และแก้เฉพาะยอดของเดือนนี้เป็นต้นไป — บิลก่อน --since ไม่ถูกแตะ
 *
 * ลำดับ: 1) สมัครสมาชิกให้บิลที่ยังไม่ผูกคน 2) ย้ายคนใต้หัวสายเดิมโดยตรง 3) ดึงค่าแนะนำเดิมคืนแล้วจ่ายใหม่ทีละบิล
 * - ทุกขั้นอยู่ในธุรกรรมเดียว · ไม่ใส่ --apply = ทำจริงแล้วย้อนกลับทั้งหมด จึงเห็นผลตรงกับของจริง
 * - กระเป๋าต้องเปลี่ยนเท่ากับค่าแนะนำที่เปลี่ยนทุกคน และห้ามเกิดหนี้ดึงคืน ไม่งั้นย้อนกลับทั้งหมด
 * - ไม่ส่งข้อความหาลูกค้า · รันซ้ำได้ (บิลที่ตรงแล้วไม่ถูกแตะ)
 */
class FortuneRepairPayouts extends Command
{
    protected $signature = 'fortune:repair-payouts
                            {--head= : รหัสสมาชิกของหัวสายใหม่ (ต้องตรงกับ default_sponsor_member_code)}
                            {--old-head=* : รหัสสมาชิกของหัวสายเดิมที่จะย้ายคนออก}
                            {--since= : แก้เฉพาะบิลที่ชำระ/คนที่สมัครตั้งแต่วันนี้ (YYYY-MM-DD)}
                            {--apply : บันทึกจริง (ไม่ใส่ = จำลองแล้วย้อนกลับ)}';

    protected $description = 'ย้ายคนใต้หัวสายเดิมไปหัวสายใหม่ และจ่ายค่าแนะนำดูดวงใหม่ตั้งแต่วันที่กำหนด (จำลองก่อนได้)';

    private const REASON = 'จ่ายใหม่ให้ตรงสายงานและอัตรา';

    /** @var list<array<int, mixed>> */
    private array $billRows = [];

    /** @var list<array<int, mixed>> */
    private array $walletRows = [];

    /** @var Collection<int, MlmMember> */
    private Collection $moved;

    public function handle(
        FortuneAffiliateService $affiliate,
        FortuneCommissionService $commissions,
        MlmTeamTransferService $transfers,
        JuntraMlmReadService $juntraReads,
    ): int {
        FortuneTellingSetting::clearSettingsCache();
        $settings = FortuneTellingSetting::getSettings();
        $head = MlmMember::where('member_code', (string) $this->option('head'))->first();
        $oldHeads = MlmMember::whereIn('member_code', (array) $this->option('old-head'))->get();
        $since = Carbon::hasFormat((string) $this->option('since'), 'Y-m-d')
            ? Carbon::createFromFormat('Y-m-d', $this->option('since'))->startOfDay()
            : null;

        $problem = match (true) {
            ! $head => 'ไม่พบหัวสายใหม่ (--head)',
            ! $since => 'ต้องระบุ --since เป็น YYYY-MM-DD',
            $oldHeads->isEmpty() || $oldHeads->count() !== count(array_unique((array) $this->option('old-head'))) => 'ไม่พบหัวสายเดิมบางคน (--old-head)',
            $oldHeads->contains('id', $head->id) => 'หัวสายใหม่กับหัวสายเดิมเป็นคนเดียวกัน',
            $affiliate->signupDefaultSponsor()?->id !== $head->id => 'ผู้แนะนำตั้งต้น (default_sponsor_member_code) ยังไม่ใช่หัวสายใหม่ — ตั้งค่าก่อน',
            ! $commissions->isEligibleRecipient($head) => 'หัวสายใหม่ยังไม่มีสิทธิ์รับค่าแนะนำ',
            ! $settings->isFortuneAffiliateEnabled() || $settings->getFortuneCommissionMode() !== 'static' => 'ระบบค่าแนะนำดูดวงปิดอยู่ หรือไม่ได้ใช้โหมด static',
            ! $this->ratesMatchJuntra($settings) => 'อัตราของบอทยังไม่เท่ากับเว็บจันทรา — ตั้งค่าอัตราก่อน',
            default => null,
        };
        if ($problem) {
            $this->error($problem);

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');

        $outerLevel = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $this->repair($affiliate, $commissions, $transfers, $settings, $head, $oldHeads, $since);
            $apply ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack($outerLevel); // อาจพังกลางบิล (ธุรกรรมซ้อน) — ต้องย้อนถึงชั้นนอกสุด
            $this->error('ย้อนกลับทั้งหมด ไม่มีอะไรถูกบันทึก: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($apply) {
            $recipients = MlmMember::whereIn('user_id', array_column($this->walletRows, 0))->get();
            $this->moved->concat($oldHeads)->push($head)->concat($recipients)
                ->each(fn (MlmMember $m) => $juntraReads->forgetCachesForUpline($m->fresh()));
        }

        $this->info("ย้ายเข้าใต้ {$head->member_code}: {$this->moved->count()} คน");
        $this->line($this->moved->map(fn ($m) => "{$m->id}:{$m->member_code}")->implode(' '));
        $this->table(['บิล', 'แพคเกจ', 'ยอด', 'ผู้ดูดวง', 'เดิม', 'ใหม่', 'ผล'], $this->billRows);
        $this->table(['user_id', 'กระเป๋าเดิม', 'กระเป๋าใหม่', 'ต่าง'], $this->walletRows);
        $apply ? $this->info('บันทึกแล้ว') : $this->warn('จำลองเท่านั้น ย้อนกลับหมดแล้ว — ใส่ --apply เพื่อบันทึกจริง');

        return self::SUCCESS;
    }

    /**
     * ทำทุกขั้นในธุรกรรมของผู้เรียก — ผิดเงื่อนไขข้อไหน throw เพื่อย้อนกลับทั้งหมด
     *
     * @param  Collection<int, MlmMember>  $oldHeads
     */
    private function repair(
        FortuneAffiliateService $affiliate,
        FortuneCommissionService $commissions,
        MlmTeamTransferService $transfers,
        FortuneTellingSetting $settings,
        MlmMember $head,
        Collection $oldHeads,
        Carbon $since,
    ): void {
        [$walletsBefore, $earnedBefore] = $this->moneySnapshot();
        $debtsBefore = $this->clawbackDebtCount();

        // 1) บิลที่ชำระแล้วแต่ยังไม่ผูกสมาชิก (ไม่ส่ง LineFortuneService = ไม่มีข้อความถึงลูกค้า)
        $this->paidBills($since)->whereNull('user_id')->get()->each(function (FortuneReading $bill) use ($affiliate) {
            $platformUserId = (string) ($bill->platform_user_id ?: $bill->facebook_user_id);
            if ($platformUserId === '' || ! $affiliate->autoRegisterFromFortune($bill, $platformUserId, null, $bill->platform)) {
                throw new \RuntimeException("บิล #{$bill->id} สมัครสมาชิกไม่สำเร็จ (ดู log)");
            }
        });

        // 2) ย้ายเฉพาะคนที่อยู่ใต้หัวสายเดิมโดยตรง และสมัครหรือมีบิลตั้งแต่ $since — ลูกทีมตามไปทั้งสาย
        $admin = User::findOrFail($oldHeads->first()->user_id);
        $this->moved = MlmMember::whereIn('unilevel_sponsor_id', $oldHeads->pluck('id'))
            ->whereNotIn('id', $oldHeads->pluck('id')->push($head->id))
            ->where(fn ($q) => $q
                ->whereRaw('COALESCE(joined_at, created_at) >= ?', [$since])
                ->orWhereIn('user_id', $this->paidBills($since)->whereNotNull('user_id')->select('user_id')))
            ->orderBy('id')
            ->get();
        foreach ($this->moved as $member) {
            $transfers->adminDirectTransfer($member, [
                'new_unilevel_sponsor_id' => $head->id,
                'admin_notes' => 'ย้ายเข้าหัวสายใหม่ (fortune:repair-payouts)',
                'notify' => false,
            ], $admin);
        }

        // 3) จ่ายใหม่ทีละบิล
        foreach ($this->paidBills($since)->orderBy('paid_at')->orderBy('id')->get() as $bill) {
            if (! $bill->isJuntraHistoryBill()) {
                $this->repayBill($bill, $commissions, $settings);
            }
        }

        // 4) กระเป๋าต้องขยับเท่ากับค่าแนะนำที่ขยับ ทุกคน
        [$walletsAfter, $earnedAfter] = $this->moneySnapshot();
        if ($this->clawbackDebtCount() !== $debtsBefore) {
            throw new \RuntimeException('ยอดในกระเป๋าผู้รับเดิมไม่พอดึงคืน (เกิดหนี้ดึงคืน)');
        }
        foreach ($walletsAfter->keys()->merge($earnedAfter->keys())->merge($earnedBefore->keys())->unique()->sort() as $userId) {
            $walletDiff = round((float) $walletsAfter->get($userId) - (float) $walletsBefore->get($userId), 2);
            $earnedDiff = round((float) $earnedAfter->get($userId) - (float) $earnedBefore->get($userId), 2);
            if ($walletDiff !== $earnedDiff) {
                throw new \RuntimeException("กระเป๋า user {$userId} เปลี่ยน {$walletDiff} แต่ค่าแนะนำเปลี่ยน {$earnedDiff}");
            }
            if ($walletDiff != 0) {
                $this->walletRows[] = [$userId, $walletsBefore->get($userId, 0), $walletsAfter->get($userId, 0), $walletDiff];
            }
        }
    }

    /** ดึงค่าแนะนำเดิมของบิลคืนแล้วจ่ายใหม่ — ผลเหมือนเดิมทุกชั้น = ย้อนเฉพาะบิลนี้ ไม่ทิ้งรายการซ้ำในกระเป๋า */
    private function repayBill(FortuneReading $bill, FortuneCommissionService $commissions, FortuneTellingSetting $settings): void
    {
        $member = MlmMember::where('user_id', $bill->user_id)->first()
            ?? throw new \RuntimeException("บิล #{$bill->id} ไม่มีสมาชิกของผู้ดูดวง");

        $before = $this->commissionsOf($bill);
        DB::beginTransaction();
        $bill->reverseCommissionsForRepair(self::REASON);
        $commissions->distributeCommissions($bill, $member, $settings);
        $after = $this->commissionsOf($bill);

        if ($missing = array_diff_key($before, $after)) {
            throw new \RuntimeException("บิล #{$bill->id} จ่ายใหม่แล้วค่าแนะนำชั้น ".implode(',', array_keys($missing)).' หายไป (ดู log)');
        }
        $before === $after ? DB::rollBack() : DB::commit();

        $text = fn (array $rows) => implode(', ', array_map(fn ($l, $r) => "L{$l} {$r[1]} → user {$r[0]}", array_keys($rows), $rows)) ?: '-';
        $this->billRows[] = [
            $bill->id, $bill->reading_type, $bill->amount_paid, $bill->user_id, $text($before), $text($after),
            $before === $after ? 'ตรงแล้ว' : 'จ่ายใหม่',
        ];
    }

    /**
     * ค่าแนะนำที่ยังนับอยู่ของบิล
     *
     * @return array<int, array{0: int, 1: string}> ชั้น => [ผู้รับ, จำนวนเงิน]
     */
    private function commissionsOf(FortuneReading $bill): array
    {
        return FortuneCommission::earned()->where('fortune_reading_id', $bill->id)->orderBy('level')->get()
            ->mapWithKeys(fn ($c) => [$c->level => [(int) $c->user_id, (string) $c->amount]])
            ->all();
    }

    private function paidBills(Carbon $since)
    {
        return FortuneReading::query()->where('is_paid', true)->where('amount_paid', '>', 0)->where('paid_at', '>=', $since);
    }

    /** @return array{0: Collection<int, mixed>, 1: Collection<int, mixed>} ยอดกระเป๋า และค่าแนะนำสะสม ต่อ user */
    private function moneySnapshot(): array
    {
        return [
            Wallet::personal()->pluck('balance', 'user_id'),
            FortuneCommission::earned()->groupBy('user_id')->selectRaw('user_id, SUM(amount) as total')->pluck('total', 'user_id'),
        ];
    }

    private function clawbackDebtCount(): int
    {
        return WalletDebt::where('source_type', 'FortuneClawback')->count();
    }

    /** ทุกแพคเกจของบอทต้องได้เท่ากับบิลจันทราที่ยอดเท่ากัน */
    private function ratesMatchJuntra(FortuneTellingSetting $settings): bool
    {
        // เทียบสองราคา — อัตราคงที่ 10 บาทจะบังเอิญเท่ากับ 10% ที่ราคา 100
        $rates = fn (string $type) => array_map(fn (float $price) => [
            $settings->getFortuneLevel1Amount($price, $type),
            $settings->isFortuneLevel2Enabled($type) ? $settings->getFortuneLevel2Amount($price, $type) : 0.0,
        ], [100.0, 200.0]);
        $juntra = $rates(FortuneReading::READING_TYPE_JUNTRA);

        return $rates(FortuneReading::READING_TYPE_DEEP) === $juntra
            && $rates(FortuneReading::READING_TYPE_CELTIC_CROSS) === $juntra;
    }
}
