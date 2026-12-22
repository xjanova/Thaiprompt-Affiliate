<?php

namespace App\Http\Controllers\Pos;

use App\Events\PosCartUpdated;
use App\Events\PosDisplayClear;
use App\Events\PosTransactionCompleted;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Seller\Concerns\ResolvesSellerStore;
use App\Models\PosAdvertisement;
use App\Models\PosCategory;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\PosStaffAssignment;
use App\Models\PosTransaction;
use App\Models\PosTransactionItem;
use App\Models\Product;
use App\Services\Pos\PosPlatformVatService;
use App\Services\Pos\PosStaffClockService;
use App\Services\Shop\ShopPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PosCashierController extends Controller
{
    use ResolvesSellerStore;

    /**
     * ร้านที่ผู้เรียกมีสิทธิ์ใช้ POS — กติกาเดียวกับ PosApiController::scopedStoreId()
     * ผู้ขาย = ร้านตัวเองเท่านั้น (ไม่มีร้าน = 0 → ไม่ตรงกับร้านไหนเลย) · แอดมิน = null (ไม่จำกัดร้าน)
     *
     * 🐛 แก้ 2026-12-18: เดิม checkout / ใบเสร็จ / รายงานและการปิดเซสชัน ไม่ตรวจเจ้าของร้านเลย
     *    → ผู้ขายร้าน A ขายผ่านเครื่อง-ตัดสต็อกของร้าน B และเปิดดู/ปิดเซสชัน-ใบเสร็จของร้าน B ได้ (IDOR ข้ามร้าน)
     */
    private function callerStoreId(Request $request): ?int
    {
        if ($request->user()->hasRole(['admin', 'super_admin'])) {
            return null;
        }

        return $this->currentStore($request)?->id ?? 0;
    }

    /**
     * ข้อมูล POS ของร้าน $storeId เป็นของผู้เรียกหรือไม่ (ข้อมูลที่ไม่ผูกร้าน = ไม่ใช่ของผู้ขายคนไหน)
     */
    private function callerOwnsStore(Request $request, $storeId): bool
    {
        $callerStoreId = $this->callerStoreId($request);

        if ($callerStoreId === null) {
            return true;
        }

        return $callerStoreId > 0 && $storeId !== null && (int) $storeId === $callerStoreId;
    }

    /**
     * ร้านของเซสชัน = ร้านของเครื่อง POS ที่เปิดเซสชัน (รวมเครื่องที่ถูกลบแบบ soft delete ไปแล้ว)
     */
    private function sessionStoreId(PosSession $session): ?int
    {
        $storeId = PosDevice::withTrashed()->whereKey($session->pos_device_id)->value('store_id');

        return $storeId !== null ? (int) $storeId : null;
    }

    public function index(Request $request)
    {
        $deviceCode = $request->get('device_code');
        $device = PosDevice::where('device_code', $deviceCode)
            ->with('store')
            ->firstOrFail();

        // เปิดหน้าขายได้เฉพาะเครื่องของร้านตัวเอง — กติกาเดียวกับ checkout / ใบเสร็จ / เซสชัน
        abort_unless($this->callerOwnsStore($request, $device->store_id), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        // Check if device can operate
        if (! $device->canOperate()) {
            abort(403, 'Device is not active or subscription has expired');
        }

        // Update device online status
        $device->updateOnlineStatus(true, $request->ip());

        // Get or check active session
        $activeSession = PosSession::where('pos_device_id', $device->id)
            ->where('user_id', auth()->id())
            ->open()
            ->first();

        // Get POS settings
        $settings = PosSetting::where('store_id', $device->store_id)->first();

        // ต้องมีเซสชันก่อนขาย — ร้านที่ยังไม่มีแถวตั้งค่าใช้ค่าเริ่มต้นของคอลัมน์ (true) ไม่งั้นเปิดหน้าได้แต่ชำระเงินไม่ได้
        if (! $activeSession && ($settings?->require_cash_management ?? true)) {
            return redirect()->route('pos.session.open', ['device_code' => $deviceCode]);
        }

        // Get categories and products
        $categories = PosCategory::where('store_id', $device->store_id)
            ->active()
            ->showInPos()
            ->rootCategories()
            ->ordered()
            ->with(['products' => function ($query) {
                $query->where('is_active', true)
                    ->where('stock_status', '!=', 'out_of_stock');
            }])
            ->get();

        // พนักงานที่ลงเวลาบนเครื่องนี้ได้ + คนที่กำลังใช้เครื่องอยู่
        $staffState = $this->staffState($request, $device);

        return view('pos.cashier.index', compact(
            'device',
            'activeSession',
            'settings',
            'categories',
            'staffState'
        ));
    }

    /**
     * ลงเวลาเข้า-ออกงานด้วย PIN ของพนักงาน (ตั้ง PIN ที่ /seller/staff)
     *
     * action=in ตอนที่เข้างานอยู่แล้ว = สลับมาเป็นผู้ใช้เครื่องนี้ (ไม่ลงเวลาซ้ำ)
     */
    public function clockStaff(Request $request, PosStaffClockService $clock): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => 'required|integer',
            'staff_id' => 'required|integer',
            'action' => 'required|in:in,out',
            'pin' => 'required|digits_between:4,6',
        ], [
            'pin.*' => 'กรุณาใส่ PIN เป็นตัวเลข 4-6 หลัก',
        ]);

        $device = PosDevice::findOrFail($validated['device_id']);
        abort_unless($this->callerOwnsStore($request, $device->store_id), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');
        abort_unless($device->canOperate(), 403, 'เครื่องนี้ถูกปิดใช้งานหรือหมดอายุการใช้งาน');

        $staff = $clock->staffForDevice($device)->firstWhere('id', (int) $validated['staff_id']);
        $error = $staff
            ? $clock->pinError($staff, (string) $validated['pin'], $device)
            : 'ไม่พบพนักงานคนนี้ในร้าน หรือยังไม่ได้ตั้ง PIN กรุณารีเฟรชหน้านี้';

        if ($error) {
            return response()->json(['success' => false, 'message' => $error], 422);
        }

        $name = $staff->staff_name_th;
        $sessionKey = $this->currentStaffKey($device);

        if ($validated['action'] === 'in') {
            $session = PosSession::forDevice($device->id)->forUser($request->user()->id)->open()->first();
            [$record, $created] = $clock->clockIn($staff, $device, $session);
            $request->session()->put($sessionKey, $staff->id);
            $time = $record->clock_in_at->format('H:i');

            $message = match (true) {
                ! $created => "สลับมาเป็น {$name} แล้ว (เข้างานตั้งแต่ {$time} น.)",
                $record->wasRecentlyCreated => "{$name} ลงเวลาเข้างาน {$time} น.",
                default => "{$name} กลับเข้างานแล้ว (เข้างานครั้งแรก {$time} น.)",
            };
        } else {
            $record = $clock->clockOut($staff, $device);

            if ((int) $request->session()->get($sessionKey) === $staff->id) {
                $request->session()->forget($sessionKey);
            }

            if (! $record) {
                return response()->json([
                    'success' => false,
                    // เน็ตช้าแล้วกดซ้ำ — บอกว่าออกไปแล้วจริง ไม่ใช่ลงเวลาไม่สำเร็จ
                    'message' => ($last = $clock->lastClockOut($staff))
                        ? "{$name} ลงเวลาออกงานไปแล้ว {$last->format('H:i')} น."
                        : "{$name} ไม่ได้ลงเวลาเข้างานอยู่",
                    'state' => $this->staffState($request, $device),
                ], 422);
            }

            $message = sprintf(
                '%s ลงเวลาออกงาน %s น. (ทำงาน %d ชม. %d นาที)',
                $name, $record->clock_out_at->format('H:i'), intdiv($record->worked_minutes, 60), $record->worked_minutes % 60,
            );
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'state' => $this->staffState($request, $device),
        ]);
    }

    /**
     * คีย์ใน session ที่จำว่าพนักงานคนไหนกำลังใช้เครื่องนี้
     */
    private function currentStaffKey(PosDevice $device): string
    {
        return 'pos_current_staff.'.$device->id;
    }

    /**
     * พนักงานที่กำลังใช้เครื่องนี้ — ต้องยังเข้างานอยู่และร้านยังไม่ได้ปิดสิทธิ์ (null = ยังไม่มีใครลงเวลา)
     */
    private function currentStaff(Request $request, PosDevice $device): ?PosStaffAssignment
    {
        $id = (int) $request->session()->get($this->currentStaffKey($device));
        if (! $id) {
            return null;
        }

        $clock = app(PosStaffClockService::class);
        $staff = $clock->staffForDevice($device)->firstWhere('id', $id);

        return $staff && $clock->openRecords([$id])->isNotEmpty() ? $staff : null;
    }

    /**
     * สิทธิ์ขาย/ให้ส่วนลดของพนักงานที่ใช้เครื่องอยู่ — คืนข้อความถ้าทำรายการนี้ไม่ได้
     *
     * ยังไม่มีใครลงเวลา = ไม่ตรวจ (ร้านไม่ได้ถูกบังคับให้ลงเวลาก่อนขาย)
     */
    private function staffCheckoutError(Request $request, PosDevice $device, array $sale): ?string
    {
        $staff = $this->currentStaff($request, $device);
        if (! $staff) {
            return null;
        }

        if (! $staff->hasPermission('sales')) {
            return "{$staff->staff_name_th} ไม่มีสิทธิ์ขายสินค้า กรุณาเปลี่ยนคนใช้เครื่อง หรือให้ร้านเพิ่มสิทธิ์";
        }

        $hasDiscount = ($sale['discount_percentage'] ?? 0) > 0
            || ($sale['discount_amount'] ?? 0) > 0
            || collect($sale['items'])->contains(fn ($item) => ($item['discount_percentage'] ?? 0) > 0);

        return $hasDiscount && ! $staff->hasPermission('discount')
            ? "{$staff->staff_name_th} ไม่มีสิทธิ์ให้ส่วนลด กรุณาเปลี่ยนคนใช้เครื่อง หรือให้ร้านเพิ่มสิทธิ์"
            : null;
    }

    /**
     * ข้อมูลพนักงานสำหรับหน้าแคชเชียร์: รายชื่อ · คนที่ใช้เครื่องอยู่ · สิทธิ์เมนูที่มีผลตอนนี้
     *
     * สิทธิ์: มีคนลงเวลาใช้เครื่องอยู่ = ตามที่ร้านตั้งให้คนนั้น · ยังไม่มีใครลงเวลา = ขายกับลงเวลาเท่านั้น
     * ร้านที่ยังไม่มีพนักงานตั้ง PIN เลย = เจ้าของใช้เครื่องเอง ไม่ล็อกเมนู
     */
    private function staffState(Request $request, PosDevice $device): array
    {
        $clock = app(PosStaffClockService::class);
        $staff = $clock->staffForDevice($device);
        $open = $clock->openRecords($staff->modelKeys());

        $current = $this->currentStaff($request, $device);

        return [
            'staff' => $staff->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->staff_name_th,
                'code' => $s->staff_code,
                'since' => $open->get($s->id)?->clock_in_at->format('H:i'),
            ])->values()->all(),
            'current_id' => $current?->id,
            'permissions' => match (true) {
                $current !== null => array_values($current->pos_permissions ?? []),
                $staff->isEmpty() => ['all'],
                default => ['sales', 'clock'],
            },
        ];
    }

    public function openSession(Request $request)
    {
        $deviceCode = $request->get('device_code');
        $device = PosDevice::where('device_code', $deviceCode)->with('store')->firstOrFail();

        // เปิดเซสชันได้เฉพาะเครื่องของร้านตัวเอง — กติกาเดียวกับ index()
        abort_unless($this->callerOwnsStore($request, $device->store_id), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        // เซสชันผูกกับ "เครื่อง + แคชเชียร์" เหมือนที่ index() ค้น — มีเปิดค้างอยู่แล้วต้องใช้อันเดิม
        $findOpenSession = fn () => PosSession::forDevice($device->id)->forUser(auth()->id())->open()->first();

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'opening_cash' => 'required|numeric|min:0',
                'opening_notes' => 'nullable|string|max:500',
            ]);

            // ล็อกแถวเครื่องก่อนเช็ก — กดปุ่มซ้ำ/เปิดสองแท็บพร้อมกันต้องได้เซสชันเดียว
            [$session, $created] = DB::transaction(function () use ($device, $validated, $findOpenSession) {
                PosDevice::whereKey($device->id)->lockForUpdate()->first();

                if ($existing = $findOpenSession()) {
                    return [$existing, false];
                }

                return [PosSession::create([
                    'pos_device_id' => $device->id,
                    'user_id' => auth()->id(),
                    'opening_cash' => $validated['opening_cash'],
                    'opening_notes' => $validated['opening_notes'] ?? null,
                    'opened_at' => now(),
                ]), true];
            });

            return $created
                ? redirect()->route('pos.cashier', ['device_code' => $deviceCode])
                    ->with('success', 'เปิดเซสชันการขายแล้ว')
                : $this->redirectToOpenSession($deviceCode, $session);
        }

        if ($existing = $findOpenSession()) {
            return $this->redirectToOpenSession($deviceCode, $existing);
        }

        return view('pos.cashier.open-session', compact('device'));
    }

    /**
     * พากลับหน้าขายพร้อมบอกว่าใช้เซสชันเดิมอยู่ (ยอดเงินสดเริ่มต้นเดิมไม่ถูกแก้)
     */
    private function redirectToOpenSession(string $deviceCode, PosSession $session): RedirectResponse
    {
        return redirect()->route('pos.cashier', ['device_code' => $deviceCode])->with('info', sprintf(
            'มีเซสชันเปิดอยู่แล้วตั้งแต่ %s เงินสดเริ่มต้น ฿%s — ใช้เซสชันเดิมต่อ',
            $session->opened_at->format('d/m/Y H:i'),
            number_format((float) $session->opening_cash, 2),
        ));
    }

    public function closeSession(Request $request, PosSession $session)
    {
        // 🐛 แก้ 2026-12-18: ปิด/ดูได้เฉพาะเซสชันของเครื่องในร้านตัวเอง
        abort_unless($this->callerOwnsStore($request, $this->sessionStoreId($session)), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'closing_cash' => 'required|numeric|min:0',
                'closing_notes' => 'nullable|string|max:500',
            ]);

            $session->closeSession(
                $validated['closing_cash'],
                $validated['closing_notes'] ?? null
            );

            return redirect()->route('pos.session.report', $session)
                ->with('success', 'Session closed successfully!');
        }

        // Calculate expected cash
        $expectedCash = $session->opening_cash + $session->total_cash_sales - $session->total_refund_amount;

        return view('pos.cashier.close-session', compact('session', 'expectedCash'));
    }

    public function sessionReport(Request $request, PosSession $session)
    {
        // 🐛 แก้ 2026-12-18: ดูรายงานได้เฉพาะเซสชันของเครื่องในร้านตัวเอง
        abort_unless($this->callerOwnsStore($request, $this->sessionStoreId($session)), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        $session->load(['user', 'posDevice', 'transactions']);

        return view('pos.cashier.session-report', compact('session'));
    }

    public function searchProducts(Request $request)
    {
        $search = $request->get('q');
        // ผู้ขายค้นได้เฉพาะสินค้าร้านตัวเอง (ไม่สนใจ store_id ที่ส่งมา · ไม่มีร้าน = 0 → ไม่พบสินค้า)
        // แอดมินค้นได้ทุกร้าน และเลือกร้านด้วย store_id ได้
        $callerStoreId = $this->callerStoreId($request);
        $storeId = $callerStoreId ?? ($request->integer('store_id') ?: null);

        $products = Product::where('is_active', true)
            ->when($storeId !== null, fn ($q) => $q->where('store_id', $storeId))
            ->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            })
            ->limit(20)
            ->get(['id', 'name', 'sku', 'price', 'store_price', 'stock_quantity', 'image_urls']);

        // ราคาขายหน้าร้าน = ราคาร้าน (ไม่มี GP) — ใช้คีย์ price เดิมให้หน้าจอเก่าอ่านได้
        $vatService = app(PosPlatformVatService::class);
        $products->each(fn (Product $p) => $p->setAttribute('price', $vatService->unitPrice($p)));

        return response()->json($products);
    }

    public function getProduct(Request $request, Product $product)
    {
        // 🐛 แก้ 2026-12-18: สินค้าร้านอื่นตอบ 404 เหมือนไม่มีอยู่ (เดิมดึงสินค้าร้านไหนก็ได้)
        abort_unless($this->callerOwnsStore($request, $product->store_id), 404);

        return response()->json([
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            // ราคาขายหน้าร้าน = ราคาร้าน (ไม่มี GP)
            'price' => app(PosPlatformVatService::class)->unitPrice($product),
            'stock_quantity' => $product->stock_quantity,
            'image' => $product->image_urls[0] ?? null,
            'track_inventory' => $product->track_inventory,
        ]);
    }

    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'device_id' => 'required|exists:pos_devices,id',
            'session_id' => 'required|exists:pos_sessions,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'payment_method' => 'required|in:cash,card,qr,e-wallet,credit',
            'amount_paid' => 'required|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
            'discount_amount' => 'nullable|numeric|min:0',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:500',
        ]);

        // 🐛 แก้ 2026-12-18: กัน IDOR แบบเดียวกับ SellerPosController::createTransaction —
        //    อุปกรณ์ / เซสชัน / สินค้า ต้องเป็นของร้านผู้เรียกเท่านั้น (เดิมตรวจแค่ว่า id มีอยู่ในระบบ
        //    → บันทึกการขายใต้ร้านอื่นและตัดสต็อกสินค้าร้านอื่นได้) · แอดมินใช้ได้ทุกร้านตามเดิม
        $callerStoreId = $this->callerStoreId($request);
        if ($callerStoreId !== null) {
            $deviceOk = $callerStoreId > 0
                && PosDevice::where('id', $validated['device_id'])->where('store_id', $callerStoreId)->exists();
            $sessionOk = PosSession::where('id', $validated['session_id'])
                ->where('pos_device_id', $validated['device_id'])
                ->exists();
            $productIds = collect($validated['items'])->pluck('product_id')->unique();
            $ownProducts = Product::whereIn('id', $productIds)->where('store_id', $callerStoreId)->count();

            if (! $deviceOk || ! $sessionOk || $ownProducts !== $productIds->count()) {
                return response()->json([
                    'success' => false,
                    'code' => 'NOT_YOUR_STORE',
                    'message' => 'มีอุปกรณ์หรือสินค้าที่ไม่ใช่ของร้านคุณในรายการขาย',
                ], 403);
            }
        }

        $device = PosDevice::findOrFail($validated['device_id']);
        if ($error = $this->staffCheckoutError($request, $device, $validated)) {
            return response()->json(['success' => false, 'code' => 'STAFF_NOT_ALLOWED', 'message' => $error], 403);
        }

        try {
            DB::beginTransaction();

            $session = PosSession::findOrFail($validated['session_id']);
            $settings = PosSetting::where('store_id', $device->store_id)->first();

            // ตรวจสต็อก — ล็อกแถวสินค้าไว้จนจบธุรกรรม (กันขายพร้อมกันหลายเครื่องแล้วสต็อกติดลบ)
            // รวมจำนวนต่อสินค้าก่อน เผื่อสินค้าเดียวกันอยู่หลายบรรทัดในบิลเดียว
            $requestedQty = [];
            foreach ($validated['items'] as $item) {
                $requestedQty[$item['product_id']] = ($requestedQty[$item['product_id']] ?? 0) + (int) $item['quantity'];
            }
            foreach ($requestedQty as $productId => $qty) {
                $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();

                if ($product->track_inventory && $product->stock_quantity < $qty) {
                    throw new \Exception("สินค้า {$product->name} มีสต็อกไม่พอ (เหลือ {$product->stock_quantity})");
                }
            }

            // Create transaction
            $transaction = new PosTransaction;
            $transaction->pos_device_id = $device->id;
            $transaction->pos_session_id = $session->id;
            $transaction->store_id = $device->store_id;
            $transaction->user_id = auth()->id();
            $transaction->payment_method = $validated['payment_method'];
            $transaction->amount_paid = $validated['amount_paid'];
            $transaction->customer_name = $validated['customer_name'] ?? null;
            $transaction->customer_phone = $validated['customer_phone'] ?? null;
            $transaction->notes = $validated['notes'] ?? null;

            // 🏪 ราคาขายหน้าร้าน = ราคาร้านจากฐานข้อมูล (ไม่มี GP) — ไม่ใช้ราคาที่หน้าจอส่งมา (เจ้าของสั่ง 2026-12-19)
            //    ส่วนลด % ต่อบรรทัด / ท้ายบิลที่แคชเชียร์ใส่ยังใช้ได้เหมือนเดิม
            $vatService = app(PosPlatformVatService::class);
            $items = [];
            $subtotal = 0;

            foreach ($validated['items'] as $itemData) {
                $product = Product::find($itemData['product_id']);
                $unitPrice = $vatService->unitPrice($product);

                $itemSubtotal = round($unitPrice * $itemData['quantity'], 2);
                $itemDiscount = isset($itemData['discount_percentage'])
                    ? round($itemSubtotal * ($itemData['discount_percentage'] / 100), 2)
                    : 0;

                $items[] = [
                    'product' => $product,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $unitPrice,
                    'subtotal' => $itemSubtotal,
                    'discount' => $itemDiscount,
                    'total' => round($itemSubtotal - $itemDiscount, 2),
                ];

                $subtotal += $itemSubtotal;
            }
            $subtotal = round($subtotal, 2);

            // Apply transaction-level discount (ไม่เกินยอดรวม)
            $discountAmount = (float) ($validated['discount_amount'] ?? 0);
            if (isset($validated['discount_percentage']) && $validated['discount_percentage'] > 0) {
                $discountAmount = $subtotal * ($validated['discount_percentage'] / 100);
            }
            $discountAmount = round(min(max(0, $discountAmount), $subtotal), 2);

            $afterDiscount = round($subtotal - $discountAmount, 2);

            // ค่าบริการของร้านเอง (ตั้งค่าได้ ค่าเริ่มต้นปิด)
            $serviceCharge = $settings?->service_charge_enabled
                ? round($afterDiscount * (($settings->service_charge_percentage ?? 0) / 100), 2)
                : 0;

            // ยอดรวม — VAT รวมในราคาแล้ว ไม่บวกเพิ่มที่หน้าร้าน
            $total = round($afterDiscount + $serviceCharge, 2);

            // VAT ที่แพลตฟอร์มหักจากเงินร้าน = ยอดรวม × 7/107 (ตลาดสด = 0) — PosTransaction คำนวณซ้ำตอนบันทึกเพื่อกันค่าคลาด
            $taxPercentage = $vatService->rateForStore($device->store_id);
            $taxAmount = $vatService->vatFor($total, $device->store_id);

            $transaction->subtotal = $subtotal;
            $transaction->discount_amount = $discountAmount;
            $transaction->discount_percentage = $validated['discount_percentage'] ?? 0;
            $transaction->tax_amount = $taxAmount;
            $transaction->tax_percentage = $taxPercentage;
            $transaction->service_charge = $serviceCharge;
            $transaction->total_amount = $total;
            $transaction->change_amount = max(0, $validated['amount_paid'] - $total);
            $transaction->total_items = count($items);
            $transaction->total_quantity = array_sum(array_column($validated['items'], 'quantity'));
            $transaction->save();

            // Create transaction items
            foreach ($items as $item) {
                $transactionItem = new PosTransactionItem;
                $transactionItem->pos_transaction_id = $transaction->id;
                $transactionItem->product_id = $item['product']->id;
                $transactionItem->product_name = $item['product']->name;
                $transactionItem->product_sku = $item['product']->sku;
                $transactionItem->product_image = $item['product']->image_urls[0] ?? null;
                $transactionItem->unit_price = $item['unit_price'];
                $transactionItem->original_price = $item['unit_price'];
                $transactionItem->quantity = $item['quantity'];
                $transactionItem->discount_amount = $item['discount'];
                $transactionItem->subtotal = $item['subtotal'];
                $transactionItem->total = $item['total'];
                $transactionItem->tax_percentage = $taxPercentage;
                $transactionItem->tax_amount = $vatService->vatFor((float) $item['total'], $device->store_id);
                $transactionItem->is_tax_inclusive = true;
                $transactionItem->save();

                // ตัดสต็อกเองตรงนี้ — PosTransactionItem ไม่มี hook ตัดสต็อกอัตโนมัติแล้ว (เดิมโดนตัด 2 เท่าที่จุดอื่น)
                // แถวสินค้าถูกล็อกไว้แล้วตอนตรวจสต็อกด้านบน · enum stock_status มีแค่ in_stock|out_of_stock|on_backorder
                $stockProduct = Product::whereKey($item['product']->id)->lockForUpdate()->first();
                if ($stockProduct && $stockProduct->track_inventory) {
                    $stockProduct->decrement('stock_quantity', $item['quantity']);

                    if ($stockProduct->stock_quantity <= 0) {
                        $stockProduct->update(['stock_status' => 'out_of_stock']);
                    }
                }
            }

            DB::commit();

            // Broadcast transaction completed ไปยัง Customer Display
            // ใช้ try-catch เพื่อไม่ให้ broadcast failure กระทบกับ response
            try {
                if ($device->dual_screen_enabled) {
                    broadcast(new PosTransactionCompleted($device->device_code, $transaction));
                }
            } catch (\Exception $broadcastError) {
                // Log error แต่ไม่ fail transaction
                \Log::warning('Failed to broadcast transaction completed: '.$broadcastError->getMessage());
            }

            $transaction->refresh();

            return response()->json([
                'success' => true,
                'transaction' => $transaction->load('items'),
                // VAT ที่แพลตฟอร์มหักจากเงินร้าน และเงินที่ร้านได้จริงของบิลนี้
                'vat_withheld' => $transaction->vatWithheld(),
                'shop_net' => $transaction->shopNetAmount(),
                'message' => 'Transaction completed successfully!',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Transaction failed: '.$e->getMessage(),
            ], 422);
        }
    }

    public function customerDisplay(Request $request)
    {
        $deviceCode = $request->get('device_code');
        $device = PosDevice::where('device_code', $deviceCode)
            ->with('store')
            ->firstOrFail();

        $settings = PosSetting::where('store_id', $device->store_id)->first();

        return view('pos.customer-display', compact('device', 'settings'));
    }

    public function receipt(Request $request, PosTransaction $transaction)
    {
        // 🐛 แก้ 2026-12-18: ดูใบเสร็จได้เฉพาะรายการขายของร้านตัวเอง
        abort_unless($this->callerOwnsStore($request, $transaction->store_id), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        $transaction->load(['items', 'store', 'user', 'posDevice']);
        $settings = PosSetting::where('store_id', $transaction->store_id)->first();

        return view('pos.cashier.receipt', compact('transaction', 'settings'));
    }

    /**
     * ดึงรายการโฆษณาสำหรับ Customer Display
     */
    public function getAdvertisements(Request $request): JsonResponse
    {
        $deviceCode = $request->get('device_code');

        if (! $deviceCode) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาระบุ device_code',
            ], 400);
        }

        $device = PosDevice::where('device_code', $deviceCode)->first();

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบ device',
            ], 404);
        }

        // ดึงโฆษณาที่ active และตรงตามเงื่อนไข
        $advertisements = PosAdvertisement::where('store_id', $device->store_id)
            ->active()
            ->scheduled()
            ->forDevice($device->id)
            ->ordered()
            ->get()
            ->filter(fn ($ad) => $ad->isActiveNow())
            ->map(fn ($ad) => [
                'id' => $ad->id,
                'title' => $ad->title,
                'description' => $ad->description,
                'type' => $ad->type,
                'image_url' => $ad->image_url ? asset($ad->image_url) : null,
                'video_url' => $ad->video_url,
                'html_content' => $ad->html_content,
                'promotion_code' => $ad->promotion_code,
                'discount_amount' => $ad->discount_amount,
                'discount_percentage' => $ad->discount_percentage,
                'duration_seconds' => $ad->duration_seconds,
                'show_on_idle_only' => $ad->show_on_idle_only,
                'link_url' => $ad->link_url,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => $advertisements,
        ]);
    }

    /**
     * บันทึกการแสดงโฆษณา
     */
    public function recordAdView(Request $request, PosAdvertisement $advertisement): JsonResponse
    {
        $advertisement->incrementViewCount();

        return response()->json([
            'success' => true,
            'message' => 'บันทึกสำเร็จ',
        ]);
    }

    /**
     * ดึงการตั้งค่าสำหรับ Customer Display
     */
    public function getDisplaySettings(Request $request): JsonResponse
    {
        $deviceCode = $request->get('device_code');

        if (! $deviceCode) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาระบุ device_code',
            ], 400);
        }

        $device = PosDevice::where('device_code', $deviceCode)
            ->with('store')
            ->first();

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบ device',
            ], 404);
        }

        $settings = PosSetting::where('store_id', $device->store_id)->first();
        // VAT ขายหน้าร้านมาจากกติกาแพลตฟอร์ม (รวมในราคา นำส่งแทนร้าน · ตลาดสดไม่มี) แม้ร้านยังไม่มีแถวตั้งค่า POS
        $vatConfig = app(PosPlatformVatService::class)->displayConfig($device->store_id);

        return response()->json([
            'success' => true,
            'data' => [
                'device' => [
                    'id' => $device->id,
                    'name' => $device->device_name,
                    'code' => $device->device_code,
                    'dual_screen_enabled' => $device->dual_screen_enabled,
                ],
                'store' => [
                    'id' => $device->store->id ?? null,
                    'name' => $device->store->store_name ?? 'ร้านค้า',
                    'logo' => ShopPresenter::imageUrl($device->store?->store_logo),
                    'phone' => $device->store->store_phone ?? null,
                    'address' => $device->store->store_address ?? null,
                ],
                'settings' => [
                    'customer_display_message' => $settings->customer_display_message ?? null,
                    'customer_display_ads_enabled' => $settings->customer_display_ads_enabled ?? false,
                    'ad_rotation_seconds' => $settings->ad_rotation_seconds ?? 10,
                    'tax_enabled' => $vatConfig['tax_enabled'],
                    'tax_percentage' => $vatConfig['tax_percentage'],
                    'tax_inclusive' => true,
                    'vat_withheld_by_platform' => $vatConfig['vat_withheld_by_platform'],
                    'vat_note' => $vatConfig['vat_note_th'],
                    'service_charge_enabled' => $settings->service_charge_enabled ?? false,
                    'service_charge_percentage' => $settings->service_charge_percentage ?? 0,
                ],
            ],
        ]);
    }

    /**
     * Display Heartbeat - อัพเดทสถานะออนไลน์ของ display
     */
    public function displayHeartbeat(Request $request): JsonResponse
    {
        $deviceCode = $request->get('device_code');

        if (! $deviceCode) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาระบุ device_code',
            ], 400);
        }

        $device = PosDevice::where('device_code', $deviceCode)->first();

        if ($device) {
            $device->updateOnlineStatus(true, $request->ip());
        }

        return response()->json([
            'success' => true,
            'timestamp' => now()->toISOString(),
        ]);
    }

    /**
     * อัพเดทตะกร้าสินค้าและ broadcast ไปยัง Customer Display
     */
    public function updateCart(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_code' => 'required|string',
            'items' => 'required|array',
            'items.*.name' => 'required|string',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'subtotal' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'tax' => 'nullable|numeric|min:0',
            'serviceCharge' => 'nullable|numeric|min:0',
            'total' => 'required|numeric|min:0',
        ]);

        // Broadcast ไปยัง Customer Display
        broadcast(new PosCartUpdated($validated['device_code'], $validated));

        return response()->json([
            'success' => true,
            'message' => 'อัพเดทตะกร้าสำเร็จ',
        ]);
    }

    /**
     * ล้าง Customer Display
     */
    public function clearDisplay(Request $request): JsonResponse
    {
        $deviceCode = $request->get('device_code');
        $showThankYou = $request->boolean('show_thank_you', true);
        $thankYouDuration = $request->integer('thank_you_duration', 5);

        if (! $deviceCode) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาระบุ device_code',
            ], 400);
        }

        // Broadcast ไปยัง Customer Display
        broadcast(new PosDisplayClear($deviceCode, $showThankYou, $thankYouDuration));

        return response()->json([
            'success' => true,
            'message' => 'ส่งคำสั่งล้างหน้าจอสำเร็จ',
        ]);
    }
}
