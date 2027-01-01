<?php

namespace App\Services\Rider;

use App\Models\Rider;
use App\Services\DeliveryFeeCalculator;
use App\Services\RiderAccountService;
use App\Services\Shop\ExpressDeliveryService;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;
use Illuminate\Support\Carbon;

/**
 * 🧮 ข้อมูลของหน้า "ลองคิดค่าส่ง" ในแผงไรเดอร์ (user.rider.fee-simulator)
 *
 * ไม่มีสูตรของตัวเอง: คิดค่าส่งทุก 0.1 กม. ค่าเพิ่มทุกชั่วโมง ค่าของหนักทุกครึ่งกิโล และค่าเชื้อเพลิงของรถทุกแบบ
 * ด้วยฟังก์ชันเดียวกับที่ใช้คิดเงินจริง แล้วส่งเป็นตารางให้หน้าเว็บหยิบใช้ตอนเลื่อน
 * → แอดมินแก้ค่าตั้งหรือสูตรเปลี่ยน หน้านี้เปลี่ยนตามเอง
 */
class RiderFeeSimulator
{
    /** แบ่งระยะเป็นช่องละกี่ส่วนต่อ 1 กม. */
    public const STEPS_PER_KM = 10;

    /** แบ่งน้ำหนักเป็นช่องละกี่ส่วนต่อ 1 กก. */
    private const STEPS_PER_KG = 2;

    /** ให้ลองน้ำหนักเกินเพดานได้กี่ กก. (ดูคำเตือนของหนักเกิน) */
    private const OVERWEIGHT_ROOM_KG = 5;

    /** กำลังมอเตอร์ไฟฟ้าที่ให้เลือก (กิโลวัตต์) */
    private const KW_CHOICES = ['motorcycle' => [3.0, 6.0], 'car' => [100.0]];

    /** รถตั้งต้นเมื่อไรเดอร์ยังไม่ได้กรอกข้อมูลเครื่องยนต์: เครื่องยนต์ · ขนาด · เชื้อเพลิง */
    private const DEFAULT_ENGINE = [
        'motorcycle' => ['injection', '125', 'gasohol_95'],
        'car' => ['gasoline', '1200', 'gasohol_95'],
    ];

    public function __construct(
        private readonly DeliveryFeeCalculator $fees,
        private readonly RiderDepositService $deposits,
        private readonly WithdrawalTaxService $taxes,
        private readonly FuelPriceService $fuelPrices,
        private readonly ExpressDeliveryService $express,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(?Rider $rider): array
    {
        $f = fn (string $key): float => $this->fees->floatSetting('rider.'.$key);
        $spec = $rider ? VehicleSpec::fromRider($rider) : [];

        return [
            'steps_per_km' => self::STEPS_PER_KM,
            'max_km' => $this->maxKm(),
            'fee' => [
                'base' => round(max(0.0, $f('base_fee')), 2),
                'free_km' => max(0.0, $f('free_km')),
                'per_km' => max(0.0, $f('per_km_fee')),
                'min' => max(0.0, $f('min_fee')),
                'share' => min(100.0, max(0.0, $f('rider_share_percent'))),
                'speed' => max(5.0, $f('avg_speed_kmh')),
            ],
            'quotes' => $this->quotes(),
            'hours' => $this->hours(),
            'now_hour' => (int) now(DeliveryFeeCalculator::TIMEZONE)->format('G'),
            'surcharge' => [
                'night' => max(0.0, $f('night_surcharge')),
                'night_start' => $this->fees->intSetting('rider.night_start_hour'),
                'night_end' => $this->fees->intSetting('rider.night_end_hour'),
                'peak' => max(0.0, $f('peak_surcharge')),
                'peak_hours' => DeliveryFeeCalculator::PEAK_HOURS,
            ],
            'weight' => $this->weights(),
            'max_bonus' => $this->fees->maxOrderBonus(),
            'deposit' => $this->deposit($rider),
            'tax_percent' => (float) (($this->taxes->rates() ?? [])[WalletIncomeSource::RIDER] ?? 0.0),
            'approach_max_km' => max(1.0, $f('max_offer_radius_km')),
            'vehicles' => $this->vehicles($spec),
            'mine' => $this->ownVehicle($spec),
            'trial' => [
                'enabled' => $this->fees->boolSetting('rider.trip_cost_enabled'),
                'free_minutes' => max(0.0, $f('trip_traffic_free_minutes')),
                'rate' => max(0.0, $f('trip_traffic_rate')),
            ],
        ];
    }

    /**
     * ข้อมูลที่แสดงเป็นข้อความอย่างเดียว (ไม่ใช้คำนวณในหน้าเว็บ)
     *
     * @return array<string, mixed>
     */
    public function facts(): array
    {
        $f = fn (string $key): float => $this->fees->floatSetting('rider.'.$key);

        $fuels = [];
        foreach (VehicleSpec::FUELS as $fuel => $label) {
            $fuels[] = [
                'label' => $label,
                'price' => $f('fuel_price_'.$fuel),
                'unit' => match ($fuel) {
                    'electricity' => 'บาท/หน่วย',
                    'ngv' => 'บาท/กก.',
                    default => 'บาท/ลิตร',
                },
                'auto' => in_array($fuel, FuelPriceService::AUTO_FUELS, true),
            ];
        }

        return [
            'fuels' => $fuels,
            'fuel_status' => $this->fuelPrices->status(),
            'road_factor' => max(1.0, $f('road_factor')),
            'express_note' => $this->express->priceNote(),
            'errand' => [
                'enabled' => $this->fees->boolSetting('rider.errand_enabled'),
                'min_fee' => $f('errand_min_fee'),
                'detour_free_km' => $f('errand_detour_free_km'),
                'detour_per_km' => $f('errand_detour_per_km'),
            ],
        ];
    }

    /** ระยะไกลสุดที่เรียกไรเดอร์ได้ (กม.) ปัดลงให้ตรงช่องของตาราง */
    private function maxKm(): float
    {
        return max(1, (int) floor(round($this->fees->maxDistanceKm() * self::STEPS_PER_KM, 4))) / self::STEPS_PER_KM;
    }

    /**
     * ช่องที่ i = ระยะ i/STEPS_PER_KM กม. → [ค่าส่งเต็มก่อนค่าเพิ่มตามเวลา, นาทีวิ่งส่งรวมรับของ]
     *
     * @return array<int, array{0: float, 1: int}>
     */
    private function quotes(): array
    {
        return array_map(function (int $i): array {
            $quote = $this->fees->quoteForDistance($i / self::STEPS_PER_KM);

            return [$quote['total_fee'], $quote['estimated_duration_minutes']];
        }, range(0, (int) round($this->maxKm() * self::STEPS_PER_KM)));
    }

    /**
     * ค่าเพิ่มของแต่ละชั่วโมง (0–23 เวลาไทย)
     *
     * @return array<int, array{extra: float, night: bool, peak: bool}>
     */
    private function hours(): array
    {
        return array_map(fn (int $hour): array => [
            'extra' => $this->fees->surchargeAt(Carbon::today(DeliveryFeeCalculator::TIMEZONE)->setTime($hour, 0)),
            'night' => $this->fees->isNightHour($hour),
            'peak' => DeliveryFeeCalculator::isPeakHour($hour),
        ], range(0, 23));
    }

    /**
     * กติกาของหนัก: rows ช่องที่ i = น้ำหนัก i/per_kg_steps กก. → [โบนัสขั้นต่ำที่ร้านต้องจ่าย, กก.ที่เกิน, เกินเพดานไหม]
     *
     * @return array<string, mixed>
     */
    private function weights(): array
    {
        $rule = $this->fees->weightRule(null);
        $max = (int) ceil($rule['max_kg']) + self::OVERWEIGHT_ROOM_KG;

        return [
            'steps' => self::STEPS_PER_KG,
            'max_input' => $max,
            'free_kg' => $rule['free_kg'],
            'per_kg' => $rule['per_kg'],
            'max_kg' => $rule['max_kg'],
            'rows' => array_map(function (int $i): array {
                $row = $this->fees->weightRule($i / self::STEPS_PER_KG);

                return [$row['required_bonus'], $row['extra_kg'], $row['is_overweight']];
            }, range(0, $max * self::STEPS_PER_KG)),
        ];
    }

    /**
     * เงินประกันหักต่อบิล — null = ปิดอยู่ หรือไรเดอร์คนนี้วางครบ/คืนไปแล้ว
     *
     * @return array{per_bill: float, max: float, remaining: float, target: float}|null
     */
    private function deposit(?Rider $rider): ?array
    {
        $summary = $this->deposits->summary($rider ?? new Rider);

        if (! $summary['installment']['enabled'] || $summary['complete'] || $summary['remaining'] <= 0 || $rider?->deposit_status === 'refunded') {
            return null;
        }

        return [
            'per_bill' => min((float) ($summary['per_bill'] ?? 0), $summary['remaining']),
            'max' => min((float) $summary['installment']['max_per_bill'], $summary['remaining']),
            'remaining' => $summary['remaining'],
            'target' => $summary['target'],
        ];
    }

    /**
     * รถทุกแบบ: ชนิด → เครื่องยนต์ → ขนาด/เชื้อเพลิงที่เลือกได้ + ค่าเชื้อเพลิงต่อ กม.
     *
     * costs["ขนาด|เชื้อเพลิง"] = [บาท/กม., ส่วนที่แพงกว่ารถอ้างอิง บาท/กม., อัตราสิ้นเปลือง, ราคาเชื้อเพลิง]
     *
     * @param  array<string, mixed>  $own
     * @return array<string, array<string, mixed>>
     */
    private function vehicles(array $own): array
    {
        $out = [];
        foreach (RiderAccountService::VEHICLE_TYPES as $type => $label) {
            $engines = [];
            foreach (VehicleSpec::ENGINES[$type] ?? [] as $engine => $engineLabel) {
                $electric = $engine === 'electric';
                $sizeField = $electric ? 'vehicle_motor_kw' : 'vehicle_engine_cc';
                $sizes = $electric ? self::KW_CHOICES[$type] : VehicleSpec::CC_CHOICES[$type];

                // ขนาดเครื่องของรถไรเดอร์เองอาจไม่อยู่ในรายการยอดนิยม
                if (($own['vehicle_type'] ?? null) === $type && ($own['vehicle_engine_type'] ?? null) === $engine && ! empty($own[$sizeField])) {
                    $sizes[] = $own[$sizeField];
                    $sizes = array_values(array_unique($sizes));
                    sort($sizes);
                }

                $costs = [];
                foreach ($sizes as $size) {
                    foreach (VehicleSpec::ENGINE_FUELS[$engine] as $fuel) {
                        $spec = ['vehicle_type' => $type, 'vehicle_engine_type' => $engine, $sizeField => $size, 'vehicle_fuel_type' => $fuel];
                        $costs[$size.'|'.$fuel] = [
                            round((float) VehicleRunningCost::perKm($spec, $this->fees), 4),
                            round(VehicleRunningCost::extraPerKm($spec, $this->fees), 4),
                            round($electric ? VehicleRunningCost::kwhPerKm($spec) : VehicleRunningCost::kmPerLitre($spec), 2),
                            $this->fees->floatSetting('rider.fuel_price_'.$fuel),
                        ];
                    }
                }

                $engines[$engine] = [
                    'label' => $engineLabel,
                    'electric' => $electric,
                    'sizes' => array_map(fn ($size) => ['value' => (string) $size, 'label' => VehicleSpec::valueText($sizeField, $size)], $sizes),
                    'fuels' => array_map(fn ($fuel) => ['value' => $fuel, 'label' => VehicleSpec::FUELS[$fuel]], VehicleSpec::ENGINE_FUELS[$engine]),
                    'costs' => $costs,
                ];
            }

            [$engine, $size, $fuel] = self::DEFAULT_ENGINE[$type] ?? ['', '', ''];
            $out[$type] = ['label' => $label, 'motor' => $engines !== [], 'engines' => $engines, 'default' => compact('engine', 'size', 'fuel')];
        }

        return $out;
    }

    /**
     * รถที่ไรเดอร์ลงทะเบียนไว้ — null = ยังไม่ได้เลือกรถหรือข้อมูลเครื่องยนต์ไม่ครบ (หน้าเว็บใช้รถตั้งต้น)
     *
     * @param  array<string, mixed>  $spec
     * @return array{type: string, engine: string, size: string, fuel: string}|null
     */
    private function ownVehicle(array $spec): ?array
    {
        $type = $spec['vehicle_type'] ?? null;
        if (! isset(RiderAccountService::VEHICLE_TYPES[$type ?? '']) || ! VehicleSpec::isComplete($spec)) {
            return null;
        }

        $engine = (string) $spec['vehicle_engine_type'];
        $fuel = (string) $spec['vehicle_fuel_type'];
        if (VehicleSpec::isMotor($type) && ! in_array($fuel, VehicleSpec::ENGINE_FUELS[$engine] ?? [], true)) {
            return null;
        }

        return [
            'type' => $type,
            'engine' => $engine,
            'size' => (string) ($engine === 'electric' ? $spec['vehicle_motor_kw'] : $spec['vehicle_engine_cc']),
            'fuel' => $fuel,
        ];
    }
}
