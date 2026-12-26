<?php

namespace App\Console\Commands;

use App\Services\AdminApp\WorkAlerts\WorkAlertEngine;
use App\Services\AdminApp\WorkAlerts\WorkAlertPusher;
use App\Support\SafeLog;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * 🔔 เตือนแอปแอดมินเมื่อมีงานใหม่ (ทุก 2 นาที — routes/console.php)
 *
 * - งานไหนดัง 1 นาที งานไหนแจ้งธรรมดา: WorkAlertCatalog · กติกาเตือน/ดังซ้ำ/หยุด: WorkAlertEngine · การส่ง: WorkAlertPusher
 * - ปิด FCM ในหลังบ้าน / ไม่มีไฟล์ credentials → จบเงียบ
 * - ตารางหรือคอลัมน์ยังไม่มี (โค้ดขึ้นก่อน migrate) → จบเงียบ รอบหน้าค่อยลองใหม่
 * - ไม่มีเครื่องลงทะเบียน → ล้างสถานะ (เครื่องแรกจะไม่โดนเตือนย้อนหลังทั้งกอง)
 */
class AdminAppPushAlerts extends Command
{
    protected $signature = 'admin-app:push-alerts {--dry : คำนวณ+แสดงผล ไม่ส่งจริง ไม่อัปเดตสถานะ ไม่ลบ token}';

    protected $description = 'เตือนแอปแอดมินเมื่อมีงานใหม่ (งานด่วนดัง 1 นาทีจนกว่าจะมีคนกดจัดการ)';

    /** ตารางไม่มี · คอลัมน์ไม่มี */
    private const NOT_MIGRATED = ['42S02', '42S22'];

    public function handle(WorkAlertPusher $pusher, WorkAlertEngine $engine): int
    {
        $dry = (bool) $this->option('dry');

        try {
            if (! $pusher->enabled()) {
                return self::SUCCESS;
            }

            $tokens = $pusher->tokens(prune: ! $dry);
            if ($tokens->isEmpty()) {
                if (! $dry) {
                    $engine->reset();
                }

                return self::SUCCESS;
            }

            $events = $engine->tick(dry: $dry);
        } catch (QueryException $e) {
            // error อื่นยังจบแบบไม่ล้ม แต่ log ไว้ (กันบั๊ก query ทำให้แจ้งเตือนหายเงียบตลอดกาล)
            if (! in_array((string) $e->getCode(), self::NOT_MIGRATED, true)) {
                Log::warning('admin-app:push-alerts: อ่านสถานะการเตือนไม่ได้ — ข้ามรอบนี้', [
                    'error' => SafeLog::exceptionMessage($e),
                ]);
            }

            return self::SUCCESS;
        }

        if ($events === []) {
            return self::SUCCESS;
        }

        if ($dry) {
            foreach ($events as $event) {
                $this->line("[dry] {$event['kind']} {$event['type']} ({$event['level']}): {$event['title']} — {$event['body']}");
            }

            return self::SUCCESS;
        }

        $result = $pusher->deliver($events, $tokens);
        $this->info("ส่ง {$result['sent']} · ล้มเหลว {$result['failed']} · ลบ token เสีย {$result['removed']}");

        return self::SUCCESS;
    }
}
