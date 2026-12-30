<?php

namespace App\Services\Sourcing;

use App\Models\Product;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingKeyword;
use App\Support\SourcingSettings;

/**
 * วางแผนงานทุก 10 นาที: เติมของแต่ละหมวดให้ครบจำนวนต่อวัน และตรวจราคาของเดิมตามรอบ
 *
 * หมวดหนึ่งมีการค้นค้างอยู่ได้ครั้งละ 1 งาน จึงไม่ค้นเกินจำเป็น และหมวดที่หาของไม่ได้ไม่แย่งเวลาหมวดอื่น
 */
class SourcingPlanner
{
    /** ค้นได้กี่ครั้งต่อหมวด (หรือต่อแคมเปญ) ต่อวัน — หาไม่ครบก็หยุด พรุ่งนี้ค้นหน้าต่อไป */
    private const SEARCHES_PER_DAY = 15;

    private const REFRESH_BATCH = 60;

    /** ราคาที่ตรวจภายในกี่ชั่วโมงถือว่าใหม่พอสำหรับคนที่กำลังจะซื้อ */
    private const CART_FRESH_HOURS = 3;

    /** งานเร่งค้างคิวได้ไม่เกินนี้ กันคนกดใส่ตะกร้ารัว ๆ จนเปิดหน้าไม่ทัน */
    private const SOON_LIMIT = 30;

    public function __construct(private readonly SourcingQueue $queue) {}

    /**
     * @return array{searches: int, refreshes: int}
     */
    public function run(): array
    {
        $this->queue->releaseExpired();

        return ['searches' => $this->planImports(), 'refreshes' => $this->planRefreshes()];
    }

    private function planImports(): int
    {
        $s = SourcingSettings::all();
        if (! $s['enabled'] || SourcedProduct::where('status', SourcedProduct::ACTIVE)->count() >= $s['max_products']) {
            return 0;
        }

        $made = 0;
        $keywords = SourcingKeyword::runnable()->orderByRaw('last_run_at IS NULL DESC')->orderBy('last_run_at')->orderBy('id')->get()
            ->groupBy(fn (SourcingKeyword $k) => $k->is_campaign ? 'k'.$k->id : 'c'.$k->category_id);
        foreach ($keywords as $group) {
            /** @var SourcingKeyword $keyword */
            $keyword = $group->first();
            $searches = $this->jobs($keyword)->where('type', SourcingJob::SEARCH);
            if ($this->remaining($keyword) <= 0
                || (clone $searches)->whereIn('status', SourcingJob::OPEN)->exists()
                || (clone $searches)->where('created_at', '>=', self::today())->count() >= self::SEARCHES_PER_DAY) {
                continue;
            }
            $this->queue->push($keyword->platform, SourcingJob::SEARCH, SourcingJob::ORIGIN_AUTO,
                ['keyword' => $keyword->keyword, 'page' => max(1, $keyword->next_page)], SourcingJob::PRIORITY_AUTO,
                ['keyword_id' => $keyword->id, 'category_id' => $keyword->category_id]);
            $keyword->update(['last_run_at' => now()]);
            $made++;
        }

        return $made;
    }

    private function planRefreshes(): int
    {
        $open = SourcingJob::where('origin', SourcingJob::ORIGIN_REFRESH)->whereIn('status', SourcingJob::OPEN)->count();
        $room = self::REFRESH_BATCH - $open;
        if ($room <= 0) {
            return 0;
        }

        $due = SourcedProduct::where('next_check_at', '<=', now())->whereHas('product')->orderBy('next_check_at')->limit($room)->get();
        foreach ($due as $source) {
            // Flash Sale จบแล้ว ราคาน่าจะขึ้น ตรวจก่อนงานอื่น
            $this->refresh($source, $source->price_until?->isPast() ? SourcingJob::PRIORITY_SOON : SourcingJob::PRIORITY_REFRESH);
        }

        // เครื่องปิดไปนาน: ราคาที่ไม่ได้ตรวจเกินกำหนดห้ามขายต่อ (ทุนอาจขึ้นไปแล้ว)
        SourcedProduct::where('status', SourcedProduct::ACTIVE)->where('checked_at', '<', now()->subHours(SourcingSettings::get('stale_hours')))
            ->limit(500)->get()->each(fn ($s) => app(SourcingPublisher::class)->stopSelling($s, SourcedProduct::STALE, 'ตรวจราคาไม่ได้นานเกินกำหนด'));

        return $due->count();
    }

    /**
     * ลูกค้าหยิบใส่ตะกร้า → ตรวจราคาและสต็อกจริงให้ทันก่อนจ่ายเงิน
     *
     * @return bool ส่งตรวจไหม (เพิ่งตรวจไป / ไม่ใช่ของจากต้นทาง = ไม่ส่ง)
     */
    public function checkBeforeBuying(int $productId): bool
    {
        $product = Product::whereKey($productId)->whereNotNull('external_platform')->where('is_affiliate', false)->first(['id', 'parent_product_id']);
        $source = $product ? SourcedProduct::where('product_id', $product->parent_product_id ?: $product->id)->where('status', SourcedProduct::ACTIVE)->first() : null;
        // ใกล้จ่ายเงินต้องเพิ่งเช็ก จึงใช้ช่วงเดียวกับตอนสั่งซื้อถ้าตั้งไว้สั้นกว่า
        $minutes = min(self::CART_FRESH_HOURS * 60, (int) SourcingSettings::get('order_check_minutes') ?: PHP_INT_MAX);
        if (! $source || $source->checkedSince(now()->subMinutes($minutes)) || $this->askedSince($source, now()->subMinutes(30))
            || ! $this->hasRoomForSoon()) {
            return false;
        }
        $this->refresh($source, SourcingJob::PRIORITY_SOON);

        return true;
    }

    /**
     * หน้าสรุปยอดก่อนจ่าย (เว็บและแอป): ของที่ค้างตะกร้ามานานได้ตรวจราคาอีกรอบ · ล้มได้โดยไม่กระทบการสั่งซื้อ
     *
     * @param  iterable<Product|null>  $products
     */
    public static function checkCart(iterable $products): void
    {
        foreach ($products as $product) {
            if ($product && filled($product->external_platform) && ! $product->is_affiliate) {
                rescue(fn () => app(self::class)->checkBeforeBuying((int) $product->id));
            }
        }
    }

    /** คิวงานเร่งยังรับเพิ่มได้ไหม */
    public function hasRoomForSoon(): bool
    {
        return SourcingJob::where('status', 'queued')->where('priority', SourcingJob::PRIORITY_SOON)->count() < self::SOON_LIMIT;
    }

    /** มีงานเปิดหน้าสินค้านี้ตั้งแต่เวลานี้แล้วไหม */
    public function askedSince(SourcedProduct $source, \DateTimeInterface $since): bool
    {
        return SourcingJob::where('type', SourcingJob::PRODUCT)->where('query_key', $source->platform.':'.$source->item_id)
            ->where('created_at', '>', $since)->exists();
    }

    public function refresh(SourcedProduct $source, int $priority): SourcingJob
    {
        $key = $source->platform.':'.$source->item_id;
        $open = SourcingJob::where('type', SourcingJob::PRODUCT)->where('query_key', $key)->where('status', 'queued')->first();
        if ($open) {
            $open->update(['priority' => min($open->priority, $priority)]);

            return $open;
        }
        // เลื่อนรอบไว้ก่อน รอบวางแผนถัดไปจะได้ไม่สร้างงานซ้ำ (ผลจริงตั้งเวลาใหม่ให้อีกที)
        $source->update(['next_check_at' => now()->addHours(6)]);

        return $this->queue->push($source->platform, SourcingJob::PRODUCT, SourcingJob::ORIGIN_REFRESH,
            ['url' => $source->url, 'item_id' => $source->item_id], $priority, ['query_key' => $key]);
    }

    /**
     * วันนี้ยังต้องหาอีกกี่ชิ้นในหมวด (หรือแคมเปญ) ของคำค้นนี้
     *
     * @param  bool  $countOpen  นับหน้าสินค้าที่กำลังรอเปิดด้วยไหม
     */
    public function remaining(SourcingKeyword $keyword, bool $countOpen = true): int
    {
        $quota = $keyword->is_campaign ? (int) $keyword->daily_quota : (int) SourcingSettings::get('daily_per_category');
        $done = SourcedProduct::where('origin', SourcingJob::ORIGIN_AUTO)->where('created_at', '>=', self::today())
            ->whereIn('keyword_id', $this->siblings($keyword))->count();
        $open = $countOpen
            ? $this->jobs($keyword)->where('type', SourcingJob::PRODUCT)->whereIn('status', SourcingJob::OPEN)->count() : 0;

        return $quota - $done - $open;
    }

    /**
     * นำเข้าวันนี้ต่อหมวด (เฉพาะคำค้นประจำหมวด ไม่รวมแคมเปญ)
     *
     * @return array<int, int> category_id => จำนวน
     */
    public function importedToday(): array
    {
        return SourcedProduct::query()->join('sourcing_keywords as k', 'k.id', '=', 'sourced_products.keyword_id')
            ->where('k.is_campaign', false)->where('sourced_products.origin', SourcingJob::ORIGIN_AUTO)
            ->where('sourced_products.created_at', '>=', self::today())
            ->groupBy('k.category_id')->selectRaw('k.category_id, COUNT(*) as n')->pluck('n', 'category_id')->map(fn ($n) => (int) $n)->all();
    }

    public static function today(): \Carbon\CarbonInterface
    {
        return now('Asia/Bangkok')->startOfDay()->setTimezone(config('app.timezone'));
    }

    private function jobs(SourcingKeyword $keyword)
    {
        return SourcingJob::where('origin', SourcingJob::ORIGIN_AUTO)->whereIn('keyword_id', $this->siblings($keyword));
    }

    /** คำค้นที่ใช้โควตาเดียวกัน */
    private function siblings(SourcingKeyword $keyword)
    {
        return $keyword->is_campaign
            ? [$keyword->id]
            : SourcingKeyword::where('is_campaign', false)->where('category_id', $keyword->category_id)->select('id');
    }
}
