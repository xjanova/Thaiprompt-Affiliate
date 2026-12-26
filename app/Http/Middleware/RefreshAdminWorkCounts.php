<?php

namespace App\Http\Middleware;

use App\Services\AdminApp\WorkAlerts\WorkAlertEngine;
use App\Services\AdminApp\WorkAlerts\WorkAlertPusher;
use App\Services\AdminWorkQueueService;
use App\Support\SafeLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * แอดมินทำรายการแล้ว (อนุมัติ/ปฏิเสธ/ตอบ) → ล้างจำนวนงานค้างที่แคชไว้ ก่อนส่งคำตอบกลับ
 * และหลังตอบแล้ว: ถ้ารายการนั้นคืองานที่มือถือแอดมินกำลังดังอยู่ → สั่งทุกเครื่องหยุด
 *
 * หุ้มทั้งกลุ่มหลังบ้าน (routes/web.php) และแอปแอดมิน (routes/admin_api.php) จุดเดียวครอบทุกคิว
 * — ไม่ต้องจำใส่ในแต่ละ controller และครอบจุดที่เปลี่ยนสถานะด้วย query ตรงๆ (event ของ model ไม่ยิง)
 */
class RefreshAdminWorkCounts
{
    public function __construct(
        private readonly AdminWorkQueueService $queues,
        private readonly WorkAlertEngine $alerts,
        private readonly WorkAlertPusher $pusher,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe()) {
            $this->queues->forgetBadges();
        }

        return $response;
    }

    /**
     * ทำงานหลังส่งคำตอบแล้ว — ไม่มีการเตือนเปิดอยู่ = คิวรีเดียวจบ · พังต้องไม่กระทบรายการที่ทำสำเร็จไปแล้ว
     */
    public function terminate(Request $request, Response $response): void
    {
        if ($request->isMethodSafe() || $response->getStatusCode() >= 400) {
            return;
        }

        try {
            $admin = $request->user();
            $events = $admin ? $this->alerts->settleAfterAdminAction($admin) : [];

            if ($events !== [] && $this->pusher->enabled()) {
                $this->pusher->deliver($events);
            }
        } catch (\Throwable $e) {
            Log::warning('AdminApp: หยุดเสียงเตือนหลังแอดมินทำรายการไม่สำเร็จ', ['error' => SafeLog::exceptionMessage($e)]);
        }
    }
}
