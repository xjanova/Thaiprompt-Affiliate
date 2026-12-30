<?php

namespace App\Http\Controllers\Admin\LazadaHub;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceProduct;
use App\Models\Product;
use App\Services\Shop\OutsideStockWatch;
use App\Support\OutsideStockSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * สินค้าลิงก์ Lazada ชิ้นไหนยังซื้อได้ ชิ้นไหนถูกซ่อน — เปิด/ปิดการซ่อนและการปรับราคา และสั่งให้แสดงต่อรายชิ้น
 */
class LinkStockController extends Controller
{
    /** สั่งให้แสดงต่อแล้วมีผลกี่วัน (คนเปิดดูที่ Lazada แล้วว่ายังขาย) */
    private const KEEP_DAYS = 30;

    public function index(Request $request, OutsideStockWatch $watch): View
    {
        $shopOnly = $request->query('where') !== 'all';
        $hiding = OutsideStockSettings::hiding();
        $days = OutsideStockSettings::days();
        $summary = $watch->summary($shopOnly);
        $tabs = array_filter([
            'hidden' => ['ซ่อนอยู่', $summary['hidden']],
            'due' => $hiding ? null : ['ครบกำหนดซ่อน', $summary['due']],
            'unknown' => ['ไม่ทราบ', $summary['unknown']],
            'sold_out' => ['หมด', $summary['sold_out']],
            'in_stock' => ['มีของ', $summary['in_stock']],
            'kept' => ['สั่งให้แสดงต่อ', $summary['kept']],
        ]);
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : ($hiding ? 'hidden' : 'due');
        $search = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 100)) : '';

        $rows = MarketplaceProduct::query()->stockWatched()
            ->when($shopOnly, fn ($q) => $q->onStorefront())
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('external_product_id', $search)))
            ->tap(fn ($q) => match ($tab) {
                'hidden' => $q->whereNotNull('stock_hidden_at'),
                'due' => $q->stockGone($days),
                'kept' => $q->where('stock_keep_until', '>', now()),
                default => $q->where('stock_state', $tab),
            })
            ->orderByDesc('stock_missed_days')->orderByDesc('id')
            ->paginate(30, ['id', 'external_product_id', 'name', 'main_image_url', 'price', 'stock_quantity', 'stock_state', 'stock_checked_at',
                'stock_asked_at', 'stock_missing_since', 'stock_missed_days', 'stock_hidden_at', 'stock_keep_until'])
            ->withQueryString();

        return view('admin.lazada-hub.link-stock.index', [
            'pageTitle' => 'เช็กสต็อกสินค้าลิงก์',
            'rows' => $rows,
            'shopRows' => Product::where('is_affiliate', true)->where('external_platform', 'lazada')
                ->whereIn('external_product_id', $rows->pluck('external_product_id'))->get(['id', 'slug', 'external_product_id'])->keyBy('external_product_id'),
            'summary' => $summary,
            'tabs' => $tabs,
            'tab' => $tab,
            'shopOnly' => $shopOnly,
            'hiding' => $hiding,
            'days' => $days,
            'followPrices' => OutsideStockSettings::followPrices(),
            'lastRun' => OutsideStockSettings::lastRun(),
            'keepDays' => self::KEEP_DAYS,
        ]);
    }

    /**
     * เปิด/ปิดการซ่อน — มีผลทันที ปิดแล้วสินค้าที่ระบบซ่อนไว้กลับมาทุกชิ้น
     * เปิดปรับราคา — ราคาเปลี่ยนเมื่อชิ้นนั้นถูกถามรอบถัดไป ครบทุกชิ้นในหนึ่งวัน
     */
    public function update(Request $request, OutsideStockWatch $watch): RedirectResponse
    {
        $data = $request->validate([
            'hiding' => ['required', 'boolean'],
            'days' => ['required', 'integer', 'min:'.OutsideStockSettings::MIN_DAYS, 'max:'.OutsideStockSettings::MAX_DAYS],
            'prices' => ['sometimes', 'boolean'],
        ], [], ['hiding' => 'การซ่อน', 'days' => 'จำนวนวัน', 'prices' => 'การปรับราคา']);

        OutsideStockSettings::save((bool) $data['hiding'], (int) $data['days']);
        if (isset($data['prices'])) {
            OutsideStockSettings::saveFollowPrices((bool) $data['prices']);
        }
        $watch->settle();

        return back()->with('success', sprintf('บันทึกแล้ว ตอนนี้ซ่อนจากหน้าร้าน %s ชิ้น (รวมที่ใช้ส่งในแชท %s ชิ้น)',
            number_format($watch->summary()['hidden']), number_format($watch->summary(false)['hidden'])));
    }

    /**
     * คนเปิดดูที่ Lazada แล้วว่ายังขายอยู่ → แสดงต่อแม้ Lazada ไม่ตอบ (หรือยกเลิกคำสั่งนี้)
     */
    public function keep(Request $request, MarketplaceProduct $product, OutsideStockWatch $watch): RedirectResponse
    {
        $keep = $request->validate(['keep' => ['required', 'boolean']])['keep'];
        $product->forceFill(['stock_keep_until' => $keep ? now()->addDays(self::KEEP_DAYS) : null])->save();
        $watch->settle();

        return back()->with('success', $keep ? 'จะแสดงสินค้านี้ต่ออีก '.self::KEEP_DAYS.' วัน' : 'ให้ระบบตัดสินสินค้านี้เองแล้ว');
    }
}
