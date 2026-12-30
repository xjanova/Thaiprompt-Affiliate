<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\HandlesServiceCalls;
use App\Http\Controllers\Controller;
use App\Models\Rider;
use App\Models\ServiceArea;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Services\ServiceBookingService;
use App\Services\ServiceTrades\BookingIntakePresenter;
use App\Services\ServiceTrades\JobPayments;
use App\Services\ServiceTrades\ProviderIncome;
use App\Services\ServiceTrades\ProviderAvailability;
use App\Services\ServiceTrades\ProviderSkills;
use App\Services\ServiceTrades\TradeCatalog;
use App\Services\ServiceTrades\WorkHours;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * API ช่าง/ผู้ให้บริการ สำหรับแอปมือถือ (2026-11-19)
 *
 * "ไรเดอร์สายบริการ" — ช่างแอร์ ช่างไฟ ช่างประปา หมอนวด แม่บ้าน ฯลฯ
 * สมัคร → admin อนุมัติ → เปิดรับงาน → รับ/ปฏิเสธ → เดินทาง → เริ่มงาน → จบงาน → รับเงิน
 *
 * ฝั่งเว็บมี routes/provider.php อยู่แล้ว ตัวนี้คือชุดเดียวกันแบบ JSON (Sanctum)
 * ใช้ ServiceBookingService ตัวเดียวกัน — state guard / ล็อกแถว / การจ่ายเงินอยู่ที่ service+model
 */
class ServiceProviderApiController extends Controller
{
    use HandlesServiceCalls;

    public function __construct(
        protected ServiceBookingService $bookingService,
        protected BookingIntakePresenter $intakePresenter,
        protected ProviderSkills $skills,
        protected WorkHours $hours,
        protected JobPayments $jobPayments,
        protected ProviderIncome $income
    ) {}

    /**
     * ตัวเลือกในฟอร์มสมัคร: หมวดบริการ + พื้นที่ + ธนาคาร
     *
     * GET /api/v1/provider/registration-options
     */
    public function registrationOptions(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'categories' => ServiceCategory::active()->ordered()
                    ->get(['id', 'name', 'slug', 'description', 'icon', 'image', 'color'])
                    ->each(function (ServiceCategory $c) {
                        $c->setAttribute('provider_word', app(TradeCatalog::class)->forCategory($c)['provider']);
                        $c->setAttribute('group', app(TradeCatalog::class)->groupFor($c));
                        $c->setAttribute('keywords', app(TradeCatalog::class)->keywordsFor($c));
                        $c->setAttribute('skill_form', $this->skills->form($c));
                    }),
                'areas' => ServiceArea::active()->orderBy('province')->orderBy('sort_order')
                    ->get(['id', 'name', 'province', 'district', 'center_latitude', 'center_longitude']),
                'banks' => self::BANKS,
            ],
        ]);
    }

    /**
     * สถานะ/โปรไฟล์ช่างของฉัน
     *
     * GET /api/v1/provider/me
     * status: none (ยังไม่สมัคร) | pending | approved | rejected
     */
    public function me(Request $request): JsonResponse
    {
        $provider = $this->provider($request);

        if (! $provider) {
            return response()->json(['success' => true, 'data' => ['status' => 'none', 'provider' => null]]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $provider->verification_status,
                'provider' => $this->presentSelf($provider),
                'stats' => $this->quickStats($provider),
            ],
        ]);
    }

    /**
     * สมัครเป็นช่าง/ผู้ให้บริการ (multipart)
     *
     * POST /api/v1/provider/register
     */
    public function register(Request $request): JsonResponse
    {
        $user = $request->user();

        if (ServiceProvider::withTrashed()->where('user_id', $user->id)->exists()) {
            return response()->json([
                'success' => false,
                'code' => 'ALREADY_REGISTERED',
                'message' => 'คุณสมัครเป็นผู้ให้บริการไว้แล้ว',
            ], 409);
        }

        $validated = $request->validate([
            'display_name' => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'phone' => ['required', 'string', 'regex:/^0[0-9]{8,9}$/'],
            'id_card_number' => ['required', 'digits:13', function ($attr, $value, $fail) {
                if (! self::validThaiId((string) $value)) {
                    $fail('เลขบัตรประชาชนไม่ถูกต้อง');
                }
            }],
            'id_card_photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'profile_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:3072',
            'categories' => 'required|array|min:1|max:10',
            'categories.*' => 'integer|exists:service_categories,id',
            'gender' => 'nullable|in:female,male',
            // ความถนัดต่อประเภทงาน: skills[หมวด][topics|match|years] — ตัวเลือกที่ไม่มีในสมุดถูกตัดทิ้งใน ProviderSkills
            ...ProviderSkills::rules(),
            'service_areas' => 'required_without:service_all_areas|array|max:20',
            'service_areas.*' => 'integer|exists:service_areas,id',
            'service_all_areas' => 'nullable|boolean',
            'max_distance_km' => 'nullable|numeric|min:1|max:100',
            'bank_name' => 'required|string|max:100',
            'bank_account_number' => ['required', 'string', 'regex:/^[0-9-]{10,20}$/'],
            'bank_account_name' => 'required|string|max:255',
            'working_hours_start' => 'nullable|date_format:H:i',
            'working_hours_end' => 'nullable|date_format:H:i',
            'auto_accept' => 'nullable|boolean',
            'accept_terms' => 'accepted',
        ], [
            'display_name.required' => 'กรุณากรอกชื่อที่ใช้แสดง',
            'phone.required' => 'กรุณากรอกเบอร์โทรศัพท์',
            'phone.regex' => 'เบอร์โทรศัพท์ไม่ถูกต้อง',
            'id_card_number.required' => 'กรุณากรอกเลขบัตรประชาชน',
            'id_card_number.digits' => 'เลขบัตรประชาชนต้องมี 13 หลัก',
            'id_card_photo.required' => 'กรุณาถ่ายรูปบัตรประชาชน',
            'id_card_photo.image' => 'ไฟล์บัตรประชาชนต้องเป็นรูปภาพ',
            'id_card_photo.max' => 'รูปบัตรประชาชนต้องไม่เกิน 5MB',
            'profile_photo.max' => 'รูปโปรไฟล์ต้องไม่เกิน 3MB',
            'categories.required' => 'กรุณาเลือกงานที่รับอย่างน้อย 1 ประเภท',
            'service_areas.required_without' => 'กรุณาเลือกพื้นที่รับงาน หรือเลือกรับงานทุกพื้นที่',
            'bank_name.required' => 'กรุณาเลือกธนาคาร',
            'bank_account_number.required' => 'กรุณากรอกเลขบัญชี',
            'bank_account_number.regex' => 'เลขบัญชีไม่ถูกต้อง',
            'bank_account_name.required' => 'กรุณากรอกชื่อบัญชี',
            'accept_terms.accepted' => 'กรุณายอมรับข้อกำหนดและเงื่อนไข',
        ]);

        // เวลาทำงานรายวัน (แอปรุ่นก่อนส่งแค่ working_hours_start/end)
        $hours = $request->filled('work_schedule') ? $this->hours->fields($request->input('work_schedule')) : [
            'working_hours_start' => $validated['working_hours_start'] ?? null,
            'working_hours_end' => $validated['working_hours_end'] ?? null,
        ];
        $stored = [];

        try {
            $provider = DB::transaction(function () use ($request, $validated, $hours, $user, &$stored) {
                $idCardPath = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('id_card_photo'), 'providers/id-cards', 'local', 2400); // ดิสก์ส่วนตัว (เดิม 'private' ไม่มีอยู่จริง → สมัครพังทุกครั้ง)
                $stored[] = ['local', $idCardPath];

                $profilePath = null;
                if ($request->hasFile('profile_photo')) {
                    $profilePath = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('profile_photo'), 'providers/profiles');
                    $stored[] = ['public', $profilePath];
                }

                // เป็นไรเดอร์อยู่แล้ว → ผูกกัน (ไรเดอร์ = ช่างคนเดียวกัน รับได้ทั้งงานส่งของและงานบริการ)
                $rider = Rider::where('user_id', $user->id)->first();
                $autoAccept = (bool) ($validated['auto_accept'] ?? false);

                $provider = ServiceProvider::create([
                    'user_id' => $user->id,
                    'owner_id' => $user->id,
                    'name' => $validated['display_name'],
                    'display_name' => $validated['display_name'],
                    'description' => $validated['description'] ?? null,
                    'phone' => $validated['phone'],
                    'gender' => $validated['gender'] ?? null,
                    'email' => $user->email,
                    'profile_photo' => $profilePath,
                    'id_card_number' => $validated['id_card_number'],
                    'id_card_photo' => $idCardPath,
                    'bank_name' => $validated['bank_name'],
                    'bank_account_number' => preg_replace('/\D/', '', $validated['bank_account_number']),
                    'bank_account_name' => $validated['bank_account_name'],
                    'auto_accept_bookings' => $autoAccept,
                    'service_all_areas' => (bool) ($validated['service_all_areas'] ?? false),
                    'max_distance_km' => $validated['max_distance_km'] ?? 20,
                    'rider_id' => $rider?->id,
                    'status' => 'offline',
                    'verification_status' => 'pending',
                    'is_verified' => false,
                    'is_active' => false,
                ] + $hours);

                $provider->categories()->sync($this->skills->syncPayload($validated['categories'], $validated['skills'] ?? null));
                $provider->areas()->sync(array_unique($validated['service_areas'] ?? []));

                if ($rider) {
                    $rider->update([
                        'rider_type' => 'both',
                        'service_provider_id' => $provider->id,
                        'service_categories' => array_values(array_unique($validated['categories'])),
                    ]);
                }

                return $provider;
            });
        } catch (\Throwable $e) {
            // ลบไฟล์ที่อัปโหลดไปแล้ว (ธุรกรรมย้อนแล้ว ไฟล์ไม่ย้อนตาม)
            foreach ($stored as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }
            Log::error('Provider API register failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'สมัครไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'ส่งใบสมัครแล้ว ทีมงานจะตรวจสอบภายใน 1-2 วันทำการ',
            'data' => ['status' => 'pending', 'provider' => $this->presentSelf($provider->fresh(['categories', 'areas']))],
        ], 201);
    }

    /**
     * แก้โปรไฟล์ช่าง (multipart หรือ JSON)
     *
     * POST /api/v1/provider/profile
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        if (! $provider) {
            return $this->notRegistered();
        }

        $validated = $request->validate([
            'display_name' => 'sometimes|required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'phone' => ['sometimes', 'required', 'string', 'regex:/^0[0-9]{8,9}$/'],
            'profile_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:3072',
            'categories' => 'sometimes|array|min:1|max:10',
            'categories.*' => 'integer|exists:service_categories,id',
            'gender' => 'nullable|in:female,male',
            // ความถนัดต่อประเภทงาน: skills[หมวด][topics|match|years] — ตัวเลือกที่ไม่มีในสมุดถูกตัดทิ้งใน ProviderSkills
            ...ProviderSkills::rules(),
            // nullable: แอปส่ง '' (→ null) เพื่อล้างพื้นที่ทั้งหมดผ่าน multipart
            'service_areas' => 'sometimes|nullable|array|max:20',
            'service_areas.*' => 'integer|exists:service_areas,id',
            'service_all_areas' => 'sometimes|boolean',
            'max_distance_km' => 'sometimes|numeric|min:1|max:100',
            'working_hours_start' => 'nullable|date_format:H:i',
            'working_hours_end' => 'nullable|date_format:H:i',
            'auto_accept' => 'sometimes|boolean',
            'bank_name' => 'sometimes|required|string|max:100',
            'bank_account_number' => ['sometimes', 'required', 'string', 'regex:/^[0-9-]{10,20}$/'],
            'bank_account_name' => 'sometimes|required|string|max:255',
        ], [
            'phone.regex' => 'เบอร์โทรศัพท์ไม่ถูกต้อง',
            'categories.min' => 'กรุณาเลือกงานที่รับอย่างน้อย 1 ประเภท',
            'bank_account_number.regex' => 'เลขบัญชีไม่ถูกต้อง',
        ]);

        $hours = match (true) {
            $request->filled('work_schedule') => $this->hours->fields($request->input('work_schedule')),
            $request->hasAny(['working_hours_start', 'working_hours_end']) => $this->hours->legacyFields(
                $provider,
                $request->has('working_hours_start') ? ($validated['working_hours_start'] ?? null) : $provider->working_hours_start,
                $request->has('working_hours_end') ? ($validated['working_hours_end'] ?? null) : $provider->working_hours_end
            ),
            default => [],
        };

        $oldPhoto = $provider->profile_photo;
        $newPhoto = null;

        try {
            DB::transaction(function () use ($request, $validated, $hours, $provider, &$newPhoto) {
                $fields = collect($validated)->only([
                    'display_name', 'description', 'phone', 'gender', 'service_all_areas', 'max_distance_km',
                    'bank_name', 'bank_account_name',
                ])->all() + $hours;

                if (isset($validated['display_name'])) {
                    $fields['name'] = $validated['display_name'];
                }
                if (isset($validated['bank_account_number'])) {
                    $fields['bank_account_number'] = preg_replace('/\D/', '', $validated['bank_account_number']);
                }
                if (array_key_exists('auto_accept', $validated)) {
                    $fields['auto_accept_bookings'] = (bool) $validated['auto_accept'];
                }
                if ($request->hasFile('profile_photo')) {
                    $newPhoto = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('profile_photo'), 'providers/profiles');
                    $fields['profile_photo'] = $newPhoto;
                }

                $provider->update($fields);

                if (isset($validated['categories'])) {
                    $provider->categories()->sync($this->skills->syncPayload($validated['categories'], $validated['skills'] ?? null));
                }
                if (array_key_exists('service_areas', $validated)) {
                    $provider->areas()->sync(array_unique($validated['service_areas'] ?? []));
                }
            });
        } catch (\Throwable $e) {
            // บันทึกไม่สำเร็จ → ลบรูปใหม่ที่อัปไปแล้ว ไม่ให้ค้างในดิสก์
            if ($newPhoto) {
                Storage::disk('public')->delete($newPhoto);
            }
            throw $e;
        }

        if ($newPhoto && $oldPhoto && $oldPhoto !== $newPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return response()->json([
            'success' => true,
            'message' => 'บันทึกข้อมูลแล้ว',
            'data' => $this->presentSelf($provider->fresh(['categories', 'areas'])),
        ]);
    }

    /**
     * เปิด/ปิดรับงาน
     *
     * POST /api/v1/provider/availability {online: bool, latitude?, longitude?}
     */
    public function availability(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        if (! $provider) {
            return $this->notRegistered();
        }

        $validated = $request->validate([
            'online' => 'required|boolean',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $result = app(ProviderAvailability::class)->set(
            $provider,
            (bool) $validated['online'],
            isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            isset($validated['longitude']) ? (float) $validated['longitude'] : null,
        );

        if (! $result['ok']) {
            return response()->json(['success' => false, 'code' => $result['code'], 'message' => $result['message']], $result['http']);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => ['status' => $result['status']],
        ]);
    }

    /**
     * ส่งตำแหน่งตอนว่าง (ใช้จับคู่งานใกล้ตัว)
     *
     * POST /api/v1/provider/location {latitude, longitude}
     */
    public function location(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        if (! $provider) {
            return $this->notRegistered();
        }

        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $provider->update([
            'current_latitude' => $validated['latitude'],
            'current_longitude' => $validated['longitude'],
            'last_location_update' => now(),
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * รายการงาน
     *
     * GET /api/v1/provider/bookings?tab=new|active|history
     */
    public function bookings(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        if (! $provider) {
            return $this->notRegistered();
        }

        $tab = $request->query('tab', 'active');
        $statuses = match ($tab) {
            'new' => ServiceBooking::AWAITING_PROVIDER_STATUSES,
            'history' => ['completed', 'cancelled', 'provider_rejected'],
            default => ServiceBooking::COMPLETABLE_STATUSES,
        };

        $query = ServiceBooking::where('provider_id', $provider->id)
            ->whereIn('status', $statuses)
            ->with(['service:id,name,category_id,duration_minutes,images', 'service.category:id,name,icon,color', 'category:id,name,icon,color', 'locations']);

        $query = $tab === 'history' ? $query->latest('updated_at') : $query->orderBy('scheduled_at');

        $page = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => [
                'items' => collect($page->items())->map(fn ($b) => $this->presentBooking($b, false))->values(),
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'total' => $page->total(),
                ],
                'counts' => [
                    'new' => ServiceBooking::where('provider_id', $provider->id)->whereIn('status', ServiceBooking::AWAITING_PROVIDER_STATUSES)->count(),
                    'active' => ServiceBooking::where('provider_id', $provider->id)->whereIn('status', ServiceBooking::COMPLETABLE_STATUSES)->count(),
                ],
            ],
        ]);
    }

    /**
     * รายละเอียดงาน (เปิดดู = บันทึกว่าช่างเห็นงานแล้ว)
     *
     * GET /api/v1/provider/bookings/{booking}
     */
    public function showBooking(Request $request, ServiceBooking $booking): JsonResponse
    {
        $provider = $this->provider($request);
        if (! $provider || (int) $booking->provider_id !== (int) $provider->id) {
            return $this->forbidden();
        }

        $booking->markAsViewed();
        $booking->load(['service.category', 'category', 'locations', 'items', 'user:id,name']);

        return response()->json(['success' => true, 'data' => $this->presentBooking($booking, true)]);
    }

    /**
     * POST /api/v1/provider/bookings/{booking}/start-journey
     */
    public function startJourney(Request $request, ServiceBooking $booking): JsonResponse
    {
        return $this->lifecycle($request, $booking, fn () => $this->bookingService->startJourney($booking), 'เริ่มเดินทางแล้ว ลูกค้าได้รับแจ้งเตือน');
    }

    /**
     * POST /api/v1/provider/bookings/{booking}/start-service
     */
    public function startService(Request $request, ServiceBooking $booking): JsonResponse
    {
        return $this->lifecycle($request, $booking, fn () => $this->bookingService->startService($booking), 'เริ่มงานแล้ว');
    }

    /**
     * POST /api/v1/provider/bookings/{booking}/complete
     */
    public function complete(Request $request, ServiceBooking $booking): JsonResponse
    {
        return $this->lifecycle($request, $booking, fn () => $this->bookingService->completeService($booking),
            fn () => $booking->isCallFee() ? $this->jobPayments->doneText($booking) : 'จบงานแล้ว รายได้เข้ากระเป๋าเงินของคุณ');
    }

    /**
     * คืนค่างานที่ลูกค้าจ่ายผ่านแพลตฟอร์มเต็มจำนวน
     *
     * POST /api/v1/provider/bookings/{booking}/payment/return
     */
    public function returnPayment(Request $request, ServiceBooking $booking): JsonResponse
    {
        return $this->lifecycle($request, $booking, fn () => $this->jobPayments->giveBack($booking, (int) $booking->provider_id), 'คืนค่างานให้ลูกค้าแล้ว');
    }

    /**
     * รายได้ย้อนหลัง
     *
     * GET /api/v1/provider/earnings?days=30
     */
    public function earnings(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        if (! $provider) {
            return $this->notRegistered();
        }

        $days = min(365, max(1, (int) $request->query('days', 30)));
        $from = now()->subDays($days - 1)->startOfDay();

        $base = ServiceBooking::where('provider_id', $provider->id)
            ->where('status', 'completed')
            ->where('completed_at', '>=', $from);

        $summary = $this->income->since($provider, $from);
        $today = $this->income->summary($provider, 'today');
        $daily = collect($summary['daily'])->sortByDesc('date')->values()
            ->map(fn (array $day) => ['date' => $day['date'], 'total' => $day['wallet'], 'jobs' => $day['jobs']]);

        $recent = (clone $base)->with(['service:id,name', 'category:id,name', 'jobPayment'])->latest('completed_at')->limit(20)->get()
            ->map(fn ($b) => [
                'id' => $b->id,
                'booking_number' => $b->booking_number,
                'service_name' => $b->display_name,
                'agreed_price' => $b->agreed_price !== null ? round((float) $b->agreed_price, 2) : null,
                'completed_at' => optional($b->completed_at)->toIso8601String(),
                'earnings' => ProviderIncome::ofJob($b)['wallet'],
                'held' => ProviderIncome::ofJob($b)['held'],
                'via_platform' => $b->jobPayment !== null,
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'days' => $days,
                'total' => $summary['wallet'],
                'jobs' => $summary['jobs'],
                // ค่างานที่จบแล้วแต่ยังพักไว้ในระบบ (ก่อนหัก GP)
                'held' => $summary['held'],
                // ค่างานที่ตกลงกับลูกค้าเอง (รับเงินโดยตรง ไม่ผ่านระบบ)
                'agreed_total' => $summary['direct'],
                'today' => $today['wallet'],
                'lifetime' => round((float) ($provider->total_earnings ?? 0), 2),
                'daily' => $daily,
                'recent' => $recent,
            ],
        ]);
    }

    // ===========================================
    // ภายใน
    // ===========================================

    /**
     * รับไปแล้วแต่ไปไม่ได้ → คืนงานให้ระบบหาคนใหม่
     *
     * POST /api/v1/provider/bookings/{booking}/withdraw {reason}
     */
    public function withdraw(Request $request, ServiceBooking $booking): JsonResponse
    {
        $provider = $this->provider($request);
        if (! $provider || (int) $booking->provider_id !== (int) $provider->id) {
            return $this->forbidden();
        }
        $validated = $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'กรุณาบอกเหตุผลสั้น ๆ']);

        try {
            $this->bookingService->withdrawBooking($booking, $validated['reason'], (int) $provider->id);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'คืนงานแล้ว ระบบกำลังหาคนใหม่ให้ลูกค้า']);
    }

    /**
     * ส่งสรุปราคา/เวลาที่คุยกันได้ ให้ลูกค้ายืนยัน
     *
     * POST /api/v1/provider/bookings/{booking}/agreement {price?, scheduled_at?, note?}
     */
    public function proposeAgreement(Request $request, ServiceBooking $booking): JsonResponse
    {
        $terms = $this->validateAgreement($request);

        return $this->lifecycle($request, $booking, fn () => $this->bookingService->proposeAgreement($booking, BookingIntakePresenter::PROVIDER, $terms), 'ส่งให้ลูกค้ายืนยันแล้ว');
    }

    /**
     * ตอบข้อเสนอของลูกค้า
     *
     * POST /api/v1/provider/bookings/{booking}/agreement/respond {accept, proposed_at?}
     */
    public function respondAgreement(Request $request, ServiceBooking $booking): JsonResponse
    {
        $validated = $request->validate(['accept' => 'required|boolean', 'proposed_at' => 'nullable|string|max:40']);

        return $this->lifecycle(
            $request,
            $booking,
            fn () => $this->bookingService->respondAgreement($booking, BookingIntakePresenter::PROVIDER, (bool) $validated['accept'], $validated['proposed_at'] ?? null),
            $validated['accept'] ? 'ตกลงแล้ว' : 'บอกลูกค้าแล้วว่าขอคุยเพิ่ม'
        );
    }

    /**
     * รันขั้นตอนงาน (เดินทาง/เริ่ม/จบ) ของช่างเจ้าของงาน — ข้อผิดพลาดจาก state guard ตอบ 422 ภาษาไทย
     */
    protected function lifecycle(Request $request, ServiceBooking $booking, callable $action, string|\Closure $message): JsonResponse
    {
        $provider = $this->provider($request);
        if (! $provider || (int) $booking->provider_id !== (int) $provider->id) {
            return $this->forbidden();
        }

        try {
            $action();
        } catch (\Throwable $e) {
            // state guard ของระบบโยน \Exception ข้อความไทย — อย่างอื่นไม่ส่งข้อความดิบให้แอป
            $domain = in_array(get_class($e), [\Exception::class, \DomainException::class], true);
            if (! $domain) {
                report($e);
            }

            return response()->json([
                'success' => false,
                'message' => $domain ? $e->getMessage() : 'ระบบขัดข้อง กรุณาลองใหม่อีกครั้ง',
            ], 422);
        }

        $booking->refresh()->load(['service.category', 'locations', 'items', 'user:id,name']);

        return response()->json([
            'success' => true,
            'message' => $message instanceof \Closure ? $message() : $message,
            'data' => $this->presentBooking($booking, true),
        ]);
    }

    protected function provider(Request $request): ?ServiceProvider
    {
        return ServiceProvider::where('user_id', $request->user()->id)->first();
    }

    protected function notRegistered(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => 'NOT_PROVIDER',
            'message' => 'กรุณาสมัครเป็นผู้ให้บริการก่อน',
        ], 403);
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึงงานนี้'], 403);
    }

    /**
     * ข้อมูลช่างของตัวเอง (เห็นบัญชีธนาคารแบบปิดบางส่วน)
     */
    protected function presentSelf(ServiceProvider $provider): array
    {
        $provider->loadMissing(['categories:id,name,icon,color', 'areas:id,name,province']);
        $account = (string) $provider->bank_account_number;

        return [
            'id' => $provider->id,
            'display_name' => $provider->display_name ?: $provider->name,
            'description' => $provider->description,
            'phone' => $provider->phone,
            'gender' => $provider->gender,
            'profile_photo_url' => $provider->profile_photo ? Storage::disk('public')->url($provider->profile_photo) : null,
            'verification_status' => $provider->verification_status,
            // เหตุผลที่ทีมงานไม่อนุมัติ — แอปแสดงให้ช่างแก้แล้วสมัครใหม่
            'rejection_reason' => $provider->verification_status === 'rejected' ? $provider->rejection_reason : null,
            'is_active' => (bool) $provider->is_active,
            'status' => $provider->status,
            'rating' => round((float) $provider->rating, 1),
            'total_reviews' => (int) $provider->total_reviews,
            'total_bookings' => (int) $provider->total_bookings,
            'acceptance_rate' => round((float) $provider->acceptance_rate, 0),
            'auto_accept' => (bool) $provider->auto_accept_bookings,
            'service_all_areas' => (bool) $provider->service_all_areas,
            'max_distance_km' => (float) ($provider->max_distance_km ?: 20),
            'working_hours_start' => $provider->working_hours_start ? substr((string) $provider->working_hours_start, 0, 5) : null,
            'working_hours_end' => $provider->working_hours_end ? substr((string) $provider->working_hours_end, 0, 5) : null,
            // เวลาทำงานรายวัน + ตอนนี้อยู่ในเวลาไหม
            'work_hours' => $this->hours->present($provider),
            'is_rider' => $provider->rider_id !== null,
            'categories' => $provider->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'icon' => $c->icon, 'color' => $c->color, 'skills' => $this->skills->saved($c)])->values(),
            'areas' => $provider->areas->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'province' => $a->province])->values(),
            'bank' => [
                'name' => $provider->bank_name,
                'account_name' => $provider->bank_account_name,
                'account_masked' => $account !== '' ? str_repeat('•', max(0, strlen($account) - 4)).substr($account, -4) : null,
            ],
        ];
    }

    protected function quickStats(ServiceProvider $provider): array
    {
        return [
            'new' => $provider->bookings()->whereIn('status', ServiceBooking::AWAITING_PROVIDER_STATUSES)->count(),
            'active' => $provider->bookings()->whereIn('status', ServiceBooking::COMPLETABLE_STATUSES)->count(),
            'today_earnings' => $this->income->summary($provider, 'today')['wallet'],
        ];
    }

    /**
     * ข้อมูลงานสำหรับช่าง
     *
     * 🛡️ เบอร์/ชื่อผู้ติดต่อ/ห้อง ของลูกค้า เปิดเฉพาะหลังช่างรับงานแล้ว (ก่อนรับเห็นแค่ย่าน+ระยะ)
     */
    protected function presentBooking(ServiceBooking $booking, bool $detail): array
    {
        $location = $booking->locations->firstWhere('type', 'service_location') ?? $booking->locations->first();
        $accepted = in_array($booking->status, ServiceBooking::COMPLETABLE_STATUSES, true) || $booking->status === 'completed';
        $category = $booking->category ?? $booking->service?->category;

        $data = [
            'id' => $booking->id,
            'booking_number' => $booking->booking_number,
            'status' => $booking->status,
            'status_text' => $booking->status_text,
            'scheduled_at' => optional($booking->scheduled_at)->toIso8601String(),
            'response_deadline' => optional($booking->provider_response_deadline)->toIso8601String(),
            'duration_minutes' => (int) ($booking->service_duration_minutes ?: ($booking->service->duration_minutes ?? 0)),
            'distance_km' => $booking->distance_km !== null ? round((float) $booking->distance_km, 1) : null,
            'total_amount' => round((float) $booking->total_amount, 2),
            'provider_earnings' => round((float) $booking->provider_earnings, 2),
            'payment_status' => $booking->payment_status,
            'call_fee_model' => $booking->isCallFee(),
            // งานที่เรียกจากหมวดอาชีพไม่มี service → ใช้ชื่อหมวดแทน (แอปทุกรุ่นอ่านช่องนี้เป็นชื่องาน)
            'service' => $booking->service || $category ? [
                'id' => $booking->service?->id,
                'name' => $booking->display_name,
                'category' => $category ? [
                    'name' => $category->name,
                    'icon' => $category->icon,
                    'color' => $category->color,
                ] : null,
            ] : null,
            'job' => $this->intakePresenter->present($booking, BookingIntakePresenter::PROVIDER),
            'location' => $location ? [
                // ก่อนรับงาน ปัดพิกัดเหลือ 2 ตำแหน่ง (~1 กม.) พอให้รู้ย่าน ไม่ชี้บ้านลูกค้า
                'latitude' => $accepted ? (float) $location->latitude : round((float) $location->latitude, 2),
                'longitude' => $accepted ? (float) $location->longitude : round((float) $location->longitude, 2),
                'address' => $accepted ? $location->address : $this->roughArea((string) $location->address),
                'building_name' => $accepted ? $location->building_name : null,
                'floor_number' => $accepted ? $location->floor_number : null,
                'room_number' => $accepted ? $location->room_number : null,
                'landmark' => $location->landmark,
            ] : null,
            'actions' => [
                'can_accept' => $booking->isAwaitingProvider(),
                'can_reject' => $booking->isAwaitingProvider(),
                'can_start_journey' => $booking->status === 'provider_accepted' && $booking->payment_status === 'paid',
                'can_start_service' => in_array($booking->status, ['provider_accepted', 'provider_on_way'], true) && $booking->payment_status === 'paid',
                'can_complete' => $booking->canComplete(),
            ],
        ];

        if ($detail) {
            // โน้ตลูกค้ามักมีเบอร์/ทางเข้าบ้าน — เปิดหลังรับงานเท่านั้น
            $data['customer_notes'] = $accepted ? $booking->customer_notes : null;
            $data['provider_notes'] = $booking->provider_notes;
            $data['items'] = $booking->items->map(fn ($i) => [
                'name' => $i->name,
                'quantity' => (int) ($i->quantity ?? 1),
                'price' => round((float) ($i->subtotal ?? 0), 2),
            ])->values();
            $data['customer'] = [
                'name' => $accepted ? ($location->contact_name ?? $booking->user->name ?? 'ลูกค้า') : 'ลูกค้า',
                'phone' => $accepted ? ($location->contact_phone ?? null) : null,
            ];
            $data['rating'] = $booking->rating;
            $data['review'] = $booking->review;
        }

        return $data;
    }

    /**
     * ตัดที่อยู่ให้เหลือแค่ย่าน (ส่วนท้าย 2 ส่วน) ก่อนช่างรับงาน
     */
    protected function roughArea(string $address): ?string
    {
        return BookingIntakePresenter::roughArea($address);
    }

    /**
     * ตรวจเลขบัตรประชาชนไทย (หลักที่ 13 = checksum)
     */
    public static function validThaiId(string $id): bool
    {
        if (! preg_match('/^\d{13}$/', $id)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $id[$i] * (13 - $i);
        }

        return (11 - ($sum % 11)) % 10 === (int) $id[12];
    }

    /**
     * ธนาคารที่รองรับ
     */
    public const BANKS = [
        'ธนาคารกสิกรไทย',
        'ธนาคารไทยพาณิชย์',
        'ธนาคารกรุงเทพ',
        'ธนาคารกรุงไทย',
        'ธนาคารกรุงศรีอยุธยา',
        'ธนาคารทหารไทยธนชาต',
        'ธนาคารออมสิน',
        'ธนาคารเพื่อการเกษตรและสหกรณ์การเกษตร',
        'ธนาคารอาคารสงเคราะห์',
        'ธนาคารยูโอบี',
        'ธนาคารซีไอเอ็มบี ไทย',
        'ธนาคารเกียรตินาคินภัทร',
        'ธนาคารแลนด์ แอนด์ เฮ้าส์',
        'ธนาคารทิสโก้',
    ];
}
