<?php

namespace App\Services\Shop;

use App\Http\Controllers\StorefrontController;
use App\Models\MarketplaceProduct;
use App\Models\Product;
use App\Services\Marketplace\LazadaAffiliateService;
use App\Services\Seller\ProductVariantService;
use App\Support\OutsideStockSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * สินค้าลิงก์ Lazada ยังซื้อได้อยู่ไหม และราคาเท่าไร — ถามจาก API ทางการของ Lazada
 *
 * - run()   สต็อกแยกสี/ขนาดของสินค้าที่รวมหลายหน้าไว้ (ทุกชั่วโมง) แต่ละแบบคือคนละหน้า จึงมีสต็อกของตัวเอง
 * - sweep() สินค้าลิงก์ทั้งหมด วันละครั้งต่อชิ้น ทยอยถามทั้งวัน
 *
 * Lazada แทบไม่เคยตอบว่า "หมด" ของที่ซื้อไม่ได้แล้วจะหายไปจากคำตอบเฉย ๆ (30 ธ.ค. 2569 ถาม 12,120 ชิ้น
 * ตอบว่าหมด 0 หายไป 7,527) แต่ที่หายไปก็ยังมีบางชิ้นขายอยู่ จึงถือว่า "ไม่ทราบ" และซ่อนเมื่อหายติดกันหลายวันเท่านั้น
 *
 * คำตอบเดียวกันบอกราคาด้วย จึงใช้ปรับราคาบนหน้าร้านไปพร้อมกัน (OutsidePriceRefresh)
 */
class OutsideStockWatch
{
    private const BATCH = 100;

    /** ถามซ้ำเมื่อครบกี่ชั่วโมง (น้อยกว่า 24 เล็กน้อย ทุกชิ้นจึงถูกถามทุกวันแม้รอบเลื่อน) */
    private const ASK_EVERY_HOURS = 20;

    /** ทุกรอบถามชิ้นที่เพิ่งยืนยันว่ามีของพ่วงไปด้วยเท่านี้ ถ้าชิ้นพวกนี้หายไปพร้อมกัน = ฟีดมีปัญหา ไม่ใช่ของหมด */
    private const PROBES = 20;

    public function __construct(private readonly ProductVariantService $variants) {}

    /**
     * สต็อกของแต่ละสี/ขนาด (สินค้าที่รวมหลายหน้าเป็นชิ้นเดียว)
     *
     * @return array{asked: int, seen: int, sold_out: int, missing: int, repriced: int, error: ?string, odd: bool}
     */
    public function run(): array
    {
        $ids = Product::whereIn('parent_product_id', $this->mergedParents()->pluck('id'))->pluck('external_product_id')->filter()->unique()->values();
        $done = $this->ask($ids, isOption: true);
        // ทำทุกครั้งแม้ API ล่ม: เลขที่เก่าเกินไปต้องเลิกโชว์
        $this->settle();

        return $done;
    }

    /**
     * สินค้าลิงก์ทั้งหมด — ถามชิ้นที่ไม่ได้ถามนานที่สุดก่อน จำกัดจำนวนครั้งที่เรียก API ต่อรอบ
     *
     * @return array{asked: int, seen: int, sold_out: int, missing: int, repriced: int, error: ?string, odd: bool, hidden: int, returned: int}
     */
    public function sweep(int $batches): array
    {
        $ids = MarketplaceProduct::query()->stockWatched()
            ->where(fn ($q) => $q->whereNull('stock_asked_at')->orWhere('stock_asked_at', '<=', now()->subHours(self::ASK_EVERY_HOURS)))
            ->orderBy('stock_asked_at')->orderBy('id') // ยังไม่เคยถาม (ว่าง) มาก่อนเสมอ
            ->limit(max(1, $batches) * self::BATCH - self::PROBES)
            ->pluck('external_product_id')->unique()->values();

        $done = $this->ask($ids) + $this->settle();
        if ($ids->isNotEmpty()) {
            OutsideStockSettings::rememberRun($done);
        }

        return $done;
    }

    /**
     * ตัวนำเข้าเพิ่งได้คำตอบจากฟีดเดียวกันมา → ใช้เลย ของที่กลับมาขายจะขึ้นร้านทันทีไม่ต้องรอรอบตรวจ
     *
     * @param  iterable<int|string, array<string, mixed>>  $items  แถวจาก LazadaAffiliateService::getProductFeed()
     */
    public function learn(iterable $items): void
    {
        $items = collect($items);
        $rows = $this->rowsOf($items->pluck('product_id'));
        $prices = new OutsidePriceRefresh($items->pluck('product_id'));
        foreach ($items as $item) {
            $same = $rows->get((string) $item['product_id'], collect());
            $this->recordSeen($item, $same);
            $prices->record($item, $same);
        }
        $this->settle();
    }

    /**
     * ให้รอบตรวจถัดไปถามชิ้นเหล่านี้ก่อน (เช่น ดีลเพิ่งหมด ราคาที่โชว์อยู่ยังเป็นราคาดีล)
     *
     * @param  Collection<int, string>  $externalIds
     */
    public function askSoon(Collection $externalIds): void
    {
        MarketplaceProduct::whereIn('external_product_id', $externalIds->map(fn ($id) => (string) $id))->toBase()->update(['stock_asked_at' => null]);
    }

    /**
     * ปรับสิ่งที่ลูกค้าเห็นให้ตรงกับสถานะและค่าตั้งตอนนี้ — ซ่อนของที่ครบเงื่อนไข และคืนของที่กลับมา
     *
     * สวิตช์ปิด = คืนทุกชิ้นที่ระบบเคยซ่อน · สินค้าที่แอดมินซ่อนเอง (is_hidden) ไม่เกี่ยวและไม่ถูกแตะ
     *
     * @return array{hidden: int, returned: int} จำนวนที่เพิ่งซ่อน / เพิ่งคืน นับจากแคตตาล็อก (รวมชิ้นที่ใช้ส่งในแชทอย่างเดียว)
     */
    public function settle(): array
    {
        $gone = OutsideStockSettings::hiding() ? MarketplaceProduct::query()->stockGone(OutsideStockSettings::days())->pluck('id') : collect();
        $hiddenNow = MarketplaceProduct::whereNotNull('stock_hidden_at')->pluck('id');
        $hide = $gone->diff($hiddenNow);
        $return = $hiddenNow->diff($gone);

        foreach ($hide->chunk(1000) as $ids) {
            MarketplaceProduct::whereIn('id', $ids)->toBase()->update(['stock_hidden_at' => now()]);
        }
        foreach ($return->chunk(1000) as $ids) {
            MarketplaceProduct::whereIn('id', $ids)->toBase()->update(['stock_hidden_at' => null]);
        }

        $this->mirrorToShop();

        return ['hidden' => $hide->count(), 'returned' => $return->count()];
    }

    /**
     * จำนวนสินค้าลิงก์แยกตามสถานะ
     *
     * @return array{total: int, in_stock: int, sold_out: int, unknown: int, unasked: int, due: int, hidden: int, kept: int}
     */
    public function summary(bool $shopOnly = true): array
    {
        $rows = fn () => MarketplaceProduct::query()->stockWatched()->when($shopOnly, fn ($q) => $q->onStorefront());
        $states = $rows()->toBase()->selectRaw('stock_state, count(*) as c')->groupBy('stock_state')->pluck('c', 'stock_state');

        return [
            'total' => (int) $states->sum(),
            'in_stock' => (int) ($states[MarketplaceProduct::STOCK_IN] ?? 0),
            'sold_out' => (int) ($states[MarketplaceProduct::STOCK_OUT] ?? 0),
            'unknown' => (int) ($states[MarketplaceProduct::STOCK_UNKNOWN] ?? 0),
            'unasked' => (int) ($states[''] ?? 0),
            'due' => $rows()->stockGone(OutsideStockSettings::days())->count(),
            'hidden' => $rows()->whereNotNull('stock_hidden_at')->count(),
            'kept' => $rows()->where('stock_keep_until', '>', now())->count(),
        ];
    }

    /**
     * @param  Collection<int, string>  $ids
     * @return array{asked: int, seen: int, sold_out: int, missing: int, repriced: int, error: ?string, odd: bool}
     */
    private function ask(Collection $ids, bool $isOption = false): array
    {
        $out = ['asked' => 0, 'seen' => 0, 'sold_out' => 0, 'missing' => 0, 'repriced' => 0, 'error' => null, 'odd' => false];
        if ($ids->isEmpty()) {
            return $out;
        }

        $api = LazadaAffiliateService::forActiveAccount();
        if (! $api) {
            $out['error'] = 'ไม่มีบัญชี Lazada Affiliate ที่มี User Token';

            return $out;
        }

        $all = $ids->concat(MarketplaceProduct::where('stock_state', MarketplaceProduct::STOCK_IN)
            ->orderByDesc('stock_checked_at')->orderByDesc('id')->limit(self::PROBES)->pluck('external_product_id'))->unique()->values();
        // ครั้งก่อนตอบอยู่ชิ้นไหนบ้าง — ต้องอ่านก่อนเขียนคำตอบรอบนี้
        $rows = $this->rowsOf($all);
        $prices = new OutsidePriceRefresh($all);
        $answered = $rows->filter(fn (Collection $same) => in_array($same->first()->stock_state, [MarketplaceProduct::STOCK_IN, MarketplaceProduct::STOCK_OUT], true))->keys()->map(fn ($id) => (string) $id);
        $wanted = $ids->flip();
        $asked = $seen = collect();

        foreach ($all->chunk(self::BATCH)->values() as $i => $batch) {
            if ($i > 0) {
                usleep(300_000); // ไม่ยิงรัวใส่ API
            }
            $answer = $api->getProductFeed(limit: self::BATCH, productIds: $batch->values()->all());
            $out['asked'] += $batch->filter(fn ($id) => $wanted->has($id))->count();
            if (! $answer['ok']) {
                $out['error'] = $answer['error'];

                break; // API มีปัญหา รอบหน้าค่อยถามใหม่ (ชุดนี้ไม่นับว่าหาย)
            }
            $asked = $asked->concat($batch);
            foreach (collect($answer['items'])->whereIn('product_id', $batch->all()) as $item) {
                $isWanted = $wanted->has($item['product_id']);
                $same = $rows->get((string) $item['product_id'], collect());
                $stock = $this->recordSeen($item, $same, $isOption && $isWanted);
                $repriced = $prices->record($item, $same);
                $seen->push((string) $item['product_id']);
                $out['seen'] += $isWanted ? 1 : 0;
                $out['sold_out'] += $isWanted && $stock === 0 ? 1 : 0;
                $out['repriced'] += $isWanted && $repriced ? 1 : 0;
            }
        }

        $missing = $asked->diff($seen)->values();
        $out['missing'] = $missing->filter(fn ($id) => $wanted->has($id))->count();
        $known = $answered->intersect($asked)->count();
        // ของที่เคยตอบหายพร้อมกันเกินครึ่ง = ฟีดมีปัญหา · ยังไม่มีของที่เคยตอบให้เทียบ (รอบแรก) = ดูว่าไม่ตอบเลยสักชิ้นไหม
        $out['odd'] = $known >= self::PROBES
            ? $answered->intersect($missing)->count() > $known / 2
            : $seen->isEmpty() && $asked->count() >= self::PROBES;
        if (! $out['odd']) {
            $this->recordMissing($missing->flatMap(fn ($id) => $rows->get($id)?->pluck('id') ?? []));
        }

        return $out;
    }

    /**
     * แถวในแคตตาล็อกของเลขสินค้า Lazada — หาครั้งเดียวแล้วเขียนตาม id (external_product_id ไม่มีดัชนีของตัวเอง หาทีละชิ้นช้ามาก)
     *
     * @param  Collection<int, string>  $externalIds
     * @return Collection<array-key, Collection<int, MarketplaceProduct>>
     */
    private function rowsOf(Collection $externalIds): Collection
    {
        return MarketplaceProduct::whereIn('external_product_id', $externalIds->map(fn ($id) => (string) $id))
            ->get(['id', 'external_product_id', 'stock_state', 'fulfillment_mode', 'price', 'original_price', 'commission_rate', 'commission_amount', 'deal_verified_at', 'deal_discount_percent'])
            ->groupBy('external_product_id');
    }

    /**
     * Lazada ตอบชิ้นนี้มา — คืนสต็อกจริง
     *
     * @param  array<string, mixed>  $item
     * @param  Collection<int, MarketplaceProduct>  $rows  แถวของสินค้านี้ในแคตตาล็อก
     */
    private function recordSeen(array $item, Collection $rows, bool $isOption = false): int
    {
        $stock = $item['out_of_stock'] ? 0 : max(0, min((int) $item['stock'], OutsideProductMerger::MAX_STOCK));
        MarketplaceProduct::whereIn('id', $rows->pluck('id'))->toBase()->update([
            'stock_quantity' => $stock,
            'stock_state' => $stock > 0 ? MarketplaceProduct::STOCK_IN : MarketplaceProduct::STOCK_OUT,
            'stock_checked_at' => now(),
            'stock_asked_at' => now(),
            'stock_missing_since' => null,
            'stock_missed_days' => 0,
            ...($isOption ? ['is_available' => $stock > 0] : []),
        ]);

        return $stock;
    }

    /**
     * ไม่มีในคำตอบ = ไม่รู้ (ออกจากโปรแกรม affiliate หรือหน้าสินค้าปิดไปแล้ว) ไม่ได้แปลว่าของหมด → จดว่าหายกี่วันติด ไม่แก้สต็อกเดิม
     *
     * นับวันละครั้ง ถามหลายรอบในวันเดียวก็นับเป็นวันเดียว
     *
     * @param  Collection<int, int>  $ids  id ของแถวในแคตตาล็อก
     */
    private function recordMissing(Collection $ids): void
    {
        foreach ($ids->chunk(500) as $chunk) {
            $rows = fn () => MarketplaceProduct::whereIn('id', $chunk)->toBase();
            $rows()->where(fn ($q) => $q->whereNull('stock_missing_since')->orWhere('stock_asked_at', '<', today()))->increment('stock_missed_days');
            $rows()->whereNull('stock_missing_since')->update(['stock_missing_since' => now()]);
            $rows()->update(['stock_state' => MarketplaceProduct::STOCK_UNKNOWN, 'stock_asked_at' => now()]);
        }
    }

    /**
     * ให้หน้าร้านตรงกับแคตตาล็อก (แยกจาก is_hidden ของแอดมิน และไม่ถูกตัวนำเข้าเขียนทับ)
     */
    private function mirrorToShop(): void
    {
        $gone = MarketplaceProduct::whereNotNull('stock_hidden_at')->pluck('external_product_id')->map(fn ($id) => (string) $id)->all();
        $links = fn () => Product::where('is_affiliate', true)->where('external_platform', 'lazada')->whereNotNull('external_product_id')->toBase();
        $changed = $links()->whereNotNull('source_hidden_at')->whereNotIn('external_product_id', $gone)->update(['source_hidden_at' => null]);
        foreach (array_chunk($gone, 1000) as $ids) {
            $changed += $links()->whereNull('source_hidden_at')->whereIn('external_product_id', $ids)->update(['source_hidden_at' => now()]);
        }

        // สินค้าที่รวมหลายแบบ: ซ่อนทั้งชิ้นเมื่อไม่เหลือแบบที่ซื้อได้เลย
        foreach ($this->mergedParents() as $parent) {
            $this->variants->refreshParent($parent);
            $soldOut = OutsideStockSettings::hiding() && $parent->stock_status === 'out_of_stock';
            if ($soldOut !== ($parent->source_hidden_at !== null)) {
                $parent->forceFill(['source_hidden_at' => $soldOut ? now() : null])->saveQuietly();
                $changed++;
            }
        }

        if ($changed > 0) {
            Cache::forget(StorefrontController::FLASH_DEALS_CACHE_KEY);
        }
    }

    /**
     * @return Collection<int, Product>
     */
    private function mergedParents(): Collection
    {
        return Product::where('is_affiliate', true)->where('sku', 'like', OutsideProductMerger::SKU_PREFIX.'%')->get();
    }
}
