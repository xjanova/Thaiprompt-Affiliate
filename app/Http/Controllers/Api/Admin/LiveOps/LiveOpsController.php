<?php

namespace App\Http\Controllers\Api\Admin\LiveOps;

use App\Http\Controllers\Controller;
use App\Services\AdminApp\LiveOps\LiveOpsDetail;
use App\Services\AdminApp\LiveOps\LiveOpsSnapshot;
use App\Support\SafeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 🛰️ Admin API: ศูนย์ปฏิบัติการสด (Warroom /live + แอปแอดมิน) — แผนที่ไรเดอร์/ร้าน/งานส่งของแบบเกือบเรียลไทม์
 *
 * ยังไม่มี broadcasting → จอ poll ภาพรวมราคาถูกทุก 3–5 วินาที (cache ใช้ร่วมทุกแอดมิน · TTL ใน config/live_ops.php)
 * สัญญา JSON: docs/ADMIN_APP_API.md หัวข้อ 10 · อ่านอย่างเดียวทั้งหมด
 */
class LiveOpsController extends Controller
{
    /** cache ภาพรวม (ทุกแอดมินเห็นชุดเดียวกัน) — เปลี่ยนรูป payload ให้เปลี่ยนเลขเวอร์ชันท้ายกุญแจ */
    public const CACHE_KEY = 'admin_app:live_ops:snapshot:v1';

    /**
     * GET /api/admin/live-ops/snapshot
     */
    public function snapshot(LiveOpsSnapshot $builder): JsonResponse
    {
        try {
            $ttl = max(1, (int) config('live_ops.snapshot_ttl_seconds', 4));
            $payload = Cache::remember(self::CACHE_KEY, $ttl, fn () => $builder->build());
        } catch (\Throwable $e) {
            return $this->failure('snapshot', $e);
        }

        // เวลาของ "คำตอบนี้" + อายุงาน — ข้อมูลอื่นเก่าได้ไม่เกิน TTL (ดู computed_at)
        return response()->json(['success' => true, 'data' => LiveOpsSnapshot::refreshClock($payload, now())]);
    }

    /**
     * GET /api/admin/live-ops/jobs/{id}
     */
    public function job(int $job, LiveOpsDetail $detail): JsonResponse
    {
        try {
            $data = $detail->job($job);
        } catch (\Throwable $e) {
            return $this->failure('job', $e, ['job_id' => $job]);
        }

        if ($data === null) {
            return response()->json(['success' => false, 'message' => 'ไม่พบงานไรเดอร์นี้', 'error_code' => 'NOT_FOUND'], 404);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * GET /api/admin/live-ops/riders/{id}
     */
    public function rider(int $rider, LiveOpsDetail $detail): JsonResponse
    {
        try {
            $data = $detail->rider($rider);
        } catch (\Throwable $e) {
            return $this->failure('rider', $e, ['rider_id' => $rider]);
        }

        if ($data === null) {
            return response()->json(['success' => false, 'message' => 'ไม่พบไรเดอร์นี้', 'error_code' => 'NOT_FOUND'], 404);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * ข้อผิดพลาดที่ไม่คาดคิด → log (ปิดความลับแล้ว) + ข้อความไทย ไม่หลุดข้อความ exception ดิบ
     *
     * @param  array<string, mixed>  $context
     */
    private function failure(string $action, \Throwable $e, array $context = []): JsonResponse
    {
        Log::error('LiveOps API: '.$action.' failed', array_merge($context, [
            'error' => SafeLog::exceptionMessage($e),
            'file' => $e->getFile().':'.$e->getLine(),
        ]));

        return response()->json([
            'success' => false,
            'message' => 'โหลดข้อมูลศูนย์ปฏิบัติการไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            'error_code' => 'SERVER_ERROR',
        ], 500);
    }
}
