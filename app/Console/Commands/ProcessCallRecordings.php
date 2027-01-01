<?php

namespace App\Console\Commands;

use App\Services\OrderChat\CallRecordingService;
use Illuminate\Console\Command;

/**
 * 🎙️ ส่งเสียงสายที่อัดจบแล้วขึ้น R2 และลบเสียงที่ครบกำหนด (ไม่เกิน 7 วัน) — รันทุกนาที
 *
 * ปิดการบันทึกแล้วคำสั่งนี้ยังทำงานต่อ เพื่อลบไฟล์เก่าให้ครบตามกำหนด
 */
class ProcessCallRecordings extends Command
{
    protected $signature = 'order-chat:call-recordings';

    protected $description = 'ส่งเสียงสายโทรที่บันทึกขึ้น R2 และลบเสียงที่ครบกำหนดเก็บ';

    public function handle(CallRecordingService $recordings): int
    {
        $purged = $recordings->purgeExpired();
        $stored = $recordings->finalizeDue();

        if ($stored + $purged['deleted'] + $purged['failed'] > 0) {
            $this->info("เก็บขึ้น R2 {$stored} ไฟล์ · ลบครบกำหนด {$purged['deleted']} ไฟล์ · ลบไม่สำเร็จ {$purged['failed']} ไฟล์");
        }

        return self::SUCCESS;
    }
}
