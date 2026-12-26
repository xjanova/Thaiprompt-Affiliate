<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\RiderJobException;
use App\Http\Controllers\Controller;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Services\Moderation\ModerationException;
use App\Services\Rider\StoreRiderPickerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ไรเดอร์ของร้าน: เลือกไรเดอร์ตอนเรียก + คนโปรด + แบน (2026-12-19)
 *
 * ใช้ทั้งเว็บร้านค้า (session) และแอป (Sanctum) — ตอบ JSON รูปแบบเดียวกัน { success, data | message, code }
 * ร้านเห็น/เลือกได้เฉพาะออเดอร์ที่มีสินค้าของตัวเอง (Order::forSeller)
 */
class StoreRiderController extends Controller
{
    public function __construct(private readonly StoreRiderPickerService $picker) {}

    /**
     * หน้าจัดการไรเดอร์คนโปรด/ที่แบนของร้าน (เว็บ)
     */
    public function index(Request $request): View
    {
        return view('seller.riders.index', [
            'pageTitle' => 'ไรเดอร์ของร้าน',
            'favorites' => $this->picker->favoritesOf($request->user()),
            'banned' => $this->picker->bannedOf($request->user()),
        ]);
    }

    /**
     * รายชื่อไรเดอร์ให้เลือกสำหรับออเดอร์นี้ (ว่างใกล้ร้าน + คนโปรด)
     */
    public function candidates(Request $request, int $orderId): JsonResponse
    {
        $order = Order::forSeller((int) $request->user()->id)->findOrFail($orderId);

        try {
            return response()->json(['success' => true, 'data' => $this->picker->candidatesFor($order, $request->user())]);
        } catch (RiderJobException $e) {
            return $this->fail($e);
        }
    }

    /**
     * 🥬 (2026-12-20) รายชื่อไรเดอร์ให้ร้านตลาดไทยพร้อมเลือกสำหรับออเดอร์นี้ (เว็บ + แอป — เฉพาะออเดอร์ของร้านตัวเอง)
     */
    public function freshMarketCandidates(Request $request, int $orderId): JsonResponse
    {
        $seller = FreshMarketSeller::where('user_id', $request->user()->id)->first();
        $order = $seller ? FreshMarketOrder::where('seller_id', $seller->id)->find($orderId) : null;

        if (! $order) {
            return response()->json(['success' => false, 'code' => 'ORDER_NOT_FOUND', 'message' => 'ไม่พบออเดอร์'], 404);
        }

        try {
            return response()->json(['success' => true, 'data' => $this->picker->candidatesFor($order, $request->user())]);
        } catch (RiderJobException $e) {
            return $this->fail($e);
        }
    }

    /**
     * 🥬 (2026-12-20) หน้าจัดการไรเดอร์คนโปรด/ที่แบนของร้านตลาดไทยพร้อม (เว็บ — ธีมตลาดไทยพร้อม)
     */
    public function freshMarketIndex(Request $request): View
    {
        abort_unless(FreshMarketSeller::where('user_id', $request->user()->id)->exists(), 403);

        return view('seller.riders.index', [
            'pageTitle' => 'ไรเดอร์ของร้าน',
            'layout' => 'layouts.user-nova',
            'favUrl' => route('taladsod.seller.riders.favorite', ['riderId' => '__ID__']),
            'banUrl' => route('taladsod.seller.riders.ban', ['riderId' => '__ID__']),
            'favorites' => $this->picker->favoritesOf($request->user()),
            'banned' => $this->picker->bannedOf($request->user()),
        ]);
    }

    /**
     * รายการคนโปรด + ที่แบน (แอป)
     */
    public function lists(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => [
            'favorites' => $this->picker->favoritesOf($request->user()),
            'banned' => $this->picker->bannedOf($request->user()),
        ]]);
    }

    /**
     * เพิ่ม/เอาออกจากคนโปรด · body: { favorite: bool }
     */
    public function favorite(Request $request, int $riderId): JsonResponse
    {
        $data = $request->validate(['favorite' => 'required|boolean'], ['favorite.required' => 'กรุณาระบุว่าจะเพิ่มหรือเอาออก']);

        try {
            $on = $this->picker->setFavorite($request->user(), $riderId, (bool) $data['favorite']);
        } catch (RiderJobException $e) {
            return $this->fail($e);
        }

        return response()->json([
            'success' => true,
            'data' => ['rider_id' => $riderId, 'is_favorite' => $on],
            'message' => $on ? 'เพิ่มเป็นไรเดอร์คนโปรดแล้ว' : 'เอาออกจากไรเดอร์คนโปรดแล้ว',
        ]);
    }

    /**
     * แบน/เลิกแบนไรเดอร์ · body: { banned: bool, reason?: string }
     */
    public function ban(Request $request, int $riderId): JsonResponse
    {
        $data = $request->validate([
            'banned' => 'required|boolean',
            'reason' => 'nullable|string|max:255',
        ], [
            'banned.required' => 'กรุณาระบุว่าจะแบนหรือเลิกแบน',
            'reason.max' => 'เหตุผลต้องไม่เกิน 255 ตัวอักษร',
        ]);

        try {
            $on = $this->picker->setBanned($request->user(), $riderId, (bool) $data['banned'], $data['reason'] ?? null);
        } catch (RiderJobException $e) {
            return $this->fail($e);
        } catch (ModerationException $e) {
            // ระบบบล็อกกลางปฏิเสธ (แบนบัญชีตัวเอง / แบนครบเพดาน) → ตอบเป็นข้อความ ไม่ใช่ 500
            return $e->toJsonResponse();
        }

        return response()->json([
            'success' => true,
            'data' => ['rider_id' => $riderId, 'is_banned' => $on],
            'message' => $on ? 'แบนไรเดอร์แล้ว ไรเดอร์คนนี้จะไม่ได้รับงานของร้านคุณ' : 'เลิกแบนไรเดอร์แล้ว',
        ]);
    }

    private function fail(RiderJobException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $e->errorCode,
            'message' => $e->getMessage(),
        ], $e->httpStatus >= 400 ? $e->httpStatus : 422);
    }
}
