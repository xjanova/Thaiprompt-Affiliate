<?php

namespace App\Services;

/**
 * หาชื่อจังหวัด/อำเภอในข้อความภาษาไทยที่คนพิมพ์เอง เช่น "อยากดูแลแถวแม่ริม เชียงใหม่"
 *
 * ภาษาไทยไม่เว้นวรรคระหว่างคำ จึงเทียบชื่อยาวก่อนชื่อสั้น และชื่อที่ซ้ำกับคำพูดทั่วไป
 * (ลอง สอง พล ปาย ท่าเรือ เลย …) ต้องมีคำอย่าง อำเภอ/เขต/ดูแล นำหน้า หรือมีจังหวัดของตัวเองต่อท้าย จึงนับว่าเป็นชื่อสถานที่
 * ไม่รู้แน่ = ไม่เดา · ชื่อซ้ำหลายจังหวัด (เฉลิมพระเกียรติ จอมทอง) = คืนตัวเลือกให้ถามต่อ
 */
class ThaiPlaceFinder
{
    /** ชื่อที่ยาวเกิน 4 ตัวอักษรแต่ยังเป็นคำพูดทั่วไป */
    private const COMMON_WORDS = [
        'ท่าเรือ', 'สมเด็จ', 'ปราสาท', 'สังคม', 'มหาราช', 'มะขาม', 'สีชมพู', 'พิชัย', 'โชคชัย', 'แสวงหา',
        'บ้านนา', 'บ้านไร่', 'อุทัย', 'วัฒนา', 'พร้าว', 'แม่สาย', 'ศรีนคร',
    ];

    /** คำที่ใช้ในประโยคบ่อยมาก แค่เว้นวรรคหน้าหลังยังไม่พอ */
    private const FUNCTION_WORDS = ['ลอง', 'สอง', 'คง', 'พล', 'สนม'];

    private const LEAD = '/(?:อำเภอ|เขต|ดูแล|จอง|ที่|แถว|ไป|อยู่|ใน|เลือก|เอา|โซน|กับ|และ|หรือ)$/u';

    private const TAIL = '/^(?:ให้|หน่อย|ครับ|ค่ะ|คะ|คับ|จ้า|นะ|ได้|ไหม|มั้ย|ว่าง|เลย|ด้วย|ยัง|มี|และ|กับ|ใคร|จังหวัด)/u';

    /** คำสุภาพท้ายประโยค — "เลยค่ะ" ตอบคำถามว่าจังหวัดไหน = จังหวัดเลย */
    private const POLITE_END = '/(?:ครับผม|ครับ|คับ|ค่ะ|คะ|ค่า|จ้า|จ้ะ|นะ|น้า)+$/u';

    /** @var array<string, array{amphoes: array<int, string>, province: ?string}>|null ชื่อ → รหัส เรียงจากยาวไปสั้น */
    private ?array $names = null;

    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ThaiAmphoeLocator $locator,
    ) {}

    /**
     * สถานที่ทั้งหมดที่เจอ เรียงตามลำดับในข้อความ
     *
     * rest = ข้อความที่เหลือเมื่อตัดชื่อสถานที่และคำบอกประเภท (อำเภอ/เขต/จังหวัด) ออกแล้ว
     *
     * @return array{amphoes: array<int, string>, provinces: array<int, string>, ambiguous: array{name: string, codes: array<int, string>}|null, rest: string}
     */
    public function find(string $text): array
    {
        [$text, $gaps] = $this->squash($text);
        $work = $text;
        $hits = [];

        foreach ($this->names() as $name => $place) {
            for ($from = 0; ($at = strpos($work, $name, $from)) !== false; $from = $at + 1) {
                $end = $at + strlen($name);
                if (! $this->isWholeName($text, $at, $end) || ! $this->isPlace($name, $place, $text, $gaps, $at, $end)) {
                    continue;
                }

                $asAmphoe = $place['province'] === null || str_ends_with(substr($text, 0, $at), 'อำเภอ');
                $hits[$at] = $asAmphoe && $place['amphoes'] !== []
                    ? ['name' => $name, 'amphoes' => $place['amphoes'], 'end' => $end]
                    : ['name' => $name, 'province' => $place['province'], 'end' => $end];
                $work = substr_replace($work, str_repeat("\x01", $end - $at), $at, $end - $at);
            }
        }

        $provinces = array_values(array_unique(array_filter(array_column($hits, 'province'))));
        $this->findCapital($text, $work, $hits, $provinces);
        ksort($hits);

        $amphoes = [];
        $ambiguous = null;
        foreach ($hits as $hit) {
            $codes = $hit['amphoes'] ?? [];
            if (count($codes) > 1) {
                $inProvince = array_values(array_filter($codes, fn ($c) => in_array(substr($c, 0, 2), $provinces, true)));
                $codes = count($inProvince) === 1 ? $inProvince : $codes;
            }
            if (count($codes) > 1) {
                $ambiguous ??= ['name' => $hit['name'], 'codes' => $codes];
            } elseif ($codes !== []) {
                $amphoes[] = $codes[0];
            }
        }

        return [
            'amphoes' => array_values(array_unique($amphoes)),
            'provinces' => $provinces,
            'ambiguous' => $ambiguous,
            'rest' => (string) preg_replace('/(?:อำเภอ|จังหวัด|เขต|โซน)/u', '', str_replace("\x01", '', $work)),
        ];
    }

    /**
     * "อำเภอเมือง จังหวัดเชียงใหม่" / "เมืองโคราช" → อำเภอเมืองของจังหวัดที่พูดถึง
     *
     * @param  array<int, array<string, mixed>>  $hits
     * @param  array<int, string>  $provinces
     */
    private function findCapital(string $text, string &$work, array &$hits, array $provinces): void
    {
        $at = strpos($work, 'เมือง');
        if ($at === false || count($provinces) !== 1) {
            return;
        }

        $end = $at + strlen('เมือง');
        $lead = preg_match('/(?:อำเภอ|เขต|ดูแล|จอง)$/u', substr($text, 0, $at)) === 1 || $at === 0;
        $next = substr($text, $end);
        $follow = str_starts_with($next, 'จังหวัด') || isset($hits[$end]['province']);
        $code = $lead || $follow ? $this->locator->capitalCode($provinces[0]) : null;
        if ($code !== null) {
            $hits[$at] = ['name' => 'เมือง', 'amphoes' => [$code], 'end' => $end];
            $work = substr_replace($work, str_repeat("\x01", $end - $at), $at, $end - $at);
        }
    }

    /**
     * ไม่ได้ตัดกลางพยางค์ (หน้ามีสระหน้า เ แ โ ใ ไ หรือหลังมีสระ/วรรณยุกต์ต่อ = เป็นคำอื่น)
     */
    private function isWholeName(string $text, int $at, int $end): bool
    {
        return preg_match('/[เแโใไ]$/u', substr($text, 0, $at)) !== 1
            && preg_match('/^[\x{0E30}-\x{0E3A}\x{0E45}\x{0E47}-\x{0E4E}]/u', substr($text, $end)) !== 1;
    }

    /**
     * ชื่อนี้หมายถึงสถานที่จริงไหม (ชื่อยาวที่ไม่ซ้ำคำทั่วไป = ใช่เสมอ)
     *
     * @param  array{amphoes: array<int, string>, province: ?string}  $place
     * @param  array<int, bool>  $gaps
     */
    private function isPlace(string $name, array $place, string $text, array $gaps, int $at, int $end): bool
    {
        $before = substr($text, 0, $at);
        $after = substr($text, $end);
        $alone = $before === '' && preg_replace(self::POLITE_END, '', $after) === '';

        if ($place['province'] !== null) {
            return $name !== 'เลย' || $alone || preg_match('/(?:จังหวัด|แถว|ใน)$/u', $before) === 1;
        }
        if (mb_strlen($name) > 4 && ! in_array($name, self::COMMON_WORDS, true)) {
            return true;
        }
        if ($alone || $this->ownProvinceFollows($place['amphoes'], $after)) {
            return true;
        }

        $spaced = isset($gaps[$at]) && ($after === '' || isset($gaps[$end])) && ! in_array($name, self::FUNCTION_WORDS, true);

        return $spaced || (preg_match(self::LEAD, $before) === 1 && ($after === '' || preg_match(self::TAIL, $after) === 1));
    }

    /**
     * ต่อท้ายด้วยชื่อจังหวัดของอำเภอนั้นเอง ("ปายแม่ฮ่องสอน" / "ลอง จังหวัดแพร่")
     *
     * @param  array<int, string>  $codes
     */
    private function ownProvinceFollows(array $codes, string $after): bool
    {
        $after = str_starts_with($after, 'จังหวัด') ? substr($after, strlen('จังหวัด')) : $after;
        foreach ($codes as $code) {
            $province = $this->zones->amphoeIndexOrFail()[$code][2] ?? '';
            if ($province !== '' && str_starts_with($after, $province)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ตัดช่องว่างออก แต่จำไว้ว่าเดิมเว้นวรรคตรงไหน (ตำแหน่งเป็นไบต์) · อ./จ. → อำเภอ/จังหวัด
     *
     * @return array{0: string, 1: array<int, bool>}
     */
    private function squash(string $text): array
    {
        $text = (string) preg_replace('/[\x{200B}-\x{200F}\x{FEFF}ฯ]/u', '', mb_strtolower($text));
        $text = str_replace(['ํา', 'เเ'], ['ำ', 'แ'], $text);
        $text = (string) preg_replace(['/อ\.\s*/u', '/จ\.\s*/u'], ['อำเภอ', 'จังหวัด'], $text);

        $out = '';
        $gaps = [];
        foreach (preg_split('/[^\p{L}\p{M}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $gaps[strlen($out)] = true;
            $out .= $part;
        }

        return [$out, $gaps];
    }

    /**
     * @return array<string, array{amphoes: array<int, string>, province: ?string}>
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $names = [];
        $source = $this->locator->placeNames();
        foreach ($source['provinces'] as $name => $pro) {
            $names[$name] = ['amphoes' => [], 'province' => (string) $pro];
        }
        foreach ($source['districts'] as $districts) {
            foreach ($districts as $name => $code) {
                // ข้อความถูกตัดขีดออกแล้ว ชื่อก็ต้องตัดด้วย ("สุไหงโก-ลก")
                $name = str_replace('-', '', (string) $name);
                $names[$name] ??= ['amphoes' => [], 'province' => null];
                $names[$name]['amphoes'][] = (string) $code;
            }
        }
        uksort($names, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));

        return $this->names = $names;
    }
}
