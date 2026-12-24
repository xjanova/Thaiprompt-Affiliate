<?php

namespace App\Console\Commands;

use App\Models\FortuneReading;
use App\Models\MlmMember;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Juntra\JuntraMlmReadService;
use App\Services\MlmTeamTransferService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 🌙 (2026-12-24) จัดผังแม่หมอจันทรา: แอดมินหลักบนยอด → หัวสาย → คนที่เคยต่อกับแอดมินโดยตรงทั้งหมด
 *
 * - ย้ายเฉพาะสายผู้แนะนำ (unilevel) ลูกทีมตามไปทั้งสาย · ผังไบนารี กระเป๋า และค่าแนะนำที่จ่ายแล้วไม่ถูกแตะ
 * - ทั้งหมดอยู่ในธุรกรรมเดียว · ไม่ใส่ --apply = ทำจริงแล้วย้อนกลับ · ไม่ส่งข้อความหาใคร · รันซ้ำได้
 */
class FortuneGatherHeads extends Command
{
    protected $signature = 'fortune:gather-heads
                            {--root= : รหัสสมาชิกของแอดมินหลัก (ยอดผัง)}
                            {--head= : รหัสสมาชิกของหัวสาย (ต้องต่อจากแอดมินหลักโดยตรง)}
                            {--also-from=* : รหัสแอดมินอื่นที่จะย้ายเฉพาะลูกค้าดูดวงออกมา}
                            {--apply : บันทึกจริง (ไม่ใส่ = จำลองแล้วย้อนกลับ)}';

    protected $description = 'ย้ายคนที่ต่อกับแอดมินโดยตรงทั้งหมดมาอยู่ใต้หัวสายคนเดียว (จำลองก่อนได้)';

    public function handle(MlmTeamTransferService $transfers, JuntraMlmReadService $juntraReads): int
    {
        $root = MlmMember::where('member_code', (string) $this->option('root'))->first();
        $head = MlmMember::where('member_code', (string) $this->option('head'))->first();
        $others = MlmMember::whereIn('member_code', (array) $this->option('also-from'))->get();

        if (! $root || ! $head || $others->count() !== count(array_unique((array) $this->option('also-from')))) {
            $this->error('ไม่พบรหัสสมาชิกที่ระบุ');

            return self::FAILURE;
        }
        if ((int) $head->unilevel_sponsor_id !== (int) $root->id) {
            $this->error('หัวสายยังไม่ได้ต่อจากแอดมินหลักโดยตรง');

            return self::FAILURE;
        }

        $keep = $others->pluck('id')->push($root->id)->push($head->id);
        $moving = MlmMember::whereNotIn('id', $keep)
            ->where(fn ($q) => $q
                ->where('unilevel_sponsor_id', $root->id)
                ->orWhere(fn ($q2) => $q2
                    ->whereIn('unilevel_sponsor_id', $others->pluck('id'))
                    // แอดมินอื่น: เฉพาะคนที่เคยมีบิลดูดวง — สมาชิกร้านค้า/ไรเดอร์ของไทยพร้อมอยู่ที่เดิม
                    ->whereIn('user_id', FortuneReading::whereNotNull('user_id')->select('user_id'))))
            ->orderBy('id')
            ->get();
        $admin = User::findOrFail($root->user_id);
        $money = fn () => [(string) Wallet::sum('balance'), MlmMember::count()];
        $before = $money();
        $fromRoot = $moving->where('unilevel_sponsor_id', $root->id)->count();

        $outerLevel = DB::transactionLevel();
        DB::beginTransaction();
        try {
            foreach ($moving as $member) {
                $transfers->adminDirectTransfer($member, [
                    'new_unilevel_sponsor_id' => $head->id,
                    'admin_notes' => 'รวมหัวสายใต้หัวสายแม่หมอจันทรา (fortune:gather-heads)',
                    'notify' => false,
                ], $admin);
            }
            $left = MlmMember::where('unilevel_sponsor_id', $root->id)->whereNotIn('id', $keep)->count();
            if ($left !== 0 || $before !== $money()) {
                throw new \RuntimeException("ผลไม่ตรงที่คาด (เหลือ {$left} คน หรือยอดกระเป๋า/จำนวนสมาชิกเปลี่ยน)");
            }
            $this->option('apply') ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack($outerLevel);
            $this->error('ย้อนกลับทั้งหมด ไม่มีอะไรถูกบันทึก: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('apply')) {
            $moving->concat($others)->push($head)->each(fn (MlmMember $m) => $juntraReads->forgetCachesForUpline($m->fresh()));
        }
        $this->info("ย้ายเข้าใต้ {$head->member_code}: {$moving->count()} คน (จากแอดมินหลัก {$fromRoot} คน จากแอดมินอื่น ".($moving->count() - $fromRoot).' คน)');
        $this->option('apply') ? $this->info('บันทึกแล้ว') : $this->warn('จำลองเท่านั้น ย้อนกลับหมดแล้ว — ใส่ --apply เพื่อบันทึกจริง');

        return self::SUCCESS;
    }
}
