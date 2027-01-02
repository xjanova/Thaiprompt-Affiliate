<?php

namespace App\Http\Controllers\Admin\LazadaHub;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ShippingProvider;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingKeyword;
use App\Models\Sourcing\SourcingPurchase;
use App\Models\Sourcing\SourcingWorker;
use App\Services\Sourcing\SourcingBuyer;
use App\Services\Sourcing\SourcingPicker;
use App\Services\Sourcing\SourcingPlanner;
use App\Services\Sourcing\SourcingPricing;
use App\Services\Sourcing\SourcingPurchases;
use App\Services\Sourcing\SourcingTracking;
use App\Support\SourcingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * หาสินค้าเข้าร้านทางการผ่าน Chrome: สถานะเครื่อง ตั้งค่า คำค้น/แคมเปญ และคิวสั่งซื้อที่ต้นทาง
 */
class SourcingController extends Controller
{
    public function index(SourcingPlanner $planner, SourcingPricing $pricing): View
    {
        $settings = SourcingSettings::all();
        $latest = SourcedProduct::with('product')->whereHas('product')->latest('id')->limit(12)->get();
        $today = $planner->importedToday();
        $categoryIds = SourcingKeyword::runnable()->where('is_campaign', false)->distinct()->pluck('category_id');

        return view('admin.lazada-hub.sourcing.index', [
            'pageTitle' => 'หาสินค้าเข้าร้านทางการ',
            'settings' => $settings,
            'workers' => SourcingWorker::latest('id')->get(),
            'categories' => ProductCategory::whereIn('id', $categoryIds)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['name' => $c->name, 'done' => $today[$c->id] ?? 0]),
            'allCategories' => ProductCategory::orderBy('name')->get(['id', 'name']),
            'campaigns' => SourcingKeyword::runnable()->where('is_campaign', true)->get()
                ->map(fn ($k) => ['name' => $k->campaign_name ?: $k->keyword, 'quota' => (int) $k->daily_quota, 'done' => (int) $k->daily_quota - $planner->remaining($k, false)]),
            'counts' => [
                'today' => SourcedProduct::where('created_at', '>=', SourcingPlanner::today())->count(),
                'selling' => SourcedProduct::where('status', SourcedProduct::ACTIVE)->whereHas('product')->count(),
                'stopped' => SourcedProduct::where('status', '!=', SourcedProduct::ACTIVE)->whereHas('product')->count(),
                'queue' => SourcingJob::whereIn('status', SourcingJob::OPEN)->count(),
                'buy' => SourcingPurchase::whereIn('status', [SourcingPurchase::WAITING, SourcingPurchase::ATTENTION])->count(),
            ],
            'examples' => collect([[100, 0], [265, 38], [1000, 50]])
                ->map(fn ($e) => ['cost' => $e[0], 'ship' => $e[1]] + $pricing->quote($e[0], $e[1])),
            'latest' => $latest,
            'latestPrices' => Product::optionPriceRanges($latest->pluck('product_id')->all()),
            'failures' => SourcingJob::where('status', 'failed')->latest('finished_at')->limit(8)->get(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'eve_search' => 'required|boolean',
            'vat_add' => 'required|boolean',
            'vat_claimable' => 'required|boolean',
            'markup_percent' => 'required|numeric|min:0|max:500',
            'rounding' => ['required', Rule::in(['none', 'baht', 'ten', 'nine'])],
            'min_profit' => 'required|numeric|min:0|max:100000',
            'shipping_mode' => ['required', Rule::in(['included', 'separate'])],
            'image_mode' => ['required', Rule::in(['link', 'main', 'all'])],
            'daily_per_category' => 'required|integer|min:0|max:200',
            'min_sold' => 'required|integer|min:0|max:1000000',
            'min_rating' => 'required|numeric|min:0|max:5',
            'min_price' => 'required|numeric|min:0|max:1000000',
            'max_price' => 'required|numeric|gt:min_price|max:1000000',
            'page_gap_seconds' => 'required|integer|min:0|max:3600',
            'recheck_hours' => 'required|integer|min:6|max:168',
            'stale_hours' => 'required|integer|gt:recheck_hours|max:720',
            'order_check_minutes' => 'required|integer|min:0|max:1440',
            'max_products' => 'required|integer|min:0|max:100000',
            'cost_tolerance_percent' => 'required|numeric|min:0|max:50',
            'blocked_words' => 'nullable|string|max:5000',
        ], [
            'max_price.gt' => 'ราคาสูงสุดต้องมากกว่าราคาต่ำสุด',
            'stale_hours.gt' => 'เวลาหยุดขายต้องนานกว่ารอบตรวจราคา',
        ]);
        $data['blocked_words'] ??= '';
        SourcingSettings::save($data);

        return back()->with('success', 'บันทึกการตั้งค่าแล้ว สินค้าที่ขายอยู่จะปรับราคาตอนตรวจราคารอบถัดไป');
    }

    /** นำเข้าจากลิงก์ที่แอดมินเลือกเอง */
    public function import(Request $request, SourcingPicker $picker): RedirectResponse
    {
        $data = $request->validate([
            'urls' => 'required|string|max:20000',
            'category_id' => 'nullable|integer|exists:product_categories,id',
        ], ['urls.required' => 'กรุณาวางลิงก์สินค้า']);

        ['added' => $added, 'skipped' => $skipped] = $picker->queue(preg_split('/\s+/', $data['urls']) ?: [], $data['category_id'] ?? null);
        $note = $skipped > 0 ? " ข้าม {$skipped} ลิงก์ (ไม่ใช่ลิงก์สินค้า Lazada หรือมีในร้านแล้ว)" : '';

        return back()->with($added > 0 ? 'success' : 'error', $added > 0 ? "เข้าคิวแล้ว {$added} รายการ".$note : 'ไม่มีลิงก์ที่นำเข้าได้'.$note);
    }

    public function run(SourcingPlanner $planner): RedirectResponse
    {
        $done = $planner->run();

        return back()->with('success', $done['searches'] + $done['refreshes'] > 0
            ? "เริ่มแล้ว: ค้นหา {$done['searches']} หมวด · ตรวจราคา {$done['refreshes']} ชิ้น"
            : 'ไม่มีงานใหม่ (วันนี้ครบแล้ว กำลังทำอยู่ หรือปิดการนำเข้าอัตโนมัติไว้)');
    }

    /** ดาวน์โหลดส่วนขยายเป็น zip ตรงรุ่นกับเว็บเสมอ */
    public function extension(): BinaryFileResponse
    {
        $root = base_path('extensions/thaiprompt-sourcing');
        $path = tempnam(sys_get_temp_dir(), 'tps');
        $zip = new \ZipArchive;
        abort_unless(is_dir($root) && $zip->open($path, \ZipArchive::OVERWRITE) === true, 500, 'สร้างไฟล์ส่วนขยายไม่สำเร็จ');
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $zip->addFile($file->getPathname(), 'thaiprompt-sourcing/'.str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)));
        }
        $zip->close();

        return response()->download($path, 'thaiprompt-sourcing.zip')->deleteFileAfterSend();
    }

    public function storeWorker(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:100'], ['name.required' => 'กรุณาตั้งชื่อเครื่อง']);
        [, $token] = SourcingWorker::issue($data['name']);

        return back()->with('sourcing_token', $token);
    }

    public function destroyWorker(SourcingWorker $worker): RedirectResponse
    {
        $worker->delete();

        return back()->with('success', 'ยกเลิกโทเคนของเครื่องนี้แล้ว');
    }

    public function keywords(): View
    {
        return view('admin.lazada-hub.sourcing.keywords', [
            'pageTitle' => 'คำค้นและแคมเปญ',
            'campaigns' => SourcingKeyword::with('category')->where('is_campaign', true)->latest('id')->get(),
            'groups' => SourcingKeyword::with('category')->where('is_campaign', false)->orderBy('id')->get()
                ->groupBy(fn ($k) => $k->category?->name ?? 'หมวดที่ถูกลบ')->sortKeys(),
            'categories' => ProductCategory::orderBy('name')->get(['id', 'name']),
            'settings' => SourcingSettings::all(),
        ]);
    }

    public function storeKeyword(Request $request): RedirectResponse
    {
        $campaign = $request->boolean('is_campaign');
        $data = $request->validate([
            'keyword' => 'required|string|min:2|max:150',
            'category_id' => 'required|integer|exists:product_categories,id',
            'campaign_name' => 'nullable|string|max:150',
            'daily_quota' => [$campaign ? 'required' : 'nullable', 'integer', 'min:1', 'max:200'],
            'markup_percent' => 'nullable|numeric|min:0|max:500',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
        ], [
            'keyword.required' => 'กรุณากรอกคำค้น',
            'category_id.required' => 'กรุณาเลือกหมวด',
            'daily_quota.required' => 'กรุณากรอกจำนวนต่อวัน',
            'ends_on.after_or_equal' => 'วันจบต้องไม่ก่อนวันเริ่ม',
        ]);
        if (! $campaign) {
            $data = array_intersect_key($data, array_flip(['keyword', 'category_id']));
            if (SourcingKeyword::where('is_campaign', false)->where($data)->exists()) {
                throw ValidationException::withMessages(['keyword' => 'มีคำค้นนี้ในหมวดนี้แล้ว']);
            }
        }
        SourcingKeyword::create($data + ['is_campaign' => $campaign]);

        return back()->with('success', $campaign ? 'สร้างแคมเปญแล้ว' : 'เพิ่มคำค้นแล้ว');
    }

    public function toggleKeyword(SourcingKeyword $keyword): RedirectResponse
    {
        $keyword->update(['is_active' => ! $keyword->is_active]);

        return back()->with('success', $keyword->is_active ? 'เปิดใช้แล้ว' : 'ปิดแล้ว');
    }

    public function destroyKeyword(SourcingKeyword $keyword): RedirectResponse
    {
        $keyword->delete();

        return back()->with('success', 'ลบแล้ว สินค้าที่นำเข้ามายังขายต่อตามปกติ');
    }

    public function purchases(Request $request, SourcingPricing $pricing, SourcingBuyer $buyer): View
    {
        $tab = array_key_exists((string) $request->query('status'), SourcingPurchase::LABELS) ? (string) $request->query('status') : 'todo';
        $counts = SourcingPurchase::groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status');

        return view('admin.lazada-hub.sourcing.purchases', [
            'pageTitle' => 'รอสั่งซื้อที่ Lazada',
            'tab' => $tab,
            'pricing' => $pricing,
            'buyer' => $buyer,
            'buying' => SourcingSettings::all(),
            'spent' => SourcingBuyer::spentToday(),
            'proven' => SourcingBuyer::proven(),
            'machines' => SourcingBuyer::readyMachines(),
            'carriers' => ShippingProvider::active()->ordered()->where('code', '!=', 'OTHER')->pluck('name'),
            'counts' => $counts,
            'purchases' => SourcingPurchase::with(['order.items', 'item', 'worker'])
                ->when($tab === 'todo', fn ($q) => $q->whereIn('status', [SourcingPurchase::WAITING, SourcingPurchase::ATTENTION]), fn ($q) => $q->where('status', $tab))
                ->orderBy('id', in_array($tab, ['todo', SourcingPurchase::ORDERED], true) ? 'asc' : 'desc')->paginate(20)->withQueryString(),
        ]);
    }

    /** โหมดและเพดานเงินของการสั่งซื้อโดยเครื่อง · ส่งแค่ buy_mode=off = หยุดฉุกเฉิน */
    public function updateBuying(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'buy_mode' => ['required', Rule::in([SourcingBuyer::OFF, SourcingBuyer::CONFIRM, SourcingBuyer::AUTO])],
            'buy_max_order' => 'sometimes|required|numeric|min:0|max:50000',
            'buy_max_day' => 'sometimes|required|numeric|min:0|max:500000',
        ]);
        if ($data['buy_mode'] === SourcingBuyer::AUTO && ! SourcingBuyer::proven()) {
            throw ValidationException::withMessages(['buy_mode' => 'ต้องมีรายการที่อนุมัติแล้วเครื่องสั่งสำเร็จอย่างน้อย 1 รายการก่อน จึงเปิดโหมดจ่ายเองได้']);
        }
        SourcingSettings::save($data);

        return back()->with('success', $data['buy_mode'] === SourcingBuyer::OFF
            ? 'หยุดแล้ว เครื่องจะไม่กดสั่งซื้ออีกจนกว่าจะเปิดใหม่' : 'บันทึกการสั่งซื้อโดยเครื่องแล้ว');
    }

    public function updatePurchase(Request $request, SourcingPurchase $purchase, SourcingPurchases $purchases, SourcingBuyer $buyer, SourcingTracking $tracking): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['ordered', 'shipped', 'closed', 'recheck', 'approve', 'retry', 'track'])]])['action'];
        $adminId = (int) $request->user()->id;

        if ($action === 'ordered') {
            $data = $request->validate([
                'external_order_no' => 'required|string|max:100',
                'actual_cost' => 'nullable|numeric|min:0|max:10000000',
            ], ['external_order_no.required' => 'กรุณากรอกเลขคำสั่งซื้อของ Lazada']);
            $purchases->markOrdered($purchase, $data['external_order_no'], isset($data['actual_cost']) ? (float) $data['actual_cost'] : null, $adminId);

            return back()->with('success', 'บันทึกเลขคำสั่งซื้อแล้ว');
        }
        if ($action === 'approve') {
            $buyer->approve($purchase, $adminId);

            return back()->with('success', $buyer->waitsForMachine($purchase->refresh())
                ? "อนุมัติแล้ว เครื่อง {$purchase->worker?->name} ยังไม่พร้อม จะสั่งซื้อและจ่ายเมื่อเครื่องนี้กลับมา"
                : 'อนุมัติแล้ว เครื่องจะสั่งซื้อและจ่ายภายใน 15 นาที ผลจะขึ้นที่หน้านี้และแจ้งเตือน');
        }
        if ($action === 'retry') {
            $buyer->retry($purchase);

            return back()->with('success', 'ให้เครื่องเตรียมคำสั่งซื้อใหม่แล้ว');
        }
        if ($action === 'recheck') {
            $queued = $purchases->recheck($purchase);

            return back()->with($queued ? 'success' : 'error', $queued ? 'ส่งตรวจราคาแล้ว ปกติรู้ผลใน 1 นาที กรุณารีเฟรชหน้า' : 'สินค้านี้ไม่อยู่ในระบบแล้ว กรุณาเปิดดูที่ Lazada');
        }
        if ($action === 'track') {
            $tracking->check($purchase);
            $machine = SourcingWorker::serving()->find($purchase->worker_id);
            $machines = SourcingBuyer::readyMachines();
            $ready = $machine ? $machines->contains('id', $machine->id) : $machines->isNotEmpty();

            return back()->with($ready ? 'success' : 'error', $ready ? 'ส่งเครื่องไปเช็กที่ Lazada แล้ว ปกติรู้ผลใน 1 นาที กรุณารีเฟรชหน้า'
                : 'รับคำสั่งแล้ว แต่'.($machine ? "เครื่อง {$machine->name} ที่สั่งซื้อรายการนี้ยังไม่พร้อม" : 'ยังไม่มีเครื่องพร้อมเช็ก').' จะเช็กให้เมื่อเครื่อง Chrome ออนไลน์และใช้ส่วนขยายรุ่น '.SourcingBuyer::MIN_VERSION.' ขึ้นไป');
        }
        if ($action === 'closed') {
            $purchases->close($purchase, $adminId);

            return back()->with('success', 'ปิดรายการแล้ว');
        }

        $data = $request->validate([
            'tracking_number' => 'required|string|max:100',
            'carrier' => 'required|string|max:100',
        ], ['tracking_number.required' => 'กรุณากรอกเลขพัสดุ', 'carrier.required' => 'กรุณากรอกบริษัทขนส่ง']);
        $sent = $purchases->markShipped($purchase, $data['tracking_number'], $data['carrier'], $adminId);

        return back()->with('success', $sent ? 'บันทึกเลขพัสดุและแจ้งส่งให้ลูกค้าแล้ว'
            : 'บันทึกเลขพัสดุแล้ว ออเดอร์นี้ยังไม่ได้แจ้งส่งให้ลูกค้า (มีของชิ้นอื่นค้าง หรือสถานะออเดอร์ยังส่งไม่ได้) กรุณาตรวจที่หน้าออเดอร์');
    }
}
