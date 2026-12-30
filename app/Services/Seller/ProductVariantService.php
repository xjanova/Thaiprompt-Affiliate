<?php

namespace App\Services\Seller;

use App\Models\MlmProductPv;
use App\Models\Product;
use App\Models\Sourcing\SourcedProduct;
use App\Services\Pricing\PricingEngine;
use App\Services\Shop\OutsideProductMerger;
use App\Support\TransactionGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * ระบบตัวเลือกสินค้า (สี / ขนาด) — 2026-12-20
 *
 * โครงข้อมูล
 *   - สินค้าหลัก: products.variant_options = [{"name":"สี","values":["แดง","ดำ"]}, ...] (ไม่เกิน 2 กลุ่ม)
 *   - ตัวเลือกแต่ละแบบ = แถวสินค้าลูก (parent_product_id) มีราคาร้าน/สต็อก/SKU ของตัวเอง
 *     ซ่อนจากรายการสินค้าเสมอ (is_hidden) · ซื้อได้ตามสถานะของสินค้าหลัก (Product::purchaseBlockReason)
 *   - ตะกร้า/ชำระเงิน/ตัดสต็อก/ออเดอร์ ใช้ product_id ของแถวลูกตามปกติ (ไม่ต้องแก้ท่อเงิน)
 *   - สินค้าหลัก: stock_quantity = ผลรวมสต็อกตัวเลือกที่เปิดขาย · store_price = ราคาต่ำสุด (แสดงบนการ์ด)
 *
 * ข้อมูลจากฟอร์ม (ช่องซ่อน variants_json)
 *   {"enabled":true,
 *    "options":[{"name":"สี","values":["แดง","ดำ"]}],
 *    "rows":[{"values":["แดง"],"price":"199","stock":"5","orig_stock":"5","sku":"","active":true}]}
 */
class ProductVariantService
{
    public const MAX_GROUPS = 2;

    public const MAX_VALUES = 100;

    public const MAX_COMBINATIONS = 100;

    public const MAX_NAME = 30;

    public const MAX_VALUE = 80;

    public const MAX_STOCK = 1000000;

    /**
     * อ่าน + ตรวจข้อมูลตัวเลือกจากฟอร์ม
     *
     * @return array{enabled: bool, options: array<int, array{name: string, values: array<int, string>}>, rows: array<string, array<string, mixed>>}
     *
     * @throws ValidationException
     */
    public function parsePayload(?string $json, float $defaultPrice): array
    {
        $off = ['enabled' => false, 'options' => [], 'rows' => []];
        if ($json === null || trim($json) === '') {
            return $off;
        }

        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw ValidationException::withMessages(['variants' => 'ข้อมูลตัวเลือกสินค้าไม่ถูกต้อง กรุณาลองใหม่']);
        }
        if (empty($data['enabled'])) {
            return $off;
        }

        $options = $this->normalizeOptions($data['options'] ?? []);
        $combos = $this->combinations($options);
        if (count($combos) > self::MAX_COMBINATIONS) {
            throw ValidationException::withMessages(['variants' => 'ตัวเลือกรวมกันได้ไม่เกิน '.self::MAX_COMBINATIONS.' แบบ']);
        }

        $given = [];
        foreach ((array) ($data['rows'] ?? []) as $row) {
            if (! is_array($row) || ! is_array($row['values'] ?? null)) {
                continue;
            }
            $values = array_map(fn ($v) => $this->clean((string) (is_scalar($v) ? $v : '')), array_values($row['values']));
            $given[self::signature($values)] = $row;
        }

        $rows = [];
        foreach ($combos as $index => $values) {
            $signature = self::signature($values);
            $row = $given[$signature] ?? [];
            $label = self::label($values);

            $price = $row['price'] ?? $defaultPrice;
            if (! is_numeric($price) || (float) $price <= 0 || (float) $price > SellerProductService::MAX_PRICE) {
                throw ValidationException::withMessages(['variants' => "ราคาของตัวเลือก \"{$label}\" ต้องมากกว่า 0 และไม่เกิน ".number_format(SellerProductService::MAX_PRICE).' บาท']);
            }

            $stock = $row['stock'] ?? 0;
            if ($stock === '' || $stock === null) {
                $stock = 0;
            }
            if (! is_numeric($stock) || (int) $stock != $stock || (int) $stock < 0 || (int) $stock > self::MAX_STOCK) {
                throw ValidationException::withMessages(['variants' => "สต็อกของตัวเลือก \"{$label}\" ต้องเป็นจำนวนเต็ม 0 ถึง ".number_format(self::MAX_STOCK)]);
            }

            $origStock = $row['orig_stock'] ?? null;
            $sku = $this->clean((string) (is_scalar($row['sku'] ?? null) ? $row['sku'] : ''));
            if (mb_strlen($sku) > 100) {
                throw ValidationException::withMessages(['variants' => "SKU ของตัวเลือก \"{$label}\" ยาวเกิน 100 ตัวอักษร"]);
            }

            $rows[$signature] = [
                'values' => $values,
                'label' => $label,
                'sort' => $index,
                'price' => round((float) $price, 2),
                'stock' => (int) $stock,
                'orig_stock' => is_numeric($origStock) ? (int) $origStock : null,
                'sku' => $sku,
                'active' => ! array_key_exists('active', $row) || filter_var($row['active'], FILTER_VALIDATE_BOOLEAN),
            ];
        }

        if (! collect($rows)->contains(fn ($r) => $r['active'])) {
            throw ValidationException::withMessages(['variants' => 'ต้องเปิดขายอย่างน้อย 1 ตัวเลือก']);
        }

        $skus = collect($rows)->pluck('sku')->filter()->map(fn ($s) => mb_strtolower($s));
        if ($skus->count() !== $skus->unique()->count()) {
            throw ValidationException::withMessages(['variants' => 'SKU ของตัวเลือกซ้ำกัน กรุณาแก้ให้ไม่ซ้ำ']);
        }

        return ['enabled' => true, 'options' => $options, 'rows' => $rows];
    }

    /**
     * @return array<int, array{name: string, values: array<int, string>}>
     *
     * @throws ValidationException
     */
    public function normalizeOptions(mixed $input): array
    {
        $groups = [];
        $names = [];

        foreach (array_values(is_array($input) ? $input : []) as $group) {
            if (! is_array($group)) {
                continue;
            }
            $name = $this->clean((string) (is_scalar($group['name'] ?? null) ? $group['name'] : ''));
            $values = [];
            $seen = [];
            foreach ((array) ($group['values'] ?? []) as $value) {
                $value = $this->clean((string) (is_scalar($value) ? $value : ''));
                if ($value === '') {
                    continue;
                }
                if (mb_strlen($value) > self::MAX_VALUE) {
                    throw ValidationException::withMessages(['variants' => "ตัวเลือก \"{$value}\" ยาวเกิน ".self::MAX_VALUE.' ตัวอักษร']);
                }
                $key = mb_strtolower($value);
                if (isset($seen[$key])) {
                    throw ValidationException::withMessages(['variants' => "ตัวเลือก \"{$value}\" ซ้ำกันในกลุ่ม \"{$name}\""]);
                }
                $seen[$key] = true;
                $values[] = $value;
            }

            if ($name === '' && $values === []) {
                continue; // กลุ่มว่างที่ยังไม่ได้กรอก
            }
            if ($name === '') {
                throw ValidationException::withMessages(['variants' => 'กรุณาตั้งชื่อกลุ่มตัวเลือก เช่น สี หรือ ขนาด']);
            }
            if (mb_strlen($name) > self::MAX_NAME) {
                throw ValidationException::withMessages(['variants' => "ชื่อกลุ่ม \"{$name}\" ยาวเกิน ".self::MAX_NAME.' ตัวอักษร']);
            }
            if (isset($names[mb_strtolower($name)])) {
                throw ValidationException::withMessages(['variants' => "ชื่อกลุ่ม \"{$name}\" ซ้ำกัน"]);
            }
            if ($values === []) {
                throw ValidationException::withMessages(['variants' => "กลุ่ม \"{$name}\" ต้องมีตัวเลือกอย่างน้อย 1 ค่า"]);
            }
            if (count($values) > self::MAX_VALUES) {
                throw ValidationException::withMessages(['variants' => "กลุ่ม \"{$name}\" มีตัวเลือกได้ไม่เกิน ".self::MAX_VALUES.' ค่า']);
            }

            $names[mb_strtolower($name)] = true;
            $groups[] = ['name' => $name, 'values' => $values];
        }

        if ($groups === []) {
            throw ValidationException::withMessages(['variants' => 'กรุณาเพิ่มกลุ่มตัวเลือกอย่างน้อย 1 กลุ่ม หรือปิดการใช้ตัวเลือก']);
        }
        if (count($groups) > self::MAX_GROUPS) {
            throw ValidationException::withMessages(['variants' => 'ตั้งกลุ่มตัวเลือกได้ไม่เกิน '.self::MAX_GROUPS.' กลุ่ม']);
        }

        return $groups;
    }

    /**
     * ทุกแบบที่เป็นไปได้ เรียงตามลำดับกลุ่ม
     *
     * @param  array<int, array{name: string, values: array<int, string>}>  $options
     * @return array<int, array<int, string>>
     */
    public function combinations(array $options): array
    {
        $result = [[]];
        foreach ($options as $group) {
            $next = [];
            foreach ($result as $prefix) {
                foreach ($group['values'] as $value) {
                    $next[] = array_merge($prefix, [$value]);
                }
            }
            $result = $next;
        }

        return $options === [] ? [] : $result;
    }

    /**
     * @param  array<int, string>  $values
     */
    public static function signature(array $values): string
    {
        return sha1(json_encode(array_map(fn ($v) => mb_strtolower(trim((string) $v)), array_values($values)), JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<int, string>  $values
     */
    public static function label(array $values): string
    {
        return implode(' / ', array_map('strval', $values));
    }

    /**
     * บันทึกตัวเลือกของสินค้าหลัก (เรียกภายใน transaction ของการบันทึกสินค้า)
     *
     * @param  array{enabled: bool, options: array, rows: array<string, array<string, mixed>>}  $payload
     *
     * @throws ValidationException สต็อกตัวเลือกเปลี่ยนระหว่างแก้ไข / SKU ชนสินค้าอื่น
     */
    public function sync(Product $parent, array $payload): void
    {
        // สินค้าลิงก์ร้านต้นทางที่รวมไว้: แต่ละแบบเป็นหน้าขายของตัวเองบน Lazada แก้จากฟอร์มร้านไม่ได้
        if ($this->isOutsideGroup($parent)) {
            $this->refreshParent($parent);

            return;
        }

        if (! $payload['enabled']) {
            $this->disable($parent);

            return;
        }

        // โหลดค่าจริงจากฐานข้อมูล (สินค้าที่เพิ่งสร้างยังไม่มีค่าเริ่มต้นของคอลัมน์ เช่น low_stock_threshold)
        $parent->refresh();

        $existing = Product::withTrashed()
            ->where('parent_product_id', $parent->id)
            ->lockForUpdate()
            ->get()
            ->keyBy('variant_signature');

        $this->assertSkusFree($parent, $payload['rows'], $existing);

        $products = app(SellerProductService::class);
        // ร้านทางการ: ราคาที่กรอก = ราคาที่ลูกค้าจ่าย ไม่มีราคาร้านแยก
        $official = app(PricingEngine::class)->isOfficialProduct($parent);
        $keep = [];

        foreach ($payload['rows'] as $signature => $row) {
            /** @var Product|null $child */
            $child = $existing->get($signature);
            $isNew = $child === null;
            $child ??= new Product;

            if (! $isNew && $child->trashed()) {
                $child->restore();
            }

            $fill = $this->sharedFields($parent) + [
                'name' => mb_substr($parent->name.' ('.$row['label'].')', 0, 255),
                'variant_values' => $row['values'],
                'variant_label' => mb_substr($row['label'], 0, 191),
                'variant_signature' => $signature,
                'variant_sort' => $row['sort'],
                'store_price' => $official ? null : $row['price'],
                'price' => $row['price'],
                'is_active' => $row['active'],
            ];

            // กันเขียนทับสต็อกที่ขายไประหว่างแก้ไข (แบบเดียวกับสต็อกของสินค้าหลัก)
            $writeStock = $isNew || $row['orig_stock'] === null || $row['stock'] !== $row['orig_stock'];
            if (! $isNew && $writeStock && $row['orig_stock'] !== null && (int) $child->stock_quantity !== $row['orig_stock']) {
                throw ValidationException::withMessages([
                    'variants' => "สต็อกของตัวเลือก \"{$row['label']}\" เปลี่ยนระหว่างที่แก้ไข (ตอนนี้เหลือ ".number_format((int) $child->stock_quantity).' ชิ้น) กรุณาตรวจสอบแล้วบันทึกอีกครั้ง',
                ]);
            }
            if ($writeStock) {
                $fill['stock_quantity'] = $row['stock'];
                $fill['stock_status'] = $row['stock'] > 0 ? 'in_stock' : 'out_of_stock';
            }

            if ($row['sku'] !== '') {
                $fill['sku'] = $row['sku'];
            } elseif ($isNew || blank($child->sku)) {
                $fill['sku'] = $this->autoSku($parent, $row['sort']);
            }

            $child->forceFill($fill);
            if ($isNew) {
                $child->slug = Product::generateUniqueSlug((string) $fill['name']);
            }
            $child->save();
            $products->syncOnlinePrice($child);

            $keep[] = $child->id;
        }

        // ตัวเลือกที่ถูกเอาออกจากตาราง → ลบแบบกู้คืนได้ (ออเดอร์เก่ายังอ้างอิงได้ · ตะกร้าที่ค้างจะซื้อไม่ได้)
        Product::where('parent_product_id', $parent->id)
            ->whereNotIn('id', $keep ?: [0])
            ->get()
            ->each(fn (Product $old) => $old->delete());

        $parent->forceFill([
            'variant_options' => $payload['options'],
            'has_variants' => true,
        ])->saveQuietly();

        $this->mirrorPv($parent);
        $this->refreshParent($parent);
    }

    /**
     * เลิกใช้ตัวเลือก → ลบแถวตัวเลือกทั้งหมด (กู้คืนได้) สินค้าหลักกลับมาขายตรงด้วยราคา/สต็อกของตัวเอง
     */
    public function disable(Product $parent): void
    {
        if (! $parent->hasVariantOptions() && ! Product::where('parent_product_id', $parent->id)->exists()) {
            return;
        }

        $this->deleteChildren($parent);
        $parent->forceFill(['variant_options' => null, 'has_variants' => false])->saveQuietly();
    }

    public function deleteChildren(Product $parent): void
    {
        Product::where('parent_product_id', $parent->id)->get()->each(fn (Product $child) => $child->delete());
    }

    /**
     * ส่งค่าที่ใช้ร่วมจากสินค้าหลักไปทุกตัวเลือก (หลังแก้ชื่อ/หมวด/ค่าส่ง/ร้าน ฯลฯ ของสินค้าหลัก)
     */
    public function propagate(Product $parent): void
    {
        // ตัวเลือกของสินค้าลิงก์ร้านต้นทางมีชื่อ/รูป/ลิงก์ของตัวเอง ห้ามทับด้วยของสินค้าหลัก
        if (! $parent->hasVariantOptions() || $this->isOutsideGroup($parent)) {
            return;
        }

        $parent->refresh();
        $shared = $this->sharedFields($parent);
        $products = app(SellerProductService::class);

        Product::where('parent_product_id', $parent->id)->get()->each(function (Product $child) use ($parent, $shared, $products) {
            $child->forceFill($shared + [
                'name' => mb_substr($parent->name.' ('.$child->variant_label.')', 0, 255),
            ])->save();
            $products->syncOnlinePrice($child);
        });

        $this->mirrorPv($parent);
    }

    /**
     * หลังแอดมินแก้สินค้าตรง ๆ: ส่งค่าที่ใช้ร่วมไปทุกแบบ แล้วให้ราคาและสต็อกของสินค้าหลักตรงกับแบบที่ขายอยู่
     *
     * ของที่นำเข้าจากต้นทางแต่ละแบบมีทุนและรูปของตัวเอง และได้ชื่อ/หมวดใหม่ตอนตรวจรอบถัดไป → ไม่เขียนทับ
     */
    public function afterAdminSave(Product $product): void
    {
        $parent = $product->isVariant() ? $product->variantParent() : $product;
        if (! $parent?->hasVariantOptions()) {
            return;
        }
        if (! $product->isVariant() && ! SourcedProduct::where('product_id', $parent->id)->exists()) {
            $this->propagate($parent);
        }
        $this->refreshParent($parent);
    }

    /**
     * สินค้าหลัก: สต็อก = ผลรวมตัวเลือกที่เปิดขาย · ราคาร้าน = ราคาต่ำสุด (การ์ดสินค้าแสดงราคานี้)
     */
    public function refreshParent(Product $parent): void
    {
        if ($this->isOutsideGroup($parent)) {
            app(OutsideProductMerger::class)->refresh($parent);

            return;
        }

        $children = Product::where('parent_product_id', $parent->id)->get();
        $active = $children->where('is_active', true);
        $pool = $active->isNotEmpty() ? $active : $children;
        if ($pool->isEmpty()) {
            return;
        }

        $stock = (int) $pool->sum(fn (Product $c) => max(0, (int) $c->stock_quantity));
        $engine = app(PricingEngine::class);
        $minStore = round((float) $pool->min(fn (Product $c) => $engine->storePriceOf($c)), 2);

        $parent->forceFill([
            'stock_quantity' => $stock,
            'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock',
            // ร้านทางการไม่มีราคาร้านแยก: ราคาบนการ์ด = ราคาต่ำสุดที่ลูกค้าจ่าย
            ...($engine->isOfficialProduct($parent) ? ['store_price' => null, 'price' => $minStore] : ['store_price' => $minStore]),
            // ตัวเลือกนับสต็อก = สินค้าหลักนับด้วย · ไม่นับเลย = สินค้าหลักไม่นับ
            'track_inventory' => $pool->contains(fn (Product $c) => (bool) $c->track_inventory),
        ])->saveQuietly();

        app(SellerProductService::class)->syncOnlinePrice($parent);
    }

    /**
     * หลังตัด/คืนสต็อกระดับ query (Order::deductStockOnce/restoreStockOnce) → อัปเดตสต็อกรวมของสินค้าหลัก
     *
     * ร้านปิดตัวเลือกไปแล้ว = สินค้าหลักขายเองและมีสต็อกของตัวเอง → ไม่แตะ (คืนของบิลเก่าต้องไม่ทำให้เหลือ 0)
     *
     * @param  iterable<int|string>  $productIds
     */
    public function refreshParentsOf(iterable $productIds): void
    {
        $ids = collect($productIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        try {
            $parentIds = Product::withTrashed()->whereIn('id', $ids)->whereNotNull('parent_product_id')->pluck('parent_product_id')->unique();
            foreach ($parentIds as $parentId) {
                if (! Product::find($parentId)?->hasVariantOptions()) {
                    continue;
                }
                $sum = (int) Product::where('parent_product_id', $parentId)
                    ->where('is_active', true)
                    ->sum(DB::raw('CASE WHEN stock_quantity > 0 THEN stock_quantity ELSE 0 END'));
                Product::whereKey($parentId)->update([
                    'stock_quantity' => $sum,
                    'stock_status' => $sum > 0 ? 'in_stock' : 'out_of_stock',
                ]);
            }
        } catch (\Throwable $e) {
            // ชนล็อก = ฐานข้อมูลย้อนงานทั้งก้อนไปแล้ว (รวมสต็อกที่เพิ่งตัด) ต้องให้ชั้นนอกเริ่มใหม่
            TransactionGuard::rethrowIfAborted($e);
            // สต็อกรวมเป็นค่าแสดงผล ห้ามทำให้การตัดสต็อกล้ม
            Log::warning('Product variants: refresh parent stock failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * ค่าเริ่มต้นของตัวแก้ไขตัวเลือกในฟอร์มผู้ขาย
     *
     * @return array<string, mixed>
     */
    public function editorState(?Product $parent): array
    {
        $state = ['enabled' => false, 'options' => [], 'rows' => []];
        if (! $parent || ! $parent->hasVariantOptions()) {
            return $state;
        }

        $engine = app(PricingEngine::class);
        $state['enabled'] = true;
        $state['options'] = $parent->variant_options;
        $state['rows'] = Product::where('parent_product_id', $parent->id)
            ->orderBy('variant_sort')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $c) => [
                'values' => array_values((array) $c->variant_values),
                'price' => (string) $engine->storePriceOf($c),
                'stock' => (int) $c->stock_quantity,
                'orig_stock' => (int) $c->stock_quantity,
                'sku' => (string) $c->sku,
                'active' => (bool) $c->is_active,
            ])
            ->values()
            ->all();

        return $state;
    }

    /**
     * ข้อมูลตัวเลือกสำหรับหน้าสินค้าฝั่งลูกค้า
     *
     * @return array{groups: array, variants: array<int, array<string, mixed>>, block_reason: string|null}|null
     */
    public function buyerPayload(Product $parent): ?array
    {
        if (! $parent->hasVariantOptions()) {
            return null;
        }

        $parentReason = $parent->purchaseBlockReasonForVariant();
        $parentImage = $parent->main_image_url;
        $variants = Product::where('parent_product_id', $parent->id)
            ->orderBy('variant_sort')
            ->orderBy('id')
            ->get()
            ->map(function (Product $c) use ($parent, $parentReason, $parentImage) {
                $c->setRelation('parentProduct', $parent);
                $reason = ! $c->is_active ? 'ตัวเลือกนี้ปิดการขาย' : $parentReason;
                $inStock = $c->isInStock();
                $track = (bool) $c->track_inventory;

                return [
                    'id' => (int) $c->id,
                    'values' => array_values((array) $c->variant_values),
                    'label' => (string) $c->variant_label,
                    // รูปเฉพาะของตัวเลือก (null = ใช้รูปเดียวกับสินค้าหลัก)
                    'image' => $c->main_image_url && $c->main_image_url !== $parentImage ? $c->main_image_url : null,
                    'price' => round((float) $c->price, 2),
                    'compare_at_price' => $c->shown_compare_at_price,
                    'sku' => $c->sku,
                    'track_inventory' => $track,
                    'stock' => $track ? max(0, (int) $c->stock_quantity) : null,
                    'buyable' => $reason === null && $inStock,
                    'reason' => $reason ?? ($inStock ? null : 'สินค้าหมด'),
                ];
            })
            ->values()
            ->all();

        return [
            'groups' => array_values((array) $parent->variant_options),
            'variants' => $variants,
            // เหตุผลที่ซื้อไม่ได้ทั้งสินค้า (ปิดขาย/ถูกระงับ/ร้านปิด) · null = ดูที่แต่ละตัวเลือก
            'block_reason' => $parentReason,
        ];
    }

    /**
     * ตัวนำเข้าจาก Lazada อัปเดตสินค้าชิ้นนี้แล้ว → ถ้าเป็นตัวเลือกของสินค้าที่รวมไว้ ปรับราคา/ลิงก์ของสินค้าหลักตาม
     */
    public function afterImport(Product $product): void
    {
        $parent = $product->variantParent();
        if ($parent && $this->isOutsideGroup($parent)) {
            $this->refreshParent($parent);
        }
    }

    /**
     * สินค้าลิงก์ร้านต้นทาง (Lazada) ที่รวมหลายหน้าเป็นชิ้นเดียว — ดู OutsideProductMerger
     */
    public function isOutsideGroup(Product $parent): bool
    {
        return (bool) $parent->is_affiliate && $parent->hasVariantOptions();
    }

    /**
     * ตัวเลือกของสินค้าลิงก์ร้านต้นทาง: เลือกแบบไหน ปุ่มซื้อพาไปหน้าของแบบนั้น (null = ไม่ใช่สินค้าแบบนี้)
     *
     * buyable = "ไปซื้อที่ร้านต้นทางได้" ไม่ใช่ใส่ตะกร้าของเราได้
     *
     * @param  array<int, string>  $links  ลิงก์ติดตามผู้แนะนำ [id ตัวเลือก => url] · ไม่มี = ลิงก์ของสินค้า
     */
    public function outsidePayload(Product $parent, array $links = []): ?array
    {
        $payload = $this->isOutsideGroup($parent) ? $this->buyerPayload($parent) : null;
        if (! $payload) {
            return null;
        }

        $children = Product::where('parent_product_id', $parent->id)->get()->keyBy('id');
        // ทุกแบบใช้รูปเดียวกัน (เช่น ทีวีรุ่นเดียวต่างขนาด) = ไม่ต้องมีรูปเล็กบนปุ่ม
        $ownImages = $children->pluck('main_image_url')->filter()->unique()->count() > 1;
        $payload['variants'] = array_map(function (array $variant) use ($children, $links, $ownImages) {
            $child = $children[$variant['id']];
            $listed = $child->is_active && ! $child->is_blocked && filled($child->affiliate_url);
            $open = $listed && $child->isInStock();

            return array_merge($variant, [
                'image' => $ownImages ? $child->main_image_url : null,
                'buyable' => $open,
                'reason' => $open ? null : match (true) {
                    ! $listed => 'แบบนี้ไม่มีขายที่ร้านต้นทางแล้ว',
                    $child->stock_status === 'out_of_stock' => 'แบบนี้หมดที่ร้านต้นทาง',
                    default => 'ร้านต้นทางไม่ยืนยันว่าแบบนี้ยังมีของ',
                },
                'url' => $open ? ($links[$child->id] ?? (string) $child->affiliate_url) : null,
                'points' => round((float) $child->pv_value, 2),
            ]);
        }, $payload['variants']);
        $payload['block_reason'] = null;

        return $payload;
    }

    /**
     * ค่าที่ตัวเลือกใช้ร่วมกับสินค้าหลัก
     *
     * @return array<string, mixed>
     */
    private function sharedFields(Product $parent): array
    {
        return [
            'parent_product_id' => $parent->id,
            'seller_id' => $parent->seller_id,
            'store_id' => $parent->store_id,
            'category_id' => $parent->category_id,
            'brand' => $parent->brand,
            'short_description' => null,
            'description' => null,
            'cost_price' => $parent->cost_price,
            'weight' => $parent->weight,
            'dimensions' => $parent->dimensions,
            'track_inventory' => (bool) $parent->track_inventory,
            'low_stock_threshold' => $parent->low_stock_threshold ?? 10,
            'customer_cashback' => $parent->customer_cashback ?? 0,
            'cashback_percentage' => $parent->cashback_percentage ?? 0,
            'commission_rate' => $parent->commission_rate,
            'admin_gp_rate' => $parent->admin_gp_rate,
            'main_image_url' => $parent->getRawOriginal('main_image_url'),
            'shipping_method' => $parent->shipping_method,
            'shipping_fee' => $parent->shipping_fee ?? 0,
            'shipping_fee_additional' => $parent->shipping_fee_additional,
            'shipping_weight_kg' => $parent->shipping_weight_kg,
            'free_shipping_min_amount' => $parent->free_shipping_min_amount,
            'is_public_approved' => (bool) $parent->is_public_approved,
            'published_at' => $parent->published_at,
            'has_variants' => false,
            'variant_options' => null,
            // แถวตัวเลือกไม่โผล่ในรายการสินค้า/ค้นหา (หน้าสินค้าหลักเป็นที่เลือกซื้อ)
            'is_hidden' => true,
            'is_featured' => false,
            'is_affiliate' => false,
        ];
    }

    /**
     * PV ของสินค้าหลัก → ทุกตัวเลือก (ตัวคิด PV/ค่าคอมอ่านตาม product_id ของแถวที่ซื้อ)
     */
    private function mirrorPv(Product $parent): void
    {
        $rows = MlmProductPv::where('product_id', $parent->id)->get();
        $childIds = Product::where('parent_product_id', $parent->id)->pluck('id');
        if ($childIds->isEmpty()) {
            return;
        }

        MlmProductPv::whereIn('product_id', $childIds)->delete();
        foreach ($childIds as $childId) {
            foreach ($rows as $row) {
                $copy = $row->replicate();
                $copy->product_id = $childId;
                $copy->save();
            }
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @param  Collection<string, Product>  $existing
     *
     * @throws ValidationException
     */
    private function assertSkusFree(Product $parent, array $rows, Collection $existing): void
    {
        foreach ($rows as $signature => $row) {
            if ($row['sku'] === '') {
                continue;
            }
            $own = $existing->get($signature)?->id;
            $taken = Product::withTrashed()
                ->where('sku', $row['sku'])
                ->when($own, fn ($q) => $q->where('id', '!=', $own))
                ->exists();
            if ($taken) {
                throw ValidationException::withMessages(['variants' => "SKU \"{$row['sku']}\" ของตัวเลือก \"{$row['label']}\" ถูกใช้แล้ว"]);
            }
        }
    }

    private function autoSku(Product $parent, int $sort): string
    {
        $base = mb_substr((string) ($parent->sku ?: 'PRD-'.$parent->id), 0, 80);
        $candidate = $base.'-'.($sort + 1);
        $n = 1;
        while (Product::withTrashed()->where('sku', $candidate)->exists()) {
            $candidate = $base.'-'.($sort + 1).'-'.(++$n);
        }

        return $candidate;
    }

    private function clean(string $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }
}
