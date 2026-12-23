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
    /** พิกัดอยู่ห่างขอบอำเภอที่กรอกไว้ไม่เกินเท่านี้ = เชื่ออำเภอที่กรอก (เผื่อเส้นขอบที่ถูกย่อ) */
    private const TRUST_ADDRESS_KM = 3.0;

    /** พิกัดหลุดขอบแผนที่ (ริมทะเล/เกาะ/ชายแดน) → ใช้อำเภอที่ใกล้ที่สุดในระยะนี้ */
    private const OUTSIDE_KM = 5.0;

    private const KM_PER_DEGREE = 111.32;

    /** @var array<string, array{box: array{0: float, 1: float, 2: float, 3: float}, polygons: array<int, array<int, array<int, array{0: float, 1: float}>>>}>|null */
    private static ?array $shapes = null;

    public function __construct(private readonly ZoneMapService $zones) {}

    /**
     * อำเภอของจุดหนึ่ง จากพิกัดและ/หรือชื่ออำเภอ + จังหวัดในที่อยู่
     *
     * - มีแต่ที่อยู่ → ใช้ที่อยู่ · มีแต่พิกัด → ใช้พิกัด
     * - มีทั้งคู่ → ใช้ที่อยู่ เว้นแต่พิกัดอยู่ห่างเขตนั้นชัดเจน (ร้านย้าย/ร้านเคลื่อนที่/กรอกผิด) → ใช้พิกัด
     */
    public function locate(?float $lat, ?float $lng, ?string $district = null, ?string $province = null): ?string
    {
        $byName = $this->fromNames($district, $province);
        if (! self::isPoint($lat, $lng)) {
            return $byName;
        }

        if ($byName !== null && $this->distanceKm($byName, $lat, $lng) <= self::TRUST_ADDRESS_KM) {
            return $byName;
        }

        return $this->fromPoint($lat, $lng) ?? $byName;
    }

    /**
     * อำเภอที่พิกัดตกอยู่ (null = อยู่นอกประเทศไทย)
     */
    public function fromPoint(float $lat, float $lng): ?string
    {
        if (! self::isPoint($lat, $lng)) {
            return null;
        }

        $pad = self::OUTSIDE_KM / self::KM_PER_DEGREE * 1.1;
        $nearest = null;
        $nearestKm = self::OUTSIDE_KM;

        foreach (self::shapes() as $code => $shape) {
            [$minX, $minY, $maxX, $maxY] = $shape['box'];
            if ($lng < $minX - $pad || $lng > $maxX + $pad || $lat < $minY - $pad || $lat > $maxY + $pad) {
                continue;
            }

            $km = $this->distanceKm((string) $code, $lat, $lng);
            if ($km === 0.0) {
                return (string) $code;
            }
            if ($km <= $nearestKm) {
                $nearest = (string) $code;
                $nearestKm = $km;
            }
        }

        return $nearest;
    }

    /**
     * อำเภอจากชื่ออำเภอ + จังหวัด (ตัดคำว่า อำเภอ/เขต/จังหวัดออกให้) — ต้องตรงทั้งคู่ ไม่เดา
     */
    public function fromNames(?string $district, ?string $province): ?string
    {
        $province = self::cleanName((string) $province, ['จังหวัด', 'จ.']);
        $district = self::cleanName((string) $district, ['อำเภอ', 'อ.', 'เขต']);
        if ($province === '' || $district === '') {
            return null;
        }
        if (in_array($province, ['กรุงเทพ', 'กรุงเทพฯ', 'กทม', 'กทม.'], true)) {
            $province = 'กรุงเทพมหานคร';
        }

        // "อ.เมือง" = อำเภอเมืองของจังหวัดนั้น
        $wanted = $district === 'เมือง' ? 'เมือง'.$province : $district;

        foreach ($this->zones->amphoeIndex() as $code => $row) {
            if ($row[2] === $province && ($row[0] === $wanted || $row[0] === $district)) {
                return (string) $code;
            }
        }

        return null;
    }

    /**
     * ชื่อเขตสำหรับแสดงผล เช่น "อ.สารภี จ.เชียงใหม่" / "เขตบางรัก กรุงเทพมหานคร"
     */
    public function label(string $code): string
    {
        $row = $this->zones->amphoeIndex()[$code] ?? null;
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
     * @param  array<int, string>  $prefixes
     */
    private static function cleanName(string $name, array $prefixes): string
    {
        $name = (string) preg_replace('/\s+/u', '', $name);
        foreach ($prefixes as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return mb_substr($name, mb_strlen($prefix));
            }
        }

        return $name;
    }

    /**
     * ระยะจากจุดถึงอำเภอ (กม.) — อยู่ในอำเภอ = 0
     */
    private function distanceKm(string $code, float $lat, float $lng): float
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
     * @return array<string, array{box: array{0: float, 1: float, 2: float, 3: float}, polygons: array<int, mixed>}>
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
                'polygons' => $polygons,
            ];
        }

        return self::$shapes = $shapes;
    }
}
