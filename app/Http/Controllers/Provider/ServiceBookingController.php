<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Concerns\HandlesServiceCalls;
use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use App\Services\ServiceBookingService;
use App\Services\ServiceTrades\BookingIntakePresenter;
use Illuminate\Http\Request;

/**
 * ServiceBookingController - จัดการงาน (Provider)
 *
 * รับงาน, ปฏิเสธงาน, อัพเดทสถานะ, tracking
 */
class ServiceBookingController extends Controller
{
    use HandlesServiceCalls;

    public function __construct(
        protected ServiceBookingService $bookingService,
        protected BookingIntakePresenter $intakePresenter
    ) {}

    /**
     * รายการงานทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        $query = ServiceBooking::where('provider_id', $provider->id)
            ->with(['service', 'category', 'user', 'locations']);

        // กรองตามสถานะ
        if ($request->filled('status')) {
            $query->status($request->status);
        }

        $bookings = $query->latest()->paginate(15);

        // สถิติ
        $stats = [
            'total' => $provider->total_bookings,
            'waiting' => ServiceBooking::where('provider_id', $provider->id)
                ->where('status', 'waiting_provider')
                ->count(),
            'accepted' => ServiceBooking::where('provider_id', $provider->id)
                ->where('status', 'provider_accepted')
                ->count(),
            'in_progress' => ServiceBooking::where('provider_id', $provider->id)
                ->whereIn('status', ['provider_on_way', 'in_progress'])
                ->count(),
            'completed' => ServiceBooking::where('provider_id', $provider->id)
                ->where('status', 'completed')
                ->count(),
        ];

        return view('provider.bookings.index', [
            'bookings' => $bookings,
            'stats' => $stats,
            'provider' => $provider,
            'pageTitle' => 'งานของฉัน',
        ]);
    }

    /**
     * งานใหม่ที่รอการตอบกลับ
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function pending()
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        $pendingBookings = ServiceBooking::where('provider_id', $provider->id)
            ->whereIn('status', ['notifying_provider', 'waiting_provider'])
            ->with(['service', 'category', 'user', 'locations'])
            ->latest('provider_notified_at')
            ->get();

        return view('provider.bookings.pending', [
            'bookings' => $pendingBookings,
            'jobs' => $pendingBookings->mapWithKeys(fn (ServiceBooking $b) => [$b->id => $this->intakePresenter->present($b, BookingIntakePresenter::PROVIDER)]),
            'provider' => $provider,
            'pageTitle' => 'งานใหม่',
        ]);
    }

    /**
     * รายละเอียดงาน
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function show(ServiceBooking $booking)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        // ตรวจสอบว่าเป็นงานของ provider นี้
        if ((int) $booking->provider_id !== (int) $provider->id) {
            abort(403);
        }

        // ทำเครื่องหมายว่าดูแล้ว
        if (! $booking->provider_viewed_at) {
            $booking->markAsViewed();
        }

        $booking->load([
            'service',
            'category',
            'user',
            'items',
            'locations',
        ]);

        return view('provider.bookings.show', [
            'booking' => $booking,
            'job' => $this->intakePresenter->present($booking, BookingIntakePresenter::PROVIDER),
            // ก่อนรับงานเห็นแค่ย่าน ชื่อ/เบอร์/ที่อยู่เต็มเปิดหลังรับงาน (กติกาเดียวกับแอป)
            'opened' => $this->intakePresenter->providerSeesAll($booking),
            'provider' => $provider,
            'pageTitle' => 'งาน #'.$booking->booking_number,
        ]);
    }

    /**
     * รับงาน
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function accept(Request $request, ServiceBooking $booking)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        // ตรวจสอบว่าเป็นงานของ provider นี้
        if ((int) $booking->provider_id !== (int) $provider->id) {
            abort(403);
        }

        $validated = $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $this->bookingService->acceptBooking($booking, $validated['notes'] ?? null, (int) $provider->id);

            return redirect()
                ->route('provider.bookings.show', $booking)
                ->with('success', $booking->isCallFee() ? 'รับงานแล้ว โทรคุยรายละเอียด ราคา และเวลากับลูกค้าได้เลย' : 'รับงานสำเร็จ! กรุณาเดินทางไปยังสถานที่ให้บริการ');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * ปฏิเสธงาน
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function reject(Request $request, ServiceBooking $booking)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        // ตรวจสอบว่าเป็นงานของ provider นี้
        if ((int) $booking->provider_id !== (int) $provider->id) {
            abort(403);
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $this->bookingService->rejectBooking($booking, $validated['reason'], (int) $provider->id);

            return redirect()
                ->route('provider.bookings.index')
                ->with('info', 'ปฏิเสธงานแล้ว');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * คืนงานที่รับไว้ (ไปไม่ได้) → ระบบหาคนใหม่ให้ลูกค้า
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function withdraw(Request $request, ServiceBooking $booking)
    {
        $provider = $this->ownerOrFail($booking);
        $validated = $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'กรุณาบอกเหตุผลสั้น ๆ']);

        try {
            $this->bookingService->withdrawBooking($booking, $validated['reason'], (int) $provider->id);
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('provider.bookings.index')->with('success', 'คืนงานแล้ว ระบบกำลังหาคนใหม่ให้ลูกค้า');
    }

    /**
     * ส่งสรุปราคา/เวลาที่คุยกันได้ ให้ลูกค้ายืนยัน
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function proposeAgreement(Request $request, ServiceBooking $booking)
    {
        $this->ownerOrFail($booking);
        $terms = $this->validateAgreement($request);

        try {
            $this->bookingService->proposeAgreement($booking, BookingIntakePresenter::PROVIDER, $terms);
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'ส่งให้ลูกค้ายืนยันแล้ว');
    }

    /**
     * ตอบข้อเสนอราคา/เวลาของลูกค้า
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function respondAgreement(Request $request, ServiceBooking $booking)
    {
        $this->ownerOrFail($booking);
        $validated = $request->validate(['accept' => 'required|boolean', 'proposed_at' => 'nullable|string|max:40']);

        try {
            $this->bookingService->respondAgreement($booking, BookingIntakePresenter::PROVIDER, (bool) $validated['accept'], $validated['proposed_at'] ?? null);
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', $validated['accept'] ? 'ตกลงแล้ว' : 'บอกลูกค้าแล้วว่าขอคุยเพิ่ม โทรหรือแชตต่อได้เลย');
    }

    /** งานของผู้ให้บริการที่ล็อกอินอยู่เท่านั้น */
    private function ownerOrFail(ServiceBooking $booking): ServiceProvider
    {
        $provider = $this->getCurrentProvider();
        abort_unless($provider && (int) $booking->provider_id === (int) $provider->id, 403);

        return $provider;
    }

    /**
     * เริ่มเดินทาง
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function startJourney(ServiceBooking $booking)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        if ((int) $booking->provider_id !== (int) $provider->id) {
            abort(403);
        }

        try {
            $this->bookingService->startJourney($booking);

            return redirect()
                ->back()
                ->with('success', 'เริ่มเดินทางแล้ว ลูกค้าได้รับแจ้งเตือนแล้ว');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * เริ่มให้บริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function startService(ServiceBooking $booking)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        if ((int) $booking->provider_id !== (int) $provider->id) {
            abort(403);
        }

        try {
            $this->bookingService->startService($booking);

            return redirect()
                ->back()
                ->with('success', 'เริ่มให้บริการแล้ว');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * เสร็จสิ้นบริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function complete(ServiceBooking $booking)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        if ((int) $booking->provider_id !== (int) $provider->id) {
            abort(403);
        }

        try {
            $this->bookingService->completeService($booking);

            return redirect()
                ->route('provider.bookings.show', $booking)
                ->with('success', $booking->isCallFee() ? 'จบงานแล้ว รับค่างานจากลูกค้าโดยตรงได้เลย' : 'เสร็จสิ้นบริการ! เงินจะเข้าบัญชีของคุณในไม่ช้า');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * อัพเดทตำแหน่ง GPS
     *
     * รองรับทั้ง Mobile App และ Web Browser GPS
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateLocation(Request $request, ServiceBooking $booking)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน',
            ], 403);
        }

        if ((int) $booking->provider_id !== (int) $provider->id) {
            abort(403);
        }

        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'source' => 'nullable|in:gps,network,web_browser,mobile_app',
        ]);

        $this->bookingService->updateProviderLocation(
            $booking,
            $validated['latitude'],
            $validated['longitude']
        );

        // บันทึก log ถ้ามาจาก Web Browser (สำหรับ Anti-Abuse tracking)
        if (isset($validated['source']) && $validated['source'] === 'web_browser') {
            try {
                $antiAbuseService = app(\App\Services\AntiAbuseService::class);
                $antiAbuseService->logLocation($booking, 'provider', [
                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'accuracy' => $validated['accuracy'] ?? null,
                    'source' => 'web_browser',
                ]);
            } catch (\Exception $e) {
                // ไม่ block การอัพเดทตำแหน่ง แม้ log ล้มเหลว
                \Log::warning('Failed to log provider web GPS location', [
                    'booking_id' => $booking->id,
                    'provider_id' => $provider->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'อัพเดทตำแหน่งสำเร็จ',
        ]);
    }

    /**
     * เปลี่ยนสถานะพร้อมรับงาน
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleAvailability(Request $request)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน',
            ], 403);
        }

        if ($provider->isAvailable()) {
            $provider->setOffline();
            $message = 'ตั้งสถานะเป็นออฟไลน์แล้ว';
        } else {
            $provider->setAvailable();
            $message = 'ตั้งสถานะเป็นพร้อมรับงานแล้ว';
        }

        return response()->json([
            'success' => true,
            'status' => $provider->status,
            'message' => $message,
        ]);
    }

    /**
     * แสดงรายได้ของ Provider
     *
     * @return \Illuminate\View\View
     */
    public function earnings(Request $request)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        // ช่วงเวลาเริ่มต้น: 30 วันย้อนหลัง
        $startDate = $request->get('start_date', now()->subDays(30)->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->format('Y-m-d'));

        // รายได้รวม
        $totalEarnings = ServiceBooking::where('provider_id', $provider->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$startDate, $endDate.' 23:59:59'])
            ->sum('provider_earnings');

        // รายได้รายวัน
        $dailyEarnings = ServiceBooking::selectRaw('DATE(completed_at) as date, SUM(provider_earnings) as total, COUNT(*) as jobs')
            ->where('provider_id', $provider->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$startDate, $endDate.' 23:59:59'])
            ->groupBy('date')
            ->orderBy('date', 'desc')
            ->get();

        // รายการงานที่เสร็จสิ้น
        $completedBookings = ServiceBooking::where('provider_id', $provider->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$startDate, $endDate.' 23:59:59'])
            ->with('service')
            ->latest('completed_at')
            ->paginate(20);

        // สถิติรายเดือน
        $monthlyStats = ServiceBooking::selectRaw('YEAR(completed_at) as year, MONTH(completed_at) as month, SUM(provider_earnings) as total, COUNT(*) as jobs')
            ->where('provider_id', $provider->id)
            ->where('status', 'completed')
            ->whereYear('completed_at', now()->year)
            ->groupBy('year', 'month')
            ->orderBy('month')
            ->get();

        return view('provider.earnings.index', [
            'provider' => $provider,
            'totalEarnings' => $totalEarnings,
            'dailyEarnings' => $dailyEarnings,
            'completedBookings' => $completedBookings,
            'monthlyStats' => $monthlyStats,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'pageTitle' => 'รายได้ของฉัน',
        ]);
    }

    /**
     * Export รายได้
     *
     * @return \Illuminate\Http\Response
     */
    public function exportEarnings(Request $request)
    {
        // TODO: Implement export to Excel/PDF
        return redirect()->back()->with('info', 'ฟีเจอร์ export กำลังพัฒนา');
    }

    /**
     * แสดงสถิติและรีวิวของ Provider
     *
     * @return \Illuminate\View\View
     */
    public function stats(Request $request)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        // สถิติภาพรวม
        $stats = [
            'total_bookings' => $provider->total_bookings,
            'completed_bookings' => ServiceBooking::where('provider_id', $provider->id)
                ->where('status', 'completed')
                ->count(),
            'cancelled_bookings' => ServiceBooking::where('provider_id', $provider->id)
                ->where('status', 'cancelled')
                ->count(),
            'total_earnings' => $provider->total_earnings ?? 0,
            'average_rating' => $provider->average_rating ?? 0,
            'total_reviews' => $provider->total_reviews ?? 0,
            'acceptance_rate' => $provider->acceptance_rate ?? 0,
            'completion_rate' => $provider->completion_rate ?? 0,
        ];

        // รีวิวล่าสุด
        $reviews = ServiceBooking::where('provider_id', $provider->id)
            ->whereNotNull('rating')
            ->with(['user', 'service'])
            ->latest('rated_at')
            ->paginate(10);

        // การกระจายคะแนน
        $ratingDistribution = ServiceBooking::selectRaw('rating, COUNT(*) as count')
            ->where('provider_id', $provider->id)
            ->whereNotNull('rating')
            ->groupBy('rating')
            ->orderBy('rating', 'desc')
            ->get()
            ->pluck('count', 'rating')
            ->toArray();

        return view('provider.stats.index', [
            'provider' => $provider,
            'stats' => $stats,
            'reviews' => $reviews,
            'ratingDistribution' => $ratingDistribution,
            'pageTitle' => 'สถิติและรีวิว',
        ]);
    }

    /**
     * หน้า Live Tracking - ดูตำแหน่งลูกค้าและเส้นทาง
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function track(ServiceBooking $booking)
    {
        $provider = $this->getCurrentProvider();

        if (! $provider) {
            return redirect()->route('provider.register')
                ->with('error', 'กรุณาลงทะเบียนเป็นผู้ให้บริการก่อน');
        }

        // ตรวจสอบว่าเป็นงานของ provider นี้
        if ((int) $booking->provider_id !== (int) $provider->id) {
            abort(403);
        }

        // ต้องเป็นสถานะที่กำลังเดินทางหรือให้บริการอยู่
        if (! in_array($booking->status, ['provider_accepted', 'provider_on_way', 'in_progress'])) {
            return redirect()
                ->route('provider.bookings.show', $booking)
                ->with('info', 'ไม่สามารถติดตามได้ในสถานะนี้');
        }

        $booking->load(['service', 'service.category', 'user', 'locations']);

        // หาตำแหน่งให้บริการ
        $serviceLocation = $booking->locations()
            ->where('type', 'service_location')
            ->first();

        // ถ้าไม่มี ใช้ customer_latitude/longitude
        if (! $serviceLocation && $booking->customer_latitude && $booking->customer_longitude) {
            $serviceLocation = (object) [
                'latitude' => $booking->customer_latitude,
                'longitude' => $booking->customer_longitude,
                'address' => $booking->customer_address,
            ];
        }

        return view('provider.bookings.track', [
            'booking' => $booking,
            'provider' => $provider,
            'serviceLocation' => $serviceLocation,
            'pageTitle' => 'ติดตามตำแหน่ง - #'.$booking->booking_number,
        ]);
    }

    /**
     * หา Provider ปัจจุบัน
     */
    protected function getCurrentProvider(): ?ServiceProvider
    {
        return ServiceProvider::where('user_id', auth()->id())->first();
    }
}
