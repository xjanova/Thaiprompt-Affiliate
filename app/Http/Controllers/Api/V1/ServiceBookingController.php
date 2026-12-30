<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\HandlesServiceCalls;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Services\ServiceBookingService;
use App\Services\ServicePricingService;
use App\Services\ServiceTrades\BookingIntakePresenter;
use App\Services\ServiceTrades\JobPayments;
use App\Services\ServiceTrades\TradeCatalog;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * ServiceBookingController - API V1 (Mobile App)
 *
 * RESTful API สำหรับ Mobile Application
 */
class ServiceBookingController extends Controller
{
    use HandlesServiceCalls;

    public function __construct(
        protected ServiceBookingService $bookingService,
        protected ServicePricingService $pricingService,
        protected TradeCatalog $trades,
        protected BookingIntakePresenter $intakePresenter,
        protected JobPayments $jobPayments
    ) {}

    /**
     * หมวดหมู่บริการทั้งหมด
     *
     * GET /api/v1/service-categories
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function categories()
    {
        $categories = ServiceCategory::active()
            ->ordered()
            ->withCount('activeServices')
            ->get()
            // คำเรียกผู้ให้บริการ + ปุ่มของแต่ละอาชีพ (แอปโชว์บนการ์ดหมวด)
            ->each(function (ServiceCategory $category) {
                $trade = $this->trades->forCategory($category);
                $category->setAttribute('provider_word', $trade['provider']);
                $category->setAttribute('call_label', $trade['call']);
                $category->setAttribute('keywords', $this->trades->keywordsFor($category));
                $category->setAttribute('group', $this->trades->groupFor($category));
                $category->setAttribute('urgent_ready', $trade['now']);
            });

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    /**
     * คำถามของอาชีพ (แอปสร้างหน้าเรียกบริการจากข้อมูลนี้ — เพิ่มอาชีพใหม่ไม่ต้องออกแอปใหม่)
     *
     * GET /api/v1/service-categories/{category}/form
     */
    public function categoryForm(ServiceCategory $category)
    {
        abort_unless($category->is_active, 404);

        return response()->json([
            'success' => true,
            'data' => array_merge($this->trades->publicForm($category), [
                'category' => $category->only(['id', 'name', 'slug', 'description', 'icon', 'color']),
            ]),
        ]);
    }

    /**
     * บริการในหมวดหมู่
     *
     * GET /api/v1/service-categories/{category}/services
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function categoryServices(ServiceCategory $category)
    {
        $services = Service::where('category_id', $category->id)
            ->active()
            ->with('category')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $services,
        ]);
    }

    /**
     * รายละเอียดบริการ
     *
     * GET /api/v1/services/{service}
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function showService(Service $service)
    {
        $service->load(['category', 'pricingRules']);
        $service->loadCount('reviews');
        $service->incrementViewCount();

        return response()->json([
            'success' => true,
            'data' => $service,
        ]);
    }

    /**
     * คำนวณราคา
     *
     * POST /api/v1/services/calculate-price
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculatePrice(Request $request)
    {
        $validated = $request->validate([
            'service_id' => 'required|exists:services,id',
            'distance_km' => 'required|numeric|min:0',
            'selected_options' => 'nullable|array',
        ]);

        // จ่ายผ่านระบบแค่ค่าธรรมเนียมเรียก (ค่างานตกลงกันเอง) — แอปรุ่นเก่าที่ยังถามราคาได้ยอดตรงกับที่ตัดจริง
        $pricing = $this->pricingService->callFeePricing($this->trades->fee());

        return response()->json([
            'success' => true,
            'data' => $pricing,
        ]);
    }

    /**
     * สร้างการจอง
     *
     * POST /api/v1/bookings
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function createBooking(Request $request)
    {
        $validated = $request->validate(array_merge($this->serviceCallRules(), [
            'category_id' => 'nullable|required_without:service_id|exists:service_categories,id',
            'service_id' => 'nullable|exists:services,id',
        ]), $this->serviceCallMessages());

        $service = ! empty($validated['service_id']) ? Service::with('category')->findOrFail($validated['service_id']) : null;
        $category = $service?->category ?? ServiceCategory::find($validated['category_id'] ?? 0);
        if (! $category || ! $category->is_active || ($service && ! $service->isBookable())) {
            return response()->json(['success' => false, 'message' => 'บริการนี้ปิดรับงานชั่วคราว'], 422);
        }

        // แอปรุ่นก่อนหน้ายังไม่ส่งคำตอบตามอาชีพ → รับไว้เหมือนเดิม ไม่บังคับ (ต้องมีที่อยู่ + พิกัดเหมือนเดิม)
        $hasIntake = $request->has('topics');
        if (! $hasIntake && ($service === null || blank($validated['customer_address'] ?? null))) {
            return response()->json(['success' => false, 'message' => 'กรุณาอัปเดตแอปเป็นรุ่นล่าสุดเพื่อเรียกบริการนี้'], 422);
        }

        // พิกัด 0,0 = แอปยังไม่ได้ตำแหน่งจริง → ห้ามจอง (ไม่งั้นจับคู่ช่างทั่วประเทศ)
        if (isset($validated['customer_latitude'], $validated['customer_longitude'])
            && (float) $validated['customer_latitude'] == 0.0 && (float) $validated['customer_longitude'] == 0.0) {
            return response()->json([
                'success' => false,
                'message' => 'ยังไม่ได้ตำแหน่งที่ให้บริการ กรุณาเลือกตำแหน่งบนแผนที่อีกครั้ง',
            ], 422);
        }

        $user = auth()->user();

        // 🛡️ กันจองซ้ำ/ตัดเงินซ้ำ: Idempotency-Key เดิม = ได้การจองเดิม (เน็ตหลุดแล้วกดใหม่)
        //    + lock ต่อผู้ใช้ กันกดรัวพร้อมกัน
        $idemKey = trim((string) $request->header('Idempotency-Key', ''));
        $idemKey = $idemKey !== '' && preg_match('/^[A-Za-z0-9\-_]{8,100}$/', $idemKey) ? $idemKey : null;
        $cacheKey = $idemKey ? 'service-booking-create:'.$user->id.':'.$idemKey : null;

        if ($cacheKey && ($existingId = \Illuminate\Support\Facades\Cache::get($cacheKey))) {
            $existing = ServiceBooking::where('user_id', $user->id)->find($existingId);
            if ($existing) {
                return response()->json([
                    'success' => true,
                    'replayed' => true,
                    'message' => 'การจองนี้ส่งไปแล้ว',
                    'data' => $this->customerPayload($existing),
                ], 200);
            }
        }

        $lock = \Illuminate\Support\Facades\Cache::lock('service-booking-create:'.$user->id, 30);
        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'code' => 'REQUEST_IN_PROGRESS',
                'message' => 'กำลังส่งการจองอยู่ รอสักครู่นะคะ',
            ], 409);
        }

        $photos = [];
        try {
            $photos = $this->storeServiceCallPhotos($request);
            $booking = $this->bookingService->createCallBooking(
                $user,
                $category,
                array_merge($validated, ['answers' => $request->input('answers', []), 'photo_paths' => $photos]),
                $service,
                $hasIntake
            );
            $photos = [];

            if ($cacheKey) {
                \Illuminate\Support\Facades\Cache::put($cacheKey, (int) $booking->id, now()->addHours(24));
            }

            if ($validated['payment_method'] === 'tpix') {
                try {
                    $quote = app(\App\Services\TpixPay\TpixCheckoutService::class)->quoteServiceBooking($booking);
                } catch (\App\Services\TpixPay\TpixPayException $e) {
                    // ออกยอดไม่ได้ → ปิดการจองที่ยังไม่จ่าย ไม่ให้ค้าง pending ทุกครั้งที่ลองใหม่
                    try {
                        $booking->fresh()?->cancel('ออกยอดชำระ TPIX ไม่สำเร็จ', 'system');
                    } catch (\Throwable) {
                    }
                    if ($cacheKey) {
                        \Illuminate\Support\Facades\Cache::forget($cacheKey);
                    }

                    return response()->json([
                        'success' => false,
                        'code' => $e->errorCode,
                        'message' => 'ออกยอดชำระด้วย TPIX ไม่สำเร็จ ยังไม่มีการตัดเงิน ลองใหม่หรือจ่ายด้วยกระเป๋าเงิน: '.$e->getMessage(),
                        'data' => ['booking' => $this->customerPayload($booking), 'tpix' => null],
                    ], 422);
                }

                return response()->json([
                    'success' => true,
                    'message' => 'สร้างการจองแล้ว โอนเหรียญ TPIX เพื่อยืนยันการจอง',
                    'data' => array_merge($this->customerPayload($booking), [
                        'payment_method' => 'tpix',
                        'tpix' => \App\Services\TpixPay\TpixPaymentPresenter::present($quote),
                    ]),
                ], 201);
            }
            try {
                $this->bookingService->processPayment($booking, $validated['payment_method']);
            } catch (\Exception $e) {
                // ตัดเงินไม่ผ่าน (เงินไม่พอ ฯลฯ) → ปิดการจองที่ยังไม่จ่ายทิ้ง ไม่ให้ค้างเป็นขยะทุกครั้งที่ลูกค้ากดลองใหม่
                try {
                    $booking->fresh()?->cancel('ชำระเงินไม่สำเร็จ: '.$e->getMessage(), 'system');
                } catch (\Throwable) {
                    // ปิดไม่ได้ (สถานะเปลี่ยนไปแล้ว) → ปล่อยไว้ให้แอดมินดู
                }
                // จ่ายไม่ผ่าน = ลองใหม่ด้วย key เดิมได้ (ไม่ตอบการจองที่ปิดไปแล้ว)
                if ($cacheKey) {
                    \Illuminate\Support\Facades\Cache::forget($cacheKey);
                }

                throw $e;
            }

            // 🐛 เดิม assignProvider() โยน exception เมื่อยังไม่มีช่างว่าง → ตอบ 400 ทั้งที่ตัดเงินแล้ว (ลูกค้ากดซ้ำ = จ่ายซ้ำ)
            //    ตอนนี้จองสำเร็จเสมอ หาช่างไม่ได้ทันที → ระบบหาซ้ำทุกนาที หาไม่ได้ในเวลาที่กำหนดคืนเงินอัตโนมัติ
            $assigned = $this->bookingService->tryAssignProvider($booking);

            return response()->json([
                'success' => true,
                'message' => $this->serviceCallPlacedMessage($booking, $assigned),
                'data' => $this->customerPayload($booking->fresh()),
            ], 201);
        } catch (ValidationException $e) {
            $this->discardServiceCallPhotos($photos);

            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            $this->discardServiceCallPhotos($photos);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        } finally {
            $lock->release();
        }
    }

    /**
     * รายการจองของฉัน
     *
     * GET /api/v1/bookings
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function myBookings(Request $request)
    {
        $query = ServiceBooking::where('user_id', auth()->id())
            ->with(['service.category', 'category', 'provider']);

        if ($request->filled('status')) {
            $query->status($request->status);
        }

        $bookings = $query->latest()->paginate(20);
        $bookings->through(fn (ServiceBooking $b) => $this->customerPayload($b));

        return response()->json([
            'success' => true,
            'data' => $bookings,
        ]);
    }

    /**
     * รายละเอียดการจอง
     *
     * GET /api/v1/bookings/{booking}
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function showBooking(ServiceBooking $booking)
    {
        if ($booking->user_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        $booking->load([
            'items',
            'locations',
            'trackings' => fn ($q) => $q->latest()->limit(10),
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->customerPayload($booking),
        ]);
    }

    /**
     * ข้อมูลการเรียกบริการของลูกค้า (แถวการจอง + คำตอบตามอาชีพ/ข้อตกลง + ห้องแชต)
     */
    protected function customerPayload(ServiceBooking $booking): array
    {
        $booking->loadMissing(['service.category', 'category', 'provider']);

        // เบอร์และตำแหน่งของผู้ให้บริการส่งเฉพาะช่วงที่งานยังดำเนินอยู่
        if (! $booking->isAccepted()) {
            $booking->provider?->makeHidden(['phone', 'current_latitude', 'current_longitude', 'last_location_update']);
        }

        return $booking->toArray() + [
            'display_name' => $booking->display_name,
            'status_text' => $booking->status_text,
            'can_cancel' => $booking->canCancel(),
            'search_note' => $this->offHoursNote($booking),
            'provider_scope' => $this->providerScope($booking),
            'job' => $this->intakePresenter->present($booking, BookingIntakePresenter::CUSTOMER),
        ];
    }

    /**
     * ลูกค้าส่งสรุปราคา/เวลาให้อีกฝ่ายยืนยัน
     *
     * POST /api/v1/bookings/{booking}/agreement {price?, scheduled_at?, note?}
     */
    public function proposeAgreement(Request $request, ServiceBooking $booking)
    {
        if ((int) $booking->user_id !== (int) auth()->id()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง'], 403);
        }
        $terms = $this->validateAgreement($request);

        return $this->agreementResponse(
            fn () => $this->bookingService->proposeAgreement($booking, BookingIntakePresenter::CUSTOMER, $terms),
            'ส่งให้อีกฝ่ายยืนยันแล้ว'
        );
    }

    /**
     * ลูกค้าตอบข้อเสนอราคา/เวลา
     *
     * POST /api/v1/bookings/{booking}/agreement/respond {accept, proposed_at?}
     */
    public function respondAgreement(Request $request, ServiceBooking $booking)
    {
        if ((int) $booking->user_id !== (int) auth()->id()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง'], 403);
        }
        $validated = $request->validate(['accept' => 'required|boolean', 'proposed_at' => 'nullable|string|max:40']);

        return $this->agreementResponse(
            fn () => $this->bookingService->respondAgreement($booking, BookingIntakePresenter::CUSTOMER, (bool) $validated['accept'], $validated['proposed_at'] ?? null),
            $validated['accept'] ? 'ตกลงแล้ว' : 'บอกอีกฝ่ายแล้วว่าขอคุยเพิ่ม'
        );
    }

    /**
     * จ่ายค่างานผ่านแพลตฟอร์ม (พักเงินไว้จนงานเรียบร้อย)
     *
     * POST /api/v1/bookings/{booking}/payment {amount}
     */
    public function payJob(Request $request, ServiceBooking $booking)
    {
        if ((int) $booking->user_id !== (int) auth()->id()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง'], 403);
        }
        $amount = (float) $this->validateJobPayment($request)['amount'];

        return $this->agreementResponse(function () use ($booking, $amount) {
            $this->jobPayments->pay($booking, $amount);

            return $booking->refresh();
        }, 'จ่ายแล้ว ระบบพักเงินไว้จนคุณยืนยันว่างานเรียบร้อย');
    }

    /**
     * ยืนยันว่างานเรียบร้อย → จ่ายคนรับงาน
     *
     * POST /api/v1/bookings/{booking}/payment/confirm
     */
    public function confirmJob(ServiceBooking $booking)
    {
        if ((int) $booking->user_id !== (int) auth()->id()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง'], 403);
        }

        return $this->agreementResponse(function () use ($booking) {
            $this->jobPayments->confirm($booking);

            return $booking->refresh();
        }, 'จ่ายค่างานแล้ว ขอบคุณที่ยืนยัน');
    }

    /**
     * แจ้งปัญหาเรื่องค่างานที่พักไว้
     *
     * POST /api/v1/bookings/{booking}/payment/report {type, description}
     */
    public function reportJob(Request $request, ServiceBooking $booking)
    {
        if ((int) $booking->user_id !== (int) auth()->id()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง'], 403);
        }
        $data = $this->validateJobReport($request);

        return $this->agreementResponse(function () use ($booking, $data) {
            $this->jobPayments->report($booking, $data['type'], $data['description']);

            return $booking->refresh();
        }, 'แจ้งทีมงานแล้ว เงินยังพักอยู่จนกว่าจะตัดสิน');
    }

    private function agreementResponse(callable $action, string $message)
    {
        try {
            $booking = $action();
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => $message, 'data' => $this->customerPayload($booking)]);
    }

    /**
     * ติดตามสถานะแบบ Real-time
     *
     * GET /api/v1/bookings/{booking}/track
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trackBooking(ServiceBooking $booking)
    {
        if ($booking->user_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        $latestTracking = $booking->trackings()->latest()->first();

        return response()->json([
            'success' => true,
            'data' => [
                'booking' => [
                    'id' => $booking->id,
                    'booking_number' => $booking->booking_number,
                    'status' => $booking->status,
                    'status_text' => $booking->status_text,
                ],
                'provider' => $booking->provider ? [
                    'id' => $booking->provider->id,
                    'name' => $booking->provider->display_name ?: $booking->provider->name,
                    'phone' => $booking->isAccepted() ? $booking->provider->phone : null,
                    'current_location' => [
                        'latitude' => $booking->isAccepted() ? $booking->provider->current_latitude : null,
                        'longitude' => $booking->isAccepted() ? $booking->provider->current_longitude : null,
                        'updated_at' => $booking->isAccepted() ? $booking->provider->last_location_update : null,
                    ],
                ] : null,
                'latest_tracking' => $latestTracking,
            ],
        ]);
    }

    /**
     * ยกเลิกการจอง
     *
     * POST /api/v1/bookings/{booking}/cancel
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancelBooking(Request $request, ServiceBooking $booking)
    {
        if ($booking->user_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $this->bookingService->cancelBooking(
                $booking,
                $validated['reason'],
                'customer'
            );

            return response()->json([
                'success' => true,
                'message' => 'ยกเลิกการจองสำเร็จ',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * ลูกค้าให้คะแนน/รีวิวช่างหลังจบงาน (ครั้งเดียวต่อการจอง)
     *
     * POST /api/v1/bookings/{booking}/review {rating: 1-5, review?}
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function reviewBooking(Request $request, ServiceBooking $booking)
    {
        if ((int) $booking->user_id !== (int) auth()->id()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง'], 403);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ], [
            'rating.required' => 'กรุณาให้คะแนน',
            'rating.min' => 'คะแนนต้องอยู่ระหว่าง 1-5',
            'rating.max' => 'คะแนนต้องอยู่ระหว่าง 1-5',
        ]);

        // ล็อกแถว → กดส่งรีวิวซ้ำพร้อมกัน บันทึกครั้งเดียว
        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $validated) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== 'completed') {
                return 'not_completed';
            }
            if ($locked->rating !== null) {
                return 'already';
            }

            // rating/review/rated_at ไม่อยู่ใน $fillable → forceFill เฉพาะ 3 ช่อง (ผ่าน validate แล้ว)
            $locked->forceFill([
                'rating' => $validated['rating'],
                'review' => $validated['review'] ?? null,
                'rated_at' => now(),
            ])->save();

            if ($locked->provider_id) {
                $avg = ServiceBooking::where('provider_id', $locked->provider_id)->whereNotNull('rating')->avg('rating');
                $count = ServiceBooking::where('provider_id', $locked->provider_id)->whereNotNull('rating')->count();
                ServiceProvider::whereKey($locked->provider_id)->update([
                    'rating' => round((float) ($avg ?? 0), 1),
                    'total_reviews' => $count,
                ]);
            }

            return 'ok';
        });

        return match ($result) {
            'not_completed' => response()->json(['success' => false, 'message' => 'รีวิวได้หลังงานเสร็จสิ้นแล้วเท่านั้น'], 422),
            'already' => response()->json(['success' => false, 'message' => 'คุณรีวิวการจองนี้ไปแล้ว'], 422),
            default => response()->json(['success' => true, 'message' => 'ขอบคุณสำหรับรีวิว!']),
        };
    }

    // ===========================================
    // Provider APIs
    // ===========================================

    /**
     * Provider: รับงาน
     *
     * POST /api/v1/provider/bookings/{booking}/accept
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function providerAccept(Request $request, ServiceBooking $booking)
    {
        $provider = ServiceProvider::where('user_id', auth()->id())->first();

        if (! $provider || (int) $booking->provider_id !== (int) $provider->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        $validated = $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $this->bookingService->acceptBooking($booking, $validated['notes'] ?? null, (int) $provider->id);

            return response()->json([
                'success' => true,
                'message' => 'รับงานสำเร็จ',
                'data' => $booking->fresh(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Provider: ปฏิเสธงาน
     *
     * POST /api/v1/provider/bookings/{booking}/reject
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function providerReject(Request $request, ServiceBooking $booking)
    {
        $provider = ServiceProvider::where('user_id', auth()->id())->first();

        if (! $provider || (int) $booking->provider_id !== (int) $provider->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $this->bookingService->rejectBooking($booking, $validated['reason'], (int) $provider->id);

            return response()->json([
                'success' => true,
                'message' => 'ปฏิเสธงานแล้ว',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Provider: อัพเดทตำแหน่ง GPS
     *
     * POST /api/v1/provider/bookings/{booking}/update-location
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function providerUpdateLocation(Request $request, ServiceBooking $booking)
    {
        $provider = ServiceProvider::where('user_id', auth()->id())->first();

        if (! $provider || (int) $booking->provider_id !== (int) $provider->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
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

        // บันทึก log ถ้ามาจาก Web Browser (สำหรับ Anti-Abuse)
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
     * Provider: ดึงข้อมูล Live Tracking (ดูตำแหน่งลูกค้า)
     *
     * GET /api/v1/provider/bookings/{booking}/track
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function providerTrackBooking(ServiceBooking $booking)
    {
        $provider = ServiceProvider::where('user_id', auth()->id())->first();

        if (! $provider || (int) $booking->provider_id !== (int) $provider->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        // ติดตามได้เฉพาะระหว่างที่งานยังเป็นของผู้ให้บริการคนนี้และยังไม่จบ
        if (! $booking->isAccepted()) {
            return response()->json(['success' => false, 'message' => 'ติดตามได้หลังรับงานและก่อนงานจบเท่านั้น'], 409);
        }

        // ดึงตำแหน่งลูกค้า
        $serviceLocation = $booking->locations()->where('type', 'service_location')->first();
        $customerLocation = null;

        if ($serviceLocation) {
            $customerLocation = [
                'latitude' => $serviceLocation->latitude,
                'longitude' => $serviceLocation->longitude,
                'address' => $serviceLocation->address,
                'updated_at' => $serviceLocation->updated_at,
            ];
        }

        // ดึงตำแหน่ง live ของลูกค้า (ถ้ามี)
        $userLiveLocation = $booking->user_live_latitude && $booking->user_live_longitude
            ? [
                'latitude' => $booking->user_live_latitude,
                'longitude' => $booking->user_live_longitude,
                'updated_at' => $booking->user_location_updated_at,
            ]
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'booking' => [
                    'id' => $booking->id,
                    'booking_number' => $booking->booking_number,
                    'status' => $booking->status,
                    'status_label' => $booking->getStatusLabel(),
                ],
                'customer' => [
                    'name' => $booking->user->name,
                    'phone' => $booking->user->phone ?? null,
                    'service_location' => $customerLocation,
                    'live_location' => $userLiveLocation,
                ],
                'provider_location' => [
                    'latitude' => $provider->current_latitude,
                    'longitude' => $provider->current_longitude,
                    'updated_at' => $provider->last_location_update,
                ],
            ],
        ]);
    }

    // ===========================================
    // User Live Location APIs
    // ===========================================

    /**
     * User: อัพเดทตำแหน่ง GPS ของตัวเอง
     *
     * POST /api/v1/bookings/{booking}/update-location
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function userUpdateLocation(Request $request, ServiceBooking $booking)
    {
        if ($booking->user_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'source' => 'nullable|in:gps,network,web_browser,mobile_app',
        ]);

        // อัพเดทตำแหน่ง live ของลูกค้า
        $booking->update([
            'user_live_latitude' => $validated['latitude'],
            'user_live_longitude' => $validated['longitude'],
            'user_location_updated_at' => now(),
        ]);

        // บันทึก log ถ้ามาจาก Web Browser (สำหรับ Anti-Abuse)
        if (isset($validated['source']) && $validated['source'] === 'web_browser') {
            try {
                $antiAbuseService = app(\App\Services\AntiAbuseService::class);
                $antiAbuseService->logLocation($booking, 'user', [
                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'accuracy' => $validated['accuracy'] ?? null,
                    'source' => 'web_browser',
                ]);
            } catch (\Exception $e) {
                // ไม่ block การอัพเดทตำแหน่ง แม้ log ล้มเหลว
                \Log::warning('Failed to log web GPS location', [
                    'booking_id' => $booking->id,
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
     * Live Tracking - ดึงตำแหน่งทั้งสองฝ่าย (User & Provider)
     *
     * GET /api/v1/bookings/{booking}/live-tracking
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function liveTracking(ServiceBooking $booking)
    {
        // ตรวจสอบสิทธิ์ (ทั้ง User และ Provider สามารถเข้าถึงได้)
        $provider = ServiceProvider::where('user_id', auth()->id())->first();
        $isProvider = $provider && $booking->provider_id === $provider->id && $booking->isAccepted();
        $isUser = $booking->user_id === auth()->id();

        if (! $isProvider && ! $isUser) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        // ดึงตำแหน่งสถานที่ให้บริการ
        $serviceLocation = $booking->locations()->where('type', 'service_location')->first();

        // ดึงตำแหน่ง Provider
        $providerLocation = null;
        if ($booking->provider && $booking->isAccepted()) {
            $providerLocation = [
                'latitude' => $booking->provider->current_latitude,
                'longitude' => $booking->provider->current_longitude,
                'updated_at' => $booking->provider->last_location_update,
                'name' => $booking->provider->display_name,
                'phone' => $booking->provider->phone,
            ];
        }

        // ดึงตำแหน่ง Live ของลูกค้า
        $userLiveLocation = null;
        if ($booking->user_live_latitude && $booking->user_live_longitude) {
            $userLiveLocation = [
                'latitude' => $booking->user_live_latitude,
                'longitude' => $booking->user_live_longitude,
                'updated_at' => $booking->user_location_updated_at,
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'booking' => [
                    'id' => $booking->id,
                    'booking_number' => $booking->booking_number,
                    'status' => $booking->status,
                    'status_label' => $booking->getStatusLabel(),
                ],
                'service_location' => $serviceLocation ? [
                    'latitude' => $serviceLocation->latitude,
                    'longitude' => $serviceLocation->longitude,
                    'address' => $serviceLocation->address,
                ] : null,
                'provider_location' => $providerLocation,
                'user_live_location' => $userLiveLocation,
                'user' => [
                    'name' => $booking->user->name,
                    'phone' => $booking->user->phone ?? null,
                ],
            ],
        ]);
    }

    // ============================================
    // Anti-Abuse & Protection APIs
    // ============================================

    /**
     * บันทึกประวัติตำแหน่ง (Background Location Logging)
     *
     * POST /api/v1/bookings/{booking}/log-location
     *
     * สำหรับ Service Worker ส่งตำแหน่งแม้ปิดแอพ
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logLocation(Request $request, ServiceBooking $booking)
    {
        $user = $request->user();

        // ตรวจสอบสิทธิ์
        if ($booking->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึงการจองนี้',
            ], 403);
        }

        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'speed' => 'nullable|numeric|min:0',
            'heading' => 'nullable|numeric|between:0,360',
            'altitude' => 'nullable|numeric',
            'app_state' => 'nullable|in:foreground,background,terminated',
            'source' => 'nullable|in:gps,network,passive,fused,manual,web_browser',
            'battery_level' => 'nullable|integer|between:0,100',
            'is_charging' => 'nullable|boolean',
        ]);

        // บันทึกลง location logs
        $antiAbuseService = app(\App\Services\AntiAbuseService::class);
        $log = $antiAbuseService->logLocation($booking, 'user', $validated);

        // อัพเดทตำแหน่ง live ด้วย
        $booking->update([
            'user_live_latitude' => $validated['latitude'],
            'user_live_longitude' => $validated['longitude'],
            'user_location_updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกตำแหน่งสำเร็จ',
            'data' => [
                'log_id' => $log->id,
                'recorded_at' => $log->recorded_at,
            ],
        ]);
    }

    /**
     * ยกเลิก booking พร้อมคำนวณค่าปรับ
     *
     * POST /api/v1/bookings/{booking}/cancel-with-penalty
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancelWithPenalty(Request $request, ServiceBooking $booking)
    {
        $user = $request->user();

        // ตรวจสอบสิทธิ์
        if ($booking->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์ยกเลิกการจองนี้',
            ], 403);
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $antiAbuseService = app(\App\Services\AntiAbuseService::class);
        try {
            $result = $antiAbuseService->cancelBooking($booking, 'user', $validated['reason']);
        } catch (\DomainException $e) {
            // คืนเงินเข้ากระเป๋าไม่ได้ (เช่นกระเป๋าถูกระงับ) → การจองยังอยู่เหมือนเดิม บอกเหตุผลให้ลูกค้า
            $result = ['success' => false, 'message' => $e->getMessage()];
        }

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => [
                'cancellation_fee' => $result['fee'],
                'booking_status' => 'cancelled',
            ],
        ]);
    }

    /**
     * ดูค่าปรับก่อนยกเลิก (Preview)
     *
     * GET /api/v1/bookings/{booking}/cancellation-fee
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function previewCancellationFee(Request $request, ServiceBooking $booking)
    {
        $user = $request->user();

        // ตรวจสอบสิทธิ์
        if ($booking->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึงการจองนี้',
            ], 403);
        }

        $antiAbuseService = app(\App\Services\AntiAbuseService::class);
        $feeInfo = $antiAbuseService->calculateCancellationFee($booking);

        return response()->json([
            'success' => true,
            'data' => [
                'fee' => $feeInfo['fee'],
                'percentage' => $feeInfo['percentage'],
                'reason' => $feeInfo['reason'],
                'is_late' => $feeInfo['is_late'],
                'total_amount' => $booking->total_amount,
            ],
        ]);
    }

    /**
     * ดู Trust Score ของตัวเอง
     *
     * GET /api/v1/user/trust-score
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserTrustScore(Request $request)
    {
        $user = $request->user();
        $trustScore = \App\Models\UserTrustScore::getOrCreateForUser($user);

        return response()->json([
            'success' => true,
            'data' => [
                'trust_score' => $trustScore->trust_score,
                'trust_level' => $trustScore->trust_level,
                'trust_level_label' => $trustScore->getTrustLevelLabel(),
                'scores' => [
                    'payment' => $trustScore->payment_score,
                    'cancellation' => $trustScore->cancellation_score,
                    'punctuality' => $trustScore->punctuality_score,
                    'behavior' => $trustScore->behavior_score,
                    'verification' => $trustScore->verification_score,
                ],
                'stats' => [
                    'total_bookings' => $trustScore->total_bookings,
                    'completed_bookings' => $trustScore->completed_bookings,
                    'cancelled_bookings' => $trustScore->cancelled_bookings,
                ],
                'restrictions' => [
                    'requires_prepayment' => $trustScore->requires_prepayment,
                    'requires_deposit' => $trustScore->requires_deposit,
                    'max_booking_value' => $trustScore->max_booking_value,
                ],
            ],
        ]);
    }

    /**
     * ร้องเรียน/รายงานปัญหา
     *
     * POST /api/v1/bookings/{booking}/report
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function reportIssue(Request $request, ServiceBooking $booking)
    {
        $user = $request->user();

        // ตรวจสอบสิทธิ์
        if ($booking->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์รายงานการจองนี้',
            ], 403);
        }

        $validated = $request->validate([
            'dispute_type' => 'required|in:no_show,late_cancellation,payment_issue,service_quality,fraud,harassment,safety_concern,property_damage,overcharge,fake_location,other',
            'title' => 'required|string|max:255',
            'description' => 'required|string|max:2000',
            'evidence_files' => 'nullable|array',
            'evidence_files.*' => 'file|max:10240', // 10MB per file
        ]);

        // อัพโหลดหลักฐาน
        $evidenceFiles = [];
        if ($request->hasFile('evidence_files')) {
            foreach ($request->file('evidence_files') as $file) {
                $path = $file->store('disputes/evidence', 'public');
                $evidenceFiles[] = $path;
            }
        }

        $dispute = \App\Models\ServiceBookingDispute::create([
            'service_booking_id' => $booking->id,
            'reporter_user_id' => $user->id,
            'reporter_type' => 'user',
            'accused_provider_id' => $booking->provider_id,
            'accused_type' => 'provider',
            'dispute_type' => $validated['dispute_type'],
            'title' => $validated['title'],
            'description' => $validated['description'],
            'evidence_files' => $evidenceFiles,
            'status' => 'pending',
            'priority' => in_array($validated['dispute_type'], ['fraud', 'harassment', 'safety_concern']) ? 'high' : 'medium',
        ]);
        // ค่างานที่พักไว้ต้องไม่จ่ายออกระหว่างทีมงานตรวจ
        $this->jobPayments->freezeFor($booking);

        return response()->json([
            'success' => true,
            'message' => 'ส่งรายงานเรียบร้อยแล้ว ทีมงานจะตรวจสอบภายใน 24 ชั่วโมง',
            'data' => [
                'dispute_id' => $dispute->id,
                'dispute_number' => $dispute->dispute_number,
                'status' => $dispute->status,
            ],
        ]);
    }

    /**
     * Block ผู้ให้บริการ
     *
     * POST /api/v1/providers/{provider}/block
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function blockProvider(Request $request, ServiceProvider $provider)
    {
        $user = $request->user();

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        // ตรวจสอบว่า block อยู่แล้วหรือไม่
        if (\App\Models\UserBlock::isProviderBlockedByUser($provider->id, $user->id)) {
            return response()->json([
                'success' => false,
                'message' => 'คุณ block ผู้ให้บริการนี้อยู่แล้ว',
            ], 400);
        }

        $antiAbuseService = app(\App\Services\AntiAbuseService::class);
        $block = $antiAbuseService->blockUser(
            'user',
            $user->id,
            null,
            'provider',
            null,
            $provider->id,
            $validated['reason'] ?? 'ไม่ระบุเหตุผล',
            'personal'
        );

        return response()->json([
            'success' => true,
            'message' => 'Block ผู้ให้บริการเรียบร้อยแล้ว',
            'data' => [
                'block_id' => $block->id,
            ],
        ]);
    }

    /**
     * ดึงประวัติตำแหน่งของ booking (สำหรับหลักฐาน)
     *
     * GET /api/v1/bookings/{booking}/location-history
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getLocationHistory(Request $request, ServiceBooking $booking)
    {
        $user = $request->user();

        // ตรวจสอบสิทธิ์
        if ($booking->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึงการจองนี้',
            ], 403);
        }

        $antiAbuseService = app(\App\Services\AntiAbuseService::class);
        $history = $antiAbuseService->getLocationHistory($booking);

        return response()->json([
            'success' => true,
            'data' => $history,
        ]);
    }
}
