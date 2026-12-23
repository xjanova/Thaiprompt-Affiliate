<?php

namespace App\Console\Commands;

use App\Models\FortuneCommission;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\MlmMember;
use App\Services\FortuneAffiliateService;
use App\Services\FortuneCommissionService;
use Illuminate\Console\Command;

/**
 * เติมสมาชิก + ค่าแนะนำให้บิลบอทที่ชำระแล้วแต่ลงทะเบียนสมาชิกไม่สำเร็จ (user_id ว่าง)
 *
 * ที่มา: บิล LINE 2026-12-08 ถึง 12-15 สมัครสมาชิกอัตโนมัติล้มเหลว → ไม่มีสมาชิก ไม่มีค่าแนะนำ
 * (fortune:fix-missing-members ซ่อมไม่ได้ เพราะดูเฉพาะบิลที่มี user_id แล้ว)
 *
 * - ใช้เส้นทางเดียวกับตอนรับเงินจริง: ผู้เชิญจากลิงก์ → ผู้แนะนำตั้งต้น, กติกาผู้มีสิทธิ์รับ, กันจ่ายซ้ำราย level
 * - ไม่ส่งข้อความหาลูกค้า (ไม่ส่ง LineFortuneService เข้าไป) — ไม่กินโควต้า push
 * - ต้องระบุเลขบิลเสมอ และไม่ใส่ --apply = แสดงผลอย่างเดียว · รันซ้ำได้
 */
class FortuneBackfillUnlinkedBills extends Command
{
    protected $signature = 'fortune:backfill-unlinked-bills
                            {ids* : เลขบิล (fortune_readings.id) ที่ต้องการเติม}
                            {--apply : บันทึกจริง (ไม่ใส่ = แสดงผลอย่างเดียว)}';

    protected $description = 'เติมสมาชิกและค่าแนะนำให้บิลดูดวงที่ชำระแล้วแต่ไม่ได้ผูกสมาชิก (ไม่ส่งข้อความหาลูกค้า)';

    public function handle(FortuneAffiliateService $affiliate, FortuneCommissionService $commissions): int
    {
        $settings = FortuneTellingSetting::getSettings();
        if (! $settings->isFortuneAffiliateEnabled() || $settings->getFortuneCommissionMode() !== 'static') {
            $this->error('ระบบค่าแนะนำดูดวงปิดอยู่ หรือไม่ได้ใช้โหมด static — ไม่ทำอะไร');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $failed = 0;
        $rows = [];

        foreach (array_unique(array_map('intval', $this->argument('ids'))) as $id) {
            $reading = FortuneReading::find($id);
            $platformUserId = $reading ? ($reading->platform_user_id ?: $reading->facebook_user_id) : null;

            $problem = match (true) {
                ! $reading => 'ไม่พบบิล',
                ! $reading->is_paid || (float) $reading->amount_paid <= 0 => 'บิลยังไม่ชำระ',
                $reading->reading_type === FortuneReading::READING_TYPE_JUNTRA => 'บิลจันทรา — ให้จันทราส่งบิลซ้ำแทน',
                ! $platformUserId => 'ไม่มีรหัสลูกค้าของแพลตฟอร์ม',
                default => null,
            };

            if (! $problem && $apply) {
                $affiliate->autoRegisterFromFortune($reading, (string) $platformUserId, null, $reading->platform);
                $reading->refresh();
                $member = $reading->user_id ? MlmMember::where('user_id', $reading->user_id)->first() : null;

                if ($member) {
                    $commissions->distributeCommissions($reading, $member, $settings);
                } else {
                    $problem = 'สร้างสมาชิกไม่สำเร็จ (ดู log)';
                }
            }

            $failed += $problem ? 1 : 0;
            $paid = FortuneCommission::earned()->where('fortune_reading_id', $id)->orderBy('level')->get();
            $rows[] = [
                $id,
                $reading?->reading_type ?? '-',
                $reading?->amount_paid ?? '-',
                $reading?->user_id ?? '-',
                $paid->map(fn ($c) => "L{$c->level} {$c->amount} → user {$c->user_id}")->implode(', ') ?: '-',
                $problem ?? ($apply ? 'เสร็จแล้ว' : 'พร้อมเติม'),
            ];
        }

        $this->table(['บิล', 'แพคเกจ', 'ยอด', 'user_id', 'ค่าแนะนำ', 'ผล'], $rows);
        if (! $apply) {
            $this->warn('แสดงผลอย่างเดียว — ใส่ --apply เพื่อบันทึกจริง');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
