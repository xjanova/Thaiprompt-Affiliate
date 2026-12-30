<?php

namespace App\Console\Commands;

use App\Models\MarketplaceProduct;
use App\Models\MarketplaceSetting;
use App\Models\Product;
use App\Support\LazadaGiveaway;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * พักหน้าของแถม Lazada ที่เข้ามาก่อนมีตัวกรอง: ซ่อนจากหน้าร้าน และปิดในแคตตาล็อก ไม่ลบอะไร
 *
 * จดเลขที่พักไว้ใน marketplace_settings เพื่อให้ --undo คืนเฉพาะชิ้นที่คำสั่งนี้พัก ไม่ไปเปิดชิ้นที่แอดมินซ่อนเอง
 * ไม่ใช้ source_hidden_at / stock_hidden_at เพราะตัวตรวจสต็อกล้างสองช่องนั้นเองทุกรอบ
 *
 * ไม่ใส่ --apply = แสดงรายการอย่างเดียว ไม่แก้ข้อมูล
 */
class LazadaPauseGiveaways extends Command
{
    public const RECORD_KEY = 'lazada_paused_giveaways';

    protected $signature = 'lazada:pause-giveaways
        {--apply : ทำจริง (ไม่ใส่ = ดูรายการอย่างเดียว)}
        {--undo : คืนชิ้นที่คำสั่งนี้เคยพักไว้}';

    protected $description = 'พักหน้าของแถม Lazada ที่ไม่มีใครซื้อได้ ทั้งในร้านและในแคตตาล็อก (ย้อนกลับได้)';

    public function handle(): int
    {
        $record = MarketplaceSetting::get(self::RECORD_KEY) ?: ['shop' => [], 'catalogue' => []];

        return $this->option('undo') ? $this->undo($record) : $this->pause($record);
    }

    /** @param  array{shop: array<int, int>, catalogue: array<int, int>}  $record */
    private function pause(array $record): int
    {
        $shop = $this->giveaways(Product::where('is_affiliate', true)->where('external_platform', 'lazada')->where('is_hidden', false)->pluck('name', 'id'));
        $catalogue = $this->giveaways(MarketplaceProduct::where('fulfillment_mode', 'affiliate')->where('is_active', true)->pluck('name', 'id'));

        $this->list('ในร้าน', $shop);
        $this->list('ในแคตตาล็อก', $catalogue);

        if ($this->option('apply')) {
            DB::transaction(function () use ($record, $shop, $catalogue) {
                $this->remember([
                    'shop' => $shop->keys()->merge($record['shop'])->unique()->values()->all(),
                    'catalogue' => $catalogue->keys()->merge($record['catalogue'])->unique()->values()->all(),
                ]);
                Product::whereIn('id', $shop->keys())->update(['is_hidden' => true]);
                MarketplaceProduct::whereIn('id', $catalogue->keys())->update(['is_active' => false]);
            });
        }

        $this->info(sprintf($this->option('apply')
            ? '✅ พักแล้ว ในร้าน %d ชิ้น · ในแคตตาล็อก %d ชิ้น (คืนได้ด้วย --undo --apply)'
            : 'จะพัก ในร้าน %d ชิ้น · ในแคตตาล็อก %d ชิ้น (ยังไม่แก้ข้อมูล ใส่ --apply เพื่อทำจริง)', $shop->count(), $catalogue->count()));

        return self::SUCCESS;
    }

    /** @param  array{shop: array<int, int>, catalogue: array<int, int>}  $record */
    private function undo(array $record): int
    {
        $shop = Product::whereIn('id', $record['shop'])->where('is_hidden', true)->pluck('name', 'id');
        $catalogue = MarketplaceProduct::whereIn('id', $record['catalogue'])->where('is_active', false)->pluck('name', 'id');

        $this->list('ในร้าน', $shop);
        $this->list('ในแคตตาล็อก', $catalogue);

        if ($this->option('apply')) {
            DB::transaction(function () use ($shop, $catalogue) {
                Product::whereIn('id', $shop->keys())->update(['is_hidden' => false]);
                MarketplaceProduct::whereIn('id', $catalogue->keys())->update(['is_active' => true]);
                $this->remember(['shop' => [], 'catalogue' => []]);
            });
        }

        $this->info(sprintf($this->option('apply')
            ? '✅ คืนแล้ว ในร้าน %d ชิ้น · ในแคตตาล็อก %d ชิ้น (บอทยังไม่ส่งในแชท เพราะตัวกรองชื่อยังทำงานอยู่)'
            : 'จะคืน ในร้าน %d ชิ้น · ในแคตตาล็อก %d ชิ้น (ยังไม่แก้ข้อมูล ใส่ --apply เพื่อทำจริง)', $shop->count(), $catalogue->count()));

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, string>  $names  เลขแถว => ชื่อ
     * @return Collection<int, string>
     */
    private function giveaways(Collection $names): Collection
    {
        return $names->filter(fn (?string $name) => LazadaGiveaway::matches($name));
    }

    /** @param  array{shop: array<int, int>, catalogue: array<int, int>}  $record */
    private function remember(array $record): void
    {
        MarketplaceSetting::set(self::RECORD_KEY, json_encode($record), 'json', 'หน้าของแถม Lazada ที่คำสั่ง lazada:pause-giveaways พักไว้');
    }

    /** @param  Collection<int, string>  $rows */
    private function list(string $where, Collection $rows): void
    {
        $this->line($where.' '.$rows->count().' ชิ้น');
        foreach ($rows as $id => $name) {
            $this->line("  #{$id} ".mb_substr($name, 0, 90));
        }
    }
}
