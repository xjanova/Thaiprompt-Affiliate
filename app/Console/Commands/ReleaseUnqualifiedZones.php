<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use Illuminate\Console\Command;

/**
 * ปล่อยเขตคืนจากคนที่ผ่านเกณฑ์ผู้จัดการเขตไม่ทันกำหนด (เจ้าของสั่ง 2026-12-30)
 */
class ReleaseUnqualifiedZones extends Command
{
    protected $signature = 'zones:release-unqualified {--dry-run : แสดงว่าใครจะถูกปล่อยเขต แต่ไม่ปล่อยจริง}';

    protected $description = 'ปล่อยเขตคืนจากคนที่ยังไม่ผ่านเกณฑ์ผู้จัดการเขตเมื่อหมดเวลา';

    public function handle(ZoneMapService $zones, ZoneManagerQualification $qualification): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if (! $dryRun) {
            $qualification->markPassed();
        }

        $released = $zones->releaseOverdue(null, $dryRun);
        $names = User::query()->whereKey(array_keys($released))->pluck('name', 'id');
        foreach ($released as $userId => $codes) {
            $this->line("#{$userId} ".($names[$userId] ?? '').': '.count($codes).' อำเภอ ('.implode(', ', $codes).')');
        }
        $this->info(($dryRun ? 'จะปล่อย ' : 'ปล่อยแล้ว ').count($released).' คน '.array_sum(array_map('count', $released)).' อำเภอ');

        return self::SUCCESS;
    }
}
