<?php

namespace App\Services;

use App\Models\PartyBlock;
use App\Models\PlatformWallet;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingItem;
use App\Models\ServiceBookingLocation;
use App\Models\ServiceBookingTracking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletHold;
use App\Models\WalletTransaction;
use App\Services\Moderation\PartyCatalog;
use App\Services\Refunds\RefundLedger;
use App\Services\ServiceTrades\JobPayments;
use App\Services\ServiceTrades\ProviderSkills;
use App\Services\ServiceTrades\TradeCatalog;
use App\Services\ServiceTrades\WorkHours;
use App\Services\Shop\ExpressDeliveryService;
use App\Services\Wallet\WalletHoldService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * ServiceBookingService
 *
 * บริการหลักสำหรับ Service Booking System
 * จัดการการจอง, มอบหมายผู้ให้บริการ, ชำระเงิน, tracking
 */
class ServiceBookingService
{
    /** ค่าธรรมเนียมแพลตฟอร์มของบริการที่ไม่ได้ตั้งอัตราเอง (%) */
    public const DEFAULT_PLATFORM_FEE_PERCENT = 10.0;

    /** ส่วน PV ที่หักจากผู้ให้บริการเมื่อบริการไม่ได้ตั้งอัตราเอง (%) */
    public const DEFAULT_PROVIDER_PV_PERCENT = 5.0;

    /** งานนัดที่เหลือเวลาน้อยกว่านี้ (ชั่วโมง) = ถือว่าไม่ว่างรับงานอื่น */
    public const BUSY_BEFORE_HOURS = 2;

    /** ก้อนที่ล็อกเป็นค่าธรรมเนียมเรียกบริการ (wallet_holds.purpose / reference_type) */
    public const HOLD_CALL_FEE = 'service_call_fee';

    public const HOLD_REFERENCE = 'service_booking';

    public function __construct(
        protected ServicePricingService $pricingService,
        protected ServiceBookingNotificationService $notificationService,
        protected GoogleMapsService $mapsService,
        protected WalletService $walletService,
        protected WalletHoldService $holds,
        protected RefundLedger $refundLedger,
        protected TradeCatalog $trades,
        protected ProviderSkills $skills,
        protected WorkHours $hours,
        protected JobPayments $jobPayments
    ) {}

    /**
     * เรียกบริการตามอาชีพ — จ่ายค่าธรรมเนียมต่อบิลอย่างเดียว ค่างานสองฝ่ายคุยและจ่ายกันเอง
     *
     * @param  array  $data  scheduled_at?, topics[], answers{}, urgency, mode, destination{}, customer_* (ที่อยู่/พิกัด),
     *                       customer_notes, selected_options[] (หน้ารายละเอียดบริการ/แอปรุ่นเก่า), photo_paths[], payment_method,
     *                       order_id (ส่งของด่วน — ExpressDeliveryService)
     * @param  Service|null  $service  เรียกจากหน้าบริการที่มีราคาอ้างอิงอยู่แล้ว
     * @param  bool  $strict  false = แอปรุ่นเก่าที่ยังไม่ส่งคำตอบของอาชีพ
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function createCallBooking(User $user, ServiceCategory $category, array $data, ?Service $service = null, bool $strict = true): ServiceBooking
    {
        $trade = $this->trades->forCategory($category);
        $intake = $this->trades->buildIntake($trade, $data, $strict);
        $urgentNow = $intake['urgency'] === 'now';

        $lat = is_numeric($data['customer_latitude'] ?? null) ? (float) $data['customer_latitude'] : null;
        $lng = is_numeric($data['customer_longitude'] ?? null) ? (float) $data['customer_longitude'] : null;
        $hasPin = $lat !== null && $lng !== null && ($lat != 0.0 || $lng != 0.0);

        $errors = [];
        if ($intake['mode'] !== 'online' && ! $hasPin) {
            $errors['customer_latitude'] = 'กรุณาปักหมุดตำแหน่งบนแผนที่';
        }
        if ($strict && $trade['place'] === 'roadside' && trim((string) ($data['landmark'] ?? '')) === '') {
            $errors['landmark'] = 'กรุณาบอกจุดสังเกตใกล้รถ เช่น หลัก กม. ปั๊ม หรือร้านค้า';
        }
        if (! $urgentNow && empty($data['scheduled_at'])) {
            $errors['scheduled_at'] = 'กรุณาเลือกวันและเวลานัด';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // ตัวเลือกของบริการที่มีราคาอ้างอิง → ส่งให้ผู้ให้บริการเห็นเป็นคำตอบหนึ่งข้อ (ไม่คิดเงินผ่านระบบ)
        $options = array_values(array_filter(array_map(
            fn ($o) => is_string($o) ? mb_substr(trim(strip_tags($o)), 0, 100) : null,
            (array) ($data['selected_options'] ?? [])
        )));
        if ($options !== []) {
            $intake['answers'][] = ['key' => 'service_options', 'label' => 'ตัวเลือกเพิ่มเติม', 'value' => $options, 'text' => implode(', ', $options), 'private' => false];
        }
        if ($service) {
            $intake['reference_price'] = round((float) $service->base_price, 2);
        }
        $intake['photos'] = array_slice(array_values(array_filter((array) ($data['photo_paths'] ?? []), 'is_string')), 0, $this->trades->maxPhotos());

        $fee = $this->trades->fee();

        return DB::transaction(function () use ($user, $category, $service, $data, $intake, $trade, $fee, $urgentNow, $hasPin) {
            $booking = ServiceBooking::create([
                'user_id' => $user->id,
                // 📦 ส่งของด่วน: งานไปรับของของคำสั่งซื้อนี้ (ใส่จาก ExpressDeliveryService เท่านั้น ไม่รับจากฟอร์ม)
                'order_id' => $data['order_id'] ?? null,
                'service_id' => $service?->id,
                'category_id' => $category->id,
                'fee_model' => ServiceBooking::FEE_MODEL_CALL,
                // เวลาที่ส่งมาพร้อมโซน (แอป) แปลงเป็นเวลาไทยก่อนเก็บ
                'scheduled_at' => $urgentNow ? now() : \Carbon\Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone')),
                'service_duration_minutes' => $service?->duration_minutes ?: 60,
                'base_price' => $fee,
                'distance_km' => 0,
                'distance_price' => 0,
                'options_price' => 0,
                'subtotal' => $fee,
                'tax_amount' => 0,
                'discount_amount' => 0,
                'total_amount' => $fee,
                // ค่าธรรมเนียมเป็นของแพลตฟอร์มทั้งหมด ผู้ให้บริการรับค่างานจากลูกค้าโดยตรง
                'platform_fee_percentage' => 100,
                'platform_fee_amount' => $fee,
                'provider_pv_percentage' => 0,
                'provider_pv_amount' => 0,
                'provider_earnings' => 0,
                'system_revenue' => $fee,
                'payment_method' => $data['payment_method'] ?? 'wallet',
                'payment_status' => 'pending',
                'status' => 'pending',
                'customer_notes' => $data['customer_notes'] ?? null,
                'metadata' => ['selected_options' => $data['selected_options'] ?? []],
                'intake' => $intake,
            ]);

            ServiceBookingItem::create([
                'booking_id' => $booking->id,
                'item_type' => 'service',
                'item_id' => $service?->id,
                'name' => 'ค่าธรรมเนียม'.$trade['call'],
                'quantity' => 1,
                'unit_price' => $fee,
                'subtotal' => $fee,
            ]);

            if ($hasPin) {
                $this->saveCustomerLocation($booking, $data);
            }

            $booking->logAction('created', [
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $booking;
        });
    }

    /**
     * สร้างการจองบริการแบบเดิม (ราคาเต็มผ่านระบบ) — หน้าจองทั้งหมดใช้ createCallBooking() แล้ว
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
            $platformFeePercentage = $service->platform_fee_percentage ?? self::DEFAULT_PLATFORM_FEE_PERCENT;
            $providerPvPercentage = $service->provider_pv_percentage ?? self::DEFAULT_PROVIDER_PV_PERCENT;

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

                $description = ($locked->isCallFee() ? 'ค่าธรรมเนียมเรียกบริการ' : 'ชำระค่าบริการ')." #{$locked->booking_number}";
                $meta = ['booking_id' => $locked->id, 'service_id' => $locked->service_id];
                // ค่าธรรมเนียมเรียก = ล็อกไว้ก่อน ตัดจริงเมื่อมีคนรับงาน (settleCallFee) ไม่มีคนรับ = ปลดล็อกคืน
                $walletTransaction = $locked->isCallFee()
                    ? $this->holds->hold($wallet, $amount, self::HOLD_CALL_FEE, self::HOLD_REFERENCE, (int) $locked->id, $description, $meta)->transaction
                    : $this->walletService->deductForService($wallet, $amount, $description, 'service_booking', $locked->id, $meta);
            }

            $locked->forceFill([
                'payment_method' => 'wallet',
                'payment_status' => 'paid',
                'search_started_at' => now(),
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
     * มอบหมายผู้ให้บริการ (ล็อกแถว · เช็คสถานะ · รับงานอัตโนมัติถ้าช่างเปิดไว้)
     *
     * ระบุ $provider = admin เลือกเอง (ย้ายงานที่ยังรอช่างตอบไปให้คนอื่นได้ด้วย)
     *
     * @throws \Exception หาช่างไม่ได้ / งานไม่อยู่ในสถานะที่มอบหมายได้
     */
    public function assignProvider(
        ServiceBooking $booking,
        ?ServiceProvider $provider = null,
        ?int $responseMinutes = null
    ): bool {
        $manual = $provider !== null;

        [$locked, $provider] = DB::transaction(function () use ($booking, $provider, $responseMinutes, $manual) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->first();

            // 🛡️ มอบหมายได้เฉพาะงานที่จ่ายแล้วและยังหาช่างอยู่ (กันมอบงานที่ยกเลิก/มีช่างรับแล้ว)
            $allowed = $manual
                ? array_merge(ServiceBooking::SEARCHING_PROVIDER_STATUSES, ServiceBooking::AWAITING_PROVIDER_STATUSES)
                : ServiceBooking::SEARCHING_PROVIDER_STATUSES;
            if (! $locked || $locked->payment_status !== 'paid' || ! in_array($locked->status, $allowed, true)) {
                throw new \Exception('งานนี้ไม่อยู่ในสถานะที่มอบหมายช่างได้');
            }

            if (! $provider) {
                $provider = $this->findAvailableProvider($locked, 10, $this->providersWhoDeclined($locked));

                if (! $provider) {
                    throw new \Exception('ไม่พบผู้ให้บริการที่พร้อมรับงาน');
                }
            }

            // ล็อกช่างด้วย กัน 2 งานได้ช่างคนเดียวกันพร้อมกัน
            $provider = ServiceProvider::whereKey($provider->id)->lockForUpdate()->first();
            if (! $provider || ! $provider->isAvailable()) {
                throw new \Exception('ผู้ให้บริการไม่พร้อมรับงานในขณะนี้');
            }

            // admin ย้ายงานที่ยังรอช่างเดิมตอบ → ปล่อยช่างเดิมให้ว่าง
            if ($locked->provider_id && (int) $locked->provider_id !== (int) $provider->id
                && in_array($locked->status, ServiceBooking::AWAITING_PROVIDER_STATUSES, true)) {
                $locked->provider?->setAvailable();
            }

            $locked->notifyProvider($provider, $responseMinutes ?? ($locked->isCallFee() ? $this->trades->responseMinutes($locked) : 15));
            $provider->setBusy();

            Log::info('Provider assigned', [
                'booking_id' => $locked->id,
                'provider_id' => $provider->id,
                'manual' => $manual,
            ]);

            return [$locked, $provider];
        });

        $booking->refresh();

        // แจ้งเตือนนอกธุรกรรม — ส่งไม่ออกต้องไม่ย้อนการมอบหมาย
        try {
            $this->notificationService->notifyNewBooking($locked, $provider);
        } catch (\Throwable $e) {
            Log::warning('Service booking: notify provider failed', ['booking_id' => $locked->id, 'error' => $e->getMessage()]);
        }

        // ช่างเปิดรับงานอัตโนมัติ → รับเลย (ลูกค้าขอเพศไว้แต่ช่างไม่ได้ระบุเพศ = ให้ช่างอ่านแล้วกดรับเอง)
        // งานด่วนที่ส่งถึงคนนอกเวลาทำงานก็ต้องกดรับเอง (อาจหลับอยู่ ลูกค้าจะรอเก้อ)
        $mustRead = ($this->skills->requestedGender($locked->intake) !== null && $this->skills->genderOf($provider) === null)
            || ($locked->isUrgentNow() && ! $this->hours->onShift($provider));
        if ($provider->auto_accept_bookings && ! $mustRead) {
            try {
                $this->acceptBooking($booking, 'รับงานอัตโนมัติ');
                $booking->refresh();
            } catch (\Throwable $e) {
                Log::warning('Service booking: auto-accept failed', ['booking_id' => $booking->id, 'error' => $e->getMessage()]);
            }
        }

        return true;
    }

    /**
     * มอบหมายช่างแบบไม่โยน exception — ใช้หลังตัดเงินแล้ว
     *
     * 🐛 เดิมจองสำเร็จ+ตัดเงินแล้ว แต่หาช่างไม่เจอ → API ตอบ 400 "ผิดพลาด" ลูกค้ากดจองซ้ำ = ตัดเงินซ้ำ
     *    ตอนนี้งานค้างที่สถานะ paid ให้ service-bookings:dispatch หาช่างซ้ำทุกนาที (หาไม่ได้ในเวลาที่กำหนด = ยกเลิก+คืนเงิน)
     */
    public function tryAssignProvider(ServiceBooking $booking): bool
    {
        try {
            return $this->assignProvider($booking);
        } catch (\Throwable $e) {
            Log::info('Service booking: no provider yet, will retry', [
                'booking_id' => $booking->id,
                'reason' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * ช่างที่ปฏิเสธ/ไม่ตอบงานนี้ไปแล้ว → ไม่ส่งงานซ้ำให้คนเดิม
     *
     * @return array<int>
     */
    public function providersWhoDeclined(ServiceBooking $booking): array
    {
        $rows = \App\Models\ServiceBookingAction::where('booking_id', $booking->id)
            ->where('action', 'rejected')
            ->whereNotNull('provider_id')
            ->get(['provider_id', 'metadata']);

        [$offShift, $declined] = $rows->partition(fn ($row) => ! empty($row->metadata['off_shift']));
        $ids = $declined->pluck('provider_id')->map(fn ($id) => (int) $id)->unique();

        // เงียบตอนอยู่นอกเวลาทำงาน = ถามใหม่ได้เมื่อเข้างานแล้ว
        $asleep = $offShift->pluck('provider_id')->map(fn ($id) => (int) $id)->unique()->diff($ids);
        if ($asleep->isNotEmpty()) {
            $ids = $ids->merge(ServiceProvider::whereIn('id', $asleep)->get()
                ->reject(fn (ServiceProvider $p) => $this->hours->onShift($p))->modelKeys());
        }

        return $ids->values()->all();
    }

    /**
     * รอบหาช่าง (เรียกทุกนาทีจาก service-bookings:dispatch)
     *
     * 1. งานที่ช่างไม่ตอบเกินกำหนด → นับเป็นปฏิเสธ คืนสถานะช่าง แล้วหาช่างคนถัดไป
     * 2. งานที่จ่ายแล้ว/ช่างปฏิเสธ → หาช่างใหม่
     * 3. หาช่างไม่ได้นานเกิน $giveUpMinutes (หรือเลยเวลานัด) → ยกเลิกโดยระบบ + คืนเงิน + แจ้งลูกค้า
     *
     * @return array{expired: int, assigned: int, cancelled: int}
     */
    public function dispatchPendingBookings(int $giveUpMinutes = 30): array
    {
        $stats = ['expired' => 0, 'assigned' => 0, 'cancelled' => 0];

        $expired = ServiceBooking::whereIn('status', ServiceBooking::AWAITING_PROVIDER_STATUSES)
            ->whereNotNull('provider_response_deadline')
            ->where('provider_response_deadline', '<', now())
            ->limit(100)
            ->get();

        foreach ($expired as $booking) {
            try {
                $timedOut = DB::transaction(function () use ($booking) {
                    $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->first();
                    if (! $locked || ! $locked->isAwaitingProvider()) {
                        return false;
                    }
                    $locked->rejectByProvider(
                        'ไม่ตอบรับงานภายในเวลาที่กำหนด',
                        $locked->provider !== null && ! $this->hours->onShift($locked->provider)
                    );
                    $this->freeProvider($locked->provider, (int) $locked->id);

                    return true;
                });
                $stats['expired'] += $timedOut ? 1 : 0;
            } catch (\Throwable $e) {
                Log::warning('Service dispatch: expire failed', ['booking_id' => $booking->id, 'error' => $e->getMessage()]);
            }
        }

        $searching = ServiceBooking::whereIn('status', ServiceBooking::SEARCHING_PROVIDER_STATUSES)
            ->where('payment_status', 'paid')
            ->oldest()
            ->limit(100)
            ->get();

        foreach ($searching as $booking) {
            if ($this->tryAssignProvider($booking)) {
                $stats['assigned']++;

                continue;
            }

            // นัดล่วงหน้าหลายชั่วโมง → หาต่อไปจนใกล้เวลานัด (ช่างอาจออนไลน์ทีหลัง) · นัดใกล้/ทันที → เลิกหาเมื่อครบ $giveUpMinutes
            // นับจากรอบหาล่าสุด (ผู้ให้บริการคืนงาน = เริ่มหาใหม่) · งาน "เร็วที่สุด" ไม่มีเวลานัดให้เลย
            $searchingSince = $booking->search_started_at ?? $booking->created_at;
            $soon = ! $booking->scheduled_at || $booking->scheduled_at->lt(now()->addMinutes(60));
            $tooLong = $soon && $searchingSince && $searchingSince->lt(now()->subMinutes($giveUpMinutes));
            $pastSchedule = ! $booking->isUrgentNow() && $booking->scheduled_at && $booking->scheduled_at->lt(now());

            if ($tooLong || $pastSchedule) {
                try {
                    $next = $this->offHours($booking)['next_text'] ?? null;
                    $this->cancelBooking($booking, 'ขออภัย ยังไม่มีผู้ให้บริการว่างในพื้นที่ ระบบคืนเงินให้แล้ว'
                        .($next ? " เริ่มมีคนทำงานอีกครั้ง{$next}" : ''), 'system');
                    $stats['cancelled']++;
                } catch (\Throwable $e) {
                    Log::warning('Service dispatch: auto-cancel failed', ['booking_id' => $booking->id, 'error' => $e->getMessage()]);
                }
            }
        }

        return $stats;
    }

    /**
     * หาผู้ให้บริการที่ดีที่สุด 1 คนสำหรับงานนี้
     *
     * @param  array<int>  $excludeIds  ช่างที่ปฏิเสธ/ไม่ตอบงานนี้ไปแล้ว
     */
    protected function findAvailableProvider(ServiceBooking $booking, int $maxProviders = 10, array $excludeIds = []): ?ServiceProvider
    {
        $best = $this->rankProviders($booking, $maxProviders, $excludeIds)->first();

        if (! $best) {
            Log::info('No available providers found', [
                'booking_id' => $booking->id,
                'service_id' => $booking->service_id,
            ]);
        }

        return $best['provider'] ?? null;
    }

    /**
     * หาผู้ให้บริการหลายคนที่พร้อมรับงาน (สำหรับ broadcast notification)
     */
    public function findAvailableProviders(ServiceBooking $booking, int $limit = 5): \Illuminate\Support\Collection
    {
        return $this->rankProviders($booking, $limit)->pluck('provider');
    }

    /**
     * จัดอันดับช่างที่รับงานนี้ได้
     *
     * 🐛 เดิมใช้ SQL ST_Distance_Sphere กับคอลัมน์ที่ไม่มีจริง (service_areas.latitude/longitude/radius_km,
     *    service_providers.service_all_areas) → ทุกการจองที่มีพิกัดลูกค้า SQL พัง หาช่างไม่เคยได้
     *    ตอนนี้กรองพื้นที่ด้วย PHP (haversine) จากคอลัมน์จริง center_latitude/center_longitude
     *
     * เกณฑ์:
     * 1. active + available + อนุมัติแล้ว + ให้บริการหมวดของงาน
     * 2. อยู่ในพื้นที่: พื้นที่ที่ช่างเลือก (จุดศูนย์กลาง + radius_km) หรือ service_all_areas
     *    (นับจากตำแหน่งล่าสุดของช่างภายใน max_distance_km) — ช่างที่ไม่มีพิกัดเลยแต่เลือกพื้นที่ไว้ ถือว่าผ่านตามพื้นที่
     * 3. ความถนัดและเพศตรงกับที่ลูกค้าขอ (ไม่ได้บอกความถนัดไว้ = รับทุกแบบ)
     * 4. อยู่ในเวลาทำงาน: งานด่วนดูเวลานี้ งานนัดดูเวลานัด (ไม่ได้ตั้งเวลาไว้ = รับทุกเวลา)
     * 5. คะแนน: ระยะทาง 40% · คะแนนรีวิว 30% · อัตรารับงาน 20% · รับงานอัตโนมัติ 10% + เสริมเมื่อถนัดตรงงาน
     *
     * @param  array<int>  $excludeIds
     * @return \Illuminate\Support\Collection<int, array{provider: ServiceProvider, score: float, distance: float|null}>
     */
    protected function rankProviders(ServiceBooking $booking, int $limit = 10, array $excludeIds = []): \Illuminate\Support\Collection
    {
        $customerLocation = $booking->locations()->where('type', 'service_location')->first();
        $categoryId = $booking->jobCategoryId();
        $custLat = $customerLocation ? (float) $customerLocation->latitude : null;
        $custLng = $customerLocation ? (float) $customerLocation->longitude : null;
        $hasCustomer = $customerLocation && ($custLat != 0.0 || $custLng != 0.0);

        $query = ServiceProvider::query()
            ->where('status', 'available')
            ->where('is_active', true)
            ->where('verification_status', 'approved')
            // ลูกค้าจองงานกับตัวเองไม่ได้ · คู่ที่บล็อกกันไว้ไม่ต้องเจอกันอีก
            ->where('user_id', '!=', $booking->user_id)
            ->whereNotIn('user_id', $this->blockedProviderUserIds((int) $booking->user_id))
            ->with(['areas', 'user:id,gender']);

        if ($excludeIds !== []) {
            $query->whereNotIn('id', $excludeIds);
        }

        if ($categoryId) {
            $this->withoutSuspendedRiders($query, ServiceCategory::find($categoryId));
            $query->whereHas('categories', fn ($q) => $q->where('service_categories.id', $categoryId))
                ->with(['categories' => fn ($q) => $q->where('service_categories.id', $categoryId)]);
        }

        // ดึงมาเผื่อกรองพื้นที่ใน PHP (ช่างต่อหมวดมีไม่มาก)
        $providers = $query->limit(max($limit * 20, 200))->get();

        return $providers
            ->map(function (ServiceProvider $provider) use ($hasCustomer, $custLat, $custLng, $booking, $categoryId) {
                // ความถนัด/เพศไม่ตรงกับที่ลูกค้าขอ → ไม่ส่งงานให้
                $fit = $this->skills->fit(
                    $booking->intake,
                    $categoryId ? $provider->categories->first()?->pivot?->skills : null,
                    $this->skills->genderOf($provider),
                );
                $shift = $fit === null ? null : $this->hours->fit($provider, $booking);
                if ($shift === null) {
                    return null;
                }

                $distance = null;
                if ($hasCustomer && $provider->current_latitude && $provider->current_longitude) {
                    $distance = $this->calculateDistanceHaversine(
                        (float) $provider->current_latitude,
                        (float) $provider->current_longitude,
                        $custLat,
                        $custLng
                    );
                }

                if ($hasCustomer && ! $this->providerCoversLocation($provider, $custLat, $custLng, $distance)) {
                    return null;
                }

                $score = $fit + $shift;
                $score += $distance !== null ? max(0, 100 - ($distance * 10)) * 0.4 : 50 * 0.4;
                $rating = (float) ($provider->rating ?: 3.0);
                $score += (($rating / 5) * 100) * 0.3;
                $score += (float) ($provider->acceptance_rate ?? 50) * 0.2;
                if ($provider->auto_accept_bookings) {
                    $score += 100 * 0.1;
                }

                return ['provider' => $provider, 'score' => $score, 'distance' => $distance];
            })
            ->filter()
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }

    /**
     * user_id ของผู้ให้บริการที่บล็อกกับลูกค้าคนนี้ (ทางใดทางหนึ่ง)
     *
     * @return array<int, int>
     */
    protected function blockedProviderUserIds(int $customerId): array
    {
        $buyer = PartyCatalog::ROLE_BUYER;
        $provider = PartyCatalog::ROLE_PROVIDER;

        return PartyBlock::query()
            ->where(['blocker_user_id' => $customerId, 'blocker_role' => $buyer, 'blocked_role' => $provider])
            ->pluck('blocked_user_id')
            ->merge(PartyBlock::query()
                ->where(['blocked_user_id' => $customerId, 'blocked_role' => $buyer, 'blocker_role' => $provider])
                ->pluck('blocker_user_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * เวลานี้มีคนทำงานไหม ถ้าไม่มีเพราะอยู่นอกเวลาทำงานกันหมด บอกเวลาถัดไปที่มีคน (null = ไม่ต้องบอกอะไร)
     *
     * ดูเฉพาะเวลาทำงาน ไม่ดูว่าเปิดรับงานหรือติดงานอยู่ — ในพื้นที่ไม่มีคนทำอาชีพนี้เลยก็ตอบ null
     *
     * @return array{next_at: ?string, next_text: ?string}|null
     */
    public function offHoursAt(ServiceCategory $category, bool $urgent, ?\Carbon\CarbonInterface $at, ?float $lat, ?float $lng, ?int $customerId = null): ?array
    {
        $at = $urgent || ! $at ? now() : $at;
        $providers = $this->providersCovering($category, $lat, $lng, $customerId);

        $next = null;
        foreach ($providers as $provider) {
            $schedule = $this->hours->of($provider);
            if ($schedule === null || $this->hours->covers($schedule, $at) || ($urgent && $schedule['urgent_anytime'])) {
                return null;
            }
            $start = $this->hours->nextStart($schedule, $at);
            $next = $start && (! $next || $start->lt($next)) ? $start : $next;
        }

        return $providers->isEmpty() ? null : [
            'next_at' => $next?->toIso8601String(),
            'next_text' => $next ? $this->hours->whenText($next) : null,
        ];
    }

    /** ไรเดอร์ที่ถูกระงับไม่ได้งานส่งของ (งานช่างหมวดอื่นของคนเดียวกันไม่เกี่ยว ทีมงานปิดที่บัญชีช่างเอง) */
    private function withoutSuspendedRiders(\Illuminate\Database\Eloquent\Builder $query, ?ServiceCategory $category): void
    {
        if ($category && $this->trades->slugFor($category->slug, $category->name) === ExpressDeliveryService::TRADE) {
            $query->whereDoesntHave('rider', fn ($q) => $q->where('status', 'suspended'));
        }
    }

    /** คนที่ทำอาชีพนี้และรับงานถึงจุดนี้ (ไม่ดูว่าว่างหรืออยู่ในเวลาไหม) · ไม่มีพิกัด = ทุกพื้นที่ */
    private function providersCovering(ServiceCategory $category, ?float $lat, ?float $lng, ?int $customerId): \Illuminate\Support\Collection
    {
        $hasPin = $lat !== null && $lng !== null && ($lat != 0.0 || $lng != 0.0);

        return ServiceProvider::query()
            ->where('is_active', true)
            ->where('verification_status', 'approved')
            ->whereHas('categories', fn ($q) => $q->where('service_categories.id', $category->id))
            ->tap(fn ($q) => $this->withoutSuspendedRiders($q, $category))
            ->when($customerId, fn ($q) => $q->where('user_id', '!=', $customerId)
                ->whereNotIn('user_id', $this->blockedProviderUserIds($customerId)))
            ->with(['areas', 'categories' => fn ($q) => $q->where('service_categories.id', $category->id)])
            ->limit(500)->get()
            ->filter(fn (ServiceProvider $p) => ! $hasPin || $this->providerCoversLocation($p, $lat, $lng,
                $p->current_latitude && $p->current_longitude
                    ? $this->calculateDistanceHaversine((float) $p->current_latitude, (float) $p->current_longitude, $lat, $lng)
                    : null))
            ->values();
    }

    /**
     * คนที่อาจได้รับงานนี้ พร้อมขอบเขตงานที่เขาบอกไว้ — ลูกค้าดูก่อนกดเรียก
     *
     * ready = เปิดรับงานอยู่และทำงานในเวลาที่เลือก · ไม่ส่งเบอร์ พิกัด หรือตารางเวลา
     *
     * @param  array<int, string>  $topics
     * @return array<int, array<string, mixed>>
     */
    public function peopleFor(ServiceCategory $category, array $topics, bool $urgent, ?\Carbon\CarbonInterface $at, ?float $lat, ?float $lng, ?int $customerId = null, int $limit = 6): array
    {
        $at = $urgent || ! $at ? now() : $at;
        $intake = ['trade' => $category->slug, 'topics' => array_map(fn ($key) => ['key' => $key], $topics)];

        return $this->providersCovering($category, $lat, $lng, $customerId)
            ->filter(fn (ServiceProvider $p) => $this->skills->fit($intake, $p->categories->first()?->pivot?->skills, null) !== null)
            ->map(function (ServiceProvider $p) use ($at, $urgent) {
                $schedule = $this->hours->of($p);

                return [
                    'provider' => $p,
                    'ready' => $p->status === 'available'
                        && ($schedule === null || $this->hours->covers($schedule, $at) || ($urgent && $schedule['urgent_anytime'])),
                ];
            })
            ->sortBy([
                fn ($a, $b) => $b['ready'] <=> $a['ready'],
                fn ($a, $b) => (float) $b['provider']->rating <=> (float) $a['provider']->rating,
                fn ($a, $b) => $a['provider']->id <=> $b['provider']->id,
            ])
            ->take($limit)
            ->map(fn ($row) => [
                'name' => $row['provider']->display_name ?: $row['provider']->name,
                'photo' => \App\Support\ProviderPanel::photoUrl($row['provider']),
                'rating' => (float) $row['provider']->rating,
                'reviews' => (int) $row['provider']->total_reviews,
                'ready' => $row['ready'],
            ] + $this->skills->describe($row['provider']->categories->first()))
            ->values()->all();
    }

    /** แบบเดียวกันสำหรับการจองที่กำลังหาคนอยู่ @return array{next_at: ?string, next_text: ?string}|null */
    public function offHours(ServiceBooking $booking): ?array
    {
        $category = $booking->category ?? $booking->service?->category;
        if (! $category || ! in_array($booking->status, ServiceBooking::SEARCHING_PROVIDER_STATUSES, true)) {
            return null;
        }
        $location = $booking->locations()->where('type', 'service_location')->first();

        return $this->offHoursAt($category, $booking->isUrgentNow(), $booking->scheduled_at,
            $location ? (float) $location->latitude : null, $location ? (float) $location->longitude : null, (int) $booking->user_id);
    }

    /**
     * ช่างคนนี้ครอบคลุมพิกัดลูกค้าไหม
     */
    protected function providerCoversLocation(ServiceProvider $provider, float $lat, float $lng, ?float $providerDistance): bool
    {
        $maxKm = (float) ($provider->max_distance_km ?: 20);

        // รับงานทุกพื้นที่ → วัดจากตำแหน่งช่าง (ไม่มีพิกัดช่าง = ให้ผ่าน เพราะเลือกรับทุกที่เอง)
        if ($provider->service_all_areas) {
            return $providerDistance === null || $providerDistance <= $maxKm;
        }

        // พื้นที่ที่ช่างเลือก: อยู่ในรัศมีของพื้นที่ใดพื้นที่หนึ่ง
        foreach ($provider->areas as $area) {
            if ($area->center_latitude === null || $area->center_longitude === null) {
                continue;
            }
            $radius = (float) ($area->radius_km ?? 15) ?: 15;
            $d = $this->calculateDistanceHaversine((float) $area->center_latitude, (float) $area->center_longitude, $lat, $lng);
            if ($d <= $radius) {
                return true;
            }
        }

        // ไม่ได้เลือกพื้นที่ที่มีพิกัดไว้เลย → ใช้ระยะจากตำแหน่งช่างแทน
        $hasGeoArea = $provider->areas->contains(fn ($a) => $a->center_latitude !== null && $a->center_longitude !== null);

        if ($hasGeoArea) {
            return false;
        }

        // มีพิกัดช่าง → ต้องอยู่ในระยะ · ไม่มีพิกัดช่าง → ผ่านเฉพาะช่างที่เลือกพื้นที่ไว้ (พื้นที่นั้นไม่มีจุดศูนย์กลาง)
        return $providerDistance !== null
            ? $providerDistance <= $maxKm
            : $provider->areas->isNotEmpty();
    }

    /**
     * Provider รับงาน
     */
    public function acceptBooking(ServiceBooking $booking, ?string $notes = null, ?int $providerId = null): bool
    {
        DB::transaction(function () use ($booking, $notes, $providerId) {
            // 🛡️ ล็อกแถว → กดรับซ้ำ/ลูกค้ายกเลิกพร้อมกัน ไม่ทำให้สถานะเพี้ยน (state guard อยู่ใน model)
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertOwnedBy($locked, $providerId);
            $locked->acceptByProvider($notes);
            // มีคนรับงานแล้ว = ตัดค่าธรรมเนียมที่ล็อกไว้ (รับงานในธุรกรรมเดียวกัน ล้มก็ย้อนทั้งคู่)
            $this->settleCallFee($locked, 'accepted');

            // นัดล่วงหน้าอีกนาน → รับงานอื่นต่อได้ (เดิมครู/ช่างภาพรับนัดสัปดาห์หน้าแล้วไม่ได้งานอื่นเลยจนกว่าจะจบ)
            if ($locked->isCallFee() && ! $locked->isUrgentNow() && $locked->scheduled_at?->gt(now()->addHours(self::BUSY_BEFORE_HOURS))) {
                $this->freeProvider($locked->provider, (int) $locked->id);
            }
        });

        $booking->refresh();

        // 🔔 แจ้งลูกค้า + push นอกธุรกรรม (ส่งไม่ออกต้องไม่ย้อนการรับงาน)
        $this->notificationService->pushToCustomer($booking, 'booking_accepted');

        return true;
    }

    /**
     * Provider ปฏิเสธงาน
     */
    public function rejectBooking(ServiceBooking $booking, string $reason, ?int $providerId = null): bool
    {
        DB::transaction(function () use ($booking, $reason, $providerId) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertOwnedBy($locked, $providerId);
            $locked->rejectByProvider($reason);

            // ปลดล็อค provider
            $this->freeProvider($locked->provider, (int) $locked->id);
        });

        $booking->refresh();

        // 🔔 แจ้งลูกค้า ("กำลังหาผู้ให้บริการใหม่") แล้วหาช่างคนถัดไปทันที (ตัดช่างคนนี้ออกแล้ว)
        // หาไม่ได้ตอนนี้ → service-bookings:dispatch ลองซ้ำทุกนาที จนครบเวลาแล้วคืนเงิน
        $this->notificationService->pushToCustomer($booking, 'booking_rejected');
        $this->tryAssignProvider($booking);

        return true;
    }

    /**
     * ผู้ให้บริการรับไปแล้วแต่ไปไม่ได้ → คืนงาน ระบบหาคนใหม่ให้ทันที (หาไม่ได้ในเวลาที่กำหนด = คืนค่าธรรมเนียมเต็ม)
     *
     * เฉพาะงานแบบค่าธรรมเนียมเรียก และก่อนเริ่มงานเท่านั้น
     */
    public function withdrawBooking(ServiceBooking $booking, string $reason, int $providerId): void
    {
        $provider = DB::transaction(function () use ($booking, $reason, $providerId) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertOwnedBy($locked, $providerId);

            if (! $locked->isCallFee() || ! in_array($locked->status, ['provider_accepted', 'provider_on_way'], true)) {
                throw new \DomainException('คืนงานได้เฉพาะงานที่รับแล้วและยังไม่ได้เริ่มทำ');
            }

            $locked->update([
                'status' => 'provider_rejected',
                'provider_rejected_at' => now(),
                'provider_rejected_reason' => $reason,
                'provider_accepted_at' => null,
                'agreement' => null,
                'agreed_price' => null,
                'search_started_at' => now(),
            ]);
            // หาคนใหม่ต่อโดยไม่เก็บซ้ำ: ค่าธรรมเนียมที่ตัดไปกลับเป็นล็อก ไม่ได้คนก็คืนเต็ม
            $this->unsettleCallFee($locked, 'provider_withdrew');
            // ค่างานที่พักไว้เป็นข้อตกลงกับคนเดิม → คืนลูกค้าเต็มจำนวน
            $this->jobPayments->onStopped($locked, 'provider_withdrew');
            $locked->logAction('provider_withdrew', ['reason' => $reason, 'provider_id' => $providerId]);

            $locked->provider?->incrementRejected();
            $this->freeProvider($locked->provider, (int) $locked->id);

            return $locked->provider;
        });

        $booking->refresh();

        // ห้องแชต/สายของงานปิดเองทันที (OrderChatResolver ไม่ให้ห้องกับงานที่ยังไม่มีคนรับ)
        $this->notificationService->pushToCustomer($booking, 'searching_again');
        Log::info('Service booking: provider withdrew', ['booking_id' => $booking->id, 'provider_id' => $provider?->id]);
        $this->tryAssignProvider($booking);
    }

    /**
     * เสนอราคา/เวลานัดที่คุยกันได้ → รออีกฝ่ายกดตกลง (เสนอใหม่ได้ ทับข้อเสนอเดิมที่ยังไม่ตกลง)
     *
     * @param  string  $by  provider | customer
     * @param  array{price?: float|int|string|null, scheduled_at?: string|null, note?: string|null}  $terms
     */
    public function proposeAgreement(ServiceBooking $booking, string $by, array $terms): ServiceBooking
    {
        $price = isset($terms['price']) && $terms['price'] !== '' ? round((float) $terms['price'], 2) : null;
        $at = ! empty($terms['scheduled_at']) ? \Carbon\Carbon::parse($terms['scheduled_at']) : null;
        $note = trim((string) ($terms['note'] ?? '')) ?: null;

        if ($price === null && $at === null) {
            throw new \DomainException('กรุณาใส่ราคาหรือเวลานัดอย่างน้อยหนึ่งอย่าง');
        }

        DB::transaction(function () use ($booking, $by, $price, $at, $note) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isCallFee() || ! $locked->isAccepted()) {
                throw new \DomainException('ส่งสรุปได้ตอนที่มีคนรับงานแล้วและงานยังไม่จบ');
            }
            $this->jobPayments->assertPriceOpen($locked, $price);

            $locked->update(['agreement' => [
                'status' => 'proposed',
                'by' => $by,
                'price' => $price,
                'scheduled_at' => $at?->toIso8601String(),
                'note' => $note,
                'proposed_at' => now()->toIso8601String(),
            ]]);
            $locked->logAction('agreement_proposed', ['by' => $by, 'price' => $price]);
        });

        $booking->refresh();
        $this->notifyAgreement($booking, $by, 'agreement_proposed');

        return $booking;
    }

    /**
     * ตอบข้อเสนอ: ตกลง = ใช้ราคา/เวลานั้น · ขอแก้ = คุยกันต่อแล้วเสนอใหม่ (ตอบข้อเสนอของตัวเองไม่ได้)
     *
     * @param  string|null  $proposedAt  รอบข้อเสนอที่ผู้ใช้เห็นอยู่ (มีข้อเสนอใหม่กว่า = ไม่ตกลงแทนของที่ยังไม่ได้อ่าน)
     */
    public function respondAgreement(ServiceBooking $booking, string $by, bool $accept, ?string $proposedAt = null): ServiceBooking
    {
        DB::transaction(function () use ($booking, $by, $accept, $proposedAt) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $agreement = $locked->agreement;

            if (! $locked->isAccepted() || ($agreement['status'] ?? null) !== 'proposed') {
                throw new \DomainException('ไม่มีข้อเสนอที่รอตอบแล้ว');
            }
            if (($agreement['by'] ?? null) === $by) {
                throw new \DomainException('รออีกฝ่ายตอบข้อเสนอนี้ก่อน');
            }
            if ($proposedAt !== null && $proposedAt !== ($agreement['proposed_at'] ?? null)) {
                throw new \DomainException('มีข้อเสนอใหม่กว่านี้ กรุณาดูอีกครั้งก่อนตอบ');
            }

            $changes = ['agreement' => array_merge($agreement, [
                'status' => $accept ? 'accepted' : 'declined',
                'responded_at' => now()->toIso8601String(),
            ])];

            if ($accept) {
                if (($agreement['price'] ?? null) !== null) {
                    $this->jobPayments->assertPriceOpen($locked, (float) $agreement['price']);
                    $changes['agreed_price'] = $agreement['price'];
                }
                if (! empty($agreement['scheduled_at'])) {
                    $changes['scheduled_at'] = \Carbon\Carbon::parse($agreement['scheduled_at'])->setTimezone(config('app.timezone'));
                    // ตกลงเวลาแน่นอนแล้ว → ไม่ใช่ "เร็วที่สุด" อีกต่อไป
                    $changes['intake'] = array_merge($locked->intake ?? [], ['urgency' => 'schedule']);
                }
            }

            $locked->update($changes);
            $locked->logAction($accept ? 'agreement_accepted' : 'agreement_declined', ['by' => $by]);
        });

        $booking->refresh();
        $this->notifyAgreement($booking, $by, $accept ? 'agreement_accepted' : 'agreement_declined');

        return $booking;
    }

    /** แจ้งอีกฝ่าย + ลงข้อความระบบในแชตของงาน (ส่งไม่ออกต้องไม่ย้อนข้อตกลง) */
    protected function notifyAgreement(ServiceBooking $booking, string $by, string $event): void
    {
        if ($by === 'provider') {
            $this->notificationService->pushToCustomer($booking, $event);
        } elseif ($booking->provider) {
            $this->notificationService->pushToProvider($booking, $booking->provider, $event);
        }

        try {
            app(OrderChat\OrderChatService::class)->postBookingAgreement($booking, $event);
        } catch (\Throwable $e) {
            Log::warning('Service booking: agreement chat line failed', ['booking_id' => $booking->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ปล่อยผู้ให้บริการให้ว่างรับงานต่อ — ยกเว้นยังติดงานอื่นอยู่ (งานที่รอตอบ กำลังทำ หรือใกล้ถึงเวลานัด)
     */
    protected function freeProvider(?ServiceProvider $provider, int $exceptBookingId): void
    {
        if (! $provider) {
            return;
        }

        $stillBusy = ServiceBooking::where('provider_id', $provider->id)
            ->whereKeyNot($exceptBookingId)
            ->where(fn ($q) => $q
                ->whereIn('status', array_merge(ServiceBooking::AWAITING_PROVIDER_STATUSES, ['provider_on_way', 'in_progress']))
                ->orWhere(fn ($q2) => $q2
                    ->where('status', 'provider_accepted')
                    ->where('scheduled_at', '<', now()->addHours(self::BUSY_BEFORE_HOURS))))
            ->exists();

        if (! $stillBusy) {
            $provider->setAvailable();
        }
    }

    /**
     * 🛡️ ตรวจใต้ lock ว่างานยังเป็นของช่างคนที่กด (แอดมินอาจโยกงานให้ช่างอื่นระหว่างทาง)
     */
    protected function assertOwnedBy(ServiceBooking $locked, ?int $providerId): void
    {
        if ($providerId !== null && (int) $locked->provider_id !== $providerId) {
            throw new \Exception('งานนี้ถูกมอบให้ผู้ให้บริการคนอื่นแล้ว');
        }
    }

    /**
     * เริ่มเดินทาง
     */
    public function startJourney(ServiceBooking $booking): bool
    {
        DB::transaction(function () use ($booking) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $locked->startJourney();
            $locked->provider?->setBusy();
        });

        $booking->refresh();

        // 🔔 แจ้งลูกค้า + push
        $this->notificationService->pushToCustomer($booking, 'provider_on_way');

        return true;
    }

    /**
     * เริ่มให้บริการ
     */
    public function startService(ServiceBooking $booking): bool
    {
        DB::transaction(function () use ($booking) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $locked->startService();
            $locked->provider?->setBusy();
        });

        $booking->refresh();

        return true;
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
            $waitsForCustomer = $this->jobPayments->onCompleted($booking);

            // ปลดล็อค provider
            $this->freeProvider($booking->provider, (int) $booking->id);

            // ส่ง notification ให้ลูกค้า
            // 🔔 แจ้งลูกค้า + push (เดิมเรียก sendInAppNotification ที่เป็น protected + รับ ServiceProvider → Error ทุกครั้ง)
            $this->notificationService->pushToCustomer($booking, $waitsForCustomer ? 'job_confirm_due' : 'service_completed');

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

            $keepsFee = $locked->keepsCallFeeWhenCancelledBy($cancelledBy);

            // จำสถานะก่อนยกเลิก: ปลดช่างเฉพาะตอนที่ช่างยังผูกกับงานนี้อยู่จริง
            // (provider_rejected = ช่างปฏิเสธไปแล้ว อาจกำลังทำงานอื่น ห้ามตั้งว่าง)
            $holdsProvider = in_array($locked->status, array_merge(
                ServiceBooking::AWAITING_PROVIDER_STATUSES,
                ServiceBooking::COMPLETABLE_STATUSES
            ), true);

            // ยกเลิก
            $locked->cancel($reason, $cancelledBy);

            // คืนเงิน (ถ้าชำระแล้ว) · ลูกค้ายกเลิกหลังมีคนรับงาน = ไม่คืนค่าธรรมเนียมเรียก
            if ($keepsFee) {
                $this->settleCallFee($locked, 'cancelled_after_accept');
            } elseif ($locked->payment_status === 'paid') {
                $this->refundPayment($locked);
            }
            // ค่างานที่พักไว้ยังไม่ถึงมือใคร → คืนเต็มจำนวนไม่ว่าใครยกเลิก (คนละก้อนกับค่าธรรมเนียม)
            $this->jobPayments->onStopped($locked, 'cancelled_by_'.$cancelledBy);

            // ปลดล็อค provider
            if ($holdsProvider) {
                $this->freeProvider($locked->provider, (int) $locked->id);
            }

            return true;
        });

        $booking->refresh();

        // 🔔 แจ้งอีกฝ่ายหลังยกเลิกสำเร็จ (นอกธุรกรรม — ส่งไม่ได้ต้องไม่ย้อนการคืนเงิน)
        $this->notifyCancellation($booking, $cancelledBy);

        return $result;
    }

    /**
     * ปิดบัญชีค่าธรรมเนียมเรียกเป็นรายได้ของแพลตฟอร์ม (ตอนงานจบ หรือยกเลิกโดยไม่คืน) — ครั้งเดียวต่อการจอง
     *
     * เรียกภายในธุรกรรมที่ล็อกแถวการจองแล้ว · ยังไม่รับรู้รายได้ตอนจ่าย เพราะยังต้องคืนได้จนกว่าจะมีคนรับงาน
     */
    public function settleCallFee(ServiceBooking $booking, string $reason): void
    {
        $metadata = is_array($booking->metadata) ? $booking->metadata : [];
        if (! $booking->isCallFee() || $booking->payment_status !== 'paid' || isset($metadata['call_fee_settled'])) {
            return;
        }

        $amount = round((float) ($metadata['paid_amount'] ?? $booking->total_amount), 2);
        if ($amount > 0) {
            app(PlatformRevenueService::class)->recordIncome(
                'admin_services',
                $amount,
                'service_call_fee',
                "ค่าธรรมเนียมเรียกบริการ #{$booking->booking_number}",
                ServiceCommissionService::POOL_SOURCE_TYPE,
                (int) $booking->id,
                (int) $booking->user_id,
                ['reason' => $reason]
            );
        }

        $hold = $this->callFeeHold($booking);
        if ($hold) {
            $this->holds->capture($hold);
        }

        $metadata['call_fee_settled'] = ['amount' => $amount, 'reason' => $reason, 'at' => now()->toIso8601String()];
        $booking->forceFill(['metadata' => $metadata])->save();
    }

    /** ตัดค่าธรรมเนียมไปแล้วแต่งานกลับไปหาคนใหม่หรือต้องคืนเงิน → เอารายได้ของแพลตฟอร์มออก และกลับเป็นล็อกไว้ */
    private function unsettleCallFee(ServiceBooking $booking, string $reason): void
    {
        $metadata = is_array($booking->metadata) ? $booking->metadata : [];
        $settled = $metadata['call_fee_settled'] ?? null;
        if (! $settled) {
            return;
        }

        $this->refundLedger->platformOut(
            PlatformWallet::getAdminServicesWallet(),
            (float) $settled['amount'],
            'service_call_fee_return',
            ServiceCommissionService::POOL_SOURCE_TYPE,
            (int) $booking->id,
            ['reason' => $reason],
            "คืนค่าธรรมเนียมเรียกบริการ #{$booking->booking_number}",
            (int) $booking->user_id
        );
        $hold = $this->callFeeHold($booking);
        if ($hold) {
            $this->holds->reopen($hold);
        }

        unset($metadata['call_fee_settled']);
        $booking->forceFill(['metadata' => $metadata])->save();
    }

    /** ก้อนค่าธรรมเนียมที่ล็อก/ตัดไว้ของงานนี้ (null = งานที่จ่ายก่อนมีระบบล็อก) */
    private function callFeeHold(ServiceBooking $booking): ?WalletHold
    {
        return $booking->isCallFee() ? $this->holds->find(self::HOLD_CALL_FEE, self::HOLD_REFERENCE, (int) $booking->id) : null;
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

        $this->unsettleCallFee($booking, 'refunded');
        $paid = round((float) ($booking->metadata['paid_amount'] ?? $booking->total_amount), 2);
        // หักค่าปรับยกเลิก (ถ้ามี) ออกจากยอดคืน — ไม่เกินยอดที่จ่าย
        $deducted = min(max(0.0, round($deduction, 2)), $paid);
        $amount = round($paid - $deducted, 2);

        if ($amount > 0 && $booking->user) {
            $wallet = $this->walletService->getOrCreateWallet($booking->user);
            if (! $wallet->canReceiveRefund()) {
                throw new \DomainException('กระเป๋าเงินของผู้จองถูกระงับอยู่ กรุณาติดต่อเจ้าหน้าที่เพื่อปลดระงับก่อนคืนเงิน');
            }

            $meta = [
                'booking_id' => $booking->id,
                'wallet_transaction_id' => $booking->metadata['wallet_transaction_id'] ?? null,
                'original_payment_method' => $booking->payment_method,
                'cancellation_fee_deducted' => $deducted,
            ];
            $hold = $deducted > 0 ? null : $this->callFeeHold($booking);
            if ($hold) {
                $this->holds->release($hold, "คืนค่าธรรมเนียมเรียกบริการ #{$booking->booking_number}", 'service_booking_refund', $meta);
            } else {
                $this->walletService->deposit(
                    $wallet,
                    $amount,
                    "คืนเงินการจอง #{$booking->booking_number}",
                    'service_booking_refund',
                    $booking->id,
                    $meta,
                    'refund',
                    true // ล็อก PIN ชั่วคราวรับเงินคืนได้ (ตรวจ canReceiveRefund แล้ว)
                );
            }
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
        // จ่ายแค่ค่าธรรมเนียมเรียก: ค่างานจ่ายกันเองนอกระบบ → ไม่มีเงินผู้ให้บริการ/เงินคืน/PV/คอมให้แจก
        if ($booking->isCallFee()) {
            $this->settleCallFee($booking, 'completed');

            return ['call_fee' => (float) $booking->total_amount];
        }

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
