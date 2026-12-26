<?php

namespace App\Console\Commands;

use App\Models\LiveSession;
use App\Models\LiveViewer;
use App\Services\Live\CloudflareStreamService;
use App\Services\Live\LiveSessionService;
use App\Services\Live\LiveSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * งานรายวันของไลฟ์สด
 *
 * 1) ลบไฟล์อัดของไลฟ์ที่จบเกิน live.recording_keep_days วัน ออกจาก Cloudflare Stream (ค่าเก็บคิดตามนาทีที่เก็บ)
 *    Cloudflare ตั้งลบอัตโนมัติได้ต่ำสุด 30 วัน จึงต้องลบเอง · ลบวิดีโอครบแล้วจึงลบช่องรับภาพและบันทึก recording_purged_at
 * 2) ยกเลิกไลฟ์ที่ตั้งเวลาไว้แต่ไม่ได้เริ่ม (เลยนัด STALE_AFTER_SCHEDULE_HOURS ชม. หรือสร้างค้างไว้ STALE_UNSCHEDULED_DAYS วัน)
 * 3) ล้างแถวคนดูของไลฟ์ที่จบนานแล้ว (ตัวเลขสรุปอยู่ใน live_sessions แล้ว)
 */
class LivePurgeRecordingsCommand extends Command
{
    public const STALE_AFTER_SCHEDULE_HOURS = 24;

    public const STALE_UNSCHEDULED_DAYS = 7;

    public const VIEWER_ROWS_KEEP_DAYS = 7;

    protected $signature = 'live:purge-recordings {--limit=200 : จำนวนไลฟ์สูงสุดต่อรอบ} {--dry-run : แสดงรายการโดยไม่ลบ}';

    protected $description = 'ลบไฟล์อัดไลฟ์ที่เก็บเกินกำหนด และยกเลิกไลฟ์ที่ค้างไม่ได้เริ่ม';

    public function handle(LiveSettings $settings, CloudflareStreamService $cloudflare, LiveSessionService $sessions): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = max(1, (int) $this->option('limit'));

        $purged = $this->purgeRecordings($settings, $cloudflare, $limit, $dryRun);
        $cancelled = $this->cancelStale($sessions, $limit, $dryRun);
        $rows = $dryRun ? 0 : $this->pruneViewerRows();

        $this->info(($dryRun ? '[ทดลอง] ' : '')."ลบไฟล์อัด {$purged} ไลฟ์ · ยกเลิกไลฟ์ค้าง {$cancelled} รายการ · ล้างแถวคนดู {$rows} แถว");

        return self::SUCCESS;
    }

    private function purgeRecordings(LiveSettings $settings, CloudflareStreamService $cloudflare, int $limit, bool $dryRun): int
    {
        $due = LiveSession::whereIn('status', [LiveSession::STATUS_ENDED, LiveSession::STATUS_CANCELLED])
            ->whereNotNull('cf_input_uid')
            ->whereNull('recording_purged_at')
            ->where('ended_at', '<=', now()->subDays($settings->recordingKeepDays()))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($due->isEmpty()) {
            return 0;
        }

        if (! $cloudflare->isConfigured()) {
            $this->warn('ยังไม่ได้ตั้งค่า Cloudflare Stream — ข้ามการลบไฟล์อัด '.$due->count().' ไลฟ์');

            return 0;
        }

        $done = 0;
        foreach ($due as $session) {
            if ($dryRun) {
                $this->line("จะลบไฟล์อัดของไลฟ์ #{$session->id} (จบ {$session->ended_at})");
                $done++;

                continue;
            }

            try {
                $inputUid = (string) $session->cf_input_uid;
                $allDeleted = true;
                foreach ($cloudflare->listRecordingUids($inputUid) as $videoUid) {
                    $allDeleted = $cloudflare->deleteVideo($videoUid) && $allDeleted;
                }

                // ลบวิดีโอไม่ครบ = ยังไม่ปิดงาน รอบหน้าลองใหม่
                if ($allDeleted && $cloudflare->deleteLiveInput($inputUid)) {
                    $session->forceFill(['recording_purged_at' => now()])->save();
                    $done++;
                }
            } catch (\Throwable $e) {
                Log::warning('live:purge-recordings failed', ['live_session_id' => $session->id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    private function cancelStale(LiveSessionService $sessions, int $limit, bool $dryRun): int
    {
        $stale = LiveSession::where('status', LiveSession::STATUS_SCHEDULED)
            ->where(function ($q) {
                $q->where('scheduled_at', '<=', now()->subHours(self::STALE_AFTER_SCHEDULE_HOURS))
                    ->orWhere(function ($q) {
                        $q->whereNull('scheduled_at')->where('created_at', '<=', now()->subDays(self::STALE_UNSCHEDULED_DAYS));
                    });
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $done = 0;
        foreach ($stale as $session) {
            if ($dryRun) {
                $this->line("จะยกเลิกไลฟ์ค้าง #{$session->id}");
                $done++;

                continue;
            }

            try {
                $sessions->end($session, 'stale');
                $done++;
            } catch (\Throwable $e) {
                Log::warning('live:purge-recordings cancel stale failed', ['live_session_id' => $session->id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    private function pruneViewerRows(): int
    {
        $ids = LiveSession::whereIn('status', [LiveSession::STATUS_ENDED, LiveSession::STATUS_CANCELLED])
            ->where('ended_at', '<=', now()->subDays(self::VIEWER_ROWS_KEEP_DAYS))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('live_viewers')->whereColumn('live_viewers.live_session_id', 'live_sessions.id'))
            ->limit(500)
            ->pluck('id');

        return $ids->isEmpty() ? 0 : LiveViewer::whereIn('live_session_id', $ids)->delete();
    }
}
