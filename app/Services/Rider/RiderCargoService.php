<?php

namespace App\Services\Rider;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketOrderItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\RiderJob;
use App\Services\DeliveryFeeCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * ของที่ไรเดอร์ต้องส่ง + น้ำหนัก (2026-12-20)
 *
 * เจ้าของ: "ไรเดอร์ต้องรู้ว่าส่งอะไร มีรูปด้วย" + "ของหนักร้านต้องเพิ่มค่าไรเดอร์ ระบบต้องเตือน"
 *
 * - itemsFor()   รายการสินค้า (ชื่อ จำนวน รูป น้ำหนักต่อบรรทัด) + น้ำหนักรวมจากข้อมูลสินค้า
 *     ร้านค้า: Product.shipping_weight_kg → Product.weight (กรัม) ÷ 1000 · ไม่มีทั้งคู่ = ไม่ทราบ (ไม่เดา 0.5 กก. แบบค่าส่งพัสดุ)
 *     ตลาดไทยพร้อม: เดาจากหน่วยขาย (กก. / กรัม / ขีด / "500 กรัม") · หน่วยอื่น (ถุง/จาน/ชิ้น) = ไม่ทราบ → ให้ร้านกรอกเอง
 * - resolveWeight() น้ำหนักที่ใช้คิดค่าของหนัก = max(น้ำหนักจากสินค้า, น้ำหนักที่ร้านกรอก)
 *     ร้านกรอกต่ำกว่าที่สินค้าบอกไม่ได้ (กันเลี่ยงค่าของหนัก — ข้อมูลสินค้าผิดให้แก้ที่สินค้า)
 * - snapshotFor()  คัดลอกลง rider_jobs.cargo ตอนสร้างงาน → รายการงาน/ข้อเสนองานไม่ต้อง query สินค้าซ้ำ
 */
class RiderCargoService
{
    /** เก็บรายการของในงานไม่เกินกี่บรรทัด (ที่เหลือนับรวมใน item_count) */
    public const MAX_ITEMS = 20;

    /** น้ำหนักที่ร้านกรอกได้สูงสุด (กก.) — ตรงกับ validation ของทุกช่องทาง */
    public const MAX_INPUT_KG = 500;

    public function __construct(
        private readonly DeliveryFeeCalculator $fees,
    ) {}

    /**
     * รายการของ + น้ำหนักรวมจากข้อมูลสินค้า
     *
     * @return array{items: array<int, array{name: string, quantity: int, unit: ?string, image_url: ?string, weight_kg: ?float}>, item_count: int, computed_weight_kg: float, weight_known: bool, missing_weight_count: int}
     */
    public function itemsFor(Model $source): array
    {
        try {
            $lines = match (true) {
                $source instanceof Order => $this->orderLines($source),
                $source instanceof FreshMarketOrder => $this->freshLines($source),
                default => [],
            };
        } catch (\Throwable $e) {
            // อ่านรายการไม่ได้ไม่ควรทำให้เรียกไรเดอร์ล้ม — แค่ไม่มีรายการ/น้ำหนัก
            Log::warning('RiderCargo: cannot read items', ['source' => $source->getMorphClass().'#'.$source->getKey(), 'error' => $e->getMessage()]);
            $lines = [];
        }

        $total = 0.0;
        $missing = 0;
        foreach ($lines as $line) {
            if ($line['weight_kg'] === null) {
                $missing++;
            } else {
                $total += $line['weight_kg'];
            }
        }

        return [
            'items' => array_slice($lines, 0, self::MAX_ITEMS),
            'item_count' => count($lines),
            'computed_weight_kg' => round($total, 2),
            'weight_known' => $lines !== [] && $missing === 0,
            'missing_weight_count' => $missing,
        ];
    }

    /**
     * น้ำหนักที่ใช้คิดค่าของหนัก (กก.) = max(น้ำหนักจากสินค้า, ที่ร้านกรอกครั้งนี้ หรือที่ร้านกรอกไว้บนออเดอร์)
     *
     * @param  float|null  $entered  น้ำหนักที่ร้านกรอกครั้งนี้ (null = ไม่ได้กรอก)
     */
    public function resolveWeight(Model $source, ?float $entered = null, ?array $items = null): float
    {
        $items ??= $this->itemsFor($source);
        $computed = (float) $items['computed_weight_kg'];

        $own = $entered;
        if ($own === null || $own <= 0) {
            $stored = $source->getAttribute('rider_package_weight_kg');
            $own = is_numeric($stored) ? (float) $stored : 0.0;
        }

        return round(max($computed, min((float) self::MAX_INPUT_KG, max(0.0, $own))), 2);
    }

    /**
     * ข้อมูลน้ำหนักให้หน้าร้าน (ก่อนเรียกไรเดอร์) — แอป/เว็บใช้คำนวณตัวอย่างเมื่อร้านแก้น้ำหนัก
     * (server ตรวจซ้ำตอนเรียกไรเดอร์เสมอ)
     *
     * @return array<string, mixed>
     */
    public function shopQuote(Model $source): array
    {
        $items = $this->itemsFor($source);
        $weight = $this->resolveWeight($source, null, $items);
        $rule = $this->fees->weightRule($weight);
        $stored = $source->getAttribute('rider_package_weight_kg');

        return [
            'items' => $items['items'],
            'item_count' => $items['item_count'],
            'computed_weight_kg' => $items['computed_weight_kg'],
            'weight_known' => $items['weight_known'],
            'missing_weight_count' => $items['missing_weight_count'],
            'entered_weight_kg' => is_numeric($stored) && (float) $stored > 0 ? round((float) $stored, 2) : null,
            'weight_kg' => $rule['weight_kg'],
            'free_kg' => $rule['free_kg'],
            'per_kg' => $rule['per_kg'],
            'max_kg' => $rule['max_kg'],
            'min_bonus' => (float) \App\Services\ShippingService::MIN_CHARGE_FEE,
            'surcharge' => $rule['surcharge'],
            'required_bonus' => $rule['required_bonus'],
            'is_heavy' => $rule['is_heavy'],
            'is_overweight' => $rule['is_overweight'],
            'warning' => DeliveryFeeCalculator::weightWarning($rule),
            'max_input_kg' => (float) self::MAX_INPUT_KG,
        ];
    }

    /**
     * ข้อมูลของที่คัดลอกลงงานไรเดอร์ตอนสร้างงาน (rider_jobs.package_weight_kg + rider_jobs.cargo)
     *
     * @return array{package_weight_kg: ?float, cargo: array<string, mixed>}
     */
    public function snapshotFor(Model $source): array
    {
        $items = $this->itemsFor($source);
        $weight = $this->resolveWeight($source, null, $items);
        $rule = $this->fees->weightRule($weight);

        return [
            'package_weight_kg' => $rule['weight_kg'],
            'cargo' => [
                'items' => $items['items'],
                'item_count' => $items['item_count'],
                'weight_kg' => $rule['weight_kg'],
                // ร้านกรอก/ยืนยันน้ำหนักเอง หรือสินค้าทุกชิ้นมีน้ำหนัก = น้ำหนักเชื่อได้
                'weight_known' => $items['weight_known'] || is_numeric($source->getAttribute('rider_package_weight_kg')),
                'is_heavy' => $rule['is_heavy'],
                'is_overweight' => $rule['is_overweight'],
                'heavy_surcharge' => $rule['surcharge'],
                'max_kg' => $rule['max_kg'],
            ],
        ];
    }

    /**
     * ข้อมูลของสำหรับไรเดอร์ (ก่อนกดรับงานและในรายละเอียดงาน)
     *
     * งานเก่าที่ยังไม่มี snapshot: $allowLive = true (หน้ารายละเอียด) อ่านจากออเดอร์ต้นทางสด ๆ · รายการงานไม่ query เพิ่ม
     *
     * @return array{items: array<int, array<string, mixed>>, item_count: int, weight_kg: ?float, weight_known: bool, is_heavy: bool, is_overweight: bool, heavy_surcharge: float, max_kg: ?float, heavy_text: ?string}
     */
    public function riderPayload(RiderJob $job, bool $allowLive = false): array
    {
        $cargo = is_array($job->cargo) ? $job->cargo : null;

        if ($cargo === null && $allowLive) {
            $source = null;
            try {
                $source = $job->deliverableSource();
            } catch (\Throwable) {
                $source = null;
            }
            if ($source instanceof Model) {
                $cargo = $this->snapshotFor($source)['cargo'];
            }
        }

        $weight = isset($cargo['weight_kg']) && is_numeric($cargo['weight_kg']) ? round((float) $cargo['weight_kg'], 2) : null;
        $surcharge = round((float) ($cargo['heavy_surcharge'] ?? 0), 2);
        $isHeavy = (bool) ($cargo['is_heavy'] ?? false);
        $isOver = (bool) ($cargo['is_overweight'] ?? false);

        $heavyText = null;
        if ($weight !== null && ($isHeavy || $isOver)) {
            $kg = rtrim(rtrim(number_format($weight, 2), '0'), '.');
            $heavyText = ($isOver ? "หนักมาก {$kg} กก." : "ของหนัก {$kg} กก.")
                .($surcharge > 0 ? ' · ร้านเพิ่มค่าของหนัก ฿'.number_format($surcharge, 0).' (รวมในโบนัสร้าน)' : '');
        }

        return [
            'items' => array_values(array_map(fn ($i) => [
                'name' => (string) ($i['name'] ?? ''),
                'quantity' => (int) ($i['quantity'] ?? 0),
                'unit' => isset($i['unit']) && $i['unit'] !== '' ? (string) $i['unit'] : null,
                'image_url' => isset($i['image_url']) && $i['image_url'] !== '' ? (string) $i['image_url'] : null,
                'weight_kg' => isset($i['weight_kg']) && is_numeric($i['weight_kg']) ? round((float) $i['weight_kg'], 2) : null,
            ], (array) ($cargo['items'] ?? []))),
            'item_count' => (int) ($cargo['item_count'] ?? 0),
            'weight_kg' => $weight,
            'weight_known' => (bool) ($cargo['weight_known'] ?? false),
            'is_heavy' => $isHeavy,
            'is_overweight' => $isOver,
            'heavy_surcharge' => $surcharge,
            'max_kg' => isset($cargo['max_kg']) && is_numeric($cargo['max_kg']) ? (float) $cargo['max_kg'] : null,
            'heavy_text' => $heavyText,
        ];
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * รายการสินค้าของออเดอร์ร้านค้า (ไม่นับบรรทัดที่ยกเลิก/คืนเงิน)
     *
     * @return array<int, array{name: string, quantity: int, unit: ?string, image_url: ?string, weight_kg: ?float}>
     */
    private function orderLines(Order $order): array
    {
        $items = $order->items()
            ->with(['product' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'weight', 'shipping_weight_kg', 'main_image_url'])])
            ->get();

        $lines = [];
        foreach ($items as $item) {
            if (in_array($item->status, ['cancelled', 'refunded'], true)) {
                continue;
            }

            $qty = max(1, (int) $item->quantity);
            /** @var Product|null $product */
            $product = $item->relationLoaded('product') ? $item->product : null;
            $unitKg = $product ? self::productUnitKg($product) : null;

            $lines[] = [
                'name' => mb_substr(trim((string) $item->product_name) ?: 'สินค้า', 0, 120),
                'quantity' => $qty,
                'unit' => null,
                'image_url' => self::publicUrl($item->product_image) ?? $product?->main_image_url,
                'weight_kg' => $unitKg !== null ? round($unitKg * $qty, 2) : null,
            ];
        }

        return $lines;
    }

    /**
     * รายการสินค้าของออเดอร์ตลาดไทยพร้อม
     *
     * @return array<int, array{name: string, quantity: int, unit: ?string, image_url: ?string, weight_kg: ?float}>
     */
    private function freshLines(FreshMarketOrder $order): array
    {
        return $order->lineItems()->map(function (FreshMarketOrderItem $item) {
            $qty = max(1, (int) $item->quantity);
            $options = $item->optionsLabel();
            $unitKg = self::unitToKg($item->unit);

            return [
                'name' => mb_substr(trim((string) $item->title).($options !== '' ? " ({$options})" : ''), 0, 120) ?: 'สินค้าตลาดไทยพร้อม',
                'quantity' => $qty,
                'unit' => $item->unit ? mb_substr((string) $item->unit, 0, 30) : null,
                'image_url' => self::publicUrl($item->image_url),
                'weight_kg' => $unitKg !== null ? round($unitKg * $qty, 2) : null,
            ];
        })->values()->all();
    }

    /**
     * น้ำหนักต่อชิ้นของสินค้าร้านค้า (กก.) — null = ร้านไม่ได้กรอก
     */
    public static function productUnitKg(Product $product): ?float
    {
        $kg = (float) ($product->shipping_weight_kg ?? 0);
        if ($kg > 0) {
            return $kg;
        }

        $grams = (float) ($product->weight ?? 0);

        return $grams > 0 ? $grams / 1000 : null;
    }

    /**
     * เดาน้ำหนักต่อหน่วยขายของตลาดไทยพร้อม (กก.) จากชื่อหน่วย — เดาไม่ได้ = null
     *
     * "กก." / "กิโล" / "kg" = 1 · "ขีด" = 0.1 · "กรัม" / "g" = ÷1000 · มีตัวเลขนำหน้า เช่น "500 กรัม" / "2 กก." / "ถุงละ 1 กิโล"
     */
    public static function unitToKg(?string $unit): ?float
    {
        $unit = mb_strtolower(trim((string) $unit));
        if ($unit === '') {
            return null;
        }

        $factors = [
            'กิโลกรัม' => 1.0, 'กิโล' => 1.0, 'กก.' => 1.0, 'กก' => 1.0, 'kg' => 1.0,
            'ขีด' => 0.1,
            'กรัม' => 0.001, 'g' => 0.001, 'gram' => 0.001,
        ];

        foreach ($factors as $word => $factor) {
            // ตัวเลข (ถ้ามี) + หน่วย — ต้องเป็นคำทั้งคำ ("g" ไม่จับ "bag")
            $pattern = '/(?:(\d+(?:\.\d+)?)\s*)?'.preg_quote($word, '/').'(?![a-z])/u';
            if (! preg_match($pattern, $unit, $m)) {
                continue;
            }
            if ($word === 'g' || $word === 'gram') {
                // "g" ตัวเดียวต้องอยู่ติดตัวเลข เช่น "500g"
                if (empty($m[1])) {
                    continue;
                }
            }

            $amount = isset($m[1]) && $m[1] !== '' ? (float) $m[1] : 1.0;

            return $amount > 0 ? round($amount * $factor, 3) : null;
        }

        return null;
    }

    /**
     * พาธไฟล์/URL → URL ที่เปิดได้ (null = ไม่มีรูป)
     */
    public static function publicUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        try {
            return Storage::disk('public')->url($path);
        } catch (\Throwable) {
            return null;
        }
    }
}
