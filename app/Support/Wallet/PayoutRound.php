<?php

namespace App\Support\Wallet;

use App\Models\Wallet;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * รอบโอนเงินถอนของแต่ละกระเป๋า (เจ้าของสั่ง 2026-12-25)
 *
 *  - ส่วนตัว: วันที่ 15 และ 30 (เดือนที่ไม่มีวันที่ 30 = วันสุดท้ายของเดือน)
 *  - ไรเดอร์: ทุกวันศุกร์
 *  - ร้านค้าทั้งสองแบบ (ตลาดไทยพร้อม / e-commerce): ทุกวันอาทิตย์ อังคาร พฤหัสบดี เสาร์
 *
 * ปิดรับคำขอของแต่ละรอบเวลาเที่ยงคืนก่อนวันโอน: ขอในวันโอน = ได้รอบถัดไป
 */
final class PayoutRound
{
    private const PERSONAL_DAYS = [15, 30];

    private const SHOP_WEEKDAYS = [Carbon::SUNDAY, Carbon::TUESDAY, Carbon::THURSDAY, Carbon::SATURDAY];

    /** วันในสัปดาห์แบบ Carbon (0 = อาทิตย์) */
    private const WEEKDAYS = [
        Wallet::TYPE_RIDER => [Carbon::FRIDAY],
        Wallet::TYPE_MARKET => self::SHOP_WEEKDAYS,
        Wallet::TYPE_SHOP => self::SHOP_WEEKDAYS,
    ];

    private const TEXTS = [
        Wallet::TYPE_PERSONAL => 'วันที่ 15 และ 30 ของทุกเดือน',
        Wallet::TYPE_RIDER => 'ทุกวันศุกร์',
        Wallet::TYPE_MARKET => 'ทุกวันอาทิตย์ อังคาร พฤหัสบดี และเสาร์',
        Wallet::TYPE_SHOP => 'ทุกวันอาทิตย์ อังคาร พฤหัสบดี และเสาร์',
    ];

    public const CUTOFF_TEXT = 'ส่งคำขอก่อนเที่ยงคืนของวันก่อนวันโอน ถ้าขอในวันโอนจะได้รอบถัดไป';

    /**
     * วันโอนรอบถัดไปของคำขอที่ส่งตอนนี้ (หลังวันนี้เสมอ)
     */
    public static function next(string $walletType, ?CarbonInterface $at = null): Carbon
    {
        $day = Carbon::instance($at ?? now())->timezone(config('app.timezone'))->startOfDay();

        do {
            $day->addDay();
        } while (! self::isPayoutDay($walletType, $day));

        return $day;
    }

    /**
     * ต้นรอบปัจจุบัน = วันโอนล่าสุดที่ผ่านมาหรือวันนี้ (คำขอตั้งแต่วันนั้นนับเป็นรอบถัดไป)
     */
    public static function start(string $walletType, ?CarbonInterface $at = null): Carbon
    {
        $day = Carbon::instance($at ?? now())->timezone(config('app.timezone'))->startOfDay();

        while (! self::isPayoutDay($walletType, $day)) {
            $day->subDay();
        }

        return $day;
    }

    public static function isPayoutDay(string $walletType, CarbonInterface $day): bool
    {
        if (isset(self::WEEKDAYS[$walletType])) {
            return in_array($day->dayOfWeek, self::WEEKDAYS[$walletType], true);
        }

        return in_array($day->day, array_map(fn (int $d) => min($d, $day->daysInMonth), self::PERSONAL_DAYS), true);
    }

    /**
     * วันโอนของกระเป๋านี้เป็นข้อความ
     */
    public static function text(string $walletType): string
    {
        return self::TEXTS[$walletType] ?? self::TEXTS[Wallet::TYPE_PERSONAL];
    }

    /**
     * รอบโอนของทุกกระเป๋าในบรรทัดเดียว (หน้าคู่มือที่ไม่รู้ว่าผู้อ่านใช้กระเป๋าไหน)
     */
    public static function summary(): string
    {
        return implode(' · ', array_map(fn (string $type) => Wallet::typeLabel($type).' '.self::text($type), Wallet::TYPES));
    }

    /**
     * วันโอนแบบเต็ม เช่น "วันศุกร์ที่ 1 มกราคม 2570"
     */
    public static function dateText(CarbonInterface $day): string
    {
        $day = Carbon::instance($day)->locale('th');

        return $day->translatedFormat('วันlที่ j F ').($day->year + 543);
    }
}
