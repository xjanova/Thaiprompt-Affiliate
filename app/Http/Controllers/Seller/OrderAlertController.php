<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Services\VoiceAlerts\SellerWebAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * เรื่องที่ต้องส่งเสียงบนหน้าเว็บร้าน (คอมโพเนนต์ <x-seller.order-alert> ถามทุก 20 วินาที)
 */
class OrderAlertController extends Controller
{
    /**
     * GET /taladsod/seller/order-alerts — เฉพาะของผู้ใช้ที่ล็อกอิน (ทั้งร้านค้าและร้านอาหารของเขา)
     */
    public function index(Request $request, SellerWebAlertService $alerts): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ['alerts' => $alerts->forUser($request->user())],
        ])->header('Cache-Control', 'no-store');
    }
}
