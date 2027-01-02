<?php

namespace App\Services\Rider;

use App\Services\DeliveryFeeCalculator;

/**
 * ⛽ ค่าเชื้อเพลิงต่อกิโลเมตรของรถแต่ละแบบ (ประเภทเครื่อง × ขนาด × เชื้อเพลิง × ราคาปัจจุบัน)
 *
 * อัตราสิ้นเปลืองเป็นค่าประมาณการวิ่งในเมือง ไม่ใช่ค่าจากโรงงาน — ใช้เทียบรถต่างขนาดกัน ไม่ใช่ใบเสร็จจริง
 */
final class VehicleRunningCost
{
    /** รถอ้างอิงที่ค่าวิ่งปกติครอบคลุมอยู่แล้ว: มอเตอร์ไซค์หัวฉีด 125 ซีซี เติมแก๊สโซฮอล์ 95 */
    private const BASELINE = [
        'vehicle_type' => 'motorcycle',
        'vehicle_engine_type' => 'injection',
        'vehicle_engine_cc' => 125,
        'vehicle_fuel_type' => 'gasohol_95',
    ];

    /** @var array<string, array<int, float>> ซีซีไม่เกิน → กม./ลิตร (เบนซิน/แก๊สโซฮอล์ 95) */
    private const KM_PER_LITRE = [
        'motorcycle' => [115 => 55.0, 130 => 48.0, 165 => 42.0, 260 => 32.0, 420 => 26.0, 700 => 21.0, PHP_INT_MAX => 17.0],
        'car' => [1050 => 16.0, 1300 => 15.0, 1600 => 13.0, 1850 => 11.5, 2050 => 10.5, 2600 => 9.0, 3100 => 8.0, PHP_INT_MAX => 6.5],
        'diesel' => [1600 => 17.0, 2050 => 13.0, 2600 => 11.5, 3100 => 10.0, PHP_INT_MAX => 8.0],
    ];

    /** ตัวคูณตามประเภทเครื่อง */
    private const ENGINE_FACTOR = ['carburetor' => 0.85, 'two_stroke' => 0.6, 'hybrid' => 1.5];

    /** ตัวคูณตามเชื้อเพลิง (พลังงานต่อลิตรต่างกัน · NGV คิดต่อ กก.) */
    private const FUEL_FACTOR = ['gasoline_95' => 1.03, 'e20' => 0.97, 'e85' => 0.75, 'diesel_b20' => 0.98, 'lpg' => 0.78, 'ngv' => 1.15];

    /**
     * บาทต่อกิโลเมตร — null = ข้อมูลรถไม่ครบ · 0 = ไม่ใช้เชื้อเพลิง
     *
     * @param  array<string, mixed>  $spec
     */
    public static function perKm(array $spec, DeliveryFeeCalculator $config): ?float
    {
        $type = $spec['vehicle_type'] ?? null;
        if (! VehicleSpec::isMotor($type)) {
            return 0.0;
        }
        if (! VehicleSpec::isComplete($spec)) {
            return null;
        }

        $fuel = (string) $spec['vehicle_fuel_type'];
        $price = array_key_exists($fuel, VehicleSpec::FUELS) ? $config->floatSetting('rider.fuel_price_'.$fuel) : 0.0;
        $engine = (string) $spec['vehicle_engine_type'];

        if ($engine === 'electric') {
            return $price * self::kwhPerKm($spec);
        }

        return $price / self::kmPerLitre($spec);
    }

    /**
     * หน่วยไฟฟ้าต่อกิโลเมตร: มอเตอร์ไซค์เล็ก 0.03 · ใหญ่ 0.05 · รถยนต์ 0.16
     *
     * @param  array<string, mixed>  $spec
     */
    public static function kwhPerKm(array $spec): float
    {
        return $spec['vehicle_type'] === 'car' ? 0.16 : ((float) $spec['vehicle_motor_kw'] <= 4 ? 0.03 : 0.05);
    }

    /**
     * กิโลเมตรต่อลิตร (NGV ต่อ กก.) รวมตัวคูณของเครื่องและเชื้อเพลิงแล้ว — ใช้กับรถที่ข้อมูลครบเท่านั้น
     *
     * @param  array<string, mixed>  $spec
     */
    public static function kmPerLitre(array $spec): float
    {
        $type = (string) $spec['vehicle_type'];
        $engine = (string) $spec['vehicle_engine_type'];
        $fuel = (string) $spec['vehicle_fuel_type'];

        $kmPerLitre = 1.0;
        foreach (self::KM_PER_LITRE[$engine === 'diesel' ? 'diesel' : $type] as $maxCc => $value) {
            if ((int) $spec['vehicle_engine_cc'] <= $maxCc) {
                $kmPerLitre = $value;
                break;
            }
        }

        return $kmPerLitre * (self::ENGINE_FACTOR[$engine] ?? 1.0) * (self::FUEL_FACTOR[$fuel] ?? 1.0);
    }

    /** ส่วนที่แพงกว่ารถอ้างอิง (บาท/กม.) — ประหยัดกว่าไม่ถูกหัก */
    public static function extraPerKm(array $spec, DeliveryFeeCalculator $config): float
    {
        $cost = self::perKm($spec, $config);

        return $cost === null ? 0.0 : max(0.0, $cost - (float) self::perKm(self::BASELINE, $config));
    }
}
