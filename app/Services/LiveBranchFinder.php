<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\SafeLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * หาสาขาแบรนด์ที่ใกล้จุดส่งที่สุดและ "เปิดอยู่ตอนนี้" แบบสด ผ่าน Google Places API (New)
 *
 * บอกได้แค่เวลาเปิด-ปิดที่ร้านลงไว้กับ Google — ไม่รู้ว่าสาขารับออเดอร์หรือมีของหรือไม่
 *
 * เงื่อนไขของ Google (Service Specific Terms ข้อ 15):
 *   - ห้ามเก็บผลลัพธ์ลง DB/cache (เก็บถาวรได้เฉพาะ place_id)
 *   - ห้ามแสดงร่วมกับแผนที่ที่ไม่ใช่ของ Google และต้องแสดงเครดิต Google Maps
 *
 * ค่าใช้จ่าย: 1 ครั้ง = Text Search Enterprise (ฟรี 1,000 ครั้ง/เดือน) จึงมีเพดานต่อวันทั้งระบบ
 */
class LiveBranchFinder
{
    public const ENDPOINT = 'https://places.googleapis.com/v1/places:searchText';

    public const FIELD_MASK = 'places.id,places.displayName,places.formattedAddress,places.location,places.businessStatus,'
        .'places.currentOpeningHours.openNow,places.currentOpeningHours.nextOpenTime,places.currentOpeningHours.nextCloseTime,'
        .'places.nationalPhoneNumber,places.googleMapsUri';

    /** เพดานต่อวันเริ่มต้น — 30 × 31 วัน = 930 ครั้ง ไม่เกินโควตาฟรี (ปรับที่ setting google_maps_live_branch_daily_limit) */
    public const DEFAULT_DAILY_LIMIT = 30;

    /**
     * แบรนด์ที่ค้นได้ (จำกัดไว้ ไม่ให้ใช้เป็นช่องค้น Google ฟรี) — match ใช้คัดร้านอื่นที่ Google แถมมาออก
     *
     * @var array<string, array{name: string, query: string, match: string}>
     */
    public const BRANDS = [
        'punthai' => ['name' => 'กาแฟพันธุ์ไทย', 'query' => 'กาแฟพันธุ์ไทย', 'match' => '/pun\s*thai|พันธุ์\s*ไทย|พันธ์\s*ไทย/iu'],
        'swensens' => ['name' => "Swensen's", 'query' => "Swensen's", 'match' => '/swensen|สเวนเซ่น|สเวนเซนส์/iu'],
        'pizza-company' => ['name' => 'The Pizza Company', 'query' => 'The Pizza Company', 'match' => '/pizza\s*company|พิซซ่า\s*คอมปะ/iu'],
        'pizza-hut' => ['name' => 'Pizza Hut', 'query' => 'Pizza Hut', 'match' => '/pizza\s*hut|พิซซ่า\s*ฮัท/iu'],
        'kfc' => ['name' => 'KFC', 'query' => 'KFC', 'match' => '/\bkfc\b|เคเอฟซี/iu'],
        'cafe-amazon' => ['name' => 'Café Amazon', 'query' => 'Café Amazon', 'match' => '/caf[eé]\s*amazon|อเมซอน/iu'],
        'inthanin' => ['name' => 'อินทนิล', 'query' => 'Inthanin Coffee', 'match' => '/inthanin|อินทนิล/iu'],
        '7-eleven' => ['name' => '7-Eleven', 'query' => '7-Eleven', 'match' => '/7\s*-?\s*(eleven|11)|เซเว่น/iu'],
    ];

    /**
     * สาขาใกล้จุดส่ง เรียง: เปิดอยู่ → ไม่ทราบเวลา → ปิด แล้วจึงใกล้ไปไกล (ระยะเส้นตรง)
     *
     * @return array{brand: string, checked_at: string, nearest_open: ?array<string, mixed>, branches: array<int, array<string, mixed>>, attribution: string}
     *
     * @throws LiveBranchException
     */
    public function find(string $brandSlug, float $lat, float $lng, float $radiusKm = 15.0): array
    {
        $brand = self::BRANDS[$brandSlug] ?? null;
        if ($brand === null || ! DeliveryFeeCalculator::isValidCoordinate($lat, $lng)) {
            throw new \InvalidArgumentException('แบรนด์หรือพิกัดไม่ถูกต้อง');
        }

        $branches = [];
        foreach ($this->search($brand['query'], $lat, $lng, $radiusKm) as $place) {
            $row = $this->present($place, $brand['match'], $lat, $lng);
            if ($row !== null && $row['distance_km'] <= $radiusKm) {
                $branches[] = $row;
            }
        }

        $rank = static fn (array $b): int => match ($b['is_open']) {
            true => 0,
            null => 1,
            false => 2,
        };
        usort($branches, static fn (array $a, array $b): int => [$rank($a), $a['distance_km']] <=> [$rank($b), $b['distance_km']]);

        return [
            'brand' => $brand['name'],
            'checked_at' => now()->toIso8601String(),
            'nearest_open' => ($branches[0]['is_open'] ?? null) === true ? $branches[0] : null,
            'branches' => $branches,
            'attribution' => 'Google Maps',
        ];
    }

    /**
     * เรียก Google 1 ครั้ง — คีย์ส่งทาง header เท่านั้น (ไม่หลุดลง log)
     *
     * @return array<int, mixed>
     *
     * @throws LiveBranchException
     */
    private function search(string $query, float $lat, float $lng, float $radiusKm): array
    {
        $key = trim((string) (Setting::get('google_maps_api_key') ?: config('services.google_maps.api_key', '')));
        if ($key === '' || ! Setting::get('google_maps_enabled', true) || ! Setting::get('google_maps_places_enabled', true)) {
            throw new LiveBranchException('ยังไม่ได้เปิดใช้การเช็คสาขาแบบสด', 503);
        }

        $this->consumeDailyQuota();

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => self::FIELD_MASK])
                ->connectTimeout(2)
                ->timeout(6)
                ->post(self::ENDPOINT, [
                    'textQuery' => $query,
                    'languageCode' => 'th',
                    'regionCode' => 'TH',
                    'pageSize' => 20,
                    'rankPreference' => 'DISTANCE',
                    'locationBias' => ['circle' => [
                        'center' => ['latitude' => round($lat, 6), 'longitude' => round($lng, 6)],
                        'radius' => min(50000.0, $radiusKm * 1000),
                    ]],
                ]);
        } catch (ConnectionException) {
            throw new LiveBranchException('เช็คสาขาไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 503);
        }

        if (! $response->successful()) {
            // ไม่ log พิกัดผู้สั่ง
            Log::warning('LiveBranchFinder: Google Places ตอบผิดพลาด', [
                'status' => $response->status(),
                'reason' => SafeLog::redactSecrets(mb_substr((string) $response->json('error.message', ''), 0, 200)),
            ]);

            throw new LiveBranchException('เช็คสาขาไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 503);
        }

        $places = $response->json('places', []);

        return is_array($places) ? $places : [];
    }

    /**
     * นับโควตาต่อวันทั้งระบบ (เวลาไทย) — ถ้านับไม่ได้ให้หยุด ดีกว่าปล่อยค่าใช้จ่ายบาน
     *
     * @throws LiveBranchException
     */
    private function consumeDailyQuota(): void
    {
        $limit = max(0, (int) Setting::get('google_maps_live_branch_daily_limit', self::DEFAULT_DAILY_LIMIT));
        $key = 'live_branch:calls:'.now('Asia/Bangkok')->format('Ymd');

        try {
            Cache::add($key, 0, now()->addDays(2));
            $used = Cache::increment($key);
        } catch (\Throwable) {
            throw new LiveBranchException('เช็คสาขาไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 503);
        }

        if (! is_numeric($used) || (int) $used > $limit) {
            throw new LiveBranchException('วันนี้เช็คสาขาแบบสดครบจำนวนแล้ว กรุณาลองใหม่พรุ่งนี้', 429);
        }
    }

    /**
     * แปลงผลของ Google เป็นรูปแบบของเรา (null = คนละแบรนด์ / ปิดกิจการ / ไม่มีพิกัด)
     *
     * @return array<string, mixed>|null
     */
    private function present(mixed $place, string $match, float $lat, float $lng): ?array
    {
        $name = (string) data_get($place, 'displayName.text', '');
        $status = data_get($place, 'businessStatus');
        $placeLat = data_get($place, 'location.latitude');
        $placeLng = data_get($place, 'location.longitude');

        if (preg_match($match, $name) !== 1 || $status === 'CLOSED_PERMANENTLY' || ! DeliveryFeeCalculator::isValidCoordinate($placeLat, $placeLng)) {
            return null;
        }

        $open = data_get($place, 'currentOpeningHours.openNow');

        return [
            'place_id' => (string) data_get($place, 'id', ''),
            'name' => $name,
            'address' => data_get($place, 'formattedAddress'),
            'phone' => data_get($place, 'nationalPhoneNumber'),
            'latitude' => (float) $placeLat,
            'longitude' => (float) $placeLng,
            'distance_km' => round(DeliveryFeeCalculator::haversineKm($lat, $lng, (float) $placeLat, (float) $placeLng), 2),
            // null = ร้านไม่ได้ลงเวลาไว้
            'is_open' => $status === 'CLOSED_TEMPORARILY' ? false : (is_bool($open) ? $open : null),
            'temporarily_closed' => $status === 'CLOSED_TEMPORARILY',
            'opens_at' => data_get($place, 'currentOpeningHours.nextOpenTime'),
            'closes_at' => data_get($place, 'currentOpeningHours.nextCloseTime'),
            'google_maps_url' => data_get($place, 'googleMapsUri'),
        ];
    }
}
