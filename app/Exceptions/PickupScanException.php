<?php

namespace App\Exceptions;

use Illuminate\Support\Carbon;

/**
 * ข้อผิดพลาดทางธุรกิจของ "สแกนรับของที่ร้าน" (ไรเดอร์สแกน QR ของร้าน / กรอกรหัส 6 หลักของร้าน)
 *
 * สืบทอด HandoverException → รูปแบบ JSON เดียวกัน {success:false, code, message, data?}
 * และ controller ที่ catch HandoverException อยู่แล้วแปลงเป็น JSON ให้เองได้เลย
 *
 * รหัส:
 *   PICKUP_NOT_READY(409) PICKUP_TOKEN_INVALID(422) PICKUP_TOKEN_EXPIRED(422)
 *   PICKUP_CODE_INVALID(422, data.attempts_left) PICKUP_CODE_LOCKED(429, data.locked_until)
 *   LOCATION_REQUIRED(422) TOO_FAR_FROM_PICKUP(422, data.distance_m, data.geofence_m)
 *
 * ข้อความเป็นภาษาไทยที่แสดงผู้ใช้ได้ทันที
 */
class PickupScanException extends HandoverException
{
    public const PICKUP_NOT_READY = 'PICKUP_NOT_READY';

    public const PICKUP_TOKEN_INVALID = 'PICKUP_TOKEN_INVALID';

    public const PICKUP_TOKEN_EXPIRED = 'PICKUP_TOKEN_EXPIRED';

    public const PICKUP_CODE_INVALID = 'PICKUP_CODE_INVALID';

    public const PICKUP_CODE_LOCKED = 'PICKUP_CODE_LOCKED';

    public const TOO_FAR_FROM_PICKUP = 'TOO_FAR_FROM_PICKUP';

    public static function pickupNotReady(string $message = 'ยังรับของด้วยการสแกนไม่ได้ในตอนนี้'): self
    {
        return new self(self::PICKUP_NOT_READY, $message, 409);
    }

    public static function pickupTokenInvalid(): self
    {
        return new self(self::PICKUP_TOKEN_INVALID, 'QR นี้ไม่ใช่ QR รับของของงานนี้ กรุณาสแกน QR บนมือถือของร้าน', 422);
    }

    public static function pickupTokenExpired(): self
    {
        return new self(self::PICKUP_TOKEN_EXPIRED, 'QR หมดอายุแล้ว กรุณาสแกน QR ใหม่ที่ร้านเพิ่งเปลี่ยน', 422);
    }

    public static function pickupCodeInvalid(int $attemptsLeft): self
    {
        return new self(
            self::PICKUP_CODE_INVALID,
            'รหัสรับของไม่ถูกต้อง เหลือโอกาสอีก '.$attemptsLeft.' ครั้ง',
            422,
            ['attempts_left' => $attemptsLeft]
        );
    }

    public static function pickupCodeLocked(Carbon $until): self
    {
        return new self(
            self::PICKUP_CODE_LOCKED,
            'กรอกรหัสผิดหลายครั้ง กรุณาลองใหม่หลังเวลา '.$until->copy()->timezone(config('app.timezone') ?: 'Asia/Bangkok')->format('H:i').' น. หรือสแกน QR บนมือถือของร้านแทน',
            429,
            ['locked_until' => $until->toIso8601String()]
        );
    }

    public static function pickupLocationRequired(): self
    {
        return new self(self::LOCATION_REQUIRED, 'ไม่พบตำแหน่งปัจจุบัน กรุณาเปิด GPS แล้วลองใหม่', 422);
    }

    public static function tooFarFromPickup(int $distanceM, int $geofenceM, ?string $hint = null): self
    {
        return new self(
            self::TOO_FAR_FROM_PICKUP,
            'คุณอยู่ห่างร้าน '.number_format($distanceM).' ม. ต้องอยู่ในระยะ '.number_format($geofenceM).' ม. จึงจะสแกนรับของได้'.($hint ? ' · '.$hint : ''),
            422,
            ['distance_m' => $distanceM, 'geofence_m' => $geofenceM]
        );
    }
}
