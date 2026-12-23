<?php

use App\Services\ThaiAmphoeLocator;
use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * จำเขต (อำเภอ) ของออเดอร์ไว้ตั้งแต่ตอนสั่งซื้อ
 *
 * ส่วนแบ่งกองคีย์แมนจ่ายตามเขตของร้าน แต่เงินแบ่งหลังพ้นระยะคืนสินค้าหลายวัน
 * ถ้าอ่านที่อยู่ร้านตอนแบ่ง ร้านที่แก้ที่อยู่ก่อนถึงวันแบ่งจะเปลี่ยนคนรับเงินได้
 *
 *  - ร้าน (vendor_stores / fresh_market_sellers): เขตของที่อยู่ร้านปัจจุบัน คิดใหม่เฉพาะตอนที่อยู่/หมุดเปลี่ยน
 *  - ออเดอร์ (orders / fresh_market_orders): คัดลอกจากร้านตอนสั่ง · 0000 = ตอนสั่งไม่รู้เขต · null = ออเดอร์เก่า
 */
return new class extends Migration
{
    use SafeMigration;

    private const TABLES = ['orders', 'fresh_market_orders', 'vendor_stores', 'fresh_market_sellers'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $this->safeAddColumn($table, $name, 'zone_amp_code', fn ($t) => $t->string('zone_amp_code', 4)->nullable());
            });
        }

        // เติมเขตให้ร้านที่มีอยู่แล้ว — ล้มไม่ได้ทำให้ deploy ล้ม: ออเดอร์ใหม่คิดเขตของร้านที่ยังว่างให้เอง
        try {
            $this->fillShops('vendor_stores', ['pickup_latitude', 'pickup_longitude', 'store_city', 'store_state']);
            $this->fillShops('fresh_market_sellers', ['latitude', 'longitude', 'district', 'province']);
            $this->fillRecentOrders();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: string}  $columns  ละติจูด, ลองจิจูด, อำเภอ, จังหวัด
     */
    private function fillShops(string $table, array $columns): void
    {
        $locator = app(ThaiAmphoeLocator::class);
        [$lat, $lng, $district, $province] = $columns;

        DB::table($table)->select(['id', ...$columns])
            ->whereNull('zone_amp_code')
            ->where(fn ($q) => $q->whereNotNull($lat)->orWhereNotNull($province))
            ->chunkById(200, function ($shops) use ($table, $locator, $lat, $lng, $district, $province) {
                foreach ($shops as $shop) {
                    $code = $locator->locate(
                        $shop->{$lat} !== null ? (float) $shop->{$lat} : null,
                        $shop->{$lng} !== null ? (float) $shop->{$lng} : null,
                        $shop->{$district},
                        $shop->{$province},
                    );
                    if ($code !== null) {
                        DB::table($table)->where('id', $shop->id)->update(['zone_amp_code' => $code]);
                    }
                }
            });
    }

    /**
     * ออเดอร์ที่สั่งก่อน deploy และอาจยังไม่ได้แบ่งเงิน: จำเขตของร้านวันนี้ไว้เลย ร้านแก้ที่อยู่หลังจากนี้เงินจะได้ไม่ย้ายเขต
     *
     * ร้านที่ยังไม่รู้เขตปล่อยว่างไว้ · ร้านอาหารเคลื่อนที่ใช้จุดรับของจริงตอนแบ่งเงิน ไม่ใช้ที่อยู่ที่ลงทะเบียน
     */
    private function fillRecentOrders(): void
    {
        foreach ([['orders', 'vendor_stores', 'store_id'], ['fresh_market_orders', 'fresh_market_sellers', 'seller_id']] as [$orders, $shops, $key]) {
            DB::table($orders)->join($shops, $shops.'.id', '=', $orders.'.'.$key)
                ->whereNull($orders.'.zone_amp_code')
                ->whereNotNull($shops.'.zone_amp_code')
                ->where($orders.'.created_at', '>=', now()->subDays(90))
                ->when($shops === 'fresh_market_sellers', fn ($q) => $q->where($shops.'.is_mobile', false))
                ->update([$orders.'.zone_amp_code' => DB::raw($shops.'.zone_amp_code')]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            $this->safeDropColumn($name, ['zone_amp_code']);
        }
    }
};
