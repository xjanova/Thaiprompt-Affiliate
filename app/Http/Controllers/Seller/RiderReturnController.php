<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\RiderJobException;
use App\Http\Controllers\Controller;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\RiderJob;
use App\Services\Rider\FailureReviewService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 📦 ร้านยืนยันว่าได้ของคืนหลังไรเดอร์ส่งไม่สำเร็จ (2026-12-27) — ร้านทำได้เฉพาะออเดอร์ของตัวเอง
 */
class RiderReturnController extends Controller
{
    public function __construct(private readonly FailureReviewService $reviews) {}

    public function shop(Request $request, int $orderId): RedirectResponse
    {
        return $this->store($request, Order::forSeller((int) $request->user()->id)->findOrFail($orderId));
    }

    public function freshMarket(Request $request, int $orderId): RedirectResponse
    {
        $seller = FreshMarketSeller::where('user_id', $request->user()->id)->firstOrFail();

        return $this->store($request, FreshMarketOrder::where('seller_id', $seller->id)->findOrFail($orderId));
    }

    private function store(Request $request, Model $order): RedirectResponse
    {
        $data = $request->validate([
            'job_id' => 'required|integer',
            'return_status' => 'required|in:'.implode(',', array_keys(FailureReviewService::RETURN_LABELS)),
            'return_note' => 'nullable|required_if:return_status,problem|string|max:500',
        ], [
            'return_status.*' => 'กรุณาเลือกว่าได้ของคืนหรือไม่',
            'return_note.required_if' => 'กรุณาเล่าว่าของหายหรือเสียหายอย่างไร',
            'return_note.max' => 'รายละเอียดยาวเกินไป (ไม่เกิน 500 ตัวอักษร)',
        ]);

        $job = RiderJob::forSource($order)->findOrFail((int) $data['job_id']);

        try {
            $this->reviews->confirmReturn($job, $request->user(), $data['return_status'], $data['return_note'] ?? null);
        } catch (RiderJobException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'บันทึกเรื่องของคืนแล้ว');
    }
}
