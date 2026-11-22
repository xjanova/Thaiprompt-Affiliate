<?php

namespace App\Services;

use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingItem;
use App\Models\ServiceBookingLocation;
use App\Models\ServiceBookingTracking;
use App\Models\ServiceProvider;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ServiceBookingService
 *
 * บริการหลักสำหรับ Service Booking System
 * จัดการการจอง, มอบหมายผู้ให้บริการ, ชำระเงิน, tracking
 */
class ServiceBookingService
{
    public function __construct(
        protected ServicePricingService $pricingService,
        protected ServiceBookingNotificationService $notificationService,
        protected GoogleMapsService $mapsService,
        protected WalletService $walletService
    ) {}

    /**
     * สร้างการจองบริการ
     *
     * @param  array  $data  ข้อมูลการจอง
     *
     * @throws \Exception
     */
    public function createBooking(array $data): ServiceBooking
    {
        return DB::transaction(function () use ($data) {
            $user = $data['user'] ?? auth()->user();
            $service = Service::findOrFail($data['service_id']);

            // ตรวจสอบว่าบริการต้องการ location หรือไม่
            if ($service->requires_location && (! isset($data['customer_latitude']) || ! isset($data['customer_longitude']))) {
                throw new \Exception('บริการนี้ต้องระบุตำแหน่ง GPS');
            }

            // คำนวณระยะทาง (ถ้ามีตำแหน่ง)
            $distanceKm = 0;
            if (isset($data['customer_latitude']) && isset($data['provider_latitude'])) {
                $distanceKm = $this->calculateDistance(
                    $data['provider_latitude'],
                    $data['provider_longitude'],
                    $data['customer_latitude'],
                    $data['customer_longitude']
                );
            }

            // คำนวณราคาออฟชั่น
            $optionsPricing = $this->pricingService->calculateOptionsPrice(
                $service,
                $data['selected_options'] ?? []
            );

            // คำนวณราคารวม
            $pricing = $this->pricingService->calculateTotalPrice([
                'base_price' => $service->base_price,
                'distance_km' => $distanceKm,
                'service_id' => $service->id,
                'options_price' => $optionsPricing['total_price'],
                'discount_amount' => $data['discount_amount'] ?? 0,
            ]);

            // คำนวณค่าธรรมเนียม (Platform Fee + Provider PV)
            $totalAmount = $pricing['total_amount'];
            $platformFeePercentage = $service->platform_fee_percentage ?? 10.00;
            $providerPvPercentage = $service->provider_pv_percentage ?? 5.00;

            $platformFeeAmount = $totalAmount * ($platformFeePercentage / 100);
            $providerPvAmount = $totalAmount * ($providerPvPercentage / 100);
            $providerEarnings = $totalAmount - $platformFeeAmount - $providerPvAmount;
            $systemRevenue = $platformFeeAmount + $providerPvAmount;

            // สร้างการจอง (พร้อม snapshot ค่าธรรมเนียม)
            $booking = ServiceBooking::create([
                'user_id' => $user->id,
                'service_id' => $service->id,
                'scheduled_at' => $data['scheduled_at'],
                'service_duration_minutes' => $service->duration_minutes,
                'base_price' => $pricing['base_price'],
                'distance_km' => $pricing['distance_km'],
                'distance_price' => $pricing['distance_price'],
                'options_price' => $pricing['options_price'],
                'subtotal' => $pricing['subtotal'],
                'tax_amount' => $pricing['tax_amount'],
                'discount_amount' => $pricing['discount_amount'],
                'total_amount' => $pricing['total_amount'],
                // Platform Fee & Provider PV (snapshot ณ เวลาจอง)
                'platform_fee_percentage' => $platformFeePercentage,
                'platform_fee_amount' => round($platformFeeAmount, 2),
                'provider_pv_percentage' => $providerPvPercentage,
                'provider_pv_amount' => round($providerPvAmount, 2),
                'provider_earnings' => round($providerEarnings, 2),
                'system_revenue' => round($systemRevenue, 2),
                // อื่นๆ
                'payment_method' => $data['payment_method'] ?? 'wallet',
                'payment_status' => 'pending',
                'status' => 'pending',
                'customer_notes' => $data['customer_notes'] ?? null,
                'metadata' => [
                    'selected_options' => $data['selected_options'] ?? [],
                    'pricing_breakdown' => $pricing,
                    'fee_breakdown' => [
                        'platform_fee' => round($platformFeeAmount, 2),
                        'provider_pv' => round($providerPvAmount, 2),
                        'provider_earnings' => round($providerEarnings, 2),
                        'system_revenue' => round($systemRevenue, 2),
                    ],
                ],
            ]);

            // สร้างรายการย่อย
            $this->createBookingItems($booking, $service, $optionsPricing);

            // บันทึกตำแหน่ง GPS
            if (isset($data['customer_latitude'])) {
                $this->saveCustomerLocation($booking, $data);
            }

            // Log action
            $booking->logAction('created', [
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $booking;
        });
    }

    /**
     * คำนวณระยะทางระหว่าง 2 จุด (km)
     *
     * ใช้ Google Maps Directions API เพื่อคำนวณระยะทางจริงตามถนน
     * ถ้า Google Maps API ไม่พร้อมใช้งาน จะ fallback เป็น Haversine formula
     *
     * @param  float  $lat1  ละติจูดจุดเริ่มต้น
     * @param  float  $lng1  ลองจิจูดจุดเริ่มต้น
     * @param  float  $lat2  ละติจูดจุดปลายทาง
     * @param  float  $lng2  ลองจิจูดจุดปลายทาง
     * @param  string  $mode  โหมดการเดินทาง (driving, walking, bicycling, transit)
     * @return float ระยะทาง (กิโลเมตร)
     */
    public function calculateDistance(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2,
        string $mode = 'driving'
    ): float {
        try {
            // ใช้ Google Maps API เพื่อคำนวณระยะทางจริงตามถนน
            $directions = $this->mapsService->getDirections(
                ['lat' => $lat1, 'lng' => $lng1],
                ['lat' => $lat2, 'lng' => $lng2],
                $mode
            );

            // แปลงจาก meters เป็น kilometers
            $distanceKm = $directions['distance']['value'] / 1000;

            return round($distanceKm, 2);
        } catch (\Exception $e) {
            // Fallback: ใช้ Haversine formula ถ้า Google Maps API ไม่พร้อมใช้งาน
            \Log::warning('Google Maps API failed in ServiceBookingService, using Haversine fallback', [
                'error' => $e->getMessage(),
                'coordinates' => compact('lat1', 'lng1', 'lat2', 'lng2'),
            ]);

            return $this->calculateDistanceHaversine($lat1, $lng1, $lat2, $lng2);
        }
    }

    /**
     * คำนวณระยะทางแบบเส้นตรงด้วย Haversine formula (km)
     *
     * ⚠️ หมายเหตุ: ใช้เป็น fallback เท่านั้น ไม่ใช่ระยะทางจริงตามถนน
     * ระยะทางจริงตามถนนอาจมากกว่า 20-50% ขึ้นอยู่กับภูมิประเทศ
     */
    protected function calculateDistanceHaversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371; // km

        $latFrom = deg2rad($lat1);
        $lonFrom = deg2rad($lng1);
        $latTo = deg2rad($lat2);
        $lonTo = deg2rad($lng2);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));

        return round($angle * $earthRadius, 2);
    }

    /**
     * ชำระเงินการจอง (ตอนนี้รองรับเฉพาะกระเป๋าเงิน — เหรียญ TPIX เติมเข้ากระเป๋าก่อนแล้วจ่ายผ่านเส้นนี้)
     *
     * ล็อกแถวการจอง + กระเป๋า → กดซ้ำ/สองแท็บพร้อมกันหักเงินครั้งเดียว
     * (เดิมเรียก WalletService::deduct ซึ่งไม่มีอยู่จริง — จ่ายผ่านกระเป๋าไม่เคยสำเร็จ)
     *
     * @throws \Exception ข้อความภาษาไทยสำหรับแสดงผู้ใช้
     */
    public function processPayment(ServiceBooking $booking, string $paymentMethod = 'wallet'): ?WalletTransaction
    {
        if ($paymentMethod !== 'wallet') {
            throw new \Exception('ยังไม่รองรับวิธีชำระเงินนี้ กรุณาชำระผ่านกระเป๋าเงินหรือเหรียญ TPIX');
        }

        $transaction = DB::transaction(function () use ($booking) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new \Exception('ไม่พบการจองนี้');
            }

            if ($locked->payment_status === 'paid') {
                throw new \Exception('การจองนี้ชำระเงินแล้ว');
            }

            if (in_array($locked->status, ['cancelled', 'completed'], true)) {
                throw new \Exception('การจองนี้ปิดไปแล้ว ชำระเงินไม่ได้');
            }

            $amount = round((float) $locked->total_amount, 2);
            $walletTransaction = null;

            if ($amount > 0) {
                $user = $locked->user;
                if (! $user) {
                    throw new \Exception('ไม่พบผู้จองของรายการนี้');
                }

                $wallet = Wallet::whereKey($this->walletService->getOrCreateWallet($user)->id)->lockForUpdate()->first();

                if (! $wallet || ! $wallet->isActive()) {
                    throw new \Exception('กระเป๋าเงินของคุณใช้งานไม่ได้ในขณะนี้');
                }

                if ((float) $wallet->balance < $amount) {
                    throw new \Exception('ยอดเงินในกระเป๋าไม่เพียงพอ (ต้องชำระ ฿'.number_format($amount, 2)
                        .' คงเหลือ ฿'.number_format((float) $wallet->balance, 2).')');
                }

                $walletTransaction = $this->walletService->deductForService(
                    $wallet,
                    $amount,
                    "ชำระค่าบริการ #{$locked->booking_number}",
                    'service_booking',
                    $locked->id,
                    [
                        'booking_id' => $locked->id,
                        'service_id' => $locked->service_id,
                    ]
                );
            }

            $locked->forceFill([
                'payment_method' => 'wallet',
                'payment_status' => 'paid',
                'metadata' => array_merge($locked->metadata ?? [], [
                    'wallet_transaction_id' => $walletTransaction?->id,
                    'paid_amount' => $amount,
                    'paid_at' => now()->toIso8601String(),
                ]),
            ])->save();

            $locked->logAction('payment_completed', [
                'wallet_transaction_id' => $walletTransaction?->id,
            ]);

            // อัพเดทสถานะเป็น paid (พร้อมมอบหมาย provider)
            $locked->updateStatus('paid');

            return $walletTransaction;
        });

        $booking->refresh();

        return $transaction;
    }

    /**
     * มอบหมายผู้ให้บริการ
     *
     * @throws \Exception
     */
    public function assignProvider(
        ServiceBooking $booking,
        ?ServiceProvider $provider = null,
        int $responseMinutes = 15
    ): bool {
        return DB::transaction(function () use ($booking, $provider, $responseMinutes) {
            // ถ้าไม่ระบุ provider ให้หาอัตโนมัติ
            if (! $provider) {
                $provider = $this->findAvailableProvider($booking);

                if (! $provider) {
                    throw new \Exception('ไม่พบผู้ให้บริการที่พร้อมรับงาน');
                }
            }

            // ตรวจสอบว่า provider พร้อมรับงานหรือไม่
            if (! $provider->isAvailable()) {
                throw new \Exception('ผู้ให้บริการไม่พร้อมรับงานในขณะนี้');
            }

            // มอบหมายและแจ้งเตือน
            $booking->notifyProvider($provider, $responseMinutes);

            // ส่ง notification
            $results = $this->notificationService->notifyNewBooking($booking, $provider);

            // ตั้งเวลา provider เป็น busy
            $provider->setBusy();

            Log::info('Provider assigned', [
                'booking_id' => $booking->id,
                'provider_id' => $provider->id,
                'notification_results' => $results,
            ]);

            return true;
        });
    }

    /**
     * หาผู้ให้บริการที่พร้อมรับงาน
     *
     * Algorithm:
     * 1. กรองเฉพาะ Provider ที่ active และ available
     * 2. กรองตาม Service Category (Provider ต้องให้บริการในหมวดหมู่นั้น)
     * 3. กรองตามพื้นที่ให้บริการ (Service Area)
     * 4. คำนวณคะแนนจาก:
     *    - ระยะทาง (ยิ่งใกล้ยิ่งดี) - weight 40%
     *    - Rating (ยิ่งสูงยิ่งดี) - weight 30%
     *    - Response Rate (ยิ่งสูงยิ่งดี) - weight 20%
     *    - Auto-accept enabled (bonus) - weight 10%
     * 5. เรียงตามคะแนนสูงสุด
     *
     * @param  int  $maxProviders  จำนวน providers สูงสุดที่จะค้นหา
     */
    protected function findAvailableProvider(ServiceBooking $booking, int $maxProviders = 10): ?ServiceProvider
    {
        // ดึงตำแหน่งลูกค้า
        $customerLocation = $booking->locations()->where('type', 'service_location')->first();
        $service = $booking->service;

        // Query providers พื้นฐาน
        $query = ServiceProvider::query()
            ->where('status', 'available')
            ->where('is_active', true)
            ->where('verification_status', 'approved');

        // กรองตาม Service Category (ถ้ามี)
        if ($service && $service->category_id) {
            $query->whereHas('categories', function ($q) use ($service) {
                $q->where('service_categories.id', $service->category_id);
            });
        }

        // กรองตามพื้นที่ให้บริการ (ถ้ามีตำแหน่งลูกค้า)
        if ($customerLocation) {
            // หา providers ที่ให้บริการในพื้นที่นั้น
            $query->where(function ($q) use ($customerLocation) {
                $q->whereHas('areas', function ($areaQuery) use ($customerLocation) {
                    // ตรวจสอบว่าอยู่ในรัศมีของ service area
                    $areaQuery->whereRaw(
                        'ST_Distance_Sphere(
                            POINT(longitude, latitude),
                            POINT(?, ?)
                        ) <= radius_km * 1000',
                        [$customerLocation->longitude, $customerLocation->latitude]
                    );
                })
                // หรือ provider ที่ให้บริการทุกพื้นที่
                    ->orWhere('service_all_areas', true);
            });
        }

        // ดึง providers ที่ผ่านเกณฑ์
        $providers = $query->limit($maxProviders)->get();

        if ($providers->isEmpty()) {
            Log::info('No available providers found', [
                'booking_id' => $booking->id,
                'service_id' => $booking->service_id,
            ]);

            return null;
        }

        // คำนวณคะแนนและเรียงลำดับ
        $scoredProviders = $providers->map(function ($provider) use ($customerLocation) {
            $score = 0;

            // 1. Distance Score (40%) - ยิ่งใกล้ยิ่งดี
            if ($customerLocation && $provider->current_latitude && $provider->current_longitude) {
                $distance = $this->calculateDistanceHaversine(
                    $provider->current_latitude,
                    $provider->current_longitude,
                    $customerLocation->latitude,
                    $customerLocation->longitude
                );

                // แปลงระยะทางเป็นคะแนน (0-10 km = 100-0 คะแนน)
                $distanceScore = max(0, 100 - ($distance * 10));
                $score += $distanceScore * 0.4;
            } else {
                // ไม่มีตำแหน่ง ให้คะแนนกลาง
                $score += 50 * 0.4;
            }

            // 2. Rating Score (30%)
            $rating = $provider->average_rating ?? 3.0;
            $ratingScore = ($rating / 5) * 100;
            $score += $ratingScore * 0.3;

            // 3. Response Rate Score (20%)
            $responseRate = $provider->response_rate ?? 50;
            $score += $responseRate * 0.2;

            // 4. Auto-accept Bonus (10%)
            if ($provider->auto_accept_bookings) {
                $score += 100 * 0.1;
            }

            return [
                'provider' => $provider,
                'score' => $score,
                'distance' => $distance ?? null,
            ];
        });

        // เรียงตามคะแนนสูงสุด
        $sorted = $scoredProviders->sortByDesc('score');

        Log::info('Found available providers', [
            'booking_id' => $booking->id,
            'providers_count' => $sorted->count(),
            'top_provider_id' => $sorted->first()['provider']->id ?? null,
            'top_score' => $sorted->first()['score'] ?? null,
        ]);

        return $sorted->first()['provider'] ?? null;
    }

    /**
     * หาผู้ให้บริการหลายคนที่พร้อมรับงาน (สำหรับ broadcast notification)
     */
    public function findAvailableProviders(ServiceBooking $booking, int $limit = 5): \Illuminate\Support\Collection
    {
        // ใช้ logic เดียวกับ findAvailableProvider แต่คืนหลายคน
        $customerLocation = $booking->locations()->where('type', 'service_location')->first();
        $service = $booking->service;

        $query = ServiceProvider::query()
            ->where('status', 'available')
            ->where('is_active', true)
            ->where('verification_status', 'approved');

        // กรองตาม Service Category
        if ($service && $service->category_id) {
            $query->whereHas('categories', function ($q) use ($service) {
                $q->where('service_categories.id', $service->category_id);
            });
        }

        // กรองตามพื้นที่ให้บริการ
        if ($customerLocation) {
            $query->where(function ($q) use ($customerLocation) {
                $q->whereHas('areas', function ($areaQuery) use ($customerLocation) {
                    $areaQuery->whereRaw(
                        'ST_Distance_Sphere(
                            POINT(longitude, latitude),
                            POINT(?, ?)
                        ) <= radius_km * 1000',
                        [$customerLocation->longitude, $customerLocation->latitude]
                    );
                })->orWhere('service_all_areas', true);
            });
        }

        $providers = $query->limit($limit * 2)->get();

        // คำนวณคะแนนและเรียงลำดับ
        return $providers->map(function ($provider) use ($customerLocation) {
            $distance = null;
            $score = 0;

            if ($customerLocation && $provider->current_latitude && $provider->current_longitude) {
                $distance = $this->calculateDistanceHaversine(
                    $provider->current_latitude,
                    $provider->current_longitude,
                    $customerLocation->latitude,
                    $customerLocation->longitude
                );
                $distanceScore = max(0, 100 - ($distance * 10));
                $score += $distanceScore * 0.4;
            } else {
                $score += 50 * 0.4;
            }

            $rating = $provider->average_rating ?? 3.0;
            $score += (($rating / 5) * 100) * 0.3;
            $score += ($provider->response_rate ?? 50) * 0.2;

            if ($provider->auto_accept_bookings) {
                $score += 100 * 0.1;
            }

            return [
                'provider' => $provider,
                'score' => $score,
                'distance' => $distance,
            ];
        })
            ->sortByDesc('score')
            ->take($limit)
            ->pluck('provider');
    }

    /**
     * Provider รับงาน
     */
    public function acceptBooking(ServiceBooking $booking, ?string $notes = null): bool
    {
        return DB::transaction(function () use ($booking, $notes) {
            // รับงาน
            $booking->acceptByProvider($notes);

            // ส่ง notification ให้ลูกค้า
            // 🔔 แจ้งลูกค้า + push (เดิมเรียก sendInAppNotification ที่เป็น protected + รับ ServiceProvider → Error ทุกครั้ง)
            $this->notificationService->pushToCustomer($booking, 'booking_accepted');

            return true;
        });
    }

    /**
     * Provider ปฏิเสธงาน
     */
    public function rejectBooking(ServiceBooking $booking, string $reason): bool
    {
        return DB::transaction(function () use ($booking, $reason) {
            // ปฏิเสธงาน
            $booking->rejectByProvider($reason);

            // ปลดล็อค provider
            if ($booking->provider) {
                $booking->provider->setAvailable();
            }

            // ส่ง notification ให้ลูกค้า
            // 🔔 แจ้งลูกค้า + push (เดิมเรียก sendInAppNotification ที่เป็น protected + รับ ServiceProvider → Error ทุกครั้ง)
            $this->notificationService->pushToCustomer($booking, 'booking_rejected');

            // TODO: หา provider ใหม่อัตโนมัติ
            // $this->assignProvider($booking);

            return true;
        });
    }

    /**
     * เริ่มเดินทาง
     */
    public function startJourney(ServiceBooking $booking): bool
    {
        return DB::transaction(function () use ($booking) {
            $booking->startJourney();

            // ส่ง notification
            // 🔔 แจ้งลูกค้า + push (เดิมเรียก sendInAppNotification ที่เป็น protected + รับ ServiceProvider → Error ทุกครั้ง)
            $this->notificationService->pushToCustomer($booking, 'provider_on_way');

            return true;
        });
    }

    /**
     * เริ่มให้บริการ
     */
    public function startService(ServiceBooking $booking): bool
    {
        return DB::transaction(function () use ($booking) {
            $booking->startService();

            return true;
        });
    }

    /**
     * เสร็จสิ้นบริการ
     *
     * @return array ผลลัพธ์การประมวลผล พร้อมข้อมูลคอมมิชชั่น
     */
    public function completeService(ServiceBooking $booking): array
    {
        return DB::transaction(function () use ($booking) {
            // 🛡️ F20: ล็อกแถวการจอง → กดจบงานซ้ำ/พร้อมกัน จ่ายผู้ให้บริการและคอม MLM ครั้งเดียว
            $booking = ServiceBooking::whereKey($booking->id)->lockForUpdate()->first();

            if (! $booking) {
                throw new \Exception('ไม่พบการจองนี้');
            }

            // จบงานไปแล้ว → no-op (กดซ้ำ/double-tap ไม่ใช่ error และไม่จ่ายซ้ำ)
            if ($booking->status === 'completed') {
                return [
                    'success' => true,
                    'already_completed' => true,
                    'booking' => $booking,
                    'commission_results' => null,
                ];
            }

            // อัพเดทสถานะเป็น completed (โยน exception ถ้ายังไม่จ่าย/ยกเลิกแล้ว — state guard ใน model)
            $booking->completeService();

            // ประมวลผลการจ่ายเงินและคอมมิชชั่นทั้งหมด
            // - จ่ายเงินให้ Provider
            // - จ่าย Cashback ให้ลูกค้า
            // - แจก PV สำหรับ Provider
            // - คำนวณ MLM Commission
            // - จ่ายคอมมิชชั่นผู้แนะนำ
            $commissionResults = $this->processCommissions($booking);

            // ปลดล็อค provider
            if ($booking->provider) {
                $booking->provider->setAvailable();
            }

            // ส่ง notification ให้ลูกค้า
            // 🔔 แจ้งลูกค้า + push (เดิมเรียก sendInAppNotification ที่เป็น protected + รับ ServiceProvider → Error ทุกครั้ง)
            $this->notificationService->pushToCustomer($booking, 'service_completed');

            // Log ผลลัพธ์
            Log::info('Service completed and commissions processed', [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'results' => $commissionResults,
            ]);

            return [
                'success' => true,
                'booking' => $booking->fresh(),
                'commission_results' => $commissionResults,
            ];
        });
    }

    /**
     * ยกเลิกการจอง
     *
     * @throws \Exception
     */
    public function cancelBooking(ServiceBooking $booking, string $reason, string $cancelledBy = 'customer'): bool
    {
        $result = DB::transaction(function () use ($booking, $reason, $cancelledBy) {
            // ล็อกแถวการจอง → ยกเลิกซ้ำ/พร้อมกันคืนเงินครั้งเดียว
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->first() ?? $booking;

            // ยกเลิก
            $locked->cancel($reason, $cancelledBy);

            // คืนเงิน (ถ้าชำระแล้ว)
            if ($locked->payment_status === 'paid') {
                $this->refundPayment($locked);
            }

            // ปลดล็อค provider
            if ($locked->provider) {
                $locked->provider->setAvailable();
            }

            return true;
        });

        $booking->refresh();

        // 🔔 แจ้งอีกฝ่ายหลังยกเลิกสำเร็จ (นอกธุรกรรม — ส่งไม่ได้ต้องไม่ย้อนการคืนเงิน)
        $this->notifyCancellation($booking, $cancelledBy);

        return $result;
    }

    /**
     * 🔔 แจ้งการยกเลิกการจอง: ลูกค้ายกเลิก → แจ้งผู้ให้บริการ (ถ้ามอบงานแล้ว) · คนอื่นยกเลิก → แจ้งลูกค้า
     */
    public function notifyCancellation(ServiceBooking $booking, string $cancelledBy): void
    {
        if (in_array($cancelledBy, ['customer', 'user'], true)) {
            if ($booking->provider) {
                $this->notificationService->pushToProvider($booking, $booking->provider, 'booking_cancelled');
            }

            return;
        }

        $this->notificationService->pushToCustomer($booking, 'booking_cancelled');
    }

    /**
     * คืนเงินเข้ากระเป๋าผู้จอง (การจองที่จ่ายผ่านกระเป๋า — รวมที่จ่ายด้วยเหรียญ TPIX ซึ่งเข้ากระเป๋าก่อน)
     *
     * เรียกภายในธุรกรรมที่ล็อกแถวการจองแล้ว · คืนครั้งเดียว (payment_status เปลี่ยนเป็น refunded)
     */
    public function refundPayment(ServiceBooking $booking, float $deduction = 0): float
    {
        // 🔒 ทุกช่องทางที่จ่ายแล้ว (กระเป๋า / PromptPay / บัตร / TPIX) ต้องได้เงินคืน
        //    ช่องทางนอกกระเป๋าคืนเป็นเครดิตเข้ากระเป๋า (ไม่ต้องย้อนเรียก gateway) · คืนครั้งเดียวด้วย payment_status
        if ($booking->payment_status !== 'paid') {
            return 0.0;
        }

        $paid = round((float) ($booking->metadata['paid_amount'] ?? $booking->total_amount), 2);
        // หักค่าปรับยกเลิก (ถ้ามี) ออกจากยอดคืน — ไม่เกินยอดที่จ่าย
        $deducted = min(max(0.0, round($deduction, 2)), $paid);
        $amount = round($paid - $deducted, 2);

        if ($amount > 0 && $booking->user) {
            $wallet = $this->walletService->getOrCreateWallet($booking->user);
            $this->walletService->deposit(
                $wallet,
                $amount,
                "คืนเงินการจอง #{$booking->booking_number}",
                'service_booking_refund',
                $booking->id,
                [
                    'booking_id' => $booking->id,
                    'wallet_transaction_id' => $booking->metadata['wallet_transaction_id'] ?? null,
                    'original_payment_method' => $booking->payment_method,
                    'cancellation_fee_deducted' => $deducted,
                ],
                'refund'
            );
        }

        $booking->refund();

        // 🔔 จ่ายผ่าน gateway (PromptPay / บัตร / TPIX ฯลฯ) → ระบบคืนเป็นเครดิตกระเป๋า ไม่ได้คืนเงินกลับช่องทางเดิม
        //    (ยังไม่มี API คืนเงินจริงของ gateway) → บันทึกคำขอให้แอดมินรู้ เผื่อลูกค้าขอคืนช่องทางเดิม
        if ($amount > 0 && ! in_array((string) $booking->payment_method, ['wallet', ''], true)) {
            $this->recordGatewayRefundRequest($booking, $amount);
        }

        return $deducted;
    }

    /**
     * จดว่าการจองนี้คืนเป็นเครดิตกระเป๋าแทนการคืนผ่าน gateway + แจ้งแอดมิน (หลัง commit · ล้มไม่กระทบการคืนเงิน)
     */
    protected function recordGatewayRefundRequest(ServiceBooking $booking, float $amount): void
    {
        $metadata = is_array($booking->metadata) ? $booking->metadata : [];
        $metadata['gateway_refund'] = [
            'status' => 'manual_required',
            'refunded_as' => 'wallet_credit',
            'amount' => $amount,
            'payment_method' => $booking->payment_method,
            'at' => now()->toIso8601String(),
        ];
        $booking->forceFill(['metadata' => $metadata])->save();

        $bookingId = (int) $booking->id;
        $bookingNumber = (string) $booking->booking_number;
        $method = (string) $booking->payment_method;

        DB::afterCommit(function () use ($bookingId, $bookingNumber, $method, $amount) {
            try {
                $admins = \App\Models\User::query()
                    ->where(fn ($q) => $q->where('is_super_admin', true)->orWhereIn('role', ['admin', 'super_admin']))
                    ->whereNull('blocked_at')
                    ->limit(20)
                    ->get();

                foreach ($admins as $admin) {
                    app(NotificationService::class)->create(
                        $admin,
                        'service_booking_gateway_refund',
                        'คืนเงินการจอง #'.$bookingNumber.' เป็นเครดิตกระเป๋า',
                        'การจอง #'.$bookingNumber.' ชำระผ่าน '.$method.' ถูกยกเลิก ระบบคืน '.number_format($amount, 2)
                            .' บาทเข้ากระเป๋าลูกค้าแล้ว แต่ยังไม่ได้คืนเงินผ่านช่องทางเดิม — ถ้าลูกค้าขอคืนช่องทางเดิม ให้คืนที่ผู้ให้บริการชำระเงินและหักเครดิตกระเป๋าออก',
                        ['booking_id' => $bookingId, 'amount' => $amount, 'payment_method' => $method],
                        null,
                        null,
                        'high'
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('ServiceBooking: notify admins of gateway refund failed', ['booking_id' => $bookingId, 'error' => $e->getMessage()]);
            }
        });
    }

    /**
     * จ่ายเงินและคอมมิชชั่นให้ Provider, ลูกค้า และระบบ MLM
     *
     * ใช้ ServiceCommissionService สำหรับประมวลผลทั้งหมด
     *
     * @return array ผลลัพธ์การประมวลผล
     */
    protected function processCommissions(ServiceBooking $booking): array
    {
        /** @var ServiceCommissionService $commissionService */
        $commissionService = app(ServiceCommissionService::class);

        return $commissionService->processCompletedBooking($booking);
    }

    /**
     * จ่ายเงินให้ provider (Legacy method - ใช้ processCommissions แทน)
     *
     * @deprecated ใช้ processCommissions() แทน
     */
    protected function payProvider(ServiceBooking $booking): void
    {
        // ใช้ ServiceCommissionService แทน
        $this->processCommissions($booking);
    }

    /**
     * จ่ายคอมมิชชั่น MLM (Legacy method - ใช้ processCommissions แทน)
     *
     * @deprecated ใช้ processCommissions() แทน
     */
    protected function payCommission(ServiceBooking $booking): void
    {
        // ดำเนินการใน processCommissions() แล้ว
        // method นี้เก็บไว้เพื่อ backward compatibility
    }

    /**
     * อัพเดทตำแหน่ง GPS ของ provider
     */
    public function updateProviderLocation(ServiceBooking $booking, float $latitude, float $longitude): void
    {
        if (! $booking->provider) {
            return;
        }

        // อัพเดทตำแหน่งปัจจุบันของ provider
        $booking->provider->updateLocation($latitude, $longitude);

        // คำนวณระยะทางถึงลูกค้า
        $customerLocation = $booking->locations()->serviceLocation()->first();

        if ($customerLocation) {
            $distanceToCustomer = $this->calculateDistance(
                $latitude,
                $longitude,
                $customerLocation->latitude,
                $customerLocation->longitude
            );

            // บันทึก tracking log
            ServiceBookingTracking::log($booking, $booking->provider, [
                'status' => $booking->status,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'distance_to_customer_km' => $distanceToCustomer,
                'estimated_arrival_minutes' => $this->estimateArrivalTime($distanceToCustomer),
            ]);
        }
    }

    /**
     * ประเมินเวลาถึง (นาที)
     */
    protected function estimateArrivalTime(float $distanceKm): int
    {
        $averageSpeedKmh = config('services.average_speed_kmh', 30); // 30 km/h
        $hours = $distanceKm / $averageSpeedKmh;

        return (int) ceil($hours * 60); // แปลงเป็นนาที
    }

    /**
     * สร้างรายการย่อย (ServiceBookingItem)
     */
    protected function createBookingItems(ServiceBooking $booking, Service $service, array $optionsPricing): void
    {
        // รายการบริการหลัก
        ServiceBookingItem::create([
            'booking_id' => $booking->id,
            'item_type' => 'service',
            'item_id' => $service->id,
            'name' => $service->name,
            'description' => $service->description,
            'quantity' => 1,
            'unit_price' => $service->base_price,
            'subtotal' => $service->base_price,
        ]);

        // ค่าเดินทาง
        if ($booking->distance_price > 0) {
            ServiceBookingItem::create([
                'booking_id' => $booking->id,
                'item_type' => 'distance_fee',
                'name' => "ค่าเดินทาง ({$booking->distance_km} km)",
                'quantity' => 1,
                'unit_price' => $booking->distance_price,
                'subtotal' => $booking->distance_price,
            ]);
        }

        // ออฟชั่นเพิ่มเติม
        foreach ($optionsPricing['options'] as $option) {
            ServiceBookingItem::create([
                'booking_id' => $booking->id,
                'item_type' => 'option',
                'name' => $option['name'],
                'quantity' => 1,
                'unit_price' => $option['price'],
                'subtotal' => $option['price'],
            ]);
        }
    }

    /**
     * บันทึกตำแหน่งลูกค้า
     */
    protected function saveCustomerLocation(ServiceBooking $booking, array $data): void
    {
        ServiceBookingLocation::create([
            'booking_id' => $booking->id,
            'type' => 'service_location',
            'latitude' => $data['customer_latitude'],
            'longitude' => $data['customer_longitude'],
            'address' => $data['customer_address'] ?? '',
            'building_name' => $data['building_name'] ?? null,
            'floor_number' => $data['floor_number'] ?? null,
            'room_number' => $data['room_number'] ?? null,
            'landmark' => $data['landmark'] ?? null,
            'contact_name' => $data['contact_name'] ?? $booking->user->name,
            'contact_phone' => $data['contact_phone'] ?? $booking->user->phone,
        ]);
    }
}
