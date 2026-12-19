<?php

namespace App\Console\Commands;

use App\Services\Moderation\PartyModerationService;
use Illuminate\Console\Command;

/**
 * ปลดแบนบทบาท (party_bans) ที่หมดเวลาแล้ว — ไรเดอร์ที่ถูกระงับจากแบนนี้จะถูกยกเลิกระงับด้วย
 *
 * Usage: php artisan moderation:lift-expired-bans [--limit=200]
 */
class ModerationLiftExpiredBansCommand extends Command
{
    protected $signature = 'moderation:lift-expired-bans {--limit=200 : จำนวนสูงสุดต่อรอบ}';

    protected $description = 'ปลดแบนผู้ซื้อ/ร้าน/ไรเดอร์ที่ครบกำหนดแล้ว';

    public function handle(PartyModerationService $moderation): int
    {
        $lifted = $moderation->liftExpiredBans(max(1, (int) $this->option('limit')));

        $this->info("lifted={$lifted}");

        return self::SUCCESS;
    }
}
