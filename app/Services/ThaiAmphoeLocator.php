<?php

namespace App\Services;

/**
 * หาว่าที่อยู่/พิกัดอยู่อำเภอไหน (รหัสอำเภอ 4 หลักชุดเดียวกับแผนที่เขต)
 *
 * ใช้ขอบเขตจาก public/data/thailand-zones.topo.json (ไฟล์เดียวกับแผนที่บนหน้าเว็บ ไม่เรียกบริการภายนอก)
 * ⚠️ เส้นขอบในไฟล์ถูกย่อให้เล็ก (เฉลี่ยอำเภอละสิบกว่าจุด) → ใกล้เส้นแบ่งเขตคลาดได้หลักกิโลเมตร
 *    จึงเชื่ออำเภอที่ร้านเลือกไว้ในที่อยู่ก่อน แล้วใช้พิกัดยืนยัน (ดู locate())
 */
class ThaiAmphoeLocator
{
    /**
     * พิกัดอยู่ห่างขอบอำเภอที่กรอกไว้ไม่เกินเท่านี้ = เชื่ออำเภอที่กรอก (เผื่อเส้นขอบที่ถูกย่อ)
     * คิดตามขนาดอำเภอ (สัดส่วนของรากที่สองของพื้นที่) — เขตในกรุงเทพฯ กว้างแค่ 2-3 กม. ถ้าใช้ระยะเดียวกับอำเภอใหญ่
     * ร้านเดียวจะเลือกได้ว่าอยู่เขตไหนใน 11 เขต = เลือกคนรับเงินได้เอง
     * 13.5% = ค่าน้อยที่สุดที่จุดกลางของทั้ง 928 อำเภอในไฟล์แผนที่ยังตรงกับชื่อตัวเอง (เส้นขอบที่ย่อแล้วเพี้ยนไม่เกินนี้)
     */
    private const TRUST_SIZE_RATIO = 0.135;

    private const TRUST_MIN_KM = 0.2;

    private const TRUST_MAX_KM = 3.0;

    /** พิกัดหลุดขอบแผนที่ (ริมทะเล/เกาะ/ชายแดน) → ใช้อำเภอที่ใกล้ที่สุดในระยะนี้ */
    private const OUTSIDE_KM = 5.0;

    /**
     * หมุดหลุดแผนที่และห่างอำเภอที่กรอกเกินนี้ = หมุดกับที่อยู่ไม่ตรงกัน ไม่เชื่อทั้งคู่
     * (เกาะที่ไกลที่สุดที่ไม่มีในไฟล์คือสิมิลันด้านใต้ ห่างอำเภอคุระบุรีของตัวเองราว 90 กม.)
     */
    private const FAR_KM = 95.0;

    private const KM_PER_DEGREE = 111.32;

    /** ชื่ออำเภอที่ตัวเลือกที่อยู่ของเว็บ/คนทั่วไปสะกดต่างจากไฟล์แผนที่ */
    private const DISTRICT_ALIASES = [
        '4906' => ['หว้านใหญ่'],
        '9310' => ['ป่าพะยอม'],
        '9508' => ['กรงปินัง'],
        '1028' => ['สาธร', 'sathorn'],
    ];

    /** ชื่อจังหวัดที่คนพิมพ์กันจริง (รหัสจังหวัด) */
    private const PROVINCE_ALIASES = [
        '10' => ['กรุงเทพ', 'กทม', 'กทม.', 'krungthep', 'krungthepmahanakhon', 'bkk'],
        '14' => ['อยุธยา', 'ayutthaya'],
        '16' => ['lopburi'],
        '30' => ['โคราช', 'korat'],
    ];

    /** จังหวัดที่อำเภอเมืองไม่ได้ชื่อ "เมือง + ชื่อจังหวัด" */
    private const CAPITALS = ['14' => '1401'];

    /** @var array<string, array{box: array{0: float, 1: float, 2: float, 3: float}, area: float, polygons: array<int, array<int, array<int, array{0: float, 1: float}>>>}>|null */
    private static ?array $shapes = null;

    /** @var array{provinces: array<string, string>, districts: array<string, array<string, string>>, titles: array<string, string>}|null ชื่อ → รหัส */
    private ?array $names = null;

    /** @var array{provinces: array<string, string>, districts: array<string, array<string, ?string>>}|null ชื่ออังกฤษ → รหัส */
    private ?array $englishNames = null;

    public function __construct(private readonly ZoneMapService $zones) {}

    /**
     * อำเภอของจุดหนึ่ง จากพิกัดและ/หรือชื่ออำเภอ + จังหวัดในที่อยู่
     *
     * - มีแต่ที่อยู่ → ใช้ที่อยู่ · มีแต่พิกัด → ใช้พิกัด
     * - มีทั้งคู่ → ใช้ที่อยู่ เว้นแต่พิกัดอยู่ห่างเขตนั้นชัดเจน (ร้านย้าย/กรอกผิด) → ใช้พิกัด
     * - พิกัดหลุดแผนที่ (เกาะ/ริมทะเลที่ไม่มีในไฟล์) → ใช้ที่อยู่ ถ้าไม่มีอำเภออื่นอยู่ใกล้กว่าในระยะ OUTSIDE_KM
     *   และที่อยู่นั้นห่างหมุดไม่เกิน FAR_KM
     */
    public function locate(?float $lat, ?float $lng, ?string $district = null, ?string $province = null): ?string
    {
        $byName = $this->fromNames($district, $province);
        if (! self::isPoint($lat, $lng)) {
            return $byName;
        }

        if ($byName === null) {
            return $this->fromPoint($lat, $lng);
        }

        $km = $this->distanceKm($byName, $lat, $lng);
        if ($km <= $this->trustKm($byName)) {
            return $byName;
        }

        [$code, $inside] = $this->nearest($lat, $lng);

        if ($code === null) {
            return $km <= self::FAR_KM ? $byName : null;
        }

        return ! $inside && $km <= self::OUTSIDE_KM ? $byName : $code;
    }

    /**
     * พิกัดหลุดแผนที่ แต่อำเภอที่ใกล้ที่สุดคืออำเภอนี้จริงหรือไม่ (ไม่ใช่ = null)
     */
    public function confirmNearest(float $lat, float $lng, ?string $code): ?string
    {
        return $code !== null && self::isPoint($lat, $lng) && $this->nearest($lat, $lng, self::FAR_KM)[0] === $code ? $code : null;
    }

    /**
     * เชื่ออำเภอที่กรอกไว้ได้ แม้พิกัดอยู่นอกเส้นขอบไม่เกินกี่กิโลเมตร (ตามขนาดอำเภอ)
     */
    public function trustKm(string $code): float
    {
        $area = self::shapes()[$code]['area'] ?? 0.0;

        return max(self::TRUST_MIN_KM, min(self::TRUST_MAX_KM, self::TRUST_SIZE_RATIO * sqrt($area)));
    }

    /**
     * อำเภอที่พิกัดตกอยู่ (null = อยู่นอกประเทศไทย)
     */
    public function fromPoint(#[\SensitiveParameter] float $lat, #[\SensitiveParameter] float $lng): ?string
    {
        return self::isPoint($lat, $lng) ? $this->nearest($lat, $lng)[0] : null;
    }

    /**
     * อำเภอที่พิกัดตกอยู่ หรือที่ใกล้ที่สุดในระยะ $withinKm ถ้าหลุดขอบแผนที่
     *
     * @return array{0: ?string, 1: bool} [รหัสอำเภอ, จุดอยู่ข้างในเขตจริงหรือไม่]
     */
    private function nearest(#[\SensitiveParameter] float $lat, #[\SensitiveParameter] float $lng, float $withinKm = self::OUTSIDE_KM): array
    {
        $pad = $withinKm / self::KM_PER_DEGREE * 1.1;
        $nearest = null;
        $nearestKm = $withinKm;

        foreach (self::shapes() as $code => $shape) {
            [$minX, $minY, $maxX, $maxY] = $shape['box'];
            if ($lng < $minX - $pad || $lng > $maxX + $pad || $lat < $minY - $pad || $lat > $maxY + $pad) {
                continue;
            }

            $km = $this->distanceKm((string) $code, $lat, $lng);
            if ($km === 0.0) {
                return [(string) $code, true];
            }
            if ($km <= $nearestKm) {
                $nearest = (string) $code;
                $nearestKm = $km;
            }
        }

        return [$nearest, false];
    }

    /**
     * อำเภอจากชื่ออำเภอ + จังหวัด — ต้องรู้ทั้งคู่ ไม่เดา
     *
     * รับชื่อที่ร้านพิมพ์เอง: ตัดคำนำหน้า อำเภอ/อ./เขต/จังหวัด/จ. · "เมือง" "เมืองฯ" = อำเภอเมืองของจังหวัดนั้น · ชื่ออังกฤษ
     */
    public function fromNames(?string $district, ?string $province): ?string
    {
        $pro = $this->provinceCode($province);
        $district = self::cleanName($district, ['กิ่งอำเภอ', 'กิ่งอ.', 'อำเภอ', 'อ.', 'เขต']);
        if ($pro === null || $district === '') {
            return null;
        }

        $latin = self::latinName($district, 'amphoe|amphur|amphor|khet|district', 'district');
        if ($latin !== '') {
            if (str_starts_with($latin, 'mueang') && $this->isCapitalOf(substr($latin, 6), $pro)) {
                return $this->capitalCode($pro);
            }

            return $this->english()['districts'][$pro][$latin] ?? null;
        }

        $code = $this->names()['districts'][$pro][$district] ?? null;
        if ($code === null && str_starts_with($district, 'เมือง') && $this->isCapitalOf(mb_substr($district, mb_strlen('เมือง')), $pro)) {
            $code = $this->capitalCode($pro);
        }

        return $code;
    }

    /**
     * รหัสจังหวัดจากชื่อ (ไทย/อังกฤษ/ชื่อที่คนเรียกกัน) — ไม่รู้จัก = null
     */
    private function provinceCode(?string $province): ?string
    {
        $province = self::cleanName($province, ['จังหวัด', 'จ.']);
        $latin = self::latinName($province, 'changwat|province', 'province');

        return $latin !== ''
            ? ($this->english()['provinces'][$latin] ?? null)
            : ($this->names()['provinces'][$province] ?? null);
    }

    /**
     * คำที่ตามหลัง "เมือง" ว่างอยู่ หรือเป็นชื่อจังหวัดนั้นเองหรือไม่
     */
    private function isCapitalOf(string $rest, string $pro): bool
    {
        return $rest === '' || $this->provinceCode($rest) === $pro;
    }

    /**
     * อำเภอเมืองของจังหวัด (กรุงเทพฯ ไม่มี)
     */
    public function capitalCode(string $pro): ?string
    {
        $names = $this->names();

        return self::CAPITALS[$pro] ?? $names['districts'][$pro]['เมือง'.($names['titles'][$pro] ?? '')] ?? null;
    }

    /**
     * ชื่อจังหวัด/อำเภอทั้งหมดที่รู้จัก รวมชื่อที่คนเรียกกัน (กทม โคราช) — ให้ตัวค้นหาชื่อในข้อความใช้
     *
     * @return array{provinces: array<string, string>, districts: array<string, array<string, string>>, titles: array<string, string>}
     */
    public function placeNames(): array
    {
        return $this->names();
    }

    /**
     * ชื่อไทย → รหัส (จากดัชนีอำเภอ + ชื่อที่สะกดได้อีกแบบ)
     *
     * @return array{provinces: array<string, string>, districts: array<string, array<string, string>>, titles: array<string, string>}
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $names = ['provinces' => [], 'districts' => [], 'titles' => []];
        foreach ($this->zones->amphoeIndexOrFail() as $code => [$district, $pro, $province]) {
            $names['titles'][$pro] = $province;
            $names['provinces'][$province] = (string) $pro;
            foreach ([$district, ...(self::DISTRICT_ALIASES[$code] ?? [])] as $name) {
                $names['districts'][$pro][$name] = (string) $code;
            }
        }
        foreach (self::PROVINCE_ALIASES as $pro => $aliases) {
            foreach ($aliases as $name) {
                $names['provinces'][$name] = (string) $pro;
            }
        }

        return $this->names = $names;
    }

    /**
     * ชื่ออังกฤษ → รหัส (ชุดเดียวกับตัวเลือกที่อยู่ของเว็บ) · ชื่อซ้ำกันในจังหวัดเดียว = null (ไม่เดา)
     *
     * @return array{provinces: array<string, string>, districts: array<string, array<string, ?string>>}
     */
    private function english(): array
    {
        if ($this->englishNames !== null) {
            return $this->englishNames;
        }

        $raw = @file_get_contents(resource_path('data/zone-map/names-en.json'));
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (empty($data['provinces']) || empty($data['amphoes'])) {
            throw new \RuntimeException('อ่านไฟล์ชื่ออำเภอภาษาอังกฤษไม่ได้ (resources/data/zone-map/names-en.json)');
        }

        $names = ['provinces' => [], 'districts' => []];
        foreach ($data['provinces'] as $pro => $name) {
            foreach ([$name, ...(self::PROVINCE_ALIASES[$pro] ?? [])] as $alias) {
                $names['provinces'][self::latinName($alias)] = (string) $pro;
            }
        }
        foreach ($data['amphoes'] as $code => $name) {
            $pro = substr((string) $code, 0, 2);
            foreach ([$name, ...(self::DISTRICT_ALIASES[$code] ?? [])] as $alias) {
                $key = self::latinName($alias);
                $names['districts'][$pro][$key] = array_key_exists($key, $names['districts'][$pro] ?? []) ? null : (string) $code;
            }
        }
        unset($names['provinces']['']);

        return $this->englishNames = $names;
    }

    /**
     * ชื่อเขตสำหรับแสดงผล เช่น "อ.สารภี จ.เชียงใหม่" / "เขตบางรัก กรุงเทพมหานคร"
     */
    public function label(string $code): string
    {
        $row = $this->zones->amphoeIndexOrFail()[$code] ?? null;
        if (! $row) {
            return 'เขต '.$code;
        }

        return $row[2] === 'กรุงเทพมหานคร' ? 'เขต'.$row[0].' '.$row[2] : 'อ.'.$row[0].' จ.'.$row[2];
    }

    /**
     * พิกัดใช้ได้จริงไหม (0,0 = ยังไม่ได้ปักหมุด)
     */
    private static function isPoint(?float $lat, ?float $lng): bool
    {
        return $lat !== null && $lng !== null && (abs($lat) > 0.0001 || abs($lng) > 0.0001)
            && abs($lat) <= 90 && abs($lng) <= 180;
    }

    /**
     * ตัดช่องว่าง/ไปยาลน้อย/คำนำหน้าออก ให้เหลือชื่อล้วน (ชื่ออังกฤษคงช่องว่างไว้ให้ latinName ตัดคำ)
     *
     * @param  array<int, string>  $prefixes
     */
    private static function cleanName(?string $name, array $prefixes): string
    {
        // ตัวอักษรมองไม่เห็นที่ติดมากับการคัดลอก · สระอำ/แอที่พิมพ์แยกตัว
        $name = trim((string) preg_replace('/[\x{200B}-\x{200F}\x{FEFF}ฯ]/u', '', (string) $name));
        $name = str_replace(['ํา', 'เเ'], ['ำ', 'แ'], $name);
        if (preg_match('/[a-z]/i', $name)) {
            return $name;
        }

        $name = (string) preg_replace('/\s+/u', '', $name);
        foreach ($prefixes as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return mb_substr($name, mb_strlen($prefix));
            }
        }

        return $name;
    }

    /**
     * ชื่ออังกฤษแบบเทียบกันได้: ตัวเล็กล้วน ไม่มีช่องว่าง ตัดคำว่า Amphoe/District/Province · ไม่มีตัวอังกฤษ = ''
     */
    private static function latinName(string $name, string $before = '', string $after = ''): string
    {
        $name = strtolower($name);
        if (! preg_match('/[a-z]/', $name) || preg_match('/\p{Thai}/u', $name)) {
            return '';
        }

        if ($before !== '') {
            $name = (string) preg_replace('/^\s*(?:'.$before.')\s+/', '', $name);
        }
        if ($after !== '') {
            $name = (string) preg_replace('/\s+(?:'.$after.')\s*$/', '', $name);
        }

        // Muang / Muaeng = Mueang
        return (string) preg_replace('/^mua(?:e)?ng/', 'mueang', (string) preg_replace('/[^a-z]/', '', $name));
    }

    /**
     * ระยะจากจุดถึงอำเภอ (กม.) — อยู่ในอำเภอ = 0
     */
    private function distanceKm(string $code, #[\SensitiveParameter] float $lat, #[\SensitiveParameter] float $lng): float
    {
        $shape = self::shapes()[$code] ?? null;
        if (! $shape) {
            return INF;
        }

        $kx = self::KM_PER_DEGREE * cos(deg2rad($lat));
        $ky = self::KM_PER_DEGREE;
        $best = INF;

        foreach ($shape['polygons'] as $rings) {
            $inside = false;
            foreach ($rings as $ring) {
                $n = count($ring);
                for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
                    [$xi, $yi] = $ring[$i];
                    [$xj, $yj] = $ring[$j];

                    // นับเส้นที่ตัดผ่าน (วงใน = รู ทำให้กลับเป็นอยู่นอก)
                    if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                        $inside = ! $inside;
                    }

                    // ระยะจากจุดถึงเส้นขอบ (แบนเป็นกิโลเมตรรอบจุด)
                    $ax = ($xj - $lng) * $kx;
                    $ay = ($yj - $lat) * $ky;
                    $dx = ($xi - $xj) * $kx;
                    $dy = ($yi - $yj) * $ky;
                    $len = $dx * $dx + $dy * $dy;
                    $t = $len > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len)) : 0.0;
                    $best = min($best, hypot($ax + $t * $dx, $ay + $t * $dy));
                }
            }
            if ($inside) {
                return 0.0;
            }
        }

        // ตกบนเส้นพอดีแต่ไม่นับว่าอยู่ใน → ให้มากกว่า 0 ไว้ เพื่อให้เขตที่จุดอยู่ข้างในชนะ
        return max($best, 1e-9);
    }

    /**
     * รูปอำเภอทั้งหมดจาก TopoJSON (ถอดครั้งเดียวต่อ process)
     *
     * ไฟล์หาย/เสีย = โยน error (การแบ่ง GP จะลองใหม่ทีหลัง) ไม่ปล่อยให้เงินกองคีย์แมนไหลเข้ากระเป๋ากลางเงียบ ๆ
     *
     * @return array<string, array{box: array{0: float, 1: float, 2: float, 3: float}, area: float, polygons: array<int, mixed>}>
     */
    private static function shapes(): array
    {
        if (self::$shapes !== null) {
            return self::$shapes;
        }

        $raw = @file_get_contents(public_path('data/thailand-zones.topo.json'));
        $topo = is_string($raw) ? json_decode($raw, true) : null;
        if (! isset($topo['arcs'], $topo['transform'], $topo['objects']['amphoe']['geometries'])) {
            throw new \RuntimeException('อ่านไฟล์ขอบเขตอำเภอไม่ได้ (public/data/thailand-zones.topo.json)');
        }

        [$sx, $sy] = $topo['transform']['scale'];
        [$tx, $ty] = $topo['transform']['translate'];
        $arcs = array_map(function (array $arc) use ($sx, $sy, $tx, $ty) {
            $x = $y = 0;

            return array_map(function (array $p) use (&$x, &$y, $sx, $sy, $tx, $ty) {
                $x += $p[0];
                $y += $p[1];

                return [$x * $sx + $tx, $y * $sy + $ty];
            }, $arc);
        }, $topo['arcs']);

        // เส้นติดลบ = เดินกลับทิศ (~i)
        $ring = function (array $refs) use ($arcs) {
            $points = [];
            foreach ($refs as $ref) {
                $part = $ref < 0 ? array_reverse($arcs[~$ref]) : $arcs[$ref];
                $points = array_merge($points, $points === [] ? $part : array_slice($part, 1));
            }

            return $points;
        };

        $shapes = [];
        foreach ($topo['objects']['amphoe']['geometries'] as $g) {
            $polygons = array_map(
                fn (array $rings) => array_map($ring, $rings),
                $g['type'] === 'MultiPolygon' ? $g['arcs'] : [$g['arcs']]
            );
            $xs = $ys = [];
            foreach ($polygons as $rings) {
                foreach ($rings[0] as [$x, $y]) {
                    $xs[] = $x;
                    $ys[] = $y;
                }
            }
            $shapes[(string) $g['properties']['amp_code']] = [
                'box' => [min($xs), min($ys), max($xs), max($ys)],
                'area' => array_sum(array_map(self::areaKm2(...), $polygons)),
                'polygons' => $polygons,
            ];
        }

        return self::$shapes = $shapes;
    }

    /**
     * พื้นที่ของรูปหนึ่งชิ้น (ตร.กม.) — วงแรก = ขอบนอก วงถัดไป = รู
     *
     * @param  array<int, array<int, array{0: float, 1: float}>>  $rings
     */
    private static function areaKm2(array $rings): float
    {
        $total = 0.0;
        foreach ($rings as $r => $ring) {
            $sum = 0.0;
            $n = count($ring);
            for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
                $sum += $ring[$j][0] * $ring[$i][1] - $ring[$i][0] * $ring[$j][1];
            }
            $km2 = abs($sum) / 2 * self::KM_PER_DEGREE ** 2 * cos(deg2rad($ring[0][1]));
            $total += $r === 0 ? $km2 : -$km2;
        }

        return max(0.0, $total);
    }
}
