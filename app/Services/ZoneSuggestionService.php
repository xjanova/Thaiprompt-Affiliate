<?php

namespace App\Services;

use App\Models\FreshMarketSeller;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\ZoneClaim;

/**
 * เลือกเขตว่างที่เหมาะกับผู้จัดการเขตให้ (เจ้าของสั่ง 2026-12-25: "ให้น้องอีพเลือกให้เหลือแค่ผู้ใช้กดจอง")
 *
 * ใช้ร่วมกันสองที่: ปุ่มบนหน้าแผนที่เขต และน้อง Eve ในแชท — เลือกให้อย่างเดียว ไม่จองเอง
 *
 * ลำดับ: เขตตามที่อยู่ของเจ้าของบัญชี → เขตว่างที่ใกล้ที่สุด · เลือกจังหวัดที่ไม่ใช่บ้าน → เขตที่มีร้านในระบบมากก่อน แล้วอำเภอเมือง
 * 🔒 ใช้ที่อยู่ของเจ้าของบัญชีเองเท่านั้น และเหตุผลที่บอกต้องเป็นเรื่องจริงจากข้อมูล (ไม่บอกยอดขายหรือรายได้ของเขต)
 */
class ZoneSuggestionService
{
    public const OK = 'ok';

    /** ไม่มีที่อยู่ให้เริ่มหา ต้องให้ผู้ใช้เลือกจังหวัด */
    public const NEED_PROVINCE = 'need_province';

    /** จังหวัดนี้ (หรือทั้งประเทศ) มีผู้ดูแลครบทุกเขตแล้ว */
    public const NONE_FREE = 'none_free';

    /** จองครบจำนวนสูงสุดต่อคนแล้ว */
    public const FULL = 'full';

    private const EARTH_KM = 6371.0;

    /** @var array<string, array{0: float, 1: float}>|null รหัสอำเภอ → [ละติจูด, ลองจิจูด] จุดกลาง */
    private ?array $centers = null;

    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ThaiAmphoeLocator $locator,
    ) {}

    /**
     * เขตว่างที่แนะนำ เรียงจากเหมาะที่สุด
     *
     * @param  string|null  $province  รหัสจังหวัด (null = ทั้งประเทศ)
     * @param  string|null  $near  หาเขตว่างใกล้อำเภอนี้ (เช่น เขตที่อยากได้มีคนดูแลแล้ว)
     * @return array{status: string, zones: array<int, array{code: string, name: string, province: string, pro_code: string, label: string, reason: string}>}
     */
    public function suggest(User $user, ?string $province = null, ?string $near = null, int $limit = 5): array
    {
        $index = $this->zones->amphoeIndexOrFail();
        if (ZoneClaim::query()->where('user_id', $user->id)->count() >= ZoneMapService::MAX_CLAIMS_PER_USER) {
            return ['status' => self::FULL, 'zones' => []];
        }

        $origin = $near !== null && isset($index[$near]) ? ['code' => $near, 'from' => 'near'] : $this->home($user);
        if ($origin !== null && $province !== null && $index[$origin['code']][1] !== $province) {
            $origin = null;
        }
        if ($origin === null && $province === null) {
            return ['status' => self::NEED_PROVINCE, 'zones' => []];
        }

        // ของตัวเองก็นับว่าไม่ว่าง แม้ถูกถอดสิทธิ์แสดงบนแผนที่ (จองซ้ำไม่ได้)
        $taken = $this->zones->visibleClaims()->pluck('user_id', 'amp_code')
            ->union(ZoneClaim::query()->where('user_id', $user->id)->pluck('user_id', 'amp_code'))
            // เพิ่งถูกปลดจากคนนี้ → ยังจองซ้ำไม่ได้ ไม่แนะนำ
            ->union($this->zones->coolingAreas((int) $user->id));
        $free = array_filter(
            array_map('strval', array_keys($index)),
            fn (string $code) => ! isset($taken[$code]) && ($province === null || $index[$code][1] === $province)
        );
        if ($free === []) {
            return ['status' => self::NONE_FREE, 'zones' => []];
        }

        $rows = array_map(fn (string $code) => [
            'code' => $code,
            'km' => $origin ? $this->distanceKm($origin['code'], $code) : 0.0,
            'capital' => $this->locator->capitalCode($index[$code][1]) === $code,
        ], array_values($free));

        // มีจุดเริ่ม → ใกล้สุดก่อน จึงนับร้านเฉพาะเขตที่จะแสดง · ไม่มี → ต้องนับทั้งจังหวัดเพื่อเรียงลำดับ
        if ($origin) {
            usort($rows, fn ($a, $b) => [$a['km'], $a['code']] <=> [$b['km'], $b['code']]);
            $rows = array_slice($rows, 0, $limit);
        }
        $shops = $this->shopCounts(array_column($rows, 'code'));
        if (! $origin) {
            usort($rows, fn ($a, $b) => [$shops[$b['code']] ?? 0, $b['capital'], $a['code']] <=> [$shops[$a['code']] ?? 0, $a['capital'], $b['code']]);
            $rows = array_slice($rows, 0, $limit);
        }

        return ['status' => self::OK, 'zones' => array_map(fn (array $r) => [
            'code' => $r['code'],
            'name' => $index[$r['code']][0],
            'province' => $index[$r['code']][2],
            'pro_code' => $index[$r['code']][1],
            'label' => $this->locator->label($r['code']),
            'reason' => $this->reason($r, $origin, $shops[$r['code']] ?? 0),
        ], $rows)];
    }

    /**
     * อำเภอที่เจ้าของบัญชีอยู่: ที่อยู่จัดส่งของตัวเอง → ร้านของตัวเอง → เขตล่าสุดที่จองไว้
     *
     * @return array{code: string, from: string}|null
     */
    public function home(User $user): ?array
    {
        $addresses = ShippingAddress::query()->where('user_id', $user->id)
            ->orderByDesc('is_default')->orderByDesc('id')->limit(3)->get();
        foreach ($addresses as $a) {
            $code = $this->locator->locate($a->latitude, $a->longitude, $a->district, $a->province);
            if ($code !== null) {
                return ['code' => $code, 'from' => 'address'];
            }
        }

        $index = $this->zones->amphoeIndexOrFail();
        $shop = FreshMarketSeller::query()->where('user_id', $user->id)->whereNotNull('zone_amp_code')->value('zone_amp_code')
            ?? VendorStore::query()->where('user_id', $user->id)->whereNotNull('zone_amp_code')->value('zone_amp_code');
        if ($shop !== null && isset($index[$shop])) {
            return ['code' => (string) $shop, 'from' => 'shop'];
        }

        $claim = ZoneClaim::query()->where('user_id', $user->id)->latest('id')->value('amp_code');

        return $claim !== null && isset($index[$claim]) ? ['code' => (string) $claim, 'from' => 'claim'] : null;
    }

    /**
     * อำเภอที่ใกล้ที่สุดรอบอำเภอหนึ่ง (ตัวเองก่อน แล้วไล่จากใกล้ไปไกล)
     *
     * @return array<string, float> รหัสอำเภอ → ระยะจากกลางอำเภอถึงกลางอำเภอ (กม.)
     */
    public function around(string $code, int $others): array
    {
        $km = [];
        foreach (array_keys($this->zones->amphoeIndexOrFail()) as $c) {
            $d = $this->distanceKm($code, (string) $c);
            if ($d < INF) {
                $km[(string) $c] = $d;
            }
        }
        unset($km[$code]);
        asort($km);

        return [$code => 0.0] + array_slice($km, 0, $others, true);
    }

    /**
     * จำนวนร้านที่เปิดขายอยู่ในแต่ละเขต (ร้านตลาดไทยพร้อม + ร้าน e-commerce)
     *
     * @param  array<int, string>|null  $codes  null = ทุกเขต
     * @return array<string, int>
     */
    public function shopCounts(?array $codes = null): array
    {
        $counts = [];
        foreach ([FreshMarketSeller::query()->active(), VendorStore::query()->active()] as $query) {
            $rows = $query->whereNotNull('zone_amp_code')->when($codes !== null, fn ($q) => $q->whereIn('zone_amp_code', $codes))->toBase()
                ->groupBy('zone_amp_code')->selectRaw('zone_amp_code, COUNT(*) as shops')->pluck('shops', 'zone_amp_code');
            foreach ($rows as $code => $n) {
                $counts[(string) $code] = ($counts[(string) $code] ?? 0) + (int) $n;
            }
        }

        return $counts;
    }

    /**
     * เหตุผลสั้น ๆ ที่เลือกเขตนี้
     *
     * @param  array{code: string, km: float, capital: bool}  $row
     * @param  array{code: string, from: string}|null  $origin
     */
    private function reason(array $row, ?array $origin, int $shops): string
    {
        $why = [];
        if ($origin !== null) {
            $place = match ($origin['from']) {
                'address' => 'ที่อยู่ของคุณ',
                'shop' => 'ร้านของคุณ',
                'claim' => 'เขตที่คุณดูแลอยู่',
                default => $this->locator->label($origin['code']),
            };
            $why[] = match (true) {
                $row['code'] !== $origin['code'] => 'ใกล้'.$place.' ห่างราว '.max(1, (int) round($row['km'])).' กม.',
                $origin['from'] === 'near' => 'เป็นเขตที่ต้องการพอดี',
                default => 'ตรงกับ'.$place,
            };
        }
        if ($shops > 0) {
            $why[] = 'มีร้านในระบบ '.number_format($shops).' ร้าน';
        }
        if ($row['capital']) {
            $why[] = 'เป็นอำเภอเมือง';
        }

        return implode(' · ', $why) ?: 'ยังไม่มีผู้ดูแล';
    }

    /**
     * ระยะจากกลางอำเภอหนึ่งถึงกลางอีกอำเภอ (กม.)
     */
    private function distanceKm(string $from, string $to): float
    {
        $centers = $this->centers();
        if (! isset($centers[$from], $centers[$to])) {
            return INF;
        }

        [$lat1, $lng1] = array_map('deg2rad', $centers[$from]);
        [$lat2, $lng2] = array_map('deg2rad', $centers[$to]);
        $h = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lng2 - $lng1) / 2) ** 2;

        return 2 * self::EARTH_KM * asin(min(1.0, sqrt($h)));
    }

    /**
     * จุดกลางอำเภอ (ดึงมาจาก lat/lon ในไฟล์แผนที่ public/data/thailand-zones.topo.json)
     *
     * @return array<string, array{0: float, 1: float}>
     */
    public function centers(): array
    {
        if ($this->centers === null) {
            $raw = @file_get_contents(resource_path('data/zone-map/amphoe-centers.json'));
            $this->centers = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        }

        return $this->centers;
    }
}
