<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Concerns\HandlesServiceCalls;
use App\Http\Controllers\Concerns\ResolvesServiceProvider;
use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use App\Services\ServiceBookingService;
use App\Services\Escrow\EscrowService;
use App\Services\ServiceTrades\BookingIntakePresenter;
use App\Services\ServiceTrades\JobPayments;
use App\Services\ServiceTrades\ProviderAvailability;
use App\Services\ServiceTrades\ProviderIncome;
use Illuminate\Http\Request;

/**
 * ServiceBookingController - จัดการงาน (Provider)
 *
 * รับงาน, ปฏิเสธงาน, อัพเดทสถานะ, tracking
 */
class ServiceBookingController extends Controller
{
    use HandlesServiceCalls;
    use ResolvesServiceProvider;

    public function __construct(
        protected ServiceBookingService $bookingService,
        protected BookingIntakePresenter $intakePresenter,
        protected JobPayments $jobPayments
    ) {}

    /**
     * งานของฉัน — ?tab=active|history (ประวัติกรองด้วย ?status=completed|cancelled)
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function index(Request $request)
    {
        $provider = $this->approvedProvider();
        if (! $provider instanceof ServiceProvider) {
            return $provider;
        }

        $tab = $request->query('tab') === 'history' ? 'history' : 'active';
        $filter = in_array($request->query('status'), ['completed', 'cancelled'], true) ? (string) $request->query('status') : null;

        $query = ServiceBooking::where('provider_id', $provider->id)->with(['service.category', 'category', 'user', 'jobPayment']);
        $tab === 'history'
            ? $query->whereIn('status', $filter ? [$filter] : ['completed', 'cancelled', 'provider_rejected'])->latest('updated_at')
            : $query->whereIn('status', ServiceBooking::COMPLETABLE_STATUSES)->orderBy('scheduled_at');

        return view('provider.bookings.index', [
            'bookings' => $query->paginate(15)->withQueryString(),
            'tab' => $tab,
            'filter' => $filter,
            'counts' => [
                'new' => ServiceBooking::where('provider_id', $provider->id)->whereIn('status', ServiceBooking::AWAITING_PROVIDER_STATUSES)->count(),
                'active' => ServiceBooking::where('provider_id', $provider->id)->whereIn('status', ServiceBooking::COMPLETABLE_STATUSES)->count(),
            ],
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
        $provider = $this->approvedProvider();
        if (! $provider instanceof ServiceProvider) {
            return $provider;
        }

        $bookings = ServiceBooking::where('provider_id', $provider->id)
            ->whereIn('status', ServiceBooking::AWAITING_PROVIDER_STATUSES)
            ->with(['service.category', 'category', 'items'])
            ->latest('provider_notified_at')
            ->get();

        return view('provider.bookings.pending', [
            'bookings' => $bookings,
            'jobs' => $bookings->mapWithKeys(fn (ServiceBooking $b) => [$b->id => $this->intakePresenter->present($b, BookingIntakePresenter::PROVIDER)]),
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
        $provider = $this->currentProvider();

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
            'gpPercent' => EscrowService::gpPercent(JobPayments::KIND),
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
        $provider = $this->currentProvider();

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
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->with('error', $this->friendlyError($e));
        }
    }

    /**
     * ปฏิเสธงาน
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function reject(Request $request, ServiceBooking $booking)
    {
        $provider = $this->currentProvider();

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
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->with('error', $this->friendlyError($e));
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

    /**
     * คืนค่างานที่ลูกค้าจ่ายผ่านแพลตฟอร์มเต็มจำนวน (ตกลงกันเองว่าไม่ทำแล้วหรือต้องแก้ราคา)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function returnPayment(ServiceBooking $booking)
    {
        $provider = $this->ownerOrFail($booking);

        try {
            $payment = $this->jobPayments->giveBack($booking, (int) $provider->id);
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'คืนค่างาน '.JobPayments::baht($payment->amount).' ให้ลูกค้าแล้ว');
    }

    /** งานของผู้ให้บริการที่ล็อกอินอยู่เท่านั้น */
    private function ownerOrFail(ServiceBooking $booking): ServiceProvider
    {
        $provider = $this->currentProvider();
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
        $provider = $this->currentProvider();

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
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->with('error', $this->friendlyError($e));
        }
    }

    /**
     * เริ่มให้บริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function startService(ServiceBooking $booking)
    {
        $provider = $this->currentProvider();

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
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->with('error', $this->friendlyError($e));
        }
    }

    /**
     * เสร็จสิ้นบริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function complete(ServiceBooking $booking)
    {
        $provider = $this->currentProvider();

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
                ->with('success', $booking->isCallFee() ? $this->jobPayments->doneText($booking) : 'เสร็จสิ้นบริการ! เงินจะเข้าบัญชีของคุณในไม่ช้า');
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->with('error', $this->friendlyError($e));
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
        $provider = $this->currentProvider();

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
     * เปิด/ปิดรับงาน {online: bool, latitude?, longitude?} — กติกาเดียวกับแอป (ProviderAvailability)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleAvailability(Request $request, ProviderAvailability $availability)
    {
        $provider = $this->currentProvider();

        if (! $provider) {
            return response()->json([
                'success' => false,
                'code' => 'NOT_REGISTERED',
                'message' => 'กรุณาสมัครรับงานก่อน',
            ], 403);
        }

        $validated = $request->validate([
            'online' => 'nullable|boolean',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        // ไม่บอกมา = สลับจากที่เป็นอยู่
        $result = $availability->set(
            $provider,
            isset($validated['online']) ? (bool) $validated['online'] : $provider->status === 'offline',
            isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            isset($validated['longitude']) ? (float) $validated['longitude'] : null,
        );

        return response()->json([
            'success' => $result['ok'],
            'code' => $result['code'],
            'status' => $result['status'],
            'message' => $result['message'],
        ], $result['http']);
    }

    /**
     * รายได้ — ?period=today|week|month|all (ค่าเริ่มต้น month)
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function earnings(Request $request, ProviderIncome $income)
    {
        $provider = $this->approvedProvider();
        if (! $provider instanceof ServiceProvider) {
            return $provider;
        }

        $period = $this->incomePeriod($request);

        return view('provider.earnings.index', [
            'provider' => $provider,
            'period' => $period,
            'summary' => $income->summary($provider, $period),
            'allTime' => $period === 'all' ? null : $income->summary($provider, 'all'),
            'completedBookings' => $income->completed($provider, $period)
                ->with(['service.category', 'category', 'jobPayment'])
                ->latest('completed_at')
                ->paginate(20)->withQueryString(),
            'walletBalance' => (float) (auth()->user()->wallet?->balance ?? 0),
            'pageTitle' => 'รายได้',
        ]);
    }

    /**
     * ดาวน์โหลดรายการรายได้ (CSV เปิดด้วย Excel ได้)
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse|\Illuminate\Http\RedirectResponse
     */
    public function exportEarnings(Request $request, ProviderIncome $income)
    {
        $provider = $this->approvedProvider();
        if (! $provider instanceof ServiceProvider) {
            return $provider;
        }

        $period = $this->incomePeriod($request);
        $query = $income->completed($provider, $period)->with(['service', 'category', 'jobPayment']);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel อ่านภาษาไทยถูกต้อง
            fputcsv($out, ['วันที่จบงาน', 'เลขที่งาน', 'งาน', 'เก็บจากลูกค้าเอง (บาท)', 'เข้ากระเป๋า (บาท)']);
            foreach ($query->lazyById(200) as $booking) {
                $money = ProviderIncome::ofJob($booking);
                fputcsv($out, [
                    $booking->completed_at?->format('Y-m-d H:i'),
                    $booking->booking_number,
                    // กันสูตรใน Excel: ชื่อที่ขึ้นต้นด้วย = + - @
                    preg_replace('/^(?=[=+\-@])/', "'", (string) $booking->display_name),
                    number_format($money['direct'], 2, '.', ''),
                    number_format($money['wallet'], 2, '.', ''),
                ]);
            }
            fclose($out);
        }, 'provider-income-'.$period.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function incomePeriod(Request $request): string
    {
        $period = $request->query('period');

        return is_string($period) && isset(ProviderIncome::PERIODS[$period]) ? $period : 'month';
    }

    /**
     * คะแนนและรีวิว
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function stats()
    {
        $provider = $this->approvedProvider();
        if (! $provider instanceof ServiceProvider) {
            return $provider;
        }

        $mine = fn () => ServiceBooking::where('provider_id', $provider->id);
        $distribution = $mine()->whereNotNull('rating')
            ->selectRaw('rating, COUNT(*) as total')->groupBy('rating')
            ->toBase()->pluck('total', 'rating')->map(fn ($n) => (int) $n)->all();
        $reviewCount = array_sum($distribution);

        return view('provider.stats.index', [
            'provider' => $provider,
            'reviews' => $mine()->whereNotNull('rating')->with(['user', 'service', 'category'])->latest('rated_at')->paginate(10),
            'distribution' => $distribution,
            'reviewCount' => $reviewCount,
            'average' => $reviewCount > 0 ? round((float) $mine()->avg('rating'), 1) : null,
            'completed' => $mine()->where('status', 'completed')->count(),
            'cancelled' => $mine()->where('status', 'cancelled')->count(),
            'pageTitle' => 'คะแนนและรีวิว',
        ]);
    }

    /**
     * หน้า Live Tracking - ดูตำแหน่งลูกค้าและเส้นทาง
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function track(ServiceBooking $booking)
    {
        $provider = $this->currentProvider();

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
}
