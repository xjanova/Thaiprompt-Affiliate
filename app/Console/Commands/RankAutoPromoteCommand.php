<?php

namespace App\Console\Commands;

use App\Services\RankingService;
use Illuminate\Console\Command;

/**
 * เลื่อนยศอัตโนมัติ (RankingService::processAutoPromotions)
 *
 * - ทำงานเฉพาะเมื่อเปิด enable_ranking_system + enable_auto_promotion ในค่าตั้งยศ
 * - เปิด "ต้องอนุมัติ" (enable_manual_approval) = สร้างคำขอรออนุมัติ · มีคำขอค้างอยู่แล้วจะไม่สร้างซ้ำ
 * - ข้ามบัญชีที่ถูกระงับ และสมาชิก MLM ที่สถานะไม่ active
 * - รันซ้ำได้ปลอดภัย
 */
class RankAutoPromoteCommand extends Command
{
    protected $signature = 'rank:auto-promote';

    protected $description = 'ตรวจเงื่อนไขและเลื่อนยศสมาชิกอัตโนมัติ (หรือสร้างคำขอรออนุมัติ)';

    public function handle(RankingService $ranking): int
    {
        $result = $ranking->processAutoPromotions();

        if (! ($result['success'] ?? false)) {
            $this->info($result['message'] ?? 'ปิดการเลื่อนยศอัตโนมัติอยู่');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'เลื่อนยศแล้ว %d คน · สร้างคำขอรออนุมัติ %d รายการ · ข้าม (ระงับ/ไม่ active) %d คน',
            $result['count'] ?? 0,
            $result['pending'] ?? 0,
            $result['skipped'] ?? 0
        ));

        return self::SUCCESS;
    }
}
