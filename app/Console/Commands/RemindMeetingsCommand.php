<?php

namespace App\Console\Commands;

use App\Services\Meeting\MeetingReminders;
use Illuminate\Console\Command;

/** เตือนคนที่ถูกเชิญก่อนถึงเวลาประชุม 15 นาที */
class RemindMeetingsCommand extends Command
{
    protected $signature = 'meeting:remind';

    protected $description = 'ส่งแจ้งเตือนก่อนประชุม 15 นาที (ห้องละครั้งเดียว)';

    public function handle(MeetingReminders $reminders): int
    {
        $this->info('ส่งแล้ว '.$reminders->sendDue().' คน');

        return self::SUCCESS;
    }
}
