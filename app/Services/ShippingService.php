<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ShippingRate;
use App\Models\VendorStore;
use Illuminate\Support\Collection;

/**
 * ShippingService - คำนวณค่าจัดส่งพัสดุ (แหล่งเดียวของตะกร้าเว็บ/แอป, หน้าสินค้า และแผงคำนวณราคาของร้าน)
 *
 * รองรับ 4 รูปแบบ (เลือกที่สินค้า):
 * 1. free          - ส่งฟรี (ร้านออกค่าส่งเอง)
 * 2. flat_rate     - ค่าส่งชิ้นแรก + ชิ้นถัดไปชิ้นละ (ร้านตั้งต่อสินค้า) · ชิ้นถัดไปว่าง/0 = คิดครั้งเดียวต่อรายการ
 * 3. weight_based  - ตามน้ำหนัก: ใช้ "กิโลแรก + กิโลถัดไป" ที่ร้านตั้งไว้ ถ้าร้านไม่ตั้งใช้อัตรามาตรฐานของระบบ
 * 4. store_default - ค่าส่งของร้าน (คิดครั้งเดียวต่อร้านต่อออเดอร์) ส่งฟรีเมื่อซื้อครบตามที่ร้านตั้ง
 *
 * ค่าที่ร้านไม่ได้ตั้ง (0/ว่าง) ใช้ค่ามาตรฐานของระบบ: ค่าส่ง ฿50, ส่งฟรีเมื่อครบ ฿500
 */
class ShippingService
{
    /**
     * ค่าจัดส่งเริ่มต้นของระบบ (บาท) — ใช้เมื่อร้านไม่ได้ตั้งค่าส่งเอง
     */
    const DEFAULT_SHIPPING_FEE = 50;

    /**
     * ยอดสั่งซื้อขั้นต่ำสำหรับจัดส่งฟรีของระบบ (บาท) — ใช้เมื่อร้านไม่ได้ตั้งเอง
     */
    const DEFAULT_FREE_SHIPPING_THRESHOLD = 500;

    /**
     * อัตราตามน้ำหนักสำรองของระบบ (ไม่มีแถวใน shipping_rates): ค่าเริ่มต้น + บาทต่อกิโล
     */
    const FALLBACK_WEIGHT_BASE_FEE = 40;

    const FALLBACK_WEIGHT_PER_KG_FEE = 15;

    /**
     * น้ำหนักสมมติเมื่อสินค้าไม่ได้กรอกน้ำหนัก (กก.)
     */
    const FALLBACK_WEIGHT_KG = 0.5;

    /**
     * ค่าส่งที่ร้านตั้ง (ถ้าคิดเงิน) ต้องเริ่มที่อย่างน้อยเท่านี้ (บาท) — 0/ว่าง ยังใช้ได้ (= ส่งฟรี/ใช้ค่ามาตรฐาน)
     *
     * เจ้าของ 2026-12-19: "พวกการตั้งค่าส่ง ต้องเริ่มต้นที่ 10 บาทขั้นต่ำ และเพิ่มขึ้นให้เหมาะสม"
     */
    const MIN_CHARGE_FEE = 10;

    /**
     * ปุ่มลัดค่าส่งในฟอร์มร้าน (บาท) — ขั้นละ 5 ช่วงต้น แล้วห่างขึ้นตามราคาขนส่งจริง
     *
     * @var array<int, int>
     */
    const FEE_PRESETS = [10, 15, 20, 25, 30, 40, 50, 60, 80, 100];

    private ?\App\Services\Pricing\PricingEngine $pricing = null;

    /**
     * ปุ่มลัด "กิโลถัดไปกิโลละ" (บาท)
     *
     * @var array<int, int>
     */
    const EXTRA_KG_PRESETS = [5, 10, 15, 20];

    /** @var array<string, VendorStore|null> แคชร้านต่อคำขอ (กัน query ซ้ำทุกรายการในตะกร้า) */
    private array $storeCache = [];

    /**
     * คำนวณค่าจัดส่งสำหรับสินค้าชิ้นเดียว (หนึ่งรายการ × จำนวน)
     *
     * @param  Product  $product  สินค้า
     * @param  int  $quantity  จำนวน
     * @param  string  $zone  โซนจัดส่ง (domestic/international)
     * @return float ค่าจัดส่ง
     */
    public function calculateForProduct(Product $product, int $quantity = 1, string $zone = 'domestic'): float
    {
        // สินค้าดิจิทัล ไม่มีค่าส่ง
        if ($product->is_virtual) {
            return 0;
        }

        $quantity = max(1, $quantity);
        $method = $product->shipping_method ?? 'store_default';

        return match ($method) {
            'free' => 0,
            'flat_rate' => $this->calculateFlatRate($product, $quantity),
            'weight_based' => $this->calculateWeightBased($product, $quantity, $zone),
            'store_default' => $this->calculateStoreDefault($product, $quantity),
            default => self::DEFAULT_SHIPPING_FEE,
        };
    }

    /**
     * คำนวณค่าจัดส่งสำหรับตะกร้าสินค้า (หลายรายการ)
     *
     * สินค้าแบบ "ใช้ค่าเริ่มต้นของร้าน" คิดค่าส่งร้านครั้งเดียวต่อร้าน (ไม่ใช่ทุกรายการ)
     * และส่งฟรีเมื่อยอดสินค้าแบบนี้ของร้านนั้นครบเกณฑ์ที่ร้านตั้ง
     *
     * @param  Collection  $cartItems  รายการสินค้าในตะกร้า (ต้องมี product relationship)
     * @param  string  $zone  โซนจัดส่ง
     * @return array ['total_shipping' => ค่าส่งรวม, 'breakdown' => รายละเอียดแต่ละรายการ]
     */
    public function calculateForCart(Collection $cartItems, string $zone = 'domestic'): array
    {
        $totalShipping = 0.0;
        $breakdown = [];
        $hasPhysicalProducts = false;
        $subtotal = 0.0;
        // กลุ่มสินค้า "ค่าเริ่มต้นของร้าน" แยกตามร้าน: [store, subtotal, index แรกใน breakdown]
        $storeDefaultGroups = [];

        foreach ($cartItems as $item) {
            $product = $item->product;
            if (! $product) {
                continue;
            }

            $quantity = max(1, (int) ($item->quantity ?? 1));
            $itemSubtotal = (float) ($product->price ?? 0) * $quantity;
            $subtotal += $itemSubtotal;

            if ($product->is_virtual) {
                $breakdown[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'shipping_fee' => 0,
                    'method' => 'virtual',
                ];

                continue;
            }

            $hasPhysicalProducts = true;
            $method = $product->shipping_method ?? 'store_default';

            if ($method === 'store_default') {
                $store = $this->storeFor($product);
                $key = $store ? 'store:'.$store->id : 'seller:'.(int) $product->seller_id;

                if (! isset($storeDefaultGroups[$key])) {
                    $storeDefaultGroups[$key] = ['store' => $store, 'subtotal' => 0.0, 'index' => count($breakdown)];
                }
                $storeDefaultGroups[$key]['subtotal'] += $itemSubtotal;

                // ค่าส่งของกลุ่มลงที่รายการแรกของร้านหลังวนครบ (ผลรวม breakdown = ค่าส่งรวมเสมอ)
                $breakdown[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'shipping_fee' => 0,
                    'method' => $method,
                    'quantity' => $quantity,
                ];

                continue;
            }

            $fee = $this->calculateForProduct($product, $quantity, $zone);

            $breakdown[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'shipping_fee' => $fee,
                'method' => $method,
                'quantity' => $quantity,
            ];

            $totalShipping += $fee;
        }

        foreach ($storeDefaultGroups as $group) {
            $fee = $group['subtotal'] >= self::storeFreeThreshold($group['store'])
                ? 0.0
                : self::storeFlatFee($group['store']);

            $breakdown[$group['index']]['shipping_fee'] = $fee;
            $totalShipping += $fee;
        }

        return [
            'total_shipping' => round($totalShipping, 2),
            'subtotal' => round($subtotal, 2),
            'has_physical' => $hasPhysicalProducts,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * ค่าที่กรอกต่ำกว่าค่าส่งขั้นต่ำหรือไม่ (มากกว่า 0 แต่ไม่ถึง MIN_CHARGE_FEE)
     */
    public static function belowMinimumFee(mixed $value): bool
    {
        return is_numeric($value) && (float) $value > 0 && (float) $value < self::MIN_CHARGE_FEE;
    }

    /**
     * กฎ validation แบบ closure: 0/ว่าง ผ่าน · คิดเงินต้องเริ่มที่ MIN_CHARGE_FEE (ใช้ในฟอร์มสินค้าเว็บ/แอป)
     */
    public static function minimumFeeRule(string $label): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($label) {
            if (self::belowMinimumFee($value)) {
                $fail($label.'ต้องเริ่มที่ ฿'.self::MIN_CHARGE_FEE.' ขึ้นไป (เว้นว่างถ้าจะใช้ค่ามาตรฐานของระบบ)');
            }
        };
    }

    /**
     * ตรวจค่าส่งขั้นต่ำหลายช่องพร้อมกัน (ใช้ร่วมกันทั้งเว็บ/แอป/ฟอร์มสินค้า)
     *
     * @param  array<string, mixed>  $data  ค่าที่ส่งมา
     * @param  array<string, string>  $labels  ชื่อช่อง => ชื่อภาษาไทยที่แสดงในข้อความ
     * @return array<string, string> ข้อความผิดพลาดรายช่อง
     */
    public static function minimumFeeErrors(array $data, array $labels): array
    {
        $errors = [];
        foreach ($labels as $field => $label) {
            if (array_key_exists($field, $data) && self::belowMinimumFee($data[$field])) {
                $errors[$field] = $label.'ต้องเริ่มที่ ฿'.self::MIN_CHARGE_FEE.' ขึ้นไป (เว้นว่างถ้าจะใช้ค่ามาตรฐานของระบบ)';
            }
        }

        return $errors;
    }

    /**
     * ร้านของสินค้า (ใช้ relation ที่โหลดไว้ก่อน ไม่งั้นค้นครั้งเดียวต่อร้านแล้วแคช)
     */
    public function storeFor(Product $product): ?VendorStore
    {
        if ($product->relationLoaded('store') && $product->getRelation('store')) {
            return $product->getRelation('store');
        }

        if ($product->store_id) {
            $key = 'id:'.$product->store_id;

            return $this->storeCache[$key] ??= VendorStore::find($product->store_id);
        }

        if ($product->seller_id) {
            $key = 'user:'.$product->seller_id;

            // "ร้านปัจจุบัน" ของผู้ขาย (ตัวเดียวกับที่ผูกสินค้าใหม่และด่าน has.vendor.store)
            return $this->storeCache[$key] ??= VendorStore::currentFor((int) $product->seller_id);
        }

        return null;
    }

    /**
     * ค่าส่งเริ่มต้นของร้านต่อออเดอร์ (ร้านไม่ได้ตั้ง/0 = ค่ามาตรฐานระบบ)
     */
    public static function storeFlatFee(?VendorStore $store): float
    {
        $fee = (float) ($store?->shipping_fee ?? 0);

        return round($fee > 0 ? $fee : (float) self::DEFAULT_SHIPPING_FEE, 2);
    }

    /**
     * ยอดซื้อขั้นต่ำที่ส่งฟรีของร้าน (ร้านไม่ได้ตั้ง/0 = ค่ามาตรฐานระบบ)
     */
    public static function storeFreeThreshold(?VendorStore $store): float
    {
        $threshold = (float) ($store?->free_shipping_threshold ?? 0);

        return round($threshold > 0 ? $threshold : (float) self::DEFAULT_FREE_SHIPPING_THRESHOLD, 2);
    }

    /**
     * ร้านตั้งอัตราค่าส่งตามน้ำหนักเองหรือยัง
     */
    public static function hasCustomWeightRates(?VendorStore $store): bool
    {
        return $store !== null && $store->weight_first_kg_fee !== null && is_numeric($store->weight_first_kg_fee);
    }

    /**
     * ค่าส่งตามน้ำหนักแบบที่ร้านตั้ง: กิโลแรก + (กิโลถัดไปที่เริ่มนับ × ค่ากิโลละ) — ปัดเศษกิโลขึ้นแบบขนส่งทั่วไป
     *
     * @example 2.3 กก., กิโลแรก 40, กิโลถัดไป 10 → 40 + ceil(1.3)×10 = 60
     */
    public static function storeWeightFee(VendorStore $store, float $totalKg): float
    {
        $first = max(0.0, (float) $store->weight_first_kg_fee);
        $extra = max(0.0, (float) ($store->weight_extra_kg_fee ?? 0));
        // ปัดทศนิยม 3 ตำแหน่งก่อน ceil กัน 1.0000001 กลายเป็น 2 กิโล
        $extraKg = (int) ceil(round(max(0.0, $totalKg - 1), 3));

        return round($first + $extraKg * $extra, 2);
    }

    /**
     * น้ำหนักจัดส่งต่อชิ้น (กก.): ช่อง "น้ำหนักจัดส่ง" → ช่อง "น้ำหนัก (กรัม)" ÷ 1000 → ค่าสมมติ 0.5 กก.
     */
    public static function productWeightKg(Product $product): float
    {
        $kg = (float) ($product->shipping_weight_kg ?? 0);
        if ($kg > 0) {
            return $kg;
        }

        $grams = (float) ($product->weight ?? 0);

        return $grams > 0 ? $grams / 1000 : self::FALLBACK_WEIGHT_KG;
    }

    /**
     * คำนวณค่าจัดส่งแบบค่าส่งเหมา: ชิ้นแรก + ชิ้นถัดไปชิ้นละ (ถ้าตั้งไว้)
     */
    protected function calculateFlatRate(Product $product, int $quantity): float
    {
        if ($this->reachedProductFreeMin($product, $quantity)) {
            return 0;
        }

        $fee = max(0.0, (float) ($product->shipping_fee ?? 0));
        $additional = max(0.0, (float) ($product->shipping_fee_additional ?? 0));

        return round($fee + $additional * ($quantity - 1), 2);
    }

    /**
     * คำนวณค่าจัดส่งตามน้ำหนัก (อัตราของร้านก่อน ไม่มีจึงใช้อัตราระบบ)
     */
    protected function calculateWeightBased(Product $product, int $quantity, string $zone): float
    {
        if ($this->reachedProductFreeMin($product, $quantity)) {
            return 0;
        }

        $totalWeight = self::productWeightKg($product) * $quantity;

        $store = $this->storeFor($product);
        if (self::hasCustomWeightRates($store)) {
            return self::storeWeightFee($store, $totalWeight);
        }

        // ดึง rate จากตาราง shipping_rates (อัตรามาตรฐานของระบบ)
        $rate = ShippingRate::where('zone', $zone)
            ->where('is_active', true)
            ->where('min_weight_kg', '<=', $totalWeight)
            ->where(function ($q) use ($totalWeight) {
                $q->where('max_weight_kg', '>=', $totalWeight)
                    ->orWhere('max_weight_kg', 0);
            })
            ->orderBy('sort_order')
            ->first();

        if (! $rate) {
            $fee = self::FALLBACK_WEIGHT_BASE_FEE + ($totalWeight * self::FALLBACK_WEIGHT_PER_KG_FEE);
        } else {
            $fee = $rate->base_fee + ($totalWeight * $rate->per_kg_fee);

            // จำกัดค่าส่งขั้นต่ำ/สูงสุด
            if ($rate->min_fee > 0 && $fee < $rate->min_fee) {
                $fee = $rate->min_fee;
            }
            if ($rate->max_fee > 0 && $fee > $rate->max_fee) {
                $fee = $rate->max_fee;
            }
        }

        return round($fee, 2);
    }

    /**
     * ค่าส่งตามค่าเริ่มต้นของร้าน (รายการเดียว) — ตะกร้าใช้ calculateForCart ซึ่งรวมทั้งร้านก่อน
     */
    protected function calculateStoreDefault(Product $product, int $quantity): float
    {
        $store = $this->storeFor($product);
        $itemTotal = (float) $product->price * $quantity;

        if ($itemTotal >= self::storeFreeThreshold($store)) {
            return 0;
        }

        return self::storeFlatFee($store);
    }

    /**
     * ยอดของรายการนี้ถึงเกณฑ์ "ส่งฟรีเมื่อซื้อครบ" ที่ตั้งไว้ที่สินค้าหรือยัง
     */
    private function reachedProductFreeMin(Product $product, int $quantity): bool
    {
        $min = (float) ($product->free_shipping_min_amount ?? 0);

        return $min > 0 && (float) $product->price * $quantity >= $min;
    }

    /**
     * ตรวจสอบว่าสินค้าจัดส่งฟรีหรือไม่ (สำหรับแสดงบน storefront)
     */
    public function isProductFreeShipping(Product $product): bool
    {
        if ($product->is_virtual) {
            return true;
        }

        return $this->calculateForProduct($product, 1) <= 0;
    }

    /**
     * ค่าส่งของสินค้าสำหรับแผงคำนวณราคาของร้าน (ลูกค้าซื้อ 1 และ 2 ชิ้น + เงื่อนไขส่งฟรี)
     *
     * @return array{method: string, fee_one: float, fee_two: float, free_min: float|null, label_th: string, note_th: string}
     */
    public function sellerPreview(Product $product): array
    {
        $method = $product->shipping_method ?? 'store_default';
        $store = $this->storeFor($product);
        $feeOne = $this->calculateForProduct($product, 1);
        $feeTwo = $this->calculateForProduct($product, 2);

        $freeMin = match ($method) {
            'store_default' => self::storeFreeThreshold($store),
            'flat_rate', 'weight_based' => (float) ($product->free_shipping_min_amount ?? 0) > 0
                ? (float) $product->free_shipping_min_amount
                : null,
            default => null,
        };

        $fmt = fn (float $n) => '฿'.number_format($n, $n == floor($n) ? 0 : 2);

        [$label, $note] = match ($method) {
            'free' => ['ส่งฟรี', 'ลูกค้าไม่จ่ายค่าส่ง ร้านออกค่าขนส่งเอง — อย่าลืมรวมค่าส่งไว้ในราคาสินค้า'],
            'flat_rate' => [
                'ค่าส่งเหมา',
                (float) ($product->shipping_fee_additional ?? 0) > 0
                    ? 'ชิ้นแรก '.$fmt((float) $product->shipping_fee).' ชิ้นถัดไปชิ้นละ '.$fmt((float) $product->shipping_fee_additional)
                    : 'คิดครั้งเดียวต่อรายการ ไม่ว่าลูกค้าซื้อกี่ชิ้น',
            ],
            'weight_based' => [
                'ตามน้ำหนัก',
                self::hasCustomWeightRates($store)
                    ? 'อัตราของร้าน: กิโลแรก '.$fmt((float) $store->weight_first_kg_fee).' กิโลถัดไปกิโลละ '.$fmt((float) ($store->weight_extra_kg_fee ?? 0))
                        .' · น้ำหนัก '.rtrim(rtrim(number_format(self::productWeightKg($product), 3), '0'), '.').' กก./ชิ้น'
                    : 'ร้านยังไม่ได้ตั้งอัตราตามน้ำหนัก ระบบใช้อัตรามาตรฐานไปก่อน (ตั้งได้ที่หน้าตั้งค่าร้าน)',
            ],
            default => [
                'ค่าเริ่มต้นของร้าน',
                'ค่าส่งร้าน '.$fmt(self::storeFlatFee($store)).' ต่อออเดอร์'
                    .((float) ($store?->shipping_fee ?? 0) > 0 ? '' : ' (ค่ามาตรฐานระบบ — ร้านยังไม่ได้ตั้ง)'),
            ],
        };

        return [
            'method' => $method,
            'fee_one' => round($feeOne, 2),
            'fee_two' => round($feeTwo, 2),
            'free_min' => $freeMin !== null ? round($freeMin, 2) : null,
            'label_th' => $label,
            'note_th' => $note,
        ];
    }

    /**
     * ข้อความจำนวนเงิน — จำนวนเต็มไม่แสดงทศนิยม มีสตางค์แสดงครบสองหลัก
     *
     * @example baht(40) → ฿40 · baht(42.8) → ฿42.80
     */
    public static function baht(float $amount): string
    {
        return '฿'.number_format($amount, abs($amount - round($amount)) < 0.005 ? 0 : 2);
    }

    /**
     * ค่าส่งที่ลูกค้าจ่ายจริงของสินค้านี้ (ร้านจด VAT = ค่าส่งที่ร้านตั้ง + VAT · ร้านไม่จด VAT = เท่าเดิม)
     */
    public function buyerFee(Product $product, float $fee): float
    {
        // จำตัวเดิมไว้ตลอดอายุของ service — หน้ารวมสินค้าเรียกทุกการ์ด ไม่ต้องหา Official Shop ใหม่ทุกครั้ง
        $engine = $this->pricing ??= app(\App\Services\Pricing\PricingEngine::class);

        return $fee > 0 ? $engine->priceWithVat($fee, $engine->productVatRate($product)) : 0.0;
    }

    /**
     * ดึงข้อมูลค่าจัดส่งสำหรับแสดงผลในหน้าสินค้า — ร้านจด VAT แสดงค่าส่งรวม VAT แล้ว (= ยอดที่ลูกค้าจ่ายตอนชำระ)
     *
     * @param  Product  $product  สินค้า
     * @return array ['is_free' => bool, 'label' => string, 'fee' => float|null, 'method' => string, 'badge_class' => string, 'details' => string]
     */
    public function getShippingDisplayInfo(Product $product): array
    {
        // สินค้าดิจิทัล
        if ($product->is_virtual) {
            return [
                'is_free' => true,
                'label' => 'สินค้าดิจิทัล - ไม่มีค่าจัดส่ง',
                'fee' => 0,
                'method' => 'virtual',
                'badge_class' => 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-700',
                'details' => 'ส่งมอบผ่านระบบอัตโนมัติ',
            ];
        }

        $method = $product->shipping_method ?? 'store_default';
        $withVat = fn (float $fee): float => $this->buyerFee($product, $fee);
        $baht = fn (float $amount): string => self::baht($amount);
        $freeBadge = 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-700';
        $paidBadge = 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-700';
        $freeMinText = (float) ($product->free_shipping_min_amount ?? 0) > 0
            ? 'ส่งฟรีเมื่อซื้อครบ ฿'.number_format((float) $product->free_shipping_min_amount, 0)
            : '';

        if ($method === 'free') {
            return [
                'is_free' => true,
                'label' => 'จัดส่งฟรี',
                'fee' => 0,
                'method' => 'free',
                'badge_class' => $freeBadge,
                'details' => 'สินค้านี้จัดส่งฟรีทุกออเดอร์',
            ];
        }

        if ($method === 'flat_rate') {
            $fee = $withVat((float) ($product->shipping_fee ?? 0));
            $additional = $withVat((float) ($product->shipping_fee_additional ?? 0));
            $details = $additional > 0
                ? 'ชิ้นแรก '.$baht($fee).' ชิ้นถัดไปชิ้นละ '.$baht($additional)
                : 'ค่าจัดส่งคงที่ '.$baht($fee).' ไม่ว่าซื้อกี่ชิ้น';

            return [
                'is_free' => $fee <= 0,
                'label' => $fee > 0 ? 'ค่าจัดส่ง '.$baht($fee) : 'จัดส่งฟรี',
                'fee' => $fee,
                'method' => 'flat_rate',
                'badge_class' => $fee > 0 ? $paidBadge : $freeBadge,
                'details' => $details.($freeMinText !== '' ? ' | '.$freeMinText : ''),
            ];
        }

        if ($method === 'weight_based') {
            $fee = $withVat($this->calculateForProduct($product, 1));

            return [
                'is_free' => $fee <= 0,
                'label' => 'ค่าส่งตามน้ำหนัก',
                'fee' => $fee,
                'method' => 'weight_based',
                'badge_class' => 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-900/30 dark:text-violet-300 dark:border-violet-700',
                'details' => 'น้ำหนัก '.number_format(self::productWeightKg($product), 1).' กก. - ค่าส่งประมาณ '.$baht($fee)
                    .($freeMinText !== '' ? ' | '.$freeMinText : ''),
            ];
        }

        // store_default — ใช้ค่าที่ร้านตั้ง (ไม่ได้ตั้ง = ค่ามาตรฐานระบบ)
        $store = $this->storeFor($product);
        $threshold = self::storeFreeThreshold($store);
        $fee = $withVat(self::storeFlatFee($store));

        return (float) $product->price >= $threshold
            ? [
                'is_free' => true,
                'label' => 'จัดส่งฟรี',
                'fee' => 0,
                'method' => 'store_default',
                'badge_class' => $freeBadge,
                'details' => 'ส่งฟรีเมื่อยอดสั่งซื้อจากร้านนี้ครบ ฿'.number_format($threshold, 0),
            ]
            : [
                'is_free' => false,
                'label' => 'ค่าจัดส่ง '.$baht($fee),
                'fee' => $fee,
                'method' => 'store_default',
                'badge_class' => $paidBadge,
                'details' => 'ส่งฟรีเมื่อยอดสั่งซื้อจากร้านนี้ครบ ฿'.number_format($threshold, 0),
            ];
    }
}
