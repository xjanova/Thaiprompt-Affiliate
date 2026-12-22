<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\HotelBooking;
use App\Models\RoomType;
use App\Models\User;
use App\Services\HotelBookingService;
use App\Support\AdminErrorText;
use Carbon\Carbon;
use Illuminate\Http\Request;

class HotelBookingManagementController extends Controller
{
    protected $bookingService;

    public function __construct(HotelBookingService $bookingService)
    {
        $this->middleware(['auth', 'role:admin']);
        $this->bookingService = $bookingService;
    }

    /**
     * Display bookings list
     */
    public function index(Request $request)
    {
        $query = HotelBooking::with(['hotel', 'roomType', 'user']);

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('booking_number', 'LIKE', "%{$search}%")
                    ->orWhere('guest_name', 'LIKE', "%{$search}%")
                    ->orWhere('guest_email', 'LIKE', "%{$search}%")
                    ->orWhere('guest_phone', 'LIKE', "%{$search}%");
            });
        }

        // Filter by status
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Filter by hotel
        if ($request->filled('hotel_id')) {
            $query->where('hotel_id', $request->hotel_id);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->where('check_in_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('check_out_date', '<=', $request->date_to);
        }

        // Filter by payment status
        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        $bookings = $query->orderBy('created_at', 'DESC')->paginate(20)->withQueryString();

        $hotels = Hotel::active()->get();

        $stats = [
            'total' => HotelBooking::count(),
            'pending' => HotelBooking::where('status', 'pending')->count(),
            'confirmed' => HotelBooking::where('status', 'confirmed')->count(),
            'cancelled' => HotelBooking::where('status', 'cancelled')->count(),
            'total_revenue' => HotelBooking::where('payment_status', 'paid')->sum('total_amount'),
        ];

        // จำนวนต่อแท็บสถานะ
        $statusCounts = HotelBooking::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return view('admin.hotels.bookings.index', compact('bookings', 'hotels', 'stats', 'statusCounts'));
    }

    /**
     * Show booking details
     */
    public function show($id)
    {
        $booking = HotelBooking::with([
            'hotel',
            'roomType',
            'user',
            'mlmMember',
            'paymentTransaction',
            'review',
        ])->findOrFail($id);

        return view('admin.hotels.bookings.show', compact('booking'));
    }

    /**
     * Update booking status
     */
    public function updateStatus(Request $request, $id)
    {
        $booking = HotelBooking::findOrFail($id);

        $request->validate([
            'status' => 'required|in:pending,confirmed,checked_in,checked_out,cancelled,no_show,completed',
            'internal_notes' => 'nullable|string',
        ]);

        try {
            switch ($request->status) {
                case 'confirmed':
                    $this->bookingService->confirmBooking($booking);
                    break;

                case 'checked_in':
                    $this->bookingService->checkIn($booking);
                    break;

                case 'checked_out':
                    $this->bookingService->checkOut($booking);
                    break;

                case 'cancelled':
                    $refund = $this->bookingService->calculateRefund($booking);
                    $this->bookingService->cancelBooking(
                        $booking,
                        $request->input('cancellation_reason', 'Cancelled by admin'),
                        $refund
                    );
                    break;

                default:
                    $booking->update(['status' => $request->status]);
            }

            if ($request->has('internal_notes')) {
                $booking->update(['internal_notes' => $request->internal_notes]);
            }

            return back()->with('success', 'อัปเดตสถานะการจองแล้ว');
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Cancel booking
     */
    public function cancel(Request $request, $id)
    {
        $booking = HotelBooking::findOrFail($id);

        $request->validate([
            'reason' => 'required|string',
            'refund_amount' => 'nullable|numeric|min:0',
        ]);

        try {
            $refundAmount = $request->refund_amount ?? $this->bookingService->calculateRefund($booking);

            $this->bookingService->cancelBooking(
                $booking,
                $request->reason,
                $refundAmount
            );

            return back()->with('success', 'ยกเลิกการจองแล้ว');
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Create manual booking
     */
    public function create()
    {
        $hotels = Hotel::active()->get();
        $roomTypes = RoomType::active()->whereIn('hotel_id', $hotels->pluck('id'))->orderBy('name')->get();
        $users = User::orderBy('name')->get(['id', 'name', 'email']);

        return view('admin.hotels.bookings.create', compact('hotels', 'roomTypes', 'users'));
    }

    /**
     * Store manual booking
     */
    public function store(Request $request)
    {
        $request->validate([
            'hotel_id' => 'required|exists:hotels,id',
            'room_type_id' => 'required|exists:room_types,id',
            'user_id' => 'nullable|exists:users,id',
            'guest_name' => 'required|string',
            'guest_email' => 'required|email',
            'guest_phone' => 'required|string',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|after:check_in_date',
            'number_of_rooms' => 'required|integer|min:1',
            'number_of_adults' => 'required|integer|min:1',
            'number_of_children' => 'nullable|integer|min:0',
            'special_requests' => 'nullable|string',
            'status' => 'required|in:pending,confirmed',
            'payment_status' => 'required|in:pending,paid',
        ]);

        try {
            $data = $request->all();
            $data['booking_source'] = 'admin';

            $user = $request->user_id
                ? \App\Models\User::find($request->user_id)
                : auth()->user();

            $booking = $this->bookingService->createBooking($data, $user);

            if ($request->status === 'confirmed') {
                $this->bookingService->confirmBooking($booking);
            }

            return redirect()
                ->route('admin.hotels.bookings.show', $booking->id)
                ->with('success', 'สร้างการจองแล้ว');
        } catch (\Exception $e) {
            return back()
                ->withInput()
                ->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Export bookings
     */
    public function export(Request $request)
    {
        // TODO: Implement export functionality (CSV/Excel)
        return back()->with('info', 'ยังไม่รองรับการส่งออกข้อมูลการจองโรงแรม');
    }

    /**
     * Booking calendar view
     */
    public function calendar(Request $request)
    {
        $hotelId = $request->get('hotel_id');
        $month = (int) $request->get('month', Carbon::now()->month);
        $year = (int) $request->get('year', Carbon::now()->year);

        $query = HotelBooking::with(['hotel', 'roomType']);

        // ระบุเดือน = เฉพาะเดือนนั้น · ไม่ระบุ = ช่วงกว้างพอให้เลื่อนเดือนในปฏิทินได้
        if ($request->filled('month') || $request->filled('year')) {
            $query->whereMonth('check_in_date', $month)->whereYear('check_in_date', $year);
        } else {
            $query->whereBetween('check_in_date', [now()->subMonths(6)->startOfMonth(), now()->addMonths(12)->endOfMonth()]);
        }

        if ($hotelId) {
            $query->where('hotel_id', $hotelId);
        }

        // ส่งเฉพาะข้อมูลที่ปฏิทินใช้ (วันที่เป็น Y-m-d กันวันเลื่อนจากเขตเวลา)
        $bookings = $query->get()->map(fn ($b) => [
            'id' => $b->id,
            'booking_number' => $b->booking_number,
            'guest_name' => $b->guest_name,
            'hotel_name' => $b->hotel->name ?? '-',
            'room_type_name' => $b->roomType->name ?? '-',
            'check_in_date' => $b->check_in_date?->format('Y-m-d'),
            'check_out_date' => $b->check_out_date?->format('Y-m-d'),
            'status' => $b->status,
        ]);
        $hotels = Hotel::active()->get();

        $today = Carbon::today();
        $active = ['confirmed', 'checked_in', 'checked_out', 'completed'];
        $scoped = fn () => HotelBooking::query()->when($hotelId, fn ($q) => $q->where('hotel_id', $hotelId));
        $totalRooms = (int) \App\Models\RoomType::query()->when($hotelId, fn ($q) => $q->where('hotel_id', $hotelId))->sum('total_rooms');
        $occupiedRooms = (int) $scoped()->whereIn('status', $active)
            ->whereDate('check_in_date', '<=', $today)->whereDate('check_out_date', '>', $today)->sum('number_of_rooms');

        return view('admin.hotels.bookings.calendar', [
            'bookings' => $bookings,
            'hotels' => $hotels,
            'month' => $month,
            'year' => $year,
            'todayBookings' => $scoped()->whereDate('created_at', $today)->count(),
            'todayCheckIns' => $scoped()->whereIn('status', $active)->whereDate('check_in_date', $today)->count(),
            'todayCheckOuts' => $scoped()->whereIn('status', $active)->whereDate('check_out_date', $today)->count(),
            'occupancyRate' => $totalRooms > 0 ? min(100, round($occupiedRooms * 100 / $totalRooms)) : 0,
        ]);
    }

    public function analytics(Request $request)
    {
        // ค่าจากฟอร์มเป็นข้อความ — แปลงเป็น Carbon และนับวันสุดท้ายทั้งวัน
        $startDate = $request->filled('start_date') ? Carbon::parse($request->start_date)->startOfDay() : Carbon::now()->startOfMonth();
        $endDate = $request->filled('end_date') ? Carbon::parse($request->end_date)->endOfDay() : Carbon::now()->endOfMonth();
        $hotelId = $request->get('hotel_id');

        $query = HotelBooking::whereBetween('created_at', [$startDate, $endDate]);

        if ($hotelId) {
            $query->where('hotel_id', $hotelId);
        }

        $stats = [
            'total_bookings' => $query->count(),
            'confirmed_bookings' => (clone $query)->where('status', 'confirmed')->count(),
            'cancelled_bookings' => (clone $query)->where('status', 'cancelled')->count(),
            'pending' => (clone $query)->where('status', 'pending')->count(),
            'completed' => (clone $query)->whereIn('status', ['completed', 'checked_out'])->count(),
            'total_revenue' => (clone $query)->where('payment_status', 'paid')->sum('total_amount'),
            'average_booking_value' => (clone $query)->where('payment_status', 'paid')->avg('total_amount'),
        ];

        // Bookings by day
        $bookingsByDay = (clone $query)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count, SUM(total_amount) as revenue')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Top hotels
        $topHotels = HotelBooking::whereBetween('created_at', [$startDate, $endDate])
            ->when($hotelId, fn ($q) => $q->where('hotel_id', $hotelId))
            ->with('hotel')
            ->selectRaw('hotel_id, COUNT(*) as bookings, SUM(total_amount) as revenue')
            ->groupBy('hotel_id')
            ->orderBy('revenue', 'DESC')
            ->limit(10)
            ->get();

        $hotels = Hotel::active()->get();

        return view('admin.hotels.bookings.analytics', compact(
            'stats',
            'bookingsByDay',
            'topHotels',
            'hotels',
            'startDate',
            'endDate'
        ));
    }
}
