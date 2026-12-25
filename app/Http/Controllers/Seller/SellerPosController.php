<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\PosException;
use App\Http\Controllers\Controller;
use App\Models\PosAdvertisement;
use App\Models\PosApiKey;
use App\Models\PosCategory;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\PosTerminal;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\VendorStore;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\Pos\PosPlatformVatService;
use App\Services\Pos\PosRefundService;
use App\Services\Pos\PosSaleService;
use App\Services\Pos\PosShiftService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SellerPosController extends Controller
{
    public function __construct(private readonly PosCurrentStaffService $currentStaff) {}

    protected function getStore()
    {
        return VendorStore::currentQuery((int) auth()->id())->firstOrFail();
    }

    /**
     * บิลขายหน้าร้านที่นับเป็นยอดขาย — ไม่นับบิลที่ยกเลิกหรือคืนเงินแล้ว
     */
    protected function completedSales(VendorStore|int $store): Builder
    {
        return PosTransaction::query()
            ->where('store_id', $store instanceof VendorStore ? $store->id : $store)
            ->completed();
    }

    /**
     * ตรวจว่าข้อมูล POS เป็นของร้านผู้ใช้ปัจจุบัน
     *
     * (2026-09-25) เดิมใช้ $this->authorize() แต่ไม่มี Policy ของโมเดล POS เลย
     * → Gate ปฏิเสธทุกครั้ง หน้าอุปกรณ์/รายการขาย/เซสชัน/ใบเสร็จ/แก้หมวดหมู่ ของผู้ขายเจอ 403 หมด
     * จึงเปลี่ยนมาเทียบ store_id ตรง ๆ (ซูเปอร์แอดมินยังผ่านได้เหมือนเดิมผ่าน Gate::before)
     */
    protected function ensureStoreOwns($storeId): void
    {
        if (auth()->user()?->is_super_admin) {
            return;
        }

        abort_if((int) $storeId !== (int) $this->getStore()->id, 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');
    }

    public function index()
    {
        $store = $this->getStore();

        $stats = [
            'total_devices' => PosDevice::where('store_id', $store->id)->count(),
            'active_devices' => PosDevice::where('store_id', $store->id)->active()->count(),
            'online_devices' => PosDevice::where('store_id', $store->id)->online()->count(),
            'active_sessions' => PosSession::whereHas('posDevice', fn ($q) => $q->where('store_id', $store->id))->open()->count(),
            'today_transactions' => $this->completedSales($store)->whereDate('transaction_date', today())->count(),
            'today_sales' => $this->completedSales($store)->whereDate('transaction_date', today())->sum('total_amount'),
            // 🐛 แก้ 2026-12-18: เดิมกรองแค่เดือน (whereMonth) → ยอด "เดือนนี้" รวมเดือนเดียวกันของปีก่อน ๆ ด้วย
            'month_transactions' => $this->completedSales($store)->whereYear('transaction_date', now()->year)->whereMonth('transaction_date', now()->month)->count(),
            'month_sales' => $this->completedSales($store)->whereYear('transaction_date', now()->year)->whereMonth('transaction_date', now()->month)->sum('total_amount'),
        ];

        // 🧾 VAT ที่แพลตฟอร์มหักจากยอดขายหน้าร้าน และเงินที่ร้านได้จริง (เฉพาะบิลที่สำเร็จ)
        $vatToday = PosPlatformVatService::summarize(PosTransaction::where('store_id', $store->id)->whereDate('transaction_date', today()));
        $vatMonth = PosPlatformVatService::summarize(PosTransaction::where('store_id', $store->id)->whereYear('transaction_date', now()->year)->whereMonth('transaction_date', now()->month));
        $stats['today_vat'] = $vatToday['vat'];
        $stats['today_net'] = $vatToday['net'];
        $stats['month_vat'] = $vatMonth['vat'];
        $stats['month_net'] = $vatMonth['net'];
        $stats['vat_config'] = app(PosPlatformVatService::class)->displayConfig($store);

        $recentTransactions = PosTransaction::where('store_id', $store->id)
            ->with(['posDevice', 'user'])
            ->latest('transaction_date')
            ->limit(10)
            ->get();

        $activeSessions = PosSession::whereHas('posDevice', fn ($q) => $q->where('store_id', $store->id))
            ->with(['posDevice', 'user'])
            ->open()
            ->get();

        return view('seller.pos.index', compact('stats', 'recentTransactions', 'activeSessions'));
    }

    // Devices Management
    public function devices()
    {
        $store = $this->getStore();
        $devices = PosDevice::where('store_id', $store->id)
            ->with('sessions')
            ->latest()
            ->paginate(20);

        return view('seller.pos.devices.index', compact('devices'));
    }

    public function deviceShow(PosDevice $device)
    {
        $this->ensureStoreOwns($device->store_id);

        $device->load(['sessions.user', 'transactions']);

        $stats = [
            'total_transactions' => $device->transactions()->completed()->count(),
            'today_transactions' => $device->transactions()->completed()->whereDate('transaction_date', today())->count(),
            'total_sales' => $device->transactions()->completed()->sum('total_amount'),
            'today_sales' => $device->transactions()->completed()->whereDate('transaction_date', today())->sum('total_amount'),
            'active_session' => $device->sessions()->open()->first(),
        ];

        return view('seller.pos.devices.show', compact('device', 'stats'));
    }

    // Transactions
    public function transactions(Request $request)
    {
        $store = $this->getStore();

        $query = PosTransaction::where('store_id', $store->id)
            ->with(['posDevice', 'user', 'staff.employee', 'items'])
            ->latest('transaction_date');

        // ใช้ filled() — ตัวเลือก "ทั้งหมด" ส่งค่าว่างมา (has() จะกรองเป็น IS NULL จนไม่เจออะไรเลย)
        if ($request->filled('device_id')) {
            $query->where('pos_device_id', $request->device_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('transaction_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('transaction_date', '<=', $request->date_to);
        }

        // สรุปยอดตามตัวกรองปัจจุบัน (ทุกหน้า ไม่ใช่เฉพาะหน้าที่แสดง) — ไม่นับบิลที่คืนเงิน/ยกเลิก
        $refunded = (clone $query)->setEagerLoads([])->reorder()->whereIn('status', ['refunded', 'void']);
        $summaryRows = (clone $query)->setEagerLoads([])->reorder()->completed()
            ->select('payment_method')
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total_amount),0) as total')
            ->groupBy('payment_method')
            ->get();
        $summary = [
            'count' => (int) $summaryRows->sum('cnt'),
            'total' => round((float) $summaryRows->sum('total'), 2),
            'by_method' => $summaryRows->mapWithKeys(fn ($r) => [$r->payment_method => ['count' => (int) $r->cnt, 'total' => round((float) $r->total, 2)]])->all(),
        ];

        // VAT ที่แพลตฟอร์มหัก + เงินที่ร้านได้จริง ตามตัวกรองเดียวกัน (เฉพาะบิลที่สำเร็จ)
        $vat = PosPlatformVatService::summarize($query);
        $summary['refunded_count'] = (clone $refunded)->count();
        $summary['refunded_total'] = round((float) (clone $refunded)->sum('total_amount'), 2);
        $summary['completed_sales'] = $vat['sales'];
        $summary['vat_withheld'] = $vat['vat'];
        $summary['shop_net'] = $vat['net'];

        $transactions = $query->paginate(20)->withQueryString();

        $devices = PosDevice::where('store_id', $store->id)->get();

        return view('seller.pos.transactions.index', compact('transactions', 'devices', 'summary'));
    }

    public function transactionShow(Request $request, PosTransaction $transaction, PosRefundService $refunds)
    {
        $this->ensureStoreOwns($transaction->store_id);

        $transaction->load(['posDevice', 'posSession', 'user', 'staff.employee', 'items.product', 'refundSession.posDevice', 'refundStaff.employee', 'approvedBy']);

        // กติกาเดียวกับ PosCashierController::refund() — ไม่มีใครลงเวลา เจ้าของร้านใช้ PIN กระเป๋าเงินยืนยันได้
        $device = PosDevice::withTrashed()->find($transaction->pos_device_id);
        $staff = $device ? $this->currentStaff->inBrowser($request, $device) : null;
        $refundConfirm = $this->currentStaff->ownerConfirm($request->user(), $staff, $device, 'คืนเงิน');
        $canRefund = $transaction->canBeRefunded()
            && ($refundConfirm['pin'] ?? $this->currentStaff->can($staff, $device, 'refund'));
        $refundSessions = $canRefund ? $refunds->payableSessions($transaction, $request->user()) : collect();

        return view('seller.pos.transactions.show', compact('transaction', 'canRefund', 'refundConfirm', 'refundSessions', 'staff'));
    }

    // Sessions
    public function sessions(Request $request)
    {
        $store = $this->getStore();

        $query = PosSession::whereHas('posDevice', fn ($q) => $q->where('store_id', $store->id))
            ->with(['posDevice', 'user'])
            ->latest('opened_at');

        if ($request->filled('device_id')) {
            $query->where('pos_device_id', $request->device_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $sessions = $query->paginate(20)->withQueryString();
        $devices = PosDevice::where('store_id', $store->id)->get();

        return view('seller.pos.sessions.index', compact('sessions', 'devices'));
    }

    public function sessionShow(PosSession $session, PosShiftService $shifts)
    {
        $this->ensureStoreOwns($session->posDevice?->store_id);

        $session->load(['posDevice', 'user', 'transactions' => fn ($q) => $q->with(['staff.employee', 'user'])->latest('transaction_date')]);
        $report = $shifts->report($session);

        return view('seller.pos.sessions.show', compact('session', 'report'));
    }

    // Settings
    public function settings()
    {
        $store = $this->getStore();
        $settings = PosSetting::firstOrCreate(
            ['store_id' => $store->id],
            PosSetting::make()->getDefaultSettings()
        );

        return view('seller.pos.settings', compact('settings'));
    }

    public function updateSettings(Request $request)
    {
        $store = $this->getStore();

        $validated = $request->validate([
            'store_display_name' => 'nullable|string|max:255',
            'receipt_header' => 'nullable|string|max:255',
            'receipt_footer' => 'nullable|string|max:255',
            // tax_enabled / tax_percentage / tax_inclusive ไม่รับจากฟอร์มแล้ว — VAT ขายหน้าร้านแพลตฟอร์มเป็นผู้กำหนด
            // (รวมในราคา 7% หักจากเงินร้านแล้วนำส่งแทน · ตลาดไทยพร้อมไม่มี VAT) ดู PosPlatformVatService
            'tax_id_number' => 'nullable|string|max:50',
            'service_charge_enabled' => 'boolean',
            'service_charge_percentage' => 'nullable|numeric|min:0|max:100',
            'allow_discounts' => 'boolean',
            'max_discount_percentage' => 'nullable|numeric|min:0|max:100',
            'enabled_payment_methods' => 'nullable|array',
            'enabled_payment_methods.*' => 'in:cash,card,qr,bank_transfer,other',
            'auto_print_receipt' => 'boolean',
            'receipt_size' => 'nullable|in:58mm,80mm',
            'dual_screen_enabled' => 'boolean',
            'show_product_images' => 'boolean',
            'show_stock_levels' => 'boolean',
            // ค่าที่ไม่มีหน้าไหนอ่าน (ออฟไลน์ · ซิงก์สต็อก · เตือนใกล้หมด · ผู้จัดการอนุมัติ · สำเนา · สีธีม) ไม่รับแล้ว (2026-12-23)
            'require_cash_management' => 'boolean',
        ]);

        $settings = PosSetting::updateOrCreate(
            ['store_id' => $store->id],
            $validated
        );

        return back()->with('success', 'บันทึกการตั้งค่า POS เรียบร้อยแล้ว');
    }

    // Categories
    public function categories()
    {
        $store = $this->getStore();
        $categories = PosCategory::where('store_id', $store->id)
            ->with('products')
            ->rootCategories()
            ->ordered()
            ->paginate(20);

        return view('seller.pos.categories.index', compact('categories'));
    }

    public function categoryStore(Request $request)
    {
        $store = $this->getStore();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:100',
            // สีต้องเป็นรหัส hex จริง (ค่านี้ถูกใส่ลง style ของหน้า)
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
            'show_in_pos' => 'boolean',
            // หมวดแม่ต้องเป็นของร้านนี้เท่านั้น
            'parent_id' => ['nullable', \Illuminate\Validation\Rule::exists('pos_categories', 'id')->where('store_id', $store->id)],
        ]);

        $validated['store_id'] = $store->id;

        $category = PosCategory::create($validated);

        return back()->with('success', 'เพิ่มหมวดหมู่เรียบร้อยแล้ว');
    }

    public function categoryUpdate(Request $request, PosCategory $category)
    {
        $this->ensureStoreOwns($category->store_id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:100',
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
            'show_in_pos' => 'boolean',
            'parent_id' => [
                'nullable',
                \Illuminate\Validation\Rule::exists('pos_categories', 'id')->where('store_id', $category->store_id),
                \Illuminate\Validation\Rule::notIn([$category->id]),
            ],
        ]);

        $category->update($validated);

        return back()->with('success', 'แก้ไขหมวดหมู่เรียบร้อยแล้ว');
    }

    public function categoryDestroy(PosCategory $category)
    {
        $this->ensureStoreOwns($category->store_id);

        $category->delete();

        return back()->with('success', 'ลบหมวดหมู่เรียบร้อยแล้ว');
    }

    // Advertisements
    public function advertisements()
    {
        $store = $this->getStore();
        $advertisements = PosAdvertisement::where('store_id', $store->id)
            ->latest()
            ->paginate(20);

        return view('seller.pos.advertisements.index', compact('advertisements'));
    }

    public function advertisementStore(Request $request)
    {
        $store = $this->getStore();

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:image,video,html,promotion',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'duration_seconds' => 'required|integer|min:1|max:300',
            'order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $validated['store_id'] = $store->id;

        if ($request->hasFile('image')) {
            $validated['image_url'] = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('image'), 'pos/advertisements');
        }

        $advertisement = PosAdvertisement::create($validated);

        return back()->with('success', 'เพิ่มโฆษณาเรียบร้อยแล้ว');
    }

    /**
     * แก้ไขโฆษณาจอลูกค้า (GAP-10) — แก้ได้เฉพาะโฆษณาของร้านตัวเอง
     */
    public function advertisementUpdate(Request $request, PosAdvertisement $advertisement)
    {
        $store = $this->getStore();
        abort_if((int) $advertisement->store_id !== (int) $store->id, 403, 'ไม่มีสิทธิ์แก้ไขโฆษณานี้');

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:image,video,html,promotion',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'duration_seconds' => 'required|integer|min:1|max:300',
            'order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        if ($request->hasFile('image')) {
            $oldPath = $advertisement->image_url;
            $validated['image_url'] = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('image'), 'pos/advertisements');

            // ลบไฟล์รูปเดิม (เฉพาะไฟล์ในดิสก์ของเรา ไม่ใช่ URL ภายนอก)
            if ($oldPath && ! str_starts_with($oldPath, 'http')) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($oldPath);
            }
        }
        unset($validated['image']);

        $advertisement->update($validated);

        return back()->with('success', 'แก้ไขโฆษณาเรียบร้อยแล้ว');
    }

    /**
     * ลบโฆษณาจอลูกค้า (GAP-10) — soft delete เฉพาะโฆษณาของร้านตัวเอง
     */
    public function advertisementDestroy(PosAdvertisement $advertisement)
    {
        $store = $this->getStore();
        abort_if((int) $advertisement->store_id !== (int) $store->id, 403, 'ไม่มีสิทธิ์ลบโฆษณานี้');

        $advertisement->delete();

        return back()->with('success', 'ลบโฆษณาเรียบร้อยแล้ว');
    }

    // Analytics
    public function analytics(Request $request)
    {
        $store = $this->getStore();

        // แปลงช่วงวันที่ให้ครอบทั้งวัน (เดิมส่งสตริง Y-m-d ตรง ๆ → ยอดของ "วันสุดท้าย" หายทั้งวัน)
        try {
            $dateFrom = $request->filled('date_from')
                ? \Carbon\Carbon::parse($request->get('date_from'))->startOfDay()
                : now()->subDays(29)->startOfDay();
            $dateTo = $request->filled('date_to')
                ? \Carbon\Carbon::parse($request->get('date_to'))->endOfDay()
                : now()->endOfDay();
        } catch (\Throwable $e) {
            $dateFrom = now()->subDays(29)->startOfDay();
            $dateTo = now()->endOfDay();
        }
        if ($dateFrom->gt($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo->copy()->startOfDay(), $dateFrom->copy()->endOfDay()];
        }

        // ทุกยอดในรายงานไม่นับบิลที่ยกเลิกหรือคืนเงินแล้ว
        $analytics = [
            'sales_by_device' => $this->getSalesByDevice($store->id, $dateFrom, $dateTo),
            'sales_by_payment' => $this->getSalesByPayment($store->id, $dateFrom, $dateTo),
            'top_products' => $this->getTopProducts($store->id, $dateFrom, $dateTo),
            'hourly_sales' => $this->getHourlySales($store->id, $dateFrom, $dateTo),
        ];

        return view('seller.pos.analytics', compact('analytics', 'dateFrom', 'dateTo'));
    }

    protected function getSalesByDevice($storeId, $dateFrom, $dateTo)
    {
        // ระบุชื่อตารางให้ store_id (ทั้ง pos_devices และ pos_transactions มีคอลัมน์นี้ → เดิม SQL ambiguous 500)
        return PosDevice::where('pos_devices.store_id', $storeId)
            ->select('pos_devices.*')
            ->selectRaw('COUNT(pos_transactions.id) as transaction_count')
            ->selectRaw('SUM(pos_transactions.total_amount) as total_sales')
            ->join('pos_transactions', 'pos_devices.id', '=', 'pos_transactions.pos_device_id')
            ->where('pos_transactions.status', 'completed')
            ->whereNull('pos_transactions.deleted_at')
            ->whereBetween('pos_transactions.transaction_date', [$dateFrom, $dateTo])
            ->groupBy('pos_devices.id')
            ->get();
    }

    protected function getSalesByPayment($storeId, $dateFrom, $dateTo)
    {
        return $this->completedSales($storeId)
            ->whereBetween('transaction_date', [$dateFrom, $dateTo])
            ->select('payment_method')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total_amount) as total')
            ->groupBy('payment_method')
            ->get();
    }

    protected function getTopProducts($storeId, $dateFrom, $dateTo, $limit = 20)
    {
        return DB::table('pos_transaction_items')
            ->join('pos_transactions', 'pos_transaction_items.pos_transaction_id', '=', 'pos_transactions.id')
            ->where('pos_transactions.store_id', $storeId)
            ->where('pos_transactions.status', 'completed')
            ->whereNull('pos_transactions.deleted_at')
            ->whereBetween('pos_transactions.transaction_date', [$dateFrom, $dateTo])
            ->select(
                'pos_transaction_items.product_name',
                DB::raw('SUM(pos_transaction_items.quantity) as total_quantity'),
                DB::raw('SUM(pos_transaction_items.total) as total_sales')
            )
            ->groupBy('pos_transaction_items.product_id', 'pos_transaction_items.product_name')
            ->orderByDesc('total_sales')
            ->limit($limit)
            ->get();
    }

    protected function getHourlySales($storeId, $dateFrom, $dateTo)
    {
        return $this->completedSales($storeId)
            ->whereBetween('transaction_date', [$dateFrom, $dateTo])
            ->selectRaw('HOUR(transaction_date) as hour')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total_amount) as total')
            ->groupBy('hour')
            ->orderBy('hour')
            ->get();
    }

    /**
     * หน้าขายหน้าร้านของผู้ขาย — ต้องมีกะเปิดอยู่ก่อนขาย (ร้านที่เปิดการจัดการเงินสดไว้ต้องใส่เงินสดเริ่มต้น)
     */
    public function terminal(Request $request, PosShiftService $shifts)
    {
        $store = $this->getStore();

        // Get or create default POS device for web
        $device = PosDevice::firstOrCreate(
            [
                'store_id' => $store->id,
                'device_type' => 'web',
                'device_name' => 'Web POS - '.auth()->user()->name,
            ],
            [
                'is_active' => true,
                'is_online' => true,
                'subscription_status' => 'active',
            ]
        );

        // ค่าตั้ง POS ของร้าน
        $settings = PosSetting::firstOrCreate(
            ['store_id' => $store->id],
            PosSetting::make()->getDefaultSettings()
        );

        $session = $shifts->openFor($device, $request->user());
        if (! $session) {
            if ($settings->require_cash_management) {
                return redirect()->route('pos.session.open', ['device_code' => $device->device_code, 'from' => 'terminal']);
            }

            [$session] = $shifts->open($device, $request->user(), 0);
        }

        // Get products for the store
        $products = Product::where('store_id', $store->id)
            ->where('is_active', true)
            ->where('stock_status', '!=', 'out_of_stock')
            ->sellableRows()
            ->with(['category', 'parentProduct'])
            ->get();

        // Get categories
        $categories = $products->pluck('category')->unique('id')->filter();

        // 🏪 ราคาขายหน้าร้าน = ราคาร้าน (ไม่มี GP) · VAT รวมในราคาแล้ว แพลตฟอร์มหักจากเงินร้านแล้วนำส่งแทน
        $vatService = app(PosPlatformVatService::class);
        $posPrices = $products->mapWithKeys(fn ($p) => [$p->id => $vatService->unitPrice($p)])->all();
        $vatConfig = $vatService->displayConfig($store);

        // พนักงานที่ลงเวลาใช้เครื่องนี้อยู่ — บิลจะบันทึกเป็นชื่อเขา
        $currentStaff = $this->currentStaff->onDevice($request, $device);
        $canDiscount = $this->currentStaff->can($currentStaff, $device, 'discount');
        $drawerConfirm = $this->currentStaff->ownerConfirm(
            $request->user(), $this->currentStaff->inBrowser($request, $device), $device, 'เปิดลิ้นชักเงิน',
        );

        return view('seller.pos.terminal', compact(
            'device', 'session', 'products', 'categories', 'settings', 'store', 'posPrices', 'vatConfig',
            'currentStaff', 'canDiscount', 'drawerConfirm',
        ));
    }

    /**
     * บันทึกการขาย — ราคา ส่วนลด ยอดรับ เลขใบเสร็จ และกันบิลซ้ำ อยู่ที่ PosSaleService (ใช้ร่วมกับหน้าแคชเชียร์)
     */
    public function createTransaction(Request $request, PosSaleService $sales)
    {
        $store = $this->getStore();

        $validated = $request->validate([
            'device_id' => 'required|exists:pos_devices,id',
            'session_id' => 'required|exists:pos_sessions,id',
            'client_sale_id' => 'nullable|string|max:64',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            // คอลัมน์ pos_transaction_items.quantity เป็น int → รับเฉพาะจำนวนเต็ม
            'items.*.quantity' => 'required|integer|min:1',
            // ราคาต่อหน่วยที่หน้าจอส่งมาไม่ถูกใช้ — เซิร์ฟเวอร์อ่านราคาร้านจากฐานข้อมูลเอง (เก็บ rule ไว้ให้แอปเก่าส่งได้)
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'subtotal' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            // VAT คิดที่เซิร์ฟเวอร์ (รวมในราคาแล้ว) ค่าที่ส่งมาไม่ถูกใช้
            'tax_amount' => 'nullable|numeric|min:0',
            'total_amount' => 'required|numeric|min:0',
            'payment_method' => 'required|in:cash,card,qr,bank_transfer,other',
            'payment_amount' => 'required|numeric|min:0',
            'payment_confirmed' => 'nullable|boolean',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:500',
        ]);

        $device = PosDevice::findOrFail($validated['device_id']);
        $session = PosSession::findOrFail($validated['session_id']);

        try {
            // 🔒 (2026-09-25) กัน IDOR: อุปกรณ์/เซสชันต้องเป็นของร้านนี้ (สินค้าตรวจใน PosSaleService)
            if ((int) $device->store_id !== (int) $store->id || (int) $session->pos_device_id !== $device->id) {
                throw new PosException(PosException::NOT_YOUR_STORE, 'มีอุปกรณ์หรือสินค้าที่ไม่ใช่ของร้านคุณในรายการขาย', 403);
            }

            $sale = [
                'items' => array_map(fn ($item) => [
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'discount_amount' => $item['discount'] ?? 0,
                ], $validated['items']),
                'expected_total' => $validated['total_amount'],
                'amount_paid' => $validated['payment_amount'],
            ] + $validated;

            $staff = $this->currentStaff->onDevice($request, $device);
            $this->currentStaff->assertCanSell($staff, $device, $sale);

            if ($validated['payment_method'] !== 'cash' && isset($validated['payment_confirmed']) && ! $request->boolean('payment_confirmed')) {
                throw new PosException(PosException::PAYMENT_NOT_CONFIRMED, 'กรุณาติ๊ก "ได้รับเงินแล้ว" ก่อนบันทึกการขาย');
            }

            ['transaction' => $transaction, 'duplicate' => $duplicate] = $sales->sell($device, $session, $request->user(), $staff, $sale);
        } catch (PosException $e) {
            return $e->toResponse();
        } catch (\Throwable $e) {
            // ไม่ส่งข้อความ exception ดิบกลับไปหน้าเว็บ — เก็บลง log แทน
            Log::error('Seller POS createTransaction failed', [
                'store_id' => $store->id,
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'code' => 'POS_TRANSACTION_FAILED',
                'message' => 'บันทึกการขายไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }

        $transaction->refresh();

        return response()->json([
            'success' => true,
            'duplicate' => $duplicate,
            'message' => $duplicate ? $sales->duplicateMessage($transaction) : 'บันทึกการขายสำเร็จ',
            'transaction' => $transaction->load('items'),
            // VAT ที่แพลตฟอร์มหักจากเงินร้าน และเงินที่ร้านได้จริงของบิลนี้
            'vat_withheld' => $transaction->vatWithheld(),
            'shop_net' => $transaction->shopNetAmount(),
            'receipt_url' => route('seller.pos.receipt', $transaction),
        ]);
    }

    // Receipt view
    public function receipt(PosTransaction $transaction)
    {
        $this->ensureStoreOwns($transaction->store_id);
        $transaction->load(['items.product', 'store', 'user', 'staff.employee']);

        return view('seller.pos.receipt', compact('transaction'));
    }

    // Search products for POS
    public function searchProducts(Request $request)
    {
        $store = $this->getStore();
        $search = $request->get('q', '');

        $products = Product::where('store_id', $store->id)
            ->where('is_active', true)
            ->sellableRows()
            ->posSearch($search)
            ->limit(20)
            ->get();

        // ราคาที่ขายหน้าร้าน = ราคาร้าน (คีย์ price เดิมเพื่อไม่ให้หน้าจอเก่าพัง · online_price ไว้ดูอ้างอิง)
        $vatService = app(PosPlatformVatService::class);
        $products->each(function (Product $p) use ($vatService) {
            $p->setAttribute('online_price', round((float) $p->price, 2));
            $p->setAttribute('price', $vatService->unitPrice($p));
        });

        return response()->json($products);
    }

    // =========================================
    // POS Terminal Registration (สำหรับ Desktop App)
    // =========================================

    /**
     * หน้าจัดการ POS Terminals
     * แสดง API Keys และ Terminals ที่ลงทะเบียนแล้ว
     */
    public function terminals()
    {
        $store = $this->getStore();

        // ดึง API Keys ทั้งหมดของร้าน
        $apiKeys = PosApiKey::where('shop_id', $store->id)
            ->with('terminals')
            ->latest()
            ->get();

        // ดึง Terminals ที่ลงทะเบียนแล้ว
        $terminals = PosTerminal::where('shop_id', $store->id)
            ->with('apiKey')
            ->latest()
            ->get();

        // สถิติ — ตาราง pos_terminals บน prod มีคอลัมน์ is_active (ไม่มี status/is_online)
        //    จึงคำนวณ "ใช้งาน" และ "ออนไลน์" ผ่าน helper ที่รองรับทั้งสองแบบ
        $stats = [
            'total_api_keys' => $apiKeys->count(),
            'active_api_keys' => $apiKeys->where('is_active', true)->where('is_blocked', false)->count(),
            'total_terminals' => $terminals->count(),
            'active_terminals' => $terminals->filter(fn ($t) => self::terminalIsActive($t))->count(),
            'online_terminals' => $terminals->filter(fn ($t) => self::terminalIsOnline($t))->count(),
        ];

        return view('seller.pos.terminals.index', compact('apiKeys', 'terminals', 'stats', 'store'));
    }

    /**
     * สร้าง API Key ใหม่ — ปิดไว้ (2026-12-23)
     *
     * โปรแกรม POS บนคอมพิวเตอร์เปิดใช้กับฐานข้อมูลปัจจุบันไม่ได้ (Api\V1\PosTerminalController::activate ค้นคอลัมน์ที่ไม่มีจริง)
     * เจ้าของยังไม่ตัดสินใจว่าจะทำต่อ → ไม่ให้ร้านได้ Key ที่ใช้ไม่ได้ · Key เดิมยังบล็อก/ลบได้
     */
    public function createApiKey()
    {
        return redirect()->route('seller.pos.terminals')
            ->with('error', 'ยังไม่เปิดให้เชื่อมโปรแกรม POS บนคอมพิวเตอร์ ตอนนี้ขายหน้าร้านผ่านหน้าขายบนเว็บได้เลย');
    }

    /**
     * แสดงรายละเอียด API Key
     */
    public function showApiKey(PosApiKey $apiKey)
    {
        $store = $this->getStore();

        // ตรวจสอบว่า API Key เป็นของร้านนี้
        if ($apiKey->shop_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์เข้าถึง API Key นี้');
        }

        $apiKey->load('terminals');

        return view('seller.pos.terminals.api-key-detail', compact('apiKey', 'store'));
    }

    /**
     * บล็อก/ปลดบล็อก API Key
     */
    public function toggleApiKeyBlock(Request $request, PosApiKey $apiKey)
    {
        $store = $this->getStore();

        if ($apiKey->shop_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์');
        }

        if ($apiKey->is_blocked) {
            // ปลดบล็อก
            $apiKey->unblock();
            $message = 'ปลดบล็อก API Key สำเร็จ';
        } else {
            // บล็อก
            $reason = $request->input('reason', 'บล็อกโดยเจ้าของร้าน');
            $apiKey->block($reason, auth()->id());
            $message = 'บล็อก API Key สำเร็จ';
        }

        return back()->with('success', $message);
    }

    /**
     * ลบ API Key
     */
    public function deleteApiKey(PosApiKey $apiKey)
    {
        $store = $this->getStore();

        if ($apiKey->shop_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์');
        }

        // ลบ terminals ที่ใช้ API Key นี้ด้วย
        $apiKey->terminals()->delete();
        $apiKey->delete();

        return back()->with('success', 'ลบ API Key สำเร็จ');
    }

    /**
     * แสดงรายละเอียด Terminal
     */
    public function showTerminal(PosTerminal $terminal)
    {
        $store = $this->getStore();

        if ($terminal->shop_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์');
        }

        $terminal->load('apiKey');

        return view('seller.pos.terminals.terminal-detail', compact('terminal', 'store'));
    }

    /**
     * บล็อก/ปลดบล็อก Terminal
     */
    public function toggleTerminalStatus(PosTerminal $terminal)
    {
        $store = $this->getStore();

        if ($terminal->shop_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์');
        }

        $turnOn = ! self::terminalIsActive($terminal);

        // รองรับทั้งสองโครงสร้างตาราง: status (pending|active|suspended|blocked) หรือ is_active
        // (เดิมเขียน status='inactive' ซึ่งไม่อยู่ใน enum และบน prod ไม่มีคอลัมน์ status → 500)
        if (\Illuminate\Support\Facades\Schema::hasColumn('pos_terminals', 'status')) {
            $terminal->forceFill(['status' => $turnOn ? 'active' : 'suspended'])->save();
        } else {
            $terminal->forceFill(['is_active' => $turnOn])->save();
        }

        $message = $turnOn ? 'เปิดใช้งาน Terminal สำเร็จ' : 'ปิดใช้งาน Terminal สำเร็จ';

        return back()->with('success', $message);
    }

    /**
     * Terminal เปิดใช้งานอยู่หรือไม่ (รองรับตารางที่มี status หรือ is_active)
     */
    public static function terminalIsActive(PosTerminal $terminal): bool
    {
        $status = $terminal->getAttribute('status');
        if ($status !== null) {
            return $status === 'active';
        }

        return (bool) ($terminal->getAttribute('is_active') ?? false);
    }

    /**
     * Terminal ออนไลน์หรือไม่ — ถือว่าออนไลน์ถ้าเห็นเครื่องหรือซิงก์ภายใน 10 นาที
     */
    public static function terminalIsOnline(PosTerminal $terminal): bool
    {
        $seen = $terminal->getAttribute('last_seen_at') ?? $terminal->getAttribute('last_sync_at');
        if (! $seen) {
            return false;
        }

        return \Illuminate\Support\Carbon::parse($seen)->gt(now()->subMinutes(10));
    }

    /**
     * ลบ Terminal
     */
    public function deleteTerminal(PosTerminal $terminal)
    {
        $store = $this->getStore();

        if ($terminal->shop_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์');
        }

        $terminal->delete();

        return back()->with('success', 'ลบ Terminal สำเร็จ');
    }
}
