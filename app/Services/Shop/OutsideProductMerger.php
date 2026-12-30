<?php

namespace App\Services\Shop;

use App\Models\MarketplaceProduct;
use App\Models\Product;
use App\Services\Seller\ProductVariantService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * รวมสินค้าแบบ "พาไปซื้อที่ร้านต้นทาง" (ลิงก์ Lazada) ที่แยกเป็นหลายชิ้น ให้เป็นชิ้นเดียวมีตัวเลือก — 2026-12-30
 *
 * ร้านบน Lazada หลายร้านลงขนาด/สีละหนึ่งหน้า พอนำเข้ามาจึงกลายเป็นสินค้าคนละชิ้น ทั้งที่เป็นของรุ่นเดียวกัน
 *
 * วิธีรวม: สร้างสินค้าหลักใหม่หนึ่งชิ้น แล้วผูกของเดิมทุกหน้าเป็นตัวเลือกข้างใต้ (parent_product_id)
 *   - ของเดิมไม่ถูกลบ ไม่เปลี่ยนรหัส Lazada/ลิงก์/SKU → ตัวสแกนราคาและลิงก์ติดตามผู้แนะนำทำงานต่อได้เหมือนเดิม
 *   - ลิงก์เก่าของแต่ละขนาด/สี พาไปหน้าสินค้าหลัก
 *   - แต่ละแบบมีสต็อกของตัวเองจากหน้า Lazada ของแบบนั้น (OutsideStockWatch ถามทุกชั่วโมง)
 *   - ย้อนกลับได้ด้วย split()
 *
 * รวมเฉพาะหน้าที่ "ร้านเดียวกันบน Lazada" เป็นคนลง — ชื่อเหมือนกันแต่คนละร้านอาจเป็นคนละของ/คนละการรับประกัน
 */
class OutsideProductMerger
{
    /** SKU ของสินค้าหลักที่ระบบสร้าง = คำนำหน้า + รหัส Lazada ตัวแรกของกลุ่ม (รันซ้ำแล้วเจอชิ้นเดิม) */
    public const SKU_PREFIX = 'LZDOPT-';

    /** คอลัมน์สต็อกเป็น int(11) — Lazada เคยส่งเลขเกินนี้ */
    public const MAX_STOCK = 2147483647;

    /** ตรวจสต็อกนานกว่านี้แล้ว = ถือว่าไม่รู้ ไม่โชว์ตัวเลขและไม่ใช้กั้นการซื้อ */
    private const STOCK_FRESH_HOURS = 48;

    private const MAX_IMAGES = 12;

    public function __construct(private ProductVariantService $variants) {}

    /**
     * ตรวจกลุ่มที่จะรวม (ไม่แก้ข้อมูล)
     *
     * @param  array{name: string, options: array<int, string>, items: array<int|string, array<int, string>>}  $group
     * @return array{name: string, options: array<int, array{name: string, values: array<int, string>}>, rows: Collection<int, array{product: Product, values: array<int, string>}>, parent: Product|null}
     *
     * @throws InvalidArgumentException กลุ่มนี้รวมไม่ได้ (บอกเหตุผลเป็นภาษาไทย)
     */
    public function plan(array $group): array
    {
        $name = trim((string) ($group['name'] ?? ''));
        $names = array_values((array) ($group['options'] ?? []));
        $items = collect((array) ($group['items'] ?? []))->mapWithKeys(fn ($values, $id) => ['i'.$id => array_values((array) $values)]);

        if ($name === '' || $items->count() < 2) {
            throw new InvalidArgumentException('ต้องมีชื่อสินค้าและสินค้าอย่างน้อย 2 ชิ้น');
        }
        if ($items->contains(fn (array $values) => count($values) !== count($names))) {
            throw new InvalidArgumentException('จำนวนค่าตัวเลือกไม่ตรงกับจำนวนกลุ่มตัวเลือก');
        }

        $options = $this->variants->normalizeOptions(collect($names)
            ->map(fn (string $option, int $i) => ['name' => $option, 'values' => $items->pluck($i)->unique()->values()->all()])
            ->all());
        if ($items->map(fn (array $values) => ProductVariantService::signature($values))->unique()->count() !== $items->count()) {
            throw new InvalidArgumentException('มีสินค้าสองชิ้นที่ใช้ตัวเลือกเดียวกัน');
        }

        $ids = $items->keys()->map(fn (string $key) => substr($key, 1));
        $products = Product::where('is_affiliate', true)
            ->where('external_platform', 'lazada')
            ->whereIn('external_product_id', $ids->all())
            ->orderBy('id')
            ->get()
            ->groupBy('external_product_id');

        $missing = $ids->reject(fn (string $id) => $products->has($id));
        if ($missing->isNotEmpty()) {
            throw new InvalidArgumentException('ไม่พบสินค้ารหัส Lazada '.$missing->implode(', '));
        }
        if ($products->contains(fn (Collection $same) => $same->count() > 1)) {
            throw new InvalidArgumentException('มีรหัส Lazada ที่อยู่ในร้านมากกว่าหนึ่งชิ้น');
        }

        $rows = $items->map(fn (array $values, string $key) => ['product' => $products[substr($key, 1)][0], 'values' => $values])->values();
        $all = $rows->pluck('product');

        if ($all->pluck('store_id')->unique()->count() > 1 || $all->pluck('seller_id')->unique()->count() > 1) {
            throw new InvalidArgumentException('สินค้าอยู่คนละร้านในระบบเรา');
        }
        if ($all->contains(fn (Product $p) => $p->hasVariantOptions())) {
            throw new InvalidArgumentException('มีสินค้าที่มีตัวเลือกของตัวเองอยู่แล้ว');
        }

        $sources = MarketplaceProduct::whereIn('external_product_id', $ids->all())->pluck('seller_id', 'external_product_id');
        if ($sources->count() !== $ids->count() || $sources->contains(fn ($seller) => blank($seller)) || $sources->unique()->count() !== 1) {
            throw new InvalidArgumentException('ไม่ใช่สินค้าของร้านเดียวกันบน Lazada');
        }

        // ชิ้นที่ยังไม่ได้รวมแต่ถูกซ่อน/ระงับไว้ = มีคนตั้งใจเอาออกจากร้าน ห้ามพากลับมาขายผ่านการรวม
        if ($all->contains(fn (Product $p) => ! $p->parent_product_id && ($p->is_hidden || $p->is_blocked))) {
            throw new InvalidArgumentException('มีสินค้าที่ถูกซ่อนหรือระงับการขายอยู่');
        }

        $parentIds = $all->pluck('parent_product_id')->filter()->unique();
        if ($parentIds->count() > 1) {
            throw new InvalidArgumentException('สินค้าบางชิ้นถูกรวมไว้กับสินค้าอื่นแล้ว');
        }

        // เคยรวมแล้วแยกออก = ใช้สินค้าหลักตัวเดิม (ลิงก์เดิมไม่ตาย)
        $parent = Product::withTrashed()
            ->when($parentIds->isNotEmpty(), fn ($q) => $q->whereKey($parentIds->first()), fn ($q) => $q->where('sku', self::SKU_PREFIX.$ids->first()))
            ->first();
        if ($parent && ! str_starts_with((string) $parent->sku, self::SKU_PREFIX)) {
            throw new InvalidArgumentException('สินค้าบางชิ้นเป็นตัวเลือกของสินค้าอื่นอยู่แล้ว');
        }
        if ($parent && Product::where('parent_product_id', $parent->id)->whereNotIn('id', $all->pluck('id'))->exists()) {
            throw new InvalidArgumentException('สินค้าหลักเดิมมีตัวเลือกที่ไม่อยู่ในรายการนี้');
        }

        return compact('name', 'options', 'rows', 'parent');
    }

    /**
     * รวมเป็นชิ้นเดียว — รันซ้ำได้ (ปรับชื่อ/ค่าตัวเลือกตามรายการล่าสุด)
     */
    public function merge(array $group): Product
    {
        return DB::transaction(function () use ($group) {
            Product::whereIn('external_product_id', array_map('strval', array_keys((array) ($group['items'] ?? []))))->lockForUpdate()->pluck('id');
            $plan = $this->plan($group);
            $rows = $plan['rows'];
            /** @var Product $first */
            $first = $rows[0]['product'];
            $parent = $plan['parent'] ?? new Product;

            if ($parent->exists && $parent->trashed()) {
                $parent->restore();
            }
            if (! $parent->exists) {
                $rated = $rows->pluck('product')->sortByDesc('rating_count')->first();
                $parent->forceFill([
                    'sku' => self::SKU_PREFIX.$first->external_product_id,
                    'slug' => Product::generateUniqueSlug($plan['name']),
                    'view_count' => (int) $rows->sum(fn (array $row) => (int) $row['product']->view_count),
                    'sales_count' => (int) $rows->sum(fn (array $row) => (int) $row['product']->sales_count),
                    'rating_average' => $rated->rating_average ?? 0,
                    'rating_count' => (int) $rated->rating_count,
                    'published_at' => now(),
                    'public_approved_at' => now(),
                ]);
            }

            $brands = $rows->map(fn (array $row) => (string) $row['product']->brand)->unique();
            $parent->forceFill([
                'seller_id' => $first->seller_id,
                'store_id' => $first->store_id,
                'category_id' => $first->category_id,
                'name' => mb_substr($plan['name'], 0, 255),
                'brand' => $brands->count() === 1 ? ($brands->first() ?: null) : null,
                'description' => $first->description,
                // การ์ด/แอป/ช่องค้นหาเห็นว่ามีแบบไหนบ้าง โดยไม่ต้องเปิดหน้าสินค้า
                'short_description' => 'มีให้เลือก '.collect($plan['options'])->map(fn (array $o) => $o['name'].': '.implode(', ', $o['values']))->implode(' · ').' — จัดส่งโดย Lazada',
                'price' => $first->price,
                'is_affiliate' => true,
                'external_platform' => 'lazada',
                // ไม่ใส่รหัส Lazada: ตัวสแกนค้นด้วยรหัสนี้ ต้องเจอหน้าของขนาด/สีนั้น ไม่ใช่สินค้าหลัก
                'external_product_id' => null,
                'shipping_speed' => $first->shipping_speed,
                'is_active' => true,
                'is_hidden' => false,
                'is_blocked' => false,
                'is_public_approved' => true,
                'is_virtual' => false,
                'has_variants' => true,
                'variant_options' => $plan['options'],
            ])->save();

            // ล้างลายเซ็นเดิมก่อน กันชน unique ตอนสลับค่าระหว่างแถว
            Product::where('parent_product_id', $parent->id)->update(['variant_signature' => null]);
            foreach ($rows as $sort => $row) {
                $row['product']->forceFill([
                    'parent_product_id' => $parent->id,
                    'variant_values' => $row['values'],
                    'variant_label' => mb_substr(ProductVariantService::label($row['values']), 0, 191),
                    'variant_signature' => ProductVariantService::signature($row['values']),
                    'variant_sort' => $sort,
                    'is_hidden' => true,
                ])->save();
            }

            $this->refresh($parent);

            return $parent->refresh();
        });
    }

    /**
     * แยกกลับเป็นคนละชิ้นเหมือนเดิม — คืนจำนวนชิ้นที่กลับมาขายแยก
     */
    public function split(Product $parent): int
    {
        if (! str_starts_with((string) $parent->sku, self::SKU_PREFIX)) {
            throw new InvalidArgumentException('แยกได้เฉพาะสินค้าที่รวมด้วยระบบนี้');
        }

        return DB::transaction(function () use ($parent) {
            $children = Product::where('parent_product_id', $parent->id)->lockForUpdate()->get();
            $children->each(fn (Product $child) => $child->forceFill([
                'parent_product_id' => null,
                'variant_values' => null,
                'variant_label' => null,
                'variant_signature' => null,
                'variant_sort' => 0,
                'is_hidden' => false,
                // ขายแยก = ค่าเดียวกับที่ตัวนำเข้าตั้งให้สินค้าลิงก์ทั่วไป (ไม่มีใครตามสต็อกให้แล้ว)
                'track_inventory' => false,
                'stock_quantity' => 99,
                'stock_status' => 'in_stock',
            ])->save());
            $parent->delete();

            return $children->count();
        });
    }

    /**
     * ข้อมูลที่โชว์บนการ์ดสินค้าหลัก = ของตัวเลือกที่ถูกที่สุดที่ยังมีของ (ราคา ส่วนลด คะแนน และลิงก์ เป็นชุดเดียวกันเสมอ)
     */
    public function refresh(Product $parent): void
    {
        $children = Product::where('parent_product_id', $parent->id)->orderBy('variant_sort')->orderBy('id')->get();
        $this->syncStock($children);
        $open = $children->filter(fn (Product $c) => $c->is_active && ! $c->is_blocked && filled($c->affiliate_url) && $c->isInStock());
        // แบบที่รู้แน่ว่ามีของมาก่อนแบบที่ Lazada ไม่บอกจำนวน (มักหมดแล้ว) — ราคาบนการ์ดต้องเป็นราคาที่ซื้อได้จริง
        $lead = ($open->isNotEmpty() ? $open : $children)
            ->sortBy(fn (Product $c) => [$c->track_inventory ? 0 : 1, (float) $c->price])->first();
        if (! $lead) {
            return;
        }

        $images = $children->map(fn (Product $c) => $c->getRawOriginal('main_image_url'))->filter()->unique()->values();

        $parent->forceFill([
            'price' => $lead->price,
            'compare_at_price' => $lead->compare_at_price,
            'deal_verified_at' => $lead->deal_verified_at,
            'deal_discount_percent' => $lead->deal_discount_percent,
            'affiliate_url' => $lead->affiliate_url,
            'commission_rate' => $lead->commission_rate,
            'pv_value' => $lead->pv_value,
            'main_image_url' => $lead->getRawOriginal('main_image_url'),
            'image_urls' => $images->take(self::MAX_IMAGES)->all(),
            'track_inventory' => false,
            // ผลรวมของแบบที่ยังมีของ · การ์ดไม่โชว์ตัวเลขรวม (track_inventory=false) เพราะลูกค้าซื้อทีละแบบ
            'stock_quantity' => $open->isNotEmpty() ? max(1, min(self::MAX_STOCK, (int) $open->sum('stock_quantity'))) : 0,
            'stock_status' => $open->isNotEmpty() ? 'in_stock' : 'out_of_stock',
        ])->saveQuietly();
    }

    /**
     * สต็อกของแต่ละแบบ = สต็อกหน้า Lazada ของแบบนั้นเอง (ตัวนำเข้าใส่ 99 เท่ากันหมด จึงต้องทับที่นี่ทุกครั้ง)
     *
     * track_inventory = รู้สต็อกจริงและยังใหม่พอ → โชว์จำนวนและกั้นเมื่อหมด
     *
     * @param  Collection<int, Product>  $children
     */
    private function syncStock(Collection $children): void
    {
        $sources = MarketplaceProduct::whereIn('external_product_id', $children->pluck('external_product_id')->filter()->map(fn ($id) => (string) $id)->all())
            ->get(['id', 'external_product_id', 'stock_quantity', 'is_available', 'stock_checked_at'])
            ->keyBy('external_product_id');

        foreach ($children as $child) {
            $source = $sources->get($child->external_product_id);
            $stock = $source && $source->is_available ? max(0, (int) $source->stock_quantity) : 0;
            $known = (bool) $source?->stock_checked_at?->gte(now()->subHours(self::STOCK_FRESH_HOURS));

            $child->forceFill([
                'track_inventory' => $known,
                'stock_quantity' => $stock,
                'stock_status' => ! $known || $stock > 0 ? 'in_stock' : 'out_of_stock',
            ])->saveQuietly();
        }
    }
}
