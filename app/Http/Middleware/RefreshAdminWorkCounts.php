<?php

namespace App\Http\Middleware;

use App\Services\AdminWorkQueueService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * แอดมินทำรายการแล้ว (อนุมัติ/ปฏิเสธ/ตอบ) → ล้างจำนวนงานค้างที่แคชไว้ ก่อนส่งคำตอบกลับ
 *
 * หุ้มทั้งกลุ่มหลังบ้าน (routes/web.php) และแอปแอดมิน (routes/admin_api.php) จุดเดียวครอบทุกคิว
 * — ไม่ต้องจำใส่ในแต่ละ controller และครอบจุดที่เปลี่ยนสถานะด้วย query ตรงๆ (event ของ model ไม่ยิง)
 */
class RefreshAdminWorkCounts
{
    public function __construct(private readonly AdminWorkQueueService $queues) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe()) {
            $this->queues->forgetBadges();
        }

        return $response;
    }
}
