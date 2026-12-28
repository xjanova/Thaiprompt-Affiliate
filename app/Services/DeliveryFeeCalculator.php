<?php

namespace App\Services;

use App\Exceptions\RiderJobException;
use App\Models\FreshMarketSeller;
use App\Models\Setting;
use App\Services\Routing\RouteResult;
use App\Services\Routing\RouteService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * คำนวณค่าส่งไรเดอร์ + ส่วนแบ่งไรเดอร์/แพลตฟอร์ม (แหล่งความจริงเดียวของระบบ)
 *
 * ทุกที่ที่ต้องรู้ค่าส่ง (หน้าชำระเงิน, ตลาดไทยพร้อม, สร้างงานไรเดอร์) ต้องเรียก quote() ตัวนี้
 * เพื่อให้ "ค่าส่งที่ลูกค้าจ่าย" = "total_fee ของงานไรเดอร์" เสมอ
 *
 * สูตร:
 *   distance_km   = ระยะตามถนนจาก RouteService (Valhalla → Google → เส้นตรง × rider.road_factor)
 *   distance_fee  = max(0, distance_km − rider.free_km) × rider.per_km_fee
 *   total_fee     = ปัดขึ้นเป็นบาทเต็ม( max(rider.min_fee, rider.base_fee + distance_fee) ) + surcharge
 *   surcharge     = rider.night_surcharge (ช่วง [night_start_hour, night_end_hour)) + rider.peak_surcharge (ชั่วโมงเร่งด่วน)
 *   rider_earnings = total_fee × rider.rider_share_percent / 100
 *   platform_fee  = total_fee − rider_earnings
 *
 * ไรเดอร์รอบ 2 (2026-10-04) — ร้านกำหนดเพิ่มได้ (คอลัมน์ของ vendor_stores / fresh_market_sellers):
 *   shop_bonus   = rider_bonus_peak (ถ้ามากกว่า rider_bonus และอยู่ในชั่วโมงเร่งด่วน) ไม่งั้น rider_bonus — ไรเดอร์ได้เต็ม ร้านจ่าย
 *   free_delivery = rider_free_delivery → buyer_fee = 0 และ shop_subsidy = total_fee (ร้านออกค่าส่งทั้งหมด)
 *   rider_total  = rider_earnings + shop_bonus
 *   total_fee ยังหมายถึง "ค่าส่งเต็ม" เสมอ · buyer_fee = ที่ผู้ซื้อจ่ายจริง
 *   เพดาน (capShopCosts): shop_subsidy + shop_bonus ≤ รายได้สุทธิของร้านจากออเดอร์นั้น — ลดค่าส่งที่ออกให้ก่อน แล้วลดโบนัส
 *
 * ค่าตั้งค่าอ่านจากตาราง settings (group = rider) ผ่าน key ใน DEFAULTS
 * ส่ง $overrides เข้า constructor ได้ (ใช้ในเทสต์ที่ไม่มีฐานข้อมูล — โหมดนี้คิดระยะแบบเส้นตรงเท่านั้น ไม่ยิงเครือข่าย)
 */
class DeliveryFeeCalculator
{
    /**
     * ชั่วโมงเร่งด่วน [เริ่ม, จบ) ตามเวลาไทย — ไรเดอร์ว่างน้อย ร้านตั้งโบนัสช่วงนี้แยกได้
     *
     * @var array<int, array{0: int, 1: int}>
     */
    public const PEAK_HOURS = [[11, 13], [17, 19]];

    /** เขตเวลาที่ใช้ตัดสินกลางคืน/ชั่วโมงเร่งด่วน */
    public const TIMEZONE = 'Asia/Bangkok';

    /** เวลารับของ/ส่งมอบที่บวกในเวลาวิ่งส่ง (นาที) */
    private const PICKUP_BUFFER_MINUTES = 5;

    /** โบนัสไรเดอร์ที่ร้านตั้งได้สูงสุด (บาท/ออเดอร์) — ตรงกับ validation ของ PUT /seller/rider-pay */
    public const MAX_SHOP_BONUS = 100.0;

    /**
     * ค่าเริ่มต้นของทุก key ระบบไรเดอร์ (ต้องตรงกับ migration seed_rider_dispatch_settings)
     *
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'rider.dispatch_mode' => 'broadcast',
        'rider.require_deposit' => false,
        // (2026-12-20 เจ้าของ: ค่าส่งขั้นต่ำของระบบ ฿10) — 1 กม.แรก ฿10 แล้วกิโลละ ฿10
        //   1 กม. = 10 · 2 กม. = 20 · 3 กม. = 30 · 5 กม. = 50 · 10 กม. = 100 · 15 กม. = 150
        //   (เดิม 30 บาทรวม 2 กม.แรก + 10/กม. → ระยะสั้นแพงเกิน · ระยะไกลเท่าเดิมลบ 10 บาท)
        'rider.base_fee' => 10.0,
        'rider.per_km_fee' => 10.0,
        'rider.free_km' => 1.0,
        'rider.min_fee' => 10.0,
        'rider.max_distance_km' => 15.0,
        'rider.road_factor' => 1.3,
        'rider.rider_share_percent' => 80.0,
        'rider.offer_radius_km' => 5.0,
        'rider.max_offer_radius_km' => 10.0,
        'rider.max_dispatch_rounds' => 3,
        'rider.rebroadcast_interval_minutes' => 2,
        'rider.offer_timeout_seconds' => 120,
        'rider.max_cod_amount' => 2000.0,
        'rider.pending_timeout_minutes' => 10,
        'rider.location_fresh_minutes' => 15,
        'rider.location_retention_days' => 30,
        'rider.tracking_expiry_hours' => 24,
        'rider.tracking_grace_minutes' => 15,
        'rider.avg_speed_kmh' => 25.0,
        'rider.max_release_count' => 3,
        // ===== ไรเดอร์รอบ 2 (2026-10-04) =====
        // ส่วนเพิ่มค่าส่งช่วงกลางคืน/ชั่วโมงเร่งด่วน (บาท) — 0 = ไม่เพิ่ม จนกว่าแอดมินจะตั้ง
        'rider.night_surcharge' => 0.0,
        'rider.night_start_hour' => 22,
        'rider.night_end_hour' => 6,
        'rider.peak_surcharge' => 0.0,
        // งานไรเดอร์ต้องจ่ายก่อน (เงินพักไว้จนส่งมอบ) — 0 = ปิดเก็บเงินปลายทางกับไรเดอร์
        'rider.allow_cod' => false,
        // ส่งมอบของ: งานใหม่ต้องสแกน · รัศมีจุดส่ง (ม.) · อายุ QR (วิ) · รอผู้ซื้อ (วิ) · ปลดเงินอัตโนมัติ (ชม.)
        'rider.handover_enabled' => true,
        'rider.handover_geofence_m' => 150,
        'rider.handover_qr_ttl_seconds' => 60,
        'rider.handover_wait_seconds' => 180,
        'rider.handover_auto_release_hours' => 24,
        // รอบแก้ 2: ผู้ซื้อสแกนยืนยันรับของแล้วแต่ไรเดอร์ยืนยันไม่ได้ (มือถือดับ) → ปลดเงินอัตโนมัติหลังกี่นาที
        'rider.handover_buyer_confirmed_release_minutes' => 30,
        // (2026-12-17) เก็บกวาดงานค้างจากกติกาเดิม: ไรเดอร์สแกนแล้วแต่ผู้ซื้อไม่สแกนกลับ → ปลดเงินอัตโนมัติหลังกี่นาที
        // (กติกาใหม่ไรเดอร์สแกน = ปิดงานทันที ไม่มีงานใหม่เข้าสถานะนี้)
        'rider.handover_rider_confirmed_release_minutes' => 60,
        // สแกนรับของที่ร้าน (2026-12-17): งานที่มีออเดอร์ต้นทาง ไรเดอร์ต้องสแกน QR/กรอกรหัสของร้านที่ร้าน (ปิด = กดปุ่ม "รับของแล้ว" แบบเดิม)
        // ⚠️ ค่าเริ่มต้นปิดไว้ก่อน: แอปไรเดอร์รุ่นเก่าไม่มีปุ่มสแกน และหน้าออเดอร์ร้านบนเว็บยังไม่โชว์ QR
        //    เปิดในหน้าแอดมินหลังแอปรุ่นใหม่ขึ้นสโตร์ + ขยับ RIDER_MIN_APP_BUILD แล้วเท่านั้น
        'rider.pickup_scan_required' => false,
        // ล็อกเรียกไรเดอร์: ผู้ซื้อคนนั้นต้องให้หัวใจไรเดอร์คนนั้นอย่างน้อยกี่ดวง (เกิน 10 = 11) · สิทธิ์รับก่อนกี่วินาที
        'rider.lock_min_hearts' => 11,
        'rider.lock_offer_seconds' => 60,
        // ไรเดอร์ใกล้ฉัน: รัศมี (กม.) · เบลอตำแหน่ง (ม.)
        'rider.nearby_radius_km' => 3.0,
        'rider.nearby_fuzz_m' => 200,
        // ===== กติกาตัดเวลา (2026-10-13 เจ้าของระบบตัดสินแล้ว) — นับจากรอบหาไรเดอร์ปัจจุบัน (rider_jobs.search_started_at) =====
        // หาไรเดอร์ไม่ได้: ผู้ซื้อยกเลิก+คืนเงินเต็มได้หลังกี่นาที · ระบบยกเลิก+คืนเงินเอง (ร้านไม่ได้เงิน) หลังกี่นาที
        'rider.no_rider_buyer_cancel_minutes' => 30,
        'rider.no_rider_auto_cancel_minutes' => 60,
        // ไรเดอร์รับงานแล้ว GPS หาย: ก่อนรับของ → คืนงานเข้าคิวอัตโนมัติ · หลังรับของ → แจ้งแอดมิน+ผู้ซื้อ (ครั้งเดียวต่อเหตุการณ์)
        'rider.gps_lost_release_minutes' => 10,
        // ===== ขนาดของ + โบนัสรายออเดอร์ที่ร้านเติมเอง (2026-12-16) =====
        // เพดานโบนัสต่อออเดอร์ (รวมโบนัสร้านที่ล็อกตอนสั่ง) · โบนัสที่แนะนำตามขนาด · แจ้งร้านให้เพิ่มโบนัสหลังรอกี่นาที
        'rider.max_order_bonus' => 200.0,
        'rider.size_bonus_hint_medium' => 20.0,
        'rider.size_bonus_hint_large' => 50.0,
        'rider.boost_nudge_minutes' => 5,
        // ===== เงินประกันไรเดอร์แบบผ่อนหักจากค่าวิ่ง (2026-12-17) =====
        // ไรเดอร์เลือกยอดหักต่อบิลเอง (riders.deposit_per_bill) · แอดมินตั้งยอดรวม + ขั้นต่ำ/สูงสุดต่อบิล (0 = ไม่จำกัด)
        // ค่าจริงใน DB ตั้งโดย migration 2026_12_17_190000 (เปิด + ยอดรวม 500) — ด้านล่างเป็นค่าสำรองเมื่อไม่มีแถว
        // ดู App\Services\Rider\RiderDepositService
        'rider.deposit_installment_enabled' => false,
        'rider.deposit_target_amount' => 500.0,
        'rider.deposit_min_per_bill' => 0.0,
        'rider.deposit_max_per_bill' => 0.0,
        // รับงานบิลรวมได้ไม่เกิน N เท่าของเงินประกันที่วางแล้ว (0 = ไม่จำกัด) · บิลต่ำกว่า free_order_limit รับได้ทุกคน
        'rider.deposit_order_multiplier' => 2.0,
        'rider.deposit_free_order_limit' => 200.0,
        // ===== น้ำหนักของ (2026-12-20) =====
        // ของหนักเกิน weight_free_kg → ร้านต้องเพิ่มค่าของหนักให้ไรเดอร์ กิโลละ weight_fee_per_kg (นับเศษเป็นกิโลเต็ม)
        // เกิน weight_max_kg = เกินที่มอเตอร์ไซค์รับได้ → เตือนร้านแรง ๆ (ไม่บล็อก)
        'rider.weight_free_kg' => 1.0,
        'rider.weight_fee_per_kg' => 5.0,
        'rider.weight_max_kg' => 20.0,
        // ===== ต้นทุนเที่ยววิ่งจาก GPS (2026-12-28) — คำนวณและแสดงผลอย่างเดียว ยังไม่จ่ายจริง (TripCostService) =====
        // รถติด: นาทีแรกที่ไม่คิด · บาทต่อนาทีหลังจากนั้น · เส้นทาง: ห่างเส้นได้กี่เมตร · ออกนอกเส้นรวมเกินนี้ (ม.) = ไม่คิดส่วนเพิ่ม
        'rider.trip_cost_enabled' => true,
        'rider.trip_traffic_free_minutes' => 3.0,
        'rider.trip_traffic_rate' => 1.0,
        'rider.trip_route_tolerance_m' => 80,
        'rider.trip_off_route_max_m' => 300,
        // ราคาเชื้อเพลิง (บาท/ลิตร · NGV บาท/กก. · ไฟฟ้า บาท/หน่วย) — น้ำมันดึงจาก ปตท./บางจากทุกวัน (FuelPriceService)
        // ตัวเลขข้างล่างใช้เฉพาะก่อนดึงครั้งแรก · LPG NGV ไฟฟ้า แอดมินกรอกเอง
        'rider.fuel_price_auto' => true,
        'rider.fuel_price_gasohol_95' => 32.0,
        'rider.fuel_price_gasohol_91' => 31.5,
        'rider.fuel_price_gasoline_95' => 40.0,
        'rider.fuel_price_e20' => 29.5,
        'rider.fuel_price_e85' => 27.0,
        'rider.fuel_price_diesel' => 31.5,
        'rider.fuel_price_diesel_b20' => 31.5,
        'rider.fuel_price_lpg' => 15.0,
        'rider.fuel_price_ngv' => 19.5,
        'rider.fuel_price_electricity' => 4.5,
        // ===== ฝากซื้อจากสาขาแบรนด์ (2026-12-22) — ปิดไว้จนกว่าแอปไรเดอร์รุ่นที่แจ้งราคาได้จะขึ้นสโตร์ =====
        'rider.errand_enabled' => false,
        'rider.errand_min_fee' => 20.0,
        // ค่าอ้อมไปร้าน (เจ้าของตัดสิน 2026-12-22): ฟรี 2 กม.แรก ที่เกินกิโลละ 10
        'rider.errand_detour_free_km' => 2.0,
        'rider.errand_detour_per_km' => 10.0,
        'rider.errand_max_budget' => 3000.0,
        // เกิน rider.max_distance_km ต้องมีทิปขั้นต่ำ · เกิน errand_max_km สั่งไม่ได้
        'rider.errand_max_km' => 30.0,
        'rider.errand_far_min_tip' => 30.0,
        'rider.errand_approve_minutes' => 10,
        // ยกเลิกหลังไรเดอร์เดินทางแล้ว ไรเดอร์ได้กี่ % ของรายได้ค่าส่ง (หักจากผู้ซื้อ)
        'rider.errand_cancel_percent' => 50.0,
    ];

    /**
     * ขนาดของที่ร้านเลือกตอนเรียกไรเดอร์ (ไรเดอร์เห็นก่อนกดรับงาน)
     *
     * @var array<string, string>
     */
    public const PACKAGE_SIZES = [
        'small' => 'ของชิ้นเล็ก',
        'medium' => 'ของขนาดกลาง',
        'large' => 'ของชิ้นใหญ่/หนัก',
    ];

    /** ขนาดเริ่มต้นเมื่อร้านไม่ได้เลือก */
    public const DEFAULT_PACKAGE_SIZE = 'small';

    /**
     * รัศมีโลก (กม.)
     */
    private const EARTH_RADIUS_KM = 6371.0;

    /**
     * ค่าที่โหลดแล้ว (โหลดครั้งเดียวต่อ instance)
     *
     * @var array<string, mixed>|null
     */
    private ?array $values = null;

    /**
     * @param  array<string, mixed>|null  $overrides  ค่าที่ใช้แทน settings (ถ้าส่งมา จะไม่แตะฐานข้อมูลเลย)
     * @param  RouteService|null  $routes  ตัวหาระยะตามถนน (null = ใช้ของ container — ยกเว้นโหมด overrides ที่คิดเส้นตรงอย่างเดียว)
     */
    public function __construct(
        private readonly ?array $overrides = null,
        private readonly ?RouteService $routes = null,
    ) {}

    /**
     * อ่านค่าตั้งค่าระบบไรเดอร์ 1 key (มีค่า default เสมอ)
     */
    public function setting(string $key): mixed
    {
        $values = $this->values();

        return array_key_exists($key, $values) ? $values[$key] : (self::DEFAULTS[$key] ?? null);
    }

    public function floatSetting(string $key): float
    {
        return (float) $this->setting($key);
    }

    public function intSetting(string $key): int
    {
        return (int) $this->setting($key);
    }

    public function boolSetting(string $key): bool
    {
        $value = $this->setting($key);

        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * โหมดกระจายงาน: broadcast (ส่งทุกคนในรัศมี คนแรกที่กดได้) | cascade (เสนอทีละคน)
     */
    public function dispatchMode(): string
    {
        $mode = (string) $this->setting('rider.dispatch_mode');

        return in_array($mode, ['broadcast', 'cascade'], true) ? $mode : 'broadcast';
    }

    public function maxCodAmount(): float
    {
        return $this->floatSetting('rider.max_cod_amount');
    }

    public function maxDistanceKm(): float
    {
        return $this->floatSetting('rider.max_distance_km');
    }

    /**
     * ระยะส่งไกลสุดของร้านนี้ (กม.) = ค่าที่ร้านตั้ง (rider_max_distance_km) แต่ไม่เกินเพดานระบบ
     *
     * ร้านไม่ได้ตั้ง/ตั้ง 0 = ใช้เพดานระบบ rider.max_distance_km (2026-12-19 เจ้าของ: "ให้ร้านค้ากำหนดว่าส่งได้ไม่เกินกี่กิโล")
     */
    public function maxDistanceKmFor(?Model $store): float
    {
        $system = $this->maxDistanceKm();
        $own = $store?->getAttribute('rider_max_distance_km');

        if (is_numeric($own) && (float) $own > 0) {
            return round(min($system, (float) $own), 2);
        }

        return $system;
    }

    /**
     * ระยะทางอยู่ในพื้นที่ให้บริการหรือไม่ (ส่งร้านมา = ใช้ระยะไกลสุดที่ร้านตั้ง)
     */
    public function isWithinServiceArea(float $distanceKm, ?Model $store = null): bool
    {
        return $distanceKm <= $this->maxDistanceKmFor($store);
    }

    /**
     * พิกัดใช้งานได้หรือไม่ (ไม่ใช่ 0,0 และอยู่ในช่วงที่ถูกต้อง)
     */
    public static function isValidCoordinate(mixed $lat, mixed $lng): bool
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }

        $lat = (float) $lat;
        $lng = (float) $lng;

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return false;
        }

        // 0,0 = ค่าว่างที่หลุดมา (กลางทะเล) ไม่ใช่พิกัดจริงในไทย
        return ! (abs($lat) < 0.000001 && abs($lng) < 0.000001);
    }

    /**
     * ระยะทางเส้นตรงบนผิวโลก (กม.) ด้วยสูตร Haversine — ไม่ปัดเศษ
     */
    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lngDelta / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * ระยะทางถนนโดยประมาณ (กม.) = เส้นตรง × road_factor ปัด 2 ตำแหน่ง
     */
    public function roadDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $factor = max(1.0, $this->floatSetting('rider.road_factor'));

        return round(self::haversineKm($lat1, $lng1, $lat2, $lng2) * $factor, 2);
    }

    /**
     * ใบเสนอราคาค่าส่ง (ระยะตามถนนจริง + ส่วนเพิ่มตามช่วงเวลา + ค่าที่ร้านตั้ง)
     *
     * @param  Model|null  $store  ร้านต้นทาง (VendorStore / FreshMarketSeller) — อ่าน rider_bonus, rider_bonus_peak, rider_free_delivery
     * @param  CarbonInterface|null  $at  เวลาที่ใช้ตัดสินกลางคืน/ชั่วโมงเร่งด่วน (null = ตอนนี้)
     * @return array{distance_km: float, base_fee: float, distance_fee: float, total_fee: float, rider_earnings: float, platform_fee: float, estimated_duration_minutes: int, prep_minutes: int, rider_to_shop_minutes: int, eta_min_minutes: int, eta_max_minutes: int, within_service_area: bool, max_distance_km: float, distance_source: string, route_polyline: ?string, surcharge: float, shop_bonus: float, shop_subsidy: float, free_delivery: bool, buyer_fee: float, rider_total: float, subsidy_capped: bool, bonus_capped: bool}
     *
     * @throws RiderJobException INVALID_LOCATION เมื่อพิกัดไม่ถูกต้อง
     */
    public function quote(float $pickupLat, float $pickupLng, float $dropLat, float $dropLng, ?Model $store = null, ?CarbonInterface $at = null): array
    {
        if (! self::isValidCoordinate($pickupLat, $pickupLng)) {
            throw RiderJobException::invalidLocation('จุดรับของ');
        }
        if (! self::isValidCoordinate($dropLat, $dropLng)) {
            throw RiderJobException::invalidLocation('จุดส่งของ');
        }

        $route = $this->route($pickupLat, $pickupLng, $dropLat, $dropLng);

        return $this->quoteForDistance($route->distance_km, $store, $at ?? now(), $route);
    }

    /**
     * ระยะ/เวลา/เส้นทางจากจุดรับ → จุดส่ง
     *
     * โหมด overrides (เทสต์ไม่มีฐานข้อมูล) ไม่มี RouteService → คิดเส้นตรง × road_factor แบบเดิม ไม่ยิงเครือข่าย
     */
    public function route(float $pickupLat, float $pickupLng, float $dropLat, float $dropLng): RouteResult
    {
        $routes = $this->routes ?? ($this->overrides === null ? app(RouteService::class) : null);
        $roadFactor = max(1.0, $this->floatSetting('rider.road_factor'));
        $speed = max(5.0, $this->floatSetting('rider.avg_speed_kmh'));

        if ($routes === null) {
            $distanceKm = $this->roadDistanceKm($pickupLat, $pickupLng, $dropLat, $dropLng);

            return new RouteResult($distanceKm, max(1, (int) ceil($distanceKm / $speed * 60)), null, RouteResult::SOURCE_HAVERSINE);
        }

        return $routes->route($pickupLat, $pickupLng, $dropLat, $dropLng, $roadFactor, $speed);
    }

    /**
     * ใบเสนอราคาจากระยะทางที่รู้แล้ว (กม.)
     *
     * ส่วนเพิ่มกลางคืน/เร่งด่วนคิดเฉพาะเมื่อส่ง $at มา (ตารางค่าส่งในหน้าแอดมิน/ผู้ช่วยตั้งราคาไม่ขึ้นกับเวลา)
     * ไม่ส่ง $at = โบนัสร้านใช้ rider_bonus ปกติ
     *
     * @param  Model|null  $store  ร้านต้นทาง (อ่าน rider_bonus, rider_bonus_peak, rider_free_delivery)
     * @param  RouteResult|null  $route  ผลเส้นทาง (ให้ distance_source, route_polyline, เวลาเดินทางจริง)
     * @return array{distance_km: float, base_fee: float, distance_fee: float, total_fee: float, rider_earnings: float, platform_fee: float, estimated_duration_minutes: int, prep_minutes: int, rider_to_shop_minutes: int, eta_min_minutes: int, eta_max_minutes: int, within_service_area: bool, max_distance_km: float, distance_source: string, route_polyline: ?string, surcharge: float, shop_bonus: float, shop_subsidy: float, free_delivery: bool, buyer_fee: float, rider_total: float, subsidy_capped: bool, bonus_capped: bool}
     */
    public function quoteForDistance(float $distanceKm, ?Model $store = null, ?CarbonInterface $at = null, ?RouteResult $route = null): array
    {
        $distanceKm = round(max(0.0, $distanceKm), 2);

        $baseFee = round(max(0.0, $this->floatSetting('rider.base_fee')), 2);
        $perKm = max(0.0, $this->floatSetting('rider.per_km_fee'));
        $freeKm = max(0.0, $this->floatSetting('rider.free_km'));
        $minFee = max(0.0, $this->floatSetting('rider.min_fee'));

        $rawDistanceFee = max(0.0, $distanceKm - $freeKm) * $perKm;

        // ปัดขึ้นเป็นบาทเต็ม (กันเศษสตางค์บนใบเสร็จ) และไม่ต่ำกว่าค่าส่งขั้นต่ำ
        $formulaFee = (float) ceil(round(max($minFee, $baseFee + $rawDistanceFee), 2));
        $formulaFee = max($formulaFee, $baseFee);

        // ส่วนเพิ่มกลางคืน/ชั่วโมงเร่งด่วน (ผู้ซื้อจ่าย ไรเดอร์ได้ส่วนแบ่งตามปกติ)
        $surcharge = $at !== null ? $this->surchargeAt($at) : 0.0;
        $totalFee = round($formulaFee + $surcharge, 2);

        // distance_fee = ส่วนที่เกินค่าพื้นฐาน (รวมส่วนเติมให้ถึงขั้นต่ำ) → base + distance + surcharge = total เสมอ
        $distanceFee = round($totalFee - $baseFee - $surcharge, 2);

        $split = $this->split($totalFee);

        // ค่าที่ร้านตั้ง: โบนัสไรเดอร์ (ร้านจ่าย ไรเดอร์ได้เต็ม) + ส่งฟรี (ร้านออกค่าส่งทั้งหมดแทนผู้ซื้อ)
        $shopBonus = $this->shopBonusFor($store, $at);
        $freeDelivery = self::storeFreeDelivery($store);

        $durationMinutes = $route !== null
            ? $route->duration_minutes + self::PICKUP_BUFFER_MINUTES
            : $this->estimateDurationMinutes($distanceKm);

        return [
            'distance_km' => $distanceKm,
            'base_fee' => $baseFee,
            'distance_fee' => $distanceFee,
            'total_fee' => $totalFee,
            'rider_earnings' => $split['rider_earnings'],
            'platform_fee' => $split['platform_fee'],
            // เวลาวิ่งส่งอย่างเดียว (ร้าน → ลูกค้า + รับของ 5 นาที) — ไม่ใช่เวลาที่ลูกค้าจะได้ของ
            'estimated_duration_minutes' => $durationMinutes,
            // ⏱️ (2026-12-23) ช่วงเวลาที่ลูกค้าจะได้ของ: เตรียมของ + ไรเดอร์ไปร้าน + วิ่งส่ง
            ...$this->etaRange($durationMinutes, $store),
            'within_service_area' => $this->isWithinServiceArea($distanceKm, $store),
            'max_distance_km' => round($this->maxDistanceKmFor($store), 2),
            // ===== ไรเดอร์รอบ 2 =====
            'distance_source' => $route?->source ?? RouteResult::SOURCE_HAVERSINE,
            'route_polyline' => $route?->polyline,
            'surcharge' => $surcharge,
            'shop_bonus' => $shopBonus,
            'shop_subsidy' => $freeDelivery ? $totalFee : 0.0,
            'free_delivery' => $freeDelivery,
            'buyer_fee' => $freeDelivery ? 0.0 : $totalFee,
            'rider_total' => round($split['rider_earnings'] + $shopBonus, 2),
            // ยังไม่รู้ยอดของออเดอร์ = ยังไม่ถูกจำกัด (capShopCosts ตั้งค่าเมื่อรู้รายได้ร้าน)
            'subsidy_capped' => false,
            'bonus_capped' => false,
        ];
    }

    /**
     * เพดานต้นทุนไรเดอร์ที่ร้านเลือกจ่าย (money-review C1) — ร้านจ่ายได้ไม่เกินรายได้สุทธิที่คาดว่าจะได้จากออเดอร์นั้น
     *
     * ไม่งั้นสินค้า ฿1 + ส่งฟรี + โบนัส 100 ที่ 15 กม. → แพลตฟอร์มจ่ายไรเดอร์เกินเงินที่ผู้ซื้อจ่ายเข้ามา
     * (ตอนแบ่งเงิน capRiderDeduction หักร้านได้ไม่เกินรายได้ ส่วนที่เหลือแพลตฟอร์มรับภาระ)
     *
     * ลำดับการลด: ค่าส่งที่ร้านออกให้ก่อน (ผู้ซื้อจ่ายส่วนที่เหลือ → buyer_fee สูงขึ้น, subsidy_capped)
     * แล้วจึงลดโบนัสไรเดอร์ (bonus_capped) · ค่าส่งเต็ม (total_fee) และส่วนแบ่งไรเดอร์ไม่เปลี่ยน
     *
     * ฟังก์ชันบริสุทธิ์ (ไม่แตะฐานข้อมูล) — เรียกซ้ำด้วยงบที่น้อยลงได้ผลเท่ากับเรียกครั้งเดียวด้วยงบนั้น
     *
     * @param  array<string, mixed>  $quote  ผลจาก quote()/quoteForDistance() (ใช้ total_fee, rider_earnings, shop_bonus, shop_subsidy, free_delivery)
     * @param  float  $shopNet  รายได้สุทธิที่ร้านคาดว่าจะได้ = ยอดสินค้าหลังส่วนลดที่ร้านออก − GP/VAT/ค่าแนะนำ ตามอัตราปัจจุบัน
     * @param  float  $otherShopCosts  ต้นทุนอื่นที่ร้านจ่ายจากรายได้ก้อนเดียวกันก่อน (เช่น ส่วนลดค่าส่งจากคูปองร้าน)
     * @return array<string, mixed> quote เดิมที่ปรับ shop_subsidy, shop_bonus, buyer_fee, rider_total, free_delivery + subsidy_capped, bonus_capped
     */
    public static function capShopCosts(array $quote, float $shopNet, float $otherShopCosts = 0.0): array
    {
        $budget = round(max(0.0, $shopNet - max(0.0, $otherShopCosts)), 2);
        $totalFee = round(max(0.0, (float) ($quote['total_fee'] ?? 0)), 2);
        $wantSubsidy = round(min($totalFee, max(0.0, (float) ($quote['shop_subsidy'] ?? 0))), 2);
        $wantBonus = round(max(0.0, (float) ($quote['shop_bonus'] ?? 0)), 2);

        // 1) ค่าส่งที่ร้านออกให้ก่อน 2) โบนัสไรเดอร์จากงบที่เหลือ
        $subsidy = round(min($wantSubsidy, $budget), 2);
        $bonus = round(min($wantBonus, max(0.0, $budget - $subsidy)), 2);

        $subsidyCapped = $subsidy < $wantSubsidy || ! empty($quote['subsidy_capped']);
        $bonusCapped = $bonus < $wantBonus || ! empty($quote['bonus_capped']);

        $quote['shop_subsidy'] = $subsidy;
        $quote['shop_bonus'] = $bonus;
        $quote['buyer_fee'] = round($totalFee - $subsidy, 2);
        $quote['rider_total'] = round((float) ($quote['rider_earnings'] ?? 0) + $bonus, 2);
        // ร้านเลือกส่งฟรีแต่ออกได้ไม่เต็ม → ผู้ซื้อจ่ายส่วนที่เหลือ ไม่ใช่ "ส่งฟรี" แล้ว
        $quote['free_delivery'] = (bool) ($quote['free_delivery'] ?? false) && ! $subsidyCapped;
        $quote['subsidy_capped'] = $subsidyCapped;
        $quote['bonus_capped'] = $bonusCapped;

        return $quote;
    }

    /**
     * ส่วนเพิ่มค่าส่ง ณ เวลาที่กำหนด (บาท) = กลางคืน + ชั่วโมงเร่งด่วน (ถ้าซ้อนกันได้ทั้งคู่)
     */
    public function surchargeAt(CarbonInterface $at): float
    {
        $hour = $this->localHour($at);
        $surcharge = 0.0;

        if ($this->isNightHour($hour)) {
            $surcharge += max(0.0, $this->floatSetting('rider.night_surcharge'));
        }

        if (self::isPeakHour($hour)) {
            $surcharge += max(0.0, $this->floatSetting('rider.peak_surcharge'));
        }

        return round($surcharge, 2);
    }

    /**
     * ชั่วโมงนี้ (0–23 เวลาไทย) อยู่ช่วงกลางคืน [night_start_hour, night_end_hour) หรือไม่ — ข้ามเที่ยงคืนได้ เช่น 22 → 6
     * เริ่ม = จบ หมายถึงปิดส่วนเพิ่มกลางคืน
     */
    public function isNightHour(int $hour): bool
    {
        $start = ((($this->intSetting('rider.night_start_hour')) % 24) + 24) % 24;
        $end = ((($this->intSetting('rider.night_end_hour')) % 24) + 24) % 24;

        if ($start === $end) {
            return false;
        }

        return $start < $end
            ? $hour >= $start && $hour < $end
            : $hour >= $start || $hour < $end;
    }

    /**
     * ชั่วโมงนี้ (0–23 เวลาไทย) เป็นชั่วโมงเร่งด่วนหรือไม่ (PEAK_HOURS)
     */
    public static function isPeakHour(int $hour): bool
    {
        foreach (self::PEAK_HOURS as [$start, $end]) {
            if ($hour >= $start && $hour < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * เวลานี้เป็นชั่วโมงเร่งด่วนหรือไม่
     */
    public function isPeakAt(CarbonInterface $at): bool
    {
        return self::isPeakHour($this->localHour($at));
    }

    /**
     * โบนัสไรเดอร์ที่ร้านจ่าย (บาท) — ชั่วโมงเร่งด่วนใช้ rider_bonus_peak ถ้ามากกว่า rider_bonus
     */
    public function shopBonusFor(?Model $store, ?CarbonInterface $at = null): float
    {
        if ($store === null) {
            return 0.0;
        }

        $bonus = self::clampBonus($store->getAttribute('rider_bonus'));
        $peak = self::clampBonus($store->getAttribute('rider_bonus_peak'));

        if ($at !== null && $peak > $bonus && $this->isPeakAt($at)) {
            return $peak;
        }

        return $bonus;
    }

    /**
     * ขนาดของที่ถูกต้อง (ค่าเสีย/ว่าง = small)
     */
    public static function normalizePackageSize(mixed $size): string
    {
        $size = is_string($size) ? strtolower(trim($size)) : '';

        return array_key_exists($size, self::PACKAGE_SIZES) ? $size : self::DEFAULT_PACKAGE_SIZE;
    }

    /**
     * ชื่อขนาดของภาษาไทย
     */
    public static function packageSizeLabel(mixed $size): string
    {
        return self::PACKAGE_SIZES[self::normalizePackageSize($size)];
    }

    /**
     * โบนัสที่แนะนำให้ร้านเติมตามขนาดของ (บาท) — แนะนำเท่านั้น ไม่บังคับ
     */
    public function sizeBonusHint(mixed $size): float
    {
        return match (self::normalizePackageSize($size)) {
            'medium' => round(max(0.0, $this->floatSetting('rider.size_bonus_hint_medium')), 2),
            'large' => round(max(0.0, $this->floatSetting('rider.size_bonus_hint_large')), 2),
            default => 0.0,
        };
    }

    /**
     * กติกาน้ำหนักของ (2026-12-20) — ค่าของหนักที่ร้านต้องจ่ายเพิ่มให้ไรเดอร์
     *
     * เจ้าของ: "ถ้าของหนัก ร้านต้องเพิ่มค่าไรเดอร์ และระบบต้องเตือน เช่นเกิน 1 กก. คิดกิโลละ..."
     *   extra_kg       = น้ำหนักส่วนที่เกิน weight_free_kg ปัดขึ้นเป็นกิโลเต็ม (1.2 กก. → 1 กิโล)
     *   surcharge      = extra_kg × weight_fee_per_kg
     *   required_bonus = โบนัสไรเดอร์ขั้นต่ำที่ร้านต้องตั้ง = max(surcharge, ฿10) เมื่อมีค่าของหนัก
     *                    (โบนัสที่ร้านตั้งเริ่มที่ ShippingService::MIN_CHARGE_FEE อยู่แล้ว)
     *   is_overweight  = เกิน weight_max_kg (เกินที่มอเตอร์ไซค์รับได้) → เตือนแรง ไม่บล็อก
     *
     * @param  float|null  $weightKg  น้ำหนักรวม (กก.) · null/0 = ไม่ทราบหรือเบา
     * @return array{weight_kg: ?float, free_kg: float, per_kg: float, max_kg: float, extra_kg: int, surcharge: float, required_bonus: float, is_heavy: bool, is_overweight: bool}
     */
    public function weightRule(?float $weightKg): array
    {
        $freeKg = round(max(0.0, $this->floatSetting('rider.weight_free_kg')), 2);
        $perKg = round(max(0.0, $this->floatSetting('rider.weight_fee_per_kg')), 2);
        $maxKg = round(max(0.0, $this->floatSetting('rider.weight_max_kg')), 2);
        $weight = $weightKg !== null && $weightKg > 0 ? round($weightKg, 2) : null;

        // ปัดเศษ 3 ตำแหน่งก่อน ceil กันเศษทศนิยมลอย (2.0000001 → 2 ไม่ใช่ 3)
        $extraKg = $weight !== null ? (int) ceil(round(max(0.0, $weight - $freeKg), 3)) : 0;
        $surcharge = round($extraKg * $perKg, 2);

        return [
            'weight_kg' => $weight,
            'free_kg' => $freeKg,
            'per_kg' => $perKg,
            'max_kg' => $maxKg,
            'extra_kg' => $extraKg,
            'surcharge' => $surcharge,
            // ปัดขึ้นเป็นบาทเต็ม — โบนัสตั้งทีละบาท (ค่ากิโลละ ฿2.5 × 5 = 12.5 → ต้องตั้ง ฿13)
            'required_bonus' => $surcharge > 0 ? (float) ceil(round(max($surcharge, (float) ShippingService::MIN_CHARGE_FEE), 2)) : 0.0,
            'is_heavy' => $extraKg > 0,
            'is_overweight' => $weight !== null && $maxKg > 0 && $weight > $maxKg,
        ];
    }

    /**
     * ข้อความเตือนร้านเรื่องน้ำหนัก (null = ไม่ต้องเตือน)
     *
     * @param  array<string, mixed>  $rule  ผลจาก weightRule()
     */
    public static function weightWarning(array $rule): ?string
    {
        if (empty($rule['is_heavy']) && empty($rule['is_overweight'])) {
            return null;
        }

        $kg = rtrim(rtrim(number_format((float) $rule['weight_kg'], 2), '0'), '.');
        $need = number_format((float) $rule['required_bonus'], 0);

        if (! empty($rule['is_overweight'])) {
            $max = rtrim(rtrim(number_format((float) $rule['max_kg'], 2), '0'), '.');
            $fee = (float) $rule['required_bonus'] > 0 ? " · ต้องเพิ่มค่าของหนักให้ไรเดอร์อย่างน้อย ฿{$need}" : '';

            return "⚠️ ของหนัก {$kg} กก. เกินที่ไรเดอร์มอเตอร์ไซค์รับได้ ({$max} กก.) — ควรแยกส่งหลายรอบ ไรเดอร์อาจไม่รับงาน{$fee}";
        }

        if ((float) $rule['required_bonus'] <= 0) {
            return null; // แอดมินตั้งค่าของหนักเป็น 0 = ไม่เก็บเพิ่ม ไม่ต้องเตือน
        }

        $free = rtrim(rtrim(number_format((float) $rule['free_kg'], 2), '0'), '.');
        $per = number_format((float) $rule['per_kg'], 0);

        return "ของหนัก {$kg} กก. (เกิน {$free} กก.) — ต้องเพิ่มค่าของหนักให้ไรเดอร์อย่างน้อย ฿{$need} (กิโลละ ฿{$per})";
    }

    /**
     * เพดานโบนัสไรเดอร์ต่อออเดอร์ (บาท) — รวมโบนัสร้านที่ล็อกตอนสั่ง + ที่ร้านเพิ่มเอง · ไม่ต่ำกว่าเพดานโบนัสร้าน
     */
    public function maxOrderBonus(): float
    {
        return round(max(self::MAX_SHOP_BONUS, $this->floatSetting('rider.max_order_bonus')), 2);
    }

    /**
     * ร้านเลือก "ส่งฟรี" (ร้านออกค่าส่งทั้งหมด) หรือไม่
     */
    public static function storeFreeDelivery(?Model $store): bool
    {
        return $store !== null && filter_var($store->getAttribute('rider_free_delivery'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * โบนัสร้านอยู่ในช่วง 0..MAX_SHOP_BONUS ทศนิยม 2 ตำแหน่ง (ค่าเสีย/ติดลบ = 0)
     */
    public static function clampBonus(mixed $value): float
    {
        if (! is_numeric($value)) {
            return 0.0;
        }

        return round(min(self::MAX_SHOP_BONUS, max(0.0, (float) $value)), 2);
    }

    /**
     * ชั่วโมงตามเวลาไทย (0–23)
     */
    private function localHour(CarbonInterface $at): int
    {
        return (int) $at->copy()->setTimezone(self::TIMEZONE)->format('G');
    }

    /**
     * แบ่งค่าส่งให้ไรเดอร์/แพลตฟอร์ม (ใช้เมื่อค่าส่งถูกกำหนดมาแล้ว เช่นยอดที่ลูกค้าจ่ายจริง)
     *
     * @return array{rider_earnings: float, platform_fee: float}
     */
    public function split(float $totalFee): array
    {
        $totalFee = round(max(0.0, $totalFee), 2);
        $share = min(100.0, max(0.0, $this->floatSetting('rider.rider_share_percent')));

        $riderEarnings = round($totalFee * $share / 100, 2);
        $platformFee = round($totalFee - $riderEarnings, 2);

        return [
            'rider_earnings' => $riderEarnings,
            'platform_fee' => $platformFee,
        ];
    }

    /**
     * เวลาเดินทางโดยประมาณ (นาที) = ระยะ ÷ ความเร็วเฉลี่ย + เวลารับของ 5 นาที
     */
    public function estimateDurationMinutes(float $distanceKm): int
    {
        $speed = max(5.0, $this->floatSetting('rider.avg_speed_kmh'));

        return (int) ceil($distanceKm / $speed * 60) + self::PICKUP_BUFFER_MINUTES;
    }

    /**
     * ⏱️ ช่วงเวลาที่ลูกค้าจะได้ของนับจากกดสั่ง (นาที) — หน้าชำระเงินแสดงเป็นช่วง ห้ามแปลงเป็นเวลานาฬิกา
     *
     * เดิมแอปบอก "ส่งถึงราว 12:15" จากเวลาวิ่งส่งอย่างเดียว ไม่รวมร้านทำอาหาร/หาไรเดอร์ → ดูเหมือนส่งช้าทุกออเดอร์
     *
     * - เร็วสุด = ร้านเตรียมของไปพร้อมกับที่ไรเดอร์วิ่งมา (นับอันที่นานกว่า) + เวลาวิ่งส่ง
     * - ช้าสุด  = เตรียมของ + ไรเดอร์ไปร้าน + เวลาวิ่งส่ง + รับของ 5 นาที
     * - ปัดเป็นช่วงละ 5 นาที (เร็วสุดปัดลง ช้าสุดปัดขึ้น) เพราะเป็นค่าประมาณ
     *
     * เวลาเผื่อแก้ได้ที่ config/rider.php → eta (ร้านตลาดไทยพร้อม/อาหารใช้เวลาเตรียมคนละค่ากับร้านค้าทั่วไป)
     *
     * @param  int  $durationMinutes  เวลาวิ่งส่ง + รับของ (estimated_duration_minutes)
     * @return array{prep_minutes: int, rider_to_shop_minutes: int, eta_min_minutes: int, eta_max_minutes: int}
     */
    public function etaRange(int $durationMinutes, ?Model $store = null): array
    {
        $prep = $store instanceof FreshMarketSeller
            ? $this->etaAllowance('prep_minutes_food', 15)
            : $this->etaAllowance('prep_minutes_parcel', 10);
        $toShop = $this->etaAllowance('rider_to_shop_minutes', 10);
        $drive = max(1, $durationMinutes - self::PICKUP_BUFFER_MINUTES);

        $min = max($prep, $toShop) + $drive;
        $max = $prep + $toShop + $drive + self::PICKUP_BUFFER_MINUTES;

        return [
            'prep_minutes' => $prep,
            'rider_to_shop_minutes' => $toShop,
            'eta_min_minutes' => max(5, intdiv($min, 5) * 5),
            'eta_max_minutes' => (int) ceil($max / 5) * 5,
        ];
    }

    /**
     * เวลาเผื่อ 1 ค่าจาก config/rider.php → eta (โหมด overrides ของเทสต์ไม่มี config → ใช้ค่าเริ่มต้น)
     */
    private function etaAllowance(string $key, int $default): int
    {
        $value = $this->overrides === null ? config('rider.eta.'.$key, $default) : ($this->overrides['rider.eta.'.$key] ?? $default);

        return max(0, min(240, is_numeric($value) ? (int) $value : $default));
    }

    /**
     * โหลดค่าทั้งหมดครั้งเดียว (1 query) แล้วแปลงชนิดตามคอลัมน์ type
     *
     * @return array<string, mixed>
     */
    private function values(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        if ($this->overrides !== null) {
            return $this->values = array_merge(self::DEFAULTS, $this->overrides);
        }

        $values = self::DEFAULTS;

        try {
            $rows = Setting::query()
                ->whereIn('key', array_keys(self::DEFAULTS))
                ->get(['key', 'value', 'type']);

            foreach ($rows as $row) {
                $values[$row->key] = $this->cast($row->value, (string) $row->type, self::DEFAULTS[$row->key] ?? null);
            }
        } catch (\Throwable $e) {
            // ตาราง settings อ่านไม่ได้ → ใช้ค่า default (ไม่ให้หน้าชำระเงินล่ม)
            Log::warning('DeliveryFeeCalculator: cannot read settings, using defaults', ['error' => $e->getMessage()]);
        }

        return $this->values = $values;
    }

    /**
     * แปลงค่าจากตาราง settings ให้เป็นชนิดเดียวกับค่า default
     */
    private function cast(mixed $value, string $type, mixed $default): mixed
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return match (true) {
            $type === 'boolean' || is_bool($default) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            $type === 'integer' || is_int($default) => (int) $value,
            $type === 'float' || is_float($default) => (float) $value,
            default => (string) $value,
        };
    }
}
