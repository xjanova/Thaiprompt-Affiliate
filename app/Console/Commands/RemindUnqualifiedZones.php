<?php

namespace App\Console\Commands;

use App\Services\ZoneManagerQualification;
use App\Services\ZoneQualificationReminder;
use Illuminate\Console\Command;

/**
 * เตือนผู้ถือเขตที่ยังไม่ผ่านเกณฑ์ก่อนหมดเวลา และแจ้งแอดมินเมื่อมีคนผ่านครบ (เจ้าของสั่ง 2027-01-02)
 */
class RemindUnqualifiedZones extends Command
{
    protected $signature = 'zones:remind-unqualified {--dry-run : แสดงข้อความที่จะส่ง แต่ไม่ส่งจริง (ดูได้แม้ยังปิดสวิตช์)}';

    protected $description = 'เตือนผู้ถือเขตที่ยังไม่ผ่านเกณฑ์ และแจ้งแอดมินเมื่อมีคนผ่านครบ';

    public function handle(ZoneQualificationReminder $reminder): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $passed = 0;
        foreach ($reminder->newlyPassed() as $userId => $item) {
            $this->line("#{$userId} {$item['name']}: ผ่านครบ → แจ้งแอดมิน");
            $passed += $dryRun || $reminder->tellAdmins($userId, $item) ? 1 : 0;
        }

        $sent = 0;
        if ($dryRun || ZoneManagerQualification::remindersOn()) {
            foreach ($reminder->dueReminders() as $userId => $message) {
                $this->line("#{$userId} {$message['title']}\n    {$message['body']}");
                $sent += $dryRun || $reminder->remind($userId, $message) ? 1 : 0;
            }
        }

        $this->info(($dryRun ? 'จะเตือน ' : 'เตือนแล้ว ').$sent.' คน · แจ้งแอดมินเรื่องผ่านครบ '.$passed.' คน'
            .(ZoneManagerQualification::remindersOn() ? '' : ' (สวิตช์เตือนผู้ถือเขตปิดอยู่)'));

        return self::SUCCESS;
    }
}
