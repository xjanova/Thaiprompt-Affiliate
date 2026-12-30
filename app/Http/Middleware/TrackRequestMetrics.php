<?php

namespace App\Http\Middleware;

use App\Services\Analytics\RequestWindow;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** นับคำขอและเวลาตอบกลับ ให้หน้าสุขภาพระบบ (อ่านผ่าน RequestWindow) */
class TrackRequestMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);
        $response = $next($request);

        try {
            RequestWindow::record($response->getStatusCode(), (microtime(true) - $startTime) * 1000);
        } catch (\Throwable $e) {
            // สถิติพังต้องไม่ทำให้หน้าเว็บพัง
            logger()->error('Failed to track request metrics: '.$e->getMessage());
        }

        return $response;
    }
}
