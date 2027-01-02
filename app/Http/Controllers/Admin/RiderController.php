<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\RiderJobException;
use App\Http\Controllers\Controller;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderLocation;
use App\Models\RiderVehicleRequest;
use App\Models\RiderVehicleViolation;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Services\DeliveryFeeCalculator;
use App\Services\Rider\FuelPriceService;
use App\Services\Rider\RiderDepositService;
use App\Services\Rider\TripCostService;
use App\Services\Rider\VehicleRequestService;
use App\Services\Rider\VehicleSpec;
use App\Services\Rider\VehicleViolationService;
use App\Services\RiderAccountService;
use App\Services\RiderJobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * หลังบ้านไรเดอร์ (admin.riders.*) — route อยู่ใต้ middleware auth + role:admin,super_admin
 *
 * - รายชื่อ / รอตรวจ / รายละเอียด (พร้อมลิงก์เอกสารผ่าน route แอดมินเท่านั้น — ไฟล์อยู่ private disk)
 * - อนุมัติ (ต้องมีเอกสารครบ) / ปฏิเสธ (บันทึก rejected_at/by) / ระงับ (บังคับออฟไลน์ + จัดการงานค้าง)
 * - แผนที่สด + GPS monitor (คอลัมน์ last_latitude/last_longitude/last_location_update)
 * - JSON สำหรับจอติดตามการกระจายงาน (งานรอไรเดอร์ + ไรเดอร์ออนไลน์)
 * - ตั้งค่าระบบไรเดอร์ (Setting rider.* — ตรวจช่วงค่าก่อนบันทึก)
 */
class RiderController extends Controller
{
    /**
     * ค่าตั้งค่าระบบไรเดอร์ที่แอดมินแก้ได้: ชื่อฟิลด์ฟอร์ม => [key, ชนิด, ต่ำสุด, สูงสุด, ชื่อไทย, หน่วย]
     *
     * ชื่อฟิลด์ในฟอร์ม = settings[<ชื่อฟิลด์>] (ไม่มีจุด — จุดในชื่อ input ใช้กับ Laravel ไม่ได้)
     *
     * @var array<string, array{key: string, type: string, min?: float, max?: float, options?: array<int, string>, label: string, unit?: string}>
     */
    public const SETTINGS_SPEC = [
        'dispatch_mode' => ['key' => 'rider.dispatch_mode', 'type' => 'string', 'options' => ['broadcast', 'cascade'], 'label' => 'โหมดกระจายงาน'],
        'require_deposit' => ['key' => 'rider.require_deposit', 'type' => 'boolean', 'label' => 'บังคับวางเงินประกันก่อนรับงาน'],
        // 🛡️ ผ่อนเงินประกันจากค่าวิ่ง (2026-12-17) — ไรเดอร์เลือกยอดหักต่อบิลเอง แอดมินกำหนดยอดรวม + กรอบต่อบิล
        'deposit_installment_enabled' => ['key' => 'rider.deposit_installment_enabled', 'type' => 'boolean', 'label' => 'ผ่อนเงินประกันโดยหักจากค่าวิ่ง'],
        'deposit_target_amount' => ['key' => 'rider.deposit_target_amount', 'type' => 'float', 'min' => 0, 'max' => 10000, 'label' => 'ยอดเงินประกันทั้งหมด', 'unit' => 'บาท'],
        'deposit_min_per_bill' => ['key' => 'rider.deposit_min_per_bill', 'type' => 'float', 'min' => 0, 'max' => 10000, 'label' => 'ไรเดอร์เลือกหักต่อบิลได้ไม่ต่ำกว่า', 'unit' => 'บาท'],
        'deposit_max_per_bill' => ['key' => 'rider.deposit_max_per_bill', 'type' => 'float', 'min' => 0, 'max' => 10000, 'label' => 'ไรเดอร์เลือกหักต่อบิลได้ไม่เกิน', 'unit' => 'บาท'],
        'deposit_order_multiplier' => ['key' => 'rider.deposit_order_multiplier', 'type' => 'float', 'min' => 0, 'max' => 100, 'label' => 'รับงานบิลรวมได้ไม่เกินเงินประกัน', 'unit' => 'เท่า'],
        'deposit_free_order_limit' => ['key' => 'rider.deposit_free_order_limit', 'type' => 'float', 'min' => 0, 'max' => 100000, 'label' => 'บิลต่ำกว่ายอดนี้ รับได้แม้เงินประกันยังไม่ครบ', 'unit' => 'บาท'],
        'base_fee' => ['key' => 'rider.base_fee', 'type' => 'float', 'min' => 0, 'max' => 1000, 'label' => 'ค่าส่งเริ่มต้น', 'unit' => 'บาท'],
        'per_km_fee' => ['key' => 'rider.per_km_fee', 'type' => 'float', 'min' => 0, 'max' => 200, 'label' => 'ค่าส่งต่อกิโลเมตร', 'unit' => 'บาท/กม.'],
        'free_km' => ['key' => 'rider.free_km', 'type' => 'float', 'min' => 0, 'max' => 50, 'label' => 'ระยะที่รวมในค่าส่งเริ่มต้น', 'unit' => 'กม.'],
        'min_fee' => ['key' => 'rider.min_fee', 'type' => 'float', 'min' => 0, 'max' => 1000, 'label' => 'ค่าส่งขั้นต่ำ', 'unit' => 'บาท'],
        'max_distance_km' => ['key' => 'rider.max_distance_km', 'type' => 'float', 'min' => 1, 'max' => 100, 'label' => 'ระยะส่งสูงสุด', 'unit' => 'กม.'],
        'road_factor' => ['key' => 'rider.road_factor', 'type' => 'float', 'min' => 1, 'max' => 3, 'label' => 'ตัวคูณระยะถนนจริง', 'unit' => 'เท่า'],
        'rider_share_percent' => ['key' => 'rider.rider_share_percent', 'type' => 'float', 'min' => 0, 'max' => 100, 'label' => 'ส่วนแบ่งไรเดอร์จากค่าส่ง', 'unit' => '%'],
        'offer_radius_km' => ['key' => 'rider.offer_radius_km', 'type' => 'float', 'min' => 0.5, 'max' => 50, 'label' => 'รัศมีกระจายงานรอบแรก', 'unit' => 'กม.'],
        'max_offer_radius_km' => ['key' => 'rider.max_offer_radius_km', 'type' => 'float', 'min' => 0.5, 'max' => 100, 'label' => 'รัศมีกระจายงานสูงสุด', 'unit' => 'กม.'],
        'max_dispatch_rounds' => ['key' => 'rider.max_dispatch_rounds', 'type' => 'integer', 'min' => 1, 'max' => 20, 'label' => 'จำนวนรอบกระจายงานสูงสุด', 'unit' => 'รอบ'],
        'rebroadcast_interval_minutes' => ['key' => 'rider.rebroadcast_interval_minutes', 'type' => 'integer', 'min' => 1, 'max' => 60, 'label' => 'กระจายงานซ้ำทุก', 'unit' => 'นาที'],
        'offer_timeout_seconds' => ['key' => 'rider.offer_timeout_seconds', 'type' => 'integer', 'min' => 30, 'max' => 600, 'label' => 'เวลาให้ไรเดอร์ตัดสินใจ (โหมดทีละคน)', 'unit' => 'วินาที'],
        // 🚫 (2026-12-17) ถอด max_cod_amount / allow_cod ออกจากฟอร์ม — ยกเลิกเก็บเงินปลายทางทุกช่องทาง
        'pending_timeout_minutes' => ['key' => 'rider.pending_timeout_minutes', 'type' => 'integer', 'min' => 1, 'max' => 240, 'label' => 'ส่งต่อแอดมินเมื่อไม่มีคนรับเกิน', 'unit' => 'นาที'],
        'location_fresh_minutes' => ['key' => 'rider.location_fresh_minutes', 'type' => 'integer', 'min' => 1, 'max' => 120, 'label' => 'พิกัดไรเดอร์ถือว่าสดภายใน', 'unit' => 'นาที'],
        'location_retention_days' => ['key' => 'rider.location_retention_days', 'type' => 'integer', 'min' => 1, 'max' => 365, 'label' => 'เก็บประวัติตำแหน่ง', 'unit' => 'วัน'],
        'tracking_expiry_hours' => ['key' => 'rider.tracking_expiry_hours', 'type' => 'integer', 'min' => 1, 'max' => 72, 'label' => 'อายุลิงก์ติดตามระหว่างงาน', 'unit' => 'ชั่วโมง'],
        'tracking_grace_minutes' => ['key' => 'rider.tracking_grace_minutes', 'type' => 'integer', 'min' => 1, 'max' => 180, 'label' => 'ลิงก์ติดตามหลังงานจบ', 'unit' => 'นาที'],
        'avg_speed_kmh' => ['key' => 'rider.avg_speed_kmh', 'type' => 'float', 'min' => 5, 'max' => 120, 'label' => 'ความเร็วเฉลี่ยสำหรับประมาณเวลา', 'unit' => 'กม./ชม.'],
        'max_release_count' => ['key' => 'rider.max_release_count', 'type' => 'integer', 'min' => 1, 'max' => 20, 'label' => 'คืนงานได้กี่ครั้งก่อนส่งแอดมิน', 'unit' => 'ครั้ง'],
        // ===== ไรเดอร์รอบ 2 (2026-10-04) =====
        'night_surcharge' => ['key' => 'rider.night_surcharge', 'type' => 'float', 'min' => 0, 'max' => 500, 'label' => 'ค่าส่งเพิ่มช่วงกลางคืน', 'unit' => 'บาท'],
        'night_start_hour' => ['key' => 'rider.night_start_hour', 'type' => 'integer', 'min' => 0, 'max' => 23, 'label' => 'กลางคืนเริ่ม', 'unit' => 'นาฬิกา'],
        'night_end_hour' => ['key' => 'rider.night_end_hour', 'type' => 'integer', 'min' => 0, 'max' => 23, 'label' => 'กลางคืนสิ้นสุด', 'unit' => 'นาฬิกา'],
        'peak_surcharge' => ['key' => 'rider.peak_surcharge', 'type' => 'float', 'min' => 0, 'max' => 500, 'label' => 'ค่าส่งเพิ่มชั่วโมงเร่งด่วน (11–13, 17–19 น.)', 'unit' => 'บาท'],
        'handover_enabled' => ['key' => 'rider.handover_enabled', 'type' => 'boolean', 'label' => 'งานใหม่ต้องส่งมอบด้วยการสแกน QR'],
        'handover_geofence_m' => ['key' => 'rider.handover_geofence_m', 'type' => 'integer', 'min' => 20, 'max' => 2000, 'label' => 'ไรเดอร์ต้องอยู่ห่างจุดส่งไม่เกิน', 'unit' => 'เมตร'],
        'handover_qr_ttl_seconds' => ['key' => 'rider.handover_qr_ttl_seconds', 'type' => 'integer', 'min' => 15, 'max' => 600, 'label' => 'QR ส่งมอบเปลี่ยนใหม่ทุก', 'unit' => 'วินาที'],
        'handover_wait_seconds' => ['key' => 'rider.handover_wait_seconds', 'type' => 'integer', 'min' => 30, 'max' => 1800, 'label' => 'รอผู้ซื้อก่อนถ่ายรูปรอบสอง', 'unit' => 'วินาที'],
        'handover_auto_release_hours' => ['key' => 'rider.handover_auto_release_hours', 'type' => 'integer', 'min' => 1, 'max' => 168, 'label' => 'ปลดเงินอัตโนมัติหลังวางของ (ถ้าไม่ร้องเรียน)', 'unit' => 'ชั่วโมง'],
        'handover_buyer_confirmed_release_minutes' => ['key' => 'rider.handover_buyer_confirmed_release_minutes', 'type' => 'integer', 'min' => 5, 'max' => 1440, 'label' => 'ผู้ซื้อยืนยันรับของแล้วแต่ไรเดอร์ยืนยันไม่ได้ ปลดเงินอัตโนมัติหลัง', 'unit' => 'นาที'],
        // สแกนรับของที่ร้าน (2026-12-17)
        'pickup_scan_required' => ['key' => 'rider.pickup_scan_required', 'type' => 'boolean', 'label' => 'ไรเดอร์ต้องสแกน QR ที่ร้านเพื่อรับของ'],
        'lock_min_hearts' => ['key' => 'rider.lock_min_hearts', 'type' => 'integer', 'min' => 1, 'max' => 1000, 'label' => 'หัวใจขั้นต่ำที่ผู้ซื้อให้ไรเดอร์ก่อนล็อกเรียกได้', 'unit' => 'ดวง'],
        'lock_offer_seconds' => ['key' => 'rider.lock_offer_seconds', 'type' => 'integer', 'min' => 10, 'max' => 600, 'label' => 'ไรเดอร์ที่ถูกล็อกได้สิทธิ์รับก่อน', 'unit' => 'วินาที'],
        'nearby_radius_km' => ['key' => 'rider.nearby_radius_km', 'type' => 'float', 'min' => 0.5, 'max' => 20, 'label' => 'รัศมีแสดงไรเดอร์ใกล้ผู้ซื้อ', 'unit' => 'กม.'],
        'nearby_fuzz_m' => ['key' => 'rider.nearby_fuzz_m', 'type' => 'integer', 'min' => 0, 'max' => 2000, 'label' => 'เบลอตำแหน่งไรเดอร์บนแผนที่', 'unit' => 'เมตร'],
        // ===== กติกาตัดเวลา (2026-10-13) =====
        'no_rider_buyer_cancel_minutes' => ['key' => 'rider.no_rider_buyer_cancel_minutes', 'type' => 'integer', 'min' => 5, 'max' => 720, 'label' => 'หาไรเดอร์ไม่ได้ ผู้ซื้อยกเลิกรับเงินคืนเต็มได้หลัง', 'unit' => 'นาที'],
        'no_rider_auto_cancel_minutes' => ['key' => 'rider.no_rider_auto_cancel_minutes', 'type' => 'integer', 'min' => 10, 'max' => 1440, 'label' => 'หาไรเดอร์ไม่ได้ ระบบยกเลิกและคืนเงินอัตโนมัติหลัง', 'unit' => 'นาที'],
        'gps_lost_release_minutes' => ['key' => 'rider.gps_lost_release_minutes', 'type' => 'integer', 'min' => 3, 'max' => 120, 'label' => 'GPS ไรเดอร์หายเกินเวลานี้ (ก่อนรับของ = คืนงาน / หลังรับของ = แจ้งเตือน)', 'unit' => 'นาที'],
        // ===== ขนาดของ + โบนัสร้าน (2026-12-16) =====
        'max_order_bonus' => ['key' => 'rider.max_order_bonus', 'type' => 'float', 'min' => 100, 'max' => 2000, 'label' => 'โบนัสไรเดอร์สูงสุดต่อออเดอร์ (ร้านตั้งเอง)', 'unit' => 'บาท'],
        'size_bonus_hint_medium' => ['key' => 'rider.size_bonus_hint_medium', 'type' => 'float', 'min' => 0, 'max' => 500, 'label' => 'โบนัสที่แนะนำ — ของขนาดกลาง', 'unit' => 'บาท'],
        'size_bonus_hint_large' => ['key' => 'rider.size_bonus_hint_large', 'type' => 'float', 'min' => 0, 'max' => 1000, 'label' => 'โบนัสที่แนะนำ — ของชิ้นใหญ่/หนัก', 'unit' => 'บาท'],
        'boost_nudge_minutes' => ['key' => 'rider.boost_nudge_minutes', 'type' => 'integer', 'min' => 0, 'max' => 120, 'label' => 'ยังไม่มีคนรับเกินเวลานี้ แจ้งร้านให้เพิ่มโบนัส (0 = ไม่แจ้ง)', 'unit' => 'นาที'],
        // ===== น้ำหนักของ (2026-12-20) =====
        'weight_free_kg' => ['key' => 'rider.weight_free_kg', 'type' => 'float', 'min' => 0, 'max' => 50, 'label' => 'น้ำหนักที่ไม่คิดค่าของหนัก', 'unit' => 'กก.'],
        'weight_fee_per_kg' => ['key' => 'rider.weight_fee_per_kg', 'type' => 'float', 'min' => 0, 'max' => 500, 'label' => 'ค่าของหนักต่อกิโลที่เกิน', 'unit' => 'บาท/กก.'],
        'weight_max_kg' => ['key' => 'rider.weight_max_kg', 'type' => 'float', 'min' => 1, 'max' => 500, 'label' => 'น้ำหนักสูงสุดที่มอเตอร์ไซค์รับได้', 'unit' => 'กก.'],
        // ===== ต้นทุนเที่ยววิ่งจาก GPS (2026-12-28) — แสดงผลอย่างเดียว =====
        'trip_cost_enabled' => ['key' => 'rider.trip_cost_enabled', 'type' => 'boolean', 'label' => 'คำนวณต้นทุนเที่ยววิ่งจาก GPS (แสดงผล ยังไม่จ่ายจริง)'],
        'trip_traffic_free_minutes' => ['key' => 'rider.trip_traffic_free_minutes', 'type' => 'float', 'min' => 0, 'max' => 60, 'label' => 'รถติดช่วงแรกที่ไม่คิดเพิ่ม', 'unit' => 'นาที'],
        'trip_traffic_rate' => ['key' => 'rider.trip_traffic_rate', 'type' => 'float', 'min' => 0, 'max' => 20, 'label' => 'ค่ารถติดหลังจากนั้น', 'unit' => 'บาท/นาที'],
        'trip_route_tolerance_m' => ['key' => 'rider.trip_route_tolerance_m', 'type' => 'integer', 'min' => 30, 'max' => 500, 'label' => 'ห่างจากเส้นทางได้ไม่เกิน', 'unit' => 'เมตร'],
        'trip_off_route_max_m' => ['key' => 'rider.trip_off_route_max_m', 'type' => 'integer', 'min' => 50, 'max' => 5000, 'label' => 'วิ่งนอกเส้นทางรวมเกินนี้ ไม่คิดส่วนเพิ่มทั้งเที่ยว', 'unit' => 'เมตร'],
        'fuel_price_auto' => ['key' => FuelPriceService::AUTO_KEY, 'type' => 'boolean', 'label' => 'ดึงราคาน้ำมันอัตโนมัติทุกวัน'],
        'fuel_price_gasohol_95' => ['key' => 'rider.fuel_price_gasohol_95', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'แก๊สโซฮอล์ 95', 'unit' => 'บาท/ลิตร'],
        'fuel_price_gasohol_91' => ['key' => 'rider.fuel_price_gasohol_91', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'แก๊สโซฮอล์ 91', 'unit' => 'บาท/ลิตร'],
        'fuel_price_gasoline_95' => ['key' => 'rider.fuel_price_gasoline_95', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'เบนซิน 95', 'unit' => 'บาท/ลิตร'],
        'fuel_price_e20' => ['key' => 'rider.fuel_price_e20', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'แก๊สโซฮอล์ E20', 'unit' => 'บาท/ลิตร'],
        'fuel_price_e85' => ['key' => 'rider.fuel_price_e85', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'แก๊สโซฮอล์ E85', 'unit' => 'บาท/ลิตร'],
        'fuel_price_diesel' => ['key' => 'rider.fuel_price_diesel', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'ดีเซล', 'unit' => 'บาท/ลิตร'],
        'fuel_price_diesel_b20' => ['key' => 'rider.fuel_price_diesel_b20', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'ดีเซล B20', 'unit' => 'บาท/ลิตร'],
        'fuel_price_lpg' => ['key' => 'rider.fuel_price_lpg', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'แก๊ส LPG', 'unit' => 'บาท/ลิตร'],
        'fuel_price_ngv' => ['key' => 'rider.fuel_price_ngv', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'แก๊ส NGV', 'unit' => 'บาท/กก.'],
        'fuel_price_electricity' => ['key' => 'rider.fuel_price_electricity', 'type' => 'float', 'min' => 1, 'max' => 50, 'label' => 'ไฟฟ้า', 'unit' => 'บาท/หน่วย'],
        // ===== ฝากซื้อจากสาขาแบรนด์ (2026-12-22) =====
        'errand_enabled' => ['key' => 'rider.errand_enabled', 'type' => 'boolean', 'label' => 'เปิดให้ฝากไรเดอร์ซื้อจากสาขาแบรนด์'],
        'errand_min_fee' => ['key' => 'rider.errand_min_fee', 'type' => 'float', 'min' => 0, 'max' => 1000, 'label' => 'ค่าส่งขั้นต่ำของงานฝากซื้อ', 'unit' => 'บาท'],
        'errand_detour_free_km' => ['key' => 'rider.errand_detour_free_km', 'type' => 'float', 'min' => 0, 'max' => 50, 'label' => 'อ้อมไปร้านฟรี', 'unit' => 'กม.'],
        'errand_detour_per_km' => ['key' => 'rider.errand_detour_per_km', 'type' => 'float', 'min' => 0, 'max' => 200, 'label' => 'ค่าอ้อมส่วนที่เกิน', 'unit' => 'บาท/กม.'],
        'errand_max_budget' => ['key' => 'rider.errand_max_budget', 'type' => 'float', 'min' => 1, 'max' => 50000, 'label' => 'งบค่าสินค้าสูงสุดต่อครั้ง', 'unit' => 'บาท'],
        'errand_max_km' => ['key' => 'rider.errand_max_km', 'type' => 'float', 'min' => 1, 'max' => 200, 'label' => 'ฝากซื้อได้ไกลสุด', 'unit' => 'กม.'],
        'errand_far_min_tip' => ['key' => 'rider.errand_far_min_tip', 'type' => 'float', 'min' => 0, 'max' => 1000, 'label' => 'ทิปขั้นต่ำเมื่อเกินระยะปกติ', 'unit' => 'บาท'],
        'errand_approve_minutes' => ['key' => 'rider.errand_approve_minutes', 'type' => 'integer', 'min' => 1, 'max' => 120, 'label' => 'รอลูกค้ายืนยันราคาไม่เกิน', 'unit' => 'นาที'],
        'errand_cancel_percent' => ['key' => 'rider.errand_cancel_percent', 'type' => 'float', 'min' => 0, 'max' => 100, 'label' => 'ค่าเสียเวลาไรเดอร์เมื่อยกเลิก', 'unit' => '%'],
    ];

    public function __construct(
        private readonly RiderAccountService $accounts,
        private readonly RiderJobService $jobs,
        private readonly VehicleRequestService $vehicleRequests,
    ) {}

    // =====================================================
    // รายการ / รายละเอียด
    // =====================================================

    /**
     * รายการไรเดอร์ทั้งหมด (admin.riders.index)
     */
    public function index(Request $request)
    {
        $query = Rider::with(['user']);

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('id_card_number', 'like', "%{$search}%")
                    ->orWhere('vehicle_plate', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('availability')) {
            $query->where('availability', $request->availability);
        }

        if ($request->filled('vehicle_type')) {
            $query->where('vehicle_type', $request->vehicle_type);
        }

        if ($request->boolean('needs_review')) {
            $this->whereNeedsReview($query);
        }

        $stats = [
            'total' => Rider::count(),
            'pending' => Rider::where('status', 'pending')->count(),
            'approved' => Rider::where('status', 'approved')->count(),
            'rejected' => Rider::where('status', 'rejected')->count(),
            'suspended' => Rider::where('status', 'suspended')->count(),
            'online' => Rider::where('availability', 'online')->count(),
            'busy' => Rider::where('availability', 'busy')->count(),
            'needs_review' => $this->whereNeedsReview(Rider::query())->count(),
        ];

        $riders = $query->latest()->paginate(15)->withQueryString();

        $vehicleRequestRiderIds = RiderVehicleRequest::pending()->whereIn('rider_id', $riders->pluck('id'))->pluck('rider_id')->all();

        return view('admin.riders.index', [
            'vehicleRequestRiderIds' => $vehicleRequestRiderIds,
            'riders' => $riders,
            'stats' => $stats,
            'pageTitle' => 'จัดการไรเดอร์',
        ]);
    }

    /**
     * ไรเดอร์ที่รอตรวจ (admin.riders.pending)
     */
    public function pending(Request $request)
    {
        $query = Rider::with(['user'])->where('status', 'pending');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $riders = $query->oldest()->paginate(15)->withQueryString();

        // เอกสารของแต่ละคน (ลิงก์ผ่าน route แอดมินเท่านั้น) + ที่ยังขาด
        $documentsByRider = [];
        foreach ($riders as $rider) {
            $documentsByRider[$rider->id] = [
                'documents' => $this->accounts->documentList($rider, fn (Rider $r, string $t) => route('admin.riders.document', [$r, $t])),
                'missing' => $this->accounts->missingDocuments($rider),
                'complete' => $this->accounts->documentsComplete($rider),
            ];
        }

        return view('admin.riders.pending', [
            'riders' => $riders,
            'documentsByRider' => $documentsByRider,
            'pageTitle' => 'ไรเดอร์รอตรวจสอบ',
            'pendingCount' => Rider::where('status', 'pending')->count(),
            'waitingCount' => Rider::where('status', 'pending')->where('created_at', '<=', now()->subDays(2))->count(),
        ]);
    }

    /**
     * รายละเอียดไรเดอร์ (admin.riders.show)
     */
    public function show(Rider $rider)
    {
        $rider->load(['user']);

        $jobStats = [
            'total' => $rider->jobs()->count(),
            'completed' => $rider->jobs()->where('status', 'completed')->count(),
            'cancelled' => $rider->jobs()->where('status', 'cancelled')->count(),
            'failed' => $rider->jobs()->where('status', 'failed')->count(),
            // รวมโบนัสร้านให้ตรงกับยอดรายได้สะสมของไรเดอร์ (total_earnings)
            'earnings' => round(
                (float) $rider->jobs()->where('status', 'completed')->sum('rider_earnings')
                + (float) $rider->jobs()->where('status', 'completed')->sum('shop_bonus')
                + (float) $rider->jobs()->where('status', 'completed')->sum('carry_fee'),
                2
            ),
        ];

        $recentJobs = $rider->jobs()
            ->with(['customer'])
            ->latest('id')
            ->limit(10)
            ->get();

        $services = collect();
        $serviceIds = $rider->service_categories;
        if (is_array($serviceIds) && $serviceIds !== []) {
            $services = ServiceCategory::whereIn('id', $serviceIds)->get();
        }

        $missing = $this->accounts->missingDocuments($rider);
        $approvalBlockers = in_array($rider->status, ['pending', 'rejected', 'inactive'], true) ? $this->accounts->approvalBlockers($rider) : [];

        $vehicleRequest = $this->vehicleRequests->pendingFor($rider);

        return view('admin.riders.show', [
            'vehicleRequest' => $vehicleRequest,
            'vehicleViolations' => RiderVehicleViolation::with('recorder:id,name')->where('rider_id', $rider->id)->latest('id')->get(),
            'nextVehiclePenalty' => app(VehicleViolationService::class)->nextPenalty($rider),
            // บัตรประชาชนและรูปถ่ายคู่บัตรใช้ของ KYC
            'kycVerification' => $rider->user?->latestKycVerification,
            'vehicleRequestMissing' => $vehicleRequest ? $this->accounts->documentLabels($this->vehicleRequests->missingDocuments($vehicleRequest, $rider)) : '',
            'vehicleEngineText' => VehicleSpec::engineText(VehicleSpec::fromRider($rider)),
            'rider' => $rider,
            'jobStats' => $jobStats,
            'recentJobs' => $recentJobs,
            'services' => $services,
            'documents' => $this->accounts->documentList($rider, fn (Rider $r, string $t) => route('admin.riders.document', [$r, $t])),
            'missingDocuments' => $missing,
            'missingDocumentLabels' => $this->accounts->documentLabels($missing),
            'canApprove' => in_array($rider->status, ['pending', 'rejected', 'inactive'], true) && $missing === [] && $approvalBlockers === [],
            'approvalBlockers' => $approvalBlockers,
            'documentsChangedAt' => $this->accounts->documentsChangedAt($rider),
            'activeJob' => $rider->activeJob(),
            'walletBalance' => $rider->walletBalance(),
            'lastLocation' => $this->locationPayload($rider),
            'riderData' => $this->accounts->statusPayload($rider, fn (Rider $r, string $t) => route('admin.riders.document', [$r, $t])),
            // 🛡️ เงินประกัน: ประวัติที่แอดมินบันทึก + คืนได้ไหม + ยอด COD ที่ไรเดอร์ยังต้องนำส่ง
            'depositRecords' => app(RiderDepositService::class)->records($rider),
            'depositRefundBlock' => app(RiderDepositService::class)->refundBlockReason($rider),
            'depositCollected' => app(RiderDepositService::class)->collectedFor($rider),
            'codOwed' => RiderJob::codReserveForUser((int) $rider->user_id),
            'pageTitle' => 'รายละเอียดไรเดอร์: '.$rider->full_name,
        ]);
    }

    /**
     * เปิดไฟล์เอกสารไรเดอร์จาก private disk (admin.riders.document) — แอดมินเท่านั้น
     */
    public function document(Rider $rider, string $type): StreamedResponse
    {
        if (! array_key_exists($type, RiderAccountService::DOCUMENT_TYPES)) {
            abort(404);
        }

        Log::info('Admin: view rider document', ['admin_id' => Auth::id(), 'rider_id' => $rider->id, 'type' => $type]);

        return $this->accounts->documentResponse($rider, $type);
    }

    // =====================================================
    // อนุมัติ / ปฏิเสธ / ระงับ
    // =====================================================

    /**
     * อนุมัติไรเดอร์ (admin.riders.approve) — ต้องมีเอกสารที่บังคับครบ
     */
    public function approve(Request $request, Rider $rider): JsonResponse|RedirectResponse
    {
        if ($rider->status === 'approved') {
            // อนุมัติซ้ำ = ถือว่าตรวจเอกสารที่เปลี่ยนแล้ว — เฉพาะเมื่อเอกสารที่บังคับยังครบ
            // (เดิมล้างธง "เอกสารเปลี่ยน" ทุกกรณี ไรเดอร์ที่ลบ/เปลี่ยนเอกสารจนไม่ครบจึงหลุดจากคิวตรวจ
            //  ทั้งที่ปุ่ม "ตรวจเอกสารแล้ว" (markDocumentsReviewed) ไม่ยอมให้ผ่าน)
            if ($this->accounts->missingDocuments($rider) === []) {
                $rider->forceFill(['documents_changed_at' => null])->save();
            }

            return $this->respond($request, true, 'ไรเดอร์คนนี้อนุมัติอยู่แล้ว');
        }

        if ($rider->status === 'suspended') {
            return $this->respond($request, false, 'ไรเดอร์ถูกระงับอยู่ กรุณาใช้ปุ่ม "ยกเลิกการระงับ"', 409, 'RIDER_SUSPENDED');
        }

        $missing = $this->accounts->missingDocuments($rider);
        if ($missing !== []) {
            return $this->respond(
                $request,
                false,
                'อนุมัติไม่ได้ ยังขาดเอกสาร: '.$this->accounts->documentLabels($missing),
                422,
                'DOCUMENTS_INCOMPLETE',
                ['missing' => $missing]
            );
        }

        // 🛵 (2026-12-19 ข้อ 9) ต้องผ่าน eKYC + ยินยอม PDPA ก่อนอนุมัติ
        $blockers = $this->accounts->approvalBlockers($rider);
        if ($blockers !== []) {
            return $this->respond(
                $request,
                false,
                'อนุมัติไม่ได้: '.implode(' · ', $blockers),
                422,
                (string) array_key_first($blockers),
                ['blockers' => array_keys($blockers)]
            );
        }

        try {
            DB::transaction(function () use ($rider) {
                $rider->approve(Auth::user());
                $rider->forceFill(['documents_changed_at' => null])->save();
            });
        } catch (\Throwable $e) {
            return $this->failure($request, 'approve', $e, $rider);
        }

        Log::info('Admin: rider approved', ['rider_id' => $rider->id, 'admin_id' => Auth::id()]);

        return $this->respond($request, true, 'อนุมัติไรเดอร์เรียบร้อย');
    }

    /**
     * ปฏิเสธใบสมัคร (admin.riders.reject) — reason บังคับ, บันทึก rejected_at/rejected_by, ไรเดอร์ส่งใหม่ได้
     */
    public function reject(Request $request, Rider $rider): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'กรุณาระบุเหตุผลที่ไม่อนุมัติ',
            'reason.min' => 'กรุณาระบุเหตุผลให้ชัดเจน',
            'reason.max' => 'เหตุผลยาวเกินไป (ไม่เกิน 500 ตัวอักษร)',
        ]);

        if ($validator->fails()) {
            return $this->respond($request, false, $validator->errors()->first(), 422, 'VALIDATION_ERROR');
        }

        if (! in_array($rider->status, ['pending', 'inactive'], true)) {
            return $this->respond(
                $request,
                false,
                $rider->status === 'approved'
                    ? 'ไรเดอร์คนนี้อนุมัติแล้ว หากต้องการหยุดใช้งานให้ใช้ปุ่ม "ระงับ"'
                    : 'ปฏิเสธได้เฉพาะใบสมัครที่รอตรวจ',
                409,
                'INVALID_STATUS'
            );
        }

        try {
            $rider->reject(Auth::user(), trim((string) $request->input('reason')));
        } catch (\Throwable $e) {
            return $this->failure($request, 'reject', $e, $rider);
        }

        Log::info('Admin: rider rejected', ['rider_id' => $rider->id, 'admin_id' => Auth::id()]);

        return $this->respond($request, true, 'ปฏิเสธใบสมัครเรียบร้อย ไรเดอร์แก้ไขแล้วส่งใหม่ได้');
    }

    /**
     * ระงับไรเดอร์ (admin.riders.suspend) — บังคับออฟไลน์ + จัดการงานที่ค้างอย่างปลอดภัย
     *
     * งานยังไม่รับของ → คืนเข้าคิวให้ไรเดอร์คนอื่น · รับของแล้ว → แจ้งแอดมินมอบหมายใหม่ (ของอยู่กับไรเดอร์)
     */
    public function suspend(Request $request, Rider $rider): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'กรุณาระบุเหตุผลที่ระงับ',
            'reason.min' => 'กรุณาระบุเหตุผลให้ชัดเจน',
            'reason.max' => 'เหตุผลยาวเกินไป (ไม่เกิน 500 ตัวอักษร)',
        ]);

        if ($validator->fails()) {
            return $this->respond($request, false, $validator->errors()->first(), 422, 'VALIDATION_ERROR');
        }

        return $this->suspendRider($request, $rider, trim((string) $request->input('reason')));
    }

    /**
     * สลับ ระงับ ↔ ใช้งาน (admin.riders.toggle-active)
     */
    public function toggleActive(Request $request, Rider $rider): JsonResponse|RedirectResponse
    {
        if ($rider->status === 'suspended' || $rider->suspended_at !== null) {
            try {
                $rider->unsuspend(Auth::user());
            } catch (\Throwable $e) {
                return $this->failure($request, 'unsuspend', $e, $rider);
            }

            Log::info('Admin: rider unsuspended', ['rider_id' => $rider->id, 'admin_id' => Auth::id()]);

            return $this->respond($request, true, 'ยกเลิกการระงับแล้ว ไรเดอร์กดเปิดรับงานเองได้', 200, null, ['status' => 'approved']);
        }

        if ($rider->status !== 'approved') {
            return $this->respond($request, false, 'ระงับได้เฉพาะไรเดอร์ที่อนุมัติแล้ว', 409, 'INVALID_STATUS');
        }

        $reason = trim((string) $request->input('reason', '')) ?: 'ระงับโดยแอดมิน';

        return $this->suspendRider($request, $rider, $reason);
    }

    /**
     * 🛡️ บันทึกเงินประกันที่ไรเดอร์จ่ายเป็นก้อนนอกระบบ (admin.riders.deposit.record)
     * ไม่ขยับเงินในกระเป๋า — แค่บวกยอดเงินประกันสะสม
     */
    public function recordDeposit(Request $request, Rider $rider): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'method' => ['required', Rule::in(['cash', 'transfer'])],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'amount.required' => 'กรุณาใส่ยอดเงินที่รับ',
            'amount.min' => 'ยอดเงินต้องตั้งแต่ ฿1 ขึ้นไป',
            'method.required' => 'เลือกช่องทางที่รับเงิน',
            'method.in' => 'เลือกช่องทางที่รับเงิน (เงินสด หรือ โอน)',
        ]);

        if ($validator->fails()) {
            return $this->respond($request, false, $validator->errors()->first(), 422, 'VALIDATION_ERROR');
        }

        try {
            $record = app(RiderDepositService::class)->recordLumpSum(
                $rider,
                (float) $request->input('amount'),
                (string) $request->input('method'),
                $request->input('reference'),
                $request->input('note'),
                Auth::id(),
            );
        } catch (\Throwable $e) {
            return $this->failure($request, 'record_deposit', $e, $rider);
        }

        return $this->respond(
            $request,
            true,
            'บันทึกเงินประกัน ฿'.number_format((float) $record->amount, 2).' แล้ว · ยอดสะสม ฿'.number_format((float) $record->collected_after, 2),
            200,
            null,
            ['record_id' => $record->id, 'collected' => (float) $record->collected_after, 'status' => $rider->fresh()->deposit_status]
        );
    }

    /**
     * 🛡️ คืนเงินประกันตอนไรเดอร์เลิก (admin.riders.deposit.refund)
     * ยอดคืนแอดมินใส่เอง (ไม่เกินยอดที่วางไว้ · คืนไม่เต็มต้องใส่เหตุผล)
     */
    public function refundDeposit(Request $request, Rider $rider): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'method' => ['required', Rule::in(['wallet', 'cash', 'transfer'])],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'amount.required' => 'กรุณาใส่ยอดที่คืน',
            'amount.min' => 'ยอดคืนต้องมากกว่า 0',
            'method.required' => 'เลือกช่องทางคืนเงิน',
            'method.in' => 'เลือกช่องทางคืนเงิน (เข้ากระเป๋า / เงินสด / โอน)',
        ]);

        if ($validator->fails()) {
            return $this->respond($request, false, $validator->errors()->first(), 422, 'VALIDATION_ERROR');
        }

        try {
            $record = app(RiderDepositService::class)->refund(
                $rider,
                (float) $request->input('amount'),
                (string) $request->input('method'),
                $request->input('reference'),
                $request->input('note'),
                Auth::id(),
            );
        } catch (\Throwable $e) {
            return $this->failure($request, 'refund_deposit', $e, $rider);
        }

        $message = 'คืนเงินประกัน ฿'.number_format((float) $record->amount, 2).' แล้ว ('.$record->method_text.')';
        if ((float) $record->withheld > 0) {
            $message .= ' · ไม่คืน ฿'.number_format((float) $record->withheld, 2);
        }

        return $this->respond($request, true, $message, 200, null, [
            'record_id' => $record->id,
            'withheld' => (float) $record->withheld,
            'status' => 'refunded',
        ]);
    }

    /**
     * แอดมินตรวจเอกสารที่ไรเดอร์เปลี่ยนหลังอนุมัติแล้ว (admin.riders.documents-reviewed)
     */
    public function markDocumentsReviewed(Request $request, Rider $rider): JsonResponse|RedirectResponse
    {
        $missing = $this->accounts->missingDocuments($rider);
        if ($missing !== []) {
            return $this->respond(
                $request,
                false,
                'ยังขาดเอกสาร: '.$this->accounts->documentLabels($missing),
                422,
                'DOCUMENTS_INCOMPLETE',
                ['missing' => $missing]
            );
        }

        $rider->forceFill(['documents_changed_at' => null])->save();

        Log::info('Admin: rider documents reviewed', ['rider_id' => $rider->id, 'admin_id' => Auth::id()]);

        return $this->respond($request, true, 'บันทึกว่าตรวจเอกสารแล้ว');
    }

    // =====================================================
    // ใช้รถไม่ตรงกับที่ลงทะเบียน (2027-01-01)
    // =====================================================

    /**
     * บันทึกว่าตรวจพบ (admin.riders.vehicle-violations.store) — ครั้งแรกปิดรับงาน 3 วัน · ทำอีก = แบนบัญชีไรเดอร์
     */
    public function recordVehicleViolation(Request $request, Rider $rider): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'expected_penalty' => ['required', Rule::in([RiderVehicleViolation::PENALTY_BLOCK, RiderVehicleViolation::PENALTY_BAN])],
        ], [
            'reason.required' => 'กรุณาระบุสิ่งที่ตรวจพบ',
            'reason.min' => 'กรุณาระบุสิ่งที่ตรวจพบให้ชัดเจน',
            'reason.max' => 'ข้อความยาวเกินไป (ไม่เกิน 500 ตัวอักษร)',
            'expected_penalty.*' => 'กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง',
        ]);

        if ($validator->fails()) {
            return $this->respond($request, false, $validator->errors()->first(), 422, 'VALIDATION_ERROR');
        }

        $service = app(VehicleViolationService::class);
        // หน้าที่เปิดค้างไว้บอกว่า "ปิด 3 วัน" ต้องไม่กลายเป็นแบน
        if ($service->nextPenalty($rider) !== $request->input('expected_penalty')) {
            return $this->respond($request, false, 'มีการบันทึกรายการอื่นไปแล้ว กรุณาโหลดหน้าใหม่ก่อน', 409, 'STALE_PAGE');
        }

        try {
            $violation = $service->record($rider, Auth::user(), trim((string) $request->input('reason')));
            $job = $violation->penalty === RiderVehicleViolation::PENALTY_BAN ? $this->jobs->handleRiderSuspended($rider->fresh()) : null;
        } catch (RiderJobException $e) {
            return $this->respond($request, false, $e->getMessage(), 409, 'INVALID_STATUS');
        } catch (\Throwable $e) {
            return $this->failure($request, 'vehicle_violation', $e, $rider);
        }

        $message = $violation->blocked_until
            ? 'ปิดรับงานถึง '.$violation->blocked_until->thaidate('j M Y H:i').' น. แล้ว'
            : 'แบนบัญชีไรเดอร์แล้ว';
        if ($job) {
            $message .= $job->status === 'pending'
                ? ' — งาน #'.$job->job_number.' ถูกคืนเข้าคิวแล้ว'
                : ' — ⚠️ ไรเดอร์ถือของงาน #'.$job->job_number.' อยู่ กรุณามอบหมายไรเดอร์ใหม่หรือปิดงาน';
        }

        return $this->respond($request, true, $message, 200, null, ['penalty' => $violation->penalty]);
    }

    /**
     * ยกเลิกรายการที่บันทึกผิด (admin.riders.vehicle-violations.cancel)
     */
    public function cancelVehicleViolation(Request $request, RiderVehicleViolation $violation): JsonResponse|RedirectResponse
    {
        try {
            app(VehicleViolationService::class)->cancel($violation, Auth::user());
        } catch (RiderJobException $e) {
            return $this->respond($request, false, $e->getMessage(), 409, 'INVALID_STATUS');
        } catch (\Throwable $e) {
            return $this->failure($request, 'vehicle_violation_cancel', $e);
        }

        return $this->respond($request, true, 'ยกเลิกรายการแล้ว');
    }

    // =====================================================
    // คำขอเปลี่ยนรถ (2026-12-28)
    // =====================================================

    /** ไรเดอร์ที่มีงานตรวจค้าง: เอกสารเปลี่ยนหลังอนุมัติ หรือขอเปลี่ยนรถ */
    private function whereNeedsReview(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(fn ($q) => $q->whereNotNull('documents_changed_at')
            ->orWhereIn('id', RiderVehicleRequest::pending()->select('rider_id')));
    }

    /**
     * เปิดรูปที่แนบกับคำขอเปลี่ยนรถ (admin.riders.vehicle-request.document) — แอดมินเท่านั้น
     */
    public function vehicleRequestDocument(RiderVehicleRequest $vehicleRequest, string $type): StreamedResponse
    {
        Log::info('Admin: view vehicle request document', ['admin_id' => Auth::id(), 'request_id' => $vehicleRequest->id, 'type' => $type]);

        return $this->accounts->vehicleRequestDocumentResponse($vehicleRequest, $type);
    }

    /**
     * อนุมัติรถคันใหม่ (admin.riders.vehicle-request.approve)
     */
    public function approveVehicleRequest(Request $request, RiderVehicleRequest $vehicleRequest): JsonResponse|RedirectResponse
    {
        try {
            $this->vehicleRequests->approve($vehicleRequest, Auth::user());
        } catch (\Throwable $e) {
            return $this->failure($request, 'approve_vehicle_request', $e, $vehicleRequest->rider);
        }

        return $this->respond($request, true, 'อนุมัติรถคันใหม่แล้ว');
    }

    /**
     * ไม่อนุมัติรถคันใหม่ (admin.riders.vehicle-request.reject) — reason บังคับ ไรเดอร์ใช้คันเดิมต่อ
     */
    public function rejectVehicleRequest(Request $request, RiderVehicleRequest $vehicleRequest): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), ['reason' => ['required', 'string', 'max:500']], [
            'reason.required' => 'กรุณาระบุเหตุผลที่ไม่อนุมัติ',
            'reason.max' => 'เหตุผลยาวเกิน 500 ตัวอักษร',
        ]);
        if ($validator->fails()) {
            return $this->respond($request, false, $validator->errors()->first(), 422, 'VALIDATION_ERROR');
        }

        try {
            $this->vehicleRequests->reject($vehicleRequest, Auth::user(), trim((string) $request->input('reason')));
        } catch (\Throwable $e) {
            return $this->failure($request, 'reject_vehicle_request', $e, $vehicleRequest->rider);
        }

        return $this->respond($request, true, 'แจ้งไรเดอร์แล้วว่าคำขอไม่ผ่าน');
    }

    // =====================================================
    // ตำแหน่ง / แผนที่ / จอติดตามการกระจายงาน
    // =====================================================

    /**
     * ตำแหน่ง GPS ของไรเดอร์ + ประวัติ 24 ชม. (admin.riders.locations)
     */
    public function locations(Rider $rider)
    {
        $latestLocation = RiderLocation::where('rider_id', $rider->id)
            ->orderByDesc('recorded_at')
            ->first();

        $locationHistory = RiderLocation::where('rider_id', $rider->id)
            ->where('recorded_at', '>=', now()->subDay())
            ->orderByDesc('recorded_at')
            ->limit(100)
            ->get();

        return view('admin.riders.locations', [
            'rider' => $rider,
            'latestLocation' => $latestLocation,
            'locationHistory' => $locationHistory,
            'lastLocation' => $this->locationPayload($rider),
            'pageTitle' => 'ตำแหน่ง GPS: '.$rider->full_name,
        ]);
    }

    /**
     * API: ตำแหน่งล่าสุดของไรเดอร์ (admin.riders.latest-location)
     *
     * ใช้พิกัดล่าสุดจากตาราง riders (อัปเดตทุกครั้งที่แอปส่ง) — rider_locations เก็บเฉพาะช่วงมีงาน
     */
    public function getLatestLocation(Rider $rider): JsonResponse
    {
        $location = $this->locationPayload($rider);

        $trail = RiderLocation::where('rider_id', $rider->id)
            ->orderByDesc('recorded_at')
            ->first(['accuracy', 'speed', 'heading', 'activity_type', 'battery_level']);

        return response()->json([
            'success' => true,
            'data' => $location ? array_merge($location, [
                'accuracy' => $trail?->accuracy !== null ? (float) $trail->accuracy : null,
                'speed' => $trail?->speed !== null ? (float) $trail->speed : null,
                'heading' => $trail?->heading !== null ? (float) $trail->heading : null,
                'activity' => $trail?->activity_type,
                'battery' => $trail?->battery_level !== null ? (int) $trail->battery_level : null,
            ]) : null,
        ]);
    }

    /**
     * แผนที่ไรเดอร์ออนไลน์/กำลังส่งงาน (admin.riders.map)
     */
    public function map()
    {
        $columns = ['id', 'full_name', 'phone', 'vehicle_type', 'vehicle_engine_type', 'vehicle_plate', 'availability', 'last_latitude', 'last_longitude', 'last_location_update'];

        $onlineRiders = Rider::where('availability', 'online')
            ->whereNotNull('last_latitude')
            ->whereNotNull('last_longitude')
            ->get($columns);

        $busyRiders = Rider::where('availability', 'busy')
            ->whereNotNull('last_latitude')
            ->whereNotNull('last_longitude')
            ->get($columns);

        return view('admin.riders.map', [
            'onlineRiders' => $onlineRiders,
            'busyRiders' => $busyRiders,
            'onlineRidersData' => $onlineRiders->map(fn (Rider $r) => $this->mapRiderPayload($r))->values()->all(),
            'busyRidersData' => $busyRiders->map(fn (Rider $r) => $this->mapRiderPayload($r))->values()->all(),
            'staleAfterSeconds' => $this->staleAfterSeconds(),
            'gpsDataUrl' => route('admin.riders.gps-data'),
            'dispatchMonitorUrl' => route('admin.riders.dispatch-monitor'),
            'pageTitle' => 'แผนที่ไรเดอร์',
        ]);
    }

    /**
     * API: ตำแหน่งไรเดอร์ทั้งหมดสำหรับแผนที่สด (admin.riders.gps-data)
     *
     * ?show_online=1&show_busy=1&show_offline=0&vehicle_type=&limit=100|all
     */
    public function getGpsData(Request $request): JsonResponse
    {
        $availabilities = array_keys(array_filter([
            'online' => $request->boolean('show_online', true),
            'busy' => $request->boolean('show_busy', true),
            'offline' => $request->boolean('show_offline', false),
        ]));

        $limit = $request->input('limit', 100);

        $query = Rider::query()
            ->whereNotNull('last_latitude')
            ->whereNotNull('last_longitude')
            ->when($availabilities !== [], fn ($q) => $q->whereIn('availability', $availabilities))
            ->when($request->filled('vehicle_type'), fn ($q) => $q->where('vehicle_type', $request->input('vehicle_type')))
            ->orderByDesc('last_location_update');

        if ($limit !== 'all') {
            $query->limit(max(1, min(500, (int) $limit)));
        }

        $riders = $query->get();

        $activeJobs = RiderJob::query()
            ->whereIn('rider_id', $riders->pluck('id')->all())
            ->whereIn('status', RiderJob::ACTIVE_STATUSES)
            ->get(['id', 'rider_id', 'job_number', 'status', 'pickup_address', 'delivery_address', 'gps_active'])
            ->keyBy('rider_id');

        $riderData = $riders->map(function (Rider $rider) use ($activeJobs) {
            $job = $activeJobs->get($rider->id);

            return array_merge($this->mapRiderPayload($rider), [
                'current_job' => $job ? [
                    'id' => (int) $job->id,
                    'job_number' => (string) $job->job_number,
                    'status' => (string) $job->status,
                    'status_text' => $job->status_text,
                    'pickup_address' => $job->pickup_address,
                    'delivery_address' => $job->delivery_address,
                    // คีย์เดิมที่หน้าแผนที่เก่าอ่าน
                    'dropoff_address' => $job->delivery_address,
                    'gps_active' => (bool) $job->gps_active,
                    'url' => route('admin.rider-jobs.show', $job->id),
                ] : null,
            ]);
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'riders' => $riderData,
                'stats' => [
                    'total' => $riders->count(),
                    'online' => $riders->where('availability', 'online')->count(),
                    'busy' => $riders->where('availability', 'busy')->count(),
                    'offline' => $riders->where('availability', 'offline')->count(),
                    'stale' => $riderData->where('is_stale', true)->count(),
                ],
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * JSON จอติดตามการกระจายงานสด (admin.riders.dispatch-monitor)
     *
     * งานที่รอไรเดอร์ (รวมที่ต้องจัดเอง manual_needed) + งานที่กำลังวิ่ง + ไรเดอร์ออนไลน์/กำลังส่ง
     */
    public function dispatchMonitor(): JsonResponse
    {
        $pending = RiderJob::query()
            ->open()
            ->orderBy('created_at')
            ->limit(200)
            ->get();

        $active = RiderJob::query()
            ->whereIn('status', RiderJob::ACTIVE_STATUSES)
            ->with('rider:id,full_name,phone,vehicle_type,vehicle_engine_type,last_latitude,last_longitude,last_location_update')
            ->orderBy('accepted_at')
            ->limit(200)
            ->get();

        $riders = Rider::query()
            ->approved()
            ->whereIn('availability', ['online', 'busy'])
            ->orderByDesc('last_location_update')
            ->limit(500)
            ->get();

        $activeByRider = $active->keyBy('rider_id');

        $pendingData = $pending->map(fn (RiderJob $job) => [
            'id' => (int) $job->id,
            'job_number' => (string) $job->job_number,
            'job_type' => (string) $job->job_type,
            'job_type_text' => $job->job_type_text,
            'dispatch_type' => $job->dispatch_type,
            'manual_needed' => $job->dispatch_type === 'manual_needed',
            'dispatch_round' => (int) $job->dispatch_round,
            'dispatch_radius_km' => $job->dispatch_radius_km !== null ? (float) $job->dispatch_radius_km : null,
            'candidates_count' => count($job->candidate_riders ?? []),
            'release_count' => (int) $job->release_count,
            'age_minutes' => $job->created_at ? (int) $job->created_at->diffInMinutes(now()) : 0,
            'created_at' => $job->created_at?->toIso8601String(),
            'last_dispatched_at' => $job->last_dispatched_at?->toIso8601String(),
            'pickup' => [
                'name' => $job->pickup_contact_name,
                'address' => $job->pickup_address,
                'latitude' => $job->pickup_latitude !== null ? (float) $job->pickup_latitude : null,
                'longitude' => $job->pickup_longitude !== null ? (float) $job->pickup_longitude : null,
            ],
            'dropoff' => [
                'area' => $job->delivery_area ?: RiderJob::deriveArea($job->delivery_address),
                'address' => $job->delivery_address,
                'latitude' => $job->delivery_latitude !== null ? (float) $job->delivery_latitude : null,
                'longitude' => $job->delivery_longitude !== null ? (float) $job->delivery_longitude : null,
            ],
            'distance_km' => (float) $job->distance_km,
            'total_fee' => (float) $job->total_fee,
            'rider_earnings' => (float) $job->rider_earnings,
            'cod_amount' => (float) $job->cod_amount,
            'source' => $job->source_type ? ['type' => class_basename($job->source_type), 'id' => (int) $job->source_id] : null,
            'url' => route('admin.rider-jobs.show', $job->id),
        ])->values();

        $activeData = $active->map(fn (RiderJob $job) => [
            'id' => (int) $job->id,
            'job_number' => (string) $job->job_number,
            'status' => (string) $job->status,
            'status_text' => $job->status_text,
            'gps_active' => (bool) $job->gps_active,
            'gps_warning_count' => (int) $job->gps_warning_count,
            'minutes_since_accept' => $job->accepted_at ? (int) $job->accepted_at->diffInMinutes(now()) : null,
            'rider' => $job->rider ? [
                'id' => (int) $job->rider->id,
                'full_name' => $job->rider->full_name,
                'vehicle_symbol' => $job->rider->vehicle_symbol,
                'phone' => $job->rider->phone,
            ] : null,
            'pickup' => [
                'latitude' => $job->pickup_latitude !== null ? (float) $job->pickup_latitude : null,
                'longitude' => $job->pickup_longitude !== null ? (float) $job->pickup_longitude : null,
            ],
            'dropoff' => [
                'latitude' => $job->delivery_latitude !== null ? (float) $job->delivery_latitude : null,
                'longitude' => $job->delivery_longitude !== null ? (float) $job->delivery_longitude : null,
            ],
            'cod_amount' => (float) $job->cod_amount,
            'url' => route('admin.rider-jobs.show', $job->id),
        ])->values();

        $ridersData = $riders->map(function (Rider $rider) use ($activeByRider) {
            $job = $activeByRider->get($rider->id);

            return array_merge($this->mapRiderPayload($rider), [
                'active_job_id' => $job ? (int) $job->id : null,
                'has_location_consent' => $rider->hasLocationConsent(),
            ]);
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'generated_at' => now()->toIso8601String(),
                'pending_jobs' => $pendingData,
                'active_jobs' => $activeData,
                'riders' => $ridersData,
                'stats' => [
                    'pending' => $pendingData->count(),
                    'manual_needed' => $pendingData->where('manual_needed', true)->count(),
                    'active' => $activeData->count(),
                    'online' => $ridersData->where('availability', 'online')->count(),
                    'busy' => $ridersData->where('availability', 'busy')->count(),
                    'stale' => $ridersData->where('is_stale', true)->count(),
                ],
            ],
        ]);
    }

    /**
     * หน้าจอมอนิเตอร์การกระจายงานสด (admin.riders.monitor) — หน้าเว็บดึง JSON จาก dispatchMonitor() ทุก 15 วินาที
     */
    public function monitor()
    {
        return view('admin.riders.monitor', [
            'dataUrl' => route('admin.riders.dispatch-monitor'),
            'refreshSeconds' => 15,
            'staleAfterSeconds' => $this->staleAfterSeconds(),
            'manualAfterMinutes' => (new DeliveryFeeCalculator)->intSetting('rider.pending_timeout_minutes'),
            'pageTitle' => 'มอนิเตอร์การกระจายงานสด',
        ]);
    }

    /**
     * เล่นย้อนหลัง GPS 24 ชม. (admin.riders.playback)
     */
    public function locationPlayback(Rider $rider)
    {
        $logs = RiderLocation::where('rider_id', $rider->id)
            ->where('recorded_at', '>=', now()->subDay())
            ->orderBy('recorded_at')
            ->get();

        return view('admin.riders.playback', [
            'rider' => $rider,
            'logs' => $logs,
            'pageTitle' => 'เล่นย้อนหลัง GPS: '.$rider->full_name,
        ]);
    }

    /**
     * API: ประวัติตำแหน่ง (admin.riders.location-history) — ?hours=24&limit=500
     */
    public function getLocationHistory(Request $request, Rider $rider): JsonResponse
    {
        $hours = max(1, min(720, (int) $request->input('hours', 24)));
        $limit = max(1, min(5000, (int) $request->input('limit', 500)));

        $logs = RiderLocation::where('rider_id', $rider->id)
            ->where('recorded_at', '>=', now()->subHours($hours))
            ->orderBy('recorded_at')
            ->limit($limit)
            ->get();

        $totalDistance = 0.0;
        $prev = null;
        foreach ($logs as $log) {
            if ($prev) {
                $totalDistance += DeliveryFeeCalculator::haversineKm(
                    (float) $prev->latitude,
                    (float) $prev->longitude,
                    (float) $log->latitude,
                    (float) $log->longitude
                );
            }
            $prev = $log;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'rider' => [
                    'id' => (int) $rider->id,
                    'name' => $rider->full_name,
                ],
                'path' => $logs->map(fn ($log) => [
                    'lat' => (float) $log->latitude,
                    'lng' => (float) $log->longitude,
                    'timestamp' => ($log->recorded_at ?? $log->created_at)?->toIso8601String(),
                    'job_id' => $log->job_id !== null ? (int) $log->job_id : null,
                    'speed' => $log->speed !== null ? (float) $log->speed : null,
                    'heading' => $log->heading !== null ? (float) $log->heading : null,
                    'accuracy' => $log->accuracy !== null ? (float) $log->accuracy : null,
                    'battery' => $log->battery_level !== null ? (int) $log->battery_level : null,
                ])->values(),
                'total_points' => $logs->count(),
                'total_distance' => round($totalDistance, 2),
            ],
        ]);
    }

    // =====================================================
    // ตั้งค่าระบบไรเดอร์
    // =====================================================

    /**
     * หน้าตั้งค่าระบบไรเดอร์ (admin.riders.settings)
     */
    public function settings()
    {
        return view('admin.riders.settings', [
            'settings' => $this->currentSettings(),
            'spec' => self::SETTINGS_SPEC,
            'feeExamples' => $this->feeExamples(),
            'tripSummary' => app(TripCostService::class)->summary(),
            'fuelStatus' => app(FuelPriceService::class)->status(),
            'updateUrl' => route('admin.riders.settings.update'),
            'pageTitle' => 'ตั้งค่าระบบไรเดอร์',
        ]);
    }

    /**
     * บันทึกตั้งค่าระบบไรเดอร์ (admin.riders.settings.update) — ฟิลด์ settings[<ชื่อ>]
     */
    public function updateSettings(Request $request): JsonResponse|RedirectResponse
    {
        $rules = [];
        $messages = [];
        foreach (self::SETTINGS_SPEC as $field => $spec) {
            $name = "settings.{$field}";
            $rules[$name] = match ($spec['type']) {
                'boolean' => ['nullable', 'boolean'],
                'string' => ['nullable', Rule::in($spec['options'] ?? [])],
                'integer' => ['nullable', 'integer', 'between:'.$spec['min'].','.$spec['max']],
                default => ['nullable', 'numeric', 'between:'.$spec['min'].','.$spec['max']],
            };
            $unit = isset($spec['unit']) ? ' '.$spec['unit'] : '';
            $messages["{$name}.between"] = $spec['label'].' ต้องอยู่ระหว่าง '.($spec['min'] ?? 0).' ถึง '.($spec['max'] ?? 0).$unit;
            $messages["{$name}.integer"] = $spec['label'].' ต้องเป็นจำนวนเต็ม';
            $messages["{$name}.numeric"] = $spec['label'].' ต้องเป็นตัวเลข';
            $messages["{$name}.boolean"] = $spec['label'].' ไม่ถูกต้อง';
            $messages["{$name}.in"] = $spec['label'].' ไม่ถูกต้อง';
        }
        $rules['settings'] = ['required', 'array'];
        $messages['settings.required'] = 'ไม่พบค่าที่ต้องการบันทึก';

        $validator = Validator::make($request->all(), $rules, $messages);

        // เงื่อนไขข้ามฟิลด์
        $validator->after(function ($v) use ($request) {
            $current = $this->currentSettings();
            $input = (array) $request->input('settings', []);
            $value = fn (string $field) => array_key_exists($field, $input) && $input[$field] !== null && $input[$field] !== ''
                ? $input[$field]
                : $current[$field];

            if ((float) $value('max_offer_radius_km') < (float) $value('offer_radius_km')) {
                $v->errors()->add('settings.max_offer_radius_km', 'รัศมีกระจายงานสูงสุดต้องไม่น้อยกว่ารัศมีรอบแรก');
            }

            if ((float) $value('weight_max_kg') < (float) $value('weight_free_kg')) {
                $v->errors()->add('settings.weight_max_kg', 'น้ำหนักสูงสุดต้องไม่น้อยกว่าน้ำหนักที่ไม่คิดค่าของหนัก');
            }

            if ((float) $value('min_fee') > 0 && (float) $value('base_fee') > (float) $value('min_fee') * 10) {
                $v->errors()->add('settings.base_fee', 'ค่าส่งเริ่มต้นสูงผิดปกติเมื่อเทียบกับค่าส่งขั้นต่ำ กรุณาตรวจสอบ');
            }

            // ผ่อนเงินประกัน: เปิดใช้ต้องมียอดรวม · ขั้นสูงต่อบิล (ถ้าตั้ง) ต้องไม่ต่ำกว่าขั้นต่ำ และขั้นต่ำต้องไม่เกินยอดรวม
            $depositMin = (float) $value('deposit_min_per_bill');
            $depositMax = (float) $value('deposit_max_per_bill');
            if ($depositMax > 0 && $depositMax < $depositMin) {
                $v->errors()->add('settings.deposit_max_per_bill', 'ยอดหักต่อบิลสูงสุดต้องไม่น้อยกว่ายอดขั้นต่ำ');
            }
            if (filter_var($value('deposit_installment_enabled'), FILTER_VALIDATE_BOOLEAN)) {
                $depositTarget = (float) $value('deposit_target_amount');
                if ($depositTarget <= 0) {
                    $v->errors()->add('settings.deposit_target_amount', 'เปิดผ่อนเงินประกันต้องตั้งยอดเงินประกันทั้งหมดมากกว่า 0');
                } elseif ($depositMin > $depositTarget) {
                    $v->errors()->add('settings.deposit_min_per_bill', 'ยอดหักต่อบิลขั้นต่ำต้องไม่เกินยอดเงินประกันทั้งหมด');
                }
            }

            // ระบบยกเลิกเองต้องช้ากว่าเวลาที่ผู้ซื้อเริ่มยกเลิกได้ (ไม่งั้นผู้ซื้อไม่มีโอกาสตัดสินใจเอง)
            if ((int) $value('no_rider_auto_cancel_minutes') <= (int) $value('no_rider_buyer_cancel_minutes')) {
                $v->errors()->add('settings.no_rider_auto_cancel_minutes', 'เวลาที่ระบบยกเลิกอัตโนมัติต้องมากกว่าเวลาที่ผู้ซื้อเริ่มยกเลิกเองได้');
            }
        });

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'code' => 'VALIDATION_ERROR',
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors()->toArray(),
                    'data' => null,
                ], 422);
            }

            return back()->withErrors($validator)->withInput();
        }

        $input = (array) $request->input('settings', []);
        $changed = [];

        try {
            DB::transaction(function () use ($input, &$changed) {
                $current = $this->currentSettings();

                // ดึงราคาอัตโนมัติอยู่ → ไม่ให้ฟอร์มที่เปิดค้างไว้ทับราคาที่เพิ่งดึงมา
                if (filter_var($input['fuel_price_auto'] ?? $current['fuel_price_auto'], FILTER_VALIDATE_BOOLEAN)) {
                    foreach (FuelPriceService::AUTO_FUELS as $fuel) {
                        unset($input['fuel_price_'.$fuel]);
                    }
                }

                foreach (self::SETTINGS_SPEC as $field => $spec) {
                    if (! array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
                        // checkbox ไม่ติ๊ก = ไม่ส่งค่ามา → ถือว่า false เฉพาะชนิด boolean ที่ฟอร์มส่งมาทั้งชุด
                        if ($spec['type'] === 'boolean' && array_key_exists($field, $input)) {
                            $input[$field] = false;
                        } else {
                            continue;
                        }
                    }

                    $value = match ($spec['type']) {
                        'boolean' => filter_var($input[$field], FILTER_VALIDATE_BOOLEAN),
                        'integer' => (int) $input[$field],
                        'float' => round((float) $input[$field], 2),
                        default => (string) $input[$field],
                    };

                    if ($current[$field] === $value) {
                        continue;
                    }

                    Setting::set(
                        $spec['key'],
                        match ($spec['type']) {
                            'boolean' => $value ? '1' : '0',
                            default => (string) $value,
                        },
                        $spec['type'],
                        'rider'
                    );

                    $changed[$field] = ['from' => $current[$field], 'to' => $value];
                }
            });
        } catch (\Throwable $e) {
            return $this->failure($request, 'update_settings', $e);
        }

        Log::info('Admin: rider settings updated', ['admin_id' => Auth::id(), 'changed' => $changed]);

        return $this->respond(
            $request,
            true,
            $changed === [] ? 'ไม่มีค่าที่เปลี่ยนแปลง' : 'บันทึกตั้งค่าระบบไรเดอร์แล้ว ('.count($changed).' รายการ)',
            200,
            null,
            ['settings' => $this->currentSettings(), 'changed' => array_keys($changed), 'fee_examples' => $this->feeExamples()]
        );
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ระงับ + จัดการงานค้าง
     */
    private function suspendRider(Request $request, Rider $rider, string $reason): JsonResponse|RedirectResponse
    {
        // ระงับได้เฉพาะไรเดอร์ที่อนุมัติแล้ว (หรือแก้เหตุผลของคนที่ถูกระงับอยู่)
        // — ใบสมัครที่ยังไม่อนุมัติให้ใช้ "ปฏิเสธ" ไม่งั้นยกเลิกระงับแล้วจะกลายเป็นอนุมัติโดยไม่ได้ตรวจเอกสาร
        if (! in_array($rider->status, ['approved', 'suspended'], true)) {
            return $this->respond($request, false, 'ระงับได้เฉพาะไรเดอร์ที่อนุมัติแล้ว ใบสมัครที่รอตรวจให้ใช้ "ปฏิเสธ"', 409, 'INVALID_STATUS');
        }

        try {
            $rider->suspend(Auth::user(), $reason);
            $job = $this->jobs->handleRiderSuspended($rider->fresh());
        } catch (\Throwable $e) {
            return $this->failure($request, 'suspend', $e, $rider);
        }

        Log::info('Admin: rider suspended', ['rider_id' => $rider->id, 'admin_id' => Auth::id(), 'job_id' => $job?->id]);

        $message = 'ระงับไรเดอร์เรียบร้อย';
        if ($job) {
            $message .= $job->status === 'pending'
                ? ' — งาน #'.$job->job_number.' ถูกคืนเข้าคิวให้ไรเดอร์คนอื่นแล้ว'
                : ' — ⚠️ ไรเดอร์ถือของงาน #'.$job->job_number.' อยู่ กรุณามอบหมายไรเดอร์ใหม่หรือปิดงาน';
        }

        return $this->respond($request, true, $message, 200, null, [
            'status' => 'suspended',
            'job' => $job ? ['id' => (int) $job->id, 'job_number' => $job->job_number, 'status' => $job->status] : null,
        ]);
    }

    /**
     * ค่าตั้งค่าปัจจุบัน (ชื่อฟิลด์ฟอร์ม => ค่า ชนิดถูกต้อง)
     *
     * @return array<string, mixed>
     */
    private function currentSettings(): array
    {
        $config = new DeliveryFeeCalculator;
        $values = [];

        foreach (self::SETTINGS_SPEC as $field => $spec) {
            $values[$field] = match ($spec['type']) {
                'boolean' => $config->boolSetting($spec['key']),
                'integer' => $config->intSetting($spec['key']),
                'float' => round($config->floatSetting($spec['key']), 2),
                default => (string) $config->setting($spec['key']),
            };
        }

        return $values;
    }

    /**
     * ตัวอย่างค่าส่งตามระยะ (ให้แอดมินเห็นผลของค่าที่ตั้ง)
     *
     * @return array<int, array<string, mixed>>
     */
    private function feeExamples(): array
    {
        $config = new DeliveryFeeCalculator;

        return array_map(fn (float $km) => $config->quoteForDistance($km), [1.0, 3.0, 5.0, 8.0, 12.0]);
    }

    /**
     * ข้อมูลตำแหน่งล่าสุด + ธงว่าเงียบนานเกินไป
     *
     * @return array{latitude: float, longitude: float, updated_at: ?string, is_stale: bool}|null
     */
    private function locationPayload(Rider $rider): ?array
    {
        if ($rider->last_latitude === null || $rider->last_longitude === null) {
            return null;
        }

        return [
            'latitude' => (float) $rider->last_latitude,
            'longitude' => (float) $rider->last_longitude,
            'updated_at' => $rider->last_location_update?->toIso8601String(),
            'updated_ago' => $rider->last_location_update?->diffForHumans(),
            'vehicle_symbol' => $rider->vehicle_symbol,
            'is_stale' => $this->isStale($rider),
        ];
    }

    /**
     * ข้อมูลไรเดอร์ 1 คนบนแผนที่
     *
     * @return array<string, mixed>
     */
    private function mapRiderPayload(Rider $rider): array
    {
        return [
            'id' => (int) $rider->id,
            'name' => $rider->full_name,
            'full_name' => $rider->full_name,
            'phone' => $rider->phone,
            'vehicle_type' => $rider->vehicle_type,
            'vehicle_symbol' => $rider->vehicle_symbol,
            'vehicle_plate' => $rider->vehicle_plate,
            'availability' => (string) $rider->availability,
            'latitude' => $rider->last_latitude !== null ? (float) $rider->last_latitude : null,
            'longitude' => $rider->last_longitude !== null ? (float) $rider->last_longitude : null,
            'last_location_update' => $rider->last_location_update?->toIso8601String(),
            'is_stale' => $this->isStale($rider),
            'url' => route('admin.riders.show', $rider->id),
        ];
    }

    /**
     * พิกัดเงียบเกิน gps_lost_timeout_seconds ของตลาดไทยพร้อม (ค่าเริ่มต้น 120 วินาที)
     */
    private function isStale(Rider $rider): bool
    {
        return $rider->last_location_update === null
            || $rider->last_location_update->lt(now()->subSeconds($this->staleAfterSeconds()));
    }

    private function staleAfterSeconds(): int
    {
        static $seconds = null;

        if ($seconds === null) {
            try {
                $seconds = max(30, (int) (\App\Models\FreshMarketSetting::getSettings()->gps_lost_timeout_seconds ?? 120));
            } catch (\Throwable) {
                $seconds = 120;
            }
        }

        return $seconds;
    }

    /**
     * ตอบกลับตามชนิดคำขอ (AJAX → JSON / ฟอร์ม → redirect พร้อม flash)
     *
     * @param  array<string, mixed>|null  $data
     */
    private function respond(Request $request, bool $success, string $message, int $status = 200, ?string $code = null, ?array $data = null): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            $body = ['success' => $success, 'message' => $message, 'data' => $data];
            if (! $success) {
                $body['code'] = $code ?? 'ERROR';
            }

            return response()->json($body, $success ? $status : ($status >= 400 ? $status : 422));
        }

        return back()->with($success ? 'success' : 'error', $message);
    }

    /**
     * ข้อผิดพลาดที่ไม่คาดคิด → log + ข้อความไทย (ไม่หลุดข้อความ exception ดิบ)
     */
    private function failure(Request $request, string $action, \Throwable $e, ?Rider $rider = null): JsonResponse|RedirectResponse
    {
        if ($e instanceof RiderJobException) {
            return $this->respond($request, false, $e->getMessage(), $e->httpStatus, $e->errorCode, $e->context ?: null);
        }

        Log::error('Admin rider: '.$action.' failed', [
            'rider_id' => $rider?->id,
            'admin_id' => Auth::id(),
            'error' => $e->getMessage(),
            'file' => $e->getFile().':'.$e->getLine(),
        ]);

        return $this->respond($request, false, 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง', 500, 'SERVER_ERROR');
    }
}
