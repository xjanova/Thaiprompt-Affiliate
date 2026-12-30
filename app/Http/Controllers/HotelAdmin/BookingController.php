<?php

namespace App\Http\Controllers\HotelAdmin;

use App\Http\Controllers\Controller;
use App\Models\HotelBooking;
use App\Services\Analytics\HotelAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * รายการจองของโรงแรมที่ดูแลอยู่ (ดูอย่างเดียว การยืนยันและยกเลิกทำที่ระบบจองและฝั่งแอดมิน)
 */
class BookingController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $status = is_string($status) && isset(HotelAnalytics::STATUSES[$status]) ? $status : null;
        $search = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 60)) : '';
        $mine = fn () => HotelBooking::where('hotel_id', Auth::user()->managed_hotel_id);

        return view('hotel-admin.bookings.index', [
            'status' => $status,
            'search' => $search,
            'counts' => $mine()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'bookings' => $mine()->with('roomType:id,name')
                ->when($status, fn ($q) => $q->where('status', $status))
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('booking_number', 'like', "%{$search}%")->orWhere('guest_name', 'like', "%{$search}%")))
                ->orderByDesc('check_in_date')->orderByDesc('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function show(int $id)
    {
        return view('hotel-admin.bookings.show', [
            'booking' => HotelBooking::with('roomType:id,name')->where('hotel_id', Auth::user()->managed_hotel_id)->findOrFail($id),
        ]);
    }
}
