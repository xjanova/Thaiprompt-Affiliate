<?php

namespace App\Console\Commands;

use App\Services\Escrow\EscrowService;
use App\Services\ServiceTrades\JobPayments;
use Illuminate\Console\Command;

/**
 * จ่ายเงินที่พักไว้ให้ผู้รับเมื่อครบเวลาแล้วไม่มีการแจ้งปัญหา (ค่างานบริการ = 24 ชั่วโมงหลังจบงาน) — รันซ้ำได้
 */
class EscrowReleaseDueCommand extends Command
{
    protected $signature = 'escrow:release-due {--limit=200 : จำนวนสูงสุดต่อรอบ}';

    protected $description = 'จ่ายเงินที่พักไว้ให้ผู้รับเมื่อครบเวลาแล้วไม่มีการแจ้งปัญหา';

    public function handle(EscrowService $escrows, JobPayments $jobs): int
    {
        $released = $escrows->releaseDue(max(1, (int) $this->option('limit')));
        foreach ($released as $escrow) {
            if ($escrow->kind === JobPayments::KIND) {
                $jobs->announceReleased($escrow);
            }
        }
        $this->info('จ่ายแล้ว '.count($released).' รายการ');

        return self::SUCCESS;
    }
}
