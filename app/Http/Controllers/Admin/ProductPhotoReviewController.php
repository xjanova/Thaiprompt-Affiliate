<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FreshMarketListing;
use App\Models\Product;
use App\Models\ProductPhotoReview;
use App\Services\ProductSafety\ProductPhotoReviewService;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * คิวรูปสินค้าที่ AI ไม่ให้ผ่านแต่ร้านยืนยันใช้ (ร้าน e-commerce + ตลาดไทยพร้อม)
 */
class ProductPhotoReviewController extends Controller
{
    private const STATUSES = [ProductPhotoReview::PENDING, ProductPhotoReview::APPROVED, ProductPhotoReview::REJECTED];

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : ProductPhotoReview::PENDING;

        $reviews = ProductPhotoReview::query()
            ->where('status', $status)
            // สินค้าที่ร้านลบไปแล้วไม่ต้องตัดสิน
            ->when($status === ProductPhotoReview::PENDING, fn ($q) => $q->whereHasMorph('reviewable', [Product::class, FreshMarketListing::class]))
            ->with(['user:id,name', 'reviewer:id,name', 'reviewable' => fn (MorphTo $morph) => $morph->morphWith([
                Product::class => ['store:id,store_name'],
                FreshMarketListing::class => ['seller:id,shop_name'],
            ])])
            ->when($status === ProductPhotoReview::PENDING, fn ($q) => $q->oldest('id'), fn ($q) => $q->latest('reviewed_at'))
            ->paginate(20)
            ->withQueryString();

        return view('admin.ecommerce.photo-reviews.index', compact('reviews', 'status'));
    }

    public function approve(Request $request, ProductPhotoReview $review, ProductPhotoReviewService $service): RedirectResponse
    {
        $data = $request->validate(['seen' => 'required|string|size:40']);

        return $this->reply($service->approve($review, $request->user(), $data['seen']), 'อนุมัติรูปแล้ว สินค้ากลับมาขายได้');
    }

    public function reject(Request $request, ProductPhotoReview $review, ProductPhotoReviewService $service): RedirectResponse
    {
        $data = $request->validate([
            'seen' => 'required|string|size:40',
            'note' => 'required|string|max:300',
        ], ['note.required' => 'กรุณาบอกเหตุผลให้ร้านรู้ว่าต้องแก้อะไร']);

        return $this->reply($service->reject($review, $request->user(), $data['note'], $data['seen']), 'ไม่อนุมัติรูปแล้ว และแจ้งร้านเรียบร้อย');
    }

    private function reply(bool $done, string $message): RedirectResponse
    {
        return $done
            ? back()->with('success', $message)
            : back()->with('error', 'รายการนี้ตัดสินไปแล้ว หรือร้านเพิ่งเปลี่ยนรูป กรุณาดูรายการล่าสุด');
    }
}
