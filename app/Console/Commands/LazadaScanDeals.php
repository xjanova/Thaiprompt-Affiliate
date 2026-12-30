<?php

namespace App\Console\Commands;

use App\Http\Controllers\StorefrontController;
use App\Models\MarketplaceAccount;
use App\Models\MarketplacePlatform;
use App\Models\MarketplaceProduct;
use App\Models\MlmGlobalSetting;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Marketplace\LazadaAffiliateService;
use App\Services\Marketplace\LazadaDealFinds;
use App\Services\Marketplace\LazadaDealScanner;
use App\Services\RiderNotificationService;
use App\Services\Seller\ProductVariantService;
use App\Services\Sourcing\SourcingCategories;
use App\Support\LazadaDealSettings;
use App\Support\LazadaGiveaway;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ⚡ กวาด "สินค้าที่ Lazada จัดโปรจริง" ขึ้นแถบ Flash Deals หน้าแรก
 *
 * ทำไมต้องมีคำสั่งนี้ (บันทึกไว้กันลืม):
 *   Flash Deals เดิมคัดจาก `compare_at_price > price OR is_featured` ซึ่งวัดจริงบนพร็อด
 *   2026-09-09 ได้ 85 ชิ้น **เป็นสินค้า seeder เดโมทั้ง 85 ชิ้น** (iPhone/คอร์สเรียน/โซฟา IKEA)
 *   ส่วนสินค้า affiliate จริง 2,104 ชิ้น ไม่มี compare_at_price สักชิ้นเดียว
 *   เพราะฟีด affiliate ทางการคืนแค่ `discountPrice` — ไม่มีราคาก่อนลด
 *
 * เส้นทางข้อมูล 3 ทอด (แต่ละทอดตัดของที่เชื่อไม่ได้ทิ้ง):
 *   1) Chrome ค้นหน้ารายการ Lazada → ได้ราคาก่อนลด  (LazadaDealFinds)
 *      เซิร์ฟเวอร์ค้นเองไม่ได้: เจอหน้ายืนยันตัวตนทุกครั้งตั้งแต่ 9 ก.ย. 2569 และเราไม่แก้หรือหลบหน้านั้น
 *      คำสั่งนี้จึงแค่ฝากคำค้นไว้ในคิว แล้วใช้ผลที่ค้นเสร็จแล้ว (รอบเดียวกันไม่ต้องรอผล)
 *   2) ฟีด affiliate ทางการ → ราคาที่จ่ายจริงตอนนี้ + "กินค่าคอมได้" + เรตค่าคอมจริง + ยังมีของ
 *   3) API สร้างลิงก์      → ได้ลิงก์ที่ track ค่าคอมของเรา (ไม่ได้ลิงก์ = ไม่เอาขึ้นหน้าแรก)
 *
 * Usage:
 *   php artisan lazada:scan-deals --dry
 *   php artisan lazada:scan-deals --limit=24
 *   php artisan lazada:scan-deals --keyword="หม้อทอดไร้น้ำมัน" --min-discount=40
 */
class LazadaScanDeals extends Command
{
    protected $signature = 'lazada:scan-deals
        {--account=2 : id ของ MarketplaceAccount (program_type=affiliate_native)}
        {--keyword= : ทำเฉพาะคำค้นนี้คำเดียว (ว่าง = ใช้ทุกคำที่ตั้งไว้ในหลังบ้าน)}
        {--limit= : เอาขึ้นหน้าแรกสูงสุดกี่ชิ้น (ว่าง = ตามที่ตั้งไว้ในหลังบ้าน)}
        {--min-discount= : ส่วนลดขั้นต่ำ % (ว่าง = ตามที่ตั้งไว้ในหลังบ้าน)}
        {--min-commission= : ค่าคอมขั้นต่ำ % (ว่าง = ตามที่ตั้งไว้ในหลังบ้าน)}
        {--max-price= : ราคาสูงสุด (ว่าง = ตามที่ตั้งไว้ในหลังบ้าน)}
        {--scheduled : ถูกเรียกจาก cron — เคารพสวิตช์เปิด/ปิดในหลังบ้าน}
        {--dry : รายงานจากผลค้นที่มีอยู่ ไม่ฝากค้นเพิ่มและไม่เขียนฐานข้อมูล}';

    protected $description = '⚡ กวาดสินค้าที่ Lazada จัดโปรจริง (มีราคาก่อนลด + กินค่าคอมได้) ขึ้นแถบ Flash Deals';

    /** ถามฟีดทีละกี่ชิ้น (ฟีดรับสูงสุด 100) */
    private const FEED_CHUNK = 100;

    /** ถามฟีดไม่เกินกี่ชิ้นต่อรอบ */
    private const FEED_MAX = 600;

    public function handle(LazadaDealFinds $finds): int
    {
        // 🎚️ สวิตช์ใหญ่ในหลังบ้าน — มีผลเฉพาะรอบที่ cron เรียก
        //    การกดปุ่ม "กวาดเดี๋ยวนี้" หรือรันมือจาก CLI ต้องทำงานได้เสมอ
        //    (ไม่งั้นแอดมินปิดสวิตช์แล้วจะทดสอบเกณฑ์ใหม่ไม่ได้เลย)
        if ($this->option('scheduled') && ! LazadaDealSettings::enabled()) {
            $this->line('⏸️  ปิดการกวาดอัตโนมัติอยู่ (หลังบ้าน → Lazada Hub → Flash Deals) — ข้ามรอบนี้');
            $this->expireStaleDeals(false);

            return self::SUCCESS;
        }

        $account = MarketplaceAccount::find((int) $this->option('account'));
        if (! $account) {
            $this->error('❌ ไม่พบบัญชี marketplace_accounts id='.$this->option('account'));

            return self::FAILURE;
        }

        // ⚠️ ต้องอ่านผ่าน LazadaDealSettings เสมอ ห้ามเรียก config() ตรง ๆ
        //    ค่าที่แอดมินตั้งในหลังบ้านอยู่ใน marketplace_settings และต้องทับ config ให้ครบทุกฝั่ง
        $filters = LazadaDealSettings::filters();
        $limits = LazadaDealSettings::limits();

        $minDiscount = (int) ($this->option('min-discount') ?: $filters['min_discount_percent']);
        $maxDiscount = (int) $filters['max_discount_percent'];
        $minCommission = (float) ($this->option('min-commission') ?: $filters['min_commission_percent']);
        $minPrice = (float) $filters['min_price'];
        $maxPrice = (float) ($this->option('max-price') ?: $filters['max_price']);
        $minRating = (float) ($filters['min_rating'] ?? 0);
        $minReviews = (int) ($filters['min_reviews'] ?? 0);
        $minSold = (int) ($filters['min_sold'] ?? 0);
        $pages = $limits['pages_per_keyword'];
        $publishLimit = max(1, (int) ($this->option('limit') ?: $limits['publish_limit']));
        $maxPerSeed = max(1, (int) ($limits['max_per_seed'] ?? 99));
        $linkBudget = max(1, (int) $limits['link_budget']);
        $dry = (bool) $this->option('dry');

        $seeds = $this->resolveSeeds();
        if (empty($seeds)) {
            $this->error('❌ ไม่มีคำค้นให้กวาด — เพิ่มคำค้นที่ หลังบ้าน → Lazada Hub → ⚡ Flash Deals');

            return self::FAILURE;
        }

        $this->info('⚡ กวาดโปร Lazada '.count($seeds).' คำค้น × '.$pages.' หน้า'.($dry ? ' (dry-run)' : ''));
        $this->line(sprintf('   เกณฑ์: ลด %d-%d%% · ค่าคอม ≥ %.1f%% · ราคา %s-%s฿ · เอาขึ้นไม่เกิน %d ชิ้น (คำค้นละไม่เกิน %d)',
            $minDiscount, $maxDiscount, $minCommission,
            number_format($minPrice), number_format($maxPrice), $publishLimit, $maxPerSeed));
        $this->line(sprintf('   ด่านคุณภาพ: เรตติ้ง ≥ %.1f · รีวิว ≥ %d · ขายแล้ว ≥ %d',
            $minRating, $minReviews, $minSold));
        $this->newLine();

        $isDeal = fn (array $row) => $row['discount_percent'] >= $minDiscount && $row['discount_percent'] <= $maxDiscount
            && $row['price'] >= $minPrice && $row['price'] <= $maxPrice;

        // ── 1) ผลค้นจาก Chrome → ผู้เข้าชิงพร้อมราคาก่อนลด ──────────────────
        $asked = $dry ? 0 : $finds->ask($seeds, $pages);
        $found = $finds->recent($seeds, $pages);
        $summary = ['asked' => $asked, 'searched' => $found['searched'], 'seen' => $found['seen'], 'candidates' => 0, 'published' => 0];
        $this->line(sprintf('  ฝาก Chrome ค้นเพิ่ม %d หน้า · ผลค้นที่ใช้ได้ %d หน้า (%d ชิ้น)', $asked, $found['searched'], $found['seen']));

        if ($found['searched'] === 0) {
            return $this->nothing($dry, $summary, $finds->whyNothing());
        }

        // ด่านคุณภาพ — ส่วนลดอย่างเดียวเชื่อไม่ได้ (ผู้ขายตั้งราคาก่อนลดเองได้)
        // ต้องมีร่องรอยว่ามีคนซื้อจริงและพอใจจริงประกอบด้วย
        $candidates = collect($found['rows'])
            ->filter(fn (array $row) => ! LazadaGiveaway::matches($row['name']) && $isDeal($row) && $row['rating'] >= $minRating && $row['review_count'] >= $minReviews && $row['sold_count'] >= $minSold)
            ->sortByDesc('discount_percent')->take(self::FEED_MAX)->keyBy('item_id');
        $summary['candidates'] = $candidates->count();

        if ($candidates->isEmpty()) {
            return $this->nothing($dry, $summary, 'Chrome อ่านหน้า Lazada ได้ '.number_format($found['seen']).' ชิ้น แต่ไม่มีชิ้นไหนผ่านเกณฑ์ ลองผ่อนเกณฑ์หรือเพิ่มคำค้น');
        }

        // ── 2) ถามฟีดทางการ: ราคาจริง + ค่าคอม + ยังมีของไหม ────────────────────
        $service = new LazadaAffiliateService($account);
        $eligible = [];
        $feedError = null;

        foreach ($candidates->keys()->chunk(self::FEED_CHUNK) as $chunk) {
            $feed = $service->getProductFeed(1, 1, self::FEED_CHUNK, null, $chunk->values()->all());
            if (! $feed['ok']) {
                $feedError = $feed['error'] ?? 'ไม่ทราบสาเหตุ';
                $this->warn('  ⚠️  ฟีดตอบไม่สำเร็จ: '.$feedError);

                continue;
            }
            foreach ($feed['items'] as $item) {
                $eligible[(string) $item['product_id']] = $item;
            }
            usleep((int) $limits['link_sleep_us']);
        }
        $summary['eligible'] = count($eligible);
        $this->info('🔗 อยู่ในโปรแกรม affiliate '.count($eligible).'/'.$candidates->count().' ชิ้น');

        if (empty($eligible)) {
            return $this->nothing($dry, $summary, $feedError !== null
                ? 'ฟีดทางการของ Lazada ตอบไม่สำเร็จ ('.$feedError.') จึงยืนยันราคาไม่ได้'
                : 'ไม่มีชิ้นไหนอยู่ในโปรแกรม affiliate ตรวจ User Token ของบัญชี affiliate');
        }

        $deals = [];
        $ended = [];
        $lowCommission = 0;
        foreach ($candidates as $itemId => $row) {
            $feedItem = $eligible[(string) $itemId] ?? null;
            // ชื่อในฟีดเป็นอีกภาษากับหน้ารายการได้ จึงดูคำว่าของแถมทั้งสองชื่อ
            if ($feedItem === null || LazadaGiveaway::matches($feedItem['name'])) {
                continue;
            }
            $row = LazadaDealScanner::withFeedPrice($row, (float) $feedItem['price']);
            if ($row === null || ! $isDeal($row) || $feedItem['out_of_stock']) {
                $ended[] = (string) $itemId;

                continue;
            }
            // ฟีดคืนค่าคอมเป็นเศษส่วน (0.05 = 5%)
            $row['commission_percent'] = round(((float) $feedItem['commission_rate']) * 100, 2);
            if ($row['commission_percent'] < $minCommission) {
                $lowCommission++;

                continue;
            }
            $deals[] = $row;
        }
        // ลดมากอยู่หน้าสุด (เรียงใหม่ เพราะราคาจริงทำให้ส่วนลดเปลี่ยน)
        usort($deals, fn (array $a, array $b) => $b['discount_percent'] <=> $a['discount_percent']);
        $summary += ['confirmed' => count($deals), 'not_a_deal' => count($ended), 'low_commission' => $lowCommission];
        $this->info(sprintf('📋 เข้าเกณฑ์ %d ชิ้น → ราคาจริงยังลดถึงเกณฑ์ %d · ราคาจริงไม่ถึงเกณฑ์หรือหมด %d · ค่าคอมต่ำ %d',
            $candidates->count(), count($deals), count($ended), $lowCommission));

        if (! $dry) {
            $this->endDeals($ended);
        }
        if ($deals === []) {
            return $this->nothing($dry, $summary, 'ตรวจกับฟีดทางการแล้วไม่มีชิ้นไหนลดถึงเกณฑ์จริงและได้ค่าคอมถึงเกณฑ์');
        }

        // ── 3) ขอลิงก์ค่าคอม + เขียนลงฐาน ────────────────────────────────────
        $store = $this->ensureLazadaStore($account);
        $platformId = MarketplacePlatform::where('slug', 'lazada')->value('id') ?? $account->platform_id;
        $fallbackCategoryId = $this->ensureLazadaCategory()->id;
        $commissionPerPv = max(0.01, (float) MlmGlobalSetting::get('commission_per_pv', 1));
        $dividendPercent = (float) MlmGlobalSetting::get('lazada_affiliate_dividend_percent', 50);

        $published = 0;
        $noLink = 0;
        $failed = 0;
        $linksAsked = 0;
        $perSeed = [];
        $verifiedAt = now();

        foreach ($deals as $row) {
            if ($published >= $publishLimit || $linksAsked >= $linkBudget) {
                break;
            }
            // 🎯 เฉลี่ยตามคำค้น ไม่งั้นหมวดที่ลดหนักกินหน้าแรกหมด
            if (($perSeed[$row['seed_index']] ?? 0) >= $maxPerSeed) {
                continue;
            }

            $itemId = (string) $row['item_id'];
            $feedItem = $eligible[$itemId];
            $commissionPercent = $row['commission_percent'];

            $linksAsked++;
            $affiliateUrl = $service->getProductLink($itemId);
            usleep((int) $limits['link_sleep_us']);

            if (! $affiliateUrl) {
                $noLink++;

                continue;
            }
            $perSeed[$row['seed_index']] = ($perSeed[$row['seed_index']] ?? 0) + 1;

            if ($dry) {
                $published++;
                $this->line(sprintf('  [dry] -%d%% | %s฿ ← %s฿ | คอม %.1f%% | ⭐%.1f (%d) | ขาย %s | %s',
                    $row['discount_percent'],
                    number_format($row['price'], 0),
                    number_format($row['original_price'], 0),
                    $commissionPercent,
                    $row['rating'],
                    $row['review_count'],
                    number_format($row['sold_count']),
                    mb_substr($row['name'], 0, 38)));

                continue;
            }

            try {
                $commissionAmount = round($row['price'] * ($commissionPercent / 100), 2);
                $pv = round($commissionAmount * ($dividendPercent / 100) / $commissionPerPv, 2);

                $marketplaceProduct = $this->upsertMarketplaceProduct(
                    $row, $itemId, $account->id, $platformId, $affiliateUrl,
                    $commissionPercent, $commissionAmount, $feedItem, $verifiedAt
                );

                $this->upsertStorefrontProduct(
                    $row, $itemId, $store, $fallbackCategoryId, $affiliateUrl,
                    $commissionPercent, $pv, $verifiedAt, $marketplaceProduct
                );

                $published++;
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('lazada:scan-deals เขียนสินค้าไม่สำเร็จ', [
                    'item_id' => $itemId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (! $dry && $published > 0) {
            // ของที่เคยพักขายเพราะหมด เพิ่งยืนยันว่ากลับมาขาย → ขึ้นแถบดีลได้ทันที
            app(\App\Services\Shop\OutsideStockWatch::class)->learn($eligible);
            $store->update(['total_products' => Product::where('store_id', $store->id)->count()]);
            Cache::forget(StorefrontController::FLASH_DEALS_CACHE_KEY);
        }

        $summary = ['published' => $published, 'no_link' => $noLink, 'failed' => $failed] + $summary;
        if ($published === 0) {
            return $this->nothing($dry, $summary, 'มีของเข้าเกณฑ์ '.count($deals).' ชิ้น แต่ขอลิงก์ค่าคอมไม่ได้หรือบันทึกไม่สำเร็จ รายละเอียดอยู่ใน log');
        }

        $expired = $this->expireStaleDeals($dry);
        $this->recordRun($dry, $summary + ['expired' => $expired]);

        $this->newLine();
        $this->info(sprintf('✅ ขึ้นหน้าแรก %d ชิ้น | ไม่มีลิงก์ %d | ค่าคอมต่ำกว่าเกณฑ์ %d | ล้มเหลว %d | ดีลเก่าหมดอายุ %d%s',
            $published, $noLink, $lowCommission, $failed, $expired, $dry ? ' (dry-run ไม่ได้เขียนฐาน)' : ''));

        return self::SUCCESS;
    }

    /**
     * บันทึกสรุปผลการรันไว้ให้หลังบ้านอ่าน
     *
     * ⚠️ dry-run ห้ามเขียนทับสรุปของรอบจริง — ไม่งั้นหลังบ้านจะโชว์ "ขึ้นหน้าแรก 12 ชิ้น"
     *    ทั้งที่รอบนั้นไม่ได้เขียนอะไรลงฐานเลย
     *
     * @param  array<string,mixed>  $summary
     */
    private function recordRun(bool $dry, array $summary): void
    {
        if ($dry) {
            return;
        }

        LazadaDealSettings::recordRun($summary + ['at' => now()->toIso8601String()]);
    }

    /**
     * รอบนี้ไม่มีของขึ้นหน้าแรก — จดสาเหตุ และบอกแอดมินเมื่อเป็นแบบนี้มาหลายวัน
     *
     * @param  array<string,mixed>  $summary
     */
    private function nothing(bool $dry, array $summary, string $why): int
    {
        $this->warn('⚠️  '.$why);
        $expired = $this->expireStaleDeals($dry);
        $this->recordRun($dry, $summary + ['expired' => $expired, 'note' => $why]);

        if (! $dry && $this->option('scheduled') && ($since = LazadaDealSettings::silentSince()) && LazadaDealSettings::alertDue()) {
            app(RiderNotificationService::class)->notifyAdmins('Flash Deals ไม่มีของใหม่มา '.(int) abs($since->diffInDays(now())).' วันแล้ว', $why,
                [], route('admin.lazada-hub.flash-deals.index'), 'sourcing_alert');
            LazadaDealSettings::recordRun(['alerted_at' => now()->toIso8601String()] + LazadaDealSettings::lastRun());
        }

        return self::SUCCESS;
    }

    /**
     * ฟีดบอกว่าชิ้นนี้ไม่ลดถึงเกณฑ์แล้วหรือหมด → ถือว่าดีลหมดอายุเดี๋ยวนี้ ไม่โชว์ราคาเก่าต่อจนครบชั่วโมง
     *
     * ย้อนเวลายืนยันไว้ แล้วให้ expireStaleDeals() ล้างป้ายที่เดียว (อายุความสดตั้งได้สูงสุด 7 วัน)
     *
     * @param  array<int,string>  $itemIds
     */
    private function endDeals(array $itemIds): void
    {
        Product::where('is_affiliate', true)->where('external_platform', 'lazada')->whereNotNull('deal_verified_at')
            ->whereIn('external_product_id', $itemIds)->toBase()->update(['deal_verified_at' => now()->subDays(8)]);
    }

    /**
     * ล้างป้ายลดราคาของดีลที่ "เลยอายุความสด" แล้ว
     *
     * 🚨 ทำไมต้องล้าง ไม่ใช่แค่ปล่อยให้ตกจากหน้าแรก
     *    ตัวคัดหน้าแรกกรองด้วย deal_verified_at อยู่แล้ว ของเก่าจึงไม่ขึ้นหน้าแรก
     *    แต่ `compare_at_price` ยังค้างอยู่บนสินค้า ⇒ **หน้ารายละเอียดสินค้า + การ์ดในหมวด**
     *    จะโชว์ราคาขีดฆ่าของโปรที่จบไปแล้วต่อไปเรื่อย ๆ = ปัญหาเดิมย้ายไปอีกหน้าหนึ่ง
     *
     * ขอบเขตการเขียนแคบมากโดยตั้งใจ: เฉพาะสินค้า affiliate ของ lazada
     * ที่ **เคยถูกตัวกวาดนี้ติดป้ายไว้เอง** (deal_verified_at ไม่ว่าง) เท่านั้น
     * ไม่แตะราคาขาย ไม่แตะสินค้าของผู้ขายรายอื่น ไม่ลบสินค้า
     *
     * @return int จำนวนแถวที่ถูกล้างป้าย
     */
    private function expireStaleDeals(bool $dry): int
    {
        $cutoff = now()->subHours(LazadaDealSettings::freshHours());

        $query = Product::where('is_affiliate', true)
            ->where('external_platform', 'lazada')
            ->whereNotNull('deal_verified_at')
            ->where('deal_verified_at', '<', $cutoff);

        if ($dry) {
            return $query->count();
        }

        $ids = $query->pluck('external_product_id')->filter();
        $expired = $query->update([
            'compare_at_price' => null,
            'deal_discount_percent' => null,
            'deal_verified_at' => null,
        ]);

        if ($expired > 0) {
            // ราคาที่ค้างอยู่คือราคาตอนลด → ให้รอบเช็กสต็อกถัดไปถามราคาปกติก่อนชิ้นอื่น
            app(\App\Services\Shop\OutsideStockWatch::class)->askSoon($ids);
            Cache::forget(StorefrontController::FLASH_DEALS_CACHE_KEY);
        }

        return $expired;
    }

    /**
     * รายการคำค้นที่จะกวาด — `--keyword` ทับ config ได้ (ใช้ตอนทดลอง)
     *
     * @return array<int,array{keyword:string,category:?string}>
     */
    private function resolveSeeds(): array
    {
        $single = trim((string) $this->option('keyword'));
        if ($single !== '') {
            return [['keyword' => $single, 'category' => null]];
        }

        // คำค้นที่แอดมินตั้งไว้ในหลังบ้าน (ยังไม่เคยตั้ง = ชุดปริยายใน config)
        return LazadaDealSettings::seeds();
    }

    /**
     * เขียนแถวใน marketplace_products (ตารางกลางของสินค้าแพลตฟอร์มนอก)
     *
     * ⚠️ ถ้าแถวมีอยู่แล้ว (เคยนำเข้าจากฟีด/สายมู) จะอัพเดตเฉพาะฟิลด์ราคา/ลิงก์/ดีล
     *    **ห้ามแตะ** `source`, `mu_group`, `approval_status` — ของพวกนั้นเป็นสถานะที่คนตั้งไว้
     *    (ทับแล้วการ์ดสายมูในแชทจะเปลี่ยนสถานะเงียบ ๆ)
     *
     * @param  array<string,mixed>  $row
     * @param  array<string,mixed>  $feedItem
     */
    private function upsertMarketplaceProduct(
        array $row,
        string $itemId,
        int $accountId,
        ?int $platformId,
        string $affiliateUrl,
        float $commissionPercent,
        float $commissionAmount,
        array $feedItem,
        \Illuminate\Support\Carbon $verifiedAt
    ): MarketplaceProduct {
        $existing = MarketplaceProduct::where('platform_id', $platformId)
            ->where('external_product_id', $itemId)
            ->first();

        $shared = [
            'name' => $row['name'],
            'brand' => $row['brand'] ?: null,
            'brand_id' => ($row['brand_id'] ?: ($feedItem['brand_id'] ?? '')) ?: null,
            'seller_id' => $row['seller_id'] ?: null,
            'seller_name' => $row['seller_name'] ?: null,
            'price' => $row['price'],
            'original_price' => $row['original_price'],
            'currency' => 'THB',
            'is_available' => true,
            'main_image_url' => $row['image'] ?: null,
            'affiliate_url' => $affiliateUrl,
            'affiliate_link_fetched_at' => $verifiedAt,
            'can_get_link' => true,
            'commission_rate' => $commissionPercent,
            'commission_amount' => $commissionAmount,
            'sales_count' => $row['sold_count'],
            'sales_7d' => (int) ($feedItem['sales7d'] ?? 0),
            'rating' => $row['rating'] ?: null,
            'review_count' => $row['review_count'],
            'deal_verified_at' => $verifiedAt,
            'deal_discount_percent' => $row['discount_percent'],
            'sync_status' => 'synced',
            'is_active' => true,
            'last_synced_at' => $verifiedAt,
        ];

        if ($existing) {
            $existing->update($shared);

            return $existing->refresh();
        }

        return MarketplaceProduct::create($shared + [
            'account_id' => $accountId,
            'platform_id' => $platformId,
            'fulfillment_mode' => 'affiliate',
            'external_product_id' => $itemId,
            'images' => $row['image'] ? [$row['image']] : [],
            'category_l1_id' => (string) ($feedItem['category_l1'] ?? '') ?: null,
            'source' => 'flash_deal',
            'source_url' => $row['url'],
            'offer_type' => 1,
        ]);
    }

    /**
     * เขียนสินค้าลงหน้าร้าน (ตาราง products) ให้ขึ้นแถบ Flash Deals
     *
     * @param  array<string,mixed>  $row
     */
    private function upsertStorefrontProduct(
        array $row,
        string $itemId,
        VendorStore $store,
        int $fallbackCategoryId,
        string $affiliateUrl,
        float $commissionPercent,
        float $pv,
        \Illuminate\Support\Carbon $verifiedAt,
        MarketplaceProduct $marketplaceProduct
    ): void {
        $categoryId = $this->resolveCategoryId($row['category_slug'] ?? null, $fallbackCategoryId);

        $payload = [
            'seller_id' => $store->user_id,
            'store_id' => $store->id,
            'category_id' => $categoryId,
            // ⚠️ products.name เป็น varchar(255) — ไม่ตัดแล้ว insert ไม่ผ่านและหายเงียบ
            'name' => mb_substr($row['name'], 0, 255),
            'brand' => $row['brand'] ?: null,
            'price' => $row['price'],
            'compare_at_price' => $row['original_price'],
            'deal_verified_at' => $verifiedAt,
            'deal_discount_percent' => $row['discount_percent'],
            'main_image_url' => $row['image'] ?: null,
            'image_urls' => $row['image'] ? [$row['image']] : [],
            'short_description' => $this->shortDescription($row),
            'sales_count' => $row['sold_count'],
            'rating_average' => $row['rating'] ?: 0,
            'rating_count' => $row['review_count'],
            'commission_rate' => $commissionPercent,
            'pv_value' => $pv,
            'stock_status' => 'in_stock',
            'track_inventory' => false,
            'stock_quantity' => 99,
            'is_affiliate' => true,
            'affiliate_url' => $affiliateUrl,
            'external_platform' => 'lazada',
            'external_product_id' => $itemId,
            'shipping_speed' => 'fast',
            'is_active' => true,
            'is_hidden' => false,
            'is_blocked' => false,
            'is_public_approved' => true,
            'public_approved_at' => now(),
            'published_at' => now(),
            'is_virtual' => false,
        ];

        // ⚠️ ต้องกรอง store_id ด้วย (เหมือน lazada:publish-storefront)
        //    ถ้าค้นด้วย external_product_id ลอย ๆ แล้ววันหนึ่งมีผู้ขายรายอื่นขายของ Lazada ชิ้นเดียวกัน
        //    การ update จะ "ย้ายร้าน" สินค้าของเขามาเป็นของร้าน Lazada Affiliate เงียบ ๆ
        $existing = Product::withTrashed()
            ->where('store_id', $store->id)
            ->where('external_platform', 'lazada')
            ->where('external_product_id', $itemId)
            ->first();

        if ($existing) {
            // เว้น slug/sku เดิมไว้ (ลิงก์ที่ลูกค้าเคยเปิดต้องไม่ตาย)
            if ($existing->trashed()) {
                $existing->restore();
            }
            $existing->update($payload);
            // เป็นขนาด/สีหนึ่งของสินค้าที่รวมไว้ → ราคาบนการ์ดของสินค้าหลักต้องตามราคาที่เพิ่งยืนยัน
            app(ProductVariantService::class)->afterImport($existing);
            $product = $existing;
        } else {
            $payload['sku'] = 'LZDAFF-'.$itemId;
            $payload['slug'] = mb_substr(Str::slug($row['name']) ?: 'lazada', 0, 180).'-lzd-'.$itemId;
            $product = Product::create($payload);
        }

        // ผูกกลับให้ marketplace_products รู้ว่าไปโผล่เป็นสินค้าไหนบนหน้าร้าน
        if ((int) $marketplaceProduct->internal_product_id !== (int) $product->id) {
            $marketplaceProduct->update([
                'internal_product_id' => $product->id,
                'published_at' => now(),
            ]);
        }
    }

    /**
     * แปลง slug หมวดของเรา → id (ไม่พบ = ตกไปหมวด "สินค้า Lazada")
     */
    private function resolveCategoryId(?string $slug, int $fallbackId): int
    {
        if (! $slug) {
            return $fallbackId;
        }

        static $cache = [];
        if (! array_key_exists($slug, $cache)) {
            $cache[$slug] = ProductCategory::where('slug', $slug)->where('is_active', true)->value('id');
        }

        return (int) ($cache[$slug] ?: $fallbackId);
    }

    /**
     * คำโปรยสั้น — ประกอบจากข้อมูลที่ดึงมาจริงเท่านั้น ห้ามแต่งเพิ่ม
     * ไม่ใส่ว่าลดกี่เปอร์เซ็นต์ เพราะข้อความนี้อยู่ต่อหลังดีลหมด (ป้ายส่วนลดบนการ์ดบอกอยู่แล้ว)
     *
     * @param  array<string,mixed>  $row
     */
    private function shortDescription(array $row): string
    {
        $parts = array_filter([
            $row['brand'] ? 'แบรนด์ '.$row['brand'] : null,
            $row['seller_name'] ? 'ร้าน '.$row['seller_name'] : null,
            $row['sold_count'] > 0 ? 'ขายแล้ว '.number_format($row['sold_count']).' ชิ้น' : null,
        ]);

        return mb_substr(implode(' — ', array_filter([$row['name'], implode(' · ', $parts)])), 0, 480);
    }

    /**
     * หา/สร้างร้าน "Lazada Affiliate" (ร้านเดียวกับที่ lazada:publish-storefront ใช้)
     */
    private function ensureLazadaStore(MarketplaceAccount $account): VendorStore
    {
        $store = VendorStore::where('store_slug', VendorStore::LAZADA_STORE_SLUG)->first();
        if ($store) {
            return $store;
        }

        return VendorStore::create([
            'user_id' => $account->user_id ?? User::query()->min('id'),
            'store_name' => 'Lazada Affiliate',
            'store_slug' => VendorStore::LAZADA_STORE_SLUG,
            'store_description' => 'สินค้าคัดสรรจาก Lazada — กดซื้อผ่านเรารับ PV/ปันผล ส่งไวในไทย 🟢',
            'store_type' => VendorStore::STORE_TYPE_LAZADA,
            'platform_slug' => 'lazada',
            'primary_color' => '#0f156d',
            'secondary_color' => '#f57224',
            'is_active' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'status' => 'active',
        ]);
    }

    /**
     * หา/สร้างหมวดสำรอง "สินค้าจาก Lazada"
     */
    private function ensureLazadaCategory(): ProductCategory
    {
        return ProductCategory::firstOrCreate(
            ['slug' => SourcingCategories::MAIN_SLUG],
            SourcingCategories::MAIN_FIELDS
        );
    }
}
