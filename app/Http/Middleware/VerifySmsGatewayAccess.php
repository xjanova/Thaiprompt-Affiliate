<?php

namespace App\Http\Middleware;

use App\Models\SmsGatewaySubscription;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * ตรวจสอบสิทธิ์การเข้าถึง SMS Payment Gateway
 *
 * ใช้หลัง VerifySmsCheckerDevice middleware
 * - Admin devices (store_id = null) → ผ่านเสมอ
 * - Seller devices → เช็คสิทธิ์ของร้าน (cache 5 นาที) → 403 ถ้าไม่มีสิทธิ์
 */
class VerifySmsGatewayAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $device = $request->attributes->get('sms_checker_device');

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'Device authentication required',
            ], 401);
        }

        // Admin devices (store_id = null) → ผ่านเสมอ
        if ($device->isAdminDevice()) {
            return $next($request);
        }

        // Seller devices → เช็คสิทธิ์ของร้าน (cache 5 นาที เพื่อลด DB queries)
        $hasAccess = Cache::remember('sms_gateway_access:'.$device->store_id, 300, function () use ($device) {
            return SmsGatewaySubscription::storeHasAccess($device->store_id);
        });

        if (! $hasAccess) {
            return response()->json([
                'success' => false,
                'message' => 'ร้านนี้ยังไม่มีสิทธิ์ใช้ระบบรับชำระเงินตรง (SMS Gateway)',
                'error_code' => 'subscription_required',
            ], 403);
        }

        return $next($request);
    }
}
