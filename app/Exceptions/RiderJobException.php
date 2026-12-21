<?php

namespace App\Exceptions;

use App\Http\Middleware\EnsureEkycVerified;
use App\Models\Rider;
use App\Models\User;
use App\Services\Ekyc\EkycService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * ข้อผิดพลาดทางธุรกิจของระบบงานไรเดอร์ (ไม่ใช่บั๊ก)
 *
 * ทุกตัวมี:
 *   - errorCode  รหัส UPPER_SNAKE ให้แอปแยกกรณีได้ (เช่น JOB_TAKEN)
 *   - message    ข้อความภาษาไทยที่แสดงให้ผู้ใช้ได้ทันที
 *   - httpStatus 403 = ไม่มีสิทธิ์/ไม่ผ่านเงื่อนไข, 404 = ไม่พบ, 409 = ชนกัน/สถานะไม่ถูก, 422 = ข้อมูลไม่ครบ
 *
 * ถ้า controller ไม่ได้ catch เอง Laravel จะเรียก render() ให้อัตโนมัติ
 * → API ได้ JSON {success:false, code, message} / เว็บได้ redirect back พร้อม flash error
 */
class RiderJobException extends RuntimeException
{
    public const JOB_TAKEN = 'JOB_TAKEN';

    public const NOT_ELIGIBLE = 'NOT_ELIGIBLE';

    public const HAS_ACTIVE_JOB = 'HAS_ACTIVE_JOB';

    public const INSUFFICIENT_COD_CREDIT = 'INSUFFICIENT_COD_CREDIT';

    public const SELF_ORDER = 'SELF_ORDER';

    public const INVALID_TRANSITION = 'INVALID_TRANSITION';

    public const NOT_YOUR_JOB = 'NOT_YOUR_JOB';

    public const JOB_NOT_FOUND = 'JOB_NOT_FOUND';

    public const PHOTO_REQUIRED = 'PHOTO_REQUIRED';

    public const COD_CONFIRM_REQUIRED = 'COD_CONFIRM_REQUIRED';

    public const INVALID_REASON = 'INVALID_REASON';

    public const INVALID_LOCATION = 'INVALID_LOCATION';

    public const OUT_OF_SERVICE_AREA = 'OUT_OF_SERVICE_AREA';

    public const COD_LIMIT_EXCEEDED = 'COD_LIMIT_EXCEEDED';

    public const INVALID_AVAILABILITY = 'INVALID_AVAILABILITY';

    public const SOURCE_NOT_DISPATCHABLE = 'SOURCE_NOT_DISPATCHABLE';

    /** ไรเดอร์รอบ 2: งานนี้ต้องสแกนส่งมอบ (ปุ่มส่งของแบบเดิมใช้ไม่ได้) */
    public const HANDOVER_REQUIRED = 'HANDOVER_REQUIRED';

    /** (2026-12-17) งานนี้ต้องสแกน QR ที่ร้านเพื่อรับของ (ปุ่ม "รับของแล้ว" แบบเดิมใช้ไม่ได้) */
    public const PICKUP_SCAN_REQUIRED = 'PICKUP_SCAN_REQUIRED';

    /** (2026-10-13) รับงาน/ทำงานส่งได้ผ่านแอปเท่านั้น — หน้าเว็บ/LINE ทำไม่ได้ */
    public const APP_ONLY = 'APP_ONLY';

    /** (2026-10-13) ยังไม่ยืนยันตัวตน (eKYC) — รูปแบบเดียวกับด่าน middleware ekyc.verified */
    public const KYC_REQUIRED = 'KYC_REQUIRED';

    /** (2026-12-16) ร้านเพิ่มโบนัส/เปลี่ยนขนาดของไม่ได้ (ไม่ใช่ผู้ส่ง / มีไรเดอร์รับแล้ว / ออเดอร์ไม่ใช่แบบเงินพัก) */
    public const BOOST_NOT_ALLOWED = 'BOOST_NOT_ALLOWED';

    /** (2026-12-16) โบนัสเกินเพดาน (เพดานต่อออเดอร์ หรือเกินรายได้สุทธิของร้านจากออเดอร์นี้) */
    public const BONUS_OVER_LIMIT = 'BONUS_OVER_LIMIT';

    /** (2026-12-20) ของหนัก — โบนัสที่ร้านตั้งต่ำกว่าค่าของหนักที่ต้องจ่ายให้ไรเดอร์ */
    public const HEAVY_SURCHARGE_REQUIRED = 'HEAVY_SURCHARGE_REQUIRED';

    /** ข้อความ "ใช้แอปเท่านั้น" ชุดเดียวทุกช่องทาง (เว็บ / LINE) */
    public const APP_ONLY_MESSAGE = 'รับงานและทำงานส่งได้ผ่านแอป Thai Prompt APP เท่านั้น';

    /**
     * @param  string  $errorCode  รหัสข้อผิดพลาด (ค่าคงที่ในคลาสนี้)
     * @param  string  $message  ข้อความภาษาไทยสำหรับผู้ใช้
     * @param  int  $httpStatus  HTTP status ที่ควรตอบ
     * @param  array<string, mixed>  $context  ข้อมูลประกอบ (ส่งกลับใน data ได้ เช่น active_job_id)
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 409,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    // =====================================================
    // ตัวสร้างสำเร็จรูป (ข้อความไทยอยู่ที่เดียว)
    // =====================================================

    public static function jobTaken(): self
    {
        return new self(self::JOB_TAKEN, 'งานนี้ถูกไรเดอร์คนอื่นรับไปแล้ว', 409);
    }

    public static function notEligible(string $reason, string $blockCode = 'NOT_ELIGIBLE'): self
    {
        return new self(self::NOT_ELIGIBLE, $reason, 403, ['block_code' => $blockCode]);
    }

    public static function hasActiveJob(?int $activeJobId = null): self
    {
        return new self(
            self::HAS_ACTIVE_JOB,
            'คุณมีงานที่ยังไม่เสร็จอยู่ กรุณาทำงานเดิมให้เสร็จก่อน',
            409,
            ['active_job_id' => $activeJobId]
        );
    }

    public static function insufficientCodCredit(float $required, float $available): self
    {
        return new self(
            self::INSUFFICIENT_COD_CREDIT,
            'งานนี้เก็บเงินปลายทาง ต้องมียอดในวอลเลตอย่างน้อย ฿'.number_format($required, 2)
                .' (ตอนนี้มี ฿'.number_format($available, 2).') กรุณาเติมเงินก่อนรับงาน',
            403,
            ['required' => round($required, 2), 'available' => round($available, 2)]
        );
    }

    /**
     * ยังมีเงินเก็บปลายทางจากงานก่อนที่นำส่งเข้าระบบไม่ได้ → รับงาน COD ใหม่ไม่ได้
     */
    public static function unsettledCod(): self
    {
        return new self(
            self::INSUFFICIENT_COD_CREDIT,
            'คุณยังมีเงินเก็บปลายทางจากงานก่อนที่ยังไม่ได้นำส่งเข้าระบบ กรุณาเติมเงินเข้าวอลเลตให้พอก่อนรับงานเก็บเงินปลายทางใหม่',
            403,
            ['unsettled_cod' => true]
        );
    }

    /**
     * ออเดอร์ต้นทางถูกยกเลิก/คืนเงินแล้ว → รับงานนี้ไม่ได้
     */
    public static function sourceClosed(): self
    {
        return new self(
            self::SOURCE_NOT_DISPATCHABLE,
            'ออเดอร์ของงานนี้ถูกยกเลิกหรือคืนเงินแล้ว รับงานนี้ไม่ได้',
            409
        );
    }

    /**
     * ออเดอร์ต้นทางถูกยกเลิก/คืนเงินแล้ว → ปิดงานเป็นส่งสำเร็จไม่ได้ (ไรเดอร์ต้องนำของคืนร้าน)
     */
    public static function sourceClosedForDelivery(): self
    {
        return new self(
            self::SOURCE_NOT_DISPATCHABLE,
            'ออเดอร์ของงานนี้ถูกยกเลิกหรือคืนเงินแล้ว ปิดงานส่งสำเร็จไม่ได้ กรุณานำสินค้าคืนร้านค้า',
            409
        );
    }

    public static function selfOrder(): self
    {
        return new self(self::SELF_ORDER, 'ไม่สามารถรับงานส่งออเดอร์ของตัวเองหรือร้านของตัวเองได้', 403);
    }

    public static function invalidTransition(string $from, string $to): self
    {
        return new self(
            self::INVALID_TRANSITION,
            'ไม่สามารถเปลี่ยนสถานะงานจาก "'.self::statusLabel($from).'" เป็น "'.self::statusLabel($to).'" ได้',
            409,
            ['from' => $from, 'to' => $to]
        );
    }

    public static function notYourJob(): self
    {
        return new self(self::NOT_YOUR_JOB, 'งานนี้ไม่ใช่งานของคุณ', 403);
    }

    public static function jobNotFound(): self
    {
        return new self(self::JOB_NOT_FOUND, 'ไม่พบงานนี้', 404);
    }

    public static function photoRequired(string $what = 'ส่งของ'): self
    {
        return new self(self::PHOTO_REQUIRED, "กรุณาถ่ายรูปยืนยันการ{$what}", 422);
    }

    public static function codConfirmRequired(float $amount): self
    {
        return new self(
            self::COD_CONFIRM_REQUIRED,
            'งานนี้เก็บเงินปลายทาง ฿'.number_format($amount, 2).' กรุณายืนยันว่าเก็บเงินจากลูกค้าแล้ว',
            422
        );
    }

    public static function invalidReason(): self
    {
        return new self(self::INVALID_REASON, 'กรุณาเลือกเหตุผลที่ส่งไม่สำเร็จให้ถูกต้อง', 422);
    }

    public static function invalidLocation(string $which = 'จุดส่ง'): self
    {
        return new self(self::INVALID_LOCATION, "ไม่พบพิกัด{$which}ที่ถูกต้อง กรุณาปักหมุดตำแหน่งก่อน", 422);
    }

    public static function outOfServiceArea(float $distanceKm, float $maxKm): self
    {
        return new self(
            self::OUT_OF_SERVICE_AREA,
            'ระยะทาง '.number_format($distanceKm, 1).' กม. เกินพื้นที่ให้บริการไรเดอร์ (สูงสุด '
                .number_format($maxKm, 1).' กม.)',
            422,
            ['distance_km' => round($distanceKm, 2), 'max_distance_km' => round($maxKm, 2)]
        );
    }

    public static function codLimitExceeded(float $amount, float $max): self
    {
        return new self(
            self::COD_LIMIT_EXCEEDED,
            'ยอดเก็บเงินปลายทาง ฿'.number_format($amount, 2).' เกินวงเงินที่ไรเดอร์รับได้ (฿'
                .number_format($max, 2).') กรุณาชำระล่วงหน้า',
            422,
            ['cod_amount' => round($amount, 2), 'max_cod_amount' => round($max, 2)]
        );
    }

    public static function invalidAvailability(): self
    {
        return new self(self::INVALID_AVAILABILITY, 'สถานะการรับงานไม่ถูกต้อง', 422);
    }

    /**
     * ออเดอร์ต้นทางไม่อยู่ในสถานะที่เรียกไรเดอร์ได้ (ยกเลิก/คืนเงิน/ส่งถึงแล้ว/ยังไม่จ่าย)
     */
    public static function sourceNotDispatchable(): self
    {
        return new self(
            self::SOURCE_NOT_DISPATCHABLE,
            'ออเดอร์นี้ไม่อยู่ในสถานะที่เรียกไรเดอร์ได้ (อาจถูกยกเลิก คืนเงิน หรือส่งถึงแล้ว)',
            409
        );
    }

    /**
     * ร้านเพิ่มโบนัส/เปลี่ยนขนาดของให้งานนี้ไม่ได้ (เหตุผลภาษาไทยจากผู้เรียก)
     */
    public static function boostNotAllowed(string $reason, int $status = 409): self
    {
        return new self(self::BOOST_NOT_ALLOWED, $reason, $status);
    }

    /**
     * โบนัสที่ขอเกินเพดาน — แจ้งยอดสูงสุดที่ตั้งได้
     */
    public static function bonusOverLimit(float $max): self
    {
        return new self(
            self::BONUS_OVER_LIMIT,
            'ตั้งโบนัสได้สูงสุด ฿'.number_format($max, 0).' สำหรับออเดอร์นี้ (ไม่เกินเพดานต่อออเดอร์และรายได้สุทธิของร้าน)',
            422,
            ['max_bonus' => $max]
        );
    }

    /**
     * ของหนักแต่โบนัสไรเดอร์ต่ำกว่าค่าของหนัก (2026-12-20) → 422 พร้อมยอดขั้นต่ำ
     *
     * @param  array<string, mixed>  $rule  ผลจาก DeliveryFeeCalculator::weightRule()
     * @param  float|null  $max  เพดานโบนัสของออเดอร์ (ส่งมาเมื่อรายได้ร้านไม่พอจ่ายค่าของหนัก)
     */
    public static function heavySurchargeRequired(array $rule, ?float $max = null): self
    {
        $kg = rtrim(rtrim(number_format((float) ($rule['weight_kg'] ?? 0), 2), '0'), '.');
        $need = (float) ($rule['required_bonus'] ?? 0);

        $message = $max !== null && $max < $need
            ? "ของหนัก {$kg} กก. ต้องจ่ายค่าของหนักให้ไรเดอร์ ฿".number_format($need, 0).' แต่ออเดอร์นี้ตั้งโบนัสได้สูงสุด ฿'.number_format($max, 0).' — ลดน้ำหนัก/แยกส่ง หรือติดต่อแอดมิน'
            : "ของหนัก {$kg} กก. ต้องเพิ่มโบนัสไรเดอร์อย่างน้อย ฿".number_format($need, 0).' (ค่าของหนัก กิโลละ ฿'.number_format((float) ($rule['per_kg'] ?? 0), 0).' เกิน '.rtrim(rtrim(number_format((float) ($rule['free_kg'] ?? 0), 2), '0'), '.').' กก.)';

        return new self(self::HEAVY_SURCHARGE_REQUIRED, $message, 422, [
            'weight_kg' => $rule['weight_kg'] ?? null,
            'heavy_surcharge' => (float) ($rule['surcharge'] ?? 0),
            'required_bonus' => $need,
            'max_bonus' => $max,
        ]);
    }

    /**
     * งานที่ต้องสแกนส่งมอบ เรียกปุ่ม "ส่งสำเร็จ" แบบเดิม (แอปรุ่นเก่า/หน้าเว็บ) → 409
     */
    public static function handoverRequired(): self
    {
        return new self(
            self::HANDOVER_REQUIRED,
            'งานนี้ต้องส่งมอบด้วยการสแกน QR กับผู้รับ กรุณาอัปเดตแอปไรเดอร์เป็นเวอร์ชันล่าสุดแล้วกด "ส่งมอบของ"',
            409
        );
    }

    /**
     * งานที่ต้องสแกนรับของที่ร้าน เรียกปุ่ม "รับของแล้ว" แบบเดิม (แอปรุ่นเก่า) → 409
     */
    public static function pickupScanRequired(): self
    {
        return new self(
            self::PICKUP_SCAN_REQUIRED,
            'งานนี้ต้องสแกน QR ที่ร้านเพื่อรับของ กรุณาอัปเดตแอปไรเดอร์เป็นเวอร์ชันล่าสุดแล้วกด "สแกน QR ที่ร้าน"',
            409
        );
    }

    /**
     * รับงาน/ทำงานส่ง/เปิดรับงานจากหน้าเว็บ → 403 APP_ONLY (owner ตัดสิน 2026-10-13: ไรเดอร์รับงานผ่านแอปเท่านั้น)
     */
    public static function appOnly(): self
    {
        return new self(
            self::APP_ONLY,
            self::APP_ONLY_MESSAGE,
            403,
            ['download_url' => url((string) config('rider.app_download_path', '/app/download'))]
        );
    }

    /**
     * ยังไม่ยืนยันตัวตน → 422 KYC_REQUIRED (ข้อความ + data.kyc_status เหมือนด่าน ekyc.verified ทุกตัวอักษร)
     *
     * @param  User|null  $user  เจ้าของบัญชีไรเดอร์ (ไม่มี = สถานะ none)
     */
    public static function kycRequired(?User $user): self
    {
        return new self(
            self::KYC_REQUIRED,
            EnsureEkycVerified::MESSAGE,
            422,
            ['kyc_status' => $user ? EkycService::publicStatus($user) : 'none']
        );
    }

    /**
     * แปลงเหตุผลจาก Rider::onlineBlockReason()/acceptBlockReason() เป็น exception ที่ตรงรหัส
     *
     * KYC_REQUIRED → kycRequired() (422 รูปแบบเดียวกับ middleware) · นอกนั้น → notEligible() (403 + block_code)
     *
     * @param  array{code: string, message: string}  $reason
     */
    public static function fromBlockReason(array $reason, ?Rider $rider = null): self
    {
        if (($reason['code'] ?? null) === self::KYC_REQUIRED) {
            return self::kycRequired($rider?->user);
        }

        return self::notEligible((string) $reason['message'], (string) $reason['code']);
    }

    // =====================================================
    // การแสดงผล
    // =====================================================

    /**
     * รูปแบบ JSON ตามมาตรฐาน API ของโปรเจกต์
     *
     * @return array{success: bool, code: string, message: string, data: array<string, mixed>|null}
     */
    public function toArray(): array
    {
        return [
            'success' => false,
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'data' => $this->context ?: null,
        ];
    }

    /**
     * Laravel เรียกอัตโนมัติเมื่อ exception หลุดออกจาก controller
     */
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json($this->toArray(), $this->httpStatus);
        }

        return redirect()->back()->with('error', $this->getMessage());
    }

    /**
     * เป็นข้อผิดพลาดทางธุรกิจ ไม่ต้องลง error log (ลงแค่ระดับ info ไว้ตามรอย)
     */
    public function report(): void
    {
        Log::info('RiderJobException', [
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'context' => $this->context,
        ]);
    }

    /**
     * ชื่อสถานะงานภาษาไทย (ใช้ในข้อความ error)
     */
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'รอไรเดอร์รับงาน',
            'accepted' => 'รับงานแล้ว',
            'picking_up' => 'กำลังไปรับของ',
            'picked_up' => 'รับของแล้ว',
            'delivering' => 'กำลังจัดส่ง',
            'delivered' => 'ส่งแล้ว',
            'awaiting_release' => 'วางของแล้ว รอปลดเงิน',
            'completed' => 'เสร็จสิ้น',
            'cancelled' => 'ยกเลิก',
            'failed' => 'ส่งไม่สำเร็จ',
            default => $status,
        };
    }
}
