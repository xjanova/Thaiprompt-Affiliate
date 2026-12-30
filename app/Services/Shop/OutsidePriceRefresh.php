<?php

namespace App\Services\Shop;

use App\Models\MarketplaceProduct;
use App\Models\MlmGlobalSetting;
use App\Models\Product;
use App\Support\LazadaDealSettings;
use App\Support\OutsideStockSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ราคา ค่าคอม และแต้มของสินค้าลิงก์ Lazada ตามคำตอบชุดเดียวกับที่ใช้ดูสต็อก (ไม่เรียก API เพิ่ม)
 *
 * ตัวนำเข้าเขียนราคาครั้งเดียวตอนนำเข้า ราคาจึงค้าง (30 ธ.ค. 2569 เทียบ 1,450 ชิ้นที่ Lazada ตอบ ราคาตรง 576)
 *
 * - ดีลที่ยังสดเป็นของ lazada:scan-deals ซึ่งยืนยันกับฟีดเองทุก 3 ชม. (ใช้ราคาที่สูงกว่าระหว่างฟีดกับหน้ารายการ) จึงไม่แตะ
 * - ฟีดไม่มีราคาก่อนลด ดังนั้นนอกช่วงดีลที่ยืนยันแล้วต้องไม่มีราคาขีดฆ่าหรือคำว่าลดกี่เปอร์เซ็นต์เหลืออยู่
 */
class OutsidePriceRefresh
{
    /** products.price เป็น decimal(10,2) */
    private const MAX_PRICE = 99_999_999.99;

    /** ท้ายคำโปรยที่ตัวกวาดดีลเคยใส่ไว้ เช่น " · ลด 80% บน Lazada" */
    private const DEAL_TEXT = '/(?: — | · )ลด \d+% บน Lazada$/u';

    private readonly bool $follow;

    private readonly Carbon $dealCutoff;

    /** แต้มต่อค่าคอม 1 บาท (สูตรเดียวกับตัวนำเข้า) */
    private readonly float $pvPerBaht;

    /** @var Collection<array-key, Collection<int, Product>> สินค้าบนหน้าร้าน แยกตามเลขสินค้า Lazada */
    private readonly Collection $shop;

    /**
     * @param  Collection<int, string>  $externalIds  เลขสินค้า Lazada ทั้งหมดของรอบนี้ (อ่านหน้าร้านครั้งเดียว)
     */
    public function __construct(Collection $externalIds)
    {
        $this->follow = OutsideStockSettings::followPrices();
        $this->dealCutoff = now()->subHours(LazadaDealSettings::freshHours());
        $this->pvPerBaht = (float) MlmGlobalSetting::get('lazada_affiliate_dividend_percent', 50) / 100 / max(0.01, (float) MlmGlobalSetting::get('commission_per_pv', 1));
        $this->shop = Product::where('is_affiliate', true)->where('external_platform', 'lazada')
            ->whereIn('external_product_id', $externalIds->map(fn ($id) => (string) $id))
            ->get(['id', 'external_product_id', 'price', 'store_price', 'compare_at_price', 'deal_verified_at', 'deal_discount_percent', 'commission_rate', 'pv_value', 'short_description'])
            ->groupBy('external_product_id');
    }

    /**
     * Lazada ตอบราคาชิ้นนี้มา — คืนว่าราคาที่เราโชว์อยู่ต่างจากคำตอบไหม (ปิดสวิตช์ไว้ = นับอย่างเดียว ไม่เขียน)
     *
     * @param  array<string, mixed>  $item  แถวจาก LazadaAffiliateService::getProductFeed()
     * @param  Collection<int, MarketplaceProduct>  $rows  แถวของสินค้านี้ในแคตตาล็อก
     */
    public function record(array $item, Collection $rows): bool
    {
        $price = round((float) ($item['price'] ?? 0), 2);
        $products = $this->shop->get((string) $item['product_id'], collect());
        $rows = $rows->where('fulfillment_mode', 'affiliate'); // ของที่เรารับมาขายเอง price คือทุน มีรอบซิงก์ของมันเอง
        $dealIsLive = ($products->isNotEmpty() ? $products : $rows)->contains(fn (Model $row) => $row->deal_verified_at?->gte($this->dealCutoff));
        if ($price <= 0 || $price > self::MAX_PRICE || $dealIsLive) {
            return false;
        }

        $changed = $products->concat($rows)->contains(fn (Model $row) => round((float) $row->price, 2) !== $price);
        if (! $this->follow) {
            return $changed;
        }

        $noDeal = ['deal_verified_at' => null, 'deal_discount_percent' => null];
        $rate = $item['raw']['totalCommissionRate'] ?? null; // เศษส่วน 0.05 = 5% · ไม่ส่งมา = ใช้อัตราเดิมกับราคาใหม่
        $commission = function (Model $row) use ($price, $rate): array {
            $percent = is_numeric($rate) ? round((float) $rate * 100, 2) : (float) $row->commission_rate;

            return [$percent, round($price * $percent / 100, 2)];
        };

        foreach ($rows as $row) {
            [$percent, $amount] = $commission($row);
            $this->write($row, ['price' => $price, 'original_price' => null, 'commission_rate' => $percent, 'commission_amount' => $amount] + $noDeal);
        }
        foreach ($products as $product) {
            [$percent, $amount] = $commission($product);
            $this->write($product, [
                'price' => $price,
                'store_price' => $product->store_price === null ? null : $price,
                'compare_at_price' => null,
                'commission_rate' => $percent,
                'pv_value' => round($amount * $this->pvPerBaht, 2),
                'short_description' => $product->short_description === null ? null : preg_replace(self::DEAL_TEXT, '', $product->short_description),
            ] + $noDeal);
        }

        return $changed;
    }

    /**
     * เขียนเฉพาะช่องที่ต่าง และไม่ทับดีลที่ตัวกวาดเพิ่งยืนยันระหว่างที่รอบนี้รอคำตอบ
     *
     * @param  array<string, mixed>  $values
     */
    private function write(Model $row, array $values): void
    {
        $row->forceFill($values);
        if ($row->isDirty()) {
            $row->newQuery()->whereKey($row->getKey())
                ->where(fn ($q) => $q->whereNull('deal_verified_at')->orWhere('deal_verified_at', '<', $this->dealCutoff))
                ->toBase()->update($row->getDirty() + ['updated_at' => now()]);
        }
    }
}
