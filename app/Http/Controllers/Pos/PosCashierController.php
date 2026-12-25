<?php

namespace App\Http\Controllers\Pos;

use App\Events\PosCartUpdated;
use App\Events\PosDisplayClear;
use App\Events\PosTransactionCompleted;
use App\Exceptions\PosException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Seller\Concerns\ResolvesSellerStore;
use App\Models\PosAdvertisement;
use App\Models\PosCategory;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\Pos\PosPlatformVatService;
use App\Services\Pos\PosRefundService;
use App\Services\Pos\PosSaleService;
use App\Services\Pos\PosShiftService;
use App\Services\Pos\PosStaffClockService;
use App\Services\Shop\ShopPresenter;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PosCashierController extends Controller
{
    use ResolvesSellerStore;

    public function __construct(
        private readonly PosShiftService $shifts,
        private readonly PosCurrentStaffService $currentStaff,
    ) {}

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

        abort_unless($device->canOperate(), 403, 'เครื่องนี้ถูกปิดใช้งานหรือหมดอายุการใช้งาน');

        // Update device online status
        $device->updateOnlineStatus(true, $request->ip());

        $activeSession = $this->shifts->openFor($device, $request->user());

        // Get POS settings
        $settings = PosSetting::where('store_id', $device->store_id)->first();

        // ต้องมีกะก่อนขาย — ร้านที่ยังไม่มีแถวตั้งค่าใช้ค่าเริ่มต้นของคอลัมน์ (true)
        // ร้านที่ปิดการจัดการเงินสดไว้: เปิดกะให้เองด้วยเงินเริ่มต้น 0 (เดิมเปิดหน้าได้แต่ไม่มีกะ ชำระเงินไม่ได้)
        if (! $activeSession) {
            if ($settings?->require_cash_management ?? true) {
                return redirect()->route('pos.session.open', ['device_code' => $deviceCode]);
            }

            [$activeSession] = $this->shifts->open($device, $request->user(), 0);
        }

        // Get categories and products
        $categories = PosCategory::where('store_id', $device->store_id)
            ->active()
            ->showInPos()
            ->rootCategories()
            ->ordered()
            ->with(['products' => function ($query) {
                // มีตัวเลือก (สี/ขนาด) → ดูสต็อกที่ตัวเลือก ไม่ใช่ยอดรวมของสินค้าหลักซึ่งอาจค้างค่าเก่า
                $query->where('is_active', true)
                    ->where(fn ($q) => $q->where('stock_status', '!=', 'out_of_stock')->orWhereJsonLength('variant_options', '>', 0))
                    ->with(['variants' => fn ($q) => $q->where('is_active', true)
                        ->where('stock_status', '!=', 'out_of_stock')
                        ->orderBy('variant_sort')]);
            }])
            ->get();

        // สินค้าที่มีตัวเลือก (สี/ขนาด) ขายที่ตัวเลือก — หมวดผูกไว้กับสินค้าหลัก จึงแสดงตัวเลือกแทน
        $categories->each(fn (PosCategory $category) => $category->setRelation(
            'products',
            EloquentCollection::make($category->products->flatMap(fn (Product $p) => $p->hasVariantOptions()
                ? $p->variants->each(fn (Product $option) => $option->setRelation('parentProduct', $p))
                : ($p->stock_status === 'out_of_stock' ? [] : [$p]))->unique('id')),
        ));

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

        if ($validated['action'] === 'in') {
            $session = $this->shifts->openFor($device, $request->user());
            [$record, $created] = $clock->clockIn($staff, $device, $session);
            $this->currentStaff->remember($request, $device, $staff);
            $time = $record->clock_in_at->format('H:i');

            $message = match (true) {
                ! $created => "สลับมาเป็น {$name} แล้ว (เข้างานตั้งแต่ {$time} น.)",
                $record->wasRecentlyCreated => "{$name} ลงเวลาเข้างาน {$time} น.",
                default => "{$name} กลับเข้างานแล้ว (เข้างานครั้งแรก {$time} น.)",
            };
        } else {
            $record = $clock->clockOut($staff, $device);
            $this->currentStaff->forget($request, $device, $staff);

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
                '%s ลงเวลาออกงาน %s น. (ทำงาน %d ชม. %d นาที%s)',
                $name, $record->clock_out_at->format('H:i'), intdiv($record->worked_minutes, 60), $record->worked_minutes % 60,
                $record->break_taken_minutes > 0 ? " หักพัก {$record->break_taken_minutes} นาที" : '',
            );
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'state' => $this->staffState($request, $device),
        ]);
    }

    /**
     * ข้อมูลพนักงานสำหรับหน้าแคชเชียร์: รายชื่อ · คนที่ใช้เครื่องอยู่ · สิทธิ์เมนูที่มีผลตอนนี้
     *
     * สิทธิ์: มีคนลงเวลาใช้เครื่องอยู่ = ตามที่ร้านตั้งให้คนนั้น · ยังไม่มีใครลงเวลา = ขายกับลงเวลาเท่านั้น
     * ร้านที่ยังไม่มีพนักงานตั้ง PIN เลย = เจ้าของใช้เครื่องเอง ไม่ล็อกเมนู
     * drawer_confirm: ยังไม่มีใครลงเวลา → เงินเข้า-ออกลิ้นชักต้องยืนยันอย่างไร (null = ใช้สิทธิ์ข้างบน)
     */
    private function staffState(Request $request, PosDevice $device): array
    {
        $clock = app(PosStaffClockService::class);
        $staff = $clock->staffForDevice($device);
        $open = $clock->openRecords($staff->modelKeys());

        $current = $this->currentStaff->onDevice($request, $device);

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
            'drawer_confirm' => $this->currentStaff->ownerConfirm(
                $request->user(), $this->currentStaff->inBrowser($request, $device), $device, 'เปิดลิ้นชักเงิน',
            ),
        ];
    }

    /**
     * เปิดกะด้วยเงินสดเริ่มต้น — from=terminal คือมาจากหน้า "ขายหน้าร้าน" ของผู้ขาย เปิดเสร็จพากลับหน้านั้น
     */
    public function openSession(Request $request)
    {
        $deviceCode = $request->get('device_code');
        $device = PosDevice::where('device_code', $deviceCode)->with('store')->firstOrFail();

        // เปิดเซสชันได้เฉพาะเครื่องของร้านตัวเอง — กติกาเดียวกับ index()
        abort_unless($this->callerOwnsStore($request, $device->store_id), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        $sellUrl = $this->sellUrl($request, $device);

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'opening_cash' => 'required|numeric|min:0|max:9999999',
                'opening_notes' => 'nullable|string|max:500',
            ], [
                'opening_cash.*' => 'กรุณาใส่เงินสดเริ่มต้นเป็นตัวเลข ตั้งแต่ 0 บาทขึ้นไป',
            ]);

            [$session, $created] = $this->shifts->open(
                $device,
                $request->user(),
                (float) $validated['opening_cash'],
                $validated['opening_notes'] ?? null,
                $this->currentStaff->onDevice($request, $device),
            );

            return $created
                ? redirect()->to($sellUrl)->with('success', 'เปิดกะแล้ว พร้อมขาย')
                : $this->redirectToOpenSession($sellUrl, $session);
        }

        if ($existing = $this->shifts->openFor($device, $request->user())) {
            return $this->redirectToOpenSession($sellUrl, $existing);
        }

        return view('pos.cashier.open-session', [
            'device' => $device,
            'from' => $this->from($request),
        ]);
    }

    /**
     * พากลับหน้าขายพร้อมบอกว่าใช้เซสชันเดิมอยู่ (ยอดเงินสดเริ่มต้นเดิมไม่ถูกแก้)
     */
    private function redirectToOpenSession(string $sellUrl, PosSession $session): RedirectResponse
    {
        return redirect()->to($sellUrl)->with('info', sprintf(
            'มีกะเปิดอยู่แล้วตั้งแต่ %s เงินสดเริ่มต้น ฿%s ใช้กะเดิมต่อ',
            $session->opened_at->format('d/m/Y H:i'),
            number_format((float) $session->opening_cash, 2),
        ));
    }

    /**
     * หน้าขายที่ผู้ใช้มา: หน้าขายหน้าร้านของผู้ขาย หรือหน้าแคชเชียร์ของเครื่องนี้
     */
    private function sellUrl(Request $request, ?PosDevice $device): string
    {
        return $this->from($request) === 'terminal' || ! $device
            ? route('seller.pos.terminal')
            : route('pos.cashier', ['device_code' => $device->device_code]);
    }

    private function from(Request $request): ?string
    {
        return $request->input('from') === 'terminal' ? 'terminal' : null;
    }

    public function closeSession(Request $request, PosSession $session)
    {
        // 🐛 แก้ 2026-12-18: ปิด/ดูได้เฉพาะเซสชันของเครื่องในร้านตัวเอง
        abort_unless($this->callerOwnsStore($request, $this->sessionStoreId($session)), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        $device = PosDevice::withTrashed()->find($session->pos_device_id);
        $reportUrl = route('pos.session.report', array_filter(['session' => $session, 'from' => $this->from($request)]));

        // กะที่ปิดแล้วนับเงินใหม่ไม่ได้ — พาไปดูรายงานที่บันทึกไว้
        if (! $session->isOpen()) {
            return redirect()->to($reportUrl)->with('info', 'กะนี้ปิดไปแล้ว แสดงรายงานที่บันทึกไว้');
        }

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'closing_cash' => 'required|numeric|min:0|max:9999999',
                'closing_notes' => 'nullable|string|max:500',
            ], [
                'closing_cash.*' => 'กรุณาใส่เงินสดที่นับได้เป็นตัวเลข ตั้งแต่ 0 บาทขึ้นไป',
            ]);

            $closed = $session->closeSession(
                (float) $validated['closing_cash'],
                $validated['closing_notes'] ?? null,
                $device ? $this->currentStaff->onDevice($request, $device)?->id : null,
            );

            return redirect()->to($reportUrl)->with(
                $closed ? 'success' : 'info',
                $closed ? 'ปิดกะเรียบร้อยแล้ว' : 'กะนี้ปิดไปแล้ว แสดงรายงานที่บันทึกไว้',
            );
        }

        return view('pos.cashier.close-session', [
            'session' => $session->load(['posDevice', 'user']),
            'report' => $this->shifts->report($session),
            'expectedCash' => $session->expectedCash(),
            'sellUrl' => $this->sellUrl($request, $device),
            'from' => $this->from($request),
        ]);
    }

    /**
     * รายงานกะ — เปิดดูระหว่างกะได้ (บิลของกะ + ปุ่มคืนเงิน) และหลังปิดกะ
     */
    public function sessionReport(Request $request, PosSession $session)
    {
        // 🐛 แก้ 2026-12-18: ดูรายงานได้เฉพาะเซสชันของเครื่องในร้านตัวเอง
        abort_unless($this->callerOwnsStore($request, $this->sessionStoreId($session)), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        $session->load([
            'user', 'posDevice', 'openedStaff.employee', 'closedStaff.employee',
            'transactions' => fn ($q) => $q->with(['staff.employee', 'user'])->latest('transaction_date'),
        ]);
        $device = PosDevice::withTrashed()->with('store')->find($session->pos_device_id);
        $staff = $device ? $this->currentStaff->inBrowser($request, $device) : null;
        $refundConfirm = $this->currentStaff->ownerConfirm($request->user(), $staff, $device, 'คืนเงิน');

        return view('pos.cashier.session-report', [
            'session' => $session,
            'device' => $device,
            'report' => $this->shifts->report($session),
            // ปุ่มคืนเงิน: กติกาเดียวกับ refund() — ไม่มีใครลงเวลา เจ้าของร้านใช้ PIN กระเป๋าเงินยืนยันได้
            'canRefund' => $refundConfirm['pin'] ?? $this->currentStaff->can($staff, $device, 'refund'),
            'refundConfirm' => $refundConfirm,
            'sellUrl' => $this->sellUrl($request, $device),
            'from' => $this->from($request),
        ]);
    }

    /**
     * ใส่เงินเข้า / หยิบเงินออกจากลิ้นชักระหว่างกะ
     */
    public function moveCash(Request $request, PosSession $session): JsonResponse
    {
        abort_unless($this->callerOwnsStore($request, $this->sessionStoreId($session)), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        $validated = $request->validate([
            'type' => 'required|in:in,out',
            'amount' => 'required|numeric|min:0.01|max:9999999',
            'reason' => 'required|string|max:255',
            'client_ref' => 'nullable|string|max:64',
            // PIN กระเป๋าเงินของเจ้าของร้าน — ใช้เฉพาะตอนไม่มีพนักงานลงเวลา
            'pin' => 'nullable|string|max:20',
        ], [
            'pin.*' => 'กรุณาใส่ PIN กระเป๋าเงินเป็นตัวเลข',
            'type.*' => 'กรุณาเลือกว่าใส่เงินเข้าหรือหยิบเงินออก',
            'amount.*' => 'กรุณาใส่จำนวนเงินมากกว่า 0 บาท',
            'reason.*' => 'กรุณาบอกเหตุผล เช่น แลกเงินทอน จ่ายค่าของ',
        ]);

        $device = PosDevice::withTrashed()->findOrFail($session->pos_device_id);

        try {
            $staff = $this->currentStaff->inBrowser($request, $device);
            $byOwner = $this->currentStaff->authorizeMoney($request->user(), $staff, $device, 'drawer', 'เปิดลิ้นชักเงิน', $validated['pin'] ?? null);
            $reason = trim($validated['reason']);

            $move = $this->shifts->moveCash(
                $session,
                $validated['type'],
                (float) $validated['amount'],
                $byOwner ? $this->currentStaff->reasonWithOwnerPin($reason) : $reason,
                $request->user(),
                $staff,
                $validated['client_ref'] ?? null,
            );
        } catch (PosException $e) {
            return $e->toResponse();
        }

        return response()->json([
            'success' => true,
            // ส่งซ้ำหลังเน็ตหลุด → บอกยอดที่บันทึกไว้จริง เผื่อแก้ตัวเลขก่อนกดใหม่
            'message' => $move->type_label.' ฿'.number_format((float) $move->amount, 2)
                .($move->wasRecentlyCreated ? ' แล้ว' : ' บันทึกไว้แล้ว ไม่ได้บันทึกซ้ำ'),
            'expected_cash' => $session->fresh()->expectedCash(),
        ]);
    }

    /**
     * คืนเงินทั้งบิล (ยกเลิกบิล) — ใช้ทั้งจากรายงานกะและหน้ารายการขายของผู้ขาย
     */
    public function refund(Request $request, PosTransaction $transaction, PosRefundService $refunds): RedirectResponse|JsonResponse
    {
        abort_unless($this->callerOwnsStore($request, $transaction->store_id), 403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้');

        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:255',
            'session_id' => 'nullable|integer',
            // PIN กระเป๋าเงินของเจ้าของร้าน — ใช้เฉพาะตอนไม่มีพนักงานลงเวลา (ชื่อ pin อยู่ใน dontFlash แล้ว)
            'pin' => 'nullable|string|max:20',
        ], [
            'pin.*' => 'กรุณาใส่ PIN กระเป๋าเงินเป็นตัวเลข',
            'reason.*' => 'กรุณาบอกเหตุผลที่คืนเงิน (อย่างน้อย 3 ตัวอักษร)',
        ]);

        try {
            $device = PosDevice::withTrashed()->findOrFail($transaction->pos_device_id);
            $staff = $this->currentStaff->inBrowser($request, $device);
            $byOwner = $this->currentStaff->authorizeMoney($request->user(), $staff, $device, 'refund', 'คืนเงิน', $validated['pin'] ?? null);
            $reason = trim($validated['reason']);

            $refunded = $refunds->refund(
                $transaction,
                $byOwner ? $this->currentStaff->reasonWithOwnerPin($reason) : $reason,
                $request->user(),
                $staff,
                isset($validated['session_id']) ? (int) $validated['session_id'] : null,
            );
        } catch (PosException $e) {
            return $request->expectsJson() ? $e->toResponse() : back()->with('error', $e->getMessage());
        }

        $message = sprintf(
            'คืนเงินบิล %s จำนวน ฿%s แล้ว%s',
            $refunded->receipt_number,
            number_format((float) $refunded->total_amount, 2),
            $refunded->payment_method === 'cash' ? '' : ' กรุณาโอนคืนลูกค้าทาง'.PosTransaction::paymentLabel($refunded->payment_method),
        );

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $message, 'transaction' => $refunded->load('items')])
            : back()->with('success', $message);
    }

    public function searchProducts(Request $request)
    {
        $search = $request->get('q');
        // ผู้ขายค้นได้เฉพาะสินค้าร้านตัวเอง (ไม่สนใจ store_id ที่ส่งมา · ไม่มีร้าน = 0 → ไม่พบสินค้า)
        // แอดมินค้นได้ทุกร้าน และเลือกร้านด้วย store_id ได้
        $callerStoreId = $this->callerStoreId($request);
        $storeId = $callerStoreId ?? ($request->integer('store_id') ?: null);

        $products = Product::where('is_active', true)
            ->sellableRows()
            ->when($storeId !== null, fn ($q) => $q->where('store_id', $storeId))
            ->posSearch($search)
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

    /**
     * ชำระเงิน — ราคา ส่วนลด ยอดรับ เลขใบเสร็จ และกันบิลซ้ำ อยู่ที่ PosSaleService (ใช้ร่วมกับหน้าขายของผู้ขาย)
     */
    public function checkout(Request $request, PosSaleService $sales): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => 'required|exists:pos_devices,id',
            'session_id' => 'required|exists:pos_sessions,id',
            'client_sale_id' => 'nullable|string|max:64',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'payment_method' => 'required|in:cash,card,qr,e-wallet,credit',
            'amount_paid' => 'required|numeric|min:0',
            // ยอดที่หน้าจอแสดงให้ลูกค้าเห็น — ไม่ตรงกับราคาร้านล่าสุดจะไม่บันทึกบิล
            'total_amount' => 'nullable|numeric|min:0',
            'payment_confirmed' => 'nullable|boolean',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
            'discount_amount' => 'nullable|numeric|min:0',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:500',
        ]);

        $callerStoreId = $this->callerStoreId($request);
        $device = PosDevice::findOrFail($validated['device_id']);
        $session = PosSession::findOrFail($validated['session_id']);

        try {
            // 🐛 แก้ 2026-12-18: กัน IDOR — อุปกรณ์/เซสชันต้องเป็นของร้านผู้เรียก (สินค้าตรวจใน PosSaleService)
            if (! $this->callerOwnsStore($request, $device->store_id) || (int) $session->pos_device_id !== $device->id) {
                throw new PosException(PosException::NOT_YOUR_STORE, 'มีอุปกรณ์หรือสินค้าที่ไม่ใช่ของร้านคุณในรายการขาย', 403);
            }

            $staff = $this->currentStaff->onDevice($request, $device);
            $this->currentStaff->assertCanSell($staff, $device, $validated);

            if ($validated['payment_method'] !== 'cash' && isset($validated['payment_confirmed']) && ! $request->boolean('payment_confirmed')) {
                throw new PosException(PosException::PAYMENT_NOT_CONFIRMED, 'กรุณาติ๊ก "ได้รับเงินแล้ว" ก่อนบันทึกการขาย');
            }

            ['transaction' => $transaction, 'duplicate' => $duplicate] = $sales->sell(
                $device,
                $session,
                $request->user(),
                $staff,
                ['expected_total' => $validated['total_amount'] ?? null] + $validated,
                anySession: $callerStoreId === null,
            );
        } catch (PosException $e) {
            return $e->toResponse();
        } catch (\Throwable $e) {
            Log::error('POS checkout failed', [
                'device_id' => $device->id,
                'store_id' => $device->store_id,
                'user_id' => $request->user()->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'code' => 'POS_TRANSACTION_FAILED',
                'message' => 'บันทึกการขายไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }

        if ($device->dual_screen_enabled && ! $duplicate) {
            try {
                broadcast(new PosTransactionCompleted($device->device_code, $transaction));
            } catch (\Exception $e) {
                // จอลูกค้าไม่ขึ้นไม่กระทบบิลที่บันทึกแล้ว
                Log::warning('Failed to broadcast transaction completed: '.$e->getMessage());
            }
        }

        $transaction->refresh();

        return response()->json([
            'success' => true,
            'duplicate' => $duplicate,
            'transaction' => $transaction->load('items'),
            // VAT ที่แพลตฟอร์มหักจากเงินร้าน และเงินที่ร้านได้จริงของบิลนี้
            'vat_withheld' => $transaction->vatWithheld(),
            'shop_net' => $transaction->shopNetAmount(),
            'message' => $duplicate ? $sales->duplicateMessage($transaction) : 'บันทึกการขายสำเร็จ',
        ]);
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

        $transaction->load(['items', 'store', 'user', 'staff.employee', 'posDevice']);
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
        // VAT ขายหน้าร้านมาจากกติกาแพลตฟอร์ม (รวมในราคา นำส่งแทนร้าน · ตลาดไทยพร้อมไม่มี) แม้ร้านยังไม่มีแถวตั้งค่า POS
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
