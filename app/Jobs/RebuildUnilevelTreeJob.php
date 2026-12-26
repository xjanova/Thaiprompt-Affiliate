<?php

namespace App\Jobs;

use App\Models\MlmRebuildTask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * RebuildUnilevelTreeJob - Background job สำหรับ rebuild Unilevel tree
 *
 * ฟีเจอร์:
 * - ทำงานใน background (ไม่ block request)
 * - Retry อัตโนมัติเมื่อล้มเหลว
 * - Progress tracking ผ่าน MlmRebuildTask
 * - ทำงานต่อได้แม้หน้าเว็บปิด
 *
 * 🛑 ปิดใช้งานแล้ว — ดู handle()
 */
class RebuildUnilevelTreeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * จำนวนครั้งที่ retry เมื่อล้มเหลว
     */
    public int $tries = 3;

    /**
     * เวลาที่รอก่อน retry (วินาที)
     */
    public int $backoff = 60;

    /**
     * Timeout (วินาที) - 30 นาที
     */
    public int $timeout = 1800;

    protected int $taskId;

    /**
     * Create a new job instance.
     */
    public function __construct(int $taskId)
    {
        $this->taskId = $taskId;
    }

    /**
     * Execute the job.
     *
     * 🛑 ปิดใช้งานแล้ว (2026-12-18): การจัดเรียงผัง Unilevel ใหม่ไม่ตรงกับการวางตำแหน่งตอนสมัคร
     *    (ReferralShareService::enroll วางใต้ผู้แนะนำจริง) — รันแล้วผังผู้บริโภคเพี้ยน คอม PV ไปผิดคน
     *    job ที่ค้างอยู่ในคิวจะจบทันที และ task ที่ยังรอ/กำลังทำถูกทำเครื่องหมายยกเลิก
     */
    public function handle(): void
    {
        Log::warning('RebuildUnilevelTreeJob is disabled: tree rebuild does not match signup placement; job skipped', [
            'task_id' => $this->taskId,
        ]);

        // ปิด task ที่ค้าง (pending/running) ทั้งหมด — หน้าแอดมินจะได้ไม่แสดงว่ากำลังจัดเรียงอยู่
        MlmRebuildTask::query()
            ->whereIn('status', [MlmRebuildTask::STATUS_PENDING, MlmRebuildTask::STATUS_RUNNING])
            ->update([
                'status' => MlmRebuildTask::STATUS_CANCELLED,
                'completed_at' => now(),
                'lock_key' => null,
                'lock_expires_at' => null,
            ]);
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('RebuildUnilevelTreeJob failed with exception', [
            'task_id' => $this->taskId,
            'error' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString(),
        ]);

        $task = MlmRebuildTask::find($this->taskId);

        if ($task && $task->status === MlmRebuildTask::STATUS_RUNNING) {
            $task->markFailed($exception->getMessage(), [
                'exception_class' => get_class($exception),
                'trace' => $exception->getTraceAsString(),
            ]);
        }
    }

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return 'rebuild_unilevel_'.$this->taskId;
    }

    /**
     * Get the tags that should be assigned to the job.
     *
     * @return array<int, string>
     */
    public function tags(): array
    {
        return ['mlm', 'rebuild', 'unilevel', 'task:'.$this->taskId];
    }
}
