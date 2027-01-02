<?php

namespace App\Console\Commands;

use App\Support\HiveLink;
use Illuminate\Console\Command;

/**
 * 🐝 ถามรังไทยพร้อมว่าเปิดสาธารณะแล้วหรือยัง (ปุ่มเข้ารังบนเว็บหลักอ่านค่านี้)
 */
class HiveStatusCommand extends Command
{
    protected $signature = 'hive:status';

    protected $description = 'อัปเดตสถานะเปิด/ปิดของรังไทยพร้อม';

    public function handle(): int
    {
        if (HiveLink::url() === '') {
            return self::SUCCESS;
        }

        try {
            $ok = HiveLink::refresh();
        } catch (\Throwable $e) {
            $ok = false;
        }
        $this->line($ok ? (HiveLink::isOpen() ? 'เปิดสาธารณะ' : 'ยังไม่เปิด') : 'ถามสถานะไม่ได้ ใช้ค่าเดิม');

        return self::SUCCESS;
    }
}
