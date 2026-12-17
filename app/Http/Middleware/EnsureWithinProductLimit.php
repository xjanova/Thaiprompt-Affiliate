<?php

namespace App\Http\Middleware;

use App\Services\Seller\ProductLimitGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * หน้าเว็บผู้ขาย: เปิดฟอร์ม/บันทึก "สินค้าใหม่" ได้เมื่อยังไม่เกินจำนวนสินค้าตามแพ็กเกจร้าน
 * (แอปเช็คใน SellerProductApiController::store ด้วยกติกาเดียวกัน — ProductLimitGuard)
 */
class EnsureWithinProductLimit
{
    public function __construct(private readonly ProductLimitGuard $guard) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $blocked = $user ? $this->guard->check($user) : null;

        if ($blocked === null) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'code' => 'PRODUCT_LIMIT_REACHED',
                'message' => $blocked['message'],
                'data' => ['limit' => $blocked['limit'], 'count' => $blocked['count']],
            ], 422);
        }

        return redirect()->route('seller.products.index')->with('error', $blocked['message']);
    }
}
