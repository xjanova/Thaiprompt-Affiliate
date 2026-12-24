<?php

namespace App\Console\Commands;

use App\Models\FortuneReading;
use App\Models\MlmGenealogy;
use App\Models\MlmMember;
use App\Models\Wallet;
use App\Services\Juntra\JuntraMlmReadService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

    public function handle(JuntraMlmReadService $juntraReads): int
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
        $money = fn () => [(string) Wallet::sum('balance'), MlmMember::count()];
        $before = $money();
        $fromRoot = $moving->where('unilevel_sponsor_id', $root->id)->count();

        $outerLevel = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $touched = $this->moveUnder($moving, $head);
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
            // เก็บผู้แนะนำเดิมไว้ใน log — ใช้ย้อนกลับได้
            Log::info('fortune:gather-heads ย้ายสายแล้ว', [
                'head' => $head->member_code,
                'old_sponsors' => $moving->groupBy('unilevel_sponsor_id')->map->pluck('id')->all(),
            ]);
            $moving->concat($others)->push($head)->each(fn (MlmMember $m) => $juntraReads->forgetCachesForUpline($m->fresh()));
        }
        $this->info("ย้ายเข้าใต้ {$head->member_code}: {$moving->count()} คน (จากแอดมินหลัก {$fromRoot} คน จากแอดมินอื่น ".($moving->count() - $fromRoot).' คน)');
        $this->info("อัปเดตผังทั้งสาย {$touched} คน");
        $this->option('apply') ? $this->info('บันทึกแล้ว') : $this->warn('จำลองเท่านั้น ย้อนกลับหมดแล้ว — ใส่ --apply เพื่อบันทึกจริง');

        return self::SUCCESS;
    }

    /**
     * ย้ายสายผู้แนะนำทั้งชุดในครั้งเดียว แล้วเดินลงทีละชั้นเพื่ออัปเดตระดับ/เส้นทาง/ตารางผัง
     *
     * ไม่เรียก MlmTeamTransferService ทีละคน — ตัวนั้นสร้างตารางผังของสาย binary ใหม่ทุกครั้ง
     *   (คนที่ต่อกับแอดมินเรียงกันเป็นสาย binary เดียว → 1,168 คนใช้เวลาเกิน 9 นาทีในธุรกรรมเดียว)
     *
     * @param  Collection<int, MlmMember>  $moving
     * @return int จำนวนสมาชิกที่ผังเปลี่ยน (คนที่ย้าย + ลูกทีมทั้งสาย)
     */
    private function moveUnder(Collection $moving, MlmMember $head): int
    {
        foreach ($moving->pluck('id')->chunk(500) as $ids) {
            MlmMember::whereIn('id', $ids)->update(['unilevel_sponsor_id' => $head->id]);
        }

        // บรรพบุรุษของหัวสาย เรียงจากใกล้ไปไกล (กันผังวน + ลึกไม่เกิน 50 ชั้นเท่าตัวสร้างผังเดิม)
        $chain = [];
        for ($up = $head->unilevelSponsor; $up && count($chain) < 50 && ! in_array($up->id, $chain, true); $up = $up->unilevelSponsor) {
            $chain[] = $up->id;
        }

        $parents = [$head->id => ['level' => (int) $head->unilevel_level, 'path' => (string) $head->unilevel_path, 'chain' => $chain]];
        $level = $moving;
        $seen = [];

        while ($level->isNotEmpty()) {
            $next = [];
            $rows = [];
            foreach ($level->groupBy(fn (MlmMember $m) => isset($parents[$m->unilevel_sponsor_id]) ? $m->unilevel_sponsor_id : $head->id) as $parentId => $children) {
                $parent = $parents[$parentId];
                $node = [
                    'level' => $parent['level'] + 1,
                    'path' => $parent['path'] !== '' ? $parent['path'].'/'.$parentId : (string) $parentId,
                    'chain' => array_slice([$parentId, ...$parent['chain']], 0, 50),
                ];
                foreach ($children->pluck('id')->chunk(500) as $ids) {
                    MlmMember::whereIn('id', $ids)->update(['unilevel_level' => $node['level'], 'unilevel_path' => $node['path']]);
                }
                foreach ($children as $child) {
                    $seen[$child->id] = true;
                    $next[$child->id] = $node;
                    foreach ($node['chain'] as $i => $ancestorId) {
                        $rows[] = [
                            'mlm_member_id' => $child->id,
                            'ancestor_id' => $ancestorId,
                            'mlm_plan_id' => $child->mlm_plan_id,
                            'tree_type' => 'unilevel',
                            'depth' => $i + 1,
                            'path' => $node['path'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                }
            }

            foreach (array_chunk(array_keys($next), 500) as $ids) {
                MlmGenealogy::where('tree_type', 'unilevel')->whereIn('mlm_member_id', $ids)->delete();
            }
            foreach (array_chunk($rows, 500) as $batch) {
                MlmGenealogy::insert($batch);
            }

            $parents = $next;
            $level = collect(array_chunk(array_keys($next), 500))
                ->flatMap(fn (array $ids) => MlmMember::whereIn('unilevel_sponsor_id', $ids)->get(['id', 'unilevel_sponsor_id', 'mlm_plan_id']))
                ->reject(fn (MlmMember $m) => isset($seen[$m->id]))
                ->values();
        }

        return count($seen);
    }
}
