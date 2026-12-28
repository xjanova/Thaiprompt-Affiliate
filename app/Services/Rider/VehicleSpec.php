<?php

namespace App\Services\Rider;

use App\Models\Rider;
use App\Services\RiderAccountService;
use Closure;
use Illuminate\Validation\Rule;

/**
 * 🛵 แคตตาล็อกข้อมูลรถไรเดอร์ (แหล่งเดียวของเว็บ แอป และหลังบ้าน)
 *
 * ตัวเลือก: ประเภทเครื่องยนต์ → เชื้อเพลิงที่เติมได้ → ช่วงซีซี · รุ่นยอดนิยมช่วยกรอกให้อัตโนมัติ
 * ข้อมูลชุดนี้ใช้คำนวณต้นทุนเที่ยววิ่ง (TripCostService) จึงต้องเลือกจากรายการ ไม่ให้พิมพ์เอง
 */
final class VehicleSpec
{
    /** ค่าที่เปลี่ยนแล้วต้องให้แอดมินอนุมัติ (ยี่ห้อ/สีอย่างเดียวไม่ต้อง) */
    public const GATED = ['vehicle_type', 'vehicle_plate', 'vehicle_engine_type', 'vehicle_engine_cc', 'vehicle_motor_kw', 'vehicle_fuel_type'];

    /** ข้อมูลเครื่องยนต์ (คอลัมน์ใหม่ 2026-12-28) */
    public const ENGINE_FIELDS = ['vehicle_engine_type', 'vehicle_engine_cc', 'vehicle_motor_kw', 'vehicle_fuel_type'];

    public const FIELDS = ['vehicle_type', 'vehicle_plate', 'vehicle_brand', 'vehicle_color', ...self::ENGINE_FIELDS];

    /** ชื่อไทยของแต่ละช่อง (ตารางเทียบคันเดิม/คันใหม่) */
    public const FIELD_LABELS = [
        'vehicle_type' => 'ประเภทรถ',
        'vehicle_plate' => 'ทะเบียนรถ',
        'vehicle_brand' => 'ยี่ห้อ / รุ่น',
        'vehicle_color' => 'สีรถ',
        'vehicle_engine_type' => 'เครื่องยนต์',
        'vehicle_engine_cc' => 'ขนาดเครื่องยนต์',
        'vehicle_motor_kw' => 'กำลังมอเตอร์',
        'vehicle_fuel_type' => 'เชื้อเพลิง',
    ];

    /** @var array<string, array<string, string>> ประเภทรถ → เครื่องยนต์ */
    public const ENGINES = [
        'motorcycle' => [
            'injection' => 'หัวฉีด 4 จังหวะ',
            'carburetor' => 'คาร์บูเรเตอร์ 4 จังหวะ',
            'two_stroke' => '2 จังหวะ',
            'electric' => 'ไฟฟ้า',
        ],
        'car' => [
            'gasoline' => 'เบนซิน',
            'diesel' => 'ดีเซล',
            'hybrid' => 'ไฮบริด',
            'electric' => 'ไฟฟ้า',
        ],
    ];

    public const FUELS = [
        'gasohol_95' => 'แก๊สโซฮอล์ 95',
        'gasohol_91' => 'แก๊สโซฮอล์ 91',
        'gasoline_95' => 'เบนซิน 95',
        'e20' => 'แก๊สโซฮอล์ E20',
        'e85' => 'แก๊สโซฮอล์ E85',
        'diesel' => 'ดีเซล',
        'diesel_b20' => 'ดีเซล B20',
        'lpg' => 'แก๊ส LPG',
        'ngv' => 'แก๊ส NGV',
        'electricity' => 'ไฟฟ้า',
    ];

    /** @var array<string, array<int, string>> เครื่องยนต์ → เชื้อเพลิงที่เติมได้ */
    public const ENGINE_FUELS = [
        'injection' => ['gasohol_95', 'gasohol_91', 'gasoline_95', 'e20', 'e85'],
        'carburetor' => ['gasohol_95', 'gasohol_91', 'gasoline_95'],
        'two_stroke' => ['gasohol_95', 'gasohol_91', 'gasoline_95'],
        'gasoline' => ['gasohol_95', 'gasohol_91', 'gasoline_95', 'e20', 'e85', 'lpg', 'ngv'],
        'diesel' => ['diesel', 'diesel_b20'],
        'hybrid' => ['gasohol_95', 'gasohol_91', 'gasoline_95', 'e20'],
        'electric' => ['electricity'],
    ];

    /** @var array<string, array{0: int, 1: int}> */
    public const CC_RANGE = ['motorcycle' => [49, 2000], 'car' => [600, 7000]];

    /** @var array<string, array{0: float, 1: float}> กำลังมอเตอร์ไฟฟ้า (กิโลวัตต์) */
    public const KW_RANGE = ['motorcycle' => [0.3, 60.0], 'car' => [5.0, 500.0]];

    public const CC_CHOICES = [
        'motorcycle' => [110, 125, 150, 155, 160, 300],
        'car' => [1000, 1200, 1500, 1800, 2000, 2400, 3000],
    ];

    public const COLORS = ['ดำ', 'ขาว', 'แดง', 'น้ำเงิน', 'เทา', 'เงิน', 'เขียว', 'เหลือง', 'ส้ม', 'ชมพู', 'ฟ้า', 'น้ำตาล'];

    /**
     * รุ่นยอดนิยม — เลือกแล้วช่วยกรอกให้ (ไรเดอร์แก้ให้ตรงเล่มทะเบียนได้)
     *
     * @var array<string, array<int, array{0: string, 1: string, 2: int}>> [ชื่อรุ่น, เครื่องยนต์, ซีซี]
     */
    private const MODELS = [
        'motorcycle' => [
            ['Honda Wave110i', 'injection', 110],
            ['Honda Wave125i', 'injection', 125],
            ['Honda Scoopy', 'injection', 110],
            ['Honda Click125i', 'injection', 125],
            ['Honda Click160', 'injection', 160],
            ['Honda PCX160', 'injection', 160],
            ['Honda ADV160', 'injection', 160],
            ['Honda Forza350', 'injection', 330],
            ['Yamaha Finn', 'injection', 115],
            ['Yamaha Fino', 'injection', 125],
            ['Yamaha Grand Filano', 'injection', 125],
            ['Yamaha Fazzio', 'injection', 125],
            ['Yamaha Aerox', 'injection', 155],
            ['Yamaha NMAX', 'injection', 155],
            ['Yamaha XMAX', 'injection', 300],
        ],
        'car' => [
            ['Toyota Yaris Ativ', 'gasoline', 1200],
            ['Toyota Vios', 'gasoline', 1500],
            ['Toyota Hilux Revo 2.4', 'diesel', 2400],
            ['Honda City 1.0 Turbo', 'gasoline', 1000],
            ['Honda Jazz', 'gasoline', 1500],
            ['Nissan Almera 1.0 Turbo', 'gasoline', 1000],
            ['Mazda 2 1.3', 'gasoline', 1300],
            ['Suzuki Swift', 'gasoline', 1200],
            ['Isuzu D-Max 1.9', 'diesel', 1900],
            ['Ford Ranger 2.0', 'diesel', 2000],
        ],
    ];

    /** ทะเบียนไทย: 1กก 1234 · กก 1234 · 70-1234 (ต่อท้ายจังหวัดได้) */
    private const PLATE_REGEX = '/^(\d{0,2}[ก-ฮ]{1,3}|\d{2,3})[\s\-]?\d{1,4}(\s*[ก-๙][ก-๙.\s]*)?$/u';

    public static function isMotor(?string $vehicleType): bool
    {
        return isset(self::ENGINES[$vehicleType ?? '']);
    }

    /**
     * กฎตรวจข้อมูลเครื่องยนต์
     *
     * แอปรุ่นเก่าไม่ส่งช่องเหล่านี้ → ผ่านได้ (ใช้ค่าเดิม) · ฟอร์มใหม่ส่ง vehicle_specs=1 → บังคับกรอกครบ
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function rules(array $input): array
    {
        $type = is_string($input['vehicle_type'] ?? null) ? $input['vehicle_type'] : '';
        $engine = is_string($input['vehicle_engine_type'] ?? null) ? $input['vehicle_engine_type'] : '';

        // เดินเท้า/จักรยาน ไม่มีเครื่องยนต์ — ค่าที่ติดมาจากฟอร์มถูกตัดทิ้งใน normalize()
        if (! self::isMotor($type)) {
            return [];
        }

        $strict = filter_var($input['vehicle_specs'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $need = $strict ? 'required' : 'nullable';
        $electric = $engine === 'electric';

        $rules = [
            'vehicle_engine_type' => [$need, 'string', Rule::in(array_keys(self::ENGINES[$type]))],
            'vehicle_fuel_type' => [$need, 'string', Rule::in(self::ENGINE_FUELS[$engine] ?? array_keys(self::FUELS))],
            'vehicle_engine_cc' => $electric ? ['nullable'] : [$need, 'integer', 'between:'.implode(',', self::CC_RANGE[$type])],
            'vehicle_motor_kw' => $electric ? [$need, 'numeric', 'between:'.implode(',', self::KW_RANGE[$type])] : ['nullable'],
        ];

        if ($strict) {
            $rules['vehicle_plate'] = ['required', 'string', 'max:20', self::plateRule()];
        }

        return $rules;
    }

    private static function plateRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! preg_match(self::PLATE_REGEX, trim($value))) {
                $fail('ทะเบียนรถไม่ถูกต้อง เช่น 1กก 1234 หรือ กก 1234');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'vehicle_plate.required' => 'กรุณากรอกทะเบียนรถ',
            'vehicle_engine_type.required' => 'กรุณาเลือกประเภทเครื่องยนต์',
            'vehicle_engine_type.in' => 'ประเภทเครื่องยนต์ไม่ตรงกับประเภทรถ',
            'vehicle_fuel_type.required' => 'กรุณาเลือกเชื้อเพลิงที่เติม',
            'vehicle_fuel_type.in' => 'เชื้อเพลิงไม่ตรงกับประเภทเครื่องยนต์',
            'vehicle_engine_cc.required' => 'กรุณากรอกขนาดเครื่องยนต์ (ซีซี)',
            'vehicle_engine_cc.integer' => 'ขนาดเครื่องยนต์ต้องเป็นตัวเลขเต็ม',
            'vehicle_engine_cc.between' => 'ขนาดเครื่องยนต์ต้องอยู่ระหว่าง :min ถึง :max ซีซี',
            'vehicle_motor_kw.required' => 'กรุณากรอกกำลังมอเตอร์ (กิโลวัตต์)',
            'vehicle_motor_kw.numeric' => 'กำลังมอเตอร์ต้องเป็นตัวเลข',
            'vehicle_motor_kw.between' => 'กำลังมอเตอร์ต้องอยู่ระหว่าง :min ถึง :max กิโลวัตต์',
        ];
    }

    /**
     * ข้อมูลรถปัจจุบันของไรเดอร์ (ชนิดค่าเดียวกับ normalize เพื่อเทียบกันได้)
     *
     * @return array<string, mixed>
     */
    public static function fromRider(Rider $rider): array
    {
        return self::cast($rider->only(self::FIELDS));
    }

    /**
     * ข้อมูลรถจากฟอร์ม → พร้อมบันทึก
     *
     * ไม่ส่งข้อมูลเครื่องยนต์มาเลย (แอปรุ่นเก่า): รถประเภทเดิม = คงค่าเดิม · เปลี่ยนประเภท = ว่างไว้ให้กรอกใหม่
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, ?Rider $rider = null): array
    {
        $current = $rider ? self::fromRider($rider) : array_fill_keys(self::FIELDS, null);
        $type = $data['vehicle_type'] ?? $current['vehicle_type'];

        $out = ['vehicle_type' => $type];
        foreach (['vehicle_plate', 'vehicle_brand', 'vehicle_color'] as $field) {
            $out[$field] = $data[$field] ?? null;
        }

        $sent = array_intersect_key($data, array_flip(self::ENGINE_FIELDS)) !== [];
        foreach (self::ENGINE_FIELDS as $field) {
            $out[$field] = $sent
                ? ($data[$field] ?? null)
                : ($type === $current['vehicle_type'] ? $current[$field] : null);
        }

        return self::cast($out);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function cast(array $values): array
    {
        $text = function (mixed $v): ?string {
            $v = is_scalar($v) ? trim((string) preg_replace('/\s+/u', ' ', (string) $v)) : '';

            return $v === '' ? null : $v;
        };
        $number = fn (mixed $v) => is_numeric($v) && (float) $v > 0 ? (float) $v : null;

        $type = $text($values['vehicle_type'] ?? null);
        $motor = self::isMotor($type);
        $engine = $motor ? $text($values['vehicle_engine_type'] ?? null) : null;
        $cc = $motor && $engine !== 'electric' ? $number($values['vehicle_engine_cc'] ?? null) : null;
        $kw = $engine === 'electric' ? $number($values['vehicle_motor_kw'] ?? null) : null;

        return [
            'vehicle_type' => $type,
            'vehicle_plate' => $text($values['vehicle_plate'] ?? null),
            'vehicle_brand' => $text($values['vehicle_brand'] ?? null),
            'vehicle_color' => $text($values['vehicle_color'] ?? null),
            'vehicle_engine_type' => $engine,
            'vehicle_engine_cc' => $cc === null ? null : (int) $cc,
            'vehicle_motor_kw' => $kw === null ? null : round($kw, 2),
            'vehicle_fuel_type' => $motor ? $text($values['vehicle_fuel_type'] ?? null) : null,
        ];
    }

    /**
     * ช่องที่ต้องอนุมัติซึ่งต่างจากเดิม (ทะเบียนเทียบแบบไม่สนช่องว่าง/ขีด)
     *
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @return array<int, string>
     */
    public static function gatedChanges(array $from, array $to): array
    {
        $comparable = fn (string $field, mixed $v) => $field === 'vehicle_plate'
            ? preg_replace('/[\s\-]+/u', '', (string) $v)
            : (is_float($v) ? number_format($v, 2, '.', '') : (string) $v);

        return array_values(array_filter(
            self::GATED,
            fn (string $f) => $comparable($f, $from[$f] ?? null) !== $comparable($f, $to[$f] ?? null)
        ));
    }

    /**
     * ข้อความไทยของค่าในแต่ละช่อง (null = ไม่มีข้อมูล)
     */
    public static function valueText(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'vehicle_type' => RiderAccountService::VEHICLE_TYPES[$value] ?? (string) $value,
            'vehicle_engine_type' => self::ENGINES['motorcycle'][$value] ?? self::ENGINES['car'][$value] ?? (string) $value,
            'vehicle_fuel_type' => self::FUELS[$value] ?? (string) $value,
            'vehicle_engine_cc' => number_format((int) $value).' ซีซี',
            'vehicle_motor_kw' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.').' กิโลวัตต์',
            default => (string) $value,
        };
    }

    /**
     * สรุปเครื่องยนต์บรรทัดเดียว เช่น "หัวฉีด 4 จังหวะ · 125 ซีซี · แก๊สโซฮอล์ 95"
     *
     * @param  array<string, mixed>  $spec
     */
    public static function engineText(array $spec): ?string
    {
        $parts = array_filter(array_map(
            fn (string $f) => self::valueText($f, $spec[$f] ?? null),
            ['vehicle_engine_type', 'vehicle_engine_cc', 'vehicle_motor_kw', 'vehicle_fuel_type']
        ));

        // รถไฟฟ้า: "ไฟฟ้า · 3 กิโลวัตต์ · ไฟฟ้า" ซ้ำคำ
        $parts = array_values(array_unique($parts));

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** ข้อมูลเครื่องยนต์ครบพอให้คำนวณหรือยัง (จักรยาน/เดินเท้า = ครบเสมอ) */
    public static function isComplete(array $spec): bool
    {
        if (! self::isMotor($spec['vehicle_type'] ?? null)) {
            return true;
        }

        $size = ($spec['vehicle_engine_type'] ?? null) === 'electric' ? 'vehicle_motor_kw' : 'vehicle_engine_cc';

        return ! empty($spec['vehicle_engine_type']) && ! empty($spec['vehicle_fuel_type']) && ! empty($spec[$size]);
    }

    /**
     * ตัวเลือกทั้งหมดสำหรับฟอร์มเว็บ/แอป
     *
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        $pairs = fn (array $map) => array_map(
            fn ($value, $label) => ['value' => (string) $value, 'label' => $label],
            array_keys($map),
            array_values($map)
        );

        $types = [];
        foreach (RiderAccountService::VEHICLE_TYPES as $type => $label) {
            $motor = self::isMotor($type);
            $types[$type] = [
                'label' => $label,
                'motor' => $motor,
                'engines' => $motor ? array_map(fn (array $engine) => $engine + [
                    'fuels' => $pairs(array_intersect_key(self::FUELS, array_flip(self::ENGINE_FUELS[$engine['value']]))),
                ], $pairs(self::ENGINES[$type])) : [],
                'cc_range' => self::CC_RANGE[$type] ?? null,
                'kw_range' => self::KW_RANGE[$type] ?? null,
                'cc_choices' => self::CC_CHOICES[$type] ?? [],
                'models' => array_map(fn (array $m) => [
                    'name' => $m[0],
                    'engine_type' => $m[1],
                    'engine_cc' => $m[2],
                    'fuel_type' => $m[1] === 'diesel' ? 'diesel' : 'gasohol_95',
                ], self::MODELS[$type] ?? []),
            ];
        }

        return ['types' => $types, 'colors' => self::COLORS];
    }
}
