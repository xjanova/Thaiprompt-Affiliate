<?php

namespace App\Http\Controllers\HotelAdmin;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\HotelReview;
use App\Services\Analytics\HotelAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * หน้ารีวิวของโรงแรม: อ่านและตอบ (ลบหรือซ่อนรีวิวไม่ได้ เป็นสิทธิ์ของแอดมิน)
 */
class ReviewController extends Controller
{
    public function index(Request $request, HotelAnalytics $analytics)
    {
        $hotel = Hotel::findOrFail(Auth::user()->managed_hotel_id);
        $unanswered = $request->query('show') === 'unanswered';

        return view('hotel-admin.reviews.index', [
            'stats' => $analytics->reviews($hotel),
            'unanswered' => $unanswered,
            'reviews' => $hotel->reviews()->where('is_approved', true)
                ->when($unanswered, fn ($q) => $q->where(fn ($w) => $w->whereNull('hotel_response')->orWhere('hotel_response', '')))
                ->latest()->paginate(15)->withQueryString(),
        ]);
    }

    public function reply(Request $request, int $id)
    {
        $review = HotelReview::where('hotel_id', Auth::user()->managed_hotel_id)->where('is_approved', true)->findOrFail($id);
        $data = $request->validate(['response' => 'required|string|max:2000']);
        $review->update(['hotel_response' => $data['response'], 'hotel_response_date' => now()]);

        return back()->with('success', 'ตอบรีวิวของ '.$review->guest_name.' แล้ว');
    }
}
