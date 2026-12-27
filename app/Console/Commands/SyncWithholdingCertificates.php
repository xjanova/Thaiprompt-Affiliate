<?php

namespace App\Console\Commands;

use App\Services\Tax\WithholdingCertificateService;
use Illuminate\Console\Command;

/**
 * เก็บตกหนังสือรับรอง 50 ทวิ ของรายการที่โอนแล้วแต่ยังไม่มีใบ (รันซ้ำได้)
 */
class SyncWithholdingCertificates extends Command
{
    protected $signature = 'tax:sync-certificates';

    protected $description = 'ออกหนังสือรับรอง 50 ทวิ ที่ตกหล่นหรือรอข้อมูลอยู่';

    public function handle(WithholdingCertificateService $certificates): int
    {
        $result = $certificates->sync();
        $this->info('สร้างใหม่ '.$result['created'].' ใบ · ออกเลขที่เพิ่ม '.$result['issued'].' ใบ');

        return self::SUCCESS;
    }
}
