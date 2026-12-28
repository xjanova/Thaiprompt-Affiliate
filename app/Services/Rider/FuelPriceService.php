<?php

namespace App\Services\Rider;

use App\Models\Setting;
use App\Services\DeliveryFeeCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ⛽ ราคาน้ำมันขายปลีกจากผู้ค้าน้ำมันโดยตรง (เจ้าของสั่ง 2026-12-28: ดึงอัตโนมัติทุกวันจากแหล่งเชื่อถือได้)
 *
 * - หลัก: ปตท. (OR) · เทียบและเติม E85: บางจาก — ราคา กทม. ไม่รวมภาษีบำรุงท้องถิ่น
 * - สองแหล่งต่างกันเกินกำหนด หรือมีแหล่งเดียวแล้วราคากระโดดผิดปกติ → คงราคาเดิม ไม่เดา
 * - ดึงไม่ได้ → คงราคาเดิม หน้าแอดมินเตือนเมื่อขาดการอัปเดตเกิน STALE_HOURS
 * - LPG, NGV และไฟฟ้า ไม่มีในสองแหล่งนี้ แอดมินกรอกเอง
 */
class FuelPriceService
{
    /** เชื้อเพลิงที่ดึงอัตโนมัติ */
    public const AUTO_FUELS = ['gasohol_95', 'gasohol_91', 'gasoline_95', 'e20', 'e85', 'diesel', 'diesel_b20'];

    public const AUTO_KEY = 'rider.fuel_price_auto';

    private const META_KEY = 'rider.fuel_price_meta';

    private const PTT_URL = 'https://orapiweb.pttor.com/oilservice/OilPrice.asmx';

    private const BANGCHAK_URL = 'https://oil-price.bangchak.co.th/ApiOilPrice2/th';

    /** ชื่อสินค้าของ ปตท. → รหัสเชื้อเพลิงของเรา (ไม่ใช้เกรดพรีเมียม) */
    private const PTT_PRODUCTS = [
        'Gasohol 95' => 'gasohol_95',
        'Gasohol 91' => 'gasohol_91',
        'Gasoline 95' => 'gasoline_95',
        'Gasohol E20' => 'e20',
        'Gasohol E85' => 'e85',
        'Diesel' => 'diesel',
        'Diesel B20' => 'diesel_b20',
    ];

    /** ขึ้นต้นชื่อสินค้าของบางจาก → รหัสเชื้อเพลิงของเรา */
    private const BANGCHAK_PRODUCTS = [
        'แก๊สโซฮอล์ 95' => 'gasohol_95',
        'แก๊สโซฮอล์ 91' => 'gasohol_91',
        'แก๊สโซฮอล์ E20' => 'e20',
        'แก๊สโซฮอล์ E85' => 'e85',
        'ไฮดีเซล' => 'diesel',
        'ดีเซล B20' => 'diesel_b20',
    ];

    private const MIN_PRICE = 10.0;

    private const MAX_PRICE = 100.0;

    /** สองแหล่งต่างกันได้ไม่เกิน (บาท/ลิตร) */
    private const MAX_GAP = 2.0;

    /** มีแหล่งเดียว: เปลี่ยนจากราคาเดิมได้ไม่เกินสัดส่วนนี้ */
    private const MAX_JUMP = 0.35;

    private const STALE_HOURS = 48;

    /** แอดมินเปิดดึงราคาอัตโนมัติอยู่หรือไม่ */
    public function enabled(): bool
    {
        return (new DeliveryFeeCalculator)->boolSetting(self::AUTO_KEY);
    }

    /**
     * ดึงราคาล่าสุดแล้วบันทึก
     *
     * @return array{ok: bool, prices: array<string, float>, held: array<int, string>, sources: array<int, string>}
     */
    public function sync(): array
    {
        $ptt = $this->fetch('ptt', fn () => $this->fetchPtt());
        $bangchak = $this->fetch('bangchak', fn () => $this->fetchBangchak());
        $sources = array_keys(array_filter(['ปตท. (OR)' => $ptt, 'บางจาก' => $bangchak]));

        if ($sources === []) {
            Log::error('FuelPrice: ดึงราคาไม่ได้ทั้งสองแหล่ง ใช้ราคาเดิมต่อ');

            return ['ok' => false, 'prices' => [], 'held' => [], 'sources' => []];
        }

        $config = new DeliveryFeeCalculator;
        $prices = [];
        $held = [];
        foreach (self::AUTO_FUELS as $fuel) {
            $price = $this->decide($ptt[$fuel] ?? null, $bangchak[$fuel] ?? null, $config->floatSetting('rider.fuel_price_'.$fuel));
            if ($price === null) {
                $held[] = $fuel;
            } else {
                $prices[$fuel] = $price;
            }
        }

        if ($held !== []) {
            Log::warning('FuelPrice: คงราคาเดิมบางรายการ', ['held' => $held, 'ptt' => $ptt, 'bangchak' => $bangchak]);
        }
        if ($prices === []) {
            return ['ok' => false, 'prices' => [], 'held' => $held, 'sources' => $sources];
        }

        DB::transaction(function () use ($prices, $held, $sources) {
            foreach ($prices as $fuel => $price) {
                Setting::set('rider.fuel_price_'.$fuel, (string) $price, 'float', 'rider');
            }
            Setting::set(self::META_KEY, json_encode([
                'synced_at' => now()->toIso8601String(),
                'sources' => $sources,
                'held' => $held,
            ], JSON_UNESCAPED_UNICODE), 'json', 'rider');
        });

        return ['ok' => true, 'prices' => $prices, 'held' => $held, 'sources' => $sources];
    }

    /**
     * สถานะสำหรับหน้าแอดมิน
     *
     * @return array{synced_at: ?Carbon, sources: array<int, string>, held: array<int, string>, stale: bool}
     */
    public function status(): array
    {
        $meta = json_decode((string) Setting::query()->where('key', self::META_KEY)->value('value'), true) ?: [];
        $syncedAt = isset($meta['synced_at']) ? Carbon::parse($meta['synced_at']) : null;

        return [
            'synced_at' => $syncedAt,
            'sources' => $meta['sources'] ?? [],
            'held' => array_map(fn ($fuel) => VehicleSpec::FUELS[$fuel] ?? $fuel, $meta['held'] ?? []),
            'stale' => $syncedAt !== null && $syncedAt->lt(now()->subHours(self::STALE_HOURS)),
        ];
    }

    /** ราคาที่เชื่อได้ — null = คงราคาเดิม */
    private function decide(?float $main, ?float $check, float $current): ?float
    {
        if ($main !== null && $check !== null) {
            return abs($main - $check) <= self::MAX_GAP ? $main : null;
        }

        $only = $main ?? $check;
        if ($only === null || ($current > 0 && abs($only - $current) / $current > self::MAX_JUMP)) {
            return null;
        }

        return $only;
    }

    /**
     * @param  callable(): array<string, float>  $read
     * @return array<string, float>
     */
    private function fetch(string $source, callable $read): array
    {
        try {
            return array_filter($read(), fn (float $price) => $price >= self::MIN_PRICE && $price <= self::MAX_PRICE);
        } catch (\Throwable $e) {
            Log::warning('FuelPrice: ดึงราคาไม่สำเร็จ', ['source' => $source, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @return array<string, float>
     */
    private function fetchPtt(): array
    {
        $body = '<?xml version="1.0" encoding="utf-8"?>'
            .'<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
            .'<CurrentOilPrice xmlns="http://www.pttor.com"><Language>en</Language></CurrentOilPrice>'
            .'</soap:Body></soap:Envelope>';

        $response = Http::timeout(20)->retry(2, 1000)
            ->withHeaders(['SOAPAction' => 'http://www.pttor.com/CurrentOilPrice'])
            ->withBody($body, 'text/xml; charset=utf-8')
            ->post(self::PTT_URL)
            ->throw();

        if (! preg_match('~<CurrentOilPriceResult>(.*?)</CurrentOilPriceResult>~s', $response->body(), $match)) {
            throw new \RuntimeException('รูปแบบข้อมูล ปตท. เปลี่ยนไป');
        }
        $xml = simplexml_load_string(html_entity_decode($match[1], ENT_QUOTES | ENT_XML1, 'UTF-8'), options: LIBXML_NONET | LIBXML_NOERROR);
        if ($xml === false) {
            throw new \RuntimeException('อ่านข้อมูล ปตท. ไม่ได้');
        }

        $prices = [];
        foreach ($xml->FUEL as $row) {
            $fuel = self::PTT_PRODUCTS[trim((string) $row->PRODUCT)] ?? null;
            if ($fuel !== null && is_numeric(trim((string) $row->PRICE))) {
                $prices[$fuel] = round((float) trim((string) $row->PRICE), 2);
            }
        }

        return $prices;
    }

    /**
     * @return array<string, float>
     */
    private function fetchBangchak(): array
    {
        $data = Http::timeout(20)->retry(2, 1000)->acceptJson()->get(self::BANGCHAK_URL)->throw()->json();
        $rows = json_decode((string) ($data[0]['OilList'] ?? ''), true);
        if (! is_array($rows)) {
            throw new \RuntimeException('รูปแบบข้อมูลบางจากเปลี่ยนไป');
        }

        $prices = [];
        foreach ($rows as $row) {
            foreach (self::BANGCHAK_PRODUCTS as $name => $fuel) {
                if (str_starts_with(trim((string) ($row['OilName'] ?? '')), $name) && is_numeric($row['PriceToday'] ?? null)) {
                    $prices[$fuel] = round((float) $row['PriceToday'], 2);
                }
            }
        }

        return $prices;
    }
}
