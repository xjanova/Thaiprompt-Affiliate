<?php

namespace App\Services\Sourcing;

use App\Jobs\StoreSourcedImagesJob;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingPurchase;
use App\Services\Seller\ProductVariantService;
use App\Support\Shop\SafeHtml;
use App\Support\SourcingSettings;
use Illuminate\Support\Facades\DB;

/**
 * ลงขายสินค้าจากต้นทางในร้านทางการ และอัปเดตราคา/สต็อกตามรอบ
 *
 * - ราคาแยกตามตัวเลือก (สี/ขนาดทุนไม่เท่ากัน)
 * - แอดมินแก้ราคา ปิดขาย หรือลบเอง ระบบเคารพเสมอ (ราคาที่ตั้งเองใช้ต่อจนกว่าจะขาดทุน)
 * - ต้นทางหมด = ตั้งสต็อกเป็น 0 ไม่ยุ่งกับสวิตช์เปิดขายของแอดมิน
 */
class SourcingPublisher
{
    public function __construct(
        private readonly SourcingPricing $pricing,
        private readonly ProductVariantService $variants,
        private readonly SourcingCategories $categories,
    ) {}

    /**
     * @param  array<string, mixed>  $item  จาก SourcingPlatform::product()
     * @param  array{origin: string, category_id: ?int, keyword_id: ?int, markup: ?float, sold: int}  $meta
     *
     * @throws SourcingException ของต้องห้าม / หมด / ไม่มีหมวด
     */
    public function publish(string $platform, array $item, array $meta): SourcedProduct
    {
        $s = SourcingSettings::all();
        if ($reason = $this->refusal($item)) {
            throw new SourcingException($reason);
        }
        $cheapest = $this->cheapest($item['skus']);
        // แอดมินเลือกเองไม่ต้องผ่านช่วงราคา (หน้ารายการอาจบอกราคาหลังคูปอง จึงตรวจซ้ำด้วยราคาจริง)
        if ($meta['origin'] !== SourcingJob::ORIGIN_MANUAL && ($cheapest['price'] < $s['min_price'] || $cheapest['price'] > $s['max_price'])) {
            throw new SourcingException('ราคาจริงอยู่นอกช่วงที่ตั้งไว้');
        }
        $categoryId = $meta['category_id'] ?? $this->categories->guess([$item['name'], ...$item['category_ids']]);
        if (! $categoryId) {
            throw new SourcingException('หาหมวดสินค้าที่เหมาะไม่ได้');
        }

        return DB::transaction(function () use ($platform, $item, $meta, $categoryId) {
            // แอดมินเคยลบออกจากร้านแล้วเลือกกลับมาใหม่: ลงเป็นสินค้าใหม่ ต้นทางย้ายมาผูกกับตัวใหม่
            $removed = SourcedProduct::where('platform', $platform)->where('item_id', $item['item_id'])->whereDoesntHave('product')->first();
            if ($removed && $this->hasOpenOrders($removed->product_id)) {
                throw new SourcingException('สินค้านี้เคยลบออกจากร้านและยังมีออเดอร์ค้างอยู่ เลือกใหม่ได้เมื่อออเดอร์นั้นจบแล้ว');
            }
            $removed?->delete();
            $sku = 'SRC-'.strtoupper($platform).'-'.$item['item_id'];
            $used = Product::withTrashed()->where('sku', $sku)->exists();

            $image = $item['images'][0] ?? null;
            $product = Product::create([
                'seller_id' => Product::getOfficialSellerId(),
                'category_id' => $categoryId,
                'name' => SourcingTitle::clean($item['name'], count($item['skus']) > 1),
                'sku' => $used ? $sku.'-'.now()->format('ymdHis') : $sku,
                // ลูกค้าต้องรู้ก่อนซื้อว่าใครส่งของและใครได้ข้อมูลจัดส่ง
                'short_description' => 'ส่งตรงจากร้านพันธมิตรถึงบ้าน เราส่งชื่อ ที่อยู่ และเบอร์โทรผู้รับให้ร้านพันธมิตรเพื่อจัดส่งเท่านั้น',
                'description' => self::description($item['description'], $platform),
                'price' => 0,
                'store_price' => null,
                'stock_quantity' => 0,
                'stock_status' => 'out_of_stock',
                'track_inventory' => true,
                'low_stock_threshold' => 0,
                'brand' => $item['brand'],
                'main_image_url' => $image,
                'is_active' => true,
                'is_hidden' => false,
                'is_virtual' => false,
                'is_affiliate' => false,
                'external_platform' => $platform,
                'external_product_id' => $item['item_id'],
                'is_public_approved' => true,
                'public_approved_at' => now(),
                'published_at' => now(),
            ]);
            foreach (array_slice($item['images'], 1, 7) as $i => $url) {
                ProductImage::create(['product_id' => $product->id, 'image_url' => $url, 'sort_order' => $i]);
            }

            $source = new SourcedProduct([
                'product_id' => $product->id,
                'platform' => $platform,
                'item_id' => $item['item_id'],
                'url' => $item['url'],
                'origin' => $meta['origin'],
                'keyword_id' => $meta['keyword_id'],
                'markup_percent' => $meta['markup'],
                'sold_count' => $meta['sold'],
                'cost' => 0,
            ]);
            $this->apply($source, $product, $item);

            if (SourcingSettings::get('image_mode') !== 'link') {
                StoreSourcedImagesJob::dispatch($product->id, $platform)->afterCommit();
            }

            return $source;
        });
    }

    /** ออเดอร์ที่ยังไม่จบหาต้นทางจากสินค้าตัวเดิม ย้ายต้นทางออกตอนนี้ = ออเดอร์นั้นไม่เข้าคิวสั่งซื้อ */
    private function hasOpenOrders(int $productId): bool
    {
        $ids = Product::withTrashed()->where(fn ($q) => $q->whereKey($productId)->orWhere('parent_product_id', $productId))->pluck('id');

        return OrderItem::whereIn('product_id', $ids)
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', ['cancelled', 'refunded', 'delivered', 'completed']))->exists();
    }

    /**
     * เหตุผลที่ลงขายไม่ได้ · null = ลงได้
     *
     * @param  array<string, mixed>  $item
     */
    public function refusal(array $item): ?string
    {
        $word = SourcingSelector::blockedWord($item['name'], SourcingSettings::blockedWords());

        return match (true) {
            $word !== null => "ชื่อสินค้ามีคำต้องห้าม: {$word}",
            ($item['problem'] ?? null) !== null => $item['problem'],
            $this->cheapest($item['skus']) === null => 'สินค้าหมดที่ต้นทาง',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function refresh(SourcedProduct $source, array $item): void
    {
        // ต้นทางเปลี่ยนเป็นของที่เราไม่รับ (เช่น ขึ้นป้าย coming soon) หรือคิดราคาให้แม่นไม่ได้ = หยุดขาย
        $word = SourcingSelector::blockedWord($item['name'], SourcingSettings::blockedWords());
        if ($word || ($item['problem'] ?? null)) {
            $this->stopSelling($source, SourcedProduct::UNAVAILABLE, $word ? "ชื่อสินค้ามีคำต้องห้าม: {$word}" : $item['problem']);

            return;
        }
        DB::transaction(function () use ($source, $item) {
            // ล็อกก่อนอ่านราคา ราคาที่แอดมินกำลังบันทึกพร้อมกันจะได้ไม่ถูกเขียนทับ
            Product::where('parent_product_id', $source->product_id)->lockForUpdate()->get(['id']);
            $product = Product::whereKey($source->product_id)->lockForUpdate()->first();
            if ($product) { // null = แอดมินลบออกจากร้านแล้ว
                // ของที่ลงไว้ก่อนมีตัวล้างชื่อ · ชื่อที่แอดมินแก้เองไม่ตรงกับต้นทาง จึงไม่ถูกแตะ
                if ($product->name === $item['name']) {
                    $product->name = SourcingTitle::clean($item['name'], count($item['skus']) > 1);
                }
                $this->apply($source, $product, $item);
            }
        });
    }

    /** หยุดขายโดยตั้งสต็อกเป็น 0 — พอตรวจเจอว่ามีของอีก สต็อกกลับมาเอง */
    public function stopSelling(SourcedProduct $source, string $status, string $note): void
    {
        DB::transaction(function () use ($source, $status, $note) {
            Product::where(fn ($q) => $q->whereKey($source->product_id)->orWhere('parent_product_id', $source->product_id))
                ->update(['stock_quantity' => 0, 'stock_status' => 'out_of_stock']);
            $source->update(['status' => $status, 'status_note' => $note, 'next_check_at' => now()->addDays($status === SourcedProduct::STALE ? 1 : 3)]);
        });
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function apply(SourcedProduct $source, Product $product, array $item): void
    {
        $markup = $source->markup_percent;
        // ของที่ลูกค้าจ่ายแล้วแต่เรายังไม่ได้สั่งซื้อ ต้องไม่เอากลับมาขายซ้ำ
        $reserved = SourcingPurchase::where('product_id', $product->id)->whereNull('external_order_no')
            ->whereIn('status', [SourcingPurchase::WAITING, SourcingPurchase::ATTENTION])
            ->groupBy('sku_id')->selectRaw('sku_id, SUM(quantity) as n')->pluck('n', 'sku_id');
        foreach ($item['skus'] as &$row) {
            $row['stock'] = max(0, $row['stock'] - (int) ($reserved[$row['sku_id']] ?? 0));
        }
        unset($row);
        $shipping = max(array_column($item['skus'], 'shipping') ?: [0]);
        $included = $this->pricing->shippingIncluded();
        $product->forceFill([
            'shipping_method' => $included || $shipping <= 0 ? 'free' : 'flat_rate',
            'shipping_fee' => $included ? 0 : $shipping,
            'shipping_fee_additional' => 0,
        ])->save();

        $rows = [];
        if (count($item['skus']) > 1 || $product->hasVariantOptions()) {
            $rows = $this->applyVariants($product, $item, $markup);
        } else {
            $sku = $item['skus'][0];
            $row = $this->priceRow($product, $sku, $markup);
            $product->forceFill($row + $this->stockFields($sku['stock']) + ['external_product_id' => $item['item_id']])->save();
            $rows[] = ['sku' => $sku, 'price' => $row['price']];
        }

        $priceUntil = isset($item['price_seconds']) ? now()->addSeconds($item['price_seconds']) : null;
        // กระจายเวลาตรวจ ไม่ให้ของที่เข้าพร้อมกันมากองตรวจพร้อมกัน · Flash Sale จบก่อนรอบปกติ = ตรวจตอนนั้นเลย
        $next = now()->addMinutes((int) (SourcingSettings::get('recheck_hours') * 60 * (0.8 + mt_rand(0, 20) / 100)));
        $best = $this->cheapest($item['skus']) ?? $item['skus'][0];
        $price = collect($rows)->firstWhere('sku.sku_id', $best['sku_id'])['price'] ?? (float) $product->price;
        $inStock = $this->cheapest($item['skus']) !== null;
        $source->fill([
            'url' => $item['url'],
            'seller_name' => $item['seller'],
            'cost' => $best['price'],
            'shipping_cost' => $best['shipping'],
            'profit' => $this->pricing->profitAt((float) $price, $this->pricing->base($best['price'], $best['shipping'])),
            'status' => $inStock ? SourcedProduct::ACTIVE : SourcedProduct::UNAVAILABLE,
            'status_note' => $inStock ? null : 'สินค้าหมดที่ต้นทาง',
            'fail_count' => 0,
            'checked_at' => now(),
            'price_until' => $priceUntil,
            'next_check_at' => $priceUntil ? $next->min($priceUntil->copy()->addMinute()) : $next,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<int, array{sku: array<string, mixed>, price: float}>
     */
    private function applyVariants(Product $parent, array $item, ?float $markup): array
    {
        $old = Product::where('parent_product_id', $parent->id)->get();
        [$options, $bySignature] = $this->options($item, $old->pluck('external_product_id')->filter()->all());
        $oldBySignature = $old->keyBy('variant_signature');

        // คู่ที่ต้นทางไม่มีขายปิดไว้เสมอ แต่ยังต้องมีราคา: ใช้ราคาสูงสุดของสินค้า เผื่อมีคนเปิดขายเองโดยไม่ตั้งราคา
        $highest = max(array_map(fn ($s) => $this->pricing->quote($s['price'], $s['shipping'], $markup)['price'], $item['skus']));
        $rows = [];
        $patch = [];
        foreach ($this->variants->combinations($options) as $i => $values) {
            $signature = ProductVariantService::signature($values);
            $sku = $bySignature[$signature] ?? null;
            $child = $oldBySignature->get($signature);
            $fields = $sku ? $this->priceRow($child, $sku, $markup) : null;
            // แอดมินปิดตัวเลือกไว้เอง = ปิดต่อ · คู่ที่ต้นทางไม่มีขาย = ปิด
            $active = $sku !== null && (! $child?->external_product_id || $child->is_active);
            $rows[$signature] = [
                'values' => $values, 'label' => ProductVariantService::label($values), 'sort' => $i,
                'price' => $fields['price'] ?? $highest, 'stock' => $sku['stock'] ?? 0, 'orig_stock' => null, 'sku' => '', 'active' => $active,
            ];
            if ($sku) {
                $patch[$signature] = $fields + ['external_product_id' => $sku['sku_id']] + ($sku['image'] ? ['main_image_url' => $sku['image']] : []);
            }
        }
        $this->variants->sync($parent, ['enabled' => true, 'options' => $options, 'rows' => $rows]);

        $out = [];
        $cards = [];
        foreach (Product::where('parent_product_id', $parent->id)->get() as $child) {
            $fields = $patch[$child->variant_signature] ?? ['price' => $highest, 'store_price' => null, 'external_product_id' => null];
            $child->forceFill($fields + ['external_platform' => $parent->external_platform, 'compare_at_price' => null])->saveQuietly();
            if (isset($patch[$child->variant_signature])) {
                $out[] = ['sku' => $bySignature[$child->variant_signature], 'price' => (float) $fields['price']];
                if ($child->is_active) {
                    $cards[] = [$child->stock_quantity > 0 ? 0 : 1, (float) $fields['price'], $fields];
                }
            }
        }
        // การ์ดสินค้าแสดงราคาของตัวเลือกที่ถูกสุดและยังมีของ
        usort($cards, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $card = $cards[0][2] ?? reset($patch) ?: [];
        $parent->refresh()->forceFill(array_intersect_key($card, array_flip(['price', 'store_price', 'cost_price', 'pv_value'])))->saveQuietly();

        return $out;
    }

    /**
     * ราคา ทุน และ PV ของแถวหนึ่ง — แอดมินเคยแก้ราคาเองและยังไม่ขาดทุน = ใช้ราคานั้นต่อ
     *
     * @param  array<string, mixed>  $sku
     * @return array<string, mixed>
     */
    private function priceRow(?Product $row, array $sku, ?float $markup): array
    {
        $quote = $this->pricing->quote($sku['price'], $sku['shipping'], $markup);
        $base = $this->pricing->base($sku['price'], $sku['shipping']);
        $price = $quote['price'];
        $attributes = is_array($stored = $row?->getAttribute('attributes')) ? $stored : [];
        $last = $attributes['source_price'] ?? null;
        if (is_numeric($last) && (float) $row->price > 0 && abs((float) $row->price - (float) $last) >= 0.01
            && $this->pricing->profitAt((float) $row->price, $base) > 0) {
            $price = (float) $row->price;
        }
        $profit = $this->pricing->profitAt($price, $base);

        return [
            'price' => $price,
            'store_price' => null,
            'cost_price' => $base,
            'pv_value' => $this->pricing->pvFor($profit),
            // source_price ต้องคงค่าเดิมไว้เมื่อใช้ราคาของแอดมิน รอบหน้าจะได้รู้ว่ายังเป็นราคาที่ตั้งเอง
            'attributes' => ['source_price' => $price === $quote['price'] ? $quote['price'] : (float) $last, 'source_sku' => $sku['sku_id']] + $attributes,
        ];
    }

    /** @return array<string, mixed> */
    private function stockFields(int $stock): array
    {
        return ['stock_quantity' => $stock, 'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock'];
    }

    /**
     * จัดตัวเลือกให้พอดีกับระบบของเรา (ไม่เกิน 2 กลุ่ม รวมกันไม่เกิน 100 แบบ) — เกินกว่านั้นรวมเป็นกลุ่มเดียว
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, string>  $keep  sku เดิมที่ขายอยู่ (เก็บไว้ก่อนเมื่อต้องตัดให้เหลือ 100)
     * @return array{0: array<int, array{name: string, values: array<int, string>}>, 1: array<string, array<string, mixed>>}
     */
    private function options(array $item, array $keep): array
    {
        $groups = $item['groups'];
        $skus = $item['skus'];
        $fits = count($groups) >= 1 && count($groups) <= ProductVariantService::MAX_GROUPS
            && count(array_unique(array_map('mb_strtolower', $groups))) === count($groups);
        $values = [];
        $combos = 1;
        foreach (array_keys($groups) as $g) {
            $column = [];
            foreach ($skus as $sku) {
                $value = self::short($sku['values'][$g] ?? '');
                $fits = $fits && $value !== '';
                $column[mb_strtolower($value)] ??= $value;
            }
            $values[$g] = array_values($column);
            $combos *= count($column);
            $fits = $fits && count($column) <= ProductVariantService::MAX_VALUES;
        }

        if (! $fits || $combos > ProductVariantService::MAX_COMBINATIONS) {
            usort($skus, fn ($a, $b) => [! in_array($a['sku_id'], $keep, true), $a['stock'] <= 0, $a['sku_id']]
                <=> [! in_array($b['sku_id'], $keep, true), $b['stock'] <= 0, $b['sku_id']]);
            $kept = array_flip(array_column(array_slice($skus, 0, ProductVariantService::MAX_VALUES), 'sku_id'));
            $flat = [];
            // เรียงเหมือนหน้าต้นทาง ลูกค้าจะได้ไล่ดูตามลำดับเดิม
            foreach (array_filter($item['skus'], fn ($s) => isset($kept[$s['sku_id']])) as $sku) {
                $label = implode(' ', array_filter($sku['values'], fn ($v) => $v !== '')) ?: 'แบบ '.substr($sku['sku_id'], -4);
                $flat[] = ['values' => [$label]] + $sku;
            }
            $skus = $flat;
            $groups = ['แบบ'];
            $column = [];
            foreach ($skus as $sku) {
                $value = self::short($sku['values'][0]);
                $column[mb_strtolower($value)] ??= $value;
            }
            $values = [array_values($column)];
        }

        $options = [];
        foreach ($groups as $g => $name) {
            $options[] = ['name' => trim(mb_substr($name, 0, ProductVariantService::MAX_NAME)), 'values' => $values[$g]];
        }
        $bySignature = [];
        foreach ($skus as $sku) {
            $row = array_map(self::short(...), array_slice($sku['values'], 0, count($groups)));
            $bySignature[ProductVariantService::signature($row)] ??= $sku;
        }

        return [$options, $bySignature];
    }

    /** ย่อค่าตัวเลือกให้ไม่เกินที่ระบบรับ — ตัดตรงกลาง เพราะส่วนท้ายมักเป็นความจุหรือขนาดที่ทำให้ต่างกัน */
    private static function short(string $value): string
    {
        $value = trim($value);

        return mb_strlen($value) <= ProductVariantService::MAX_VALUE ? $value
            : trim(mb_substr($value, 0, ProductVariantService::MAX_VALUE - 31)).'…'.trim(mb_substr($value, -30));
    }

    /**
     * @param  array<int, array<string, mixed>>  $skus
     * @return array<string, mixed>|null ตัวเลือกที่ทุนต่ำสุดและมีของ
     */
    private function cheapest(array $skus): ?array
    {
        $skus = array_values(array_filter($skus, fn ($s) => $s['stock'] > 0));
        usort($skus, fn ($a, $b) => $a['price'] <=> $b['price']);

        return $skus[0] ?? null;
    }

    /** รายละเอียดจากต้นทาง เหลือเฉพาะเนื้อหาและรูปจากคลังรูปของแพลตฟอร์ม ตัดลิงก์และการจัดหน้าของเขาออก */
    private static function description(string $html, string $platform): string
    {
        $source = SourcingPlatforms::get($platform);
        $html = (string) preg_replace('#<(script|style|iframe|object|embed|svg|noscript|video)\b[^>]*>.*?</\1>#is', '', mb_substr($html, 0, 60000));
        $html = strip_tags($html, '<p><br><strong><b><em><i><ul><ol><li><h2><h3><h4><img><table><thead><tbody><tr><th><td>');
        $html = (string) preg_replace_callback('/<(\/?)([a-z0-9]+)\b([^>]*)>/i', function ($m) use ($source) {
            if (strtolower($m[2]) !== 'img') {
                return "<{$m[1]}{$m[2]}>";
            }
            $src = preg_match('/\ssrc\s*=\s*["\']?([^"\'\s>]+)/i', $m[3], $s) ? $source->imageUrl(html_entity_decode($s[1])) : null;

            return $src ? '<img src="'.e($src).'" alt="" loading="lazy">' : '';
        }, $html);

        return trim((string) SafeHtml::clean($html));
    }
}
